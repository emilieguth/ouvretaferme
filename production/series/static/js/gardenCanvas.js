/**
 * La toile du Plan de l'assolement : chaque carte de jardin y a sa place en x/y, commune à la structure, une par mode
 * d'affichage (Large, Dense), en px de la toile à 100 % (map\Plot.gardenLargeX et suivantes). La police de la page
 * change avec la largeur de l'écran (12 px à 360, 13 à 1199, 15 au-delà), et la carte avec elle : la place s'écrit
 * pour une police de 16 px, et se lit à la police de l'écran (unit()). Posées sur un écran, les cartes ne se
 * chevauchent pas sur un autre.
 *
 * Une carte sans place se range à la suite, ligne après ligne sur une toile de départ de 900 px, dans l'ordre de la
 * liste : deux cartes Dense de 13 planches y tiennent côte à côte à 1199 px. Quand le mode a déjà des places, une
 * carte qui n'en a pas (un jardin créé depuis) se range sous la plus basse. La plus haute et la plus à gauche des cartes posées
 * reviennent au coin de la toile : une parcelle choisie seule ne laisse pas la place des autres vide.
 *
 * Le premier geste d'un mode écrit la place de toutes les cartes affichées, celles qu'on glisse comprises : aucune ne
 * saute ensuite quand la suivante prend sa place. Les gestes suivants n'écrivent que les cartes glissées, une seule ou
 * toutes celles qu'on a choisies, et celles qu'elles écartent (separate()).
 *
 * La toile se verrouille, par défaut et pour l'appareil : déverrouillée, les blocs ne répondent plus, et la carte se
 * glisse de partout. Elle ne se glisse jamais sans le droit de gérer la structure, ni au téléphone, ni pendant qu'on
 * assole.
 *
 * Le zoom est une échelle de la toile entière (transform), gardée par l'appareil pour la structure : les mesures du
 * Plan (soilWindow.js) lisent des tailles de mise en page, que l'échelle ne change pas. Au téléphone, la toile se
 * réduit à la largeur de l'écran à l'ouverture.
 */
class SeriesGardenCanvas {

	static WIDTH = 900;
	static GAP = 24;
	static ZOOMS = [25, 33, 50, 67, 80, 100, 125, 150];
	// Au téléphone, plus bas, rien ne se lit : la toile ajustée s'arrête là et défile de côté
	static ZOOM_PHONE = 50;
	// Un palier attend que l'écart des deux doigts soit multiplié ou divisé par ce rapport depuis le palier précédent : un
	// doigt qui tremble autour d'un seuil ne fait pas rebondir le zoom
	static PINCH = 1.2;

	// Au-delà du téléphone, où le mode Organiser l'espace s'ouvre (canArrange())
	static WIDE_MEDIA = '(min-width: 576px)';

	// Les bornes des colonnes (production/map/map.yml) : une place au-delà serait refusée par le serveur
	static MAX_X = 40000;
	static MAX_Y = 1000000;

	// Ce qui répond au clic dans une carte, et que la main qui fait glisser le plan laisse donc au clic. Le cadre
	// « + Ajouter » d'une planche, la tête d'une planche hors de son nom et un bloc hors d'Assoler n'en sont pas : à la
	// souris, seule à faire glisser le plan, ils ne répondent qu'au clic, que le glisser avale (click()), et ils couvrent
	// presque toute la carte, d'où le plan ne se déplacerait plus. Un bloc qui se glisse lui-même est refusé à part
	// (panRefused()).
	static PAN_IGNORE = 'a:not(.place-pose), button, input, select, textarea, label, [onclick], [data-dropdown], .garden-col[data-hide="1"]:not(.place-hidden-unfolded), .plot-folded, .place-handle';

	static content = null;
	static zoom = 100;
	static offset = {x: 0, y: 0};
	static pushed = new Set();
	static drag = null;
	// Les cartes choisies d'un clic en mode Organiser, qui se glissent ensemble
	static selected = new Set();
	static pan = null;
	static pinch = null;
	static swallow = null;
	// La taille de chaque carte à sa dernière mesure, par jardin (measure())
	static sizes = new Map();
	static editingObserver = null;
	static cardsObserver = null;

	static open() {

		const content = qs('#zone-content-garden.garden-canvas-plane');

		if(content === null) {
			return;
		}

		// Une toile que la réponse d'un geste rend de nouveau (place.v.php remplace #zone-container) n'a pas encore de
		// hauteur, que paint() lui pose après avoir mesuré les cartes : la mesure raccourcissait la page, qui remontait en
		// haut. Elle garde d'ici là la hauteur de la toile qu'elle remplace.
		const previous = this.content?.parentElement.style.height ?? '';

		if(previous !== '') {
			content.parentElement.style.height = previous;
		}

		this.content = content;
		this.zoom = this.readZoom();

		this.paint();

		// Ajustée à l'écran, la toile se mesure d'abord à 100 %
		if(this.phone()) {
			this.zoom = this.fit();
			this.paintScale();
		}

		this.paintControls();
		this.observe();

		// Sur la toile seule : ailleurs, Ctrl + molette garde le zoom du navigateur, et la molette ne passe par aucun
		// écouteur qui retiendrait le défilement
		content.parentElement.addEventListener('wheel', e => this.wheel(e), {passive: false});
		content.parentElement.addEventListener('pointerdown', e => this.panStart(e));
		content.parentElement.addEventListener('touchstart', e => this.pinchStart(e), {passive: false});

	}

	/**
	 * La barre est rendue après la toile : elle dit le zoom d'ouverture une fois en page.
	 */
	static bar() {

		if(this.content !== null) {
			this.paintControls();
		}

	}

	/**
	 * Le px de l'écran pour un px de place : la police de la page sur celle de 16 px où la place s'écrit.
	 */
	static unit() {

		return (parseFloat(getComputedStyle(document.documentElement).fontSize) || 16) / 16;

	}

	static observe() {

		this.editingObserver?.disconnect();
		this.cardsObserver?.disconnect();

		// Assoler lit la géométrie des blocs à l'écran : la toile revient à 100 % tant qu'on assole
		this.editingObserver = new MutationObserver(() => {
			this.refresh();
			this.paintScale();
			this.paintControls();
		});
		this.editingObserver.observe(document.body, {attributes: true, attributeFilter: ['data-place-editing']});

		// Une carte que le serveur rend de nouveau (pose d'une série, groupe défait : place.v.php) arrive sans la place
		// que paint() lui a posée en ligne, et tomberait au coin de la toile
		this.cardsObserver = new MutationObserver(mutations => {

			const replaced = mutations.flatMap(mutation => [...mutation.addedNodes].filter(node => node.classList?.contains('garden-plot')));

			if(replaced.length > 0) {
				this.paint(null, replaced);
			}

		});
		this.cardsObserver.observe(this.content, {childList: true, subtree: true});

	}

	static structure() {
		return qs('#zone-container[data-structure]')?.dataset.structure ?? null;
	}

	static mode() {
		return this.content.dataset.gardenDensity;
	}

	static phone() {
		return window.matchMedia(this.WIDE_MEDIA).matches === false;
	}

	static editing() {
		return ('placeEditing' in document.body.dataset);
	}

	static scale() {
		return this.editing() ? 1 : this.zoom / 100;
	}

	static canArrange() {
		return (
			'gardenManage' in this.content.dataset &&
			this.phone() === false &&
			this.editing() === false
		);
	}

	static unlocked() {
		return this.canArrange() && this.readUnlocked();
	}

	/**
	 * Les cartes affichées, avec leur place gardée dans le mode et leur taille.
	 */
	static measure(fresh = null) {

		const attribute = (this.mode() === 'dense') ? 'gardenDense' : 'gardenLarge';

		const plots = [...this.content.qsa('.garden-plot')].filter(plot => plot.getClientRects().length > 0);

		// Une carte que le serveur rend seule se mesure seule : les autres n'ont pas changé depuis leur dernière mesure,
		// et toutes les mettre en page coûtait 64 à 79 ms à chaque geste, mesuré le 05/12
		const partial = (
			fresh !== null &&
			plots.every(plot => fresh.includes(plot) || this.sizes.has(plot.dataset.plot))
		);

		// Loin de l'écran, une carte compte pour une hauteur estimée (content-visibility, placeGarden.css) : rangée
		// sur cette hauteur, elle chevaucherait la suivante en s'affichant. Les cartes se mesurent toutes en page.
		if(partial) {
			fresh.forEach(plot => plot.classList.add('garden-plot-measuring'));
		} else {
			this.sizes.clear();
			this.content.classList.add('garden-canvas-measuring');
		}

		plots
			.filter(plot => partial === false || fresh.includes(plot))
			.forEach(plot => this.sizes.set(plot.dataset.plot, {width: plot.offsetWidth, height: plot.offsetHeight}));

		if(partial) {
			fresh.forEach(plot => plot.classList.remove('garden-plot-measuring'));
		} else {
			this.content.classList.remove('garden-canvas-measuring');
		}

		const unit = this.unit();

		return plots.map(plot => {

			const saved = plot.dataset[attribute];
			const [x, y] = (saved === undefined || saved === '') ? [null, null] : saved.split(',').map(value => parseInt(value) * unit);

			return {
				plot: plot,
				id: plot.dataset.plot,
				saved: (x === null) ? null : {x: x, y: y},
				...this.sizes.get(plot.dataset.plot)
			};

		});

	}

	/**
	 * Les cartes à moins d'un écran de ce que la toile montre, d'après la place et la taille que paint() leur a données :
	 * aucune n'est mise en page pour le savoir. Une carte sans place ni taille compte comme proche. null tant que la toile
	 * n'a pas été rangée une première fois (arrange()).
	 */
	static near() {

		if(this.content === null || this.content.isConnected === false || this.sizes.size === 0 || this.content.style.width === '') {
			return null;
		}

		const view = this.content.parentElement.getBoundingClientRect();
		const box = this.content.getBoundingClientRect();
		const scale = box.width / parseFloat(this.content.style.width);

		const left = view.left - view.width;
		const right = view.right + view.width;
		const top = -window.innerHeight;
		const bottom = 2 * window.innerHeight;

		const near = new Set();

		this.content.qsa('.garden-plot', plot => {

			const size = this.sizes.get(plot.dataset.plot);

			if(size === undefined || plot.style.left === '' || plot.style.top === '') {
				near.add(plot);
				return;
			}

			const x = box.left + parseFloat(plot.style.left) * scale;
			const y = box.top + parseFloat(plot.style.top) * scale;

			if(x < right && x + size.width * scale > left && y < bottom && y + size.height * scale > top) {
				near.add(plot);
			}

		});

		return near;

	}

	/**
	 * Les places sur la toile du mode gardé, en px à 100 % : celles qui sont gardées, ramenées au coin et
	 * écartées l'une de l'autre (separate()), puis les autres, rangées à la suite.
	 *
	 * Après un lâcher, les cartes lâchées sont nommées : le coin reste celui du geste, sans quoi les autres cartes
	 * sauteraient quand une carte lâchée était seule au coin.
	 */
	static place(cards, dropped = null) {

		const saved = cards.filter(card => card.saved !== null);

		if(dropped === null) {
			this.offset = (saved.length === 0) ? {x: 0, y: 0} : {
				x: Math.min(...saved.map(card => card.saved.x)),
				y: Math.min(...saved.map(card => card.saved.y))
			};
		}

		saved.forEach(card => card.position = {x: card.saved.x - this.offset.x, y: card.saved.y - this.offset.y});

		this.separate(saved, dropped);

		// Au téléphone, les cartes se rangent dans la largeur de l'écran : une rangée par jardin le plus souvent, chacune
		// de la hauteur de sa carte, au lieu de deux cartes de hauteurs inégales réduites à moitié
		const limit = this.phone() ? this.content.parentElement.clientWidth : this.WIDTH;

		let x = 0;
		let y = (saved.length === 0) ? 0 : Math.max(...saved.map(card => card.position.y + card.height)) + this.GAP;
		let line = 0;

		cards
			.filter(card => card.saved === null)
			.forEach(card => {

				if(x > 0 && x + card.width > limit) {
					x = 0;
					y += line + this.GAP;
					line = 0;
				}

				card.position = {x: x, y: y};

				x += card.width + this.GAP;
				line = Math.max(line, card.height);

			});

	}

	/**
	 * Une carte change de forme sans que sa place change : quand le membre dissocie les séries, ses planches s'élargissent
	 * de leurs voies. Les places sont communes à la structure, la forme propre au membre : une carte qui en chevauche une
	 * autre se pousse à droite ou en bas, à GAP d'elle, du côté où le recouvrement est le plus court, jamais à gauche ni
	 * en haut, et la place gardée ne change pas. Le geste suivant écrit les cartes poussées (save()), et un membre qui
	 * superpose voit alors des vides là où l'autre a dissocié.
	 *
	 * La carte lâchée n'a pas de priorité : posée sur une voisine qui commence avant elle, c'est elle qui s'écarte, par
	 * le plus court des quatre côtés, gauche et haut compris, sans passer sous le coin. Retenue la première, ou
	 * bornée à droite et en bas, elle ferait sauter l'une des deux cartes par-dessus l'autre. Plusieurs cartes lâchées
	 * ensemble s'écartent d'un bloc (escapeGroup()), sans que l'écart entre elles change.
	 */
	static separate(cards, dropped = null) {

		const order = [...cards].sort((a, b) => a.position.y - b.position.y || a.position.x - b.position.x);
		const group = cards.filter(card => dropped?.includes(card.plot));

		const retained = [];

		this.pushed = new Set();

		if(group.length > 1) {
			this.escapeGroup(group, cards);
		}

		order.forEach(card => {

			if(group.length === 1 && group[0] === card) {
				this.escape(card, retained, cards);
			}

			let other;

			while((other = retained.find(placed => this.overlaps(card, placed))) !== undefined) {

				const right = other.position.x + other.width + this.GAP - card.position.x;
				const down = other.position.y + other.height + this.GAP - card.position.y;

				if(right <= down) {
					card.position.x += right;
				} else {
					card.position.y += down;
				}

				this.pushed.add(card.id);

			}

			retained.push(card);

		});

	}

	// La carte lâchée sort de la carte qu'elle recouvre par le côté le plus court où elle ne recouvre aucune autre carte,
	// retenue ou à venir : une voisine qui n'avait rien à faire ne s'écarte pas pour elle. Sans un tel côté, elle
	// s'écarte comme une voisine, à droite ou en bas.
	static escape(card, retained, cards) {

		const other = retained.find(placed => this.overlaps(card, placed));

		if(other === undefined) {
			return;
		}

		const {x, y} = card.position;

		const positions = [
			{x: other.position.x + other.width + this.GAP, y: y},
			{x: other.position.x - card.width - this.GAP, y: y},
			{x: x, y: other.position.y + other.height + this.GAP},
			{x: x, y: other.position.y - card.height - this.GAP}
		]
			.filter(position => position.x >= 0 && position.y >= 0)
			.sort((a, b) => Math.abs(a.x - x) + Math.abs(a.y - y) - Math.abs(b.x - x) - Math.abs(b.y - y));

		const free = positions.find(position => cards.every(placed => placed === card || this.overlaps({...card, position: position}, placed) === false));

		if(free !== undefined) {
			card.position = free;
			this.pushed.add(card.id);
		}

	}

	// Les cartes lâchées ensemble sortent d'un bloc de la première carte qu'elles recouvrent, par le côté le plus court où
	// aucune d'elles n'en recouvre une autre. Sans un tel côté, chacune s'écarte ensuite comme une voisine.
	static escapeGroup(group, cards) {

		const others = cards.filter(card => group.includes(card) === false);

		let other;

		for(const card of group) {

			other = others.find(placed => this.overlaps(card, placed));

			if(other !== undefined) {
				break;
			}

		}

		if(other === undefined) {
			return;
		}

		const left = Math.min(...group.map(card => card.position.x));
		const top = Math.min(...group.map(card => card.position.y));
		const right = Math.max(...group.map(card => card.position.x + card.width));
		const bottom = Math.max(...group.map(card => card.position.y + card.height));

		const shifts = [
			{x: other.position.x + other.width + this.GAP - left, y: 0},
			{x: other.position.x - this.GAP - right, y: 0},
			{x: 0, y: other.position.y + other.height + this.GAP - top},
			{x: 0, y: other.position.y - this.GAP - bottom}
		]
			.filter(shift => left + shift.x >= 0 && top + shift.y >= 0)
			.sort((a, b) => Math.abs(a.x) + Math.abs(a.y) - Math.abs(b.x) - Math.abs(b.y));

		const free = shifts.find(shift => group.every(card => {
			const moved = {...card, position: {x: card.position.x + shift.x, y: card.position.y + shift.y}};
			return others.every(placed => this.overlaps(moved, placed) === false);
		}));

		if(free !== undefined) {
			group.forEach(card => {
				card.position = {x: card.position.x + free.x, y: card.position.y + free.y};
				this.pushed.add(card.id);
			});
		}

	}

	// Le recouvrement des cartes elles-mêmes, sans l'écart : une carte posée à la main plus près que GAP reste où on l'a
	// mise, et une place gardée en unités de police ne se relit qu'à un pixel près
	static overlaps(card, other) {

		return (
			card.position.x < other.position.x + other.width - 1 &&
			other.position.x < card.position.x + card.width - 1 &&
			card.position.y < other.position.y + other.height - 1 &&
			other.position.y < card.position.y + card.height - 1
		);

	}

	static paint(dropped = null, fresh = null) {

		if(this.content === null) {
			return;
		}

		this.arrange(this.measure(fresh), dropped);

	}

	static arrange(cards, dropped = null) {

		this.place(cards, dropped);

		const width = Math.max(0, ...cards.map(card => card.position.x + card.width));
		const height = Math.max(0, ...cards.map(card => card.position.y + card.height));

		cards.forEach(card => {
			card.plot.style.left = card.position.x +'px';
			card.plot.style.top = card.position.y +'px';
		});

		this.content.style.width = width +'px';
		this.content.style.height = height +'px';

		this.paintScale();

	}

	/**
	 * La toile après un changement que les cartes subissent sans qu'aucune soit rendue de nouveau : une carte repliée,
	 * dépliée ou masquée par la recherche ou par un filtre, l'entrée dans Assoler ou la sortie. Si une carte a changé de
	 * taille, ou si une carte paraît ou disparaît, les cartes se rangent de nouveau comme à l'ouverture de la toile, sans
	 * quoi un vide restait à la place de l'ancienne jusqu'au geste suivant.
	 */
	static refresh() {

		if(this.content === null) {
			return;
		}

		const known = new Map(this.sizes);
		const cards = this.measure();

		const shown = (cards.length !== known.size || cards.some(card => known.has(card.id) === false));
		const resized = cards.some(card => known.get(card.id)?.width !== card.width || known.get(card.id)?.height !== card.height);

		// Le coin reste celui du dernier lâcher tant que les mêmes cartes sont en page : une carte lâchée loin du coin
		// le recalculait, et toute la toile glissait de la distance du lâcher. Quand une carte paraît ou disparaît, le coin
		// se recalcule, sans quoi celle qui le tenait laisserait sa place vide.
		if(shown) {
			this.arrange(cards);
		} else if(resized) {
			this.arrange(cards, []);
		}

	}

	static paintScale() {

		const scale = this.scale();
		const canvas = this.content.parentElement;

		this.content.style.transform = (scale === 1) ? '' : 'scale('+ scale +')';
		canvas.style.setProperty('--garden-scale', scale);

		canvas.style.height = Math.ceil(parseFloat(this.content.style.height) * scale) +'px';

		// La barre qui fait défiler de côté prend sa place sous la toile : sans elle en plus, le bas de la toile passerait
		// dessous
		const bar = canvas.offsetHeight - canvas.clientHeight;

		if(bar > 0 && canvas.scrollWidth > canvas.clientWidth) {
			canvas.style.height = (parseFloat(canvas.style.height) + bar) +'px';
		}

		canvas.classList.toggle('garden-canvas-unlocked', this.unlocked());

	}

	static paintControls() {

		const unlocked = this.unlocked();

		// « Organiser l'espace » ouvre le mode, et « Terminer » le referme, tous deux dans la ligne de gestes
		qsa('[data-garden-arrange]', node => node.classList.toggle('hide', this.canArrange() === false || unlocked));
		qsa('[data-garden-arranging], [data-garden-reset]', button => button.classList.toggle('hide', unlocked === false));

		// « Assoler mes séries » laisse sa place à « Terminer » le temps du mode : deux « Terminer » côte à côte ne diraient
		// pas lequel referme quoi, et Assoler suspend de toute façon le mode (canArrange()). « Séries », son voisin, ne
		// s'affiche qu'en Assoler (SeriesPlace.paintButton()).
		qs('#series-selector-button', button => button.classList.toggle('hide', unlocked));

		qsa('[data-garden-zoom-value]', node => node.textContent = Math.round(this.scale() * 100) +'\u00a0%');

		qsa('[data-garden-zoom]', button => {
			const direction = parseInt(button.dataset.gardenZoom);
			button.disabled = this.editing() || this.step(direction) === this.zoom;
		});

		qsa('[data-garden-fit]', button => button.disabled = this.editing());

		qsa('[data-garden-deselect]', button => button.classList.toggle('hide', unlocked === false || this.selected.size === 0));

	}

	/**
	 * Un clic sur une carte en mode Organiser la choisit, ou la retire du choix, titre compris. Les cartes choisies se
	 * glissent ensemble (grab()).
	 */
	static toggle(plot) {

		if(this.selected.has(plot)) {
			this.selected.delete(plot);
		} else {
			this.selected.add(plot);
		}

		plot.classList.toggle('garden-plot-selected', this.selected.has(plot));

		this.paintControls();

	}

	static deselect() {

		this.selected.forEach(plot => plot.classList.remove('garden-plot-selected'));
		this.selected.clear();

		this.paintControls();

	}

	/**
	 * Le palier voisin : la toile ajustée par « Tout voir » peut être entre deux paliers, ou sous le premier.
	 */
	static step(direction) {

		const zooms = [...new Set([...this.ZOOMS, this.zoom])].sort((a, b) => a - b);
		const index = zooms.indexOf(this.zoom) + direction;

		return zooms[Math.max(0, Math.min(zooms.length - 1, index))];

	}

	static setZoom(zoom) {

		this.zoom = zoom;

		if(this.phone() === false) {
			this.writeZoom(zoom);
		}

		this.paintScale();
		this.paintControls();

	}

	/**
	 * Ctrl + molette sur la toile, et le pincement d'un pavé tactile qui arrive ainsi : le palier voisin, autour du
	 * pointeur. Le navigateur ne zoome pas la page.
	 */
	static wheel(e) {

		if(e.ctrlKey === false || this.content === null) {
			return;
		}

		e.preventDefault();

		if(this.editing()) {
			return;
		}

		this.zoomAround(this.step(e.deltaY < 0 ? 1 : -1), e.clientX, e.clientY);

	}

	/**
	 * Le point de la toile sous (clientX, clientY) y reste après le zoom, par le défilement de côté de la toile et celui
	 * de la page.
	 */
	static zoomAround(zoom, clientX, clientY) {

		if(zoom === this.zoom) {
			return;
		}

		const canvas = this.content.parentElement;
		const before = this.scale();
		const box = this.content.getBoundingClientRect();
		const x = (clientX - box.left) / before;
		const y = (clientY - box.top) / before;
		// Lue avant le zoom : une page qui raccourcit ramène d'abord son défilement à son nouveau maximum
		const top = window.scrollY;

		this.setZoom(zoom);

		const after = this.scale();

		canvas.scrollLeft += x * (after - before);
		window.scrollTo({top: top + y * (after - before), behavior: 'instant'});

	}

	/**
	 * Deux doigts sur la toile la zooment par paliers, comme la molette, autour de leur milieu, qui emmène aussi la toile
	 * avec lui. Un doigt seul garde le défilement natif. Les touch events, et non les pointer events du glisser à la
	 * souris : le navigateur annule le pointeur d'un doigt dès qu'il fait défiler, et ne le laisserait pas à un pincement
	 * sans retirer à toute la toile le défilement natif d'un doigt (touch-action: none). Le second doigt posé, l'appui
	 * annulé retient le zoom et le défilement à deux doigts du navigateur.
	 *
	 * La carte d'Organiser l'espace ou le bloc qu'on glisse déjà gardent les doigts. Le geste qu'un doigt n'a fait que
	 * commencer cède au pincement : la carte ne se glisse plus, le bloc ne se déplace plus, et l'appui long d'un bloc ne
	 * l'ouvre plus (place.js). Un défilement déjà parti rend l'appui impossible à annuler : le pincement ne part pas.
	 * Assoler garde la toile à 100 % (observe()) : rien n'y change de palier, et le navigateur n'y zoome pas la page
	 * non plus (touch-action, placeGarden.css).
	 */
	static pinchStart(e) {

		if(
			e.touches.length !== 2 ||
			e.cancelable === false ||
			this.content === null ||
			this.editing() ||
			this.drag?.moved === true ||
			(typeof SeriesDrag !== 'undefined' && SeriesDrag.current?.moved === true)
		) {
			return;
		}

		e.preventDefault();

		this.drag = null;

		if(typeof SeriesDrag !== 'undefined' && SeriesDrag.current !== null) {
			SeriesDrag.end();
		}

		this.pinch = this.fingers(e.touches);

	}

	static pinchMove(e) {

		const pinch = this.pinch;

		if(pinch === null || e.touches.length !== 2 || this.content === null) {
			return;
		}

		e.preventDefault();

		const fingers = this.fingers(e.touches);

		this.content.parentElement.scrollLeft -= fingers.x - pinch.x;
		window.scrollBy({top: pinch.y - fingers.y, behavior: 'instant'});

		pinch.x = fingers.x;
		pinch.y = fingers.y;

		const ratio = fingers.distance / pinch.distance;
		const direction = (ratio >= this.PINCH) ? 1 : ((ratio <= 1 / this.PINCH) ? -1 : 0);

		if(direction === 0) {
			return;
		}

		// Au premier ou au dernier palier aussi : les doigts qui reviennent repartent aussitôt dans l'autre sens
		pinch.distance = fingers.distance;

		this.zoomAround(this.step(direction), fingers.x, fingers.y);

	}

	// Le second doigt reposé après un pincement, sur la toile ou ailleurs, en ouvre un autre, ou aucun sur un défilement
	// parti ou hors de la toile : jamais avec l'écart et le milieu de l'ancien. En capture, avant pinchStart().
	static pinchReset(e) {

		if(e.touches.length === 2) {
			this.pinch = null;
		}

	}

	// Le pincement dure jusqu'au dernier doigt levé : l'appui long d'un bloc ne part pas sous le doigt qui reste. Un
	// troisième doigt levé laisse deux doigts qui repartent de leur écart et de leur milieu.
	static pinchEnd(e) {

		if(this.pinch === null) {
			return;
		}

		if(e.touches.length === 0) {
			this.pinch = null;
		} else if(e.touches.length === 2) {
			Object.assign(this.pinch, this.fingers(e.touches));
		}

	}

	static fingers(touches) {

		const [a, b] = touches;

		return {
			x: (a.clientX + b.clientX) / 2,
			y: (a.clientY + b.clientY) / 2,
			distance: Math.max(1, Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY))
		};

	}

	/**
	 * Le zoom exact qui fait tenir la toile dans la largeur du Plan, sans dépasser 100 % : un palier laisserait de la
	 * place vide à droite, ou une toile à faire défiler sous le premier. Les loupes repartent de cette valeur vers les
	 * paliers voisins (step()). Au téléphone, il s'arrête à ZOOM_PHONE.
	 */
	static fit() {

		const available = this.content.parentElement.clientWidth;
		const width = parseFloat(this.content.style.width) || this.WIDTH;

		// Une page encore cachée n'a pas de largeur à remplir
		if(available === 0) {
			return 100;
		}

		return Math.max(this.phone() ? this.ZOOM_PHONE : 10, Math.min(100, Math.floor(available / width * 100)));

	}

	static toggleLock() {

		this.writeUnlocked(this.readUnlocked() === false);
		this.deselect();

		this.paintScale();
		this.paintControls();

	}

	static reset(button) {

		new Ajax.Query(button)
			.url('/map/plot:doResetGarden')
			.method('post')
			.body({
				structure: this.structure(),
				mode: this.mode()
			})
			.fetch()
			.then(() => {

				const attribute = (this.mode() === 'dense') ? 'gardenDense' : 'gardenLarge';

				this.content.qsa('.garden-plot', plot => delete plot.dataset[attribute]);
				this.paint();

			});

	}

	static setDensity(input) {

		new Ajax.Query(input)
			.url('/structure/member:doUpdateSoilDensity')
			.method('post')
			.body({
				id: input.dataset.member,
				viewSoilDensity: input.value
			})
			.fetch()
			.then(() => {

				SeriesSoilMenu.settle(input);

				if(this.content === null) {
					return;
				}

				this.content.dataset.gardenDensity = input.value;

				// Un bloc de plusieurs planches porte sa largeur en ligne, mesurée sur l'autre largeur de planche
				if(typeof SeriesPlace !== 'undefined') {
					SeriesPlace.resizeMerged();
				}

				this.paint();

			}, () => SeriesSoilMenu.restore(input));

	}

	static grab(e, plot) {

		this.swallow = null;

		if(e.button !== 0 || this.unlocked() === false) {
			return;
		}

		// Une carte choisie emmène les autres cartes choisies, une carte qui ne l'est pas se glisse seule
		const plots = this.selected.has(plot) ? [...this.selected].filter(selected => selected.isConnected) : [plot];

		this.drag = {
			plot: plot,
			plots: plots.map(moved => ({
				plot: moved,
				left: parseFloat(moved.style.left) || 0,
				top: parseFloat(moved.style.top) || 0
			})),
			pointer: e.pointerId,
			target: e.target,
			startX: e.clientX,
			startY: e.clientY,
			moved: false
		};

	}

	static move(e) {

		const drag = this.drag;

		if(drag === null || e.pointerId !== drag.pointer) {
			return;
		}

		const scale = this.scale();
		const dx = (e.clientX - drag.startX) / scale;
		const dy = (e.clientY - drag.startY) / scale;

		// Un appui sans glisser reste un clic sur la carte
		if(drag.moved === false) {

			if(Math.hypot(dx * scale, dy * scale) < 4) {
				return;
			}

			drag.moved = true;
			drag.plot.setPointerCapture(e.pointerId);
			drag.plots.forEach(moved => moved.plot.classList.add('garden-plot-dragged'));
			document.body.classList.add('util-dragging');

		}

		e.preventDefault();

		// Les cartes glissées ensemble s'arrêtent au coin toutes à la fois, sans se resserrer
		const x = Math.max(dx, -Math.min(...drag.plots.map(moved => moved.left)));
		const y = Math.max(dy, -Math.min(...drag.plots.map(moved => moved.top)));

		drag.plots.forEach(moved => {
			moved.plot.style.left = (moved.left + x) +'px';
			moved.plot.style.top = (moved.top + y) +'px';
		});

	}

	static drop(e) {

		const drag = this.drag;

		if(drag === null || e.pointerId !== drag.pointer) {
			return;
		}

		this.drag = null;

		// Un appui sans glisser, souris ou doigt, choisit la carte, sauf sur un lien ou un bouton de son titre
		if(drag.moved === false) {

			if(e.type === 'pointerup' && drag.target.closest('a, button, [data-dropdown]') === null) {
				this.toggle(drag.plot);
			}

			return;

		}

		drag.plots.forEach(moved => moved.plot.classList.remove('garden-plot-dragged'));
		document.body.classList.remove('util-dragging');

		this.swallow = drag.plot;
		this.save(drag.plots.map(moved => moved.plot));

	}

	/**
	 * La souris fait glisser le plan, de côté dans la toile et en hauteur dans la page, depuis le fond de la toile, et
	 * depuis une carte, ses planches et ses blocs compris, quand le plan est verrouillé : déverrouillée, la carte se
	 * déplace (grab()), et un bloc d'Assoler, comme celui de la fiche ouverte quand il change de planche, se déplace
	 * lui-même. Un appui sans glisser reste un clic, qui ouvre la série ou pose la série armée. Le doigt garde le
	 * défilement natif.
	 */
	static panStart(e) {

		if(e.pointerType !== 'mouse' || e.button !== 0) {
			return;
		}

		if(this.panRefused(e.target)) {
			return;
		}

		this.pan = {
			pointer: e.pointerId,
			target: e.target,
			startX: e.clientX,
			startY: e.clientY,
			left: this.content.parentElement.scrollLeft,
			top: window.scrollY,
			moved: false
		};

	}

	// Le bloc de la fiche ouverte se glisse vers une autre planche aux conditions de son appui (place.js, SeriesDrag) :
	// un bloc de saison, non verrouillé, quand l'écran offre l'écriture
	static panRefused(target) {
		return (
			(target.closest('.garden-plot') !== null && this.unlocked()) ||
			(target.closest('.place-garden-block') !== null && this.editing()) ||
			(
				target.closest('.place-garden-block-season.place-sheet-selected[data-series]:not([data-locked="1"])') !== null &&
				typeof SeriesPlace !== 'undefined' &&
				SeriesPlace.writable
			) ||
			target.closest(this.PAN_IGNORE) !== null
		);
	}

	static panMove(e) {

		const pan = this.pan;

		if(pan === null || e.pointerId !== pan.pointer) {
			return;
		}

		const dx = e.clientX - pan.startX;
		const dy = e.clientY - pan.startY;
		const canvas = this.content.parentElement;

		// Un appui sans glisser reste un clic
		if(pan.moved === false) {

			if(Math.hypot(dx, dy) < 4) {
				return;
			}

			// L'appui long d'un bloc, tenu avant de glisser, a pu ouvrir Assoler, où le bloc se glisse lui-même
			if(this.panRefused(pan.target)) {
				this.pan = null;
				return;
			}

			pan.moved = true;
			canvas.setPointerCapture(e.pointerId);
			canvas.classList.add('garden-canvas-panning');

			// L'appui n'est pas annulé, sans quoi un simple clic dans la toile ne retirerait plus le focus d'un champ :
			// la sélection que les premiers pixels ont commencée se vide ici, et la classe empêche la suite
			window.getSelection().removeAllRanges();

		}

		canvas.scrollLeft = pan.left - dx;
		window.scrollTo({top: pan.top - dy, behavior: 'instant'});

	}

	static panDrop(e) {

		const pan = this.pan;

		if(pan === null || e.pointerId !== pan.pointer) {
			return;
		}

		this.pan = null;

		if(pan.moved === false) {
			return;
		}

		const canvas = this.content.parentElement;

		canvas.classList.remove('garden-canvas-panning');

		// Aucun clic ne suit une annulation : avalé, ce serait le clic suivant
		if(e.type === 'pointerup') {
			this.swallow = canvas;
		}

	}

	// place.js écoute le clic en capture sur window avant la toile, chargée après lui : il le lit ici pour s'en écarter
	static swallows(e) {
		return (this.swallow !== null && e.detail > 0 && this.swallow.contains(e.target));
	}

	// Le clic qui suit un glisser n'appartient ni à la carte ni à ce qu'il survole : sans capture du pointeur, il tomberait
	// sur un bloc et ouvrirait sa série. Seul un clic de pointeur (`detail` à 1 au moins) suit un glisser, pas celui du
	// clavier.
	static click(e) {

		const swallowed = this.swallows(e);

		this.swallow = null;

		if(swallowed) {
			e.preventDefault();
			e.stopPropagation();
			return;
		}

		// Un clic sur le fond de la toile, hors de toute carte, vide le choix ; celui qui termine un glisser est avalé plus haut
		if(
			this.content !== null &&
			this.selected.size > 0 &&
			this.content.parentElement.contains(e.target) &&
			e.target.closest('.garden-plot, a, button, input, select, textarea, label, [data-dropdown]') === null
		) {
			this.deselect();
		}

	}

	/**
	 * La place des cartes lâchées, une seule ou toutes les cartes choisies, et au premier geste du mode celle de toutes les
	 * cartes affichées, telles qu'on les voit : les cartes lâchées à leur nouvelle place, les autres là où la toile les a
	 * rangées. Une seule requête les écrit toutes.
	 */
	static save(dropped) {

		const attribute = (this.mode() === 'dense') ? 'gardenDense' : 'gardenLarge';
		const cards = [...this.content.qsa('.garden-plot')].filter(plot => plot.getClientRects().length > 0);
		const first = cards.some(plot => (plot.dataset[attribute] ?? '') === '');

		// La carte lâchée prend sa place, puis la toile se repeint autour d'elle : une carte qu'elle recouvre s'écarte
		// avant l'écriture (separate()), et s'écrit avec elle à la place où on la voit. Gardée ailleurs, elle
		// chevaucherait la carte lâchée au rendu suivant, et l'une des deux sauterait.
		(first ? cards : dropped).forEach(plot => plot.dataset[attribute] = this.read(plot).join(','));

		this.paint(dropped);

		const positions = {};

		(first ? cards : cards.filter(plot => dropped.includes(plot) || this.pushed.has(plot.dataset.plot))).forEach(plot => {

			const [x, y] = this.read(plot);

			plot.dataset[attribute] = x +','+ y;
			positions[plot.dataset.plot] = {x: x, y: y};

		});

		new Ajax.Query(dropped[0])
			.url('/map/plot:doUpdateGarden')
			.method('post')
			.body({
				structure: this.structure(),
				mode: this.mode(),
				positions: positions
			})
			.fetch();

	}

	// La place d'une carte telle qu'on la voit, en unités de la toile gardée, avec le coin du mode
	static read(plot) {

		const unit = this.unit();
		const left = parseFloat(plot.style.left) || 0;
		const top = parseFloat(plot.style.top) || 0;

		return [
			Math.min(this.MAX_X, Math.round((left + this.offset.x) / unit)),
			Math.min(this.MAX_Y, Math.round((top + this.offset.y) / unit))
		];

	}

	static storageKey(name) {

		const structure = this.structure();

		return (structure === null) ? null : 'garden-'+ name +'-'+ structure;

	}

	static readZoom() {

		try {

			const zoom = parseInt(localStorage.getItem(this.storageKey('zoom')));

			// Une valeur de l'appareil, un palier ou celle de « Tout voir » : rien d'autre n'écrit cette clé que setZoom()
			return (zoom >= 10 && zoom <= this.ZOOMS[this.ZOOMS.length - 1]) ? zoom : 100;

		} catch(e) {
			return 100;
		}

	}

	static writeZoom(zoom) {

		try {
			if(zoom === 100) {
				localStorage.removeItem(this.storageKey('zoom'));
			} else {
				localStorage.setItem(this.storageKey('zoom'), zoom);
			}
		} catch(e) {
		}

	}

	static readUnlocked() {

		try {
			return localStorage.getItem(this.storageKey('unlocked')) === '1';
		} catch(e) {
			return false;
		}

	}

	static writeUnlocked(unlocked) {

		try {
			if(unlocked) {
				localStorage.setItem(this.storageKey('unlocked'), '1');
			} else {
				localStorage.removeItem(this.storageKey('unlocked'));
			}
		} catch(e) {
		}

	}

}

document.delegateEventListener('click', '[data-garden-lock]', () => SeriesGardenCanvas.toggleLock());

document.delegateEventListener('click', '[data-garden-reset]', function() {
	SeriesGardenCanvas.reset(this);
});

document.delegateEventListener('click', '#zone-soil-bar [data-garden-zoom]', function() {
	SeriesGardenCanvas.setZoom(SeriesGardenCanvas.step(parseInt(this.dataset.gardenZoom)));
});

document.delegateEventListener('click', '#zone-soil-bar [data-garden-fit]', () => SeriesGardenCanvas.setZoom(SeriesGardenCanvas.fit()));

document.delegateEventListener('click', '#zone-soil-bar [data-garden-deselect]', () => SeriesGardenCanvas.deselect());

document.addEventListener('keydown', e => {
	if(e.key === 'Escape' && SeriesGardenCanvas.selected.size > 0) {
		SeriesGardenCanvas.deselect();
	}
});

document.delegateEventListener('change', '.util-soil-menu input[name="soilDensity"]', function() {
	SeriesGardenCanvas.setDensity(this);
});

document.delegateEventListener('pointerdown', '.garden-canvas-unlocked .garden-plot', function(e) {
	SeriesGardenCanvas.grab(e, this);
});

document.addEventListener('pointermove', e => SeriesGardenCanvas.move(e));
document.addEventListener('pointerup', e => SeriesGardenCanvas.drop(e));
document.addEventListener('pointercancel', e => SeriesGardenCanvas.drop(e));
document.addEventListener('pointermove', e => SeriesGardenCanvas.panMove(e));
document.addEventListener('pointerup', e => SeriesGardenCanvas.panDrop(e));
document.addEventListener('pointercancel', e => SeriesGardenCanvas.panDrop(e));
// Sur le document : un second doigt peut se poser hors de la toile, et un doigt posé hors d'elle envoie ses mouvements
// au nœud où il s'est posé
document.addEventListener('touchstart', e => SeriesGardenCanvas.pinchReset(e), {passive: true, capture: true});
document.addEventListener('touchmove', e => SeriesGardenCanvas.pinchMove(e), {passive: false});
document.addEventListener('touchend', e => SeriesGardenCanvas.pinchEnd(e));
document.addEventListener('touchcancel', e => SeriesGardenCanvas.pinchEnd(e));
window.addEventListener('click', e => SeriesGardenCanvas.click(e), true);

// Une fenêtre qui passe sous 576 px suspend le mode Organiser l'espace, et le rend au-dessus : ses boutons et ses cartes
// suivent
window.matchMedia(SeriesGardenCanvas.WIDE_MEDIA).addEventListener('change', () => {

	if(SeriesGardenCanvas.content !== null) {
		SeriesGardenCanvas.paintScale();
		SeriesGardenCanvas.paintControls();
	}

});

document.addEventListener('navigation.sleep', () => {
	SeriesGardenCanvas.editingObserver?.disconnect();
	SeriesGardenCanvas.cardsObserver?.disconnect();
	SeriesGardenCanvas.content = null;
	SeriesGardenCanvas.pan = null;
	SeriesGardenCanvas.pinch = null;
	SeriesGardenCanvas.selected.clear();
});
