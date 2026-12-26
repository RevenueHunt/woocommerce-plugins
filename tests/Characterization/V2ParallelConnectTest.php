<?php

namespace RevenueHunt\PRQ\Tests\Characterization;

use Brain\Monkey\Functions;
use RevenueHunt\PRQ\Tests\TestCase;
use Product_Recommendation_Quiz_For_Ecommerce_V2 as V2;

/** Requests run as fibers over one database, each with its own option cache, like WordPress without a shared cache. */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
final class V2ParallelConnectTest extends TestCase
{
    /** @var array<string, mixed> Option rows. */
    public static array $options = [];
    /** @var array<int, string> Saved webhooks and their status. */
    public static array $webhooks = [];
    public static int $lastId = 40;
    private array $caches = [];
    private ?\Fiber $lockOwner = null;
    private string $lock = 'supported';

    protected function setUp(): void
    {
        parent::setUp();
        self::$options = [PRQ_OPTION_SHOP_HASHID => 'ab12cd'];
        self::$webhooks = [];
        eval('class WC_Webhook {
            public $id = 0; public $status = "";
            public function __call($name, $args) {}
            public function get_delivery_url() { return "https://api.example.com/api/woocommerce/orders"; }
            public function set_status($status) { $this->status = $status; }
            public function save() {
                \Fiber::suspend();
                $this->id = $this->id ?: ++' . self::class . '::$lastId;
                ' . self::class . '::$webhooks[$this->id] = $this->status;
                return $this->id;
            }
            public function delete($force) { \Fiber::suspend(); unset(' . self::class . '::$webhooks[$this->id]); }
        }');
        Functions\when('get_option')->alias(function ($key, $default = false) {
            $cache = &$this->caches[$this->request()];
            // An absent option is cached too (WordPress keeps it in notoptions).
            if (!array_key_exists($key, $cache ?? [])) $cache[$key] = self::$options[$key] ?? null;
            return $cache[$key] ?? $default;
        });
        Functions\when('wp_cache_delete')->alias(function ($key) {
            $cache = $this->caches[$this->request()] ?? [];
            if ($key === 'notoptions') $cache = array_filter($cache, fn($value) => $value !== null);
            // Autoloaded options sit together in alloptions; the V1 hold is the only one here.
            elseif ($key === 'alloptions') unset($cache[V2::V1_STOREFRONT]);
            else unset($cache[$key]);
            $this->caches[$this->request()] = $cache;
            return true;
        });
        Functions\when('add_option')->alias(function ($key, $value) {
            \Fiber::suspend();
            return !isset(self::$options[$key]) && $this->write($key, $value);
        });
        Functions\when('update_option')->alias(function ($key, $value) {
            \Fiber::suspend();
            return get_option($key) !== $value && $this->write($key, $value);
        });
        Functions\when('delete_option')->alias(function ($key) {
            \Fiber::suspend();
            $existed = isset(self::$options[$key]);
            unset(self::$options[$key], $this->caches[$this->request()][$key]);
            return $existed;
        });
        Functions\when('wc_get_webhook')->alias(function ($id) {
            if (!isset(self::$webhooks[$id])) return null;
            $webhook = new \WC_Webhook();
            $webhook->id = $id;
            return $webhook;
        });
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('get_current_user_id')->justReturn(7);
        Functions\when('wp_http_validate_url')->returnArg();
        Functions\when('wp_parse_url')->alias('parse_url');
        Functions\when('untrailingslashit')->alias(fn($s) => rtrim($s, '/'));
        Functions\when('wp_upload_dir')->justReturn(['basedir' => sys_get_temp_dir() . '/prq-no-such-folder']);
        $wpdb = \Mockery::mock();
        $wpdb->options = 'wp_options';
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive('esc_like')->andReturnArg(0);
        $wpdb->shouldReceive('get_col')->andReturn([]);
        $wpdb->shouldReceive('prepare')->andReturnUsing(fn($sql) => $sql);
        $wpdb->shouldReceive('get_var')->andReturnUsing(function ($sql) {
            if ($this->lock === 'unsupported') return null;
            if (str_contains($sql, 'RELEASE_LOCK')) {
                $this->assertSame(\Fiber::getCurrent(), $this->lockOwner, 'Only the owner releases the lock.');
                $this->lockOwner = null;
                \Fiber::suspend(); // MySQL hands the lock to a waiting request at once.
                return '1';
            }
            $this->assertStringContainsString('GET_LOCK', $sql);
            if ($this->lock === 'busy') return '0';
            while ($this->lockOwner) \Fiber::suspend();
            $this->lockOwner = \Fiber::getCurrent();
            return '1';
        });
        $GLOBALS['wpdb'] = $wpdb;
    }

    protected function tearDown(): void
    {
        $this->assertNull($this->lockOwner, 'Every acquired lock must be released.');
        unset($GLOBALS['wpdb']);
        parent::tearDown();
    }

    private function request(): int
    {
        return spl_object_id(\Fiber::getCurrent());
    }

    private function write(string $key, mixed $value): bool
    {
        self::$options[$key] = $this->caches[$this->request()][$key] = $value;
        return true;
    }

    /** The whole request, as our platform sends it. */
    private function send(array $params): callable
    {
        return function () use ($params) {
            $request = new \WP_REST_Request($params);
            $request->set_route('/wc/v3/prq_set_token');
            return (new \Product_Recommendation_Quiz_For_Ecommerce_Rest_Set_Token_Controller())->handle($request);
        };
    }

    private function connect(string $secret = 'a', string $shop = 'ab12cd'): callable
    {
        return $this->send(['mode' => 'v2', 'shop' => 'wc-' . $shop, 'shared_secret' => str_repeat($secret, 32), 'api_url' => 'https://api.example.com',
            'admin_url' => 'https://admin.example.com', 'shop_hashid' => $shop, 'api_key' => 'key-of-' . $shop]);
    }

    private function connect_v1(string $shop): callable
    {
        return $this->send(['shop_hashid' => $shop, 'api_key' => 'key-of-' . $shop]);
    }

    private function disconnect(): callable
    {
        return $this->send(['mode' => 'v1', 'shop_hashid' => 'ab12cd']);
    }

    /** Boot every request (the plugin reads the connection and the V1 hold), then let the first run $lead steps ahead and alternate. */
    private function together(array $requests, int $lead = 0): array
    {
        $fibers = array_map(fn($request) => new \Fiber(function () use ($request) {
            V2::connection();
            V2::v1_storefront_held();
            \Fiber::suspend();
            return $request();
        }), $requests);
        foreach ($fibers as $fiber) $fiber->start();
        for ($i = 0; $i < $lead && !$fibers[0]->isTerminated(); $i++) $fibers[0]->resume();
        for ($i = 0; array_filter($fibers, fn($fiber) => !$fiber->isTerminated()); $i++) {
            $this->assertLessThan(500, $i, 'A request never finished.');
            foreach ($fibers as $fiber) {
                if (!$fiber->isTerminated()) $fiber->resume();
            }
        }
        return array_map(fn($fiber) => $fiber->getReturn(), $fibers);
    }

    public function test_parallel_connects_leave_only_the_stored_webhooks(): void
    {
        foreach (range(0, 12) as $lead) {
            // A first connect, then two reconnects.
            foreach ([['a', 'a'], ['b', 'c'], ['d', 'd']] as [$first, $second]) {
                $this->assertSame(['ab12cd', 'ab12cd'], $this->together([$this->connect($first), $this->connect($second)], $lead));
                $this->assertSame(self::$options[V2::OPTION]['webhook_ids'], array_keys(self::$webhooks), "lead $lead");
                $this->assertCount(2, self::$webhooks);
            }
            $this->assertSame(['ab12cd'], $this->together([$this->disconnect()]));
            $this->assertSame([], self::$webhooks);
            $this->assertArrayNotHasKey(V2::OPTION, self::$options);
        }
    }

    #[\PHPUnit\Framework\Attributes\TestWith([true], 'connect first')]
    #[\PHPUnit\Framework\Attributes\TestWith([false], 'switch back first')]
    public function test_a_connect_and_a_switch_back_together_leave_only_the_stored_webhooks(bool $connectFirst): void
    {
        foreach (range(0, 12) as $lead) {
            $this->together([$this->connect()]);
            $requests = [$this->connect('b'), $this->disconnect()];
            $this->assertSame(['ab12cd', 'ab12cd'], $this->together($connectFirst ? $requests : array_reverse($requests), $lead));
            $this->assertSame(self::$options[V2::OPTION]['webhook_ids'] ?? [], array_keys(self::$webhooks), "lead $lead");
            // The storefront stays on V1 exactly while a connection waits for its first push.
            $this->assertSame(isset(self::$options[V2::OPTION]), isset(self::$options[V2::V1_STOREFRONT]), "lead $lead");
        }
    }

    public function test_a_second_connect_for_another_shop_is_refused_after_the_wait(): void
    {
        self::$options = [];
        [$first, $second] = $this->together([$this->connect(), $this->connect('b', 'other')], 1);
        $this->assertSame('ab12cd', $first);
        $this->assertSame('prq_shop_mismatch', $second->get_error_code());
        $this->assertSame('wc-ab12cd', self::$options[V2::OPTION]['shop']);
        $this->assertCount(2, self::$webhooks);
    }

    public function test_a_connection_change_still_running_after_the_wait_gives_a_503_and_changes_nothing(): void
    {
        $this->together([$this->connect()]);
        [$options, $webhooks] = [self::$options, self::$webhooks];
        $this->lock = 'busy';
        foreach ([$this->connect('b'), $this->disconnect()] as $request) {
            [$error] = $this->together([$request]);
            $this->assertSame('prq_connection_busy', $error->get_error_code());
            $this->assertSame(503, $error->get_error_data()['status']);
            $this->assertSame([$options, $webhooks], [self::$options, self::$webhooks]);
        }
    }

    public function test_a_database_without_named_locks_still_connects_and_switches_back(): void
    {
        $this->lock = 'unsupported';
        $this->assertSame(['ab12cd'], $this->together([$this->connect()]));
        $this->assertCount(2, self::$webhooks);
        $this->assertSame(['ab12cd'], $this->together([$this->disconnect()]));
        $this->assertSame([], self::$webhooks);
    }

    public function test_two_v1_connects_store_one_shop_with_its_own_key(): void
    {
        foreach (range(0, 6) as $lead) {
            self::$options = [PRQ_OPTION_SHOP_HASHID => '', PRQ_OPTION_API_KEY => ''];
            [$first, $second] = $this->together([$this->connect_v1('AAA'), $this->connect_v1('BBB')], $lead);
            $this->assertSame($first, $second);
            $this->assertSame('key-of-' . $first, self::$options[PRQ_OPTION_API_KEY], "lead $lead");
        }
        $this->lock = 'busy';
        $this->assertSame(503, $this->together([$this->connect_v1('AAA')])[0]->get_error_data()['status']);
    }

    public function test_a_v1_and_a_v2_connect_together_store_one_shop_only(): void
    {
        foreach ([false, true] as $v1First) foreach (range(0, 14) as $lead) {
            [self::$options, self::$webhooks] = [[], []];
            $requests = [$this->connect('a', 'AAA'), $this->connect_v1('BBB')];
            $this->together($v1First ? array_reverse($requests) : $requests, $lead);
            $shop = self::$options[PRQ_OPTION_SHOP_HASHID];
            $this->assertSame('key-of-' . $shop, self::$options[PRQ_OPTION_API_KEY], "lead $lead");
            $this->assertSame($shop === 'AAA' ? 'wc-AAA' : null, self::$options[V2::OPTION]['shop'] ?? null, "lead $lead");
            $this->assertSame(self::$options[V2::OPTION]['webhook_ids'] ?? [], array_keys(self::$webhooks), "lead $lead");
        }
    }

    public function test_a_request_that_dies_after_storing_the_connection_has_already_held_the_v1_storefront(): void
    {
        $steps = [];
        Functions\when('add_option')->alias(function ($key, $value) use (&$steps) { $steps[] = $key; return $this->write($key, $value); });
        $this->together([$this->connect()]);
        $this->assertSame([V2::V1_STOREFRONT, V2::OPTION], $steps);
    }
}
