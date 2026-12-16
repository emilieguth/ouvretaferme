/*
 * La bascule de `util-deck-tabs` : la barre d'onglets d'un `util-deck` ou d'un `util-deck-slot` ouverte montre
 * un seul de ses étages, le `util-deck-fold` qui porte le même `data-panel` que l'onglet.
 *
 * Chaque écran appelle ce geste de son propre clic (`MainDeckTabs.select(this)`) et garde ce qui lui revient
 * après, comme l'adresse ou un décompte : aucun délégué n'est posé sur `document`.
 */
class MainDeckTabs {

	static show(deck, panel) {

		deck.qsa(':scope > .util-deck-tabs > [data-panel], :scope > .util-deck-fold[data-panel]', node => node.classList.toggle('is-selected', node.dataset.panel === panel));

		// Une barre qui défile, quand ses mots ne tiennent plus côte à côte, amène l'onglet ouvert dans la vue
		deck.qs(':scope > .util-deck-tabs > .util-deck-tab.is-selected', tab => Lime.Tab.reveal([tab]));

	}

	// La livraison dépliée dans une liste est un `util-deck-slot`, qui n'a pas la classe `util-deck`.
	static select(tab) {

		this.show(tab.closest('.util-deck, .util-deck-slot'), tab.dataset.panel);

	}

}
