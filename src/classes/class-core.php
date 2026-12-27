<?php
/**
 * Remove Special Characters From Permalinks - Core Class
 *
 * @version 2.1.1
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
			Settings::init();
			Fix::instance()->init();
			Ai::instance()->init();
			if ( is_admin() ) {
				Admin::instance()->init();
				Editor::instance()->init();
			}
			add_filter( 'wp_insert_post_data', array( $this, 'insert_post_data' ), 10, 3 );
			add_action( 'transition_post_status', array( $this, 'clean_on_scheduled_publish' ), 10, 3 );
			add_filter( 'wp_insert_term_data', array( $this, 'insert_term_data' ), 10, 3 );
			add_filter( 'get_sample_permalink', array( $this, 'sample_permalink' ), 10, 5 );
			Links::instance()->init();
			add_action( 'wp_initialize_site', array( __CLASS__, 'set_up_new_site' ), 900 );
			add_action( 'admin_notices', array( $this, 'transliteration_notice' ) );
			add_action( 'admin_post_trscfp_transliteration', array( $this, 'save_transliteration_choice' ) );
		}

		/**
		 * First activation of a new install: links in other alphabets are written in Latin letters from the start.
		 *
		 * A site that used the plugin before (stored old links, or Pro settings) keeps the old behaviour: transliteration
		 * stays off until the owner turns it on from the notice. Sites updated in place never run this, so they keep it too.
		 *
		 * @version 2.1.1
		 * @since   2.0.0
		 *
		 * @param bool $network_wide Activated for a whole network: every site is set up, except sites that already ran the
		 *                           plugin on their own.
		 */
		public static function activate( $network_wide = false ) {
			self::on_each_site(
				$network_wide,
				function () use ( $network_wide ) {
					if ( ! $network_wide || ! self::listed( (array) get_option( 'active_plugins', array() ) ) ) {
						self::set_up_site();
					}
				}
			);
		}

		/**
		 * Runs a task on this site, or on every site of the network.
		 *
		 * @since 2.1.1
		 *
		 * @param bool     $network_wide Every site.
		 * @param callable $task         Task.
		 */
		public static function on_each_site( $network_wide, $task ) {
			if ( ! $network_wide || ! is_multisite() ) {
				call_user_func( $task );
				return;
			}
			$sites = get_sites(
				array(
					'fields'     => 'ids',
					'number'     => 0,
					'network_id' => get_current_network_id(),
				)
			);
			foreach ( $sites as $site_id ) {
				switch_to_blog( $site_id );
				call_user_func( $task );
				restore_current_blog();
			}
		}

		/**
		 * @since 2.1.1
		 *
		 * @param string[] $plugins Plugin files.
		 * @return bool Whether this plugin (free or Pro) is one of them.
		 */
		private static function listed( $plugins ) {
			return (bool) preg_grep( '#/remove-special-characters-from-permalinks(-pro)?\.php$#', $plugins );
		}

		/**
		 * A site made while the plugin is active for the whole network starts like a new install.
		 *
		 * @since 2.1.1
		 *
		 * @param \WP_Site $site New site.
		 */
		public static function set_up_new_site( $site ) {
			if ( ! self::listed( array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) ) ) {
				return;
			}
			switch_to_blog( (int) $site->blog_id );
			self::set_up_site();
			restore_current_blog();
		}

		/**
		 * Makes the old links table and stores the setting of a new install on the current site.
		 *
		 * @since 2.1.1
		 */
		private static function set_up_site() {
			global $wpdb;
			Links::instance()->maybe_install();
			if ( false !== get_option( 'trscfp_settings' ) ) {
				return;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One indexed lookup on activation.
			$used_before = false !== get_option( 'trscfp_general' ) || (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 1", '_trscfp_original_post_name' ) );
			if ( ! $used_before ) {
				add_option( 'trscfp_settings', array( 'transliterate' => 'on' ) );
			}
		}

		/**
		 * Whether letters from other alphabets are written in Latin letters. Off on sites that used 1.x (today's behaviour
		 * kept exactly), on for new installs.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @return bool
		 */
		public function transliterate_on() {
			$settings = get_option( 'trscfp_settings' );
			$on       = is_array( $settings ) && isset( $settings['transliterate'] ) && 'on' === $settings['transliterate'];
			/**
			 * Filters whether letters from other alphabets are written in Latin letters.
			 *
			 * @since 2.0.0
			 *
			 * @param bool $on Setting value.
			 */
			return (bool) apply_filters( 'trscfp_transliterate', $on );
		}

		/**
		 * Stores the owner's transliteration choice.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $choice on or off.
		 */
		public function set_transliteration( $choice ) {
			$settings = get_option( 'trscfp_settings' );
			$settings = is_array( $settings ) ? $settings : array();

			$settings['transliterate'] = 'on' === $choice ? 'on' : 'off';
			update_option( 'trscfp_settings', $settings );
		}

		/**
		 * Whether a link has characters other than a to z, digits, dash, underscore and dot.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $slug Link part, encoded or not.
		 *
		 * @return bool
		 */
		public function has_special_characters( $slug ) {
			return (bool) preg_match( '/[^a-zA-Z0-9\-\_.]/i', urldecode( (string) $slug ) );
		}

		/**
		 * The clean form of a link part.
		 *
		 * Transliteration off (sites that used 1.x): exactly the 1.x rule, accents removed and anything other than a to z,
		 * digits, dash, underscore and dot deleted. On: letters from other alphabets are written in Latin letters first,
		 * then emoji, symbols and punctuation are removed, and letters without a Latin form are kept, never deleted.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $slug Link part, encoded or not.
		 *
		 * @return string Clean link part, or an empty string when nothing is left.
		 */
		public function clean_slug( $slug ) {
			$decoded = Settings::german( urldecode( (string) $slug ) );
			$accents = (string) Settings::accents_locale();
			if ( ! $this->transliterate_on() ) {
				$clean = remove_accents( $decoded, $accents );
				$clean = preg_replace( '/[^a-zA-Z0-9\-\_.]/', '', $clean );
				return sanitize_title_with_dashes( $clean );
			}
			$clean = remove_accents( Transliteration::transliterate( $decoded ), $accents );
			// Emoji parts that count as marks: variation selectors, the keycap and joiners.
			$clean = preg_replace( '/[\x{FE00}-\x{FE0F}\x{20E3}\x{200C}\x{200D}\x{E0100}-\x{E01EF}]/u', '', $clean );
			$clean = preg_replace( '/[^\p{L}\p{M}\p{Nd}\-_.]/u', '', $clean );
			return sanitize_title_with_dashes( (string) $clean );
		}

		/**
		 * A title with the letters this site writes its own way already replaced: German letters when the German table is
		 * picked, and accented letters from "Your own letters". WordPress turns ü into u while it makes the link, so the
		 * cleaner would come too late for them.
		 *
		 * @version 2.1.1
		 * @since   2.1.1
		 *
		 * @param string $title Title.
		 *
		 * @return string
		 */
		public function title_for_link( $title ) {
			$title = (string) $title;
			if ( ! preg_match( '/[^\x00-\x7F]/', $title ) ) {
				return $title;
			}
			if ( function_exists( 'normalizer_is_normalized' ) && function_exists( 'normalizer_normalize' ) && ! normalizer_is_normalized( $title ) ) {
				$title = (string) normalizer_normalize( $title );
			}
			if ( $this->transliterate_on() ) {
				foreach ( Settings::own_letter_pairs() as $letter => $latin ) {
					$letter = (string) $letter;
					if ( remove_accents( $letter ) !== $letter ) {
						$title = (string) preg_replace( '/' . preg_quote( $letter, '/' ) . '/iu', $latin, $title );
					}
				}
			}
			return Settings::german( $title );
		}

		/**
		 * The link WordPress makes from a title, with this site's own letters.
		 *
		 * @version 2.1.1
		 * @since   2.1.1
		 *
		 * @param string $title Title.
		 *
		 * @return string
		 */
		public function slug_from_title( $title ) {
			return sanitize_title( $this->title_for_link( $title ) );
		}

		/**
		 * The link for a title when WordPress just made one from it and this site's own letters change it.
		 *
		 * @version 2.1.1
		 * @since   2.1.1
		 *
		 * @param string $title Title.
		 * @param string $made  Link WordPress made, with or without a number at the end.
		 *
		 * @return string Link, not checked for being unique; '' when nothing changes.
		 */
		private function own_letters_slug( $title, $made ) {
			if ( $this->title_for_link( $title ) === $title ) {
				return '';
			}
			$plain = sanitize_title( $title );
			$slug  = $this->slug_from_title( $title );
			return '' !== $slug && '' !== $plain && $slug !== $plain && 0 === strpos( $made, $plain ) ? $slug : '';
		}

		/**
		 * Whether an item keeps its link as it is: never cleaned on save or listed in Fix existing links.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $kind post or term.
		 * @param int    $id   Item ID.
		 *
		 * @return bool
		 */
		public static function left_alone( $kind, $id ) {
			/**
			 * Filters whether an item keeps its link as it is.
			 *
			 * @since 2.0.0
			 *
			 * @param bool   $alone False.
			 * @param string $kind  post or term.
			 * @param int    $id    Item ID.
			 */
			return (bool) apply_filters( 'trscfp_leave_alone', false, $kind, (int) $id );
		}

		/**
		 * Cleans the link when an item is saved: new items too (importers, REST, WooCommerce), drafts and scheduled posts
		 * only once they are published. The old link is recorded only for items that were published, so their visitors
		 * can be sent on.
		 *
		 * @version 2.1.1
		 * @since   1.0.5
		 *
		 * @param array      $data                Post data about to be saved.
		 * @param array      $postarr             Sanitized post data.
		 * @param array|null $unsanitized_postarr Post data as passed; WordPress sends it since 5.4.1.
		 *
		 * @return array
		 */
		function insert_post_data( $data, $postarr, $unsanitized_postarr = null ) {
			$post_id = ! empty( $postarr['ID'] ) ? (int) $postarr['ID'] : ( ! empty( $postarr['post_ID'] ) ? (int) $postarr['post_ID'] : 0 );
			$data    = $this->own_letters_in_new_link( $data, null === $unsanitized_postarr ? $postarr : $unsanitized_postarr, $post_id );
			if (
				'revision' === $data['post_type']
				|| in_array( $data['post_status'], array( 'draft', 'pending', 'auto-draft', 'future' ), true )
				|| ! $this->has_special_characters( $data['post_name'] )
				|| ! Settings::cleans_post_type( $data['post_type'] )
			) {
				return $data;
			}
			if ( ! $post_id && ! $this->clean_new_items_of( $data['post_type'] ) ) {
				return $data;
			}
			if ( $post_id && self::left_alone( 'post', $post_id ) ) {
				return $data;
			}
			if ( $post_id && 'publish' === get_post_status( $post_id ) && is_post_type_viewable( $data['post_type'] ) ) {
				$site_url            = trailingslashit( get_home_url() );
				$post_permalink_full = get_permalink( $post_id );
				$post_permalink      = untrailingslashit( str_replace( $site_url, '', $post_permalink_full ) );
				update_post_meta( $post_id, '_trscfp_original_post_name', $post_permalink );
				Links::instance()->remember( $post_id, $post_permalink );
			}
			$new_post_name = $this->clean_slug( $data['post_name'] );
			if ( '' !== $new_post_name ) {
				// WordPress made the link unique before this filter; the cleaned link must be unique too, or two items
				// share one link and the next save moves the other one to "-2".
				$new_post_name = wp_unique_post_slug( $new_post_name, $post_id, $data['post_status'], $data['post_type'], $data['post_parent'] );
			}
			$data['post_name'] = $new_post_name;
			return $data;
		}

		/**
		 * A link WordPress just made from the title gets this site's own letters. Typed links and links an item already
		 * has stay.
		 *
		 * @version 2.1.1
		 * @since   2.1.1
		 *
		 * @param array $data    Post data about to be saved.
		 * @param array $passed  Post data as passed.
		 * @param int   $post_id Post ID, 0 for a new item.
		 *
		 * @return array
		 */
		private function own_letters_in_new_link( $data, $passed, $post_id ) {
			if (
				! empty( $passed['post_name'] )
				|| empty( $data['post_name'] )
				|| empty( $data['post_title'] )
				|| 'revision' === $data['post_type']
				|| ! Settings::cleans_post_type( $data['post_type'] )
				|| ! $this->clean_new_items_of( $data['post_type'] )
				|| ( $post_id && self::left_alone( 'post', $post_id ) )
			) {
				return $data;
			}
			$slug = $this->own_letters_slug( wp_unslash( $data['post_title'] ), $data['post_name'] );
			if ( '' !== $slug ) {
				$data['post_name'] = wp_unique_post_slug( $slug, $post_id, $data['post_status'], $data['post_type'], $data['post_parent'] );
			}
			return $data;
		}

		/**
		 * Whether new items of a post type get clean links when they are created: types with public links.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $post_type Post type.
		 *
		 * @return bool
		 */
		private function clean_new_items_of( $post_type ) {
			/**
			 * Filters whether new items of a post type get clean links when they are created.
			 *
			 * @since 2.0.0
			 *
			 * @param bool   $clean     True for post types with public links.
			 * @param string $post_type Post type.
			 */
			return (bool) apply_filters( 'trscfp_clean_new_items', is_post_type_viewable( $post_type ), $post_type );
		}

		/**
		 * A scheduled post gets its clean link when it is published on time (WordPress publishes it without saving it).
		 * Its link was never public, so no old link is recorded.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string   $new_status New status.
		 * @param string   $old_status Old status.
		 * @param \WP_Post $post       The post.
		 */
		public function clean_on_scheduled_publish( $new_status, $old_status, $post ) {
			global $wpdb;
			if ( 'publish' !== $new_status || 'future' !== $old_status || ! $post instanceof \WP_Post || ! $this->has_special_characters( $post->post_name ) || ! Settings::cleans_post_type( $post->post_type ) || self::left_alone( 'post', $post->ID ) ) {
				return;
			}
			$new_post_name = $this->clean_slug( $post->post_name );
			if ( '' === $new_post_name || $new_post_name === $post->post_name ) {
				return;
			}
			$new_post_name = wp_unique_post_slug( $new_post_name, $post->ID, 'publish', $post->post_type, $post->post_parent );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Same kind of write WordPress just made for the status; the cache is cleared below.
			$wpdb->update( $wpdb->posts, array( 'post_name' => $new_post_name ), array( 'ID' => $post->ID ) );
			clean_post_cache( $post->ID );
			$post->post_name = $new_post_name;
		}

		/**
		 * New categories, tags and other public terms get clean links. Existing terms are not changed when edited (they
		 * are fixed only from the plugin's preview), and WooCommerce attribute terms are never changed here.
		 *
		 * @version 2.1.1
		 * @since   2.0.0
		 *
		 * @param array  $data     Term data about to be inserted (name, slug, term_group).
		 * @param string $taxonomy Taxonomy.
		 * @param array  $args     Arguments passed to wp_insert_term().
		 *
		 * @return array
		 */
		public function insert_term_data( $data, $taxonomy, $args ) {
			if ( empty( $data['slug'] ) || 0 === strpos( $taxonomy, 'pa_' ) || ! is_taxonomy_viewable( $taxonomy ) || ! Settings::cleans_taxonomy( $taxonomy ) ) {
				return $data;
			}
			$own = empty( $args['slug'] ) && ! empty( $data['name'] ) ? $this->own_letters_slug( $data['name'], $data['slug'] ) : '';
			if ( '' === $own && ! $this->has_special_characters( $data['slug'] ) ) {
				return $data;
			}
			/**
			 * Filters whether new terms of a taxonomy get clean links.
			 *
			 * @since 2.0.0
			 *
			 * @param bool   $clean    True.
			 * @param string $taxonomy Taxonomy.
			 */
			if ( ! apply_filters( 'trscfp_clean_new_terms', true, $taxonomy ) ) {
				return $data;
			}
			$slug = '' !== $own ? $own : $data['slug'];
			$slug = $this->has_special_characters( $slug ) ? $this->clean_slug( $slug ) : $slug;
			if ( '' === $slug || $slug === $data['slug'] ) {
				return $data;
			}
			$data['slug'] = wp_unique_term_slug(
				$slug,
				(object) array(
					'taxonomy' => $taxonomy,
					'parent'   => isset( $args['parent'] ) ? (int) $args['parent'] : 0,
				)
			);
			return $data;
		}

		/**
		 * Gives an existing term its clean link and records the old one, so it keeps working (for the fix of existing
		 * links; new terms are cleaned when they are created, WooCommerce attribute terms go through Pro).
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param int    $term_id  Term ID.
		 * @param string $taxonomy Taxonomy.
		 * @param string $source   How: fix, ai.
		 *
		 * @return string|false|\WP_Error New slug, false when nothing changes.
		 */
		public function clean_term( $term_id, $taxonomy, $source = 'fix' ) {
			$term = get_term( (int) $term_id, $taxonomy );
			if ( ! $term instanceof \WP_Term || 0 === strpos( $taxonomy, 'pa_' ) || ! $this->has_special_characters( $term->slug ) ) {
				return false;
			}
			$slug = $this->clean_slug( $term->slug );
			if ( '' === $slug || $slug === $term->slug ) {
				return false;
			}
			$slug = wp_unique_term_slug(
				$slug,
				(object) array(
					'taxonomy' => $taxonomy,
					'parent'   => (int) $term->parent,
					'term_id'  => (int) $term->term_id,
				)
			);
			return Links::instance()->change_term_slug( $term->term_id, $taxonomy, $slug, $source );
		}

		/**
		 * The editors show the link that will really be saved (display only).
		 *
		 * @version 2.1.1
		 * @since   2.0.0
		 *
		 * @param array    $permalink Link template and name.
		 * @param int      $post_id   Post ID.
		 * @param string   $title     Title.
		 * @param string   $name      Name.
		 * @param \WP_Post $post      Post.
		 *
		 * @return array
		 */
		public function sample_permalink( $permalink, $post_id, $title, $name, $post ) {
			if ( ! is_array( $permalink ) || empty( $permalink[1] ) || ! $post instanceof \WP_Post || ! Settings::cleans_post_type( $post->post_type ) || self::left_alone( 'post', $post->ID ) ) {
				return $permalink;
			}
			$new = '' === (string) $name && '' === (string) get_post_field( 'post_name', $post_id, 'raw' );
			$own = $new ? $this->own_letters_slug( '' !== (string) $title ? $title : $post->post_title, $permalink[1] ) : '';
			if ( '' === $own && ! $this->has_special_characters( $permalink[1] ) ) {
				return $permalink;
			}
			$clean = '' !== $own ? $own : $permalink[1];
			$clean = $this->has_special_characters( $clean ) ? $this->clean_slug( $clean ) : $clean;
			if ( '' !== $clean && $clean !== $permalink[1] ) {
				$permalink[1] = wp_unique_post_slug( $clean, $post->ID, 'publish', $post->post_type, $post->post_parent );
			}
			return $permalink;
		}

		/**
		 * The alphabet the site writes in, when it has a letter table: from the site language, else from the links of
		 * published items. Used for the one-time notice on sites that used 1.x.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @return array|null Name and an example, or null.
		 */
		public function site_alphabet() {
			global $wpdb;
			$alphabets   = array(
				'cyrillic' => array( __( 'Cyrillic', 'remove-special-characters-from-permalinks' ), 'Привет мир', array( '%d0', '%d1', '%d2', '%d3' ) ),
				'greek'    => array( __( 'Greek', 'remove-special-characters-from-permalinks' ), 'Καλημέρα κόσμε', array( '%ce', '%cf' ) ),
				'georgian' => array( __( 'Georgian', 'remove-special-characters-from-permalinks' ), 'საქართველო', array( '%e1%82', '%e1%83' ) ),
				'armenian' => array( __( 'Armenian', 'remove-special-characters-from-permalinks' ), 'Հայաստան', array( '%d4', '%d5', '%d6' ) ),
			);
			$by_language = array(
				'ru' => 'cyrillic', 'uk' => 'cyrillic', 'be' => 'cyrillic', 'bel' => 'cyrillic', 'bg' => 'cyrillic',
				'sr' => 'cyrillic', 'mk' => 'cyrillic', 'kk' => 'cyrillic', 'el' => 'greek', 'ka' => 'georgian',
				'hy' => 'armenian',
			);
			$lang        = strtolower( strtok( get_locale(), '_' ) );
			$found       = isset( $by_language[ $lang ] ) ? $by_language[ $lang ] : '';
			if ( ! $found ) {
				foreach ( $alphabets as $key => $alphabet ) {
					$likes = array();
					foreach ( $alphabet[2] as $lead ) {
						$likes[] = $wpdb->prepare( 'post_name LIKE %s', '%' . $wpdb->esc_like( $lead ) . '%' );
					}
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugins screen only, until the owner answers; parts prepared above.
					if ( $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND (" . implode( ' OR ', $likes ) . ') LIMIT 1' ) ) {
						$found = $key;
						break;
					}
				}
			}
			return $found ? array( $alphabets[ $found ][0], $alphabets[ $found ][1] ) : null;
		}

		/**
		 * One-time notice on sites that used 1.x: titles in the site's alphabet can now become readable links.
		 * Shown on the Plugins screen to admins until they turn it on or answer "Not now".
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function transliteration_notice() {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! $screen || ( 'plugins' !== $screen->id && ! Admin::is_screen() ) || ! current_user_can( 'manage_options' ) ) {
				return;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only, after the nonce-checked redirect.
			if ( isset( $_GET['trscfp_transliteration'] ) && 'on' === $_GET['trscfp_transliteration'] ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Readable links for other alphabets are on. Each item gets its new link the next time it is saved, and its old link keeps working.', 'remove-special-characters-from-permalinks' ) . '</p></div>';
				return;
			}
			if ( false !== get_option( 'trscfp_settings' ) ) {
				return;
			}
			$alphabet = $this->site_alphabet();
			if ( ! $alphabet ) {
				return;
			}
			$link    = function ( $choice ) {
				return wp_nonce_url(
					add_query_arg(
						array(
							'action' => 'trscfp_transliteration',
							'choice' => $choice,
						),
						admin_url( 'admin-post.php' )
					),
					'trscfp_transliteration'
				);
			};
			$example = sanitize_title_with_dashes( remove_accents( Transliteration::transliterate( $alphabet[1] ) ) );
			echo '<div class="notice notice-info trscfp-transliteration-notice"><p><strong>' . esc_html__( 'Remove Special Characters From Permalinks', 'remove-special-characters-from-permalinks' ) . '</strong></p><p>';
			echo esc_html(
				sprintf(
					/* translators: 1: alphabet name, for example Cyrillic, 2: a title in that alphabet, 3: the link it becomes */
					__( 'Titles in %1$s can now become readable links: "%2$s" becomes %3$s. Your links stay as they are until an item is saved again, and old links keep working.', 'remove-special-characters-from-permalinks' ),
					$alphabet[0],
					$alphabet[1],
					$example
				)
			);
			echo '</p><p><a class="button button-primary" href="' . esc_url( $link( 'on' ) ) . '">' . esc_html__( 'Turn on', 'remove-special-characters-from-permalinks' ) . '</a> ';
			echo '<a class="button" href="' . esc_url( $link( 'off' ) ) . '">' . esc_html__( 'Not now', 'remove-special-characters-from-permalinks' ) . '</a></p></div>';
		}

		/**
		 * Saves the answer to the transliteration notice.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function save_transliteration_choice() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to change this setting.', 'remove-special-characters-from-permalinks' ), 403 );
			}
			check_admin_referer( 'trscfp_transliteration' );
			$choice = isset( $_GET['choice'] ) && 'on' === $_GET['choice'] ? 'on' : 'off';
			$this->set_transliteration( $choice );
			$back = wp_get_referer();
			$back = $back && false !== strpos( $back, 'page=' . Admin::SLUG ) ? $back : admin_url( 'plugins.php' );
			wp_safe_redirect( add_query_arg( 'trscfp_transliteration', $choice, $back ) );
			exit;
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
				'<a href="' . esc_url( Admin::url() ) . '">' . esc_html__( 'Settings', 'remove-special-characters-from-permalinks' ) . '</a>',
			);
			if ( ! Admin::is_pro() ) {
				$mylinks[] = '<a target="_blank" href="https://wpfactory.com/item/remove-special-characters-from-permalinks-wordpress-plugin/">' . esc_html__( 'Pro Version', 'remove-special-characters-from-permalinks' ) . '</a>';
			}
			return array_merge( $mylinks, $links );
		}

	}
}