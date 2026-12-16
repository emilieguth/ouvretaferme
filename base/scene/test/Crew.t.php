<?php
namespace scene;

/**
 * L'équipe du plan 3D (`static/js/crew.js`, `SceneCrew`), éprouvée sous node sur les fichiers servis, avec three, les modèles
 * cuits de la paire commune et le socle monté comme `SceneLoader.create()` le monte dans la page : ses avatars, le moment où
 * leurs modèles se construisent, et le poste devant un abri, qui n'est qu'un repli.
 *
 * Les plans sont écrits ici, au format de `\map\SceneLib::getByStructure()` : aucune base n'est lue.
 *
 * Lancement : dev/test package=scene file=Crew
 */
class CrewTest extends \Test {

	/**
	 * L'équipe du plan avec ses avatars (`SceneCrew.prepare()`, lot 4b de A9) : un présent qui a un avatar paraît sous son
	 * corps à lui, le garde d'un jour à l'autre et ne porte que la caisse ou la brouette ; un modèle téléversé que la fabrique
	 * ne sait pas monter laisse la composition ; sans aucun avatar dans `plan.team`, `prepare()` rend null sans rien charger,
	 * et l'équipe reste celle de `CAST`.
	 */
	public function testCrewMountsTheAvatars(): void {

		$result = $this->run($this->getAvatars().'
			const built6 = plan({ beds: 6, planted: 2 });
			built6.columns.crew = ["date", "members", "team"];
			built6.team = [{ fiche, upload: null }, null, { fiche, upload: { url: "/modele", index: {} } }];
			built6.crew = [["2026-06-15", 3, [0, 1, 2]], ["2026-06-16", 2, [0, 1]], ["2026-06-17", 1, [2]]];

			const avatars = await prepareAvatars(built6);

			const crew = new SceneCrew(socle, built6, new ScenePlanGeometry(built6), new THREE.Group(), null, [], [], random, avatars);
			drain();
			const week = Array.from({ length: 7 }, (_, k) => "2026-06-" + String(15 + k).padStart(2, "0"));
			const shown = () => crew.farmers.filter(farmer => farmer.on).map(farmer => crew.cast.includes(farmer) ? "cast " + farmer.role : "avatar " + farmer.role);

			crew.staff("2026-06-15", week, false, 1);
			const first = shown();
			const actor = crew.actors.get(0);

			crew.staff("2026-06-16", week, false, 1);
			const second = shown();
			const kept = crew.actors.get(0) === actor && actor.on;

			crew.staff("2026-06-17", week, false, 1);
			const third = shown();
			const fallback = crew.actors.get(2).body.root.children.length > 0 && crew.actors.get(0).on === false;

			crew.staff("2026-06-15", week, true, 1);
			const playing = shown();

			const prepared = (await SceneCrew.prepare({}, { team: [null, null] })) === null;

			// Un binaire lu avant le délai, puis un qui n\'arrive jamais : le premier annule son délai, le second tombe dessus
			const timers = new Map();
			context.setTimeout = (callback, ms) => {
				timers.set(timers.size + 1, callback);
				return timers.size;
			};
			context.clearTimeout = id => timers.delete(id);

			const readInitial = SceneLoader.read;
			SceneLoader.read = () => Promise.resolve(new ArrayBuffer(4));
			const fast = await SceneLoader.readUpload({ url: "/modele", index: {} });
			const pending = timers.size;

			SceneLoader.read = () => new Promise(() => {});
			const slow = SceneLoader.readUpload({ url: "/modele", index: {} });
			[...timers.values()].forEach(callback => callback());
			const late = await slow;
			SceneLoader.read = readInitial;

			emit({ first, second, third, kept, fallback, playing, actors: crew.actors.size, farmers: crew.farmers.length, prepared, fast: fast !== null && fast.buffer.byteLength === 4, pending, late: late === null });
		');

		$this->assertEquals(['cast hoe', 'avatar crate', 'avatar crate'], $result['first'] ?? NULL, 'le 15 : les deux avatars à leur geste, et un corps anonyme pour le présent sans avatar');
		$this->assertEquals(['cast hoe', 'avatar crate'], $result['second'] ?? NULL, 'le 16 : l\'avatar du rang 0 et le présent sans avatar');
		$this->assertTrue($result['kept'] ?? FALSE, 'le rang 0 garde son corps d\'un jour à l\'autre');
		$this->assertEquals(['avatar crate'], $result['third'] ?? NULL, 'le 17 : le rang 2 seul');
		$this->assertTrue($result['fallback'] ?? FALSE, 'un binaire illisible laisse la composition, montée');
		$this->assertEquals(3, count($result['playing'] ?? []), 'pendant la lecture, l\'équipe du jour le plus chargé de la semaine');
		$this->assertEquals(2, $result['actors'] ?? NULL, 'un corps par avatar paru, gardé');
		$this->assertEquals(11, $result['farmers'] ?? NULL, 'les neuf corps anonymes et les deux avatars');
		$this->assertTrue($result['prepared'] ?? FALSE, 'sans avatar dans l\'équipe, prepare() rend null');
		$this->assertTrue($result['fast'] ?? FALSE, 'un binaire lu à temps arrive avec son modèle');
		$this->assertEquals(0, $result['pending'] ?? NULL, 'et son délai est annulé, sans rejet après la course');
		$this->assertTrue($result['late'] ?? FALSE, 'un binaire qui n\'arrive pas laisse la composition au bout du délai');

	}

	/**
	 * Construire le modèle d'un avatar prend plusieurs images (A3 de 3d-avatars, de 32 à 111 ms par modèle sur la structure 7) :
	 * l'équipe montée (`new SceneCrew()`) les fait construire un à un quand la page a le temps, et la lecture, qui fait paraître
	 * chaque avatar au premier jour où il est présent, n'en construit plus aucun, ni composé ni téléversé. Un avatar qui paraît
	 * avant que son modèle soit construit le construit en paraissant, une seule fois. `prepare()` seul ne fait rien construire, une
	 * scène fermée cesse de construire, et un modèle qui ne se construit pas laisse construire les suivants. L'attente d'un temps
	 * libre porte une échéance, sans laquelle la boucle de rendu laisserait la lecture construire les modèles.
	 */
	public function testCrewBuildsNoAvatarWhilePlaying(): void {

		$result = $this->run($this->getAvatars().'
			const built6 = plan({ beds: 6, planted: 2 });
			built6.columns.crew = ["date", "members", "team"];
			built6.team = [{ fiche, upload: null }, null, { fiche, upload: { url: "/modele", index: {} } }];
			built6.crew = [["2026-06-15", 1, [0]], ["2026-06-22", 3, [2, 1, 0]]];

			const avatars = await prepareAvatars(built6);

			let builds = 0;
			const { build } = loaded.avatar;
			const { uploaded } = loaded;
			loaded.avatar.build = value => {
				builds++;
				if(value.broken) {
					throw new Error("fiche illisible");
				}
				return build(value);
			};
			loaded.uploaded = (...values) => {
				builds++;
				return uploaded(...values);
			};

			const crew = new SceneCrew(socle, built6, new ScenePlanGeometry(built6), new THREE.Group(), null, [], [], random, avatars);
			drain();
			// Le compte part de la lecture : ce que la page a construit en ayant le temps n\'en fait pas partie
			builds = 0;
			const week = monday => Array.from({ length: 7 }, (_, k) => "2026-06-" + String(monday + k).padStart(2, "0"));

			crew.staff("2026-06-15", week(15), true, 1);
			const first = crew.actors.size;

			crew.staff("2026-06-22", week(22), true, 1);
			const played = builds;

			// Une page qui n\'a pas encore eu le temps : les deux avatars se construisent en paraissant, puis plus rien
			const early = await prepareAvatars(built6);
			const pending = idles.length;
			const crewEarly = new SceneCrew(socle, built6, new ScenePlanGeometry(built6), new THREE.Group(), null, [], [], random, early);
			const scheduled = idles.length;
			crewEarly.staff("2026-06-22", week(22), true, 1);
			const mounted = builds - played;
			drain();

			const drained = builds;

			// Une scène fermée avant que la page ait eu le temps ne construit plus rien
			const closing = await prepareAvatars(built6);
			new SceneCrew(socle, built6, new ScenePlanGeometry(built6), new THREE.Group(), null, [], [], random, closing).dispose();
			drain();
			const closed = builds - drained;

			// Un modèle qui ne se construit pas laisse construire les suivants
			const broken = { ...built6, team: [{ fiche: { ...fiche, broken: true }, upload: null }, null, { fiche, upload: null }] };
			const failing = await prepareAvatars(broken);
			new SceneCrew(socle, broken, new ScenePlanGeometry(broken), new THREE.Group(), null, [], [], random, failing);
			let thrown = 0;
			while(idles.length > 0) {
				try {
					idles.shift()();
				} catch(error) {
					thrown++;
				}
			}

			emit({ builds: played, first, actors: crew.actors.size, pending, scheduled, actorsEarly: crewEarly.actors.size, mounted, after: drained - played - mounted, closed, thrown, next: failing.team[2].model !== null, deadlines: [...new Set(deadlines.map(deadline => deadline === SceneCrew.BUILDING && deadline > 0))] });
		');

		$this->assertEquals(1, $result['first'] ?? NULL, 'la première semaine, l\'avatar du rang 0 paraît pendant la lecture');
		$this->assertEquals(2, $result['actors'] ?? NULL, 'la seconde, celui du rang 2, au modèle téléversé illisible, paraît à son tour');
		$this->assertEquals(0, $result['builds'] ?? NULL, 'aucun modèle ne se construit pendant la lecture, tous l\'ont été avant');
		$this->assertEquals(0, $result['pending'] ?? NULL, 'prepare() ne fait rien construire : une scène fermée pendant son chargement ne monte pas d\'équipe');
		$this->assertEquals(1, $result['scheduled'] ?? NULL, 'l\'équipe montée attend que la page ait le temps pour construire ses modèles');
		$this->assertEquals(2, $result['actorsEarly'] ?? NULL, 'les avatars d\'une page qui n\'a pas eu le temps paraissent quand même');
		$this->assertEquals(4, $result['mounted'] ?? NULL, 'en construisant leur modèle à ce moment : une composition, et un téléversé illisible qui retombe sur la sienne');
		$this->assertEquals(0, $result['after'] ?? NULL, 'un modèle construit en paraissant ne se reconstruit pas quand la page a le temps');
		$this->assertEquals(0, $result['closed'] ?? NULL, 'une scène fermée ne construit plus ses modèles');
		$this->assertEquals(1, $result['thrown'] ?? NULL, 'un modèle qui ne se construit pas lève');
		$this->assertTrue($result['next'] ?? FALSE, 'et le suivant se construit quand même');
		$this->assertEquals([TRUE], $result['deadlines'] ?? NULL, 'chaque modèle attend un temps libre avec une échéance : la boucle de rendu n\'en laisse presque jamais');

	}

	/**
	 * Le poste devant un abri, dans l'herbe et face à la bâche, n'est qu'un repli (lot 4c de A9) : un paysan ne s'y place, et ne s'y
	 * rend, que si aucun passe-pied libre ne convient à son geste. Chaque placement (`seat()`) et chaque destination (`nextStop()`)
	 * se juge au moment où il se décide, contre les passe-pieds alors libres, sur un plan qui a des planches en plein champ et un abri,
	 * pendant 60 jours d'une équipe de un à neuf, puis 900 images de `update()`. Sur un plan qui n'a que l'abri, ses postes restent pris.
	 */
	public function testShelterPostIsOnlyAFallback(): void {

		$result = $this->run('
			// Une serre de 30 m sur 8 dans la zone 1, ses trois planches dans le long, et six planches de plein champ dans la zone 2
			const build = field => {
				const built = plan({ beds: field ? 9 : 3 });
				const [lng0, lat0] = built.center;
				const kx = 111320 * Math.cos(lat0 * Math.PI / 180);
				const ky = 110540;
				const at = (x, n) => [lng0 + x / kx, lat0 + n / ky];
				const box = (x, n, length, width) => [at(x, n), at(x + length, n), at(x + length, n + width), at(x, n + width), at(x, n)];
				built.zones = [{ id: 1, name: "Serre", area: 240, coordinates: box(-15, -4, 30, 8) }, { id: 2, name: "Champ", area: 1600, coordinates: box(-20, 30, 40, 40) }];
				built.plots = [
					{ id: 1, name: "Serre", zone: 1, zoneFill: true, mode: "greenhouse", decorGreenhouse: "straight", length: null, width: null, area: 240, coordinates: null },
					{ id: 2, name: null, zone: 2, zoneFill: true, mode: "open-field", decorGreenhouse: "straight", length: null, width: null, area: 1600, coordinates: null }
				];
				built.beds = built.beds.map((bed, index) => (index < 3) ? { ...bed, length: 26, width: 120, alleyWidth: 80 } : { ...bed, plot: 2 });
				built.bedsDrawn = built.bedsDrawn.map((drawn, index) => (index < 3) ? { ...drawn, plot: 1, corner: at(-13, -3.4 + index * 2.4), angle: 0 } : { ...drawn, plot: 2, corner: at(-10 + (index - 3) * 1.6, 40), angle: Math.PI / 2 });
				built.places = [];
				built.crew = Array.from({ length: 60 }, (_, day) => [new Date(Date.UTC(2026, 3, 1 + day)).toISOString().slice(0, 10), 1 + day % 9]);
				return built;
			};

			const watch = built => {

				const crew = new SceneCrew(socle, built, new ScenePlanGeometry(built), new THREE.Group(), null, [], [], random);
				const post = alley => alley.face !== undefined;
				const free = farmer => {
					const taken = crew.taken(farmer);
					return crew.alleys.filter(alley => post(alley) === false && taken.has(alley) === false && crew.fits(farmer, alley));
				};

				const seen = { seats: 0, stops: 0, posts: 0, wrong: [] };

				const seat = crew.seat;
				crew.seat = function(farmer, r) {
					const open = free(farmer).length;
					seat.call(this, farmer, r);
					seen.seats++;
					if(farmer.on && post(farmer.alley)) {
						seen.posts++;
						if(open > 0) {
							seen.wrong.push("seat " + farmer.role + " au poste, " + open + " passe-pieds libres");
						}
					}
				};

				const nextStop = crew.nextStop;
				crew.nextStop = function(farmer, taken) {
					const open = crew.alleys.filter(alley => post(alley) === false && alley.component === farmer.alley.component && taken.has(alley) === false && crew.fits(farmer, alley)).length;
					const stop = nextStop.call(this, farmer, taken);
					seen.stops++;
					if(stop.alley !== null && post(stop.alley)) {
						seen.posts++;
						if(open > 0) {
							seen.wrong.push("nextStop " + farmer.role + " vers le poste, " + open + " passe-pieds libres");
						}
					}
					return stop;
				};

				const dates = built.crew.map(([date]) => date);

				dates.forEach((date, day) => {
					crew.staff(date, dates.slice(day - day % 7, day - day % 7 + 7), false, 1);
				});

				// Moins de paysans que de passe-pieds : nextStop() ne peut fauter que s\'il reste un passe-pied libre où aller
				crew.staff(dates[2], dates.slice(0, 7), false, 1);

				for(let frame = 0; frame <= 900; frame++) {
					crew.update(frame * 1000 / 10);
				}

				return { ...seen, shelter: crew.alleys.filter(post).length, alleys: crew.alleys.filter(alley => post(alley) === false).length, wrong: seen.wrong.slice(0, 5), count: seen.wrong.length };

			};

			emit({ mixed: watch(build(true)), shelter: watch(build(false)) });
		');

		$mixed = $result['mixed'] ?? [];
		$shelter = $result['shelter'] ?? [];

		if($this->assertDecorPresent(($mixed['shelter'] ?? 0) > 0 and ($mixed['alleys'] ?? 0) > 0, 'un plan avec un poste d\'abri et des passe-pieds de plein champ ('.json_encode($mixed).')') === FALSE) {
			return;
		}

		$this->assertTrue(($mixed['seats'] ?? 0) > 0 and ($mixed['stops'] ?? 0) > 0, 'l\'équipe se place et repart ('.json_encode($mixed).')');
		$this->assertEquals(0, $mixed['count'] ?? NULL, 'personne au poste d\'abri quand un passe-pied libre convient à son geste ('.json_encode($mixed['wrong'] ?? []).')');
		$this->assertTrue(($shelter['posts'] ?? 0) > 0, 'sans passe-pied de plein champ, les postes de l\'abri restent pris ('.json_encode($shelter).')');

	}

	/**
	 * Le début d'un scénario d'avatars : la fiche par défaut d'un avatar composé, `fiche`, le corps commun que
	 * `SceneLoader.loadAvatar()` rendrait, `loaded`, dont la fabrique ne sait monter aucun modèle téléversé, et
	 * `prepareAvatars(plan)`, qui passe par `SceneCrew.prepare()` avec ce corps et un binaire de quatre octets par modèle
	 * téléversé. Les rappels de `requestIdleCallback` que pose une équipe montée attendent dans `idles`, leurs échéances dans
	 * `deadlines`, et `drain()` les joue tous, comme une page qui a eu le temps de construire les modèles.
	 */
	private function getAvatars(): string {

		$fiche = \user\UserAvatarLib::getFiche(new \user\UserAvatar([
			'source' => \user\UserAvatar::EDITOR,
			'composition' => \user\UserAvatarLib::getDefault()
		]));

		return '
			const fiche = '.json_encode($fiche).';
			const addons = { mergeGeometries: utils.mergeGeometries, mergeVertices: utils.mergeVertices, toCreasedNormals: utils.toCreasedNormals };

			// Comme `SceneLoader.loadAvatar()`, qui importe ses modules par une adresse versionnée que node ne lit pas
			const built = (THREE, model) => ({ ...model, parts: model.parts.map(part => ({ ...part, color: part.color.replace("#", "") })) });
			const loaded = {
				avatar: modules.avatar.sceneCreateAvatar(THREE),
				figure: modules.figure.sceneCreateFigure(THREE, addons, modules.geometry.sceneCreateGeometry(THREE, addons), built),
				uploaded: () => {
					throw new Error("binaire illisible");
				}
			};

			const idles = [];
			const deadlines = [];
			context.requestIdleCallback = (callback, options) => {
				deadlines.push(options?.timeout ?? null);
				idles.push(callback);
			};

			const prepareAvatars = async planned => {
				const { loadAvatar, readUpload } = SceneLoader;
				SceneLoader.loadAvatar = () => Promise.resolve(loaded);
				SceneLoader.readUpload = upload => Promise.resolve({ ...upload, buffer: new ArrayBuffer(4) });
				const avatars = await SceneCrew.prepare({}, planned);
				SceneLoader.loadAvatar = loadAvatar;
				SceneLoader.readUpload = readUpload;
				return avatars;
			};

			const drain = () => {
				while(idles.length > 0) {
					idles.shift()();
				}
			};
		';

	}

	/**
	 * Joue un scénario sous node avec les fichiers de l'équipe chargés comme le navigateur les charge, three, la paire commune et
	 * le socle des personnages, et rend ce qu'il émet. Le scénario dispose de `plan(options)`, qui écrit un plan, et de
	 * `random(seed)`, le hasard rejouable que la scène passe à l'équipe.
	 */
	private function run(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(value));

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {
				const { readFileSync } = await import("node:fs");
				const vm = await import("node:vm");
				const lib = directory + "/base/scene/static/lib/";
				const js = directory + "/base/scene/static/js/";
				const THREE = await import("file://" + lib + "three-0.170.0.module.min.js");
				const utils = await import("file://" + lib + "three-0.170.0.BufferGeometryUtils.js");
				const { sceneBuildModel } = await import("file://" + js + "model.js");

				const modules = {};
				for(const name of ["geometry", "figure", "avatar"]) {
					modules[name] = await import("file://" + js + name + ".js");
				}

				const read = file => readFileSync(directory + "/" + file);
				const json = file => JSON.parse(read(file).toString("utf8"));
				const bin = read("base/scene/static/model/models.bin");
				const baked = { index: json("base/scene/static/model/models.json"), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };

				const files = ["base/scene/static/js/loader.js", "base/scene/static/js/plan.js", "base/scene/static/js/crew.js"];
				const source = files.map(file => read(file).toString("utf8")).join("\n");
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {} }, console, clearTimeout, structuredClone });
				const { SceneLoader, SceneCrew, ScenePlanGeometry } = vm.runInContext(source + "\n;({ SceneLoader, SceneCrew, ScenePlanGeometry })", context);

				const socle = SceneLoader.create({ three: { THREE, addons: { mergeGeometries: utils.mergeGeometries, mergeVertices: utils.mergeVertices, toCreasedNormals: utils.toCreasedNormals }, sceneBuildModel }, modules, baked, catalog: null }, ["figure.assemble", "figure.prop", "figure.pose", "figure.hold"]);

				const random = seed => {
					let state = (seed % 2147483646) + 1;
					return () => (state = state * 16807 % 2147483647) / 2147483647;
				};

				// Une parcelle de 100 m sur 100 au centre du plan, ses planches côte à côte, une équipe de neuf le 15 de chaque mois
				const plan = ({ beds = 2, planted = 1, season = 2026 } = {}) => {
					const [lng0, lat0] = [3.1, 45.6];
					const kx = 111320 * Math.cos(lat0 * Math.PI / 180);
					const ky = 110540;
					const at = (x, n) => [lng0 + x / kx, lat0 + n / ky];
					const rows = Array.from({ length: beds }, (_, index) => index);
					return {
						version: 2, structure: 1, name: null, season, center: [lng0, lat0],
						zones: [{ id: 1, name: "Parcelle", area: 10000, coordinates: [at(-50, -50), at(50, -50), at(50, 50), at(-50, 50), at(-50, -50)] }],
						plots: [{ id: 1, name: null, zone: 1, zoneFill: true, mode: "open-field", decorGreenhouse: "straight", length: null, width: null, area: 10000, coordinates: null }],
						beds: rows.map(index => ({ id: index + 1, name: String(index + 1), plot: 1, zoneFill: false, plotFill: false, length: 10, width: 80, alleyWidth: 40 })),
						bedsDrawn: rows.map(index => ({ bed: index + 1, plot: 1, season, corner: at(-40 + (index % 60) * 1.2, -30 + Math.floor(index / 60) * 12), angle: Math.PI / 2 })),
						layers: [],
						decor: [],
						buildings: [],
						decorAdopted: false,
						decorReach: { center: [lng0, lat0], distance: 5000 },
						terrain: { grass: "tender", soil: "loam" },
						places: Array.from({ length: Math.min(planted, beds) }, (_, index) => ({ id: index + 1, bed: index + 1, series: 1, length: 10 })),
						series: [{ id: 1, name: "Laitue", season, cycle: "annual", status: "open", start: season + "-04-01", stop: season + "-07-31", cultivations: [{ id: 1, fqn: "laitue", plant: "Laitue", color: "#9cc45a", varieties: [], startAction: "planting", harvested: 0, unit: "kg", harvestWeeks: [], harvestWeeksExpected: [season + "-W26"], harvestDone: false }] }],
						actions: [],
						columns: { tasks: ["id", "series", "cultivation", "action", "plannedWeek", "doneWeek", "doneDate", "done", "harvest", "harvestUnit"], harvests: ["date", "series", "cultivation", "quantity", "unit"], crew: ["date", "members"] },
						tasks: [], harvests: [], crew: Array.from({ length: 12 }, (_, month) => [season + "-" + String(month + 1).padStart(2, "0") + "-15", 9])
					};
				};

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return NodeTest::run($this, $script, 'ce test éprouve la scène');

	}

}
?>
