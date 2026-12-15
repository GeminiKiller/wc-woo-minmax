<?php
/**
 * Removes all plugin data when the plugin is deleted from the Plugins screen.
 *
 * @package WCMMQ
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$wcmmq_options = array(
	'wcmmq_default_min',
	'wcmmq_default_max',
	'wcmmq_default_step',
	'wcmmq_order_min_items',
	'wcmmq_order_max_items',
	'wcmmq_order_min_total',
	'wcmmq_order_max_total',
	'wcmmq_show_loop_notice',
	'wcmmq_low_stock_mode',
	'wcmmq_store_api_below_min',
);
foreach ( $wcmmq_options as $wcmmq_option ) {
	delete_option( $wcmmq_option );
}

// Product and variation meta. Products are stored as posts, also with HPOS (which only moves orders).
$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ('_wcmmq_min','_wcmmq_max','_wcmmq_step','_wcmmq_exclude_order_rules','_wcmmq_combine_variations')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

// Category meta.
$wpdb->query( "DELETE FROM {$wpdb->termmeta} WHERE meta_key IN ('wcmmq_min','wcmmq_max','wcmmq_step')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

wp_cache_flush();
