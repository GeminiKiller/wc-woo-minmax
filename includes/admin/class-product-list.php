<?php
/**
 * Products list: rules column, Quick Edit and Bulk Edit.
 *
 * @package WCMMQ
 */

namespace WCMMQ\Admin;

use WCMMQ\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Shows each product's rule in Products → All Products and lets it be changed
 * with Quick Edit (one product) or Bulk Edit (many products).
 *
 * Saving runs after WooCommerce's own quick/bulk edit save, which has already checked
 * the woocommerce_quick_edit_nonce and the edit_post capability.
 */
final class Product_List {

	const COLUMN = 'wcmmq_rules';

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_filter( 'manage_edit-product_columns', array( __CLASS__, 'add_column' ), 20 );
		add_action( 'manage_product_posts_custom_column', array( __CLASS__, 'render_column' ), 10, 2 );
		add_action( 'woocommerce_product_quick_edit_end', array( __CLASS__, 'render_quick_edit' ) );
		add_action( 'woocommerce_product_bulk_edit_end', array( __CLASS__, 'render_bulk_edit' ) );
		add_action( 'woocommerce_product_quick_edit_save', array( __CLASS__, 'save_quick_edit' ) );
		add_action( 'woocommerce_product_bulk_edit_save', array( __CLASS__, 'save_bulk_edit' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Adds the column before the date.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function add_column( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			if ( 'date' === $key ) {
				$out[ self::COLUMN ] = __( 'Qty rules', 'wc-minmax-qty' );
			}
			$out[ $key ] = $label;
		}
		if ( ! isset( $out[ self::COLUMN ] ) ) {
			$out[ self::COLUMN ] = __( 'Qty rules', 'wc-minmax-qty' );
		}
		return $out;
	}

	/**
	 * Column content: the rule that applies, with values set on the product itself in bold.
	 * Also prints the product's own values for Quick Edit to read.
	 *
	 * @param string $column  Column id.
	 * @param int    $post_id Product id.
	 */
	public static function render_column( $column, $post_id ) {
		if ( self::COLUMN !== $column ) {
			return;
		}
		$product = wc_get_product( $post_id );
		if ( ! $product ) {
			return;
		}

		$own = Rules::product_values( $product );
		printf(
			'<div class="hidden" id="wcmmq_inline_%1$d" data-min="%2$s" data-max="%3$s" data-step="%4$s"></div>',
			(int) $post_id,
			esc_attr( $own['min'] ? $own['min'] : '' ),
			esc_attr( $own['max'] ? $own['max'] : '' ),
			esc_attr( $own['step'] ? $own['step'] : '' )
		);

		if ( $product->is_type( 'variable' ) && ! Rules::combines_variations( $product ) ) {
			$has_own = array_filter( $own );
			echo '<span class="description">' . esc_html__( 'Per variation', 'wc-minmax-qty' ) . '</span>';
			if ( $has_own ) {
				echo '<br>' . wp_kses_post( self::summary( Rules::for_product( $product ), $own ) );
			}
			return;
		}

		$rule = Rules::for_product( $product );
		if ( ! $rule->has_limits() ) {
			echo '<span class="na">&ndash;</span>';
			return;
		}
		echo wp_kses_post( self::summary( $rule, $own ) );
		if ( Rules::combines_variations( $product ) ) {
			echo '<br><span class="description">' . esc_html__( 'Variations combined', 'wc-minmax-qty' ) . '</span>';
		}
	}

	/**
	 * "Min 100 · Max 500 · ×10", own values in bold, inherited ones with a tooltip naming the source.
	 *
	 * @param \WCMMQ\Rule $rule Resolved rule.
	 * @param array       $own  Product's own values.
	 * @return string HTML.
	 */
	private static function summary( $rule, $own ) {
		$labels  = array(
			/* translators: %d: quantity */
			'min'  => __( 'Min %d', 'wc-minmax-qty' ),
			/* translators: %d: quantity */
			'max'  => __( 'Max %d', 'wc-minmax-qty' ),
			/* translators: %d: quantity */
			'step' => __( '×%d', 'wc-minmax-qty' ),
		);
		$sources = array(
			'product'  => __( 'Set on this product', 'wc-minmax-qty' ),
			'category' => __( 'From a category', 'wc-minmax-qty' ),
			'default'  => __( 'Store default', 'wc-minmax-qty' ),
		);
		$parts   = array();
		foreach ( $labels as $field => $label ) {
			if ( $rule->$field <= 0 ) {
				continue;
			}
			$text    = esc_html( sprintf( $label, $rule->$field ) );
			$source  = $rule->source[ $field ];
			$title   = isset( $sources[ $source ] ) ? $sources[ $source ] : '';
			$parts[] = $own[ $field ] ? '<strong title="' . esc_attr( $title ) . '">' . $text . '</strong>' : '<span title="' . esc_attr( $title ) . '">' . $text . '</span>';
		}
		return implode( ' · ', $parts );
	}

	/**
	 * Field markup shared by Quick Edit and Bulk Edit.
	 *
	 * @param string $placeholder Placeholder for every field.
	 */
	private static function render_fields( $placeholder ) {
		$fields = array(
			'min'  => __( 'Min qty', 'wc-minmax-qty' ),
			'max'  => __( 'Max qty', 'wc-minmax-qty' ),
			'step' => __( 'Multiples of', 'wc-minmax-qty' ),
		);
		echo '<br class="clear" /><h4>' . esc_html__( 'Quantity rules', 'wc-minmax-qty' ) . '</h4><div class="inline-edit-group wcmmq-inline-fields">';
		foreach ( $fields as $field => $label ) {
			printf(
				'<label class="alignleft"><span class="title">%1$s</span><span class="input-text-wrap"><input type="number" min="0" step="1" name="wcmmq_%2$s" class="text wcmmq_%2$s" value="" placeholder="%3$s" /></span></label>',
				esc_html( $label ),
				esc_attr( $field ),
				esc_attr( $placeholder )
			);
		}
		echo '</div>';
	}

	/**
	 * Quick Edit fields.
	 */
	public static function render_quick_edit() {
		self::render_fields( __( 'Inherit', 'wc-minmax-qty' ) );
	}

	/**
	 * Bulk Edit fields.
	 */
	public static function render_bulk_edit() {
		self::render_fields( __( '— No change —', 'wc-minmax-qty' ) );
		echo '<p class="description wcmmq-bulk-help">' . esc_html__( 'Enter 0 to remove a product\'s own value so it inherits from its category or the store default.', 'wc-minmax-qty' ) . '</p>';
	}

	/**
	 * Raw posted value for a field, or null when the field was not sent.
	 *
	 * @param string $field min|max|step.
	 * @return string|null
	 */
	private static function posted( $field ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked by WooCommerce; sanitised by the caller.
		return isset( $_REQUEST[ "wcmmq_{$field}" ] ) ? trim( (string) wp_unslash( $_REQUEST[ "wcmmq_{$field}" ] ) ) : null;
	}

	/**
	 * Quick Edit save: the fields replace the product's own values (empty = inherit).
	 *
	 * @param \WC_Product $product Product.
	 */
	public static function save_quick_edit( $product ) {
		if ( null === self::posted( 'min' ) ) {
			return;
		}
		$values = array();
		foreach ( Rules::FIELDS as $field ) {
			$values[ $field ] = Rules::sanitize_qty( self::posted( $field ) );
		}
		self::store( $product, $values );
	}

	/**
	 * Bulk Edit save: only fields with a value change; 0 clears.
	 *
	 * @param \WC_Product $product Product.
	 */
	public static function save_bulk_edit( $product ) {
		$current = Rules::product_values( $product );
		$changed = false;
		foreach ( Rules::FIELDS as $field ) {
			$raw = self::posted( $field );
			if ( null === $raw || '' === $raw ) {
				continue;
			}
			$current[ $field ] = Rules::sanitize_qty( $raw );
			$changed           = true;
		}
		if ( $changed ) {
			self::store( $product, $current );
		}
	}

	/**
	 * Normalises and saves own values.
	 *
	 * @param \WC_Product $product Product.
	 * @param array       $values  min/max/step.
	 */
	private static function store( $product, $values ) {
		list( $values ) = Rules::normalize( $values['min'], $values['max'], $values['step'] );
		$keys           = array(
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
		$product->save_meta_data();
		Rules::flush_cache();
	}

	/**
	 * Quick Edit helper script on the Products list.
	 *
	 * @param string $hook Admin page.
	 */
	public static function enqueue( $hook ) {
		$screen = get_current_screen();
		if ( 'edit.php' !== $hook || ! $screen || 'product' !== $screen->post_type ) {
			return;
		}
		wp_enqueue_script( 'wcmmq-quick-edit', WCMMQ_URL . 'assets/js/admin-quick-edit.js', array( 'jquery', 'inline-edit-post' ), WCMMQ_VERSION, true );
		wp_register_style( 'wcmmq-admin', false, array(), WCMMQ_VERSION );
		wp_enqueue_style( 'wcmmq-admin' );
		wp_add_inline_style( 'wcmmq-admin', 'table.wp-list-table .column-wcmmq_rules{width:9em}.wcmmq-inline-fields label.alignleft{margin-right:12px}.wcmmq-inline-fields .title{width:auto;margin-right:6px}.wcmmq-inline-fields input{width:80px}' );
	}
}
