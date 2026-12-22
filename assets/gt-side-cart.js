/*! Cartwing | GPLv2+ */
( function () {
	'use strict';

	var C = window.gtscConfig;
	if ( ! C || ! window.fetch ) {
		return;
	}
	var T = C.t;
	var d = document;
	var de = d.documentElement;
	var RM = window.matchMedia ? window.matchMedia( '(prefers-reduced-motion: reduce)' ) : { matches: false };
	var $ = function ( s, c ) { return ( c || d ).querySelector( s ); };
	var $$ = function ( s, c ) { return Array.prototype.slice.call( ( c || d ).querySelectorAll( s ) ); };

	var root, panel, itemsEl, footEl, totalsEl, fsEl, recEl, toastEl, liveEl, couponEl, coBtn, countTxt;
	var cart = null, nonce = C.nonce || '', token = '', inflight = null, fetchedAt = 0, isOpen = false, lastFocus = null, dirty = false;
	var ov = { qty: {}, removed: {} };
	var timers = {}, pending = null, toastTimer = 0, recKey = '', recData = [], fsDoneSaid = false, rwState = -1;
	var filters = {};

	/* ---------- helpers ---------- */
	function esc( s ) {
		return String( s == null ? '' : s ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}
	var decoder = d.createElement( 'textarea' );
	function plain( s ) {
		decoder.innerHTML = String( s == null ? '' : s ).replace( /<[^>]*>/g, '' );
		return decoder.value;
	}
	function fmtStr( s, v ) { return String( s ).replace( '%s', v ).replace( '%d', v ); }
	function num( v ) { return parseInt( v, 10 ) || 0; }
	function fmt( minor, cur ) {
		cur = cur || ( cart && cart.totals ) || {};
		var mu = num( cur.currency_minor_unit );
		var neg = minor < 0;
		var p = ( Math.abs( minor ) / Math.pow( 10, mu ) ).toFixed( mu ).split( '.' );
		p[ 0 ] = p[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, cur.currency_thousand_separator || '' );
		var s = p.join( cur.currency_decimal_separator || '.' );
		return ( neg ? '-' : '' ) + ( cur.currency_prefix || '' ) + s + ( cur.currency_suffix || '' );
	}
	function applyFilters( name, value ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		( filters[ name ] || [] ).forEach( function ( fn ) {
			try { args[ 0 ] = fn.apply( null, args ); } catch ( e ) { /* ignore broken filter */ }
		} );
		return args[ 0 ];
	}
	function emit( name, detail ) {
		d.dispatchEvent( new CustomEvent( name, { detail: detail } ) );
	}
	function announce( msg ) {
		if ( ! liveEl ) { return; }
		liveEl.textContent = '';
		setTimeout( function () { liveEl.textContent = msg; }, 60 );
	}
	function errMsg( e ) {
		return ( e && e.message ) ? plain( e.message ) : T.error;
	}

	/* ---------- count hint (no request on page load) ---------- */
	function cookie( n ) {
		var m = d.cookie.match( new RegExp( '(?:^|; )' + n + '=([^;]*)' ) );
		return m ? decodeURIComponent( m[ 1 ] ) : null;
	}
	function readCount() {
		if ( ! cookie( 'woocommerce_items_in_cart' ) ) {
			return 0;
		}
		var c = cookie( 'gtsc_n' );
		if ( c !== null ) { return num( c ); }
		try { return num( localStorage.getItem( 'gtsc_n' ) ); } catch ( e ) { return 0; }
	}
	function writeCount( n ) {
		try { localStorage.setItem( 'gtsc_n', String( n ) ); } catch ( e ) {}
		d.cookie = 'gtsc_n=' + n + ';path=/;max-age=604800;samesite=lax' + ( location.protocol === 'https:' ? ';secure' : '' );
	}
	function lineCount( c ) {
		return C.countType === 'lines' ? ( c.items || [] ).length : num( c.items_count );
	}
	function badges( n ) {
		$$( '[data-gtsc-count]' ).forEach( function ( b ) {
			b.textContent = n > 99 ? '99+' : n;
			b.hidden = ! n || C.countType === 'none';
		} );
		$$( '.gtsc-btn' ).forEach( function ( b ) {
			b.setAttribute( 'aria-label', fmtStr( T.count, n ) );
			b.classList.toggle( 'is-empty', ! n );
			try { d.dispatchEvent( new CustomEvent( 'gotop:float' ) ); } catch ( x ) {}
		} );
		if ( countTxt ) { countTxt.textContent = n ? '(' + n + ')' : ''; }
	}
	function bump() {
		$$( '.gtsc-btn' ).forEach( function ( b ) {
			b.classList.remove( 'is-bump' );
			void b.offsetWidth;
			b.classList.add( 'is-bump' );
		} );
	}

	/* ---------- Store API ---------- */
	function req( path, method, body ) {
		var h = { Accept: 'application/json' };
		if ( body ) { h[ 'Content-Type' ] = 'application/json'; }
		if ( nonce ) { h.Nonce = nonce; }
		// No Cart-Token header: it switches the Store API to a token-only session that the classic
		// cart/checkout pages (cookie session) never see, so "buy now" and the cart page came up empty.
		if ( token && C.cartToken ) { h[ 'Cart-Token' ] = token; }
		return fetch( C.api + path, {
			method: method || 'GET',
			credentials: 'same-origin',
			headers: h,
			body: body ? JSON.stringify( body ) : undefined,
			keepalive: !! body
		} ).then( function ( r ) {
			var n = r.headers.get( 'Nonce' );
			var t = r.headers.get( 'Cart-Token' );
			if ( n ) { nonce = n; }
			if ( t ) { token = t; }
			return r.json().catch( function () { return {}; } ).then( function ( j ) {
				if ( ! r.ok ) { throw j; }
				return j;
			} );
		} );
	}
	/* One GET at a time: a prefetch on hover / touch and the click that follows share the same request. */
	function getCart() {
		if ( inflight ) { return inflight; }
		inflight = req( 'cart' ).then( setCart ).then( function ( c ) { inflight = null; return c; }, function ( e ) { inflight = null; throw e; } );
		return inflight;
	}
	/* Warm the cart before the click lands (pointer over / touch / keyboard focus on a cart link). */
	function prefetch( e ) {
		if ( isOpen || inflight || ( cart && Date.now() - fetchedAt < 15000 ) || ! findOpener( e.target ) ) { return; }
		getCart().catch( function () {} );
	}
	function post( path, body, retried ) {
		var go = nonce ? Promise.resolve() : req( 'cart' ).then( function ( c ) { if ( ! cart ) { cart = c; } } );
		return go.then( function () { return req( 'cart/' + path, 'POST', body ); } ).catch( function ( e ) {
			if ( ! retried && e && /nonce/.test( e.code || '' ) ) {
				nonce = '';
				return post( path, body, true );
			}
			throw e;
		} );
	}
	function setCart( c ) {
		if ( ! c || ! c.items ) { return c; }
		cart = c;
		fetchedAt = Date.now();
		writeCount( lineCount( c ) );
		// Last known cart, so the drawer can open with its items at once on the next page (refreshed right after).
		try { sessionStorage.setItem( 'gtsc_c', JSON.stringify( { t: fetchedAt, c: c } ) ); } catch ( e ) {}
		render();
		emit( 'gtsc:cart', { cart: c } );
		return c;
	}

	/* ---------- derived view (optimistic qty + pending removal) ---------- */
	function view() {
		var c = JSON.parse( JSON.stringify( cart ) );
		var t = c.totals;
		var count = 0;
		var adj = function ( k, v ) { t[ k ] = String( Math.round( num( t[ k ] ) + v ) ); };
		c.items = c.items.filter( function ( it ) {
			var q = it.quantity;
			var nq = ov.removed[ it.key ] ? 0 : ( ov.qty[ it.key ] != null ? ov.qty[ it.key ] : q );
			if ( nq !== q && q > 0 ) {
				var f = ( nq - q ) / q;
				var tt = it.totals;
				adj( 'total_items', num( tt.line_subtotal ) * f );
				adj( 'total_items_tax', num( tt.line_subtotal_tax ) * f );
				adj( 'total_price', ( num( tt.line_total ) + num( tt.line_total_tax ) ) * f );
				[ 'line_subtotal', 'line_subtotal_tax', 'line_total', 'line_total_tax' ].forEach( function ( k ) {
					tt[ k ] = String( Math.round( num( tt[ k ] ) * nq / q ) );
				} );
				it.quantity = nq;
			}
			count += nq;
			return nq > 0;
		} );
		c.items_count = count;
		if ( C.reverse ) { c.items.reverse(); }
		return c;
	}

	/* ---------- rendering ---------- */
	function ico( n, sz ) {
		return '<svg class="gtsc-ico" width="' + ( sz || 20 ) + '" height="' + ( sz || 20 ) + '" aria-hidden="true" focusable="false"><use href="#gtsc-i-' + n + '"/></svg>';
	}

	var VL = C.varLabels || {};
	function pretty( s ) {
		s = String( s ).trim();
		return Object.prototype.hasOwnProperty.call( VL, s ) ? VL[ s ] : s;
	}
	function itemMeta( it ) {
		var vars = ( it.variation || [] ).filter( function ( a ) { return plain( a.value ) !== ''; } );
		var parts = vars.map( function ( a ) {
			var val = pretty( plain( a.value ) );
			// One attribute: the value alone reads better ("50 ml" instead of "Size: 50 ml").
			return vars.length === 1 ? val : plain( a.attribute ) + ': ' + val;
		} );
		( it.item_data || [] ).forEach( function ( a ) {
			var val = pretty( plain( a.display || a.value ) );
			var key = plain( a.name || a.key );
			if ( val !== '' ) { parts.push( key ? key + ': ' + val : val ); }
		} );
		var meta = pretty( parts.join( ' · ' ) );
		return String( applyFilters( 'gtsc_item_meta', meta, it, vars ) || '' );
	}

	function itemHtml( it, v ) {
		var name = plain( it.name );
		var img = it.images && it.images[ 0 ];
		if ( ! img && it.extensions && it.extensions.gtsc && it.extensions.gtsc.img ) { img = { src: it.extensions.gtsc.img }; }
		var meta = C.meta ? itemMeta( it ) : '';
		var tt = it.totals;
		var line = num( tt.line_subtotal ) + ( C.incTax ? num( tt.line_subtotal_tax ) : 0 );
		var lim = it.quantity_limits || {};
		var max = num( lim.maximum ) || 9999;
		var step = num( lim.multiple_of ) || 1;
		var sz = C.imgSize || 72;
		var href = esc( it.permalink );
		var fixed = ! C.qtyCtl || lim.editable === false || it.sold_individually;
		var qty = fixed ?
			( it.quantity > 1 || C.qtyCtl ? '<span class="gtsc-qty-fixed">&times;&nbsp;' + it.quantity + '</span>' : '' ) :
			'<div class="gtsc-qty" role="group" aria-label="' + esc( T.qty + ': ' + name ) + '">' +
				'<button type="button" data-act="dec" aria-label="' + esc( T.dec ) + '"' + ( it.quantity <= Math.max( 1, num( lim.minimum ) ) ? ' data-rm="1"' : '' ) + '>' + ico( 'minus', 16 ) + '</button>' +
				'<input type="number" inputmode="numeric" value="' + it.quantity + '" min="0" max="' + max + '" step="' + step + '" aria-label="' + esc( T.qty ) + '">' +
				'<button type="button" data-act="inc" aria-label="' + esc( T.inc ) + '"' + ( it.quantity + step > max ? ' disabled' : '' ) + '>' + ico( 'plus', 16 ) + '</button>' +
			'</div>';
		var unit = C.unitPrice && it.quantity > 1 ? '<div class="gtsc-meta gtsc-unit">' + esc( fmtStr( T.each, fmt( Math.round( line / it.quantity ), it.totals ) ) ) + '</div>' : '';
		var rm = C.rm ? '<button type="button" class="gtsc-rm gtsc-rm--' + esc( C.rm ) + '" aria-label="' + esc( fmtStr( T.removeItem, name ) ) + '">' + ( C.rm === 'text' ? '<span aria-hidden="true">' + esc( T.remove ) + '</span>' : ico( C.rm === 'x' ? 'close' : 'trash', 18 ) ) + '</button>' : '';
		var imgHtml = ! C.img ? '' : ( img ?
			( C.link ? '<a class="gtsc-img" href="' + href + '" tabindex="-1" aria-hidden="true">' : '<span class="gtsc-img">' ) + '<img src="' + esc( img.thumbnail || img.src ) + '" alt="" width="' + sz + '" height="' + sz + '" loading="lazy" decoding="async">' + ( C.link ? '</a>' : '</span>' ) :
			'<span class="gtsc-img gtsc-img--none">' + ico( C.icon || 'bag', 24 ) + '</span>' );
		var gift = ( it.item_data || [] ).some( function ( a ) { return T.gift && plain( a.value ) === T.gift; } );
		if ( gift ) { rm = ''; qty = ''; }
		var html = '<div class="gtsc-item' + ( gift ? ' is-gift' : '' ) + '" data-key="' + esc( it.key ) + '">' + imgHtml +
			'<div class="gtsc-info">' +
				'<div class="gtsc-top">' +
					( C.link ? '<a class="gtsc-name" dir="auto" href="' + href + '">' + esc( name ) + '</a>' : '<span class="gtsc-name" dir="auto">' + esc( name ) + '</span>' ) +
					( C.rm === 'text' ? '' : rm ) +
				'</div>' +
				( meta ? '<div class="gtsc-meta" dir="auto">' + esc( meta ) + '</div>' : '' ) + unit +
				'<div class="gtsc-row">' + qty + ( C.price ? '<span class="gtsc-price">' + esc( gift ? T.free : fmt( line, it.totals ) ) + '</span>' : '' ) + '</div>' +
				( C.rm === 'text' ? rm : '' ) +
			'</div>' +
		'</div>';
		return applyFilters( 'gtsc_line_item_html', html, it, v );
	}

	function shippingRow( v ) {
		if ( ! C.shipping ) { return null; }
		var row = { key: 'shipping', label: T.shipping, value: T.shipText };
		// The custom text needs no rates, so it shows whatever the other rows are (subtotal on or off).
		if ( C.shipMode === 'text' ) { return T.shipText ? row : null; }
		if ( ! v.needs_shipping ) { return null; }
		var pkg = ( v.shipping_rates || [] )[ 0 ];
		var rates = pkg ? pkg.shipping_rates || [] : [];
		if ( ! v.has_calculated_shipping || ! rates.length ) {
			return C.shipNoAddr ? null : row;
		}
		var cost = function ( r ) { return num( r.price ) + ( C.incTax ? num( r.taxes ) : 0 ); };
		var money = function ( r ) { var x = cost( r ); return x ? fmt( x, r ) : T.free; };
		var min = rates.reduce( function ( a, r ) { return cost( r ) < cost( a ) ? r : a; }, rates[ 0 ] );
		if ( C.shipMode === 'chosen' ) {
			var sel = rates.filter( function ( r ) { return r.selected; } )[ 0 ] || min;
			row.label = T.shipping + ' · ' + plain( sel.name );
			row.value = money( sel );
		} else if ( C.shipMode === 'from' && rates.length > 1 ) {
			row.value = cost( min ) ? fmtStr( T.from, fmt( cost( min ), min ) ) : T.free;
		} else {
			row.value = money( min );
		}
		return row;
	}

	function shippingItemHtml( v ) {
		var s = shippingRow( v );
		if ( ! s ) { return ''; }
		var pkg = ( v.shipping_rates || [] )[ 0 ];
		var rates = pkg ? pkg.shipping_rates || [] : [];
		var sel = rates.filter( function ( r ) { return r.selected; } )[ 0 ] || rates[ 0 ];
		var name = sel && sel.name ? plain( sel.name ) : T.shipping;
		var note = String( applyFilters( 'gtsc_shipping_note', T.shipNote || '', v, sel ) || '' );
		return '<div class="gtsc-item gtsc-ship" data-key="shipping"><span class="gtsc-img gtsc-img--none gtsc-ship-ico">' + ico( 'truck', 26 ) + '</span>' +
			'<div class="gtsc-info"><div class="gtsc-top"><span class="gtsc-name" dir="auto">' + esc( name ) + '</span></div>' +
			( note ? '<div class="gtsc-meta" dir="auto">' + esc( note ) + '</div>' : '' ) +
			'<div class="gtsc-row"><span></span><span class="gtsc-price">' + esc( s.value ) + '</span></div></div></div>';
	}

	function renderTotals( v ) {
		var t = v.totals;
		var inc = C.incTax;
		var rows = C.subtotal ? [ { key: 'subtotal', label: T.subtotal, value: fmt( num( t.total_items ) + ( inc ? num( t.total_items_tax ) : 0 ) ) } ] : [];
		var disc = num( t.total_discount ) + ( inc ? num( t.total_discount_tax ) : 0 );
		if ( C.discount && disc > 0 ) {
			rows.push( { key: 'discount', label: T.discount, value: fmt( -disc ), cls: 'is-discount' } );
		}
		if ( C.fees ) {
			( v.fees || [] ).forEach( function ( f ) {
				rows.push( { key: 'fee', label: plain( f.name ), value: fmt( num( f.totals.total ) + ( inc ? num( f.totals.total_tax ) : 0 ) ) } );
			} );
		}
		var s = C.shipItem ? null : shippingRow( v );
		if ( s ) { rows.push( s ); }
		if ( C.tax && num( t.total_tax ) > 0 ) {
			rows.push( { key: 'tax', label: T.tax, value: fmt( num( t.total_tax ) ) } );
		}
		rows = applyFilters( 'gtsc_totals_rows', rows, v );
		totalsEl.hidden = ! rows.length;
		totalsEl.innerHTML = rows.map( function ( r ) {
			return '<div class="gtsc-tr ' + esc( r.cls || '' ) + '" data-row="' + esc( r.key ) + '"><dt dir="auto">' + esc( r.label ) + '</dt><dd>' + esc( r.value ) + '</dd></div>';
		} ).join( '' );
		var tot = $( '[data-gtsc-co-total]', coBtn );
		if ( tot ) { tot.textContent = C.coTotal ? fmt( num( t.total_price ) ) : ''; tot.hidden = ! C.coTotal; }
	}

	function renderFs( v ) {
		if ( C.tiers && C.tiers.length ) { renderRewards( v ); return; }
		if ( ! C.fs || ! v.items.length ) { fsEl.hidden = true; return; }
		var t = v.totals;
		var mu = Math.pow( 10, num( t.currency_minor_unit ) );
		var cur = ( num( t.total_items ) + ( C.incTax ? num( t.total_items_tax ) : 0 ) - num( t.total_discount ) - ( C.incTax ? num( t.total_discount_tax ) : 0 ) ) / mu;
		var left = C.fs - cur;
		var pct = Math.max( 0, Math.min( 100, cur / C.fs * 100 ) );
		var done = left <= 0;
		var text = done ? T.fsDone : T.fsText.replace( '{remaining}', fmt( Math.ceil( left * mu ) ) );
		fsEl.hidden = false;
		fsEl.classList.toggle( 'is-done', done );
		fsEl.innerHTML = '<p dir="auto">' + esc( text ) + '</p><div class="gtsc-bar" aria-hidden="true"><i style="width:' + pct.toFixed( 1 ) + '%"></i></div>';
		if ( done && ! fsDoneSaid && isOpen ) { announce( text ); }
		fsDoneSaid = done;
	}

	function cartAmount( v ) {
		var t = v.totals;
		var mu = Math.pow( 10, num( t.currency_minor_unit ) );
		return ( num( t.total_items ) + ( C.incTax ? num( t.total_items_tax ) : 0 ) - num( t.total_discount ) - ( C.incTax ? num( t.total_discount_tax ) : 0 ) ) / mu;
	}
	function renderRewards( v ) {
		if ( ! v.items.length ) { fsEl.hidden = true; return; }
		var mu = Math.pow( 10, num( v.totals.currency_minor_unit ) );
		var cur = cartAmount( v );
		var tiers = C.tiers, max = tiers[ tiers.length - 1 ].a;
		var next = tiers.filter( function ( r ) { return cur + 0.00001 < r.a; } )[ 0 ];
		var done = ! next;
		var text = done ? T.rwDone : T.rwText.replace( '{remaining}', fmt( Math.ceil( ( next.a - cur ) * mu ) ) ).replace( '{reward}', next.label );
		var pct = Math.max( 0, Math.min( 100, cur / max * 100 ) );
		var icon = { shipping: 'truck', discount: 'tag', gift: 'gift' };
		fsEl.hidden = false;
		fsEl.className = 'gtsc-fs gtsc-rw' + ( done ? ' is-done' : '' );
		fsEl.innerHTML = '<p dir="auto">' + esc( text ) + '</p><div class="gtsc-rw-track" role="img" aria-label="' + esc( text ) + '"><i style="width:' + pct.toFixed( 1 ) + '%"></i>' +
			tiers.map( function ( r ) {
				return '<span class="gtsc-rw-step' + ( cur + 0.00001 >= r.a ? ' is-on' : '' ) + '" style="inset-inline-start:' + ( r.a / max * 100 ).toFixed( 1 ) + '%">' + ico( icon[ r.type ] || 'check', 14 ) + '<span dir="auto">' + esc( r.label ) + '</span></span>';
			} ).join( '' ) + '</div>';
		var state = tiers.filter( function ( r ) { return cur + 0.00001 >= r.a; } ).length;
		if ( isOpen && state > rwState ) { announce( text ); }
		rwState = state;
	}

	function renderExpress( v ) {
		var x = $( '[data-gtsc-express]', root );
		if ( ! x ) { return; }
		if ( ! C.express || ! v.items.length ) { x.hidden = true; return; }
		var apple = !! window.ApplePaySession;
		var href = C.checkoutUrl + ( C.checkoutUrl.indexOf( '?' ) > -1 ? '&' : '?' ) + 'gtsc_express=' + ( apple ? 'apple' : 'google' );
		var logo = apple ?
			'<svg viewBox="0 0 17 20" aria-hidden="true"><path d="M14.1 10.6c0-2.6 2.1-3.8 2.2-3.9-1.2-1.8-3.1-2-3.7-2-1.6-.2-3.1.9-3.9.9-.8 0-2-.9-3.4-.9C3.6 4.8 2 5.8 1.1 7.3c-1.9 3.2-.5 8 1.3 10.6.9 1.3 1.9 2.7 3.3 2.6 1.3-.1 1.8-.8 3.4-.8 1.6 0 2 .8 3.4.8 1.4 0 2.3-1.3 3.2-2.6 1-1.5 1.4-2.9 1.4-3-.1 0-2.9-1.1-3-4.3ZM11.5 3c.7-.9 1.2-2 1.1-3.2-1 0-2.3.7-3 1.6-.7.8-1.2 2-1.1 3.1 1.2.1 2.3-.6 3-1.5Z"/></svg>' :
			'<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21.6 12.2c0-.7-.1-1.4-.2-2H12v3.8h5.4a4.6 4.6 0 0 1-2 3v2.5h3.2c1.9-1.7 3-4.3 3-7.3Z"/><path d="M12 22c2.7 0 5-.9 6.6-2.4l-3.2-2.5c-.9.6-2 1-3.4 1-2.6 0-4.8-1.8-5.6-4.1H3.1v2.6A10 10 0 0 0 12 22Z" opacity=".8"/><path d="M6.4 14c-.2-.6-.3-1.3-.3-2s.1-1.4.3-2V7.4H3.1a10 10 0 0 0 0 9.2L6.4 14Z" opacity=".6"/><path d="M12 5.9c1.5 0 2.8.5 3.8 1.5l2.9-2.9A10 10 0 0 0 3.1 7.4L6.4 10c.8-2.4 3-4.1 5.6-4.1Z" opacity=".9"/></svg>';
		x.innerHTML = '<a class="gtsc-xbtn" href="' + esc( href ) + '" aria-label="' + esc( apple ? T.applePay : T.googlePay ) + '">' + logo + '<span aria-hidden="true">Pay</span></a><span class="gtsc-xor" dir="auto">' + esc( T.expressOr ) + '</span>';
		x.hidden = false;
	}

	function renderCoupons( v ) {
		if ( ! couponEl ) { return; }
		var list = $( '.gtsc-chips', couponEl );
		list.innerHTML = ( v.coupons || [] ).map( function ( c ) {
			return '<button type="button" class="gtsc-chip" data-code="' + esc( c.code ) + '" aria-label="' + esc( fmtStr( T.removeCpn, c.code ) ) + '">' + esc( c.code ) + ' <span aria-hidden="true">&times;</span></button>';
		} ).join( '' );
	}

	function render() {
		if ( ! root || ! cart ) { return; }
		var v = view();
		var focusKey = d.activeElement && d.activeElement.closest && d.activeElement.closest( '.gtsc-item' );
		var focusAct = focusKey && ( d.activeElement.getAttribute( 'data-act' ) || ( d.activeElement.tagName === 'INPUT' ? 'input' : '' ) );
		focusKey = focusKey && focusKey.getAttribute( 'data-key' );
		itemsEl.removeAttribute( 'aria-busy' );
		badges( lineCount( v ) );
		if ( ! v.items.length ) {
			itemsEl.innerHTML = '<div class="gtsc-empty">' + ( C.emptyIcon ? '<span class="gtsc-empty-ico">' + ico( C.icon || 'bag', 28 ) + '</span>' : '' ) +
				'<p class="gtsc-empty-t" dir="auto">' + esc( T.empty ) + '</p>' + ( T.emptySub ? '<p class="gtsc-empty-s" dir="auto">' + esc( T.emptySub ) + '</p>' : '' ) +
				( C.emptyBtn ? '<a class="gtsc-cta" href="' + esc( C.shopUrl ) + '">' + esc( T.emptyCta ) + '</a>' : '' ) + '</div>';
			footEl.hidden = true;
			recEl.hidden = true;
			fsEl.hidden = true;
			return;
		}
		itemsEl.innerHTML = v.items.map( function ( it, i ) { return String( itemHtml( it, v ) ).replace( 'class="gtsc-item"', 'class="gtsc-item" style="--i:' + Math.min( i, 8 ) + '"' ); } ).join( '' ) + ( C.shipItem ? shippingItemHtml( v ) : '' );
		var wasHidden = footEl.hidden;
		footEl.hidden = false;
		if ( wasHidden ) { fitTrust(); }
		renderTotals( v );
		renderFs( v );
		renderExpress( v );
		renderCoupons( v );
		if ( focusKey ) {
			var el = $( '.gtsc-item[data-key="' + focusKey.replace( /"/g, '' ) + '"] ' + ( focusAct === 'input' ? 'input' : '[data-act="' + focusAct + '"]' ), itemsEl );
			if ( el ) { el.focus(); }
		}
		if ( C.rec && isOpen ) { loadRec( v ); }
		emit( 'gtsc:render', { cart: v, root: root } );
	}

	/* One line of payment badges: at most 5, fewer if the row is too narrow, the rest as "+N". */
	var trustFiltered = false;
	function filterTrust( row ) {
		if ( trustFiltered || ! filters.gtsc_trust_badge_html ) { return; }
		trustFiltered = true;
		$$( '.gtsc-pay[data-key]', row ).forEach( function ( p ) {
			var html = p.innerHTML;
			var out = applyFilters( 'gtsc_trust_badge_html', html, p.getAttribute( 'data-key' ), p );
			if ( typeof out === 'string' && out !== html ) {
				if ( ! p.classList.contains( 'is-icon' ) ) {
					p.setAttribute( 'role', 'img' );
					p.setAttribute( 'aria-label', p.textContent.trim() );
				}
				p.innerHTML = out;
				p.classList.add( 'is-icon' );
			}
		} );
	}
	function fitTrust() {
		var row = root && $( '[data-gtsc-trust]', root );
		if ( ! row ) { return; }
		filterTrust( row );
		if ( ! row.offsetWidth ) { return; }
		var pays = $$( '.gtsc-pay:not(.gtsc-pay-more)', row );
		var more = $( '[data-gtsc-more]', row );
		var shown = Math.min( 8, pays.length );
		/* More than 5 marks: the text gets its own line above them, so all of them stay visible. */
		row.classList.toggle( 'is-stack', pays.length > 5 );
		var apply = function () {
			pays.forEach( function ( p, i ) { p.hidden = i >= shown; } );
			var rest = pays.length - shown;
			more.hidden = rest <= 0;
			more.textContent = '+' + rest;
			more.title = fmtStr( T.more, rest );
			more.setAttribute( 'aria-label', more.title );
		};
		row.classList.remove( 'is-tight' );
		apply();
		while ( shown > 0 && row.scrollWidth > row.clientWidth + 1 ) {
			shown--;
			apply();
		}
		row.classList.toggle( 'is-tight', row.scrollWidth > row.clientWidth + 1 );
	}

	function skeleton() {
		itemsEl.setAttribute( 'aria-busy', 'true' );
		itemsEl.innerHTML = '<div class="gtsc-skel" aria-label="' + esc( T.loading ) + '"><i></i><i></i></div>';
	}

	/* ---------- recommendations ---------- */
	function loadRec( v ) {
		var inCart = v.items.map( function ( i ) { return i.id; } );
		var key = inCart.sort().join( ',' );
		var show = function () {
			var list = recData.filter( function ( r ) { return inCart.indexOf( r.id ) < 0; } ).slice( 0, C.recCount || 1 );
			var p = list[ 0 ];
			if ( ! p ) { recEl.hidden = true; return; }
			recEl.hidden = false;
			var btn = function ( p ) { return p.addable ? '<button type="button" class="gtsc-rec-add" data-id="' + num( p.id ) + '">' + esc( T.add ) + '</button>' : '<a class="gtsc-rec-add" href="' + esc( p.permalink ) + '">' + esc( T.view ) + '</a>'; };
			if ( list.length > 1 ) {
				recEl.innerHTML = '<p class="gtsc-rec-t" dir="auto">' + esc( T.recTitle ) + '</p><div class="gtsc-rec-row">' + list.map( function ( p ) {
					return '<div class="gtsc-rec-card"><a class="gtsc-img" href="' + esc( p.permalink ) + '" tabindex="-1" aria-hidden="true"><img src="' + esc( p.image ) + '" alt="" width="120" height="120" loading="lazy"></a>' +
						'<a class="gtsc-name" dir="auto" href="' + esc( p.permalink ) + '">' + esc( p.name ) + '</a><span class="gtsc-price" dir="auto">' + esc( p.price ) + '</span>' + btn( p ) + '</div>';
				} ).join( '' ) + '</div>';
				return;
			}
			recEl.innerHTML = '<p class="gtsc-rec-t" dir="auto">' + esc( T.recTitle ) + '</p><div class="gtsc-rec-i">' +
				'<a class="gtsc-img" href="' + esc( p.permalink ) + '" tabindex="-1" aria-hidden="true"><img src="' + esc( p.image ) + '" alt="" width="56" height="56" loading="lazy"></a>' +
				'<div class="gtsc-info"><a class="gtsc-name" dir="auto" href="' + esc( p.permalink ) + '">' + esc( p.name ) + '</a><span class="gtsc-price" dir="auto">' + esc( p.price ) + '</span></div>' +
				btn( p ) + '</div>';
		};
		if ( key === recKey ) { show(); return; }
		recKey = key;
		fetch( C.recApi + ( C.recApi.indexOf( '?' ) > -1 ? '&' : '?' ) + 'ids=' + encodeURIComponent( key ), { credentials: 'same-origin' } )
			.then( function ( r ) { return r.ok ? r.json() : []; } )
			.then( function ( j ) { recData = Array.isArray( j ) ? j : []; show(); } )
			.catch( function () { recEl.hidden = true; } );
	}

	/* ---------- toast & undo ---------- */
	function toast( msg, undo ) {
		clearTimeout( toastTimer );
		toastEl.innerHTML = '<span dir="auto">' + esc( msg ) + '</span>' + ( undo ? '<button type="button" data-undo>' + esc( T.undo ) + '</button>' : '' );
		toastEl.hidden = false;
		toastTimer = setTimeout( function () { toastEl.hidden = true; }, 5000 );
	}
	function commitRemove() {
		if ( ! pending ) { return Promise.resolve(); }
		var p = pending;
		pending = null;
		clearTimeout( p.timer );
		dirty = true;
		return post( 'remove-item', { key: p.key } ).then( function ( c ) {
			delete ov.removed[ p.key ];
			setCart( c );
		} ).catch( function ( e ) {
			delete ov.removed[ p.key ];
			render();
			toast( errMsg( e ) );
		} );
	}
	function removeItem( key ) {
		commitRemove();
		ov.removed[ key ] = 1;
		render();
		toast( T.removed, true );
		pending = { key: key, timer: setTimeout( function () { commitRemove(); toastEl.hidden = true; }, 5000 ) };
		var next = $( '.gtsc-rm', itemsEl ) || panel;
		next.focus();
	}
	function undo() {
		if ( ! pending ) { return; }
		clearTimeout( pending.timer );
		delete ov.removed[ pending.key ];
		var k = pending.key;
		pending = null;
		toastEl.hidden = true;
		render();
		var b = $( '.gtsc-item[data-key="' + k.replace( /"/g, '' ) + '"] .gtsc-rm', itemsEl );
		if ( b ) { b.focus(); }
	}

	/* ---------- quantity (debounced, optimistic, rollback) ---------- */
	function setQty( key, q ) {
		if ( q <= 0 ) { removeItem( key ); return; }
		ov.qty[ key ] = q;
		render();
		announce( fmtStr( T.qtyNow, q ) );
		clearTimeout( timers[ key ] );
		timers[ key ] = setTimeout( function () {
			dirty = true;
			post( 'update-item', { key: key, quantity: q } ).then( function ( c ) {
				if ( ov.qty[ key ] === q ) { delete ov.qty[ key ]; }
				setCart( c );
			} ).catch( function ( e ) {
				if ( ov.qty[ key ] === q ) { delete ov.qty[ key ]; }
				render();
				toast( errMsg( e ) );
			} );
		}, 450 );
	}

	/* ---------- open / close / focus trap / scroll lock ---------- */
	function focusables() {
		return $$( 'a[href],button:not([disabled]),input:not([disabled]),[tabindex]:not([tabindex="-1"])', panel ).filter( function ( el ) {
			return el.offsetParent !== null || el === d.activeElement;
		} );
	}
	/*
	 * open( pending ): pending = an add to cart is already in flight; show the drawer right away
	 * (skeleton / current cart marked busy) and let that request fill it, without a second fetch.
	 */
	function open( pending ) {
		if ( ! root ) { return; }
		pending = pending === true;
		if ( isOpen ) { if ( ! pending ) { getCart().catch( function () {} ); } return; }
		isOpen = true;
		lastFocus = d.activeElement;
		root.hidden = false;
		de.style.setProperty( '--gtsc-sb', ( window.innerWidth - de.clientWidth ) + 'px' );
		de.classList.add( 'gtsc-lock' );
		void root.offsetWidth;
		root.classList.add( 'is-open', 'is-entering' );
		setTimeout( function () { root.classList.remove( 'is-entering' ); }, 1100 );
		fitTrust();
		$$( '.gtsc-btn' ).forEach( function ( b ) { b.setAttribute( 'aria-expanded', 'true' ); } );
		panel.focus( { preventScroll: true } );
		if ( ! cart ) { skeleton(); } else if ( pending ) { itemsEl.setAttribute( 'aria-busy', 'true' ); }
		// Rendered while closed (prefetch / sessionStorage): the recommendation slot only fills while open.
		if ( cart && C.rec ) { loadRec( view() ); }
		// The cart is fresh (prefetched a moment ago or just changed by an add): show it, no second request.
		if ( ! pending && ! ( cart && ! inflight && Date.now() - fetchedAt < 2500 ) ) { getCart().catch( function ( e ) { toast( errMsg( e ) ); } ); }
		emit( 'gtsc:open' );
	}
	function close() {
		if ( ! isOpen ) { return; }
		isOpen = false;
		commitRemove();
		root.classList.remove( 'is-open' );
		panel.style.transform = '';
		$$( '.gtsc-btn' ).forEach( function ( b ) { b.setAttribute( 'aria-expanded', 'false' ); } );
		setTimeout( function () {
			if ( isOpen ) { return; }
			root.hidden = true;
			de.classList.remove( 'gtsc-lock' );
		}, RM.matches || C.anim === 'none' ? 0 : 320 );
		if ( lastFocus && lastFocus.focus ) { lastFocus.focus( { preventScroll: true } ); }
		emit( 'gtsc:close' );
		if ( dirty && C.isCart ) { location.reload(); }
	}

	/* ---------- swipe to close ---------- */
	function swipe() {
		var x0 = 0, y0 = 0, t0 = 0, dx = 0, active = false, horiz = null;
		var dir = root.getAttribute( 'data-side' ) === 'left' ? -1 : 1;
		panel.addEventListener( 'touchstart', function ( e ) {
			if ( e.touches.length !== 1 || e.target.closest( 'input,textarea,select' ) ) { return; }
			x0 = e.touches[ 0 ].clientX; y0 = e.touches[ 0 ].clientY; t0 = Date.now(); dx = 0; active = true; horiz = null;
		}, { passive: true } );
		panel.addEventListener( 'touchmove', function ( e ) {
			if ( ! active ) { return; }
			var mx = e.touches[ 0 ].clientX - x0;
			var my = e.touches[ 0 ].clientY - y0;
			if ( horiz === null && ( Math.abs( mx ) > 8 || Math.abs( my ) > 8 ) ) { horiz = Math.abs( mx ) > Math.abs( my ); }
			if ( ! horiz ) { return; }
			dx = Math.max( 0, mx * dir );
			panel.style.transition = 'none';
			panel.style.transform = 'translateX(' + ( dx * dir ) + 'px)';
		}, { passive: true } );
		panel.addEventListener( 'touchend', function () {
			if ( ! active ) { return; }
			active = false;
			panel.style.transition = '';
			var vel = dx / Math.max( 1, Date.now() - t0 );
			if ( dx > 90 || ( dx > 30 && vel > 0.5 ) ) { close(); } else { panel.style.transform = ''; }
		} );
	}

	/* ---------- add to cart sources ---------- */
	var freshAt = 0;
	function afterAdd() {
		// The add already returned the cart (GTSC.add / pending open): no second round trip.
		if ( Date.now() - freshAt < 2500 ) {
			if ( C.afterAdd === 'open' && ! C.isCart && ! isOpen ) { open( true ); }
			return Promise.resolve();
		}
		return getCart().then( function () {
			bump();
			if ( C.afterAdd === 'open' && ! C.isCart ) { open(); } else if ( C.afterAdd !== 'none' ) { announce( T.added ); }
		} ).catch( function () {} );
	}
	var KNOWN = /^(quantity(\[\d+\])?|add-to-cart|product_id|variation_id|attribute_.+)$/;
	var IGNORE = /^(_|gtm|wpnonce|woocommerce-|wc-|nonce)/i;
	var IGNORE_X = ( C.ignoreFields || [] ).map( function ( p ) { try { return new RegExp( p ); } catch ( e ) { return null; } } ).filter( Boolean );
	function ignoredName( k ) {
		return IGNORE.test( k ) || IGNORE_X.some( function ( r ) { return r.test( k ); } );
	}
	function isBuyNow( sub ) {
		return !! sub && ( sub.hasAttribute( 'data-gtsc-buy-now' ) || ( !! sub.name && ( C.buyNow || [] ).indexOf( sub.name ) > -1 ) );
	}
	/*
	 * Reads the product form like WooCommerce would on submit and maps it to a Store API add-item body:
	 * { id, quantity, variation: [ { attribute, value } ] }. Works with custom pickers (radios,
	 * swatches) as long as they end up in form fields named attribute_*. Returns null when the
	 * form carries data the Store API cannot take (visible fields from add-on plugins, files, or a
	 * submit button whose name the server may act on).
	 */
	function readForm( f, sub ) {
		var fd = new FormData( f );
		var buy = isBuyNow( sub );
		if ( sub && sub.name ) {
			if ( ! buy && ! KNOWN.test( sub.name ) && ! ignoredName( sub.name ) ) { return null; }
			if ( buy ) { fd.delete( sub.name ); } else if ( ! fd.has( sub.name ) ) { fd.append( sub.name, sub.value ); }
		}
		var visible = {};
		Array.prototype.forEach.call( f.elements, function ( el ) {
			if ( ! el.name || el.type === 'hidden' || el.type === 'submit' || el.type === 'button' ) { return; }
			if ( el.hasAttribute( 'data-gtsc-ignore' ) || ( el.closest && el.closest( '[data-gtsc-ignore]' ) ) ) { fd.delete( el.name ); return; }
			visible[ el.name ] = 1;
		} );
		var ok = true, attrs = {}, qty = 0;
		fd.forEach( function ( val, k ) {
			if ( typeof val !== 'string' ) { if ( val && val.size ) { ok = false; } return; }
			if ( k.indexOf( 'attribute_' ) === 0 ) {
				if ( val !== '' ) { attrs[ k ] = val; }
			} else if ( /^quantity/.test( k ) ) {
				qty = qty || num( val );
			} else if ( ! KNOWN.test( k ) && ! ignoredName( k ) && visible[ k ] && val !== '' ) {
				ok = false; // a visible add-on field: let WooCommerce handle it
			}
		} );
		if ( ! ok ) { return null; }
		var isVar = f.matches( '.variations_form' ) || !! Object.keys( attrs ).length;
		var vid = num( fd.get( 'variation_id' ) );
		if ( isVar && ! vid ) { vid = findVariation( f, attrs ); }
		var id = vid || num( fd.get( 'add-to-cart' ) ) || num( fd.get( 'product_id' ) ) || ( sub && sub.name === 'add-to-cart' ? num( sub.value ) : 0 ) || num( f.getAttribute( 'data-product_id' ) );
		if ( ! id || ( f.matches( '.variations_form' ) && ! vid ) ) { return null; }
		var body = { id: id, quantity: qty || 1 };
		var variation = Object.keys( attrs ).map( function ( k ) { return { attribute: k.replace( /^attribute_/, '' ), value: attrs[ k ] }; } );
		if ( variation.length ) { body.variation = variation; }
		return body;
	}
	// Variation id from the form's data-product_variations when a custom picker did not set variation_id.
	function findVariation( f, attrs ) {
		var list;
		try { list = JSON.parse( f.getAttribute( 'data-product_variations' ) || '[]' ); } catch ( e ) { return 0; }
		if ( ! Array.isArray( list ) ) { return 0; }
		var hit = list.filter( function ( v ) {
			var a = v.attributes || {};
			return Object.keys( a ).every( function ( k ) { return a[ k ] === '' ? !! attrs[ k ] : attrs[ k ] === a[ k ]; } );
		} );
		return hit.length === 1 && hit[ 0 ].is_purchasable !== false && hit[ 0 ].is_in_stock !== false ? num( hit[ 0 ].variation_id ) : 0;
	}
	// Inline, announced error next to the add-to-cart button (instead of reloading the page).
	function formError( f, btn, msg ) {
		var el = $( '.gtsc-atc-err', f );
		if ( ! el ) {
			el = d.createElement( 'p' );
			el.className = 'gtsc-atc-err';
			el.setAttribute( 'role', 'alert' );
			el.setAttribute( 'aria-live', 'assertive' );
			el.setAttribute( 'dir', 'auto' );
			var anchor = ( btn && btn.parentNode && f.contains( btn ) ) ? btn : null;
			var last = anchor && $$( '[type="submit"]', anchor.parentNode ).pop();
			if ( last ) { last.parentNode.insertBefore( el, last.nextSibling ); } else { f.appendChild( el ); }
		}
		el.textContent = msg || '';
		el.hidden = ! msg;
	}
	function interceptForm( e ) {
		var f = e.target;
		if ( ! C.intercept || C.isCart || e.defaultPrevented || ! f.matches || ! f.matches( 'form.cart' ) || f.matches( '.grouped_form' ) || f.getAttribute( 'data-gtsc-skip' ) ) { return; }
		var sub = ( e.submitter && e.submitter.form === f ) ? e.submitter : null;
		var body = readForm( f, sub );
		if ( ! body ) { return; }
		e.preventDefault();
		var buy = isBuyNow( sub );
		var btn = sub || $( '.single_add_to_cart_button', f ) || $( '[type="submit"]', f );
		if ( btn ) {
			if ( btn.disabled ) { return; }
			btn.classList.add( 'loading' );
			btn.disabled = true;
			btn.setAttribute( 'aria-busy', 'true' );
		}
		formError( f, btn, '' );
		var id = body.id;
		var opened = ! buy && C.afterAdd === 'open' && ! isOpen;
		if ( opened ) { open( true ); }
		var done = function () { if ( btn ) { btn.classList.remove( 'loading' ); btn.disabled = false; btn.removeAttribute( 'aria-busy' ); } };
		post( 'add-item', body ).then( function ( c ) {
			if ( buy ) {
				writeCount( num( c && c.items_count ) );
				emit( 'gtsc:added', { id: id, cart: c, buyNow: true } );
				location.href = C.checkoutUrl;
				return;
			}
			freshAt = Date.now();
			setCart( c );
			bump();
			done();
			if ( btn ) { btn.classList.add( 'added' ); }
			emit( 'gtsc:added', { id: id, cart: c } );
			if ( window.jQuery ) { window.jQuery( d.body ).trigger( 'gtsc_added_to_cart', [ id ] ); }
			if ( C.afterAdd === 'open' ) { open(); } else if ( C.afterAdd !== 'none' ) { announce( T.added ); }
		} ).catch( function ( x ) {
			if ( itemsEl ) { itemsEl.removeAttribute( 'aria-busy' ); }
			if ( opened && isOpen ) { close(); }
			// Stock, validation or network error: show it next to the button.
			done();
			formError( f, btn, errMsg( x ) );
			emit( 'gtsc:add-error', { id: id, error: x } );
		} );
	}
	/*
	 * Add one item through the Store API and show the drawer at once (before the request returns).
	 * Used by themes' own "add to cart" buttons on product cards. Resolves with the cart.
	 */
	function addItem( body ) {
		init();
		var show = C.afterAdd === 'open' && ! C.isCart;
		var opened = show && ! isOpen;
		if ( show ) { open( true ); }
		return post( 'add-item', body ).then( function ( c ) {
			freshAt = Date.now();
			setCart( c );
			bump();
			emit( 'gtsc:added', { id: body.id, cart: c } );
			if ( ! show && C.afterAdd !== 'none' ) { announce( T.added ); }
			return c;
		} ).catch( function ( x ) {
			if ( itemsEl ) { itemsEl.removeAttribute( 'aria-busy' ); }
			if ( opened && isOpen ) { close(); }
			throw x;
		} );
	}
	var jqBound = false;
	function bindJq() {
		if ( jqBound || ! window.jQuery ) { return; }
		jqBound = true;
		// WooCommerce's AJAX loop buttons: open the drawer on click, fill it when the add returns.
		window.jQuery( d.body ).on( 'adding_to_cart', function () { if ( C.afterAdd === 'open' && ! C.isCart ) { open( true ); } } );
		window.jQuery( d.body ).on( 'added_to_cart', afterAdd ).on( 'removed_from_cart updated_cart_totals', function () {
			cart = null;
			try { localStorage.removeItem( 'gtsc_n' ); } catch ( e ) {}
		} );
	}

	/* ---------- coupon ---------- */
	function buildCoupon() {
		if ( ! C.coupons ) { return; }
		couponEl = $( '[data-gtsc-coupon]', root );
		couponEl.className = 'gtsc-coupon';
		couponEl.innerHTML = '<div class="gtsc-chips"></div><button type="button" class="gtsc-ctog" aria-expanded="false" aria-controls="gtsc-cform">' + ico( 'tag', 16 ) + '<span>' + esc( T.coupon ) + '</span></button>' +
			'<form id="gtsc-cform" class="gtsc-cform" hidden novalidate><input type="text" name="code" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="' + esc( T.couponPh ) + '" aria-label="' + esc( T.couponPh ) + '"><button type="submit">' + esc( T.apply ) + '</button><p class="gtsc-cerr" role="alert" hidden></p></form>';
		var tog = $( '.gtsc-ctog', couponEl );
		var form = $( 'form', couponEl );
		var err = $( '.gtsc-cerr', couponEl );
		tog.addEventListener( 'click', function () {
			var openNow = form.hidden;
			form.hidden = ! openNow;
			tog.setAttribute( 'aria-expanded', String( openNow ) );
			if ( openNow ) { form.code.focus(); }
		} );
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var code = form.code.value.trim();
			if ( ! code ) { return; }
			err.hidden = true;
			form.classList.add( 'is-busy' );
			post( 'apply-coupon', { code: code } ).then( function ( c ) {
				form.code.value = '';
				dirty = true;
				setCart( c );
				announce( T.apply + ': ' + code );
			} ).catch( function ( x ) {
				err.textContent = errMsg( x );
				err.hidden = false;
			} ).then( function () { form.classList.remove( 'is-busy' ); } );
		} );
		couponEl.addEventListener( 'click', function ( e ) {
			var chip = e.target.closest( '.gtsc-chip' );
			if ( ! chip ) { return; }
			dirty = true;
			post( 'remove-coupon', { code: chip.getAttribute( 'data-code' ) } ).then( setCart ).catch( function ( x ) { toast( errMsg( x ) ); } );
		} );
	}

	/* ---------- empty the cart (two taps) ---------- */
	var clearArmed = 0;
	function clearCart( btn ) {
		if ( ! cart || ! cart.items.length ) { return; }
		if ( ! clearArmed ) {
			btn.textContent = T.clearAsk;
			btn.classList.add( 'is-armed' );
			clearArmed = setTimeout( function () { clearArmed = 0; btn.textContent = T.clear; btn.classList.remove( 'is-armed' ); }, 4000 );
			return;
		}
		clearTimeout( clearArmed );
		clearArmed = 0;
		btn.textContent = T.clear;
		btn.classList.remove( 'is-armed' );
		btn.disabled = true;
		dirty = true;
		var keys = cart.items.map( function ( i ) { return i.key; } );
		keys.reduce( function ( p, k ) {
			return p.then( function () { return post( 'remove-item', { key: k } ); } );
		}, Promise.resolve() ).then( setCart ).then( function () {
			announce( T.cleared );
			panel.focus();
		} ).catch( function ( x ) { toast( errMsg( x ) ); getCart().catch( function () {} ); } ).then( function () { btn.disabled = false; } );
	}

	/* ---------- open on hover (mouse only) ---------- */
	function hover() {
		if ( ! C.hover || ! window.matchMedia || ! window.matchMedia( '(hover: hover) and (pointer: fine)' ).matches ) { return; }
		var t = 0;
		d.addEventListener( 'mouseover', function ( e ) {
			var el = findOpener( e.target );
			if ( ! el || ( root && root.contains( el ) ) || isOpen ) { return; }
			clearTimeout( t );
			t = setTimeout( function () { init(); open(); }, 220 );
			el.addEventListener( 'mouseleave', function () { clearTimeout( t ); }, { once: true } );
		} );
	}
	hover();

	/* ---------- openers (capture phase, works for markup added before or after this script) ---------- */
	function samePage( a, b ) {
		try {
			var x = new URL( a, location.href ), y = new URL( b, location.href );
			var norm = function ( u ) { return u.origin + u.pathname.replace( /\/+$/, '' ) + u.search; };
			return norm( x ) === norm( y );
		} catch ( e ) { return false; }
	}
	function findOpener( t ) {
		if ( ! t || ! t.closest ) { return null; }
		var el = t.closest( '.gtsc-open, a[href="#gtsc-open"]' );
		if ( el ) { return el; }
		if ( ! C.headerLinks || C.isCart ) { return null; }
		var a = t.closest( 'a[href]' );
		if ( a && a.closest( 'header, [role="banner"]' ) && samePage( a.getAttribute( 'href' ), C.cartUrl ) ) { return a; }
		return null;
	}
	function onOpener( e ) {
		if ( e.defaultPrevented || e.button > 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey ) { return; }
		var el = findOpener( e.target );
		if ( ! el ) { return; }
		init();
		if ( ! root || root.contains( el ) ) { return; }
		e.preventDefault();
		e.stopPropagation();
		open();
	}
	d.addEventListener( 'click', onOpener, true );
	[ 'pointerover', 'touchstart', 'focusin' ].forEach( function ( ev ) { d.addEventListener( ev, prefetch, { passive: true, capture: true } ); } );

	/* ---------- instant drawer: last known cart from this tab, then a quiet refresh when the browser is idle ---------- */
	function warm() {
		var n = readCount();
		if ( ! n ) {
			try { sessionStorage.removeItem( 'gtsc_c' ); } catch ( e ) {}
			return;
		}
		if ( ! cart ) {
			try {
				var s = JSON.parse( sessionStorage.getItem( 'gtsc_c' ) || 'null' );
				if ( s && s.c && s.c.items && Date.now() - s.t < 1800000 && lineCount( s.c ) === n ) {
					cart = s.c;
					fetchedAt = 0; // Shown at once, but always refreshed.
					render();
				}
			} catch ( e ) {}
		}
		if ( C.isCart ) { return; }
		var go = function () {
			var idle = window.requestIdleCallback || function ( f ) { return setTimeout( f, 1200 ); };
			idle( function () { if ( ! inflight && ! isOpen && Date.now() - fetchedAt > 15000 ) { getCart().catch( function () {} ); } }, { timeout: 4000 } );
		};
		if ( d.readyState === 'complete' ) { go(); } else { window.addEventListener( 'load', go, { once: true } ); }
	}

	/* ---------- init ---------- */
	var inited = false;
	function init() {
		if ( inited ) { return; }
		root = d.getElementById( 'gtsc-root' );
		if ( root || d.readyState !== 'loading' ) { inited = true; }
		badges( readCount() );
		if ( ! root ) { return; }
		panel = $( '.gtsc-panel', root );
		itemsEl = $( '[data-gtsc-items]', root );
		footEl = $( '[data-gtsc-foot]', root );
		totalsEl = $( '[data-gtsc-totals]', root );
		fsEl = $( '[data-gtsc-fs]', root );
		recEl = $( '[data-gtsc-rec]', root );
		toastEl = $( '[data-gtsc-toast]', root );
		liveEl = $( '[data-gtsc-live]', root );
		coBtn = $( '[data-gtsc-checkout]', root );
		countTxt = $( '[data-gtsc-count-text]', root );
		buildCoupon();
		swipe();
		warm();
		window.addEventListener( 'resize', function () { if ( isOpen ) { fitTrust(); } } );

		d.addEventListener( 'click', function ( e ) {
			var t = e.target;
			if ( ! t.closest ) { return; }
			if ( ! root.contains( t ) ) { return; }
			if ( t.closest( '[data-gtsc-close]' ) ) { close(); return; }
			if ( t.closest( '[data-undo]' ) ) { undo(); return; }
			var clr = t.closest( '[data-gtsc-clear]' );
			if ( clr ) { clearCart( clr ); return; }
			var item = t.closest( '.gtsc-item' );
			if ( item ) {
				var key = item.getAttribute( 'data-key' );
				if ( t.closest( '.gtsc-rm' ) ) { removeItem( key ); return; }
				var act = t.closest( '[data-act]' );
				if ( act ) {
					var inp = $( 'input', item );
					var step = num( inp.step ) || 1;
					var q = num( inp.value ) + ( act.getAttribute( 'data-act' ) === 'inc' ? step : -step );
					setQty( key, Math.min( num( inp.max ) || 9999, q ) );
				}
				return;
			}
			var radd = t.closest( 'button.gtsc-rec-add' );
			if ( radd ) {
				radd.disabled = true;
				post( 'add-item', { id: num( radd.getAttribute( 'data-id' ) ), quantity: 1 } ).then( function ( c ) {
					dirty = true;
					setCart( c );
					announce( T.added );
				} ).catch( function ( x ) { radd.disabled = false; toast( errMsg( x ) ); } );
				return;
			}
			if ( t.closest( '[data-gtsc-checkout]' ) && pending ) {
				e.preventDefault();
				commitRemove().then( function () { location.href = coBtn.href; } );
			}
		} );
		root.addEventListener( 'change', function ( e ) {
			var inp = e.target;
			var item = inp.closest && inp.closest( '.gtsc-item' );
			if ( item && inp.type === 'number' ) {
				setQty( item.getAttribute( 'data-key' ), Math.min( num( inp.max ) || 9999, Math.max( 0, num( inp.value ) ) ) );
			}
		} );
		root.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' ) { e.preventDefault(); close(); return; }
			if ( e.key === 'Enter' && e.target.type === 'number' ) { e.preventDefault(); e.target.blur(); return; }
			if ( e.key !== 'Tab' ) { return; }
			var f = focusables();
			if ( ! f.length ) { e.preventDefault(); return; }
			var first = f[ 0 ], last = f[ f.length - 1 ];
			if ( e.shiftKey && ( d.activeElement === first || d.activeElement === panel ) ) { e.preventDefault(); last.focus(); }
			else if ( ! e.shiftKey && d.activeElement === last ) { e.preventDefault(); first.focus(); }
		} );
		d.addEventListener( 'submit', interceptForm );
		d.addEventListener( 'gtsc:open-request', open );
		if ( d.body ) { d.body.addEventListener( 'wc-blocks_added_to_cart', afterAdd ); }
		bindJq();
		window.addEventListener( 'load', bindJq );
		window.addEventListener( 'pagehide', function () { commitRemove(); } );
		window.addEventListener( 'pageshow', function ( e ) { if ( e.persisted ) { badges( readCount() ); } } );
		gtscDodgeBind( function () { var f = d.querySelectorAll( '.gtsc-fab' ); for ( var k = 0; k < f.length; k++ ) { gtscDodge( f[ k ], null, [ '.storefront-handheld-footer-bar', '.gta11y-trigger' ] ); } } );
	}

	/* Lift this floating launcher above other launchers or theme bars that share its corner (Go Top plugins, Storefront mobile bar). */
	function gtscDodge( el, box, before ) {
		if ( ! el || ! window.getComputedStyle ) { return; }
		var prev = el.getAttribute( 'data-gotop-lift' ) || '0';
		el.style.translate = '';
		var r = ( box || el ).getBoundingClientRect(), shift = 0, pass, i, j, list, q, cs, need;
		if ( r.width ) {
			for ( pass = 0; pass < 4; pass++ ) {
				need = shift;
				for ( i = 0; i < before.length; i++ ) {
					list = document.querySelectorAll( before[ i ] );
					for ( j = 0; j < list.length; j++ ) {
						if ( el.contains( list[ j ] ) || list[ j ].contains( el ) ) { continue; }
						cs = window.getComputedStyle( list[ j ] );
						if ( cs.display === 'none' || cs.visibility === 'hidden' || cs.opacity === '0' ) { continue; }
						q = list[ j ].getBoundingClientRect();
						if ( q.width && q.height && q.left < r.right && r.left < q.right && q.top < r.bottom - need && r.top - need < q.bottom ) {
							need = Math.max( need, r.bottom - q.top + 12 );
						}
					}
				}
				if ( need === shift ) { break; }
				shift = need;
			}
		}
		shift = String( Math.ceil( shift ) );
		el.style.translate = shift !== '0' ? '0 -' + shift + 'px' : '';
		el.setAttribute( 'data-gotop-lift', shift );
		if ( shift !== prev ) {
			try { document.dispatchEvent( new CustomEvent( 'gotop:float' ) ); } catch ( x ) {}
		}
	}
	function gtscDodgeBind( fn ) {
		// A theme that lays the floating launchers out itself (html[data-gotop-fixed]) owns their positions: nothing moves at run time.
		if ( document.documentElement.hasAttribute( 'data-gotop-fixed' ) ) { return; }
		var t, t2;
		// Run again once entry animations of the other launchers have settled.
		function later() { clearTimeout( t ); clearTimeout( t2 ); t = setTimeout( fn, 60 ); t2 = setTimeout( fn, 700 ); }
		document.addEventListener( 'gotop:float', later );
		window.addEventListener( 'resize', later );
		window.addEventListener( 'load', later );
		document.addEventListener( 'animationend', function ( e ) { if ( e.target && e.target.matches && e.target.matches( '.gtsc-fab,.gtch,.gtch-btn,.hrtl-float,.rv-float,.gta11y-trigger' ) ) { later(); } } );
		document.addEventListener( 'transitionend', function ( e ) { if ( e.target && e.target.matches && e.target.matches( '.gtsc-fab,.gtch,.gtch-btn,.hrtl-float,.rv-float,.gta11y-trigger' ) ) { later(); } } );
		later();
	}

	window.GTSC = {
		open: function () { open(); },
		close: close,
		add: addItem,
		refresh: getCart,
		getCart: function () { return cart; },
		_findOpener: findOpener,
		addFilter: function ( name, fn ) { ( filters[ name ] = filters[ name ] || [] ).push( fn ); }
	};

	/* Replay a click captured before this script ran (see the inline head snippet). */
	function replay() {
		var q = window.gtscQ;
		window.gtscQ = null;
		if ( window.gtscQh ) { d.removeEventListener( 'click', window.gtscQh, true ); window.gtscQh = null; }
		if ( q && q.isConnected ) { setTimeout( function () { q.click(); }, 0 ); }
	}
	if ( d.readyState === 'loading' ) {
		d.addEventListener( 'DOMContentLoaded', function () { init(); replay(); } );
	} else {
		init();
		replay();
	}
}() );
