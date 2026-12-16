/**
 * « Payé par » dans la saisie ouverte depuis un justificatif (lot 3, L3b) : le choix rebâtit la
 * contrepartie par le serveur, qui renvoie sa seule colonne.
 */
class ProofWriting {

	static changePayer(input) {

		const container = input.firstParent('#proof-paid-by');

		// « Un associé » demande son tiers, dont le compte courant se crée avec l'écriture (G3-16)
		container.qs('.proof-associate')?.classList.toggle('hide', input.value !== 'associate');
		container.qs('.proof-cashflow-payer')?.classList.toggle('hide', input.value !== 'cashflow');
		const isAssociate = container.dataset.associates.split(' ').includes(input.value);
		const wasAssociate = container.qs('.proof-paid-at').classList.contains('hide') === false;
		container.qs('.proof-paid-at').classList.toggle('hide', isAssociate === false);

		// En trésorerie, les dates de la grille suivent « Payé le » sous un associé, et reprennent en le quittant
		// celles que le serveur a rendues, qui sont la date de l'opération bancaire quand elle paie ; entre deux
		// autres payeurs, une date tapée à la main reste
		const paidAt = container.qs('[name="paidAt"]');

		if(isAssociate) {
			ProofWriting.applyPaidAt(paidAt);
		} else if(wasAssociate) {
			paidAt.value = paidAt.defaultValue;
			ProofWriting.resetDates(paidAt);
		}

		new Ajax.Query(container)
			.url(container.dataset.url)
			.method('post')
			.body({
				proof: container.dataset.proof,
				index: container.dataset.index,
				paidBy: input.value,
				// Le serveur rebâtit la ligne du payeur : revenue à « Un associé », elle reprend celui que son champ a gardé
				associate: container.qs('[name="associate['+ container.dataset.index +']"]')?.value ?? '',
			})
			.fetch();

	}

	// Le tiers de la ligne du payeur, désactivé sous « Un associé », suit l'associé choisi, croix comprise : `associate[<index>]` nomme cette ligne.
	// Son compte, que seul le serveur connaît, s'annonce dans la contrepartie. À l'engagement, cette ligne est celle
	// du fournisseur, et l'associé n'entre que dans le règlement. L'opération bancaire sans justificatif porte le même
	// champ sans « Payé par », et sans règlement.
	static applyAssociate(input, detail) {

		if(input.firstParent('#proof-paid-by')?.dataset.settlement) {
			return;
		}

		const index = input.dataset.autocompleteField.match(/\[(\d+)\]/)[1];
		const group = input.firstParent('.proof-associate');

		AutocompleteField.apply(qs('[data-third-party][data-associate][data-index="'+ index +'"]'), detail);

		new Ajax.Query(group)
			.url(group.dataset.url)
			.method('post')
			.body({
				index: index,
				financialYear: input.firstParent('form').qs('[name="financialYear"]').value,
				thirdParty: detail.value ?? '',
			})
			.fetch();

	}

	// En trésorerie, la charge payée par l'associé est datée du paiement : les lignes de la grille suivent « Payé le ».
	// À l'engagement, la grille reste à la date du justificatif, et seul le règlement prend « Payé le ».
	static applyPaidAt(input) {

		if(input.firstParent('#proof-paid-by').dataset.datesFollow === undefined) {
			return;
		}

		input.firstParent('form').qsa('#operation-create-list [name^="date["]', field => field.value = input.value);

	}

	static resetDates(input) {

		if(input.firstParent('#proof-paid-by').dataset.datesFollow === undefined) {
			return;
		}

		input.firstParent('form').qsa('#operation-create-list [name^="date["]', field => field.value = field.defaultValue);

	}

}

document.delegateEventListener('change', '#proof-paid-by [name="paidAt"]', function() {

	ProofWriting.applyPaidAt(this);

});

document.delegateEventListener('autocompleteSelect', '.proof-associate [data-autocomplete-field^="associate["]', function(e) {

	ProofWriting.applyAssociate(this, e.detail);

});

document.delegateEventListener('change', '#proof-paid-by [name="paidBy"]', function() {

	ProofWriting.changePayer(this);

});
