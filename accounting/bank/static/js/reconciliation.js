class Reconciliation {

	static getDocuments() {
		return Array.from(document.querySelectorAll('#panel-bank-reconciliation [name="documents[]"]'));
	}

	static updateDocuments() {

		const field = qs('#panel-bank-reconciliation [data-cashflow-missing]');
		const missing = Reconciliation.getCents(field.dataset.cashflowMissing);

		const documents = Reconciliation.getDocuments();
		const checked = documents.filter(node => node.checked);
		const total = checked.reduce((sum, node) => sum + Reconciliation.getCents(node.dataset.amountLeft), 0);

		// Le remboursement d'un trop-perçu se rapproche avec sa pièce seule (étape `refund` du serveur)
		const isRefundChecked = checked.some(node => node.dataset.refund);

		documents.forEach(node => {

			const isTooHigh = (
				node.checked === false &&
				checked.length > 0 &&
				(total + Reconciliation.getCents(node.dataset.amountLeft) > missing || isRefundChecked || node.dataset.refund !== undefined)
			);

			const row = node.closest('tr');

			node.disabled = isTooHigh;
			row.classList.toggle('color-muted', isTooHigh);
			row.classList.toggle('util-tr-group-selected', node.checked);

		});

		field.closest('[data-wrapper="amount"]').classList.toggle('hide', checked.length > 1);

		Reconciliation.updateCreditNotes();

	}

	static getCents(value) {
		return Math.round(Math.abs(parseFloat(value)) * 100);
	}

	// Les phrases du décompte s'écrivent en HTML pour le gras du reste : le numéro lu sur la ligne y entre échappé
	static encode(text) {
		const node = document.createElement('span');
		node.textContent = text;
		return node.innerHTML;
	}

	static updateCreditNotes() {

		const field = qs('#panel-bank-reconciliation [data-cashflow-missing]');
		const checked = Reconciliation.getDocuments().filter(node => node.checked);
		const single = (checked.length === 1) ? checked[0] : null;
		const wrapper = qs('#panel-bank-reconciliation [data-wrapper="creditNotes"]');

		const missing = Reconciliation.getCents(field.dataset.cashflowMissing);
		const isDocument = (single !== null && single.value.startsWith('payment-') === false);
		const documentLeft = (single !== null) ? Reconciliation.getCents(single.dataset.amountLeft) : null;
		const documentNumber = (single !== null) ? single.closest('tr').qs('a').textContent.trim() : '';

		let deducted = 0;
		const numbers = [];

		if(wrapper !== null) {

			const checkboxes = Array.from(wrapper.querySelectorAll('input[type="checkbox"]'));

			checkboxes.forEach(node => {

				const amount = Reconciliation.getCents(node.dataset.amountLeft);

				if(node.checked && checked.length > 0 && (isDocument === false || deducted + amount >= documentLeft)) {
					node.checked = false;
				}

				if(node.checked) {
					deducted += amount;
					numbers.push(node.closest('tr').qs('a').textContent.trim());
				}

			});

			checkboxes.forEach(node => {

				const amount = Reconciliation.getCents(node.dataset.amountLeft);
				const row = node.closest('tr');
				const reason = row.qs('.reconciliation-documents-reason');

				const isTooHigh = (isDocument && node.checked === false && deducted + amount >= documentLeft);

				node.disabled = (checked.length > 0 && isDocument === false) || isTooHigh;
				row.classList.toggle('color-muted', node.disabled);

				reason.classList.toggle('hide', isTooHigh === false);

				if(isTooHigh) {
					const template = (deducted + amount > documentLeft) ? wrapper.dataset.reasonHigher : wrapper.dataset.reasonEqual;
					reason.textContent = template.replace('{value}', documentNumber);
				}

			});

			wrapper.qs('tfoot').classList.toggle('hide', numbers.length === 0);
			wrapper.qs('.reconciliation-documents-total').textContent = formatNumber(deducted / 100);

		}

		if(single !== null) {

			// Une ligne que le virement règle au-delà de son reste se rapproche de tout le virement, sans avoir déduit
			const maximum = (single.dataset.overpaid && deducted === 0) ?
				missing :
				Math.max(0, Math.min(missing, documentLeft - deducted));

			field.max = maximum / 100;
			field.value = (maximum / 100).toFixed(2);

		} else if(checked.length > 1) {

			const first = Reconciliation.getCents(checked[0].dataset.amountLeft);

			field.max = first / 100;
			field.value = (first / 100).toFixed(2);

		} else {

			// Sans document coché, le champ revient à ce que l'opération propose à l'ouverture du panneau
			field.max = field.defaultValue;
			field.value = field.defaultValue;

		}

		field.dataset.deducted = deducted;
		field.dataset.documentLeft = (isDocument ? documentLeft : 0);
		field.dataset.documentNumber = documentNumber;

		const submit = qs('#panel-bank-reconciliation [data-confirm]');

		if(numbers.length === 0) {
			submit.dataset.confirm = submit.dataset.confirmAlone;
		} else {
			const template = (numbers.length === 1) ? submit.dataset.confirmOne : submit.dataset.confirmMany;
			submit.dataset.confirm = template.replace('{numbers}', numbers.join(', '));
		}

		checked.filter(node => node.dataset.confirmDead).forEach(node => {
			submit.dataset.confirm += ' ' + node.dataset.confirmDead;
		});

		Reconciliation.updateBreakdown();

	}

	static updateBreakdown() {

		const field = qs('#panel-bank-reconciliation [data-cashflow-missing]');
		const breakdown = qs('#panel-bank-reconciliation .reconciliation-breakdown');
		const checked = Reconciliation.getDocuments().filter(node => node.checked);
		const single = (checked.length === 1) ? checked[0] : null;

		const missing = Reconciliation.getCents(field.dataset.cashflowMissing);
		const gapMax = Reconciliation.getCents(field.dataset.gapMax);
		const deducted = parseInt(field.dataset.deducted || 0);
		const documentLeft = parseInt(field.dataset.documentLeft || 0);
		const amount = Reconciliation.getCents(field.value || 0);
		const commission = Reconciliation.getCents(field.dataset.commission || 0);

		let text = null;

		if(deducted > 0 && documentLeft > 0 && amount > 0) {

			const total = amount + deducted;
			const template = (total >= documentLeft) ? breakdown.dataset.settled : breakdown.dataset.partial;

			text = template
				.replace('{number}', Reconciliation.encode(field.dataset.documentNumber))
				.replace('{total}', money(total / 100))
				.replace('{amount}', money(amount / 100))
				.replace('{deducted}', money(deducted / 100))
				.replace('{left}', money((documentLeft - total) / 100));

		} else if(single !== null && commission > 0 && amount > 0 && field.validity.valid) {

			// La commission retenue sur le virement complète le montant rapproché : le document est soldé
			// quand l'écart qui reste tient sous le seuil, et l'enregistrement le refuse au-delà
			const left = Reconciliation.getCents(single.dataset.amountLeft);

			if(Math.abs(left - amount - commission) <= gapMax) {
				text = breakdown.dataset.commission
					.replace('{number}', Reconciliation.encode(single.closest('tr').qs('a').textContent.trim()))
					.replace('{amount}', money(amount / 100))
					.replace('{commission}', money(commission / 100));
			}

		} else if(single !== null && amount > 0 && field.validity.valid) {

			const gap = missing - amount;

			// Un règlement plus gros que le manquant ne se rapproche que de tout le manquant, et sous le
			// plafond du serveur : le règlement désigné par la précomptabilité arrive dans la liste sans
			// borne. Hors de ces deux conditions l'enregistrement le refusera, et aucune phrase ne
			// s'affiche.
			const payment = single.value.startsWith('payment-') ? Reconciliation.getCents(single.dataset.amountLeft) : 0;
			const over = payment - missing;

			let template = null;
			let left = gap;

			const documentLeft = Reconciliation.getCents(single.dataset.amountLeft);
			const isInvoice = single.value.startsWith('invoice-');

			if(single.dataset.refund) {

				// Le virement sortant rend tout ou partie de ce que la structure a choisi de rendre : le serveur le borne
				// au manquant de l'opération et au reste à rendre
				if(gap === 0 && amount <= documentLeft) {
					left = documentLeft - amount;
					template = (left > 0) ? breakdown.dataset.refundPartial : (isInvoice ? breakdown.dataset.refundInvoice : breakdown.dataset.refundSale);
				} else if(gap > 0 && amount <= documentLeft) {
					template = (gap <= gapMax) ? breakdown.dataset.gapAutomatic : breakdown.dataset.gapManual;
				}

			} else if(single.dataset.overpaid && amount > documentLeft) {

				// Au-delà du reste, le virement ne règle la pièce que pour solder l'opération : le trop-perçu se traite sur sa fiche
				if(gap === 0) {
					left = amount - documentLeft;
					// Le lien vers la fiche de la pièce, dont le serveur donne l'adresse et le nom sur sa case
					template = breakdown.dataset.overpaid.replace('{link}', '<a href="'+ Reconciliation.encode(single.dataset.overpaidUrl) +'" target="_blank">'+ Reconciliation.encode(single.dataset.overpaidName) +'</a>');
				}

			} else if(over > 0) {
				if(gap <= 0 && payment <= Reconciliation.getCents(field.dataset.paymentMax)) {
					template = breakdown.dataset.gapOver;
					left = over;
				}
			} else if(gap <= 0) {
				template = breakdown.dataset.exact;
			} else if(gap <= gapMax) {
				template = breakdown.dataset.gapAutomatic;
			} else {
				template = breakdown.dataset.gapManual;
			}

			// La commission lue sur la vente reste due après ce rapprochement : son justificatif la soldera
			const commissionLeft = Reconciliation.getCents(single.dataset.commissionLeft || 0);

			if(template === breakdown.dataset.exact && commissionLeft > 0 && Math.abs(documentLeft - amount - commissionLeft) <= gapMax) {
				template = breakdown.dataset.commissionLeft;
				left = documentLeft - amount;
			}

			text = (template === null) ? null : template
				.replace('{number}', Reconciliation.encode(single.closest('tr').qs('a').textContent.trim()))
				.replace('{amount}', money(amount / 100))
				.replace('{left}', money(left / 100));

		}

		breakdown.classList.toggle('hide', text === null);

		if(text !== null) {
			breakdown.innerHTML = text;
		}

		Reconciliation.updateSummary(checked, missing, gapMax);

	}

	static updateSummary(checked, missing, gapMax) {

		const summary = qs('#panel-bank-reconciliation .reconciliation-documents-summary');

		summary.classList.toggle('hide', checked.length < 2);

		if(checked.length < 2) {
			return;
		}

		const total = checked.reduce((sum, node) => sum + Reconciliation.getCents(node.dataset.amountLeft), 0);
		const gap = missing - total;

		let template;

		if(gap <= 0) {
			template = summary.dataset.exact;
		} else if(gap <= gapMax) {
			template = summary.dataset.gapAutomatic;
		} else {
			template = summary.dataset.gapManual;
		}

		summary.innerHTML = template
			.replace('{count}', checked.length)
			.replace('{total}', money(total / 100))
			.replace('{left}', money(gap / 100));

	}

	// Le panneau d'un règlement, miroir de `ReconciliationLib::getSplitForPayment()` : les lignes suivent
	// l'ordre du serveur, par date puis par opération, et chacune reçoit ce qui reste du règlement, jusqu'à
	// son manquant. Une sélection où une opération ne recevrait rien, ou qui dépasse le règlement de plus
	// que l'écart toléré, est refusée.
	static splitCashflows(nodes, payment, gapMax) {

		let rest = payment;
		let total = 0;

		for(const node of nodes) {

			if(rest <= 0) {
				return null;
			}

			rest -= Math.min(rest, Reconciliation.getCents(node.dataset.amountLeft));
			total += Reconciliation.getCents(node.dataset.amountLeft);

		}

		if(total - payment > gapMax) {
			return null;
		}

		return {total: total, left: payment - total};

	}

	static updateCashflows() {

		const summary = qs('#panel-bank-reconciliation-payment .reconciliation-documents-summary');
		const payment = Reconciliation.getCents(summary.dataset.payment);
		const gapMax = Reconciliation.getCents(summary.dataset.gapMax);

		const cashflows = Array.from(document.querySelectorAll('#panel-bank-reconciliation-payment [name^="cashflow["]'));
		const checked = cashflows.filter(node => node.checked);

		cashflows.forEach(node => {

			const isRefused = (
				node.checked === false &&
				checked.length > 0 &&
				Reconciliation.splitCashflows(cashflows.filter(other => other.checked || other === node), payment, gapMax) === null
			);

			node.disabled = isRefused;
			node.closest('tr').classList.toggle('color-muted', isRefused);

		});

		summary.classList.toggle('hide', checked.length === 0);

		if(checked.length === 0) {
			return;
		}

		const split = Reconciliation.splitCashflows(checked, payment, gapMax);
		const count = (checked.length === 1 ? summary.dataset.countOne : summary.dataset.countMany).replace('{value}', checked.length);

		// Garde : une case qui rendrait la sélection refusée est désactivée ci-dessus, et une sélection
		// refusée ne s'atteint plus au clic ; si elle s'atteint, l'écran dit le refus du serveur
		if(split === null) {
			summary.textContent = summary.dataset.refused;
			return;
		}

		const last = checked[checked.length - 1];

		let template;

		if(split.left === 0) {
			template = summary.dataset.exact;
		} else if(split.left < 0) {
			template = summary.dataset.gapAutomatic;
		} else if(split.left <= gapMax && Reconciliation.getCents(last.dataset.amountLeft) + split.left <= Reconciliation.getCents(last.dataset.paymentMax)) {
			template = summary.dataset.gapOver;
		} else {
			template = summary.dataset.gapManual;
		}

		summary.textContent = template
			.replace('{count}', count)
			.replace('{total}', money(split.total / 100))
			.replace('{left}', money(Math.abs(split.left) / 100));

	}

	// Le moyen choisi filtre les règlements proposés : le panneau se recharge sur lui, avec les lignes
	// déjà cochées.
	static filterMethod(select) {

		const url = new URL(select.dataset.url, location.href);
		url.searchParams.set('paymentMethod', select.value || 0);

		Reconciliation.getDocuments()
			.filter(node => node.checked)
			.forEach(node => url.searchParams.append('checked[]', node.value));

		new Ajax.Query(select)
			.url(url)
			.method('get')
			.fetch();

	}

}

// On soumet le formulaire à la sélection d'une contrepartie, mais pas quand on vide le champ (croix)
document.delegateEventListener('autocompleteSelect', '[data-autocomplete-field="customerOrThirdparty"]', function(e) {

	if(e.detail.value) {
		this.dispatchEvent(new CustomEvent('submit'));
	}

});
