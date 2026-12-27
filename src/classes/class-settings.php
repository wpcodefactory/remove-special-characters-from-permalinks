<?php
/**
 * Remove Special Characters From Permalinks - Settings.
 *
 * Every setting lives in the option trscfp_settings. A missing value always means what the plugin did before the setting
 * existed, so sites that never open the screen keep their behaviour.
 *
 * @version 2.0.0
 * @since   2.0.0
 * @author  WPFactory
 */

namespace WPFactory\RSCFP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

if ( ! class_exists( 'WPFactory\RSCFP\Settings' ) ) {

	class Settings {

		const OPTION = 'trscfp_settings';

		/**
		 * Content switches: setting key => post types and taxonomies it covers. Types not listed here are always cleaned,
		 * as before.
		 *
		 * @return array
		 */
		public static function groups() {
			return array(
				'clean_posts'      => array( 'post_types' => array( 'post' ), 'taxonomies' => array() ),
				'clean_pages'      => array( 'post_types' => array( 'page' ), 'taxonomies' => array() ),
				'clean_products'   => array( 'post_types' => array( 'product' ), 'taxonomies' => array() ),
				'clean_categories' => array( 'post_types' => array(), 'taxonomies' => array( 'category', 'product_cat' ) ),
				'clean_tags'       => array( 'post_types' => array(), 'taxonomies' => array( 'post_tag', 'product_tag' ) ),
			);
		}

		/**
		 * Defaults for keys that may be missing. transliterate has no default here: a missing value is the 1.x rule.
		 *
		 * @return array
		 */
		public static function defaults() {
			return array(
				'delete_data'      => 'off',
				'table'            => '',
				'own_letters'      => '',
				'clean_posts'      => 'on',
				'clean_pages'      => 'on',
				'clean_products'   => 'on',
				'clean_categories' => 'on',
				'clean_tags'       => 'on',
				'keep_old_links'   => 'on',
				'ai_language'      => 'en',
				'ai_who'           => 'editors',
			);
		}

		/**
		 * @return array The stored settings, without defaults.
		 */
		public static function stored() {
			$settings = get_option( self::OPTION );
			return is_array( $settings ) ? $settings : array();
		}

		/**
		 * @param string $key Setting key.
		 * @return string
		 */
		public static function get( $key ) {
			$settings = self::stored();
			if ( isset( $settings[ $key ] ) ) {
				return (string) $settings[ $key ];
			}
			$defaults = self::defaults();
			return isset( $defaults[ $key ] ) ? $defaults[ $key ] : '';
		}

		/**
		 * @param string $key Setting key.
		 * @return bool
		 */
		public static function on( $key ) {
			return 'on' === self::get( $key );
		}

		/**
		 * @param array $values Values to store, merged over the stored ones.
		 */
		public static function update( $values ) {
			update_option( self::OPTION, array_merge( self::stored(), $values ) );
		}

		/**
		 * @param string $post_type Post type.
		 * @return bool Whether links of this post type are cleaned on save.
		 */
		public static function cleans_post_type( $post_type ) {
			foreach ( self::groups() as $key => $group ) {
				if ( in_array( $post_type, $group['post_types'], true ) ) {
					return self::on( $key );
				}
			}
			return true;
		}

		/**
		 * @param string $taxonomy Taxonomy.
		 * @return bool Whether links of this taxonomy are cleaned.
		 */
		public static function cleans_taxonomy( $taxonomy ) {
			foreach ( self::groups() as $key => $group ) {
				if ( in_array( $taxonomy, $group['taxonomies'], true ) ) {
					return self::on( $key );
				}
			}
			return true;
		}

		/**
		 * Letter tables offered on the Settings screen: code => label. Greek, Georgian and Armenian letters always use
		 * their own table; picking one of them only sets the shared Cyrillic letters to the general table.
		 *
		 * @return array
		 */
		public static function tables() {
			return array(
				'ru' => __( 'Russian', 'remove-special-characters-from-permalinks' ),
				'uk' => __( 'Ukrainian', 'remove-special-characters-from-permalinks' ),
				'be' => __( 'Belarusian', 'remove-special-characters-from-permalinks' ),
				'bg' => __( 'Bulgarian', 'remove-special-characters-from-permalinks' ),
				'sr' => __( 'Serbian', 'remove-special-characters-from-permalinks' ),
				'mk' => __( 'Macedonian', 'remove-special-characters-from-permalinks' ),
				'kk' => __( 'Kazakh', 'remove-special-characters-from-permalinks' ),
				'el' => __( 'Greek', 'remove-special-characters-from-permalinks' ),
				'ka' => __( 'Georgian', 'remove-special-characters-from-permalinks' ),
				'hy' => __( 'Armenian', 'remove-special-characters-from-permalinks' ),
				'de' => __( 'German', 'remove-special-characters-from-permalinks' ),
				'vi' => __( 'Vietnamese', 'remove-special-characters-from-permalinks' ),
			);
		}

		/**
		 * The table code picked from the site language, for the "site language" label.
		 *
		 * @return string Table code, or '' when the site language has no table of its own.
		 */
		public static function site_table() {
			$lang = strtolower( strtok( (string) get_locale(), '_-@' ) );
			$lang = 'bel' === $lang ? 'be' : $lang;
			return isset( self::tables()[ $lang ] ) ? $lang : '';
		}

		/**
		 * @return string The table in use: the stored choice, else the one from the site language, else ''.
		 */
		public static function table_in_use() {
			$table = self::get( 'table' );
			return isset( self::tables()[ $table ] ) ? $table : self::site_table();
		}

		/**
		 * Hooks that apply the letter settings to the cleaner.
		 */
		public static function init() {
			add_filter( 'trscfp_transliteration_locale', array( __CLASS__, 'table_locale' ), 5 );
			add_filter( 'trscfp_transliteration_table', array( __CLASS__, 'own_letters' ), 5 );
		}

		/**
		 * A stored letter table overrides the site language.
		 *
		 * @param string $locale Locale.
		 * @return string
		 */
		public static function table_locale( $locale ) {
			$table = self::get( 'table' );
			return isset( self::tables()[ $table ] ) ? $table : $locale;
		}

		/**
		 * @return string|null Locale for remove_accents(): German writes ä as ae.
		 */
		public static function accents_locale() {
			$table = self::get( 'table' );
			if ( 'de' === $table ) {
				return 'de_DE';
			}
			return null;
		}

		/**
		 * German letters written the German way (ä as ae, ß as ss) when the German table is picked, whatever the site
		 * language is.
		 *
		 * @since 2.1.1
		 *
		 * @param string $text Text.
		 * @return string
		 */
		public static function german( $text ) {
			if ( 'de' !== self::get( 'table' ) ) {
				return $text;
			}
			return strtr( $text, array( 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'ẞ' => 'SS' ) );
		}

		/**
		 * @return array Own letters as letter => Latin letters, from lines "ё = yo".
		 */
		public static function own_letter_pairs() {
			$pairs = array();
			foreach ( preg_split( '/\R/u', self::get( 'own_letters' ) ) as $line ) {
				$parts = explode( '=', $line, 2 );
				if ( 2 !== count( $parts ) ) {
					continue;
				}
				$from = trim( $parts[0] );
				$to   = trim( $parts[1] );
				if ( '' === $from ) {
					continue;
				}
				$from           = function_exists( 'mb_strtolower' ) ? mb_strtolower( $from, 'UTF-8' ) : strtolower( $from );
				$pairs[ $from ] = strtolower( preg_replace( '/[^A-Za-z0-9\-]/', '', $to ) );
			}
			return $pairs;
		}

		/**
		 * @param array $table Letter table.
		 * @return array The table with the site owner's own letters on top.
		 */
		public static function own_letters( $table ) {
			// Not array_merge(): it renumbers a digit used as a letter ("5 = five").
			return self::own_letter_pairs() + (array) $table;
		}

		/**
		 * @return bool Whether the current user may write links with AI.
		 */
		public static function user_can_ai() {
			$cap = 'admins' === self::get( 'ai_who' ) ? 'manage_options' : 'edit_others_posts';
			$cap = (string) apply_filters( 'trscfp_ai_capability', $cap );
			return current_user_can( $cap );
		}
	}
}
