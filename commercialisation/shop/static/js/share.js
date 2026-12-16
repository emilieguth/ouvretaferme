class ShopShare {

	/**
	 * L'ordre des producteurs d'une boutique collective, par glisser-déposer. Motif de
	 * ProductVariant.initSort() (base/product/static/js/variant.js), sur une
	 * liste plate et rendue une seule fois.
	 *
	 * onrender repasse sur le même nœud après une navigation ajax qui le garde : le drapeau
	 * évite d'armer deux Sortable sur la même liste, qui enregistreraient deux fois.
	 */
	static initSort(node) {

		if(node.dataset.sortReady === '1') {
			return;
		}

		node.dataset.sortReady = '1';

		new Sortable(node, {
			handle: '.util-drag-handle',
			draggable: '[data-share-id]',
			ghostClass: 'util-drag-ghost',
			chosenClass: 'util-drag-chosen',
			forceFallback: true,
			fallbackOnBody: true,
			onEnd: e => {

				// Un lâcher à la place de départ n'a rien changé : pas d'écriture
				if(e.oldIndex === e.newIndex) {
					return;
				}

				ShopShare.saveSort(node);

			}
		});

	}

	static saveSort(node) {

		const ids = [];

		node.qsa('[data-share-id]', item => {

			ids.push(parseInt(item.dataset.shareId));

			// Le numéro du titre suit la place : il est le seul texte que l'ordre change
			item.qs('[data-share-position]').textContent = ids.length;

		});

		new Ajax.Query()
			.url('/shop/:doUpdatePositions')
			.body({
				id: node.dataset.shop,
				positions: JSON.stringify(ids)
			})
			.fetch();

	}

}
