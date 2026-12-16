<?php
namespace map;

/**
 * Les abris du plan 3D (`static/js/scene.js`, `MapScene.draw()`), redressés comme ceux du bourg par
 * `ScenePlanGeometry.straighten()` et doublés par `MapSceneField.lining()`, éprouvés sous node tels que le navigateur charge
 * les fichiers. Un jardin sans tracé prend le rectangle de sa zone : six abris de 231 m² déclarés dans une zone de 5 ha
 * posaient six bâches de la zone entière, l'une sur l'autre, qu'on voyait comme une seule bâche géante. Chacun n'a plus de bâche
 * que sur ses planches, et chaque bâche a sa doublure, qu'une ruine ne reprend pas. Un abri déclaré sans planche, que la zone
 * ferait couvrir celles des autres, reste sans bâche, mais garde son nom, et son jardin entier la terre et les fleurs d'un
 * abri. Un abri tracé laissé sans bâche ne prend pas de pancarte de plein champ. Une structure sans abri n'a ni bâche ni
 * doublure.
 *
 * Aucune écriture, aucune base ouverte : les plans sont écrits dans le scénario, le rendu, le document et les textes sont des
 * doublures.
 *
 * Lancement : dev/test package=map file=SceneShelters
 */
class SceneSheltersTest extends \Test {

	public function testSheltersWithoutTraceKeepToTheirBeds(): void {

		$result = $this->run()['sheltered'] ?? [];

		$this->assertEquals(6, count($result['films'] ?? []), 'une bâche par abri');

		foreach($result['films'] ?? [] as $index => $area) {
			$this->assertTrue($area <= 2 * 231, 'la bâche '.$index.' couvre '.$area.' m², pas plus de deux fois les 231 m² déclarés');
		}

		$this->assertEquals(0, $result['overlapping'] ?? NULL, 'aucune bâche n\'en recouvre une autre à plus de la moitié');
		$this->assertEquals(6, $result['linings'] ?? NULL, 'chaque bâche a sa doublure, dans les morceaux de son abri');
		$this->assertEquals(30, $result['beds'] ?? NULL, 'toutes les planches des abris restent montées');

	}

	public function testShelterWithoutFilmKeepsItsName(): void {

		$result = $this->run()['sheltered'] ?? [];

		$this->assertEquals(['Abri 1', 'Abri 2', 'Abri 3', 'Abri 4', 'Abri 5', 'Abri 6', 'Abri 7', 'Abri 8'], $result['names'] ?? NULL, 'les abris 7 et 8, sans planche et donc sans bâche, gardent leur écriteau comme les six autres');
		$this->assertEquals(1, $result['boards'] ?? NULL, 'une seule pancarte, celle de la zone : l\'abri 8, tracé et sans bâche, n\'en prend pas comme un jardin de plein champ');

	}

	public function testBareShelterKeepsItsSoil(): void {

		$result = $this->run()['sheltered']['whole'] ?? [];

		$this->assertEquals(['abri'], $result['soils'] ?? NULL, 'le jardin entier de l\'abri 7, sans bâche, garde la terre ombrée de l\'abri');
		$this->assertTrue($result['bloom'] ?? NULL, 'ses fleurs restent celles d\'un abri');
		$this->assertTrue($result['ruin'] ?? NULL, 'sa ruine garde la terre ombrée');

	}

	public function testRuinLeavesTheLiningOut(): void {

		$result = $this->run()['sheltered'] ?? [];

		$this->assertEquals([1, 1, 1, 1, 1, 1], $result['ruins'] ?? NULL, 'la ruine d\'un abri ne reprend que sa bâche, sans sa doublure');

	}

	public function testStructureWithoutShelterHasNoFilm(): void {

		$result = $this->run()['open'] ?? [];

		$this->assertEquals([], $result['films'] ?? NULL, 'aucune bâche');
		$this->assertEquals(0, $result['linings'] ?? NULL, 'aucune doublure');
		$this->assertEquals(30, $result['beds'] ?? NULL, 'les planches restent montées');

	}

	private ?array $result = NULL;

	private function run(): array {

		if($this->result !== NULL) {
			return $this->result;
		}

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
				for(const name of ["geometry", "species", "stage", "crop", "fruit", "figure", "building"]) {
					modules[name] = await import("file://" + js + name + ".js");
				}

				const read = file => readFileSync(directory + "/" + file);
				const json = file => JSON.parse(read(file).toString("utf8"));

				// Ce que la page tient hors du champ (rendu, contrôles, document, observateurs) répond à tout sans rien faire
				const any = () => new Proxy(function() {}, {
					get: (target, key) => (key === Symbol.toPrimitive) ? () => 0 : (key === Symbol.iterator) ? function* () {} : (key === "then") ? undefined : (key in target) ? target[key] : (target[key] = any()),
					set: (target, key, value) => { target[key] = value; return true; },
					apply: () => any(),
					construct: () => any()
				});

				const files = ["base/scene/static/js/loader.js", "base/scene/static/js/plan.js", "base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "production/map/static/js/sceneLayer.js", "production/map/static/js/sceneMore.js", "production/map/static/js/sceneRecord.js", "production/map/static/js/sceneDecor.js", "production/map/static/js/sceneDecorDefault.js", "production/map/static/js/sceneFauna.js", "production/map/static/js/sceneHedgehog.js", "production/map/static/js/sceneLimits.js"];
				const source = files.map(file => read(file).toString("utf8")).join("\n");
				const media = () => ({ matches: false, addEventListener: () => {} });
				const context = vm.createContext({ window: { devicePixelRatio: 1, addEventListener: () => {}, removeEventListener: () => {}, matchMedia: media }, document: any(), console, clearTimeout, setTimeout, requestAnimationFrame: () => 0, cancelAnimationFrame: () => {}, matchMedia: media, getComputedStyle: () => ({ getPropertyValue: () => "#ffffff" }), ResizeObserver: any(), IntersectionObserver: any(), localStorage: { getItem: () => null, setItem: () => {} }, SceneScroll: any(), SceneSwap: any(), SceneSpeed: any(), SceneDropdown: any(), Intl, location: { search: "" }, URLSearchParams, structuredClone, performance });
				const { MapScene, MapSceneField, SceneLoader, ScenePlanGeometry: G } = vm.runInContext(source + "\n;({ MapScene, MapSceneField, SceneLoader, ScenePlanGeometry })", context);

				const bin = read("base/scene/static/model/models.bin");
				const baked = { index: json("base/scene/static/model/models.json"), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };
				const catalog = { species: json("base/scene/model/species.json"), alias: json("base/scene/model/alias.json") };
				const CSS2DObject = class extends THREE.Object3D { constructor(element) { super(); this.element = element; this.center = new THREE.Vector2(); } };
				const socle = SceneLoader.create({ three: { THREE: { ...THREE, WebGLRenderer: any() }, addons: { mergeGeometries: utils.mergeGeometries, mergeVertices: utils.mergeVertices, toCreasedNormals: utils.toCreasedNormals, CSS2DObject, CSS2DRenderer: any(), MapControls: any() }, sceneBuildModel }, modules, baked, catalog }, ["species.get", "species.woody", "crop.models", "crop.layout", "crop.scatter", "crop.material", "crop.pool", "crop.tint", "crop.ridge", "crop.ridgeGeometry", "crop.placeRidges", "fruit.shapes", "fruit.material", "fruit.place", "fruit.harvestedWhole", "fruit.underground", "stage.timeline", "stage.at", "stage.monday", "stage.week", "figure.prop", "figure.assemble", "figure.hold", "figure.pose", "figure.face"]);

				// Un texte de la page qui se lit comme une chaine à toute profondeur
				const text = new Proxy(new String("{week}"), { get: (target, key) => (key in target) ? ((typeof target[key] === "function") ? target[key].bind(target) : target[key]) : text });

				// Une zone de 200 m sur 250, six jardins de 231 m² déclarés sans tracé, de cinq planches de 30 m chacun, et un septième
				// sans planche, que le rectangle de sa zone ferait couvrir celles des six autres. Le huitième, sans planche lui aussi, est
				// tracé sur presque toute la zone. Le septième porte un jardin entier (`plotFill`), planté de la même tomate
				const plan = mode => {
					const [lng0, lat0] = [-1.42, 47.245];
					const kx = 111320 * Math.cos(lat0 * Math.PI / 180);
					const ky = 110540;
					const at = (x, n) => [lng0 + x / kx, lat0 + n / ky];
					const gardens = Array.from({ length: 6 }, (_, index) => index + 1);
					const plots = [...gardens, 7, 8];
					const traces = { 8: [at(-90, -115), at(90, -115), at(90, 115), at(-90, 115), at(-90, -115)] };
					const beds = gardens.flatMap(plot => Array.from({ length: 5 }, (_, index) => ({ id: plot * 10 + index, name: String(index + 1), plot, zoneFill: false, plotFill: false, length: 30, width: 80, alleyWidth: 40 })));
					return {
						version: 2, structure: 1, name: "La ferme", season: 2026, center: [lng0, lat0],
						zones: [{ id: 1, name: "La serre", area: 50000, coordinates: [at(-100, -125), at(100, -125), at(100, 125), at(-100, 125), at(-100, -125)] }],
						plots: plots.map(id => ({ id, name: "Abri " + id, zone: 1, zoneFill: false, mode, decorGreenhouse: "straight", length: null, width: null, area: 231, coordinates: traces[id] ?? null })),
						beds: [...beds, { id: 70, name: "1", plot: 7, zoneFill: false, plotFill: true, length: null, width: null, alleyWidth: null }], bedsDrawn: [], layers: [], decor: [], buildings: [], objects: [], decorAdopted: true, decorReach: null,
						terrain: { grass: "tender", soil: "loam", meadow: "mixed" },
						places: [{ id: 1, bed: 10, series: 1, length: 30, area: 24 }, { id: 2, bed: 70, series: 1, length: null, area: 200 }],
						series: [{ id: 1, name: "Tomate", season: 2026, area: 24, cycle: "annual", status: "open", start: "2026-04-13", stop: "2026-09-27", cultivations: [{ id: 1, fqn: "tomate", plant: "Tomate", color: "#e42e13", varieties: [], startAction: "planting", harvested: null, unit: "kg", weights: [], harvestWeeks: [], harvestWeeksExpected: ["2026-W30"], harvestDone: false }] }],
						actions: [],
						columns: { tasks: ["id", "series", "cultivation", "action", "plannedWeek", "doneWeek", "doneDate", "done", "harvest", "harvestUnit"], harvests: ["date", "series", "cultivation", "quantity", "unit"], crew: ["date", "members"] },
						tasks: [], harvests: [], crew: [], team: [], relief: null
					};
				};

				const draw = mode => {

					const container = any();
					container.dataset = { public: "true" };

					const scene = new MapScene(container);
					scene.texts = text;
					scene.draw(socle, plan(mode), any(), new Promise(() => {}), null);

					const shelters = scene.films.shelters;
					const rectangles = shelters.map(held => held.rectangle);
					const overlapping = rectangles.filter((rectangle, index) => rectangles.some((other, at) => at !== index && G.areaIn(G.prototype.corners(rectangle), other) > .5 * rectangle.length * rectangle.width)).length;

					// Le jardin entier de l\'abri 7 un jour où la tomate est en place, sa terre et ses fleurs, et la terre de sa ruine
					const whole = scene.crops.beds.get(70);
					scene.crops.render("2026-07-01", null, null, false);

					return {
						films: rectangles.map(rectangle => Math.round(rectangle.length * rectangle.width)),
						overlapping,
						linings: shelters.filter(held => held.pieces.filter(piece => piece.isMesh && piece.material === scene.field.liningMaterial).length === 1).length,
						names: scene.plotLabels.map(label => label.element.textContent).sort(),
						ruins: shelters.map(held => scene.shelterRuin(held).parts().length),
						boards: scene.boards.boards.length,
						beds: scene.geometry.beds.length,
						whole: {
							soils: scene.crops.soilMeshes.map(mesh => (mesh.material === scene.crops.soil.greenhouse) ? "abri" : "air"),
							bloom: scene.crops.blooms.get(2)?.greenhouse ?? null,
							ruin: (grounds => grounds.length > 0 && grounds.every(part => part.color.equals(scene.ruinSoil(scene.materials.soilGreenhouse, null))))(scene.wholeRuin(plan(mode), whole).parts().filter(part => part.ground === true))
						}
					};

				};

				emit({ sheltered: draw("greenhouse"), open: draw("open-field") });
			})();
		';

		$this->result = \scene\NodeTest::run($this, $script, 'ce test éprouve les abris du plan 3D');

		return $this->result;

	}

}
?>
