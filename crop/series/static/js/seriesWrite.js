/*
 * La frise d'une production dans le formulaire de création d'une série (CultivationUi::getFrise()).
 *
 * Les dates se comptent ici, sur les durées que la page donne (data-durations, une semaine par ligne de cinq
 * nombres : pépinière, croissance, récolte, puis les fermes de la pépinière et de la récolte) : glisser la série
 * ne fait aucune requête. series:durations n'est relu qu'au changement d'implantation ou de mode.
 *
 * Une semaine se compte depuis la semaine 1 de la saison d'où part la frise, en semaines ISO l'une après l'autre :
 * 1 et plus cette année-là, la 53e comprise quand elle existe, 0 et moins l'année d'avant. Les durées ont 52
 * semaines : la 53e lit celles de la 52.
 *
 * Tant que rien n'est saisi à la main, la semaine d'implantation commande les autres, si la source a des durées.
 * Une récolte par mois n'est pas recalculée ; une pépinière ou une récolte dont la source n'a pas la durée glisse
 * avec l'implantation. Une autre semaine saisie dans la tuile de la récolte ou d'une autre étape arrête le calcul
 * jusqu'à « Revenir aux semaines proposées ». Changer l'implantation, au rail comme dans sa tuile, décale alors
 * toutes les dates.
 */
class SeriesWrite {
	// Les durées comptent 52 semaines, comme celles des fermes : la semaine 53 lit la 52
	static WEEKS = 52;
	// L'écart en semaines au-delà duquel une culture passée de la structure ne dit plus rien de la semaine choisie
	static HISTORY_WINDOW = 4;
	// L'écart au plus entre une semaine d'implantation sans récolte et celle qui lui prête la sienne (durationsAt()),
	// le même que pour une série passée : un mois, celui que le lissage des durées mêle déjà à son voisin
	// (CultivationSetting::MONTH_SMOOTHING_KERNEL)
	static NEIGHBOUR_WINDOW = 4;

	// Chaque étape a sa marque sur le rail : le point de la pépinière, celui de l'implantation et la barre de la récolte
	static RANGES = {'semis-pepiniere': 'seedling', 'plantation': 'growth', 'semis-direct': 'growth', 'harvest': 'harvest'};

	static rangeOf(step) {
		return this.RANGES[step];
	}

	static start(frise) {

		if(frise.dataset.seriesWriteStarted !== undefined) {
			return;
		}

		frise.dataset.seriesWriteStarted = '';
		// Une récolte prévue par mois reste ce qu'elle est tant qu'on ne la change pas : rien ne la compte à sa place. Une
		// production existante non plus : son assistant est caché (retour 163), il ne recalcule donc rien sans le dire
		frise.manual = (
			frise.qs('[data-series-write-harvest-months]') !== null ||
			this.hidden(frise)
		);
		frise.durations = JSON.parse(frise.dataset.durations);
		frise.reloads = 0;

		frise.qsa('[data-quick-inline-open]', opener => opener.tabIndex = 0);

		// quickInline.js ouvre et ferme la boîte d'une tuile sans prévenir, et de plusieurs façons (clic, Entrée,
		// sortie, Échap, ouverture d'une autre boîte) : la sélection suit sa classe (select()). Lime.Dropdown ne dit pas
		// non plus la fermeture d'un calendrier, que son bouton lit dans data-dropdown-display (closeWeek())
		new MutationObserver(records => {

			this.select(frise);

			records
				.filter(record => record.attributeName === 'data-dropdown-display' && record.target.hasAttribute('data-dropdown-display') === false)
				.map(record => record.target)
				.filter(line => line.matches('[data-series-write-tile] .field-week-line'))
				.forEach(line => this.closeWeek(line));

		}).observe(frise.qs('[data-series-write-tiles]'), {subtree: true, attributes: true, attributeFilter: ['class', 'data-dropdown-display']});

		// Un changement d'année remplace le calendrier dans sa liste, que Lime.Dropdown porte sous <body> tant qu'elle est ouverte
		if(this.isItinerary(frise)) {
			frise.qsa('[data-series-write-tile]', tile => {
				const list = Lime.Dropdown.getListFromButton(tile.qs('.field-week-line'));
				new MutationObserver(() => this.boundCalendar(frise, tile, list)).observe(list, {childList: true});
			});
		}

		this.render(frise);
		this.updateNotes(frise.firstParent('[data-series-write-notes]'));

		// Une production ajoutée au formulaire arrive sans ses durées (series:addPlant), et sans implantation tant
		// qu'on n'en choisit pas : son premier choix les lit (reload()). Une production enregistrée n'en a pas l'usage
		// (hidden())
		if(frise.durations === null && this.seedling(frise) !== '' && this.hidden(frise) === false) {
			this.reload(frise, null);
		}

	}

	// ---- Le nombre de plants et la récolte prévue -----------------------------------------------------------

	// Sous l'espacement et sous le rendement d'une production (SeriesUi::addFromPlant()), d'après la surface de
	// la série : vides tant qu'il manque un terme
	static updateNotes(plant) {

		if(plant === null) {
			return;
		}

		const form = plant.firstParent('form');
		const texts = JSON.parse(plant.dataset.seriesWriteNotes);
		// Un terme nul, négatif ou non saisi laisse la note vide : aucune surface ni densité ne s'en déduit
		const number = (node, parse) => {
			const value = (node === null) ? NaN : parse(node.value);
			return (value > 0) ? value : null;
		};
		const value = (name, parse = parseFloat) => number(form.qs('[name="'+ name +'"]'), parse);
		const field = (name, parse = parseFloat) => number(plant.qs('[name^="'+ name +'["]'), parse);

		const use = form.qs('[name="use"]:checked')?.value ?? null;
		const length = (use === 'bed') ? value('lengthTarget', parseInt) : null;
		const bedWidth = value('bedWidth', parseInt);
		const alleyWidth = value('alleyWidth', parseInt) ?? 0;

		let area;

		switch(use) {

			case 'bed' :
				area = (length !== null && bedWidth !== null) ? length * (bedWidth + alleyWidth) / 100 : null;
				break;

			case 'block' :
				area = value('areaTarget', parseInt);
				break;

			default :
				area = null;

		}

		let plants = null;

		if(plant.qs('[name^="distance["]')?.value === 'density') {

			const density = field('density');
			plants = (area !== null && density !== null) ? area * density : null;

		} else {

			const plantSpacing = field('plantSpacing');
			const rows = field('rows', parseInt);
			const rowSpacing = field('rowSpacing');

			if(use === 'bed' && length !== null && plantSpacing !== null && rows !== null) {
				plants = length * 100 / plantSpacing * rows;
			} else if(use === 'block' && area !== null && plantSpacing !== null && rowSpacing !== null) {
				plants = area * 10000 / (plantSpacing * rowSpacing);
			}

		}

		const format = n => visibleThousands(n.toLocaleString(document.documentElement.lang || 'fr'));
		const plural = (pair, n) => pair[n > 1 ? 1 : 0];

		if(plants !== null) {
			plants = Math.round(plants);
		}

		plant.qsa('.series-write-plants-note', note => {

			if(plants === null) {
				note.innerHTML = '';
			} else {
				note.innerHTML = (use === 'bed')
					? plural(texts.plantsBed, plants).replace('{value}', format(plants)).replace('{length}', format(length))
					: plural(texts.plantsBlock, plants).replace('{value}', format(plants)).replace('{area}', format(area));
			}

			note.classList.toggle('hide', plants === null);

		});

		const yieldExpected = field('yieldExpected');
		const unit = plant.qs('[name^="mainUnit["]').value;
		const harvest = (area !== null && yieldExpected !== null) ? Math.round(area * yieldExpected) : null;

		plant.qsa('.series-write-harvest-note', note => {

			note.innerHTML = (harvest === null) ? '' : texts.harvest.replace('{value}', plural(texts.units[unit], harvest).replace('{value}', format(harvest)));
			note.classList.toggle('hide', harvest === null);

		});

		this.updatePlan(plant);

	}

	// ---- Le dessin de la planche -----------------------------------------------------------------------------

	// À droite des mesures d'une production (CropUi::getDistanceRubrics()), d'après l'utilisation et les largeurs de la
	// série. Le serveur le dessine (series:densityPlan), comme pour le calculateur des densités, un quart de seconde
	// après la dernière frappe et seulement si les mesures ont changé. Seule la réponse aux dernières mesures s'applique
	static updatePlan(plant) {

		const box = plant.qs('[data-crop-write-plan]');

		if(box === null) {
			return;
		}

		const form = plant.firstParent('form');
		const value = name => form.qs('[name="'+ name +'"]')?.value ?? '';
		const field = name => plant.qs('[name^="'+ name +'["]')?.value ?? '';

		const query = new URLSearchParams({
			structure: value('structure'),
			use: form.qs('[name="use"]:checked')?.value ?? '',
			bedWidth: value('bedWidth'),
			alleyWidth: value('alleyWidth'),
			rows: field('rows'),
			plantSpacing: field('plantSpacing'),
			rowSpacing: field('rowSpacing'),
			stagger: plant.qs('[name^="stagger["]:checked')?.value ?? ''
		}).toString();

		if(box.dataset.query === query) {
			return;
		}

		box.dataset.query = query;

		clearTimeout(box.timer);

		// Sans contexte, donc sans le verrou d'Ajax.Query, qui refuserait la lecture de mesures arrivées pendant la précédente
		box.timer = setTimeout(() => new Ajax.Query()
			.method('get')
			.url('/series/series:densityPlan?'+ query)
			.fetch()
			.then(json => {

				if(box.dataset.query === query) {
					box.renderInner(json.plan);
					plant.qs('.crop-write-implantation-stagger')?.classList.toggle('hide', json.stagger === false);
				}

			}), 250);

	}

	// ---- Les semaines --------------------------------------------------------------------------------------

	static season(frise) {
		return parseInt(frise.dataset.season);
	}

	// L'axe compte les semaines ISO l'une après l'autre depuis la semaine 1 de la saison, au rang de UtilWeekSet : une
	// année qui a une semaine 53 la garde, la semaine 1 de la suivante vient après elle
	static origin(frise) {
		return UtilWeekSet.getIndex(this.season(frise) +'-W01') - 1;
	}

	// Une semaine qui n'existe pas, comme la 53 d'une année qui n'en a que 52, ne se lit pas
	static parse(frise, value) {

		const index = UtilWeekSet.getIndex(value);

		return (index === null) ? null : index - this.origin(frise);

	}

	static format(frise, index) {
		return UtilWeekSet.getWeek(this.origin(frise) + index);
	}

	static weekOf(frise, index) {
		return parseInt(this.format(frise, index).substring(6, 8));
	}

	static yearOf(frise, index) {
		return parseInt(this.format(frise, index).substring(0, 4));
	}

	static monday(frise, index) {
		return new Date(UtilWeekSet.ORIGIN + (this.origin(frise) + index) * 7 * UtilWeekSet.DAY);
	}

	// La semaine ISO d'un jour, ramenée sur l'axe de la frise
	static indexOf(frise, date) {
		return Math.floor((date.getTime() - UtilWeekSet.ORIGIN) / (7 * UtilWeekSet.DAY)) - this.origin(frise);
	}

	// Le mois d'une semaine sur l'axe, compté depuis janvier de la saison
	static monthOf(frise, index) {
		const date = this.monday(frise, index);
		return (date.getUTCFullYear() - this.season(frise)) * 12 + date.getUTCMonth() + (date.getUTCDate() - 1) / 31;
	}

	// ---- Les bornes d'un itinéraire ------------------------------------------------------------------------

	static isItinerary(frise) {
		return frise.dataset.bounds !== undefined;
	}

	// La première et la dernière semaine qu'une étape peut prendre à l'enregistrement (\sequence\Flow::getSeasonBounds()).
	// Modifier un itinéraire refuse en plus, avec son message, une implantation décalée de trop de semaines d'un coup ou qui
	// sortirait une autre intervention (\sequence\FlowLib::shiftFollowing()). Le cycle se choisit à la création, et ne
	// change plus ensuite. Une série n'a pas de bornes
	static bounds(frise) {

		if(this.isItinerary(frise) === false) {
			return [-Infinity, Infinity];
		}

		const form = frise.firstParent('form');
		const cycle = form.qs('[name="cycle"]:checked')?.value ?? form.qs('#series-create-plant-list').dataset.cycle;

		return JSON.parse(frise.dataset.bounds)[cycle].map(week => this.parse(frise, week));

	}

	// Le décalage demandé, réduit à ce qui garde ces semaines dans les bornes. Une semaine enregistrée au-delà n'y est
	// pas ramenée : elle reste, ou s'en rapproche
	static limit(frise, indexes, weeks) {

		const [lowest, highest] = this.bounds(frise);
		const placed = indexes.filter(index => index !== null);

		return Math.max(Math.min(weeks, Math.max(highest - Math.max(...placed), 0)), Math.min(lowest - Math.min(...placed), 0));

	}

	// Les semaines que l'implantation déplace avec elle (follow()) : le cycle s'arrête entier à la première qui touche une
	// borne, sans se déformer
	static cycleWeeks(frise, dates) {
		return [this.fixed(frise, 'semis-pepiniere') ? null : dates.seedling, dates.start, dates.harvestFrom, dates.harvestTo];
	}

	// Les mois des années que l'axe sait nommer (yearAxis()), toutes pour une série
	static namedMonths(frise) {

		const labels = this.texts(frise).years;

		if(labels === undefined) {
			return [-Infinity, Infinity];
		}

		const years = Object.keys(labels).map(year => parseInt(year));

		return [Math.min(...years) * 12, (Math.max(...years) + 1) * 12];

	}

	// ---- Les champs ----------------------------------------------------------------------------------------

	static suffix(frise) {
		return frise.dataset.suffix;
	}

	static plant(frise) {
		return frise.firstParent('.series-write-plant');
	}

	// Une implantation figée par une étape faite est postée par un champ caché (CultivationUi::getFriseSeedling())
	static seedling(frise) {
		return this.plant(frise).qs('[name="seedling'+ this.suffix(frise) +'"]:is(:checked, [type="hidden"])')?.value ?? '';
	}

	// Une pérenne enregistrée au-delà de sa première année n'a plus que sa récolte (Cultivation::isInstalled())
	static installed(frise) {
		return frise.dataset.seriesWriteInstalled !== undefined;
	}

	// Sans implantation choisie, la frise grisée attend le choix, sauf installée : elle n'en a plus à choisir
	static unset(frise) {
		return this.seedling(frise) === '' && this.installed(frise) === false;
	}

	static startAction(frise) {
		return this.seedling(frise) === 'sowing' ? 'semis-direct' : 'plantation';
	}

	static field(frise, name) {
		return frise.qs('input.field-week-value[name="'+ name +'"]');
	}

	static actionField(frise, fqn) {
		return this.field(frise, 'actions'+ this.suffix(frise) +'['+ fqn +']');
	}

	// Le champ semaine d'une étape d'implantation
	static stepName(frise, step) {
		return 'actions'+ this.suffix(frise) +'['+ step +']';
	}

	static get(frise, name) {
		const field = this.field(frise, name);
		return field === null ? null : this.parse(frise, field.value);
	}

	static set(frise, name, index) {

		const field = this.field(frise, name);

		if(field === null) {
			return;
		}

		const wrapper = field.firstParent('.field-week-wrapper');
		const number = wrapper.qs('[data-fallback="weekNumber"]');

		// Vidé, le champ garde l'année de la saison, comme à l'ouverture du formulaire (CultivationUi::getFriseActionTile()) :
		// son calendrier s'ouvre sur cette année (DateField.openWeekSelector())
		field.value = (index === null) ? '' : this.format(frise, index);
		number.value = (index === null) ? '' : this.weekOf(frise, index);
		wrapper.qs('[data-fallback="year"]', node => node.value = (index === null) ? this.season(frise) : this.yearOf(frise, index));

		DateField.updateWeeks(number);

	}

	static dates(frise) {

		const suffix = this.suffix(frise);
		const seedling = this.seedling(frise);

		return {
			seedling: seedling === 'young-plant' ? this.get(frise, 'actions'+ suffix +'[semis-pepiniere]') : null,
			start: seedling === '' ? null : this.get(frise, 'actions'+ suffix +'['+ this.startAction(frise) +']'),
			...this.harvestDates(frise)
		};

	}

	// La récolte prévue est la liste de semaines du champ de sa tuile (FormUi::weeks()), trous compris, qu'une récolte
	// figée n'a pas
	static harvestWrapper(frise) {
		return frise.qs('[data-series-write-tile="harvest"] .field-weeks-wrapper');
	}

	// Ses semaines sur l'axe, dans l'ordre, sa première et sa dernière
	static harvestDates(frise) {

		const wrapper = this.harvestWrapper(frise);
		const weeks = (wrapper === null) ? [] : [...new Set(DateField.getWeekSet(wrapper).getValues().map(week => this.parse(frise, week)))].sort((a, b) => a - b);

		return {
			harvestWeeks: weeks,
			harvestFrom: weeks[0] ?? null,
			harvestTo: weeks[weeks.length - 1] ?? null,
		};

	}

	// Les plages de semaines qui se suivent, [première, dernière]
	static harvestRuns(weeks) {

		const runs = [];

		weeks.forEach(index => {
			if(runs.length > 0 && runs[runs.length - 1][1] === index - 1) {
				runs[runs.length - 1][1] = index;
			} else {
				runs.push([index, index]);
			}
		});

		return runs;

	}

	// Les semaines postées, que le champ repeint (DateField.saveWeeks())
	static setHarvestWeeks(frise, weeks) {

		const wrapper = this.harvestWrapper(frise);

		if(wrapper !== null) {
			DateField.saveWeeks(wrapper, new UtilWeekSet(weeks.map(index => this.format(frise, index))));
		}

	}

	// Une récolte d'un seul tenant, de from à to
	static setHarvest(frise, from, to) {

		const weeks = [];

		if(from !== null && to !== null) {
			for(let index = from; index <= Math.max(from, to); index++) {
				weeks.push(index);
			}
		}

		this.setHarvestWeeks(frise, weeks);

	}

	// ---- Les durées ----------------------------------------------------------------------------------------

	static source(frise) {
		return frise.qs('[data-series-write-source]').dataset.seriesWriteSource;
	}

	// Une production enregistrée n'a pas d'assistant (retour 163) : ni durées, ni saisons, ni aperçu
	static hidden(frise) {
		return frise.qs('[data-series-write-source]').dataset.seriesWriteSourceHidden !== undefined;
	}

	// Choisir une source dans la liste de l'assistant, ou l'allumer sur la première qui donne des durées
	static chooseSource(frise, value) {

		const source = frise.qs('[data-series-write-source]');

		source.dataset.seriesWriteSource = value;
		this.sourceItems(frise).forEach(item => item.classList.toggle('selected', item.dataset.seriesWriteSourceValue === value));

		frise.dataset.sourceChosen = value;

		this.compute(frise);
		this.render(frise);

	}

	// Les entrées de la liste des sources, là où elle est : ouverte, Lime.Dropdown la porte sous <body>, et au téléphone,
	// en plein écran, elle n'est pas encore revenue dans la frise quand la fermeture rend la main
	static sourceItems(frise) {

		const source = frise.qs('[data-series-write-source]');
		const button = source.qs('[data-dropdown-id]');
		const list = source.qs('.dropdown-list') ?? (button === null ? null : qs('.dropdown-list[data-dropdown-id="'+ button.dataset.dropdownId +'-list"]'));

		return (list === null) ? [] : Array.from(list.qsa('[data-series-write-source-value]'));

	}

	// La première source qui reste et donne des durées : ses séries passées quand elles se proposent, puis le palier
	// d'altitude de la structure, ou son lieu sans palier, ou toutes les fermes sans climat ni palier ; aucune quand la
	// bibliothèque est fermée à la structure
	static firstSource(frise) {
		return this.sourceItems(frise).find(item => item.classList.contains('hide') === false && ['sequence', 'none'].includes(item.dataset.seriesWriteSourceValue) === false)?.dataset.seriesWriteSourceValue ?? null;
	}

	// Les durées d'un lieu de la bibliothèque à une semaine d'implantation, telles que le serveur les donne, et le
	// nombre de fermes de son échantillon
	static placeAt(frise, key, week) {

		const line = (frise.durations === null) ? null : ((frise.durations.places[key] ?? {})[Math.min(week, this.WEEKS)] ?? null);

		return line === null ?
			{seedling: null, growth: null, harvest: null, farms: 0, fallback: null, neighbour: null} :
			{seedling: line[0], growth: line[1], harvest: line[2], farms: line[1] !== null ? line[4] : line[3], fallback: null, neighbour: null};

	}

	// Ce qui complète les séries passées et un itinéraire : le palier d'altitude de la structure, ou son lieu quand
	// elle n'a pas d'altitude (décidé le 2026-12-05), toutes les fermes quand elle n'a ni l'un ni l'autre, son lieu ne
	// se proposant plus alors (décidé le 2026-12-12)
	static complement(frise) {

		const altitude = frise.durations?.place?.altitude ?? null;
		const climate = frise.durations?.place?.climate ?? null;

		if(altitude !== null) {
			return 'altitude:'+ altitude;
		} else if(climate !== null) {
			return 'place';
		} else {
			return 'all';
		}

	}

	// Les lieux plus larges où une source stricte prend une étape qu'elle n'a pas, dans l'ordre : un palier d'altitude
	// passe d'abord par le climat de la structure, puis toutes les fermes (décidé le 2026-12-05)
	static fallbacks(frise, source) {

		const climate = frise.durations?.place?.climate ?? null;

		return [
			...((source.startsWith('altitude:') && climate !== null) ? [['climate', 'climate:'+ climate]] : []),
			['all', 'all'],
		];

	}

	// Les durées à une semaine d'implantation : la série passée la plus proche, à HISTORY_WINDOW semaines au plus
	// et la plus récente à égalité, puis complement(). Un palier d'altitude
	// ou un climat choisi ne se replie pas côté serveur, pour que la liste dise les fermes qu'il réunit seul ; une
	// étape qu'il n'a pas, faute de fermes, se prend sur le premier lieu de fallbacks() qui l'a, la pépinière d'un
	// côté, la croissance et la récolte ensemble de l'autre, pour que l'assistant propose toujours la série entière
	// quand une source plus large le peut. `fallback` nomme le plus large des lieux pris, null quand aucun ne l'a été.
	// Une semaine sans récolte, même repliée, prend la croissance et la récolte de la semaine d'implantation la plus
	// proche qui en a, à NEIGHBOUR_WINDOW semaines au plus, la plus tôt à égalité, dans la même source et avec le même
	// repli (décidé le 2026-12-06), ce que le serveur ne fait pas ; `neighbour` dit alors laquelle, et les fermes
	// sont celles de sa récolte
	static durationsAt(frise, source, week) {

		week = Math.min(week, this.WEEKS);

		const steps = this.durationsOwnAt(frise, source, week);

		if(steps.growth !== null && steps.harvest !== null || ['history', 'sequence', 'none'].includes(source) || frise.durations === null) {
			return steps;
		}

		const names = [null, ...this.fallbacks(frise, source).map(([name]) => name)];
		const keys = [source, ...this.fallbacks(frise, source).map(([, key]) => key)];

		for(let gap = 1; gap <= this.NEIGHBOUR_WINDOW; gap++) {

			for(const other of [week - gap, week + gap]) {

				const neighbour = (other - 1 + this.WEEKS) % this.WEEKS + 1;
				const lent = this.durationsOwnAt(frise, source, neighbour);

				if(lent.growth !== null && lent.harvest !== null) {

					// La pépinière reste celle de la semaine posée et la récolte vient de la voisine : le repli nommé est
					// le plus large des deux, la pépinière seulement en plant autoproduit, comme dans durationsOwnAt()
					const harvest = lent.fallbacks?.harvest ?? null;
					const seedling = (this.seedling(frise) === 'young-plant') ? (steps.fallbacks?.seedling ?? null) : null;

					return {
						...steps,
						growth: lent.growth,
						harvest: lent.harvest,
						farms: this.placeAt(frise, keys[names.indexOf(harvest)], neighbour).farms,
						fallback: names[Math.max(names.indexOf(harvest), names.indexOf(seedling))],
						fallbacks: {seedling: steps.fallbacks?.seedling ?? null, harvest: harvest},
						neighbour: neighbour,
					};

				}

			}

		}

		return steps;

	}

	// Les durées à cette semaine seule, sans emprunt à une autre (durationsAt())
	static durationsOwnAt(frise, source, week) {

		const durations = frise.durations;

		if(durations === null || ['sequence', 'none'].includes(source)) {
			return {seedling: null, growth: null, harvest: null, farms: 0, fallback: null, neighbour: null};
		}

		const row = (key) => this.placeAt(frise, key, week);

		if(source.startsWith('altitude:') || source.startsWith('climate:')) {

			const rows = [[null, row(source)], ...this.fallbacks(frise, source).map(([name, key]) => [name, row(key)])];
			const seedling = rows.findIndex(([, line]) => line.seedling !== null);
			const harvest = rows.findIndex(([, line]) => line.growth !== null && line.harvest !== null);
			// Une pépinière ne compte que là où elle sert, en plant autoproduit : ailleurs, son repli ne nomme rien
			const widest = rows[Math.max((this.seedling(frise) === 'young-plant') ? seedling : -1, harvest, 0)];

			return {
				seedling: (seedling === -1) ? null : rows[seedling][1].seedling,
				growth: (harvest === -1) ? rows[0][1].growth : rows[harvest][1].growth,
				harvest: (harvest === -1) ? rows[0][1].harvest : rows[harvest][1].harvest,
				farms: widest[1].farms,
				fallback: widest[0],
				fallbacks: {
					seedling: (seedling > 0) ? rows[seedling][0] : null,
					harvest: (harvest > 0) ? rows[harvest][0] : null,
				},
				neighbour: null,
			};

		}

		if(source !== 'history') {
			return {...row(source), neighbour: null};
		}

		let closest = null;
		let closestGap = null;

		durations.history.forEach(history => {

			let gap = Math.abs(history.week - week);
			gap = Math.min(gap, this.WEEKS - gap);

			if(gap > this.HISTORY_WINDOW) {
				return;
			}

			if(closest === null || gap < closestGap || (gap === closestGap && history.season > closest.season)) {
				closest = history;
				closestGap = gap;
			}

		});

		const complement = this.durationsAt(frise, this.complement(frise), week);
		const hasSeedling = (closest !== null && closest.seedling !== null);
		const hasHarvest = (closest !== null && closest.growth !== null && closest.harvest !== null);
		// Le repli ne se nomme que pour une étape prise dans complement(), la pépinière seulement en plant autoproduit
		const taken = [
			...((hasSeedling === false && this.seedling(frise) === 'young-plant') ? [complement.fallbacks?.seedling ?? null] : []),
			...(hasHarvest ? [] : [complement.fallbacks?.harvest ?? null]),
		];

		return {
			seedling: hasSeedling ? closest.seedling : complement.seedling,
			growth: hasHarvest ? closest.growth : complement.growth,
			harvest: hasHarvest ? closest.harvest : complement.harvest,
			farms: complement.farms,
			fallback: taken.includes('all') ? 'all' : (taken.includes('climate') ? 'climate' : null),
			neighbour: hasHarvest ? null : complement.neighbour,
		};

	}

	static hasHistoryAt(frise, week) {
		return (frise.durations !== null && frise.durations.history.some(history => {
			const gap = Math.abs(history.week - Math.min(week, this.WEEKS));
			return Math.min(gap, this.WEEKS - gap) <= this.HISTORY_WINDOW;
		}));
	}

	// La récolte que les durées de la source donnent à l'implantation, en semaines, ou null quand la source n'en a pas
	static proposal(frise) {

		const dates = this.dates(frise);

		if(dates.start === null) {
			return null;
		}

		const steps = this.durationsAt(frise, this.source(frise), this.weekOf(frise, dates.start));

		return (steps.growth === null || steps.harvest === null) ? null : {from: dates.start + steps.growth, to: dates.start + steps.growth + steps.harvest - 1};

	}

	// Compte la pépinière et la récolte depuis l'implantation, et dit si la récolte a été comptée. Une pépinière ou une
	// récolte dont la source n'a pas la durée glisse avec l'implantation depuis previous, sa semaine d'avant, trous
	// compris ; sans elle, rien ne leur dit d'où glisser et elles restent
	static compute(frise, previous = null) {

		const dates = this.dates(frise);

		if(frise.manual || dates.start === null) {
			return false;
		}

		const steps = this.durationsAt(frise, this.source(frise), this.weekOf(frise, dates.start));
		const shift = value => (value === null || previous === null) ? value : value + dates.start - previous;

		// Les semaines que le calcul pose ou décale, que render() fait entrer dans la fenêtre
		frise.revealed = [];

		if(this.seedling(frise) === 'young-plant' && this.fixed(frise, 'semis-pepiniere') === false) {
			this.set(frise, 'actions'+ this.suffix(frise) +'[semis-pepiniere]', steps.seedling === null ? shift(dates.seedling) : dates.start - steps.seedling);
			// Une pépinière que la source ne compte pas et que rien ne décale n'est pas calculée, et une pépinière vide
			// n'a pas de mois
			if((steps.seedling !== null || previous !== null) && this.dates(frise).seedling !== null) {
				frise.revealed.push(this.dates(frise).seedling);
			}
		}

		const proposal = this.proposal(frise);

		if(proposal === null) {
			if(previous !== null) {
				this.setHarvestWeeks(frise, dates.harvestWeeks.map(shift));
				const harvest = this.dates(frise);
				if(harvest.harvestFrom !== null) {
					frise.revealed.push(harvest.harvestFrom, harvest.harvestTo + 1);
				}
			}
			return false;
		}

		this.setHarvest(frise, proposal.from, proposal.to);
		frise.revealed.push(proposal.from, proposal.to + 1);

		return true;

	}

	// ---- Le rendu ------------------------------------------------------------------------------------------

	static texts(frise) {
		return JSON.parse(frise.dataset.texts);
	}

	// La semaine d'une tuile, en entier et en court (« s28 · 2026 ») : sous 450 px, la courte garde deux tuiles par
	// rangée (seriesWrite.css)
	static weekText(texts, name, values) {

		const fill = text => Object.entries(values).reduce((text, [key, value]) => text.replace('{'+ key +'}', value), text);
		const long = fill(texts[name]);
		const short = fill(texts[name +'Short']);

		return (long === short) ? long : '<span class="series-write-week-long">'+ long +'</span><span class="series-write-week-short">'+ short +'</span>';

	}

	// L'année d'une semaine sur une tuile ou sous le rail. La frise d'un itinéraire (CultivationUi::getFriseItineraryTexts())
	// la nomme par son écart à la saison de référence, qui n'est pas une vraie année : rien pour l'année n sur une tuile
	static yearTile(frise, year) {
		const labels = this.texts(frise).yearsTile;
		return (labels === undefined) ? year : labels[year - this.season(frise)];
	}

	static yearAxis(frise, year) {
		const labels = this.texts(frise).years;
		return (labels === undefined) ? year : labels[year - this.season(frise)];
	}

	// Une plage de la récolte, avec ses années quand la récolte en couvre deux : celles d'un itinéraire se nomment comme sur
	// ses autres tuiles (yearTile()), « 46 · n-1 à 4 »
	static harvestRange(frise, from, to, withYear) {

		const labels = JSON.parse(this.harvestWrapper(frise).dataset.labels);

		if(withYear === false || this.isItinerary(frise) === false) {
			return DateField.getWeekRangeLabel(labels, this.format(frise, from), this.format(frise, to), withYear);
		}

		const yearFrom = this.yearTile(frise, this.yearOf(frise, from));
		const yearTo = this.yearTile(frise, this.yearOf(frise, to));

		if(from === to) {
			return this.weekOf(frise, from) + yearFrom;
		}

		return labels.span
			.replace('{from}', this.weekOf(frise, from) + (yearFrom === yearTo ? '' : yearFrom))
			.replace('{to}', this.weekOf(frise, to) + yearTo);

	}

	// L'année de la récolte dans sa tuile, que renderSeasonAdded() passe à l'encre d'alerte loin de la dernière saison
	static yearMark(year) {
		return '<span data-series-write-year>'+ year +'</span>';
	}

	static render(frise) {

		const dates = this.dates(frise);
		const texts = this.texts(frise);

		// L'implantation montrée, d'où la tuile décale le reste quand elle la change (follow())
		frise.shownStart = dates.start;

		// Le refus d'une implantation sans semaine (écoute submit) tombe avec la semaine posée, quel que soit le geste qui
		// la pose : le champ semaine ne lance pas l'événement input qu'écoute form.js. Les deux tuiles d'implantation sont
		// visées, le refus restant sur l'ancienne quand l'implantation change entre l'envoi et la semaine. Le liseré du
		// bouton d'envoi tombe avec le dernier champ en faute, comme dans form.js
		if(dates.start !== null) {
			frise.qsa(':is([data-series-write-tile="semis-direct"], [data-series-write-tile="plantation"]).form-error-wrapper', tile => {
				const form = tile.firstParent('form');
				Lime.Alert.hideErrors(tile);
				if(form.qs('.form-error-wrapper') === null) {
					form.classList.remove('form-error');
				}
			});
		}

		// La liste montrée, à laquelle un clic dans le calendrier de la tuile se compare (onHarvestClick())
		frise.shownHarvest = dates.harvestWeeks.join();

		const end = (dates.harvestTo === null) ? null : dates.harvestTo + 1;

		// L'axe va d'octobre d'avant à juin d'après, étendu à l'ouverture aux dates de la série (plus bas)
		const anchors = [dates.seedling, dates.start, dates.harvestFrom, end].filter(index => index !== null);
		const monthOf = index => this.monthOf(frise, index);
		const [firstNamed, lastNamed] = this.namedMonths(frise);

		// Les mois que couvrent les dates, marge comprise, jusqu'où le glissé du fond fait défiler la frise (startPan())
		frise.span = (anchors.length === 0) ? null : [
			Math.max(firstNamed, Math.min(...anchors.map(index => Math.floor(monthOf(index)) - 1))),
			Math.min(lastNamed, Math.max(...anchors.map(index => Math.ceil(monthOf(index)) + 1)))
		];

		// L'axe se fixe au premier rendu, étendu aux dates de la série qui s'ouvre, puis ne bouge plus quand une étape se
		// pose à la main, même près d'un bord. Le glissé du fond le fait défiler (startPan()), une marque tirée contre un
		// bord aussi (startEdge()), et le calcul de l'assistant ou une étape déplacée aux flèches ou par sa tuile juste
		// assez pour se montrer (plus bas)
		if(frise.axis === undefined) {
			frise.axis = [Math.min(-3, frise.span?.[0] ?? -3), Math.max(18, frise.span?.[1] ?? 18)];
		}

		// Les semaines que l'assistant ou un itinéraire vient de calculer (compute()), et celle d'une étape déplacée aux
		// flèches ou par sa tuile, font défiler la fenêtre juste assez pour se montrer avec un mois de marge, sans la
		// recentrer : collée au bord, une marque y serait à moitié coupée, son libellé aussi. Elle garde sa largeur, celle
		// de l'ouverture, et ne s'étend que si ces seules semaines la dépassent. Pendant un glissé, seule la
		// marque tirée contre un bord la fait défiler (startEdge()) : la récolte qu'une implantation tirée entraîne hors
		// de la fenêtre se rejoint au glissé du fond (startPan())
		const revealed = frise.revealed ?? [];
		frise.revealed = [];

		if(revealed.length > 0 && frise.qs('[data-series-write-rail]').classList.contains('series-write-rail-dragging') === false) {

			const low = Math.max(firstNamed, Math.min(...revealed.map(index => Math.floor(monthOf(index)))) - 1);
			const high = Math.min(lastNamed, Math.max(...revealed.map(index => Math.ceil(monthOf(index)))) + 1);
			const width = Math.max(frise.axis[1] - frise.axis[0], high - low);

			if(low < frise.axis[0]) {
				frise.axis = [low, low + width];
			} else if(high > frise.axis[1]) {
				frise.axis = [high - width, high];
			}

		}

		const [first, last] = frise.axis;

		const months = last - first;
		frise.firstMonth = first;
		const position = index => (monthOf(index) - first) / months * 100;
		// L'aperçu de l'assistant se place sur le même axe (preview())
		frise.position = position;

		this.renderGraduation(frise, first, months);
		this.renderSeasons(frise, first, months);
		frise.qs('[data-series-write-grid]').style.setProperty('--series-write-months', months);

		const range = (name, from, to) => frise.qs('[data-series-write-range="'+ name +'"]', node => {

			if(from === null || to === null) {
				node.classList.add('hide');
				return;
			}

			node.classList.remove('hide');
			node.style.left = position(from) +'%';
			node.style.width = Math.max(position(to) - position(from), 0.5) +'%';

		});

		frise.qs('[data-series-write-range="growth"]', node => node.style.setProperty('--series-write-color', (this.seedling(frise) === 'sowing') ? node.dataset.colorSowing : node.dataset.colorPlanting));

		// Une pépinière sans plantation n'a pas d'étape à rejoindre : la plage s'arrête à son début, et son point couvre le
		// pointillé
		range('seedling', dates.seedling, dates.start ?? dates.seedling);
		range('growth', dates.start, dates.harvestFrom ?? (dates.start === null ? null : dates.start + 1));
		range('harvest', dates.harvestFrom, end);

		this.renderMarks(frise, dates, end, position);

		frise.qsa('[data-series-write-rail] [data-series-write-range]', node => node.classList.toggle('series-write-range-fixed', this.grip(frise, node) === null));

		// Les trous d'une récolte se lisent dans sa barre, plus pâles que ses semaines (--series-write-fill)
		frise.qs('[data-series-write-range="harvest"]', node => {

			const runs = this.harvestRuns(dates.harvestWeeks);

			if(runs.length < 2) {
				node.style.removeProperty('--series-write-fill');
				return;
			}

			const total = end - dates.harvestFrom;
			const at = index => (index - dates.harvestFrom) / total * 100 +'%';
			const stops = [];

			runs.forEach(([from, to], position) => {
				stops.push('var(--series-write-ink) '+ at(from) +' '+ at(to + 1));
				if(position < runs.length - 1) {
					stops.push('var(--series-write-gap) '+ at(to + 1) +' '+ at(runs[position + 1][0]));
				}
			});

			node.style.setProperty('--series-write-fill', 'linear-gradient(to right, '+ stops.join(', ') +')');

		});

		// Les tuiles, et la semaine qui les range (sortTiles())
		const ranks = new Map();

		frise.qsa('[data-series-write-tile]', tile => {

			const step = tile.dataset.seriesWriteTile;
			let value;
			let date = '';

			if(step === 'harvest') {

				// Une récolte d'une semaine, posée au rail (place()), se dit comme une étape, une récolte à trous ou à cheval
				// sur deux années par ses plages, avec leurs années si elle en couvre deux (harvestRange())
				const runs = this.harvestRuns(dates.harvestWeeks);

				if(runs.length === 0) {
					value = null;
				} else if(runs.length === 1 && dates.harvestFrom === dates.harvestTo) {
					value = this.weekText(texts, 'week', {week: this.weekOf(frise, dates.harvestFrom), year: this.yearMark(this.yearTile(frise, this.yearOf(frise, dates.harvestFrom)))});
				} else if(runs.length === 1 && this.yearOf(frise, dates.harvestFrom) === this.yearOf(frise, dates.harvestTo)) {
					value = this.weekText(texts, 'weeks', {from: this.weekOf(frise, dates.harvestFrom), to: this.weekOf(frise, dates.harvestTo), year: this.yearMark(this.yearTile(frise, this.yearOf(frise, dates.harvestTo)))});
				} else {

					const withYear = (this.yearOf(frise, dates.harvestFrom) !== this.yearOf(frise, dates.harvestTo));
					const ranges = runs.map(([from, to]) => this.harvestRange(frise, from, to, withYear)).join(', ');

					value = withYear ?
						this.weekText(texts, 'rangesYears', {ranges}) :
						this.weekText(texts, 'ranges', {ranges, year: this.yearMark(this.yearTile(frise, this.yearOf(frise, dates.harvestTo)))});

				}

				date = (end === null) ? '' : texts.until.replace('{date}', this.label(frise, new Date(this.monday(frise, end).getTime() - 864e5)));
				ranks.set(tile, dates.harvestFrom);

			} else {

				const index = this.get(frise, this.stepName(frise, step));
				// Une plantation qui attend sa semaine suit sa pépinière, et tient la tête sans elle, comme le semis : la frise
				// se lit dans l'ordre des gestes
				ranks.set(tile, index ?? (step === 'plantation' ? dates.seedling : null) ?? -Infinity);

				value = index === null ? null : this.weekText(texts, 'week', {week: this.weekOf(frise, index), year: this.yearTile(frise, this.yearOf(frise, index))});
				date = index === null ? '' : texts.from.replace('{date}', this.label(frise, this.monday(frise, index)));

			}

			tile.qs('[data-series-write-week]').innerHTML = (value === null) ? texts.choose : value;
			tile.qs('[data-series-write-date]').innerHTML = date;
			// Une étape sans semaine n'a rien à effacer
			tile.qs('[data-series-write-erase]', node => node.classList.toggle('hide', value === null));

		});

		this.sortTiles(frise, ranks);
		this.renderExpected(frise);

		this.select(frise);

		frise.classList.toggle('series-write-frise-unset', this.unset(frise));
		// Sans durées dans la source, il n'y a pas de semaines à proposer
		// Une production existante n'a pas d'assistant (retour 163) : rien à quoi revenir
		frise.qs('[data-series-write-manual]').classList.toggle('hide', frise.manual === false || this.proposal(frise) === null || this.hidden(frise));

		this.renderSource(frise, dates.start);

		// Sous « Vos séries précédentes », la médiane des fermes qui les complètent (complement()) reste en fond, de sa
		// pépinière à la fin de sa récolte : le menu vient d'être rendu, il peut avoir quitté cette source
		frise.qs('[data-series-write-median]', node => {

			const place = (dates.start === null || this.source(frise) !== 'history') ? null : this.durationsAt(frise, this.complement(frise), this.weekOf(frise, dates.start));
			const shown = (place !== null && place.growth !== null && place.harvest !== null);

			const from = shown ? Math.max(position(dates.start - ((this.seedling(frise) === 'young-plant' && place.seedling !== null) ? place.seedling : 0)), 0) : null;
			const to = shown ? Math.min(position(dates.start + place.growth + place.harvest), 100) : null;

			node.classList.toggle('hide', shown === false);

			if(shown) {
				node.style.left = from +'%';
				node.style.width = Math.max(to - from, 0) +'%';
			}

		});

		this.updateSeason(frise.firstParent('form'));

	}

	// La tuile choisie et sa marque sur le rail portent la même sélection, pour dire laquelle se règle. C'est la tuile
	// ouverte : au téléphone, sa saisie couvre les deux tuiles de sa rangée et ne dit plus laquelle elle modifie. Puis la
	// dernière tuile cliquée qui a une saisie, et sinon la première étape à choisir (firstStep()). La boîte du matériel
	// ouverte choisit sa tuile comme celle de la semaine
	static select(frise) {

		// Sans :has() dans un sélecteur passé au DOM : Firefox 115 ESR, le dernier des macOS 10.12 à 10.14, le refuse en
		// SyntaxError, et l'erreur arrêtait le rendu du panneau avant son pied et son bouton Enregistrer
		const open = Array.from(frise.querySelectorAll('[data-series-write-tile]')).find(tile => tile.qs('.util-quick-inline-open') !== null) ?? null;
		const tile = (frise.chosen === undefined) ? null : frise.qs('[data-series-write-tile="'+ frise.chosen +'"]:not(.hide)');
		const chosen = (tile !== null && tile.qs('.util-quick-inline') !== null) ? tile : null;
		const step = (open ?? chosen)?.dataset.seriesWriteTile ?? this.firstStep(frise);
		const range = (step === null) ? null : this.rangeOf(step);

		frise.selectedStep = step;
		frise.selectedRange = range;

		// Quitter la tuile Récolte lâche la récolte qui attendait sa fin (harvestPending())
		if(step !== 'harvest') {
			frise.harvestPending = null;
		}
		frise.qsa('[data-series-write-tile]', tile => {
			const selected = (tile.dataset.seriesWriteTile === step);
			tile.classList.toggle('util-figure-selected', selected);
		});
		frise.qsa('[data-series-write-range]', node => node.classList.toggle('series-write-range-selected', node.dataset.seriesWriteRange === range));
		this.selectGhost(frise);

		// Une étape sélectionnée qui attend sa semaine se pose à l'appui, avant que le navigateur ne choisisse de faire
		// défiler la page : tant qu'elle attend, le rail garde le doigt (seriesWrite.css), et la page ne défile pas
		// depuis un toucher qui pose
		const dates = this.dates(frise);
		const waiting = {
			'semis-pepiniere': dates.seedling,
			'harvest': dates.harvestFrom,
			[this.startAction(frise)]: dates.start,
		};
		frise.qs('[data-series-write-rail]', rail => rail.classList.toggle('series-write-rail-posing', step !== null && this.fixed(frise, step) === false && step in waiting && (waiting[step] === null || (step === 'harvest' && this.harvestPending(frise) !== null))));

	}

	// La série se pose dans l'ordre de ses étapes : la pépinière d'un plant autoproduit tant qu'elle n'a pas de semaine
	// (décidé le 2026-12-06), puis l'implantation, la seule étape que le rail déplace (moveTo()), même posée. Une étape
	// figée (fixed()) ne se choisit pas : rien alors. Allumé sur une frise vide, l'assistant pose la série entière d'un
	// clic depuis l'implantation (previewing()) : elle reste choisie, et la pépinière vient avec elle
	static firstStep(frise) {

		if(this.seedling(frise) === '') {
			return null;
		}

		if(
			this.seedling(frise) === 'young-plant' &&
			this.dates(frise).seedling === null &&
			this.fixed(frise, 'semis-pepiniere') === false &&
			(this.isAssisted(frise) === false || this.posed(frise))
		) {
			return 'semis-pepiniere';
		}

		return this.fixed(frise, this.startAction(frise)) ? null : this.startAction(frise);

	}

	// L'aperçu sous la souris est la marque d'une étape avant sa pose (placing())
	static selectGhost(frise) {
		const ghost = frise.qs('[data-series-write-ghost]');
		ghost.classList.toggle('series-write-range-selected', ghost.dataset.step !== undefined && this.rangeOf(ghost.dataset.step) === frise.selectedRange);
	}

	// Sous le rail, les semaines des étapes comme sous une série du plan de culture, par le même rendu (seriesMarks.js) :
	// les positions se calculent sur l'axe, et la seule lecture est la largeur de la piste. Une frise cachée, tant
	// qu'aucune implantation n'est choisie, n'a pas de largeur et rien à dater
	static renderMarks(frise, dates, end, position) {

		const layer = frise.qs('[data-series-write-marks]');
		// Une seule lecture, après les écritures de render() : la largeur de la piste, que le rendu ne change pas
		const width = layer.offsetWidth;
		const texts = this.texts(frise);

		if(width === 0) {
			layer.innerHTML = '';
			return;
		}

		const points = [[dates.seedling, dates.seedling], [dates.start, dates.start], [dates.harvestFrom, dates.harvestFrom], [end, dates.harvestTo]]
			.filter(([index]) => index !== null)
			.map(([index, week]) => ({
				ts: index * 604800,
				x: position(index) / 100 * width,
				label: texts.mark.replace('{week}', String(this.weekOf(frise, week)).padStart(2, '0'))
			}));

		SeriesMarks.render(layer, width, points, weeks => texts.span.replace('{value}', weeks));

	}

	static label(frise, date) {
		const texts = this.texts(frise);
		const day = (date.getUTCDate() === 1) ? texts.dayFirst : date.getUTCDate();
		return day +' '+ texts.months[date.getUTCMonth()] + (date.getUTCFullYear() !== this.season(frise) ? ' '+ date.getUTCFullYear() : '');
	}

	static renderGraduation(frise, first, months) {

		const letters = JSON.parse(frise.qs('[data-series-write-graduation]').dataset.months);
		const years = [];
		let marks = '';

		for(let month = first; month < first + months; month++) {

			const year = this.season(frise) + Math.floor(month / 12);
			const name = letters[(month % 12 + 12) % 12];

			marks += '<span class="util-graduation-mark">'+ name.substring(0, 1).toUpperCase() +'<span class="series-write-month-rest">'+ name.substring(1) +'</span></span>';

			if(years.length > 0 && years[years.length - 1][0] === year) {
				years[years.length - 1][1]++;
			} else {
				years.push([year, 1]);
			}

		}

		frise.qs('[data-series-write-graduation]').innerHTML = marks;

		// Chaque année s'écrit au début de ses mois, contre le trait de son 1er janvier, et se tait si elle n'y tient pas
		frise.qs('[data-series-write-years]', node => {
			node.innerHTML = years.map(year => '<span class="util-graduation-mark util-graduation-mark-key series-write-year" style="grid-column: span '+ year[1] +'">'+ this.yearAxis(frise, year[0]) +'</span>').join('');
			// Les débordements se lisent tous avant d'en vider aucun
			Array.from(node.qsa('.series-write-year'))
				.filter(year => year.scrollWidth > year.clientWidth)
				.forEach(year => year.textContent = '');
		});

		// Le trait de chaque 1er janvier, sur le rail par le quadrillage, et dessous jusqu'aux années
		let rules = '';
		let offset = 0;

		years.slice(0, -1).forEach(year => {
			offset += year[1];
			rules += '<i class="series-write-year-rule" style="left: '+ (offset / months * 100) +'%"></i>';
		});

		frise.qs('[data-series-write-grid]').innerHTML = rules;
		frise.qs('[data-series-write-year-rules]').innerHTML = rules;

	}

	// La saison de chaque mois de l'année de la série au-dessus du rail, sur l'axe de la graduation, les mois de même saison
	// réunis et nommés à partir de deux, sauf hors saison, que le pointillé dit seul (décidé le 2026-12-12). La source
	// choisie la donne, complement() sous ses séries précédentes et sous un itinéraire. Sous « Aucune », ou quand la
	// bibliothèque est fermée, la bande se tait en gardant sa hauteur : rien ne bouge sous elle quand on change de source
	static renderSeasons(frise, first, months) {

		const node = frise.qs('[data-series-write-seasons]');

		// Une production enregistrée n'a pas de bande (CultivationUi::getFrise())
		if(node === null) {
			return;
		}

		const source = this.source(frise);
		const key = ['history', 'sequence'].includes(source) ? this.complement(frise) : source;
		const all = frise.durations?.seasons ?? {};
		const seasons = (frise.durations === null || source === 'none') ? null : all[key] ?? null;
		// Un mois qu'un palier ou un climat n'a pas, faute de fermes, prend la saison du premier lieu plus large qui l'a,
		// comme ses durées (durationsAt())
		const strict = (key.startsWith('altitude:') || key.startsWith('climate:'));
		const wides = strict ? this.fallbacks(frise, key).map(([, place]) => all[place] ?? []) : [];

		node.style.setProperty('--series-write-months', months);

		if(seasons === null) {
			node.innerHTML = '';
			return;
		}

		const names = this.texts(frise).seasons;
		const kinds = [];

		// Un mois hors de l'année de la série n'en porte aucune : la donnée est celle d'un mois d'implantation de janvier à décembre
		for(let month = first; month < first + months; month++) {
			kinds.push((month >= 0 && month < 12) ? (seasons[month] ?? wides.map(wide => wide[month] ?? null).find(kind => kind !== null) ?? 'off') : null);
		}

		let h = '';

		for(let index = 0; index < kinds.length;) {

			let span = 1;

			while(index + span < kinds.length && kinds[index + span] === kinds[index]) {
				span++;
			}

			h += (kinds[index] === null) ?
				'<span style="grid-column: span '+ span +'"></span>' :
				'<span class="series-write-season" data-mode="'+ kinds[index] +'" style="grid-column: span '+ span +'">'+ (span >= 2 && kinds[index] !== 'off' ? '<span class="series-write-season-name">'+ names[kinds[index]] +'</span>' : '') +'</span>';

			index += span;

		}

		node.innerHTML = h;

	}

	// Chaque source de la liste dit combien de fermes son échantillon réunit au mois d'implantation ; le lien de l'assistant
	// ne la nomme que par son nom
	static renderSource(frise, start) {

		const texts = this.texts(frise);
		const week = start === null ? null : this.weekOf(frise, start);
		const month = start === null ? null : texts.months[this.monday(frise, start).getUTCMonth()];
		const source = frise.qs('[data-series-write-source]');

		this.sourceItems(frise).forEach(item => {

			const value = item.dataset.seriesWriteSourceValue;

			// Vos séries précédentes ne se proposent qu'avec une culture à HISTORY_WINDOW semaines au plus
			if(value === 'history') {

				item.classList.toggle('hide', week === null || this.hasHistoryAt(frise, week) === false);

				// Le repli est la première source qui reste et donne des durées (firstSource()), ou « Aucune » quand la
				// bibliothèque est fermée à la structure
				if(item.classList.contains('hide') && source.dataset.seriesWriteSource === 'history') {
					source.dataset.seriesWriteSource = this.firstSource(frise) ?? 'none';
					this.sourceItems(frise).forEach(other => other.classList.toggle('selected', other.dataset.seriesWriteSourceValue === source.dataset.seriesWriteSource));
				}

			}

			if(week === null || ['sequence', 'history', 'none'].includes(value)) {
				item.textContent = item.dataset.name;
				return;
			}

			// Les fermes que la source réunit seule, sans le repli de durationsAt()
			const farms = this.placeAt(frise, value, week).farms;

			item.textContent = item.dataset.name +' ('+ (farms > 0 ? texts.farms.replace('{value}', farms).replace('{month}', month) : texts.few) +')';

		});

		// Éteint, la tuile montre son nom, son interrupteur et ce qu'il apporte (retours du 2026-12-05) ; allumé, le lien
		// nomme la source et ouvre la liste. Sans source qui donne des durées, la tuile se cache : il n'y a rien à proposer
		const assisted = this.isAssisted(frise);
		const toggle = source.qs('[data-series-write-source-activate]');

		// Caché en modification d'une production (retour 163, data-series-write-source-hidden)
		source.classList.toggle('hide', this.hidden(frise) || this.previewSource(frise) === null);

		if(assisted) {
			toggle.switchOn();
		} else {
			toggle.switchOff();
		}

		source.qs('[data-series-write-source-description]').classList.toggle('hide', assisted);
		source.qs('[data-series-write-source-link]').classList.toggle('hide', assisted === false);

		// Allumé, la tuile dit ce que la source donne à l'implantation posée, et le rail ses semaines conseillées
		this.hidePreview(frise);
		this.renderAdvised(frise);

		source.qs('[data-series-write-source-name]').textContent = this.sourceItems(frise).find(item => item.classList.contains('selected'))?.dataset.name ?? '';

	}

	// La saison est l'année du premier début de récolte des productions. Sans récolte, c'est l'année de la première
	// implantation trois mois plus tard, quand elle dépasse la saison d'où le formulaire s'est ouvert, et sinon cette
	// saison. Elle suit les frises jusqu'à ce qu'on la choisisse, au-delà de la dernière saison de la structure si
	// l'utilisateur peut l'ajouter (data-season-last) : l'enregistrement l'ajoute alors
	static updateSeason(form) {

		this.updateMissing(form);

		const select = form.qs('select[name="season"][data-season-auto="true"]');

		if(select === null) {
			return;
		}

		let harvest = null;
		let start = null;

		form.qsa('[data-series-write]', frise => {

			const dates = this.dates(frise);

			if(dates.harvestFrom !== null) {
				const date = this.monday(frise, dates.harvestFrom);
				if(harvest === null || date < harvest.date) {
					harvest = {date: date, year: this.yearOf(frise, dates.harvestFrom), frise: frise};
				}
			}

			if(dates.start !== null) {
				const date = this.monday(frise, dates.start);
				if(start === null || date < start.date) {
					start = {date: date, frise: frise};
				}
			}

		});

		const opened = parseInt(select.dataset.seasonOpened);
		let season = opened;

		// La frise qui décide de la saison porte la phrase de la saison ajoutée (renderSeasonAdded())
		form.seasonFrom = null;

		if(harvest !== null) {
			season = harvest.year;
			form.seasonFrom = {step: 'harvest', frise: harvest.frise};
		} else if(start !== null) {
			season = Math.max(new Date(Date.UTC(start.date.getUTCFullYear(), start.date.getUTCMonth() + 3, start.date.getUTCDate())).getUTCFullYear(), opened);
			form.seasonFrom = {step: 'start', frise: start.frise};
		}

		this.openSeasons(select, season);

		if(String(season) !== select.value && Array.from(select.options).some(option => option.value === String(season))) {
			select.value = String(season);
			Series.refreshCreateSeasonWarning(select);
			SeriesForecast.refreshAll(form);
		}

		this.renderSeasonAdded(form);

	}

	// Les saisons qui manquent entre la dernière de la structure et celle que demande la frise entrent en tête du
	// sélecteur, et en sortent quand la frise revient. Au-delà du plafond, la saison entre aussi : l'enregistrement la
	// refuse avec son message (Series::season.future)
	static openSeasons(select, season) {

		if(select.dataset.seasonLast === undefined) {
			return;
		}

		const last = parseInt(select.dataset.seasonLast);

		select.qsa('option[data-season-added]', option => {
			if(parseInt(option.value) > season) {
				option.remove();
			}
		});

		for(let added = last + 1; added <= season; added++) {

			if(select.qs('option[value="'+ added +'"]') !== null) {
				continue;
			}

			const option = document.createElement('option');
			option.value = String(added);
			option.textContent = String(added);
			option.dataset.seasonAdded = '';

			select.prepend(option);

		}

	}

	// Sous la frise qui décide de la saison, la saison que la structure n'a pas encore : à une saison de la dernière,
	// une ligne ; à deux ou plus, une alerte, et l'année de la récolte à l'encre d'alerte dans sa tuile. Une saison
	// choisie à la main n'est pas une erreur de glissé : elle n'a que la ligne. Au-delà du plafond, rien, c'est
	// l'enregistrement qui répond
	static renderSeasonAdded(form) {

		const select = form.qs('select[name="season"][data-season-last]');
		let shown = null;

		if(select !== null) {

			const last = parseInt(select.dataset.seasonLast);
			const season = parseInt(select.value);

			if(season > last && season <= parseInt(select.dataset.seasonMax)) {

				const texts = JSON.parse(select.dataset.seasonTexts);
				const from = (select.dataset.seasonAuto === 'true') ? (form.seasonFrom ?? null) : null;
				const gap = season - last;

				const added = [];
				for(let year = last + 1; year <= season; year++) {
					added.push(year);
				}

				const seasons = (added.length === 1) ?
					texts.seasonOne.replace('{season}', added[0]) :
					texts.seasonsMany.replace('{list}', added.slice(0, -1).join(', ')).replace('{last}', added[added.length - 1]);

				const alert = (gap >= 2 && from !== null);

				shown = {
					frise: from?.frise ?? form.qs('[data-series-write]'),
					className: alert ? 'util-warning mt-1' : 'util-annotation mt-1',
					text: alert ?
						(from.step === 'harvest' ? texts.alertHarvest : texts.alertStart).replace('{season}', season).replace('{gap}', texts.gaps[gap] ?? gap).replace('{seasons}', seasons) :
						texts.added.replace('{seasons}', seasons),
					year: (alert && from.step === 'harvest') ? String(season) : null
				};

			}

		}

		// Une seule phrase dans le formulaire, gardée telle quelle quand elle ne change pas : la frise se redessine à
		// chaque pas d'un glissé
		form.qsa('[data-series-season-added]', node => {
			if(shown === null || node.parentElement !== shown.frise || node.className !== shown.className || node.textContent !== shown.text) {
				node.remove();
			}
		});

		form.qsa('[data-series-write-year]', node => {
			const warning = (shown !== null && shown.year === node.textContent && node.firstParent('[data-series-write]') === shown.frise);
			node.classList.toggle('util-text-state', warning);
			node.classList.toggle('util-deck-accent-warning', warning);
		});

		if(shown === null || shown.frise === null || shown.frise.qs(':scope > [data-series-season-added]') !== null) {
			return;
		}

		const node = document.createElement(shown.className.startsWith('util-warning') ? 'div' : 'p');
		node.className = shown.className;
		node.textContent = shown.text;
		node.dataset.seriesSeasonAdded = '';

		shown.frise.qs(':scope > [data-series-write-manual]').before(node);

	}

	// Tant qu'une production n'a pas sa semaine de semis direct ou de plantation, la phrase du formulaire paraît et
	// cache « Ajouter une production », à la création la série et le bouton qui la crée aussi (seriesWrite.css). Une
	// pérenne installée n'a plus d'implantation à choisir
	static updateMissing(form) {

		if(form.qs('[data-series-create-missing]') === null) {
			return;
		}

		let missing = false;

		form.qsa('[data-series-write]', frise => {
			if(this.installed(frise) === false && this.dates(frise).start === null) {
				missing = true;
			}
		});

		form.classList.toggle('series-create-missing', missing);

	}

	static chooseSeason(select) {
		select.dataset.seasonAuto = 'false';
	}

	// ---- L'aperçu de l'assistant -----------------------------------------------------------------------------

	// Le bouton « Assistant » allume ce que l'assistant montre, le choix de sa source, ses valeurs, ses semaines
	// conseillées, les saisons et le survol (data-assistant sur la frise, que le rechargement de la source garde, retours
	// du 2026-12-05) ; la récolte proposée ne dépend pas de lui (décidé le 2026-12-03). Caché en modification d'une
	// production (retour 163), l'assistant ne montre rien
	static isAssisted(frise) {
		return frise.dataset.assistant !== undefined && this.hidden(frise) === false && this.previewSource(frise) !== null;
	}

	// La source que montre le survol : celle choisie, ou la première qui donne des durées quand le choix n'en donne
	// aucune (« Aucune », un itinéraire), sans changer ce choix
	static previewSource(frise) {
		const source = this.source(frise);
		return ['none', 'sequence'].includes(source) ? this.firstSource(frise) : source;
	}

	// La série que la source de l'assistant donnerait à cette semaine d'implantation, sur le rail en marques éclaircies,
	// et dans sa tuile le nombre de fermes de l'échantillon ce mois-là. Elle n'écrit rien :
	// un clic sur le rail pose ce que pose placing(), qui reprend les mêmes durées pour l'implantation (compute())
	static preview(frise, index) {

		const steps = this.durationsAt(frise, this.previewSource(frise), this.weekOf(frise, index));
		const hasHarvest = (steps.growth !== null && steps.harvest !== null);
		const withSeedling = (this.seedling(frise) === 'young-plant' && steps.seedling !== null);
		const clamp = value => Math.max(0, Math.min(100, value));

		const ranges = {
			seedling: withSeedling ? [index - steps.seedling, index] : null,
			growth: [index, hasHarvest ? index + steps.growth : index],
			harvest: hasHarvest ? [index + steps.growth, index + steps.growth + steps.harvest] : null,
		};

		Object.entries(ranges).forEach(([name, range]) => frise.qs('[data-series-write-preview="'+ name +'"]', node => {

			node.classList.toggle('hide', range === null);

			if(range !== null) {
				const from = clamp(frise.position(range[0]));
				node.style.left = from +'%';
				node.style.width = Math.max(clamp(frise.position(range[1])) - from, 0) +'%';
			}

		}));

		const growth = frise.qs('[data-series-write-range="growth"]');
		frise.qs('[data-series-write-preview="seedling"]').style.setProperty('--series-write-color', frise.qs('[data-series-write-range="seedling"]').style.getPropertyValue('--series-write-color'));
		frise.qs('[data-series-write-preview="growth"]').style.setProperty('--series-write-color', (this.seedling(frise) === 'sowing') ? growth.dataset.colorSowing : growth.dataset.colorPlanting);

		this.writePreview(frise, index);

	}

	// Le nombre de fermes de l'échantillon de la tuile de l'assistant à une semaine d'implantation, ce mois-là ; rien
	// éteint. Allumée, la tuile garde sa ligne même vide, sans semaine posée : sa hauteur ne change pas d'une semaine
	// survolée à l'autre, et le rail ne bouge pas sous la souris
	static writePreview(frise, index) {

		const label = frise.qs('[data-series-write-preview-label]');
		const write = text => {
			const node = document.createElement('div');
			node.textContent = text;
			label.replaceChildren(node);
		};

		if(this.isAssisted(frise) === false) {
			label.replaceChildren();
			return;
		}

		if(index === null) {
			write('');
			return;
		}

		const texts = this.texts(frise);
		const steps = this.durationsAt(frise, this.previewSource(frise), this.weekOf(frise, index));

		// Une récolte prêtée par une semaine voisine (durationsAt()) compte les fermes de cette semaine : le mois est le sien,
		// à NEIGHBOUR_WINDOW semaines au plus, d'un côté ou de l'autre du tour de l'année. La semaine 53 se lit comme la 52,
		// d'où l'écart se compte
		const week = Math.min(this.weekOf(frise, index), this.WEEKS);
		const from = index - (this.weekOf(frise, index) - week);
		let lent = (steps.neighbour === null) ? 0 : steps.neighbour - week;

		if(lent > this.NEIGHBOUR_WINDOW) {
			lent -= this.WEEKS;
		} else if(lent < -this.NEIGHBOUR_WINDOW) {
			lent += this.WEEKS;
		}

		const month = texts.months[this.monday(frise, (steps.neighbour === null) ? index : from + lent).getUTCMonth()];

		const text = match => (steps.farms > 0) ? match.replace('{value}', steps.farms).replace('{month}', month) : texts.few;

		// Sans récolte, le nombre est celui des fermes de la pépinière (placeAt()) : il laisserait croire que la récolte
		// manque à tort, quand trop peu de fermes la donnent à cette semaine
		if(steps.farms > 0 && (steps.growth === null || steps.harvest === null)) {
			write(texts.fewHarvest);
			return;
		}

		write(text({null: texts.farms, climate: texts.farmsClimate, all: texts.farmsWide}[steps.fallback]));

	}

	// Les semaines que la source conseille à chaque étape, éclaircies sur le rail : celles d'implantation où elle a des
	// durées, puis la pépinière et la récolte qu'elle en compte. Les durées lisent l'année de la saison, semaine par
	// semaine : les semaines conseillées sont ces mêmes semaines, et les étapes qui en découlent, à leur place
	static renderAdvised(frise) {

		const node = frise.qs('[data-series-write-advised]');

		if(this.isAssisted(frise) === false || this.seedling(frise) === '') {
			node.replaceChildren();
			return;
		}

		const source = this.previewSource(frise);
		const withSeedling = (this.seedling(frise) === 'young-plant');
		const weeks = {seedling: new Set(), growth: new Set(), harvest: new Set()};

		for(let index = 1; this.yearOf(frise, index) === this.season(frise); index++) {

			const steps = this.durationsAt(frise, source, this.weekOf(frise, index));

			// Une semaine qui emprunte sa récolte à une voisine n'est pas conseillée : la source n'y a pas de fermes
			if(steps.growth === null || steps.harvest === null || steps.neighbour !== null) {
				continue;
			}

			weeks.growth.add(index);

			if(withSeedling && steps.seedling !== null) {
				weeks.seedling.add(index - steps.seedling);
			}

			for(let harvest = index + steps.growth; harvest < index + steps.growth + steps.harvest; harvest++) {
				weeks.harvest.add(harvest);
			}

		}

		const colors = {
			seedling: frise.qs('[data-series-write-range="seedling"]').style.getPropertyValue('--series-write-color'),
			growth: frise.qs('[data-series-write-range="growth"]').dataset[this.seedling(frise) === 'sowing' ? 'colorSowing' : 'colorPlanting'],
			harvest: 'var(--harvest)',
		};

		const clamp = value => Math.max(0, Math.min(100, value));
		const bands = [];

		Object.entries(weeks).forEach(([step, set]) => {

			const sorted = Array.from(set).sort((index1, index2) => index1 - index2);

			// Les semaines qui se suivent font une seule plage
			sorted.forEach((index, position) => {

				if(position > 0 && sorted[position - 1] === index - 1) {
					return;
				}

				let to = index;

				while(set.has(to + 1)) {
					to++;
				}

				const from = clamp(frise.position(index));
				const band = document.createElement('i');

				band.className = 'series-write-advised-band';
				band.dataset.step = step;
				band.style.left = from +'%';
				band.style.width = Math.max(clamp(frise.position(to + 1)) - from, 0) +'%';
				band.style.setProperty('--series-write-color', colors[step]);

				bands.push(band);

			});

		});

		node.replaceChildren(...bands);

	}

	// L'aperçu tient la place de l'implantation tant qu'aucune étape n'a de semaine ; une seule posée, le survol ne
	// le montre plus, la souris montre l'étape qu'un clic poserait (décidé le 2026-12-05). Les semaines conseillées
	// restent sur le rail (renderAdvised()). Au doigt, le toucher pose avant que l'aperçu se décide : posed dit alors ce
	// qui l'était avant lui (touchedPosed)
	static previewing(frise, step, posed = this.posed(frise)) {
		return posed === false && (step === null || step === this.startAction(frise));
	}

	static posed(frise) {
		const dates = this.dates(frise);
		return [dates.seedling, dates.start, dates.harvestFrom].some(index => index !== null);
	}

	// Le survol fini, la tuile revient à l'implantation posée
	static hidePreview(frise) {
		frise.qsa('[data-series-write-preview]', node => node.classList.add('hide'));
		this.writePreview(frise, this.dates(frise).start);
	}

	// ---- Les gestes ----------------------------------------------------------------------------------------

	// Les semaines que le prochain rendu fait entrer dans la fenêtre (render()), après celles que compute() vient d'y noter
	static reveal(frise, weeks) {
		frise.revealed = [...(frise.revealed ?? []), ...weeks.filter(index => index !== null)];
	}

	// Placer la série au rail
	static moveTo(frise, index) {

		if(this.seedling(frise) === '' || this.fixed(frise, this.startAction(frise))) {
			return;
		}

		const previous = this.dates(frise).start;

		this.set(frise, 'actions'+ this.suffix(frise) +'['+ this.startAction(frise) +']', index);
		this.follow(frise, previous);
		this.reveal(frise, [index, index + 1]);
		this.render(frise);

	}

	// L'étape qu'un clic sur le rail, hors des marques, pose à cette semaine : celle de la tuile sélectionnée (select()),
	// si elle n'a pas encore de semaine, et rien sans tuile sélectionnée (retour 162). La pépinière se pose avant
	// l'implantation, la récolte après elle, et aucune hors des bornes d'un itinéraire (bounds()).
	// Un clic ne déplace pas une étape posée, seul le glissé de sa marque la déplace (grip())
	static placing(frise, index) {

		const step = frise.selectedStep ?? null;

		if(this.unset(frise) || step === null || this.fixed(frise, step)) {
			return null;
		}

		const [lowest, highest] = this.bounds(frise);

		if(index < lowest || index > highest) {
			return null;
		}

		const dates = this.dates(frise);

		if(step === this.startAction(frise)) {
			return (dates.start === null) ? step : null;
		}

		if(step === 'semis-pepiniere') {
			return (dates.seedling === null && (dates.start === null || index < dates.start)) ? step : null;
		}

		if(step === 'harvest') {
			return (dates.harvestFrom === null && (dates.start === null || index > dates.start)) ? step : null;
		}

		return null;

	}

	// Après une pose, l'étape qui manque se sélectionne : l'implantation d'abord, puis la récolte. Sans l'assistant, une
	// série neuve se pose en deux clics, l'implantation puis la récolte, et en trois en plant autoproduit, la pépinière
	// d'abord (firstStep())
	static selectNext(frise, step) {

		if(step === 'harvest') {
			return;
		}

		const dates = this.dates(frise);
		const next = (dates.start === null && this.fixed(frise, this.startAction(frise)) === false) ? this.startAction(frise) : (dates.harvestFrom === null ? 'harvest' : null);

		if(next !== null && next !== step) {
			frise.chosen = next;
			this.select(frise);
		}

	}

	// Une semaine posée au rail vaut une saisie à la main dans sa tuile, comme validate() : le calcul s'arrête
	static place(frise, step, index) {

		frise.manual = true;

		if(step === 'harvest') {
			this.setHarvest(frise, index, index);
		} else {
			this.set(frise, this.stepName(frise, step), index);
		}

		this.render(frise);

	}

	// La pépinière et la récolte suivent l'implantation de la même façon, qu'elle change au rail ou par sa tuile :
	// sans saisie à la main, compute() les compte ou les décale ; sinon toutes les dates glissent d'autant, la récolte
	// avec ses trous. Sans implantation d'où les décaler, elles restent en place
	static follow(frise, previous) {

		const dates = this.dates(frise);

		if(frise.manual === false || previous === null || dates.start === null) {
			this.compute(frise, previous);
			return;
		}

		const shift = value => value === null ? null : value + dates.start - previous;

		if(this.fixed(frise, 'semis-pepiniere') === false) {
			this.set(frise, 'actions'+ this.suffix(frise) +'[semis-pepiniere]', shift(dates.seedling));
		}

		this.setHarvestWeeks(frise, dates.harvestWeeks.map(shift));

	}

	// La marque saisie sous le pointeur, comme au plan de culture (series.js, startHarvestShift() et startTaskShift()) :
	// un bord de la récolte, la récolte entière, la pépinière seule, ou l'implantation, que suit le reste (moveTo())
	static grip(frise, target) {

		const dates = this.dates(frise);
		const bound = target.closest('[data-series-write-bound]');
		const range = target.closest('[data-series-write-range]')?.dataset.seriesWriteRange;

		if(range === 'harvest' && dates.harvestFrom !== null && this.fixed(frise, 'harvest') === false) {
			return {step: 'harvest', mode: bound?.dataset.seriesWriteBound ?? 'move', dates};
		}

		if(range === 'seedling' && dates.seedling !== null && this.fixed(frise, 'semis-pepiniere') === false) {
			return {step: 'semis-pepiniere', mode: 'move', dates};
		}

		if(range === 'growth' && dates.start !== null && this.fixed(frise, this.startAction(frise)) === false) {
			return {step: this.startAction(frise), mode: 'move', dates};
		}

		return null;

	}

	// Les mêmes bornes qu'au plan : un bord de la récolte ne passe pas l'autre, et elle garde au moins une semaine. Elle
	// reste après l'implantation, et la pépinière avant. Un bord tiré ajoute ou retire des semaines à son bout et laisse
	// les trous du milieu, la récolte entière glisse avec eux. Une marque glissée vaut une saisie à la main (place()).
	// Rien ne sort des bornes d'un itinéraire (limit()), comptées depuis les semaines du début du geste
	static shift(frise, grip, weeks) {

		const {seedling, start, harvestFrom, harvestTo, harvestWeeks} = grip.dates;

		// L'implantation glissée emmène la pépinière et la récolte, comme aux flèches
		if(grip.step === this.startAction(frise)) {
			this.moveTo(frise, start + this.limit(frise, this.cycleWeeks(frise, grip.dates), weeks));
			return;
		}

		frise.manual = true;

		if(grip.step === 'semis-pepiniere') {
			const moved = (start === null) ? weeks : Math.min(weeks, start - 1 - seedling);
			this.set(frise, 'actions'+ this.suffix(frise) +'[semis-pepiniere]', seedling + this.limit(frise, [seedling], moved));
		} else {

			const after = (start === null) ? -Infinity : start + 1;

			const span = (from, to) => Array.from({length: Math.max(to - from + 1, 0)}, (_, position) => from + position);

			if(grip.mode === 'first') {
				const from = harvestFrom + this.limit(frise, [harvestFrom], Math.max(after, Math.min(harvestFrom + weeks, harvestTo)) - harvestFrom);
				this.setHarvestWeeks(frise, [...span(from, harvestFrom - 1), ...harvestWeeks.filter(index => index >= from)]);
			} else if(grip.mode === 'last') {
				const to = harvestTo + this.limit(frise, [harvestTo], Math.max(harvestFrom - harvestTo, weeks));
				this.setHarvestWeeks(frise, [...harvestWeeks.filter(index => index <= to), ...span(harvestTo + 1, to)]);
			} else {
				const moved = this.limit(frise, [harvestFrom, harvestTo], Math.max(after - harvestFrom, weeks));
				this.setHarvestWeeks(frise, harvestWeeks.map(index => index + moved));
			}

		}

		this.render(frise);

	}

	// Le geste sur une marque, au plan de culture près : tout de suite à la souris, après un appui long de 350 ms au
	// doigt, qui renonce si le doigt glisse de plus de 8 px avant (series.js, isSliding()). Pendant le geste, la marque
	// porte le contour de son maintien et sa tuile la sélection
	static startGrip(frise, rail, grip, e) {

		const node = frise.qs('[data-series-write-range="'+ this.rangeOf(grip.step) +'"]');
		const origin = {x: e.clientX, y: e.clientY, index: this.indexAt(frise, rail, e.clientX)};
		let holding = false;
		let timer = null;

		const hold = () => {
			holding = true;
			node.classList.add('series-write-range-holding');
			rail.classList.add('series-write-rail-dragging');
			frise.chosen = grip.step;
			this.select(frise);
		};

		const drag = x => this.glide(rail, () => this.shift(frise, grip, this.indexAt(frise, rail, x) - origin.index));
		const edge = this.startEdge(frise, rail, origin.x, drag);

		const move = event => {

			if(holding) {
				drag(event.clientX);
				edge.move(event.clientX);
			} else if(Math.hypot(event.clientX - origin.x, event.clientY - origin.y) > 8) {
				up();
			}

		};

		const up = () => {
			clearTimeout(timer);
			edge.stop();
			node.classList.remove('series-write-range-holding');
			rail.classList.remove('series-write-rail-dragging');
			rail.removeEventListener('pointermove', move);
			rail.removeEventListener('pointerup', up);
			rail.removeEventListener('pointercancel', up);
		};

		rail.setPointerCapture(e.pointerId);
		rail.addEventListener('pointermove', move);
		rail.addEventListener('pointerup', up);
		rail.addEventListener('pointercancel', up);

		if(e.pointerType === 'mouse') {
			hold();
		} else {
			timer = setTimeout(hold, 350);
		}

	}

	// La récolte qui reste à poser se tire d'un geste : l'appui en a posé la semaine (place()), le glissé l'étend jusqu'à
	// la semaine sous le pointeur, d'un côté comme de l'autre, sans passer l'implantation. Au doigt, il part sans appui
	// long, comme le toucher pose déjà la semaine, et le glissé vertical laisse la page défiler (seriesWrite.css)
	static startHarvest(frise, rail, index, e) {

		const start = this.dates(frise).start;
		const after = (start === null) ? -Infinity : start + 1;
		let last = index;
		let moved = false;

		const drag = x => {

			const at = index + this.limit(frise, [index], Math.max(after, this.indexAt(frise, rail, x)) - index);

			if(at !== last) {
				last = at;
				moved = true;
				this.setHarvest(frise, Math.min(index, at), Math.max(index, at));
				this.render(frise);
			}

		};

		const edge = this.startEdge(frise, rail, e.clientX, drag);

		const move = event => {
			drag(event.clientX);
			edge.move(event.clientX);
		};

		const up = event => {
			edge.stop();
			rail.classList.remove('series-write-rail-dragging');
			rail.removeEventListener('pointermove', move);
			rail.removeEventListener('pointerup', up);
			rail.removeEventListener('pointercancel', up);
			// Posée sans glissé, la récolte attend sa fin (harvestPending())
			if(event.type === 'pointerup' && moved === false) {
				frise.harvestPending = index;
				this.select(frise);
			}
		};

		rail.classList.add('series-write-rail-dragging');
		rail.setPointerCapture(e.pointerId);
		rail.addEventListener('pointermove', move);
		rail.addEventListener('pointerup', up);
		rail.addEventListener('pointercancel', up);

	}

	// La récolte posée d'un clic ou d'un toucher, sans glissé, attend sa fin : le suivant sur le rail la pose
	// (closeHarvest()). Elle cesse d'attendre dès qu'un autre geste la change, ou que sa tuile n'est plus sélectionnée
	static harvestPending(frise) {

		const pending = frise.harvestPending ?? null;

		if(pending === null) {
			return null;
		}

		const dates = this.dates(frise);

		if(frise.selectedStep !== 'harvest' || dates.harvestFrom !== pending || dates.harvestTo !== pending) {
			frise.harvestPending = null;
			return null;
		}

		return pending;

	}

	// La fin de la récolte qui attend, ou son début si le second clic tombe avant le premier, comme au glissé
	// (startHarvest()) : la récolte va d'une semaine cliquée à l'autre, toujours après l'implantation
	static harvestBounds(frise, index) {
		const start = this.dates(frise).start;
		const pending = frise.harvestPending;
		const at = pending + this.limit(frise, [pending], Math.max((start === null) ? -Infinity : start + 1, index) - pending);
		return [Math.min(pending, at), Math.max(pending, at)];
	}

	static closeHarvest(frise, index) {

		const [from, to] = this.harvestBounds(frise, index);

		frise.harvestPending = null;
		this.setHarvest(frise, from, to);
		this.render(frise);

	}

	// Entre les deux clics, la souris montre la récolte qui se poserait, de la semaine posée à la semaine survolée
	static previewHarvestEnd(frise, rail, index) {

		const [from, to] = this.harvestBounds(frise, index);
		const texts = this.texts(frise);
		const ghost = rail.qs('[data-series-write-ghost]');
		const band = rail.qs('[data-series-write-preview="harvest"]');
		const clamp = value => Math.max(0, Math.min(100, value));
		const left = clamp(frise.position(from));
		const legend = frise.qs('[data-series-write-tile="harvest"] .util-legend-item').textContent.trim();
		// Le même texte que la tuile une fois posée (render()), en entier : une récolte à cheval sur deux années les dit (harvestRange())
		let weeks;

		if(from === to) {
			weeks = texts.week.replace('{week}', this.weekOf(frise, from)).replace('{year}', this.yearTile(frise, this.yearOf(frise, from)));
		} else if(this.yearOf(frise, from) === this.yearOf(frise, to)) {
			weeks = texts.weeks.replace('{from}', this.weekOf(frise, from)).replace('{to}', this.weekOf(frise, to)).replace('{year}', this.yearTile(frise, this.yearOf(frise, to)));
		} else {
			weeks = texts.rangesYears.replace('{ranges}', this.harvestRange(frise, from, to, true));
		}

		band.classList.remove('hide');
		band.style.left = left +'%';
		band.style.width = Math.max(clamp(frise.position(to + 1)) - left, 0) +'%';

		// Le point suit la borne survolée, et son nom se place entre les points déjà posés, comme celui du fantôme
		// (pointermove). Avant la semaine posée, il va à gauche s'il tient jusqu'au point de l'implantation, sinon à
		// droite s'il tient jusqu'à la semaine posée, sinon à gauche sur le point de l'implantation, hors de la bande,
		// si le bord du rail ne l'y coupe pas, et sinon à droite, sur la bande. Après elle, il va à droite s'il tient
		// jusqu'au bout du rail, sinon à gauche, quitte à passer sur la semaine posée : un nom coupé par le bord ne se
		// lit plus. Il reste collé au point qui suit la souris, même quand une place est libre au-delà de la semaine
		// posée : c'est ce point qui bouge sous le geste. Mesuré une fois le texte écrit
		const before = (from < frise.harvestPending);
		const at = clamp(frise.position(before ? from : to + 1));

		ghost.dataset.step = 'harvest';
		ghost.classList.remove('hide');
		ghost.style.left = at +'%';
		ghost.style.width = '0';
		ghost.style.setProperty('--series-write-color', 'var(--harvest)');
		ghost.qs('[data-series-write-ghost-label]').textContent = legend +' · '+ weeks;

		const track = rail.qs('.util-rail-track').getBoundingClientRect();
		const label = ghost.qs('[data-series-write-ghost-label]').getBoundingClientRect().width + 2 * rem();
		const pixel = index => track.left + track.width * clamp(frise.position(index)) / 100;
		const x = track.left + track.width * at / 100;
		const start = this.dates(frise).start;
		const pending = pixel(frise.harvestPending);
		const roomLeft = x - (before ? ((start === null) ? track.left : pixel(start)) : pending);
		const roomRight = (before ? pending : track.right) - x;
		const end = before ?
			(roomLeft >= label || (roomRight < label && x - track.left >= label)) :
			(roomRight < label);

		ghost.classList.toggle('series-write-ghost-end', end);
		this.selectGhost(frise);

	}

	// Le fond glissé fait défiler la frise mois par mois, la fenêtre gardant sa largeur. Elle garde toujours un mois au
	// moins des dates de la série (render(), frise.span), pour qu'elle ne se vide pas sans dire de quel côté est la
	// série, et va sans dates d'un an avant la saison à deux ans après. Au doigt, seul un glissé horizontal la fait
	// défiler, le vertical restant à la page (seriesWrite.css)
	static startPan(frise, rail, e) {

		const [first, last] = frise.axis;
		const width = rail.qs('.util-rail-track').getBoundingClientRect().width;
		const [lowest, highest] = this.panBounds(frise);
		let shown = 0;

		const move = event => {

			const shift = Math.max(lowest - first, Math.min(highest - last, Math.round((e.clientX - event.clientX) / width * (last - first))));

			if(shift !== shown) {
				shown = shift;
				frise.axis = [first + shift, last + shift];
				this.render(frise);
			}

		};

		const up = () => {
			rail.classList.remove('series-write-rail-dragging');
			rail.removeEventListener('pointermove', move);
			rail.removeEventListener('pointerup', up);
			rail.removeEventListener('pointercancel', up);
		};

		rail.classList.add('series-write-rail-dragging');
		rail.setPointerCapture(e.pointerId);
		rail.addEventListener('pointermove', move);
		rail.addEventListener('pointerup', up);
		rail.addEventListener('pointercancel', up);

	}

	// Les mois jusqu'où la fenêtre défile, au glissé du fond comme sous une marque tirée au bord (startEdge()). Celle d'un
	// itinéraire s'arrête aux mois de ses bornes (bounds()), ou d'une étape enregistrée au-delà. Une fenêtre déjà au-delà
	// ne saute pas vers elles au premier pixel
	static panBounds(frise) {

		const [first, last] = frise.axis;
		let [from, to] = (frise.span === null) ? [-12, 36] : [frise.span[0] - (last - first) + 2, frise.span[1] + (last - first) - 2];

		if(this.isItinerary(frise)) {
			const [lowest, highest] = this.bounds(frise);
			from = Math.max(from, Math.min(Math.floor(this.monthOf(frise, lowest)), frise.span?.[0] ?? Infinity));
			to = Math.min(to, Math.max(Math.ceil(this.monthOf(frise, highest + 1)), frise.span?.[1] ?? -Infinity));
		}

		return [Math.min(from, first), Math.max(to, last)];

	}

	// Une marque tirée contre un bord du rail fait glisser la fenêtre de ce côté, d'un mois tous les 250 ms tant que le
	// pointeur y reste, et la marque suit au bord : ce qu'on tire reste visible. La fenêtre garde sa largeur et s'arrête
	// aux bornes du défilement (panBounds()), ou dès que la marque ne suit plus, retenue par l'implantation. Le bord
	// compte 8 px du rail : au téléphone, le doigt n'a presque rien au-delà. Un appui dans le bord ne l'arme qu'une fois
	// le pointeur passé à l'intérieur, ou parti de plus de 8 px vers ce bord, la tolérance du maintien (startGrip()) :
	// une marque saisie contre le bord, là où le glissement la laisse, ne fait pas glisser la fenêtre au moindre
	// tremblement, mais repart vers le bord
	static startEdge(frise, rail, origin, drag) {

		const [lowest, highest] = this.panBounds(frise);
		let x = origin;
		let timer = null;
		// Le côté où la fenêtre est arrivée au bout, ou la marque retenue : le pointeur qui y reste ne relance rien
		let blocked = 0;

		const side = () => {
			const track = rail.qs('.util-rail-track').getBoundingClientRect();
			return (x >= track.right - 8) ? 1 : ((x <= track.left + 8) ? -1 : 0);
		};

		let armed = (side() === 0);

		const stop = () => {
			clearInterval(timer);
			timer = null;
		};

		const step = () => {

			const shift = side();
			const [first, last] = frise.axis;

			if(shift === 0 || first + shift < lowest || last + shift > highest) {
				blocked = shift;
				stop();
				return;
			}

			const before = JSON.stringify(this.dates(frise));

			// L'axe d'abord, que indexAt() lit au rendu, puis la marque à la semaine que le bord montre désormais
			frise.axis = [first + shift, last + shift];
			this.render(frise);
			drag(x);

			if(JSON.stringify(this.dates(frise)) === before) {
				frise.axis = [first, last];
				this.render(frise);
				blocked = shift;
				stop();
			}

		};

		return {
			move: clientX => {

				x = clientX;

				if(side() * (x - origin) > 8) {
					armed = true;
				}

				if(side() === 0) {
					armed = true;
					blocked = 0;
					stop();
				} else if(armed && timer === null && side() !== blocked) {
					timer = setInterval(step, 250);
					step();
				}

			},
			stop
		};

	}

	// Les marques que change un geste repartent de là où elles se voyaient : chacune reçoit le décalage qui la remet à sa
	// place d'avant, puis le perd, et la transition de seriesWrite.css la fait glisser jusqu'à sa nouvelle semaine. Une
	// marque encore en train de glisser part de sa position du moment
	static glide(rail, change) {

		const nodes = rail.qsa('[data-series-write-range]');
		const before = new Map(Array.from(nodes, node => [node, node.getBoundingClientRect().left]));

		change();

		// Toutes les lectures, puis toutes les écritures, et une seule mise en page forcée entre le décalage et son retrait
		const moved = Array.from(nodes)
			.filter(node => node.isConnected)
			.map(node => [node, before.get(node) - node.getBoundingClientRect().left])
			.filter(([, offset]) => offset !== 0);

		if(moved.length === 0) {
			return;
		}

		moved.forEach(([node, offset]) => {
			node.style.transition = 'none';
			node.style.transform = 'translateX('+ offset +'px)';
		});

		rail.getBoundingClientRect();

		moved.forEach(([node]) => {
			node.style.removeProperty('transition');
			node.style.removeProperty('transform');
		});

	}

	// En modification, une étape faite ou portée par plusieurs interventions ne se déplace plus (CultivationUi::getFriseActionTile()) :
	// sa tuile n'a pas de saisie, et ni le clic ni le glissé ne la bougent. Une production installée n'a plus d'étape
	// d'implantation (CultivationUi::getFriseTiles()) : toutes sont figées, seule la récolte se pose
	static fixed(frise, step) {
		const tile = frise.qs('[data-series-write-tile="'+ step +'"]');
		return (this.installed(frise) && step !== 'harvest') || (tile !== null && tile.qs('.util-quick-inline') === null);
	}

	static indexAt(frise, rail, x) {

		const track = rail.qs('.util-rail-track').getBoundingClientRect();
		const graduation = frise.qs('[data-series-write-graduation]');
		const months = graduation.children.length;
		const first = frise.firstMonth;
		const month = first + Math.max(0, Math.min(1, (x - track.left) / track.width)) * months;
		const year = this.season(frise) + Math.floor(month / 12);
		const inMonth = month - Math.floor(month / 12) * 12;
		const date = new Date(Date.UTC(year, Math.floor(inMonth), 1 + Math.floor((inMonth % 1) * 28)));

		return this.indexOf(frise, date);

	}

	static open(tile) {

		MainQuickInline.open(tile.qs('.series-write-tile-value > .util-quick-inline'));
		this.openCalendar(tile);

	}

	// Une étape s'ouvre sur le calendrier de sa semaine, la récolte sur celui de ses semaines, dont chaque clic règle la
	// frise (onHarvestClick()), tous deux en modale
	static openCalendar(tile) {

		const frise = tile.firstParent('[data-series-write]');
		const line = tile.qs('.series-write-tile-value > .util-quick-inline .field-week-line');
		const list = Lime.Dropdown.getListFromButton(line);

		// DateField change d'année par les flèches du calendrier, que les bornes ont pu retirer
		this.freeCalendar(list);

		if(tile.dataset.seriesWriteTile === 'harvest') {
			this.turnHarvestCalendar(frise, list);
			DateField.openWeeksSelector(line);
		} else {
			DateField.openWeekSelector(line);
		}

		this.boundCalendar(frise, tile, list);

	}

	// Le calendrier d'une récolte sans semaine est rendu sur l'année en cours (FormUi::weeks()), que la saison de référence
	// d'un itinéraire peut précéder de plusieurs années : il s'ouvre sur l'année de la récolte, sinon sur la saison
	static turnHarvestCalendar(frise, list) {

		if(this.isItinerary(frise) === false) {
			return;
		}

		const harvestFrom = this.dates(frise).harvestFrom;
		const year = (harvestFrom === null) ? this.season(frise) : this.yearOf(frise, harvestFrom);

		if(parseInt(list.qs('.field-week-selector').dataset.year) === year) {
			return;
		}

		const link = list.qs('a.field-week-selector-navigation');

		link.setAttribute('post-year', year);
		link.click();

	}

	// Dans le calendrier d'un itinéraire, une semaine où l'étape ne se pose pas se lit sans se choisir, et une année qui
	// n'en a aucune ne s'ouvre pas : les mêmes nœuds que FormUi::weekSelector() rend hors de ses bornes, que FormUi::week()
	// et FormUi::weeks() ne laissent pas passer. L'implantation s'arrête où le cycle qu'elle emmène touche une borne. Une
	// semaine déjà retenue au-delà reste choisissable, pour se retirer
	static boundCalendar(frise, tile, list) {

		if(this.isItinerary(frise) === false) {
			return;
		}

		this.freeCalendar(list);

		const step = tile.dataset.seriesWriteTile;
		const dates = this.dates(frise);
		const kept = (step === 'harvest') ? dates.harvestWeeks : [this.get(frise, this.stepName(frise, step))];
		let [lowest, highest] = this.bounds(frise);

		if(step === this.startAction(frise) && dates.start !== null) {
			const weeks = this.cycleWeeks(frise, dates);
			lowest = dates.start + this.limit(frise, weeks, -Infinity);
			highest = dates.start + this.limit(frise, weeks, Infinity);
		}

		const focused = list.contains(document.activeElement) ? document.activeElement : null;

		const replace = (link, node) => {
			node.dataset.seriesWriteOutside = '';
			node.link = link;
			link.replaceWith(node);
		};

		list.qsa('a.field-week-selector-bubble', link => {

			const index = this.parse(frise, link.dataset.week);

			if((index < lowest || index > highest) && kept.includes(index) === false) {
				const node = document.createElement('span');
				node.className = 'field-week-selector-bubble';
				node.style.cssText = link.style.cssText;
				node.textContent = link.textContent;
				replace(link, node);
			}

		});

		const years = [lowest, highest, ...kept.filter(index => index !== null)].map(index => this.yearOf(frise, index));

		list.qsa('a.field-week-selector-navigation', link => {

			const year = parseInt(link.getAttribute('post-year'));

			if(year < Math.min(...years) || year > Math.max(...years)) {
				replace(link, document.createElement('div'));
			}

		});

		// DateField vient de rendre le focus à une flèche ou à une semaine, que les bornes ont pu remplacer : il passe sur
		// une autre de la même sorte plutôt que de retomber sur `body`
		if(focused?.isConnected === false) {
			list.qs(focused.matches('.field-week-selector-navigation') ? 'a.field-week-selector-navigation' : 'a.field-week-selector-bubble')?.focus({preventScroll: true});
		}

	}

	static freeCalendar(list) {
		list.qsa('[data-series-write-outside]', node => node.replaceWith(node.link));
	}

	// Un clic dans le calendrier de la récolte qui change ses semaines vaut une saisie à la main ; le premier clic d'une
	// plage, qui n'en change aucune, attend le second
	static onHarvestClick(frise) {

		if(this.harvestDates(frise).harvestWeeks.join() === frise.shownHarvest) {
			return;
		}

		frise.manual = true;

		const dates = this.dates(frise);
		this.reveal(frise, [dates.harvestFrom, dates.harvestTo === null ? null : dates.harvestTo + 1]);

		this.render(frise);

	}

	// Le calendrier d'une étape refermé referme sa boîte : la semaine choisie se valide, une fermeture sans choix
	// (Échap, clic à côté) abandonne. Celui de la récolte garde ses semaines à la fermeture, Échap compris, comme tout
	// champ de plusieurs semaines (FormUi::weeks()) : chaque clic les a déjà écrites
	static closeWeek(line) {

		const box = line.firstParent('.util-quick-inline.util-quick-inline-open');

		if(box === null) {
			return;
		}

		if(line.firstParent('[data-series-write-tile="harvest"]') !== null || MainQuickInline.localChanged(box)) {
			MainQuickInline.validate(box);
		} else {
			MainQuickInline.escape(box);
		}

	}

	static validate(frise, tile) {

		const step = tile.dataset.seriesWriteTile;

		// La tuile dont on vient de choisir la semaine devient la choisie, et porte son lien Matériel
		frise.chosen = step;

		// La récolte n'a rien à suivre ici : elle suit déjà chaque clic de son calendrier (onHarvestClick())
		if(step === this.startAction(frise)) {
			this.follow(frise, frise.shownStart ?? null);
			this.reveal(frise, [this.dates(frise).start]);
		} else if(step !== 'harvest') {
			frise.manual = true;
			this.reveal(frise, [this.dates(frise).seedling]);
		}

		this.render(frise);

	}

	// La poubelle d'une tuile (CultivationUi::getFriseErase()) vide son étape comme si on vidait son champ : la récolte
	// par un ensemble de semaines vide écrit sur son champ (setHarvestWeeks()), sans ouvrir sa modale, puis comme un clic
	// dans son calendrier (onHarvestClick()) ; une autre étape par le champ vidé que sa saisie validerait (validate())
	static erase(frise, tile) {

		if(tile.dataset.seriesWriteTile === 'harvest') {
			this.setHarvestWeeks(frise, []);
			frise.chosen = 'harvest';
			this.onHarvestClick(frise);
		} else {
			this.set(frise, this.stepName(frise, tile.dataset.seriesWriteTile), null);
			this.validate(frise, tile);
		}

	}

	// ---- Le matériel -------------------------------------------------------------

	// La boîte du matériel s'ouvre sur la droite de sa tuile, ou sur sa gauche (util-quick-inline-float-end) quand elle
	// dépasserait la rangée des tuiles : en fin de rangée, elle sortirait du panneau. Au téléphone, elle prend la rangée
	// (component.css) et ne dépasse jamais
	static openTools(box) {

		box.classList.remove('util-quick-inline-float-end');
		MainQuickInline.open(box);

		const tiles = box.firstParent('[data-series-write-tiles]');

		if(box.qs('.util-quick-inline-field').getBoundingClientRect().right > tiles.getBoundingClientRect().right) {
			box.classList.add('util-quick-inline-float-end');
		}

	}

	// La vue fermée de la boîte du matériel (CultivationUi::getFriseTools()) : le bouton d'ajout sans matériel, sinon le
	// premier nom et le compte des autres. Chaque choix porte le nom du matériel juste avant ses boutons
	// (ToolUi::getAutocomplete())
	static renderTools(tools) {

		const names = Array.from(tools.qsa('.autocomplete-item'), item => item.qs('.autocomplete-item-actions').previousElementSibling.textContent.trim());
		const texts = this.texts(tools.firstParent('[data-series-write]'));

		tools.qs('[data-series-write-tools-add]').classList.toggle('hide', names.length > 0);
		tools.qs('[data-series-write-tools-chosen]').classList.toggle('hide', names.length === 0);
		tools.qs('[data-series-write-tools-first]').textContent = names[0] ?? '';
		tools.qs('[data-series-write-tools-count]').textContent = names.length;
		tools.qs('[data-series-write-tools-more]').textContent = (names.length > 1) ? texts.toolsMore.replace('{value}', names.length - 1) : '';

	}

	// Une étape qui n'est pas faite a sa marque « prévue » sur le rail, comme au plan de culture (retour 170) : seule une
	// implantation faite, en modification, porte data-series-write-done. La récolte de la frise est toujours la récolte
	// prévue
	static renderExpected(frise) {

		const done = {
			seedling: frise.qs('[data-series-write-tile="semis-pepiniere"][data-series-write-done]') !== null,
			growth: frise.qs('[data-series-write-tile="'+ this.startAction(frise) +'"][data-series-write-done]') !== null
		};

		frise.qsa('[data-series-write-rail] [data-series-write-range]', node => {
			node.classList.toggle('series-write-range-expected', done[node.dataset.seriesWriteRange] !== true);
		});

	}

	// Les tuiles se rangent dans l'ordre de leurs semaines, celles sans semaine à la fin dans l'ordre où elles sont
	// venues (retour 169), comme CultivationUi::getFriseTiles() les écrit : une étape qui reçoit sa semaine rejoint sa
	// place. Une tuile qui change de place y glisse depuis l'ancienne, comme les marques du rail (glide()),
	// et garde le focus, que le déplacement d'un nœud ne retire pas à ce qui reste dans le document
	static sortTiles(frise, ranks) {

		const tiles = Array.from(ranks.keys());
		const rank = tile => ranks.get(tile) ?? Infinity;
		const sorted = tiles
			.map((tile, position) => [tile, position])
			.sort(([tile1, position1], [tile2, position2]) => (rank(tile1) - rank(tile2)) || (position1 - position2))
			.map(([tile]) => tile);

		if(sorted.every((tile, position) => tile === tiles[position])) {
			return;
		}

		const focus = document.activeElement;
		const before = new Map(tiles.map(tile => [tile, tile.getBoundingClientRect()]));
		const container = frise.qs('[data-series-write-steps]');

		sorted.forEach(tile => container.append(tile));

		if(focus instanceof HTMLElement && focus.isConnected && document.activeElement !== focus) {
			focus.focus({preventScroll: true});
		}

		// Toutes les lectures, puis toutes les écritures, et une seule mise en page forcée entre le décalage et son retrait
		const moved = tiles
			.map(tile => {
				const after = tile.getBoundingClientRect();
				return [tile, before.get(tile).left - after.left, before.get(tile).top - after.top];
			})
			.filter(([, x, y]) => x !== 0 || y !== 0);

		moved.forEach(([tile, x, y]) => {
			tile.style.transition = 'none';
			tile.style.transform = 'translate('+ x +'px, '+ y +'px)';
		});

		frise.getBoundingClientRect();

		moved.forEach(([tile]) => {
			tile.style.removeProperty('transition');
			tile.style.removeProperty('transform');
		});

	}

	// Le lien n'est offert que si la source propose des semaines (render()) : une récolte par mois les reçoit
	static reset(frise) {

		frise.manual = false;

		this.compute(frise);
		this.render(frise);

	}

	// L'implantation ou le mode ont changé : les durées sont relues, sauf pour une production enregistrée qui n'en a
	// pas l'usage (hidden()), et l'implantation passe d'un champ à l'autre.
	// Une étape qui ne se déplace plus (fixed()) garde sa semaine : celle d'une intervention faite ne devient pas
	// la date prévue de l'autre implantation, et aucune ne recouvre une intervention faite
	static reload(frise, previousAction) {

		const suffix = this.suffix(frise);
		const form = frise.firstParent('form');
		const seedling = this.seedling(frise);

		if(previousAction !== null && seedling !== '') {

			const start = this.get(frise, 'actions'+ suffix +'['+ previousAction +']');

			if(
				previousAction !== this.startAction(frise) &&
				this.fixed(frise, previousAction) === false &&
				this.fixed(frise, this.startAction(frise)) === false
			) {
				this.set(frise, 'actions'+ suffix +'['+ this.startAction(frise) +']', start);
				this.set(frise, 'actions'+ suffix +'['+ previousAction +']', null);
			}

		}

		// Sans implantation, il n'y a rien à relire ; une production enregistrée n'a ni assistant ni saisons
		if(seedling === '' || this.hidden(frise)) {
			this.render(frise);
			return;
		}

		const mode = form.qs('[name="mode"]:checked')?.value ?? 'open-field';

		// Sans contexte, donc sans le verrou d'Ajax.Query, qui refuserait la lecture d'un second changement
		// rapproché : la frise garderait les durées de la première implantation. Les deux réponses peuvent
		// alors arriver dans le désordre, et seule la dernière lancée s'applique
		const reload = ++frise.reloads;

		new Ajax.Query()
			.method('get')
			.url('/series/series:durations?structure='+ frise.dataset.structure +'&season='+ form.qs('[name="season"]').value +'&plant='+ frise.dataset.plant +'&seedling='+ encodeURIComponent(seedling) +'&mode='+ encodeURIComponent(mode) + (frise.dataset.fromSequence !== undefined ? '&fromSequence=1' : ''))
			.fetch()
			.then(json => {

				if(reload !== frise.reloads) {
					return;
				}

				frise.durations = json.durations;

				frise.qs('[data-series-write-source]').outerHTML = json.source;

				// La source choisie dans la liste reste si la nouvelle la propose encore, celle du serveur sinon
				if(frise.dataset.sourceChosen !== undefined && frise.qs('[data-series-write-source-value="'+ frise.dataset.sourceChosen +'"]') !== null) {
					const source = frise.qs('[data-series-write-source]');
					source.dataset.seriesWriteSource = frise.dataset.sourceChosen;
					source.qsa('[data-series-write-source-value]', item => item.classList.toggle('selected', item.dataset.seriesWriteSourceValue === frise.dataset.sourceChosen));
				}
				this.compute(frise);
				this.render(frise);

			});

	}

}

// La boîte du matériel ne touche pas aux semaines : sa vue suit chaque choix (renderTools())
document.delegateEventListener('quickInlineValidate', '[data-series-write-tile]', function(e) {

	if(e.target.closest('[data-series-write-tools]') !== null) {
		return;
	}

	SeriesWrite.validate(this.firstParent('[data-series-write]'), this);

});

// L'abandon rend aux champs cachés leur valeur d'origine sans repeindre la ligne ni le calendrier du champ semaine,
// qui montreraient encore la semaine abandonnée (DateField.updateWeeks()). La récolte n'abandonne rien : son calendrier
// refermé valide toujours (SeriesWrite.closeWeek())
document.delegateEventListener('quickInlineReset', '[data-series-write-tile]', function(e) {

	if(e.target.closest('[data-series-write-tools]') !== null) {
		return;
	}

	const frise = this.firstParent('[data-series-write]');

	this.qsa('[data-fallback="weekNumber"]', number => DateField.updateWeeks(number));

	SeriesWrite.render(frise);

});

// Le calendrier ouvert de la récolte vit sous <body> (Lime.Dropdown) et retrouve son champ par son data-dropdown-id.
// Écouté après le onclick de form.js, qui a déjà réécrit les semaines du clic (DateField.saveWeeks()). Le jeton
// cliqué n'est plus dans la page quand le clic arrive ici, ses voisins repeints avec lui : la liste se lit sur le chemin
// de l'événement, que delegateEventListener() ne parcourt pas, et son champ par son identifiant, DateField.getWeeksWrapper()
// ne partant que d'un nœud encore dans la liste
document.addEventListener('click', e => {

	const list = e.composedPath().find(node => node instanceof Element && node.matches('.field-weeks-list'));
	const wrapper = (list === undefined) ? null : document.getElementById(list.dataset.dropdownId.replace(/-week-list$/, ''));

	if(wrapper === null || wrapper.firstParent('[data-series-write-tile="harvest"]') === null) {
		return;
	}

	SeriesWrite.onHarvestClick(wrapper.firstParent('[data-series-write]'));

});

// Un clic sur une tuile la choisit ; celui sur sa valeur, son lien util-quick, ouvre aussi sa saisie (quickInline.js)
// et le calendrier de l'étape, celui sur son matériel la boîte du matériel seule. Un clic dans une saisie ouverte reste
// à ses champs
document.delegateEventListener('click', '[data-series-write-tile]', function(e) {

	if(e.target.closest('.util-quick-inline-field') !== null) {
		return;
	}

	const frise = this.firstParent('[data-series-write]');

	if(e.target.closest('.series-write-tile-value [data-quick-inline-open]') !== null) {
		e.preventDefault();
		SeriesWrite.open(this);
		return;
	}

	frise.chosen = this.dataset.seriesWriteTile;
	SeriesWrite.select(frise);

	if(e.target.closest('[data-series-write-tools] [data-quick-inline-open]') !== null) {
		e.preventDefault();
		SeriesWrite.openTools(e.target.closest('.util-quick-inline'));
	}

});

// Entrée sur la valeur ouvre la saisie (quickInline.js), puis le calendrier de l'étape comme le clic
document.delegateEventListener('keydown', '[data-series-write-tile] .series-write-tile-value [data-quick-inline-open]', function(e) {

	if(e.key === 'Enter') {
		SeriesWrite.openCalendar(this.firstParent('[data-series-write-tile]'));
	}

});

document.delegateEventListener('keydown', '[data-series-write-tools] [data-quick-inline-open]', function(e) {

	if(e.key === 'Enter') {
		e.preventDefault();
		SeriesWrite.openTools(this.firstParent('.util-quick-inline'));
	}

});

// La saisie à suggestions prévient de chaque choix et de chaque retrait le bloc du matériel de sa tuile
// (data-autocomplete-dispatch), sans faire remonter l'événement
document.delegateEventListener('autocompleteUpdate', '[data-series-write-tools]', function() {
	SeriesWrite.renderTools(this);
});

document.delegateEventListener('click', '[data-series-write-reset]', function(e) {
	e.preventDefault();
	SeriesWrite.reset(this.firstParent('[data-series-write]'));
});

document.delegateEventListener('click', '[data-series-write-erase]', function(e) {
	e.preventDefault();
	SeriesWrite.erase(this.firstParent('[data-series-write]'), this.firstParent('[data-series-write-tile]'));
});

// Ouverte, la liste est portée sous <body> (Lime.Dropdown) : elle retrouve son lien par son data-dropdown-id, et la frise
// se règle une fois la liste rendue à sa place
document.delegateEventListener('click', '[data-series-write-source-value]', function(e) {

	e.preventDefault();

	const value = this.dataset.seriesWriteSourceValue;
	const button = qs('[data-dropdown-id="'+ this.firstParent('.dropdown-list').dataset.dropdownId.replace(/-list$/, '') +'"]');

	Lime.Dropdown.close(button).then(() => SeriesWrite.chooseSource(button.firstParent('[data-series-write]'), value));

});

// L'interrupteur allume et éteint l'assistant, le choix de sa source, ses valeurs, ses semaines conseillées et son survol,
// sans changer la source. Le choix se garde sur l'adhésion : la frise suivante, une production ajoutée comme un
// formulaire rouvert, s'ouvre dans la même position (CultivationUi::getFrise())
document.delegateEventListener('click', '[data-series-write-source-activate]', function(e) {

	e.preventDefault();

	const frise = this.firstParent('[data-series-write]');
	const assistant = (frise.dataset.assistant === undefined);

	frise.toggleAttribute('data-assistant', assistant);
	SeriesWrite.renderSource(frise, SeriesWrite.dates(frise).start);
	// La première étape à choisir dépend de l'assistant (SeriesWrite.firstStep())
	SeriesWrite.select(frise);

	if(frise.dataset.member === undefined) {
		return;
	}

	new Ajax.Query()
		.url('/structure/member:doUpdateSeriesAssistant')
		.method('post')
		.body({
			id: frise.dataset.member,
			viewSeriesAssistant: assistant ? '1' : '0'
		})
		.fetch();

});

// L'implantation se choisit avant la frise, dans la même rubrique : le choix d'avant se garde sur le contrôle
// segmenté (CultivationUi::getFriseSeedling()), un bouton radio ne recevant que le choix nouveau
document.delegateEventListener('change', '.series-write-plant [data-series-write-previous] input[name^="seedling"]', function() {

	const plant = this.firstParent('.series-write-plant');
	const segments = this.firstParent('[data-series-write-previous]');
	const previous = segments.dataset.seriesWritePrevious;

	// Une implantation choisie repart de sa première étape à choisir (SeriesWrite.firstStep()), pas de la tuile cliquée avant
	plant.qs('[data-series-write]', frise => {
		frise.chosen = undefined;
		SeriesWrite.reload(frise, previous === '' ? null : (previous === 'sowing' ? 'semis-direct' : 'plantation'));
	});
	segments.dataset.seriesWritePrevious = this.value;

	// Ce que la production attendait de son premier choix paraît (SeriesUi::addFromPlant()) : aucun choix ne ramène à vide
	plant.classList.remove('series-write-plant-unset');

	// Le refus d'une production sans implantation tombe avec le choix qu'il demandait
	Lime.Alert.hideErrors(this.firstParent('[data-wrapper]'));

});

document.delegateEventListener('change', '#series-create-plant [name="mode"]', function() {
	this.firstParent('form').qsa('[data-series-write]', frise => SeriesWrite.reload(frise, null));
});

// Le nombre de plants et la récolte prévue suivent la saisie de la surface comme celle de la production. L'écoute
// est hors capture, pour lire le formulaire après les gestionnaires des champs (Crop.changeSpacing() change le mode).
// Le formulaire sans [data-series-write-notes] ne trouve rien à mettre à jour : le sélecteur n'a pas besoin de :has(),
// que Firefox 115 ESR refuse à chaque saisie et à chaque clic
['input', 'change', 'click'].forEach(type => document.delegateEventListener(type, 'form :is(input, select, a)', function() {
	this.firstParent('form').qsa('[data-series-write-notes]', plant => SeriesWrite.updateNotes(plant));
}, {capture: false}));

// La semaine touchée et l'étape qu'elle pose, lues avant la pose, après laquelle placing() ne rend plus l'étape : l'aperçu de l'assistant s'y montre au doigt (plus bas)
document.delegateEventListener('pointerdown', '[data-series-write-rail]', function(e) {
	const frise = this.firstParent('[data-series-write]');
	frise.touchedAt = SeriesWrite.indexAt(frise, this, e.clientX);
	frise.touchedStep = (SeriesWrite.harvestPending(frise) !== null) ? 'harvest' : ((e.target.closest('[data-series-write-range]') === null) ? SeriesWrite.placing(frise, frise.touchedAt) : null);
	frise.touchedPosed = SeriesWrite.posed(frise);
});

// La frise se règle au pointeur, qu'on peut glisser, et aux flèches
document.delegateEventListener('pointerdown', '[data-series-write-rail]', function(e) {

	// Le bouton principal seul, et un seul doigt, comme au plan de culture (series.js, isPrimaryPointer())
	if(e.isPrimary === false || e.button !== 0) {
		return;
	}

	const frise = this.firstParent('[data-series-write]');

	// La récolte qui attend sa fin la reçoit de ce clic, n'importe où sur le rail hors de sa propre marque, qui se glisse
	if(SeriesWrite.harvestPending(frise) !== null && e.target.closest('[data-series-write-range="harvest"]') === null) {
		e.preventDefault();
		SeriesWrite.closeHarvest(frise, SeriesWrite.indexAt(frise, this, e.clientX));
		return;
	}

	const grip = SeriesWrite.grip(frise, e.target);

	if(grip !== null) {
		e.preventDefault();
		SeriesWrite.startGrip(frise, this, grip, e);
		return;
	}

	// Un clic hors des marques ne pose que l'étape sélectionnée qui manque (placing()), jamais ne déplace une étape posée
	const index = SeriesWrite.indexAt(frise, this, e.clientX);
	const step = (e.target.closest('[data-series-write-range]') === null) ? SeriesWrite.placing(frise, index) : null;

	if(step === SeriesWrite.startAction(frise)) {
		SeriesWrite.moveTo(frise, index);
	} else if(step !== null) {
		SeriesWrite.place(frise, step, index);
	}

	// Le glissé tire la récolte qui se pose, ou fait défiler la frise quand l'appui sur le fond ne pose rien
	if(step === 'harvest') {
		e.preventDefault();
		SeriesWrite.startHarvest(frise, this, index, e);
	} else if(step === null && e.target.closest('[data-series-write-range]') === null) {
		SeriesWrite.startPan(frise, this, e);
	}

	if(step !== null) {
		SeriesWrite.selectNext(frise, step);
	}

});

// La souris montre sur le rail la marque de l'étape qu'un clic poserait (placing()), avec sa semaine. Rien au toucher,
// où le doigt pose directement
document.delegateEventListener('pointermove', '[data-series-write-rail]', function(e) {

	const frise = this.firstParent('[data-series-write]');
	const ghost = this.qs('[data-series-write-ghost]');
	const index = SeriesWrite.indexAt(frise, this, e.clientX);

	if(
		e.pointerType === 'mouse' &&
		this.classList.contains('series-write-rail-dragging') === false &&
		SeriesWrite.harvestPending(frise) !== null
	) {

		this.classList.remove('series-write-rail-pan');
		SeriesWrite.hidePreview(frise);

		if(e.target.closest('[data-series-write-range="harvest"]') === null) {
			SeriesWrite.previewHarvestEnd(frise, this, index);
		} else {
			ghost.classList.add('hide');
			delete ghost.dataset.step;
		}

		return;

	}

	const step = (
		e.pointerType === 'mouse' &&
		this.classList.contains('series-write-rail-dragging') === false &&
		e.target.closest('[data-series-write-range]') === null
	) ? SeriesWrite.placing(frise, index) : null;

	// Le fond qui ne pose rien se saisit pour faire défiler la frise (startPan())
	this.classList.toggle('series-write-rail-pan', step === null && e.target.closest('[data-series-write-range]') === null);

	// Allumé, l'assistant montre la série que sa source donne à la semaine survolée, à la place de la marque de
	// l'implantation ; la pépinière ou la récolte à poser gardent la leur
	if(SeriesWrite.isAssisted(frise) && e.pointerType === 'mouse' && SeriesWrite.previewing(frise, step)) {

		ghost.classList.add('hide');
		delete ghost.dataset.step;

		if(this.classList.contains('series-write-rail-dragging')) {
			SeriesWrite.hidePreview(frise);
		} else {
			SeriesWrite.preview(frise, index);
		}

		return;

	}

	SeriesWrite.hidePreview(frise);

	ghost.classList.toggle('hide', step === null);

	if(step === null) {
		delete ghost.dataset.step;
		return;
	}

	const track = this.qs('.util-rail-track').getBoundingClientRect();
	const left = Math.max(0, Math.min(1, (e.clientX - track.left) / track.width)) * 100;
	const growth = this.qs('[data-series-write-range="growth"]');
	const color = {
		'semis-pepiniere': this.qs('[data-series-write-range="seedling"]').style.getPropertyValue('--series-write-color'),
		'plantation': growth.dataset.colorPlanting,
		'semis-direct': growth.dataset.colorSowing,
		'harvest': 'var(--harvest)',
	}[step];

	const label = ghost.qs('[data-series-write-ghost-label]');

	ghost.dataset.step = step;
	ghost.style.left = left +'%';
	ghost.style.width = '0';
	ghost.style.setProperty('--series-write-color', color);
	label.textContent = frise.qs('[data-series-write-tile="'+ step +'"] .util-legend-item').textContent.trim() +' · '+ SeriesWrite.texts(frise).week.replace('{week}', SeriesWrite.weekOf(frise, index)).replace('{year}', SeriesWrite.yearTile(frise, SeriesWrite.yearOf(frise, index)));

	// Le nom va à droite s'il y tient, jusqu'au bout du rail, ou jusqu'au point de l'implantation pour la pépinière,
	// posée avant elle ; à gauche s'il y tient. Sinon il reste à droite : passé sur le point de l'implantation, il se lit
	// encore, quand le bord du rail le couperait. Mesuré une fois le texte écrit
	const width = label.getBoundingClientRect().width + 2 * rem();
	const right = ((step === 'semis-pepiniere') ? growth.getBoundingClientRect().left : track.right) - e.clientX;
	const before = e.clientX - track.left;

	ghost.classList.toggle('series-write-ghost-end', right < width && before >= width);
	SeriesWrite.selectGhost(frise);

});

// pointerleave ne remonte pas : la capture le reçoit aussi des enfants du rail, que la souris quitte sans sortir du rail
document.delegateEventListener('pointerleave', '[data-series-write-rail]', function(e) {
	if(e.target === this) {
		this.qs('[data-series-write-ghost]').classList.add('hide');
		// Au doigt, l'aperçu de l'assistant reste après le toucher, jusqu'au suivant
		if(e.pointerType === 'mouse') {
			SeriesWrite.hidePreview(this.firstParent('[data-series-write]'));
		}
	}
}, {capture: true});

// Au doigt, sans survol, toucher le rail hors des marques montre l'aperçu de l'assistant à cette semaine, en plus de
// ce que le toucher pose ; le glissé d'une marque le retire. L'étape se lit avant la pose (touchedAt, plus haut)
document.delegateEventListener('pointerdown', '[data-series-write-rail]', function(e) {

	const frise = this.firstParent('[data-series-write]');

	this.qs('[data-series-write-ghost]').classList.add('hide');

	if(SeriesWrite.isAssisted(frise) && e.pointerType !== 'mouse' && e.target.closest('[data-series-write-range]') === null && SeriesWrite.previewing(frise, frise.touchedStep, frise.touchedPosed)) {
		SeriesWrite.preview(frise, frise.touchedAt);
	} else {
		SeriesWrite.hidePreview(frise);
	}

});

document.delegateEventListener('keydown', '[data-series-write-rail]', function(e) {

	if(['ArrowLeft', 'ArrowRight'].includes(e.key) === false) {
		return;
	}

	e.preventDefault();

	const frise = this.firstParent('[data-series-write]');
	const start = SeriesWrite.dates(frise).start;

	if(start !== null) {
		const weeks = SeriesWrite.cycleWeeks(frise, SeriesWrite.dates(frise));
		SeriesWrite.moveTo(frise, start + SeriesWrite.limit(frise, weeks, e.key === 'ArrowLeft' ? -1 : 1));
	}

});

// « Créer la série » sans semaine d'implantation met en erreur la tuile qui la demande. L'écoute est sur window : en capture
// sur document, l'envoi des formulaires de Lime passe avant et arrête l'événement (form.js)
window.addEventListener('submit', e => {

	// En modification, le champ caché « id » masque form.id
	if(e.target.getAttribute('id') !== 'series-create-plant') {
		return;
	}

	const frises = Array.from(e.target.qsa('[data-series-write]'));

	// Une production neuve, à la création comme à la modification, demande son implantation. Une
	// production enregistrée, qui porte sa culture, peut rester sans implantation, comme une culture pérenne après sa
	// première saison. Dans Modifier l'itinéraire, une production enregistrée porte la sienne (`crop`,
	// \sequence\SequenceUi::update()) ; à la création depuis un itinéraire, `crop` ne dit pas qu'elle est enregistrée
	const production = e.target.qs('#series-create-plant-list')?.dataset.productionName ?? 'cultivation';
	const unset = frises.filter(frise => SeriesWrite.seedling(frise) === '' && SeriesWrite.plant(frise).qs('[name="'+ production + SeriesWrite.suffix(frise) +'"]') === null);

	if(unset.length > 0) {
		e.preventDefault();
		e.stopImmediatePropagation();
		Lime.Alert.showErrors(e.target, unset.map(frise => {
			const name = 'seedling'+ SeriesWrite.suffix(frise);
			return [name +'.check', SeriesWrite.texts(frise).unset, name];
		}));
		return;
	}

	const unsetWeek = frises.filter(frise => SeriesWrite.seedling(frise) !== '' && SeriesWrite.dates(frise).start === null && SeriesWrite.fixed(frise, SeriesWrite.startAction(frise)) === false);

	if(unsetWeek.length > 0) {
		e.preventDefault();
		e.stopImmediatePropagation();
		Lime.Alert.showErrors(e.target, unsetWeek.map(frise => {
			const step = SeriesWrite.startAction(frise);
			const name = 'actions'+ SeriesWrite.suffix(frise) +'['+ step +']';
			return [name +'.week', SeriesWrite.texts(frise).unsetWeek[step], name];
		}));
	}

}, true);

/*
 * La section « Prix de vente » de chaque production (SeriesUi::getForecast()) : une carte par unité de vente, lue pour
 * une saison. Seule la carte de l'unité de récolte choisie se montre et part, et seulement si la saison du formulaire
 * est encore la sienne : ses prix seraient sinon ceux d'une autre saison. Une carte ne s'écrit qu'une fois saisie
 * (`forecastWrite[n]`, qui porte la saison de la carte), le serveur décidant seul de ce qu'il écrit.
 */
class SeriesForecast {

	static refreshAll(form) {
		form.qsa('[data-series-forecast]', section => this.refresh(section));
	}

	static refresh(section) {

		const form = section.firstParent('form');
		const season = form.qs('[name="season"]').value;
		const unit = section.firstParent('[data-series-write-production]').qs('[name^="mainUnit["]').value;

		let otherSeason = false;

		section.qsa('.series-write-forecast-unit', fieldset => {

			const shown = (fieldset.dataset.unit === unit && fieldset.dataset.season === season);

			if(fieldset.dataset.unit === unit && fieldset.dataset.season !== season) {
				otherSeason = true;
			}

			fieldset.classList.toggle('hide', shown === false);
			fieldset.disabled = (shown === false);

		});

		section.qsa(':scope > .util-fold-summary [data-unit]', node => node.classList.toggle('hide', otherSeason || node.dataset.unit !== unit));

		const note = section.qs('.series-write-forecast-season');
		note.textContent = otherSeason ? note.dataset.text.replace('{season}', season) : '';
		note.classList.toggle('hide', otherSeason === false);

		const title = section.qs('.series-write-forecast-title');
		title.textContent = title.dataset.text.replace('{season}', season);

	}

}

document.delegateEventListener('input', '.series-write-forecast-unit', function() {
	this.qs('[name^="forecastWrite["]').value = this.dataset.season;
});

document.delegateEventListener('change', '[data-series-write-production] [name^="mainUnit["]', function() {
	this.firstParent('[data-series-write-production]').qs('[data-series-forecast]', section => SeriesForecast.refresh(section));
});

document.delegateEventListener('change', '#series-create-plant [name="season"]', function() {
	SeriesForecast.refreshAll(this.firstParent('form'));
	SeriesWrite.renderSeasonAdded(this.firstParent('form'));
});

// Une saison changée sans événement (SeriesWrite.updateSeason() en pose une) ne doit pas envoyer les prix d'une autre
window.addEventListener('submit', e => {

	if(e.target.getAttribute('id') === 'series-create-plant') {
		SeriesForecast.refreshAll(e.target);
	}

}, true);
