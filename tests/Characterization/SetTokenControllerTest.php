<?php

namespace RevenueHunt\PRQ\Tests\Characterization;

use Brain\Monkey\Functions;
use RevenueHunt\PRQ\Tests\TestCase;
use Product_Recommendation_Quiz_For_Ecommerce_Rest_Set_Token_Controller as Controller;
use WP_REST_Request;

/**
 * Characterization for the "only set if empty" semantics of the token handler
 * (the option-write contract the monolith relies on).
 */
final class SetTokenControllerTest extends TestCase
{
    private function controller(): Controller
    {
        return new Controller();
    }

    /* ---------- check_woocommerce_permission(): administrator-only gate ---------- */

    public function test_permission_granted_for_administrator(): void
    {
        Functions\when('get_current_user_id')->justReturn(7);
        Functions\when('current_user_can')->alias(fn($cap) => $cap === 'manage_options');

        $this->assertTrue($this->controller()->check_woocommerce_permission());
    }

    public function test_permission_denied_for_shop_manager(): void
    {
        // A Shop Manager holds manage_woocommerce but not manage_options.
        Functions\when('get_current_user_id')->justReturn(7);
        Functions\when('current_user_can')->alias(fn($cap) => $cap === 'manage_woocommerce');

        $result = $this->controller()->check_woocommerce_permission();

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame(403, $result->get_error_data()['status']);
    }

    public function test_permission_denied_when_logged_out(): void
    {
        Functions\when('get_current_user_id')->justReturn(0);
        Functions\when('current_user_can')->justReturn(true);

        $result = $this->controller()->check_woocommerce_permission();

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame(403, $result->get_error_data()['status']);
    }

    /* ---------- handle(): only-set-if-empty option contract ---------- */

    public function test_handle_writes_credentials_when_absent(): void
    {
        Functions\when('get_transient')->justReturn(0);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('get_option')->justReturn(false); // no stored credentials yet

        $writes = [];
        Functions\when('update_option')->alias(function ($key, $value) use (&$writes) {
            $writes[$key] = $value;
            return true;
        });

        $req = new WP_REST_Request([
            'shop_hashid' => 'abc123',
            'api_key'     => 'validkey123',
        ]);
        $this->controller()->handle($req);

        $this->assertSame('abc123', $writes[PRQ_OPTION_SHOP_HASHID] ?? null);
        $this->assertSame('validkey123', $writes[PRQ_OPTION_API_KEY] ?? null);
    }

    public function test_handle_does_not_overwrite_existing_credentials(): void
    {
        Functions\when('get_transient')->justReturn(0);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('get_option')->justReturn('already-set'); // credentials present

        Functions\expect('update_option')->never();

        $req = new WP_REST_Request([
            'shop_hashid' => 'new456',
            'api_key'     => 'newkey456',
        ]);
        $result = $this->controller()->handle($req);

        $this->assertSame('already-set', $result);
    }
}
