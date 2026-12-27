<?php
/**
 * Remove Special Characters From Permalinks - Fix existing links.
 *
 * Finds links that the cleaner would change, previews the new link of each one, fixes the ones the owner keeps in
 * batches (by AJAX while the screen is open, by WP-Cron after it closes), and undoes a run or a single change.
 *
 * @version 2.0.0
 * @since   2.0.0
 * @author  WPFactory
 */

namespace WPFactory\RSCFP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

if ( ! class_exists( 'WPFactory\RSCFP\Fix' ) ) {

	class Fix {

		const RUN    = 'trscfp_fix_run';
		const LOCK   = 'trscfp_fix_lock';
		const CRON   = 'trscfp_fix_cron';
		const COUNTS = 'trscfp_fix_counts';
		const BATCH  = 10;
		const MAX    = 2000;
		const CHUNK  = 2000;

		/**
		 * @var Fix
		 */
		private static $instance;

		/**
		 * Whether the scan also lists links the cleaner keeps (letters with no table), for AI.
		 *
		 * @var bool
		 */
		private $with_ai = false;

		/**
		 * @return Fix
		 */
		public static function instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		public function init() {
			add_action( self::CRON, array( $this, 'cron' ) );
			foreach ( array( 'save_post', 'deleted_post', 'created_term', 'edited_term', 'delete_term' ) as $hook ) {
				add_action( $hook, array( $this, 'forget_counts' ) );
			}
			if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
				\WP_CLI::add_command( 'clean-links', '\WPFactory\RSCFP\CLI' );
			}
		}

		/**
		 * Groups shown as tiles: key => labels.
		 *
		 * @return array
		 */
		public static function groups() {
			return array(
				'posts'      => __( 'Posts', 'remove-special-characters-from-permalinks' ),
				'pages'      => __( 'Pages', 'remove-special-characters-from-permalinks' ),
				'products'   => __( 'Products', 'remove-special-characters-from-permalinks' ),
				'categories' => __( 'Categories', 'remove-special-characters-from-permalinks' ),
				'tags'       => __( 'Tags', 'remove-special-characters-from-permalinks' ),
			);
		}

		/**
		 * @param string $group Group key.
		 * @param int    $count Number.
		 * @return string "3 posts" and the like.
		 */
		public static function group_count( $group, $count ) {
			$count = (int) $count;
			switch ( $group ) {
				case 'pages':
					/* translators: %s: number of pages */
					return sprintf( _n( '%s page', '%s pages', $count, 'remove-special-characters-from-permalinks' ), number_format_i18n( $count ) );
				case 'products':
					/* translators: %s: number of products */
					return sprintf( _n( '%s product', '%s products', $count, 'remove-special-characters-from-permalinks' ), number_format_i18n( $count ) );
				case 'categories':
					/* translators: %s: number of categories */
					return sprintf( _n( '%s category', '%s categories', $count, 'remove-special-characters-from-permalinks' ), number_format_i18n( $count ) );
				case 'tags':
					/* translators: %s: number of tags */
					return sprintf( _n( '%s tag', '%s tags', $count, 'remove-special-characters-from-permalinks' ), number_format_i18n( $count ) );
				default:
					/* translators: %s: number of posts */
					return sprintf( _n( '%s post', '%s posts', $count, 'remove-special-characters-from-permalinks' ), number_format_i18n( $count ) );
			}
		}

		/**
		 * @return string[] Post types whose links can be fixed.
		 */
		public function post_types() {
			$types = array();
			foreach ( get_post_types() as $type ) {
				if ( 'attachment' !== $type && is_post_type_viewable( $type ) && Settings::cleans_post_type( $type ) ) {
					$types[] = $type;
				}
			}
			return (array) apply_filters( 'trscfp_fix_post_types', $types );
		}

		/**
		 * @return string[] Taxonomies whose links can be fixed. Never WooCommerce attribute terms.
		 */
		public function taxonomies() {
			$taxonomies = array();
			foreach ( get_taxonomies() as $taxonomy ) {
				if ( 0 !== strpos( $taxonomy, 'pa_' ) && 'post_format' !== $taxonomy && is_taxonomy_viewable( $taxonomy ) && Settings::cleans_taxonomy( $taxonomy ) ) {
					$taxonomies[] = $taxonomy;
				}
			}
			return (array) apply_filters( 'trscfp_fix_taxonomies', $taxonomies );
		}

		/**
		 * @param string $kind 'post' or 'term'.
		 * @param string $sub  Post type or taxonomy.
		 * @return string Group key.
		 */
		public static function group_of( $kind, $sub ) {
			if ( 'term' === $kind ) {
				return is_taxonomy_hierarchical( $sub ) ? 'categories' : 'tags';
			}
			if ( 'page' === $sub ) {
				return 'pages';
			}
			return 'product' === $sub ? 'products' : 'posts';
		}

		/**
		 * Every item whose link the cleaner would change.
		 *
		 * @param bool $include_private Also drafts, private, pending and scheduled posts.
		 * @param int  $limit           Most items per kind.
		 * @param bool $with_ai         Also links that keep letters with no table, which only AI can make readable. They
		 *                              fill the places left under the limit, newest first.
		 * @return array Rows: kind, id, sub, group, title, meta, status, current (link shown), prefix, slug (clean, unique),
		 *               clean (before the unique check), taken, flag ('' or empty, letters, long), script.
		 */
		public function scan( $include_private = false, $limit = self::MAX, $with_ai = false ) {
			global $wpdb;
			$this->with_ai = (bool) $with_ai;
			$core  = Core::instance();
			$rows  = array();
			$types = $this->post_types();
			if ( $types ) {
				$statuses = $include_private ? array( 'publish', 'private', 'future', 'draft', 'pending' ) : array( 'publish' );
				$in_types = implode( ',', array_fill( 0, count( $types ), '%s' ) );
				$in_stat  = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
				$rows     = $this->collect(
					(int) $limit,
					function ( $below ) use ( $wpdb, $types, $statuses, $in_types, $in_stat ) {
						// Without the content: most of these links may be ones the cleaner keeps.
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Placeholders built above; the screen shows live data.
						return $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_author, post_date, post_title, post_status, post_name, post_parent, post_type FROM {$wpdb->posts} WHERE post_type IN ($in_types) AND post_status IN ($in_stat) AND post_name <> '' AND post_name REGEXP %s AND ID < %d ORDER BY ID DESC LIMIT %d", array_merge( $types, $statuses, array( '[^-a-zA-Z0-9_.]', $below, self::CHUNK ) ) ) );
					},
					function ( $found ) use ( $core ) {
						return $this->kept( 'post', new \WP_Post( $found ), $found->post_name, $core ) ? null : $this->post_row( get_post( (int) $found->ID ), $core );
					},
					'ID'
				);
			}
			$taxonomies = $this->taxonomies();
			if ( $taxonomies ) {
				$in = implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) );
				$rows = array_merge(
					$rows,
					$this->collect(
						(int) $limit,
						function ( $below ) use ( $wpdb, $taxonomies, $in ) {
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Placeholders built above; the screen shows live data.
							return $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, t.name, t.slug, tt.term_taxonomy_id, tt.taxonomy, tt.parent, tt.count FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy IN ($in) AND t.slug REGEXP %s AND tt.term_taxonomy_id < %d ORDER BY tt.term_taxonomy_id DESC LIMIT %d", array_merge( $taxonomies, array( '[^-a-zA-Z0-9_.]', $below, self::CHUNK ) ) ) );
						},
						function ( $found ) use ( $core ) {
							return $this->kept( 'term', new \WP_Term( $found ), $found->slug, $core ) ? null : $this->term_row( get_term( (int) $found->term_id, $found->taxonomy ), $core );
						},
						'term_taxonomy_id'
					)
				);
			}
			return $rows;
		}

		/**
		 * Reads links in parts, newest first, until there are enough rows or no links left. A site can have thousands of
		 * links the cleaner keeps (Chinese, for example); they do not use up the limit.
		 *
		 * @since 2.1.1
		 *
		 * @param int      $limit Most rows.
		 * @param callable $read  Gets an ID, returns the next part below it.
		 * @param callable $build Gets a found link, returns its row or null.
		 * @param string   $id    ID field.
		 * @return array Rows, newest first.
		 */
		private function collect( $limit, $read, $build, $id ) {
			$rows  = array();
			$clean = 0;
			$ai    = array();
			$below = PHP_INT_MAX;
			do {
				$part = $read( $below );
				foreach ( $part as $found ) {
					$below = (int) $found->$id;
					$row   = $build( $found );
					if ( ! $row ) {
						continue;
					}
					$rows[] = $row;
					if ( $row['clean'] === $row['from'] ) {
						$ai[] = count( $rows ) - 1;
						if ( count( $ai ) >= $limit ) {
							$this->with_ai = false; // Enough links only AI can change; go on looking for the others.
						}
					} elseif ( ++$clean >= $limit ) {
						break 2;
					}
				}
			} while ( count( $part ) >= self::CHUNK );
			$this->with_ai = $this->with_ai || $ai;
			foreach ( array_reverse( $ai ) as $n ) {
				if ( count( $rows ) <= $limit ) {
					break;
				}
				unset( $rows[ $n ] );
			}
			return array_values( $rows );
		}

		/**
		 * Whether the cleaner and the rules keep a link, so it needs no row. Checked before the item is loaded.
		 *
		 * @since 2.1.1
		 *
		 * @param string            $kind post or term.
		 * @param \WP_Post|\WP_Term $item Item, without its content.
		 * @param string            $slug Its link part.
		 * @param Core              $core Cleaner.
		 * @return bool
		 */
		private function kept( $kind, $item, $slug, $core ) {
			/** This filter is documented in src/classes/class-fix.php */
			$clean = (string) apply_filters( 'trscfp_fix_link', $core->clean_slug( $slug ), $kind, $item );
			return $clean === $slug && ! $this->ai_only( $clean );
		}

		/**
		 * @param \WP_Post|null $post Post.
		 * @param Core          $core Cleaner.
		 * @return array|null
		 */
		private function post_row( $post, $core ) {
			if ( ! $post instanceof \WP_Post || ! $core->has_special_characters( $post->post_name ) || Core::left_alone( 'post', $post->ID ) ) {
				return null;
			}
			/**
			 * Filters the link Fix existing links suggests for an item.
			 *
			 * @since 2.0.0
			 *
			 * @param string            $clean Cleaned link part, empty when nothing readable is left.
			 * @param string            $kind  post or term.
			 * @param \WP_Post|\WP_Term $item  The item.
			 */
			$clean = (string) apply_filters( 'trscfp_fix_link', $core->clean_slug( $post->post_name ), 'post', $post );
			if ( $clean === $post->post_name && ! $this->ai_only( $clean ) ) {
				return null;
			}
			$slug     = '' === $clean ? '' : wp_unique_post_slug( $clean, $post->ID, $post->post_status, $post->post_type, $post->post_parent );
			$template = Links::relative_path( get_permalink( $post, true ) );
			$prefix   = '';
			foreach ( array( '%postname%', '%pagename%', '%' . $post->post_type . '%' ) as $tag ) {
				$at = strpos( $template, $tag );
				if ( false !== $at ) {
					$prefix = substr( $template, 0, $at );
					break;
				}
			}
			if ( $post->post_parent && is_post_type_hierarchical( $post->post_type ) && false !== strpos( $template, '%pagename%' ) ) {
				// The link template leaves out the parent pages' part: add it, so a child page shows its whole link.
				$prefix .= get_page_uri( $post->post_parent ) . '/';
			}
			$type   = get_post_type_object( $post->post_type );
			$meta   = $type ? $type->labels->singular_name : $post->post_type;
			$status = get_post_status_object( $post->post_status );
			if ( 'publish' !== $post->post_status && $status ) {
				$meta .= ', ' . $status->label;
			}
			if ( $post->post_parent && is_post_type_hierarchical( $post->post_type ) ) {
				/* translators: 1: item type, 2: parent title */
				$meta = sprintf( __( '%1$s, under %2$s', 'remove-special-characters-from-permalinks' ), $meta, get_the_title( $post->post_parent ) );
			}
			$current = 'publish' === $post->post_status ? Links::relative_path( get_permalink( $post ) ) : $prefix . $post->post_name;
			return $this->row(
				array(
					'kind'    => 'post',
					'id'      => (int) $post->ID,
					'sub'     => $post->post_type,
					'group'   => self::group_of( 'post', $post->post_type ),
					'title'   => '' !== $post->post_title ? $post->post_title : __( '(no title)', 'remove-special-characters-from-permalinks' ),
					'meta'    => $meta,
					'status'  => $post->post_status,
					'current' => '/' . rawurldecode( trim( $current, '/' ) ) . '/',
					'prefix'  => '/' . ltrim( rawurldecode( $prefix ), '/' ),
					'from'    => $post->post_name,
					'clean'   => $clean,
					'slug'    => $slug,
				)
			);
		}

		/**
		 * @param \WP_Term|null|\WP_Error $term Term.
		 * @param Core                    $core Cleaner.
		 * @return array|null
		 */
		private function term_row( $term, $core ) {
			if ( ! $term instanceof \WP_Term || ! $core->has_special_characters( $term->slug ) || Core::left_alone( 'term', $term->term_id ) ) {
				return null;
			}
			$clean = (string) apply_filters( 'trscfp_fix_link', $core->clean_slug( $term->slug ), 'term', $term );
			if ( $clean === $term->slug && ! $this->ai_only( $clean ) ) {
				return null;
			}
			$slug = '' === $clean ? '' : wp_unique_term_slug(
				$clean,
				(object) array(
					'taxonomy' => $term->taxonomy,
					'parent'   => (int) $term->parent,
					'term_id'  => (int) $term->term_id,
				)
			);
			$link   = get_term_link( $term );
			$link   = is_wp_error( $link ) ? '' : Links::relative_path( $link );
			$parts  = explode( '/', trim( $link, '/' ) );
			$prefix = count( $parts ) > 1 ? implode( '/', array_slice( $parts, 0, -1 ) ) . '/' : '';
			$tax    = get_taxonomy( $term->taxonomy );
			return $this->row(
				array(
					'kind'    => 'term',
					'id'      => (int) $term->term_id,
					'sub'     => $term->taxonomy,
					'group'   => self::group_of( 'term', $term->taxonomy ),
					'title'   => $term->name,
					'meta'    => $tax ? $tax->labels->singular_name : $term->taxonomy,
					'status'  => 'publish',
					'current' => '/' . rawurldecode( trim( $link, '/' ) ) . '/',
					'prefix'  => '/' . rawurldecode( $prefix ),
					'from'    => $term->slug,
					'clean'   => $clean,
					'slug'    => $slug,
				)
			);
		}

		/**
		 * @param string $clean Cleaned link.
		 * @return bool Whether a link the cleaner keeps is listed anyway, because AI can make it readable.
		 */
		private function ai_only( $clean ) {
			return $this->with_ai && '' !== $clean && (bool) preg_match( '/[^\x00-\x7f]/', rawurldecode( $clean ) );
		}

		/**
		 * Adds what the screen needs to say about a row: taken (the unique check added a number), and why AI could help.
		 *
		 * @param array $row Row.
		 * @return array
		 */
		private function row( $row ) {
			$row['taken']  = '' !== $row['clean'] && $row['slug'] !== $row['clean'];
			$row['flag']   = '';
			$row['script'] = '';
			$readable      = rawurldecode( $row['slug'] );
			if ( '' === $row['slug'] ) {
				$row['flag'] = preg_match( '/[\p{L}\p{Nd}]/u', rawurldecode( $row['from'] ) ) ? 'empty' : 'emoji';
			} elseif ( preg_match( '/[^\x00-\x7F]/', $readable ) ) {
				$row['flag']   = 'letters';
				$row['script'] = self::script_name( $readable );
			} elseif ( strlen( $readable ) > 60 ) {
				$row['flag'] = 'long';
			}
			$row['ai_tick'] = in_array( $row['flag'], array( 'empty', 'emoji', 'letters' ), true );
			return $row;
		}

		/**
		 * @param string $text Text.
		 * @return string Name of the script with no letter table, '' when unknown.
		 */
		public static function script_name( $text ) {
			$scripts = array(
				'Hiragana'   => __( 'Japanese', 'remove-special-characters-from-permalinks' ),
				'Katakana'   => __( 'Japanese', 'remove-special-characters-from-permalinks' ),
				'Han'        => __( 'Chinese', 'remove-special-characters-from-permalinks' ),
				'Hangul'     => __( 'Korean', 'remove-special-characters-from-permalinks' ),
				'Hebrew'     => __( 'Hebrew', 'remove-special-characters-from-permalinks' ),
				'Arabic'     => __( 'Arabic script', 'remove-special-characters-from-permalinks' ),
				'Thai'       => __( 'Thai', 'remove-special-characters-from-permalinks' ),
				'Devanagari' => __( 'Hindi', 'remove-special-characters-from-permalinks' ),
			);
			foreach ( $scripts as $script => $name ) {
				if ( preg_match( '/\p{' . $script . '}/u', $text ) ) {
					return $name;
				}
			}
			return '';
		}

		/**
		 * Published items that can be cleaned, by group. Cached until something is saved or a run ends.
		 *
		 * @return array group => count, plus 'total'.
		 */
		public function counts() {
			$counts = get_transient( self::COUNTS );
			if ( is_array( $counts ) ) {
				return $counts;
			}
			$counts = array_fill_keys( array_keys( self::groups() ), 0 );
			foreach ( $this->scan( false ) as $row ) {
				++$counts[ $row['group'] ];
			}
			$counts['total'] = array_sum( $counts );
			set_transient( self::COUNTS, $counts, HOUR_IN_SECONDS );
			return $counts;
		}

		public function forget_counts() {
			delete_transient( self::COUNTS );
		}

		/*
		 * Runs.
		 */

		/**
		 * @return array|null The current or last run.
		 */
		public function run() {
			wp_cache_delete( self::RUN, 'options' );
			$run = get_option( self::RUN );
			return is_array( $run ) ? $run : null;
		}

		/**
		 * @return bool Whether a run is still going.
		 */
		public function is_running() {
			$run = $this->run();
			return $run && in_array( $run['status'], array( 'running', 'undoing' ), true );
		}

		/**
		 * Starts a fix run.
		 *
		 * @param array  $items   Items: kind, id, sub, slug, ai.
		 * @param int    $credits AI credits used for the preview.
		 * @param string $source  How: fix, or cli from the command line.
		 * @return array|\WP_Error The run.
		 */
		public function start( $items, $credits = 0, $source = 'fix' ) {
			if ( $this->is_running() ) {
				return new \WP_Error( 'trscfp_running', __( 'A run is already going. Wait for it to end, or stop it.', 'remove-special-characters-from-permalinks' ) );
			}
			$queue = array();
			foreach ( (array) $items as $item ) {
				$kind = isset( $item['kind'] ) && 'term' === $item['kind'] ? 'term' : 'post';
				$id   = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
				$sub  = isset( $item['sub'] ) ? sanitize_key( $item['sub'] ) : '';
				if ( ! $id ) {
					continue;
				}
				$queue[ $kind . ':' . $id ] = array(
					'kind' => $kind,
					'id'   => $id,
					'sub'  => $sub,
					'slug' => isset( $item['slug'] ) ? (string) $item['slug'] : '',
					'ai'   => ! empty( $item['ai'] ) ? 1 : 0,
				);
			}
			if ( ! $queue ) {
				return new \WP_Error( 'trscfp_nothing', __( 'Tick at least one link to fix.', 'remove-special-characters-from-permalinks' ) );
			}
			$run = array(
				'id'       => substr( md5( uniqid( '', true ) ), 0, 10 ),
				'mode'     => 'fix',
				'source'   => 'cli' === $source ? 'cli' : 'fix',
				'status'   => 'running',
				'user'     => get_current_user_id(),
				'started'  => time(),
				'finished' => 0,
				'queue'    => array_values( $queue ),
				'pos'      => 0,
				'total'    => count( $queue ),
				'fixed'    => 0,
				'skipped'  => 0,
				'ai'       => 0,
				'credits'  => (int) $credits,
				'undone'   => 0,
				'stop'     => false,
				'results'  => array(),
				'emailed'  => false,
			);
			update_option( self::RUN, $run, false );
			$this->schedule();
			return $run;
		}

		/**
		 * Starts undoing the last fix run.
		 *
		 * @return array|\WP_Error
		 */
		public function start_undo() {
			$run = $this->run();
			if ( ! $run || 'fix' !== $run['mode'] || ! in_array( $run['status'], array( 'done', 'stopped' ), true ) ) {
				return new \WP_Error( 'trscfp_no_run', __( 'There is no finished run to undo.', 'remove-special-characters-from-permalinks' ) );
			}
			$run['mode']   = 'undo';
			$run['status'] = 'undoing';
			$run['pos']    = 0;
			$run['undone'] = 0;
			$run['stop']   = false;
			update_option( self::RUN, $run, false );
			$this->schedule();
			return $run;
		}

		/**
		 * Asks the run to end after the current batch.
		 */
		public function stop() {
			$run = $this->run();
			if ( $run && in_array( $run['status'], array( 'running', 'undoing' ), true ) ) {
				$run['stop'] = true;
				update_option( self::RUN, $run, false );
			}
			return $this->run();
		}

		/**
		 * Forgets a finished run, so the screen shows the preview again.
		 */
		public function clear() {
			if ( ! $this->is_running() ) {
				delete_option( self::RUN );
			}
		}

		private function schedule() {
			if ( ! wp_next_scheduled( self::CRON ) ) {
				wp_schedule_single_event( time() + 30, self::CRON );
			}
		}

		public function cron() {
			$end = time() + 20;
			do {
				$run = $this->step();
			} while ( $run && in_array( $run['status'], array( 'running', 'undoing' ), true ) && time() < $end );
		}

		/**
		 * @return bool Whether this request holds the run lock.
		 */
		private function lock() {
			global $wpdb;
			for ( $try = 0; $try < 2; $try++ ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An atomic insert is the lock; add_option() would overwrite.
				if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::LOCK, (string) time() ) ) ) {
					return true;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the lock as stored, never from cache.
				$since = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
				if ( $since && $since > time() - 120 ) {
					return false;
				}
				$this->unlock();
			}
			return false;
		}

		private function unlock() {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the lock row.
			$wpdb->delete( $wpdb->options, array( 'option_name' => self::LOCK ) );
			wp_cache_delete( self::LOCK, 'options' );
		}

		/**
		 * Processes one batch of the run, if no other request is doing so.
		 *
		 * @return array|null The run after the batch.
		 */
		public function step() {
			if ( ! $this->is_running() || ! $this->lock() ) {
				return $this->run();
			}
			$run = $this->run();
			if ( ! $run ) {
				$this->unlock();
				return null;
			}
			$user = get_current_user_id();
			if ( ! $user && ! empty( $run['user'] ) ) {
				wp_set_current_user( (int) $run['user'] );
			}
			$end = 'fix' === $run['mode'] ? count( $run['queue'] ) : count( $run['results'] );
			for ( $n = 0; $n < self::BATCH && $run['pos'] < $end && empty( $run['stop'] ); $n++ ) {
				if ( 'fix' === $run['mode'] ) {
					$result           = $this->fix_item( $run['queue'][ $run['pos'] ], isset( $run['source'] ) ? $run['source'] : 'fix' );
					$run['results'][] = $result;
					if ( 'fixed' === $result['r'] ) {
						++$run['fixed'];
						$run['ai'] += $result['ai'];
					} else {
						++$run['skipped'];
					}
				} else {
					$result = &$run['results'][ $run['pos'] ];
					if ( 'fixed' === $result['r'] ) {
						$undo = empty( $result['link'] ) ? $this->restore_unpublished( $result ) : $this->undo_link( (int) $result['link'] );
						if ( is_wp_error( $undo ) ) {
							$result['undo_error'] = $undo->get_error_message();
						} else {
							$result['r'] = 'undone';
							++$run['undone'];
						}
					}
					unset( $result );
				}
				++$run['pos'];
			}
			if ( $run['pos'] >= $end || ! empty( $run['stop'] ) ) {
				$run = $this->finish( $run );
			}
			update_option( self::RUN, $run, false );
			$this->unlock();
			$this->forget_counts();
			if ( in_array( $run['status'], array( 'running', 'undoing' ), true ) ) {
				$this->schedule();
			}
			if ( ! $user ) {
				wp_set_current_user( 0 );
			}
			return $run;
		}

		/**
		 * @param array $run Run.
		 * @return array
		 */
		private function finish( $run ) {
			$stopped         = ! empty( $run['stop'] );
			$run['finished'] = time();
			$run['stop']     = false;
			if ( 'fix' === $run['mode'] ) {
				$run['status'] = $stopped ? 'stopped' : 'done';
				$run = $this->refresh_paths( $run );
				if ( empty( $run['emailed'] ) && $run['fixed'] > 0 ) {
					$this->email( $run );
					$run['emailed'] = true;
				}
			} else {
				$run['status'] = 'undone';
			}
			do_action( 'trscfp_fix_run_finished', $run );
			return $run;
		}

		/**
		 * A child page fixed before its parent got the parent's old path: show and keep the path it has now.
		 *
		 * @param array $run Run.
		 * @return array
		 */
		private function refresh_paths( $run ) {
			global $wpdb;
			foreach ( $run['results'] as $n => $result ) {
				if ( 'post' !== $result['kind'] || 'fixed' !== $result['r'] || empty( $result['link'] ) || ! is_post_type_hierarchical( $result['sub'] ) ) {
					continue;
				}
				$now = Links::relative_path( get_permalink( (int) $result['id'] ) );
				if ( '' === $now || $now === $result['new'] ) {
					continue;
				}
				$run['results'][ $n ]['new'] = $now;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
				$wpdb->update( Links::table(), array( 'new_path' => Links::normalize( $now ) ), array( 'id' => (int) $result['link'] ) );
			}
			return $run;
		}

		/**
		 * @param array $run Run.
		 */
		private function email( $run ) {
			$general = get_option( 'trscfp_general' );
			$to      = is_array( $general ) && ! empty( $general['email'] ) && is_email( $general['email'] ) ? $general['email'] : get_option( 'admin_email' );
			$to      = (string) apply_filters( 'trscfp_fix_email_to', $to, $run );
			if ( ! is_email( $to ) ) {
				return;
			}
			$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			$fixed   = (int) $run['fixed'];
			/* translators: 1: site name, 2: number of links */
			$subject = sprintf( _n( '[%1$s] %2$s link fixed', '[%1$s] %2$s links fixed', $fixed, 'remove-special-characters-from-permalinks' ), $site, number_format_i18n( $fixed ) );
			/* translators: 1: number of links, 2: site name, 3: link to the list */
			$body = sprintf( _n( '%1$s link was fixed on %2$s. Its old link forwards to the new one. See the list: %3$s', '%1$s links were fixed on %2$s. Old links forward to the new ones. See the list: %3$s', $fixed, 'remove-special-characters-from-permalinks' ), number_format_i18n( $fixed ), $site, Admin::url( 'changes' ) );
			wp_mail( $to, $subject, $body );
		}

		/**
		 * Fixes one item with the link from the preview.
		 *
		 * @param array  $item   kind, id, sub, slug, ai.
		 * @param string $source How: fix or cli.
		 * @return array Result: kind, id, sub, title, old, new, r (fixed, gone, empty, same), link (record id), ai.
		 */
		public function fix_item( $item, $source = 'fix' ) {
			global $wpdb;
			$result = array(
				'kind'  => $item['kind'],
				'id'    => (int) $item['id'],
				'sub'   => $item['sub'],
				'title' => '',
				'old'   => '',
				'new'   => '',
				'r'     => 'gone',
				'link'  => 0,
				'ai'    => (int) $item['ai'],
				'from'  => '',
				'to'    => '',
			);
			$slug = sanitize_title( wp_unslash( (string) $item['slug'] ) );
			// A link typed on the preview is cleaned like the one the plugin proposes.
			if ( '' !== $slug && Core::instance()->has_special_characters( $slug ) ) {
				$slug = Core::instance()->clean_slug( $slug );
			}
			if ( 'term' === $item['kind'] ) {
				$term = get_term( (int) $item['id'], $item['sub'] );
				if ( ! $term instanceof \WP_Term || 0 === strpos( $term->taxonomy, 'pa_' ) ) {
					return $result;
				}
				$result['title'] = $term->name;
				$result['from']  = $term->slug;
				$old             = get_term_link( $term );
				$old             = is_wp_error( $old ) ? '' : Links::relative_path( $old );
				$result['old']   = $old;
				if ( '' === $slug ) {
					$result['r'] = 'empty';
					return $result;
				}
				$slug = wp_unique_term_slug(
					$slug,
					(object) array(
						'taxonomy' => $term->taxonomy,
						'parent'   => (int) $term->parent,
						'term_id'  => (int) $term->term_id,
					)
				);
				if ( $slug === $term->slug ) {
					$result['r'] = 'same';
					return $result;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Only the link changes; wp_update_term() would also re-filter the name and description.
				$wpdb->update( $wpdb->terms, array( 'slug' => $slug ), array( 'term_id' => $term->term_id ) );
				clean_term_cache( $term->term_id, $term->taxonomy );
				$term = get_term( $term->term_id, $term->taxonomy );
				$new  = get_term_link( $term );
				$new  = is_wp_error( $new ) ? '' : Links::relative_path( $new );
				$result['new']  = $new;
				$result['to']   = $slug;
				$result['r']    = 'fixed';
				$result['link'] = Links::instance()->add( 'term', $term->term_id, $term->taxonomy, $old, $new, $source );
				do_action( 'trscfp_link_fixed', 'term', $term->term_id, $slug, $item );
				return $result;
			}
			$post = get_post( (int) $item['id'] );
			if ( ! $post instanceof \WP_Post ) {
				return $result;
			}
			$result['title'] = $post->post_title;
			$result['from']  = $post->post_name;
			$published       = 'publish' === $post->post_status && is_post_type_viewable( $post->post_type );
			$old             = $published ? Links::relative_path( get_permalink( $post ) ) : '';
			$result['old']   = '' !== $old ? $old : $post->post_name;
			if ( '' === $slug ) {
				$result['r'] = 'empty';
				return $result;
			}
			$slug = wp_unique_post_slug( $slug, $post->ID, $post->post_status, $post->post_type, $post->post_parent );
			if ( $slug === $post->post_name ) {
				$result['r'] = 'same';
				return $result;
			}
			$before = clone $post;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Only the link changes; wp_update_post() would re-save the content through the current user's filters.
			$wpdb->update( $wpdb->posts, array( 'post_name' => $slug ), array( 'ID' => $post->ID ) );
			clean_post_cache( $post->ID );
			$after = get_post( $post->ID );
			wp_check_for_changed_slugs( $post->ID, $after, $before );
			$new           = $published ? Links::relative_path( get_permalink( $after ) ) : $slug;
			$result['new'] = $new;
			$result['to']  = $slug;
			$result['r']   = 'fixed';
			if ( $published ) {
				update_post_meta( $post->ID, '_trscfp_original_post_name', $old );
				$result['link'] = Links::instance()->add( 'post', $post->ID, $post->post_type, $old, $new, $source );
			}
			do_action( 'trscfp_link_fixed', 'post', $post->ID, $slug, $item );
			return $result;
		}

		/**
		 * Puts back the link of a draft, private or scheduled post fixed by a run (such changes have no redirect record).
		 *
		 * @param array $result Run result.
		 * @return true|\WP_Error
		 */
		private function restore_unpublished( $result ) {
			global $wpdb;
			if ( 'post' !== $result['kind'] || '' === (string) $result['from'] ) {
				return new \WP_Error( 'trscfp_no_old', __( 'The old link is not known.', 'remove-special-characters-from-permalinks' ) );
			}
			$post = get_post( (int) $result['id'] );
			if ( ! $post instanceof \WP_Post || $post->post_name !== $result['to'] ) {
				return new \WP_Error( 'trscfp_changed', __( 'The link changed again since. Undo the newer change first.', 'remove-special-characters-from-permalinks' ) );
			}
			if ( wp_unique_post_slug( $result['from'], $post->ID, $post->post_status, $post->post_type, $post->post_parent ) !== $result['from'] ) {
				return new \WP_Error( 'trscfp_taken', __( 'Another item uses the old link now, so it cannot come back.', 'remove-special-characters-from-permalinks' ) );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Only the link changes back.
			$wpdb->update( $wpdb->posts, array( 'post_name' => $result['from'] ), array( 'ID' => $post->ID ) );
			clean_post_cache( $post->ID );
			return true;
		}

		/**
		 * The item's own part of a link, so a parent that changed since does not block an undo.
		 *
		 * @param string $path Link relative to home.
		 * @return string
		 */
		private static function last_part( $path ) {
			$parts = explode( '/', trim( (string) $path, '/' ) );
			return (string) end( $parts );
		}

		/**
		 * Puts back the old link of one change and stops its redirect.
		 *
		 * @param int $link_id Record id.
		 * @return true|\WP_Error
		 */
		public function undo_link( $link_id ) {
			global $wpdb;
			$table = Links::table();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $link_id ) );
			if ( ! $row || 'active' !== $row->status ) {
				return new \WP_Error( 'trscfp_not_active', __( 'This change was already undone.', 'remove-special-characters-from-permalinks' ) );
			}
			$old = self::last_part( $row->old_path );
			$new = self::last_part( $row->new_path );
			if ( '' === $old ) {
				return new \WP_Error( 'trscfp_no_old', __( 'The old link is not known.', 'remove-special-characters-from-permalinks' ) );
			}
			$changed = new \WP_Error( 'trscfp_changed', __( 'The link changed again since. Undo the newer change first.', 'remove-special-characters-from-permalinks' ) );
			$taken   = new \WP_Error( 'trscfp_taken', __( 'Another item uses the old link now, so it cannot come back.', 'remove-special-characters-from-permalinks' ) );
			if ( 'term' === $row->object_type ) {
				$term = get_term( (int) $row->object_id, $row->object_subtype );
				if ( ! $term instanceof \WP_Term ) {
					return new \WP_Error( 'trscfp_gone', __( 'This item no longer exists.', 'remove-special-characters-from-permalinks' ) );
				}
				$link = get_term_link( $term );
				if ( is_wp_error( $link ) || self::last_part( Links::normalize( Links::relative_path( $link ) ) ) !== $new ) {
					return $changed;
				}
				$other = get_term_by( 'slug', $old, $term->taxonomy );
				if ( $other && (int) $other->term_id !== (int) $term->term_id ) {
					return $taken;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Only the link changes back.
				$wpdb->update( $wpdb->terms, array( 'slug' => $old ), array( 'term_id' => $term->term_id ) );
				clean_term_cache( $term->term_id, $term->taxonomy );
			} else {
				$post = get_post( (int) $row->object_id );
				if ( ! $post instanceof \WP_Post ) {
					return new \WP_Error( 'trscfp_gone', __( 'This item no longer exists.', 'remove-special-characters-from-permalinks' ) );
				}
				if ( self::last_part( Links::normalize( Links::relative_path( get_permalink( $post ) ) ) ) !== $new ) {
					return $changed;
				}
				if ( wp_unique_post_slug( $old, $post->ID, $post->post_status, $post->post_type, $post->post_parent ) !== $old ) {
					return $taken;
				}
				$before = clone $post;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Only the link changes back.
				$wpdb->update( $wpdb->posts, array( 'post_name' => $old ), array( 'ID' => $post->ID ) );
				clean_post_cache( $post->ID );
				wp_check_for_changed_slugs( $post->ID, get_post( $post->ID ), $before );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			$wpdb->update( $table, array( 'status' => 'undone' ), array( 'id' => (int) $row->id ) );
			$this->forget_counts();
			do_action( 'trscfp_link_undone', $row );
			return true;
		}
	}
}
