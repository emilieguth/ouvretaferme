/**
 * La fiche d'une série au jour montré : son stade, ses dates prévues et réalisées, ses cultures, ce qu'elle a donné, ses
 * planches et ses interventions. Le plan 3D (`MapSceneSheet`) et le plan d'assolement (`SeriesPlaceSheet`) la rendent tous
 * deux, sur la donnée au format de la scène (`\series\SeriesLib::getForScene()`, `getSheet()`), avec le calendrier du socle
 * (`base/scene/static/js/stage.js`). Tout ce qu'elle écrit vient d'ici : les deux écrans ne divergent pas.
 *
 * Le plan de culture l'ouvre avec `frieze` : les semaines des interventions et de la récolte y sont posées sur une frise,
 * qui remplace les rangs de la plantation et de la récolte et le tableau des interventions, et la vignette de chaque
 * espèce (`vignettes`, par l'id de la culture) précède son nom. Elle y reprend aussi des colonnes du plan (`figures`,
 * `PlaceSheetUi::getFigures()`) : le chiffre d'affaires prévisionnel sous chaque espèce, et ce que la série occupe sur la
 * ligne des planches, qui se déplie sur leur liste.
 */
class SeriesSheet {

	// Prévu et réalisé ne s'écrivent tous deux qu'à plus de six jours d'écart : en deçà, c'est la même semaine à un jour près
	static GAP_DAYS = 6;

	constructor({ texts, plan, stage, frieze = false, vignettes = {}, figures = null }) {

		this.texts = texts;
		this.plan = plan;
		this.stage = stage;
		this.frieze = frieze;
		this.vignettes = vignettes;
		this.figures = frieze ? figures : null;

		this.series = new Map(plan.series.map(series => [series.id, series]));
		this.beds = new Map(plan.beds.map(bed => [bed.id, bed]));
		this.plots = new Map(plan.plots.map(plot => [plot.id, plot]));
		this.zones = new Map(plan.zones.map(zone => [zone.id, zone]));
		this.actions = new Map(plan.actions.map(action => [action.id, action]));
		this.tasks = SeriesSheet.group(plan.tasks, plan.columns.tasks);
		this.harvests = SeriesSheet.group(plan.harvests, plan.columns.harvests);

		this.placesBySeries = new Map();

		for(const place of plan.places) {

			if(this.placesBySeries.has(place.series) === false) {
				this.placesBySeries.set(place.series, []);
			}

			this.placesBySeries.get(place.series).push(place);

		}

	}

	/**
	 * Le calendrier d'une série (`stage.timeline()`), ou null quand rien ne la date. `actions` porte le fqn de chaque action par
	 * son id : la mise en place d'une série se lit à l'action de ses interventions. Une série se date sur sa propre saison, que
	 * la scène qui la pose montre la sienne ou une voisine.
	 */
	static timeline(stage, series, tasks, harvests, actions) {

		return stage.timeline(
			series,
			tasks.map(task => ({
				fqn: actions.get(task.action) ?? null,
				planned: SeriesSheet.monday(stage, task.plannedWeek),
				done: task.done ? (task.doneDate ?? SeriesSheet.monday(stage, task.doneWeek)) : null
			})),
			harvests,
			series.season
		);

	}

	/**
	 * Remplit `container` de la fiche de la série `id` au jour `date`, au format 'AAAA-MM-JJ'. Un rang qui n'aurait rien à
	 * dire, une date non saisie ou une récolte encore nulle, ne s'écrit pas.
	 */
	render(container, id, date) {

		const series = this.series.get(id);
		const tasksAll = this.tasks.get(id) ?? [];
		const harvestsAll = this.harvests.get(id) ?? [];
		const fqns = new Map([...this.actions.values()].map(action => [action.id, action.fqn]));

		const timeline = SeriesSheet.timeline(this.stage, series, tasksAll, harvestsAll, fqns);
		const stage = this.stage;

		const rows = SeriesSheet.rows(container);

		if(timeline !== null && this.frieze === false) {

			// Sans semis ni plantation faits, le réalisé de la timeline est la date de la série : seul le prévu se dit
			const startFqn = (timeline.kind === 'sowing') ? 'semis-direct' : 'plantation';
			const started = this.action(tasksAll, startFqn, true);
			const start = this.compare(timeline.planned.start, (started !== null) ? timeline.real.start : null, started);

			if(start !== null) {
				SeriesSheet.row(rows, this.step(startFqn, (timeline.kind === 'sowing') ? this.texts.sowing : this.texts.planting), start);
			}

			// Le réalisé de la timeline prend le prévu tant que rien n'est récolté : seule une récolte saisie le dit
			const picked = harvestsAll.length > 0;
			const harvest = this.compare(timeline.planned.harvestFirst, picked ? timeline.real.harvestFirst : null, this.action(tasksAll, 'recolte', false));

			if(harvest !== null) {
				SeriesSheet.row(rows, this.step('recolte', this.texts.harvest), harvest);
			}

		}

		for(const cultivation of series.cultivations) {

			const varieties = cultivation.varieties.length > 0 ? cultivation.varieties.join(', ') : this.texts.noVariety;

			if(this.frieze && this.vignettes[cultivation.id] !== undefined) {
				this.plant(rows, cultivation, varieties);
			} else {
				SeriesSheet.stack(rows, cultivation.plant, varieties, true);
			}

			const sales = this.figures?.sales[cultivation.id];

			if(sales !== undefined) {
				SeriesSheet.row(rows, this.figures.salesLabel, SeriesSheet.sum(sales));
			}

		}

		const harvested = harvestsAll.filter(harvest => harvest.date <= date);
		const quantities = SeriesSheet.quantities(this.texts, harvested);

		if(quantities !== null) {
			SeriesSheet.row(rows, this.texts.harvested, SeriesSheet.sum(quantities));
		}

		this.renderYield(rows, series, harvested);

		const places = (this.placesBySeries.get(id) ?? []).map(place => {
			const bed = this.beds.get(place.bed);
			const size = this.placeSize(place);
			return (bed.name ?? this.placeName(bed)) + (size === null ? '' : ' · '+ size);
		});

		if(this.figures !== null && this.figures.area !== '') {
			this.renderBeds(rows, places);
		} else {
			SeriesSheet.stack(rows, this.texts.beds, places.join(', '), false);
		}

		const tasks = tasksAll
			.map(task => ({ task, action: this.actions.get(task.action) ?? null, planned: SeriesSheet.monday(stage, task.plannedWeek), done: task.done ? (task.doneDate ?? SeriesSheet.monday(stage, task.doneWeek)) : null }))
			.sort((a, b) => (a.planned ?? a.done ?? '').localeCompare(b.planned ?? b.done ?? ''));

		if(this.frieze === false) {
			if(tasks.length === 0) {
				SeriesSheet.row(rows, this.texts.noTask);
			} else {
				SeriesSheet.header(rows, [this.texts.tasks, this.texts.weeks]);
			}
		}

		// Une intervention répétée, un désherbage chaque semaine, se lit en une ligne par état : les faites avec la dernière, les
		// prévues avec la première. Une intervention faite après le jour montré est encore à venir ce jour-là
		const groups = new Map();

		for(const { task, action, planned, done } of tasks) {

			const finished = (done !== null && done <= date);
			const key = task.action +'-'+ finished;
			const when = finished ? done : (planned ?? done);

			if(groups.has(key) === false) {
				groups.set(key, { action, finished, count: 0, first: when, last: when, days: [] });
			}

			const group = groups.get(key);
			group.count++;

			if(when !== null) {
				group.days.push(when);
			}

			if(when !== null) {
				group.first = (group.first === null || when < group.first) ? when : group.first;
				group.last = (group.last === null || when > group.last) ? when : group.last;
			}

		}

		if(this.frieze) {
			this.renderFrieze(container, rows, [...groups.values()], harvestsAll, series, date);
			return;
		}

		for(const { action, finished, count, first, last } of groups.values()) {

			const name = this.taskName(action?.color ?? null, action?.name ?? '', count);

			let weeks;

			if(first === null) {
				weeks = this.texts.taskTodo;
			} else if(this.weekText(first) === this.weekText(last)) {
				weeks = this.weekText(first);
			} else {
				weeks = this.texts.taskWeeks.replace('{from}', this.weekText(first)).replace('{to}', this.weekText(last));
			}

			SeriesSheet.row(rows, name, (first === null) ? SeriesSheet.muted(weeks) : SeriesSheet.week(weeks, finished && action !== null));

		}

	}

	// Les étapes que la frise dessine, dans l'ordre où elles se posent : la dernière passe devant
	static FRIEZE_RANKS = { 'semis-pepiniere': 1, 'semis-direct': 1, plantation: 2, recolte: 3 };

	/**
	 * Les semaines du semis, de la plantation et de la récolte sur une frise, puis une ligne par étape, toutes les
	 * interventions comprises, son nom et ses semaines. Chaque groupe d'interventions est une étape ; la récolte en est
	 * une seule, qui réunit les récoltes saisies et les interventions de l'action Récolte, comme le calendrier de la
	 * série (`stage.timeline()`) : faite jusqu'au jour montré, prévue sur les semaines prévues des cultures qui suivent
	 * la dernière récolte faite, celles d'avant étant dépassées par le réalisé. Une étape garde ses semaines en suites
	 * de semaines consécutives : trois semis en s1, s5 et s9 font trois marques, et non un trait de s1 à s9.
	 */
	renderFrieze(container, rows, groups, harvests, series, date) {

		const harvest = [...this.actions.values()].find(action => action.fqn === 'recolte') ?? null;
		const today = this.mondayOf(date);

		const steps = groups
			.filter(group => group.action?.fqn !== 'recolte')
			.map(group => ({
				name: group.action?.name ?? '',
				color: group.action?.color ?? null,
				count: group.count,
				done: group.finished && group.action !== null,
				runs: SeriesSheet.runs(group.days.map(day => this.mondayOf(day)), group.finished),
				rank: SeriesSheet.FRIEZE_RANKS[group.action?.fqn] ?? 0,
				bar: false
			}));

		const harvestTasks = groups.filter(group => group.action?.fqn === 'recolte');

		const harvestDone = new Set([
			...harvests.filter(item => item.date <= date).map(item => this.mondayOf(item.date)),
			...harvestTasks.filter(group => group.finished).flatMap(group => group.days.map(day => this.mondayOf(day)))
		]);

		const harvestLast = [...harvestDone].sort().pop() ?? '';

		const harvestPlanned = new Set([
			...series.cultivations.flatMap(cultivation => cultivation.harvestWeeksExpected ?? []).map(week => SeriesSheet.monday(this.stage, week)),
			...harvestTasks.filter(group => group.finished === false).flatMap(group => group.days.map(day => this.mondayOf(day)))
		].filter(monday => monday > harvestLast));

		if(harvestDone.size + harvestPlanned.size > 0) {
			steps.push({
				name: this.texts.harvest,
				color: harvest?.color ?? null,
				count: 0,
				done: harvestDone.size > 0,
				runs: [...SeriesSheet.runs([...harvestDone], true), ...SeriesSheet.runs([...harvestPlanned], false)],
				rank: SeriesSheet.FRIEZE_RANKS.recolte,
				bar: true
			});
		}

		if(steps.length === 0) {
			SeriesSheet.row(rows, this.texts.noTask);
			return;
		}

		// Une étape sans semaine, une intervention à planifier, n'a que sa ligne, sous les autres
		steps.sort((a, b) => (a.runs[0]?.first ?? '9999').localeCompare(b.runs[0]?.first ?? '9999'));

		const block = document.createElement('div');
		block.className = 'series-sheet-frieze';

		SeriesSheet.header(SeriesSheet.rows(block), [this.texts.tasks]);

		// La frise ne porte que l'implantation et la récolte, la récolte devant la plantation, la plantation devant le
		// semis quand elles tombent la même semaine ; les autres interventions n'ont que leur ligne
		const marked = steps.filter(step => step.rank > 0).sort((a, b) => a.rank - b.rank);
		const mondays = marked.flatMap(step => step.runs.flatMap(run => [run.first, run.last]));

		if(mondays.length > 0) {
			block.append(this.graph(marked, mondays, today));
		}

		const legend = SeriesSheet.rows(block);

		for(const step of steps) {

			const runs = [...step.runs].sort((a, b) => a.first.localeCompare(b.first));
			const first = runs[0] ?? null;
			const last = runs.reduce((a, b) => (a === null || b.last > a.last) ? b : a, null);

			let weeks;

			if(first === null) {
				weeks = SeriesSheet.muted(this.texts.taskTodo);
			} else if(first.first === last.last) {
				weeks = SeriesSheet.week(this.weekText(first.first), first.done);
			} else {
				weeks = this.weeks(first, last);
			}

			SeriesSheet.row(legend, this.taskName(step.color, step.name, step.count), weeks);

		}

		container.append(block);

	}

	/**
	 * La frise : une semaine de marge de chaque côté des marques, à la couleur de leur étape, pleines quand elles sont
	 * faites, cerclées quand elles sont prévues. Comme sur la frise du plan de culture, le semis et la plantation font un
	 * rond par semaine, tous de la même taille, et la récolte une barre sur chaque suite de semaines (décidé le
	 * 2026-12-04). Le jour montré se pose en trait, sa semaine écrite au pied, et l'initiale de chaque mois sous sa
	 * première semaine.
	 */
	graph(steps, mondays, today) {

		const first = SeriesSheet.addDays(mondays.reduce((a, b) => a < b ? a : b), -7);
		const last = SeriesSheet.addDays(mondays.reduce((a, b) => a > b ? a : b), 7);
		const count = SeriesSheet.daysBetween(first, last) / 7 + 1;
		const at = monday => (SeriesSheet.daysBetween(first, monday) / 7 + 0.5) / count * 100;
		const cell = 100 / count;
		const percent = value => value.toFixed(4) +'%';

		const graph = document.createElement('div');
		graph.className = 'series-sheet-frieze-graph';

		const track = document.createElement('div');
		track.className = 'series-sheet-frieze-track';

		const now = (today >= first && today <= last);

		if(now) {
			const line = document.createElement('div');
			line.className = 'series-sheet-frieze-now';
			line.style.left = percent(at(today));
			track.append(line);
		}

		for(const step of steps) {

			for(const run of step.runs) {

				if(step.bar) {
					SeriesSheet.friezeMark(track, step, run, percent(at(run.first) - cell / 2), percent(at(run.last) - at(run.first) + cell));
					continue;
				}

				for(let monday = run.first; monday <= run.last; monday = SeriesSheet.addDays(monday, 7)) {
					SeriesSheet.friezeMark(track, step, run, percent(at(monday)), null);
				}

			}

		}

		const months = document.createElement('div');
		months.className = 'series-sheet-frieze-months';

		const initial = new Intl.DateTimeFormat(document.documentElement.lang || 'fr', { month: 'narrow', timeZone: 'UTC' });

		// La première semaine d'un mois est celle dont le jeudi tombe dans ses sept premiers jours ; la première de la frise
		// porte aussi l'initiale de son mois tant qu'il lui en reste au moins une autre semaine
		for(let index = 0; index < count; index++) {

			const thursday = new Date(Date.parse(SeriesSheet.addDays(first, index * 7 + 3)));
			const day = thursday.getUTCDate();

			if(day <= 7 || (index === 0 && day <= 21)) {
				const month = document.createElement('span');
				month.style.left = percent(index / count * 100);
				month.textContent = initial.format(thursday);
				months.append(month);
			}

		}

		if(now) {
			const label = document.createElement('b');
			label.className = 'series-sheet-frieze-now-label';
			label.style.left = percent(at(today));
			label.style.setProperty('--now', at(today).toFixed(4));
			label.textContent = this.weekText(today);
			months.append(label);
		}

		graph.append(track, months);

		return graph;

	}

	// Une marque de la frise : une barre de `width`, ou un rond quand elle n'en a pas
	static friezeMark(track, step, run, left, width) {

		const mark = document.createElement('div');
		mark.className = 'series-sheet-frieze-mark';
		mark.classList.toggle('is-planned', run.done === false);
		mark.classList.toggle('is-dot', width === null);
		mark.style.setProperty('--mark', step.color ?? 'var(--muted)');
		mark.style.left = left;

		if(width !== null) {
			mark.style.width = width;
		}

		track.append(mark);

	}

	/**
	 * « s49 → s53 » d'une étape de la frise, chaque bout pesé comme sa marque : en gras quand sa semaine est faite, en
	 * gris quand elle est prévue, pour que la récolte faite en s49 et prévue jusqu'en s53 se lise comme sur la frise.
	 */
	weeks(first, last) {

		const weeks = document.createElement('span');

		for(const part of this.texts.taskWeeks.split(/(\{from\}|\{to\})/)) {

			if(part === '{from}') {
				weeks.append(SeriesSheet.week(this.weekText(first.first), first.done));
			} else if(part === '{to}') {
				weeks.append(SeriesSheet.week(this.weekText(last.last), last.done));
			} else if(part !== '') {
				weeks.append(SeriesSheet.muted(part));
			}

		}

		return weeks;

	}

	/**
	 * La ligne des planches de la fiche du plan de culture : ce que la série occupe, écrit comme sa colonne Linéaire, en
	 * orange quand l'objectif n'est pas atteint, et le chevron qui déplie la liste des planches (util-fold-wide). Une
	 * série sans planche garde la ligne simple, sans pli.
	 */
	renderBeds(rows, places) {

		const value = SeriesSheet.sum(this.figures.area);
		value.classList.toggle('color-todo', this.figures.areaMissing);

		if(places.length === 0) {
			SeriesSheet.row(rows, this.texts.beds, value);
			return;
		}

		const row = document.createElement('div');
		row.className = 'util-row';

		const fold = document.createElement('div');
		fold.className = 'util-fold util-fold-wide series-sheet-beds';

		const head = document.createElement('button');
		head.type = 'button';
		head.className = 'util-fold-head';

		const label = document.createElement('span');
		label.append(this.texts.beds);

		const chevron = document.createElement('span');
		chevron.className = 'util-fold-chevron';
		chevron.innerHTML = Lime.Asset.icon('chevron-down');

		head.append(label, value, chevron);

		const content = document.createElement('div');
		content.className = 'util-fold-content series-sheet-stack';
		content.append(places.join(', '));

		fold.append(head, content);
		row.append(fold);
		rows.append(row);

	}

	// L'espèce d'une culture derrière sa vignette, ses variétés en gris dessous
	plant(rows, cultivation, varieties) {

		const row = document.createElement('div');
		row.className = 'util-row';

		const cell = document.createElement('div');
		cell.className = 'series-sheet-plant';

		const vignette = document.createElement('template');
		vignette.innerHTML = this.vignettes[cultivation.id];

		const name = document.createElement('div');
		name.append(cultivation.plant);

		const below = document.createElement('div');
		below.className = 'series-sheet-stack color-muted';
		below.append(varieties);

		const text = document.createElement('div');
		text.append(name, below);

		cell.append(vignette.content, text);
		row.append(cell);
		rows.append(row);

	}

	// Le nom d'une intervention derrière le rond de son action, et le nombre de fois qu'elle revient
	taskName(color, text, count) {

		const label = document.createElement('span');
		label.className = 'series-sheet-task-label';
		label.append(text);

		if(count > 1) {
			const counter = document.createElement('span');
			counter.className = 'util-counter';
			counter.textContent = count;
			label.append(counter);
		}

		const name = document.createElement('div');
		name.className = 'series-sheet-task';
		name.append(SeriesSheet.circle(color), label);

		return name;

	}

	// Le lundi de la semaine d'une date 'AAAA-MM-JJ'
	mondayOf(date) {

		const { year, week } = this.stage.week(date);

		return this.stage.monday(year, week);

	}

	/**
	 * Les suites de semaines consécutives d'une liste de lundis, chacune de son premier à son dernier lundi.
	 */
	static runs(mondays, done) {

		const runs = [];

		for(const monday of [...new Set(mondays)].sort()) {

			const run = runs.at(-1);

			if(run !== undefined && SeriesSheet.daysBetween(run.last, monday) === 7) {
				run.last = monday;
			} else {
				runs.push({ first: monday, last: monday, done });
			}

		}

		return runs;

	}

	static addDays(date, days) {
		return new Date(Date.parse(date) + days * 86400000).toISOString().slice(0, 10);
	}

	placeName(bed) {

		const plot = this.plots.get(bed.plot);
		const zone = this.zones.get(plot.zone) ?? null;

		return [zone?.name, plot.name].filter(name => name).join(' › ');

	}

	/**
	 * Ce que la série occupe sur une planche, comme le dit son bloc au plan d'assolement (`PlaceGardenUi::getBlockFill()`) :
	 * une longueur quand elle est posée en mètres linéaires, sa surface sinon, rien quand elle n'a ni l'une ni l'autre. Le
	 * bloc d'une série courte est trop étroit pour qu'on y lise la sienne.
	 */
	placeSize(place) {

		const lang = document.documentElement.lang || 'fr';

		if(place.length !== null && place.length > 0) {
			return this.texts.placeLength.replace('{value}', visibleThousands(place.length.toLocaleString(lang)));
		}

		if(place.area !== null && place.area > 0) {
			return this.texts.placeArea.replace('{value}', visibleThousands(place.area.toLocaleString(lang)));
		}

		return null;

	}

	weekText(date) {
		return SeriesSheet.weekText(this.stage, this.texts, this.plan.season, date);
	}

	/**
	 * Le rendement de chaque culture au jour montré, ses récoltes jusqu'à ce jour sur l'aire de la série, par unité : une
	 * botte ou une pièce compte en kg quand le serveur en donne le poids (`weights`). Une récolte sans culture ne revient
	 * qu'à une série qui n'en a qu'une. Le rang ne s'écrit pas sans aire ni récolte, et une série associée en porte une
	 * ligne par culture, son nom en tête : les kg de deux espèces sur la même aire ne s'additionnent pas.
	 */
	renderYield(rows, series, harvests) {

		if(series.area === null || series.area <= 0) {
			return;
		}

		const lines = [];

		for(const cultivation of series.cultivations) {

			const sums = new Map();

			for(const { cultivation: id, quantity, unit } of harvests) {

				if(id !== cultivation.id && (id !== null || series.cultivations.length > 1)) {
					continue;
				}

				const weight = cultivation.weights[unit] ?? null;
				const counted = (weight === null) ? unit : 'kg';

				sums.set(counted, (sums.get(counted) ?? 0) + quantity * (weight ?? 1));

			}

			const values = Object.keys(this.texts.unit)
				.filter(unit => sums.has(unit))
				.map(unit => [unit, Math.round(sums.get(unit) / series.area * 10) / 10])
				.filter(([, value]) => value > 0)
				.map(([unit, value]) => this.texts.yieldValue.replace('{value}', visibleThousands(value.toLocaleString(document.documentElement.lang || 'fr')) +'\u00a0'+ this.texts.unit[unit]));

			if(values.length > 0) {
				lines.push({ cultivation, text: values.join(', ') });
			}

		}

		if(lines.length === 0) {
			return;
		}

		if(series.cultivations.length === 1) {
			SeriesSheet.row(rows, this.texts.yield, SeriesSheet.sum(lines[0].text));
			return;
		}

		const list = document.createElement('div');

		for(const { cultivation, text } of lines) {
			const line = document.createElement('div');
			line.append(cultivation.plant +' ', SeriesSheet.sum(text));
			list.append(line);
		}

		SeriesSheet.stack(rows, this.texts.yield, list, false);

	}

	/**
	 * Le libellé d'une étape de la série, la plantation ou la récolte, derrière le rond de son action comme une
	 * intervention, à la couleur que la structure donne à cette action (`\series\TaskLib::getForScene()`).
	 */
	step(fqn, text) {

		const action = [...this.actions.values()].find(action => action.fqn === fqn) ?? null;

		const step = document.createElement('div');
		step.className = 'series-sheet-task';
		step.append(SeriesSheet.circle(action?.color ?? null), text);

		return step;

	}

	/**
	 * L'action `fqn` d'une intervention de la série, faite si `done` le demande, ou null.
	 */
	action(tasks, fqn, done) {

		const task = tasks.find(task => (done === false || task.done) && this.actions.get(task.action)?.fqn === fqn);

		return (task === undefined) ? null : this.actions.get(task.action);

	}

	/**
	 * La semaine réalisée, la prévue barrée devant elle quand elles s'écartent, la prévue seule et grise tant que rien
	 * n'est fait, ou null quand aucune n'est saisie. Sans `action` qui la date, rien ne dit que la réalisée est faite :
	 * elle reste grise, comme une semaine prévue.
	 */
	compare(planned, real, action) {

		if(real === null) {
			return (planned === null) ? null : SeriesSheet.week(this.weekText(planned), false);
		}

		const done = SeriesSheet.week(this.weekText(real), action !== null);

		if(planned !== null && Math.abs(SeriesSheet.daysBetween(planned, real)) > SeriesSheet.GAP_DAYS) {

			const before = document.createElement('b');
			before.className = 'series-sheet-planned';
			before.textContent = this.weekText(planned);

			const both = document.createElement('span');
			both.append(before, done);

			return both;

		}

		return done;

	}

	// Une semaine en gras, à l'encre du texte quand elle est faite, grise quand elle n'est que prévue
	static week(text, done) {

		const week = document.createElement('b');
		week.classList.toggle('color-muted', done === false);
		week.textContent = text;

		return week;

	}

	// Une intervention sans semaine, « À planifier », reste grise
	static muted(text) {

		const muted = document.createElement('span');
		muted.className = 'color-muted';
		muted.textContent = text;

		return muted;

	}

	/**
	 * « s41 » pour une date de la saison, « s2, 2027 » pour une date d'une autre année.
	 */
	static weekText(stage, texts, season, date) {

		const { year, week } = stage.week(date);
		const template = (year === season) ? texts.week : texts.weekYear;

		return template.replace('{week}', week).replace('{year}', year);

	}

	/**
	 * Des récoltes écrites par unité, « 12 kg, 3 bottes », ou null sans récolte.
	 */
	static quantities(texts, harvests) {

		const sums = new Map();

		for(const { quantity, unit } of harvests) {
			sums.set(unit, (sums.get(unit) ?? 0) + quantity);
		}

		if(sums.size === 0) {
			return null;
		}

		return Object.keys(texts.unit).filter(unit => sums.has(unit)).map(unit => [unit, sums.get(unit)]).map(([unit, sum]) => visibleThousands((Math.round(sum * 10) / 10).toLocaleString(document.documentElement.lang || 'fr')) +'\u00a0'+ texts.unit[unit]).join(', ');

	}

	/**
	 * Les tuples d'une liste de la scène (`tasks`, `harvests`), nommés par `columns` et rangés par série.
	 */
	static group(rows, columns) {

		const grouped = new Map();

		for(const row of rows) {

			const named = Object.fromEntries(columns.map((column, index) => [column, row[index]]));

			if(grouped.has(named.series) === false) {
				grouped.set(named.series, []);
			}

			grouped.get(named.series).push(named);

		}

		return grouped;

	}

	// Les dates du socle sont des textes 'AAAA-MM-JJ', lus en UTC : un passage à l'heure d'été ne décale aucun jour
	static daysBetween(from, to) {
		return (Date.parse(to) - Date.parse(from)) / 86400000;
	}

	static monday(stage, week) {
		return (week === null) ? null : stage.monday(Number(week.slice(0, 4)), Number(week.slice(6)));
	}

	static rows(parent) {

		const rows = document.createElement('div');
		rows.className = 'util-rows';

		parent.append(rows);

		return rows;

	}

	// Ce que la série a donné, le total récolté et le rendement, se lit d'abord parmi les rangs
	static sum(text) {

		const sum = document.createElement('span');
		sum.className = 'series-sheet-sum';
		sum.textContent = text;

		return sum;

	}

	static label(text) {

		const label = document.createElement('div');
		label.className = 'util-label';
		label.textContent = text;

		return label;

	}

	// Le rang qui nomme les colonnes des suivants : chaque cellule est l'intitulé d'une colonne hors d'un tableau.
	static header(rows, texts) {

		const row = document.createElement('div');
		row.className = 'util-row';

		texts.forEach(text => {
			const cell = document.createElement('div');
			cell.className = 'util-table-header';
			cell.textContent = text;
			row.append(cell);
		});

		rows.append(row);

	}

	static row(rows, label, value = null) {

		const row = document.createElement('div');
		row.className = 'util-row';

		const name = document.createElement('div');
		name.append(label);
		row.append(name);

		if(value !== null) {
			const cell = document.createElement('div');
			cell.append(value);
			row.append(cell);
		}

		rows.append(row);

	}

	// Une valeur sans borne de longueur passe sous son libellé : à droite, la valeur d'un util-row tient sur une ligne (`flex: none`,
	// component.css) et recouvre le libellé dès qu'elle prend la largeur. Grise sous une donnée, une culture ou une intervention, pour
	// ne pas lire deux noms à égalité ; noire sous un intitulé, comme la valeur d'un rang voisin
	static stack(rows, label, value, muted) {

		const row = document.createElement('div');
		row.className = 'util-row';

		const cell = document.createElement('div');

		const name = document.createElement('div');
		name.append(label);

		const below = document.createElement('div');
		below.className = 'series-sheet-stack';
		below.classList.toggle('color-muted', muted);
		below.append(value);

		cell.append(name, below);
		row.append(cell);
		rows.append(row);

	}

	// Le rond d'une action devant le nom d'une intervention, réduit à la taille d'une puce par seriesSheet.css
	static circle(color) {

		const circle = document.createElement('div');
		circle.className = 'action-circle';
		circle.style.setProperty('background-color', color ?? 'var(--muted)');

		return circle;

	}

	static mark(color) {

		const mark = document.createElement('span');
		mark.className = 'util-dot';
		mark.style.setProperty('--util-dot', color ?? 'var(--muted)');

		return mark;

	}

}

// Écouté par addEventListener et non par delegateEventListener de lime.js : les scènes 3D, qui chargent ce script sous
// node pour leurs sentinelles (PlaceSentinel, DecorWeightSentinel), n'ont pas lime.js
document.addEventListener('click', e => {

	const head = e.target.closest('.series-sheet-beds > button.util-fold-head');

	if(head !== null) {
		head.parentElement.classList.toggle('util-fold-open');
	}

}, true);
