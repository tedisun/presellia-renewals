<?php
/**
 * Presellia Renewals — Admin shell
 *
 * Registers the settings page and handles all wp_ajax_psr_* actions.
 *
 * @package Presellia_Renewals
 */

defined( 'ABSPATH' ) || exit;

class PSR_Admin {

	/** @var self|null */
	private static $instance = null;

	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		add_action( 'wp_ajax_psr_save_group', array( $this, 'ajax_save_group' ) );
		add_action( 'wp_ajax_psr_delete_group', array( $this, 'ajax_delete_group' ) );
		add_action( 'wp_ajax_psr_save_product', array( $this, 'ajax_save_product' ) );
		add_action( 'wp_ajax_psr_unassign_product', array( $this, 'ajax_unassign_product' ) );
		add_action( 'wp_ajax_psr_get_variations', array( $this, 'ajax_get_variations' ) );
		add_action( 'wp_ajax_psr_regenerate_api_key', array( $this, 'ajax_regenerate_api_key' ) );
		add_action( 'wp_ajax_psr_check_update', array( $this, 'ajax_check_update' ) );
	}

	// ── Menu ──────────────────────────────────────────────────────────────

	public function register_menu(): void {
		add_menu_page(
			__( 'Renouvellements', 'presellia-renewals' ),
			__( 'Renouvellements', 'presellia-renewals' ),
			PSR_Security::CAPABILITY,
			'presellia-renewals',
			array( $this, 'render_settings' ),
			'dashicons-update',
			57
		);
	}

	// ── Assets ────────────────────────────────────────────────────────────

	public function enqueue_assets( string $hook ): void {
		if ( 'toplevel_page_presellia-renewals' !== $hook ) {
			return;
		}

		wp_enqueue_style( 'psr-admin', PSR_URL . 'assets/css/admin.css', array(), PSR_VERSION );
		wp_enqueue_script( 'psr-admin', PSR_URL . 'assets/js/admin.js', array( 'jquery' ), PSR_VERSION, true );

		wp_localize_script(
			'psr-admin',
			'psr_admin',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'groups'   => array_map(
					static function ( array $g ): array {
						return array( 'id' => (int) $g['group_id'], 'label' => $g['label'] );
					},
					PSR_Duration_Groups::get_all()
				),
				'nonces'   => array(
					'save_group'         => wp_create_nonce( 'psr_save_group' ),
					'delete_group'       => wp_create_nonce( 'psr_delete_group' ),
					'save_product'       => wp_create_nonce( 'psr_save_product' ),
					'unassign_product'   => wp_create_nonce( 'psr_unassign_product' ),
					'get_variations'     => wp_create_nonce( 'psr_get_variations' ),
					'regenerate_api_key' => wp_create_nonce( 'psr_regenerate_api_key' ),
					'check_update'       => wp_create_nonce( 'psr_check_update' ),
				),
				'i18n'     => array(
					'saving'          => __( 'Enregistrement…', 'presellia-renewals' ),
					'saved'           => __( 'Enregistré.', 'presellia-renewals' ),
					'error'           => __( 'Une erreur est survenue.', 'presellia-renewals' ),
					'confirm_delete'  => __( 'Supprimer ce groupe ?', 'presellia-renewals' ),
					'confirm_unassign' => __( 'Retirer ce produit du suivi des renouvellements ?', 'presellia-renewals' ),
					'confirm_regen'   => __( 'Régénérer la clé API ? Le workflow n8n devra être mis à jour avec la nouvelle clé.', 'presellia-renewals' ),
				),
			)
		);
	}

	// ── Page ──────────────────────────────────────────────────────────────

	public function render_settings(): void {
		PSR_Security::require_capability();
		require PSR_PATH . 'includes/admin/page-settings.php';
	}

	// ── AJAX: duration groups ────────────────────────────────────────────

	public function ajax_save_group(): void {
		PSR_Security::check_ajax_nonce( 'save_group' );
		PSR_Security::require_capability();

		$group_id    = absint( $_POST['group_id'] ?? 0 );
		$label       = sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) );
		$duree_jours = absint( $_POST['duree_jours'] ?? 0 );

		$result = $group_id
			? PSR_Duration_Groups::update( $group_id, $label, $duree_jours )
			: PSR_Duration_Groups::create( $label, $duree_jours );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array(
			'message'  => __( 'Groupe enregistré.', 'presellia-renewals' ),
			'group_id' => $group_id ?: $result,
		) );
	}

	public function ajax_delete_group(): void {
		PSR_Security::check_ajax_nonce( 'delete_group' );
		PSR_Security::require_capability();

		$group_id = absint( $_POST['group_id'] ?? 0 );
		$result   = PSR_Duration_Groups::delete( $group_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'Groupe supprimé.', 'presellia-renewals' ) ) );
	}

	// ── AJAX: product assignment ─────────────────────────────────────────

	public function ajax_save_product(): void {
		PSR_Security::check_ajax_nonce( 'save_product' );
		PSR_Security::require_capability();

		$product_id   = absint( $_POST['product_id'] ?? 0 );
		$variation_id = absint( $_POST['variation_id'] ?? 0 );

		if ( ! $product_id ) {
			wp_send_json_error( array( 'message' => __( 'Produit invalide.', 'presellia-renewals' ) ) );
		}

		$result = PSR_Product_Config::save_config( $product_id, $variation_id, array(
			'duration_group_id'      => absint( $_POST['duration_group_id'] ?? 0 ),
			'famille_renouvellement' => sanitize_text_field( wp_unslash( $_POST['famille_renouvellement'] ?? '' ) ),
			'type_ancre'             => sanitize_key( $_POST['type_ancre'] ?? 'instantane' ),
			'revocation_manuelle'    => ! empty( $_POST['revocation_manuelle'] ),
		) );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'Produit assigné.', 'presellia-renewals' ) ) );
	}

	public function ajax_unassign_product(): void {
		PSR_Security::check_ajax_nonce( 'unassign_product' );
		PSR_Security::require_capability();

		$product_id   = absint( $_POST['product_id'] ?? 0 );
		$variation_id = absint( $_POST['variation_id'] ?? 0 );

		if ( ! PSR_Product_Config::unassign( $product_id, $variation_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Erreur lors du retrait.', 'presellia-renewals' ) ) );
		}

		wp_send_json_success( array( 'message' => __( 'Produit retiré du suivi.', 'presellia-renewals' ) ) );
	}

	/**
	 * Returns a product's variations for the assignment grid's expand-on-demand UI.
	 */
	public function ajax_get_variations(): void {
		PSR_Security::check_ajax_nonce( 'get_variations' );
		PSR_Security::require_capability();

		$product_id = absint( $_POST['product_id'] ?? 0 );
		if ( ! $product_id ) {
			wp_send_json_error( array( 'message' => __( 'Produit invalide.', 'presellia-renewals' ) ) );
		}

		$variations = array();
		foreach ( PSR_Product_Config::get_variation_options( $product_id ) as $vid => $label ) {
			$config       = PSR_Product_Config::get_exact_config( $product_id, $vid );
			$variations[] = array(
				'variation_id' => $vid,
				'label'        => $label,
				'config'       => $config,
			);
		}

		wp_send_json_success( array( 'variations' => $variations ) );
	}

	// ── AJAX: API key ─────────────────────────────────────────────────────

	public function ajax_regenerate_api_key(): void {
		PSR_Security::check_ajax_nonce( 'regenerate_api_key' );
		PSR_Security::require_capability();

		$new_key = wp_generate_password( 40, false );
		update_option( 'psr_api_key', $new_key );

		wp_send_json_success( array( 'api_key' => $new_key ) );
	}

	// ── AJAX: update check ─────────────────────────────────────────────────

	public function ajax_check_update(): void {
		PSR_Security::check_ajax_nonce( 'check_update' );
		PSR_Security::require_capability();

		$status = PSR_Updater::get_instance()->fetch_update_status();

		if ( ! empty( $status['error'] ) ) {
			wp_send_json_error( array( 'message' => $status['message'] ?? __( 'Erreur inconnue.', 'presellia-renewals' ) ) );
		}

		wp_send_json_success( $status );
	}
}
