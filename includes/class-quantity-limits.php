<?php
/**
 * Feeds rules into WooCommerce's own quantity limits.
 *
 * @package WCMMQ
 */

namespace WCMMQ;

defined( 'ABSPATH' ) || exit;

/**
 * Applies each product's rule through WooCommerce's purchase-quantity filters.
 *
 * WooCommerce reads these filters for the product page quantity box, the variation
 * picker (min_qty / max_qty), the shop-page add to cart buttons and the Store API
 * that powers the block cart and checkout, so one set of filters covers them all.
 *
 * With "Combine variations" each cart line may hold any amount: the minimum and the
 * multiple apply to all variations together and are checked by Cart_Validator.
 */
final class Quantity_Limits {

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_quantity_input_min', array( __CLASS__, 'filter_min' ), 20, 2 );
		add_filter( 'woocommerce_quantity_input_max', array( __CLASS__, 'filter_max' ), 20, 2 );
		add_filter( 'woocommerce_quantity_input_step', array( __CLASS__, 'filter_step' ), 20, 2 );
		add_filter( 'woocommerce_available_variation', array( __CLASS__, 'variation_data' ), 20, 3 );
		add_filter( 'woocommerce_loop_add_to_cart_args', array( __CLASS__, 'loop_add_to_cart_args' ), 20, 2 );
		add_action( 'woocommerce_before_add_to_cart_quantity', array( __CLASS__, 'render_notice' ) );
		add_action( 'woocommerce_after_shop_loop_item_title', array( __CLASS__, 'render_loop_notice' ), 15 );
		add_shortcode( 'wcmmq_quantity_rule', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * The rule to apply to one cart line / quantity box, or null when none applies.
	 *
	 * @param mixed $product Product.
	 * @return Rule|null
	 */
	public static function line_rule( $product ) {
		if ( ! $product instanceof \WC_Product || $product->is_sold_individually() ) {
			return null;
		}

		// A variable product's own box is only a placeholder until a variation is picked,
		// and then each variation's limits apply. Combined products keep the shared max.
		if ( $product->is_type( 'variable' ) && ! self::is_combined( $product ) ) {
			return null;
		}

		$rule = Stock_Guard::effective_rule( $product );
		if ( ! $rule->has_limits() ) {
			return null;
		}

		if ( self::is_combined( $product ) ) {
			$rule->min  = 0;
			$rule->step = 0;
		}

		return $rule;
	}

	/**
	 * Whether the product is a variable product, or a variation of one, with "Combine variations" on.
	 *
	 * @param \WC_Product $product Product.
	 * @return bool
	 */
	public static function is_combined( $product ) {
		return ( $product->is_type( 'variation' ) || $product->is_type( 'variable' ) ) && Rules::combines_variations( $product );
	}

	/**
	 * Minimum purchase quantity.
	 *
	 * @param int|float   $min     Current minimum.
	 * @param \WC_Product $product Product.
	 * @return int|float
	 */
	public static function filter_min( $min, $product ) {
		$rule = self::line_rule( $product );
		return ( $rule && $rule->min > 0 ) ? max( (int) $min, $rule->min ) : $min;
	}

	/**
	 * Maximum purchase quantity. Never raised above WooCommerce's own limit (such as stock).
	 *
	 * @param int|float   $max     Current maximum (-1 = none).
	 * @param \WC_Product $product Product.
	 * @return int|float
	 */
	public static function filter_max( $max, $product ) {
		$rule = self::line_rule( $product );
		if ( ! $rule || $rule->max <= 0 ) {
			return $max;
		}
		return ( $max > 0 ) ? min( (int) $max, $rule->max ) : $rule->max;
	}

	/**
	 * Quantity step.
	 *
	 * @param int|float   $step    Current step.
	 * @param \WC_Product $product Product.
	 * @return int|float
	 */
	public static function filter_step( $step, $product ) {
		$rule = self::line_rule( $product );
		return ( $rule && $rule->step > 0 ) ? $rule->step : $step;
	}

	/**
	 * Adds the step and notice text to each variation, for assets/js/variations.js.
	 * WooCommerce already fills min_qty and max_qty from the filters above.
	 *
	 * @param array                 $data      Variation data.
	 * @param \WC_Product_Variable  $variable  Parent product.
	 * @param \WC_Product_Variation $variation Variation.
	 * @return array
	 */
	public static function variation_data( $data, $variable, $variation ) {
		$rule                 = self::line_rule( $variation );
		$data['wcmmq_step']   = ( $rule && $rule->step > 0 ) ? $rule->step : 1;
		$data['wcmmq_notice'] = self::notice_html( $variation );
		return $data;
	}

	/**
	 * Shop / archive "Add to cart" buttons add the minimum instead of 1.
	 *
	 * @param array       $args    Button args.
	 * @param \WC_Product $product Product.
	 * @return array
	 */
	public static function loop_add_to_cart_args( $args, $product ) {
		if ( $product instanceof \WC_Product && $product->is_type( 'simple' ) ) {
			$args['quantity'] = max( 1, (int) $product->get_min_purchase_quantity() );
		}
		return $args;
	}

	/**
	 * Short text such as "Minimum 100 · Sold in multiples of 10".
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return string Escaped HTML, or '' when there is nothing to say.
	 */
	public static function notice_html( $product ) {
		if ( ! $product instanceof \WC_Product || $product->is_sold_individually() || Stock_Guard::is_short( $product ) ) {
			return '';
		}

		$rule = Rules::for_product( $product );
		if ( ! $rule->has_limits() ) {
			return '';
		}

		$parts = array();
		if ( $rule->min > 1 ) {
			/* translators: %d: quantity */
			$parts[] = sprintf( __( 'Minimum %d', 'wc-minmax-qty' ), $rule->min );
		}
		if ( $rule->max > 0 ) {
			/* translators: %d: quantity */
			$parts[] = sprintf( __( 'Maximum %d', 'wc-minmax-qty' ), $rule->max );
		}
		if ( $rule->step > 1 ) {
			/* translators: %d: quantity */
			$parts[] = sprintf( __( 'Sold in multiples of %d', 'wc-minmax-qty' ), $rule->step );
		}
		if ( ! $parts ) {
			return '';
		}

		$text = implode( ' · ', $parts );
		if ( self::is_combined( $product ) ) {
			$text .= ' ' . __( '(all options combined)', 'wc-minmax-qty' );
		}

		/**
		 * Filters the quantity rule text shown above the quantity box. Return '' to hide it.
		 *
		 * @param string      $text    Plain text.
		 * @param Rule        $rule    The rule.
		 * @param \WC_Product $product Product or variation.
		 */
		$text = apply_filters( 'wcmmq_product_notice_text', $text, $rule, $product );

		return '' === $text ? '' : esc_html( $text );
	}

	/**
	 * Prints the rule text on the product page.
	 */
	public static function render_notice() {
		global $product;
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		// Variable products: filled in by JS when a variation is picked, unless combined.
		$combined = self::is_combined( $product );
		$html     = ( $product->is_type( 'variable' ) && ! $combined ) ? '' : self::notice_html( $product );
		echo '<p class="wcmmq-notice"' . ( $combined ? ' data-combined="1"' : '' ) . '>' . $html . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in notice_html().
	}

	/**
	 * Prints the rule text on product cards (shop, category pages, [products] shortcode
	 * and page-builder product grids that use WooCommerce's card template), under the price.
	 */
	public static function render_loop_notice() {
		if ( 'no' === get_option( Rules::OPT_SHOW_LOOP, 'yes' ) ) {
			return;
		}
		global $product;
		if ( Stock_Guard::MODE_UNAVAILABLE === Stock_Guard::mode() && Stock_Guard::is_short( $product ) ) {
			echo '<p class="wcmmq-notice wcmmq-loop-notice wcmmq-stock-short">' . esc_html( Stock_Guard::filter_availability_text( '', $product ) ) . '</p>';
			return;
		}
		$html = self::card_notice_html( $product );
		if ( '' !== $html ) {
			echo '<p class="wcmmq-notice wcmmq-loop-notice">' . $html . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in notice_html().
		}
	}

	/**
	 * Rule text for a product card. Variable products only show it when their variations
	 * share one rule (combined); otherwise each variation can differ.
	 *
	 * @param mixed $product Product.
	 * @return string Escaped HTML or ''.
	 */
	private static function card_notice_html( $product ) {
		if ( ! $product instanceof \WC_Product ) {
			return '';
		}
		if ( $product->is_type( 'variable' ) && ! self::is_combined( $product ) ) {
			return '';
		}
		return self::notice_html( $product );
	}

	/**
	 * [wcmmq_quantity_rule] or [wcmmq_quantity_rule id="123"]: the rule text for a product,
	 * for custom product templates such as Elementor Pro Loop Grid. Defaults to the current product.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'wcmmq_quantity_rule' );
		if ( $atts['id'] ) {
			$product = wc_get_product( absint( $atts['id'] ) );
		} elseif ( isset( $GLOBALS['product'] ) && $GLOBALS['product'] instanceof \WC_Product ) {
			$product = $GLOBALS['product'];
		} else {
			$product = wc_get_product( get_the_ID() );
		}
		$html = self::card_notice_html( $product );
		return '' === $html ? '' : '<p class="wcmmq-notice wcmmq-shortcode-notice">' . $html . '</p>';
	}

	/**
	 * Loads the variation helper on product pages.
	 */
	public static function enqueue() {
		if ( ! is_product() ) {
			return;
		}
		$product = wc_get_product( get_queried_object_id() );
		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			return;
		}
		wp_enqueue_script(
			'wcmmq-variations',
			WCMMQ_URL . 'assets/js/variations.js',
			array( 'jquery', 'wc-add-to-cart-variation' ),
			WCMMQ_VERSION,
			true
		);
	}
}
