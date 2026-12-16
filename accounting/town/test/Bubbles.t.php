<?php
namespace town;

/**
 * Les bulles, l'étoile et les plaques du bourg (`static/js/townBubbles.js`, `TownBubbles`, `TownStar`, et `TownPlate` de
 * `town.js`), éprouvées sous node sur les fichiers servis, avec three et sans la scène : ce qu'une bulle écrit et où elle
 * se pose, son fondu, la place et la taille de l'étoile, la croissance des plaques des frises quand la caméra recule et
 * celles que l'en-tête ou la barre couvrent. Les têtes que suivent les bulles sont éprouvées dans `Piles`, et la place
 * de l'étoile parmi les étiquettes dans `Scene`.
 *
 * Lancement : dev/test package=town file=Bubbles
 */
class BubblesTest extends \Test {

	/**
	 * Une bulle se lève de 3,6 m au-dessus de sa tête et dit le montant du mois où la pièce est partie, signé par son sens.
	 * Sa couleur dit la nouvelle que porte son flux, et sinon son sens ; sa seconde ligne vient de la clé de son flux. Un
	 * lieu muet n'a pas de bulle.
	 */
	public function testBubbleWritesItsMonthAboveItsHead(): void {

		$result = $this->run('
			const out = flow("taxes", false, [100, 250]);
			const refund = flow("refunds", false, [80, 0], 1);
			const quiet = flow("otherIn", true, [10, 10], null, "other");

			heads = [head(out, 1, [2, 1, -3]), head(refund, 0, [0, 0, 0]), head(quiet, 0, [0, 0, 0])];
			bubbles.write();

			const [taxes, refunds] = [out, refund].map(flow => bubbles.bubbles.get(flow));

			emit({
				lift: Math.round((taxes.label.position.y - 1) * 1000) / 1000,
				at: [taxes.label.position.x, taxes.label.position.z],
				text: taxes.element.firstChild.textContent,
				second: taxes.element.lastChild.textContent,
				classes: [taxes.element.className, refunds.element.className],
				quiet: bubbles.bubbles.has(quiet),
				count: bubbles.tags.length,
				order: taxes.label.renderOrder
			});
		');

		$this->assertEquals(-1, $result['order'] ?? NULL, 'la bulle passe sous tous les noms du bourg, quelle que soit sa distance');
		$this->assertEquals(3.6, $result['lift'] ?? NULL, 'la bulle se lève de 3,6 m au-dessus de sa pièce');
		$this->assertEquals([2, -3], $result['at'] ?? NULL, 'à l\'aplomb de sa pièce');
		$this->assertEquals('-250', $result['text'] ?? NULL, 'elle dit le montant du mois où sa pièce est partie, en sortie');
		$this->assertEquals('de taxes', $result['second'] ?? NULL, 'sa seconde ligne est celle de la clé de son flux');
		$this->assertEquals(['town-scene-bubble town-scene-bubble-negative', 'town-scene-bubble town-scene-bubble-positive'], $result['classes'] ?? NULL, 'une sortie se lit en rouge, un remboursement qui éteint une dette en vert');
		$this->assertFalse($result['quiet'] ?? TRUE, 'un lieu muet n\'a pas de bulle');
		$this->assertEquals(2, $result['count'] ?? NULL, 'et les autres sont mesurées avec les étiquettes');

	}

	/**
	 * Une bulle s'allume sur les 6 premiers pour cent de son voyage et s'éteint sur les 6 derniers. Sa tête arrivée, elle
	 * n'est plus montrée.
	 */
	public function testBubbleFadesAtBothEnds(): void {

		$result = $this->run('
			const sale = flow("sales", true, [100]);
			const at = progress => {
				heads = [head(sale, 0, [0, -3.6, 0], progress)];
				const placed = place([]);
				return [placed.length, Math.round(Number(bubbles.bubbles.get(sale).element.style.opacity) * 1000) / 1000];
			};

			const read = { start: at(.03), middle: at(.5), end: at(.99) };

			heads = [];
			bubbles.write();
			const gone = bubbles.update(camera, size, []);

			emit({ ...read, gone: [gone.length, bubbles.bubbles.get(sale).label.visible] });
		');

		$this->assertEquals([1, .5], $result['start'] ?? NULL, 'à 3 % du voyage, la bulle est à mi-fondu');
		$this->assertEquals([1, 1], $result['middle'] ?? NULL, 'au milieu, elle est pleine');
		$this->assertEquals([1, .167], $result['end'] ?? NULL, 'à 99 %, elle s\'éteint');
		$this->assertEquals([0, FALSE], $result['gone'] ?? NULL, 'sa tête arrivée, elle n\'est plus montrée');

	}

	/**
	 * Une bulle se pose sur sa pièce, sauf si elle y toucherait une étiquette, une plaque ou la page : elle glisse alors au
	 * bord libre le plus proche, à 4 pixels de ce qu'elle évite, et reste à 6 pixels du bord de l'image. Sans place libre,
	 * elle se cache. Pas encore mesurée, elle reste rendue pour se mesurer.
	 */
	public function testBubbleSlidesToTheNearestFreeEdge(): void {

		$result = $this->run('
			const sale = flow("sales", true, [100]);
			const at = (position, boxes) => {
				heads = [head(sale, 0, position)];
				return place(boxes).map(({ x, y }) => [Math.round(x * 10) / 10, Math.round(y * 10) / 10]);
			};

			const free = at([0, -3.6, 0], []);
			const slid = at([0, -3.6, 0], [{ x: 200, y: 140, width: 40, height: 20 }]);
			const edge = at([-100, -3.6, 0], []);
			const covered = at([0, -3.6, 0], [{ x: 200, y: 150, width: 400, height: 300 }]);
			const hidden = bubbles.bubbles.get(sale).label.visible;

			const fresh = flow("purchases", false, [100]);
			heads = [head(fresh, 0, [0, -3.6, 0])];
			bubbles.write();
			const unmeasured = [bubbles.update(camera, size, []).length, bubbles.bubbles.get(fresh).label.visible];

			emit({ free, slid, edge: edge.map(([x]) => x), covered, hidden, unmeasured });
		');

		$this->assertEquals([[200, 135]], $result['free'] ?? NULL, 'sans rien contre elle, la bulle se pose sur sa pièce');
		$this->assertEquals([[200, 111]], $result['slid'] ?? NULL, 'contre une étiquette, elle glisse à son bord le plus proche, à 4 pixels');
		$this->assertEquals([36], $result['edge'] ?? NULL, 'elle reste à 6 pixels du bord de l\'image');
		$this->assertEquals([], $result['covered'] ?? NULL, 'sans place libre, elle ne se pose pas');
		$this->assertFalse($result['hidden'] ?? TRUE, 'et se cache');
		$this->assertEquals([0, TRUE], $result['unmeasured'] ?? NULL, 'pas encore mesurée, elle reste rendue sans prendre de place');

	}

	/**
	 * L'étoile prend 17 pixels de rayon à 6 pixels à gauche du nom du lieu choisi, son rebond compté dans sa boite. Sans nom
	 * montré, elle se pose au-dessus du lieu, à la même taille à l'écran à toute distance. Sans lieu choisi, elle se cache.
	 */
	public function testStarStandsLeftOfTheChosenName(): void {

		$result = $this->run('
			const star = new TownStar(THREE);
			const label = new THREE.Object3D();
			scene.add(label);

			const pixel = vector => {
				const { x, y } = vector.clone().project(camera);
				return [Math.round((x + 1) / 2 * size.width * 10) / 10, Math.round((1 - y) / 2 * size.height * 10) / 10];
			};

			star.update(camera, size, label, { x: 200, y: 150, width: 100, height: 40 }, 0);
			const beside = pixel(star.mesh.position);

			const radius = distance => {
				camera.position.set(0, 0, distance);
				camera.updateMatrixWorld();
				star.update(camera, size, label, null, 0);
				const right = new THREE.Vector3().setFromMatrixColumn(camera.matrixWorld, 0).multiplyScalar(star.mesh.scale.x * TownStar.TIP);
				const [center, rim] = [pixel(star.mesh.position), pixel(star.mesh.position.clone().add(right))];
				return Math.round((rim[0] - center[0]) * 10) / 10;
			};

			const radii = [radius(10), radius(40)];

			star.update(camera, size, null, null, 0);

			emit({ box: TownStar.getBox(200, 150, 100), beside, radii, hidden: star.mesh.visible });
		');

		$this->assertEquals(['x' => 127, 'y' => 150, 'width' => 34, 'height' => 44], $result['box'] ?? NULL, 'sa boite est à 6 pixels à gauche du nom, son rebond compris');
		$this->assertEquals([127, 155], $result['beside'] ?? NULL, 'posée au pied de son rebond, elle se tient à gauche du nom');
		$this->assertEquals([17, 17], $result['radii'] ?? NULL, 'au-dessus du lieu, elle garde 17 pixels de rayon à toute distance');
		$this->assertFalse($result['hidden'] ?? TRUE, 'sans lieu choisi, elle se cache');

	}

	/**
	 * Une plaque des frises grandit quand la caméra recule au-delà de la vue de départ, par la molette comme par une vue,
	 * jusqu'au plafond que sa frise lui donne, deux fois sa taille sans plafond propre, sans que deux croissances de suite
	 * s'ajoutent. Une plaque neuve, celle de l'étalage, garde sa taille.
	 */
	public function testFriezePlatesGrowUpToTheirCeiling(): void {

		$result = $this->run('
			const plate = new TownPlate(THREE, [["Mars"]], .5);
			plate.write(["Mars"], TownPlate.COLORS);
			plate.setHeight(2.8);

			const height = () => Math.round(plate.sprite.scale.y * 1000) / 1000;
			const born = height();

			plate.setGrowth(2);
			const once = height();
			plate.setGrowth(2);
			const twice = height();

			// Un mois de la trésorerie, plafonné par sa frise
			const month = new TownPlate(THREE, [["Mars"]], .5);
			month.ceiling = TownTreasuryCurve.CEILINGS.month;

			// Le départ à 630 m, et la caméra à `share` fois ce recul
			const grown = (share, grower) => {
				TownScene.prototype.growPlates.call({ poses: { start: { distance: 630 } }, controls: { getDistance: () => 630 * share }, plates: [grower] });
				return grower.growth;
			};

			emit({
				born, once, twice,
				growth: { start: grown(1, plate), wheel: grown(1.5, plate), far: grown(5, plate), view: grown(1.8, plate), near: grown(.5, plate) },
				ceiling: { start: grown(1, month), wheel: grown(1.05, month), far: grown(5, month), near: grown(.5, month) }
			});
		');

		$this->assertEquals(2.8, $result['born'] ?? NULL, 'une plaque neuve garde sa taille');
		$this->assertEquals([5.6, 5.6], [$result['once'] ?? NULL, $result['twice'] ?? NULL], 'deux croissances de suite ne s\'ajoutent pas');
		$this->assertEquals(['start' => 1, 'wheel' => 1.5, 'far' => 2, 'view' => 1.8, 'near' => 1], $result['growth'] ?? NULL, 'sans plafond propre, elle suit le recul de la molette et de la vue, de 1 à 2 fois');
		$this->assertEquals(['start' => 1, 'wheel' => 1.05, 'far' => 1.1, 'near' => 1], $result['ceiling'] ?? NULL, 'un mois de la trésorerie suit le recul jusqu\'à son plafond, 1,1 fois');

	}

	/**
	 * Une plaque des frises trop petite pour se lire n'arrête aucune étiquette ; grandie au double, elle se lit et les arrête.
	 * Une plaque que l'en-tête ou la barre couvre ne se montre plus et n'arrête rien. Une plaque se lit à partir de 8 pixels,
	 * et sur un grand canevas à partir d'un centième de sa hauteur.
	 */
	public function testGrownPlateBecomesAnObstacleAndBandsHideIt(): void {

		$result = $this->run('
			const plate = new TownPlate(THREE, [["Mars"]], .5);
			plate.write(["Mars"], TownPlate.COLORS);

			// Haute de 6 pixels à 10 m d\'une caméra de 50° sur 300 pixels
			plate.setHeight(6 * 2 * 10 * Math.tan(25 * Math.PI / 180) / 300);
			scene.add(plate.sprite);

			const read = Object.assign(Object.create(TownScene.prototype), {
				plates: [plate], stall: { getPlateCorners: () => [] }, treasuryCurve: { getTitlePlate: () => null, label: null },
				camera, plateAxis: new THREE.Vector3(), tagPoint: new THREE.Vector3(), bands: []
			});

			const boxes = () => {
				read.hidePlatesUnderBands(size);
				return read.getPlateBoxes(size.width, size.height).map(({ height }) => Math.round(height));
			};

			const small = boxes();
			plate.setGrowth(2);
			const grown = boxes();
			const shown = plate.sprite.layers.mask;

			read.bands = [{ x: 200, y: 140, width: 400, height: 40 }];
			const under = [boxes(), plate.sprite.layers.mask];

			read.bands = [];
			const back = [boxes(), plate.sprite.layers.mask];

			const legible = [300, 812, 1440].map(height => Math.round(TownPlate.getLegible(height) * 100) / 100);

			emit({ small, grown, shown, under, back, legible });
		');

		$this->assertEquals([], $result['small'] ?? NULL, 'trop petite pour se lire, la plaque n\'arrête rien');
		$this->assertEquals([12], $result['grown'] ?? NULL, 'grandie au double, elle arrête les étiquettes');
		$this->assertEquals(1, $result['shown'] ?? NULL, 'et se montre');
		$this->assertEquals([[], 2], $result['under'] ?? NULL, 'sous la barre, elle n\'arrête rien et quitte la couche que la caméra montre');
		$this->assertEquals([[12], 1], $result['back'] ?? NULL, 'la barre partie, elle revient');
		$this->assertEquals([8, 8.12, 14.4], $result['legible'] ?? NULL, 'elle se lit à 8 pixels sur un petit canevas, à un centième de la hauteur d\'un grand');

	}

	/**
	 * Sans plan, de 1 100 à 1 300 pixels de canevas, la fiche se resserre à côté de l'étalage. Avec un plan, ou hors de ces
	 * largeurs, elle garde sa largeur.
	 */
	public function testSheetNarrowsBesideTheStall(): void {

		$result = $this->run('
			emit([[false, 1200], [true, 1200], [false, 1099], [false, 1100], [false, 1300]].map(([planned, width]) => TownScene.hasSheetNarrow(planned, width)));
		');

		$this->assertEquals([TRUE, FALSE, FALSE, TRUE, FALSE], $result, 'la fiche se resserre sans plan, de 1 100 pixels inclus à 1 300 exclus');

	}

	/**
	 * Chaque flux a sa seconde ligne, y compris la fenêtre commune d'un sens sans flux ou d'un compte sans racine, comme une
	 * entrée de l'État hors 44583, 74 et 13.
	 */
	public function testEveryFlowHasItsSecondLine(): void {

		$keys = $this->run('
			const state = new TownFlows({ state: [{ account: "77100000", label: "", in: [500], out: [0] }] }, { monthLength: TownScene.MONTH, months: 1, coin: 100 });

			emit({
				state: state.getFlows("state").filter(({ entering, amounts }) => entering && amounts[0] > 0).map(({ key }) => key),
				all: Object.entries(TownFlows.FLOWS).flatMap(([place, sides]) => ["in", "out"].flatMap(side => {
					const rules = sides[side] ?? [];
					return [...rules.map(([key]) => key), ...(rules.some(([, roots]) => roots.includes("")) ? [] : [side + "-" + place])];
				}))
			});
		');

		$texts = new \ReflectionMethod(TownUi::class, 'getTexts')->invoke(new TownUi(), new \structure\Structure(['name' => '']), [
			'financialYear' => ['start' => '2026-01-01', 'end' => '2026-12-31', 'last' => '2026-01-31', 'months' => ['2026-01']],
			'treasury' => ['lowest' => ['date' => '2026-01-15']]
		], new \Collection())['bubbles'];

		$this->assertEquals(['in-state'], $keys['state'] ?? NULL, 'une entrée de l\'État hors 44583, 74 et 13 va à la fenêtre commune');

		foreach($keys['all'] ?? [] as $key) {
			$this->assertTrue(($texts[$key] ?? '') !== '', 'le flux '.$key.' a sa seconde ligne');
		}

	}

	/**
	 * Joue un scénario sous node avec `town.js`, `townVehicles.js`, `townCurves.js` et `townBubbles.js` servis, avec three, et
	 * rend ce qu'il émet. Le scénario dispose d'une caméra de 50° à 10 m de l'origine sur un canevas de 400 × 300 pixels
	 * (`size`), de `bubbles` monté sur les têtes `heads`, que `head(flow, month, position, progress)` écrit pour un flux de
	 * `flow(key, entering, amounts, news, place)`, le lieu `other` muet, et de `place(boxes)`, qui écrit les bulles, les
	 * mesure à 60 × 30 pixels et les pose hors de `boxes`.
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

				const context2d = { measureText: text => ({ width: text.length * 40 }), clearRect() {}, beginPath() {}, roundRect() {}, fill() {}, fillText() {} };
				const createElement = tag => (tag === "canvas") ?
					{ width: 0, height: 0, getContext: () => context2d } :
					{ className: "", style: {}, innerHTML: "", firstChild: { textContent: "" }, lastChild: { textContent: "" } };

				const files = ["town.js", "townVehicles.js", "townCurves.js", "townBubbles.js"];
				const source = files.map(file => readFileSync(directory + "/accounting/town/static/js/" + file, "utf8")).join("\n");
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {}, createElement }, console, TownDecor: { FONT: "sans-serif" } });
				const { TownScene, TownFlows, TownPlate, TownTreasuryCurve, TownBubbles, TownStar } = vm.runInContext(source + "\n;({ TownScene, TownFlows, TownPlate, TownTreasuryCurve, TownBubbles, TownStar })", context);

				const addons = { CSS2DObject: class extends THREE.Object3D { constructor(element) { super(); this.element = element; this.center = new THREE.Vector2(.5, .5); } } };
				const scene = new THREE.Scene();
				const size = { width: 400, height: 300 };
				const camera = new THREE.PerspectiveCamera(50, size.width / size.height, .1, 1000);
				camera.position.set(0, 0, 10);
				camera.updateMatrixWorld();

				const places = new Map([["state", { quiet: false }], ["customers", { quiet: false }], ["suppliers", { quiet: false }], ["associates", { quiet: false }], ["other", { quiet: true }]]);
				const homes = { taxes: "state", refunds: "associates", sales: "customers", purchases: "suppliers" };
				const flow = (key, entering, amounts, news = null, place = homes[key]) => ({ place, key, news, entering, amounts });
				const head = (flow, month, [x, y, z], progress = .5) => ({ flow, month, position: new THREE.Vector3(x, y, z), progress });

				let heads = [];
				const bubbles = new TownBubbles(THREE, addons, { scene, coins: { getHeads: () => heads }, places, texts: { taxes: "de taxes", refunds: "rendus aux associés", sales: "de ventes", purchases: "aux fournisseurs" }, format: value => String(value) });

				const place = boxes => {
					bubbles.write();
					bubbles.tags.forEach(bubble => Object.assign(bubble, { width: 60, height: 30 }));
					return bubbles.update(camera, size, boxes);
				};

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve les bulles');

	}

}
?>
