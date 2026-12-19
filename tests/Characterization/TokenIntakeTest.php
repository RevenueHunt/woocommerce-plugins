<?php

namespace RevenueHunt\PRQ\Tests\Characterization;

use Brain\Monkey\Functions;
use RevenueHunt\PRQ\Tests\TestCase;
use Product_Recommendation_Quiz_For_Ecommerce_Rest_Set_Token_Controller as Controller;
use WP_Error;
use WP_REST_Request;

/**
 * Characterization tests for the token-intake path: rate limiting and input
 * validation.
 */
final class TokenIntakeTest extends TestCase
{
    /* ---------- prq_validate_shop_hashid (pure) ---------- */

    public function test_validate_shop_hashid_accepts_alphanumeric(): void
    {
        $this->assertTrue(Controller::validate_shop_hashid('abc123XYZ'));
    }

    public function test_validate_shop_hashid_rejects_symbols(): void
    {
        $this->assertFalse(Controller::validate_shop_hashid('abc-123'));
        $this->assertFalse(Controller::validate_shop_hashid('abc 123'));
        $this->assertFalse(Controller::validate_shop_hashid('drop;table'));
    }

    public function test_validate_shop_hashid_rejects_empty(): void
    {
        $this->assertFalse(Controller::validate_shop_hashid(''));
    }

    /* ---------- prq_check_rate_limit ---------- */

    public function test_rate_limit_allows_when_under_threshold(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
        Functions\when('get_transient')->justReturn(3);
        Functions\when('set_transient')->justReturn(true);

        $this->assertTrue((new Controller())->check_rate_limit());
    }

    public function test_rate_limit_returns_429_at_threshold(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
        Functions\when('get_transient')->justReturn(10);

        $result = (new Controller())->check_rate_limit();
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('rate_limited', $result->get_error_code());
        $this->assertSame(['status' => 429], $result->get_error_data());
    }

    public function test_rate_limit_no_ip_is_throttled_not_open(): void
    {
        // MED-1 fix: no determinable IP must NOT fail open — it is throttled
        // through a shared bucket and still 429s at the threshold.
        $captured = null;
        Functions\when('get_transient')->justReturn(0);
        Functions\when('set_transient')->alias(function ($key, $val, $exp) use (&$captured) {
            $captured = $key;
            return true;
        });

        $this->assertTrue((new Controller())->check_rate_limit());        // counted, not bypassed
        $this->assertSame('prq_rate_unknown', $captured); // shared bucket

        Functions\when('get_transient')->justReturn(10);
        $this->assertInstanceOf(WP_Error::class, (new Controller())->check_rate_limit());
    }

    public function test_rate_limit_ignores_spoofed_xff_uses_remote_addr(): void
    {
        // MED-1 fix: with no trusted proxy, a spoofable XFF header is ignored;
        // the throttle keys on REMOTE_ADDR.
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4, 9.9.9.9';
        $_SERVER['REMOTE_ADDR']          = '203.0.113.7';

        $captured = null;
        Functions\when('apply_filters')->justReturn(false); // proxy not trusted
        Functions\when('get_transient')->justReturn(0);
        Functions\when('set_transient')->alias(function ($key, $val, $exp) use (&$captured) {
            $captured = $key;
            return true;
        });

        (new Controller())->check_rate_limit();

        $this->assertSame('prq_rate_' . md5('203.0.113.7'), $captured);
    }

    public function test_rate_limit_trusts_xff_only_behind_configured_proxy(): void
    {
        // MED-1 fix: when explicitly behind a trusted proxy, trust the
        // proxy-appended (LAST) entry, not the client-supplied head.
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4, 198.51.100.9';
        $_SERVER['REMOTE_ADDR']          = '203.0.113.7';

        $captured = null;
        Functions\when('apply_filters')->justReturn(true); // proxy trusted
        Functions\when('get_transient')->justReturn(0);
        Functions\when('set_transient')->alias(function ($key, $val, $exp) use (&$captured) {
            $captured = $key;
            return true;
        });

        (new Controller())->check_rate_limit();

        $this->assertSame('prq_rate_' . md5('198.51.100.9'), $captured);
    }

    /* ---------- LOW-4: credential format validation ---------- */

    public function test_credential_format_accepts_realistic_keys(): void
    {
        $this->assertTrue(Controller::validate_credential_format('AbC123def456'));            // alnum
        $this->assertTrue(Controller::validate_credential_format('aGVsbG8+d29ybGQ/Zm9v=='));  // base64
        $this->assertTrue(Controller::validate_credential_format('550e8400-e29b-41d4-a716-446655440000')); // uuid
    }

    public function test_credential_format_rejects_malformed(): void
    {
        $this->assertFalse(Controller::validate_credential_format(''));               // empty
        $this->assertFalse(Controller::validate_credential_format('has space'));      // whitespace
        $this->assertFalse(Controller::validate_credential_format("ctrl\x00char"));   // control char
        $this->assertFalse(Controller::validate_credential_format(str_repeat('a', 256))); // oversized
    }

    public function test_set_token_rejects_malformed_api_key(): void
    {
        Functions\when('get_transient')->justReturn(0);
        Functions\when('set_transient')->justReturn(true);

        $req = new WP_REST_Request([
            'shop_hashid' => 'abc123',
            'api_key'     => 'bad key with spaces',
        ]);

        $result = (new Controller())->handle($req);
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_api_key', $result->get_error_code());
        $this->assertSame(['status' => 400], $result->get_error_data());
    }
}
