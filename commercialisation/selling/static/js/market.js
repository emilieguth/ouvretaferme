document.delegateEventListener('input', '#market-item-list input', function() {

	Market.itemListUpdate();

});

class Market {

	static toggleMoney(sale) {
		qs('#sale-money-'+ sale).toggle();
	}

	static toggleMenu() {

		qs('#market-content').toggleClass('market-content-menu');

		if(this.hasMenu()) {
			history.updateArgument('menu', undefined, 'replace');
		} else {
			history.removeArgument('menu');
		}

	}

	static hasMenu() {
		return qs('#market-content').classList.contains('market-content-menu');
	}

	static pointAfterPaid(sale) {

		new Ajax.Query()
			.url('/selling/market:doPointAfterPaid')
			.body({id: sale})
			.fetch();

	}

	static doDeleteSale(saleId) {

		const body = {
			id: saleId,
			menu: this.hasMenu() ? 1 : 0
		};

		new Ajax.Query()
			.url('/selling/market:doDelete')
			.body(body)
			.fetch();

	}

	static updateCustomerMoney(sale, value, target) {

		const input = parseFloat(target.value);

		if(isNaN(input) || input < value) {
			qs('#sale-money-'+ sale +'-custom').innerHTML = '';
		} else {
			qs('#sale-money-'+ sale +'-custom').innerHTML = money(input - value, 2);
		}

	}

	static itemListUpdate() {

		const items = qsa('#market-item-list .market-item input[name^="unitPrice"]:not(:placeholder-shown)').length;
		const banner = qs('#market-item-banner');

		if(items === 0) {
			banner.classList.add('hide');
		} else {

			banner.classList.remove('hide');

			if(items === 1) {
				qs('#market-item-banner-one').classList.remove('hide');
				qs('#market-item-banner-more').classList.add('hide');
			} else {
				qs('#market-item-banner-one').classList.add('hide');
				qs('#market-item-banner-more').classList.remove('hide');
				qs('#market-item-banner-items').innerHTML = items;
			}

		}

		Market.itemListHighlight();

	}

	static itemEmpty() {

		qsa('#market-item-list .market-item input', input => input.value = '');

		Market.itemListUpdate();

	}


	static itemListHighlight() {

		qsa('#market-item-list .market-item', node => {

			const input = node.qs('input[name^="unitPrice"]');

			if(input === null) {
				return;
			}

			node.classList.remove('market-item-highlight');
			node.classList.remove('market-item-error');

			try {

				if(this.checkNumber(input) > 0) {
					node.classList.add('market-item-highlight');
				}

			} catch(e) {

				node.classList.add('market-item-error');

			}

		});

	}

	static checkNumber(input) {

		const value = (input.value === '') ? null : parseFloat(input.value);

		if(value === null) {
			return 0;
		}

		if(Math.round(value * 100) / 100 !== value) {
			throw 'Syntax error';
		}

		return 1;

	}

	static printTicket(url) {

		const iframe = document.createElement('iframe');

		iframe.style.visibility = 'hidden';
		iframe.style.position = 'absolute';
		iframe.style.width = '0';
		iframe.style.height = '0';
		iframe.style.border = '0';

		iframe.addEventListener('load', function() {
			iframe.contentWindow.addEventListener('afterprint', function() {
				iframe.remove();
			});
		});

		iframe.src = url;

		document.body.appendChild(iframe);

	}

}

/*
 * La caisse en ligne dit au vendeur qu'un geste n'a pas eu de réponse du serveur : sans quoi il ne sait pas si la
 * vente affichée est celle de la base, et recommence un geste peut-être déjà passé. Une absence de réponse se juge
 * comme sur l'appareil (SellingMarketDeviceQueue.getFailure()) ; un refus du serveur suit la chaîne d'erreur
 * ordinaire. Les requêtes se font comme celles de l'appareil (SellingMarketDevice.getAnswerless()), une par classe
 * du cadriciel, l'appareil gardant les siennes. Un lien `a[href]` part toujours par Ajax.Navigation, que le cadriciel
 * ne laisse pas remplacer : seul l'événement `offline` en dit l'échec.
 */
class SellingMarketNetwork {

	static getContent(node) {

		const content = node.closest('#market-content');

		if(
			content === null ||
			content.classList.contains('market-content-device')
		) {
			return null;
		}

		return content;

	}

	static get Query() {
		return this.getUnanswered(Ajax.Query);
	}

	// Un formulaire part par Ajax.Navigation, dont il emprunte `skipHistory()` (submitAjaxForm())
	static get Navigation() {
		return this.getUnanswered(Ajax.Navigation);
	}

	static getUnanswered(parent) {

		if(this.unanswered.has(parent) === false) {

			this.unanswered.set(parent, class extends parent {

				renderOk(json) {

					SellingMarketNetwork.hide();

					return super.renderOk(json);

				}

				renderKo(text) {

					if(SellingMarketDeviceQueue.getFailure(this.status) !== 'unanswered') {
						return super.renderKo(text);
					}

					if(this.isWaiter) {
						this.hideWaiter();
					}

					SellingMarketNetwork.show(SellingMarketNetwork.getContent(this.context)?.dataset.marketUnanswered);

					return Promise.resolve();

				}

			});

		}

		return this.unanswered.get(parent);

	}

	// Les gestes de la caisse en ligne partent par une requête qui sait dire qu'elle est restée sans réponse
	static adopt(event) {

		if((event.target instanceof Element) === false) {
			return;
		}

		const node = (event.type === 'submit') ?
			event.target.closest('form[data-ajax-form]') :
			event.target.closest('[data-ajax]');

		if(
			node === null ||
			node.dataset.ajaxClass !== undefined ||
			this.getContent(node) === null
		) {
			return;
		}

		node.dataset.ajaxClass = (event.type === 'submit') ? 'SellingMarketNetwork.Navigation' : 'SellingMarketNetwork.Query';

	}

	static show(message) {

		if(message === undefined) {
			return;
		}

		Lime.Alert.showStaticError(message);

		this.shown = document.getElementById('alert-danger').textContent;

	}

	// Le message ne s'efface que s'il est encore celui que la caisse a posé, et non une erreur venue depuis
	static hide() {

		const alert = document.getElementById('alert-danger');

		if(
			this.shown !== null &&
			alert !== null &&
			alert.textContent === this.shown
		) {
			Lime.Alert.hideStaticErrors();
		}

		this.shown = null;

	}

	static change(online) {

		const content = document.querySelector('#market-content');

		if(
			content === null ||
			this.getContent(content) === null
		) {
			return;
		}

		if(online) {
			this.hide();
		} else {
			this.show(content.dataset.marketOffline);
		}

	}

}

SellingMarketNetwork.shown = null;

// Les classes des requêtes de la caisse en ligne, par classe du cadriciel (getUnanswered())
SellingMarketNetwork.unanswered = new Map();

window.addEventListener('click', event => SellingMarketNetwork.adopt(event), true);
window.addEventListener('submit', event => SellingMarketNetwork.adopt(event), true);
window.addEventListener('offline', () => SellingMarketNetwork.change(false));
window.addEventListener('online', () => SellingMarketNetwork.change(true));

/*
 * La barre des catégories de la caisse reste dépliée tant que ses entrées tiennent sur sa largeur, et se replie
 * derrière le bouton « Catégories » de la boutique dès qu'elles débordent : le repli suit la place réelle, jamais
 * une largeur d'écran ni un nombre de catégories. Repliée, la barre ne mesure plus ses entrées : leur largeur
 * dépliée reste dans `data-fold-width` pour savoir quand la déplier (comme `Lime.TabFold`).
 */
class SellingMarketCategoryFold {

	static observer = new ResizeObserver(entries => this.refresh(entries.map(entry => entry.target)));

	// Les barres suivies, pour cesser de suivre celles que la caisse retire : une barre retirée alors qu'elle mesurait
	// déjà zéro, sur un écran masqué de l'appareil, ne se signale pas, le tri se fait donc à chaque passage
	static observed = new Set();

	static observe(wrapper) {

		const list = wrapper.qs('#shop-menu-list');

		if(list === null || list.qs('.shop-menu-items') === null) {
			return;
		}

		this.observed.add(list);
		this.observer.observe(list);
		this.refresh([list]);

		this.watch(wrapper);

	}

	static forget() {

		this.observed.forEach(list => {

			if(list.isConnected === false) {
				this.observer.unobserve(list);
				this.observed.delete(list);
			}

		});

		this.watched.forEach((observer, sentinel) => {

			if(sentinel.isConnected === false) {
				observer.unobserve(sentinel);
				this.watched.delete(sentinel);
			}

		});

	}

	/*
	 * Au-delà de huit catégories, la barre de l'appareil ne se colle au-dessus des articles que repliée sur son bouton,
	 * et retrouve ses rangs en haut de la vente (market.css). Le témoin posé juste avant elle sort par le haut du cadre
	 * qui défile au moment où elle s'y colle, et un observateur d'intersection le dit au passage. La barre porte déjà
	 * `shop-menu-list-sticky`, que ShopMenu.scroll() pose au défilement : la vente rendue à chaque geste la perdrait
	 * jusqu'au défilement suivant. Le cadre est la racine de l'observateur, pour qu'un témoin sorti par le haut se
	 * distingue d'un témoin encore sous le bas de l'écran.
	 */
	static stickiness = new WeakMap();

	// Les témoins suivis, chacun avec son observateur, pour cesser de suivre ceux que la caisse retire (forget())
	static watched = new Map();

	static watch(wrapper) {

		const sentinel = wrapper.qs(':scope > .market-categories-sentinel');
		const root = wrapper.closest('#shop-menu-container');

		if(sentinel === null || root === null) {
			return;
		}

		if(this.stickiness.has(root) === false) {
			this.stickiness.set(root, new IntersectionObserver(entries => this.stick(entries), {root}));
		}

		const observer = this.stickiness.get(root);

		this.watched.set(sentinel, observer);
		observer.observe(sentinel);

		// La caisse rend la vente à chaque geste dans une enveloppe neuve, et l'observateur ne répond qu'après la peinture :
		// sans cet état de départ, une image montrerait la barre dépliée au milieu des articles
		const bounds = sentinel.getBoundingClientRect();

		if(bounds.width > 0) {
			this.write(this.measure([[wrapper, bounds.top < root.getBoundingClientRect().top]]));
		}

	}

	static stick(entries) {

		const sticks = [];

		entries.forEach(entry => {

			// Un témoin sans largeur est sur un écran de l'appareil qui n'est pas montré : la barre garde son état
			if(entry.boundingClientRect.width === 0) {
				return;
			}

			sticks.push([entry.target.parentElement, entry.isIntersecting === false && entry.boundingClientRect.top < entry.rootBounds.top]);

		});

		this.write(this.measure(sticks));

	}

	/*
	 * Collée, la barre garde dans la page la place qu'elle prenait dépliée, marge comprise (market.css) : la grille ne
	 * remonte pas au repli, et le cadre ne raccourcit pas, ce qui ramènerait le témoin dans la vue au bas d'une vente
	 * courte et déplierait la barre aussitôt. La place se lit sur la barre encore dépliée, au moment où elle se colle.
	 */
	static measure(sticks) {

		return sticks.map(([wrapper, stuck]) => {

			const list = wrapper.qs('#shop-menu-list');
			let height = null;

			if(stuck && wrapper.classList.contains('market-categories-stuck') === false) {
				height = list.getBoundingClientRect().height + parseFloat(window.getComputedStyle(list).marginBottom);
			}

			return [wrapper, stuck, height];

		});

	}

	static write(sticks) {

		sticks.forEach(([wrapper, stuck, height]) => {

			// Une barre qui retrouve ses rangs ferme sa liste, qui vit sous `body` et resterait sinon ouverte sans bouton
			if(stuck === false && wrapper.classList.contains('market-categories-stuck')) {
				Lime.Dropdown.close(wrapper.qs('#shop-menu-list .shop-menu-burger'));
			}

			if(height !== null) {
				wrapper.style.setProperty('--market-categories-height', height +'px');
			}

			wrapper.classList.toggle('market-categories-stuck', stuck);

		});

	}

	/*
	 * ShopMenu.click() fait défiler jusqu'à la catégorie touchée en ôtant la hauteur de la barre lue au moment du geste :
	 * touchée dans les rangs, la barre arrive repliée, et se replie donc avant d'être lue. Si le défilement laisse le
	 * témoin dans la vue (bas d'une vente courte), l'observateur rend ses rangs à la barre, à la même place dans la page.
	 */
	static anticipate(event) {

		if((event.target instanceof Element) === false) {
			return;
		}

		const wrapper = event.target.closest('.market-categories-wrap:not(.market-categories-stuck)');

		if(
			wrapper === null ||
			event.target.closest('.shop-menu-items .shop-menu-item') === null
		) {
			return;
		}

		this.write(this.measure([[wrapper, true]]));

		// Suivi de nouveau, le témoin reçoit une première observation après le défilement, même s'il n'a pas bougé
		const sentinel = wrapper.qs(':scope > .market-categories-sentinel');
		const observer = this.watched.get(sentinel);

		if(observer !== undefined) {
			observer.unobserve(sentinel);
			observer.observe(sentinel);
		}

	}

	static refresh(lists) {

		this.forget();

		// Toutes les mesures d'abord, toutes les écritures ensuite : une classe posée entre deux lectures forcerait
		// un recalcul de la page à chaque barre.
		const folds = [];

		lists.forEach(list => {

			if(list.isConnected === false) {
				return;
			}

			// Une barre encore masquée, sur un écran de l'appareil qui n'est pas montré, se mesure quand elle paraît
			if(list.clientWidth === 0) {
				return;
			}

			// La largeur qu'il faut à la barre dépliée compte, en plus des entrées, ce que la barre porte autour de leur
			// rangée : repliée, elle se compare donc à la même largeur que dépliée, et ne bascule pas d'un passage à l'autre
			const items = list.qs('.shop-menu-items');
			const folded = list.classList.contains('market-categories-folded');
			const width = folded ? parseInt(list.dataset.foldWidth) : items.scrollWidth + list.clientWidth - items.clientWidth;

			folds.push([list, folded, width, width > list.clientWidth]);

		});

		folds.forEach(([list, folded, width, fold]) => {

			// Une barre qui se déplie ferme sa liste, qui vit sous `body` et resterait sinon ouverte sans bouton
			if(folded && fold === false) {
				Lime.Dropdown.close(list.qs('.shop-menu-burger'));
			}

			list.dataset.foldWidth = width;
			list.classList.toggle('market-categories-folded', fold);

		});

	}

}

// En capture, pour passer avant le `onclick` de la catégorie touchée (SellingMarketCategoryFold.anticipate())
window.addEventListener('click', event => SellingMarketCategoryFold.anticipate(event), true);
