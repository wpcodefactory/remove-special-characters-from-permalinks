<?php
/**
 * Remove Special Characters From Permalinks - Admin screen.
 *
 * One screen under the WPFactory menu: Overview, Fix existing links, Recent changes and Settings. Pro adds its views
 * through the trscfp_admin_views filter and the trscfp_admin_view_{view} action.
 *
 * @version 2.0.0
 * @since   2.0.0
 * @author  WPFactory
 */

namespace WPFactory\RSCFP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

if ( ! class_exists( 'WPFactory\RSCFP\Admin' ) ) {

	class Admin {

		const SLUG  = 'remove-special-characters';
		const CAP   = 'manage_options';
		const NONCE = 'trscfp_admin';
		const SHOW  = 50;

		/**
		 * @var Admin
		 */
		private static $instance;

		/**
		 * @return Admin
		 */
		public static function instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		public function init() {
			add_action( 'init', array( $this, 'menu_library' ) );
			add_action( 'admin_menu', array( $this, 'menu' ), 20 );
			add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
			add_filter( 'admin_body_class', array( $this, 'body_class' ) );
			add_action( 'in_admin_header', array( $this, 'quiet_notices' ), 1000 );
			add_action( 'trscfp_on_activation', array( $this, 'after_activation' ) );
			foreach ( array( 'save_settings', 'fix_start', 'fix_stop', 'fix_clear', 'undo_link', 'undo_run' ) as $action ) {
				add_action( 'admin_post_trscfp_' . $action, array( $this, 'post_' . $action ) );
			}
			foreach ( array( 'try', 'fix_start', 'fix_step', 'fix_stop', 'undo_link', 'undo_run' ) as $action ) {
				add_action( 'wp_ajax_trscfp_' . $action, array( $this, 'ajax_' . $action ) );
			}
		}

		/*
		 * Helpers.
		 */

		/**
		 * @param string $view View.
		 * @param array  $args More query args.
		 * @return string
		 */
		public static function url( $view = '', $args = array() ) {
			$args = array_merge( array( 'page' => self::SLUG ), '' !== $view && 'overview' !== $view ? array( 'view' => $view ) : array(), $args );
			return add_query_arg( $args, admin_url( 'admin.php' ) );
		}

		/**
		 * @return bool Whether the current request shows this screen.
		 */
		public static function is_screen() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Screen check only.
			return is_admin() && isset( $_GET['page'] ) && self::SLUG === $_GET['page'];
		}

		/**
		 * @return bool Whether Pro runs.
		 */
		public static function is_pro() {
			return (bool) apply_filters( 'trscfp_is_pro', false );
		}

		/**
		 * @return array view => label.
		 */
		public static function views() {
			$views = array(
				'overview' => __( 'Overview', 'remove-special-characters-from-permalinks' ),
				'fix'      => __( 'Fix existing links', 'remove-special-characters-from-permalinks' ),
				'changes'  => __( 'Recent changes', 'remove-special-characters-from-permalinks' ),
			);
			$views             = (array) apply_filters( 'trscfp_admin_views', $views );
			$views['settings'] = __( 'Settings', 'remove-special-characters-from-permalinks' );
			return $views;
		}

		/**
		 * @return string The view asked for.
		 */
		public static function view() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
			$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'overview';
			return isset( self::views()[ $view ] ) ? $view : 'overview';
		}

		/**
		 * @return string Plugin folder URL.
		 */
		public static function base_url() {
			return plugin_dir_url( dirname( __DIR__, 2 ) . '/remove-special-characters-from-permalinks.php' );
		}

		/**
		 * @param string $file Path under the plugin folder.
		 * @return string Version for an asset: changes whenever the file does.
		 */
		public static function ver( $file ) {
			$path = dirname( __DIR__, 2 ) . '/' . $file;
			return self::version() . '.' . ( file_exists( $path ) ? filemtime( $path ) : '0' );
		}

		/**
		 * @since 2.0.2
		 * @return string Plugin version from the main file header. Free and Pro always share the number.
		 */
		public static function version() {
			static $version = null;
			if ( null === $version ) {
				$data    = get_file_data( dirname( __DIR__, 2 ) . '/remove-special-characters-from-permalinks.php', array( 'Version' => 'Version' ) );
				$version = (string) $data['Version'];
			}
			return $version;
		}

		/**
		 * @param int $timestamp Unix time.
		 * @return string "Today, 14:20" or a date and time.
		 */
		public static function when( $timestamp ) {
			$time = wp_date( get_option( 'time_format' ), $timestamp );
			if ( wp_date( 'Y-m-d', $timestamp ) === wp_date( 'Y-m-d' ) ) {
				/* translators: %s: time */
				return sprintf( __( 'Today, %s', 'remove-special-characters-from-permalinks' ), $time );
			}
			return wp_date( get_option( 'date_format' ), $timestamp ) . ', ' . $time;
		}

		/**
		 * @param string $label Label.
		 * @param string $kind  ok, warn, bad, neutral, info.
		 * @return string
		 */
		public static function chip( $label, $kind = 'neutral' ) {
			return '<span class="chip chip-' . esc_attr( $kind ) . '">' . esc_html( $label ) . '</span>';
		}

		/**
		 * A real checkbox drawn as a switch, with an On or Off label.
		 *
		 * @param string $name     Field name.
		 * @param bool   $checked  Checked.
		 * @param string $label_id Id of the element that names it.
		 * @param array  $attrs    More attributes.
		 * @return string
		 */
		public static function toggle( $name, $checked, $label_id, $attrs = array() ) {
			$extra = '';
			foreach ( $attrs as $key => $value ) {
				$extra .= ' ' . esc_attr( $key ) . '="' . esc_attr( $value ) . '"';
			}
			return '<label class="toggle"><input type="checkbox" name="' . esc_attr( $name ) . '" value="on"' . checked( $checked, true, false ) . ' aria-labelledby="' . esc_attr( $label_id ) . '"' . $extra . '><span class="switch" aria-hidden="true"></span><span class="state" aria-hidden="true" data-on="' . esc_attr__( 'On', 'remove-special-characters-from-permalinks' ) . '" data-off="' . esc_attr__( 'Off', 'remove-special-characters-from-permalinks' ) . '">' . ( $checked ? esc_html__( 'On', 'remove-special-characters-from-permalinks' ) : esc_html__( 'Off', 'remove-special-characters-from-permalinks' ) ) . '</span></label>';
		}

		/**
		 * A message in the page flow.
		 *
		 * @param string $text  Text.
		 * @param bool   $error Error.
		 * @return string
		 */
		public static function toast( $text, $error = false ) {
			return '<div class="toast' . ( $error ? ' is-error' : '' ) . '" role="' . ( $error ? 'alert' : 'status' ) . '">' . esc_html( $text ) . '</div>';
		}

		/**
		 * @param string $eyebrow Small label.
		 * @param string $title   Heading.
		 * @param string $lead    Line under the heading.
		 * @param string $actions HTML of the actions.
		 */
		public static function page_head( $eyebrow, $title, $lead = '', $actions = '' ) {
			echo '<div class="page-head"><div><div class="eyebrow">' . esc_html( $eyebrow ) . '</div><h1>' . esc_html( $title ) . '</h1>';
			if ( '' !== $lead ) {
				echo '<p class="lead">' . esc_html( $lead ) . '</p>';
			}
			echo '</div>';
			if ( '' !== $actions ) {
				echo '<div class="head-actions">' . $actions . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts by the caller.
			}
			echo '</div>';
		}

		/**
		 * @param string $path Relative path, stored encoded.
		 * @return string The link as people read it: "/kafe/".
		 */
		public static function show_path( $path ) {
			$path = trim( rawurldecode( (string) $path ), '/' );
			return '' === $path ? '/' : '/' . $path . '/';
		}

		/**
		 * @return string The site address as shown before a link: "example.test/".
		 */
		public static function site_prefix() {
			return trailingslashit( preg_replace( '#^https?://#', '', untrailingslashit( home_url() ) ) );
		}

		/**
		 * @return string Hidden fields that every form of this screen sends.
		 */
		private static function form_fields( $action ) {
			return '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">' . wp_nonce_field( self::NONCE, '_wpnonce', true, false );
		}

		/*
		 * WordPress hooks.
		 */

		public function menu_library() {
			if ( is_admin() && class_exists( '\WPFactory\WPFactory_Admin_Menu\WPFactory_Admin_Menu' ) ) {
				\WPFactory\WPFactory_Admin_Menu\WPFactory_Admin_Menu::get_instance();
			}
		}

		public function menu() {
			$parent = class_exists( '\WPFactory\WPFactory_Admin_Menu\WPFactory_Admin_Menu' ) ? \WPFactory\WPFactory_Admin_Menu\WPFactory_Admin_Menu::get_instance()->get_menu_slug() : 'options-general.php';
			add_submenu_page(
				$parent,
				__( 'Remove Special Characters', 'remove-special-characters-from-permalinks' ),
				__( 'Remove Special Characters', 'remove-special-characters-from-permalinks' ),
				self::CAP,
				self::SLUG,
				array( $this, 'render' )
			);
		}

		/**
		 * @param string $classes Body classes.
		 * @return string
		 */
		public function body_class( $classes ) {
			return self::is_screen() ? $classes . ' rsc-screen' : $classes;
		}

		/**
		 * Other plugins' notices stay off this screen; our own messages are in the page.
		 */
		public function quiet_notices() {
			if ( self::is_screen() ) {
				foreach ( array( 'admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices' ) as $hook ) {
					remove_all_actions( $hook );
				}
			}
		}

		/**
		 * Activating the plugin on its own opens its screen.
		 */
		public function after_activation() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only: bulk activations stay on the Plugins screen.
			if ( isset( $_GET['activate-multi'] ) || is_network_admin() || wp_doing_ajax() || ! current_user_can( self::CAP ) ) {
				return;
			}
			wp_safe_redirect( self::url() );
			exit;
		}

		public function assets() {
			if ( ! self::is_screen() ) {
				return;
			}
			wp_enqueue_style( 'trscfp-admin', self::base_url() . 'assets/admin.css', array(), self::ver( 'assets/admin.css' ) );
			wp_enqueue_script( 'trscfp-admin', self::base_url() . 'assets/admin.js', array(), self::ver( 'assets/admin.js' ), true );
			wp_localize_script(
				'trscfp-admin',
				'trscfpAdmin',
				array(
					'ajax'  => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( self::NONCE ),
					'batch' => Ai::BATCH,
					'text'  => array(
						'saved'   => __( 'All changes saved', 'remove-special-characters-from-permalinks' ),
						'unsaved' => __( 'You have unsaved changes', 'remove-special-characters-from-permalinks' ),
						'failed'  => __( 'Something went wrong. Reload the page and try again.', 'remove-special-characters-from-permalinks' ),
						'undone'  => __( 'Undone: the old link is back', 'remove-special-characters-from-permalinks' ),
						'confirm' => __( 'Put back the old links of this run and remove their redirects?', 'remove-special-characters-from-permalinks' ),
						'aiDone'  => __( 'Links written with AI. Check them, then fix.', 'remove-special-characters-from-permalinks' ),
						'aiNone'  => __( 'AI could not write a link for this title.', 'remove-special-characters-from-permalinks' ),
						'stop'    => __( 'Stopping after this batch', 'remove-special-characters-from-permalinks' ),
					),
				)
			);
		}

		/*
		 * Screen.
		 */

		public function render() {
			if ( ! current_user_can( self::CAP ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to open this page.', 'remove-special-characters-from-permalinks' ), 403 );
			}
			$view = self::view();
			echo '<div class="wrap rsc-app" id="rsc" data-view="' . esc_attr( $view ) . '">';
			$this->topbar( $view );
			echo '<main class="page">';
			$this->messages();
			switch ( $view ) {
				case 'fix':
					$this->view_fix();
					break;
				case 'changes':
					$this->view_changes();
					break;
				case 'settings':
					$this->view_settings();
					break;
				case 'overview':
					$this->view_overview();
					break;
				default:
					do_action( 'trscfp_admin_view_' . $view );
			}
			echo '</main></div>';
		}

		/**
		 * @param string $view Current view.
		 */
		private function topbar( $view ) {
			$counts = Fix::instance()->counts();
			echo '<header class="rsc-header"><div class="rsc-header__top">';
			echo '<img src="' . esc_url( self::base_url() . 'assets/icon-256x256.png' ) . '" width="40" height="40" alt="">';
			echo '<div class="rsc-header__name"><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Remove Special Characters', 'remove-special-characters-from-permalinks' );
			if ( self::is_pro() ) {
				echo ' <span class="pro-badge">' . esc_html_x( 'PRO', 'edition tag', 'remove-special-characters-from-permalinks' ) . '</span>';
			}
			/* translators: %s: plugin version number */
			echo '</a><span>' . esc_html( sprintf( __( 'Version %s', 'remove-special-characters-from-permalinks' ), self::version() ) ) . '</span></div>';
			echo '<div class="rsc-header__links">' . self::ai_pill(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
			echo '<a href="https://wpfactory.com/docs/remove-special-characters-permalinks/" target="_blank" rel="noopener">' . esc_html__( 'Documentation', 'remove-special-characters-from-permalinks' ) . '</a>';
			echo '<a href="https://wpfactory.com/contact-us/" target="_blank" rel="noopener">' . esc_html__( 'Support', 'remove-special-characters-from-permalinks' ) . '</a></div></div>';
			echo '<nav class="rsc-header__tabs" aria-label="' . esc_attr__( 'Remove Special Characters', 'remove-special-characters-from-permalinks' ) . '">';
			foreach ( self::views() as $key => $label ) {
				$count = 'fix' === $key && $counts['total'] ? ' <span class="count">' . esc_html( number_format_i18n( $counts['total'] ) ) . '</span>' : '';
				echo '<a href="' . esc_url( self::url( $key ) ) . '"' . ( $key === $view ? ' class="on" aria-current="page"' : '' ) . '>' . esc_html( $label ) . $count . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $count is escaped above.
			}
			echo '</nav></header><hr class="wp-header-end">';
		}

		/**
		 * @return string Credits pill, or a Connect pill.
		 */
		public static function ai_pill( $small = false ) {
			if ( ! Ai::available() ) {
				return '';
			}
			$class = 'pill' . ( $small ? ' pill-sm' : '' );
			if ( ! Ai::connected() ) {
				return '<a class="' . $class . ' is-off" href="' . esc_url( Ai::screen_url() ) . '">' . ( $small ? '' : '<span class="pill-k">' . esc_html__( 'AI', 'remove-special-characters-from-permalinks' ) . '</span> ' ) . esc_html__( 'Not connected', 'remove-special-characters-from-permalinks' ) . '</a>';
			}
			$balance = Ai::balance( true );
			if ( null !== $balance && $balance < 10 && current_user_can( 'manage_options' ) ) {
				return '<a class="btn btn-secondary' . ( $small ? ' btn-xs' : ' btn-sm' ) . '" href="' . esc_url( Ai::buy_url() ) . '">' . esc_html__( 'Buy credits', 'remove-special-characters-from-permalinks' ) . '</a>';
			}
			/* translators: %s: number of credits */
			$label = null === $balance ? __( 'AI credits', 'remove-special-characters-from-permalinks' ) : sprintf( _n( '%s credit', '%s credits', $balance, 'remove-special-characters-from-permalinks' ), number_format_i18n( $balance ) );
			return '<a class="' . $class . '" href="' . esc_url( Ai::screen_url() ) . '">' . ( $small ? '' : '<span class="pill-k">' . esc_html__( 'AI', 'remove-special-characters-from-permalinks' ) . '</span> ' ) . esc_html( $label ) . '</a>';
		}

		/**
		 * Results of the last form post, from the address.
		 */
		private function messages() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only, after a nonce-checked redirect.
			if ( isset( $_GET['saved'] ) ) {
				echo self::toast( __( 'Settings saved.', 'remove-special-characters-from-permalinks' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in toast().
			}
			if ( isset( $_GET['undone'] ) ) {
				echo self::toast( __( 'Undone: the old link is back.', 'remove-special-characters-from-permalinks' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in toast().
			}
			if ( isset( $_GET['trscfp_transliteration'] ) && 'on' === $_GET['trscfp_transliteration'] ) {
				echo self::toast( __( 'Readable links for other alphabets are on. Each item gets its new link the next time it is saved, and its old link keeps working.', 'remove-special-characters-from-permalinks' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in toast().
			}
			if ( isset( $_GET['error'] ) ) {
				echo self::toast( sanitize_text_field( wp_unslash( $_GET['error'] ) ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in toast().
			}
			// phpcs:enable
		}

		/**
		 * The one-time offer to write other alphabets in Latin letters (sites that used 1.x).
		 */
		private function letters_offer() {
			if ( false !== get_option( Settings::OPTION ) ) {
				return;
			}
			$alphabet = Core::instance()->site_alphabet();
			if ( ! $alphabet ) {
				return;
			}
			$url     = wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'trscfp_transliteration',
						'choice' => 'on',
					),
					admin_url( 'admin-post.php' )
				),
				'trscfp_transliteration'
			);
			$example = sanitize_title_with_dashes( remove_accents( Transliteration::transliterate( $alphabet[1] ) ) );
			/* translators: 1: alphabet name, for example Cyrillic, 2: a title in that alphabet, 3: the link it becomes */
			$text = sprintf( __( 'Titles in %1$s can now become readable links: "%2$s" becomes %3$s. Your links stay as they are until an item is saved again.', 'remove-special-characters-from-permalinks' ), $alphabet[0], $alphabet[1], $example );
			echo '<div class="banner banner-info"><span>' . esc_html( $text ) . '</span><a class="btn btn-secondary btn-sm" href="' . esc_url( $url ) . '">' . esc_html__( 'Turn on', 'remove-special-characters-from-permalinks' ) . '</a></div>';
		}

		/*
		 * Overview.
		 */

		/**
		 * @return string[] Labels of the content types that get clean links.
		 */
		private function cleaned_types() {
			$labels = array(
				'clean_posts'      => __( 'posts', 'remove-special-characters-from-permalinks' ),
				'clean_pages'      => __( 'pages', 'remove-special-characters-from-permalinks' ),
				'clean_products'   => __( 'products', 'remove-special-characters-from-permalinks' ),
				'clean_categories' => __( 'categories', 'remove-special-characters-from-permalinks' ),
				'clean_tags'       => __( 'tags', 'remove-special-characters-from-permalinks' ),
			);
			if ( ! class_exists( 'WooCommerce' ) ) {
				unset( $labels['clean_products'] );
			}
			$on = array();
			foreach ( $labels as $key => $label ) {
				if ( Settings::on( $key ) ) {
					$on[] = $label;
				}
			}
			return $on;
		}

		/**
		 * @param string[] $items Words.
		 * @return string "a, b and c".
		 */
		private static function and_list( $items ) {
			$items = array_values( $items );
			if ( count( $items ) < 2 ) {
				return implode( '', $items );
			}
			$last = array_pop( $items );
			/* translators: 1: list of items, 2: last item */
			return sprintf( __( '%1$s and %2$s', 'remove-special-characters-from-permalinks' ), implode( ', ', $items ), $last );
		}

		/**
		 * @return string Name of the letter table in use, with where it comes from.
		 */
		private function table_label() {
			$tables = Settings::tables();
			$stored = Settings::get( 'table' );
			if ( isset( $tables[ $stored ] ) ) {
				return $tables[ $stored ];
			}
			$site = Settings::site_table();
			/* translators: %s: language */
			return $site ? sprintf( __( '%s, from the site language', 'remove-special-characters-from-permalinks' ), $tables[ $site ] ) : __( 'General, from the site language', 'remove-special-characters-from-permalinks' );
		}

		private function view_overview() {
			$counts = Fix::instance()->counts();
			$types  = $this->cleaned_types();
			$plain  = '' === (string) get_option( 'permalink_structure' );
			self::page_head(
				__( 'Overview', 'remove-special-characters-from-permalinks' ),
				__( 'Clean, readable links', 'remove-special-characters-from-permalinks' ),
				__( 'Emoji, symbols and letters from other alphabets become readable links when you save. Old links keep working.', 'remove-special-characters-from-permalinks' )
			);
			echo '<div class="stack">';
			$this->letters_offer();
			if ( $plain ) {
				echo '<div class="banner banner-warn" role="status"><span>' . esc_html__( 'Your links use the Plain setting (?p=123), so they have nothing to clean. Choose Post name to get readable links.', 'remove-special-characters-from-permalinks' ) . '</span><a class="btn btn-secondary btn-sm" href="' . esc_url( admin_url( 'options-permalink.php' ) ) . '">' . esc_html__( 'Permalink settings', 'remove-special-characters-from-permalinks' ) . '</a></div>';
			} elseif ( ! $types ) {
				echo '<div class="banner banner-warn" role="status"><span>' . esc_html__( 'Off: no content type gets clean links when you save.', 'remove-special-characters-from-permalinks' ) . '</span><a class="btn btn-text btn-sm" href="' . esc_url( self::url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'remove-special-characters-from-permalinks' ) . '</a></div>';
			} else {
				/* translators: %s: list of content types, for example "posts, pages and products" */
				echo '<div class="banner banner-ok" role="status"><span><b>' . esc_html__( 'On:', 'remove-special-characters-from-permalinks' ) . '</b> ' . esc_html( sprintf( __( 'new %s get clean links', 'remove-special-characters-from-permalinks' ), self::and_list( $types ) ) ) . '</span><a class="btn btn-text btn-sm" href="' . esc_url( self::url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'remove-special-characters-from-permalinks' ) . '</a></div>';
			}
			echo '<div class="grid"><div class="stack">';

			// Links that can be cleaned.
			echo '<section class="card stat-card" aria-label="' . esc_attr__( 'Links you can clean', 'remove-special-characters-from-permalinks' ) . '"><div class="stat"><div>';
			if ( $counts['total'] ) {
				$parts = array();
				foreach ( Fix::groups() as $group => $label ) {
					if ( $counts[ $group ] ) {
						$parts[] = Fix::group_count( $group, $counts[ $group ] );
					}
				}
				/* translators: %s: number of links */
				echo '<p class="stat-title"><span class="stat-num">' . esc_html( number_format_i18n( $counts['total'] ) ) . '</span>' . esc_html( _n( 'link on your site can be cleaned', 'links on your site can be cleaned', $counts['total'], 'remove-special-characters-from-permalinks' ) ) . '</p>';
				echo '<p class="row-meta">' . esc_html( implode( ', ', $parts ) . '. ' . __( 'Nothing changes until you choose.', 'remove-special-characters-from-permalinks' ) ) . '</p>';
				echo '</div><a class="btn btn-primary" href="' . esc_url( self::url( 'fix' ) ) . '">' . esc_html__( 'Preview', 'remove-special-characters-from-permalinks' ) . '</a></div></section>';
			} else {
				echo '<p class="stat-title"><span class="stat-num">0</span>' . esc_html__( 'links need cleaning', 'remove-special-characters-from-permalinks' ) . '</p>';
				echo '<p class="row-meta">' . esc_html__( 'Every published link on your site is readable.', 'remove-special-characters-from-permalinks' ) . '</p></div></div></section>';
			}

			// Try it.
			$tables = Settings::tables();
			$table  = Settings::table_in_use();
			echo '<section class="card" aria-labelledby="rsc-try-h"><div class="card-head"><div><h2 class="card-title" id="rsc-try-h">' . esc_html__( 'Try it', 'remove-special-characters-from-permalinks' ) . '</h2><p class="row-meta">' . esc_html__( 'Type a title and see the link it gets. Nothing is saved.', 'remove-special-characters-from-permalinks' ) . '</p></div>';
			if ( Core::instance()->transliterate_on() ) {
				/* translators: %s: letter table name */
				echo '<span class="small muted">' . esc_html( sprintf( __( 'Letter table: %s', 'remove-special-characters-from-permalinks' ), $this->table_label() ) ) . '</span>';
			}
			echo '</div><form class="card-body" method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" data-rsc-try>';
			echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preview only, nothing is saved.
			$title = isset( $_GET['try'] ) ? sanitize_text_field( wp_unslash( $_GET['try'] ) ) : 'Grand Opening 🎉 Sale ★ 50% Off';
			echo '<label class="label" for="rsc-try-title">' . esc_html__( 'Title', 'remove-special-characters-from-permalinks' ) . '</label>';
			echo '<input id="rsc-try-title" class="input" name="try" value="' . esc_attr( $title ) . '" aria-describedby="rsc-try-note" autocomplete="off">';
			echo '<div class="samples"><span class="small muted">' . esc_html__( 'Or try:', 'remove-special-characters-from-permalinks' ) . '</span>';
			$samples = array( 'Весенняя распродажа ☀ Spring Sale', 'Über uns ♥', 'Καλοκαιρινό φόρεμα', '东京天气预报 ☔' );
			foreach ( $samples as $sample ) {
				echo '<button type="submit" name="try" value="' . esc_attr( $sample ) . '" class="btn btn-secondary btn-xs" data-try="' . esc_attr( $sample ) . '">' . esc_html( $sample ) . '</button>';
			}
			echo '<noscript><button type="submit" class="btn btn-secondary btn-xs">' . esc_html__( 'Show the link', 'remove-special-characters-from-permalinks' ) . '</button></noscript>';
			$try = $this->try_title( $title );
			echo '</div><div class="try-out" aria-live="polite"><div class="lp-label">' . esc_html__( 'Link it gets', 'remove-special-characters-from-permalinks' ) . '</div>';
			echo '<div class="try-link">' . esc_html( self::site_prefix() ) . '<b id="rsc-try-slug"' . ( $try['kept'] ? ' class="is-kept"' : '' ) . '>' . esc_html( $try['slug'] ) . '</b>/</div>';
			echo '<p class="try-note" id="rsc-try-note">' . esc_html( $try['note'] ) . '</p></div></form></section>';

			// What is on.
			$keep    = Settings::on( 'keep_old_links' );
			$records = Links::instance()->count_active();
			echo '<section class="card" aria-labelledby="rsc-status-h"><div class="card-head"><h2 class="card-title" id="rsc-status-h">' . esc_html__( 'What is on', 'remove-special-characters-from-permalinks' ) . '</h2><a class="btn btn-text btn-sm" href="' . esc_url( self::url( 'settings' ) ) . '">' . esc_html__( 'Change', 'remove-special-characters-from-permalinks' ) . '</a></div>';
			if ( Core::instance()->transliterate_on() ) {
				/* translators: %s: letter table name */
				$this->status_row( __( 'Letters', 'remove-special-characters-from-permalinks' ), sprintf( __( 'Written in Latin letters with the %s table. Letters are never dropped.', 'remove-special-characters-from-permalinks' ), $tables[ $table ] ?? __( 'general', 'remove-special-characters-from-permalinks' ) ), self::chip( __( 'On', 'remove-special-characters-from-permalinks' ), 'ok' ) );
			} else {
				$this->status_row( __( 'Letters', 'remove-special-characters-from-permalinks' ), __( 'Letters from other alphabets are left out of links. Turn on Latin letters in Settings to keep them.', 'remove-special-characters-from-permalinks' ), self::chip( __( 'Off', 'remove-special-characters-from-permalinks' ) ) );
			}
			/* translators: %s: list of content types */
			$this->status_row( __( 'Content', 'remove-special-characters-from-permalinks' ), $types ? ucfirst( sprintf( __( '%s, when you save them', 'remove-special-characters-from-permalinks' ), self::and_list( $types ) ) ) : __( 'Nothing is cleaned when you save.', 'remove-special-characters-from-permalinks' ), $types ? self::chip( __( 'On', 'remove-special-characters-from-permalinks' ), 'ok' ) : self::chip( __( 'Off', 'remove-special-characters-from-permalinks' ), 'warn' ) );
			if ( $keep && ! $records ) {
				$this->status_row( __( 'Old links', 'remove-special-characters-from-permalinks' ), __( 'Kept working: when a link changes, visitors on the old one are sent to the new one', 'remove-special-characters-from-permalinks' ), self::chip( __( 'On', 'remove-special-characters-from-permalinks' ), 'ok' ) );
			} elseif ( $keep ) {
				/* translators: %s: number of old links */
				$this->status_row( __( 'Old links', 'remove-special-characters-from-permalinks' ), sprintf( _n( 'Kept working: %s old link sends visitors to the new one', 'Kept working: %s old links send visitors to the new ones', $records, 'remove-special-characters-from-permalinks' ), number_format_i18n( $records ) ), self::chip( __( 'On', 'remove-special-characters-from-permalinks' ), 'ok' ) );
			} else {
				$this->status_row( __( 'Old links', 'remove-special-characters-from-permalinks' ), __( 'Not forwarded by this plugin. Posts and products still use WordPress\'s own forwarding.', 'remove-special-characters-from-permalinks' ), self::chip( __( 'Off', 'remove-special-characters-from-permalinks' ), 'warn' ) );
			}
			if ( $plain ) {
				$this->status_row( __( 'Permalinks', 'remove-special-characters-from-permalinks' ), __( 'Plain: links are ?p=123, so there is nothing to clean', 'remove-special-characters-from-permalinks' ), self::chip( __( 'Plain', 'remove-special-characters-from-permalinks' ), 'warn' ) );
			} else {
				/* translators: %s: example link */
				$this->status_row( __( 'Permalinks', 'remove-special-characters-from-permalinks' ), sprintf( __( 'Readable, for example %s', 'remove-special-characters-from-permalinks' ), self::site_prefix() . 'sample-post/' ), self::chip( __( 'OK', 'remove-special-characters-from-permalinks' ), 'ok' ) );
			}
			if ( class_exists( 'WooCommerce' ) ) {
				$this->status_row( __( 'WooCommerce', 'remove-special-characters-from-permalinks' ), __( 'Found: product and product category links are cleaned too', 'remove-special-characters-from-permalinks' ), self::chip( __( 'Found', 'remove-special-characters-from-permalinks' ), 'ok' ) );
			}
			echo '</section></div><div class="stack">';

			// AI links.
			if ( Ai::available() ) {
				echo '<section class="card" aria-labelledby="rsc-ai-h"><div class="card-head"><h2 class="card-title" id="rsc-ai-h">' . esc_html__( 'AI links', 'remove-special-characters-from-permalinks' ) . '</h2>' . self::ai_pill( true ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in ai_pill().
				echo '<div class="card-body stack rsc-tight"><p>' . esc_html__( 'For titles in Chinese, Japanese, Korean and other scripts with no letter table, AI can write a readable link. You pick it, then save as usual.', 'remove-special-characters-from-permalinks' ) . '</p>';
				echo '<p class="small muted">' . esc_html__( '1 credit for a link in the editor. About 1 credit for 25 links in Fix existing links.', 'remove-special-characters-from-permalinks' ) . '</p></div>';
				if ( Ai::connected() ) {
					echo '<div class="card-foot"><span class="small muted">' . esc_html__( 'Connected to WPFactory AI', 'remove-special-characters-from-permalinks' ) . '</span><a class="btn btn-text btn-sm" href="' . esc_url( Ai::screen_url() ) . '">' . esc_html__( 'Usage', 'remove-special-characters-from-permalinks' ) . '</a></div>';
				} else {
					echo '<div class="card-foot"><span class="small">' . esc_html__( 'You get 100 free credits a month.', 'remove-special-characters-from-permalinks' ) . '</span><a class="btn btn-secondary btn-sm" href="' . esc_url( Ai::screen_url() ) . '">' . esc_html__( 'Connect', 'remove-special-characters-from-permalinks' ) . '</a></div>';
				}
				echo '</section>';
			}

			// Recent changes.
			$recent = $this->changes_query( 'all', '', 3 );
			echo '<section class="card" aria-labelledby="rsc-rc-h"><div class="card-head"><h2 class="card-title" id="rsc-rc-h">' . esc_html__( 'Recent changes', 'remove-special-characters-from-permalinks' ) . '</h2>';
			if ( $recent['rows'] ) {
				echo '<a class="btn btn-text btn-sm" href="' . esc_url( self::url( 'changes' ) ) . '">' . esc_html__( 'See all', 'remove-special-characters-from-permalinks' ) . '</a>';
			}
			echo '</div>';
			foreach ( $recent['rows'] as $row ) {
				echo '<div class="row"><div><p class="row-title small">' . esc_html( $this->row_title( $row ) ) . '</p><p class="row-meta"><span class="url">' . esc_html( self::show_path( $row->new_path ) ) . '</span><br>' . esc_html( self::when( strtotime( $row->created_gmt . ' UTC' ) ) . ', ' . $this->source_label( $row->source ) ) . '</p></div></div>';
			}
			if ( ! $recent['rows'] ) {
				echo '<div class="card-body"><p class="small muted">' . esc_html__( 'No links changed yet. New posts, pages and products get clean links when you save them.', 'remove-special-characters-from-permalinks' ) . '</p></div>';
			}
			echo '</section>';

			// What Pro adds: plain text and one link. The Pro settings show as locked previews on Settings.
			if ( ! self::is_pro() ) {
				echo '<section class="card pro-box" aria-labelledby="rsc-pro-h"><div class="card-head"><h2 class="card-title" id="rsc-pro-h">' . esc_html__( 'Pro adds', 'remove-special-characters-from-permalinks' ) . '</h2></div><ul class="plain-list small">';
				$lines = array(
					__( 'Link rules: most words, words to leave out, replacements and exceptions, per content type', 'remove-special-characters-from-permalinks' ),
					__( 'Redirect manager with visit counts, chain and loop checks, CSV import and export', 'remove-special-characters-from-permalinks' ),
					__( 'Health scan on a schedule with an email report', 'remove-special-characters-from-permalinks' ),
				);
				foreach ( $lines as $line ) {
					echo '<li>' . esc_html( $line ) . '</li>';
				}
				echo '</ul><div class="card-foot"><a class="btn btn-primary btn-sm" href="https://wpfactory.com/item/remove-special-characters-from-permalinks-wordpress-plugin/" target="_blank" rel="noopener">' . esc_html__( 'See what Pro adds', 'remove-special-characters-from-permalinks' ) . '</a></div></section>';
			}
			echo '</div></div></div>';
		}

		/**
		 * @param string $title Title.
		 * @param string $meta  Help line.
		 * @param string $chip  Chip HTML.
		 */
		private function status_row( $title, $meta, $chip ) {
			echo '<div class="row"><div><p class="row-title">' . esc_html( $title ) . '</p><p class="row-meta">' . esc_html( $meta ) . '</p></div>' . $chip . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Chip escaped in chip().
		}

		/**
		 * The link a title gets, as WordPress and this plugin write it on save.
		 *
		 * @param string $title Title.
		 * @return array slug, note, kept.
		 */
		public function try_title( $title ) {
			$core    = Core::instance();
			$raw     = $core->slug_from_title( $title );
			$slug    = $core->has_special_characters( $raw ) ? $core->clean_slug( $raw ) : $raw;
			$shown   = rawurldecode( $slug );
			$symbols = (bool) preg_match( '/[^\p{L}\p{M}\p{N}\s\-_.,\'"!?:;()&%]/u', $title );
			$other   = (bool) preg_match( '/[^\x00-\x7F\p{Latin}\p{M}\p{N}\p{P}\p{S}\s]/u', $title );
			$kept    = (bool) preg_match( '/[^\x00-\x7F]/', $shown );
			$notes   = array();
			if ( '' === $shown ) {
				$notes[] = Ai::available()
					? __( 'Nothing readable is left. AI can write a link in the editor, or type one.', 'remove-special-characters-from-permalinks' )
					: __( 'Nothing readable is left. Type a link in the editor.', 'remove-special-characters-from-permalinks' );
			} elseif ( $kept ) {
				$script = Fix::script_name( $shown );
				$notes[] = $script
					/* translators: %s: script name, for example Chinese */
					? sprintf( __( 'No letter table for %s: the letters stay as they are.', 'remove-special-characters-from-permalinks' ), $script )
					: __( 'No letter table for these letters: they stay as they are.', 'remove-special-characters-from-permalinks' );
				if ( Ai::available() ) {
					$notes[] = __( 'AI can write a readable link in the editor.', 'remove-special-characters-from-permalinks' );
				}
			} elseif ( $other && $core->transliterate_on() ) {
				$notes[] = __( 'Letters from other alphabets written in Latin letters.', 'remove-special-characters-from-permalinks' );
			} elseif ( $other ) {
				$notes[] = __( 'Letters from other alphabets are left out. Turn on Latin letters in Settings to keep them.', 'remove-special-characters-from-permalinks' );
			}
			if ( $symbols && '' !== $shown ) {
				$notes[] = __( 'Emoji and symbols removed.', 'remove-special-characters-from-permalinks' );
			}
			if ( ! $notes ) {
				$notes[] = __( 'Nothing to clean: this title already gives a readable link.', 'remove-special-characters-from-permalinks' );
			}
			return array(
				'slug' => $shown,
				'note' => implode( ' ', $notes ),
				'kept' => $kept || '' === $shown,
			);
		}

		public function ajax_try() {
			check_ajax_referer( self::NONCE, 'nonce' );
			if ( ! current_user_can( self::CAP ) ) {
				wp_send_json_error( null, 403 );
			}
			$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
			wp_send_json_success( $this->try_title( $title ) );
		}

		/*
		 * Fix existing links.
		 */

		private function view_fix() {
			$run = Fix::instance()->run();
			if ( $run && in_array( $run['status'], array( 'running', 'undoing' ), true ) ) {
				$this->fix_running( $run );
			} elseif ( $run ) {
				$this->fix_done( $run );
			} else {
				$this->fix_preview();
			}
		}

		/**
		 * @return bool Whether the AI column shows for this user.
		 */
		private static function ai_column() {
			return Ai::available() && Settings::user_can_ai();
		}

		private function fix_preview() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view filter.
			$all    = ! empty( $_GET['all'] );
			$ai     = self::ai_column();
			$rows   = Fix::instance()->scan( $all, Fix::MAX, $ai );
			$total  = count( $rows );
			$groups = array_fill_keys( array_keys( Fix::groups() ), 0 );
			$ticked = 0;
			foreach ( $rows as $i => $row ) {
				$rows[ $i ]['answer'] = $ai && '' !== $row['flag'] ? Ai::answer( $row['kind'] . ':' . $row['id'], $row['title'] ) : '';
				$row                  = $rows[ $i ];
				++$groups[ $row['group'] ];
				if ( $ai && $row['ai_tick'] && 'long' !== $row['flag'] && '' === $row['answer'] ) {
					++$ticked;
				}
			}
			$fixable = 0;
			$flagged = 0;
			foreach ( $rows as $row ) {
				if ( '' !== $row['slug'] && $row['slug'] !== $row['from'] ) {
					++$fixable;
				}
				if ( '' !== $row['flag'] ) {
					++$flagged;
				}
			}
			$ai = $ai && $flagged;
			self::page_head(
				__( 'Fix existing links', 'remove-special-characters-from-permalinks' ),
				/* translators: %s: number of links */
				$total ? sprintf( _n( '%s link can be cleaned', '%s links can be cleaned', $total, 'remove-special-characters-from-permalinks' ), number_format_i18n( $total ) ) : __( 'Every link is clean', 'remove-special-characters-from-permalinks' ),
				__( 'Find links on your site with emoji, symbols or letters from other alphabets, see what each will become, then fix them. Old links keep working.', 'remove-special-characters-from-permalinks' )
			);
			echo '<div class="stack">';
			echo '<div class="toast" role="status" id="rsc-ai-toast" hidden></div><div id="rsc-ai-msg" hidden></div>';
			echo '<div class="stat-tiles" aria-label="' . esc_attr__( 'Links that can be cleaned, by type', 'remove-special-characters-from-permalinks' ) . '">';
			foreach ( Fix::groups() as $group => $label ) {
				echo '<div class="tile"><div class="eyebrow">' . esc_html( $label ) . '</div><b>' . esc_html( number_format_i18n( $groups[ $group ] ) ) . '</b></div>';
			}
			echo '</div>';

			echo '<form class="card" id="rsc-fix-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" aria-labelledby="rsc-pv-h">';
			echo self::form_fields( 'trscfp_fix_start' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in form_fields().
			echo '<input type="hidden" name="payload" value="" id="rsc-payload"><input type="hidden" name="credits" value="0" id="rsc-credits">';
			echo '<div class="card-head"><div><h2 class="card-title" id="rsc-pv-h">' . esc_html__( 'Preview', 'remove-special-characters-from-permalinks' ) . '</h2><p class="row-meta">' . esc_html__( 'Old links keep working: each one redirects to its new link.', 'remove-special-characters-from-permalinks' ) . '</p></div><div class="head-actions">';
			if ( $ai && $total ) {
				$credits = Ai::credits_for( $ticked );
				echo '<button type="button" class="btn btn-secondary" id="rsc-ai-go"' . ( $ticked ? '' : ' disabled' ) . '>';
				/* translators: %s: number of links */
				echo '<span id="rsc-ai-n" data-one="' . esc_attr( _n( 'Write %s link with AI', 'Write %s links with AI', 1, 'remove-special-characters-from-permalinks' ) ) . '" data-many="' . esc_attr( _n( 'Write %s link with AI', 'Write %s links with AI', 2, 'remove-special-characters-from-permalinks' ) ) . '">' . esc_html( sprintf( _n( 'Write %s link with AI', 'Write %s links with AI', $ticked, 'remove-special-characters-from-permalinks' ), number_format_i18n( $ticked ) ) ) . '</span>';
				/* translators: %s: number of credits */
				echo '<span id="rsc-ai-c" data-one="' . esc_attr( _n( '(about %s credit)', '(about %s credits)', 1, 'remove-special-characters-from-permalinks' ) ) . '" data-many="' . esc_attr( _n( '(about %s credit)', '(about %s credits)', 2, 'remove-special-characters-from-permalinks' ) ) . '">' . esc_html( sprintf( _n( '(about %s credit)', '(about %s credits)', $credits, 'remove-special-characters-from-permalinks' ), number_format_i18n( $credits ) ) ) . '</span></button>';
			}
			if ( $total ) {
				/* translators: %s: number of links */
				echo '<button type="submit" class="btn btn-primary" id="rsc-fix-go"' . ( $fixable ? '' : ' disabled' ) . ' data-one="' . esc_attr( _n( 'Fix %s link', 'Fix %s links', 1, 'remove-special-characters-from-permalinks' ) ) . '" data-many="' . esc_attr( _n( 'Fix %s link', 'Fix %s links', 2, 'remove-special-characters-from-permalinks' ) ) . '">' . esc_html( sprintf( _n( 'Fix %s link', 'Fix %s links', $fixable, 'remove-special-characters-from-permalinks' ), number_format_i18n( $fixable ) ) ) . '</button>';
			}
			echo '</div></div>';

			// Drafts switch: a link to the same view with or without them.
			echo '<div class="setting is-switch"><div><p class="row-title" id="rsc-incl-h">' . esc_html__( 'Drafts, private and scheduled posts', 'remove-special-characters-from-permalinks' ) . '</p><p class="row-meta">' . esc_html__( 'Off: only published items are listed. Their links are not public yet, so nothing needs to redirect.', 'remove-special-characters-from-permalinks' ) . '</p></div>';
			echo '<div class="ctl">' . self::toggle( '', $all, 'rsc-incl-h', array( 'data-href' => $all ? self::url( 'fix' ) : self::url( 'fix', array( 'all' => 1 ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in toggle().
			echo '<noscript><a class="btn btn-text btn-sm" href="' . esc_url( $all ? self::url( 'fix' ) : self::url( 'fix', array( 'all' => 1 ) ) ) . '">' . esc_html( $all ? __( 'Hide them', 'remove-special-characters-from-permalinks' ) : __( 'Show them', 'remove-special-characters-from-permalinks' ) ) . '</a></noscript></div></div>';

			if ( ! $total ) {
				echo '<div class="empty"><p class="row-title">' . esc_html__( 'Nothing to fix', 'remove-special-characters-from-permalinks' ) . '</p><p>' . esc_html__( 'No link on your site has emoji, symbols or letters from other alphabets. New items get clean links when you save them.', 'remove-special-characters-from-permalinks' ) . '</p></div></form></div>';
				return;
			}

			echo '<div class="table-wrap"><table class="table t-fix"><thead><tr><th class="c-check"><input type="checkbox" checked id="rsc-all" aria-label="' . esc_attr__( 'Select all', 'remove-special-characters-from-permalinks' ) . '"></th>';
			echo '<th>' . esc_html__( 'Item', 'remove-special-characters-from-permalinks' ) . '</th><th>' . esc_html__( 'Current link', 'remove-special-characters-from-permalinks' ) . '</th><th>' . esc_html__( 'New link', 'remove-special-characters-from-permalinks' ) . '</th>';
			if ( $ai ) {
				echo '<th class="c-ai">' . esc_html__( 'AI', 'remove-special-characters-from-permalinks' ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $rows as $n => $row ) {
				$this->fix_row( $n, $row, $ai, $n >= self::SHOW );
			}
			echo '</tbody></table></div>';
			if ( $total > self::SHOW ) {
				$more = $total - self::SHOW;
				/* translators: 1: rows shown, 2: all rows */
				echo '<div class="card-foot" id="rsc-more-foot"><span class="small muted">' . esc_html( sprintf( _n( 'Showing %1$s of %2$s link.', 'Showing %1$s of %2$s links.', $total, 'remove-special-characters-from-permalinks' ), number_format_i18n( self::SHOW ), number_format_i18n( $total ) ) ) . '</span>';
				/* translators: %s: number of rows */
				echo '<button type="button" class="btn btn-text btn-sm" id="rsc-more">' . esc_html( sprintf( _n( 'Show %s more', 'Show %s more', $more, 'remove-special-characters-from-permalinks' ), number_format_i18n( $more ) ) ) . '</button></div>';
				echo '<noscript><style>#rsc .rsc-extra{display:table-row!important}#rsc-more-foot{display:none}</style></noscript>';
			}
			echo '</form></div>';
		}

		/**
		 * @param int   $n     Row number.
		 * @param array $row   Row from Fix::scan().
		 * @param bool  $ai    AI column.
		 * @param bool  $extra Hidden until "Show more".
		 */
		private function fix_row( $n, $row, $ai, $extra ) {
			$key   = $row['kind'] . ':' . $row['id'];
			$slug  = rawurldecode( $row['slug'] );
			$label = sprintf(
				/* translators: %s: item title */
				__( 'New link for %s', 'remove-special-characters-from-permalinks' ),
				$row['title']
			);
			$answer = isset( $row['answer'] ) ? $row['answer'] : '';
			if ( '' !== $answer ) {
				$slug = $answer;
			}
			$tick = $ai && $row['ai_tick'] && '' === $answer;
			echo '<tr data-key="' . esc_attr( $key ) . '" data-title="' . esc_attr( $row['title'] ) . '" data-type="' . esc_attr( $row['sub'] ) . '" data-from="' . esc_attr( rawurldecode( $row['from'] ) ) . '"' . ( '' !== $answer ? ' data-ai="1"' : '' ) . ( $extra ? ' class="rsc-extra" hidden' : '' ) . '>';
			/* translators: %s: item title */
			echo '<td class="c-check"><input type="checkbox" class="rsc-pick" name="pick[]" value="' . esc_attr( $key ) . '"' . checked( '' !== $slug || $tick, true, false ) . ' aria-label="' . esc_attr( sprintf( __( 'Include %s', 'remove-special-characters-from-permalinks' ), $row['title'] ) ) . '"></td>';
			echo '<td><div class="t-title">' . esc_html( $row['title'] ) . '</div><div class="t-meta">' . esc_html( $row['meta'] ) . '</div></td>';
			echo '<td><span class="url old">' . esc_html( $row['current'] ) . '</span></td>';
			echo '<td><div class="slug-edit"><span class="pre">' . esc_html( $row['prefix'] ) . '</span><input class="input input-sm rsc-slug" name="slug[' . esc_attr( $key ) . ']" value="' . esc_attr( $slug ) . '" placeholder="' . esc_attr__( 'Nothing readable left', 'remove-special-characters-from-permalinks' ) . '" aria-label="' . esc_attr( $label ) . '"><span class="ai-tag"' . ( '' !== $answer ? '' : ' hidden' ) . '>' . esc_html__( 'AI', 'remove-special-characters-from-permalinks' ) . '</span></div>';
			if ( $row['taken'] && '' === $answer ) {
				/* translators: 1: number added to the link, 2: the link without it */
				echo '<div class="note-warn">' . esc_html( sprintf( __( '%1$s: %2$s is already used by another item', 'remove-special-characters-from-permalinks' ), substr( $slug, strlen( rawurldecode( $row['clean'] ) ) ), rawurldecode( $row['clean'] ) ) ) . '</div>';
			}
			$hint = '';
			switch ( $row['flag'] ) {
				case 'emoji':
					$hint = $ai ? __( 'Only emoji: AI can write a link, or type one.', 'remove-special-characters-from-permalinks' ) : __( 'Only emoji: type a link, or leave it unticked.', 'remove-special-characters-from-permalinks' );
					break;
				case 'empty':
					$hint = $ai ? __( 'Nothing readable is left: AI can write a link, or type one.', 'remove-special-characters-from-permalinks' ) : __( 'Nothing readable is left: type a link, or leave it unticked.', 'remove-special-characters-from-permalinks' );
					break;
				case 'letters':
					$hint = $row['script']
						/* translators: %s: script name, for example Chinese */
						? sprintf( __( 'No letter table for %s: the letters stay as they are', 'remove-special-characters-from-permalinks' ), $row['script'] )
						: __( 'No letter table for these letters: they stay as they are', 'remove-special-characters-from-permalinks' );
					break;
				case 'long':
					$length = strlen( $slug );
					$hint   = $ai
						/* translators: %s: number of characters */
						? sprintf( _n( '%s character. Tick AI for a shorter link.', '%s characters. Tick AI for a shorter link.', $length, 'remove-special-characters-from-permalinks' ), number_format_i18n( $length ) )
						/* translators: %s: number of characters */
						: sprintf( _n( '%s character.', '%s characters.', $length, 'remove-special-characters-from-permalinks' ), number_format_i18n( $length ) );
					break;
			}
			if ( '' !== $hint && '' === $answer ) {
				echo '<div class="hint">' . esc_html( $hint ) . '</div>';
			}
			echo '<div class="note-warn rsc-ai-note" hidden></div></td>';
			if ( $ai ) {
				echo '<td class="c-ai">';
				if ( '' !== $row['flag'] ) {
					echo '<label class="ai-tick"><input type="checkbox" class="rsc-ai" name="ai[]" value="' . esc_attr( $key ) . '"' . checked( $tick && 'long' !== $row['flag'], true, false ) . ' aria-label="' . esc_attr__( 'Write this link with AI', 'remove-special-characters-from-permalinks' ) . '">' . esc_html__( 'AI', 'remove-special-characters-from-permalinks' ) . '</label>';
				}
				echo '</td>';
			}
			echo '</tr>';
		}

		/**
		 * @param array $run Run.
		 * @return array Links done and all links. An undo counts only the links the run fixed.
		 */
		private static function progress( $run ) {
			if ( 'undo' !== $run['mode'] ) {
				return array( (int) $run['pos'], (int) $run['total'] );
			}
			$done  = 0;
			$total = 0;
			foreach ( $run['results'] as $n => $result ) {
				if ( 'fixed' === $result['r'] ) {
					++$total;
					if ( $n < (int) $run['pos'] ) {
						++$done;
					}
				}
			}
			return array( $done, $total );
		}

		/**
		 * @param array $run Run.
		 */
		private function fix_running( $run ) {
			$undo = 'undo' === $run['mode'];
			list( $done, $total ) = self::progress( $run );
			self::page_head(
				__( 'Fix existing links', 'remove-special-characters-from-permalinks' ),
				$undo
					/* translators: %s: number of links */
					? sprintf( _n( 'Undoing %s link', 'Undoing %s links', $total, 'remove-special-characters-from-permalinks' ), number_format_i18n( $total ) )
					/* translators: %s: number of links */
					: sprintf( _n( 'Fixing %s link', 'Fixing %s links', $total, 'remove-special-characters-from-permalinks' ), number_format_i18n( $total ) ),
				$undo ? __( 'You can leave this page; the run goes on.', 'remove-special-characters-from-permalinks' ) : __( 'You can leave this page; we will email you when it is done.', 'remove-special-characters-from-permalinks' )
			);
			$pct = $total ? (int) floor( $done * 100 / $total ) : 0;
			echo '<noscript><meta http-equiv="refresh" content="10"></noscript>';
			/* translators: 1: links done so far, 2: links in the run */
			echo '<div class="stack" id="rsc-run" data-status="' . esc_attr( $run['status'] ) . '" data-one="' . esc_attr( $undo ? _n( '%1$s of %2$s link undone', '%1$s of %2$s links undone', 1, 'remove-special-characters-from-permalinks' ) : _n( '%1$s of %2$s link fixed', '%1$s of %2$s links fixed', 1, 'remove-special-characters-from-permalinks' ) ) . '" data-many="' . esc_attr( $undo ? _n( '%1$s of %2$s link undone', '%1$s of %2$s links undone', 2, 'remove-special-characters-from-permalinks' ) : _n( '%1$s of %2$s link fixed', '%1$s of %2$s links fixed', 2, 'remove-special-characters-from-permalinks' ) ) . '">';
			echo '<section class="card" aria-labelledby="rsc-run-h"><div class="card-body"><div class="progress-line"><h2 class="card-title" id="rsc-run-h">';
			echo esc_html(
				$undo
					/* translators: 1: links done, 2: all links */
					? sprintf( _n( '%1$s of %2$s link undone', '%1$s of %2$s links undone', $total, 'remove-special-characters-from-permalinks' ), number_format_i18n( $done ), number_format_i18n( $total ) )
					/* translators: 1: links done, 2: all links */
					: sprintf( _n( '%1$s of %2$s link fixed', '%1$s of %2$s links fixed', $total, 'remove-special-characters-from-permalinks' ), number_format_i18n( $done ), number_format_i18n( $total ) )
			);
			/* translators: %s: date and time */
			echo '</h2><span class="small muted">' . esc_html( sprintf( __( 'Started %s', 'remove-special-characters-from-permalinks' ), self::when( (int) $run['started'] ) ) ) . '</span></div>';
			echo '<div class="progress" role="progressbar" aria-valuemin="0" aria-valuemax="' . esc_attr( $total ) . '" aria-valuenow="' . esc_attr( $done ) . '" aria-label="' . esc_attr__( 'Links done', 'remove-special-characters-from-permalinks' ) . '"><i style="width:' . esc_attr( $pct ) . '%"></i></div>';
			echo '<p class="small muted mt">' . esc_html( $undo ? __( 'Each old link comes back as soon as its item is done.', 'remove-special-characters-from-permalinks' ) : __( 'Each old link starts redirecting as soon as its new link is saved.', 'remove-special-characters-from-permalinks' ) ) . '</p></div>';
			echo '<form class="card-foot" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="rsc-stop-form">' . self::form_fields( 'trscfp_fix_stop' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in form_fields().
			echo '<span class="small muted">' . esc_html( $undo ? __( 'Links already put back stay as they are if you stop.', 'remove-special-characters-from-permalinks' ) : __( 'Links already fixed stay fixed if you stop.', 'remove-special-characters-from-permalinks' ) ) . '</span>';
			echo '<button type="submit" class="btn btn-secondary btn-sm" id="rsc-stop"' . ( ! empty( $run['stop'] ) ? ' disabled' : '' ) . '>' . esc_html( ! empty( $run['stop'] ) ? __( 'Stopping after this batch', 'remove-special-characters-from-permalinks' ) : __( 'Stop after this batch', 'remove-special-characters-from-permalinks' ) ) . '</button></form></section>';
			if ( ! $undo ) {
				echo '<section class="card" aria-labelledby="rsc-just-h"><div class="card-head"><h2 class="card-title" id="rsc-just-h">' . esc_html__( 'Just fixed', 'remove-special-characters-from-permalinks' ) . '</h2></div><div class="table-wrap"><table class="table t-mid"><thead><tr><th>' . esc_html__( 'Item', 'remove-special-characters-from-permalinks' ) . '</th><th>' . esc_html__( 'New link', 'remove-special-characters-from-permalinks' ) . '</th><th>' . esc_html__( 'Old link', 'remove-special-characters-from-permalinks' ) . '</th></tr></thead><tbody id="rsc-just">';
				echo $this->just_rows( $run ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in just_rows().
				echo '</tbody></table></div></section>';
			}
			echo '</div>';
		}

		/**
		 * @param array $run Run.
		 * @return string The last fixed rows.
		 */
		private function just_rows( $run ) {
			$html = '';
			foreach ( array_slice( array_reverse( $run['results'] ), 0, 10 ) as $result ) {
				$html .= '<tr><td><div class="t-title">' . esc_html( $result['title'] ) . '</div><div class="t-meta">' . esc_html( $this->type_label( $result['kind'], $result['sub'] ) ) . '</div></td>';
				$html .= '<td>' . ( 'fixed' === $result['r'] ? '<span class="url">' . esc_html( self::show_path( $result['new'] ) ) . '</span>' : '<span class="small muted">' . esc_html__( 'No change', 'remove-special-characters-from-permalinks' ) . '</span>' ) . '</td>';
				$html .= '<td>' . $this->result_chip( $result ) . '</td></tr>';
			}
			return $html;
		}

		/**
		 * @param array $result Run result.
		 * @return string Chip.
		 */
		private function result_chip( $result ) {
			switch ( $result['r'] ) {
				case 'fixed':
					return ! empty( $result['link'] ) ? self::chip( __( 'Old link redirects', 'remove-special-characters-from-permalinks' ), 'ok' ) : self::chip( __( 'Not public yet: no redirect needed', 'remove-special-characters-from-permalinks' ) );
				case 'undone':
					return self::chip( __( 'Undone: the old link is back', 'remove-special-characters-from-permalinks' ) );
				case 'empty':
					return self::chip( __( 'Left as it was: no readable link', 'remove-special-characters-from-permalinks' ) );
				case 'same':
					return self::chip( __( 'Left as it was: no change', 'remove-special-characters-from-permalinks' ) );
				default:
					return self::chip( __( 'Left as it was: the item is gone', 'remove-special-characters-from-permalinks' ), 'warn' );
			}
		}

		/**
		 * @param array $run Run.
		 */
		private function fix_done( $run ) {
			$fixed     = (int) $run['fixed'];
			$skipped   = (int) $run['skipped'];
			$redirects = 0;
			foreach ( $run['results'] as $result ) {
				if ( 'fixed' === $result['r'] && ! empty( $result['link'] ) ) {
					++$redirects;
				}
			}
			$undone = 'undone' === $run['status'];
			$to     = get_option( 'trscfp_general' );
			$to     = is_array( $to ) && ! empty( $to['email'] ) ? $to['email'] : get_option( 'admin_email' );
			if ( $undone ) {
				/* translators: %s: number of links */
				$title = sprintf( _n( '%s link put back', '%s links put back', (int) $run['undone'], 'remove-special-characters-from-permalinks' ), number_format_i18n( (int) $run['undone'] ) );
				$lead  = __( 'The old links are back and their redirects from this run are removed.', 'remove-special-characters-from-permalinks' );
			} else {
				/* translators: %s: number of links */
				$title = sprintf( _n( '%s link fixed', '%s links fixed', $fixed, 'remove-special-characters-from-permalinks' ), number_format_i18n( $fixed ) );
				/* translators: %s: email address */
				$lead = 'stopped' === $run['status'] ? __( 'The run was stopped. Links fixed before it stopped stay fixed, and their old links redirect.', 'remove-special-characters-from-permalinks' ) : ( $fixed ? sprintf( __( 'Old links redirect to the new ones. A summary was emailed to %s.', 'remove-special-characters-from-permalinks' ), $to ) : __( 'No link needed a change.', 'remove-special-characters-from-permalinks' ) );
			}
			$actions  = '<a class="btn btn-secondary" href="' . esc_url( self::url( 'changes' ) ) . '">' . esc_html__( 'See recent changes', 'remove-special-characters-from-permalinks' ) . '</a>';
			$actions .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . self::form_fields( 'trscfp_fix_clear' ) . '<button type="submit" class="btn btn-text">' . esc_html__( 'New preview', 'remove-special-characters-from-permalinks' ) . '</button></form>';
			echo '<!--email_off-->';
			self::page_head( __( 'Fix existing links', 'remove-special-characters-from-permalinks' ), $title, $lead, $actions );
			echo '<!--/email_off-->';
			echo '<div class="stack"><div class="stat-tiles four">';
			echo '<div class="tile"><div class="eyebrow">' . esc_html__( 'Links fixed', 'remove-special-characters-from-permalinks' ) . '</div><b>' . esc_html( number_format_i18n( $fixed ) ) . '</b></div>';
			echo '<div class="tile"><div class="eyebrow">' . esc_html__( 'Left as it was', 'remove-special-characters-from-permalinks' ) . '</div><b>' . esc_html( number_format_i18n( $skipped ) ) . '</b></div>';
			echo '<div class="tile"><div class="eyebrow">' . esc_html__( 'Written with AI', 'remove-special-characters-from-permalinks' ) . '</div><b>' . esc_html( number_format_i18n( (int) $run['ai'] ) ) . '</b>';
			if ( $run['credits'] ) {
				/* translators: %s: number of credits */
				echo '<span class="small muted">' . esc_html( sprintf( _n( '%s credit used', '%s credits used', (int) $run['credits'], 'remove-special-characters-from-permalinks' ), number_format_i18n( (int) $run['credits'] ) ) ) . '</span>';
			}
			echo '</div><div class="tile"><div class="eyebrow">' . esc_html( $undone ? __( 'Put back', 'remove-special-characters-from-permalinks' ) : __( 'Old links redirecting', 'remove-special-characters-from-permalinks' ) ) . '</div><b>' . esc_html( number_format_i18n( $undone ? (int) $run['undone'] : $redirects ) ) . '</b></div></div>';

			echo '<section class="card" aria-labelledby="rsc-res-h"><div class="card-head"><h2 class="card-title" id="rsc-res-h">' . esc_html__( 'Results', 'remove-special-characters-from-permalinks' ) . '</h2>';
			if ( $run['finished'] ) {
				/* translators: 1: start, 2: end time */
				echo '<span class="small muted">' . esc_html( sprintf( __( '%1$s to %2$s', 'remove-special-characters-from-permalinks' ), self::when( (int) $run['started'] ), wp_date( get_option( 'time_format' ), (int) $run['finished'] ) ) ) . '</span>';
			}
			echo '</div><div class="table-wrap"><table class="table t-changes"><thead><tr><th>' . esc_html__( 'Item', 'remove-special-characters-from-permalinks' ) . '</th><th>' . esc_html__( 'Old link', 'remove-special-characters-from-permalinks' ) . '</th><th>' . esc_html__( 'New link', 'remove-special-characters-from-permalinks' ) . '</th><th>' . esc_html__( 'Result', 'remove-special-characters-from-permalinks' ) . '</th></tr></thead><tbody>';
			$count = count( $run['results'] );
			foreach ( $run['results'] as $n => $result ) {
				$skip = ! in_array( $result['r'], array( 'fixed', 'undone' ), true );
				echo '<tr' . ( $skip ? ' class="is-skip' : ' class="' ) . ( $n >= self::SHOW ? ' rsc-extra" hidden' : '"' ) . '><td><div class="t-title">' . esc_html( $result['title'] ) . '</div><div class="t-meta">' . esc_html( $this->type_label( $result['kind'], $result['sub'] ) ) . '</div></td>';
				echo '<td><span class="url old">' . esc_html( self::show_path( $result['old'] ) ) . '</span></td><td>';
				if ( 'fixed' === $result['r'] || 'undone' === $result['r'] ) {
					echo '<span class="slug-edit"><span class="url">' . esc_html( self::show_path( $result['new'] ) ) . '</span>' . ( $result['ai'] ? '<span class="ai-tag">' . esc_html__( 'AI', 'remove-special-characters-from-permalinks' ) . '</span>' : '' ) . '</span>';
				} else {
					echo '<span class="small muted">' . esc_html__( 'No change', 'remove-special-characters-from-permalinks' ) . '</span>';
				}
				echo '</td><td>' . $this->result_chip( $result ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in result_chip().
				if ( ! empty( $result['undo_error'] ) ) {
					echo '<div class="hint">' . esc_html( $result['undo_error'] ) . '</div>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table></div>';
			if ( $count > self::SHOW ) {
				/* translators: 1: rows shown, 2: all rows */
				echo '<div class="card-foot" id="rsc-more-foot"><span class="small muted">' . esc_html( sprintf( _n( 'Showing %1$s of %2$s.', 'Showing %1$s of %2$s.', $count, 'remove-special-characters-from-permalinks' ), number_format_i18n( self::SHOW ), number_format_i18n( $count ) ) ) . '</span><button type="button" class="btn btn-text btn-sm" id="rsc-more">' . esc_html__( 'Show all', 'remove-special-characters-from-permalinks' ) . '</button></div>';
				echo '<noscript><style>#rsc .rsc-extra{display:table-row!important}#rsc-more-foot{display:none}</style></noscript>';
			}
			echo '</section>';
			if ( ! $undone && $fixed ) {
				echo '<section class="card"><form class="row" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="rsc-undo-run">' . self::form_fields( 'trscfp_undo_run' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in form_fields().
				/* translators: %s: number of links */
				echo '<div><p class="row-title">' . esc_html__( 'Undo this run', 'remove-special-characters-from-permalinks' ) . '</p><p class="row-meta">' . esc_html( sprintf( _n( 'Puts back the %s old link and removes the redirect this run added.', 'Puts back the %s old links and removes the redirects this run added.', $fixed, 'remove-special-characters-from-permalinks' ), number_format_i18n( $fixed ) ) ) . '</p></div>';
				echo '<div class="row-actions"><button type="submit" class="btn btn-secondary btn-sm">' . esc_html__( 'Undo this run', 'remove-special-characters-from-permalinks' ) . '</button></div></form></section>';
			}
			echo '</div>';
		}

		/**
		 * @param string $kind 'post' or 'term'.
		 * @param string $sub  Post type or taxonomy.
		 * @return string Singular label.
		 */
		private function type_label( $kind, $sub ) {
			if ( 'term' === $kind ) {
				$tax = get_taxonomy( $sub );
				return $tax ? $tax->labels->singular_name : $sub;
			}
			$type = get_post_type_object( $sub );
			return $type ? $type->labels->singular_name : $sub;
		}

		/**
		 * @return array Items from the preview form: JSON payload (sent by the script) or the plain fields.
		 */
		private function posted_items() {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked by the callers.
			$items = array();
			if ( ! empty( $_POST['payload'] ) ) {
				$payload = json_decode( wp_unslash( (string) $_POST['payload'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, each field sanitized in Fix::start().
				return is_array( $payload ) ? $payload : array();
			}
			$picks = isset( $_POST['pick'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['pick'] ) ) : array();
			$slugs = isset( $_POST['slug'] ) ? (array) wp_unslash( $_POST['slug'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized as titles in Fix::fix_item().
			// phpcs:enable
			$types = array();
			foreach ( Fix::instance()->scan( true ) as $row ) {
				$types[ $row['kind'] . ':' . $row['id'] ] = $row['sub'];
			}
			foreach ( $picks as $key ) {
				if ( ! isset( $types[ $key ] ) ) {
					continue;
				}
				list( $kind, $id ) = explode( ':', $key );
				$items[]           = array(
					'kind' => $kind,
					'id'   => (int) $id,
					'sub'  => $types[ $key ],
					'slug' => isset( $slugs[ $key ] ) ? (string) $slugs[ $key ] : '',
					'ai'   => 0,
				);
			}
			return $items;
		}

		/**
		 * @param string $nonce_field Field name.
		 */
		private function check( $ajax = false ) {
			if ( $ajax ) {
				check_ajax_referer( self::NONCE, 'nonce' );
			} else {
				check_admin_referer( self::NONCE );
			}
			if ( ! current_user_can( self::CAP ) ) {
				if ( $ajax ) {
					wp_send_json_error( array( 'text' => __( 'Sorry, you are not allowed to do this.', 'remove-special-characters-from-permalinks' ) ), 403 );
				}
				wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'remove-special-characters-from-permalinks' ), 403 );
			}
		}

		/**
		 * @param string $view View.
		 * @param array  $args Query args.
		 */
		private function back( $view, $args = array() ) {
			wp_safe_redirect( self::url( $view, $args ) );
			exit;
		}

		public function post_fix_start() {
			$this->check();
			$credits = isset( $_POST['credits'] ) ? absint( $_POST['credits'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in check().
			$run     = Fix::instance()->start( $this->posted_items(), $credits );
			if ( is_wp_error( $run ) ) {
				$this->back( 'fix', array( 'error' => rawurlencode( $run->get_error_message() ) ) );
			}
			Fix::instance()->step();
			$this->back( 'fix' );
		}

		public function ajax_fix_start() {
			$this->check( true );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check() verified the nonce.
			$credits = isset( $_POST['credits'] ) ? absint( $_POST['credits'] ) : 0;
			$run     = Fix::instance()->start( $this->posted_items(), $credits );
			if ( is_wp_error( $run ) ) {
				wp_send_json_error( array( 'text' => $run->get_error_message() ) );
			}
			wp_send_json_success( array( 'url' => self::url( 'fix' ) ) );
		}

		/**
		 * @param array $run Run.
		 * @return array What the running view patches.
		 */
		private function run_state( $run ) {
			$undo     = $run && 'undo' === $run['mode'];
			$progress = $run ? self::progress( $run ) : array( 0, 0 );
			return array(
				'status' => $run ? $run['status'] : 'none',
				'done'   => $run ? $progress[0] : 0,
				'total'  => $run ? $progress[1] : 0,
				'stop'   => $run && ! empty( $run['stop'] ),
				'rows'   => $run && ! $undo ? $this->just_rows( $run ) : '',
			);
		}

		public function ajax_fix_step() {
			$this->check( true );
			wp_send_json_success( $this->run_state( Fix::instance()->step() ) );
		}

		public function post_fix_stop() {
			$this->check();
			Fix::instance()->stop();
			$this->back( 'fix' );
		}

		public function ajax_fix_stop() {
			$this->check( true );
			wp_send_json_success( $this->run_state( Fix::instance()->stop() ) );
		}

		public function post_fix_clear() {
			$this->check();
			Fix::instance()->clear();
			$this->back( 'fix' );
		}

		public function post_undo_run() {
			$this->check();
			$run = Fix::instance()->start_undo();
			if ( is_wp_error( $run ) ) {
				$this->back( 'fix', array( 'error' => rawurlencode( $run->get_error_message() ) ) );
			}
			Fix::instance()->step();
			$this->back( 'fix' );
		}

		public function ajax_undo_run() {
			$this->check( true );
			$run = Fix::instance()->start_undo();
			if ( is_wp_error( $run ) ) {
				wp_send_json_error( array( 'text' => $run->get_error_message() ) );
			}
			wp_send_json_success( array( 'url' => self::url( 'fix' ) ) );
		}

		public function post_undo_link() {
			$this->check();
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check() verified the nonce.
			$id   = isset( $_POST['link'] ) ? absint( $_POST['link'] ) : 0;
			$undo = Fix::instance()->undo_link( $id );
			$args = is_wp_error( $undo ) ? array( 'error' => rawurlencode( $undo->get_error_message() ) ) : array( 'undone' => 1 );
			$this->back( 'changes', $args );
		}

		public function ajax_undo_link() {
			$this->check( true );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check() verified the nonce.
			$id   = isset( $_POST['link'] ) ? absint( $_POST['link'] ) : 0;
			$undo = Fix::instance()->undo_link( $id );
			if ( is_wp_error( $undo ) ) {
				wp_send_json_error( array( 'text' => $undo->get_error_message() ) );
			}
			wp_send_json_success( array( 'chip' => self::chip( __( 'Undone: the old link is back', 'remove-special-characters-from-permalinks' ) ) ) );
		}

		/*
		 * Recent changes.
		 */

		/**
		 * @param string $tab   all, saves, runs, undone.
		 * @param string $q     Search.
		 * @param int    $limit Rows.
		 * @return array rows, total.
		 */
		public function changes_query( $tab, $q, $limit ) {
			global $wpdb;
			if ( Links::DB_VERSION !== get_option( 'trscfp_db_version' ) ) {
				return array(
					'rows'  => array(),
					'total' => 0,
				);
			}
			$table = Links::table();
			$where = array( '1=1' );
			$args  = array();
			if ( 'saves' === $tab ) {
				$where[] = "l.source = 'save'";
			} elseif ( 'runs' === $tab ) {
				$where[] = "l.source IN ('fix','bulk','cli')";
			} elseif ( 'undone' === $tab ) {
				$where[] = "l.status = 'undone'";
			}
			if ( '' !== $q ) {
				$like    = '%' . $wpdb->esc_like( Links::normalize( $q ) ) . '%';
				$title   = '%' . $wpdb->esc_like( $q ) . '%';
				$where[] = '(l.old_path LIKE %s OR l.new_path LIKE %s OR p.post_title LIKE %s OR t.name LIKE %s)';
				array_push( $args, $like, $like, $title, $title );
			}
			$from = "FROM {$table} l LEFT JOIN {$wpdb->posts} p ON (l.object_type = 'post' AND p.ID = l.object_id) LEFT JOIN {$wpdb->terms} t ON (l.object_type = 'term' AND t.term_id = l.object_id) WHERE " . implode( ' AND ', $where );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table; the conditions are fixed strings and placeholders.
			$total = (int) $wpdb->get_var( $args ? $wpdb->prepare( "SELECT COUNT(*) {$from}", $args ) : "SELECT COUNT(*) {$from}" );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT l.*, p.post_title, t.name AS term_name {$from} ORDER BY l.id DESC LIMIT %d", array_merge( $args, array( (int) $limit ) ) ) );
			// phpcs:enable
			return array(
				'rows'  => $rows,
				'total' => $total,
			);
		}

		/**
		 * @param object $row Change row.
		 * @return string Item title.
		 */
		private function row_title( $row ) {
			$title = 'term' === $row->object_type ? (string) $row->term_name : (string) $row->post_title;
			return '' !== $title ? $title : __( '(deleted item)', 'remove-special-characters-from-permalinks' );
		}

		/**
		 * @param string $source Record source.
		 * @return string
		 */
		private function source_label( $source ) {
			$labels = array(
				'save' => __( 'editor save', 'remove-special-characters-from-permalinks' ),
				'fix'  => __( 'fix run', 'remove-special-characters-from-permalinks' ),
				'bulk' => __( 'bulk tool run', 'remove-special-characters-from-permalinks' ),
				'cli'  => __( 'command line', 'remove-special-characters-from-permalinks' ),
			);
			return isset( $labels[ $source ] ) ? $labels[ $source ] : (string) $source;
		}

		private function view_changes() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- View filters.
			$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'all';
			$q    = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
			$show = isset( $_GET['show'] ) ? max( self::SHOW, absint( $_GET['show'] ) ) : self::SHOW;
			// phpcs:enable
			$tabs = array(
				'all'    => __( 'All', 'remove-special-characters-from-permalinks' ),
				'saves'  => __( 'Editor saves', 'remove-special-characters-from-permalinks' ),
				'runs'   => __( 'Fix runs', 'remove-special-characters-from-permalinks' ),
				'undone' => __( 'Undone', 'remove-special-characters-from-permalinks' ),
			);
			$tab  = isset( $tabs[ $tab ] ) ? $tab : 'all';
			$data = $this->changes_query( $tab, $q, $show );
			$keep = Settings::on( 'keep_old_links' );
			self::page_head(
				__( 'Recent changes', 'remove-special-characters-from-permalinks' ),
				__( 'Recent changes', 'remove-special-characters-from-permalinks' ),
				__( 'Every link this plugin changed: when, how, and whether the old link still works.', 'remove-special-characters-from-permalinks' )
			);
			echo '<div class="stack"><section class="card" aria-label="' . esc_attr__( 'Changed links', 'remove-special-characters-from-permalinks' ) . '" id="rsc-changes">';
			echo '<nav class="tabs" aria-label="' . esc_attr__( 'Show', 'remove-special-characters-from-permalinks' ) . '">';
			foreach ( $tabs as $key => $label ) {
				echo '<a href="' . esc_url( self::url( 'changes', 'all' === $key ? array() : array( 'tab' => $key ) ) ) . '"' . ( $key === $tab ? ' class="on" aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
			}
			echo '</nav><form class="card-body rsc-search" method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="hidden" name="view" value="changes">';
			if ( 'all' !== $tab ) {
				echo '<input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
			}
			echo '<label class="sr-only" for="rsc-chg-q">' . esc_html__( 'Search changes', 'remove-special-characters-from-permalinks' ) . '</label><input id="rsc-chg-q" class="input" type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Search titles or links', 'remove-special-characters-from-permalinks' ) . '"></form>';
			if ( ! $data['rows'] ) {
				if ( '' !== $q || 'all' !== $tab ) {
					echo '<div class="empty"><p class="row-title">' . esc_html__( 'No changes match', 'remove-special-characters-from-permalinks' ) . '</p><p>' . esc_html__( 'Try another word or another tab.', 'remove-special-characters-from-permalinks' ) . '</p></div>';
				} else {
					echo '<div class="empty"><p class="row-title">' . esc_html__( 'No links changed yet', 'remove-special-characters-from-permalinks' ) . '</p><p>' . esc_html__( 'New posts, pages and products get clean links when you save them. To clean links you already have, open Fix existing links.', 'remove-special-characters-from-permalinks' ) . '</p><a class="btn btn-secondary" href="' . esc_url( self::url( 'fix' ) ) . '">' . esc_html__( 'Fix existing links', 'remove-special-characters-from-permalinks' ) . '</a></div>';
				}
				echo '</section></div>';
				return;
			}
			echo '<div class="table-wrap"><table class="table t-changes"><thead><tr><th>' . esc_html__( 'When', 'remove-special-characters-from-permalinks' ) . '</th><th>' . esc_html__( 'Item', 'remove-special-characters-from-permalinks' ) . '</th><th>' . esc_html__( 'Old link', 'remove-special-characters-from-permalinks' ) . '</th><th>' . esc_html__( 'New link', 'remove-special-characters-from-permalinks' ) . '</th><th>' . esc_html__( 'Old link status', 'remove-special-characters-from-permalinks' ) . '</th><th><span class="sr-only">' . esc_html__( 'Actions', 'remove-special-characters-from-permalinks' ) . '</span></th></tr></thead><tbody>';
			foreach ( $data['rows'] as $row ) {
				$user = $row->user_id ? get_userdata( (int) $row->user_id ) : false;
				$how  = ucfirst( $this->source_label( $row->source ) ) . ( $user ? ', ' . $user->display_name : '' );
				echo '<tr><td class="nowrap">' . esc_html( self::when( strtotime( $row->created_gmt . ' UTC' ) ) ) . '<div class="t-meta">' . esc_html( $how ) . '</div></td>';
				echo '<td><div class="t-title">' . esc_html( $this->row_title( $row ) ) . '</div><div class="t-meta">' . esc_html( $this->type_label( $row->object_type, $row->object_subtype ) ) . '</div></td>';
				echo '<td><span class="url old">' . esc_html( self::show_path( $row->old_path ) ) . '</span></td><td><span class="url">' . esc_html( self::show_path( $row->new_path ) ) . '</span></td><td class="rsc-status">';
				if ( 'active' === $row->status ) {
					echo $keep ? self::chip( __( 'Old link redirects', 'remove-special-characters-from-permalinks' ), 'ok' ) : self::chip( __( 'Not forwarded: turned off in Settings', 'remove-special-characters-from-permalinks' ), 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in chip().
					if ( (int) $row->hits ) {
						/* translators: %s: number of visits */
						echo '<div class="t-meta">' . esc_html( sprintf( _n( '%s visit forwarded', '%s visits forwarded', (int) $row->hits, 'remove-special-characters-from-permalinks' ), number_format_i18n( (int) $row->hits ) ) ) . '</div>';
					}
				} elseif ( 'removed' === $row->status ) {
					echo self::chip( __( 'Redirect deleted', 'remove-special-characters-from-permalinks' ), 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in chip().
				} else {
					echo self::chip( __( 'Undone: the old link is back', 'remove-special-characters-from-permalinks' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in chip().
				}
				echo '</td><td class="num">';
				if ( 'active' === $row->status ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="rsc-undo">' . self::form_fields( 'trscfp_undo_link' ) . '<input type="hidden" name="link" value="' . esc_attr( $row->id ) . '"><button type="submit" class="btn btn-text btn-sm">' . esc_html__( 'Undo', 'remove-special-characters-from-permalinks' ) . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in form_fields().
				}
				echo '</td></tr>';
			}
			echo '</tbody></table></div>';
			/* translators: 1: rows shown, 2: all rows */
			echo '<div class="card-foot"><span class="small muted">' . esc_html( sprintf( _n( 'Showing %1$s of %2$s change', 'Showing %1$s of %2$s changes', $data['total'], 'remove-special-characters-from-permalinks' ), number_format_i18n( count( $data['rows'] ) ), number_format_i18n( $data['total'] ) ) ) . '</span>';
			if ( $data['total'] > count( $data['rows'] ) ) {
				$args = array( 'show' => $show + self::SHOW );
				if ( 'all' !== $tab ) {
					$args['tab'] = $tab;
				}
				if ( '' !== $q ) {
					$args['q'] = $q;
				}
				echo '<a class="btn btn-text btn-sm" href="' . esc_url( self::url( 'changes', $args ) ) . '">' . esc_html__( 'Show more', 'remove-special-characters-from-permalinks' ) . '</a>';
			}
			echo '</div></section></div>';
		}

		/*
		 * Settings.
		 */

		/**
		 * @param string $id    Id of the title.
		 * @param string $title Title.
		 * @param string $help  Help line.
		 * @param string $ctl   Control HTML.
		 * @param string $class More classes.
		 */
		private function setting( $id, $title, $help, $ctl, $class = '' ) {
			echo '<div class="setting ' . esc_attr( $class ) . '"><div><p class="row-title" id="' . esc_attr( $id ) . '">' . esc_html( $title ) . '</p>' . ( '' !== $help ? '<p class="row-meta">' . esc_html( $help ) . '</p>' : '' ) . '</div><div class="ctl">' . $ctl . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Control built from escaped parts.
		}

		/**
		 * A Pro setting shown in free as a locked preview: a disabled control with no name, so nothing is posted or
		 * saved. The badge is on the card when all of it is Pro, else next to the title. Prints nothing while Pro runs;
		 * Pro shows its own working fields.
		 *
		 * @since   2.0.1
		 * @version 2.0.2
		 *
		 * @param string $id    Id of the title.
		 * @param string $title Title.
		 * @param string $help  Help line.
		 * @param string $ctl   Disabled control HTML, built without a name attribute.
		 * @param string $class More classes.
		 * @param bool   $badge Show the Pro badge next to the title: for a Pro row in a free card.
		 */
		private function pro_setting( $id, $title, $help, $ctl, $class = '', $badge = false ) {
			if ( self::is_pro() ) {
				return;
			}
			echo '<div class="setting pro-preview ' . esc_attr( $class ) . '"><div><p class="row-title"><span id="' . esc_attr( $id ) . '">' . esc_html( $title ) . '</span>' . ( $badge ? ' ' . self::pro_badge() : '' ) . '</p>' . ( '' !== $help ? '<p class="row-meta">' . esc_html( $help ) . '</p>' : '' ) . '</div><div class="ctl">' . $ctl . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Control built from escaped parts.
		}

		/**
		 * @since 2.0.2
		 * @return string Linked Pro badge.
		 */
		private static function pro_badge() {
			return '<a class="pro-badge" href="https://wpfactory.com/item/remove-special-characters-from-permalinks-wordpress-plugin/" target="_blank" rel="noopener">' . esc_html_x( 'Pro', 'badge on a Pro option', 'remove-special-characters-from-permalinks' ) . '</a>';
		}

		/**
		 * Opens a settings card that is all Pro: a linked Pro badge next to the title and an Unlock with Pro button.
		 *
		 * @since 2.0.2
		 *
		 * @param string $id    Id of the title.
		 * @param string $title Section title.
		 */
		private static function pro_section_open( $id, $title ) {
			$url = 'https://wpfactory.com/item/remove-special-characters-from-permalinks-wordpress-plugin/';
			echo '<section class="card is-pro" aria-labelledby="' . esc_attr( $id ) . '"><div class="section-label"><span id="' . esc_attr( $id ) . '">' . esc_html( $title ) . '</span> ' . self::pro_badge(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in pro_badge().
			echo '<a class="btn btn-primary btn-sm pro-button" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Unlock with Pro', 'remove-special-characters-from-permalinks' ) . '</a></div>';
		}

		/**
		 * The Pro settings as locked previews, after the free sections. Nothing here has a name or a save key.
		 *
		 * @since   2.0.1
		 * @version 2.0.1
		 */
		private function pro_previews() {
			if ( self::is_pro() ) {
				return;
			}
			$off = ' disabled aria-disabled="true"';

			// Link rules.
			self::pro_section_open( 'rsc-set-pro-rules', __( 'Link rules', 'remove-special-characters-from-permalinks' ) );
			$this->pro_setting( 'rsc-pro-words', __( 'Most words in a link', 'remove-special-characters-from-permalinks' ), __( 'Words after the limit are left out; numbers and model names are kept first.', 'remove-special-characters-from-permalinks' ), '<input type="number" class="input input-num" value="0" aria-labelledby="rsc-pro-words"' . $off . '>' );
			$this->pro_setting( 'rsc-pro-chars', __( 'Most characters', 'remove-special-characters-from-permalinks' ), __( 'Links longer than this are cut at a whole word.', 'remove-special-characters-from-permalinks' ), '<input type="number" class="input input-num" value="0" aria-labelledby="rsc-pro-chars"' . $off . '>' );
			$this->pro_setting( 'rsc-pro-stop', __( 'Leave these words out', 'remove-special-characters-from-permalinks' ), __( 'Comma separated, for example a, the, and, of.', 'remove-special-characters-from-permalinks' ), '<textarea rows="2" aria-labelledby="rsc-pro-stop" placeholder="' . esc_attr__( 'a, an, the, and, of, for, with, in, on', 'remove-special-characters-from-permalinks' ) . '"' . $off . '></textarea>', 'full' );
			$this->pro_setting( 'rsc-pro-rep', __( 'Replacements', 'remove-special-characters-from-permalinks' ), __( 'Write a word your own way, like Häagen-Dazs as haagen-dazs.', 'remove-special-characters-from-permalinks' ), '<button type="button" class="btn btn-secondary btn-sm"' . $off . '>' . esc_html__( 'Add replacement', 'remove-special-characters-from-permalinks' ) . '</button>' );
			$this->pro_setting( 'rsc-pro-alone', __( 'Items left alone', 'remove-special-characters-from-permalinks' ), __( 'Posts, pages or terms whose links never change.', 'remove-special-characters-from-permalinks' ), '<input type="text" class="input" aria-labelledby="rsc-pro-alone" placeholder="' . esc_attr( self::site_prefix() . 'contact/' ) . '"' . $off . '>' );
			$this->pro_setting( 'rsc-pro-type', __( 'Rules per content type', 'remove-special-characters-from-permalinks' ), __( 'A different word limit and word list for posts, pages, products and terms.', 'remove-special-characters-from-permalinks' ), '<button type="button" class="btn btn-secondary btn-sm"' . $off . '>' . esc_html__( 'Set per type', 'remove-special-characters-from-permalinks' ) . '</button>' );
			echo '</section>';

			// Health scan.
			self::pro_section_open( 'rsc-set-pro-scan', __( 'Health scan', 'remove-special-characters-from-permalinks' ) );
			$seg = '<div class="seg" role="radiogroup" aria-labelledby="rsc-pro-scan" aria-disabled="true">';
			foreach ( array( __( 'Off', 'remove-special-characters-from-permalinks' ), __( 'Weekly', 'remove-special-characters-from-permalinks' ), __( 'Monthly', 'remove-special-characters-from-permalinks' ) ) as $i => $label ) {
				$seg .= '<label' . ( 0 === $i ? ' class="on"' : '' ) . '><input type="radio"' . checked( 0, $i, false ) . $off . '>' . esc_html( $label ) . '</label>';
			}
			$seg .= '</div>';
			$this->pro_setting( 'rsc-pro-scan', __( 'Scan all links', 'remove-special-characters-from-permalinks' ), __( 'Checks every link on a schedule: links that still need cleaning, links that need AI and broken old links. It never changes a link.', 'remove-special-characters-from-permalinks' ), $seg, 'wide' );
			$this->pro_setting( 'rsc-pro-scan-mail', __( 'Email the report to', 'remove-special-characters-from-permalinks' ), __( 'Only when something needs attention.', 'remove-special-characters-from-permalinks' ), '<input type="email" class="input" aria-labelledby="rsc-pro-scan-mail" placeholder="' . esc_attr( get_option( 'admin_email' ) ) . '"' . $off . '>' );
			echo '</section>';

			// Emails.
			self::pro_section_open( 'rsc-set-pro-mail', __( 'Emails', 'remove-special-characters-from-permalinks' ) );
			$this->pro_setting( 'rsc-pro-mail', __( 'Send fix run summaries to', 'remove-special-characters-from-permalinks' ), __( 'Pick another address than the site admin email.', 'remove-special-characters-from-permalinks' ), '<input type="email" class="input" aria-labelledby="rsc-pro-mail" placeholder="' . esc_attr( get_option( 'admin_email' ) ) . '"' . $off . '>' );
			echo '</section>';
		}

		/**
		 * Segmented control made of real radio buttons.
		 *
		 * @param string $name     Field name.
		 * @param array  $options  value => label.
		 * @param string $current  Current value.
		 * @param string $label_id Id of the title.
		 * @return string
		 */
		private static function seg( $name, $options, $current, $label_id ) {
			$html = '<div class="seg" role="radiogroup" aria-labelledby="' . esc_attr( $label_id ) . '">';
			foreach ( $options as $value => $label ) {
				$html .= '<label' . ( $value === $current ? ' class="on"' : '' ) . '><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $value, $current, false ) . '>' . esc_html( $label ) . '</label>';
			}
			return $html . '</div>';
		}

		private function view_settings() {
			$core = Core::instance();
			self::page_head(
				__( 'Settings', 'remove-special-characters-from-permalinks' ),
				__( 'Settings', 'remove-special-characters-from-permalinks' ),
				__( 'How links are written, what gets clean links, and who can use the tools.', 'remove-special-characters-from-permalinks' )
			);
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="rsc-settings">' . self::form_fields( 'trscfp_save_settings' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in form_fields().
			echo '<div class="stack">';
			$this->letters_offer();

			// Letters.
			echo '<section class="card" aria-labelledby="rsc-set-letters"><div class="section-label" id="rsc-set-letters">' . esc_html__( 'Letters', 'remove-special-characters-from-permalinks' ) . '</div>';
			$this->setting( 'rsc-tr-h', __( 'Write other letters in Latin letters', 'remove-special-characters-from-permalinks' ), __( 'Весна becomes vesna, Καλοκαίρι becomes kalokairi. Letters are never dropped: a letter with no table stays as it is. Emoji and symbols are always removed.', 'remove-special-characters-from-permalinks' ), self::toggle( 'transliterate', $core->transliterate_on(), 'rsc-tr-h' ), 'is-switch' );
			$tables  = Settings::tables();
			$site    = Settings::site_table();
			$current = Settings::get( 'table' );
			/* translators: %s: language */
			$select = '<select id="rsc-tbl" name="table" class="select" aria-labelledby="rsc-tbl-h"><option value="">' . esc_html( $site ? sprintf( __( '%s (site language)', 'remove-special-characters-from-permalinks' ), $tables[ $site ] ) : __( 'General (site language)', 'remove-special-characters-from-permalinks' ) ) . '</option>';
			foreach ( $tables as $code => $label ) {
				$select .= '<option value="' . esc_attr( $code ) . '"' . selected( $current, $code, false ) . '>' . esc_html( $label ) . '</option>';
			}
			$select .= '</select>';
			$this->setting( 'rsc-tbl-h', __( 'Letter table', 'remove-special-characters-from-permalinks' ), __( 'It decides how shared letters are written: и is i in Russian and y in Ukrainian, ü is u or ue in German.', 'remove-special-characters-from-permalinks' ), $select );
			$this->setting( 'rsc-own-h', __( 'Your own letters', 'remove-special-characters-from-permalinks' ), __( 'Optional. One per line, letter = Latin letters, for example ж = zh. Not for accented letters such as ä: WordPress writes those itself.', 'remove-special-characters-from-permalinks' ), '<textarea id="rsc-own" name="own_letters" class="input-mono" rows="3" placeholder="ё = yo&#10;щ = sch" aria-labelledby="rsc-own-h">' . esc_textarea( Settings::get( 'own_letters' ) ) . '</textarea>' );
			echo '</section>';

			// What gets clean links.
			echo '<section class="card" aria-labelledby="rsc-set-what"><div class="section-label" id="rsc-set-what">' . esc_html__( 'What gets clean links', 'remove-special-characters-from-permalinks' ) . '</div>';
			$what = array(
				'clean_posts'      => array( __( 'Posts', 'remove-special-characters-from-permalinks' ), '' ),
				'clean_pages'      => array( __( 'Pages', 'remove-special-characters-from-permalinks' ), '' ),
				'clean_products'   => array( __( 'Products', 'remove-special-characters-from-permalinks' ), '' ),
				'clean_categories' => array( __( 'Categories', 'remove-special-characters-from-permalinks' ), __( 'Post and product categories', 'remove-special-characters-from-permalinks' ) ),
				'clean_tags'       => array( __( 'Tags', 'remove-special-characters-from-permalinks' ), __( 'Post and product tags', 'remove-special-characters-from-permalinks' ) ),
			);
			if ( ! class_exists( 'WooCommerce' ) ) {
				unset( $what['clean_products'] );
				$what['clean_categories'][1] = '';
				$what['clean_tags'][1]       = '';
			}
			foreach ( $what as $key => $labels ) {
				$this->setting( 'rsc-' . $key, $labels[0], $labels[1], self::toggle( $key, Settings::on( $key ), 'rsc-' . $key ), 'is-switch' );
			}
			echo '<div class="card-foot"><span class="small muted">' . esc_html__( 'Applies when you save. Links you already have change only when you run Fix existing links. Product attributes are left alone.', 'remove-special-characters-from-permalinks' ) . '</span></div></section>';

			// Old links.
			echo '<section class="card" aria-labelledby="rsc-set-old"><div class="section-label" id="rsc-set-old">' . esc_html__( 'Old links', 'remove-special-characters-from-permalinks' ) . '</div>';
			$this->setting( 'rsc-keep-h', __( 'Keep old links working', 'remove-special-characters-from-permalinks' ), __( 'When a link changes, visitors on the old one are sent to the new one. Pages, child pages, categories and tags included.', 'remove-special-characters-from-permalinks' ), self::toggle( 'keep_old_links', Settings::on( 'keep_old_links' ), 'rsc-keep-h' ), 'is-switch' );
			do_action( 'trscfp_admin_settings_old_links' );
			$this->pro_setting( 'rsc-pro-redir', __( 'Redirect manager', 'remove-special-characters-from-permalinks' ), __( 'Every redirect with its visit count, redirects added by hand, chain and loop checks, CSV import and export.', 'remove-special-characters-from-permalinks' ), '<button type="button" class="btn btn-secondary btn-sm" disabled aria-disabled="true">' . esc_html__( 'Open redirects', 'remove-special-characters-from-permalinks' ) . '</button>', '', true );
			echo '</section>';

			// Who can use the tools.
			echo '<section class="card" aria-labelledby="rsc-set-who"><div class="section-label" id="rsc-set-who">' . esc_html__( 'Who can use the tools', 'remove-special-characters-from-permalinks' ) . '</div>';
			$this->setting( 'rsc-tools-h', __( 'Fix existing links, Recent changes and Settings', 'remove-special-characters-from-permalinks' ), __( 'These change many links at once, so only admins see them.', 'remove-special-characters-from-permalinks' ), '<span class="small"><b>' . esc_html__( 'Admins only', 'remove-special-characters-from-permalinks' ) . '</b></span>' );
			echo '</section>';

			// AI links.
			if ( Ai::available() ) {
				echo '<section class="card" aria-labelledby="rsc-set-ai"><div class="section-label" id="rsc-set-ai">' . esc_html__( 'AI links', 'remove-special-characters-from-permalinks' ) . '</div>';
				if ( Ai::connected() ) {
					$this->setting( 'rsc-ai-h', __( 'WPFactory AI', 'remove-special-characters-from-permalinks' ), __( 'Connected. Nothing is sent until someone presses an AI button. Only the title, its type and the link language are sent.', 'remove-special-characters-from-permalinks' ), self::ai_pill( true ) . '<a class="btn btn-text btn-sm" href="' . esc_url( Ai::screen_url() ) . '">' . esc_html__( 'Usage', 'remove-special-characters-from-permalinks' ) . '</a>' );
				} else {
					$this->setting( 'rsc-ai-h', __( 'WPFactory AI', 'remove-special-characters-from-permalinks' ), __( 'Not connected. Connect to get 100 free credits a month. Nothing is sent until someone presses an AI button.', 'remove-special-characters-from-permalinks' ), '<a class="btn btn-secondary btn-sm" href="' . esc_url( Ai::screen_url() ) . '">' . esc_html__( 'Connect', 'remove-special-characters-from-permalinks' ) . '</a>' );
				}
				$this->setting(
					'rsc-ai-lang',
					__( 'Write AI links in', 'remove-special-characters-from-permalinks' ),
					__( '東京の天気 becomes tokyo-weather in English, or tokyo-no-tenki in the title\'s own language.', 'remove-special-characters-from-permalinks' ),
					self::seg(
						'ai_language',
						array(
							'en'  => __( 'English', 'remove-special-characters-from-permalinks' ),
							'own' => __( 'The title\'s own language in Latin letters', 'remove-special-characters-from-permalinks' ),
						),
						Settings::get( 'ai_language' ),
						'rsc-ai-lang'
					),
					'wide'
				);
				$this->setting(
					'rsc-ai-who',
					__( 'Who can use AI links', 'remove-special-characters-from-permalinks' ),
					__( 'Editors include shop managers.', 'remove-special-characters-from-permalinks' ),
					self::seg(
						'ai_who',
						array(
							'editors' => __( 'Admins and editors', 'remove-special-characters-from-permalinks' ),
							'admins'  => __( 'Admins only', 'remove-special-characters-from-permalinks' ),
						),
						Settings::get( 'ai_who' ),
						'rsc-ai-who'
					)
				);
				echo '</section>';
			}

			do_action( 'trscfp_admin_settings_sections' );
			$this->pro_previews();

			// More tools.
			echo '<section class="card" aria-labelledby="rsc-set-more"><div class="section-label" id="rsc-set-more">' . esc_html__( 'More tools', 'remove-special-characters-from-permalinks' ) . '</div>';
			$this->setting( 'rsc-cli-h', __( 'Command line', 'remove-special-characters-from-permalinks' ), __( 'The same preview, fix and undo with WP-CLI, for large sites.', 'remove-special-characters-from-permalinks' ), '<span class="code">wp clean-links preview</span><span class="code">wp clean-links fix</span><span class="code">wp clean-links undo</span>', 'full' );
			$this->setting( 'rsc-sm-h', __( 'Slugs Manager', 'remove-special-characters-from-permalinks' ), __( 'Our free plugin that deletes the old links WordPress keeps for posts and products.', 'remove-special-characters-from-permalinks' ), '<a class="btn btn-text btn-sm" href="' . esc_url( admin_url( 'plugin-install.php?s=remove-old-slugspermalinks&tab=search&type=term' ) ) . '">' . esc_html__( 'Get Slugs Manager', 'remove-special-characters-from-permalinks' ) . '</a>' );
			echo '<div class="card-body rsc-flush"><div class="banner banner-warn"><span>' . esc_html__( 'Deleting old links breaks them: visitors from shared links and search results get Page not found.', 'remove-special-characters-from-permalinks' ) . '</span></div></div></section>';

			// When the plugin is deleted.
			echo '<section class="card danger" aria-labelledby="rsc-set-del"><div class="section-label" id="rsc-set-del">' . esc_html__( 'When you delete the plugin', 'remove-special-characters-from-permalinks' ) . '</div>';
			$this->setting( 'rsc-del-h', __( 'Delete redirect records too', 'remove-special-characters-from-permalinks' ), __( 'Links always stay as they are. Off: old links keep their redirect records, ready if you install the plugin again.', 'remove-special-characters-from-permalinks' ), self::toggle( 'delete_data', Settings::on( 'delete_data' ), 'rsc-del-h' ), 'is-switch' );
			echo '</section></div>';
			echo '<div class="savebar"><span class="small muted" id="rsc-save-state" aria-live="polite">' . esc_html__( 'All changes saved', 'remove-special-characters-from-permalinks' ) . '</span><button type="submit" class="btn btn-primary">' . esc_html__( 'Save changes', 'remove-special-characters-from-permalinks' ) . '</button></div>';
			echo '</form>';
		}

		public function post_save_settings() {
			$this->check();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked in check().
			$on     = function ( $key ) {
				return isset( $_POST[ $key ] ) && 'on' === $_POST[ $key ] ? 'on' : 'off';
			};
			$table  = isset( $_POST['table'] ) ? sanitize_key( wp_unslash( $_POST['table'] ) ) : '';
			$values = array(
				'transliterate'  => $on( 'transliterate' ),
				'table'          => isset( Settings::tables()[ $table ] ) ? $table : '',
				'own_letters'    => isset( $_POST['own_letters'] ) ? sanitize_textarea_field( wp_unslash( $_POST['own_letters'] ) ) : '',
				'keep_old_links' => $on( 'keep_old_links' ),
				'delete_data'    => $on( 'delete_data' ),
			);
			foreach ( array_keys( Settings::groups() ) as $key ) {
				// Products have no switch without WooCommerce: keep what is stored.
				if ( 'clean_products' === $key && ! class_exists( 'WooCommerce' ) ) {
					continue;
				}
				$values[ $key ] = $on( $key );
			}
			if ( isset( $_POST['ai_language'] ) ) {
				$values['ai_language'] = 'own' === $_POST['ai_language'] ? 'own' : 'en';
			}
			if ( isset( $_POST['ai_who'] ) ) {
				$values['ai_who'] = 'admins' === $_POST['ai_who'] ? 'admins' : 'editors';
			}
			// phpcs:enable
			Settings::update( (array) apply_filters( 'trscfp_admin_save_settings', $values ) );
			Fix::instance()->forget_counts();
			$this->back( 'settings', array( 'saved' => 1 ) );
		}
	}
}
