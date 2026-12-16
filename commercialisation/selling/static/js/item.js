document.delegateEventListener('autocompleteSelect', '[id^="item-create"]', function(e) {

	if(e.detail.value === '') {
		return '';
	}

	new Ajax.Navigation(this)
		.url('/selling/item:create?sale='+ e.target.dataset.sale +'&product='+ e.detail.value)
		.method('get')
		.fetch();

	e.detail.input.value = '';

});

// Un produit ajouté au panier d'une vente demande sa quantité (`ItemUi::createIngredient()`)
document.delegateEventListener('autocompleteSelect', '[id^="item-ingredient-create"]', function(e) {

	if(e.detail.value === '') {
		return;
	}

	new Ajax.Navigation(this)
		.url('/selling/item:createIngredient?id='+ this.dataset.item +'&product='+ e.detail.value)
		.method('get')
		.fetch();

	e.detail.input.value = '';

});

// Le montant d'une ligne saisie toutes taxes comprises se calcule sur le hors taxes, qui suit le taux de la ligne
document.delegateEventListener('priceInputRate', '.item-write [name="unitPrice"], .item-write [name^="unitPrice["]', function() {
	Item.recalculateLock(this);
});

// Le prix proposé suit la quantité quand le produit porte des paliers. Délégué plutôt que posé en
// `oninput` sur le champ : le describer de `number` porte déjà une closure d'attributs, qu'un ajout
// écraserait.
// Les deux attributs que `recalculateSteps()` lit : ailleurs, `data-price-steps` sert de simple
// marqueur de champ replié et ne porte aucune table.
document.delegateEventListener('input', '[data-price-steps][data-unit-price] input[name^="number"]', function() {
	Item.recalculateSteps(this);
});

class Item {

	static searchCatalogsPrices = {};

	static toggleSelection(target) {

		CheckboxField.all(target.firstParent('table'), target.checked, '[name^="batch[]"]');

		this.changeSelection();

	}

	static changeSelection() {
		return Batch.changeSelection('#batch-item', null);
	}

	static searchProducts() {

		const wrapperSearch = qs('#item-create-search');

		const searchName = wrapperSearch.qs('[name="name"]').value;
		const searchCatalog = wrapperSearch.qs('[name="catalog"]')?.value || null;

		const hasNewCatalog = (wrapperSearch.dataset.catalogCurrent ?? '') !== (searchCatalog ?? '');

		if(hasNewCatalog) {
			wrapperSearch.dataset.catalogCurrent = searchCatalog ?? '';
		}

		const wrapperItem = qs('#item-create-wrapper');
		const wrapperSource = wrapperItem.dataset.source;

		if(wrapperSource === 'sale') {
			this.searchSaleProducts(wrapperItem, wrapperSearch, searchName, searchCatalog, hasNewCatalog);
			return;
		}

		let priceField, priceDiscountField, numberField = null;

		switch(wrapperSource) {

			case 'date' :
				priceField = 'price';
				priceDiscountField = 'priceDiscount';
				numberField = null;
				break;

		}

		wrapperItem.qsa('.item-create-product[data-name]', product => {

			let hide = 0;

			if(
				searchName !== '' &&
				product.dataset.name.includes(searchName.toFqn()) === false
			) {
				hide = 1;
			}

			if(wrapperSource === 'date') {

				let newUnitPrice = null;
				let newUnitPriceInitial = null;

				if(searchCatalog !== null) {

					const offer = this.searchCatalogsPrices[searchCatalog]?.[product.dataset.product];

					if(offer) {
						newUnitPrice = offer.price;
						newUnitPriceInitial = offer.priceInitial;
					} else {
						hide = 1;
					}

				} else {
					newUnitPrice = parseFloat(product.dataset.unitPrice);
					newUnitPriceInitial = parseFloat(product.dataset.unitPriceInitial);
				}

				// La table de paliers du catalogue choisi remplace celle du produit : c'est le prix de
				// ce catalogue que la ligne prendra.
				if(searchCatalog !== null) {

					const offer = this.searchCatalogsPrices[searchCatalog]?.[product.dataset.product];

					if(offer?.priceSteps?.length) {
						product.dataset.priceSteps = JSON.stringify(offer.priceSteps);
					} else {
						delete product.dataset.priceSteps;
					}

				}

				if(
					numberField === null ||
					product.qs('[name^="'+ numberField +'"]').value === ''
				) {

					if(newUnitPriceInitial) {

						this.writePrice(product.qs('[name^="'+ priceDiscountField +'"]'), newUnitPrice);
						this.writePrice(product.qs('[name^="'+ priceField +'"]'), newUnitPriceInitial);

						PriceInitial.show(product.dataset.product, product);

					} else if(newUnitPrice) {

						product.qs('[name^="'+ priceDiscountField +'"]').value = '';
						this.writePrice(product.qs('[name^="'+ priceField +'"]'), newUnitPrice);

						PriceInitial.hide(product.dataset.product, product);

					}

				}

			}

			product.dataset.hide = hide;

		});

	}

	// Jusqu'à plusieurs milliers de lignes : rien n'est écrit sur une ligne dont l'état ne change pas,
	// chaque écriture invalidant sa mise en page, et rien n'est lu de la géométrie, qui forcerait un
	// recalcul entre deux écritures.
	static searchSaleProducts(wrapperItem, wrapperSearch, searchName, searchCatalog, hasNewCatalog) {

		const words = searchName.toFqn().split('-').filter(word => word !== '');
		const soldValue = wrapperSearch.qs('[name="sold"]')?.value ?? '';
		const soldWindow = (soldValue !== '') ? parseInt(soldValue) : null;
		const category = wrapperSearch.qs('[name="category"]')?.value || null;
		const offers = (searchCatalog !== null) ? (this.searchCatalogsPrices[searchCatalog] ?? {}) : null;

		this.getSaleLines(wrapperItem).forEach(line => {

			let hide = false;
			let why = '';

			if(line.checkbox.checked === false) {

				if(soldWindow !== null && (line.soldDays === null || line.soldDays >= soldWindow)) {
					hide = true;
				} else if(category !== null && line.category !== category) {
					hide = true;
				} else if(offers !== null && offers[line.product] === undefined) {
					hide = true;
				} else if(words.length > 0) {

					if(words.every(word => line.name.includes(word)) === false) {

						if(words.every(word => line.name.includes(word) || line.search.includes(word))) {
							why = this.getWhy(line, words);
						} else {
							hide = true;
						}

					}

				}

			}

			if(line.hide !== hide) {
				line.node.dataset.hide = hide ? '1' : '0';
				line.hide = hide;
			}

			if(line.why !== why) {
				this.writeWhy(line.node, why);
				line.why = why;
			}

			if(hasNewCatalog) {
				this.writeCatalogPrice(line.node, searchCatalog);
			}

		});

		this.searchSaleGroups(wrapperItem, soldWindow !== null);

	}

	static searchSaleGroups(wrapperItem, soldOnly) {

		let visible = 0;
		let title = null;
		const titles = [];

		const writeHide = (node, hide) => {

			const hideValue = hide ? '1' : '0';

			if((node.dataset.hide ?? '0') !== hideValue) {
				node.dataset.hide = hideValue;
			}

		};

		Array.from(wrapperItem.children).forEach(node => {

			if(node.classList.contains('util-table-title')) {

				title = {node: node, visible: 0};
				titles.push(title);

			} else if(node.classList.contains('item-create-product') && node.dataset.hide !== '1') {

				visible++;

				if(title !== null) {
					title.visible++;
				}

			}

		});

		const titlesVisible = titles.filter(title => title.visible > 0).length;

		titles.forEach(title => writeHide(title.node, title.visible === 0 || (titlesVisible === 1 && title.node.dataset.category === 'empty')));

		wrapperItem.qs('.util-table-header', node => writeHide(node, visible === 0));

		const emptySold = wrapperItem.qs('#item-create-empty-sold');
		const hasEmptySold = (emptySold !== null && soldOnly);

		writeHide(wrapperItem.qs('#item-create-empty'), visible > 0 || hasEmptySold);

		if(emptySold !== null) {
			writeHide(emptySold, visible > 0 || hasEmptySold === false);
		}

	}

	// Les attributs de recherche sont lus une fois par panneau : lire un dataset coûte plus cher que la
	// comparaison elle-même, et la frappe repasse sur toutes les lignes.
	static getSaleLines(wrapperItem) {

		if(wrapperItem.saleLines === undefined) {

			let category = null;
			wrapperItem.saleLines = [];

			Array.from(wrapperItem.children).forEach(node => {

				if(node.classList.contains('util-table-title')) {
					category = node.dataset.category;
				} else if(node.matches('.item-create-product[data-name]')) {

					wrapperItem.saleLines.push({
						node: node,
						checkbox: node.qs('.items-products-select input[type="checkbox"]'),
						name: node.dataset.name,
						search: node.dataset.search ?? '',
						soldDays: (node.dataset.soldDays !== undefined) ? parseInt(node.dataset.soldDays) : null,
						category: category,
						product: node.dataset.product,
						whyList: null,
						hide: (node.dataset.hide === '1'),
						why: ''
					});

				}

			});

		}

		return wrapperItem.saleLines;

	}

	static getWhy(line, words) {

		line.whyList ??= JSON.parse(line.node.dataset.why ?? '[]');

		return line.whyList
			.filter(([fqn]) => words.some(word => fqn.includes(word)))
			.map(([, label]) => label)
			.join(', ');

	}

	static writeWhy(product, why) {

		product.qs('.items-products-why', node => node.remove());
		product.qs('.product-item-infos[data-why]', node => node.remove());

		if(why === '') {
			return;
		}

		const span = document.createElement('span');
		span.className = 'items-products-why';

		const infos = product.qs('.items-products-info .product-item-infos');

		if(infos !== null) {
			span.textContent = ' | '+ why;
			infos.append(span);
		} else {

			const wrapper = document.createElement('div');
			wrapper.className = 'product-item-infos';
			wrapper.dataset.why = '';

			span.textContent = why;
			wrapper.append(span);

			product.qs('.items-products-info .product-item-label')?.after(wrapper);

		}

	}

	static getCatalogPrice(product, searchCatalog) {

		if(searchCatalog === null) {
			return [parseFloat(product.dataset.unitPrice), parseFloat(product.dataset.unitPriceInitial), true];
		}

		// Le prix personnalisé du client prime sur celui du catalogue, comme en boutique
		// (`OfferLib::applyGrid()`) : filtrer la liste ne change pas ce que ce client paie.
		if(product.dataset.unitPriceGrid === '1') {
			return [null, null, false];
		}

		const offer = this.searchCatalogsPrices[searchCatalog]?.[product.dataset.product];

		if(offer) {
			return [offer.price, offer.priceInitial, true];
		} else {
			return [null, null, false];
		}

	}

	// La ligne pliée garde ses champs dans un gabarit, la carte de l'étal refait son champ du prix à la demande
	// (`getPriceField`), et seulement quand le catalogue a un prix pour elle
	static writeCatalogPrice(product, searchCatalog, getPriceField = () => (product.qs('template')?.content ?? product).querySelector('[name^="unitPrice["]')) {

		const [newUnitPrice, newUnitPriceInitial, hasOffer] = this.getCatalogPrice(product, searchCatalog);

		if(hasOffer === false) {
			return;
		}

		// La table de paliers du catalogue choisi remplace celle du produit : c'est le prix de
		// ce catalogue que la ligne prendra.
		if(searchCatalog !== null) {

			const offer = this.searchCatalogsPrices[searchCatalog][product.dataset.product];

			if(offer.priceSteps?.length) {
				product.dataset.priceSteps = JSON.stringify(offer.priceSteps);
			} else {
				delete product.dataset.priceSteps;
			}

		}

		// Le prix lu d'une ligne pliée est dans la base de son champ, resté dans le gabarit
		product.qs('.items-products-read', read => {

			const field = getPriceField();
			const display = price => (field === null || price === null || isNaN(price)) ? price : this.getDisplayedPrice(field, price);

			this.writeReadPrice(read, display(newUnitPrice), display(newUnitPriceInitial), product.dataset.priceSteps !== undefined);

		});

		this.writeFieldsPrice(product, newUnitPrice, newUnitPriceInitial);

	}

	// Même balisage que ItemUi::getCreateRead().
	static writeReadPrice(read, price, priceInitial, hasSteps) {

		const cell = read.qs('.items-products-unit-price');

		if(isNaN(price) || price === null) {
			cell.innerHTML = '';
			return;
		}

		const unit = (cell.dataset.unit !== '') ? ' <span class="util-annotation">'+ cell.dataset.unit.encode() +'</span>' : '';

		let h = '<div class="items-products-unit-price-value">';

			if(priceInitial) {
				h += '<div><span class="util-strikethrough font-sm">'+ this.money(priceInitial) + ((cell.dataset.unit !== '') ? ' '+ cell.dataset.unit.encode() : '') +'</span></div>';
			}

			h += this.money(price) + unit;

			if(hasSteps) {
				h += ' '+ Lime.Asset.icon('graph-down-arrow');
			}

		h += '</div>';

		cell.innerHTML = h;

	}

	static writeFieldsPrice(product, price, priceInitial) {

		const numberField = product.qs('[name^="number["]');

		if(numberField === null || numberField.value !== '') {
			return;
		}

		if(priceInitial) {

			this.writePrice(product.qs('[name^="unitPriceDiscount["]'), price);
			this.writePrice(product.qs('[name^="unitPrice["]'), priceInitial);

			PriceInitial.show(product.dataset.product, product);

		} else if(price) {

			product.qs('[name^="unitPriceDiscount["]').value = '';
			this.writePrice(product.qs('[name^="unitPrice["]'), price);

			PriceInitial.hide(product.dataset.product, product);

		}

	}

	/**
	 * Les prix des produits, des catalogues et des paliers sont enregistrés hors taxes : un champ qui se
	 * saisit toutes taxes comprises (`ProductPriceInput`) les reçoit convertis.
	 */
	static getDisplayedPrice(field, price) {
		return (field.dataset.priceInputRate === undefined) ? price : ProductPriceInput.getDisplayed(field, price);
	}

	static writePrice(field, price) {
		this.setPrice(field, this.getDisplayedPrice(field, price));
	}

	// Sans événement `input`, que `recalculateLock()` lit comme une remise tapée à la main
	static setPrice(field, value) {

		field.value = value;

		if(field.dataset.priceInputRate !== undefined) {
			ProductPriceInput.weigh(field);
		}

	}

	// Même précision que TextUi::money() : deux décimales, jusqu'à quatre quand le prix en porte.
	static money(value) {

		const decimals = String(value).split('.')[1]?.length ?? 0;

		return money(value, Math.max(2, Math.min(4, decimals)));

	}

	/**
	 * Le prix unitaire proposé pour la quantité saisie, paliers compris.
	 *
	 * Appelée à chaque frappe sur la quantité d'une ligne en cours de création. Elle **n'écrase pas
	 * un prix que le producteur a tapé lui-même** : elle n'écrit que si le champ porte encore une
	 * valeur de la table — le prix de base ou l'un des paliers. Sans ce test, corriger un prix à la
	 * main puis ajuster la quantité effacerait la correction.
	 *
	 * Le prix du palier va dans le champ de remise et le prix de base reste dans le champ de prix :
	 * `unitPriceDiscount.setValue` (`Item.e.php:536`) en tire `unitPriceInitial`, et la ligne
	 * enregistre donc le prix barré comme le fait une commande passée par la boutique. Sans cela, le
	 * même événement commercial s'écrivait de deux façons selon le canal (remarque F1 du 2026-09-07).
	 *
	 * `product` porte la table des paliers et le prix de base, `fields` les champs du prix et le bouton de la remise :
	 * c'est le même nœud, sauf sur l'étal, dont le pavé ouvert passe dans sa feuille et quitte la ligne
	 * (`SellingStall.recalculateSteps()`).
	 */
	static recalculateSteps(target, product = target.firstParent('[data-price-steps]'), fields = product) {

		if(product === null) {
			return;
		}

		const field = fields.qs('[name="unitPrice"], [name^="unitPrice["]');
		const discountField = fields.qs('[name="unitPriceDiscount"], [name^="unitPriceDiscount["]');

		if(field === null || discountField === null) {
			return;
		}

		const steps = JSON.parse(product.dataset.priceSteps).map(step => ({...step, price: this.getDisplayedPrice(field, step.price)}));
		const base = this.getDisplayedPrice(field, parseFloat(product.dataset.unitPrice));

		if(isNaN(base)) {
			return;
		}

		const applied = (discountField.value !== '') ? parseFloat(discountField.value) : parseFloat(field.value);
		const known = [base].concat(steps.map((step) => step.price));
		const link = fields.qs('[data-price-discount="link"]');

		// Un prix unitaire verrouillé n'a pas de remise, un palier franchi compris (`setLock()`)
		if(link?.classList.contains('disabled')) {
			return;
		}

		if(field.value !== '' && known.includes(applied) === false) {
			PriceInitial.markOrigin(link, false, fields);
			return;
		}

		const number = parseFloat(target.value || 0);

		let price = base;

		steps.forEach((step) => {
			if(number >= step.from) {
				price = step.price;
			}
		});

		const reference = (link !== null) ? link.dataset.priceDiscountReference : null;
		const visible = (link !== null && link.dataset.visible === '1');

		this.setPrice(field, base);

		if(price === base) {

			if(visible) {
				PriceInitial.hide(reference, fields);
			}

		} else {

			if(visible === false) {
				PriceInitial.show(reference, fields);
			}

			this.setPrice(discountField, price);

		}

		PriceInitial.markOrigin(link, price !== base, fields);

	}

	static showAll() {

		qs('#item-create-search [name="sold"]').value = '';
		qs('#item-create-search [name="category"]', node => node.value = '');
		this.searchProducts();

	}

	static fillSearchCatalogs(target) {
		this.loadSearchCatalogs([...target.qsa('option')].map(option => option.value));
	}

	// Les prix des catalogues que la vente propose, par catalogue et par produit, que les cartes et les lignes lisent
	// quand l'un d'eux est choisi
	static loadSearchCatalogs(catalogs) {

		const data = new FormData();

		catalogs.forEach(catalog => data.append('catalogs[]', catalog));

		return new Ajax.Query()
			.url('/api/catalog/offers')
			.body(data)
			.method('post')
			.fetch()
			.then((json) => json.forEach(offer => {

				this.searchCatalogsPrices[offer.catalog] ??= {};
				this.searchCatalogsPrices[offer.catalog][offer.product] = offer;

			}));

	}

	// Les champs sortis du gabarit restent dans la ligne : décochée puis recochée, elle garde sa saisie.
	static selectProduct(target) {

		const product = target.firstParent('.item-create-product');

		if(
			target.checked &&
			product.qs('.items-products-fields:not(.items-products-read)') === null
		) {

			const template = product.qs(':scope > template');

			if(template !== null) {

				const inserted = Array.from(template.content.children).map(node => node.cloneNode(true));

				template.replaceWith(...inserted);
				inserted.forEach(node => node.parseRender());

				const searchCatalog = qs('#item-create-search [name="catalog"]')?.value || null;

				if(searchCatalog !== null) {
					const [price, priceInitial, hasOffer] = this.getCatalogPrice(product, searchCatalog);
					if(hasOffer) {
						this.writeFieldsPrice(product, price, priceInitial);
					}
				}

			}

		}

		// Décocher cache les champs sans les retirer, et le navigateur valide aussi les champs cachés :
		// une quantité qu'il refuse sur un produit décoché bloquait l'envoi sans rien montrer.
		// Le serveur ne lit que les produits cochés, les champs désactivés ne lui manquent pas.
		product.qsa('.items-products-fields :is(input, select, textarea)', node => node.disabled = (target.checked === false));

	}

	static addPackaging(target) {

		const wrapper = target.firstParent('.item-write');

		wrapper.qs('.item-write-packaging-label').classList.toggle('hide');
		wrapper.qs('.item-write-unit-label').classList.toggle('hide');
		wrapper.qs('.item-write-packaging-link').classList.toggle('hide');
		wrapper.qs('.item-write-packaging-field').classList.toggle('hide');

	}

	static removePackaging(target) {

		const wrapper = target.firstParent('.item-write');

		wrapper.qs('.item-write-packaging-label').classList.toggle('hide');
		wrapper.qs('.item-write-unit-label').classList.toggle('hide');
		wrapper.qs('.item-write-packaging-link').classList.toggle('hide');
		wrapper.qs('.item-write-packaging-field').classList.toggle('hide');

		const field = target.firstParent('[data-wrapper^="packaging"]');
		field.qs('input').value = '';

		Item.recalculateLock(target);

	}

	/**
	 * Un seul des trois champs est verrouillé, celui que le calcul écrit, et on n'y tape pas. Le cadenas ouvert y pose le
	 * verrou et rend le focus au premier champ libre ; le cadenas fermé de la quantité ou du prix unitaire passe le verrou
	 * au montant, celui du montant au prix unitaire, et le focus va au champ qu'il vient d'ouvrir.
	 */
	static lock(target) {

		const wrapper = target.firstParent('.item-write');
		const property = target.dataset.locked;

		// Deux cases vides, rien ne se verrouille (`relock()`) : le clic ne fait rien, et laisse la remise saisie en place
		if(['number', 'unitPrice', 'price'].filter(name => wrapper.qs('[name^="' + name + '"]').value === '').length > 1) {
			return;
		}

		if(target.classList.contains('item-write-locked')) {

			this.setLock(wrapper, (property === 'price') ? 'unit-price' : 'price');
			Item.recalculateLock(target);

			target.nextElementSibling.focus({preventScroll: true});

		} else {

			this.setLock(wrapper, property);
			Item.recalculateLock(target);

			wrapper.qs('a[data-locked]:not(.item-write-locked)').nextElementSibling.focus({preventScroll: true});

		}

	}

	static setLock(wrapper, property) {

		wrapper.qsa('[data-locked]', node => {
			node.classList.remove('item-write-locked');
			node.nextElementSibling.classList.remove('disabled');
		});

		wrapper.qsa('[data-locked="' + property + '"]', node => {
			node.classList.add('item-write-locked');
			node.nextElementSibling.classList.add('disabled');
		});

		wrapper.qs('[name^="locked"]').value = property;

		// Un prix unitaire calculé n'a pas de remise : elle se retire comme par sa croix, et le bouton qui la rouvre attend
		// que le prix se déverrouille
		const link = wrapper.qs('[data-price-discount="link"]');

		if(link !== null) {

			if(property === 'unit-price' && link.dataset.visible === '1') {
				PriceInitial.hide(link.dataset.priceDiscountReference, PriceInitial.getContainer(link, link.dataset.priceDiscountReference));
			}

			link.classList.toggle('disabled', property === 'unit-price');

			if(link.hasAttribute('tabindex')) {
				link.tabIndex = (property === 'unit-price') ? -1 : 0;
			}

		}

	}

	/**
	 * Le montant suit la remise qu'on retire.
	 *
	 * `PriceInitial.hide()` vide le champ de remise, ce qui ne déclenche aucun `input` : sans ce
	 * rappel le montant resterait au prix remisé alors que le prix appliqué est redevenu celui de
	 * base. La caisse porte le même rappel depuis toujours (`Merchant.u.php`).
	 */
	static recalculateDiscount(link) {

		const wrapper = link.firstParent('.item-write');

		if(wrapper === null) {
			return;
		}

		const field = wrapper.qs('[name="unitPrice"], [name^="unitPrice["]');

		if(field === null) {
			return;
		}

		this.recalculateLock(field);

	}

	static recalculateLock(target) {

		const wrapper = target.firstParent('.item-write');

		// Écrire dans le champ de remise est le geste qui rend la baisse manuelle : le bouton doit
		// le dire tout de suite, et non au prochain changement de quantité.
		if(target.name.startsWith('unitPriceDiscount')) {
			PriceInitial.markOrigin(wrapper.qs('[data-price-discount="link"]'), false, wrapper);
		}

		const basePrice = wrapper.qs('[name^="price"]').value;
		const baseUnitPrice = wrapper.qs('[name^="unitPrice"]').value;
		const baseUnitPriceDiscount = wrapper.qs('[name^="unitPriceDiscount"]').value;
		const baseNumber = wrapper.qs('[name^="number"]').value;

		if(this.relock(wrapper, [baseNumber, baseUnitPrice, basePrice])) {
			return;
		}

		const locked = wrapper.qs('[name^="locked"]').value;

		const packaging = parseFloat(wrapper.qs('[name^="packaging"]')?.value || 1);
		const price = parseFloat(basePrice || 0);
		// Un prix remisé à 0 € est une remise valide
		// Un prix saisi toutes taxes comprises compte pour son hors taxes, comme sur la ligne enregistrée
		const unitPriceField = wrapper.qs('[name^="unitPrice"]');
		const unitPrice = (unitPriceField.dataset.priceInputRate === undefined) ?
			parseFloat((baseUnitPriceDiscount !== '' ? baseUnitPriceDiscount : baseUnitPrice) || 0) :
			ProductPriceInput.getExcluding(unitPriceField, parseFloat((baseUnitPriceDiscount !== '' ? baseUnitPriceDiscount : baseUnitPrice) || 0));
		const number = parseFloat(baseNumber || 0);

		// Une quantité ou un prix unitaire négatif (un retour, une consigne) se divise comme un positif : seul le zéro
		// n'a pas de quotient, et le colisage, strictement positif en base, ne change jamais de signe.
		switch(locked) {

			case 'price' :
				wrapper.qs('[name^="price"]').value = (baseNumber !== '' && baseUnitPrice !== '') ? Math.round(100 * packaging * unitPrice * number) / 100 : '';
				break;

			case 'unit-price' :
				wrapper.qs('[name^="unitPrice"]').value = (baseNumber !== '' && basePrice !== '') ? ((number !== 0 && packaging > 0) ? Math.round(10000 * price / number / packaging) / 10000 : 0) : '';
				if(baseUnitPriceDiscount !== '') {
					wrapper.qs('[name^="unitPriceDiscount"]').value = '';
				}
				break;

			case 'number' :
				wrapper.qs('[name^="number"]').value = (basePrice !== '' && baseUnitPrice !== '') ? ((unitPrice !== 0 && packaging > 0) ? Math.round(100 * price / unitPrice / packaging) / 100 : 0) : '';
				break;

		}

		// La case calculée vidée faute d'opérande laisse deux cases vides
		this.relock(wrapper, ['number', 'unitPrice', 'price'].map(name => wrapper.qs('[name^="' + name + '"]').value));

	}

	/**
	 * Deux cases vides parmi la quantité, le prix unitaire et le montant, et aucune n'est verrouillée : rien ne s'y calcule,
	 * à l'ouverture (`ItemUi::getLockedShown()`) comme en cours de saisie. Quand deux cases sont de nouveau remplies, la
	 * troisième prend le verrou et se calcule, le montant si aucune n'est vide. Vider une case qui en laisse deux remplies
	 * ne touche pas au verrou. Rend vrai quand rien n'est verrouillé.
	 */
	static relock(wrapper, values) {

		// Un prix saisi toutes taxes comprises n'a qu'un cadenas fermé, qui n'est pas un lien (`ItemUi::getLock()`)
		if(wrapper.qs('a[data-locked]') === null) {
			return false;
		}

		const order = ['number', 'unit-price', 'price'];
		const empty = order.filter((property, position) => values[position] === '');

		if(empty.length > 1) {
			this.unlock(wrapper);
			return true;
		}

		if(wrapper.qs('a[data-locked].item-write-locked') === null) {
			this.setLock(wrapper, empty[0] ?? 'price');
		}

		return false;

	}

	// Les trois cadenas ouverts. Le champ caché garde le dernier verrou, que le serveur ne lit qu'avec deux cases remplies,
	// et la remise redevient possible.
	static unlock(wrapper) {

		wrapper.qsa('[data-locked]', node => {
			node.classList.remove('item-write-locked');
			node.nextElementSibling.classList.remove('disabled');
		});

		const link = wrapper.qs('[data-price-discount="link"]');

		if(link !== null) {

			link.classList.remove('disabled');

			if(link.hasAttribute('tabindex')) {
				link.tabIndex = 0;
			}

		}

	}

	static showAccountingField(target) {

		qs('[data-wrapper^="account"]').toggle();
		target.hide();

	}

}
