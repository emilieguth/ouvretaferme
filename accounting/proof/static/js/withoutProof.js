/**
 * Le groupe « Sans justificatif » de l'attribution d'une opération bancaire (R-63) et de la
 * modification d'une ligne de caisse marquée (R-87). À la banque, choisir un traitement, puis un compte
 * au premier, remplit la grille par le serveur, comme une trame : la colonne posée porte data-pattern,
 * ce qui la rend remplaçable par un autre choix ou par une trame.
 */
class ProofWithoutProof {

	static change(input) {

		const container = input.firstParent('#proof-without');
		const treatment = container.qs('[name="missingTreatment"]:checked');

		if(treatment === null) {
			return;
		}

		const account = container.qs('#proof-without-account');

		if(account !== null) {
			account.classList.toggle('hide', treatment.value !== 'not-charge');
		}

		const chosen = container.qs('[name="missingAccount"]:checked');

		// « Un associé » demande son tiers, dont le compte courant se crée avec l'écriture (G3-16)
		container.qs('.proof-associate')?.classList.toggle('hide', treatment.value !== 'not-charge' || chosen === null || chosen.value !== 'associate');

		const body = {
			missingTreatment: treatment.value,
			missingAccount: chosen !== null ? chosen.value : '',
			// Revenue à « Un associé », la ligne de l'associé reprend celui que son champ a gardé
			associate: container.qs('[name="associate[0]"]')?.value ?? '',
		};

		const updated = qs('#operation-update-list [name="id[0]"]');

		if(updated !== null) {

			// À l'édition, l'écriture liée à l'opération bancaire ne se retire pas : le traitement la
			// réécrit en place, sous le même identifiant (R-98b).
			body.operation = updated.value;

		} else {

			// Toutes les colonnes cèdent la place : le traitement décide de l'écriture entière, et ce qui
			// avait été saisi avant n'a plus de sens pour lui.
			body.patternRemove = Array.from(qsa('#operation-create-list .operation-create[data-index]'))
				.map((column) => column.dataset.index)
				.join(',');

		}

		// Une route d'écriture lit l'opération dans le corps de la requête, pas dans l'URL : ses
		// paramètres y sont recopiés, comme le fait JournalPattern.apply().
		new URLSearchParams(container.dataset.url.split('?')[1] ?? '').forEach((value, key) => body[key] = value);

		new Ajax.Query(container)
			.url(container.dataset.url)
			.method('post')
			.body(body)
			.fetch();

	}

	/**
	 * À la ligne de caisse, le traitement change les champs eux-mêmes (le compte associé à la place
	 * du compte de charge, le montant sans TVA) : le serveur redessine le conteneur du traitement, et
	 * laisse en place la date et le libellé tapés.
	 */
	static changeCash(input) {

		const container = input.firstParent('#cash-treatment');
		const form = new FormData(input.firstParent('form'));

		const url = new URL(container.dataset.url, location.href);
		url.searchParams.append('missingTreatment', input.value);
		url.searchParams.append('accountNumber', form.getAll('accountNumber').pop() ?? '');

		ProofWithoutProof.appendCashTyped(url, form);

		new Ajax.Query(container)
			.url(url)
			.method('get')
			.fetch();

	}

	/**
	 * Le traitement et son cumul se décident sur ce qui est tapé et pas encore enregistré (R-100b, R-88).
	 * Le champ du compte peut garder l'ancienne valeur à côté de la nouvelle : c'est la dernière que PHP
	 * lit au POST, d'où le `pop()` de `changeCash()`.
	 */
	static appendCashTyped(url, form) {

		['date', 'amountIncludingVat'].forEach((name) => {
			if(form.has(name)) {
				url.searchParams.append(name, form.get(name));
			}
		});

	}

	/**
	 * Un autre compte choisi sur une ligne marquée fait apparaître ou disparaître le choix, sans toucher
	 * au reste du panneau : le serveur dit si ce compte reçoit un traitement (R-100b). Le traitement déjà
	 * coché voyage avec le compte, pour rester coché si le choix demeure.
	 */
	static changeCashAccount(accountNumber) {

		const wrapper = qs('#cash-without-proof');

		if(wrapper === null) {
			return;
		}

		const url = new URL(wrapper.dataset.url, location.href);
		url.searchParams.append('accountNumber', accountNumber);

		const treatment = wrapper.qs('[name="isWithoutProof"]:checked');

		if(treatment !== null) {
			url.searchParams.append('missingTreatment', treatment.value);
		}

		ProofWithoutProof.appendCashTyped(url, new FormData(wrapper.firstParent('form')));

		new Ajax.Query(wrapper)
			.url(url)
			.method('get')
			.fetch();

	}

}

document.delegateEventListener('autocompleteSelect', '#panel-cash-update [data-wrapper="accountNumber"] [data-autocomplete-field="accountNumber"]', function(e) {

	ProofWithoutProof.changeCashAccount(e.detail.value);

});

document.delegateEventListener('change', '#cash-treatment [name="isWithoutProof"]', function() {

	ProofWithoutProof.changeCash(this);

});

document.delegateEventListener('change', '#proof-without [name="missingTreatment"], #proof-without [name="missingAccount"]', function() {

	ProofWithoutProof.change(this);

});
