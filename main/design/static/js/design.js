/**
 * Le sommaire de la page du design system marque la famille qu'on lit : celle qui croise une ligne de
 * lecture posée sous la barre collée en haut, et non le haut de l'écran, où la fin de la famille
 * précédente reste cachée sous la barre après un saut d'ancre.
 */
class DesignSummary {

	static observer = null;

	// La ligne de lecture, en part de la hauteur de l'écran depuis son haut.
	static LINE = 0.2;

	static start() {

		if(DesignSummary.observer !== null) {
			DesignSummary.observer.disconnect();
			DesignSummary.observer = null;
		}

		const summary = qs('#design-summary');

		if(summary === null) {
			return;
		}

		const families = Array.from(summary.qsa(':scope > .tab-panel > .design-family'));
		const read = new Set();

		DesignSummary.observer = new IntersectionObserver(entries => {

			entries.forEach(entry => entry.isIntersecting ? read.add(entry.target) : read.delete(entry.target));

			const current = families.find(family => read.has(family)) ?? DesignSummary.getAbove(families);

			summary.qsa(':scope > .tabs-item > .tab-item').forEach(item => item.classList.toggle('selected', item.dataset.family === current?.id));

		}, {rootMargin: `-${DesignSummary.LINE * 100}% 0px -${99 - DesignSummary.LINE * 100}% 0px`});

		families.forEach(family => DesignSummary.observer.observe(family));

	}

	/**
	 * Un changement d'ancre dans l'adresse lève un `popstate`, auquel `Lime.History` répond en rechargeant
	 * la page : le sommaire et les liens vers une fiche font donc défiler sans toucher à l'adresse.
	 */
	static go(item) {

		const target = qs('#'+ item.dataset.target);

		// Une section montrée seule n'a pas ses voisines : le lien mène alors à l'adresse de celle qu'il vise,
		// dans la même vue.
		if(target === null) {
			new Ajax.Navigation()
				.url(qs('#design-summary').dataset.sectionUrl + item.dataset.target.replace(/^design-/, ''))
				.fetch();
		} else {
			target.scrollIntoView({block: 'start'});
		}

	}

	/**
	 * Aucune famille ne croise la ligne : un saut l'a posée dans le blanc d'un filet, au-dessus de la
	 * première famille ou sous la dernière. La famille lue est alors la dernière commencée au-dessus
	 * de la ligne, la première en haut de page, aucune une fois la dernière finie.
	 */
	static getAbove(families) {

		const line = window.innerHeight * DesignSummary.LINE;
		const rects = families.map(family => family.getBoundingClientRect());
		const index = rects.findLastIndex(rect => rect.top <= line);

		if(index === -1) {
			return families[0];
		}

		if(index === families.length - 1 && rects[index].bottom < line) {
			return null;
		}

		return families[index];

	}

}

/**
 * La démonstration du repli (#design-vanish) : elle remet ses blocs, puis les retire comme ajax.js retire ceux
 * d'une réponse, ajaxVanish émis sur chacun dans l'ordre des instructions avant le premier retrait. Une case cachée ne
 * suffit pas ici : la copie est posée par MainJuiciness, à la place d'un nœud qui doit vraiment partir.
 */
class DesignVanish {

	static replay(button) {

		const stage = button.closest('.design-vanish-scene').qs('.design-vanish-stage');

		stage.dataset.markup ??= stage.innerHTML;
		stage.innerHTML = stage.dataset.markup;

		const nodes = Array.from(stage.qsa('[data-design-vanish]')).sort((a, b) => a.dataset.designVanish - b.dataset.designVanish);

		nodes.forEach(node => node.dispatchEvent(new CustomEvent('ajaxVanish', {bubbles: true})));
		nodes.forEach(node => node.remove());

	}

}

/**
 * La démonstration de util-sheet-beside-lg-up : une fenêtre de vente ouverte en vrai panneau, dont le bouton Panier
 * ouvre et ferme la feuille à côté, marqué btn-chosen tant qu'elle est ouverte.
 */
class DesignSheetBeside {

	static open() {

		const template = qs('#design-sheet-beside');

		Lime.Panel.render({
			id: 'panel-design-sheet-beside',
			title: template.dataset.title,
			body: template.innerHTML,
			attributes: {'data-panel-width': 'record'}
		});

	}

	static toggle(node) {

		const panel = node.closest('.panel');
		const sheet = panel.qs('.util-sheet-beside-lg-up');

		sheet.hidden = (sheet.hidden === false);
		panel.qs('[data-design-sheet-beside]').classList.toggle('btn-chosen', sheet.hidden === false);

	}

}

/**
 * La démonstration d'un en-tête de tableau collé dans un panneau : un vrai panneau, qui seul porte la hauteur de son
 * en-tête dans --mainSticky (lime.js, reboot.css).
 */
class DesignPanelSticky {

	static open() {

		const template = qs('#design-panel-sticky');

		Lime.Panel.render({
			id: 'panel-design-panel-sticky',
			title: template.dataset.title,
			body: template.innerHTML
		});

	}

}

document.addEventListener('navigation.wakeup', () => DesignSummary.start());

// Les liens des démonstrations n'ont pas de destination, et leur ancre partirait ailleurs : le gabarit
// pose `<base href>` sur l'hôte, où « # » mène à l'accueil, et un changement d'ancre recharge la page.
document.delegateEventListener('click', '#design-summary a[href^="#"]', e => e.preventDefault());

/**
 * La démonstration du pavé de saisie (`main\KeypadUi`) : la saisie du socle, sur les deux pavés de la page. OK et la
 * touche de la quatrième colonne n'y font rien, ce que fait la seconde étant au package (`pressSide()`).
 */
class DesignKeypad extends MainKeypad {

	static init(keypad) {

		this.listen(keypad);
		this.listenSheet(keypad);

		if(document.body.dataset.touch === 'yes') {
			keypad.qsa('.util-keypad-fields input', node => node.inputMode = 'none');
		}

	}

	// Le pavé de la case qui a le focus, où les touches écrivent : la page en montre deux
	static getCurrent() {
		return document.activeElement?.closest('.util-keypad') ?? null;
	}

}

/**
 * La démonstration de la feuille de modification rapide (`main\QuickSheetUi`) : la valeur touchée pose dans la page la
 * feuille de son modèle, qui s'ouvre à son rendu. OK la referme après la question de `quickConfirm`, sans rien envoyer.
 */
class DesignQuickSheet extends MainQuickSheet {

	static show(link) {
		document.body.renderAdjacentHTML('beforeend', qs('#'+ link.dataset.designQuickSheet).innerHTML);
	}

	static submit(e) {

		super.submit(e);

		if(e.defaultPrevented === false) {
			e.preventDefault();
			e.stopImmediatePropagation();
			this.close();
		}

	}

}

document.delegateEventListener('click', '[data-design-quick-sheet]', function() {
	DesignQuickSheet.show(this);
});

/**
 * La démonstration d'une liste rangée à la poignée (`\main\SortUi`) : le geste et les numéros du socle,
 * sans envoi, puisque la page n'a pas de route d'écriture.
 */
class DesignSort {

	static start(list) {
		MainSort.create(list, '[data-sort-id]', {
			onEnd: () => MainSort.renumber(list)
		});
	}

}
