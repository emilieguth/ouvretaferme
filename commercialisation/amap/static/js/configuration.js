class AmapConfiguration {

	// Même calcul que \shop\DateLib::getWeekdayBefore() : le jour de la semaine qui tombe N jours avant le jour de distribution.
	// Sans jour ou sans nombre de jours, l'addon prend le texte qui ne parle pas du jour : on ne lit jamais « le  à ».
	// À 0 jour, il dit « le jour même », comme ConfigurationUi::getWindowLabel().
	static updateWeekday(form, bound) {

		const weekdays = JSON.parse(form.dataset.weekdays);
		const days = JSON.parse(form.dataset.days);

		const day = days[form.dataset.day];
		const daysBefore = parseInt(form.qs('[name="'+ bound +'Days"]').value);
		const addon = form.qs('[data-wrapper~="'+ bound +'Days"] .input-group-addon');

		if(daysBefore === 0) {
			addon.innerHTML = form.dataset.labelSameDay;
		} else if(day === undefined || isNaN(daysBefore) || daysBefore < 0) {
			addon.innerHTML = form.dataset.labelEmpty;
		} else {
			addon.innerHTML = form.dataset.labelWeekday.replace('{day}', weekdays[((day - daysBefore - 1) % 7 + 7) % 7 + 1]);
		}

	}

	// Le PDF de la charte part dès qu'il est choisi, et la réponse remplace `#amap-charter-file`, champ
	// compris. Au delà de la limite de nginx, la requête s'arrête avant PHP et ne revient qu'en 413, sans
	// message : le poids se juge donc aussi ici, le serveur gardant le dernier mot.
	static uploadCharterFile(input) {

		const file = input.files[0];

		if(file === undefined) {
			return;
		}

		if(file.size > parseInt(input.dataset.sizeMax)) {
			input.value = '';
			Lime.Alert.showStaticError(input.dataset.sizeError);
			return;
		}

		const body = new FormData();
		body.append('amap', input.dataset.amap);
		body.append('file', file);

		input.value = '';

		new Ajax.Query(document.getElementById('amap-charter-file'))
			.url(input.dataset.url)
			.body(body)
			.fetch();

	}

	/**
	 * Les réglages du règlement suivent les tarifs : sans aucune ligne remplie, rien ne se règle et ils
	 * se replient, comme `Configuration::hasMembershipPrice()` les rend. L'IBAN et le libellé suivent
	 * en plus la case du virement, l'ordre celle du chèque, que le formulaire désigne par `data-transfer`
	 * et `data-check`.
	 */
	static refreshMembership(form) {

		const priced = Array.from(form.qsa('.amap-membership-price-line input')).some(input => input.value.trim() !== '');

		const accepts = (method) => {
			const input = form.qs('[name="membershipMethods[]"][value="'+ method +'"]');
			return (input !== null && input.checked);
		};

		form.qsa('[data-wrapper="membershipPer"], [data-wrapper="membershipPaidOn"], [data-wrapper="membershipMethods"]', wrapper => wrapper.classList.toggle('hide', priced === false));
		form.qsa('[data-wrapper="membershipCheckOrder"]', wrapper => wrapper.classList.toggle('hide', (priced && accepts(form.dataset.check)) === false));
		form.qsa('[data-wrapper="membershipIban"], [data-wrapper="membershipTransferLabel"]', wrapper => wrapper.classList.toggle('hide', (priced && accepts(form.dataset.transfer)) === false));

	}

	/**
	 * Ajoute une ligne de tarif, clonée du gabarit. Comme pour les postes de permanence, l'index ne
	 * fait que croître : une ligne retirée au milieu laisserait sinon deux fois le même index, et
	 * `buildIndex()` n'en verrait plus qu'une.
	 */
	static addPrice(button) {

		const lines = qs('#amap-membership-price-lines');
		const template = qs('#amap-membership-price-template');

		if(lines === null || template === null) {
			return;
		}

		const index = parseInt(button.dataset.index);

		lines.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('{index}', index));

		button.dataset.index = index + 1;

		this.refreshPrices();

		lines.lastElementChild.qs('input[type="text"]').focus();

	}

	static removePrice(button) {

		const form = button.firstParent('form');

		button.firstParent('.amap-membership-price-line').remove();

		this.refreshPrices();
		this.refreshMembership(form);

	}

	/** Le plafond est celui du serveur (`MembershipPrice::LIMIT`), qui refuse de toute façon ce qui le dépasse. */
	static refreshPrices() {

		const button = qs('#amap-membership-price-add');

		if(button === null) {
			return;
		}

		button.classList.toggle('hide', qsa('.amap-membership-price-line').length >= parseInt(button.dataset.limit));

	}

}

document.delegateEventListener('input', '#amap-configuration-window [name="orderStartDays"], #amap-configuration-window [name="orderEndDays"]', e => {

	AmapConfiguration.updateWeekday(e.delegateTarget.firstParent('form'), e.delegateTarget.name.replace('Days', ''));

});

document.delegateEventListener('change', '#amap-configuration-membership [name="membershipRenewAt"]', e => {

	const wrapper = e.delegateTarget.firstParent('form').qs('[data-wrapper="membershipRenewDate"]');

	if(wrapper === null) {
		return;
	}

	wrapper.classList.toggle('hide', e.delegateTarget.value !== 'fixed-date');

});

document.delegateEventListener('change', '#amap-configuration-membership [name="emailMembership"]', e => {

	const wrapper = e.delegateTarget.firstParent('form').qs('[data-wrapper="emailMembershipDays"]');

	if(wrapper === null) {
		return;
	}

	wrapper.classList.toggle('hide', e.delegateTarget.value !== '1');

});

document.delegateEventListener('change', '#amap-configuration-membership [name="membershipMethods[]"]', e => {

	AmapConfiguration.refreshMembership(e.delegateTarget.firstParent('form'));

});

document.delegateEventListener('input', '#amap-configuration-membership .amap-membership-price-line input', e => {

	AmapConfiguration.refreshMembership(e.delegateTarget.firstParent('form'));

});

document.delegateEventListener('click', '#amap-membership-price-add', e => {

	AmapConfiguration.addPrice(e.delegateTarget);

});

document.delegateEventListener('click', '.amap-membership-price-remove', e => {

	AmapConfiguration.removePrice(e.delegateTarget);

});
