<?php
namespace town;

/**
 * Le vent du bourg (`static/js/townSeason.js`, `TownWind`), éprouvé sous node sur les fichiers servis et sur la paire cuite
 * du bourg, avec three : les pièces que `TownPlaces.WIND` nomme pendent chacune à un groupe posé sur son pivot, à leur place
 * dans le bâtiment ; le totem tourne, l'enseigne se balance, le drapeau et les fanions ondulent, aux angles et aux sommets
 * que la maquette (`saisons.js`) leur donne, réécrits ici sans rien emprunter au bourg ; sous `prefers-reduced-motion`,
 * tout reste à l'instant 0.
 *
 * `Date` n'y est servi qu'avec un argument, et `Date.now()`, `performance.now()` et `Math.random()` lèvent : le vent suit
 * l'horloge que `TownScene.frame()` passe, jamais celle de la machine.
 *
 * Lancement : dev/test package=town file=Wind
 */
class WindTest extends \Test {

	/**
	 * Chaque pièce au vent est une pièce du modèle, montée une fois, dans un groupe posé sur son pivot : au repos, chacun de
	 * ses sommets est à la place que la cuisson lui donne dans le bâtiment.
	 */
	public function testWindPiecesHangOnTheirPivots(): void {

		$pieces = $this->run('
			const { places } = create();

			const pieces = places.wind.map(({ name, pivot, meshes }) => {

				const place = Object.entries(TownPlaces.WIND).find(([, names]) => names.includes(name))[0];
				const model = town.index.models[TownScene.PLACES[place].model];
				// Le groupe du lieu, retrouvé par sa place, et les sommets de la cuisson portés par lui
				const building = places.targets.children.find(child => child.userData.place === place);
				building.updateMatrixWorld(true);

				const baked = sceneBuildModel(THREE, town, TownScene.PLACES[place].model).parts.filter(part => part.name === name);
				const gap = Math.max(...meshes.map((mesh, index) => {
					const placed = mesh.geometry.attributes.position;
					const origin = baked[index].geometry.attributes.position;
					const world = new THREE.Vector3();
					const wanted = new THREE.Vector3();
					return Math.max(...Array.from({ length: placed.count }, (_, vertex) => world.fromBufferAttribute(placed, vertex).applyMatrix4(mesh.matrixWorld).distanceTo(wanted.fromBufferAttribute(origin, vertex).applyMatrix4(building.matrixWorld))));
				}));

				// La distance à l\'axe du pivot du sommet qui en est le plus proche
				const axis = Math.min(...meshes.flatMap(mesh => Array.from({ length: mesh.geometry.attributes.position.count }, (_, vertex) => Math.abs(mesh.geometry.attributes.position.getX(vertex)))));

				return { name, place, pivot: pivot.position.toArray(), baked: model.pivots[name], meshes: meshes.length, parts: baked.length, gap, axis, own: meshes.every((mesh, index) => mesh.geometry !== baked[index].geometry), parent: pivot.parent === building };

			});

			emit(pieces);
		');

		$names = array_column($pieces, 'name');
		sort($names);

		$this->assertEquals(['drapeau', 'enseigne', 'fanion1', 'fanion2', 'fanion3', 'totem'], $names, 'six pièces au vent, chacune une fois');

		foreach($pieces as $piece) {
			$this->assertEquals($piece['baked'], $piece['pivot'], $piece['name'].' pend au pivot que la cuisson lui donne');
			$this->assertEquals($piece['parts'], $piece['meshes'], $piece['name'].' garde toutes ses pièces');
			$this->assertTrue($piece['parent'], $piece['name'].' tient au bâtiment de son lieu');
			$this->assertTrue($piece['gap'] < 1e-5, $piece['name'].', au repos, est à sa place dans le bâtiment (écart '.$piece['gap'].' m)');
			$this->assertTrue($piece['own'], $piece['name'].' a sa géométrie à elle : la cuisson est partagée par tous les bâtiments du même modèle');
		}

		// Une étoffe tient à son mât, sur l'axe de son pivot : la maquette la fait onduler d'après la distance à cet axe
		foreach(array_filter($pieces, fn($piece) => in_array($piece['name'], ['drapeau', 'fanion1', 'fanion2', 'fanion3'])) as $piece) {
			$this->assertTrue($piece['axis'] < .2, $piece['name'].' a sa géométrie dans le repère de son pivot, où elle touche son axe (à '.$piece['axis'].' m)');
		}

		$this->assertEquals(3, array_column($pieces, 'meshes', 'name')['drapeau'], 'le drapeau a ses trois pièces');

	}

	/**
	 * Aux instants 0, 1,3 et 7 s de l'horloge, chaque pièce a l'angle de la maquette et chaque sommet d'une étoffe sa place,
	 * dans le repère de son pivot. Sous `prefers-reduced-motion`, tout reste à l'instant 0.
	 */
	public function testWindIsTheMockups(): void {

		$wind = $this->run('
			const read = moving => {

				const { places } = create();
				const wind = new TownWind(places.wind, moving);
				const pieces = Object.fromEntries(places.wind.map(piece => [piece.name, piece]));

				// La maquette, `saisons.js`, recopiée : chaque sommet part de sa place au repos, dans le repère du pivot
				const rest = Object.fromEntries(places.wind.map(({ name, meshes }) => [name, meshes.map(mesh => mesh.geometry.attributes.position.array.slice())]));
				const fabric = (origin, amp, T) => {
					const out = origin.slice();
					for(let i = 0; i < origin.length; i += 3) {
						const x = origin[i], hold = Math.min(1, Math.abs(x) / 1.2);
						out[i + 2] = origin[i + 2] + Math.sin(x * 1.7 - T * 6.5 + origin[i + 1] * .8) * amp * hold;
						out[i + 1] = origin[i + 1] + Math.sin(x * 1.1 - T * 4) * amp * .25 * hold;
					}
					return out;
				};
				const amplitudes = { drapeau: .42, fanion1: .2, fanion2: .2, fanion3: .2 };

				const instants = {};

				// L\'instant 1,3 d\'abord : sous `prefers-reduced-motion`, la première image ne doit déjà rien lire de l\'horloge
				for(const seconds of [1.3, 0, 7]) {

					wind.update(seconds);

					const T = moving ? seconds : 0;
					const vertices = Math.max(...Object.entries(amplitudes).flatMap(([name, amp]) => pieces[name].meshes.map((mesh, index) => {
						const wanted = fabric(rest[name][index], amp, T);
						const array = mesh.geometry.attributes.position.array;
						return Math.max(...Array.from(array, (value, at) => Math.abs(value - wanted[at])));
					})));

					instants[seconds] = {
						totem: [pieces.totem.pivot.rotation.y, .45 * T],
						enseigne: [pieces.enseigne.pivot.rotation.z, .14 * Math.sin(T * 2.4)],
						still: [pieces.totem.pivot.rotation.x, pieces.totem.pivot.rotation.z, pieces.enseigne.pivot.rotation.x, pieces.enseigne.pivot.rotation.y],
						vertices,
						moved: pieces.drapeau.meshes.some((mesh, index) => mesh.geometry.attributes.position.array.some((value, at) => value !== rest.drapeau[index][at])),
						normals: pieces.drapeau.meshes.every(mesh => mesh.geometry.attributes.normal.version > 0)
					};

				}

				return { instants };

			};

			emit({ moving: read(true), still: read(false) });
		');

		foreach(['moving' => 'quand la scène bouge', 'still' => 'sous prefers-reduced-motion'] as $mode => $label) {

			foreach($wind[$mode]['instants'] as $seconds => $instant) {
				$this->assertTrue(abs($instant['totem'][0] - $instant['totem'][1]) < 1e-9, $label.', à '.$seconds.' s, le totem a tourné de 0,45 rad par seconde');
				$this->assertTrue(abs($instant['enseigne'][0] - $instant['enseigne'][1]) < 1e-9, $label.', à '.$seconds.' s, l\'enseigne se balance à 0,14 sin(2,4 s)');
				$this->assertEquals([0, 0, 0, 0], $instant['still'], $label.', à '.$seconds.' s, chacune ne tourne que sur son axe');
				$this->assertTrue($instant['vertices'] < 1e-5, $label.', à '.$seconds.' s, chaque sommet du drapeau et des fanions est où la maquette le pose (écart '.$instant['vertices'].' m)');
			}

		}

		$this->assertTrue($wind['moving']['instants']['1.3']['moved'], 'le drapeau ondule');
		$this->assertTrue($wind['moving']['instants']['1.3']['normals'], 'et sa lumière suit ses plis');
		$this->assertEquals($wind['still']['instants'][0], $wind['still']['instants'][7], 'sous prefers-reduced-motion, le vent ne bouge rien après l\'instant 0');

	}

	/**
	 * Joue un scénario sous node avec les fichiers du bourg chargés comme le navigateur les charge, three et la paire du
	 * bourg, et rend ce qu'il émet. Le scénario dispose de `create()`, qui monte les lieux comme `TownScene.draw()`, de
	 * `sceneBuildModel`, de la paire `town` et des classes du bourg.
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
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");
				const { sceneBuildModel } = await import("file://" + directory + "/base/scene/static/js/model.js");

				// `Date` sans argument lirait l\'horloge de la machine : il lève
				const Clockless = class extends Date {
					constructor(...values) {
						if(values.length === 0) {
							throw new Error("Date sans argument dans le vent du bourg");
						}
						super(...values);
					}
					static now() {
						throw new Error("Date.now() dans le vent du bourg");
					}
				};
				const performance = { now() { throw new Error("performance.now() dans le vent du bourg"); } };
				const random = new Proxy(Math, { get: (target, key) => (key === "random") ? () => { throw new Error("Math.random() dans le vent du bourg"); } : target[key] });

				const load = file => readFileSync(directory + "/" + file);
				const bin = load("accounting/town/static/model/models.bin");
				const town = { index: JSON.parse(load("accounting/town/static/model/models.json").toString("utf8")), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };

				const files = ["production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townSeason.js"];
				const source = files.map(file => load(file).toString("utf8")).join("\n");
				const element = () => ({ className: "", set innerHTML(value) {}, firstChild: { textContent: "" }, lastChild: { textContent: "" }, classList: { toggle() {} }, append() {} });
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {}, createElement: element }, console, clearTimeout, matchMedia: () => ({ matches: false }), Date: Clockless, performance, Math: random });
				const { TownWalls, TownScene, TownPlaces, TownRoads, TownWind } = vm.runInContext(source + "\n;({ TownWalls, TownScene, TownPlaces, TownRoads, TownWind })", context);

				// Les lieux tels que `TownScene.draw()` les monte, sur la paire du bourg, avec un plan, tous les lieux bâtis
				const create = () => {
					const addons = { CSS2DObject: class extends THREE.Object3D { constructor(element) { super(); this.element = element; this.center = new THREE.Vector2(); } } };
					const places = new TownPlaces(THREE, addons, slug => sceneBuildModel(THREE, town, slug), () => new THREE.MeshBasicMaterial(), { has: () => false, isQuiet: () => false }, {}, false, TownRoads.getParts({ hasPiles: () => true }, true, false), new TownWalls(THREE, null));
					return { places };
				};

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve le vent du bourg');

	}

}
?>
