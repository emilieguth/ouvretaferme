document.delegateEventListener('autocompleteBeforeQuery', '[data-account-label="asset-asset-create"], [data-account-label="asset-asset-update"]', function(e) {

	if(e.detail.input.firstParent('form').qs('[name^="accountNumber"]') !== null) {
		const accountNumber = e.detail.input.firstParent('form').qs('[name^="accountNumber"]').getAttribute('value');
		e.detail.body.append('accountNumber', accountNumber);
	}

});

document.delegateEventListener('autocompleteSource', '[data-account-label="asset-asset-create"], [data-account-label="asset-asset-update"]', function(e) {

	if(e.detail.results.length === 1 && e.target.value.length === 0) {
		const inputElement = qs('[data-wrapper="accountLabel"] input');
		AutocompleteField.apply(inputElement, e.detail.results[0]);
	}

});

document.delegateEventListener('change', '[data-wrapper="value-calculation"] input', function() {
	const targetamortizableBase = qs('[name="amortizableBase"]');
	const amortizableBase = CalculationField.getValue(targetamortizableBase);

	if(isNaN(amortizableBase)) {
		const targetValue = qs('[name="value"]');
		const value = CalculationField.getValue(targetValue);
		CalculationField.setValue(targetamortizableBase, value);
	}
});

document.delegateEventListener('input', 'input[name="acquisitionDate"]', function() {
	if(qs('input[name="startDate"]')) {
		qs('input[name="startDate"]').value = this.value;
	}
});

document.delegateEventListener('input', '#asset-asset-create input[name="acquisitionDate"], #asset-asset-create input[name="startDate"]', function() {
	Asset.toggleFiscalAmortizationBefore();
});

document.delegateEventListener('input', '#asset-asset-create input[name="acquisitionDate"]', function() {
	Asset.toggleAcquisitionVat(this.value);
});

document.delegateEventListener('change', '#asset-asset-create [name="acquisitionVat"]', function() {
	Asset.toggleValueLabel();
});

document.delegateEventListener('change', '[data-field="economicMode"]', function() {

	const selectedEconomicMode = qs('[name="economicMode"]:checked').value;
	qs('[name="fiscalMode"][value="' + selectedEconomicMode + '"]').checked = true;

	Asset.toggleDegressiveNotice();

	if(selectedEconomicMode === 'without') {
		qs('[name="economicDuration"]').value = '';
		qs('[name="economicDuration"]').setAttribute('disabled', 'disabled');
		qs('[name="fiscalDuration"]').value = '';
		qs('[name="fiscalDuration"]').setAttribute('disabled', 'disabled');
	} else {
		qs('[name="economicDuration"]').removeAttribute('disabled');
		qs('[name="fiscalDuration"]').removeAttribute('disabled');
	}

});

document.delegateEventListener('change', '#panel-asset-dispose [name="saleOperation"]', function() {
	Asset.recalculate();
});

document.delegateEventListener('autocompleteSelect', '#panel-asset-dispose [data-autocomplete-field="titlesAccount"]', function() {
	Asset.recalculate();
});

document.delegateEventListener('change', '[name="economicDurationScale"]', function() {

	const selectedEconomicDurationScale = qs('[name="economicDurationScale"]').options[qs('[name="economicDurationScale"]').selectedIndex].value;
	qs('[name="fiscalDurationScale"]').value = selectedEconomicDurationScale;

});

document.delegateEventListener('change', '[data-field="fiscalMode"]', function() {

	const selectedFiscalMode = qs('[name="fiscalMode"]:checked').value;

	Asset.toggleDegressiveNotice();

	if(selectedFiscalMode === 'without') {
		qs('[name="fiscalDuration"]').value = '';
		qs('[name="fiscalDuration"]').setAttribute('disabled', 'disabled');
	} else {
		qs('[name="fiscalDuration"]').removeAttribute('disabled');
	}

});

document.delegateEventListener('change', '[name="economicDuration"]', function() {

	qs('[name="fiscalDuration"]').value = qs('[name="economicDuration"]').value;

	Asset.checkEconomicDuration();

});

document.delegateEventListener('autocompleteSelect', '[data-account-number="asset-asset-create"], [data-account-number="asset-asset-update"]', function(e) {

	// Le formulaire du livre des recettes ne demande pas de numéro de compte : la durée se suggère d'après le
	// compte, et ne se montre que pour un bien qui se déprécie
	if(qs('[data-cash-receipts-duration]') !== null) {
		Asset.setRecommendations(e.detail.value);
		return;
	}

	if(e.detail.value.length === 0) {

		const element = qs('[data-wrapper="accountLabel"] a[class="autocomplete-empty"]');
		AutocompleteField.empty(element);
		Asset.checkEconomicDuration();

		return;
	}

	// Le numéro de compte se déduit du compte choisi : on lance sa recherche, filtrée par le compte
	// (autocompleteBeforeQuery ci-dessus), et le résultat s'applique tout seul s'il est unique.
	const input = qs('[data-wrapper="accountLabel"] input');

	if(input !== null && input.value.length === 0) {
		AutocompleteField.query(input);
	}

});

document.delegateEventListener('autocompleteSelect', '[data-account-label="asset-asset-create"]', function(e) {

	Asset.setRecommendations(e.detail.value);
	Asset.checkEconomicDuration();

});

document.delegateEventListener('focusout', '[data-account-label="asset-asset-create"]', function(e) {

	const value = qs('[data-account-label="asset-asset-create"]').value;

	Asset.setRecommendations(value);
	Asset.checkEconomicDuration();

});


class Asset {

	static toggleDegressiveNotice() {

		const notice = qs('[data-degressive-notice]');

		if(notice === null) {
			return;
		}

		const economicMode = qs('[name="economicMode"]:checked');
		const fiscalMode = qs('[name="fiscalMode"]:checked');

		const isDegressive = (economicMode !== null && economicMode.value === 'degressive')
			|| (fiscalMode !== null && fiscalMode.value === 'degressive');

		notice.classList.toggle('hide', isDegressive === false);

	}


	static durations = null;
	static tolerance = 0;

	amountTimeout = null;

	static amountChange() {

		if(this.amountTimeout !== null) {
			clearTimeout(this.amountTimeout);
			this.amountTimeout = null;
		}

		this.amountTimeout = setTimeout(() => {
			this.amountTimeout = null;
			Asset.recalculate();
		}, 1000);

	}


	/**
	 * Une liste de motifs vide se lit `''`, que `split()` rend en `['']` : sans la garde, le motif vide du
	 * select y serait trouvé.
	 */
	static isAmongReasons(reasons, reason) {
		return reason !== '' && reasons.split(',').includes(reason);
	}

	static onchangeStatus(element) {

		const form = element.firstParent('form');
		const reason = element.value;
		const hasAmount = Asset.isAmongReasons(element.dataset.amountReasons, reason);
		const hasAmountRequired = Asset.isAmongReasons(element.dataset.amountRequiredReasons, reason);
		const hasThirdParty = Asset.isAmongReasons(element.dataset.thirdPartyReasons, reason);
		const isInKind = Asset.isAmongReasons(element.dataset.inKindReasons, reason);

		// Un apport ou un retrait s'écrit sans le oui / non de la vente, et un « non » resté coché
		// masquerait son taux, que la règle `field-toggle` lie à ce choix
		const saleOperation = form.qs('[name="saleOperation"][value="1"]');

		if(isInKind && saleOperation !== null) {
			saleOperation.checked = true;
		}

		if(hasAmount) {
			form.qs('[data-wrapper="amountSold"]').removeHide();
			form.qs('[data-wrapper="operations"]').hide();
			form.qs('[data-wrapper="result"]').hide();
		} else {
			form.qs('[data-wrapper="amountSold"]').hide();
		}

		if(hasThirdParty) {
			form.qs('[data-wrapper="thirdPartyGroup"]').removeHide();
		} else {
			form.qs('[data-wrapper="thirdPartyGroup"]').hide();
		}

		Asset.setDisposeLabel(form.qs('#submit-dispose-asset'), reason);
		form.qsa('[data-dispose-label]', node => Asset.setDisposeLabel(node, reason));
		form.qsa('[data-dispose-reasons]', node => node.classList.toggle('hide', !Asset.isAmongReasons(node.dataset.disposeReasons, reason)));

		// Par son id : la consigne reste la voisine directe du champ, que la règle `.input-group + .form-info`
		// rattache à lui, et une enveloppe qui porterait ses motifs l'en séparerait
		form.qs('#asset-dispose-withdrawal-info').classList.toggle('hide', reason !== 'withdrawal');

		// Le nominal ne vaut que pour un remboursement : un retrait se fait à la valeur vénale
		form.qs('#asset-dispose-nominal-info')?.classList.toggle('hide', reason !== 'sale');

		// Seule une société propose la reprise par un associé, et la phrase qui y mène
		form.qs('#asset-dispose-associate-info')?.classList.toggle('hide', reason !== '' && reason !== 'associate');

		if(hasAmountRequired) {
			form.qs('[data-amount-sold-required]').removeHide();
		} else {
			form.qs('[data-amount-sold-required]').hide();
		}

		Asset.recalculate();

	}

	static setDisposeLabel(node, reason) {

		const label = node.dataset['label' + reason.charAt(0).toUpperCase() + reason.slice(1)];

		if(label) {
			node.innerHTML = label;
		}

	}

	/**
	 * Le formulaire de cession, et non le document : le panneau s'ouvre par-dessus un écran qui a ses
	 * propres champs. Un qs() global y ramassait le premier [name="id"] de la page en dessous, celui
	 * de l'exercice sur l'écran de clôture, et la simulation portait sur une autre immobilisation.
	 */
	static disposeForm() {

		return qs('#panel-asset-dispose');

	}

	static recalculateRunning = false;
	static recalculatePending = false;

	/**
	 * `Ajax.Query` verrouille le formulaire pendant le calcul et lève `LOCK_FAILED` sur le suivant : un
	 * calcul demandé en vol est donc gardé, et repart dès le retour avec les valeurs du moment, faute de
	 * quoi le panneau garderait ce que le serveur a posé pour le motif précédent.
	 */
	static recalculate() {

		const form = Asset.disposeForm();

		if(form === null) {
			return;
		}

		const disposalReason = form.qs('[name="disposalReason"]');
		const endedDate = form.qs('[name="endedDate"]');

		if(!disposalReason?.value || !endedDate?.value) {
			return;
		}

		if(Asset.recalculateRunning) {
			Asset.recalculatePending = true;
			return;
		}

		Asset.recalculateRunning = true;

		const done = () => {

			Asset.recalculateRunning = false;

			if(Asset.recalculatePending) {
				Asset.recalculatePending = false;
				Asset.recalculate();
			}

		};

		new Ajax.Query(form)
			.body({
				id: form.qs('[name="id"]').value,
				disposalReason: disposalReason.value,
				endedDate: endedDate.value,
				amountSold: form.qs('[name="amountSold"]')?.value ?? '',
				amountSoldDefault: form.qs('[name="amountSoldDefault"]')?.value ?? '',
				indemnityDate: form.qs('[name="indemnityDate"]')?.value ?? '',
				thirdParty: form.qs('[name="thirdParty"]')?.value ?? '',
				disposedValue: form.qs('[name="disposedValue"]')?.value ?? '',
				grant: form.qs('[name="grant"]')?.value ?? '',
				grantAmount: form.qs('[name="grantAmount"]')?.value ?? '',
				saleOperation: form.qs('[name="saleOperation"]:checked')?.value ?? '',
				vatRate: form.qs('[name="vatRate"]')?.value ?? '',
				vatRateShown: form.qs('[name="vatRateShown"]')?.value ?? '',
				vatRateDefault: form.qs('[name="vatRateDefault"]')?.value ?? '',
				vatReversal: form.qs('[name="vatReversal"]')?.value ?? '',
				vatReversalShown: form.qs('[name="vatReversalShown"]')?.value ?? '',
				vatReversalDefault: form.qs('[name="vatReversalDefault"]')?.value ?? '',
				titlesAccount: form.qs('[name="titlesAccount"]')?.value ?? '',
			})
			.url(disposalReason.form.dataset.urlCalculate)
			.fetch()
			.then(done, done);

	}

	static saleTimeout = null;

	static saleChange() {

		if(this.saleTimeout !== null) {
			clearTimeout(this.saleTimeout);
		}

		this.saleTimeout = setTimeout(() => {
			this.saleTimeout = null;
			Asset.recalculateSale();
		}, 500);

	}

	static recalculateSale() {

		const id = qs('#panel-asset-sale [name="id"]');

		if(id === null) {
			return;
		}

		new Ajax.Query(id.form)
			.body({
				id: id.value,
				vatRate: id.form.qs('[name="vatRate"]')?.value ?? '',
			})
			.url(id.form.dataset.urlCalculate)
			.fetch();

	}

	static initFiscalDurations(json, tolerance) {

		Asset.durations = json;
		Asset.tolerance = tolerance;
	}

	static setRecommendations(accountLabel) {

		const account4 = accountLabel.substring(0, 4);
		const account3 = accountLabel.substring(0, 3);

		const fiscalDuration = Asset.durations[account4] !== undefined ? Asset.durations[account4] : Asset.durations[account3];

		// Le formulaire du livre des recettes n'a pas d'amortissement économique
		qs('[data-economic-duration-suggested]', node => node.hide());

		// La réponse décide aussi ce que montre le formulaire pour un compte hors barème, un terrain par exemple :
		// elle part donc avant que la durée suggérée ne se lise
		const url = qs('#amortization-duration-recommandation').dataset.url;
		new Ajax.Query()
			.url(url)
			.body({ accountLabel })
			.fetch()
			.then(() => Asset.toggleFiscalAmortizationBefore());

		if(fiscalDuration === undefined) {
			qs('[name="fiscalDuration"]').removeAttribute('max');
			qs('[name="fiscalDuration"]').value = '';
			return;
		}

		qsa('[data-min-year]', node => node.innerHTML = fiscalDuration.durationMin);
		qsa('[data-max-year]', node => node.innerHTML = fiscalDuration.durationMax);
		qsa('[data-min-month]', node => node.innerHTML = parseInt(fiscalDuration.durationMin * 12 * (1 - Asset.tolerance)));
		qsa('[data-max-month]', node => node.innerHTML = parseInt(fiscalDuration.durationMax * 12 * (1 + Asset.tolerance)));

		if(parseInt(fiscalDuration.durationMin) === parseInt(fiscalDuration.durationMax)) {
			const years = parseInt(fiscalDuration.durationMax);
			qs('[name="fiscalDuration"]').value = (qs('[name="fiscalDurationScale"]').value === 'year') ? years : years * 12;
		}

	}

	static isFiscalAmoritizationVisible() {

		return qs('[data-fiscal-amortization-icon]').qs('.asset-icon-chevron-right').classList.contains('hide');

	}
	static showFiscalAmortization(target) {
		const isOpen = target.qs('.asset-icon-chevron-right').classList.contains('hide');
		qs('[data-fiscal-amortization]').toggle();

		if(isOpen) {
			qs('a[data-fiscal-amortization-icon] .asset-icon-chevron-down').hide();
			qs('a[data-fiscal-amortization-icon] .asset-icon-chevron-right').removeHide();
		} else {
			qs('a[data-fiscal-amortization-icon] .asset-icon-chevron-down').removeHide();
			qs('a[data-fiscal-amortization-icon] .asset-icon-chevron-right').hide();
		}
	}

	static showGrantPart(target) {

		const isOpen = target.qs('.asset-icon-chevron-right').classList.contains('hide');
		qs('[data-grant-part]').toggle();

		if(isOpen) {
			qs('a[data-grant-icon] .asset-icon-chevron-down').hide();
			qs('a[data-grant-icon] .asset-icon-chevron-right').removeHide();
		} else {
			qs('a[data-grant-icon] .asset-icon-chevron-down').removeHide();
			qs('a[data-grant-icon] .asset-icon-chevron-right').hide();
		}

	}

	// Au livre, la question de la TVA déduite ne se pose que si la structure est assujettie à la date d'acquisition,
	// lue dans les tranches de l'historique posées par la page (`ConfigurationLib::getHasVatTimeline()`), la
	// dernière dont le début précède la date. Sans date, la fiche prend l'assujettissement de l'exercice, comme
	// au serveur (`AssetLib::getHasVatAtAcquisition()`)
	static toggleAcquisitionVat(date) {

		const wrapper = qs('#asset-asset-create [data-has-vat-timeline]');

		if(wrapper === null) {
			return;
		}

		let hasVat;

		if(date === '') {
			hasVat = JSON.parse(wrapper.dataset.hasVatFinancialYear);
		} else {
			const periods = JSON.parse(wrapper.dataset.hasVatTimeline);
			hasVat = periods.findLast(period => period.from === null || period.from <= date).hasVat;
		}

		if(hasVat === false) {
			wrapper.hide();
		} else {
			wrapper.removeHide();
		}

		Asset.toggleValueLabel();

	}

	// Le libellé de la valeur suit la réponse cochée, et dit toutes taxes comprises quand la question ne se pose pas
	static toggleValueLabel() {

		const wrapper = qs('#asset-asset-create [data-has-vat-timeline]');

		if(wrapper === null) {
			return;
		}

		let selected;

		if(wrapper.classList.contains('hide')) {
			selected = '0';
		} else {
			const checked = wrapper.qs('[name="acquisitionVat"]:checked');
			selected = (checked === null) ? '' : checked.value;
		}

		qsa('#asset-asset-create [data-value-label]', node => node.classList.toggle('hide', node.dataset.valueLabel !== selected));

	}

	// Une fiche ne porte pas à la fois sa reprise et un cumul d'avant le réputé : le bloc ouvert de l'un cache le lien
	// de l'autre, et le rend en se refermant
	static showAlreadyAmortizePart(target) {
		const isOpen = target.qs('.asset-icon-chevron-right').classList.contains('hide');
		qs('[data-already-amortize-part]').toggle();

		if(isOpen) {
			qs('a[data-already-amortize-icon] .asset-icon-chevron-down').hide();
			qs('a[data-already-amortize-icon] .asset-icon-chevron-right').removeHide();
			qs('[data-fiscal-amortization-before-link]', node => node.removeHide());
		} else {
			qs('a[data-already-amortize-icon] .asset-icon-chevron-down').removeHide();
			qs('a[data-already-amortize-icon] .asset-icon-chevron-right').hide();
			qs('[data-fiscal-amortization-before-link]', node => node.hide());
		}
	}

	// Le bloc des amortissements déduits avant le réputé suit le compte, qui doit s'amortir, et la date de mise en
	// service, à défaut d'acquisition : il ne vaut que pour un bien mis en service avant le premier exercice, et
	// s'ouvre seul avant le micro-BA, où le cumul est dû, sauf quand la reprise est ouverte
	static toggleFiscalAmortizationBefore() {

		const wrapper = qs('[data-fiscal-amortization-before]');

		if(wrapper === null) {
			return;
		}

		const date = Asset.getFiscalAmortizationBeforeDate();
		const part = qs('[data-fiscal-amortization-before-part]');

		if(wrapper.dataset.amortizable === '0' || (date !== '' && date >= wrapper.dataset.fiscalAmortizationBefore)) {

			if(part.classList.contains('hide') === false) {
				Asset.showFiscalAmortizationBefore();
			}

			wrapper.hide();
			return;

		}

		if(date === '') {
			return;
		}

		wrapper.removeHide();

		const alreadyAmortizePart = qs('[data-already-amortize-part]');

		if(
			date < wrapper.dataset.microFrom &&
			part.classList.contains('hide') &&
			(alreadyAmortizePart === null || alreadyAmortizePart.classList.contains('hide'))
		) {
			Asset.showFiscalAmortizationBefore();
		}

		// Avant le micro-BA, une création doit le cumul (`Asset::fiscalAmortizationBefore.before2016`) : le bloc ouvert ne
		// se replie pas, comme AssetLib::prepareFiscalAmortizationBefore() le rend. La date ne se lit qu'au formulaire de
		// création (getFiscalAmortizationBeforeDate()), où seule l'étape s'applique
		const link = qs('[data-fiscal-amortization-before-link]');

		if(date < wrapper.dataset.microFrom && part.classList.contains('hide') === false) {
			link.hide();
		} else if(alreadyAmortizePart === null || alreadyAmortizePart.classList.contains('hide')) {
			link.removeHide();
		}

	}

	static showFiscalAmortizationBefore() {

		const part = qs('[data-fiscal-amortization-before-part]');
		const isOpen = part.classList.contains('hide') === false;

		part.toggle();

		if(isOpen) {

			qs('a[data-fiscal-amortization-before-icon] .asset-icon-chevron-down').hide();
			qs('a[data-fiscal-amortization-before-icon] .asset-icon-chevron-right').removeHide();
			qs('[data-already-amortize-link]', node => node.removeHide());

			// Refermer le bloc renonce à ce qui y est saisi : un montant resté dans le champ caché serait déduit à
			// la liasse
			part.qsa('input[name="fiscalAmortizationBefore"], input[name="reputedFrom"]', node => node.value = '');

			return;

		}

		qs('a[data-fiscal-amortization-before-icon] .asset-icon-chevron-down').removeHide();
		qs('a[data-fiscal-amortization-before-icon] .asset-icon-chevron-right').hide();
		qs('[data-already-amortize-link]', node => node.hide());

		// Préremplie au 1er janvier qui suit la mise en service, ou à l'entrée du micro-BA, sans dépasser le
		// premier exercice, comme AssetLib::prepareFiscalAmortizationBefore()
		const input = qs('[data-fiscal-amortization-before] input[name="reputedFrom"]');
		const date = Asset.getFiscalAmortizationBeforeDate();

		if(input === null || input.value !== '' || date === '') {
			return;
		}

		const wrapper = qs('[data-fiscal-amortization-before]');
		const following = (parseInt(date.substring(0, 4)) + 1) + '-01-01';
		const proposed = following < wrapper.dataset.microFrom ? wrapper.dataset.microFrom : following;

		input.value = proposed > wrapper.dataset.fiscalAmortizationBefore ? wrapper.dataset.fiscalAmortizationBefore : proposed;

	}

	static getFiscalAmortizationBeforeDate() {

		const startDate = qs('#asset-asset-create input[name="startDate"]');
		const acquisitionDate = qs('#asset-asset-create input[name="acquisitionDate"]');

		const date = (startDate !== null && startDate.value !== '') ? startDate.value : (acquisitionDate !== null ? acquisitionDate.value : '');

		// L'année se tape chiffre à chiffre, et le champ rend 0002, 0020 puis 0201 avant 2019 : ces années de
		// passage ouvriraient le bloc et le préremplieraient
		return date >= '1900-01-01' ? date : '';

	}

	static checkEconomicDuration() {

		qs('[data-economic-duration-suggested]').hide();

		const economicDuration = parseInt(qs('[name="economicDuration"]').value);
		if(!economicDuration) {
			return;
		}
		const economicScale = qs('[name="economicDurationScale"]').value;

		const min = parseInt(qs('[data-min-month]').innerHTML);
		const max = parseInt(qs('[data-max-month]').innerHTML);

		const economicDurationFinal = economicScale === 'year' ? economicDuration * 12 : economicDuration;

		if(economicDurationFinal < min || economicDurationFinal > max) {

			qs('[data-economic-duration-suggested]').removeHide();
			qs('[data-suggestion-one-year]').hide();
			qs('[data-suggestion-several-years]').hide();

		}

	}

}

document.delegateEventListener('autocompleteSelect', '[data-asset="operation-doAttach"]', function(e) {

    if(this.disabled) {
        return;
    }

		AssetAttach.updateAsset(e.detail.value);

});

document.delegateEventListener('autocompleteBeforeQuery', '[data-asset="operation-doAttach"]', function(e) {

    if(e.detail.input.firstParent('form').qs('[name="id"]') === null) {
        return;
    }

    const operation = e.detail.input.firstParent('form').qs('[name="id"]').value;
    e.detail.body.append('operation', operation);

    let excludedAssets = [];
    qsa('form [name="assets[]"]', node => excludedAssets.push(node.value));
    e.detail.body.append('excludedAssets', excludedAssets);

		e.detail.body.append('mode', AssetAttach.getMode() ?? 'undefined');

});

class AssetAttach {

	static getMode() {

		return qs('[name="mode"]:checked')?.value ?? qs('input[name="mode"]')?.value;

	}

	static showAssetSelect() {

		qs('[data-asset="operation-doAttach"]').classList.remove('disabled');
		qs('input[name="amount"]').classList.remove('disabled');

		if(qs('[data-asset="operation-doAttach"]').value.length > 0) {
			const idAsset = qs('[name="asset"]').value;
			AssetAttach.updateAsset(idAsset);
		}

	}

	static updateAsset(idAsset) {

		const url = new URL(document.location.href);
		url.pathname = url.pathname.replace('attach', 'selectAsset')

		// Le mode est un bouton radio au rattachement courant, mais un champ caché sur une cession, où
		// il n'y a rien à choisir : sans ce repli, ':checked' ne trouve rien et le montant reste vide.
		const mode = AssetAttach.getMode();
		url.searchParams.delete('mode');
		url.searchParams.append('mode', mode);
		url.searchParams.append('asset', idAsset);

		new Ajax.Query()
			.url(url)
			.method('get')
			.fetch();

	}

}


class DepreciationList {

	static scrollTo(assetId) {

		if(parseInt(assetId) > 0) {
			const { top: mainTop} = qs('main').getBoundingClientRect();
			const stickyHeight = qs('[name="asset-' + assetId + '"]').firstParent('table')?.qs('.thead-sticky')?.scrollHeight || 0;
			const { top: divTop } = qs('#asset-list [name="asset-' + assetId + '"]').getBoundingClientRect();
			const frame = qs('#asset-list').firstParent('.util-overflow-frame');

			if(frame !== null && frame.scrollHeight > frame.clientHeight) {

				const { top: frameTop } = frame.getBoundingClientRect();

				window.scrollTo({top: frameTop - mainTop, behavior: 'smooth'});
				frame.scrollTo({top: divTop - frameTop + frame.scrollTop - stickyHeight, behavior: 'smooth'});

			} else {
				window.scrollTo({top: divTop - mainTop - stickyHeight, behavior: 'smooth'});
			}
		}

	}

}

document.delegateEventListener('autocompleteBeforeQuery', '#panel-asset-expense [data-asset-expense]', function(e) {

	const excludedOperations = [];
	qsa('#panel-asset-expense .autocomplete-items [name="operation[]"]', node => excludedOperations.push(node.value));
	e.detail.body.append('excludedOperations', excludedOperations);

});

document.delegateEventListener('autocompleteUpdate', '#panel-asset-expense [data-asset-expense]', function() {
	AssetExpense.update();
});

document.delegateEventListener('input', '#panel-asset-expense .autocomplete-items [data-asset-expense-amount]', function() {
	AssetExpense.updateTotal();
});

class AssetExpense {

	/**
	 * Le champ « Imputé » arrive désactivé avec sa ligne : la liste des résultats vit dans le formulaire,
	 * et chaque ligne proposée y porterait sinon son montant dans le POST.
	 */
	static update() {

		qsa('#panel-asset-expense .autocomplete-items [data-asset-expense-amount]', node => node.removeAttribute('disabled'));

		AssetExpense.updateTotal();

	}

	static updateTotal() {

		let total = 0;
		let count = 0;

		qsa('#panel-asset-expense .autocomplete-items [data-asset-expense-amount]', node => {
			total += parseFloat(node.value) || 0;
			count++;
		});

		qs('#panel-asset-expense [data-asset-expense-total]').innerHTML = money(Math.round(total * 100) / 100);

		const submit = qs('#panel-asset-expense [data-asset-expense-submit]');
		submit.innerHTML = (count > 1) ? submit.dataset.labelSeveral.replace('{count}', count) : submit.dataset.labelOne;

	}

}
