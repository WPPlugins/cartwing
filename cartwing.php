<?php
/**
 * Plugin Name:       Cartwing – Side Cart for WooCommerce
 * Description:       Slide-out WooCommerce cart with a tiered rewards bar, free gifts, upsells, a coupon field and express checkout buttons. Fast, accessible, cache-friendly.
 * Version:           1.5.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Go Top Plugins
 * Author URI:        https://www.gotop.co.il/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cartwing
 * WC requires at least: 8.0
 * WC tested up to:   10.3
 *
 * @package GT_Side_Cart
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/class-gotop-plugin-meta.php';
Cartwing_Plugin_Meta::register(
	__FILE__,
	array(
		'domain'   => 'cartwing',
		'settings' => 'admin.php?page=gt-side-cart',
		'design'   => 'admin.php?page=gtsc-design',
		'docs'     => 'https://www.gotop.co.il/',
	)
);


define( 'GTSC_VERSION', '1.5.1' );
define( 'GTSC_FILE', __FILE__ );
define( 'GTSC_DIR', plugin_dir_path( __FILE__ ) );
define( 'GTSC_URL', plugin_dir_url( __FILE__ ) );

require_once GTSC_DIR . 'includes/class-gtsc-settings.php';
require_once GTSC_DIR . 'includes/class-gtsc-admin-ui.php';
require_once GTSC_DIR . 'includes/class-gtsc-admin.php';
require_once GTSC_DIR . 'includes/class-gtsc-frontend.php';
require_once GTSC_DIR . 'includes/class-gtsc-rest.php';
require_once GTSC_DIR . 'includes/class-gtsc-rewards.php';
require_once GTSC_DIR . 'includes/class-cartwing-gtd.php';
require_once GTSC_DIR . 'includes/class-gtsc-design.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Cartwing requires WooCommerce to be installed and active.', 'cartwing' ) . '</p></div>';
				}
			);
			return;
		}
		GTSC_Admin::init();
		GTSC_Frontend::init();
		GTSC_REST::init();
		add_action( 'woocommerce_init', array( 'GTSC_Rewards', 'init' ) );
		add_action( 'init', array( 'GTSC_Design', 'init' ), 5 );
		/**
		 * Fires when Cartwing is loaded. Add-ons (such as a Pro add-on) should hook here.
		 */
		do_action( 'gtsc_loaded' );
	}
);
