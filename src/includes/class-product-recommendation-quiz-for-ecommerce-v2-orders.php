<?php
/**
 * Store API attribution, native WooCommerce webhooks and signed order lookup.
 *
 * @package Product_Recommendation_Quiz_For_Ecommerce
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/** V2 order integration; all hooks are registered only in V2 mode. */
class Product_Recommendation_Quiz_For_Ecommerce_V2_Orders {
	/** Bound each lookup to the customer's 500 most recent orders. */
	const MAX_LOOKUP_PAGES = 10;

	/** Cart attribution fields and the order meta each becomes. */
	const ATTRIBUTION = array(
		'__quiz_response_id'  => '_prq_quiz_response_id',
		'__assistant_chat_id' => '_prq_assistant_chat_id',
	);

	/** Name prefix and delivery path of the webhooks this plugin creates. */
	const WEBHOOK_NAME = 'RevenueHunt V2 ';
	const WEBHOOK_PATH = '/api/woocommerce/orders';

	/**
	 * Preserve the two supported Store API extension fields in the WC cart session.
	 *
	 * @param array           $data WooCommerce add-to-cart data.
	 * @param WP_REST_Request $request Store API request.
	 * @return array Add-to-cart data including attribution.
	 */
	public function cart_data( $data, $request ) {
		$extensions = $request->get_param( 'extensions' );
		$prq        = is_array( $extensions ) && isset( $extensions['prq'] ) && is_array( $extensions['prq'] ) ? $extensions['prq'] : array();
		foreach ( array_keys( self::ATTRIBUTION ) as $key ) {
			if ( isset( $prq[ $key ] ) && is_string( $prq[ $key ] ) && strlen( $prq[ $key ] ) <= 255 ) {
				$data['cart_item_data']['prq'][ $key ] = sanitize_text_field( $prq[ $key ] );
			}
		}
		return $data;
	}

	/**
	 * Both checkout flows call this before saving the order. First attributed cart
	 * item wins for each identifier, consistently with a single order-level id.
	 *
	 * @param WC_Order $order Order being created/updated.
	 * @return void
	 */
	public function attribute_order( $order ) {
		if ( ! WC()->cart ) {
			return;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			foreach ( self::ATTRIBUTION as $key => $meta ) {
				if ( ! $order->get_meta( $meta ) && ! empty( $item['prq'][ $key ] ) ) {
					$order->update_meta_data( $meta, $item['prq'][ $key ] );
				}
			}
		}
	}

	/**
	 * Create the two native WooCommerce webhooks for the current connection. WooCommerce owns
	 * delivery/retries and X-WC-Webhook-Signature = base64(HMAC-SHA256(raw body)).
	 *
	 * @return void
	 */
	public function create_webhooks() {
		$connection = Product_Recommendation_Quiz_For_Ecommerce_V2::connection();
		$ids        = array();
		foreach ( array( 'order.created', 'order.updated' ) as $topic ) {
			$webhook = new WC_Webhook();
			$webhook->set_name( self::WEBHOOK_NAME . $topic );
			$webhook->set_topic( $topic );
			$webhook->set_delivery_url( $connection['api_url'] . self::WEBHOOK_PATH );
			$webhook->set_secret( Product_Recommendation_Quiz_For_Ecommerce_V2::webhook_secret( $connection['shared_secret'] ) );
			$webhook->set_api_version( 'wp_api_v3' );
			$webhook->set_status( 'active' );
			$webhook->set_user_id( get_current_user_id() );
			$ids[] = $webhook->save();
		}
		$connection['webhook_ids'] = $ids;
		update_option( Product_Recommendation_Quiz_For_Ecommerce_V2::OPTION, $connection, false );
	}

	/**
	 * Send only what attribution needs, never the customer's details. Read from the order, not the
	 * payload: WooCommerce builds that as the user who connected, who may be gone.
	 *
	 * @param array  $payload WooCommerce's payload.
	 * @param string $type Webhook resource.
	 * @param int    $order_id Order ID.
	 * @param int    $webhook_id Webhook being delivered.
	 * @return array Payload to deliver.
	 */
	public function order_payload( $payload, $type, $order_id, $webhook_id ) {
		if ( 'order' !== $type || ! isset( ( $this->webhooks() + $this->unrecorded_webhooks() )[ $webhook_id ] ) ) {
			return $payload;
		}
		$order = wc_get_order( $order_id );
		$sent  = array(
			'id'        => (int) $order_id,
			'meta_data' => array(),
		);
		foreach ( $order ? self::ATTRIBUTION : array() as $key ) {
			$value = $order->get_meta( $key );
			if ( $value ) {
				$sent['total']       = wc_format_decimal( $order->get_total(), wc_get_price_decimals() );
				$sent['meta_data'][] = array(
					'key'   => $key,
					'value' => $value,
				);
			}
		}
		return $sent;
	}

	/**
	 * Find our webhooks that no connection recorded, such as those of a connect that died half way.
	 *
	 * @return WC_Webhook[] Native webhooks by ID.
	 */
	private function unrecorded_webhooks() {
		$webhooks = array();
		if ( ! class_exists( 'WC_Data_Store' ) ) {
			return $webhooks;
		}
		// @phpstan-ignore method.notFound (the store object forwards to WC_Webhook_Data_Store)
		$ids = WC_Data_Store::load( 'webhook' )->search_webhooks(
			array(
				'search' => self::WEBHOOK_NAME,
				'limit'  => -1,
			)
		);
		foreach ( array_diff( $ids, Product_Recommendation_Quiz_For_Ecommerce_V2::connection()['webhook_ids'] ?? array() ) as $id ) {
			$webhook = $this->webhook( $id );
			// Both the name and the address: a merchant's own webhook is never ours.
			if ( $webhook && 0 === strpos( $webhook->get_name(), self::WEBHOOK_NAME ) ) {
				$webhooks[ $id ] = $webhook;
			}
		}
		return $webhooks;
	}

	/**
	 * Resume webhooks that WooCommerce disabled (failed deliveries) or that our deactivation paused, and
	 * delete unrecorded ones. One the merchant paused or disabled by hand stays as it is.
	 *
	 * @return void
	 */
	public function repair_webhooks() {
		if ( ! function_exists( 'wc_get_webhook' ) ) {
			return;
		}
		$recorded = $this->webhooks();
		// An unfinished connect: the retry records or replaces them.
		if ( ! $recorded && Product_Recommendation_Quiz_For_Ecommerce_V2::connection() ) {
			return;
		}
		foreach ( $this->unrecorded_webhooks() as $webhook ) {
			$webhook->delete( true );
		}
		// Set by a reactivation, which may run before WooCommerce is loaded.
		$reactivated = get_option( Product_Recommendation_Quiz_For_Ecommerce_V2::REACTIVATED );
		foreach ( $recorded as $webhook ) {
			if ( ( 'paused' === $webhook->get_status() && $reactivated ) || ( 'disabled' === $webhook->get_status() && $webhook->get_failure_count() > 0 ) ) {
				$webhook->set_status( 'active' );
				$webhook->set_failure_count( 0 ); // @phpstan-ignore argument.type (WooCommerce documents bool, stores a number)
				$webhook->set_pending_delivery( false ); // Saving would otherwise ping our server and wait for it.
				$webhook->save();
			}
		}
		if ( $reactivated ) {
			delete_option( Product_Recommendation_Quiz_For_Ecommerce_V2::REACTIVATED );
		}
	}

	/**
	 * Read a webhook that delivers to us. One the merchant pointed elsewhere is theirs now, as is one
	 * that got the ID of a deleted webhook of ours.
	 *
	 * @param int $id Webhook ID.
	 * @return WC_Webhook|null Native webhook.
	 */
	private function webhook( $id ) {
		$webhook = wc_get_webhook( $id );
		return $webhook && self::WEBHOOK_PATH === substr( $webhook->get_delivery_url(), -strlen( self::WEBHOOK_PATH ) ) ? $webhook : null;
	}

	/**
	 * Find owned webhooks by stored IDs only, skipping independently deleted rows.
	 *
	 * @return WC_Webhook[] Native webhooks for this connection.
	 */
	private function webhooks() {
		$connection = Product_Recommendation_Quiz_For_Ecommerce_V2::connection();
		$ids        = $connection['webhook_ids'] ?? array();
		$webhooks   = array();
		foreach ( $ids as $id ) {
			$webhook = $this->webhook( $id );
			if ( $webhook ) {
				$webhooks[ $id ] = $webhook;
			}
		}
		return $webhooks;
	}

	/**
	 * Pause native hooks, or permanently delete them.
	 *
	 * @param string $status Native status, or 'delete'.
	 * @return void
	 */
	public function set_webhook_status( $status ) {
		if ( ! function_exists( 'wc_get_webhook' ) ) {
			$this->set_status_without_woocommerce( $status );
			return;
		}
		$webhooks = $this->webhooks();
		if ( 'delete' === $status ) {
			$webhooks += $this->unrecorded_webhooks();
		}
		foreach ( $webhooks as $webhook ) {
			if ( 'delete' === $status ) {
				$webhook->delete( true );
			} else {
				$webhook->set_status( $status );
				$webhook->save();
			}
		}
		// WC's async delivery bypasses the status check: pausing alone is not enough.
		if ( 'active' !== $status && function_exists( 'as_get_scheduled_actions' ) ) {
			$actions = as_get_scheduled_actions(
				array(
					'hook'     => 'woocommerce_deliver_webhook_async',
					'group'    => 'woocommerce-webhooks',
					'status'   => 'pending',
					'per_page' => -1,
				)
			);
			foreach ( $actions as $action ) {
				$args = $action->get_args();
				if ( isset( $args['webhook_id'], $webhooks[ $args['webhook_id'] ] ) ) {
					as_unschedule_all_actions( 'woocommerce_deliver_webhook_async', $args, 'woocommerce-webhooks' );
				}
			}
		}
	}

	/**
	 * Stopped while WooCommerce is off: its saved webhooks would send whole orders once it is back.
	 *
	 * @param string $status Native status, or 'delete'.
	 * @return void
	 */
	private function set_status_without_woocommerce( $status ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- WooCommerce's own functions are not loaded; its caches are cleared below.
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'wc_webhooks' ) ) ) ) {
			return;
		}
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT webhook_id FROM {$wpdb->prefix}wc_webhooks WHERE name LIKE %s AND delivery_url LIKE %s",
				$wpdb->esc_like( self::WEBHOOK_NAME ) . '%',
				'%' . $wpdb->esc_like( self::WEBHOOK_PATH )
			)
		);
		foreach ( $ids as $id ) {
			if ( 'delete' === $status ) {
				$wpdb->delete( $wpdb->prefix . 'wc_webhooks', array( 'webhook_id' => $id ) );
			} else {
				$wpdb->update( $wpdb->prefix . 'wc_webhooks', array( 'status' => $status ), array( 'webhook_id' => $id ) );
			}
			wp_cache_delete( $id, 'webhooks' );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		foreach ( array( '', '_status_active', '_status_paused', '_status_disabled' ) as $list ) {
			delete_transient( 'woocommerce_webhook_ids' . $list );
		}
	}

	/**
	 * Require both customer email and exact displayed order number. WC CRUD keeps
	 * this compatible with HPOS; paging also supports custom order-number filters.
	 *
	 * @param WP_REST_Request $request Authenticated lookup request.
	 * @return WP_REST_Response|WP_Error Order summary or not found.
	 */
	public function lookup( $request ) {
		$number = $request->get_param( 'number' );
		$email  = $request->get_param( 'email' );
		if ( ! is_string( $number ) || '' === $number || ! is_string( $email ) || ! is_email( $email ) ) {
			return new WP_Error( 'prq_invalid_order', 'Order number and email are required.', array( 'status' => 400 ) );
		}
		$page = 1;
		do {
			$orders = wc_get_orders(
				array(
					'billing_email' => $email,
					'limit'         => 50,
					'page'          => $page,
					'orderby'       => 'ID',
					'order'         => 'DESC',
				)
			);
			foreach ( $orders as $order ) {
				if ( (string) $order->get_order_number() !== $number || 0 !== strcasecmp( $order->get_billing_email(), $email ) ) {
					continue;
				}
				$items = array();
				foreach ( $order->get_items() as $item ) {
					if ( ! $item instanceof WC_Order_Item_Product ) {
						continue;
					}
					$items[] = array(
						'name'     => $item->get_name(),
						'quantity' => $item->get_quantity(),
						'total'    => $item->get_total(),
					);
				}
				$tracking = array();
				foreach ( (array) $order->get_meta( '_wc_shipment_tracking_items' ) as $shipment ) {
					if ( is_array( $shipment ) ) {
						$tracking[] = array_intersect_key( $shipment, array_flip( array( 'tracking_provider', 'custom_tracking_provider', 'tracking_number', 'custom_tracking_link', 'date_shipped' ) ) );
					}
				}
				return new WP_REST_Response(
					array(
						'number'   => $number,
						'status'   => $order->get_status(),
						'currency' => $order->get_currency(),
						'items'    => $items,
						'tracking' => $tracking,
					),
					200,
					array( 'Cache-Control' => 'no-store, private' )
				);
			}
			++$page;
			$has_more = 50 === count( $orders );
		} while ( $has_more && $page <= self::MAX_LOOKUP_PAGES );
		return new WP_Error( 'prq_order_not_found', 'Order not found.', array( 'status' => 404 ) );
	}
}
