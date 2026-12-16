class TaxReturnAssociate {

	// Le lien sous la ligne 5 de la page 1 ouvre l'onglet de la 2139-Ter sur le cadre F (R94)
	static showShares(target) {

		qs('#tax-return-sheets .tab-item[data-tab="'+ target.dataset.tab +'"]', node => Lime.Tab.select(node));
		qs('#tax-return-shares', node => node.scrollIntoView({block: 'start'}));

	}

	// Les champs de l'autre type restent dans le formulaire, masqués : le serveur les vide au build
	static changeType(target) {

		const form = target.firstParent('form');

		form.classList.toggle('tax-return-associate-natural', target.value === 'natural');
		form.classList.toggle('tax-return-associate-legal', target.value === 'legal');

		// Un tiers choisi avant le type, depuis une proposition notamment, nomme aussi la personne morale
		if(target.value === 'legal') {
			TaxReturnAssociate.fillLegalName(form);
		}

	}

	static fillLegalName(form) {

		// Le dernier champ, celui que retient PHP : vider l'autocomplete en ajoute un sans retirer le précédent (form.js, AutocompleteField.apply)
		const value = Array.from(form.querySelectorAll('[name="thirdParty"]')).pop();
		const legalName = form.qs('[name="legalName"]');

		if(value !== undefined && value.value !== '' && legalName.value === '') {
			legalName.value = form.qs('[data-autocomplete-field="thirdParty"]').value;
		}

	}

	// « Né le » ou « Née le » selon le titre, sans requête
	static changeTitle(target) {
		target.firstParent('form').classList.toggle('tax-return-associate-mrs', target.value === 'mrs');
	}

	// Le département de naissance n'a de sens que pour une naissance en France
	static changeBirthCountry(target) {

		const form = target.firstParent('form');
		const france = form.dataset.france.split(' ');

		form.classList.toggle('tax-return-associate-france', france.includes(target.value));

	}

	/* W9, direction B : choisir un tiers montre ses comptes courants sans passer par le serveur, et ne
	   remplit que la dénomination d'une personne morale encore vide. Le nom d'une personne physique ne
	   se déduit pas du nom d'un tiers, qui mêle souvent nom et prénom dans un ordre quelconque. */
	static selectThirdParty(input, detail) {

		const form = input.firstParent('form');
		const info = form.qs('[data-third-party-info]');

		// La croix du champ passe aussi par ici, avec une valeur vide
		if(detail.value === '') {
			info.classList.add('hide');
			return;
		}

		const template = form.qs('[data-third-party-accounts="'+ detail.value +'"]') || form.qs('[data-third-party-accounts="none"]');

		info.innerHTML = template.innerHTML;
		info.classList.remove('hide');

		if(form.classList.contains('tax-return-associate-legal')) {

			const legalName = form.qs('[name="legalName"]');

			if(legalName.value === '') {
				legalName.value = detail.itemText;
			}

		}

	}

	/* W5 : les droits dans les bénéfices suivent la part du capital tant qu'ils n'ont pas été saisis à
	   part, c'est-à-dire tant qu'ils valent ce que valait la part du capital avant la frappe. */
	static followCapitalShare(input) {

		const form = input.firstParent('form');
		const profitShare = form.qs('[name="profitShare"]');

		if(
			profitShare.value === '' ||
			profitShare.value === (input.dataset.previous ?? input.defaultValue)
		) {
			profitShare.value = input.value;
		}

		input.dataset.previous = input.value;

	}

}

document.delegateEventListener('autocompleteSelect', '#tax-return-associate-form [data-autocomplete-field="thirdParty"]', function(e) {
	TaxReturnAssociate.selectThirdParty(this, e.detail);
});

document.delegateEventListener('input', '#tax-return-associate-form [name="capitalShare"]', function() {
	TaxReturnAssociate.followCapitalShare(this);
});
