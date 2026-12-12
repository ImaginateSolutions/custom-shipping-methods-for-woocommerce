( function ( $ ) {
	'use strict';

	function formatItem( item ) {
		if ( ! item.id ) {
			return item.text;
		}

		return algWCShippingAvailability.itemLabel.replace( /%[12]\$s/g, function ( token ) {
			return token === '%1$s' ? item.text : item.id;
		} );
	}

	function FieldDropdown() {}

	FieldDropdown.prototype.position = function ( decorated, $dropdown, $container ) {
		// Keep results in the same layout flow as the field, including inside the modal scroll area.
		$dropdown.addClass( 'select2-dropdown--below' ).css( 'position', 'static' ).hide().appendTo( $container );
		$container.addClass( 'select2-container--below' );
	};

	FieldDropdown.prototype.bind = function ( decorated, container, $container ) {
		decorated.call( this, container, $container );

		var $dropdown = this.$dropdown;
		container.on( 'open', function () {
			$dropdown.show();
		} );
		container.on( 'close', function () {
			$dropdown.hide();
		} );
	};

	function initAvailabilitySearch() {
		if ( ! $.fn.selectWoo || ! $.fn.selectWoo.amd ) {
			return;
		}

		var amd = $.fn.selectWoo.amd;
		var dropdownAdapter = amd.require( 'select2/utils' ).Decorate( amd.require( 'select2/dropdown' ), FieldDropdown );

		$( 'input[type="text"][data-alg-availability-source]' ).each( function () {
			var $input = $( this );
			var $select = $( '<select multiple></select>' ).insertAfter( $input );
			var source = $input.data( 'alg-availability-source' );

			$.each( $input.data( 'alg-availability-choices' ), function ( index, choice ) {
				$select.append( new Option( choice.text, choice.id, true, true ) );
			} );

			// Keep the original named input and its value for WooCommerce's form serializer.
			$select.attr( 'id', $input.attr( 'id' ) );
			$input.removeAttr( 'id' ).attr( 'type', 'hidden' );

			$select.selectWoo( {
				width: '100%',
				dropdownAdapter: dropdownAdapter,
				templateResult: formatItem,
				templateSelection: formatItem,
				placeholder: algWCShippingAvailability.placeholder,
				minimumInputLength: 1,
				ajax: {
					url: window.ajaxurl,
					dataType: 'json',
					delay: 250,
					data: function ( params ) {
						return {
							action: 'alg_wc_shipping_availability_search',
							security: algWCShippingAvailability.nonce,
							source: source,
							term: params.term
						};
					}
				}
			} );

			$select.on( 'change', function () {
				$input.val( ( $select.val() || [] ).join( ',' ) ).trigger( 'change' );
			} );
		} );
	}

	$( function () {
		$( document.body ).on( 'wc_backbone_modal_loaded', function ( event, target ) {
			if ( 'wc-modal-shipping-method-settings' === target ) {
				initAvailabilitySearch();
			}
		} );
		initAvailabilitySearch();
	} );
} )( jQuery );
