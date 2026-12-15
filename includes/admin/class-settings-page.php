<?php
/**
 * WooCommerce → Settings → Min/Max tab.
 *
 * @package WCMMQ
 */

namespace WCMMQ\Admin;

use WCMMQ\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Store-wide defaults and order rules.
 */
final class Settings_Page extends \WC_Settings_Page {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id    = Rules::SETTINGS_TAB;
		$this->label = __( 'Min/Max', 'wc-minmax-qty' );
		parent::__construct();
	}

	/**
	 * Settings fields.
	 *
	 * @return array
	 */
	protected function get_settings_for_default_section() {
		$qty_attributes   = array(
			'min'  => '0',
			'step' => '1',
		);
		$price_attributes = array(
			'min'  => '0',
			'step' => 'any',
		);
		$currency         = get_woocommerce_currency_symbol();

		return array(
			array(
				'title' => __( 'Default product rules', 'wc-minmax-qty' ),
				'type'  => 'title',
				'desc'  => __( 'Applied to every product that has no rule of its own and no category rule. Leave empty for no limit.', 'wc-minmax-qty' ),
				'id'    => 'wcmmq_defaults',
			),
			array(
				'title'             => __( 'Minimum quantity', 'wc-minmax-qty' ),
				'id'                => Rules::OPT_DEFAULT_MIN,
				'type'              => 'number',
				'default'           => '',
				'custom_attributes' => $qty_attributes,
				'css'               => 'width:100px;',
				'desc_tip'          => __( 'Smallest quantity of each product a customer can buy.', 'wc-minmax-qty' ),
			),
			array(
				'title'             => __( 'Maximum quantity', 'wc-minmax-qty' ),
				'id'                => Rules::OPT_DEFAULT_MAX,
				'type'              => 'number',
				'default'           => '',
				'custom_attributes' => $qty_attributes,
				'css'               => 'width:100px;',
				'desc_tip'          => __( 'Largest quantity of each product a customer can buy in one order.', 'wc-minmax-qty' ),
			),
			array(
				'title'             => __( 'Sell in multiples of', 'wc-minmax-qty' ),
				'id'                => Rules::OPT_DEFAULT_STEP,
				'type'              => 'number',
				'default'           => '',
				'custom_attributes' => $qty_attributes,
				'css'               => 'width:100px;',
				'desc_tip'          => __( 'Each product can only be bought in multiples of this number.', 'wc-minmax-qty' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'wcmmq_defaults',
			),

			array(
				'title' => __( 'Display', 'wc-minmax-qty' ),
				'type'  => 'title',
				'id'    => 'wcmmq_display',
			),
			array(
				'title'    => __( 'Show on product cards', 'wc-minmax-qty' ),
				'id'       => Rules::OPT_SHOW_LOOP,
				'type'     => 'checkbox',
				'default'  => 'yes',
				'desc'     => __( 'Show the rule (e.g. "Minimum 100") under the price on shop pages and product grids', 'wc-minmax-qty' ),
				'desc_tip' => __( 'For custom product card templates (such as Elementor Pro Loop Grid), add the shortcode [wcmmq_quantity_rule] instead.', 'wc-minmax-qty' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'wcmmq_display',
			),

			array(
				'title' => __( 'Behaviour', 'wc-minmax-qty' ),
				'type'  => 'title',
				'id'    => 'wcmmq_behaviour',
			),
			array(
				'title'    => __( 'Stock below the minimum', 'wc-minmax-qty' ),
				'id'       => Rules::OPT_LOW_STOCK,
				'type'     => 'select',
				'default'  => 'unavailable',
				'options'  => array(
					'unavailable'     => __( 'Show the product as unavailable', 'wc-minmax-qty' ),
					'allow_remaining' => __( 'Let customers buy all the remaining stock', 'wc-minmax-qty' ),
				),
				'desc_tip' => __( 'When a product tracks stock, does not allow backorders, and has fewer left than its minimum quantity.', 'wc-minmax-qty' ),
			),
			array(
				'title'    => __( 'Block cart: adding less than the minimum', 'wc-minmax-qty' ),
				'id'       => Rules::OPT_STORE_API_MIN,
				'type'     => 'select',
				'default'  => 'raise',
				'options'  => array(
					'raise'  => __( 'Raise the quantity to the minimum (WooCommerce default)', 'wc-minmax-qty' ),
					'refuse' => __( 'Refuse and show a message', 'wc-minmax-qty' ),
				),
				'desc_tip' => __( 'Only affects the block-based cart, checkout and product blocks. The classic shop always refuses.', 'wc-minmax-qty' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'wcmmq_behaviour',
			),

			array(
				'title' => __( 'Order rules', 'wc-minmax-qty' ),
				'type'  => 'title',
				'desc'  => __( 'Limits for the whole cart. Products marked "Exclude from order rules" are not counted. Leave empty for no limit.', 'wc-minmax-qty' ),
				'id'    => 'wcmmq_order',
			),
			array(
				'title'             => __( 'Minimum items per order', 'wc-minmax-qty' ),
				'id'                => Rules::OPT_ORDER_MIN_ITEMS,
				'type'              => 'number',
				'default'           => '',
				'custom_attributes' => $qty_attributes,
				'css'               => 'width:100px;',
			),
			array(
				'title'             => __( 'Maximum items per order', 'wc-minmax-qty' ),
				'id'                => Rules::OPT_ORDER_MAX_ITEMS,
				'type'              => 'number',
				'default'           => '',
				'custom_attributes' => $qty_attributes,
				'css'               => 'width:100px;',
			),
			array(
				/* translators: %s: currency symbol */
				'title'             => sprintf( __( 'Minimum order total (%s)', 'wc-minmax-qty' ), $currency ),
				'id'                => Rules::OPT_ORDER_MIN_TOTAL,
				'type'              => 'number',
				'default'           => '',
				'custom_attributes' => $price_attributes,
				'css'               => 'width:100px;',
				'desc_tip'          => __( 'Subtotal of counted products, before shipping.', 'wc-minmax-qty' ),
			),
			array(
				/* translators: %s: currency symbol */
				'title'             => sprintf( __( 'Maximum order total (%s)', 'wc-minmax-qty' ), $currency ),
				'id'                => Rules::OPT_ORDER_MAX_TOTAL,
				'type'              => 'number',
				'default'           => '',
				'custom_attributes' => $price_attributes,
				'css'               => 'width:100px;',
				'desc_tip'          => __( 'Subtotal of counted products, before shipping.', 'wc-minmax-qty' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'wcmmq_order',
			),
		);
	}

	/**
	 * Saves, then cleans the values and reports anything that had to be changed.
	 */
	public function save() {
		parent::save();

		// Whole-number fields.
		foreach ( array( Rules::OPT_DEFAULT_MIN, Rules::OPT_DEFAULT_MAX, Rules::OPT_DEFAULT_STEP, Rules::OPT_ORDER_MIN_ITEMS, Rules::OPT_ORDER_MAX_ITEMS ) as $option ) {
			$value = Rules::sanitize_qty( get_option( $option, '' ) );
			update_option( $option, $value ? $value : '' );
		}

		// Money fields.
		foreach ( array( Rules::OPT_ORDER_MIN_TOTAL, Rules::OPT_ORDER_MAX_TOTAL ) as $option ) {
			$value = (float) wc_format_decimal( get_option( $option, '' ) );
			update_option( $option, $value > 0 ? wc_format_decimal( $value ) : '' );
		}

		$defaults                 = Rules::default_values();
		list( $fixed, $messages ) = Rules::normalize( $defaults['min'], $defaults['max'], $defaults['step'] );
		update_option( Rules::OPT_DEFAULT_MIN, $fixed['min'] ? $fixed['min'] : '' );
		update_option( Rules::OPT_DEFAULT_MAX, $fixed['max'] ? $fixed['max'] : '' );
		foreach ( $messages as $message ) {
			\WC_Admin_Settings::add_error( __( 'Default product rules:', 'wc-minmax-qty' ) . ' ' . $message );
		}

		$order = Rules::order_rules();
		if ( $order['max_items'] && $order['max_items'] < $order['min_items'] ) {
			update_option( Rules::OPT_ORDER_MAX_ITEMS, '' );
			\WC_Admin_Settings::add_error( __( 'Order rules: the maximum items is lower than the minimum, so the maximum was removed.', 'wc-minmax-qty' ) );
		}
		if ( $order['max_total'] && $order['max_total'] < $order['min_total'] ) {
			update_option( Rules::OPT_ORDER_MAX_TOTAL, '' );
			\WC_Admin_Settings::add_error( __( 'Order rules: the maximum total is lower than the minimum, so the maximum was removed.', 'wc-minmax-qty' ) );
		}

		Rules::flush_cache();
	}
}
