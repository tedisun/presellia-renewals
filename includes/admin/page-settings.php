<?php
/**
 * Presellia Renewals — Settings page
 *
 * Two sections:
 *   1. Groupes de durée   — named duration buckets (1 mois, 12 mois, 3 ans…)
 *   2. Produits            — assignment grid (parent products, variations
 *                            expand on demand). Assigning a product to a
 *                            group IS what marks it renewable; there is no
 *                            separate on/off switch.
 *
 * @package Presellia_Renewals
 */

defined( 'ABSPATH' ) || exit;

$groups          = PSR_Duration_Groups::get_all();
$catalog         = PSR_Product_Config::get_catalog_products();
$configured_rows = PSR_Product_Config::get_all_enriched();

// Index configured rows by "product_id:variation_id" for O(1) lookup while rendering.
$configured_by_key = array();
foreach ( $configured_rows as $row ) {
	$configured_by_key[ $row['product_id'] . ':' . $row['variation_id'] ] = $row;
}

$api_key        = get_option( 'psr_api_key', '' );
$known_familles = PSR_Product_Config::get_known_familles();
?>
<datalist id="psr-familles-list">
	<?php foreach ( $known_familles as $famille ) : ?>
		<option value="<?php echo esc_attr( $famille ); ?>">
	<?php endforeach; ?>
</datalist>
<div class="wrap psr-wrap">

	<h1><?php esc_html_e( 'Presellia Renewals', 'presellia-renewals' ); ?></h1>
	<p class="description">
		<?php esc_html_e( 'Configurez quels produits sont renouvelables, leur durée et leur mode d\'activation. Cette configuration est lue par le workflow n8n de relance de renouvellement — aucune autre action n\'est requise ailleurs.', 'presellia-renewals' ); ?>
	</p>

	<div id="psr-notice-area"></div>

	<!-- ── Section : Groupes de durée ──────────────────────────────────── -->
	<h2><?php esc_html_e( 'Groupes de durée', 'presellia-renewals' ); ?></h2>
	<p class="description" style="max-width:700px;">
		<?php esc_html_e( 'Un groupe définit une durée d\'abonnement partagée (ex : "12 mois" = 365 jours). Assignez un produit à un groupe dans la section ci-dessous — c\'est cette assignation qui le rend renouvelable, sa durée est héritée automatiquement du groupe.', 'presellia-renewals' ); ?>
	</p>

	<table class="wp-list-table widefat fixed striped" id="psr-groups-table" style="max-width:700px;">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Nom du groupe', 'presellia-renewals' ); ?></th>
				<th style="width:160px;"><?php esc_html_e( 'Durée (jours)', 'presellia-renewals' ); ?></th>
				<th style="width:90px;"><?php esc_html_e( 'Action', 'presellia-renewals' ); ?></th>
			</tr>
		</thead>
		<tbody id="psr-groups-body">
			<?php foreach ( $groups as $group ) : ?>
				<tr data-group-id="<?php echo absint( $group['group_id'] ); ?>">
					<td><input type="text" class="psr-group-label" value="<?php echo esc_attr( $group['label'] ); ?>" style="width:100%;"></td>
					<td><input type="number" class="psr-group-duree" min="1" value="<?php echo absint( $group['duree_jours'] ); ?>" style="width:100%;"></td>
					<td>
						<button type="button" class="button button-small psr-save-group"><?php esc_html_e( 'Sauver', 'presellia-renewals' ); ?></button>
						<button type="button" class="button button-small psr-delete-group" style="color:#d63638;">✕</button>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<p>
		<button type="button" class="button" id="psr-add-group-row">+ <?php esc_html_e( 'Ajouter un groupe', 'presellia-renewals' ); ?></button>
	</p>

	<!-- Row template for newly-added groups (cloned client-side, no config_id yet) -->
	<template id="psr-group-row-template">
		<tr data-group-id="0">
			<td><input type="text" class="psr-group-label" value="" placeholder="<?php esc_attr_e( 'Ex : 6 mois', 'presellia-renewals' ); ?>" style="width:100%;"></td>
			<td><input type="number" class="psr-group-duree" min="1" value="" style="width:100%;"></td>
			<td>
				<button type="button" class="button button-small psr-save-group"><?php esc_html_e( 'Sauver', 'presellia-renewals' ); ?></button>
				<button type="button" class="button button-small psr-delete-group" style="color:#d63638;">✕</button>
			</td>
		</tr>
	</template>

	<hr style="margin:32px 0;">

	<!-- ── Section : Produits ──────────────────────────────────────────── -->
	<h2><?php esc_html_e( 'Produits', 'presellia-renewals' ); ?></h2>
	<p class="description" style="max-width:700px;">
		<?php esc_html_e( 'Tous les produits publiés apparaissent ici. Choisissez un groupe pour rendre un produit renouvelable — il disparaît alors de "Non classé". Pour les produits variables, dépliez pour assigner chaque variation individuellement ; une variation assignée n\'est plus disponible ailleurs.', 'presellia-renewals' ); ?>
	</p>

	<div style="margin-bottom:16px; position:relative; max-width:500px;">
		<input type="text" id="psr-product-search" placeholder="<?php esc_attr_e( 'Rechercher un produit…', 'presellia-renewals' ); ?>" style="width:100%; padding:8px 12px 8px 34px; height:38px;">
		<span class="dashicons dashicons-search" style="position:absolute; left:10px; top:9px; color:#646970;"></span>
	</div>

	<div id="psr-products-grid" style="max-height:600px; overflow-y:auto; border:1px solid #dcdcde; border-radius:4px; background:#fdfdfd; padding:8px;">
		<?php foreach ( $catalog as $product_id => $title ) :
			$product    = wc_get_product( $product_id );
			$is_variable = $product && $product->is_type( 'variable' );
			$config      = $configured_by_key[ $product_id . ':0' ] ?? null;
			?>
			<div class="psr-product-row" data-title="<?php echo esc_attr( strtolower( $title ) ); ?>" data-product-id="<?php echo absint( $product_id ); ?>">
				<div class="psr-product-header">
					<span class="psr-product-title"><?php echo $is_variable ? '📦 ' : ''; ?><?php echo esc_html( $title ); ?></span>
					<span class="psr-product-id">ID: <?php echo absint( $product_id ); ?></span>
					<?php if ( $is_variable ) : ?>
						<button type="button" class="button button-small psr-expand-variations"><?php esc_html_e( 'Variations', 'presellia-renewals' ); ?></button>
					<?php else : ?>
						<?php require PSR_PATH . 'includes/admin/partial-product-config-control.php'; ?>
					<?php endif; ?>
				</div>
				<?php if ( $is_variable ) : ?>
					<div class="psr-variations-container" style="display:none;"></div>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>

	<!-- Row template used by JS to render a variation once fetched via AJAX -->
	<template id="psr-variation-row-template">
		<div class="psr-variation-row" data-variation-id="">
			<span class="psr-variation-label"></span>
			<span class="psr-variation-control"></span>
		</div>
	</template>

	<hr style="margin:32px 0;">

	<!-- ── Section : Accès API ─────────────────────────────────────────── -->
	<h2><?php esc_html_e( 'Accès API (n8n)', 'presellia-renewals' ); ?></h2>
	<table class="form-table" style="max-width:700px;">
		<tr>
			<th><?php esc_html_e( 'Clé API', 'presellia-renewals' ); ?></th>
			<td>
				<input type="text" id="psr-api-key-value" value="<?php echo esc_attr( $api_key ); ?>" readonly style="font-family:monospace; width:340px;">
				<button type="button" class="button" id="psr-regen-api-key"><?php esc_html_e( 'Régénérer', 'presellia-renewals' ); ?></button>
				<p class="description">
					<?php esc_html_e( 'À fournir dans le header', 'presellia-renewals' ); ?> <code>X-Presellia-Renewals-Api-Key</code>.
					<?php esc_html_e( 'Régénérer invalide immédiatement l\'ancienne clé — mettez à jour le credential n8n avant de régénérer en production.', 'presellia-renewals' ); ?>
				</p>
			</td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Points d\'accès', 'presellia-renewals' ); ?></th>
			<td>
				<code><?php echo esc_html( rest_url( 'presellia-renewals/v1/config' ) ); ?></code> — <?php esc_html_e( 'liste complète', 'presellia-renewals' ); ?><br>
				<code><?php echo esc_html( rest_url( 'presellia-renewals/v1/config/lookup?product_id=X&variation_id=Y' ) ); ?></code> — <?php esc_html_e( 'lookup unitaire (avec repli variation → produit parent)', 'presellia-renewals' ); ?>
			</td>
		</tr>
	</table>

	<hr style="margin:32px 0;">

	<!-- ── Section : Mises à jour ───────────────────────────────────────── -->
	<h2><?php esc_html_e( 'Mises à jour', 'presellia-renewals' ); ?></h2>
	<p style="margin:0 0 8px;">
		<?php
		printf(
			/* translators: %s: current plugin version */
			esc_html__( 'Version installée : %s', 'presellia-renewals' ),
			'<strong>' . esc_html( PSR_VERSION ) . '</strong>'
		);
		?>
		<span class="description">— <?php esc_html_e( 'source :', 'presellia-renewals' ); ?> <a href="https://github.com/tedisun/presellia-renewals" target="_blank" rel="noopener">github.com/tedisun/presellia-renewals</a></span>
	</p>
	<button type="button" class="button" id="psr-check-update-btn"><?php esc_html_e( 'Vérifier les mises à jour maintenant', 'presellia-renewals' ); ?></button>
	<div id="psr-update-result" style="margin-top:12px; display:none;"></div>

</div>
