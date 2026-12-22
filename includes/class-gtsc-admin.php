<?php
/**
 * Settings screen (WooCommerce > Cartwing) with a live preview, import and export.
 *
 * @package GT_Side_Cart
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class GTSC_Admin {

	const CAP = 'manage_woocommerce';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_gtsc_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_gtsc_import', array( __CLASS__, 'import' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( GTSC_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'option_page_capability_gtsc', array( __CLASS__, 'capability' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Assets on the settings screen only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'gt-side-cart' ) ) {
			return;
		}
		GTSC_Admin_UI::enqueue( GTSC_URL . 'assets/admin' );
		wp_enqueue_style( 'gt-side-cart', GTSC_URL . 'assets/gt-side-cart.css', array(), GTSC_VERSION );
		wp_enqueue_style( 'gtsc-admin', GTSC_URL . 'assets/admin/settings.css', array( GTSC_Admin_UI::HANDLE, 'gt-side-cart' ), GTSC_VERSION );
		wp_enqueue_script( 'gtsc-admin', GTSC_URL . 'assets/admin/settings.js', array( GTSC_Admin_UI::HANDLE ), GTSC_VERSION, true );
		$presets = array();
		foreach ( GTSC_Settings::presets() as $id => $p ) {
			$presets[ $id ] = array(
				'radius'  => (int) $p['radius'],
				'density' => $p['density'],
				'header'  => $p['header'],
				'button'  => $p['button'],
			);
		}
		$defaults = array();
		foreach ( GTSC_Settings::fields() as $key => $f ) {
			if ( ! empty( $f['i18n'] ) ) {
				$defaults[ $key ] = $f['default'];
			}
		}
		wp_add_inline_script(
			'gtsc-admin',
			'window.gtscAdmin=' . wp_json_encode(
				array(
					'option'   => GTSC_Settings::OPTION,
					'presets'  => $presets,
					'colors'   => GTSC_Settings::color_vars(),
					'sizes'    => GTSC_Settings::size_vars(),
					'texts'    => $defaults,
					'rtl'      => is_rtl(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Lets shop managers save the settings through options.php.
	 *
	 * @return string
	 */
	public static function capability() {
		return self::CAP;
	}

	/**
	 * Adds the "Settings" link on the plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=gt-side-cart' ) ) . '">' . esc_html__( 'Settings', 'cartwing' ) . '</a>' );
		return $links;
	}

	/**
	 * Registers the submenu page.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Cartwing', 'cartwing' ),
			__( 'Cartwing', 'cartwing' ),
			self::CAP,
			'gt-side-cart',
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Registers the setting.
	 */
	public static function register() {
		register_setting(
			'gtsc',
			GTSC_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'GTSC_Settings', 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Renders one field with the Go Top Admin UI helpers.
	 *
	 * @param string $key   Field key.
	 * @param array  $field Definition.
	 * @param array  $o     Current values (raw, not resolved).
	 */
	private static function field( $key, $field, $o ) {
		$name  = GTSC_Settings::OPTION . '[' . $key . ']';
		$id    = 'gtsc-' . $key;
		$value = isset( $o[ $key ] ) ? $o[ $key ] : '';
		$help  = isset( $field['desc'] ) ? (string) $field['desc'] : '';
		$opts  = array( 'show_if' => empty( $field['show_if'] ) ? '' : GTSC_Settings::OPTION . '[' . strtok( $field['show_if'], '=' ) . ']=' . substr( strstr( $field['show_if'], '=' ), 1 ) );
		$label = $field['label'];
		switch ( $field['type'] ) {
			case 'checkbox':
				GTSC_Admin_UI::toggle( $id, $name, ! empty( $value ), $label, $help, $opts );
				break;
			case 'select':
				if ( isset( $field['ui'] ) && 'seg' === $field['ui'] ) {
					GTSC_Admin_UI::segmented( $id, $name, $value, $field['choices'], $label, $help, $opts );
				} else {
					GTSC_Admin_UI::select( $id, $name, $value, $field['choices'], $label, $help, $opts );
				}
				break;
			case 'number':
				$opts['min']  = isset( $field['min'] ) ? $field['min'] : '';
				$opts['max']  = isset( $field['max'] ) ? $field['max'] : '';
				$opts['step'] = isset( $field['step'] ) ? $field['step'] : 1;
				GTSC_Admin_UI::number( $id, $name, $value, isset( $field['unit'] ) ? $field['unit'] : '', $label, $help, $opts );
				break;
			case 'color':
				if ( empty( $field['optional'] ) ) {
					GTSC_Admin_UI::color( $id, $name, $value, $label, $help, $opts );
				} else {
					$hex  = sanitize_hex_color( (string) $value );
					$html = sprintf(
						'<div class="gta-color gtsc-color-opt"><span class="gta-color__sw%6$s" style="--gta-sw:%3$s"><input type="color" value="%3$s" aria-label="%4$s" data-gta-ignore></span><input class="gta-input" id="%1$s" name="%2$s" value="%5$s" maxlength="7" spellcheck="false" placeholder="%7$s"%8$s><button type="button" class="gta-btn gta-btn--ghost gta-btn--sm" data-gtsc-auto%9$s>%10$s</button></div>',
						esc_attr( $id ),
						esc_attr( $name ),
						esc_attr( $hex ? $hex : '#ffffff' ),
						esc_attr( $label ),
						esc_attr( $hex ? $hex : '' ),
						$hex ? '' : ' is-auto',
						esc_attr__( 'Automatic', 'cartwing' ),
						$help ? ' aria-describedby="' . esc_attr( $id ) . '-h"' : '',
						$hex ? '' : ' hidden',
						esc_html__( 'Use automatic', 'cartwing' )
					);
					GTSC_Admin_UI::row( $id, $label, $help, $html, $opts );
				}
				break;
			case 'multicheck':
				$value = is_array( $value ) ? $value : array();
				$html  = '<input type="hidden" name="' . esc_attr( $name ) . '[]" value=""><div class="gtsc-checks" role="group" aria-labelledby="' . esc_attr( $id ) . '-l">';
				$icons = ! empty( $field['icons'] ) ? (array) $field['icons'] : array();
				foreach ( $field['choices'] as $v => $l ) {
					$html .= sprintf(
						'<label class="gtsc-check%5$s"><input type="checkbox" name="%1$s[]" value="%2$s"%3$s><span>%6$s%4$s</span></label>',
						esc_attr( $name ),
						esc_attr( $v ),
						checked( in_array( $v, $value, true ), true, false ),
						esc_html( $l ),
						isset( $icons[ $v ] ) ? ' gtsc-check--icon' : '',
						isset( $icons[ $v ] ) ? '<i class="gtsc-check__ico" aria-hidden="true">' . $icons[ $v ] . '</i>' : '' // Bundled static SVG.
					);
				}
				GTSC_Admin_UI::row( $id, $label, $help, $html . '</div>', array_merge( $opts, array( 'group' => true ) ) );
				break;
			default:
				$opts['type']        = 'url' === $field['type'] ? 'url' : 'text';
				$opts['placeholder'] = ! empty( $field['i18n'] ) ? $field['default'] : ( isset( $field['placeholder'] ) ? $field['placeholder'] : '' );
				GTSC_Admin_UI::text( $id, $name, $value, $label, $help, $opts );
		}
	}

	/**
	 * Demo cart markup for the live preview (static, escaped).
	 *
	 * @param array $o Settings (resolved).
	 * @return array fs, items, coupon, totals, empty.
	 */
	private static function demo( $o ) {
		$cur   = static function ( $v ) {
			return wp_strip_all_tags( html_entity_decode( wc_price( $v ), ENT_QUOTES, 'UTF-8' ) );
		};
		$i     = static function ( $n, $s ) {
			return GTSC_Frontend::icon( $n, $s );
		};
		$items = array(
			array( __( 'Amber Noir Eau de Parfum', 'cartwing' ), __( '50 ml', 'cartwing' ), 129, 1, '#c8a46a', '#7a5a2b' ),
			array( __( 'Fleur Blanche Body Mist', 'cartwing' ), __( '100 ml', 'cartwing' ), 59.5, 2, '#e8dfe8', '#a18ca5' ),
		);
		$rows  = '';
		foreach ( $items as $n => $it ) {
			$svg   = '<svg viewBox="0 0 72 72" width="72" height="72" aria-hidden="true"><rect width="72" height="72" fill="' . esc_attr( $it[4] ) . '" opacity=".35"/><rect x="28" y="14" width="16" height="10" rx="2" fill="' . esc_attr( $it[5] ) . '"/><rect x="20" y="24" width="32" height="38" rx="5" fill="' . esc_attr( $it[5] ) . '"/></svg>';
			$rm    = '<button type="button" class="gtsc-rm gtsc-rm--trash" data-pv-show="show_remove" data-pv-eq="remove_style=trash" tabindex="-1">' . $i( 'trash', 18 ) . '</button>'
				. '<button type="button" class="gtsc-rm gtsc-rm--x" data-pv-show="show_remove" data-pv-eq="remove_style=x" tabindex="-1">' . $i( 'close', 18 ) . '</button>';
			$rows .= '<div class="gtsc-item" style="--i:' . (int) $n . '">'
				. '<span class="gtsc-img" data-pv-show="show_img">' . $svg . '</span>'
				. '<div class="gtsc-info"><div class="gtsc-top"><span class="gtsc-name">' . esc_html( $it[0] ) . '</span>' . $rm . '</div>'
				. '<div class="gtsc-meta" data-pv-show="show_meta">' . esc_html( $it[1] ) . '</div>'
				. ( $it[3] > 1 ? '<div class="gtsc-meta gtsc-unit" data-pv-show="show_unit_price">' . esc_html( sprintf( /* translators: %s: price of one item */ __( '%s each', 'cartwing' ), $cur( $it[2] ) ) ) . '</div>' : '' )
				. '<div class="gtsc-row"><div class="gtsc-qty" data-pv-show="show_qty"><button type="button" tabindex="-1">' . $i( 'minus', 16 ) . '</button><input type="number" value="' . (int) $it[3] . '" tabindex="-1" aria-label="' . esc_attr__( 'Quantity', 'cartwing' ) . '" readonly data-gta-ignore><button type="button" tabindex="-1">' . $i( 'plus', 16 ) . '</button></div>'
				. '<span class="gtsc-qty-fixed" data-pv-hide="show_qty">&times;&nbsp;' . (int) $it[3] . '</span>'
				. '<span class="gtsc-price" data-pv-show="show_price">' . esc_html( $cur( $it[2] * $it[3] ) ) . '</span></div>'
				. '<button type="button" class="gtsc-rm gtsc-rm--text" data-pv-show="show_remove" data-pv-eq="remove_style=text" tabindex="-1"><span data-pv-text="remove_label">' . esc_html( $o['remove_label'] ) . '</span></button>'
				. '</div></div>';
		}
		$empty  = '<div class="gtsc-empty" data-pv-empty hidden><span class="gtsc-empty-ico" data-pv-show="empty_icon">' . $i( $o['icon'], 28 ) . '</span>'
			. '<p class="gtsc-empty-t" data-pv-text="empty_text">' . esc_html( $o['empty_text'] ) . '</p><p class="gtsc-empty-s" data-pv-text="empty_sub">' . esc_html( $o['empty_sub'] ) . '</p>'
			. '<span class="gtsc-cta" data-pv-show="empty_btn" data-pv-text="empty_cta">' . esc_html( $o['empty_cta'] ) . '</span></div>';
		$tr     = static function ( $key, $label_key, $label, $value, $show, $cls = '' ) {
			return '<div class="gtsc-tr ' . esc_attr( $cls ) . '" data-row="' . esc_attr( $key ) . '" data-pv-show="' . esc_attr( $show ) . '"><dt data-pv-text="' . esc_attr( $label_key ) . '">' . esc_html( $label ) . '</dt><dd>' . $value . '</dd></div>';
		};
		$totals = $tr( 'subtotal', 'subtotal_label', $o['subtotal_label'], esc_html( $cur( 248 ) ), 'show_subtotal' )
			. $tr( 'discount', 'discount_label', $o['discount_label'], esc_html( '-' . $cur( 24.8 ) ), 'show_discount', 'is-discount' )
			. $tr( 'shipping', 'shipping_label', $o['shipping_label'], '<span data-pv-eq="shipping_mode=text" data-pv-text="shipping_text">' . esc_html( $o['shipping_text'] ) . '</span><span data-pv-neq="shipping_mode=text">' . esc_html( $cur( 9.9 ) ) . '</span>', 'show_shipping' )
			. $tr( 'tax', 'tax_label', $o['tax_label'], esc_html( $cur( 36.04 ) ), 'show_tax' );
		$coupon = '<div class="gtsc-coupon" data-pv-show="show_coupon"><span class="gtsc-ctog">' . $i( 'tag', 16 ) . '<span data-pv-text="coupon_label">' . esc_html( $o['coupon_label'] ) . '</span></span></div>';
		$fs     = '<p data-pv-fs>' . esc_html( str_replace( '{remaining}', $cur( 52 ), $o['fs_text'] ) ) . '</p><div class="gtsc-bar" aria-hidden="true"><i style="width:79%"></i></div>';
		return array(
			'fs'     => $fs,
			'items'  => $rows . $empty,
			'coupon' => $coupon,
			'totals' => $totals,
		);
	}

	/**
	 * Prints the live preview.
	 *
	 * @param array $o Settings (resolved).
	 */
	private static function preview( $o ) {
		$st = GTSC_Settings::style( $o );
		echo '<div class="gtsc-pv-tabs gta-seg" role="radiogroup" aria-label="' . esc_attr__( 'Preview state', 'cartwing' ) . '">'
			. '<label><input type="radio" name="gtsc_pv_state" value="full" checked data-gta-ignore><span>' . esc_html__( 'With products', 'cartwing' ) . '</span></label>'
			. '<label><input type="radio" name="gtsc_pv_state" value="empty" data-gta-ignore><span>' . esc_html__( 'No products', 'cartwing' ) . '</span></label></div>';
		echo GTSC_Frontend::sprite(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in sprite().
		echo '<div class="gtsc-pv-wrap" style="' . esc_attr( self::preview_vars( $o ) ) . '">';
		GTSC_Frontend::drawer( $o, 'right', $st, true, self::demo( $o ) );
		echo '<div class="gtsc-pv-fab"><span>' . esc_html__( 'Floating button', 'cartwing' ) . '</span>'
			. '<span class="gtsc-btn gtsc-fab gtsc-pv-fabbtn gtsc-fab--' . esc_attr( $o['fab_shape'] ) . '" data-pv-show="fab">' . GTSC_Frontend::icon( $o['icon'] ) . '<span class="gtsc-count" data-pv-neq="count_type=none">2</span></span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon() escapes.
		echo '</div>';
	}

	/**
	 * Initial CSS variables for the preview (the JS keeps them in sync while editing).
	 *
	 * @param array $o Settings.
	 * @return string
	 */
	private static function preview_vars( $o ) {
		$css = GTSC_Frontend::inline_css( $o );
		preg_match_all( '/(--[a-z0-9-]+):([^;}]+)/', $css, $m, PREG_SET_ORDER );
		$out = '';
		foreach ( $m as $pair ) {
			$out .= $pair[1] . ':' . $pair[2] . ';';
		}
		return $out;
	}

	/**
	 * Renders the settings page.
	 */
	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$saved    = get_option( GTSC_Settings::OPTION, array() );
		$o        = wp_parse_args( is_array( $saved ) ? $saved : array(), GTSC_Settings::defaults() );
		$resolved = GTSC_Settings::get();
		$fields   = GTSC_Settings::fields();
		$help     = GTSC_Settings::section_help();
		$sections = array();
		foreach ( GTSC_Settings::sections() as $sid => $label ) {
			$sections[ 'gtsc-sec-' . $sid ] = $label;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag after a redirect.
		$notice = isset( $_GET['gtsc_msg'] ) ? sanitize_key( wp_unslash( $_GET['gtsc_msg'] ) ) : '';

		echo '<div class="wrap gtsc-admin"><h1 class="screen-reader-text">' . esc_html__( 'Cartwing', 'cartwing' ) . '</h1>';
		if ( 'imported' === $notice ) {
			add_settings_error( 'gtsc', 'imported', __( 'Settings imported.', 'cartwing' ), 'success' );
		} elseif ( 'import_error' === $notice ) {
			add_settings_error( 'gtsc', 'import_error', __( 'The file is not a valid Cartwing settings export.', 'cartwing' ), 'error' );
		}
		GTSC_Admin_UI::open( 'gtsc' );
		GTSC_Admin_UI::header(
			array(
				'icon_url' => GTSC_URL . 'assets/admin/icon.svg',
				'name'     => __( 'Cartwing', 'cartwing' ),
				'version'  => GTSC_VERSION,
				'active'   => ! empty( $o['enabled'] ),
				'actions'  => array( array( __( 'Design & Texts', 'cartwing' ), Cartwing_GTD::page_url( 'gtsc' ) ), array( __( 'Visit store', 'cartwing' ), wc_get_page_permalink( 'shop' ) ) ),
			)
		);
		GTSC_Admin_UI::layout_open( $sections, true );
		foreach ( GTSC_Settings::sections() as $sid => $slabel ) {
			$in = array_filter(
				$fields,
				static function ( $f ) use ( $sid ) {
					return isset( $f['section'] ) && $f['section'] === $sid;
				}
			);
			if ( ! $in && 'tools' !== $sid ) {
				continue;
			}
			GTSC_Admin_UI::card_open( 'gtsc-sec-' . $sid, $slabel, isset( $help[ $sid ] ) ? $help[ $sid ] : '' );
			if ( 'growth' === $sid ) {
				$detected = GTSC_Frontend::detect_free_shipping();
				echo '<p class="gtsc-note">';
				if ( $detected > 0 ) {
					/* translators: %s: amount */
					printf( esc_html__( 'Detected free shipping threshold: %s', 'cartwing' ), wp_kses_post( wc_price( $detected ) ) );
				} else {
					esc_html_e( 'No free shipping method with a minimum order amount was found.', 'cartwing' );
				}
				echo '</p>';
			}
			if ( 'button' === $sid ) {
				echo '<p class="gtsc-note">' . esc_html__( 'Shortcode:', 'cartwing' ) . ' <code dir="ltr">[gt_side_cart_button label="Cart"]</code></p>';
			}
			foreach ( $in as $key => $field ) {
				self::field( $key, $field, $o );
			}
			if ( 'tools' === $sid ) {
				self::tools();
			}
			/**
			 * Fires at the end of a settings card. Add-ons can print extra rows.
			 *
			 * @param string $sid Section id.
			 */
			do_action( 'gtsc_settings_section_after', $sid );
			GTSC_Admin_UI::card_close();
		}
		GTSC_Admin_UI::layout_close(
			static function () use ( $resolved ) {
				self::preview( $resolved );
			}
		);
		GTSC_Admin_UI::close();
		// The import form lives outside the settings form; its controls point to it with form="".
		echo '<form id="gtsc-import" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data"><input type="hidden" name="action" value="gtsc_import">';
		wp_nonce_field( 'gtsc_import', '_wpnonce', false );
		echo '</form></div>';
	}

	/**
	 * Backup rows inside the Advanced card.
	 */
	private static function tools() {
		$export = wp_nonce_url( admin_url( 'admin-post.php?action=gtsc_export' ), 'gtsc_export' );
		GTSC_Admin_UI::row(
			'gtsc-export',
			__( 'Back up your settings', 'cartwing' ),
			__( 'Downloads a small file you can import on this or another store.', 'cartwing' ),
			'<a class="gta-btn gta-btn--sm" id="gtsc-export" href="' . esc_url( $export ) . '">' . esc_html__( 'Export settings', 'cartwing' ) . '</a>'
		);
		GTSC_Admin_UI::row(
			'gtsc-import-file',
			__( 'Restore from a file', 'cartwing' ),
			__( 'Replaces all current settings.', 'cartwing' ),
			'<div class="gtsc-import"><input type="file" id="gtsc-import-file" name="gtsc_file" form="gtsc-import" accept=".json,application/json" required data-gta-ignore><button type="submit" form="gtsc-import" class="gta-btn gta-btn--sm">' . esc_html__( 'Import', 'cartwing' ) . '</button></div>'
		);
	}

	/**
	 * Downloads the settings as JSON.
	 */
	public static function export() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'cartwing' ), 403 );
		}
		check_admin_referer( 'gtsc_export' );
		$saved = get_option( GTSC_Settings::OPTION, array() );
		$data  = array(
			'plugin'   => 'gt-side-cart',
			'version'  => GTSC_VERSION,
			'settings' => wp_parse_args( is_array( $saved ) ? $saved : array(), GTSC_Settings::defaults() ),
		);
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=gt-side-cart-settings-' . gmdate( 'Y-m-d' ) . '.json' );
		echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Imports settings from an uploaded JSON file.
	 */
	public static function import() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'cartwing' ), 403 );
		}
		check_admin_referer( 'gtsc_import' );
		$back = admin_url( 'admin.php?page=gt-side-cart' );
		$ok   = false;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- tmp_name is validated with is_uploaded_file().
		$tmp  = isset( $_FILES['gtsc_file']['tmp_name'] ) ? (string) $_FILES['gtsc_file']['tmp_name'] : '';
		$size = isset( $_FILES['gtsc_file']['size'] ) ? absint( $_FILES['gtsc_file']['size'] ) : 0;
		if ( $tmp && is_uploaded_file( $tmp ) && $size > 0 && $size < 200000 ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local uploaded temp file.
			$json = json_decode( (string) file_get_contents( $tmp ), true );
			if ( is_array( $json ) && isset( $json['plugin'], $json['settings'] ) && 'gt-side-cart' === $json['plugin'] && is_array( $json['settings'] ) ) {
				$in = wp_parse_args( $json['settings'], GTSC_Settings::defaults() );
				update_option( GTSC_Settings::OPTION, GTSC_Settings::sanitize( $in ) );
				$ok = true;
			}
		}
		wp_safe_redirect( add_query_arg( 'gtsc_msg', $ok ? 'imported' : 'import_error', $back ) );
		exit;
	}
}
