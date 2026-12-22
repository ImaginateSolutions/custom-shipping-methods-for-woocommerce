( function ( $ ) {
	'use strict';

	$( function () {
		var $items = $( '#alg-csm-simulator-items tbody' );
		var index = $items.children().length;
		var template = document.getElementById( 'alg-csm-product-template' );

		$( '#alg-csm-add-product' ).on( 'click', function () {
			$items.append( template.innerHTML.replace( /__INDEX__/g, index++ ) );
			$( document.body ).trigger( 'wc-enhanced-select-init' );
		} );

		$items.on( 'click', '.alg-csm-remove-product', function () {
			var $row = $( this ).closest( 'tr' );
			var $product = $row.find( '.wc-product-search' );
			if ( $product.hasClass( 'select2-hidden-accessible' ) ) {
				$product.selectWoo( 'destroy' );
			}
			$row.remove();
		} );

		$( '#alg-csm-country' ).on( 'change', function () {
			var states = algCsmSimulator.states[ this.value ];
			var $field;
			if ( states && Object.keys( states ).length ) {
				$field = $( '<select></select>' ).append( new Option( algCsmSimulator.chooseState, '' ) );
				$.each( states, function ( code, name ) {
					$field.append( new Option( name, code ) );
				} );
			} else {
				$field = $( '<input type="text">' );
			}
			$field.attr( { id: 'alg-csm-state', name: 'state', class: 'regular-text' } );
			$( '#alg-csm-state-field' ).empty().append( $field );
		} );
	} );
} )( jQuery );
