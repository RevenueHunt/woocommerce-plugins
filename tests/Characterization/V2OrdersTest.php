<?php

namespace RevenueHunt\PRQ\Tests\Characterization;

use Brain\Monkey\Functions;
use RevenueHunt\PRQ\Tests\TestCase;
use Product_Recommendation_Quiz_For_Ecommerce_V2_Orders as Orders;

final class V2OrdersTest extends TestCase
{
    public function test_store_api_extension_survives_cart_session_and_becomes_order_meta(): void
    {
        $orders = new Orders();
        $data = $orders->cart_data(['cart_item_data' => ['other' => 'preserved']], new \WP_REST_Request(['extensions' => ['prq' => ['__quiz_response_id' => 'response-123', '__assistant_chat_id' => 'chat-456', 'unknown' => 'ignored']]]));
        $this->assertSame(['other' => 'preserved', 'prq' => ['__quiz_response_id' => 'response-123', '__assistant_chat_id' => 'chat-456']], $data['cart_item_data']);
        $cart = \Mockery::mock();
        $cart->shouldReceive('get_cart')->andReturn([$data['cart_item_data']]);
        Functions\when('WC')->justReturn((object) ['cart' => $cart]);
        $meta = [];
        $order = \Mockery::mock('WC_Order');
        $order->shouldReceive('get_meta')->andReturnUsing(fn($key) => $meta[$key] ?? '');
        $order->shouldReceive('update_meta_data')->with('_prq_quiz_response_id', 'response-123')->once()->andReturnUsing(function ($key, $value) use (&$meta) { $meta[$key] = $value; });
        $order->shouldReceive('update_meta_data')->with('_prq_assistant_chat_id', 'chat-456')->once()->andReturnUsing(function ($key, $value) use (&$meta) { $meta[$key] = $value; });
        $orders->attribute_order($order);
        $this->assertSame(['_prq_quiz_response_id' => 'response-123', '_prq_assistant_chat_id' => 'chat-456'], $meta);
    }

    public function test_lookup_requires_email_and_order_number(): void
    {
        Functions\when('is_email')->alias(fn($value) => filter_var($value, FILTER_VALIDATE_EMAIL));
        Functions\expect('wc_get_orders')->never();
        $result = (new Orders())->lookup(new \WP_REST_Request(['number' => '123', 'email' => 'bad']));
        $this->assertSame('prq_invalid_order', $result->get_error_code());
    }
    public function test_lookup_stops_after_ten_full_pages(): void
    {
        Functions\when('is_email')->justReturn(true);
        $order = \Mockery::mock('WC_Order');
        $order->shouldReceive('get_order_number')->andReturn('other');
        $pages = [];
        Functions\when('wc_get_orders')->alias(function ($args) use (&$pages, $order) {
            $pages[] = $args['page'];
            $this->assertSame(50, $args['limit']);
            $this->assertSame('customer@example.com', $args['billing_email']);
            if (count($pages) > 10) return []; // Bound the test even before the fix.
            return array_fill(0, 50, $order);
        });
        $result = (new Orders())->lookup(new \WP_REST_Request(['number' => 'missing', 'email' => 'customer@example.com']));
        $this->assertSame(range(1, 10), $pages);
        $this->assertSame('prq_order_not_found', $result->get_error_code());
        $this->assertSame(404, $result->get_error_data()['status']);
    }

    #[\PHPUnit\Framework\Attributes\TestWith([1])]
    #[\PHPUnit\Framework\Attributes\TestWith([10])]
    public function test_lookup_returns_matching_order_through_the_last_allowed_page(int $matchPage): void
    {
        Functions\when('is_email')->justReturn(true);
        $other = \Mockery::mock('WC_Order');
        $other->shouldReceive('get_order_number')->andReturn('other');
        $match = \Mockery::mock('WC_Order');
        $match->shouldReceive('get_order_number')->andReturn('custom-123');
        $match->shouldReceive('get_billing_email')->andReturn('CUSTOMER@example.com');
        $match->shouldReceive('get_items')->andReturn([]);
        $match->shouldReceive('get_meta')->with('_wc_shipment_tracking_items')->andReturn([]);
        $match->shouldReceive('get_status')->andReturn('completed');
        $match->shouldReceive('get_currency')->andReturn('USD');
        Functions\expect('wc_get_orders')->times($matchPage)->andReturnUsing(fn($args) => $args['page'] === $matchPage ? [$match] : array_fill(0, 50, $other));
        $result = (new Orders())->lookup(new \WP_REST_Request(['number' => 'custom-123', 'email' => 'customer@example.com']));
        $this->assertSame(200, $result->get_status());
        $this->assertSame(['number' => 'custom-123', 'status' => 'completed', 'currency' => 'USD', 'items' => [], 'tracking' => []], $result->get_data());
    }

}
