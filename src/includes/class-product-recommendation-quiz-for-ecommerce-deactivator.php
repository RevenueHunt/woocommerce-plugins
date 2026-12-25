<?php
/**
 * Fired during plugin deactivation
 *
 * @link       https://revenuehunt.com/
 * @since      1.0.0
 *
 * @package    Product_Recommendation_Quiz_For_Ecommerce
 * @subpackage Product_Recommendation_Quiz_For_Ecommerce/includes
 */

// Prevent direct access.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Fired during plugin deactivation.
 *
 * This class defines all code necessary to run during the plugin's deactivation.
 *
 * @since      1.0.0
 * @package    Product_Recommendation_Quiz_For_Ecommerce
 * @subpackage Product_Recommendation_Quiz_For_Ecommerce/includes
 */
class Product_Recommendation_Quiz_For_Ecommerce_Deactivator {

	/**
	 * Get option keys used by the plugin.
	 *
	 * Uses centralized constants from main plugin file.
	 *
	 * @since 2.2.15
	 * @return array List of option keys.
	 */
	private static function get_option_keys() {
		return array(
			PRQ_OPTION_SHOP_HASHID,
			PRQ_OPTION_API_KEY,
			PRQ_OPTION_DOMAIN,
			PRQ_OPTION_TOKEN,
		);
	}

	/**
	 * Clean up plugin data.
	 *
	 * Clears cached options and optionally deletes them from the database.
	 * This method is the single source of truth for plugin cleanup.
	 *
	 * @since 2.2.15
	 * @param bool $delete_options Whether to delete options from database (default: true).
	 * @return void
	 */
	public static function cleanup( $delete_options = true ) {
		// Clear object cache for all option keys using WordPress function
		foreach ( self::get_option_keys() as $key ) {
			wp_cache_delete( $key, 'options' );
		}

		// Delete options from database if requested
		if ( $delete_options ) {
			foreach ( self::get_option_keys() as $key ) {
				delete_option( $key );
			}
			delete_option( Product_Recommendation_Quiz_For_Ecommerce_Embeds_Settings::OPTION );
		}
	}

	/**
	 * The plugin file of our other edition (wordpress.org and WooCommerce.com). Both keep the same data.
	 *
	 * @since 3.0.3
	 * @return string Path relative to the plugins folder.
	 */
	public static function other_edition() {
		$slug = 'product-recommendation-quiz-for-';
		// The build renames this plugin's own slug, so the literal below is always this edition.
		$slug .= 'product-recommendation-quiz-for-ecommerce' === $slug . 'ecommerce' ? 'woocommerce' : 'ecommerce'; // @phpstan-ignore identical.alwaysTrue
		return $slug . '/' . $slug . '.php';
	}

	/**
	 * Run work on one site, or on every site of a network.
	 *
	 * @since 3.0.3
	 * @param bool     $network Whether to visit every site.
	 * @param callable $work Work to run on each site.
	 * @return void
	 */
	public static function on_sites( $network, $work ) {
		if ( ! $network || ! is_multisite() ) {
			$work();
			return;
		}
		$sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			$work();
			restore_current_blog();
		}
	}

	/**
	 * Plugin deactivation handler.
	 *
	 * Called when the plugin is deactivated. Clears cached options but does
	 * NOT delete stored credentials — deactivation is routinely used for
	 * troubleshooting, and wiping credentials severs the connection.
	 * Destructive cleanup happens on uninstall only (uninstall.php calls
	 * cleanup( true )).
	 *
	 * @since 1.0.0
	 * @param bool $network_wide Whether the plugin is deactivated on a whole network.
	 * @return void
	 */
	public static function deactivate( $network_wide = false ) {
		self::on_sites(
			$network_wide,
			function () use ( $network_wide ) {
				// A site that also activated the plugin by itself keeps running it.
				$plugin = plugin_basename( dirname( __DIR__ ) . '/product-recommendation-quiz-for-ecommerce.php' );
				if ( $network_wide && in_array( $plugin, get_option( 'active_plugins', array() ), true ) ) {
					return;
				}
				// The other edition keeps working with the same connection, webhooks and jobs.
				// Deactivated together, it still counts as active here, but its hook has run.
				$other = self::other_edition();
				if ( ! is_plugin_active( $other ) || did_action( 'deactivate_' . $other ) ) {
					Product_Recommendation_Quiz_For_Ecommerce_V2::deactivate();
				}
				self::cleanup( false );
			}
		);
	}
}
