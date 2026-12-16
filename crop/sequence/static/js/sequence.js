document.delegateEventListener('change', '[data-action="sequence-use-change"] input', function(e) {

	const fieldWidth = this.firstParent('form').qsa('[data-wrapper="bedWidth"], [data-wrapper="alleyWidth"]');

	switch(this.value) {

		case 'bed' :
			fieldWidth.forEach(node => node.style.display = '');
			break;

		case 'block' :
			fieldWidth.forEach(node => {
				node.qs('input').value = '';
				node.style.display = 'none';
			});
			break;

	}

});

document.delegateEventListener('change', '[data-action="sequence-cycle-change"] input', function(e) {

	const lifetime = qs('#sequence-write-perennial-lifetime');

	if(this.value === 'perennial') {
		lifetime.style.display = '';
		lifetime.qs('input').value = ''
	} else {
		lifetime.style.display = 'none';
	}

	// Une production ajoutée dans Créer l'itinéraire se rend sur le cycle choisi (Series.queryPlant())
	const list = this.firstParent('form').qs('#series-create-plant-list');

	if(list !== null) {
		list.dataset.cycle = this.value;
	}

});

// L'espèce choisie dans « Nouvel itinéraire » ouvre le panneau de création sur elle (SequenceUi::createFrom())
document.delegateEventListener('autocompleteSelect', '#sequence-create-from', function(e) {

	if(e.detail.value === '') {
		return;
	}

	new Ajax.Query(e.detail.input)
		.method('get')
		.url('/sequence/sequence:create?'+ new URLSearchParams({structure: this.dataset.structure, plant: e.detail.value}).toString())
		.fetch();

});