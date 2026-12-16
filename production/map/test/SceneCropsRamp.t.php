<?php
namespace map;

/**
 * Les paliers d'ombrage des cultures du plan 3D (`static/js/scene.js`, `MapScene.draw()`), éprouvés sous node tels que le
 * navigateur charge les fichiers. Le plan donne aux cultures une seconde rampe, les quatre mêmes valeurs fondues l'une dans
 * l'autre : les pieds, le feuillage des ligneux et les fruits posés la prennent, la butte et la terre des planches gardent les
 * marches franches du reste de la scène. Un champ monté sans cette rampe (`MapSceneField`, option `gradientMapCrops`) ombre ses
 * cultures par celle qu'il reçoit pour tout le reste : c'est ce qu'attend une scène qui pose le champ tel quel.
 *
 * Aucune écriture, aucune base ouverte : le plan est écrit dans le scénario, le rendu, le document et les textes sont des
 * doublures.
 *
 * Lancement : dev/test package=map file=SceneCropsRamp
 */
class SceneCropsRampTest extends \Test {

	public function testCropsTakeTheBlendedRamp(): void {

		$result = $this->run()['plan'] ?? [];

		$this->assertEquals(['linear', 'linear', 'linear'], $result['crops'] ?? NULL, 'les pieds, le feuillage des ligneux et les fruits posés sont ombrés en paliers fondus');
		$this->assertTrue($result['shared'] ?? NULL, 'les trois matières des cultures partagent une seule rampe');
		$this->assertEquals([150, 192, 228, 255], $result['values'] ?? NULL, 'la rampe fondue porte les quatre valeurs de la rampe franche');

	}

	public function testRidgeAndSoilKeepTheSteps(): void {

		$result = $this->run()['plan'] ?? [];

		$this->assertEquals(['nearest', 'nearest', 'nearest'], $result['ground'] ?? NULL, 'la butte, la terre des planches et la terre sous abri gardent les marches franches');
		$this->assertTrue($result['ridgeIsSoil'] ?? NULL, 'la butte est ombrée par la rampe même de la terre de sa planche');

	}

	public function testBothRampsAreReleased(): void {

		$result = $this->run()['plan'] ?? [];

		$this->assertEquals([TRUE, TRUE], $result['released'] ?? NULL, 'la scène tient les deux rampes parmi ce qu\'elle libère en se fermant');

	}

	public function testFieldWithoutCropsRampKeepsItsOwn(): void {

		$result = $this->run()['field'] ?? [];

		$this->assertEquals([TRUE, TRUE, TRUE, TRUE], $result['same'] ?? NULL, 'sans rampe des cultures, pieds, feuillage, fruits et butte prennent la rampe du champ');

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

				const filter = texture => (texture.magFilter === THREE.LinearFilter && texture.minFilter === THREE.LinearFilter) ? "linear" : (texture.magFilter === THREE.NearestFilter && texture.minFilter === THREE.NearestFilter) ? "nearest" : "autre";

				const container = any();
				container.dataset = { public: "true" };

				const scene = new MapScene(container);
				scene.texts = text;
				scene.draw(socle, plan("open-field"), any(), new Promise(() => {}), null);

				const crops = scene.crops;
				const ramps = [crops.material, crops.leafMaterial, crops.fruitMaterial].map(material => material.gradientMap);

				// Le même champ, monté comme une scène qui ne lui donne qu\'une rampe
				const own = new THREE.DataTexture(new Uint8Array([150, 192, 228, 255]), 4, 1, THREE.RedFormat);
				const field = new MapSceneField({
					socle, plan: plan("open-field"), geometry: scene.geometry, parent: new THREE.Group(), gradientMap: own, wind: { value: 0 },
					soil: scene.materials.soil, soilGreenhouse: scene.materials.soilGreenhouse,
					shelter: () => ({ film: any(), meshes: [], pieces: [], rectangle: null }), arches: any(),
					spacing: 1, diameterLabel: null, changed: () => {}, crew: false
				});

				emit({
					plan: {
						crops: ramps.map(filter),
						shared: ramps.every(ramp => ramp === ramps[0]),
						values: Array.from(ramps[0].image.data),
						ground: [crops.ridgeMaterial, scene.materials.soil, scene.materials.soilGreenhouse].map(material => filter(material.gradientMap)),
						ridgeIsSoil: crops.ridgeMaterial.gradientMap === scene.materials.soil.gradientMap,
						released: [ramps[0], scene.materials.soil.gradientMap].map(ramp => scene.disposables.includes(ramp))
					},
					field: {
						same: [field.crops.material, field.crops.leafMaterial, field.crops.fruitMaterial, field.crops.ridgeMaterial].map(material => material.gradientMap === own)
					}
				});
			})();
		';

		$this->result = \scene\NodeTest::run($this, $script, 'ce test éprouve les paliers d\'ombrage des cultures du plan 3D');

		return $this->result;

	}

}
?>
