class JournalPattern {

	static MODE_FULL = 'full';
	static MODE_PERCENTAGE = 'percentage';
	static MODE_REMAINING = 'remaining';
	static MODE_VAT_COMPLEMENT = 'vat-complement';
	static MODE_FIXED_AMOUNT = 'fixed-amount';

	static VAT_RULES_WITH_ACCOUNT = ['vat-std-collected', 'vat-std-deductible', 'vat-auto-liquidation'];

	static deleteLine(target) {

		const line = target.firstParent('div.pattern-line');

		qs('.pattern-line-tabs .tab-item[data-tab="' + line.dataset.index + '"]', node => node.remove());
		line.remove();

		JournalPattern.refreshLines();

	}

	// Les onglets ne paraissent qu'au téléphone (pattern.css). La sélection se repose à chaque appel, une
	// ligne pouvant avoir été ajoutée, ou son onglet retiré. Une ligne refusée l'est souvent dans un onglet
	// que l'écran ne montre pas : son onglet le signale tant que sa colonne garde l'erreur.
	static refreshTabs() {

		const tabs = qs('.pattern-line-tabs > .tabs-page-head > .tabs-item');

		tabs.qsa('.tab-item', tab => {
			const line = qs('#pattern-line-list div.pattern-line[data-index="' + tab.dataset.tab + '"]');
			tab.classList.toggle('operation-create-tab-failed', line.qs('.form-error-wrapper') !== null);
		});

		// Une trame qui vient d'être créée n'a encore aucune écriture, donc aucun onglet
		const selected = tabs.qs('.tab-item.selected') ?? tabs.qs('.tab-item:last-child');

		if(selected !== null) {
			Lime.Tab.select(selected, false);
		}

	}

	// Après un envoi refusé, le premier onglet refusé s'ouvre, sauf si l'onglet affiché l'est déjà
	static selectTabFailed() {

		JournalPattern.refreshTabs();

		const tabs = qs('.pattern-line-tabs > .tabs-page-head > .tabs-item');

		if(tabs.qs('.tab-item.selected.operation-create-tab-failed') === null && tabs.qs('.operation-create-tab-failed') !== null) {
			Lime.Tab.select(tabs.qs('.operation-create-tab-failed'), false);
		}

	}

	static refreshLines() {

		const list = qs('#pattern-line-list');

		if(list === null) {
			return;
		}

		const lines = Array.from(list.qsa('div.pattern-line'));

		list.setAttribute('data-columns', lines.length);

		list.setAttribute('style', '--columns-number:' + Math.max(lines.length, 1));

		qs('#pattern-lines', node => node.setAttribute('data-columns', lines.length));

		qs('#pattern-add-line', node => node.setAttribute('post-index', lines.length));

		JournalPattern.refreshParameterRows();

		lines.forEach((line, index) => {

			JournalPattern.refreshAmountValue(line);
			JournalPattern.refreshVatFields(line);

			const remove = line.qs('[data-pattern-line-delete]');

			if(remove === null) {
				return;
			}

			if(lines.length > 1 && index === lines.length - 1) {
				remove.classList.remove('hide');
			} else {
				remove.classList.add('hide');
			}

		});

		JournalPattern.refreshTabs();

	}

	static suggestAmountMode(line) {

		const mode = line.qs('[name^="amountMode"]');

		if(mode === null) {
			return;
		}

		const others = Array.from(qsa('#pattern-line-list div.pattern-line')).filter(node => node !== line);

		if(others.length === 0) {
			return;
		}

		const modeOf = node => node.qs('[name^="amountMode"]').value;
		const shares = others
			.filter(node => modeOf(node) === JournalPattern.MODE_PERCENTAGE)
			.reduce((total, node) => total + (parseFloat(node.qs('[name^="amountValue"]').value) || 0), 0);

		const covered = others.some(node => [JournalPattern.MODE_FULL, JournalPattern.MODE_REMAINING].includes(modeOf(node))) || shares >= 100;

		if(covered === false) {
			mode.value = JournalPattern.MODE_REMAINING;
			return;
		}

		const partial = others.some(node => {

			const coefficient = node.qs('[name^="vatCoefficient"]');

			return (
				modeOf(node) !== JournalPattern.MODE_VAT_COMPLEMENT &&
				coefficient !== null &&
				coefficient.value !== '' &&
				parseFloat(coefficient.value) < 100
			);

		});
		const complements = others.filter(node => modeOf(node) === JournalPattern.MODE_VAT_COMPLEMENT).length;

		if(partial && complements === 0) {
			mode.value = JournalPattern.MODE_VAT_COMPLEMENT;
			return;
		}

		mode.value = JournalPattern.MODE_PERCENTAGE;

	}

	static refreshAmountValue(line) {

		const mode = line.qs('[name^="amountMode"]');

		if(mode === null) {
			return;
		}

		line.qsa('[data-wrapper^="amountValue"] input', (node) => node.disabled = (mode.value !== JournalPattern.MODE_PERCENTAGE));
		line.qsa('[data-wrapper^="amountFixed"] input', (node) => node.disabled = (mode.value !== JournalPattern.MODE_FIXED_AMOUNT));

	}

	static refreshVatFields(line) {

		const mode = line.qs('[name^="amountMode"]');

		if(mode === null) {
			return;
		}

		const complement = (mode.value === JournalPattern.MODE_VAT_COMPLEMENT);

		const rule = line.qs('[name^="vatRule"]');
		const ruleGivesAccount = (rule !== null && JournalPattern.VAT_RULES_WITH_ACCOUNT.includes(rule.value));

		// Le compte suffit quand le plan lui donne une classe de TVA ; sinon la règle peut la lui
		// donner, donc son champ reste ouvert pour qu'on puisse la choisir (PatternLine::acceptsVat).
		// « std » : un compte qui ne propose aucune règle n'ouvre la sienne que sous « Avec TVA ».
		const vat = line.getAttribute('data-vat');
		const ruleOpens = (ruleGivesAccount || (vat === 'std' && rule !== null && rule.value === 'vat-std'));
		const noVat = (vat !== '1' && ruleOpens === false);

		['vatRate', 'vatCoefficient'].forEach((property) => {

			const wrapper = line.qs('[data-wrapper^="' + property + '"]');

			if(wrapper === null) {
				return;
			}

			wrapper.qsa('input, select', (node) => node.disabled = (complement || noVat));

		});

		const wrapperRule = line.qs('[data-wrapper^="vatRule"]');

		if(wrapperRule !== null) {
			wrapperRule.qsa('input, select', (node) => node.disabled = complement);
		}

	}

	static refreshParameterRows() {

		const list = qs('#pattern-line-list');

		if(list === null) {
			return;
		}

		const modes = Array.from(list.qsa('[name^="amountMode"]')).map((node) => node.value);

		JournalPattern.toggleRow(list, 'data-part', modes.includes(JournalPattern.MODE_PERCENTAGE));
		JournalPattern.toggleRow(list, 'data-fixed', modes.includes(JournalPattern.MODE_FIXED_AMOUNT));

	}

	static toggleRow(list, attribute, used) {

		if(used) {
			list.setAttribute(attribute, '');
		} else {
			list.removeAttribute(attribute);
		}

	}

	static carry() {

		const list = qs('#operation-create-list');

		if(list === null) {
			return null;
		}

		const params = new URLSearchParams();

		const amountNode = list.qs('[name="amount[0]"]');
		let amount = (amountNode === null) ? NaN : CalculationField.getValue(amountNode);

		if(isNaN(amount)) {
			amount = 0;
		}

		let amountIncludingVAT = 0;

		if(Operation.hasVat()) {

			const node = list.qs('[name="amountIncludingVAT[0]"]');
			const value = (node === null) ? NaN : CalculationField.getValue(node);

			if(isNaN(value) === false) {
				amountIncludingVAT = value;
			}

		}

		const dateNode = list.qs('[name="date[0]"]');
		const date = (dateNode === null) ? '' : dateNode.value;

		const hasDate = (date !== '');

		if(hasDate) {
			params.set('date', date);
		}

		if(amount > 0) {
			params.set('amount', amount);
		}

		if(amountIncludingVAT > 0) {
			params.set('amountIncludingVAT', amountIncludingVAT);
		}

		JournalPattern.carryValue(params, list, 'accountNumber[0]', 'account', true);
		JournalPattern.carryValue(params, list, 'accountLabel[0]', 'accountLabel', false);
		JournalPattern.carryValue(params, list, 'thirdParty[0]', 'thirdParty', true);
		JournalPattern.carryValue(params, list, 'description[0]', 'description', false);
		JournalPattern.carryValue(params, list, 'document[0]', 'document', false);

		JournalPattern.carryValue(params, list, 'vatRate[0]', 'vatRate', false);

		const type = list.qs('[name="type[0]"]:checked');

		if(type !== null) {
			params.set('type', type.value);
		}

		const journalCode = qs('[name="journalCode"]');

		// Le journal posé par une opération similaire ne vaut que pour elle : il n'accompagne pas le
		// choix suivant (spreadJournal()).
		if(journalCode !== null && journalCode.value !== '' && journalCode.value !== journalCode.dataset.descended) {
			params.set('journalCode', journalCode.value);
		}

		return params.toString();

	}

	/**
	 * Applique une trame depuis le champ de choix : c'est lui qui porte l'URL, le report de la
	 * première écriture et les colonnes à conserver.
	 */
	static apply(input, pattern) {

		const form = input.firstParent('form');
		const context = qs('#pattern-choice-context') ?? form;

		// Les pièces comptables déjà saisies sont relevées ici : côté banque, l'application reconstruit
		// la colonne d'écriture, et la valeur aurait disparu du DOM avant qu'on puisse la rendre.
		const documents = JournalPattern.currentDocuments();

		const {removed, next} = JournalPattern.survivors(input);
		const body = {patternRemove: removed.join(','), patternNext: next};

		// Une opération similaire n'est pas une trame : elle ne pose pas le champ `pattern`, qui
		// compterait un usage à l'enregistrement (PatternUi::getSimilarAutocomplete())
		if(String(pattern).startsWith('similar-')) {
			body.similar = String(pattern).slice('similar-'.length);
		} else {
			body.pattern = pattern;
		}

		const search = input.dataset.patternUrl.split('?')[1];

		if(search !== undefined) {

			new URLSearchParams(search).forEach((value, key) => {

				// Une clé répétée (`group[]=1&group[]=2`) ne survit pas à une affectation simple : la
				// dernière valeur écraserait les précédentes. Elle se range donc sous son nom, en
				// tableau, qu'Ajax.Query renumérote ensuite en `group[0]`, `group[1]`.
				if(key.endsWith('[]')) {

					const name = key.slice(0, -2);
					body[name] = (body[name] ?? []).concat(value);

				} else {
					body[key] = value;
				}

			});

		}

		if(input.dataset.patternCarry !== undefined) {

			const carry = JournalPattern.carry();

			if(carry === null) {
				return;
			}

			new URLSearchParams(carry).forEach((value, key) => body[key] = value);

		}

		new Ajax.Query(context)
			.url(input.dataset.patternUrl)
			.method('post')
			.body(body)
			.fetch()
			.then(() => {

				JournalPattern.restoreDocuments(documents);

				// Depuis un justificatif, la réponse nomme elle-même la trame dans le champ, y compris celle d'un refus
				if(input.dataset.patternProof === undefined) {
					input.value = input.dataset.patternApplied ?? '';
				}

				delete input.dataset.patternTyped;

			});

	}

	/**
	 * Les pièces comptables déjà saisies, par nom de champ.
	 */
	static currentDocuments() {

		const documents = {};
		const list = qs('#operation-create-list');

		if(list === null) {
			return documents;
		}

		list.qsa('[name^="document["]', (node) => {

			// Seule la saisie humaine est relevée. Sans ce filtre, la pièce qu'une trame vient de
			// poser serait reprise pour une saisie et survivrait au changement de trame, sur des
			// écritures qui ne sont plus les siennes. isDescendTarget() rend FALSE exactement dans
			// ce cas : ni vide, ni valeur d'origine, ni valeur descendue.
			if(node.value !== '' && Operation.isDescendTarget(node) === false) {
				documents[node.getAttribute('name')] = node.value;
			}

		});

		return documents;

	}

	/**
	 * Rend à chaque champ la pièce comptable qu'il portait avant l'application. La trame ne remplit
	 * que ce qui est vide : une saisie reste sur sa propre écriture, elle ne se propage pas.
	 */
	static restoreDocuments(documents) {

		Object.keys(documents).forEach((name) => {
			qs('#operation-create-list [name="'+ name +'"]', (node) => node.value = documents[name]);
		});

	}

	/**
	 * La pièce comptable de la trame va sur toutes les écritures du formulaire, y compris celles
	 * qu'elle n'a pas produites : une pièce identifie l'opération entière, pas une ligne. Un champ
	 * déjà renseigné n'est jamais écrasé, quelle qu'en soit l'origine.
	 */
	static spreadDocument(value) {

		if(value === '') {
			return;
		}

		qsa('#operation-create-list [name^="document["]', (node) => {

			if(node.value === '') {
				node.value = value;
				// Marqué comme posé par la trame, et non saisi : c'est ce qui le rend remplaçable
				// à la trame suivante.
				node.dataset.descended = value;
			}

		});

	}

	/**
	 * Le journal que pose un choix accepté par le serveur, vide quand le choix n'en porte pas : il ne
	 * remplit qu'un champ vide ou encore tenu par le choix précédent. Un journal choisi à la main n'est
	 * jamais écrasé, et un choix refusé n'arrive pas jusqu'ici, ce qui laisse le précédent en place.
	 */
	static spreadJournal(value) {

		qs('#bank-cashflow-allocate [name="journalCode"]', (node) => {

			if(node.value !== '' && node.value !== node.dataset.descended) {
				// Saisi depuis : il n'est plus celui du choix, et ne le redeviendra pas
				delete node.dataset.descended;
				return;
			}

			node.value = value;

			// Marqué comme posé par le choix, et non saisi : c'est ce qui le rend remplaçable au
			// choix suivant.
			if(value === '') {
				delete node.dataset.descended;
			} else {
				node.dataset.descended = value;
			}

			node.dispatchEvent(new Event('change', {bubbles: true}));

		});

	}

	static survivors(input) {

		const list = qs('#operation-create-list');
		const columns = Array.from(list.qsa('.operation-create[data-index]'));
		// patternCarry transmet la date et le montant de la première écriture ; patternReplace dit que
		// cette écriture doit céder la place à la ventilation au lieu de la précéder.
		const keepsFirst = (input.dataset.patternCarry !== undefined && input.dataset.patternReplace === undefined);
		// Depuis un justificatif, seules les charges de la pièce cèdent la place : le payeur et ce qu'on a
		// ajouté restent, même sans compte.
		const keepsAll = (input.dataset.patternProof !== undefined);

		const isTouched = (column, index) => {
			if(column.hasAttribute('data-pattern')) {
				return false;
			}
			if(keepsAll) {
				return true;
			}
			if(keepsFirst && index === 0) {
				return true;
			}
			const hasAccount = ['accountNumber', 'accountLabel'].some((name) => {
				const field = column.qs('[name="'+ name +'['+ index +']"]');
				return (field !== null && field.value !== '');
			});

			if(hasAccount) {
				return true;
			}

			if(keepsFirst === false) {
				return false;
			}

			const amount = column.qs('[name="amount['+ index +']"]');

			return (amount !== null && amount.value !== '');
		};

		let last = -1;

		columns.forEach((column, index) => {
			if(isTouched(column, index)) {
				last = index;
			}
		});

		const removed = [];

		columns.forEach((column, index) => {
			if(index > last || column.hasAttribute('data-pattern')) {
				removed.push(index);
			}
		});

		return {removed, next: last + 1};

	}

	static currentAmount() {

		const list = qs('#operation-create-list');

		if(list === null) {
			return null;
		}

		const name = Operation.hasVat() ? 'amountIncludingVAT[0]' : 'amount[0]';
		const node = list.qs('[name="'+ name +'"]');

		if(node === null) {
			return null;
		}

		const value = CalculationField.getValue(node);

		return (isNaN(value) || value <= 0) ? null : value;

	}

	static privateAccount() {

		const champs = qsa('[name="privateAccountNumber"]');

		return champs.length === 0 ? '' : champs[champs.length - 1].value;

	}

	static carryValue(params, list, name, key, fromAttribute) {

		const node = list.qs('[name="'+ name +'"]');

		if(node === null) {
			return;
		}

		const value = fromAttribute ? node.getAttribute('value') : node.value;

		if(value !== null && value !== '') {
			params.set(key, value);
		}

	}

}

document.delegateEventListener('change', '#pattern-line-list [name^="amountMode"]', function(e) {

	JournalPattern.refreshAmountValue(this.firstParent('div.pattern-line'));
	JournalPattern.refreshVatFields(this.firstParent('div.pattern-line'));
	JournalPattern.refreshParameterRows();

});

document.delegateEventListener('change', '#pattern-line-list [name^="vatRule"]', function() {

	JournalPattern.refreshVatFields(this.firstParent('div.pattern-line'));

});

document.delegateEventListener('change', '#pattern-line-list [name^="vatRate"]', function() {

	const line = this.firstParent('div.pattern-line');

	if(line === null || this.value === '') {
		return;
	}

	const coefficient = line.qs('[name^="vatCoefficient"]');

	if(coefficient !== null && coefficient.disabled === false && coefficient.value === '') {
		coefficient.value = 100;
	}

});

document.delegateEventListener('autocompleteBeforeQuery', '[data-pattern-label]', function(e) {

	const line = e.detail.input.firstParent('div.pattern-line');

	if(line === null) {
		return;
	}

	const account = line.qs('[name^="accountNumber["]');

	if(account !== null) {
		e.detail.body.append('accountNumber', account.getAttribute('value'));
	}

});

document.delegateEventListener('autocompleteBeforeQuery', '[name="privateAccountLabel"]', function(e) {

	const account = JournalPattern.privateAccount();

	if(account !== '') {
		e.detail.body.append('accountNumber', account);
	}

});

document.delegateEventListener('autocompleteSelect', '[data-pattern-private-account]', function(e) {

	const label = qs('[name="privateAccountLabel"]');

	if(label === null) {
		return;
	}

	const empty = label.parentElement.qs('a.autocomplete-empty');

	if(empty !== null) {
		AutocompleteField.empty(empty);
	}

});

document.delegateEventListener('autocompleteSelect', '[data-pattern-account]', function(e) {

	const line = this.firstParent('div.pattern-line');

	if(line === null) {
		return;
	}

	line.setAttribute('data-vat', e.detail.vatClass ? '1' : (e.detail.vatClassStd ? 'std' : '0'));

	JournalPattern.refreshVatFields(line);

	const label = line.qs('[data-wrapper^="accountLabel"] a.autocomplete-empty');

	if(label !== null) {
		AutocompleteField.empty(label);
	}

});

document.delegateEventListener('autocompleteBeforeQuery', '[data-autocomplete-field="patternChoice"]', function(e) {

	const thirdParty = qs('#operation-create-list [name="thirdParty[0]"]');

	if(thirdParty !== null && thirdParty.value !== '') {
		e.detail.body.set('thirdParty', thirdParty.value);
	}

	const amount = JournalPattern.currentAmount();

	if(amount !== null) {
		e.detail.body.set('amount', amount);
	}

	// Le nom posé dans le champ n'est pas une recherche : la liste rouverte est celle d'avant le choix
	if(
		e.detail.input.dataset.patternTyped !== '1' &&
		e.detail.input.value === e.detail.input.dataset.patternApplied
	) {

		if(e.detail.input.dataset.patternAppliedId) {
			e.detail.body.set('patternApplied', e.detail.input.dataset.patternAppliedId);
		} else {
			e.detail.query = '';
		}

	}

});

document.delegateEventListener('input', '[data-autocomplete-field="patternChoice"]', function() {

	this.dataset.patternTyped = '1';

});

document.delegateEventListener('autocompleteSelect', '[data-autocomplete-field="patternChoice"]', function(e) {

	const form = this.firstParent('form');

	if(e.detail.value === '' && form.qs('[name="pattern"]') === null) {
		return;
	}

	JournalPattern.apply(this, e.detail.value);

});

// Le lien de suggestion emprunte le même chemin que la liste : sans survivors(), la colonne vide
// resterait en place et deux écritures porteraient l'index 0.
document.delegateEventListener('click', '[data-pattern-suggestion]', function() {

	const champ = qs('#pattern-choice');

	if(champ === null) {
		return;
	}

	JournalPattern.apply(champ, this.dataset.patternSuggestion);

});

document.delegateEventListener('autocompleteBeforeQuery', '[data-third-party="journal-operation-create"], [data-third-party="bank-cashflow-allocate"]', function(e) {

	const choice = qs('#pattern-choice');

	if(choice === null || !choice.dataset.patternAppliedId) {
		return;
	}

	e.detail.body.append('pattern', choice.dataset.patternAppliedId);

});

document.addEventListener('navigation.wakeup', () => JournalPattern.refreshLines());

// Un envoi a pour déclencheur son bouton, ou le formulaire lui-même (form.js)
document.addEventListener('ajaxAfterFetch', e => {

	const trigger = e.detail.trigger ?? null;
	const isSubmit = (trigger instanceof HTMLFormElement || trigger?.type === 'submit');

	if(isSubmit && trigger.closest('#pattern-edit') !== null) {
		JournalPattern.selectTabFailed();
	}

	// À l'enregistrement, un refus posé sous le champ de la trame remplace l'avertissement d'écart, qui
	// redirait la même consigne au-dessus de lui
	if(isSubmit && trigger.closest('#journal-operation-create') !== null && qs('#journal-operation-create [data-wrapper~="patternChoice"].form-error-wrapper') !== null) {
		qsa('#journal-operation-create .pattern-vat-gap', node => node.remove());
	}

});
