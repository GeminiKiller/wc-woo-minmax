<?php
/**
 * Rule fields on Products → Categories.
 *
 * @package WCMMQ
 */

namespace WCMMQ\Admin;

use WCMMQ\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Adds min / max / step fields to the product category add and edit forms.
 */
final class Category_Fields {

	const NONCE = 'wcmmq_category_rules';

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'product_cat_add_form_fields', array( __CLASS__, 'render_add_fields' ), 20 );
		add_action( 'product_cat_edit_form_fields', array( __CLASS__, 'render_edit_fields' ), 20 );
		add_action( 'created_product_cat', array( __CLASS__, 'save' ) );
		add_action( 'edited_product_cat', array( __CLASS__, 'save' ) );
		add_action( 'admin_notices', array( __CLASS__, 'show_notices' ) );

		add_filter( 'manage_edit-product_cat_columns', array( __CLASS__, 'add_column' ) );
		add_filter( 'manage_product_cat_custom_column', array( __CLASS__, 'render_column' ), 10, 3 );
	}

	/**
	 * Labels for each field.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	private static function fields() {
		return array(
			'min'  => array(
				__( 'Minimum quantity', 'wc-minmax-qty' ),
				__( 'Smallest quantity of each product in this category a customer can buy.', 'wc-minmax-qty' ),
			),
			'max'  => array(
				__( 'Maximum quantity', 'wc-minmax-qty' ),
				__( 'Largest quantity of each product in this category a customer can buy.', 'wc-minmax-qty' ),
			),
			'step' => array(
				__( 'Sell in multiples of', 'wc-minmax-qty' ),
				__( 'Products in this category can only be bought in multiples of this number.', 'wc-minmax-qty' ),
			),
		);
	}

	/**
	 * Fields on the "Add new category" form.
	 */
	public static function render_add_fields() {
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		foreach ( self::fields() as $field => $labels ) {
			printf(
				'<div class="form-field term-wcmmq-%1$s-wrap"><label for="wcmmq_%1$s">%2$s</label><input type="number" min="0" step="1" name="wcmmq_%1$s" id="wcmmq_%1$s" value="" /><p class="description">%3$s</p></div>',
				esc_attr( $field ),
				esc_html( $labels[0] ),
				esc_html( $labels[1] . ' ' . __( 'Leave empty for no category rule.', 'wc-minmax-qty' ) )
			);
		}
	}

	/**
	 * Fields on the "Edit category" form.
	 *
	 * @param \WP_Term $term Category.
	 */
	public static function render_edit_fields( $term ) {
		$values = Rules::term_values( $term->term_id );

		echo '<tr class="form-field"><th colspan="2"><h2>' . esc_html__( 'Quantity rules', 'wc-minmax-qty' ) . '</h2>';
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		echo '</th></tr>';

		foreach ( self::fields() as $field => $labels ) {
			printf(
				'<tr class="form-field term-wcmmq-%1$s-wrap"><th scope="row"><label for="wcmmq_%1$s">%2$s</label></th><td><input type="number" min="0" step="1" name="wcmmq_%1$s" id="wcmmq_%1$s" value="%3$s" /><p class="description">%4$s</p></td></tr>',
				esc_attr( $field ),
				esc_html( $labels[0] ),
				esc_attr( $values[ $field ] ? $values[ $field ] : '' ),
				esc_html( $labels[1] . ' ' . __( 'Leave empty for no category rule. Product and variation rules override this.', 'wc-minmax-qty' ) )
			);
		}
	}

	/**
	 * Saves the fields.
	 *
	 * @param int $term_id Category id.
	 */
	public static function save( $term_id ) {
		$nonce_key = self::NONCE . '_nonce';
		if ( ! isset( $_POST[ $nonce_key ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ $nonce_key ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}

		$raw = array();
		foreach ( Rules::FIELDS as $field ) {
			$raw[ $field ] = Rules::sanitize_qty( isset( $_POST[ "wcmmq_{$field}" ] ) ? wp_unslash( $_POST[ "wcmmq_{$field}" ] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_qty() casts to int.
		}

		list( $values, $messages ) = Rules::normalize( $raw['min'], $raw['max'], $raw['step'] );

		$keys = array(
			'min'  => Rules::TERM_MIN,
			'max'  => Rules::TERM_MAX,
			'step' => Rules::TERM_STEP,
		);
		foreach ( $keys as $field => $key ) {
			if ( $values[ $field ] > 0 ) {
				update_term_meta( $term_id, $key, $values[ $field ] );
			} else {
				delete_term_meta( $term_id, $key );
			}
		}

		if ( $messages ) {
			set_transient( self::notice_key(), $messages, MINUTE_IN_SECONDS );
		}

		Rules::flush_cache();
	}

	/**
	 * Transient key for notices of the current user.
	 *
	 * @return string
	 */
	private static function notice_key() {
		return 'wcmmq_cat_notices_' . get_current_user_id();
	}

	/**
	 * Shows any adjustments made when the category was last saved.
	 */
	public static function show_notices() {
		$messages = get_transient( self::notice_key() );
		if ( ! $messages ) {
			return;
		}
		delete_transient( self::notice_key() );
		echo '<div class="notice notice-warning is-dismissible"><p><strong>' . esc_html__( 'Quantity rules adjusted:', 'wc-minmax-qty' ) . '</strong></p><ul>';
		foreach ( (array) $messages as $message ) {
			echo '<li>' . esc_html( $message ) . '</li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Adds a "Quantity rules" column to the category list.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function add_column( $columns ) {
		$columns['wcmmq'] = __( 'Quantity rules', 'wc-minmax-qty' );
		return $columns;
	}

	/**
	 * Column content, e.g. "Min 6 · Max 60 · ×6".
	 *
	 * @param string $content Existing content.
	 * @param string $column  Column id.
	 * @param int    $term_id Category id.
	 * @return string
	 */
	public static function render_column( $content, $column, $term_id ) {
		if ( 'wcmmq' !== $column ) {
			return $content;
		}
		$values = Rules::term_values( $term_id );
		$parts  = array();
		if ( $values['min'] ) {
			/* translators: %d: quantity */
			$parts[] = sprintf( __( 'Min %d', 'wc-minmax-qty' ), $values['min'] );
		}
		if ( $values['max'] ) {
			/* translators: %d: quantity */
			$parts[] = sprintf( __( 'Max %d', 'wc-minmax-qty' ), $values['max'] );
		}
		if ( $values['step'] ) {
			/* translators: %d: quantity */
			$parts[] = sprintf( __( 'Multiples of %d', 'wc-minmax-qty' ), $values['step'] );
		}
		return $parts ? esc_html( implode( ' · ', $parts ) ) : '&ndash;';
	}
}
