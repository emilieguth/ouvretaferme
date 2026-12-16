/**
 * La fenêtre de temps de la Liste et du Plan d'assolement sur l'axe continu (PlaceUi::setContinuous()).
 *
 * L'axe court sur trente-six mois, de janvier de l'année qui précède la saison à décembre de celle qui la suit, et
 * une carte en montre de trois à trente-six, douze tant que le membre n'a rien choisi. Faire défiler une carte fait
 * défiler les autres, et « Aujourd'hui » centre la fenêtre sur la date du jour. La frise de la barre (util-brush) montre
 * la fenêtre sur les trente-six mois : la glisser fait défiler les cartes, tirer un de ses bords change le nombre de mois
 * montrés, et ses chevrons d'année ouvrent la saison voisine aux mêmes dates. Le nombre de mois s'écrit sur l'adhésion du
 * membre une fois le geste fini (save()). L'onglet garde le premier mois montré : la Liste et le Plan rouverts reprennent
 * la fenêtre où on l'a laissée (remember()).
 *
 * Toutes les cartes ont la même largeur (la grille des cartes leur donne la même colonne) : la largeur d'un mois se
 * lit une fois, sur la première, à chaque changement de taille, et jamais carte par carte. Le défilement d'une carte
 * est recopié dans une seule image, sans relire aucune position, sur les seules cartes à l'écran ou près de l'être :
 * chaque carte défilée se repeint, et les 62 cartes d'une grosse structure prenaient 280 ms par image. Une carte qui
 * approche de l'écran reprend la position commune en y arrivant.
 *
 * Étirer la frise change la largeur des cartes, ce que rien ne rend gratuit : la largeur ne change qu'au mois entier,
 * par une seule écriture de --soil-span sur #zone-content dans une image, et seules les cartes proches de l'écran la
 * suivent (data-soil-far sur les autres, place.css). Mesures dans lot-4b/performance.md du chantier assolement-grille.
 *
 * Le Plan dessine le temps de haut en bas : chaque jardin y fait défiler ses mois en hauteur (scrollTop de
 * .garden-scroll), dans une fenêtre de la hauteur de douze mois, et la frise y règle la hauteur d'un mois par la même
 * variable. Rien d'autre ne change : les jardins défilent ensemble, sans relire aucune position (lot-5b).
 */
class SeriesSoilWindow {

	static MONTHS = 36;
	static MIN = 3;

	// Janvier de la saison, compté depuis janvier de l'année qui précède
	static JANUARY = 12;

	// Le nombre de mois montrés, et le premier, compté depuis janvier de l'année qui précède la saison
	static shown = 12;
	static first = 12;

	// La fenêtre ouverte sur un mois choisi par le serveur (data-soil-first, load()), que remember() ne garde pas
	static anchored = false;

	// Le nombre de mois à l'ouverture ou au dernier geste fini, et ceux que l'onglet a choisis, par structure : une page
	// demandée avant la réponse de save() les reprend, comme celle d'un visiteur ou de la démo, où rien ne s'écrit
	static saved = 12;
	static chosen = new Map();

	static width = 0;
	static painted = {from: null, shown: null, length: null};
	static gesture = null;
	static pointer = null;
	static brushFrame = null;

	static content = null;
	static stopped = null;
	static garden = false;
	static scrolls = '.plot-card-scroll';
	static month = 0;
	static label = 0;
	static pill = 0;
	static expected = null;
	static frame = null;
	static observer = null;
	static near = null;
	static close = null;
	static barObserver = null;
	static barHeight = null;
	static parsing = null;
	static revealer = null;
	static nearby = new Set();

	static find() {
		return qs(':is(#zone-content, #zone-content-garden)[data-soil-axis="continuous"]');
	}

	/**
	 * La Liste ou le Plan : le défileur de chaque carte, et l'axe sur lequel il fait défiler le temps.
	 */
	static use(content) {

		this.content = content;
		this.garden = (content.id === 'zone-content-garden');
		this.scrolls = this.garden ? '.garden-scroll' : '.plot-card-scroll';

	}

	/**
	 * Ce que les observateurs suivent pour un défileur, et le défileur d'un nœud suivi. Au Plan, une carte loin de l'écran
	 * ne met pas son défileur en page (content-visibility, placeGarden.css), et un défileur jamais mis en page n'est vu
	 * approcher qu'une fois à l'écran, une image trop tard pour y poser la fenêtre. La carte a toujours sa place sur la toile.
	 */
	static watched(scroll) {
		return this.garden ? scroll.closest('.garden-plot') : scroll;
	}

	static scrollOf(node) {
		return this.garden ? node.qs(this.scrolls) : node;
	}

	static position(scroll) {
		return this.garden ? scroll.scrollTop : scroll.scrollLeft;
	}

	static put(scroll, position) {
		if(this.garden) {
			scroll.scrollTop = position;
		} else {
			scroll.scrollLeft = position;
		}
	}

	static start() {

		const content = this.find();

		// La page est lue jusqu'au bout : open() ne suit plus le parseur
		const opened = (this.parsing !== null);

		if(opened) {
			this.parsing.disconnect();
			this.parsing = null;
		}

		if(content === null) {
			this.stop();
			return;
		}

		if(content === this.content) {

			// La Liste ouverte pendant la lecture (open()) n'a pas encore ses observateurs
			if(opened) {
				this.observe();
			}

			return;

		}

		// Une navigation qui n'a rendu que des erreurs laisse la page en place : la Liste et sa frise reprennent leur
		// fenêtre
		const stopped = this.stopped;
		this.stopped = null;

		if(content === stopped) {
			this.content = content;
			this.observe();
			return;
		}

		this.load(content);
		this.observe();

	}

	/**
	 * La page quitte la Liste ou le Plan. Une navigation ajax remplace aussi la barre, dont la nouvelle frise est rendue sur
	 * janvier de la saison : la page suivante ouvre la fenêtre comme un chargement complet (start()), au lieu de reprendre
	 * celle de l'ancienne sur une frise qui ne la montrait pas (retour 53 du chantier assolement-grille).
	 */
	static stop() {

		this.observer?.disconnect();
		this.near?.disconnect();
		this.close?.disconnect();
		this.revealer?.disconnect();
		this.barObserver?.disconnect();
		this.barHeight = null;
		qs('#place-jumpers', node => this.lift(node));
		this.nearby.clear();
		this.remember();
		this.stopped = this.content;
		this.content = null;

	}

	/**
	 * Le serveur appelle open() en tête de la Liste et du Plan (ZoneUi::getPlan(), PlaceGardenUi::getGarden()), pendant
	 * le chargement de la page. Le navigateur peint ce que le parseur a déjà lu sans attendre la fin de la lecture, et la
	 * Liste s'y montrait d'abord sur douze mois à partir de janvier de l'année d'avant, avant de sauter vers la fenêtre
	 * gardée (retour 40 du chantier assolement-grille). Le nombre de mois et le premier mois sont
	 * posés avant qu'aucune carte n'existe, puis, jusqu'à la fin de la lecture, la fenêtre est posée sur les cartes avant
	 * chaque image peinte (sync()). Une réponse ajax arrive entière : start() et restore() s'en chargent.
	 */
	static open() {

		const content = this.find();

		if(document.readyState !== 'loading' || content === null || content === this.content) {
			return;
		}

		// La largeur de l'écran relevée en tête de page (lime.js) précède la barre de défilement de la page, et n'est
		// reprise qu'à la fin du chargement : relevée ici, la colonne de la page a sa largeur avant la première carte
		calculateScreenWidth();

		this.load(content);

		// La Liste grandit à chaque carte lue : l'observateur est rappelé après la mise en page de l'image qui la montre et
		// avant sa peinture, quand une écriture de défilement ne remet plus rien en page
		this.parsing = new ResizeObserver(() => this.sync());
		this.parsing.observe(content);

	}

	/**
	 * Avant la peinture d'une image de la lecture, quand la Liste a grandi : la mesure, dès que la première carte porte
	 * sa colonne des planches (sans elle, la largeur d'un mois serait fausse), puis la fenêtre sur toutes les cartes lues
	 * (apply()). La mise en page de l'image est faite : ni la mesure ni le défilement n'en refont une. La mesure se refait
	 * à chaque image, car la largeur d'une carte peut encore changer pendant la lecture. Une carte lue en partie, sans
	 * défilement jusque-là, se reprend à l'image suivante.
	 */
	static sync() {

		const scroll = this.garden ? this.content : this.content.qs(this.scrolls);

		if(scroll === null || (this.garden === false && scroll.qs('.plot-card-axis > div:first-child') === null)) {
			return;
		}

		// La boîte de contenu de la première carte, en fractions de pixel comme celle que rend l'observateur ; le Plan
		// lit lui-même la largeur d'un jardin
		let width = 0;

		if(this.garden === false) {
			const style = getComputedStyle(scroll);
			width = scroll.getBoundingClientRect().width - ['borderLeftWidth', 'borderRightWidth', 'paddingLeft', 'paddingRight'].reduce((sum, property) => sum + parseFloat(style[property]), 0);
		}

		this.measure(scroll, {width});

	}

	/**
	 * Le serveur appelle bar() juste après la barre (ZoneUi::getSoilBar()), pendant le chargement : la frise, rendue sur
	 * janvier de la saison, reprend la fenêtre que les cartes montrent déjà, avant d'être peinte. Sans mesure,
	 * la première image la peindra par apply(). Après le chargement, c'est un rechargement sans navigation : rejoin().
	 */
	static bar() {

		if(document.readyState !== 'loading') {
			this.rejoin();
			return;
		}

		if(this.content === null || this.month === 0) {
			return;
		}

		this.paint();

	}

	/**
	 * Le geste d'un panneau peut redemander toute la page sous le panneau (ajaxReload(), task.v.php et place.v.php) : la
	 * réponse remplace la Liste et la barre sans navigation.sleep ni navigation.wakeup, et la fenêtre restait sur la Liste
	 * détachée, la frise et « Aujourd'hui » sans effet sur les cartes. La barre rendue appelle bar(), et la fenêtre passe
	 * sur la nouvelle Liste sans bouger. La nouvelle frise, rendue sur janvier de la saison, se repeint en entier.
	 * Une navigation a déjà lâché la Liste (stop()), et start() l'ouvre au réveil.
	 */
	static rejoin() {

		if(this.content === null || this.content.isConnected) {
			return;
		}

		const content = this.find();

		if(content === null) {
			this.stop();
			return;
		}

		// Comme dans load(), avant use()
		this.expected = null;
		this.use(content);
		this.painted = {from: null, shown: null, length: null};

		this.span();
		this.observe();

	}

	/**
	 * La largeur d'un mois, celle de la page quittée, s'oublie : le Plan défile de côté jusqu'à ses planches avant la
	 * première mesure, et follow() ne déplace la fenêtre qu'une fois le mois mesuré sur le nouvel axe.
	 */
	static load(content) {

		this.expected = null;
		this.month = 0;
		this.use(content);
		this.shown = this.pending() ?? parseInt(content.dataset.soilShown);
		this.saved = this.shown;

		// Le panneau de placement d'une série s'ouvre sur le mois où elle commence (PlaceLib::getSoilFirst()), sans
		// reprendre ni consommer la fenêtre que l'onglet garde pour la page d'assolement
		this.anchored = ('soilFirst' in content.dataset);
		this.first = this.anchored ? parseInt(content.dataset.soilFirst) : (this.kept() ?? this.remembered() ?? this.JANUARY);
		this.painted = {from: null, shown: null, length: null};

		this.span();

	}

	/**
	 * La réponse d'un geste peut remplacer la Liste (place.v.php remplace #zone-container) : la nouvelle reprend la
	 * fenêtre de l'ancienne, que la barre, hors du conteneur, montre déjà.
	 */
	static restore() {

		const content = this.find();

		if(content === null) {
			return;
		}

		// Appelée avant start(), au chargement de la page et à chaque navigation ajax (placeReadingArm(), place.js) : la
		// fenêtre n'est pas encore ouverte
		if(this.content === null) {
			this.start();
			return;
		}

		// Une autre Liste, rendue par la réponse d'un geste : ses cartes reçoivent la fenêtre ici même (apply()), et non à
		// l'image suivante par les observateurs, pour la même raison que les cartes rendues de nouveau ci-dessous
		if(content !== this.content) {
			this.use(content);
			this.span();
			this.observe();
			this.apply();
			return;
		}

		// Une carte rendue de nouveau par la réponse est un nœud neuf, qui prend la place de l'ancienne parmi les cartes
		// proches et reçoit la fenêtre ici même. Laissée à l'observateur, elle ne la recevait qu'à l'image suivante, et la
		// réponse mesurait entre-temps le jardin sur la fenêtre du serveur : SeriesResize.restoreSelection() recalait la
		// page sur un bloc décalé, et la page sautait d'autant une fois la fenêtre posée.
		const replaced = [...this.nearby].filter(scroll => scroll.isConnected === false);

		replaced.forEach(scroll => {

			this.nearby.delete(scroll);

			const host = document.getElementById(scroll.closest('[id]')?.id ?? '');
			const fresh = (host === null) ? null : (host.matches(this.scrolls) ? host : host.qs(this.scrolls));

			if(fresh !== null) {
				this.nearby.add(fresh);
			}

		});

		if(this.near !== null) {
			this.near.disconnect();
			this.content.qsa(this.scrolls, scroll => this.near.observe(this.watched(scroll)));
		}

		if(this.close !== null) {
			this.close.disconnect();
			this.content.qsa(this.scrolls, scroll => this.close.observe(this.watched(scroll)));
		}

		if(this.revealer !== null) {
			this.revealer.disconnect();
			this.content.qsa(this.scrolls, scroll => this.revealer.observe(scroll));
		}

		this.apply();

	}

	static observe() {

		this.observer?.disconnect();
		this.near?.disconnect();
		this.close?.disconnect();
		this.nearby.clear();

		// Au Plan, la fenêtre a la même taille dans tous les jardins, et un jardin replié par la recherche n'en a plus
		// aucune : elle se lit sur le Plan lui-même
		const scroll = this.garden ? this.content : this.content.qs(this.scrolls);

		if(scroll === null) {
			return;
		}

		// Une hauteur d'écran de marge au-dessus et au-dessous : la carte est calée avant d'apparaître
		this.near = new IntersectionObserver(entries => entries.forEach(entry => {

			const scroll = this.scrollOf(entry.target);

			if(entry.isIntersecting === false) {
				this.nearby.delete(scroll);
				return;
			}

			this.nearby.add(scroll);

			if(this.expected !== null && this.position(scroll) !== this.expected) {
				this.put(scroll, this.expected);
			}

		}), {rootMargin: '100% 0px'});

		this.content.qsa(this.scrolls, node => this.near.observe(this.watched(node)));

		// Plus près encore, un quart d'écran : la carte prend la largeur commune, puis la position qui va avec. Les autres
		// gardent celle de douze mois, et un mois franchi par la frise ne les remet pas en page (place.css)
		this.close = new IntersectionObserver(entries => entries.forEach(entry => {

			const scroll = this.scrollOf(entry.target);

			if(entry.isIntersecting === false) {
				scroll.dataset.soilFar = '';
				return;
			}

			if('soilFar' in scroll.dataset) {

				delete scroll.dataset.soilFar;

				if(this.expected !== null) {
					this.put(scroll, this.expected);
				}

			}

		}), {rootMargin: '25% 0px'});

		this.content.qsa(this.scrolls, node => this.close.observe(this.watched(node)));

		// Au Plan, une carte que l'observateur `near` n'a pas vue approcher, après un saut, un zoom ou un retour à la
		// position de la page, reçoit la fenêtre dès sa première mise en page, avant d'être peinte : l'observateur `near` ne
		// la poserait qu'après la première image. Un défileur jamais mis en page (content-visibility, placeGarden.css) n'a
		// pas de taille, et l'observateur ne le rappelle qu'à ce moment-là.
		this.revealer?.disconnect();
		this.revealer = null;

		if(this.garden) {

			this.revealer = new ResizeObserver(entries => {

				const late = entries
					.filter(entry => entry.contentRect.height > 0 && this.expected !== null && this.position(entry.target) !== this.expected)
					.map(entry => entry.target);

				late.forEach(scroll => this.put(scroll, this.expected));

			});

			this.content.qsa(this.scrolls, scroll => this.revealer.observe(scroll));

		}

		// Les sauts vers une série, collés au bas de l'écran, montent au-dessus de la barre (place.css, lift())
		this.barObserver?.disconnect();

		const bar = qs('#zone-soil-bar');

		if(bar !== null) {
			this.barObserver = new ResizeObserver(entries => {
				this.barHeight = entries[0].borderBoxSize[0].blockSize;
				qs('#place-jumpers', node => this.lift(node));
			});
			this.barObserver.observe(bar);
		}

		// Appelé une première fois dès la première mise en page, puis à chaque changement de largeur
		this.observer = new ResizeObserver(entries => this.measure(scroll, entries[0].contentRect));
		this.observer.observe(scroll);

	}

	/**
	 * La hauteur de la barre, posée sur les sauts vers une série (SeriesResize, place.js) et non sur la racine : une
	 * variable écrite sur la racine est héritée par chaque nœud de la page, et le premier rappel de l'observateur la
	 * posait juste avant la mesure de la fenêtre, qui payait alors le recalcul de style et la mise en page de toute la
	 * Liste avant la première image (mesures dans lot-37/plan.md du chantier assolement-grille).
	 */
	static lift(node) {

		if(this.barHeight === null) {
			node.style.removeProperty('--zone-soil-bar-height');
		} else {
			node.style.setProperty('--zone-soil-bar-height', this.barHeight +'px');
		}

		// Centrés sur la barre quand elle est là (place.css, .place-jump-bar)
		node.classList.toggle('place-jump-bar', this.barHeight !== null);

	}

	static measure(scroll, rect) {

		// Au Plan, la fenêtre est la hauteur de douze mois sous la tête des colonnes (placeGarden.css), et la pastille
		// d'une année y demande son écart collé sous la tête et sa hauteur, lus sur un jardin ouvert
		if(this.garden) {

			this.width = parseFloat(getComputedStyle(scroll).getPropertyValue('--garden-window'));
			this.label = 0;

			const pill = scroll.qs('.garden-plot:not(.place-fold-search, .garden-plot-outside) .soil-year > span');
			this.pill = (pill === null) ? 0 : parseFloat(getComputedStyle(pill).top) - pill.closest('.garden-plot').qs('.garden-col-head').offsetHeight + pill.offsetHeight;

			this.density();
			this.apply();
			return;

		}

		this.width = rect.width;
		this.label = scroll.qs('.plot-card-axis > div:first-child')?.offsetWidth ?? 0;

		// La place que la pastille d'une année demande au bord de la piste : son décalage collé, au-delà de la colonne
		// des planches, et sa largeur, les mêmes pour les trois années
		const pill = scroll.qs('.soil-year > span');
		this.pill = (pill === null) ? 0 : parseFloat(getComputedStyle(pill).left) - this.label + pill.offsetWidth;

		this.density();
		this.apply();

	}

	/**
	 * La largeur d'un mois, sans rien relire : celle de la carte et de sa colonne des planches, relevées par
	 * l'observateur, ne changent pas quand le nombre de mois change.
	 */
	static density() {

		this.month = Math.max(0, (this.width - this.label) / this.shown);

		// Les traits des semaines et le nom des mois suivent la place d'un mois (place.css, placeGarden.css) : au Plan, le
		// nom d'un mois se lit à partir de 14 px de haut, et en dessous celui du premier mois de chaque trimestre
		const weeks = (this.month >= 64) ? 'all' : ((this.month >= 24) ? 'five' : 'decade');
		const months = this.garden ?
			((this.month >= 14) ? 'long' : 'quarter') :
			((this.month >= 40) ? 'long' : ((this.month >= 12) ? 'short' : 'quarter'));

		if(this.content.dataset.soilWeeks !== weeks) {
			this.content.dataset.soilWeeks = weeks;
		}

		if(this.content.dataset.soilMonths !== months) {
			this.content.dataset.soilMonths = months;
		}

	}

	static clamp(first) {
		return Math.max(0, Math.min(this.MONTHS - this.shown, first));
	}

	static span() {
		this.content.style.setProperty('--soil-span', this.MONTHS / this.shown);
	}

	/**
	 * Ce sous quoi l'onglet garde la fenêtre de la structure. Le stockage peut manquer (navigation privée, cookies refusés)
	 * ou porter n'importe quoi.
	 */
	static storageKey() {

		const structure = qs('#zone-container[data-structure]')?.dataset.structure ?? '';

		return /^[0-9]+$/.test(structure) ? 'soil-window-'+ structure : null;

	}

	// Le premier mois de la fenêtre, gardé le temps d'ouvrir la saison voisine : un onglet, une seule lecture, et pour
	// cette saison seule, une autre ouverture de la Liste reprenant la fenêtre gardée par remember()
	static keep(season, first) {

		const key = this.storageKey();

		try {
			key === null || sessionStorage.setItem(key +'-first', season +':'+ Math.max(0, Math.min(this.MONTHS - this.shown, first)));
		} catch(e) {
		}

	}

	static kept() {

		const key = this.storageKey();

		if(key === null) {
			return null;
		}

		let stored = null;

		try {
			stored = sessionStorage.getItem(key +'-first');
			sessionStorage.removeItem(key +'-first');
		} catch(e) {
			return null;
		}

		const match = /^([0-9]{4}):([0-9]+(\.[0-9]+)?)$/.exec(stored ?? '');

		if(match === null || match[1] !== this.content.dataset.season) {
			return null;
		}

		const first = parseFloat(match[2]);

		return (first <= this.MONTHS - this.shown) ? first : null;

	}

	/**
	 * Le premier mois montré, gardé par l'onglet en quittant la Liste ou le Plan, avec sa saison : il ne vaut que pour
	 * elle, et une autre saison choisie s'ouvre sur son propre janvier (load()). Il n'est écrit qu'au départ de la page,
	 * rien pendant le défilement.
	 */
	static remember() {

		const key = this.storageKey();

		if(key === null || this.content === null || this.anchored) {
			return;
		}

		try {
			sessionStorage.setItem(key +'-at', this.content.dataset.season +':'+ String(Math.round(this.clamp(this.first) * 1000) / 1000));
		} catch(e) {
		}

	}

	static remembered() {

		const key = this.storageKey();

		if(key === null) {
			return null;
		}

		let stored = null;

		try {
			stored = sessionStorage.getItem(key +'-at');
		} catch(e) {
			return null;
		}

		const match = /^([0-9]{4}):([0-9]+(\.[0-9]+)?)$/.exec(stored ?? '');

		if(match === null || match[1] !== this.content.dataset.season) {
			return null;
		}

		const first = parseFloat(match[2]);

		// Borné par la plus petite fenêtre et non par `shown`, comme kept() : une largeur changée depuis dans un autre
		// onglet garde la position, que clamp() ramène en bout d'axe
		return (first <= this.MONTHS - this.MIN) ? first : null;

	}

	/**
	 * La taille choisie dans cet onglet, quand la page porte encore une taille que ce choix a remplacée : rendue avant
	 * l'écriture, ou pour un visiteur et en démo, où rien ne s'écrit. Une fois l'écriture faite, une seule page la reprend,
	 * qui a pu être demandée avant : les suivantes disent la taille de l'adhésion, qu'un autre appareil a pu changer.
	 */
	static pending() {

		const key = this.storageKey();
		const chosen = this.chosen.get(key);

		const replaced = (chosen?.replaced.has(parseInt(this.content.dataset.soilShown)) === true);

		if(replaced === false || chosen.written) {
			this.chosen.delete(key);
		}

		return replaced ? chosen.shown : null;

	}

	/**
	 * Le geste fini, le nombre de mois s'écrit sur l'adhésion s'il a changé : rien ne part pendant un glissé, ni à chaque
	 * répétition d'une flèche tenue.
	 */
	static save() {

		if(this.content === null || this.gesture !== null || this.shown === this.saved) {
			return;
		}

		const key = this.storageKey();
		const previous = this.chosen.get(key);
		const replaced = new Set(previous?.replaced).add(previous?.shown ?? parseInt(this.content.dataset.soilShown));
		replaced.delete(this.shown);

		const chosen = {shown: this.shown, replaced: replaced, written: false};

		this.saved = this.shown;
		this.chosen.set(key, chosen);

		const member = this.content.dataset.soilMember;

		if(member === undefined) {
			return;
		}

		new Ajax.Query()
			.url('/structure/member:doUpdateSoilMonths')
			.method('post')
			.body({
				id: member,
				viewSoilMonths: this.shown
			})
			.fetch()
			.then(() => chosen.written = true);

	}

	/**
	 * Montre `shown` mois à partir de `first`. Au mois franchi seulement, une écriture de --soil-span, puis la
	 * densité des numéros et la position des cartes proches.
	 */
	static resize(shown, first) {

		shown = Math.max(this.MIN, Math.min(this.MONTHS, Math.round(shown)));

		if(shown !== this.shown) {
			this.shown = shown;
			this.span();
			this.density();
		}

		this.first = first;
		this.apply();

	}

	/**
	 * Pose la fenêtre sur les cartes, sans lire la position d'aucune : toutes avant le premier relevé des observateurs,
	 * sauf au Plan celles qui sont loin de l'écran, puis celles qui en sont près.
	 */
	static apply() {

		if(this.content === null || this.month === 0) {
			return;
		}

		this.first = this.clamp(this.first);

		const left = Math.round(this.first * this.month);

		this.expected = left;

		// Avant le premier relevé de l'observateur, toutes les cartes ; ensuite celles qui sont près de l'écran. Au Plan, un
		// défilement posé sur une carte que le navigateur ne montre pas la met en page (content-visibility, placeGarden.css) :
		// la toile dit lesquelles sont près sans en mettre aucune en page, et les autres reçoivent la fenêtre en approchant
		// (`near`) ou à leur première mise en page (`revealer`). Une carte toujours montrée, hors-jardin ou repliée, la reçoit ici.
		if(this.nearby.size === 0) {

			const near = this.garden ? SeriesGardenCanvas.near() : null;

			this.content.qsa(this.scrolls, scroll => {

				if(near === null || near.has(scroll.closest('.garden-plot')) || scroll.checkVisibility({contentVisibilityAuto: true})) {
					this.put(scroll, left);
				}

			});

		} else {
			this.nearby.forEach(scroll => this.put(scroll, left));
		}

		this.paint();

	}

	/**
	 * Une carte défile sous le doigt, la molette ou le glisser d'une série : les autres la suivent à l'image suivante.
	 * Le défilement que apply() vient de poser revient ici sur chaque carte, et s'arrête sur `expected`.
	 */
	static follow(scroll) {

		// Au Plan, un jardin défile aussi de côté entre ses planches : sa position dans le temps n'a pas bougé, et rien ne
		// suit
		const left = this.position(scroll);

		if(this.expected !== null && Math.abs(left - this.expected) < 1) {
			return;
		}

		// Une carte que la recherche replie ou masque ramène son défilement à ce qu'elle peut encore montrer : ce n'est
		// pas un geste, la fenêtre ne bouge pas, et la carte reprend la position commune en revenant à l'écran
		const end = this.garden ? scroll.scrollHeight - scroll.clientHeight : scroll.scrollWidth - scroll.clientWidth;

		if(this.expected !== null && left < this.expected && left >= end - 1) {
			return;
		}

		this.expected = left;

		if(this.month > 0) {
			this.first = this.clamp(left / this.month);
		}

		if(this.frame !== null) {
			cancelAnimationFrame(this.frame);
		}

		this.frame = requestAnimationFrame(() => {

			this.frame = null;

			this.nearby.forEach(other => {
				if(other !== scroll && other.isConnected) {
					this.put(other, left);
				}
			});

			this.paint();

		});

	}

	static today() {

		const season = parseInt(this.content.dataset.season);
		const now = new Date();
		const days = new Date(now.getFullYear(), now.getMonth() + 1, 0).getDate();

		const month = (now.getFullYear() - season + 1) * 12 + now.getMonth() + (now.getDate() - 1) / days;

		this.first = month - this.shown / 2;

		this.apply();

	}

	static paint() {

		const bar = qs('#zone-soil-bar');

		if(bar === null || this.content === null) {
			return;
		}

		this.paintBrush(bar, window.seriesSoilLabels);
		this.paintYears();

		document.dispatchEvent(new CustomEvent('soilWindowPaint'));

	}

	/**
	 * Le début et la fin de la fenêtre, en secondes, comptés comme today() : un mois entamé l'est au prorata de ses jours.
	 */
	static getBounds() {

		if(this.content === null) {
			return null;
		}

		const season = parseInt(this.content.dataset.season);

		const toSeconds = month => {

			const whole = Math.floor(month);
			const year = season - 1 + Math.floor(whole / 12);
			const index = ((whole % 12) + 12) % 12;
			const days = new Date(year, index + 1, 0).getDate();

			return new Date(year, index, 1 + (month - whole) * days).getTime() / 1000;

		};

		return [toSeconds(this.first), toSeconds(this.first + this.shown)];

	}

	/**
	 * L'année qui sort, à gauche dans la Liste et en haut dans le Plan, garde sa pastille entière tant qu'il lui reste la
	 * place de la montrer, puis l'efface (place.css, data-soil-year-cut) : collée, elle glissait sous la colonne des
	 * planches et se lisait « 025 ». Une écriture au seul passage du seuil.
	 */
	static paintYears() {

		// Le nombre d'années effacées en tête : celles que la fenêtre a passées, et celle qui sort sans la place de sa
		// pastille
		// Les mois de l'axe suivent les jours, la fenêtre compte des mois égaux : une année bissextile déplace sa fin
		// d'au plus 0,022 mois, que la marge couvre
		const year = Math.floor(this.first / 12);
		const left = (12 * (year + 1) - this.first - 0.03) * this.month;
		const hidden = Math.min(2, year + ((left < this.pill) ? 1 : 0));
		const cut = (hidden > 0) ? String(hidden) : undefined;

		if(this.content.dataset.soilYearCut !== cut) {
			if(cut === undefined) {
				delete this.content.dataset.soilYearCut;
			} else {
				this.content.dataset.soilYearCut = cut;
			}
		}

	}

	/**
	 * La fenêtre de la frise, par les deux variables de sa racine, et sa longueur par son nœud de texte : rien ne
	 * s'écrit qui ne change.
	 */
	static paintBrush(bar, labels) {

		const brush = bar.qs('.util-brush');

		if(brush === null) {
			return;
		}

		const from = String(Math.round(this.first * 1000) / 1000);
		const shown = String(this.shown);

		if(this.painted.from !== from || this.painted.shown !== shown) {
			brush.style.setProperty('--util-brush-from', from);
			brush.style.setProperty('--util-brush-shown', shown);
			this.painted.from = from;
			this.painted.shown = shown;
		}

		if(labels !== undefined && this.painted.length !== shown) {

			const length = brush.qs('.util-brush-length');

			if(length !== null) {

				const text = labels.length.replace('{value}', shown);

				if(length.firstChild instanceof Text && length.childNodes.length === 1) {
					length.firstChild.data = text;
				} else {
					length.textContent = text;
				}

			}

			this.painted.length = shown;

		}

	}

	/**
	 * Le geste sur la frise commence : la piste se mesure ici, une fois, et plus dans la boucle. Un bord tire la
	 * fenêtre, la fenêtre se glisse là où on l'a prise, et ailleurs sur la piste elle vient se centrer sous le pointeur.
	 */
	static grab(e, track) {

		// Un second doigt posé pendant un geste ne le reprend pas
		if(this.content === null || this.month === 0 || this.gesture !== null) {
			return;
		}

		const box = track.getBoundingClientRect();
		const edge = e.target.closest('.util-brush-edge');
		const at = (e.clientX - box.left) / box.width * this.MONTHS;

		let mode = 'move';
		let offset = this.shown / 2;

		if(edge !== null) {
			mode = edge.classList.contains('util-brush-start') ? 'start' : 'end';
			track.closest('.util-brush').dataset.brushActive = '';
		} else if(e.target.closest('.util-brush-window') !== null) {
			offset = at - this.first;
		}

		this.gesture = {mode, offset, at, left: box.left, width: box.width, end: this.first + this.shown, shown: this.shown, track, id: e.pointerId};

		// Le pointeur capturé ne quitte plus la piste : ses mouvements s'écoutent sur elle, le temps du geste
		track.setPointerCapture(e.pointerId);
		track.addEventListener('pointermove', this.moved);
		track.addEventListener('pointerup', this.released);
		track.addEventListener('pointercancel', this.released);
		track.addEventListener('lostpointercapture', this.released);

		if(mode === 'move') {
			this.drag(e.clientX);
		}

	}

	static moved = e => SeriesSoilWindow.drag(e.clientX);
	static released = () => SeriesSoilWindow.release();

	/**
	 * Le pointeur bouge : sa position est gardée, et la fenêtre suit à l'image suivante, une fois par image.
	 */
	static drag(x) {

		if(this.gesture === null) {
			return;
		}

		this.pointer = x;

		if(this.brushFrame !== null) {
			return;
		}

		this.brushFrame = requestAnimationFrame(() => {

			this.brushFrame = null;

			const gesture = this.gesture;

			if(gesture === null) {
				return;
			}

			const at = (this.pointer - gesture.left) / gesture.width * this.MONTHS;

			// Un bord se tire du chemin parcouru depuis la prise, et non de la position du pointeur : la poignée est hors
			// de la fenêtre, et une fenêtre étroite est dessinée plus large que ses mois
			const moved = at - gesture.at;

			switch(gesture.mode) {

				case 'move' :
					this.first = Math.max(0, Math.min(this.MONTHS, at)) - gesture.offset;
					this.apply();
					break;

				case 'end' : {
					const shown = Math.min(Math.round(gesture.shown + moved), Math.floor(this.MONTHS - this.first + 0.000001));
					this.resize(shown, this.first);
					break;
				}

				case 'start' : {
					const shown = Math.max(this.MIN, Math.min(this.MONTHS, Math.round(gesture.shown - moved), Math.floor(gesture.end + 0.000001)));
					this.resize(shown, gesture.end - shown);
					break;
				}

			}

		});

	}

	static release() {

		if(this.gesture === null) {
			return;
		}

		const gesture = this.gesture;
		this.gesture = null;

		gesture.track.removeEventListener('pointermove', this.moved);
		gesture.track.removeEventListener('pointerup', this.released);
		gesture.track.removeEventListener('pointercancel', this.released);
		gesture.track.removeEventListener('lostpointercapture', this.released);

		const brush = gesture.track.closest('.util-brush');

		if(brush !== null && 'brushActive' in brush.dataset) {
			delete brush.dataset.brushActive;
		}

		if(gesture.track.hasPointerCapture(gesture.id)) {
			gesture.track.releasePointerCapture(gesture.id);
		}

	}

	/**
	 * Au clavier, une flèche glisse la fenêtre d'un mois, ou avance et recule d'un mois le bord qui a le focus.
	 */
	static press(e, target) {

		const direction = (e.key === 'ArrowRight') ? 1 : ((e.key === 'ArrowLeft') ? -1 : 0);

		if(direction === 0 || this.content === null) {
			return;
		}

		e.preventDefault();

		const first = Math.round(this.first);
		const shown = this.shown;

		if(target.classList.contains('util-brush-start')) {
			const next = Math.max(0, Math.min(first + shown - this.MIN, first + direction));
			this.resize(first + shown - next, next);
		} else if(target.classList.contains('util-brush-end')) {
			this.resize(Math.min(this.MONTHS - first, shown + direction), first);
		} else {
			this.first = first + direction;
			this.apply();
		}

	}

}

// En capture : l'événement scroll ne remonte pas
document.addEventListener('scroll', function(e) {

	if(
		SeriesSoilWindow.content === null ||
		(e.target instanceof Element) === false ||
		e.target.matches(SeriesSoilWindow.scrolls) === false ||
		SeriesSoilWindow.content.contains(e.target) === false
	) {
		return;
	}

	SeriesSoilWindow.follow(e.target);

}, {capture: true, passive: true});

// Un chevron d'année ouvre la Liste sur la saison voisine : la fenêtre y garde ses dates, à douze mois de là sur l'axe
// de la nouvelle saison, et la nouvelle page la reprend dans start(). Un clic qui ouvre un autre onglet ne garde rien.
document.delegateEventListener('click', '#zone-soil-bar [data-soil-year]', function(e) {

	if(e.ctrlKey || e.metaKey || e.shiftKey || this.inert) {
		return;
	}

	const direction = parseInt(this.dataset.soilYear);

	SeriesSoilWindow.keep(parseInt(SeriesSoilWindow.content.dataset.season) + direction, SeriesSoilWindow.first - direction * 12);

});

document.delegateEventListener('click', '#zone-soil-bar [data-soil-today]', function() {
	SeriesSoilWindow.today();
});

document.delegateEventListener('pointerdown', '#zone-soil-bar .util-brush-track', function(e) {

	if(e.button !== 0) {
		return;
	}

	SeriesSoilWindow.grab(e, this);

});

document.delegateEventListener('keydown', '#zone-soil-bar :is(.util-brush-window, .util-brush-edge)', function(e) {

	// Le bord a le focus dans la fenêtre : la flèche qui lui revient ne la glisse pas en plus
	if(e.target !== this) {
		return;
	}

	SeriesSoilWindow.press(e, this);

});

// Écoutés à la remontée, après release() que la piste joue au lâcher. Une flèche tenue finit quand on la relâche, ou quand
// le bord perd le focus avant
['pointerup', 'pointercancel', 'keyup', 'focusout'].forEach(type => {
	document.delegateEventListener(type, '#zone-soil-bar .util-brush-track', () => SeriesSoilWindow.save(), {capture: false});
});

document.addEventListener('navigation.sleep', () => SeriesSoilWindow.stop());
// Une page quittée sans navigation ajax (rechargement, lien hors de l'application) ne passe pas par stop()
window.addEventListener('pagehide', () => SeriesSoilWindow.remember());
document.addEventListener('navigation.wakeup', () => SeriesSoilWindow.start());

if(document.readyState !== 'loading') {
	SeriesSoilWindow.start();
}
