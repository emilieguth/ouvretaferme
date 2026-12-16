<?php
namespace town;

/**
 * La caméra du bourg (`static/js/town.js`, `TownScene`), éprouvée sous node sur le fichier servi, avec three et le vrai
 * `MapControls`, posé sur un canevas factice qui reçoit les évènements du pointeur : ses réglages, ceux de la maquette
 * (`camera.js`), la molette qui approche du point survolé et ne recule pas au-delà de la vue d'ensemble, la borne de ce
 * qu'elle vise, la vue tenue que seul un geste reprend, le bouton « Vue d'ensemble », la place de la fiche où la scène se
 * resserre, la brume, le plan proche et le plan lointain au plus grand recul, et le temps d'un cadre. Les deux vues et ce
 * qu'elles tiennent sont éprouvées dans `Scene`.
 *
 * Lancement : dev/test package=town file=Camera
 */
class CameraTest extends \Test {

	/**
	 * Les réglages de la maquette : la molette vers le pointeur, l'amorti de .12, de 4 m jusqu'à une fois et demie la vue
	 * d'ensemble, jamais à plus de 80° de la verticale, et le glissé au sol.
	 */
	public function testControlsAreThoseOfTheMockup(): void {

		$result = $this->run('
			const scene = create();
			const { controls } = scene;

			emit({
				cursor: controls.zoomToCursor, damping: [controls.enableDamping, controls.dampingFactor], distances: [controls.minDistance, controls.maxDistance / scene.poses.overview.distance],
				tilt: Math.round(controls.maxPolarAngle * 180 / Math.PI * 1000) / 1000, ground: controls.screenSpacePanning
			});
		');

		$this->assertTrue($result['cursor'] ?? FALSE, 'la molette approche du point survolé');
		$this->assertEquals([TRUE, .12], $result['damping'] ?? NULL, 'le geste s\'amortit comme à la maquette');
		$this->assertEquals([4, 1.5], $result['distances'] ?? NULL, 'de 4 m à une fois et demie la vue d\'ensemble');
		$this->assertEquals(80, $result['tilt'] ?? NULL, 'l\'œil reste à 80° de la verticale au plus');
		$this->assertFalse($result['ground'] ?? TRUE, 'le glissé déplace la vue sur le sol');

	}

	/**
	 * La molette approche du point qu'elle survole : ce que le pointeur montre au sol y reste, à quelques mètres près, et ce
	 * que la caméra vise se déplace vers lui. Reculée sans fin, elle s'arrête à une fois et demie la vue d'ensemble, sous
	 * 3 600 m sur un champ de la taille de celui de la 7.
	 */
	public function testWheelZoomsTowardThePointer(): void {

		$result = $this->run('
			const scene = create();
			const ground = (x, y) => {
				const ray = new THREE.Raycaster();
				ray.setFromCamera(new THREE.Vector2(x / WIDTH * 2 - 1, 1 - y / HEIGHT * 2), scene.camera);
				return ray.ray.intersectPlane(new THREE.Plane(new THREE.Vector3(0, 1, 0), 0), new THREE.Vector3());
			};

			scene.followCamera();

			const at = [200, 300];
			const before = ground(...at);
			const target = scene.controls.target.clone();
			const distance = scene.controls.getDistance();

			wheel(scene, ...at, -300);
			settle(scene);

			const after = ground(...at);
			const closer = scene.controls.getDistance();

			for(let step = 0; step < 200; step++) {
				wheel(scene, WIDTH / 2, HEIGHT / 2, 600);
				scene.followCamera();
			}

			settle(scene);

			emit({
				closer: closer < distance, moved: target.distanceTo(scene.controls.target) > 0, kept: before.distanceTo(after), aimed: Math.hypot(after.x - target.x, after.z - target.z),
				farthest: scene.controls.getDistance(), maxDistance: scene.controls.maxDistance, overview: scene.poses.overview.distance
			});
		');

		$this->assertTrue($result['closer'] ?? FALSE, 'la molette approche la caméra');
		$this->assertTrue(($result['kept'] ?? 99) < 2, 'ce que le pointeur montrait au sol y reste ('.round($result['kept'] ?? 99, 2).' m)');
		$this->assertTrue($result['moved'] ?? FALSE, 'ce que la caméra vise suit le pointeur');
		$this->assertTrue(abs(($result['farthest'] ?? 0) - ($result['maxDistance'] ?? 1)) < .5, 'reculée sans fin, elle s\'arrête à sa plus grande distance ('.round($result['farthest'] ?? 0).' m)');
		$this->assertTrue(($result['farthest'] ?? 9999) <= 3600, 'qui ne dépasse pas 3 600 m sur un champ comme celui de la 7 ('.round($result['farthest'] ?? 0).' m, vue d\'ensemble à '.round($result['overview'] ?? 0).' m)');

	}

	/**
	 * La molette au pointeur s'arrête devant le bâtiment qu'elle vise et n'en traverse aucun : sans butée, l'œil entrait dans
	 * le dépôt au 69e cran et ressortait derrière lui. Quarante crans entre deux images ne le font pas passer au travers. Par
	 * le mur, l'œil s'arrête à `TownStop.GAP` de la boite. Par le toit, il s'arrête avant, le bâtiment gardant au moins 15 %
	 * du cadre, et quarante crans de plus ne le font plus avancer. Dans un cadre large, l'étal des clients occupe 14 % du
	 * cadre quand l'œil arrive à portée (`TownStop.REACH`), et l'œil s'arrête là. Visé au fond du toit, le pointeur haut dans
	 * le cadre, l'œil vient plus à plat et de plus loin : sur ce trajet, une fois à portée, le bâtiment ne dépasse pas 11 % du
	 * cadre, et la borne y est de 10 %.
	 * Arrêté, il garde le point visé à l'écran. L'État, haut et profond, remplirait le bas du cadre d'assez loin pour que l'œil
	 * ne soit pas à portée : il va jusqu'à elle, où le bâtiment, étroit de face, ne dépasse pas 8 % du cadre sur ce trajet, et
	 * la borne y est de 5 %. Descendu le long de sa visée, à 35° comme à 20° sous l'horizon, il va de même jusqu'à la portée.
	 * Un toit visé au bas du cadre, ou au quart bas, ne retient pas l'œil au loin : il approche jusqu'à la portée. Sur la
	 * place du cochon, rien ne bute : l'œil va jusqu'au recul le plus court.
	 */
	public function testWheelStopsAtTheBuilding(): void {

		$result = $this->run('
			// Le volume du modèle du lieu `key`, posé à sa place
			const models = JSON.parse(readFileSync(directory + "/accounting/town/static/model/models.json", "utf8")).models;
			const build = key => {
				const place = TownScene.PLACES[key];
				const [min, max] = models[place.model].box;
				const building = new THREE.Mesh(new THREE.BoxGeometry(max[0] - min[0], max[1] - min[1], max[2] - min[2]).translate((min[0] + max[0]) / 2, (min[1] + max[1]) / 2, (min[2] + max[2]) / 2));
				building.position.set(place.at[0], 0, place.at[1]);
				building.rotation.y = place.turn;
				building.scale.setScalar(place.scale);
				building.updateMatrixWorld(true);
				return building;
			};

			const depot = build("suppliers");
			const box = new THREE.Box3().setFromObject(depot);
			const middle = box.getCenter(new THREE.Vector3());

			const state = build("state");
			const roof = new THREE.Box3().setFromObject(state);

			const customers = build("customers");
			const counter = new THREE.Box3().setFromObject(customers);

			// La part du cadre qu\'occupe le bâtiment de `box` : les rayons qui passent dans sa colonne au-dessus de 2 m et tombent
			// au sol dans son emprise
			const getRoom = (camera, box) => {
				const column = new THREE.Box3(new THREE.Vector3(box.min.x, 2, box.min.z), new THREE.Vector3(box.max.x, 1e4, box.max.z));
				const ray = new THREE.Raycaster();
				let room = 0;
				for(let i = 0; i < 40; i++) {
					for(let j = 0; j < 30; j++) {
						ray.setFromCamera(new THREE.Vector2((i + .5) / 20 - 1, (j + .5) / 15 - 1), camera);
						const over = column.containsPoint(ray.ray.origin) || ray.ray.intersectsBox(column);
						const ground = ray.ray.intersectPlane(new THREE.Plane(new THREE.Vector3(0, 1, 0), 0), new THREE.Vector3());
						if(over && ground !== null && ground.x >= box.min.x && ground.x <= box.max.x && ground.z >= box.min.z && ground.z <= box.max.z) {
							room++;
						}
					}
				}
				return room / 1200;
			};

			// La distance de l\'œil en `eye`, qui vise `target`, à l\'entrée de sa visée dans `box`, nulle du dedans, infinie à côté
			const getReach = (eye, target, box) => {
				if(box.containsPoint(eye)) {
					return 0;
				}
				const entry = new THREE.Ray(eye, target.clone().sub(eye).normalize()).intersectBox(box, new THREE.Vector3());
				return (entry === null) ? Infinity : eye.distanceTo(entry);
			};

			// L\'œil qui descend vers le milieu du toit de l\'État le long de sa visée, à `pitch` degrés sous l\'horizon, un mètre par
			// image, comme la molette quand le pointeur est au milieu du cadre
			const approach = pitch => {
				const walls = new TownWalls(THREE, null);
				walls.add(state);
				const stop = new TownStop(THREE, walls);
				const sight = new THREE.Vector3(0, -Math.sin(pitch * Math.PI / 180), -Math.cos(pitch * Math.PI / 180));
				const eye = roof.getCenter(new THREE.Vector3()).setY(roof.max.y).addScaledVector(sight, -200);
				const target = new THREE.Vector3();
				const aim = () => target.copy(eye).addScaledVector(sight, eye.y / -sight.y);
				stop.keep(eye, aim());
				for(let step = 0; step < 400; step++) {
					eye.add(sight);
					stop.hold(eye, aim(), WIDTH / HEIGHT);
				}
				const camera = new THREE.PerspectiveCamera(TownScene.FOV, WIDTH / HEIGHT, TownScene.NEAR.floor);
				camera.position.copy(eye);
				camera.lookAt(target);
				camera.updateMatrixWorld();
				return { reach: getReach(eye, target, roof), room: getRoom(camera, roof) };
			};

			// Cent vingt crans au même point de l\'écran, celui où se projette `point` à la vue de départ, `burst` par image : une
			// molette rapide en donne plusieurs entre deux images. Avec `low`, la vue de départ glisse d\'abord au sol jusqu\'à ce
			// que `point` se projette à cette hauteur du cadre, -1 en bas
			const zoom = (point, burst = 1, building = depot, low = null, [width, height] = [WIDTH, HEIGHT]) => {
				const box = new THREE.Box3().setFromObject(building);

				// L\'œil est dans le bâtiment quand il entre dans sa boite élargie de la butée, au centimètre près
				const kept = box.clone().expandByScalar(TownStop.GAP - .01);

				const walls = new TownWalls(THREE, null);
				walls.add(building);
				const scene = create({ walls, width, height });
				scene.followCamera();

				if(low !== null) {
					const ahead = new THREE.Vector3().subVectors(scene.controls.target, scene.camera.position).setY(0).normalize();
					const start = scene.camera.position.clone();
					const aim = scene.controls.target.clone();
					const slide = distance => {
						scene.camera.position.copy(start).addScaledVector(ahead, distance);
						scene.controls.target.copy(aim).addScaledVector(ahead, distance);
						scene.camera.updateMatrixWorld();
						return point.clone().project(scene.camera).y;
					};
					let near = -400;
					let far = 400;
					for(let halving = 0; halving < 40; halving++) {
						const middle = (near + far) / 2;
						if(slide(middle) > low) {
							near = middle;
						} else {
							far = middle;
						}
					}
					slide(near);
					scene.stop.keep(scene.camera.position, scene.controls.target);
					scene.followCamera();
				}

				const projected = point.clone().project(scene.camera);
				const [x, y] = [(projected.x + 1) / 2 * width, (1 - projected.y) / 2 * height];
				const distant = scene.controls.getDistance();

				// Le premier cran où l\'œil est dans le dépôt, 0 s\'il n\'y entre jamais
				let entered = 0;
				for(let step = burst; step <= 120; step += burst) {
					for(let notch = 0; notch < burst; notch++) {
						wheel(scene, x, y, -100);
					}
					scene.followCamera();
					if(entered === 0 && kept.containsPoint(scene.camera.position)) {
						entered = step;
					}
				}

				settle(scene);

				const seen = point.clone().project(scene.camera);
				const stopped = scene.camera.position.clone();
				const room = getRoom(scene.camera, box);
				const reach = getReach(scene.camera.position, scene.controls.target, box);

				// Insister : quarante crans de plus au même point
				for(let notch = 0; notch < 40; notch++) {
					wheel(scene, x, y, -100);
					scene.followCamera();
				}

				return {
					entered,
					advanced: distant - scene.controls.getDistance(),
					gap: box.distanceToPoint(stopped),
					reach,
					seen: Math.abs(seen.x) <= 1 && Math.abs(seen.y) <= 1 && seen.z < 1,
					recoil: scene.controls.getDistance(),
					room,
					insisted: scene.camera.position.distanceTo(stopped)
				};
			};

			emit({
				reachMax: TownStop.REACH,
				back: zoom(new THREE.Vector3(middle.x, box.max.y, box.min.z + 1)),
				roof: zoom(new THREE.Vector3(middle.x, box.max.y, middle.z)),
				wall: zoom(new THREE.Vector3(middle.x, 2, box.max.z)),
				side: zoom(new THREE.Vector3(box.max.x, box.max.y / 2, middle.z)),
				burst: zoom(new THREE.Vector3(middle.x, box.max.y, middle.z), 40),
				bottom: zoom(new THREE.Vector3(middle.x, box.max.y, middle.z), 1, depot, -.8),
				lower: zoom(new THREE.Vector3(middle.x, box.max.y, middle.z), 1, depot, -.55),
				stateBottom: zoom(roof.getCenter(new THREE.Vector3()).setY(roof.max.y), 1, state, -.8),
				square: zoom(new THREE.Vector3(0, 0, 0)),
				wide: zoom(counter.getCenter(new THREE.Vector3()).setY(counter.max.y), 1, customers, null, [1854, 900]),
				state: zoom(roof.getCenter(new THREE.Vector3()).setY(roof.max.y), 1, state),
				steep: approach(35),
				flat: approach(20)
			});
		');

		foreach(['back' => 'le fond du toit', 'roof' => 'le milieu du toit', 'wall' => 'le bas du mur', 'side' => 'le côté', 'burst' => 'le milieu du toit à quarante crans par image'] as $key => $label) {
			$this->assertEquals(0, $result[$key]['entered'] ?? -1, 'la molette sur '.$label.' n\'entre jamais dans le dépôt (au cran '.($result[$key]['entered'] ?? -1).')');
			$this->assertTrue(($result[$key]['reach'] ?? INF) <= $result['reachMax'], 'arrêté devant '.$label.', l\'œil est à portée du dépôt ('.round($result[$key]['reach'] ?? INF, 1).' m)');
			$this->assertTrue($result[$key]['seen'] ?? FALSE, 'arrêté, l\'œil voit encore '.$label);
			$this->assertTrue(($result[$key]['insisted'] ?? 1) < .01, 'arrêté devant '.$label.', quarante crans de plus ne font pas avancer l\'œil ('.round($result[$key]['insisted'] ?? 1, 2).' m)');
		}

		foreach(['wall' => 'le bas du mur', 'side' => 'le côté'] as $key => $label) {
			$this->assertTrue(abs(($result[$key]['gap'] ?? 0) - 1) < .02, 'visé par '.$label.', l\'œil s\'arrête à 1 m du dépôt ('.round($result[$key]['gap'] ?? 0, 2).' m)');
		}

		foreach(['roof' => 'le milieu du toit', 'burst' => 'le milieu du toit à quarante crans par image'] as $key => $label) {
			$this->assertTrue(($result[$key]['room'] ?? 0) >= .15, 'visé par '.$label.', l\'œil s\'arrête quand le bâtiment occupe encore 15 % du cadre au moins ('.round(($result[$key]['room'] ?? 0) * 100).' %)');
		}

		$this->assertEquals(0, $result['wide']['entered'] ?? -1, 'la molette sur le toit des clients, dans un cadre large, n\'y entre jamais (au cran '.($result['wide']['entered'] ?? -1).')');
		// L'étal a une petite emprise, peu profonde sous un auvent bas : la règle d'arrêt, décidée le 2026-10-30, reste la même
		// pour lui, et sa borne est à 14 % quand celle des autres bâtiments reste à 15 %
		$this->assertTrue(($result['wide']['room'] ?? 0) >= .14, 'visé par le toit des clients dans un cadre large, l\'œil s\'arrête quand le bâtiment occupe encore 14 % du cadre au moins ('.round(($result['wide']['room'] ?? 0) * 100).' %)');
		$this->assertTrue(($result['wide']['insisted'] ?? 1) < .01, 'arrêté devant le toit des clients dans un cadre large, quarante crans de plus ne font pas avancer l\'œil ('.round($result['wide']['insisted'] ?? 1, 2).' m)');

		$this->assertTrue(($result['back']['room'] ?? 0) >= .1, 'visé par le fond du toit, l\'œil s\'arrête quand le bâtiment occupe encore 10 % du cadre au moins ('.round(($result['back']['room'] ?? 0) * 100).' %)');

		$this->assertEquals(0, $result['state']['entered'] ?? -1, 'la molette sur le milieu du toit de l\'État n\'y entre jamais (au cran '.($result['state']['entered'] ?? -1).')');
		$this->assertTrue(($result['state']['reach'] ?? INF) <= $result['reachMax'], 'arrêté au-dessus de l\'État, l\'œil est à portée ('.round($result['state']['reach'] ?? INF, 1).' m)');
		$this->assertTrue(($result['state']['room'] ?? 0) >= .05, 'arrêté au-dessus de l\'État, le bâtiment occupe encore 5 % du cadre au moins ('.round(($result['state']['room'] ?? 0) * 100).' %)');
		$this->assertTrue(($result['state']['insisted'] ?? 1) < .01, 'arrêté au-dessus de l\'État, quarante crans de plus ne font pas avancer l\'œil ('.round($result['state']['insisted'] ?? 1, 2).' m)');

		foreach(['steep' => 35, 'flat' => 20] as $key => $pitch) {
			$this->assertTrue(($result[$key]['reach'] ?? INF) <= $result['reachMax'], 'descendu à '.$pitch.'° vers le toit de l\'État, l\'œil ne s\'arrête qu\'une fois à portée ('.round($result[$key]['reach'] ?? INF, 1).' m)');
		}

		foreach(['bottom' => 'du dépôt au bas du cadre', 'lower' => 'du dépôt au quart bas du cadre', 'stateBottom' => 'de l\'État au bas du cadre'] as $key => $label) {
			$this->assertTrue(($result[$key]['advanced'] ?? 0) > 10, 'la molette sur le toit '.$label.' approche l\'œil ('.round($result[$key]['advanced'] ?? 0, 1).' m)');
			$this->assertEquals(0, $result[$key]['entered'] ?? -1, 'la molette sur le toit '.$label.' n\'y entre jamais (au cran '.($result[$key]['entered'] ?? -1).')');
			$this->assertTrue(($result[$key]['reach'] ?? INF) <= $result['reachMax'], 'arrêté au-dessus du toit '.$label.', l\'œil est à portée ('.round($result[$key]['reach'] ?? INF, 1).' m)');
			$this->assertTrue(($result[$key]['insisted'] ?? 1) < .01, 'arrêté au-dessus du toit '.$label.', quarante crans de plus ne font pas avancer l\'œil ('.round($result[$key]['insisted'] ?? 1, 2).' m)');
		}

		$this->assertTrue(abs(($result['square']['recoil'] ?? 0) - 4) < .01, 'sur la place du cochon, rien ne bute : l\'œil va jusqu\'à 4 m ('.round($result['square']['recoil'] ?? 0, 2).' m)');
		$this->assertEquals(0, $result['square']['entered'] ?? -1, 'sur la place du cochon, l\'œil n\'entre pas dans le dépôt');

	}

	/**
	 * Un glissé ou une rotation gardent le recul : poussés contre un mur, ils ne perdent que ce qui les y pousse et longent
	 * le mur, sans y coller. Le glissé est posé comme `MapControls` le fait, l\'œil et ce qu\'il vise déplacés d\'autant sur le
	 * sol ; la rotation tourne l\'œil autour de ce qu\'il vise.
	 */
	public function testDragSlidesAlongTheWall(): void {

		$result = $this->run('
			const box = new THREE.Box3(new THREE.Vector3(-64.5, 0, -52.6), new THREE.Vector3(-41.7, 15.3, -33.2));
			const walls = new TownWalls(THREE, null);
			walls.add(new THREE.Mesh(new THREE.BoxGeometry(22.8, 15.3, 19.4).translate(-53.1, 7.65, -42.9)));
			const scene = create({ walls });
			const kept = box.clone().expandByScalar(TownStop.GAP - .01);

			// L\'œil à 3 m du sol et 6 m devant la façade, au sud, qui vise le sol 4 m devant lui vers le nord
			scene.held = null;
			scene.controls.target.set(-60, 0, box.max.z + 2);
			scene.camera.position.set(-60, 3, box.max.z + 6);
			scene.camera.lookAt(scene.controls.target);
			scene.stop.keep(scene.camera.position, scene.controls.target);

			let entered = false;
			const drag = (dx, dz, steps) => {
				for(let step = 0; step < steps; step++) {
					scene.controls.target.x += dx;
					scene.controls.target.z += dz;
					scene.camera.position.x += dx;
					scene.camera.position.z += dz;
					scene.followCamera();
					entered = entered || kept.containsPoint(scene.camera.position);
				}
				return scene.camera.position.clone();
			};

			const start = scene.camera.position.clone();
			const pushed = drag(.3, -.3, 40);
			const along = drag(.3, 0, 20);

			// Une rotation qui amène l\'œil contre le côté est du dépôt, autour d\'un point visé au sol à l\'est
			scene.controls.target.set(box.max.x + 3, 0, -42.9);
			scene.camera.position.set(box.max.x + 8, 3, -42.9);
			scene.stop.keep(scene.camera.position, scene.controls.target);
			for(let step = 0; step < 60; step++) {
				scene.camera.position.sub(scene.controls.target).applyAxisAngle(new THREE.Vector3(0, 1, 0), Math.PI / 60).add(scene.controls.target);
				scene.followCamera();
				entered = entered || kept.containsPoint(scene.camera.position);
			}

			emit({ entered, wall: box.max.z + TownStop.GAP, pushed: [pushed.x - start.x, pushed.z], along: along.x - pushed.x, target: scene.controls.target.y });
		');

		$this->assertFalse($result['entered'] ?? TRUE, 'ni le glissé ni la rotation n\'entrent dans le dépôt');
		$this->assertTrue(abs(($result['pushed'][1] ?? 0) - ($result['wall'] ?? 1)) < .01, 'poussé en biais contre la façade, l\'œil s\'arrête à 1 m d\'elle');
		$this->assertTrue(abs(($result['pushed'][0] ?? 0) - 12) < .01, 'et longe la façade de tout ce qui ne l\'y pousse pas ('.round($result['pushed'][0] ?? 0, 2).' m sur 12)');
		$this->assertTrue(abs(($result['along'] ?? 0) - 6) < .01, 'glissé le long de la façade, il ne colle pas ('.round($result['along'] ?? 0, 2).' m sur 6)');
		$this->assertTrue(abs($result['target'] ?? 1) < 1e-9, 'ce que la caméra vise reste au sol');

	}

	/**
	 * La vue reste tenue tant qu'aucun geste ne prend la caméra : un clic, appui puis relâché sans glisser, n'y change rien,
	 * pas plus que l'appui, que `MapControls` annonce. Un glissé de plus de 5 pixels, comme à la maquette, la molette ou un second doigt la
	 * prennent, et « Vue d'ensemble » se montre. Le bouton mène à la vue d'ensemble, qui se tient à son tour, et se cache.
	 */
	public function testOnlyAGestureTakesTheCamera(): void {

		$result = $this->run('
			const gesture = steps => {
				const scene = create();
				steps.forEach(([type, init]) => scene.renderer.domElement.dispatchEvent(pointer(type, init)));
				return [scene.held, scene.overviewButton.classList.contains("hide")];
			};

			const down = { pointerId: 1, button: 0, buttons: 1, clientX: 500, clientY: 400, isPrimary: true };

			const scene = create();
			const opening = [scene.held, scene.overviewButton.classList.contains("hide")];

			scene.showOverview();
			const overview = [scene.held, scene.overviewButton.classList.contains("hide"), scene.controls.target.distanceTo(scene.poses.overview.target), scene.camera.position.distanceTo(scene.poses.overview.position)];

			scene.renderer.domElement.dispatchEvent(wheelEvent(500, 400, 100));
			const wheeled = [scene.held, scene.overviewButton.classList.contains("hide")];

			emit({
				opening, overview, wheeled,
				pressed: gesture([["pointerdown", down]]),
				clicked: gesture([["pointerdown", down], ["pointermove", { ...down, clientX: 504 }], ["pointerup", { ...down, buttons: 0 }]]),
				dragged: gesture([["pointerdown", down], ["pointermove", { ...down, clientX: 506 }]]),
				turned: gesture([["pointerdown", { ...down, button: 2, buttons: 2 }], ["pointermove", { ...down, button: 2, buttons: 2, clientY: 406 }]]),
				pinched: gesture([["pointerdown", { ...down, pointerType: "touch" }], ["pointerdown", { ...down, pointerId: 2, pointerType: "touch", isPrimary: false, clientX: 600 }]])
			});
		');

		$this->assertEquals(['start', FALSE], $result['opening'] ?? NULL, 'à l\'ouverture, le départ est tenu et « Vue d\'ensemble » se montre');
		$this->assertEquals(['start', FALSE], $result['pressed'] ?? NULL, 'l\'appui, que MapControls annonce, ne prend pas la caméra');
		$this->assertEquals(['start', FALSE], $result['clicked'] ?? NULL, 'un clic qui glisse de 4 pixels non plus : il ouvre une fiche');
		$this->assertEquals([NULL, FALSE], $result['dragged'] ?? NULL, 'un glissé de 6 pixels la prend');
		$this->assertEquals([NULL, FALSE], $result['turned'] ?? NULL, 'le clic droit glissé aussi');
		$this->assertEquals([NULL, FALSE], $result['pinched'] ?? NULL, 'un second doigt aussi');

		[$held, $hidden, $target, $position] = $result['overview'] ?? [NULL, FALSE, 1, 1];

		$this->assertEquals(['overview', TRUE], [$held, $hidden], 'le bouton mène à la vue d\'ensemble, qui se tient, et se cache');
		$this->assertTrue($target < .001 and $position < .001, 'la caméra est à la pose de la vue d\'ensemble');
		$this->assertEquals([NULL, FALSE], $result['wheeled'] ?? NULL, 'la molette prend la caméra, et le bouton revient');

	}

	/**
	 * Ce que la caméra vise reste au sol, dans la boite des coins de la vue d'ensemble élargie de `BOUND` mètres : ramené dans
	 * la borne, il déplace l'œil d'autant, sans changer ni l'angle ni le recul.
	 */
	public function testTargetStaysInTheBound(): void {

		$result = $this->run('
			const scene = create();
			scene.followCamera();

			const offset = scene.camera.position.clone().sub(scene.controls.target);
			scene.controls.target.set(5000, 30, -5000);
			scene.camera.position.copy(scene.controls.target).add(offset);
			scene.followCamera();

			const { min, max } = scene.bound;
			const target = scene.controls.target;

			emit({
				corner: [target.x - max.x, target.y, target.z - min.z].map(value => Math.round(value * 1000) / 1000),
				offset: scene.camera.position.clone().sub(target).distanceTo(offset),
				bound: [min.x, max.x].map(value => Math.round(value * 1000) / 1000),
				corners: [Math.min(...scene.poses.overview.corners.map(([x]) => x)), Math.max(...scene.poses.overview.corners.map(([x]) => x))]
			});
		');

		$this->assertEquals([0, 0, 0], $result['corner'] ?? NULL, 'une cible partie au nord-est revient au coin de la borne, au sol');
		$this->assertTrue(($result['offset'] ?? 1) < .5, 'l\'œil suit la cible, à l\'angle et au recul près que l\'amorti laisse ('.round($result['offset'] ?? 1, 3).' m)');
		$this->assertEquals([($result['corners'][0] ?? 0) - 40, ($result['corners'][1] ?? 0) + 40], $result['bound'] ?? NULL, 'la borne est la vue d\'ensemble élargie de 40 m');

	}

	/**
	 * Chaque image règle sur le recul le plan proche et la brume. Le plan proche est à 50 cm de près, pour approcher un mur,
	 * et à un mètre pour 630 m de recul au-delà, où la terre, l'herbe et les rubans, à quelques centimètres l'un de l'autre,
	 * se séparent encore dans le tampon de profondeur ; la projection le prend à l'image même.
	 */
	public function testEachFrameFollowsTheRecoil(): void {

		$result = $this->run('
			const scene = create();

			const at = distance => {
				const direction = scene.camera.position.clone().sub(scene.controls.target).normalize();
				scene.camera.position.copy(scene.controls.target).addScaledVector(direction, distance);
				scene.followCamera();
				const projected = new THREE.PerspectiveCamera(scene.camera.fov, scene.camera.aspect, scene.camera.near, scene.camera.far);
				return {
					near: Math.round(scene.camera.near * 1000) / 1000,
					projected: projected.projectionMatrix.equals(scene.camera.projectionMatrix),
					fog: [scene.scene.fog.near, scene.scene.fog.far].map(Math.round),
					expected: TownScene.getFog(distance).map(Math.round)
				};
			};

			emit({ close: at(4), start: at(630), far: at(1260) });
		');

		$this->assertEquals(.5, $result['close']['near'] ?? NULL, 'à 4 m, le plan proche est à 50 cm');
		$this->assertEquals(1, $result['start']['near'] ?? NULL, 'à 630 m, à un mètre');
		$this->assertEquals(2, $result['far']['near'] ?? NULL, 'à 1 260 m, à deux mètres');

		foreach(['close' => '4', 'start' => '630', 'far' => '1 260'] as $key => $label) {
			$this->assertTrue($result[$key]['projected'] ?? FALSE, 'à '.$label.' m, la projection de l\'image prend ce plan proche');
			$this->assertEquals($result[$key]['expected'] ?? NULL, $result[$key]['fog'] ?? [], 'à '.$label.' m, la brume est celle de ce recul');
		}


	}

	/**
	 * Au plus grand recul, une fois et demie la vue d'ensemble, à quatre formes de canevas, sans plan, avec le champ de la 7
	 * et avec un champ trois fois plus large : le départ est plus près que ce recul, et la caméra n'y saute pas au premier
	 * geste ; la brume commence derrière le coin le plus lointain de la vue d'ensemble et finit après avoir commencé ; le plan
	 * lointain est derrière sa fin, et la prairie va jusqu'à lui depuis l'œil posé au-dessus de tout point de la borne.
	 */
	public function testFarthestRecoilStaysInTheFog(): void {

		$result = $this->run('
			const cases = [];

			[["sans plan", null], ["la 7", SEVEN], ["un champ trois fois plus large", TownScene.getBox(-2021, -101, -225, 178, 0)]].forEach(([name, field]) => {
				[[1422, 812], [1151, 736], [736, 600], [360, 300]].forEach(([width, height]) => {

					const scene = create({ width, height, field });
					const farthest = scene.controls.maxDistance;
					const direction = TownScene.getDirection(THREE, "overview");
					const eye = scene.poses.overview.target.clone().addScaledVector(direction, farthest);
					const corner = Math.max(...scene.poses.overview.corners.map(corner => eye.distanceTo(new THREE.Vector3(...corner))));
					const [start, end] = TownScene.getFog(farthest);

					// L\'œil le plus loin du milieu : au-dessus d\'un coin de la borne, à tout le recul
					const reach = Math.max(...[scene.bound.min, scene.bound.max].flatMap(({ x, z }) => [Math.abs(x), Math.abs(z)])) + farthest;

					cases.push({ name, width, start: scene.poses.start.distance, farthest, corner, fog: [start, end], far: scene.camera.far, grass: scene.grass.scale.x - reach });

				});
			});

			emit(cases);
		');

		$this->assertEquals(12, count($result), 'trois scènes à quatre canevas');

		foreach($result as ['name' => $name, 'width' => $width, 'start' => $start, 'farthest' => $farthest, 'corner' => $corner, 'fog' => [$fogStart, $fogEnd], 'far' => $far, 'grass' => $grass]) {

			$case = $name.', à '.$width.' px';

			$this->assertTrue($start <= $farthest, $case.', le départ ('.round($start).' m) est sous le plus grand recul ('.round($farthest).' m)');
			$this->assertTrue($corner < $fogStart, $case.', le coin le plus lointain de la vue d\'ensemble ('.round($corner).' m) est avant la brume ('.round($fogStart).' m)');
			$this->assertTrue($fogStart < $fogEnd, $case.', la brume finit après avoir commencé');
			$this->assertTrue($fogEnd <= $far, $case.', le plan lointain ('.round($far).' m) est derrière la fin de la brume ('.round($fogEnd).' m)');
			$this->assertTrue($grass >= $far - .001, $case.', la prairie s\'étend au-delà du plan lointain depuis l\'œil le plus loin du milieu');

		}

	}

	/**
	 * Une fiche ouverte à droite d'un canevas d'au moins `SHEET_BESIDE` pixels prend sa largeur et `SHEET_ROOM` pixels du
	 * cadre : la place y glisse au même rythme par seconde à toute cadence d'image, le quart de l'écart par image à 60
	 * images par seconde, et d'un coup sous `SHEET_SNAP` pixels ou sans
	 * animation. La caméra tenue suit le cadre, celle qu'un geste a prise reste où elle est. Une fiche passée à gauche, un
	 * canevas plus étroit ou une fiche fermée ne prennent rien.
	 */
	public function testSheetRoomGlides(): void {

		$result = $this->run('
			// Les places successives, une image toutes les `delta` secondes
			const glide = (scene, width, delta = 1 / 60) => {
				scene.sheetWidths.set("place", width);
				const steps = [scene.sheetRoom];
				for(let step = 0; step < 40; step++) {
					scene.glideSheet(delta);
					if(scene.sheetRoom === steps.at(-1)) {
						break;
					}
					steps.push(scene.sheetRoom);
				}
				return steps.map(value => Math.round(value * 100) / 100);
			};

			const held = create();
			const start = held.camera.position.clone();
			const opened = glide(held, 320);
			const slow = glide(create(), 320, .1);
			const followed = held.camera.position.distanceTo(held.poses.start.position);
			const moved = held.camera.position.distanceTo(start);
			const closed = glide(held, 0);

			const free = create();
			free.release();
			const position = free.camera.position.clone();
			glide(free, 320);

			const still = create({ moving: false });
			const left = create();
			left.size.sheetLeft = true;
			const narrow = create({ width: TownScene.SHEET_BESIDE - 1 });

			emit({
				opened, slow, closed, followed, moved, kept: free.camera.position.distanceTo(position), reframed: free.poses.start.position.distanceTo(position),
				still: glide(still, 320), left: glide(left, 320), narrow: glide(narrow, 320)
			});
		');

		$opened = $result['opened'] ?? [];

		$this->assertEquals(round(344 * (1 - exp(-17 / 60)), 2), $opened[1] ?? NULL, 'la place glisse du quart de l\'écart à la première image, à 60 images par seconde');
		$this->assertTrue(abs(($result['slow'][1] ?? 0) - ($opened[6] ?? 0)) < .05, 'à 10 images par seconde, elle en est au même point au bout d\'un dixième de seconde ('.($result['slow'][1] ?? '?').' et '.($opened[6] ?? '?').', mutant : un pas par image)');
		$this->assertEquals(344, end($opened), 'jusqu\'à la largeur de la fiche et 24 px');
		$this->assertTrue(count($opened) > 10 and count($opened) < 25, 'en une vingtaine d\'images ('.count($opened).')');
		$this->assertEquals(0, end($result['closed']), 'la fiche fermée rend sa place');
		$this->assertTrue(($result['followed'] ?? 1) < .001 and ($result['moved'] ?? 0) > 1, 'la caméra tenue suit le cadre');
		$this->assertTrue(($result['kept'] ?? 1) < .001 and ($result['reframed'] ?? 0) > 1, 'la caméra prise reste où elle est, et le cadre de la vue se refait');
		$this->assertEquals([0, 344], $result['still'] ?? NULL, 'sans animation, d\'un coup');
		$this->assertEquals([0], $result['left'] ?? NULL, 'une fiche à gauche ne prend rien à droite');
		$this->assertEquals([0], $result['narrow'] ?? NULL, 'un canevas étroit non plus : la fiche couvre la scène');

	}

	/**
	 * La fiche du palais de l'État, ouverte par un clic sur le palais ou sur son étiquette, ne bouge pas la caméra, comme
	 * celle de tout autre lieu, ni à l'ouverture ni à la fermeture : la vue de départ, la vue d'ensemble ou la place où un
	 * pivot et la molette l'avaient laissée restent, et la vue tenue avec elles.
	 */
	public function testStateSheetLeavesTheCamera(): void {

		$result = $this->run('
			const pose = scene => ({ held: scene.held, target: scene.controls.target.clone(), position: scene.camera.position.clone() });
			const gap = (scene, { target, position }) => Math.max(scene.controls.target.distanceTo(target), scene.camera.position.distanceTo(position));

			const start = create();

			const overview = create();
			overview.showOverview();

			// Un pivot au clic droit, puis la molette
			const free = create();
			const turn = { pointerId: 1, button: 2, buttons: 2, clientX: 500, clientY: 400, isPrimary: true };
			free.renderer.domElement.dispatchEvent(pointer("pointerdown", turn));
			free.renderer.domElement.dispatchEvent(pointer("pointermove", { ...turn, clientX: 620 }));
			free.renderer.domElement.dispatchEvent(pointer("pointerup", { ...turn, buttons: 0 }));
			wheel(free, 900, 300, -400);
			settle(free);

			const read = scene => {
				const before = pose(scene);
				scene.showPlace(TownPlaces.STATE);
				const opened = [scene.held, gap(scene, before)];
				scene.showPlace(TownPlaces.STATE);
				const again = [scene.held, gap(scene, before)];
				scene.showPlace(TownPlaces.ASSOCIATES);
				scene.showPlace(null);
				return { before: before.held, opened, again, closed: [scene.held, gap(scene, before)], moved: before.position.distanceTo(scene.poses.start.position) };
			};

			emit({ start: read(start), overview: read(overview), free: read(free) });
		');

		foreach(['start' => 'depuis la vue de départ', 'overview' => 'depuis la vue d\'ensemble', 'free' => 'depuis la place où un geste a laissé la caméra'] as $key => $label) {

			['before' => $before, 'opened' => $opened, 'again' => $again, 'closed' => $closed] = $result[$key] ?? ['before' => '', 'opened' => ['', 1], 'again' => ['', 1], 'closed' => ['', 1]];

			foreach(['opened' => [$opened, 'la fiche de l\'État ouverte'], 'again' => [$again, 'rouverte par un second clic'], 'closed' => [$closed, 'une autre fiche ouverte puis fermée']] as [[$held, $gap], $moment]) {
				$this->assertEquals($before, $held, $label.', '.$moment.', la caméra tient la même vue');
				$this->assertTrue($gap < 1e-9, $label.', '.$moment.', elle n\'a pas bougé ('.round($gap, 4).' m)');
			}

		}

		$this->assertEquals(['start', 'overview', NULL], array_column($result, 'before'), 'les trois cas partent bien de la vue de départ, de la vue d\'ensemble et d\'une caméra libre');
		$this->assertTrue(($result['free']['moved'] ?? 0) > 1, 'le pivot et la molette ont mené la caméra loin de la vue de départ');

	}

	/**
	 * Tout geste du doigt posé sur le plateau est à la scène, comme au plan 3D : le canevas garde le `none` de `MapControls`,
	 * une étiquette porte le même, et le bourg ne retient aucun `touchmove`, qu'un `pan-y` rendait nécessaire. Avec `pan-y`,
	 * `touch-action` se décidant au premier doigt, la page défilait à deux doigts quand le second se posait en retard.
	 */
	public function testFingersOnTheBoardNeverScrollThePage(): void {

		$result = $this->run('
			const scene = create();
			const move = (element, fingers) => {
				const event = Object.assign(new Event("touchmove", { cancelable: true }), { touches: Array.from({ length: fingers }, (_, index) => ({ identifier: index })) });
				element.dispatchEvent(event);
				return event.defaultPrevented;
			};

			emit({
				action: scene.renderer.domElement.style.touchAction,
				canvas: [move(scene.renderer.domElement, 1), move(scene.renderer.domElement, 2)]
			});
		');

		$this->assertEquals('none', $result['action'] ?? NULL, 'le canevas garde le none de MapControls');
		$this->assertEquals([FALSE, FALSE], $result['canvas'] ?? NULL, 'le bourg ne retient aucun touchmove sur le canevas');

		// Le navigateur lit touch-action dans la feuille, que node ne charge pas : les règles de l'étiquette se lisent à leur source
		preg_match_all('/#town-scene \.town-scene-label \{([^}]*)\}/', file_get_contents(LIME_DIRECTORY.'/accounting/town/static/css/town.css'), $rules);
		preg_match_all('/^\s*touch-action:\s*([a-z-]+);/m', implode("\n", $rules[1]), $actions);

		$this->assertEquals(['none'], $actions[1], 'une étiquette prend le geste comme le canevas');

	}

	/**
	 * Le cadre se refait à chaque image où la fiche glisse, une vingtaine d'images à chaque ouverture : sur un bourg et un
	 * champ de mille coins, son temps médian reste sous le quart d'une image et son pire sous une image à 60 par seconde, une
	 * fois node chauffé, y compris sur une machine que d'autres tests chargent.
	 */
	public function testFramingIsCheap(): void {

		$result = $this->run('
			const scene = create();
			const many = count => Array.from({ length: count }, (_, index) => [Math.cos(index) * 200, index % 7, Math.sin(index * 1.3) * 200]);
			scene.poses = TownScene.getPoses(THREE, many(600), many(400).map(([x, y, z]) => [x - 500, 0, z]));
			scene.room = 200;

			const times = Array.from({ length: 45 }, () => {
				const begin = performance.now();
				scene.setPoses();
				return performance.now() - begin;
			}).slice(5).sort((a, b) => a - b);

			emit({ median: times[times.length / 2], worst: times.at(-1) });
		');

		$this->assertTrue(($result['median'] ?? 99) < 4, 'un cadre prend '.round($result['median'] ?? 99, 3).' ms en temps médian');
		$this->assertTrue(($result['worst'] ?? 99) < 16, 'et '.round($result['worst'] ?? 99, 3).' ms au pire');

	}

	private function run(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(value));

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {
				const { readFileSync } = await import("node:fs");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");
				const { MapControls } = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.MapControls.js");

				const document = { addEventListener() {} };
				const { TownScene, TownPlaces, TownWalls, TownStop } = new Function("document", readFileSync(directory + "/accounting/town/static/js/town.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townVehicles.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townCurves.js", "utf8") + "; return { TownScene, TownPlaces, TownWalls, TownStop };")(document);

				// La fiche ouverte se montre par `scrollIntoView()`, sans animation pour qui l\'a coupée
				globalThis.matchMedia = () => ({ matches: true });

				// Le canevas d\'une fenêtre de 1854 px, et un canevas factice qui reçoit les évènements que MapControls écoute
				const [WIDTH, HEIGHT] = [1422, 812];

				class Canvas extends EventTarget {

					constructor(width, height) {
						super();
						this.style = {};
						this.clientWidth = width;
						this.clientHeight = height;
						this.root = new EventTarget();
					}

					getRootNode() {
						return this.root;
					}

					getBoundingClientRect() {
						return { left: 0, top: 0, width: this.clientWidth, height: this.clientHeight };
					}

					setPointerCapture() {}

					releasePointerCapture() {}

				}

				// Les évènements de node n\'ont pas les champs du pointeur : ils se posent sur un évènement nu
				const pointer = (type, init) => Object.assign(new Event(type, { cancelable: true }), { pointerType: "mouse", ctrlKey: false, shiftKey: false, metaKey: false, ...init });
				const wheelEvent = (x, y, deltaY) => Object.assign(new Event("wheel", { cancelable: true }), { clientX: x, clientY: y, deltaY, deltaMode: 0, ctrlKey: false });

				// Un bourg et un champ aux dimensions de ceux de la 7, en coins de leurs boites
				const TOWN = TownScene.getBox(-217, 124, -110, 125, 10);
				const SEVEN = TownScene.getBox(-741, -101, -225, 178, 0);

				// Une scène réduite à sa caméra, posée comme `draw()` et le premier `resize()` la posent
				// `walls` porte les boites des bâtiments, où l\'œil n\'entre pas (`TownStop`)
				const create = ({ width = WIDTH, height = HEIGHT, field = SEVEN, moving = true, walls = { boxes: [], shown: [] } } = {}) => {

					const hidden = new Set(["hide"]);
					const scene = Object.assign(Object.create(TownScene.prototype), {
						three: { THREE },
						renderer: { domElement: new Canvas(width, height) },
						camera: new THREE.PerspectiveCamera(TownScene.FOV, width / height, TownScene.NEAR.floor),
						scene: { fog: new THREE.Fog(0xcfe6f2) },
						stop: new TownStop(THREE, walls),
						poses: TownScene.getPoses(THREE, TOWN, field),
						grass: new THREE.Mesh(new THREE.PlaneGeometry(2, 2).rotateX(-Math.PI / 2)),
						shift: new THREE.Vector3(),
						held: "start",
						phone: true,
						widening: 0,
						size: { width, height, below: 0, above: 0, sheetLeft: false },
						room: 0,
						sheetRoom: 0,
						sheetWidths: new Map(),
						moving,
						pointer: null,
						overviewButton: { classList: { contains: name => hidden.has(name), toggle: (name, on) => on ? hidden.add(name) : hidden.delete(name) } },
						obstaclesStale: false,
						drawnField: false,
						place: null,
						placeSheet: { classList: { toggle() {} }, scrollIntoView() {} },
						sheets: { render() {} },
						container: { qs: () => ({ scrollIntoView() {} }) }
					});

					scene.bound = TownScene.getBound(THREE, scene.poses.overview.corners);
					scene.mountControls({ MapControls });

					// L\'appui que `bind()` relève sur le canevas
					scene.renderer.domElement.addEventListener("pointerdown", event => scene.pointer = event.isPrimary ? [event.clientX, event.clientY] : null);
					scene.bindCamera(scene.renderer.domElement);

					scene.setPoses();
					scene.placeCamera();
					scene.showOverviewButton();

					return scene;

				};

				const wheel = (scene, x, y, deltaY) => scene.renderer.domElement.dispatchEvent(wheelEvent(x, y, deltaY));

				// Les images qu\'il faut à l\'amorti pour s\'éteindre
				const settle = scene => {
					for(let step = 0; step < 200; step++) {
						scene.followCamera();
					}
				};

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve la caméra');

	}

}
?>
