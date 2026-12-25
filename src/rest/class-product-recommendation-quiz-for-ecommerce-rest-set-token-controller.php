<?php
/**
 * REST controller for the token-intake endpoint.
 *
 * Owns the authenticated WooCommerce route (wc/v3/prq_set_token) the RevenueHunt
 * platform calls to provision a store's credentials, together with its permission
 * callback, per-IP rate limiting and input validation.
 *
 * The wire contract (route, params, option keys) is part of
 * the V1 connection protocol the monolith depends on and is preserved exactly.
 *
 * @link       https://revenuehunt.com/
 * @since      2.3.9
 *
 * @package    Product_Recommendation_Quiz_For_Ecommerce
 * @subpackage Product_Recommendation_Quiz_For_Ecommerce/rest
 */

// Prevent direct access.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Registers and handles the prq_set_token REST endpoint.
 *
 * @package    Product_Recommendation_Quiz_For_Ecommerce
 * @subpackage Product_Recommendation_Quiz_For_Ecommerce/rest
 */
class Product_Recommendation_Quiz_For_Ecommerce_Rest_Set_Token_Controller {

	/**
	 * Register the token-intake REST route.
	 *
	 * Hooked on rest_api_init.
	 *
	 * @since 2.3.9
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			'wc/v3',
			'prq_set_token',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( $this, 'check_woocommerce_permission' ),
			)
		);
	}

	/**
	 * Allow only an authenticated site administrator.
	 *
	 * This route selects and replaces the store's RevenueHunt connection, so it requires
	 * the same capability as the admin screen that connection drives (`manage_options`),
	 * not the broader `manage_woocommerce` that staff roles such as Shop Manager also hold.
	 * The authorize handshake is always started from that administrator-only screen.
	 *
	 * @since 1.0.0
	 * @return true|WP_Error True if allowed, otherwise an error.
	 */
	public function check_woocommerce_permission() {
		if ( get_current_user_id() > 0 && current_user_can( PRQ_ADMIN_CAPABILITY ) ) {
			return true;
		}
		return new WP_Error( 'prq_woocommerce_authorize_required', __( "Please connect from WooCommerce's authorize screen.", 'product-recommendation-quiz-for-ecommerce' ), array( 'status' => 403 ) );
	}

	/**
	 * Validate shop_hashid format.
	 *
	 * Shop hashid should be alphanumeric only.
	 *
	 * @since 2.2.15
	 * @param string $shop_hashid The shop hashid to validate.
	 * @return bool True if valid, false otherwise.
	 */
	public static function validate_shop_hashid( $shop_hashid ) {
		if ( empty( $shop_hashid ) ) {
			return false;
		}
		return (bool) preg_match( '/^[a-zA-Z0-9]+$/', $shop_hashid );
	}

	/**
	 * Validate the format of a credential (api_key / token).
	 *
	 * Permissive defense-in-depth: credentials must be printable, whitespace-free
	 * ASCII of a bounded length. Rejects control characters and oversized payloads
	 * without assuming the server's exact key format.
	 *
	 * @since 2.3.9
	 * @param string $value The credential value to validate.
	 * @return bool True if the format is acceptable, false otherwise.
	 */
	public static function validate_credential_format( $value ) {
		if ( null === $value || '' === $value ) {
			return false;
		}
		return (bool) preg_match( '/^[\x21-\x7E]{1,255}$/', $value );
	}

	/**
	 * Determine the client IP used for rate limiting.
	 *
	 * Defaults to REMOTE_ADDR, which the client cannot spoof. The X-Forwarded-For
	 * header is consulted ONLY when the site explicitly opts in via the
	 * `prq_trust_forwarded_for` filter (e.g. behind a known reverse proxy / CDN),
	 * and then only the proxy-appended (last) entry is trusted — never the
	 * client-supplied head of the list.
	 *
	 * @since 2.3.9
	 * @return string The client IP, or '' if none could be determined.
	 */
	public function get_client_ip() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
			: '';

		if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] )
			&& apply_filters( 'prq_trust_forwarded_for', false ) ) {
			$forwarded = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			$proxied   = trim( end( $forwarded ) );
			if ( '' !== $proxied ) {
				return $proxied;
			}
		}

		return $remote;
	}

	/**
	 * Check rate limit for REST API requests.
	 *
	 * Limits requests to 10 per minute per IP address to prevent brute force attacks.
	 * When no IP can be determined the request is NOT allowed through unchecked — it
	 * is throttled via a shared bucket so the limit still applies (no fail-open).
	 *
	 * @since 2.2.15
	 * @return true|WP_Error True if under limit, WP_Error if rate limited.
	 */
	public function check_rate_limit() {
		$ip            = $this->get_client_ip();
		$bucket        = '' !== $ip ? md5( $ip ) : 'unknown';
		$transient_key = 'prq_rate_' . $bucket;
		$attempts      = (int) get_transient( $transient_key );

		if ( $attempts >= 10 ) {
			return new WP_Error(
				'rate_limited',
				__( 'Too many requests. Please try again later.', 'product-recommendation-quiz-for-ecommerce' ),
				array( 'status' => 429 )
			);
		}

		set_transient( $transient_key, $attempts + 1, MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * Handle REST API token setting request.
	 *
	 * Stores shop_hashid and api_key from the RevenueHunt platform
	 * if they don't already exist.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request The REST API request object.
	 * @return WP_REST_Response|WP_Error Response with shop_hashid or error.
	 */
	public function handle( $request ) {
		// Check rate limit.
		$rate_limit_check = $this->check_rate_limit();
		if ( is_wp_error( $rate_limit_check ) ) {
			return $rate_limit_check;
		}

		$mode = $request->get_param( 'mode' );
		if ( 'v1' === $mode ) {
			$result = Product_Recommendation_Quiz_For_Ecommerce_V2::disconnect( $request );
			return is_wp_error( $result ) ? $result : rest_ensure_response( get_option( PRQ_OPTION_SHOP_HASHID ) );
		}

		// Use WP_REST_Request methods instead of $_REQUEST for security.
		$new_shop_hashid = sanitize_text_field( $request->get_param( 'shop_hashid' ) );
		$new_api_key     = sanitize_text_field( $request->get_param( 'api_key' ) );

		// Validate shop_hashid format if provided.
		if ( ! empty( $new_shop_hashid ) && ! self::validate_shop_hashid( $new_shop_hashid ) ) {
			return new WP_Error(
				'invalid_shop_hashid',
				__( 'Invalid shop hashid format. Only alphanumeric characters are allowed.', 'product-recommendation-quiz-for-ecommerce' ),
				array( 'status' => 400 )
			);
		}

		// Validate api_key format if provided.
		if ( ! empty( $new_api_key ) && ! self::validate_credential_format( $new_api_key ) ) {
			return new WP_Error(
				'invalid_api_key',
				__( 'Invalid api_key format.', 'product-recommendation-quiz-for-ecommerce' ),
				array( 'status' => 400 )
			);
		}

		// V2 is selected by the monolith; legacy writes below stay unchanged.
		if ( 'v2' === $mode ) {
			$connected = Product_Recommendation_Quiz_For_Ecommerce_V2::connect( $request );
			if ( is_wp_error( $connected ) ) {
				return $connected;
			}
		}

		// Both together: two connects at once must not store one shop's ID with the other's key.
		$stored = Product_Recommendation_Quiz_For_Ecommerce_V2::one_at_a_time(
			function () use ( $new_shop_hashid, $new_api_key ) {
				// Get existing values.
				$shop_hashid = get_option( PRQ_OPTION_SHOP_HASHID );
				$api_key     = get_option( PRQ_OPTION_API_KEY );

				// Only set if not already present.
				if ( ! $shop_hashid && ! empty( $new_shop_hashid ) ) {
					update_option( PRQ_OPTION_SHOP_HASHID, $new_shop_hashid, false );
				}

				if ( ! $api_key && ! empty( $new_api_key ) ) {
					update_option( PRQ_OPTION_API_KEY, $new_api_key, false );
				}
				return true;
			},
			2 // A V2 connect may already have waited five of the monolith's ten seconds.
		);
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}

		return rest_ensure_response( get_option( PRQ_OPTION_SHOP_HASHID ) );
	}
}
