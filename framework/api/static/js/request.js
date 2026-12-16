class ApiRequest {

	/* L'écriture donne la lecture à l'accord : cocher l'une coche l'autre, décocher la lecture retire l'écriture. */
	static toggleRight(input) {

		const form = input.form;
		const usage = input.dataset.usage;

		const read = form.qs('input[data-usage="'+ usage +'"][data-right="read"]');
		const write = form.qs('input[data-usage="'+ usage +'"][data-right="write"]');

		if(input === write && write.checked && read !== null) {
			read.checked = true;
		}

		if(input === read && read.checked === false && write !== null) {
			write.checked = false;
		}

		ApiRequest.refresh(form);

	}

	/* Chaque usage coché montre sa raison et sa ligne dans la colonne, au niveau le plus haut coché. */
	static refresh(form) {

		const levels = {};

		form.qsa('input[name="cClientRequestScope[]"]:checked', input => {
			if(levels[input.dataset.usage] !== 'write') {
				levels[input.dataset.usage] = input.dataset.right;
			}
		});

		const usages = Object.keys(levels);

		form.qsa('[data-api-request-reason]', group => group.classList.toggle('hide', usages.includes(group.dataset.apiRequestReason) === false));
		form.qsa('[data-api-request-summary]', row => {
			const [usage, right] = row.dataset.apiRequestSummary.split(':');
			row.classList.toggle('hide', levels[usage] !== right);
		});

		form.qsa('[data-api-request-domain]', fold => fold.classList.toggle('hide', fold.qs('[data-api-request-summary]:not(.hide)') === null));

		form.qs('[data-api-request-reasons]').classList.toggle('hide', usages.length === 0);
		form.qs('[data-api-request-empty]').classList.toggle('hide', usages.length > 0);

	}

	/* La saisie du demandeur, fermée tant que l'équipe n'a pas écrit : le bouton l'ouvre et y place le curseur, un second clic la referme. */
	static toggleMessage(button) {

		const block = button.closest('[id^="api-request-thread-"]').qs('[data-api-request-message]');

		if(block.toggle() === 'removeHide') {
			block.qs('textarea').focus();
		}

	}

}

document.delegateEventListener('change', '#api-request-create input[name="cClientRequestScope[]"]', function() {
	ApiRequest.toggleRight(this);
});
