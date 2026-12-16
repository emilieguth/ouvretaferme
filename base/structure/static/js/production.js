document.delegateEventListener('click', '.production-tiles-wrapper a[data-action="production-select"], .production-tiles-wrapper a[data-action="production-open"]', function(e) {
	StructureProduction.select(this);
});

document.delegateEventListener('change', '.production-tiles-wrapper input[data-action="production-add"]', function(e) {
	StructureProduction.add(this);
});

document.delegateEventListener('click', '.production-tiles-wrapper a[data-action="production-remove"]', function(e) {
	StructureProduction.remove(this);
});

document.delegateEventListener('change', '.production-domains .util-deck input[name^="fqn"]', function(e) {
	StructureProduction.summarize(this.firstParent('.util-deck'));
});

// Le navigateur refuse d'envoyer un formulaire dont un champ caché est invalide, sans rien dire : le
// détail qui le porte s'ouvre avant qu'il ne cherche à y amener le curseur.
document.addEventListener('invalid', function(e) {

	const detail = e.target.closest('.production-tiles-wrapper .production-detail:not(.selected)');

	if(detail !== null) {
		StructureProduction.select(detail.firstParent('.production-tiles-wrapper').qs('.production-tile[data-fqn="'+ detail.dataset.fqn +'"]'), false);
	}

}, true);

class StructureProduction {

	/**
	 * Choisit une tuile et montre son détail. Au téléphone, le détail peut être loin sous la tuile
	 * touchée : la page y descend et l'éclaire.
	 */
	static select(tile, reveal = true) {

		const wrapper = tile.firstParent('.production-tiles-wrapper');
		const fqn = tile.dataset.fqn;

		const detail = (fqn === undefined) ?
			wrapper.qs('.production-detail-add') :
			wrapper.qs('.production-detail[data-fqn="'+ fqn +'"]');

		wrapper.qsa('.production-tile.selected, .production-detail.selected', node => node.classList.remove('selected'));

		tile.classList.add('selected');
		detail.classList.add('selected');

		if(reveal && window.matchMedia('not all and (min-width: 768px)').matches) {
			detail.scrollIntoView({block: 'nearest', behavior: 'smooth'});
			MainJuiciness.flash(detail);
		}

	}

	static add(choice) {

		const wrapper = choice.firstParent('.production-tiles-wrapper');
		const fqn = choice.value;

		const template = document.createElement('template');
		template.innerHTML = wrapper.qs('template.production-spare').innerHTML.replaceAll('__fqn__', fqn);

		// Les id des champs sont tirés une fois pour le gabarit : chaque clone reçoit les siens, sans quoi
		// le libellé d'un atelier ajouté viserait le champ d'un autre.
		template.content.qsa('[id]', node => {

			const id = node.id +'-'+ fqn;

			template.content.qsa('label[for="'+ node.id +'"]', label => label.setAttribute('for', id));
			node.id = id;

		});

		const tile = template.content.qs('.production-tile');
		const detail = template.content.qs('.production-detail');

		const name = choice.firstParent('.util-choice').qs('span').textContent;
		const image = choice.firstParent('.util-choice').qs('img').getAttribute('src');

		tile.qs('.util-icon').insertAdjacentText('afterend', name);
		tile.qs('img').setAttribute('src', image);
		detail.qs('.production-detail-name').textContent = name;

		wrapper.qs('.production-tiles > .util-tile-link-add').insertAdjacentElement('beforebegin', tile);
		wrapper.qs('.production-detail-add').insertAdjacentElement('beforebegin', detail);

		choice.checked = false;
		choice.firstParent('.util-choice').classList.add('hide');

		this.select(tile);

	}

	static remove(button) {

		const wrapper = button.firstParent('.production-tiles-wrapper');
		const detail = button.firstParent('.production-detail');
		const fqn = detail.dataset.fqn;

		wrapper.qs('.production-tile[data-fqn="'+ fqn +'"]').remove();
		detail.remove();

		wrapper.qs('input[data-action="production-add"][value="'+ fqn +'"]', choice => choice.firstParent('.util-choice').classList.remove('hide'));

		this.select(wrapper.qs('.production-tiles > .production-tile'), false);

	}

	/**
	 * Replié, un domaine garde en vue ses ateliers cochés.
	 */
	static summarize(deck) {

		const summary = deck.qs('.util-deck-summary');

		summary.innerHTML = '';

		// Le choix se retrouve depuis sa case cochée, sans :has(), que Firefox 115 ESR refuse
		deck.qsa('.util-choice input:checked', input => {

			const choice = input.closest('.util-choice');
			const vignette = document.createElement('span');
			vignette.className = 'util-vignette';
			const image = choice.qs('img').cloneNode();
			image.className = 'util-logo-md';

			vignette.append(image, choice.qs('span').cloneNode(true));

			summary.append(vignette);

		});

	}

}
