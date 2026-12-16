<?php
namespace scene;

/**
 * Les contrôles de la vue à deux doigts (`static/js/controls.js`), éprouvés sous node sur la vraie bibliothèque de three, avec un
 * canevas factice qui reçoit les évènements tactiles comme le navigateur les remet aux contrôles. Chaque geste se joue deux fois,
 * sur la sous-classe et sur `MapControls` de three tel quel, réglés comme la scène du plan (`production/map/static/js/scene.js`),
 * l'amorti coupé pour lire la vue au lever des doigts.
 *
 * Les doigts bougent l'un après l'autre, comme le navigateur remet leurs mouvements : c'est ce qui fait varier le milieu des
 * doigts pendant un pincement, et tourner la vue de three. `screen` est l'angle dont la carte a tourné à l'écran, y vers le bas
 * comme pour les doigts, donc positif dans le sens des aiguilles d'une montre.
 *
 * Aucune écriture, aucune base ouverte.
 *
 * Lancement : dev/test package=scene file=Controls
 */
class ControlsTest extends \Test {

	// Les écarts admis entre deux nombres flottants que les deux contrôles calculent par des chemins différents
	const float EPSILON = 0.000001;

	// La vue après un geste qui ne fait rien
	const array STILL = ['yaw' => 0.0, 'pitch' => 0.0, 'zoom' => 1.0, 'target' => 0.0, 'screen' => 0.0];

	// En degrés, la torsion des gestes joués, et le seuil de controls.js (`TWIST`) que le cap ne rattrape pas
	const float TWIST_DEGREES = 40.0;
	const float TWIST_THRESHOLD = 10.0;

	private static ?array $results = NULL;

	public function testThumbPinchOnlyZooms(): void {

		['scene' => $scene, 'three' => $three] = $this->get('thumbPinch');

		$this->assertTrue($three['yaw'] !== 0.0, "three tourne la vue quand on pince en gardant le pouce immobile");
		$this->assertEquals(0.0, $scene['yaw'], "pincer en gardant le pouce immobile ne tourne pas la vue");
		$this->assertEquals(0.0, $scene['pitch'], "pincer en gardant le pouce immobile ne l'incline pas");
		$this->assertTrue(abs($scene['zoom'] - $three['zoom']) < self::EPSILON, "le zoom est celui de three, rattrapé depuis la pose du second doigt");

	}

	public function testSymmetricPinchZoomsLikeThree(): void {

		['scene' => $scene, 'three' => $three] = $this->get('symmetricPinch');

		$this->assertTrue($scene['zoom'] > 1, "écarter les doigts rapproche la vue");
		$this->assertTrue(abs($scene['zoom'] - $three['zoom']) < self::EPSILON, "aucun pixel perdu : le zoom final est celui de three");
		$this->assertEquals(0.0, $scene['yaw']);

	}

	public function testThumbTwistTurnsWithTheFingers(): void {

		['scene' => $scene, 'three' => $three] = $this->get('thumbTwist');

		$this->assertTrue($three['pitch'] !== 0.0, "three incline la vue quand on tord les doigts, ce que le geste d'une carte ne fait pas");
		$this->assertTrue(abs($scene['yaw'] - (self::TWIST_DEGREES - self::TWIST_THRESHOLD)) < self::EPSILON, "tordre les doigts de 40° tourne le cap de 30° : il suit leur angle au-delà des 10° du seuil");
		$this->assertTrue($scene['screen'] > 0, "la carte tourne à l'écran dans le sens des doigts");
		$this->assertEquals(0.0, $scene['pitch'], "tordre les doigts n'incline pas la vue");
		$this->assertTrue(abs($scene['zoom'] - 1) < self::EPSILON, "tordre les doigts sans les écarter ne zoome pas");

	}

	public function testTwistAroundTheSecondFingerTurns(): void {

		['scene' => $scene] = $this->get('secondFingerTwist');

		$this->assertTrue(abs($scene['yaw'] - (self::TWIST_DEGREES - self::TWIST_THRESHOLD)) < self::EPSILON, "tordre les doigts autour du second doigt posé, immobile, tourne le cap : leur écart ne varie pas, leur angle si");
		$this->assertEquals(0.0, $scene['pitch'], "sans incliner la vue, bien que leur milieu se déplace");

	}

	public function testSymmetricTwistTurnsWithTheFingers(): void {

		['scene' => $scene] = $this->get('symmetricTwist');

		$this->assertTrue(abs($scene['yaw'] + (self::TWIST_DEGREES - self::TWIST_THRESHOLD)) < self::EPSILON, "deux doigts qui tournent de 40° autour de leur milieu, l'un après l'autre, tournent le cap de 30° dans leur sens");
		$this->assertTrue($scene['screen'] < 0, "la carte tourne à l'écran dans le sens des doigts");
		$this->assertEquals(0.0, $scene['pitch']);

	}

	public function testFastTwistTurnsLikeASlowOne(): void {

		['scene' => $slow] = $this->get('thumbTwist');
		['scene' => $fast] = $this->get('fastTwist');

		$this->assertTrue(abs($fast['yaw'] - $slow['yaw']) < self::EPSILON, "une torsion de 40° en 100 ms, six images, tourne le cap autant qu'en quarante images");

	}

	public function testTwistAcrossTheHalfTurn(): void {

		['scene' => $scene] = $this->get('halfTurnTwist');

		$this->assertTrue(abs($scene['yaw'] - (self::TWIST_DEGREES - self::TWIST_THRESHOLD)) < self::EPSILON, "une torsion qui fait passer les doigts d'un côté à l'autre de l'horizontale tourne le cap comme une autre");

	}

	public function testPinchDriftDoesNotTurn(): void {

		['scene' => $scene, 'three' => $three] = $this->get('driftingPinch');

		$this->assertEquals(0.0, $scene['yaw'], "un pincement qui tord les doigts de 6° ne tourne pas le cap");
		$this->assertTrue(abs($scene['zoom'] - $three['zoom']) < self::EPSILON, "il zoome comme three");

	}

	public function testPinchAndTwistCombine(): void {

		['scene' => $scene, 'three' => $three] = $this->get('pinchTwist');

		$this->assertTrue($scene['zoom'] > 1 and abs($scene['zoom'] - $three['zoom']) < self::EPSILON, "pincer en tordant les doigts zoome comme three");
		$this->assertTrue(abs($scene['yaw'] - (self::TWIST_DEGREES - self::TWIST_THRESHOLD)) < self::EPSILON, "et tourne le cap en même temps");
		$this->assertEquals(0.0, $scene['pitch'], "sans incliner la vue");

	}

	public function testSideSlideDoesNothing(): void {

		['scene' => $scene, 'three' => $three] = $this->get('sideSlide');

		$this->assertTrue($three['zoom'] !== 1.0 and $three['yaw'] !== 0.0, "three zoome et tourne quand les deux doigts glissent ensemble de côté");
		$this->assertEquals(self::STILL, $scene, "glisser les deux doigts de côté ne fait rien");

	}

	public function testObliqueSideSlideDoesNothing(): void {

		['scene' => $scene] = $this->get('obliqueSlide');

		$this->assertEquals(self::STILL, $scene, "un glissé surtout de côté ne fait rien, sa part verticale non plus");

	}

	public function testSideThenVerticalSlideTilts(): void {

		['scene' => $scene] = $this->get('sideThenVertical');
		['scene' => $vertical] = $this->get('verticalSlide');

		$this->assertEquals(0.0, $scene['yaw'], "un glissé de côté suivi d'un glissé vertical ne tourne pas le cap");
		$this->assertEquals(1.0, $scene['zoom']);
		$this->assertTrue(abs($scene['pitch'] - $vertical['pitch']) < self::EPSILON, "le glissé vertical qui suit un glissé de côté incline autant que s'il était seul : le glissé de côté n'a rien décidé");

	}

	public function testVerticalSlideOnlyTilts(): void {

		['scene' => $scene, 'three' => $three] = $this->get('verticalSlide');

		$this->assertEquals(1.0, $scene['zoom'], "glisser les deux doigts vers le bas ne zoome pas");
		$this->assertEquals(0.0, $scene['yaw'], "glisser les deux doigts vers le bas ne tourne pas le cap");
		$this->assertTrue(abs($scene['pitch'] - $three['pitch']) < self::EPSILON, "l'inclinaison change autant que sous three");
		$this->assertTrue($scene['pitch'] !== 0.0);

	}

	public function testFastVerticalSlideOnlyTilts(): void {

		foreach(['fastVerticalSlide', 'quickVerticalSlide', 'lateVerticalSlide', 'lateFastVerticalSlide', 'easedLateVerticalSlide', 'twitchThenVerticalSlide'] as $gesture) {

			['scene' => $scene, 'three' => $three] = $this->get($gesture);

			$this->assertTrue(abs($scene['pitch'] - $three['pitch']) < self::EPSILON and $scene['pitch'] !== 0.0, "un glissé vertical rapide (".$gesture."), dont un doigt avance de plus que le seuil avant que l'autre ne suive, incline autant que sous three");
			$this->assertEquals(0.0, $scene['yaw'], "sans tourner le cap (".$gesture.")");
			$this->assertEquals(1.0, $scene['zoom'], "ni zoomer (".$gesture.")");

		}

	}

	public function testFastSideSlideDoesNothing(): void {

		['scene' => $scene] = $this->get('fastSideSlide');

		$this->assertEquals(self::STILL, $scene, "un glissé de côté rapide, 20 px par image, ne fait rien non plus");

	}

	public function testFastPinchesAndTwistZoomAndTurn(): void {

		['scene' => $thumb, 'three' => $thumbThree] = $this->get('fastThumbPinch');
		['scene' => $symmetric, 'three' => $symmetricThree] = $this->get('fastSymmetricPinch');
		['scene' => $twist] = $this->get('fastSymmetricTwist');

		$this->assertTrue(abs($thumb['zoom'] - $thumbThree['zoom']) < self::EPSILON and $thumb['yaw'] === 0.0, "un pincement rapide au pouce fixe, 20 px par image, zoome comme three sans tourner");
		$this->assertTrue(abs($symmetric['zoom'] - $symmetricThree['zoom']) < self::EPSILON and $symmetric['yaw'] === 0.0, "un pincement rapide des deux doigts, 12 px par image, zoome comme three sans tourner");
		$this->assertTrue(abs($twist['yaw'] + (self::TWIST_DEGREES - self::TWIST_THRESHOLD)) < self::EPSILON and $twist['pitch'] === 0.0, "une torsion rapide des deux doigts autour de leur milieu, en six images, tourne le cap de 30° sans incliner");

	}

	public function testVerticalSlideWithLooseFingersOnlyTilts(): void {

		['scene' => $scene] = $this->get('looseVerticalSlide');

		$this->assertEquals(1.0, $scene['zoom'], "deux doigts qui glissent vers le bas en s'écartant de 4 px ne zooment pas");
		$this->assertEquals(0.0, $scene['yaw']);
		$this->assertTrue($scene['pitch'] !== 0.0);

	}

	public function testObliqueSlideKeepsTheDominantTilt(): void {

		['scene' => $scene] = $this->get('obliqueTilt');

		$this->assertTrue($scene['pitch'] !== 0.0, "un glissé surtout vers le bas incline la vue");
		$this->assertEquals(0.0, $scene['yaw'], "la part de côté d'un glissé surtout vers le bas ne tourne pas le cap");

	}

	public function testTiltHoldsUntilAFingerLifts(): void {

		['scene' => $scene, 'tilted' => $tilted] = $this->get('tiltThenPinch');

		$this->assertTrue($tilted['pitch'] !== 0.0);
		$this->assertEquals($tilted, $scene, "un glissé vertical suivi d'un pincement tordu autour du milieu des doigts, sans les lever, ne zoome ni ne tourne");

	}

	public function testNothingMovesBelowTheThreshold(): void {

		['scene' => $scene, 'three' => $three] = $this->get('belowThreshold');

		$this->assertTrue($three['yaw'] !== 0.0, "three tourne dès le premier pixel");
		$this->assertEquals(self::STILL, $scene, "sous le seuil, la vue ne bouge pas");

	}

	public function testSlowPinchCatchesUp(): void {

		['scene' => $scene, 'three' => $three] = $this->get('slowPinch');

		$this->assertEquals(0.0, $scene['yaw'], "un pincement lent, pixel par pixel, ne tourne pas la vue");
		$this->assertTrue(abs($scene['zoom'] - $three['zoom']) < self::EPSILON, "les pixels parcourus sous le seuil sont rattrapés à la décision");

	}

	public function testPinchHoldsUntilAFingerLifts(): void {

		['scene' => $scene, 'pinched' => $pinched] = $this->get('pinchThenSlide');

		$this->assertEquals(0.0, $scene['yaw'], "un pincement suivi d'un glissé sans lever les doigts ne tourne pas la vue");
		$this->assertEquals(0.0, $scene['pitch'], "ni ne l'incline");
		$this->assertTrue($scene['zoom'] > 1 and abs($scene['zoom'] - $pinched['zoom']) < self::EPSILON, "le glissé qui suit le pincement ne change plus rien");

	}

	public function testLiftingAFingerChoosesAgain(): void {

		['scene' => $scene, 'pinched' => $pinched] = $this->get('liftThenSlide');

		$this->assertTrue($scene['pitch'] !== 0.0, "un doigt levé puis reposé laisse le geste suivant choisir ce qu'il fait, ici l'inclinaison");
		$this->assertTrue(abs($scene['zoom'] - $pinched['zoom']) < self::EPSILON, "le glissé qui suit ne zoome pas");

	}

	public function testForbiddenRotationIsNeverChosen(): void {

		['scene' => $scene, 'three' => $three] = $this->get('rotationForbidden');

		$this->assertEquals(0.0, $scene['yaw'], "une vue dont la rotation est coupée ne tourne pas");
		$this->assertEquals($three, $scene, "avec un seul geste permis, les deux doigts font ce que three fait");

	}

	public function testOneFingerIsThree(): void {

		['scene' => $scene, 'three' => $three] = $this->get('oneFinger');

		$this->assertTrue($scene['target'] > 0, "un doigt déplace la vue");
		$this->assertEquals($three, $scene, "un doigt seul fait exactement ce que three fait");

	}

	public function testBoardOneFingerIsThree(): void {

		['scene' => $scene, 'three' => $three] = $this->get('boardOneFinger');

		$this->assertTrue($scene['target'] > 0, "un doigt déplace le plateau");
		$this->assertEquals($three, $scene, "sur le plateau du jeu, un doigt seul fait exactement ce que three fait");

	}

	public function testBoardPinchZoomsLikeThree(): void {

		['scene' => $scene, 'three' => $three] = $this->get('boardPinch');

		$this->assertTrue($scene['zoom'] > 1, "écarter les doigts rapproche le plateau");
		$this->assertTrue(abs($scene['zoom'] - $three['zoom']) < self::EPSILON, "sur le plateau, un pincement zoome exactement comme three");

	}

	public function testBoardSlideOnlyPans(): void {

		['scene' => $scene, 'three' => $three] = $this->get('boardSlide');

		$this->assertTrue($three['zoom'] !== 1.0, "three zoome aussi le plateau quand les deux doigts glissent ensemble");
		$this->assertEquals(1.0, $scene['zoom'], "glisser les deux doigts déplace le plateau sans zoomer");
		$this->assertTrue($scene['target'] > 0);

	}

	public function testBoardTwistOnlyPans(): void {

		['scene' => $scene] = $this->get('boardTwist');

		$this->assertTrue($scene['target'] > 0, "tordre deux doigts sur le plateau le déplace, comme avant le geste de carte");
		$this->assertEquals(1.0, $scene['zoom'], "sans zoomer");

	}

	public function testOverriddenMethodsExistInThree(): void {

		$this->assertEquals([], $this->getResults()['missing'], "chaque méthode et chaque propriété de three que controls.js reprend ou lit existe dans la bibliothèque chargée : une montée de version qui les renomme rougit ici, pas dans la main d'un utilisateur");

	}

	public function testLoaderGivesTheSubclass(): void {

		$this->assertEquals(TRUE, $this->getResults()['loader'], "SceneLoader.load() rend la sous-classe de controls.js sous addons.MapControls, jamais celle de three");

	}

	/**
	 * Le résultat d'un geste, joué une seule fois pour toute la classe.
	 */
	private function get(string $gesture): array {

		$result = $this->getResults()['gestures'][$gesture] ?? NULL;

		$this->assertTrue($result !== NULL, "node rend le geste ".$gesture);

		// JSON rend 0 et 1 en entiers : tout se lit en flottants, pour que les comparaisons strictes ne dépendent pas de la valeur
		return array_map(fn(?array $values) => ($values === NULL) ? NULL : array_map(floatval(...), $values), $result ?? ['scene' => [], 'three' => [], 'pinched' => [], 'tilted' => []]);

	}

	private function getResults(): array {

		self::$results ??= $this->node($this->getScript());

		return self::$results + ['gestures' => [], 'missing' => NULL, 'loader' => NULL];

	}

	private function getScript(): string {

		return '
			const directory = "file://" + '.json_encode(LIME_DIRECTORY.'/base/scene/static').';
			const register = require("node:module").register;

			// Les crochets de la cuisson résolvent three ; celui-ci fait lire en modules ES les .js du package même sous la query de
			// version que SceneLoader leur ajoute, et que le crochet de la cuisson ne connait pas
			register("file://" + '.json_encode(LIME_DIRECTORY.'/base/scene/bake/resolve.mjs').');
			register("data:text/javascript," + encodeURIComponent("export async function load(url, context, next) { return (url.startsWith(" + JSON.stringify(directory) + ") && new URL(url).pathname.endsWith(\".js\")) ? next(url, { ...context, format: \"module\" }) : next(url, context); }"));

			const round = value => Math.round(value * 1e9) / 1e9;

			// L heure des évènements, qui avance d une image à 60 Hz à chaque pas d un geste : les doigts d un même pas bougent dans
			// la même image, comme le navigateur les remet
			const clock = { time: 0 };

			const canvas = () => {
				const listeners = {};
				return {
					style: {},
					clientWidth: 2000,
					clientHeight: 2000,
					addEventListener: (type, listener) => (listeners[type] ??= []).push(listener),
					removeEventListener: (type, listener) => listeners[type] = (listeners[type] ?? []).filter(other => other !== listener),
					getRootNode: () => ({ addEventListener: () => {}, removeEventListener: () => {} }),
					getBoundingClientRect: () => ({ left: 0, top: 0, width: 2000, height: 2000 }),
					setPointerCapture: () => {},
					releasePointerCapture: () => {},
					fire: (type, id, x, y) => (listeners[type] ?? []).slice().forEach(listener => listener({ type, pointerId: id, pointerType: "touch", button: 0, pageX: x, pageY: y, clientX: x, clientY: y, timeStamp: clock.time, preventDefault: () => {} }))
				};
			};

			(async () => {

				const THREE = await import(directory + "/lib/three-0.170.0.module.min.js");
				const { MapControls } = await import(directory + "/lib/three-0.170.0.MapControls.js");
				const { OrbitControls } = await import(directory + "/lib/three-0.170.0.OrbitControls.js");
				const { sceneExtendControls } = await import(directory + "/js/controls.js");
				const SceneControls = sceneExtendControls(MapControls);

				// Les réglages de MapScene (scene.js) et de GameBoardActor (board.js), l amorti coupé. Les deux s ouvrent sur leur zoom
				// le plus faible (minZoom, ici 1) : un doigt qui s écarte de l autre puis s en rapproche y zoome sans dézoomer d autant
				const SETTINGS = {
					scene: { minZoom: 1, panSpeed: 1.8, rotateSpeed: 1.6, zoomSpeed: 1.9, maxPolarAngle: Math.PI / 2.4, zoomToCursor: true },
					board: { minZoom: 1, enableRotate: false, panSpeed: 1.8, zoomSpeed: 1.9, zoomToCursor: true, touches: { ONE: THREE.TOUCH.PAN, TWO: THREE.TOUCH.DOLLY_PAN } },
					rotationForbidden: { minZoom: 1, panSpeed: 1.8, rotateSpeed: 1.6, zoomSpeed: 1.9, zoomToCursor: true, enableRotate: false }
				};

				const mount = (Controls, settings) => {
					const camera = new THREE.OrthographicCamera(-1, 1, 1, -1, -5000, 5000);
					camera.position.set(0, 100, 100);
					const element = canvas();
					const controls = new Controls(camera, element);
					Object.assign(controls, { enableDamping: false }, settings);
					controls.update();
					return { camera, controls, element };
				};

				// L angle à l écran d un segment posé au sol, y vers le bas comme pour les doigts
				const screen = camera => {
					camera.updateMatrixWorld();
					const from = new THREE.Vector3(0, 0, 0).project(camera);
					const to = new THREE.Vector3(10, 0, 0).project(camera);
					return Math.atan2(from.y - to.y, to.x - from.x);
				};

				const turned = (angle, from) => Math.atan2(Math.sin(angle - from), Math.cos(angle - from)) * 180 / Math.PI;

				const read = ({ camera, controls }, from) => ({
					yaw: round(turned(controls.getAzimuthalAngle(), from.yaw)),
					pitch: round((controls.getPolarAngle() - from.pitch) * 180 / Math.PI),
					zoom: round(camera.zoom / from.zoom),
					target: round(controls.target.distanceTo(from.target)),
					screen: round(turned(screen(camera), from.screen))
				});

				// Un geste : chaque doigt va de son départ à son arrivée en `steps` pas, un doigt après l autre. Une étape `turn` fait
				// tourner les doigts nommés de `degrees` en `steps` pas, autour du doigt `around` ou de leur milieu, en multipliant leur
				// distance à ce centre par `scale`. Dans une étape `move`, `late` retarde de ce nombre d images le départ des doigts
				// nommés, et `ease` fait accélérer le geste (2, 4, 6… à l échelle du chemin). Une étape `lift` lève les doigts nommés,
				// une étape `down` en pose
				const play = (mounted, phases) => {
					const { camera, controls, element } = mounted;
					const from = { yaw: controls.getAzimuthalAngle(), pitch: controls.getPolarAngle(), zoom: camera.zoom, target: controls.target.clone(), screen: screen(camera) };
					const where = {};
					const marks = {};
					for(const phase of phases) {
						const start = Object.fromEntries(Object.entries(where).map(([id, at]) => [id, at.slice()]));
						if(phase.down) {
							Object.entries(phase.down).forEach(([id, at]) => { where[id] = at; element.fire("pointerdown", Number(id), ...at); });
						} else if(phase.lift) {
							phase.lift.forEach(id => { element.fire("pointerup", Number(id), ...where[id]); delete where[id]; });
						} else if(phase.mark) {
							marks[phase.mark] = read(mounted, from);
						} else if(phase.turn) {
							const center = phase.around ? start[phase.around] : [0, 1].map(axis => phase.turn.reduce((sum, id) => sum + start[id][axis], 0) / phase.turn.length);
							for(let step = 1; step <= phase.steps; step++) {
								clock.time += 1000 / 60;
								const angle = phase.degrees * Math.PI / 180 * step / phase.steps;
								const scale = 1 + ((phase.scale ?? 1) - 1) * step / phase.steps;
								phase.turn.forEach(id => {
									const x = start[id][0] - center[0];
									const y = start[id][1] - center[1];
									where[id] = [center[0] + scale * (x * Math.cos(angle) - y * Math.sin(angle)), center[1] + scale * (x * Math.sin(angle) + y * Math.cos(angle))];
									element.fire("pointermove", id, ...where[id]);
								});
							}
						} else {
							const late = phase.late ?? {};
							const frames = phase.steps + Math.max(0, ...Object.values(late));
							const progress = step => (phase.ease ? step * (step + 1) / (phase.steps * (phase.steps + 1)) : step / phase.steps);
							for(let frame = 1; frame <= frames; frame++) {
								clock.time += 1000 / 60;
								Object.entries(phase.move).forEach(([id, by]) => {
									const step = frame - (late[id] ?? 0);
									if(step >= 1 && step <= phase.steps) {
										where[id] = [start[id][0] + by[0] * progress(step), start[id][1] + by[1] * progress(step)];
										element.fire("pointermove", Number(id), ...where[id]);
									}
								});
							}
						}
					}
					Object.keys(where).forEach(id => element.fire("pointerup", Number(id), ...where[id]));
					return { ...marks, end: read(mounted, from) };
				};

				const both = (settings, phases) => {
					const scene = play(mount(SceneControls, SETTINGS[settings]), phases);
					const three = play(mount(MapControls, SETTINGS[settings]), phases);
					return { scene: scene.end, three: three.end, pinched: scene.pinched ?? null, tilted: scene.tilted ?? null };
				};

				const two = { down: { 1: [940, 1000], 2: [1060, 1000] } };

				// loader.js est un script classique, lu ici en module pour en rendre la classe, avec la version des assets que la page
				// lui donnerait. Ses imports sont des adresses entières, qu un module lu depuis une adresse data: sait résoudre. Il se
				// charge avant les gestes : node 18, lisant le script sur son entrée standard, meurt en erreur de segmentation sur un
				// import passé par les crochets après eux
				globalThis.Ajax = { Asset: { getVersion: () => "1" } };
				const loaderSource = require("node:fs").readFileSync('.json_encode(LIME_DIRECTORY.'/base/scene/static/js/loader.js').', "utf8");
				const { default: SceneLoader } = await import("data:text/javascript," + encodeURIComponent(loaderSource + "\nexport default SceneLoader;"));
				const { addons } = await SceneLoader.load({ dataset: { sceneDirectory: directory } });
				const loader = Object.hasOwn(addons.MapControls.prototype, "_handleTouchMoveDollyRotate") && addons.MapControls.prototype instanceof MapControls;

				// Les torsions se font dans le sens des aiguilles d une montre à l écran (degrés positifs, y vers le bas), sauf la
				// symétrique, à l inverse, pour éprouver les deux sens
				const gestures = {
					thumbPinch: both("scene", [two, { move: { 2: [120, 0] }, steps: 12 }]),
					symmetricPinch: both("scene", [two, { move: { 1: [-60, 0], 2: [60, 0] }, steps: 12 }]),
					thumbTwist: both("scene", [two, { turn: [2], around: 1, degrees: 40, steps: 40 }]),
					secondFingerTwist: both("scene", [two, { turn: [1], around: 2, degrees: 40, steps: 40 }]),
					fastTwist: both("scene", [two, { turn: [2], around: 1, degrees: 40, steps: 6 }]),
					symmetricTwist: both("scene", [two, { turn: [1, 2], degrees: -40, steps: 40 }]),
					halfTurnTwist: both("scene", [{ down: { 1: [1060, 1000], 2: [940, 1000] } }, { turn: [2], around: 1, degrees: 40, steps: 40 }]),
					driftingPinch: both("scene", [two, { turn: [2], around: 1, degrees: 6, scale: 2, steps: 12 }]),
					pinchTwist: both("scene", [two, { turn: [2], around: 1, degrees: 40, scale: 2, steps: 40 }]),
					sideSlide: both("scene", [two, { move: { 1: [100, 0], 2: [100, 0] }, steps: 12 }]),
					obliqueSlide: both("scene", [two, { move: { 1: [100, 40], 2: [100, 40] }, steps: 12 }]),
					sideThenVertical: both("scene", [two, { move: { 1: [60, 0], 2: [60, 0] }, steps: 12 }, { move: { 1: [0, 60], 2: [0, 60] }, steps: 12 }]),
					verticalSlide: both("scene", [two, { move: { 1: [0, 60], 2: [0, 60] }, steps: 12 }]),
					fastVerticalSlide: both("scene", [two, { move: { 1: [0, 100], 2: [0, 100] }, steps: 5 }]),
					quickVerticalSlide: both("scene", [two, { move: { 1: [0, 100], 2: [0, 100] }, steps: 8 }]),
					lateVerticalSlide: both("scene", [two, { move: { 1: [0, 100], 2: [0, 100] }, steps: 10, late: { 2: 1 } }]),
					lateFastVerticalSlide: both("scene", [two, { move: { 1: [0, 100], 2: [0, 100] }, steps: 5, late: { 2: 1 } }]),
					easedLateVerticalSlide: both("scene", [two, { move: { 1: [0, 100], 2: [0, 100] }, steps: 9, late: { 2: 1 }, ease: true }]),
					twitchThenVerticalSlide: both("scene", [two, { move: { 2: [11, 0] }, steps: 1 }, { move: { 2: [-11, 0] }, steps: 1 }, { move: {}, steps: 3 }, { move: { 1: [0, 100], 2: [0, 100] }, steps: 8 }]),
					fastSideSlide: both("scene", [two, { move: { 1: [100, 0], 2: [100, 0] }, steps: 5 }]),
					fastThumbPinch: both("scene", [two, { move: { 2: [120, 0] }, steps: 6 }]),
					fastSymmetricPinch: both("scene", [two, { move: { 1: [-60, 0], 2: [60, 0] }, steps: 5 }]),
					fastSymmetricTwist: both("scene", [two, { turn: [1, 2], degrees: -40, steps: 6 }]),
					looseVerticalSlide: both("scene", [two, { move: { 1: [0, 60], 2: [4, 60] }, steps: 12 }]),
					obliqueTilt: both("scene", [two, { move: { 1: [30, 80], 2: [30, 80] }, steps: 12 }]),
					tiltThenPinch: both("scene", [two, { move: { 1: [0, 60], 2: [0, 60] }, steps: 12 }, { mark: "tilted" }, { turn: [1, 2], degrees: 40, scale: 2, steps: 40 }]),
					belowThreshold: both("scene", [two, { move: { 1: [8, 0], 2: [8, 0] }, steps: 8 }]),
					slowPinch: both("scene", [two, { move: { 2: [14, 0] }, steps: 14 }]),
					pinchThenSlide: both("scene", [two, { move: { 2: [40, 0] }, steps: 8 }, { mark: "pinched" }, { move: { 1: [0, 100], 2: [0, 100] }, steps: 12 }]),
					liftThenSlide: both("scene", [two, { move: { 2: [40, 0] }, steps: 8 }, { lift: [2] }, { mark: "pinched" }, { down: { 2: [1100, 1000] } }, { move: { 1: [0, 60], 2: [0, 60] }, steps: 12 }]),
					rotationForbidden: both("rotationForbidden", [two, { move: { 1: [100, 0], 2: [100, 0] }, steps: 12 }]),
					oneFinger: both("scene", [{ down: { 1: [1000, 1000] } }, { move: { 1: [100, 40] }, steps: 12 }]),
					boardOneFinger: both("board", [{ down: { 1: [1000, 1000] } }, { move: { 1: [100, 40] }, steps: 12 }]),
					boardPinch: both("board", [two, { move: { 1: [-60, 0], 2: [60, 0] }, steps: 12 }]),
					boardSlide: both("board", [two, { move: { 1: [100, 0], 2: [100, 0] }, steps: 12 }]),
					boardTwist: both("board", [two, { turn: [2], around: 1, degrees: 40, steps: 40 }])
				};

				const used = ["_handleTouchStartDollyRotate", "_handleTouchStartDollyPan", "_handleTouchMoveDollyRotate", "_handleTouchMoveDollyPan", "_handleTouchMoveDolly", "_handleTouchMoveRotate", "_handleTouchMovePan", "_rotateLeft"];
				const missing = used.filter(name => typeof OrbitControls.prototype[name] !== "function");

				const bare = mount(MapControls, {}).controls;
				["_rotateStart", "_dollyStart"].filter(name => bare[name] instanceof THREE.Vector2 === false).forEach(name => missing.push(name));
				["_pointers", "_pointerPositions"].filter(name => typeof bare[name] !== "object").forEach(name => missing.push(name));

				process.stdout.write(JSON.stringify({ gestures, missing, loader }));

			})().catch(error => process.stderr.write(String(error.stack)));
		';

	}

	/**
	 * Un script joué par node, qui écrit son résultat en JSON sur sa sortie.
	 */
	private function node(string $script): array {

		return NodeTest::run($this, $script, 'ce test éprouve controls.js');

	}

}
