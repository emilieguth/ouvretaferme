class TaxReturnControl {

	// L'état du deck des cases à renseigner, par liasse : chaque saisie remplace tout #tax-return-controls, et
	// le deck qu'on a ouvert ou fermé doit le rester (décidé le 27/09/2026)
	static toFillOpen = {};

	// Une ligne des contrôles mène à sa case (R115) : la case est dans un onglet peut-être masqué, que le
	// lien d'ancre seul n'ouvrirait pas
	static go(target, event) {

		event.preventDefault();

		// Depuis le panneau de dépôt, la case est sous le panneau : il se ferme d'abord, et la couche retirée
		// remet le défilement qu'elle avait gardé après son history.go(-1) (Lime.History.removeLayer()), donc
		// la case ne s'atteint qu'une fois la promesse de popLayer() tenue.
		// Un panneau ouvert par son adresse (contexte new) n'a pas la liasse sous lui, et le fermer reviendrait
		// à la page d'avant, qui peut être celle d'un autre exercice : on navigue vers la liasse, comme depuis la
		// page d'envoi aux impôts, qui ne la porte pas non plus
		const panel = target.closest('.panel');

		if(panel === null && document.getElementById('tax-return-sheets') !== null) {
			this.show(target);
		} else if(panel !== null && panel.dataset.context === 'layer') {
			Promise.resolve(Lime.History.popLayer(panel)).then(() => this.show(target));
		} else {
			new Ajax.Navigation()
				.url(target.dataset.url)
				.fetch()
				.then(() => this.show(target));
		}

	}

	static show(target) {

		if(target.dataset.tab !== undefined) {
			qs('#tax-return-sheets .tab-item[data-tab="'+ target.dataset.tab +'"]', node => Lime.Tab.select(node));
		}
		// Une cible plus haute que la fenêtre se lit depuis son titre, que le centrage ferait sortir par le haut
		qs(target.getAttribute('href'), node => {
			node.scrollIntoView({block: (node.getBoundingClientRect().height > window.innerHeight) ? 'start' : 'center'});
			MainJuiciness.flash(node);
		});

	}

	static toggle(head) {

		const deck = head.closest('.util-deck');

		deck.classList.toggle('util-deck-open');
		this.toFillOpen[location.pathname] = deck.classList.contains('util-deck-open');

	}

	static restore(deck) {

		const isOpen = this.toFillOpen[location.pathname];

		if(isOpen !== undefined) {
			deck.classList.toggle('util-deck-open', isOpen);
		}

	}

}
