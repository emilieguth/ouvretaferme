/**
 * Un prix pro saisi toutes taxes comprises : le texte sous le champ dit le prix hors taxes qui sera
 * enregistré, tenu à chaque frappe et à chaque changement de taux. Le calcul est celui du serveur,
 * `excluding_from_including()` à 4 décimales, et l'affichage celui de `TextUi::money()`, de 2 à 4 décimales.
 */
document.delegateEventListener('input', '[data-price-input-rate]', function() {
	ProductPriceInput.weigh(this);
});

// Le taux d'un produit se choisit dans une liste, qui porte la correspondance entre ses valeurs et les taux
document.delegateEventListener('change', 'select[data-price-input-rates]', function() {
	ProductPriceInput.changeRate(this.form, JSON.parse(this.dataset.priceInputRates)[this.value]);
});

// Le taux d'une ligne de vente se saisit ou se choisit directement
['input', 'change'].forEach(type => document.delegateEventListener(type, '[data-price-input-vat-rate]', function() {

	const rate = parseFloat(this.value.replace(',', '.'));

	if(isNaN(rate) === false) {
		ProductPriceInput.changeRate(this.form, rate);
	}

}));

class ProductPriceInput {

	static weigh(input) {

		const group = input.closest('.input-group');
		const info = (group === null) ? null : group.nextElementSibling;

		if(info === null || info.matches('[data-price-input-info]') === false) {
			return;
		}

		const price = parseFloat(input.value.replace(',', '.'));

		if(isNaN(price)) {
			info.hide();
			return;
		}

		info.qs('[data-price-input-value]').innerHTML = this.format(this.getExcluding(input, price));
		info.removeHide();

	}

	/**
	 * Le prix hors taxes enregistré pour le prix tapé dans `input`, ou ce prix lui-même quand le champ se saisit hors taxes.
	 */
	static getExcluding(input, price) {

		if(input.dataset.priceInputRate === undefined) {
			return price;
		}

		const rate = parseFloat(input.dataset.priceInputRate);

		return Math.round(price / (1 + rate / 100) * 10000) / 10000;

	}

	/**
	 * Un prix hors taxes enregistré, dans la base où `input` se saisit. Même règle que
	 * `including_from_excluding_price()` : le prix qui revient à moins de 0,0001 d'un centime s'y accroche.
	 */
	static getDisplayed(input, price) {

		if(input.dataset.priceInputRate === undefined || price === null || isNaN(price)) {
			return price;
		}

		const priceIncludingVat = price * (1 + parseFloat(input.dataset.priceInputRate) / 100);
		const priceRounded = Math.round(priceIncludingVat * 100) / 100;

		if(Math.abs(priceIncludingVat - priceRounded) <= 0.0001) {
			return priceRounded;
		} else {
			return Math.round(priceIncludingVat * 10000) / 10000;
		}

	}

	/**
	 * Le patron d'une ligne de palier n'est pas dans le document : il prend le taux aussi, pour qu'une ligne
	 * ajoutée après le changement convertisse comme les autres. Chaque champ annonce son nouveau taux par
	 * `priceInputRate`, que l'écran écoute quand un autre champ se calcule sur son hors taxes.
	 */
	static changeRate(form, rate) {

		if(form === null || rate === undefined) {
			return;
		}

		form.qsa('[data-price-input-rate]', input => {
			input.dataset.priceInputRate = rate;
			this.weigh(input);
			input.dispatchEvent(new CustomEvent('priceInputRate', {bubbles: true}));
		});

		form.qsa('template', template => template.content.querySelectorAll('[data-price-input-rate]').forEach(input => input.dataset.priceInputRate = rate));

	}

	static format(value) {

		const decimals = (value.toString().split('.')[1] ?? '').length;

		return money(value, Math.max(2, Math.min(4, decimals)));

	}

}
