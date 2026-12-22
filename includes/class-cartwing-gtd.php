<?php
// The shared module has its own text domain and ships its own .mo files (loaded in textdomain()),
// because one copy serves every Go Top plugin.
// phpcs:disable WordPress.WP.I18n.TextDomainMismatch
/**
 * Go Top "Design & Texts" module.
 *
 * Shared by every Go Top plugin. One plugin registers one instance:
 *
 *     Cartwing_GTD::register( array( 'id' => 'gtsc', ... ) );
 *
 * It adds a "Design & Texts" admin page with design tokens, preset templates,
 * per-component position / offset / z-index, display rules, every front-end
 * string, a live preview iframe, import / export and reset. The front end gets
 * one scoped <style> block with prefixed CSS custom properties.
 *
 * Values can live in the module's own option or, per field, in an existing
 * plugin option ("store" => array( option, key )), so legacy option names keep
 * working and nothing has to be migrated.
 *
 * The file is copied into each plugin as includes/class-cartwing-gtd.php.
 * Versioned loading: including a copy only registers it as a candidate. The
 * class is defined lazily (autoloader, first use is on init, i.e. after every
 * plugin has loaded) from the copy with the HIGHEST version, so an older copy
 * shipped by another active plugin can never shadow newer features. Assets
 * are served from the winning copy. Bump CARTWING_GTD_FILE_VERSION below and
 * VERSION in the class together.
 *
 * @package GoTop
 */

defined( 'ABSPATH' ) || exit;

$GLOBALS['cartwing_gtd_candidates'] = isset( $GLOBALS['cartwing_gtd_candidates'] ) && is_array( $GLOBALS['cartwing_gtd_candidates'] ) ? $GLOBALS['cartwing_gtd_candidates'] : array();
if ( ! defined( 'CARTWING_GTD_LOADING' ) ) {
	$GLOBALS['cartwing_gtd_candidates'][ __FILE__ ] = '1.3.0'; // CARTWING_GTD_FILE_VERSION.
}

if ( ! function_exists( 'cartwing_gtd_autoload' ) ) {
	/**
	 * Defines Cartwing_GTD from the highest-version registered copy.
	 *
	 * @param string $cls Class name.
	 */
	function cartwing_gtd_autoload( $cls ) {
		if ( 'Cartwing_GTD' !== $cls || class_exists( 'Cartwing_GTD', false ) || defined( 'CARTWING_GTD_LOADING' ) ) {
			return;
		}
		$best = '';
		$ver  = '0';
		foreach ( (array) $GLOBALS['cartwing_gtd_candidates'] as $file => $v ) {
			if ( '' === $best || version_compare( $v, $ver, '>' ) ) {
				$best = $file;
				$ver  = $v;
			}
		}
		if ( '' !== $best && is_readable( $best ) ) {
			define( 'CARTWING_GTD_LOADING', $best );
			require $best;
		}
	}
	spl_autoload_register( 'cartwing_gtd_autoload' );
}

if ( defined( 'CARTWING_GTD_LOADING' ) && __FILE__ === CARTWING_GTD_LOADING && ! class_exists( 'Cartwing_GTD', false ) ) :

	/**
	 * Design & Texts module.
	 */
	class Cartwing_GTD {

		const VERSION = '1.3.0';

		/**
		 * Registered instances (id => config).
		 *
		 * @var array
		 */
		private static $inst = array();

		/**
		 * Resolved config cache.
		 *
		 * @var array
		 */
		private static $resolved = array();

		/**
		 * Asset base URL (the copy that defined the class).
		 *
		 * @var string
		 */
		private static $base = '';

		/**
		 * Whether global hooks are attached.
		 *
		 * @var bool
		 */
		private static $booted = false;

		/**
		 * True while reading original translations (no overrides).
		 *
		 * @var bool
		 */
		private static $raw = false;

		/**
		 * Registers a plugin instance. Call on plugins_loaded or earlier.
		 *
		 * Keys: id, name, option, text_domain, parent, capability, menu_title,
		 * preview_urls (callable|array label => url), preview_click (selector),
		 * scope (selector for token vars), map (token => css vars[]), apply
		 * (token => css template with {v}), store (token => array(option, key)),
		 * defaults (token => value), components (callable|array), strings
		 * (callable|array), hide (selector hidden by device rules), rules (bool),
		 * templates (callable|array of extra legacy values per template).
		 *
		 * @param array $cfg Config.
		 */
		public static function register( array $cfg ) {
			$cfg = wp_parse_args(
				$cfg,
				array(
					'id'            => '',
					'name'          => '',
					'option'        => '',
					'parent'        => 'woocommerce',
					'capability'    => 'manage_woocommerce',
					'menu_title'    => '',
					'menu_position' => null,
					'preview_urls'  => array(),
					'preview_click' => '',
					'scope'         => ':root',
					'map'           => array(),
					'apply'         => array(),
					'store'         => array(),
					'defaults'      => array(),
					'components'    => array(),
					'strings'       => array(),
					'hide'          => '',
					'rules'         => true,
					'back_url'      => '',
					'icon_url'      => '',
					'version'       => '',
					'tokens'        => null,
					'important'     => false,
					'text_domain'   => '',
					'layouts'       => array(),
					'nav'           => array(),
				)
			);
			if ( '' === $cfg['id'] ) {
				return;
			}
			if ( '' === $cfg['option'] ) {
				$cfg['option'] = $cfg['id'] . '_design';
			}
			self::$inst[ $cfg['id'] ] = $cfg;
			unset( self::$resolved[ $cfg['id'] ] );
			self::boot();
		}

		/**
		 * Attaches hooks once.
		 */
		private static function boot() {
			if ( self::$booted ) {
				return;
			}
			self::$booted = true;
			self::$base   = plugins_url( 'assets/admin/', dirname( __DIR__ ) . '/plugin.php' );
			add_action( 'admin_menu', array( __CLASS__, 'menus' ), 99 );
			add_action( 'admin_head', array( __CLASS__, 'nav_hide' ), 1 );
			add_action( 'all_admin_notices', array( __CLASS__, 'nav_bar' ), 1 );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'nav_style' ) );
			add_filter( 'submenu_file', array( __CLASS__, 'nav_submenu_file' ), 20, 2 );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
			add_action( 'admin_post_cartwing_gtd_save', array( __CLASS__, 'handle_save' ) );
			add_action( 'wp_ajax_cartwing_gtd_draft', array( __CLASS__, 'ajax_draft' ) );
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'print_css' ), 99 );
			add_filter( 'gettext', array( __CLASS__, 'gettext' ), 20, 3 );
			add_filter( 'ngettext', array( __CLASS__, 'ngettext' ), 20, 5 );
			// Plugins may register on init; run init-time setup right away in that case.
			if ( did_action( 'init' ) ) {
				self::textdomain();
				add_action( 'init', array( __CLASS__, 'preview_boot' ), PHP_INT_MAX );
			} else {
				add_action( 'init', array( __CLASS__, 'textdomain' ), 0 );
				add_action( 'init', array( __CLASS__, 'preview_boot' ), 99 );
			}
		}

		/**
		 * Kept for compatibility; module strings use the plugin text domain.
		 */
		public static function textdomain() {
			// Translations are loaded with the plugin's own text domain.
		}

		/* ------------------------------------------------------------------
		 * Config
		 * ---------------------------------------------------------------- */

		/**
		 * Base design tokens.
		 *
		 * @param string $td Text domain (labels are translated by the module copy).
		 * @return array
		 */
		public static function base_tokens() {
			return array(
				'primary'      => array( 'type' => 'color', 'label' => __( 'Primary color', 'cartwing' ), 'help' => __( 'Main buttons and highlights.', 'cartwing' ), 'group' => 'colors' ),
				'on_primary'   => array( 'type' => 'color', 'label' => __( 'Text on primary', 'cartwing' ), 'help' => __( 'Text and icons on primary buttons.', 'cartwing' ), 'group' => 'colors' ),
				'accent'       => array( 'type' => 'color', 'label' => __( 'Accent color', 'cartwing' ), 'help' => __( 'Badges, hearts, progress and small highlights.', 'cartwing' ), 'group' => 'colors' ),
				'text'         => array( 'type' => 'color', 'label' => __( 'Text color', 'cartwing' ), 'help' => '', 'group' => 'colors' ),
				'muted'        => array( 'type' => 'color', 'label' => __( 'Secondary text', 'cartwing' ), 'help' => '', 'group' => 'colors' ),
				'background'   => array( 'type' => 'color', 'label' => __( 'Background', 'cartwing' ), 'help' => __( 'Panels, drawers and popups.', 'cartwing' ), 'group' => 'colors' ),
				'border'       => array( 'type' => 'color', 'label' => __( 'Borders and dividers', 'cartwing' ), 'help' => '', 'group' => 'colors' ),
				'font_family'  => array(
					'type'    => 'select',
					'label'   => __( 'Font', 'cartwing' ),
					'help'    => __( 'Inherit uses your theme font, so the plugin blends in.', 'cartwing' ),
					'group'   => 'type',
					'choices' => array(
						''       => __( 'Inherit from theme', 'cartwing' ),
						'system' => __( 'System UI', 'cartwing' ),
						'serif'  => __( 'Serif', 'cartwing' ),
						'rounded' => __( 'Rounded', 'cartwing' ),
						'custom' => __( 'Custom font stack', 'cartwing' ),
					),
				),
				'font_custom'  => array( 'type' => 'text', 'label' => __( 'Custom font stack', 'cartwing' ), 'help' => __( 'For example: "Heebo", Arial, sans-serif. The font must already be loaded by your theme.', 'cartwing' ), 'group' => 'type', 'show_if' => 'font_family=custom' ),
				'font_size'    => array( 'type' => 'number', 'label' => __( 'Base text size', 'cartwing' ), 'help' => __( 'Empty follows the theme.', 'cartwing' ), 'group' => 'type', 'min' => 11, 'max' => 22, 'unit' => 'px' ),
				'heading_size' => array( 'type' => 'number', 'label' => __( 'Title size', 'cartwing' ), 'help' => __( 'Empty uses the default.', 'cartwing' ), 'group' => 'type', 'min' => 12, 'max' => 40, 'unit' => 'px' ),
				'radius'       => array( 'type' => 'number', 'label' => __( 'Corner radius', 'cartwing' ), 'help' => '', 'group' => 'shape', 'min' => 0, 'max' => 32, 'unit' => 'px' ),
				'shadow'       => array(
					'type'    => 'select',
					'label'   => __( 'Shadow', 'cartwing' ),
					'help'    => '',
					'group'   => 'shape',
					'ui'      => 'seg',
					'choices' => array(
						''       => __( 'Default', 'cartwing' ),
						'none'   => __( 'None', 'cartwing' ),
						'soft'   => __( 'Soft', 'cartwing' ),
						'medium' => __( 'Medium', 'cartwing' ),
						'strong' => __( 'Strong', 'cartwing' ),
					),
				),
				'spacing'      => array(
					'type'    => 'select',
					'label'   => __( 'Spacing', 'cartwing' ),
					'help'    => '',
					'group'   => 'shape',
					'ui'      => 'seg',
					'choices' => array(
						''        => __( 'Default', 'cartwing' ),
						'compact' => __( 'Compact', 'cartwing' ),
						'normal'  => __( 'Normal', 'cartwing' ),
						'roomy'   => __( 'Roomy', 'cartwing' ),
					),
				),
			);
		}

		/**
		 * Preset templates (token values). Empty keys are left untouched.
		 *
		 * @return array
		 */
		public static function templates() {
			return array(
				'minimal' => array(
					'label'  => __( 'Minimal', 'cartwing' ),
					'help'   => __( 'Black and white, square corners, flat.', 'cartwing' ),
					'tokens' => array( 'primary' => '#111111', 'on_primary' => '#ffffff', 'accent' => '#111111', 'text' => '#111111', 'muted' => '#6b6b6b', 'background' => '#ffffff', 'border' => '#e6e6e6', 'font_family' => '', 'radius' => 2, 'shadow' => 'none', 'spacing' => 'compact' ),
				),
				'luxe'    => array(
					'label'  => __( 'Luxe', 'cartwing' ),
					'help'   => __( 'Warm ivory, gold accent, serif type.', 'cartwing' ),
					'tokens' => array( 'primary' => '#1c1915', 'on_primary' => '#f6f1e7', 'accent' => '#b08d57', 'text' => '#1c1915', 'muted' => '#7a7166', 'background' => '#fbf8f2', 'border' => '#e8e0d0', 'font_family' => 'serif', 'radius' => 0, 'shadow' => 'soft', 'spacing' => 'roomy' ),
				),
				'bold'    => array(
					'label'  => __( 'Bold', 'cartwing' ),
					'help'   => __( 'Strong color, large buttons, clear shadows.', 'cartwing' ),
					'tokens' => array( 'primary' => '#2747ff', 'on_primary' => '#ffffff', 'accent' => '#ff3d6e', 'text' => '#0d1030', 'muted' => '#555a7a', 'background' => '#ffffff', 'border' => '#dfe2f2', 'font_family' => 'system', 'radius' => 10, 'shadow' => 'strong', 'spacing' => 'normal' ),
				),
				'soft'    => array(
					'label'  => __( 'Soft', 'cartwing' ),
					'help'   => __( 'Pastel tones, round corners, airy.', 'cartwing' ),
					'tokens' => array( 'primary' => '#7c5cbf', 'on_primary' => '#ffffff', 'accent' => '#e27d9a', 'text' => '#2e2a38', 'muted' => '#7b7689', 'background' => '#fdfbff', 'border' => '#ece6f5', 'font_family' => 'rounded', 'radius' => 18, 'shadow' => 'medium', 'spacing' => 'roomy' ),
				),
			);
		}

		/**
		 * Resolves callables in a config once.
		 *
		 * @param string $id Instance id.
		 * @return array|null
		 */
		public static function cfg( $id ) {
			if ( ! isset( self::$inst[ $id ] ) ) {
				return null;
			}
			if ( isset( self::$resolved[ $id ] ) ) {
				return self::$resolved[ $id ];
			}
			$c = self::$inst[ $id ];
			foreach ( array( 'strings', 'components', 'preview_urls', 'tokens' ) as $k ) {
				if ( is_callable( $c[ $k ] ) ) {
					$c[ $k ] = call_user_func( $c[ $k ] );
				}
			}
			$tokens = self::base_tokens();
			if ( is_array( $c['tokens'] ) ) {
				// Restrict to the tokens this plugin uses, keeping the base order.
				$tokens = array_intersect_key( $tokens, array_flip( $c['tokens'] ) );
			}
			if ( is_callable( $c['layouts'] ) ) {
				$c['layouts'] = call_user_func( $c['layouts'] );
			}
			$c['layouts'] = is_array( $c['layouts'] ) ? $c['layouts'] : array();
			if ( $c['layouts'] ) {
				$choices = array();
				foreach ( $c['layouts'] as $lk => $l ) {
					$choices[ $lk ] = $l['label'];
				}
				$tokens = array(
					'layout' => array(
						'type'    => 'select',
						'label'   => __( 'Layout', 'cartwing' ),
						'help'    => '',
						'group'   => 'layout',
						'choices' => $choices,
					),
				) + $tokens;
				if ( ! isset( $c['defaults']['layout'] ) || ! isset( $choices[ $c['defaults']['layout'] ] ) ) {
					$c['defaults']['layout'] = (string) key( $choices );
				}
			}
			$c['tokens']  = $tokens;
			$c['strings'] = is_array( $c['strings'] ) ? $c['strings'] : array();
			$c['components'] = is_array( $c['components'] ) ? $c['components'] : array();
			if ( did_action( 'init' ) ) {
				self::$resolved[ $id ] = $c;
			}
			return $c;
		}

		/* ------------------------------------------------------------------
		 * Storage
		 * ---------------------------------------------------------------- */

		/**
		 * Module option for an instance.
		 *
		 * @param array $c Config.
		 * @return array
		 */
		private static function own( $c ) {
			$o = get_option( $c['option'], array() );
			$o = is_array( $o ) ? $o : array();
			$d = self::draft( $c['id'] );
			if ( $d ) {
				foreach ( array( 'tokens', 'components', 'strings', 'rules' ) as $k ) {
					if ( isset( $d['own'][ $k ] ) ) {
						$o[ $k ] = $d['own'][ $k ];
					}
				}
			}
			return $o;
		}

		/**
		 * Reads a value from a legacy store.
		 *
		 * @param array $store array( option, key ).
		 * @return mixed|null
		 */
		private static function store_get( $store ) {
			$o = get_option( $store[0], array() );
			foreach ( array_slice( $store, 1 ) as $k ) {
				if ( ! is_array( $o ) || ! isset( $o[ $k ] ) ) {
					return null;
				}
				$o = $o[ $k ];
			}
			return $o;
		}

		/**
		 * Sets a value at a store path inside a nested array of pending writes.
		 *
		 * @param array $stores Pending writes (option => values).
		 * @param array $path   array( option, key [, subkey] ).
		 * @param mixed $val    Value.
		 */
		private static function store_set( &$stores, $path, $val ) {
			$ref = &$stores;
			foreach ( $path as $k ) {
				if ( ! isset( $ref[ $k ] ) || ! is_array( $ref[ $k ] ) ) {
					$ref[ $k ] = array();
				}
				$ref = &$ref[ $k ];
			}
			$ref = $val;
			unset( $ref );
		}

		/**
		 * All current values, structured.
		 *
		 * @param string $id Instance id.
		 * @return array tokens, components, strings, rules.
		 */
		public static function values( $id ) {
			$c = self::cfg( $id );
			if ( ! $c ) {
				return array();
			}
			$own = self::own( $c );
			$v   = array(
				'tokens'     => array(),
				'components' => array(),
				'strings'    => array(),
				'rules'      => self::rules_defaults(),
			);
			foreach ( $c['tokens'] as $k => $t ) {
				if ( isset( $c['store'][ $k ] ) ) {
					$s                  = self::store_get( $c['store'][ $k ] );
					$v['tokens'][ $k ] = null === $s ? ( isset( $c['defaults'][ $k ] ) ? $c['defaults'][ $k ] : '' ) : $s;
				} else {
					$v['tokens'][ $k ] = isset( $own['tokens'][ $k ] ) ? $own['tokens'][ $k ] : ( isset( $c['defaults'][ $k ] ) ? $c['defaults'][ $k ] : '' );
				}
			}
			foreach ( $c['components'] as $k => $comp ) {
				$row = array();
				foreach ( array( 'position', 'x', 'y', 'z' ) as $f ) {
					if ( ! empty( $comp[ $f . '_store' ] ) ) {
						$s         = self::store_get( $comp[ $f . '_store' ] );
						$row[ $f ] = null === $s ? ( isset( $comp[ $f . '_default' ] ) ? $comp[ $f . '_default' ] : '' ) : $s;
					} else {
						$row[ $f ] = isset( $own['components'][ $k ][ $f ] ) ? $own['components'][ $k ][ $f ] : ( isset( $comp[ $f . '_default' ] ) ? $comp[ $f . '_default' ] : '' );
					}
				}
				$v['components'][ $k ] = $row;
			}
			foreach ( $c['strings'] as $k => $s ) {
				if ( ! empty( $s['store'] ) ) {
					$val = self::store_get( $s['store'] );
				} else {
					$val = isset( $own['strings'][ $k ] ) ? $own['strings'][ $k ] : '';
				}
				$val = is_scalar( $val ) ? (string) $val : '';
				// A stored value equal to the default is treated as "default" so it follows the site language.
				$v['strings'][ $k ] = ( $val === (string) $s['default'] ) ? '' : $val;
			}
			if ( isset( $own['rules'] ) && is_array( $own['rules'] ) ) {
				$v['rules'] = wp_parse_args( $own['rules'], $v['rules'] );
			}
			return $v;
		}

		/**
		 * Default display rules.
		 *
		 * @return array
		 */
		public static function rules_defaults() {
			return array(
				'where'      => 'all',
				'types'      => array(),
				'ids'        => '',
				'cats'       => array(),
				'cats_mode'  => 'include',
				'users'      => 'all',
				'devices'    => array( 'desktop', 'tablet', 'mobile' ),
			);
		}

		/**
		 * One front-end string (custom text or the translated default).
		 *
		 * @param string $id  Instance id.
		 * @param string $key String key.
		 * @param string $fallback Used when the key is unknown.
		 * @return string
		 */
		public static function str( $id, $key, $fallback = '' ) {
			$all = self::strings( $id );
			return isset( $all[ $key ] ) ? $all[ $key ] : $fallback;
		}

		/**
		 * All strings resolved (custom or default).
		 *
		 * @param string $id Instance id.
		 * @return array
		 */
		public static function strings( $id ) {
			$c = self::cfg( $id );
			if ( ! $c ) {
				return array();
			}
			$v   = self::values( $id );
			$out = array();
			foreach ( $c['strings'] as $k => $s ) {
				$out[ $k ] = '' !== trim( $v['strings'][ $k ] ) ? $v['strings'][ $k ] : (string) $s['default'];
			}
			return $out;
		}

		/**
		 * Replaces translated strings that the shop customized (entries with a 'msgid').
		 * Lets a plugin expose every front-end string without changing its templates.
		 *
		 * @param string $translation Translated text.
		 * @param string $text        Original text.
		 * @param string $domain      Text domain.
		 * @return string
		 */
		public static function gettext( $translation, $text, $domain ) {
			$map = self::override_map( $domain );
			if ( null === $map ) {
				return $translation;
			}
			$admin = is_admin() && ! wp_doing_ajax();
			if ( isset( $map[ $text ] ) && ( ! $admin || $map[ $text ][1] ) ) {
				return $map[ $text ][0];
			}
			return $translation;
		}

		/**
		 * Plural strings (_n) the shop customized: one text for 1, one for any other number.
		 *
		 * @param string $translation Translated text.
		 * @param string $single      Singular original.
		 * @param string $plural      Plural original.
		 * @param int    $number      Number.
		 * @param string $domain      Text domain.
		 * @return string
		 */
		public static function ngettext( $translation, $single, $plural, $number, $domain ) {
			$map = self::override_map( $domain );
			if ( null === $map ) {
				return $translation;
			}
			$key   = "\x04n|" . ( 1 === (int) $number ? $single : $plural );
			$admin = is_admin() && ! wp_doing_ajax();
			if ( isset( $map[ $key ] ) && ( ! $admin || $map[ $key ][1] ) ) {
				return $map[ $key ][0];
			}
			return $translation;
		}

		/**
		 * Customized texts of a text domain: msgid => array( text, applies in wp-admin too ).
		 *
		 * @param string $domain Text domain.
		 * @return array|null Null when the domain has no Go Top instance.
		 */
		protected static function override_map( $domain ) {
			static $map = null, $domains = null, $count = 0;
			if ( self::$raw ) {
				return null;
			}
			// Instances register one by one on init; rebuild when a new one arrives.
			if ( count( self::$inst ) !== $count ) {
				$count   = count( self::$inst );
				$domains = null;
				$map     = null;
			}
			if ( null === $domains ) {
				$domains = array();
				foreach ( self::$inst as $id => $c ) {
					if ( '' !== $c['text_domain'] ) {
						$domains[ $c['text_domain'] ] = $id;
					}
				}
			}
			if ( ! isset( $domains[ $domain ] ) || ! did_action( 'init' ) ) {
				return null;
			}
			if ( null === $map || self::is_preview() ) {
				self::$raw = true;
				$map       = array();
				foreach ( $domains as $dom => $id ) {
					$map[ $dom ] = array();
					$c           = self::cfg( $id );
					$v           = self::values( $id );
					foreach ( $c['strings'] as $k => $s ) {
						if ( ! empty( $s['msgid'] ) && '' !== trim( $v['strings'][ $k ] ) ) {
							$mk                 = ( empty( $s['plural'] ) ? '' : "\x04n|" ) . $s['msgid'];
							$map[ $dom ][ $mk ] = array( $v['strings'][ $k ], ! empty( $s['always'] ) );
						}
					}
				}
				self::$raw = false;
			}
			return $map[ $domain ];
		}

		/**
		 * Component settings.
		 *
		 * @param string $id   Instance id.
		 * @param string $comp Component key.
		 * @return array position, x, y, z.
		 */
		public static function component( $id, $comp ) {
			$v = self::values( $id );
			return isset( $v['components'][ $comp ] ) ? $v['components'][ $comp ] : array( 'position' => '', 'x' => '', 'y' => '', 'z' => '' );
		}

		/**
		 * Current layout template of an instance (draft-aware in the preview).
		 *
		 * @param string $id       Instance id.
		 * @param string $fallback Value when the plugin has no layouts.
		 * @return string
		 */
		public static function layout( $id, $fallback = '' ) {
			$c = self::cfg( $id );
			if ( ! $c || empty( $c['layouts'] ) ) {
				return $fallback;
			}
			$v = self::values( $id );
			$l = isset( $v['tokens']['layout'] ) ? (string) $v['tokens']['layout'] : '';
			return isset( $c['layouts'][ $l ] ) ? $l : (string) $c['defaults']['layout'];
		}

		/* ------------------------------------------------------------------
		 * Sanitizing and saving
		 * ---------------------------------------------------------------- */

		/**
		 * Sanitizes a structured payload against the config.
		 *
		 * @param array $c   Config.
		 * @param array $in  Raw payload.
		 * @return array
		 */
		public static function sanitize( $c, $in ) {
			$in  = is_array( $in ) ? $in : array();
			$out = array( 'tokens' => array(), 'components' => array(), 'strings' => array(), 'rules' => self::rules_defaults() );
			$t   = isset( $in['tokens'] ) && is_array( $in['tokens'] ) ? $in['tokens'] : array();
			foreach ( $c['tokens'] as $k => $tok ) {
				$raw = isset( $t[ $k ] ) && is_scalar( $t[ $k ] ) ? trim( (string) $t[ $k ] ) : '';
				switch ( $tok['type'] ) {
					case 'color':
						$out['tokens'][ $k ] = (string) sanitize_hex_color( $raw );
						break;
					case 'number':
						$out['tokens'][ $k ] = '' === $raw || ! is_numeric( $raw ) ? '' : (int) max( $tok['min'], min( $tok['max'], (int) $raw ) );
						break;
					case 'select':
						$out['tokens'][ $k ] = isset( $tok['choices'][ $raw ] ) ? $raw : ( 'layout' === $k ? (string) $c['defaults']['layout'] : '' );
						break;
					default:
						// Font stacks: letters, digits, spaces, quotes, commas, hyphens.
						$out['tokens'][ $k ] = substr( preg_replace( '/[^\p{L}\p{N}\s,"\'\-_.]/u', '', $raw ), 0, 200 );
				}
			}
			$cm = isset( $in['components'] ) && is_array( $in['components'] ) ? $in['components'] : array();
			foreach ( $c['components'] as $k => $comp ) {
				$r   = isset( $cm[ $k ] ) && is_array( $cm[ $k ] ) ? $cm[ $k ] : array();
				$row = array();
				$pos = isset( $r['position'] ) && is_scalar( $r['position'] ) ? sanitize_key( (string) $r['position'] ) : '';
				$row['position'] = ! empty( $comp['positions'] ) && isset( $comp['positions'][ $pos ] ) ? $pos : ( isset( $comp['position_default'] ) ? $comp['position_default'] : '' );
				foreach ( array( 'x', 'y', 'z' ) as $f ) {
					$val       = isset( $r[ $f ] ) && is_scalar( $r[ $f ] ) ? trim( (string) $r[ $f ] ) : '';
					$max       = 'z' === $f ? 2147483647 : 400;
					$min       = 'z' === $f ? 0 : -200;
					$row[ $f ] = ( '' === $val || ! is_numeric( $val ) ) ? '' : (int) max( $min, min( $max, (int) $val ) );
				}
				$out['components'][ $k ] = $row;
			}
			$s = isset( $in['strings'] ) && is_array( $in['strings'] ) ? $in['strings'] : array();
			foreach ( $c['strings'] as $k => $def ) {
				$raw = isset( $s[ $k ] ) && is_scalar( $s[ $k ] ) ? (string) $s[ $k ] : '';
				$raw = ! empty( $def['multiline'] ) ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw );
				$out['strings'][ $k ] = ( $raw === (string) $def['default'] ) ? '' : $raw;
			}
			$r     = isset( $in['rules'] ) && is_array( $in['rules'] ) ? $in['rules'] : array();
			$types = array_keys( self::page_types() );
			$out['rules'] = array(
				'where'     => isset( $r['where'] ) && in_array( $r['where'], array( 'all', 'only', 'except' ), true ) ? $r['where'] : 'all',
				'types'     => isset( $r['types'] ) && is_array( $r['types'] ) ? array_values( array_intersect( $types, array_map( 'sanitize_key', $r['types'] ) ) ) : array(),
				'ids'       => isset( $r['ids'] ) && is_scalar( $r['ids'] ) ? implode( ',', array_filter( array_map( 'absint', explode( ',', (string) $r['ids'] ) ) ) ) : '',
				'cats'      => isset( $r['cats'] ) && is_array( $r['cats'] ) ? array_values( array_filter( array_map( 'absint', $r['cats'] ) ) ) : array(),
				'cats_mode' => isset( $r['cats_mode'] ) && 'exclude' === $r['cats_mode'] ? 'exclude' : 'include',
				'users'     => isset( $r['users'] ) && in_array( $r['users'], array( 'all', 'in', 'out' ), true ) ? $r['users'] : 'all',
				'devices'   => isset( $r['devices'] ) && is_array( $r['devices'] ) ? array_values( array_intersect( array( 'desktop', 'tablet', 'mobile' ), $r['devices'] ) ) : array(),
			);
			return $out;
		}

		/**
		 * Writes sanitized values: legacy stores first, the rest in the module option.
		 *
		 * @param array $c Config.
		 * @param array $v Sanitized values.
		 */
		public static function write( $c, $v ) {
			$stores = array();
			$own    = array( 'v' => self::VERSION, 'tokens' => array(), 'components' => array(), 'strings' => array(), 'rules' => $v['rules'] );
			foreach ( $v['tokens'] as $k => $val ) {
				if ( isset( $c['store'][ $k ] ) ) {
					self::store_set( $stores, $c['store'][ $k ], $val );
				} else {
					$own['tokens'][ $k ] = $val;
				}
			}
			foreach ( $v['components'] as $k => $row ) {
				foreach ( $row as $f => $val ) {
					$comp = $c['components'][ $k ];
					if ( ! empty( $comp[ $f . '_store' ] ) ) {
						if ( '' === $val && 'position' !== $f ) {
							$val = isset( $comp[ $f . '_default' ] ) ? $comp[ $f . '_default' ] : 0;
						}
						self::store_set( $stores, $comp[ $f . '_store' ], $val );
					} else {
						$own['components'][ $k ][ $f ] = $val;
					}
				}
			}
			foreach ( $v['strings'] as $k => $val ) {
				$s = $c['strings'][ $k ];
				if ( ! empty( $s['store'] ) ) {
					self::store_set( $stores, $s['store'], $val );
				} elseif ( '' !== $val ) {
					$own['strings'][ $k ] = $val;
				}
			}
			foreach ( $stores as $opt => $vals ) {
				$cur = get_option( $opt, array() );
				$cur = is_array( $cur ) ? $cur : array();
				// Write directly: legacy sanitize callbacks expect full forms.
				$cur = array_replace_recursive( $cur, $vals );
				self::raw_update( $opt, $cur );
			}
			update_option( $c['option'], $own, true );
			/**
			 * Fires after Design & Texts values are saved.
			 *
			 * @param array $v Values.
			 */
			do_action( 'cartwing_gtd_saved_' . $c['id'], $v );
		}

		/**
		 * Updates an option without running its registered sanitize callback.
		 *
		 * @param string $opt Option.
		 * @param array  $val Value.
		 */
		private static function raw_update( $opt, $val ) {
			global $wp_filter;
			$hook  = 'sanitize_option_' . $opt;
			$saved = isset( $wp_filter[ $hook ] ) ? $wp_filter[ $hook ] : null;
			unset( $wp_filter[ $hook ] );
			update_option( $opt, $val );
			if ( null !== $saved ) {
				$wp_filter[ $hook ] = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}
		}

		/**
		 * Default values for reset.
		 *
		 * @param array $c Config.
		 * @return array
		 */
		private static function defaults_payload( $c ) {
			$v = array( 'tokens' => array(), 'components' => array(), 'strings' => array(), 'rules' => self::rules_defaults() );
			foreach ( $c['tokens'] as $k => $t ) {
				$v['tokens'][ $k ] = isset( $c['defaults'][ $k ] ) ? $c['defaults'][ $k ] : '';
			}
			foreach ( $c['components'] as $k => $comp ) {
				foreach ( array( 'position', 'x', 'y', 'z' ) as $f ) {
					$v['components'][ $k ][ $f ] = isset( $comp[ $f . '_default' ] ) ? $comp[ $f . '_default' ] : '';
				}
			}
			foreach ( $c['strings'] as $k => $s ) {
				$v['strings'][ $k ] = '';
			}
			return $v;
		}

		/**
		 * admin-post handler: save, import, reset.
		 */
		public static function handle_save() {
			$id = isset( $_POST['gtd_id'] ) ? sanitize_key( wp_unslash( $_POST['gtd_id'] ) ) : '';
			$c  = self::cfg( $id );
			if ( ! $c || ! current_user_can( $c['capability'] ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'cartwing' ), 403 );
			}
			check_admin_referer( 'cartwing_gtd_' . $id );
			$do  = isset( $_POST['gtd_do'] ) ? sanitize_key( wp_unslash( $_POST['gtd_do'] ) ) : 'save';
			$msg = 'saved';
			if ( 'reset' === $do ) {
				self::write( $c, self::defaults_payload( $c ) );
				$msg = 'reset';
			} elseif ( 'import' === $do ) {
				$json = isset( $_POST['gtd_import'] ) ? wp_unslash( $_POST['gtd_import'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded and sanitized below.
				if ( ! empty( $_FILES['gtd_file']['tmp_name'] ) && is_uploaded_file( $_FILES['gtd_file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
					$json = (string) file_get_contents( $_FILES['gtd_file']['tmp_name'] ); // phpcs:ignore
				}
				$data = json_decode( (string) $json, true );
				if ( is_array( $data ) && isset( $data['plugin'] ) && $data['plugin'] === $id && isset( $data['values'] ) ) {
					// Start from current values so a partial file only changes what it contains.
					$cur = self::values( $id );
					foreach ( array( 'tokens', 'components', 'strings', 'rules' ) as $k ) {
						if ( isset( $data['values'][ $k ] ) && is_array( $data['values'][ $k ] ) ) {
							$cur[ $k ] = array_replace_recursive( $cur[ $k ], $data['values'][ $k ] );
						}
					}
					self::write( $c, self::sanitize( $c, $cur ) );
					$msg = 'imported';
				} else {
					$msg = 'badimport';
				}
			} else {
				$raw = isset( $_POST['gtd'] ) ? wp_unslash( $_POST['gtd'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by self::sanitize().
				self::write( $c, self::sanitize( $c, $raw ) );
			}
			delete_transient( self::draft_key( $id ) );
			$tab = isset( $_POST['gtd_tab'] ) ? sanitize_key( wp_unslash( $_POST['gtd_tab'] ) ) : '';
			wp_safe_redirect( add_query_arg( array( 'page' => $id . '-design', 'gtd_msg' => $msg, 'tab' => $tab ), admin_url( 'admin.php' ) ) );
			exit;
		}

		/**
		 * Export payload.
		 *
		 * @param string $id Instance id.
		 * @return array
		 */
		public static function export( $id ) {
			return array(
				'plugin'   => $id,
				'module'   => self::VERSION,
				'exported' => gmdate( 'c' ),
				'values'   => self::values( $id ),
			);
		}

		/* ------------------------------------------------------------------
		 * Preview draft
		 * ---------------------------------------------------------------- */

		/**
		 * Transient key for the current user's draft.
		 *
		 * @param string $id Instance id.
		 * @return string
		 */
		private static function draft_key( $id ) {
			return 'gtd_draft_' . $id . '_' . get_current_user_id();
		}

		/**
		 * Draft for the current request (preview iframe only).
		 *
		 * @param string $id Instance id.
		 * @return array|null
		 */
		private static function draft( $id ) {
			static $cache = array();
			if ( array_key_exists( $id, $cache ) ) {
				return $cache[ $id ];
			}
			$d = null;
			if ( self::is_preview( $id ) && ! empty( $_GET['gtd_draft'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked in is_preview().
				$t = get_transient( self::draft_key( $id ) );
				$d = is_array( $t ) ? $t : null;
			}
			if ( did_action( 'init' ) ) {
				$cache[ $id ] = $d;
			}
			return $d;
		}

		/**
		 * AJAX: stores the unsaved form as the preview draft.
		 */
		public static function ajax_draft() {
			$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
			$c  = self::cfg( $id );
			if ( ! $c || ! current_user_can( $c['capability'] ) || ! check_ajax_referer( 'cartwing_gtd_' . $id, 'nonce', false ) ) {
				wp_send_json_error( null, 403 );
			}
			$raw = isset( $_POST['gtd'] ) ? json_decode( wp_unslash( $_POST['gtd'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
			$v   = self::sanitize( $c, is_array( $raw ) ? $raw : array() );
			// Split like write(): legacy stores are overlaid with option filters in the preview.
			$d = array( 'own' => array( 'tokens' => array(), 'components' => array(), 'strings' => array(), 'rules' => $v['rules'] ), 'stores' => array() );
			foreach ( $v['tokens'] as $k => $val ) {
				if ( isset( $c['store'][ $k ] ) ) {
					self::store_set( $d['stores'], $c['store'][ $k ], $val );
				} else {
					$d['own']['tokens'][ $k ] = $val;
				}
			}
			foreach ( $v['components'] as $k => $row ) {
				foreach ( $row as $f => $val ) {
					$comp = $c['components'][ $k ];
					if ( ! empty( $comp[ $f . '_store' ] ) ) {
						if ( '' !== $val || 'position' === $f ) {
							self::store_set( $d['stores'], $comp[ $f . '_store' ], $val );
						}
					} else {
						$d['own']['components'][ $k ][ $f ] = $val;
					}
				}
			}
			foreach ( $v['strings'] as $k => $val ) {
				$s = $c['strings'][ $k ];
				if ( ! empty( $s['store'] ) ) {
					self::store_set( $d['stores'], $s['store'], $val );
				} else {
					$d['own']['strings'][ $k ] = $val;
				}
			}
			set_transient( self::draft_key( $id ), $d, HOUR_IN_SECONDS );
			wp_send_json_success();
		}

		/**
		 * Whether this request is the admin preview for an instance.
		 *
		 * @param string $id Instance id.
		 * @return bool
		 */
		public static function is_preview( $id = '' ) {
			// The nonce is verified on the last line; these reads only decide whether to check it.
			if ( is_admin() || empty( $_GET['gtd_preview'] ) || empty( $_GET['gtd_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return false;
			}
			$p = sanitize_key( wp_unslash( $_GET['gtd_preview'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( '' !== $id && $p !== $id ) {
				return false;
			}
			$c = self::cfg( $p );
			if ( ! $c || ! function_exists( 'wp_get_current_user' ) || ! did_action( 'plugins_loaded' ) ) {
				return false;
			}
			return current_user_can( $c['capability'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['gtd_nonce'] ) ), 'cartwing_gtd_preview_' . $p );
		}

		/**
		 * Preview request setup: overlay draft values on legacy options, hide the admin bar.
		 */
		public static function preview_boot() {
			static $done = array();
			foreach ( array_keys( self::$inst ) as $id ) {
				if ( isset( $done[ $id ] ) || ! self::is_preview( $id ) ) {
					continue;
				}
				$done[ $id ] = true;
				add_filter( 'show_admin_bar', '__return_false' );
				add_action( 'wp_enqueue_scripts', array( __CLASS__, 'preview_assets' ), 100 );
				$d = self::draft( $id );
				if ( $d && ! empty( $d['stores'] ) ) {
					foreach ( $d['stores'] as $opt => $vals ) {
						add_filter(
							'option_' . $opt,
							static function ( $cur ) use ( $vals ) {
								return array_replace_recursive( is_array( $cur ) ? $cur : array(), $vals );
							},
							99
						);
					}
				}
				/**
				 * Fires in the admin preview once draft values are in place, so a
				 * plugin can drop caches built from the saved options.
				 */
				do_action( 'cartwing_gtd_preview_' . $id );
			}
		}

		/**
		 * Preview receiver script.
		 */
		public static function preview_assets() {
			wp_enqueue_script( 'cartwing-gtd-preview', self::$base . 'cartwing-gtd-preview.js', array(), self::VERSION, true );
			$p = isset( $_GET['gtd_preview'] ) ? sanitize_key( wp_unslash( $_GET['gtd_preview'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$c = self::cfg( $p );
			wp_localize_script( 'cartwing-gtd-preview', 'cartwingGtdPreview', array( 'id' => $p, 'click' => $c ? $c['preview_click'] : '', 'origin' => untrailingslashit( admin_url() ) ) );
		}

		/* ------------------------------------------------------------------
		 * Front end
		 * ---------------------------------------------------------------- */

		/**
		 * Shadow token values.
		 *
		 * @return array
		 */
		public static function shadows() {
			return array(
				'none'   => 'none',
				'soft'   => '0 4px 18px rgba(16,24,40,.08)',
				'medium' => '0 12px 32px rgba(16,24,40,.14)',
				'strong' => '0 22px 56px rgba(16,24,40,.26)',
			);
		}

		/**
		 * Font stacks.
		 *
		 * @return array
		 */
		public static function fonts() {
			return array(
				'system'  => 'system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif',
				'serif'   => '"Iowan Old Style","Palatino Linotype",Palatino,Georgia,"Times New Roman",serif',
				'rounded' => 'ui-rounded,"SF Pro Rounded","Nunito","Varela Round",system-ui,sans-serif',
			);
		}

		/**
		 * Token value as used in CSS ('' = not set).
		 *
		 * @param string $k Token key.
		 * @param array  $t All token values.
		 * @return string
		 */
		public static function css_value( $k, $t ) {
			$v = isset( $t[ $k ] ) ? (string) $t[ $k ] : '';
			if ( '' === $v ) {
				return '';
			}
			switch ( $k ) {
				case 'font_family':
					if ( 'custom' === $v ) {
						return isset( $t['font_custom'] ) ? (string) $t['font_custom'] : '';
					}
					$f = self::fonts();
					return isset( $f[ $v ] ) ? $f[ $v ] : '';
				case 'font_custom':
				case 'layout':
					return '';
				case 'shadow':
					$s = self::shadows();
					return isset( $s[ $v ] ) ? $s[ $v ] : '';
				case 'spacing':
					$m = array( 'compact' => '.8', 'normal' => '1', 'roomy' => '1.25' );
					return isset( $m[ $v ] ) ? $m[ $v ] : '';
				case 'font_size':
				case 'heading_size':
				case 'radius':
					return (int) $v . 'px';
			}
			return $v;
		}

		/**
		 * Builds the scoped CSS for an instance.
		 *
		 * @param string $id Instance id.
		 * @return string
		 */
		public static function css( $id ) {
			$c = self::cfg( $id );
			if ( ! $c ) {
				return '';
			}
			$v     = self::values( $id );
			$vars  = '';
			$rules = '';
			$imp   = $c['important'] ? '!important' : '';
			foreach ( $c['tokens'] as $k => $tok ) {
				$val = self::css_value( $k, $v['tokens'] );
				if ( '' === $val ) {
					continue;
				}
				$vars .= '--' . $id . '-t-' . str_replace( '_', '-', $k ) . ':' . $val . ';';
				if ( ! empty( $c['map'][ $k ] ) ) {
					foreach ( (array) $c['map'][ $k ] as $var ) {
						$vars .= $var . ':' . $val . $imp . ';';
					}
				}
				if ( ! empty( $c['apply'][ $k ] ) ) {
					$rules .= str_replace( '{v}', $val, $c['apply'][ $k ] );
				}
			}
			foreach ( $c['components'] as $k => $comp ) {
				$row = $v['components'][ $k ];
				if ( '' !== (string) $row['z'] && ! empty( $comp['selector'] ) ) {
					$rules .= $comp['selector'] . '{z-index:' . (int) $row['z'] . '!important}';
				}
				foreach ( array( 'x', 'y' ) as $f ) {
					if ( '' !== (string) $row[ $f ] && ! empty( $comp[ $f . '_prop' ] ) && ! empty( $comp['selector'] ) ) {
						$rules .= $comp['selector'] . '{' . $comp[ $f . '_prop' ] . ':' . (int) $row[ $f ] . 'px!important}';
					}
					if ( '' !== (string) $row[ $f ] && ! empty( $comp[ $f . '_var' ] ) ) {
						$vars .= $comp[ $f . '_var' ] . ':' . (int) $row[ $f ] . 'px' . $imp . ';';
					}
				}
			}
			$out = $vars ? $c['scope'] . '{' . $vars . '}' : '';
			$out .= $rules;
			$out .= self::device_css( $c, $v['rules'] );
			return $out;
		}

		/**
		 * Media queries hiding the plugin on unticked devices.
		 *
		 * @param array $c Config.
		 * @param array $r Rules.
		 * @return string
		 */
		private static function device_css( $c, $r ) {
			if ( empty( $c['hide'] ) || empty( $c['rules'] ) ) {
				return '';
			}
			$q   = array(
				'mobile'  => '(max-width:767.98px)',
				'tablet'  => '(min-width:768px) and (max-width:1024.98px)',
				'desktop' => '(min-width:1025px)',
			);
			$out = '';
			foreach ( $q as $d => $mq ) {
				if ( ! in_array( $d, (array) $r['devices'], true ) ) {
					$out .= '@media ' . $mq . '{' . $c['hide'] . '{display:none!important}}';
				}
			}
			return $out;
		}

		/**
		 * Prints the CSS of every instance whose plugin is active on this page.
		 */
		public static function print_css() {
			foreach ( array_keys( self::$inst ) as $id ) {
				$css = self::css( $id );
				$c   = self::cfg( $id );
				// Display rules, also for parts a plugin renders without asking visible().
				if ( $c && $c['hide'] && ! self::visible( $id ) ) {
					$css .= $c['hide'] . '{display:none!important}';
				}
				$css = wp_strip_all_tags( $css );
				if ( '' !== $css ) {
					$handle = 'gtd-' . sanitize_key( $id );
					wp_register_style( $handle, false, array(), self::VERSION );
					wp_enqueue_style( $handle );
					wp_add_inline_style( $handle, $css );
				}
			}
		}

		/**
		 * Page types for display rules.
		 *
		 * @return array
		 */
		public static function page_types() {
			return array(
				'home'     => __( 'Home page', 'cartwing' ),
				'shop'     => __( 'Shop page', 'cartwing' ),
				'product'  => __( 'Product pages', 'cartwing' ),
				'category' => __( 'Product categories and tags', 'cartwing' ),
				'cart'     => __( 'Cart', 'cartwing' ),
				'account'  => __( 'My account', 'cartwing' ),
				'page'     => __( 'Other pages', 'cartwing' ),
				'post'     => __( 'Blog posts and archives', 'cartwing' ),
				'search'   => __( 'Search results', 'cartwing' ),
			);
		}

		/**
		 * Current page type.
		 *
		 * @return string
		 */
		private static function current_type() {
			$wc = function_exists( 'is_woocommerce' );
			if ( is_front_page() ) {
				return 'home';
			}
			if ( $wc && is_shop() ) {
				return 'shop';
			}
			if ( $wc && is_product() ) {
				return 'product';
			}
			if ( $wc && ( is_product_category() || is_product_tag() || is_product_taxonomy() ) ) {
				return 'category';
			}
			if ( $wc && is_cart() ) {
				return 'cart';
			}
			if ( $wc && is_account_page() ) {
				return 'account';
			}
			if ( is_search() ) {
				return 'search';
			}
			if ( is_page() ) {
				return 'page';
			}
			return 'post';
		}

		/**
		 * Whether the plugin should show on this request (display rules).
		 * Devices are handled in CSS so full-page caches stay correct.
		 *
		 * @param string $id Instance id.
		 * @return bool
		 */
		public static function visible( $id ) {
			$c = self::cfg( $id );
			if ( ! $c || empty( $c['rules'] ) ) {
				return true;
			}
			if ( self::is_preview( $id ) || is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! did_action( 'wp' ) ) {
				return true;
			}
			$r = self::values( $id )['rules'];
			if ( 'in' === $r['users'] && ! is_user_logged_in() ) {
				return false;
			}
			if ( 'out' === $r['users'] && is_user_logged_in() ) {
				return false;
			}
			$qid = (int) get_queried_object_id();
			$ids = array_filter( array_map( 'absint', explode( ',', (string) $r['ids'] ) ) );
			if ( 'all' !== $r['where'] ) {
				$hit = in_array( self::current_type(), (array) $r['types'], true ) || ( $qid && in_array( $qid, $ids, true ) );
				if ( ( 'only' === $r['where'] && ! $hit ) || ( 'except' === $r['where'] && $hit ) ) {
					return false;
				}
			}
			if ( ! empty( $r['cats'] ) && function_exists( 'is_product' ) && ( is_product() || is_product_category() ) ) {
				$cats = array();
				if ( is_product() ) {
					$cats = wp_get_post_terms( $qid, 'product_cat', array( 'fields' => 'ids' ) );
				} else {
					$cats = array( $qid );
					$cats = array_merge( $cats, get_ancestors( $qid, 'product_cat' ) );
				}
				$match = (bool) array_intersect( array_map( 'intval', (array) $cats ), $r['cats'] );
				if ( ( 'include' === $r['cats_mode'] && ! $match ) || ( 'exclude' === $r['cats_mode'] && $match ) ) {
					return false;
				}
			}
			/**
			 * Filters whether a Go Top plugin shows on this request.
			 *
			 * @param bool  $show Visible.
			 * @param array $r    Rules.
			 */
			return (bool) apply_filters( 'cartwing_gtd_visible_' . $id, true, $r );
		}

		/* ------------------------------------------------------------------
		 * Admin
		 * ---------------------------------------------------------------- */

		/**
		 * Registers the admin pages.
		 */
		public static function menus() {
			foreach ( array_keys( self::$inst ) as $id ) {
				$c = self::$inst[ $id ];
				add_submenu_page(
					$c['parent'],
					/* translators: %s: plugin name */
					sprintf( __( '%s: Design & Texts', 'cartwing' ), $c['name'] ),
					'' !== $c['menu_title'] ? $c['menu_title'] : sprintf( '%s · %s', $c['name'], __( 'Design', 'cartwing' ) ),
					$c['capability'],
					$id . '-design',
					static function () use ( $id ) {
						Cartwing_GTD::render( $id );
					},
					$c['menu_position']
				);
			}
		}

		/* ------------------------------------------------------------------
		 * Product navigation: one menu entry per product, tabs inside.
		 *
		 * 'nav' => array(
		 *     'main'  => 'gt-search',            // the one visible menu slug
		 *     'tabs'  => array( slug => label ), // other screens, in order
		 *     'keep'  => array( slugs ),         // screens that stay in the menu too
		 * )
		 * The design screen ({id}-design) is added automatically after the
		 * first tab. Add-ons (Pro) add screens with the filter
		 * "cartwing_admin_tabs_{id}" (slug => label). Hidden screens stay
		 * registered, so every old admin.php?page=… URL keeps working.
		 * ---------------------------------------------------------------- */

		/**
		 * Tabs of one product (slug => label).
		 *
		 * @param string $id Instance id.
		 * @return array
		 */
		public static function nav_tabs( $id ) {
			$c = isset( self::$inst[ $id ] ) ? self::$inst[ $id ] : null;
			if ( ! $c || empty( $c['nav']['main'] ) ) {
				return array();
			}
			$n    = wp_parse_args( $c['nav'], array( 'main_label' => ':settings', 'tabs' => array() ) );
			$tabs = array( $n['main'] => $n['main_label'] );
			$rest = (array) $n['tabs'];
			if ( ! isset( $rest[ $id . '-design' ] ) ) {
				$tabs[ $id . '-design' ] = __( 'Design & Texts', 'cartwing' );
			}
			$tabs += $rest;
			/**
			 * Filters the tabs of a Go Top product screen (slug => label).
			 *
			 * @param array $tabs Tabs.
			 */
			$tabs  = (array) apply_filters( 'cartwing_admin_tabs_' . $id, $tabs );
			$names = array(
				':settings'  => __( 'Settings', 'cartwing' ),
				':analytics' => __( 'Analytics', 'cartwing' ),
				':insights'  => __( 'Insights', 'cartwing' ),
				':pro'       => __( 'Pro features', 'cartwing' ),
				':widgets'   => __( 'Widgets & placement', 'cartwing' ),
			);
			foreach ( $tabs as $slug => $label ) {
				if ( isset( $names[ $label ] ) ) {
					$tabs[ $slug ] = $names[ $label ];
				}
			}
			return $tabs;
		}

		/**
		 * Product the current admin screen belongs to.
		 *
		 * @return string
		 */
		private static function nav_current() {
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( '' === $page ) {
				return '';
			}
			foreach ( array_keys( self::$inst ) as $id ) {
				if ( array_key_exists( $page, self::nav_tabs( $id ) ) ) {
					return $id;
				}
			}
			return '';
		}

		/**
		 * Removes secondary screens from the admin menu (after the access
		 * check, so their URLs keep working).
		 */
		public static function nav_hide() {
			global $submenu;
			foreach ( array_keys( self::$inst ) as $id ) {
				$c    = self::$inst[ $id ];
				$tabs = self::nav_tabs( $id );
				if ( ! $tabs ) {
					continue;
				}
				$keep = array_merge( array( $c['nav']['main'] ), isset( $c['nav']['keep'] ) ? (array) $c['nav']['keep'] : array() );
				foreach ( (array) $submenu as $parent => $items ) {
					foreach ( (array) $items as $k => $item ) {
						if ( isset( $item[2] ) && isset( $tabs[ $item[2] ] ) && ! in_array( $item[2], $keep, true ) ) {
							unset( $submenu[ $parent ][ $k ] );
						}
					}
				}
			}
		}

		/**
		 * Highlights the product's menu entry on any of its screens.
		 *
		 * @param string|null $file Submenu file.
		 * @return string|null
		 */
		public static function nav_submenu_file( $file ) {
			$id = self::nav_current();
			if ( '' === $id ) {
				return $file;
			}
			$c    = self::$inst[ $id ];
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$keep = isset( $c['nav']['keep'] ) ? (array) $c['nav']['keep'] : array();
			return in_array( $page, $keep, true ) ? $file : $c['nav']['main'];
		}

		/**
		 * Styles for the product tab bar, added as an enqueued inline style.
		 */
		public static function nav_style() {
			if ( '' === self::nav_current() ) {
				return;
			}
			wp_register_style( 'cartwing-gtd-nav', false, array(), self::VERSION );
			wp_enqueue_style( 'cartwing-gtd-nav' );
			wp_add_inline_style( 'cartwing-gtd-nav', '.gotop-nav{display:flex;flex-wrap:wrap;align-items:center;gap:4px;margin:14px 20px 0;padding:6px;background:#fff;border:1px solid #dcdcde;border-radius:10px;box-shadow:0 1px 2px rgba(0,0,0,.04)}.gotop-nav__name{display:inline-flex;align-items:center;gap:8px;font-weight:600;font-size:14px;padding:4px 12px 4px 6px;margin-inline-end:6px;border-inline-end:1px solid #dcdcde;color:#1d2327}.gotop-nav__name img{border-radius:6px}.gotop-nav__tab{padding:7px 14px;border-radius:7px;text-decoration:none;color:#50575e;font-weight:500}.gotop-nav__tab:hover{background:#f0f0f1;color:#1d2327}.gotop-nav__tab.is-current{background:#1d2327;color:#fff}.gotop-nav__tab:focus{box-shadow:0 0 0 2px #2271b1;outline:0}.gotop-nav .rva-pro,.gotop-nav .gotop-pro{font-size:10px;background:#d6af62;color:#1d2327;border-radius:4px;padding:1px 5px;margin-inline-start:4px}' );
		}

		/**
		 * Prints the product tab bar on top of every product screen.
		 */
		public static function nav_bar() {
			$id = self::nav_current();
			if ( '' === $id ) {
				return;
			}
			$tabs = self::nav_tabs( $id );
			if ( count( $tabs ) < 2 ) {
				return;
			}
			$c    = self::$inst[ $id ];
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$base = in_array( $c['parent'], array( 'options-general.php' ), true ) ? $c['parent'] : 'admin.php';
			echo '<nav class="gotop-nav" aria-label="' . esc_attr( $c['name'] ) . '"><span class="gotop-nav__name">';
			if ( $c['icon_url'] ) {
				echo '<img src="' . esc_url( $c['icon_url'] ) . '" alt="" width="22" height="22">';
			}
			echo esc_html( $c['name'] ) . '</span>';
			foreach ( $tabs as $slug => $label ) {
				$url = admin_url( $base . '?page=' . $slug );
				$cur = $slug === $page;
				echo '<a class="gotop-nav__tab' . ( $cur ? ' is-current' : '' ) . '" href="' . esc_url( $url ) . '"' . ( $cur ? ' aria-current="page"' : '' ) . '>' . wp_kses( $label, array( 'span' => array( 'class' => true ) ) ) . '</a>';
			}
			echo '</nav>';
		}

		/**
		 * Which instance this admin screen belongs to.
		 *
		 * @return string
		 */
		private static function screen_id() {
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			foreach ( array_keys( self::$inst ) as $id ) {
				if ( $page === $id . '-design' ) {
					return $id;
				}
			}
			return '';
		}

		/**
		 * URL of the design page.
		 *
		 * @param string $id Instance id.
		 * @return string
		 */
		public static function page_url( $id ) {
			return admin_url( 'admin.php?page=' . $id . '-design' );
		}

		/**
		 * Admin assets.
		 */
		public static function admin_assets() {
			$id = self::screen_id();
			if ( ! $id ) {
				return;
			}
			$c = self::cfg( $id );
			wp_enqueue_style( 'cartwing-gtd', self::$base . 'cartwing-gtd.css', array(), self::VERSION );
			wp_enqueue_script( 'cartwing-gtd', self::$base . 'cartwing-gtd.js', array(), self::VERSION, true );
			$css_cfg = array(
				'id'     => $id,
				'scope'  => $c['scope'],
				'map'    => $c['map'],
				'apply'  => $c['apply'],
				'hide'   => $c['hide'],
				'imp'    => $c['important'] ? '!important' : '',
				'fonts'  => self::fonts(),
				'shadows' => self::shadows(),
				'comps'  => array(),
			);
			foreach ( $c['components'] as $k => $comp ) {
				$css_cfg['comps'][ $k ] = array(
					'selector' => isset( $comp['selector'] ) ? $comp['selector'] : '',
					'x_var'    => isset( $comp['x_var'] ) ? $comp['x_var'] : '',
					'y_var'    => isset( $comp['y_var'] ) ? $comp['y_var'] : '',
					'x_prop'   => isset( $comp['x_prop'] ) ? $comp['x_prop'] : '',
					'y_prop'   => isset( $comp['y_prop'] ) ? $comp['y_prop'] : '',
				);
			}
			$tpl = self::templates();
			foreach ( $tpl as $k => $t ) {
				$tpl[ $k ]['tokens'] = array_intersect_key( $t['tokens'], $c['tokens'] );
			}
			wp_localize_script(
				'cartwing-gtd',
				'cartwingGtd',
				array(
					'ajax'      => admin_url( 'admin-ajax.php' ),
					'nonce'     => wp_create_nonce( 'cartwing_gtd_' . $id ),
					'css'       => $css_cfg,
					'templates' => $tpl,
					'defaults'  => self::defaults_payload( $c ),
					'i18n'      => array(
						'unsaved'  => __( 'Unsaved changes', 'cartwing' ),
						'saved'    => __( 'All changes saved', 'cartwing' ),
						'applied'  => __( 'Template applied. Save to keep it.', 'cartwing' ),
						'confirm'  => __( 'Reset every design setting and text of this plugin to the defaults? This cannot be undone.', 'cartwing' ),
						'loading'  => __( 'Updating preview…', 'cartwing' ),
						'custom'   => __( 'customized', 'cartwing' ),
						'noresult' => __( 'No texts match your search.', 'cartwing' ),
						'leave'    => __( 'You have unsaved changes.', 'cartwing' ),
					),
				)
			);
		}

		/**
		 * Renders a token / component field.
		 *
		 * @param string $name  Field name.
		 * @param string $fid   Element id.
		 * @param array  $f     Field definition.
		 * @param mixed  $value Current value.
		 * @param string $data  Extra data attributes.
		 */
		private static function field( $name, $fid, $f, $value, $data = '' ) {
			$help_id = $fid . '-h';
			$show_if = isset( $f['show_if'] ) ? ' data-gtd-show-if="' . esc_attr( $f['show_if'] ) . '"' : '';
			echo '<div class="gtd-field gtd-field--' . esc_attr( $f['type'] ) . '"' . $show_if . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$desc = ! empty( $f['help'] ) ? ' aria-describedby="' . esc_attr( $help_id ) . '"' : '';
			if ( 'select' === $f['type'] && ! empty( $f['ui'] ) && 'seg' === $f['ui'] ) {
				echo '<fieldset class="gtd-seg-wrap"><legend class="gtd-label">' . esc_html( $f['label'] ) . '</legend><div class="gtd-seg">';
				foreach ( $f['choices'] as $cv => $cl ) {
					$oid = $fid . '-' . ( '' === $cv ? 'def' : $cv );
					echo '<input type="radio" id="' . esc_attr( $oid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $cv ) . '" ' . checked( (string) $value, (string) $cv, false ) . ' ' . $data . '><label for="' . esc_attr( $oid ) . '">' . esc_html( $cl ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				echo '</div></fieldset>';
			} else {
				echo '<label class="gtd-label" for="' . esc_attr( $fid ) . '">' . esc_html( $f['label'] ) . '</label>';
				switch ( $f['type'] ) {
					case 'color':
						echo '<div class="gtd-color"><input type="color" class="gtd-color__pick" value="' . esc_attr( $value ? $value : '#ffffff' ) . '" aria-hidden="true" tabindex="-1" data-for="' . esc_attr( $fid ) . '"><input type="text" class="gtd-input gtd-color__hex" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr__( 'Default', 'cartwing' ) . '" pattern="#?[0-9a-fA-F]{3,6}" maxlength="7" spellcheck="false" autocomplete="off"' . $desc . ' ' . $data . '><button type="button" class="gtd-clear" data-clear="' . esc_attr( $fid ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: field label */ __( 'Clear %s', 'cartwing' ), $f['label'] ) ) . '">&times;</button></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						break;
					case 'number':
						echo '<div class="gtd-num"><input type="number" class="gtd-input" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" min="' . esc_attr( $f['min'] ) . '" max="' . esc_attr( $f['max'] ) . '" placeholder="' . esc_attr__( 'Auto', 'cartwing' ) . '"' . $desc . ' ' . $data . '><span class="gtd-unit">' . esc_html( isset( $f['unit'] ) ? $f['unit'] : '' ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						break;
					case 'select':
						echo '<select class="gtd-input" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '"' . $desc . ' ' . $data . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						foreach ( $f['choices'] as $cv => $cl ) {
							echo '<option value="' . esc_attr( $cv ) . '" ' . selected( (string) $value, (string) $cv, false ) . '>' . esc_html( $cl ) . '</option>';
						}
						echo '</select>';
						break;
					default:
						echo '<input type="text" class="gtd-input" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . $desc . ' ' . $data . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
			}
			if ( ! empty( $f['help'] ) ) {
				echo '<p class="gtd-help" id="' . esc_attr( $help_id ) . '">' . esc_html( $f['help'] ) . '</p>';
			}
			echo '</div>';
		}

		/**
		 * Renders the admin page.
		 *
		 * @param string $id Instance id.
		 */
		public static function svg_kses() {
			$g = array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'opacity' => true, 'cx' => true, 'cy' => true, 'r' => true, 'd' => true, 'x1' => true, 'x2' => true, 'y1' => true, 'y2' => true, 'class' => true );
			return array(
				'svg'    => array( 'viewbox' => true, 'width' => true, 'height' => true, 'fill' => true, 'class' => true, 'focusable' => true ),
				'rect'   => $g,
				'circle' => $g,
				'path'   => $g,
				'line'   => $g,
				'g'      => $g,
			);
		}

		/**
		 * Renders the page.
		 *
		 * @param string $id Instance id.
		 */
		public static function render( $id ) {
			$c = self::cfg( $id );
			if ( ! $c || ! current_user_can( $c['capability'] ) ) {
				return;
			}
			$v    = self::values( $id );
			$tabs = array(
				'templates' => __( 'Templates', 'cartwing' ),
				'style'     => __( 'Colors & type', 'cartwing' ),
				'layout'    => __( 'Position', 'cartwing' ),
				'rules'     => __( 'Display rules', 'cartwing' ),
				'texts'     => __( 'Texts', 'cartwing' ),
				'tools'     => __( 'Import & export', 'cartwing' ),
			);
			if ( empty( $c['components'] ) ) {
				unset( $tabs['layout'] );
			}
			if ( empty( $c['rules'] ) ) {
				unset( $tabs['rules'] );
			}
			if ( empty( $c['strings'] ) ) {
				unset( $tabs['texts'] );
			}
			$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$tab = isset( $tabs[ $tab ] ) ? $tab : 'templates';
			$msg = isset( $_GET['gtd_msg'] ) ? sanitize_key( wp_unslash( $_GET['gtd_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$msgs = array(
				'saved'     => array( 'ok', __( 'Design and texts saved.', 'cartwing' ) ),
				'reset'     => array( 'ok', __( 'Everything is back to the defaults.', 'cartwing' ) ),
				'imported'  => array( 'ok', __( 'Settings imported.', 'cartwing' ) ),
				'badimport' => array( 'err', __( 'That file is not a valid export for this plugin. Nothing was changed.', 'cartwing' ) ),
			);
			$urls = is_array( $c['preview_urls'] ) ? array_filter( $c['preview_urls'] ) : array();
			if ( ! $urls ) {
				$urls = array( __( 'Home page', 'cartwing' ) => home_url( '/' ) );
			}
			$pn   = wp_create_nonce( 'cartwing_gtd_preview_' . $id );
			$dir  = is_rtl() ? 'rtl' : 'ltr';
			?>
			<div class="wrap gtd" dir="<?php echo esc_attr( $dir ); ?>" data-gtd-id="<?php echo esc_attr( $id ); ?>">
				<h1 class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: %s: plugin name */ __( '%s: Design & Texts', 'cartwing' ), $c['name'] ) ); ?></h1>
				<header class="gtd-head">
					<?php if ( $c['icon_url'] ) : ?>
						<img class="gtd-head__icon" src="<?php echo esc_url( $c['icon_url'] ); ?>" alt="" width="40" height="40">
					<?php endif; ?>
					<div class="gtd-head__text">
						<p class="gtd-head__title"><?php echo esc_html( $c['name'] ); ?> <span class="gtd-head__sub"><?php esc_html_e( 'Design & Texts', 'cartwing' ); ?></span></p>
						<p class="gtd-head__meta"><?php esc_html_e( 'Make it match any theme. Changes show live in the preview and go public only when you save.', 'cartwing' ); ?></p>
					</div>
					<?php if ( $c['back_url'] ) : ?>
						<a class="gtd-btn gtd-btn--ghost" href="<?php echo esc_url( $c['back_url'] ); ?>"><?php esc_html_e( 'Other settings', 'cartwing' ); ?></a>
					<?php endif; ?>
				</header>
				<?php if ( isset( $msgs[ $msg ] ) ) : ?>
					<div class="gtd-notice gtd-notice--<?php echo esc_attr( $msgs[ $msg ][0] ); ?>" role="status"><?php echo esc_html( $msgs[ $msg ][1] ); ?></div>
				<?php endif; ?>
				<div class="gtd-grid">
					<div class="gtd-panel">
						<div class="gtd-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Design sections', 'cartwing' ); ?>">
							<?php foreach ( $tabs as $k => $label ) : ?>
								<button type="button" role="tab" class="gtd-tab" id="gtd-tab-<?php echo esc_attr( $k ); ?>" aria-controls="gtd-pane-<?php echo esc_attr( $k ); ?>" aria-selected="<?php echo $k === $tab ? 'true' : 'false'; ?>" tabindex="<?php echo $k === $tab ? '0' : '-1'; ?>" data-tab="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></button>
							<?php endforeach; ?>
						</div>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gtd-form" id="gtd-form" novalidate>
							<input type="hidden" name="action" value="cartwing_gtd_save">
							<input type="hidden" name="gtd_id" value="<?php echo esc_attr( $id ); ?>">
							<input type="hidden" name="gtd_do" value="save">
							<input type="hidden" name="gtd_tab" value="<?php echo esc_attr( $tab ); ?>" class="gtd-tab-field">
							<?php wp_nonce_field( 'cartwing_gtd_' . $id ); ?>

							<section class="gtd-pane" role="tabpanel" id="gtd-pane-templates" aria-labelledby="gtd-tab-templates" <?php echo 'templates' === $tab ? '' : 'hidden'; ?>>
								<?php if ( ! empty( $c['layouts'] ) ) : ?>
								<fieldset class="gtd-card gtd-lays-wrap">
									<legend class="gtd-card__title"><?php esc_html_e( 'Layout template', 'cartwing' ); ?></legend>
									<p class="gtd-help"><?php esc_html_e( 'Each layout arranges the parts differently on the page, not just the colors. Pick one and watch the preview; it goes public only when you save.', 'cartwing' ); ?></p>
									<div class="gtd-lays">
										<?php foreach ( $c['layouts'] as $lk => $l ) : ?>
											<label class="gtd-lay">
												<input type="radio" name="gtd[tokens][layout]" value="<?php echo esc_attr( $lk ); ?>" data-token="layout" data-reload="1" <?php checked( (string) $v['tokens']['layout'], (string) $lk ); ?>>
												<span class="gtd-lay__art" aria-hidden="true"><?php echo isset( $l['svg'] ) ? wp_kses( $l['svg'], self::svg_kses() ) : ''; ?></span>
												<span class="gtd-lay__name"><?php echo esc_html( $l['label'] ); ?></span>
												<?php if ( ! empty( $l['help'] ) ) : ?><span class="gtd-lay__help"><?php echo esc_html( $l['help'] ); ?></span><?php endif; ?>
											</label>
										<?php endforeach; ?>
									</div>
								</fieldset>
								<h2 class="gtd-h2"><?php esc_html_e( 'Color and type presets', 'cartwing' ); ?></h2>
								<?php else : ?>
								<h2 class="gtd-h2"><?php esc_html_e( 'Start from a template', 'cartwing' ); ?></h2>
								<?php endif; ?>
								<p class="gtd-lead"><?php esc_html_e( 'A template sets colors, font, corners, shadow and spacing in one click. Fine-tune afterwards in "Colors & type". Nothing is public until you save.', 'cartwing' ); ?></p>
								<div class="gtd-tpls">
									<?php foreach ( self::templates() as $tk => $t ) : $tt = $t['tokens']; ?>
										<button type="button" class="gtd-tpl" data-template="<?php echo esc_attr( $tk ); ?>" style="<?php echo esc_attr( sprintf( '--p:%s;--op:%s;--a:%s;--bg:%s;--tx:%s;--bd:%s;--r:%dpx;--f:%s', $tt['primary'], $tt['on_primary'], $tt['accent'], $tt['background'], $tt['text'], $tt['border'], (int) $tt['radius'], '' === $tt['font_family'] ? 'inherit' : self::fonts()[ $tt['font_family'] ] ) ); ?>">
											<span class="gtd-tpl__art" aria-hidden="true">
												<span class="gtd-tpl__card">
													<span class="gtd-tpl__line"></span>
													<span class="gtd-tpl__line gtd-tpl__line--s"></span>
													<span class="gtd-tpl__dot"></span>
													<span class="gtd-tpl__btn">Aa</span>
												</span>
											</span>
											<span class="gtd-tpl__name"><?php echo esc_html( $t['label'] ); ?></span>
											<span class="gtd-tpl__help"><?php echo esc_html( $t['help'] ); ?></span>
										</button>
									<?php endforeach; ?>
								</div>
								<p class="gtd-help"><?php esc_html_e( 'Tip: "Inherit from theme" fonts and empty colors make the plugin follow your theme automatically.', 'cartwing' ); ?></p>
							</section>

							<section class="gtd-pane" role="tabpanel" id="gtd-pane-style" aria-labelledby="gtd-tab-style" <?php echo 'style' === $tab ? '' : 'hidden'; ?>>
								<?php
								$groups = array(
									'colors' => __( 'Colors', 'cartwing' ),
									'type'   => __( 'Typography', 'cartwing' ),
									'shape'  => __( 'Shape and depth', 'cartwing' ),
								);
								foreach ( $groups as $g => $gl ) {
									$in = array_filter(
										$c['tokens'],
										static function ( $t ) use ( $g ) {
											return $t['group'] === $g;
										}
									);
									if ( ! $in ) {
										continue;
									}
									echo '<fieldset class="gtd-card"><legend class="gtd-card__title">' . esc_html( $gl ) . '</legend><div class="gtd-fields' . ( 'colors' === $g ? ' gtd-fields--2' : '' ) . '">';
									foreach ( $in as $k => $t ) {
										self::field( 'gtd[tokens][' . $k . ']', 'gtd-t-' . $k, $t, $v['tokens'][ $k ], 'data-token="' . esc_attr( $k ) . '"' );
									}
									echo '</div></fieldset>';
								}
								?>
							</section>

							<?php if ( isset( $tabs['layout'] ) ) : ?>
							<section class="gtd-pane" role="tabpanel" id="gtd-pane-layout" aria-labelledby="gtd-tab-layout" <?php echo 'layout' === $tab ? '' : 'hidden'; ?>>
								<?php foreach ( $c['components'] as $k => $comp ) : $row = $v['components'][ $k ]; ?>
									<fieldset class="gtd-card"><legend class="gtd-card__title"><?php echo esc_html( $comp['label'] ); ?></legend>
										<?php if ( ! empty( $comp['help'] ) ) : ?><p class="gtd-help"><?php echo esc_html( $comp['help'] ); ?></p><?php endif; ?>
										<div class="gtd-fields gtd-fields--2">
										<?php
										if ( ! empty( $comp['positions'] ) ) {
											self::field( 'gtd[components][' . $k . '][position]', 'gtd-c-' . $k . '-pos', array( 'type' => 'select', 'label' => __( 'Position', 'cartwing' ), 'choices' => $comp['positions'] ), $row['position'], 'data-comp="' . esc_attr( $k ) . '" data-f="position" data-reload="1"' );
										}
										if ( ! empty( $comp['x_store'] ) || ! empty( $comp['x_var'] ) || ! empty( $comp['x_prop'] ) ) {
											self::field( 'gtd[components][' . $k . '][x]', 'gtd-c-' . $k . '-x', array( 'type' => 'number', 'label' => __( 'Side offset', 'cartwing' ), 'help' => __( 'Distance from the screen edge.', 'cartwing' ), 'min' => -200, 'max' => 400, 'unit' => 'px' ), $row['x'], 'data-comp="' . esc_attr( $k ) . '" data-f="x"' . ( ! empty( $comp['x_store'] ) ? ' data-reload="1"' : '' ) );
										}
										if ( ! empty( $comp['y_store'] ) || ! empty( $comp['y_var'] ) || ! empty( $comp['y_prop'] ) ) {
											self::field( 'gtd[components][' . $k . '][y]', 'gtd-c-' . $k . '-y', array( 'type' => 'number', 'label' => __( 'Vertical offset', 'cartwing' ), 'help' => __( 'Distance from the top or bottom edge.', 'cartwing' ), 'min' => -200, 'max' => 400, 'unit' => 'px' ), $row['y'], 'data-comp="' . esc_attr( $k ) . '" data-f="y"' . ( ! empty( $comp['y_store'] ) ? ' data-reload="1"' : '' ) );
										}
										if ( ! empty( $comp['selector'] ) ) {
											self::field( 'gtd[components][' . $k . '][z]', 'gtd-c-' . $k . '-z', array( 'type' => 'number', 'label' => __( 'Stacking order (z-index)', 'cartwing' ), 'help' => __( 'Raise it if a theme header or chat widget covers this element. Empty uses the default.', 'cartwing' ), 'min' => 0, 'max' => 2147483647, 'unit' => '' ), $row['z'], 'data-comp="' . esc_attr( $k ) . '" data-f="z"' );
										}
										?>
										</div>
									</fieldset>
								<?php endforeach; ?>
							</section>
							<?php endif; ?>

							<?php if ( isset( $tabs['rules'] ) ) : $r = $v['rules']; ?>
							<section class="gtd-pane" role="tabpanel" id="gtd-pane-rules" aria-labelledby="gtd-tab-rules" <?php echo 'rules' === $tab ? '' : 'hidden'; ?>>
								<fieldset class="gtd-card"><legend class="gtd-card__title"><?php esc_html_e( 'Pages', 'cartwing' ); ?></legend>
									<div class="gtd-fields">
										<?php
										self::field( 'gtd[rules][where]', 'gtd-r-where', array( 'type' => 'select', 'ui' => 'seg', 'label' => __( 'Show on', 'cartwing' ), 'choices' => array( 'all' => __( 'Every page', 'cartwing' ), 'only' => __( 'Only these', 'cartwing' ), 'except' => __( 'All except these', 'cartwing' ) ) ), $r['where'], 'data-rule="1"' );
										?>
										<div class="gtd-field" data-gtd-show-if="rules_where!=all">
											<fieldset><legend class="gtd-label"><?php esc_html_e( 'Page types', 'cartwing' ); ?></legend>
												<div class="gtd-checks">
												<?php foreach ( self::page_types() as $pk => $pl ) : ?>
													<label class="gtd-check"><input type="checkbox" name="gtd[rules][types][]" value="<?php echo esc_attr( $pk ); ?>" <?php checked( in_array( $pk, (array) $r['types'], true ) ); ?> data-rule="1"> <?php echo esc_html( $pl ); ?></label>
												<?php endforeach; ?>
												</div>
											</fieldset>
										</div>
										<div data-gtd-show-if="rules_where!=all">
										<?php self::field( 'gtd[rules][ids]', 'gtd-r-ids', array( 'type' => 'text', 'label' => __( 'Specific page, post or product IDs', 'cartwing' ), 'help' => __( 'Comma separated, for example 12, 48.', 'cartwing' ) ), $r['ids'], 'data-rule="1" inputmode="numeric"' ); ?>
										</div>
									</div>
								</fieldset>
								<?php
								$terms = function_exists( 'wc_get_page_id' ) ? get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 300 ) ) : array();
								if ( $terms && ! is_wp_error( $terms ) ) :
									?>
								<fieldset class="gtd-card"><legend class="gtd-card__title"><?php esc_html_e( 'Product categories', 'cartwing' ); ?></legend>
									<p class="gtd-help"><?php esc_html_e( 'Applies on product pages and category pages. Leave all unticked for every category.', 'cartwing' ); ?></p>
									<div class="gtd-fields">
										<?php self::field( 'gtd[rules][cats_mode]', 'gtd-r-cm', array( 'type' => 'select', 'ui' => 'seg', 'label' => __( 'Ticked categories are', 'cartwing' ), 'choices' => array( 'include' => __( 'The only ones shown', 'cartwing' ), 'exclude' => __( 'Hidden', 'cartwing' ) ) ), $r['cats_mode'], 'data-rule="1"' ); ?>
										<div class="gtd-checks gtd-checks--scroll" role="group" aria-label="<?php esc_attr_e( 'Product categories', 'cartwing' ); ?>">
										<?php foreach ( $terms as $term ) : ?>
											<label class="gtd-check"><input type="checkbox" name="gtd[rules][cats][]" value="<?php echo esc_attr( $term->term_id ); ?>" <?php checked( in_array( (int) $term->term_id, (array) $r['cats'], true ) ); ?> data-rule="1"> <?php echo esc_html( $term->name ); ?></label>
										<?php endforeach; ?>
										</div>
									</div>
								</fieldset>
								<?php endif; ?>
								<fieldset class="gtd-card"><legend class="gtd-card__title"><?php esc_html_e( 'Visitors and devices', 'cartwing' ); ?></legend>
									<div class="gtd-fields">
										<?php self::field( 'gtd[rules][users]', 'gtd-r-users', array( 'type' => 'select', 'ui' => 'seg', 'label' => __( 'Show to', 'cartwing' ), 'choices' => array( 'all' => __( 'Everyone', 'cartwing' ), 'in' => __( 'Logged-in customers', 'cartwing' ), 'out' => __( 'Guests', 'cartwing' ) ) ), $r['users'], 'data-rule="1"' ); ?>
										<fieldset class="gtd-field"><legend class="gtd-label"><?php esc_html_e( 'Devices', 'cartwing' ); ?></legend>
											<div class="gtd-checks gtd-checks--row">
											<?php foreach ( array( 'desktop' => __( 'Desktop', 'cartwing' ), 'tablet' => __( 'Tablet', 'cartwing' ), 'mobile' => __( 'Mobile', 'cartwing' ) ) as $dk => $dl ) : ?>
												<label class="gtd-check"><input type="checkbox" name="gtd[rules][devices][]" value="<?php echo esc_attr( $dk ); ?>" <?php checked( in_array( $dk, (array) $r['devices'], true ) ); ?> data-device="1"> <?php echo esc_html( $dl ); ?></label>
											<?php endforeach; ?>
											</div>
											<p class="gtd-help"><?php esc_html_e( 'Device rules use screen width, so they keep working with page caching.', 'cartwing' ); ?></p>
										</fieldset>
									</div>
								</fieldset>
								<p class="gtd-help"><?php esc_html_e( 'The preview always shows the plugin, so you can keep designing. Rules apply to visitors after you save.', 'cartwing' ); ?></p>
							</section>
							<?php endif; ?>

							<?php if ( isset( $tabs['texts'] ) ) : ?>
							<section class="gtd-pane" role="tabpanel" id="gtd-pane-texts" aria-labelledby="gtd-tab-texts" <?php echo 'texts' === $tab ? '' : 'hidden'; ?>>
								<div class="gtd-search">
									<label class="screen-reader-text" for="gtd-text-search"><?php esc_html_e( 'Search texts', 'cartwing' ); ?></label>
									<input type="search" id="gtd-text-search" class="gtd-input" placeholder="<?php esc_attr_e( 'Search texts…', 'cartwing' ); ?>" autocomplete="off">
									<label class="gtd-check"><input type="checkbox" id="gtd-only-custom"> <?php esc_html_e( 'Only changed', 'cartwing' ); ?></label>
								</div>
								<p class="gtd-lead"><?php esc_html_e( 'Every word shoppers see. Leave a field empty to use the default, which follows your site language.', 'cartwing' ); ?></p>
								<p class="gtd-empty" hidden id="gtd-no-results"></p>
								<?php
								$by_group = array();
								foreach ( $c['strings'] as $k => $s ) {
									$g                    = isset( $s['group'] ) ? $s['group'] : __( 'General', 'cartwing' );
									$by_group[ $g ][ $k ] = $s;
								}
								foreach ( $by_group as $g => $items ) :
									?>
									<fieldset class="gtd-card gtd-strings"><legend class="gtd-card__title"><?php echo esc_html( $g ); ?></legend>
									<?php
									foreach ( $items as $k => $s ) :
										$fid = 'gtd-s-' . $k;
										$val = $v['strings'][ $k ];
										?>
										<div class="gtd-string<?php echo '' !== $val ? ' is-custom' : ''; ?>" data-search="<?php echo esc_attr( strtolower( $s['label'] . ' ' . $s['default'] . ' ' . $k ) ); ?>">
											<label class="gtd-label" for="<?php echo esc_attr( $fid ); ?>"><?php echo esc_html( $s['label'] ); ?></label>
											<?php if ( ! empty( $s['multiline'] ) ) : ?>
												<textarea class="gtd-input" rows="2" id="<?php echo esc_attr( $fid ); ?>" name="gtd[strings][<?php echo esc_attr( $k ); ?>]" placeholder="<?php echo esc_attr( $s['default'] ); ?>" data-string="<?php echo esc_attr( $k ); ?>" dir="auto"><?php echo esc_textarea( $val ); ?></textarea>
											<?php else : ?>
												<input type="text" class="gtd-input" id="<?php echo esc_attr( $fid ); ?>" name="gtd[strings][<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( $val ); ?>" placeholder="<?php echo esc_attr( $s['default'] ); ?>" data-string="<?php echo esc_attr( $k ); ?>" dir="auto">
											<?php endif; ?>
											<?php if ( ! empty( $s['help'] ) ) : ?><p class="gtd-help"><?php echo esc_html( $s['help'] ); ?></p><?php endif; ?>
										</div>
									<?php endforeach; ?>
									</fieldset>
								<?php endforeach; ?>
							</section>
							<?php endif; ?>

							<section class="gtd-pane" role="tabpanel" id="gtd-pane-tools" aria-labelledby="gtd-tab-tools" <?php echo 'tools' === $tab ? '' : 'hidden'; ?>>
								<div class="gtd-card">
									<h2 class="gtd-card__title"><?php esc_html_e( 'Export', 'cartwing' ); ?></h2>
									<p class="gtd-help"><?php esc_html_e( 'Download the saved design, positions, rules and texts as a JSON file to copy them to another site.', 'cartwing' ); ?></p>
									<a class="gtd-btn gtd-btn--ghost" download="<?php echo esc_attr( $id . '-design.json' ); ?>" href="<?php echo esc_attr( 'data:application/json;charset=utf-8,' . rawurlencode( wp_json_encode( self::export( $id ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) ); ?>"><?php esc_html_e( 'Download JSON', 'cartwing' ); ?></a>
								</div>
								<div class="gtd-card">
									<h2 class="gtd-card__title"><?php esc_html_e( 'Import', 'cartwing' ); ?></h2>
									<p class="gtd-help"><?php esc_html_e( 'Choose an exported file, or paste its contents. Only what the file contains is changed.', 'cartwing' ); ?></p>
									<div class="gtd-fields">
										<div class="gtd-field"><label class="gtd-label" for="gtd-file"><?php esc_html_e( 'JSON file', 'cartwing' ); ?></label><input type="file" id="gtd-file" accept="application/json,.json" class="gtd-file"></div>
										<div class="gtd-field"><label class="gtd-label" for="gtd-import"><?php esc_html_e( 'Or paste JSON', 'cartwing' ); ?></label><textarea id="gtd-import" class="gtd-input gtd-code" rows="4" spellcheck="false" dir="ltr"></textarea></div>
									</div>
									<button type="button" class="gtd-btn gtd-btn--ghost" data-do="import"><?php esc_html_e( 'Import', 'cartwing' ); ?></button>
								</div>
								<div class="gtd-card gtd-card--danger">
									<h2 class="gtd-card__title"><?php esc_html_e( 'Reset', 'cartwing' ); ?></h2>
									<p class="gtd-help"><?php esc_html_e( 'Return every design setting, position, rule and text on this page to the defaults. Other plugin settings are not touched.', 'cartwing' ); ?></p>
									<button type="button" class="gtd-btn gtd-btn--danger" data-do="reset"><?php esc_html_e( 'Reset to defaults', 'cartwing' ); ?></button>
								</div>
							</section>

							<div class="gtd-bar">
								<span class="gtd-status" role="status" aria-live="polite"></span>
								<button type="submit" class="gtd-btn gtd-btn--primary"><?php esc_html_e( 'Save changes', 'cartwing' ); ?></button>
							</div>
						</form>
					</div>
					<aside class="gtd-preview" aria-label="<?php esc_attr_e( 'Live preview', 'cartwing' ); ?>">
						<div class="gtd-preview__bar">
							<label class="screen-reader-text" for="gtd-preview-url"><?php esc_html_e( 'Preview page', 'cartwing' ); ?></label>
							<select id="gtd-preview-url" class="gtd-input gtd-input--sm">
								<?php foreach ( $urls as $label => $url ) : ?>
									<option value="<?php echo esc_attr( add_query_arg( array( 'gtd_preview' => $id, 'gtd_nonce' => $pn ), $url ) ); ?>"><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<div class="gtd-devices" role="group" aria-label="<?php esc_attr_e( 'Preview width', 'cartwing' ); ?>">
								<button type="button" class="gtd-dev" data-w="100%" aria-pressed="true" title="<?php esc_attr_e( 'Desktop', 'cartwing' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3.75 5.25h16.5v10.5H3.75zM9 19.5h6M12 15.75v3.75"/></svg><span class="screen-reader-text"><?php esc_html_e( 'Desktop', 'cartwing' ); ?></span></button>
								<button type="button" class="gtd-dev" data-w="820px" aria-pressed="false" title="<?php esc_attr_e( 'Tablet', 'cartwing' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3.75h12v16.5H6zM11 17.25h2"/></svg><span class="screen-reader-text"><?php esc_html_e( 'Tablet', 'cartwing' ); ?></span></button>
								<button type="button" class="gtd-dev" data-w="390px" aria-pressed="false" title="<?php esc_attr_e( 'Mobile', 'cartwing' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8.25 3.75h7.5v16.5h-7.5zM11 17.25h2"/></svg><span class="screen-reader-text"><?php esc_html_e( 'Mobile', 'cartwing' ); ?></span></button>
							</div>
							<button type="button" class="gtd-btn gtd-btn--ghost gtd-btn--sm" id="gtd-reload"><?php esc_html_e( 'Refresh', 'cartwing' ); ?></button>
						</div>
						<div class="gtd-preview__stage">
							<iframe id="gtd-frame" title="<?php esc_attr_e( 'Live preview of your store', 'cartwing' ); ?>" src="about:blank" loading="eager"></iframe>
							<div class="gtd-preview__loading" hidden><?php esc_html_e( 'Updating preview…', 'cartwing' ); ?></div>
						</div>
					</aside>
				</div>
			</div>
			<?php
		}
	}

endif;
