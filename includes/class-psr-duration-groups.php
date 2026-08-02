<?php
/**
 * Presellia Renewals — Duration groups
 *
 * A duration group is a named bucket ("1 an", "3 ans"...) that supplies
 * `duree_jours` to every product/variation assigned to it. Products reference
 * a group by ID (see PSR_Product_Config) — the group itself has no notion of
 * "its" products, which is what keeps assignment exclusive by construction:
 * a product can only ever point at one group at a time.
 *
 * @package Presellia_Renewals
 */

defined( 'ABSPATH' ) || exit;

class PSR_Duration_Groups {

	/**
	 * Get all duration groups, ordered by duree_jours ascending.
	 *
	 * @return array<int, array{group_id:int, slug:string, label:string, duree_jours:int}>
	 */
	public static function get_all(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'psr_duration_groups';

		return $wpdb->get_results( "SELECT * FROM {$table} ORDER BY duree_jours ASC", ARRAY_A ) ?: array();
	}

	/**
	 * Get a single group by ID.
	 */
	public static function get( int $group_id ): ?array {
		global $wpdb;
		$table = $wpdb->prefix . 'psr_duration_groups';

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE group_id = %d", $group_id ),
			ARRAY_A
		);

		return $row ?: null;
	}

	/**
	 * Create a new duration group.
	 *
	 * @return int|WP_Error  New group_id, or WP_Error on validation/DB failure.
	 */
	public static function create( string $label, int $duree_jours ) {
		global $wpdb;
		$table = $wpdb->prefix . 'psr_duration_groups';

		$label = trim( $label );
		if ( '' === $label ) {
			return new WP_Error( 'psr_invalid_label', __( 'Le nom du groupe ne peut pas être vide.', 'presellia-renewals' ) );
		}
		if ( $duree_jours < 1 ) {
			return new WP_Error( 'psr_invalid_duree', __( 'La durée doit être d\'au moins 1 jour.', 'presellia-renewals' ) );
		}

		$slug = self::unique_slug( sanitize_title( $label ) );

		$inserted = $wpdb->insert(
			$table,
			array(
				'slug'        => $slug,
				'label'       => $label,
				'duree_jours' => $duree_jours,
			),
			array( '%s', '%s', '%d' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'psr_db_error', __( 'Erreur lors de la création du groupe.', 'presellia-renewals' ) );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Update an existing group's label/duration. The slug is intentionally
	 * immutable after creation — it's only used internally as a stable key,
	 * never shown to end users, so renaming the label has no cascading effect.
	 *
	 * @return true|WP_Error
	 */
	public static function update( int $group_id, string $label, int $duree_jours ) {
		global $wpdb;
		$table = $wpdb->prefix . 'psr_duration_groups';

		$label = trim( $label );
		if ( '' === $label ) {
			return new WP_Error( 'psr_invalid_label', __( 'Le nom du groupe ne peut pas être vide.', 'presellia-renewals' ) );
		}
		if ( $duree_jours < 1 ) {
			return new WP_Error( 'psr_invalid_duree', __( 'La durée doit être d\'au moins 1 jour.', 'presellia-renewals' ) );
		}

		$result = $wpdb->update(
			$table,
			array(
				'label'       => $label,
				'duree_jours' => $duree_jours,
			),
			array( 'group_id' => $group_id ),
			array( '%s', '%d' ),
			array( '%d' )
		);

		if ( false === $result ) {
			return new WP_Error( 'psr_db_error', __( 'Erreur lors de la mise à jour du groupe.', 'presellia-renewals' ) );
		}

		return true;
	}

	/**
	 * Delete a group. Refuses if any product is still assigned to it —
	 * callers must reassign or unassign those products first. This is a
	 * deliberate hard stop: silently orphaning products (NULLing their
	 * duration_group_id) would make them invisible in the UI without an
	 * explicit "unassigned" state to land in.
	 *
	 * @return true|WP_Error
	 */
	public static function delete( int $group_id ) {
		global $wpdb;
		$products_table = $wpdb->prefix . 'psr_renewable_products';

		$in_use = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$products_table} WHERE duration_group_id = %d", $group_id )
		);

		if ( $in_use > 0 ) {
			return new WP_Error(
				'psr_group_in_use',
				sprintf(
					/* translators: %d: number of products still assigned to this group */
					__( 'Impossible de supprimer ce groupe : %d produit(s) y sont encore assignés. Réassignez-les d\'abord.', 'presellia-renewals' ),
					$in_use
				)
			);
		}

		$table  = $wpdb->prefix . 'psr_duration_groups';
		$result = $wpdb->delete( $table, array( 'group_id' => $group_id ), array( '%d' ) );

		return false === $result
			? new WP_Error( 'psr_db_error', __( 'Erreur lors de la suppression du groupe.', 'presellia-renewals' ) )
			: true;
	}

	/**
	 * Append -2, -3, ... to a slug until it's unique. Small table, small N —
	 * a loop is simpler and clearer here than a single clever query.
	 */
	private static function unique_slug( string $base ): string {
		global $wpdb;
		$table = $wpdb->prefix . 'psr_duration_groups';

		$slug = $base;
		$i    = 2;
		while ( $wpdb->get_var( $wpdb->prepare( "SELECT group_id FROM {$table} WHERE slug = %s", $slug ) ) ) {
			$slug = $base . '-' . $i;
			++$i;
		}

		return $slug;
	}
}
