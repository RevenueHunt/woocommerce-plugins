<?php

namespace RevenueHunt\PRQ\Tests\Characterization;

use Brain\Monkey\Functions;
use RevenueHunt\PRQ\Tests\TestCase;
use Product_Recommendation_Quiz_For_Ecommerce_V2 as V2;

#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
final class V2LifecycleTest extends TestCase
{
    private array $options;
    private string $uploads;

    protected function setUp(): void
    {
        parent::setUp();
        $this->options = [V2::OPTION => [
            'mode' => 'v2', 'shop' => 'wc-lifecycle', 'shared_secret' => 'synthetic-lifecycle-shared-secret',
            'api_url' => 'https://api.example.com', 'admin_url' => 'https://admin.example.com',
            'webhook_ids' => [41, 42],
        ]];
        $this->uploads = sys_get_temp_dir() . '/prq-lifecycle-' . bin2hex(random_bytes(8));
        mkdir($this->uploads);
        Functions\when('get_option')->alias(fn($key, $default = false) => $this->options[$key] ?? $default);
        Functions\when('delete_option')->alias(function ($key) { unset($this->options[$key]); return true; });
        Functions\when('update_option')->alias(function ($key, $value) { $this->options[$key] = $value; return true; });
        Functions\when('wp_cache_delete')->justReturn(true);
        Functions\when('wp_upload_dir')->justReturn(['basedir' => $this->uploads]);
        Functions\when('wp_delete_file')->alias('unlink');
        Functions\when('wp_json_encode')->alias('json_encode');
        $db = \Mockery::mock();
        $db->options = 'wp_options';
        $db->prefix = 'wp_';
        $db->shouldReceive('esc_like')->with('prq_v2_export_')->andReturn('prq\\_v2\\_export\\_');
        $db->shouldReceive('esc_like')->with('prq_v2_download_')->andReturn('prq\\_v2\\_download\\_');
        $db->shouldReceive('prepare')->with('SELECT option_name FROM wp_options WHERE option_name LIKE %s OR option_name LIKE %s', 'prq\\_v2\\_export\\_%', 'prq\\_v2\\_download\\_%')->andReturn('prepared export lookup');
        $db->shouldReceive('get_col')->with('prepared export lookup')->andReturnUsing(fn() => array_values(array_filter(array_keys($this->options), fn($key) => str_starts_with($key, 'prq_v2_export_') || str_starts_with($key, 'prq_v2_download_'))));
        // WooCommerce's webhook table, read only when WooCommerce is not loaded.
        $db->shouldReceive('esc_like')->andReturnArg(0)->byDefault();
        $db->shouldReceive('prepare')->with('SHOW TABLES LIKE %s', 'wp_wc_webhooks')->andReturn('webhook table');
        $db->shouldReceive('get_var')->with('webhook table')->andReturn(null)->byDefault();
        $db->shouldReceive('prepare')->withArgs(fn($sql, $name = '') => str_contains($sql, '_LOCK') && str_starts_with($name, V2::OPTION))->andReturn('connection lock');
        $db->shouldReceive('get_var')->with('connection lock')->andReturn('1');
        $GLOBALS['wpdb'] = $db;
    }

    protected function tearDown(): void
    {
        foreach (glob($this->uploads . '/*') as $path) unlink($path);
        rmdir($this->uploads);
        unset($GLOBALS['wpdb']);
        parent::tearDown();
    }

    private function webhooks(string $status, bool $delete = false): array
    {
        $webhooks = [];
        foreach ([41, 42] as $id) {
            $webhook = \Mockery::mock('WC_Webhook', ['get_delivery_url' => 'https://api.example.com/api/woocommerce/orders']);
            $webhook->shouldReceive('set_status')->once()->with($status);
            $webhook->shouldReceive('save')->once();
            if ($delete) $webhook->shouldReceive('delete')->once()->with(true);
            $webhooks[$id] = $webhook;
        }
        Functions\when('wc_get_webhook')->alias(fn($id) => $webhooks[$id] ?? false);
        return $webhooks;
    }

    private function unschedule(): void
    {
        Functions\expect('as_unschedule_all_actions')->once()->with('', [], 'prq');
        // Woo's queued delivery bypasses its paused-status check. Cancel only ours.
        $ours = \Mockery::mock();
        $ours->shouldReceive('get_args')->andReturn(['webhook_id' => 41, 'arg' => 123]);
        $other = \Mockery::mock();
        $other->shouldReceive('get_args')->andReturn(['webhook_id' => 99, 'arg' => 456]);
        Functions\when('as_get_scheduled_actions')->justReturn([$ours, $other]);
        Functions\expect('as_unschedule_all_actions')->with('woocommerce_deliver_webhook_async', ['webhook_id' => 41, 'arg' => 123], 'woocommerce-webhooks')->atLeast()->once();
    }

    private function export(): string
    {
        $id = str_repeat('a', 48);
        $path = $this->uploads . '/prq-catalog-' . $id . '.php';
        file_put_contents($path, "<?php exit; __halt_compiler(); ?>\n{\"format\":\"rh-catalog\"}\n");
        $this->options['prq_v2_export_' . $id] = ['path' => $path];
        $this->options['prq_v2_download_' . $id] = true;
        $this->options['prq_v2_catalog_active'] = $id;
        $this->options['prq_v2_picked_metafields'] = ['spf'];
        return $path;
    }

    public function test_cleanup_removes_legacy_and_protected_exports_but_preserves_guards(): void
    {
        $legacy = $this->export();
        $directory = $this->uploads . '/prq-catalog';
        mkdir($directory);
        $protected = $directory . '/prq-catalog-' . str_repeat('b', 48) . '.php';
        file_put_contents($protected, '<?php exit; __halt_compiler(); ?>');
        file_put_contents($directory . '/.htaccess', 'Deny from all');
        file_put_contents($directory . '/index.php', '<?php // Silence is golden.');
        file_put_contents($directory . '/unrelated.php', 'unrelated');
        try {
            (new \Product_Recommendation_Quiz_For_Ecommerce_V2_Catalog())->cleanup_all();
            $this->assertFileDoesNotExist($legacy);
            $this->assertFileDoesNotExist($protected);
            $this->assertFileExists($directory . '/.htaccess');
            $this->assertFileExists($directory . '/index.php');
            $this->assertFileExists($directory . '/unrelated.php');
            $this->assertArrayNotHasKey('prq_v2_catalog_active', $this->options);
            $this->assertArrayNotHasKey('prq_v2_export_' . str_repeat('a', 48), $this->options);
            $this->assertArrayNotHasKey('prq_v2_download_' . str_repeat('a', 48), $this->options);
        } finally {
            foreach (glob($directory . '/*') as $path) unlink($path);
            unlink($directory . '/.htaccess');
            rmdir($directory);
        }
    }

    public function test_deactivate_unschedules_and_pauses_without_losing_connection(): void
    {
        $connection = $this->options[V2::OPTION];
        $this->webhooks('paused');
        $this->unschedule();
        $path = $this->export();
        \Product_Recommendation_Quiz_For_Ecommerce_Deactivator::deactivate();
        $this->assertFileDoesNotExist($path);
        $this->assertSame([V2::OPTION, 'prq_v2_picked_metafields'], array_keys($this->options));
        $this->assertSame($connection, $this->options[V2::OPTION]);
    }

    public function test_mode_v1_removes_connection_and_order_webhooks_but_preserves_shop_data(): void
    {
        $this->webhooks('paused', true);
        $this->unschedule();
        $path = $this->export();
        $this->options[PRQ_OPTION_SHOP_HASHID] = 'lifecycle';
        $this->options[PRQ_OPTION_API_KEY] = 'legacy-key';
        $this->options['prq_v1_storefront'] = 1;
        $this->options['prq_v2_quizzes'] = ['quiz123'];
        Functions\when('get_current_user_id')->justReturn(7);
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        Functions\expect('update_option')->never();
        $controller = new \Product_Recommendation_Quiz_For_Ecommerce_Rest_Set_Token_Controller();
        $request = new \WP_REST_Request(['mode' => 'v1', 'shop_hashid' => 'lifecycle']);
        $request->set_route('/wc/v3/prq_set_token');

        $this->assertSame('lifecycle', $controller->handle($request));
        $this->assertSame('lifecycle', $controller->handle($request));
        $this->assertFileDoesNotExist($path);
        $this->assertSame([
            'prq_v2_picked_metafields' => ['spf'],
            PRQ_OPTION_SHOP_HASHID => 'lifecycle',
            PRQ_OPTION_API_KEY => 'legacy-key',
            'prq_v2_quizzes' => ['quiz123'],
        ], $this->options);
    }

    public function test_mode_v1_refuses_a_different_shop_or_the_legacy_route(): void
    {
        $this->options[PRQ_OPTION_SHOP_HASHID] = 'lifecycle';
        $options = $this->options;
        Functions\when('get_current_user_id')->justReturn(7);
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        $controller = new \Product_Recommendation_Quiz_For_Ecommerce_Rest_Set_Token_Controller();

        foreach (['/wc/v3/prq_set_token' => 'other', '/prq/v1/settoken' => 'lifecycle'] as $route => $hashid) {
            $request = new \WP_REST_Request(['mode' => 'v1', 'shop_hashid' => $hashid]);
            $request->set_route($route);
            $error = $controller->handle($request);
            $this->assertInstanceOf(\WP_Error::class, $error);
            $this->assertSame(403, $error->get_error_data()['status']);
            $this->assertSame($options, $this->options);
        }
    }

    public function test_reactivate_resumes_and_reschedules_nightly(): void
    {
        foreach ($this->webhooks('active') as $webhook) {
            $webhook->shouldReceive('get_status')->andReturn('paused', 'active');
            // Six earlier failures: without a fresh count, the next one would disable it again.
            $webhook->shouldReceive('get_failure_count')->andReturn(6);
            $webhook->shouldReceive('set_failure_count')->once()->with(0);
            $webhook->shouldReceive('set_pending_delivery')->once()->with(false);
        }
        Functions\when('as_has_scheduled_action')->justReturn(false);
        Functions\when('wp_timezone')->justReturn(new \DateTimeZone('UTC'));
        Functions\when('add_option')->justReturn(true);
        Functions\expect('as_schedule_single_action')->once()->with(\Mockery::on(function ($timestamp) {
            $this->assertSame('03:00', gmdate('H:i', $timestamp));
            return $timestamp > time();
        }), 'prq_v2_catalog_nightly', [], 'prq', true);
        \Product_Recommendation_Quiz_For_Ecommerce_Activator::activate();
        $this->assertSame([V2::OPTION], array_keys($this->options));
    }

    #[\PHPUnit\Framework\Attributes\TestWith([1], 'active hold')]
    #[\PHPUnit\Framework\Attributes\TestWith(['ended'], 'ended hold')]
    public function test_uninstall_deletes_owned_data_and_attempts_signed_notice_despite_http_failure($hold): void
    {
        $this->webhooks('paused', true);
        $this->unschedule();
        $path = $this->export();
        // A similarly named file is not ours; never delete arbitrary upload paths.
        file_put_contents($this->uploads . '/prq-catalog-unrelated.php', 'unrelated');
        $connection = $this->options[V2::OPTION];
        $this->options['prq_v1_storefront'] = $hold;
        foreach (['rh_shop_hashid', 'rh_api_key', 'rh_domain', 'rh_token'] as $key) $this->options[$key] = 'legacy';
        Functions\expect('wp_remote_post')->once()->with('https://api.example.com/api/woocommerce/uninstalled', \Mockery::on(function ($args) use ($connection, $path) {
            $this->assertFileDoesNotExist($path);
            $this->assertArrayNotHasKey(V2::OPTION, $this->options);
            $this->assertSame('{"shop":"wc-lifecycle"}', $args['body']);
            $this->assertSame(3, $args['timeout']);
            $this->assertSame(0, $args['redirection']);
            $this->assertSame('application/json', $args['headers']['Content-Type']);
            $timestamp = $args['headers']['X-PRQ-Timestamp'];
            $this->assertLessThanOrEqual(1, abs(time() - (int) $timestamp));
            $this->assertSame('sha256=' . hash_hmac('sha256', "$timestamp\nPOST\n/api/woocommerce/uninstalled\n\n" . $args['body'], $connection['shared_secret']), $args['headers']['X-PRQ-Signature']);
            return true;
        }))->andReturn(new \WP_Error('http_request_failed', 'Timed out'));
        if (!defined('WP_UNINSTALL_PLUGIN')) define('WP_UNINSTALL_PLUGIN', true);
        require dirname(__DIR__, 2) . '/src/uninstall.php';
        $this->assertSame([], $this->options);
        $this->assertFileExists($this->uploads . '/prq-catalog-unrelated.php');
    }

    public function test_missing_stored_id_never_claims_same_url_webhook_or_its_deliveries(): void
    {
        // Stored IDs are [41, 42], but 42 was deleted independently.
        $owned = \Mockery::mock('WC_Webhook');
        $owned->shouldReceive('get_delivery_url')->andReturn('https://api.example.com/api/woocommerce/orders');
        $owned->shouldReceive('set_status')->with('paused')->twice();
        $owned->shouldReceive('get_status')->andReturn('paused');
        $owned->shouldReceive('set_failure_count')->with(0)->once();
        $owned->shouldReceive('set_pending_delivery')->with(false)->once();
        $owned->shouldReceive('set_status')->with('active')->once();
        $owned->shouldReceive('save')->times(3);
        $owned->shouldReceive('delete')->with(true)->once();
        $other = \Mockery::mock('WC_Webhook');
        $other->shouldReceive('get_delivery_url')->andReturn('https://api.example.com/api/woocommerce/orders');
        $other->shouldReceive('set_status')->never();
        $other->shouldReceive('save')->never();
        $other->shouldReceive('delete')->never();
        Functions\when('wc_get_webhook')->alias(fn($id) => [41 => $owned, 99 => $other][$id] ?? false);
        $store = \Mockery::mock('overload:WC_Webhook_Data_Store');
        $store->shouldReceive('get_webhooks_ids')->andReturn([41, 42, 99]);

        $actions = [];
        foreach ([41, 99] as $id) {
            $actions[$id] = \Mockery::mock();
            $actions[$id]->shouldReceive('get_args')->andReturn(['webhook_id' => $id, 'arg' => 123]);
        }
        $pending = $actions;
        $canceled = [];
        Functions\when('as_get_scheduled_actions')->alias(function () use (&$pending) { return array_values($pending); });
        Functions\when('as_unschedule_all_actions')->alias(function ($hook, $args, $group) use (&$pending, &$canceled) {
            if ($hook === 'woocommerce_deliver_webhook_async') {
                $this->assertSame('woocommerce-webhooks', $group);
                $this->assertSame(41, $args['webhook_id']);
                $canceled[] = $args['webhook_id'];
                unset($pending[$args['webhook_id']]);
            }
        });
        Functions\when('as_has_scheduled_action')->justReturn(true);
        Functions\when('add_option')->justReturn(true);
        Functions\expect('wp_remote_post')->once()->andReturn(['response' => ['code' => 500]]);

        \Product_Recommendation_Quiz_For_Ecommerce_Deactivator::deactivate();
        $this->assertSame([99], array_keys($pending));
        \Product_Recommendation_Quiz_For_Ecommerce_Activator::activate();
        $this->assertSame([99], array_keys($pending));
        $pending[41] = $actions[41];
        V2::uninstall();
        $this->assertSame([99], array_keys($pending));
        $this->assertSame([41, 41], $canceled);
        $this->assertSame([], $this->options);
    }

    private function uninstall(): void
    {
        if (!defined('WP_UNINSTALL_PLUGIN')) define('WP_UNINSTALL_PLUGIN', true);
        require dirname(__DIR__, 2) . '/src/uninstall.php';
    }

    public function test_uninstall_after_a_switch_back_removes_the_published_copies_too(): void
    {
        $this->options = array_fill_keys(['rh_shop_hashid', 'prq_v1_storefront', 'prq_v2_quizzes', 'prq_v2_assistants', 'prq_v2_storefront',
            'prq_v2_picked_metafields', 'prq_v2_admin_nav', 'prq_embeds'], 'left behind') + ['unrelated' => 1];
        mkdir($this->uploads . '/prq-v2');
        touch($this->uploads . '/prq-v2/quiz-abc.html.json');
        Functions\expect('wp_remote_post')->never();
        $this->uninstall();
        $this->assertDirectoryDoesNotExist($this->uploads . '/prq-v2');
        $this->assertSame(['unrelated' => 1], $this->options);
    }

    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    public function test_stopping_while_woocommerce_is_off_still_stops_our_webhooks(bool $uninstall): void
    {
        $db = $GLOBALS['wpdb'];
        $db->shouldReceive('get_var')->with('webhook table')->andReturn('wp_wc_webhooks');
        $db->shouldReceive('prepare')->with('SELECT webhook_id FROM wp_wc_webhooks WHERE name LIKE %s AND delivery_url LIKE %s', 'RevenueHunt V2 %', '%/api/woocommerce/orders')->andReturn('our webhooks');
        $db->shouldReceive('get_col')->with('our webhooks')->andReturn(['41']);
        $db->shouldReceive('update')->once()->with('wp_wc_webhooks', ['status' => 'paused'], ['webhook_id' => '41']);
        $db->shouldReceive('delete')->times((int) $uninstall)->with('wp_wc_webhooks', ['webhook_id' => '41']);
        $cleared = [];
        Functions\when('wp_cache_delete')->alias(function ($key, $group = '') use (&$cleared) { $cleared[] = "$group:$key"; return true; });
        Functions\when('delete_transient')->justReturn(true);
        Functions\when('wp_remote_post')->justReturn([]);
        $uninstall ? $this->uninstall() : \Product_Recommendation_Quiz_For_Ecommerce_Deactivator::deactivate();
        $this->assertContains('webhooks:41', $cleared);
        $this->assertSame(!$uninstall, isset($this->options[V2::OPTION]));
    }

    public function test_the_other_edition_keeps_the_shared_connection(): void
    {
        $other = 'product-recommendation-quiz-for-woocommerce/product-recommendation-quiz-for-woocommerce.php';
        $options = $this->options;
        Functions\when('is_plugin_active')->alias(fn($plugin) => $plugin === $other);
        Functions\expect('wc_get_webhook')->never();
        Functions\expect('wp_remote_post')->never();
        \Product_Recommendation_Quiz_For_Ecommerce_Deactivator::deactivate();
        mkdir(dirname(WP_PLUGIN_DIR . '/' . $other), 0777, true);
        touch(WP_PLUGIN_DIR . '/' . $other);
        try {
            $this->uninstall();
        } finally {
            unlink(WP_PLUGIN_DIR . '/' . $other);
            rmdir(dirname(WP_PLUGIN_DIR . '/' . $other));
            rmdir(WP_PLUGIN_DIR);
        }
        $this->assertSame($options, $this->options);
    }

    public function test_deactivating_both_editions_together_stops_the_webhooks(): void
    {
        // WordPress saves the list of active plugins only after both hooks have run.
        $other = 'product-recommendation-quiz-for-woocommerce/product-recommendation-quiz-for-woocommerce.php';
        Functions\when('is_plugin_active')->justReturn(true);
        do_action('deactivate_' . $other);
        $this->webhooks('paused');
        $this->unschedule();
        \Product_Recommendation_Quiz_For_Ecommerce_Deactivator::deactivate();
    }

    public function test_a_network_activation_resumes_every_site(): void
    {
        Functions\when('is_multisite')->justReturn(true);
        Functions\when('get_sites')->justReturn([1, 2]);
        $visited = [];
        Functions\when('switch_to_blog')->alias(function ($id) use (&$visited) { $visited[] = $id; });
        Functions\when('restore_current_blog')->justReturn(true);
        Functions\when('add_option')->justReturn(true);
        $resumed = 0;
        Functions\when('update_option')->alias(function ($key) use (&$resumed) { $resumed += (int) ($key === V2::REACTIVATED); return true; });
        product_recommendation_quiz_for_ecommerce_activate(true);
        $this->assertSame([[1, 2], 2], [$visited, $resumed]);
    }

    public function test_a_network_deactivation_and_uninstall_reach_every_site(): void
    {
        unset($this->options[V2::OPTION]['webhook_ids']);
        $connected = $this->options;
        $this->options = [];
        $site = 1;
        $visited = [];
        // Only the second site is connected.
        Functions\when('wp_remote_post')->alias(function () use (&$site) { $this->assertSame(2, $site); return []; });
        Functions\when('is_multisite')->justReturn(true);
        Functions\when('get_sites')->justReturn([1, 2]);
        Functions\when('switch_to_blog')->alias(function ($id) use (&$site, &$connected) { $site = $id; if ($id === 2) $this->options = $connected; });
        Functions\when('restore_current_blog')->alias(function () use (&$site, &$connected) { if ($site === 2) $connected = $this->options; $this->options = []; $site = 1; });
        Functions\when('wp_cache_delete')->alias(function ($key) use (&$site, &$visited) { if ($key === 'rh_token') $visited[] = $site; return true; });
        product_recommendation_quiz_for_ecommerce_deactivate(true);
        product_recommendation_quiz_for_ecommerce_deactivate(false);
        $this->uninstall();
        $this->assertSame([1, 2, 1, 1, 2], $visited);
        $this->assertSame([], $connected);
    }

    public function test_a_network_deactivation_leaves_a_site_that_activated_the_plugin_itself(): void
    {
        $this->options['active_plugins'] = ['prq/prq.php'];
        $options = $this->options;
        Functions\when('plugin_basename')->justReturn('prq/prq.php');
        Functions\when('is_multisite')->justReturn(true);
        Functions\when('get_sites')->justReturn([1]);
        Functions\when('switch_to_blog')->justReturn(true);
        Functions\when('restore_current_blog')->justReturn(true);
        Functions\expect('wc_get_webhook')->never();
        product_recommendation_quiz_for_ecommerce_deactivate(true);
        $this->assertSame($options, $this->options);
    }

    public function test_the_nightly_check_resumes_webhooks_that_woocommerce_disabled(): void
    {
        foreach ($this->webhooks('active') as $webhook) {
            $webhook->shouldReceive('get_status')->andReturn('disabled');
            $webhook->shouldReceive('get_failure_count')->andReturn(6);
            $webhook->shouldReceive('set_failure_count', 'set_pending_delivery');
        }
        Functions\when('as_has_scheduled_action')->justReturn(false);
        Functions\when('as_schedule_single_action')->justReturn(1);
        Functions\when('wp_timezone')->justReturn(new \DateTimeZone('UTC'));
        (new \Product_Recommendation_Quiz_For_Ecommerce_V2_Catalog())->schedule_nightly();
    }

    public function test_the_next_admin_page_resumes_webhooks_reactivated_while_woocommerce_was_off(): void
    {
        $this->options[V2::REACTIVATED] = 1;
        foreach ($this->webhooks('active') as $webhook) {
            $webhook->shouldReceive('get_status')->andReturn('paused');
            $webhook->shouldReceive('set_failure_count', 'set_pending_delivery');
        }
        Functions\when('as_has_scheduled_action')->justReturn(true);
        Functions\when('is_admin')->justReturn(true);
        (new \Product_Recommendation_Quiz_For_Ecommerce_V2_Catalog())->schedule_nightly();
        $this->assertArrayNotHasKey(V2::REACTIVATED, $this->options);
    }

    public function test_a_connect_that_never_finishes_does_not_stop_a_deactivation(): void
    {
        $GLOBALS['wpdb']->shouldReceive('get_var')->with('connection lock')->andReturn('0');
        $this->webhooks('paused');
        $this->unschedule();
        \Product_Recommendation_Quiz_For_Ecommerce_Deactivator::deactivate();
        $this->assertArrayHasKey(V2::OPTION, $this->options);
    }
}
