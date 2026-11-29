<?php

namespace RevenueHunt\PRQ\Tests\Characterization;

use Brain\Monkey\Functions;
use RevenueHunt\PRQ\Tests\TestCase;
use Product_Recommendation_Quiz_For_Ecommerce_Admin_Page;

/**
 * Characterization tests for the admin settings page orchestration.
 *
 * Pins the two cheapest, highest-value dispatch branches of prquiz_options():
 * the manage_options permission gate, and the WooCommerce-missing prerequisite
 * (which returns before the HTTPS/define block). Deeper branches define
 * constants and are covered indirectly via DiagnosticsTest.
 */
final class AdminPageTest extends TestCase
{
    private function page(): Product_Recommendation_Quiz_For_Ecommerce_Admin_Page
    {
        return new Product_Recommendation_Quiz_For_Ecommerce_Admin_Page();
    }

    public function test_options_blocks_users_without_manage_options(): void
    {
        Functions\when('current_user_can')->justReturn(false);
        Functions\when('esc_html__')->returnArg();
        // wp_die halts in production; emulate by throwing so dispatch stops here.
        Functions\when('wp_die')->alias(function () {
            throw new \RuntimeException('wp_die called');
        });

        $this->expectException(\RuntimeException::class);
        $this->page()->prquiz_options();
    }

    public function test_options_shows_woocommerce_missing_when_woocommerce_absent(): void
    {
        Functions\when('current_user_can')->justReturn(true);
        Functions\when('site_url')->justReturn('https://example.com');
        Functions\when('wp_parse_url')->justReturn('example.com');
        Functions\when('esc_html__')->returnArg();
        // woocommerce_missing() assembles a whole sentence and outputs it via
        // wp_kses(); identity is enough to assert the rendered copy.
        Functions\when('wp_kses')->returnArg();

        // WooCommerce class is not defined in the test harness, so the
        // prerequisite check fails naturally and the notice is rendered.
        ob_start();
        $this->page()->prquiz_options();
        $html = ob_get_clean();

        $this->assertStringContainsString('requires the WooCommerce plugin', $html);
    }
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    public function test_iframe_referrer_policy_is_v2_only(bool $v2): void
    {
        Functions\when('get_option')->justReturn($v2 ? ['mode' => 'v2'] : false);
        Functions\when('wp_enqueue_script')->justReturn(true);
        Functions\when('plugin_dir_url')->justReturn('https://shop.example/plugin/');
        Functions\when('esc_url')->returnArg();
        Functions\when('esc_html__')->returnArg();
        Functions\when('wp_kses')->returnArg();
        Functions\when('esc_attr_e')->alias(fn($s) => print $s);
        Functions\when('esc_html_e')->alias(fn($s) => print $s);
        $builder = \Mockery::mock('Product_Recommendation_Quiz_For_Ecommerce_Admin_Oauth_Url_Builder');
        $builder->shouldReceive('prquiz_get_oauth_url')->once()->andReturn($v2 ? 'https://admin.example/auth/woocommerce?token=test' : 'https://admin.example/oauth');
        ob_start();
        (new Product_Recommendation_Quiz_For_Ecommerce_Admin_Page(null, $builder))->prquiz_authenticated_visit();
        $html = ob_get_clean();
        if ($v2) {
            $this->assertStringContainsString('src="https://admin.example/auth/woocommerce?token=test"', $html);
            $this->assertStringContainsString('referrerpolicy="no-referrer"', $html);
            $this->assertStringContainsString('allow="microphone"', $html);
        } else {
            $this->assertStringNotContainsString('referrerpolicy=', $html);
            $this->assertStringNotContainsString('allow="microphone"', $html);
        }
    }

}
