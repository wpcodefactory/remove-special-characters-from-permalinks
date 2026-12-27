<?php
/**
 * Remove Special Characters From Permalinks - Uninstall.
 *
 * Runs when the plugin is deleted from the Plugins screen. By default it keeps everything: the cleaned links stay as
 * they are, and the old links (post meta and the old links table) and the settings stay, so a reinstall picks up where
 * it left off. Only when "Delete all plugin data when the plugin is deleted" is on (option trscfp_settings, key
 * delete_data) are the settings, the old links table and the stored old links removed, site by site, and only when
 * the other edition (free or Pro) is not installed, because both use the same data. Links are never changed back.
 *
 * Self-contained on purpose: the plugin's classes are not loaded during uninstall. Pro runs this same file from its
 * bundled copy.
 *
 * @version 2.1.1
 * @since   2.0.0
 *
 * @author  WPFactory
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$trscfp_uninstall = function () {
	global $wpdb;

	// Both editions share the data: keep it while the other edition is still installed (active or not). The plugin
	// being deleted is the folder this file sits in (free, or Pro running its bundled copy). WP_UNINSTALL_PLUGIN is not
	// used: when both editions are deleted together it keeps the first one's name. The file check skips a plugin that
	// get_plugins() still lists from its cache after an earlier delete in the same request.
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$self     = strtok( plugin_basename( __FILE__ ), '/' );
	$editions = array( 'remove-special-characters-from-permalinks.php', 'remove-special-characters-from-permalinks-pro.php' );
	foreach ( array_keys( get_plugins() ) as $plugin_file ) {
		if (
			dirname( $plugin_file ) !== $self &&
			in_array( basename( $plugin_file ), $editions, true ) &&
			file_exists( WP_PLUGIN_DIR . '/' . $plugin_file )
		) {
			return;
		}
	}

	$site_ids = is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 );
	foreach ( $site_ids as $site_id ) {
		if ( $site_id ) {
			switch_to_blog( $site_id );
		}
		$settings = get_option( 'trscfp_settings' );
		if ( is_array( $settings ) && isset( $settings['delete_data'] ) && 'on' === $settings['delete_data'] ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}trscfp_links" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table, removed on request.
			delete_post_meta_by_key( '_trscfp_original_post_name' );
			foreach ( array( 'trscfp_settings', 'trscfp_db_version', 'trscfp_general', 'trscfp_on_activation', 'trscfp_ai_answers', 'trscfp_fix_run' ) as $option ) {
				delete_option( $option );
			}
			delete_transient( 'trscfp_fix_counts' );
		}
		if ( $site_id ) {
			restore_current_blog();
		}
	}
};
$trscfp_uninstall();
unset( $trscfp_uninstall );
