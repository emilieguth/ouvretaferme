/**
 * La feuille d'une opération de la liste d'un import (SaleUi::getTableGroups()), au téléphone : la carte n'y montre
 * que le libellé, le montant, la date et la référence, et son toucher ouvre la feuille de ses écritures. La page n'a
 * qu'une feuille, créée au premier toucher et remplie depuis les cellules du rang touché, que le bureau montre en
 * colonnes : aucun second balisage, et aucun texte qui ne soit déjà dans la page.
 */
class PreaccountingImport {

	static row = null;

	/** Un rang s'ouvre tant que son chevron est montré, c'est-à-dire sous 768 px : le chevron est le lien qui couvre la
	 * carte, que le doigt touche partout où le rang n'a pas d'autre geste, et que le clavier atteint. Un lien, un
	 * bouton ou un champ du rang (la référence, l'interrupteur d'une opération bancaire, le lien d'une mention) garde
	 * son geste. */
	static touch(event) {

		const row = event.target.closest('.preaccounting-import-list > .util-table-row');

		if(row === null) {
			return;
		}

		const link = event.target.closest('a.util-link-cover');

		if(link === null && event.target.closest('a, button, label, input, select, summary') !== null) {
			return;
		}

		const chevron = row.qs('.preaccounting-import-list-open');

		if(chevron === null || window.getComputedStyle(chevron).display === 'none') {
			return;
		}

		event.preventDefault();

		this.open(row);

	}

	static open(row) {

		const sheet = this.getSheet();
		const panel = sheet.qs('.util-sheet-panel');

		panel.innerHTML = '';
		panel.append(this.getGrab(), this.getHead(row), this.getBody(row));

		this.row = row;

		sheet.hidden = false;
		document.body.classList.add('util-sheet-open');

		panel.focus();

	}

	static close() {

		const sheet = qs('#preaccounting-import-sheet');

		if(sheet !== null) {
			sheet.hidden = true;
			sheet.qs('.util-sheet-panel').innerHTML = '';
		}

		document.body.classList.remove('util-sheet-open');

		// Le clavier reprend où il était, sur la carte ouverte, si la page l'a gardée
		if(this.row?.isConnected) {
			this.row.qs('a.util-link-cover').focus();
		}

		this.row = null;

	}

	static closeEscape() {

		if(this.row === null) {
			return false;
		}

		this.close();

		return true;

	}

	static getSheet() {

		let sheet = qs('#preaccounting-import-sheet');

		if(sheet !== null) {
			return sheet;
		}

		sheet = this.create('div', 'util-sheet');
		sheet.id = 'preaccounting-import-sheet';
		sheet.hidden = true;

		const scrim = this.create('div', 'util-sheet-scrim');
		scrim.addEventListener('click', () => this.close());

		const panel = this.create('div', 'util-sheet-panel');
		panel.tabIndex = -1;

		sheet.append(scrim, panel);
		document.body.append(sheet);

		return sheet;

	}

	static getGrab() {
		return this.create('div', 'util-sheet-grab');
	}

	/** Le titre dit l'opération comme la carte : sa référence, quand elle en a une, et son montant. */
	static getHead(row) {

		const head = this.create('div', 'util-sheet-head');
		const title = this.create('h4');

		const link = this.getLink(row);

		title.textContent = [link?.textContent.trim(), this.getAmount(row)].filter(text => text).join(' · ');

		const close = this.create('a', 'util-sheet-close');
		close.innerHTML = Lime.Asset.icon('x-lg');
		close.addEventListener('click', () => this.close());

		head.append(title, close);

		return head;

	}

	static getBody(row) {

		const body = this.create('div', 'util-sheet-body');

		// La date et le libellé entier, que la carte coupe à la largeur de l'écran
		const identity = this.create('div', 'util-deck-row');
		const name = this.create('div', 'util-deck-row-name');
		const date = this.create('div', 'util-annotation');

		date.textContent = row.qs('.preaccounting-import-list-date').textContent.trim();
		name.append(date, ...Array.from(row.qs('.preaccounting-import-list-customer').childNodes, node => node.cloneNode(true)));
		identity.append(name);
		body.append(identity);

		const link = this.getLink(row);

		if(link !== null) {

			const target = this.create('a', 'util-deck-row');
			target.href = link.href;

			const label = this.create('div', 'util-deck-row-name');
			label.textContent = link.dataset.sheetLabel ?? link.textContent.trim();

			const arrow = this.create('span', 'util-deck-arrow');
			arrow.innerHTML = Lime.Asset.icon('chevron-right');

			target.append(label, arrow);
			body.append(target);

		}

		const title = this.create('h5', 'preaccounting-import-sheet-title');
		title.textContent = row.closest('.preaccounting-import-list').qs('.preaccounting-import-list-entries').textContent.trim();

		body.append(title, this.getEntries(row));

		return body;

	}

	/** Le montant de l'opération, première ligne de sa cellule, qu'il soit dans un bloc ou en texte nu, hors du lien qui ouvre
	 * la feuille et de ce que la cellule porte dessous (badge « Partiel », opération bancaire rapprochée). */
	static getAmount(row) {

		const node = Array.from(row.qs('.preaccounting-import-list-amount').childNodes).find(node => node.textContent.trim() !== '');

		return (node === undefined || node.classList?.contains('preaccounting-import-list-open')) ? '' : node.textContent.trim();

	}

	/** Le lien de la référence : celui de la cellule, ou du libellé d'une opération bancaire, hors des mentions. */
	static getLink(row) {

		const reference = row.qs('.preaccounting-import-list-reference');

		return reference.qs(':scope > a[href], :scope > div:first-child > a[href]');

	}

	/**
	 * Une ligne de table par écriture, ses trois colonnes au même x d'une écriture à l'autre : le compte et son nom,
	 * le sens, le montant, et sous lui le mode de règlement quand il ne redit pas celui du cahier. Le bureau les écrit
	 * dans quatre cellules, une ligne par écriture.
	 */
	static getEntries(row) {

		const accounts = this.getAccounts(row.qs('.preaccounting-import-list-account'));
		const amounts = this.split(row.qs('.preaccounting-import-list-entry'));
		const directions = this.split(row.qs('.preaccounting-import-list-direction'));

		const paymentCell = row.qs('.preaccounting-import-list-payment:not(.preaccounting-import-list-payment-register)');
		const payments = (paymentCell === null) ? [] : this.split(paymentCell);

		const table = this.create('table');
		const tbody = this.create('tbody');

		accounts.forEach((account, index) => {

			const tr = this.create('tr');

			const accountCell = this.create('td');
			accountCell.append(...account.number);

			if(account.name !== '') {
				const name = this.create('div', 'util-annotation');
				name.textContent = account.name;
				accountCell.append(name);
			}

			const directionCell = this.create('td', 'text-center preaccounting-import-sheet-direction');
			directionCell.append(...(directions[index] ?? []));

			const amountCell = this.create('td', 'text-end preaccounting-import-sheet-amount');
			const amount = this.create('b');
			amount.append(...(amounts[index] ?? []));
			amountCell.append(amount);

			if(payments[index] !== undefined) {
				const payment = this.create('div', 'util-annotation');
				payment.append(...payments[index]);
				amountCell.append(payment);
			}

			tr.append(accountCell, directionCell, amountCell);
			tbody.append(tr);

		});

		table.append(tbody);

		return table;

	}

	/**
	 * Chaque écriture a son numéro de compte, que le bureau nomme dans l'infobulle (AccountUi::getTooltip()), ou la
	 * marque d'un compte manquant seule. La feuille écrit le nom sous le numéro, sans le numéro que la ligne porte
	 * déjà : au doigt, l'infobulle ne s'ouvre pas.
	 */
	static getAccounts(cell) {

		return Array.from(cell.children, child => {

			const tooltip = child.qs('.util-tooltip');

			if(tooltip === null) {
				return {
					number: Array.from(child.childNodes, node => node.cloneNode(true)),
					name: ''
				};
			}

			const number = tooltip.textContent.trim();
			const text = tooltip.dataset.tooltip.trim();

			return {
				number: [document.createTextNode(number)],
				name: text.startsWith(number) ? text.substring(number.length).trim() : text
			};

		});

	}

	/** Les lignes d'une cellule que le bureau sépare par des `<br>`, chacune en nœuds copiés. */
	static split(cell) {

		const lines = [[]];

		cell.childNodes.forEach(node => {

			if(node.nodeName === 'BR') {
				lines.push([]);
			} else {
				lines[lines.length - 1].push(node.cloneNode(true));
			}

		});

		return lines;

	}

	static create(tag, className = null) {

		const element = document.createElement(tag);

		if(className !== null) {
			element.className = className;
		}

		return element;

	}

}

document.addEventListener('click', event => PreaccountingImport.touch(event));

// Échap ferme la feuille où que soit le focus, Tab pouvant l'avoir fait sortir du panneau, que rien ne retient ; et elle
// seule, comme tout ce qui s'ouvre par-dessus l'écran
Lime.Escape.register(() => PreaccountingImport.closeEscape());

// La feuille ne vaut que pour la carte : la fenêtre qui passe 768 px la referme, comme une navigation, qui remplace
// la page sous elle
window.matchMedia('(min-width: 768px)').addEventListener('change', event => {
	if(event.matches) {
		PreaccountingImport.close();
	}
});

document.addEventListener('navigation.wakeup', () => PreaccountingImport.close());
