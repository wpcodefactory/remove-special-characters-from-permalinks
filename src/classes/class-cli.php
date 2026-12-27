<?php
/**
 * Remove Special Characters From Permalinks - WP-CLI: the same preview, fix and undo as the screen.
 *
 * @version 2.0.0
 * @since   2.0.0
 * @author  WPFactory
 */

namespace WPFactory\RSCFP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

if ( ! class_exists( 'WPFactory\RSCFP\CLI' ) ) {

	/**
	 * Cleans existing links: preview, fix and undo.
	 */
	class CLI {

		/**
		 * Lists the links that can be cleaned and the link each one gets.
		 *
		 * ## OPTIONS
		 *
		 * [--all]
		 * : Also drafts, private, pending and scheduled posts.
		 *
		 * [--format=<format>]
		 * : table, csv or json.
		 * ---
		 * default: table
		 * ---
		 *
		 * @param array $args  Positional arguments.
		 * @param array $assoc Options.
		 */
		public function preview( $args, $assoc ) {
			$rows  = Fix::instance()->scan( ! empty( $assoc['all'] ) );
			$items = array();
			foreach ( $rows as $row ) {
				$items[] = array(
					'item'    => $row['kind'] . ':' . $row['id'],
					'type'    => $row['meta'],
					'title'   => wp_specialchars_decode( $row['title'], ENT_QUOTES ),
					'current' => $row['current'],
					'new'     => '' !== $row['slug'] ? $row['prefix'] . rawurldecode( $row['slug'] ) . '/' : '',
				);
			}
			\WP_CLI\Utils\format_items( isset( $assoc['format'] ) ? $assoc['format'] : 'table', $items, array( 'item', 'type', 'title', 'current', 'new' ) );
			/* translators: %s: number of links */
			\WP_CLI::log( sprintf( _n( '%s link can be cleaned.', '%s links can be cleaned.', count( $items ), 'remove-special-characters-from-permalinks' ), number_format_i18n( count( $items ) ) ) );
		}

		/**
		 * Fixes every link the preview lists. Items with nothing readable left keep their link.
		 *
		 * ## OPTIONS
		 *
		 * [--all]
		 * : Also drafts, private, pending and scheduled posts.
		 *
		 * [--yes]
		 * : Do not ask.
		 *
		 * @param array $args  Positional arguments.
		 * @param array $assoc Options.
		 */
		public function fix( $args, $assoc ) {
			$items = array();
			foreach ( Fix::instance()->scan( ! empty( $assoc['all'] ) ) as $row ) {
				if ( '' !== $row['slug'] ) {
					$items[] = array(
						'kind' => $row['kind'],
						'id'   => $row['id'],
						'sub'  => $row['sub'],
						'slug' => $row['slug'],
						'ai'   => 0,
					);
				}
			}
			if ( ! $items ) {
				\WP_CLI::success( __( 'Nothing to fix.', 'remove-special-characters-from-permalinks' ) );
				return;
			}
			/* translators: %s: number of links */
			\WP_CLI::confirm( sprintf( _n( 'Fix %s link? Its old link will redirect to the new one.', 'Fix %s links? Old links will redirect to the new ones.', count( $items ), 'remove-special-characters-from-permalinks' ), number_format_i18n( count( $items ) ) ), $assoc );
			$run = Fix::instance()->start( $items, 0, 'cli' );
			if ( is_wp_error( $run ) ) {
				\WP_CLI::error( $run->get_error_message() );
			}
			$run = $this->finish();
			/* translators: 1: links fixed, 2: links left as they were */
			\WP_CLI::success( sprintf( __( '%1$s fixed, %2$s left as they were.', 'remove-special-characters-from-permalinks' ), number_format_i18n( (int) $run['fixed'] ), number_format_i18n( (int) $run['skipped'] ) ) );
		}

		/**
		 * Undoes the last fix run: puts back the old links and stops their redirects.
		 *
		 * ## OPTIONS
		 *
		 * [--yes]
		 * : Do not ask.
		 *
		 * @param array $args  Positional arguments.
		 * @param array $assoc Options.
		 */
		public function undo( $args, $assoc ) {
			\WP_CLI::confirm( __( 'Undo the last fix run?', 'remove-special-characters-from-permalinks' ), $assoc );
			$run = Fix::instance()->start_undo();
			if ( is_wp_error( $run ) ) {
				\WP_CLI::error( $run->get_error_message() );
			}
			$run = $this->finish();
			/* translators: %s: number of links */
			\WP_CLI::success( sprintf( _n( '%s link put back.', '%s links put back.', (int) $run['undone'], 'remove-special-characters-from-permalinks' ), number_format_i18n( (int) $run['undone'] ) ) );
		}

		/**
		 * @return array The run, once it ends.
		 */
		private function finish() {
			do {
				$run = Fix::instance()->step();
			} while ( $run && in_array( $run['status'], array( 'running', 'undoing' ), true ) );
			wp_clear_scheduled_hook( Fix::CRON );
			return $run;
		}
	}
}
