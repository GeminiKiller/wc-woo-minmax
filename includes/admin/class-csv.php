<?php
/**
 * Rule columns in WooCommerce's product CSV export and import.
 *
 * @package WCMMQ
 */

namespace WCMMQ\Admin;

use WCMMQ\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Adds rule columns to Products → Export and reads them in Products → Import.
 *
 * Empty quantity cells mean "no own value" (inherit), matching what export writes, so an
 * exported file can be edited and imported back. Columns that are not mapped on import
 * leave products unchanged.
 */
final class Csv {

	/**
	 * Column id => meta key.
	 *
	 * @return array<string,string>
	 */
	private static function columns() {
		return array(
			'wcmmq_min'           => Rules::META_MIN,
			'wcmmq_max'           => Rules::META_MAX,
			'wcmmq_step'          => Rules::META_STEP,
			'wcmmq_combine'       => Rules::META_COMBINE,
			'wcmmq_exclude_order' => Rules::META_EXCLUDE_ORDER,
		);
	}

	/**
	 * Column id => CSV header label.
	 *
	 * @return array<string,string>
	 */
	private static function labels() {
		return array(
			'wcmmq_min'           => __( 'Minimum quantity', 'wc-minmax-qty' ),
			'wcmmq_max'           => __( 'Maximum quantity', 'wc-minmax-qty' ),
			'wcmmq_step'          => __( 'Sell in multiples of', 'wc-minmax-qty' ),
			'wcmmq_combine'       => __( 'Combine variations', 'wc-minmax-qty' ),
			'wcmmq_exclude_order' => __( 'Exclude from order rules', 'wc-minmax-qty' ),
		);
	}

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_product_export_column_names', array( __CLASS__, 'export_columns' ) );
		add_filter( 'woocommerce_product_export_product_default_columns', array( __CLASS__, 'export_columns' ) );
		foreach ( array_keys( self::columns() ) as $column ) {
			add_filter( "woocommerce_product_export_product_column_{$column}", array( __CLASS__, 'export_value' ), 10, 3 );
		}

		add_filter( 'woocommerce_csv_product_import_mapping_options', array( __CLASS__, 'import_options' ) );
		add_filter( 'woocommerce_csv_product_import_mapping_default_columns', array( __CLASS__, 'import_default_columns' ) );
		add_filter( 'woocommerce_product_import_pre_insert_product_object', array( __CLASS__, 'import_values' ), 10, 2 );
	}

	/**
	 * Adds the columns to the export.
	 *
	 * @param array $columns Column id => label.
	 * @return array
	 */
	public static function export_columns( $columns ) {
		return array_merge( $columns, self::labels() );
	}

	/**
	 * Value of one column for one product.
	 *
	 * @param mixed       $value   Default value.
	 * @param \WC_Product $product Product or variation.
	 * @param string      $column  Column id.
	 * @return string|int
	 */
	public static function export_value( $value, $product, $column ) {
		$map = self::columns();
		if ( ! isset( $map[ $column ] ) ) {
			return $value;
		}
		$raw = $product->get_meta( $map[ $column ] );
		if ( in_array( $column, array( 'wcmmq_combine', 'wcmmq_exclude_order' ), true ) ) {
			return 'yes' === $raw ? 1 : 0;
		}
		$qty = Rules::sanitize_qty( $raw );
		return $qty ? $qty : '';
	}

	/**
	 * Lets the columns be picked in the import mapping step.
	 *
	 * @param array $options Mapping options.
	 * @return array
	 */
	public static function import_options( $options ) {
		$options['wcmmq'] = array(
			'name'    => __( 'Quantity rules', 'wc-minmax-qty' ),
			'options' => self::labels(),
		);
		return $options;
	}

	/**
	 * Maps headers automatically, by label (as exported) or by column id.
	 *
	 * @param array $columns Header => column id.
	 * @return array
	 */
	public static function import_default_columns( $columns ) {
		foreach ( self::labels() as $id => $label ) {
			$columns[ $label ]               = $id;
			$columns[ strtolower( $label ) ] = $id;
			$columns[ $id ]                  = $id;
		}
		return $columns;
	}

	/**
	 * Applies imported values before the product is saved.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param array       $data    Parsed row, keyed by column id.
	 * @return \WC_Product
	 */
	public static function import_values( $product, $data ) {
		$map = self::columns();

		$qty_fields = array(
			'min'  => 'wcmmq_min',
			'max'  => 'wcmmq_max',
			'step' => 'wcmmq_step',
		);
		if ( array_intersect( $qty_fields, array_keys( $data ) ) ) {
			$values = Rules::product_values( $product );
			foreach ( $qty_fields as $field => $column ) {
				if ( array_key_exists( $column, $data ) ) {
					$values[ $field ] = Rules::sanitize_qty( $data[ $column ] );
				}
			}
			list( $values ) = Rules::normalize( $values['min'], $values['max'], $values['step'] );
			foreach ( $qty_fields as $field => $column ) {
				if ( $values[ $field ] > 0 ) {
					$product->update_meta_data( $map[ $column ], $values[ $field ] );
				} else {
					$product->delete_meta_data( $map[ $column ] );
				}
			}
		}

		foreach ( array( 'wcmmq_combine', 'wcmmq_exclude_order' ) as $column ) {
			if ( ! array_key_exists( $column, $data ) ) {
				continue;
			}
			if ( wc_string_to_bool( $data[ $column ] ) ) {
				$product->update_meta_data( $map[ $column ], 'yes' );
			} else {
				$product->delete_meta_data( $map[ $column ] );
			}
		}

		Rules::flush_cache();
		return $product;
	}
}
