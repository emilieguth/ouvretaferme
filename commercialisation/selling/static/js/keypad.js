/**
 * Le pavé de saisie d'un article (`KeypadUi`), sur celui du socle (`MainKeypad`, main/main/static/js/keypad.js) : ses
 * touches écrivent la valeur du champ qui a le focus et lui envoient un `input`, auquel répond `Item.recalculateLock()`,
 * comme le clavier.
 *
 * `SellingKeypad` y ajoute ce qui ne vaut que pour un article : Remise, le colisage, les prix à deux décimales et les
 * paliers de remise sur volume. Le panneau « Modifier un article », qui n'a que les cases, l'emploie tel quel
 * (`init()`). Une feuille qui montre le pavé le prolonge, et dit quel pavé est ouvert (`getCurrent()`) et ce que fait OK
 * (`validate()`) : l'étal (`SellingStall`, stall.js), la saisie rapide d'un article de la vente (`SellingItemKeypad`) et
 * l'article en cours du champ de saisie (`SellingEntryKeypad`).
 */
class SellingKeypad extends MainKeypad {

	/**
	 * Les cases d'un formulaire sans touches : un champ verrouillé se passe au clavier, et le rang des paliers suit la
	 * saisie.
	 */
	static init(form) {

		this.listen(form);
		this.refreshLock(form);

		this.refreshForm(form);

		// Le clic de `listen()` relit le pavé ouvert, qu'un formulaire sans feuille n'a pas. Un prix que le calcul réécrit
		// après un clic, comme le montant quand la croix retire la remise, reprend ses deux décimales.
		form.addEventListener('click', e => {

			this.refreshLock(form);

			// Le bouton Remiser, que `PriceInitial.switch()` vient de déplier à son propre clic, donne le focus au prix
			// remisé, comme la touche Remise du pavé (`discount()`) : la frappe qui suit s'y écrit
			if(e.target.closest('[data-price-discount="link"][data-visible="1"]') !== null) {
				form.qs('input[name^="unitPriceDiscount"]')?.focus();
			}

			setTimeout(() => this.refreshForm(form), 0);

		});

		form.addEventListener('input', () => setTimeout(() => this.refreshForm(form), 0));

		// Remiser et les croix des cases se touchent par Entrée, comme dans la feuille ; dans un champ, Entrée envoie le
		// formulaire, sans pavé ouvert à valider
		form.addEventListener('keydown', e => this.enter(e));

	}

	// Les prix à deux décimales, sauf celui qui se tape, le prix unitaire que le prix remisé remplace et le palier allumé
	// par la saisie
	static refreshForm(form) {

		form.qsa('input.util-keypad-input', field => this.formatPrice(field));
		this.markReplaced(form);
		this.markSteps(form);

	}

	// Le prix remisé tapé remplace le prix unitaire, qui passe au gris, barré. Tant que sa case montre « Aucun », rien ne
	// remplace le prix.
	static markReplaced(form) {

		const discount = form.qs('[data-price-discount="field"]:not(.hide) input[name^="unitPriceDiscount"]');
		const replaced = ((discount?.value ?? '') !== '');

		form.qsa('.selling-keypad-price', field => field.classList.toggle('util-keypad-field-replaced', replaced));

	}

	// Remise ouvre le prix remisé et y passe
	static pressSide(key, keypad) {

		if(key === 'discount') {
			this.discount(keypad);
		}

	}

	// Le colisage, strictement positif, ne prend pas de signe
	static acceptSign(field) {
		return field.name.startsWith('packaging') === false;
	}

	// Un prix quitté se lit à deux décimales, comme les montants
	static leaveField(field) {
		this.formatPrice(field);
	}

	// Remise suit le bouton qu'elle touche, que le verrou sur le prix unitaire rend indisponible (`Item.setLock()`).
	// `Item.lock()` déplace le verrou, quand la deuxième case remplie verrouille la troisième (`Item.relock()`).
	static refreshLock(keypad = this.getCurrent()) {

		super.refreshLock(keypad);

		if(keypad === null) {
			return;
		}

		const disabled = keypad.qs('[data-price-discount="link"]')?.classList.contains('disabled') ?? false;
		keypad.qsa('[data-key="discount"]', key => key.classList.toggle('disabled', disabled));

	}

	/**
	 * Le bouton Colisage pose un colisage, dont la case prend sa place, à côté de Vendu, et où le pavé écrit ; la croix de
	 * la case le retire, la vide, et l'article se compte dans l'unité du produit (`Item.addPackaging()`,
	 * `Item.removePackaging()`, qui échangent la case et le bouton).
	 */
	static packaging(link) {

		// Les cases du bouton touché : le pavé, dans sa feuille ou dans une ligne fermée de l'étal qui montre un champ
		// refusé, ou le formulaire du panneau
		const keypad = link.closest('.item-write');
		const field = keypad.qs('[name^="packaging"]');

		if(field.closest('.item-write-packaging-field').classList.contains('hide')) {
			Item.addPackaging(field);
			field.focus({preventScroll: true});
		} else {
			Item.removePackaging(field);
			keypad.qs('[name^="number"]').focus();
		}

		this.refresh();

	}

	/**
	 * La touche Remise pose la case du prix remisé quand elle n'est pas là, par le bouton caché qui la déplie
	 * (`PriceInitial.switch()`), et y passe le focus, où le pavé écrit ensuite. La case en vue, elle la retire avec sa
	 * remise, par la croix de la case, qui recalcule aussi le montant, et la touche écrit de nouveau dans le prix unitaire.
	 */
	static discount(keypad) {

		const link = keypad.qs('[data-price-discount="link"]');

		if(link.classList.contains('disabled')) {
			return;
		}

		if(link.dataset.visible === '1') {
			keypad.qs('[data-price-discount="trash"]').click();
			keypad.qs('[name^="unitPrice"]:not([name^="unitPriceDiscount"])').focus();
			return;
		}

		PriceInitial.switch(link);

		keypad.qs('[name^="unitPriceDiscount"]').focus();

	}

	/**
	 * Un prix écrit à moins de deux décimales les prend, sauf dans le champ où se tape la valeur. Un prix plus précis
	 * reste tel quel : aucun chiffre ne se perd.
	 */
	static formatPrice(field) {

		if(
			field.matches('[name="unitPrice"], [name="unitPriceDiscount"], [name="price"], [name^="unitPrice["], [name^="unitPriceDiscount["], [name^="price["]') === false ||
			field === document.activeElement ||
			/^-?[0-9]+(\.[0-9])?$/.test(field.value) === false
		) {
			return;
		}

		field.value = parseFloat(field.value).toFixed(2);

	}

	/**
	 * Le rang des paliers suit la saisie : la pastille du prix appliqué, prix remisé ou prix unitaire, s'allume, les
	 * autres s'éteignent (`badge-off`), comme dans la saisie au marché (`Merchant.markPriceSteps()`).
	 */
	static markSteps(container) {

		const unitPrice = container.qs('[name="unitPrice"], [name^="unitPrice["]');
		const discount = container.qs('[name="unitPriceDiscount"], [name^="unitPriceDiscount["]');

		if(unitPrice === null) {
			return;
		}

		const applied = parseFloat((discount !== null && discount.value !== '') ? discount.value : unitPrice.value);

		container.qsa('.util-keypad-fields > .badges [data-price]', node => {
			node.classList.toggle('badge-off', parseFloat(node.dataset.price) !== applied);
		});

	}


}

/**
 * La saisie rapide d'un article de la vente : une cellule de la liste des articles ouvre la feuille du pavé de son
 * article (`KeypadUi::getSheet()`), sur le champ de la cellule. OK poste son formulaire, et la liste se recharge ; la
 * croix, le voile et Échap la referment, et une copie prise à l'ouverture rend les valeurs d'avant.
 */
class SellingItemKeypad extends SellingKeypad {

	static sheet = null;
	static saved = null;
	static opener = null;

	static init(sheet) {

		// La liste rechargée par OK remplace les feuilles sans réveil de navigation : la feuille ouverte a quitté la page,
		// et le blocage du défilement qu'elle a posé se lève avec elle
		if(this.sheet !== null && this.sheet.isConnected === false) {
			this.close();
		}

		this.listen(sheet);
		this.listenSheet(sheet);

		// Sans clavier du système au doigt : le pavé écrit dans les champs. En lecture seule, le champ n'a ni curseur ni
		// poignée de sélection : sur iPhone, ceux du Montant, au ras des touches, prenaient les touchers de l'effacement.
		if(document.body.dataset.touch === 'yes') {
			sheet.qsa('.util-keypad-fields input:not([type="hidden"])', node => {
				node.inputMode = 'none';
				node.readOnly = true;
			});
		}

	}

	static getCurrent() {
		return (this.sheet !== null && this.sheet.isConnected) ? this.sheet.qs('.util-keypad') : null;
	}

	static open(cell) {

		const sheet = qs('#item-keypad-'+ cell.dataset.item);

		if(sheet === null) {
			return;
		}

		this.close();

		this.sheet = sheet;
		this.opener = cell;
		this.keyboard = false;

		const keypad = sheet.qs('.util-keypad');

		// Une copie d'un champ garde sa valeur du moment
		this.saved = keypad.cloneNode(true);

		sheet.hidden = false;
		document.body.classList.add('util-sheet-open');

		this.refreshLock();
		this.refresh();

		this.getOpenField(keypad, cell.dataset.property)?.focus({preventScroll: true});

	}

	/**
	 * Le champ de la cellule touchée. Une cellule sans champ, ou dont le champ est verrouillé, ouvre sur la valeur que la
	 * structure saisit par défaut (`data-number-default`, marketSaleDefaultDecimal) : la quantité, ou le montant d'un
	 * produit au poids.
	 */
	static getOpenField(keypad, property) {

		const name = {'number': 'number', 'packaging': 'packaging', 'unit-price': 'unitPrice', 'price': 'price'}[property] ?? null;
		const free = field => (field !== null && field.classList.contains('disabled') === false && field.closest('.util-keypad-field.hide') === null) ? field : null;

		return (
			(name !== null ? free(keypad.qs('input.util-keypad-input[name^="'+ name +'["]')) : null) ??
			free(keypad.qs('input.util-keypad-input[name^="'+ (keypad.dataset.numberDefault === '0' ? 'price' : 'number') +'["]')) ??
			this.getFreeField(keypad)
		);

	}

	/**
	 * La feuille se referme sans rien poster : la copie prise à l'ouverture reprend la place du pavé, avec les valeurs
	 * d'avant. Une feuille que le rechargement de la liste a retirée de la page n'a plus rien à rendre.
	 */
	static close() {

		const sheet = this.sheet;

		this.sheet = null;
		this.keyField = null;

		if(sheet === null) {
			return;
		}

		document.body.classList.remove('util-sheet-open');

		if(sheet.isConnected) {

			if(this.saved !== null) {
				sheet.qs('.util-keypad').replaceWith(this.saved);
			}

			sheet.hidden = true;

		}

		this.saved = null;

		this.opener?.focus({preventScroll: true, focusVisible: this.keyboard});
		this.opener = null;

	}

	/**
	 * OK poste le formulaire du pavé, qui recharge la liste. Un champ numérique qui ne sait pas lire sa saisie (« 8. »
	 * dans une autre langue) rend une valeur vide : OK refuse, et le champ garde le focus.
	 */
	static validate() {

		const keypad = this.getCurrent();

		if(keypad === null) {
			return;
		}

		const unreadable = Array.from(keypad.querySelectorAll('input.util-keypad-input')).find(field => field.validity.badInput);

		if(unreadable !== undefined) {
			MainJuiciness.refuse(unreadable.closest('.util-keypad-field'));
			unreadable.focus();
			return;
		}

		keypad.dispatchEvent(new CustomEvent('submit'));

	}

	static refresh() {

		const keypad = this.getCurrent();

		if(keypad === null) {
			return;
		}

		this.refreshForm(keypad);

	}

	// Échap referme la feuille, avant ce qui est dessous
	static closeEscape() {

		if(this.getCurrent() === null) {
			return false;
		}

		this.keyboard = true;
		this.close();

		return true;

	}

}

// Une navigation lève le blocage du défilement que la feuille a posé
document.addEventListener('navigation.wakeup', () => SellingItemKeypad.close());

Lime.Escape.register(() => SellingItemKeypad.closeEscape());

/**
 * L'article en cours du champ de saisie (`SaleIntentionUi::getPad()`) : le champ tient le pavé et le pose
 * (`EntryField.setPad()`), Vendu se réécrit dans la phrase et les autres cases partent avec elle
 * (`EntryField.changePad()`), OK valide l'article comme sa ligne de la liste.
 */
class SellingEntryKeypad extends SellingKeypad {

	static init(keypad, touch) {

		this.listen(keypad);
		this.listenSheet(keypad);

		keypad.keypadTouch = touch;

		// Au doigt, sans clavier du système : le pavé écrit dans les cases, et sa touche Remise remplace le bouton
		if(touch) {
			keypad.qsa('.util-keypad-fields input', node => node.inputMode = 'none');
			keypad.qs('[data-price-discount="link"]')?.classList.add('hide');
		}

		// « Remiser », au bureau, ouvre le prix remisé pour qu'on l'écrive : la frappe y va, pas dans la phrase
		keypad.qs('[data-price-discount="link"]')?.addEventListener('click', () => setTimeout(() => keypad.qs('[name^="unitPriceDiscount"]')?.focus({preventScroll: true}), 0));

		// La case touchée devient celle où écrit la touche (`listen()`, qui la retient avant)
		keypad.addEventListener('focusin', () => this.refreshTarget(keypad));

		this.refreshLock(keypad);
		this.refreshForm(keypad);
		this.refreshTarget(keypad);

	}

	// La case où écrit une touche : la dernière case touchée du pavé, même quand le focus est retourné à la phrase, sinon
	// Vendu, ou la première case libre quand il est verrouillé. Le pavé que la lecture de la phrase remplace repart de
	// Vendu (`EntryField.setPad()`). Une case verrouillée depuis ne reçoit rien (`press()`).
	static getTarget(keypad) {

		if(this.keyField !== null && keypad.contains(this.keyField)) {
			return this.keyField;
		}

		return keypad.qs('input.util-keypad-input[name^="number["]:not(.disabled)') ?? this.getFreeField(keypad);

	}

	// Au doigt, la phrase garde le focus, que le pavé ne lui prend pas pendant la frappe : la case où écrira la touche
	// suivante se marque comme la case active de l'étal (keypad.css), tant qu'aucune n'a le focus. À la souris, sans
	// touches, la frappe va à la phrase et aucune case ne se marque.
	static refreshTarget(keypad) {

		const field = (keypad.keypadTouch === true) ? this.getTarget(keypad) : null;
		const target = (field !== null && field.classList.contains('disabled') === false) ? field.closest('.util-keypad-field') : null;

		keypad.qsa('.util-keypad-field', node => node.classList.toggle('util-keypad-target', node === target));

	}

	static getCurrent() {
		return EntryField.getPadKeypad(qs('#entry-omnibox'));
	}

	// La phrase se tape dans le champ, sans case du pavé sous le focus : une touche écrit alors dans la case marquée
	// (`getTarget()`), Vendu tant qu'aucune n'a été touchée, sa valeur sélectionnée comme une case qu'on vient de toucher.
	static press(button) {

		const keypad = this.getCurrent();

		if(keypad !== null && this.getTarget(keypad) !== this.keyField) {
			this.keyField = this.getTarget(keypad);
			this.keySelected = true;
		}

		super.press(button);

	}

	static validate() {
		EntryField.validatePad(qs('#entry-omnibox'));
	}

	static refresh() {

		const keypad = this.getCurrent();

		if(keypad === null) {
			return;
		}

		this.refreshForm(keypad);
		this.refreshTarget(keypad);

		EntryField.changePad(qs('#entry-omnibox'));

	}

}
