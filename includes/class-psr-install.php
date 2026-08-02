<?php
/**
 * Presellia Renewals — Install & migrations
 *
 * Creates/updates the two plugin tables:
 *   - {prefix}psr_duration_groups     (config: named duration buckets, e.g. "1 an" = 365 jours)
 *   - {prefix}psr_renewable_products  (config: one row per renouvelable product/variation)
 *
 * @package Presellia_Renewals
 */

defined( 'ABSPATH' ) || exit;

class PSR_Install {

	/**
	 * Run on plugin activation: create tables, seed defaults.
	 */
	public static function install(): void {
		self::create_tables();
		self::seed_default_groups();

		if ( ! get_option( 'psr_api_key' ) ) {
			update_option( 'psr_api_key', wp_generate_password( 40, false ) );
		}

		update_option( 'psr_db_version', PSR_DB_VERSION );
	}

	/**
	 * Re-run dbDelta to bring the schema up to date. Safe to call repeatedly —
	 * dbDelta only applies the diff. Does NOT touch existing data or re-seed groups.
	 */
	public static function migrate(): void {
		self::create_tables();
		update_option( 'psr_db_version', PSR_DB_VERSION );
	}

	/**
	 * Create/alter tables via dbDelta (idempotent, handles upgrades in place).
	 */
	private static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$groups_table     = $wpdb->prefix . 'psr_duration_groups';
		$products_table   = $wpdb->prefix . 'psr_renewable_products';

		$sql_groups = "CREATE TABLE {$groups_table} (
			group_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			slug VARCHAR(64) NOT NULL,
			label VARCHAR(100) NOT NULL,
			duree_jours INT UNSIGNED NOT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (group_id),
			UNIQUE KEY slug (slug)
		) {$charset_collate};";

		// famille_renouvellement is nullable: NULL means "solo family" (defaults to
		// its own product_id/variation_id identity — see PSR_Product_Config::get_effective_famille()).
		$sql_products = "CREATE TABLE {$products_table} (
			config_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			product_id BIGINT UNSIGNED NOT NULL,
			variation_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			duration_group_id BIGINT UNSIGNED NOT NULL,
			famille_renouvellement VARCHAR(190) NULL DEFAULT NULL,
			type_ancre VARCHAR(20) NOT NULL DEFAULT 'instantane',
			revocation_manuelle TINYINT(1) NOT NULL DEFAULT 0,
			active TINYINT(1) NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (config_id),
			UNIQUE KEY product_variation (product_id, variation_id),
			KEY duration_group_id (duration_group_id)
		) {$charset_collate};";

		dbDelta( $sql_groups );
		dbDelta( $sql_products );
	}

	/**
	 * Seed a few common duration groups on first install only.
	 * Staff can rename/delete/add freely afterward — this is just a helpful starting point.
	 */
	private static function seed_default_groups(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'psr_duration_groups';

		$existing = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		if ( $existing > 0 ) {
			return; // Never re-seed over existing (possibly edited) data.
		}

		$defaults = array(
			array( 'slug' => '1-mois',  'label' => '1 mois',  'duree_jours' => 30 ),
			array( 'slug' => '12-mois', 'label' => '12 mois',  'duree_jours' => 365 ),
			array( 'slug' => '18-mois', 'label' => '18 mois',  'duree_jours' => 548 ),
			array( 'slug' => '3-ans',   'label' => '3 ans',    'duree_jours' => 1095 ),
		);

		foreach ( $defaults as $group ) {
			$wpdb->insert( $table, $group ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery — no cacheable equivalent for plugin-owned tables.
		}
	}
}
