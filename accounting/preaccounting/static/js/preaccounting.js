
document.delegateEventListener('autocompleteSelect', '#preaccounting-payment-customer input[data-autocomplete-field="customer"]', function(e) {

	const url = qs('form#preaccounting-payment-customer').getAttribute('action') + '&customer=' + e?.detail?.value;
	Lime.History.replaceState(url);

	new Ajax.Query()
		.url(url)
		.method('get')
		.fetch();

});
document.delegateEventListener('autocompleteUpdate', '#preaccounting-payment-customer input[data-autocomplete-field="customer"]', function(e) {

	if(e.detail.value) {

		const url = qs('form#preaccounting-payment-customer').getAttribute('action') + '&customer=' + e.detail.value;
		Lime.History.replaceState(url);

		new Ajax.Query()
			.url(url)
			.method('get')
			.fetch();
	}
});

document.delegateEventListener('autocompleteSelect', 'input[data-preaccounting-account]', function(e) {

	// Seul un compte que l'écran vient de poser se retire en vidant le champ
	if(e.detail.value === '' && this.dataset.preaccountingAccount !== 'removable') {
		return;
	}

	// Un compte tapé en tête s'écrit sur les lignes qu'elle réunit, et non par son formulaire
	const head = this.closest('.purchase-accounts-set');

	if(head !== null) {
		Preaccounting.writePurchaseSet(head, e.detail.value);
		return;
	}

	// Un compte tapé sur une ligne de groupe ne vaut que pour elle : elle en sort avant que le compte s'écrive
	const row = this.closest('.purchase-accounts-set-sub');

	if(row !== null && this.closest('.purchase-accounts-place-set') !== null) {
		Preaccounting.leavePurchaseRow(row, true);
	}

	this.dispatchEvent(new CustomEvent('submit'));

});

class Preaccounting {

	static choosePurchaseSet(pill) {

		Preaccounting.writePurchaseSet(pill.closest('.purchase-accounts-set'), pill.dataset.accountNumber);

	}

	/**
	 * Un compte cliqué ou tapé en tête d'un groupe s'écrit sur les lignes qu'elle réunit à cet instant, et
	 * reste celui de la tête : c'est celui que reçoit une ligne qu'on y remet.
	 */
	static writePurchaseSet(head, accountNumber) {

		new Ajax.Query(head)
			.url(head.dataset.url)
			.body({
				from: head.dataset.from,
				accountNumber: accountNumber,
				lines: Preaccounting.getPurchaseSetSubs(head).map(row => row.dataset.order)
			})
			.fetch();

	}

	/**
	 * La cellule porte les deux formes d'une ligne de groupe, et la classe du rang choisit celle qui se
	 * montre. Une ligne qui sort, ou que le groupe rend en se défaisant, perd le compte que la tête lui a
	 * écrit et repart de sa propre proposition.
	 */
	static leavePurchaseSet(link) {

		const row = link.closest('.util-table-row');

		Preaccounting.leavePurchaseRow(row);
		Preaccounting.flashPurchaseRow(row);

	}

	/** Une ligne qui sort avec un compte tapé le garde : celui-ci s'écrit juste après, à la place de celui de la tête. */
	static leavePurchaseRow(row, keep = false) {

		const head = Preaccounting.getPurchaseSetHead(row);
		const subs = Preaccounting.getPurchaseSetSubs(head);

		row.dataset.left = '1';
		subs[subs.length - 1].after(row);

		Preaccounting.releasePurchaseRow(row);

		const released = Preaccounting.recountPurchaseSet(head);
		const rows = (keep ? released : [row, ...released]).filter(line => Preaccounting.isPurchaseRowDone(line));

		if(rows.length > 0) {

			new Ajax.Query(head)
				.url(head.dataset.leaveUrl)
				.body({
					from: head.dataset.from,
					lines: rows.map(line => line.dataset.order)
				})
				.fetch();

		}

	}

	/**
	 * Le groupe se reforme à la place de sa première ligne, avec celles qui n'en étaient sorties que parce
	 * qu'il ne dépassait plus le seuil, et chacune qui n'a pas de compte reçoit celui que la tête a cliqué.
	 */
	static rejoinPurchaseSet(link) {

		const row = link.closest('.util-table-row');
		const head = Preaccounting.getPurchaseSetHead(row);

		delete row.dataset.left;

		const members = Preaccounting.getPurchaseSetLines(head)
			.filter(line => line.dataset.left === undefined)
			.sort((line1, line2) => line1.dataset.order - line2.dataset.order);

		members[0].before(head);
		head.hidden = false;

		let previous = head;

		members.forEach((member, index) => {

			previous.after(member);
			previous = member;

			member.classList.add('util-table-group-sub', 'purchase-accounts-set-sub');
			member.classList.toggle('purchase-accounts-followup', index > 0);

		});

		Preaccounting.recountPurchaseSet(head);
		Preaccounting.flashPurchaseRow(row);

		const chosen = head.qs('.purchase-accounts-set-accounts').dataset.accountNumber;

		if(chosen === '') {
			return;
		}

		members
			.filter(member => Preaccounting.isPurchaseRowDone(member) === false)
			.forEach(member => {

				new Ajax.Query(member)
					.url(member.qs('.purchase-accounts-place-set form').dataset.ajaxForm)
					.body({
						line: member.dataset.order,
						from: head.dataset.from,
						accountNumber: chosen,
						set: 1
					})
					.fetch();

			});

	}

	static releasePurchaseRow(row) {

		row.classList.remove('util-table-group-sub', 'purchase-accounts-set-sub', 'purchase-accounts-followup');

	}

	/**
	 * Le groupe se recompte sur ses lignes, et s'efface quand il ne dépasse plus le seuil ou ne garde
	 * qu'une ligne : chacune redevient seule, à sa place dans la facture. Rend les lignes ainsi relâchées.
	 */
	static recountPurchaseSet(head) {

		const subs = Preaccounting.getPurchaseSetSubs(head);
		const total = Preaccounting.getPurchaseSetTotal(subs);
		let released = [];

		if(subs.length < 2 || total <= Number(head.dataset.limit)) {

			released = subs;

			subs.forEach(sub => Preaccounting.releasePurchaseRow(sub));

			Preaccounting.getPurchaseSetLines(head)
				.sort((line1, line2) => line1.dataset.order - line2.dataset.order)
				.forEach(line => head.before(line));

			head.hidden = true;

		} else {
			head.qs('.purchase-accounts-set-count').textContent = subs.length;
			head.qs('.purchase-accounts-set-amount').textContent = money(total);
		}

		Preaccounting.offerPurchaseRejoin(head);

		return released;

	}

	/**
	 * « Remettre dans le groupe » n'est offert qu'à une ligne qu'on en a sortie, et quand le groupe
	 * qu'il referait passe le seuil : un lien qui ne change rien se lirait comme un geste en panne.
	 */
	static offerPurchaseRejoin(head) {

		const lines = Preaccounting.getPurchaseSetLines(head);

		lines.forEach(line => {

			const members = lines.filter(member => member === line || member.dataset.left === undefined);
			const rejoinable = (
				line.dataset.left !== undefined &&
				members.length >= 2 &&
				Preaccounting.getPurchaseSetTotal(members) > Number(head.dataset.limit)
			);

			line.qsa('.purchase-accounts-place-alone .purchase-accounts-under', under => under.hidden = (rejoinable === false));

		});

	}

	/** Une cellule repeinte rend son lien de retour : il se réévalue sur l'ensemble de la ligne. */
	static offerPurchaseRejoinRow(selector) {

		Preaccounting.offerPurchaseRejoin(Preaccounting.getPurchaseSetHead(qs(selector)));

	}

	static isPurchaseRowDone(row) {

		return row.qs('.purchase-accounts-place-set').dataset.accountNumber !== '';

	}

	static getPurchaseSetHead(row) {

		return qs('.purchase-accounts-set[data-set="'+ row.dataset.set +'"]');

	}

	static getPurchaseSetSubs(head) {

		return Array.from(document.querySelectorAll('.purchase-accounts-set-sub[data-set="'+ head.dataset.set +'"]'));

	}

	static getPurchaseSetLines(head) {

		return Array.from(document.querySelectorAll('.util-table-row[data-set="'+ head.dataset.set +'"]'));

	}

	static getPurchaseSetTotal(rows) {

		// Au centime, comme le serveur avant de comparer au seuil (`NatureLib::exceeds()`) : une somme de
		// flottants dépasse 500 € sur un groupe qui vaut 500,00 €
		const total = rows.reduce((total, row) => total + Number(row.dataset.amount), 0);

		return Math.round(total * 100) / 100;

	}

	static flashPurchaseRow(row) {

		MainJuiciness.flash(row, 'success');

	}

	/** Le nom d'un article, coupé à deux lignes, se déroule d'un clic. */
	static unfoldPurchaseName(name) {

		name.classList.remove('util-text-clamp', 'util-text-clamp-2');

	}

	static flashPurchase(selectors) {

		selectors.forEach(selector => qsa(selector, node => MainJuiciness.flash(node, 'success')));

	}

	/**
	 * Le reste à répartir d'une ligne de frais se relit à la frappe, au centime. Rien d'autre ne
	 * se calcule ici : le prorata des biens vient du serveur (`LineShareLib::getProposal()`), à
	 * l'enregistrement.
	 */
	static refreshPurchaseShare(input) {

		const form = input.closest('form');

		let remaining = Math.round(Number(form.dataset.total) * 100);

		form.qsa('input[name^="amount["]', field => remaining -= Math.round(Number(field.value) * 100));

		form.qs('.purchase-accounts-share-remaining', cell => {
			cell.textContent = money(remaining / 100);
			// Un reste positif est la répartition en cours, pas une erreur : seul le dépassement du total s'alerte.
			cell.classList.toggle('color-danger', remaining < 0);
		});

	}

	/**
	 * Sous le seul bien de sa facture, la ligne comptée avec lui porte déjà son tableau (`PurchaseUi::getShare()`) :
	 * l'ouvrir n'écrit rien, la première part changée l'enregistre.
	 */
	static openPurchaseShare(link) {

		Preaccounting.togglePurchaseShare(link.closest('.purchase-accounts-account'), true);

	}

	/** Refermé avant toute part changée, le tableau retrouve ses montants enregistrés pour la prochaine ouverture. */
	static closePurchaseShare(link) {

		const cell = link.closest('.purchase-accounts-account');

		cell.qs('.purchase-accounts-share-opened form', form => {
			form.reset();
			form.qs('input[name^="amount["]', input => Preaccounting.refreshPurchaseShare(input));
		});

		Preaccounting.togglePurchaseShare(cell, false);

	}

	static togglePurchaseShare(cell, opened) {

		cell.qs('.purchase-accounts-share-closed', node => node.hidden = opened);
		cell.qs('.purchase-accounts-share-opened', node => node.hidden = !opened);

	}

	/**
	 * Une part s'enregistre au `change` de son champ, et la part en charge fait recalculer les biens. Le
	 * tableau n'a pas de bouton d'envoi, aucune touche ne l'envoie : c'est le seul chemin, qui poste avec
	 * les montants la place des rangs (`PreaccountingPurchaseQuery`).
	 */
	static savePurchaseShare(input) {

		const form = input.closest('form');

		// Au centime comme les autres parts, y compris quand le serveur refuse la somme et ne réécrit rien
		if(input.value !== '') {
			input.value = Number(input.value).toFixed(2);
		}

		form.qs('input[name="origin"]').value = (input.name === 'amount[charge]') ? 'charge' : '';

		new PreaccountingPurchaseQuery(form)
			.url(form.dataset.ajaxForm)
			.method('post')
			.body(form.form())
			.fetch();

	}

	/**
	 * La place de chaque rang des comptes, telle que l'écran la montre au moment du geste : la réponse
	 * repeint les rangs de la facture là où ils sont (`PurchaseLib::getPlacesPosted()`), et non là où
	 * une relecture les rangerait. Un rang garde son `data-set` hors du groupe, où il porte encore ses
	 * deux formes.
	 */
	static setPurchasePlaces(body) {

		qsa('.purchase-accounts-nature .util-table-row[data-order]', row => {

			let place;

			if(row.closest('.util-fold') !== null) {
				place = 'fold';
			} else if(row.dataset.set !== undefined) {
				place = 'set';
			} else {
				place = 'alone';
			}

			body.set('place['+ row.dataset.order +']', place);

		});

	}

	/**
	 * Amène sur un mois de la synthèse d'import, le déplie et le signale quelques secondes.
	 * Un href="#ancre" ne conviendrait pas, la balise <base> du site le résout vers l'accueil.
	 */
	static goToImportMonth(anchor) {

		const month = document.getElementById(anchor);

		if(month === null) {
			return;
		}

		month.classList.add('util-deck-open');
		month.classList.remove('preaccounting-import-month-target');

		// Laisse le navigateur reprendre l'animation à zéro si le mois était déjà signalé
		requestAnimationFrame(() => month.classList.add('preaccounting-import-month-target'));

		month.scrollIntoView({behavior: 'smooth', block: 'center'});

	}

	static updatePaymentMethod(target) {

		const invoice = target.dataset.invoice;
		const paymentMethod = target.options[target.selectedIndex].value;
		const paymentStatus = target.dataset.paymentStatus;

		new Ajax.Query()
			.url('/selling/invoice:doUpdatePaymentCollection')
			.method('post')
			.body({
					id: invoice, paymentMethod, paymentStatus
			})
			.fetch();
	}

	static toggleGroupSelection(target) {

		CheckboxField.all(target.firstParent('tbody, thead').nextSibling, target.checked, '[name^="batch[]"]');

		this.changeSelection(target);

	}

	static toggleSelection(target) {

		CheckboxField.all(target.firstParent('table'), target.checked, '[name^="batch[]"]');

		this.changeSelection(target);

	}

	static changeSelection(target) {

		const type = target.getAttribute('batch-type');

		return Batch.changeSelection('#batch-accounting-' + type, null, function(selection) {

			let ids = '';
			let idsList = [];

			selection.forEach(node => {


				ids += '&ids[]='+ node.value;
				idsList[idsList.length] = node.value;

			});

			return 1;

		});

	}

	static toggleSaleAccounts(target) {

		CheckboxField.all(target.firstParent('table'), target.checked, '[name^="batch[]"]');

		this.changeSaleAccounts(target);

	}

	static hideSaleAccounts(groupId) {

		const table = qs('[data-batch="' + groupId + '"]');

		Batch.hideSelection(groupId);

		table.qsa('.sale-accounts-check', node => {
			node.checked = false;
			node.indeterminate = false;
		});

	}

	static changeSaleAccounts(target) {

		const table = target.firstParent('table');

		const all = table.qs('thead .sale-accounts-check');

		if(all !== null) {

			const boxes = Array.from(table.qsa('[name^="batch[]"]'));
			const checked = boxes.filter(box => box.checked).length;

			all.checked = (checked > 0 && checked === boxes.length);
			all.indeterminate = (checked > 0 && checked < boxes.length);

		}

		return Batch.changeSelection('#batch-sale-account', null);

	}

}

/** Un geste de répartition d'une ligne de frais (`purchase:doShareLine`), qui poste aussi la place des rangs. */
class PreaccountingPurchaseQuery extends Ajax.Query {

	body(body) {

		Preaccounting.setPurchasePlaces(body);

		return super.body(body);

	}

}
