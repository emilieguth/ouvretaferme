/**
 * Le pavé de saisie (`main\KeypadUi`) : ses touches écrivent la valeur du champ qui a le focus et lui envoient un
 * `input`, comme le clavier. Le socle tient la frappe, le texte tapé que le champ numérique ne peut pas porter, la
 * sélection que la première touche remplace, le signe, la virgule et le verrou d'une case.
 *
 * Le package le prolonge, et dit quel pavé est ouvert (`getCurrent()`), ce que fait OK (`validate()`), ce que fait la
 * touche de la quatrième colonne (`pressSide()`), quel champ refuse le signe (`acceptSign()`) et ce que devient un champ
 * quitté (`leaveField()`). Son état est porté par la classe qui reçoit les gestes.
 */
class MainKeypad {

	// Le champ où écrit le pavé, et si sa valeur est encore celle que le focus a sélectionnée, sans rien tapé depuis :
	// la première touche la remplace (`press()`)
	static keyField = null;
	static keySelectedState = false;

	static get keySelected() {
		return this.keySelectedState;
	}

	// La case du champ dit si sa valeur est sélectionnée : son curseur tracé ne s'y montre pas (keypad.css)
	static set keySelected(selected) {

		this.keySelectedState = selected;

		const box = this.keyField?.closest('.util-keypad-field');

		if(box) {
			if(selected) {
				box.dataset.selected = '';
			} else {
				delete box.dataset.selected;
			}
		}

	}

	// Vrai du focus jusqu'au premier clic : le relâché du clic qui donne le focus déplacerait le curseur dans la
	// sélection, que `selectField()` repose une fois
	static keyClick = false;

	// Ce que les touches ont tapé dans ce champ depuis qu'il a le focus, le point pour séparateur, et la case qui le
	// montre à la place du champ quand celui-ci ne peut pas l'afficher (`writeText()`)
	static keyText = null;
	static keyTextBox = null;

	// Vrai le temps de l'`input` que le pavé émet lui-même, qui ne vaut pas une saisie venue d'ailleurs
	static writing = false;

	// La dernière valeur lue dans le champ actif, pour savoir ce qu'une frappe du clavier vient d'en retirer
	static keyValue = null;

	// Si le dernier geste dans le pavé est venu du clavier : seul celui-ci montre l'anneau de focus où le pavé rend la main
	static keyboard = false;

	// Le pavé que sa page retire et repose pendant une saisie lui rend son focus, comme la saisie rapide d'une vente : ce
	// focus-là ne sélectionne pas la valeur, que la touche suivante remplacerait
	static restoring = false;

	// Le pavé ouvert, où écrivent les touches : aucun hors d'une feuille
	static getCurrent() {
		return null;
	}

	static isOpen() {
		return this.getCurrent() !== null;
	}

	// OK
	static validate() {
	}

	static refresh() {
	}

	static refreshLater() {
		setTimeout(() => this.refresh(), 0);
	}

	/**
	 * Ce qui porte les cases écoute la saisie : la feuille, ou le formulaire qui les contient.
	 */
	static listen(node) {

		// Une saisie peut poser ou retirer un verrou sans clic : la tabulation le suit
		node.addEventListener('input', e => {
			this.keySelected = false;
			if(this.writing === false) {
				this.readTyped(e);
			}
			this.refreshLock(node);
			this.refreshLater();
		});

		node.addEventListener('click', e => {
			this.focusField(e.target);
			this.selectField(e.target);
			this.refreshLock();
			this.refreshLater();
		});

		// Le champ quitté passe au package (`leaveField()`). Le champ que sa page retire et repose aussitôt perd le focus et
		// le retrouve dans la même tâche : relu après elle, il n'est pas quitté.
		node.addEventListener('focusout', e => setTimeout(() => {

			// Le champ quitté ne montre plus que sa valeur, sans le séparateur resté au bout de la frappe
			if(e.target === this.keyField && document.activeElement !== e.target) {
				this.forgetText();
			}

			this.leaveField(e.target);

		}, 0));

		// Dans une feuille, un champ verrouillé ne prend pas le focus : celui qui lui arrive par un script passe au premier
		// champ libre. Un champ qui prend le focus montre sa valeur sélectionnée, que la première touche remplace.
		node.addEventListener('focusin', e => {

			if(e.target.matches('.util-keypad-fields input:not([type="hidden"])') === false) {
				return;
			}

			if(e.target.classList.contains('disabled') && this.isOpen()) {
				this.getFreeField(e.target.closest('.util-keypad-fields'))?.focus({preventScroll: true});
				return;
			}

			if(this.restoring) {
				return;
			}

			this.forgetText();
			this.keyField = e.target;
			this.keyValue = e.target.value;
			this.keySelected = true;
			this.keyClick = true;
			e.target.select();

		});

	}

	/**
	 * La feuille du pavé : le clavier y écrit comme les touches, et Entrée touche ce qui se touche au doigt.
	 */
	static listenSheet(sheet) {

		sheet.addEventListener('keydown', e => this.enter(e));
		sheet.addEventListener('keydown', e => this.type(e));

		// Le navigateur montre l'anneau sur ce qui reçoit le focus d'un script après une frappe, même quand OK se touche
		// ensuite, sans focus, au doigt : le pavé retient lui-même d'où vient son dernier geste
		sheet.addEventListener('keydown', () => this.keyboard = true, true);
		sheet.addEventListener('pointerdown', () => this.keyboard = false, true);

		// Un cadenas, ou la case d'un champ verrouillé, touchés laissent le focus au champ où le pavé écrit, jusqu'à ce que
		// le package le pose sur un champ libre
		sheet.addEventListener('mousedown', e => {
			if(
				e.target.closest('.util-keypad-lock') !== null ||
				(e.target.closest('a') === null && e.target.closest('.util-keypad-field')?.qs('input.util-keypad-input.disabled'))
			) {
				e.preventDefault();
			}
		});

		// Un champ en lecture seule touché prend le focus par le script : le toucher n'y place pas le curseur du
		// navigateur, dont la poignée resterait sous la case sans rien déplacer, le pavé écrivant au bout de la valeur
		sheet.addEventListener('mousedown', e => {
			if(e.target.matches('input.util-keypad-input:not(.disabled)') && e.target.readOnly) {
				e.preventDefault();
				e.target.focus({preventScroll: true});
			}
		});

	}

	// La croix d'une case et les boutons qui posent le colisage et la remise se touchent aussi par Entrée. Dans un champ
	// du pavé ouvert, Entrée vaut OK.
	static enter(e) {

		if(e.key !== 'Enter') {
			return;
		}

		if(e.target.matches('.util-keypad-fields input') && this.isOpen()) {
			e.preventDefault();
			if(this.refuseText() === false) {
				this.validate();
			}
			return;
		}

		if(e.target.matches('.util-keypad-toggle, .util-keypad-fields .btn[tabindex]')) {
			e.preventDefault();
			e.target.click();
		}

	}

	/**
	 * Une touche du pavé écrit à la fin de la valeur du champ, ou à la place de la valeur que le focus a sélectionnée : un
	 * chiffre, la virgule, précédée d'un zéro quand aucun chiffre ne la précède, ou l'effacement ; le signe inverse la
	 * valeur ; OK valide ; la touche de la quatrième colonne passe au package (`pressSide()`). Le pavé tient lui-même le texte tapé et écrit la valeur du champ,
	 * sans passer par l'édition du navigateur, qui ne lit pas le même séparateur d'un navigateur à l'autre.
	 */
	static press(button) {

		const key = button.dataset.key;
		const keypad = this.getCurrent();

		if(key === 'ok') {
			if(this.refuseText() === false) {
				this.validate();
			}
			return;
		}

		if(['back', 'sign', 'comma'].includes(key) === false && /^[0-9]$/.test(key) === false) {
			this.forgetText();
			this.pressSide(key, keypad);
			return;
		}

		// Sans champ actif, comme après le verrou posé sur celui qui l'était, la touche n'écrit nulle part
		const field = this.keyField;

		if(field === null || keypad === null || keypad.contains(field) === false || field.classList.contains('disabled')) {
			return;
		}

		// La virgule d'un entier et le signe d'une valeur positive, que les touches n'ont pas (`KeypadUi::getKeys()`), ne
		// s'écrivent pas non plus au clavier. Un pavé dont les touches vivent hors de lui les a toutes.
		const keys = keypad.qs('.util-keypad-keys');

		if(keys !== null && keys.qs('[data-key="'+ key +'"]') === null) {
			return;
		}

		if(key === 'sign' && this.acceptSign(field) === false) {
			return;
		}

		// Le champ hors du focus le prend, sa valeur sélectionnée
		if(document.activeElement !== field) {
			field.focus();
		}

		const typed = this.keyText ?? field.value;
		const replaced = this.keySelected ? '' : typed;

		switch(key) {

			case 'back' :
				this.writeText(field, replaced.slice(0, -1));
				break;

			// Le signe garde la valeur, sélectionnée ou non
			case 'sign' :
				this.writeText(field, typed.startsWith('-') ? typed.slice(1) : '-'+ typed);
				break;

			// Un second séparateur n'écrit rien
			case 'comma' :
				if(replaced.includes('.') === false) {
					this.writeText(field, replaced + (/[0-9]$/.test(replaced) ? '.' : '0.'));
				}
				break;

			// Un chiffre de plus que les décimales que le champ accepte n'écrit rien
			default :
				if(this.isFull(field, replaced) === false) {
					this.writeText(field, replaced + key);
				}
				break;

		}

	}

	// La touche de la quatrième colonne (`KeypadUi::getKeys()`), et toute touche que le socle ne connait pas : au package
	static pressSide(key, keypad) {
	}

	// Le signe, que le package refuse à un champ strictement positif
	static acceptSign(field) {
		return true;
	}

	// Un champ que le focus quitte, que le package remet en forme
	static leaveField(field) {
	}

	// Le pas du champ donne ses décimales : deux pour un montant (0.01), quatre pour une quantité ou un prix (0.0001)
	static isFull(field, text) {

		const step = field.step.split('.');
		const decimals = text.split('.');

		return (step.length === 2 && decimals.length === 2 && decimals[1].length >= step[1].length);

	}

	/**
	 * Le texte tapé devient la valeur du champ, suivie de l'`input` que lit la saisie. Un champ numérique ne garde pas un
	 * nombre qui finit par son séparateur (« 98, ») ni un moins seul : il reçoit alors le nombre déjà écrit (« 98 », ou
	 * rien), et sa case montre le texte tapé à sa place (`data-typed`, keypad.css) jusqu'à la touche suivante.
	 */
	static writeText(field, text) {

		const number = text.replace(/\.$/, '');
		const value = (number === '-') ? '' : number;

		this.keyText = text;

		this.writing = true;
		field.value = value;
		field.dispatchEvent(new Event('input', {bubbles: true}));
		this.writing = false;

		this.keyValue = value;
		this.keySelected = false;

		const box = field.closest('.util-keypad-field');

		if(value === text) {
			this.showText(null);
		} else {
			// Le séparateur de la langue du navigateur, la virgule pour toute langue qui n'écrit pas le point
			const separator = (new Intl.NumberFormat(navigator.language).format(0.5).charAt(1) === '.') ? '.' : ',';
			this.showText(box, text.replace('.', separator));
		}

	}

	// La case qui montre le texte tapé, une seule à la fois
	static showText(box, text = null) {

		if(this.keyTextBox !== null) {
			delete this.keyTextBox.dataset.typed;
		}

		this.keyTextBox = box;

		if(box !== null) {
			box.dataset.typed = text;
		}

	}

	// Une saisie venue d'ailleurs, un autre champ ou OK : le champ ne montre plus que sa valeur
	static forgetText() {

		this.keyText = null;
		this.showText(null);

	}

	/**
	 * Une saisie venue du clavier : le pavé oublie son texte, sauf après le Retour arrière qui retire la seule décimale
	 * d'un nombre. Le navigateur garde alors le séparateur à l'écran (« 98, ») sans le rendre dans la valeur, et la
	 * touche suivante du pavé doit s'écrire derrière lui.
	 */
	static readTyped(e) {

		const field = e.target;
		const before = this.keyValue;

		this.forgetText();

		if(field !== this.keyField) {
			return;
		}

		// Le chiffre tapé au clavier au-delà des décimales du champ s'en va, comme la touche du pavé ne l'écrit pas
		if(e.inputType === 'insertText' && this.isFull(field, field.value.slice(0, -1))) {
			field.value = field.value.slice(0, -1);
		}

		this.keyValue = field.value;

		if(e.inputType === 'deleteContentBackward' && /^-?[0-9]+\.[0-9]$/.test(before ?? '') && field.value === before.slice(0, -2)) {
			this.keyText = field.value +'.';
		}

	}

	// Un moins seul n'écrit aucun nombre : OK le refuse, qui le prendrait pour une case vide
	static refuseText() {

		if(this.keyText !== '-' || this.keyTextBox === null) {
			this.forgetText();
			return false;
		}

		MainJuiciness.refuse(this.keyTextBox);

		return true;

	}

	/**
	 * Toucher le libellé, l'unité ou le vide d'une case du pavé met le focus dans son champ, comme le cadre de l'omnibox :
	 * la case a l'apparence d'un champ. Un lien ou un champ touché garde son geste. La case d'un champ verrouillé, que le
	 * calcul écrit, refuse le geste : le champ, sans pointeur (`.form-control.disabled`), laisse le toucher à la case.
	 */
	static focusField(target) {

		const box = target.closest('.util-keypad-field');

		if(box === null || target.closest('a, input, button') !== null) {
			return;
		}

		const field = box.qs('input.util-keypad-input');

		if(field?.classList.contains('disabled')) {
			MainJuiciness.refuse(box);
			return;
		}

		field?.focus();

	}

	/**
	 * Le champ touché montre sa valeur sélectionnée tant que rien n'y est tapé : le relâché du clic déplacerait le curseur
	 * sur une sélection posée au focus. Cette valeur reste celle que la première touche remplace. Le clic suivant place
	 * le curseur, et la touche écrit alors à la suite.
	 */
	static selectField(target) {

		if(target.matches('.util-keypad-fields input.util-keypad-input') === false || target !== this.keyField) {
			return;
		}

		if(this.keySelected && this.keyClick) {
			target.select();
		} else {
			this.keySelected = false;
		}

		this.keyClick = false;

	}

	/**
	 * Le champ verrouillé, qui porte la classe `disabled`, se passe au clavier. Celui qui reçoit le verrou sans qu'un
	 * champ libre prenne le focus le perd sans le donner à un autre : les touches n'écrivent nulle part jusqu'à ce que la
	 * personne touche un champ.
	 */
	static refreshLock(keypad = this.getCurrent()) {

		if(keypad === null) {
			return;
		}

		keypad.qsa('input.util-keypad-input', field => {
			if(field.classList.contains('disabled')) {
				field.tabIndex = -1;
			} else {
				field.removeAttribute('tabindex');
			}
		});

		// Le panneau de la feuille, qui reçoit le focus sans anneau, garde les frappes suivantes, Échap comprise
		if(this.keyField !== null && keypad.contains(this.keyField) && this.keyField.classList.contains('disabled')) {
			this.keyField.closest('.util-sheet-panel')?.focus({preventScroll: true});
			this.keyField = null;
		}

	}

	// Le premier champ en vue où le pavé peut écrire, hors du verrou
	static getFreeField(keypad) {
		return keypad?.qs('.util-keypad-field:not(.hide) input.util-keypad-input:not(.disabled)') ?? null;
	}

	/**
	 * Le clavier tape dans un champ du pavé comme dans un champ numérique : un chiffre ou le Retour arrière remplacent la
	 * sélection et sans elle s'écrivent au curseur, par le navigateur. La virgule et le point, et le signe moins, y
	 * jouent leur touche du pavé, et un autre caractère n'écrit rien. Tant que la case montre un texte que le champ ne
	 * porte pas (« 98, »), le chiffre et le Retour arrière jouent aussi leur touche du pavé, qui seul connait ce texte.
	 * Les flèches, la tabulation et les raccourcis restent au navigateur.
	 */
	static type(e) {

		if(
			e.ctrlKey || e.metaKey || e.altKey || e.isComposing ||
			e.target.matches('.util-keypad-fields input.util-keypad-input') === false ||
			this.isOpen() === false
		) {
			return;
		}

		let key = {'-': 'sign', ',': 'comma', '.': 'comma'}[e.key] ?? null;

		// Un champ en lecture seule ne prend aucune frappe du navigateur : le pavé écrit aussi ses chiffres
		if(key === null && (this.keyTextBox !== null || e.target.readOnly)) {
			if(e.key === 'Backspace') {
				key = 'back';
			} else if(/^[0-9]$/.test(e.key)) {
				key = e.key;
			}
		}

		if(key !== null) {
			e.preventDefault();
			this.press({dataset: {key}});
		} else if(e.key.length === 1 && /[0-9]/.test(e.key) === false) {
			e.preventDefault();
		}

	}

	// Une valeur qu'un autre geste que les touches pose dans un champ, suivie de l'`input` que lit la saisie
	static write(field, value) {

		field.value = value;
		field.dispatchEvent(new Event('input', {bubbles: true}));

	}

}
