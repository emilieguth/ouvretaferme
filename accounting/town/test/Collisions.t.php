<?php
namespace town;

/**
 * Le relevé des interpénétrations du bourg : deux solides qui entrent l'un dans l'autre de plus de `DEPTH`, sur tout
 * l'exercice, image après image. Joué sous node sur les fichiers servis, le bourg monté par `TownScene.draw()` sur un
 * exercice écrit ici, en mémoire : douze zones éparses aux planches récoltées en relais, un achat et un équipement rapportés
 * par le tracteur, une palette de chaque forme, des ventes et des flux tous les mois.
 *
 * Chaque maillage, et chaque instance d'un maillage instancié, est suivi sur ses sommets réels et les centres de ses
 * faces, découpé en composantes connexes. Une composante fermée a un dedans : convexe, la profondeur d'un point est sa
 * distance au plus proche de ses plans, sinon le point est dedans à parité d'un rayon et sa profondeur est sa distance à
 * la plus proche de ses faces. Une surface ouverte ou plate n'a pas de dedans, et ne compte que comme invitée. Le sol, les
 * cultures et les allées du champ, où l'on marche, les nuages, les rubans, les lumières, les étiquettes et les cibles de
 * clic ne se heurtent pas. Deux pièces de monnaie entre elles, deux objets du décor fixe entre eux et deux parts d'un
 * même objet ne forment pas de paire.
 *
 * Le test juge le détecteur, sur un étalon et sur ce qu'il a suivi, puis une par une les familles déjà corrigées : les
 * pousseurs et leurs brouettes entre eux, cour et postes compris, la caisse et la palette contre la remorque, la fumée
 * contre le tracteur et les pièces qui roulent contre chaque véhicule. Les autres paires attendent leur lot.
 *
 * Le même relevé se joue en lecture à x1,5 et à x2, où les mobiles gardent leur allure de x1 sur des mois choisis
 * (`TownPlayed`) et ne se croisent donc pas aux instants de x1. Ces familles y tiennent aussi, et toute paire que x1 n'a
 * pas doit être de celles que `ADMITTED` nomme.
 *
 * Lancement : dev/test package=town file=Collisions
 */
class CollisionsTest extends \Test {

	// Le pas du relevé en secondes de scène, et la profondeur en mètres en deçà de laquelle deux solides se frôlent
	const STEP = .05;
	const DEPTH = .02;

	// Les paires qu'une vitesse ajoute à x1, admises le 2026-11-02 : un croisement bref, sans personne. Au-delà de ces bornes, en
	// mètres et en secondes, le croisement se verrait
	const ADMITTED = [
		'1.5' => [],
		'2' => []
	];
	const ADMITTED_DEPTH = .25;
	const ADMITTED_LENGTH = .25;

	private static array $results = [];

	private function read(float $factor): array {

		$key = (string)$factor;

		if(isset(self::$results[$key]) === FALSE) {

			self::$results[$key] = \scene\NodeTest::run($this, strtr(self::SCRIPT, [
				'__DIRECTORY__' => json_encode(LIME_DIRECTORY),
				'__BALANCES__' => json_encode(TownSetting::BALANCES),
				'__STEP__' => json_encode(self::STEP),
				'__DEPTH__' => json_encode(self::DEPTH),
				'__FACTOR__' => json_encode($factor)
			]), 'ce test relève les interpénétrations du bourg');

		}

		return self::$results[$key];

	}

	public function testSynthetic(): void {

		$result = $this->read(1);

		if($this->assertDecorPresent($result !== [], 'le plan synthétique se joue sous node') === FALSE) {
			return;
		}

		$this->assertTrue(abs($result['calibration']['overlap'] - .1) < .005, 'deux cubes recouverts de 10 cm se lisent à 10 cm, et non à '.$result['calibration']['overlap']);
		$this->assertEquals(0, $result['calibration']['apart'], 'deux cubes à 1 cm l\'un de l\'autre ne se recouvrent pas');
		$this->assertTrue($result['end'] >= $result['months'] * $result['month'] - .001, 'l\'exercice se joue sur ses '.$result['months'].' mois, et non sur '.$result['end'].' s');

		$missing = array_diff(['barrowFirst', 'barrowSecond', 'barrowThird', 'barrowFourth'], $result['people']);
		$this->assertEquals([], $missing, 'les pousseurs sont suivis sous leur rôle');

		// Ce que les familles jugent doit s'être produit, sans quoi leur silence ne prouve rien
		$this->assertTrue(min(array_column($result['pushers'], 'hauls')) >= 1, 'chaque pousseur fait un aller, et non '.json_encode(array_column($result['pushers'], 'hauls')));
		$this->assertTrue($result['cargo']['pallet'] > 0, 'le tracteur rapporte une palette');
		$this->assertTrue($result['cargo']['equipment'] > 0, 'le tracteur rapporte un équipement');
		$this->assertTrue($result['coins'] > 0, 'des pièces roulent');

		$strays = array_filter($result['pairs'], fn(array $pair) => in_array($pair['family'], ['personnes', 'brouettes', 'véhicules', 'reste', 'pièces'], TRUE) === FALSE or $pair['depth'] <= self::DEPTH);
		$this->assertEquals([], array_values($strays), 'chaque paire du relevé a sa famille et dépasse '.self::DEPTH.' m');

		$this->assertFamilies($result);

	}

	/**
	 * À x1,5 et à x2, rien ne rouvre ce que x1 a fermé. Une paire que x1 n'a pas est nommée dans `ADMITTED`, et reste un croisement
	 * bref : une paire neuve est un contact à regarder, pas une ligne à ajouter.
	 */
	public function testFaster(): void {

		$reference = $this->getPairs($this->read(1));

		foreach(['1.5', '2'] as $factor) {

			$result = $this->read((float)$factor);

			if($this->assertDecorPresent($result !== [], 'le plan synthétique se joue à x'.$factor) === FALSE) {
				return;
			}

			$this->assertTrue($result['moved'] > 0 and $result['apart'] > 0, 'à x'.$factor.', la lecture quitte les instants de x1, sur '.$result['apart'].' images');
			$this->assertFamilies($result);

			$pairs = array_diff_key($this->getPairs($result), $reference);
			$admitted = self::ADMITTED[$factor];

			$this->assertEquals([], array_values(array_diff(array_keys($pairs), $admitted)), 'à x'.$factor.', aucune paire que x1 n\'a pas, sauf celles que `ADMITTED` nomme');

			foreach(array_intersect_key($pairs, array_flip($admitted)) as $name => ['depth' => $depth, 'length' => $length]) {
				$this->assertTrue($depth <= self::ADMITTED_DEPTH, 'à x'.$factor.', '.$name.' reste sous '.self::ADMITTED_DEPTH.' m, et non '.$depth);
				$this->assertTrue($length <= self::ADMITTED_LENGTH, 'à x'.$factor.', '.$name.' dure au plus '.self::ADMITTED_LENGTH.' s, et non '.$length);
			}

		}

	}

	/**
	 * Les paires du relevé qui bougent, sous un nom qu'aucun rang d'instance ne change, avec leur plus grande profondeur et leur
	 * plus long recouvrement.
	 */
	private function getPairs(array $result): array {

		$pairs = [];

		foreach($result['pairs'] as ['a' => $a, 'b' => $b, 'depth' => $depth, 'spans' => $spans, 'moving' => $moving]) {

			if($moving === FALSE) {
				continue;
			}

			$labels = array_map(fn(array $side) => preg_replace('/\[\d+\]|#\d+/', '', $side['label']), [$a, $b]);
			sort($labels);

			$name = implode(' contre ', $labels);
			$length = max(array_map(fn(array $span) => $span[1] - $span[0], $spans));

			$pairs[$name] = ['depth' => max($depth, $pairs[$name]['depth'] ?? 0), 'length' => max($length, $pairs[$name]['length'] ?? 0)];

		}

		return $pairs;

	}

	/**
	 * Les familles déjà corrigées : aucune de leurs paires dans ce relevé.
	 */
	private function assertFamilies(array $result): void {

		$pusher = '/barrow(First|Second|Third|Fourth)/';
		$crate = '/^chargement:(caisse|crate|\?)/';
		$pallet = '/^chargement:(palette|carton|sac|pneu|jerrican|drum)/';

		$this->assertNoPair($result, 'aucun pousseur n\'entre dans un autre ni dans sa brouette (TownPeople.loop(), accounting/town/static/js/townPeople.js)', fn(array $labels) => count(preg_grep($pusher, $labels)) === 2);
		$this->assertNoPair($result, 'la caisse ne traverse pas la remorque', fn(array $labels) => preg_grep($crate, $labels) !== [] and in_array('tractor:remorque', $labels, TRUE));
		$this->assertNoPair($result, 'la palette et ce qu\'elle porte ne traversent pas la remorque', fn(array $labels) => preg_grep($pallet, $labels) !== [] and in_array('tractor:remorque', $labels, TRUE));
		$this->assertNoPair($result, 'la fumée du pot n\'entre pas dans le tracteur', fn(array $labels) => preg_grep('/^fumée/', $labels) !== [] and preg_grep('/^tractor:/', $labels) !== []);

		$coin = fn(array $labels) => preg_grep('/^coins:/', $labels) !== [];

		$this->assertNoPair($result, 'une pièce n\'entre pas dans le tracteur', fn(array $labels) => $coin($labels) and in_array('tractor:tracteur', $labels, TRUE));
		$this->assertNoPair($result, 'une pièce n\'entre pas dans la remorque', fn(array $labels) => $coin($labels) and in_array('tractor:remorque', $labels, TRUE));
		$this->assertNoPair($result, 'une pièce n\'entre pas dans la caisse', fn(array $labels) => $coin($labels) and preg_grep($crate, $labels) !== []);
		$this->assertNoPair($result, 'une pièce n\'entre pas dans la camionnette', fn(array $labels) => $coin($labels) and preg_grep('/^van:/', $labels) !== []);
		$this->assertNoPair($result, 'une pièce n\'entre pas dans le camion', fn(array $labels) => $coin($labels) and preg_grep('/^truck:/', $labels) !== []);

	}

	/**
	 * Aucune paire du relevé dont les deux noms répondent à `$isFamily`.
	 */
	private function assertNoPair(array $result, string $message, \Closure $isFamily): void {

		$pairs = array_filter($result['pairs'], fn(array $pair) => $isFamily([$pair['a']['label'], $pair['b']['label']]));

		$this->assertEquals([], array_map(fn(array $pair) => $pair['a']['label'].' contre '.$pair['b']['label'].' à t '.$pair['time'].' s, '.round(100 * $pair['depth'], 1).' cm', array_values($pairs)), $message);

	}

	private const SCRIPT = <<<'JS'
const directory = __DIRECTORY__;

require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

(async () => {
	const { readFileSync } = await import("node:fs");
	const vm = await import("node:vm");
	const lib = directory + "/base/scene/static/lib/";
	const js = directory + "/base/scene/static/js/";
	const THREE = await import("file://" + lib + "three-0.170.0.module.min.js");
	const utils = await import("file://" + lib + "three-0.170.0.BufferGeometryUtils.js");
	const { sceneBuildModel: buildModel } = await import("file://" + js + "model.js");
	// Chaque géométrie cuite garde le nom de son modèle, que le relevé écrit
	const sceneBuildModel = (THREE, pair, slug, ...rest) => {
		const model = buildModel(THREE, pair, slug, ...rest);
		for(const part of model.parts ?? []) {
			if(part.geometry) {
				part.geometry.userData.slug ??= slug;
			}
		}
		return model;
	};
	const stage = await import("file://" + js + "stage.js");
	const modules = {};
	for(const name of ["geometry", "species", "stage", "crop", "fruit", "figure", "building"]) {
		modules[name] = await import("file://" + js + name + ".js");
	}
	const read = file => readFileSync(directory + "/" + file);
	const json = file => JSON.parse(read(file).toString("utf8"));
	const pair = folder => {
		const bin = read(folder + "/models.bin");
		return { index: JSON.parse(read(folder + "/models.json").toString("utf8")), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };
	};
	const common = pair("base/scene/static/model");
	const town = pair("accounting/town/static/model");
	const addons = { mergeGeometries: utils.mergeGeometries, mergeVertices: utils.mergeVertices, toCreasedNormals: utils.toCreasedNormals };
	const any = () => new Proxy(function() {}, {
		get: (target, key) => (key === Symbol.toPrimitive) ? () => 0 : (key in target) ? target[key] : (target[key] = any()),
		set: (target, key, value) => { target[key] = value; return true; },
		apply: () => any(),
		construct: () => any()
	});
	const files = ["framework/util/static/js/number.js", "base/scene/static/js/loader.js", "base/scene/static/js/fullscreen.js", "base/scene/static/js/plan.js", "base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "production/map/static/js/sceneLayer.js", "production/map/static/js/sceneDecor.js", "production/map/static/js/sceneDecorDefault.js", "production/map/static/js/sceneFauna.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townLedger.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townSeason.js", "accounting/town/static/js/townAnimals.js", "accounting/town/static/js/townSky.js", "accounting/town/static/js/townDecor.js", "accounting/town/static/js/townPhoto.js", "accounting/town/static/js/townTrees.js", "accounting/town/static/js/townConvoys.js", "accounting/town/static/js/townBubbles.js", "accounting/town/static/js/townSheet.js"];
	const source = files.map(file => read(file).toString("utf8")).join("\n");
	const context = vm.createContext({ window: { devicePixelRatio: 1, scrollY: 0 }, document: { addEventListener: () => {}, documentElement: { lang: "fr" }, createElement: () => any() }, console, clearTimeout, setTimeout, matchMedia: () => ({ matches: false }), getComputedStyle: () => ({ getPropertyValue: () => "10px" }), ResizeObserver: any(), SceneScroll: any(), SceneSwap: any(), SceneSpeed: class { factor = 1; }, AbortController, Intl, location: { search: "" }, URLSearchParams, structuredClone });
	const { SceneLoader, SceneCrew, TownScene, TownQuay, TownVehicles, TownPeople } = vm.runInContext(source + "\n;({ SceneLoader, SceneCrew, TownScene, TownQuay, TownVehicles, TownPeople })", context);

	// Douze zones éparses, chacune une planche, et quatre séries qui se relaient sur les planches de trois zones : les
	// pousseurs se croisent sur la route, dans les allées et dans la cour. Un équipement chaque mois, et des flux dans les
	// proportions d'un exercice réel, surtout les ventes
	const months = Array.from({ length: 12 }, (_, month) => "2025-" + String(month + 1).padStart(2, "0"));
	const flow = () => months.map((_, month) => 1000 + 500 * month);
	const none = () => months.map(() => 0);
	const both = account => ({ account, label: account, in: flow(), out: flow() });
	const sold = () => ({ total: flow(), top: [{ name: "Tomate", fqn: "tomate", color: "#c0392b", months: flow() }], others: { count: 0, months: none() }, none: none() });
	const plan = () => {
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
		const spans = [[1, 12], [13, 24], [25, 36], [37, 47]];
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
	const payload = {
		version: 2,
		structure: 1,
		financialYear: { id: 1, start: "2025-01-01", end: "2025-12-31", months },
		treasury: { opening: 50000, in: flow().map(amount => 10 * amount), out: flow().map(amount => 8 * amount), balance: months.map(() => 50000), weeks: [], lowest: { date: "2025-01-10", balance: 100 } },
		places: {
			customers: [{ ...both("70100000"), in: flow().map(amount => 6 * amount) }],
			// Des achats bas pour la durée de ce test : `Vehicles::testFullPalletStaysOutOfTheTrailerWhileHeld` tient la palette pleine
			suppliers: Object.keys(TownQuay.FAMILIES).map((family, index) => ({ ...both("6010000" + index), in: none(), out: flow().map(amount => amount / 16), family })),
			investments: [{ ...both("21820000"), out: flow().map(amount => 3 * amount) }],
			associates: [both("45500000")],
			// De la TVA versée qui roule sur la rue du sud quand la camionnette y part, un mois sur quatre
			state: [{ ...both("44566000"), out: months.map((_, month) => (month % 4 === 2) ? 40000 : 0) }],
			staff: [both("64100000")],
			other: [both("75800000")]
		},
		result: { income: flow(), expense: flow() },
		balances: Object.fromEntries(__BALANCES__.map(root => [root, { opening: 0, months: none() }])),
		assets: months.map((_, month) => ({ month, label: "Matériel de transport", value: 9000, equipment: true })),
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
	const CSS2DObject = class extends THREE.Object3D { constructor(element) { super(); this.element = element; } };
	scene.draw({ THREE: { ...THREE, WebGLRenderer: any() }, addons: { ...addons, MapControls: class { constructor(object) { this.object = object; this.target = new THREE.Vector3(); } update() {} addEventListener() {} getDistance() { return this.object.position.distanceTo(this.target); } }, CSS2DObject, CSS2DRenderer: any() }, sceneBuildModel }, town, any(), stage);
	scene.sheets.has = () => false;

	const catalog = { species: json("base/scene/model/species.json"), alias: json("base/scene/model/alias.json") };
	const shared = { three: { THREE, addons, sceneBuildModel }, modules, baked: common, catalog, choices: json("base/scene/static/building/choices.json") };
	SceneLoader.loadBake = (target, name) => Promise.resolve(name === "town" ? town : common);
	SceneLoader.loadFigure = () => Promise.resolve({ geometry: modules.geometry, figure: modules.figure });
	SceneLoader.loadCrop = (target, names) => Promise.resolve(SceneLoader.create(shared, names));
	SceneCrew.prepare = () => Promise.resolve(null);
	// Le montage de la page, sans écran : le tracé du vol et les calques lisent le DOM, et le semis lit le sentier de la
	// saison, que la première image pose
	scene.loaded = true;
	scene.play(false);
	scene.traceFlight = () => {};
	scene.readOverlays = () => {};
	scene.time = 0;
	scene.frame(1000);
	scene.park();
	scene.populate();
	scene.dig();
	scene.sow();
	scene.grow();
	await new Promise(resolve => setTimeout(resolve, 50));
	scene.loaded = true;
	scene.play(false);
	scene.traceFlight = () => {};

	// Ce qui ne se voit qu'à l'écran et ne déplace aucun solide : les bulles, l'étoile, le retour des nuages, le survol
	// et la caméra. Les sauter ramène une image à quelques dizaines de millisecondes
	scene.spread = () => [];
	scene.bubbles.update = () => [];
	scene.star.update = () => {};
	scene.season.bringBack = () => {};
	scene.hover = () => {};
	scene.followCamera = () => {};
	const STEP = __STEP__;
	const DEPTH = __DEPTH__;
	const FACTOR = __FACTOR__;

	// Les noms des racines, lus sur la scène
	const names = new Map();
	for(const [key, value] of Object.entries(scene)) {
		if(value && typeof value === "object") {
			if(value.isObject3D && names.has(value) === false) names.set(value, key);
			for(const [sub, inner] of Object.entries(value)) {
				if(inner && inner.isObject3D && names.has(inner) === false) names.set(inner, key + "." + sub);
			}
		}
	}

	// Qui est qui : les gens par rôle, leur brouette et ce qu'ils portent, les véhicules par clé et modèle
	const tags = new Map();
	for(const [role, figure] of Object.entries(scene.people.figures)) {
		const slug = scene.people.people[role].slug;
		tags.set(figure.body.root, { label: "personne " + role + " (" + slug + ")", owner: "p:" + role, kind: "personne", role });
		if(figure.barrow) tags.set(figure.barrow, { label: "brouette de " + role, owner: "p:" + role, kind: "brouette", role });
		for(const [name, value] of [["porté", figure.held], ["chargement", figure.load]]) {
			const objects = [value, value?.mesh, value?.root, value?.group, ...(Array.isArray(value) ? value : [])].filter(object => object && object.isObject3D);
			objects.forEach(object => tags.set(object, { label: name + " de " + role, owner: "p:" + role, kind: "porté", role }));
		}
	}
	for(const [key, groups] of Object.entries(scene.vehicles.groups)) {
		groups.forEach((group, index) => tags.set(group, { label: key + ":" + scene.vehicles.vehicles[key].models[index], owner: "v:" + key, kind: "véhicule" }));
	}
	if(scene.vehicles.garage) tags.set(scene.vehicles.garage, { label: "garage", owner: "garage", kind: "décor" });

	// Les bouffées de fumée, du barbecue et du pot du tracteur : vues de près, une bouffée grise qui traverse le toit de la
	// cabine se lit comme une tête
	tags.set(scene.decor.puffs, { label: "fumée", owner: "fumée", kind: "fumée" });
	scene.places.targets.children.forEach(group => tags.set(group, { label: "lieu " + (group.userData.place ?? "?"), owner: "place:" + (group.userData.place ?? group.uuid), kind: "bâtiment" }));
	if(scene.field?.hangar) tags.set(scene.field.hangar, { label: "hangar du champ", owner: "hangar", kind: "hangar" });

	// Ce qui ne se heurte pas : le sol, les rubans d'information, les lumières, les étiquettes, le ciel
	const ignored = new Set(["grass", "hoverVeil", "star.mesh", "lightning.root", "fireworks.root", "curve.root", "treasuryCurve.root", "balloon.root"]);
	const rootOf = object => { while(object.parent && object.parent !== scene.scene) object = object.parent; return object; };

	const slugMemo = new Map();
	const slugsOf = node => {
		if(slugMemo.has(node)) return slugMemo.get(node);
		const set = new Set();
		// Une pièce sans modèle, comme le couvercle de la caisse, ne sépare pas l'objet qui la porte de son modèle
		node.traverse(object => { if(object.isMesh && object.geometry.userData.slug !== undefined) set.add(object.geometry.userData.slug); });
		slugMemo.set(node, set);
		return set;
	};
	const tagOf = (object, mesh) => {
		for(let cursor = object; cursor && cursor !== scene.scene; cursor = cursor.parent) {
			if(tags.has(cursor)) {
				return tags.get(cursor);
			}
		}
		const root = rootOf(object);
		const name = (names.get(root) ?? "?").replace(/\.root$/, "");
		const slug = mesh.geometry.userData.slug;
		// L'objet est le plus haut parent dont tous les maillages viennent du même modèle ; sans modèle, le premier niveau
		// sous la racine
		let owner = object;
		if(slug !== undefined) {
			while(owner !== root && owner.parent !== root && slugsOf(owner.parent).size === 1) owner = owner.parent;
		} else {
			while(owner !== root && owner.parent !== root) owner = owner.parent;
		}
		const index = owner.parent.children.indexOf(owner);
		// Ce que les véhicules portent hors de leurs propres modèles : la palette, la caisse de l'équipement et son
		// contenu, chacun à part pour que l'un puisse se heurter à l'autre
		const kind = (name === "vehicles") ? "chargement" : name;
		return { label: ((name === "vehicles") ? "chargement" : name) + ":" + (slug ?? "?") + "#" + index + (mesh.name ? "/" + mesh.name : ""), owner: owner.uuid, kind, slug: slug ?? null };
	};

	// Les composantes connexes d'une géométrie, en son repère : sommets, centres des faces, plans orientés vers le dehors
	const cache = new Map();
	const componentsOf = geometry => {
		if(cache.has(geometry)) return cache.get(geometry);
		const position = geometry.attributes.position;
		const index = geometry.index ? geometry.index.array : null;
		const count = index ? index.length : position.count;
		const ids = new Map();
		const points = [];
		const merged = new Int32Array(position.count);
		for(let i = 0; i < position.count; i++) {
			const x = position.getX(i), y = position.getY(i), z = position.getZ(i);
			const key = Math.round(x * 1e4) + "," + Math.round(y * 1e4) + "," + Math.round(z * 1e4);
			if(ids.has(key) === false) { ids.set(key, points.length); points.push([x, y, z]); }
			merged[i] = ids.get(key);
		}
		const parent = Array.from(points, (_, i) => i);
		const find = i => { while(parent[i] !== i) { parent[i] = parent[parent[i]]; i = parent[i]; } return i; };
		const triangles = [];
		for(let t = 0; t + 2 < count; t += 3) {
			const [a, b, c] = [0, 1, 2].map(k => merged[index ? index[t + k] : t + k]);
			if(a === b || b === c || a === c) continue;
			triangles.push([a, b, c]);
			parent[find(a)] = find(b);
			parent[find(b)] = find(c);
		}
		const groups = new Map();
		for(const triangle of triangles) {
			const root = find(triangle[0]);
			if(groups.has(root) === false) groups.set(root, []);
			groups.get(root).push(triangle);
		}
		const components = [];
		for(const group of groups.values()) {
			const vertices = [...new Set(group.flat())];
			const center = [0, 1, 2].map(axis => vertices.reduce((sum, v) => sum + points[v][axis], 0) / vertices.length);
			const size = Math.max(...[0, 1, 2].map(axis => Math.max(...vertices.map(v => points[v][axis])) - Math.min(...vertices.map(v => points[v][axis]))));
			const planes = [];
			const seen = new Set();
			for(const [a, b, c] of group) {
				const [pa, pb, pc] = [points[a], points[b], points[c]];
				const u = [pb[0] - pa[0], pb[1] - pa[1], pb[2] - pa[2]];
				const v = [pc[0] - pa[0], pc[1] - pa[1], pc[2] - pa[2]];
				let n = [u[1] * v[2] - u[2] * v[1], u[2] * v[0] - u[0] * v[2], u[0] * v[1] - u[1] * v[0]];
				const length = Math.hypot(...n);
				if(length < 1e-12) continue;
				n = n.map(value => value / length);
				let d = n[0] * pa[0] + n[1] * pa[1] + n[2] * pa[2];
				if(n[0] * center[0] + n[1] * center[1] + n[2] * center[2] - d > 0) { n = n.map(value => -value); d = -d; }
				const key = n.map(value => Math.round(value * 1e3)).join(",") + "," + Math.round(d * 1e3);
				if(seen.has(key)) continue;
				seen.add(key);
				planes.push([...n, d, pa]);
			}
			const tolerance = 1e-3 * size + 1e-5;
			const convex = vertices.every(v => planes.every(([nx, ny, nz, d]) => nx * points[v][0] + ny * points[v][1] + nz * points[v][2] - d <= tolerance));
			// Un dedans ne se lit que sur une surface fermée, chaque arête bordant deux faces ; plate, ouverte ou sans
			// épaisseur, elle n'en a pas
			const edges = new Map();
			for(const [a, b, c] of group) {
				for(const [u, v] of [[a, b], [b, c], [c, a]]) {
					const key = u < v ? u + "," + v : v + "," + u;
					edges.set(key, (edges.get(key) ?? 0) + 1);
				}
			}
			const closed = [...edges.values()].every(count => count === 2);
			const flat = planes.length < 4 || closed === false;
			const samples = [...vertices.map(v => points[v]), ...group.map(([a, b, c]) => [0, 1, 2].map(axis => (points[a][axis] + points[b][axis] + points[c][axis]) / 3))];
			components.push({ samples, planes, convex, flat, closed, triangles: group.map(triangle => triangle.map(v => points[v])), size });
		}
		cache.set(geometry, components);
		return components;
	};

	// Les objets à suivre : chaque maillage, chaque instance
	const shapes = new Map();
	// Le mois sans pièce à livrer, ou sans personne pour la porter, le camion roule à vide et ne monte pas de palette
	const loads = (scene.vehicles.pallet === null) ? [] : scene.vehicles.pallet.userData.loads;
	loads.forEach(({ meshes }, index) => meshes.forEach(mesh => shapes.set(mesh, TownVehicles.SHAPES[index].model ?? TownVehicles.SHAPES[index].simple)));
	const isUnder = (object, ancestor) => { for(let cursor = object; cursor; cursor = cursor.parent) { if(cursor === ancestor) return true; } return false; };
	const isShown = object => { for(let cursor = object; cursor; cursor = cursor.parent) { if(cursor.visible === false) return false; } return true; };
	const items = [];
	scene.scene.updateMatrixWorld(true);
	const collect = () => {
		slugMemo.clear();
		const known = new Set(items.map(item => item.key));
		scene.scene.traverse(object => {
			if(object.isMesh !== true || object.geometry?.attributes?.position === undefined) return;
			const root = rootOf(object);
			if(ignored.has(names.get(root)) || object.geometry.userData.slug === "nuage") return;
			// Une cible de clic ou un voile ne se voit pas
			const materials = [object.material].flat();
			if(materials.every(material => material?.visible === false || (material?.transparent && material.opacity === 0))) return;
			// Dans le champ, les cultures et le sol (terre, planches, allées) ne se heurtent pas : on y marche
			if(names.get(root) === "field.root" && scene.field?.hangar !== object && isUnder(object, scene.field?.hangar) === false) {
				if(object.isInstancedMesh) return;
				if(object.geometry.userData.slug === undefined) {
					object.geometry.computeBoundingBox();
					const size = new THREE.Vector3();
					object.geometry.boundingBox.getSize(size);
					const scale = new THREE.Vector3().setFromMatrixScale(object.matrixWorld);
					if(size.y * scale.y < .35) return;
				}
			}
			const instances = object.isInstancedMesh ? object.instanceMatrix.count : 1;
			for(let instance = 0; instance < instances; instance++) {
				const key = object.uuid + ":" + instance;
				if(known.has(key)) continue;
				const tag = tagOf(object, object);
				// Les parts d'un même objet instancié sont des maillages frères, chacun à l'indice de l'objet : l'objet est le
				// parent, la forme (le modèle, ou la forme de la palette) et l'indice. Une part sans modèle, comme le contenu
				// d'une cagette de l'étalage, appartient au modèle de ses sœurs
				const sister = object.parent.children.find(other => other.isInstancedMesh && other.geometry.userData.slug !== undefined);
				const shape = shapes.get(object) ?? object.geometry.userData.slug ?? sister?.geometry.userData.slug ?? object.uuid;
				const instanced = object.isInstancedMesh ? { ...tag, label: tag.label.replace(/#\d+/, "").replace(/:\?$/, ":" + (shapes.get(object) ?? "?")) + "[" + instance + "]", owner: object.parent.uuid + ":" + shape + "[" + instance + "]" } : tag;
				items.push({ key, object, instance: object.isInstancedMesh ? instance : null, tag: instanced, components: componentsOf(object.geometry), matrix: null, world: null, box: null, moved: true, everMoved: false, shown: false });
			}
		});
	};
	collect();

	const matrix = new THREE.Matrix4();
	const instanceMatrix = new THREE.Matrix4();
	const normal = new THREE.Matrix3();
	const vector = new THREE.Vector3();

	const refresh = item => {
		const { object, instance } = item;
		const shown = isShown(object) && (instance === null || instance < object.count);
		if(shown === false) {
			item.moved = item.shown;
			item.shown = false;
			return;
		}
		matrix.copy(object.matrixWorld);
		if(instance !== null) {
			object.getMatrixAt(instance, instanceMatrix);
			matrix.multiply(instanceMatrix);
		}
		const scale = Math.abs(matrix.determinant());
		if(scale < 1e-9) {
			item.moved = item.shown;
			item.shown = false;
			return;
		}
		const same = item.matrix !== null && item.shown && matrix.elements.every((value, k) => Math.abs(value - item.matrix[k]) < 1e-7);
		item.shown = true;
		if(same) { item.moved = false; return; }
		if(item.matrix !== null) item.everMoved = true;
		item.matrix = matrix.elements.slice();
		item.moved = true;
		normal.getNormalMatrix(matrix);
		const box = [Infinity, Infinity, Infinity, -Infinity, -Infinity, -Infinity];
		item.world = item.components.map(component => {
			const samples = new Float64Array(component.samples.length * 3);
			const cbox = [Infinity, Infinity, Infinity, -Infinity, -Infinity, -Infinity];
			component.samples.forEach((point, k) => {
				vector.set(point[0], point[1], point[2]).applyMatrix4(matrix);
				samples[3 * k] = vector.x; samples[3 * k + 1] = vector.y; samples[3 * k + 2] = vector.z;
				cbox[0] = Math.min(cbox[0], vector.x); cbox[1] = Math.min(cbox[1], vector.y); cbox[2] = Math.min(cbox[2], vector.z);
				cbox[3] = Math.max(cbox[3], vector.x); cbox[4] = Math.max(cbox[4], vector.y); cbox[5] = Math.max(cbox[5], vector.z);
			});
			for(let axis = 0; axis < 3; axis++) { box[axis] = Math.min(box[axis], cbox[axis]); box[axis + 3] = Math.max(box[axis + 3], cbox[axis + 3]); }
			const planes = component.flat ? [] : component.planes.map(([nx, ny, nz, , point]) => {
				vector.set(nx, ny, nz).applyMatrix3(normal).normalize();
				const [wx, wy, wz] = [vector.x, vector.y, vector.z];
				vector.set(point[0], point[1], point[2]).applyMatrix4(matrix);
				return [wx, wy, wz, wx * vector.x + wy * vector.y + wz * vector.z];
			});
			const triangles = component.convex || component.flat ? null : component.triangles.map(triangle => triangle.map(point => vector.set(point[0], point[1], point[2]).applyMatrix4(matrix).toArray()));
			return { samples, planes, triangles, box: cbox, convex: component.convex, flat: component.flat, closed: component.closed, size: component.size };
		});
		item.box = box;
	};

	const overlaps = (a, b, margin = 0) => a[0] < b[3] - margin && b[0] < a[3] - margin && a[1] < b[4] - margin && b[1] < a[4] - margin && a[2] < b[5] - margin && b[2] < a[5] - margin;

	// La distance d'un point au triangle, pour la profondeur dans une composante qui n'est pas convexe
	const closest = (p, [a, b, c]) => {
		const sub = (u, v) => [u[0] - v[0], u[1] - v[1], u[2] - v[2]];
		const dot = (u, v) => u[0] * v[0] + u[1] * v[1] + u[2] * v[2];
		const ab = sub(b, a), ac = sub(c, a), ap = sub(p, a);
		const d1 = dot(ab, ap), d2 = dot(ac, ap);
		const at = (s, t) => [a[0] + s * ab[0] + t * ac[0], a[1] + s * ab[1] + t * ac[1], a[2] + s * ab[2] + t * ac[2]];
		let q;
		if(d1 <= 0 && d2 <= 0) q = a;
		else {
			const bp = sub(p, b), d3 = dot(ab, bp), d4 = dot(ac, bp);
			if(d3 >= 0 && d4 <= d3) q = b;
			else {
				const cp = sub(p, c), d5 = dot(ab, cp), d6 = dot(ac, cp);
				const vc = d1 * d4 - d3 * d2, vb = d5 * d2 - d1 * d6, va = d3 * d6 - d5 * d4;
				if(d6 >= 0 && d5 <= d6) q = c;
				else if(vc <= 0 && d1 >= 0 && d3 <= 0) q = at(d1 / (d1 - d3), 0);
				else if(vb <= 0 && d2 >= 0 && d6 <= 0) q = at(0, d2 / (d2 - d6));
				else if(va <= 0 && d4 - d3 >= 0 && d5 - d6 >= 0) { const w = (d4 - d3) / ((d4 - d3) + (d5 - d6)); q = [b[0] + w * (c[0] - b[0]), b[1] + w * (c[1] - b[1]), b[2] + w * (c[2] - b[2])]; }
				else { const denominator = 1 / (va + vb + vc); q = at(vb * denominator, vc * denominator); }
			}
		}
		return Math.hypot(p[0] - q[0], p[1] - q[1], p[2] - q[2]);
	};
	const inside = (p, triangles) => {
		// Parité d'un rayon de direction quelconque fixe
		const direction = [.5773, .5774, .5772];
		let crossings = 0;
		for(const [a, b, c] of triangles) {
			const e1 = [b[0] - a[0], b[1] - a[1], b[2] - a[2]], e2 = [c[0] - a[0], c[1] - a[1], c[2] - a[2]];
			const h = [direction[1] * e2[2] - direction[2] * e2[1], direction[2] * e2[0] - direction[0] * e2[2], direction[0] * e2[1] - direction[1] * e2[0]];
			const det = e1[0] * h[0] + e1[1] * h[1] + e1[2] * h[2];
			if(Math.abs(det) < 1e-12) continue;
			const f = 1 / det;
			const s = [p[0] - a[0], p[1] - a[1], p[2] - a[2]];
			const u = f * (s[0] * h[0] + s[1] * h[1] + s[2] * h[2]);
			if(u < 0 || u > 1) continue;
			const q = [s[1] * e1[2] - s[2] * e1[1], s[2] * e1[0] - s[0] * e1[2], s[0] * e1[1] - s[1] * e1[0]];
			const v = f * (direction[0] * q[0] + direction[1] * q[1] + direction[2] * q[2]);
			if(v < 0 || u + v > 1) continue;
			if(f * (e2[0] * q[0] + e2[1] * q[1] + e2[2] * q[2]) > 0) crossings++;
		}
		return crossings % 2 === 1;
	};

	// La plus grande profondeur d'un point de `a` dans `b`, et ce point
	const depthIn = (a, b) => {
		let best = 0, where = null, count = 0;
		if(b.flat) return [0, null, 0];
		const { samples } = a;
		const box = b.box;
		for(let k = 0; k < samples.length; k += 3) {
			const x = samples[k], y = samples[k + 1], z = samples[k + 2];
			if(x <= box[0] + DEPTH || x >= box[3] - DEPTH || y <= box[1] + DEPTH || y >= box[4] - DEPTH || z <= box[2] + DEPTH || z >= box[5] - DEPTH) continue;
			let depth;
			if(b.convex) {
				depth = Infinity;
				for(const [nx, ny, nz, d] of b.planes) {
					const gap = d - (nx * x + ny * y + nz * z);
					if(gap < depth) depth = gap;
					if(depth <= best) break;
				}
			} else {
				const p = [x, y, z];
				if(inside(p, b.triangles) === false) continue;
				depth = Math.min(...b.triangles.map(triangle => closest(p, triangle)));
			}
			if(depth > DEPTH) count++;
			if(depth > best) { best = depth; where = [x, y, z]; }
		}
		return [best, where, count];
	};

	// La plus grande profondeur d'une composante de l'un dans une composante de l'autre, où elle se lit, dans quoi, et la
	// part des points de l'invité qui y entrent
	const measure = (a, b) => {
		let best = 0, where = null, into = null;
		const counts = new Map([[a, 0], [b, 0]]);
		for(const ca of a.world) {
			for(const cb of b.world) {
				if(overlaps(ca.box, cb.box, DEPTH) === false) continue;
				for(const [d, w, n, host, side, guest] of [[...depthIn(ca, cb), cb, b, a], [...depthIn(cb, ca), ca, a, b]]) {
					counts.set(guest, counts.get(guest) + n);
					if(d > best) { best = d; where = w; into = [side.tag.label, host.convex ? "convexe" : "fermé", Math.round(host.size * 100) / 100, guest]; }
				}
			}
		}
		if(into !== null) {
			const guest = into.pop();
			const total = guest.world.reduce((sum, component) => sum + component.samples.length / 3, 0);
			into.push(Math.round(100 * counts.get(guest) / total));
		}
		return [best, where, into];
	};

	// L'étalon : deux cubes d'un mètre qui se recouvrent de 10 cm, puis deux qui restent à 1 cm l'un de l'autre. Le
	// relevé ne vaut que si la première profondeur se lit et que la seconde paire ne se signale pas
	const cube = (x, owner) => {
		const object = new THREE.Mesh(new THREE.BoxGeometry(1, 1, 1));
		object.position.set(x, 50, 0);
		object.updateMatrixWorld(true);
		const item = { key: owner, object, instance: null, tag: { label: owner, owner, kind: "étalon" }, components: componentsOf(object.geometry), matrix: null, world: null, box: null, moved: true, everMoved: false, shown: false };
		refresh(item);
		return item;
	};
	const calibration = { overlap: measure(cube(0, "a"), cube(.9, "b"))[0], apart: measure(cube(0, "c"), cube(1.01, "d"))[0] };

	const pairs = new Map();
	const live = new Map();
	const PIECES = new Set(["coins", "convoys", "quay"]);
	const STILL = new Set(["trees", "field", "bâtiment", "hangar", "garage"]);
	// Deux bouffées de fumée se fondent l'une dans l'autre, comme deux pièces
	const FLOWS = new Set([...PIECES, "fumée"]);
	const allowed = (a, b) => a.tag.owner !== b.tag.owner && (FLOWS.has(a.tag.kind) && FLOWS.has(b.tag.kind)) === false && (STILL.has(a.tag.kind) && STILL.has(b.tag.kind)) === false;

	const end = scene.getEnd();
	// À x1, chaque instant se force, un instant redonnant un seul état. Au-delà, l'état dépend du chemin : la lecture se joue à
	// l'horloge du mur, jusqu'à ce que le dernier mobile ait fini, cinq mois au plus après le calendrier
	const frames = Math.floor(((FACTOR === 1) ? end : end / FACTOR + 5 * TownScene.MONTH) / STEP);
	const started = Date.now();
	let [moved, apart] = [0, 0];
	if(FACTOR !== 1) {
		scene.speed = { factor: FACTOR };
		scene.time = 0;
		scene.last = null;
		scene.play(true);
	}
	for(let step = 0; step <= frames; step++) {
		const time = (FACTOR === 1) ? Math.min(step * STEP, end) : step * STEP;
		if(FACTOR === 1) {
			scene.time = time;
		}
		scene.frame(1000 + time * 1000);
		moved += (scene.played.aligned === false) ? 1 : 0;
		apart += (Math.abs(scene.played.at(TownVehicles.UNLOAD, Math.min(scene.time, scene.getYearEnd())) - Math.min(scene.time, scene.getYearEnd())) > 1) ? 1 : 0;
		scene.scene.updateMatrixWorld(true);
		if(step % 200 === 0) collect();
		for(const item of items) refresh(item);
		const shown = items.filter(item => item.shown);
		// Grille de 4 m sur x et z
		const grid = new Map();
		shown.forEach((item, index) => {
			const [x0, , z0, x1, , z1] = item.box;
			if(x1 - x0 > 400 || z1 - z0 > 400) { item.cells = null; return; }
			for(let gx = Math.floor(x0 / 4); gx <= Math.floor(x1 / 4); gx++) {
				for(let gz = Math.floor(z0 / 4); gz <= Math.floor(z1 / 4); gz++) {
					const key = gx * 100003 + gz;
					if(grid.has(key) === false) grid.set(key, []);
					grid.get(key).push(index);
				}
			}
		});
		const tested = new Set();
		const current = new Map();
		for(const list of grid.values()) {
			for(let i = 0; i < list.length; i++) {
				for(let j = i + 1; j < list.length; j++) {
					const [a, b] = [shown[list[i]], shown[list[j]]];
					if(a.moved === false && b.moved === false) continue;
					const key = a.key < b.key ? a.key + "|" + b.key : b.key + "|" + a.key;
					if(tested.has(key)) continue;
					tested.add(key);
					if(allowed(a, b) === false || overlaps(a.box, b.box, DEPTH) === false) continue;
					const [best, where, into] = measure(a, b);
					if(best > DEPTH) current.set(key, [a, b, best, where, into]);
				}
			}
		}
		// Une paire dont aucun des deux n'a bougé garde son état de l'image d'avant
		for(const [key, value] of live) {
			const [a, b] = value;
			if(current.has(key) === false && a.shown && b.shown && a.moved === false && b.moved === false) current.set(key, value);
		}
		live.clear();
		for(const [key, value] of current) live.set(key, value);
		for(const [, [a, b, depth, where, into]] of current) {
			const [first, second] = a.tag.label < b.tag.label ? [a, b] : [b, a];
			const label = first.tag.label + " | " + second.tag.label;
			if(pairs.has(label) === false) pairs.set(label, { a: first.tag, b: second.tag, depth: 0, time: null, first: time, last: time, frames: 0, where: null, moving: false, spans: [] });
			const record = pairs.get(label);
			record.frames++;
			if(record.last < time - STEP * 1.5) record.spans.push([record.spanStart ?? record.first, record.last]), record.spanStart = time;
			record.spanStart ??= record.first;
			record.last = time;
			record.moving ||= a.everMoved || b.everMoved || a.moved || b.moved;
			if(depth > record.depth) { record.depth = depth; record.time = time; record.where = where.map(value => Math.round(value * 100) / 100); record.into = into; }
		}
	}
	for(const record of pairs.values()) { record.spans.push([record.spanStart ?? record.first, record.last]); delete record.spanStart; }
	const movers = new Set(items.filter(item => item.everMoved).map(item => item.tag.owner));
	// Les familles du relevé, dans son ordre : les pièces d'abord, qui traversent ce qu'elles rejoignent, puis deux personnes,
	// les brouettes entre elles ou contre une personne, les véhicules et leurs charges, et le reste
	const familyOf = ({ a, b }) => {
		const kinds = [a.kind, b.kind];
		if(kinds.some(kind => PIECES.has(kind))) return "pièces";
		if(kinds.every(kind => kind === "personne")) return "personnes";
		if(kinds.includes("brouette") && kinds.every(kind => kind === "brouette" || kind === "personne")) return "brouettes";
		if(kinds.some(kind => kind === "véhicule" || kind === "chargement" || kind === "fumée")) return "véhicules";
		return "reste";
	};
	const result = [...pairs.values()].map(record => ({ ...record, family: familyOf(record), moving: movers.has(record.a.owner) || movers.has(record.b.owner) }));
	const people = [...tags.values()].filter(({ kind }) => kind === "personne").map(({ role }) => role);

	// Ce que les familles jugent doit s'être produit : les allers de chacun, ce que le tracteur rapporte, les pièces
	const pushers = TownPeople.PUSHERS.map(role => ({ role, hauls: (scene.people.people[role]?.trips ?? []).filter(trip => trip.to > 0).length }));
	const { cargo: carried } = scene.vehicles.vehicles.tractor;
	const cargo = { pallet: carried.filter(({ pieces }) => pieces > 0).length, equipment: carried.filter(({ equipment }) => equipment).length };
	const coins = items.filter(item => item.tag.kind === "coins" && item.everMoved).length;
	process.stdout.write(JSON.stringify({ moved, apart, calibration, seconds: (Date.now() - started) / 1000, frames, items: items.length, end, month: TownScene.MONTH, months: payload.financialYear.months.length, people, pushers, cargo, coins, pairs: result }));
})().catch(error => { process.stderr.write(String(error.stack)); process.exit(1); });

JS;

}
?>
