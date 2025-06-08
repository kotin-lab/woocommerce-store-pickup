<?php

/**
 * WooCommerce Store Pickup Uninstall Script
 * 
 * This file is called when the plugin is deleted from WordPress admin.
 * It cleans up all plugin data from the database.
 */

// If uninstall not called from WordPress, then exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Delete plugin options
delete_option('wc_store_store_locations');
delete_option('wc_store_pickup_settings');

// Delete plugin version option if it exists
delete_option('wc_store_pickup_version');

// Clean up order meta data (optional - you might want to keep this for order history)
global $wpdb;

// Uncomment the lines below if you want to remove all pickup-related order meta
// This will permanently delete pickup information from all orders
/*
$wpdb->delete(
    $wpdb->postmeta,
    array(
        'meta_key' => '_pickup_location_id'
    )
);

$wpdb->delete(
    $wpdb->postmeta,
    array(
        'meta_key' => '_pickup_location_data'
    )
);

$wpdb->delete(
    $wpdb->postmeta,
    array(
        'meta_key' => '_is_pickup_order'
    )
);
*/

// Clear any cached data
wp_cache_flush();

// Note: We intentionally keep order meta data to preserve order history
// This ensures that merchants can still see pickup information for past orders
// even after the plugin is uninstalled.
