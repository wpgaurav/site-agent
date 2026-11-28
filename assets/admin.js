/* Site Agent admin screens: Copy buttons for read-only values. */
( function () {
	'use strict';
	var copied = ( window.SiteAgentAdmin && window.SiteAgentAdmin.copied ) || 'Copied';
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-sa-copy]' );
		if ( ! button ) {
			return;
		}
		var field = document.getElementById( button.getAttribute( 'data-sa-copy' ) );
		if ( ! field ) {
			return;
		}
		var label = button.querySelector( 'span:last-child' );
		var done = function () {
			if ( ! label ) {
				return;
			}
			var original = label.textContent;
			label.textContent = copied;
			window.setTimeout( function () {
				label.textContent = original;
			}, 1500 );
		};
		var value = 'value' in field ? field.value : field.textContent;
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( value ).then( done );
			return;
		}
		if ( field.select ) {
			field.select();
		} else {
			var range = document.createRange();
			range.selectNodeContents( field );
			window.getSelection().removeAllRanges();
			window.getSelection().addRange( range );
		}
		document.execCommand( 'copy' );
		done();
	} );
}() );
