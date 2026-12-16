class FinancialYearImport {

	static check(url) {

		let intervalId = setInterval(async () =>

			new Ajax.Query()
				.method('post')
				.url(url)
				.fetch()
				.then(() => {
					if(qs('#load-fec-check') === null) {
						clearInterval(intervalId);
					}
				}), 2000);

	}

	// « Rapprocher » s'ouvre au premier choix coché : aucune écriture n'est choisie d'avance
	static chooseTie(input) {

		input.closest('form').qs('[type="submit"]').disabled = false;

	}

}
