/*
 * La barre des années de Séries et de Récoltes : les lignes se dessinent sur les trente-six mois de l'axe, de janvier de
 * l'année qui précède la saison à décembre de celle qui la suit, et la frise du bas d'écran (util-brush) dit lesquels se
 * voient, de trois à trente-six. Glisser la fenêtre ne réécrit aucune ligne : deux règles d'une feuille que la page
 * adopte placent les frises, l'en-tête et le quadrillage (paintWindow()), par-dessus celles de seriesPlan.css, qui les
 * placent au rendu.
 *
 * À chaque image, les lignes des saisons voisines qui ne croisent pas la fenêtre sont masquées par leur attribut
 * data-series-plan-out, qui ne se mêle pas à la classe hide du filtre, et une espèce sans ligne montrée l'est aussi. Une
 * série de la saison reste à l'écran, sur Séries comme sur Récoltes (décidé le 2026-12-06). Les mesures que lisent la
 * règle et les gestes de series.js (data-start, data-offset, data-days, data-duration) suivent la fenêtre.
 *
 * Chaque écriture recharge la page entière : la fenêtre est gardée par structure et par onglet, en mois depuis le
 * premier de l'axe, et reprise au rendu suivant, sur cette saison comme sur la voisine qu'ouvre un chevron. Le nombre de
 * mois choisi s'écrit aussi sur l'adhésion du membre (save()), pour Séries et Récoltes ensemble : le serveur y ouvre la
 * fenêtre, d'un appareil à l'autre.
 */
class SeriesPlan {
	static STEPS = 36;
	static MIN = 3;

	static labels = {};
	static kept = new Map();
	static chosen = new Map();
	static curves = new WeakMap();
	static totals = new WeakMap();
	static harvests = new WeakMap();
	static fills = new WeakMap();
	static fillCount = 0;

	static WEEK = 7 * 86400;

	static wrapper = null;
	static windowRules = null;
	static windowWrapper = null;
	static windowLast = null;
	static windowCount = 0;
	static months = [];
	static width = undefined;
	static from = 0;
	static shown = 12;
	static saved = 12;

	static start(wrapper) {

		let months;

		try {
			months = JSON.parse(wrapper.dataset.seriesPlanMonths);
		} catch(e) {
			return;
		}

		if(Array.isArray(months) === false || months.length !== this.STEPS + 1) {
			return;
		}

		this.wrapper = wrapper;
		this.months = months;
		this.width = undefined;

		// La barre suit la frise dans la page, mais renderInner() insère tout le HTML avant de jouer le premier onrender :
		// ses libellés sont lisibles dès ici, et la frise se peint une seule fois. Le panneau d'une espèce de l'assolement
		// n'a pas de barre et garde ceux qu'une barre a déjà donnés
		const bar = qs('#series-plan-bar');

		if(bar !== null) {
			this.labels = JSON.parse(bar.dataset.seriesPlanLabels);
		}

		// Avant la frise, qui mesure sa largeur après les colonnes
		this.paintColumns();

		// Une taille choisie depuis sur l'autre écran, Séries ou Récoltes, ou sur un autre appareil rouvre la fenêtre du
		// serveur : la position laissée ici allait avec l'ancienne taille, et pourrait ne plus rien montrer de la saison.
		// Tant que rien n'est choisi, ou sans adhésion où l'écrire, la fenêtre laissée ici reste la bonne, même si Récoltes
		// compte d'autres mois d'une saison à l'autre
		const kept = this.kept.get(wrapper.dataset.seriesPlanKey);
		const pending = this.pending();
		const shown = pending ?? parseInt(wrapper.dataset.seriesPlanShown);
		const free = (wrapper.dataset.seriesPlanMember === undefined || (wrapper.dataset.seriesPlanStored === '' && pending === null));

		if(kept !== undefined && (free || kept.shown === shown)) {
			this.apply(kept.from, kept.shown);
		} else {
			this.apply(parseInt(wrapper.dataset.seriesPlanFrom), shown);
		}

		this.saved = this.shown;

		SeriesPlanEdit.start(wrapper);

	}

	/**
	 * La colonne des chiffres prend d'elle-même la largeur des cellules montrées (seriesPlan.css), pas la bande du
	 * quadrillage, qui n'est pas dans une ligne : elle compte les cellules de l'en-tête que la feuille montre, réglages de
	 * la console et colonnes masquées au téléphone compris.
	 */
	static paintColumns() {

		const numbers = Array.from(this.wrapper.qsa('.series-item-header .series-plan-col[data-series-plan-setting]')).filter(cell => cell.getClientRects().length > 0);
		this.wrapper.qs('div.series-plan-grid')?.style.setProperty('--series-plan-columns', String(numbers.length));

	}

	/**
	 * Au téléphone, seriesPlan.css masque le linéaire et le chiffre d'affaires tant que le plan ne les montre pas. Le
	 * choix vit sur le plan et rien ne l'enregistre : la page rechargée les masque de nouveau (décidé le 2026-12-05).
	 */
	static toggleNumbers() {

		if(this.active() === false) {
			return;
		}

		const on = (this.wrapper.dataset.seriesPlanNumbers !== 'on');

		this.wrapper.dataset.seriesPlanNumbers = on ? 'on' : 'off';
		// Enfoncé, le bouton passe plein, comme les autres boutons à deux états du plan (seriesWrite.js)
		this.wrapper.qsa('[data-series-plan-numbers-toggle]', button => {
			button.classList.toggle('btn-secondary', on);
			button.classList.toggle('btn-outline-secondary', on === false);
		});

		this.refit();

	}

	/**
	 * Des colonnes ou des lignes paraissent ou disparaissent : la frise change de largeur, que les mois et les semaines
	 * mesurent. Les lignes changent de hauteur quand les variétés ou l'assolement paraissent, et quand la colonne du nom se
	 * resserre devant des colonnes de chiffres : le prochain rendu ne doit pas les prendre pour des séries déplacées
	 * (`Series.settlePositions()`).
	 */
	static refit() {

		this.paintColumns();

		Series.positions = null;
		this.width = undefined;
		this.paintDensity(this.shown);

	}

	/**
	 * Les réglages que la console d'affichage allume sur Séries, que #series-wrapper porte dans data-series-plan-settings
	 * et que seriesPlan.css lit pour montrer ou masquer chaque colonne et chaque ligne. Récoltes n'en porte pas.
	 */
	static readSettings() {

		const settings = this.wrapper?.dataset.seriesPlanSettings;

		return (settings === undefined) ? null : new Set(settings.split(' ').filter(setting => setting !== ''));

	}

	/**
	 * Un réglage bascule sur l'écran tel qu'il est, sans recharger les séries : les lignes et les colonnes que la page a
	 * rendues y restent quand on les éteint. Changent seulement le nombre de colonnes, le titre de la colonne des séries,
	 * la largeur de la frise, que les mois et les semaines mesurent, les totaux d'une colonne qui paraît, et les séries des
	 * saisons voisines, retirées. Les allumer, comme une colonne de chiffres que la page n'a pas rendue, recharge l'écran
	 * (`SeriesPlanConsole.display()`), qui les rend avec la page.
	 */
	static switchSettings(columns) {

		if(this.active() === false) {
			return;
		}

		const wrapper = this.wrapper;
		const before = this.readSettings();

		wrapper.dataset.seriesPlanSettings = columns.join(' ');

		this.refit();

		// Rallumer les saisons voisines doit les relire au serveur : la page ne les porte plus
		if(before.has('otherSeasons') && columns.includes('otherSeasons') === false) {

			delete wrapper.dataset.seriesPlanOthers;

			this.keepAnchor(() => {
				wrapper.qsa('.series-plan-other', row => row.remove());
				this.titles(wrapper);
				this.refilter();
			});

		}

	}

	/**
	 * Ce qu'on lit ne bouge pas quand les lignes des saisons voisines disparaissent : le premier rang visible sous
	 * l'en-tête collant garde sa place, et la page défile de ce que le changement a retiré au-dessus de lui. Le rang se
	 * relit après tout le changement, titres et filtre compris, qui montrent ou masquent des lignes eux aussi.
	 */
	static keepAnchor(change) {

		const top = Math.max(0, this.wrapper.qs('.series-item-header')?.getBoundingClientRect().bottom ?? 0);
		const anchor = Array.from(this.wrapper.qsa('.series-item-body > .series-item:not(.series-plan-other)')).find(row => {
			const box = row.getBoundingClientRect();
			return box.height > 0 && box.top >= top;
		}) ?? null;
		const before = anchor?.getBoundingClientRect().top;

		change();

		if(anchor !== null && anchor.isConnected) {
			window.scrollBy(0, anchor.getBoundingClientRect().top - before);
		}

	}

	static active() {
		return this.wrapper !== null && this.wrapper.isConnected;
	}

	static brushRead() {

		if(this.active() === false) {
			return null;
		}

		return {steps: this.STEPS, min: this.MIN, from: this.from, shown: this.shown};

	}

	static brushMove(from, shown) {
		this.apply(from, shown);
	}

	static brushEnd(from, shown) {
		this.apply(Math.round(from), shown);
		this.keep();
	}

	// Le filtre se rejoue quand des lignes quittent la page : son décompte et ses titres se refont sur celles qui restent
	static refilter() {
		if(typeof Series !== 'undefined') {
			Series.replayPlanFilter();
		}
	}

	static keep() {
		this.kept.set(this.wrapper.dataset.seriesPlanKey, {from: this.from, shown: this.shown});
	}

	/**
	 * La taille choisie dans cet onglet, quand la page a pu être rendue avant son écriture : elle porte encore une taille
	 * que ce choix a remplacée. Une fois l'écriture faite, une seule page la reprend, qui a pu être demandée avant : les
	 * suivantes disent la taille de l'adhésion, qu'un autre appareil a pu changer.
	 */
	static pending() {

		const member = this.wrapper.dataset.seriesPlanMember;
		const chosen = this.chosen.get(member);

		const replaced = (chosen?.replaced.has(this.wrapper.dataset.seriesPlanStored) === true);

		if(replaced === false || chosen.written) {
			this.chosen.delete(member);
		}

		return replaced ? chosen.shown : null;

	}

	/**
	 * Le geste fini, le nombre de mois s'écrit sur l'adhésion s'il a changé. brushEnd() ne le dit pas : au clavier, il
	 * revient à chaque répétition d'une flèche tenue.
	 */
	static save() {

		if(this.active() === false || MainBrush.gesture !== null || this.shown === this.saved) {
			return;
		}

		const member = this.wrapper.dataset.seriesPlanMember;

		if(member === undefined) {
			return;
		}

		const previous = this.chosen.get(member);
		const replaced = new Set(previous?.replaced).add(previous === undefined ? this.wrapper.dataset.seriesPlanStored : String(previous.shown));
		replaced.delete(String(this.shown));

		const chosen = {shown: this.shown, replaced: replaced, written: false};

		this.saved = this.shown;
		this.chosen.set(member, chosen);

		new Ajax.Query()
			.url('/structure/member:doUpdateSeriesMonths')
			.method('post')
			.body({
				id: member,
				viewSeriesMonths: this.shown
			})
			.fetch()
			.then(() => chosen.written = true);

	}

	/**
	 * L'instant d'un mois de l'axe, compté depuis le premier et pas forcément entier pendant un glissé : les mois n'ont
	 * pas tous le même nombre de jours, et la fenêtre en compte des mois.
	 */
	static at(month) {

		const rank = Math.max(0, Math.min(this.STEPS - 1, Math.floor(month)));

		return this.months[rank] + (month - rank) * (this.months[rank + 1] - this.months[rank]);

	}

	static apply(from, shown) {

		if(this.active() === false) {
			return;
		}

		shown = Math.max(this.MIN, Math.min(this.STEPS, Math.round(Number.isFinite(shown) ? shown : 12)));
		from = Math.max(0, Math.min(this.STEPS - shown, Number.isFinite(from) ? from : 0));

		this.from = from;
		this.shown = shown;

		const wrapper = this.wrapper;
		const first = this.at(from);
		const last = this.at(from + shown);
		const total = this.months[this.STEPS] - this.months[0];

		this.paintWindow((first - this.months[0]) / total, (last - first) / total);

		// Ce que la règle et les gestes de series.js lisent : la durée montrée, et le lundi de la semaine où elle commence.
		// Les instants sont des minuits du serveur : le jour se lit à midi en UTC, qui tombe le même jour quel que soit le
		// fuseau du navigateur, comme Series.isoWeek()
		const rank = (new Date((first + 43200) * 1000).getUTCDay() + 6) % 7;
		const monday = Math.round(first - rank * 86400);

		wrapper.dataset.duration = String(Math.round(last - first));
		wrapper.dataset.days = String(Math.round((last - first) / 86400));
		wrapper.dataset.start = String(monday);
		wrapper.dataset.offset = String(Math.round(monday - first));
		this.paintDensity(shown);

		// Seules les lignes qui portent une étendue se masquent : celles des saisons voisines de Séries, une série de la
		// saison affichée restant à l'écran même sans barre dans la fenêtre, sur Séries comme sur Récoltes
		wrapper.qsa('[data-series-plan-first]', row => {
			this.toggle(row, parseInt(row.dataset.seriesPlanLast) <= first || parseInt(row.dataset.seriesPlanFirst) >= last);
		});

		this.titles(wrapper);
		this.paintBrush(shown);

	}

	/**
	 * La largeur et le décalage de chaque frise, en fractions de l'axe. Une variable écrite sur #series-wrapper se
	 * recalculerait sur chacun de ses nœuds, plus de 16 000 sur une saison de 374 séries, à chaque image d'un glissé. Les
	 * deux règles ne visent que les frises, l'en-tête et le quadrillage, et leurs valeurs ne se transmettent pas aux
	 * enfants. Elles décalent par la marge et la position plutôt que par `translate`, qui ferait de chaque frise un
	 * contexte d'empilement : la règle de semaine (series.css), qui passe aujourd'hui sous les étapes, les couvrirait.
	 *
	 * La feuille sert tout le document et ne vise que le dernier plan démarré, par son numéro : un panneau d'espèce
	 * ouvert par-dessus une page à frise démarre le sien, et la page dessous garde sa fenêtre dans ses variables, que
	 * seriesPlan.css lit.
	 */
	static paintWindow(start, span) {

		const wrapper = this.wrapper;

		if(this.windowRules === null) {

			const sheet = new CSSStyleSheet();

			sheet.replaceSync('#series-wrapper {} #series-wrapper {}');
			document.adoptedStyleSheets = [...document.adoptedStyleSheets, sheet];

			this.windowRules = Array.from(sheet.cssRules);

		}

		if(this.windowWrapper !== wrapper) {

			if(this.windowWrapper !== null && this.windowWrapper.isConnected) {
				this.windowWrapper.style.setProperty('--series-plan-start', String(this.windowLast.start));
				this.windowWrapper.style.setProperty('--series-plan-span', String(this.windowLast.span));
			}

			this.windowWrapper = wrapper;
			wrapper.dataset.seriesPlanWindow = String(++this.windowCount);

			const scope = '#series-wrapper.series-plan[data-series-plan-window="'+ this.windowCount +'"]';
			const [season, track] = this.windowRules;

			season.selectorText = scope +' div.series-timeline-season';
			track.selectorText = scope +' :is(div.series-plan-track, div.series-plan-grid > div.series-grid)';

		}

		this.windowLast = {start, span};

		const [season, track] = this.windowRules.map(rule => rule.style);
		const width = (100 / span) +'%';
		const offset = (start / span * -100) +'%';

		season.width = width;
		season.marginLeft = offset;
		track.width = width;
		track.left = offset;

	}

	/**
	 * La place d'un mois et d'une semaine se compte sur la largeur de la frise, mesurée au rendu et à chaque
	 * redimensionnement, rapportée aux mois montrés : sous 3.5 rem, le mois passe à l'initiale ; sous 1 rem, une semaine
	 * ne garde son numéro que sur les multiples de cinq et de dix et aux bords (util-graduation-sparse).
	 */
	static paintDensity(shown) {

		const wrapper = this.wrapper;

		if(this.width === undefined || this.width === 0) {

			this.width = wrapper.qs(':is(.series-item-planning-timeline, .series-item-harvesting-weeks)')?.getBoundingClientRect().width ?? 0;

			// Sur Séries, la piste de l'axe garde sa largeur minimale (seriesPlan.css) : des colonnes qui la font dépasser
			// font défiler le tableau de côté, et lui seul. Mesuré ici, à chaque réglage et à chaque largeur de fenêtre, sans
			// la marque, qui étend les lignes à leur contenu et se mesurerait elle-même. Le quadrillage, placé sur la largeur
			// visible, prend la largeur qui défile
			if(wrapper.classList.contains('series-item-planning-wrapper')) {

				const scrollLeft = wrapper.scrollLeft;

				delete wrapper.dataset.seriesPlanOverflow;

				const scrolled = wrapper.scrollWidth;

				if(scrolled > wrapper.clientWidth + 1) {
					wrapper.style.setProperty('--series-plan-scrolled', scrolled +'px');
					wrapper.dataset.seriesPlanOverflow = '';
					wrapper.scrollLeft = scrollLeft;
				}

			}

		}

		if(this.width === 0) {
			return;
		}

		const unit = rem();
		const month = this.width / shown;
		const short = (month < 3.5 * unit);

		if(short !== ('seriesPlanShort' in wrapper.dataset)) {
			if(short) {
				wrapper.dataset.seriesPlanShort = '';
			} else {
				delete wrapper.dataset.seriesPlanShort;
			}
		}

		const sparse = (month * 12 / 52 < unit);

		wrapper.qsa('.series-season-weeks', weeks => {
			if(weeks.classList.contains('util-graduation-sparse') !== sparse) {
				weeks.classList.toggle('util-graduation-sparse', sparse);
			}
		});

	}

	static toggle(node, out) {

		if(out && node.dataset.seriesPlanOut === undefined) {
			node.dataset.seriesPlanOut = '';
		} else if(out === false && node.dataset.seriesPlanOut !== undefined) {
			delete node.dataset.seriesPlanOut;
		}

	}

	/**
	 * Une espèce, ou une semaine dans les tris par date, n'a plus de titre quand aucune de ses lignes ne se voit, par la
	 * fenêtre ou par le filtre. La fenêtre ne masque aucune série de la saison : ses totaux sont ceux de la saison
	 * entière, que le filtre en masque ou non.
	 */
	static titles(wrapper) {

		if(wrapper.classList.contains('series-plan') === false) {
			return;
		}

		const groups = new Map();

		wrapper.qsa('.series-item[data-plant]:not(.series-item-title)', row => {

			const key = (row.dataset.weekGroup !== undefined) ? 'week-'+ row.dataset.weekGroup : 'plant-'+ row.dataset.plant;

			if(groups.has(key) === false) {
				groups.set(key, []);
			}

			groups.get(key).push(row);

		});

		wrapper.qsa('.series-item-title', title => {

			const key = (title.dataset.weekGroup !== undefined) ? 'week-'+ title.dataset.weekGroup : 'plant-'+ title.dataset.plant;
			const rows = groups.get(key) ?? [];

			if(rows.length === 0) {
				return;
			}

			this.toggle(title, rows.every(row => row.dataset.seriesPlanOut !== undefined || row.classList.contains('hide')));

			// Les séries des saisons voisines, rangées autour de celles de l'espèce, n'entrent ni dans ses totaux ni dans sa
			// récolte, qui sont ceux de la saison affichée
			const season = rows.filter(row => row.dataset.seriesPlanOther === undefined);

			// Chaque colonne, montrée ou non : un réglage la fait paraître sans rien recalculer
			title.qsa('[data-series-plan-total]', cell => this.total(cell, season));

			// Récoltes : l'échelle des barres et le cumul suivent les séries que le filtre garde
			const curve = title.qs('[data-series-plan-curve]');

			if(curve !== null) {
				this.harvest(curve, season.filter(row => row.classList.contains('hide') === false));
			}

			// Séries : la récolte par semaine de l'espèce suit de même les séries de la saison que l'écran montre
			const weekly = title.qs('[data-series-plan-weekly]');

			if(weekly !== null) {
				this.weekly(weekly, season.filter(row => row.classList.contains('hide') === false));
			}

		});

	}

	static total(cell, rows) {

		const column = cell.dataset.seriesPlanColumn;
		const sum = {};

		rows.forEach(row => {

			const source = row.qs('[data-series-plan-column="'+ column +'"]');

			if(source === null) {
				return;
			}

			let values;

			try {
				values = JSON.parse(source.dataset.seriesPlanSum);
			} catch(e) {
				return;
			}

			Object.entries(values ?? {}).forEach(([key, value]) => {
				sum[key] = (sum[key] ?? 0) + Number(value);
			});

		});

		let lines;

		switch(cell.dataset.seriesPlanTotal) {
			case 'area' :
				lines = this.areaLines(sum);
				break;
			case 'time' :
				lines = this.timeLines(sum);
				break;
			case 'money' :
				lines = this.moneyLines(sum);
				break;
			default :
				lines = this.unitLines(sum);
		}
		const html = lines.map(line => '<div>'+ line +'</div>').join('');

		// Comparé à la dernière chaîne écrite, comme les courbes de harvest() : innerHTML relit l'espace insécable d'une
		// unité en &nbsp;, et chaque image d'un glissé réécrirait le total, puis recalculerait le style de toute la page
		if((this.totals.get(cell) ?? cell.innerHTML) !== html) {
			cell.innerHTML = html;
		}

		this.totals.set(cell, html);

	}

	/**
	 * Récoltes, sur les séries d'une espèce que l'écran montre : chaque barre se met à l'échelle de la plus haute semaine
	 * de ces séries dans la même unité, et la ligne de l'espèce trace leur cumul dans l'unité la plus fréquente de leurs
	 * cultures, des kilos aux bottes à égalité. Des bottes ne s'additionnent pas à des kilos : une culture d'une autre
	 * unité garde ses barres et reste hors du cumul. L'attendu se cumule sur toute la saison, le récolté jusqu'à la
	 * semaine en cours comprise, avec sa part de l'attendu jusque-là.
	 */
	static harvest(curve, rows) {

		const cultures = this.harvestCultures(rows);

		const tops = {};

		cultures.forEach(culture => {
			culture.weeks.forEach(week => {
				tops[culture.unit] = Math.max(tops[culture.unit] ?? 0, week.expected, week.done);
			});
		});

		cultures.forEach(culture => {

			const top = tops[culture.unit] ?? 0;

			if(culture.block === null || top <= 0) {
				return;
			}

			culture.block.style.setProperty('--series-plan-top', String(top));

			const text = this.perWeek(culture.unit, top);
			const max = culture.block.closest('.series-plan-graph').qs('.util-bars-max');

			if(max.textContent !== text) {
				max.textContent = text;
			}

		});

		// Comparé à la dernière chaîne écrite et non à innerHTML, que le navigateur relit autrement (<path></path>) : sinon
		// chaque image d'un glissé réécrirait toutes les courbes
		const html = this.harvestCurve(curve, cultures);

		if(this.curves.get(curve) !== html) {
			this.curves.set(curve, html);
			curve.innerHTML = html;
		}

	}

	/**
	 * La récolte des lignes, une culture chacune, que `CultivationUi::getHarvestByWeek()` pose sur sa ligne : son unité,
	 * et l'attendu et le récolté de chacune de ses semaines. Le bloc de ses barres, sur Récoltes, reçoit l'échelle.
	 */
	static harvestCultures(rows) {

		const cultures = [];

		rows.forEach(row => {

			if(row.dataset.seriesPlanHarvest === undefined) {
				return;
			}

			// Lue une fois par ligne : titles() repasse à chaque image d'un glissé de la fenêtre
			let harvest = this.harvests.get(row);

			if(harvest === undefined) {
				harvest = JSON.parse(row.dataset.seriesPlanHarvest);
				this.harvests.set(row, harvest);
			}

			cultures.push({
				unit: harvest.unit,
				// Les barres de la ligne, que seul Récoltes dessine
				block: row.qs('.series-item-harvesting-weeks .series-plan-weeks'),
				weeks: harvest.weeks.map(([expected, done], position) => ({ts: harvest.start + position * this.WEEK, expected: expected, done: done}))
			});

		});

		return cultures;

	}

	// L'unité la plus fréquente des cultures, à égalité la première dans l'ordre des kilos aux bottes : des bottes ne
	// s'additionnent pas à des kilos
	static harvestUnit(cultures) {

		const counts = {kg: 0, unit: 0, bunch: 0};

		cultures.forEach(culture => counts[culture.unit]++);

		return Object.keys(counts).reduce((best, candidate) => (counts[candidate] > counts[best]) ? candidate : best);

	}

	// Le maximum d'une échelle de barres, « 12 kg / sem. »
	static perWeek(unit, top) {
		const value = (this.labels.units?.[unit] ?? '{value}').replace('{value}', this.number(Math.round(top * 10) / 10));
		return (this.labels.perWeek ?? '{value}').replace('{value}', value);
	}

	// Les instants sont des lundis à minuit du serveur, qu'un changement d'heure décale d'une heure : une semaine se
	// reconnaît à son jeudi
	static weekKey(ts) {
		return Math.floor((ts + this.WEEK / 2) / this.WEEK);
	}

	/**
	 * Séries, sur la ligne d'une espèce : la récolte par semaine de ses séries de la saison que l'écran montre, dans l'unité
	 * la plus fréquente de leurs cultures. Une semaine vaut son attendu, ou son récolté quand il le dépasse. Elle est dessinée
	 * en aire lissée dans la teinte de la récolte, plus pâle après la semaine en cours : la ligne de l'espèce ne porte qu'un
	 * fond, sous lequel se lisent les frises de ses séries.
	 */
	static weekly(track, rows) {

		const cultures = this.harvestCultures(rows);
		const unit = this.harvestUnit(cultures);

		const heights = {};
		const starts = {};

		cultures.filter(culture => culture.unit === unit).forEach(culture => {
			culture.weeks.forEach(week => {
				const k = this.weekKey(week.ts);
				starts[k] ??= week.ts;
				heights[k] = (heights[k] ?? 0) + Math.max(week.expected, week.done);
			});
		});

		const keys = Object.keys(starts).map(Number);

		// L'échelle est celle des semaines de la fenêtre : une semaine hors champ écraserait l'aire qu'on voit. Celles qui
		// la dépassent s'arrêtent au sommet de l'aire
		const shownFrom = this.months[Math.max(0, Math.floor(this.from))];
		const shownTo = this.months[Math.min(this.STEPS, Math.ceil(this.from + this.shown))];
		const visible = keys.filter(k => starts[k] + this.WEEK > shownFrom && starts[k] < shownTo);
		const top = Math.max(0, ...(visible.length > 0 ? visible : keys).map(k => heights[k]));

		let html = '';

		if(keys.length > 0 && top > 0) {

			const first = Math.min(...keys);
			const last = Math.max(...keys);

			const axis = this.months[0];
			const length = this.months[this.STEPS] - axis;
			const x = ts => Math.round((ts - axis) / length * 10000) / 100;

			// Le sommet s'arrête à 12 % du haut de la ligne
			const y = value => Math.round((100 - Math.min(1, value / top) * 88) * 10) / 10;

			// Une portion par suite de semaines qui récoltent, posée à zéro au début de sa première semaine et à la fin de sa
			// dernière : une semaine sans récolte ne porte pas d'aire
			let area = '';
			let points = [];

			for(let k = first; k <= last + 1; k++) {

				const start = starts[first] + (k - first) * this.WEEK;

				if((heights[k] ?? 0) > 0) {

					if(points.length === 0) {
						points.push([x(start), 100]);
					}

					points.push([x(start + this.WEEK / 2), y(heights[k])]);

				} else if(points.length > 0) {

					points.push([x(start), 100]);
					area += this.smooth(points) +' L'+ points[0][0] +',100 Z ';
					points = [];

				}

			}

			// La semaine en cours compte avec ce qui est passé, comme sur la courbe de Récoltes
			const now = x(parseInt(track.dataset.seriesPlanNow) + this.WEEK);

			// Le dégradé et les deux découpes se nomment par un identifiant unique dans le document, gardé d'un appel à l'autre
			// pour que la comparaison à la dernière écriture ne réécrive pas chaque piste à chaque glissé
			let id = this.fills.get(track);

			if(id === undefined) {
				id = 'series-plan-fill-'+ (++this.fillCount);
				this.fills.set(track, id);
			}

			const part = (name, from, to) => '<clipPath id="'+ id +'-'+ name +'"><rect x="'+ from +'" y="0" width="'+ Math.max(0, to - from) +'" height="100"/></clipPath>';
			const paint = (name) => '<path class="series-plan-fill-'+ name +'" d="'+ area.trim() +'" fill="url(#'+ id +')" clip-path="url(#'+ id +'-'+ name +')"/>';

			html = '<svg class="series-plan-fill" viewBox="0 0 100 100" preserveAspectRatio="none">'
				+ '<defs>'
				+ '<linearGradient id="'+ id +'" x1="0" y1="0" x2="0" y2="1"><stop offset="0" class="series-plan-fill-top"/><stop offset="1" class="series-plan-fill-bottom"/></linearGradient>'
				+ part('past', 0, now) + part('next', now, 100)
				+ '</defs>'
				+ paint('past') + paint('next')
				+ '</svg>';

		}

		// Comparé à la dernière écriture, comme la courbe : un glissé ne réécrit que ce qui change
		if(this.curves.get(track) !== html) {
			this.curves.set(track, html);
			track.innerHTML = html;
		}

	}

	// Une courbe lissée qui ne dépasse jamais ses points (interpolation monotone de Fritsch et Carlson) : une semaine sans
	// récolte reste à zéro, sans creux ni bosse inventés entre deux semaines
	static smooth(points) {

		const n = points.length;
		const dx = [];
		const slopes = [];
		const tangents = [];

		for(let i = 0; i < n - 1; i++) {
			dx[i] = points[i + 1][0] - points[i][0];
			slopes[i] = (points[i + 1][1] - points[i][1]) / dx[i];
		}

		tangents[0] = slopes[0];
		tangents[n - 1] = slopes[n - 2];

		for(let i = 1; i < n - 1; i++) {
			tangents[i] = (slopes[i - 1] * slopes[i] <= 0) ? 0 : 3 * (dx[i - 1] + dx[i]) / ((2 * dx[i] + dx[i - 1]) / slopes[i - 1] + (dx[i] + 2 * dx[i - 1]) / slopes[i]);
		}

		const round = value => Math.round(value * 100) / 100;

		let d = 'M'+ points[0][0] +','+ points[0][1];

		for(let i = 0; i < n - 1; i++) {

			const [x0, y0] = points[i];
			const [x1, y1] = points[i + 1];

			d += ' C'+ round(x0 + dx[i] / 3) +','+ round(y0 + tangents[i] * dx[i] / 3) +' '+ round(x1 - dx[i] / 3) +','+ round(y1 - tangents[i + 1] * dx[i] / 3) +' '+ x1 +','+ y1;

		}

		return d;

	}

	static harvestCurve(curve, cultures) {

		const key = ts => this.weekKey(ts);
		const WEEK = this.WEEK;

		const unit = this.harvestUnit(cultures);

		const expected = {};
		const done = {};
		const starts = {};

		cultures.filter(culture => culture.unit === unit).forEach(culture => {
			culture.weeks.forEach(week => {
				const k = key(week.ts);
				starts[k] ??= week.ts;
				expected[k] = (expected[k] ?? 0) + week.expected;
				done[k] = (done[k] ?? 0) + week.done;
			});
		});

		const keys = Object.keys(starts).map(Number);

		const sum = values => Object.values(values).reduce((total, value) => total + value, 0);
		const top = Math.max(sum(expected), sum(done));

		if(keys.length === 0 || top <= 0) {
			return '';
		}

		const first = Math.min(...keys);
		const last = Math.max(...keys);
		const now = key(parseInt(curve.dataset.seriesPlanNow));

		const axis = this.months[0];
		const length = this.months[this.STEPS] - axis;

		// Un centième de l'axe vaut un peu moins d'une demi-journée sur trente-six mois
		const x = ts => Math.round((ts - axis) / length * 10000) / 100;
		const y = value => Math.round((100 - value / top * 92) * 10) / 10;

		const start = x(starts[first]);
		const pointsExpected = [[start, 100]];
		const pointsDone = [[start, 100]];

		let sumExpected = 0;
		let sumDone = 0;
		let due = 0;

		for(let k = first; k <= last; k++) {

			const end = x(starts[first] + (k - first + 1) * WEEK);

			sumExpected += expected[k] ?? 0;
			pointsExpected.push([end, y(sumExpected)]);

			// Ce qui est récolté cette semaine compte déjà, et l'attendu de la semaine avec lui
			if(k <= now) {
				sumDone += done[k] ?? 0;
				due += expected[k] ?? 0;
				pointsDone.push([end, y(sumDone)]);
			}

		}

		const path = points => 'M'+ points.map(point => point[0] +','+ point[1]).join(' L');

		let svg = '<svg class="series-plan-curve-svg" viewBox="0 0 100 100" preserveAspectRatio="none">';

		if(sumExpected > 0) {
			svg += '<path class="series-plan-curve-expected" d="'+ path(pointsExpected) +'"/>';
		}

		const end = pointsDone[pointsDone.length - 1][0];

		if(pointsDone.length > 1) {
			svg += '<path class="series-plan-curve-done" d="'+ path(pointsDone.concat([[end, 100]])) +' Z"/>';
			svg += '<path class="series-plan-curve-done-line" d="'+ path(pointsDone) +'"/>';
		}

		svg += '</svg>';

		// La part après le dessin, qu'elle recouvre sans ordre d'empilement ; sous un pour cent, elle se lirait « 0 % »
		const share = (due > 0) ? Math.round(sumDone / due * 100) : 0;

		if(share > 0) {
			const level = pointsDone[pointsDone.length - 1][1];
			svg += '<span class="series-plan-curve-share" style="--series-plan-share-x: '+ end +'%; --series-plan-share-y: '+ level +'%">'+ (this.labels.share ?? '{value}').replace('{value}', String(share)) +'</span>';
		}

		return svg;

	}

	// La langue de la page, comme commercialisation/pass/static/js/offer.js
	static locale() {
		return document.documentElement.lang || 'fr';
	}

	static number(value) {
		return visibleThousands(new Intl.NumberFormat(this.locale(), {maximumFractionDigits: 4}).format(Math.round(value * 10000) / 10000));
	}

	// Comme CultivationUi::getAreaSummary() sur la ligne d'une espèce, la valeur placée sans l'objectif
	static areaLines(sum) {

		const lines = [];

		[['length', 'lengthTarget', this.labels.lengthUnit], ['area', 'areaTarget', this.labels.areaUnit]].forEach(([value, target, unit]) => {

			const done = sum[value] ?? 0;
			const expected = sum[target] ?? 0;

			if(expected > 0) {
				lines.push(this.number(done) +'\u00a0'+ unit);
			}

		});

		return lines;

	}

	// Comme TaskUi::convertTime(), en heures et minutes
	static timeLines(sum) {

		const time = sum.time ?? 0;

		if(time <= 0) {
			return [];
		}

		let hours = Math.trunc(time);
		let minutes = Math.round((time - hours) * 60);

		if(minutes === 60) {
			minutes = 0;
			hours++;
		}

		return ['<span><span class="task-time-hours">'+ hours +'</span><small class="task-time-hour">h</small><span class="task-time-minutes">'+ String(minutes).padStart(2, '0') +'</span></span>'];

	}

	// Comme \util\TextUi::money() à l'euro près, séparateur des milliers compris (PlantForecastPanel.money() de forecast.js)
	static moneyLines(sum) {

		const value = sum.money ?? 0;

		return (value > 0) ? [visibleThousands(new Intl.NumberFormat(this.locale(), {style: 'currency', currency: 'EUR', maximumFractionDigits: 0}).format(value))] : [];

	}

	// Comme UnitUi::getValue() en abrégé
	static unitLines(sum) {

		return Object.entries(sum)
			.filter(([, value]) => value !== 0)
			.map(([unit, value]) => (this.labels.units?.[unit] ?? '{value}\u00a0'+ unit).replace('{value}', this.number(value)));

	}

	static paintBrush(shown) {

		const brush = qs('#series-plan-bar .util-brush');

		if(brush === null) {
			return;
		}

		brush.style.setProperty('--util-brush-from', String(Math.round(this.from * 1000) / 1000));
		brush.style.setProperty('--util-brush-shown', String(shown));

		const length = brush.qs('.util-brush-length');
		const text = (this.labels.length ?? '{value}').replace('{value}', String(shown));

		if(length !== null && length.textContent !== text) {
			length.textContent = text;
		}

	}

	// La fenêtre garde sa largeur et vient montrer le mois en cours, au tiers de sa largeur
	static today() {

		const now = Date.now() / 1000;
		let month = this.months.findIndex((start, rank) => rank < this.STEPS && now < this.months[rank + 1]);

		if(month === -1) {
			month = 12;
		}

		this.apply(month - Math.floor(this.shown / 3), this.shown);
		this.keep();

	}

}

MainBrush.register('#series-plan-bar', SeriesPlan);

// Écoutés à la remontée, après brushEnd() que la piste joue au lâcher. Une flèche tenue finit quand on la relâche, ou quand
// le bord perd le focus avant
['pointerup', 'pointercancel', 'keyup', 'focusout'].forEach(type => {
	document.delegateEventListener(type, '#series-plan-bar .util-brush-track', () => SeriesPlan.save(), {capture: false});
});

// Une rotation du téléphone change la place des mois : la largeur se remesure
window.addEventListener('resize', () => {
	if(SeriesPlan.active()) {
		SeriesPlan.width = undefined;
		SeriesPlan.paintDensity(SeriesPlan.shown);
	}
});

document.delegateEventListener('click', '#series-plan-bar [data-series-plan-today]', () => SeriesPlan.today());

// La console d'affichage de Séries, que le jeton Affichage ouvre à la place de la fiche d'une série : elle prend
// #place-sheet, que `SeriesPlaceSheet` vide en la fermant, et que la fiche remplace en entier en s'ouvrant (place:sheet).
class SeriesPlanConsole {

	static isOpen() {
		return qs('#place-sheet.series-plan-console') !== null;
	}

	static open() {

		const template = qs('#series-plan-console');
		const sheet = qs('#place-sheet');

		if(template === null || sheet === null) {
			return;
		}

		SeriesPlaceSheet.close();

		delete sheet.dataset.series;
		sheet.className = 'util-card series-plan-console';
		sheet.replaceChildren(template.content.cloneNode(true));

		this.sync();
		this.mark(true);

	}

	// Récoltes et Temps de travail, que le gabarit nomme : ils ne rendent que leurs colonnes allumées et se rechargent
	static table() {
		return qs('#series-plan-console')?.dataset.display ?? null;
	}

	// Les réglages de l'écran : ceux que Séries porte sur #series-wrapper, ceux d'un autre tableau sur le gabarit
	static settings() {

		if(this.table() !== null) {
			return new Set(qs('#series-plan-console').dataset.settings.split(' ').filter(setting => setting !== ''));
		}

		return SeriesPlan.readSettings();

	}

	// Les interrupteurs et le retour au défaut disent les réglages de l'écran, que le gabarit a rendus au chargement
	static sync(settings = this.settings()) {

		if(settings === null) {
			return;
		}

		qsa('#place-sheet [data-series-plan-column]', node => {
			if(this.isShown(settings, node) !== node.classList.contains('field-switch-on')) {
				node.toggleSwitch();
			}
		});

		// Une série garde au moins une ligne de détail : le dernier interrupteur allumé de la section ne s'éteint pas
		const lines = Array.from(qsa('#place-sheet [data-series-plan-column]'))
			.filter(node => this.LINES.includes(node.dataset.seriesPlanColumn));
		const linesShown = lines.filter(node => this.isShown(settings, node));

		lines.forEach(node => node.classList.toggle('disabled', linesShown.length === 1 && linesShown[0] === node));

		qs('#place-sheet [data-series-plan-console-reset]', link => {
			const defaults = link.dataset.seriesPlanConsoleReset.split(',');
			link.hidden = (defaults.length === settings.size && defaults.every(setting => settings.has(setting)));
		});

		// `hide` et non `hidden` : le `display` de la rangée du deck l'emporte sur celui que le navigateur donne à `[hidden]`
		qsa('#place-sheet [data-series-plan-kept-list]', row => row.classList.toggle('hide', settings.has('otherTasks') === false));

	}

	// Les lignes de détail d'une série (`Member::SERIES_LINES`)
	static LINES = ['noName', 'variety', 'soil'];

	// Le nom de la série se garde à l'envers (`Member::NO_NAME`) : son interrupteur est allumé quand le réglage manque
	static isShown(settings, node) {
		return settings.has(node.dataset.seriesPlanColumn) !== (node.dataset.seriesPlanInverse !== undefined);
	}

	static read() {
		return Array.from(qsa('#place-sheet [data-series-plan-column]'))
			.filter(node => node.classList.contains('field-switch-on') !== (node.dataset.seriesPlanInverse !== undefined))
			.map(node => node.dataset.seriesPlanColumn);
	}

	static close() {

		if(this.isOpen()) {
			SeriesPlaceSheet.close();
		}

		this.mark(false);

	}

	static mark(open) {
		qs('[data-series-plan-console]', chip => chip.classList.toggle('is-active', open));
	}

	// Chaque réglage bascule l'écran sur place (`SeriesPlan.switchSettings()`), puis s'enregistre pour la personne avec
	// tous les réglages allumés, une liste vide les éteignant tous.
	static display(columns) {

		// Récoltes et Temps de travail se redessinent au retour de l'enregistrement (`reload()`)
		if(this.table() !== null) {
			qs('#series-plan-console').dataset.settings = columns.join(' ');
			this.sync(new Set(columns));
			this.save(columns);
			return;
		}

		// Les autres interventions, les séries des saisons voisines et les colonnes de chiffres ne sont lues qu'allumées
		// (`CultivationUi::getPlanTasks()`, `CultivationUi::getOthers()`, `CultivationUi::getPlanNumbers()`) : quand la page
		// ne les porte pas, les allumer recharge l'écran au retour de l'enregistrement. Le témoin est un attribut que pose
		// le serveur, pas le réglage, que la console change aussitôt : un second clic avant le retour ne doit pas annuler le
		// rechargement. Éteintes, les saisons voisines quittent la page (`SeriesPlan.switchSettings()`).
		const absent = SeriesPlan.wrapper.dataset.seriesPlanAbsent.split(' ');

		this.reloadAfterSave = (
			(columns.includes('otherTasks') && SeriesPlan.wrapper.dataset.seriesPlanTasks === undefined) ||
			(columns.includes('otherSeasons') && SeriesPlan.wrapper.dataset.seriesPlanOthers === undefined) ||
			columns.some(column => absent.includes(column))
		);

		// La console d'abord : le plan ne recalcule son style qu'une fois, pour elle et pour lui
		this.sync(new Set(columns));
		SeriesPlan.switchSettings(columns);

		this.save(columns);

	}

	// Les réglages à enregistrer, quand un enregistrement est déjà parti : un seul à la fois, pour que le dernier geste
	// arrive le dernier, avec tous ceux qu'on a touchés entre-temps
	static wanted = null;
	static sending = false;
	static reloadAfterSave = false;

	static save(columns) {

		this.wanted = columns;

		if(this.sending) {
			return;
		}

		this.sending = true;

		const sent = this.wanted;
		this.wanted = null;

		const table = this.table();

		const done = () => {

			this.sending = false;

			if(this.wanted !== null) {
				this.save(this.wanted);
			} else if(table !== null || this.reloadAfterSave) {
				this.reloadAfterSave = false;
				this.reload();
			}

		};

		new Ajax.Query()
			.url('/series/index:doUpdateColumns')
			.body({
				id: qs('#place-sheet').dataset.structure,
				columns: sent.join(','),
				...(table === null ? {} : {display: table})
			})
			.fetch()
			.then(done, done);

	}

	// Les actions des autres interventions, toutes à chaque geste, ajouter ou retirer une action réécrivant la liste
	// entière : l'écran se recharge au retour, les points de la frise se recomposant sur les seules actions gardées
	static readActions() {
		return Array.from(qsa('#place-sheet [data-series-plan-kept]')).map(node => parseInt(node.dataset.seriesPlanKept));
	}

	static saveActions(actions) {

		const sheet = qs('#place-sheet');

		// Un enregistrement refusé garde l'écran et son message d'erreur : seul un succès recharge
		let failed = false;

		sheet.addEventListener('ajaxAfterFetch', e => failed = Boolean(e.detail.failed), {once: true});

		new Ajax.Query(sheet)
			.url('/series/index:doUpdateActions')
			.body({
				id: sheet.dataset.structure,
				actions: JSON.stringify(actions)
			})
			.fetch()
			.then(() => {
				if(failed === false) {
					this.reload();
				}
			});

	}

	// Le tableau se redessine sur ses réglages enregistrés, à sa place dans la page, et la console ouverte le reste,
	// comme la fermeture d'un panneau recharge l'écran (lime.js)
	static reload() {

		const open = this.isOpen();

		// `columns` de l'adresse s'est appliqué à l'arrivée : relu ici, il réécrirait les réglages qu'on vient d'enregistrer
		history.removeArgument('columns');

		Lime.History.saveScroll(Lime.History.currentTimestamp);

		const query = new Ajax.Query();
		query.headers.set('x-requested-history', Lime.History.currentTimestamp);

		query
			.method('get')
			.url(location.href)
			.fetch()
			.then(() => {
				if(open) {
					this.open();
				}
			});

	}

}

// La fiche d'une série remplace la console : le jeton Affichage redevient fermé
document.delegateEventListener('click', '[data-series-plan-sheet]', () => SeriesPlanConsole.mark(false));

document.delegateEventListener('click', '[data-series-plan-console]', function() {

	if(SeriesPlanConsole.isOpen()) {
		SeriesPlanConsole.close();
	} else {
		SeriesPlanConsole.open();
	}

});

document.delegateEventListener('click', '#place-sheet [data-series-plan-console-close]', () => SeriesPlanConsole.close());

document.delegateEventListener('click', '#place-sheet [data-series-plan-column]', function() {

	if(this.classList.contains('disabled')) {
		return;
	}

	this.toggleSwitch();

	SeriesPlanConsole.display(SeriesPlanConsole.read());

});

// Le menu des actions à ajouter s'ouvre sous `body`, hors de la console : son entrée se cherche partout
document.delegateEventListener('click', '[data-series-plan-kept-add]', function() {
	SeriesPlanConsole.saveActions([...SeriesPlanConsole.readActions(), parseInt(this.dataset.seriesPlanKeptAdd)]);
});

document.delegateEventListener('click', '#place-sheet [data-series-plan-kept-remove]', function() {
	const action = parseInt(this.dataset.seriesPlanKeptRemove);
	SeriesPlanConsole.saveActions(SeriesPlanConsole.readActions().filter(kept => kept !== action));
});

document.delegateEventListener('click', '#place-sheet [data-series-plan-console-reset]', function() {
	SeriesPlanConsole.display(this.dataset.seriesPlanConsoleReset.split(','));
});

// La loupe d'une série ouvre sa fiche à droite, celle du plan d'assolement (`SeriesPlaceSheet`, place.js) avec ses
// semaines en frise, et la referme quand elle est déjà la sienne
document.delegateEventListener('click', '[data-series-plan-sheet]', function(e) {

	e.preventDefault();

	const row = this.closest('.series-item');

	if(row.classList.contains('place-sheet-selected')) {
		SeriesPlaceSheet.close();
	} else {
		SeriesPlaceSheet.open(row, { frieze: true });
	}

});

document.delegateEventListener('click', '[data-series-plan-numbers-toggle]', () => SeriesPlan.toggleNumbers());

// Le seuil du téléphone de seriesPlan.css, passé en tournant l'appareil, montre ou masque le linéaire et le chiffre
// d'affaires
window.matchMedia('not all and (min-width: 768px)').addEventListener('change', () => {
	if(SeriesPlan.active()) {
		SeriesPlan.refit();
	}
});

/*
 * Le mode « Modifier » de Séries, que son jeton ouvre à droite d'Affichage (`CultivationUi::getPlanEdit()`) : les cases
 * à cocher paraissent, la loupe de chaque série laisse la place à ses gestes (modifier, dupliquer, supprimer), et le
 * linéaire, la surface et l'objectif de rendement se modifient sur place, dans les colonnes que l'Affichage montre :
 * le mode n'en ajoute aucune (décidé le 2026-12-05).
 *
 * Une cellule modifiable nomme sa case (`data-series-plan-quick`), une par champ et pour le rendement par unité, rendue
 * une fois dans un gabarit : la case n'est recopiée dans la cellule qu'au premier clic, pas dans chacune des centaines
 * de lignes. Elle enregistre par la saisie rapide de la série ou de la culture, dont la réponse redessine les chiffres
 * de chaque ligne de la série (index.v.php, planQuick) ; les totaux et la récolte de l'espèce se refont ensuite ici.
 * Entrée enregistre puis ouvre la même colonne sur la ligne suivante, Tab et Maj+Tab la case suivante ou précédente,
 * parmi celles que l'écran montre.
 *
 * Chaque écriture d'un autre geste recharge la page, une suppression comprise : le mode est gardé par structure dans
 * l'onglet (sessionStorage), et revient au rechargement. Sans stockage, il s'éteint au rechargement.
 */
class SeriesPlanEdit {

	static next = null;
	static row = null;

	static start(wrapper) {

		this.next = null;
		this.row = null;

		if(wrapper.dataset.seriesPlanEdit !== undefined && this.isKept(wrapper.dataset.structure)) {
			this.enter(wrapper);
		}

	}

	static isKept(structure) {

		try {
			return sessionStorage.getItem('series-plan-edit-'+ structure) !== null;
		} catch(e) {
			return false;
		}

	}

	static keep(structure, on) {

		try {
			on ? sessionStorage.setItem('series-plan-edit-'+ structure, '1') : sessionStorage.removeItem('series-plan-edit-'+ structure);
		} catch(e) {
		}

	}

	static toggle(wrapper) {

		if(wrapper.dataset.seriesPlanEdit === 'on') {
			this.leave(wrapper);
		} else {
			this.enter(wrapper);
		}

	}

	static enter(wrapper) {

		wrapper.dataset.seriesPlanEdit = 'on';
		this.keep(wrapper.dataset.structure, true);
		this.mark(true);
		this.actions(wrapper);

		// Le mode saisit le linéaire, que le téléphone masque hors du mode (seriesPlan.css) : la frise se remesure
		SeriesPlan.refit();

	}

	static leave(wrapper) {

		wrapper.qsa('.series-plan-quick.util-quick-inline-open', box => MainQuickInline.escape(box));

		wrapper.dataset.seriesPlanEdit = 'off';
		this.keep(wrapper.dataset.structure, false);
		this.mark(false);

		// Les cases cochées partiraient avec la barre de groupe, que rien ne montrerait plus
		if(wrapper.qs('.series-item-planning-checkbox:checked') !== null) {
			wrapper.qsa('.series-item-planning-checkbox:checked', node => node.checked = false);
			Series.changeSelection();
		}

		SeriesPlan.refit();

	}

	static mark(on) {

		qs('[data-series-plan-edit-toggle]', chip => {
			chip.classList.toggle('is-active', on);
			chip.qsa('[data-series-plan-edit-label]', label => label.hidden = (label.dataset.seriesPlanEditLabel === 'on') !== on);
		});

	}

	// Les gestes de chaque série, recopiés une fois par ligne, que seriesPlan.css ne montre que dans le mode
	static actions(wrapper) {

		const template = qs('#series-plan-actions');

		if(template === null) {
			return;
		}

		wrapper.qsa('.series-item[data-series-plan-actions]:not([data-series-plan-actions-done])', row => {

			const allowed = row.dataset.seriesPlanActions.split(' ');
			const group = document.createElement('span');
			group.className = 'series-plan-actions';

			template.content.querySelectorAll('[data-series-plan-action]').forEach(action => {

				if(allowed.includes(action.dataset.seriesPlanAction) === false) {
					return;
				}

				const node = action.cloneNode(true);

				['href', 'post-id'].forEach(attribute => {
					if(node.hasAttribute(attribute)) {
						node.setAttribute(attribute, node.getAttribute(attribute).replace('{id}', row.dataset.series));
					}
				});

				group.append(node);

			});

			row.qs(':scope > .series-item-planning-details')?.append(group);
			row.dataset.seriesPlanActionsDone = '';

		});

	}

	static open(cell) {

		let box = cell.qs(':scope > .series-plan-quick');

		if(box === null) {

			const template = qs('#series-plan-quick-'+ cell.dataset.seriesPlanQuick);

			if(template === null) {
				return;
			}

			box = template.content.firstElementChild.cloneNode(true);
			box.removeAttribute('id');
			box.dataset.series = cell.closest('.series-item').dataset.series;
			box.qs('input[name="id"]').value = cell.dataset.seriesPlanQuickId;
			box.qs('input[type="number"]').defaultValue = cell.dataset.seriesPlanQuickValue;
			box.firstElementChild.replaceChildren(...cell.childNodes);

			cell.replaceChildren(box);

		}

		this.raise(cell.closest('.series-item'));

		MainQuickInline.open(box);

	}

	// Une ligne de Séries rogne ce qui la déborde (content-visibility, seriesPlan.css) : celle de la case ouverte passe
	// devant ses voisines, et la case et son refus débordent en entier
	static raise(row) {

		if(this.row !== row) {
			this.row?.classList.remove('series-plan-quick-row');
		}

		this.row = row;
		row.classList.add('series-plan-quick-row');

	}

	// Entrée et Tab enregistrent ce qui a changé, puis ouvrent la case suivante une fois la réponse arrivée
	static chain(field, e) {

		const box = field.closest('.series-plan-quick');
		const cell = box.closest('[data-series-plan-quick]');

		e.preventDefault();

		if(box.dataset.quickInlineSending !== undefined) {
			return;
		}

		// Entrée enregistre et ferme la case, Tab passe à la case voisine
		const target = (e.key === 'Enter') ? null : {
			row: cell.closest('.series-item').id,
			setting: cell.dataset.seriesPlanSetting,
			step: e.shiftKey ? 'previous' : 'next'
		};

		if(MainQuickInline.changed(box) === false) {
			MainQuickInline.close(box);
			if(target !== null) {
				this.go(target);
			}
		} else if(box.dataset.quickInlineRefused !== MainQuickInline.values(box)) {
			this.next = target;
			box.qs('.util-quick-inline-field', form => form.requestSubmit());
		}

	}

	static go(target) {

		const wrapper = SeriesPlan.wrapper;
		const current = wrapper?.qs('#'+ target.row +' [data-series-plan-quick][data-series-plan-setting="'+ target.setting +'"]') ?? null;

		if(current === null) {
			return;
		}

		const cells = Array.from(wrapper.qsa('.series-item-body [data-series-plan-quick]'))
			.filter(cell => cell.checkVisibility());

		const cell = cells[cells.indexOf(current) + (target.step === 'previous' ? -1 : 1)];

		if(cell !== undefined) {
			cell.scrollIntoView({block: 'nearest'});
			this.open(cell);
		}

	}

	// La réponse a redessiné les chiffres des lignes de la série : leur récolte par semaine se relit, et les totaux de
	// l'espèce se refont
	static sent(box, failed) {

		const next = this.next;
		this.next = null;

		if(failed || SeriesPlan.active() === false) {
			return;
		}

		SeriesPlan.wrapper.qsa('.series-item[data-series="'+ box.dataset.series +'"]', row => SeriesPlan.harvests.delete(row));
		SeriesPlan.titles(SeriesPlan.wrapper);

		if(next !== null) {
			this.go(next);
		}

	}

}

document.delegateEventListener('click', '[data-series-plan-edit-toggle]', () => {
	qs('#series-wrapper[data-series-plan-edit]', wrapper => SeriesPlanEdit.toggle(wrapper));
});

// L'appui long sur une série, au téléphone (listPress.js), ouvre le mode avant de cocher sa case
document.addEventListener('listpress', e => {

	const wrapper = e.target.closest('#series-wrapper[data-series-plan-edit="off"]');

	if(wrapper !== null) {
		SeriesPlanEdit.enter(wrapper);
	}

});

document.delegateEventListener('click', '#series-wrapper [data-series-plan-quick-open]', function(e) {

	e.preventDefault();

	SeriesPlanEdit.open(this.closest('[data-series-plan-quick]'));

});

document.delegateEventListener('keydown', '#series-wrapper .series-plan-quick input[type="number"]', function(e) {

	if(e.key === 'Enter' || e.key === 'Tab') {
		SeriesPlanEdit.chain(this, e);
	}

});

// Une réponse qui remplace la case la détache : le détail porte encore le formulaire, dont closest() remonte la branche
document.addEventListener('ajaxAfterFetch', e => {

	const box = e.detail.trigger?.closest('.series-plan-quick') ?? null;

	if(box !== null) {
		SeriesPlanEdit.sent(box, e.detail.failed !== false);
	}

});
