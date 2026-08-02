/**
 * Presellia Renewals — Admin screen behaviour
 *
 * Talks to admin-ajax.php only (no REST calls from the admin UI — the REST
 * API is reserved for n8n). Everything here is scoped under #psr-* to avoid
 * clashing with other admin screens' jQuery plugins.
 */
(function ($) {
	'use strict';

	function notice(message, isError) {
		var $area = $('#psr-notice-area');
		var cls = isError ? 'notice-error' : 'notice-success';
		$area.html('<div class="notice ' + cls + ' is-dismissible"><p>' + message + '</p></div>');
		setTimeout(function () {
			$area.find('.notice').fadeOut(300, function () { $(this).remove(); });
		}, 4000);
	}

	function post(action, nonceKey, data) {
		return $.post(psr_admin.ajax_url, $.extend({
			action: action,
			nonce: psr_admin.nonces[nonceKey]
		}, data));
	}

	// ── Groupes de durée ──────────────────────────────────────────────────

	$('#psr-add-group-row').on('click', function () {
		var $tpl = $($('#psr-group-row-template').html());
		$('#psr-groups-body').append($tpl);
	});

	$('#psr-groups-body').on('click', '.psr-save-group', function () {
		var $row = $(this).closest('tr');
		var groupId = parseInt($row.data('group-id'), 10) || 0;
		var label = $row.find('.psr-group-label').val().trim();
		var duree = parseInt($row.find('.psr-group-duree').val(), 10) || 0;

		if (!label || duree < 1) {
			notice(psr_admin.i18n.error + ' (nom + durée requis)', true);
			return;
		}

		var $btn = $(this).prop('disabled', true);
		post('psr_save_group', 'save_group', { group_id: groupId, label: label, duree_jours: duree })
			.done(function (r) {
				if (r.success) {
					$row.attr('data-group-id', r.data.group_id);
					notice(psr_admin.i18n.saved, false);
					// Keep the localized groups list (used to render variation
					// controls) in sync without a full page reload.
					var existing = psr_admin.groups.filter(function (g) { return g.id === r.data.group_id; });
					if (existing.length) {
						existing[0].label = label;
					} else {
						psr_admin.groups.push({ id: r.data.group_id, label: label });
					}
				} else {
					notice(r.data.message || psr_admin.i18n.error, true);
				}
			})
			.fail(function () { notice(psr_admin.i18n.error, true); })
			.always(function () { $btn.prop('disabled', false); });
	});

	$('#psr-groups-body').on('click', '.psr-delete-group', function () {
		var $row = $(this).closest('tr');
		var groupId = parseInt($row.data('group-id'), 10) || 0;

		if (!groupId) {
			$row.remove(); // Never-saved row, nothing to delete server-side.
			return;
		}
		if (!confirm(psr_admin.i18n.confirm_delete)) {
			return;
		}

		post('psr_delete_group', 'delete_group', { group_id: groupId })
			.done(function (r) {
				if (r.success) {
					$row.remove();
					psr_admin.groups = psr_admin.groups.filter(function (g) { return g.id !== groupId; });
					notice(psr_admin.i18n.saved, false);
				} else {
					notice(r.data.message || psr_admin.i18n.error, true);
				}
			})
			.fail(function () { notice(psr_admin.i18n.error, true); });
	});

	// ── Produits : rendu d'un contrôle de config (miroir du partial PHP) ──

	function renderConfigControl(productId, variationId, config) {
		var groupOptions = '<option value="0">Non classé</option>';
		psr_admin.groups.forEach(function (g) {
			var selected = config && parseInt(config.duration_group_id, 10) === g.id ? ' selected' : '';
			groupOptions += '<option value="' + g.id + '"' + selected + '>' + escapeHtml(g.label) + '</option>';
		});

		var isAssigned = !!config;
		var instantChecked = !isAssigned || config.type_ancre === 'instantane';
		var revocChecked = isAssigned && !!config.revocation_manuelle;
		var familleVal = isAssigned ? (config.famille_renouvellement || '') : '';

		var html = '';
		html += '<span class="psr-config-control" data-product-id="' + productId + '" data-variation-id="' + variationId + '">';
		html += '<select class="psr-group-select">' + groupOptions + '</select>';
		html += '<span class="psr-config-details" style="' + (isAssigned ? '' : 'display:none;') + '">';
		html += '<label class="psr-inline-label"><input type="checkbox" class="psr-instantane"' + (instantChecked ? ' checked' : '') + '> Activation instantanée</label>';
		html += '<label class="psr-inline-label"><input type="checkbox" class="psr-revocation"' + (revocChecked ? ' checked' : '') + '> Révocation manuelle requise</label>';
		html += '<input type="text" class="psr-famille" list="psr-familles-list" placeholder="Famille de renouvellement (optionnel)" value="' + escapeHtml(familleVal) + '">';
		html += '<button type="button" class="button button-small psr-save-product">Sauver</button>';
		if (isAssigned) {
			html += '<button type="button" class="button button-small psr-unassign-product" style="color:#d63638;">Retirer</button>';
		}
		html += '</span></span>';
		return html;
	}

	function escapeHtml(str) {
		return $('<div>').text(str || '').html();
	}

	// Reveal the config detail fields as soon as a real group is picked —
	// no point asking for "activation instantanée" etc. while still "Non classé".
	$(document).on('change', '.psr-group-select', function () {
		var $control = $(this).closest('.psr-config-control');
		var groupId = parseInt($(this).val(), 10);
		$control.find('.psr-config-details').toggle(groupId > 0);
	});

	// ── Produits : sauver / retirer (délégué, couvre simples + variations) ─

	$(document).on('click', '.psr-save-product', function () {
		var $control = $(this).closest('.psr-config-control');
		var groupId = parseInt($control.find('.psr-group-select').val(), 10);

		if (!groupId) {
			notice('Choisissez un groupe avant de sauver.', true);
			return;
		}

		var payload = {
			product_id: $control.data('product-id'),
			variation_id: $control.data('variation-id'),
			duration_group_id: groupId,
			type_ancre: $control.find('.psr-instantane').is(':checked') ? 'instantane' : 'code_differe',
			revocation_manuelle: $control.find('.psr-revocation').is(':checked') ? 1 : 0,
			famille_renouvellement: $control.find('.psr-famille').val().trim()
		};

		var $btn = $(this).prop('disabled', true);
		post('psr_save_product', 'save_product', payload)
			.done(function (r) {
				if (r.success) {
					notice(psr_admin.i18n.saved, false);

					// Make a newly-typed famille immediately suggestible for the
					// next product, without waiting for a page reload.
					if (payload.famille_renouvellement) {
						var $list = $('#psr-familles-list');
						var already = $list.find('option[value="' + payload.famille_renouvellement.replace(/"/g, '\\"') + '"]').length > 0;
						if (!already) {
							$list.append($('<option>').attr('value', payload.famille_renouvellement));
						}
					}

					// Re-render in "assigned" state so the Retirer button appears.
					var newControl = renderConfigControl(payload.product_id, payload.variation_id, {
						duration_group_id: payload.duration_group_id,
						type_ancre: payload.type_ancre,
						revocation_manuelle: payload.revocation_manuelle,
						famille_renouvellement: payload.famille_renouvellement
					});
					$control.replaceWith(newControl);
				} else {
					notice(r.data.message || psr_admin.i18n.error, true);
				}
			})
			.fail(function () { notice(psr_admin.i18n.error, true); })
			.always(function () { $btn.prop('disabled', false); });
	});

	$(document).on('click', '.psr-unassign-product', function () {
		if (!confirm(psr_admin.i18n.confirm_unassign)) {
			return;
		}
		var $control = $(this).closest('.psr-config-control');
		var productId = $control.data('product-id');
		var variationId = $control.data('variation-id');

		post('psr_unassign_product', 'unassign_product', { product_id: productId, variation_id: variationId })
			.done(function (r) {
				if (r.success) {
					notice(psr_admin.i18n.saved, false);
					$control.replaceWith(renderConfigControl(productId, variationId, null));
				} else {
					notice(r.data.message || psr_admin.i18n.error, true);
				}
			})
			.fail(function () { notice(psr_admin.i18n.error, true); });
	});

	// ── Produits variables : chargement des variations à la demande ───────

	$(document).on('click', '.psr-expand-variations', function () {
		var $btn = $(this);
		var $row = $btn.closest('.psr-product-row');
		var $container = $row.find('.psr-variations-container');
		var productId = $row.data('product-id');

		if ($container.is(':visible')) {
			$container.slideUp(150);
			return;
		}

		if ($container.data('loaded')) {
			$container.slideDown(150);
			return;
		}

		$btn.prop('disabled', true).text('…');
		post('psr_get_variations', 'get_variations', { product_id: productId })
			.done(function (r) {
				if (!r.success) {
					notice(r.data.message || psr_admin.i18n.error, true);
					return;
				}
				var html = '';
				r.data.variations.forEach(function (v) {
					html += '<div class="psr-variation-row">';
					html += '<span class="psr-variation-label">↳ ' + escapeHtml(v.label) + '</span>';
					html += renderConfigControl(productId, v.variation_id, v.config);
					html += '</div>';
				});
				$container.html(html).data('loaded', true).slideDown(150);
			})
			.fail(function () { notice(psr_admin.i18n.error, true); })
			.always(function () { $btn.prop('disabled', false).text('Variations'); });
	});

	// ── Recherche live ──────────────────────────────────────────────────

	$('#psr-product-search').on('input', function () {
		var term = $(this).val().toLowerCase().trim();
		$('.psr-product-row').each(function () {
			var match = $(this).data('title').toString().indexOf(term) !== -1;
			$(this).toggle(match);
		});
	});

	// ── Clé API ───────────────────────────────────────────────────────────

	$('#psr-regen-api-key').on('click', function () {
		if (!confirm(psr_admin.i18n.confirm_regen)) {
			return;
		}
		post('psr_regenerate_api_key', 'regenerate_api_key', {})
			.done(function (r) {
				if (r.success) {
					$('#psr-api-key-value').val(r.data.api_key);
					notice(psr_admin.i18n.saved, false);
				} else {
					notice(r.data.message || psr_admin.i18n.error, true);
				}
			})
			.fail(function () { notice(psr_admin.i18n.error, true); });
	});

	// ── Mises à jour ────────────────────────────────────────────────────

	$('#psr-check-update-btn').on('click', function () {
		var $btn = $(this).prop('disabled', true).text('Vérification…');
		var $result = $('#psr-update-result').hide().html('');

		post('psr_check_update', 'check_update', {})
			.done(function (r) {
				$result.show();
				if (!r.success) {
					$result.html('<div class="notice notice-error inline"><p>' + (r.data.message || psr_admin.i18n.error) + '</p></div>');
					return;
				}
				var d = r.data;
				if (!d.has_update) {
					$result.html('<div class="notice notice-success inline"><p>Presellia Renewals ' + d.current + ' est à jour.</p></div>');
				} else {
					$result.html(
						'<div class="notice notice-warning inline"><p>' +
						'Nouvelle version disponible : ' + d.latest + ' (installée : ' + d.current + ')<br>' +
						'<a href="' + d.update_url + '" class="button button-primary" style="margin-top:8px;">Installer la mise à jour</a> ' +
						'<a href="' + d.changelog_url + '" class="button" target="_blank" rel="noopener">Notes de version</a>' +
						'</p></div>'
					);
				}
			})
			.fail(function () {
				$result.show().html('<div class="notice notice-error inline"><p>' + psr_admin.i18n.error + '</p></div>');
			})
			.always(function () {
				$btn.prop('disabled', false).text('Vérifier les mises à jour maintenant');
			});
	});

}(jQuery));
