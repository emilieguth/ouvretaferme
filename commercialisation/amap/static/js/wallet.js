class AmapWallet {

	/**
	 * « Créditer des cagnottes » (`WalletUi::creditCollection()`), relu à chaque saisie. Un rang compte dès
	 * que son montant ou sa banque est rempli, comme le serveur le compte (`WalletLib::creditCollection()`) :
	 * un montant positif que le champ accepte (au centime, sous ce qui reste au plafond de la cagnotte)
	 * s'ajoute au total et donne le solde après crédit ; tout autre rang rempli, ou au montant illisible,
	 * est à corriger et son montant marqué. Le serveur garde le même refus (`Wallet::amount.bounds`).
	 * Tant qu'un rang est à corriger ou qu'aucun n'est rempli, « Créditer » reste grisé.
	 */
	static refreshCreditCollection(form) {

		let count = 0;
		let errors = 0;
		let total = 0;

		const format = value => visibleThousands(value.toLocaleString('fr-FR', {minimumFractionDigits: 2, maximumFractionDigits: 2}));

		form.qsa('.amap-wallet-credit-collection > .util-table-row', row => {

			const input = row.qs('input[name^="amount["]');
			const wrapper = row.qs('[data-wrapper^="amount["]');
			const amount = input.value.trim();
			const description = row.qs('input[name^="description["]').value.trim();
			const after = row.qs('[data-after]');

			const value = Math.round(parseFloat(amount) * 100) / 100;

			let wrong = false;

			if(value > 0 && input.validity.valid) {

				count++;
				total += value;
				after.textContent = format(parseFloat(row.dataset.balance) + value);

			} else {

				after.textContent = '';
				wrong = (amount !== '' || description !== '' || input.validity.badInput);

				if(wrong) {
					errors++;
				}

			}

			// Le refus du serveur pose la même classe : le script ne retire que celle qu'il a posée.
			if(wrong) {
				wrapper.classList.add('form-error-wrapper');
				wrapper.dataset.wrong = '1';
			} else if(wrapper.dataset.wrong) {
				wrapper.classList.remove('form-error-wrapper');
				delete wrapper.dataset.wrong;
			}

		});

		const sentence = form.qs('#amap-wallet-credit-collection-count');

		if(errors > 0) {
			sentence.textContent = ((errors > 1) ? sentence.dataset.errorPlural : sentence.dataset.errorSingular).replace('{count}', errors);
		} else if(count === 0) {
			sentence.textContent = sentence.dataset.labelNone;
		} else {
			sentence.textContent = ((count > 1) ? sentence.dataset.labelPlural : sentence.dataset.labelSingular).replace('{count}', count).replace('{amount}', format(total) +'\u00a0€');
		}

		form.qs('[type="submit"]').disabled = (errors > 0 || count === 0);

	}

}

document.delegateEventListener('input', '#amap-wallet-credit-collection .amap-wallet-credit-collection input', e => {
	AmapWallet.refreshCreditCollection(e.target.form);
});
