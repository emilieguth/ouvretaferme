/*
 * Les infobulles des graphiques des relevés de prix.
 *
 * Tout passe par la délégation sur `document` plutôt que par un accrochage nœud
 * par nœud : le rendu vient du serveur et la navigation est ajax, donc les barres
 * changent sans prévenir. Un `onrender` ferait le même travail, mais une exception
 * dedans avorte toute la boucle de parseRender et emporterait les autocomplétions
 * et les sélecteurs de dates de la même page.
 *
 * Le survol ne calcule rien : la barre porte déjà ses libellés en data-*, formatés
 * côté serveur. Le JS place et affiche.
 */
class QuotationChart {

	static line(className, text) {

		const node = document.createElement('div');

		node.className = className;
		node.textContent = text ?? '';

		return node;

	}

	static show(bar) {

		const chart = bar.closest('.quotation-chart');

		if(chart === null) {
			return;
		}

		const tooltip = chart.qs('.quotation-tooltip');

		if(tooltip === null) {
			return;
		}

		// Par nœuds et textContent, jamais par innerHTML : encode() protège l'attribut,
		// getAttribute() rend la valeur décodée, et innerHTML la relirait comme du
		// HTML — l'aller-retour annule la protection. Aujourd'hui ces trois valeurs
		// sont des nombres, mais un nom de cotation de groupe est saisi par un
		// utilisateur, et le jour où il atterrit ici la porte doit être déjà fermée.
		tooltip.replaceChildren(
			QuotationChart.line('quotation-tooltip-title', bar.getAttribute('data-range')),
			QuotationChart.line('quotation-tooltip-row', bar.getAttribute('data-count')),
			QuotationChart.line('quotation-tooltip-row', bar.getAttribute('data-share'))
		);

		// La position se lit sur l'écran et non sur le viewBox : le SVG est étiré à la
		// largeur du bloc, donc ses coordonnées internes ne sont pas des pixels.
		const box = bar.getBoundingClientRect();
		const frame = chart.getBoundingClientRect();

		tooltip.style.left = (box.left - frame.left + box.width / 2) + 'px';
		tooltip.style.top = (box.top - frame.top) + 'px';

		tooltip.classList.add('is-visible');
		bar.classList.add('is-hover');

	}

	static hide(bar) {

		bar.classList.remove('is-hover');

		const tooltip = bar.closest('.quotation-chart')?.qs('.quotation-tooltip');

		if(tooltip !== null && tooltip !== undefined) {
			tooltip.classList.remove('is-visible');
		}

	}

}

document.delegateEventListener('mouseover', '.quotation-chart-bar', function() {
	QuotationChart.show(this);
});

document.delegateEventListener('mouseout', '.quotation-chart-bar', function() {
	QuotationChart.hide(this);
});

/*
 * Le repli des hors-saison d'une filière.
 *
 * Les lignes sont déjà dans la page : la bascule ne demande rien au serveur, et
 * l'écran ne bouge pas sous le doigt. L'URL suit en remplacement et non en ajout :
 * ouvrir un repli n'est pas une page de plus dans l'historique.
 */
class QuotationFold {

	static toggle(button) {

		const folded = button.closest('.quotation-table').classList.toggle('is-folded');

		const url = new URL(location.href);
		const open = (url.searchParams.get('open') || '').split(',').filter(sector => sector !== '' && sector !== button.dataset.sector);

		if(folded === false) {
			open.push(button.dataset.sector);
		}

		if(open.length > 0) {
			url.searchParams.set('open', open.join(','));
		} else {
			url.searchParams.delete('open');
		}

		Lime.History.replaceState(url.toString());

	}

}

document.delegateEventListener('click', '.quotation-fold', function() {
	QuotationFold.toggle(this);
});
