<?php

namespace RevenueHunt\PRQ\Tests\Characterization;

use Brain\Monkey\Functions;
use RevenueHunt\PRQ\Tests\TestCase;
use Product_Recommendation_Quiz_For_Ecommerce_Admin_Menu as Menu;
use Product_Recommendation_Quiz_For_Ecommerce_V2_Admin_Nav as Nav;

final class V2AdminNavTest extends TestCase
{
    private array $getBefore;
    /** The stored menu option (false: none). */
    private $saved = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->newRequest();
        $this->getBefore = $_GET;
        $_GET = ['page' => 'prqfw'];
        if (!defined('DAY_IN_SECONDS')) define('DAY_IN_SECONDS', 86400);
        $this->saved = false;
        Functions\when('get_option')->alias(fn($name) => $name === Nav::OPTION ? $this->saved : ['mode' => 'v2', 'admin_url' => 'https://admin.example.com/v2']);
        Functions\when('get_locale')->justReturn('en_US');
        Functions\when('esc_html')->alias(fn($text) => htmlspecialchars($text, ENT_QUOTES));
        Functions\when('wp_remote_retrieve_response_code')->alias(fn($response) => $response['response']['code']);
        Functions\when('wp_remote_retrieve_body')->alias(fn($response) => $response['body']);
    }

    protected function tearDown(): void
    {
        $_GET = $this->getBefore;
        $this->newRequest();
        parent::tearDown();
    }

    /** Simulate PHP clearing request-local statics without adding a production reset API. */
    private function newRequest(): void
    {
        (new \ReflectionProperty(Nav::class, 'request_items'))->setValue(null, []);
    }

    private function items(): array
    {
        return [['path' => '/home', 'label' => 'Home'], ['path' => '/quizzes', 'label' => 'Quizzes'], ['path' => '/assistants', 'label' => 'Assistants']];
    }

    private function source(): string
    {
        return md5('https://admin.example.com/v2|en_US');
    }

    /** The stored menu, refreshed `$in` seconds from now. */
    private function saved(array $items, int $in): array
    {
        return ['source' => $this->source(), 'items' => $items, 'refresh_at' => time() + $in];
    }

    /** update_option writes the stored menu that get_option reads back. */
    private function storeUpdates(): void
    {
        Functions\when('update_option')->alias(function ($name, $value, $autoload) {
            $this->assertSame(Nav::OPTION, $name);
            $this->assertTrue($autoload);
            $this->saved = $value;
            return true;
        });
    }

    public function test_v2_submenus_follow_the_fetched_list_and_keep_it_for_a_day(): void
    {
        $this->storeUpdates();
        Functions\expect('wp_safe_remote_get')->once()->with('https://admin.example.com/v2/api/admin-nav?platform=woocommerce&locale=en_US', \Mockery::on(fn($args) => $args['timeout'] <= 3))
            ->andReturn(['response' => ['code' => 200], 'body' => json_encode(['items' => $this->items()])]);
        Functions\expect('add_menu_page')->once();
        $submenus = [];
        Functions\when('add_submenu_page')->alias(function (...$args) use (&$submenus) { $submenus[] = $args; });
        (new Menu('prq', 'test'))->my_plugin_menu();
        (new \Product_Recommendation_Quiz_For_Ecommerce_Admin_Embeds_Page())->add_menu();
        $this->assertSame(['Home', 'Quizzes', 'Assistants'], array_column($submenus, 2));
        $this->assertSame(['prqfw', 'prqfw&path=%2Fquizzes', 'prqfw&path=%2Fassistants'], array_column($submenus, 4));
        foreach ($submenus as $args) {
            $this->assertSame('prqfw', $args[0]);
            $this->assertSame('manage_options', $args[3]);
            $this->assertSame('prquiz_options', $args[5][1]);
        }
        $this->assertSame($this->items(), $this->saved['items']);
        $this->assertEqualsWithDelta(time() + DAY_IN_SECONDS, $this->saved['refresh_at'], 5);
        $this->newRequest();
        $this->assertSame($this->items(), Nav::items()); // Stored, no second HTTP call.
    }

    public function test_failed_fetch_is_memoized_and_the_next_request_waits_five_minutes(): void
    {
        $this->storeUpdates();
        Functions\expect('wp_safe_remote_get')->once()->andReturn(new \WP_Error('timeout', 'Request timed out'));
        $this->assertSame([], Nav::items());
        $this->assertSame([], Nav::items());
        $this->assertEqualsWithDelta(time() + 5 * MINUTE_IN_SECONDS, $this->saved['refresh_at'], 5);
        $this->newRequest();
        $this->assertSame([], Nav::items());
    }

    // W1, 5 Dec: the menu expired between two admin pages, and every screen but the plugin's showed no submenu.
    #[\PHPUnit\Framework\Attributes\TestWith(['other-plugin'], 'another plugin screen')]
    #[\PHPUnit\Framework\Attributes\TestWith([null], 'dashboard')]
    public function test_a_menu_due_for_refresh_still_shows_its_submenus_elsewhere($page): void
    {
        $_GET = $page === null ? [] : ['page' => $page];
        $this->saved = $this->saved($this->items(), -1);
        Functions\expect('wp_safe_remote_get')->never();
        Functions\expect('update_option')->never();
        Functions\expect('add_menu_page')->once();
        Functions\expect('add_submenu_page')->times(3);
        (new Menu('prq', 'test'))->my_plugin_menu();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unavailableLists')]
    public function test_a_failed_refresh_keeps_the_last_menu_for_five_minutes($response): void
    {
        $this->saved = $this->saved($this->items(), -1);
        $this->storeUpdates();
        Functions\expect('wp_safe_remote_get')->once()->andReturn($response);
        Functions\expect('add_menu_page')->once();
        Functions\expect('add_submenu_page')->times(3);
        (new Menu('prq', 'test'))->my_plugin_menu();
        $this->assertSame($this->items(), $this->saved['items']);
        $this->assertEqualsWithDelta(time() + 5 * MINUTE_IN_SECONDS, $this->saved['refresh_at'], 5);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unavailableLists')]
    public function test_fetch_failure_or_invalid_list_without_a_menu_keeps_only_the_main_item($response): void
    {
        $this->storeUpdates();
        Functions\expect('wp_safe_remote_get')->once()->andReturn($response);
        Functions\expect('add_menu_page')->once();
        Functions\expect('add_submenu_page')->never();
        (new Menu('prq', 'test'))->my_plugin_menu();
        $this->assertSame([], $this->saved['items']);
    }

    public function test_the_plugin_page_refetches_a_menu_due_for_refresh_or_from_another_admin_or_locale(): void
    {
        $this->storeUpdates();
        $this->saved = ['source' => md5('https://admin.example.com/v2|de_DE'), 'items' => [['path' => '/home', 'label' => 'Start']], 'refresh_at' => time() + DAY_IN_SECONDS];
        Functions\expect('wp_safe_remote_get')->twice()->andReturn(['response' => ['code' => 200], 'body' => json_encode(['items' => $this->items()])]);
        $this->assertSame($this->items(), Nav::items());
        $this->saved['refresh_at'] = time();
        $this->newRequest();
        $this->assertSame($this->items(), Nav::items());
        $this->newRequest();
        $this->assertSame($this->items(), Nav::items()); // Fresh: no third call.
    }

    #[\PHPUnit\Framework\Attributes\TestWith([false, 'other-plugin'], 'cold plugin screen')]
    #[\PHPUnit\Framework\Attributes\TestWith([false, null], 'cold dashboard')]
    #[\PHPUnit\Framework\Attributes\TestWith([false, ['prqfw']], 'invalid page')]
    #[\PHPUnit\Framework\Attributes\TestWith([true, 'other-plugin'], 'warm cache')]
    public function test_unrelated_admin_screen_never_fetches_navigation(bool $warm, $page): void
    {
        $_GET = $page === null ? [] : ['page' => $page];
        $this->saved = $warm ? $this->saved($this->items(), DAY_IN_SECONDS) : false;
        Functions\expect('wp_safe_remote_get')->never();
        Functions\expect('wp_remote_get')->never();
        Functions\expect('update_option')->never();
        Functions\expect('add_menu_page')->once();
        Functions\expect('add_submenu_page')->times($warm ? 3 : 0);
        (new Menu('prq', 'test'))->my_plugin_menu();
        $this->assertSame($warm ? $this->items() : [], Nav::items());
    }

    public static function unavailableLists(): array
    {
        return [
            'network' => [new \WP_Error('timeout', 'Request timed out')],
            'status' => [['response' => ['code' => 503], 'body' => 'unavailable']],
            'path' => [['response' => ['code' => 200], 'body' => '{"items":[{"path":"https://other.example/","label":"Home"}]}']],
            'markup' => [['response' => ['code' => 200], 'body' => '{"items":[{"path":"/home","label":"<b>Home</b>"}]}']],
        ];
    }

    public function test_v1_keeps_its_original_main_and_display_menu_without_fetching(): void
    {
        Functions\when('get_option')->justReturn(false);
        Functions\expect('wp_safe_remote_get')->never();
        Functions\expect('add_menu_page')->once();
        Functions\expect('add_submenu_page')->once()->with('prqfw', 'Display', 'Display', 'manage_options', 'prqfw-display', \Mockery::type('array'));
        (new Menu('prq', 'test'))->my_plugin_menu();
        (new \Product_Recommendation_Quiz_For_Ecommerce_Admin_Embeds_Page())->add_menu();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('destinations')]
    public function test_launch_to_is_only_an_exact_advertised_path($path, ?string $expected): void
    {
        $_GET['path'] = $path;
        $this->saved = $this->saved($this->items(), DAY_IN_SECONDS);
        $connection = ['mode' => 'v2', 'admin_url' => 'https://admin.example.com/v2', 'shop' => 'wc-demo', 'shared_secret' => str_repeat('s', 32)];
        Functions\when('get_option')->alias(fn($name) => match ($name) { 'prq_v2_connection' => $connection, Nav::OPTION => $this->saved, default => false }); // No V1 shop: no operator capture.
        Functions\when('wp_json_encode')->alias('json_encode');
        Functions\when('wp_generate_uuid4')->justReturn('test-jti');
        Functions\when('wp_get_current_user')->justReturn((object) ['ID' => 1, 'user_email' => 'admin@example.test', 'display_name' => 'Admin']);
        $url = (new \Product_Recommendation_Quiz_For_Ecommerce_Admin_Oauth_Url_Builder())->prquiz_get_oauth_url();
        parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
        $this->assertNotEmpty($query['token']);
        $this->assertNull(parse_url($url, PHP_URL_FRAGMENT));
        $this->assertSame($expected, $query['to'] ?? null);
    }

    public static function destinations(): array
    {
        return [['/assistants', '/assistants'], ['/not-advertised', null], ['<b>/assistants</b>', null], [['/assistants'], null]];
    }
}
