<?php
/**
 * Database table, activation and data retention.
 *
 * One row per event. No cookies, IP addresses, user agents or user IDs are stored.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SHCTR_DB {

	const DB_VERSION = '1.0';
	const CRON_HOOK  = 'shctr_daily_cleanup';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'shctr_events';
	}

	public static function activate() {
		self::create_table();
		if ( false === get_option( SHCTR_OPTION ) ) {
			add_option( SHCTR_OPTION, SHCTR_Settings::defaults() );
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'shctr_db_version' ) !== self::DB_VERSION ) {
			self::create_table();
		}
		add_action( self::CRON_HOOK, array( __CLASS__, 'cleanup' ) );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function create_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			event_type varchar(20) NOT NULL DEFAULT 'click',
			label varchar(120) NOT NULL DEFAULT '',
			link_type varchar(20) NOT NULL DEFAULT '',
			target varchar(255) NOT NULL DEFAULT '',
			page_path varchar(255) NOT NULL DEFAULT '',
			device varchar(10) NOT NULL DEFAULT '',
			source varchar(40) NOT NULL DEFAULT '',
			ref_domain varchar(120) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY event_label (event_type, label),
			KEY page_path (page_path(100))
		) {$charset};";
		dbDelta( $sql );
		update_option( 'shctr_db_version', self::DB_VERSION );
	}

	public static function insert( $row ) {
		global $wpdb;
		return $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
			self::table(),
			array(
				'created_at' => current_time( 'mysql' ),
				'event_type' => $row['event_type'],
				'label'      => $row['label'],
				'link_type'  => $row['link_type'],
				'target'     => $row['target'],
				'page_path'  => $row['page_path'],
				'device'     => $row['device'],
				'source'     => $row['source'],
				'ref_domain' => $row['ref_domain'],
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Delete events older than the retention setting (0 = keep forever).
	 */
	public static function cleanup() {
		global $wpdb;
		$days = (int) SHCTR_Settings::get( 'retention_days' );
		if ( $days <= 0 ) {
			return;
		}
		$cutoff = wp_date( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::table(), $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function truncate() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
