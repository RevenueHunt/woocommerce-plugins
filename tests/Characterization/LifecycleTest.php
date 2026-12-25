<?php

namespace RevenueHunt\PRQ\Tests\Characterization;

use Brain\Monkey\Functions;
use RevenueHunt\PRQ\Tests\TestCase;

// The deactivator is loaded lazily by the plugin (only inside the activation
// hooks), so pull it in explicitly for the unit harness.
require_once dirname(__DIR__, 2) . '/src/includes/class-product-recommendation-quiz-for-ecommerce-deactivator.php';

/**
 * LOW-3: deactivation must NOT destroy stored credentials — only uninstall does.
 * Destroying them on deactivate would cut the store's connection.
 */
final class LifecycleTest extends TestCase
{
    private const OPTION_KEYS = ['rh_shop_hashid', 'rh_api_key', 'rh_domain', 'rh_token'];

    public function test_deactivate_preserves_credentials(): void
    {
        // Cache may be cleared, but options must NOT be deleted on deactivate.
        Functions\when('wp_cache_delete')->justReturn(true);
        Functions\expect('delete_option')->never();

        \Product_Recommendation_Quiz_For_Ecommerce_Deactivator::deactivate();
    }

    public function test_deactivate_clears_object_cache(): void
    {
        Functions\when('delete_option')->justReturn(true);
        $cleared = [];
        Functions\when('wp_cache_delete')->alias(function ($key, $group) use (&$cleared) { $cleared[] = [$key, $group]; return true; });

        \Product_Recommendation_Quiz_For_Ecommerce_Deactivator::deactivate();
        $this->assertSame(array_map(fn($key) => [$key, 'options'], self::OPTION_KEYS), $cleared);
    }

    public function test_v1_uninstall_removes_exactly_the_plugin_options_and_cache_entries(): void
    {
        if (!defined('WP_UNINSTALL_PLUGIN')) define('WP_UNINSTALL_PLUGIN', true);
        $deleted = [];
        $cache = [];
        Functions\when('delete_option')->alias(function ($key) use (&$deleted) { $deleted[] = $key; return true; });
        Functions\when('wp_cache_delete')->alias(function ($key, $group) use (&$cache) { $cache[] = [$key, $group]; return true; });
        Functions\when('wp_upload_dir')->justReturn(['basedir' => sys_get_temp_dir() . '/prq-no-such-folder']);
        $GLOBALS['wpdb']->shouldReceive('esc_like')->andReturnArg(0);
        $GLOBALS['wpdb']->shouldReceive('get_var')->andReturn(null); // No WooCommerce tables.
        Functions\expect('wp_remote_post')->never();
        Functions\expect('as_unschedule_all_actions')->never();
        Functions\expect('wp_delete_file')->never();

        require dirname(__DIR__, 2) . '/src/uninstall.php';

        $this->assertSame([
            'prq_v2_quizzes', 'prq_v2_assistants', 'prq_v2_storefront', 'prq_v1_storefront', 'prq_v2_picked_metafields',
            'prq_v2_admin_nav', 'prq_v2_reactivated', 'prq_v2_connection', ...self::OPTION_KEYS, 'prq_embeds',
        ], $deleted);
        $this->assertSame(array_map(fn($key) => [$key, 'options'], self::OPTION_KEYS), array_slice($cache, -4));
    }

    public function test_uninstall_cleanup_deletes_all_credentials(): void
    {
        // The destructive path (used by uninstall.php) still removes every key.
        Functions\when('wp_cache_delete')->justReturn(true);
        foreach (self::OPTION_KEYS as $key) {
            Functions\expect('delete_option')->once()->with($key);
        }
        Functions\expect('delete_option')->once()->with('prq_embeds');

        \Product_Recommendation_Quiz_For_Ecommerce_Deactivator::cleanup(true);
    }
}
