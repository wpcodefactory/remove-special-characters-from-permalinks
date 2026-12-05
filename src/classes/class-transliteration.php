<?php
/**
 * Remove Special Characters From Permalinks - Transliteration.
 *
 * Writes letters from other alphabets in Latin letters: Cyrillic (a table per language: Russian, Ukrainian, Belarusian,
 * Bulgarian, Serbian, Macedonian, Kazakh), Greek (ELOT 743), Georgian (national system) and Armenian. The table is picked
 * by the site language. Letters from alphabets without a table (Chinese, Japanese, Hebrew and others) are left as they
 * are: the caller keeps them, it never deletes them.
 *
 * @version 2.0.0
 * @since   2.0.0
 * @author  WPFactory
 */

namespace WPFactory\RSCFP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

if ( ! class_exists( 'WPFactory\RSCFP\Transliteration' ) ) {

	class Transliteration {

		/**
		 * Tables already built, by standard.
		 *
		 * @var array
		 */
		private static $tables = array();

		/**
		 * The table standard for a locale: ru, uk, be, bg, sr, mk, kk, or default (Russian letters plus the letters of the
		 * other Cyrillic languages).
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $locale WordPress locale, for example uk or bg_BG.
		 *
		 * @return string
		 */
		public static function standard_for_locale( $locale ) {
			$lang = strtolower( strtok( (string) $locale, '_-@' ) );
			$map  = array(
				'ru'  => 'ru',
				'uk'  => 'uk',
				'be'  => 'be',
				'bel' => 'be',
				'bg'  => 'bg',
				'sr'  => 'sr',
				'mk'  => 'mk',
				'kk'  => 'kk',
			);
			return isset( $map[ $lang ] ) ? $map[ $lang ] : 'default';
		}

		/**
		 * The site's table standard.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @return string
		 */
		public static function site_standard() {
			/**
			 * Filters the locale whose letter table is used.
			 *
			 * @since 2.0.0
			 *
			 * @param string $locale Site locale.
			 */
			return self::standard_for_locale( apply_filters( 'trscfp_transliteration_locale', get_locale() ) );
		}

		/**
		 * Writes $text in Latin letters with the site's table (lower case).
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string      $text     Text in any alphabet.
		 * @param string|null $standard Table standard; the site's when null.
		 *
		 * @return string
		 */
		public static function transliterate( $text, $standard = null ) {
			$text = (string) $text;
			if ( '' === $text || ! preg_match( '/[^\x00-\x7F]/', $text ) ) {
				return $text;
			}
			$standard = null === $standard ? self::site_standard() : $standard;
			if ( function_exists( 'normalizer_is_normalized' ) && function_exists( 'normalizer_normalize' ) && ! normalizer_is_normalized( $text ) ) {
				$text = normalizer_normalize( $text );
			}
			$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );

			// Word start: letters that are written differently at the start of a word.
			$start = '(?<![\p{L}\p{M}])';
			if ( 'uk' === $standard ) {
				$text = preg_replace_callback(
					'/' . $start . '(є|ї|й|ю|я)/u',
					function ( $m ) {
						$first = array( 'є' => 'ye', 'ї' => 'yi', 'й' => 'y', 'ю' => 'yu', 'я' => 'ya' );
						return $first[ $m[1] ];
					},
					$text
				);
			}
			if ( 'bg' === $standard ) {
				// Bulgarian Transliteration Act: "ия" at the end of a word is "ia".
				$text = preg_replace( '/ия(?![\p{L}\p{M}])/u', 'ia', $text );
			}
			// Greek, ELOT 743: αυ, ευ, ηυ are av, ev, iv before a vowel or voiced consonant, af, ef, if otherwise; μπ starting a
			// word is b.
			$text = preg_replace_callback(
				'/(α|ε|η|ά|έ|ή)(υ|ύ)(?=(\p{L})?)/u',
				function ( $m ) {
					$vowel    = array( 'α' => 'a', 'ά' => 'a', 'ε' => 'e', 'έ' => 'e', 'η' => 'i', 'ή' => 'i' );
					$next     = isset( $m[3] ) ? $m[3] : '';
					$unvoiced = '' === $next || false !== strpos( 'θκξπσςτφχψ', $next );
					return $vowel[ $m[1] ] . ( $unvoiced ? 'f' : 'v' );
				},
				$text
			);
			$text = preg_replace( '/' . $start . 'μπ/u', 'b', $text );
			// Armenian: ե and ո starting a word are ye and vo (ու stays u), և starting a word is yev.
			$text = preg_replace( '/' . $start . 'ե/u', 'ye', $text );
			$text = preg_replace( '/' . $start . 'ո(?!ւ)/u', 'vo', $text );
			$text = preg_replace( '/' . $start . 'և/u', 'yev', $text );

			return strtr( $text, self::table( $standard ) );
		}

		/**
		 * The letter table of a standard (lower case letters to Latin), longest sequences included.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $standard Table standard.
		 *
		 * @return array
		 */
		public static function table( $standard ) {
			if ( ! isset( self::$tables[ $standard ] ) ) {
				$table = array_merge( self::cyrillic( $standard ), self::greek(), self::georgian(), self::armenian() );
				/**
				 * Filters a letter table: lower case letters (or letter pairs) to Latin.
				 *
				 * @since 2.0.0
				 *
				 * @param array  $table    Letters to Latin.
				 * @param string $standard ru, uk, be, bg, sr, mk, kk or default.
				 */
				self::$tables[ $standard ] = (array) apply_filters( 'trscfp_transliteration_table', $table, $standard );
			}
			return self::$tables[ $standard ];
		}

		/**
		 * Cyrillic: Russian readable Latin, plus the letters of the other Cyrillic languages, then the language's own rules.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $standard Table standard.
		 *
		 * @return array
		 */
		private static function cyrillic( $standard ) {
			$base = array(
				'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'yo', 'ж' => 'zh',
				'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o',
				'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'kh', 'ц' => 'ts',
				'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shch', 'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu',
				'я' => 'ya',
				// Letters of the other Cyrillic languages, so a mixed text never loses them.
				'і' => 'i', 'ї' => 'yi', 'є' => 'ye', 'ґ' => 'g', 'ў' => 'w', 'ђ' => 'dj', 'ј' => 'j', 'љ' => 'lj',
				'њ' => 'nj', 'ћ' => 'c', 'џ' => 'dz', 'ѓ' => 'gj', 'ѕ' => 'dz', 'ќ' => 'kj', 'ә' => 'a', 'ғ' => 'g',
				'қ' => 'q', 'ң' => 'n', 'ө' => 'o', 'ұ' => 'u', 'ү' => 'u', 'һ' => 'h',
			);
			$own = array(
				// Ukrainian, national standard (Cabinet of Ministers Resolution 55, 2010); word starts are handled above.
				'uk' => array(
					'г' => 'h', 'ґ' => 'g', 'е' => 'e', 'є' => 'ie', 'и' => 'y', 'і' => 'i', 'ї' => 'i', 'й' => 'i',
					'ю' => 'iu', 'я' => 'ia', 'зг' => 'zgh', "'" => '', '’' => '', 'ʼ' => '',
				),
				// Belarusian.
				'be' => array( 'г' => 'h', 'ў' => 'w', "'" => '', '’' => '' ),
				// Bulgarian, Transliteration Act 2009.
				'bg' => array( 'х' => 'h', 'щ' => 'sht', 'ъ' => 'a', 'ь' => 'y' ),
				// Serbian, the Latin alphabet written without accents.
				'sr' => array(
					'ж' => 'z', 'х' => 'h', 'ц' => 'c', 'ч' => 'c', 'ш' => 's', 'ђ' => 'dj', 'ћ' => 'c', 'џ' => 'dz',
				),
				// Macedonian, official romanization.
				'mk' => array( 'ж' => 'zh', 'х' => 'h', 'ц' => 'c', 'ч' => 'ch', 'ш' => 'sh', 'џ' => 'dzh', 'ѕ' => 'dz' ),
				// Kazakh.
				'kk' => array( 'х' => 'h', 'і' => 'i' ),
			);
			return isset( $own[ $standard ] ) ? array_merge( $base, $own[ $standard ] ) : $base;
		}

		/**
		 * Greek, ELOT 743 (αυ, ευ, ηυ and a starting μπ are handled in transliterate()).
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @return array
		 */
		private static function greek() {
			return array(
				'ου' => 'ou', 'ού' => 'ou', 'γγ' => 'ng', 'γκ' => 'gk', 'γξ' => 'nx', 'γχ' => 'nch', 'μπ' => 'mp',
				'ντ' => 'nt',
				'α'  => 'a', 'β' => 'v', 'γ' => 'g', 'δ' => 'd', 'ε' => 'e', 'ζ' => 'z', 'η' => 'i', 'θ' => 'th',
				'ι'  => 'i', 'κ' => 'k', 'λ' => 'l', 'μ' => 'm', 'ν' => 'n', 'ξ' => 'x', 'ο' => 'o', 'π' => 'p',
				'ρ'  => 'r', 'σ' => 's', 'ς' => 's', 'τ' => 't', 'υ' => 'y', 'φ' => 'f', 'χ' => 'ch', 'ψ' => 'ps',
				'ω'  => 'o', 'ά' => 'a', 'έ' => 'e', 'ή' => 'i', 'ί' => 'i', 'ό' => 'o', 'ύ' => 'y', 'ώ' => 'o',
				'ϊ'  => 'i', 'ϋ' => 'y', 'ΐ' => 'i', 'ΰ' => 'y',
			);
		}

		/**
		 * Georgian, national system (2002), without the apostrophes.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @return array
		 */
		private static function georgian() {
			return array(
				'ა' => 'a', 'ბ' => 'b', 'გ' => 'g', 'დ' => 'd', 'ე' => 'e', 'ვ' => 'v', 'ზ' => 'z', 'თ' => 't',
				'ი' => 'i', 'კ' => 'k', 'ლ' => 'l', 'მ' => 'm', 'ნ' => 'n', 'ო' => 'o', 'პ' => 'p', 'ჟ' => 'zh',
				'რ' => 'r', 'ს' => 's', 'ტ' => 't', 'უ' => 'u', 'ფ' => 'p', 'ქ' => 'k', 'ღ' => 'gh', 'ყ' => 'q',
				'შ' => 'sh', 'ჩ' => 'ch', 'ც' => 'ts', 'ძ' => 'dz', 'წ' => 'ts', 'ჭ' => 'ch', 'ხ' => 'kh', 'ჯ' => 'j',
				'ჰ' => 'h',
			);
		}

		/**
		 * Armenian (word starts are handled in transliterate()).
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @return array
		 */
		private static function armenian() {
			return array(
				'ու' => 'u',
				'ա'  => 'a', 'բ' => 'b', 'գ' => 'g', 'դ' => 'd', 'ե' => 'e', 'զ' => 'z', 'է' => 'e', 'ը' => 'y',
				'թ'  => 't', 'ժ' => 'zh', 'ի' => 'i', 'լ' => 'l', 'խ' => 'kh', 'ծ' => 'ts', 'կ' => 'k', 'հ' => 'h',
				'ձ'  => 'dz', 'ղ' => 'gh', 'ճ' => 'ch', 'մ' => 'm', 'յ' => 'y', 'ն' => 'n', 'շ' => 'sh', 'ո' => 'o',
				'չ'  => 'ch', 'պ' => 'p', 'ջ' => 'j', 'ռ' => 'r', 'ս' => 's', 'վ' => 'v', 'տ' => 't', 'ր' => 'r',
				'ց'  => 'ts', 'ւ' => 'v', 'փ' => 'p', 'ք' => 'k', 'և' => 'ev', 'օ' => 'o', 'ֆ' => 'f',
			);
		}
	}
}
