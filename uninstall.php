<?php
/**
 * Uninstall cleanup for ForgeHub Top Trending Products.
 *
 * @package ForgeHub_Top_Trending_Products
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wpfh_ttp_settings' );
delete_option( 'wpfh_ttp_pro_settings' );
delete_option( 'wpfh_ttp_cache_version' );
