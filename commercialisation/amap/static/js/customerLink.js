class AmapCustomerLink {

	/**
	 * Un jeton montre les lignes de son groupe sans rien décocher : une case cochée sous un groupe le
	 * reste sous un autre, et la pesée compte toujours toutes les cases cochées.
	 */
	static filter(chip) {

		const group = chip.dataset.group;
		const form = chip.firstParent('form');

		form.qsa('.util-chip[data-group]', node => node.classList.toggle('is-active', node === chip));
		form.qsa('.util-table-row[data-groups]', row => row.classList.toggle('hide', row.dataset.groups.split(' ').includes(group) === false));

		this.updateAll(form);

	}

	/** La case de tête coche ou décoche les lignes visibles, celles du jeton ouvert. */
	static toggleAll(target) {

		const form = target.form;

		CheckboxField.all(form, target.checked, '.util-table-row:not(.hide) [name="customers[]"]');

		this.weigh(target);

	}

	static updateAll(form) {

		const fields = Array.from(form.querySelectorAll('.util-table-row:not(.hide) [name="customers[]"]'));

		form.qs('#amap-customer-link-all').checked = (fields.length > 0 && fields.every(field => field.checked));

	}

	static weigh(target) {

		const form = target.form;

		this.updateAll(form);

		new AmapCustomerLink.Weigh()
			.method('post')
			.url(form.dataset.weigh)
			.body(form.form())
			.fetch();

	}

}

/**
 * Chaque case renvoie la pesée, et deux cases rapprochées peuvent recevoir leurs réponses dans le
 * désordre : seule la réponse de la dernière demande s'affiche, sinon le bloc du haut compterait une
 * sélection déjà remplacée.
 */
AmapCustomerLink.Weigh = class extends Ajax.Query {

	static last = 0;

	constructor(context) {

		super(context);

		this.sequence = ++AmapCustomerLink.Weigh.last;

	}

	renderOk(json) {

		if(this.sequence !== AmapCustomerLink.Weigh.last) {
			return Promise.resolve([]);
		}

		return super.renderOk(json);

	}

};
