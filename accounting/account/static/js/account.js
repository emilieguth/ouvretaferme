
document.delegateEventListener('autocompleteSelect', '[data-account="privateAccountNumber"], [data-account="proAccountNumber"]', function(e) {

	const accountId = e.detail.value;
	const field = e.target.dataset.account;

	qs('#hint-' + field).hide();

	if(accountId.length === 0) {
		return;
	}

	if(accountId.startsWith('7') === false) {
		qs('#hint-' + field).removeHide();
	}

});


document.delegateEventListener('autocompleteSelect', '[data-account-breakdown]', function(e) {

	e.target.firstParent('.form-control-field')?.qs('.account-breakdown-hint', hint => hint.hide());

});

document.delegateEventListener('input', '[data-ancillary-move] input[type="checkbox"][name]', function(e) {

	Account.updateMoveButton(e.target.form);

});

class Account {

	static checkBreakdown(input) {

		const accountClass = input.value;
		const financialYear = input.form.qs('[name="financialYear"]').value;
		const isRefused = (
			input.dataset.breakdownFinancialYears.split(' ').includes(financialYear) &&
			accountClass.startsWith(input.dataset.breakdownClass) &&
			input.dataset.breakdownClasses.split(' ').some(breakdownClass => accountClass.startsWith(breakdownClass)) === false
		);

		input.firstParent('.form-control-field').qs('.account-breakdown-hint', hint => hint.classList.toggle('hide', isRefused === false));

	}

	static checkAncillary(input) {

		const form = input.form;
		const accountClass = input.value;
		const isIncome = (accountClass.startsWith('6') || accountClass.startsWith('7'));

		form.qsa('[data-wrapper="ancillary"], [data-wrapper="incomeCategory"]', wrapper => wrapper.classList.toggle('hide', isIncome === false));

		if(isIncome === false) {
			form.qs('[name="ancillary"][value="0"]', radio => radio.checked = true);
		}

		const parents = JSON.parse(input.dataset.ancillaryParents)[form.qs('[name="financialYear"]').value] ?? {};

		let parent = null;

		for(let length = accountClass.length - 1; length > 0; length--) {

			if(parents[accountClass.substring(0, length)] !== undefined) {
				parent = accountClass.substring(0, length);
				break;
			}

		}

		input.firstParent('.form-control-field').qs('.account-ancillary-parent', hint => {

			hint.classList.toggle('hide', isIncome === false || parent === null);

			if(parent !== null) {
				hint.textContent = input.dataset.ancillaryParentText.replace('{parent}', parent + ' ' + parents[parent]);
			}

		});

	}

	static toggleAll(target) {

		CheckboxField.all(target.firstParent('table'), target.checked, 'input[type="checkbox"]');

		Account.updateMoveButton(target.form);

	}

	static toggleGroup(target, name) {

		CheckboxField.all(target.firstParent('tbody').nextElementSibling, target.checked, '[name="' + name + '"]');

		Account.updateMoveButton(target.form);

	}

	static updateMoveParents(form) {

		form.qsa('tbody.tbody-group', group => {
			Account.updateMoveParent(group.qs('input[type="checkbox"]'), Array.from(group.nextElementSibling.qsa('input[name]:not(:disabled)')));
		});

		form.qsa('table', table => {
			table.qs('thead input[type="checkbox"]', all => Account.updateMoveParent(all, Array.from(table.qsa('input[name]:not(:disabled)'))));
		});

	}

	static updateMoveParent(parent, boxes) {

		if(boxes.length === 0) {
			return;
		}

		const checked = boxes.filter(box => box.checked).length;

		parent.checked = (checked === boxes.length);
		parent.indeterminate = (checked > 0 && checked < boxes.length);

	}

	static updateMoveButton(form) {

		Account.updateMoveParents(form);

		const button = form.qs('[data-move-button]');

		const selected = {
			operation: Array.from(form.qsa('[name="operations[]"]:checked')),
			cash: Array.from(form.qsa('[name="cashes[]"]:checked')),
			product: Array.from(form.qsa('[name="products[]"]:checked')),
		};

		form.qsa('[data-follows-hash]', row => {

			const operations = Array.from(form.qsa('[name="operations[]"][data-hash="' + row.dataset.followsHash + '"]'));

			if(operations.length > 0 && operations.every(operation => operation.checked)) {
				selected.cash.push(row);
			}

		});

		Account.updateMoveWeigh(form, selected, button.dataset.and);

		const parts = [];

		for(const type of ['operation', 'cash', 'product']) {
			const value = selected[type].length;
			if(value > 0) {
				parts.push((value === 1 ? button.dataset[type + 'Singular'] : button.dataset[type + 'Plural']).replace('{value}', value));
			}
		}

		button.disabled = (parts.length === 0);
		button.classList.toggle('disabled', parts.length === 0);

		if(parts.length === 0) {
			button.textContent = button.dataset.empty;
			return;
		}

		const list = Account.enumerate(parts, button.dataset.and);

		button.textContent = button.dataset.verb.replace('{list}', list);

	}

	static updateMoveWeigh(form, selected, and) {

		form.qsa('[data-move-weigh]', line => {

			const items = selected[line.dataset.moveWeigh];

			line.closest('li').classList.toggle('util-weigh-same', items.length === 0);

			if(items.length === 0) {
				line.innerHTML = line.dataset.zero;
				return;
			}

			let text = (items.length === 1 ? line.dataset.singular : line.dataset.plural).replace('{value}', items.length);

			if(line.dataset.years !== undefined) {

				const years = JSON.parse(line.dataset.years).filter(year => items.some(item => item.dataset.financialYear === year));
				const cents = items.reduce((sum, item) => sum + Math.round(parseFloat(item.dataset.amount) * 100), 0);

				text = text
					.replace('{years}', (years.length === 1 ? line.dataset.yearSingular : line.dataset.yearPlural).replace('{value}', Account.enumerate(years, and)))
					.replace('{money}', visibleThousands(new Intl.NumberFormat('fr-FR', {style: 'currency', currency: 'EUR'}).format(cents / 100)));

			}

			line.innerHTML = text;

		});

	}

	static enumerate(parts, and) {

		const last = parts.pop();

		return (parts.length === 0) ? last : and.replace('{list}', parts.join(', ')).replace('{last}', last);

	}

	static checkForThirdParty(classPrefix) {

		const name = qs('[name="class"]').value;

		if(name.startsWith(classPrefix)) {
			qs('[data-wrapper="thirdParty"]').classList.add('required');
		} else {
			qs('[data-wrapper="thirdParty"]').classList.remove('required');
		}

	}

}
