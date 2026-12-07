<?php
/**
 * Remove the WordPress-side settings on uninstall.
 *
 * @package RentalBench
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'rentalbench_storefront_slug' );
delete_option( 'rentalbench_checkout_page' );
delete_option( 'rentalbench_checkout_installation' );
delete_option( 'rentalbench_woo_installation' );
delete_post_meta_by_key( '_rentalbench_woo_mappings' );
