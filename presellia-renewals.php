<?php
/**
 * Plugin Name: Presellia Renewals
 * Plugin URI:  https://presellia.com
 * Description: Configuration des produits WooCommerce renouvelables (durée, type d'ancre, famille de renouvellement) et API REST en lecture seule pour l'automatisation n8n de relance de renouvellement.
 * Version:     1.0.0
 * Author:      Tedisun SARL
 * Author URI:  https://tedisun.com
 * Text Domain: presellia-renewals
 * Requires PHP: 8.0
 * Requires at least: 6.0
 * Requires Plugins: woocommerce
 *
 * @package Presellia_Renewals
 */

defined( 'ABSPATH' ) || exit;

define( 'PSR_VERSION', '1.0.0' );
define( 'PSR_PATH', plugin_dir_path( __FILE__ ) );
define( 'PSR_URL', plugin_dir_url( __FILE__ ) );
define( 'PSR_DB_VERSION', '1.0.0' );

/**
 * Bail early with an admin notice if WooCommerce is not active.
 * Never fatal-error a site because a dependency is missing.
 */
function psr_woocommerce_missing_notice(): void {
	echo '<div class="notice notice-error"><p>';
	echo wp_kses(
		__( '<strong>Presellia Renewals</strong> nécessite WooCommerce. Le plugin est inactif tant que WooCommerce n\'est pas installé et activé.', 'presellia-renewals' ),
		array( 'strong' => array() )
	);
	echo '</p></div>';
}

/**
 * Bootstrap the plugin once all plugins are loaded (so we can reliably check
 * for the WooCommerce class).
 */
function psr_bootstrap(): void {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'psr_woocommerce_missing_notice' );
		return;
	}

	require_once PSR_PATH . 'includes/class-psr-install.php';
	require_once PSR_PATH . 'includes/class-psr-security.php';
	require_once PSR_PATH . 'includes/class-psr-duration-groups.php';
	require_once PSR_PATH . 'includes/class-psr-product-config.php';
	require_once PSR_PATH . 'includes/class-psr-rest-api.php';
	require_once PSR_PATH . 'includes/class-psr-updater.php';

	if ( is_admin() ) {
		require_once PSR_PATH . 'includes/admin/class-psr-admin.php';
		PSR_Admin::get_instance();
	}

	PSR_Rest_Api::get_instance();
	// Registers the WP-native update-check hooks (Dashboard > Updates) —
	// outside is_admin() on purpose, WP-Cron can trigger the update check
	// outside a normal admin request.
	PSR_Updater::get_instance();

	// Keep the DB schema current if the plugin was updated while inactive
	// (activation hook only fires on explicit (re)activation, not on file update).
	if ( get_option( 'psr_db_version' ) !== PSR_DB_VERSION ) {
		PSR_Install::migrate();
	}
}
add_action( 'plugins_loaded', 'psr_bootstrap' );

/**
 * Activation: create tables and seed the API key.
 * Requires WooCommerce active tables (wp_posts, wp_postmeta) — safe even if
 * WooCommerce itself activates in the same batch, since dbDelta only needs core tables.
 */
function psr_activate(): void {
	require_once PSR_PATH . 'includes/class-psr-install.php';
	PSR_Install::install();
}
register_activation_hook( __FILE__, 'psr_activate' );
