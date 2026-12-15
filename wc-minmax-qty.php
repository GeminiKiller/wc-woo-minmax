<?php
/**
 * Plugin Name:       Min/Max Quantities for WooCommerce
 * Description:       Set minimum, maximum and "sell in multiples of" quantity rules per product, variation and category, plus store-wide order limits.
 * Version:           0.5.1
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Text Domain:       wc-minmax-qty
 * Domain Path:       /languages
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 *
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 *
 * @package WCMMQ
 */

defined( 'ABSPATH' ) || exit;

define( 'WCMMQ_VERSION', '0.5.1' );
define( 'WCMMQ_FILE', __FILE__ );
define( 'WCMMQ_PATH', plugin_dir_path( __FILE__ ) );
define( 'WCMMQ_URL', plugin_dir_url( __FILE__ ) );

/*
 * Declare compatibility with WooCommerce features before WooCommerce initialises.
 *
 * - custom_order_tables (HPOS): this plugin never reads or writes order data directly.
 * - cart_checkout_blocks: rules are enforced in the block cart and checkout through the
 *   Store API (quantity limits and woocommerce_check_cart_items).
 * - product_block_editor: the rule fields are added to the classic product editor only,
 *   so WooCommerce is told the plugin is NOT compatible with the block product editor.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'product_block_editor', __FILE__, false );
		}
	}
);

require_once WCMMQ_PATH . 'includes/class-rule.php';
require_once WCMMQ_PATH . 'includes/class-rules.php';
require_once WCMMQ_PATH . 'includes/class-plugin.php';

add_action( 'plugins_loaded', array( \WCMMQ\Plugin::class, 'init' ) );
