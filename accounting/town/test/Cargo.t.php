<?php
namespace town;

/**
 * L'équipement que le tracteur rapporte de la place au hangar du stock ne porte aucune étiquette : ni le libellé du compte
 * de sa fiche, ni rien d'autre ne le suit, et son survol n'en ouvre pas (retour du 29/10, qui retire la plaque du POC).
 * Le survol de ce qui répond au clic reste ce qu'il était. Éprouvé sous node sur les fichiers servis, le bourg monté par
 * `TownScene.draw()` sur une charge écrite ici, ses véhicules montés sur la paire commune.
 *
 * Lancement : dev/test package=town file=Cargo
 */
class CargoTest extends \Test {

	/**
	 * Tous les quarts de seconde du voyage de la caisse d'équipement, de son arrivée au quai jusqu'à sa place au
	 * hangar, aucune étiquette de la scène ne dit le libellé du compte de sa fiche, et le bourg en porte autant que sans
	 * elle. Survoler le tracteur en route n'en ajoute aucune, et l'étiquette d'un lieu donne toujours la main.
	 */
	public function testCarriedEquipmentHasNoLabel(): void {

		$cargo = $this->run('
			const scene = await mount();
			const bare = await mount(false);
			const { vehicles } = scene;
			const carried = vehicles.vehicles[TownVehicles.TRACTOR].cargo.find(({ equipment }) => equipment);
			const riding = vehicles.equipment;

			// Les étiquettes d\'une scène, et les textes qu\'on leur a écrits dans leur élément et jusqu\'à trois niveaux
			// sous lui, où la scène écrit les siens
			const labels = town => {
				const found = [];
				town.scene.traverse(object => {
					if(object.element !== undefined) {
						found.push(object.element);
					}
				});
				return found;
			};
			const texts = (element, depth = 0) => (depth > 3) ? [] : Reflect.ownKeys(element).flatMap(key => {
				const value = element[key];
				return (typeof value === "string") ? [value] : (typeof value === "function" && key !== "prototype") ? texts(value, depth + 1) : [];
			});
			const says = () => labels(scene).filter(element => texts(element).some(text => text.includes(LABEL))).length;

			// Le rendu, qui pose les matrices du monde, n\'a pas lieu sous node : le rayon du survol les lit
			const frame = (town, time) => {
				town.time = time;
				town.frame(1000 + time * 1000);
				town.scene.updateMatrixWorld(true);
			};

			// Chaque instant du voyage, joué sur le bourg qui reçoit l\'équipement et sur le même bourg sans lui
			const reads = [];
			let seen = 0;

			if(carried !== undefined && riding !== null) {

				for(let time = carried.appear; time < carried.park + 2 * TownVehicles.GLIDE; time += .25) {
					frame(scene, time);
					frame(bare, time);
					seen += riding.visible ? 1 : 0;
					reads.push({ says: says(), labels: labels(scene).length, bare: labels(bare).length });
				}

			}

			// Le tracteur survolé à mi-chemin du retour, au milieu de l\'image
			let vehicle = null;

			if(carried !== undefined) {

				frame(scene, (carried.loaded + carried.park) / 2);
				const [tractor] = vehicles.groups[TownVehicles.TRACTOR];
				const at = new THREE.Box3().setFromObject(tractor).getCenter(new THREE.Vector3());

				// La caméra de la page n\'a pas de taille sous node : une caméra qui tient le tracteur au milieu de son image en
				// tient lieu
				scene.camera = new THREE.PerspectiveCamera(30, 1100 / 670, 1, 3000);
				scene.camera.position.set(at.x - 20, at.y + 30, at.z + 45);
				scene.camera.lookAt(at);
				scene.camera.updateProjectionMatrix();
				scene.camera.updateMatrixWorld(true);
				const before = labels(scene).length;

				// Le geste touché est celui du tracteur quand il le porte, ou qu\'il est posé sur l\'un de ses parents
				const { gesture } = scene.getAim([0, 0]);
				let aimed = false;
				gesture?.object.traverse(object => { aimed ||= (object === tractor); });
				tractor.traverseAncestors(object => { aimed ||= (object === gesture?.object); });

				scene.hoverLabel = undefined;
				scene.hoverPoint = [0, 0];
				scene.hover();
				frame(scene, (carried.loaded + carried.park) / 2 + .01);

				vehicle = { labels: labels(scene).length - before, says: says(), aimed };

			}

			// L\'étiquette d\'un lieu survolée, comme `readHover()` la relève
			scene.hoverPoint = null;
			scene.hoverLabel = "investments";
			scene.hover();
			const place = [scene.renderer.domElement.style.cursor, scene.hovered];

			emit({ carried: carried !== undefined, seen, reads, vehicle, place });
		');

		if($this->assertDecorPresent(($cargo['carried'] ?? FALSE) and ($cargo['seen'] ?? 0) > 0, 'le tracteur rapporte l\'équipement, qui se voit pendant le voyage (chargement '.json_encode($cargo['carried'] ?? NULL).', vue '.($cargo['seen'] ?? 0).' fois)') === FALSE) {
			return;
		}

		$this->assertEquals(0, array_sum(array_column($cargo['reads'], 'says')), 'aucune étiquette ne dit le libellé du compte de l\'équipement en route');
		$this->assertEquals(array_column($cargo['reads'], 'bare'), array_column($cargo['reads'], 'labels'), 'à chaque instant du voyage, le bourg porte autant d\'étiquettes que sans l\'équipement');
		$this->assertTrue($cargo['vehicle']['aimed'], 'le point survolé vise le tracteur');
		$this->assertEquals([0, 0], [$cargo['vehicle']['labels'], $cargo['vehicle']['says']], 'survoler le tracteur en route n\'ouvre aucune étiquette');
		$this->assertEquals(['pointer', 'investments'], [$cargo['place'][0], strtok($cargo['place'][1], ':')], 'l\'étiquette d\'un lieu survolée donne toujours la main');

	}

	/**
	 * Monte le script `$scenario` sous node, après three et les fichiers du bourg comme la page les charge, avec
	 * `mount(equipment)`, qui monte le bourg par `TownScene.draw()` et ses véhicules par `park()` sur une charge où le
	 * tracteur rapporte en février un équipement sous le libellé de compte `LABEL`, ou une immobilisation qui n'est
	 * pas un équipement quand `equipment` est faux. `emit()` rend le résultat.
	 */
	private function run(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {

				const { readFileSync } = await import("node:fs");
				const vm = await import("node:vm");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");
				const utils = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.BufferGeometryUtils.js");
				const { sceneBuildModel } = await import("file://" + directory + "/base/scene/static/js/model.js");
				const stage = await import("file://" + directory + "/base/scene/static/js/stage.js");

				const read = file => readFileSync(directory + "/" + file);
				const pair = folder => {
					const bin = read(folder + "/models.bin");
					return { index: JSON.parse(read(folder + "/models.json").toString("utf8")), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };
				};
				const common = pair("base/scene/static/model");
				const town = pair("accounting/town/static/model");
				const addons = { mergeGeometries: utils.mergeGeometries, mergeVertices: utils.mergeVertices, toCreasedNormals: utils.toCreasedNormals };

				// La page, le rendu et les commandes de la caméra ne comptent pas ici : un objet qui accepte tout en
				// tient lieu, et garde ce qu\'on lui écrit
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
				const { SceneLoader, TownScene, TownQuay, TownVehicles } = vm.runInContext(source + "\n;({ SceneLoader, TownScene, TownQuay, TownVehicles })", context);

				const emit = result => process.stdout.write(JSON.stringify(result));

				// Le libellé du compte de la fiche de l\'équipement, celui que la plaque du POC écrivait
				const LABEL = "Matériel de transport";

				const months = Array.from({ length: 12 }, (_, month) => "2026-" + String(month + 1).padStart(2, "0"));
				const flow = () => months.map((_, month) => 1000 + 500 * month);
				const none = () => months.map(() => 0);
				const both = account => ({ account, label: account, in: flow(), out: flow() });
				const sold = () => ({ total: flow(), top: [{ name: "Tomate", fqn: "tomate", color: "#c0392b", months: flow() }], others: { count: 0, months: none() }, none: none() });

				// Une parcelle de six planches tracées, sans culture : le tracteur ne roule et ne rapporte qu\'avec un plan tracé
				// (`TownVehicles.plan()`)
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
						places: [], series: [], actions: [],
						columns: { tasks: ["id", "series", "cultivation", "action", "plannedWeek", "doneWeek", "doneDate", "done", "harvest", "harvestUnit"], harvests: ["date", "series", "cultivation", "quantity", "unit"], crew: ["date", "members"] },
						tasks: [], harvests: [], crew: []
					};
				};

				const mount = async (equipment = true) => {
					const payload = {
						version: 2,
						structure: 1,
						financialYear: { id: 1, start: "2026-01-01", end: "2026-12-31", months },
						treasury: { opening: 50000, in: flow(), out: flow(), balance: months.map(() => 50000), weeks: [], lowest: { date: "2026-01-10", balance: 100 } },
						places: {
							customers: [both("70100000")],
							suppliers: Object.keys(TownQuay.FAMILIES).map((family, index) => ({ ...both("6010000" + index), in: none(), family })),
							investments: [both("21820000")],
							associates: [both("45500000")],
							state: [both("44566000")],
							staff: [both("64100000")],
							other: [both("75800000")]
						},
						result: { income: flow(), expense: flow() },
						balances: Object.fromEntries('.json_encode(\town\TownSetting::BALANCES).'.map(root => [root, { opening: 0, months: none() }])),
						assets: [{ month: 1, label: LABEL, value: 9000, equipment }],
						sales: { plants: sold(), products: sold() },
						plan: [plan()]
					};
					const texts = {
						months,
						monthsShort: months,
						structure: "Les Jardins du Val",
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
						convoys: { 68: "", 747: "" },
						sales: { title: "", sets: { plants: "Espèces", products: "Produits" }, others: { plants: "", products: "" } }
					};
					const scene = new TownScene(Object.assign(any(), { dataset: { town: JSON.stringify(payload), texts: JSON.stringify(texts) } }));
					const CSS2DObject = class extends THREE.Object3D {
						constructor(element) {
							super();
							this.element = element;
						}
					};
					scene.draw({ THREE: { ...THREE, WebGLRenderer: any() }, addons: { ...addons, MapControls: class { constructor(object) { this.object = object; this.target = new THREE.Vector3(); } update() {} addEventListener() {} getDistance() { return this.object.position.distanceTo(this.target); } }, CSS2DObject, CSS2DRenderer: any() }, sceneBuildModel }, town, any(), stage);

					// Le survol ne lit que l\'existence d\'une fiche (`isAnswering()`), jamais son contenu, que `Sheet.t.php` éprouve : celle
					// d\'un lieu suffit ici
					scene.sheets.has = key => key === "investments";

					// Les véhicules se montent par `park()`, qui pose aussi le geste du tracteur, sur la paire commune lue ici
					SceneLoader.loadBake = () => Promise.resolve(common);
					scene.park();
					await new Promise(resolve => setTimeout(resolve, 0));

					scene.loaded = true;
					scene.play(false);

					// Le vol se trace en pixels du canevas (`TownBalloon.getCourse()`), que le simulacre de la page ne mesure pas
					scene.traceFlight = () => {};

					return scene;
				};

				'.$scenario.'

			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve l\'équipement rapporté par le tracteur');

	}

}
?>
