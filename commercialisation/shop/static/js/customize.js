class ShopCustomize {

	static get cleDefilement() {
		return 'shop-customize-defilement';
	}

	static get clePanneau() {
		return 'shop-customize-replie';
	}

	static set(propriete, valeur) {

		const url = new URL(window.location.href);

		url.searchParams.set('customize', '1');

		if(valeur === '') {
			url.searchParams.delete(propriete);
		} else {
			url.searchParams.set(propriete, valeur);
		}

		this.recharge(url);

	}

	static toggle() {

		const barre = qs('#shop-customize-bar');

		barre.classList.toggle('customize-bar-folded');

		sessionStorage.setItem(this.clePanneau, barre.classList.contains('customize-bar-folded') ? '1' : '0');

	}

	static cancel() {

		sessionStorage.removeItem(this.cleDefilement);

		const barre = qs('#shop-customize-bar');

		if(barre.dataset.manage) {
			window.location.href = barre.dataset.manage;
			return;
		}

		const url = new URL(window.location.href);

		url.search = '';

		window.location.href = url.toString();

	}

	// L'enregistrement passe par la couche ajax du framework : les réglages
	// refusés reviennent en instructions et s'affichent comme partout ailleurs,
	// et le rechargement en place est celui de la ReloadAction.
	static save() {

		const barre = qs('#shop-customize-bar');

		const corps = new FormData();

		corps.append('id', barre.dataset.shop);

		const reglages = JSON.parse(barre.dataset.settings);

		for(const [cle, valeur] of Object.entries(reglages)) {
			corps.append(cle, valeur === null ? '' : String(valeur));
		}

		sessionStorage.setItem(this.cleDefilement, String(window.scrollY));

		new Ajax.Query(barre)
			.method('post')
			.url('/customize')
			.body(corps)
			.fetch();

	}

	static recharge(url, gardeDefilement = true, remplace = false) {

		if(gardeDefilement) {
			sessionStorage.setItem(this.cleDefilement, String(window.scrollY));
		} else {
			sessionStorage.removeItem(this.cleDefilement);
		}

		if(remplace) {
			window.location.replace(url.toString());
		} else {
			window.location.href = url.toString();
		}

	}

	static restore() {

		const barre = qs('#shop-customize-bar');

		if(barre === null) {
			return;
		}

		if(sessionStorage.getItem(this.clePanneau) === '1') {
			barre.classList.add('customize-bar-folded');
		}

		Customize.restore(barre);

		this.mesure(barre);

		const defilement = sessionStorage.getItem(this.cleDefilement);

		if(defilement !== null) {
			window.scrollTo(0, parseInt(defilement));
			sessionStorage.removeItem(this.cleDefilement);
		}

	}

	static mesure(barre) {

		const poser = () => document.body.style.setProperty('--customize-height', barre.offsetHeight + 'px');

		poser();

		if(this.observateur !== undefined) {
			this.observateur.disconnect();
		}

		this.observateur = new ResizeObserver(poser);
		this.observateur.observe(barre);

	}

}

document.addEventListener('navigation.wakeup', () => ShopCustomize.restore());
document.addEventListener('DOMContentLoaded', () => ShopCustomize.restore());
