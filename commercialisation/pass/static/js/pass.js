/**
 * Les panneaux d'ajout d'un abonné (`PassUi::create()`) : la première livraison choisie montre son nombre de
 * livraisons et, sur une liste de dates, propose son prix au prorata ; un mode de règlement demande sa date, et ne
 * règle que la 1re échéance d'un abonnement en plusieurs fois. Le champ « Règlement » est rendu par le serveur, qui
 * découpe les échéances comme la souscription les écrira (`refreshPayments()`).
 */
class PassCreate {

	// Sur une liste de dates, la première livraison choisie propose son prix au prorata, qui remplace celui tapé
	static changeStart(form) {

		const select = form.qs('select[name="startAt"]');

		form.qsa('[data-start]', node => node.classList.toggle('hide', node.dataset.start !== select.value));

		const price = form.qs('input[name="price"][type="number"]');
		const chosen = form.qs('[data-start="'+ select.value +'"]');

		if(price !== null && chosen !== null) {
			price.value = chosen.dataset.price;
		}

	}

	static render(form) {

		// Une offre réglée par la cagnotte n'a ni mode, ni date, ni échéances (`PassUi::getCommonFields()`)
		if(form.qs('select[name="payments"]') === null) {
			return;
		}

		const method = (form.qs('select[name="method"]').value !== '');

		form.qs('.pass-create-paid').classList.toggle('hide', method === false);

		const several = (parseInt(form.qs('select[name="payments"]').value) > 1);

		form.qs('.pass-create-once').classList.toggle('hide', several);
		form.qs('.pass-create-several').classList.toggle('hide', several === false);

	}

	static refreshPayments(form) {

		const start = form.qs('[name="startAt"]');
		const from = form.qs('[name="from"]');
		// Une offre réglée par la cagnotte n'a pas d'échéances : la réponse redit la part de chaque livraison
		const payments = form.qs('select[name="payments"]');

		new Ajax.Query(form)
			.url('/pass/pass:payments')
			.body({
				offer: form.qs('[name="offer"]').value,
				from: (from === null) ? '' : from.value,
				startAt: (start === null) ? '' : start.value,
				price: form.qs('[name="price"]').value,
				payments: (payments === null) ? 1 : payments.value,
				// Le champ des clients reste quand tous sont retirés, à la différence de leurs `customers[]`
				collection: (form.qs('[data-autocomplete-field="customers[]"]') !== null) ? 1 : 0
			})
			.fetch()
			.then(() => PassCreate.render(form));

	}

}

document.delegateEventListener('change', 'form.pass-create select', function(e) {

	if(this.name === 'startAt') {
		PassCreate.changeStart(this.form);
	}

	PassCreate.render(this.form);

	if(['startAt', 'payments'].includes(this.name)) {
		PassCreate.refreshPayments(this.form);
	}

});

document.delegateEventListener('change', 'form.pass-create input[name="price"]', function(e) {
	PassCreate.refreshPayments(this.form);
});

// « Décaler une livraison », « Annuler une livraison », « Résilier l'abonnement » et « Annuler un règlement » : seul le
// bloc de la livraison ou du règlement choisi se montre, et seuls ses champs partent avec le formulaire.
document.delegateEventListener('change', 'form.pass-move select[name="id"], form.pass-delivery-cancel select[name="id"], form.pass-cancel select[name="end"], form.pass-cancel-payment select[name="payment"]', function(e) {

	const key = (this.name === 'id') ? 'delivery' : this.name;

	this.form.qsa('[data-'+ key +']', node => {

		const chosen = (node.dataset[key] === this.value);

		node.classList.toggle('hide', chosen === false);
		node.qsa('select, input', field => field.disabled = (chosen === false));

	});

});

/**
 * Retrouver un abonné par son nom, dans la liste d'une date et dans la console (`DeliveryUi::getSearch()`) : les
 * lignes qui ne répondent pas se masquent, un groupe replié qui en garde s'ouvre, un groupe ou une offre compte ses
 * lignes visibles, et celui qui n'en garde aucune se masque. La saisie va dans l'adresse, que le rechargement d'un calque
 * après « Marquer livrée » relit, et le serveur la rend dans le champ.
 */
class PassSearch {

	static filter(input) {

		const scope = input.closest('.pass-search-scope');
		const search = input.value.toFqn();

		let found = 0;

		scope.qsa('td.util-list-subject', cell => {

			const match = (search === '' || cell.qs('a').textContent.toFqn().includes(search));

			cell.closest('tr').classList.toggle('hide', match === false);
			found += match ? 1 : 0;

		});

		scope.qsa('tbody.tbody-group-head', group => {

			const visible = group.nextElementSibling.qsa('tr:not(.hide)').length;
			const counter = group.qs('.util-counter');

			counter.textContent = (search === '') ? counter.dataset.total : visible;

			group.classList.toggle('hide', visible === 0);
			group.classList.toggle('tbody-group-open', (search === '') ? (group.dataset.open === '1') : visible > 0);

		});

		scope.qsa('.pass-search-offer', offer => {

			const visible = offer.qsa('tbody tr:not(.hide)').length;
			const counter = offer.qs('.pass-search-count');

			if(counter !== null) {
				counter.textContent = (search === '') ? counter.dataset.total : visible;
			}

			offer.classList.toggle('hide', search !== '' && visible === 0);

		});

		// Sans ligne, l'en-tête d'un tableau reste seul au bureau, sous le message
		scope.qsa('table', table => table.classList.toggle('hide', found === 0));
		scope.qs('.pass-search-empty').classList.toggle('hide', found > 0);

	}

}

document.delegateEventListener('input', '.pass-search input', function() {

	PassSearch.filter(this);

	if(this.value === '') {
		history.removeArgument('search');
	} else {
		history.updateArgument('search', this.value, 'replace');
	}

});
