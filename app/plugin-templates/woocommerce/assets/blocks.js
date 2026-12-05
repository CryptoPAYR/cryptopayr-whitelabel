/* {{BRAND}} — WooCommerce block checkout payment method. */
( function () {
	var s = ( window.wc && window.wc.wcSettings ) ? window.wc.wcSettings.getSetting( '{{ID}}_data', {} ) : {};
	var el = window.wp.element.createElement;
	var label = window.wp.htmlEntities ? window.wp.htmlEntities.decodeEntities( s.title || 'Cryptocurrency' ) : ( s.title || 'Cryptocurrency' );
	var Content = function () { return el( 'div', null, s.description || '' ); };
	if ( window.wc && window.wc.wcBlocksRegistry ) {
		window.wc.wcBlocksRegistry.registerPaymentMethod( {
			name: '{{ID}}', label: label, ariaLabel: label,
			content: el( Content, null ), edit: el( Content, null ),
			canMakePayment: function () { return true; },
			supports: { features: s.supports || [ 'products' ] }
		} );
	}
} )();
