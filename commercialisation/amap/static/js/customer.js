class AmapCustomer {

	/**
	 * La case d'invitation suit l'adresse du formulaire d'ajout : sans adresse, l'invitation est
	 * refusée (`Customer::email.inviteEmpty`). Désactivée, la case ne poste rien et l'adhérent sans
	 * adresse s'ajoute sans invitation. Elle ne se coche jamais seule : une case qui se cochait à
	 * l'arrivée de l'adresse envoyait une invitation qu'on n'avait pas vu demander (glaçon du 21/11).
	 */
	static toggleInvite(input) {

		input.form.qs('[name="invite"]').disabled = (input.value.trim() === '');

	}

	static toggleSelection(target) {

		CheckboxField.all(target.firstParent('.util-table'), target.checked, '[name="batch[]"]');

		this.changeSelection();

	}

	static changeSelection() {
		return Batch.changeSelection('#batch-amap-customer');
	}

	static hideSelection() {
		Batch.hideSelection('#batch-amap-customer');
		this.changeSelection();
	}

}
