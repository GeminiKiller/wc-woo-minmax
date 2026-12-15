<?php
/**
 * Quantity rule value object.
 *
 * @package WCMMQ
 */

namespace WCMMQ;

defined( 'ABSPATH' ) || exit;

/**
 * The effective quantity rule for one product or variation.
 *
 * A value of 0 means "no limit" for that field.
 */
final class Rule {

	/**
	 * Minimum quantity (0 = none).
	 *
	 * @var int
	 */
	public $min = 0;

	/**
	 * Maximum quantity (0 = none).
	 *
	 * @var int
	 */
	public $max = 0;

	/**
	 * Quantity must be a multiple of this (0 = none).
	 *
	 * @var int
	 */
	public $step = 0;

	/**
	 * Where each field came from: 'variation', 'product', 'category', 'default' or ''.
	 *
	 * @var array{min:string,max:string,step:string}
	 */
	public $source = array(
		'min'  => '',
		'max'  => '',
		'step' => '',
	);

	/**
	 * Whether any limit is set.
	 *
	 * @return bool
	 */
	public function has_limits() {
		return $this->min > 0 || $this->max > 0 || $this->step > 0;
	}

	/**
	 * Array form, handy for debugging and (later) the REST API.
	 *
	 * @return array
	 */
	public function to_array() {
		return array(
			'min'    => $this->min,
			'max'    => $this->max,
			'step'   => $this->step,
			'source' => $this->source,
		);
	}
}
