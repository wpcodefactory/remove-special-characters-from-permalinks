<?php
/**
 * Remove Special Characters From Permalinks - Old links.
 *
 * Every link the plugin changes is recorded (item, old link, new link, when, how, by whom) in the table
 * {prefix}trscfp_links, and visitors on an old link are sent to the item's current link with a 301. Requests are
 * answered only when WordPress would show "Page not found", the destination follows the item (it is looked up on
 * every visit), and paths are relative to the home address, so sites in a subfolder work too. Old links stored by 1.x
 * (post meta `_trscfp_original_post_name`) keep working. Child pages and child terms whose parent link changed are
 * found through the parent's record, at any depth, with page numbers, feeds and the query string kept.
 *
 * @version 2.0.0
 * @since   2.0.0
 * @author  WPFactory
 */

namespace WPFactory\RSCFP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

if ( ! class_exists( 'WPFactory\RSCFP\Links' ) ) {

	class Links {

		/**
		 * Table version; the table is created or updated when the stored version differs.
		 */
		const DB_VERSION = '1';

		/**
		 * Post meta where 1.x (and every save since) stores an item's link before the plugin cleaned it.
		 */
		const META = '_trscfp_original_post_name';

		/**
		 * Old links of items being saved, by post ID, waiting for the saved link.
		 *
		 * @var array
		 */
		private $pending = array();

		/**
		 * Links of categories and tags being saved, by term ID: slug and old link.
		 *
		 * @var array
		 */
		private $pending_terms = array();

		/**
		 * Whether change_term_slug() is saving: it adds its own record.
		 *
		 * @var bool
		 */
		private $own_change = false;

		/**
		 * Id of the last record added, 0 when the last call added none.
		 *
		 * @var int
		 */
		public $last_id = 0;

		/**
		 * Records that led to the redirect being sent (their visits are counted).
		 *
		 * @var array
		 */
		private $used = array();

		/**
		 * Call this method to get singleton.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @return Links
		 */
		public static function instance() {
			static $instance = null;
			if ( null === $instance ) {
				$instance = new self();
			}
			return $instance;
		}

		/**
		 * Hooks.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function init() {
			add_action( 'init', array( $this, 'maybe_install' ), 1 );
			add_action( 'pre_post_update', array( $this, 'remember_post_change' ), 10, 2 );
			add_action( 'post_updated', array( $this, 'record_post_change' ), 10, 3 );
			add_action( 'edit_terms', array( $this, 'remember_term_change' ), 10, 2 );
			add_action( 'edited_term', array( $this, 'record_term_change' ), 10, 3 );
			add_filter( 'old_slug_redirect_post_id', array( $this, 'skip_deleted_redirect' ) );
			add_action( 'template_redirect', array( $this, 'redirect_old_link' ), 11 );
			add_action( 'admin_footer-plugins.php', array( $this, 'deactivation_warning' ) );
		}

		/**
		 * The table name.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @return string
		 */
		public static function table() {
			global $wpdb;
			return $wpdb->prefix . 'trscfp_links';
		}

		/**
		 * Creates or updates the table when its version changed (on activation, and on the first load after an update).
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function maybe_install() {
			global $wpdb;
			if ( self::DB_VERSION === get_option( 'trscfp_db_version' ) ) {
				return;
			}
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			$table = self::table();
			dbDelta(
				"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  object_type varchar(20) NOT NULL DEFAULT 'post',
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  object_subtype varchar(32) NOT NULL DEFAULT '',
  old_path varchar(2000) NOT NULL DEFAULT '',
  old_hash char(32) NOT NULL DEFAULT '',
  new_path varchar(2000) NOT NULL DEFAULT '',
  source varchar(20) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_gmt datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
  status varchar(20) NOT NULL DEFAULT 'active',
  hits bigint(20) unsigned NOT NULL DEFAULT 0,
  last_hit_gmt datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY old_hash (old_hash),
  KEY object (object_type,object_id)
) {$wpdb->get_charset_collate()};"
			);
			update_option( 'trscfp_db_version', self::DB_VERSION );
		}

		/**
		 * A path in one form for comparing: relative to home, no slashes at the ends, each part encoded with lower case
		 * escapes (the form WordPress stores links in).
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $path Path, encoded or not.
		 *
		 * @return string
		 */
		public static function normalize( $path ) {
			$parts = explode( '/', rawurldecode( trim( (string) $path, '/' ) ) );
			return strtolower( implode( '/', array_map( 'rawurlencode', $parts ) ) );
		}

		/**
		 * A link relative to the home address.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $url Full link.
		 *
		 * @return string
		 */
		public static function relative_path( $url ) {
			return trim( (string) str_replace( trailingslashit( home_url() ), '', (string) $url ), '/' );
		}

		/**
		 * Remembers the link of a published item that is about to be cleaned; the change is recorded once it is saved.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param int    $post_id  Post ID.
		 * @param string $old_path Link before the change, relative to home.
		 * @param string $source   How: save, bulk, fix, ai.
		 */
		public function remember( $post_id, $old_path, $source = 'save' ) {
			$this->pending[ (int) $post_id ] = array( $old_path, $source );
		}

		/**
		 * Remembers the link of a published page when it gets another one by hand or with AI. WordPress sends visitors
		 * on from the old links of posts and products itself, but not of pages.
		 *
		 * @version 2.1.1
		 * @since   2.1.1
		 *
		 * @param int   $post_id Post ID.
		 * @param array $data    Post data about to be saved.
		 */
		public function remember_post_change( $post_id, $data ) {
			if ( isset( $this->pending[ (int) $post_id ] ) || ! is_array( $data ) || empty( $data['post_name'] ) || ! isset( $data['post_status'], $data['post_type'] ) || 'publish' !== $data['post_status'] || ! is_post_type_hierarchical( $data['post_type'] ) || ! is_post_type_viewable( $data['post_type'] ) ) {
				return;
			}
			$post = get_post( $post_id );
			if ( $post instanceof \WP_Post && 'publish' === $post->post_status && $post->post_name !== $data['post_name'] ) {
				$this->remember( $post_id, self::relative_path( get_permalink( $post ) ) );
			}
		}

		/**
		 * Records an item's change after WordPress saved it.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param int      $post_id     Post ID.
		 * @param \WP_Post $post_after  Saved post.
		 * @param \WP_Post $post_before Post before the save.
		 */
		public function record_post_change( $post_id, $post_after, $post_before ) {
			if ( ! isset( $this->pending[ $post_id ] ) ) {
				return;
			}
			list( $old_path, $source ) = $this->pending[ $post_id ];
			unset( $this->pending[ $post_id ] );
			$this->add( 'post', $post_id, $post_after->post_type, $old_path, self::relative_path( get_permalink( $post_after ) ), $source );
		}

		/**
		 * Remembers the link of a category or tag before it is saved.
		 *
		 * @version 2.1.1
		 * @since   2.1.1
		 *
		 * @param int    $term_id  Term ID.
		 * @param string $taxonomy Taxonomy.
		 */
		public function remember_term_change( $term_id, $taxonomy ) {
			if ( $this->own_change || ! is_taxonomy_viewable( $taxonomy ) ) {
				return;
			}
			$term = get_term( (int) $term_id, $taxonomy );
			$link = $term instanceof \WP_Term ? get_term_link( $term ) : '';
			if ( is_string( $link ) && '' !== $link ) {
				$this->pending_terms[ (int) $term_id ] = array( $term->slug, self::relative_path( $link ) );
			}
		}

		/**
		 * Records a category's or tag's new link, typed or written with AI, after WordPress saved it.
		 *
		 * @version 2.1.1
		 * @since   2.1.1
		 *
		 * @param int    $term_id  Term ID.
		 * @param int    $tt_id    Term taxonomy ID.
		 * @param string $taxonomy Taxonomy.
		 */
		public function record_term_change( $term_id, $tt_id, $taxonomy ) {
			if ( ! isset( $this->pending_terms[ (int) $term_id ] ) ) {
				return;
			}
			list( $old_slug, $old_path ) = $this->pending_terms[ (int) $term_id ];
			unset( $this->pending_terms[ (int) $term_id ] );
			$term = get_term( (int) $term_id, $taxonomy );
			$link = $term instanceof \WP_Term && $term->slug !== $old_slug ? get_term_link( $term ) : '';
			if ( is_string( $link ) && '' !== $link ) {
				$this->add( 'term', $term_id, $taxonomy, $old_path, self::relative_path( $link ), 'save' );
			}
		}

		/**
		 * Changes a term's link and records the change (used by the fix of existing links; WooCommerce attribute terms
		 * go through Pro).
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param int    $term_id  Term ID.
		 * @param string $taxonomy Taxonomy.
		 * @param string $slug     New slug, already unique.
		 * @param string $source   How: fix, ai.
		 *
		 * @return string|\WP_Error New slug.
		 */
		public function change_term_slug( $term_id, $taxonomy, $slug, $source = 'fix' ) {
			$term = get_term( (int) $term_id, $taxonomy );
			if ( ! $term instanceof \WP_Term ) {
				return new \WP_Error( 'trscfp_no_term', __( 'This category or tag no longer exists.', 'remove-special-characters-from-permalinks' ) );
			}
			$old              = self::relative_path( get_term_link( $term ) );
			$this->own_change = true;
			$result           = wp_update_term( $term->term_id, $taxonomy, array( 'slug' => $slug ) );
			$this->own_change = false;
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			clean_term_cache( $term->term_id, $taxonomy );
			$term = get_term( $term->term_id, $taxonomy );
			$this->add( 'term', $term->term_id, $taxonomy, $old, self::relative_path( get_term_link( $term ) ), $source );
			return $term->slug;
		}

		/**
		 * Adds a record when the link really changed.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $type     post or term.
		 * @param int    $id       Object ID.
		 * @param string $subtype  Post type or taxonomy.
		 * @param string $old_path Old link, relative to home.
		 * @param string $new_path New link, relative to home.
		 * @param string $source   How the link changed.
		 *
		 * @return int Record ID, 0 when nothing changed.
		 */
		public function add( $type, $id, $subtype, $old_path, $new_path, $source ) {
			global $wpdb;
			$this->last_id = 0;
			$old = self::normalize( $old_path );
			$new = self::normalize( $new_path );
			if ( '' === $old || $old === $new || 0 === strpos( $old, '%3fp%3d' ) ) {
				return 0;
			}
			$this->maybe_install();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			$wpdb->insert(
				self::table(),
				array(
					'object_type'    => $type,
					'object_id'      => (int) $id,
					'object_subtype' => (string) $subtype,
					'old_path'       => $old,
					'old_hash'       => md5( $old ),
					'new_path'       => $new,
					'source'         => (string) $source,
					'user_id'        => get_current_user_id(),
					'created_gmt'    => current_time( 'mysql', true ),
					'status'         => 'active',
				)
			);
			$this->last_id = (int) $wpdb->insert_id;
			return $this->last_id;
		}

		/**
		 * Sends visitors from an old link to the item's current link (301), only on a "Page not found".
		 *
		 * Runs after WordPress's own old slug redirect (priority 10), so posts and products keep using it.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function redirect_old_link() {
			global $wp, $wpdb;
			if ( ! is_404() || empty( $wp->request ) || ! Settings::on( 'keep_old_links' ) ) {
				return;
			}
			$request = trim( (string) $wp->request, '/' );
			if ( '' === $request ) {
				return;
			}
			$this->used = array();
			$target     = $this->resolve( $request, 0 );
			if ( ! $target || self::normalize( self::relative_path( $target ) ) === self::normalize( $request ) ) {
				return;
			}
			$query = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passed on as it came; wp_safe_redirect() sanitizes the link.
			if ( '' !== $query ) {
				$target .= ( false === strpos( $target, '?' ) ? '?' : '&' ) . $query;
			}
			foreach ( array_unique( $this->used ) as $id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Visit count on our own table (name from $wpdb->prefix).
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET hits = hits + 1, last_hit_gmt = %s WHERE id = %d', current_time( 'mysql', true ), $id ) );
			}
			wp_safe_redirect( $target, 301, 'Remove Special Characters From Permalinks' );
			exit;
		}

		/**
		 * The current link for an old path, or null.
		 *
		 * The whole path is looked up first. Otherwise the longest start of the path that was an item's old link is
		 * swapped for that item's current link, and the result is checked: an existing child page or child term, a page
		 * number or feed of the item, or another old link (a child moved as well), up to five levels.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $path  Path relative to home.
		 * @param int    $depth Levels already followed.
		 *
		 * @return string|null
		 */
		public function resolve( $path, $depth = 0 ) {
			if ( $depth > 5 ) {
				return null;
			}
			$found = $this->find( $path );
			if ( $found ) {
				return $found['url'];
			}
			$parts = explode( '/', trim( $path, '/' ) );
			for ( $i = count( $parts ) - 1; $i > 0; $i-- ) {
				$parent = $this->find( implode( '/', array_slice( $parts, 0, $i ) ) );
				if ( ! $parent ) {
					continue;
				}
				$rest  = implode( '/', array_slice( $parts, $i ) );
				$moved = trim( self::relative_path( $parent['url'] ), '/' ) . '/' . $rest;
				if ( self::normalize( $moved ) === self::normalize( $path ) ) {
					continue;
				}
				$url = $this->existing( $moved, $parent );
				if ( ! $url && preg_match( '#^(page/\d+|comment-page-\d+|\d+|feed(/[a-z0-9_-]+)?|embed|amp)$#i', $rest ) ) {
					$url = user_trailingslashit( trailingslashit( home_url() ) . $moved );
				}
				if ( ! $url ) {
					$url = $this->resolve( $moved, $depth + 1 );
				}
				if ( $url ) {
					return $url;
				}
			}
			return null;
		}

		/**
		 * The item that had $path as its link: own records first (newest first), then the links stored by 1.x. An old link
		 * whose redirect was deleted has none, also when 1.x or a save stored it.
		 *
		 * @version 2.1.1
		 * @since   2.0.0
		 *
		 * @param string $path Path relative to home.
		 *
		 * @return array|null type (post or term), object, url.
		 */
		private function find( $path ) {
			global $wpdb;
			$norm = self::normalize( $path );
			if ( '' === $norm ) {
				return null;
			}
			if ( self::DB_VERSION === get_option( 'trscfp_db_version' ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table (name from $wpdb->prefix), 404s only.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, object_type, object_id, old_path, status FROM ' . self::table() . " WHERE old_hash = %s AND status IN ('active','removed') ORDER BY status, id DESC LIMIT 10", md5( $norm ) ) );
				foreach ( $rows as $row ) {
					if ( 'removed' === $row->status ) {
						return null;
					}
					$item = $row->old_path === $norm ? $this->live( $row->object_type, (int) $row->object_id ) : null;
					if ( $item ) {
						$this->used[] = (int) $row->id;
						return $item;
					}
				}
			}
			$post = $this->find_in_meta( $path );
			return $post ? $this->live( 'post', $post->ID ) : null;
		}

		/**
		 * Stops WordPress's own redirect of an old post or product link too, when its redirect was deleted.
		 *
		 * @version 2.1.1
		 * @since   2.1.1
		 *
		 * @param int $post_id Post WordPress found for the old link.
		 *
		 * @return int The post, 0 for no redirect.
		 */
		public function skip_deleted_redirect( $post_id ) {
			global $wp, $wpdb;
			if ( ! $post_id || empty( $wp->request ) || self::DB_VERSION !== get_option( 'trscfp_db_version' ) ) {
				return $post_id;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table (name from $wpdb->prefix), old links only.
			$status = $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM ' . self::table() . " WHERE old_hash = %s AND status IN ('active','removed') ORDER BY status LIMIT 1", md5( self::normalize( $wp->request ) ) ) );
			return 'removed' === $status ? 0 : $post_id;
		}

		/**
		 * The published item whose old link (post meta, written by 1.x and by every save) is $path, compared in every
		 * form the path can arrive in, newest first.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $path Path relative to home.
		 *
		 * @return \WP_Post|null
		 */
		private function find_in_meta( $path ) {
			global $wpdb;
			$path          = trim( $path, '/' );
			$lower_escapes = preg_replace_callback(
				'/%[0-9a-f]{2}/i',
				function ( $m ) {
					return strtolower( $m[0] );
				},
				$path
			);
			$forms         = array_values( array_unique( array( $path, $lower_escapes, rawurldecode( $path ), self::normalize( $path ) ) ) );
			$placeholders  = implode( ',', array_fill( 0, count( $forms ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Runs on 404s only; placeholders are built above.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value IN ($placeholders) ORDER BY meta_id DESC", array_merge( array( self::META ), $forms ) ) );
			foreach ( $ids as $id ) {
				$post = get_post( (int) $id );
				if ( $post && 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) ) {
					return $post;
				}
			}
			return null;
		}

		/**
		 * A published post or a term of a public taxonomy, with its current link.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $type post or term.
		 * @param int    $id   Object ID.
		 *
		 * @return array|null
		 */
		private function live( $type, $id ) {
			if ( 'term' === $type ) {
				$term = get_term( $id );
				if ( $term instanceof \WP_Term && is_taxonomy_viewable( $term->taxonomy ) ) {
					$url = get_term_link( $term );
					return is_wp_error( $url ) ? null : array( 'type' => 'term', 'object' => $term, 'url' => $url );
				}
				return null;
			}
			$post = get_post( $id );
			if ( $post && 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) ) {
				return array( 'type' => 'post', 'object' => $post, 'url' => get_permalink( $post ) );
			}
			return null;
		}

		/**
		 * The link of an existing child page or child term at $moved, below the item found for its parent.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $moved  Path with the parent's current link.
		 * @param array  $parent What find() returned for the parent.
		 *
		 * @return string|null
		 */
		private function existing( $moved, $parent ) {
			if ( 'term' === $parent['type'] ) {
				$parts = explode( '/', $moved );
				$last  = end( $parts );
				$terms = get_terms(
					array(
						'taxonomy'   => $parent['object']->taxonomy,
						'slug'       => array_unique( array( $last, strtolower( $last ), rawurldecode( $last ) ) ),
						'hide_empty' => false,
					)
				);
				foreach ( is_array( $terms ) ? $terms : array() as $term ) {
					$url = get_term_link( $term );
					if ( ! is_wp_error( $url ) && self::normalize( self::relative_path( $url ) ) === self::normalize( $moved ) ) {
						return $url;
					}
				}
				return null;
			}
			$page = get_page_by_path( rawurldecode( $moved ), OBJECT, get_post_types( array( 'hierarchical' => true ) ) );
			return ( $page && 'publish' === $page->post_status ) ? get_permalink( $page ) : null;
		}

		/**
		 * @return int Old links this plugin forwards (records still active).
		 */
		public function count_active() {
			global $wpdb;
			if ( self::DB_VERSION !== get_option( 'trscfp_db_version' ) ) {
				return 0;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table (name from $wpdb->prefix), plugin screen only.
			return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE status = 'active'" );
		}

		public function count_forwarded_only_here() {
			global $wpdb;
			$types = array_values( get_post_types( array( 'hierarchical' => true ) ) );
			if ( ! $types ) {
				return 0;
			}
			$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			$table = self::DB_VERSION === get_option( 'trscfp_db_version' ) ? self::table() : '';
			$ids   = "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s";
			if ( '' !== $table ) {
				$ids .= " UNION SELECT object_id FROM {$table} WHERE object_type = 'post' AND status = 'active'";
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugins screen only; placeholders are built above, the table is our own.
			$pages = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN ({$ids}) o ON o.post_id = p.ID WHERE p.post_status = 'publish' AND p.post_type IN ($in)", array_merge( array( self::META ), $types ) ) );
			$terms = 0;
			if ( '' !== $table ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table (name from $wpdb->prefix), Plugins screen only.
				$terms = (int) $wpdb->get_var( 'SELECT COUNT(DISTINCT object_id) FROM ' . self::table() . " WHERE object_type = 'term' AND status = 'active'" );
			}
			return $pages + $terms;
		}

		/**
		 * Before the plugin is deactivated on the Plugins screen, says how many old links stop forwarding.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function deactivation_warning() {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			$count = $this->count_forwarded_only_here();
			if ( ! $count ) {
				return;
			}
			$message = sprintf(
				/* translators: %s: number of pages and categories */
				_n(
					'%s page or category has an old link that forwards to its new link only while this plugin is active (child pages included). Deactivate anyway?',
					'%s pages and categories have old links that forward to their new links only while this plugin is active (child pages included). Deactivate anyway?',
					$count,
					'remove-special-characters-from-permalinks'
				),
				number_format_i18n( $count )
			);
			$plugins = array(
				'remove-special-characters-from-permalinks/remove-special-characters-from-permalinks.php',
				'remove-special-characters-from-permalinks-pro/remove-special-characters-from-permalinks-pro.php',
			);
			?>
			<script>
			( function () {
				var plugins = <?php echo wp_json_encode( $plugins ); ?>, message = <?php echo wp_json_encode( $message ); ?>;
				plugins.forEach( function ( plugin ) {
					var link = document.querySelector( 'tr[data-plugin="' + plugin + '"] .deactivate a' );
					if ( link ) {
						link.setAttribute( 'data-trscfp-warning', message );
						link.addEventListener( 'click', function ( event ) {
							if ( ! window.confirm( message ) ) {
								event.preventDefault();
							}
						} );
					}
				} );
			} )();
			</script>
			<?php
		}
	}
}
