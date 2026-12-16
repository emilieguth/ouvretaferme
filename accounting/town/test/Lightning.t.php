<?php
namespace town;

/**
 * La foudre du bourg (`static/js/townSky.js`, `TownLightning`) sur la troupe (`static/js/townPeople.js`, `TownPeople`),
 * dans le bourg entier monté par `TownScene.draw()`, ses gens sur la paire commune et celle du bourg, et son champ semé par
 * `TownScene.sow()` sur un socle qui ne porte que les noms que ce semis demande, éprouvée sous node sur les fichiers servis.
 * Un pousseur sous le nuage cliqué prend la foudre, sa brouette laissée à sa place sous le squelette, surpris le temps du
 * squelette puis rendu à son visage. Le champ, lui, se monte sans l'équipe du planning, même quand le plan la porte, et la
 * foudre n'y vise personne (décidé le 2026-10-28) : ce sont les pousseurs qui y travaillent.
 *
 * Les autres règles de la foudre (le dessin, le cadre, les matières, deux nuages sur une même tête) sont éprouvées par
 * `Sky` sur des gens simulés.
 *
 * Lancement : dev/test package=town file=Lightning
 */
class LightningTest extends \Test {

	public function testPusherUnderTheCloudIsStruckAndSurprised(): void {

		$strike = $this->run('
			const scene = await town();
			const { lightning, season, people } = scene;

			// Au milieu de juin, quand la récolte roule, le premier nuage vise la tête du premier pousseur, d\'où que vienne le
			// nuage : la foudre prend la plus proche de son dessous
			scene.time = 5.5 * TownScene.MONTH;
			scene.frame(1000);
			const [role, pusher] = Object.entries(people.figures).find(([, figure]) => figure.barrow !== null);
			const head = pusher.body.bones.tete;
			const foot = season.getFoot;
			season.getFoot = (index, target) => (index === 0) ? head.getWorldPosition(target) : foot.call(season, index, target);

			const camera = aimAt(head);

			season.clouds[0].root.userData.gesture();
			lightning.update(2000, camera);
			const bolt = lightning.bolts[0];
			const aimed = [bolt.head === head, bolt.figure.root === pusher.body.root, bolt.figure.kept.includes(pusher.barrow)];

			lightning.update(2100, camera);
			people.update(scene.time, season.date);
			const erased = meshes(pusher.body.root).filter(mesh => mesh.material.colorWrite === false);
			const barrow = meshes(pusher.barrow);
			const skeleton = [erased.length > 0, barrow.length > 0, barrow.every(mesh => mesh.material.colorWrite !== false), pusher.emotion];

			lightning.update(3200, camera);
			people.update(scene.time, season.date);
			const ended = [bolt.head, pusher.feeling, pusher.emotion === TownPeople.STRUCK_MOOD, meshes(pusher.body.root).every(mesh => mesh.material.colorWrite !== false)];

			emit({ role, aimed, skeleton, ended });
		');

		$this->assertEquals([TRUE, TRUE, TRUE], $strike['aimed'] ?? NULL, 'la foudre frappe le pousseur sous le nuage ('.($strike['role'] ?? '').'), et lui laisse sa brouette');
		$this->assertEquals([TRUE, TRUE, TRUE, 'surpris'], $strike['skeleton'] ?? NULL, 'sous le squelette, le pousseur est effacé, sa brouette reste dans l\'image, et il est surpris');
		$this->assertEquals([NULL, NULL, FALSE, TRUE], $strike['ended'] ?? NULL, 'la frappe finie, il reprend son visage et son apparence');

	}

	public function testFieldShowsNoOneAndTheBoltKeepsToTheTroupe(): void {

		$result = $this->run('
			const scene = await town();
			const { lightning, season, people } = scene;
			const heads = new Set(people.getHeads());

			// Chaque nuage frappe chaque semaine de l\'exercice, vu de haut sur le bourg et le champ à l\'ouest du quai : le plan
			// porte une équipe de neuf chaque jour
			const camera = new THREE.PerspectiveCamera(30, 1100 / 670, 1, 3000);
			camera.position.set(-260, 380, 560);
			camera.lookAt(-40, 0, 0);
			camera.updateProjectionMatrix();

			let aimed = 0;
			let elsewhere = 0;

			for(let week = 0; week < 52; week++) {

				const now = 1000 + week * 2000;
				scene.time = week / 52 * months.length * TownScene.MONTH;
				scene.frame(now);
				season.clouds.forEach(cloud => cloud.root.userData.gesture());
				lightning.update(now + 1, camera);

				for(const bolt of lightning.bolts.filter(bolt => bolt.head !== null)) {
					aimed++;
					if(heads.has(bolt.head) === false) {
						elsewhere++;
					}
				}

			}

			emit({ crew: scene.field.field.crew === null && scene.field.field.crewGroup === null, aimed, elsewhere });
		');

		$this->assertTrue($result['crew'] ?? FALSE, 'le champ se monte sans l\'équipe du planning, que porte le plan');
		$this->assertTrue(($result['aimed'] ?? 0) > 0, 'la foudre frappe pendant l\'exercice');
		$this->assertEquals(0, $result['elsewhere'] ?? NULL, 'la foudre ne frappe que la troupe');

	}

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
				const townPair = pair("accounting/town/static/model");
				const catalog = { species: json("base/scene/model/species.json"), alias: json("base/scene/model/alias.json") };
				const addons = { mergeGeometries: utils.mergeGeometries, mergeVertices: utils.mergeVertices, toCreasedNormals: utils.toCreasedNormals };

				// La page, le rendu et les commandes de la caméra ne comptent pas ici : un objet qui accepte tout en tient lieu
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
				const context = vm.createContext({ window: { devicePixelRatio: 1, scrollY: 0 }, document: { addEventListener: () => {}, documentElement: { lang: "fr" }, createElement: () => any() }, console, clearTimeout, setTimeout, matchMedia: () => ({ matches: false }), getComputedStyle: () => ({ getPropertyValue: () => "10px" }), ResizeObserver: any(), SceneScroll: any(), SceneSwap: any(), SceneSpeed: class { factor = 1; }, AbortController, Intl, location: { search: "" }, URLSearchParams, structuredClone });
				const { SceneLoader, TownScene, TownPeople, TownQuay } = vm.runInContext(source + "\n;({ SceneLoader, TownScene, TownPeople, TownQuay })", context);

				const crop = list => SceneLoader.create({ three: { THREE, addons, sceneBuildModel }, modules, baked: common, catalog }, list);

				const months = Array.from({ length: 12 }, (_, month) => "2026-" + String(month + 1).padStart(2, "0"));

				// Une parcelle de six planches récoltées trois semaines de juin, et une équipe de neuf du 1er au 28 de chaque mois
				const plan = () => {
					const season = 2026;
					const [lng0, lat0] = [3.1, 45.6];
					const kx = 111320 * Math.cos(lat0 * Math.PI / 180);
					const ky = 110540;
					const at = (x, n) => [lng0 + x / kx, lat0 + n / ky];
					const rows = Array.from({ length: 6 }, (_, index) => index);
					return {
						version: 2, structure: 1, name: null, season, center: [lng0, lat0],
						zones: [{ id: 1, name: "Parcelle", area: 10000, coordinates: [at(-50, -50), at(50, -50), at(50, 50), at(-50, 50), at(-50, -50)] }],
						plots: [{ id: 1, name: null, zone: 1, zoneFill: true, mode: "open-field", decorGreenhouse: "straight", length: null, width: null, area: 10000, coordinates: null }],
						beds: rows.map(index => ({ id: index + 1, name: String(index + 1), plot: 1, zoneFill: false, plotFill: false, length: 10, width: 80, alleyWidth: 40 })),
						bedsDrawn: rows.map(index => ({ bed: index + 1, plot: 1, season, corner: at(-40 + index * 1.2, -30), angle: Math.PI / 2 })),
						layers: [], decor: [], buildings: [],
						terrain: { grass: "tender", soil: "loam" },
						places: rows.map(index => ({ id: index + 1, bed: index + 1, series: 1, length: 10 })),
						series: [{ id: 1, name: "Laitue", season, cycle: "annual", status: "open", start: season + "-04-01", stop: season + "-07-31", cultivations: [{ id: 1, fqn: "laitue", plant: "Laitue", color: "#9cc45a", varieties: [], startAction: "planting", harvested: 0, unit: "kg", harvestWeeks: [season + "-W24", season + "-W25", season + "-W26"], harvestWeeksExpected: [season + "-W26"], harvestDone: false }] }],
						actions: [],
						columns: { tasks: ["id", "series", "cultivation", "action", "plannedWeek", "doneWeek", "doneDate", "done", "harvest", "harvestUnit"], harvests: ["date", "series", "cultivation", "quantity", "unit"], crew: ["date", "members"] },
						tasks: [], harvests: [],
						crew: months.flatMap(month => Array.from({ length: 28 }, (_, day) => [month + "-" + String(day + 1).padStart(2, "0"), 9]))
					};
				};

				const meshes = root => {
					const found = [];
					root.traverse(object => {
						if(object.isMesh) {
							found.push(object);
						}
					});
					return found;
				};

				// Une caméra de la page qui tient `head` au milieu de son image
				const aimAt = head => {
					const at = head.getWorldPosition(new THREE.Vector3());
					const camera = new THREE.PerspectiveCamera(30, 1100 / 670, 1, 3000);
					camera.position.set(at.x - 60, at.y + 90, at.z + 140);
					camera.lookAt(at);
					camera.updateProjectionMatrix();
					camera.updateMatrixWorld(true);
					return camera;
				};

				// Le bourg monté par `TownScene.draw()`, ses véhicules et ses gens montés, avec un plan à équipe semé par `sow()`, qui
				// charge son socle par `SceneLoader.loadCrop()`, rendu ici sur les seuls noms demandés
				const town = async () => {

					const flow = () => months.map((_, month) => 1000 + 500 * month);
					const none = () => months.map(() => 0);
					const expense = (account, family) => ({ account, label: account, in: none(), out: flow(), ...(family === undefined ? {} : { family }) });
					const income = account => ({ account, label: account, in: flow(), out: none() });
					const top = (fqn, color) => Array.from({ length: 2 }, (_, rank) => ({ name: "Produit " + rank, fqn, color, months: flow() }));

					const payload = {
						version: 2,
						structure: 1,
						financialYear: { id: 1, start: "2026-01-01", end: "2026-12-31", months },
						treasury: { opening: 50000, in: flow(), out: flow(), balance: months.map((_, month) => 50000 + 10000 * month), weeks: [], lowest: { date: "2026-01-10", balance: 100 } },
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
						balances: Object.fromEntries('.json_encode(\town\TownSetting::BALANCES).'.map(root => [root, { opening: 0, months: none() }])),
						assets: [],
						sales: {
							plants: { total: flow(), top: top("tomate", "#c0392b"), others: { count: 0, months: none() }, none: none() },
							products: { total: flow(), top: top(null, null), others: { count: 0, months: none() }, none: none() }
						},
						plan: [plan()]
					};

					const texts = {
						months,
						monthsShort: months,
						structure: "Structure",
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
						sales: { title: "", sets: { plants: "Espèces", products: "Produits" }, others: { plants: "", products: "" } }
					};

					const scene = new TownScene(Object.assign(any(), { dataset: { town: JSON.stringify(payload), texts: JSON.stringify(texts) } }));

					const CSS2DObject = class extends THREE.Object3D {
						constructor(element) {
							super();
							this.element = element;
						}
					};

					scene.draw({ THREE: { ...THREE, WebGLRenderer: any() }, addons: { ...addons, MapControls: class { constructor(object) { this.object = object; this.target = new THREE.Vector3(); } update() {} addEventListener() {} getDistance() { return this.object.position.distanceTo(this.target); } }, CSS2DObject, CSS2DRenderer: any() }, sceneBuildModel }, townPair, any(), modules.stage);
					scene.vehicles.mount(sceneBuildModel, common, scene.build);
					scene.animals.mount(sceneBuildModel, common);
					scene.decor.mount(sceneBuildModel, common);
					scene.people.mount(modules.figure.sceneCreateFigure(THREE, addons, modules.geometry.sceneCreateGeometry(THREE, addons), sceneBuildModel), common, townPair);

					scene.loaded = true;
					scene.play(false);

					// Le vol se trace en pixels du canevas (`TownBalloon.getCourse()`), que le simulacre de la page ne mesure pas
					scene.traceFlight = () => {};

					// Le champ se plante au jour de la saison, que la première image pose
					scene.frame(0);
					SceneLoader.loadCrop = (target, list) => Promise.resolve(crop(list));
					scene.sow();
					await new Promise(resolve => setTimeout(resolve, 0));

					return scene;

				};

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve la foudre');

	}

}
?>
