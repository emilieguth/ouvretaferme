/**
 * Le calcul d'une vente de caisse tel que le serveur le fait, pour qu'une vente tenue dans le navigateur arrive avec
 * les valeurs que le serveur recalcule (chantier caisse, lot L3a). Le serveur reste juge : une vente dont une ligne ou
 * le total diffère est mise de côté (`MarketLib::acceptMarketDeviceItems()` et `acceptMarketDeviceSale()`).
 *
 * Chaque méthode porte le nom de sa jumelle PHP et en reprend les opérations dans le même ordre, parenthèses
 * comprises : deux flottants égaux en décimal ne le sont plus si l'on change l'ordre d'une multiplication. Le fichier
 * ne touche ni au DOM ni à `lime.js`, pour se charger aussi sous node, où le banc et le test le recalculent
 * (`MarketCalculationLib`).
 *
 * Une vente de caisse est toujours au prix TTC (`Sale::getTaxesFromType()` pour une vente sans client) : tout autre
 * régime est refusé plutôt que calculé sans que le serveur puisse le confirmer.
 */
class SellingMarketCalculation {

	// La table de `php_intpow10()` : exacte jusqu'à 1e22, là où `Math.pow()` ne promet rien
	static POWERS = [1e0, 1e1, 1e2, 1e3, 1e4, 1e5, 1e6, 1e7, 1e8, 1e9, 1e10, 1e11, 1e12, 1e13, 1e14, 1e15, 1e16, 1e17, 1e18, 1e19, 1e20, 1e21, 1e22];

	// `SaleLib::ROUND_CENTS`
	static ROUND_CENTS = 100;

	/**
	 * La vente scellée, en entiers comme l'appareil la scelle, calculée entière : la valeur que chaque ligne déduit, la
	 * remise, la TVA par taux et le total, arrondi si `round` le demande. Rend des entiers, centimes pour les montants
	 * et dix-millièmes pour le taux de remise.
	 *
	 * L'ordre des lignes est celui du contenu, et c'est celui du serveur : `ItemLib::createCollection()` les insère dans
	 * cet ordre et `SaleLib::recalculate()` les relit par `id` croissant. Les sommes par taux et l'ordre des taux en
	 * dépendent, donc un contenu ne se trie jamais avant d'être calculé.
	 */
	static calculate(content) {

		if(content.taxes !== 'including') {
			SellingMarketCalculation.refuse('Une vente de caisse se calcule TTC, pas en "'+ content.taxes +'"');
		}

		const sale = {
			taxes: content.taxes,
			discountPercent: content.discountPercent,
			discountValue: content.discountValue / 100
		};

		const items = content.items.map(item => SellingMarketCalculation.preparePricing(content.bounds, {
			parent: item.parent,
			locked: item.locked,
			number: item.number / 10000,
			unitPrice: item.unitPrice / 10000,
			unitPriceInitial: (item.unitPriceInitial === null) ? null : item.unitPriceInitial / 10000,
			price: item.price / 100,
			packaging: (item.packaging === null) ? null : item.packaging / 10000,
			vatRate: item.vatRate,
			discountable: item.discountable
		}));

		SellingMarketCalculation.recalculate(sale, items);

		if(content.round) {
			SellingMarketCalculation.roundSale(sale, items);
		}

		const toCents = value => SellingMarketCalculation.round(value * 100, 0);

		return {
			items: items.map(item => SellingMarketCalculation.getContentItem(item)),
			discountValue: toCents(sale.discountValue),
			// L'écran l'écrit sous la remise, que le serveur ne relit pas : `MarketCalculationLib::compare()` ne compare que l'écrit
			discountBase: toCents(SellingMarketCalculation.getDiscountBase(items)),
			discountPercentCalculated: SellingMarketCalculation.round(sale.discountPercentCalculated * 10000, 0),
			priceInitial: (sale.priceInitial === null) ? null : toCents(sale.priceInitial),
			vatByRate: sale.vatByRate.map(vatByRate => ({
				vatRate: vatByRate.vatRate,
				amountIncludingVat: toCents(vatByRate.amountIncludingVat),
				amountExcludingVat: toCents(vatByRate.amountExcludingVat),
				vat: toCents(vatByRate.vat)
			})),
			vat: toCents(sale.vat),
			priceIncludingVat: toCents(sale.priceIncludingVat),
			priceExcludingVat: toCents(sale.priceExcludingVat)
		};

	}

	/**
	 * Le total de la vente `content` arrondi comme `SaleLib::round()` l'arrondirait, en centimes : l'écran le propose
	 * quand il diffère du total, et il devient le total une fois l'arrondi demandé.
	 */
	static getRound(content) {
		return SellingMarketCalculation.calculate({...content, round: true}).priceIncludingVat;
	}

	/**
	 * Le rendu de monnaie de `MarketUi::getSummary()` pour un total de `total` centimes : les billets de 5, 10, 20 et
	 * 50 € qui le dépassent, puis les multiples de 5, 10 et 20 € qui le suivent, chacun avec ce qu'il reste à rendre.
	 * Le calcul se fait en centimes entiers, là où le serveur calcule en euros : un multiple de 5 € est exact aussi en
	 * flottant, et les deux tombent sur les mêmes valeurs.
	 */
	static getMoney(total) {

		const values = [500, 1000, 2000, 5000].filter(value => total < value);

		values.push(Math.floor(total / 500) * 500 + 500);
		values.push(Math.floor(total / 1000) * 1000 + 1000);
		values.push(Math.floor(total / 2000) * 2000 + 2000);

		return [...new Set(values)]
			.sort((value1, value2) => value1 - value2)
			.map(value => ({given: value, change: value - total}));

	}

	/**
	 * `Item::getPriceStepsUnitPrice()` : le prix unitaire que le barème `steps` (`[{from, price}]`, en euros) donne à
	 * la quantité `number`, depuis le prix de base `base`. Un prix `unitPrice` qui n'est ni la base ni un palier a été
	 * saisi à la main, et il reste.
	 */
	static getStepUnitPrice(steps, base, unitPrice, number) {

		if(steps.length === 0) {
			return unitPrice;
		}

		const known = [base, ...steps.map(step => step.price)].map(value => Number(value));

		if(known.includes(Number(unitPrice)) === false) {
			return unitPrice;
		}

		let price = base;

		for(const step of steps) {

			if(number >= step.from) {
				price = step.price;
			}

		}

		return price;

	}

	/**
	 * Un refus voulu, que le banc distingue d'une erreur du calcul : celle-ci arrête node, et le banc avec lui.
	 */
	static refuse(message) {

		const error = new Error(message);
		error.refused = true;

		throw error;

	}

	/**
	 * `round()` de PHP 8.4 en mode PHP_ROUND_HALF_UP, porté de `_php_math_round()` et `php_round_helper()`
	 * (`ext/standard/math.c`, balise php-8.4.25). `Math.round()` arrondit une moitié vers +∞ et prend 1,005 pour ce
	 * que le binaire en garde, 1,00499… : PHP rend 1,01 et -1 pour -0,5, `Math.round()` 1 et -0.
	 *
	 * Le signe se lit sur la partie entière par `copysign()` en C, qui distingue -0 : `round(-0.005, 2)` part d'une
	 * partie entière -0 et rend -0,01. Seules les décimales positives sont portées, les seules que le calcul emploie.
	 */
	static round(value, places) {

		if(Number.isInteger(places) === false || places < 0 || places >= SellingMarketCalculation.POWERS.length) {
			throw new Error('round() ne porte que de 0 à 22 décimales, pas '+ places);
		}

		if(Number.isFinite(value) === false || value === 0) {
			return value;
		}

		const exponent = SellingMarketCalculation.POWERS[places];

		let integral;
		let integralNext;

		if(value >= 0) {
			integral = Math.floor(value * exponent);
			integralNext = integral + 1;
		} else {
			integral = Math.ceil(value * exponent);
			integralNext = integral - 1;
		}

		// La multiplication a perdu l'unité : 0,285 × 100 vaut 28,499999999999996
		if(integralNext / exponent === value) {
			integral = integralNext;
		}

		if(Math.abs(integral) >= 1e16) {
			return value;
		}

		const sign = (integral < 0 || Object.is(integral, -0)) ? -1 : 1;
		const edge = Math.abs((integral + sign * 0.5) / exponent);

		if(Math.abs(value) >= edge) {
			integral = integral + sign;
		}

		return integral / exponent;

	}

	/**
	 * `ItemLib::preparePricing()` pour une ligne de vente : la valeur que `locked` désigne se déduit des deux autres.
	 * Un diviseur nul lève une exception côté serveur, et la vente n'est alors pas calculable.
	 *
	 * Les bornes jugées sont celles que le serveur juge au même endroit, et elles seules : le prix déduit d'une ligne
	 * en `price` et le prix initial d'une ligne qui en porte un. Hors de ses bornes, le serveur met la vente de côté
	 * (`MarketLib::acceptMarketDeviceItems()`), et le module la refuse. Une quantité ou un prix unitaire déduits ne se
	 * jugent pas, faute de jumelle côté serveur, ni les valeurs saisies, que `build()` juge avant tout calcul.
	 * `bounds` porte les bornes de ces colonnes en centimes, lues dans le schéma par l'appelant
	 * (`MarketDeviceLib::getBounds()`) : elles ne se recopient pas ici.
	 */
	static preparePricing(bounds, item) {

		switch(item.locked) {

			case 'price' : {

				let price = item.unitPrice * item.number;

				if(item.packaging) {
					price *= item.packaging;
				}

				item.price = SellingMarketCalculation.round(price, 2);

				SellingMarketCalculation.checkBounds(item.price, bounds.price, 'Le prix d\'une ligne');

				break;

			}

			case 'number' : {

				if(item.unitPrice === 0) {
					SellingMarketCalculation.refuse('Une quantité ne se déduit pas d\'un prix unitaire nul');
				}

				let number = item.price / item.unitPrice;

				if(item.packaging) {
					number /= item.packaging;
				}

				item.number = SellingMarketCalculation.round(number, 2);

				break;

			}

			case 'unit-price' : {

				if(item.number === 0) {
					SellingMarketCalculation.refuse('Un prix unitaire ne se déduit pas d\'une quantité nulle');
				}

				let unitPrice = item.price / item.number;

				if(item.packaging) {
					unitPrice /= item.packaging;
				}

				item.unitPrice = SellingMarketCalculation.round(unitPrice, 4);

				break;

			}

			default :
				throw new Error('Valeur de locked inconnue : '+ item.locked);

		}

		if(item.unitPriceInitial !== null) {

			let priceInitial = item.unitPriceInitial * item.number;

			if(item.packaging) {
				priceInitial *= item.packaging;
			}

			SellingMarketCalculation.checkBounds(SellingMarketCalculation.round(priceInitial, 2), bounds.priceInitial, 'Le prix initial d\'une ligne');

		}

		return item;

	}

	/** `Item::model()->check()` sur un montant déjà arrondi au centime, comparé en centimes à `[min, max]`. */
	static checkBounds(value, [min, max], subject) {

		const cents = SellingMarketCalculation.round(value * 100, 0);

		if(cents < min || cents > max) {
			SellingMarketCalculation.refuse(subject +' sort des bornes de sa colonne');
		}

	}

	/** `MarketDeviceLib::getContentItem()` : la ligne sous la forme que l'appareil scelle. */
	static getContentItem(item) {

		const toInteger = (value, factor) => (value === null) ? null : SellingMarketCalculation.round(value * factor, 0);

		return {
			parent: item.parent,
			locked: item.locked,
			number: toInteger(item.number, 10000),
			unitPrice: toInteger(item.unitPrice, 10000),
			unitPriceInitial: toInteger(item.unitPriceInitial, 10000),
			price: toInteger(item.price, 100),
			packaging: toInteger(item.packaging, 10000)
		};

	}

	/** `Item::isInDiscountBase()`. */
	static isInDiscountBase(item) {
		return item.discountable && item.unitPrice > 0;
	}

	/** `SaleLib::getDiscountBase()`, sans arrondi. */
	static getDiscountBase(items) {

		// `Collection::sum()` part de 0 et ajoute dans l'ordre des lignes
		let priceTotal = 0;

		for(const item of items) {
			if(SellingMarketCalculation.isInDiscountBase(item)) {
				priceTotal = priceTotal + item.price;
			}
		}

		return priceTotal;

	}

	/** `SaleLib::getDiscountPercentValue()`. */
	static getDiscountPercentValue(discountPercent, items, priceTotal) {

		let priceDiscounted = 0;

		for(const item of items) {
			if(SellingMarketCalculation.isInDiscountBase(item)) {
				priceDiscounted = priceDiscounted + SellingMarketCalculation.round(item.price * ((100 - discountPercent) / 100), 4);
			}
		}

		return SellingMarketCalculation.round(priceTotal - SellingMarketCalculation.round(priceDiscounted, 2), 2);

	}

	/** `SaleLib::recalculatePercentCalculated()`. */
	static recalculatePercentCalculated(sale, items) {

		if(sale.discountPercent > 0 && sale.discountValue === 0) {
			return sale.discountPercent;
		}

		const priceTotal = SellingMarketCalculation.getDiscountBase(items);

		if(priceTotal === 0) {
			return 0;
		}

		let discount = 0;

		// Seule, la remise en pourcentage garde son taux exact
		if(sale.discountPercent > 0) {
			discount += (sale.discountValue > 0) ? SellingMarketCalculation.getDiscountPercentValue(sale.discountPercent, items, priceTotal) : priceTotal * sale.discountPercent / 100;
		}

		if(sale.discountValue > 0) {
			discount += sale.discountValue;
		}

		return Math.max(0, Math.min(100, SellingMarketCalculation.round(discount / priceTotal * 100, 4)));

	}

	/** `ItemLib::recalculateNetPricing()`, au seul régime TTC. */
	static recalculateNetPricing(sale, item) {

		let netPriceIncludingVat = item.price;
		let netPriceExcludingVat = item.price / (1 + item.vatRate / 100);

		if(SellingMarketCalculation.isInDiscountBase(item) && sale.discountPercentCalculated > 0) {

			netPriceIncludingVat *= (100 - sale.discountPercentCalculated) / 100;
			netPriceExcludingVat *= (100 - sale.discountPercentCalculated) / 100;

		}

		item.netPriceExcludingVat = SellingMarketCalculation.round(netPriceExcludingVat, 4);
		item.netPriceIncludingVat = SellingMarketCalculation.round(netPriceIncludingVat, 4);

	}

	/**
	 * `SaleLib::recalculate()` sur une vente de caisse, dont la remise se recalcule toujours :
	 * `ItemLib::createCollection()` appelle le recalcul en le forçant.
	 */
	static recalculate(sale, items) {

		sale.discountPercentCalculated = SellingMarketCalculation.recalculatePercentCalculated(sale, items);

		for(const item of items) {
			SellingMarketCalculation.recalculateNetPricing(sale, item);
		}

		sale.priceInitial = null;

		if(sale.discountPercent > 0 || sale.discountValue > 0) {

			sale.priceInitial = 0;

			for(const item of items) {
				sale.priceInitial = SellingMarketCalculation.round(sale.priceInitial + item.price, 2);
			}

		}

		// Le plafond vient après le taux, que le serveur a déjà calculé sur la remise demandée, et s'arrête à la base de
		// la remise, jamais négatif quand la base l'est, sur un avoir
		if(sale.discountValue > 0) {
			sale.discountValue = Math.min(Math.max(0, SellingMarketCalculation.round(SellingMarketCalculation.getDiscountBase(items), 2)), sale.discountValue);
		}

		sale.vatByRate = SellingMarketCalculation.getVatByRate(items);
		sale.vat = 0;
		sale.priceIncludingVat = 0;
		sale.priceExcludingVat = 0;

		for(const vatByRate of sale.vatByRate) {
			sale.vat = SellingMarketCalculation.round(sale.vat + vatByRate.vat, 2);
			sale.priceIncludingVat = SellingMarketCalculation.round(sale.priceIncludingVat + vatByRate.amountIncludingVat, 2);
			sale.priceExcludingVat = SellingMarketCalculation.round(sale.priceExcludingVat + vatByRate.amountExcludingVat, 2);
		}

	}

	/**
	 * `SaleLib::getVatByRate()`. Les taux se rangent dans une `Map`, dans l'ordre où ils apparaissent comme dans un
	 * tableau PHP : un objet rangerait les clés entières d'abord, « 20 » avant « 5.5 », et l'ordre des sommes du total
	 * changerait.
	 */
	static getVatByRate(items) {

		const metadata = new Map();

		for(const item of items) {

			if(metadata.has(item.vatRate) === false) {
				metadata.set(item.vatRate, {priceIncludingVat: 0, priceExcludingVat: 0});
			}

			const amounts = metadata.get(item.vatRate);

			amounts.priceIncludingVat += item.netPriceIncludingVat;
			amounts.priceExcludingVat += item.netPriceExcludingVat;

		}

		const vatByRate = [];

		for(const [vatRate, amounts] of metadata) {

			const priceIncludingVat = SellingMarketCalculation.round(amounts.priceIncludingVat, 2);
			const priceExcludingVat = SellingMarketCalculation.round(amounts.priceExcludingVat, 2);

			vatByRate.push({
				vatRate: vatRate,
				amountIncludingVat: priceIncludingVat,
				amountExcludingVat: priceExcludingVat,
				vat: SellingMarketCalculation.round(priceIncludingVat - priceExcludingVat, 2)
			});

		}

		return vatByRate;

	}

	/**
	 * `SaleLib::round()` et `SaleLib::getRoundDiscountValue()` : le total descend aux dix centimes inférieurs, la
	 * remise déjà plafonnée par le premier calcul montant centime après centime jusqu'à ce qu'il ne dépasse plus le
	 * total visé. Le nom diffère de sa jumelle, `round()` étant ici l'arrondi d'un nombre.
	 */
	static roundSale(sale, items) {

		const target = Math.floor(sale.priceIncludingVat * 10) / 10;
		const discountValueStart = sale.discountValue;

		if(sale.priceIncludingVat <= target) {
			return;
		}

		const discountValueMax = Math.max(0, SellingMarketCalculation.round(SellingMarketCalculation.getDiscountBase(items), 2));

		for(let cents = 1; cents <= SellingMarketCalculation.ROUND_CENTS; cents++) {

			const discountValue = SellingMarketCalculation.round(discountValueStart + cents / 100, 2);

			if(discountValue > discountValueMax) {
				break;
			}

			sale.discountValue = discountValue;

			SellingMarketCalculation.recalculate(sale, items);

			if(sale.priceIncludingVat <= target) {
				break;
			}

		}

	}

}
