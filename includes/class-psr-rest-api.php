<?php
/**
 * Presellia Renewals — REST API
 *
 * Read-only endpoints consumed by the n8n renewal workflow. No write
 * endpoints are exposed on purpose: every write happens through wp-admin,
 * so the external attack surface stays as small as possible.
 *
 * Auth: static API key in the X-Presellia-Renewals-Api-Key header
 * (see PSR_Security::validate_rest_request). Not a WP nonce/cookie —
 * n8n has no WordPress session.
 *
 * @package Presellia_Renewals
 */

defined( 'ABSPATH' ) || exit;

class PSR_Rest_Api {

	private const REST_NAMESPACE = 'presellia-renewals/v1';

	/** @var self|null */
	private static $instance = null;

	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/config',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_all_config' ),
				'permission_callback' => array( 'PSR_Security', 'validate_rest_request' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/config/lookup',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'lookup_config' ),
				'permission_callback' => array( 'PSR_Security', 'validate_rest_request' ),
				'args'                => array(
					'product_id'   => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'variation_id' => array(
						'required'          => false,
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * GET /config — full list, for n8n to bulk-sync/cache if it wants to
	 * avoid one HTTP round-trip per line item.
	 */
	public function get_all_config( WP_REST_Request $request ): WP_REST_Response {
		$rows = PSR_Product_Config::get_all_enriched();
		return new WP_REST_Response( array( 'data' => array_values( $rows ) ), 200 );
	}

	/**
	 * GET /config/lookup?product_id=X&variation_id=Y — single lookup with the
	 * variation→parent fallback already applied. Returns 404 (not an empty
	 * 200) when nothing matches, so n8n's HTTP node can branch on status
	 * instead of parsing an empty body.
	 */
	public function lookup_config( WP_REST_Request $request ) {
		$product_id   = (int) $request->get_param( 'product_id' );
		$variation_id = (int) $request->get_param( 'variation_id' );

		$config = PSR_Product_Config::get_config( $product_id, $variation_id );

		if ( null === $config ) {
			return new WP_Error(
				'psr_not_renewable',
				__( 'Ce produit/variation n\'est pas configuré comme renouvelable.', 'presellia-renewals' ),
				array( 'status' => 404 )
			);
		}

		return new WP_REST_Response( $config, 200 );
	}
}
