<?php
/**
 * Remove Special Characters From Permalinks - Core Class
 *
 * @version 1.1.2
 * @since   1.0.0
 * @author  WPFactory
 */

namespace WPFactory\RSCFP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

if ( ! class_exists( 'WPFactory\RSCFP\Core' ) ) {

	class Core {

		public $plugin_info = array();

		/**
		 * Call this method to get singleton
		 * @return Core
		 */
		public static function instance() {
			static $instance = false;
			if ( $instance === false ) {
				$instance = new static();
			}

			return $instance;
		}

		/**
		 * Setups plugin
		 *
		 * @version 1.0.0
		 * @since 1.0.0
		 *
		 * @param $args
		 */
		public function setup( $args ) {
			$args = wp_parse_args( $args, array(
				'path' => '' // __FILE__
			) );

			$this->plugin_info = $args;
		}

		/**
		 * Gets plugin url
		 *
		 * @version 1.0.0
		 * @since 1.0.0
		 *
		 * @return string
		 */
		public function get_plugin_url() {
			$path = $this->plugin_info['path'];

			return plugin_dir_url( $path );
		}

		/**
		 * Gets plugins dir
		 *
		 * @version 1.0.0
		 * @since 1.0.0
		 *
		 * @return string
		 */
		public function get_plugin_dir() {
			$path = $this->plugin_info['path'];

			return untrailingslashit( plugin_dir_path( $path ) ) . DIRECTORY_SEPARATOR;;
		}

		/**
		 * Initializes
		 *
		 * @version 1.0.5
		 * @since   1.0.0
		 * @todo Take a look at utf8_uri_encode() on formatting.php
		 *
		 * @return Core
		 */
		public function init() {
			$this->set_admin();
			$this->handle_localization();
			$this->set_wp_admin_notices();
			add_filter( 'wp_insert_post_data', array( $this, 'insert_post_data' ), 10, 3 );
			add_action( 'template_redirect', array( $this, 'redirect_old_link' ), 11 );
		}

		/**
		 * Sends visitors from a link the plugin cleaned to the item's current link (301).
		 *
		 * Runs after WordPress's own old slug redirect (priority 10), so posts and products keep using it; pages and
		 * anything else are found through the path stored in `_trscfp_original_post_name` when the link was cleaned.
		 * A child page's old link starts with its parent's old link: when the whole path is not stored, the longest
		 * stored start is swapped for that parent's current path and the rest is looked up again.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function redirect_old_link() {
			global $wp;
			if ( ! is_404() || empty( $wp->request ) ) {
				return;
			}
			$request = trim( (string) $wp->request, '/' );
			if ( '' === $request ) {
				return;
			}
			$post = $this->find_cleaned_item( $request );
			if ( ! $post ) {
				$parts = explode( '/', $request );
				for ( $i = count( $parts ) - 1; $i > 0 && ! $post; $i-- ) {
					$parent = $this->find_cleaned_item( implode( '/', array_slice( $parts, 0, $i ) ) );
					if ( ! $parent ) {
						continue;
					}
					$moved = trim( $this->relative_path( get_permalink( $parent ) ), '/' ) . '/' . implode( '/', array_slice( $parts, $i ) );
					$post  = $this->find_cleaned_item( $moved );
					if ( ! $post ) {
						$page = get_page_by_path( rawurldecode( $moved ), OBJECT, get_post_types( array( 'hierarchical' => true ) ) );
						$post = ( $page && 'publish' === $page->post_status ) ? $page : null;
					}
				}
			}
			if ( ! $post ) {
				return;
			}
			$target = get_permalink( $post );
			if ( ! $target || in_array( rawurldecode( trim( $this->relative_path( $target ), '/' ) ), array( rawurldecode( $request ) ), true ) ) {
				return;
			}
			wp_safe_redirect( $target, 301, 'Remove Special Characters From Permalinks' );
			exit;
		}

		/**
		 * The published item whose link the plugin cleaned away from $path, compared in every form the path can arrive
		 * in (as sent, lower case escapes, decoded, encoded), newest first.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $path Path relative to the home URL, no slashes at the ends.
		 *
		 * @return \WP_Post|null
		 */
		private function find_cleaned_item( $path ) {
			global $wpdb;
			$lower_escapes = preg_replace_callback(
				'/%[0-9a-f]{2}/i',
				function ( $m ) {
					return strtolower( $m[0] );
				},
				$path
			);
			$decoded       = rawurldecode( $path );
			$encoded       = strtolower( implode( '/', array_map( 'rawurlencode', explode( '/', $decoded ) ) ) );
			$forms         = array_values( array_unique( array( $path, $lower_escapes, $decoded, $encoded ) ) );
			$placeholders  = implode( ',', array_fill( 0, count( $forms ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Runs on 404s only; placeholders are built above.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value IN ($placeholders) ORDER BY meta_id DESC", array_merge( array( '_trscfp_original_post_name' ), $forms ) ) );
			foreach ( $ids as $id ) {
				$post = get_post( (int) $id );
				if ( $post && 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) ) {
					return $post;
				}
			}
			return null;
		}

		/**
		 * A link relative to the home URL.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $url Full link.
		 *
		 * @return string
		 */
		private function relative_path( $url ) {
			return (string) str_replace( trailingslashit( home_url() ), '', (string) $url );
		}

		/**
		 * insert_post_data.
		 *
		 * @version 1.0.5
		 * @since   1.0.5
		 *
		 * @param $data
		 * @param $postarr
		 * @param $unsanitized_postarr
		 *
		 * @return mixed
		 */
		function insert_post_data( $data, $postarr, $unsanitized_postarr ) {
			if (
				empty( $post_id = isset( $postarr['ID'] ) ? $postarr['ID'] : ( isset( $postarr['post_ID'] ) ? $postarr['post_ID'] : null ) )
				|| 'revision' == $postarr['post_type']
				|| ! preg_match( "/[^a-zA-Z0-9\-\_.]/i", urldecode( $data['post_name'] ) )
			) {
				return $data;
			}
			$site_url            = trailingslashit( get_home_url() );
			$post_permalink_full = get_permalink( $post_id );
			$post_permalink      = untrailingslashit( str_replace( $site_url, '', $post_permalink_full ) );
			update_post_meta( $post_id, '_trscfp_original_post_name', $post_permalink );
			$url_decoded       = urldecode( $data['post_name'] );
			$new_post_name     = remove_accents( $url_decoded );
			$new_post_name     = preg_replace( "/[^a-zA-Z0-9\-\_.]/", "", $new_post_name );
			$new_post_name     = sanitize_title_with_dashes( $new_post_name );
			if ( '' !== $new_post_name ) {
				// WordPress made the link unique before this filter; the cleaned link must be unique too, or two items
				// share one link and the next save moves the other one to "-2".
				$new_post_name = wp_unique_post_slug( $new_post_name, $post_id, $data['post_status'], $data['post_type'], $data['post_parent'] );
			}
			$data['post_name'] = $new_post_name;
			return $data;
		}

		/**
		 * Sets admin
		 * @version 1.0.3
		 * @since 1.0.3
		 */
		private function set_wp_admin_notices() {
			$notices = new Notices();
			$notices->init();
		}

		/**
		 * Sets admin
		 * @version 1.0.3
		 * @since 1.0.3
		 */
		private function set_admin() {
			// Add settings link on plugins page
			$path = $this->plugin_info['path'];
			add_filter( 'plugin_action_links_' . plugin_basename( $path ), array( $this, 'add_action_links' ) );
		}

		/**
		 * Handle Localization
		 *
		 * @version 1.1.2
		 * @since   1.0.1
		 */
		public function handle_localization() {
			$domain = 'remove-special-characters-from-permalinks';
			$locale = apply_filters( 'plugin_locale', get_locale(), $domain ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP core filter; prefixing it would break localization compatibility.
			if ( $loaded = load_textdomain( $domain, trailingslashit( WP_LANG_DIR ) . 'plugins' . '/' . $domain . '/' . $domain . '-' . $locale . '.mo' ) ) {
				return $loaded;
			} else {
				load_plugin_textdomain( $domain, false, dirname( plugin_basename( $this->plugin_info['path'] ) ) . '/src/languages/' );
			}
		}

		/**
		 * Adds action links
		 *
		 * @version 1.0.3
		 * @since 1.0.3
		 *
		 * @param $links
		 *
		 * @return array
		 */
		public function add_action_links( $links ) {
			$mylinks = array(
				'<a target="_blank" href="https://wpfactory.com/item/remove-special-characters-from-permalinks-wordpress-plugin/">' . __( 'Pro Version', 'remove-special-characters-from-permalinks' ) . '</a>',
			);
			return array_merge( $mylinks, $links );
		}

	}
}