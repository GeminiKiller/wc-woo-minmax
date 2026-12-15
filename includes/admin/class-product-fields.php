<?php
/**
 * Rule fields on the product and variation edit screens.
 *
 * @package WCMMQ
 */

namespace WCMMQ\Admin;

use WCMMQ\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Adds min / max / step fields to Product data → Inventory and to each variation.
 *
 * Saving piggybacks on WooCommerce's own product and variation save handlers,
 * which already check the nonce and the edit_product capability.
 */
final class Product_Fields {

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_product_options_inventory_product_data', array( __CLASS__, 'render_product_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product_fields' ) );

		add_action( 'woocommerce_product_after_variable_attributes', array( __CLASS__, 'render_variation_fields' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'save_variation_fields' ), 10, 2 );
	}

	/**
	 * Number input attributes shared by all quantity fields.
	 *
	 * @return array
	 */
	private static function number_attributes() {
		return array(
			'min'  => '0',
			'step' => '1',
		);
	}

	/**
	 * Shows the current inherited value as the field placeholder, so an empty field
	 * tells the merchant what will apply instead.
	 *
	 * @param \WCMMQ\Rule $inherited Rule without this level's own values.
	 * @param string      $field     min|max|step.
	 * @return string
	 */
	private static function placeholder( $inherited, $field ) {
		if ( $inherited->$field > 0 ) {
			/* translators: %d: inherited quantity */
			return sprintf( __( 'Inherited: %d', 'wc-minmax-qty' ), $inherited->$field );
		}
		return __( 'No limit', 'wc-minmax-qty' );
	}

	/**
	 * The rule that would apply to a simple / variable product if it had no values of its own.
	 *
	 * @param \WC_Product $product Product.
	 * @return \WCMMQ\Rule
	 */
	private static function inherited_for_product( $product ) {
		$rule     = new \WCMMQ\Rule();
		$category = Rules::category_values( $product->get_category_ids() );
		$default  = Rules::default_values();
		foreach ( Rules::FIELDS as $field ) {
			$rule->$field = $category[ $field ] ? $category[ $field ] : $default[ $field ];
		}
		return $rule;
	}

	/**
	 * Fields in Product data → Inventory.
	 */
	public static function render_product_fields() {
		global $product_object;

		$product   = $product_object instanceof \WC_Product ? $product_object : null;
		$values    = $product ? Rules::product_values( $product ) : array( 'min' => 0, 'max' => 0, 'step' => 0 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$inherited = $product ? self::inherited_for_product( $product ) : new \WCMMQ\Rule();

		echo '<div class="options_group wcmmq-options">';

		echo '<p class="form-field"><strong>' . esc_html__( 'Quantity rules', 'wc-minmax-qty' ) . '</strong><br><span class="description">'
			. esc_html__( 'Leave a field empty to use the category rule or the store default.', 'wc-minmax-qty' )
			. '</span></p>';

		woocommerce_wp_text_input(
			array(
				'id'                => 'wcmmq_min',
				'label'             => __( 'Minimum quantity', 'wc-minmax-qty' ),
				'type'              => 'number',
				'value'             => $values['min'] ? $values['min'] : '',
				'placeholder'       => self::placeholder( $inherited, 'min' ),
				'custom_attributes' => self::number_attributes(),
				'desc_tip'          => true,
				'description'       => __( 'The smallest quantity of this product a customer can buy.', 'wc-minmax-qty' ),
			)
		);

		woocommerce_wp_text_input(
			array(
				'id'                => 'wcmmq_max',
				'label'             => __( 'Maximum quantity', 'wc-minmax-qty' ),
				'type'              => 'number',
				'value'             => $values['max'] ? $values['max'] : '',
				'placeholder'       => self::placeholder( $inherited, 'max' ),
				'custom_attributes' => self::number_attributes(),
				'desc_tip'          => true,
				'description'       => __( 'The largest quantity of this product a customer can buy in one order.', 'wc-minmax-qty' ),
			)
		);

		woocommerce_wp_text_input(
			array(
				'id'                => 'wcmmq_step',
				'label'             => __( 'Sell in multiples of', 'wc-minmax-qty' ),
				'type'              => 'number',
				'value'             => $values['step'] ? $values['step'] : '',
				'placeholder'       => self::placeholder( $inherited, 'step' ),
				'custom_attributes' => self::number_attributes(),
				'desc_tip'          => true,
				'description'       => __( 'For example 6 means customers can buy 6, 12, 18 and so on.', 'wc-minmax-qty' ),
			)
		);

		woocommerce_wp_checkbox(
			array(
				'id'            => 'wcmmq_combine_variations',
				'label'         => __( 'Combine variations', 'wc-minmax-qty' ),
				'wrapper_class' => 'show_if_variable',
				'value'         => $product ? $product->get_meta( Rules::META_COMBINE ) : '',
				'cbvalue'       => 'yes',
				'description'   => __( 'Count all variations together against the rules above, and ignore rules set on individual variations.', 'wc-minmax-qty' ),
			)
		);

		woocommerce_wp_checkbox(
			array(
				'id'          => 'wcmmq_exclude_order_rules',
				'label'       => __( 'Exclude from order rules', 'wc-minmax-qty' ),
				'value'       => $product ? $product->get_meta( Rules::META_EXCLUDE_ORDER ) : '',
				'cbvalue'     => 'yes',
				'description' => __( 'Do not count this product towards the store-wide order item and total limits.', 'wc-minmax-qty' ),
			)
		);

		echo '</div>';
	}

	/**
	 * Saves the Inventory tab fields. Nonce and capability are checked by WooCommerce
	 * before this action runs.
	 *
	 * @param \WC_Product $product Product being saved.
	 */
	public static function save_product_fields( $product ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by WooCommerce.
		list( $values, $messages ) = Rules::normalize(
			Rules::sanitize_qty( isset( $_POST['wcmmq_min'] ) ? wp_unslash( $_POST['wcmmq_min'] ) : '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			Rules::sanitize_qty( isset( $_POST['wcmmq_max'] ) ? wp_unslash( $_POST['wcmmq_max'] ) : '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			Rules::sanitize_qty( isset( $_POST['wcmmq_step'] ) ? wp_unslash( $_POST['wcmmq_step'] ) : '' ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		);

		self::store_values( $product, $values );

		$flags = array(
			'wcmmq_combine_variations'  => Rules::META_COMBINE,
			'wcmmq_exclude_order_rules' => Rules::META_EXCLUDE_ORDER,
		);
		foreach ( $flags as $input => $key ) {
			if ( isset( $_POST[ $input ] ) ) {
				$product->update_meta_data( $key, 'yes' );
			} else {
				$product->delete_meta_data( $key );
			}
		}
		// phpcs:enable

		foreach ( $messages as $message ) {
			\WC_Admin_Meta_Boxes::add_error( __( 'Quantity rules:', 'wc-minmax-qty' ) . ' ' . $message );
		}

		Rules::flush_cache();
	}

	/**
	 * Fields inside each variation panel.
	 *
	 * @param int      $loop           Variation index.
	 * @param array    $variation_data Unused.
	 * @param \WP_Post $variation      Variation post.
	 */
	public static function render_variation_fields( $loop, $variation_data, $variation ) {
		$product = wc_get_product( $variation->ID );
		if ( ! $product ) {
			return;
		}

		$parent = wc_get_product( $product->get_parent_id() );
		if ( $parent && Rules::combines_variations( $parent ) ) {
			echo '<p class="form-row form-row-full wcmmq-variation-note"><em>'
				. esc_html__( 'Quantity rules: "Combine variations" is on for this product, so the product-level rules apply to all variations together.', 'wc-minmax-qty' )
				. '</em></p>';
			return;
		}

		$values    = Rules::product_values( $product );
		$inherited = $parent ? Rules::for_product( $parent ) : new \WCMMQ\Rule();

		$fields = array(
			'min'  => array( __( 'Minimum quantity', 'wc-minmax-qty' ), 'form-row-first' ),
			'max'  => array( __( 'Maximum quantity', 'wc-minmax-qty' ), 'form-row-last' ),
			'step' => array( __( 'Sell in multiples of', 'wc-minmax-qty' ), 'form-row-first' ),
		);

		echo '<div class="wcmmq-variation-fields">';
		foreach ( $fields as $field => $config ) {
			woocommerce_wp_text_input(
				array(
					'id'                => "wcmmq_variation_{$field}_{$loop}",
					'name'              => "wcmmq_variation_{$field}[{$loop}]",
					'label'             => $config[0],
					'type'              => 'number',
					'value'             => $values[ $field ] ? $values[ $field ] : '',
					'placeholder'       => self::placeholder( $inherited, $field ),
					'custom_attributes' => self::number_attributes(),
					'wrapper_class'     => 'form-row ' . $config[1],
				)
			);
		}
		echo '</div>';
	}

	/**
	 * Saves variation fields. WooCommerce checks the save-variations nonce and the
	 * edit_products capability before this action runs.
	 *
	 * @param int $variation_id Variation id.
	 * @param int $i            Index of the variation in the posted arrays.
	 */
	public static function save_variation_fields( $variation_id, $i ) {
		$product = wc_get_product( $variation_id );
		if ( ! $product ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified by WooCommerce; sanitised by sanitize_qty().
		$posted = array();
		foreach ( Rules::FIELDS as $field ) {
			$key              = "wcmmq_variation_{$field}";
			$posted[ $field ] = isset( $_POST[ $key ][ $i ] ) ? wp_unslash( $_POST[ $key ][ $i ] ) : null;
		}
		// phpcs:enable

		// Fields are not rendered when "Combine variations" is on; keep what is stored.
		if ( null === $posted['min'] && null === $posted['max'] && null === $posted['step'] ) {
			return;
		}

		list( $values, $messages ) = Rules::normalize(
			Rules::sanitize_qty( $posted['min'] ),
			Rules::sanitize_qty( $posted['max'] ),
			Rules::sanitize_qty( $posted['step'] )
		);

		self::store_values( $product, $values );
		$product->save_meta_data();

		foreach ( $messages as $message ) {
			\WC_Admin_Meta_Boxes::add_error(
				sprintf(
					/* translators: 1: variation id, 2: message */
					__( 'Quantity rules for variation #%1$d: %2$s', 'wc-minmax-qty' ),
					$variation_id,
					$message
				)
			);
		}

		Rules::flush_cache();
	}

	/**
	 * Writes min / max / step meta, deleting keys that are empty so unset rules leave no rows.
	 *
	 * @param \WC_Product                     $product Product or variation.
	 * @param array{min:int,max:int,step:int} $values  Values.
	 */
	private static function store_values( $product, $values ) {
		$keys = array(
			'min'  => Rules::META_MIN,
			'max'  => Rules::META_MAX,
			'step' => Rules::META_STEP,
		);
		foreach ( $keys as $field => $key ) {
			if ( $values[ $field ] > 0 ) {
				$product->update_meta_data( $key, $values[ $field ] );
			} else {
				$product->delete_meta_data( $key );
			}
		}
	}
}
