<?php
/**
 * Rule storage keys, sanitising and precedence resolution.
 *
 * @package WCMMQ
 */

namespace WCMMQ;

defined( 'ABSPATH' ) || exit;

/**
 * Central place for reading quantity rules.
 *
 * Precedence, decided field by field (min, max and step separately):
 *
 *   variation  →  product  →  category  →  store-wide default
 *
 * The first level that sets a value wins. So a category can set "sell in packs of 6"
 * while a single product in it sets its own maximum, and both apply.
 *
 * When a product is in several categories that set the same field, the strictest
 * value wins: the highest minimum, the lowest maximum and the largest step.
 *
 * When "Combine variations" is ticked on a variable product, variation-level rules
 * are ignored: all variations share the parent product's rule (the quantities will
 * be counted together when enforcement is added).
 */
final class Rules {

	/** Product / variation meta keys. */
	const META_MIN           = '_wcmmq_min';
	const META_MAX           = '_wcmmq_max';
	const META_STEP          = '_wcmmq_step';
	const META_EXCLUDE_ORDER = '_wcmmq_exclude_order_rules';
	const META_COMBINE       = '_wcmmq_combine_variations';

	/** Category term meta keys. */
	const TERM_MIN  = 'wcmmq_min';
	const TERM_MAX  = 'wcmmq_max';
	const TERM_STEP = 'wcmmq_step';

	/** Options (store-wide). */
	const OPT_DEFAULT_MIN     = 'wcmmq_default_min';
	const OPT_DEFAULT_MAX     = 'wcmmq_default_max';
	const OPT_DEFAULT_STEP    = 'wcmmq_default_step';
	const OPT_ORDER_MIN_ITEMS = 'wcmmq_order_min_items';
	const OPT_ORDER_MAX_ITEMS = 'wcmmq_order_max_items';
	const OPT_ORDER_MIN_TOTAL = 'wcmmq_order_min_total';
	const OPT_ORDER_MAX_TOTAL = 'wcmmq_order_max_total';
	const OPT_SHOW_LOOP       = 'wcmmq_show_loop_notice';
	const OPT_LOW_STOCK       = 'wcmmq_low_stock_mode';
	const OPT_STORE_API_MIN   = 'wcmmq_store_api_below_min';

	/** WooCommerce → Settings tab id. */
	const SETTINGS_TAB = 'wcmmq';

	const FIELDS = array( 'min', 'max', 'step' );

	/**
	 * Per-request cache of resolved rules, keyed by product id.
	 *
	 * @var Rule[]
	 */
	private static $cache = array();

	/**
	 * Turns raw input into a whole number ≥ 0. Empty / invalid input becomes 0 ("no limit").
	 *
	 * @param mixed $value Raw value.
	 * @return int
	 */
	public static function sanitize_qty( $value ) {
		if ( is_string( $value ) ) {
			$value = trim( $value );
		}
		if ( '' === $value || null === $value || ! is_numeric( $value ) ) {
			return 0;
		}
		return max( 0, (int) floor( (float) $value ) );
	}

	/**
	 * Makes a min / max / step trio consistent and explains any changes made.
	 *
	 * - A maximum below the minimum is removed.
	 * - With a step, the minimum is rounded up and the maximum down to a multiple of it,
	 *   otherwise neither could ever be reached.
	 *
	 * @param int $min  Minimum.
	 * @param int $max  Maximum.
	 * @param int $step Step.
	 * @return array{0:array{min:int,max:int,step:int},1:string[]} Fixed values and messages.
	 */
	public static function normalize( $min, $max, $step ) {
		$messages = array();

		if ( $step > 0 ) {
			if ( $min > 0 && 0 !== $min % $step ) {
				$new        = (int) ( ceil( $min / $step ) * $step );
				$messages[] = sprintf(
					/* translators: 1: entered minimum, 2: step, 3: new minimum */
					__( 'Minimum %1$d is not a multiple of %2$d, so it was changed to %3$d.', 'wc-minmax-qty' ),
					$min,
					$step,
					$new
				);
				$min = $new;
			}
			if ( $max > 0 && 0 !== $max % $step ) {
				$new        = (int) ( floor( $max / $step ) * $step );
				$messages[] = 0 === $new
					? sprintf(
						/* translators: 1: entered maximum, 2: step */
						__( 'Maximum %1$d is smaller than the multiple %2$d, so it was removed.', 'wc-minmax-qty' ),
						$max,
						$step
					)
					: sprintf(
						/* translators: 1: entered maximum, 2: step, 3: new maximum */
						__( 'Maximum %1$d is not a multiple of %2$d, so it was changed to %3$d.', 'wc-minmax-qty' ),
						$max,
						$step,
						$new
					);
				$max = $new;
			}
		}

		if ( $max > 0 && $min > 0 && $max < $min ) {
			$messages[] = sprintf(
				/* translators: 1: maximum, 2: minimum */
				__( 'Maximum %1$d is lower than minimum %2$d, so the maximum was removed.', 'wc-minmax-qty' ),
				$max,
				$min
			);
			$max = 0;
		}

		return array(
			array(
				'min'  => $min,
				'max'  => $max,
				'step' => $step,
			),
			$messages,
		);
	}

	/**
	 * The effective rule for a product or variation.
	 *
	 * @param \WC_Product|int $product Product, variation, or id.
	 * @return Rule
	 */
	public static function for_product( $product ) {
		$product = $product instanceof \WC_Product ? $product : wc_get_product( $product );
		$rule    = new Rule();

		if ( ! $product ) {
			return $rule;
		}

		$id = $product->get_id();
		if ( isset( self::$cache[ $id ] ) ) {
			return clone self::$cache[ $id ];
		}

		$parent = null;
		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
		}

		/*
		 * Build the layers from most to least specific. Each layer is
		 * [ source label, array( field => int ) ].
		 */
		$layers = array();

		if ( $parent ) {
			if ( ! self::combines_variations( $parent ) ) {
				$layers[] = array( 'variation', self::product_values( $product ) );
			}
			$layers[] = array( 'product', self::product_values( $parent ) );
			$layers[] = array( 'category', self::category_values( $parent->get_category_ids() ) );
		} else {
			$layers[] = array( 'product', self::product_values( $product ) );
			$layers[] = array( 'category', self::category_values( $product->get_category_ids() ) );
		}

		$layers[] = array( 'default', self::default_values() );

		foreach ( self::FIELDS as $field ) {
			foreach ( $layers as $layer ) {
				list( $source, $values ) = $layer;
				if ( ! empty( $values[ $field ] ) ) {
					$rule->$field           = (int) $values[ $field ];
					$rule->source[ $field ] = $source;
					break;
				}
			}
		}

		/*
		 * Fields can come from different levels, so make the combination reachable:
		 * with a step, the minimum is at least one step and a multiple of it, and the
		 * maximum is rounded down to a multiple. A maximum below the minimum is raised
		 * to the minimum (that level's maximum conflicts with a stricter minimum).
		 */
		if ( $rule->step > 0 ) {
			$rule->min = (int) ( max( 1, ceil( $rule->min / $rule->step ) ) * $rule->step );
			if ( $rule->max > 0 ) {
				$rule->max = (int) ( max( 1, floor( $rule->max / $rule->step ) ) * $rule->step );
			}
		}
		if ( $rule->max > 0 && $rule->max < $rule->min ) {
			$rule->max = $rule->min;
		}

		/**
		 * Filters the resolved quantity rule for a product or variation.
		 *
		 * @param Rule        $rule    The rule. Change $rule->min, ->max, ->step.
		 * @param \WC_Product $product The product or variation.
		 */
		$rule = apply_filters( 'wcmmq_product_rule', $rule, $product );

		self::$cache[ $id ] = $rule;
		return clone $rule;
	}

	/**
	 * Clears the per-request cache (used after saving rules).
	 */
	public static function flush_cache() {
		self::$cache = array();
	}

	/**
	 * Whether variations of this variable product share one combined rule.
	 *
	 * @param \WC_Product $product Variable product (or a variation, which checks its parent).
	 * @return bool
	 */
	public static function combines_variations( $product ) {
		if ( $product->is_type( 'variation' ) ) {
			$product = wc_get_product( $product->get_parent_id() );
			if ( ! $product ) {
				return false;
			}
		}
		return 'yes' === $product->get_meta( self::META_COMBINE );
	}

	/**
	 * Whether this product is left out when counting order-level rules.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return bool
	 */
	public static function is_excluded_from_order_rules( $product ) {
		if ( $product->is_type( 'variation' ) ) {
			$product = wc_get_product( $product->get_parent_id() );
			if ( ! $product ) {
				return false;
			}
		}
		return 'yes' === $product->get_meta( self::META_EXCLUDE_ORDER );
	}

	/**
	 * Store-wide order rules. Item counts are whole numbers; totals are decimal strings in
	 * the store currency. 0 / '' means no limit.
	 *
	 * @return array{min_items:int,max_items:int,min_total:float,max_total:float}
	 */
	public static function order_rules() {
		return array(
			'min_items' => self::sanitize_qty( get_option( self::OPT_ORDER_MIN_ITEMS, '' ) ),
			'max_items' => self::sanitize_qty( get_option( self::OPT_ORDER_MAX_ITEMS, '' ) ),
			'min_total' => (float) wc_format_decimal( get_option( self::OPT_ORDER_MIN_TOTAL, '' ) ),
			'max_total' => (float) wc_format_decimal( get_option( self::OPT_ORDER_MAX_TOTAL, '' ) ),
		);
	}

	/**
	 * Values stored on one product or variation.
	 *
	 * @param \WC_Product $product Product.
	 * @return array{min:int,max:int,step:int}
	 */
	public static function product_values( $product ) {
		return array(
			'min'  => self::sanitize_qty( $product->get_meta( self::META_MIN ) ),
			'max'  => self::sanitize_qty( $product->get_meta( self::META_MAX ) ),
			'step' => self::sanitize_qty( $product->get_meta( self::META_STEP ) ),
		);
	}

	/**
	 * Values stored on one category.
	 *
	 * @param int $term_id Category id.
	 * @return array{min:int,max:int,step:int}
	 */
	public static function term_values( $term_id ) {
		return array(
			'min'  => self::sanitize_qty( get_term_meta( $term_id, self::TERM_MIN, true ) ),
			'max'  => self::sanitize_qty( get_term_meta( $term_id, self::TERM_MAX, true ) ),
			'step' => self::sanitize_qty( get_term_meta( $term_id, self::TERM_STEP, true ) ),
		);
	}

	/**
	 * Combines the rules of several categories, strictest value per field.
	 *
	 * @param int[] $term_ids Category ids.
	 * @return array{min:int,max:int,step:int}
	 */
	public static function category_values( $term_ids ) {
		$out = array(
			'min'  => 0,
			'max'  => 0,
			'step' => 0,
		);

		foreach ( array_map( 'intval', (array) $term_ids ) as $term_id ) {
			$values      = self::term_values( $term_id );
			$out['min']  = max( $out['min'], $values['min'] );
			$out['step'] = max( $out['step'], $values['step'] );
			if ( $values['max'] > 0 ) {
				$out['max'] = 0 === $out['max'] ? $values['max'] : min( $out['max'], $values['max'] );
			}
		}

		return $out;
	}

	/**
	 * Store-wide defaults applied to every product without its own or a category rule.
	 *
	 * @return array{min:int,max:int,step:int}
	 */
	public static function default_values() {
		return array(
			'min'  => self::sanitize_qty( get_option( self::OPT_DEFAULT_MIN, '' ) ),
			'max'  => self::sanitize_qty( get_option( self::OPT_DEFAULT_MAX, '' ) ),
			'step' => self::sanitize_qty( get_option( self::OPT_DEFAULT_STEP, '' ) ),
		);
	}
}
