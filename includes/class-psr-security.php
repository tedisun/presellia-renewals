<?php
/**
 * Presellia Renewals — Security helpers
 *
 * Centralizes the two access checks the plugin needs:
 *   - Admin screens/AJAX: WordPress capability + nonce.
 *   - REST API (called by n8n, no WP session): a static API key header.
 *
 * @package Presellia_Renewals
 */

defined( 'ABSPATH' ) || exit;

class PSR_Security {

	/** Capability required to view/edit renewal config. Matches LicenceFlow's convention. */
	const CAPABILITY = 'manage_woocommerce';

	/** Header the REST API expects the API key in. */
	const API_KEY_HEADER = 'X-Presellia-Renewals-Api-Key';

	/**
	 * Stop execution (wp_die) unless the current user can manage the plugin.
	 * Suitable for full page loads. In AJAX handlers, call this AFTER
	 * check_ajax_nonce() — nonce failures already return a clean JSON error;
	 * a capability failure here still blocks the request, just via wp_die()
	 * rather than JSON (same trade-off LicenceFlow makes in its own AJAX
	 * handlers — acceptable since it only affects the error *display*,
	 * the check itself is still fully enforced).
	 */
	public static function require_capability(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Permission refusée.', 'presellia-renewals' ), 403 );
		}
	}

	/**
	 * Verify an admin-ajax nonce for the given action, dying with a JSON error on failure.
	 */
	public static function check_ajax_nonce( string $action ): void {
		if ( ! check_ajax_referer( 'psr_' . $action, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Session expirée, veuillez recharger la page.', 'presellia-renewals' ) ), 403 );
		}
	}

	/**
	 * Validate the REST API key from the request header.
	 * Timing-safe comparison (hash_equals) — a plain === here would leak
	 * key-length/prefix info via response-time side channels.
	 */
	public static function validate_rest_request( WP_REST_Request $request ) {
		$provided = $request->get_header( self::API_KEY_HEADER );
		$expected = get_option( 'psr_api_key' );

		if ( empty( $expected ) || empty( $provided ) || ! hash_equals( (string) $expected, (string) $provided ) ) {
			return new WP_Error(
				'psr_forbidden',
				__( 'Clé API invalide ou absente.', 'presellia-renewals' ),
				array( 'status' => 401 )
			);
		}

		return true;
	}
}
