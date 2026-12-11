<?php
/**
 * Database storage and upgrade management for IOF XML Results.
 *
 * @package IOFXMLResults
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IOFXMLResults_DB {

	/**
	 * Option name storing the last installed plugin version.
	 */
	const OPTION_VERSION = 'iofxmlresults_version';

	/**
	 * Get the full database table name: <wp-prefix>-iofxmlresults.
	 *
	 * @return string
	 */
	public static function get_table_name() {
		global $wpdb;
		return $wpdb->prefix . '-iofxmlresults';
	}

	/**
	 * Create the cache table if absent. The columns and index match v1.1.0.
	 */
	public static function create_table() {
		global $wpdb;

		$table_name      = self::get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		// dbDelta describes this historical hyphenated name without quoting it.
		// Keep the original table and index in place. Future schema changes need an explicit migration.
		$sql = "CREATE TABLE IF NOT EXISTS `{$table_name}` (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			plugin_version varchar(32) NOT NULL,
			file_key char(64) NOT NULL,
			file_location text NOT NULL,
			parsed_data longtext NOT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY version_file_key (plugin_version, file_key)
		) {$charset_collate};";

		return false !== $wpdb->query( $sql );
	}

	/**
	 * Delete all rows from the <wp-prefix>-iofxmlresults table.
	 */
	public static function clear_all_data() {
		global $wpdb;

		$table_name = self::get_table_name();
		$exists     = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) )
		);

		if ( $exists === $table_name ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$result = $wpdb->query( "TRUNCATE TABLE `{$table_name}`" );
			if ( false === $result ) {
				// Fallback to DELETE if TRUNCATE is not permitted by DB privileges.
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "DELETE FROM `{$table_name}`" );
			}
		}
	}

	/**
	 * Check if the plugin version changed (upgrade/downgrade) and reset table data.
	 */
	public static function maybe_upgrade() {
		$stored_version = get_option( self::OPTION_VERSION, '' );

		if ( IOFXMLRESULTS_VERSION !== $stored_version ) {
			if ( ! self::create_table() ) {
				return;
			}
			self::clear_all_data();
			update_option( self::OPTION_VERSION, IOFXMLRESULTS_VERSION );
		}
	}

	/**
	 * Handle WordPress plugin upgrader completion.
	 *
	 * @param WP_Upgrader $upgrader Upgrader instance.
	 * @param array       $hook_extra Extra info about the upgrade.
	 */
	public static function on_upgrader_process_complete( $upgrader, $hook_extra ) {
		if ( empty( $hook_extra['type'] ) || 'plugin' !== $hook_extra['type'] ) {
			return;
		}

		$plugin_basename = plugin_basename( IOFXMLRESULTS_PLUGIN_FILE );
		$updated_plugins = array();

		if ( ! empty( $hook_extra['plugins'] ) && is_array( $hook_extra['plugins'] ) ) {
			$updated_plugins = $hook_extra['plugins'];
		} elseif ( ! empty( $hook_extra['plugin'] ) ) {
			$updated_plugins = array( $hook_extra['plugin'] );
		}

		// Dashboard ZIP replacements report an install, without a plugin name in hook_extra.
		if ( 'install' === ( $hook_extra['action'] ?? '' ) && $upgrader instanceof Plugin_Upgrader &&
			! empty( $upgrader->result ) && ! is_wp_error( $upgrader->result ) ) {
			$updated_plugins[] = $upgrader->plugin_info();
		}
		if ( ! in_array( $plugin_basename, $updated_plugins, true ) ) {
			return;
		}
		self::clear_all_data();
		// This hook runs in the outgoing code. These upstream versions use this option
		// to decide whether to rebuild the same table, so leave it ready for rollback.
		$incoming = get_file_data( IOFXMLRESULTS_PLUGIN_FILE, array( 'version' => 'Version' ) );
		if ( in_array( $incoming['version'], array( '1.1.0', '1.2.4' ), true ) ) {
			update_option( self::OPTION_VERSION, $incoming['version'] );
		} else {
			delete_option( self::OPTION_VERSION );
		}
	}

	/** Classic embeds retain their original key. A new order changes the calculated ranks. */
	private static function file_key( $location, array $orders ) {
		return hash( 'sha256', empty( $orders ) ? $location : $location . "\0" . wp_json_encode( $orders ) );
	}

	/**
	 * Retrieve cached parsed data for a given plugin version and file location.
	 *
	 * @param string $file_location Normalized file path or URL.
	 * @return array|null Decoded parsed data array, or null if not cached.
	 */
	public static function get_cached_data( $file_location, array $orders = array() ) {
		global $wpdb;

		$table_name = self::get_table_name();
		$file_key   = self::file_key( $file_location, $orders );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT parsed_data FROM `{$table_name}` WHERE plugin_version = %s AND file_key = %s LIMIT 1",
				IOFXMLRESULTS_VERSION,
				$file_key
			)
		);

		if ( ! $row || empty( $row->parsed_data ) ) {
			return null;
		}

		$decoded = json_decode( $row->parsed_data, true );
		if ( ( $decoded['data_format'] ?? null ) !== IOFXMLResults_Parser::DATA_FORMAT ) {
			return null;
		}
		return $decoded;
	}

	/**
	 * Save parsed data for the current plugin version and file location.
	 *
	 * @param string $file_location Normalized file path or URL.
	 * @param array  $parsed_data   Structured parsed results data.
	 * @return bool
	 */
	public static function save_cached_data( $file_location, array $parsed_data, array $orders = array() ) {
		global $wpdb;

		$table_name = self::get_table_name();
		$file_key   = self::file_key( $file_location, $orders );
		$json       = wp_json_encode( $parsed_data );

		if ( false === $json ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$result = $wpdb->replace(
			$table_name,
			array(
				'plugin_version' => IOFXMLRESULTS_VERSION,
				'file_key'       => $file_key,
				'file_location'  => (string) $file_location,
				'parsed_data'    => $json,
				'created_at'     => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);

		return false !== $result;
	}
}
