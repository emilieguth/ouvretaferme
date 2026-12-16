<?php
namespace town;

/**
 * Les brouettes du bourg avec un plan (`TownPeople.loop()`), éprouvées sous node sur les fichiers servis, sur une saison
 * comme celle de la structure 7 : des zones éparses loin à l'ouest du hangar, une semaine de récolte presque chaque
 * semaine de l'année, des planches dans plusieurs zones. Pendant la récolte, une brouette au moins est au champ, chaque
 * aller part dans une semaine de récolte et va à une planche que la série de cette semaine occupe.
 *
 * Lancement : dev/test package=town file=Barrows
 */
class BarrowsTest extends \Test {

	// La part du temps de récolte où une brouette au moins est à l'ouest du bord est du champ. Un tour du hangar à la planche
	// et retour prend presque toute la saison, et personne n'est au champ pendant la traversée de la cour au premier départ
	// et au dernier retour : le seuil laisse la place de ces deux bouts. Sans la boucle, les brouettes s'arrêtaient au bord
	// du champ et la part était nulle
	private const float FIELD_SHARE = .9;

	// Ce qu'une arrivée peut manquer de la récolte de sa planche, en secondes, soit quatre semaines, sur une récolte sans trou
	// : chaque planche a son chemin et sa durée, et il arrive qu'aucune ne tombe sur la semaine où son propre chemin le mène.
	// À la fin d'une saison, un départ pendant la récolte peut arriver bien après elle (`TownPeople.loop()`)
	private const float LATE = 20;

	/**
	 * Une brouette au moins est au champ pendant la récolte, chaque aller part ou arrive dans une semaine de récolte, et la
	 * planche où il va est l'une de celles que les séries récoltées au plus près de son arrivée occupent. Les quatre
	 * pousseurs roulent, chacun au départ décalé, et aucun aller ne commence avant le retour du précédent.
	 */
	public function testBarrowsGoToTheBedsOfTheWeek(): void {

		$barrows = $this->run('
			// Un demi-tour ne se juge pas : il n\'arrive nulle part
			const arrives = trip => trip.to > 0 && trip.to >= trip.path.length - 1e-6;

			// L\'écart entre l\'arrivée d\'un aller et une semaine, nul s\'il y arrive, et, parmi celles qui récoltent sa planche, la plus proche
			const lag = (trip, [, from, to]) => Math.max(0, from - trip.start - trip.duration, trip.start + trip.duration - to);
			const weekOf = trip => SPANS.filter(([week]) => BEDS.get(week).some(([x, z]) => Math.hypot(x - trip.bed[0], z - trip.bed[1]) < 1e-6)).reduce((near, span) => (lag(trip, span) < lag(trip, near)) ? span : near);

			// Deux saisons de récolte, en mars et en juillet : les départs décalés qui tombent entre elles attendent la seconde
			const gapped = season(seven({ spans: [[10, 14], [30, 34]] }));
			const between = TownPeople.PUSHERS.flatMap(role => gapped.people[role].trips.filter(trip => arrives(trip) && weekAt(trip.start) === null && weekAt(trip.start + trip.duration) === null)).length;

			const { people, reach, alleys } = season(seven());
			const pushers = TownPeople.PUSHERS.map(role => people[role]);
			const outward = pushers.flatMap(person => person.trips.filter(trip => trip.to > 0));

			// Le temps de récolte, du lundi au lundi suivant de chaque semaine récoltée, échantillonné tous les 5 centièmes
			const samples = [];
			for(let time = 0; time < END; time += .05) {
				if(weekAt(time) !== null) {
					samples.push(time);
				}
			}

			const inField = samples.filter(time => pushers.some(person => TownPeople.getStep(person, time).x < reach));

			emit({
				share: inField.length / samples.length,
				trips: pushers.map(person => person.trips.filter(trip => trip.to > 0).length),
				firsts: pushers.map(person => Math.round(person.trips[0].start * 100) / 100),
				// Un aller sans récolte à son départ ni à son arrivée, et le plus grand écart d\'une arrivée à la récolte de sa planche
				outside: [outward.filter(trip => arrives(trip) && weekAt(trip.start) === null && weekAt(trip.start + trip.duration) === null).length, between],
				late: Math.max(...outward.filter(arrives).map(trip => lag(trip, weekOf(trip)))),
				// Le bout de chaque aller est à la hauteur de sa planche, sur l allée, au pas de ses points près
				step: TownField.ALLEYS.step,
				heights: Math.max(...outward.map(trip => {
					const [, z] = trip.path.at(trip.path.length);
					return Math.abs(Math.abs(z - TownField.MIDDLE) - Math.abs(trip.bed[1] - TownField.MIDDLE));
				})),
				// La planche de chaque aller est, parmi celles de sa semaine, la plus proche d une allée de sa bande
				abreast: Math.max(...outward.filter(arrives).map(trip => {
					const gap = ([x, z]) => Math.min(...alleys.filter(alley => alley.band === Math.sign(z - TownField.MIDDLE)).map(alley => Math.abs(alley.x - x)));
					return gap(trip.bed) - Math.min(...BEDS.get(weekOf(trip)[0]).map(gap));
				})),
				sequential: pushers.every(person => person.trips.every((trip, index) => index === 0 || trip.start >= person.trips[index - 1].start + person.trips[index - 1].duration - 1e-9))
			});
		');

		$this->assertTrue($barrows['share'] >= self::FIELD_SHARE, 'une brouette au moins est au champ '.round(100 * $barrows['share'], 1).' % du temps de récolte, moins que '.(100 * self::FIELD_SHARE).' % : les pousseurs ne vont plus jusqu\'aux planches (TownPeople.loop(), accounting/town/static/js/townPeople.js)');
		$this->assertEquals([0, 0], $barrows['outside'], 'aucun aller n\'arrive sans récolte s\'il est parti hors récolte, sur une saison d\'un bout à l\'autre de l\'année comme sur deux saisons séparées');
		$this->assertTrue($barrows['late'] < self::LATE, 'chaque aller arrive à moins de '.self::LATE.' s de la récolte de sa planche, et non '.round($barrows['late'], 1));
		$this->assertTrue($barrows['heights'] < $barrows['step'], 'chaque aller finit sur l\'allée à la hauteur de sa planche, à '.round($barrows['heights'], 2).' m près, plus que le pas de ses points (TownField.ALLEYS.step)');
		$this->assertTrue($barrows['abreast'] < 1e-6, 'chaque aller va à la planche de sa semaine la plus proche d\'une allée, pas à une autre qui en est à '.round($barrows['abreast'], 2).' m de plus');
		$this->assertTrue(min($barrows['trips']) > 0, 'les quatre pousseurs vont au champ');
		$this->assertEquals(4, count(array_unique($barrows['firsts'])), 'leurs premiers départs sont décalés');
		$this->assertTrue($barrows['sequential'], 'aucun ne repart avant d\'être rentré');

	}

	/**
	 * Sans plan, sous `prefers-reduced-motion`, ou sur un plan dont aucune série n'a de semaine de récolte, aucun pousseur
	 * n'est là.
	 */
	public function testNoBarrowWithoutHarvest(): void {

		$absent = $this->run('
			const has = people => TownPeople.PUSHERS.some(role => Object.hasOwn(people, role));
			const bare = seven();
			bare.series.forEach(series => series.cultivations.forEach(cultivation => cultivation.harvestWeeks = []));
			emit([has(season(seven()).people), has(season(null).people), has(season(seven(), false).people), has(season(bare).people)]);
		');

		$this->assertEquals([TRUE, FALSE, FALSE, FALSE], $absent, 'des pousseurs avec un plan récolté, aucun sans plan, sans mouvement ni récolte');

	}

	/**
	 * Joue `$scenario` sous node sur les fichiers du bourg, et rend ce qu'il émet par `emit()`. Le scénario dispose de
	 * `seven()`, un plan de 2025 aux zones éparses comme celui de la 7, de `season(plan, isMoving)`, qui planifie les gens de
	 * l'exercice 2025 comme `TownScene.draw()` et rend `{ people, reach, alleys }`, `reach` étant le bord est du champ
	 * (`TownField.EAST`) et `alleys` ses allées (`TownField.getAlleys()`), de `END`, la fin de l'exercice en secondes, de `BEDS`, les milieux des planches que chaque
	 * semaine récolte, et de `weekAt(time)`, la semaine de récolte de l'instant `time`, ou null, l'une et l'autre lues du
	 * plan sans passer par `TownHarvest`.
	 */
	private function run(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(value));

			(async () => {
				const { readFileSync } = await import("node:fs");
				const vm = await import("node:vm");
				const { sceneCreateStage } = await import("file://" + directory + "/base/scene/static/js/stage.js");

				const read = file => readFileSync(directory + "/" + file).toString("utf8");
				const files = ["base/scene/static/js/plan.js", "base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "production/map/static/js/sceneLayer.js", "production/map/static/js/sceneDecor.js", "production/map/static/js/sceneDecorDefault.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townAnimals.js", "accounting/town/static/js/townDecor.js"];
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {} }, console, clearTimeout, structuredClone, matchMedia: () => ({ matches: false }) });
				const { TownScene, TownPurchases, TownSales, TownStall, TownVehicles, TownPeople, TownField, TownHarvest, ScenePlanGeometry } = vm.runInContext(files.map(read).join("\n") + "\n;({ TownScene, TownPurchases, TownSales, TownStall, TownVehicles, TownPeople, TownField, TownHarvest, ScenePlanGeometry })", context);

				const stage = sceneCreateStage();
				const months = Array.from({ length: 12 }, (_, month) => "2025-" + String(month + 1).padStart(2, "0"));
				const END = months.length * TownScene.MONTH;
				const year = { monthLength: TownScene.MONTH, months: months.length, coin: 100 };
				const zeros = Array(months.length).fill(0);
				const sold = Array(months.length).fill(16000);
				const sales = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: sold, top: [{ name: "Tomate", fqn: "tomate", months: sold }], others: { count: 0, months: zeros }, none: zeros }])), year);
				const purchases = new TownPurchases([], year);
				const anchors = slug => JSON.parse(read("accounting/town/static/model/models.json")).models[slug]?.anchors ?? null;

				// Douze zones aux tailles de celles de la 7, éparses sur 900 m et tournées chacune à sa façon, une planche dans
				// chacune, et quatre séries qui se relaient de janvier à novembre, chacune sur les planches de trois zones : 47
				// semaines récoltées, comme les 47 dépôts de la 7 en 2025
				const seven = ({ spans = [[1, 12], [13, 24], [25, 36], [37, 47]] } = {}) => {
					const [lng0, lat0] = [3.1, 45.6];
					const kx = 111320 * Math.cos(lat0 * Math.PI / 180);
					const ky = 110540;
					const at = ({ x, n }) => [lng0 + x / kx, lat0 + n / ky];
					const sizes = [[2, 98, 38], [5, 90, 51], [6, 55, 46], [7, 27, 23], [34, 36, 29], [38, 92, 91], [96, 151, 53], [309, 34, 21], [932, 127, 91], [1642, 184, 117], [1643, 140, 114], [1664, 231, 223]];
					const zones = sizes.map(([id, length, width], index) => {
						const turn = .37 * index;
						const center = { x: -450 + (index % 4) * 300, n: -300 + Math.floor(index / 4) * 300 };
						const corner = (u, w) => ({ x: center.x + u * Math.cos(turn) - w * Math.sin(turn), n: center.n + u * Math.sin(turn) + w * Math.cos(turn) });
						const points = [[-1, -1], [1, -1], [1, 1], [-1, 1], [-1, -1]].map(([u, w]) => corner(u * length / 2, w * width / 2));
						return { id, corner, coordinates: points.map(at), area: length * width };
					});
					const weeks = (from, to) => Array.from({ length: to - from + 1 }, (_, index) => "2025-W" + String(from + index).padStart(2, "0"));
					return {
						version: 2, structure: 1, name: null, season: 2025, center: [lng0, lat0],
						zones: zones.map(({ id, area, coordinates }) => ({ id, name: String(id), area, coordinates })),
						plots: zones.map(({ id, area }) => ({ id, name: null, zone: id, zoneFill: true, mode: "open-field", decorGreenhouse: "straight", length: null, width: null, area, coordinates: null })),
						beds: zones.map(({ id }) => ({ id, name: String(id), plot: id, zoneFill: false, plotFill: false, length: 10, width: 80, alleyWidth: 40 })),
						bedsDrawn: zones.map(({ id, corner }) => ({ bed: id, plot: id, season: 2025, corner: at(corner(5, 3)), angle: .3 })),
						layers: [], decor: [], buildings: [],
						terrain: { grass: "tender", soil: "loam" },
						places: zones.map(({ id }, index) => ({ id, bed: id, series: index % spans.length + 1, length: 10 })),
						series: spans.map(([from, to], index) => ({ id: index + 1, name: "Série " + (index + 1), season: 2025, cycle: "annual", status: "open", start: "2025-01-01", stop: "2025-12-31", cultivations: [{ id: index + 1, fqn: "laitue", plant: "Laitue", color: "#9cc45a", varieties: [], startAction: "planting", harvested: 0, unit: "kg", harvestWeeks: weeks(from, to), harvestWeeksExpected: [], harvestDone: false }] })),
						actions: [],
						columns: { tasks: ["id", "series", "cultivation", "action", "plannedWeek", "doneWeek", "doneDate", "done", "harvest", "harvestUnit"], harvests: ["date", "series", "cultivation", "quantity", "unit"], crew: ["date", "members"] },
						tasks: [], harvests: [], crew: []
					};
				};

				// Un instant du calendrier de 2025 en secondes de l exercice, compté en jours depuis le 1er du mois
				const toScene = date => {
					const [y, m, d] = date.split("-").map(Number);
					const index = Math.min(Math.max((y - 2025) * 12 + m - 1, -1), months.length);
					return (index < 0) ? 0 : (index >= months.length) ? END : (index + (d - 1) / new Date(Date.UTC(y, m, 0)).getUTCDate()) * TownScene.MONTH;
				};

				let BEDS = new Map();
				let SPANS = [];
				const weekAt = time => SPANS.find(([, from, to]) => time >= from && time < to)?.[0] ?? null;

				// Les gens de l exercice comme `TownScene.draw()` les planifie, et, lus du plan, les semaines récoltées et les
				// milieux de leurs planches
				const season = (plan, isMoving = true) => {

					if(plan === null) {
						const harvest = new TownHarvest([], sales, TownScene.MONTH);
						const vehicles = TownVehicles.plan(purchases, sales, months.length, TownScene.MONTH, isMoving, [], false, harvest, false, months);
						harvest.plan(vehicles.van, anchors);
						return { people: TownPeople.plan(vehicles, anchors, months.length, TownScene.MONTH, isMoving, undefined, harvest, false), reach: null, alleys: [] };
					}

					const { plans } = TownStall.getField([plan], sales);
					const outline = TownField.getOutline(plans);
					const harvest = new TownHarvest(TownHarvest.getDeposits(plans, months, stage, TownScene.MONTH), sales, TownScene.MONTH, TownField.getHarvestedBeds(plans, outline, months, stage, TownScene.MONTH));

					const [banded] = plans;
					const geometry = new ScenePlanGeometry(banded);
					const centers = new Map(geometry.beds.map(bed => {
						const [first, , third] = geometry.corners(bed);
						return [bed.id, [outline.position.x + (first.x + third.x) / 2 * TownField.SCALE, outline.position.z - (first.n + third.n) / 2 * TownField.SCALE]];
					}));
					const harvested = banded.series.flatMap(series => series.cultivations.flatMap(({ harvestWeeks }) => harvestWeeks).map(week => [week, banded.places.filter(place => place.series === series.id).map(place => centers.get(place.bed))]));
					BEDS = new Map(harvested);
					SPANS = harvested.map(([week]) => {
						const monday = stage.monday(Number(week.slice(0, 4)), Number(week.slice(6)));
						const next = new Date(Date.parse(monday + "T00:00:00Z") + 7 * 86400000).toISOString().slice(0, 10);
						return [week, toScene(monday), toScene(next)];
					});

					const vehicles = TownVehicles.plan(purchases, sales, months.length, TownScene.MONTH, isMoving, [], true, harvest, false, months);
					harvest.plan(vehicles.van, anchors);

					return { people: TownPeople.plan(vehicles, anchors, months.length, TownScene.MONTH, isMoving, undefined, harvest, false), reach: TownField.EAST, alleys: outline.alleys };

				};

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve les brouettes du bourg');

	}

}
