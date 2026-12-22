/*! Cartwing: cart button block | GPLv2+ */
( function ( wp ) {
	'use strict';
	if ( ! wp || ! wp.blocks || ! wp.element ) {
		return;
	}
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor || {};
	var c = wp.components || {};
	var paths = {
		bag: [ 'M5.6 8.25h12.8l-.86 10.9a1.75 1.75 0 0 1-1.75 1.6H8.2a1.75 1.75 0 0 1-1.74-1.6L5.6 8.25Z', 'M9 10.5V7a3 3 0 0 1 6 0v3.5' ],
		cart: [ 'M2.75 3.75h1.9c.36 0 .67.25.74.6l2.06 10.1c.1.47.5.8.98.8h8.3c.46 0 .86-.3.97-.76l1.55-6.24H5.6', 'M8 19.5a1.25 1.25 0 1 0 2.5 0 1.25 1.25 0 1 0-2.5 0M15.5 19.5a1.25 1.25 0 1 0 2.5 0 1.25 1.25 0 1 0-2.5 0' ],
		basket: [ 'M3.75 9.75h16.5l-1.5 8.85a1.75 1.75 0 0 1-1.73 1.4H6.98a1.75 1.75 0 0 1-1.73-1.4L3.75 9.75Z', 'm8.25 9.75 3.75-5.5 3.75 5.5M9.75 13.5v3M14.25 13.5v3' ]
	};
	function icon( name ) {
		return el( 'svg', { viewBox: '0 0 24 24', width: 24, height: 24, fill: 'none', stroke: 'currentColor', strokeWidth: 1.5, strokeLinecap: 'round', strokeLinejoin: 'round', 'aria-hidden': true },
			( paths[ name ] || paths.bag ).map( function ( d, i ) { return el( 'path', { d: d, key: i } ); } ) );
	}
	wp.blocks.registerBlockType( 'gt-side-cart/cart-button', {
		edit: function ( props ) {
			var a = props.attributes;
			var blockProps = be.useBlockProps ? be.useBlockProps() : {};
			return el( wp.element.Fragment, null,
				be.InspectorControls && c.PanelBody ? el( be.InspectorControls, null,
					el( c.PanelBody, { title: __( 'Cart button', 'cartwing' ) },
						el( c.SelectControl, {
							label: __( 'Icon', 'cartwing' ),
							value: a.icon,
							options: [
								{ value: '', label: __( 'From the Cartwing settings', 'cartwing' ) },
								{ value: 'bag', label: __( 'Bag', 'cartwing' ) },
								{ value: 'cart', label: __( 'Cart', 'cartwing' ) },
								{ value: 'basket', label: __( 'Basket', 'cartwing' ) }
							],
							onChange: function ( v ) { props.setAttributes( { icon: v } ); }
						} ),
						el( c.TextControl, {
							label: __( 'Text next to the icon', 'cartwing' ),
							help: __( 'Optional. Leave empty for an icon-only button.', 'cartwing' ),
							value: a.label,
							onChange: function ( v ) { props.setAttributes( { label: v } ); }
						} )
					)
				) : null,
				el( 'div', blockProps,
					el( 'span', { style: { display: 'inline-flex', alignItems: 'center', gap: '8px', minHeight: '44px', position: 'relative' } },
						icon( a.icon || 'bag' ),
						a.label ? el( 'span', null, a.label ) : null,
						el( 'span', { style: { minWidth: '18px', height: '18px', padding: '0 4px', borderRadius: '9px', background: '#1d1d1f', color: '#fff', fontSize: '11px', fontWeight: 700, lineHeight: '18px', textAlign: 'center' } }, '2' )
					)
				)
			);
		},
		save: function () { return null; }
	} );
}( window.wp ) );
