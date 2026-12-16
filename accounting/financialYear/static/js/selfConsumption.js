// Le point Autoconsommation de la clôture : ses envois passent par ceux des autres points
// (FinancialYearReconciliation), il n'ajoute que ce qui lui est propre.
class FinancialYearSelfConsumption {

	// Une valeur à 0 est une réponse, « rien à comptabiliser » : elle se confirme, client par client,
	// quand elle vient d'être saisie. Une valeur à 0 déjà enregistrée ne se redemande pas.
	static save(button) {

		const block = button.closest('.financial-year-reconciliation-form');

		const zeros = Array.from(block.qsa('input[data-confirm-zero]'))
			.filter(input => input.value !== '' && parseFloat(input.value) === 0 && input.value !== input.defaultValue);

		for(const input of zeros) {
			if(confirm(input.dataset.confirmZero) === false) {
				input.focus();
				return;
			}
		}

		FinancialYearReconciliation.saveSelection(button);

	}

	static saveReversal(button) {

		FinancialYearReconciliation.saveSelection(button);

	}

	// « Changer » et « Modifier » montrent le formulaire que la phrase résume.
	static change(link) {

		const sentence = link.closest('.financial-year-self-consumption-summary');

		sentence.nextElementSibling.classList.remove('hide');
		sentence.classList.add('hide');

	}

	// « Je verrai plus tard » n'écrit rien : la section se replie sous son titre.
	static later(button) {

		const section = button.closest('.financial-year-reconciliation-entry');

		section.qsa(':scope > :not(.util-title)').forEach(node => node.classList.add('hide'));

		// Le titre rouvre la section, une fois
		section.qs(':scope > .util-title').addEventListener('click', () => {
			section.qsa(':scope > .hide').forEach(node => node.classList.remove('hide'));
		}, {once: true});

	}

}
