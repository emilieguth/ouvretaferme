class SeriesSelector {

	static restoreFilter() {

		this.filter(true);

	}

	// `redrawn` dit que la liste vient d'être rendue par un geste, et non que la portée change au jeton.
	static filter(redrawn = false) {

		const bounds = this.getBounds();

		qsa('#series-selector-list .series-selector-cultivation', cultivation => this.follow(cultivation, redrawn, bounds));

		this.paintCounts();
		this.paintFilter();

		this.paintGroupsShown();

	}

	// Un geste sur le plan ne redessine que les cartes des séries qu'il touche : elles suivent la portée retenue.
	static followCards(cultivations) {

		const bounds = this.getBounds();

		cultivations.forEach(cultivation => qs('#series-selector-'+ cultivation, card => {
			this.follow(card, true, bounds);
			this.paintGroupOf(card);
		}));

		// Le geste a pu assoler une série jusqu'à son objectif, ou lui retirer de l'assolé : elle change de portée.
		this.paintCounts();

	}

	// Une carte se montre quand elle entre dans la portée retenue et répond à la loupe. Redessinée par un geste, la
	// carte retenue reste à l'écran, puisqu'elle porte la fiche de la série qu'on assole ; elle suit la portée et la
	// loupe dès qu'elle n'est plus retenue.
	static follow(card, redrawn, bounds = this.getBounds()) {

		if(
			(this.inScope(card, this.scope, bounds) && this.inSearch(card)) ||
			(redrawn && card.classList.contains('selected'))
		) {
			card.removeHide();
		} else {
			card.hide();
		}

	}

	// « À assoler » ne montre que les séries qui restent à assoler, dont l'implantation, le début de leur occupation
	// des planches, tombe dans la fenêtre de la frise ; « Toutes les séries » les montre toutes. Une série sans dates
	// ne s'assole pas, elle n'est que dans la seconde.
	static scope = 'window';
	static scopeStorage = 'series-selector-scope';

	static scopeTo(scope) {

		this.scope = scope;

		try {
			if(scope === 'all') {
				localStorage.setItem(this.scopeStorage, scope);
			} else {
				localStorage.removeItem(this.scopeStorage);
			}
		} catch(e) {
		}

		this.paintScope();
		this.filter();

	}

	static restoreScope() {

		try {
			this.scope = (localStorage.getItem(this.scopeStorage) === 'all') ? 'all' : 'window';
		} catch(e) {
		}

		this.paintScope();

	}

	static paintScope() {

		this.paintScopeItems(item => item.classList.toggle('selected', item.dataset.scope === this.scope));

		this.paintFilter();

	}

	// Les bornes de la fenêtre de la frise, en secondes comme les data-start des cartes, NULL quand rien ne borne
	static getBounds() {

		if(this.scope === 'all') {
			return null;
		}

		return this.getWindowBounds();

	}

	// Les bornes de la fenêtre de la frise, quelle que soit la portée retenue : le compte de « À assoler » les lit
	static getWindowBounds() {

		// En production, les scripts d'une page sont concaténés en un seul, et soilWindow.js y suit ce fichier : tant que
		// la fin du script n'est pas évaluée, sa classe est déclarée sans être initialisée, et même `typeof SeriesSoilWindow` lève,
		// ce qui arrêterait le script entier. Une frise sur l'axe continu dans la page dit que soilWindow.js est déjà évalué,
		// la page qui la rend le chargeant avec elle (`ZoneUi::getSoilBar()`).
		if(
			qs(':is(#zone-content, #zone-content-garden)[data-soil-axis="continuous"]') === null ||
			typeof SeriesSoilWindow === 'undefined'
		) {
			return null;
		}

		return SeriesSoilWindow.getBounds();

	}

	// Les deux portées comptent leurs cartes quelle que soit la portée retenue : « À assoler » dans la fenêtre de la
	// frise, « Toutes les séries » sans borne.
	static paintCounts() {

		const scopes = {window: 0, all: 0};
		const windowBounds = this.getWindowBounds();

		qsa('#series-selector-list .series-selector-cultivation', cultivation => {

			scopes.all++;

			if(this.inScope(cultivation, 'window', windowBounds)) {
				scopes.window++;
			}

		});

		this.paintScopeItems(item => item.qs('.util-counter').textContent = scopes[item.dataset.scope]);

	}

	// Une série assolée, que le serveur marque de data-placed (`SeriesUi::isSelectorPlaced()`), sort de « À assoler ».
	static inScope(card, scope, bounds) {

		if(scope === 'all') {
			return true;
		}

		if(card.dataset.placed !== undefined) {
			return false;
		}

		if(bounds === null) {
			return true;
		}

		const start = parseInt(card.dataset.start);

		return Number.isNaN(start) === false && start >= bounds[0] && start < bounds[1];

	}

	// Ce qu'on tape dans la loupe, réduit par UtilOmnibox.normalize() : le nom de la série et son espèce y répondent,
	// « poireau » trouvant une série qui n'a pas l'espèce dans son nom.
	static query = '';

	static inSearch(card) {

		if(this.query === '') {
			return true;
		}

		const name = card.qs('.series-selector-name')?.textContent ?? '';

		return UtilOmnibox.normalize(name +' '+ (card.dataset.plant ?? '')).includes(this.query);

	}

	static openSearch() {

		qs('#series-selector .series-selector-search-open', node => node.hide());
		qs('#series-selector-search', node => {
			node.removeHide();
			node.qs('input').focus();
		});

	}

	static search(value) {

		this.query = UtilOmnibox.normalize(value);
		this.filter();

		qs('#series-selector', node => node.scrollTop = 0);

	}

	// Le champ vide se replie en loupe quand on le quitte ; Échap le vide et le replie.
	static closeSearch() {

		qs('#series-selector-search', node => {
			node.hide();
			node.qs('input').value = '';
		});
		qs('#series-selector .series-selector-search-open', node => node.removeHide());

		if(this.query !== '') {
			this.search('');
		}

	}

	// La frise se repeint à chaque image d'un glisser : le bac suit quand elle s'arrête, et sous « Toutes les séries », recompte « À assoler ».
	static followWindow() {

		if(qs('#series-selector-list') === null) {
			return;
		}

		clearTimeout(this.windowTimeout);

		this.windowTimeout = setTimeout(() => this.filter(true), 150);

	}

	static release(card) {

		card.classList.remove('selected');

		this.follow(card, false);
		this.paintGroupOf(card);

	}

	// Le titre du groupe de la carte, seul : ses cartes vont jusqu'au titre suivant.
	static paintGroupOf(card) {

		let group = card.previousElementSibling;

		while(group !== null && group.classList.contains('series-selector-group') === false) {
			group = group.previousElementSibling;
		}

		if(group === null) {
			return;
		}

		let shown = 0;

		for(let node = group.nextElementSibling; node !== null && node.classList.contains('series-selector-group') === false; node = node.nextElementSibling) {

			if(node.classList.contains('hide') === false) {
				shown++;
			}

		}

		group.classList.toggle('hide', shown === 0);
		group.qs('.util-counter', counter => counter.textContent = shown);

	}

	static paintScopeItems(callback) {
		qs('#series-selector-filter', chip => Lime.Dropdown.getListFromButton(chip).qsa('.dropdown-item[data-scope]', callback));
	}

	// Le titre dit la portée retenue, sans son compte, que la liste porte.
	static paintFilter() {

		qs('#series-selector-filter', toggle => toggle.qsa('[data-scope]', title => title.hidden = (title.dataset.scope !== this.scope)));

	}

	static sortStorage = 'series-selector-sort';

	static sortMode = 'plant';
	static ranks = new Map();

	static sort(mode) {

		this.sortMode = mode;

		try {
			if(mode === 'start') {
				localStorage.setItem(this.sortStorage, mode);
			} else {
				localStorage.removeItem(this.sortStorage);
			}
		} catch(e) {
		}

		// L'espèce choisie se relâche avant que les têtes se redessinent, qui la marqueraient encore
		const hadPlant = (this.plant !== null);
		this.plant = null;

		this.paintSort();

		qs('#series-selector', node => node.scrollTop = 0);

		if(hadPlant) {
			SeriesResize.paintJumpers();
		}

	}

	// À chaque rendu de la liste : elle arrive dans l'ordre par espèce, sans titres.
	static restoreSort() {

		try {
			this.sortMode = (localStorage.getItem(this.sortStorage) === 'start') ? 'start' : 'plant';
		} catch(e) {
		}

		this.paintSort();

	}

	static paintSort() {

		const list = qs('#series-selector-list');

		if(list === null) {
			return;
		}

		const mode = this.sortMode;

		// La liste du titre passe sous body tant qu'elle est ouverte : elle se retrouve par son chevron.
		qs('#series-selector-sort', toggle => {

			Lime.Dropdown.getListFromButton(toggle).qsa('.dropdown-item', item => {

				item.classList.toggle('selected', item.dataset.sort === mode);

				if(item.dataset.sort === mode) {
					toggle.qs('.util-text-ellipsis').textContent = item.dataset.label;
				}

			});

		});

		const cards = [...list.qsa('.series-selector-cultivation')];

		// Une carte rendue seule après un geste arrive sans rang, le serveur n'ayant chargé que sa série : elle
		// reprend celui du dernier rendu de la liste entière, et une série neuve ferme son tri.
		cards.forEach(card => {
			if(card.dataset.rank === undefined) {
				card.dataset.rank = this.ranks.get(card.id) ?? Number.MAX_SAFE_INTEGER;
			} else {
				this.ranks.set(card.id, card.dataset.rank);
			}
		});

		// À semaine égale, l'ordre par espèce départage ; une carte sans implantation ferme la liste.
		const start = card => (card.dataset.startSort === '') ? Infinity : parseInt(card.dataset.startSort);
		const rank = card => parseInt(card.dataset.rank);

		cards.sort((a, b) => (mode === 'start' && start(a) !== start(b)) ? start(a) - start(b) : rank(a) - rank(b));

		list.qsa('.series-selector-group', node => node.remove());

		const plantCount = new Map();

		cards.forEach(card => plantCount.set(card.dataset.plant, (plantCount.get(card.dataset.plant) ?? 0) + 1));

		const fragment = document.createDocumentFragment();
		let previous = null;

		cards.forEach(card => {

			const key = (mode === 'start') ? card.dataset.startSort : card.dataset.plant;

			if(key !== previous) {
				fragment.append(mode === 'start' ? this.buildWeekGroup(list, key) : this.buildPlantGroup(list, card, plantCount.get(key)));
				previous = key;
			}

			fragment.append(card);

		});

		list.append(fragment);
		list.dataset.sort = mode;

		this.paintGroupsShown();

	}

	// La tête d'une espèce se touche : elle choisit l'espèce sans choisir de série, et le plan montre les sauts vers
	// ses planches hors de vue (SeriesResize.getJumperPlant()).
	static buildPlantGroup(list, card, count) {

		const group = document.createElement('div');
		const plant = card.dataset.plant;

		group.className = 'series-selector-group series-selector-group-plant';
		group.classList.toggle('selected', plant === this.plant);
		group.dataset.plant = plant;
		group.addEventListener('click', () => this.choosePlant(plant));

		const dot = document.createElement('span');

		dot.className = 'series-selector-dot';
		dot.style.backgroundColor = card.qs('.series-selector-dot')?.style.backgroundColor ?? '';

		const counter = document.createElement('span');

		counter.className = 'util-counter';
		counter.textContent = count;

		const jump = document.createElement('span');

		jump.className = 'series-selector-group-jump';
		jump.textContent = list.dataset.titlePlant;

		group.append(dot, this.buildGroupName(plant), counter, jump);

		return group;

	}

	// L'espèce choisie par sa tête, NULL sans espèce. Une série armée passe avant elle (SeriesResize.getJumperSeries()) :
	// choisir une espèce relâche la série, et armer une série oublie l'espèce (markSeries()).
	static plant = null;

	static choosePlant(plant) {

		const chosen = (this.plant === plant) ? null : plant;

		if(chosen !== null && SeriesPlace.series !== null) {
			this.deselect();
		}

		this.plant = chosen;
		this.paintPlant();

		if(chosen !== null) {
			SeriesPlace.closeDrawer();
		}

		SeriesResize.paintJumpers();

	}

	static paintPlant() {
		qsa('#series-selector-list .series-selector-group-plant', group => group.classList.toggle('selected', group.dataset.plant === this.plant));
	}

	static buildWeekGroup(list, key) {

		const group = document.createElement('div');

		group.className = 'series-selector-group';

		const value = parseInt(key);

		group.append(this.buildGroupName(key === '' ?
			list.dataset.titleNone :
			list.dataset.titleWeek.replace('{week}', value % 100).replace('{year}', Math.floor(value / 100))));

		return group;

	}

	static buildGroupName(text) {

		const name = document.createElement('span');

		name.className = 'series-selector-group-name';
		name.textContent = text;

		return name;

	}

	// Un titre se masque quand le filtre ne laisse aucune carte de son groupe.
	// Le compte d'une espèce est celui de ses cartes montrées.
	static paintGroupsShown() {

		let group = null;
		let shown = 0;

		const close = () => {
			if(group !== null) {
				group.classList.toggle('hide', shown === 0);
				group.qs('.util-counter', counter => counter.textContent = shown);
			}
		};

		qsa('#series-selector-list > *', node => {

			if(node.classList.contains('series-selector-group')) {
				close();
				group = node;
				shown = 0;
			} else if(node.classList.contains('hide') === false) {
				shown++;
			}

		});

		close();

	}

	static edit(cultivation) {

		SeriesScroll.rememberAll();
		SeriesHelper.learn();
		SeriesPlace.setSwitching(true);

		return new Ajax.Query()
			.url('/series/place:update?cultivation='+ cultivation +'&view='+ (qs('.garden-plot') === null ? 'plan' : 'garden') + SeriesPlace.filters() + SeriesUngroup.param() + SeriesPlace.scope() + SeriesPlace.structure() + SeriesPlace.axis())
			.method('get')
			.fetch()
			.then(() => {

				document.body.classList.add('bed-updating');

			})
			.finally(() => SeriesPlace.setSwitching(false));

	}

	static select(cultivation) {

		SeriesPlace.closeDrawer();

		const target = qs('#series-selector-'+ cultivation);

		if(
			target === null ||
			target.classList.contains('selected')
		) {
			return;
		}

		// Retenir une série, c'est vouloir l'assoler : le mode s'ouvre avec la fiche,
		// il n'y a plus de bouton pour le demander.
		this.edit(cultivation);

	}

	static markSeries(series) {

		this.plant = null;
		this.paintPlant();

		qsa('#series-selector-list .series-selector-cultivation.selected', node => {

			if(node.dataset.series !== String(series)) {
				this.release(node);
			}

		});

		qsa('#series-selector-list .series-selector-cultivation[data-series="'+ series +'"]', node => node.classList.add('selected'));

		qsa('#series-selector-list .series-selector-cultivation', node => {

			if(node.dataset.series !== String(series)) {
				node.qs('.place-context', fiche => fiche.remove());
			}

		});

	}

	static reveal(series) {

		this.markSeries(series);

		const card = qs('#series-selector-list .series-selector-cultivation[data-series="'+ series +'"]');

		if(card === null) {
			return;
		}

		const list = card.closest('#series-selector');

		if(list === null || list.scrollHeight <= list.clientHeight) {
			return;
		}

		const box = list.getBoundingClientRect();
		const rect = card.getBoundingClientRect();

		if(rect.top >= box.top && rect.bottom <= box.bottom) {
			return;
		}

		list.scrollTop += (rect.top - box.top) - (box.height - rect.height) / 2;

	}

	static deselect() {

		const view = SeriesPlace.holdView();

		SeriesResize.clearSelection();

		qsa('#zone-content .bed-item-grid.selected, #zone-content-garden .garden-col.selected', node => node.classList.remove('selected'));
		qsa('#series-selector-list .series-selector-cultivation.selected', node => this.release(node));
		qsa('#zone-selector .zone-count, #zone-selector .plot-count', node => node.innerHTML = '');
		qsa('#series-selector-list .series-selector-dates', node => node.remove());
		SeriesPanel.series = null;
		SeriesPanel.bed = null;
		qsa('.place-garden-block-placeholder, .place-grid-series-timeline-placeholder, .place-pose', node => node.remove());

		if(typeof SeriesPlacement !== 'undefined') {
			SeriesPlacement.clear();
		}

		qs('#zone-container', node => node.removeAttribute('data-series'));

		qsa('.place-context', node => node.remove());
		qsa('#place-search [name="series"]', node => node.remove());

		document.body.classList.remove('bed-updating');

		qs('#place-pose-bar', node => node.remove());
		document.body.style.removeProperty('--place-pose-height');

		this.plant = null;
		this.paintPlant();

		SeriesPlace.clearSearch();

		SeriesPlace.restoreView(view);

	}

	static storage = 'series-selector-closed';

	// Une classe sur body plutot que body:has(#series-selector:not(.hide)) en CSS :
	// Firefox reevaluait ce :has a chaque changement de classe hide n'importe ou
	// dans la page, en rebalayant tout le document. Mesure le 04/09/2026 sur gaec
	// du goupil : 6 ms par planche basculee, 3,1 s pour les 502 d'une selection.
	static syncShown() {

		// Au chargement complet, le script s'evalue dans head : pas encore de body.
		if(document.body === null) {
			return;
		}

		// Deux classes tenues ici plutot qu'un body:has(#series-selector) en CSS : un
		// :has ancre sur body se reevalue a chaque insertion dans la page.
		document.body.classList.toggle('series-selector-present', qs('#series-selector') !== null);
		document.body.classList.toggle('series-selector-shown', qs('#series-selector:not(.hide)') !== null);

	}

	static restore() {

		try {

			if(localStorage.getItem(this.storage) === '1') {

				qs('#series-selector', node => node.hide());

			}

		} catch(e) {
		}

		if(this.loadHidden) {
			this.loadHidden = false;
			qs('#series-selector', node => node.hide());
		}

		this.syncShown();

		// La loupe suit son champ : la liste rendue de nouveau l'apporte vide et repliée. UtilOmnibox ne se lit que sur
		// du texte tapé : restore() tourne au chargement de toute page qui déclare ce fichier, souvent avant omnibox.js
		const input = qs('#series-selector-search input');
		this.query = (input === null || input.value === '') ? '' : UtilOmnibox.normalize(input.value);

		this.restoreScope();
		this.restoreFilter();
		this.restoreSort();

	}

	// Le contenu du bac chargé sans l'ouvrir ($open à false, `SeriesPlace.selectorOpen`) : la réponse le pose visible,
	// restore() le cache aussitôt.
	static loadHidden = false;

	static show(open = true) {

		const node = qs('#series-selector');

		if(node === null) {
			return;
		}

		// Le contenu du bac n'est pas dans la page : il arrive au premier clic.
		if(node.dataset.structure !== undefined) {

			const url = '/series/selector:index?id='+ node.dataset.structure +'&season='+ node.dataset.season + (node.dataset.rotation ? '&rotation=1' : '');

			node.removeAttribute('data-structure');

			this.loadHidden = (open === false);

			return new Ajax.Query()
				.url(url)
				.method('get')
				.fetch()
				.then(() => this.show(open));

		}

		// Un bac fermé le reste, un bac ouvert aussi.
		if(open === false) {
			return;
		}

		try {
			localStorage.removeItem(this.storage);
		} catch(e) {
		}

		qs('#series-selector').removeHide();

		this.syncShown();

	}

	// Le clic sur une planche ouvre la fiche ET le mode Assoler, en une seule
	// requete : `place:update` redessine la carte et le plan. Rend FALSE quand il
	// n'y a pas de bac, l'appelant se rabat alors sur le panneau seul.
	static focusSeries(series, block = null) {

		const node = qs('#series-selector');
		const button = qs('#series-selector-button');

		// Le bac est utilisable s'il est deja ouvert, ou si son bouton est offert.
		// Tester le seul bouton echouait des l'ouverture : le CSS le masque alors.
		const usable = (
			node !== null &&
			(
				node.classList.contains('hide') === false ||
				(button !== null && button.offsetParent !== null)
			)
		);

		// Sans bac — sur petit écran — le mode s'ouvre quand même, depuis la série.
		// Le panneau d'assolement d'une série, lui, est déjà ce mode.
		if(usable === false) {

			if(qs('#place-update') === null) {
				this.placeInline(series, block ?? qs('.place-selected'));
			}

			return true;

		}

		const held = block ?? qs('.place-selected');

		const place = () => {

			const card = qs('#series-selector-list .series-selector-cultivation[data-series="'+ series +'"]');

			if(card === null) {
				return;
			}

			// Le plan est redessine : sans ce repere la planche qu'on vient de
			// designer perdrait sa selection au retour.
			SeriesResize.keep = SeriesResize.getKeep(held);

			const done = this.edit(card.id.replace('series-selector-', ''));

			if(done instanceof Promise) {

				done.then(() => {

					SeriesResize.restoreSelection(series);

					// La liste est longue : la carte de la serie designee vient sous
					// les yeux, sinon on ne sait pas ce qu'on vient d'ouvrir.
					this.reveal(series);

				});

			}

		};

		const shown = this.show(SeriesPlace.selectorOpen);

		if(shown instanceof Promise) {
			shown.then(place);
		} else {
			place();
		}

		return true;

	}

	static placeInline(series, held) {

		SeriesScroll.rememberAll();
		SeriesHelper.learn();
		SeriesPlace.setSwitching(true);

		SeriesResize.keep = SeriesResize.getKeep(held);

		new Ajax.Query()
			.url('/series/place:update?series='+ series
				+ '&inline=1'
				+ '&view='+ (qs('.garden-plot') === null ? 'plan' : 'garden')
				+ SeriesPlace.filters()
				+ SeriesUngroup.param()
				+ SeriesPlace.scope()
				+ SeriesPlace.structure()
				+ SeriesPlace.axis())
			.method('get')
			.fetch()
			.then(() => {

				document.body.classList.add('bed-updating');

				SeriesResize.restoreSelection(series);

			})
			.finally(() => SeriesPlace.setSwitching(false));

	}

	static close() {

		try {
			localStorage.setItem(this.storage, '1');
		} catch(e) {
		}

		this.deselect();

		qs('#series-selector').hide();

		this.syncShown();

	}

	static update(target) {

		new Ajax.Query()
			.url(qs('#contact-export-link').getAttribute('data-ajax'))
			.method('get')
			.fetch();

	}

}
document.addEventListener('navigation.wakeup', () => SeriesSelector.restore());
SeriesSelector.restore();

document.addEventListener('soilWindowPaint', () => SeriesSelector.followWindow());

document.delegateEventListener('input', '#series-selector-search input', function() {
	SeriesSelector.search(this.value);
});

// La croix du champ le vide sans événement input (`UtilOmnibox.clear()`)
document.delegateEventListener('omnibox', '#series-selector-search .util-omnibox', function() {
	SeriesSelector.search(this.qs('input').value);
});

document.delegateEventListener('focusout', '#series-selector-search input', function() {

	if(this.value === '') {
		SeriesSelector.closeSearch();
	}

});

document.delegateEventListener('keydown', '#series-selector-search input', function(e) {

	if(e.key === 'Escape') {
		SeriesSelector.closeSearch();
	}

});
