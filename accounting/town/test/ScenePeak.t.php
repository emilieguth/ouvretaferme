<?php
namespace town;

/**
 * Le pic de triangles de la scène entière du bourg, éprouvé sous node sur les fichiers servis : le bourg dessiné par
 * `TownScene.draw()`, ses véhicules, sa mare, ses gens, son étalage et les caisses de la récolte montés sur la paire
 * commune, et le champ de la ferme posé à l'ouest du quai, puis chaque mois de l'exercice joué image par image par
 * `TownScene.frame()`, lecture arrêtée, la montgolfière en vol, chaque nuage qui frappe et une pomme qui tombe à chaque
 * image. Les arbres, leurs oiseaux et la pomme (`TownTrees`) se montent sur le socle des cultures, comme
 * `TownScene.grow()` les monte.
 *
 * Le champ tient sa part sous `TownField.BUDGET` en écartant ses pieds, mais un plan qu'aucun écart ne ramène sous ce
 * plafond le dépasse sans rien signaler (`TownField.fit()`). Ce dépassement est admis tant que la scène entière reste
 * sous 1,2 million de triangles sur le plus grand plan connu : c'est ce que ce test tient.
 *
 * Le plan est écrit ici à l'échelle du plus grand plan connu, sans lire de base, au format de `\map\SceneLib::getByStructure()` :
 * 433 planches de 100 × 1,5 m, deux séries par planche, 190 séries sur quarante espèces, douze personnes à l'équipe, dont neuf
 * à la table des salaires (`TownSetting::TEAM_MAX`). Sans
 * réglage de l'écart, il monte le champ au-dessus du plafond de la scène, ce que le test vérifie. Le bourg est le plus
 * garni que la charge puisse décrire : chaque lieu, chaque famille du quai, dix espèces et dix produits à l'étalage, une
 * immobilisation par mois.
 *
 * Lancement : dev/test package=town file=ScenePeak
 */
class ScenePeakTest extends \Test {

	/**
	 * Le plafond de la scène entière, arrêté le 14/10
	 */
	const CEILING = 1200000;

	/**
	 * Le pic de ce test avant la règle de la pièce du 2026-11-03 : le test ne devient jamais moins exigeant qu'il ne l'était.
	 * Ce nombre n'est pas un réglage, celui de la charge est dans ses 8 000 € de mai.
	 */
	const FLOOR = 1061286;

	public function testWholeSceneStaysUnderTheCeiling(): void {

		$result = $this->run();

		$this->assertEquals(433, $result['bedsDrawn'] ?? NULL, 'une entrée de bedsDrawn par planche');
		$this->assertTrue(($result['free'] ?? 0) > self::CEILING, 'sans réglage de l\'écart, le plan éprouvé dépasse le plafond de la scène');
		$this->assertTrue(($result['spacing'] ?? 0) > 1, 'le champ écarte ses pieds');
		$this->assertEquals(12, count($result['months'] ?? []), 'chaque mois de l\'exercice est joué');
		$this->assertTrue(min($result['months'] ?? [0]) > 0, 'chaque mois dessine la scène');
		$this->assertEquals(876 + 1596 + 1667 + 3 * 220, $result['sky'] ?? 0, 'chaque image compte la montgolfière en vol, ses deux passagers dans sa nacelle, et trois foudres au premier coup, l\'éclair et le squelette ensemble');
		$this->assertTrue($result['barrow'] ?? FALSE, 'la brouette du décor est montée sur la paire commune');
		$this->assertEquals([18 + TownSetting::TEAM_MAX, 18 + TownSetting::TEAM_MAX + 2], $result['people'] ?? NULL, 'le pic compte les dix-huit rôles et les neuf convives, le chargeur, le second vendeur, les quatre pousseurs, la présidente et le marchand compris, la place où le chargeur laisse sa brouette et la réserve du second vendeur');
		$this->assertEquals('c3c9dc', $result['slab'] ?? NULL, 'la dalle de l\'étalage est de la couleur des socles des courbes et des piles');
		$this->assertEquals([TRUE, '000000', '7a4a00'], $result['glow'] ?? NULL, 'une même couleur donne une matière sans éclat et une autre qui luit : les pièces partagent leurs couleurs avec des maillages ternes');
		$this->assertTrue(($result['decor'] ?? 0) > 0, 'chaque image compte le décor');
		$this->assertTrue(($result['trees'] ?? 0) > 0, 'chaque image compte les arbres et leurs oiseaux');
		$this->assertTrue($result['apple'] ?? FALSE, 'chaque image compte une pomme en chute');
		$this->assertEquals([TRUE, NULL], $result['chosen'] ?? NULL, 'à l\'ouverture, le cochon porte l\'étoile et le ruban du sud suit la trésorerie');

		$reads = $result['reads'] ?? [];
		$this->assertEquals(12, count($reads), 'le décor est lu au milieu de chaque mois');

		foreach($reads as $month => $read) {

			$this->assertTrue($read['gestured'] > $read['rested'], 'mois '.$month.' : les gestes à mi-course sont comptés dans le pic ('.$read['rested'].' au repos, '.$read['gestured'].' en geste)');
			$this->assertTrue($read['peeking'], 'mois '.$month.' : la tête est à la fenêtre des associés quand le pic est compté');
			$this->assertEquals(['inside' => TRUE, 'above' => TRUE], $read['exhaust'], 'mois '.$month.' : le pot du tracteur est dans la boite de son modèle, dans sa moitié haute');

			$this->assertEquals(240, $read['crates'], 'mois '.$month.' : le tas du stock est à son plus haut quand le pic est compté, les deux cent quarante cagettes de TownStock.MOST ('.$result['crate'].' € la cagette, '.$result['coin'].' € la pièce)');
			$this->assertEquals([24, 24], $read['harvest'], 'mois '.$month.' : le tas et l\'étal de la récolte sont à leur plus haut, TownHarvest.MOST, quand le pic est compté');
			$this->assertEquals([3, 3], $read['held'], 'mois '.$month.' : celui qui charge et le second vendeur tiennent chacun une pile de quatre, TownPeople.HAND_PILE, quand le pic est compté');
			$this->assertEquals(array_fill(0, 8, 304), $read['piles'], 'mois '.$month.' : les huit piles de lieu, la banque comprise, sont à leur plafond quand le pic est compté');

		}

		$this->assertTrue(($result['peak'] ?? PHP_INT_MAX) < self::CEILING, 'le pic de la scène entière tient sous 1,2 million de triangles : '.($result['peak'] ?? 'aucun'));

		$this->assertTrue(($result['peak'] ?? 0) > self::FLOOR, 'la charge garde sa force, le pic reste au-dessus de son plancher : '.($result['peak'] ?? 'aucun'));

		// Un avatar se monte à la place d'un corps anonyme, et aucun ne passe le plafond d'un téléversement : neuf avatars à ce
		// plafond, ajoutés sans rien retirer, bornent ce que l'équipe la plus nombreuse peut coûter au pic
		$avatars = TownSetting::TEAM_MAX * \scene\UploadLib::getRules('avatar')['maxTriangles'];
		$this->assertTrue(($result['peak'] ?? PHP_INT_MAX) + $avatars < self::CEILING, 'avec neuf avatars au plus lourd, le pic tient encore sous le plafond : '.($result['peak'] ?? 'aucun').' + '.$avatars);

	}

	/**
	 * Monte la scène, puis son champ deux fois, sans plafond puis avec le sien, et rend le pic du champ seul dans le premier cas et
	 * celui de la scène entière, mois par mois, dans le second.
	 */
	private function run(): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';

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
				for(const name of ["geometry", "species", "stage", "crop", "fruit", "figure"]) {
					modules[name] = await import("file://" + js + name + ".js");
				}

				const read = file => readFileSync(directory + "/" + file);
				const json = file => JSON.parse(read(file).toString("utf8"));
				const pair = folder => {
					const bin = read(folder + "/models.bin");
					return { index: json(folder + "/models.json"), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };
				};
				const common = pair("base/scene/static/model");
				const town = pair("accounting/town/static/model");
				const catalog = { species: json("base/scene/model/species.json"), alias: json("base/scene/model/alias.json") };
				const addons = { mergeGeometries: utils.mergeGeometries, mergeVertices: utils.mergeVertices, toCreasedNormals: utils.toCreasedNormals };

				// La page, le rendu et les commandes de la caméra n\'ajoutent aucun triangle : un objet qui accepte tout en tient lieu
				const any = () => new Proxy(function() {}, {
					get: (target, key) => (key === Symbol.toPrimitive) ? () => 0 : (key in target) ? target[key] : (target[key] = any()),
					set: (target, key, value) => {
						target[key] = value;
						return true;
					},
					apply: () => any(),
					construct: () => any()
				});

				const files = ["framework/util/static/js/number.js", "base/scene/static/js/loader.js", "base/scene/static/js/fullscreen.js", "base/scene/static/js/plan.js", "base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "production/map/static/js/sceneLayer.js", "production/map/static/js/sceneDecor.js", "production/map/static/js/sceneDecorDefault.js", "production/map/static/js/sceneFauna.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townLedger.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townSeason.js", "accounting/town/static/js/townAnimals.js", "accounting/town/static/js/townSky.js", "accounting/town/static/js/townDecor.js", "accounting/town/static/js/townPhoto.js", "accounting/town/static/js/townTrees.js", "accounting/town/static/js/townConvoys.js", "accounting/town/static/js/townBubbles.js", "accounting/town/static/js/townSheet.js"];
				const source = files.map(file => read(file).toString("utf8")).join("\n");
				const context = vm.createContext({ window: { devicePixelRatio: 1, scrollY: 0 }, document: { addEventListener: () => {}, documentElement: { lang: "fr" }, createElement: () => any() }, console, clearTimeout, setTimeout, matchMedia: () => ({ matches: false }), getComputedStyle: () => ({ getPropertyValue: () => "10px" }), ResizeObserver: any(), SceneScroll: any(), SceneSwap: any(), SceneSpeed: class { factor = 1; }, AbortController, Intl, location: { search: "" }, URLSearchParams });
				const { SceneLoader, TownScene, TownField, TownQuay, TownBalloon, TownLightning, TownDecor, TownPeople, TownCoins, TownHarvest } = vm.runInContext(source + "\n;({ SceneLoader, TownScene, TownField, TownQuay, TownBalloon, TownLightning, TownDecor, TownPeople, TownCoins, TownHarvest })", context);

				const socle = SceneLoader.create({ three: { THREE, addons, sceneBuildModel }, modules, baked: common, catalog }, ["species.get", "species.woody", "crop.models", "crop.layout", "crop.scatter", "crop.material", "crop.pool", "crop.tint", "crop.ridge", "crop.ridgeGeometry", "crop.placeRidges", "fruit.shapes", "fruit.material", "fruit.place", "fruit.harvestedWhole", "fruit.underground", "stage.timeline", "stage.at", "stage.monday", "stage.week", "figure.assemble", "figure.prop", "figure.pose", "figure.hold"]);

				const months = Array.from({ length: 12 }, (_, month) => "2026-" + String(month + 1).padStart(2, "0"));

				// Chaque semaine de l exercice a sa récolte : une brouette au tas chaque jeudi, et la camionnette va la chercher
				const weeks = Array.from({ length: 52 }, (_, week) => "2026-W" + String(week + 1).padStart(2, "0"));

				const plan = () => {
					const species = ["laitue", "endive", "radis-botte", "haricot", "epinard", "courgette", "mache", "carotte", "fenouil", "oignon", "engrais-vert", "chou-fleur", "tomate", "coriandre", "persil", "melon", "concombre", "courge", "basilic", "navet", "pomme-de-terre", "aubergine", "roquette-cultivee", "blette", "pasteque", "poireau", "chou-blanc", "betterave", "chou-pe-tsai", "pois", "poivron", "patate-douce", "fraise", "asperge", "panais", "celeri-rave", "rutabaga", "topinambour", "feve", "ail"];
					const season = 2026;
					const [lng0, lat0] = [3.1, 45.6];
					const kx = 111320 * Math.cos(lat0 * Math.PI / 180);
					const ky = 110540;
					const at = (x, n) => [lng0 + x / kx, lat0 + n / ky];

					// Quatre blocs de 109 planches côte à côte, une planche et son passe-pied tous les 2 m, 10 m entre deux blocs
					const [beds, block, pitch, length, gap] = [433, 109, 2, 100, 10];
					const width = 2 * block * pitch + gap;
					const height = 2 * length + gap;
					const corner = index => [(Math.floor(index / block) % 2) * (block * pitch + gap) + (index % block) * pitch, Math.floor(index / block / 2) * (length + gap)];
					const rows = Array.from({ length: beds }, (_, index) => index);
					const day = (month, date) => season + "-" + String(month + 1).padStart(2, "0") + "-" + String(date).padStart(2, "0");

					// Une série de trois mois, commencée dans l\'un des dix premiers mois
					const series = Array.from({ length: 190 }, (_, index) => {
						const fqn = species[index % species.length];
						return { id: index + 1, name: fqn, season, cycle: "annual", status: "open", start: day(index % 10, 1), stop: day(index % 10 + 3, 28), cultivations: [{ id: index + 1, fqn, plant: fqn, color: "#6a9f3c", varieties: [], startAction: (index % 4 === 0) ? "sowing" : "planting", harvested: null, unit: "kg", harvestWeeks: weeks, harvestWeeksExpected: [], harvestDone: false }] };
					});

					return {
						version: 2, structure: 1, name: null, season, center: [lng0, lat0],
						zones: [{ id: 1, name: "Parcelle", area: width * height, coordinates: [at(-1, -1), at(width + 1, -1), at(width + 1, height + 1), at(-1, height + 1), at(-1, -1)] }],
						plots: [{ id: 1, name: null, zone: 1, zoneFill: true, mode: "open-field", decorGreenhouse: "straight", length: null, width: null, area: width * height, coordinates: null }],
						beds: rows.map(index => ({ id: index + 1, name: String(index + 1), plot: 1, zoneFill: false, plotFill: false, length, width: 150, alleyWidth: 50 })),
						bedsDrawn: rows.map(index => {
							const [x, z] = corner(index);
							return { bed: index + 1, plot: 1, season, corner: at(x, z + length), angle: Math.PI / 2 };
						}),
						layers: [],
						decor: [],
						buildings: [],
						terrain: { grass: "tender", soil: "loam" },
						places: rows.flatMap(index => [0, 1].map(half => ({ id: 2 * index + half + 1, bed: index + 1, series: (2 * index + half) % series.length + 1, length }))),
						series,
						actions: [],
						columns: { tasks: ["id", "series", "cultivation", "action", "plannedWeek", "doneWeek", "doneDate", "done", "harvest", "harvestUnit"], harvests: ["date", "series", "cultivation", "quantity", "unit"], crew: ["date", "members"] },
						tasks: [],
						harvests: [],
						crew: months.flatMap((_, month) => [day(month, 1), day(month, 15)].map(date => [date, 12]))
					};
				};

				const flow = () => months.map((_, month) => 1000 + 500 * month);
				const none = () => months.map(() => 0);

				// Les 8 000 € de mai sont un réglage, pas une donnée : assez pour passer FLOOR, pas tout en mai, qui passe CEILING
				const rush = () => months.map((_, month) => (month === 4) ? 8000 : 1500);
				const expense = (account, family) => ({ account, label: account, in: none(), out: rush(), ...(family === undefined ? {} : { family }) });
				const income = account => ({ account, label: account, in: rush(), out: none() });
				const top = (fqn, color) => Array.from({ length: 10 }, (_, rank) => ({ name: "Produit " + rank, fqn, color, months: flow() }));

				// L équipe la plus nombreuse que la table assoit, en corps anonymes : ce que coûtent des avatars à la place se
				// borne à part, par le plafond d un téléversement
				const payload = {
					version: 2,
					structure: 1,
					team: Array('.\town\TownSetting::TEAM_MAX.').fill(null),
					financialYear: { id: 1, start: "2026-01-01", end: "2026-12-31", months },
					// 1,4044 fois flow(), entre 1,3612 et 1,4055 : sous 1,3612, les flux dépassent TownTreasury.FLOWS_BEYOND fois la trésorerie et
					// font la pièce ; à 1,4055, la trésorerie quitte elle-même sa pièce de 200 €. Une pièce plus haute allège le tas du quai, qui
					// perd plus de triangles que les pièces en vol
					treasury: { opening: 50000, in: flow().map(value => 1.4044 * value), out: flow().map(value => 1.4044 * value), balance: months.map((_, month) => 50000 + 10000 * month), weeks: [], lowest: { date: "2026-01-10", balance: 100 } },
					places: {
						customers: [income("70100000")],
						suppliers: Object.keys(TownQuay.FAMILIES).map((family, index) => expense("6010000" + index, family)),
						investments: [expense("21540000")],
						associates: [income("45500000")],
						state: [expense("44566000")],
						staff: [expense("64100000")],
						other: [income("75800000")],
						bank: [expense("66110000")]
					},
					result: { income: flow(), expense: flow() },
					// Un emprunt et un stock au plus haut de ce que le tas montre, un multiple de TownStock.MOST cagettes de 3 400 € : la
					// banque et les cagettes comptent dans le pic
					balances: { ...Object.fromEntries('.json_encode(\town\TownSetting::BALANCES).'.map(root => [root, { opening: 0, months: none() }])), 16: { opening: 30000, months: none() }, 3: { opening: -816000, months: none() } },
					assets: months.map((_, month) => ({ month, label: "Matériel", value: 1000 })),
					sales: {
						plants: { total: flow(), top: top("tomate", "#c0392b"), others: { count: 4, months: flow() }, none: flow() },
						products: { total: flow(), top: top(null, null), others: { count: 4, months: flow() }, none: flow() }
					},
					plan: [plan()]
				};

				const texts = {
					months,
					monthsShort: months,
					// Le nom le plus long du parc, 86 signes, dont l\'enseigne plante le plus de lettres
					structure: "Groupement agricole d exploitation en commun des Quatre Vents de la vallée de la Loire",
					head: { year: "", months, season: "" },
					treasury: { title: "", opening: "", lowest: "", lowestOn: "{value}" },
					places: Object.fromEntries(Object.keys(TownScene.PLACES).map(place => [place, place])),
					families: Object.fromEntries(Object.keys(TownQuay.FAMILIES).map(family => [family, family])),
					associates: { owed: "{value}", owing: "{value}" },
					bank: { owed: "{value}", owing: "{value}" },
					complements: { staff: "{value}", associates: "{value}" },
					stock: { name: "", change: "{value}" },
					result: { title: "", since: "" },
					bubbles: {},
					photo: { take: "", alt: "", save: "", close: "", file: "" },
					sales: { title: "", sets: { plants: "Espèces", products: "Produits" }, others: { plants: "Les 4 autres espèces", products: "Les 4 autres produits" } }
				};

				const scene = new TownScene(Object.assign(any(), { dataset: { town: JSON.stringify(payload), texts: JSON.stringify(texts) } }));

				// Chaque pile de lieu à son plafond tout l\'exercice, ce qu\'aucune charge ne garantit : elle commence
				// assez haut pour que ses départs ne la fassent jamais descendre sous ses colonnes pleines
				const count = TownCoins.prototype.count;
				TownCoins.prototype.count = function(...values) {
					const pile = count.apply(this, values);
					pile.max = this.columns.length * TownScene.PILE_HEIGHT;
					pile.initial = pile.max + pile.departures.length;
					return pile;
				};

				const CSS2DObject = class extends THREE.Object3D {
					constructor(element) {
						super();
						this.element = element;
					}
				};

				scene.draw({ THREE: { ...THREE, WebGLRenderer: any() }, addons: { ...addons, MapControls: class { constructor(object) { this.object = object; this.target = new THREE.Vector3(); } update() {} addEventListener() {} getDistance() { return this.object.position.distanceTo(this.target); } }, CSS2DObject, CSS2DRenderer: any() }, sceneBuildModel }, town, any(), modules.stage);
				const chosen = [scene.starLabel === scene.pig.label, scene.treasuryCurve.followed];
				scene.vehicles.mount(sceneBuildModel, common, scene.build);
				scene.scene.add(scene.harvest.mount(THREE, sceneBuildModel, common, scene.material));

				// La récolte au plus chargé, à chaque image : le tas et l étal pleins, et celui qui charge et le second vendeur, une
				// pile dans les mains, ce qu aucun instant ne montre ensemble, si bien que le pic reste un plafond
				scene.harvest.getState = () => ({ pile: TownHarvest.MOST, stall: TownHarvest.MOST });
				TownPeople.getHeld = () => ({ hands: TownPeople.HAND_PILE, isAway: false });
				scene.animals.mount(sceneBuildModel, common);
				const figure = modules.figure.sceneCreateFigure(THREE, addons, modules.geometry.sceneCreateGeometry(THREE, addons), sceneBuildModel);
				scene.people.mount(figure, common, town);
				scene.balloon.mount(figure, town);
				scene.decor.lookOut(figure, common);
				scene.decor.mount(sceneBuildModel, common);
				scene.trees.mount(socle, any());
				scene.stall.plant(socle, scene.ramp, "plants");
				scene.stall.plant(socle, scene.ramp, "products");
				scene.loaded = true;
				scene.play(false);

				// Le vol se trace en pixels du canevas (TownBalloon.getCourse()), que le simulacre de la page ne mesure pas : la
				// montgolfière suit la ligne droite du bourg, où elle compte les mêmes triangles
				scene.traceFlight = () => {};

				// Le champ se monte comme TownScene.sow() le monte, sur l enveloppe que le bourg vient de prendre
				const field = () => new TownField({ socle, sceneBuildModel, plans: payload.plan, months, material: scene.material, gradientMap: scene.ramp, outline: scene.outline, walls: scene.walls });

				const budget = TownField.BUDGET;
				TownField.BUDGET = Infinity;
				const loose = field();
				const free = Math.max(...months.map((_, month) => {
					loose.plant(Number(months[month].slice(0, 4)), TownField.getThursday(loose.socle.stage, months[month] + "-15"));
					loose.update(0, 0, scene.camera, 0);
					return TownField.count(loose.root);
				}));
				loose.dispose();
				TownField.BUDGET = budget;

				scene.field = field();
				scene.scene.add(scene.field.root);
				scene.mountStock(socle.baked.index.models);

				// Le ciel au plus chargé à chaque image : la montgolfière au milieu de sa traversée, et chaque nuage qui frappe, au
				// premier coup de sa frappe, où l\'éclair et le squelette se montrent ensemble. Un nuage hors de l\'image ne frappe pas :
				// le compter dedans majore le pic, qui reste ainsi un plafond quelle que soit la place des nuages
				const STRUCK = .1;

				// Le décor au plus chargé aussi : chaque geste au milieu de sa course, la tête à la fenêtre, la pièce sur la pile, les
				// bouffées au pot et les feuilles en l\'air, le vendeur qui jongle s\'il a les bras libres et les bâches embuées. Armer
				// ne suffit pas : l\'image suivante daterait le geste de son début, où rien n\'est encore sorti
				const storm = now => {
					const seconds = now / 1000;
					scene.balloon.flight = { passage: Infinity, departure: seconds - TownBalloon.FLIGHT / 2 };
					const heads = scene.people.getHeads();
					scene.lightning.bolts.forEach((bolt, index) => {
						const head = heads[index % heads.length];
						Object.assign(bolt, { started: seconds - STRUCK, head, figure: scene.people.getFigure(head) });
					});
					Object.entries(TownDecor.LENGTHS).forEach(([gesture, length]) => scene.decor.started[gesture] = seconds - length / 2);
					scene.people.juggled = seconds - TownPeople.JUGGLE / 2;
					scene.field.fogged = seconds - TownField.FOG_TIMES[0] / 2;
					scene.trees.drop = null;
					scene.trees.armed = scene.trees.fruited[0];
				};

				let decor = 0;
				let trees = 0;
				let apple = true;

				// Vingt images par mois, pour que chaque véhicule et chaque personne passe par ses arrêts
				const peaks = months.map((_, month) => Math.max(...Array.from({ length: 20 }, (_, image) => {
					const now = 1000 + month * 100 + image;
					scene.time = (month + image / 20) * TownScene.MONTH;
					storm(now);
					scene.frame(now);
					decor = Math.max(decor, TownField.count(scene.decor.root));
					trees = Math.max(trees, TownField.count(scene.trees.root));
					apple = apple && scene.trees.apple.visible;
					return TownField.count(scene.scene);
				})));

				// Ce que le décor lit des véhicules, sur les vraies classes, au milieu de chaque mois : le pot du
				// tracteur face à la boite de son modèle. Et les pièces de chaque pile à cet instant
				const reads = months.map((_, month) => {
					const now = 5000 + month * 100;
					scene.time = (month + .5) * TownScene.MONTH;
					Object.keys(TownDecor.LENGTHS).forEach(gesture => scene.decor.started[gesture] = -Infinity);
					scene.frame(now - 50);
					const rested = TownField.count(scene.decor.root);
					storm(now);
					scene.frame(now);
					const [tractor] = scene.vehicles.getTargets();
					const box = new THREE.Box3().setFromObject(tractor);
					const exhaust = scene.vehicles.getExhaust(new THREE.Vector3());
					return {
						rested,
						gestured: TownField.count(scene.decor.root),
						peeking: scene.decor.head.root.visible,
						piles: scene.coins.piles.map(pile => Math.min(pile.max, scene.coins.getCount(pile, scene.time))),
						crates: scene.stock.meshes[0].count,
						harvest: Object.values(scene.harvest.meshes).map(([mesh]) => mesh.count),
						held: Object.values(scene.people.figures).filter(({ load }) => load !== null).map(({ load: { piled } }) => piled.filter(crate => crate.visible).length),
						exhaust: (exhaust === null) ? null : { inside: box.clone().expandByScalar(.3).containsPoint(exhaust), above: exhaust.y > (box.min.y + box.max.y) / 2 }
					};
				});

				const sky = TownField.count(scene.balloon.root) + TownField.count(scene.lightning.root);

				process.stdout.write(JSON.stringify({ crate: scene.crate, coin: scene.treasury.coin, chosen, bedsDrawn: payload.plan[0].bedsDrawn.length, free, spacing: scene.field.frame.spacing, months: peaks, peak: Math.max(...peaks), sky, decor, trees, apple, barrow: scene.decor.barrow !== null, people: [Object.keys(scene.people.figures).length, scene.people.root.children.length - TownPeople.BALLS.length], slab: scene.stall.slab.material.color.getHexString(), glow: [scene.material(TownScene.PATH) !== scene.material(TownScene.PATH, null, TownCoins.GLOW), scene.material(TownScene.PATH).emissive.getHexString(), scene.material(TownScene.PATH, null, TownCoins.GLOW).emissive.getHexString()], reads }));
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve la scène');

	}

}
?>
