<?php
/**
 * Presellia Renewals — Renewable product configuration
 *
 * One row per (product_id, variation_id) that has been assigned to a
 * duration group. Assignment IS the "is this renewable" flag — there is no
 * separate on/off switch, which is what makes a product/variation exclusive
 * to a single group by construction (it can only ever point at one
 * duration_group_id at a time).
 *
 * variation_id = 0 means "simple product, no variation".
 *
 * @package Presellia_Renewals
 */

defined( 'ABSPATH' ) || exit;

class PSR_Product_Config {

	// ── Read ──────────────────────────────────────────────────────────────

	/**
	 * Get every renewable product config, each row enriched with its
	 * duration group's label/duree_jours and the live WC permalink.
	 *
	 * @return array<int, array>
	 */
	public static function get_all_enriched(): array {
		global $wpdb;
		$products_table = $wpdb->prefix . 'psr_renewable_products';
		$groups_table   = $wpdb->prefix . 'psr_duration_groups';

		$rows = $wpdb->get_results(
			"SELECT p.*, g.label AS groupe_label, g.duree_jours
			 FROM {$products_table} p
			 INNER JOIN {$groups_table} g ON g.group_id = p.duration_group_id
			 WHERE p.active = 1
			 ORDER BY p.product_id ASC, p.variation_id ASC",
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			return array();
		}

		foreach ( $rows as &$row ) {
			$row['product_id']          = (int) $row['product_id'];
			$row['variation_id']        = (int) $row['variation_id'];
			$row['duration_group_id']   = (int) $row['duration_group_id'];
			$row['duree_jours']         = (int) $row['duree_jours'];
			$row['revocation_manuelle'] = (bool) $row['revocation_manuelle'];
			// Keep the raw (possibly null) column as-is for the admin UI, and
			// expose the computed value separately — n8n/REST consumers use
			// the effective one, the admin form must show the raw one so an
			// unset field renders blank instead of pre-filled with a generated ID.
			$row['famille_renouvellement_effective'] = self::get_effective_famille( $row );
			$row['url_renouvellement']               = self::get_permalink( $row['product_id'] );
			$row['product_name']                     = self::get_display_name( $row['product_id'], $row['variation_id'] );
		}
		unset( $row );

		return $rows;
	}

	/**
	 * Look up a single product/variation's config. Falls back from the
	 * variation to the parent product if the variation itself isn't
	 * individually configured (mirrors the fallback the n8n ingestion flow
	 * already relies on: "chercher d'abord sur la variation, puis retomber
	 * sur le parent").
	 */
	public static function get_config( int $product_id, int $variation_id = 0 ): ?array {
		global $wpdb;
		$products_table = $wpdb->prefix . 'psr_renewable_products';
		$groups_table   = $wpdb->prefix . 'psr_duration_groups';

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT p.*, g.label AS groupe_label, g.duree_jours
				 FROM {$products_table} p
				 INNER JOIN {$groups_table} g ON g.group_id = p.duration_group_id
				 WHERE p.product_id = %d AND p.active = 1
				   AND (p.variation_id = %d OR p.variation_id = 0)
				 ORDER BY (p.variation_id = %d) DESC
				 LIMIT 1",
				$product_id,
				$variation_id,
				$variation_id
			),
			ARRAY_A
		);

		if ( ! $row ) {
			return null;
		}

		$row['product_id']           = (int) $row['product_id'];
		$row['variation_id']         = (int) $row['variation_id'];
		$row['duration_group_id']    = (int) $row['duration_group_id'];
		$row['duree_jours']          = (int) $row['duree_jours'];
		$row['revocation_manuelle']  = (bool) $row['revocation_manuelle'];
		$row['famille_renouvellement_effective'] = self::get_effective_famille( $row );
		$row['url_renouvellement']               = self::get_permalink( $row['product_id'] );
		$row['product_name']                     = self::get_display_name( $row['product_id'], $row['variation_id'] );

		return $row;
	}

	/**
	 * Strict lookup: matches this exact (product_id, variation_id) only, no
	 * fallback to the parent. Use this for the admin grid — it must show a
	 * variation as "assigned" only when something was explicitly saved for
	 * that exact variation, never because the parent happens to be configured.
	 * (get_config() above is for the n8n/REST side, where falling back to the
	 * parent is the desired, documented behaviour.)
	 */
	public static function get_exact_config( int $product_id, int $variation_id ): ?array {
		global $wpdb;
		$products_table = $wpdb->prefix . 'psr_renewable_products';
		$groups_table   = $wpdb->prefix . 'psr_duration_groups';

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT p.*, g.label AS groupe_label, g.duree_jours
				 FROM {$products_table} p
				 INNER JOIN {$groups_table} g ON g.group_id = p.duration_group_id
				 WHERE p.product_id = %d AND p.variation_id = %d AND p.active = 1
				 LIMIT 1",
				$product_id,
				$variation_id
			),
			ARRAY_A
		);

		if ( ! $row ) {
			return null;
		}

		$row['product_id']           = (int) $row['product_id'];
		$row['variation_id']         = (int) $row['variation_id'];
		$row['duration_group_id']    = (int) $row['duration_group_id'];
		$row['duree_jours']          = (int) $row['duree_jours'];
		$row['revocation_manuelle']  = (bool) $row['revocation_manuelle'];
		$row['famille_renouvellement_effective'] = self::get_effective_famille( $row );
		$row['url_renouvellement']               = self::get_permalink( $row['product_id'] );
		$row['product_name']                     = self::get_display_name( $row['product_id'], $row['variation_id'] );

		return $row;
	}

	/**
	 * A product/variation's renewal-detection family. Explicit value if set;
	 * otherwise its own product/variation identity, so it never accidentally
	 * matches anything else (the "solo family" default discussed with Rodrigue —
	 * only products that genuinely share a renewal identity, like AutoCAD's
	 * Edu 1 an / Edu 3 ans, need this set explicitly).
	 */
	public static function get_effective_famille( array $row ): string {
		if ( ! empty( $row['famille_renouvellement'] ) ) {
			return $row['famille_renouvellement'];
		}
		return 'produit-' . (int) $row['product_id'] . '-' . (int) $row['variation_id'];
	}

	/**
	 * Live WC permalink for the product — this IS the "lien de souscription",
	 * never stored, always computed fresh so it can't go stale if the product
	 * slug ever changes.
	 */
	public static function get_permalink( int $product_id ): string {
		$product = wc_get_product( $product_id );
		return $product ? (string) $product->get_permalink() : '';
	}

	/**
	 * Human-readable name for a product/variation, for the renewal message
	 * copy ("Votre abonnement {{product_name}} expire…"). Never stored —
	 * computed live from WooCommerce so a product rename is reflected
	 * immediately without touching this plugin's tables.
	 */
	public static function get_display_name( int $product_id, int $variation_id ): string {
		if ( $variation_id > 0 ) {
			$variation = wc_get_product( $variation_id );
			if ( $variation ) {
				// get_name() on a variation returns just the parent title unless
				// explicitly overridden; get_formatted_name() includes the
				// attribute values (e.g. "AutoCAD - Edu 1 an"), which is what the
				// renewal message copy needs. Same tag-stripping caveat as
				// get_variation_options() — some stores embed a SKU <span> in it.
				return wp_strip_all_tags( $variation->get_formatted_name() );
			}
		}

		$product = wc_get_product( $product_id );
		return $product ? $product->get_name() : '';
	}

	// ── Write ─────────────────────────────────────────────────────────────

	/**
	 * Assign a product/variation to a duration group (insert or update).
	 *
	 * @param array $data  Keys: duration_group_id, famille_renouvellement, type_ancre, revocation_manuelle
	 * @return int|WP_Error  config_id on success.
	 */
	public static function save_config( int $product_id, int $variation_id, array $data ) {
		global $wpdb;
		$table = $wpdb->prefix . 'psr_renewable_products';

		$group_id = absint( $data['duration_group_id'] ?? 0 );
		if ( ! $group_id || ! PSR_Duration_Groups::get( $group_id ) ) {
			return new WP_Error( 'psr_invalid_group', __( 'Groupe de durée invalide.', 'presellia-renewals' ) );
		}

		$type_ancre = in_array( $data['type_ancre'] ?? '', array( 'instantane', 'code_differe' ), true )
			? $data['type_ancre']
			: 'instantane';

		$famille = isset( $data['famille_renouvellement'] ) ? trim( sanitize_text_field( $data['famille_renouvellement'] ) ) : '';

		$famille_sql = '' !== $famille ? $famille : null;
		$now         = current_time( 'mysql' );

		// Atomic upsert on the (product_id, variation_id) unique key — avoids the
		// race window of a separate SELECT-then-INSERT-or-UPDATE, and is simpler.
		$result = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table}
					(product_id, variation_id, duration_group_id, famille_renouvellement, type_ancre, revocation_manuelle, active, created_at, updated_at)
				 VALUES (%d, %d, %d, %s, %s, %d, 1, %s, %s)
				 ON DUPLICATE KEY UPDATE
					duration_group_id = VALUES(duration_group_id),
					famille_renouvellement = VALUES(famille_renouvellement),
					type_ancre = VALUES(type_ancre),
					revocation_manuelle = VALUES(revocation_manuelle),
					active = 1,
					updated_at = VALUES(updated_at)",
				$product_id,
				$variation_id,
				$group_id,
				$famille_sql,
				$type_ancre,
				! empty( $data['revocation_manuelle'] ) ? 1 : 0,
				$now,
				$now
			)
		);

		if ( false === $result ) {
			return new WP_Error( 'psr_db_error', __( 'Erreur lors de l\'enregistrement.', 'presellia-renewals' ) );
		}

		$config_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT config_id FROM {$table} WHERE product_id = %d AND variation_id = %d",
				$product_id,
				$variation_id
			)
		);

		return (int) $config_id;
	}

	/**
	 * Remove a product/variation from renewal tracking entirely
	 * (sends it back to "Non classé" in the admin grid).
	 */
	public static function unassign( int $product_id, int $variation_id ): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'psr_renewable_products';

		$result = $wpdb->delete(
			$table,
			array(
				'product_id'   => $product_id,
				'variation_id' => $variation_id,
			),
			array( '%d', '%d' )
		);

		return false !== $result;
	}

	// ── WC catalogue helpers (for the admin grid) ────────────────────────

	/**
	 * All published, purchasable WC products (simple + variable parents),
	 * for the admin assignment grid. Excludes trashed/draft products.
	 *
	 * @return array<int, string>  [ product_id => title ]
	 */
	public static function get_catalog_products(): array {
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);

		$result = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$result[ $id ] = $product->get_name();
			}
		}

		return $result;
	}

	/**
	 * Variations of a variable product as [ variation_id => label ].
	 * Empty array for simple products.
	 */
	public static function get_variation_options( int $product_id ): array {
		$product = wc_get_product( $product_id );
		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			return array();
		}

		$result = array();
		foreach ( $product->get_children() as $variation_id ) {
			$variation = wc_get_product( $variation_id );
			if ( $variation ) {
				// get_formatted_name() can embed a <span class="description"> (SKU)
				// depending on store settings — strip it, this label is used in
				// plain-text contexts (admin grid row, JS-rendered variation list).
				$result[ $variation_id ] = wp_strip_all_tags( $variation->get_formatted_name() );
			}
		}

		return $result;
	}

	/**
	 * Distinct famille_renouvellement values already saved, for the admin
	 * datalist (autocomplete) — reduces the risk of a typo silently splitting
	 * what should be one renewal family into two.
	 *
	 * @return array<int, string>
	 */
	public static function get_known_familles(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'psr_renewable_products';

		$rows = $wpdb->get_col(
			"SELECT DISTINCT famille_renouvellement FROM {$table}
			 WHERE famille_renouvellement IS NOT NULL AND famille_renouvellement != ''
			 ORDER BY famille_renouvellement ASC"
		);

		return $rows ?: array();
	}
}
