class ProjectionGroup {

	/** Un renvoi vers Paramétrage choisit l'onglet, puis le poste. */
	static open(group) {

		const option = qs('#projection-settings-groups .util-filter-option[data-group="'+ group +'"]');

		if(option === null) {
			return;
		}

		Lime.Tab.select(qs('#projection .tab-item[data-tab="projection-settings"]'));

		this.select(option);

		qs('#projection-settings-groups').scrollIntoView({block: 'start', behavior: 'smooth'});

	}

	/**
	 * Le menu montre un poste à la fois, et l'adresse le garde pour un rechargement, comme les icônes qui
	 * ouvrent le résultat et la trésorerie au mois. Quand la colonne est passée au-dessus des postes, le
	 * poste choisi tombe sous elle, hors de la vue : il y est amené.
	 */
	static select(option) {

		const wrapper = option.closest('#projection-settings-groups');
		const group = option.dataset.group;

		const isStacked = (getComputedStyle(wrapper.qs('.util-layout-aside-side')).position === 'static');

		wrapper.qsa('.util-filter-option[data-group]', node => node.classList.toggle('is-selected', node === option));
		wrapper.qsa('.projection-deck[data-group]', node => node.classList.toggle('hide', node.dataset.group !== group));

		history.updateArgument('group', group, 'replace');
		qsa('#projection .projection-monthly a', link => link.setAttribute('href', link.getAttribute('href').setArgument('group', group)));

		if(isStacked) {
			wrapper.qs('.projection-deck[data-group="'+ group +'"]').scrollIntoView({block: 'start', behavior: 'smooth'});
		}

	}

}

class ProjectionLine {

	/**
	 * Le mode de saisie choisit les champs qui partent : la case unique, que le montant et l'évolution
	 * renomment, ou les douze mois. Ceux du mode quitté sont désactivés, si bien qu'un seul jeu part, et
	 * l'action sait d'après lui ce qu'elle reçoit. La valeur tapée dans la case unique n'a plus de sens
	 * dans l'autre mode ; les mois gardent la leur, qu'Échap remet. Quitter les mois d'une ligne saisie
	 * mois par mois les remplacera (CL-42) : cela se confirme ici, et non à l'envoi, qui part à la sortie
	 * de la boîte, où une fenêtre surprendrait.
	 */
	static mode(id, name, addon) {

		const box = document.getElementById(id);

		if(box === null) {
			return;
		}

		const input = box.qs('.projection-year-field input[type="number"]');
		const months = box.qs('.projection-months-fields');
		const fields = box.qs('.util-quick-inline-fill-fields');
		const wasMonthly = (months.qs('input[name="mode"]').disabled === false);

		if(
			wasMonthly &&
			name !== 'months' &&
			fields.dataset.monthly !== undefined &&
			confirm(fields.dataset.monthly) === false
		) {
			qs('[data-quick-inline-for="'+ id +'"] input[type="radio"][value="months"]').checked = true;
			months.qs('input[type="number"]').focus();
			return;
		}

		const isMonthly = (name === 'months');

		box.classList.toggle('util-quick-inline-stack', isMonthly);
		months.classList.toggle('hide', isMonthly === false);
		months.qsa('input', field => field.disabled = (isMonthly === false));

		input.closest('.projection-year-field').classList.toggle('hide', isMonthly);
		input.disabled = isMonthly;

		if(isMonthly === false) {
			input.name = name;
			input.value = '';
			box.qs('.projection-year-field .input-group-addon').innerHTML = addon;
		}

		qsa('[data-quick-inline-for="'+ id +'"] .projection-preview', preview => preview.classList.toggle('hide', preview.dataset.mode !== name));

		this.preview(id);

		(isMonthly ? months.qs('input[type="number"]') : input).focus();

	}

	/**
	 * Échap remet les champs de la boîte à leur valeur enregistrée, mais le mode se choisit hors du
	 * formulaire : il revient lui aussi à celui de la ligne, puis la case unique reprend sa valeur.
	 */
	static reset(box) {

		const radio = qs('[data-quick-inline-for="'+ box.id +'"] input[type="radio"][checked]');

		if(radio === null || radio.checked) {
			return;
		}

		radio.checked = true;
		radio.dispatchEvent(new Event('change'));

		const input = box.qs('.projection-year-field input[type="number"]');
		input.value = input.defaultValue;

		this.preview(box.id);

	}

	static preview(id) {

		const box = document.getElementById(id);

		if(box === null) {
			return;
		}

		const input = box.qs('.projection-year-field input[type="number"]');
		let value;

		if(input.disabled === false && input.name === 'variationPercent') {

			const percent = parseFloat(input.value);
			value = isNaN(percent) ? NaN : parseFloat(input.dataset.reference) * (1 + percent / 100);

		} else if(input.disabled) {

			const amounts = Array.from(box.qsa('.projection-months-fields input[type="number"]'), field => parseFloat(field.value));
			value = amounts.some(amount => isNaN(amount)) ? NaN : amounts.reduce((sum, amount) => sum + amount, 0);

		} else {
			return;
		}

		qsa('[data-quick-inline-for="'+ id +'"] .projection-preview:not(.hide) .projection-preview-value', node => {
			// Dans la langue de la page et à l'euro entier, comme les montants que le serveur écrit à côté : money() écrit en français
			node.innerHTML = isNaN(value) ? '…' : visibleThousands(new Intl.NumberFormat(document.documentElement.lang || 'fr', {style: 'currency', currency: 'EUR', maximumFractionDigits: 0}).format(value));
		});

	}

}

document.addEventListener('quickInlineReset', e => {

	if(e.target.closest('#projection') !== null) {
		ProjectionLine.reset(e.target);
	}

});
