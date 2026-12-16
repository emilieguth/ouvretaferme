/*
 * Le pavé du stock de l'Approvisionnement (`SeedlingKeypadUi`), une feuille pour la page. La cellule En stock touchée y
 * pose sa variété, son espèce, sa valeur et ses unités, puis OK poste le formulaire vers le champ rapide de la variété,
 * dont la réponse recharge la page. Vider poste un stock vide. La croix, le voile et Échap la referment sans rien poster.
 */
document.addEventListener('keydown', e => {

	if(e.key === 'Escape' && SeriesSeedlingKeypad.isOpen()) {
		SeriesSeedlingKeypad.close();
	}

});

class SeriesSeedlingKeypad extends MainKeypad {

	static sheet = null;
	static units = [];

	static init(sheet) {

		this.listen(sheet);
		this.listenSheet(sheet);

		// Au doigt, le pavé remplace le clavier du système
		if(document.body.dataset.touch === 'yes') {
			sheet.qsa('.util-keypad-fields input:not([type="hidden"])', node => {
				node.inputMode = 'none';
				node.readOnly = true;
			});
		}

	}

	static getCurrent() {
		return (this.sheet !== null && this.sheet.isConnected && this.sheet.hidden === false) ? this.sheet.qs('.util-keypad') : null;
	}

	static open(opener) {

		const sheet = qs('#series-seedling-keypad');

		if(sheet === null) {
			return;
		}

		this.sheet = sheet;
		this.keyboard = false;

		const form = sheet.qs('form');

		sheet.qs('[data-keypad-name]').textContent = opener.dataset.keypadName;
		sheet.qs('[data-keypad-plant]').textContent = opener.dataset.keypadPlant;
		form.qs('[data-keypad-id]').value = opener.dataset.keypadId;

		this.units = JSON.parse(opener.dataset.keypadUnits);
		this.setUnit(0);
		sheet.qs('[data-keypad-unit]').classList.toggle('hide', this.units.length < 2);
		sheet.qs('[data-keypad-unit-text]').classList.toggle('hide', this.units.length >= 2);

		form.qsa('.form-error-message', node => node.remove());

		const field = form.qs('[data-keypad-number]');
		field.value = opener.dataset.keypadValue;
		this.forgetText();

		sheet.hidden = false;
		document.body.classList.add('util-sheet-open');

		field.focus({preventScroll: true});

	}

	static close() {

		if(this.sheet === null || this.sheet.hidden) {
			return;
		}

		this.forgetText();
		this.sheet.hidden = true;
		this.keyField = null;
		document.body.classList.remove('util-sheet-open');

	}

	static setUnit(position) {

		const [unit, label] = this.units[position];

		this.sheet.qs('[data-keypad-unit-value]').value = unit;
		this.sheet.qs('[data-keypad-unit]').textContent = label;
		this.sheet.qs('[data-keypad-unit-text]').textContent = label;
		this.sheet.qs('[data-keypad-unit]').dataset.position = position;

	}

	// Le bouton de l'unité : l'unité suivante, la première après la dernière
	static nextUnit() {

		if(this.units.length < 2) {
			return;
		}

		const position = parseInt(this.sheet.qs('[data-keypad-unit]').dataset.position, 10);

		this.setUnit((position + 1) % this.units.length);

	}

	// Vider retire le stock : le champ vide se poste, et la variété n'en porte plus
	static pressSide(key) {

		if(key !== 'empty') {
			return;
		}

		const form = this.sheet?.qs('form');

		if(form === null || form === undefined) {
			return;
		}

		form.qs('[data-keypad-number]').value = '';
		this.forgetText();
		form.requestSubmit();

	}

	// Un stock n'est jamais négatif
	static acceptSign() {
		return false;
	}

	static validate() {

		const form = this.sheet?.qs('form');

		if(form === null || form === undefined) {
			return;
		}

		// Un champ vide ne retire rien : c'est le geste de Vider
		if(form.qs('[data-keypad-number]').value === '') {
			return;
		}

		form.requestSubmit();

	}

}

// La réponse réussie de OK ou de Vider recharge la page, qui remplace la feuille sans la refermer : la page garderait
// util-sheet-open et ne défilerait plus, sur toutes les pages, jusqu'au rechargement complet. Un refus la laisse
// ouverte, le message sous le champ
document.addEventListener('ajaxAfterFetch', e => {

	const sheet = SeriesSeedlingKeypad.sheet;

	if(sheet !== null && e.detail.failed === false && sheet.contains(e.detail.trigger ?? null)) {
		SeriesSeedlingKeypad.close();
	}

});

document.addEventListener('navigation.wakeup', () => SeriesSeedlingKeypad.close());
