<?php
/**
 * GTSC_Admin_UI — shared render helpers for Go Top Plugins settings pages.
 *
 * Cartwing copy of the shared Go Top Admin UI (GoTop_Admin_UI), renamed to avoid collisions.
 * Assets live in assets/admin/ and are enqueued under the gtsc-admin-ui handle.
 * Every method echoes escaped markup. Labels/help are expected to be already
 * translated by the caller ( __( '...', 'your-domain' ) ).
 *
 * @package GT_Side_Cart
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'GTSC_Admin_UI' ) ) :

class GTSC_Admin_UI {

	const VERSION     = '1.0.0';
	const TEXT_DOMAIN = 'gt-side-cart';
	const HANDLE      = 'gtsc-admin-ui';

	/** Enqueue assets. Call from admin_enqueue_scripts only on your screen. */
	public static function enqueue( $base_url, $with_media = false, $with_wp_color = false ) {
		wp_enqueue_style( self::HANDLE, trailingslashit( $base_url ) . 'gotop-admin.css', array(), self::VERSION );
		$deps = array();
		if ( $with_wp_color ) {
			wp_enqueue_style( 'wp-color-picker' );
			$deps[] = 'wp-color-picker';
		}
		if ( $with_media ) {
			wp_enqueue_media();
		}
		wp_enqueue_script( self::HANDLE, trailingslashit( $base_url ) . 'gotop-admin.js', $deps, self::VERSION, true );
	}

	/** Opens the root + form. $option_group: settings_fields() group. */
	public static function open( $option_group ) {
		printf(
			'<div class="gta" dir="%1$s" data-i18n-saving="%2$s" data-i18n-discarded="%3$s"><form class="gta-form" method="post" action="options.php">',
			is_rtl() ? 'rtl' : 'ltr',
			esc_attr__( 'Saving…', 'cartwing' ),
			esc_attr__( 'Changes discarded', 'cartwing' )
		);
		settings_fields( $option_group );
	}

	/** Closes form with the sticky save bar, and flashes settings errors as toasts. */
	public static function close() {
		printf(
			'<div class="gta-savebar" role="region" aria-label="%1$s"><p class="gta-savebar__msg">%1$s</p><div style="display:flex;gap:6px"><button type="button" class="gta-btn gta-btn--ghost gta-btn--sm" data-gta-discard>%2$s</button><button type="submit" class="gta-btn gta-btn--primary gta-btn--sm">%3$s</button></div></div></form>',
			esc_html__( 'Unsaved changes', 'cartwing' ),
			esc_html__( 'Discard', 'cartwing' ),
			esc_html__( 'Save changes', 'cartwing' )
		);
		foreach ( get_settings_errors() as $err ) {
			$type = ( 'updated' === $err['type'] || 'success' === $err['type'] ) ? 'success' : 'error';
			printf( '<div class="gta-flash" data-type="%s" hidden>%s</div>', esc_attr( $type ), esc_html( wp_strip_all_tags( $err['message'] ) ) );
		}
		echo '</div>';
	}

	/**
	 * Page header.
	 * $a: icon_url, name, version, active(bool), is_pro(bool), upgrade_url, actions(array of [label,url]).
	 */
	public static function header( array $a ) {
		$a = wp_parse_args( $a, array( 'icon_url' => '', 'name' => '', 'version' => '', 'active' => true, 'is_pro' => false, 'upgrade_url' => '', 'actions' => array() ) );
		echo '<header class="gta-head">';
		if ( $a['icon_url'] ) {
			printf( '<img class="gta-head__icon" src="%s" alt="" width="48" height="48">', esc_url( $a['icon_url'] ) );
		}
		echo '<div class="gta-head__text"><h1 class="gta-head__title">' . esc_html( $a['name'] ) . ' ';
		printf(
			'<span class="gta-pill %s">%s</span>',
			$a['active'] ? 'gta-pill--on' : 'gta-pill--off',
			$a['active'] ? esc_html__( 'Active', 'cartwing' ) : esc_html__( 'Inactive', 'cartwing' )
		);
		if ( $a['is_pro'] ) {
			echo ' <span class="gta-pro">PRO</span>';
		}
		echo '</h1><p class="gta-head__meta"><span>Go Top Plugins</span>';
		/* translators: %s: version number */
		printf( '<span class="gta-num">%s</span>', esc_html( sprintf( __( 'Version %s', 'cartwing' ), $a['version'] ) ) );
		echo '</p></div><div class="gta-head__actions">';
		foreach ( (array) $a['actions'] as $act ) {
			printf( '<a class="gta-btn gta-btn--sm" href="%s">%s</a>', esc_url( $act[1] ), esc_html( $act[0] ) );
		}
		if ( ! $a['is_pro'] && $a['upgrade_url'] ) {
			printf( '<a class="gta-btn gta-btn--sm gta-btn--primary" href="%s" target="_blank" rel="noopener">%s</a>', esc_url( $a['upgrade_url'] ), esc_html__( 'Get Pro', 'cartwing' ) );
		}
		echo '</div></header>';
	}

	/** Layout start. $sections: [ id => label ]. $preview: bool reserves a preview column. */
	public static function layout_open( array $sections, $preview = false ) {
		printf( '<div class="gta-layout%s"><nav class="gta-nav" aria-label="%s">', $preview ? ' gta-layout--preview' : '', esc_attr__( 'Settings sections', 'cartwing' ) );
		$first = true;
		foreach ( $sections as $id => $label ) {
			printf( '<a href="#%s"%s>%s</a>', esc_attr( $id ), $first ? ' aria-current="true"' : '', esc_html( $label ) );
			$first = false;
		}
		echo '</nav><div class="gta-main">';
	}

	/** Closes main column. Pass a callable to render a live preview aside. */
	public static function layout_close( $preview_cb = null ) {
		echo '</div>';
		if ( is_callable( $preview_cb ) ) {
			printf( '<aside class="gta-preview" aria-label="%1$s"><div class="gta-preview__bar"><span>%1$s</span><span>%2$s</span></div><div class="gta-preview__stage">', esc_attr__( 'Preview', 'cartwing' ), esc_html__( 'Updates live', 'cartwing' ) );
			call_user_func( $preview_cb );
			echo '</div></aside>';
		}
		echo '</div>';
	}

	public static function card_open( $id, $title, $help = '' ) {
		printf( '<section class="gta-card" id="%1$s" aria-labelledby="%1$s-t"><div class="gta-card__head"><div><h2 class="gta-card__title" id="%1$s-t">%2$s</h2>', esc_attr( $id ), esc_html( $title ) );
		if ( $help ) {
			printf( '<p class="gta-card__help">%s</p>', esc_html( $help ) );
		}
		echo '</div></div><div class="gta-card__body">';
	}

	public static function card_close() {
		echo '</div></section>';
	}

	/** Generic row wrapper. $control_html must already be escaped. */
	public static function row( $id, $label, $help, $control_html, array $o = array() ) {
		$o     = wp_parse_args( $o, array( 'inline' => false, 'show_if' => '', 'group' => false ) );
		$attrs = $o['show_if'] ? sprintf( ' data-gta-show-if="%s"', esc_attr( $o['show_if'] ) ) : '';
		printf( '<div class="gta-row%s"%s><div class="gta-row__label">', $o['inline'] ? ' gta-row--inline' : '', $attrs ); // phpcs:ignore WordPress.Security.EscapeOutput
		if ( $o['group'] ) {
			printf( '<span class="gta-label" id="%s-l">%s</span>', esc_attr( $id ), esc_html( $label ) );
		} else {
			printf( '<label for="%s">%s</label>', esc_attr( $id ), esc_html( $label ) );
		}
		if ( $help ) {
			printf( '<span class="gta-row__help" id="%s-h">%s</span>', esc_attr( $id ), esc_html( $help ) );
		}
		echo '</div><div class="gta-row__ctl">' . $control_html . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built by helpers below.
	}

	private static function describedby( $id, $help ) {
		return $help ? sprintf( ' aria-describedby="%s-h"', esc_attr( $id ) ) : '';
	}

	public static function toggle( $id, $name, $checked, $label, $help = '', array $o = array() ) {
		$html = sprintf(
			'<input type="hidden" name="%2$s" value="0"><label class="gta-switch"><input type="checkbox" role="switch" id="%1$s" name="%2$s" value="1"%3$s%4$s><span class="gta-switch__track"></span></label>',
			esc_attr( $id ), esc_attr( $name ), checked( $checked, true, false ), self::describedby( $id, $help )
		);
		self::row( $id, $label, $help, $html, array_merge( array( 'inline' => true ), $o ) );
	}

	/** $choices: [ value => label ] */
	public static function segmented( $id, $name, $value, array $choices, $label, $help = '', array $o = array() ) {
		$html = sprintf( '<div class="gta-seg" role="radiogroup" aria-labelledby="%s-l">', esc_attr( $id ) );
		foreach ( $choices as $v => $l ) {
			$html .= sprintf( '<label><input type="radio" name="%s" value="%s"%s><span>%s</span></label>', esc_attr( $name ), esc_attr( $v ), checked( (string) $value, (string) $v, false ), esc_html( $l ) );
		}
		self::row( $id, $label, $help, $html . '</div>', array_merge( array( 'group' => true ), $o ) );
	}

	public static function select( $id, $name, $value, array $choices, $label, $help = '', array $o = array() ) {
		$html = sprintf( '<select class="gta-select" id="%s" name="%s"%s>', esc_attr( $id ), esc_attr( $name ), self::describedby( $id, $help ) );
		foreach ( $choices as $v => $l ) {
			$html .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( (string) $value, (string) $v, false ), esc_html( $l ) );
		}
		self::row( $id, $label, $help, $html . '</select>', $o );
	}

	public static function text( $id, $name, $value, $label, $help = '', array $o = array() ) {
		$html = sprintf( '<input class="gta-input" type="%s" id="%s" name="%s" value="%s" placeholder="%s"%s>', esc_attr( isset( $o['type'] ) ? $o['type'] : 'text' ), esc_attr( $id ), esc_attr( $name ), esc_attr( $value ), esc_attr( isset( $o['placeholder'] ) ? $o['placeholder'] : '' ), self::describedby( $id, $help ) );
		self::row( $id, $label, $help, $html, $o );
	}

	public static function number( $id, $name, $value, $unit, $label, $help = '', array $o = array() ) {
		$o    = wp_parse_args( $o, array( 'min' => '', 'max' => '', 'step' => 1 ) );
		$html = sprintf(
			'<div class="gta-unit"><input class="gta-input" type="number" id="%s" name="%s" value="%s" min="%s" max="%s" step="%s"%s><span class="gta-unit__u">%s</span></div>',
			esc_attr( $id ), esc_attr( $name ), esc_attr( $value ), esc_attr( $o['min'] ), esc_attr( $o['max'] ), esc_attr( $o['step'] ), self::describedby( $id, $help ), esc_html( $unit )
		);
		self::row( $id, $label, $help, $html, $o );
	}

	public static function textarea( $id, $name, $value, $label, $help = '', array $o = array() ) {
		$code = ! empty( $o['code'] );
		$html = sprintf( '<textarea class="gta-textarea" id="%s" name="%s" rows="%d"%s%s>%s</textarea>', esc_attr( $id ), esc_attr( $name ), isset( $o['rows'] ) ? (int) $o['rows'] : 3, $code ? ' dir="ltr" spellcheck="false"' : '', self::describedby( $id, $help ), esc_textarea( $value ) );
		self::row( $id, $label, $help, $html, $o );
	}

	/** Color: native swatch + hex field. Set $o['wp'] = true to use wpColorPicker instead. */
	public static function color( $id, $name, $value, $label, $help = '', array $o = array() ) {
		$hex  = sanitize_hex_color( $value ) ? $value : '#000000';
		$html = sprintf(
			'<div class="gta-color"%5$s><span class="gta-color__sw" style="--gta-sw:%3$s"><input type="color" value="%3$s" aria-label="%4$s" data-gta-ignore></span><input class="gta-input" id="%1$s" name="%2$s" value="%3$s" maxlength="7" spellcheck="false"%6$s></div>',
			esc_attr( $id ), esc_attr( $name ), esc_attr( $hex ), esc_attr( $label ), empty( $o['wp'] ) ? '' : ' data-wp', self::describedby( $id, $help )
		);
		self::row( $id, $label, $help, $html, $o );
	}

	public static function media( $id, $name, $attachment_id, $label, $help = '', array $o = array() ) {
		$url  = $attachment_id ? wp_get_attachment_image_url( (int) $attachment_id, 'thumbnail' ) : '';
		$html = sprintf(
			'<div class="gta-media"><input type="hidden" id="%1$s" name="%2$s" value="%3$s"><span class="gta-media__thumb%4$s"%5$s aria-hidden="true"></span><div class="gta-media__acts"><button type="button" class="gta-btn gta-btn--sm" data-gta-media-pick>%6$s</button><button type="button" class="gta-btn gta-btn--sm gta-btn--ghost" data-gta-media-clear%7$s>%8$s</button></div></div>',
			esc_attr( $id ), esc_attr( $name ), esc_attr( $attachment_id ), $url ? ' has-img' : '',
			$url ? ' style="background-image:url(\'' . esc_url( $url ) . '\')"' : '',
			esc_html__( 'Choose image', 'cartwing' ), $url ? '' : ' hidden', esc_html__( 'Remove', 'cartwing' )
		);
		self::row( $id, $label, $help, $html, array_merge( array( 'group' => true ), $o ) );
	}

	/**
	 * Repeatable list. $fields: [ key => label ]. $rows: list of [ key => value ].
	 * Field names become {$name}[i][key]; JS renumbers on add/remove/reorder.
	 */
	public static function repeater( $id, $name, array $fields, array $rows, $empty_title, $empty_text ) {
		$item = function ( $i, $row ) use ( $name, $fields ) {
			$h = sprintf( '<li class="gta-rep__item"><button type="button" class="gta-handle" aria-label="%s"><svg viewBox="0 0 14 14" fill="currentColor" aria-hidden="true"><circle cx="5" cy="3" r="1.2"/><circle cx="9" cy="3" r="1.2"/><circle cx="5" cy="7" r="1.2"/><circle cx="9" cy="7" r="1.2"/><circle cx="5" cy="11" r="1.2"/><circle cx="9" cy="11" r="1.2"/></svg></button><div class="gta-rep__fields">', esc_attr__( 'Drag to reorder (arrow keys work too)', 'cartwing' ) );
			foreach ( $fields as $k => $l ) {
				$h .= sprintf( '<input class="gta-input" name="%s[%d][%s]" value="%s" aria-label="%s">', esc_attr( $name ), (int) $i, esc_attr( $k ), esc_attr( isset( $row[ $k ] ) ? $row[ $k ] : '' ), esc_attr( $l ) );
			}
			return $h . sprintf( '</div><button type="button" class="gta-btn gta-btn--ghost gta-btn--icon" data-gta-remove aria-label="%s"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M4 4l8 8M12 4l-8 8"/></svg></button></li>', esc_attr__( 'Delete row', 'cartwing' ) );
		};
		echo '<div class="gta-row" style="grid-template-columns:1fr"><div class="gta-row__ctl">';
		printf( '<ol class="gta-rep" id="%1$s" data-gta-template="%1$s-tpl">', esc_attr( $id ) );
		foreach ( array_values( $rows ) as $i => $r ) {
			echo $item( $i, $r ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ol>';
		printf( '<div class="gta-empty" data-gta-empty="%s" hidden><p class="gta-empty__title">%s</p><p>%s</p></div>', esc_attr( $id ), esc_html( $empty_title ), esc_html( $empty_text ) );
		printf( '<button type="button" class="gta-btn gta-btn--sm" data-gta-add="%s">+ %s</button>', esc_attr( $id ), esc_html__( 'Add row', 'cartwing' ) );
		printf( '<template id="%s-tpl">%s</template></div></div>', esc_attr( $id ), $item( 999, array() ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/** Honest Pro teaser: description + link. No disabled fake controls, no locked code. */
	public static function pro_teaser( $title, $text, $url ) {
		printf(
			'<div class="gta-pro-row"><div class="gta-pro-row__text"><p class="gta-pro-row__title">%s <span class="gta-pro">PRO</span></p><p class="gta-pro-row__help">%s</p></div><a href="%s" target="_blank" rel="noopener">%s</a></div>',
			esc_html( $title ), esc_html( $text ), esc_url( $url ), esc_html__( 'Learn about Pro', 'cartwing' )
		);
	}

	public static function empty_state( $title, $text, $cta_label = '', $cta_url = '' ) {
		printf( '<div class="gta-empty"><p class="gta-empty__title">%s</p><p>%s</p>', esc_html( $title ), esc_html( $text ) );
		if ( $cta_label && $cta_url ) {
			printf( '<a class="gta-btn gta-btn--sm" href="%s">%s</a>', esc_url( $cta_url ), esc_html( $cta_label ) );
		}
		echo '</div>';
	}
}

endif;
