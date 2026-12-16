/**
 * Le paiement de l'étape Autoriser de l'envoi aux impôts. Aucune règle ici : le serveur construit le paiement et répond
 * par les refus du cadriciel. Le compte coché ouvre seulement les champs qui lui manquent.
 */
class VatEdi {

	static selectPayment(group) {

		const form = group.closest('form');
		const radio = group.qs('input:checked');

		if(radio === null) {
			return;
		}

		const isSelf = (radio.dataset.self !== undefined);
		const isComplete = (isSelf === false && radio.dataset.iban !== '' && radio.dataset.bic !== '');
		const isConfirmed = (radio.dataset.confirmed === '1');

		form.qs('[data-vat-payment="iban"]').classList.toggle('hide', isSelf || isComplete);
		form.qs('[data-vat-payment="confirm"]').classList.toggle('hide', isSelf || (isComplete && isConfirmed));

		// Un compte qui porte déjà l'IBAN sans le BIC le montre rempli : seul le BIC reste à saisir
		if(isSelf === false) {
			form.qs('[name="iban"]').value = radio.dataset.iban;
			form.qs('[name="bic"]').value = radio.dataset.bic;
		}

	}

}
