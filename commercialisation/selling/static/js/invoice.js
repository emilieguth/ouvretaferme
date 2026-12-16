document.delegateEventListener('input', '#invoice-dates [name="date"]', function(e) {

	const inputDate = e.target;
	const inputDueDate = qs('#invoice-dates [name="dueDate"]');

	// Le champ d'une facture d'avoir ne porte pas le délai de la configuration : rien n'y est calculé
	if(inputDueDate.dataset.dueDays === undefined) {
		return;
	}

	if(inputDate.value === '') {
		inputDueDate.value = '';
		qs('#invoice-dates').dataset.user = '0';
		Invoice.setDueDateEntered(false);
		return;
	}

	if(qs('#invoice-dates').dataset.user === '1') {
		return;
	}

	const dueDays = inputDueDate.dataset.dueDays === '' ? null : parseInt(inputDueDate.dataset.dueDays);
	const dueMonth = inputDueDate.dataset.dueMonth;

	const date = new Date(inputDate.value);

	if(dueDays !== null) {
		date.setDate(date.getDate() + dueDays);
	}

	if(dueMonth === '1') {
		date.setMonth(date.getMonth() + 1);
		date.setDate(0);
	}

	inputDueDate.value = date.toISOString().split('T')[0];


});

document.delegateEventListener('input', '#invoice-dates [name="dueDate"]', function(e) {

	qs('#invoice-dates').dataset.user = '1';
	Invoice.setDueDateEntered(true);

});

document.delegateEventListener('input', '#invoice-customize [data-name="paymentCondition"]', function(e) {

	qs('#invoice-customize').dataset.user = '1';
	Invoice.checkPaymentConditionEntered();

});

// Le brouillon revient avec ce que le champ disait quand il a été écrit : celui d'une facture ne vaut pas pour un avoir
document.addEventListener('editorDraftRestore', e => {

	if(e.target.matches('#invoice-customize [data-name="paymentCondition"]')) {
		Invoice.setPaymentConditionEntered(e.detail.fields.paymentConditionEntered === '1');
	}

});

document.addEventListener('editorDraftCancel', e => {

	if(e.target.matches('#invoice-customize [data-name="paymentCondition"]')) {
		delete qs('#invoice-customize').dataset.user;
		Invoice.setPaymentConditionEntered(false);
	}

});

document.delegateEventListener('input', '#invoice-create-sales [name="sales[]"]', function(e) {

	Invoice.checkSales();

});

class Invoice {

	// L'échéance d'un avoir n'est gardée que saisie (`dueDate.credit` de `Invoice::properties()`)
	static setDueDateEntered(entered) {

		const input = qs('#invoice-dates [name="dueDateEntered"]');

		if(input !== null) {
			input.value = entered ? '1' : '0';
		}

	}

	// Les conditions de paiement d'un avoir ne sont gardées qu'écrites pour lui (`paymentCondition.credit` de
	// `Invoice::properties()`)
	static setPaymentConditionEntered(entered) {

		const input = qs('#invoice-customize [name="paymentConditionEntered"]');

		if(input !== null) {
			input.value = entered ? '1' : '0';
		}

	}

	// Un texte écrit ici suit la sélection, et son brouillon avec lui. Un texte repris d'un brouillon garde ce qu'il disait
	static checkPaymentConditionEntered() {

		const selectedSales = qsa('#invoice-create-sales [name="sales[]"]:checked');

		if(
			qs('#invoice-customize').dataset.user !== '1' ||
			selectedSales.length === 0
		) {
			return;
		}

		const price = Array.from(selectedSales).reduce((total, sale) => total + parseFloat(sale.firstParent('tr').dataset.priceExcludingVat), 0);

		this.setPaymentConditionEntered(price < 0);

		EditorDraft.touch('#'+ qs('#invoice-customize [data-name="paymentCondition"]').id);

	}

	// La recherche des ventes redessine le formulaire (`Sale.submitInvoiceSearch()`) : l'échéance et les conditions que le
	// vendeur y a saisies restent les siennes. Le texte revient par son brouillon, écrit ici sans attendre
	static getEntered() {

		const isPaymentCondition = (qs('#invoice-customize').dataset.user === '1');

		if(isPaymentCondition) {
			EditorDraft.save('#'+ qs('#invoice-customize [data-name="paymentCondition"]').id);
		}

		return {
			dueDate: (qs('#invoice-dates').dataset.user === '1') ? qs('#invoice-dates [name="dueDate"]').value : null,
			isPaymentCondition: isPaymentCondition
		};

	}

	static setEntered(entered) {

		if(entered.dueDate !== null) {
			qs('#invoice-dates').dataset.user = '1';
			qs('#invoice-dates [name="dueDate"]').value = entered.dueDate;
			this.setDueDateEntered(true);
		}

		// Un texte vidé n'a pas de brouillon : le champ est revenu aux conditions de la configuration
		if(
			entered.isPaymentCondition &&
			Editor.isChanged(qs('#invoice-customize [data-name="paymentCondition"]'))
		) {
			qs('#invoice-customize').dataset.user = '1';
			this.checkPaymentConditionEntered();
		}

	}

	static checkSales() {

		this.checkPaymentConditionEntered();

		const selectedSales = qsa('#invoice-create-sales [name="sales[]"]:checked');

		switch(selectedSales.length) {

			case 0 :
				this.acceptSales();
				break;

			case 1 :
				this.updateSales(selectedSales[0]);
				break;

		}

	}

	static acceptSales(target) {

		qsa('#invoice-create-sales [name="sales[]"]', (sale) => {

			const wrapper = sale.firstParent('tr');

			sale.disabled = false;
			wrapper.classList.remove('invoice-create-sales-disabled');

		});

	}

	static updateSales(selectedSale) {

		qsa('#invoice-create-sales [name="sales[]"]', (sale) => {

			if(sale === selectedSale) {
				return;
			}

			const wrapper = sale.firstParent('tr');
			const selectedWrapper = selectedSale.firstParent('tr');

			if(
				wrapper.dataset.preparationStatus !== 'delivered' ||
				selectedWrapper.dataset.preparationStatus !== 'delivered' ||
				wrapper.dataset.vat !== selectedWrapper.dataset.vat ||
				wrapper.dataset.profile !== selectedWrapper.dataset.profile ||
				wrapper.dataset.month !== selectedWrapper.dataset.month ||
				wrapper.dataset.taxes !== selectedWrapper.dataset.taxes ||
				wrapper.dataset.paymentStatus !== selectedWrapper.dataset.paymentStatus ||
				(wrapper.dataset.paymentStatus !== 'not-paid' && wrapper.dataset.paymentStatus !== '') ||
				(selectedWrapper.dataset.paymentStatus !== 'not-paid' && selectedWrapper.dataset.paymentStatus !== '')
			) {

				sale.disabled = true;
				wrapper.classList.add('invoice-create-sales-disabled');

			} else {
				sale.disabled = false;
				wrapper.classList.remove('invoice-create-sales-disabled');
			}

		});

	}

	static customize(target) {

		target.classList.add('hide');
		qs('#invoice-customize').classList.remove('hide');

	}

	static toggleSelection(target) {

		CheckboxField.all(target.firstParent('table'), target.checked, '[name^="batch[]"]');

		this.changeSelection(target);

	}

	static toggleDaySelection(target) {

		CheckboxField.all(target.firstParent('tbody').nextSibling, target.checked, '[name^="batch[]"]');

		this.changeSelection(target);

	}

	static changeSelection() {

		return Batch.changeSelection('#batch-invoice');

	}

}

// Une autocomplétion ne poste que l'élément choisi dans la liste : un texte tapé sans être choisi partirait vide, et le serveur le prendrait pour un champ vidé.
// En capture sur `window`, pour passer avant le délégué de `form.js`, qui arrête la propagation.
window.addEventListener('submit', e => {

	e.target.qsa('[data-invoice-structure-electronic-address]', input => {

		const items = qs('#'+ input.dataset.autocompleteItems);

		if(input.value !== '' && items.qs('input[type="hidden"]') === null) {

			const hidden = document.createElement('input');
			hidden.setAttribute('type', 'hidden');
			hidden.setAttribute('name', input.dataset.autocompleteField);
			hidden.setAttribute('value', input.value);

			items.appendChild(hidden);

		}

	});

}, true);
