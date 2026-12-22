<?php
/**
 * Go Top shared: Plugins screen links and bundled translation priority.
 * Identical copies ship in every Go Top plugin; the first one loaded is used.
 *
 * @package GoTop
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Cartwing_Plugin_Meta' ) ) :

	/**
	 * Adds Settings / Design / Docs links and makes bundled translations win.
	 */
	class Cartwing_Plugin_Meta {

		/**
		 * Registered plugins: basename => args.
		 *
		 * @var array
		 */
		private static $plugins = array();

		/**
		 * Registers a plugin.
		 *
		 * @param string $file Main plugin file.
		 * @param array  $args domain, settings (admin URL path), design (admin URL path), docs (URL).
		 */
		public static function register( $file, array $args ) {
			$args  = wp_parse_args( $args, array( 'domain' => '', 'settings' => '', 'design' => '', 'docs' => 'https://www.gotop.co.il/' ) );
			$base  = plugin_basename( $file );
			self::$plugins[ $base ] = $args;
			add_filter( 'plugin_action_links_' . $base, array( __CLASS__, 'links' ), 20 );
		}

		/**
		 * Plugins screen links: Settings, Design, Docs (each once).
		 *
		 * @param array $links Links.
		 * @return array
		 */
		public static function links( $links ) {
			$base = str_replace( 'plugin_action_links_', '', current_filter() );
			if ( ! isset( self::$plugins[ $base ] ) ) {
				return $links;
			}
			$a   = self::$plugins[ $base ];
			$add = array();
			$has = implode( ' ', $links );
			if ( $a['settings'] && false === strpos( $has, esc_url( admin_url( $a['settings'] ) ) ) ) {
				$add[] = '<a href="' . esc_url( admin_url( $a['settings'] ) ) . '">' . esc_html( __( 'Settings', 'cartwing' ) ) . '</a>';
			}
			if ( $a['design'] ) {
				$add[] = '<a href="' . esc_url( admin_url( $a['design'] ) ) . '">' . esc_html( __( 'Design', 'cartwing' ) ) . '</a>';
			}
			if ( $a['docs'] ) {
				$add[] = '<a href="' . esc_url( $a['docs'] ) . '" target="_blank" rel="noopener">' . esc_html( __( 'Docs', 'cartwing' ) ) . '</a>';
			}
			// Keep an existing Settings link first, then ours, then the rest.
			$first = array();
			foreach ( $links as $k => $l ) {
				if ( is_string( $l ) && $a['settings'] && false !== strpos( $l, esc_url( admin_url( $a['settings'] ) ) ) ) {
					$first[] = $l;
					unset( $links[ $k ] );
				}
			}
			return array_merge( $first, $add, $links );
		}
	}

endif;
