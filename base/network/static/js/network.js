// « Créer une ferme » au bout du champ « Ferme » d'une nouvelle personne ouvre « Nouvelle ferme » sous le champ, au nom
// tapé, et la ferme naît avec la personne à ce nom (`network\Person::properties()`). Choisir une ferme le referme.
document.delegateEventListener('autocompleteSelect', '[data-autocomplete-id="network-person-producer"]', function(e) {

	const creating = (e.detail.value === 'new');

	// Un fieldset désactivé ne poste pas ses champs.
	this.firstParent('form').qs('[data-ref="network-producer-new"]', node => {

		node.classList.toggle('hide', creating === false);
		node.disabled = (creating === false);

		if(creating) {
			node.qs('[name="producerName"]', field => field.value = e.detail.itemText);
		}

	});

});

// Le même geste dans « Ajouter une ferme » ouvre « Nouvelle ferme », au nom tapé, liée à la personne : une ferme qu'on
// ajoute à une personne déjà là prend son code postal et son pays.
document.delegateEventListener('autocompleteSelect', '[data-autocomplete-id="network-producer-person-producer"]', function(e) {

	if(e.detail.value !== 'new') {
		return;
	}

	new Ajax.Navigation()
		.url('/network/producer:create?community=' + this.dataset.community + '&person=' + this.dataset.person + '&name=' + encodeURIComponent(e.detail.itemText))
		.fetch();

});
