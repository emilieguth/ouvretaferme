class CatalogShopVariant {

	static open(familyId) {

		qs('#shop-family-sheet-' + familyId, sheet => {

			sheet.hidden = false;

			if(sheet.classList.contains('shop-family-sheet-embed')) {
				CatalogShopVariant.placeEmbed(familyId, sheet);
			} else {
				document.body.classList.add('shop-family-sheet-open');
			}

		});

	}

	// Une boutique intégrée agrandit son iframe à la hauteur de tout son contenu (Shop.embed()) :
	// l'écran de l'iframe est donc la page entière, et une feuille fixe s'y posait tout en bas, loin
	// de la carte touchée. Le panneau s'ouvre à la hauteur de la carte, remonté si besoin pour ne
	// pas dépasser la fin de la page, que l'iframe ne montrerait pas.
	static placeEmbed(familyId, sheet) {

		const card = qs('#shop-family-' + familyId);
		const panel = sheet.qs('.shop-family-sheet-panel');

		const cardTop = card.getBoundingClientRect().top - sheet.getBoundingClientRect().top;
		const room = sheet.offsetHeight - panel.offsetHeight;

		panel.style.top = Math.max(0, Math.min(cardTop, room)) + 'px';

	}

	static close(familyId) {

		qs('#shop-family-sheet-' + familyId, sheet => {
			sheet.hidden = true;
			document.body.classList.remove('shop-family-sheet-open');
		});

	}

	static refresh(familyId) {

		const card = qs('#shop-family-' + familyId);
		const sheet = qs('#shop-family-sheet-' + familyId);

		if(card === null || sheet === null) {
			return;
		}

		// Des formats, et non des quantités : une famille peut vendre à la botte et au kilo, et
		// « 5 » y additionnerait 3 bottes et 2 kg sous une unité qui n'existe pas. Le montant, lui,
		// s'additionne sans difficulté.
		let formats = 0;
		let amount = 0;

		sheet.qsa('.shop-family-row', row => {

			const value = row.qs('[data-field="number"]');

			if(value === null) {
				return;
			}

			const rowNumber = parseFloat(value.dataset.number);

			if(isNaN(rowNumber) || rowNumber <= 0) {
				return;
			}

			formats++;
			amount += Math.round(rowNumber * BasketManage.getUnitPrice(row, rowNumber) * 100) / 100;

		});

		// Un choix en cours se voit au bouton, qui devient l'action principale de la carte et
		// porte le compte : rien d'autre sur la carte ne dit ce qui est pris.
		card.qs('.shop-family-open', node => {
			node.qs('.shop-family-open-label').innerHTML = (formats > 0) ? node.dataset.labelEdit : node.dataset.labelOpen;
			node.qs('.shop-family-open-count', count => {
				count.innerHTML = formats;
				count.hidden = (formats === 0);
			});
			node.classList.toggle('btn-primary', formats > 0);
			node.classList.toggle('btn-outline-primary', formats === 0);
		});

		sheet.qs('[data-field="family-total"]', node => {
			node.innerHTML = (formats > 0) ? BasketManage.formatPrice(amount) : '';
		});

		// Reposé à chaque passage : BasketManage.calculateTotal() remet `data-has` à zéro sur toutes
		// les `.shop-product` de la page, et la carte de famille, qui n'a pas de `data-id`, n'y est
		// jamais rendue. Dix-neuf thèmes sur vingt portent une règle sur cet attribut.
		card.dataset.has = (formats > 0) ? 1 : 0;

	}

	static refreshAll() {
		qsa('.shop-product-family', card => CatalogShopVariant.refresh(card.dataset.family));
	}

}

/**
 * capture à false, et ce n'est pas un détail : Node.prototype.delegateEventListener écoute en
 * capture par défaut (lime.js:659), donc sans cet argument le recompte passerait avant le onclick
 * du sélecteur et lirait la quantité d'avant le clic.
 */
document.delegateEventListener('click', '.shop-product-number a', function() {
	CatalogShopVariant.refreshAll();
}, {capture: false});

document.delegateEventListener('change', '.shop-product-number input', function() {
	CatalogShopVariant.refreshAll();
}, {capture: false});

document.addEventListener('navigation.wakeup', function() {

	if(qs('.shop-product-family') === null) {
		return;
	}

	CatalogShopVariant.refreshAll();

});
