document.addEventListener('scroll', function() {

	ShopMenu.scroll();

});

document.delegateEventListener('scroll', '#shop-menu-container', function() {

	ShopMenu.scroll();

});

// La barre se replie quand ses rayons ne tiennent plus en ligne : quand sa largeur change, et quand elle se colle
// en haut, ce qui resserre ses rayons (ShopMenu.scroll()).
document.addEventListener('navigation.wakeup', () => ShopMenu.observe());


// Une boutique intégrée agrandit son iframe à la hauteur de tout son contenu (Shop.embed()) et ne
// défile donc jamais : c'est le script d'intégration qui lui dit de combien le site l'a fait
// monter au-dessus de la fenêtre, et la barre de rayons descend d'autant.
// La position arrive une image après le défilement du site, la barre le suivrait donc par
// à-coups : elle s'efface tant que le site défile et reparait à l'arrêt.
window.addEventListener('message', function(e) {

	if(
		e.source !== window.parent ||
		window.parent === window ||
		typeof e.data.top !== 'number'
	) {
		return;
	}

	ShopMenu.embeddedTop = e.data.top;
	ShopMenu.scroll();
	ShopMenu.hideEmbeddedWhileScrolling();

});


class ShopMenu {

	static embeddedTop = 0;
	static embeddedOffset = 0;
	static embeddedTimeout = null;

	// Un observateur et non l'événement resize de la fenêtre : il se lit après la mise en page à la nouvelle
	// largeur, quand l'événement arrive parfois avant que la page ait pris la sienne.
	static observer = new ResizeObserver(() => ShopMenu.fold());

	static isEmbedded() {
		return document.body.dataset.template.includes('shop-embedded');
	}

	static click(target) {

		// Choisi dans la liste ouverte en plein écran, le rayon attend qu'elle se referme : sa fermeture remet la
		// page à la position qu'elle avait à l'ouverture (`Lime.History.removeLayer()`), ce qui déferait le
		// défilement vers le rayon. L'observateur répond après cette remise, qui suit le retrait de la classe.
		if(document.body.classList.contains('dropdown-fullscreen-open')) {

			const observer = new MutationObserver(() => {

				if(document.body.classList.contains('dropdown-fullscreen-open') === false) {
					observer.disconnect();
					this.click(target);
				}

			});

			observer.observe(document.body, {attributes: true, attributeFilter: ['class']});

			return;

		}

		const container = qs('#shop-menu-container');

		const mainNavHeight = this.getNavHeight();
		const menuListHeight = parseInt(window.getComputedStyle(qs('#shop-menu-list')).height);

		const destination = qs('.shop-menu-element[data-menu="'+ target.dataset.menu +'"]');

		if(this.isEmbedded()) {

			window.parent.postMessage({
				scroll: destination.getBoundingClientRect().top + window.scrollY - menuListHeight - 1 * rem()
			}, '*');

		} else if(container !== null) {

			container.scroll({
				left: 0,
				top: destination.getBoundingClientRect().top + container.scrollTop - menuListHeight - mainNavHeight - 1 * rem()
			});

		} else {

			window.scrollTo({
				left: 0,
				top: destination.getBoundingClientRect().top + window.scrollY - menuListHeight - mainNavHeight - 1 * rem()
			});

		}

		setTimeout(() => this.select(target), 10);

	}

	static scroll() {

		const itemsList = qs('#shop-menu-list');

		if(itemsList === null) {
			return;
		}

		const mainNavHeight = this.getNavHeight();

		this.updateIdentity(itemsList);

		let isSticky;

		if(this.isEmbedded()) {
			isSticky = this.followEmbedded(itemsList);
		} else {
			isSticky = Math.abs(itemsList.getBoundingClientRect().top - mainNavHeight) <= rem();
		}

		// Tant que la barre n'est pas collée en haut elle ne surligne rien ; une
		// fois collée, c'est son propre bas qui sert de repère puisqu'elle masque
		// tout ce qui passe dessous.
		const currentBottom = itemsList.getBoundingClientRect().bottom + 1 * rem();

		if(isSticky) {

			if(itemsList.classList.contains('shop-menu-list-sticky') === false) {
				itemsList.classList.add('shop-menu-list-sticky');
				this.fold();
			}

		} else {

			if(itemsList.classList.contains('shop-menu-list-sticky')) {
				itemsList.classList.remove('shop-menu-list-sticky');
				this.fold();
			}

			itemsList.qsa('[data-menu]', node => node.classList.remove('selected'));

			this.updateBurger();

			return;

		}

		let minItem = null;

		qsa('.shop-menu-element[data-menu]', item => {

			const bounds = item.getBoundingClientRect();

			if(bounds.top < currentBottom && bounds.bottom > currentBottom) {
				minItem = item;
			}

		});

		if(minItem) {
			this.select(minItem);
		}

	}

	/**
	 * Descend la barre de ce que le site a fait monter de la boutique, sans la sortir du bloc qui
	 * la contient, comme le fait `position: sticky` en accès direct.
	 */
	static followEmbedded(itemsList) {

		const bounds = itemsList.getBoundingClientRect();
		const top = bounds.top - this.embeddedOffset;
		const offsetMax = itemsList.parentElement.getBoundingClientRect().bottom - top - bounds.height;

		this.embeddedOffset = Math.max(0, Math.min(this.embeddedTop - top, offsetMax));

		itemsList.style.setProperty('--shop-menu-embedded-top', this.embeddedOffset +'px');

		return this.embeddedOffset > 0;

	}

	static hideEmbeddedWhileScrolling() {

		const itemsList = qs('#shop-menu-list');

		if(itemsList === null) {
			return;
		}

		clearTimeout(this.embeddedTimeout);

		// À sa place d'origine la barre défile avec le contenu, sans à-coup : elle reste visible.
		itemsList.classList.toggle('shop-menu-list-scrolling', this.embeddedOffset > 0);

		this.embeddedTimeout = setTimeout(() => itemsList.classList.remove('shop-menu-list-scrolling'), 150);

	}

	/**
	 * L'identité de la boutique ne se montre dans le menu qu'une fois son en-tête
	 * dépassé : tant qu'il est visible, elle ferait doublon.
	 */
	static updateIdentity(itemsList) {

		const header = qs('header');

		if(header === null) {
			return;
		}

		itemsList.classList.toggle('shop-menu-list-identified', header.getBoundingClientRect().bottom <= this.getNavHeight());

	}

	/**
	 * Ouverture et repli du champ de recherche.
	 *
	 * L'état passe par une classe plutôt que par `:focus` : un champ de largeur
	 * nulle ne se laisse pas toujours focaliser, et il faut de toute façon le
	 * garder ouvert tant qu'une recherche est en cours, focus ou non.
	 */
	static openSearch(input) {

		input.closest('.shop-menu-search').classList.add('shop-menu-search-open');

	}

	static closeSearch(input) {

		if(input.value.trim() === '') {
			input.closest('.shop-menu-search').classList.remove('shop-menu-search-open');
		}

	}

	static clearSearch(node) {

		const wrapper = node.closest('.shop-menu-search');
		const input = wrapper.qs('.shop-menu-search-input');

		input.value = '';

		this.search('');

		wrapper.classList.remove('shop-menu-search-open');

	}

	/**
	 * Les filtres de la barre, le nom cherché, le producteur choisi et le panier,
	 * se cumulent.
	 *
	 * Ils se posaient chacun leur `hide` sur les produits, si bien que le dernier
	 * appliqué effaçait le travail de l'autre : chercher un nom faisait réappara-
	 * ître les producteurs écartés. La visibilité est donc calculée en un seul
	 * endroit, à partir de l'état de tous.
	 */
	static filters = {term: '', structure: null, basket: false};

	static search(value) {

		this.filters.term = value.trim().toLowerCase();

		const wrapper = qs('.shop-menu-search');

		if(wrapper !== null) {
			wrapper.classList.toggle('shop-menu-search-filled', this.filters.term !== '');
		}

		this.apply();

	}

	/**
	 * Filtre par producteur, sur les boutiques partagées.
	 *
	 * Le libellé du bouton reprend celui du producteur choisi : c'est lui qui dit
	 * ce qui est masqué, le bouton n'affichant rien d'autre.
	 */
	static searchStructure(target, structureId) {

		this.filters.structure = String(structureId);

		qs('#basket-search-label').innerHTML = target.innerHTML;
		qs('#basket-search-close').removeHide();

		this.apply();

	}

	static closeSearchStructure() {

		this.filters.structure = null;

		const search = qs('#basket-search');

		qs('#basket-search-label').innerHTML = search.dataset.label;
		qs('#basket-search-close').hide();

		this.apply();

	}

	static searchBasket() {

		this.filters.basket = (this.filters.basket === false);

		qs('#basket-in').classList.toggle('active', this.filters.basket);

		this.apply();

	}

	static closeSearchBasket() {

		this.filters.basket = false;

		const filter = qs('#basket-in');

		filter.classList.remove('active');
		filter.classList.toggle('hide', qs('.shop-product[data-has="1"]') === null);

		this.apply();

	}

	static isInBasket(product) {

		if(product.dataset.has === '1') {
			return true;
		}

		if(product.dataset.variants !== undefined) {
			return product.dataset.variants.split(',').some(id => qs('.shop-product[data-id="'+ id +'"][data-has="1"]') !== null);
		}

		return false;

	}

	static apply() {

		const {term, structure, basket} = this.filters;

		// Tous les produits sont filtrés, y compris ceux qu'aucune catégorie ne
		// regroupe : la boutique en affiche avant le premier groupe.
		qsa('.shop-product-wrapper .shop-product', product => {

			const name = product.qs('.shop-product-name-link');
			const block = product.closest('[data-filter-structure]');

			const found = (
				(term === '' || (name !== null && name.textContent.toLowerCase().includes(term))) &&
				(structure === null || (block !== null && block.dataset.filterStructure.split(' ').includes(structure))) &&
				(basket === false || this.isInBasket(product))
			);

			product.classList.toggle('hide', found === false);

		});

		// Tous les groupes sont concernés, pas seulement ceux qui ont une entrée
		// dans le menu : « Autres » et les blocs par producteur n'en ont pas, et
		// leur titre restait seul au-dessus du vide.
		qsa('.shop-menu-element', group => {

			const matched = group.qsa('.shop-product:not(.hide)').length;

			group.classList.toggle('hide', matched === 0);

			const item = group.dataset.menu === undefined ? null : qs('#shop-menu-list [data-menu="'+ group.dataset.menu +'"]');

			if(item !== null) {

				item.classList.toggle('hide', matched === 0);

				const count = item.qs('.shop-menu-item-count');

				if(count !== null) {

					// Le total d'origine est mis de côté au premier filtrage, pour être
					// rendu tel quel quand les filtres sont levés.
					if(count.dataset.total === undefined) {
						count.dataset.total = count.textContent;
					}

					count.textContent = (term === '' && structure === null && basket === false) ? count.dataset.total : matched;

				}

			}

		});

	}

	/**
	 * Le bouton replié porte le nom du rayon en cours de lecture : c'est la seule
	 * chose qui reste à l'écran quand les entrées sont dans la liste déroulante.
	 * Sans rayon désigné — au-dessus du premier groupe — il reprend le mot qui les
	 * nomme.
	 */
	static updateBurger() {

		const burger = qs('.shop-menu-burger');

		if(burger === null) {
			return;
		}

		const selected = qs('.shop-menu-items .shop-menu-item.selected');

		burger.qs('.shop-menu-burger-label').innerText = (selected === null) ? burger.dataset.label : selected.innerText.trim();

	}

	static select(target) {

		qsa('#shop-menu-list [data-menu]', node => {

			if(node.dataset.menu === target.dataset.menu) {
				node.classList.add('selected');
			} else {
				node.classList.remove('selected')
			}

		});

		this.updateBurger();

	}

	static observe() {

		this.observer.disconnect();

		const itemsList = qs('#shop-menu-list');

		if(itemsList === null) {
			return;
		}

		// La place des rayons change aussi quand un voisin change de largeur, la recherche qui s'ouvre ou un filtre
		// qui paraît, sans que la barre change de taille : chacun est donc suivi, hors les rayons et leur bouton,
		// que le repli montre et masque lui-même.
		this.observer.observe(itemsList);
		itemsList.qsa(':scope > :not(.shop-menu-items, .shop-menu-burger)', node => this.observer.observe(node));

		// Une police ou un thème qui arrive élargit les noms sans changer la taille d'aucune boite suivie
		document.fonts.ready.then(() => {
			if(itemsList.isConnected) {
				this.fold();
			}
		});

	}

	/**
	 * Une barre dont les rayons ne tiennent pas en ligne, noms sur deux lignes au plus, se replie sur le bouton du
	 * rayon en cours, comme au téléphone. Seule la barre dépliée dit la largeur que ses rayons demandent : la
	 * question se pose donc après l'avoir dépliée, sans quoi une barre repliée, dont les rayons ne prennent plus
	 * de place, se déplierait aussitôt. Les rayons de la caisse, sans nom enveloppé, règlent leur place
	 * eux-mêmes (market.js).
	 */
	static fold() {

		const itemsList = qs('#shop-menu-list');

		if(itemsList === null) {
			return;
		}

		const items = itemsList.qs('.shop-menu-items');

		if(items === null || items.qs('.shop-menu-item-name') === null) {
			return;
		}

		const wasFolded = itemsList.classList.contains('shop-menu-list-folded');

		itemsList.classList.remove('shop-menu-list-folded');

		const folded = (items.scrollWidth > items.clientWidth);

		// Une barre qui se déplie ferme sa liste, qui vit sous `body` et resterait sinon ouverte sans bouton
		if(wasFolded && folded === false) {
			Lime.Dropdown.close(itemsList.qs('.shop-menu-burger'));
		}

		itemsList.classList.toggle('shop-menu-list-folded', folded);

	}

	static getNavHeight() {

		const container = qs('#shop-menu-container');

		let mainNavProperty;

		if(
			container !== null &&
			container.dataset.shopMenuNavProperty
		) {
			mainNavProperty = container.dataset.shopMenuNavProperty;
		} else {
			mainNavProperty = '--nav-main-sticked';
		}

		return parseFloat(window.getComputedStyle(document.body).getPropertyValue(mainNavProperty)) * rem();

	}

}