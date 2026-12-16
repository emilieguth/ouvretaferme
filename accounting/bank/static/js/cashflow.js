class Cashflow {

    // Remplit les valeurs de l'écriture en fonction des autres écritures créées et du montant total attendu
    static fillIndexAccordingly(index) {

        // Le raisonnement se fait débit positif, la convention de OperationAmount.refreshBalance(),
        // seule à juger l'équilibre. OperationAmount.sumOthers() compte le crédit en positif, donc l'exact inverse, et
        // l'ajouter ici revient à retrancher les autres écritures dans la bonne convention.
        const totalAmount = Math.abs(parseFloat(qs('span[name="cashflow-amount"]').innerHTML));
        const cashflowType = qs('input[type="hidden"][name="type"]').value;
        const multiplier = cashflowType === 'credit' ? -1 : 1;

        const sum = OperationAmount.sumOthers(index);

        // Le sens de l'opération bancaire entre ici : tous les montants passant par Math.abs(), le signe
        // ne porterait sinon aucune information et une écriture seule partirait toujours au crédit.
        OperationAmount.fillLine(index, round(totalAmount * multiplier + sum));

    }

    static updateNewOperationLine(index) {

        Operation.preFillNewOperation(); // On copie ce qu'on peut copier

        Cashflow.fillIndexAccordingly(index); // On remplit les trous

        OperationAmount.refreshBalance();

    }

    // Recalcule le montant TTC / HT en fonction de la TVA et des montants des autres écritures déjà remplies.
    static recalculate(index) {

        Cashflow.fillIndexAccordingly(index); // On remplit les trous
        OperationAmount.refreshBalance();

        OperationAmount.checkAmounts(index);

    }

}

class CashflowList {

    static changeSelection() {

        Batch.changeSelection('#batch-cashflow', null, (selection) => {

            const checkboxes = Array.from(selection)
                .sort((first, second) => first.dataset.date.localeCompare(second.dataset.date));

            const ids = checkboxes.map(checkbox => checkbox.value);

            // Une seule opération cochée ne forme pas un groupe : la requête part sans lui, et l'écran
            // qui s'ouvre est celui d'une opération bancaire seule.
            const isGroup = (ids.length > 1);

            qs('#batch-cashflow .batch-ids').innerHTML =
                '<input type="hidden" name="id" value="'+ ids[0] +'"/>'+
                (isGroup ? ids.map(id => '<input type="hidden" name="group[]" value="'+ id +'"/>').join('') : '');

            qsa('#batch-cashflow .batch-item [data-text-single]', node => {
                node.innerHTML = isGroup ? node.dataset.textGroup : node.dataset.textSingle;
            });

            const total = checkboxes.reduce((sum, checkbox) => sum + parseFloat(checkbox.dataset.amount), 0);

            qsa('#batch-cashflow [data-cashflow-total]', node => node.innerHTML = money(round(total)));

        });

        // La case d'un mois dit si toutes ses opérations sont cochées, qu'elles l'aient été par elle ou une à une.
        qsa('[data-batch="#batch-cashflow"] .bank-cashflow-list-month-check', field => {

            const fields = Array.from(field.firstParent('[data-batch]').querySelectorAll('[name="batch[]"][data-month="'+ field.dataset.month +'"]:not(:disabled)'));

            field.checked = (fields.length > 0 && fields.every(node => node.checked));

        });

        // De même pour « Tout sélectionner » dans la barre, sur toute la liste.
        qsa('#batch-cashflow .batch-all', field => {

            const fields = Array.from(qsa('[data-batch="#batch-cashflow"] [name="batch[]"]:not(:disabled)'));

            field.checked = (fields.length > 0 && fields.every(node => node.checked));

        });

    }

    static toggleMonthSelection(target) {

        CheckboxField.all(target.firstParent('[data-batch]'), target.checked, '[name="batch[]"][data-month="'+ target.dataset.month +'"]');

        this.changeSelection();

    }

    static hideSelection() {

        Batch.hideSelection('#batch-cashflow');

    }

    static toggleGroupDetail(button) {

        const shown = (qs('#cashflow-group-detail').toggle() === 'removeHide');

        button.innerHTML = shown ? button.dataset.textHide : button.dataset.textShow;

    }

}


document.delegateEventListener('autocompleteBeforeQuery', '[data-third-party="cashflow-doAttach"]', function(e) {

    if(e.detail.input.firstParent('form').qs('[name="id"]') === null) {
        return;
    }

    const cashflow = e.detail.input.firstParent('form').qs('[name="id"]').value;
    e.detail.body.append('cashflowId', cashflow);

});

document.delegateEventListener('autocompleteBeforeQuery', '[data-operation="cashflow-doAttach"]', function(e) {

    if(e.detail.input.firstParent('form').qs('[name="id"]') !== null) {
        const cashflow = e.detail.input.firstParent('form').qs('[name="id"]').value;
        e.detail.body.append('cashflow', cashflow);
    }

    if(e.detail.input.firstParent('form').qs('[name="thirdParty"]') !== null) {
        const thirdParty = e.detail.input.firstParent('form').qs('[name="thirdParty"]').getAttribute('value');
        e.detail.body.append('thirdParty', thirdParty);
    }

    let excludedOperations = [];
    qsa('form [name="operations[]"]', node => excludedOperations.push(node.value));
    e.detail.body.append('excludedOperations', excludedOperations);

    e.detail.body.append('excludedPrefix', '512');

});

document.delegateEventListener('autocompleteSelect', '[data-third-party="cashflow-doAttach"]', function() {

    CashflowAttach.replaceState();

});
document.delegateEventListener('autocompleteSelect', '[data-operation="cashflow-doAttach"]', function(e) {

    if(this.disabled) {
        return;
    }

    if(e.detail.tableRow) {

        qs('#cashflow-operations tbody').insertAdjacentHTML('beforeend', e.detail.tableRow);
        qs('#cashflow-operations').removeHide();

    }

    CashflowAttach.reloadFooter();

});
class CashflowAttach {

	static emptyOperationAutocomplete() {

		const element = qs('[data-operation="cashflow-doAttach"]').firstParent('div').qs('a[class="autocomplete-empty"]');
		element.click();
		AutocompleteField.empty(element);

	}
	static replaceState() {

		if(!qs('form [name="thirdParty"]')) {
				return;
		}
		const url = new URL(document.location.href);
		const thirdParty = qs('form [name="thirdParty"]').getAttribute('value');
		url.searchParams.set('thirdParty', thirdParty);
		url.searchParams.delete('operations[]');
		qsa('form [name="operations[]"]', node => url.searchParams.append('operations[]', node.value));

		Lime.History.replaceState(url.toString());

	}

    static reloadFooter() {

			CashflowAttach.replaceState();
			CashflowAttach.emptyOperationAutocomplete();

			const url = new URL(document.location.href);
			url.pathname = url.pathname.replace('attach', 'calculateAttach')

			if(qs('form [name="thirdParty"]')) {
				const thirdParty = qs('form [name="thirdParty"]').getAttribute('value');
				url.searchParams.set('thirdParty', thirdParty);
			}
			url.searchParams.delete('operations[]');
			qsa('form [name="operations[]"]', node => url.searchParams.append('operations[]', node.value));

			new Ajax.Query()
				.url(url)
				.method('get')
				.fetch();
    }

    static removeOperation(operationId) {

			qs('[data-operation="'+ operationId +'"]').remove();

			CashflowAttach.reloadFooter();

    }


}
