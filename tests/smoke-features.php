<?php
/**
 * Smoke test for stock-below-minimum handling and CSV export/import.
 *   WP_LOAD=/path/to/wp-load.php php tests/smoke-features.php
 *
 * Creates its own products and deletes them afterwards.
 *
 * @package WCMMQ
 */

// phpcs:ignoreFile
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require getenv( 'WP_LOAD' );
require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once WC_ABSPATH . 'includes/export/class-wc-product-csv-exporter.php';
require_once WC_ABSPATH . 'includes/import/class-wc-product-csv-importer.php';
require_once WCMMQ_PATH . 'includes/admin/class-csv.php';
require_once WCMMQ_PATH . 'includes/admin/class-product-list.php';
\WCMMQ\Admin\Csv::init();

use WCMMQ\Rules;
use WCMMQ\Stock_Guard;
use WCMMQ\Cart_Validator;

$fails = 0;
function check( $label, $actual, $expected ) {
	global $fails;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fails++; }
	printf( "%s %s\n", $ok ? 'PASS' : 'FAIL', $label . ( $ok ? '' : ' — got ' . wp_json_encode( $actual ) . ', expected ' . wp_json_encode( $expected ) ) );
}
function fresh( $id ) { Rules::flush_cache(); return wc_get_product( $id ); }

$created = array();
$saved   = get_option( Rules::OPT_LOW_STOCK );

try {
	// --- Stock below minimum -------------------------------------------------
	$p = new WC_Product_Simple();
	$p->set_name( 'WCMMQ stock' );
	$p->set_regular_price( 1 );
	$p->set_manage_stock( true );
	$p->set_stock_quantity( 40 );
	$p->update_meta_data( Rules::META_MIN, 100 );
	$p->save();
	$created[] = $p->get_id();

	update_option( Rules::OPT_LOW_STOCK, 'unavailable' );
	$p = fresh( $p->get_id() );
	check( 'unavailable: is_short', Stock_Guard::is_short( $p ), true );
	check( 'unavailable: not purchasable', $p->is_purchasable(), false );
	check( 'unavailable: stock text explains', $p->get_availability()['availability'], 'Only 40 left, not enough for the minimum order of 100.' );
	check( 'unavailable: shown as out-of-stock', $p->get_availability()['class'], 'out-of-stock' );

	update_option( Rules::OPT_LOW_STOCK, 'allow_remaining' );
	$p = fresh( $p->get_id() );
	check( 'remaining: purchasable', $p->is_purchasable(), true );
	check( 'remaining: min purchase = 40', (int) $p->get_min_purchase_quantity(), 40 );
	check( 'remaining: max purchase = 40', (int) $p->get_max_purchase_quantity(), 40 );
	check( 'remaining: 40 is fine', Cart_Validator::violations( $p, 40 ), array() );
	check( 'remaining: 39 refused', count( Cart_Validator::violations( $p, 39 ) ), 1 );

	$p->set_backorders( 'yes' );
	$p->save();
	$p = fresh( $p->get_id() );
	check( 'backorders allowed: not short, min stays 100', array( Stock_Guard::is_short( $p ), (int) $p->get_min_purchase_quantity() ), array( false, 100 ) );

	$p->set_backorders( 'no' );
	$p->set_stock_quantity( 150 );
	$p->save();
	$p = fresh( $p->get_id() );
	check( 'enough stock: not short', Stock_Guard::is_short( $p ), false );

	$p->set_stock_quantity( 0 );
	$p->save();
	$p = fresh( $p->get_id() );
	check( 'zero stock: left to WooCommerce (out of stock)', array( Stock_Guard::is_short( $p ), $p->is_in_stock() ), array( false, false ) );

	// --- CSV export -----------------------------------------------------------
	$q = new WC_Product_Simple();
	$q->set_name( 'WCMMQ csv' );
	$q->set_regular_price( 1 );
	$q->update_meta_data( Rules::META_MIN, 12 );
	$q->update_meta_data( Rules::META_STEP, 6 );
	$q->update_meta_data( Rules::META_EXCLUDE_ORDER, 'yes' );
	$q->save();
	$created[] = $q->get_id();

	$exporter = new class() extends WC_Product_CSV_Exporter {
		public function csv() { $this->prepare_data_to_export(); return $this->export_column_headers() . $this->get_csv_data(); }
	};
	$csv  = $exporter->csv();
	$rows = array_map( 'str_getcsv', array_filter( explode( "\n", trim( $csv ) ) ) );
	$head = array_map( function ( $h ) { return trim( $h, "\xEF\xBB\xBF" ); }, array_shift( $rows ) );
	$row  = null;
	foreach ( $rows as $r ) { if ( count( $r ) === count( $head ) ) { $r = array_combine( $head, $r ); if ( 'WCMMQ csv' === $r['Name'] ) { $row = $r; } } }
	check( 'export: headers present', array_values( array_intersect( array( 'Minimum quantity', 'Maximum quantity', 'Sell in multiples of', 'Combine variations', 'Exclude from order rules' ), $head ) ), array( 'Minimum quantity', 'Maximum quantity', 'Sell in multiples of', 'Combine variations', 'Exclude from order rules' ) );
	check( 'export: values', $row ? array( $row['Minimum quantity'], $row['Maximum quantity'], $row['Sell in multiples of'], $row['Combine variations'], $row['Exclude from order rules'] ) : null, array( '12', '', '6', '0', '1' ) );

	// --- CSV import (update existing) ----------------------------------------
	$file = get_temp_dir() . 'wcmmq-' . wp_rand() . '.csv';
	file_put_contents( $file, "ID,Name,Minimum quantity,Maximum quantity,Sell in multiples of,Exclude from order rules\n" . $q->get_id() . ",WCMMQ csv,10,47,5,0\n" );
	$importer = new WC_Product_CSV_Importer( $file, array(
		'parse'           => true,
		'update_existing' => true,
		'mapping'         => array(
			'ID'                       => 'id',
			'Name'                     => 'name',
			'Minimum quantity'         => 'wcmmq_min',
			'Maximum quantity'         => 'wcmmq_max',
			'Sell in multiples of'     => 'wcmmq_step',
			'Exclude from order rules' => 'wcmmq_exclude_order',
		),
	) );
	$result = $importer->import();
	@unlink( $file );
	check( 'import: one product updated', count( $result['updated'] ), 1 );
	$q = fresh( $q->get_id() );
	check( 'import: values saved and normalised (max 47 → 45)', Rules::product_values( $q ), array( 'min' => 10, 'max' => 45, 'step' => 5 ) );
	check( 'import: exclude flag cleared', $q->get_meta( Rules::META_EXCLUDE_ORDER ), '' );

	$file = get_temp_dir() . 'wcmmq-' . wp_rand() . '.csv';
	file_put_contents( $file, "ID,Name,Minimum quantity\n" . $q->get_id() . ",WCMMQ csv,\n" );
	$importer = new WC_Product_CSV_Importer( $file, array( 'parse' => true, 'update_existing' => true, 'mapping' => array( 'ID' => 'id', 'Name' => 'name', 'Minimum quantity' => 'wcmmq_min' ) ) );
	$importer->import();
	@unlink( $file );
	$q = fresh( $q->get_id() );
	check( 'import: empty cell clears only that field', Rules::product_values( $q ), array( 'min' => 0, 'max' => 45, 'step' => 5 ) );
} finally {
	foreach ( $created as $id ) { wp_delete_post( $id, true ); }
	update_option( Rules::OPT_LOW_STOCK, $saved );
}

echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
exit( $fails ? 1 : 0 );
