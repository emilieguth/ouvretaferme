document.delegateEventListener('click', '#shop-basket-point div.point-home-wrapper input', function() {

	BasketManage.selectHome();

});

document.delegateEventListener('click', '#shop-basket-point div.point-place-wrapper input', function() {

	BasketManage.selectPlace();

});

document.delegateEventListener('input', '#shop-basket-address-wrapper input', function(e) {
	BasketManage.saveAnonymous(e.target);
});

document.delegateEventListener('change', '#shop-basket-address-wrapper select', function(e) {
	BasketManage.saveAnonymous(e.target);
});

class BasketManage {

	static prefix = 'basket-';
	static version = 'v6';
	static json = null;

	static isEmbed() {
		return document.body.dataset.template.includes('embed');
	}

	static searchStructure(target, structureId) {

		qs('#basket-search-close').removeHide();
		qs('#basket-search-label').innerHTML = target.innerHTML;

		qsa('[data-filter-structure~="'+ structureId +'"]', node => node.removeHide());
		qsa('[data-filter-structure]:not([data-filter-structure~="'+ structureId +'"])', node => node.hide());

	}

	static closeSearchStructure() {

		qs('#basket-search-label').innerHTML = qs('#basket-search').dataset.label;
		qs('#basket-search-close').hide();
		qsa('[data-filter-structure]', node => node.removeHide());

	}

	/* Fonctions génériques pour la gestion du panier */
	static key(id) {
		return this.prefix + this.version +'-'+ id;
	}

	static getBasket(dateId, defaultJson = null) {

		this.checkExpiration();

		const basket = this.isEmbed() ?
			this.json :
			localStorage.getItem(this.key(dateId));

		if(!basket) {
			return (defaultJson !== null) ? defaultJson : this.newBasket();
		}

		const basketJson = JSON.parse(basket);

		// TRANSITION jusqu'au 2026-12-31 : un panier déposé avant le renommage porte la clé
		// `cryptedReference` et vit quinze jours dans le stockage local. Sans cette reprise,
		// `loadSummary()` lit `undefined`, juge le panier incohérent avec la page et le vide.
		if(basketJson.saleReference === undefined) {
			basketJson.saleReference = basketJson.cryptedReference ?? null;
		}

		if(
			new URLSearchParams(window.location.search).get('edit') !== null &&
			defaultJson !== null
		) {
			history.removeArgument('edit');
			return defaultJson;
		} else {
			return basketJson;
		}

	}

	static setBasket(dateId, basket) {

		this.json = JSON.stringify(basket);

		if(this.isEmbed() === false) {
			localStorage.setItem(this.key(dateId), this.json);
		}

	}

	static deleteBasket(dateId) {

		this.json = null;

		if(this.isEmbed() === false) {
			localStorage.removeItem(this.key(dateId));
		}
	}

	static doUpdate(dateId) {

		const pathname = location.pathname;
		const shopAndDatePathname = pathname.substr(1, pathname.lastIndexOf('/') - 1);

		const post = this.getFormData(dateId);

		new Ajax.Query()
			.url('/'+ shopAndDatePathname +'/:doUpdateSale?reference='+ encodeURIComponent(this.getBasket(dateId).saleReference))
			.body(post)
			.fetch();
	}

	static checkBasketButtons(dateId) {

		const basket = this.getBasket(dateId);

		if(basket.saleReference) {
			ref('basket-update', node => node.removeHide());
			qs('#shop-basket-submit input[name="terms"]', node => node.checked = true);
		} else {
			ref('basket-create', node => node.removeHide());
			qs('#shop-basket-submit input[name="terms"]', node => node.checked = false);
		}

	}

	/* Fonctions de mise à jour du panier et de son affichage */
	static update(dateId, productId, value, step, min, available) {

		let initialNumber = parseFloat(
			qs('[data-product="' + productId + '"][data-field="number"]').dataset.number
		);

		if(isNaN(initialNumber)) {
			initialNumber = 0;
		}

		let newNumber;

		if(
			available !== -1 &&
			min > available
		) {

			newNumber = 0;

		} else {

			switch(typeof value) {

				case 'number' :

					if(value < 0) {
						initialNumber = Math.floor(initialNumber / value) * value;
					} else if(value > 0) {
						initialNumber = Math.ceil(initialNumber / value) * value;
					}

					newNumber = Math.round((initialNumber + value) * 10000) / 10000;

					if(newNumber <= 0.0) {
						newNumber = 0;
					} else if(newNumber < min) {

						if(value > 0) {
							newNumber = min;
						} else {
							newNumber = 0;
						}

					}

					break;

				case 'object' :

					newNumber = Math.round(parseFloat(value.value) * 10000) / 10000;

					if(newNumber < min) {
						newNumber = 0;
					}

					// Le recalage sur un pas de 0,0001 sort du binaire : 12,3456 devient
					// 12.345600000000001, que le panier afficherait tel quel.
					newNumber = Math.round(Math.round(newNumber / step) * step * 10000) / 10000;

					break;

			}

			if(available > -1 && available < newNumber) {
				newNumber = available;
			}

		}

		let basket = this.getBasket(dateId);

		if(parseFloat(newNumber) === 0.0) {
			delete basket.products[productId];
		} else {
			basket.products[productId] = {
				number: newNumber
			};
		}

		this.setBasket(dateId, basket);

		// Quand on est sur le résumé du panier, on reload le panier pour tout mettre à jour.
		if(qs('#shop-basket-summary')) {

			this.loadSummary(dateId, null, basket.saleReference);

		} else {

			const target = qs('[data-product="' + productId + '"][data-field="number"]');
			this.updateNumber(target, newNumber);

			this.updateDisplay(dateId);

		}

		return false;

	}

	static calculateTotal(dateId) {

		qsa('.shop-product', product => product.dataset.has = 0);

		let basket = this.getBasket(dateId);
		let amount = 0;
		let articles = 0;

		Object.entries(basket.products).forEach(([productId, {number}]) => {

			const product = qs('.shop-product[data-id="'+ productId +'"]');

			if(product === null) {
				return;
			}

			// Une carte peut être affichée sans sélecteur : produit en rupture,
			// vente fermée, ou consultation sans droit de commander.
			const decrease = product.qs('.shop-product-number-decrease');

			this.updatePriceSteps(product, number);

			if(number > 0) {

				const price = this.getUnitPrice(product, number);

				articles++;
				amount += Math.round(number * price * 100) / 100;

				if(decrease !== null) {
					decrease.classList.remove('shop-product-number-decrease-disabled');
				}

				product.dataset.has = 1;

			} else if(decrease !== null) {
				decrease.classList.add('shop-product-number-decrease-disabled');
			}

		});

		// Les cartes hors du panier gardent le prix de base : sans ce tour, celle qu'on vide
		// resterait au prix du dernier palier atteint.
		qsa('.shop-product[data-price-steps]', product => {

			if(product.dataset.has !== '1') {
				this.updatePriceSteps(product, 0);
			}

		});

		return [articles, amount];

	}

	static formatPrice(price) {

		return visibleThousands(new Intl.NumberFormat('fr-FR', {
			style: 'currency',
			currency: 'EUR',
			minimumFractionDigits: 2,
			maximumFractionDigits: 4
		}).format(price));

	}

	/**
	 * Le prix d'une unité comptée, colisage compris, pour cette quantité.
	 *
	 * data-price porte déjà le prix multiplié par le colisage ; les paliers portent un prix
	 * unitaire, comme celui que la carte affiche, et se multiplient donc ici.
	 */
	static getUnitPrice(product, number) {

		const steps = this.getPriceSteps(product);
		const packaging = parseFloat(product.dataset.packaging);

		let price = parseFloat(product.dataset.price);

		steps.forEach((step) => {
			if(number >= step.from) {
				price = step.price * packaging;
			}
		});

		return price;

	}

	static getPriceSteps(product) {

		if(product.dataset.priceSteps === undefined) {
			return [];
		}

		return JSON.parse(product.dataset.priceSteps);

	}

	/**
	 * Fait suivre au prix affiché la quantité commandée.
	 *
	 * Le barré est le prix le plus haut qu'une unité coûterait au client, et non le prix d'avant le
	 * palier : une offre remisée porte déjà un barré au rendu du serveur, vrai dès la première
	 * unité. Le calculer sur le seul palier l'effaçait à la quantité 0, une seconde après
	 * l'affichage, sur toutes les cartes du panier — le client voyait sa remise disparaître.
	 *
	 * Les deux barrés ont donc la même règle et le même emplacement : `priceInitial` quand il
	 * existe, sinon le prix de l'offre, et rien tant que ce prix est celui qu'on paie.
	 */
	static updatePriceSteps(product, number) {

		const steps = this.getPriceSteps(product);

		if(steps.length === 0) {
			return;
		}

		const packaging = parseFloat(product.dataset.packaging);
		const base = parseFloat(product.dataset.price) / packaging;

		const reference = (product.dataset.priceInitial !== undefined) ?
			parseFloat(product.dataset.priceInitial) / packaging :
			base;

		let unitPrice = base;

		steps.forEach((step) => {
			if(number >= step.from) {
				unitPrice = step.price;
			}
		});

		product.qs('[data-field="price"]', node => node.innerHTML = this.formatPrice(unitPrice));

		product.qs('[data-field="price-initial"]', node => {
			node.innerHTML = (unitPrice < reference) ?
				'<div><span class="util-strikethrough font-sm">'+ this.formatPrice(reference) + (product.dataset.priceUnit ?? '') +'</span></div>' :
				'';
		});

	}

	static init(dateId, defaultJson) {

		const basket = this.getBasket(dateId, defaultJson);

		this.setBasket(dateId, basket);

		const removed = [];

		// Met à jour toutes les quantités.
		Object.entries(basket.products).forEach(([productId, {number}]) => {

			const target = qs('[data-product="' + productId + '"][data-field="number"]');

			if(target !== null) {
				this.updateNumber(target, number);
			} else {
				removed.push(this.getRemovedMessage(productId));
				this.deleteBasketProduct(dateId, productId);
			}

		});

		this.showRemoved(removed);

		// Met à jour la barre du bas.
		this.updateDisplay(dateId);
	}

	static getRemovedMessage(productId) {

		const messages = qs('#shop-basket').dataset;
		const product = qs('.shop-product[data-id="' + productId + '"]');

		if(product === null) {
			return messages.removedUnknown;
		}

		const name = document.createElement('span');
		name.textContent = product.qs('.shop-product-name-link').innerText.trim();

		const message = product.classList.contains('shop-product-off') ?
			messages.removedPreparation :
			messages.removedUnavailable;

		return message.replace('{name}', name.innerHTML);

	}

	static showRemoved(removed) {

		if(removed.length === 0) {
			return;
		}

		Lime.Alert.showStaticError(removed.join('<br/>'));

	}

	static updateNumber(target, number) {

		target.dataset.number = number;
		target.qs('input.shop-product-number-display', node => node.value = number > 0 ? number : '');
		target.qs('span.shop-product-number-display', node => node.innerHTML = number);

	}

	static updateDisplay(dateId) {

		const [totalArticles, totalAmount] = this.calculateTotal(dateId);

		// La part due d'un contrat n'est pas dans le panier du navigateur, qui ne porte que les produits
		// pris en plus : la barre l'ajoute pour dire à l'adhérent tout ce qu'il recevra.
		const due = qs('#shop-basket').dataset;
		const articles = totalArticles + parseInt(due.dueArticles);
		const amount = totalAmount + parseFloat(due.duePrice);

		const formatter = new Intl.NumberFormat('fr-FR', {
			style: 'currency',
			currency: 'EUR'
		});

		qs('#shop-basket-articles').renderInner(articles + '<span class="hide-xs-down">'+ (articles > 1 ? ' articles' : ' article') +'</span>');
		qs('#shop-basket-price', node => node.renderInner(visibleThousands(formatter.format(amount.toFixed(2)))));
		qs('#shop-basket').removeHide();

		qs('#basket-in', node => node.classList.toggle('hide', totalArticles === 0 && node.classList.contains('active') === false));

		if(articles === 0) {
			qs('#shop-basket-next').classList.add('disabled');
			qsa('.shop-basket-empty', node => node.classList.add('disabled'));
		} else {
			qs('#shop-basket-next').classList.remove('disabled');
			qsa('.shop-basket-empty', node => node.classList.remove('disabled'));
		}

		const around = qs('#shop-product-ordered-around');

		if(around !== null) {

			if(qs('.shop-product[data-has="1"][data-approximate="1"]') !== null) {
				around.removeHide();
			} else {
				around.hide();
			}

		}

	}

	/* Fonctions appelées sur la page de résumé du panier */
	static loadSummary(dateId, products = null, saleReference = null, refused = false) {

		const pathname = location.pathname;
		const shopAndDatePathname = pathname.substring(0, pathname.lastIndexOf('/'));

		let basket;

		if(products === null) {
			basket = this.getBasket(dateId);
		} else {
			basket = this.newBasket(saleReference, products);
			this.setBasket(dateId, basket);
			history.removeArgument('products');
		}

		if(
			(saleReference !== null && basket.saleReference === null) ||
			(saleReference === null && basket.saleReference !== null)
		) { // Problème de consistence
			basket = this.emptyBasket(dateId);
		}

		const modifyingArg = saleReference ? '?reference='+ encodeURIComponent(saleReference) : '';

		// Le refus ne vaut que pour le premier rendu : rechargée, la page relit un panier déjà ramené
		if(refused) {
			history.removeArgument('refused');
		}

		new Ajax.Query()
			.url(shopAndDatePathname +'/:getBasket'+ modifyingArg)
			.body({
				products: basket.products,
				date: dateId,
				refused: refused ? 1 : 0,
			})
			.fetch()
			.then((json) => {

				if(json.__redirect) {
					return;
				}

				const summary = qs('#shop-basket-summary');

				summary.renderInner(json.basketSummary);

				// Le panier du navigateur prend ici les quantités ramenées : la réponse suivante n'a plus rien à
				// signaler, et ce qui a changé reste écrit jusqu'à ce que le client quitte la page.
				if(json.basketChanged !== '') {
					qs('#shop-basket-changed', node => node.renderInner(json.basketChanged));
				}
				summary.dataset.price = json.basketPrice;
				// Le minimum de commande se compare au total avant remise, comme le fait le serveur (`SaleLib::applyShopOrderMin()`)
				summary.dataset.priceInitial = json.basketPriceInitial;
				summary.dataset.priceDue = json.basketPriceDue;

				// Un tableau PHP vide s'encode `[]` : le panier, qui range ses produits par identifiant,
				// deviendrait un tableau, et `JSON.stringify()` n'en garderait plus les clés.
				basket.products = Array.isArray(json.basketProducts) ? {} : json.basketProducts;
				this.setBasket(dateId, basket);

				if(json.basketPrice > 0) {

					qsa('.point-list .point-element', point => {

						if(point.dataset.orderMin !== '') {

							const orderMin = parseFloat(point.dataset.orderMin);

							// Le script retire l'encre que pose PointUi::getPoint(). Laissée sur un minimum atteint, elle se
							// cumulerait avec color-success, deux encres en !important sur la même marque.
							point.qs('.point-order-min', badge => {
								const reached = (json.basketPriceInitial >= orderMin);
								badge.classList.toggle('point-badge-selected', reached);
								badge.classList.toggle('color-success', reached);
								badge.classList.toggle('color-danger-on-light', reached === false);
							});

						}

						if(point.dataset.shipping !== '') {

							let shippingActive;

							if(point.dataset.shippingUntil !== '') {

								const shippingUntil = parseFloat(point.dataset.shippingUntil);
								shippingActive = (json.basketPrice < shippingUntil);

								point.qs('.point-shipping', badge => {
									badge.classList.toggle('point-badge-selected', shippingActive === false);
									badge.classList.toggle('color-success', shippingActive === false);
									badge.classList.toggle('color-text', shippingActive);
								});

							} else {
								shippingActive = true;
							}

						}

					});

				}

				if(json.basketApproximate) {
					qs('#shop-basket-submit-approximate').removeHide();
				} else {
					qs('#shop-basket-submit-approximate').hide();
				}

				this.loadPrice();

				if(basket.saleReference === null) {
					this.loadAnonymous();
				}

			});

	}

	static createUser() {

		qs('#shop-basket-create-user .shop-basket-create-question').remove();
		qs('#shop-basket-create-user .shop-basket-create-answer').removeHide();

	}

	static saveAnonymous(input) {

		if(input.name.startsWith('password')) {
			return;
		}

		const anonymous = this.getAnonymous();

		anonymous[input.name] = input.value;

		localStorage.setItem(this.key('anonymous'), JSON.stringify(anonymous));

	}

	static loadAnonymous() {

		let anonymous = this.getAnonymous();
		let hasValues = false;

		qsa('#shop-basket-address-wrapper input, #shop-basket-address-wrapper select', (input) => {

			if(input.name.startsWith('password')) {
				return;
			}

			if(anonymous[input.name] !== undefined) {
				input.value = anonymous[input.name];
				hasValues = true;
			}

		});

		qs('#shop-basket-anonymous-reset', node => {

			if(hasValues) {
				node.removeHide();
			} else {
				node.hide();
			}

		});


	}

	static getAnonymous() {

		return JSON.parse(localStorage.getItem(this.key('anonymous')) || '{}');

	}

	static resetAnonymous() {

		localStorage.removeItem(this.key('anonymous'));

		qsa('#shop-basket-address-wrapper input', (input) => {

			if(input.name.startsWith('password') === false) {
				input.value = '';
			}

		});

	}

	static loadPrice() {

		// Le titre annonce tout ce que la semaine coûte, part due des contrats comprise ; le minimum de
		// commande et les frais de livraison, eux, ne comptent que les produits pris en plus.
		let price = parseFloat(qs('#shop-basket-summary').dataset.price) + parseFloat(qs('#shop-basket-summary').dataset.priceDue);
		const priceInitial = parseFloat(qs('#shop-basket-summary').dataset.priceInitial);

		qs('#shop-basket-order-min', node => (priceInitial >= parseFloat(node.dataset.orderMin)) ?
			node.hide() :
			node.removeHide());

		qs('.point-list [name="shopPoint"]:checked', (input) => {

			const element = input.firstParent('.point-element');

			element.qs('.point-order-min', (orderMin) => {

				if(orderMin.classList.contains('point-badge-selected')) {
					qsa('.shop-basket-submit-order-error', node => node.classList.add('hide'));
					qsa('.shop-basket-submit-order-valid', node => node.classList.remove('hide'));
				} else {
					qsa('.shop-basket-submit-order-error', node => node.classList.remove('hide'));
					qsa('.shop-basket-submit-order-valid', node => node.classList.add('hide'));
				}

			}, () => {
				qsa('.shop-basket-submit-order-error', node => node.classList.add('hide'));
				qsa('.shop-basket-submit-order-valid', node => node.classList.remove('hide'));
			})

			element.qs('.point-shipping', (shipping) => {

				if(shipping.classList.contains('point-badge-selected') === false) {
					price += parseFloat(element.dataset.shipping);
				}

			})

		})

		qs('#shop-basket-price', node => node.innerHTML = money(price));

	}

	static deleteProduct(dateId, productId) {

		this.deleteBasketProduct(dateId, productId);

		this.loadSummary(dateId);

		return false;

	}

	static empty(target, dateId) {

		this.emptyBasket(dateId);

		window.location.href = target.dataset.url;

		return false;

	}

	static newBasket(saleReference = null, products = {}) {
		return {
			products: products,
			createdAt: Date.now() / 1000,
			saleReference: saleReference
		};

	}

	static deleteBasketProduct(dateId, productId) {

		let basket = this.getBasket(dateId);
		delete basket.products[productId];

		this.setBasket(dateId, basket);

		return false;

	}

	static emptyBasket(dateId) {

		const basket = this.newBasket();
		this.setBasket(dateId, basket);

		return basket;

	}

	static transfer(target, dateId) {

		const products = this.getBasket(dateId).products;

		window.parent.postMessage({
			 redirect: target.dataset.url + JSON.stringify(products)
		},'*');

	}

	static doCreate(dateId) {

		const pathname = location.pathname;
		const shopAndDatePathname = pathname.substr(1, pathname.lastIndexOf('/') - 1);

		const post = this.getFormData(dateId);

		new Ajax.Query(qs('#shop-basket-delivery'))
			.url('/'+ shopAndDatePathname +'/:doCreateSale')
			.body(post)
			.fetch();

	}

	static getFormData(dateId) {

		const basket = this.getBasket(dateId);

		let comment = '';
		qs('#basket-comment', node => comment = node.value);

		const anonymous = qs('#shop-basket-anonymous');

		const post = anonymous ?
			anonymous.form() :
			new FormData();

		Object.entries(basket.products).forEach(([user, value]) => {
			post.append('products['+ user +'][number]', value['number']);
		});

		post.append('date', dateId);
		post.append('shopComment', comment);

		qs('#shop-basket-point input[name="shopPoint"]:checked', node => post.append('shopPoint', node.value));
		qs('#shop-basket-submit input[name="terms"]:checked', () => post.append('terms', 1));

		return post;

	}

	static checkExpiration() {

		if(this.isEmbed()) {
			return;
		}

		const time = Date.now() / 1000;

		for(let key in localStorage) {

			if(
				key.startsWith(this.prefix) === false ||
				key.endsWith('anonymous')
			) {
				continue;
			}

			try {

				const basket = JSON.parse(localStorage.getItem(key));

				if(basket['createdAt'] > time - 86400 * 15) {
					continue;
				}

			} catch(e) {
				continue;
			}

			delete(localStorage.removeItem(key))

		}
	}

	static selectHome() {

		qs('#shop-basket-address-wrapper', wrapper => wrapper.dataset.type = 'home');

		if(qs('#shop-basket-address-form')) {
			qs('#shop-basket-submit:not(.shop-basket-anonymous)', node => node.classList.add('hide'));
		} else if(qs('#shop-basket-address-show')) {
			qs('#shop-basket-submit:not(.shop-basket-anonymous)', node => node.classList.remove('hide'));
		}

		this.loadPrice();

	}

	static selectPlace() {

		qs('#shop-basket-address-wrapper', wrapper => wrapper.dataset.type = 'place');

		qs('#shop-basket-submit:not(.shop-basket-anonymous)', node => node.classList.remove('hide'));

		this.loadPrice();

	}

}
