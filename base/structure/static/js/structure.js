document.addEventListener('keyup', function(e) {

	Structure.changeArrowSection(e)
	Structure.closeEscape(e);

});

// Le périmètre d'intervention d'un réseau : la recherche ne repropose pas un département déjà choisi.
document.delegateEventListener('autocompleteBeforeQuery', '[data-structure-departments]', function(e) {

	qsa('#'+ this.dataset.autocompleteItems +' input[type="hidden"]', input => e.detail.body.append('exclude[]', input.value));

});

// Un menu déroulant ouvert depuis l'en-tête vit dans `<body>` (`lime.js`) : y passer ne quitte pas
// l'en-tête, en sortir hors de l'en-tête le quitte.
document.delegateEventListener('mouseleave', 'header', function(e) {

	if(Structure.getHeaderDropdown(e.relatedTarget) !== null) {
		return;
	}

	Structure.leaveSection();

});

document.delegateEventListener('mouseleave', '.dropdown-list', function(e) {

	if(
		Structure.getHeaderDropdown(this) === null ||
		e.relatedTarget?.closest('header') !== null
	) {
		return;
	}

	Structure.leaveSection();

});

// L'adresse saisie peut changer la zone de TVA, et seul le serveur connaît les produits que le
// changement touche : l'avertissement se redemande à chaque code postal complet et à chaque pays choisi. La zone
// se cherche dans l'écouteur et non dans le sélecteur, :has() levant à chaque saisie dans Firefox 115 ESR.
document.delegateEventListener('input', 'form input[name="legalPostcode"]', function() {

	const form = this.firstParent('form');

	if(form.qs('#structure-vat-zone') !== null) {
		StructureVatZone.refresh(form);
	}

});

document.delegateEventListener('change', 'form [name="legalCountry"]', function() {

	const form = this.firstParent('form');

	if(form.qs('#structure-vat-zone') !== null) {
		StructureVatZone.refresh(form);
	}

});

class StructureVatZone {

	static refresh(form) {

		const container = form.qs('#structure-vat-zone');

		// La requête verrouille le conteneur et refuserait la suivante : c'est sa réponse qui relance, si
		// l'adresse a changé pendant qu'elle attendait
		if(container.hasAttribute('data-vat-zone-sent')) {
			return;
		}

		const address = this.getAddress(form);

		// Un code postal en cours de saisie dirait la métropole avant d'avoir ses trois premiers chiffres
		if(address.legalPostcode.length < 5) {
			container.innerHTML = '';
			return;
		}

		const body = new FormData();
		body.append('id', form.qs('input[name="id"]').value);
		body.append('legalPostcode', address.legalPostcode);

		if(address.legalCountry !== null) {
			body.append('legalCountry', address.legalCountry);
		}

		const sent = JSON.stringify(address);
		container.setAttribute('data-vat-zone-sent', sent);

		new Ajax.Query(container)
			.url('/structure/structure:vatZone')
			.body(body)
			.fetch()
			.finally(() => {

				container.removeAttribute('data-vat-zone-sent');

				if(JSON.stringify(this.getAddress(form)) !== sent) {
					this.refresh(form);
				}

			});

	}

	static getAddress(form) {

		const legalCountry = form.qs('[name="legalCountry"]');

		return {
			legalPostcode: form.qs('input[name="legalPostcode"]').value.trim(),
			legalCountry: (legalCountry === null) ? null : legalCountry.value
		};

	}

}

class Structure {

	// Les seuils de `template-structure.css`.
	static TABS_COLUMN = '(min-width: 1100px) and (min-height: 600px)';
	static BAR = 'not all and (min-width: 768px) and (min-height: 600px)';

	static pendingSection = null;

	// L'instant où le survol a ouvert un univers, et le délai sous lequel un clic qui suit est encore le
	// geste d'ouverture.
	static hoveredAt = -Infinity;
	static HOVER_SETTLE = 400;

	static getId() {

		const a = document.createElement('a');
		a.href = document.location.href;

		let url = a.pathname.split('/')[1];

		return parseInt(url);

	}

	/**
	 * La tablette est ce que ni la barre ni la colonne ne prennent, et se dérive des deux requêtes qui
	 * les disent : les trois paliers de `template-structure.css` se partagent ainsi tout écran par
	 * construction, quand une borne `max-width: 1099px` laisserait une fenêtre de 1099,5 px, sous un
	 * zoom, hors des trois. Qui suit son changement écoute les deux requêtes.
	 */
	static isTablet() {

		return (
			window.matchMedia(this.BAR).matches === false &&
			window.matchMedia(this.TABS_COLUMN).matches === false
		);

	}

	/**
	 * La barre du téléphone est rendue avec les onglets de tout gabarit de structure, et c'est la largeur
	 * qui la montre. Le gabarit se vérifie parce que ce script est aussi chargé hors de lui
	 * (`StructureUi`, `CashUi`), où aucune barre n'est rendue. Un réseau et une AMAP la portent aussi,
	 * sous le mot `structure-phone` et sans le mot `structure` (`GroupTemplate::hasPhoneFrame()`).
	 */
	static hasBar() {

		return (
			document.body.matches('[data-template~="structure-phone"]') &&
			window.matchMedia(this.BAR).matches
		);

	}

	/**
	 * Un réseau et une AMAP n'ont pas d'univers que le gabarit nomme sur `<body>` : le jeton ouvert et sa
	 * feuille se marquent par `selected`, que le serveur pose sur le jeton de l'écran (`data-screen`).
	 */
	static isCollective() {
		return document.body.matches('[data-template~="structure-phone"]:not([data-template~="structure"])');
	}

	static markSection(selector) {

		qsa('.structure-bar .structure-nav-section.selected, #structure-nav .structure-tabs.selected', node => node.classList.remove('selected'));
		qsa(selector, node => node.classList.add('selected'));

	}

	static changeArrowSection(e) {

		if(
			document.activeElement !== document.body ||
			document.body.classList.contains('panel-open')
		) {
			return;
		}

		if(e.key === 'ArrowLeft' || e.key === 'ArrowRight') {

			// La barre du téléphone et non les jetons : elle est rendue à toutes les largeurs, et elle seule
			// porte encore Paramètres parmi les univers.
			const sections = [];
			qsa('.structure-bar .structure-nav-section[data-section]', node => sections[sections.length] = node.dataset.section);

			let position = sections.findIndex(section => document.body.dataset.template.includes('structure-section-'+ section));

			if(position === -1) {
				position = sections.findIndex(section => document.body.dataset.template.includes('structure-'+ section));
			}

			let newPosition;

			switch(e.key) {

				case 'ArrowLeft' :
					newPosition = (position - 1 + sections.length) % sections.length;
					break;

				case 'ArrowRight' :
					newPosition = (position + 1) % sections.length;
					break;

			}

			this.setSection(sections[newPosition]);

		}

	}

	static changeSection(target, event, delay = 0) {

		this.clearSection();

		if(this.hasBar()) {

			// Toucher un univers de la barre ouvre la feuille sur lui, d'un seul geste. Le survol n'y
			// fait rien : il ouvrirait la feuille par-dessus l'écran sous un pointeur qui passe.
			if(event !== 'click') {
				return;
			}

			if(
				document.body.dataset.panel === 'open' &&
				document.body.dataset.section === target.dataset.section
			) {
				this.closePanel();
				return;
			}

			this.setSection(target.dataset.section);
			document.body.dataset.panel = 'open';

			return;

		}

		// À la tablette, toucher ou cliquer l'univers ouvert le referme, comme la croix. Au pointeur, le
		// survol l'a souvent ouvert juste avant : un clic qui suit l'ouverture de moins de
		// `HOVER_SETTLE` voulait l'ouvrir, et ne le referme pas. La colonne ne reste jamais vide : y
		// refermer un univers revient à celui de l'écran, et celui de l'écran ne se referme pas.
		if(
			event === 'click' &&
			document.body.dataset.section === target.dataset.section &&
			performance.now() - this.hoveredAt > this.HOVER_SETTLE
		) {

			if(window.matchMedia(this.TABS_COLUMN).matches) {

				const section = this.getScreenSection();

				if(
					section !== undefined &&
					section !== target.dataset.section
				) {
					this.setSection(section);
				}

			} else {
				this.closeSection();
			}

			return;

		}

		this.pendingSection = setTimeout(() => {

			if(
				event === 'mouseenter' &&
				document.body.dataset.section !== target.dataset.section
			) {
				this.hoveredAt = performance.now();
			}

			this.setSection(target.dataset.section);

			this.pendingSection = null;

		}, delay);

	}

	static leaveSection() {

		// La feuille du téléphone vit dans `<header>` : la quitter au pointeur la viderait de son univers
		// en la laissant ouverte. Elle se referme par sa croix, par son voile et par la barre.
		if(
			window.matchMedia(this.TABS_COLUMN).matches ||
			this.hasBar()
		) {
			return;
		}

		this.clearSection();
		this.closeSection();

		this.closeHeaderDropdowns();

	}

	/**
	 * Échap referme le déroulant de la tablette. Un panneau ouvert le prend avant lui
	 * (`Lime.Panel.closeEscape()`).
	 */
	static closeEscape(e) {

		if(
			e.key !== 'Escape' ||
			qs('.panel.open') !== null
		) {
			return;
		}

		this.leaveSection();

	}

	static closeSection() {

		if(document.body.dataset.section === undefined) {
			return false;
		}

		document.body.dataset.template = document.body.dataset.template.replace(' structure-section-' + document.body.dataset.section, '');

		delete document.body.dataset.section;

		this.closeDropdowns();

		return true;

	}

	/**
	 * Le bouton de l'en-tête qui a ouvert la liste où se trouve `node`, ou `null`.
	 */
	static getHeaderDropdown(node) {

		const list = node?.closest('.dropdown-list[data-dropdown-id]') ?? null;

		if(list === null) {
			return null;
		}

		return qs('body > header [data-dropdown-id="'+ list.dataset.dropdownId.replace(/-list$/, '') +'"]');

	}

	/**
	 * `lime.js` déplace la liste d'un menu déroulant dans `<body>` : elle survivrait à la feuille qui
	 * l'a ouverte. Avec les onglets, quitter l'en-tête la ferme avec sa section (`leaveSection()`).
	 */
	static closeDropdowns() {

		if(this.hasBar()) {
			this.closeHeaderDropdowns();
		}

	}

	static closeHeaderDropdowns() {

		qsa('body > header [data-dropdown-display]', button => Lime.Dropdown.close(button));

	}

	static setSection(section) {

		if(document.body.dataset.section !== section) {
			this.closeDropdowns();
		}

		document.body.dataset.template = document.body.dataset.template.replace(' structure-section-' + document.body.dataset.section, '');

		document.body.dataset.template += ' structure-section-'+ section;
		document.body.dataset.section = section;

		if(this.isCollective()) {
			this.markSection('.structure-bar .structure-nav-section[data-section="'+ section +'"], #structure-nav .structure-tabs[data-section="'+ section +'"]');
		}

	}

	static clearSection() {

		if(this.pendingSection !== null) {
			clearTimeout(this.pendingSection);
		}

	}

	/**
	 * Refermer la feuille quitte aussi l'univers qu'elle montrait : le jeton touché ensuite la rouvre sur
	 * le sien (`changeSection()`).
	 */
	static closePanel() {

		delete document.body.dataset.panel;

		this.closeSection();

		if(this.isCollective()) {
			this.markSection('.structure-bar .structure-nav-section[data-screen]');
		}

	}

	/**
	 * L'univers de l'écran, lu sur le jeton du gabarit comme le fait la navigation au clavier. Il n'y
	 * en a pas toujours un, l'accueil n'étant dans aucun univers.
	 */
	static getScreenSection() {

		// Même liste que `changeArrowSection()`, Paramètres compris.
		const sections = [];
		qsa('.structure-bar .structure-nav-section[data-section]', node => sections[sections.length] = node.dataset.section);

		return sections.find(section => document.body.dataset.template.includes('structure-'+ section));

	}

	static scrollBreadCrumbs(target, selected) {

		const subNavOffset = qs('#structure-breadcrumbs-section').getBoundingClientRect().width;

		target.style.paddingLeft = subNavOffset +'px';

		const subNavSelected = target.qs('.selected');

		if(subNavSelected) {

			const subNavBounding = subNavSelected.getBoundingClientRect();
			const breadcrumbsBounding = target.getBoundingClientRect();

			const subNavLeft = subNavBounding.left + target.scrollLeft;

			const leftTarget = subNavOffset + (breadcrumbsBounding.width - subNavOffset) / 2 - subNavBounding.width / 2;

			const scroll = Math.max(0, subNavLeft - leftTarget);

			target.scroll(scroll, 0);

		}

	}

	static changeLegalCountry(target) {

		const legalCountry = parseInt(target.value);

		const form = target.firstParent('form');

		form.qsa('[data-wrapper="hasVat"]', wrapper => legalCountry === MainPlace.FR ?
			wrapper.classList.remove('hide') :
			wrapper.classList.add('hide'));

	}

}
