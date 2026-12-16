<?php
namespace town;

/**
 * Rien ne se coupe en zoomant dans le bourg (décidé le 2026-11-01) : la coupe des bâtiments de la maquette est retirée, et
 * l'œil s'arrête devant les façades (`TownStop`, éprouvé dans `Camera`). Éprouvé sous node sur les fichiers servis et sur la
 * paire cuite du bourg, avec three : aucune matière d'un lieu, de son décor ni de la personne à la fenêtre des associés ne
 * porte de plan de coupe, les bâtiments ont leurs murs à deux faces (`TownWalls`), dont le dedans se voit par une ouverture,
 * et le clic les prend à toute distance. Le hangar du champ est éprouvé dans `Field`, le tag du dépôt dans `Tag`.
 *
 * Lancement : dev/test package=town file=Cut
 */
class CutTest extends \Test {

	/**
	 * Aucune pièce d'aucun lieu ne porte de plan de coupe. Les cinq bâtiments, la banque comprise, sont sur les murs du bourg,
	 * à deux faces et sous leur ombre, et chacun y laisse sa boite ; l'étal, son auvent compris, la malle des autres et le sol
	 * des salaires gardent les matières du plateau.
	 */
	public function testNoPlaceIsCut(): void {

		$places = $this->run('
			const { walls, places } = create();
			const own = new Set();
			const cut = {};
			const onWalls = {};

			for(const group of places.targets.children) {
				const meshes = [];
				group.traverse(object => object.isMesh && meshes.push(object));
				cut[group.userData.place] = meshes.filter(mesh => (mesh.material.clippingPlanes ?? []).length > 0).length;
				onWalls[group.userData.place] = meshes.length > 0 && meshes.every(mesh => [...walls.materials.values()].includes(mesh.material) && mesh.material.side === THREE.DoubleSide);
			}

			emit({ cut, onWalls, boxes: walls.boxes.length });
		');

		$this->assertEquals(['customers' => 0, 'suppliers' => 0, 'investments' => 0, 'associates' => 0, 'state' => 0, 'staff' => 0, 'bank' => 0, 'other' => 0], $places['cut'], 'aucune pièce d\'aucun lieu ne se coupe');
		$this->assertEquals(['customers' => FALSE, 'suppliers' => TRUE, 'investments' => TRUE, 'associates' => TRUE, 'state' => TRUE, 'staff' => FALSE, 'bank' => TRUE, 'other' => FALSE], $places['onWalls'], 'les quatre bâtiments et la banque sont sur les murs à deux faces ; l\'étal, la malle et le sol des salaires gardent les matières du plateau');
		$this->assertEquals(5, $places['boxes'], 'cinq boites, une par bâtiment, où l\'œil n\'entre pas');

	}

	/**
	 * Le décor des lieux ne se coupe pas non plus : le tag du dépôt, le banc, et la personne qui se penche à la fenêtre des
	 * associés, sur une matière à elle que le décor rend en partant.
	 */
	public function testDecorIsNotCut(): void {

		$decor = $this->run('
			const build = slug => sceneBuildModel(THREE, town, slug);
			const anchors = slug => town.index.models[slug]?.anchors ?? null;
			const vehicles = { getExhaust: target => target, getRolling: () => [0, 0], getTargets: () => [] };
			const treasury = { getCorners: () => [[-30, 0, 70], [12, 0, 88]], ribbon: 80 };
			const decor = new TownDecor(THREE, { build, anchors, material, ramp: null, name: "La Bergerie", vehicles, treasury, drawnField: false, moving: true });
			decor.lookOut(figure, common);

			const meshes = root => {
				const found = [];
				root.traverse(object => object.isMesh && found.push(object));
				return found;
			};
			const cut = root => meshes(root).filter(mesh => (mesh.material.clippingPlanes ?? []).length > 0).length;

			const head = meshes(decor.head.root);
			let freed = false;
			head[0]?.material.addEventListener("dispose", () => freed = true);
			const counted = { decor: meshes(decor.root).length, head: head.length };
			const found = { decor: cut(decor.root), head: cut(decor.head.root), graffiti: cut(decor.models.graffiti.root) };
			decor.dispose();

			emit({ counted, found, freed });
		');

		$this->assertTrue($decor['counted']['decor'] > 0 and $decor['counted']['head'] > 0, 'le décor et la personne de la fenêtre ont des pièces ('.$decor['counted']['decor'].' et '.$decor['counted']['head'].')');
		$this->assertEquals(['decor' => 0, 'head' => 0, 'graffiti' => 0], $decor['found'], 'aucune pièce du décor ne se coupe, ni la tête à la fenêtre des associés');
		$this->assertTrue($decor['freed'], 'la matière de la personne à la fenêtre est rendue avec le décor');

	}

	/**
	 * Le pignon sud du palais de l'État, que regarde la vue de départ, est fermé (décidé le 2026-11-01) : rien du dedans ne s'y
	 * voit. Un rayon lancé vers lui, à toute hauteur et sur toute sa largeur, s'arrête sur sa face, en mètres du modèle, et les
	 * trois fenêtres basses sont à leur place, le mur plein entre elles.
	 */
	public function testStateGableIsClosed(): void {

		$gable = $this->run('
			const { places } = create();
			const palace = places.targets.children.find(group => group.userData.place === TownPlaces.STATE);
			palace.updateMatrixWorld(true);

			const raycaster = new THREE.Raycaster();
			const first = (y, z) => {
				const from = palace.localToWorld(new THREE.Vector3(-20, y, z));
				raycaster.set(from, palace.localToWorld(new THREE.Vector3(-19, y, z)).sub(from).normalize());
				return raycaster.intersectObject(palace, true)[0];
			};

			const deepest = [];
			let rays = 0;

			for(let y = .7; y <= 6.2; y += .25) {
				for(let z = -4.5; z <= 2; z += .25) {
					const hit = first(y, z);
					const depth = (hit === undefined) ? Infinity : palace.worldToLocal(hit.point.clone()).x;
					rays++;
					if(depth > -8.8) {
						deepest.push([y, z, depth]);
					}
				}
			}

			emit({
				rays,
				deepest,
				windows: [-3.45, -1.05, 1.35].map(z => first(2, z).object.material.color.getHexString()),
				between: [-2.25, .15].map(z => first(2, z).object.material.color.getHexString())
			});
		');

		$this->assertTrue($gable['rays'] > 400, 'le pignon se balaie ('.$gable['rays'].' rayons)');
		$this->assertEquals([], $gable['deepest'], 'aucun rayon n\'entre dans le pignon : il s\'arrête devant le nu du mur, à x -8,85 du modèle');
		$this->assertEquals(['1d4b53', '1d4b53', '1d4b53'], $gable['windows'], 'les trois fenêtres basses du pignon sont là');
		$this->assertEquals(['efe3cc', 'efe3cc'], $gable['between'], 'le mur est plein entre elles');

	}

	/**
	 * La molette qui mène au pignon de l'État sous l'angle de la vue de départ s'arrête à `TownStop.GAP` de sa boite, comme
	 * devant tout bâtiment, et rien ne la retient avant, à 1468 px de large comme à 360.
	 */
	public function testWheelComesToTheStateGable(): void {

		$distances = $this->run('
			const { walls, places } = create();
			const palace = new THREE.Box3().setFromObject(places.targets.children.find(group => group.userData.place === TownPlaces.STATE));
			const point = palace.getCenter(new THREE.Vector3()).setY(3).setZ(palace.max.z);
			const sight = TownScene.getDirection(THREE, \'start\');

			const approach = ([width, height]) => {
				const stop = new TownStop(THREE, walls);
				const eye = point.clone().addScaledVector(sight, 120);
				const target = new THREE.Vector3();
				const aim = () => target.copy(eye).addScaledVector(sight, -eye.y / sight.y);
				stop.keep(eye, aim());
				for(let frame = 0; frame < 280; frame++) {
					eye.addScaledVector(sight, -.5);
					stop.hold(eye, aim(), width / height);
				}
				return palace.distanceToPoint(eye);
			};

			emit({ 1468: approach([1468, 900]), 360: approach([360, 780]) });
		');

		foreach($distances as $width => $distance) {
			$this->assertTrue(abs($distance - 1) < .01, 'à '.$width.' px, l\'œil s\'arrête à un mètre du pignon, comme devant tout bâtiment ('.round($distance, 2).' m)');
		}

	}

	/**
	 * Un bâtiment dont le modèle manque à la cuisson est un bloc gris, sur les murs comme le bâtiment qu'il remplace, et
	 * l'œil n'y entre pas plus.
	 */
	public function testMissingModelBlockStandsAsItsBuilding(): void {

		$block = $this->run('
			const { walls, places } = create(slug => slug === "depot");
			const group = places.targets.children.find(group => group.userData.place === TownPurchases.PLACE);
			const box = new THREE.Box3().setFromObject(group);
			emit({ meshes: group.children.length, wall: group.children[0].material === walls.wall(TownScene.SPARE), box: walls.boxes.some(kept => kept.equals(box)) });
		');

		$this->assertEquals(['meshes' => 1, 'wall' => TRUE, 'box' => TRUE], $block, 'le bloc gris du dépôt est un mur du bourg, et sa boite arrête l\'œil');

	}

	/**
	 * Le dedans d'un mur, vu par une ouverture, rend sa couleur à 0,9 de clarté sous un jour qui vient de l'œil, et le dessous
	 * d'un volume y gagne la profondeur : c'est le nuanceur toon du bourg, augmenté avant son opacité, sous une clé de
	 * programme à lui.
	 */
	public function testWallShowsItsInsideUnderItsOwnProgram(): void {

		$wall = $this->run('
			const walls = new TownWalls(THREE, null);
			const wall = walls.wall("c2563a");
			const shader = { fragmentShader: THREE.ShaderLib.toon.fragmentShader };
			wall.onBeforeCompile(shader);
			const opaque = shader.fragmentShader.indexOf("#include <opaque_fragment>");
			const inside = shader.fragmentShader.indexOf("outgoingLight = diffuseColor.rgb * 0.9 * (.55 + .45 * abs(normal.z));");
			emit({
				inside: inside > 0 && inside < opaque,
				floor: shader.fragmentShader.includes("gl_FragDepth = gl_FragCoord.z - 2. * fwidth(gl_FragCoord.z) - 4e-7;"),
				key: wall.customProgramCacheKey() !== new THREE.MeshToonMaterial().customProgramCacheKey(),
				same: walls.wall("c2563a") === wall,
				planes: (wall.clippingPlanes ?? []).length,
				color: wall.color.getHexString()
			});
		');

		$this->assertEquals(['inside' => TRUE, 'floor' => TRUE, 'key' => TRUE, 'same' => TRUE, 'planes' => 0, 'color' => 'c2563a'], $wall, 'la face arrière d\'un mur prend la clarté du dedans, son dessous l\'emporte en profondeur, sous un programme à part, sans plan de coupe ; une couleur ne fait qu\'une matière de mur');

	}

	/**
	 * Le toit d'un bâtiment prend le clic à toute distance : rien ne le retire, et le lieu derrière lui ne s'ouvre pas à sa
	 * place.
	 */
	public function testRoofTakesTheClick(): void {

		$picked = $this->run('
			const walls = new TownWalls(THREE, null);
			const roof = { object: { material: walls.wall("8a8f99"), userData: { place: "suppliers" }, parent: null }, point: new THREE.Vector3(0, 6, 0) };
			const stall = { object: { material: new THREE.MeshToonMaterial(), userData: { place: "customers" }, parent: null }, point: new THREE.Vector3(0, 6, 0) };

			const opened = [];
			const none = { getTargets: () => [] };
			// Le rayon ne rend les touchés qu\'à la liste de ce qui porte une clé : aucun arbre, aucun geste
			const scene = Object.assign(Object.create(TownScene.prototype), {
				address: TownScene.getAddress("", 100),
				renderer: { domElement: { getBoundingClientRect: () => ({ left: 0, top: 0, width: 100, height: 100 }) } },
				picked: { set() {} }, camera: {},
				raycaster: { setFromCamera() {}, intersectObjects: list => (list.length === 0) ? [] : [roof, stall] },
				pig: { root: {} }, places: { targets: {}, has: place => ["customers", "suppliers"].includes(place) }, quay: { targets: {} }, curve: { targets: {}, isHidden: () => false }, treasuryCurve: { targets: {}, followed: null, isHidden: () => false, getLowestTargets: () => [] },
				coins: none, stall: none, animals: none, season: none, balloon: none, people: { ...none, getPresident: () => [], getBarrows: () => [] }, vehicles: none, field: null, trailers: [], convoys: { root: {} }, stock: null,
				sheets: { has: place => ["customers", "suppliers"].includes(place) },
				trees: { getTargets: () => [], getScreens: () => [] },
				decor: { barrow: null, getTargets: () => [], touch() {} },
				// Le ruban suivi n\'est pas ce que ce rayon éprouve : Follow le tient
				choose() {},
				showPlace(place) { opened.push(place); }
			});
			scene.pick({ clientX: 50, clientY: 50 });

			emit({ opened });
		');

		$this->assertEquals(['suppliers'], $picked['opened'], 'le toit du dépôt prend le clic, et l\'étal derrière lui ne s\'ouvre pas');

	}

	/**
	 * L'auvent de l'étal ne retient pas le clic : le geste du vendeur, dessous, se joue, et ce qui répond derrière lui
	 * s'ouvre. Il n'ouvre l'étal que si rien ne répond derrière lui. Son modèle le marque, et nulle autre pièce de l'étal.
	 */
	public function testAwningLetsTheClickThrough(): void {

		$picked = $this->run('
			const { places } = create();
			const stall = places.targets.children.find(group => group.userData.place === TownPlaces.CUSTOMERS);
			const sheer = [];
			stall.traverse(object => object.isMesh && object.userData.sheer === true && sheer.push(object));

			// Le rayon rend, de chaque liste qu on lui passe, les touchés qu elle porte : l auvent et le dépôt derrière lui pour
			// ce qui a une clé, le vendeur pour les gestes
			const awning = { object: sheer[0], point: new THREE.Vector3(0, 5, 0), distance: 10 };
			const depot = { object: { material: new THREE.MeshToonMaterial(), userData: { place: "suppliers" }, parent: null }, point: new THREE.Vector3(0, 1, 0), distance: 30 };
			const played = [];
			const seller = { material: new THREE.MeshToonMaterial(), userData: { gesture: () => played.push("jongleur") }, parent: null };
			const juggler = { object: seller, point: new THREE.Vector3(0, 2, 0), distance: 20 };
			const keyed = {}, gestured = {};

			const pick = hits => {
				const opened = [];
				played.length = 0;
				const none = { getTargets: () => [] };
				const scene = Object.assign(Object.create(TownScene.prototype), {
					address: TownScene.getAddress("", 100),
					renderer: { domElement: { getBoundingClientRect: () => ({ left: 0, top: 0, width: 100, height: 100 }) } },
					picked: { set() {} }, camera: {},
					raycaster: { setFromCamera() {}, intersectObjects: list => list.includes(keyed) ? hits.filter(hit => hit !== juggler) : list.includes(seller) ? hits.filter(hit => hit === juggler) : [] },
					pig: { root: {} }, places: { targets: keyed, has: place => ["customers", "suppliers"].includes(place) }, quay: { targets: {} }, curve: { targets: {}, isHidden: () => false }, treasuryCurve: { targets: {}, followed: null, isHidden: () => false, getLowestTargets: () => [] },
					coins: none, stall: none, animals: none, season: none, balloon: none, people: { getTargets: () => [seller], getPresident: () => [], getBarrows: () => [] }, vehicles: none, field: null, trailers: [], convoys: { root: {} }, stock: null,
					sheets: { has: place => ["customers", "suppliers"].includes(place) },
					trees: { getTargets: () => [], getScreens: () => [] },
					decor: { barrow: null, getTargets: () => [], touch() {} },
					choose() {},
					showPlace(place) { opened.push(place); }
				});
				scene.pick({ clientX: 50, clientY: 50 });
				return [...played, ...opened];
			};

			emit({
				parts: sheer.length,
				all: (() => { let count = 0; stall.traverse(object => object.isMesh && count++); return count; })(),
				juggler: pick([awning, juggler, depot]),
				behind: pick([awning, depot]),
				alone: pick([awning])
			});
		');

		$this->assertEquals(2, $picked['parts'], 'les deux couleurs de l\'auvent, et elles seules, laissent passer le clic');
		$this->assertTrue($picked['all'] > 2, 'le reste de l\'étal le retient ('.$picked['all'].' pièces)');
		$this->assertEquals(['jongleur', 'suppliers'], $picked['juggler'], 'sous l\'auvent, le vendeur jongle, et le clic passe à ce qui répond derrière');
		$this->assertEquals(['suppliers'], $picked['behind'], 'l\'auvent laisse le clic au lieu derrière lui');
		$this->assertEquals(['customers'], $picked['alone'], 'sans rien derrière, l\'auvent ouvre l\'étal');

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
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");
				const { sceneBuildModel } = await import("file://" + directory + "/base/scene/static/js/model.js");
				const utils = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.BufferGeometryUtils.js");
				const { sceneCreateGeometry } = await import("file://" + directory + "/base/scene/static/js/geometry.js");
				const { sceneCreateFigure } = await import("file://" + directory + "/base/scene/static/js/figure.js");

				const load = file => readFileSync(directory + "/" + file);
				const json = file => JSON.parse(load(file).toString("utf8"));
				const pair = folder => {
					const bin = load(folder + "/models.bin");
					return { index: json(folder + "/models.json"), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };
				};
				const town = pair("accounting/town/static/model");
				// La paire commune et la fabrique des gens, d\'où la personne de la fenêtre des associés se monte (`TownDecor.lookOut()`)
				const common = pair("base/scene/static/model");
				const merges = { mergeGeometries: utils.mergeGeometries, mergeVertices: utils.mergeVertices, toCreasedNormals: utils.toCreasedNormals };
				const figure = sceneCreateFigure(THREE, merges, sceneCreateGeometry(THREE, merges), sceneBuildModel);

				const files = ["production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townSeason.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townAnimals.js", "accounting/town/static/js/townDecor.js"];
				const source = files.map(file => load(file).toString("utf8")).join("\n");

				// Un élément sert d\'étiquette ou de canevas aux lettres tondues : il garde ses deux nœuds et ne dessine rien
				const canvas = () => {
					const drawn = { width: 0, height: 0, classList: { add() {}, toggle() {} }, firstChild: {}, lastChild: {}, set innerHTML(value) {} };
					drawn.context = { font: "10px", measureText: text => ({ width: text.length * 6, actualBoundingBoxAscent: 7, actualBoundingBoxDescent: 2 }), fillText() {} };
					drawn.getContext = () => drawn.context;
					return drawn;
				};
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {}, createElement: canvas }, console, clearTimeout, matchMedia: () => ({ matches: false }), URLSearchParams });
				const { TownScene, TownWalls, TownPlaces, TownRoads, TownPurchases, TownDecor, TownStop } = vm.runInContext(source + "\n;({ TownScene, TownWalls, TownPlaces, TownRoads, TownPurchases, TownDecor, TownStop })", context);

				const materials = new Map();
				const material = color => materials.get(color) ?? materials.set(color, new THREE.MeshToonMaterial({ color: new THREE.Color(color.startsWith("#") ? color : "#" + color) })).get(color);

				// Les lieux tels que `TownScene.draw()` les monte, la banque et la malle comprises, sur les murs qu\'ils
				// remplissent. `missing` dit le modèle que la cuisson ne porte pas
				const create = (missing = () => false) => {
					const walls = new TownWalls(THREE, null);
					const addons = { CSS2DObject: class extends THREE.Object3D { constructor(element) { super(); this.element = element; this.center = new THREE.Vector2(); } } };
					const build = slug => missing(slug) ? null : sceneBuildModel(THREE, town, slug);
					const parts = TownRoads.getParts({ hasPiles: () => true }, true, false);
					const places = new TownPlaces(THREE, addons, build, material, { has: () => true, isQuiet: () => false }, {}, false, parts, walls);
					return { walls, places };
				};

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve les murs du bourg');

	}

}
?>
