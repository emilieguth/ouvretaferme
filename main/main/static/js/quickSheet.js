/**
 * La feuille de modification rapide (`main\QuickSheetUi`) : elle s'ouvre à son rendu, une seule à la fois, et se retire
 * quand on la ferme, par la croix, le voile, Échap ou la réponse réussie de son formulaire. Un nombre s'y saisit au pavé
 * (`MainKeypad`), dont OK et Entrée envoient le formulaire ; une autre sorte garde son champ, et OK est son bouton
 * d'envoi.
 *
 * La question de `quickConfirm` se pose à l'envoi, d'où qu'il vienne : la touche OK du pavé, Entrée dans le champ ou le
 * bouton d'envoi. L'écoute de `window` en capture la pose avant `form.js`, qui écoute le document et envoie.
 */
class MainQuickSheet extends MainKeypad {

	static sheet = null;

	// La classe de la feuille ouverte, qui reçoit son envoi : `MainQuickSheet`, ou une classe qui la prolonge
	static current = null;

	// L'écoute de la zone visible, posée à l'ouverture de la feuille et retirée à sa fermeture (`followViewport()`)
	static viewport = null;

	static open(sheet) {

		MainQuickSheet.current?.close();
		MainQuickSheet.current = this;

		this.sheet = sheet;
		this.keyboard = false;

		const keypad = sheet.qs('.util-keypad-keys') !== null;

		if(keypad) {

			this.listen(sheet);
			this.listenSheet(sheet);

			// Au doigt, le pavé remplace le clavier du système
			if(document.body.dataset.touch === 'yes') {
				sheet.qsa('.util-keypad-fields input.util-keypad-input', node => {
					node.inputMode = 'none';
					node.readOnly = true;
				});
			}

		}

		// La feuille passe au-dessus d'un panneau ouvert, qui prend son rang dans la pile de Lime
		sheet.style.zIndex = Lime.getZIndex();
		sheet.hidden = false;
		document.body.classList.add('util-sheet-open');

		// Après util-sheet-open, qui retire la barre de défilement de la page : la zone visible se mesure sans elle, et
		// rien ne le dirait ensuite, la barre qui disparaît n'émettant aucun `resize`
		this.followViewport(sheet);

		this.focus(sheet, keypad);

	}

	/**
	 * Le clavier du téléphone réduit la zone visible sans changer la fenêtre, où la feuille est fixée, et OK passait
	 * dessous. La feuille se cale sur `visualViewport` (component.css) et la suit quand le clavier se lève ou se baisse,
	 * et quand la zone visible défile. Elle se relit aussi au redimensionnement de la fenêtre, parce que celui de
	 * `visualViewport` arrive parfois avant que sa hauteur ait bougé (`UtilOmnibox.followViewport()`). Sans clavier, la
	 * zone visible est la fenêtre, et rien ne bouge.
	 */
	static followViewport(sheet) {

		const viewport = window.visualViewport;

		this.viewport = () => {
			sheet.style.setProperty('--util-sheet-viewport-top', viewport.offsetTop +'px');
			sheet.style.setProperty('--util-sheet-viewport-height', viewport.height +'px');
		};

		this.viewport();

		viewport.addEventListener('resize', this.viewport);
		viewport.addEventListener('scroll', this.viewport);
		window.addEventListener('resize', this.viewport);

	}

	/**
	 * Le champ prend le focus : la case d'un nombre, dont le pavé sélectionne la valeur, un texte sélectionné que la
	 * frappe remplace, une zone de texte au bout de ce qu'elle porte, le choix coché d'une liste.
	 */
	static focus(sheet, keypad) {

		if(keypad) {
			sheet.qs('.util-keypad-fields input.util-keypad-input')?.focus({preventScroll: true});
			return;
		}

		const field = sheet.qs('.util-keypad-fields :is(input:checked, input:not([type="hidden"], [type="radio"], [type="checkbox"]), select, textarea)');

		if(field === null) {
			return;
		}

		// Le `onrender` de la feuille passe avant celui du champ, dont `AutocompleteField.start()` ouvre la liste quand le
		// champ a déjà le curseur : le curseur se pose une fois le rendu fini, et la liste attend la première frappe
		if(field.matches('[data-autocomplete-url]')) {
			setTimeout(() => AutocompleteField.focus(field), 0);
			return;
		}

		field.focus({preventScroll: true});

		if(field.matches('textarea')) {
			field.setSelectionRange(field.value.length, field.value.length);
		} else if(field.matches('input[type="text"], input:not([type])')) {
			field.select();
		}

	}

	static close() {

		if(this.sheet === null) {
			return;
		}

		this.forgetText();
		this.sheet.remove();
		this.sheet = null;
		this.keyField = null;

		window.visualViewport.removeEventListener('resize', this.viewport);
		window.visualViewport.removeEventListener('scroll', this.viewport);
		window.removeEventListener('resize', this.viewport);
		this.viewport = null;

		if(MainQuickSheet.current === this) {
			MainQuickSheet.current = null;
		}

		document.body.classList.remove('util-sheet-open');

	}

	static isOpen() {
		return this.sheet !== null && this.sheet.isConnected;
	}

	static getCurrent() {
		return this.isOpen() ? this.sheet.qs('.util-keypad') : null;
	}

	// OK du pavé, et Entrée dans sa case
	static validate() {
		this.getCurrent()?.requestSubmit();
	}

	/**
	 * L'envoi du formulaire de la feuille : la question de `quickConfirm`, refusée, le retient avant `form.js`.
	 */
	static submit(e) {

		const message = e.target.dataset.quickSheetConfirm;

		if(message !== undefined && confirm(message) === false) {
			e.preventDefault();
			e.stopImmediatePropagation();
		}

	}

}

window.addEventListener('submit', e => {

	const handler = MainQuickSheet.current;

	if(handler !== null && handler.sheet?.contains(e.target)) {
		handler.submit(e);
	}

}, true);

// La réponse réussie du formulaire ferme la feuille ; un refus la laisse ouverte, le message sous le libellé du champ. Une
// recherche partie d'une case, celle d'une autocomplétion, a la case pour origine et laisse la feuille ouverte
document.addEventListener('ajaxAfterFetch', e => {

	const handler = MainQuickSheet.current;
	const form = handler?.getCurrent() ?? null;
	const trigger = e.detail.trigger;

	if(form !== null && e.detail.failed === false && (trigger === form || (trigger?.form === form && trigger.type === 'submit'))) {
		handler.close();
	}

});

// Échap referme la feuille, avant le panneau qu'elle couvre
Lime.Escape.register(() => {

	if(MainQuickSheet.current?.isOpen() !== true) {
		return false;
	}

	MainQuickSheet.current.close();

	return true;

});

document.addEventListener('navigation.wakeup', () => MainQuickSheet.current?.close());
