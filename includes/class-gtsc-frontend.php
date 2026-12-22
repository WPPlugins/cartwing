<?php
/**
 * Front end: assets, drawer shell, floating button and shortcode.
 *
 * The drawer is rendered empty and cache-safe. Cart data is loaded by JavaScript
 * from the WooCommerce Store API only when the drawer opens or after an add to cart.
 *
 * @package GT_Side_Cart
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front end.
 */
class GTSC_Frontend {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
		add_action( 'wp_footer', array( __CLASS__, 'render' ), 20 );
		add_shortcode( 'gt_side_cart_button', array( __CLASS__, 'shortcode' ) );
		add_filter( 'wp_nav_menu_items', array( __CLASS__, 'menu_item' ), 20, 2 );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::store_api_image();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'store_api_image' ) );
		}
		add_action( 'woocommerce_set_cart_cookies', array( __CLASS__, 'count_cookie' ) );
		add_action( 'woocommerce_cart_emptied', array( __CLASS__, 'clear_count_cookie' ) );
		add_action( 'woocommerce_update_options_shipping', array( __CLASS__, 'clear_threshold' ) );
		add_action( 'woocommerce_shipping_zone_method_added', array( __CLASS__, 'clear_threshold' ) );
		add_action( 'woocommerce_shipping_zone_method_deleted', array( __CLASS__, 'clear_threshold' ) );
		add_action( 'woocommerce_shipping_zone_method_status_toggled', array( __CLASS__, 'clear_threshold' ) );
	}

	/**
	 * Fallback thumbnail for cart items with no media-library image (image-by-URL plugins, external CDNs).
	 * Read from the product's rendered image, so any plugin that filters it is respected.
	 */
	public static function store_api_image() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) || ! class_exists( '\\Automattic\\WooCommerce\\StoreApi\\Schemas\\V1\\CartItemSchema' ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema::IDENTIFIER,
				'namespace'       => 'gtsc',
				'data_callback'   => function ( $item ) {
					$p = isset( $item['data'] ) ? $item['data'] : null;
					if ( ! $p || ! is_object( $p ) || $p->get_image_id() ) {
						return array( 'img' => '' );
					}
					$parent = $p->get_parent_id() ? wc_get_product( $p->get_parent_id() ) : null;
					$html   = ( $parent ? $parent : $p )->get_image( 'woocommerce_thumbnail' );
					return array( 'img' => preg_match( '/\\ssrc=["\']([^"\']+)/', $html, $m ) && false === strpos( $m[1], 'placeholder' ) ? esc_url_raw( $m[1] ) : '' );
				},
				'schema_callback' => function () {
					return array( 'img' => array( 'type' => 'string', 'context' => array( 'view', 'edit' ), 'readonly' => true ) );
				},
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/**
	 * Whether the side cart should load on this request.
	 *
	 * @return bool
	 */
	public static function should_load() {
		$o    = GTSC_Settings::get();
		$load = ! empty( $o['enabled'] ) && ! is_admin() && function_exists( 'WC' ) && ! wp_doing_ajax();
		if ( $load && function_exists( 'is_checkout' ) && is_checkout() ) {
			$load = false;
		}
		if ( $load && did_action( 'wp' ) && ! Cartwing_GTD::visible( 'gtsc' ) ) {
			$load = false;
		}
		if ( $load && '' !== (string) $o['off_pages'] && did_action( 'wp' ) && is_singular() ) {
			$off  = array_filter( array_map( 'absint', explode( ',', (string) $o['off_pages'] ) ) );
			$load = ! in_array( (int) get_queried_object_id(), $off, true );
		}
		/**
		 * Filters whether the side cart loads on the current page.
		 *
		 * @param bool $load Load or not.
		 */
		return (bool) apply_filters( 'gtsc_should_load', $load );
	}

	/**
	 * Current cart item count, safe when the cart is not loaded (REST, 404, cron).
	 *
	 * @return int
	 */
	public static function cart_count() {
		if ( ! function_exists( 'WC' ) || ! WC() || null === WC()->cart ) {
			return 0;
		}
		$o = GTSC_Settings::get();
		return 'lines' === $o['count_type'] ? count( WC()->cart->get_cart() ) : (int) WC()->cart->get_cart_contents_count();
	}

	/**
	 * Keeps a small count cookie in sync for classic (page reload) add to cart flows.
	 * The value is a hint only; the drawer always reads the real cart from the Store API.
	 *
	 * @param bool $set Whether WooCommerce is setting (true) or clearing (false) its cookies.
	 */
	public static function count_cookie( $set = true ) {
		if ( headers_sent() ) {
			return;
		}
		$count = $set ? self::cart_count() : 0;
		wc_setcookie( 'gtsc_n', (string) $count, time() + DAY_IN_SECONDS * 7, is_ssl(), false );
	}

	/**
	 * Clears the count cookie.
	 */
	public static function clear_count_cookie() {
		if ( ! headers_sent() ) {
			wc_setcookie( 'gtsc_n', '0', time() + DAY_IN_SECONDS * 7, is_ssl(), false );
		}
	}

	/**
	 * Clears the cached free shipping threshold.
	 */
	public static function clear_threshold() {
		delete_transient( 'gtsc_fs_threshold' );
	}

	/**
	 * Lowest "minimum order amount" of all enabled free shipping methods.
	 *
	 * @return float 0 when none.
	 */
	public static function detect_free_shipping() {
		$cached = get_transient( 'gtsc_fs_threshold' );
		if ( false !== $cached ) {
			return (float) $cached;
		}
		$min = 0.0;
		if ( class_exists( 'WC_Shipping_Zones' ) ) {
			$zones   = WC_Shipping_Zones::get_zones();
			$zones[] = array( 'zone_id' => 0 );
			foreach ( $zones as $z ) {
				$zone = WC_Shipping_Zones::get_zone( isset( $z['zone_id'] ) ? (int) $z['zone_id'] : 0 );
				if ( ! $zone ) {
					continue;
				}
				foreach ( $zone->get_shipping_methods( true ) as $method ) {
					if ( 'free_shipping' !== $method->id ) {
						continue;
					}
					$requires = $method->get_option( 'requires' );
					$amount   = (float) $method->get_option( 'min_amount' );
					if ( $amount > 0 && in_array( $requires, array( 'min_amount', 'either', 'both' ), true ) ) {
						$min = ( 0.0 === $min ) ? $amount : min( $min, $amount );
					}
				}
			}
		}
		set_transient( 'gtsc_fs_threshold', (string) $min, DAY_IN_SECONDS );
		return $min;
	}

	/**
	 * The icon set: one drawing language on a 24 px grid, 1.5 px stroke, round caps and joins.
	 * Add-ons can add or replace icons with the gtsc_icons filter (inner SVG markup).
	 *
	 * @return array Icon name => inner SVG markup.
	 */
	public static function icons() {
		$icons = array(
			'bag'    => '<path d="M5.6 8.25h12.8l-.86 10.9a1.75 1.75 0 0 1-1.75 1.6H8.2a1.75 1.75 0 0 1-1.74-1.6L5.6 8.25Z"/><path d="M9 10.5V7a3 3 0 0 1 6 0v3.5"/>',
			'cart'   => '<path d="M2.75 3.75h1.9c.36 0 .67.25.74.6l2.06 10.1c.1.47.5.8.98.8h8.3c.46 0 .86-.3.97-.76l1.55-6.24H5.6"/><circle cx="9.25" cy="19.5" r="1.25"/><circle cx="16.75" cy="19.5" r="1.25"/>',
			'basket' => '<path d="M3.75 9.75h16.5l-1.5 8.85a1.75 1.75 0 0 1-1.73 1.4H6.98a1.75 1.75 0 0 1-1.73-1.4L3.75 9.75Z"/><path d="m8.25 9.75 3.75-5.5 3.75 5.5M9.75 13.5v3M14.25 13.5v3"/>',
			'close'  => '<path d="m6.75 6.75 10.5 10.5M17.25 6.75 6.75 17.25"/>',
			'trash'  => '<path d="M4.75 6.75h14.5M9.75 6.75v-1.5a1 1 0 0 1 1-1h2.5a1 1 0 0 1 1 1v1.5M6.5 6.75l.78 11.7a1.75 1.75 0 0 0 1.75 1.55h5.94a1.75 1.75 0 0 0 1.75-1.55l.78-11.7M10.25 10.75v5.5M13.75 10.75v5.5"/>',
			'lock'   => '<rect x="5.25" y="10.25" width="13.5" height="10" rx="2.25"/><path d="M8.25 10.25V7.75a3.75 3.75 0 0 1 7.5 0v2.5M12 14.25v2"/>',
			'plus'   => '<path d="M12 6.75v10.5M6.75 12h10.5"/>',
			'minus'  => '<path d="M6.75 12h10.5"/>',
			'tag'    => '<path d="M3.75 11.6V5.25c0-.83.67-1.5 1.5-1.5h6.35c.4 0 .78.16 1.06.44l7.15 7.15c.59.59.59 1.54 0 2.12l-6.35 6.35c-.58.59-1.53.59-2.12 0L4.19 12.66a1.5 1.5 0 0 1-.44-1.06Z"/><circle cx="8.25" cy="8.25" r="1.25"/>',
			'truck'  => '<path d="M14.25 16.75V6.25a1 1 0 0 0-1-1h-8.5a1 1 0 0 0-1 1v9.5a1 1 0 0 0 1 1h.75M14.25 8.75h3.1c.3 0 .58.13.77.36l2.4 2.88c.15.18.23.4.23.64v3.12a1 1 0 0 1-1 1h-.5M9.75 16.75h4.5"/><circle cx="7.5" cy="16.75" r="1.75"/><circle cx="16.5" cy="16.75" r="1.75"/>',
			'check'  => '<path d="m5.75 12.5 4 4 8.5-9"/>',
			'gift'   => '<rect x="4.25" y="8.25" width="15.5" height="4" rx="1"/><path d="M5.75 12.25v7a1 1 0 0 0 1 1h10.5a1 1 0 0 0 1-1v-7M12 8.25v12M12 8.25S10.9 4 8.6 4a2.1 2.1 0 0 0 0 4.25H12Zm0 0S13.1 4 15.4 4a2.1 2.1 0 0 1 0 4.25H12Z"/>',
		);
		return (array) apply_filters( 'gtsc_icons', $icons );
	}

	/**
	 * SVG that points at a sprite symbol.
	 *
	 * @param string $name Icon name.
	 * @param int    $size Pixel size.
	 * @return string
	 */
	public static function icon( $name, $size = 24 ) {
		$all  = self::icons();
		$name = isset( $all[ $name ] ) ? $name : 'bag';
		return '<svg class="gtsc-ico gtsc-ico--' . esc_attr( $name ) . '" width="' . (int) $size . '" height="' . (int) $size . '" aria-hidden="true" focusable="false"><use href="#gtsc-i-' . esc_attr( $name ) . '"/></svg>';
	}

	/**
	 * Self-contained SVG (no sprite), for places outside the page sprite such as the block editor.
	 *
	 * @param string $name Icon name.
	 * @param int    $size Pixel size.
	 * @return string
	 */
	public static function icon_inline( $name, $size = 24 ) {
		$all = self::icons();
		$p   = isset( $all[ $name ] ) ? $all[ $name ] : $all['bag'];
		return '<svg class="gtsc-ico" viewBox="0 0 24 24" width="' . (int) $size . '" height="' . (int) $size . '" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . wp_kses( $p, self::svg_kses() ) . '</svg>';
	}

	/**
	 * Hidden SVG sprite with every icon, printed once in the footer.
	 *
	 * @return string
	 */
	/**
	 * Give every SVG shape an explicit closing tag. Some WordPress versions and
	 * HTML optimizers drop the self-closing slash, and then the shapes nest
	 * inside each other and the icon renders only partly.
	 *
	 * @param string $svg Sanitized SVG markup.
	 * @return string
	 */
	private static function close_shapes( $svg ) {
		$svg = preg_replace( '#</(path|circle|rect|line|polyline|polygon|ellipse)>#i', '', $svg );
		return preg_replace( '#<(path|circle|rect|line|polyline|polygon|ellipse)\b([^>]*?)\s*/?>#i', '<$1$2></$1>', $svg );
	}

	public static function sprite() {
		$out = '<svg xmlns="http://www.w3.org/2000/svg" class="gtsc-sprite" width="0" height="0" aria-hidden="true" focusable="false" style="position:absolute;width:0;height:0;overflow:hidden">';
		foreach ( self::icons() as $name => $inner ) {
			$out .= '<symbol id="gtsc-i-' . esc_attr( $name ) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">' . self::close_shapes( wp_kses( $inner, self::svg_kses() ) ) . '</symbol>';
		}
		return $out . '</svg>';
	}

	/**
	 * Payment method badges for the trust row.
	 *
	 * @param array $keys Selected icon keys.
	 * @return string
	 */
	public static function payment_badges( $keys ) {
		$all   = GTSC_Settings::payment_icons();
		$marks = include GTSC_DIR . 'includes/payment-marks.php';
		$keys  = array_values(
			array_filter(
				(array) $keys,
				static function ( $k ) use ( $all ) {
					return isset( $all[ $k ] );
				}
			)
		);
		/**
		 * Filters the payment method keys shown in the drawer trust row (e.g. to hide a method the store does not accept).
		 *
		 * @param string[] $keys Keys, in display order.
		 */
		$keys  = array_values( (array) apply_filters( 'gtsc_payment_badge_keys', $keys ) );
		$max   = 5;
		$out   = '';
		foreach ( $keys as $i => $k ) {
			$html = isset( $marks[ $k ] ) ? $marks[ $k ] : esc_html( $all[ $k ] );
			/**
			 * Filters the inner HTML of one payment badge in the drawer trust row, so a theme can
			 * show its own artwork. Returned HTML is passed through wp_kses with SVG tags allowed.
			 *
			 * @param string $html       Default inner HTML (the bundled brand mark).
			 * @param string $method_key Payment method key (visa, mastercard, amex, diners, paypal, ...).
			 */
			$custom = (string) apply_filters( 'gtsc_trust_badge_html', $html, $k );
			if ( $custom !== $html ) {
				$html = wp_kses( $custom, self::svg_kses() );
			}
			$out .= '<span class="gtsc-pay gtsc-pay--' . esc_attr( $k ) . ' is-icon" data-key="' . esc_attr( $k ) . '" role="img" aria-label="' . esc_attr( $all[ $k ] ) . '"' . ( $i >= $max ? ' hidden' : '' ) . '>' . $html . '</span>';
		}
		$extra = count( $keys ) - $max;
		$out  .= '<span class="gtsc-pay gtsc-pay-more" dir="ltr" data-gtsc-more' . ( $extra > 0 ? '' : ' hidden' ) . '>+' . max( 0, $extra ) . '</span>';
		return $out;
	}

	/**
	 * Allowed tags for custom trust badge HTML (inline SVG icons).
	 *
	 * @return array
	 */
	private static function svg_kses() {
		$common = array( 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'transform' => true, 'class' => true, 'opacity' => true, 'fill-rule' => true, 'clip-rule' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true );
		$tags   = array(
			'svg'      => array( 'xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'role' => true, 'aria-label' => true, 'aria-hidden' => true, 'focusable' => true ),
			'g'        => array(),
			'path'     => array( 'd' => true ),
			'rect'     => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ),
			'circle'   => array( 'cx' => true, 'cy' => true, 'r' => true ),
			'ellipse'  => array( 'cx' => true, 'cy' => true, 'rx' => true, 'ry' => true ),
			'polygon'  => array( 'points' => true ),
			'title'    => array(),
			'img'      => array( 'src' => true, 'alt' => true, 'width' => true, 'height' => true ),
			'span'     => array( 'class' => true ),
			'text'     => array( 'x' => true, 'y' => true, 'text-anchor' => true, 'font-family' => true, 'font-size' => true, 'font-weight' => true, 'letter-spacing' => true ),
		);
		$tags['svg']['x'] = true;
		$tags['svg']['y'] = true;
		foreach ( $tags as $t => $a ) {
			$tags[ $t ] = array_merge( $common, $a );
		}
		return (array) apply_filters( 'gtsc_trust_badge_kses', $tags );
	}

	/**
	 * Physical side (left/right) of the floating button.
	 *
	 * @param array  $o    Settings.
	 * @param string $side Drawer side (left/right).
	 * @return string
	 */
	private static function fab_side( $o, $side ) {
		switch ( $o['fab_position'] ) {
			case 'bottom-left':
				return 'left';
			case 'bottom-right':
				return 'right';
			case 'opposite':
				return 'left' === $side ? 'right' : 'left';
			default:
				return $side;
		}
	}

	/**
	 * Drawer side after resolving "auto".
	 *
	 * @param array $o Settings.
	 * @return string left|right
	 */
	private static function drawer_side( $o ) {
		return 'auto' === $o['side'] ? ( is_rtl() ? 'left' : 'right' ) : $o['side'];
	}

	/**
	 * Whether the floating button is hidden on this page.
	 *
	 * @return bool
	 */
	private static function fab_hidden_here() {
		$o = GTSC_Settings::get();
		if ( empty( $o['fab'] ) || ( function_exists( 'is_cart' ) && is_cart() ) ) {
			return true;
		}
		$ids = array_filter( array_map( 'absint', explode( ',', (string) $o['fab_hide_pages'] ) ) );
		if ( $ids && is_singular() && in_array( (int) get_queried_object_id(), $ids, true ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Tiny head snippet: a shopper who taps "add to cart" / the cart button before the
	 * (deferred) side cart script has run is not lost. The click is held and replayed
	 * the moment the script is ready, so the drawer still opens at once.
	 */
	public static function early_capture() {
		$sel = (string) apply_filters( 'gtsc_capture_selector', '.ajax_add_to_cart,.gtsc-btn,[data-gtsc-open],[data-gtsc-capture]' );
		wp_register_script( 'gtsc-early', false, array(), GTSC_VERSION, array( 'in_footer' => false ) );
		wp_enqueue_script( 'gtsc-early' );
		wp_add_inline_script( 'gtsc-early', '(function(d,w){var S=' . wp_json_encode( $sel ) . ';w.gtscQh=function(e){if(w.GTSC||!e.isTrusted||!e.target.closest)return;var t=e.target.closest(S);if(!t)return;e.preventDefault();e.stopImmediatePropagation();w.gtscQ=t;};d.addEventListener("click",w.gtscQh,true);})(document,window);' );
	}

	/**
	 * Enqueues assets on front end pages only.
	 */
	public static function assets() {
		if ( ! self::should_load() ) {
			return;
		}
		$o = GTSC_Settings::get();

		if ( ! empty( $o['disable_fragments'] ) ) {
			wp_dequeue_script( 'wc-cart-fragments' );
		}

		wp_enqueue_style( 'gt-side-cart', GTSC_URL . 'assets/gt-side-cart.css', array(), GTSC_VERSION );
		wp_add_inline_style( 'gt-side-cart', self::inline_css( $o ) );

		self::early_capture();
		wp_enqueue_script( 'gt-side-cart', GTSC_URL . 'assets/gt-side-cart.js', array(), GTSC_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );

		$threshold = 0.0;
		if ( ! empty( $o['fs_enabled'] ) ) {
			$threshold = ( 'manual' === $o['fs_source'] ) ? (float) $o['fs_amount'] : self::detect_free_shipping();
		}

		$side = self::drawer_side( $o );

		$config = array(
			'api'        => esc_url_raw( rest_url( 'wc/store/v1/' ) ),
			'recApi'     => esc_url_raw( rest_url( 'gtsc/v1/recommendations' ) ),
			'nonce'      => wp_create_nonce( 'wc_store_api' ), // Store API nonce: the first change (qty, remove, coupon) needs no extra GET; a stale one is retried by the script.
			'cartUrl'    => esc_url_raw( wc_get_cart_url() ),
			'checkoutUrl'=> esc_url_raw( wc_get_checkout_url() ),
			'shopUrl'    => esc_url_raw( '' !== $o['empty_url'] ? $o['empty_url'] : wc_get_page_permalink( 'shop' ) ),
			'side'       => $side,
			'headerLinks'=> (int) $o['header_links'],
			'subtotal'   => (int) $o['show_subtotal'],
			'countType'  => $o['count_type'],
			'hover'      => (int) $o['open_hover'],
			'overlayClose' => (int) $o['close_overlay'],
			'reverse'    => (int) $o['reverse_items'],
			'img'        => (int) $o['show_img'],
			'imgSize'    => (int) $o['img_size'],
			'link'       => (int) $o['link_items'],
			'meta'       => (int) $o['show_meta'],
			'price'      => (int) $o['show_price'],
			'unitPrice'  => (int) $o['show_unit_price'],
			'qtyCtl'     => (int) $o['show_qty'],
			'rm'         => ! empty( $o['show_remove'] ) ? $o['remove_style'] : '',
			'emptyIcon'  => (int) $o['empty_icon'],
			'emptyBtn'   => (int) $o['empty_btn'],
			'icon'       => $o['icon'],
			'anim'       => $o['animation'],
			/**
			 * Filters a dictionary of variation texts shown in the drawer: raw text => display text.
			 * Matches whole attribute values (or the whole joined line), e.g.
			 * 'Eau De Toilette Spray 50 ml' => '50 ml · EDT'.
			 *
			 * @param array $labels Raw => pretty.
			 */
			'varLabels'  => (object) array_map( 'wp_strip_all_tags', array_filter( (array) apply_filters( 'gtsc_variation_labels', array() ), 'is_string' ) ),
			'afterAdd'   => $o['after_add'],
			'intercept'  => (int) $o['intercept_forms'],
			/**
			 * Filters regular expressions (JS syntax, no delimiters) for form field names the
			 * add-to-cart interception treats as UI-only and ignores, e.g. radio tiles of a
			 * custom variation picker that mirror a hidden attribute_* select.
			 *
			 * @param string[] $patterns Patterns.
			 */
			'ignoreFields' => array_values( array_filter( (array) apply_filters( 'gtsc_ignore_fields', array( '^sizely-' ) ), 'is_string' ) ),
			/**
			 * Filters submit button names that mean "buy now": the product is added through the
			 * Store API and the visitor is sent to the checkout instead of opening the drawer.
			 * Buttons with a data-gtsc-buy-now attribute count too.
			 *
			 * @param string[] $names Submit button names.
			 */
			'buyNow'     => array_values( array_filter( (array) apply_filters( 'gtsc_buy_now_names', array() ), 'is_string' ) ),
			'hideEmpty'  => (int) $o['fab_hide_empty'],
			'isCart'     => ( function_exists( 'is_cart' ) && is_cart() ) ? 1 : 0,
			'coupons'    => ( ! empty( $o['show_coupon'] ) && wc_coupons_enabled() ) ? 1 : 0,
			'discount'   => (int) $o['show_discount'],
			'shipping'   => (int) $o['show_shipping'],
			'shipMode'   => $o['shipping_mode'],
			'shipNoAddr' => (int) $o['shipping_hide_noad'],
			'shipItem'   => (int) $o['shipping_as_item'],
			'tax'        => (int) $o['show_tax'],
			'fees'       => (int) $o['show_fees'],
			'incTax'     => ( 'incl' === get_option( 'woocommerce_tax_display_cart' ) ) ? 1 : 0,
			'coTotal'    => (int) $o['checkout_total'],
			'fs'         => $threshold > 0 ? (float) $threshold : 0,
			'rec'        => (int) $o['rec_enabled'],
			'recCount'   => max( 1, min( 6, (int) $o['rec_count'] ) ),
			'tiers'      => ! empty( $o['rw_enabled'] ) ? GTSC_Rewards::front_tiers() : array(),
			'express'    => ( ! empty( $o['express'] ) && GTSC_Rewards::express_available() ) ? 1 : 0,
			'layout'     => GTSC_Design::layout(),
			't'          => array(
				'title'      => $o['title'],
				'empty'      => $o['empty_text'],
				'emptySub'   => $o['empty_sub'],
				'emptyCta'   => $o['empty_cta'],
				'subtotal'   => $o['subtotal_label'],
				'discount'   => $o['discount_label'],
				'shipping'   => $o['shipping_label'],
				'shipText'   => $o['shipping_text'],
				'shipNote'   => $o['shipping_note'],
				'free'       => $o['free_label'],
				/* translators: %s: price */
				'from'       => GTSC_Design::sr( 'from', __( 'From %s', 'cartwing' ) ),
				'tax'        => $o['tax_label'],
				'checkout'   => $o['checkout_label'],
				'fsText'     => $o['fs_text'],
				'fsDone'     => $o['fs_done_text'],
				'rwText'     => $o['rw_text'],
				'rwDone'     => $o['rw_done_text'],
				'gift'       => $o['rw_gift_note'],
				'applePay'   => GTSC_Design::sr( 'applePay', __( 'Pay with Apple Pay', 'cartwing' ) ),
				'googlePay'  => GTSC_Design::sr( 'googlePay', __( 'Pay with Google Pay', 'cartwing' ) ),
				'expressOr'  => GTSC_Design::sr( 'expressOr', __( 'or pay with card', 'cartwing' ) ),
				'recTitle'   => $o['rec_title'],
				'add'        => $o['rec_add'],
				'view'       => $o['rec_view'],
				'removed'    => $o['removed_text'],
				'undo'       => $o['undo_label'],
				'remove'     => $o['remove_label'],
				/* translators: %s: product name */
				'removeItem' => GTSC_Design::sr( 'removeItem', __( 'Remove %s from cart', 'cartwing' ) ),
				'qty'        => GTSC_Design::sr( 'qty', __( 'Quantity', 'cartwing' ) ),
				'inc'        => GTSC_Design::sr( 'inc', __( 'Increase quantity', 'cartwing' ) ),
				'dec'        => GTSC_Design::sr( 'dec', __( 'Decrease quantity', 'cartwing' ) ),
				/* translators: %s: price of one item */
				'each'       => GTSC_Design::sr( 'each', __( '%s each', 'cartwing' ) ),
				'coupon'     => $o['coupon_label'],
				'couponPh'   => $o['coupon_ph'],
				'apply'      => $o['apply_label'],
				/* translators: %s: coupon code */
				'removeCpn'  => GTSC_Design::sr( 'removeCpn', __( 'Remove coupon %s', 'cartwing' ) ),
				'error'      => $o['error_text'],
				'added'      => $o['added_text'],
				/* translators: %d: number of items */
				'count'      => GTSC_Design::sr( 'count', __( 'Cart, %d items', 'cartwing' ) ),
				/* translators: %d: quantity */
				'qtyNow'     => GTSC_Design::sr( 'qtyNow', __( 'Quantity updated to %d', 'cartwing' ) ),
				'loading'    => GTSC_Design::sr( 'loading', __( 'Loading your cart', 'cartwing' ) ),
				/* translators: %d: number of payment methods not shown */
				'more'       => GTSC_Design::sr( 'more', __( '%d more payment methods', 'cartwing' ) ),
				'clear'      => $o['clear_label'],
				'clearAsk'   => $o['clear_confirm'],
				'cleared'    => GTSC_Design::sr( 'cleared', __( 'Your cart is now empty', 'cartwing' ) ),
			),
		);

		/**
		 * Filters the front end configuration passed to JavaScript.
		 *
		 * @param array $config Config.
		 * @param array $o      Settings.
		 */
		$config = apply_filters( 'gtsc_frontend_config', $config, $o );

		wp_add_inline_script( 'gt-side-cart', 'window.gtscConfig=' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * Inline CSS custom properties from the settings (plus the shop's custom CSS).
	 *
	 * @param array $o Settings.
	 * @return string
	 */
	public static function inline_css( $o ) {
		$st   = GTSC_Settings::style( $o );
		$ov   = sanitize_hex_color( (string) $o['overlay'] );
		$ov   = $ov ? $ov : '#000000';
		$rgb  = sscanf( strlen( $ov ) === 4 ? '#' . $ov[1] . $ov[1] . $ov[2] . $ov[2] . $ov[3] . $ov[3] : $ov, '#%02x%02x%02x' );
		$vars = array(
			'--gtsc-accent'   => sanitize_hex_color( (string) $o['accent'] ),
			'--gtsc-on-accent' => sanitize_hex_color( (string) $o['accent_text'] ),
			'--gtsc-surface'  => sanitize_hex_color( (string) $o['surface'] ),
			'--gtsc-text'     => sanitize_hex_color( (string) $o['text'] ),
			'--gtsc-overlay'  => sprintf( 'rgba(%d,%d,%d,%s)', $rgb[0], $rgb[1], $rgb[2], number_format( max( 0, min( 90, (int) $o['overlay_opacity'] ) ) / 100, 2, '.', '' ) ),
			'--gtsc-radius'   => (int) $st['radius'] . 'px',
			'--gtsc-width'    => (int) $o['width'] . 'px',
			'--gtsc-fab-x'    => (int) $o['fab_offset_x'] . 'px',
			'--gtsc-fab-y'    => (int) $o['fab_offset_y'] . 'px',
			'--gtsc-fab-size' => (int) $o['fab_size'] . 'px',
			'--gtsc-img'      => (int) $o['img_size'] . 'px',
			'--gtsc-co-size'  => max( 10, (int) $o['checkout_font_size'] ) . 'px',
		);
		$css = '';
		foreach ( $vars as $k => $v ) {
			if ( '' !== (string) $v && 'px' !== (string) $v ) {
				$css .= $k . ':' . $v . ';';
			}
		}
		$over = '';
		foreach ( GTSC_Settings::color_vars() as $key => $var ) {
			$c = isset( $o[ $key ] ) ? sanitize_hex_color( (string) $o[ $key ] ) : '';
			if ( $c ) {
				$over .= $var . ':' . $c . ';';
			}
		}
		foreach ( GTSC_Settings::size_vars() as $key => $var ) {
			if ( isset( $o[ $key ] ) && '' !== (string) $o[ $key ] ) {
				$over .= $var . ':' . (int) $o[ $key ] . 'px;';
			}
		}
		// Overrides go on the components too, where the derived defaults are declared.
		$out = ':root{' . $css . '}' . ( $over ? ':root,.gtsc,.gtsc-btn{' . $over . '}' : '' );
		return $out;
	}

	/**
	 * Cart button markup used by the floating button and the shortcode.
	 *
	 * @param string $class Extra classes.
	 * @return string
	 */
	public static function button( $class = '', $args = array() ) {
		$o    = GTSC_Settings::get();
		$args = wp_parse_args( $args, array( 'icon' => $o['icon'], 'label' => '', 'count' => 'none' !== $o['count_type'] ) );
		$lbl  = '' !== $args['label'] ? '<span class="gtsc-btn-label" dir="auto">' . esc_html( $args['label'] ) . '</span>' : '';
		return '<button type="button" class="gtsc-open gtsc-btn ' . esc_attr( $class ) . ( $lbl ? ' has-label' : '' ) . '" aria-haspopup="dialog" aria-controls="gtsc-drawer" aria-expanded="false" aria-label="' . esc_attr( $o['title'] ) . '">'
			. self::icon( $args['icon'] )
			. $lbl
			. ( $args['count'] ? '<span class="gtsc-count" data-gtsc-count hidden>0</span>' : '' ) . '</button>';
	}

	/**
	 * [gt_side_cart_button] shortcode. Attributes: icon (bag|cart|basket), label (text), count (yes|no).
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts = array() ) {
		if ( ! self::should_load() ) {
			return '';
		}
		$o    = GTSC_Settings::get();
		$atts = shortcode_atts( array( 'icon' => $o['icon'], 'label' => '', 'count' => 'none' === $o['count_type'] ? 'no' : 'yes' ), (array) $atts, 'gt_side_cart_button' );
		return self::button(
			'gtsc-btn--inline',
			array(
				'icon'  => sanitize_key( $atts['icon'] ),
				'label' => sanitize_text_field( $atts['label'] ),
				'count' => ! in_array( strtolower( (string) $atts['count'] ), array( 'no', '0', 'false' ), true ),
			)
		);
	}

	/**
	 * Adds the cart button to the chosen menu location.
	 *
	 * @param string   $items Menu HTML.
	 * @param stdClass $args  Menu args.
	 * @return string
	 */
	public static function menu_item( $items, $args ) {
		$o = GTSC_Settings::get();
		if ( empty( $o['menu_location'] ) || empty( $args->theme_location ) || $args->theme_location !== $o['menu_location'] || ! self::should_load() ) {
			return $items;
		}
		return $items . '<li class="menu-item gtsc-menu-item">' . self::button( 'gtsc-btn--inline' ) . '</li>';
	}

	/**
	 * Registers the "Side cart button" block (server rendered, same output as the shortcode).
	 */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script( 'gtsc-block', GTSC_URL . 'assets/block.js', array( 'wp-blocks', 'wp-element', 'wp-i18n', 'wp-block-editor', 'wp-components' ), GTSC_VERSION, true );
		wp_set_script_translations( 'gtsc-block', 'cartwing' );
		register_block_type(
			'gt-side-cart/cart-button',
			array(
				'api_version'     => 3,
				'title'           => __( 'Side cart button', 'cartwing' ),
				'category'        => 'woocommerce',
				'icon'            => 'cart',
				'editor_script'   => 'gtsc-block',
				'attributes'      => array(
					'icon'  => array( 'type' => 'string', 'default' => '' ),
					'label' => array( 'type' => 'string', 'default' => '' ),
				),
				'render_callback' => static function ( $attr ) {
					$a = array( 'label' => isset( $attr['label'] ) ? $attr['label'] : '' );
					if ( ! empty( $attr['icon'] ) ) {
						$a['icon'] = $attr['icon'];
					}
					return self::shortcode( $a );
				},
			)
		);
	}

	/**
	 * Prints the drawer shell and the floating button.
	 */
	public static function render() {
		if ( ! self::should_load() ) {
			return;
		}
		$o    = GTSC_Settings::get();
		$side = self::drawer_side( $o );
		$st   = GTSC_Settings::style( $o );

		echo self::sprite(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped, kses-filtered parts.

		if ( ! self::fab_hidden_here() ) {
			$cls  = 'gtsc-fab gtsc-fab--' . self::fab_side( $o, $side ) . ' gtsc-fab--' . sanitize_html_class( $o['fab_shape'] );
			$cls .= empty( $o['fab_mobile'] ) ? ' gtsc-hide-m' : '';
			$cls .= empty( $o['fab_desktop'] ) ? ' gtsc-hide-d' : '';
			$cls .= ! empty( $o['fab_hide_empty'] ) ? ' gtsc-fab--auto' : '';
			echo self::button( $cls ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().
		}
		self::drawer( $o, $side, $st );
	}

	/**
	 * Prints the drawer shell. Also used by the live preview on the settings screen.
	 *
	 * @param array  $o    Settings.
	 * @param string $side left|right.
	 * @param array  $st   Resolved style (GTSC_Settings::style()).
	 * @param bool   $preview Preview mode (admin): no dialog semantics, starts visible.
	 * @param array  $demo    Preview only: escaped demo markup for 'fs', 'items', 'coupon' and 'totals'.
	 */
	public static function drawer( $o, $side, $st, $preview = false, $demo = array() ) {
		$demo = wp_parse_args( $demo, array( 'fs' => '', 'items' => '', 'coupon' => '', 'totals' => '' ) );
		$attrs = array(
			'data-side'    => $side,
			'data-preset'  => $o['preset'],
			'data-density' => $st['density'],
			'data-head'    => $st['header'],
			'data-shape'   => $st['button'],
			'data-anim'    => $o['animation'],
			'data-img'     => $o['img_shape'],
			'data-fit'     => $o['img_fit'],
			'data-qty'     => $o['qty_style'],
			'data-layout'  => $preview ? 'drawer' : GTSC_Design::layout(),
		);
		$html_attrs = '';
		foreach ( $attrs as $k => $v ) {
			$html_attrs .= ' ' . $k . '="' . esc_attr( $v ) . '"';
		}
		$checkout = $preview ? '#' : wc_get_checkout_url();
		?>
		<div class="gtsc<?php echo $preview ? ' gtsc--preview is-open' : ''; ?>" id="<?php echo $preview ? 'gtsc-preview' : 'gtsc-root'; ?>"<?php echo $html_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?><?php echo $preview ? '' : ' hidden'; ?>>
			<div class="gtsc-backdrop"<?php echo ! empty( $o['close_overlay'] ) ? ' data-gtsc-close' : ''; ?>></div>
			<div class="gtsc-panel" id="<?php echo $preview ? 'gtsc-preview-panel' : 'gtsc-drawer'; ?>"<?php echo $preview ? '' : ' role="dialog" aria-modal="true" aria-labelledby="gtsc-title" tabindex="-1"'; ?>>
				<header class="gtsc-head">
					<h2 class="gtsc-title<?php echo empty( $o['show_title'] ) ? ' gtsc-sr' : ''; ?>" id="<?php echo $preview ? 'gtsc-preview-title' : 'gtsc-title'; ?>" data-pv-show="show_title" data-pv-cls="gtsc-sr">
						<span class="gtsc-head-ico" data-pv-show="show_head_icon"<?php echo empty( $o['show_head_icon'] ) ? ' hidden' : ''; ?>><?php echo self::icon( $o['icon'], 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span data-pv-text="title"><?php echo esc_html( $o['title'] ); ?></span>
						<span class="gtsc-head-count" data-gtsc-count-text data-pv-show="show_head_count"<?php echo empty( $o['show_head_count'] ) ? ' hidden' : ''; ?>><?php echo $preview ? '(2)' : ''; ?></span>
					</h2>
					<?php
					/**
					 * Fires inside the drawer header, before the close button (static, cache-safe markup).
					 */
					do_action( 'gtsc_header_end' );
					?>
					<button type="button" class="gtsc-x" data-gtsc-close aria-label="<?php echo esc_attr( $o['close_label'] ); ?>"><?php echo self::icon( 'close', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
				</header>
				<div class="gtsc-fs" data-gtsc-fs<?php echo $preview ? ' data-pv-show="fs_enabled"' . ( empty( $o['fs_enabled'] ) ? ' hidden' : '' ) : ' hidden'; ?>><?php echo $demo['fs']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped by the admin preview. ?></div>
				<div class="gtsc-body" data-gtsc-body>
					<?php
					/**
					 * Fires before the line items inside the drawer (static, cache-safe markup).
					 */
					do_action( 'gtsc_before_items' );
					?>
					<div class="gtsc-items" data-gtsc-items<?php echo $preview ? '' : ' aria-busy="true"'; ?>><?php echo $demo['items']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped by the admin preview. ?></div>
					<div class="gtsc-after-items">
						<?php
						/**
						 * Fires after the line items inside the drawer (static, cache-safe markup).
						 */
						do_action( 'gtsc_after_items' );
						?>
					</div>
					<div class="gtsc-rec" data-gtsc-rec hidden></div>
				</div>
				<footer class="gtsc-foot" data-gtsc-foot<?php echo $preview ? '' : ' hidden'; ?>>
					<?php
					/**
					 * Fires at the top of the drawer footer, above the coupon field and totals.
					 */
					do_action( 'gtsc_footer_before' );
					?>
					<div data-gtsc-coupon><?php echo $demo['coupon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
					<dl class="gtsc-totals" data-gtsc-totals><?php echo $demo['totals']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dl>
					<?php
					/**
					 * Fires right above the checkout button (for example express payment buttons).
					 */
					do_action( 'gtsc_before_checkout_button' );
					?>
					<div class="gtsc-express" data-gtsc-express hidden></div>
					<a class="gtsc-checkout" data-gtsc-checkout href="<?php echo esc_url( $checkout ); ?>">
						<span class="gtsc-co-ico" data-pv-show="checkout_icon"<?php echo empty( $o['checkout_icon'] ) ? ' hidden' : ''; ?>><?php echo self::icon( 'lock', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span data-gtsc-co-label data-pv-text="checkout_label"><?php echo esc_html( $o['checkout_label'] ); ?></span>
						<span class="gtsc-co-total" data-gtsc-co-total data-pv-show="checkout_total"></span>
					</a>
					<?php
					/**
					 * Fires right below the checkout button.
					 */
					do_action( 'gtsc_after_checkout_button' );
					$links = '';
					if ( ! empty( $o['view_cart'] ) || $preview ) {
						$links .= '<a class="gtsc-link gtsc-viewcart" href="' . esc_url( $preview ? '#' : wc_get_cart_url() ) . '" data-pv-show="view_cart" data-pv-text="view_cart_label"' . ( empty( $o['view_cart'] ) ? ' hidden' : '' ) . '>' . esc_html( $o['view_cart_label'] ) . '</a>';
					}
					if ( ! empty( $o['continue_btn'] ) || $preview ) {
						$cont   = '' !== $o['continue_url'] ? $o['continue_url'] : '';
						$links .= $cont
							? '<a class="gtsc-link gtsc-continue" href="' . esc_url( $cont ) . '" data-pv-show="continue_btn" data-pv-text="continue_label"' . ( empty( $o['continue_btn'] ) ? ' hidden' : '' ) . '>' . esc_html( $o['continue_label'] ) . '</a>'
							: '<button type="button" class="gtsc-link gtsc-continue" data-gtsc-close data-pv-show="continue_btn" data-pv-text="continue_label"' . ( empty( $o['continue_btn'] ) ? ' hidden' : '' ) . '>' . esc_html( $o['continue_label'] ) . '</button>';
					}
					if ( ! empty( $o['clear_btn'] ) || $preview ) {
						$links .= '<button type="button" class="gtsc-link gtsc-clear" data-gtsc-clear data-pv-show="clear_btn" data-pv-text="clear_label"' . ( empty( $o['clear_btn'] ) ? ' hidden' : '' ) . '>' . esc_html( $o['clear_label'] ) . '</button>';
					}
					if ( $links ) {
						echo '<div class="gtsc-links">' . $links . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
					}
					?>
					<?php if ( ! empty( $o['trust'] ) || $preview ) : ?>
						<div class="gtsc-trust" data-gtsc-trust data-pv-show="trust"<?php echo empty( $o['trust'] ) ? ' hidden' : ''; ?>>
							<span class="gtsc-lock" dir="auto"><?php echo self::icon( 'lock', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span data-pv-text="trust_text"><?php echo esc_html( $o['trust_text'] ); ?></span></span>
							<?php echo self::payment_badges( $o['trust_icons'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in payment_badges(). ?>
						</div>
					<?php endif; ?>
					<?php
					/**
					 * Fires at the end of the drawer footer.
					 */
					do_action( 'gtsc_footer_after' );
					?>
				</footer>
				<?php if ( ! $preview ) : ?>
					<div class="gtsc-toast" data-gtsc-toast role="status" hidden></div>
					<div class="gtsc-sr" aria-live="polite" data-gtsc-live></div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
