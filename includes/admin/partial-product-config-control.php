<?php
/**
 * Presellia Renewals — Reusable "configure this product/variation" control.
 *
 * Expects in scope: $product_id (int), $groups (array from PSR_Duration_Groups::get_all()).
 * Optional: $variation_id (int, defaults to 0), $config (array|null, the existing
 * PSR_Product_Config::get_config() row if already assigned).
 *
 * Rendered directly for simple products (page-settings.php includes this file
 * in a loop); rendered as an HTML string built by JS for variations, using
 * the same markup/classes so a single set of event handlers in admin.js
 * covers both cases.
 *
 * @package Presellia_Renewals
 */

defined( 'ABSPATH' ) || exit;

$variation_id = $variation_id ?? 0;
$config       = $config ?? null;
$is_assigned  = null !== $config;
?>
<span class="psr-config-control"
      data-product-id="<?php echo absint( $product_id ); ?>"
      data-variation-id="<?php echo absint( $variation_id ); ?>">

	<select class="psr-group-select">
		<option value="0"><?php esc_html_e( 'Non classé', 'presellia-renewals' ); ?></option>
		<?php foreach ( $groups as $group ) : ?>
			<option value="<?php echo absint( $group['group_id'] ); ?>"
				<?php selected( $is_assigned && (int) $config['duration_group_id'] === (int) $group['group_id'] ); ?>>
				<?php echo esc_html( $group['label'] ); ?>
			</option>
		<?php endforeach; ?>
	</select>

	<span class="psr-config-details" style="<?php echo $is_assigned ? '' : 'display:none;'; ?>">
		<label class="psr-inline-label">
			<input type="checkbox" class="psr-instantane"
				<?php checked( ! $is_assigned || 'instantane' === ( $config['type_ancre'] ?? 'instantane' ) ); ?>>
			<?php esc_html_e( 'Activation instantanée', 'presellia-renewals' ); ?>
		</label>
		<label class="psr-inline-label">
			<input type="checkbox" class="psr-revocation"
				<?php checked( $is_assigned && ! empty( $config['revocation_manuelle'] ) ); ?>>
			<?php esc_html_e( 'Révocation manuelle requise', 'presellia-renewals' ); ?>
		</label>
		<input type="text" class="psr-famille" list="psr-familles-list" placeholder="<?php esc_attr_e( 'Famille de renouvellement (optionnel)', 'presellia-renewals' ); ?>"
		       value="<?php echo esc_attr( $is_assigned ? ( $config['famille_renouvellement'] ?? '' ) : '' ); ?>"
		       title="<?php esc_attr_e( 'Laissez vide sauf si ce produit doit être considéré comme un renouvellement d\'un autre (ex : deux durées différentes du même abonnement). Choisissez une famille existante dans la liste pour rejoindre un groupe déjà créé.', 'presellia-renewals' ); ?>">
		<button type="button" class="button button-small psr-save-product"><?php esc_html_e( 'Sauver', 'presellia-renewals' ); ?></button>
		<?php if ( $is_assigned ) : ?>
			<button type="button" class="button button-small psr-unassign-product" style="color:#d63638;"><?php esc_html_e( 'Retirer', 'presellia-renewals' ); ?></button>
		<?php endif; ?>
	</span>
</span>
