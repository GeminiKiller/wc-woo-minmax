/**
 * Variable products: WooCommerce sets the quantity box min/max per variation itself.
 * This adds the "multiples of" step and the rule text, which WooCommerce does not.
 */
( function ( $ ) {
	'use strict';

	$( function () {
		$( document.body ).on( 'found_variation', 'form.variations_form', function ( event, variation ) {
			var $form = $( this );
			var $qty = $form.find( 'input.qty' );
			var step = parseInt( variation.wcmmq_step, 10 ) || 1;

			if ( $qty.length && 'yes' !== variation.is_sold_individually ) {
				var min = parseFloat( $qty.attr( 'min' ) ) || 0;
				var max = parseFloat( $qty.attr( 'max' ) ) || 0;
				var val = parseFloat( $qty.val() ) || min || step;

				if ( step > 1 && val % step !== 0 ) {
					val = Math.ceil( val / step ) * step;
				}
				if ( val < min ) {
					val = min;
				}
				if ( max > 0 && val > max ) {
					val = Math.floor( max / step ) * step || max;
				}

				$qty.attr( 'step', step ).val( val ).trigger( 'change' );
			}

			$form.find( '.wcmmq-notice' ).html( variation.wcmmq_notice || '' );
		} );

		$( document.body ).on( 'reset_data', 'form.variations_form', function () {
			var $form = $( this );
			if ( ! $form.find( '.wcmmq-notice' ).data( 'combined' ) ) {
				$form.find( '.wcmmq-notice' ).html( '' );
			}
		} );
	} );
}( jQuery ) );
