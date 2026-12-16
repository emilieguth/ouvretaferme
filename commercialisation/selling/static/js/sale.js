document.delegateEventListener('autocompleteSelect', '#sale-create', function(e) {

	if(
		e.detail.value === '' ||
		e.detail.input.dataset.number === 'collection'
	) {
		return;
	}

	Sale.refreshCustomerCreate(e.detail.value);

});

document.delegateEventListener('autocompleteUpdate', '#sale-create', function(e) {

	if(
		e.detail.input.dataset.number === 'collection' &&
		qs('#sale-create').qsa('[name="customers[]"]').length === 0
	) {
		Sale.resetCustomerCreate();
	}


});

class Sale {

	/**
	 * L'adresse du panneau de la vente, que l'adresse de la page ne dit plus quand le client vient d'être créé dans un
	 * panneau par-dessus : sa fermeture rend l'adresse de la vente après coup (retour du 2026-12-06).
	 */
	static getCreateUrl() {

		return qs('#panel-sale-create')?.dataset.url ?? document.location.href;

	}

	static customize(target) {

		target.classList.add('hide');
		qs('#sale-customize').classList.remove('hide');

	}

	/*
	 * Choisir ou retirer le client refait tout le panneau par une requête, et il reste sur son seul champ jusqu'à la
	 * réponse (retour du 2026-12-08). Le sablier d'un panneau qui se recharge (`Lime.Panel`) couvre cette attente,
	 * mais au-dessus du panneau et non dessous : c'est lui qui se refait, et sa réponse le remonte au-dessus du sablier.
	 */
	static resetCustomerCreate() {

		let request = this.getCreateUrl();
		request = request.removeArgument('customer');

		new Ajax.Query()
			.url(request)
			.method('get')
			.waiter(Lime.getZIndex(), 333)
			.fetch();

	}

	static refreshCustomerCreate(customer) {

		let request = this.getCreateUrl();
		request = request.setArgument('customer', customer);

		new Ajax.Query()
			.url(request)
			.method('get')
			.waiter(Lime.getZIndex(), 333)
			.fetch();

	}

	static submitInvoiceSearch(target) {

		const wrapper = target.firstParent('div');

		let request = document.location.href;
		request = request.setArgument('since', wrapper.qs('input[type="number"]').value);

		const entered = Invoice.getEntered();

		new Ajax.Query(target)
			.method('get')
			.url(request)
			.fetch()
			.then(() => Invoice.setEntered(entered));

	}

	static toggleSelection(target) {

		CheckboxField.all(target.firstParent('table'), target.checked, '[name^="batch[]"], .batch-all-group');

		this.changeSelection(target);

	}

	static toggleLevelSelection(target, level) {

		let iterate = target.firstParent('tbody');

		while(
			iterate.nextSibling &&
			parseInt(iterate.nextSibling.dataset.level) > level
		) {

			CheckboxField.all(iterate.nextSibling, target.checked, '.td-checkbox [type="checkbox"]');

			iterate = iterate.nextSibling;


		}

		this.changeSelection(target);

	}

	static toggleGroupSelection(target) {

		CheckboxField.all(target.firstParent('tbody').nextSibling, target.checked, '[name^="batch[]"]');

		this.changeSelection(target);

	}

	static changeSelection() {

		const updateStatus = function(action, number) {

			qs('.batch-preparation-status .batch-'+ action);

		};

		return Batch.changeSelection('#batch-sale', null, function(selection) {

			let actions = 0;

			let taxes = null;
			let amountIncluding = 0.0;
			let amountExcluding = 0.0;
			let ids = '';
			let idsList = [];

			selection.forEach(node => {

				amountIncluding += parseFloat(node.dataset.batchAmountIncluding);
				amountExcluding += parseFloat(node.dataset.batchAmountExcluding);

				if(node.dataset.batchTaxes !== '') {

					if(taxes === null) {
						taxes = node.dataset.batchTaxes;
					} else if(taxes !== node.dataset.batchTaxes) {
						taxes = 'excluding';
					}

				}

				ids += '&ids[]='+ node.value;
				idsList[idsList.length] = node.value;

			});

			const amount = (taxes === 'excluding') ? amountExcluding : amountIncluding;

			qs(
				'.batch-item-number',
				node => {
					node.innerHTML = money(amount, 2);

					const link = node.firstParent('.batch-amount');
					link.setAttribute('href', link.dataset.url + ids);
				}
			);

			qs(
				'.batch-item-taxes',
				node => node.innerHTML = (taxes === null) ? '' : ((taxes === 'excluding') ? node.dataset.excluding : node.dataset.including)
			);

			qs(
				'.batch-prepare',
				selection.filter('[data-batch~="not-prepare"]').length > 0 ?
					node => node.hide() :
					node => {
						node.removeHide();

						node.setAttribute('href', node.dataset.url + idsList[0] +'?prepare='+ idsList.join(','));
						actions++;
					}
			);

		});

	}

	static toggleDiscountType() {

		const value = qs('[name="discountType"]').value;

		if(value === 'percent') {

			qs('[name="discountValue"]').value = 0;
			qs('[name="discountValue"]').hide();
			qs('[name="discountPercent"]').removeHide();
			qs('[name="discountPercent"]').focus();
			qs('[name="discountPercent"]').select();

		} else {

			qs('[name="discountPercent"]').value = 0;
			qs('[name="discountPercent"]').hide();
			qs('[name="discountValue"]').removeHide();
			qs('[name="discountValue"]').focus();
			qs('[name="discountValue"]').select();

		}

	}

}

document.addEventListener('entryWrite', e => SellingSaleEntry.refresh('write', e.detail));
document.addEventListener('entryCancel', e => SellingSaleEntry.refresh('cancel', e.detail));

/*
 * Une vente écrite ou annulée par le champ de saisie (`entry.js`) entre dans la liste des ventes à l'écran, ou en
 * part, par la réponse ciblée de `index:entry`, qui décide seule de ce qui se redessine. Une saisie d'une autre
 * structure, ou sans vente (une récolte), ne change rien à la liste. Une écriture puis son annulation peuvent se
 * suivre pendant l'aller-retour : la suivante attend la fin de la précédente, sans quoi les deux réponses
 * partiraient de la même liste.
 */
class SellingSaleEntry {

	static running = false;
	static pending = [];

	static refresh(action, detail) {

		const list = qs('#sale-list');

		// Une récolte ou un temps (`EntryUi::getEvent()`) ne portent pas de vente.
		if(
			list === null ||
			list.dataset.structure !== String(detail.structure) ||
			(detail.sale ?? null) === null
		) {
			return;
		}

		if(this.running) {
			this.pending.push([action, detail]);
			return;
		}

		const parameters = new URLSearchParams(location.search);

		parameters.set('id', list.dataset.structure);
		parameters.set('type', list.dataset.type);
		parameters.set('action', action);
		parameters.set('sale', detail.sale);
		parameters.set('layout', list.qs('[data-layout]')?.dataset.layout ?? '');
		const row = list.qs('tr[data-sale="'+ detail.sale +'"]');

		parameters.set('shown', row === null ? '0' : '1');
		parameters.set('group', row?.dataset.group ?? '');
		parameters.set('next', qs('#sale-next') === null ? '0' : '1');

		this.running = true;

		new Ajax.Query(list)
			.method('get')
			.url('/selling/index:entry?'+ parameters.toString())
			.fetch()
			.finally(() => {

				this.running = false;

				const next = this.pending.shift();

				if(next !== undefined) {
					this.refresh(...next);
				}

			});

	}

}

/*
 * Le montant du bouton « Rembourser » vient du serveur, à l'adresse que le formulaire porte (`data-refund-amount`), qui
 * calcule l'avoir que l'envoi créerait : le formulaire seul ne sait ni la remise ni la TVA de la livraison. Le bouton
 * reste inactif pendant le calcul et après un calcul refusé, et seule la réponse au dernier calcul du formulaire est
 * appliquée.
 */
class SellingSaleRefund {

	static timeout = null;

	static schedule(form) {

		clearTimeout(this.timeout);

		form.qs('[data-refund-submit]').setAttribute('disabled', 'disabled');

		this.timeout = setTimeout(() => this.calculate(form), 300);

	}

	static calculate(form) {

		const submit = form.qs('[data-refund-submit]');

		submit.setAttribute('disabled', 'disabled');

		new SellingSaleRefund.Calculate(form)
			.url(form.dataset.refundAmount)
			.body(new FormData(form))
			.method('post')
			.fetch()
			.then((json) => {

				if(json.amount === undefined) {
					return;
				}

				form.qs('[name="amount"]').value = json.amount;
				submit.dataset.confirm = json.confirm;

				// Pendant un envoi, le bouton dit l'envoi (`startWaiter()`) : le calcul qui suit sa réponse rendra le montant
				if(submit.classList.contains('disabled')) {
					return;
				}

				submit.innerHTML = json.label;
				submit.removeAttribute('disabled');

			}, () => {});

	}

}

/**
 * Un calcul numéroté sur son formulaire, dont les refus s'affichent sous les champs du corps du panneau. Le corps pour
 * contexte, et non le formulaire : le verrou d'une requête réactive les boutons d'envoi de son contexte à la réponse,
 * avant qu'elle soit lue, et celui du pied doit rester inactif après un refus. Une réponse arrivée après une demande
 * plus récente ne fait rien, pas même l'effacement des refus que `ok()` fait avant ses instructions. Chaque calcul a
 * son verrou, sinon le suivant serait refusé (`LOCK_FAILED`).
 */
SellingSaleRefund.Calculate = class extends Ajax.Query {

	constructor(form) {

		super(form.qs('.panel-body'));

		this.form = form;
		this.sequence = (form.refundSequence ?? 0) + 1;

		form.refundSequence = this.sequence;

		this.lockAs('refund-amount-'+ this.sequence);

	}

	ok(text, resolve, reject) {

		if(
			this.form.refundSequence !== this.sequence ||
			this.form.isConnected === false
		) {
			return;
		}

		super.ok(text, resolve, reject);

	}

};

// Le bouton est dans le pied du panneau, peint après son corps (`Lime.Panel.paint()`) : le premier calcul attend le pied.
document.addEventListener('panelAfterPaint', e => {

	if(e.target.id !== 'panel-sale-refund') {
		return;
	}

	const form = e.target.qs('form[data-refund-amount]');

	if(form !== null) {
		SellingSaleRefund.calculate(form);
	}

}, true);

// Un envoi refusé rend au bouton le libellé qu'il avait au clic (`startWaiter()`) : le calcul suivant le remet d'accord avec la sélection.
document.delegateEventListener('ajaxAfterFetch', 'form[data-refund-amount] [data-refund-submit]', function() {

	const form = this.form;

	setTimeout(() => {

		if(form.isConnected) {
			SellingSaleRefund.calculate(form);
		}

	}, 0);

});

document.delegateEventListener('input', 'form[data-refund-amount]', function() {
	SellingSaleRefund.schedule(this);
});

document.delegateEventListener('change', 'form[data-refund-amount]', function() {
	SellingSaleRefund.schedule(this);
});
