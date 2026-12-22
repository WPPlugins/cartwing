<?php
/**
 * Removes plugin data when the plugin is deleted, if the shop owner chose to.
 *
 * @package GT_Side_Cart
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$gtsc_settings = get_option( 'gtsc_settings', array() );
if ( is_array( $gtsc_settings ) && ! empty( $gtsc_settings['delete_data'] ) ) {
	delete_option( 'gtsc_settings' );
	delete_transient( 'gtsc_fs_threshold' );
}
