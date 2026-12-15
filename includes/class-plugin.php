<?php
/**
 * Plugin bootstrap.
 *
 * @package WCMMQ
 */

namespace WCMMQ;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the plugin once WooCommerce is available.
 */
final class Plugin {

	/**
	 * Hooked to plugins_loaded.
	 */
	public static function init() {
		load_plugin_textdomain( 'wc-minmax-qty', false, dirname( plugin_basename( WCMMQ_FILE ) ) . '/languages' );

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'missing_woocommerce_notice' ) );
			return;
		}

		require_once WCMMQ_PATH . 'includes/class-quantity-limits.php';
		require_once WCMMQ_PATH . 'includes/class-cart-validator.php';
		require_once WCMMQ_PATH . 'includes/class-stock-guard.php';
		Quantity_Limits::init();
		Cart_Validator::init();
		Stock_Guard::init();

		if ( is_admin() ) {
			require_once WCMMQ_PATH . 'includes/admin/class-product-fields.php';
			require_once WCMMQ_PATH . 'includes/admin/class-category-fields.php';
			require_once WCMMQ_PATH . 'includes/admin/class-product-list.php';
			require_once WCMMQ_PATH . 'includes/admin/class-csv.php';

			Admin\Product_Fields::init();
			Admin\Category_Fields::init();
			Admin\Product_List::init();
			Admin\Csv::init();

			add_filter( 'woocommerce_get_settings_pages', array( __CLASS__, 'register_settings_page' ) );
			add_filter( 'plugin_action_links_' . plugin_basename( WCMMQ_FILE ), array( __CLASS__, 'action_links' ) );
		}
	}

	/**
	 * Adds the "Min/Max" tab to WooCommerce → Settings.
	 *
	 * The class extends WC_Settings_Page, which only exists once WooCommerce has
	 * loaded its admin settings, so the file is included here rather than at boot.
	 *
	 * @param array $pages Settings page instances.
	 * @return array
	 */
	public static function register_settings_page( $pages ) {
		require_once WCMMQ_PATH . 'includes/admin/class-settings-page.php';
		$pages[] = new Admin\Settings_Page();
		return $pages;
	}

	/**
	 * Adds a "Settings" link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'admin.php?page=wc-settings&tab=' . Rules::SETTINGS_TAB );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'wc-minmax-qty' ) . '</a>' );
		return $links;
	}

	/**
	 * Shown when WooCommerce is not active.
	 */
	public static function missing_woocommerce_notice() {
		echo '<div class="notice notice-error"><p>';
		esc_html_e( 'Min/Max Quantities for WooCommerce needs WooCommerce to be installed and active.', 'wc-minmax-qty' );
		echo '</p></div>';
	}
}
