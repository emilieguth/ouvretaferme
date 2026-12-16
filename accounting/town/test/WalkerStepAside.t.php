<?php
namespace town;

/**
 * Le pas de côté de qui se tient sur la route d'une pièce passée parmi les gens (FLX-20, `TownPeople.getYield()`), éprouvé
 * sous node sur les fichiers servis, le bourg monté par `TownScene.draw()` sur une charge écrite ici, avec plan et sans :
 * le test y pose le marchand sur la route de l'État, et il s'en écarte sans sauter, puis revient à son poste.
 *
 * Lancement : dev/test package=town file=WalkerStepAside
 */
class WalkerStepAsideTest extends \Test {

	/**
	 * Toutes les 0,1 s de l'exercice, chaque pièce en route sur une route passée parmi les gens, trainée comprise, reste à
	 * 1,275 m au moins du pied de chaque personne, là où `TownPeople.placeAt()` la pose. Le cas existe :
	 * sans le pas de côté (`TownPeople.getStep()`), des pièces passent plus près. Le pas de côté ne saute pas d'une image
	 * à l'autre, et rien ne reste de lui quand aucune de ces pièces n'est en route.
	 */
	public function testWalkerStepsAsideFromTheStateCoins(): void {

		$runs = $this->runTown('
			// Le plancher de FLX-20, le rayon d une personne et celui d une pièce, écrit ici pour que le test ne lise pas la
			// constante qu il éprouve
			const floor = 1.275;
			const matrix = new THREE.Matrix4();
			const [center, rotation, size] = [new THREE.Vector3(), new THREE.Quaternion(), new THREE.Vector3()];
			// Le décor : le marchand posé à mi-route des pièces de l État, et un chemin qui fait le tour de leur pile à cette
			// distance, qu aucune pièce ne contourne sans passer parmi les gens. Le test pose lui-même qui se tient sur la
			// route, pour que le cas ne dépende pas de qui le bourg y fait passer. À mi-route, une pièce sur sa pile est hors
			// de portée de son pas de côté, et ce qui reste de lui entre deux départs se mesure
			const posted = drawnField => {
				const { path } = mount(drawnField).coins.trips.find(trip => trip.place === "state").route;
				const pile = path.at(0);
				const stand = path.at(path.length / 2);
				const radius = Math.hypot(stand[0] - pile[0], stand[1] - pile[1]);
				const ring = TownMotion.getPath(Array.from({ length: 33 }, (_, step) => [pile[0] + radius * Math.cos(Math.PI * step / 16), pile[1] + radius * Math.sin(Math.PI * step / 16)]), .5);
				const plan = TownPeople.plan;
				TownPeople.plan = (...parameters) => {
					const people = plan(...parameters);
					people.dealer = { ...people.dealer, at: [stand[0], stand[1]], path: ring, trips: [] };
					return people;
				};
				try {
					return mount(drawnField);
				} finally {
					TownPeople.plan = plan;
				}
			};
			emit(Object.fromEntries([true, false].map(drawnField => {
				const scene = posted(drawnField);
				const { coins } = scene;
				const people = Object.entries(scene.people.people);
				const passes = coins.trips.filter(trip => trip.route.among);
				const result = { passes: passes.length, places: [...new Set(passes.map(trip => trip.place))], nearest: Infinity, unyielded: 0, jump: 0, left: 0 };

				// Une pièce est sur une route passée parmi les gens quand elle est à moins de 5 cm de son tracé
				const paths = [...new Set(passes.map(trip => trip.route.path))];
				const onAmong = (x, z) => paths.some(path => {
					for(let along = 0; along <= path.length; along += .05) {
						const [pathX, pathZ] = path.at(along);
						if(Math.hypot(x - pathX, z - pathZ) < .05) {
							return true;
						}
					}
					return false;
				});

				const previous = new Map();

				for(let time = 0; time < scene.treasury.months * TownScene.MONTH; time += .1) {
					coins.update(time, scene.pig, () => false);
					const piled = coins.piles.reduce((sum, pile) => sum + Math.min(pile.max, coins.getCount(pile, time)), 0);
					const bodies = people.map(([role, person]) => [role, TownPeople.placeAt(person, time), TownPeople.getStep(person, time)]);
					const rolling = passes.some(({ start, route }) => start <= time && time < start + route.duration);

					for(const [role, placed, step] of bodies) {
						const aside = [placed.x - step.x, placed.z - step.z];
						if(previous.has(role)) {
							result.jump = Math.max(result.jump, Math.hypot(aside[0] - previous.get(role)[0], aside[1] - previous.get(role)[1]));
						}
						previous.set(role, aside);
						if(rolling === false) {
							result.left = Math.max(result.left, Math.hypot(...aside));
						}
					}

					for(let index = piled; index < coins.meshes[0].count; index++) {
						coins.meshes[0].getMatrixAt(index, matrix);
						matrix.decompose(center, rotation, size);
						for(const [role, placed, step] of bodies) {
							const [distance, bare] = [placed, step].map(({ x, z }) => Math.hypot(center.x - x, center.z - z));
							if(Math.min(distance, bare) < floor && onAmong(center.x, center.z)) {
								result.nearest = Math.min(result.nearest, distance);
								result.unyielded += (bare < floor);
							}
						}
					}
				}

				return [drawnField ? "sans plan" : "avec plan", result];
			})));
		');

		foreach($runs as $variant => ['passes' => $passes, 'places' => $places, 'nearest' => $nearest, 'unyielded' => $unyielded, 'jump' => $jump, 'left' => $left]) {

			if($this->assertDecorPresent($passes > 0 and $unyielded > 0, $variant.', une route de pièces passe parmi les gens et des pièces y frôlent quelqu\'un sans pas de côté ('.$passes.' départs, '.$unyielded.' frôlements)') === FALSE) {
				continue;
			}

			$this->assertEquals(['state'], $places, $variant.', seule la route de l\'État passe parmi les gens');
			$this->assertTrue($nearest >= 1.275 - 1e-6, $variant.', aucune pièce de l\'État ne passe à moins de 1,275 m d\'une personne ('.round($nearest, 3).' m au plus près, '.$unyielded.' frôlements sans pas de côté)');
			// Un saut, côté qui change ou pas qui tombe d'un coup, déplace le pied d'un `YIELD` entier, 1,275 m, en un dixième de
			// seconde ; le pas qui s'efface sur `YIELD_AHEAD` en reste loin, d'où un seuil au tiers
			$this->assertTrue($jump <= .4, $variant.', le pas de côté ne saute pas : '.round($jump, 3).' m au plus d\'une image à la suivante, pour 0,4');
			$this->assertEquals(0.0, round($left, 6), $variant.', personne ne reste écarté quand aucune pièce de l\'État n\'est en route');

		}

	}

	/**
	 * Monte le script `$scenario` sous node, après three et les fichiers du bourg comme la page les charge, avec
	 * `mount(drawnField)`, qui monte le bourg par `TownScene.draw()` sur une charge écrite ici, sans plan quand
	 * `drawnField` est vrai. `emit()` rend le résultat. Le même socle que `PilesTest::runTown()`.
	 */
	private function runTown(string $scenario): array {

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

				const read = file => readFileSync(directory + "/" + file);
				const bin = read("accounting/town/static/model/models.bin");
				const town = { index: JSON.parse(read("accounting/town/static/model/models.json").toString("utf8")), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };
				const addons = { mergeGeometries: utils.mergeGeometries, mergeVertices: utils.mergeVertices, toCreasedNormals: utils.toCreasedNormals };

				// La page, le rendu et les commandes de la caméra ne comptent pas ici : un objet qui accepte tout en
				// tient lieu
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
				const { TownScene, TownQuay, TownPeople, TownCoins, TownMotion, TownVehicles, TownField } = vm.runInContext(source + "\n;({ TownScene, TownQuay, TownPeople, TownCoins, TownMotion, TownVehicles, TownField })", context);

				const emit = result => process.stdout.write(JSON.stringify(result));

				const months = Array.from({ length: 12 }, (_, month) => "2026-" + String(month + 1).padStart(2, "0"));
				const flow = () => months.map((_, month) => 1000 + 500 * month);
				const none = () => months.map(() => 0);
				const both = account => ({ account, label: account, in: flow(), out: flow() });
				const sold = () => ({ total: flow(), top: [{ name: "Tomate", fqn: "tomate", color: "#c0392b", months: flow() }], others: { count: 0, months: none() }, none: none() });

				const mount = (drawnField, places = {}, balances = {}) => {
					const payload = {
						version: 2,
						structure: 1,
						financialYear: { id: 1, start: "2026-01-01", end: "2026-12-31", months },
						treasury: { opening: 50000, in: flow(), out: flow(), balance: months.map(() => 50000), weeks: [], lowest: { date: "2026-01-10", balance: 100 } },
						places: {
							customers: [both("70100000")],
							suppliers: Object.keys(TownQuay.FAMILIES).map((family, index) => ({ ...both("6010000" + index), in: none(), family })),
							investments: [both("21540000")],
							associates: [both("45500000")],
							state: [both("44566000")],
							staff: [both("64100000")],
							other: [both("75800000")],
							...places
						},
						result: { income: flow(), expense: flow() },
						balances: { 455: { opening: 0, months: months.map(() => 0) }, ...balances },
						assets: months.map((_, month) => ({ month, label: "Matériel", value: 1000 })),
						sales: { plants: sold(), products: sold() },
						...(drawnField ? {} : { plan: [] })
					};
					const texts = {
						months,
						monthsShort: months,
						// Un nom de 18 signes, la médiane du parc, que l\'enseigne plante au fond
						structure: "Les Jardins du Val",
						head: { year: "", months, season: "" },
						treasury: { title: "", opening: "", lowest: "", lowestOn: "{value}" },
						places: Object.fromEntries(Object.keys(TownScene.PLACES).map(place => [place, place])),
						families: Object.fromEntries(Object.keys(TownQuay.FAMILIES).map(family => [family, family])),
						associates: { owed: "{value}", owing: "{value}" },
						result: { title: "", since: "" },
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
					scene.draw({ THREE: { ...THREE, WebGLRenderer: any() }, addons: { ...addons, MapControls: class { constructor() { this.target = new THREE.Vector3(); } update() {} addEventListener() {} }, CSS2DObject, CSS2DRenderer: any() }, sceneBuildModel }, town, any());
					return scene;
				};


				'.$scenario.'

			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return $this->node($script);

	}

	// Lance `$script` sous node et rend ce qu'il émet
	private function node(string $script): array {

		return \scene\NodeTest::run($this, $script, 'ce test éprouve le pas de côté des marcheurs');

	}

}
