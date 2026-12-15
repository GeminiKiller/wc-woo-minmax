/**
 * Products list Quick Edit: fills the quantity rule fields with the product's own values.
 */
( function ( $ ) {
	'use strict';

	if ( typeof inlineEditPost === 'undefined' ) {
		return;
	}

	var originalEdit = inlineEditPost.edit;

	inlineEditPost.edit = function ( id ) {
		originalEdit.apply( this, arguments );

		var postId = typeof id === 'object' ? parseInt( this.getId( id ), 10 ) : parseInt( id, 10 );
		var $data = $( '#wcmmq_inline_' + postId );
		var $row = $( '#edit-' + postId );

		if ( ! postId || ! $data.length || ! $row.length ) {
			return;
		}

		$.each( [ 'min', 'max', 'step' ], function ( i, field ) {
			$row.find( 'input.wcmmq_' + field ).val( $data.attr( 'data-' + field ) || '' );
		} );
	};
}( jQuery ) );
