<?php
/**
 * Remove Special Characters From Permalinks - AI links on WPFactory AI credits.
 *
 * AI writes a link only when someone presses an AI button: never on save. Only the title, the item type and the link
 * language are sent.
 *
 * @version 2.0.0
 * @since   2.0.0
 * @author  WPFactory
 */

namespace WPFactory\RSCFP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

if ( ! class_exists( 'WPFactory\RSCFP\Ai' ) ) {

	class Ai {

		const PRODUCT = 'remove-special-characters';
		const BATCH   = 25;

		/**
		 * @var Ai
		 */
		private static $instance;

		/**
		 * @return Ai
		 */
		public static function instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		public function init() {
			add_action( 'init', array( $this, 'register' ) );
			add_action( 'wp_ajax_trscfp_ai_links', array( $this, 'ajax_links' ) );
		}

		public function register() {
			if ( self::available() ) {
				wpfactory_ai()->register_product( self::PRODUCT, array( 'name' => 'Remove Special Characters' ) );
			}
		}

		/**
		 * @return bool Whether the WPFactory AI library is loaded.
		 */
		public static function available() {
			return function_exists( 'wpfactory_ai' );
		}

		/**
		 * @return bool
		 */
		public static function connected() {
			return self::available() && wpfactory_ai()->is_connected();
		}

		/**
		 * @param bool $ask Ask the server when the cached number is older than 5 minutes.
		 * @return int|null Credits this site can spend on links, null when not known.
		 */
		public static function balance( $ask = false ) {
			if ( ! self::connected() ) {
				return null;
			}
			if ( $ask ) {
				$balance = wpfactory_ai()->balance( self::PRODUCT );
				return is_array( $balance ) && isset( $balance['balance'] ) ? (int) $balance['balance'] : null;
			}
			$cached = get_transient( 'wpfactory_ai_balance_' . self::PRODUCT );
			return is_array( $cached ) && isset( $cached['balance'] ) ? (int) $cached['balance'] : null;
		}

		/**
		 * @return string The WPFactory AI screen (connect, buy, usage).
		 */
		public static function screen_url() {
			return self::available() ? wpfactory_ai()->admin_url() : admin_url();
		}

		/**
		 * @return string Where an admin buys credits.
		 */
		public static function buy_url() {
			return self::available() ? wpfactory_ai()->buy_url() : admin_url();
		}

		/**
		 * @param int $links Number of links.
		 * @return int Credits a batch call for that many links costs.
		 */
		public static function credits_for( $links ) {
			return (int) ceil( max( 0, (int) $links ) / self::BATCH );
		}

		/**
		 * The message for an AI error, for the current user.
		 *
		 * @param \WP_Error $error Error from the library.
		 * @return array text, kind (info, warn, bad, neutral), action (url, label) or empty.
		 */
		public static function message( $error ) {
			$admin = current_user_can( 'manage_options' );
			switch ( $error->get_error_code() ) {
				case 'wpfactory_ai_not_connected':
					return $admin
						? array( 'text' => __( 'Connect your site to WPFactory AI to write links with AI. You get 100 free credits a month.', 'remove-special-characters-from-permalinks' ), 'kind' => 'info', 'url' => self::screen_url(), 'label' => __( 'Connect', 'remove-special-characters-from-permalinks' ) )
						: array( 'text' => __( 'Ask a site admin to connect WPFactory AI credits.', 'remove-special-characters-from-permalinks' ), 'kind' => 'info' );
				case 'wpfactory_ai_insufficient_credits':
					return $admin
						? array( 'text' => __( 'You are out of AI credits. Buy credits to keep writing links with AI.', 'remove-special-characters-from-permalinks' ), 'kind' => 'warn', 'url' => self::buy_url(), 'label' => __( 'Buy credits', 'remove-special-characters-from-permalinks' ) )
						: array( 'text' => __( 'Ask a site admin to add AI credits.', 'remove-special-characters-from-permalinks' ), 'kind' => 'warn' );
				case 'trscfp_ai_no_link':
					return array( 'text' => __( 'AI could not write a link for this title. Nothing was charged.', 'remove-special-characters-from-permalinks' ), 'kind' => 'neutral' );
				case 'wpfactory_ai_rate_limit_error':
				case 'wpfactory_ai_rate_limited':
					return array( 'text' => __( 'Too many AI requests at once. Try again in a minute. Nothing was charged.', 'remove-special-characters-from-permalinks' ), 'kind' => 'warn' );
				case 'wpfactory_ai_network':
					return array( 'text' => __( 'Could not reach WPFactory AI. Nothing was charged. Try again.', 'remove-special-characters-from-permalinks' ), 'kind' => 'bad' );
				default:
					/* translators: %s: the AI library's own message */
					return array( 'text' => sprintf( __( '%s Nothing was charged.', 'remove-special-characters-from-permalinks' ), $error->get_error_message() ), 'kind' => 'bad' );
			}
		}

		/**
		 * Asks AI for links for up to 25 titles in one call.
		 *
		 * @param array $items Items: key, title, type (for example "product", "category").
		 * @return array|\WP_Error key => link (only keys AI answered with a usable link), plus credits and balance.
		 */
		public function write_links( $items ) {
			if ( ! self::available() ) {
				return new \WP_Error( 'wpfactory_ai_not_connected', '' );
			}
			$items = array_slice( array_values( (array) $items ), 0, self::BATCH );
			if ( ! $items ) {
				return array( 'links' => array(), 'credits' => 0, 'balance' => self::balance() );
			}
			$own   = 'own' === Settings::get( 'ai_language' );
			$lines = array();
			foreach ( $items as $n => $item ) {
				$lines[] = ( $n + 1 ) . '. [' . sanitize_key( $item['type'] ) . '] ' . wp_strip_all_tags( (string) $item['title'] );
			}
			$rules = array(
				'Write one short, readable web address part (a slug) for each title.',
				$own
					? 'Write each slug in the title\'s own language, spelled in Latin letters (romanized), not translated.'
					: 'Write each slug in English: translate the meaning of the title.',
				'Use only lowercase a-z, digits and single hyphens. No spaces, no accents, no other characters.',
				'Keep the words that say what the item is; drop filler words, emoji and symbols. At most 6 words and 60 characters.',
				'Keep model numbers and sizes when they identify the item.',
				'If a title has nothing that can be written as a slug, answer an empty string for it.',
			);
			$rules = (array) apply_filters( 'trscfp_ai_prompt_rules', $rules, $items );
			$body  = array(
				'model'       => (string) apply_filters( 'trscfp_ai_model', 'claude-haiku-5-5' ),
				'max_tokens'  => 1200,
				'system'      => implode( "\n", $rules ),
				'tools'       => array(
					array(
						'name'         => 'save_slugs',
						'description'  => 'Save one slug per numbered title, in the same order.',
						'input_schema' => array(
							'type'       => 'object',
							'properties' => array(
								'slugs' => array(
									'type'  => 'array',
									'items' => array( 'type' => 'string' ),
								),
							),
							'required'   => array( 'slugs' ),
						),
					),
				),
				'tool_choice' => array(
					'type' => 'tool',
					'name' => 'save_slugs',
				),
				'messages'    => array(
					array(
						'role'    => 'user',
						'content' => "Titles:\n" . implode( "\n", $lines ),
					),
				),
			);
			$answer = wpfactory_ai()->call( self::PRODUCT, $body, array( 'task' => count( $items ) > 1 ? 'write-slugs' : 'write-slug' ) );
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
			$slugs = array();
			foreach ( isset( $answer['message']['content'] ) ? (array) $answer['message']['content'] : array() as $part ) {
				if ( isset( $part['type'], $part['input']['slugs'] ) && 'tool_use' === $part['type'] ) {
					$slugs = (array) $part['input']['slugs'];
				}
			}
			$slugs = (array) apply_filters( 'trscfp_ai_response', $slugs, $items, $answer );
			$links = array();
			foreach ( $items as $n => $item ) {
				$slug = isset( $slugs[ $n ] ) ? sanitize_title( (string) $slugs[ $n ] ) : '';
				if ( '' !== $slug && ! preg_match( '/[^a-z0-9\-]/', $slug ) ) {
					$links[ $item['key'] ] = substr( $slug, 0, 80 );
				}
			}
			if ( ! $links && ! empty( $answer['request_id'] ) ) {
				wpfactory_ai()->refund( $answer['request_id'] );
				return new \WP_Error( 'trscfp_ai_no_link', '' );
			}
			return array(
				'links'   => $links,
				'credits' => isset( $answer['credits'] ) ? (int) $answer['credits'] : 0,
				'balance' => isset( $answer['balance'] ) ? (int) $answer['balance'] : self::balance(),
			);
		}

		/**
		 * AJAX: links for a batch of preview rows or one editor title.
		 */
		public function ajax_links() {
			check_ajax_referer( 'trscfp_admin', 'nonce' );
			if ( ! Settings::user_can_ai() ) {
				wp_send_json_error( array( 'text' => __( 'Sorry, you are not allowed to write links with AI.', 'remove-special-characters-from-permalinks' ), 'kind' => 'bad' ), 403 );
			}
			$raw   = isset( $_POST['items'] ) ? json_decode( wp_unslash( (string) $_POST['items'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, each field sanitized below.
			$items = array();
			foreach ( is_array( $raw ) ? array_slice( $raw, 0, self::BATCH ) : array() as $item ) {
				if ( isset( $item['key'], $item['title'] ) ) {
					$items[] = array(
						'key'   => sanitize_text_field( (string) $item['key'] ),
						'title' => sanitize_text_field( (string) $item['title'] ),
						'type'  => isset( $item['type'] ) ? sanitize_key( $item['type'] ) : 'post',
					);
				}
			}
			$result = $this->write_links( $items );
			if ( is_wp_error( $result ) ) {
				wp_send_json_error( self::message( $result ) );
			}
			wp_send_json_success( $result );
		}
	}
}
