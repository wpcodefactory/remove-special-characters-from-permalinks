<?php
/**
 * Plugin Name: Remove Special Characters From Permalinks: Transliteration, Redirects & AI Slugs
 * Plugin URI: https://wordpress.org/plugins/remove-special-characters-from-permalinks/
 * Description: Turn titles in any language into clean, readable links, keep old links working with redirects, and write links with AI.
 * Version: 2.1.1
 * Requires at least: 5.3
 * Requires PHP: 7.4
 * Author: WPFactory
 * Author URI: https://wpfactory.com
 * License: GNU General Public License v3.0
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: remove-special-characters-from-permalinks
 * Domain Path: /src/languages 
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

if ( ! function_exists( 'trscfp_is_plugin_active' ) ) {
	/**
	 * trscfp_is_plugin_active.
	 *
	 * @version 1.1.2
	 * @since   1.0.6
	 */
	function trscfp_is_plugin_active( $plugin ) {
		return ( function_exists( 'is_plugin_active' ) ? is_plugin_active( $plugin ) :
			(
				in_array( $plugin, apply_filters( 'active_plugins', ( array ) get_option( 'active_plugins', array() ) ) ) || // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy WP core filter; prefixing it would break compatibility.
				( is_multisite() && array_key_exists( $plugin, ( array ) get_site_option( 'active_sitewide_plugins', array() ) ) )
			)
		);
	}
}

// Works on every site, with or without WooCommerce. The free plugin stands down while Pro runs: Pro bundles this same
// file in its vendor folder and loads it itself, so only the copy in its own plugin folder checks for Pro.
if (
	'remove-special-characters-from-permalinks/remove-special-characters-from-permalinks.php' === plugin_basename( __FILE__ ) &&
	trscfp_is_plugin_active( 'remove-special-characters-from-permalinks-pro/remove-special-characters-from-permalinks-pro.php' )
) {
	return;
}

// Composer autoload
if ( ! class_exists( '\WPFactory\RSCFP\Core' ) ) {
	require_once plugin_dir_path( __FILE__ ) . 'vendor/autoload.php';
}

$plugin = \WPFactory\RSCFP\Core::instance();
$plugin->setup( array(
	'path' => __FILE__
) );
if ( true === apply_filters( 'trscfp_init', true ) ) {
	$plugin->init();
}

// Custom deactivation/activation hooks.
register_activation_hook( __FILE__, function ( $network_wide = false ) {
	add_option( 'trscfp_on_activation', 'yes' );
	\WPFactory\RSCFP\Core::activate( $network_wide );
} );
register_deactivation_hook( __FILE__, function () {
	do_action( 'trscfp_on_deactivation' );
} );
add_action( 'admin_init', function () {
	if ( is_admin() && 'yes' === get_option( 'trscfp_on_activation' ) ) {
		delete_option( 'trscfp_on_activation' );
		do_action( 'trscfp_on_activation' );
	}
} );