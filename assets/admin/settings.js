/*! Cartwing: settings live preview | GPLv2+ */
( function ( w, d ) {
	'use strict';
	var A = w.gtscAdmin;
	var form = d.querySelector( '.gtsc-admin form.gta-form' );
	var pv = d.getElementById( 'gtsc-preview' );
	var wrap = d.querySelector( '.gtsc-pv-wrap' );
	if ( ! A || ! form || ! pv || ! wrap ) {
		return;
	}
	var $$ = function ( s, r ) { return Array.prototype.slice.call( ( r || d ).querySelectorAll( s ) ); };
	var name = function ( k ) { return A.option + '[' + k + ']'; };

	function val( k ) {
		var els = $$( '[name="' + name( k ) + '"]', form );
		var v = '';
		els.forEach( function ( el ) {
			if ( el.type === 'checkbox' || el.type === 'radio' ) {
				if ( el.checked ) { v = el.value; }
			} else if ( el.type !== 'hidden' || els.length === 1 ) {
				v = el.value;
			}
		} );
		return v;
	}
	function on( k ) { return val( k ) === '1'; }
	function list( k ) {
		return $$( '[name="' + name( k ) + '[]"]:checked', form ).map( function ( el ) { return el.value; } );
	}
	function hex( v ) { return /^#[0-9a-f]{6}$/i.test( v ) ? v : ''; }
	function rgba( h, a ) {
		h = hex( h ) || '#000000';
		return 'rgba(' + parseInt( h.substr( 1, 2 ), 16 ) + ',' + parseInt( h.substr( 3, 2 ), 16 ) + ',' + parseInt( h.substr( 5, 2 ), 16 ) + ',' + a + ')';
	}

	function cond( el, attr, test ) {
		var spec = el.getAttribute( attr );
		if ( spec === null ) { return true; }
		return test( spec );
	}
	function eq( spec ) { var p = spec.split( '=' ); return val( p[ 0 ] ) === p[ 1 ]; }

	function run() {
		var s = wrap.style;
		var preset = A.presets[ val( 'preset' ) ] || A.presets.clean || {};
		[ [ '--gtsc-accent', 'accent' ], [ '--gtsc-on-accent', 'accent_text' ], [ '--gtsc-surface', 'surface' ], [ '--gtsc-text', 'text' ] ].forEach( function ( p ) {
			if ( hex( val( p[ 1 ] ) ) ) { s.setProperty( p[ 0 ], val( p[ 1 ] ) ); }
		} );
		s.setProperty( '--gtsc-overlay', rgba( val( 'overlay' ), Math.min( 90, parseInt( val( 'overlay_opacity' ), 10 ) || 0 ) / 100 ) );
		var fabBtn = wrap.querySelector( '.gtsc-pv-fabbtn' );
		Object.keys( A.colors ).forEach( function ( k ) {
			var c = hex( val( k ) );
			[ pv, fabBtn ].forEach( function ( el ) {
				if ( el ) { el.style[ c ? 'setProperty' : 'removeProperty' ]( A.colors[ k ], c ); }
			} );
		} );
		Object.keys( A.sizes ).forEach( function ( k ) {
			var n = parseInt( val( k ), 10 );
			pv.style[ n ? 'setProperty' : 'removeProperty' ]( A.sizes[ k ], n + 'px' );
		} );
		var r = val( 'radius' ) === '' ? preset.radius : parseInt( val( 'radius' ), 10 );
		s.setProperty( '--gtsc-radius', ( r || 0 ) + 'px' );
		s.setProperty( '--gtsc-img', ( parseInt( val( 'img_size' ), 10 ) || 72 ) + 'px' );
		s.setProperty( '--gtsc-co-size', ( parseInt( val( 'checkout_font_size' ), 10 ) || 17 ) + 'px' );
		s.setProperty( '--gtsc-fab-size', Math.min( 64, parseInt( val( 'fab_size' ), 10 ) || 56 ) + 'px' );

		pv.setAttribute( 'data-density', val( 'density' ) || preset.density );
		pv.setAttribute( 'data-head', val( 'head_style' ) || preset.header );
		pv.setAttribute( 'data-shape', val( 'btn_shape' ) || preset.button );
		pv.setAttribute( 'data-img', val( 'img_shape' ) );
		pv.setAttribute( 'data-fit', val( 'img_fit' ) );
		pv.setAttribute( 'data-qty', val( 'qty_style' ) );

		$$( '[data-pv-text]', wrap ).forEach( function ( el ) {
			var k = el.getAttribute( 'data-pv-text' );
			el.textContent = val( k ) || A.texts[ k ] || '';
		} );
		$$( '[data-pv-show],[data-pv-hide],[data-pv-eq],[data-pv-neq]', wrap ).forEach( function ( el ) {
			var ok = cond( el, 'data-pv-show', on ) &&
				cond( el, 'data-pv-hide', function ( k ) { return ! on( k ); } ) &&
				cond( el, 'data-pv-eq', eq ) &&
				cond( el, 'data-pv-neq', function ( sp ) { return ! eq( sp ); } );
			if ( el.hasAttribute( 'data-pv-cls' ) ) {
				el.classList.toggle( el.getAttribute( 'data-pv-cls' ), ! ok );
			} else {
				el.hidden = ! ok;
			}
		} );
		var tot = pv.querySelector( '[data-gtsc-co-total]' );
		if ( tot && ! tot.textContent ) { tot.textContent = pv.querySelector( '[data-row=subtotal] dd' ).textContent; }

		var fs = pv.querySelector( '[data-pv-fs]' );
		if ( fs ) {
			var amount = fs.getAttribute( 'data-amount' ) || '';
			if ( ! amount ) {
				var m = fs.textContent.match( /[^\s]*\d[\d.,]*[^\s]*/ );
				amount = m ? m[ 0 ] : '';
				fs.setAttribute( 'data-amount', amount );
			}
			fs.textContent = ( val( 'fs_text' ) || A.texts.fs_text ).replace( '{remaining}', amount );
		}

		var pays = list( 'trust_icons' );
		var shown = 0;
		$$( '.gtsc-pay[data-key]', pv ).forEach( function ( p ) {
			var i = pays.indexOf( p.getAttribute( 'data-key' ) );
			p.hidden = i < 0 || i >= 5;
			p.style.order = i;
			if ( ! p.hidden ) { shown++; }
		} );
		var more = pv.querySelector( '[data-gtsc-more]' );
		if ( more ) { more.hidden = pays.length <= 5; more.textContent = '+' + ( pays.length - 5 ); more.style.order = 99; }

		var empty = ( d.querySelector( '[name=gtsc_pv_state]:checked' ) || {} ).value === 'empty';
		$$( '.gtsc-item', pv ).forEach( function ( el ) { el.hidden = empty; } );
		pv.querySelector( '[data-pv-empty]' ).hidden = ! empty;
		pv.querySelector( '[data-gtsc-foot]' ).hidden = empty;
		pv.querySelector( '[data-gtsc-fs]' ).hidden = empty || ! on( 'fs_enabled' );
		pv.querySelector( '.gtsc-head-count' ).hidden = empty || ! on( 'show_head_count' );

		var fab = wrap.querySelector( '.gtsc-pv-fabbtn' );
		if ( fab ) { fab.className = fab.className.replace( /gtsc-fab--\w+/g, '' ) + ' gtsc-fab--' + val( 'fab_shape' ); }
		$$( '.gtsc-pv-icon use, .gtsc-head-ico use, .gtsc-empty-ico use, .gtsc-pv-fabbtn use', wrap ).forEach( function ( u ) {
			u.setAttribute( 'href', '#gtsc-i-' + ( val( 'icon' ) || 'bag' ) );
		} );
	}

	// Optional colors: "Use automatic" empties the field.
	$$( '.gtsc-color-opt', form ).forEach( function ( box ) {
		var txt = box.querySelector( '.gta-input' ), btn = box.querySelector( '[data-gtsc-auto]' ), sw = box.querySelector( '.gta-color__sw' );
		var sync = function () { var empty = ! txt.value; btn.hidden = empty; sw.classList.toggle( 'is-auto', empty ); };
		btn.addEventListener( 'click', function () {
			txt.value = '';
			sync();
			txt.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			txt.focus();
		} );
		txt.addEventListener( 'input', sync );
		box.querySelector( 'input[type=color]' ).addEventListener( 'input', function () { setTimeout( sync ); } );
	} );

	form.addEventListener( 'input', run );
	form.addEventListener( 'change', run );
	d.addEventListener( 'change', function ( e ) { if ( e.target.name === 'gtsc_pv_state' ) { run(); } } );
	// Discard restores fields without events; refresh after it.
	var discard = d.querySelector( '[data-gta-discard]' );
	if ( discard ) { discard.addEventListener( 'click', function () { setTimeout( run, 0 ); } ); }
	run();
}( window, document ) );
