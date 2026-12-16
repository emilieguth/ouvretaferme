/**
 * Le pied du panneau de composition (chantier paniers, lot L1) : la jauge de valeur du bon, mise à
 * jour à chaque geste.
 *
 * `SellingStall.refresh()` calcule le total du bon et l'écrit dans `#items-submit-price`, puis
 * appelle `update()` : le calcul de la barre est celui de `CompositionLib::getGauge()`, avec
 * l'échelle que le pied transmet en attribut, pour que le rendu initial du serveur et celui d'ici
 * coïncident.
 */
class SellingComposition {

	// Appelée par `SellingStall.refresh()` seulement quand le pied existe : ce fichier n'est chargé
	// qu'avec le panneau de composition, et la classe n'existe pas ailleurs
	static update(amount) {

		const footer = qs('.items-submit-composition');

		this.updateGauge(footer, amount);

	}

	static updateGauge(footer, amount) {

		const variation = footer.qs('[data-composition-variation]');
		const price = parseFloat(footer.dataset.price);

		// Sans prix de vente, il n'y a ni barre ni écart
		if(isNaN(price) || price <= 0) {
			return;
		}

		const top = price * parseFloat(footer.dataset.scale);

		// Un total négatif, que le pavé atteint par ±, vide la barre : une largeur négative serait ignorée
		footer.qs('[data-composition-gauge-inside]').style.width = (100 * Math.max(0, Math.min(amount, price)) / top) +'%';
		footer.qs('.composition-gauge-over').style.width = (100 * Math.max(0, Math.min(amount, top) - price) / top) +'%';

		if(amount > 0) {

			const percent = Math.round(100 * (amount / price - 1));

			if(percent > 0) {
				variation.innerHTML = '+'+ percent +'\u00a0%';
			} else if(percent < 0) {
				variation.innerHTML = '-'+ Math.abs(percent) +'\u00a0%';
			} else {
				variation.innerHTML = '=';
			}

			// L'écart nul prend le châssis nu, comme au rendu du serveur (`CompositionUi::getVariation()`)
			variation.classList.toggle('util-variation-neutral', percent !== 0);
			variation.classList.remove('hide');

		} else {
			variation.classList.add('hide');
		}

	}

	/**
	 * Les cases de retour d'une composition neuve regardent les compositions d'avant la date du formulaire, et
	 * « Repartir de » celles d'autour : une date changée les fait refaire par le serveur, avec le filtre des produits
	 * composés que les cases règlent (retour du 2026-12-06). Une composition déjà posée garde la date du chargement.
	 * Une grille chargée sans composition précédente n'a pas de colonne de retour, et une autre date ne la fait pas
	 * paraitre : « Repartir de » recharge le panneau à la date du champ.
	 */
	static refreshDate(deliveredAt) {

		const form = qs('#panel-sale-create form');

		// Une date changée deux fois aussitôt refait deux fois l'écran, et seule la dernière réponse compte
		// (`SellingStall.Latest`). La classe se pose au premier appel : stall.js peut se charger après ce fichier
		this.DateQuery ??= class extends SellingStall.Latest {
			static last = 0;
		};

		let url = '/selling/sale:getCompositionDate'
			.setArgument('structure', form.qs('[name="structure"]').value)
			.setArgument('compositionOf', form.qs('[name="compositionOf"]').value)
			.setArgument('deliveredAt', deliveredAt);

		// Ouverte depuis un catalogue, la composition le garde sur les liens de « Repartir de »
		const catalog = form.qs('[name="catalogs[]"]');

		if(catalog !== null && catalog.disabled === false) {
			url = url.setArgument('catalog', catalog.value);
		}

		new this.DateQuery()
			.url(url)
			.method('get')
			.fetch();

	}

}

/**
 * Le panneau de choix des paniers de l'ardoise : le lien de téléchargement suit les cases cochées.
 *
 * Tout se borne à `#panel-composition-slate`, pour ne rien toucher d'un autre panneau resté ouvert.
 * `CheckboxField.all()` coche sans émettre `change` : la case de tête passe `update` en rappel, et
 * seules les cases cochées une à une passent par l'écouteur ci-dessous.
 *
 * Un lien inactif prend la classe `disabled` : c'est elle seule qui bloque le clic sur un `.btn`.
 * Entrée sur le lien encore sélectionné part sans aucune case, et le serveur répond par un refus.
 */
class SellingCompositionSlate {

	static update() {

		const panel = qs('#panel-composition-slate');
		const boxes = Array.from(panel.qsa('[name="sales[]"]'));
		const ids = boxes.filter(box => box.checked).map(box => box.value);

		const link = panel.qs('.panel-footer a.btn');
		const url = link.getAttribute('href').split('?')[0];

		link.classList.toggle('disabled', ids.length === 0);
		link.setAttribute('href', url + ((ids.length > 0) ? '?'+ ids.map(id => 'sales[]='+ id).join('&') : ''));

		const all = panel.qs('.util-table-head input[type="checkbox"]');

		all.checked = (ids.length === boxes.length);
		all.indeterminate = (ids.length > 0 && ids.length < boxes.length);

	}

}


document.delegateEventListener('change', '#panel-composition-slate [name="sales[]"]', () => SellingCompositionSlate.update());

// « Repartir de » recharge le panneau à la date du champ, même changée après l'ouverture du panneau ; le
// menu d'une composition posée ne se refait qu'à la reprise (retour du 2026-12-06)
document.delegateEventListener('change', ':is(#panel-sale-create, #panel-sale-update) [name="deliveredAt"]', e => {

	if(e.delegateTarget.value === '') {
		return;
	}

	qsa('[data-composition-restart] a[href]', link => link.setAttribute('href', link.getAttribute('href').setArgument('deliveredAt', e.delegateTarget.value)));

	if(e.delegateTarget.closest('#panel-sale-create')) {
		SellingComposition.refreshDate(e.delegateTarget.value);
	}

});
