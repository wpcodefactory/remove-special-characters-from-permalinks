<?php
/**
 * Remove Special Characters From Permalinks - "Write with AI" where a link is edited: the block editor's Link panel,
 * the classic editor, Quick Edit, and the category and tag screens. A click only fills the link field; the owner saves
 * as usual, and nothing is sent until someone presses the button.
 *
 * @version 2.0.0
 * @since   2.0.0
 * @author  WPFactory
 */

namespace WPFactory\RSCFP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

if ( ! class_exists( 'WPFactory\RSCFP\Editor' ) ) {

	class Editor {

		/**
		 * @var Editor
		 */
		private static $instance;

		/**
		 * @return Editor
		 */
		public static function instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		public function init() {
			add_action( 'enqueue_block_editor_assets', array( $this, 'block_editor' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'screens' ) );
			add_filter( 'get_sample_permalink_html', array( $this, 'classic' ), 20, 2 );
		}

		/**
		 * @return bool Whether this user sees the AI button.
		 */
		private static function shown() {
			return Ai::available() && Settings::user_can_ai();
		}

		/**
		 * The credits pill: balance, "Buy credits" under 10 (admins), or "Not connected".
		 *
		 * @param int|null $balance Credits, null when not known.
		 * @return array kind (credits, buy, off), label, url.
		 */
		public static function pill( $balance ) {
			$admin = current_user_can( 'manage_options' );
			if ( ! Ai::connected() ) {
				return array(
					'kind'  => 'off',
					'label' => __( 'Not connected', 'remove-special-characters-from-permalinks' ),
					'url'   => $admin ? Ai::screen_url() : '',
				);
			}
			if ( null === $balance ) {
				return array(
					'kind'  => 'none',
					'label' => '',
					'url'   => '',
				);
			}
			if ( $balance < 10 && $admin ) {
				return array(
					'kind'  => 'buy',
					'label' => __( 'Buy credits', 'remove-special-characters-from-permalinks' ),
					'url'   => Ai::buy_url(),
				);
			}
			return array(
				'kind'  => 'credits',
				/* translators: %s: number of credits */
				'label' => sprintf( _n( '%s credit', '%s credits', $balance, 'remove-special-characters-from-permalinks' ), number_format_i18n( $balance ) ),
				'url'   => '',
			);
		}

		/**
		 * @return array Settings and words for the scripts.
		 */
		private static function config() {
			return array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( Admin::NONCE ),
				'keepOld' => 'on' === Settings::get( 'keep_old_links' ),
				'pill'    => self::pill( Ai::balance() ),
				'site'    => trailingslashit( preg_replace( '#^https?://#', '', untrailingslashit( home_url() ) ) ),
				'words'   => array(
					'write'     => __( 'Write with AI', 'remove-special-characters-from-permalinks' ),
					'writeCost' => __( 'Write with AI (1 credit)', 'remove-special-characters-from-permalinks' ),
					'cost'      => __( '1 credit', 'remove-special-characters-from-permalinks' ),
					'writing'   => __( 'Writing...', 'remove-special-characters-from-permalinks' ),
					'hint'      => __( 'This title has no Latin letters. AI can write a readable link.', 'remove-special-characters-from-permalinks' ),
					'hintLink'  => __( 'This link has special characters. AI can write a readable one.', 'remove-special-characters-from-permalinks' ),
					'hintLong'  => __( 'This link is long. AI can write a shorter one.', 'remove-special-characters-from-permalinks' ),
					'pick'      => __( 'Pick one, then save', 'remove-special-characters-from-permalinks' ),
					'oldLink'   => __( 'The old link will keep working and send visitors to the new one.', 'remove-special-characters-from-permalinks' ),
					'willBe'    => __( 'Link will be:', 'remove-special-characters-from-permalinks' ),
					'panel'     => __( 'Link', 'remove-special-characters-from-permalinks' ),
					'failed'    => __( 'Could not reach WPFactory AI. Nothing was charged. Try again.', 'remove-special-characters-from-permalinks' ),
					'filled'    => __( 'Link filled in. Save to keep it.', 'remove-special-characters-from-permalinks' ),
				),
			);
		}

		/**
		 * @param string $handle Script handle.
		 */
		private static function style( $handle ) {
			wp_enqueue_style( 'trscfp-admin', Admin::base_url() . 'assets/admin.css', array(), Admin::ver( 'assets/admin.css' ) );
			wp_localize_script( $handle, 'trscfpSlug', self::config() );
		}

		/**
		 * The Link panel in the block editor's document sidebar.
		 */
		public function block_editor() {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! self::shown() || ! $screen || ! $screen->post_type || ! is_post_type_viewable( $screen->post_type ) ) {
				return;
			}
			wp_enqueue_script( 'trscfp-editor-link', Admin::base_url() . 'assets/editor-link.js', array( 'wp-plugins', 'wp-element', 'wp-data', 'wp-edit-post' ), Admin::ver( 'assets/editor-link.js' ), true );
			self::style( 'trscfp-editor-link' );
		}

		/**
		 * The button next to the link field on the classic editor, Quick Edit and the category and tag screens.
		 *
		 * @param string $hook Admin page.
		 */
		public function screens( $hook ) {
			if ( ! self::shown() || ! in_array( $hook, array( 'post.php', 'post-new.php', 'edit.php', 'edit-tags.php', 'term.php' ), true ) ) {
				return;
			}
			$screen = get_current_screen();
			if ( ! $screen ) {
				return;
			}
			if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && $screen->is_block_editor() ) {
				return;
			}
			if ( in_array( $hook, array( 'edit-tags.php', 'term.php' ), true ) ? ! $screen->taxonomy || ! is_taxonomy_viewable( $screen->taxonomy ) : ! $screen->post_type || ! is_post_type_viewable( $screen->post_type ) ) {
				return;
			}
			wp_enqueue_script( 'trscfp-ai-slug', Admin::base_url() . 'assets/ai-slug.js', array(), Admin::ver( 'assets/ai-slug.js' ), true );
			self::style( 'trscfp-ai-slug' );
			wp_add_inline_script( 'trscfp-ai-slug', 'window.trscfpSlug.screen = ' . wp_json_encode( array( 'taxonomy' => (string) $screen->taxonomy, 'postType' => (string) $screen->post_type ) ) . ';', 'before' );
		}

		/**
		 * Classic editor: the button after the permalink.
		 *
		 * @param string $html    Sample permalink HTML.
		 * @param int    $post_id Post ID.
		 * @return string
		 */
		public function classic( $html, $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post || ! self::shown() || ! current_user_can( 'edit_post', $post_id ) || ! is_post_type_viewable( $post->post_type ) ) {
				return $html;
			}
			$published = 'publish' === $post->post_status ? '1' : '';
			return $html . '<div class="rsc-app rsc-embed rsc-classic-ai" data-rsc-classic="' . esc_attr( $published ) . '"></div>';
		}
	}
}
