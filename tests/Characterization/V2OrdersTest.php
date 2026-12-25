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

    private function webhook(string $status = 'active', int $failures = 0, string $name = 'RevenueHunt V2 order.created', string $url = 'https://api.example.com/api/woocommerce/orders'): \Mockery\MockInterface
    {
        return \Mockery::mock('WC_Webhook', ['get_status' => $status, 'get_failure_count' => $failures, 'get_name' => $name, 'get_delivery_url' => $url]);
    }

    /** @param array<int, \Mockery\MockInterface> $webhooks All webhooks of the store; the connection records $ids. */
    private function store(array $webhooks, ?array $ids = [41], bool $reactivated = false): void
    {
        $connection = $ids === null ? false : ['mode' => 'v2', 'webhook_ids' => $ids];
        Functions\when('get_option')->alias(fn($key, $default = false) => ['prq_v2_connection' => $connection, 'prq_v2_reactivated' => $reactivated][$key] ?? $default);
        Functions\when('wc_get_webhook')->alias(fn($id) => $webhooks[$id] ?? null);
        \Mockery::mock('overload:WC_Data_Store')->shouldReceive('load')->with('webhook')
            ->andReturn(\Mockery::mock(['search_webhooks' => array_keys($webhooks)]));
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function test_our_webhooks_send_only_the_order_id_total_and_attribution(): void
    {
        $this->store([41 => $this->webhook(), 42 => $this->webhook('active', 0, 'RevenueHunt V2 order.updated', 'https://erp.example/hook'), 50 => $this->webhook(), 60 => $this->webhook('active', 0, 'ERP')], [41, 42]);
        Functions\when('wc_get_price_decimals')->justReturn(2);
        Functions\when('wc_format_decimal')->alias(fn($n, $dp) => number_format($n, $dp, '.', ''));
        $meta = ['_prq_quiz_response_id' => 'response-1'];
        $order = \Mockery::mock('WC_Order', ['get_total' => 9]);
        $order->shouldReceive('get_meta')->andReturnUsing(function ($key) use (&$meta) { return $meta[$key] ?? ''; });
        Functions\when('wc_get_order')->justReturn($order);
        $full = ['id' => 7, 'total' => '9.00', 'billing' => ['email' => 'shopper@example.com'], 'meta_data' => []];
        $sent = ['id' => 7, 'meta_data' => [['key' => '_prq_quiz_response_id', 'value' => 'response-1']], 'total' => '9.00'];
        $orders = new Orders();
        $this->assertEquals($sent, $orders->order_payload($full, 'order', 7, 41));
        // One an interrupted connect left behind, and one whose user can no longer read orders.
        $this->assertEquals($sent, $orders->order_payload($full, 'order', 7, 50));
        $this->assertEquals($sent, $orders->order_payload(['code' => 'woocommerce_rest_cannot_view'], 'order', 7, 41));
        // Another app's webhook is not ours to change, nor is one of ours that the merchant pointed elsewhere.
        $this->assertSame($full, $orders->order_payload($full, 'order', 7, 60));
        $this->assertSame($full, $orders->order_payload($full, 'order', 7, 42));
        $meta = [];
        $this->assertSame(['id' => 7, 'meta_data' => []], $orders->order_payload($full, 'order', 7, 41), 'No total for an order without a quiz or assistant.');
        Functions\when('wc_get_order')->justReturn(false);
        $this->assertSame(['id' => 7, 'meta_data' => []], $orders->order_payload($full, 'order', 7, 41));
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    #[\PHPUnit\Framework\Attributes\TestWith(['paused', 0, true, true], 'reactivated before WooCommerce loaded')]
    #[\PHPUnit\Framework\Attributes\TestWith(['paused', 0, false], 'paused by the merchant')]
    #[\PHPUnit\Framework\Attributes\TestWith(['disabled', 6, true], 'disabled by WooCommerce after failures')]
    #[\PHPUnit\Framework\Attributes\TestWith(['disabled', 0, false], 'disabled by the merchant')]
    #[\PHPUnit\Framework\Attributes\TestWith(['active', 2, false], 'running')]
    public function test_repair_resumes_stopped_webhooks_and_deletes_unrecorded_ones(string $status, int $failures, bool $resumed, bool $reactivated = false): void
    {
        $recorded = $this->webhook($status, $failures);
        $recorded->shouldReceive('set_status')->with('active')->times((int) $resumed);
        $recorded->shouldReceive('set_failure_count')->with(0)->times((int) $resumed);
        $recorded->shouldReceive('set_pending_delivery')->with(false)->times((int) $resumed);
        $recorded->shouldReceive('save')->times((int) $resumed);
        Functions\expect('delete_option')->times((int) $reactivated)->with('prq_v2_reactivated');
        $recorded->shouldReceive('delete')->never();
        $orphan = $this->webhook();
        $orphan->shouldReceive('delete')->once()->with(true);
        // Our name with another address, and our address with another name.
        $others = [60 => $this->webhook('paused', 0, 'RevenueHunt V2 order.created', 'https://other.example/hook'), 61 => $this->webhook('paused', 0, 'My RevenueHunt V2 copy')];
        foreach ($others as $other) $other->shouldReceive('delete', 'set_status', 'save')->never();
        $this->store([41 => $recorded, 50 => $orphan] + $others, [41], $reactivated);
        (new Orders())->repair_webhooks();
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function test_deleting_includes_unrecorded_webhooks_but_no_others(): void
    {
        $webhooks = [41 => $this->webhook(), 50 => $this->webhook(), 60 => $this->webhook('active', 0, 'ERP')];
        foreach ($webhooks as $id => $webhook) $webhook->shouldReceive('delete')->times($id === 60 ? 0 : 1)->with(true);
        $this->store($webhooks);
        (new Orders())->set_webhook_status('delete');
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function test_opening_the_plugin_page_on_v1_removes_webhooks_left_behind(): void
    {
        eval('class WooCommerce {}');
        $orphan = $this->webhook();
        $orphan->shouldReceive('delete')->once()->with(true);
        $this->store([50 => $orphan], null);
        Functions\when('current_user_can')->justReturn(true);
        Functions\when('site_url')->justReturn('https://shop.example');
        // The rest of the page has its own tests: stop at the first thing it needs after the repair.
        Functions\when('wp_parse_url')->justReturn('shop.example');
        $this->expectOutputRegex('/.*/s');
        try {
            (new \Product_Recommendation_Quiz_For_Ecommerce_Admin_Page(null, null))->prquiz_options();
        } catch (\Throwable $stopped) {
            $this->assertStringNotContainsString('Mockery', get_class($stopped));
        }
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    #[\PHPUnit\Framework\Attributes\TestWith([null, 1], 'switched back to V1')]
    #[\PHPUnit\Framework\Attributes\TestWith([[], 0], 'connect not finished')]
    public function test_repair_without_recorded_webhooks(?array $ids, int $deleted): void
    {
        $orphan = $this->webhook();
        $orphan->shouldReceive('delete')->times($deleted)->with(true);
        $this->store([50 => $orphan], $ids);
        (new Orders())->repair_webhooks();
    }
}
