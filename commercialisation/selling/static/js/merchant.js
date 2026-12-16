document.addEventListener('keydown', (e) => Merchant.pressKey(e));
document.addEventListener('input', (e) => Merchant.changeInput(e));
document.delegateEventListener('focusin', '.merchant-item input:not(.hide):not(:focus)', (e) => Merchant.changeFocus(e));

class Merchant {

	static current = null;

	static selectedField = null;
	static selectedProperty = null;
	static selectedValue = 0;
	static selectedComma = false;

	static show(item) {

		// On cache tout le monde
		qsa('.merchant:not(.hide)', entry => entry.classList.add('hide'));

		this.current = qs('#merchant-'+ item.dataset.item);

		const keyboard = this.current.qs('.merchant-keyboard');

		if(keyboard.innerHTML === ''){
			keyboard.innerHTML = this.createKeyboard();
		}

		this.current.classList.remove('hide');

		this.recalculate();

		const inputUnitPrice = this.current.qs('input[name^="unitPrice"]');
		const inputNumber = this.current.qs('input[name^="number"]');
		const inputPrice = this.current.qs('input[name^="price"]');

		let unitPrice = this.getRealValue(inputUnitPrice);
		let number = this.getRealValue(inputNumber);
		let price = this.getRealValue(inputPrice);

		const fields = (number !== null ? 1 : 0)
			+ (price !== null ? 1 : 0)
			+ (unitPrice !== null ? 1 : 0);

		if(fields <= 1) {
			this.unlockProperty(inputUnitPrice);
			this.unlockProperty(inputNumber);
			this.unlockProperty(inputPrice);
		}


		if(item.dataset.property !== undefined) {
			this.keyboardOpen(this.current.qs('.merchant-field[data-property="'+ item.dataset.property +'"]'));
		} else {

			const locked = this.current.qs('input[name^="locked"]').value;

			if(locked === 'number') {
				this.keyboardOpen(this.current.qs('.merchant-field[data-property="price"]'));
			} else if(locked === 'price') {
				this.keyboardOpen(this.current.qs('.merchant-field[data-property="number"]'));
			} else {

				if(this.isNumberDefault()) {
					this.keyboardOpen(this.current.qs('.merchant-field[data-property="number"]'));
				} else {
					this.keyboardOpen(this.current.qs('.merchant-field[data-property="price"]'));
				}

			}

		}

	}

	static hide() {

		if(Merchant.current === null) {
			return;
		}

		Merchant.current.classList.add('hide');
		Merchant.current = null;

	}

	/**
	 * Fait suivre au prix unitaire le palier que la quantité saisie donne.
	 *
	 * Trois règles, arbitrées le 2026-09-07 : le palier **propose**, il n'écrase jamais une décision
	 * du producteur ; il joue **dans les deux sens**, sans quoi trois unités se vendraient au prix de
	 * douze ; et la caisse montre déjà le prix d'origine et le prix réduit dans deux champs
	 * distincts, donc le changement est visible par construction.
	 *
	 * Le producteur l'emporte toujours : le champ n'est réécrit que s'il porte encore une valeur de
	 * la table — le prix de base ou l'un des paliers — ou s'il est vide. Un prix tapé à la main, ou
	 * une case verrouillée, ne bouge pas.
	 */
	/**
	 * Le producteur a retiré la réduction à la main : les paliers ne la reposent plus sur cette ligne.
	 *
	 * Sans ce marqueur, la corbeille serait un bouton inerte — `recalculate()` rejouerait le palier
	 * dans la foulée. Le producteur l'emporte, y compris contre le barème de son propre catalogue.
	 */
	static declinePriceSteps() {
		this.current.dataset.priceStepsDeclined = 1;
	}

	/**
	 * Le rappel du barème suit la quantité : la marque du palier retenu se remplit, les autres
	 * reviennent au contour.
	 *
	 * Le serveur pose l'état au rendu, mais le vendeur ne regarde ces marques qu'en saisissant :
	 * sans ce rappel, la distinction serait juste à l'ouverture du panneau et fausse ensuite.
	 * `null` marque tout au contour, pour les sorties où aucun palier ne s'applique.
	 */
	static markPriceSteps(price) {

		this.current.qsa('.merchant-volumes [data-price]', node => {
			node.classList.toggle('badge-off', parseFloat(node.dataset.price) !== price);
		});

	}

	static applyPriceSteps() {

		if(
			this.current.dataset.priceSteps === undefined ||
			this.current.dataset.priceStepsDeclined === '1'
		) {
			this.markPriceSteps(null);
			return;
		}

		const inputUnitPrice = this.current.qs('input[name^="unitPrice"]');
		const inputUnitPriceDiscount = this.current.qs('input[name^="unitPriceDiscount"]');
		const inputNumber = this.current.qs('input[name^="number"]');

		if(this.checkPropertyDisabled(inputUnitPrice)) {
			return;
		}

		const steps = JSON.parse(this.current.dataset.priceSteps);
		const base = parseFloat(this.current.dataset.priceStepsBase);
		const number = this.getRealValue(inputNumber);

		if(number === null || isNaN(base)) {
			return;
		}

		// Le prix appliqué est celui de la remise quand il y en a une, sinon celui du prix unitaire.
		const applied = this.getRealValue(inputUnitPriceDiscount) ?? this.getRealValue(inputUnitPrice);
		const known = [base].concat(steps.map((step) => step.price));

		const reference = this.current.dataset.item;
		const link = this.current.qs('[data-price-discount="link"][data-price-discount-reference="'+ reference +'"]');

		if(applied !== null && known.includes(applied) === false) {
			PriceInitial.markOrigin(link, false, this.current);
			this.markPriceSteps(null);
			return;
		}

		let price = base;

		steps.forEach((step) => {
			if(number >= step.from) {
				price = step.price;
			}
		});

		const visible = (link !== null && link.dataset.visible === '1');

		inputUnitPrice.value = this.formatInputPrice(base);

		// Le prix réduit vit dans le champ « Prix remisé », qui est masqué tant qu'aucune réduction
		// ne s'applique : le révéler et le refermer est ce qui rend le palier visible à la caisse.
		if(price === base) {

			if(visible) {
				PriceInitial.hide(reference, this.current);
			}

		} else {

			if(visible === false) {
				PriceInitial.show(reference, this.current);
			}

			inputUnitPriceDiscount.value = this.formatInputPrice(price);

		}

		PriceInitial.markOrigin(link, price !== base, this.current);
		this.markPriceSteps((price === base) ? null : price);

		this.setEntryValue(reference, 'unit-price', inputUnitPrice.value);
		this.setEntryValue(reference, 'unit-price-discount', inputUnitPriceDiscount.value);

	}

	static recalculate() {

		this.applyPriceSteps();

		const inputUnitPrice = this.current.qs('input[name^="unitPrice"]');
		const inputUnitPriceDiscount = this.current.qs('input[name^="unitPriceDiscount"]');
		const inputNumber = this.current.qs('input[name^="number"]');
		const inputPrice = this.current.qs('input[name^="price"]');
		const inputLocked = this.current.qs('input[name^="locked"]');
		const inputPackaging = this.current.qs('input[name^="packaging"]');

		// Un prix unitaire saisi toutes taxes comprises tient le montant, que le serveur calcule sur son hors taxes
		if(this.isIncluding()) {
			inputLocked.value = 'price';
		}

		let unitPrice = this.getRealValue(inputUnitPriceDiscount) || this.getRealValue(inputUnitPrice);
		let number = this.getRealValue(inputNumber);
		let price = this.getRealValue(inputPrice);
		let packaging = (inputPackaging && inputPackaging.value !== '') ? this.getRealValue(inputPackaging) : 1;

		const unitPriceExcluding = (unitPrice === null) ? null : ProductPriceInput.getExcluding(inputUnitPrice, unitPrice);

		// Prix unitaire + Quantité non verrouillée
		const checkPrice = () => {

			if(
				unitPrice !== null &&
				number !== null &&
				this.checkPropertyDisabled(inputUnitPrice) === false &&
				this.checkPropertyDisabled(inputNumber) === false
			) {

				price = Math.round(unitPriceExcluding * number * packaging * 100) / 100;
				inputPrice.value = price.toFixed(2);
				this.setEntryValue(this.current.dataset.item, 'price', price);

				this.unlockProperty(inputUnitPrice);
				this.unlockProperty(inputNumber);
				this.lockProperty(inputPrice);

			} else if(this.checkPropertyDisabled(inputPrice)) { // Le montant total est désactivé mais la saisie a changé

				inputPrice.value = '';
				price = null;

				this.setEntryValue(this.current.dataset.item, 'price', null);

				this.unlockProperty(inputUnitPrice);
				this.unlockProperty(inputNumber);
				this.unlockProperty(inputPrice);

			} else if(price !== null) {

				this.unlockProperty(inputPrice);

			}

		};

		// Prix unitaire + Montant total non verrouillé
		const checkNumber = () => {

			if(
				unitPrice !== null &&
				price !== null &&
				this.checkPropertyDisabled(inputUnitPrice) === false &&
				this.checkPropertyDisabled(inputPrice) === false
			) {

				number = Math.round(price / unitPriceExcluding / packaging * 100) / 100;
				inputNumber.value = number;
				this.setEntryValue(this.current.dataset.item, 'number', number);

				this.unlockProperty(inputUnitPrice);
				this.lockProperty(inputNumber);
				this.unlockProperty(inputPrice);

			} else if(this.checkPropertyDisabled(inputNumber)) { // Le montant total est désactivé mais la saisie a changé

				number = null;
				inputNumber.value = '';
				this.setEntryValue(this.current.dataset.item, 'number', null);

				this.unlockProperty(inputUnitPrice);
				this.unlockProperty(inputNumber);
				this.unlockProperty(inputPrice);

			} else if(
				unitPrice === null &&
				price === null &&
				number === null
			) {
				this.unlockProperty(inputUnitPrice);
				this.unlockProperty(inputNumber);
				this.unlockProperty(inputPrice);
			} else if(number !== null) {

				this.unlockProperty(inputNumber);

			}

		};

		// Quantité + Montant total non verrouillé
		const checkUnitPrice = () => {

			if(
				number !== null &&
				price !== null &&
				this.checkPropertyDisabled(inputNumber) === false &&
				this.checkPropertyDisabled(inputPrice) === false
			) {

				unitPrice = Math.round(price / number / packaging * 10000) / 10000;
				inputUnitPrice.value = this.formatInputPrice(unitPrice);
				this.setEntryValue(this.current.dataset.item, 'unit-price', unitPrice);

				this.lockProperty(inputUnitPrice);
				this.unlockProperty(inputNumber);
				this.unlockProperty(inputPrice);

			} else if(this.checkPropertyDisabled(inputUnitPrice)) { // Le montant total est désactivé mais la saisie a changé

				inputUnitPrice.value = '';
				unitPrice = null;

				this.setEntryValue(this.current.dataset.item, 'unit-price', null);

				this.unlockProperty(inputUnitPrice);
				this.unlockProperty(inputNumber);
				this.unlockProperty(inputPrice);

			} else if(unitPrice !== null) {

				this.unlockProperty(inputUnitPrice);

			}

		};

		switch(inputLocked.value) {

			case 'unit-price' :
				checkUnitPrice();
				checkPrice();
				checkNumber();
				break;

			case 'price' :
				checkPrice();
				checkUnitPrice();
				checkNumber();
				break;

			default :
			case 'number' :
				checkNumber();
				checkPrice();
				checkUnitPrice();
				break;

		}

		this.weighIncluding();

	}

	static isIncluding(item = this.current) {
		return item.qs('input[name^="unitPriceInput"]') !== null;
	}

	/**
	 * Le hors taxes sous chaque prix unitaire saisi toutes taxes comprises, tenu comme `ProductPriceInput.weigh()`
	 * le tient sous un champ de formulaire : le pavé écrit ses champs sans événement `input`.
	 */
	static weighIncluding() {

		this.current.qsa('.merchant-including', node => {

			const input = this.current.qs('.merchant-field[data-property="'+ node.dataset.property +'"] input');
			const info = node.qs('[data-price-input-info]');
			const price = this.getRealValue(input);

			// Le bloc vide garderait sa rangée de grille sous un prix remisé ouvert et vide
			if(price === null) {
				node.hide();
			} else {
				info.qs('[data-price-input-value]').innerHTML = ProductPriceInput.format(ProductPriceInput.getExcluding(input, price));
				node.removeHide();
			}

		});

	}

	static createKeyboard(property) {
		
		let h = '<div class="merchant-digits">';
			for(let digit = 1; digit <= 9; digit++) {
				h += '<a onclick="Merchant.pressDigit('+ digit +')" data-digit="'+ digit +'" class="merchant-digit">'+ digit +'</a>';
			}
			h += '<a onclick="Merchant.pressDigit(0)" data-digit="0" class="merchant-digit">0</a>';
			h += '<a onclick="Merchant.pressDigit(0); Merchant.pressDigit(0);" class="merchant-digit merchant-digit-00">00</a>';
			h += '<a onclick="Merchant.pressComma();" class="merchant-digit merchant-digit-comma">,</a>';
			h += '<a onclick="Merchant.pressBack();" class="merchant-digit">'+ Lime.Asset.icon('backspace') +'</a>';
		h += '</div>';

		return h;
		
	}

	static keyboardDelete(property) {

		const field = this.current.qs('.merchant-field[data-property="'+ property +'"]');
		const actions = this.current.qs('.merchant-option[data-property="'+ property +'"]');
		const erase = actions.qs('.merchant-erase');

		// Pas la gomme
		if(erase.classList.contains('hide')) {
			return;
		}

		// On efface la valeur en cours
		field.qs('input').value = '';

		this.selectedValue = null;
		this.selectedComma = false;

		field.qs('.merchant-value').innerHTML = this.getKeyboardEmpty(property);

		erase.classList.add('hide');

		this.current.qs('input[name^="locked"]').value = '';

		this.recalculate();

	}

	static packagingToggle(property) {

		const field = this.current.qs('.merchant-field[data-property="packaging"]');

		this.current.qsa('.merchant-packaging', (node) => {

			if(node.classList.contains('hide')) {
				node.classList.remove('hide');
			} else {
				node.classList.add('hide');
			}

		});

		field.qs('input').value = '';
		field.qs('.merchant-value').innerHTML = '';

		if(field.classList.contains('hide') === false) {
			this.keyboardOpen(field);
		}

	}

	static keyboardToggle(target) {

		if(this.isTouch() === false) {
			return;
		}

		const input = target.qs('input');

		// Déjà sélectionné
		if(this.selectedField === input) {
			this.keyboardClose();
		} else {
			this.keyboardOpen(target);
		}

	}

	static switchKeyboard(target) {

		const wrapper = target.firstParent('.merchant');

		wrapper.classList.remove('merchant-switch-touch');
		wrapper.classList.add('merchant-switch-keyboard');

		// Le champ ouvert au pavé prend le focus : la frappe qui suit s'y écrit sans toucher le champ
		wrapper.qs('.merchant-field.selected', field => this.keyboardOpen(field));

	}

	static changeInput(e) {

		if(this.current === null) {
			return true;
		}

		if(this.isKeyboard() === false) {
			return;
		}

		this.recalculate();

	}

	static changeFocus(e) {

		this.keyboardOpen(e.target.firstParent('.merchant-field'));

	}

	static isKeyboard() {

		return (
			this.current !== null &&
			(isTouch() === false || this.current.classList.contains('merchant-switch-keyboard'))
		);

	}

	static isTouch() {

		return (
			this.current !== null &&
			isTouch() &&
			this.current.classList.contains('merchant-switch-touch')
		);

	}

	static pressKey(e) {

		if(this.current === null) {
			return true;
		}

		if(e.key === 'Escape') {
			this.hide();
		}

		if(this.isTouch() === false) {
			return;
		}

		let nodes;
		let selectedNode;

		switch(e.key) {

			case 'Enter' :
				this.current.qs('form').dispatchEvent(new CustomEvent("submit"));
				break;

			case 'ArrowUp' :
			case 'PageUp' :
				e.preventDefault();

				nodes = this.current.qsa('.merchant-field:not(.disabled)');

				if(this.selectedField === null) {
					selectedNode = nodes[nodes.length - 1];
				} else {
					nodes.forEach((item, key) => {
						if(item.qs('input') === this.selectedField) {
							selectedNode = nodes[(key - 1 + nodes.length) % nodes.length];
						}
					});
				}

				this.keyboardOpen(selectedNode);

				break;

			case 'ArrowDown' :
			case 'PageDown' :
				e.preventDefault();

				nodes = this.current.qsa('.merchant-field:not(.disabled)');

				if(this.selectedField === null) {
					selectedNode = nodes[0];
				} else {
					nodes.forEach((item, key) => {
						if(item.qs('input') === this.selectedField) {
							selectedNode = nodes[(key + 1) % nodes.length];
						}
					});
				}

				this.keyboardOpen(selectedNode);

				break;

			case 'Backspace' :
				this.pressBack();
				break;

			case '1' :
			case '2' :
			case '3' :
			case '4' :
			case '5' :
			case '6' :
			case '7' :
			case '8' :
			case '9' :
			case '0' :
				this.pressDigit(parseInt(e.key));
				break;

			// Le point du pavé numérique rend « , » ou « . » selon la disposition du clavier
			case ',' :
			case '.' :
				this.pressComma();
				break;

			case 'Delete' :
				if(this.selectedProperty !== null) {
					this.keyboardDelete(this.selectedProperty);
				}
				break;

		}

	}

	static keyboardOpen(target) {

		this.selectedProperty = target.dataset.property;
		this.selectedField = this.current.qs('.merchant-field[data-property="'+ this.selectedProperty +'"] input');
		this.selectedValue = 0;
		this.selectedComma = false;

		this.current.qs('.merchant-field.selected', field => field.classList.remove('selected'));
		target.classList.add('selected');
		this.current.qs('.merchant-keyboard').classList.remove('disabled');

		if(this.isTouch() === false) {
			const unitPriceDiscountField = this.current.qs('.merchant-field[data-property="unit-price-discount"] input');
			if(this.selectedProperty === 'unit-price' && this.current.qs('a.merchant-field[data-property="unit-price-discount"]').classList.contains('hide') === false) {
				unitPriceDiscountField.select();
			} else {
				this.selectedField.select();
			}
		}

	}

	static keyboardClose() {

		this.current.qs('.merchant-field.selected', field => field.classList.remove('selected'));
		this.current.qs('.merchant-keyboard').classList.add('disabled');

		this.selectedProperty = null;
		this.selectedField = null;
		this.selectedValue = null;
		this.selectedComma = false;

	}

	static pressDigit(digit) {

		if(this.selectedField === null) {
			return;
		}

		let value, stringValue;

		const node = qs('#merchant-'+ this.current.dataset.item +'-'+ this.selectedProperty);

		if(this.selectedComma) {

			stringValue = node.innerHTML.replace(',', '.');
			if(stringValue.includes('.') === false) {
				stringValue += '.';
			}

			// La virgule ne se pose que sur la quantité, qui se saisit au gramme : trois décimales, la quatrième remplace la troisième
			if(stringValue.indexOf('.') < stringValue.length - 3) {
				stringValue = stringValue.slice(0, -1) + digit;
			} else {
				stringValue += digit;
			}

			value = parseFloat(stringValue);
			this.selectedValue = value;

		} else {

			this.selectedValue *= (digit === '00') ? 100 : 10;
			this.selectedValue += (digit === '00') ? 0 : digit;

			value = this.selectedValue / (this.isPropertyInteger(this.selectedProperty) ? 1 : 100);

		}

		const isNull = (value === 0 && this.selectedProperty !== 'unit-price');
		this.selectedField.value = isNull ? '' : value;

		if(digit !== '00') {

			const digitElement = this.current.qs('[data-digit="'+ digit +'"]');

			digitElement.classList.add('merchant-digit-animation');
			setTimeout(() => digitElement.classList.remove('merchant-digit-animation'), 100);

		}

		this.recalculate();

		if(this.selectedComma) {
			const node = qs('#merchant-'+ this.current.dataset.item +'-'+ this.selectedProperty);
			node.innerHTML = stringValue.replace('.', ',');
		} else {
			this.setEntryValue(this.current.dataset.item, this.selectedProperty, isNull ? null : value);
		}

	}

	static pressComma() {

		if(
			this.selectedField === null ||
			this.selectedProperty !== 'number'
		) {
			return;
		}

		if(Math.round(this.selectedValue) !== this.selectedValue) {
			return;
		}

		this.selectedComma = true;

		let text;

		const node = qs('#merchant-'+ this.current.dataset.item +'-'+ this.selectedProperty);

		if(this.selectedValue === 0) {
			text = '0,';
		} else {
			text = this.selectedValue +',';
		}

		node.innerHTML = text;

	}

	static pressBack() {

		if(this.selectedField === null) {
			return;
		}

		let value, stringValue;

		if(this.selectedComma) {

			const node = qs('#merchant-'+ this.current.dataset.item +'-'+ this.selectedProperty);

			// Cas particulier du retour arrière si une virgule vient d'être posée
			if(node.innerHTML.slice(-1) === ',') {
				node.innerHTML = node.innerHTML.slice(0, -1);
				this.selectedComma = false;
				return;
			}

			stringValue = node.innerHTML.replace(',', '.');
			stringValue = stringValue.slice(0, -1);

			const isComma = (stringValue.slice(-1) === '.');

			if(isComma) {
				stringValue = stringValue.slice(0, -1);
			}

			value = parseFloat(stringValue);
			this.selectedValue = value;

			if(isComma) {
				node.innerHTML = node.innerHTML.slice(0, -1);
				return;
			}

		} else {

			this.selectedValue /= 10;
			this.selectedValue = Math.floor(this.selectedValue);

			value = this.selectedValue / (this.isPropertyInteger(this.selectedProperty) ? 1 : 100);

		}

		const isNull = (value === 0 && this.selectedProperty !== 'unit-price');
		this.selectedField.value = isNull ? '' : value;

		this.recalculate();

		if(this.selectedComma) {
			const node = qs('#merchant-'+ this.current.dataset.item +'-'+ this.selectedProperty);
			node.innerHTML = stringValue.replace('.', ',');
		} else {
			this.setEntryValue(this.current.dataset.item, this.selectedProperty, isNull ? null : value);
		}

	}

	/**
	 * Un champ numérique affiche sa valeur telle qu'elle est écrite : un prix unitaire y garde deux décimales au moins,
	 * et jusqu'aux quatre qu'il porte, comme `MerchantUi` l'écrit au rendu du pavé. La règle de `BasketManage.formatPrice()`,
	 * dans la forme qu'un champ `number` lit : un point décimal et aucun séparateur de milliers.
	 */
	static formatInputPrice(value) {

		return new Intl.NumberFormat('en-US', {
			minimumFractionDigits: 2,
			maximumFractionDigits: 4,
			useGrouping: false
		}).format(value);

	}

	static isNumberDefault() {
		return (this.current.dataset.numberDefault === '1');
	}

	static setEntryValue(item, property, value) {

		let text;

		const node = qs('#merchant-'+ item +'-'+ property);

		// Pas sur mobile
		if(node === null) {
			return;
		}

		if(value === null) {

			text = this.getKeyboardEmpty(property);

		} else {

			if(this.isPropertyInteger(property)) {
				text = (value + '').replace('.', ',');
			} else if(property === 'number' && Math.abs(value * 100 - Math.round(value * 100)) > 0.000001) {
				// Une quantité saisie au gramme garde sa troisième décimale
				text = value.toFixed(3).replace('.', ',');
			} else {
				const textValue = Math.round(value * 100).toString().padStart(3, '0');
				text = textValue.substring(0, textValue.length - 2) +','+ textValue.substring(textValue.length - 2, textValue.length);
			}

		}

		node.innerHTML = text;

	}

	static getKeyboardEmpty(property) {
		return this.isPropertyInteger(property) ? '-' : '-,--';
	}

	static checkPropertyDisabled(input) {
		return input.parentElement.classList.contains('disabled');
	}

	static isPropertyInteger(property) {

		switch(property) {

			case 'number' :
				const packagingInput = this.current.qs('.merchant-field[data-property="packaging"] input');
				return (
					(packagingInput !== null && packagingInput.value !== '') ||
					this.isNumberDefault()
				);

			case 'packaging' :
				return this.isNumberDefault();

			default :
				return false;

		}

	}

	static getRealValue(input) {

		if(
			input.value === '' ||
			(['unit-price', 'unit-price-discount'].indexOf(input.parentElement.dataset.property) === -1 && input.value === '0')
		) {
			return null;
		} else {
			return isNaN(input.value) ? 0 : parseFloat(input.value);
		}

	}

	static unlockProperty(input) {

		const item = input.firstParent('.merchant');
		const property = input.firstParent('.merchant-field').dataset.property;

		// Saisi toutes taxes comprises, le montant reste celui que le serveur calcule sur le hors taxes
		if(property === 'price' && this.isIncluding(item)) {
			return;
		}

		item.qs('.merchant-field[data-property="'+ property +'"].disabled', field => field.classList.remove('disabled'));
		item.qs('.merchant-field[data-property="'+ property +'"] input:disabled', field => field.disabled = false);

		const actions = item.qs('.merchant-option[data-property="'+ property +'"]');

		actions.qs('.merchant-lock', action => action.classList.add('hide'));
		actions.qs('.merchant-erase', action => {
			(input.value === '') ? action.classList.add('hide') : action.classList.remove('hide')
		});

	}

	static lockProperty(input) {

		const entry = input.firstParent('.merchant');
		const field = input.firstParent('.merchant-field');
		const property = field.dataset.property;

		entry.qs('.merchant-field[data-property="'+ property +'"]').classList.add('disabled');
		entry.qs('.merchant-field[data-property="'+ property +'"] input').disabled = true;

		const actions = entry.qs('.merchant-option[data-property="'+ property +'"]');
		actions.qs('.merchant-lock', action => action.classList.remove('hide'));
		actions.qs('.merchant-erase', action => action.classList.add('hide'));

		entry.qs('input[name^="locked"]').value = property;

	}

}
