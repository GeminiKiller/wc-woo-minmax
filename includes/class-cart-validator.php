<?php
/**
 * Cart and checkout validation.
 *
 * @package WCMMQ
 */

namespace WCMMQ;

defined( 'ABSPATH' ) || exit;

/**
 * Blocks quantities that break a rule.
 *
 * - Adding to cart (classic forms, AJAX buttons and the Store API used by blocks).
 * - Changing quantities on the classic cart page.
 * - Every cart / checkout load and checkout submission, classic and block, through
 *   woocommerce_check_cart_items. Errors there stop the order being placed.
 *
 * Quantities are counted per product (or per variation). With "Combine variations"
 * they are counted per parent product across all its variations.
 */
final class Cart_Validator {

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate_add_to_cart' ), 20, 4 );
		add_filter( 'woocommerce_update_cart_validation', array( __CLASS__, 'validate_update_cart' ), 20, 4 );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check_cart' ), 20 );
	}

	/**
	 * Key under which a product's quantity is counted.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return string
	 */
	public static function group_key( $product ) {
		if ( $product->is_type( 'variation' ) && Rules::combines_variations( $product ) ) {
			return 'p' . $product->get_parent_id();
		}
		return 'p' . $product->get_id();
	}

	/**
	 * The product whose name is shown in messages for a group.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return \WC_Product
	 */
	private static function display_product( $product ) {
		if ( $product->is_type( 'variation' ) && Rules::combines_variations( $product ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent ) {
				return $parent;
			}
		}
		return $product;
	}

	/**
	 * Quantity in the cart per group, optionally leaving one cart line out.
	 *
	 * @param string $skip_key Cart item key to leave out.
	 * @return array<string,array{qty:int|float,product:\WC_Product}>
	 */
	private static function cart_groups( $skip_key = '' ) {
		$groups = array();
		if ( ! WC()->cart ) {
			return $groups;
		}
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			if ( $key === $skip_key || empty( $item['data'] ) || ! $item['data'] instanceof \WC_Product ) {
				continue;
			}
			$group = self::group_key( $item['data'] );
			if ( ! isset( $groups[ $group ] ) ) {
				$groups[ $group ] = array(
					'qty'     => 0,
					'product' => $item['data'],
				);
			}
			$groups[ $group ]['qty'] += $item['quantity'];
		}
		return $groups;
	}

	/**
	 * Messages for a quantity that breaks the product's rule.
	 *
	 * @param \WC_Product $product    Product or variation.
	 * @param int|float   $qty        Total quantity counted for its group.
	 * @param bool        $check_min  Whether to check the minimum and multiple (false: maximum only).
	 * @return string[]
	 */
	public static function violations( $product, $qty, $check_min = true ) {
		if ( $product->is_sold_individually() || $qty <= 0 ) {
			return array();
		}

		$rule = Stock_Guard::effective_rule( $product );
		if ( ! $rule->has_limits() ) {
			return array();
		}

		$name     = self::display_product( $product )->get_name();
		$messages = array();

		if ( $check_min && $rule->min > 0 && $qty < $rule->min ) {
			$messages[] = sprintf(
				/* translators: 1: product name, 2: minimum, 3: quantity in cart */
				__( 'The minimum quantity for "%1$s" is %2$d. You have %3$d.', 'wc-minmax-qty' ),
				$name,
				$rule->min,
				$qty
			);
		}
		if ( $rule->max > 0 && $qty > $rule->max ) {
			$messages[] = sprintf(
				/* translators: 1: product name, 2: maximum, 3: quantity */
				__( 'The maximum quantity for "%1$s" is %2$d. You have %3$d.', 'wc-minmax-qty' ),
				$name,
				$rule->max,
				$qty
			);
		}
		if ( $check_min && $rule->step > 1 && 0 !== ( (int) $qty ) % $rule->step ) {
			$messages[] = sprintf(
				/* translators: 1: product name, 2: multiple, 3: quantity */
				__( '"%1$s" is sold in multiples of %2$d. You have %3$d.', 'wc-minmax-qty' ),
				$name,
				$rule->step,
				$qty
			);
		}

		/**
		 * Filters the rule messages for one product group in the cart.
		 *
		 * @param string[]    $messages Messages; empty means the quantity is fine.
		 * @param \WC_Product $product  Product or variation.
		 * @param int|float   $qty      Total quantity counted.
		 * @param Rule        $rule     The rule.
		 */
		return (array) apply_filters( 'wcmmq_quantity_violations', $messages, $product, $qty, $rule );
	}

	/**
	 * Adds error notices once each.
	 *
	 * @param string[] $messages Messages.
	 */
	private static function add_errors( $messages ) {
		foreach ( $messages as $message ) {
			if ( ! wc_has_notice( $message, 'error' ) ) {
				wc_add_notice( $message, 'error' );
			}
		}
	}

	/**
	 * Add to cart.
	 *
	 * The minimum and multiple are checked against what the cart will hold after the
	 * add. They are not checked here when variations are combined (the shopper may
	 * add several variations one by one). For Store API requests (block cart) they are
	 * only checked when the "refuse" setting is on; by default WooCommerce raises a new
	 * line to the minimum itself. check_cart() covers every case at checkout.
	 *
	 * @param bool      $passed       Whether validation passed so far.
	 * @param int       $product_id   Product id.
	 * @param int|float $quantity     Quantity being added.
	 * @param int       $variation_id Variation id.
	 * @return bool
	 */
	public static function validate_add_to_cart( $passed, $product_id, $quantity, $variation_id = 0 ) {
		if ( ! $passed ) {
			return $passed;
		}

		$product = wc_get_product( $variation_id ? $variation_id : $product_id );
		if ( ! $product || $product->is_type( 'variable' ) ) {
			return $passed;
		}

		$groups   = self::cart_groups();
		$group    = self::group_key( $product );
		$in_cart  = isset( $groups[ $group ] ) ? $groups[ $group ]['qty'] : 0;
		$is_store = function_exists( 'WC' ) && method_exists( WC(), 'is_store_api_request' ) && WC()->is_store_api_request();

		$refuse    = 'refuse' === get_option( Rules::OPT_STORE_API_MIN, 'raise' );
		$check_min = ! Quantity_Limits::is_combined( $product ) && ( ! $is_store || $refuse );
		$messages  = self::violations( $product, $in_cart + (float) $quantity, $check_min );

		if ( $messages ) {
			self::add_errors( $messages );
			return false;
		}
		return $passed;
	}

	/**
	 * Quantity change on the classic cart page.
	 *
	 * @param bool      $passed   Whether validation passed so far.
	 * @param string    $key      Cart item key.
	 * @param array     $values   Cart item.
	 * @param int|float $quantity New quantity.
	 * @return bool
	 */
	public static function validate_update_cart( $passed, $key, $values, $quantity ) {
		if ( ! $passed || $quantity <= 0 || empty( $values['data'] ) || ! $values['data'] instanceof \WC_Product ) {
			return $passed;
		}

		$product  = $values['data'];
		$groups   = self::cart_groups( $key );
		$group    = self::group_key( $product );
		$others   = isset( $groups[ $group ] ) ? $groups[ $group ]['qty'] : 0;
		$messages = self::violations( $product, $others + (float) $quantity, ! Quantity_Limits::is_combined( $product ) );

		if ( $messages ) {
			self::add_errors( $messages );
			return false;
		}
		return $passed;
	}

	/**
	 * Full check of the cart, run by WooCommerce on the cart and checkout pages, on
	 * checkout submission and by the Store API. Any error blocks checkout.
	 */
	public static function check_cart() {
		if ( ! WC()->cart || WC()->cart->is_empty() ) {
			return;
		}

		$messages = array();
		foreach ( self::cart_groups() as $group ) {
			$messages = array_merge( $messages, self::violations( $group['product'], $group['qty'] ) );
		}

		$messages = array_merge( $messages, self::order_violations() );
		self::add_errors( $messages );
	}

	/**
	 * Store-wide order rule messages for the current cart.
	 *
	 * @return string[]
	 */
	public static function order_violations() {
		$rules = Rules::order_rules();
		if ( ! array_filter( $rules ) ) {
			return array();
		}

		$items    = 0;
		$total    = 0.0;
		$with_tax = WC()->cart->display_prices_including_tax();

		foreach ( WC()->cart->get_cart() as $item ) {
			if ( empty( $item['data'] ) || ! $item['data'] instanceof \WC_Product || Rules::is_excluded_from_order_rules( $item['data'] ) ) {
				continue;
			}
			$items += $item['quantity'];
			$total += (float) $item['line_subtotal'] + ( $with_tax ? (float) $item['line_subtotal_tax'] : 0 );
		}

		$messages = array();
		if ( $rules['min_items'] > 0 && $items < $rules['min_items'] ) {
			/* translators: 1: minimum, 2: current */
			$messages[] = sprintf( __( 'Your order must contain at least %1$d items. It has %2$d.', 'wc-minmax-qty' ), $rules['min_items'], $items );
		}
		if ( $rules['max_items'] > 0 && $items > $rules['max_items'] ) {
			/* translators: 1: maximum, 2: current */
			$messages[] = sprintf( __( 'Your order can contain at most %1$d items. It has %2$d.', 'wc-minmax-qty' ), $rules['max_items'], $items );
		}
		if ( $rules['min_total'] > 0 && $total < $rules['min_total'] ) {
			/* translators: 1: minimum total, 2: current total */
			$messages[] = sprintf( __( 'The minimum order amount is %1$s. Your cart comes to %2$s.', 'wc-minmax-qty' ), self::money( $rules['min_total'] ), self::money( $total ) );
		}
		if ( $rules['max_total'] > 0 && $total > $rules['max_total'] ) {
			/* translators: 1: maximum total, 2: current total */
			$messages[] = sprintf( __( 'The maximum order amount is %1$s. Your cart comes to %2$s.', 'wc-minmax-qty' ), self::money( $rules['max_total'] ), self::money( $total ) );
		}

		return $messages;
	}

	/**
	 * Plain-text price, e.g. "RM100.00".
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	private static function money( $amount ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}
}
