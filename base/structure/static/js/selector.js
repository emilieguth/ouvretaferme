/*
 * Le sélecteur de structure, ouvert par le nom de la structure. Il vit hors de `structure.js` parce que le
 * constructeur de `SelectorUi` charge ce fichier partout où il rend, sans dépendre du gabarit de la page.
 */
// Le déclencheur est un lien sans adresse et sans `data-dropdown` : ce délégué charge la liste, puis
// l'ouvre, et `Lime.Dropdown` la referme.
document.delegateEventListener('click', '[data-structure-selector]', function(e) {

	e.preventDefault();

	StructureSelector.openSelector(this);

});

document.delegateEventListener('input', '.structure-selector-search input', function() {

	StructureSelector.filterSelector(this);

});

document.delegateEventListener('keydown', '.structure-selector-search input', function(e) {

	if(e.key === 'Enter') {
		e.preventDefault();
		this.closest('.structure-selector').qs('.dropdown-item-group-items > .dropdown-item:not(.hide)', node => node.click());
	}

});

document.delegateEventListener('dropdownBeforeShow', '[data-dropdown-id="structure-selector"]', function(e) {

	e.detail.list.style.minWidth = '';

});

// Au doigt, la liste passe en plein écran et le clavier en couvrirait la moitié avant qu'on ait vu
// ce qu'elle porte.
//
// La largeur est tenue à celle de l'ouverture : la liste n'a que celle de son contenu, et une recherche
// qui en masque une partie la ferait rétrécir sous le doigt, hors du centre où `Lime.Dropdown` l'a posée.
document.delegateEventListener('dropdownAfterShow', '[data-dropdown-id="structure-selector"]', function(e) {

	e.detail.list.style.minWidth = e.detail.list.getBoundingClientRect().width +'px';

	if(isTouch() === false) {
		e.detail.list.qs('.structure-selector-search input', node => node.focus());
	}

});

class StructureSelector {

	/**
	 * La liste est chargée une fois par univers : l'adresse de chaque entrée suit celui de l'écran, qu'une
	 * navigation ajax change sans redessiner la barre. `Lime.Dropdown` place la liste d'après sa taille au
	 * moment où il l'ouvre, d'où l'ouverture après l'arrivée du contenu.
	 */
	static openSelector(button) {

		if(Lime.Dropdown.isOpen(button)) {
			return;
		}

		const list = qs('[data-dropdown-id="structure-selector-list"]');
		const url = this.withSelectorSection(button);

		if(list.dataset.structureSelectorLoaded === url) {
			Lime.Dropdown.open(button, 'bottom-start');
			return;
		}

		new Ajax.Query(button)
			.method('get')
			.url(url)
			.fetch()
			.then(() => {
				list.dataset.structureSelectorLoaded = url;
				Lime.Dropdown.open(button, 'bottom-start');
			});

	}

	/**
	 * L'univers de l'écran se lit dans body[data-template] (« structure-production »…), parmi ceux que le
	 * déclencheur porte, les seuls que la page accepte ; « structure-section-production », posé au survol
	 * d'un univers, n'y ressemble pas.
	 */
	static withSelectorSection(button) {

		const url = button.dataset.structureSelector;
		const templates = document.body.dataset.template.split(' ');
		const section = button.dataset.structureSections.split(' ').find(section => templates.includes('structure-'+ section));

		return (section === undefined) ? url : url +'&section='+ section;

	}

	/**
	 * Au-delà de dix structures, les entrées sont rangées dans deux replis. Chercher les ouvre et masque
	 * les récentes, qui montreraient deux fois une même structure ; un repli dont aucune structure ne
	 * répond disparaît, et quand plus aucun ne reste, la liste le dit.
	 */
	static filterSelector(field) {

		const list = field.closest('.structure-selector');
		const search = this.normalizeSearch(field.value);

		let found = false;

		list.qsa('.dropdown-item-group-items', items => {

			const group = items.previousElementSibling;

			let count = 0;

			items.qsa('.dropdown-item', node => {

				const match = this.normalizeSearch(node.textContent).includes(search);

				node.classList.toggle('hide', match === false);

				if(match) {
					count++;
				}

			});

			group.classList.toggle('dropdown-item-group-open', search !== '');
			group.classList.toggle('hide', count === 0);
			group.qs('.util-omnibox-group-count', node => node.textContent = count);
			items.classList.toggle('hide', count === 0);

			if(count > 0) {
				found = true;
			}

		});

		list.qs('.structure-selector-recent', node => node.classList.toggle('hide', search !== ''));
		list.qs('.structure-selector-empty', node => node.classList.toggle('hide', found));

	}

	static normalizeSearch(value) {
		return value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
	}

}
