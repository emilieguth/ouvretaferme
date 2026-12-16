document.delegateEventListener('panelClose', '#panel-operation-view', function() {

	if(qs('body').dataset.touch === 'yes') {
		return;
	}

	qs('body').classList.remove('operation-view-panel-open');
});

document.delegateEventListener('panelAfterShow', '#panel-operation-view', function() {

	if(qs('body').dataset.touch === 'yes') {
		return;
	}

	qs('body').classList.add('operation-view-panel-open');
	const style =  document.createElement('style');
	style.id = 'series-selector-style';
	style.innerHTML = ':root { --nav-width: 25rem; }';

	qs('#panel-operation-view').append(style);
})

document.delegateEventListener('focus', '.operation-create [name^="amount"], .operation-create [name^="vat"]', function() {
	if(['number', 'input'].indexOf(this.type) !== -1) {
		this.select();
	}
});

document.delegateEventListener('autocompleteBeforeQuery', '[data-third-party="bank-cashflow-allocate"]', function(e) {
	if(e.detail.input.firstParent('form').qs('[name="id"]') === null) {
		return;
	}
	const cashflowId = e.detail.input.firstParent('form').qs('[name="id"]').value;
	e.detail.body.append('cashflowId', cashflowId);
});

// Une saisie depuis un justificatif propose de créer le tiers qu'il nomme
document.delegateEventListener('autocompleteBeforeQuery', '[data-third-party="journal-operation-create"]', function(e) {
	const proof = e.detail.input.firstParent('form').qs('[name="proof"]');
	if(proof === null) {
		return;
	}
	e.detail.body.append('origin', 'panel');
	e.detail.body.append('proof', proof.value);
});


document.delegateEventListener('autocompleteBeforeQuery', '[data-description="journal-operation-create"], [data-description="journal-operation-update"], [data-description="bank-cashflow-allocate"]', function(e) {

	if(
		e.detail.input.firstParent('div.operation-create').qs('[name^="thirdParty["]') === null &&
		(Operation.isCashReceipts() === false || e.detail.input.firstParent('div.operation-create').qs('[name^="accountLabel["]') === null)
	) {
		return;
	}

	const thirdParty = e.detail.input.firstParent('div.operation-create').qs('[name^="thirdParty["]').getAttribute('value');
	e.detail.body.append('thirdParty', thirdParty);

	if(Operation.isCashReceipts() === false) {
		const accountLabel = e.detail.input.firstParent('div.operation-create').qs('[name^="accountLabel["]').value;
		e.detail.body.append('accountLabel', accountLabel);

	}

});

document.delegateEventListener('autocompleteBeforeQuery', '[data-account-number="journal-operation-create"], [data-account-number="journal-operation-update"], [data-account-number="bank-cashflow-allocate"]', function(e) {

	if(e.detail.input.firstParent('div.operation-create').qs('[name^="thirdParty["]') !== null) {
		const thirdParty = e.detail.input.firstParent('div.operation-create').qs('[name^="thirdParty["]').getAttribute('value');
		e.detail.body.append('thirdParty', thirdParty);
	}

	// La grille du livre des recettes n'a pas de journal
	if(Operation.isCashReceipts() === false) {
		const journalCode = qs('select[name="journalCode"]').value;
		if(journalCode) {
			e.detail.body.append('journalCode', journalCode);
		}
	}

	const date = e.detail.input.firstParent('div.operation-create').qs('[name^="date["]');
	if(date !== null && date.value) {
		e.detail.body.append('breakdownDate', date.value);
	}

	Array.from(qsa('div.operation-create [name^="account["]')).map(element => e.detail.body.append('accountAlready[]', element.value ? parseInt(element.value) : ''));

	// Au livre des recettes, la saisie ouverte d'un onglet cherche dans ses comptes, et l'opération bancaire ouvre aux siens
	if(Operation.isCashReceipts()) {

		const form = e.detail.input.firstParent('form');

		(form.dataset.classPrefixes || '')
			.split(',')
			.filter(prefix => prefix !== '')
			.forEach(prefix => e.detail.body.append('classPrefixes[]', prefix));

		if(form.dataset.cashflow === '1') {
			e.detail.body.append('fromBank', 1);
		}

	}
});

document.delegateEventListener('change', '[data-payment-method="journal-operation-create"]', function() {
	Operation.refreshCashHint(this.dataset.index);
});

document.delegateEventListener('autocompleteBeforeQuery', '[data-account-label="journal-operation-create"], [data-account-label="journal-operation-update"], [data-account-label="bank-cashflow-allocate"]', function(e) {

	if(e.detail.input.firstParent('div.operation-create').qs('[name^="thirdParty["]') !== null) {
		const thirdParty = e.detail.input.firstParent('div.operation-create').qs('[name^="thirdParty["]').getAttribute('value');
		e.detail.body.append('thirdParty', thirdParty);
	}

	if(e.detail.input.firstParent('div.operation-create').qs('[name^="accountNumber["]') !== null) {
		const accountNumber = e.detail.input.firstParent('div.operation-create').qs('[name^="accountNumber["]').getAttribute('value');
		e.detail.body.append('accountNumber', accountNumber);
	}

});

document.delegateEventListener('autocompleteBeforeQuery', '[data-asset="journal-operation-create"], [data-asset="journal-operation-update"], [data-asset="bank-cashflow-allocate"]', function(e) {

	if(e.detail.input.firstParent('div.operation-create').qs('[name^="accountLabel["]') !== null) {
		const accountLabel = e.detail.input.firstParent('div.operation-create').qs('[name^="accountLabel["]').getAttribute('value');
		e.detail.body.append('accountLabel', accountLabel);
	}

	if(e.detail.input.firstParent('div.operation-create').qs('[name^="account["]') !== null) {
		const account = e.detail.input.firstParent('div.operation-create').qs('[name^="account["]').getAttribute('value');
		e.detail.body.append('account', account);
	}

	// Les cessions réglées se cherchent parmi celles du tiers de la ligne
	if(e.detail.input.firstParent('div.operation-create').qs('[name^="thirdParty["]') !== null) {
		const thirdParty = e.detail.input.firstParent('div.operation-create').qs('[name^="thirdParty["]').getAttribute('value');
		e.detail.body.append('thirdParty', thirdParty);
	}

});

// Les biens proposés en frais sont ceux qui ne sont pas sortis avant la date de la ligne
document.delegateEventListener('autocompleteBeforeQuery', '[data-expense="journal-operation-create"], [data-expense="journal-operation-update"], [data-expense="bank-cashflow-allocate"]', function(e) {

	const date = e.detail.input.firstParent('div.operation-create').qs('[name^="date["]');

	if(date !== null) {
		e.detail.body.append('date', date.value);
	}

});

document.delegateEventListener('autocompleteSelect', '[data-settlement]', function() {
	Operation.refreshVatFlip(this.firstParent('div.operation-create'));
});

document.delegateEventListener('autocompleteUpdate', '[data-settlement]', function() {
	Operation.refreshVatFlip(this.firstParent('div.operation-create'));
});

// Seul un 462 au crédit est un règlement : changer le sens d'une ligne fait paraître ou disparaître sa bascule
document.delegateEventListener('change', '#bank-cashflow-allocate [name^="type["]', function() {
	Operation.refreshVatFlip(this.firstParent('div.operation-create'));
	Operation.refreshSale(this.firstParent('div.operation-create'));
});

// La fiche vendue choisie sur un produit de cession porte la règle et le taux de sa vente, décidés par le serveur
document.delegateEventListener('autocompleteSelect', '[data-sale]', function(e) {

	const index = this.dataset.index;

	if(Operation.hasVat() && e.detail.vatRule !== undefined) {

		qsa('select[name="vatRule[' + index + ']"] option', node => node.removeAttribute('selected'));
		qs('select[name="vatRule[' + index + ']"] option[value="' + e.detail.vatRule + '"]').setAttribute('selected', 'selected');
		qs('select[name="vatRule[' + index + ']"]').value = e.detail.vatRule;

		qs('[name="vatRate[' + index + ']"]').value = e.detail.vatRate;

		OperationAmount.calculateFromVatRateAuto(index);
		OperationAmount.checkAmounts(index);

		// Les valeurs posées sans geste de l'utilisateur s'éclairent. Le voile occupe le ::after du cadre du
		// champ, un champ de saisie n'en ayant pas.
		['vatRule', 'vatRate', 'amount', 'vatValue'].forEach(field => {

			const input = qs('[name="' + field + '[' + index + ']"]');

			if(input !== null) {
				MainJuiciness.flash(input.closest('.input-group') ?? input.parentElement);
			}

		});

	}

	// L'acquéreur de la fiche, sur une ligne qui n'a pas encore de tiers : celui que l'utilisateur a déjà
	// choisi reste le sien. Le choix passe par l'autocomplétion, qui le recopie sur les lignes suivantes.
	if(e.detail.thirdParty !== undefined) {

		const thirdParty = qs('[data-autocomplete-field="thirdParty[' + index + ']"]');

		if(
			thirdParty !== null &&
			thirdParty.disabled === false &&
			(qs('[name="thirdParty[' + index + ']"]')?.getAttribute('value') ?? '') === ''
		) {
			AutocompleteField.apply(thirdParty, e.detail.thirdParty);
			MainJuiciness.flash(thirdParty.closest('.input-group') ?? thirdParty.parentElement);
		}

	}

	// Une fiche sinistrée demande la date d'accord de l'assureur, que le serveur dit seul
	qs('[data-wrapper="indemnityDate[' + index + ']"]')?.classList.toggle('hide', e.detail.isIndemnityDateAsked !== true);

	// La date que la fiche garde déjà, d'un 757 détaché, prime sur celle de la ligne
	if(e.detail.indemnityDate) {
		qs('[name="indemnityDate[' + index + ']"]').value = e.detail.indemnityDate;
	}

	Operation.refreshSale(this.firstParent('div.operation-create'));

});

document.delegateEventListener('autocompleteUpdate', '[data-sale]', function() {
	Operation.refreshSale(this.firstParent('div.operation-create'));
});

// La pièce de la vente porte la date de chaque écriture
document.delegateEventListener('change', '#bank-cashflow-allocate [name^="date["]', function() {
	Operation.refreshSale(this.firstParent('div.operation-create'));
});

document.delegateEventListener('autocompleteSource', '[data-account-label="journal-operation-create"], [data-account-label="journal-operation-update"], [data-account-label="bank-cashflow-allocate"]', function(e) {

	if(e.detail.results.length === 1 && e.target.value.length === 0) {
		const index = e.detail.input.getAttribute('data-index');
		const inputElement = qs('input[data-wrapper="accountLabel['+ index +']"]');
		AutocompleteField.apply(inputElement, e.detail.results[0]);
	}

});

document.delegateEventListener('autocompleteSelect', '[data-account-number="journal-operation-create"], [data-account-number="journal-operation-update"], [data-account-number="bank-cashflow-allocate"]', function(e) {

	const index = e.detail.input.getAttribute('data-index');
	const vatKept = e.detail.input.firstParent('div.operation-create')?.dataset.vatKept;

	if(e.detail.value.length !== 0) {

		Operation.updateType(e.detail);

		if(Operation.hasVat() && vatKept === 'rate') {

			qsa('select[name="vatRule[' + index + ']"] option', node => node.removeAttribute('selected'));
			qs('select[name="vatRule[' + index + ']"] option[value="' + (e.detail.vatRule ?? '') + '"]').setAttribute('selected', 'selected');

		} else if(Operation.hasVat() && vatKept === undefined) {

			if(!e.detail.vatClass) {

				const targetVatValue = qs('[name="vatValue[' + index + ']"');
				CalculationField.setValue(targetVatValue, 0);
				qs('[data-index="' + index + '"][data-field="vatRate"]').value = 0;

			}

			// On réinitialise le choix du code TVA
			qsa('select[name="vatRule[' + index + ']"] option', node => node.removeAttribute('selected'));
			qs('select[name="vatRule[' + index + ']"] option[value="' + (e.detail.vatRule ?? '') + '"]').setAttribute('selected', 'selected');

			Operation.updateVAT(index, e.detail);
			
			OperationAmount.calculateFromVatRateAuto(index);

		}

		if(e.detail.journalCode && Operation.isCashReceipts() === false && !qs('[name="journalCode"]').value) {
			qs('[name="journalCode"]').value = e.detail.journalCode;
		}

		if(Operation.isCashReceipts() === false) {
			qs('[data-account-label="' + this.dataset.accountNumber + '"][data-index="' + index + '"]').focus();
		}

	} else {

		if(Operation.hasVat() && vatKept === undefined) {
			Operation.resetVat(index);
		}

		Operation.resetAccountLabel(index);

	}

	Operation.checkAutocompleteStatus(e);

	// La grille du livre des recettes n'a pas de champ de compte : le champ d'immobilisation suit le numéro
	if(Operation.isCashReceipts()) {
		Operation.refreshAssetField(parseInt(index), e.detail.value, this.dataset.accountNumber);
	}

	Operation.refreshVatRuleWarning(index);

	Operation.refreshBankAccountWarning(index, e.detail.value);

	Operation.refreshLoanWarning(index);

	Operation.refreshVatRules(index);

	OperationAmount.checkAmounts(index);

});

// Un numéro tapé sans choisir de ligne ne poste aucun compte. Quand un seul compte du plan porte exactement ce numéro,
// le quitter le choisit, comme un clic sur sa ligne. La liste survolée au moment de quitter le champ est celle où
// l'utilisateur choisit lui-même : le choix se laisse à son clic.
document.delegateEventListener('autocompleteSource', '[data-account-number="journal-operation-create"], [data-account-number="journal-operation-update"], [data-account-number="bank-cashflow-allocate"]', function(e) {

	const query = e.detail.query.trim();
	const results = e.detail.results.filter(result => String(result.value) === query);

	this.accountExact = (results.length === 1) ? {query: query, result: results[0]} : null;

});

document.delegateEventListener('focusout', '[data-account-number="journal-operation-create"], [data-account-number="journal-operation-update"], [data-account-number="bank-cashflow-allocate"]', function() {

	const query = this.value.trim();

	if(
		query === '' ||
		AutocompleteField.chosen[this.id] === this.value ||
		(this.accountExact ?? null) === null ||
		this.accountExact.query !== query
	) {
		return;
	}

	const dropdown = AutocompleteField.getDropdown(this);

	if(dropdown !== null && dropdown.matches(':hover')) {
		return;
	}

	AutocompleteField.apply(this, this.accountExact.result);

});

/* Le champ d'immobilisation suit le numéro de compte, pas le compte : c'est le premier que
   l'utilisateur remplit, et le second peut rester vide. */
document.delegateEventListener('autocompleteSelect', '[data-account-label="journal-operation-create"], [data-account-label="journal-operation-update"], [data-account-label="bank-cashflow-allocate"]', function(e) {

	Operation.refreshAssetField(parseInt(this.dataset.index), e.detail.value, this.dataset.accountLabel);
	Operation.togglePaymentRows(parseInt(this.dataset.index), e.detail.value);
	Operation.refreshLoanWarning(this.dataset.index);

});

document.delegateEventListener('autocompleteUpdate', '[data-third-party="journal-operation-create"], [data-third-party="journal-operation-update"], [data-third-party="bank-cashflow-allocate"]', function(e) {
	Operation.checkAutocompleteStatus(e);
});

document.delegateEventListener('autocompleteSelect', '[data-third-party="journal-operation-create"], [data-third-party="journal-operation-update"], [data-third-party="bank-cashflow-allocate"]', function(e) {

	const index = parseInt(this.dataset.index);

	if(this.disabled) {
		return;
	}

	Operation.checkAutocompleteStatus(e);
	Operation.updateThirdParty(index, e.detail);
	Operation.refreshSettlementFields();
});

document.delegateEventListener('change', '#operation-create-list div.operation-create[data-index="0"] [name]', function(e) {

	const name = this.getAttribute('name');
	const separator = name.indexOf('[');

	if(separator === -1) {
		return;
	}

	const field = name.substring(0, separator);

	if(field === 'thirdParty') {
		return;
	}

	Operation.descendFromFirst(field, this.value);

});

document.delegateEventListener('autocompleteSelect', '[data-description="journal-operation-create"][data-index="0"], [data-description="bank-cashflow-allocate"][data-index="0"]', function(e) {

	Operation.descendFromFirst('description', e.detail.itemText);

});

document.delegateEventListener('autocompleteSelect', '[data-third-party="journal-operation-create"], [data-third-party="bank-cashflow-allocate"]', function(e) {

	Operation.descendThirdPartyFrom(Number(this.dataset.index), e.detail.value, e.detail.itemText);

});

document.delegateEventListener('change', '.operation-general [name="commonDate"], .operation-general [name="commonDocument"]', function() {

	Operation.spreadCommon(false);

});

document.delegateEventListener('autocompleteSelect', '[data-common-third-party]', function() {

	Operation.spreadCommon(false);

});

// Un tiers effacé au clavier ne se signale par aucun choix : sa valeur part à la recherche suivante, juste avant `autocompleteBeforeQuery` (form.js)
document.delegateEventListener('autocompleteBeforeQuery', '[data-common-third-party]', function() {

	Operation.spreadCommon(false);

});

// Une confirmation refusée (lime.js, [data-confirm]) arrête le clic avant que la case change : `change` ne part pas
document.delegateEventListener('change', '.operation-general [data-common-toggle]', function() {

	Operation.toggleCommon(this.checked);

});

document.delegateEventListener('click', '.operation-general [data-payment-unfold]', function() {

	const general = this.firstParent('.operation-general');

	general.removeAttribute('data-payment-folded');
	general.qs('.operation-general-payment input, .operation-general-payment select').focus();

});

document.delegateEventListener('change', '#operation-create-list [name^="date["], #operation-create-list [name^="document["]', function() {

	Operation.refreshCommonConfirm();

});

document.delegateEventListener('autocompleteSelect', '#operation-create-list [data-autocomplete-field^="thirdParty["]', function() {

	Operation.refreshCommonConfirm();

});

// Un tiers effacé se lit ici, comme le tiers commun plus haut
document.delegateEventListener('autocompleteBeforeQuery', '#operation-create-list [data-autocomplete-field^="thirdParty["]', function() {

	Operation.refreshCommonConfirm();

});

document.delegateEventListener('change', '[data-date="journal-operation-create"][data-accounting-type="cash"]', function(e) {

	Operation.copyDate(e);

});

document.delegateEventListener('change', '[data-field="amount"]', function() {

	const index = this.dataset.index;

	OperationAmount.calculateFromAmount(index);
	OperationAmount.checkAmounts(index);
	Operation.refreshVatFlip(this.firstParent('div.operation-create'));
	Operation.refreshSale(this.firstParent('div.operation-create'));

});

document.delegateEventListener('change', '[data-field="amountIncludingVAT"]', function() {

	const index = this.dataset.index;

	OperationAmount.calculateFromAmountIncludingVAT(index);
	OperationAmount.checkAmounts(index);
	Operation.refreshSale(this.firstParent('div.operation-create'));

});

document.delegateEventListener('change', '[data-field="vatRate"]', function() {

	const index = this.dataset.index;

	OperationAmount.calculateFromVatRate(index);
	OperationAmount.checkAmounts(index);
	Operation.refreshSale(this.firstParent('div.operation-create'));

});

document.delegateEventListener('change', '[data-field="vatValue"]', function() {

	const index = this.dataset.index;

	OperationAmount.checkAmounts(index);
	Operation.refreshSale(this.firstParent('div.operation-create'));

});

document.delegateEventListener('change', '[data-field="vatRule"]', function() {

	const index = this.dataset.index;

	Operation.refreshVatRuleWarning(index);

	if(this.value === 'vat-auto-liquidation') {

		if(Operation.isCashflow() === false) {

			const targetAmount = qs('[name="amount[' + index + ']"');
			const amount = CalculationField.getValue(targetAmount) || 0;

			OperationAmount.updateAmount(index, 'amountIncludingVAT', amount);

		} else {

			const targetAmountIncludingVAT = qs('[name="amountIncludingVAT[' + index + ']"');
			const amountIncludingVAT = CalculationField.getValue(targetAmountIncludingVAT) || 0;

			OperationAmount.updateAmount(index, 'amount', amountIncludingVAT);

		}

	} else if(Operation.isCashflow() === false) {
		OperationAmount.calculateFromAmount(index);
	} else {
		OperationAmount.calculateFromAmountIncludingVAT(index);
	}

	OperationAmount.checkAmounts(index);

});

// Le panneau qui supprime ou dissocie les écritures d'une opération bancaire (CashflowUi::getDeallocate()) et la
// porte de l'assujettissement (HasVatUi::getPanel()) reprennent l'identifiant du panneau de saisie sans en porter
// la grille : rien à recompter, et Operation.refreshTabDetails() n'y trouverait pas d'onglets.
document.delegateEventListener('panelAfterPaint', '#panel-journal-operation-create, #panel-journal-operation-update, #panel-bank-cashflow-allocate', function() {

	if(this.qs('.operation-create-tabs') === null) {
		return;
	}

	OperationAmount.refreshBalance();

});

// Seule la réponse à l'envoi juge la pièce : une autocomplétion ou un ajout d'écriture qui répond pendant
// la saisie ne doit ni rouvrir l'onglet refusé ni marquer l'écart. Un envoi a pour déclencheur son bouton,
// ou le formulaire lui-même (form.js).
document.addEventListener('ajaxAfterFetch', e => {

	const trigger = e.detail.trigger ?? null;
	const isSubmit = (trigger instanceof HTMLFormElement || trigger?.type === 'submit');
	const form = isSubmit ? trigger.closest('form') : null;

	if(form === null || form.isConnected === false) {
		return;
	}

	if(form.qs('.operation-create-tabs') !== null) {
		Operation.refreshTabErrors(form);
		Operation.selectTabFailed(form);
	}

	if(e.detail.failed) {
		OperationAmount.refuseBalance(form);
	}

});

// Le navigateur refuse l'envoi sans rien montrer quand le champ qu'il rejette est dans un onglet masqué,
// faute de pouvoir le désigner : l'onglet s'ouvre avant qu'il le cherche. Seul compte le premier champ
// rejeté, celui que le navigateur désigne. L'événement ne bulle pas.
document.addEventListener('invalid', e => {

	const column = e.target.closest('.operation-create-tabs .operation-create[data-index]');

	if(
		column !== null &&
		column.classList.contains('selected') === false &&
		Array.from(e.target.form.elements).find(element => element.willValidate && element.validity.valid === false) === e.target
	) {
		Lime.Tab.select(column.firstParent('.operation-create-tabs').qs('.tab-item[data-tab="' + column.dataset.index + '"]'), false);
	}

}, true);

document.delegateEventListener('change', '[data-field="type"]', function () {

	const index = this.dataset.index;

	OperationAmount.checkAmounts(index);
	Operation.refreshVatRules(index);

});

class Operation {

	static refreshBankAccountWarning(index, accountNumber) {

		const warning = qs('[data-bank-account-warning][data-index="' + index + '"]');

		if(warning === null) {
			return;
		}

		warning.classList.toggle('hide', warning.dataset.bankAccountWarning.split(' ').includes(accountNumber) === false);

	}

	/**
	 * Au livre, une ligne ne propose que les règles de TVA de son sens, données par le rendu du champ. La
	 * règle déjà choisie reste affichée, même hors de la liste : c'est celle que l'écriture porte.
	 */
	static refreshVatRules(index) {

		const select = qs('select[data-field="vatRule"][data-index="' + index + '"]');

		if(select === null || select.dataset.rulesCredit === undefined) {
			return;
		}

		const type = qs('[name="type[' + index + ']"]:checked')?.value ?? null;
		const rules = type === 'credit' ? select.dataset.rulesCredit : (type === 'debit' ? select.dataset.rulesDebit : null);
		const allowed = rules === null ? null : rules.split(',');

		select.qsa('option', option => {
			option.hidden = (allowed !== null && option.value !== '' && option.value !== select.value && allowed.includes(option.value) === false);
		});

	}

	/**
	 * Une ligne réglée en espèces renvoie au cahier de caisse, quand la structure en tient un : la phrase
	 * vient du rendu de la saisie (OperationWriteUi::getCashRegisterHint()).
	 */
	static refreshCashHint(index) {

		const hint = qs('[data-cash-hint][data-index="' + index + '"]');
		const template = qs('#operation-cash-register-hint');

		if(hint === null) {
			return;
		}

		const method = qs('[name="paymentMethod[' + index + ']"]')?.value || '';
		const isCash = (template !== null && method !== '' && method === template.dataset.cashMethod);

		hint.innerHTML = isCash ? template.innerHTML : '';
		hint.classList.toggle('hide', isCash === false);

	}

	/**
	 * Le renvoi aux emprunts suit le compte de l'écriture : son numéro quand il prolonge la classe choisie, la
	 * classe sinon, puisqu'un numéro resté d'une classe précédente ne vaut plus. Un emprunt répond à tout compte
	 * qui commence son numéro, comme pour `LoanLib::getByAccounts()`. Les blocs viennent du rendu de la
	 * saisie (OperationWriteUi::getLoanWarnings()), absents quand les liens vers les emprunts sont fermés.
	 */
	static refreshLoanWarning(index) {

		const warning = qs('[data-loan-warning][data-index="' + index + '"]');
		const warnings = qs('#operation-loan-warnings');

		if(warning === null || warnings === null) {
			return;
		}

		const accountNumber = qs('[name="accountNumber[' + index + ']"]')?.value || '';
		const accountLabel = qs('[name="accountLabel[' + index + ']"]')?.value || '';
		const account = (accountLabel !== '' && accountLabel.startsWith(accountNumber)) ? accountLabel : accountNumber;

		const belongsTo = classes => classes
			.split(',')
			.filter(accountClass => accountClass !== '')
			.some(accountClass => account.startsWith(accountClass));

		let blocks = [];

		if(belongsTo(warnings.dataset.loanClasses) && belongsTo(warnings.dataset.loanExcludedClasses) === false) {

			blocks = Array.from(warnings.querySelectorAll('[data-loan-account]'))
				.filter(block => block.dataset.loanAccount.startsWith(account));

			if(blocks.length === 0) {
				blocks = [warnings.querySelector('[data-loan-none]')];
			}

		} else if(belongsTo(warnings.dataset.loanInterestClasses)) {
			blocks = Array.from(warnings.querySelectorAll('[data-loan-interest]'));
		}

		warning.innerHTML = blocks.map(block => '<div>' + block.innerHTML + '</div>').join('');
		warning.classList.toggle('hide', blocks.length === 0);

	}

	/**
	 * L'avertissement de régime de TVA ne s'affiche qu'une fois la règle ET le compte connus : une
	 * acquisition autoliquidée ne pose problème que si elle porte sur des biens.
	 */
	static refreshVatRuleWarning(index) {

		const warning = qs('[data-vat-rule-warning][data-index="' + index + '"]');

		if(warning === null) {
			return;
		}

		const rule = qs('[data-field="vatRule"][data-index="' + index + '"]');
		const account = qs('[name="accountLabel[' + index + ']"]');
		const accountLabel = account === null ? '' : (account.value || account.getAttribute('value') || '');

		const isAutoLiquidation = (rule !== null && rule.value === 'vat-auto-liquidation');

		warning.classList.toggle('hide', isAutoLiquidation === false || Operation.isGoodsAccount(warning, accountLabel) === false);

	}

	static isGoodsAccount(warning, accountLabel) {

		const trimmed = accountLabel.replace(/^0+|0+$/g, '');

		if(trimmed === '') {
			return false;
		}

		const belongsTo = classes => (classes || '')
			.split(',')
			.filter(accountClass => accountClass !== '')
			.some(accountClass => trimmed.startsWith(accountClass.replace(/0+$/, '')));

		return belongsTo(warning.dataset.goodsClasses) && belongsTo(warning.dataset.serviceClasses) === false;

	}

	static updateDocument(nextDocument) {

		if(!nextDocument) {
			return;
		}

		const target = qs('[name="journalCode"]').value;
		const ids = qs('[name="journal-auto"]').value.split(',').filter(id => id !== '');

		if(ids.length === 0 || ids.indexOf(target) === -1) {
			return;
		}

		qsa('[data-field="document"]', node => !node.value ? node.value = nextDocument : '');

	}

	static toggleCorrect(index) {

		const isChecked = qs('[data-check-amount="0"][data-index="' + index + '"]').isHidden();

		if(isChecked) {

			qs('[data-check-amount="0"][data-index="' + index + '"]').removeHide();
			qs('[data-check-amount="1"][data-index="' + index + '"]').hide();
			qs('[data-check-amount-help="0"][data-index="' + index + '"]').removeHide();

		} else {

			qs('[data-check-amount="0"][data-index="' + index + '"]').hide();
			qs('[data-check-amount="1"][data-index="' + index + '"]').removeHide();
			qs('[data-check-amount-help="0"][data-index="' + index + '"]').hide();

		}

	}

	static open(id) {
		qs('a[data-view-operation="' + id + '"]').click();
	}

	/**
	 * La case cochée est celle de la première ligne du groupe, la modification porte sur le groupe
	 * entier : toutes ses lignes se colorent, pas seulement celle qui porte la case.
	 */
	static changeBatchSelection(checkbox) {

		const row = checkbox.firstParent('.util-table-row');

		if(row !== null && row.dataset.hash) {
			Operation.markGroup(row.dataset.hash, 'util-tr-group-selected', checkbox.checked);
		}

		Batch.changeSelection('#batch-operation', null);

	}

	static hideBatchSelection() {

		qsa('.journal-list > .util-tr-group-selected', node => node.classList.remove('util-tr-group-selected'));

		Batch.hideSelection('#batch-operation');

	}

	static markGroup(hash, className, on) {

		qsa('.journal-list > [data-hash="' + CSS.escape(hash) + '"]', node => node.classList.toggle(className, on));

	}

	/**
	 * Survoler une ligne éclaire tout son groupe : le geste qu'on s'apprête à poser sur elle
	 * emportera les autres, autant les voir avant de cliquer. Un seul écouteur délégué plutôt
	 * qu'un par ligne, le journal en affiche jusqu'à 300. La liste ne porte pas util-table-hover
	 * quand elle se sélectionne par groupe : seul le fond du groupe suit le curseur.
	 */
	static bindGroupHover(table) {

		if(table === null || table.dataset.groupHover === 'yes') {
			return;
		}

		table.dataset.groupHover = 'yes';

		let current = null;

		const leave = () => {
			if(current !== null) {
				Operation.markGroup(current, 'util-tr-group-hover', false);
				current = null;
			}
		};

		table.addEventListener('mouseover', (e) => {

			// closest et non firstParent : celui-ci ne regarde que les ancêtres, et le survol
			// passe par la ligne elle-même quand le curseur touche sa bordure.
			const hash = e.target.closest('.util-table-row[data-hash]')?.dataset.hash ?? null;

			if(hash !== current) {
				leave();
				if(hash !== null) {
					current = hash;
					Operation.markGroup(hash, 'util-tr-group-hover', true);
				}
			}

		});

		table.addEventListener('mouseleave', leave);

	}

	static hasVat() {
		return parseBool(qs('form[data-has-vat]').dataset.hasVat);
	}

	static isCashReceipts() {
		return parseBool(qs('form[data-is-cash-receipts]').dataset.isCashReceipts);
	}

	// La classe Cashflow reste chargée après une visite de la banque en navigation ajax : c'est le
	// formulaire qui dit d'où vient la saisie.
	static isCashflow() {
		return parseBool(qs('form[data-cashflow]').dataset.cashflow);
	}

	static preFillNewOperation() {

		Operation.getDescendFields().forEach((field) => {

			const source = qs('[name="' + field + '[0]"]');

			if(source === null) {
				return;
			}

			if(field === 'thirdParty') {

				const index = Operation.getThirdPartySourceIndex();
				const label = qs('[data-autocomplete-field="thirdParty[' + index + ']"]');

				if(label !== null) {
					Operation.descendThirdPartyFrom(index, qs('[name="thirdParty[' + index + ']"]').value, label.value);
				}

				return;

			}

			Operation.descendFromFirst(field, source.value);

		});

	}

	static DESCEND_FIELDS = ['date', 'description', 'document', 'thirdParty', 'paymentDate', 'paymentMethod'];

	// En saisie commune, la date, la pièce et le tiers viennent du bloc général et non de l'écriture #1 (spreadCommon)
	static getDescendFields() {

		if(qs('.operation-general[data-common]') === null) {
			return Operation.DESCEND_FIELDS;
		}

		return Operation.DESCEND_FIELDS.filter(field => ['date', 'document', 'thirdParty'].includes(field) === false);

	}

	static isDescendTarget(target) {

		if(target.dataset.descendLock === '1') {
			return false;
		}

		if(target.value === '') {
			return true;
		}

		if(target.value === target.dataset.descended) {
			return true;
		}

		return (target.getAttribute('value') !== null && target.value === target.getAttribute('value'));

	}

	static descendFromFirst(field, value) {

		const list = qs('#operation-create-list');

		if(list === null || Operation.getDescendFields().includes(field) === false) {
			return;
		}

		list.qsa('[name^="' + field + '["]', (target) => {

			if(target.getAttribute('name') === field + '[0]' || target.value === value) {
				return;
			}

			if(Operation.isDescendTarget(target) === false) {
				return;
			}

			target.value = value;
			target.dataset.descended = value;
			target.dispatchEvent(new Event('change', {bubbles: true}));

		});

	}

	// Depuis la fiche d'un justificatif, la ligne du payeur ouvre la grille, et son tiers est celui qui a payé
	// (fournisseur, salarié, associé), pas forcément celui des charges : le tiers se reporte depuis la
	// première écriture qui n'est pas la sienne, comme lorsque le payeur fermait la grille.
	static getPayerIndex() {

		const payer = qs('#proof-paid-by[data-payer]');

		return (payer === null) ? null : Number(payer.dataset.payer);

	}

	static getThirdPartySourceIndex() {
		return (Operation.getPayerIndex() === 0) ? 1 : 0;
	}

	static descendThirdPartyFrom(index, value, itemText) {

		const list = qs('#operation-create-list');

		if(list === null || value === null || value === '' || isNaN(index) || Operation.getDescendFields().includes('thirdParty') === false) {
			return;
		}

		if(index === Operation.getPayerIndex()) {
			return;
		}

		list.qsa('[data-autocomplete-field^="thirdParty["]', (target) => {

			const targetIndex = Number(target.dataset.index);

			if(isNaN(targetIndex) || targetIndex <= index || target.value === itemText) {
				return;
			}

			if(Operation.isDescendTarget(target) === false) {
				return;
			}

			AutocompleteField.apply(target, {value: value, itemText: itemText});
			target.dataset.descended = itemText;

		});

	}

	/* En saisie commune, la date, la pièce et le tiers du bloc général s'écrivent sur chaque écriture, dont
	   les champs restent ceux que le serveur lit. Appelé avec `pull` quand les écritures viennent d'être
	   rendues : un champ commun encore vide reprend alors celui de l'écriture #1, que le serveur a rempli.
	   Le champ commun porte aussi les noms des champs de chaque écriture, pour que leurs erreurs
	   s'affichent sous lui ; c'est ici seulement qu'ils se posent et se retirent. */
	static spreadCommon(pull) {

		const general = qs('.operation-general');
		const list = qs('#operation-create-list');

		if(general === null || list === null || general.qs('.operation-general-common') === null) {
			return;
		}

		const isCommon = general.hasAttribute('data-common');
		const indexes = Array.from(list.qsa('.operation-create[data-index]:not(.operation-create-headers)')).map(column => column.dataset.index);

		['date', 'document', 'thirdParty'].forEach(field => {
			const wrapper = general.qs('[data-wrapper^="common' + field.charAt(0).toUpperCase() + field.slice(1) + '"]');
			wrapper.setAttribute('data-wrapper', [wrapper.dataset.wrapper.split(' ')[0]].concat(isCommon ? indexes.map(index => field + '[' + index + ']') : []).join(' '));
		});

		if(isCommon === false) {
			return;
		}

		const dateField = general.qs('[name="commonDate"]');
		const documentField = general.qs('[name="commonDocument"]');
		const thirdPartyField = general.qs('[data-common-third-party]');
		const first = indexes[0];

		if(pull) {

			list.qs('[name="date[' + first + ']"]', field => dateField.value ||= field.value);
			list.qs('[name="document[' + first + ']"]', field => documentField.value ||= field.value);

			const firstThirdParty = list.qs('[name="thirdParty[' + first + ']"]');
			const firstThirdPartyField = list.qs('[data-autocomplete-field="thirdParty[' + first + ']"]');

			if(
				general.qs('[name="commonThirdParty"]') === null &&
				firstThirdParty !== null && firstThirdParty.value !== '' &&
				Operation.followsCommonThirdParty(firstThirdPartyField)
			) {
				AutocompleteField.apply(thirdPartyField, {value: firstThirdParty.value, itemText: firstThirdPartyField.value});
			}

		}

		list.qsa('[name^="date["]', target => Operation.setCommonValue(target, dateField.value));
		list.qsa('[name^="document["]', target => Operation.setCommonValue(target, documentField.value));

		const thirdPartyValue = general.qs('[name="commonThirdParty"]');
		const value = (thirdPartyValue === null) ? '' : thirdPartyValue.value;

		list.qsa('[data-autocomplete-field^="thirdParty["]', target => {

			if(Operation.followsCommonThirdParty(target) === false) {
				return;
			}

			const current = list.qs('[name="' + target.dataset.autocompleteField + '"]');

			if((current === null ? '' : current.value) === value) {
				return;
			}

			AutocompleteField.apply(target, {value: value, itemText: (value === '') ? '' : thirdPartyField.value});
			target.dataset.descended = target.value;

		});

	}

	// Le tiers d'une écriture fermée ou celui de l'associé payeur ne suit pas le tiers commun, et ne le donne pas
	static followsCommonThirdParty(field) {
		return (field.disabled === false && field.hasAttribute('data-associate') === false);
	}

	static setCommonValue(target, value) {

		if(target.value === value) {
			return;
		}

		target.value = value;
		target.dataset.descended = value;
		target.dispatchEvent(new Event('change', {bubbles: true}));

	}

	/* Rejoindre la saisie commune applique à toutes les écritures la date, la pièce et le tiers de
	   l'écriture #1 : la case le fait confirmer quand elles en portent d'autres. */
	static toggleCommon(join) {

		const general = qs('.operation-general');

		if(join) {

			general.qsa('[name="commonDate"], [name="commonDocument"]', field => field.value = '');
			general.qsa('[name="commonThirdParty"]', field => field.remove());
			general.qsa('[data-common-third-party]', field => field.value = '');

			general.setAttribute('data-common', '');
			Operation.spreadCommon(true);
			Operation.refreshCommonConfirm();

		} else {

			general.removeAttribute('data-common');
			Operation.spreadCommon(false);
			Operation.refreshCommonConfirm();

		}

	}

	static refreshCommonConfirm() {

		const checkbox = qs('.operation-general [data-common-toggle]');
		const list = qs('#operation-create-list');

		if(checkbox === null || list === null) {
			return;
		}

		// Cochée, la case ne fait que quitter la saisie commune, ce qui ne perd rien
		if(checkbox.checked) {
			checkbox.removeAttribute('data-confirm');
			return;
		}

		const thirdParties = Array.from(list.qsa('[data-autocomplete-field^="thirdParty["]'))
			.filter(field => Operation.followsCommonThirdParty(field))
			.map(field => {
				// Une écriture sans tiers n'a pas de champ caché : son tiers vide compte comme une valeur
				const value = list.qs('[name="' + field.dataset.autocompleteField + '"]');
				return (value === null) ? '' : value.value;
			});

		const isDivergent = (
			new Set(thirdParties).size > 1 ||
			['date[', 'document['].some(prefix => new Set(Array.from(list.qsa('input[name^="' + prefix + '"]')).map(field => field.value)).size > 1)
		);

		if(isDivergent) {
			checkbox.setAttribute('data-confirm', checkbox.dataset.confirmText);
		} else {
			checkbox.removeAttribute('data-confirm');
		}

	}

	static resetAccountLabel(index) {

		if(Operation.isCashReceipts()) {
			return;
		}

		const element = qs('[data-wrapper="accountLabel['+ index +']"] a[class="autocomplete-empty"]');
		AutocompleteField.empty(element);

	}

	static resetVat(index) {

		qs('[data-wrapper="vatValue['+ index +']"] input').value = '';

	}

	static checkAutocompleteStatus(e) {

		const field = e.delegateTarget.dataset.autocompleteField;
		qs('[data-wrapper~="' + field + '"]', node => node.classList.remove('form-error-wrapper'));
		if(e.detail.value === undefined) {
			qs('[data-wrapper~="' + field + '"]', node => node.classList.add('form-error-wrapper'));
		}

	}
	static updateThirdParty(index, detail) {

		const columns = qs('[data-columns]').getAttribute('data-columns');

		detail.input.firstParent('form').qs('#add-operation').setAttribute('post-third-party', detail.value);

		for(let i = 0; i < columns; i++) {
			const dropdown = qs('[data-third-party][data-index="' + i + '"]');
			if(i !== index && dropdown.getAttribute('disabled') === '1' && dropdown.hasAttribute('data-associate') === false) {
				AutocompleteField.apply(dropdown, detail);
			}

		}
	}

	static deleteOperation(target) {

		const column = target.firstParent('.operation-create');

		qs('.operation-create-tabs .tab-item[data-tab="' + column.dataset.index + '"]').remove();
		column.remove();

		Operation.refreshTabs();

		const index = Number(qs('#add-operation').getAttribute('post-index'));
		qs('#add-operation').setAttribute('post-index', index - 1);
		qs('#add-operation').classList.remove('not-visible');

		Operation.showOrHideDeleteOperation();
		Operation.updateSingularPluralText();
		Operation.togglePaymentRows();

		OperationAmount.refreshBalance();

	}

	// Les onglets ne paraissent qu'au téléphone (operation.css). La sélection se repose à chaque appel,
	// une réponse pouvant reconstruire la colonne choisie, ou avoir retiré son onglet. Le détail se remplit
	// avant, parce qu'il élargit les onglets et que la sélection fait défiler la rangée jusqu'au sien.
	static refreshTabs() {

		const tabs = qs('.operation-create-tabs > .tabs-page-head > .tabs-item');

		Operation.refreshTabDetails();
		Operation.refreshTabErrors(tabs.firstParent('form'));

		Lime.Tab.select(tabs.qs('.tab-item.selected') ?? tabs.qs('.tab-item:last-child'), false);

	}

	// Le sens et le montant de chaque écriture, sous son nom : le montant TTC quand la grille porte la TVA
	static refreshTabDetails() {

		const tabs = qs('.operation-create-tabs > .tabs-page-head > .tabs-item');
		const form = tabs.firstParent('form');
		const field = Operation.hasVat() ? 'amountIncludingVAT' : 'amount';

		tabs.qsa('.tab-item', tab => {

			const index = tab.dataset.tab;
			const type = form.qs('[name="type[' + index + ']"]:checked');
			const amount = CalculationField.getValue(form.qs('[name="' + field + '[' + index + ']"]'));

			const detail = [];

			if(type !== null) {
				detail.push(type.firstParent('label').textContent.trim());
			}

			if(isNaN(amount) === false) {
				detail.push(money(amount));
			}

			tab.qs('.tab-item-detail').textContent = detail.join(' ');

		});

	}

	// Une écriture refusée l'est souvent sur un champ que l'onglet affiché ne montre pas : son onglet le
	// signale tant que sa colonne garde l'erreur, y compris quand une réponse a reconstruit la rangée.
	static refreshTabErrors(form) {

		form.qsa('.operation-create-tabs > .tabs-page-head > .tabs-item > .tab-item', tab => {
			const column = form.qs('.operation-create[data-index="' + tab.dataset.tab + '"]');
			tab.classList.toggle('operation-create-tab-failed', column.qs('.form-error-wrapper') !== null);
		});

	}

	// Après un envoi refusé, le premier onglet refusé s'ouvre, sauf si l'onglet affiché l'est déjà
	static selectTabFailed(form) {

		const tabs = form.qs('.operation-create-tabs > .tabs-page-head > .tabs-item');

		if(tabs.qs('.tab-item.selected.operation-create-tab-failed') === null && tabs.qs('.operation-create-tab-failed') !== null) {
			Lime.Tab.select(tabs.qs('.operation-create-tab-failed'), false);
		}

	}

	// Seulement pour la création
	static showOrHideDeleteOperation() {

		const operations = qsa('.operation-create-several-container .operation-create:not(.operation-create-headers)').length;

		if(operations > 1) {
			qsa('[data-operation-delete]', node => (Number(node.getAttribute('data-index')) === operations - 1) ? node.classList.remove('hide') : node.classList.add('hide'));
		}

		qs('.operation-create-several-container').setAttribute('data-columns', operations);

		Operation.updateSingularPluralText();
		Operation.spreadCommon(true);
		Operation.refreshCommonConfirm();

	}

	// Seulement pour la création
	static updateSingularPluralText() {

		const operations = qsa('.operation-create-several-container .operation-create:not(.operation-create-headers)').length;

		const submit = qs('.operation-create-several-container').closest('form').qs('button[type="submit"]');
		submit.innerHTML = submit.getAttribute(operations > 1 ? 'data-text-plural' : 'data-text-singular');

		if(qs('#panel-journal-operation-create-title')) {
			qs('#panel-journal-operation-create-title').innerHTML = qs('#panel-journal-operation-create-title').getAttribute(operations > 1 ? 'data-text-plural' : 'data-text-singular');
		}

	}

	static updateType(accountDetail) {

		const index = accountDetail.input.getAttribute('data-index');

		if(qs('[name="type[' + index + ']"]:checked') !== null) {
			return;
		}
		const classValue = parseInt(accountDetail.itemText.substring(0, 1));
		const value = [2, 4, 6].includes(classValue) ? 'debit' : 'credit';
		qs('[name="type[' + index + ']"][value="' + value + '"]').setAttribute('checked', true);

	}

	static updateVAT(index, accountDetail) {

		// Non soumis à la TVA
		if(Operation.hasVat() === false) {
			return;
		}

		qs('[name="vatRate[' + index + ']"]').value = accountDetail.vatRate;

	}

	static copyDate(e) {

		if(e.delegateTarget.value === null) {
			return;
		}

		const index = e.delegateTarget.getAttribute('data-index');
		const paymentDateElement = e.delegateTarget.firstParent('div.operation-create').qs('[name="paymentDate[' + index + ']"]');

		paymentDateElement.setAttribute('value', e.delegateTarget.value);

	}

	/* Le champ d'immobilisation d'une ligne suit son compte : il apparaît sur une immobilisation, une
	   subvention ou un produit de cession, et disparaît ailleurs. Le serveur seul en décide, pour que
	   le formulaire à l'affichage et le rejeu produisent le même markup. */
	static refreshAssetField(index, accountLabel, form) {

		const wrapper = qs('[data-wrapper="asset[' + index + ']"]');

		if(wrapper === null) {
			return;
		}

		const structure = qs('input[name="structure"]');

		if(structure === null) {
			return;
		}

		const thirdParty = qs('[name="thirdParty[' + index + ']"]')?.getAttribute('value') ?? '';
		const date = qs('[name="date[' + index + ']"]')?.value ?? '';
		const id = qs('[name="id[' + index + ']"]')?.value ?? '';

		const line = wrapper.firstParent('div.operation-create');

		new Ajax.Query()
			.trigger(line)
			.url('/journal/operation:assetField?structure=' + structure.value)
			.method('post')
			.body({
				index, accountLabel, form, thirdParty, date, id
			})
			.fetch()
			.then(() => {
				Operation.toggleAssetRow();
				Operation.refreshVatFlip(line);
				Operation.refreshSale(line);
			});

	}

	/* Les cessions proposées sur une créance de cession sont celles du tiers de la ligne : un tiers
	   changé reprend le champ, vide ou de règlement, sans toucher à une fiche désignée sur un autre
	   compte. */
	static refreshSettlementFields() {

		const form = qs('#bank-cashflow-allocate');

		if(form === null) {
			return;
		}

		form.qsa('[data-wrapper^="asset["]', wrapper => {

			if(wrapper.children.length > 0 && wrapper.qs('[data-settlement]') === null) {
				return;
			}

			const index = parseInt(wrapper.getAttribute('data-wrapper').match(/\[(\d+)\]/)[1]);
			const accountLabel = form.qs('[name="accountLabel[' + index + ']"]')?.getAttribute('value') ?? '';

			// Sans compte, le serveur ne rend aucun champ : le champ vide l'est déjà
			if(accountLabel === '') {
				return;
			}

			Operation.refreshAssetField(index, accountLabel, 'bank-cashflow-allocate');

		});

	}

	/* La bascule de TVA des règlements de cession se recalcule sur le serveur, depuis la base, comme
	   l'enregistrement la recalculera. Pendant le calcul, la bascule pâlit si elle montre déjà quelque
	   chose, et sinon la ligne d'écriture dont le geste la fait paraître. */
	static refreshVatFlip(line) {

		const container = qs('#operation-create-vat-flip');

		if(container === null) {
			return;
		}

		if(container.children.length === 0 && container.firstParent('form').qs('[data-settlement]') === null) {
			return;
		}

		const structure = qs('input[name="structure"]');

		new Ajax.Query()
			.trigger(container.children.length > 0 ? container : line)
			.url('/asset/:calculateVatFlip?structure=' + structure.value)
			.method('post')
			.body(new FormData(container.firstParent('form')))
			.fetch();

	}

	/* La pièce d'une vente saisie sur un produit de cession se calcule sur le serveur, depuis les montants
	   saisis, que l'enregistrement écrira tels quels. Rien n'est demandé tant qu'aucune ligne n'est sur un
	   produit de cession et que la pièce n'est pas affichée. */
	static refreshSale(line) {

		const container = qs('#operation-create-sale');

		if(container === null) {
			return;
		}

		const form = container.firstParent('form');

		if(container.children.length === 0 && form.qs('[data-sale]') === null) {
			return;
		}

		const structure = qs('input[name="structure"]');

		new Ajax.Query()
			.trigger(container.children.length > 0 ? container : line)
			.url('/asset/:calculateSaleFromCashflow?structure=' + structure.value)
			.method('post')
			.body(new FormData(form))
			.fetch();

	}

	/* La ligne d'immobilisation est une ligne de la grille, partagée par toutes les écritures du
	   groupe : elle s'ouvre dès qu'une seule d'entre elles porte un champ, et se referme quand plus
	   aucune n'en porte. Sans data-asset le CSS masque la ligne et son libellé. */
	static toggleAssetRow() {

		const container = qs('.operation-create-several-container');

		if(container === null) {
			return;
		}

		let hasField = false;

		qsa('[data-wrapper^="asset["]', node => {
			if(node.children.length > 0) {
				hasField = true;
			}
		});

		if(hasField) {
			container.setAttribute('data-asset', '');
		} else {
			container.removeAttribute('data-asset');
		}

	}

	/* Au moment d'autocompleteSelect, le champ ne porte pas encore la valeur choisie : elle est donc
	   passée avec son rang, et lue dans le formulaire pour les autres écritures. */
	static togglePaymentRows(selectedIndex = null, selectedAccountLabel = '') {

		const container = qs('.operation-create-several-container[data-payment-rule]');

		if(container === null) {
			return;
		}

		let hasFinancialAccount = false;

		container.qsa('[name^="accountLabel["]', node => {

			const index = parseInt(node.getAttribute('name').replace(/\D/g, ''));
			const accountLabel = (index === selectedIndex) ? selectedAccountLabel : (node.value || node.getAttribute('value') || '');

			if(String(accountLabel).replace(/^0+/, '').startsWith('5')) {
				hasFinancialAccount = true;
			}

		});

		if(hasFinancialAccount) {
			container.setAttribute('data-payment', '');
			return;
		}

		container.removeAttribute('data-payment');

		container.qsa('[name^="paymentDate["]', node => node.value = node.defaultValue);
		container.qsa('[name^="paymentMethod["] option', node => node.selected = node.defaultSelected);

	}

	static selectAccount(index, accountId, vatRate) {

		new Ajax.Query()
			.url('/' + qs('input[name="company"]').getAttribute('value') + '/journal/operation:selectAccount')
			.method('post')
			.body({
				index, account: accountId, vatRate
			})
			.fetch();
	}

	static prefillThirdParty(index, id, name, vatNumber) {

		if(id !== null) {

			new Ajax.Query()
				.url('/' + qs('input[name="company"]').getAttribute('value') + '/journal/operation:selectThirdParty')
				.method('post')
				.body({
					index, thirdParty: id,
					name, vatNumber
				})
				.fetch();

		} else {

			qs('input[data-third-party][data-index="' + index + '"]').setAttribute('value', name);

			const autocompleteId = qs('input[data-third-party][data-index="' + index + '"]').getAttribute('id');
			qs('input[data-third-party][data-index="' + index + '"]').focus();

			AutocompleteField.start(qs('#'+ autocompleteId));

		}

	}

	static resetAmount(type, index) {

		OperationAmount.updateAmount(index, type, 0);
		OperationAmount.checkAmounts(index);

	}

	// Appelé uniquement lors d'un warning
	static setVatValue(index) {

		const newVatValue = parseFloat(qs('[data-vat-value-vat-warning-calculated-value][data-index="' + index + '"]').dataset.value);

		OperationAmount.updateAmount(index, 'vatValue', newVatValue);

		OperationAmount.checkAmounts(index);
	}

	// Appelé uniquement lors d'un warning
	static setAmountIncludingVat(index) {

		const newAmountIncludingVat = Math.round(parseFloat(qs('[data-amount-including-vat-warning-calculated-value][data-index="' + index + '"]').dataset.value) * 100) / 100;

		OperationAmount.updateAmount(index, 'amountIncludingVAT', newAmountIncludingVat);

		OperationAmount.checkAmounts(index);
	}

}

class JournalOperationAttach {

	static search() {

		const container = qs('#operation-attach-cashflow');

		if(container === null) {
			return;
		}

		const cashflow = [];
		qsa('#operation-attach-cashflow [name="cashflow[]"]:checked', node => cashflow.push(node.value));

		const operations = [];
		qsa('#panel-operation-attach [name="operations[]"]', node => operations.push(node.value));

		new Ajax.Query()
			.url(container.dataset.url)
			.method('post')
			.body({
				query: container.qs('[name="query"]').value,
				cashflow: cashflow,
				operations: operations,
			})
			.fetch();

	}

	static updateTotal() {

		const container = qs('#operation-attach-cashflow');

		if(container === null) {
			return;
		}

		let total = 0;
		qsa('#operation-attach-cashflow [name="cashflow[]"]:checked', node => total += parseFloat(node.dataset.amount));

		total = Math.round(total * 100) / 100;

		const amountLeft = Math.round(parseFloat(container.dataset.amountLeft) * 100) / 100;
		const field = qs('#panel-operation-attach [data-field="cashflowTotal"]');

		if(field === null) {
			return;
		}

		field.innerHTML = JournalOperationAttach.formatMoney(Math.abs(total));

		JournalOperationAttach.updateRemaining(total, amountLeft);

	}

	/**
	 * Ce qu'il resterait à rattacher une fois la sélection validée. Négatif quand elle dépasse.
	 * Les montants suivent le signe du relevé bancaire, d'où la normalisation par celui du restant.
	 */
	static getRemaining(total, amountLeft) {

		const sign = amountLeft < 0 ? -1 : 1;

		return Math.round((amountLeft - total) * sign * 100) / 100;

	}

	static updateRemaining(total, amountLeft) {

		const field = qs('#panel-operation-attach [data-field="cashflowRemaining"]');

		if(field === null) {
			return;
		}

		const remaining = JournalOperationAttach.getRemaining(total, amountLeft);

		if(remaining === 0) {

			field.innerHTML = '<div class="operation-attach-amount">' + field.dataset.textBalanced + '</div>';
			field.className = 'color-success';

		} else {

			const label = remaining < 0 ? field.dataset.textOverLabel : field.dataset.textRemainingLabel;

			field.innerHTML = '<div class="util-annotation">' + label + '</div>' +
				'<div class="operation-attach-amount">' + JournalOperationAttach.formatMoney(Math.abs(remaining)) + '</div>';

			field.className = remaining < 0 ? 'color-danger' : '';

		}

	}

	static formatMoney(value) {

		return visibleThousands(new Intl.NumberFormat('fr-FR', {
			style: 'currency',
			currency: 'EUR',
		}).format(value));

	}

}

document.delegateEventListener('change', '#journal-operation-proof [data-proof-input]', function() {
	JournalOperationProof.check(this);
});

document.delegateEventListener('click', '#journal-operation-proof [data-proof-remove]', function() {
	JournalOperationProof.clear(this.firstParent('#journal-operation-proof'));
});

// Le menu de l'étiquette quitte le bloc pendant qu'il est ouvert (Lime.Dropdown le pose ailleurs dans la page)
document.delegateEventListener('click', '[data-proof-unlink]', function() {
	JournalOperationProof.unlink(qs('#journal-operation-proof'), this.dataset.proofUnlink);
});

/**
 * La pièce de l'écriture, au pied du formulaire. Le fichier choisi est jugé par le serveur sans être
 * déposé, et ne part qu'avec l'écriture : refusé, il quitte le champ pour ne pas repartir avec elle.
 * Remplacer ou retirer la pièce déjà rattachée ne s'écrit aussi qu'à l'enregistrement, par `proofRemove`.
 */
class JournalOperationProof {

	static async check(input) {

		const block = input.firstParent('#journal-operation-proof');
		const chosen = block.qs('[data-proof-chosen]');

		chosen.innerHTML = '';

		if(input.files.length === 0) {
			this.show(block);
			return;
		}

		const body = new FormData();
		body.append('proofFile', input.files[0], input.files[0].name);

		// Le message d'un refus se pose dans les descendants du contexte qui portent le champ, et le contexte
		// prend la classe d'erreur qui fait luire le bouton d'envoi : le bloc, qui porte le champ sans ce bouton,
		// puisque rien ne s'envoie encore
		const query = new Ajax.Query(block)
			.url(block.dataset.url)
			.body(body);

		try {
			await query.fetch();
		} catch(e) {

			// Sans statut, aucune réponse n'est arrivée : c'est une coupure, que la chaîne d'erreur a dite
			if(query.status === null) {
				throw e;
			}

		}

		// La réponse remplit la zone du fichier accepté ; un refus la laisse vide, avec son message
		if(chosen.innerHTML === '') {
			input.value = '';
		}

		this.show(block);

	}

	static clear(block) {

		block.qs('[data-proof-input]').value = '';
		block.qs('[data-proof-chosen]').innerHTML = '';

		this.show(block);

	}

	static unlink(block, proof) {

		block.qs('[name="proofRemove"]').value = proof;
		block.qs('[data-proof-linked]').remove();

		this.show(block);

	}

	// Une seule chose à la fois : le fichier choisi, sinon la pièce rattachée, sinon le bouton
	static show(block) {

		const hasChosen = (block.qs('[data-proof-chosen]').innerHTML !== '');
		const linked = block.qs('[data-proof-linked]');

		if(linked !== null) {
			linked.classList.toggle('hide', hasChosen);
		}

		block.qs('[data-proof-choose]').classList.toggle('hide', hasChosen || linked !== null);

		const remove = block.qs('[name="proofRemove"]');

		// Le fichier choisi remplace la pièce rattachée, qui part avec l'enregistrement
		if(remove !== null && linked !== null) {
			remove.value = hasChosen ? linked.qs('[data-proof-unlink]').dataset.proofUnlink : '';
		}

	}

}
