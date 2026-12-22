<?php
/**
 * Design & Texts integration (shared Go Top module).
 *
 * Colors, sizes, positions and texts that already exist in gtsc_settings are
 * read and written in place, so existing option names keep working.
 *
 * @package GT_Side_Cart
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers Cartwing with Cartwing_GTD.
 */
class GTSC_Design {

	/**
	 * Hooks.
	 */
	public static function init() {
		$s = array( GTSC_Settings::OPTION );
		Cartwing_GTD::register(
			array(
				'id'            => 'gtsc',
				'name'          => __( 'Cartwing', 'cartwing' ),
				'menu_title'    => __( 'Cartwing design', 'cartwing' ),
				'option'        => 'gtsc_design',
				'icon_url'      => GTSC_URL . 'assets/admin/icon.svg',
				'back_url'      => admin_url( 'admin.php?page=gt-side-cart' ),
				'nav'     => array( 'main' => 'gt-side-cart' ),
				'capability'    => GTSC_Admin::capability(),
				'preview_urls'  => array( __CLASS__, 'preview_urls' ),
				'preview_click' => '.gtsc-fab, .gtsc-open',
				'scope'         => ':root,.gtsc,.gtsc-btn',
				'hide'          => '.gtsc-fab,.gtsc,.gtsc-btn',
				'map'           => array(
					'primary'      => array( '--gtsc-accent' ),
					'on_primary'   => array( '--gtsc-on-accent' ),
					'background'   => array( '--gtsc-surface' ),
					'text'         => array( '--gtsc-text' ),
					'accent'       => array( '--gtsc-progress', '--gtsc-badge-bg' ),
					'muted'        => array( '--gtsc-muted' ),
					'border'       => array( '--gtsc-line' ),
					'radius'       => array( '--gtsc-radius' ),
					'heading_size' => array( '--gtsc-title-size' ),
					'font_size'    => array( '--gtsc-name-size', '--gtsc-price-size', '--gtsc-totals-size' ),
				),
				'apply'         => array(
					'font_family' => 'html body .gtsc,html body .gtsc-btn,html body .gtsc .gtsc-title{font-family:{v}}',
					'shadow'      => 'html body .gtsc .gtsc-panel,html body .gtsc-fab{box-shadow:{v}}',
					'spacing'     => 'html body .gtsc{--gtsc-pad:calc(20px * {v});--gtsc-gap:calc(16px * {v})}',
				),
				'store'         => array(
					'primary'      => array( $s[0], 'accent' ),
					'on_primary'   => array( $s[0], 'accent_text' ),
					'background'   => array( $s[0], 'surface' ),
					'text'         => array( $s[0], 'text' ),
					'accent'       => array( $s[0], 'c_progress' ),
					'muted'        => array( $s[0], 'c_muted' ),
					'border'       => array( $s[0], 'c_line' ),
					'radius'       => array( $s[0], 'radius' ),
					'heading_size' => array( $s[0], 'title_size' ),
				),
				'defaults'      => array(
					'primary'    => '#111111',
					'on_primary' => '#ffffff',
					'background' => '#ffffff',
					'text'       => '#1d1d1f',
				),
				'layouts'       => array( __CLASS__, 'layouts' ),
				'components'    => array( __CLASS__, 'components' ),
				'strings'       => array( __CLASS__, 'strings' ),
			)
		);
		add_action( 'cartwing_gtd_preview_gtsc', array( 'GTSC_Settings', 'flush' ) );
	}

	/**
	 * Pages for the live preview.
	 *
	 * @return array
	 */
	public static function preview_urls() {
		$urls = array( __( 'Shop page', 'cartwing' ) => wc_get_page_permalink( 'shop' ) );
		$p    = wc_get_products( array( 'limit' => 1, 'status' => 'publish', 'orderby' => 'date', 'return' => 'ids' ) );
		if ( $p ) {
			$urls[ __( 'A product page', 'cartwing' ) ] = get_permalink( $p[0] );
		}
		$urls[ __( 'Home page', 'cartwing' ) ] = home_url( '/' );
		return $urls;
	}

	/**
	 * Positioned parts.
	 *
	 * @return array
	 */
	public static function components() {
		$f = GTSC_Settings::fields();
		$s = GTSC_Settings::OPTION;
		return array(
			'fab'    => array(
				'label'            => __( 'Floating cart button', 'cartwing' ),
				'help'             => __( 'The round button that stays in a corner of the screen.', 'cartwing' ),
				'selector'         => 'html body .gtsc-fab',
				'positions'        => $f['fab_position']['choices'],
				'position_store'   => array( $s, 'fab_position' ),
				'position_default' => 'auto',
				'x_store'          => array( $s, 'fab_offset_x' ),
				'x_default'        => 20,
				'x_var'            => '--gtsc-fab-x',
				'y_store'          => array( $s, 'fab_offset_y' ),
				'y_default'        => 20,
				'y_var'            => '--gtsc-fab-y',
			),
			'drawer' => array(
				'label'            => __( 'Cart drawer', 'cartwing' ),
				'selector'         => 'html body .gtsc',
				'positions'        => $f['side']['choices'],
				'position_store'   => array( $s, 'side' ),
				'position_default' => 'auto',
			),
		);
	}

	/**
	 * Every front-end string: the texts already in gtsc_settings plus the
	 * screen-reader and helper texts that used to be fixed.
	 *
	 * @return array
	 */
	public static function strings() {
		$out  = array();
		$secs = GTSC_Settings::sections();
		foreach ( GTSC_Settings::fields() as $key => $f ) {
			if ( empty( $f['i18n'] ) ) {
				continue;
			}
			$out[ $key ] = array(
				'label'   => $f['label'],
				'default' => $f['default'],
				'group'   => isset( $secs[ $f['section'] ] ) ? $secs[ $f['section'] ] : '',
				'help'    => isset( $f['desc'] ) ? $f['desc'] : '',
				'store'   => array( GTSC_Settings::OPTION, $key ),
			);
		}
		$g = __( 'Screen reader and small texts', 'cartwing' );
		$x = array(
			/* translators: %s: price */
			'from'       => array( __( 'Price "from" text', 'cartwing' ), __( 'From %s', 'cartwing' ), __( '%s is the price.', 'cartwing' ) ),
			/* translators: %s: product name */
			'removeItem' => array( __( 'Remove button (read aloud)', 'cartwing' ), __( 'Remove %s from cart', 'cartwing' ), __( '%s is the product name.', 'cartwing' ) ),
			'qty'        => array( __( 'Quantity label', 'cartwing' ), __( 'Quantity', 'cartwing' ), '' ),
			'inc'        => array( __( 'Plus button (read aloud)', 'cartwing' ), __( 'Increase quantity', 'cartwing' ), '' ),
			'dec'        => array( __( 'Minus button (read aloud)', 'cartwing' ), __( 'Decrease quantity', 'cartwing' ), '' ),
			/* translators: %s: price of one item */
			'each'       => array( __( 'Unit price', 'cartwing' ), __( '%s each', 'cartwing' ), __( '%s is the price of one item.', 'cartwing' ) ),
			/* translators: %s: coupon code */
			'removeCpn'  => array( __( 'Remove coupon (read aloud)', 'cartwing' ), __( 'Remove coupon %s', 'cartwing' ), __( '%s is the coupon code.', 'cartwing' ) ),
			/* translators: %d: number of items */
			'count'      => array( __( 'Cart button (read aloud)', 'cartwing' ), __( 'Cart, %d items', 'cartwing' ), __( '%d is the number of items.', 'cartwing' ) ),
			/* translators: %d: quantity */
			'qtyNow'     => array( __( 'Quantity changed (read aloud)', 'cartwing' ), __( 'Quantity updated to %d', 'cartwing' ), '' ),
			'loading'    => array( __( 'Loading message', 'cartwing' ), __( 'Loading your cart', 'cartwing' ), '' ),
			/* translators: %d: number of payment methods not shown */
			'more'       => array( __( 'More payment methods', 'cartwing' ), __( '%d more payment methods', 'cartwing' ), '' ),
			'cleared'    => array( __( 'Cart emptied message', 'cartwing' ), __( 'Your cart is now empty', 'cartwing' ), '' ),
			'applePay'   => array( __( 'Apple Pay button (screen readers)', 'cartwing' ), __( 'Pay with Apple Pay', 'cartwing' ), '' ),
			'googlePay'  => array( __( 'Google Pay button (screen readers)', 'cartwing' ), __( 'Pay with Google Pay', 'cartwing' ), '' ),
			'expressOr'  => array( __( 'Divider under the express buttons', 'cartwing' ), __( 'or pay with card', 'cartwing' ), '' ),
		);
		foreach ( $x as $k => $row ) {
			$out[ 'sr_' . $k ] = array( 'label' => $row[0], 'default' => $row[1], 'help' => $row[2], 'group' => $g );
		}
		return $out;
	}

	/**
	 * A module string by key (with the original default as a safety net).
	 *
	 * @param string $key      Key without the sr_ prefix.
	 * @param string $fallback Default.
	 * @return string
	 */
	public static function sr( $key, $fallback ) {
		return class_exists( 'Cartwing_GTD' ) ? Cartwing_GTD::str( 'gtsc', 'sr_' . $key, $fallback ) : $fallback;
	}

	/**
	 * Current layout template.
	 *
	 * @return string
	 */
	public static function layout() {
		if ( class_exists( 'Cartwing_GTD' ) && method_exists( 'Cartwing_GTD', 'layout' ) ) {
			return Cartwing_GTD::layout( 'gtsc', 'drawer' );
		}
		$o = get_option( 'gtsc_design', array() );
		$l = isset( $o['tokens']['layout'] ) ? sanitize_key( $o['tokens']['layout'] ) : '';
		return in_array( $l, array( 'drawer', 'floating', 'sheet', 'modal', 'dropdown' ), true ) ? $l : 'drawer';
	}

	/**
	 * Layout templates with small wireframe drawings.
	 *
	 * @return array
	 */
	public static function layouts() {
		$page = '<rect x="0" y="0" width="160" height="100" fill="#ece8e0"/><rect x="10" y="10" width="70" height="6" rx="3" fill="#d6d0c4"/><rect x="10" y="24" width="50" height="40" rx="4" fill="#ddd7cb"/>';
		$row  = static function ( $x, $y, $w ) {
			return '<rect x="' . $x . '" y="' . $y . '" width="10" height="10" rx="2" fill="#cfc6b4"/><rect x="' . ( $x + 14 ) . '" y="' . ( $y + 2 ) . '" width="' . ( $w - 14 ) . '" height="3" rx="1.5" fill="#bdb4a2"/><rect x="' . ( $x + 14 ) . '" y="' . ( $y + 7 ) . '" width="' . ( ( $w - 14 ) / 2 ) . '" height="2" rx="1" fill="#d6d0c4"/>';
		};
		$svg  = static function ( $inner ) {
			return '<svg viewBox="0 0 160 100" width="160" height="100">' . $inner . '</svg>';
		};
		return array(
			'drawer'   => array(
				'label' => __( 'Side drawer', 'cartwing' ),
				'help'  => __( 'Full-height panel that slides in from the side. The classic.', 'cartwing' ),
				'svg'   => $svg( $page . '<rect x="0" y="0" width="160" height="100" fill="#000" opacity=".25"/><rect x="100" y="0" width="60" height="100" fill="#fff"/>' . $row( 106, 14, 48 ) . $row( 106, 30, 48 ) . '<rect x="106" y="84" width="48" height="10" rx="3" fill="#1c1915"/>' ),
			),
			'floating' => array(
				'label' => __( 'Floating card', 'cartwing' ),
				'help'  => __( 'A rounded card that floats above the page with space around it.', 'cartwing' ),
				'svg'   => $svg( $page . '<rect x="0" y="0" width="160" height="100" fill="#000" opacity=".12"/><rect x="96" y="6" width="58" height="88" rx="8" fill="#fff"/>' . $row( 102, 18, 46 ) . $row( 102, 34, 46 ) . '<rect x="100" y="66" width="50" height="24" rx="5" fill="#f4f1eb"/><rect x="104" y="78" width="42" height="8" rx="3" fill="#1c1915"/>' ),
			),
			'sheet'    => array(
				'label' => __( 'Bottom sheet', 'cartwing' ),
				'help'  => __( 'Rises from the bottom like an app. Products sit in two columns on wide screens.', 'cartwing' ),
				'svg'   => $svg( $page . '<rect x="0" y="0" width="160" height="100" fill="#000" opacity=".25"/><rect x="20" y="38" width="120" height="62" rx="8" fill="#fff"/><rect x="72" y="42" width="16" height="3" rx="1.5" fill="#d6d0c4"/>' . $row( 28, 52, 50 ) . $row( 84, 52, 50 ) . $row( 28, 68, 50 ) . '<rect x="84" y="84" width="50" height="10" rx="3" fill="#1c1915"/>' ),
			),
			'modal'    => array(
				'label' => __( 'Centered popup', 'cartwing' ),
				'help'  => __( 'A popup in the middle of the screen: products on one side, order summary on the other.', 'cartwing' ),
				'svg'   => $svg( $page . '<rect x="0" y="0" width="160" height="100" fill="#000" opacity=".3"/><rect x="18" y="14" width="124" height="72" rx="6" fill="#fff"/><rect x="96" y="22" width="46" height="64" fill="#f4f1eb"/>' . $row( 24, 26, 66 ) . $row( 24, 42, 66 ) . $row( 24, 58, 66 ) . '<rect x="102" y="30" width="34" height="3" rx="1.5" fill="#bdb4a2"/><rect x="102" y="38" width="34" height="3" rx="1.5" fill="#d6d0c4"/><rect x="102" y="70" width="34" height="10" rx="3" fill="#1c1915"/>' ),
			),
			'dropdown' => array(
				'label' => __( 'Mini cart dropdown', 'cartwing' ),
				'help'  => __( 'A compact card under the header. The page is not dimmed, good for quick checks.', 'cartwing' ),
				'svg'   => $svg( $page . '<rect x="0" y="0" width="160" height="14" fill="#fff"/><circle cx="146" cy="7" r="4" fill="#1c1915"/><rect x="96" y="18" width="58" height="56" rx="5" fill="#fff" stroke="#e2dcd1"/>' . $row( 101, 24, 48 ) . $row( 101, 40, 48 ) . '<rect x="101" y="58" width="48" height="10" rx="3" fill="#1c1915"/>' ),
			),
		);
	}
}
