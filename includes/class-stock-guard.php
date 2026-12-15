<?php
/**
 * Products whose stock is below their minimum.
 *
 * @package WCMMQ
 */

namespace WCMMQ;

defined( 'ABSPATH' ) || exit;

/**
 * Handles products whose stock cannot cover their minimum quantity.
 *
 * Applies only when WooCommerce manages the product's stock and backorders are off;
 * otherwise stock never limits a purchase. Two modes (WooCommerce → Settings → Min/Max):
 *
 * - unavailable (default): the product can't be bought. The add to cart button is hidden
 *   and the stock line explains why.
 * - allow_remaining: the customer may buy exactly the remaining stock.
 *
 * Not applied to "Combine variations" products, whose minimum is spread over variations.
 */
final class Stock_Guard {

	const MODE_UNAVAILABLE = 'unavailable';
	const MODE_REMAINING   = 'allow_remaining';

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'filter_purchasable' ), 20, 2 );
		add_filter( 'woocommerce_variation_is_purchasable', array( __CLASS__, 'filter_purchasable' ), 20, 2 );
		add_filter( 'woocommerce_get_availability_text', array( __CLASS__, 'filter_availability_text' ), 20, 2 );
		add_filter( 'woocommerce_get_availability_class', array( __CLASS__, 'filter_availability_class' ), 20, 2 );
		// WooCommerce skips the stock line for products that can't be bought, so print it here
		// (before the simple add to cart form at priority 30, which then outputs nothing).
		add_action( 'woocommerce_simple_add_to_cart', array( __CLASS__, 'render_short_notice' ), 25 );
	}

	/**
	 * Explains on the product page why a short product can't be bought.
	 */
	public static function render_short_notice() {
		global $product;
		if ( self::MODE_UNAVAILABLE !== self::mode() || ! self::is_short( $product ) ) {
			return;
		}
		echo '<p class="stock out-of-stock wcmmq-stock-short">' . esc_html( self::filter_availability_text( '', $product ) ) . '</p>';
	}

	/**
	 * Current mode.
	 *
	 * @return string
	 */
	public static function mode() {
		$mode = get_option( Rules::OPT_LOW_STOCK, self::MODE_UNAVAILABLE );
		return self::MODE_REMAINING === $mode ? self::MODE_REMAINING : self::MODE_UNAVAILABLE;
	}

	/**
	 * Stock that limits purchases, or null when stock does not limit them.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return int|null
	 */
	public static function limiting_stock( $product ) {
		if ( ! $product->managing_stock() || $product->backorders_allowed() ) {
			return null;
		}
		return (int) $product->get_stock_quantity();
	}

	/**
	 * Whether stock is above zero but below the product's minimum.
	 *
	 * @param mixed $product Product.
	 * @return bool
	 */
	public static function is_short( $product ) {
		if ( ! $product instanceof \WC_Product || $product->is_type( 'variable' ) || $product->is_sold_individually() ) {
			return false;
		}
		if ( $product->is_type( 'variation' ) && Rules::combines_variations( $product ) ) {
			return false;
		}
		$stock = self::limiting_stock( $product );
		if ( null === $stock || $stock <= 0 ) {
			return false;
		}
		return $stock < Rules::for_product( $product )->min;
	}

	/**
	 * The rule to enforce, after allowing for short stock in "allow remaining" mode:
	 * the minimum and maximum become the remaining stock and the multiple is dropped.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return Rule
	 */
	public static function effective_rule( $product ) {
		$rule = Rules::for_product( $product );
		if ( self::MODE_REMAINING === self::mode() && self::is_short( $product ) ) {
			$stock      = (int) self::limiting_stock( $product );
			$rule->min  = $stock;
			$rule->max  = $stock;
			$rule->step = 0;
		}
		return $rule;
	}

	/**
	 * Unavailable mode: short products can't be bought.
	 *
	 * @param bool        $purchasable Purchasable so far.
	 * @param \WC_Product $product     Product.
	 * @return bool
	 */
	public static function filter_purchasable( $purchasable, $product ) {
		if ( $purchasable && self::MODE_UNAVAILABLE === self::mode() && self::is_short( $product ) ) {
			return false;
		}
		return $purchasable;
	}

	/**
	 * Explains the shortage in the stock line.
	 *
	 * @param string      $text    Availability text.
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	public static function filter_availability_text( $text, $product ) {
		if ( ! self::is_short( $product ) ) {
			return $text;
		}
		$stock = (int) self::limiting_stock( $product );
		$min   = Rules::for_product( $product )->min;

		if ( self::MODE_REMAINING === self::mode() ) {
			/* translators: %d: remaining stock */
			return sprintf( __( 'Only %d left. You can buy all of the remaining stock.', 'wc-minmax-qty' ), $stock );
		}
		/* translators: 1: remaining stock, 2: minimum quantity */
		return sprintf( __( 'Only %1$d left, not enough for the minimum order of %2$d.', 'wc-minmax-qty' ), $stock, $min );
	}

	/**
	 * Shows short products as out of stock in unavailable mode.
	 *
	 * @param string      $css_class Availability class.
	 * @param \WC_Product $product   Product.
	 * @return string
	 */
	public static function filter_availability_class( $css_class, $product ) {
		if ( self::MODE_UNAVAILABLE === self::mode() && self::is_short( $product ) ) {
			return 'out-of-stock';
		}
		return $css_class;
	}
}
