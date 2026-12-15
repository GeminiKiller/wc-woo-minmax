<?php
/**
 * Smoke test for rule resolution. Run with WordPress + WooCommerce + this plugin active:
 *   WP_LOAD=/path/to/wp-load.php php tests/smoke-rules.php
 *
 * Creates its own test data and deletes it afterwards.
 *
 * @package WCMMQ
 */

// phpcs:ignoreFile
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require getenv( 'WP_LOAD' );

use WCMMQ\Rules;

$fails = 0;
function check( $label, $actual, $expected ) {
	global $fails;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fails++; }
	printf( "%s %s\n", $ok ? 'PASS' : 'FAIL', $label . ( $ok ? '' : ' — got ' . wp_json_encode( $actual ) . ', expected ' . wp_json_encode( $expected ) ) );
}
function r( $p ) { Rules::flush_cache(); $x = Rules::for_product( $p ); return array( $x->min, $x->max, $x->step ); }

$created = array( 'posts' => array(), 'terms' => array() );
$opts    = array( Rules::OPT_DEFAULT_MIN, Rules::OPT_DEFAULT_MAX, Rules::OPT_DEFAULT_STEP );
$saved   = array_map( 'get_option', $opts );

try {
	// normalize()
	check( 'normalize: min rounded up to step', Rules::normalize( 5, 0, 6 )[0], array( 'min' => 6, 'max' => 0, 'step' => 6 ) );
	check( 'normalize: max rounded down to step', Rules::normalize( 0, 20, 6 )[0], array( 'min' => 0, 'max' => 18, 'step' => 6 ) );
	check( 'normalize: max < min removed', Rules::normalize( 10, 4, 0 )[0], array( 'min' => 10, 'max' => 0, 'step' => 0 ) );
	check( 'normalize: max smaller than step removed', Rules::normalize( 0, 4, 6 )[0], array( 'min' => 0, 'max' => 0, 'step' => 6 ) );
	check( 'sanitize: junk -> 0', array( Rules::sanitize_qty( 'abc' ), Rules::sanitize_qty( '-3' ), Rules::sanitize_qty( ' 7 ' ), Rules::sanitize_qty( '2.9' ) ), array( 0, 0, 7, 2 ) );

	// Data.
	$cat_a = wp_insert_term( 'WCMMQ test A ' . wp_rand(), 'product_cat' )['term_id'];
	$cat_b = wp_insert_term( 'WCMMQ test B ' . wp_rand(), 'product_cat' )['term_id'];
	$created['terms'] = array( $cat_a, $cat_b );
	update_term_meta( $cat_a, Rules::TERM_MIN, 2 );
	update_term_meta( $cat_a, Rules::TERM_MAX, 50 );
	update_term_meta( $cat_a, Rules::TERM_STEP, 2 );
	update_term_meta( $cat_b, Rules::TERM_MIN, 4 );
	update_term_meta( $cat_b, Rules::TERM_MAX, 40 );

	update_option( Rules::OPT_DEFAULT_MIN, '' );
	update_option( Rules::OPT_DEFAULT_MAX, 99 );
	update_option( Rules::OPT_DEFAULT_STEP, '' );

	$plain = new WC_Product_Simple();
	$plain->set_name( 'WCMMQ plain' );
	$plain->save();
	$created['posts'][] = $plain->get_id();
	check( 'no rules → store default only', r( $plain ), array( 0, 99, 0 ) );

	$simple = new WC_Product_Simple();
	$simple->set_name( 'WCMMQ simple' );
	$simple->set_category_ids( array( $cat_a ) );
	$simple->save();
	$created['posts'][] = $simple->get_id();
	check( 'category rule beats default', r( $simple ), array( 2, 50, 2 ) );

	$simple->set_category_ids( array( $cat_a, $cat_b ) );
	$simple->save();
	check( 'two categories → strictest (min 4, max 40, step 2)', r( $simple ), array( 4, 40, 2 ) );

	$simple->update_meta_data( Rules::META_MAX, 10 );
	$simple->save();
	check( 'product max overrides category, other fields inherited', r( wc_get_product( $simple->get_id() ) ), array( 4, 10, 2 ) );
	check( 'source labels', Rules::for_product( $simple->get_id() )->source, array( 'min' => 'category', 'max' => 'product', 'step' => 'category' ) );

	// Variable product.
	$var = new WC_Product_Variable();
	$var->set_name( 'WCMMQ variable' );
	$var->set_category_ids( array( $cat_a ) );
	$var->update_meta_data( Rules::META_MIN, 6 );
	$var->save();
	$created['posts'][] = $var->get_id();

	$v1 = new WC_Product_Variation();
	$v1->set_parent_id( $var->get_id() );
	$v1->update_meta_data( Rules::META_MAX, 12 );
	$v1->save();
	$v2 = new WC_Product_Variation();
	$v2->set_parent_id( $var->get_id() );
	$v2->save();
	$created['posts'][] = $v1->get_id();
	$created['posts'][] = $v2->get_id();

	check( 'variation max → parent min → category step', r( $v1->get_id() ), array( 6, 12, 2 ) );
	check( 'variation without rules inherits parent + category', r( $v2->get_id() ), array( 6, 50, 2 ) );

	$var->update_meta_data( Rules::META_COMBINE, 'yes' );
	$var->save();
	check( 'combine variations ignores variation rule', r( $v1->get_id() ), array( 6, 50, 2 ) );
	check( 'combines_variations() from variation', Rules::combines_variations( wc_get_product( $v1->get_id() ) ), true );

	add_filter( 'wcmmq_product_rule', $f = function ( $rule ) { $rule->min = 1; return $rule; } );
	check( 'wcmmq_product_rule filter applies', r( $plain ), array( 1, 99, 0 ) );
	remove_filter( 'wcmmq_product_rule', $f );

	$o = Rules::order_rules();
	check( 'order rules shape', array_keys( $o ), array( 'min_items', 'max_items', 'min_total', 'max_total' ) );
} finally {
	foreach ( array_reverse( $created['posts'] ) as $id ) { wp_delete_post( $id, true ); }
	foreach ( $created['terms'] as $id ) { wp_delete_term( $id, 'product_cat' ); }
	foreach ( $opts as $i => $o ) { update_option( $o, $saved[ $i ] ); }
}

echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
exit( $fails ? 1 : 0 );
