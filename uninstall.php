<?php
/**
 * Deletes the plugin's transients. The plugin stores nothing else.
 *
 * @package obo-travel
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Deletes every obo_travel_ transient of the current site.
 */
function obo_travel_delete_transients(): void {
	global $wpdb;
	$prefix = '_transient_obo_travel_';
	$names  = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
			$wpdb->esc_like( $prefix ) . '%'
		)
	);
	foreach ( (array) $names as $name ) {
		if ( is_string( $name ) && str_starts_with( $name, $prefix ) ) {
			delete_transient( substr( $name, strlen( '_transient_' ) ) );
		}
	}
}

if ( is_multisite() ) {
	$obo_travel_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $obo_travel_sites as $obo_travel_site_id ) {
		switch_to_blog( (int) $obo_travel_site_id );
		obo_travel_delete_transients();
		restore_current_blog();
	}
} else {
	obo_travel_delete_transients();
}
