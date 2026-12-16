<?php
namespace town;

/**
 * Ce que la scène du bourg calcule de sa charge, éprouvé sous node sur les classes servies
 * (`static/js/town.js`, `TownTreasury` et `TownFlows`) : le montant du cochon au premier et au dernier
 * instant de chaque mois, le net cumulé des lieux face à la trésorerie, et la présence du lieu
 * « Autres ».
 *
 * Le net des lieux n'égale celui de la trésorerie que sur des pièces équilibrées dont toutes les lignes
 * tombent dans le même mois : le test l'affirme sur un décor qui tient ces deux conditions, puis montre
 * l'écart que laisse chacune quand elle tombe.
 *
 * Lancement : dev/test package=town file=Scene
 */
class SceneTest extends \account\AccountingTest {

	public function setUp(): void {

		parent::setUp();

		$this->setClock('2026-12-31 18:00:00');

	}

	private function createPiece(string $date, array $lines): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach($lines as [$accountNumber, $type, $amount, $lineDate]) {

			\journal\OperationLib::createFromValues([
				'financialYear' => $this->financialYearByYear('2026')['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'date' => $lineDate ?? $date,
				'paymentDate' => NULL,
				'description' => 'Test de la scène du bourg',
				'document' => 'Test de la scène du bourg',
				'amount' => $amount,
				'type' => $type,
				'vatRate' => 0,
			]);

		}

	}

	/**
	 * Des pièces équilibrées, chacune dans un seul mois, sur plusieurs lieux, avec un virement interne.
	 */
	private function createBalancedPieces(): void {

		$this->createPiece('2026-01-10', [['512', \journal\Operation::DEBIT, 1200.40, NULL], ['701', \journal\Operation::CREDIT, 1000.40, NULL], ['44571', \journal\Operation::CREDIT, 200.00, NULL]]);
		$this->createPiece('2026-01-20', [['512', \journal\Operation::CREDIT, 350.75, NULL], ['601', \journal\Operation::DEBIT, 350.75, NULL]]);
		$this->createPiece('2026-03-05', [['531', \journal\Operation::DEBIT, 80.00, NULL], ['512', \journal\Operation::CREDIT, 80.00, NULL]]);
		$this->createPiece('2026-03-31', [['512', \journal\Operation::CREDIT, 1500.00, NULL], ['421', \journal\Operation::DEBIT, 1500.00, NULL]]);
		$this->createPiece('2026-07-01', [['512', \journal\Operation::DEBIT, 2500.00, NULL], ['4551', \journal\Operation::CREDIT, 2500.00, NULL]]);
		$this->createPiece('2026-12-31', [['512', \journal\Operation::CREDIT, 99.99, NULL], ['2154', \journal\Operation::DEBIT, 99.99, NULL]]);

	}

	/**
	 * Ce que la scène lit de la charge de l'exercice, mois par mois : le montant du cochon au premier et
	 * au dernier instant, le solde au début et à la fin du mois, et le net cumulé de tous les lieux.
	 */
	private function readScene(): array {

		$payload = TownLib::getPayload($this->eStructure, $this->financialYearByYear('2026'));

		$script = '
			const { readFileSync } = require("node:fs");

			// town.js est un script de page : il ne touche le document que pour s\'abonner au sommeil de la navigation
			const document = { addEventListener() {} };
			const { TownScene, TownTreasury, TownFlows } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene, TownTreasury, TownFlows };")(document);

			const payload = '.json_encode($payload).';
			const treasury = new TownTreasury(payload.treasury, TownScene.MONTH, TownScene.COINS_PER_YEAR);
			const flows = new TownFlows(payload.places, treasury);
			const places = Object.keys(payload.places);

			const months = payload.financialYear.months.map((name, month) => {

				// Le dernier instant d\'un mois est celui où la scène s\'arrête quand on le choisit dans la frise
				const first = month * TownScene.MONTH;
				const last = (month + 1) * TownScene.MONTH - TownFlows.STOP;
				return {
					first: treasury.balanceAt(first),
					last: treasury.balanceAt(last),
					start: treasury.start(month),
					end: treasury.balances[month],
					net: places.reduce((total, place) => total + flows.netAt(place, last), 0),
					sheets: places.every(place => {
						const { before, after } = flows.month(place, month).net;
						return Math.abs(before - flows.netAt(place, first)) < .01 && Math.abs(after - flows.netAt(place, last)) < .01;
					}),
					coins: places.reduce((total, place) => total + flows.coins(place)[0][month] + flows.coins(place)[1][month], 0)
				};

			});

			process.stdout.write(JSON.stringify({ opening: treasury.opening, months, other: flows.has("other") }));
		';

		return $this->node($script);

	}

	private function node(string $script): array {

		return \scene\NodeTest::run($this, $script, 'ce test éprouve les calculs de la scène du bourg');

	}

	/**
	 * Le début commun des tests de `spread()`, que suit le script du test : `TownScene`, `TownStar` et `TownClosingCard` chargés, avec
	 * le ciel dont `spread()` lit le vol dans la vue de départ, `tag()` qui monte une
	 * étiquette de 100 × 40 pixels sauf mention, posée par son point en coordonnées de l'image (-1 à 1), et `scene()` qui pose
	 * des étiquettes sur un canevas de 400 × 300 sauf mention, avec ce que `spread()` lit de la scène.
	 */
	private function spreadScript(string $script): array {

		return $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene, TownStar, TownClosingCard } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townBubbles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townSky.js').', "utf8") + "; return { TownScene, TownStar, TownClosingCard };")(document);

			const tag = (x, depth, width = 100, height = 40, y = 0) => {

				const point = { x, y, z: depth };

				return {
					point,
					element: { firstChild: { textContent: "lieu" }, lastChild: { textContent: "0 €" }, get children() { return [this.firstChild, this.lastChild]; }, offsetWidth: width, offsetHeight: height, style: {} },
					label: { visible: true, center: { set() {} }, getWorldPosition: () => ({ project: () => point }) },
					lift: 0, rank: 0, kept: false, active: true, beside: null, above: null, below: null, avoids: null, order: 0, measured: null, width: 0, height: 0, depth: 0, x: 0, y: 0, pointX: 0, pointY: 0, visible: false, placed: false, empty: false, place: false, holds: false, notch: null, sizes: null, form: null, chosenFor: 0, figure: { x: 0, y: 0, width: 0, height: 0 }, offsetX: 0, offsetY: 0, shownX: null, shownY: null
				};

			};

			const scene = (tags, width = 400, height = 300) => ({
				tags, obstacleSources: [], overlays: [], pileTags: [], tagPoint: {}, familyScale: 1, bubbles: { tags: [] }, outline: null, starLabel: null, closingTag: null, flightCover: null, phone: false,
				labels: { getSize: () => ({ width, height }), domElement: { style: { setProperty() {} } } },
				camera: { updateMatrixWorld() {} },
				decor: { getLetterBoxes: () => [], getSignCorners: () => [] },
				spread: TownScene.prototype.spread,
				getOpeningBox: () => null,
				getObstacles: TownScene.prototype.getObstacles,
				addObstacles: TownScene.prototype.addObstacles,
				spreadPiles: TownScene.prototype.spreadPiles,
				getScreenTop: TownScene.prototype.getScreenTop,
				getScreenBox: TownScene.prototype.getScreenBox
			});
		'.$script);

	}

	/**
	 * Un geste commencé sur une étiquette est rendu au canevas, qui décide du clic au relâché : seul un appui du
	 * bouton principal relâché sur place ouvre une fiche, un glisser et le clic droit restent à la caméra.
	 */
	public function testOnlyAStillPrimaryReleaseIsAClick(): void {

		$clicks = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene };")(document);

			process.stdout.write(JSON.stringify({
				still: TownScene.isClick([100, 100], { button: 0, clientX: 102, clientY: 101 }),
				dragged: TownScene.isClick([100, 100], { button: 0, clientX: 100 + TownScene.CLICK + 1, clientY: 100 }),
				right: TownScene.isClick([100, 100], { button: 2, clientX: 100, clientY: 100 }),
				unpressed: TownScene.isClick(null, { button: 0, clientX: 100, clientY: 100 })
			}));
		');

		$this->assertEquals(TRUE, $clicks['still'], 'un appui relâché sur place est un clic');
		$this->assertEquals(FALSE, $clicks['dragged'], 'un glisser parti d\'une étiquette déplace la vue sans ouvrir de fiche');
		$this->assertEquals(FALSE, $clicks['right'], 'un clic droit n\'ouvre aucune fiche');
		$this->assertEquals(FALSE, $clicks['unpressed'], 'un relâché sans appui, ou après un second doigt, n\'ouvre aucune fiche');

	}

	/**
	 * La pastille de tête répète le nom du lieu choisi (`repeats`) : elle se retire tant qu'il est posé et montré, et se pose
	 * quand il n'a pas de place, ou quand il s'efface sous une autre étiquette. Plus près que lui dans le même rang, elle se
	 * trie derrière lui, sans l'écarter de sa place ni en écarter une étiquette traitée entre les deux. Le cochon choisi, qui
	 * n'est pas un lieu, elle dit le solde et reste, de même qu'un lieu à 0 € hors de l'image ne l'emmène pas avec lui.
	 */
	public function testFollowedPastilleYieldsToItsPlaceName(): void {

		$labels = $this->spreadScript('
			// Le nom au milieu, la pastille 100 pixels plus bas : chacune a sa place, et la pastille, de rang 2, se pose après lui
			const spread = ({ nameX = 0, nameDepth = .5, nameRank = 1, place = true, empty = false, pastilleX = 0, pastilleY = -.66, pastilleDepth = .5, pastilleRank = 2, other = null, covered = false } = {}) => {

				const name = { ...tag(nameX, nameDepth), rank: nameRank, order: 0, place, empty };
				const pastille = { ...tag(pastilleX, pastilleDepth, 100, 40, pastilleY), rank: pastilleRank, order: 1, repeats: true };
				const third = (other === null) ? null : { ...tag(other.x, other.depth), rank: other.rank, order: 2 };
				const town = { ...scene((third === null) ? [name, pastille] : [name, pastille, third]), starLabel: name.label };

				for(let frame = 0; frame < 120; frame++) {
					town.spread(1 / 60);
				}

				// Le nom qui s\'efface sous une autre étiquette n\'est plus montré sans s\'effacer à l\'image suivante
				if(covered) {
					[name.leaving, name.label.visible] = [true, false];
					town.spread(1 / 60);
				}

				const moved = tag => Math.hypot(tag.offsetX, tag.offsetY);

				return { name: name.label.visible, pastille: pastille.label.visible, placed: pastille.placed, moved: moved(name), pastilleMoved: moved(pastille), otherMoved: (third === null) ? null : moved(third) };

			};

			process.stdout.write(JSON.stringify({
				placed: spread(),
				// Le point du lieu hors de l\'image : son nom se retire
				away: spread({ nameX: 3 }),
				covered: spread({ covered: true }),
				// Au même rang, la pastille plus près se poserait la première, sur le point du lieu
				before: spread({ pastilleY: 0, pastilleDepth: .1, pastilleRank: 1 }),
				// Une étiquette de même rang, plus près que le nom et plus loin que la pastille, sur la place de celle-ci
				between: spread({ nameX: .5, nameRank: 2, pastilleX: -.5, pastilleY: 0, pastilleDepth: .1, other: { x: -.5, depth: .3, rank: 2 } }),
				// L\'étiquette choisie n\'est pas un lieu
				pig: spread({ place: false }),
				// Un lieu à 0 € hors de l\'image, et une étiquette de rang 4 sur la place de la pastille
				emptyAway: spread({ nameX: 3, empty: true, pastilleY: 0, other: { x: 0, depth: .4, rank: 4 } })
			}));
		');

		$this->assertTrue($labels['placed']['name'] ?? FALSE, 'le nom du lieu choisi est montré');
		$this->assertFalse($labels['placed']['pastille'] ?? TRUE, 'la pastille qui le répète se retire');
		$this->assertFalse($labels['away']['name'] ?? TRUE, 'le nom d\'un lieu hors de l\'image se retire');
		$this->assertTrue($labels['away']['pastille'] ?? FALSE, 'la pastille se pose alors, seule à dire ce qu\'il dit');
		$this->assertTrue($labels['covered']['placed'] ?? FALSE, 'un nom qui s\'efface laisse sa place à la pastille');
		$this->assertTrue($labels['before']['name'] ?? FALSE, 'plus loin que la pastille, le nom est montré');
		$this->assertFalse($labels['before']['pastille'] ?? TRUE, 'et la retire');
		$this->assertEquals(0.0, (float)($labels['before']['moved'] ?? -1), 'sans s\'être écarté d\'elle');
		$this->assertFalse($labels['between']['pastille'] ?? TRUE, 'une étiquette entre la pastille et son nom ne la garde pas');
		$this->assertEquals(0.0, (float)($labels['between']['otherMoved'] ?? -1), 'et ne s\'écarte pas d\'une pastille qui se retire');
		$this->assertTrue($labels['pig']['name'] ?? FALSE, 'le cochon choisi, son étiquette reste montrée');
		$this->assertTrue($labels['pig']['pastille'] ?? FALSE, 'et la pastille, qui dit le solde, aussi');
		$this->assertTrue($labels['emptyAway']['pastille'] ?? FALSE, 'un lieu à 0 € hors de l\'image laisse la pastille se poser');
		$this->assertEquals(0.0, (float)($labels['emptyAway']['pastilleMoved'] ?? -1), 'à sa place, avant les étiquettes de rang suivant');

	}

	/**
	 * Les lettres tondues dans l'herbe se lisent sous une étiquette de lieu, comme l'adresse tondue du POC : celle dont le
	 * lieu est sur des lettres s'y pose sans s'écarter. L'étiquette d'un tas qui tomberait sur d'autres se retire, et la
	 * liste que reçoivent les bulles (`getBubbleBoxes()`) porte les deux boites. Les coins des lettres et du tas sont donnés
	 * en pixels du canevas, que `tagPoint` projette.
	 */
	public function testPlaceLabelCoversTheLettersThatPilesAvoid(): void {

		$labels = $this->spreadScript('
			const tagPoint = { set: (x, y) => ({ project: () => ({ x: -1 + x / 200, y: 1 - y / 150 }) }) };

			// Sur un canevas de 400 × 300, des lettres couvrent 100 × 40 pixels au milieu, d\'autres autant 100 pixels plus bas
			const middle = [[150, 130, 0], [250, 130, 0], [150, 170, 0], [250, 170, 0]];
			const lower = [[150, 230, 0], [250, 230, 0], [150, 270, 0], [250, 270, 0]];

			const spread = letters => {

				// Une étiquette de 80 × 30 dont le lieu est au milieu des premières lettres : sa boite, que les bulles reçoivent aussi,
				// ne se confond pas avec la leur
				const placeTag = tag(0, .1, 80, 30);
				// Le dessus du tas à 278 pixels : son étiquette de 100 × 40, son pied à `LABEL_GAP` au-dessus, tombe sur les secondes
				const quay = {
					element: { firstChild: { textContent: "quai" }, lastChild: { textContent: "0 €" }, get children() { return [this.firstChild, this.lastChild]; }, offsetWidth: 100, offsetHeight: 40, style: {} },
					label: { visible: true, position: { y: 3 }, center: { set() {} }, getWorldPosition: () => ({ project: () => ({ x: 0, y: 0 }) }) },
					pile: { weight: 100, box: [[190, 278, 0], [210, 298, 0]] },
					measured: null, width: 0, height: 0, pointX: 0, pointY: 0
				};
				const lettered = { ...scene([placeTag]), tagPoint, pileTags: [quay], decor: { getLetterBoxes: () => letters, getSignCorners: () => [] } };

				let placed = [];

				for(let frame = 0; frame < 120; frame++) {
					placed = lettered.spread(1 / 60);
				}

				return {
					shown: placeTag.label.visible,
					moved: Math.hypot(placeTag.offsetX, placeTag.offsetY),
					quay: quay.label.visible,
					// Arrondies, la projection rendant un pixel à 1e-13 près
					placed: placed.map(({ x, y, width, height }) => [x, y, width, height].map(Math.round))
				};

			};

			process.stdout.write(JSON.stringify({ both: spread([middle, lower]), middleOnly: spread([middle]) }));
		');

		$both = $labels['both'] ?? [];

		$this->assertTrue($both['shown'] ?? FALSE, 'l\'étiquette dont le lieu est sur des lettres tondues reste montrée');
		$this->assertEquals(0.0, (float)($both['moved'] ?? -1), 'sur sa place, par-dessus les lettres, sans s\'en écarter');
		$this->assertFalse($both['quay'] ?? TRUE, 'l\'étiquette du quai qui tomberait sur d\'autres lettres se retire');
		$this->assertTrue(in_array([200, 150, 100, 40], $both['placed'] ?? []) and in_array([200, 250, 100, 40], $both['placed'] ?? []), 'les bulles reçoivent les deux boites de lettres');
		$this->assertTrue($labels['middleOnly']['quay'] ?? FALSE, 'sans les secondes lettres, elle a sa place au-dessus de son tas');

	}

	/**
	 * Rien ne se pose sur l'enseigne du fond, comme dans la maquette (ETI-42) : une étiquette de lieu dont le lieu tombe sur
	 * ses lettres s'en écarte, celle d'un tas qui y tomberait se retire, et les bulles la reçoivent. Ses coins sont
	 * donnés en pixels du canevas, que `tagPoint` projette.
	 */
	public function testNoLabelStandsOnTheSign(): void {

		$labels = $this->spreadScript('
			const tagPoint = { set: (x, y) => ({ project: () => ({ x: -1 + x / 200, y: 1 - y / 150, z: 0 }) }) };

			// Sur un canevas de 400 × 300, l\'enseigne couvre 100 × 40 pixels au milieu
			const corners = [[150, 130, 0], [250, 130, 0], [150, 170, 0], [250, 170, 0]];

			// L\'étiquette du lieu et celle du tas se posent chacune seule, pour qu\'aucune n\'écarte l\'autre
			const spread = (signed, pile) => {

				const placeTag = tag(0, .1, 80, 30);
				// Le dessus du tas à 188 pixels : son étiquette de 100 × 40, son pied à `LABEL_GAP` au-dessus, tombe sur l\'enseigne
				const quay = {
					element: { firstChild: { textContent: "quai" }, lastChild: { textContent: "0 €" }, get children() { return [this.firstChild, this.lastChild]; }, offsetWidth: 100, offsetHeight: 40, style: {} },
					label: { visible: true, position: { y: 3 }, center: { set() {} }, getWorldPosition: () => ({ project: () => ({ x: 0, y: 0 }) }) },
					pile: { weight: 100, box: [[190, 188, 0], [210, 208, 0]] },
					measured: null, width: 0, height: 0, pointX: 0, pointY: 0
				};
				const town = { ...scene(pile ? [] : [placeTag]), tagPoint, pileTags: pile ? [quay] : [], decor: { getLetterBoxes: () => [], getSignCorners: () => signed ? [corners] : [] } };

				let placed = [];

				for(let frame = 0; frame < 120; frame++) {
					placed = town.spread(1 / 60);
				}

				return {
					moved: Math.round(Math.hypot(placeTag.offsetX, placeTag.offsetY)),
					quay: quay.label.visible,
					placed: placed.map(({ x, y, width, height }) => [x, y, width, height].map(Math.round))
				};

			};

			process.stdout.write(JSON.stringify({ signed: spread(true, false), bare: spread(false, false), signedPile: spread(true, true), barePile: spread(false, true) }));
		');

		$this->assertEquals(0, $labels['bare']['moved'] ?? -1, 'sans enseigne, l\'étiquette reste sur son lieu');
		$this->assertTrue(($labels['signed']['moved'] ?? 0) > 0, 'sur l\'enseigne, l\'étiquette de lieu s\'en écarte');
		$this->assertTrue($labels['barePile']['quay'] ?? FALSE, 'sans enseigne, l\'étiquette du quai a sa place au-dessus de son tas');
		$this->assertFalse($labels['signedPile']['quay'] ?? TRUE, 'celle qui tomberait sur l\'enseigne se retire');
		$this->assertTrue(in_array([200, 150, 100, 40], $labels['signed']['placed'] ?? []), 'les bulles reçoivent la boite de l\'enseigne');

	}

	/**
	 * Les deux vues : le départ tient le bourg seul, et un grand champ en sort par la gauche ; la vue d'ensemble tient le bourg
	 * et le champ ; sans plan, toutes deux tiennent le bourg. Sur un téléphone, la barre sous le canevas, le départ tient la
	 * place seule et le bourg en sort ; sans place, il tient le bourg. Chacune pose son sujet dans le cadre moins ses marges en
	 * pixels, à trois formes de canevas, par son recul et sa cible (`setPoses()`), au zoom 1, et le touche sur un axe : elle ne
	 * recule pas plus qu'il ne faut. La brume commence derrière le coin le plus lointain de la vue d'ensemble.
	 */
	public function testViewsHoldTheTownAndTheField(): void {

		$views = $this->node('
			const directory = '.json_encode(LIME_DIRECTORY).';

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {

				const { readFileSync } = await import("node:fs");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");

				const document = { addEventListener() {} };
				const { TownScene } = new Function("document", readFileSync(directory + "/accounting/town/static/js/town.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townVehicles.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townCurves.js", "utf8") + "; return { TownScene };")(document);

				// Le bourg, sa place au milieu, et un champ à l\'ouest du bourg, de `width` mètres d\'est en ouest et de 48 m du nord au sud
				const town = TownScene.getBox(-71, 81, -63, 71, 10);
				const plaza = TownScene.getBox(-30, 40, -25, 25, 10);
				const field = width => TownScene.getBox(-101 - width, -101, -20, 28, 0);

				// Les vues posées à leur cadre sur un canevas de `size`, la barre posée dessus quand `overlaid`, une fiche de `side`
				// pixels à droite, la pastille du résultat large de `room`. Ce que `setPoses()` lit de la scène hors du cadre, la
				// caméra et la prairie, ne compte pas ici
				const frame = (poses, size, overlaid, side, room = 0) => TownScene.prototype.setPoses.call({
					three: { THREE }, size: { ...size, above: 0 }, phone: (overlaid === false), poses, sheetRoom: side, room,
					bound: TownScene.getBound(THREE, poses.overview.corners), controls: {}, camera: { updateProjectionMatrix() {} }, grass: { scale: { setScalar() {} } }
				});

				// La boite d\'un sujet en pixels dans une vue posée, et ses écarts aux marges
				const place = (view, poses, corners, size, margins) => {

					const pose = poses[view];

					const { width, height } = size;
					const point = new THREE.Vector3();
					const xs = corners.map(corner => (point.set(...corner).project(pose.eye).x + 1) / 2 * width);
					const ys = corners.map(corner => (1 - point.set(...corner).project(pose.eye).y) / 2 * height);
					const box = [Math.min(...xs), Math.min(...ys), Math.max(...xs), Math.max(...ys)];

					return {
						box,
						gaps: [box[0] - margins.left, box[1] - margins.top, width - margins.right - box[2], height - margins.bottom - box[3]].map(gap => Math.round(gap * 100) / 100),
						// L\'œil regarde ce qu\'il vise depuis l\'angle de sa vue, et ce qu\'il vise est au sol
						aim: [pose.target.y, pose.position.clone().sub(pose.target).normalize().distanceTo(TownScene.getDirection(THREE, view)), pose.position.distanceTo(pose.target) - pose.distance, pose.eye.zoom]
					};

				};

				const canvases = [[1854, 900, true, 336], [897, 736, true, 0], [360, 300, false, 0]].map(([width, height, overlaid, side]) => {

					const poses = TownScene.getPoses(THREE, town, field(400), plaza);
					const size = { width, height };
					frame(poses, size, overlaid, side);

					const start = place("start", poses, overlaid ? town : plaza, size, TownScene.getMargins("start", height, overlaid, side));
					const overview = place("overview", poses, [...town, ...field(400)], size, TownScene.getMargins("overview", height, overlaid, side));

					return {
						size: [width, height],
						overlaid,
						start: start.gaps,
						townOut: Math.min(...place("start", poses, town, size, TownScene.getMargins("start", height, overlaid, side)).gaps),
						fieldWest: place("start", poses, field(400), size, TownScene.getMargins("start", height, overlaid, side)).box[0],
						overview: overview.gaps,
						aims: [start.aim, overview.aim]
					};

				});

				// La place sur un canevas large et bas, où la hauteur la borne : la pastille du résultat, large de 300 pixels, y
				// déborde de l\'air laissé sur les côtés, et décalerait le départ d\'un téléphone si elle y gardait sa place
				const besideResult = [true, false].map(overlaid => [0, 300].map(room => {
					const poses = TownScene.getPoses(THREE, town, null, plaza);
					frame(poses, { width: 800, height: 300 }, overlaid, 0, room);
					return poses.start.target.x;
				}));

				const bare = TownScene.getPoses(THREE, town, null);
				const square = { width: 360, height: 300 };
				frame(bare, square, false, 0);

				process.stdout.write(JSON.stringify({
					canvases,
					bare: bare.overview.corners.length === town.length,
					besideResult: besideResult.map(([without, withRoom]) => Math.round((withRoom - without) * 1000) / 1000),
					barePhone: place("start", bare, town, square, TownScene.getMargins("start", 300, false, 0)).gaps,
					// La brume au plancher, à 900 m, et au recul où elle commence derrière son plancher
					fog: [400, 900, 700 / TownScene.FOG.share].map(distance => TownScene.getFog(distance)),
					margins: [TownScene.getMargins("start", 1083, true, 0), TownScene.getMargins("start", 541.5, true, 0), TownScene.getMargins("start", 541.5, false, 0), TownScene.getMargins("overview", 2000, true, 336)],
					sheetLeft: [TownScene.hasSheetLeft(true, 1299), TownScene.hasSheetLeft(true, 1300), TownScene.hasSheetLeft(false, 897)]
				}));

			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		');

		foreach($views['canvases'] ?? [] as ['size' => [$width, $height], 'overlaid' => $overlaid, 'start' => $start, 'townOut' => $townOut, 'fieldWest' => $fieldWest, 'overview' => $overview, 'aims' => $aims]) {

			$held = $overlaid ? 'le bourg' : 'la place';

			$this->assertTrue(min($start) >= -.5, 'à '.$width.' × '.$height.', le départ tient '.$held.' dans ses marges ('.implode(', ', $start).')');
			$this->assertTrue(min($start) <= .5, 'à '.$width.' × '.$height.', le départ montre '.$held.' au plus grand, contre une de ses marges');

			if($overlaid === FALSE) {
				$this->assertTrue($townOut < -10, 'à '.$width.' × '.$height.', la barre sous le canevas, le bourg sort du départ ('.$townOut.')');
			}

			$this->assertTrue($fieldWest < 0, 'à '.$width.' × '.$height.', un champ de 400 m sort du départ par la gauche');
			$this->assertTrue(min($overview) >= -.5, 'à '.$width.' × '.$height.', la vue d\'ensemble tient le bourg et le champ dans ses marges ('.implode(', ', $overview).')');
			$this->assertTrue(min($overview) <= .5, 'à '.$width.' × '.$height.', le sujet de la vue d\'ensemble touche une de ses marges');

			foreach($aims as [$targetHeight, $direction, $distance, $zoom]) {
				$this->assertTrue(abs($targetHeight) < .001 and $direction < .0001 and abs($distance) < .001, 'à '.$width.' × '.$height.', chaque vue vise le sol depuis son angle, à son recul');
				$this->assertEquals(1, $zoom, 'à '.$width.' × '.$height.', le cadre ne zoome pas l\'image');
			}

		}

		$this->assertTrue($views['bare'] ?? FALSE, 'sans plan, la vue d\'ensemble tient ce que tient le départ, depuis son angle à elle');
		$this->assertTrue(abs($views['besideResult'][0] ?? 0) > 1, 'au bureau, sur un canevas où la hauteur borne le bourg, la place de la pastille du résultat décale le départ');
		$this->assertEquals(0, $views['besideResult'][1] ?? NULL, 'sur un téléphone, le départ ne garde rien pour la pastille, dont le socle n\'est pas dans son cadre');
		$this->assertTrue(min($views['barePhone'] ?? [-1]) >= -.5 and min($views['barePhone'] ?? [1]) <= .5, 'sans place, le départ d\'un téléphone tient le bourg et le touche');
		// La brume de la maquette (`main.js`) : à une fois et demie le recul, jamais avant 700 m, sur 2 400 m. Le shader la calcule
		// par un `smoothstep()` de son début à sa fin, que GLSL ne définit pas quand le début atteint la fin : elle finit toujours
		// après avoir commencé, à tout recul (`Camera`)
		$this->assertEquals([[700, 3100], [1350, 3750], [700, 3100]], $views['fog'] ?? NULL, 'la brume à 400 m, à 900 m, et au recul où elle quitte son plancher');

		$this->assertEquals(['top' => 195, 'bottom' => 165, 'left' => 18, 'right' => 18], $views['margins'][0] ?? NULL, 'les marges du départ à 1083 px de haut');
		$this->assertEquals(['top' => 118, 'bottom' => 86, 'left' => 18, 'right' => 18], $views['margins'][1] ?? NULL, 'à moitié de cette hauteur, la barre posée sur le canevas, leurs planchers');
		$this->assertEquals(['top' => 97.5, 'bottom' => 82.5, 'left' => 18, 'right' => 18], $views['margins'][2] ?? NULL, 'la barre sous le canevas : ni plancher, la marge suit la hauteur');
		$this->assertEquals(['top' => 66, 'bottom' => 86, 'left' => 18, 'right' => 354], $views['margins'][3] ?? NULL, 'la vue d\'ensemble, plus la fiche à droite');
		$this->assertEquals([TRUE, FALSE, FALSE], $views['sheetLeft'] ?? NULL, 'la fiche passe à gauche avec un plan, sous 1300 px de canevas');

	}

	/**
	 * Sur un téléphone, le départ resserré sur la place s'élargit au socle du résultat quand la clôture commence
	 * (`TownScene.glideClosing()`) : la carte des écritures se pose contre lui. Il se resserre quand la lecture revient avant
	 * elle, glisse d'une image à l'autre quand la scène bouge, et le bureau, qui tient déjà le bourg, n'en change rien.
	 */
	public function testPhoneStartWidensToTheResultForTheClosing(): void {

		$widened = $this->node('
			const directory = '.json_encode(LIME_DIRECTORY).';

			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {

				const { readFileSync } = await import("node:fs");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");

				const document = { addEventListener() {} };
				const { TownScene } = new Function("document", readFileSync(directory + "/accounting/town/static/js/town.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townVehicles.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townCurves.js", "utf8") + "; return { TownScene };")(document);

				// Le bourg, sa place au milieu, et le socle du résultat dans le bourg, hors de la place
				const town = TownScene.getBox(-71, 81, -63, 71, 10);
				const plaza = TownScene.getBox(-30, 40, -25, 25, 10);
				const socle = TownScene.getBox(48, 60, -55, 60, 4);

				// Une scène de 360 × 300, posée au départ, la clôture commencée ou non, la scène en mouvement ou non, et la place
				// que la pastille du résultat demande à droite du bourg (`room`) sur un canevas plus grand
				const scene = (phone, moving, room = 0, width = 360, height = 300) => {
					const poses = TownScene.getPoses(THREE, town, null, plaza, [...plaza, ...socle]);
					const town3d = {
						three: { THREE }, size: { width, height, above: 0 }, phone, poses, sheetRoom: 0, room, widening: 0, moving, headClosing: false,
						bound: TownScene.getBound(THREE, poses.overview.corners), controls: {}, camera: { updateProjectionMatrix() {} }, grass: { scale: { setScalar() {} } },
						placed: 0, placeCamera() { this.placed++; }, obstaclesStale: false,
						setPoses: TownScene.prototype.setPoses
					};
					town3d.setPoses();
					return town3d;
				};

				// La part du socle que le départ montre, de 0 à 1, en pixels du canevas
				const v = new THREE.Vector3();
				const held = town3d => {
					const inside = socle.filter(corner => { v.set(...corner).project(town3d.poses.start.eye); const [x, y] = [(v.x + 1) / 2 * 360, (1 - v.y) / 2 * 300]; return x >= -.5 && x <= 360.5 && y >= -.5 && y <= 300.5; });
					return inside.length / socle.length;
				};
				const glide = (town3d, closing, delta = .1) => { town3d.headClosing = closing; TownScene.prototype.glideClosing.call(town3d, delta); };
				const target = town3d => Math.round(town3d.poses.start.target.x * 1000) / 1000;

				const phone = scene(true, false);
				const before = { held: held(phone), target: target(phone) };
				glide(phone, true);
				const during = { held: held(phone), widening: phone.widening, placed: phone.placed, stale: phone.obstaclesStale };
				glide(phone, false);
				const after = { widening: phone.widening, target: target(phone) };

				const moving = scene(true, true);
				glide(moving, true);
				const step = moving.widening;

				// Pendant la clôture, la carte dit le résultat et la pastille est inactive (`showClosing()`) : sa place ne compte pas,
				// sur un canevas assez large pour qu\'elle tienne sans reculer
				const roomy = scene(true, false, 200, 800, 600);
				glide(roomy, true);
				const plain = scene(true, false, 0, 800, 600);
				glide(plain, true);
				const kept = (target(roomy) !== target(plain));

				const desk = scene(false, false);
				const deskBefore = target(desk);
				glide(desk, true);

				process.stdout.write(JSON.stringify({ before, during, after, step, kept, desk: { widening: desk.widening, moved: target(desk) !== deskBefore, held: held(desk) } }));

			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		');

		$this->assertTrue(($widened['before']['held'] ?? 1) < 1, 'avant la clôture, le départ du téléphone tient la place, et le socle en sort');
		$this->assertEquals(1, $widened['during']['held'] ?? NULL, 'la clôture commencée, le départ du téléphone montre le socle en entier (mutant : la clôture ignorée)');
		$this->assertEquals(1, $widened['during']['widening'] ?? NULL, 'immobile, la scène y passe d\'un coup');
		$this->assertEquals(1, $widened['during']['placed'] ?? NULL, 'la caméra se pose au nouveau cadre');
		$this->assertTrue($widened['during']['stale'] ?? FALSE, 'le cadre posé, le vol de la montgolfière se relit');
		$this->assertEquals(['widening' => 0, 'target' => $widened['before']['target'] ?? NULL], $widened['after'] ?? NULL, 'la lecture revenue avant la clôture, le départ retrouve la place');
		$this->assertTrue(($widened['step'] ?? 1) > 0 and ($widened['step'] ?? 1) < 1, 'en mouvement, le cadre glisse vers le socle d\'une image à l\'autre');
		$this->assertFalse($widened['kept'] ?? TRUE, 'pendant la clôture, le départ du téléphone ne garde pas la place de la pastille du résultat, que la carte remplace (mutant : la place gardée)');
		$this->assertEquals(['widening' => 0, 'moved' => FALSE, 'held' => 1], $widened['desk'] ?? NULL, 'au bureau, le départ tient déjà le socle, et la clôture n\'y change rien');

	}

	/**
	 * La vue d'ensemble de la 7, aucune fiche ouverte, pose au moins sept noms sur neuf en janvier, en juin et en octobre,
	 * parmi la trésorerie, les lieux et les pastilles du résultat et de la trésorerie, et toujours la trésorerie, sur le
	 * canevas d'un écran de 1854 px (1422 × 812) comme sur un grand (2560 × 1440). Les plaques des frises y grandissent
	 * jusqu'au plafond de chacune (`TownScene.growPlates()`), et seules celles qui se lisent à la taille du canevas
	 * repoussent un nom (`TownPlate.getLegible()`).
	 *
	 * Les données sont recopiées du relevé fait dans Chrome le 26/10 sur la 7, en lecture seule : les coins du bourg et du
	 * champ tenus par la vue d'ensemble, les rectangles de l'en-tête, de la barre et des boutons, les emprises du cochon et
	 * des bâtiments, les points des étiquettes avec leur largeur et leur hauteur de chaque mois (le point du résultat et le
	 * coin de son socle suivent sa courbe), et les plaques des frises et de l'étalage, chacune par son pied et son papier en
	 * mètres. Le test garde donc l'angle de `VIEWS.overview`, la croissance et la règle des plaques, et ne suit pas la
	 * géométrie : un lieu déplacé dans `PLACES`, un décor neuf ou des écritures nouvelles sur la 7 ne le font pas tomber.
	 * Après un tel changement, refaire le relevé dans la console de Chrome, en vue d'ensemble, après `stopAt()` et 2,5 s, une
	 * fois par mois relevé, et pour le grand canevas après avoir posé 2560 × 1440 px sur le `.scene-frame`, qu'aucun écran de
	 * poste ne donne. Une plaque s'y écrit `[x, y, z, gauche, largeur, hauteur]`, son papier ramené en mètres et à un ancrage
	 * nul :
	 *
	 *   const s = TownScene.current, v = new s.three.THREE.Vector3(), field = TownField.getOutline(s.payload.plan).corners, all = s.poses.overview.corners;
	 *   const plate = p => [...p.sprite.getWorldPosition(v).toArray(), (p.paper[0] - p.anchor * p.canvas.width) * p.perPixel, p.paper[1] * p.perPixel, p.paper[2] * p.perPixel, p.sprite.visible];
	 *   copy(JSON.stringify({ town: all.slice(0, all.length - field.length), field, overlays: s.overlays, above: s.size.above,
	 *     buildings: [s.pig.getBuilding(), ...s.places.getBuildings()].map(({ corners }) => corners),
	 *     tags: s.tags.slice().sort((a, b) => a.order - b.order).filter(tag => tag.active).map(tag => ({ at: tag.label.getWorldPosition(v).toArray(), width: tag.width, height: tag.height, beside: tag.beside })),
	 *     plates: s.plates.map(plate), stall: [...s.stall.getPiles(s.stall.set).map(({ plate: p }) => p), ...s.stall.choices].map(plate) }));
	 */
	public function testOverviewKeepsSevenPlaceNamesOnTheSeven(): void {

		$placed = $this->node('
			const directory = '.json_encode(LIME_DIRECTORY).';

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {

				const { readFileSync } = await import("node:fs");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");

				const document = { addEventListener() {} };
				const { TownScene, TownPlate, TownPlaces, TownResultCurve, TownTreasuryCurve, TownPiggyBank } = new Function("document", readFileSync(directory + "/accounting/town/static/js/town.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townVehicles.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townCurves.js", "utf8") + "; return { TownScene, TownPlate, TownPlaces, TownResultCurve, TownTreasuryCurve, TownPiggyBank };")(document);

				// Le dessus des étiquettes des lieux et du résultat, le nom du cochon, la hauteur des noms des salaires et des ventes, et
				// le bord sud du socle du résultat, clôture comprise, se lisent dans le produit (`TownPlaces.getCorners()`,
				// `TownPiggyBank.getNameCorners()`, `TownPlaces.HEIGHTS`, `TownResultCurve.getCorners()`) : un changement de cadre y
				// change le relevé. La boite du cochon est celle de son modèle
				const pigBox = JSON.parse(readFileSync(directory + "/accounting/town/static/model/models.json", "utf8")).models.tresorerie.box;
				const top = TownPlaces.LABEL * 1.5;
				const { staff, customers } = TownPlaces.HEIGHTS;
				const result = TownResultCurve.ZERO + TownResultCurve.HEIGHT + TownResultCurve.LABEL * 1.5;
				const south = TownResultCurve.NORTH + TownResultCurve.LENGTH + TownResultCurve.CLOSING + TownResultCurve.MARGIN;
				const town = [[0,0,0],...TownPiggyBank.getNameCorners(pigBox),[42.6,0,2.6],[65.4,0,2.6],[42.6,0,25.4],[65.4,0,25.4],[54, customers + TownPlaces.LABEL / 2, 14],[-64.4,0,-54.4],[-41.6,0,-54.4],[-64.4,0,-31.6],[-41.6,0,-31.6],[-53, 15.3 + top, -43],[14.8,0,-57.2],[39.2,0,-57.2],[14.8,0,-32.8],[39.2,0,-32.8],[27, 16.2 + top, -45],[53.2,0,-32.8],[74.8,0,-32.8],[53.2,0,-11.2],[74.8,0,-11.2],[64, 13.7 + top, -22],[-64.7,0,43.3],[-37.3,0,43.3],[-64.7,0,70.7],[-37.3,0,70.7],[-51, 18.9 + top, 57],[-43.5,0,14],[-29.5,0,14],[-43.5,0,28],[-29.5,0,28],[-36.5, staff + TownPlaces.LABEL / 2, 21],[8.6,0,-34.5],[16,0,-34.5],[8.6,0,-27.1],[16,0,-27.1],[12.3, 4.7 + top, -30.8],[93,0,-64],[113,0,-64],[93,0,south],[113,0,south],[108,result,-64],[108,result,south],[-58.6,0,-103.4],[68.6,0,-103.4],[-58.6,0,-89.4],[68.6,0,-89.4],[-58.6,38.3,-103.4],[68.6,38.3,-103.4],[-58.6,0,97.4],[68.6,0,97.4],[-58.6,0,105.4],[68.6,0,105.4],[-58.6,18,101.4],[68.6,18,101.4],[-217.6,0,96.8],[-82.2,0,96.8],[-217.6,0,118.7],[-82.2,0,118.7],[-217.6,20.2,101.4],[-82.2,20.2,101.4],[-54.7,0,-140.3],[64.7,0,-140.3],[-54.7,0,-129.7],[64.7,0,-129.7],[74.6,0,98.5],[124.5,0,98.5],[74.6,0,104.4],[124.5,0,104.4]];
				const field = [[-741.5,0,6.2],[-741.5,0,6.6],[-731.1,0,123.1],[-731.0,0,123.4],[-730.5,0,126.9],[-730.2,0,128.0],[-728.9,0,131.4],[-728.4,0,132.4],[-726.4,0,135.4],[-725.6,0,136.2],[-723.0,0,138.7],[-722.1,0,139.3],[-719.0,0,141.1],[-717.9,0,141.6],[-714.5,0,142.7],[-714.0,0,142.8],[-528.1,0,177.7],[-527.5,0,177.8],[-524.0,0,178.0],[-522.9,0,178.0],[-519.4,0,177.5],[-519.0,0,177.4],[-261.3,0,119.3],[-260.5,0,119.1],[-259.8,0,118.7],[-230.3,0,100.2],[-230.1,0,100.1],[-117.5,0,22.5],[-116.7,0,21.7],[-116.0,0,20.8],[-115.6,0,19.7],[-101.2,0,-33.2],[-101.0,0,-33.8],[-101.0,0,-34.5],[-101.0,0,-84.1],[-101.1,0,-85.1],[-101.4,0,-86.0],[-109.7,0,-105.7],[-110.0,0,-106.4],[-125.9,0,-132.1],[-126.2,0,-132.5],[-128.5,0,-135.7],[-129.4,0,-136.6],[-132.5,0,-139.0],[-133.5,0,-139.7],[-137.1,0,-141.3],[-138.1,0,-141.7],[-514.0,0,-225.0],[-514.5,0,-225.1],[-518.1,0,-225.5],[-518.7,0,-225.5],[-697.2,0,-225.5],[-697.7,0,-225.5],[-701.3,0,-225.1],[-702.4,0,-224.8],[-705.8,0,-223.7],[-706.8,0,-223.2],[-709.8,0,-221.3],[-710.7,0,-220.6],[-713.2,0,-218.0],[-713.9,0,-217.2],[-715.8,0,-214.1],[-716.3,0,-213.1],[-717.5,0,-209.7],[-717.7,0,-208.8],[-741.5,0,-44.1],[-741.5,0,-43.4]];

				// Les deux canevas relevés, celui d\'un écran de 1854 px et un grand : l\'en-tête de l\'exercice, la barre de lecture et le
				// bouton plein écran, en pixels du canevas, ce que l\'en-tête en couvre depuis le haut (`above`, que le cadre lui laisse
				// dans `resize()`), et les étiquettes qui n\'y prennent pas la largeur du premier
				const canvases = {
					small: { size: [1422, 812], above: 103.8, overlays: [{ x: 203, y: 73.4, width: 374, height: 114.8 }, { x: 711, y: 768, width: 820.6, height: 56 }, { x: 1384, y: 774, width: 44, height: 44 }], wider: {} },
					large: { size: [2560, 1440], above: 130.8, overlays: [{ x: 203, y: 73.4, width: 374, height: 114.8 }, { x: 1280, y: 1396, width: 820.6, height: 56 }, { x: 2522, y: 1402, width: 44, height: 44 }], wider: { customers: [95, 95, 95] } }
				};

				// Chaque emprise avec le nom de l\'étiquette qui la nomme
				// Le cochon de la 7 est à 0,876 de la taille de son modèle, tourné de `PIG_TURN`, sur la terre de la place
				const [cos, sin] = [Math.cos(TownScene.PIG_TURN), Math.sin(TownScene.PIG_TURN)];
				const buildings = {
					treasury: TownScene.getBox(pigBox[0][0], pigBox[1][0], pigBox[0][2], pigBox[1][2], pigBox[1][1]).map(([x, y, z]) => [(x * cos + z * sin) * .876, .1 + y * .876, (z * cos - x * sin) * .876]),
					customers: TownScene.getBox(42.6, 65.4, 2.6, 25.4, 7.3),
					suppliers: TownScene.getBox(-64.4, -41.6, -54.4, -31.6, 15.3),
					investments: TownScene.getBox(14.8, 39.2, -57.2, -32.8, 16.2),
					associates: TownScene.getBox(53.2, 74.8, -32.8, -11.2, 13.7),
					state: TownScene.getBox(-64.7, -37.3, 43.3, 70.7, 18.9),
					other: TownScene.getBox(8.6, 16, -34.5, -27.1, 4.7)
				};

				// Le pied de chaque emprise, que son nom ne couvre pas (`TownPlaces.getBuildings()`) : du sol à mi-hauteur, l\'emprise
				// entière pour les ventes, nommées à côté, et pour le cochon
				const feet = Object.fromEntries(Object.entries(buildings).map(([name, corners]) => [name, (name === "treasury" || name === "customers") ? corners : corners.map(([x, y, z]) => [x, Math.min(y, Math.max(...corners.map(corner => corner[1])) / 2), z])]));

				// Les étiquettes rangées par `order`, leur point, leur largeur et leur hauteur en janvier, juin et octobre. Le nom du
				// cochon a son point contre sa croupe, qui suit sa taille, celle de la trésorerie. Aucun nom ne descend sur le pied
				// de son emprise, et celui d\'un bâtiment se tient le pied sur son point (`createTag()`). Les ventes se tiennent à droite
				// de leur bâtiment, le résultat à droite du coin de son socle, qui suit la tête du ruban, et la pastille de la
				// trésorerie au-dessus de la tête du sien. Le lieu des autres opérations, sans
				// étiquette sur la 7, n\'y pose que son bâtiment
				const tags = [
					["treasury", [[-1.68, 10.14, -9.25], [-1.69, 10.22, -9.32], [-1.78, 10.75, -9.81]], [108, 108, 108], 30, 0, 0],
					["customers", [54, customers, 14], [93, 93, 93], 51, 0, 1, () => buildings.customers],
					["suppliers", [-53, 15.3 + TownPlaces.LABEL, -43], [100, 100, 100], 51, .5, 1],
					["investments", [27, 16.2 + TownPlaces.LABEL, -45], [155, 155, 155], 51, .5, 1],
					["associates", [64, 13.7 + TownPlaces.LABEL, -22], [122, 122, 122], 68, .5, 1],
					["state", [-51, 18.9 + TownPlaces.LABEL, 57], [198, 198, 198], 68, .5, 1],
					["staff", [-36.5, staff, 21], [133, 99, 99], [68, 51, 51], 0, 1],
					["result", [[108, 11.2, -48.4], [108, 11.2, -0.4], [108, 14, 38]], [215, 215, 215], 51, .5, 2, month => [[[113, 8.2, -48.4]], [[113, 8.2, -0.4]], [[113, 11, 38]]][month]],
					["balance", [[-43, 9.27, 101.44], [5, 9.38, 101.44], [43.4, 10.1, 101.44]], [173, 173, 173], 51, .5, 2]
				];

				// Les plaques des frises : les mois, le titre et « 0 € » du résultat, puis les mois, l\'ouverture, le titre et le plus
				// bas de la trésorerie, qui n\'est pas encore planté en janvier
				const plates = [
					...[[-53.2,-2.35,4.7],[-43.6,-2.01,4.02],[-34,-2.65,5.31],[-24.4,-1.97,3.94],[-14.8,-2.15,4.31],[-5.2,-2.18,4.36],[4.4,-1.94,3.88],[14,-2.55,5.1],[23.6,-2.47,4.94],[33.2,-2.02,4.04],[42.8,-2.18,4.36],[52.4,-2.14,4.28]].map(([z, left, wide]) => [112, .3, z, left, wide, 2.8]),
					[97.6, 15, -67, -4.47, 8.95, 3.1],
					[109.5, 8.5, -62, -1.63, 3.26, 2.4],
					...[[-47.8,-2.35,4.7],[-38.2,-2.01,4.02],[-28.6,-2.65,5.31],[-19,-1.97,3.94],[-9.4,-2.15,4.31],[0.2,-2.18,4.36],[9.8,-1.94,3.88],[19.4,-2.55,5.1],[29,-2.47,4.94],[38.6,-2.02,4.04],[48.2,-2.18,4.36],[57.8,-2.14,4.28]].map(([x, left, wide]) => [x, .3, 105.84, left, wide, 2.8]),
					[-53.8, .6, 101.44, -9.25, 9.25, 4.6],
					[60.1, 17, 96.84, -5.28, 10.56, 3.1],
					[-8.01, 11.9, 101.44, -6.17, 12.35, 4.2, month => month > 0]
				];

				// Le plafond de chaque plaque, rang pour rang dans l\'ordre où les `drawPlates()` des deux frises les poussent
				const [resulting, treasuring] = [TownResultCurve.CEILINGS, TownTreasuryCurve.CEILINGS];
				const ceilings = [...Array(12).fill(resulting.month), resulting.title, resulting.zero, ...Array(12).fill(treasuring.month), treasuring.opening, treasuring.title, treasuring.lowest];

				// Les plaques de l\'étalage de chaque mois relevé, `[x, gauche, largeur, hauteur]` : une pile vide n\'a pas de plaque
				const stall = [
					[[-150.8,-2.81,0,0],[-192.4,-2.57,5.14,3.49],[-182,-2.3,4.61,3.49],[-140.4,-3.42,0,0],[-130,-2.61,0,0],[-161.2,-2.6,0,0],[-171.6,-2.46,4.91,4.97],[-98.8,-3.51,0,0],[-119.6,-3.47,0,0],[-109.2,-3.75,0,0],[-88.4,-4.26,8.52,4.97],[-213.2,-2.79,5.58,2.01],[-202.8,-2.93,5.86,2.01]],
					[[-109.2,-2.66,5.31,3.49],[-130,-2.57,5.14,3.49],[-192.4,-2.47,4.93,3.49],[-182,-3.42,6.85,3.49],[-150.8,-2.61,5.22,3.49],[-171.6,-2.6,5.2,3.49],[-161.2,-2.47,4.93,4.97],[-140.4,-3.51,7.02,4.97],[-98.8,-3.47,6.94,3.49],[-119.6,-3.75,7.49,3.49],[-88.4,-4.26,8.52,4.97],[-213.2,-2.79,5.58,2.01],[-202.8,-2.93,5.86,2.01]],
					[[-192.4,-2.81,5.61,3.49],[-150.8,-2.57,5.14,3.49],[-171.6,-2.81,5.61,3.49],[-182,-3.42,6.85,3.49],[-161.2,-2.61,5.22,3.49],[-130,-2.6,5.2,3.49],[-98.8,-2.47,4.93,4.97],[-109.2,-3.51,7.02,4.97],[-140.4,-3.47,6.94,3.49],[-119.6,-3.75,7.49,3.49],[-88.4,-4.26,8.52,4.97],[-213.2,-2.79,5.58,2.01],[-202.8,-2.93,5.86,2.01]]
				];

				const plate = (x, y, z, left, wide, tall, visible) => Object.assign(Object.create(TownPlate.prototype), {
					sprite: { visible, getWorldPosition: target => target.set(x, y, z), layers: { set() {}, isEnabled: () => true }, scale: new THREE.Vector3() },
					paper: [left, wide, tall], anchor: 0, canvas: { width: 0, height: 0 }, perPixel: 1, growth: 1, ceiling: TownPlate.GROWTH
				});

				const count = (canvas, month) => {

					const { size: [width, height], above, overlays, wider } = canvases[canvas];

					const poses = TownScene.getPoses(THREE, town, field);
					Object.entries(poses).forEach(([view, pose]) => Object.assign(pose, TownScene.getFraming(THREE, pose.eye, view, pose.corners, { width, height }, TownScene.getMargins(view, height, true, 0, above))));
					const pose = poses.overview;

					const stallPlates = stall[month].map(([x, left, wide, tall]) => plate(x, .2, 118.44, left, wide, tall, wide > 0));

					const scene = {
						tags: tags.map(([name, at, widths, talls, lift, rank, beside = () => null], order) => ({
							name,
							label: { visible: true, center: { set() {} }, getWorldPosition: target => target.set(...(Array.isArray(at[0]) ? at[month] : at)) },
							element: { firstChild: { textContent: name }, lastChild: { textContent: String((wider[name] ?? widths)[month]) }, get children() { return [this.firstChild, this.lastChild]; }, offsetWidth: (wider[name] ?? widths)[month], offsetHeight: Array.isArray(talls) ? talls[month] : talls, style: {} },
							lift, rank, kept: (rank === 0), active: true, beside: beside(month), above: (name === "customers") ? null : (feet[name] ?? null), below: null, avoids: null, gap: (name === "result") ? TownScene.BESIDE_RESULT : TownScene.BESIDE, edge: (name === "result") ? "hide" : "clamp", place: (rank === 1), holds: false, notch: null, sizes: null, avoidsField: (name === "result" || name === "balance"), order, measured: null, width: 0, height: 0, depth: 0, x: 0, y: 0, pointX: 0, pointY: 0, visible: false, placed: false, empty: false, offsetX: 0, offsetY: 0, shownX: null, shownY: null
						})),
						obstacleSources: [], overlays, bands: [], pileTags: [], tagPoint: new THREE.Vector3(), plateAxis: new THREE.Vector3(), bubbles: { tags: [] }, outline: { corners: field }, starLabel: null, closingTag: null, flightCover: null, phone: false,
						plates: plates.map(([x, y, z, left, wide, tall, shown = () => true], rank) => Object.assign(plate(x, y, z, left, wide, tall, shown(month)), { ceiling: ceilings[rank] })),
						stall: { getPlateCorners: camera => TownPlate.getShownCorners(stallPlates, camera, new THREE.Vector3(), new THREE.Vector3()) },
						labels: { getSize: () => ({ width, height }) },
						camera: pose.eye,
						treasuryCurve: { getTitlePlate: () => null, label: null },
						decor: { getLetterBoxes: () => [], getSignCorners: () => [] },
						spread: TownScene.prototype.spread,
						getOpeningBox: () => null,
						getObstacles: TownScene.prototype.getObstacles,
						addObstacles: TownScene.prototype.addObstacles,
						spreadPiles: TownScene.prototype.spreadPiles,
						getScreenTop: TownScene.prototype.getScreenTop,
						getScreenBox: TownScene.prototype.getScreenBox,
						getBuildingBoxes: TownScene.prototype.getBuildingBoxes,
						getPlateBoxes: TownScene.prototype.getPlateBoxes
					};

					const labels = Object.fromEntries(scene.tags.map(tag => [tag.name, tag.label]));
					const [pig, ...places] = Object.entries(buildings).map(([name, corners]) => ({ label: labels[name], corners, foot: feet[name] }));

					// Les plaques grandissent du recul de la vue d\'ensemble sur celui du départ. Le départ se cadre ici sans la place du
					// résultat ni celle de la fiche, que le produit lui ajoute : la vue d\'ensemble recule de plus de deux fois le départ,
					// au-delà de tous les plafonds, et la croissance n\'en dépend pas
					TownScene.prototype.growPlates.call({ poses, controls: { getDistance: () => pose.distance }, plates: scene.plates });

					scene.pig = { getBuilding: () => pig };
					scene.places = { getBuildings: () => places };

					scene.addObstacles((width, height) => scene.getBuildingBoxes(width, height));
					scene.addObstacles(() => scene.overlays);
					scene.addObstacles((width, height) => scene.getPlateBoxes(width, height));

					scene.spread(0);

					return scene.tags.filter(tag => tag.placed === false).map(tag => tag.name);

				};

				process.stdout.write(JSON.stringify({ plates: [plates.length, ceilings.length], ...Object.fromEntries(Object.keys(canvases).map(canvas => [canvas, { january: count(canvas, 0), june: count(canvas, 1), october: count(canvas, 2) }])) }));

			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		');

		$this->assertEquals([29, 29], $placed['plates'] ?? NULL, 'le relevé porte les 12 + 2 plaques du résultat et les 12 + 3 de la trésorerie, autant que de plafonds');

		foreach(['small' => '1422 × 812', 'large' => '2560 × 1440'] as $canvas => $size) {

			foreach(['january' => 'janvier', 'june' => 'juin', 'october' => 'octobre'] as $month => $name) {

				$missing = $placed[$canvas][$month] ?? NULL;

				$this->assertTrue(is_array($missing) and count($missing) <= 2, 'en '.$name.', sur '.$size.', la vue d\'ensemble de la 7 pose au moins 7 noms sur 9, sans '.implode(', ', $missing ?? ['relevé illisible']));
				$this->assertFalse(in_array('treasury', $missing ?? ['treasury']), 'en '.$name.', sur '.$size.', la trésorerie est posée');

			}

		}

	}

	/**
	 * Au départ, le cadre garde à droite du bourg la place de la pastille du résultat (`room`) sans jamais le rapetisser : le
	 * recul reste celui d'un cadre sans place. Quand la place tient dans le rectangle libre, le bourg s'écarte vers la gauche
	 * sans passer la marge et la laisse libre à sa droite. Quand elle n'y tient pas, ou que le cadre sans place la laisse
	 * déjà, le bourg ne bouge pas.
	 */
	public function testStartKeepsTheResultRoomWithoutShrinkingTheTown(): void {

		$frames = $this->node('
			const directory = '.json_encode(LIME_DIRECTORY).';

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {

				const { readFileSync } = await import("node:fs");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");

				const document = { addEventListener() {} };
				const { TownScene } = new Function("document", readFileSync(directory + "/accounting/town/static/js/town.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townVehicles.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townCurves.js", "utf8") + "; return { TownScene };")(document);

				const town = TownScene.getBox(-71, 81, -63, 71, 10);

				// Le recul, la place de l\'œil d\'est en ouest et les écarts du bourg aux marges gauche et droite, en pixels
				const frame = (width, height, room) => {

					const pose = TownScene.getPoses(THREE, town, null).start;
					const margins = TownScene.getMargins("start", height, true, 0);
					const { distance, position } = TownScene.getFraming(THREE, pose.eye, "start", pose.corners, { width, height }, margins, room);

					const point = new THREE.Vector3();
					const xs = town.map(corner => (point.set(...corner).project(pose.eye).x + 1) / 2 * width);

					return { distance, x: position.x, left: Math.min(...xs) - margins.left, right: width - margins.right - Math.max(...xs) };

				};

				process.stdout.write(JSON.stringify(Object.fromEntries([[1854, 1083], [1422, 812], [1200, 736], [897, 736], [345, 300]].map(([width, height]) => [width, {
					centered: frame(width, height, 0),
					small: frame(width, height, 20),
					kept: frame(width, height, 212)
				}]))));

			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		');

		$this->assertEquals(5, count($frames), 'le départ se pose aux cinq canevas');
		$this->assertTrue(($frames[1200]['kept']['x'] ?? 0) !== ($frames[1200]['centered']['x'] ?? 0), 'à 1200 px, le cadre sans place ne la laisse pas, et le bourg s\'écarte pour elle');

		foreach($frames as $width => ['centered' => $centered, 'small' => $small, 'kept' => $kept]) {

			$this->assertEquals(round($centered['distance'], 6), round($kept['distance'], 6), 'à '.$width.' px, la place de la pastille ne rapetisse pas le bourg');
			$this->assertEquals(round($centered['x'], 3), round($small['x'], 3), 'à '.$width.' px, une place que le cadre sans place laisse déjà ne le déplace pas');

			if($centered['left'] + $centered['right'] >= 212) {
				$this->assertTrue($kept['right'] >= 212 - .01 and $kept['left'] >= -.01, 'à '.$width.' px, la place tient à droite du bourg, qui ne passe pas la marge gauche ('.round($kept['left']).' et '.round($kept['right']).' px)');
			} else {
				$this->assertEquals(round($centered['x'], 3), round($kept['x'], 3), 'à '.$width.' px, une place qui ne tient pas laisse le bourg où il est');
			}

		}

	}

	/**
	 * Le champ dessiné (`TownField.getDrawnBox()`) et le sol des salaires, dans ses deux positions
	 * (`TownScene.getStaff()`), se tiennent hors des lieux, de leurs sentiers, des objets du décor à leur place (hors de la
	 * table, du barbecue et du bonhomme de neige, la fête des salaires posée dans leur clairière), de la
	 * place, des rues, des trajets des véhicules pris tous les mètres, de la mare, de l'enseigne et de l'adresse tondue.
	 * Sans plan, quatre exemptions nommées : l'entrée du champ ouvre sur l'ouest de la place du cochon, le sol des salaires
	 * aussi, le sentier de l'État traverse ce sol, qui ne se dessine pas, et le camion s'arrête sur lui, le nez sur le sol
	 * clair du champ. Le sol des salaires déborde sur l'entrée du champ, et un clic dans cette part commune ouvre les
	 * salaires, le champ dessiné n'ayant rien à cliquer. Le champ entre dans le cadre d'ouverture sans le changer.
	 */
	public function testDrawnFieldAndStaffStayClear(): void {

		$clear = $this->node('
			const directory = '.json_encode(LIME_DIRECTORY).';

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {

				const { readFileSync } = await import("node:fs");
				const vm = await import("node:vm");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");
				const { sceneBuildModel } = await import("file://" + directory + "/base/scene/static/js/model.js");

				const load = file => readFileSync(directory + "/" + file);
				const json = file => JSON.parse(load(file).toString("utf8"));
				const pair = folder => {
					const bin = load(folder + "/models.bin");
					return { index: json(folder + "/models.json"), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };
				};
				const common = pair("base/scene/static/model");
				const town = pair("accounting/town/static/model");
				const baked = town.index.models;

				const files = ["production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townSeason.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townAnimals.js", "accounting/town/static/js/townDecor.js"];
				const source = files.map(file => load(file).toString("utf8")).join("\n");
				const element = () => ({ className: "", set innerHTML(value) {}, firstChild: { textContent: "" }, classList: { toggle() {} } });
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {}, createElement: element }, console, clearTimeout, matchMedia: () => ({ matches: false }), URLSearchParams });
				const { TownWalls, TownScene, TownPlaces, TownRoads, TownVehicles, TownPeople, TownAnimals, TownField, TownDecor, TownTreasuryCurve } = vm.runInContext(source + "\n;({ TownWalls, TownScene, TownPlaces, TownRoads, TownVehicles, TownPeople, TownAnimals, TownField, TownDecor, TownTreasuryCurve })", context);

				// Les points d une boite cuite posée, tous les 25 cm
				const footprint = (box, [x, z, turn], scale) => {
					const [[minX, , minZ], [maxX, , maxZ]] = box;
					const points = [];
					for(let along = minX; along <= maxX + 1e-9; along += Math.min(.25, (maxX - minX) / 2)) {
						for(let across = minZ; across <= maxZ + 1e-9; across += Math.min(.25, (maxZ - minZ) / 2)) {
							points.push([x + (along * Math.cos(turn) + across * Math.sin(turn)) * scale, z + (across * Math.cos(turn) - along * Math.sin(turn)) * scale]);
						}
					}
					return points;
				};
				const bounds = points => [Math.min(...points.map(([x]) => x)), Math.max(...points.map(([x]) => x)), Math.min(...points.map(([, z]) => z)), Math.max(...points.map(([, z]) => z))];

				// L écart d un point à un rectangle [ouest, est, nord, sud] : négatif dedans
				const gap = ([x, z], [west, east, north, south]) => {
					const outX = Math.max(west - x, x - east);
					const outZ = Math.max(north - z, z - south);
					return (outX < 0 && outZ < 0) ? Math.max(outX, outZ) : Math.hypot(Math.max(outX, 0), Math.max(outZ, 0));
				};
				const crosses = ([w1, e1, n1, s1], [w2, e2, n2, s2]) => w1 < e2 && w2 < e1 && n1 < s2 && n2 < s1;

				// Un trait par ses segments, chacun avec la demi-largeur de ce qui le suit. Les écarts sont exacts : un trait pris
				// tous les mètres laissait passer jusqu à 8 cm de recouvrement entre deux points
				const segments = (line, half) => line.slice(1).map((to, index) => [line[index], to, half]);

				// L écart d un point à un segment
				const toSegment = ([x, z], [[x0, z0], [x1, z1]]) => {
					const dx = x1 - x0;
					const dz = z1 - z0;
					const along = Math.max(0, Math.min(1, ((x - x0) * dx + (z - z0) * dz) / Math.max(dx * dx + dz * dz, 1e-12)));
					return Math.hypot(x - x0 - along * dx, z - z0 - along * dz);
				};

				// L écart d un segment à un rectangle [ouest, est, nord, sud], nul quand il le traverse : sinon le plus proche est
				// une de ses extrémités, ou un coin du rectangle
				const segmentGap = ([from, to], rectangle) => {
					const [west, east, north, south] = rectangle;
					const dx = to[0] - from[0];
					const dz = to[1] - from[1];
					let enter = 0;
					let leave = 1;
					const crossed = [[-dx, from[0] - west], [dx, east - from[0]], [-dz, from[1] - north], [dz, south - from[1]]].every(([toward, room]) => {
						if(toward === 0) {
							return room >= 0;
						}
						if(toward < 0) {
							enter = Math.max(enter, room / toward);
						} else {
							leave = Math.min(leave, room / toward);
						}
						return enter <= leave;
					});
					if(crossed) {
						return 0;
					}
					const corners = [[west, north], [east, north], [east, south], [west, south]];
					return Math.min(gap(from, rectangle), gap(to, rectangle), ...corners.map(corner => toSegment(corner, [from, to])));
				};

				const [fieldX0, fieldZ0, fieldX1, fieldZ1] = TownField.getDrawnBox(THREE, sceneBuildModel(THREE, town, TownField.MODEL));
				const field = [fieldX0, fieldX1, fieldZ0, fieldZ1];
				const radius = TownScene.STAFF.radius;

				// Les chaussées du bourg, avec un étalage : la route du champ n en est que si la charge a un plan
				const parts = drawnField => TownRoads.getParts({ hasPiles: () => true }, drawnField === false, drawnField);

				// Ce que ni le champ ni le sol des salaires ne touchent, les salaires au parc ou à l entrée du champ
				const obstacles = drawnField => {

					const rectangles = {};
					const points = {};

					for(const [name, place] of Object.entries(TownScene.getPlaces(drawnField))) {

						const [x, z] = place.at;
						let entry;

						if(name === TownPlaces.STAFF) {
							entry = place.pile;
						} else if(place.model === null) {
							const [width, depth] = TownScene.getBlock(name).map(side => side * place.scale);
							rectangles["lieu " + name] = [x - width / 2, x + width / 2, z - depth / 2, z + depth / 2];
							entry = TownPlaces.getBlockDoor(name, place);
						} else {
							rectangles["lieu " + name] = bounds(footprint(baked[place.model].box, [x, z, place.turn], place.scale));
							const [anchorX, , anchorZ] = baked[place.model].anchors[place.door];
							entry = TownPeople.getPoint(place, [anchorX, anchorZ]);
						}

						for(const { name: piece, points: line, half } of TownPlaces.getEarth(name, entry, slug => baked[slug]?.anchors ?? null, parts(drawnField))) {
							points[(piece === name + ".path") ? "sentier " + name : "terre " + piece] = segments(line, half);
						}

					}

					// La fête des salaires est le décor propre de leur lieu, posée dans sa clairière à l écart de la pile
					// (`Trees::testPicnicStandsOffThePileInItsClearing()`). Tout autre objet se tient hors de ce sol
					const staffDecor = ["table-pique-nique", "barbecue", "bonhomme-neige"];

					for(const [slug, spot] of Object.entries(TownDecor.getSpots(drawnField)).filter(([slug, spot]) => spot.y === 0 && staffDecor.includes(slug) === false)) {
						rectangles["décor " + slug] = bounds(footprint(baked[slug].box, TownDecor.getSpot(spot, drawnField), spot.scale));
					}

					rectangles["décor " + TownDecor.BARROW.model] = bounds(footprint(common.index.models[TownDecor.BARROW.model].box, TownDecor.getSpot(TownDecor.BARROW_SPOT, drawnField), TownDecor.SCALE));

					// Une aire compte par sa boite : la place, une superellipse, déborde ainsi un peu de ce qu elle couvre
					for(const { name, shape, points: line, half } of TownRoads.getEarth(parts(drawnField))) {
						if(shape === "area") {
							rectangles[(name === "plaza") ? "place" : "rue " + name] = bounds(line);
						} else {
							points["rue " + name] = segments(line, half);
						}
					}

					for(const [name, { points: route, width }] of Object.entries(TownVehicles.ROUTES)) {
						points["trajet " + name] = segments(route, width / 2);
					}

					// Sans plan, le tracteur de la ferme fait le tour du champ dessiné, seul, à la demi-largeur de sa terre
					if(drawnField) {
						points["trajet tractor.drawn"] = segments(TownVehicles.ROUTES.tractor.drawn.points, TownRoads.PARTS.farm.half);
					}

					const { model: pond, at: [pondX, pondZ], turn: pondTurn, scale: pondScale } = TownAnimals.POND;
					rectangles.mare = bounds(footprint(common.index.models[pond].box, [pondX, pondZ, pondTurn], pondScale));

					// L enseigne, au plus de sa longueur, ses plaques et leurs piquets tenus dans la moitié d une lettre de part et d autre
					// de sa ligne, et l adresse, du socle de la trésorerie au bord du plateau, quelle que soit la longueur du socle, sur la
					// ligne du ruban d un bourg sans plan
					const { at: [signX, signZ], length: signLength, letters: signLetters } = TownDecor.SIGN;
					const ribbon = TownTreasuryCurve.getLine(null, [0, 0]).line;
					rectangles.enseigne = [signX - signLength / 2, signX + signLength / 2, signZ - signLetters / 2, signZ + signLetters / 2];
					rectangles["lettres de l adresse"] = [TownTreasuryCurve.WEST, TownScene.PLATEAU[1], ribbon - TownDecor.LETTERS, ribbon + TownDecor.LETTERS];

					return { rectangles, points };

				};

				// Ce que la maquette pose ainsi, sans plan : l entrée du champ ouvre sur l ouest de la place du cochon, et le sentier de
				// l État traverse le sol des salaires, qui ne se dessine pas. Le camion s arrête au bord ouest de la place (POS-30),
				// donc sur ce sol et le nez sur le sol clair du champ, au droit de son entrée. Chaque exemption a sa borne, mesurée
				// plus bas
				const lanes = TownRoads.getEarth(["depot"]).filter(({ shape }) => shape === "band").map(({ name }) => "rue " + name);
				const admitted = ["sol des salaires × place", "champ dessiné × place", "sol des salaires × sentier state", ...["trajet truck", ...lanes].map(road => "sol des salaires × " + road)];

				const overlaps = drawnField => {

					const { rectangles, points } = obstacles(drawnField);
					const { at: center } = TownScene.getStaff(drawnField);
					const found = [];

					for(const [name, rectangle] of Object.entries(rectangles)) {
						if(gap(center, rectangle) < radius) {
							found.push("sol des salaires × " + name);
						}
						if(drawnField && crosses(field, rectangle)) {
							found.push("champ dessiné × " + name);
						}
					}

					for(const [name, line] of Object.entries(points)) {
						// Le sentier des salaires part de leur pile, au milieu de leur sol
						if(name !== "sentier " + TownPlaces.STAFF && line.some(([from, to, half]) => toSegment(center, [from, to]) < radius + half)) {
							found.push("sol des salaires × " + name);
						}
						if(drawnField && line.some(([from, to, half]) => segmentGap([from, to], field) < half)) {
							found.push("champ dessiné × " + name);
						}
					}

					return drawnField ? found.filter(overlap => admitted.includes(overlap) === false) : found;

				};

				// Avec un plan, ce qui sépare la terre de la route du champ, à sa demi-largeur réelle, du sol des salaires au parc et du
				// palais de l État
				const fieldGaps = (() => {
					const { rectangles, points } = obstacles(false);
					const lines = Object.entries(points).filter(([name]) => name.startsWith("rue field.")).flatMap(([, line]) => line);
					const { at: center } = TownScene.getStaff(false);
					const [hensX, hensZ] = TownAnimals.getHens(false);
					return {
						count: lines.length,
						staff: Math.min(...lines.map(([from, to, half]) => toSegment(center, [from, to]) - half - radius)),
						state: Math.min(...lines.map(([from, to, half]) => segmentGap([from, to], rectangles["lieu state"]) - half)),
						hens: Math.min(...TownAnimals.HENS.hens.flatMap(([x, z]) => lines.map(([from, to, half]) => toSegment([hensX + x, hensZ + z], [from, to]) - half))),
						scarecrow: Math.min(...lines.map(([from, to, half]) => toSegment(TownAnimals.SCARECROW.at, [from, to]) - half))
					};
				})();

				// Sans plan, le sol des salaires déborde sur l entrée du champ, ce que le clic dans la part commune demande
				const [staffX, staffZ] = TownScene.getStaff(true).at;
				const shared = gap([staffX, staffZ], field) < radius;

				// Les bornes des exemptions : ce dont le champ et le sol des salaires entrent dans la place depuis son bord ouest, ce
				// dont le nez du camion arrêté entre sur le champ, et l écart à la pile des salaires, où arrivent leurs pièces, du bord
				// du sentier de l État et de la chaussée du camion
				const [plazaX, , plazaA] = TownScene.PLAZA;
				const pile = TownScene.getStaff(true).pile;
				const [truckX] = TownVehicles.ROUTES.truck.far;
				// La chaussée du camion, son trajet et toute la terre de son tour, voies et ronds, prise tous les 10 cm
				const truckRoads = Object.keys(obstacles(true).points).filter(road => road === "trajet truck" || road.startsWith("rue depot."));
				const truckRoad = truckRoads.flatMap(road => obstacles(true).points[road].flatMap(([[fromX, fromZ], [toX, toZ], half]) => {
					// Un segment nul, où le trajet se referme sur sa place de repos, compte pour un point
					const steps = Math.max(1, Math.ceil(Math.hypot(toX - fromX, toZ - fromZ) * 10));
					return Array.from({ length: steps + 1 }, (_, step) => [fromX + (toX - fromX) * step / steps, fromZ + (toZ - fromZ) * step / steps, half]);
				}));
				const depth = {
					field: fieldX1 - (plazaX - plazaA),
					truck: fieldX1 - (truckX - common.index.models.camion.box[1][0] * TownVehicles.SCALES.camion),
					staff: staffX + radius - (plazaX - plazaA),
					plaza: 2 * plazaA,
					state: Math.min(...obstacles(true).points["sentier state"].map(([from, to, half]) => toSegment(pile, [from, to]) - half)),
					// L écart du bord de la chaussée du camion au champ dessiné, négatif dedans. L arrêt de la place (POS-30) en fixe la
					// borne : ni la manœuvre qui l en fait repartir ni le rond du virage de son retour ne doivent passer à moins de 2,5 m
					fieldTruck: Math.min(...truckRoad.map(([x, z, half]) => gap([x, z], field) - half)),
					// Le bord de la chaussée du camion à la pile des salaires
					truckPile: Math.min(...truckRoads.flatMap(road => obstacles(true).points[road].map(([from, to, half]) => toSegment(pile, [from, to]) - half)))
				};

				// Un rayon vertical, tiré comme `pick()` le tire, sur les lieux montés comme `draw()` les monte. Le champ dessiné n a pas
				// d abri, donc rien à cliquer : Field le tient
				const shoot = (drawnField, [x, z]) => {

					const materials = new Map();
					const material = color => materials.get(color) ?? materials.set(color, new THREE.MeshBasicMaterial()).get(color);
					const addons = { CSS2DObject: class extends THREE.Object3D { constructor(element) { super(); this.element = element; this.center = new THREE.Vector2(); } } };
					const places = new TownPlaces(THREE, addons, slug => sceneBuildModel(THREE, town, slug), material, { has: () => false }, {}, drawnField, parts(drawnField), new TownWalls(THREE, null));
					places.root.updateMatrixWorld(true);

					const opened = [];
					const group = new THREE.Group();
					const none = { getTargets: () => [] };
					const raycaster = new THREE.Raycaster();
					raycaster.setFromCamera = () => raycaster.set(new THREE.Vector3(x, 50, z), new THREE.Vector3(0, -1, 0));

					const scene = Object.assign(Object.create(TownScene.prototype), {
						renderer: { domElement: { getBoundingClientRect: () => ({ left: 0, top: 0, width: 400, height: 300 }) } },
						picked: new THREE.Vector2(), camera: {}, raycaster,
						pig: { root: group }, places, curve: { targets: group, isHidden: () => false }, quay: { targets: group }, treasuryCurve: { targets: group, isHidden: () => false, getLowestTargets: () => [] },
						coins: none, stall: none, animals: none, season: none, balloon: none, trees: { ...none, getScreens: () => [] }, people: { ...none, getPresident: () => [], getBarrows: () => [] }, vehicles: none, field: none, trailers: [], convoys: { root: group }, stock: null,
						// Un lieu a sa fiche : Sheet tient lesquelles
						sheets: { has: key => places.has(key) },
						decor: { getTargets: () => [], touch() {} }, address: TownScene.getAddress("", 0),
						// Le ruban suivi n\'est pas ce que ce rayon éprouve : Follow le tient
						choose() {},
						showPlace(place) { opened.push(place); }
					});

					scene.pick({ clientX: 0, clientY: 0 });

					places.dispose();

					return opened;

				};

				// Sur le sol clair de la part commune, puis au bout est de la planche la plus proche du sol des salaires
				const ground = [(fieldX1 + staffX - radius) / 2, staffZ];
				const beds = Object.entries(baked[TownField.MODEL].anchors).filter(([name]) => name.startsWith(TownField.BED) && name.endsWith("-est")).map(([, [x, , z]]) => [TownField.PLACE[0] + x - .3, TownField.PLACE[1] + z - .5]);
				const bed = beds.sort((a, b) => Math.hypot(a[0] - staffX, a[1] - staffZ) - Math.hypot(b[0] - staffX, b[1] - staffZ))[0];

				// Le cadre d ouverture tient les lieux et le champ dessiné comme les lieux seuls
				const materials = new Map();
				const placesCorners = new TownPlaces(THREE, { CSS2DObject: class extends THREE.Object3D { constructor() { super(); this.center = new THREE.Vector2(); } } }, slug => sceneBuildModel(THREE, town, slug), () => new THREE.MeshBasicMaterial(), { has: () => false }, {}, true, parts(true), new TownWalls(THREE, null)).getCorners();
				const withField = [...placesCorners, ...TownScene.getBox(fieldX0, fieldX1, fieldZ0, fieldZ1, 0)];
				const frames = [[1854, 900], [1199, 800], [360, 640]].map(([width, height]) => [placesCorners, withField].map(corners => {
					const { target, distance } = TownScene.getFraming(THREE, new THREE.PerspectiveCamera(TownScene.FOV), "start", corners, { width, height }, { top: 118, bottom: 86, left: 18, right: 18 });
					return [...target.toArray(), distance].map(value => Math.round(value * 1000) / 1000);
				}));

				process.stdout.write(JSON.stringify({
					park: overlaps(false),
					drawn: overlaps(true),
					fieldGaps,
					shared,
					depth,
					groundInField: gap(ground, field) < 0,
					groundOnStaff: Math.hypot(ground[0] - staffX, ground[1] - staffZ) < radius,
					clickGround: shoot(true, ground),
					bedOutside: Math.hypot(bed[0] - staffX, bed[1] - staffZ) - radius,
					clickBed: shoot(true, bed),
					clickPark: shoot(false, TownScene.getStaff(false).at),
					// La banque et la malle ne se bâtissent que sur leurs flux, et les cinq autres lieux bâtis toujours
					optional: [() => false, place => ["bank", "other"].includes(place)].map(has => {
						const addons = { CSS2DObject: class extends THREE.Object3D { constructor(element) { super(); this.element = element; this.center = new THREE.Vector2(); } } };
						const places = new TownPlaces(THREE, addons, slug => sceneBuildModel(THREE, town, slug), () => new THREE.MeshBasicMaterial(), { has, isQuiet: () => false }, {}, false, parts(false), new TownWalls(THREE, null));
						const shown = Object.keys(places.places).sort();
						places.dispose();
						return shown;
					}),
					frames,
					entrance: baked[TownField.MODEL].anchors.entree,
					constant: TownField.ENTRANCE
				}));

			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		');

		$this->assertEquals([], $clear['park'] ?? ['?'], 'avec un plan, le sol des salaires au parc ne touche rien');
		$this->assertEquals([], $clear['drawn'] ?? ['?'], 'sans plan, ni le champ dessiné ni le sol des salaires à son entrée ne touchent rien');
		$this->assertTrue(($clear['fieldGaps']['count'] ?? 0) > 0, 'avec un plan, la route du champ est dans les chaussées');
		$this->assertTrue(($clear['fieldGaps']['staff'] ?? 0) >= 2, 'sa terre passe à plus de 2 m du sol des salaires ('.round($clear['fieldGaps']['staff'] ?? 0, 2).' m)');
		$this->assertTrue(($clear['fieldGaps']['state'] ?? 0) >= 2, 'et du palais de l\'État ('.round($clear['fieldGaps']['state'] ?? 0, 2).' m)');
		$this->assertTrue(min($clear['fieldGaps']['hens'] ?? 0, $clear['fieldGaps']['scarecrow'] ?? 0) >= 2, 'les poules et l\'épouvantail restent à l\'écart de la route ('.round($clear['fieldGaps']['hens'] ?? 0, 2).' et '.round($clear['fieldGaps']['scarecrow'] ?? 0, 2).' m)');
		$this->assertTrue($clear['shared'] ?? FALSE, 'sans plan, le sol des salaires déborde sur l\'entrée du champ');
		$this->assertEquals(['associates', 'customers', 'investments', 'staff', 'state', 'suppliers'], $clear['optional'][0] ?? NULL, 'sans leurs flux, ni banque ni malle');
		$this->assertEquals(['associates', 'bank', 'customers', 'investments', 'other', 'staff', 'state', 'suppliers'], $clear['optional'][1] ?? NULL, 'avec leurs flux, la banque et la malle se bâtissent');

		$depth = $clear['depth'] ?? [];
		$this->assertTrue(($depth['field'] ?? INF) <= 3.5, 'sans plan, le sol clair du champ entre d\'au plus 3,5 m dans la place du cochon, il y entre de '.round($depth['field'] ?? INF, 2).' m');
		$this->assertTrue(($depth['truck'] ?? INF) <= 1, 'sans plan, le nez du camion arrêté sur la place entre d\'au plus 1 m sur le sol clair du champ, il y entre de '.round($depth['truck'] ?? INF, 2).' m');
		$this->assertTrue(($depth['staff'] ?? INF) <= ($depth['plaza'] ?? 0) / 3, 'sans plan, le sol des salaires reste dans le tiers ouest de la place, il y entre de '.round($depth['staff'] ?? INF, 2).' m');
		// La marge de 2,5 m est celle de l'arrêt de POS-30, à 2,60 m du champ : sa manœuvre ne doit pas la réduire
		$this->assertTrue(($depth['fieldTruck'] ?? 0) >= 2.5, 'sans plan, la chaussée du camion n\'entre pas dans le champ dessiné et en reste à 2,5 m au moins, elle en passe à '.round($depth['fieldTruck'] ?? 0, 2).' m');
		$this->assertTrue(($depth['truckPile'] ?? 0) >= 1, 'sans plan, le bord de la chaussée du camion passe à 1 m au moins de la pile des salaires, il en passe à '.round($depth['truckPile'] ?? 0, 2).' m');
		$this->assertTrue(($depth['state'] ?? 0) >= 1, 'sans plan, le bord du sentier de l\'État passe à 1 m au moins de la pile des salaires, il en passe à '.round($depth['state'] ?? 0, 2).' m');
		$this->assertTrue(($clear['groundInField'] ?? FALSE) and ($clear['groundOnStaff'] ?? FALSE), 'le point visé est sur le sol clair du champ et sous le sol des salaires');
		$this->assertEquals(['staff'], $clear['clickGround'] ?? NULL, 'un clic sur le sol clair de la part commune ouvre les salaires');
		$this->assertTrue(($clear['bedOutside'] ?? 0) < 0, 'le bout de la planche la plus proche est sous le sol des salaires, il en reste à '.round($clear['bedOutside'] ?? 0, 2).' m');
		$this->assertEquals(['staff'], $clear['clickBed'] ?? NULL, 'un clic sur le bout d\'une planche de la part commune ouvre les salaires : le champ dessiné ne se clique pas, le rayon le traverse');
		$this->assertEquals(['staff'], $clear['clickPark'] ?? NULL, 'avec un plan, un clic au milieu du parc ouvre les salaires');

		foreach($clear['frames'] ?? [] as [$alone, $both]) {
			$this->assertEquals($alone, $both, 'le champ dessiné entre dans le cadre d\'ouverture sans le changer');
		}

		$this->assertEquals([$clear['entrance'][0] ?? NULL, $clear['entrance'][2] ?? NULL], $clear['constant'] ?? [], 'TownField.ENTRANCE est l\'ancre entree du modèle cuit');

	}

	/**
	 * La prairie perd toujours à égalité contre ce qui affleure à deux centimètres au-dessus d'elle, le dessus du socle du résultat :
	 * sous la vue d'ensemble, le tampon de profondeur ne sépare pas cet écart, et le socle apparaissait puis disparaissait
	 * d'une image à l'autre. Elle porte pour cela un décalage de profondeur, sur une matière à elle, dont la couleur reste celle
	 * que `TownSeason` teinte.
	 */
	public function testMeadowLosesDepthTiesOnItsOwnMaterial(): void {

		$meadow = $this->node('
			const directory = '.json_encode(LIME_DIRECTORY).';

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {

				const { readFileSync } = await import("node:fs");
				const vm = await import("node:vm");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");

				const files = ["production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townSeason.js"];
				const source = files.map(file => readFileSync(directory + "/" + file, "utf8")).join("\n");
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {} }, console, matchMedia: () => ({ matches: false }), URLSearchParams });
				const { TownScene } = vm.runInContext(source + "\n;({ TownScene })", context);

				// La matière d une couleur, partagée comme celle de draw()
				const shared = new Map();
				const material = color => {
					if(shared.has(color) === false) {
						shared.set(color, new THREE.MeshToonMaterial({ color: new THREE.Color(color) }));
					}
					return shared.get(color);
				};

				const scene = Object.assign(Object.create(TownScene.prototype), { scene: new THREE.Scene(), disposables: [] });
				scene.drawPlateau(THREE, material);

				const grass = material(TownScene.GRASS);
				const own = scene.grass.material;

				// La teinte que TownSeason pose sur la matière commune, celle que draw() lui passe
				grass.color.setRGB(.2, .3, .4);

				process.stdout.write(JSON.stringify({
					own: (own !== grass),
					offset: [own.polygonOffset, own.polygonOffsetFactor, own.polygonOffsetUnits],
					shared: [grass.polygonOffset, grass.polygonOffsetFactor],
					tinted: own.color.getHex() === grass.color.getHex(),
					freed: scene.disposables.includes(own),
					spotted: [own.customProgramCacheKey(), grass.customProgramCacheKey()]
				}));

			})();
		');

		$this->assertTrue($meadow['own'], 'la prairie a sa matière, pas celle que material() partage entre tout ce qui a sa couleur');
		$this->assertTrue($meadow['offset'][0] === TRUE and $meadow['offset'][1] >= 1 and $meadow['offset'][2] >= 1, 'la prairie est décalée en profondeur d\'au moins une pente et un pas ('.json_encode($meadow['offset']).')');
		$this->assertEquals([FALSE, 0], $meadow['shared'], 'le décalage ne touche pas la matière partagée');
		$this->assertTrue($meadow['tinted'], 'la teinte que TownSeason pose sur la matière commune de l\'herbe (SeasonContractSentinel) atteint la prairie');
		$this->assertTrue($meadow['freed'], 'la matière de la prairie est rendue à la fermeture de la scène');
		$this->assertEquals('map-scene-grass', $meadow['spotted'][0], 'la prairie garde l\'herbe tachetée du plan (MapScene.grassTexture())');
		$this->assertTrue($meadow['spotted'][1] !== 'map-scene-grass', 'la matière commune ne porte pas les taches, posées sur la prairie seule');

	}

	/**
	 * La pièce mobile de deux lieux, comme au POC (DET-21) : le rideau du dépôt pend à son pivot cuit et s'enroule vers le
	 * haut, levé tant que le camion est chez lui, baissé pendant sa sortie et relevé à son retour ; la porte des associés
	 * pend au sien et tourne en cloche au mois d'un apport, à fond à son instant. Les autres lieux n'ont rien qui bouge.
	 */
	public function testDepotShutterAndAssociatesDoorMove(): void {

		$doors = $this->node('
			const directory = '.json_encode(LIME_DIRECTORY).';

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {

				const { readFileSync } = await import("node:fs");
				const vm = await import("node:vm");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");
				const { sceneBuildModel } = await import("file://" + directory + "/base/scene/static/js/model.js");

				const load = file => readFileSync(directory + "/" + file);
				const bin = load("accounting/town/static/model/models.bin");
				const town = { index: JSON.parse(load("accounting/town/static/model/models.json").toString("utf8")), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };

				const files = ["production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townPeople.js"];
				const source = files.map(file => load(file).toString("utf8")).join("\n");
				const element = () => ({ className: "", set innerHTML(value) {}, firstChild: { textContent: "" }, lastChild: { textContent: "" }, classList: { toggle() {} }, append() {} });
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {}, createElement: element }, console, clearTimeout, matchMedia: () => ({ matches: false }) });
				const { TownWalls, TownScene, TownPlaces, TownRoads, TownVehicles, TownPurchases, TownSales, TownHarvest } = vm.runInContext(source + "\n;({ TownWalls, TownScene, TownPlaces, TownRoads, TownVehicles, TownPurchases, TownSales, TownHarvest })", context);

				const addons = { CSS2DObject: class extends THREE.Object3D { constructor(element) { super(); this.element = element; this.center = new THREE.Vector2(); } } };
				const places = new TownPlaces(THREE, addons, slug => sceneBuildModel(THREE, town, slug), () => new THREE.MeshBasicMaterial(), { has: () => false, isQuiet: () => false }, {}, false, TownRoads.getParts({ hasPiles: () => true }, true, false), new TownWalls(THREE, null));
				const pivots = Object.fromEntries(Object.entries(places.places).filter(([, { pivot }]) => pivot !== null).map(([place, { pivot }]) => [place, { at: pivot.position.toArray(), children: pivot.children.length }]));

				// Le camion sur quatre mois d achats, et la pose de chaque pièce à une ouverture donnée
				const months = 4;
				const treasury = { monthLength: TownScene.MONTH, months, coin: 100 };
				const none = Array(months).fill(0);
				const selling = new TownSales({ plants: { total: none, top: [], others: { count: 0, months: none }, none }, products: { total: none, top: [], others: { count: 0, months: none }, none } }, treasury);
				const bought = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: none, out: Array(months).fill(500) }], treasury);
				const truck = TownVehicles.plan(bought, selling, months, TownScene.MONTH, true, [], false, new TownHarvest([], selling, TownScene.MONTH), false)[TownVehicles.UNLOAD];
				const departure = truck.trips.find(trip => TownVehicles.isDeparture(trip));
				const back = truck.trips.find(trip => trip.to === truck.path.length);
				const shutter = time => Math.round(TownVehicles.getShutter(truck, TownScene.MONTH, time) * 1000) / 1000;

				const pose = share => {
					places.update(() => ["", 0, null, null, true, false], { [TownPurchases.PLACE]: share, [TownPlaces.ASSOCIATES]: share });
					return [places.places[TownPurchases.PLACE].pivot.scale.y, places.places[TownPlaces.ASSOCIATES].pivot.rotation.y].map(value => Math.round(value * 1000) / 1000);
				};

				// Un apport au mois 1 et un remboursement au mois 2, en pièces
				const flows = { coins: () => [[0, 3, 0, 0], [0, 0, 2, 0]] };
				const gates = TownPlaces.getGates(flows, TownScene.MONTH);
				const gate = time => Math.round(TownPlaces.getGate(gates, TownScene.MONTH, time) * 1000) / 1000;

				process.stdout.write(JSON.stringify({
					pivots,
					cooked: [town.index.models.depot.pivots.rideau, town.index.models.associes.pivots.porte],
					shutter: {
						home: shutter(departure.start - 1),
						leaving: shutter(departure.start),
						away: shutter((departure.start + back.start + back.duration) / 2),
						back: shutter(back.start + back.duration),
						still: Math.round(TownVehicles.getShutter({ ...truck, trips: [] }, TownScene.MONTH, departure.start + 5) * 1000) / 1000
					},
					shut: pose(0),
					open: pose(1),
					gates: gates.map(time => Math.round(time / TownScene.MONTH * 1000) / 1000),
					gate: [gate(gates[0]), gate(gates[1]), gate(gates[0] + TownScene.MONTH * .4), gate(.5 * TownScene.MONTH)]
				}));

			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		');

		[$depot, $associates] = $doors['cooked'] ?? [[], []];

		$this->assertEquals(['suppliers' => ['at' => array_map(fn($value) => round($value, 4), $depot), 'children' => 3], 'associates' => ['at' => $associates, 'children' => 1]], array_map(fn(array $pivot) => ['at' => array_map(fn($value) => round($value, 4), $pivot['at']), 'children' => $pivot['children']], $doors['pivots'] ?? []), 'le rideau du dépôt et la porte des associés pendent à leur pivot cuit, chacun avec ses pièces, et les autres lieux n\'ont rien qui bouge');
		$this->assertEquals(['home' => 1, 'leaving' => 1, 'away' => 0, 'back' => 1, 'still' => 1], $doors['shutter'] ?? [], 'le rideau est levé au dépôt et au départ, baissé pendant la sortie, relevé au retour, et reste levé sans sortie');
		$this->assertEquals([1, 0], $doors['shut'] ?? [], 'fermés, le rideau tombe de toute sa hauteur et la porte est dans son cadre');
		$this->assertEquals([.14, -1.3], $doors['open'] ?? [], 'ouverts, le rideau s\'enroule au septième de sa hauteur et la porte tourne de 1,3 rad');
		$this->assertEquals([1.12, 2.62], $doors['gates'] ?? [], 'la porte des associés s\'ouvre au mois de l\'apport à 0,12 du mois, à celui du remboursement à 0,62');
		$this->assertEquals([1, 1, 0, 0], $doors['gate'] ?? [], 'à fond à ces instants, refermée loin d\'eux');

	}

	/**
	 * Deux étiquettes sur le même point : la plus lointaine s'écarte, sa place ne dépend que de la vue, pas du chemin qui
	 * y a mené, et elle revient sur son lieu en glissant dès que l'autre s'en va.
	 */
	public function testLabelGlidesBackHomeOnceItsPlaceIsFree(): void {

		$labels = $this->spreadScript('
			const near = tag(0, .1);
			const far = tag(0, .5);
			const both = scene([near, far]);
			const shown = () => Math.hypot(far.shownX, far.shownY);

			both.spread(0);
			const apart = shown();

			// La voisine se décale sans libérer la place du lieu
			near.point.x = .45;

			for(let frame = 0; frame < 120; frame++) {
				both.spread(1 / 60);
			}

			const moved = [far.shownX, far.shownY];

			// La même vue, atteinte sans passer par la première : une scène neuve, la voisine déjà décalée
			const nearFresh = tag(.45, .1);
			const farFresh = tag(0, .5);
			const fresh = scene([nearFresh, farFresh]);

			for(let frame = 0; frame < 120; frame++) {
				fresh.spread(1 / 60);
			}

			const direct = [farFresh.shownX, farFresh.shownY];

			// La voisine s éloigne, comme quand la caméra tourne, d abord sans libérer la place du lieu, puis en la libérant de
			// quelques pixels : la plus lointaine la reprend sans passer sur ce que l image d avant montrait
			near.point.x = .52;
			both.spread(1 / 60);
			near.point.x = .55;
			both.spread(1 / 60);
			const leaving = shown();

			near.point.x = .8;

			for(let frame = 0; frame < 120; frame++) {
				both.spread(1 / 60);
			}

			process.stdout.write(JSON.stringify({ apart, moved, direct, before: Math.hypot(...moved), leaving, home: shown(), nearStays: Math.hypot(near.shownX, near.shownY) }));
		');

		$this->assertTrue($labels['apart'] >= 40, 'la plus lointaine part à une hauteur de carte au moins, soit '.$labels['apart']);
		$this->assertTrue($labels['before'] > 1, 'sa place encore prise, elle reste écartée, de '.$labels['before']);
		$this->assertEquals(array_map(fn($value) => round($value, 2), $labels['direct']), array_map(fn($value) => round($value, 2), $labels['moved']), 'une même vue rend la même place, par où que la caméra y soit venue');
		$this->assertTrue($labels['leaving'] < $labels['before'] and $labels['leaving'] > $labels['before'] / 2, 'la place libérée, elle revient en glissant, sans saut, encore à '.$labels['leaving']);
		$this->assertTrue($labels['home'] < .5, 'et finit sur son lieu, à '.$labels['home']);
		$this->assertEquals(0.0, round($labels['nearStays'], 3), 'la plus proche de la caméra est restée sur le sien');

	}

	/**
	 * Deux étiquettes montrées ne se coupent jamais : leurs places d'arrivée se tiennent à LABEL_GAP, celle qui n'a plus de
	 * place libre se retire et revient posée, et celle dont le glissé couperait une voisine se pose d'un coup à sa place.
	 */
	public function testLabelNeverCoversAnother(): void {

		$labels = $this->spreadScript('
			// Un canevas qui n a de place que pour une : la plus lointaine se retire, puis revient quand le canevas s agrandit
			const near = tag(0, .1);
			const far = tag(0, .5);
			const small = scene([near, far], 110, 50);

			small.spread(0);

			const crowded = { near: near.label.visible, far: far.label.visible, farPlaced: far.placed };

			const large = { ...small, labels: { getSize: () => ({ width: 400, height: 300 }) } };

			large.spread(1 / 60);

			const back = { shown: far.label.visible, posed: [far.shownX, far.shownY].map(value => Math.round(value * 100) / 100), offset: [far.offsetX, far.offsetY].map(value => Math.round(value * 100) / 100) };

			// Une étiquette posée loin, dont le lieu vient sur celui d une voisine : son glissé part de dessus la voisine
			const still = tag(0, .1);
			const coming = tag(.6, .5);
			const moving = scene([still, coming], 400, 300);

			// Le bord à bord des deux places montrées, négatif quand elles se coupent
			const shownApart = (one, other) => Math.max(Math.abs(one.x - one.offsetX + one.shownX - other.x + other.offsetX - other.shownX) - 100, Math.abs(one.y - one.offsetY + one.shownY - other.y + other.offsetY - other.shownY) - 40);

			moving.spread(0);
			coming.point.x = 0;

			// Un fondu de 1 par image, celui que frame() passe sous prefers-reduced-motion
			moving.spread(1 / 60, 1);

			const passing = { shown: coming.label.visible, posed: [coming.shownX, coming.shownY].map(value => Math.round(value * 100) / 100), offset: [coming.offsetX, coming.offsetY].map(value => Math.round(value * 100) / 100) };

			let closest = shownApart(coming, still);

			for(let frame = 0; frame < 120; frame++) {
				moving.spread(1 / 60);
				closest = Math.min(closest, shownApart(coming, still));
			}

			const apart = Math.max(Math.abs(coming.x - still.x) - 100, Math.abs(coming.y - still.y) - 40);

			// La plus proche glisse encore vers son lieu, 120 pixels à droite, sur la place d arrivée d une plus lointaine
			const ahead = tag(0, .1);
			const behind = tag(.6, .5);
			const crossing = scene([ahead, behind], 400, 300);

			crossing.spread(0);
			ahead.shownX = 120;
			crossing.spread(1 / 60);

			// Une étiquette encore au-dessus de sa voisine, sa place passée dessous : sous un fondu de neuf images, elle s efface
			// au-dessus et revient dessous, sans glisser sur la voisine
			const fadeScene = () => {

				const middle = tag(0, .1);
				const across = tag(0, .5);
				const fading = scene([middle, across], 400, 300);

				across.point.y = -.6;
				fading.spread(0);
				across.shownY = -150;

				return { middle, across, fading };

			};

			const { middle, across, fading } = fadeScene();
			const fade = { closest: Infinity, places: [], partial: false };

			for(let frame = 0; frame < 60; frame++) {
				fading.spread(1 / 60, 1 / 9);
				if(across.label.visible) {
					fade.closest = Math.min(fade.closest, shownApart(across, middle));
					fade.places.push(Math.round(across.y - across.offsetY + across.shownY));
					fade.partial ||= (across.fade > 0 && across.fade < 1);
				}
			}

			fade.places = [...new Set(fade.places)];
			fade.end = [across.fade, across.shownY === across.offsetY];

			// Un obstacle vient sur la place qu elle tient en s effaçant : elle disparait d un coup
			const parkedOn = fadeScene();

			parkedOn.fading.spread(1 / 60, 1 / 9);
			parkedOn.fading.spread(1 / 60, 1 / 9);

			const halfway = parkedOn.across.fade;
			const vehicle = { x: 200, y: 90, width: 100, height: 40, offsetX: 0, offsetY: 0, shownX: 0, shownY: 0 };

			parkedOn.fading.obstacleSources.push(() => [vehicle]);
			let underVehicle = Infinity;

			for(let frame = 0; frame < 60; frame++) {
				parkedOn.fading.spread(1 / 60, 1 / 9);
				if(parkedOn.across.label.visible) {
					underVehicle = Math.min(underVehicle, shownApart(parkedOn.across, vehicle));
				}
			}

			process.stdout.write(JSON.stringify({ crowded, back, passing, closest, fade, halfway, underVehicle, returned: parkedOn.across.label.visible, crossed: shownApart(ahead, behind), shownBoth: still.label.visible && coming.label.visible && ahead.label.visible && behind.label.visible, apart, gap: TownScene.LABEL_GAP }));
		');

		$this->assertEquals(['near' => TRUE, 'far' => FALSE, 'farPlaced' => FALSE], $labels['crowded'],'sans place libre, la plus lointaine se retire et la plus proche reste');
		$this->assertTrue($labels['back']['shown'], 'la place revenue, elle se montre de nouveau');
		$this->assertEquals($labels['back']['offset'], $labels['back']['posed'], 'et s\'y pose d\'emblée, sans glisser depuis une place oubliée');
		$this->assertTrue($labels['passing']['shown'], 'celle dont le glissé couperait une voisine reste montrée');
		$this->assertEquals($labels['passing']['offset'], $labels['passing']['posed'], 'et sous prefers-reduced-motion se pose d\'un coup à sa place d\'arrivée');
		$this->assertTrue($labels['fade']['partial'], 'sinon elle passe par un fondu');
		$this->assertTrue(is_numeric($labels['fade']['closest']) and $labels['fade']['closest'] >= 0, 'sans couper sa voisine, même à demi effacée, au plus près à '.$labels['fade']['closest']);
		$this->assertEquals([90, 240], $labels['fade']['places'], 'montrée à sa place d\'avant puis à la nouvelle, jamais entre les deux');
		$this->assertEquals([1, TRUE], $labels['fade']['end'], 'et finit montrée à sa place');
		$this->assertTrue($labels['halfway'] > 0 and $labels['halfway'] < 1, 'à demi effacée quand l\'obstacle arrive, à '.$labels['halfway']);
		$this->assertTrue($labels['returned'], 'elle revient ensuite');
		$this->assertTrue(is_numeric($labels['underVehicle']) and $labels['underVehicle'] >= 0, 'sans jamais couper l\'obstacle venu sur sa place, au plus près à '.$labels['underVehicle']);
		$this->assertTrue($labels['shownBoth'], 'toutes restent montrées');
		$this->assertTrue($labels['closest'] >= 0, 'sans jamais se couper, au plus près à '.$labels['closest']);
		$this->assertTrue($labels['crossed'] >= 0, 'pas plus que la plus proche, dont le glissé passe sur la place d\'une plus lointaine, à '.$labels['crossed']);
		$this->assertTrue($labels['apart'] >= $labels['gap'] - .5, 'à au moins LABEL_GAP de sa voisine, soit '.$labels['apart']);

	}

	/**
	 * Une étiquette dont la place est prise prend le premier cran libre de `NOTCHES`, d'une taille d'étiquette plus
	 * `LABEL_GAP` à chaque pas, et jamais une place libre entre deux crans. Sans cran libre, elle se retire plutôt que de
	 * s'éloigner de son lieu.
	 */
	public function testLabelStepsByNotches(): void {

		$labels = $this->spreadScript('
			// Une voisine plus proche, sur le même point, de `width` × `height` pixels, devant une étiquette de `farWidth` × 40,
			// sur un canevas de 1000 × 1000
			const covered = (width, height, farWidth = 100) => {

				const far = tag(0, .5, farWidth);

				scene([tag(0, .1, width, height), far], 1000, 1000).spread(0);

				return { placed: far.placed, shown: far.label.visible, offset: [far.offsetX, far.offsetY].map(value => Math.round(value * 10) / 10) };

			};

			process.stdout.write(JSON.stringify({
				above: covered(100, 40),
				aside: covered(60, 400, 40),
				blocked: covered(600, 600),
				gap: TownScene.LABEL_GAP
			}));
		');

		$this->assertEquals(['placed' => TRUE, 'shown' => TRUE, 'offset' => [0, -(40 + $labels['gap'])]], $labels['above'], 'le premier cran est au-dessus, à une hauteur d\'étiquette plus LABEL_GAP, au ras de la voisine sans la toucher');
		$this->assertEquals(['placed' => TRUE, 'shown' => TRUE, 'offset' => [round(1.6 * (40 + $labels['gap']), 1), 0]], $labels['aside'], 'au-dessus, au-dessous et à 1,05 largeur, la voisine haute touche encore : elle prend le cran de côté à 1,6 largeur, et non la place libre la plus proche');
		$this->assertEquals(['placed' => FALSE, 'shown' => FALSE, 'offset' => [0, 0]], $labels['blocked'], 'aucun cran libre, elle se retire');

	}

	/**
	 * Une étiquette ne prend un cran que dans sa portée, `LABEL_REACH` crans verticaux de sa place, chacun de sa hauteur
	 * plus `LABEL_GAP` : plus loin, elle se lirait comme la légende d'un voisin. Sans cran libre dans sa portée, elle se
	 * retire, même quand un cran plus lointain est libre.
	 */
	public function testLabelTakesANotchOnlyWithinItsReach(): void {

		$labels = $this->spreadScript('
			// Une voisine plus proche de `width` × `height` pixels, sur le même point, sur un canevas de 1000 × 1000
			const covered = (width, height, farHeight) => {

				const far = tag(0, .5, 100, farHeight);

				scene([tag(0, .1, width, height), far], 1000, 1000).spread(0);

				return { placed: far.placed, shown: far.label.visible, offset: [far.offsetX, far.offsetY].map(value => Math.round(value * 10) / 10) };

			};

			process.stdout.write(JSON.stringify({
				within: covered(100, 400, 60),
				beyond: covered(100, 400, 40),
				twoAbove: covered(300, 100, 40),
				reach: TownScene.LABEL_REACH,
				gap: TownScene.LABEL_GAP
			}));
		');

		$this->assertEquals(2, $labels['reach']);
		$this->assertEquals(['placed' => TRUE, 'shown' => TRUE, 'offset' => [round(1.05 * (100 + $labels['gap']), 1), 0]], $labels['within'], 'haute de 60 pixels, sa portée est de 136 : le cran de côté, à 113,4, y est, elle le prend');
		$this->assertEquals(['placed' => FALSE, 'shown' => FALSE, 'offset' => [0, 0]], $labels['beyond'], 'haute de 40 pixels, sa portée est de 96 : le même cran, libre, est au-delà, elle se retire');
		$this->assertEquals(['placed' => TRUE, 'shown' => TRUE, 'offset' => [0, -2 * (40 + $labels['gap'])]], $labels['twoAbove'], 'sous une voisine large et haute de 100 pixels, le cran deux au-dessus, à 96, est au bord de sa portée de deux crans verticaux : elle le prend');

	}

	/**
	 * Le cran deux au-dessus tombe pile sur la portée, et sa distance se calcule depuis une place fractionnaire, que la caméra
	 * change à chaque image d'une vue qui tourne. Seul cran libre, il se prend à chaque image : l'arrondi ne le refuse pas une
	 * image sur deux, ce qui faisait sortir et rentrer l'étiquette en fondu.
	 */
	public function testNotchOnTheReachHoldsAtEveryFractionalPlace(): void {

		$labels = $this->spreadScript('
			// Sous une voisine large et haute de 100 pixels, sur le même point, à cent hauteurs de l\'image qui ne tombent pas
			// sur un pixel entier, sur un canevas de 1000 × 1000. Sa hauteur n\'est pas un nombre entier de pixels, comme celle
			// qu\'une échelle commune divise (`measureTags()`) : la somme de sa place et de deux pas de cran s\'arrondit
			const height = 40.0157;
			const step = Math.round(-2 * (height + TownScene.LABEL_GAP) * 10) / 10;

			const placed = Array.from({ length: 100 }, (_, index) => {

				const y = .3 - index * .006037;
				const far = tag(0, .5, 100, height, y);

				scene([tag(0, .1, 300, 100, y), far], 1000, 1000).spread(0);

				return far.placed && Math.round(far.offsetY * 10) / 10 === step;

			});

			process.stdout.write(JSON.stringify({ placed: placed.filter(Boolean).length }));
		');

		$this->assertEquals(100, $labels['placed'] ?? 0, 'aux cent places, elle prend le cran deux au-dessus, au bord de sa portée');

	}

	/**
	 * Sur un téléphone, la barre sous le canevas, la portée du nom d'un lieu ne dépasse pas `LABEL_REACH_SHARE` de la hauteur
	 * du canevas (`getReach()`) : un cran que ses deux pas de cran atteignent, plus loin, ne se prend pas. Au bureau, comme pour
	 * une étiquette qui ne nomme pas un lieu, la portée reste en pas de cran, et la borne ne l'allonge jamais.
	 */
	public function testPlaceReachIsBoundedOnAPhone(): void {

		$labels = $this->spreadScript('
			// Sous une voisine haute de 400 pixels, son cran de côté est à 113,4 pixels : dans ses deux pas de cran quand elle est
			// haute de 60, au-delà quand elle est haute de 40
			const covered = (phone, place, height, farHeight = 60) => {

				const far = tag(0, .5, 100, farHeight);
				far.place = place;

				const town = scene([tag(0, .1, 100, 400), far], 1000, height);
				town.phone = phone;
				town.spread(0);

				return far.placed;

			};

			process.stdout.write(JSON.stringify({
				phone: covered(true, true, 500),
				desktop: covered(false, true, 500),
				other: covered(true, false, 500),
				tall: covered(true, true, 1000, 40),
				share: TownScene.LABEL_REACH_SHARE
			}));
		');

		$this->assertEquals(.2, $labels['share']);
		$this->assertFalse($labels['phone'] ?? TRUE, 'sur un téléphone haut de 500 pixels, la portée d\'un lieu est de 100 : le cran à 113,4 est au-delà, il se retire');
		$this->assertTrue($labels['desktop'] ?? FALSE, 'au bureau, sur le même canevas, sa portée reste de 136 : il prend le cran');
		$this->assertTrue($labels['other'] ?? FALSE, 'sur le téléphone, une étiquette qui ne nomme pas un lieu garde ses deux pas de cran');
		$this->assertFalse($labels['tall'] ?? TRUE, 'haut de 40 pixels sur un téléphone haut de 1000, la borne de 200 n\'allonge pas sa portée de 96 : il se retire');

	}

	/**
	 * Une étiquette se tient à `LABEL_EDGE` pixels de chaque bord du canevas, quand son lieu est au ras d'un coin.
	 */
	public function testLabelKeepsSixPixelsFromTheEdges(): void {

		$labels = $this->spreadScript('
			const corner = (x, y) => {
				const alone = tag(x, .1, 100, 40, y);
				scene([alone]).spread(0);
				return [alone.x, alone.y];
			};

			process.stdout.write(JSON.stringify({ topLeft: corner(-1, 1), bottomRight: corner(1, -1), edge: TownScene.LABEL_EDGE }));
		');

		$this->assertEquals(6, $labels['edge']);
		$this->assertEquals([50 + 6, 20 + 6], $labels['topLeft'], 'au coin haut gauche, son bord est à six pixels de chaque bord');
		$this->assertEquals([400 - 50 - 6, 300 - 20 - 6], $labels['bottomRight'], 'de même au coin bas droit');

	}

	/**
	 * Le bâtiment d'un lieu, et le cochon, prennent leur place à l'écran : toute étiquette s'en écarte, celle qui le nomme
	 * comme celle d'un autre lieu. Un bâtiment dont un coin passe derrière la caméra ne compte plus.
	 */
	public function testLabelAvoidsEveryBuilding(): void {

		$labels = $this->spreadScript('
			// Les coins d un bâtiment, donnés en pixels du canevas, que `tagPoint` projette, `z` étant la profondeur
			const tagPoint = { set: (x, y, z) => ({ project: () => ({ x: -1 + x / 200, y: 1 - y / 150, z }) }) };
			const corners = (z = .2) => [[170, 135, z], [230, 135, z], [170, 165, z], [230, 165, z]];

			const spread = building => {

				const place = tag(0, .5);
				const town = { ...scene([place]), tagPoint, getBuildingBoxes: TownScene.prototype.getBuildingBoxes, pig: { getBuilding: () => building(place) }, places: { getBuildings: () => [] } };

				town.addObstacles((width, height) => town.getBuildingBoxes(width, height));
				town.spread(0);

				return [place.offsetX, place.offsetY];

			};

			process.stdout.write(JSON.stringify({
				own: spread(place => ({ label: place.label, corners: corners() })),
				other: spread(() => ({ label: {}, corners: corners() })),
				behind: spread(() => ({ label: {}, corners: [...corners().slice(1), [170, 165, 1.2]] }))
			}));
		');

		$this->assertEquals([0, -(40 + 8)], $labels['own'], 'l\'étiquette d\'un lieu s\'écarte de son propre bâtiment, qu\'elle nomme sans le cacher (mutant : le bâtiment porte l\'étiquette que fits() exempte)');
		$this->assertEquals([0, -(40 + 8)], $labels['other'], 'elle s\'écarte de celui d\'un autre lieu, haut de 30 pixels, d\'un cran au-dessus');
		$this->assertEquals([0, 0], $labels['behind'], 'un bâtiment à demi derrière la caméra ne la déplace pas');

	}

	/**
	 * Les étiquettes se posent par rang avant la profondeur : celle d'un lieu, même lointaine, garde sa place devant celle
	 * du résultat, plus proche, comme au POC où les lieux se posent avant les chiffres.
	 */
	public function testLabelsArePlacedByKindThenDepth(): void {

		$labels = $this->spreadScript('
			const place = tag(0, .5);
			const result = { ...tag(0, .1), rank: 1, order: 1 };

			scene([result, place]).spread(0);

			process.stdout.write(JSON.stringify({ place: [place.offsetX, place.offsetY], result: [result.offsetX, result.offsetY] }));
		');

		$this->assertEquals([0, 0], $labels['place'], 'le lieu, plus lointain, garde sa place');
		$this->assertEquals([0, -48], $labels['result'], 'le résultat, plus proche, prend le premier cran');

	}

	/**
	 * Un lieu à 0 € cède sa place à une étiquette qui porte un montant, même d'un rang après lui et plus lointaine.
	 */
	public function testEmptyPlaceYieldsToALabelWithAnAmount(): void {

		$labels = $this->spreadScript('
			const empty = { ...tag(0, .1), empty: true };
			const result = { ...tag(0, .5), rank: 2, order: 1 };

			scene([empty, result]).spread(0);

			process.stdout.write(JSON.stringify({ empty: [empty.offsetX, empty.offsetY], result: [result.offsetX, result.offsetY] }));
		');

		$this->assertEquals([0, 0], $labels['result'], 'l\'étiquette qui porte un montant garde sa place (mutant : rang avant le montant nul)');
		$this->assertEquals([0, -48], $labels['empty'], 'le lieu à 0 €, plus proche et d\'un rang avant, prend le premier cran');

	}

	/**
	 * Une étiquette qui passe sur un bâtiment (`kept`) évite encore celles déjà posées. La carte du dernier jour (`holds`)
	 * passe seule sur le nom d'un lieu que la clôture ne change pas (`place`) et sur la pastille du solde (`repeats`), mais
	 * jamais sur son montant, ni sur le résultat, ni sur un lieu dont elle change la ligne (`kept`).
	 */
	public function testCardCoversOnlyThePlaceNamesTheClosingLeaves(): void {

		$labels = $this->spreadScript('
			const covered = (holds, first, width = 100) => {

				// La carte, sa boite déjà choisie, qu\'elle ne mesure plus
				const second = { ...tag(0, .5, width), rank: 3, order: 1, kept: true, holds, form: "whole" };
				const town = scene([{ ...tag(0, .1), ...first }, second]);
				// Sa forme courte, aussi haute que l entière, ne lui donne pas d autre place
				town.closingCard = { measure: () => null, getSize: () => [second.width, second.height], getHeight: () => second.height, hold: () => null };

				// Des bâtiments tout autour de leur place commune, que seule la première prend
				town.addObstacles(() => [{ x: 71, y: 150, width: 142, height: 300 }, { x: 329, y: 150, width: 142, height: 300 }, { x: 200, y: 61, width: 400, height: 122 }, { x: 200, y: 239, width: 400, height: 122 }]);
				town.spread(0);

				return [second.offsetX, second.offsetY];

			};

			// La pastille, de 100 pixels de large, son montant de 18 pixels à `left` de son bord gauche
			const balance = left => {
				const { element } = tag(0, .1);
				Object.assign(element.lastChild, { offsetLeft: left, offsetTop: 10, offsetWidth: 18, offsetHeight: 20 });
				return { repeats: true, element };
			};

			// La pastille telle que la scène la crée (`createTag()`), posée avant que CSS2DRenderer l\'ait attachée : elle ne mesure rien
			const unmeasured = () => {
				const { label, element } = tag(0, .1, 0, 0);
				const town = { closingCard: null, places: { places: {}, getBuildings: () => [], find: () => undefined }, pig: { label: null }, curve: { label: null }, treasuryCurve: { label } };
				return TownScene.prototype.createTag.call(town, [label, element, 0, 0], 0);
			};

			process.stdout.write(JSON.stringify({
				kept: covered(false, { place: true }),
				result: covered(true, { rank: 2 }),
				changed: covered(true, { place: true, kept: true }),
				place: covered(true, { place: true }),
				// Une carte de 40 pixels, centrée sur la pastille : son montant au bord, à plus de `LABEL_GAP` d\'elle, puis au milieu
				balance: covered(true, balance(0), 40),
				figure: covered(true, balance(41), 40),
				unmeasured: covered(true, unmeasured(), 40)
			}));
		');

		$this->assertEquals([0, -48], $labels['kept'], 'sur un bâtiment, elle prend le premier cran que l\'étiquette déjà posée laisse libre (mutant : covered = overlays)');
		$this->assertEquals([0, -48], $labels['result'], 'la carte ne couvre pas le résultat (mutant : la carte couvre toutes les étiquettes)');
		$this->assertEquals([0, -48], $labels['changed'], 'ni un lieu dont la clôture change la ligne');
		$this->assertEquals([0, 0], $labels['place'], 'elle passe sur le nom d\'un lieu que la clôture ne change pas (mutant : elle n\'en couvre aucun)');
		$this->assertEquals([0, 0], $labels['balance'], 'et sur la pastille du solde (mutant : elle ne passe que sur un lieu)');
		$this->assertEquals([0, -48], $labels['figure'], 'jamais sur son montant (mutant : toute la pastille cédée)');
		$this->assertEquals([0, -48], $labels['unmeasured'] ?? NULL, 'pas encore mesurée, elle garde son point à son montant, comme toute étiquette à sa place (mutant : montant nul à la création)');

	}

	/**
	 * Une étiquette gardée (`kept`) qui passe sur un bâtiment ne se pose jamais sur celui qu'elle nomme (`owner`) : quand
	 * son objet couvre sa place et toute sa portée, elle se retire, alors que sur le bâtiment d'un autre elle reste.
	 */
	public function testLabelNeverCoversItsObject(): void {

		$labels = $this->spreadScript('
			const spread = owned => {

				const pig = { ...tag(0, .5), kept: true };
				const town = scene([pig]);

				town.addObstacles((width, height) => [{ x: width / 2, y: height / 2, width, height, owner: owned ? pig.label : {} }]);
				town.spread(0);

				return { placed: pig.placed, offset: [pig.offsetX, pig.offsetY] };

			};

			process.stdout.write(JSON.stringify({ own: spread(true), other: spread(false) }));
		');

		$this->assertEquals(['placed' => TRUE, 'offset' => [0, 0]], $labels['other'], 'sur le bâtiment d\'un autre, elle garde sa place');
		$this->assertEquals(FALSE, $labels['own']['placed'] ?? NULL, 'sur le sien, elle se retire plutôt que de le cacher (mutant : covered sans l\'objet de l\'étiquette)');

	}

	/**
	 * Un nom ne descend pas plus bas que `gap` pixels au-dessus de l'objet qu'il nomme (`above`), à l'aplomb de son point :
	 * celui du cochon, contre sa croupe, monte au-dessus de sa boite à l'écran sans s'en écarter d'un cran, et celui dont le
	 * point est déjà au-dessus reste sur son point.
	 */
	public function testNameStandsAboveItsObject(): void {

		$labels = $this->spreadScript('
			// Les coins de la boite du cochon, donnés en pixels du canevas, que `tagPoint` projette, `z` étant la profondeur
			const tagPoint = { set: (x, y, z) => ({ project: () => ({ x: -1 + x / 200, y: 1 - y / 150, z }) }) };
			const corners = [[160, 130, .2], [240, 130, .2], [160, 170, .2], [240, 170, .2]];

			const spread = y => {

				const pig = { ...tag(-.05, .5, 100, 30, y), kept: true, above: corners, gap: TownScene.BESIDE };
				const town = { ...scene([pig]), tagPoint, getBuildingBoxes: TownScene.prototype.getBuildingBoxes, pig: { getBuilding: () => ({ label: pig.label, corners }) }, places: { getBuildings: () => [] } };

				town.addObstacles((width, height) => town.getBuildingBoxes(width, height));
				town.spread(0);

				return { placed: pig.placed, at: [pig.x, pig.y] };

			};

			process.stdout.write(JSON.stringify({ croupe: spread(.02), roof: spread(.6) }));
		');

		$this->assertEquals(['placed' => TRUE, 'at' => [190, 60]], $labels['roof'], 'un point au-dessus de l\'objet garde le nom sur lui (mutant : le nom toujours posé contre la boite)');
		$this->assertEquals(TRUE, $labels['croupe']['placed'] ?? NULL, 'le nom est posé');
		$this->assertEquals([190, 150 - 20 - 8 - 15], $labels['croupe']['at'] ?? NULL, 'à l\'aplomb de son point, à 8 pixels au-dessus de la boite (mutant : le nom reste sur son point, et s\'écarte de la boite de deux crans)');

	}

	/**
	 * Un nom ne quitte pas son objet : sa place prise par un bâtiment voisin, il glisse sur le côté à 8 pixels de lui plutôt
	 * que de monter d'un cran, où il se lirait comme le nom du voisin. Tout pris, le nom gardé du cochon passe sur le voisin.
	 */
	public function testNameStaysAgainstItsObject(): void {

		$labels = $this->spreadScript('
			// Les coins de la boite du cochon, en pixels du canevas, que `tagPoint` projette, `z` étant la profondeur
			const tagPoint = { set: (x, y, z) => ({ project: () => ({ x: -1 + x / 200, y: 1 - y / 150, z }) }) };
			const corners = [[160, 130, .2], [240, 130, .2], [160, 170, .2], [240, 170, .2]];

			const spread = (neighbour, kept = true) => {

				const pig = { ...tag(-.05, .5, 100, 30, .02), kept, above: corners, gap: TownScene.BESIDE };
				const town = { ...scene([pig]), tagPoint, getBuildingBoxes: TownScene.prototype.getBuildingBoxes, pig: { getBuilding: () => ({ label: pig.label, corners }) }, places: { getBuildings: () => [] } };

				town.addObstacles((width, height) => [...town.getBuildingBoxes(width, height), { ...neighbour, owner: {} }]);
				town.spread(0);

				return { placed: pig.placed, at: [pig.x, pig.y] };

			};

			process.stdout.write(JSON.stringify({
				above: spread({ x: 190, y: 100, width: 60, height: 20 }),
				place: spread({ x: 190, y: 100, width: 60, height: 20 }, false),
				walled: spread({ x: 200, y: 150, width: 400, height: 300 })
			}));
		');

		$this->assertEquals(['placed' => TRUE, 'at' => [240 + 8 + 50, 130 - 15]], $labels['above'], 'sa place prise par un voisin, il se pose à droite du cochon, à 8 pixels de son corps (mutant : il monte de deux crans au-dessus du voisin)');
		$this->assertEquals(['placed' => TRUE, 'at' => [240 + 8 + 50, 130 - 15]], $labels['place'], 'le nom d\'un lieu aussi (mutant : seul le nom du cochon touche son objet)');
		$this->assertEquals(['placed' => TRUE, 'at' => [190, 107]], $labels['walled'], 'tout pris par un voisin, il reste au-dessus du cochon, sur le voisin');

	}

	/**
	 * Posée dans la vue de départ, la carte des écritures ne quitte plus son cran : sa place libérée, elle y reste ; son cran
	 * pris, elle s'efface sur lui sans en chercher un autre ; libre de nouveau, elle y revient ; sortie de l'image et revenue,
	 * elle le retrouve. Dans une autre vue, comme toute autre étiquette, elle revient à sa place dès qu'elle est libre.
	 */
	public function testClosingCardNeverLeavesItsNotch(): void {

		$labels = $this->spreadScript('
			const run = (holds, held) => {

				// Sa boite déjà choisie, qu\'elle ne mesure plus
				const label = { ...tag(0, .5), kept: true, holds, form: "whole" };
				// Sa forme courte, aussi haute que l entière, ne tient pas sur un cran pris : elle s y efface
				const town = { ...scene([label]), held, flightSteps: [], closingCard: { measure: () => null, getSize: () => [label.width, label.height], getHeight: () => label.height, hold: () => null } };
				const offsets = [];
				let box = null;

				town.addObstacles(() => (box === null) ? [] : [box]);

				// Sa place prise, puis libre, puis son cran pris, puis sa place reprise, puis son point hors de l image et revenu
				for(const [taken, depth] of [[{ x: 200, y: 150, width: 80, height: 30 }, .5], [null, .5], [{ x: 200, y: 102, width: 80, height: 30 }, .5], [{ x: 200, y: 150, width: 80, height: 30 }, .5], [null, 2], [null, .5]]) {
					box = taken;
					label.point.z = depth;
					town.spread(0);
					offsets.push(label.placed ? [label.offsetX, label.offsetY] : "retirée");
				}

				return offsets;

			};

			process.stdout.write(JSON.stringify({ card: run(true, "start"), overview: run(true, "overview"), other: run(false, "start") }));
		');

		$this->assertEquals([0, -48], $labels['card'][0] ?? NULL, 'sa place prise, la carte prend le premier cran');
		$this->assertEquals([0, -48], $labels['card'][1] ?? NULL, 'sa place libre, elle garde son cran (mutant : sans cran tenu)');
		$this->assertEquals('retirée', $labels['card'][2] ?? NULL, 'son cran pris, elle s\'efface sans en chercher un autre (mutant : elle cherche une place hors du vol)');
		$this->assertEquals([0, -48], $labels['card'][3] ?? NULL, 'son cran libre, elle y revient');
		$this->assertEquals('retirée', $labels['card'][4] ?? NULL, 'hors de l\'image, elle se retire');
		$this->assertEquals([0, -48], $labels['card'][5] ?? NULL, 'revenue, elle retrouve son cran');
		$this->assertEquals([0, 0], $labels['overview'][1] ?? NULL, 'hors de la vue de départ, elle revient à sa place (mutant : cran tenu dans toutes les vues)');
		$this->assertEquals([0, 0], $labels['other'][1] ?? NULL, 'toute autre revient à sa place dès qu\'elle est libre');

	}

	/**
	 * La carte des écritures du 31 décembre (`closing()`), seule sur un canevas de 400 × 300 : 100 pixels de large, et de
	 * 20 pixels de haut plus 20 par ligne, de 5 lignes sauf mention, sa forme courte de 40, sa forme pas encore choisie :
	 * elle choisit à une image, et se montre à la suivante quand celle-ci tient le même choix `TownClosingCard.SETTLE`
	 * secondes plus tard. Ses lignes écrivent −10, +20, −30, +40 et −50, que son total cumule. `top()` rend le haut
	 * de ce qu'elle montre, d'après le centre que `spread()` passe à CSS2DRenderer, et `seen()` ce qu'elle montre.
	 */
	private function closingScript(string $script): array {

		return $this->spreadScript('
			const closing = (lines = 5) => {

				const centers = [];
				const line = () => {
					const element = { hidden: true };
					element.classList = { toggle: (name, on) => (name === "hide") ? element.hidden = on : null };
					return element;
				};
				const amounts = Array.from({ length: lines }, (_, index) => 10 * (index + 1) * ((index % 2 === 0) ? -1 : 1));
				const card = Object.assign(Object.create(TownClosingCard.prototype), {
					lines: amounts.map(() => line()), total: line(), totalAmount: { textContent: "" },
					sums: TownClosingCard.getSums(amounts.map(shown => ({ shown }))), format: String,
					element: { style: {} },
					reached: 0, form: TownClosingCard.WHOLE, shown: null, width: 100, heights: Array.from({ length: lines + 1 }, (_, index) => 20 + 20 * index), shortHeight: 40
				});
				const seen = () => ({ lines: card.lines.filter(line => line.hidden === false).length, total: card.total.hidden ? null : card.totalAmount.textContent });
				const label = { ...tag(0, .5), kept: true, holds: true, rank: 3 };
				label.label = { ...label.label, center: { set: (x, y) => centers.push(y) } };
				const town = { ...scene([label]), closingTag: label, closingCard: card, flightSteps: [], held: null };

				return { town, label, card, seen, top: () => label.pointY - centers.at(-1) * card.getHeight() };

			};
		'.$script);

	}

	/**
	 * La carte des écritures choisit à sa première place sa forme entière si elle y tient, sinon sa forme courte, le total
	 * de ses lignes sans aucune d'elles. Elle ne montre jamais une partie de ses lignes, et quand même la forme courte ne
	 * tient pas, elle ne se montre pas.
	 */
	public function testClosingCardTakesItsWholeOrShortForm(): void {

		$cards = $this->closingScript('
			// La page sur tout le canevas, sauf une bande libre de `band` pixels de haut autour de son point : gardée, la carte
			// passe sur un bâtiment, jamais sous la page
			const spread = band => {

				const { town, label, card, seen } = closing();
				const [top, bottom] = [150 - band / 2, 150 + band / 2];

				town.overlays = (band === null) ? [] : [{ x: 200, y: top / 2, width: 400, height: top }, { x: 200, y: (bottom + 300) / 2, width: 400, height: 300 - bottom }];
				town.addObstacles(() => town.overlays);
				town.spread(0);
				town.spread(TownClosingCard.SETTLE);

				const before = { box: label.height, drawn: card.getHeight() };
				card.update(1);

				return { placed: label.placed, form: label.form, before, box: label.height, drawn: card.getHeight(), ...seen() };

			};

			process.stdout.write(JSON.stringify({ free: spread(null), band: spread(100), narrow: spread(50) }));
		');

		$this->assertEquals(['placed' => TRUE, 'form' => 'whole', 'box' => 120, 'lines' => 5, 'total' => NULL], array_intersect_key($cards['free'], ['placed' => 0, 'form' => 0, 'box' => 0, 'lines' => 0, 'total' => 0]), 'libre, elle prend sa forme entière, toutes ses lignes et pas de total');
		$this->assertEquals(['placed' => TRUE, 'form' => 'short', 'box' => 40, 'lines' => 0, 'total' => '-30'], array_intersect_key($cards['band'], ['placed' => 0, 'form' => 0, 'box' => 0, 'lines' => 0, 'total' => 0]), 'dans une bande de 100 pixels, où l\'entière ne tient pas, sa forme courte : aucune ligne, et leur total (mutant : une partie des lignes ; sans forme courte)');
		$this->assertEquals(['box' => 40, 'drawn' => 20], $cards['band']['before'], 'sa boite courte est la même avant le premier total, qui grandit dedans depuis son haut');
		$this->assertEquals(40, $cards['band']['drawn'], 'puis montre le total');
		$this->assertEquals(['placed' => FALSE, 'form' => NULL], array_intersect_key($cards['narrow'], ['placed' => 0, 'form' => 0]), 'dans 50 pixels, où la forme courte ne tient pas à 8 pixels de la page, elle ne se montre pas (mutant : forme courte de la hauteur de la note)');

	}

	/**
	 * Sur un téléphone, la carte des écritures se pose avant les lieux, dont les noms se rangent autour d'elle : posée après,
	 * elle n'aurait plus de place libre d'eux sur un canevas qu'elle occupe aux deux tiers. Au bureau, les noms gardent leur
	 * place, et la carte cherche la sienne après eux.
	 */
	public function testPhoneClosingCardSpreadsBeforeThePlaces(): void {

		$cards = $this->closingScript('
			// Le nom d un lieu dont la clôture écrit la ligne, sur le point de la carte, et la page partout sauf une bande de 100
			// pixels autour de lui, où ne tient qu une des deux
			const spread = phone => {

				const { town, label } = closing();
				const place = { ...tag(0, .4), place: true, kept: true, rank: 1 };

				town.tags = [label, place];
				town.phone = phone;
				town.overlays = [{ x: 200, y: 50, width: 400, height: 100 }, { x: 200, y: 250, width: 400, height: 100 }];
				town.addObstacles(() => town.overlays);
				town.spread(0);
				town.spread(TownClosingCard.SETTLE);

				const apart = Math.abs(label.x - place.x) >= (label.width + place.width) / 2 || Math.abs(label.y - place.y) >= (label.height + place.height) / 2;

				return { card: label.placed, place: place.placed, placeMoved: place.offsetX !== 0 || place.offsetY !== 0, apart: (label.placed && place.placed) ? apart : null };

			};

			process.stdout.write(JSON.stringify({ phone: spread(true), desk: spread(false) }));
		');

		$this->assertTrue($cards['phone']['card'], 'sur un téléphone, la carte se pose (mutant : posée après les lieux)');
		$this->assertTrue($cards['phone']['apart'] ?? TRUE, 'et le nom du lieu, posé ou retiré, ne la chevauche pas');
		$this->assertEquals(['card' => FALSE, 'place' => TRUE, 'placeMoved' => FALSE, 'apart' => NULL], $cards['desk'], 'au bureau, le nom garde sa place, et la carte, après lui, n\'en trouve pas dans la bande');

	}

	/**
	 * La carte des écritures ne se montre qu'à la boite et au cran qu'elle a tenus `TownClosingCard.SETTLE` secondes de
	 * suite : une étiquette qui entre avec la clôture ne pèse pas encore à ses premières images. D'ici là, elle est invisible
	 * et choisit de nouveau, puis elle ne bouge plus. Elle ne se montre jamais une image seule.
	 */
	public function testClosingCardShowsOnlyAPlaceHeldLongEnough(): void {

		$result = $this->closingScript('
			const { town, label } = closing();
			const other = { ...tag(0, .5), kept: true };

			town.tags.unshift(other);

			// À 60 images par seconde, l autre étiquette entre sur sa place à la troisième image, comme le tas du stock que la
			// clôture fait entrer
			const frames = Array.from({ length: 40 }, (_, index) => {
				other.active = (index >= 2);
				town.spread(1 / 60);
				return label.placed ? [label.offsetX, label.offsetY] : "invisible";
			});

			process.stdout.write(JSON.stringify({ frames, settle: Math.round(TownClosingCard.SETTLE * 60) }));
		');

		['frames' => $frames, 'settle' => $settle] = $result;
		$shown = array_keys(array_filter($frames, fn($frame) => $frame !== 'invisible'));

		$this->assertEquals('invisible', $frames[1], 'le même choix à deux images de suite, elle ne se montre pas encore (mutant : montrée à la deuxième image, puis effacée sous l\'autre étiquette)');
		$this->assertTrue($shown !== [] and $shown[0] >= 2 + $settle - 1, 'son choix refait quand l\'autre étiquette entre, elle le tient le temps voulu avant de se montrer, à une image près des arrondis');
		$this->assertEquals(range(40 - count($shown), 39), $shown, 'montrée, elle le reste jusqu\'à la dernière image : jamais une image seule');
		$this->assertEquals(1, count(array_unique(array_map(json_encode(...), array_intersect_key($frames, array_flip($shown))))), 'et ne bouge plus');
		$this->assertDiffer([0, 0], $frames[39], 'hors de la place prise');

	}

	/**
	 * Ses lignes grandissent dans sa boite, depuis son haut : ni sa place ni la boite que lisent les autres étiquettes et le vol
	 * ne bougent d'une ligne à l'autre.
	 */
	public function testClosingCardGrowsDownFromAFixedTop(): void {

		$frames = $this->closingScript('
			const { town, label, card, top } = closing();

			// Sa boite choisie, puis tenue `TownClosingCard.SETTLE` secondes, qui la montrent
			town.spread(0);
			town.spread(TownClosingCard.SETTLE);

			process.stdout.write(JSON.stringify([0, .1, .5, 1].map(progress => {
				card.update(progress);
				town.spread(1 / 60);
				return { box: [label.x, label.y, label.width, label.height], shown: card.reached, top: Math.round(top() * 1000) / 1000 };
			})));
		');

		$this->assertEquals([[200, 150, 100, 120]], array_values(array_unique(array_map(fn($frame) => $frame['box'], $frames), SORT_REGULAR)), 'sa boite reste la même d\'une ligne à l\'autre');
		$this->assertEquals([0, 1, 3, 5], array_map(fn($frame) => $frame['shown'], $frames), 'ses lignes grandissent');
		$this->assertEquals([90, 90, 90, 90], array_map(fn($frame) => $frame['top'], $frames), 'le haut de ce qu\'elle montre est celui de sa boite (mutant : centre compté sur la hauteur de la boite)');

	}

	/**
	 * Dans la vue de départ, posée entière, la carte des écritures dont une étiquette gardée prend le bas du cran se replie en
	 * forme courte dans le même coin : même gauche, même haut, dans la boite entière. Le cran libéré, elle ne redevient pas
	 * entière. Quand la forme courte ne tient pas non plus, elle s'efface sur place, entière.
	 */
	public function testClosingCardFoldsIntoItsShortFormInFlight(): void {

		$cards = $this->closingScript('
			// `cover` : l autre étiquette prend tout le cran, et non son seul bas, sous la forme courte
			const run = cover => {

				const { town, label, card, top } = closing();
				const other = { ...tag(0, .5, 100, cover ? 160 : 40, cover ? 0 : -0.2667), kept: true, active: false };
				const box = () => ({ form: label.form, placed: label.placed, left: label.x - label.width / 2, top: Math.round((label.y - label.height / 2) * 1000) / 1000, bottom: Math.round((label.y + label.height / 2) * 1000) / 1000, notch: label.notch, drawn: Math.round(top() * 1000) / 1000, still: label.shownY === label.offsetY && label.fade === 1 });

				town.tags.unshift(other);
				town.held = "start";
				card.update(1);

				town.spread(0);
				town.spread(TownClosingCard.SETTLE);
				const before = box();

				// Une image à 60 i/s, où une étiquette glisse d un sixième de l écart vers sa place
				other.active = true;
				town.spread(1 / 60);
				const taken = box();

				other.active = false;
				town.spread(1 / 60);
				const freed = box();

				return { before, taken, freed };

			};

			process.stdout.write(JSON.stringify({ bottom: run(false), whole: run(true) }));
		');

		$bottom = $cards['bottom'];

		$this->assertEquals(['form' => 'whole', 'placed' => TRUE, 'top' => 90, 'bottom' => 210], array_intersect_key($bottom['before'], ['form' => 0, 'placed' => 0, 'top' => 0, 'bottom' => 0]), 'libre, elle se pose entière');
		$this->assertEquals(['form' => 'short', 'placed' => TRUE], array_intersect_key($bottom['taken'], ['form' => 0, 'placed' => 0]), 'le bas de son cran pris, elle passe en forme courte (mutant : sans repli)');
		$this->assertEquals([$bottom['before']['left'], 90, 90], [$bottom['taken']['left'], $bottom['taken']['top'], $bottom['taken']['drawn']], 'dans le même coin, sa gauche et son haut, celui de sa boite comme celui de ce qu\'elle montre (mutant : repli centré sur la boite entière)');
		$this->assertTrue($bottom['taken']['still'], 'montrée sans glisser ni s\'effacer (mutant : écart montré laissé à la forme entière)');
		$this->assertTrue($bottom['taken']['top'] >= $bottom['before']['top'] and $bottom['taken']['bottom'] <= $bottom['before']['bottom'], 'sa boite courte tient dans l\'entière (mutant : boite courte posée au-dessus)');
		$this->assertEquals(['form' => 'short', 'placed' => TRUE, 'top' => 90, 'bottom' => 130], array_intersect_key($bottom['freed'], ['form' => 0, 'placed' => 0, 'top' => 0, 'bottom' => 0]), 'son cran libéré, elle reste courte, à la même place (mutant : forme non retenue)');

		$this->assertEquals(['form' => 'whole', 'placed' => FALSE, 'notch' => $cards['whole']['before']['notch']], array_intersect_key($cards['whole']['taken'], ['form' => 0, 'placed' => 0, 'notch' => 0]), 'tout son cran pris, la forme courte n\'y tient pas : elle s\'efface sur place, entière (mutant : repli sans place)');

	}

	/**
	 * Dans la vue de départ, la carte des écritures ne se pose jamais là où elle contiendrait en entier un pas du vol où la
	 * montgolfière se replie (`flightSteps`), à aucune hauteur de son balancement ni de la montée qu'un clic lui fait
	 * prendre, de `sink` à `climb`. Un pas
	 * qu'elle ne couvre qu'en partie la laisse à sa place, et dans une autre vue elle ne les lit pas.
	 */
	public function testClosingCardNeverHidesAFallbackStep(): void {

		$cards = $this->closingScript('
			const spread = (step, held) => {

				const { town, label } = closing();

				town.flightSteps = [step];
				town.held = held;
				town.spread(0);
				town.spread(TownClosingCard.SETTLE);

				// La nacelle cachée en entier à l une des hauteurs de son écart, prises en cent pas
				const hides = Array.from({ length: 101 }, (_, part) => [step.x + step.sink.x + (step.climb.x - step.sink.x) * part / 100, step.y + step.sink.y + (step.climb.y - step.sink.y) * part / 100]).some(([x, y]) => Math.abs(x - label.x) + step.width / 2 <= label.width / 2 && Math.abs(y - label.y) + step.height / 2 <= label.height / 2);

				return { placed: label.placed, offset: [label.offsetX, label.offsetY], hides };

			};

			process.stdout.write(JSON.stringify({
				inside: spread({ x: 200, y: 150, width: 20, height: 20, climb: { x: 0, y: 0 }, sink: { x: 0, y: 0 } }, "start"),
				across: spread({ x: 250, y: 150, width: 20, height: 20, climb: { x: 0, y: 0 }, sink: { x: 0, y: 0 } }, "start"),
				// Sous sa place, la nacelle y monte au clic
				climbing: spread({ x: 200, y: 240, width: 20, height: 20, climb: { x: 0, y: -70 }, sink: { x: 0, y: 0 } }, "start"),
				// Au-dessus de sa place, la nacelle y descend en se balançant
				sinking: spread({ x: 200, y: 60, width: 20, height: 20, climb: { x: 0, y: 0 }, sink: { x: 0, y: 70 } }, "start"),
				// À droite de sa place, la nacelle y dérive en montant
				drifting: spread({ x: 320, y: 150, width: 20, height: 20, climb: { x: -120, y: 0 }, sink: { x: 0, y: 0 } }, "start"),
				overview: spread({ x: 200, y: 150, width: 20, height: 20, climb: { x: 0, y: 0 }, sink: { x: 0, y: 0 } }, "overview")
			}));
		');

		$this->assertEquals(TRUE, $cards['inside']['placed'] ?? NULL, 'un pas sous sa place, elle se pose');
		$this->assertEquals(FALSE, $cards['inside']['hides'] ?? NULL, 'ailleurs que sur lui (mutant : sans les pas du repli)');
		$this->assertEquals([0, 0], $cards['across']['offset'] ?? NULL, 'un pas à cheval sur son bord la laisse à sa place');
		$this->assertEquals(['placed' => TRUE, 'hides' => FALSE], array_intersect_key($cards['climbing'], ['placed' => 0, 'hides' => 0]), 'un pas sous sa place dont la montée y entre, elle se pose ailleurs, hors de toute la montée (mutant : sans la montée du clic)');
		$this->assertEquals(['placed' => TRUE, 'hides' => FALSE], array_intersect_key($cards['sinking'], ['placed' => 0, 'hides' => 0]), 'de même quand son balancement l\'y fait descendre (mutant : sans le bas du balancement)');
		$this->assertEquals(['placed' => TRUE, 'hides' => FALSE], array_intersect_key($cards['drifting'], ['placed' => 0, 'hides' => 0]), 'de même quand la montée y dérive de côté (mutant : montée comptée sur la seule hauteur)');
		$this->assertEquals([0, 0], $cards['overview']['offset'] ?? NULL, 'hors de la vue de départ, elle ne lit pas le vol');

	}

	/**
	 * Au 31 décembre, une seule carte : celle des écritures dit le résultat de l'exercice en tête, et l'étiquette du résultat
	 * lui cède la clôture, sans quoi les deux se disputeraient le même socle (décidé le 2026-10-30). La lecture revenue
	 * avant la clôture, l'étiquette du résultat revient et la carte s'en va. La borne au bout de la frise s'allume avec
	 * l'en-tête, le temps de la clôture.
	 */
	public function testClosingShowsASingleCard(): void {

		$cards = $this->spreadScript('
			const month = { textContent: "" };
			const end = { selected: false, classList: { toggle: (name, on) => { end.selected = (name === "selected") && on; } } };
			const town = Object.assign(Object.create(TownScene.prototype), {
				closes: true, headClosing: false, month: 11, head: { qs: () => month }, texts: { head: { closing: "31 décembre", months: Array(12).fill("décembre") } },
				container: { qs: selector => (selector === "[data-town-end]") ? end : null },
				closingTag: { active: false }, resultTag: { active: true }, closingCard: { update() {} }, obstaclesStale: false,
				time: 0, getEnd: () => 1, endedAt: null, lastDayShown: false
			});
			const active = () => [town.closingTag.active, town.resultTag.active, month.textContent, end.selected];

			const before = active();
			town.showClosing(.5, 0);
			const during = active();
			town.showClosing(0, 0);

			process.stdout.write(JSON.stringify({ before, during, after: active() }));
		');

		$this->assertEquals([FALSE, TRUE, '', FALSE], $cards['before'], 'avant la clôture, le résultat seul, la borne éteinte');
		$this->assertEquals([TRUE, FALSE, '31 décembre', TRUE], $cards['during'], 'pendant la clôture, la carte des écritures seule, et non deux cartes au même socle (mutant : le résultat reste actif), l\'en-tête à la date de clôture et la borne allumée');
		$this->assertEquals([FALSE, TRUE, 'décembre', FALSE], $cards['after'], 'la lecture revenue avant la clôture, le résultat revient, la borne s\'éteint');

	}

	/**
	 * La carte des écritures se mesure une fois : sa largeur, toutes lignes et le total montrés, le résultat de l'exercice en
	 * tête écrit au plus long de ses montants, sa hauteur à chaque nombre de lignes, de son titre seul à toutes, et celle de
	 * sa forme courte, où le total prend la place de la première ligne, chacune avec ce qui suit le total, puis elle rend à
	 * la page l'état où elle l'a trouvée. Posée dans sa forme courte, elle ne montre que le total de ses lignes atteintes.
	 */
	public function testClosingCardMeasuresOnceBothForms(): void {

		$card = $this->spreadScript('
			let reads = 0;
			const child = (top, height) => {
				const element = { hidden: true, get offsetTop() { reads++; return top; }, offsetHeight: height };
				element.classList = { remove: () => element.hidden = false, toggle: (name, on) => (name === "hide") ? element.hidden = on : null };
				return element;
			};

			// Le titre, trois lignes de −10, −400 et +300, puis le total
			const children = [child(0, 18), child(20, 18), child(40, 18), child(60, 18), child(80, 18)];
			// Le résultat de l exercice en tête, qui écrit à cette image -3 €, et dont le plus long des montants est le premier
			const resultAmount = { textContent: "-3 €" };
			let resultMeasured = null;
			const element = { isConnected: true, style: { display: "none", width: "300px" }, get offsetWidth() { resultMeasured = resultAmount.textContent; return 250; }, offsetHeight: 106 };
			const totalAmount = { textContent: "" };
			const card = Object.assign(Object.create(TownClosingCard.prototype), {
				element, heading: children[0], lines: children.slice(1, 4), total: children[4], totalAmount, resultAmount, resultAmounts: ["-1 250 €", "+80 €"],
				sums: TownClosingCard.getSums([{ shown: -10 }, { shown: -400 }, { shown: 300 }]), format: value => (value > 0 ? "+" : "") + value + " €",
				reached: 0, form: TownClosingCard.WHOLE, shown: null, width: 0, heights: null, shortHeight: 0
			});

			card.measure();
			const first = { reads, width: card.width, heights: card.heights, short: card.shortHeight, measured: totalAmount.textContent, result: [resultMeasured, resultAmount.textContent], style: { ...element.style }, hidden: children.slice(1).map(child => child.hidden) };
			card.measure();

			card.hold(TownClosingCard.SHORT);
			card.update(1);

			process.stdout.write(JSON.stringify({ first, reads, height: card.getHeight(), size: card.getSize(TownClosingCard.SHORT), hidden: children.slice(1).map(child => child.hidden), total: totalAmount.textContent, style: element.style }));
		');

		$this->assertEquals(250, $card['first']['width'], 'sa largeur, toutes lignes et le total montrés');
		$this->assertEquals([26, 46, 66, 86], $card['first']['heights'], 'sa hauteur de son titre seul à toutes ses lignes, et les 8 pixels qui suivent le total');
		$this->assertEquals(46, $card['first']['short'], 'sa forme courte, le total sous le titre à la place de la première ligne (mutant : hauteur de la carte entière)');
		$this->assertEquals('-410 €', $card['first']['measured'], 'mesurée au plus long de ses cumuls, qui n\'est pas le dernier (mutant : mesurée au dernier)');
		$this->assertEquals(['-1 250 €', '-3 €'], $card['first']['result'], 'le résultat se mesure au plus long de ses montants, puis reprend celui de l\'image (mutant : mesuré à celui de l\'image)');
		$this->assertEquals([TRUE, TRUE, TRUE, TRUE], $card['first']['hidden'], 'ses lignes et son total reprennent leur état');
		$this->assertEquals(['display' => 'none', 'width' => ''], $card['first']['style'], 'elle rend son affichage à CSS2DRenderer');
		$this->assertEquals($card['first']['reads'], $card['reads'], 'une seconde mesure ne lit plus la page (mutant : sans garde sur heights)');
		$this->assertEquals([TRUE, TRUE, TRUE, FALSE], $card['hidden'], 'posée courte, toutes ses lignes atteintes, elle n\'en montre aucune, seulement leur total (mutant : une partie des lignes)');
		$this->assertEquals('-110 €', $card['total'], 'le cumul de toutes ses lignes (mutant : cumul sans la dernière)');
		$this->assertEquals([250, 46], $card['size'], 'sa boite courte, à la largeur de l\'entière');
		$this->assertEquals(46, $card['height'], 'à la hauteur de ce qu\'elle montre');
		$this->assertEquals('250px', $card['style']['width'] ?? NULL, 'à sa largeur toutes lignes montrées');

	}

	/**
	 * La trésorerie se pose avant les lieux et ne cède qu'à la page : un lieu plus proche se décale pour elle, et quand
	 * les bâtiments prennent toute sa portée, elle prend sa place ou le premier cran que la page ne couvre pas. Elle ne se
	 * retire que lorsque la page couvre sa place et toute sa portée, ou que son point sort de l'image.
	 */
	public function testTreasuryLabelIsPlacedFirstAndYieldsOnlyToThePage(): void {

		$labels = $this->spreadScript('
			const treasury = (x = 0) => ({ ...tag(x, .5), kept: true });
			const place = () => ({ ...tag(0, .1), rank: 1, order: 1 });

			// Un lieu plus proche sur le même point : il se pose après elle
			const neighbour = { treasury: treasury(), place: place() };
			scene([neighbour.place, neighbour.treasury]).spread(0);

			// Un bâtiment couvre tout le canevas, et la fiche, quand elle est là, la place de la trésorerie ou tout le canevas.
			// Elle s ouvre à la première image, ou à la trentième quand la trésorerie est déjà montrée (`late`)
			const covered = (sheet, late = false) => {

				const kept = treasury();
				const town = scene([kept]);

				town.addObstacles((width, height) => [{ x: width / 2, y: height / 2, width, height }]);
				town.addObstacles(() => town.overlays);

				for(let frame = 0; frame < 60; frame++) {

					if(sheet !== null && frame === (late ? 30 : 0)) {
						town.overlays = [sheet];
					}

					town.spread(1 / 60, 1 / 9);

				}

				return { placed: kept.placed, shown: kept.label.visible, fade: kept.fade, offset: [kept.offsetX, kept.offsetY] };

			};

			// Son point hors de l image
			const beyond = treasury(1.2);
			const out = scene([beyond]);

			for(let frame = 0; frame < 10; frame++) {
				out.spread(1 / 60, 1 / 9);
			}

			process.stdout.write(JSON.stringify({
				treasury: [neighbour.treasury.offsetX, neighbour.treasury.offsetY],
				place: [neighbour.place.offsetX, neighbour.place.offsetY],
				building: covered(null),
				sheet: covered({ x: 200, y: 130, width: 100, height: 40 }),
				page: covered({ x: 200, y: 150, width: 400, height: 300 }, true),
				beyond: beyond.label.visible
			}));
		');

		$this->assertEquals([0, 0], $labels['treasury'], 'la trésorerie, plus lointaine, garde sa place devant un lieu plus proche');
		$this->assertEquals([0, -48], $labels['place'], 'le lieu se décale pour elle, au premier cran');
		$this->assertEquals(['placed' => TRUE, 'shown' => TRUE, 'fade' => 1, 'offset' => [0, 0]], $labels['building'], 'sous un bâtiment qui prend toute sa portée, elle reste montrée, sur sa place');
		$this->assertEquals(['placed' => TRUE, 'shown' => TRUE, 'fade' => 1, 'offset' => [0, 48]], $labels['sheet'], 'quand la fiche couvre sa place, elle prend le premier cran que la page laisse libre, sur le bâtiment');
		$this->assertEquals(['placed' => FALSE, 'shown' => FALSE, 'fade' => 0, 'offset' => [0, 0]], $labels['page'], 'quand la page couvre sa place et toute sa portée, elle se retire au lieu de passer dessous, même montrée avant');
		$this->assertFalse($labels['beyond'], 'son point hors de l\'image, elle se retire comme les autres');

	}

	/**
	 * Une boite enregistrée par `addObstacles()`, telle qu'une plaque du bilan ou l'étoile y entreront, est une place prise
	 * qu'aucune étiquette ne couvre. C'est le seul point d'entrée des obstacles à venir.
	 */
	public function testLabelAvoidsAReservedBox(): void {

		$labels = $this->spreadScript('
			const spread = reserve => {

				const place = tag(0, .5);
				const town = scene([place]);

				if(reserve) {
					town.addObstacles((width, height) => [{ x: width / 2, y: height / 2, width: 80, height: 30 }]);
				}

				town.spread(0);

				return { placed: place.placed, offset: [place.offsetX, place.offsetY] };

			};

			process.stdout.write(JSON.stringify({ free: spread(false), reserved: spread(true) }));
		');

		$this->assertEquals(['placed' => TRUE, 'offset' => [0, 0]], $labels['free'], 'sans boite, elle reste sur son lieu');
		$this->assertEquals(['placed' => TRUE, 'offset' => [0, -(40 + 8)]], $labels['reserved'], 'la boite réservée l\'écarte, au premier cran libre');

	}

	/**
	 * Ce que la fiche, la barre et les boutons couvrent du canevas se relit en boites de pixels du canevas, sans ce qui
	 * tombe hors de lui ni ce qui est caché, puis plus jusqu'à ce que l'un d'eux change.
	 */
	public function testOverlaysAreReadOnlyWhereTheyCoverTheCanvas(): void {

		$overlays = $this->spreadScript('
			const rect = (left, top, right, bottom) => ({ getBoundingClientRect: () => ({ left, top, right, bottom, width: right - left, height: bottom - top }) });
			const asked = [];
			let traced = 0;

			const town = {
				obstaclesStale: true,
				overlays: [],
				drawnField: true,
				target: rect(100, 50, 500, 350),
				container: { qsa: selector => { asked.push(selector); return [rect(400, 60, 600, 200), rect(100, 360, 500, 400), rect(300, 100, 300, 100)]; } },
				traceFlight: () => traced++,
				readOverlays: TownScene.prototype.readOverlays
			};

			town.readOverlays();

			const flight = [asked.includes(".town-scene-head"), asked.includes(".town-scene-tools"), town.flightBands.head, traced, town.flightStale];

			// Avec un plan, le vol tracé sur les recouvrements est le dernier
			Object.assign(town, { obstaclesStale: true, drawnField: false });
			town.readOverlays();

			process.stdout.write(JSON.stringify({ overlays: town.overlays, stale: town.obstaclesStale, asked: asked[0] === TownScene.OVERLAYS, flight, planned: [traced, town.flightStale] }));
		');

		$this->assertEquals([['x' => 400, 'y' => 80, 'width' => 200, 'height' => 140]], $overlays['overlays'], 'la fiche qui déborde du canevas compte, centrée en pixels du canevas ; la barre posée dessous et un bouton caché n\'y entrent pas');
		$this->assertFalse($overlays['stale'], 'relus, ils ne se relisent plus avant le prochain changement');
		$this->assertTrue($overlays['asked'], 'les fiches, la barre et les boutons sont ceux de OVERLAYS');
		$this->assertEquals([TRUE, TRUE, ['x' => 400, 'y' => 80, 'width' => 200, 'height' => 140], 1, TRUE], $overlays['flight'], 'l\'en-tête et les boutons des vues se relisent pour la montgolfière, qui retrace son vol avec eux, et sans plan attend encore les étiquettes du quai');
		$this->assertEquals([2, FALSE], $overlays['planned'], 'avec un plan, il se retrace sur eux seuls et n\'attend pas le quai');

	}

	/**
	 * La borne du bas du ciel que suit le vol est celle de la carte du dernier jour, au-dessus de l'étalage, et sans étalage
	 * le haut de la barre de lecture posée sur le canevas.
	 */
	public function testFlightBoundIsTheStallOrElseTheBar(): void {

		$bounds = $this->spreadScript('
			const bound = hasPiles => {
				let traced = null;
				const town = {
					size: { width: 1000, height: 600, below: 70 },
					decor: { getSignCorners: () => [] },
					stall: { hasPiles: () => hasPiles, getTop: () => [[0, 0, 0]] },
					poses: { start: { eye: null } },
					tagPoint: { set: () => ({ project: () => ({ y: 0 }) }) },
					flightBands: {},
					flightCover: null,
					balloon: { trace: (eye, size, boxes) => traced = boxes.bound, getFallbackSteps: () => [] },
					traceFlight: TownScene.prototype.traceFlight
				};
				town.traceFlight();
				return traced;
			};

			process.stdout.write(JSON.stringify({ stall: bound(true), bar: bound(false), above: TownScene.SHEET_ABOVE }));
		');

		$this->assertEquals(300 - $bounds['above'] / 2, $bounds['stall'], 'avec un étalage, la borne est celle de la carte du dernier jour, prise au haut des piles projeté');
		$this->assertEquals(530, $bounds['bar'], 'sans étalage, la borne est le haut de la barre de lecture posée sur le bas du canevas');

	}

	/**
	 * Sans plan, le vol de la montgolfière se retrace une fois au-dessus des étiquettes du quai, quand elles sont toutes
	 * mesurées et que la caméra tient la vue de départ ; les boites lues sont celles que spreadPiles() montre.
	 */
	public function testFlightRetracesOverTheQuayOnceWithoutPlan(): void {

		$flight = $this->spreadScript('
			const run = (held, measured) => {

				const calls = [];
				const town = Object.assign(scene([]), {
					held,
					flightStale: true,
					stall: { getChoiceCorners: () => [] },
					getQuayBoxes: () => [{ x: 1, y: 2, width: 3, height: 4 }],
					traceFlight: (families, plates) => calls.push([families, plates])
				});

				// Une étiquette que CSS2DRenderer n a pas encore attachée ne mesure rien
				town.pileTags = measured ? [] : [{ ...tag(0, .5, 0, 0), pile: { weight: 0 } }];
				town.spread(0);
				town.spread(0);

				return [calls, town.flightStale];

			};

			// Une étiquette posée par spreadPiles() : son point, son centre, à l échelle commune
			const quay = {
				familyScale: .5,
				pileTags: [
					{ width: 100, height: 40, pointX: 300, pointY: 200, label: { visible: true, center: { x: 0, y: 1.5 } } },
					{ width: 100, height: 40, pointX: 500, pointY: 200, label: { visible: false, center: { x: .5, y: .5 } } }
				],
				getQuayBoxes: TownScene.prototype.getQuayBoxes
			};

			process.stdout.write(JSON.stringify({ start: run("start", true), overview: run("overview", true), unmeasured: run("start", false), boxes: quay.getQuayBoxes() }));
		');

		$this->assertEquals([[[[['x' => 1, 'y' => 2, 'width' => 3, 'height' => 4]], []]], FALSE], $flight['start'], 'dans la vue de départ, le vol se retrace une fois sur les boites du quai, puis plus');
		$this->assertEquals([[], TRUE], $flight['overview'], 'hors de la vue de départ, il attend');
		$this->assertEquals([[], TRUE], $flight['unmeasured'], 'tant qu\'une étiquette du quai n\'est pas mesurée, il attend');
		$this->assertEquals([['x' => 325, 'y' => 180, 'width' => 50, 'height' => 20]], $flight['boxes'], 'la boite d\'une étiquette du quai se lit sur son point, son centre et l\'échelle commune, et une étiquette retirée n\'en a pas');

	}

	/**
	 * La carte des écritures ne lit que le vol de repli du tracé qui porte le quai : sans plan, la relecture des
	 * recouvrements retrace le vol sans le quai et laisse ses pas tels quels, jusqu'au tracé sur le quai qui les reprend.
	 * Avec un plan, la relecture est le seul tracé et les reprend. Un bourg sans carte des écritures ne les calcule pas.
	 */
	public function testClosingCardReadsTheFallbackOfTheQuayTraceOnly(): void {

		$steps = $this->spreadScript('
			const read = (drawnField, closingTag) => {

				let asked = 0;
				const town = {
					drawnField,
					closingTag,
					size: { width: 1000, height: 600, below: 70 },
					target: { getBoundingClientRect: () => ({ left: 0, top: 0, right: 1000, bottom: 600 }) },
					container: { qsa: () => [] },
					decor: { getSignCorners: () => [] },
					stall: { hasPiles: () => false, getTop: () => [[0, 0, 0]] },
					poses: { start: { eye: null } },
					tagPoint: { set: () => ({ project: () => ({ y: 0 }) }) },
					flightStale: false,
					flightCover: null,
					flightSteps: ["before"],
					balloon: { trace: () => null, getFallbackSteps: () => [++asked] },
					traceFlight: TownScene.prototype.traceFlight
				};

				TownScene.prototype.readOverlays.call(town);
				const overlays = town.flightSteps;

				town.flightStale = false;
				town.traceFlight();

				return { overlays, quay: town.flightSteps };

			};

			process.stdout.write(JSON.stringify({ unplanned: read(true, {}), planned: read(false, {}), none: read(true, null) }));
		');

		$this->assertEquals(['overlays' => ['before'], 'quay' => [1]], $steps['unplanned'], 'sans plan, la relecture laisse les pas, le tracé sur le quai les reprend');
		$this->assertEquals(['overlays' => [1], 'quay' => [2]], $steps['planned'], 'avec un plan, la relecture est le tracé qui les reprend');
		$this->assertEquals(['overlays' => ['before'], 'quay' => ['before']], $steps['none'], 'sans carte des écritures, aucun pas ne se calcule');

	}

	/**
	 * Celle qui n'a plus de cran libre s'efface sur la place qu'elle tenait, d'un coup sous prefers-reduced-motion, et ne
	 * revient que placée : jamais sur son lieu, où elle serait à moins de LABEL_GAP d'une voisine, ni montrée si elle ne
	 * l'a jamais été.
	 */
	public function testLabelWithoutFreeNotchFadesOut(): void {

		$labels = $this->spreadScript('
			// Deux lieux à 200 pixels, puis à 103 sur un canevas trop étroit pour en écarter un, une fois chacun tenu à LABEL_EDGE
			// du bord : la plus lointaine n y a plus de place, et son lieu est à moins de LABEL_GAP de la voisine
			const narrow = { getSize: () => ({ width: 215, height: 50 }) };

			const shrunk = fade => {

				const near = tag(-.5, .1);
				const far = tag(.5, .5);
				const both = scene([near, far], 400, 300);

				both.spread(0);
				both.labels = narrow;
				both.spread(1 / 60, fade);

				return { both, near, far };

			};

			const { both, near, far } = shrunk(1 / 9);
			const fading = { fade: far.fade, shown: far.label.visible, at: Math.round(far.x - far.offsetX + far.shownX), home: Math.round(far.x) };

			// Le fondu dure neuf images : au-delà, elle ne se montre plus
			let returned = false;

			for(let frame = 0; frame < 60; frame++) {
				both.spread(1 / 60, 1 / 9);
				returned ||= (frame > 9 && far.label.visible);
			}

			const reduced = shrunk(1).far;

			// La même vue atteinte sans que la plus lointaine se soit jamais montrée
			const fresh = { near: tag(-.5, .1), far: tag(.5, .5) };
			const unseen = { ...scene([fresh.near, fresh.far], 215, 50), labels: narrow };
			let everShown = false;

			for(let frame = 0; frame < 60; frame++) {
				unseen.spread(1 / 60, 1 / 9);
				everShown ||= fresh.far.label.visible;
			}

			process.stdout.write(JSON.stringify({
				fading,
				gone: [far.label.visible, far.shownX, far.placed],
				returned,
				nearShown: near.label.visible && fresh.near.label.visible,
				reduced: [reduced.label.visible, reduced.shownX],
				everShown
			}));
		');

		$this->assertTrue($labels['fading']['shown'] and $labels['fading']['fade'] > 0 and $labels['fading']['fade'] < 1, 'sans place, elle ne s\'éteint pas d\'un coup : elle s\'efface, à '.$labels['fading']['fade']);
		$this->assertEquals($labels['fading']['home'], $labels['fading']['at'], 'sur la place qu\'elle tenait');
		$this->assertEquals([FALSE, NULL, FALSE], $labels['gone'], 'puis se retire et oublie sa place');
		$this->assertFalse($labels['returned'], 'sans revenir sur son lieu, à moins de LABEL_GAP de sa voisine, tant qu\'elle n\'est pas placée');
		$this->assertTrue($labels['nearShown'], 'la voisine reste montrée');
		$this->assertEquals([FALSE, NULL], $labels['reduced'], 'sous prefers-reduced-motion, elle se retire d\'un coup');
		$this->assertFalse($labels['everShown'], 'une étiquette jamais montrée et sans place reste cachée');

	}

	/**
	 * Un lieu sorti du canevas de moins de `LABEL_BEYOND` : son étiquette, ramenée au bord, s'y voit encore et ne recouvre
	 * pas sa voisine. Au-delà, ou derrière la caméra, elle se retire sans chercher de place, comme au POC.
	 */
	public function testLabelWhosePlaceLeavesTheImageWithdraws(): void {

		$labels = $this->spreadScript('
			// Des étiquettes posées par leur point en pixels du canevas de 400 × 300
			const at = (x, y, depth) => tag(x / 200 - 1, depth, 100, 40, 1 - y / 150);

			const overlap = (tag1, tag2) => Math.abs(tag1.x - tag2.x) < 100 && Math.abs(tag1.y - tag2.y) < 40;

			const spread = (x, y, nearX = 20, depth = .5) => {

				// La voisine au bord gauche, plus proche de la caméra, et le lieu éprouvé à la même hauteur
				const near = at(nearX, 150, .1);
				const far = at(x, y, depth);
				const both = scene([near, far]);

				both.spread(0);
				both.spread(0);

				return { overlap: overlap(near, far), visible: far.visible, moved: Math.hypot(far.offsetX, far.offsetY), nearStays: Math.hypot(near.offsetX, near.offsetY) };

			};

			// Une étiquette seule, dont la page change la largeur entre deux images
			const measure = () => {

				const alone = at(200, 150, .1);
				const lone = scene([alone]);
				const widths = [];

				const next = (title, amount, offsetWidth) => {
					alone.element.firstChild.textContent = title;
					alone.element.lastChild.textContent = amount;
					alone.element.offsetWidth = offsetWidth;
					lone.spread(0);
					widths.push(alone.width);
				};

				next("Apports", "120 €", 100);
				next("Apports", "125 €", 110);
				next("Reprise", "125 €", 120);
				next("Reprise", "1 250 €", 130);

				return widths;

			};

			process.stdout.write(JSON.stringify({
				inside: spread(1, 150),
				out: spread(-1, 150),
				above: spread(30, -1),
				within: spread(-6, 150),
				beyond: spread(-10, 150),
				behind: spread(200, 150, 20, 1.5),
				gone: spread(-200, 150),
				both: spread(-200, 150, -200),
				measure: measure()
			}));
		');

		$this->assertFalse($labels['inside']['overlap'], 'son lieu dans le canevas, elle s\'écarte de sa voisine');
		$this->assertTrue($labels['within']['visible'], 'son lieu sorti de 3 % du canevas, elle se voit encore');
		$this->assertFalse($labels['beyond']['visible'], 'sorti de 5 %, au-delà de LABEL_BEYOND, elle se retire');
		$this->assertEquals(0.0, (float)$labels['beyond']['moved'], 'sans chercher de place');
		$this->assertFalse($labels['behind']['visible'], 'son lieu derrière la caméra, elle se retire, même au milieu de l\'image');
		$this->assertTrue($labels['out']['visible'], 'son lieu sorti d\'un pixel à gauche, elle se voit encore');
		$this->assertFalse($labels['out']['overlap'], 'et ne recouvre pas sa voisine');
		$this->assertTrue($labels['out']['moved'] >= 40, 'elle s\'en est écartée d\'une hauteur d\'étiquette au moins, soit '.$labels['out']['moved']);
		$this->assertEquals(0.0, (float)$labels['out']['nearStays'], 'la plus proche de la caméra garde sa place');
		$this->assertFalse($labels['above']['overlap'], 'de même pour un lieu sorti d\'un pixel par le haut');
		$this->assertFalse($labels['gone']['visible'], 'son lieu loin dehors, elle ne se voit plus');
		$this->assertEquals(0.0, (float)$labels['gone']['moved'], 'et reste sur lui');
		$this->assertTrue($labels['both']['overlap'], 'deux étiquettes sorties ensemble se recouvrent hors du canevas');
		$this->assertEquals(0.0, (float)$labels['both']['moved'], 'sans qu\'aucune cherche de place, puisqu\'aucune ne se voit');
		$this->assertEquals([100, 100, 120, 130], $labels['measure'], 'une étiquette se remesure quand son intitulé change, même de longueur égale, ou que son montant change de longueur, et pas pour un chiffre qui en remplace un autre');

	}

	/**
	 * Les étiquettes des lieux se posent avant celles des tas, comme au POC : un lieu et un tas qui visent la même place, le
	 * lieu la prend et l'étiquette du quai se retire. Son tas sorti du canevas, celle du quai se retire de même, et le lieu
	 * garde sa place.
	 */
	public function testPlaceLabelTakesItsPlaceBeforeAQuayLabel(): void {

		$labels = $this->spreadScript('
			// Une étiquette de lieu et une étiquette du quai de 100 × 40 sur le même point, au centre
			const spread = quayX => {

				const place = tag(0, .1);
				// Le tas, vingt pixels de large sous son point : ses coins sont donnés en pixels du canevas, que `tagPoint` projette
				const quay = {
					element: { firstChild: { textContent: "quai" }, lastChild: { textContent: "0 €" }, get children() { return [this.firstChild, this.lastChild]; }, offsetWidth: 100, offsetHeight: 40, style: {} },
					label: { visible: true, position: { y: 3 }, center: { set() {} }, getWorldPosition: () => ({ project: () => ({ x: quayX, y: 0 }) }) },
					pile: { weight: 100, box: [[(quayX + 1) * 200 - 10, 150, 0], [(quayX + 1) * 200 + 10, 170, 0]] },
					measured: null, width: 0, height: 0, pointX: 0, pointY: 0
				};
				const tagPoint = { set: (x, y) => ({ project: () => ({ x: -1 + x / 200, y: 1 - y / 150 }) }) };
				const quayside = { ...scene([place]), tagPoint, pileTags: [quay] };

				quayside.spread(0);

				// La place de l\'étiquette du quai, centrée sur son point, son pied à `LABEL_GAP` au-dessus de lui : la moitié de ses
				// 40 px de haut plus 8
				const overlap = (quay.label.visible && Math.abs(place.x - quay.pointX) < 100 && Math.abs(place.y - (quay.pointY - 28)) < 40);

				return { shown: quay.label.visible, moved: Math.hypot(place.offsetX, place.offsetY), overlap };

			};

			process.stdout.write(JSON.stringify({ taken: spread(0), gone: spread(-1.5) }));
		');

		$this->assertEquals(0.0, (float)$labels['taken']['moved'], 'l\'étiquette du lieu, posée d\'abord, garde sa place');
		$this->assertFalse($labels['taken']['shown'], 'celle du quai, qui la viserait aussi, se retire');
		$this->assertFalse($labels['taken']['overlap'], 'et aucune ne recouvre l\'autre');
		$this->assertFalse($labels['gone']['shown'], 'son tas sorti du canevas, l\'étiquette du quai se retire');
		$this->assertEquals(0.0, (float)$labels['gone']['moved'], 'et celle du lieu garde sa place');

	}

	/**
	 * L'étoile du lieu choisi se pose à gauche de son nom, qui ne bouge pas pour elle : une étiquette posée ensuite là où elle
	 * se tient s'écarte, et un nom dont l'étoile tomberait sur une étiquette déjà posée cherche un cran. Sur un canevas de
	 * 400 × 300, le nom est au milieu, une voisine à 80 pixels du bord gauche, sur la place de l'étoile mais pas sur le nom.
	 */
	public function testStarKeepsItsRoomLeftOfTheName(): void {

		$labels = $this->spreadScript('
			const spread = (chosen, first) => {

				const [name, neighbour] = [tag(0, first ? .1 : .2), tag(-.6, first ? .2 : .1)];
				const starred = { ...scene([name, neighbour]), starLabel: chosen ? name.label : null };

				for(let frame = 0; frame < 120; frame++) {
					starred.spread(1 / 60);
				}

				return { name: [name.x, name.y], neighbour: [neighbour.x, neighbour.y], placed: neighbour.placed && name.placed };

			};

			process.stdout.write(JSON.stringify({ alone: spread(false, true), chosen: spread(true, true), late: spread(true, false) }));
		');

		$this->assertEquals([200, 150], $labels['alone']['name'], 'sans choix, le nom est sur son lieu');
		$this->assertEquals([80, 150], $labels['alone']['neighbour'], 'et sa voisine sur le sien');
		$this->assertEquals([200, 150], $labels['chosen']['name'], 'choisi, le nom ne bouge pas pour son étoile');
		$this->assertDiffer([80, 150], $labels['chosen']['neighbour'], 'la voisine posée ensuite s\'écarte de l\'étoile');
		$this->assertTrue($labels['chosen']['placed'], 'et toutes deux restent posées');
		$this->assertDiffer([200, 150], $labels['late']['name'], 'un nom dont l\'étoile tomberait sur une étiquette déjà posée cherche un cran');

	}

	/**
	 * Le résultat et la pastille de la trésorerie ne se posent pas sur le champ d'un plan (`avoidsField`) ; un nom de lieu y
	 * reste libre. Le champ couvre 200 × 100 pixels au milieu du canevas, sur le point de l'étiquette.
	 */
	public function testOnlyCurveLabelsAvoidTheField(): void {

		$labels = $this->spreadScript('
			const field = { x: 200, y: 150, width: 200, height: 100 };
			const outline = { corners: [] };

			const spread = avoidsField => {

				const label = Object.assign(tag(0, .1), { avoidsField });
				const planned = { ...scene([label]), outline, getScreenBox: corners => (corners === outline.corners) ? field : null };

				for(let frame = 0; frame < 120; frame++) {
					planned.spread(1 / 60);
				}

				return { placed: label.placed, inside: Math.abs(label.x - field.x) < (label.width + field.width) / 2 && Math.abs(label.y - field.y) < (label.height + field.height) / 2 };

			};

			process.stdout.write(JSON.stringify({ curve: spread(true), place: spread(false) }));
		');

		$this->assertEquals(['placed' => TRUE, 'inside' => FALSE], $labels['curve'], 'la pastille se pose hors du champ');
		$this->assertEquals(['placed' => TRUE, 'inside' => TRUE], $labels['place'], 'un nom de lieu reste libre d\'y aller');

	}

	/**
	 * Le voile crème du premier jour s'efface en 0,06 mois, comme les 0,6 s de la maquette, revient quand la lecture repart
	 * du début, ne s'écrit que lorsqu'il change et se cache une fois levé. Sans voile, sous `prefers-reduced-motion`, rien ne
	 * s'écrit.
	 */
	public function testVeilLiftsOnTheFirstDay(): void {

		$veil = $this->node('
			const { readFileSync } = require("node:fs");
			const document = { addEventListener() {}, documentElement: { lang: "fr" } };
			const { TownScene } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/production/map/static/js/scene.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + "; return { TownScene };")(document);

			let writes = 0;
			const style = {};
			const element = { hidden: false, style: new Proxy(style, { set: (target, key, value) => { writes++; target[key] = value; return true; } }) };
			const scene = Object.assign(Object.create(TownScene.prototype), { veil: element, veilOpacity: null, time: 0 });
			const read = time => {
				scene.time = time;
				scene.showVeil();
				return [Math.round(Number(style.opacity) * 1000) / 1000, element.hidden];
			};

			const start = read(0);
			const half = read(.03 * TownScene.MONTH);
			const lifted = read(.06 * TownScene.MONTH);
			const before = writes;
			read(TownScene.MONTH);
			const quiet = writes === before;
			const back = read(0);

			const without = Object.assign(Object.create(TownScene.prototype), { veil: null, veilOpacity: null, time: 0 });
			without.showVeil();

			process.stdout.write(JSON.stringify({ start, half, lifted, quiet, back, length: TownScene.VEIL * TownScene.MONTH }));
		');

		$this->assertEquals(1.2, $veil['length'], 'le voile se lève en 1,2 s, les 0,6 s de la maquette à son rythme de lecture');
		$this->assertEquals([1, FALSE], $veil['start'], 'le premier jour s\'ouvre sous le voile');
		$this->assertEquals([0.5, FALSE], $veil['half'], 'à mi-chemin, il est à moitié levé');
		$this->assertEquals([0, TRUE], $veil['lifted'], 'levé, il se cache');
		$this->assertTrue($veil['quiet'], 'levé, il ne s\'écrit plus');
		$this->assertEquals([1, FALSE], $veil['back'], 'la lecture qui repart du début le rabat');

	}

	/**
	 * Un lieu dont le modèle manque à la cuisson est le bloc gris de la maquette, à l'échelle du lieu, plus petit pour la
	 * banque et la malle, et ses pièces s'arrêtent devant lui, du côté du cochon.
	 */
	public function testMissingModelIsTheMockupsGreyBlock(): void {

		$block = $this->node('
			const { readFileSync } = require("node:fs");
			const document = { addEventListener() {}, documentElement: { lang: "fr" } };
			const { TownScene, TownPlaces } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/production/map/static/js/scene.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + "; return { TownScene, TownPlaces };")(document);

			const outside = Object.entries(TownScene.PLACES).filter(([name]) => name !== "staff").every(([name, place]) => {
				const [width, depth] = TownScene.getBlock(name).map(side => side * place.scale);
				const [x, z] = TownPlaces.getBlockDoor(name, place);
				const out = Math.abs(x - place.at[0]) > width / 2 || Math.abs(z - place.at[1]) > depth / 2;
				const nearer = Math.hypot(x, z) < Math.hypot(...place.at);
				return out && nearer;
			});

			process.stdout.write(JSON.stringify({ spare: TownScene.SPARE, customers: TownScene.getBlock("customers"), bank: TownScene.getBlock("bank"), other: TownScene.getBlock("other"), outside }));
		');

		$this->assertEquals('#8d9499', $block['spare'], 'le gris de la maquette');
		$this->assertEquals([12, 10, 7], $block['customers'], 'un lieu est un bloc de 12 × 10 × 7 m avant son échelle');
		$this->assertEquals([[4, 3, 3], [4, 3, 3]], [$block['bank'], $block['other']], 'la banque et la malle, un bloc de 4 × 3 × 3 m');
		$this->assertTrue($block['outside'], 'les pièces s\'arrêtent hors du bloc à l\'échelle, du côté du cochon');

	}

	/**
	 * Dans une image, les plaques grandissent et s'effacent sous les bandeaux avant que les étiquettes se posent, les bulles
	 * s'écrivent avant elles pour se mesurer avec elles et se posent après, hors des étiquettes, de la page et des plaques.
	 * L'étoile suit le nom montré du lieu choisi, et les nuages reviennent sur la caméra de cette image.
	 */
	public function testFramePlacesBubblesAfterLabels(): void {

		$frame = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {}, documentElement: { lang: "fr" } };
			// Le tas et l étal suivent l horloge de celui qui charge (`TownScene.showHarvest()`) : son rôle suffit, sans ses gens
			const { TownScene, TownLedger, TownVehicles } = new Function("document", "TownPeople", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townLedger.js').', "utf8") + "; return { TownScene, TownLedger, TownVehicles };")(document, { LOADER: "loader" });

			const calls = [];
			const still = { update() {}, updateIdle() {}, updateJuggle() {}, updateWave() {}, updateJolt() {}, updateLeap() {}, render() {}, bringBack() {}, getSize: () => ({ width: 400, height: 300 }), getDistance: () => 600 };
			// Un camion qui ne sort pas : le rideau du dépôt reste levé
			const parked = { ...still, vehicles: { [TownVehicles.UNLOAD]: { path: { length: 0 }, trips: [] } } };
			const [label, name, bubble, overlay, plate, pig, table] = ["étiquette", "nom", "bulle", "fiche", "plaque", "cochon", "table"];

			const scene = Object.assign(Object.create(TownScene.prototype), {
				played: { watch() {}, tick() {}, at: (key, time) => time, getRising: () => Infinity },
				hoverPoint: null, hovered: null, address: { measure: false, wait: 0 },
				scene: { fog: { near: 0, far: 0 } },
				tags: [{ label: name, drawn: "montré" }], starLabel: name,
				time: 0, flows: { netAt: () => 0 }, ledger: new TownLedger({}, {}, TownScene.MONTH, 3), playing: false, closes: false, headSeason: null, field: null, month: 0, spreadAt: null, keepResultRoom() {}, followCamera() {}, showConvoys() {},
				growPlates: () => calls.push("plaques"), hidePlatesUnderBands: () => calls.push("effacées"),
				bubbles: { write: () => calls.push("écrites"), update: (camera, size, boxes) => { calls.push(["posées", boxes]); return [bubble]; } },
				spread: () => { calls.push("étiquettes"); return [label]; },
				star: { update: (camera, size, chosen, drawn) => calls.push(["étoile", chosen, drawn]) },
				season: { ...still, bringBack: () => calls.push("nuages") },
				overlays: [overlay], getPlateBoxes: () => [plate], guardedBoxes: [table], pileTags: [], getScreenBox: corners => corners, monthsRow: { style: { setProperty() {} } },
				treasury: { months: 3, duration: 3 * TownScene.MONTH, balanceAt: () => 0, levelAt: () => 0 }, result: { resultAt: () => 0 },
				pig: { ...still, getBuilding: () => ({ corners: pig }) }, wind: still, coins: still, curve: still, quay: still, treasuryCurve: { ...still, followed: null }, stall: still, harvest: { update() {} }, gates: [], vehicles: parked, people: still, animals: still, balloon: still, lightning: still, veil: null, controls: { ...still, getDistance: () => 800 }, renderer: still, labels: still, decor: still, trees: still, places: { ...still, find: () => undefined }, loaded: true,
				format: new Intl.NumberFormat("fr", { style: "currency", currency: "EUR" }),
				signed: new Intl.NumberFormat("fr", { style: "currency", currency: "EUR", signDisplay: "exceptZero" })
			});

			scene.frame(0);

			process.stdout.write(JSON.stringify({ calls }));
		');

		$this->assertEquals([
			'plaques',
			'effacées',
			'écrites',
			'étiquettes',
			['posées', ['étiquette', 'fiche', 'plaque', 'cochon', 'table']],
			['étoile', 'nom', 'montré'],
			'nuages'
		], $frame['calls'] ?? NULL, 'les plaques grandissent puis s\'effacent sous les bandeaux, les bulles s\'écrivent, les étiquettes se posent, puis les bulles hors d\'elles, du cochon et de ce que la scène protège, l\'étoile, puis le retour des nuages, avant le rendu');

	}

	/**
	 * Un clic dans la scène : le rayon traverse ce qui ne se voit pas, un mois que l'instant n'a pas atteint ou la part du
	 * ruban au-delà de sa tête, et s'arrête au premier objet montré. Un mois du résultat ouvre sa fiche sans arrêter la
	 * scène, seul le sud l'arrête (Click). À la fin d'un mois, l'étiquette d'un lieu dit son montant, vert ou rouge selon
	 * ce qu'il a rendu ou pris, celle des associés le solde de leur compte courant, et une pile n'a sa première pièce qu'au
	 * premier flux de son lieu.
	 */
	public function testClickOnAMonthOfTheResultOpensItsSheet(): void {

		$click = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {}, documentElement: { lang: "fr" } };
			// Le tas et l étal suivent l horloge de celui qui charge (`TownScene.showHarvest()`) : son rôle suffit, sans ses gens
			const { TownScene, TownFlows, TownPlaces, TownResultCurve, TownLedger, TownVehicles } = new Function("document", "TownPeople", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townLedger.js').', "utf8") + "; return { TownScene, TownFlows, TownPlaces, TownResultCurve, TownLedger, TownVehicles };")(document, { LOADER: "loader" });

			const plain = text => text.replace(/[  ]/g, " ").replace("−", "-");
			const group = { userData: {}, parent: null };
			const mesh = (month, visible, cut, z) => ({ object: { visible, userData: { place: TownScene.RESULT, month, ...(cut ? { cut: true } : {}) }, parent: group }, point: { z } });

			const pick = hits => {

				const calls = [];
				const scene = Object.assign(Object.create(TownScene.prototype), {
					tags: [],
					renderer: { domElement: { getBoundingClientRect: () => ({ left: 0, top: 0, width: 400, height: 300 }) } },
					picked: { set() {} }, camera: {}, address: TownScene.getAddress("", 0),
					// Les arbres et les gestes ne donnent aucune liste à viser : seules les cibles à clé reçoivent les objets touchés
					raycaster: { setFromCamera() {}, intersectObjects: list => (list.length === 0) ? [] : hits },
					pig: { root: group }, places: { targets: group, has: () => false }, quay: { targets: group }, treasuryCurve: { targets: group, isHidden: () => false, getLowestTargets: () => [] }, coins: { getTargets: () => [] }, stall: { getTargets: () => [] }, animals: { getTargets: () => [] }, season: { getTargets: () => [] }, balloon: { getTargets: () => [], rewind() {} },
					decor: { getTargets: () => [], touch() {} }, trees: { getTargets: () => [], getScreens: () => [] }, people: { getTargets: () => [], getPresident: () => [], getBarrows: () => [] }, vehicles: { getTargets: () => [] }, field: null, trailers: [], convoys: { root: group }, stock: null,
					// Un mois du résultat a sa fiche : Sheet tient lesquels
					sheets: { has: key => key?.startsWith(TownScene.RESULT +":") ?? false },
					curve: Object.assign(Object.create(TownResultCurve.prototype), { targets: group, head: 10 }),
					play(playing) { calls.push(["play", playing]); },
					showPlace(place) { calls.push(["showPlace", place]); }
				});

				scene.pick({ clientX: 10, clientY: 10 });

				return calls;

			};

			// Un compte courant ouvert à 800 €, et l État qui rend de la TVA puis en prend plus
			const flows = new TownFlows({
				associates: [{ account: "45500000", label: "", in: [5000, 0, 0], out: [0, 6200.4, 0] }],
				customers: [{ account: "70100000", label: "", in: [0, 0, 0], out: [300, 0, 0] }],
				state: [{ account: "44567000", label: "", in: [400, 0, 0], out: [0, 900, 0] }]
			}, { monthLength: TownScene.MONTH, months: 3, coin: 100 }, { 455: { opening: 800, months: [0, 0, 0] } });

			// Pas de capital, la ligne de complément des associés reste vide
			const ledger = new TownLedger({}, { 101: { opening: 0, months: [0, 0, 0] } }, TownScene.MONTH, 3);

			const read = time => {

				const still = { update() {}, updateIdle() {}, updateJuggle() {}, updateWave() {}, updateJolt() {}, updateLeap() {}, render() {}, bringBack() {}, getSize: () => ({ width: 400, height: 300 }), getDistance: () => 600 };
				// Un camion qui ne sort pas : le rideau du dépôt reste levé
				const parked = { ...still, vehicles: { [TownVehicles.UNLOAD]: { path: { length: 0 }, trips: [] } } };

				// Une image entière, scène arrêtée : seuls les lieux et les flux sont ceux du produit
				const scene = Object.assign(Object.create(TownScene.prototype), {
					played: { watch() {}, tick() {}, at: (key, time) => time, getRising: () => Infinity },
					hoverPoint: null, hovered: null, address: { measure: false, wait: 0 },
					scene: { fog: {} },
					tags: [],
					time, flows, ledger, playing: false, closes: false, headSeason: null, field: null, month: Math.floor(time / TownScene.MONTH), spreadAt: null, keepResultRoom() {}, followCamera() {}, showConvoys() {}, spread: () => [], growPlates() {}, hidePlatesUnderBands() {}, bubbles: { write() {}, update: () => [] }, star: { update() {} }, overlays: [], getBubbleBoxes: () => [], monthsRow: { style: { setProperty() {} } },
					treasury: { months: 3, duration: 3 * TownScene.MONTH, balanceAt: () => 0, levelAt: () => 0 }, result: { resultAt: () => 0 },
					pig: still, wind: still, coins: still, curve: still, quay: still, treasuryCurve: { ...still, followed: null }, stall: still, harvest: { update() {} }, gates: [], vehicles: parked, people: still, season: still, animals: still, balloon: still, lightning: still, veil: null, controls: still, renderer: still, labels: still, decor: still, trees: still, loaded: true,
					format: new Intl.NumberFormat("fr", { style: "currency", currency: "EUR", maximumFractionDigits: 0 }),
					signed: new Intl.NumberFormat("fr", { style: "currency", currency: "EUR", maximumFractionDigits: 0, signDisplay: "exceptZero" }),
					texts: { associates: { owed: "dû {value}", owing: "doivent {value}" } }
				});

				// Le sens se lit sur les deux classes de couleur : 1 en vert, −1 en rouge
				const element = () => ({ firstChild: { textContent: "" }, lastChild: { textContent: "" }, sense: 0, classList: { toggle(name, on) { if(on) { this.owner.sense = (name === "town-scene-negative") ? -1 : 1; } else if(this.owner.sense === ((name === "town-scene-negative") ? -1 : 1)) { this.owner.sense = 0; } } } });
				const owned = () => { const node = element(); node.classList.owner = node; return node; };
				const entry = name => { const node = owned(); return { element: node, nodes: { name: node.firstChild, amount: node.lastChild, complement: null }, name, pivot: null, amount: null, sense: 0, title: null, complement: null }; };
				scene.places = Object.assign(Object.create(TownPlaces.prototype), { places: { associates: entry("Les associés"), customers: entry("Les ventes"), state: entry("L État") } });

				// La première pièce d une pile se lit sur les flux du lieu
				let coins = null;
				scene.coins = { update(time, pig, isShown) { coins = ["associates", "customers", "state"].map(isShown); }, updateLeap() {} };

				scene.frame(0);

				return { coins, ...Object.fromEntries(Object.entries(scene.places.places).map(([place, { element }]) => [place, [element.firstChild.textContent, plain(element.lastChild.textContent), element.sense]])) };

			};

			process.stdout.write(JSON.stringify({
				// Un mois non atteint, puis le ruban au-delà de sa tête, puis le volume du troisième mois
				shown: pick([mesh(5, false, false, 0), mesh(4, true, true, 11), mesh(2, true, false, 0)]),
				ribbon: pick([mesh(1, true, true, 9)]),
				nothing: pick([mesh(5, false, false, 0), mesh(4, true, true, 11)]),
				labels: [0, TownScene.MONTH - TownFlows.STOP, 2 * TownScene.MONTH - TownFlows.STOP].map(read)
			}));
		');

		$this->assertEquals([['showPlace', 'result:2']], $click['shown'], 'le premier objet montré est le bon : la fiche du résultat de son mois s\'ouvre, et la scène continue');
		$this->assertEquals([['showPlace', 'result:1']], $click['ribbon'], 'le ruban en deçà de sa tête se clique');
		$this->assertEquals([['showPlace', NULL]], $click['nothing'], 'un clic qui ne touche que du caché n\'ouvre rien, et ferme la fiche ouverte');

		$this->assertEquals(['Les associés', 'dû 800 €', 0], $click['labels'][0]['associates'], 'au premier jour, les associés disent le solde d\'ouverture de leur compte courant, sans couleur');
		$this->assertEquals(['Les associés', 'dû 5 800 €', -1], $click['labels'][1]['associates'], 'un apport fait monter la dette, en rouge');
		$this->assertEquals(['Les associés', 'doivent 400 €', 1], $click['labels'][2]['associates'], 'un remboursement qui passe la dette la retourne, en vert et sans signe');
		$this->assertEquals(['Les ventes', '-300 €', -1], $click['labels'][1]['customers'], 'un lieu qui a pris à la trésorerie garde son nom, son signe et son rouge');
		$this->assertEquals(['L État', '+400 €', 1], $click['labels'][1]['state'], 'l\'État qui rend est vert, avec son signe');
		$this->assertEquals(['L État', '-500 €', -1], $click['labels'][2]['state'], 'l\'État qui a pris plus qu\'il n\'a rendu est rouge');
		$this->assertEquals([FALSE, FALSE, FALSE], $click['labels'][0]['coins'], 'aucune pile n\'a de pièce avant le premier flux, même quand l\'étiquette des associés dit une dette');
		$this->assertEquals([TRUE, TRUE, TRUE], $click['labels'][1]['coins'], 'chaque lieu qui a fait entrer ou sortir de l\'argent a sa première pièce');

	}

	/**
	 * La courbe du résultat : au dernier instant de chaque mois, son étiquette dit la ligne « À la fin du mois » de sa
	 * fiche, et au premier la ligne « À la fin du mois précédent ». Le ruban se coupe où le résultat passe par zéro.
	 */
	public function testResultCurveShowsItsSheetAtBothEndsOfEveryMonth(): void {

		$result = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene, TownFlows, TownResult, TownResultCurve } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene, TownFlows, TownResult, TownResultCurve };")(document);

			const result = new TownResult({ income: [1000, 0, 12.5, 300.1], expense: [400, 900, 0, 0.2] }, TownScene.MONTH);
			const amount = TownScene.prototype.amount;

			process.stdout.write(JSON.stringify({
				months: [0, 1, 2, 3].map(month => {
					const sheet = result.month(month);
					return {
						sheet,
						first: result.resultAt(month * TownScene.MONTH),
						last: amount(result.resultAt((month + 1) * TownScene.MONTH - TownFlows.STOP)),
						after: amount(sheet.after)
					};
				}),
				half: result.resultAt(TownScene.MONTH / 2),
				cents: [new TownResult({ income: [.7], expense: [.2] }, TownScene.MONTH)].map(small => [amount(small.month(0).result), amount(small.month(0).after), amount(small.resultAt(TownScene.MONTH - TownFlows.STOP))])[0],
				large: [50000.5, 250000.5, 4999999.5].map(income => {
					const big = new TownResult({ income: [income, 0], expense: [0, 7] }, TownScene.MONTH);
					return [amount(big.resultAt(TownScene.MONTH - TownFlows.STOP)), amount(income), amount(big.resultAt(2 * TownScene.MONTH - TownFlows.STOP)), amount(income - 7)];
				}),
				lastDay: result.lastDay,
				cut: TownResultCurve.cut(result, 0, 10),
				// 600 au bout de l\'exercice, dont 500 de charges écrites au dernier jour : 1 100 avant elles
				closed: TownResultCurve.cut(new TownResult({ income: [1000], expense: [400], lastDay: [{ class: "68", label: "", debit: 500, credit: 0 }] }, TownScene.MONTH), 0, 10)
			}));
		');

		$this->assertEquals(['income' => 1000, 'expense' => 400, 'result' => 600, 'before' => 0, 'after' => 600], $result['months'][0]['sheet'], 'la fiche du premier mois');
		$this->assertEquals(['income' => 0, 'expense' => 900, 'result' => -900, 'before' => 600, 'after' => -300], $result['months'][1]['sheet'], 'un mois de perte, et le cumul passe sous zéro');
		$this->assertEquals(-287.5, $result['months'][2]['sheet']['after'], 'le cumul se tient au centime');

		foreach($result['months'] as $month => $values) {
			$this->assertEquals($values['sheet']['before'], $values['first'], 'au premier instant du mois '.($month + 1).', la courbe porte « À la fin du mois précédent »');
			$this->assertEquals($values['after'], $values['last'], 'au dernier instant du mois '.($month + 1).', son étiquette dit « À la fin du mois »');
		}

		$this->assertEquals(300, $result['half'], 'au milieu du premier mois, la moitié de son résultat');
		$this->assertEquals([1, 1, 1], $result['cents'], '0,70 € de produits et 0,20 € de charges font 1 € au résultat du mois, à son cumul et sur l\'étiquette de la courbe');

		foreach($result['large'] as [$label, $sheet, $labelNext, $sheetNext]) {
			$this->assertEquals($sheet, $label, 'un grand résultat ne sépare pas l\'étiquette de sa fiche d\'un euro');
			$this->assertEquals($sheetNext, $labelNext, 'ni au mois suivant');
		}
		$this->assertEquals(NULL, $result['lastDay'], 'un exercice ouvert n\'a pas de dernier jour');

		// De 600 à -300 au deuxième mois, long de 10 m : le zéro tombe aux deux tiers. Le quatrième repasse au-dessus
		$this->assertEquals(6, count($result['cut']), 'quatre mois, dont deux coupés en deux');
		$this->assertEquals([10.0, 16.67, 600.0, 0.0, 1.0, FALSE], array_map(fn($value) => is_bool($value) ? $value : round($value, 2), $result['cut'][1]), 'le tronçon au-dessus de zéro');
		$this->assertEquals([16.67, 20.0, 0.0, -300.0, 1.0, FALSE], array_map(fn($value) => is_bool($value) ? $value : round($value, 2), $result['cut'][2]), 'puis celui d\'en dessous, du même mois');

		$this->assertEquals([[0, 10, 0, 1100, 0, FALSE], [10, 17, 1100, 600, 0, TRUE]], $result['closed'], 'un exercice clos mène son dernier mois au résultat d\'avant le dernier jour, puis sa clôture, longue de 7 m, au résultat de l\'exercice');

	}

	/**
	 * Les volumes de la courbe, sous un three de façade : un mois que l'instant n'a pas atteint ne montre rien, le mois en
	 * cours grandit, et sur un exercice clos la part du dernier jour coiffe le dernier mois d'un volume pâle. Un dernier
	 * mois aux produits négatifs ne montre aucun volume, à aucun instant.
	 */
	public function testResultCurveGrowsItsBarsWithTheMonth(): void {

		$curves = $this->node('
			const { readFileSync } = require("node:fs");

			const node = () => ({ className: "", textContent: "", innerHTML: "", firstChild: {}, lastChild: {}, classList: { toggle() {} } });
			const document = { addEventListener() {}, createElement: node };
			const { TownScene, TownFlows, TownResult, TownResultCurve } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene, TownFlows, TownResult, TownResultCurve };")(document);

			const vector = () => ({ x: 0, y: 0, z: 0, set(x, y, z) { Object.assign(this, { x, y, z }); } });
			const geometry = class { translate() { return this; } rotateY() { return this; } };

			const THREE = {
				Group: class { add() {} },
				Mesh: class { constructor() { this.position = vector(); this.scale = vector(); this.visible = true; this.userData = {}; } },
				BoxGeometry: geometry, ExtrudeGeometry: geometry,
				Shape: class { moveTo() {} lineTo() {} },
				Plane: class { constructor() { this.constant = 0; } },
				Vector3: class {}
			};

			const addons = { CSS2DObject: class { constructor() { this.position = vector(); } } };

			const read = (income, expense, lastDay, time, closing = 0) => {

				const curve = new TownResultCurve(THREE, addons, () => ({}), new TownResult({ income, expense, lastDay }, TownScene.MONTH), "Résultat");
				curve.update(time, "", false, closing);

				const height = mesh => mesh.visible ? Math.round(mesh.scale.y * curve.perMetre * 100) / 100 : 0;

				return {
					bars: curve.bars.map(bars => bars.map(height)),
					lastDay: curve.lastDay.bars.map(height),
					base: curve.lastDay.bars.map(mesh => Math.round(mesh.position.y * curve.perMetre * 100) / 100),
					head: curve.head
				};

			};

			const lastDay = [{ class: "68", label: "", debit: 500, credit: 0 }, { class: "70", label: "", debit: 0, credit: 250 }];
			const end = 2 * TownScene.MONTH - TownFlows.STOP;

			process.stdout.write(JSON.stringify({
				start: read([1000, 600], [400, 1500], lastDay, 0),
				middle: read([1000, 600], [400, 1500], lastDay, 1.5 * TownScene.MONTH),
				end: read([1000, 600], [400, 1500], lastDay, end),
				closing: read([1000, 600], [400, 1500], lastDay, end, .5),
				closed: read([1000, 600], [400, 1500], lastDay, end, 1),
				negative: [[0, 0], [1.5 * TownScene.MONTH, 0], [end, 1]].map(([time, closing]) => read([1000, -200], [400, 1500], lastDay, time, closing))
			}));
		');

		$this->assertEquals([[0, 0], [0, 0]], $curves['start']['bars'], 'au premier instant, aucun volume');
		$this->assertEquals([0, 0], $curves['start']['lastDay'], 'ni teinte pâle');

		// Le dernier mois pousse vers sa part d'avant le dernier jour : 600 - 250 et 1 500 - 500
		$this->assertEquals([[1000, 400], [175, 500]], $curves['middle']['bars'], 'au milieu du dernier mois, le premier est entier et le second à moitié de sa part d\'avant le dernier jour');
		$this->assertEquals([0, 0], $curves['middle']['lastDay'], 'la part du dernier jour ne se montre pas avant la clôture');

		$this->assertEquals([[1000, 400], [350, 1000]], $curves['end']['bars'], 'à la fin de l\'année, le dernier mois s\'arrête à sa part d\'avant le dernier jour');
		$this->assertEquals([0, 0], $curves['end']['lastDay'], 'sans la part du dernier jour, que la clôture fait pousser');
		// Deux mois de 9,6 m depuis le nord du socle, à -58
		$this->assertEquals(-38.8, round($curves['end']['head'], 3), 'et la tête du ruban est au bout du dernier mois');

		$this->assertEquals([125, 250], $curves['closing']['lastDay'], 'à mi-clôture, la part du dernier jour est à moitié');
		$this->assertEquals([[1000, 400], [350, 1000]], $curves['closed']['bars'], 'la clôture ne touche pas aux volumes du mois');
		$this->assertEquals([250, 500], $curves['closed']['lastDay'], 'au bout de la clôture, la part du dernier jour coiffe le dernier mois');
		$this->assertEquals([350, 1000], $curves['closed']['base'], 'posée sur lui');
		$this->assertEquals(round(-38.8 + 7 / 2, 3), round($curves['closing']['head'], 3), 'la tête du ruban avance pendant la clôture');
		$this->assertEquals(round(-38.8 + 7, 3), round($curves['closed']['head'], 3), 'jusqu\'à 7 m après le dernier mois');

		foreach($curves['negative'] as $instant => $curve) {
			$this->assertEquals(0, $curve['bars'][1][0], 'des produits négatifs au dernier mois ne montrent aucun volume, instant '.$instant);
			$this->assertEquals(0, $curve['lastDay'][0], 'ni volume pâle, instant '.$instant);
		}

	}

	/**
	 * Un convoi se pose sur le dessus du volume de son mois (`TownResultCurve.getBarTop()`), à la hauteur que montre
	 * l'instant : les produits pour la quote-part, les charges pour l'usure, et au dernier mois d'un exercice clos le
	 * dessus de la teinte pâle, qui pousse pendant la clôture.
	 */
	public function testConvoyLandsOnTheTopOfTheBarOfItsMonth(): void {

		$tops = $this->node('
			const { readFileSync } = require("node:fs");

			const node = () => ({ className: "", textContent: "", innerHTML: "", firstChild: {}, lastChild: {}, classList: { toggle() {} } });
			const document = { addEventListener() {}, createElement: node };
			const { TownScene, TownFlows, TownResult, TownResultCurve } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene, TownFlows, TownResult, TownResultCurve };")(document);

			const vector = () => ({ x: 0, y: 0, z: 0, set(x, y, z) { Object.assign(this, { x, y, z }); return this; } });
			const geometry = class { translate() { return this; } rotateY() { return this; } };

			const THREE = {
				Group: class { add() {} localToWorld(point) { return point; } },
				Mesh: class { constructor() { this.position = vector(); this.scale = vector(); this.visible = true; this.userData = {}; } },
				BoxGeometry: geometry, ExtrudeGeometry: geometry,
				Shape: class { moveTo() {} lineTo() {} },
				Plane: class { constructor() { this.constant = 0; } },
				Vector3: class {}
			};

			const addons = { CSS2DObject: class { constructor() { this.position = vector(); } } };

			const lastDay = [{ class: "68", label: "", debit: 500, credit: 0 }];
			const curve = new TownResultCurve(THREE, addons, () => ({}), new TownResult({ income: [1000, 600], expense: [400, 1500], lastDay }, TownScene.MONTH), "Résultat");
			const end = 2 * TownScene.MONTH - TownFlows.STOP;

			const top = (time, closing, month, sign) => {
				curve.update(time, "", false, closing);
				const point = curve.getBarTop(month, sign, vector());
				return Math.round(point.y * curve.perMetre * 100) / 100;
			};

			process.stdout.write(JSON.stringify({
				income: top(.5 * TownScene.MONTH, 0, 0, 1),
				expense: top(.5 * TownScene.MONTH, 0, 0, -1),
				unreached: top(.5 * TownScene.MONTH, 0, 1, -1),
				before: top(end, 0, 1, -1),
				closing: top(end, .5, 1, -1),
				closed: top(end, 1, 1, -1),
				x: [curve.getBarTop(0, 1, vector()).x, curve.getBarTop(0, -1, vector()).x]
			}));
		');

		$this->assertEquals(500, $tops['income'] ?? NULL, 'au milieu du premier mois, la quote-part se pose sur la moitié de ses produits');
		$this->assertEquals(200, $tops['expense'] ?? NULL, 'l\'usure sur la moitié de ses charges');
		$this->assertEquals(0, $tops['unreached'] ?? NULL, 'sur le socle pour un mois que l\'instant n\'a pas atteint');
		$this->assertEquals(1000, $tops['before'] ?? NULL, 'au soir du dernier jour d\'un exercice clos, sur le dernier mois sans son dernier jour');
		$this->assertEquals(1250, $tops['closing'] ?? NULL, 'à mi-clôture, sur la teinte pâle qui pousse');
		$this->assertEquals(1500, $tops['closed'] ?? NULL, 'au bout de la clôture, sur le mois entier');
		$this->assertTrue(($tops['x'][0] ?? 0) < ($tops['x'][1] ?? 0), 'les produits et les charges ont chacun leur volume');

	}

	/**
	 * L'étiquette d'un convoi suit la première pièce en vol que rend `TownConvoys.getLabels()`, et celle d'un convoi sans
	 * pièce en vol ne cherche aucune place.
	 */
	public function testConvoyLabelFollowsItsFirstFlyingPiece(): void {

		$labels = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {}, createElement: () => ({}) };
			const { TownScene } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + "; return { TownScene };")(document);

			const tag = () => ({ active: true, label: { position: { copy(position) { Object.assign(this, position); return this; } } } });
			const usage = tag();
			const grant = tag();
			const asked = [];

			const scene = Object.assign(Object.create(TownScene.prototype), {
				convoys: { update: (...values) => asked.push(values), getLabels: () => [{ root: "68", position: { x: 1, y: 20, z: -3 } }] },
				convoyTags: new Map([["68", usage], ["747", grant]])
			});

			scene.showConvoys(50, .5);

			process.stdout.write(JSON.stringify({ asked, usage: [usage.active, usage.label.position.y], grant: grant.active }));
		');

		$this->assertEquals([[50, 0.5]], $labels['asked'] ?? NULL, 'les convois volent à l\'instant et à la part de la clôture de l\'image');
		$this->assertEquals([TRUE, 20], $labels['usage'] ?? NULL, 'l\'étiquette de l\'usure se pose sur sa première pièce en vol');
		$this->assertFalse($labels['grant'] ?? TRUE, 'celle de la quote-part, sans pièce en vol, ne cherche aucune place');

	}

	/**
	 * Pendant la clôture, le montant des associés prend sa part des écritures du dernier jour, et sa couleur suit ce
	 * qu'elles font à la dette plutôt que le dernier mouvement d'argent (ETI-90). Une ligne de complément nait sous le
	 * montant sans le déplacer, et se vide sans disparaitre.
	 */
	public function testAssociatesFollowTheLastDayDuringTheClosing(): void {

		$result = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {}, createElement: () => ({ textContent: "" }) };
			const { TownScene, TownFlows, TownPlaces, TownLedger } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townLedger.js').', "utf8") + "; return { TownScene, TownFlows, TownPlaces, TownLedger };")(document);

			const plain = text => text.replace(/[\u00a0\u202f]/g, " ");

			// Un remboursement en février, puis un dernier jour qui crédite le compte courant
			const flows = new TownFlows({ associates: [{ account: "45500000", label: "", in: [0, 0], out: [0, 300] }] }, { monthLength: TownScene.MONTH, months: 2, coin: 100 }, { 455: { opening: 1000, months: [0, 0], lastDay: 2000 } });
			const ledger = new TownLedger({}, { 101: { opening: 0, months: [0, 0] } }, TownScene.MONTH, 2);
			const scene = Object.assign(Object.create(TownScene.prototype), {
				flows, ledger,
				format: new Intl.NumberFormat("fr", { style: "currency", currency: "EUR", maximumFractionDigits: 0 }),
				texts: { associates: { owed: "dû {value}", owing: "doivent {value}" } }
			});

			const read = closing => {
				const [amount, sense] = scene.readPlace("associates", 2 * TownScene.MONTH - TownFlows.STOP, closing);
				return [plain(amount), sense];
			};

			const element = { children: [{ textContent: "" }, { textContent: "" }], classList: { toggle() {} }, append(child) { this.children.push(child); } };
			const places = Object.assign(Object.create(TownPlaces.prototype), { places: {
				associates: { element, nodes: { name: element.children[0], amount: element.children[1], complement: null }, name: "Les associés", pivot: null, amount: null, sense: 0, title: null, complement: null }
			} });

			const lines = (amount, complement) => {
				places.update(() => [amount, 0, null, complement]);
				return element.children.map(child => child.textContent);
			};

			process.stdout.write(JSON.stringify({
				before: read(0),
				half: read(.5),
				done: read(1),
				lines: [lines("dû 1 €", null), lines("dû 2 €", "200 € de capital"), lines("dû 3 €", null)]
			}));
		');

		$this->assertEquals(['dû 700 €', 1], $result['before'], 'à la fin de l\'année, le remboursement de février fait baisser la dette, en vert');
		$this->assertEquals(['dû 1 700 €', -1], $result['half'], 'à mi-clôture, la moitié du dernier jour, et la dette qui monte en rouge');
		$this->assertEquals(['dû 2 700 €', -1], $result['done'], 'à la fin de la clôture, tout le dernier jour');
		$this->assertEquals(['Les associés', 'dû 1 €'], $result['lines'][0], 'sans complément, aucune case de plus');
		$this->assertEquals(['Les associés', 'dû 2 €', '200 € de capital'], $result['lines'][1], 'le complément nait sous le montant, qui garde sa case');
		$this->assertEquals(['Les associés', 'dû 3 €', ''], $result['lines'][2], 'un complément qui se tait vide sa case sans la retirer');

	}

	/**
	 * Un net qui finit le mois à cinquante centimes s'écrit du même montant sur l'étiquette, lue au dernier instant du
	 * mois, et sur la ligne « À la fin du mois » de la fiche.
	 */
	public function testLabelAndSheetRoundAHalfEuroAlike(): void {

		$amounts = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene, TownFlows, TownTreasury } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene, TownFlows, TownTreasury };")(document);

			const flows = new TownFlows({ other: [{ account: "16400000", label: "", in: [12.5, 0], out: [0, 0] }] }, { monthLength: TownScene.MONTH, months: 2, coin: 100 });
			const amount = TownScene.prototype.amount;

			process.stdout.write(JSON.stringify({
				label: amount(flows.netAt("other", TownScene.MONTH - TownFlows.STOP)),
				sheet: amount(flows.month("other", 0).net.after),
				large: [50000.5, 250000.5, 4999999.5].map(net => {
					const big = new TownFlows({ other: [{ account: "16400000", label: "", in: [net, 0], out: [0, 0] }] }, { monthLength: TownScene.MONTH, months: 2, coin: 100 });
					return [amount(big.netAt("other", TownScene.MONTH - TownFlows.STOP)), amount(big.month("other", 0).net.after)];
				}),
				pig: [12.5, 50000.5, 250000.5, 4999999.5].map(balance => {
					// Deux soldes différents : un solde lu au mauvais mois se verrait
					const treasury = new TownTreasury({ opening: 0, in: [balance, 0], out: [0, 7], balance: [balance, balance - 7], lowest: { balance: 0 } }, TownScene.MONTH, 100);
					return [amount(treasury.balanceAt(TownScene.MONTH - TownFlows.STOP)), amount(balance), amount(treasury.balanceAt(2 * TownScene.MONTH - TownFlows.STOP)), amount(balance - 7)];
				})
			}));
		');

		$this->assertEquals(13, $amounts['sheet']);
		$this->assertEquals($amounts['sheet'], $amounts['label'], 'l\'étiquette au dernier instant du mois dit le montant de la fiche');

		foreach($amounts['large'] as [$label, $sheet]) {
			$this->assertEquals($sheet, $label, 'un grand mouvement ne les sépare pas d\'un euro');
		}

		foreach($amounts['pig'] as [$label, $sheet, $labelNext, $sheetNext]) {
			$this->assertEquals($sheet, $label, 'le cochon au dernier instant du mois dit le solde de fin de mois de sa fiche');
			$this->assertEquals($sheetNext, $labelNext, 'et celui du mois suivant au sien');
		}

	}

	/**
	 * Les noms et les signes de la scène, chacun à la place que lui donne le produit : le nom du cochon contre sa croupe, sur
	 * les axes de la scène quel que soit son quart de tour ; la pastille de la trésorerie à la tête du ruban, seule à pouvoir
	 * couvrir son titre ; un bâtiment qui garde sa moitié basse de tout nom, le sien compris ; le moins typographique, et le
	 * nom d'une famille sur des lignes de dix signes au plus.
	 */
	public function testNamesAndSignsTakeTheirPlaces(): void {

		$read = $this->node('
			const directory = '.json_encode(LIME_DIRECTORY).';

			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {

				const { readFileSync } = await import("node:fs");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");

				const element = () => ({ className: "", innerHTML: "", firstChild: {}, lastChild: {}, classList: { toggle() {} } });
				const document = { addEventListener() {}, createElement: element, documentElement: { lang: "fr" } };
				const { TownScene, TownPlaces, TownPiggyBank, TownQuay, TownTreasuryCurve } = new Function("document", readFileSync(directory + "/framework/util/static/js/number.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/town.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townVehicles.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townCurves.js", "utf8") + "; return { TownScene, TownPlaces, TownPiggyBank, TownQuay, TownTreasuryCurve };")(document);

				// Le cochon au plein, tourné comme dans la scène, à l\'arrêt : ni souffle ni secousse
				const addons = { CSS2DObject: class extends THREE.Object3D {} };
				const pig = new TownPiggyBank(THREE, addons, { anchors: {}, pivots: { girouette: [0, 0, 0] }, parts: [], h: 11, d: 10 }, [[-5, 0, -5], [5, 11, 5]], () => null, "La trésorerie", false);
				pig.root.rotation.y = TownScene.PIG_TURN;
				pig.update(1, 0, 0);

				// La tête du ruban à la fin de juin
				const ribbon = { months: 12, monthLength: TownScene.MONTH, step: TownTreasuryCurve.STEP, ribbon: 100, plane: {}, getTop: () => 4, balanceAt: () => 0, label: new THREE.Object3D(), element: element(), flag: { scale: { setScalar() {} } }, lowest: 0, lowestParts: [], moving: false, amount: null, follows: new Map(), followed: null, chosenAt: 0, treasuryRibbon: { scale: {} } };
				TownTreasuryCurve.prototype.update.call(ribbon, 6 * TownScene.MONTH - .01, "1 234 €", false);

				// Un bâtiment de 10 m de haut
				const label = { name: "customers" };
				const buildings = TownPlaces.prototype.getBuildings.call({ places: { customers: { label, at: [0, 0], height: 10, radius: 5 } } });
				const scene = Object.assign(Object.create(TownScene.prototype), {
					pig: { getBuilding: () => ({ label: null, corners: [] }) },
					places: { getBuildings: () => buildings },
					getScreenBox: corners => (corners.length === 0) ? null : { top: Math.max(...corners.map(([x, y]) => y)) }
				});

				// Le titre du ruban et une plaque de mois, toutes deux lisibles
				const plate = () => ({ sprite: { visible: true, getWorldPosition: target => target, layers: { set() {}, isEnabled: () => true } }, getCorners: () => [] });
				const [title, month] = [plate(), plate()];
				const plates = Object.assign(Object.create(TownScene.prototype), {
					plates: [title, month], stall: { getPlateCorners: () => [] }, treasuryCurve: { getTitlePlate: () => title, label: ribbon.label },
					camera: new THREE.PerspectiveCamera(), plateAxis: new THREE.Vector3(), tagPoint: new THREE.Vector3(), getScreenBox: () => ({ height: 100 }), bands: []
				});

				const name = pig.label.getWorldPosition(new THREE.Vector3()).toArray();

				// Le cochon qui respire, une seconde plus tard
				pig.update(1, 1, 0);

				process.stdout.write(JSON.stringify({
					titled: plates.getPlateBoxes(400, 300).map(box => box.label === ribbon.label),
					pig: name,
					top: Math.max(...pig.getBuilding().corners.map(([x, y]) => y)),
					breath: pig.root.scale.y / pig.root.scale.x,
					pastille: ribbon.label.position.toArray(),
					obstacles: scene.getBuildingBoxes(400, 300).map(box => [box.top, box.owner === label, box.label]),
					signs: [TownScene.getFormat().format(-1234), TownScene.getFormat({ signDisplay: "exceptZero" }).format(-5)],
					family: TownQuay.getLines("Matériel et petit outillage")
				}));

			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		');

		$full = 1.08;

		foreach([-2, 12, -11] as $axis => $value) {
			$this->assertTrue(abs($read['pig'][$axis] - $value * $full) < .001, 'le nom du cochon est contre sa croupe, sur les axes de la scène malgré son quart de tour (axe '.$axis.' à '.$read['pig'][$axis].')');
		}

		$this->assertEquals(round(-52.6 + 9.6 * 6, 2), round($read['pastille'][0], 2), 'la pastille suit la tête du ruban, à la fin de juin');
		$this->assertEquals(100, $read['pastille'][2], 'sur le ruban');
		$this->assertEquals([TRUE, FALSE], $read['titled'], 'elle seule peut couvrir le titre du ruban, qui dit la même chose qu\'elle');
		$this->assertTrue(abs($read['breath'] - 1) > .005, 'une seconde plus tard, le cochon respire');
		$this->assertEquals(round(11 * $full, 6), round($read['top'], 6), 'sa boite suit sa taille, pas sa respiration (mutant : la boite prise de sa racine qui respire)');
		$this->assertEquals([[10, TRUE, NULL]], $read['obstacles'], 'le bâtiment entier arrête tous les noms, le sien compris, qu\'aucun ne peut couvrir (mutant : il porte l\'étiquette de son lieu)');
		$this->assertEquals(["−1\u{A0}234\u{A0}€", "−5\u{A0}€"], $read['signs'], 'un montant négatif porte le moins typographique, signé ou non, et l\'espace insécable entre ses milliers');
		$this->assertEquals(['Matériel', 'et petit', 'outillage'], $read['family'], 'le nom d\'une famille va à la ligne passé dix signes');

	}

	public function testPigShowsTheSheetAtBothEndsOfEveryMonth(): void {

		$this->createBalancedPieces();

		$scene = $this->readScene();

		$this->assertEquals(12, count($scene['months']), 'un mois de scène par mois de l\'exercice');

		foreach($scene['months'] as $month => $values) {
			$this->assertEquals(round($values['start'], 2), round($values['first'], 2), 'au premier instant du mois '.($month + 1).', le cochon porte « Au début du mois »');
			$this->assertEquals(round($values['end'], 2), round($values['last'], 2), 'au dernier instant du mois '.($month + 1).', le cochon porte « À la fin du mois »');
		}

	}

	public function testPlacesExplainTheTreasuryOnBalancedPieces(): void {

		$this->createBalancedPieces();

		$scene = $this->readScene();

		foreach($scene['months'] as $month => $values) {
			$this->assertEquals(round($values['end'] - $scene['opening'], 2), round($values['net'], 2), 'à la fin du mois '.($month + 1).', le net des lieux est l\'écart de la trésorerie avec le début de l\'exercice');
		}

		$this->assertEquals([TRUE], array_values(array_unique(array_column($scene['months'], 'sheets'))), 'la fiche d\'un lieu donne, avant et après le mois, le montant que son étiquette affiche au début et à la fin du mois');
		$this->assertTrue($scene['months'][0]['coins'] > 0, 'les lieux font rouler des pièces le mois où ils bougent');
		$this->assertEquals(0, $scene['months'][1]['coins'], 'et aucune un mois sans mouvement');

	}

	public function testPieceAcrossTwoMonthsLeavesAGapUntilItsSecondLine(): void {

		// La banque le 31 mars, la contrepartie le 1er avril : les lieux sont en retard de 200 à la fin de mars, à jour en avril
		$this->createPiece('2026-03-31', [['512', \journal\Operation::DEBIT, 200.00, NULL], ['701', \journal\Operation::CREDIT, 200.00, '2026-04-01']]);

		$scene = $this->readScene();

		$this->assertEquals(200.00, round($scene['months'][2]['end'] - $scene['opening'] - $scene['months'][2]['net'], 2), 'l\'écart de mars');
		$this->assertEquals(0.0, round($scene['months'][3]['end'] - $scene['opening'] - $scene['months'][3]['net'], 2), 'résorbé en avril');

	}

	public function testUnbalancedPieceLeavesItsGapToTheEnd(): void {

		$this->createPiece('2026-10-10', [['512', \journal\Operation::DEBIT, 100.00, NULL], ['701', \journal\Operation::CREDIT, 90.00, NULL]]);

		$scene = $this->readScene();

		$this->assertEquals(0.0, round($scene['months'][8]['end'] - $scene['opening'] - $scene['months'][8]['net'], 2), 'aucun écart avant la pièce');
		$this->assertEquals(10.00, round($scene['months'][11]['end'] - $scene['opening'] - $scene['months'][11]['net'], 2), 'l\'écart de la pièce reste jusqu\'à la clôture, aucun lieu ne le reçoit');
		$this->assertEquals(FALSE, $scene['other'], 'et « Autres » ne nait pas d\'un reliquat');

	}

	public function testOtherIsAbsentFromAnExerciseThatNeverUsesIt(): void {

		$this->createBalancedPieces();

		$this->assertEquals(FALSE, $this->readScene()['other'], 'aucun compte sans lieu de tout l\'exercice');

	}

	public function testOtherIsThereAllYearOnceUsed(): void {

		$this->createBalancedPieces();

		// Un virement en attente reçu en septembre : « Autres » existe dès janvier, à zéro, et ne nait pas en cours
		// d'année
		$this->createPiece('2026-09-09', [['512', \journal\Operation::DEBIT, 9000.00, NULL], ['471', \journal\Operation::CREDIT, 9000.00, NULL]]);

		$scene = $this->readScene();

		$this->assertEquals(TRUE, $scene['other'], 'un compte sans lieu dans l\'exercice');
		$this->assertEquals(round($scene['months'][11]['end'] - $scene['opening'], 2), round($scene['months'][11]['net'], 2), 'et son montant entre dans le net des lieux');

	}

	/**
	 * Le quai des achats, lu sur la charge d'un exercice : quelles familles ont un tas et dans quel ordre, ce que dit
	 * l'étiquette de chacune aux deux bouts de chaque mois face à sa fiche, combien d'objets porte son tas, et le chemin des
	 * familles au net du lieu des fournisseurs.
	 */
	public function testQuayFollowsTheSheetOfEveryFamily(): void {

		// Des plants avec leur TVA, puis rendus en avril ; de l'énergie sous l'euro, puis un avoir plus gros qu'elle ; un
		// entretien de trente centimes ; une charge de gestion ; un gros achat sans famille propre
		$this->createPiece('2026-01-10', [['512', \journal\Operation::CREDIT, 120.00, NULL], ['60112', \journal\Operation::DEBIT, 100.00, NULL], ['44566', \journal\Operation::DEBIT, 20.00, NULL]]);
		$this->createPiece('2026-02-10', [['512', \journal\Operation::CREDIT, 0.80, NULL], ['60611', \journal\Operation::DEBIT, 0.80, NULL]]);
		$this->createPiece('2026-03-10', [['512', \journal\Operation::CREDIT, 0.30, NULL], ['6155', \journal\Operation::DEBIT, 0.30, NULL]]);
		$this->createPiece('2026-04-10', [['512', \journal\Operation::DEBIT, 100.00, NULL], ['60112', \journal\Operation::CREDIT, 100.00, NULL]]);
		$this->createPiece('2026-05-10', [['512', \journal\Operation::CREDIT, 15.00, NULL], ['651', \journal\Operation::DEBIT, 15.00, NULL]]);
		$this->createPiece('2026-06-10', [['512', \journal\Operation::CREDIT, 2000.00, NULL], ['601', \journal\Operation::DEBIT, 2000.00, NULL]]);
		$this->createPiece('2026-07-10', [['512', \journal\Operation::DEBIT, 5.00, NULL], ['60611', \journal\Operation::CREDIT, 5.00, NULL]]);

		$payload = TownLib::getPayload($this->eStructure, $this->financialYearByYear('2026'));

		$quay = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene, TownTreasury, TownFlows, TownPurchases } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene, TownTreasury, TownFlows, TownPurchases };")(document);

			const payload = '.json_encode($payload).';
			const treasury = new TownTreasury(payload.treasury, TownScene.MONTH, TownScene.COINS_PER_YEAR);
			const flows = new TownFlows(payload.places, treasury);
			const purchases = new TownPurchases(payload.places.suppliers, treasury);
			const amount = TownScene.prototype.amount;

			const first = month => month * TownScene.MONTH;
			const last = month => (month + 1) * TownScene.MONTH - TownFlows.STOP;
			const months = payload.financialYear.months.map((name, month) => month);
			const all = Object.keys(purchases.flows.places);

			process.stdout.write(JSON.stringify({
				coin: treasury.coin,
				families: purchases.families,
				labels: all.every(family => months.every(month => {
					const { before, after } = purchases.month(family, month);
					return amount(purchases.paidAt(family, first(month))) === amount(before) && amount(purchases.paidAt(family, last(month))) === amount(after);
				})),
				amounts: Object.fromEntries(all.map(family => [family, months.map(month => amount(purchases.paidAt(family, last(month))))])),
				counts: Object.fromEntries(all.map(family => [family, months.map(month => purchases.countAt(family, last(month)))])),
				capacities: Object.fromEntries(purchases.families.map(family => [family, purchases.getCapacity(family)])),
				settled: months.every(month => {
					const { total, vat, other } = purchases.summary(month);
					return Math.abs(total + vat + other + flows.netAt("suppliers", last(month))) < .005;
				}),
				summary: purchases.summary(6),
				plants: purchases.month("plants", 3)
			}));
		');

		$this->assertEquals(5, $quay['coin'], 'la valeur d\'une pièce de cet exercice, d\'où le nombre d\'objets');
		$this->assertEquals(['plants', 'energy', 'other'], $quay['families'], 'une famille qui n\'atteint jamais l\'euro n\'a pas de tas, les autres se rangent par montant de fin d\'exercice, « Autres achats » en dernier');
		$this->assertTrue($quay['labels'], 'aux deux bouts de chaque mois, l\'étiquette d\'une famille dit les lignes « À la fin du mois précédent » et « À la fin du mois » de sa fiche');

		$this->assertEquals([100, 100, 100, 0, 0, 0, 0, 0, 0, 0, 0, 0], $quay['amounts']['plants'], 'les plants, réglés en janvier et rendus en avril');
		$this->assertEquals([20, 20, 20, 0, 0, 0, 0, 0, 0, 0, 0, 0], $quay['counts']['plants'], 'un objet par valeur de pièce, et plus aucun à 0 €');
		$this->assertEquals([0, 1, 1, 1, 1, 1, -4, -4, -4, -4, -4, -4], $quay['amounts']['energy'], 'l\'énergie, à quatre-vingts centimes puis sous zéro');
		$this->assertEquals([0, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1], $quay['counts']['energy'], 'un objet dès que l\'étiquette dit 1 €, loin d\'une pièce, et un encore sous zéro');
		$this->assertEquals([0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $quay['counts']['maintenance'], 'aucun objet à 0 €');
		$this->assertEquals(['plants' => 20, 'energy' => 1, 'other' => 400], $quay['capacities'], 'le plus haut de chaque tas');

		$this->assertTrue($quay['settled'], 'à la fin de chaque mois, les familles, la TVA de ces achats et les autres comptes font le net du lieu, vu de la trésorerie');
		$this->assertEquals([['plants', 0], ['energy', -4.2], ['other', 2000]], $quay['summary']['families'], 'la fiche du quai en juillet, famille par famille');
		$this->assertEquals([1996.1, 20, 15], [round($quay['summary']['total'], 2), $quay['summary']['vat'], $quay['summary']['other']], 'puis le total de toutes les familles, entretien compris, la TVA et la charge de gestion');
		$this->assertEquals(['paid' => 0, 'refunded' => 100, 'before' => 100, 'after' => 0], array_diff_key($quay['plants'], ['accounts' => TRUE]), 'la fiche des plants en avril');
		$this->assertEquals([-100], array_column($quay['plants']['accounts'], 'paid'), 'et son compte, rendu');

	}

	/**
	 * Une étiquette de tas dont la place est prise se retire, et revient dès que la vue la lui rend. La place va au plus
	 * gros montant de l'instant montré, et à l'ordre du quai entre deux montants égaux.
	 */
	public function testQuayLabelWhosePlaceIsTakenWithdraws(): void {

		$labels = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene };")(document);

			// L échelle commune des étiquettes du quai a son test (`testQuayLabelsShareOneScale`) : tenue ici à 1, les écarts se
			// lisent en pixels
			TownScene.FAMILY_FLOOR = TownScene.FAMILY_CEILING = 1;
			const labels = { domElement: { style: { setProperty() {} } } };

			// Les coins d\'un volume sont donnés en pixels du canevas, que `tagPoint` projette
			const tagPoint = { set: (x, y) => ({ project: () => ({ x: -1 + x / 200, y: 1 - y / 150 }) }) };

			// Un canevas de 400 × 300 et trois étiquettes de 100 × 40 au-dessus de tas de 20 pixels de large, le premier à 60
			// pixels du bord, à `step` pixels l\'un de l\'autre
			const tags = [0, 1, 2].map(index => {

				const tag = { index, at: 0, pile: { weight: 0, get box() { return [[tag.at - 10, 150, 0], [tag.at + 10, 170, 0]]; } }, width: 100, height: 40, pointX: 0, pointY: 0 };
				tag.label = { visible: true, position: { y: 3 }, center: { set() {} }, getWorldPosition: () => ({ project: () => ({ x: -1 + tag.at / 200, y: 0 }) }) };

				return tag;

			});

			const scene = { pileTags: tags, tagPoint, camera: {}, labels, familyScale: 1, spreadPiles: TownScene.prototype.spreadPiles, getScreenTop: TownScene.prototype.getScreenTop };

			const view = (step, amounts = [300, 200, 100]) => {
				tags.forEach(tag => tag.at = 60 + tag.index * step);
				tags.forEach(tag => tag.pile.weight = amounts[tag.index]);
				const placed = scene.spreadPiles(400, 300, 4, []);
				return { shown: tags.map(tag => tag.label.visible), placed: placed.map(({ width, height }) => [width, height]) };
			};

			process.stdout.write(JSON.stringify({
				far: view(60), touching: view(105), back: view(106),
				empty: view(60, [0, 200, 100]), larger: view(60, [100, 300, 200]), last: view(60, [100, 200, 300]), equal: view(60, [200, 200, 200])
			}));
		');

		$this->assertEquals([TRUE, FALSE, TRUE], $labels['far']['shown'], 'soixante pixels entre deux tas : la deuxième couvrirait la première et se retire, la troisième a sa place');
		$this->assertEquals([[100, 40], [100, 40]], $labels['far']['placed'], 'une étiquette retirée ne prend la place d\'aucune autre, et celles qui restent gardent leur taille');
		$this->assertEquals([TRUE, FALSE, TRUE], $labels['touching']['shown'], 'à un pixel de l\'air des familles, FAMILY_AIR, elle se retire encore');
		$this->assertEquals([TRUE, TRUE, TRUE], $labels['back']['shown'], 'cent pixels de large et six d\'air : toutes reviennent');
		$this->assertEquals([FALSE, TRUE, FALSE], $labels['empty']['shown'], 'une famille qui n\'a encore rien réglé passe après les autres : la deuxième prend la place');
		$this->assertEquals([FALSE, TRUE, FALSE], $labels['larger']['shown'], 'le plus gros montant au milieu du quai : il garde son étiquette, ses deux voisines se retirent');
		$this->assertEquals([TRUE, FALSE, TRUE], $labels['last']['shown'], 'le plus gros montant au bout du quai : la place va à lui, puis à la première, que la deuxième couvrirait');
		$this->assertEquals([TRUE, FALSE, TRUE], $labels['equal']['shown'], 'à montants égaux, l\'ordre du quai départage');

	}

	/**
	 * Aucune étiquette du quai n'est coupée par un bord ni collée à lui : près de lui elle glisse et s'en tient à l'écart
	 * gardé entre deux étiquettes, et elle se retire quand son tas sort du canevas ou qu'elle n'a pas sa hauteur au-dessus
	 * de lui.
	 */
	public function testQuayLabelIsNeverCutByAnEdge(): void {

		$labels = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene };")(document);

			// L échelle commune des étiquettes du quai a son test (`testQuayLabelsShareOneScale`) : tenue ici à 1, les écarts se
			// lisent en pixels
			TownScene.FAMILY_FLOOR = TownScene.FAMILY_CEILING = 1;
			const labels = { domElement: { style: { setProperty() {} } } };

			const tagPoint = { set: (x, y) => ({ project: () => ({ x: -1 + x / 200, y: 1 - y / 150 }) }) };

			// Un canevas de 400 × 300 et une étiquette de 100 × 40 dont le tas, vingt pixels de large, a le milieu de son dessus à
			// (pointX, pointY). `box` donne un autre volume au tas, par deux coins en pixels du canevas
			const view = (pointX, pointY, { width = 100, box = [[pointX - 10, pointY, 0], [pointX + 10, pointY + 20, 0]] } = {}) => {

				let center = null;

				const tag = { label: { visible: true, position: { y: 3 }, center: { set: (x, y) => { center = [Math.round(x * 100) / 100, Math.round(y * 100) / 100]; } }, getWorldPosition: () => ({ project: () => ({ x: -1 + pointX / 200, y: 1 - pointY / 150 }) }) }, pile: { weight: 100, box }, width, height: 40, pointX: 0, pointY: 0 };

				const [placed = null] = TownScene.prototype.spreadPiles.call({ pileTags: [tag], tagPoint, camera: {}, labels, familyScale: 1, getScreenTop: TownScene.prototype.getScreenTop }, 400, 300, 4, []);

				return { shown: tag.label.visible, center, placed };

			};

			process.stdout.write(JSON.stringify({
				middle: view(200, 150), left: view(10, 150), right: view(395, 150),
				outLeft: view(-1, 150), outRight: view(401, 150), outBottom: view(200, 301),
				top: view(200, 48), cutTop: view(200, 47), wide: view(200, 150, { width: 392 }), tooWide: view(200, 150, { width: 393 }), unmeasured: view(200, 150, { width: 0 }),
				deep: view(200, 150, { box: [[170, 120, 0], [230, 180, 0]] })
			}));
		');

		$this->assertEquals(['shown' => TRUE, 'center' => [0.5, 1.1], 'placed' => ['x' => 200, 'y' => 126, 'width' => 100, 'height' => 40, 'scaled' => TRUE]], $labels['middle'], 'au milieu du canevas, centrée sur son tas, son pied à quatre pixels de lui');
		$this->assertEquals(['shown' => TRUE, 'center' => [0.06, 1.1], 'placed' => ['x' => 54, 'y' => 126, 'width' => 100, 'height' => 40, 'scaled' => TRUE]], $labels['left'], 'un tas à dix pixels du bord gauche : elle glisse et s\'arrête à quatre pixels du bord');
		$this->assertEquals(['shown' => TRUE, 'center' => [0.99, 1.1], 'placed' => ['x' => 346, 'y' => 126, 'width' => 100, 'height' => 40, 'scaled' => TRUE]], $labels['right'], 'de même au bord droit');

		foreach(['outLeft' => 'à gauche', 'outRight' => 'à droite', 'outBottom' => 'par le bas'] as $view => $side) {
			$this->assertEquals(['shown' => FALSE, 'center' => NULL, 'placed' => NULL], $labels[$view], 'un tas sorti du canevas '.$side.' : son étiquette se retire et ne prend aucune place');
		}

		$this->assertTrue($labels['top']['shown'], 'quarante pixels de haut, quatre d\'écart au tas et quatre au bord haut : elle tient juste');
		$this->assertTrue($labels['cutTop']['shown'] === FALSE, 'un pixel de moins : elle toucherait le bord haut, elle se retire');
		$this->assertTrue($labels['wide']['shown'], 'une étiquette qui laisse quatre pixels de chaque côté tient');
		$this->assertTrue($labels['tooWide']['shown'] === FALSE, 'un pixel de plus : elle se retire');
		$this->assertEquals(NULL, $labels['unmeasured']['placed'], 'une étiquette qui n\'est pas encore à l\'écran ne prend aucune place');

		$this->assertEquals(['shown' => TRUE, 'center' => [0.5, 1.85], 'placed' => ['x' => 200, 'y' => 96, 'width' => 100, 'height' => 40, 'scaled' => TRUE]], $labels['deep'], 'un tas dont le fond monte à l\'écran plus haut que le milieu de son dessus : elle se pose au-dessus de tout ce qu\'il occupe');

	}

	/**
	 * Un tas du quai montre un objet par pièce que sa famille a réglée, sans plafond de hauteur, comme à la maquette
	 * (`depenses.js`) : l'étiquette suit son dessus, son volume aussi, et le cadrage compte le tas plein.
	 */
	public function testPileShowsEveryObject(): void {

		$piles = $this->node('
			const directory = '.json_encode(LIME_DIRECTORY).';

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {

				const { readFileSync } = await import("node:fs");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");

				const element = () => ({ className: "", set innerHTML(value) {}, firstChild: { textContent: "" }, lastChild: { textContent: "" }, classList: { toggle() {} } });
				const document = { addEventListener() {}, createElement: element };
				const { TownQuay, TownTreasuryCurve } = new Function("document", readFileSync(directory + "/accounting/town/static/js/town.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townVehicles.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townCurves.js", "utf8") + "; return { TownQuay, TownTreasuryCurve };")(document);

				const addons = { CSS2DObject: class extends THREE.Object3D { constructor(element) { super(); this.element = element; this.center = new THREE.Vector2(); } } };
				const purchases = { families: ["plants"], getCapacity: () => 100, countAt: (family, time) => time, paidAt: (family, time) => -time * 10.4 };
				const { line } = TownTreasuryCurve.getLine(null, [0, 0]);
				const quay = new TownQuay(THREE, addons, () => null, () => new THREE.MeshBasicMaterial(), purchases, { plants: "plants" }, line);
				const entry = quay.families.plants;

				const at = count => {
					quay.update(count, () => [count + " objets", false]);
					return { count: entry.meshes[0].count, top: entry.label.position.y, amount: entry.element.lastChild.textContent, weight: entry.weight, bottom: entry.box[0][1], high: entry.box[7][1] };
				};

				process.stdout.write(JSON.stringify({
					height: entry.height, layer: TownQuay.LAYER, capacity: entry.capacity, instances: entry.meshes[0].instanceMatrix.count,
					below: at(6), full: at(100), over: at(130),
					corners: quay.getCorners().pop(), base: TownQuay.getBase(line), air: TownQuay.AIR
				}));

			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		');

		$height = (float)$piles['height'];
		$fixed = fn($value) => round((float)$value, 2);

		$this->assertEquals(100, $piles['capacity'], 'cent pièces réglées par la famille : le tas a cent objets, même hauts de plus de trois mètres');
		$this->assertEquals(100, $piles['instances'], 'chacun a sa place dans le tas');

		$below = $piles['below'];

		$this->assertEquals([6, $fixed(2 * $height), '6 objets', 62, 0.0, $fixed(2 * $height)], [$below['count'], $fixed($below['top']), $below['amount'], $below['weight'], $fixed($below['bottom']), $fixed($below['high'])], 'six objets, deux couches : l\'étiquette suit leur dessus, le volume aussi, et un remboursement compte pour sa taille');
		$this->assertEquals($fixed(25 * $height), $fixed($piles['full']['top']), 'cent objets, vingt-cinq couches : l\'étiquette monte avec le tas');
		$this->assertEquals(100, $piles['full']['count'], 'le tas plein montre chaque objet');
		$this->assertEquals(100, $piles['over']['count'], 'un compte qui passerait ce que la famille a réglé s\'arrête au tas plein');

		[, $east, $north] = $piles['base'];
		$this->assertEquals([$fixed($east), $fixed(25 * $height + $piles['air']), $fixed($north)], array_map($fixed, $piles['corners']), 'le cadrage compte le tas plein et l\'air au-dessus du quai');

	}

	/**
	 * Un tas du quai survolé se voile, comme à la maquette (`depenses.js`, `bilan.js`) : le voile couvre ses objets montrés,
	 * pas la dalle ni l'étiquette, et un tas encore vide ne se voile pas.
	 */
	public function testHoveredPileIsVeiled(): void {

		$veil = $this->node('
			const directory = '.json_encode(LIME_DIRECTORY).';

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {

				const { readFileSync } = await import("node:fs");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");

				const element = () => ({ className: "", set innerHTML(value) {}, firstChild: { textContent: "" }, lastChild: { textContent: "" }, classList: { toggle() {} } });
				const document = { addEventListener() {}, createElement: element };
				const { TownScene, TownQuay, TownTreasuryCurve } = new Function("document", readFileSync(directory + "/accounting/town/static/js/town.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townVehicles.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townCurves.js", "utf8") + "; return { TownScene, TownQuay, TownTreasuryCurve };")(document);

				const addons = { CSS2DObject: class extends THREE.Object3D { constructor(element) { super(); this.element = element; this.center = new THREE.Vector2(); } } };
				const purchases = { families: ["plants", "energy"], getCapacity: () => 20, countAt: (family, time) => (family === "plants") ? time : 0, paidAt: () => 0 };
				const { line } = TownTreasuryCurve.getLine(null, [0, 0]);
				const quay = new TownQuay(THREE, addons, () => null, () => new THREE.MeshBasicMaterial(), purchases, { plants: "plants", energy: "energy" }, line);
				quay.targets.updateMatrixWorld(true);

				const scene = { quay, month: 0, veilBox: new THREE.Box3(), veilPart: new THREE.Box3() };
				const hover = key => {
					const box = TownScene.prototype.getHoverBox.call(scene, { key, month: null, south: false, set: null });
					return (box === null) ? null : [box.min.toArray(), box.max.toArray()].map(point => point.map(value => Math.round(value * 100) / 100));
				};

				quay.update(6, () => ["", false]);

				const plants = quay.families.plants;

				process.stdout.write(JSON.stringify({
					plants: hover(TownQuay.getKey("plants")),
					energy: hover(TownQuay.getKey("energy")),
					quay: hover(TownScene.QUAY),
					top: Math.round(plants.label.position.y * 100) / 100,
					at: plants.at.map(value => Math.round(value * 10) / 10), depth: TownQuay.DEPTH
				}));

			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		');

		$this->assertTrue(is_array($veil['plants']), 'le tas des plants, six objets montrés, se voile');
		[$min, $max] = $veil['plants'];
		$this->assertEquals(0.0, (float)$min[1], 'le voile part du pied du tas');
		$this->assertTrue(abs($max[1] - $veil['top']) < 0.5, 'il monte jusqu\'au dessus du tas, là où se pose son étiquette ('.$max[1].' contre '.$veil['top'].')');
		$this->assertEquals(array_map(fn($value) => round((float)$value, 1), $veil['at']), [round(($min[0] + $max[0]) / 2, 1), round(($min[2] + $max[2]) / 2, 1)], 'il se centre sur le tas');
		$this->assertTrue($max[2] - $min[2] < $veil['depth'], 'il ne couvre que le tas, moins profond que la dalle : '.json_encode($veil));
		$this->assertEquals(NULL, $veil['energy'], 'un tas encore vide ne se voile pas');
		$this->assertEquals(NULL, $veil['quay'], 'la dalle ne se voile pas');

	}

	/**
	 * Le quai court d'ouest en est sur les bouts du socle de la trésorerie, au nord du plateau, à l'écart qui sépare ce socle
	 * du plateau : il suit le socle quand celui-ci bouge. Ses familles se le partagent, la première au bout est, toutes sur
	 * son axe.
	 */
	public function testQuayRunsAlongTheTreasuryBase(): void {

		$quay = $this->node('
			const directory = '.json_encode(LIME_DIRECTORY).';

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {

				const { readFileSync } = await import("node:fs");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");

				const element = () => ({ className: "", set innerHTML(value) {}, firstChild: { textContent: "" }, lastChild: { textContent: "" }, classList: { toggle() {} } });
				const document = { addEventListener() {}, createElement: element };
				const { TownScene, TownQuay, TownTreasuryCurve } = new Function("document", readFileSync(directory + "/accounting/town/static/js/town.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townVehicles.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townCurves.js", "utf8") + "; return { TownScene, TownQuay, TownTreasuryCurve };")(document);

				const addons = { CSS2DObject: class extends THREE.Object3D { constructor(element) { super(); this.element = element; this.center = new THREE.Vector2(); } } };
				const families = ["plants", "energy", "other"];
				const purchases = { families, getCapacity: () => 8 };
				const fixed = value => Math.round(value * 100) / 100;

				const draw = line => {
					const quay = new TownQuay(THREE, addons, () => null, () => new THREE.MeshBasicMaterial(), purchases, Object.fromEntries(families.map(family => [family, family])), line);
					const slab = new THREE.Box3().setFromObject(quay.targets.children[0]);
					return {
						base: TownQuay.getBase(line).map(fixed),
						slab: [slab.min.x, slab.max.x, slab.min.z, slab.max.z].map(fixed),
						piles: families.map(family => quay.families[family].at.map(fixed))
					};
				};

				// La ligne du socle sans plan, puis 5 m plus au sud : le quai recule d autant vers le nord
				const { line } = TownTreasuryCurve.getLine(null, [0, 0]);
				const drawn = draw(line);
				const moved = draw(line + 5);

				process.stdout.write(JSON.stringify({
					drawn, moved,
					socle: [TownTreasuryCurve.WEST - TownTreasuryCurve.MARGIN, TownTreasuryCurve.WEST + TownTreasuryCurve.LENGTH + TownTreasuryCurve.MARGIN],
					gap: line + TownTreasuryCurve.BASE[0] - TownScene.PLATEAU[3],
					north: TownScene.PLATEAU[2]
				}));

			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		');

		[$west, $east] = $quay['socle'];
		$south = $quay['north'] - $quay['gap'];

		$floats = fn(array $values) => array_map(fn($value) => round((float)$value, 2), $values);

		$this->assertEquals($floats([$west, $east, $south - 14, $south]), $floats($quay['drawn']['base']), 'le quai a les bouts du socle de la trésorerie, 14 m de fond, et se tient au nord du plateau à l\'écart de ce socle');
		$this->assertEquals($floats($quay['drawn']['base']), $floats($quay['drawn']['slab']), 'sa dalle couvre ce qu\'il dit');
		$this->assertEquals(round($south - 5, 2), round((float)$quay['moved']['base'][3], 2), 'le socle recule, le quai aussi');

		$step = ($east - $west - 2) / 3;

		$this->assertEquals($floats(array_fill(0, 3, $south - 7)), $floats(array_column($quay['drawn']['piles'], 1)), 'les tas sont sur l\'axe de la dalle');
		$this->assertEquals($floats([$east - 1 - $step / 2, $east - 1 - $step * 1.5, $east - 1 - $step * 2.5]), $floats(array_column($quay['drawn']['piles'], 0)), 'la première famille au bout est, les autres vers l\'ouest, au pas de la dalle');

	}

	/**
	 * Les étiquettes du quai prennent toutes la même échelle : la plus large tient dans le plus petit écart entre deux tas
	 * voisins à l'écran, moins 6 pixels, sans dépasser 1,3 ni descendre sous 0,5. L'échelle ne s'écrit que lorsqu'elle
	 * change, et une étiquette remesurée garde sa taille à l'échelle 1. Celles des lieux gardent la leur.
	 */
	public function testQuayLabelsShareOneScale(): void {

		$labels = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene };")(document);

			// Un canevas de 1000 × 600 : trois étiquettes du quai de 80, 100 et 60 pixels, à `step` pixels l\'une de l\'autre
			const tag = (index, width) => {
				const entry = { index, at: 0, scaled: true, pile: { weight: 0, box: [] }, width, height: 20, pointX: 0, pointY: 0 };
				entry.label = { visible: true, center: { set() {} }, getWorldPosition: () => ({ project: () => ({ x: -1 + entry.at / 500, y: 0 }) }) };
				return entry;
			};

			const quay = [tag(0, 80), tag(1, 100), tag(2, 60)];

			const writes = [];
			const scene = {
				pileTags: quay, tagPoint: {}, camera: {}, familyScale: 1,
				labels: { domElement: { style: { setProperty: (name, value) => writes.push([name, value]) } } },
				getScreenTop: () => 300,
				spreadPiles: TownScene.prototype.spreadPiles
			};

			const view = (step, gap = 8) => {
				quay.forEach(entry => entry.at = 100 + entry.index * step);
				const placed = scene.spreadPiles(1000, 600, gap, []);
				return { scale: scene.familyScale, writes: writes.length, shown: scene.pileTags.map(entry => entry.label.visible), widths: placed.map(({ width }) => Math.round(width * 100) / 100) };
			};

			const tight = view(60);
			const again = view(60);
			// Un écart de 20 pixels entre les autres étiquettes ne gagne pas le quai, dont les voisines se tiennent à 6 pixels
			const spaced = view(60, 20);
			const wide = view(300);
			const crowded = view(20);

			// Remesurée à l échelle 1,3, une étiquette du quai de 130 pixels à l écran en mesure 100
			const element = { firstChild: { textContent: "Plants" }, lastChild: { textContent: "1 200 €" }, get children() { return [this.firstChild, this.lastChild]; }, offsetWidth: 130, offsetHeight: 26 };
			const remeasured = { element, scaled: true, measured: null, width: 0, height: 0 };
			const place = { element, scaled: false, measured: null, width: 0, height: 0 };
			TownScene.measureTags([remeasured, place], 1.3);

			process.stdout.write(JSON.stringify({ tight, again, spaced, wide, crowded, written: writes.at(-1), remeasured: [remeasured.width, remeasured.height], place: [place.width, place.height] }));
		');

		$this->assertEquals(.54, $labels['tight']['scale'], 'à 60 pixels d\'écart, la plus large, de 100, tient dans 54 pixels');
		$this->assertEquals([43.2, 54, 32.4], $labels['tight']['widths'], 'toutes les étiquettes du quai prennent cette échelle');
		$this->assertEquals([TRUE, TRUE, TRUE], $labels['tight']['shown'], 'et chacune garde sa place, à 6 pixels de sa voisine');
		$this->assertEquals(1, $labels['tight']['writes'], 'l\'échelle s\'écrit quand elle change');
		$this->assertEquals(1, $labels['again']['writes'], 'et pas à l\'image suivante, qui la laisse telle quelle');
		$this->assertEquals([TRUE, TRUE, TRUE], $labels['spaced']['shown'], 'deux familles voisines se tiennent à 6 pixels, quel que soit l\'écart des autres étiquettes');
		$this->assertEquals(1.3, $labels['wide']['scale'], 'de près, elle grandit jusqu\'à la taille du nom d\'un lieu, pas au-delà');
		$this->assertEquals(.5, $labels['crowded']['scale'], 'de loin, elle ne descend pas sous 0,5');
		$this->assertTrue(in_array(FALSE, array_slice($labels['crowded']['shown'], 0, 3), TRUE), 'et les étiquettes trop serrées se retirent');
		$this->assertEquals(['--town-family-scale', '0.5'], $labels['written'], 'l\'échelle s\'écrit dans la variable que lit la feuille');
		$this->assertEquals([100, 20], $labels['remeasured'], 'une étiquette du quai remesurée garde sa taille à l\'échelle 1');
		$this->assertEquals([130, 26], $labels['place'], 'une étiquette de lieu garde sa mesure');

	}

	/**
	 * Les ventes livrées d'un exercice de trois mois, à cent euros la pièce : deux espèces à pile et une qui n'atteint
	 * jamais l'euro, deux autres ensemble, et un panier que des achats repris font passer sous zéro.
	 */
	private static function getSalesScript(): string {

		return '
			const treasury = { monthLength: TownScene.MONTH, months: 3, coin: 100 };

			const sales = {
				plants: {
					total: [270.6, 0.3, 154.6],
					top: [
						{ name: "Tomate", fqn: "tomate", months: [260, 0, 150] },
						{ name: "Radis", fqn: null, months: [0.4, 0.3, -0.4] },
						{ name: "Menthe", fqn: null, months: [0.2, 0, 0] }
					],
					others: { count: 2, months: [10, 0, 5] },
					none: [0, 0, 0]
				},
				products: {
					total: [55, 0, -70],
					top: [{ name: "Panier", fqn: null, months: [50, 0, -70] }],
					others: { count: 0, months: [0, 0, 0] },
					none: [5, 0, 0]
				}
			};

			const first = month => month * TownScene.MONTH;
			const last = month => (month + 1) * TownScene.MONTH - TownFlows.STOP;
			const months = [0, 1, 2];
		';

	}

	/**
	 * L'étalage, lu sur les ventes livrées d'un exercice : quelles lignes ont une pile, ce que dit l'étiquette de chacune
	 * aux deux bouts de chaque mois face à sa fiche, combien de cageots porte sa pile, et ce que la fiche de l'étalage
	 * additionne.
	 */
	public function testStallFollowsTheSheetOfEveryLine(): void {

		$stall = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene, TownFlows, TownSales, TownStall } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene, TownFlows, TownSales, TownStall };")(document);

			'.self::getSalesScript().'

			const read = new TownSales(sales, treasury);
			const amount = TownScene.prototype.amount;
			const format = new Intl.NumberFormat("fr", { style: "currency", currency: "EUR", maximumFractionDigits: 0 });
			const cents = value => (value === null) ? null : Math.round(value * 100) / 100;

			const lines = { plants: [0, 1, 2], products: [0] };
			const each = reader => Object.fromEntries(Object.entries(lines).map(([set, ranks]) => [set, ranks.map(rank => months.map(month => reader(set, rank, month)))]));

			const summary = (set, month) => {
				const { top, others, none, total } = read.summary(set, month);
				return { top: top.map(([name, sold]) => [name, cents(sold)]), others: cents(others), none: cents(none), total: cents(total) };
			};

			process.stdout.write(JSON.stringify({
				has: [read.has(), new TownSales(null, treasury).has(), new TownSales(null, treasury).getPiles("plants")],
				opening: [
					read.getOpeningSet(),
					new TownSales({ ...sales, products: { total: [5, 0, 0], top: [], others: { count: 0, months: [0, 0, 0] }, none: [5, 0, 0] } }, treasury).getOpeningSet(),
					new TownSales(null, treasury).getOpeningSet()
				],
				piles: { plants: read.getPiles("plants"), products: read.getPiles("products") },
				labels: Object.entries(lines).every(([set, ranks]) => ranks.every(rank => months.every(month => {
					const { before, after } = read.month(set, rank, month);
					return amount(read.soldAt(set, rank, first(month))) === amount(before) && amount(read.soldAt(set, rank, last(month))) === amount(after);
				}))),
				amounts: each((set, rank, month) => amount(read.soldAt(set, rank, last(month)))),
				counts: each((set, rank, month) => read.countAt(set, rank, last(month))),
				capacities: { plants: read.getPiles("plants").map(rank => read.getCapacity("plants", rank)), products: read.getPiles("products").map(rank => read.getCapacity("products", rank)) },
				names: [read.getName("plants", 0), read.getFqn("plants", 0), read.getFqn("plants", 1)],
				month: read.month("plants", 0, 2),
				plants: summary("plants", 2),
				products: [summary("products", 0), summary("products", 2)],
				negative: TownScene.prototype.readSale.call({ sales: read, format, amount, getYearEnd: () => last(2) }, "products", 0, last(2)).map(value => (typeof value === "string") ? value.replace(/[\u00a0\u202f]/g, " ").replace("−", "-") : value),
				keys: [TownStall.getKey("products", 3), TownStall.getPile("sale:products:3"), TownStall.getPile("quay:plants"), TownStall.getPile(null), TownStall.getPile(TownScene.STALL)]
			}));
		');

		$this->assertEquals([TRUE, FALSE, []], $stall['has'], 'une charge sans ventes livrées n\'a ni étalage ni pile');
		$this->assertEquals(['products', 'plants', 'products'], $stall['opening'], 'l\'étalage ouvre sur les produits, et sur les espèces quand aucun produit n\'atteint une cagette');
		$this->assertEquals(['plants' => [0], 'products' => [0]], $stall['piles'], 'une ligne qui n\'atteint jamais une cagette, à une pièce ou à LEAST euros, n\'a pas de pile, les autres gardent l\'ordre de la charge');
		$this->assertTrue($stall['labels'], 'aux deux bouts de chaque mois, l\'étiquette d\'une pile dit les lignes « À la fin du mois précédent » et « À la fin du mois » de sa fiche');

		$this->assertEquals([[260, 260, 410], [0, 1, 0], [0, 0, 0]], $stall['amounts']['plants'], 'ce que chaque espèce a livré depuis le début de l\'exercice, à la fin de chaque mois');
		$this->assertEquals([[3, 3, 4], [0, 0, 0], [0, 0, 0]], $stall['counts']['plants'], 'une cagette par pièce à l\'arrondi, et aucune pour quelques euros');
		$this->assertEquals([[50, 50, -20]], $stall['amounts']['products'], 'un panier que des achats repris font passer sous zéro');
		$this->assertEquals([[1, 1, 0]], $stall['counts']['products'], 'une cagette dès LEAST euros, même sous la pièce, et aucune sous zéro');
		$this->assertEquals(['plants' => [4], 'products' => [1]], $stall['capacities'], 'le plus haut de chaque pile');

		$this->assertEquals(['Tomate', 'tomate', NULL], $stall['names'], 'le nom d\'une ligne et le nom qualifié de son espèce, quand la charge le porte');
		$this->assertEquals(['sold' => 150, 'before' => 260, 'after' => 410], $stall['month'], 'la fiche d\'une pile en mars');
		$this->assertEquals(['top' => [['Tomate', 410], ['Radis', 0.3], ['Menthe', 0.2]], 'others' => 15, 'none' => NULL, 'total' => 425.5], $stall['plants'], 'la fiche de l\'étalage en mars : toutes les lignes, pile ou non, les autres ensemble, pas de rang « Sans espèce » dans un exercice qui n\'en a pas, et le total de la charge');
		$this->assertEquals([
			['top' => [['Panier', 50]], 'others' => NULL, 'none' => 5, 'total' => 55],
			['top' => [['Panier', -20]], 'others' => NULL, 'none' => 5, 'total' => -15],
		], $stall['products'], 'par produit en janvier puis en mars : pas de rang des autres quand il n\'y en a pas, et ce qui n\'a pas de produit à part');
		$this->assertEquals(['-20 €', TRUE], $stall['negative'], 'l\'étiquette d\'une pile sous zéro dit son montant et se montre négative');

		$this->assertEquals(['sale:products:3', ['products', 3], NULL, NULL, NULL], $stall['keys'], 'la clé de fiche d\'une pile se relit en jeu et rang, et ni une famille du quai, ni la dalle, ni aucun lieu ne s\'y trompe');

	}

	/**
	 * La photo du catalogue d'un produit coiffe sa pile à la place du plant de son espèce. Une photo refusée par le serveur
	 * des médias, ou un produit sans vignette, rend sa pile au plant, et le jeu des espèces garde ses plants. La photo se
	 * pose sur la dernière couche et se cache sans cagette, comme le plant.
	 */
	public function testStallPictureBeforeThePlant(): void {

		$stall = $this->node('
			const directory = '.json_encode(LIME_DIRECTORY).';

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {

				const { readFileSync } = await import("node:fs");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");

				const drawn = [];
				const context = { beginPath() {}, arc() {}, fill() {}, clip() {}, drawImage: (image, ...box) => drawn.push([image.src, ...box]) };
				const document = { addEventListener() {}, createElement: () => ({ getContext: () => context }) };

				// Le serveur des médias refuse toute adresse qui finit par « refusee »
				const requested = [];
				const Image = class {
					set src(url) {
						this.url = url;
						requested.push(url);
						setTimeout(() => url.endsWith("refusee") ? this.onerror() : this.onload());
					}
					get src() {
						return this.url;
					}
				};

				const { TownScene, TownFlows, TownSales, TownStall } = new Function("document", "Image", readFileSync(directory + "/accounting/town/static/js/town.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townVehicles.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townCurves.js", "utf8") + "; return { TownScene, TownFlows, TownSales, TownStall };")(document, Image);

				'.self::getSalesScript().'

				const read = new TownSales({
					...sales,
					products: {
						total: [900, 0, 0],
						top: [
							{ name: "Tomates en photo", fqn: "tomate", months: [300, 0, 0] },
							{ name: "Tomates refusées", fqn: "tomate", months: [300, 0, 0] },
							{ name: "Tomates sans photo", fqn: "tomate", months: [300, 0, 0] }
						],
						others: { count: 0, months: [0, 0, 0] },
						none: [0, 0, 0]
					}
				}, treasury);

				const pile = (set, key) => ({ set, key, name: read.getName(set, key), group: new THREE.Group(), drum: { position: { x: 4 }, scale: { set() {} }, visible: true }, meshes: [], perLayer: 2, capacity: 8, count: null, plant: null, picture: null, plate: { sprite: { visible: false, position: {} } } });

				const stall = Object.assign(Object.create(TownStall.prototype), {
					THREE,
					sales: read,
					texts: { pictures: ["http://media/photo", "http://media/refusee", null] },
					material: null,
					sets: { products: { piles: read.getPiles("products").map(rank => pile("products", rank)) }, plants: { piles: read.getPiles("plants").map(rank => pile("plants", rank)) } },
					matrix: new THREE.Matrix4(), position: new THREE.Vector3(), rotation: new THREE.Quaternion(), scale: new THREE.Vector3()
				});

				// Le socle des cultures, réduit à ce que `plant()` en lit : une espèce a un modèle d\'un mètre
				const asked = [];
				const socle = {
					species: { get: (fqn, name) => { asked.push([fqn, name]); return { slug: fqn }; } },
					baked: null,
					crop: {
						models: (baked, entries) => new Map(entries.map(({ slug }) => [slug, { d: 1, h: 1 }])),
						material: () => new THREE.MeshBasicMaterial(),
						pool: group => {
							const mesh = new THREE.InstancedMesh(new THREE.BoxGeometry(1, 1, 1), new THREE.MeshBasicMaterial(), 1);
							group.add(mesh);
							return { mesh };
						}
					}
				};

				const pictures = await stall.loadPictures();
				stall.plant(socle, null, "products", pictures);
				stall.plant(socle, null, "plants");

				const [shown, refused, bare] = stall.sets.products.piles;
				const [species] = stall.sets.plants.piles;

				const at = count => {
					read.countAt = () => count;
					shown.count = null;
					stall.updatePile(shown, 0, 0);
					return [shown.picture.visible, Math.round(shown.picture.position.y * 100) / 100, shown.picture.position.x];
				};

				const targets = () => TownStall.prototype.getTargets.call({ slab: {}, set: "products", choices: [], getPiles: () => [shown] }).length;

				process.stdout.write(JSON.stringify({
					requested,
					drawn,
					crowned: [shown, refused, bare, species].map(({ picture, plant }) => [picture !== null, plant !== null]),
					asked,
					size: [shown.picture.scale.x, shown.picture.scale.y, TownStall.PLANT],
					empty: [...at(0), targets()],
					three: [...at(3), targets()],
					layer: TownStall.LAYER
				}));

			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		');

		$this->assertEquals(['http://media/photo', 'http://media/refusee'], $stall['requested'] ?? NULL, 'seules les piles de produits qui ont une photo la demandent');
		$this->assertEquals([['http://media/photo', 12, 12, 232, 232]], $stall['drawn'] ?? NULL, 'la photo reçue se dessine dans son cercle d\'encre');
		$this->assertEquals([[TRUE, FALSE], [FALSE, TRUE], [FALSE, TRUE], [FALSE, TRUE]], $stall['crowned'] ?? NULL, 'la photo coiffe sa pile à la place du plant ; refusée ou absente, la pile garde le plant de son espèce, comme celles des espèces');
		$this->assertEquals([['tomate', ''], ['tomate', ''], ['tomate', 'Tomate']], $stall['asked'] ?? NULL, 'le socle n\'est pas interrogé pour la pile en photo');
		$this->assertEquals([4.4, 4.4, 4.4], $stall['size'] ?? NULL, 'la photo a la hauteur d\'un plant');
		$this->assertEquals([FALSE, 0, 4, 1], $stall['empty'] ?? NULL, 'sans cagette, pas de photo, et la dalle seule se vise');
		$this->assertEquals([TRUE, round(2 * (float)($stall['layer'] ?? 0), 2), 4, 2], $stall['three'] ?? NULL, 'trois cagettes à deux par couche : la photo se pose sur la deuxième couche, au-dessus du socle de sa pile, et se clique comme elle');

	}

	/**
	 * Le jeu des espèces prend ses plants dès que le socle des cultures arrive, sans attendre les photos. Celui des produits
	 * attend le socle et ses photos, ces dernières jusqu'à `PICTURE_WAIT` : une photo reçue à temps coiffe sa pile, une photo
	 * reçue après laisse sa pile au plant de son espèce, que rien ne remplace ensuite. Un socle plus lent que la borne laisse
	 * le temps à une photo plus lente qu'elle : arrivée avant lui, elle coiffe encore sa pile, qui n'a rien montré.
	 */
	public function testStallPicturesWaitUntilTheirBound(): void {

		$stall = $this->node('
			const directory = '.json_encode(LIME_DIRECTORY).';

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {

				const { readFileSync } = await import("node:fs");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");

				const context = { beginPath() {}, arc() {}, fill() {}, clip() {}, drawImage() {} };
				const document = { addEventListener() {}, createElement: () => ({ getContext: () => context }) };

				// Les photos, le socle et la borne arrivent quand le test le dit
				const images = new Map();
				const Image = class {
					set src(url) {
						this.url = url;
						images.set(url, this);
					}
					get src() {
						return this.url;
					}
				};

				const timers = [];
				const setTimeout = (callback, delay) => timers.push({ callback, delay });

				// Le socle des cultures, réduit à ce que `plant()` en lit
				const socle = {
					species: { get: fqn => ({ slug: fqn }) },
					baked: null,
					crop: {
						models: (baked, entries) => new Map(entries.map(({ slug }) => [slug, { d: 1, h: 1 }])),
						material: () => new THREE.MeshBasicMaterial(),
						pool: group => {
							const mesh = new THREE.InstancedMesh(new THREE.BoxGeometry(1, 1, 1), new THREE.MeshBasicMaterial(), 1);
							group.add(mesh);
							return { mesh };
						}
					}
				};
				let deliver = null;
				const SceneLoader = { loadCrop: () => new Promise(resolve => deliver = () => resolve(socle)) };

				const { TownScene, TownSales, TownStall } = new Function("document", "Image", "setTimeout", "SceneLoader", readFileSync(directory + "/accounting/town/static/js/town.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townVehicles.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townCurves.js", "utf8") + "; return { TownScene, TownSales, TownStall };")(document, Image, setTimeout, SceneLoader);

				'.self::getSalesScript().'

				const read = new TownSales({
					...sales,
					products: {
						total: [600, 0, 0],
						top: [
							{ name: "Tomates à temps", fqn: "tomate", months: [300, 0, 0] },
							{ name: "Tomates en retard", fqn: "tomate", months: [300, 0, 0] }
						],
						others: { count: 0, months: [0, 0, 0] },
						none: [0, 0, 0]
					}
				}, treasury);

				const pile = (set, key) => ({ set, key, name: read.getName(set, key), group: new THREE.Group(), drum: { position: { x: 4 }, scale: { set() {} }, visible: true }, meshes: [], perLayer: 2, capacity: 8, count: null, plant: null, picture: null, plate: { sprite: { visible: false, position: {} } } });

				const settle = () => new Promise(resolve => setImmediate(resolve));

				// Joue les arrivées dans l\'ordre donné, et relève après chacune ce qui s\'est coiffé et ce qui coiffe chaque pile
				const play = async steps => {

					images.clear();
					timers.length = 0;

					const stall = Object.assign(Object.create(TownStall.prototype), {
						THREE,
						sales: read,
						material: null,
						texts: { pictures: ["http://media/a-temps", "http://media/en-retard"] },
						sets: { products: { piles: read.getPiles("products").map(rank => pile("products", rank)) }, plants: { piles: read.getPiles("plants").map(rank => pile("plants", rank)) } },
						matrix: new THREE.Matrix4(), position: new THREE.Vector3(), rotation: new THREE.Quaternion(), scale: new THREE.Vector3()
					});

					const planted = [];
					const plant = stall.plant;
					stall.plant = (...args) => {
						planted.push(args[2]);
						return plant.apply(stall, args);
					};

					const scene = Object.assign(Object.create(TownScene.prototype), { sales: { hasPiles: () => true }, stall, closed: false, ramp: null, target: null });

					const [onTime, late] = stall.sets.products.piles;
					const [species] = stall.sets.plants.piles;

					const arrive = {
						socle: () => deliver(),
						onTime: () => images.get("http://media/a-temps").onload(),
						late: () => images.get("http://media/en-retard").onload(),
						bound: () => timers.forEach(({ callback }) => callback())
					};

					scene.plant();

					const states = {};

					for(const step of steps) {
						arrive[step]();
						await settle();
						states[step] = { planted: [...planted], crowned: [onTime, late, species].map(({ picture, plant }) => [picture !== null, plant !== null]) };
					}

					return { delays: timers.map(({ delay }) => delay), states };

				};

				process.stdout.write(JSON.stringify({
					wait: TownStall.PICTURE_WAIT,
					early: await play(["socle", "onTime", "bound", "late"]),
					slow: await play(["onTime", "bound", "late", "socle"])
				}));

			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		');

		$early = $stall['early']['states'] ?? NULL;
		$slow = $stall['slow']['states'] ?? NULL;

		$this->assertEquals([$stall['wait'] ?? NULL], $stall['early']['delays'] ?? NULL, 'les photos s\'attendent une seule fois, PICTURE_WAIT');
		$this->assertEquals(['planted' => ['plants'], 'crowned' => [[FALSE, FALSE], [FALSE, FALSE], [FALSE, TRUE]]], $early['socle'] ?? NULL, 'le socle arrivé, les espèces prennent leurs plants sans attendre les photos, et les produits attendent');
		$this->assertEquals($early['socle'] ?? NULL, $early['onTime'] ?? NULL, 'une photo reçue ne coiffe rien tant que l\'autre est attendue');
		$this->assertEquals(['planted' => ['plants', 'products'], 'crowned' => [[TRUE, FALSE], [FALSE, TRUE], [FALSE, TRUE]]], $early['bound'] ?? NULL, 'la borne passée, la photo reçue à temps coiffe sa pile, et celle qui manque laisse la sienne au plant de son espèce');
		$this->assertEquals($early['bound'] ?? NULL, $early['late'] ?? NULL, 'la photo reçue après la borne ne remplace pas le plant');
		$this->assertEquals(['planted' => [], 'crowned' => [[FALSE, FALSE], [FALSE, FALSE], [FALSE, FALSE]]], $slow['late'] ?? NULL, 'sans socle, rien ne se coiffe, borne passée ou non');
		$this->assertEquals(['planted' => ['plants', 'products'], 'crowned' => [[TRUE, FALSE], [TRUE, FALSE], [FALSE, TRUE]]], $slow['socle'] ?? NULL, 'un socle plus lent que la borne laisse à la photo arrivée entre-temps sa pile, qui n\'avait rien montré');

	}

	/**
	 * La bascule du jeu de l'étalage par ses plaques : elle change l'étalage et ferme la fiche ouverte, comme à la maquette,
	 * celle d'une pile de l'autre jeu n'ayant plus de pile à montrer. Les fiches de l'étalage et d'une pile sont à Sheet.
	 */
	public function testStallOpeningSetAndSetSwitch(): void {

		$sheets = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {}, documentElement: { lang: "fr" } };
			const { TownScene, TownFlows, TownSales, TownStall } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene, TownFlows, TownSales, TownStall };")(document);

			'.self::getSalesScript().'

			const flip = (place, set) => {

				const shown = [];
				const places = [];

				const scene = Object.assign(Object.create(TownScene.prototype), {
					place, set: "plants",
					stall: { show: name => shown.push(name) },
					showPlace: name => places.push(name)
				});

				scene.showSet(set);

				return { set: scene.set, shown, places };

			};

			// Une structure dont aucun produit n\'atteint une cagette : la scène et son étalage ouvrent sur les espèces
			const opening = () => {

				const read = new TownSales({ ...sales, products: { total: [5, 0, 0], top: [], others: { count: 0, months: [0, 0, 0] }, none: [5, 0, 0] } }, treasury);

				// Une pile par ligne de la charge, réduite à ce que `show()` et `getTargets()` en lisent : un maillage, ni plant ni photo, sa plaque
				const piles = set => read.getPiles(set).map(() => ({ count: 0, meshes: [{}], plant: null, picture: null, plate: { sprite: { visible: true } } }));

				const stall = Object.assign(Object.create(TownStall.prototype), {
					sets: { plants: { group: {}, piles: piles("plants"), others: null }, products: { group: {}, piles: piles("products"), others: null } },
					choices: [],
					slab: {}
				});

				const targets = set => {
					stall.show(set);
					return [stall.getTargets().length, stall.sets.plants.group.visible, stall.sets.products.group.visible];
				};

				return { set: read.getOpeningSet(), opened: targets(read.getOpeningSet()), other: targets("products") };

			};

			process.stdout.write(JSON.stringify({
				opening: opening(),
				onStall: flip(TownScene.STALL, "products"),
				onOwnPile: flip(TownStall.getKey("plants", 0), "plants")
			}));
		');

		$this->assertEquals('plants', $sheets['opening']['set'], 'sans produit qui atteigne une cagette, la scène ouvre sur les espèces');
		$this->assertEquals([3, TRUE, FALSE], $sheets['opening']['opened'], 'la dalle se clique avec la pile de l\'espèce et sa plaque, et seul leur jeu se montre');
		$this->assertEquals([1, FALSE, TRUE], $sheets['opening']['other'], 'le jeu sans pile ne laisse que la dalle à viser');

		$this->assertEquals(['set' => 'products', 'shown' => ['products'], 'places' => [NULL]], $sheets['onStall'], 'l\'étalage montre l\'autre jeu et la fiche ouverte se ferme');
		$this->assertEquals(['set' => 'plants', 'shown' => ['plants'], 'places' => [NULL]], $sheets['onOwnPile'], 'même rechoisi, le jeu ferme la fiche, comme à la maquette');

	}

	/**
	 * Le ruban de la trésorerie passe par le solde de chaque dimanche, de chaque fin de mois et du plus bas, chacun à son
	 * instant, et se coupe là où le solde change de signe : aucun tronçon n'est de deux signes ni de deux mois.
	 */
	public function testTreasuryRibbonPassesThroughEveryBalance(): void {

		$ribbon = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownTreasury, TownTreasuryCurve } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownTreasury, TownTreasuryCurve };")(document);

			const months = ["2026-01", "2026-02"];
			const round = value => Math.round(value * 1000) / 1000;
			const rounded = list => list.map(values => values.map(round));

			// Un mois de dix unités de temps. Un dimanche ferme janvier, le plus bas tombe un mardi de février
			const treasury = {
				opening: 100, balance: [50, -30],
				weeks: [{ end: "2026-01-04", balance: 80 }, { end: "2026-01-31", balance: 50 }, { end: "2026-02-01", balance: 40 }],
				lowest: { date: "2026-02-10", balance: -60 }
			};

			const { knots, lowest } = TownTreasury.getKnots(treasury, months, 10);
			const pieces = TownTreasuryCurve.cut(knots, 10, 2);

			const atOpening = TownTreasury.getKnots({ opening: 100, balance: [150, 120], weeks: [], lowest: { date: "2026-01-01", balance: 100 } }, months, 10);
			const firstDay = TownTreasury.getKnots({ opening: 100, balance: [150, 120], weeks: [], lowest: { date: "2026-01-01", balance: 90 } }, months, 10);

			process.stdout.write(JSON.stringify({
				knots: rounded(knots), lowest: round(lowest), pieces: rounded(pieces),
				signs: pieces.every(([from, to, start, end]) => start * end >= 0),
				joined: pieces.every(([from], index) => index === 0 || from === pieces[index - 1][1]),
				months: pieces.every(([from, to, start, end, month]) => from >= month * 10 && to <= (month + 1) * 10),
				atOpening: { knots: rounded(atOpening.knots), lowest: atOpening.lowest },
				firstDay: { knots: rounded(firstDay.knots), lowest: round(firstDay.lowest) },
				steady: TownTreasuryCurve.cut([[0, 0], [10, 0], [20, 50]], 10, 2)
			}));
		');

		$this->assertEquals([[0, 100], [1.29, 80], [10, 50], [10.357, 40], [13.571, -60], [20, -30]], $ribbon['knots'], 'l\'ouverture, le soir de chaque dimanche à sa part du mois, la fin de chaque mois et le soir du plus bas ; un dimanche qui ferme un mois ne fait qu\'un nœud');
		$this->assertEquals(13.571, $ribbon['lowest'], 'le fanion se plante au soir du plus bas, le dix d\'un mois de vingt-huit jours');
		$this->assertEquals([
			[0, 1.29, 100, 80, 0], [1.29, 10, 80, 50, 0],
			[10, 10.357, 50, 40, 1], [10.357, 11.643, 40, 0, 1], [11.643, 13.571, 0, -60, 1], [13.571, 20, -60, -30, 1],
		], $ribbon['pieces'], 'un tronçon par paire de nœuds, coupé en deux là où le solde passe par zéro');
		$this->assertTrue($ribbon['signs'], 'aucun tronçon n\'est de deux signes : le ruban vire au rouge exactement sous sa ligne');
		$this->assertTrue($ribbon['joined'], 'chaque tronçon part d\'où finit le précédent');
		$this->assertTrue($ribbon['months'], 'aucun tronçon ne chevauche deux mois : un clic sur le ruban vise un seul mois');

		$this->assertEquals(['knots' => [[0, 100], [10, 150], [20, 120]], 'lowest' => 0], $ribbon['atOpening'], 'un solde qui ne descend jamais sous son ouverture a son plus bas à l\'ouverture même, sans nœud de plus');
		$this->assertEquals(['knots' => [[0, 100], [0.323, 90], [10, 150], [20, 120]], 'lowest' => 0.323], $ribbon['firstDay'], 'un plus bas du premier jour, sous l\'ouverture, tombe au soir de ce jour');
		$this->assertEquals([[0, 10, 0, 0, 0], [10, 20, 0, 50, 1]], $ribbon['steady'], 'un solde qui part de zéro ou y reste ne se coupe pas');

	}

	/**
	 * Une pile qui garde son rang de bout en bout ne bouge pas, ni au départ de la lecture, où sa case se moyenne sur des
	 * instants d'avant l'ouverture, ni ensuite.
	 */
	public function testStallPileOfConstantRankStaysInItsPlace(): void {

		$places = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownStall } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownStall };")(document);

			// Une pile au rang 9 du début à la fin, réduite à ce que `getSums()` lit
			const sums = TownStall.prototype.getSums.call({ end: 10, sets: { plants: { piles: [{}] } }, getRanks: () => [9] }, "plants")[0];

			process.stdout.write(JSON.stringify([0, .6, 1.2, 1.8, 2.4, 5].map(time => TownStall.getPlace(sums, time))));
		');

		foreach([0, .6, 1.2, 1.8, 2.4, 5] as $index => $time) {
			$this->assertTrue(abs(($places[$index] ?? INF) - 9) < .01, 'à '.$time.' s, la pile reste dans la case 9 ('.($places[$index] ?? 'relevé illisible').')');
		}

	}

	/**
	 * Une pile de l'étalage tient sa capacité : au-delà, elle garde ses couches et sa plaque porte seule le montant. Son
	 * plant se pose sur sa dernière couche à la taille commune, et une pile sans cagette n'a ni plant ni socle encre. Une
	 * plaque ne se montre qu'à `LEAST` euros vendus. Le cadrage compte le socle et la plus haute pile pleine, plant compris ;
	 * sans ventes, l'étalage posé devant le champ garde son socle, et tourné contre l'ouest il ne compte rien.
	 */
	public function testStallPileStopsAtItsCeilingUnderItsPlant(): void {

		$piles = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownQuay, TownSales, TownStall } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownQuay, TownSales, TownStall };")(document);

			// Une pile de deux cagettes par couche qui tient huit couches, réduite à ce que `updatePile()` lit et écrit
			const perLayer = 2;
			const capacity = perLayer * 8;

			// La pile vend 10 € par unité de temps et compte une cagette par unité ; le plafond de la pile est `capacity`
			// `model` porte les dimensions vraies du plant de la pile, emprise et hauteur, ou null pour une pile sans plant ; `sunk`
			// est la part de sa hauteur dont le socle enfonce le pied du plant
			const build = (model, sunk = 0) => {

				let placed = null;
				let pooled = null;
				let written = null;

				const mesh = { count: 0, boundingSphere: {} };
				const plantMesh = { count: 0, visible: null, geometry: { boundingBox: null, computeBoundingBox() { this.boundingBox = { min: { y: -sunk } }; } }, instanceMatrix: {}, boundingSphere: {}, setMatrixAt: (index, matrix) => { placed = matrix; } };
				const drum = { visible: null, position: { x: -47.4 }, scale: { set: (x, y, z) => { drum.scaled = [x, y, z]; } } };
				const plate = { sprite: { visible: null, position: { x: null }, userData: { place: TownStall.getKey("plants", 0) } }, write: lines => { written = lines; } };
				const pile = { set: "plants", key: 0, name: "Tomate", group: "groupe de la pile", meshes: [mesh], drum, plate, capacity, perLayer, count: null, plant: null, picture: null };

				const stall = {
					pose: TownStall.ALONG,
					selected: null,
					material: null,
					sets: { plants: { piles: [pile] }, products: { piles: [] } },
					sales: { countAt: (set, key, time) => time, soldAt: (set, key, time) => time * 10, getFqn: () => "tomate" },
					read: (set, key, time) => [(time * 10) + " €", false],
					matrix: { compose: (position, rotation, scale) => ({ position, scale }) },
					position: { set: (x, y, z) => [x, y, z] },
					rotation: {},
					scale: { set: (x, y, z) => [x, y, z] }
				};

				// Le socle des cultures, réduit à ce que plant() lui demande
				const socle = {
					baked: "paire commune",
					species: { get: (fqn, name) => (model === null) ? null : { slug: fqn } },
					crop: {
						models: (baked, entries) => new Map(entries.map(entry => [entry.slug, model])),
						material: options => ({ wind: options.wind.value, sway: options.sway }),
						pool: (parent, material, read, needed) => { pooled = { parent, material, needed }; return { mesh: plantMesh }; }
					}
				};

				TownStall.prototype.plant.call(stall, socle, "marches", "plants");

				const at = (count, slot = 0) => {
					TownStall.prototype.updatePile.call(stall, pile, count, slot);
					return { count: mesh.count, drum: drum.visible, plate: plate.sprite.visible, x: plate.sprite.position.x, lines: plate.sprite.visible ? written : null, plant: (model === null) ? null : { visible: plantMesh.visible, ...placed } };
				};

				return { pooled, shown: plantMesh.count, none: at(0), few: at(4), below: at(6, 3), over: at(90) };

			};

			// Le cadrage d\'un étalage de deux piles, la plus haute de cette capacité, posé à l\'origine : le repère de
			// l\'étalage est celui du plateau
			const corners = slab => TownStall.prototype.getCorners.call({
				slab, span: [-60, 53], pose: TownStall.ALONG,
				sets: { plants: { piles: [{ capacity, perLayer }, { capacity: 4, perLayer }], others: null }, products: { piles: [], others: null } },
				getPiles: TownStall.prototype.getPiles,
				getHeight: TownStall.prototype.getHeight,
				toPlateau: TownStall.prototype.toPlateau,
				root: { updateMatrixWorld() {}, localToWorld: point => point },
				point: { set: (...point) => ({ toArray: () => point }) }
			});

			process.stdout.write(JSON.stringify({
				least: TownSales.LEAST, layer: TownStall.LAYER, plant: TownStall.PLANT, back: TownStall.BACK, front: TownStall.ALONG.front, slot: TownStall.getSlot(3), first: TownStall.getSlot(0),
				spread: TownStall.SPREAD,
				sizes: [TownStall.getPlantSize({ d: .5, h: 10 }), TownStall.getPlantSize({ d: 2, h: .2 }), TownStall.getPlantSize({ d: 1, h: 1 })],
				bare: build(null), planted: build({ d: 1, h: 2 }, .1), wide: build({ d: 4, h: 1 }),
				full: corners({}),
				empty: corners(null),
				across: TownStall.prototype.getCorners.call({ slab: null, span: [-53, 53], pose: TownStall.ACROSS })
			}));
		');

		$capacity = 16;
		$top = 8 * $piles['layer'];
		$plant = $piles['plant'];

		$this->assertEquals(['count' => 6, 'drum' => TRUE, 'plate' => TRUE, 'x' => $piles['slot'], 'lines' => ['Tomate', '60 €'], 'plant' => NULL], $piles['bare']['below'], 'sous sa capacité, la pile montre chaque cagette sur son socle encre, et sa plaque, dans la case demandée, dit le nom et le montant');
		$this->assertEquals(['count' => $capacity, 'drum' => TRUE, 'plate' => TRUE, 'x' => $piles['first'], 'lines' => ['Tomate', '900 €'], 'plant' => NULL], $piles['bare']['over'], 'au-delà, la pile s\'arrête à sa capacité et le montant reste porté par la plaque');
		$this->assertEquals([0, FALSE, FALSE], [$piles['bare']['none']['count'], $piles['bare']['none']['drum'], $piles['bare']['none']['plate']], 'sans cagette ni vente, ni socle ni plaque');
		$this->assertEquals([4, TRUE, FALSE], [$piles['bare']['few']['count'], $piles['bare']['few']['drum'], $piles['bare']['few']['plate']], 'sous '.$piles['least'].' € vendus, la pile a ses cagettes mais pas encore de plaque');

		$this->assertEquals([[0.22, 4.4], [8.0, 0.8], [4.4, 4.4]], array_map(fn(array $size) => array_map(fn($value) => round($value, 2), $size), $piles['sizes']), 'un plant garde ses proportions : une espèce haute et fine s\'arrête à la hauteur commune, une espèce basse et large à la largeur commune, jamais au-delà de l\'une ni de l\'autre');
		$this->assertEquals([4.4, 8], [$plant, $piles['spread']], 'la hauteur et la largeur communes');

		$this->assertEquals(['parent' => 'groupe de la pile', 'material' => ['wind' => 0, 'sway' => 0], 'needed' => 1], $piles['planted']['pooled'], 'le plant d\'une pile est une instance dans le groupe de sa pile, sans vent');
		$this->assertEquals(1, $piles['planted']['shown'], 'une seule se montre, quoi que le pool réserve');
		$this->assertEquals(NULL, $piles['bare']['pooled'], 'une espèce sans modèle ne demande rien au socle');

		// Un modèle d'un mètre d'emprise et de deux de haut : 2,2 m sur 4,4 m une fois sur sa pile, que le socle enfonce d'un
		// dixième, 0,44 m
		$height = fn(int $count) => round(ceil($count / 2) * $piles['layer'] + .44, 2);
		$planted = fn(string $at) => ['visible' => $piles['planted'][$at]['plant']['visible'], 'position' => array_map(fn($value) => round($value, 2), $piles['planted'][$at]['plant']['position']), 'scale' => array_map(fn($value) => round($value, 2), $piles['planted'][$at]['plant']['scale'])];

		$this->assertFalse($piles['planted']['none']['plant']['visible'], 'une pile sans cagette n\'a pas de plant');
		$this->assertEquals(['visible' => TRUE, 'position' => [-47.4, $height(6), 0.0], 'scale' => [2.2, 4.4, 2.2]], $planted('below'), 'le plant pose son pied sur la dernière couche, à sa largeur et à sa hauteur, relevé de ce que le socle l\'enfonce');
		$this->assertEquals(['visible' => TRUE, 'position' => [-47.4, $height($capacity), 0.0], 'scale' => [2.2, 4.4, 2.2]], $planted('over'), 'au plafond de la pile, le plant ne monte plus');
		$this->assertEquals([8.0, 2.0, 8.0], array_map(fn($value) => round($value, 2), $piles['wide']['below']['plant']['scale']), 'une espèce large s\'arrête à la largeur commune');

		$back = -$piles['back'];
		$front = $piles['front'];
		$high = round($top + $plant, 2);

		$this->assertEquals([[-60.0, 0.0, $back], [53.0, 0.0, $back], [-60.0, 0.0, $front], [53.0, 0.0, $front], [-60.0, $high, 0.0], [53.0, $high, 0.0]], array_map(fn(array $corner) => array_map(fn($value) => round($value, 2), $corner), $piles['full']), 'le cadrage compte le socle de bout en bout et la plus haute pile pleine, plant compris, qu\'elle soit montée ou non');
		$this->assertEquals([[-60, 0, $back], [53, 0, $back], [-60, 0, $front], [53, 0, $front]], $piles['empty'], 'sans ventes, l\'étalage posé devant le champ garde son socle dans le cadre');
		$this->assertEquals([], $piles['across'], 'tourné contre l\'ouest, sans plan, il ne compte rien');

	}

	/**
	 * Le décor des véhicules : les classes de `townMotion.js`, de `town.js`, de `townVehicles.js`, de `townCurves.js` et de `townPeople.js`, que la page charge ensemble, un exercice de
	 * quatre mois, un quai dont la seule famille est réglée en février et en avril, et un étalage dont une vente est
	 * livrée en mars.
	 */
	private static function getVehiclesScript(): string {

		return '
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {}, activeElement: null };

			// Les gestes des gens reprennent la bosse des animaux (`TownAnimals.bump()`), qui lit le lissage de la carte, et la
			// présidente va au banc du décor (`TownDecor.SPOTS`). `TownScene.populate()` prépare l équipe avec le reste
			// (`SceneCrew.prepare()`), qui rend null sans rien charger pour une équipe anonyme
			const files = ["base/scene/static/js/swap.js", "base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townAnimals.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townSeason.js", "accounting/town/static/js/townDecor.js"];
			const source = files.map(file => readFileSync('.json_encode(LIME_DIRECTORY.'/').' + file, "utf8")).join("\n");
			const { TownScene, TownFlows, TownPurchases, TownSales, TownPlaces, TownMotion, TownRoads, TownVehicles, TownPeople, TownField, TownHarvest } = new Function("document", "window", source + "; return { TownScene, TownFlows, TownPurchases, TownSales, TownPlaces, TownMotion, TownRoads, TownVehicles, TownPeople, TownField, TownHarvest };")(document, {});

			// Cinq mois : la camionnette qui rapporte au mois 3 se décharge au mois 4, et un déchargement qui ne finit pas
			// avant la clôture ne part pas (`TownVehicles.getCycle()`)
			const treasury = { monthLength: TownScene.MONTH, months: 5, coin: 100 };
			const zeros = [0, 0, 0, 0, 0];

			const purchases = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: zeros, out: [0, 500, 0, 300, 0] }], treasury);
			const idle = new TownPurchases([], treasury);

			// Les deux jeux n ont pas le même total : une vente sans produit ne compte que dans celui des espèces
			const sold = (months, plants = months) => ({
				plants: { total: plants, top: [{ name: "Tomate", fqn: "tomate", months: plants }], others: { count: 0, months: zeros }, none: zeros },
				products: { total: months, top: [{ name: "Panier", fqn: null, months }], others: { count: 0, months: zeros }, none: zeros }
			});

			const sales = new TownSales(sold([0, 0, 80, 0, 0], [0, 60, 80, 0, 0]), treasury);

			const stop = month => (month + 1) * TownScene.MONTH - TownFlows.STOP;
			const near = (value, expected, margin) => Math.abs(value - expected) < margin;
			const fixed = values => values.map(value => Math.round(value * 100) / 100 || 0);
			// Avec un plan, sans immobilisation : le tracteur fait son tour le mois des 500 €. Sans récolte, la camionnette ne
			// part pas : `harvested` lui en donne une, qu elle va chercher le mois 1, charge le mois 2, quatre caisses, et
			// rapporte le mois 3, avec une vente chaque mois et le tracteur qui sort chaque mois, comme à la 7. Les pousseurs
			// vont tout l exercice à une planche au sud de la route du champ, au bout de son allée (`reaped`)
			const plan = (isMoving, bought = purchases, selling = sales, harvest = new TownHarvest([], selling, treasury.monthLength)) => TownVehicles.plan(bought, selling, treasury.months, treasury.monthLength, isMoving, [], true, harvest);
			const reaping = new TownSales(sold([8000, 8000, 8000, 8000, 8000]), treasury);
			const reaped = new TownHarvest([.5, 1.5].map(month => month * treasury.monthLength), reaping, treasury.monthLength, [{ start: 0, end: treasury.months * treasury.monthLength, bed: [-120, 20], alley: [[-120, TownField.MIDDLE], [-120, 20]] }]);
			// Une équipe de quatre sans portrait, comme à la fête de la maquette : avec la récolte, elle porte le bourg du plan au
			// plafond des vingt-deux personnes que les mesures de passage parcourent
			const team = Array(4).fill(null);
			const harvested = isMoving => {
				const bought = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: zeros, out: [500, 500, 500, 500, 500] }], treasury);
				return plan(isMoving, bought, reaping, reaped);
			};
		';

	}

	/**
	 * Le mouvement d'un véhicule, sans rien du bourg : un trajet prend la longueur de ses droites et de ses arcs, son cap
	 * tourne dans un coin sans à-coup, il se prolonge tout droit au-delà de ses bouts, et une traite part et arrive à
	 * vitesse nulle. Deux coins droits écartés de deux rayons font un demi-tour.
	 */
	public function testMotionRoundsCornersAndStartsAndStopsStill(): void {

		$motion = $this->node(self::getVehiclesScript().'
			// Vers l est puis vers le sud : un quart de tour à droite, de rayon 2
			const path = TownMotion.getPath([[0, 0], [10, 0], [10, 10]], 2);
			const arc = Math.PI;

			// Un tracé en épingle : deux coins écartés de 4 m, pour un rayon de 2
			const pin = TownMotion.getPath([[0, 0], [10, 0], [10, 4], [0, 4]], 2);
			const reach = [];

			for(let distance = 0; distance <= pin.length; distance += .1) {
				reach.push(pin.at(distance)[0]);
			}

			// Une droite plus courte que deux tangentes : entière pour le coin du départ ou de l arrivée, par moitié entre deux coins
			const short = [[[0, 0], [1.5, 0], [1.5, 10]], [[1.5, 10], [1.5, 0], [0, 0]], [[0, 0], [10, 0], [10, 2], [0, 2]]].map(points => TownMotion.getPath(points, 2).length);

			// Vers l ouest puis vers le nord : le cap, lu -π à l ouest et π/2 au nord, franchit π sans repasser par l est
			const west = TownMotion.getPath([[10, 0], [0, 0], [0, -10]], 2);
			const wrap = Math.max(...Array.from({ length: 400 }, (_, step) => {
				const turn = west.at((step + 1) * west.length / 400)[2] - west.at(step * west.length / 400)[2];
				return Math.abs(Math.atan2(Math.sin(turn), Math.cos(turn)));
			}));
			const heading = Array.from({ length: 400 }, (_, step) => Math.cos(west.at(step * west.length / 400)[2]));

			const eased = Array.from({ length: 101 }, (_, step) => TownMotion.ease(step / 100, TownMotion.RAMP));

			process.stdout.write(JSON.stringify({
				length: [path.length, 16 + arc],
				ends: [fixed(path.at(0)), fixed(path.at(path.length))],
				// Un arc se parcourt par ses cordes, un rien plus courtes que lui : sa sortie se lit à la longueur du trajet
				corner: [fixed(path.at(8)), path.at(8 + arc / 2)[2], fixed(path.at(path.length - 8))],
				beyond: [fixed(path.at(-3)), fixed(path.at(path.length + 3))],
				steps: Math.max(...Array.from({ length: 200 }, (_, step) => Math.abs(path.at((step + 1) * path.length / 200)[2] - path.at(step * path.length / 200)[2]))),
				distance: [path.getDistance([0, 0]), near(path.getDistance([10, 10]), path.length, 1e-9), near(path.getDistance([10, 2]), 8 + arc, .02)],
				pin: [near(pin.length, 8 + 2 * arc + 8, .03), Math.max(...reach), fixed(pin.at(pin.length).slice(0, 2)), Math.abs(pin.at(pin.length)[2])],
				short: [near(short[0], 1.5 * arc / 2 + 8.5, .03), near(short[1], short[0], 1e-9), near(short[2], 18 + arc, .03)],
				wrap: [wrap, Math.max(...heading)],
				ease: [eased[0], eased[50], eased[100]],
				still: [TownMotion.ease(.001, TownMotion.RAMP) / .001, (1 - TownMotion.ease(.999, TownMotion.RAMP)) / .001],
				cruise: (TownMotion.ease(.6, TownMotion.RAMP) - TownMotion.ease(.4, TownMotion.RAMP)) / .2,
				rising: eased.every((value, step) => step === 0 || value >= eased[step - 1]),
				outside: [TownMotion.ease(-1, TownMotion.RAMP), TownMotion.ease(2, TownMotion.RAMP)]
			}));
		');

		$this->assertTrue(abs($motion['length'][0] - $motion['length'][1]) < 0.02, 'un trajet mesure ses droites et son arc : 8 m, un quart de cercle de 2 m de rayon, 8 m');
		$this->assertEquals([[0, 0, 0], [10, 10, -1.57]], $motion['ends'], 'il part de son premier point, cap à l\'est, et finit au dernier, cap au sud');
		$this->assertEquals([[8, 0, 0], [10, 2, -1.57]], [$motion['corner'][0], $motion['corner'][2]], 'l\'arc commence et finit à un rayon du coin, tangent à ses deux droites');
		$this->assertTrue(abs($motion['corner'][1] + M_PI / 4) < 0.01, 'au milieu du coin, le cap est à mi-chemin des deux droites');
		$this->assertTrue($motion['steps'] < 0.05, 'le cap ne saute nulle part le long du trajet');
		$this->assertEquals([[-3, 0, 0], [10, 13, -1.57]], $motion['beyond'], 'avant le départ et après l\'arrivée, le trajet se prolonge tout droit');
		$this->assertEquals([0, TRUE, TRUE], $motion['distance'], 'la distance d\'un point du tracé se retrouve, à ses bouts comme à la sortie d\'un arc');

		$this->assertTrue($motion['pin'][0], 'deux coins écartés de deux rayons gardent chacun leur rayon');
		$this->assertTrue(abs($motion['pin'][1] - 10) < 0.01, 'le demi-tour reste en deçà de ses deux coins');
		$this->assertEquals([0, 4], $motion['pin'][2], 'et ramène sur la droite parallèle');
		$this->assertTrue(abs($motion['pin'][3] - M_PI) < 0.01, 'cap inversé');

		$this->assertEquals([TRUE, TRUE, TRUE], $motion['short'], 'une droite trop courte pour le rayon se donne entière au coin du départ, entière à celui de l\'arrivée, et par moitié à deux coins qui se la partagent');
		$this->assertTrue($motion['wrap'][0] < 0.05 and $motion['wrap'][1] < 0.01, 'un cap qui franchit π tourne par le plus court, sans jamais regarder vers l\'est');

		$this->assertEquals([0, 0.5, 1], $motion['ease'], 'une traite va de son départ à son arrivée, à mi-chemin à mi-temps');
		$this->assertTrue($motion['still'][0] < 0.001 and $motion['still'][1] < 0.001, 'elle part et arrive à vitesse nulle');
		$this->assertTrue(abs($motion['cruise'] - 1 / (1 - $motion['ease'][1] / 2)) < 0.001, 'et tient entre les deux sa vitesse de croisière, que les deux rampes relèvent');
		$this->assertTrue($motion['rising'], 'sans jamais reculer');
		$this->assertEquals([0, 1], $motion['outside'], 'hors de sa durée, elle est à un de ses bouts');

	}

	/**
	 * Les passages de l'exercice : le camion fait un passage chaque mois (FLX-76), le tracteur le seul mois qui règle
	 * 500 €, tous finis avant l'instant où la scène s'arrête sur le mois, le tracteur arrivé au quai après que le camion a
	 * posé sa palette. Le camion ne décharge que le mois qui règle un achat : un mois sans achat, il sort, mais aucune
	 * palette ne descend de son hayon (Q6). Sous `prefers-reduced-motion`, rien ne sort. Sans récolte, la camionnette reste
	 * au rond des clients.
	 */
	public function testVehiclesLeaveEveryMonthAndUnloadOnlyWhenPaid(): void {

		$vehicles = $this->node(self::getVehiclesScript().'
			const describe = vehicles => Object.fromEntries(Object.entries(vehicles).map(([key, vehicle]) => {

				const { path, trips } = vehicle;
				// La camionnette n a pas de part du mois : ses courses tiennent chacune dans le sien (`TownVehicles.RUNS`)
				const [from, to] = (key === TownVehicles.VAN) ? [0, 1] : TownVehicles.ROUTES[key].window;
				const rest = fixed(path.at(0));

				return [key, {
					months: trips.map(trip => Math.floor(trip.start / treasury.monthLength)),
					inside: trips.every(trip => {
						const month = Math.floor(trip.start / treasury.monthLength) * treasury.monthLength;
						return trip.start >= month + from * treasury.monthLength - 1e-9 && trip.start + trip.duration <= month + to * treasury.monthLength + 1e-9;
					}),
					sequenced: trips.every((trip, index) => index === 0 || trip.start >= trips[index - 1].start + trips[index - 1].duration - 1e-9),
					// Le bout d un trajet en boucle est sa place de repos : deux distances, un seul endroit
					chained: trips.every((trip, index) => index === 0 || fixed(path.at(trip.from).slice(0, 2)).join() === fixed(path.at(trips[index - 1].to).slice(0, 2)).join()),
					// À l instant où la scène s arrête sur un mois, et un rien avant
					stops: [0, 1, 2, 3].map(month => fixed(TownVehicles.placeAt(vehicle, stop(month))[0])),
					still: [0, 1, 2, 3].every(month => TownMotion.driveAt(trips, stop(month)) === TownMotion.driveAt(trips, stop(month) - .5)),
					rest,
					// Le bout de sa première traite, celui où il attend en un aller par mois
					far: fixed(path.at(trips[0]?.to ?? 0)),
					// Le bout de la deuxième, celui où le camion attend après son demi-tour, et de la troisième, celui où il
					// attend devant le dépôt avant d y reculer
					turned: fixed(path.at(trips[1]?.to ?? 0)),
					returned: fixed(path.at(trips[2]?.to ?? 0)),
					between: trips.length > 0 && fixed(TownVehicles.placeAt(vehicle, trips[0].start + trips[0].duration / 2)[0]).join() !== rest.join(),
					opened: [0, 1, 2, 3].map(month => Array.from({ length: treasury.monthLength * 10 }, (_, step) => TownVehicles.getOpening(vehicle, month * treasury.monthLength + step / 10)).some(opening => opening > 0))
				}];

			}));

			// La palette, du hayon du camion au hangar du stock, lue chaque dixième de seconde de chaque mois. Elle ne quitte le
			// hayon que dans les mains du magasinier (`TownPeople.bear()`), qui n en porte aucune sans tracteur pour la reprendre
			const pallets = planned => {
				TownPeople.bear(TownPeople.getPerson(TownPeople.CAST[TownPeople.TENDER], ...TownPeople.getPost(TownPeople.TENDER, () => null), true), planned, treasury.monthLength);
				const hauls = (planned.tractor.bearer === null) ? [] : planned.tractor.bearer.hauls;
				return [0, 1, 2, 3].map(month => Array.from({ length: treasury.monthLength * 10 }, (_, step) => month * treasury.monthLength + step / 10).some(time => hauls.some(haul => TownVehicles.getLoad(haul.entry, haul, time, planned.truck.open) !== null)));
			};

			const round = plan(true);
			const windows = Object.fromEntries(Object.entries(TownVehicles.ROUTES).filter(([key]) => key !== TownVehicles.VAN).map(([key, { window }]) => [key, window]));

			// La palette que le tracteur vient prendre au quai est au bout du hayon avant que le tracteur y arrive
			const after = round.tractor.cargo.length > 0 && round.tractor.cargo.every(({ ready, load }) => ready < load);

			TownVehicles.IS_ROUND = false;
			const oneWay = plan(true);
			TownVehicles.IS_ROUND = true;

			process.stdout.write(JSON.stringify({
				round: describe(round),
				oneWay: describe(oneWay),
				reduced: describe(plan(false)),
				noQuay: describe(plan(true, idle, sales)),
				pallets: [pallets(round), pallets(plan(true, idle, sales))],
				windows,
				after,
				paid: [0, 1, 2, 3].map(month => purchases.isPaid(month)),
				sold: [[0, 1, 2, 3].map(month => sales.isSold(month)), new TownSales(null, treasury).isSold(2), new TownSales(sold([0, 0, -80, 0]), treasury).isSold(2)]
			}));
		');

		$this->assertEquals([[FALSE, TRUE, FALSE, TRUE], [[FALSE, FALSE, TRUE, FALSE], FALSE, FALSE]], [$vehicles['paid'], $vehicles['sold']], 'un mois compte pour le camion quand il règle une pièce d\'une famille du quai, pour la camionnette quand une vente y est livrée : ni sans vente, ni sur un avoir');

		$round = $vehicles['round'];

		$this->assertEquals([[0, 0, 0, 0, 1, 1, 1, 1, 2, 2, 2, 2, 3, 3, 3, 3, 4, 4, 4, 4], [1, 1], []], [$round['truck']['months'], $round['tractor']['months'], $round['van']['months']], 'un passage chaque mois pour le camion, en quatre traites, l\'aller, la marche arrière de son demi-tour sur la place, le retour et la marche arrière qui le gare au rideau du dépôt, un en deux traites le mois des 500 € pour le tracteur ; la camionnette, sans récolte, ne part dans aucun');
		$this->assertEquals([FALSE, TRUE, FALSE, FALSE], $vehicles['pallets'][0], 'la palette ne descend du hayon que les mois qui règlent au moins 500 € : un mois sans achat, ou de 300 €, rien n\'est déchargé');
		$this->assertEquals([TRUE, TRUE, TRUE, TRUE], $round['truck']['opened'], 'le hayon s\'abat chaque mois, à vide un mois sans achat');

		foreach(['truck', 'tractor'] as $key) {

			$this->assertTrue($round[$key]['inside'], $key.' : chaque passage tient dans sa part du mois');
			$this->assertTrue($round[$key]['chained'], $key.' : une traite part d\'où la précédente est arrivée');
			$this->assertTrue($round[$key]['sequenced'], $key.' : et jamais avant qu\'elle soit finie');
			$this->assertTrue($round[$key]['between'], $key.' : au milieu de sa première traite, il a quitté sa place');
			$this->assertTrue($round[$key]['still'], $key.' : à l\'instant où la scène s\'arrête sur un mois, il ne roule pas');
			$this->assertEquals(array_fill(0, 4, $round[$key]['rest']), $round[$key]['stops'], $key.' : et il est à sa place de repos, quel que soit le mois');
			$this->assertTrue($vehicles['windows'][$key][0] >= 0 and $vehicles['windows'][$key][1] <= 0.85, $key.' : son passage commence dans le mois et finit avant 85 % du mois');

		}

		$this->assertEquals([[-60.42, -34.16, -1.57], [-64.82, -6.5, 0], [36, 22, -3.14]], [$round['truck']['rest'], $round['tractor']['rest'], $round['van']['rest']], 'les places de repos : le camion au dépôt, cap au sud, le cul contre le rideau, le tracteur au nord de sa raquette devant le hangar du stock, cap à l\'est, la camionnette au rond des clients, nez à l\'ouest, ses portes vers l\'étal');
		$this->assertEquals(array_fill(0, 4, $round['van']['rest']), $round['van']['stops'], 'la camionnette y reste, quel que soit le mois');
		$this->assertTrue($vehicles['after'], 'le tracteur arrive au quai après que la palette du même mois a atteint le bout du hayon');

		$this->assertEquals([[], [], []], [$vehicles['reduced']['truck']['months'], $vehicles['reduced']['tractor']['months'], $vehicles['reduced']['van']['months']], 'en mouvement réduit, aucun véhicule ne sort');
		$this->assertEquals(array_fill(0, 4, $round['truck']['rest']), $vehicles['reduced']['truck']['stops'], 'et le camion reste garé');
		$this->assertEquals($round['truck']['months'], $vehicles['noQuay']['truck']['months'], 'sans famille au quai, le camion sort quand même chaque mois');
		$this->assertEquals([FALSE, FALSE, FALSE, FALSE], $vehicles['pallets'][1], 'mais ne décharge rien');

		$oneWay = $vehicles['oneWay'];

		$this->assertEquals([[0, 1, 2, 3, 4], [1], []], [$oneWay['truck']['months'], $oneWay['tractor']['months'], $oneWay['van']['months']], 'en un aller par mois, une traite chaque mois de sortie');

		foreach(['truck', 'tractor', 'van'] as $key) {
			$this->assertTrue($oneWay[$key]['inside'] and $oneWay[$key]['chained'] and $oneWay[$key]['still'], $key.' : dans sa part du mois, d\'un arrêt au suivant, immobile à l\'arrêt de la scène');
		}

		$this->assertEquals([$oneWay['truck']['far'], $oneWay['truck']['turned'], $oneWay['truck']['returned'], $round['truck']['rest']], $oneWay['truck']['stops'], 'le camion attend alors sur la place, y fait la marche arrière de son demi-tour le mois suivant, rentre devant le dépôt le troisième et recule au rideau le quatrième');
		$this->assertTrue(abs($oneWay['truck']['far'][0] + 16.8) < .02 and abs($oneWay['truck']['far'][1] - 19) < .02 and abs($oneWay['truck']['far'][2]) === 3.14, 'au bord ouest de la place, cap à l\'ouest ('.json_encode($oneWay['truck']['far']).')');

	}

	/**
	 * Devant le hangar, la camionnette ne passe dans rien : d'un bout à l'autre de son trajet, aucun point de son contour
	 * n'approche à moins de 30 cm du tas du stock, rangé au hangar (`TownStock.FROM_DOOR`), ni du tas de la récolte, et ni
	 * l'un ni l'autre tas ne touche le second ni celui qui charge. Du hangar, elle reste à 10 cm : elle recule jusqu'à sa
	 * façade, ses portes arrière dans la baie, où se charge la récolte (décidé le 2026-10-31).
	 */
	public function testVanClearsTheHangarAndBothPiles(): void {

		$van = $this->node(self::getVehiclesScript().'
			const { TownStock } = new Function(readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townLedger.js').', "utf8") + "; return { TownStock };")();
			const common = JSON.parse(readFileSync('.json_encode(LIME_DIRECTORY.'/base/scene/static/model/models.json').', "utf8")).models;
			const town = JSON.parse(readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/model/models.json').', "utf8")).models;

			// L emprise d une boite posée, `[ouest, est, nord, sud]`
			const rectangle = ([x, z], [[minX, , minZ], [maxX, , maxZ]], scale) => [x + minX * scale, x + maxX * scale, z + minZ * scale, z + maxZ * scale];
			const union = rectangles => [0, 1, 2, 3].map(side => ((side % 2 === 0) ? Math.min : Math.max)(...rectangles.map(edges => edges[side])));
			const gap = ([x, z], [west, east, north, south]) => Math.hypot(Math.max(west - x, 0, x - east), Math.max(north - z, 0, z - south));
			const apart = (first, second) => Math.hypot(Math.max(second[0] - first[1], 0, first[0] - second[1]), Math.max(second[2] - first[3], 0, first[2] - second[3]));

			const door = TownField.getHangarDoor(common);
			const corner = [door[0] + TownStock.FROM_DOOR[0], door[1] + TownStock.FROM_DOOR[1]];
			const stock = union(Array.from({ length: TownStock.FRONT * TownStock.ROWS }, (_, index) => {
				const [x, , z] = TownStock.getSpot(corner, index);
				return rectangle([x, z], town[TownStock.MODEL].box, TownStock.SCALE);
			}));

			// Les caisses de la récolte, comme `TownHarvest.mount()` les pose
			const [[minX], [maxX]] = common.caisse.box;
			const scale = TownVehicles.CRATE / (maxX - minX) * TownPeople.SCALE;
			const size = [0, 1, 2].map(axis => (common.caisse.box[1][axis] - common.caisse.box[0][axis]) * scale * TownHarvest.GAP);
			const pile = union(Array.from({ length: TownHarvest.MOST }, (_, index) => {
				const [x, , z] = TownHarvest.getPileSpot(size, index);
				return rectangle([x, z], common.caisse.box, scale);
			}));

			const { model, at, scale: hangarScale } = TownField.HANGAR;
			const hangar = rectangle(at, common[model].box, hangarScale);

			// Le contour de la camionnette tous les 10 cm de son trajet, à 25 cm près
			const { path } = harvested(true).van;
			const [[west, , north], [east, , south]] = common.utilitaire.box;
			const outline = [];
			for(let along = west; along <= east + 1e-9; along += (east - west) / 18) {
				outline.push([along, north], [along, south]);
			}
			for(let across = north; across <= south + 1e-9; across += (south - north) / 7) {
				outline.push([west, across], [east, across]);
			}

			const nearest = { hangar: Infinity, stock: Infinity, pile: Infinity };

			for(let distance = 0; distance <= path.length; distance += .1) {
				const [x, z, yaw] = path.at(distance);
				for(const [along, across] of outline) {
					const point = [x + (along * Math.cos(yaw) + across * Math.sin(yaw)) * TownVehicles.SCALES.utilitaire, z + (across * Math.cos(yaw) - along * Math.sin(yaw)) * TownVehicles.SCALES.utilitaire];
					nearest.hangar = Math.min(nearest.hangar, gap(point, hangar));
					nearest.stock = Math.min(nearest.stock, gap(point, stock));
					nearest.pile = Math.min(nearest.pile, gap(point, pile));
				}
			}

			process.stdout.write(JSON.stringify({ nearest, piles: apart(stock, pile), loader: gap(TownPeople.POSTS.loader.at, stock) }));
		');

		foreach($van['nearest'] as $what => $distance) {
			$this->assertTrue($distance > (($what === 'hangar') ? .1 : .3), 'la camionnette passe à '.round($distance, 2).' m au plus près de '.$what);
		}

		$this->assertTrue($van['piles'] > 0, 'le tas du stock ne touche pas celui de la récolte (à '.round($van['piles'], 2).' m)');
		$this->assertTrue($van['loader'] > 1, 'celui qui charge se tient à '.round($van['loader'], 2).' m du tas du stock');

	}

	/**
	 * Le camion ne passe dans rien : d'un bout à l'autre de son trajet, que l'aller et le retour parcourent tous deux,
	 * aucun point de son contour n'entre dans la boite d'un bâtiment, hors celle du dépôt, qui en tient la cour où il se
	 * gare, ni dans l'emprise d'un tas du quai, et tous restent sur le plateau. Un tas se pose sur l'axe de la dalle du quai et monte sans s'élargir : les huit familles donnent
	 * donc l'emprise de tous, à 16 m comme à une couche, au nord du plateau.
	 */
	public function testTruckTouchesNothingAlongItsWholePath(): void {

		$truck = $this->node(self::getVehiclesScript().'
			const { TownQuay } = new Function("document", source + "; return { TownQuay };")(document);

			const read = file => JSON.parse(readFileSync(file, "utf8")).models;
			const town = read('.json_encode(LIME_DIRECTORY.'/accounting/town/static/model/models.json').');
			const common = read('.json_encode(LIME_DIRECTORY.'/base/scene/static/model/models.json').');

			// Le contour du camion dans son repère, un point tous les 25 cm, à sa taille
			const [[back, , left], [front, , right]] = common[TownVehicles.ROUTES.truck.models[0]].box.map(corner => corner.map(length => length * TownVehicles.SCALES[TownVehicles.ROUTES.truck.models[0]]));
			const outline = [];

			for(let along = back; along <= front; along += .25) {
				outline.push([along, left], [along, right]);
			}

			for(let across = left; across <= right; across += .25) {
				outline.push([back, across], [front, across]);
			}

			outline.push([front, left], [front, right]);

			// Les bâtiments, par la boite cuite de leur modèle, posée à leur place, à leur taille et à leur cap
			const walls = Object.entries(TownScene.PLACES).filter(([, place]) => place.model !== null).map(([name, { model, at: [x, z], turn, scale }]) => {
				const [[minX, , minZ], [maxX, , maxZ]] = town[model].box;
				const corners = [[minX, minZ], [maxX, maxZ]].map(([cornerX, cornerZ]) => [x + (cornerX * Math.cos(turn) + cornerZ * Math.sin(turn)) * scale, z + (cornerZ * Math.cos(turn) - cornerX * Math.sin(turn)) * scale]);
				return Object.assign([Math.min(corners[0][0], corners[1][0]), Math.max(corners[0][0], corners[1][0]), Math.min(corners[0][1], corners[1][1]), Math.max(corners[0][1], corners[1][1])], { name });
			});

			// La boite du dépôt en tient la cour, où le camion tourne et se gare le cul contre le rideau : son écart au dépôt se
			// mesure sur la géométrie de celui-ci, tout l exercice (Vehicles, `testTruckBacksUpToTheShutter()`), pas sur sa boite
			const kept = walls.filter(wall => wall.name !== TownPurchases.PLACE);

			// Les tas d un quai à huit familles, posés comme `TownQuay` les pose : deux objets de front et deux de fond autour de leur
			// centre. Le quai suit la ligne de la trésorerie : il se compte à son plancher, avec un plan, et à celle d une structure
			// sans plan
			const { TownTreasuryCurve } = new Function("document", source + "; return { TownTreasuryCurve };")(document);
			const lines = [TownScene.PLATEAU[3] + TownTreasuryCurve.FOOT, TownTreasuryCurve.getLine(null, [0, 0]).line];
			const families = Object.values(TownQuay.FAMILIES);
			const piles = lines.flatMap(line => {

				const [quayWest, quayEast, quayNorth, quaySouth] = TownQuay.getBase(line);
				const step = (quayEast - quayWest - 2 * TownQuay.MARGIN) / families.length;
				return families.map((slug, index) => {
					const [[minX, , minZ], [maxX, , maxZ]] = town[slug].box;
					const x = quayEast - TownQuay.MARGIN - step * (index + .5);
					const z = (quayNorth + quaySouth) / 2;
					const along = (maxX - minX) * TownQuay.SCALE + TownQuay.GAP;
					const across = (maxZ - minZ) * TownQuay.SCALE + TownQuay.GAP;
					return [x - along, x + along, z - across, z + across];
				});
			});

			// L écart d un point à un rectangle [ouest, est, nord, sud] : négatif dedans
			const gap = ([x, z], [west, east, north, south]) => {
				const outX = Math.max(west - x, x - east);
				const outZ = Math.max(north - z, z - south);
				return (outX < 0 && outZ < 0) ? Math.max(outX, outZ) : Math.hypot(Math.max(outX, 0), Math.max(outZ, 0));
			};

			// Le bord du plateau tel qu il se dessine : chaque coin arrondi par ses cordes, pas par sa courbe
			const [west, east, north, south] = TownScene.PLATEAU;
			const corner = TownScene.PLATEAU_CORNER;
			const bend = ([fromX, fromZ], [byX, byZ], [toX, toZ]) => Array.from({ length: TownScene.PLATEAU_CHORDS + 1 }, (_, step) => step / TownScene.PLATEAU_CHORDS).map(k => [(1 - k) ** 2 * fromX + 2 * k * (1 - k) * byX + k ** 2 * toX, (1 - k) ** 2 * fromZ + 2 * k * (1 - k) * byZ + k ** 2 * toZ]);
			const rim = [
				...bend([west, north + corner], [west, north], [west + corner, north]),
				...bend([east - corner, north], [east, north], [east, north + corner]),
				...bend([east, south - corner], [east, south], [east - corner, south]),
				...bend([west + corner, south], [west, south], [west, south - corner])
			];

			// L écart d un point au bord du plateau : négatif dehors
			const inland = ([x, z]) => {

				let inside = false;
				let nearest = Infinity;

				rim.forEach(([fromX, fromZ], index) => {

					const [toX, toZ] = rim[(index + 1) % rim.length];

					if((fromZ > z) !== (toZ > z) && x < fromX + (toX - fromX) * (z - fromZ) / (toZ - fromZ)) {
						inside = (inside === false);
					}

					const k = Math.min(1, Math.max(0, ((x - fromX) * (toX - fromX) + (z - fromZ) * (toZ - fromZ)) / ((toX - fromX) ** 2 + (toZ - fromZ) ** 2)));

					nearest = Math.min(nearest, Math.hypot(x - fromX - (toX - fromX) * k, z - fromZ - (toZ - fromZ) * k));

				});

				return inside ? nearest : -nearest;

			};

			// Les chaussées qui portent le camion : son tour, du dépôt à la place, et la place, où il s arrête
			const roads = TownRoads.getEarth(["depot"]);
			const carried = point => roads.some(piece => TownRoads.getGap(piece, point) <= 0);

			const { path } = plan(true).truck;

			const margins = { wall: Infinity, pile: Infinity, edge: Infinity };
			let steps = 0;
			let offRoad = 0;

			// Compté en pas entiers et borné par la longueur : l arrêt, où le camion serre le bord, est lu lui aussi
			const last = Math.ceil(path.length / .1);

			for(let step = 0; step <= last; step++) {

				const [x, z, yaw] = path.at(Math.min(path.length, step * .1));

				for(const [along, across] of outline) {

					const point = [x + Math.cos(yaw) * along + Math.sin(yaw) * across, z - Math.sin(yaw) * along + Math.cos(yaw) * across];

					margins.wall = Math.min(margins.wall, ...kept.map(wall => gap(point, wall)));
					margins.pile = Math.min(margins.pile, ...piles.map(pile => gap(point, pile)));
					margins.edge = Math.min(margins.edge, inland(point));

					if(carried(point) === false) {
						offRoad++;
					}

				}

				steps++;

			}

			const rest = path.at(0);
			const far = path.at(path.length);

			process.stdout.write(JSON.stringify({
				// Arrondies vers le bas : une marge de 0,9985 m ne passe pas pour 1 m
				margins: Object.fromEntries(Object.entries(margins).map(([key, margin]) => [key, Math.floor(margin * 1000) / 1000])),
				steps, length: path.length, walls: walls.length, piles: piles.length,
				rest: fixed(rest), far: fixed(far),
				offRoad
			}));
		');

		$this->assertEquals([7, 16], [$truck['walls'], $truck['piles']], 'les sept bâtiments du bourg, banque et malle comprises, et les huit familles du quai, à ses deux lignes, sont mesurés');
		$this->assertTrue($truck['steps'] > $truck['length'] * 9, 'le trajet est parcouru tous les 10 cm, pas seulement à ses bouts');

		$this->assertTrue($truck['margins']['wall'] >= 1, 'aucun point du camion à moins de 1 m de la boite d\'un bâtiment, débord de toit compris : '.$truck['margins']['wall'].' m');
		$this->assertTrue($truck['margins']['pile'] >= 1, 'ni à moins de 1 m de l\'emprise d\'un tas du quai : '.$truck['margins']['pile'].' m');
		$this->assertTrue($truck['margins']['edge'] >= 1, 'ni à moins de 1 m du bord du plateau, coins arrondis compris : '.$truck['margins']['edge'].' m');

		$this->assertEquals($truck['rest'], $truck['far'], 'le tour se referme : le camion rentre à sa place de repos, au cap de son départ');
		$this->assertEquals(0, $truck['offRoad'], 'd\'un bout à l\'autre, aucun point de son contour ne quitte une chaussée, nez et coins compris');

	}

	/**
	 * Pendant la clôture, tout ce qui vit dans l'année reste au soir de son dernier jour, l'étalage compris, et seul le
	 * résultat avance, à la part de la clôture. L'étiquette d'un lieu prend de lui, à chaque image, s'il est à 0 € et
	 * si la clôture change sa ligne ; celle qui n'est pas d'un lieu garde ce qu'elle est.
	 */
	public function testClosingKeepsTheYearAtItsLastEvening(): void {

		$frame = $this->node(self::getVehiclesScript().'
			const read = {};
			const state = { label: "state", kept: false, empty: false };
			const pig = { label: "pig", kept: true, empty: false };
			const still = { update() {}, updateIdle() {}, updateJuggle() {}, updateWave() {}, updateJolt() {}, updateLeap() {}, render() {}, bringBack() {}, getSize: () => ({ width: 400, height: 300 }), getDistance: () => 600 };
			// Un camion qui ne sort pas : le rideau du dépôt reste levé
			const parked = { ...still, vehicles: { [TownVehicles.UNLOAD]: { path: { length: 0 }, trips: [] } } };
			const at = (name, index) => ({ ...still, update(...values) { read[name] = values[index]; } });

			const scene = Object.assign(Object.create(TownScene.prototype), {
				played: { watch() {}, tick() {}, at: (key, time) => time, getRising: () => Infinity },
				hoverPoint: null, hovered: null, address: { measure: false, wait: 0 },
				scene: { fog: {} },
				tags: [state, pig],
				playing: false, closes: true, headSeason: null, month: 3, spreadAt: null, keepResultRoom() {}, followCamera() {}, showConvoys: (time, closing) => read.convoys = [time, closing, read.curve !== undefined], spread: () => [], growPlates() {}, hidePlatesUnderBands() {}, bubbles: { write() {}, update: () => [] }, star: { update() {} }, overlays: [], getBubbleBoxes: () => [], showClosing() {}, monthsRow: { style: { setProperty() {} } },
				treasury: { months: 4, duration: 4 * TownScene.MONTH, balanceAt(time) { read.treasury = time; return 0; }, levelAt: () => 0 },
				result: { resultAt(time, closing) { read.result = [time, closing]; return 0; } },
				readPlace: (place, time, closing) => read.places = [time, closing],
				pig: at("pig", 2), wind: still, places: { update: reader => reader("customers"), find: label => (label === "state") ? { empty: true, closingChangesLine: true } : undefined }, coins: at("coins", 0), curve: { update: (time, text, negative, closing) => read.curve = [time, closing] },
				quay: at("quay", 0), treasuryCurve: at("treasuryCurve", 0), stall: at("stall", 0), season: { ...at("season", 0), date: "2026-04-30" }, balloon: at("balloon", 1),
				lightning: still, veil: null, controls: still, labels: still, renderer: still, harvest: { update() {} }, gates: [], vehicles: { ...at("vehicles", 0), vehicles: parked.vehicles }, people: at("people", 0), animals: still, decor: still, trees: still,
				field: null, loaded: true,
				format: new Intl.NumberFormat("fr"), signed: new Intl.NumberFormat("fr")
			});

			scene.time = scene.getEnd();
			scene.frame(0);

			process.stdout.write(JSON.stringify({ read, year: scene.getYearEnd(), end: scene.getEnd(), state: [state.kept, state.empty], pig: [pig.kept, pig.empty] }));
		');

		$year = $frame['year'];

		$this->assertTrue($frame['end'] > $year, 'la lecture d\'un exercice clos va au-delà de son année');

		foreach(['treasury', 'pig', 'coins', 'quay', 'treasuryCurve', 'stall', 'season', 'balloon', 'vehicles', 'people'] as $reader) {
			$this->assertEquals($year, $frame['read'][$reader], 'à la fin de la clôture, '.$reader.' lit le soir du dernier jour');
		}

		$this->assertEquals([$year, 1], $frame['read']['places'], 'les étiquettes des lieux aussi, à la part entière de la clôture');
		$this->assertEquals([$year, 1], $frame['read']['result'], 'le résultat lit la clôture entière');
		$this->assertEquals([$year, 1], $frame['read']['curve'], 'et sa courbe avec lui');
		$this->assertEquals([$year, 1, TRUE], $frame['read']['convoys'] ?? NULL, 'les convois aussi, après la courbe dont ils visent les volumes');

		$this->assertEquals([TRUE, TRUE], $frame['state'], 'l\'étiquette d\'un lieu dont la clôture change la ligne passe sur un bâtiment, et elle sait qu\'il est à 0 €');
		$this->assertEquals([TRUE, FALSE], $frame['pig'], 'la trésorerie, qui n\'est pas un lieu, garde ce qu\'elle est');

	}

	/**
	 * Une image : les véhicules sont mis à l'instant de la scène, et la paire commune ne se demande qu'une fois, après la
	 * première image rendue.
	 */
	public function testFrameMovesTheVehiclesAndParksThemOnce(): void {

		$frame = $this->node(self::getVehiclesScript().'
			const calls = [];
			const still = { update() {}, updateIdle() {}, updateJuggle() {}, updateWave() {}, updateJolt() {}, updateLeap() {}, render() {}, bringBack() {}, getSize: () => ({ width: 400, height: 300 }), getDistance: () => 600 };
			// Un camion qui ne sort pas : le rideau du dépôt reste levé
			const parked = { ...still, vehicles: { [TownVehicles.UNLOAD]: { path: { length: 0 }, trips: [] } } };

			const scene = Object.assign(Object.create(TownScene.prototype), {
				played: { watch() {}, tick() {}, at: (key, time) => time, getRising: () => Infinity },
				hoverPoint: null, hovered: null, address: { measure: false, wait: 0 },
				scene: { fog: {} },
				tags: [],
				time: stop(1), playing: false, closes: false, headSeason: null, month: 1, spreadAt: null, keepResultRoom() {}, followCamera() {}, showConvoys() {}, spread: () => [], growPlates() {}, hidePlatesUnderBands() {}, bubbles: { write() {}, update: () => [] }, star: { update() {} }, overlays: [], getBubbleBoxes: () => [], monthsRow: { style: { setProperty() {} } },
				treasury: { months: 4, duration: 4 * TownScene.MONTH, balanceAt: () => 0, levelAt: () => 0 }, result: { resultAt: () => 0 },
				pig: still, wind: still, places: still, coins: still, curve: still, quay: still, treasuryCurve: { ...still, followed: null }, stall: still, season: { ...still, date: "2026-02-27" }, balloon: still, lightning: still, veil: null, controls: still, labels: still,
				renderer: { render() { calls.push("render"); } },
				harvest: { update() {} }, gates: [], vehicles: { update(time) { calls.push(["vehicles", time]); }, vehicles: parked.vehicles },
				field: { plans: new Map(), show(date, path, camera, still) { calls.push(["show", date, still]); }, update(now) { calls.push(["field", now]); } },
				people: still, animals: still, decor: still, trees: still, populate() {}, dig() { calls.push("dig"); },
				park() { calls.push("park"); }, plant() { calls.push("plant"); }, sow() { calls.push("sow"); }, grow() { calls.push("grow"); },
				wait: { remove() { calls.push("wait"); } }, loaded: false,
				format: new Intl.NumberFormat("fr"), signed: new Intl.NumberFormat("fr")
			});

			scene.frame(0);
			scene.frame(16);

			process.stdout.write(JSON.stringify({ calls, time: stop(1), loaded: scene.loaded }));
		');

		$this->assertEquals([['show', '2026-02-27', TRUE], ['vehicles', $frame['time']], ['field', 0], 'render', 'wait', 'park', 'dig', 'plant', 'sow', 'grow', ['show', '2026-02-27', TRUE], ['vehicles', $frame['time']], ['field', 16], 'render'], $frame['calls'], 'chaque image met le champ au jour montré, d\'un coup à l\'arrêt, puis les véhicules à l\'instant de la scène et le champ à celui de l\'image avant de la rendre, l\'écran d\'attente se retire après la première, et la paire commune et le socle du champ ne se demandent qu\'après elle, une seule fois');
		$this->assertTrue($frame['loaded'], 'la scène retient qu\'elle a demandé');

	}

	/**
	 * Le champ suit le jour montré à chaque image, pendant la lecture comme à l'arrêt : la lecture le
	 * plante une étape par image, l'arrêt d'un coup, et lancer la lecture ne le plante plus en dehors d'une image.
	 */
	public function testFieldFollowsTheShownDayAtEachFrame(): void {

		$frame = $this->node(self::getVehiclesScript().'
			const shown = [];
			const still = { update() {}, updateIdle() {}, updateJuggle() {}, updateWave() {}, updateJolt() {}, updateLeap() {}, render() {}, bringBack() {}, getSize: () => ({ width: 400, height: 300 }), getDistance: () => 600 };
			// Un camion qui ne sort pas : le rideau du dépôt reste levé
			const parked = { ...still, vehicles: { [TownVehicles.UNLOAD]: { path: { length: 0 }, trips: [] } } };

			// La saison donne le jour montré à l\'instant de la scène, comme `TownSeason.update()`
			const season = { ...still, date: null, path: [.9, .8, .7], update(time) { this.date = "jour " + Math.floor(time * 100); } };

			const scene = Object.assign(Object.create(TownScene.prototype), {
				played: { watch() {}, tick() {}, at: (key, time) => time, getRising: () => Infinity },
				hoverPoint: null, hovered: null, address: { measure: false, wait: 0 },
				scene: { fog: {} },
				tags: [],
				time: TownScene.MONTH - .01, playing: true, closes: false, headSeason: null, last: 0, month: 0, spreadAt: null, keepResultRoom() {}, followCamera() {}, showConvoys() {}, spread: () => [], growPlates() {}, hidePlatesUnderBands() {}, bubbles: { write() {}, update: () => [] }, star: { update() {} }, overlays: [], getBubbleBoxes: () => [], speed: { factor: 1 }, monthsRow: { style: { setProperty() {} } },
				treasury: { months: 4, duration: 4 * TownScene.MONTH, balanceAt: () => 0, levelAt: () => 0 }, result: { resultAt: () => 0 },
				pig: still, wind: still, places: still, coins: still, curve: still, quay: still, treasuryCurve: { ...still, followed: null }, stall: still, season, balloon: still, lightning: still, veil: null, controls: still, labels: still,
				renderer: still, harvest: { update() {} }, gates: [], vehicles: parked, people: still, animals: still, decor: still, trees: still, populate() {}, showMonth() {},
				field: { plans: new Map(), show(date, path, camera, still) { shown.push([date, still, path === season.path]); }, update() {} },
				playButton: { classList: { add() {}, remove() {} }, contains: () => false }, pauseButton: { classList: { add() {}, remove() {} }, contains: () => false },
				loaded: true,
				format: new Intl.NumberFormat("fr"), signed: new Intl.NumberFormat("fr")
			});

			scene.frame(50);
			const playing = { month: scene.month, shown: [...shown], day: season.date };

			scene.play(false);
			scene.frame(60);
			const stopped = { shown: shown.slice(1), day: season.date };

			// Un mois choisi puis la lecture lancée : rien ne se plante avant l\'image
			scene.time = TownScene.MONTH * 2.5;
			scene.play(true);
			const beforeFrame = shown.length;
			scene.frame(70);
			const started = { shown: shown.slice(2), day: season.date };

			process.stdout.write(JSON.stringify({ playing, stopped, beforeFrame, started }));
		');

		$this->assertEquals(1, $frame['playing']['month'] ?? NULL, 'la lecture passe au mois suivant');
		$this->assertEquals([[$frame['playing']['day'] ?? '?', FALSE, TRUE]], $frame['playing']['shown'] ?? NULL, 'et le champ suit le jour montré, une étape par image, son chemin à la couleur de la saison');
		$this->assertEquals([[$frame['stopped']['day'] ?? '?', TRUE, TRUE]], $frame['stopped']['shown'] ?? NULL, 'la pause le plante d\'un coup au jour montré');
		$this->assertEquals(2, $frame['beforeFrame'] ?? NULL, 'lancer la lecture ne le plante pas hors d\'une image');
		$this->assertEquals([[$frame['started']['day'] ?? '?', FALSE, TRUE]], $frame['started']['shown'] ?? NULL, 'la lecture lancée le plante à l\'image suivante, au jour choisi');

	}

	/**
	 * L'attelage : la remorque est sur le trajet du tracteur, une longueur d'attelage derrière lui, son timon à son
	 * arrière. En ligne droite elle a son cap, dans un virage elle le suit.
	 */
	public function testTrailerFollowsItsTractorOnTheSamePath(): void {

		$hitch = $this->node(self::getVehiclesScript().'
			const { path } = plan(true).tractor;
			const [back, drawbar] = TownVehicles.HITCH.map((length, index) => length * TownVehicles.SCALES[TownVehicles.ROUTES.tractor.models[index]]);

			const at = distance => {

				const [[x, z, yaw], [towedX, towedZ, towedYaw]] = TownVehicles.placeAt({ path, trips: [], rest: distance }, 5);
				const [onPathX, onPathZ] = path.at(distance - back - drawbar);

				// L arrière du tracteur, et le bout du timon de la remorque
				const rear = [x - Math.cos(yaw) * back, z + Math.sin(yaw) * back];
				const tip = [towedX + Math.cos(towedYaw) * drawbar, towedZ - Math.sin(towedYaw) * drawbar];

				return {
					pose: [x, z, towedX, towedZ, towedYaw].map(value => Math.round(value * 1000) / 1000),
					onPath: Math.hypot(towedX - onPathX, towedZ - onPathZ),
					gap: Math.hypot(tip[0] - rear[0], tip[1] - rear[1]),
					turn: Math.abs(Math.atan2(Math.sin(towedYaw - yaw), Math.cos(towedYaw - yaw)))
				};

			};

			process.stdout.write(JSON.stringify({ length: back + drawbar, rest: at(0), street: at(100), loop: at(10), far: at(path.getDistance(TownVehicles.ROUTES.tractor.far)), end: at(path.length) }));
		');

		$this->assertEquals(7.76, round($hitch['length'], 3), 'la longueur de l\'attelage, l\'arrière du tracteur à sa taille et le timon à celle de la remorque');

		foreach(['rest', 'street', 'loop', 'far', 'end'] as $place) {
			$this->assertTrue($hitch[$place]['onPath'] < 1e-9, $place.' : la remorque est sur le trajet du tracteur');
		}

		$this->assertTrue($hitch['street']['gap'] < 0.001 and $hitch['street']['turn'] < 0.001, 'en ligne droite, sur la rue du sud, le timon touche l\'arrière du tracteur et la remorque a son cap');

		// Le tour est fermé et finit sur la boucle de sa raquette, où il commence : un mois qui reprend au début ne doit pas faire
		// sauter la remorque
		$this->assertEquals($hitch['end']['pose'], $hitch['rest']['pose'], 'la fin du tour pose l\'attelage où le début le prend');

		foreach(['loop', 'far'] as $place) {
			$this->assertTrue($hitch[$place]['turn'] > 0.5, $place.' : dans la boucle, la remorque n\'a pas le cap du tracteur');
			$this->assertTrue($hitch[$place]['gap'] < 0.5, 'et son timon reste à son arrière, à la corde de l\'arc près');
		}

	}

	/**
	 * La terre du bourg est celle de sa maquette, d'une seule source (`TownRoads.getEarth()`, `TownPlaces.getEarth()`). La
	 * place est une superellipse d'exposant 4, les sentiers, l'allée et le coin des clients ont les largeurs de la maquette,
	 * un rond ajoute sa marge à la boucle du véhicule. Chaque véhicule roule sur la terre de toute sa largeur, une bande
	 * garde sa largeur dans un coin, ce qu'un tracé brut ne fait pas, et chacun se tient sur son sol : de la terre sous ceux
	 * qui sont dessus, l'herbe sous les autres.
	 */
	public function testBourgGroundIsEarth(): void {

		$earth = $this->node(self::getVehiclesScript().'
			const all = Object.keys(TownRoads.PARTS);
			const roads = TownRoads.getEarth(all);
			const [x, z, a, b] = TownScene.PLAZA;

			// À 45°, une superellipse d exposant 4 passe à a · 0,841 et b · 0,841 du centre, un ovale à a · 0,707
			const corner = () => TownScene.getPlazaContour()[TownScene.PLAZA_POINTS / 8];
			const plaza = corner();
			const roundness = TownScene.PLAZA_ROUNDNESS;
			TownScene.PLAZA_ROUNDNESS = 2;
			const oval = corner();
			TownScene.PLAZA_ROUNDNESS = roundness;

			// Chaque véhicule, tous les 50 cm de son trajet, par son milieu et ses deux flancs, à la largeur cuite de son plus
			// large modèle. La camionnette descend la route du champ, qui n est pas une chaussée du bourg : elle s y juge
			// (`Field`), et ici sur le plateau, à l est du bout de la route. La raquette du tracteur est le gravier de la cour du
			// hangar du stock, que dessine le champ : elle s y juge aussi, et sort d ici
			const models = JSON.parse(readFileSync('.json_encode(LIME_DIRECTORY.'/base/scene/static/model/models.json').', "utf8")).models;
			const [[plateau]] = TownRoads.PARTS.field.ribbons[0];
			const [doorX, doorZ] = TownField.getHangarDoor(models);
			const [, , , [racketX, racketZ, racketReach]] = TownField.YARD.squares;
			const onRacket = ([pointX, pointZ]) => Math.hypot(pointX - doorX - racketX, pointZ - doorZ - racketZ) <= racketReach;
			const offEarth = earth => Object.fromEntries(Object.entries(plan(true)).map(([key, { path }]) => {
				const half = Math.max(...TownVehicles.ROUTES[key].models.map(slug => models[slug].box[1][2] * TownVehicles.SCALES[slug]));
				const distances = Array.from({ length: Math.floor(path.length / .5) + 1 }, (_, step) => step * .5).filter(distance => path.at(distance)[0] >= plateau && onRacket(path.at(distance)) === false);
				let off = 0;
				for(const distance of distances) {
					const [pointX, pointZ, yaw] = path.at(distance);
					const points = [[pointX, pointZ], [pointX + Math.sin(yaw) * half, pointZ + Math.cos(yaw) * half], [pointX - Math.sin(yaw) * half, pointZ - Math.cos(yaw) * half]];
					off += points.filter(point => TownRoads.getHeight(earth, point) === 0).length;
				}
				return [key, off];
			}));

			const off = offEarth(roads);

			// Les quatre roues de la camionnette à chacun de ses arrêts sur le plateau : le trajet ne se juge qu à ses points, par
			// son milieu et ses flancs, et à un arrêt la roue avant dépasse le dernier point de plus de deux mètres. Un arrêt de la
			// route se lit au point du trajet le plus proche, qui coupe un coin, au cap de son approche ; la place garée, à celui
			// que lui donne `placeAt()`
			const [vanSlug] = TownVehicles.ROUTES.van.models;
			const wheels = Object.entries(models[vanSlug].pivots).filter(([name]) => name.startsWith("roue")).map(([name, [along, , across]]) => [name, along * TownVehicles.SCALES[vanSlug], across * TownVehicles.SCALES[vanSlug]]);
			const vanPlanned = plan(true)[TownVehicles.VAN];
			const vanPath = vanPlanned.path;
			const vanSteps = Array.from({ length: Math.floor(vanPath.length / .05) + 1 }, (_, step) => step * .05);
			const stopped = new Set([TownVehicles.placeAt(vanPlanned, 0)[0], ...TownVehicles.ROUTES.van.stops.map(([stopX, stopZ]) => {
				const distance = vanSteps.reduce((best, step) => (Math.hypot(vanPath.at(step)[0] - stopX, vanPath.at(step)[1] - stopZ) < Math.hypot(vanPath.at(best)[0] - stopX, vanPath.at(best)[1] - stopZ)) ? step : best, 0);
				return [...vanPath.at(distance).slice(0, 2), vanPath.at(Math.max(0, distance - .05))[2]];
			})].filter(place => place[0] >= plateau && onRacket(place) === false).map(place => place.map(value => Math.round(value * 1000) / 1000).join()));
			const wheelsOff = [...stopped].flatMap(key => {
				const [pointX, pointZ, yaw] = key.split(",").map(Number);
				return wheels.filter(([, along, across]) => TownRoads.getHeight(roads, [pointX + along * Math.cos(yaw) + across * Math.sin(yaw), pointZ - along * Math.sin(yaw) + across * Math.cos(yaw)]) === 0).map(([name]) => name + " en " + key);
			});

			const margin = TownRoads.ROUND;
			TownRoads.ROUND = 0;
			const offTight = offEarth(TownRoads.getEarth(all));
			TownRoads.ROUND = margin;

			// L écart au tracé du milieu de chaque bord, pris tous les dixièmes de chacun de ses côtés : au plus près et au plus loin.
			// Il se prend au côté du milieu et à ses deux voisins, ceux qui partagent ses coins : le tour du tracteur repasse
			// par la rue du sud, et le côté qui en descend la croise
			const toSegment = ([pointX, pointZ], [fromX, fromZ], [toX, toZ]) => {
				const k = Math.min(1, Math.max(0, ((pointX - fromX) * (toX - fromX) + (pointZ - fromZ) * (toZ - fromZ)) / Math.max((toX - fromX) ** 2 + (toZ - fromZ) ** 2, 1e-12)));
				return Math.hypot(pointX - fromX - (toX - fromX) * k, pointZ - fromZ - (toZ - fromZ) * k);
			};
			const spread = (middle, sides) => {
				const gaps = [0, 1].flatMap(side => sides.slice(1).flatMap((to, index) => Array.from({ length: 11 }, (_, step) => {
					const [fromX, fromZ] = sides[index][side];
					const point = [fromX + (to[side][0] - fromX) * step / 10, fromZ + (to[side][1] - fromZ) * step / 10];
					return Math.min(...middle.slice(1).map((end, at) => toSegment(point, middle[at], end)).slice(Math.max(index - 1, 0), index + 2));
				})));
				return [Math.min(...gaps), Math.max(...gaps)];
			};

			const bands = roads.filter(({ shape }) => shape === "band").map(({ name, points, half }) => [name, half, ...spread(points, TownRoads.getSides(points, half))]);

			// Le tracé brut de la rue du sud, chaque coin sur le cap moyen de ses deux côtés, comme le fait un ruban
			const [line] = TownRoads.PARTS.south.lines;
			const raw = line.map(([pointX, pointZ], index) => {
				const [fromX, fromZ] = line[Math.max(index - 1, 0)];
				const [toX, toZ] = line[Math.min(index + 1, line.length - 1)];
				return [pointX, pointZ, Math.atan2(-(toZ - fromZ), toX - fromX)];
			});

			process.stdout.write(JSON.stringify({
				plaza: fixed([plaza[0] - x, z - plaza[1]]), oval: fixed([oval[0] - x, z - oval[1]]), expected: fixed([a * Math.SQRT1_2 ** .5, b * Math.SQRT1_2 ** .5]),
				paths: TownPlaces.PATHS, parvis: [TownPlaces.PARVIS, TownPlaces.PARVIS_DOOR], people: [TownPlaces.ALLEY, TownPlaces.QUEUE, TownPlaces.QUEUE_ROUND],
				// Une aire devant une porte (`yards`) a le rayon qu elle écrit, sans boucle de véhicule à suivre
				rounds: Object.fromEntries(roads.filter(({ shape, name }) => shape === "round" && name.includes(".round")).map(({ name, half }) => [name, half])),
				// La boucle de chaque rond, élargie de ce que la rue de son véhicule a de plus que les autres
				loops: Object.fromEntries(all.flatMap(part => TownRoads.PARTS[part].rounds.map((_, index) => [part + ".round" + index, TownVehicles.ROUTES[TownRoads.PARTS[part].vehicle].radius + (TownVehicles.ROUTES[TownRoads.PARTS[part].vehicle].width - TownRoads.WIDTH) / 2]))),
				off, offTight, stops: stopped.size, wheelsOff, bands, pinched: spread(raw, TownRoads.getSides(raw, TownRoads.WIDTH / 2)),
				// Le rayon et la demi-largeur d une rue, ceux de son véhicule, ou les siens sans véhicule, comme `getEarth()` les lit
				corners: Object.values(TownRoads.PARTS).flatMap(part => part.lines.filter(line => line.length > 2).map(() => (part.vehicle === null) ? [part.radius, part.half] : [TownVehicles.ROUTES[part.vehicle].radius, TownVehicles.ROUTES[part.vehicle].width / 2])),
				half: TownRoads.WIDTH / 2
			}));
		');

		$this->assertEquals($earth['expected'], $earth['plaza'], 'à 45°, la place passe à a · 0,841 et b · 0,841 de son centre, une superellipse d\'exposant 4');
		$this->assertDiffer($earth['expected'], $earth['oval'], 'un ovale, d\'exposant 2, n\'y passe pas : le relevé sait échouer');

		$this->assertEquals(['customers' => 5.6, 'suppliers' => 5.6, 'investments' => 5.6, 'associates' => 3.6, 'state' => 3, 'staff' => 2.6, 'bank' => 3.6, 'other' => 3], $earth['paths'], 'les sentiers ont les largeurs de la maquette (LARGEUR_DU_CHEMIN), sauf celui de l\'État, droit, qui garde 3 m, et « Autres », qu\'elle n\'a pas');
		$this->assertEquals([['investments' => 6, 'associates' => 5, 'state' => 6], 9], $earth['parvis'], 'les parvis ont les rayons de la maquette, à 9 m de la porte');
		$this->assertEquals([4.6, 8, 5.5], $earth['people'], 'l\'allée du vendeur et le coin des clients ont les largeurs de la maquette');

		foreach($earth['rounds'] as $name => $radius) {
			$this->assertEquals(round($earth['loops'][$name] + 3.6, 6), round($radius, 6), 'le rond '.$name.' est la boucle de son véhicule et la marge de la maquette');
		}

		$this->assertEquals(['truck' => 0, 'tractor' => 0, 'van' => 0], $earth['off'], 'chaque véhicule roule sur la terre de toute sa largeur, tout au long de son trajet sur le plateau');
		$this->assertTrue($earth['stops'] > 0, 'la camionnette s\'arrête sur le plateau, '.$earth['stops'].' places d\'arrêt');
		$this->assertEquals([], $earth['wheelsOff'], 'à chacun de ses arrêts sur le plateau, la camionnette a ses quatre roues sur la terre');
		$this->assertTrue($earth['offTight']['van'] > 0, 'des ronds réduits à la boucle laissent la camionnette sur l\'herbe : le relevé sait échouer');

		foreach($earth['bands'] as [$name, $half, $nearest, $farthest]) {
			$this->assertTrue(abs($nearest - $half) < .01 and abs($farthest - $half) < .01, 'chaque bord de '.$name.' est à sa demi-largeur du milieu, coins compris : de '.round($nearest, 3).' à '.round($farthest, 3).' m pour '.$half);
		}

		$this->assertTrue($earth['pinched'][0] < $earth['half'] - .5, 'un tracé brut se pince dans un coin, à '.round($earth['pinched'][0], 2).' m du milieu : le relevé sait échouer');

		foreach($earth['corners'] as [$radius, $half]) {
			$this->assertTrue($radius >= $half, 'un coin de rue tourne à un rayon d\'au moins sa demi-largeur, sans quoi son bord intérieur se replie : '.$radius.' pour '.$half);
		}

		$ground = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const source = ["townMotion.js", "town.js", "townVehicles.js", "townCurves.js", "townField.js", "townPeople.js"].map(file => readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/').' + file, "utf8")).join("\n");
			const { TownScene, TownPlaces, TownRoads, TownPeople, TownPurchases } = new Function("document", source + "; return { TownScene, TownPlaces, TownRoads, TownPeople, TownPurchases };")(document);
			const baked = JSON.parse(readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/model/models.json').', "utf8")).models;
			const anchors = slug => baked[slug]?.anchors ?? null;

			const result = {};

			for(const drawnField of [false, true]) {

				const places = TownScene.getPlaces(drawnField);
				const parts = TownRoads.getParts({ hasPiles: () => true }, drawnField === false, drawnField);
				const earth = TownRoads.getEarth(parts);

				for(const [name, place] of Object.entries(places)) {
					let entry;
					if(name === TownPlaces.STAFF) {
						entry = place.pile;
					} else if(place.model === null) {
						entry = TownPlaces.getBlockDoor(name, place);
					} else {
						const [anchorX, , anchorZ] = baked[place.model].anchors[place.door];
						entry = TownPeople.getPoint(place, [anchorX, anchorZ]);
					}
					earth.push(...TownPlaces.getEarth(name, entry, anchors, parts));
				}

				// Le plus loin qu une terre d ailleurs entre dans chaque bâtiment et dans l étal, pris tous les 25 cm de sa boite.
				// La sienne y entre : il se pose sur son parvis, l étal sur le coin de ceux qui s y tiennent. Elle n en couvre pas le
				// centre : un sentier qui passerait par le milieu du bâtiment, ou un parvis qui l atteindrait, s y verrait
				const entered = {};
				const centred = {};

				for(const [name, place] of Object.entries(places).filter(([, place]) => place.model !== null)) {
					const [[minX, , minZ], [maxX, , maxZ]] = baked[place.model].box;
					// Le tour du camion entre dans la cour du dépôt, que tient sa boite, pour s y garer le cul contre le rideau
					const others = earth.filter(piece => piece.name.startsWith(name + ".") === false && (name !== TownPurchases.PLACE || piece.name.startsWith("depot.") === false));
					const mine = earth.filter(piece => piece.name.startsWith(name + "."));
					let deepest = Infinity;
					for(let along = minX; along <= maxX + 1e-9; along += .25) {
						for(let across = minZ; across <= maxZ + 1e-9; across += .25) {
							const point = TownPeople.getPoint(place, [along, across]);
							deepest = Math.min(deepest, ...others.map(piece => TownRoads.getGap(piece, point)));
						}
					}
					const centre = TownPeople.getPoint(place, [(minX + maxX) / 2, (minZ + maxZ) / 2]);
					entered[name] = Math.round(deepest * 100) / 100;
					centred[name] = Math.round(Math.min(...mine.map(piece => TownRoads.getGap(piece, centre))) * 100) / 100;
				}

				// Sans rue du sud, l allée et le chemin d attente n ont pas de rond d où partir : seul le coin d attente reste
				const customers = places[TownPlaces.CUSTOMERS];
				const customersDoor = baked[customers.model].anchors[customers.door];
				const noSouth = TownPlaces.getEarth(TownPlaces.CUSTOMERS, TownPeople.getPoint(customers, [customersDoor[0], customersDoor[2]]), anchors, ["north", "depot"]).map(piece => piece.name);

				const posts = Object.fromEntries(Object.keys(TownPeople.POSTS).map(role => [role, TownPeople.getPost(role, anchors)]).filter(([, post]) => post !== null).map(([role, [at]]) => [role, TownRoads.getHeight(earth, at)]));

				// Là où passent le vendeur qui garnit l étal et l acheteur qui vient au comptoir
				const market = TownPeople.getMarket(anchors);
				Object.assign(posts, { stall: TownRoads.getHeight(earth, market.stall), bend: TownRoads.getHeight(earth, market.bend) }, Object.fromEntries(market.spots.map((spot, index) => ["spot" + index, TownRoads.getHeight(earth, spot)])));

				result[drawnField ? "drawn" : "park"] = { entered, centred, posts, noSouth };

			}

			process.stdout.write(JSON.stringify({ ...result, height: TownRoads.HEIGHT }));
		');

		foreach(['park' => 'avec un plan', 'drawn' => 'sans plan'] as $mode => $label) {

			$this->assertEquals(7, count($ground[$mode]['entered']), $label.', les sept lieux bâtis, banque et malle comprises, sont mesurés');

			foreach($ground[$mode]['entered'] as $place => $gap) {
				$this->assertTrue($gap > 0, $label.', la terre d\'ailleurs n\'entre pas dans « '.$place.' », elle en reste à '.$gap.' m');
			}

			foreach($ground[$mode]['centred'] as $place => $gap) {
				$this->assertTrue($gap > 0, $label.', la terre de « '.$place.' » n\'en couvre pas le centre, elle en reste à '.$gap.' m');
			}

			$this->assertEquals(['customers.path', 'customers.queueRound'], $ground[$mode]['noSouth'], $label.', sans la rue du sud, les clients n\'ont que leur sentier et leur coin d\'attente');

			foreach(['receiver', 'keeper', 'seller', 'customerFirst', 'customerSecond', 'customerThird', 'customerFourth', 'stall', 'bend', 'spot0', 'spot1'] as $role) {
				$this->assertEquals($ground['height'], $ground[$mode]['posts'][$role], $label.', « '.$role.' » se tient sur la terre');
			}

		}

	}

	/**
	 * Ce que chaque lecteur a devant lui. La rue du nord, ses aires, la voie du dépôt, le camion et le tracteur sont à
	 * tous, quai ou pas ; la route du champ et le tour du tracteur demandent un plan qui a son enveloppe, sans quoi il
	 * reste garé sur la rue du nord ; la rue du sud et la camionnette demandent un étalage, que n'a ni le lecteur sans le
	 * droit d'analyser les ventes, ni la structure qui n'en a livré aucune.
	 */
	public function testRoadsAndVehiclesFollowWhatTheReaderReceives(): void {

		$town = $this->node(self::getVehiclesScript().'
			const charges = {
				// Qui analyse les ventes, avec un plan, un quai et un étalage
				full: [purchases, sales, true],
				// Sans le droit d analyser les ventes : la charge ne porte pas `sales`
				noRight: [purchases, new TownSales(null, treasury), true],
				// Avec le droit, sans aucune vente livrée qui pose une pile
				noPile: [purchases, new TownSales(sold(zeros), treasury), true],
				// Sans plan : le champ dessiné, sur le plateau
				noPlan: [purchases, sales, false],
				// Sans famille réglée : pas de quai
				noQuay: [idle, sales, true]
			};

			const read = ([purchases, sales, real]) => {

				const roads = new TownRoads(sales, real, false);

				return {
					parts: roads.parts,
					pieces: roads.earth.length,
					vehicles: Object.keys(plan(true, purchases, sales))
				};

			};

			process.stdout.write(JSON.stringify(Object.fromEntries(Object.entries(charges).map(([key, charge]) => [key, read(charge)]))));
		');

		$this->assertEquals(['north', 'depot', 'field', 'haul', 'south'], $town['full']['parts'], 'un plan, un quai et un étalage : toutes les chaussées');
		$this->assertEquals(['truck', 'tractor', 'van'], $town['full']['vehicles'], 'et les trois véhicules');

		foreach(['noRight' => 'sans le droit d\'analyser les ventes', 'noPile' => 'sans vente livrée'] as $case => $label) {
			$this->assertEquals(['north', 'depot', 'field', 'haul'], $town[$case]['parts'], $label.' : pas de rue du sud');
			$this->assertEquals(['truck', 'tractor'], $town[$case]['vehicles'], $label.' : ni camionnette');
			$this->assertTrue($town[$case]['pieces'] < $town['full']['pieces'], $label.' : moins de chaussées');
		}

		$this->assertEquals(['north', 'depot', 'south'], $town['noPlan']['parts'], 'sans plan, ni route du champ ni tour du tracteur');
		$this->assertTrue($town['noPlan']['pieces'] < $town['full']['pieces'], 'sans plan, deux chaussées de moins');
		$this->assertEquals(['north', 'depot', 'field', 'haul', 'south'], $town['noQuay']['parts'], 'sans quai, la voie du dépôt reste, celle du camion');
		$this->assertEquals(['truck', 'tractor', 'van'], $town['noQuay']['vehicles'], 'le camion reste, garé');

	}

	/**
	 * Les modèles des véhicules se lisent dans la paire commune, que la scène demande sous son nom après la première
	 * image, et jamais dans celle du bourg. Un véhicule dont un modèle manque à la paire ne se pose pas, et une scène
	 * fermée pendant le chargement ne monte rien.
	 */
	public function testVehiclesAreBuiltFromTheCommonPair(): void {

		$mount = $this->node(self::getVehiclesScript().'
			class Node { constructor() { this.children = []; this.position = { set: (...at) => { this.at = at; } }; this.rotation = { set: (...turn) => { this.turn = turn; } }; this.scale = { setScalar: scale => { this.scaled = scale; } }; this.userData = {}; } add(child) { this.children.push(child); } updateMatrixWorld() {} }

			// Le recalage de l attelage se juge sur three (`testTrailerDrawbarStaysOnTheHitch`) : ici, chaque point reste
			// où il est, et la remorque ne glisse pas
			class Vector3 { constructor(x = 0, y = 0, z = 0) { Object.assign(this, { x, y, z }); } applyMatrix4() { return this; } sub({ x, y, z }) { this.x -= x; this.y -= y; this.z -= z; return this; } }

			const THREE = { Group: Node, Mesh: class extends Node {}, Object3D: Node, Vector3 };

			// La boite d un modèle, que lit la caisse (`TownVehicles.getBody()`)
			const box = [[-2, 0, -1], [2, 2, 1]];

			// Deux paires distinctes : celle du bourg ne porte aucun véhicule, la commune n a pas encore le camion
			const pairs = {
				town: { name: "town", index: { models: { tresorerie: {}, depot: {} } } },
				scene: { name: "scene", index: { models: { tracteur: { box }, remorque: { box }, utilitaire: { box } } } }
			};

			const run = async (closed, pair = pairs.scene) => {

				const asked = [];
				const built = [];

				globalThis.SceneLoader = { loadBake: (target, name) => { asked.push(name); return Promise.resolve({ ...pairs, scene: pair }[name]); } };

				const scene = Object.assign(Object.create(TownScene.prototype), {
					target: {}, closed,
					sceneBuildModel: (three, from, slug) => { built.push([from.name, slug]); return { parts: [{ geometry: {}, color: "ffffff" }] }; },
					vehicles: new TownVehicles(THREE, color => color, plan(true))
				});

				scene.park();

				await new Promise(resolve => setTimeout(resolve, 0));

				// Avant la première sortie du mois, chacun à sa place de repos
				scene.vehicles.update(0);

				return {
					asked, built,
					groups: Object.fromEntries(Object.entries(scene.vehicles.groups).map(([key, groups]) => [key, groups.map(group => [group.scaled, group.children.length, fixed(group.at), Math.round(group.turn[1] * 100) / 100])])),
					root: scene.vehicles.root.children.length
				};

			};

			(async () => {
				process.stdout.write(JSON.stringify({
					open: await run(false),
					closed: await run(true),
					whole: await run(false, { name: "scene", index: { models: { tracteur: { box }, remorque: { box }, utilitaire: { box }, camion: { box } } } }),
					alone: await run(false, { name: "scene", index: { models: { tracteur: { box } } } }),
					scales: TownVehicles.SCALES, height: TownRoads.HEIGHT
				}));
			})();
		');

		$this->assertEquals(['scene'], $mount['open']['asked'], 'la scène demande la paire commune sous son nom');
		$this->assertEquals([['scene', 'tracteur'], ['scene', 'remorque'], ['scene', 'utilitaire']], $mount['open']['built'], 'chaque modèle se monte sur elle, jamais sur la paire du bourg');
		$this->assertEquals(['tractor', 'van'], array_keys($mount['open']['groups']), 'un modèle absent de la paire laisse la place de son véhicule vide');
		$this->assertEquals([[$mount['scales']['tracteur'], 1, [-64.82, $mount['height'], -6.5], 0], [$mount['scales']['remorque'], 1, [-71.65, round($mount['height'] - .03, 2), -3.36], .66]], $mount['open']['groups']['tractor'], 'le tracteur se pose à sa taille sur sa place de repos au nord de sa raquette, cap à l\'est, sa remorque derrière lui sur la boucle, le nez baissé jusqu\'à l\'attelage du tracteur, plus bas que son timon à plat');
		$this->assertEquals([[$mount['scales']['utilitaire'], 1, [36, $mount['height'], 22], -3.14]], $mount['open']['groups']['van'], 'la camionnette garée au rond des clients, nez à l\'ouest, ses portes vers l\'étal');

		$this->assertEquals([['scene'], [], 0], [$mount['closed']['asked'], $mount['closed']['built'], $mount['closed']['root']], 'une scène fermée pendant le chargement ne monte rien');

		$this->assertEquals(['tractor', 'truck', 'van'], self::sorted(array_keys($mount['whole']['groups'])), 'la paire qui porte le camion le pose');
		$this->assertEquals([[$mount['scales']['camion'], 1, [-60.42, $mount['height'], -34.16], -1.57]], $mount['whole']['groups']['truck'], 'au dépôt, sur sa place de repos, cap au sud, le cul contre le rideau');
		$this->assertEquals([[], 0], [$mount['alone']['built'], $mount['alone']['root']], 'un tracteur sans sa remorque ne se pose pas');

	}

	/**
	 * Une attente est l'écart entre deux traites, prise dans la fenêtre du passage : en aller et retour, les trajets se
	 * partagent ce qu'elle laisse ; en un aller par mois, la traite du mois part après la sienne.
	 */
	public function testMotionWaitsBetweenTwoTrips(): void {

		$motion = $this->node(self::getVehiclesScript().'
			const cut = trips => trips.map(({ start, duration, from, to, wait }) => fixed([start, duration, from, to, wait]));

			process.stdout.write(JSON.stringify({
				round: cut(TownMotion.plan([0], [0, 10], [0, 5, 0], true, [0, 2])),
				still: cut(TownMotion.plan([0], [0, 10], [0, 5, 0], true)),
				once: cut(TownMotion.plan([0, 10], [0, 10], [0, 5, 0], false, [0, 2])),
				held: [5, 5.5, 6].map(time => TownMotion.placeAt(TownMotion.plan([0], [0, 10], [0, 5, 0], true, [0, 2]), time))
			}));
		');

		$this->assertEquals([[0, 4, 0, 5, 0], [6, 4, 5, 0, 2]], $motion['round'], 'en aller et retour, les deux trajets se partagent les 8 secondes que laisse l\'attente au bout');
		$this->assertEquals([[0, 5, 0, 5, 0], [5, 5, 5, 0, 0]], $motion['still'], 'sans attente, les traites se suivent comme avant');
		$this->assertEquals([[0, 10, 0, 5, 0], [12, 8, 5, 0, 2]], $motion['once'], 'en un aller par mois, la traite du retour part après son attente');
		$this->assertEquals([5, 5, 5], $motion['held'], 'pendant l\'attente, le véhicule reste au bout de sa traite');

	}

	/**
	 * Le camion s'arrête sur la place, le tracteur au quai, la camionnette garée ne part pas. Les pièces mobiles s'ouvrent
	 * au début de chaque attente et se ferment à sa fin ; la palette avance sur le hayon abattu, où le magasinier la prend
	 * pour la porter sur la remorque. Un mois arrêté ne montre ni pièce ouverte ni palette.
	 */
	public function testVehiclesOpenOnlyWhileTheyWait(): void {

		$wait = $this->node(self::getVehiclesScript().'
			const vehicles = plan(true);
			const open = TownVehicles.OPEN * treasury.monthLength;

			// La palette ne quitte le hayon que dans les mains du magasinier (`TownPeople.bear()`)
			TownPeople.bear(TownPeople.getPerson(TownPeople.CAST[TownPeople.TENDER], ...TownPeople.getPost(TownPeople.TENDER, () => null), true), vehicles, treasury.monthLength);
			const { hauls } = vehicles.tractor.bearer;

			const shut = [];
			const pallets = [];

			for(const [key, vehicle] of Object.entries(vehicles)) {

				for(let month = 0; month < treasury.months; month++) {

					if(TownVehicles.getOpening(vehicle, stop(month)) !== 0) {
						shut.push([key, month]);
					}

				}

				// Hors d une attente, tout est fermé ; au milieu d une attente, tout est ouvert
				for(const { start, wait } of vehicle.trips) {

					if(wait > 0 && [start - wait - .01, start + .01, start - wait / 2].map(time => TownVehicles.getOpening(vehicle, time)).join() !== "0,0,1") {
						shut.push([key, start]);
					}

				}

			}

			for(let month = 0; month < treasury.months; month++) {
				pallets.push(hauls.map(haul => TownVehicles.getLoad(haul.entry, haul, stop(month), open)).find(where => where !== null) ?? null);
			}

			// Le premier mois qui règle un achat, celui de la première palette
			const truck = vehicles.truck;
			const [haul] = hauls;
			const load = haul.entry;
			const [go, back] = truck.trips.filter(trip => Math.floor(trip.start / treasury.monthLength) === Math.floor(load.slide / treasury.monthLength));
			const arrival = back.start - back.wait;
			const end = [back.start - back.wait, back.start].map(time => TownMotion.driveAt(truck.trips, time));

			process.stdout.write(JSON.stringify({
				waits: Object.fromEntries(Object.entries(vehicles).map(([key, { trips }]) => [key, [...new Set(trips.map(({ wait }) => Math.round(wait / treasury.monthLength * 100) / 100))]])),
				open: Object.values(vehicles).map(vehicle => Math.round(vehicle.open / treasury.monthLength * 1000) / 1000),
				shut, pallets,
				end: [fixed(end), truck.trips.length > 0 ? fixed([go.to]) : null],
				ramp: fixed([open / 2, open, open * 1.5].map(after => TownVehicles.getOpening(truck, arrival + after))),
				loads: vehicles.tractor.cargo.filter(({ pieces }) => pieces > 0).length, vanCargo: vehicles.van.cargo.length,
				pallet: [
					TownVehicles.getLoad(load, haul, load.slide - .01, open),
					fixed(TownVehicles.getLoad(load, haul, load.slide + open / 2, open).slice(1)),
					TownVehicles.getLoad(load, haul, load.ready - .01, open)[0],
					TownVehicles.getLoad(load, haul, load.ready + .01, open),
					TownVehicles.getLoad(load, haul, haul.lift + TownPeople.PALLET_LIFT / 2, open)[0],
					TownVehicles.getLoad(load, haul, haul.put - .01, open),
					TownVehicles.getLoad(load, haul, haul.put + TownPeople.PALLET_SET / 2, open)[0],
					TownVehicles.getLoad(load, haul, load.loaded + .01, open)
				],
				timing: fixed([(load.slide - arrival) / open, (load.ready - load.slide) / open, haul.lift - load.ready, load.loaded - haul.put - TownPeople.PALLET_SET]),
			}));
		');

		$this->assertEquals(['truck' => [0, .29], 'tractor' => [0, .09], 'van' => []], $wait['waits'], 'le camion attend sur la place que le tracteur vienne au quai et en reparte, le tracteur au quai, et la camionnette garée ne part pas');
		$this->assertEquals([.025, .025, .025], $wait['open'], 'une pièce mobile s\'ouvre en 2,5 % du mois');
		$this->assertEquals([], $wait['shut'], 'chaque mois arrêté montre tout fermé, et rien ne s\'ouvre hors d\'une attente');
		$this->assertEquals([NULL, NULL, NULL, NULL, NULL], $wait['pallets'], 'aucun mois arrêté ne montre la palette');
		$this->assertEquals([[$wait['end'][1][0], $wait['end'][1][0]], $wait['end'][1]], [$wait['end'][0], $wait['end'][1]], 'le camion attend au bout de sa traite aller, sans bouger');
		$this->assertEquals([.5, 1, 1], $wait['ramp'], 'le hayon s\'abat en douceur et reste ouvert');
		$this->assertEquals([1, 0], [$wait['loads'], $wait['vanCargo']], 'une palette le mois qui règle 500 €, aucune le mois de 300 €, rien pour la camionnette');
		$this->assertEquals([NULL, [.5], 'gate', ['wait'], 'lift', ['held'], 'set', ['trailer']], $wait['pallet'], 'la palette avance sur le hayon une fois abattu, y attend le magasinier, qui la soulève, la porte et la pose sur la remorque');
		$this->assertTrue($wait['timing'][0] === 1 and $wait['timing'][1] === 1 and $wait['timing'][2] > 0 and $wait['timing'][3] > 0, 'elle avance une fois le hayon abattu, il la prend une fois qu\'elle est au bout, et la pose avant que la remorque reparte ('.json_encode($wait['timing']).')');

	}

	/**
	 * Le hayon du camion et les portes arrière de la camionnette tournent autour du pivot que la cuisson leur donne, le
	 * reste du modèle d'un bloc ; sans récolte, la camionnette ne les ouvre pas.
	 */
	public function testMovingPiecesTurnOnTheirPivots(): void {

		$mount = $this->node(self::getPeopleScript().'
			class Node { constructor() { this.children = []; this.position = { set: (...at) => { this.at = at; }, copy: ({ x, y, z }) => { this.at = [x, y, z]; }, x: 0, z: 0 }; this.rotation = { x: 0, y: 0, z: 0, set(x, y, z) { Object.assign(this, { x, y, z }); } }; this.scale = { setScalar: scale => { this.scaled = scale; } }; this.userData = {}; this.visible = true; } add(child) { this.children.push(child); } updateMatrixWorld() {} localToWorld(point) { return point; } }

			// Les pièces mobiles se jugent ici sur leurs angles, la caisse, l attelage et la palette sur three
			// (`testTrailerDrawbarStaysOnTheHitch`, `testPalletRidesOnTheGateSill`) : un point reste où il est
			class Vector3 { constructor(x = 0, y = 0, z = 0) { Object.assign(this, { x, y, z }); } applyMatrix4() { return this; } sub({ x, y, z }) { this.x -= x; this.y -= y; this.z -= z; return this; } }

			const THREE = { Group: Node, Mesh: class extends Node {}, Object3D: Node, Vector3 };

			// Les pièces nommées de la cuisson, que le faux montage rend avec le reste du modèle en une pièce
			const pieces = { camion: ["hayon"], utilitaire: ["porteG", "porteD"] };

			const build = (three, pair, slug) => ({
				parts: (pieces[slug] ?? []).map(name => ({ geometry: {}, color: "ffffff", name })).concat([{ geometry: {}, color: "ffffff" }]),
				pivots: common[slug].pivots
			});

			// Ce faux montage ne lit que des angles, et le chargement du tracteur, palette comprise, se pose par matrices : il se
			// juge sur three (`Vehicles`, `testCargoRidesTheTrailerToTheHangar`) et roule ici à vide
			const unloaded = planned => ({ ...planned, tractor: { ...planned.tractor, cargo: [] } });

			const run = (models, planned = plan(true)) => {

				const vehicles = new TownVehicles(THREE, color => color, unloaded(planned));
				vehicles.mount(build, { name: "scene", index: { models } }, () => null);

				return vehicles;

			};

			const vehicles = run(common);
			const [, back] = vehicles.vehicles.truck.trips;

			const turned = (time, mounted = vehicles) => {
				mounted.update(time);
				return Object.fromEntries(Object.entries(mounted.pieces).map(([key, pieces]) => [key, pieces.map(([piece, name]) => [name, fixed([piece.rotation.x, piece.rotation.y, piece.rotation.z])])]));
			};

			// Sans récolte, la camionnette ne part pas : ses portes s éprouvent au seuil du hangar, le temps qu on la charge
			const rolling = run(common, harvested(true));
			const [[opened, closed]] = rolling.vehicles.van.openings;
			const middle = (opened + closed) / 2;

			const shut = turned(stop(0));
			const open = { ...turned(back.start - back.wait / 2), van: turned(middle, rolling).van, parked: turned(middle).van };

			const [hayon] = vehicles.pieces.truck;

			process.stdout.write(JSON.stringify({
				shut, open,
				pivot: [fixed(hayon[0].at), fixed(hayon[0].children[0].at), common.camion.pivots.hayon],
				blocks: Object.fromEntries(Object.entries(vehicles.groups).map(([key, [group]]) => [key, group.children.length]))
			}));
		');

		$this->assertEquals(['truck' => [['hayon', [0, 0, 0]]], 'tractor' => [], 'van' => [['porteG', [0, 0, 0]], ['porteD', [0, 0, 0]]]], $mount['shut'], 'un mois arrêté montre le hayon et les portes fermés');
		$this->assertEquals([['hayon', [0, 0, 1.57]]], $mount['open']['truck'], 'sur la place, le hayon s\'abat d\'un quart de tour vers l\'arrière');
		$this->assertEquals([['porteG', [0, -1.75, 0]], ['porteD', [0, 1.75, 0]]], $mount['open']['van'], 'au seuil du hangar, chaque porte s\'ouvre de 100° vers son flanc');
		$this->assertEquals([['porteG', [0, 0, 0]], ['porteD', [0, 0, 0]]], $mount['open']['parked'], 'sans récolte, la camionnette garde ses portes fermées');
		$this->assertEquals([[-3.4, 1.03, 0], [3.4, -1.03, 0], [-3.4, 1.0265, 0]], $mount['pivot'], 'le hayon tourne autour du pivot cuit, son maillage ramené d\'autant');
		$this->assertEquals(['truck' => 2, 'tractor' => 1, 'van' => 3], $mount['blocks'], 'le reste de chaque modèle reste d\'un bloc dans le groupe du véhicule');

	}

	/**
	 * Le décor des gens : celui des véhicules, les ancres que la cuisson du bourg donne à ses lieux et les boites des
	 * modèles de la paire commune.
	 */
	private static function getPeopleScript(): string {

		return self::getVehiclesScript().'
			const baked = JSON.parse(readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/model/models.json').', "utf8")).models;
			const common = JSON.parse(readFileSync('.json_encode(LIME_DIRECTORY.'/base/scene/static/model/models.json').', "utf8")).models;
			const anchors = slug => baked[slug]?.anchors ?? null;

			// Les silhouettes, de la paire commune, et de celle du bourg pour ceux que seul le bourg montre
			const silhouettes = { ...common, ...Object.fromEntries(TownPeople.TOWNSFOLK.map(role => [TownPeople.CAST[role], baked[TownPeople.CAST[role]]])) };

			// Les acheteurs viennent au prorata de ce que l étalage a vendu chaque mois
			const people = (isMoving, bought = purchases, selling = sales) => TownPeople.plan(plan(isMoving, bought, selling), anchors, treasury.months, treasury.monthLength, isMoving, undefined, null, true, [], selling.getAmounts(treasury.months));

			// Le rayon du cercle qui contient la boite cuite d une silhouette, outil compris, à la taille du bourg : debout, son
			// corps n en sort pas, quel que soit son cap. La boite est cuite au repos
			const reach = slug => Math.hypot(...[0, 2].map(axis => Math.max(...silhouettes[slug].box.map(corner => Math.abs(corner[axis]))))) * TownPeople.SCALE;

			// Le même rayon pour qui marche : un bras ou un pied lancé sort de la boite du repos, de 3 cm au plus sur les six
			// silhouettes, comptés 5
			const sweep = slug => reach(slug) + .05;

			// Sans plan, sur douze mois : le champ dessiné, que le tracteur de la ferme laboure de mars à novembre et où les
			// cueilleurs vont aux mois de leur cueillette, des achats et des ventes chaque mois pour que le camion fasse son tour
			const drawnTown = () => {
				const months = 12;
				const year = { monthLength: TownScene.MONTH, months, coin: 100 };
				const none = Array(months).fill(0);
				const full = value => Array(months).fill(value);
				const selling = new TownSales({ plants: { total: full(8000), top: [{ name: "Tomate", fqn: "tomate", months: full(8000) }], others: { count: 0, months: none }, none }, products: { total: full(8000), top: [{ name: "Panier", fqn: null, months: full(8000) }], others: { count: 0, months: none }, none } }, year);
				const bought = new TownPurchases([{ account: "60100000", label: "", family: "plants", in: none, out: full(2500) }], year);
				const calendar = Array.from({ length: months }, (_, month) => "2026-"+ String(month + 1).padStart(2, "0"));
				const harvest = new TownHarvest([], selling, year.monthLength, null, TownField.getPicking(calendar));
				const vehicles = TownVehicles.plan(bought, selling, months, year.monthLength, true, [], false, harvest, true, calendar);
				harvest.plan(vehicles.van, anchors);
				return { vehicles, harvest, planned: TownPeople.plan(vehicles, anchors, months, year.monthLength, true, undefined, harvest, true, [], selling.getAmounts(months)), months };
			};

			// Huit mois avec un plan, et des ventes inégales d un mois à l autre : la camionnette rentre au quatrième mois puis
			// au dernier, et le second vendeur garnit l étal le mois qui suit son premier retour, ce que le bourg de quatre mois ne
			// montre pas, sa camionnette ne rentrant qu au dernier mois. Le garnissage se planifie avant les gens, comme dans
			// `TownScene.draw()`
			const stockedTown = () => {
				const months = 8;
				const year = { monthLength: TownScene.MONTH, months, coin: 100 };
				const none = Array(months).fill(0);
				const amounts = [16000, 4000, 16000, 8000, 0, 16000, 12000, 16000];
				const selling = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: amounts, top: [{ name: "Tomate", fqn: "tomate", months: amounts }], others: { count: 0, months: none }, none }])), year);
				const weeks = [{ start: 0, end: 4 * year.monthLength, bed: [-120, 20], alley: [[-120, TownField.MIDDLE], [-120, 20]] }];
				const harvest = new TownHarvest([.5, 1.5].map(month => month * year.monthLength), selling, year.monthLength, weeks);
				const vehicles = TownVehicles.plan(new TownPurchases([], year), selling, months, year.monthLength, true, [], true, harvest, false, Array.from({ length: months }, (_, month) => "2026-"+ String(month + 1).padStart(2, "0")));
				harvest.plan(vehicles.van, anchors);
				return { vehicles, harvest, amounts, planned: TownPeople.plan(vehicles, anchors, months, year.monthLength, true, undefined, harvest, false, team, selling.getAmounts(months)), months };
			};

			// Les deux bourgs que PER-04 parcourt : celui du plan, quatre mois, et celui du champ dessiné. La récolte se planifie
			// sur la camionnette avant les gens, comme dans la scène (`TownScene`) : ses déchargements disent quand le second
			// vendeur va au fourgon (`TownPeople.unload()`)
			const towns = () => {
				const vehicles = harvested(true);
				reaped.plan(vehicles.van, anchors);
				return {
					"avec plan": { vehicles, planned: TownPeople.plan(vehicles, anchors, treasury.months, treasury.monthLength, true, undefined, reaped, false, team, reaping.getAmounts(treasury.months)), months: treasury.months },
					"sans plan": drawnTown()
				};
			};
		';

	}

	/**
	 * Vingt-deux rôles au plus ensemble, tenus par dix silhouettes : avec un plan, dix-huit rôles et l'équipe à la fête,
	 * neuf convives au plus, et sans plan, les treize rôles de tous et les quatre équipiers au champ dessiné. Ceux qui
	 * travaillent côte à côte, pousseurs et chargeur, équipiers, ou les deux vendeurs et les acheteurs, ont chacun la sienne,
	 * et deux silhouettes identiques ne se rapprochent pas à moins de 40 m, dans aucun des deux états de la cour. Au marché,
	 * la règle se mesure aussi en mouvement : sur tout l'exercice, les deux vendeurs et chaque acheteur qui vient au
	 * comptoir restent à plus de 40 m de leur double.
	 */
	public function testPeopleStayUnderTheCeilingAndDoublesStandApart(): void {

		$cast = $this->node(self::getPeopleScript().'
			// Chaque récolte se planifie sur sa camionnette avant les gens, comme dans `TownScene.draw()`
			const drawn = new TownHarvest([], reaping, treasury.monthLength, null, Array(treasury.months).fill(true));
			const reapedVehicles = harvested(true);
			const drawnVehicles = plan(true);
			reaped.plan(reapedVehicles.van, anchors);
			drawn.plan(drawnVehicles.van, anchors);
			const shown = [
				TownPeople.plan(reapedVehicles, anchors, treasury.months, treasury.monthLength, true, undefined, reaped, false, team, reaping.getAmounts(treasury.months)),
				TownPeople.plan(drawnVehicles, anchors, treasury.months, treasury.monthLength, true, undefined, drawn, true, [], sales.getAmounts(treasury.months))
			];

			// Une équipe pleine, neuf convives, dont les silhouettes reviennent passé six (`TownPeople.GUESTS`)
			const full = TownPeople.plan(harvested(true), anchors, treasury.months, treasury.monthLength, true, undefined, reaped, false, Array(9).fill(null), reaping.getAmounts(treasury.months));
			const guests = Object.keys(full).filter(role => full[role].guest !== null);

			const doubles = shown.flatMap(planned => {
				const roles = Object.keys(planned);
				return roles.flatMap((role, index) => roles.slice(index + 1)
					.filter(other => planned[role].slug === planned[other].slug)
					.map(other => [role, other, Math.hypot(planned[role].at[0] - planned[other].at[0], planned[role].at[1] - planned[other].at[1])]));
			});

			const teams = [[...TownPeople.PUSHERS, TownPeople.LOADER], Object.keys(TownPeople.GESTURES).filter(role => TownPeople.GESTURES[role].picks !== undefined), [TownPeople.SELLER, TownPeople.SELLER_SECOND, ...TownPeople.CUSTOMERS]];

			// Au marché, tous les quarts de seconde, l écart le plus court entre deux personnes de même silhouette, dont l une
			// au moins vend ou achète
			const market = [TownPeople.SELLER, TownPeople.SELLER_SECOND, ...TownPeople.CUSTOMERS];
			const moving = Object.entries({ ...towns(), "garni": stockedTown() }).flatMap(([town, { planned, months }]) => {
				const roles = Object.keys(planned);
				return roles.flatMap((role, index) => roles.slice(index + 1)
					.filter(other => planned[role].slug === planned[other].slug && (market.includes(role) || market.includes(other)))
					.map(other => {
						let closest = Infinity;
						for(let time = 0; time <= months * treasury.monthLength; time += .25) {
							const [one, two] = [role, other].map(name => TownPeople.placeAt(planned[name], time));
							closest = Math.min(closest, Math.hypot(one.x - two.x, one.z - two.z));
						}
						return [town, role, other, closest];
					}));
			});

			process.stdout.write(JSON.stringify({
				moving,
				cast: Object.keys(TownPeople.CAST).length, posts: Object.keys(TownPeople.POSTS).length, ceiling: TownPeople.CEILING,
				planned: shown.map(planned => Object.keys(planned).length), slugs: [...new Set(Object.values(TownPeople.CAST))].sort(), doubles,
				full: [Object.keys(full).length - guests.length, guests.length],
				// Les rôles qui portent la silhouette d un convive à moins de 40 m de lui, les convives entre eux mis à part
				fullDoubles: guests.flatMap(guest => Object.keys(full).filter(role => guests.includes(role) === false && full[role].slug === full[guest].slug && Math.hypot(full[role].at[0] - full[guest].at[0], full[role].at[1] - full[guest].at[1]) <= 40).map(role => [guest, role])),
				teams: teams.map(team => new Set(team.map(role => TownPeople.CAST[role])).size === team.length),
				heaviest: Math.max(...Object.values(TownPeople.CAST).map(slug => silhouettes[slug].triangles)),
				scale: TownPeople.SCALE
			}));
		');

		$this->assertEquals(22, $cast['ceiling'], 'le plafond tranché, vingt-deux personnes, autant que de rôles (PER-41, R11d, le second vendeur le 2026-11-05)');
		$this->assertEquals($cast['cast'], $cast['posts'], 'chaque rôle a un poste');
		$this->assertEquals([22, 17], $cast['planned'], 'le lecteur qui a tout voit, avec une récolte et une équipe de quatre, dix-huit rôles et quatre convives, dix-sept sans plan');
		// Les convives ne sont pas des rôles du `CAST` : leur nombre suit l'équipe de la structure, que `TEAM_MAX` borne, et
		// `ScenePeak` compte leurs triangles avec le reste de la scène
		$this->assertEquals([18, TownSetting::TEAM_MAX], $cast['full'], 'une équipe pleine ajoute neuf convives aux dix-huit rôles');

		// Les quatre premiers convives prennent les silhouettes qu'aucun rôle ne porte près de la table, les deux suivants celles
		// du receveur et du magasinier (`TownPeople.GUESTS`) : la liste est close, un double de plus la fait rougir
		$this->assertEquals([['guestFifth', 'receiver'], ['guestSixth', 'keeper']], $cast['fullDoubles'], 'passé quatre convives, et seulement au-delà, une silhouette de la table revient à moins de 40 m');
		$this->assertEquals([TRUE, TRUE, TRUE], $cast['teams'], 'pousseurs et chargeur, équipiers, puis les deux vendeurs et les acheteurs, chacun sa silhouette');
		$this->assertEquals(['paysan-a', 'paysan-b', 'paysan-c', 'paysan-d', 'paysan-e', 'paysan-f', 'paysan-g', 'paysan-h', 'paysan-i', 'president'], $cast['slugs'], 'les six personnages du socle, le marchand, le premier acheteur, le second vendeur et la présidente du bourg, et eux seuls');
		$this->assertTrue($cast['heaviest'] <= 2000, 'aucun ne passe 2 000 triangles');
		$this->assertEquals(1.55, $cast['scale'], 'à la taille des gens de la maquette (POC acteurs.js:30)');

		foreach($cast['doubles'] as [$role, $other, $distance]) {
			$this->assertTrue($distance > 40, $role.' et '.$other.' ont la même silhouette : plus de 40 m les séparent ('.round($distance).' m)');
		}

		$this->assertTrue(count($cast['moving']) >= 5, 'le vendeur et chaque acheteur ont un double ailleurs dans le bourg, que la mesure en mouvement parcourt');

		foreach($cast['moving'] as [$town, $role, $other, $distance]) {
			$this->assertTrue($distance > 40, $town.', '.$role.' et '.$other.' ont la même silhouette : en mouvement aussi, plus de 40 m les séparent (au plus près à '.round($distance, 1).' m)');
		}

	}

	/**
	 * Ce que chaque lecteur a devant lui. Le vendeur et ses acheteurs tiennent au lieu des clients, qui est à tous :
	 * personne ne demande un étalage.
	 */
	public function testPeopleFollowWhatTheReaderReceives(): void {

		$town = $this->node(self::getPeopleScript().'
			const charges = {
				full: [purchases, sales],
				noRight: [purchases, new TownSales(null, treasury)],
				noPile: [purchases, new TownSales(sold(zeros), treasury)],
				noQuay: [idle, sales]
			};

			const read = charge => {
				const planned = people(true, ...charge);
				return { roles: Object.keys(planned), trips: Object.fromEntries(Object.entries(planned).map(([role, { trips }]) => [role, trips.map(({ start, duration }) => fixed([start, duration]))])) };
			};

			// Une cuisson du bourg sans les ancres de ses lieux : les postes tenus aux clients et au dépôt n existent pas
			const bare = TownPeople.plan(plan(true), () => null, treasury.months, treasury.monthLength, true);

			// Le chargeur et les pousseurs ne viennent qu avec une récolte, les équipiers qu au champ dessiné
			// (`testPeopleStayUnderTheCeilingAndDoublesStandApart`)
			process.stdout.write(JSON.stringify({ ...Object.fromEntries(Object.entries(charges).map(([key, charge]) => [key, read(charge)])), bare: Object.keys(bare), cast: Object.keys(TownPeople.CAST).filter(role => role !== TownPeople.LOADER && TownPeople.PUSHERS.includes(role) === false && TownPeople.GESTURES[role]?.picks === undefined) }));
		');

		$this->assertEquals($town['cast'], $town['full']['roles'], 'un quai et un étalage, sans récolte : tout le monde sauf le chargeur, les pousseurs et les équipiers');

		foreach(['noRight' => 'sans le droit d\'analyser les ventes', 'noPile' => 'sans vente livrée'] as $case => $label) {
			$this->assertEquals($town['cast'], $town[$case]['roles'], $label.' : tout le monde, le vendeur et ses acheteurs compris');
		}

		$this->assertEquals($town['cast'], $town['noQuay']['roles'], 'sans quai, tout le monde');
		$this->assertEquals($town['full']['trips']['receiver'], $town['noQuay']['trips']['receiver'], 'et celui qui reçoit le camion vient à lui chaque mois, le camion sortant chaque mois (FLX-76)');
		$this->assertEquals(['receiver', 'keeper', 'associateWest', 'associateEast'], $town['bare'], 'sans les ancres des lieux, ni vendeur ni acheteurs aux clients, ni gardien dans la baie du dépôt');

	}

	/**
	 * Un mois arrêté montre chacun à son poste, debout. Toute sortie est finie avant l'arrêt, et le mouvement réduit n'en
	 * planifie aucune. La présidente seule fait un tour de six mois, celui de la maquette, que les mois ne coupent pas
	 * (`annee.js:452-476`, `testPresidentPacesThenSlumpsOnHerBench` de `People`). Le seul mois de ventes, quatre
	 * acheteurs viennent l'un après l'autre au comptoir, et le vendeur les sert sans quitter son poste. Le gardien charge
	 * dans la baie du dépôt la seule palette qui part après le premier mois, une fois le camion garé au rideau.
	 */
	public function testPeopleStandAtTheirPostWhenAMonthStops(): void {

		$stops = $this->node(self::getPeopleScript().'
			const planned = people(true);
			const away = [];
			let latest = 0;

			for(const [role, person] of Object.entries(planned)) {

				for(let month = 0; month < treasury.months && TownPeople.GESTURES[role]?.presides !== true; month++) {

					const { x, z, heading, pose } = TownPeople.placeAt(person, stop(month));

					if(pose !== "stand" || x !== person.at[0] || z !== person.at[1] || near(heading, TownPeople.getHeading(person.at, person.facing), 1e-9) === false) {
						away.push([role, month]);
					}

				}

				for(const { start, duration } of person.trips) {
					latest = Math.max(latest, (start + duration) % treasury.monthLength / treasury.monthLength);
				}

			}

			process.stdout.write(JSON.stringify({
				away, latest, stopAt: stop(0) / treasury.monthLength,
				trips: Object.fromEntries(Object.entries(planned).map(([role, { trips }]) => [role, trips.length])),
				served: [...new Set(TownPeople.CUSTOMERS.flatMap(role => planned[role].trips.map(({ start }) => Math.floor(start / treasury.monthLength))))],
				still: Object.values(people(false)).map(({ trips }) => trips.length),
				count: Object.keys(people(false)).length
			}));
		');

		$this->assertEquals([], $stops['away'], 'à l\'arrêt de chaque mois, chacun est à son poste, debout, tourné vers ce qu\'il regarde');
		$this->assertTrue($stops['latest'] < $stops['stopAt'], 'toute sortie est finie avant l\'arrêt du mois ('.round($stops['latest'] * 100).' % du mois)');
		$this->assertEquals([3, 3, 3, 3], [$stops['trips']['customerFirst'], $stops['trips']['customerSecond'], $stops['trips']['customerThird'], $stops['trips']['customerFourth']], 'le mois de ventes, chaque acheteur vient au comptoir, recule d\'un pas pour payer et rentre chez lui');
		$this->assertEquals([2], $stops['served'], 'et seulement ce mois-là, le seul où l\'étalage vend');
		$this->assertEquals(0, $stops['trips']['seller'], 'le vendeur sert derrière l\'étal sans quitter son poste, et sans récolte, n\'a pas d\'étal à garnir');
		$this->assertEquals(4, $stops['trips']['keeper'], 'le magasinier fait les quatre traites de la palette, au mois où le camion en livre une');
		$this->assertEquals(2, $stops['trips']['guard'], 'le gardien fait les deux traites du chargement, de la pile au hayon puis à son poste, le mois qui précède la livraison');
		$this->assertEquals([0, 0], [$stops['trips']['associateWest'], $stops['trips']['associateEast']], 'les autres ne quittent pas leur poste dans ce temps');
		$this->assertEquals([13, 0], [$stops['count'], array_sum($stops['still'])], 'mouvement réduit : les treize à leur poste, aucune sortie');

	}

	/**
	 * Celui qui reçoit le camion et le magasinier se tiennent à l'ouest du cochon, tournés vers l'arrêt du camion sur la
	 * place, comme le producteur et le magasinier de la maquette (POC annee.js:143-145, :195). Celui qui reçoit salue le
	 * camion arrivé sur la place, fait ses pas, attend debout tourné vers le cochon, se tourne vers le camion pour lui dire
	 * au revoir et regagne son poste, à chaque passage, achat réglé ou non (FLX-76). D'un bout à l'autre de l'exercice, avec
	 * un plan comme au champ dessiné, aucun véhicule, remorque comprise, ne passe à moins de 2 m de leur corps, ni le cochon
	 * à sa plus grande taille à moins de 1,5 m : le couloir qu'ils tiennent est la bande qui reste entre le cochon plein et
	 * la voie du camion. Le magasinier n'en sort que pour porter la palette du hayon à la remorque (`TownPeople.carry()`),
	 * où il marche entre les véhicules arrêtés, que les règles de PER-04 jugent. Les pièces sont à `Piles`.
	 */
	public function testFarmerAndKeeperStandWestOfThePig(): void {

		$west = $this->node(self::getPeopleScript().'
			const read = .01;
			const roles = ["receiver", "keeper"];

			// L écart entre un corps qui marche et une boite cuite `[min, max]`, posée en `[x, z]`, tournée de `yaw` et mise à
			// l échelle `scale`, en mètres du plateau
			const gap = ([[west, , north], [east, , south]], [x, z, yaw], scale, at, slug) => {
				const alongX = ((at.x - x) * Math.cos(yaw) - (at.z - z) * Math.sin(yaw)) / scale;
				const alongZ = ((at.x - x) * Math.sin(yaw) + (at.z - z) * Math.cos(yaw)) / scale;
				return Math.hypot(Math.max(west - alongX, 0, alongX - east), Math.max(north - alongZ, 0, alongZ - south)) * scale - sweep(slug);
			};

			// Le cochon plein, tourné comme TownScene le pose : l ellipse inscrite dans sa boite, que `Piles` et `Vehicles`
			// contournent aussi, la boite elle-même débordant de son corps arrondi dans ses coins. L écart est la marge dont
			// l ellipse peut grandir avant de toucher le corps qui marche
			const [[minX, , minZ], [maxX, , maxZ]] = baked.tresorerie.box.map(corner => corner.map(value => value * TownScene.PIG_FULL));
			const [cos, sin] = [Math.cos(TownScene.PIG_TURN), Math.sin(TownScene.PIG_TURN)];
			const [middleX, middleZ] = [(minX + maxX) / 2, (minZ + maxZ) / 2];
			const [centerX, centerZ] = [middleX * cos + middleZ * sin, middleZ * cos - middleX * sin];
			const pigGap = (at, slug) => {

				const [along, across] = [(at.x - centerX) * cos - (at.z - centerZ) * sin, (at.x - centerX) * sin + (at.z - centerZ) * cos];
				let [low, high] = [-5, 20];

				for(let step = 0; step < 40; step++) {
					const margin = (low + high) / 2;
					[low, high] = (Math.hypot(along / ((maxX - minX) / 2 + margin), across / ((maxZ - minZ) / 2 + margin)) > 1) ? [margin, high] : [low, margin];
				}

				return low - sweep(slug);

			};

			const measure = ({ vehicles, planned, months }) => {

				const nearest = Object.fromEntries(roles.map(role => [role, { vehicle: [Infinity, null], pig: Infinity, west: Infinity }]));

				for(let time = 0; time <= months * treasury.monthLength; time += read) {

					const bodies = Object.values(vehicles).flatMap(vehicle => {
						const placed = TownVehicles.placeAt(vehicle, time);
						return vehicle.models.map((slug, index) => [slug, placed[index]]);
					});

					for(const role of roles) {

						if(planned[role].hauls.some(({ leave, back }) => time >= leave && time < back)) {
							continue;
						}

						const at = TownPeople.placeAt(planned[role], time);
						const place = nearest[role];

						for(const [slug, body] of bodies) {

							const closest = gap(common[slug].box, body, TownVehicles.SCALES[slug], at, planned[role].slug);

							if(closest < place.vehicle[0]) {
								place.vehicle = [closest, slug];
							}

						}

						place.pig = Math.min(place.pig, pigGap(at, planned[role].slug));
						place.west = Math.min(place.west, -at.x);

					}

				}

				return nearest;

			};

			const vehicles = plan(true);
			const person = people(true).receiver;
			const trips = vehicles.truck.trips.filter(trip => TownVehicles.isReversing(trip) === false);
			const at = (time, point) => {
				const { x, z, pose, heading } = TownPeople.placeAt(person, time);
				return [fixed([x, z]), pose, fixed([heading]), fixed([TownPeople.getHeading(point, TownPeople.GESTURES.receiver.gaze)])];
			};

			process.stdout.write(JSON.stringify({
				nearest: Object.fromEntries(Object.entries(towns()).map(([variant, town]) => [variant, measure(town)])),
				posts: roles.map(role => [TownPeople.POSTS[role].at, Math.hypot(...TownPeople.POSTS[role].at)]),
				to: TownPeople.GESTURES.receiver.to,
				reach: Math.hypot(...TownPeople.GESTURES.receiver.to),
				trips: [trips.length, person.trips.length],
				outs: trips.filter(trip => TownVehicles.isReturn(trip) === false).map(trip => fixed([trip.start + trip.duration + TownPeople.SALUTE])),
				leaves: person.trips.filter(({ to }) => to > 0).map(({ start }) => fixed([start])),
				returns: [trips.filter(trip => TownVehicles.isReturn(trip)).map(trip => fixed([trip.start + TownPeople.FAREWELL])), person.trips.filter(({ to }) => to === 0).map(({ start }) => fixed([start]))],
				waiting: at(trips[1].start - .1, TownPeople.GESTURES.receiver.to),
				farewell: [TownPeople.placeAt(person, trips[1].start + TownPeople.FAREWELL - .05).heading, TownPeople.getHeading(TownPeople.GESTURES.receiver.to, TownVehicles.getStop(vehicles.truck))].map(heading => fixed([heading])),
				pace: person.path.length / person.trips[0].duration / TownPeople.SCALE,
				keeper: [people(true).keeper.trips.length, people(true).keeper.hauls.length],
				idle: TownPeople.plan(plan(true, idle, sales), anchors, treasury.months, treasury.monthLength, true).receiver.trips.length
			}));
		');

		foreach($west['nearest'] as $variant => $town) {

			foreach($town as $role => ['vehicle' => [$vehicle, $slug], 'pig' => $pig, 'west' => $westward]) {
				$this->assertTrue($vehicle > 2, $variant.', aucun véhicule ne passe à moins de 2 m de « '.$role.' » (au plus près « '.$slug.' », à '.round($vehicle, 2).' m, rayon de son corps en marche déduit)');
				$this->assertTrue($pig > 1.5, $variant.', le cochon plein reste à plus de 1,5 m de « '.$role.' » (à '.round($pig, 2).' m, rayon de son corps en marche déduit)');
				$this->assertTrue($westward > 0, $variant.', « '.$role.' » reste à l\'ouest du cochon');
			}

		}

		foreach($west['posts'] as [$post, $distance]) {
			$this->assertTrue($distance < 12, 'son poste ('.implode(' ; ', $post).') est à moins de 12 m du cochon, à '.round($distance, 1).' m');
		}

		$this->assertTrue($west['reach'] < 12, 'et le bout de ses pas aussi ('.round($west['reach'], 1).' m)');
		$this->assertEquals([10, 10], $west['trips'], 'une sortie et un retour par passage du camion');
		$this->assertEquals($west['outs'], $west['leaves'], 'il part une fois salué le camion arrivé sur la place');
		$this->assertEquals($west['returns'][0], $west['returns'][1], 'et regagne son poste une fois salué son départ de la place');
		$this->assertEquals([$west['to'], 'stand', $west['waiting'][3]], [$west['waiting'][0], $west['waiting'][1], $west['waiting'][2]], 'entre les deux, il attend debout au bout de ses pas, tourné vers le cochon');
		$this->assertEquals($west['farewell'][1], $west['farewell'][0], 'et se tourne vers le camion arrêté pour lui dire au revoir');
		$this->assertTrue(abs($west['pace'] - 1.4) < 1e-9, 'il marche à 1,4 m/s à taille réelle');
		$this->assertEquals([4, 1], $west['keeper'], 'le magasinier ne quitte son poste que pour porter la palette du mois payé, en quatre traites');
		$this->assertEquals(10, $west['idle'], 'sans achat réglé, celui qui reçoit sort quand même avec le camion');

	}

	/**
	 * Le camion arrêté au bout de sa voie, hayon abattu, ne cache à la caméra d'ouverture celui qui le reçoit ni à son
	 * poste ni au bout de ses pas. Un point au nord-est du camion, qu'il cache, prouve que la visée le rencontre. L'écart
	 * de celui qui reçoit à tout véhicule est borné par `testFarmerAndKeeperStandWestOfThePig`.
	 */
	public function testReceiverStaysInSightOfTheOpenGate(): void {

		$receiver = $this->node(self::getPeopleScript().'
			const truck = plan(true).truck;
			const person = people(true).receiver;
			const [go] = truck.trips;

			// Le camion au bout de sa voie, hayon abattu : sa caisse s allonge vers l arrière de la hauteur du hayon fermé,
			// de son pivot au haut de l ouverture
			const [endX, endZ, endYaw] = TownVehicles.placeAt(truck, go.start + go.duration)[0];
			const [[rear, , left], [nose, height, right]] = common.camion.box;
			const [pivot] = common.camion.pivots.hayon;
			const gate = 1.5;
			const ground = Math.hypot(225, 500);

			const inside = (x, z, y, back) => {
				const alongX = ((x - endX) * Math.cos(endYaw) - (z - endZ) * Math.sin(endYaw)) / TownVehicles.SCALES.camion;
				const alongZ = ((x - endX) * Math.sin(endYaw) + (z - endZ) * Math.cos(endYaw)) / TownVehicles.SCALES.camion;
				return alongX > back && alongX < nose && alongZ > left && alongZ < right && y < height * TownVehicles.SCALES.camion;
			};

			// Le même rayon parallèle à la visée de la caméra que pour le camion garé
			const isHidden = ([x, z]) => {

				for(let length = 0; length < 30; length += .05) {

					if(inside(x - 225 / ground * length, z + 500 / ground * length, 325 / ground * length, pivot - gate)) {
						return true;
					}

				}

				return false;

			};

			process.stdout.write(JSON.stringify({
				hidden: [isHidden(person.at), isHidden(TownPeople.GESTURES.receiver.to), isHidden([endX + 2, endZ - 4.5])],
				opening: TownVehicles.getOpening(truck, go.start + go.duration + TownVehicles.OPEN * treasury.monthLength)
			}));
		');

		$this->assertEquals(1, $receiver['opening'], 'le hayon est abattu pendant l\'arrêt du camion');
		$this->assertEquals([FALSE, FALSE, TRUE], $receiver['hidden'], 'ni à son poste ni au bout de ses pas le camion arrêté au bout de sa voie ne le cache à la caméra d\'ouverture, ce qu\'il ferait au nord-est du camion');

	}

	/**
	 * Le second vendeur garnit l'étal de la camionnette garée derrière lui, au mois qui suit chacun de ses retours, et
	 * seulement pendant qu'elle y est : jamais pendant qu'elle roule ni pendant qu'elle charge au hangar. L'étal ne monte
	 * qu'à ses poses. Le vendeur ne quitte pas son poste, avec ou sans récolte, et ne regarde que l'acheteur qu'il sert.
	 */
	public function testSecondSellerStocksTheStallFromTheParkedVan(): void {

		$stocked = $this->node(self::getPeopleScript().'
			const parked = people(true).seller;

			const { vehicles, harvest, planned, months } = stockedTown();
			const [home] = TownVehicles.ROUTES.van.points;
			const open = TownVehicles.OPEN * treasury.monthLength;
			const arrived = TownVehicles.RUNS[2].at(-1)[1];
			const isHome = time => {
				const [x, z] = TownVehicles.placeAt(vehicles.van, time)[0];
				return Math.hypot(x - home[0], z - home[1]) <= .01;
			};

			const loads = harvest.loads.filter(({ crates }) => crates > 0);
			// Hors des apports, il regarnit aussi l étal de sa réserve : ne comptent que les poses d un déchargement
			const isUnloading = time => loads.some(({ unloading }) => unloading.left <= time && time <= unloading.back);
			const stows = planned.sellerSecond.moves.filter(([start, kind]) => kind === "stow" && isUnloading(start)).map(([start]) => start);
			const shelved = stows.filter(isHome);

			process.stdout.write(JSON.stringify({
				seller: planned.seller.trips.length,
				parkedAll: stows.length === shelved.length && stows.length > 0,
				arrivals: loads.map(({ arrival }) => Math.floor(arrival / treasury.monthLength)),
				months: [...new Set(shelved.map(start => Math.floor(start / treasury.monthLength)))],
				still: shelved.every(start => isHome(start + TownPeople.STOW)),
				// Juste avant la première pose, l étal n a rien de ce chargement ; juste après, il a sa part
				stall: [shelved[0] - .01, shelved[0] + TownPeople.STOW].map(time => harvest.getState(time).stall),
				parked: [parked.trips.length, [...new Set(parked.watches.map(([, , point]) => JSON.stringify(point)))].length],
				// Pleine, la camionnette se décharge dans le mois qui suit son arrivée
				full: TownPeople.getUnloading(TownPeople.getMarket(anchors), arrived * treasury.monthLength, TownPeople.HAND_MOST, open).end < (1 + 1) * treasury.monthLength,
				closed: loads.every(({ unloading }) => unloading.end <= months * treasury.monthLength)
			}));
		');

		$this->assertTrue($stocked['full'], 'pleine, la camionnette se décharge avant la fin du mois qui suit son arrivée');
		$this->assertTrue($stocked['closed'], 'chaque déchargement finit avant la clôture');
		$this->assertEquals(0, $stocked['parked'][0], 'sans récolte, la camionnette reste à sa place, sans rien à décharger : le vendeur ne quitte pas son poste');
		$this->assertEquals(2, $stocked['parked'][1], 'et ne regarde que les acheteurs qu\'il sert, à l\'une ou l\'autre place du comptoir');
		$this->assertEquals(0, $stocked['seller'], 'avec la récolte non plus, le vendeur ne quitte pas son poste');
		$this->assertEquals([3], $stocked['arrivals'], 'avec la récolte, la camionnette rentre au mois 3, et ne repart pas pour le dernier mois : son déchargement ne finirait pas avant la clôture, les caisses restent au tas');
		$this->assertEquals(array_map(fn($month) => $month + 1, $stocked['arrivals']), $stocked['months'], 'le second vendeur garnit l\'étal au mois qui suit chacun des retours de la camionnette : la camionnette se gare à la fin du mois (`TownVehicles.RUNS`)');
		$this->assertTrue($stocked['parkedAll'], 'chaque pose d\'un déchargement se fait camionnette garée à sa place');
		$this->assertTrue($stocked['still'], 'elle est à sa place pendant chacune de ses poses');
		$this->assertTrue($stocked['stall'][0] < $stocked['stall'][1], 'l\'étal monte à sa pose ('.$stocked['stall'][0].' puis '.$stocked['stall'][1].' caisses)');

	}

	/**
	 * Le second vendeur ne quitte pas sa zone, de son poste à la réserve, de la réserve à son poste de pose sur l'étal, et
	 * de là à son poste, sauf pour décharger la camionnette garée, où il suit le couloir de son poste au bord du fourgon,
	 * qu'il aborde dans l'axe de ses portes, et à l'étal. Sur tout l'exercice, avec un plan comme au champ dessiné, il reste
	 * à plus de 3 m des places du comptoir, mesurées sur le marché et non sur sa zone, et à plus de 0,8 m du vendeur et de
	 * chaque acheteur.
	 */
	public function testSecondSellerKeepsToHisZone(): void {

		$zone = $this->node(self::getPeopleScript().'
			const step = .05;
			const margin = .05;
			const market = TownPeople.getMarket(anchors);
			const [vanX, vanZ] = TownVehicles.ROUTES[TownVehicles.VAN].idle;
			const drop = [vanX + TownPeople.UNLOAD_DROP, vanZ];
			const axis = [drop[0] + TownPeople.UNLOAD_AXIS, vanZ];

			// L écart d un point au plus proche des segments `[a, b]` de `lines`
			const gap = ([x, z], lines) => Math.min(...lines.map(([[ax, az], [bx, bz]]) => {
				const [dx, dz] = [bx - ax, bz - az];
				const along = Math.max(0, Math.min(1, ((x - ax) * dx + (z - az) * dz) / (dx * dx + dz * dz)));
				return Math.hypot(x - ax - along * dx, z - az - along * dz);
			}));

			const read = (planned, loads, months) => {

				const second = planned[TownPeople.SELLER_SECOND];
				const others = [TownPeople.SELLER, ...TownPeople.CUSTOMERS].map(role => planned[role]);
				const unloadings = loads.flatMap(({ unloading }) => (unloading === null) ? [] : [unloading]);
				let outside = 0;
				let corridor = 0;
				let nearest = Infinity;
				let counter = Infinity;

				for(let time = 0; time < months * treasury.monthLength; time += step) {

					const { x, z } = TownPeople.placeAt(second, time);
					const isUnloading = unloadings.some(({ left, back }) => left <= time && time <= back);
					const lines = isUnloading ? [[market.second, axis], [axis, drop], [axis, market.stack], [market.second, market.stack]] : [[market.second, market.reserve], [market.reserve, market.stack], [market.second, market.stack]];

					if(gap([x, z], lines) > margin) {
						outside++;
					}

					if(isUnloading) {
						corridor++;
					}

					counter = Math.min(counter, ...market.spots.map(([spotX, spotZ]) => Math.hypot(spotX - x, spotZ - z)));

					for(const person of others) {
						const placed = TownPeople.placeAt(person, time);
						nearest = Math.min(nearest, Math.hypot(placed.x - x, placed.z - z));
					}

				}

				return { outside, corridor, nearest, counter, trips: second.trips.length };

			};

			const { harvest, planned, months } = stockedTown();
			const drawn = drawnTown();

			process.stdout.write(JSON.stringify({
				stocked: read(planned, harvest.loads, months),
				drawn: read(drawn.planned, drawn.harvest.loads, drawn.months),
				still: people(false)[TownPeople.SELLER_SECOND].trips.length
			}));
		');

		foreach(['stocked' => 'avec un plan', 'drawn' => 'au champ dessiné'] as $key => $label) {
			$this->assertEquals(0, $zone[$key]['outside'], $label.', le second vendeur reste entre son poste, la réserve et son poste de pose, ou dans le couloir du déchargement');
			$this->assertTrue($zone[$key]['trips'] > 0, $label.', il regarnit l\'étal de sa réserve hors des apports');
			$this->assertTrue($zone[$key]['counter'] > 3, $label.', il reste à '.round($zone[$key]['counter'], 2).' m au plus près des places du comptoir');
			$this->assertTrue($zone[$key]['nearest'] > .8, $label.', il reste à '.round($zone[$key]['nearest'], 2).' m au plus près du vendeur et des acheteurs');
		}

		$this->assertTrue($zone['stocked']['corridor'] > 0, 'avec un plan, il décharge la camionnette');
		$this->assertEquals(0, $zone['still'], 'mouvement réduit : il reste à son poste');

	}

	/**
	 * La réserve du second vendeur, une pile de caisses posée avec le marché, avec un plan, au champ dessiné et quand il
	 * garnit l'étal, en mouvement comme à l'arrêt : personne ne la traverse sur tout l'exercice. Lui s'arrête devant pour y
	 * prendre, son corps et la caisse qu'il tient restant hors de la pile quel que soit son cap ; tout autre en reste
	 * plus loin que le rayon de son corps en marche, et aucun véhicule ne la touche.
	 */
	public function testSecondSellerReserveStandsClear(): void {

		$reserve = $this->node(self::getPeopleScript().'
			const step = .05;
			const [[minX, minY, minZ], [maxX, maxY, maxZ]] = common.caisse.box;
			const townBin = readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/model/models.bin').');
			const positions = new Int16Array(townBin.buffer.slice(townBin.byteOffset, townBin.byteOffset + townBin.byteLength), 0, JSON.parse(readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/model/models.json').', "utf8")).vertices * 3);
			const width = TownVehicles.CRATE * TownPeople.SCALE;
			const depth = width * (maxZ - minZ) / (maxX - minX);
			const [across] = TownPeople.RESERVE;
			const half = [(across - 1) / 2 * width * TownHarvest.GAP + width / 2, depth / 2];

			const read = ({ vehicles, planned, months }) => {

				const { at: [centerX, centerZ], heading } = planned[TownPeople.SELLER_SECOND].reserve;
				const toPile = (x, z) => [(x - centerX) * Math.cos(heading) - (z - centerZ) * Math.sin(heading), (x - centerX) * Math.sin(heading) + (z - centerZ) * Math.cos(heading)];
				const outside = (x, z) => {
					const [a, b] = toPile(x, z);
					return Math.hypot(Math.max(Math.abs(a) - half[0], 0), Math.max(Math.abs(b) - half[1], 0));
				};

				// Les coins et les milieux des bords de l emprise, en mètres du plateau
				const rim = [[-1, -1], [-1, 1], [1, -1], [1, 1], [0, -1], [0, 1], [-1, 0], [1, 0]].map(([sideA, sideB]) => [
					centerX + sideA * half[0] * Math.cos(heading) + sideB * half[1] * Math.sin(heading),
					centerZ - sideA * half[0] * Math.sin(heading) + sideB * half[1] * Math.cos(heading)
				]);

				// Ce qui s avance le plus loin de son milieu, quel que soit son cap : le coin de sa boite cuite, ou le coin avant de
				// la caisse qu il tient, à `figure.hold()` contre son torse (`box(torso).max.z + .01`, long côté vers l avant),
				// plus ce qu un pas lance. Il la tient en arrivant pour la poser et en se relevant après l avoir prise
				const { slug } = planned[TownPeople.SELLER_SECOND];
				const [[bodyWest, , bodyNorth], [bodyEast, , bodySouth]] = baked[slug].box;
				const torso = Math.max(...baked[slug].parts.filter(({ name }) => name === "torse").flatMap(({ offset, count }) => Array.from({ length: count }, (_, vertex) => bodyNorth + (positions[(baked[slug].offset + offset + vertex) * 3 + 2] + 32767) / 65534 * (bodySouth - bodyNorth))));
				const body = Math.max(Math.hypot(Math.max(-bodyWest, bodyEast), Math.max(-bodyNorth, bodySouth)) * TownPeople.SCALE, Math.hypot((torso + .01) * TownPeople.SCALE + width, depth / 2)) + .05;

				let second = Infinity;
				let others = Infinity;
				let vehicle = Infinity;

				for(let time = 0; time < months * treasury.monthLength; time += step) {

					for(const [role, person] of Object.entries(planned)) {

						const { x, z } = TownPeople.placeAt(person, time);

						if(role === TownPeople.SELLER_SECOND) {
							second = Math.min(second, outside(x, z) - body);
						} else {
							others = Math.min(others, outside(x, z) - sweep(person.slug));
						}

					}

					for(const [key, driven] of Object.entries(vehicles)) {
						const bodies = TownVehicles.placeAt(driven, time);
						TownVehicles.ROUTES[key].models.forEach((slug, index) => {
							const [x, z, yaw] = bodies[index];
							const [[west, , north], [east, , south]] = common[slug].box;
							rim.forEach(([pointX, pointZ]) => {
								const alongX = ((pointX - x) * Math.cos(yaw) - (pointZ - z) * Math.sin(yaw)) / TownVehicles.SCALES[slug];
								const alongZ = ((pointX - x) * Math.sin(yaw) + (pointZ - z) * Math.cos(yaw)) / TownVehicles.SCALES[slug];
								vehicle = Math.min(vehicle, Math.hypot(Math.max(west - alongX, 0, alongX - east), Math.max(north - alongZ, 0, alongZ - south)) * TownVehicles.SCALES[slug]);
							});
						});
					}

				}

				return { second, others, vehicle };

			};

			const still = people(false)[TownPeople.SELLER_SECOND].reserve;

			process.stdout.write(JSON.stringify({
				...Object.fromEntries(Object.entries({ ...towns(), "garni": stockedTown() }).map(([label, town]) => [label, read(town)])),
				still: still !== null
			}));
		');

		$this->assertTrue($reserve['still'], 'mouvement réduit : la réserve se pose aussi');

		foreach(['avec plan', 'sans plan', 'garni'] as $label) {
			$this->assertTrue($reserve[$label]['second'] > 0, $label.', le second vendeur s\'arrête devant la pile sans que son corps y entre ('.round($reserve[$label]['second'], 2).' m de marge au plus près)');
			$this->assertTrue($reserve[$label]['others'] > 0, $label.', personne d\'autre ne l\'approche à moins du rayon de son corps en marche ('.round($reserve[$label]['others'], 2).' m de marge au plus près)');
			$this->assertTrue($reserve[$label]['vehicle'] > 0, $label.', aucun véhicule ne la touche (à '.round($reserve[$label]['vehicle'], 2).' m au plus près)');
		}

	}

	/**
	 * Au poste, chacun attend comme dans la maquette, et l'attente lui tourne la tête sur l'horloge de la page
	 * (`updateIdle()`), sauf pendant un geste du poste, qui la suspend. Le gardien se tourne vers le camion qui rentre
	 * à sa place et le salue, le magasinier s'accroupit trois fois à demi vers la palette qui descend du camion arrêté sur la
	 * place, et le vendeur prend une caisse sous l'étal, à demi accroupi, et la tend à l'acheteur, qui la reçoit, paie et
	 * l'emporte chez lui (PER-22). Sous `prefers-reduced-motion`, aucun geste.
	 */
	public function testPeopleMakeTheirGesturesAtTheirPost(): void {

		$manners = $this->node(self::getPeopleScript().'
			const vehicles = plan(true);
			const planned = people(true);
			const { guard, keeper, seller } = planned;
			const manner = (person, time) => {
				const { kneel, salute, carry } = TownPeople.placeAt(person, time);
				return [fixed([kneel, salute]), carry];
			};

			const [arrival] = TownPeople.watch(vehicles.truck);
			// La première palette, que le magasinier soulève au bout du hayon, tourné vers le camion arrêté
			const [haul] = keeper.hauls;
			const pallet = TownVehicles.getDrop(vehicles.truck, TownVehicles.UNLOAD_PALLET[0]);
			const truckStop = TownVehicles.getStop(vehicles.truck);
			const take = seller.moves.find(([, kind]) => kind === "take")[0];
			const tend = seller.moves.find(([, kind]) => kind === "tend")[0];

			const carries = person => person.trips.map(({ start, duration }) => TownPeople.placeAt(person, start + duration / 2).carry);
			const still = Object.values(people(false)).flatMap(person => [1.3, 22.7, 24.4, 47].map(time => TownPeople.placeAt(person, time)));

			process.stdout.write(JSON.stringify({
				guard: [guard.moves.filter(([, kind]) => kind === "salute").map(([start]) => start), TownPeople.watch(vehicles.truck).map(([start]) => start)],
				salute: [TownPeople.placeAt(guard, arrival[0] + TownPeople.SALUTE / 2).salute, TownPeople.placeAt(guard, arrival[0] + TownPeople.SALUTE + .01).salute, TownPeople.placeAt(guard, arrival[0] + TownPeople.SALUTE / 2).waiting],
				guardHeading: [fixed([TownPeople.placeAt(guard, (arrival[0] + arrival[1]) / 2).heading]), fixed([TownPeople.getHeading(guard.at, arrival[2])])],
				bows: [haul.lift + TownPeople.PALLET_LIFT / 2, haul.put + TownPeople.PALLET_SET / 2].map(time => TownPeople.placeAt(keeper, time).kneel),
				rested: [TownPeople.placeAt(keeper, haul.lift - .01).kneel, TownPeople.placeAt(keeper, haul.put + TownPeople.PALLET_SET + .01).kneel],
				keeperHeading: [fixed([TownPeople.placeAt(keeper, haul.lift).heading]), fixed([TownPeople.getHeading(pallet, truckStop)])],
				take: [manner(seller, take + TownPeople.STOW * .4)[1], manner(seller, take + TownPeople.STOW * .6)[1], TownPeople.placeAt(seller, take + TownPeople.STOW / 2).kneel, take < tend],
				tend: [manner(seller, tend + TownPeople.TEND * .4)[1], manner(seller, tend + TownPeople.TEND * .6)[1]],
				carries: Object.fromEntries([TownPeople.SELLER, ...TownPeople.CUSTOMERS].map(role => [role, carries(planned[role])])),
				waiting: [TownPeople.placeAt(guard, 3).waiting, TownPeople.placeAt(guard, 5).waiting],
				still: still.every(({ kneel, salute }) => kneel === 0 && salute === 0)
			}));
		');

		$this->assertEquals($manners['guard'][1], $manners['guard'][0], 'le gardien salue le camion chaque fois qu\'il rentre à sa place');
		$this->assertTrue($manners['salute'][0] > .9 and $manners['salute'][1] === 0, 'le bras levé au milieu du salut, baissé après');
		$this->assertEquals($manners['guardHeading'][1], $manners['guardHeading'][0], 'et le regarde s\'y arrêter');
		$this->assertTrue($manners['salute'][2] < .01, 'et le salut suspend l\'attente, qui ne détourne pas sa tête du camion (il en reste '.round($manners['salute'][2], 3).')');
		$this->assertTrue(min($manners['bows']) > .599 and $manners['rested'] === [0, 0], 'le magasinier s\'accroupit à demi pour soulever la palette du hayon puis pour la poser sur la remorque, aux six dixièmes de l\'accroupi comme dans la maquette, debout avant, relevé après');
		$this->assertEquals($manners['keeperHeading'][1], $manners['keeperHeading'][0], 'tourné vers le camion arrêté quand il soulève la palette');
		$this->assertEquals([FALSE, TRUE, TRUE], [$manners['take'][0], $manners['take'][1], $manners['take'][3]], 'le vendeur prend une caisse sous l\'étal, avant de la tendre');
		$this->assertTrue($manners['take'][2] > .599, 'à demi accroupi');
		$this->assertEquals([TRUE, FALSE], $manners['tend'], 'il la tient en tendant les bras, puis l\'a donnée');
		$buyer = [FALSE, TRUE, TRUE];
		$this->assertEquals(['seller' => [], 'customerFirst' => $buyer, 'customerSecond' => $buyer, 'customerThird' => $buyer, 'customerFourth' => $buyer], $manners['carries'], 'chaque acheteur vient les mains vides et repart avec sa caisse, du pas en arrière jusque chez lui ; le vendeur sert sans quitter son poste');
		$this->assertEquals([1, 1], $manners['waiting'], 'au poste, il attend en entier, et l\'attente lui tourne la tête sur l\'horloge de la page (`People`, `testIdleLivesOnThePageClock`)');
		$this->assertTrue($manners['still'], 'sous prefers-reduced-motion, aucun geste au poste');

	}

	/**
	 * Les mois où le magasinier et les associés sautent de joie : ceux où des pièces sortent vers les salariés, et ceux où
	 * des pièces arrivent des associés (PER-18, 27). Une paie trop petite pour faire une pièce ne fait sauter personne, un
	 * exercice sans salariés ni associés non plus, et `TownScene.draw()` passe ces mois aux gens.
	 */
	public function testPeopleCheerOnTheMonthsOfAPayAndOfAContribution(): void {

		$occasions = $this->node(self::getPeopleScript().'
			const four = { monthLength: TownScene.MONTH, months: 4, coin: 100 };
			const flows = new TownFlows({
				staff: [{ account: "64100000", label: "", in: [0, 0, 0, 0], out: [0, 300, 0, 40] }],
				associates: [{ account: "45500000", label: "", in: [0, 0, 500, 0], out: [0, 0, 0, 0] }]
			}, four);

			process.stdout.write(JSON.stringify({
				dated: TownScene.getOccasions(flows, four.months),
				none: TownScene.getOccasions(new TownFlows({}, four), four.months),
				drawn: /TownPeople\.plan\([^;]*TownScene\.getOccasions\(this\.flows, this\.treasury\.months\), this\.harvest, this\.drawnField, this\.payload\.team \?\? \[\], this\.sales\.getAmounts\(this\.treasury\.months\)\)/.test(TownScene.prototype.draw.toString())
			}));
		');

		$this->assertEquals(['pay' => [1], 'contribution' => [2]], $occasions['dated'], 'une paie le deuxième mois, un apport le troisième ; les 40 € du quatrième ne font pas une pièce de 100 €');
		$this->assertEquals(['pay' => [], 'contribution' => []], $occasions['none'], 'sans salariés ni associés, personne ne saute');
		$this->assertTrue($occasions['drawn'], 'TownScene.draw() passe ces mois à TownPeople.plan()');

	}

	/**
	 * Personne n'est sur le passage d'un véhicule : d'un bout à l'autre de l'exercice, le cercle qui contient le corps de
	 * chacun reste hors de la boite de chaque véhicule, remorque comprise, où qu'il roule et où qu'il se gare. Le second
	 * vendeur, qui prend ses piles au bord de la camionnette, s'en tient à `REAR` au moins, sauf derrière elle, dans l'axe
	 * de ses portes ouvertes, la camionnette arrêtée, où il prend : là, il n'y entre pas, rien de plus (admis le
	 * 2026-11-05).
	 */
	public function testNoVehicleEverRunsIntoAPerson(): void {

		$town = $this->node(self::getPeopleScript().'
			const vehicles = harvested(true);
			reaped.plan(vehicles.van, anchors);
			const planned = TownPeople.plan(vehicles, anchors, treasury.months, treasury.monthLength, true, undefined, reaped, false, team);
			// Derrière `utilitaire`, dans l axe de ses portes arrière, en unités de la cuisson : les vantaux ouverts
			// (`TownVehicles.PIECES`) s écartent jusqu à 0,844 de l axe. Ce qu il y a là, portes ouvertes et camionnette arrêtée,
			// est ce que le second vendeur y prend
			const AXIS = .844;
			const REAR = .4;
			const isBehind = (vehicle, time, alongX, alongZ, rear) => TownVehicles.getOpening(vehicle, time) === 1
				&& TownMotion.driveAt(vehicle.trips, time) === TownMotion.driveAt(vehicle.trips, time - .002)
				&& alongX <= rear && Math.abs(alongZ) <= AXIS;

			const nearest = {};
			const behind = { gap: Infinity, time: null, at: null };
			const moved = new Set();

			// L exercice est lu toutes les deux millisecondes, et rien ne mesure ce qui se passe entre deux lectures : le
			// plus long pas qu un véhicule et une personne font de l une à l autre est donc relevé, et l écart doit le passer
			const last = {};
			const strides = { vehicle: 0, person: 0 };

			const stride = (kind, name, x, z) => {

				if(last[name] !== undefined) {
					strides[kind] = Math.max(strides[kind], Math.hypot(x - last[name][0], z - last[name][1]));
				}

				last[name] = [x, z];

			};

			for(let time = 0; time <= treasury.months * treasury.monthLength; time += .002) {

				const places = Object.entries(planned).map(([role, person]) => [role, person.slug, TownPeople.placeAt(person, time)]);

				places.forEach(([role, , at]) => stride("person", role, at.x, at.z));

				for(const [key, vehicle] of Object.entries(vehicles)) {

					const bodies = TownVehicles.placeAt(vehicle, time);

					if(TownMotion.driveAt(vehicle.trips, time) > 1) {
						moved.add(key);
					}

					TownVehicles.ROUTES[key].models.forEach((slug, index) => {

						const [x, z, yaw] = bodies[index];
						const [[west, , north], [east, , south]] = common[slug].box;

						stride("vehicle", slug, x, z);

						for(const [role, figure, at] of places) {
							// La personne dans le repère du véhicule, à sa taille cuite
							const alongX = ((at.x - x) * Math.cos(yaw) - (at.z - z) * Math.sin(yaw)) / TownVehicles.SCALES[slug];
							const alongZ = ((at.x - x) * Math.sin(yaw) + (at.z - z) * Math.cos(yaw)) / TownVehicles.SCALES[slug];

							const gap = Math.hypot(Math.max(west - alongX, 0, alongX - east), Math.max(north - alongZ, 0, alongZ - south)) * TownVehicles.SCALES[slug] - sweep(figure);

							if(role === TownPeople.SELLER_SECOND && slug === "utilitaire") {

								if(isBehind(vehicle, time, alongX, alongZ, west)) {

									if(gap < behind.gap) {
										Object.assign(behind, { gap, time, at: [at.x, at.z] });
									}

									continue;

								}

								if(nearest[role] === undefined || gap - REAR < nearest[role][0]) {
									nearest[role] = [gap - REAR, slug];
								}

								continue;

							}

							if(nearest[role] === undefined || gap < nearest[role][0]) {
								nearest[role] = [gap, slug];
							}

						}

					});

				}

			}

			process.stdout.write(JSON.stringify({
				nearest, behind, moved: [...moved].sort(), roles: Object.keys(planned).length,
				step: strides.vehicle + strides.person
			}));
		');

		$this->assertEquals(['tractor', 'truck', 'van'], $town['moved'], 'les trois véhicules roulent dans cet exercice, la camionnette jusqu\'au hangar');
		$this->assertEquals(22, count($town['nearest']), 'les vingt-deux personnes sont mesurées, le chargeur, le second vendeur, les pousseurs et la fête compris');
		// Derrière la camionnette arrêtée, seule sa marche l'en rapproche, et elle finit au bord (`UNLOAD_DROP`) : un écart
		// positif suffit, la marge d'une lecture à l'autre ne vaut que pour deux corps qui bougent
		$this->assertTrue($town['behind']['gap'] > 0, 'derrière la camionnette arrêtée, portes ouvertes, le second vendeur n\'y entre pas (au plus près à '.round($town['behind']['gap'], 2).' m, à '.round($town['behind']['time'] ?? 0, 2).' s)');
		$this->assertTrue($town['step'] > 0, 'd\'une lecture à la suivante, un véhicule et une personne se rapprochent de '.round($town['step'], 2).' m au plus');

		foreach($town['nearest'] as $role => [$gap, $slug]) {
			$this->assertTrue($gap > $town['step'], $role.' reste hors d\'atteinte de « '.$slug.' », entre deux lectures comprises (au plus près à '.round($gap, 2).' m, rayon de son corps en marche déduit)');
		}

	}

	/**
	 * Personne ne se tient dans la distance d'arrêt d'un véhicule qui roule (PER-04) : là où il sera dans 0,6 s à son allure,
	 * et au moins 3 m plus loin sur sa route, comme `ecrasements()` de la maquette. La distance se mesure le long de sa
	 * route, virages compris, et non droit devant : un véhicule qui tourne ne passe pas là où pointait son capot. Celui qui
	 * s'arrête avant de l'avoir couverte la prolonge droit dans son sens de marche, pour que personne ne se tienne sous le
	 * nez d'un véhicule qui freine. Comme dans la maquette, la remorque n'est pas comptée. Le bourg se lit avec un plan, sur
	 * quatre mois, et sans plan, sur douze, autour du champ dessiné que laboure le tracteur de la ferme.
	 */
	public function testNobodyStandsInTheStoppingDistanceOfARollingVehicle(): void {

		$stopping = $this->node(self::getPeopleScript().'
			const read = .01;
			const reaction = .6;
			const least = 3;

			const gap = (slug, [x, z, yaw], at, figure) => {
				const [[west, , north], [east, , south]] = common[slug].box;
				const alongX = ((at.x - x) * Math.cos(yaw) - (at.z - z) * Math.sin(yaw)) / TownVehicles.SCALES[slug];
				const alongZ = ((at.x - x) * Math.sin(yaw) + (at.z - z) * Math.cos(yaw)) / TownVehicles.SCALES[slug];
				return Math.hypot(Math.max(west - alongX, 0, alongX - east), Math.max(north - alongZ, 0, alongZ - south)) * TownVehicles.SCALES[slug] - sweep(figure);
			};

			const measure = ({ vehicles, planned, months }) => {

				const count = Math.floor(months * treasury.monthLength / read);
				const nearest = {};
				let rolled = 0;

				// Chaque véhicule, lu à chaque instant, et le plus long pas qu un véhicule fait d une lecture à l autre
				const routes = Object.values(vehicles).map(vehicle => {
					const bodies = Array.from({ length: count + 1 }, (_, index) => TownVehicles.placeAt(vehicle, index * read)[0]);
					return { slug: vehicle.models[0], bodies, steps: bodies.slice(1).map(([x, z], index) => Math.hypot(x - bodies[index][0], z - bodies[index][1])) };
				});

				const stride = Math.max(...routes.flatMap(({ steps }) => steps));

				for(const { slug, bodies, steps } of routes) {

					steps.forEach((step, index) => {

						if(step < 1e-4) {
							return;
						}

						rolled++;

						// Sa route, de cet instant jusqu à ce qu il ait couvert sa distance d arrêt
						const reach = Math.max(least, reaction * step / read);
						const ahead = [];

						let covered = 0;

						for(let next = index + 1; next <= count && covered < reach && steps[next - 1] >= 1e-4; next++) {
							ahead.push(bodies[next]);
							covered += steps[next - 1];
						}

						const [lastX, lastZ, lastYaw] = ahead.at(-1);
						const [fromX, fromZ] = (ahead.length > 1) ? ahead.at(-2) : bodies[index];
						const [wayX, wayZ] = [lastX - fromX, lastZ - fromZ].map(part => part / Math.hypot(lastX - fromX, lastZ - fromZ));

						for(let more = stride; covered + more <= reach + stride; more += stride) {
							ahead.push([lastX + wayX * more, lastZ + wayZ * more, lastYaw]);
						}

						for(const [role, person] of Object.entries(planned)) {

							const at = TownPeople.placeAt(person, index * read);
							const closest = Math.min(...ahead.map(body => gap(slug, body, at, person.slug)));

							if(nearest[role] === undefined || closest < nearest[role][0]) {
								nearest[role] = [closest, slug];
							}

						}

					});

				}

				return { nearest, stride, rolled };

			};

			process.stdout.write(JSON.stringify(Object.fromEntries(Object.entries(towns()).map(([variant, town]) => [variant, measure(town)]))));
		');

		$this->assertEquals(['avec plan' => 22, 'sans plan' => 17], array_map(fn(array $town) => count($town['nearest']), $stopping), 'toutes les personnes sont mesurées, le chargeur, les pousseurs et la fête compris avec un plan, le second vendeur dans les deux');

		foreach($stopping as $variant => $town) {

			$this->assertTrue($town['rolled'] > 0, $variant.', des véhicules roulent dans cet exercice');

			foreach($town['nearest'] as $role => [$gap, $slug]) {
				$this->assertTrue($gap > $town['stride'], $variant.', '.$role.' ne se tient jamais dans la distance d\'arrêt de « '.$slug.' » (au plus près à '.round($gap, 2).' m, pour '.round($town['stride'], 2).' m entre deux lectures)');
			}

		}

	}

	/**
	 * Personne ne se tient dans la boite droit devant un véhicule qui roule (PER-04, `ecrasements()` de la maquette) : sa
	 * boite, allongée dans son sens de marche de 0,6 s de son allure et de 3 m au moins. Elle complète la mesure le long de
	 * la route (`testNobodyStandsInTheStoppingDistanceOfARollingVehicle`) : un capot lancé qui balaie quelqu'un dans un
	 * virage a l'air de l'écraser, même s'il ne passe pas sur lui. Comme dans la maquette, la remorque n'est pas comptée.
	 * Les deux bourgs, avec plan et sans, comme pour la distance d'arrêt. Un écart tranché le 2026-10-31 (`ecarts-poc.md`,
	 * PER-04) laisse le magasinier dans la boite du tracteur qui freine vers le quai, le temps de gagner le hayon avant la
	 * prise : toute sa sortie du tracteur y tient, ralentir le tracteur sous l'allure de la maquette ne l'en sort pas, et
	 * l'attendre lui ferait poser la palette après le départ. Cet écart est borné à 0,5 s par palette, avant la prise.
	 */
	public function testNobodyStandsInTheBoxAheadOfARollingVehicle(): void {

		$ahead = $this->node(self::getPeopleScript().'
			const read = .01;
			const reaction = .6;
			const least = 3;

			const measure = ({ vehicles, planned, months }) => {

				const count = Math.floor(months * treasury.monthLength / read);
				const nearest = {};
				const tolerated = [];
				const hauls = (planned[TownPeople.TENDER] === undefined) ? [] : planned[TownPeople.TENDER].hauls;
				let rolled = 0;
				let stride = 0;

				for(const vehicle of Object.values(vehicles)) {

					const slug = vehicle.models[0];
					const [[west, , north], [east, , south]] = common[slug].box;
					let before = TownVehicles.placeAt(vehicle, 0)[0];

					for(let index = 1; index <= count; index++) {

						const [x, z, yaw] = TownVehicles.placeAt(vehicle, index * read)[0];
						const step = Math.hypot(x - before[0], z - before[1]);
						const forward = (x - before[0]) * Math.cos(yaw) - (z - before[1]) * Math.sin(yaw);

						before = [x, z, yaw];

						if(step < 1e-4) {
							continue;
						}

						rolled++;
						stride = Math.max(stride, step);

						// La boite du modèle, dans son repère, allongée du côté où il roule
						const reach = Math.max(least, reaction * step / read) / TownVehicles.SCALES[slug];
						const [from, to] = (forward >= 0) ? [west, east + reach] : [west - reach, east];

						for(const [role, person] of Object.entries(planned)) {

							const at = TownPeople.placeAt(person, index * read);
							const alongX = ((at.x - x) * Math.cos(yaw) - (at.z - z) * Math.sin(yaw)) / TownVehicles.SCALES[slug];
							const alongZ = ((at.x - x) * Math.sin(yaw) + (at.z - z) * Math.cos(yaw)) / TownVehicles.SCALES[slug];
							const gap = Math.hypot(Math.max(from - alongX, 0, alongX - to), Math.max(north - alongZ, 0, alongZ - south)) * TownVehicles.SCALES[slug] - sweep(person.slug);
							const haul = hauls.findIndex(({ leave, lift }) => index * read >= leave && index * read < lift);

							if(role === TownPeople.TENDER && vehicle === vehicles[TownVehicles.TRACTOR] && haul !== -1 && gap <= stride) {
								tolerated[haul] = (tolerated[haul] ?? 0) + read;
								continue;
							}

							if(nearest[role] === undefined || gap < nearest[role][0]) {
								nearest[role] = [gap, slug];
							}

						}

					}

				}

				return { nearest, stride, rolled, tolerated: Array.from(tolerated, span => span ?? 0), hauls: hauls.length };

			};

			process.stdout.write(JSON.stringify(Object.fromEntries(Object.entries(towns()).map(([variant, town]) => [variant, measure(town)]))));
		');

		$this->assertEquals(['avec plan' => 22, 'sans plan' => 17], array_map(fn(array $town) => count($town['nearest']), $ahead), 'toutes les personnes sont mesurées, le chargeur, les pousseurs et la fête compris avec un plan, le second vendeur dans les deux');

		foreach($ahead as $variant => $town) {

			$this->assertTrue($town['rolled'] > 0, $variant.', des véhicules roulent dans cet exercice');

			foreach($town['nearest'] as $role => [$gap, $slug]) {
				$this->assertTrue($gap > $town['stride'], $variant.', '.$role.' ne se tient jamais droit devant « '.$slug.' » qui roule (au plus près à '.round($gap, 2).' m, pour '.round($town['stride'], 2).' m entre deux lectures)');
			}

			$this->assertTrue(round(max([0, ...$town['tolerated']]), 2) <= .5, $variant.', le magasinier ne reste devant le tracteur qui freine que 0,5 s au plus par palette, avant de la prendre ('.implode(', ', array_map(fn(float $span) => round($span, 2).' s', $town['tolerated'])).' sur '.$town['hauls'].' palettes)');

		}

	}

	/**
	 * Le vendeur et les acheteurs se tiennent sur la terre de l'étal, à leur poste et pendant toute leur sortie, garnissage
	 * de l'étal compris (PER-21). Le pas du receveur est un écart tranché (`ecarts/per-21.md`).
	 */
	public function testSellerAndCustomersStandOnTheEarth(): void {

		$earth = $this->node(self::getPeopleScript().'
			const { planned, months } = stockedTown();

			// La rue du sud part de l étalage, où se tiennent le vendeur et les acheteurs, et la route du champ n en approche pas
			const parts = TownRoads.getParts({ hasPiles: () => true }, true);
			const earth = TownRoads.getEarth(parts);

			// Le coin des salariés, que pose le champ, est à l autre bout du bourg : sa terre ne touche pas l étal
			for(const [name, place] of Object.entries(TownScene.PLACES).filter(([name]) => name !== TownPlaces.STAFF)) {
				const [anchorX, , anchorZ] = baked[place.model].anchors[place.door];
				earth.push(...TownPlaces.getEarth(name, TownPeople.getPoint(place, [anchorX, anchorZ]), anchors, parts));
			}

			// L écart du centre au bord de la terre, négatif dessus : au poste, puis le plus grand de chaque sortie, pris tous les
			// dixièmes de seconde
			const gap = ([x, z]) => Math.round(Math.min(...earth.map(piece => TownRoads.getGap(piece, [x, z]))) * 100) / 100;
			const result = {};

			const market = [TownPeople.SELLER, ...TownPeople.CUSTOMERS];

			for(const role of market) {
				result[role + " à son poste"] = gap(planned[role].at);
			}

			for(const role of market) {
				let widest = -Infinity;
				for(let time = 0; time <= months * treasury.monthLength; time += .1) {
					const at = TownPeople.placeAt(planned[role], time);
					widest = Math.max(widest, gap([at.x, at.z]));
				}
				result[role + " dans sa sortie"] = widest;
			}

			process.stdout.write(JSON.stringify(result));
		');

		$roles = ['seller', 'customerFirst', 'customerSecond', 'customerThird', 'customerFourth'];
		$this->assertEquals([...array_map(fn(string $role) => $role.' à son poste', $roles), ...array_map(fn(string $role) => $role.' dans sa sortie', $roles)], array_keys($earth), 'cinq postes et cinq sorties');

		foreach($earth as $what => $gap) {
			$this->assertTrue($gap < 0, $what.' se tient sur la terre (au plus loin à '.$gap.' m de son bord)');
		}

	}

	/**
	 * Personne ne pivote d'un coup : un demi-tour, un départ et un retour au poste s'étalent sur `TownPeople.TURN`
	 * secondes. Qui tourne en marchant ne va jamais plus de 1,2 fois l'allure de son trajet. Le pas de qui vient au
	 * comptoir fait un cycle de jambes par foulée de la maquette (PER-39).
	 */
	public function testPeopleTurnOverAFewFramesWithoutPivoting(): void {

		$walk = $this->node(self::getPeopleScript().'
			const planned = people(true);
			const frame = 1 / 60;

			let jump = 0;
			let step = 0;

			const last = {};
			const lastAt = {};

			for(let time = 0; time <= treasury.months * treasury.monthLength; time += frame) {

				for(const [role, person] of Object.entries(planned)) {

					const at = TownPeople.placeAt(person, time);

					if(last[role] !== undefined) {
						jump = Math.max(jump, Math.abs(Math.atan2(Math.sin(at.heading - last[role]), Math.cos(at.heading - last[role]))));
					}

					last[role] = at.heading;

					if(lastAt[role] !== undefined) {
						step = Math.max(step, Math.hypot(at.x - lastAt[role][0], at.z - lastAt[role][1]));
					}

					lastAt[role] = [at.x, at.z];

				}

			}

			// Sur toute traite, le chemin au sol face au chemin du trajet, image par image, ramené à l allure prévue avant
			// le retard que la traite garde : qui part sur un arc le fait plus vite, et pas plus de TownPeople.HASTE fois
			let haste = 0;

			for(const person of Object.values(planned)) {

				for(const trip of person.trips) {

					for(let time = trip.start + frame; time <= trip.start + trip.duration; time += frame) {

						const [before, after] = [time - frame, time].map(at => TownPeople.getStep(person, at));
						const pace = Math.abs(TownMotion.placeAt(person.trips, time) - TownMotion.placeAt(person.trips, time - frame));

						if(pace > 1e-4) {
							haste = Math.max(haste, Math.hypot(after.x - before.x, after.z - before.z) / pace * (trip.duration - trip.late) / trip.duration);
						}

					}

				}

			}

			// Au milieu de l aller du plus lointain des acheteurs, loin de son départ et de son arrivée
			const [going] = planned.customerFourth.trips;
			const [early, late] = [.45, .5].map(share => TownPeople.placeAt(planned.customerFourth, going.start + share * going.duration));
			const home = planned.receiver.trips[1];

			process.stdout.write(JSON.stringify({
				jump, step, haste,
				frames: TownPeople.TURN / frame,
				stride: 2 * Math.PI * Math.hypot(late.x - early.x, late.z - early.z) / (late.phase - early.phase) / TownPeople.SCALE * 1.55,
				receiver: [.1, .2, .3].map(after => TownPeople.placeAt(planned.receiver, home.start + home.duration + after).pose)
			}));
		');

		$this->assertTrue($walk['frames'] >= 12, 'un changement de cap prend '.round($walk['frames']).' images à 60 par seconde');
		$this->assertTrue($walk['step'] < 0.1, 'd\'une image à la suivante, personne ne saute : au plus '.round($walk['step'], 3).' m, une allure de 6 m/s du plateau');
		$this->assertTrue($walk['jump'] < 0.3, 'd\'une image à la suivante, personne ne tourne de plus de 0,3 rad sur tout l\'exercice (au plus '.round($walk['jump'], 2).')');
		$this->assertTrue($walk['haste'] <= 1.2 + 1e-3, 'qui tourne sur un arc puis rejoint son trajet ne marche jamais plus de 1,2 fois l\'allure du trajet (au plus '.round($walk['haste'], 3).')');
		$this->assertEquals(['stand', 'stand', 'stand'], $walk['receiver'], 'celui qui reçoit se retourne à son poste, debout');
		$this->assertTrue(abs($walk['stride'] - 3.1) < 1e-6, 'son pas fait un cycle de jambes par foulée de la maquette, 3,1 m pour des gens à l\'échelle 1,55 (PER-39, '.round($walk['stride'], 3).' m)');

	}

	/**
	 * La scène range les gens avec ce qu'elle libère à sa fermeture : leur matière est rendue, et pas deux fois.
	 */
	public function testClosingTheSceneDisposesOfThePeople(): void {

		$close = $this->node(self::getPeopleScript().'
			class Node { constructor() { this.children = []; } add(child) { this.children.push(child); } }

			let freed = 0;

			const THREE = { Group: Node, MeshToonMaterial: class { dispose() { freed++; } } };
			const crowd = new TownPeople(THREE, "ramp", {}, []);

			// `mount()` tire de la durée d un geste d attente le calendrier des gestes de chacun
			crowd.mount({ gestures: { names: [], length: 1.5 } }, { index: { models: {} } });

			// Ce que draw() range : la scène ne libère à sa fermeture que ce qui est dans `disposables`
			const drawn = TownScene.prototype.draw.toString();

			const scene = Object.assign(Object.create(TownScene.prototype), {
				closed: false, renderer: null, observer: null, scroll: null, controls: null, scene: null, labels: null,
				listeners: { abort() {} }, people: crowd, disposables: [crowd]
			});

			scene.close();

			const once = freed;

			scene.close();

			process.stdout.write(JSON.stringify({ once, twice: freed, closed: scene.closed, kept: scene.disposables.length, ranged: /this\.disposables\.push\(this\.people\)/.test(drawn) }));
		');

		$this->assertTrue($close['ranged'], 'TownScene.draw() range les gens dans ce que la scène libère');
		$this->assertEquals([1, 1, TRUE, 0], [$close['once'], $close['twice'], $close['closed'], $close['kept']], 'la fermeture rend la matière des personnages une fois, et une seconde fermeture ne rend plus rien');

	}

	/**
	 * Le vendeur se tient derrière l'étal, du côté ouest de son ancre, et regarde le sud, vers ceux qui viennent au
	 * comptoir : son poste suit le lieu des clients. Les deux places du comptoir sont devant l'étal, et les acheteurs
	 * attendent plus au sud, hors de l'emprise du lieu, tournés vers le comptoir.
	 */
	public function testSellerFacesTheBuyersAcrossTheStall(): void {

		$stall = $this->node(self::getPeopleScript().'
			const planned = people(true);
			const place = TownScene.PLACES.customers;
			const model = baked[place.model];
			const market = TownPeople.getMarket(anchors);

			const local = ([x, z]) => [(x - place.at[0]) / place.scale, (z - place.at[1]) / place.scale];

			process.stdout.write(JSON.stringify({
				turn: place.turn,
				seller: fixed(local(planned.seller.at)), vendeur: fixed([model.anchors.vendeur[0], model.anchors.vendeur[2]]),
				box: [model.box[0][0], model.box[1][0], model.box[1][2]], counter: fixed([model.anchors.etal[0], model.anchors.etal[2]]),
				spots: market.spots.map(spot => local(spot)[1]),
				buyers: TownPeople.CUSTOMERS.map(role => local(planned[role].at)[1] - reach(planned[role].slug) / place.scale),
				moved: fixed(TownPeople.getPoint({ at: [0, 0], turn: Math.PI / 2, scale: 2 }, [1, 0])),
				headings: [TownPeople.SELLER, ...TownPeople.CUSTOMERS].map(role => TownPeople.placeAt(planned[role], 0).heading)
			}));
		');

		$this->assertEquals(0, $stall['turn'], 'le lieu des clients n\'est pas tourné : son repère est celui du plateau, à sa taille près');
		$this->assertTrue(abs($stall['vendeur'][0] - 3.6 - $stall['seller'][0]) < .01 and abs($stall['vendeur'][1] + .1 - $stall['seller'][1]) < .01, 'le vendeur se pose depuis l\'ancre du vendeur, à l\'ouest ('.implode(', ', $stall['seller']).')');
		$this->assertTrue($stall['seller'][0] < $stall['counter'][0] and $stall['seller'][0] > $stall['box'][0], 'à l\'ouest du milieu de l\'étal, dans l\'emprise du lieu');
		$this->assertTrue($stall['seller'][1] < $stall['counter'][1], 'derrière le comptoir');

		foreach($stall['spots'] as $spot) {
			$this->assertTrue($spot > $stall['counter'][1], 'chaque place du comptoir est devant l\'étal ('.round($spot, 2).' m du modèle)');
		}

		foreach($stall['buyers'] as $index => $front) {
			$this->assertTrue($front > $stall['box'][2], 'l\'acheteur '.($index + 1).' attend hors de l\'emprise du lieu, au sud ('.round($front - $stall['box'][2], 2).' m du modèle)');
		}

		$seller = $stall['headings'][0];
		$buyers = array_slice($stall['headings'], 1);

		$this->assertTrue(cos($seller) > 0.95, 'le vendeur regarde le sud, vers ceux qui viennent au comptoir');

		foreach($buyers as $index => $heading) {
			$this->assertTrue(cos($heading) < 0, 'l\'acheteur '.($index + 1).' regarde le nord, vers le comptoir');
		}

		$this->assertEquals([0, -2], $stall['moved'], 'un lieu tourné d\'un quart de tour et agrandi emporte ses postes avec lui');

	}

	/**
	 * Une image met les gens à l'instant de la scène, après les véhicules, et les modules des personnages ne se demandent
	 * qu'une fois, après la première image rendue.
	 */
	public function testFrameMovesThePeopleAndPopulatesOnce(): void {

		$frame = $this->node(self::getPeopleScript().'
			const calls = [];
			const still = { update() {}, updateIdle() {}, updateJuggle() {}, updateWave() {}, updateJolt() {}, updateLeap() {}, render() {}, bringBack() {}, getSize: () => ({ width: 400, height: 300 }), getDistance: () => 600 };
			// Un camion qui ne sort pas : le rideau du dépôt reste levé
			const parked = { ...still, vehicles: { [TownVehicles.UNLOAD]: { path: { length: 0 }, trips: [] } } };

			const scene = Object.assign(Object.create(TownScene.prototype), {
				played: { watch() {}, tick() {}, at: (key, time) => time, getRising: () => Infinity },
				hoverPoint: null, hovered: null, address: { measure: false, wait: 0 },
				tags: [],
				time: stop(1), playing: false, closes: false, headSeason: null, field: null, month: 1, spreadAt: null, keepResultRoom() {}, followCamera() { calls.push("camera"); }, showConvoys() {}, spread: () => [], growPlates() {}, hidePlatesUnderBands() {}, bubbles: { write() {}, update: () => [] }, star: { update() {} }, overlays: [], getBubbleBoxes: () => [], monthsRow: { style: { setProperty() {} } },
				treasury: { months: 4, duration: 4 * TownScene.MONTH, balanceAt: () => 0, levelAt: () => 0 }, result: { resultAt: () => 0 },
				pig: still, wind: still, places: still, coins: still, curve: still, quay: still, treasuryCurve: { ...still, followed: null }, stall: still, season: still, balloon: still, lightning: still, veil: null, controls: still, labels: still,
				renderer: { render() { calls.push("render"); } },
				harvest: { update() {} }, gates: [], vehicles: { update() { calls.push("vehicles"); }, vehicles: parked.vehicles },
				people: { update(time) { calls.push(["people", time]); }, updateIdle() {}, updateJuggle() {}, updateWave() {}, updateJolt() {} }, animals: still, decor: still, trees: still,
				park() { calls.push("park"); }, populate() { calls.push("populate"); }, dig() { calls.push("dig"); }, plant() { calls.push("plant"); }, sow() { calls.push("sow"); }, grow() { calls.push("grow"); },
				wait: { remove() { calls.push("wait"); } }, loaded: false,
				format: new Intl.NumberFormat("fr"), signed: new Intl.NumberFormat("fr")
			});

			scene.frame(0);
			scene.frame(16);

			process.stdout.write(JSON.stringify({ calls, time: stop(1) }));
		');

		$this->assertEquals(['vehicles', ['people', $frame['time']], 'camera', 'render', 'wait', 'park', 'populate', 'dig', 'plant', 'sow', 'grow', 'vehicles', ['people', $frame['time']], 'camera', 'render'], $frame['calls'], 'chaque image met les gens à l\'instant de la scène et règle la caméra, sa brume et sa coupe avant de la rendre (`Camera`), et leurs modules ne se demandent qu\'après la première, une seule fois');

	}

	/**
	 * Une image passe aux arbres le jour que la saison montre, pas celui de la lecture, avec la caméra de cette image : leurs
	 * feuilles et leurs fruits suivent le jour de `TownSeason` (E-Q5).
	 */
	public function testFrameGivesTheTreesTheSeasonDay(): void {

		$frame = $this->node(self::getPeopleScript().'
			const received = [];
			const still = { update() {}, updateIdle() {}, updateJuggle() {}, updateWave() {}, updateJolt() {}, updateLeap() {}, render() {}, bringBack() {}, getSize: () => ({ width: 400, height: 300 }), getDistance: () => 600 };
			// Un camion qui ne sort pas : le rideau du dépôt reste levé
			const parked = { ...still, vehicles: { [TownVehicles.UNLOAD]: { path: { length: 0 }, trips: [] } } };
			const camera = {};
			const controls = { update() {}, getDistance: () => 600 };

			const scene = Object.assign(Object.create(TownScene.prototype), {
				played: { watch() {}, tick() {}, at: (key, time) => time, getRising: () => Infinity },
				hoverPoint: null, hovered: null, address: { measure: false, wait: 0 },
				scene: { fog: {} },
				tags: [],
				time: stop(1), playing: false, closes: false, headSeason: null, field: null, month: 1, spreadAt: null, keepResultRoom() {}, followCamera() {}, showConvoys() {}, spread: () => [], growPlates() {}, hidePlatesUnderBands() {}, bubbles: { write() {}, update: () => [] }, star: { update() {} }, overlays: [], getBubbleBoxes: () => [], monthsRow: { style: { setProperty() {} } }, camera,
				treasury: { months: 4, duration: 4 * TownScene.MONTH, balanceAt: () => 0, levelAt: () => 0 }, result: { resultAt: () => 0 },
				pig: still, wind: still, places: still, coins: still, curve: still, quay: still, treasuryCurve: { ...still, followed: null }, stall: still, balloon: still, lightning: still, veil: null, controls, labels: still,
				season: { update() {}, bringBack() {}, date: "2025-10-28", path: [.9, .8, .7] },
				renderer: still, harvest: { update() {} }, gates: [], vehicles: parked, people: still, animals: still, decor: still,
				trees: { update(now, date, path, eye, target) { received.push([now, date, path, eye === camera, target === controls]); } },
				loaded: true,
				format: new Intl.NumberFormat("fr"), signed: new Intl.NumberFormat("fr")
			});

			scene.frame(16);

			process.stdout.write(JSON.stringify({ received }));
		');

		$this->assertEquals([[16, '2025-10-28', [.9, .8, .7], TRUE, TRUE]], $frame['received'], 'une image passe aux arbres son instant, le jour et la couleur du chemin de la saison, et sa caméra');

	}

	/**
	 * Les gens se montent depuis la paire commune par la fabrique des personnages du socle, à part des véhicules : des
	 * modules qui n'arrivent pas laissent les postes vides et les rues pleines. Aucun ne garde d'outil en main, une scène
	 * fermée pendant le chargement ne monte rien, et une personne ne se repose pas deux fois au même instant.
	 */
	public function testPeopleAreMountedBareHandedApartFromTheVehicles(): void {

		$mount = $this->node(self::getPeopleScript().'
			class Node {
				constructor() { this.children = []; this.position = { set: (...at) => { this.at = at; } }; this.rotation = { x: 0, y: 0, z: 0, set(x, y, z) { Object.assign(this, { x, y, z }); } }; this.scale = { setScalar: scale => { this.scaled = scale; } }; this.layers = { mask: 1, disableAll() { this.mask = 0; } }; this.userData = {}; }
				add(child) { this.children.push(child); }
				remove(child) { this.children = this.children.filter(other => other !== child); }
				traverse(visit) { visit(this); this.children.forEach(child => child.traverse(visit)); }
			}

			class Mesh extends Node { constructor() { super(); this.isMesh = true; } }

			const materials = [];
			const THREE = { Group: Node, Mesh, IcosahedronGeometry: class {}, MeshToonMaterial: class { constructor(options) { this.options = options; this.disposed = false; materials.push(this); } dispose() { this.disposed = true; } } };

			const pair = { name: "scene", index: { models: { ...common, tracteur: {}, remorque: {}, utilitaire: {} } } };
			const town = { name: "town", index: { models: baked } };

			const run = async (closed, isFailing, models = pair, townModels = town, delivers = true) => {

				const asked = [];
				const assembled = [];
				const posed = [];
				const freed = [];
				const wired = [];
				const lookedOut = [];
				const crewed = [];

				// La fabrique du socle, réduite à ce que le bourg lui demande : un outil pour les deux silhouettes qui en tiennent un
				const figure = {
					sceneCreateFigure: (three, addons, geometry, buildModel) => {
						wired.push([three === THREE, addons, geometry, typeof buildModel]);
						return {
							assemble(from, slug, material, options) {

								assembled.push([from.name, slug, material === materials.at(-1), options]);

								const root = new Node();
								const arm = new Node();
								const body = new Mesh();

								root.add(body);
								root.add(arm);

								const tool = ["paysan-a", "paysan-b"].includes(slug) ? { mesh: Object.assign(new Mesh(), { geometry: { dispose() { freed.push(slug); } } }) } : null;

								if(tool !== null) {
									arm.add(tool.mesh);
								}

								return { root, torso: new Node(), arms: [new Node(), new Node()], elbows: [new Node(), new Node()], legs: [new Node(), new Node()], bones: { brasG: arm, tete: new Node() }, tool, face: null, slug };

							},
							pose(body, pose, { phase }) { posed.push([body.slug, pose]); return -.1; },
							gestures: { names: [], length: 1.5 },
							prop: (pair, slug, material) => Object.assign(new Mesh(), { geometry: { dispose() {} } }),
							hold: (body, crate) => ({ hand: true }),
							ground: body => -.1
						};
					}
				};

				globalThis.SceneLoader = {
					loadBake: (target, name) => { asked.push(name); return Promise.resolve((name === "town") ? townModels : models); },
					loadFigure: () => { asked.push("figure"); return isFailing ? Promise.reject(new Error("coupé")) : Promise.resolve({ geometry: { sceneCreateGeometry: (three, addons) => "geometry" }, figure }); }
				};

				const errors = [];
				const log = console.error;
				console.error = error => errors.push(error.message);

				// Ce faux montage ne compte que des personnes et des groupes, et le chargement du tracteur se pose par matrices : il
				// se juge sur three (`Vehicles`, `testCargoRidesTheTrailerToTheHangar`) et roule ici à vide
				const planned = plan(true);

				const scene = Object.assign(Object.create(TownScene.prototype), {
					target: {}, closed, payload: {},
					photo: { abandon() {} },
					three: { THREE, addons: "addons" },
					sceneBuildModel: () => ({ parts: [{ geometry: {}, color: "ffffff" }] }),
					vehicles: new TownVehicles(THREE, color => color, { ...planned, tractor: { ...planned.tractor, cargo: [] } }),
					harvest: new TownHarvest([], sales, treasury.monthLength),
					people: new TownPeople(THREE, "ramp", people(true), TownRoads.getEarth(Object.keys(TownRoads.PARTS))),
					// Un exercice qui livre un investissement, où la remorque a sa fiche, ou qui ne livre rien
					sheets: { has: key => delivers && key === TownScene.TRAILER }, trailers: [],
					// Le décor ne compte ici que la personne de la fenêtre des associés, montée par la même fabrique que les gens, sur
					// la paire commune
					decor: { lookOut: (factory, from) => lookedOut.push([factory === scene.people.figure, from.name]) },
					// La montgolfière ne compte ici que ses passagers, montés par la même fabrique, sur la paire du bourg
					balloon: { mount: (factory, from) => crewed.push([factory === scene.people.figure, from.name]) }
				});

				scene.park();
				scene.populate();

				await new Promise(resolve => setTimeout(resolve, 0));

				console.error = log;

				scene.people.update(stop(0));

				const first = posed.length;
				const blended = posed.filter(([slug]) => slug === "president").length;

				scene.people.update(stop(0));

				const second = posed.length;

				// Celui qui reçoit en route, les autres à leur poste
				scene.people.update(.4 * treasury.monthLength);
				const moved = posed.slice(second).map(([slug, pose]) => pose);

				// Le gardien salue le camion qui rentre, le magasinier s accroupit à demi pour soulever la palette du hayon : leurs
				// gestes ne touchent pas les jambes, que pose() seule règle
				scene.people.update(TownPeople.watch(scene.vehicles.vehicles.truck)[0][0] + TownPeople.SALUTE / 2);
				scene.people.update(scene.people.people.keeper.hauls[0].lift + TownPeople.PALLET_LIFT / 2);
				const legs = Object.values(scene.people.figures).every(({ body }) => body.legs.every(({ rotation }) => rotation.x === 0 && rotation.y === 0 && rotation.z === 0));
				// Une scène fermée ou des modules coupés ne montent pas le gardien : son bras ne se lit que s\'il est là, et son
				// absence rend null, que l\'assertion de la scène ouverte refuse
				const guard = scene.people.figures.guard;
				const saluted = guard === undefined ? null : guard.body.arms[0].rotation.z !== 0;

				const read = .4 * treasury.monthLength;
				scene.people.update(read);

				const figures = scene.people.figures;
				const keeperPlaced = (scene.people.people.keeper === undefined) ? null : TownPeople.placeAt(scene.people.people.keeper, read);
				const material = scene.people.material;
				const trailers = scene.trailers.map(trailer => [trailer === scene.vehicles.groups.tractor[1], trailer.userData.place]);

				scene.people.dispose();

				return {
					asked, wired, errors, first, second, blended, moved,
					legs, saluted, trailers, lookedOut, crewed,
					assembled: assembled.map(([from, slug, isShared, options]) => [from, slug, isShared, options]),
					roles: Object.keys(figures),
					tools: Object.values(figures).filter(({ body }) => body.tool !== null || body.bones.brasG.children.length > 0).length,
					freed,
					shadows: Object.values(figures).every(({ body }) => body.root.children.every(child => child.isMesh !== true || child.castShadow === true)),
					scaled: [...new Set(Object.values(figures).map(({ body }) => body.root.scaled))],
					keeper: figures.keeper === undefined ? null : [fixed(figures.keeper.body.root.at), fixed([figures.keeper.body.root.rotation.y])],
					keeperHeight: figures.keeper === undefined ? null : figures.keeper.body.root.at[1],
					keeperLift: keeperPlaced === null ? null : keeperPlaced.jump * TownPeople.JUMP,
					root: scene.people.root.children.length,
					vehicles: Object.keys(scene.vehicles.groups),
					material: material === null ? null : [material.options.vertexColors, material.options.gradientMap, material.disposed, materials.filter(({ options }) => options.vertexColors).length]
				};

			};

			(async () => {
				process.stdout.write(JSON.stringify({
					open: await run(false, false),
					closed: await run(true, false),
					failing: await run(false, true),
					partial: await run(false, false, { name: "scene", index: { models: { "paysan-c": common["paysan-c"] } } }, { name: "town", index: { models: {} } }),
					undelivered: (await run(false, false, pair, town, false)).trailers,
					post: [TownPeople.POSTS.keeper.at, fixed([TownPeople.getHeading(TownPeople.POSTS.keeper.at, TownPeople.POSTS.keeper.facing)])],
					scale: TownPeople.SCALE, ground: TownRoads.getHeight(TownRoads.getEarth(Object.keys(TownRoads.PARTS)), TownPeople.POSTS.keeper.at),
					// Sans récolte, ni chargeur ni pousseurs, et les équipiers n y sont qu au champ dessiné
					cast: Object.entries(TownPeople.CAST).filter(([role]) => role !== TownPeople.LOADER && TownPeople.PUSHERS.includes(role) === false && TownPeople.GESTURES[role]?.picks === undefined).map(([role, slug]) => [role, slug, TownPeople.TOWNSFOLK.includes(role) ? "town" : "scene"])
				}));
			})();
		');

		$open = $mount['open'];

		$this->assertEquals(['scene', 'scene', 'figure', 'town'], $open['asked'], 'la scène demande la paire commune, puis les modules des personnages et la paire du bourg, où sont la présidente et le marchand');
		$this->assertEquals([[TRUE, 'addons', 'geometry', 'function']], $open['wired'], 'la fabrique se câble une fois, sur three, la géométrie du socle et le montage des modèles');
		$this->assertEquals(array_map(fn(array $role) => [$role[2], $role[1], TRUE, ['tool' => TRUE]], $mount['cast']), $open['assembled'], 'chaque personne se monte sur la paire commune, la présidente et le marchand sur celle du bourg, toutes de la même matière, l\'outil à part');
		$this->assertEquals(array_column($mount['cast'], 0), $open['roles'], 'les treize sont posées, sans chargeur, pousseurs ni équipiers');
		$this->assertEquals(0, $open['tools'], 'aucune ne garde d\'outil en main, ni dans son bras ni dans ce que la pose lit');
		$this->assertEquals(['paysan-b', 'paysan-b', 'paysan-a'], $open['freed'], 'la géométrie de chaque outil retiré est libérée');
		$this->assertTrue($open['shadows'], 'chaque maillage porte son ombre');
		$this->assertEquals([$mount['scale']], $open['scaled'], 'toutes à la même taille');
		[[$keeperX, , $keeperZ], $keeperHeading] = $open['keeper'];
		$this->assertEquals([[$mount['post'][0][0], $mount['post'][0][1]], $mount['post'][1]], [[$keeperX, $keeperZ], $keeperHeading], 'chacune à son poste');
		// Le gardien attend à son poste : seul un saut le remonte, son balancement vivant sur l'horloge de la page
		$keeperExpected = $mount['ground'] + (-.1 + $open['keeperLift']) * $mount['scale'];
		$this->assertTrue(abs($open['keeperHeight'] - $keeperExpected) < 1e-9, 'sur son sol, descendue de ce que sa pose l\'enfonce, remontée d\'un saut ('.$open['keeperHeight'].' m pour '.$keeperExpected.' m)');
		$this->assertEquals([TRUE, TRUE], [$open['legs'], $open['saluted']], 'le gardien lève le bras, et ni son geste ni celui du magasinier ne touchent les jambes');
		$this->assertEquals([13, 13, 1], [$open['first'], $open['second'], $open['blended']], 'une personne n\'est pas reposée deux fois au même instant, la présidente comprise, arrêtée à cet instant');
		// assertEquals compare les tableaux par ===, ordre des clés compris, et l'ordre des poses n'est pas celui des rôles
		$moved = array_count_values($open['moved']);
		ksort($moved);
		$this->assertEquals(['stand' => 6, 'walk' => 1], $moved, 'à un autre instant, ne se reposent que la présidente, arrêtée à chercher des yeux, celui qui reçoit, qui au bout de ses pas quitte la marche pour l\'arrêt et se pose deux fois dans l\'image, et les quatre clients qui se parlent à leur poste, dont la conversation suit l\'horloge de la scène (`getChat()`) ; l\'attente des autres se joue sans les reposer (`updateIdle()`)');
		$this->assertEquals([[TRUE, 'trailer']], $open['trailers'], 'la remorque du tracteur se clique, sous la clé de sa fiche');
		$this->assertEquals([], $mount['undelivered'], 'sans fiche, quand l\'exercice ne livre rien, elle ne se clique pas');
		$this->assertEquals([TRUE, 'ramp', TRUE, 1], $open['material'], 'une seule matière à sommets, sur la rampe du bourg, rendue quand la scène se ferme');

		$this->assertEquals([[], 0, ['truck', 'tractor', 'van']], [$mount['failing']['roles'], $mount['failing']['root'], $mount['failing']['vehicles']], 'des modules de personnages qui n\'arrivent pas laissent les postes vides, et les véhicules se montent');
		$this->assertEquals(['coupé'], $mount['failing']['errors'], 'l\'échec se trace dans la console, sans rien à l\'écran');
		$this->assertEquals([[], 0, NULL], [$mount['closed']['roles'], $mount['closed']['root'], $mount['closed']['material']], 'une scène fermée pendant le chargement ne monte personne');
		$this->assertEquals([[], [[TRUE, 'scene']]], [$open['errors'], $open['lookedOut']], 'le montage des gens va au bout, les balles du jongleur comprises, puis la personne de la fenêtre des associés se monte une fois, par la même fabrique, sur la paire commune');
		$this->assertEquals([[], []], [$mount['closed']['lookedOut'], $mount['failing']['lookedOut']], 'ni une scène fermée ni des modules coupés ne la montent');
		$this->assertEquals([[TRUE, 'town']], $open['crewed'], 'les deux passagers montent dans la nacelle une fois, par la même fabrique, sur la paire du bourg');
		$this->assertEquals([[], []], [$mount['closed']['crewed'], $mount['failing']['crewed']], 'ni une scène fermée ni des modules coupés ne les y montent');
		$this->assertEquals(['guard', 'associateWest'], $mount['partial']['roles'], 'une silhouette absente de la paire laisse son poste vide');

	}

	/**
	 * Le clic tire trois rayons : sur les arbres, qui arrêtent ce qui est derrière eux, sur ce qui porte une clé, puis sur les
	 * gestes. Deux personnes se cliquent, la présidente, qui a sa fiche, et le vendeur qui jongle, et deux véhicules, la
	 * remorque, qui a la sienne, et le tracteur qui fume : les rayons lisent ce que les gens et les véhicules rendent comme
	 * cibles, jamais leur groupe entier. Le fanion du plus bas a sa clé, et les bâches du champ s'ajoutent aux gestes quand
	 * il est posé, les piles quand la scène bouge, dont le geste reçoit le point touché.
	 */
	public function testPickReadsTheJugglerButNeverTheCrowd(): void {

		$pick = $this->node(self::getPeopleScript().'
			let reads = [];

			const group = name => ({ name });
			const person = group("people");
			const vehicle = group("vehicles");

			// Une pile, que le rayon des gestes, celui qui lit aussi le vendeur, touche quand `struck` le dit, et le point
			// touché que reçoit son geste
			const pile = { name: "coins", visible: true, parent: null, userData: { gesture: point => leaped.push(point) } };
			let leaped = [];

			const pick = (field, moving = false, struck = false) => {

				const scene = Object.assign(Object.create(TownScene.prototype), {
					moving, isShown: () => true,
					renderer: { domElement: { getBoundingClientRect: () => ({ left: 0, top: 0, width: 100, height: 100 }) } },
					picked: { set() {} }, camera: {}, address: TownScene.getAddress("", 0),
					raycaster: { setFromCamera() {}, intersectObjects(objects) { reads.push(objects); return (struck && objects.includes(pile) && objects.some(({ name }) => name === "seller")) ? [{ object: pile, point: [1, 2, 3], distance: 5 }] : []; } },
					pig: { root: group("pig") }, places: { targets: group("places"), has: () => false }, curve: { targets: group("curve") }, quay: { targets: group("quay") },
					treasuryCurve: { targets: group("treasuryCurve"), getLowestTargets: () => [group("lowest")] }, coins: { getTargets: () => [pile] }, stall: { getTargets: () => [group("stall")] }, animals: { getTargets: () => [group("animals")] }, season: { getTargets: () => [group("season")] }, balloon: { getTargets: () => [group("balloon")] },
					decor: { getTargets: () => [group("decor")], touch() {} }, choose() {}, trees: { getTargets: () => [group("trees")], getScreens: () => [group("screens")] },
					vehicles: { root: vehicle, getTargets: () => [group("tractor")] }, people: { root: person, getTargets: () => [group("seller")], getPresident: () => [group("president")], getBarrows: () => [] },
					trailers: [group("trailer")], convoys: { root: group("convoys") }, stock: null, sheets: { has: () => false },
					field,
					showPlace() {}
				});

				reads = [];
				scene.pick({ clientX: 50, clientY: 50 });

				return { read: reads.map(objects => objects.map(({ name }) => name)), isRead: reads.flat().includes(person) || reads.flat().includes(vehicle) };

			};

			const bare = pick(null);
			const field = pick({ getTargets: () => [group("shelter")] });
			const moving = pick(null, true);
			pick(null, true, true);

			process.stdout.write(JSON.stringify({ bare, field, moving, leaped }));
		');

		$this->assertEquals([
			['screens'],
			['pig', 'places', 'curve', 'quay', 'treasuryCurve', 'lowest', 'coins', 'stall', 'president', 'trailer', 'convoys'],
			['animals', 'decor', 'trees', 'season', 'balloon', 'seller', 'tractor']
		], $pick['bare']['read'] ?? NULL, 'le clic lit les arbres, puis le cochon, les lieux, les courbes, le fanion du plus bas, le quai, les piles, l\'étalage, la présidente, la remorque et les convois, puis les animaux, le décor, les arbres, les nuages, la montgolfière, le vendeur et le tracteur');
		$this->assertEquals([...$pick['bare']['read'][2], 'shelter'], $pick['field']['read'][2] ?? NULL, 'et les bâches du champ quand il est posé');
		$this->assertTrue($pick['bare']['isRead'] === FALSE, 'jamais le groupe des gens ni celui des véhicules');
		$this->assertEquals([...$pick['bare']['read'][2], 'coins'], $pick['moving']['read'][2] ?? NULL, 'les piles s\'ajoutent aux gestes quand la scène bouge : une pièce en saute (`TownCoins.leap()`)');
		$this->assertEquals([[1, 2, 3]], $pick['leaped'], 'le geste d\'une pile touchée reçoit le point touché, d\'où part la pièce');

	}

	private static function sorted(array $values): array {

		sort($values);

		return $values;

	}

	/**
	 * Joue un scénario sous node sur `town.js`, `townVehicles.js` et `townCurves.js` servis, avec three : `emit()` rend son résultat, `curves()`
	 * monte les deux frises comme `TownScene.draw()` les monte, sur `months` mois, avec leurs plaques. Le canevas des plaques
	 * mesure 40 pixels par lettre.
	 */
	private function frieze(string $scenario): array {

		return $this->node('
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(value));

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {
				const { readFileSync } = await import("node:fs");
				const vm = await import("node:vm");
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");
				const { mergeGeometries } = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.BufferGeometryUtils.js");

				const context2d = { measureText: text => ({ width: text.length * 40 }), clearRect() {}, beginPath() {}, roundRect() {}, fill() {}, fillText() {} };
				const createElement = tag => (tag === "canvas") ?
					{ width: 0, height: 0, getContext: () => context2d } :
					{ className: "", textContent: "", innerHTML: "", firstChild: {}, lastChild: {}, classList: { toggle() {} }, append() {} };

				// Les plaques ne lisent du décor que sa fonte
				const source = readFileSync(directory + "/accounting/town/static/js/town.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townVehicles.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townCurves.js", "utf8");
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {}, createElement }, console, TownDecor: { FONT: "sans-serif" } });
				const { TownScene, TownTreasury, TownTreasuryCurve, TownResult, TownResultCurve, TownPlate, TownCoins } = vm.runInContext(source + "\n;({ TownScene, TownTreasury, TownTreasuryCurve, TownResult, TownResultCurve, TownPlate, TownCoins })", context);

				const addons = { CSS2DObject: class extends THREE.Object3D {}, mergeGeometries };
				const material = () => new THREE.MeshBasicMaterial();
				const coin = { parts: [{ geometry: new THREE.BoxGeometry(1, 1, 1), color: "f2b632" }] };
				const names = count => Array.from({ length: count }, (_, index) => "m" + (index + 1));
				const months = count => Array.from({ length: count }, (_, index) => "2026-" + String(index + 1).padStart(2, "0")).map(month => month.replace("2026-13", "2027-01"));

				// La trésorerie : 1 000 € à l\'ouverture, un creux à `lowest` le 15 mars entre deux dimanches à 900 €, puis 800 € à
				// chaque fin de mois
				const curves = ({ count = 12, lowest = -500, year = null, planned = true, moving = true } = {}) => {

					const payload = {
						opening: 1000, in: [100], out: [100],
						balance: Array(count).fill(800),
						weeks: [{ end: "2026-03-08", balance: 900 }, { end: "2026-03-22", balance: 900 }],
						lowest: (lowest === null) ? { balance: 1000, date: "2026-01-01" } : { balance: lowest, date: "2026-03-15" }
					};

					const treasury = new TownTreasury(payload, TownScene.MONTH, 100);
					const treasuryCurve = new TownTreasuryCurve(THREE, addons, material, treasury, TownTreasury.getKnots(payload, months(count), TownScene.MONTH), 60);
					treasuryCurve.drawPlates(THREE, material, { months: names(count), title: "Trésorerie", opening: ["1 janv.", "1 000 €"], lowest: ["Au plus bas", "-500 € le 15 mars"] }, coin, moving);

					const result = new TownResult({ income: Array(count).fill(100), expense: Array(count).fill(40) }, TownScene.MONTH);
					const curve = new TownResultCurve(THREE, addons, material, result, "Résultat depuis le 1 janv.", year, planned);
					curve.drawPlates(THREE, material, { months: names(count), title: "Résultat", zero: "0 €" }, coin);

					return { treasury, treasuryCurve, result, curve };

				};

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		');

	}

	/**
	 * La fiche de gauche et la carte du dernier jour se bornent au-dessus de l'étalage dès qu'il y a un étalage, sans attendre
	 * qu'une fiche s'ouvre : celle qu'on ouvre ensuite, de 1 100 à 1 300 pixels, s'arrête déjà où il faut. La borne de la carte
	 * vaut aussi quand la fiche se pose à droite, la carte restant à gauche, et descend dans l'air de la fiche sans toucher
	 * l'étalage. Sans étalage, rien ne les borne.
	 */
	public function testSheetBoundDoesNotWaitForAnOpenSheet(): void {

		$bounds = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene };")(document);

			process.stdout.write(JSON.stringify({
				above: TownScene.SHEET_ABOVE,
				sheet: TownScene.getSheetBound(true, 500),
				lastDay: TownScene.getLastDayBound(true, 500),
				sheetEmpty: TownScene.getSheetBound(false, 500),
				lastDayEmpty: TownScene.getLastDayBound(false, 500)
			}));
		');

		$this->assertEquals(500 - $bounds['above'], $bounds['sheet'], 'avec un étalage, la fiche de gauche s\'arrête au-dessus de lui, quel que soit le côté de la fiche');
		$this->assertEquals(500 - $bounds['above'] / 2, $bounds['lastDay'], 'la carte du dernier jour descend jusqu\'à la moitié de l\'air de la fiche');
		$this->assertTrue($bounds['lastDay'] < 500, 'sans jamais toucher l\'étalage');
		$this->assertEquals(NULL, $bounds['sheetEmpty'], 'sans étalage, rien ne borne la fiche');
		$this->assertEquals(NULL, $bounds['lastDayEmpty'], 'ni la carte');

	}

	/**
	 * La carte du dernier jour se mesure entière contre sa borne : si elle la passe, elle tait sa note, et si elle la passe
	 * encore, le solde du 1er janvier. Une carte qui tient au pixel près garde tout.
	 */
	public function testLastDayCardDropsItsNoteThenItsOpeningToFit(): void {

		// Une carte de 344 pixels, dont 108 pour sa note, sous des bornes qui la font tenir entière, sans la note, ou sans rien
		$cuts = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene };")(document);

			const rooms = [1000, 344, 343, 236, 235, 160];

			process.stdout.write(JSON.stringify(rooms.map(room => TownScene.getLastDayCut(344, 108, room))));
		');

		$this->assertEquals([0, 0, 1, 1, 2, 2], $cuts, 'entière tant qu\'elle tient, sans sa note quand elle seule la fait passer, sans le solde du 1er janvier ensuite');

	}

	/**
	 * Une plaque par mois au milieu de son mois, sur les deux frises, à douze mois comme à treize, où le pas se resserre. Les
	 * plaques se dessinent par-dessus la scène, et sont celles que les étiquettes évitent : `getShownCorners()` rend celles
	 * qu'on voit, et elles seules.
	 */
	public function testFriezesPutOnePlatePerMonthOverTheScene(): void {

		$friezes = $this->frieze('
			const read = count => {

				const { treasuryCurve, curve } = curves({ count });
				const monthPlates = (plates, axis) => plates.slice(0, count).map(({ sprite }) => Math.round(sprite.position[axis] * 1000) / 1000);

				return {
					treasury: { at: monthPlates(treasuryCurve.plates, "x"), west: TownTreasuryCurve.WEST, step: treasuryCurve.step },
					result: { at: monthPlates(curve.plates, "z"), north: TownResultCurve.NORTH, step: curve.step },
					over: [...treasuryCurve.plates, ...curve.plates].map(({ sprite }) => [sprite.material.depthTest, sprite.material.depthWrite, sprite.renderOrder]),
					overOrder: TownPlate.OVER
				};

			};

			const { treasuryCurve, curve } = curves();
			const camera = new THREE.PerspectiveCamera();
			camera.position.set(0, 100, 100);
			camera.lookAt(0, 0, 0);
			camera.updateMatrixWorld();

			const plates = [...curve.plates, ...treasuryCurve.plates];
			const shown = TownPlate.getShownCorners(plates, camera, new THREE.Vector3(), new THREE.Vector3()).length;
			plates[0].sprite.visible = false;
			const hidden = TownPlate.getShownCorners(plates, camera, new THREE.Vector3(), new THREE.Vector3()).length;

			emit({ twelve: read(12), thirteen: read(13), plates: plates.length, shown, hidden });
		');

		foreach(['twelve' => 12, 'thirteen' => 13] as $key => $count) {

			$friezes[$key]['treasury']['step'] = round($friezes[$key]['treasury']['step'], 6);
			$this->assertEquals(round(115.2 / max(12, $count), 6), $friezes[$key]['treasury']['step'], $count.' mois : le pas se resserre au-delà de douze');

			foreach(['treasury' => 'west', 'result' => 'north'] as $frieze => $origin) {
				$expected = array_map(fn($month) => round($friezes[$key][$frieze][$origin] + $friezes[$key][$frieze]['step'] * ($month + .5), 3), range(0, $count - 1));
				$this->assertEquals($expected, array_map('floatval', $friezes[$key][$frieze]['at']), $count.' mois, frise « '.$frieze.' » : une plaque au milieu de chaque mois');
			}

			foreach($friezes[$key]['over'] as $index => $over) {
				$this->assertEquals([FALSE, FALSE, $friezes[$key]['overOrder']], $over, $count.' mois, plaque '.$index.' : elle se dessine par-dessus la scène, sans profondeur');
			}

		}

		// Douze mois et deux plaques par frise, plus le plus bas
		$this->assertEquals(29, $friezes['plates'], 'toutes les plaques des frises');
		$this->assertEquals(29, $friezes['shown'], 'les étiquettes évitent toutes celles qu\'on voit');
		$this->assertEquals(28, $friezes['hidden'], 'et elles seules');

	}

	/**
	 * Chaque plaque des frises reçoit le plafond de sa sorte, posé par les vrais `drawPlates()`, dans l'ordre où la scène les
	 * range (résultat puis trésorerie) : c'est cet ordre que le relevé de la vue d'ensemble suppose quand il donne à chaque
	 * plaque son plafond par son rang (`testOverviewKeepsSevenPlaceNamesOnTheSeven()`).
	 */
	public function testFriezesGiveEachPlateItsCeiling(): void {

		$frieze = $this->frieze('
			const { treasuryCurve, curve } = curves();
			const [resulting, treasuring] = [TownResultCurve.CEILINGS, TownTreasuryCurve.CEILINGS];

			emit({
				drawn: [...curve.plates, ...treasuryCurve.plates].map(plate => plate.ceiling),
				ranked: [...Array(12).fill(resulting.month), resulting.title, resulting.zero, ...Array(12).fill(treasuring.month), treasuring.opening, treasuring.title, treasuring.lowest],
				atOpening: curves({ lowest: null }).treasuryCurve.plates.map(plate => plate.ceiling)
			});
		');

		$this->assertEquals($frieze['ranked'], $frieze['drawn'], 'les 29 plaques portent le plafond de leur sorte, rang pour rang comme le relevé de la vue d\'ensemble');
		$this->assertEquals(array_slice($frieze['ranked'], 14, 14), $frieze['atOpening'], 'sans plus bas, la trésorerie garde les plafonds de ses mois, de son ouverture et de son titre');

	}

	/**
	 * Le solde d'ouverture se tient à l'ouest du ruban, son bord est à 1,2 m de son début : posée par son bord, la plaque garde
	 * l'écart à toute distance et sous tout angle. Le plus bas se tient 2 m au-dessus de ce que le ruban monte sous toute sa
	 * largeur, et s'absente quand il est l'ouverture même.
	 */
	public function testTreasuryFriezeHoldsItsOpeningAndItsLowest(): void {

		$frieze = $this->frieze('
			const { treasuryCurve } = curves();
			const [opening] = treasuryCurve.plates.slice(12);
			const lowest = treasuryCurve.plates.at(-1);

			// Ce que le ruban monte sous la plaque du plus bas, relevé tous les deux-centièmes de sa largeur et à chaque nœud
			const half = lowest.sprite.scale.x / 2 * TownScene.MONTH / treasuryCurve.step;
			const [from, to] = [treasuryCurve.lowestAt - half, treasuryCurve.lowestAt + half];
			const instants = [...Array.from({ length: 201 }, (_, index) => from + (to - from) * index / 200), ...treasuryCurve.knots.map(([at]) => at).filter(at => at > from && at < to)];
			const tops = instants.map(at => treasuryCurve.getTop(treasuryCurve.balanceAt(at)));

			const atOpening = curves({ lowest: null }).treasuryCurve;

			emit({
				opening: { x: opening.sprite.position.x, y: opening.sprite.position.y, center: opening.sprite.center.x, west: TownTreasuryCurve.WEST },
				lowest: { y: lowest.sprite.position.y, under: Math.max(...tops), parts: treasuryCurve.lowestParts.length },
				atOpening: { plates: atOpening.plates.length, parts: atOpening.lowestParts.length }
			});
		');

		$this->assertEquals(1, $frieze['opening']['center'], 'la plaque d\'ouverture se pose par son bord est');
		$this->assertEquals(round($frieze['opening']['west'] - 1.2, 6), round($frieze['opening']['x'], 6), 'à 1,2 m du début du ruban');
		$this->assertEquals(.6, round($frieze['opening']['y'], 6), 'son pied au-dessus du socle');

		$this->assertEquals(round($frieze['lowest']['under'] + 2, 4), round($frieze['lowest']['y'], 4), 'le plus bas se tient 2 m au-dessus du ruban sous toute sa largeur, pas au-dessus du creux');
		$this->assertEquals(2, $frieze['lowest']['parts'], 'avec son poteau');

		$this->assertEquals(14, $frieze['atOpening']['plates'], 'un plus bas qui est l\'ouverture n\'a pas de plaque');
		$this->assertEquals(0, $frieze['atOpening']['parts'], 'ni de poteau');

	}

	/**
	 * Le fanion du plus bas rebondit deux fois en s'amortissant quand la tête du ruban le plante, et ne rebondit pas sous
	 * `prefers-reduced-motion`.
	 */
	public function testLowestFlagBouncesOnlyWhenTheSceneMoves(): void {

		$bounce = $this->frieze('
			const [grow, duration] = TownTreasuryCurve.BOUNCE;
			const scale = moving => {
				const { treasuryCurve } = curves({ moving });
				treasuryCurve.update(treasuryCurve.lowestAt + duration / 4);
				return treasuryCurve.flag.scale.x;
			};

			emit({
				grow, duration,
				before: TownTreasuryCurve.getBounce(-.1),
				start: TownTreasuryCurve.getBounce(0),
				first: TownTreasuryCurve.getBounce(duration / 4),
				second: TownTreasuryCurve.getBounce(duration * 3 / 4),
				after: TownTreasuryCurve.getBounce(duration),
				moving: scale(true),
				still: scale(false)
			});
		');

		$this->assertEquals(1, $bounce['before'], 'le fanion a sa taille avant d\'être planté');
		$this->assertEquals(1, $bounce['start'], 'et à l\'instant où il l\'est');
		$this->assertEquals(round(1 + $bounce['grow'] * .75, 6), round($bounce['first'], 6), 'au premier rebond, il grossit');
		$this->assertEquals(round(1 + $bounce['grow'] * .25, 6), round($bounce['second'], 6), 'moins au second');
		$this->assertEquals(1, $bounce['after'], 'puis revient à sa taille');
		$this->assertEquals(round($bounce['first'], 6), round($bounce['moving'], 6), 'la frise le fait rebondir quand la scène bouge');
		$this->assertEquals(1, $bounce['still'], 'pas sous prefers-reduced-motion');

	}

	/**
	 * Le socle du résultat s'écarte du plateau de 12 m avec un plan et de 21 m sans, et tout ce que la frise pose le suit.
	 * L'étiquette porte « Résultat depuis » jusqu'au bout de la clôture d'un exercice clos, où elle prend le résultat de
	 * l'exercice ; sur un exercice ouvert, elle garde son nom.
	 */
	public function testResultFriezeStandsAwayAndNamesItsLabelAtTheClosing(): void {

		$frieze = $this->frieze('
			const base = planned => {
				const { curve } = curves({ planned });
				return { base: TownResultCurve.BASE[0] + TownResultCurve.getShift(planned), plate: curve.plates[0].sprite.position.x, ribbon: TownResultCurve.RIBBON + TownResultCurve.getShift(planned) };
			};

			const named = (year, time, closing) => {
				const { curve } = curves({ year });
				curve.update(time, "", false, closing);
				return curve.element.firstChild.textContent;
			};

			const end = 12 * TownScene.MONTH;

			emit({
				plateau: TownScene.PLATEAU[1],
				months: TownResultCurve.MONTHS,
				planned: base(true),
				drawn: base(false),
				names: {
					closedBefore: named("Résultat de l\'exercice", end - TownScene.MONTH / 2, 0),
					closedYearEnd: named("Résultat de l\'exercice", end, 0),
					closedClosing: named("Résultat de l\'exercice", end, .99),
					closedEnd: named("Résultat de l\'exercice", end, 1),
					openEnd: named(null, end, 1)
				}
			});
		');

		$this->assertEquals(12.0, round($frieze['planned']['base'] - $frieze['plateau'], 6), 'avec un plan, le socle est à 12 m du plateau');
		$this->assertEquals(21.0, round($frieze['drawn']['base'] - $frieze['plateau'], 6), 'sans plan, à 21 m');

		foreach(['planned', 'drawn'] as $key) {
			$this->assertEquals(round($frieze[$key]['ribbon'] + $frieze['months'], 6), round($frieze[$key]['plate'], 6), 'les plaques des mois suivent le socle ('.$key.')');
		}

		$this->assertEquals('Résultat depuis le 1 janv.', $frieze['names']['closedBefore'], 'avant la fin d\'un exercice clos, l\'étiquette dit depuis quand');
		$this->assertEquals('Résultat depuis le 1 janv.', $frieze['names']['closedYearEnd'], 'au bout de l\'année, avant la clôture, encore depuis quand');
		$this->assertEquals('Résultat depuis le 1 janv.', $frieze['names']['closedClosing'], 'et pendant la clôture');
		$this->assertEquals('Résultat de l\'exercice', $frieze['names']['closedEnd'], 'au bout de la clôture, le résultat de l\'exercice');
		$this->assertEquals('Résultat depuis le 1 janv.', $frieze['names']['openEnd'], 'un exercice ouvert garde son nom jusqu\'au bout');

	}

	/**
	 * L'étiquette du résultat se tient à droite de son socle, à BESIDE_RESULT pixels de son bord. Au bord de l'image, elle
	 * s'efface au lieu de s'y rabattre, où elle couvrirait le ruban ; une étiquette de lieu, elle, s'y rabat.
	 */
	public function testResultLabelStandsBesideItsBaseAndHidesAtTheEdge(): void {

		$labels = $this->spreadScript('
			// Les coins du socle, donnés en pixels du canevas, que `tagPoint` projette, `z` étant la profondeur
			const tagPoint = { set: (x, y, z) => ({ project: () => ({ x: -1 + x / 200, y: 1 - y / 150, z }) }) };

			const spread = (right, edge) => {

				const result = Object.assign(tag(0, .5), { beside: [[right - 60, 135, .2], [right, 135, .2], [right - 60, 165, .2], [right, 165, .2]], gap: TownScene.BESIDE_RESULT, edge });
				const town = { ...scene([result]), tagPoint };

				town.spread(0);

				return { x: result.x, y: result.y, visible: result.visible };

			};

			process.stdout.write(JSON.stringify({ gap: TownScene.BESIDE_RESULT, inside: spread(200, "hide"), hidden: spread(320, "hide"), clamped: spread(320, "clamp") }));
		');

		$this->assertEquals(['x' => 200 + $labels['gap'] + 50, 'y' => 150, 'visible' => TRUE], $labels['inside'], 'l\'étiquette se pose à droite du socle, à mi-hauteur');
		$this->assertFalse($labels['hidden']['visible'], 'poussée hors de l\'image, elle s\'efface');
		$this->assertTrue($labels['clamped']['visible'], 'une étiquette de lieu se rabat au bord');

	}

	/**
	 * L'étiquette du cochon garde la classe des étiquettes, que l'appui sur la couche reconnaît : un clic sur elle fait
	 * sauter le cochon, comme un clic sur lui, et ouvre sa fiche. Celle de la carte des écritures ouvre le résultat du mois
	 * que la lecture montre.
	 */
	public function testClickOnThePigLabelMakesItJump(): void {

		$clicks = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const SceneScroll = class {};
			const SceneFullscreen = class {};
			const PointerEvent = class { constructor(type, event) { Object.assign(this, event, { type }); } };
			const { TownScene } = new Function("document", "SceneScroll", "SceneFullscreen", "PointerEvent", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene };")(document, SceneScroll, SceneFullscreen, PointerEvent);

			const listening = () => {
				const listeners = {};
				return { listeners, style: {}, addEventListener: (type, listener) => listeners[type] = listener, setPointerCapture() {}, dispatchEvent() {} };
			};

			const click = target => {

				const calls = [];
				const canvas = listening();
				const layer = listening();
				const pigElement = { closest: selector => (selector === ".town-scene-label") ? pigElement : null };
				const cardElement = {};
				// Le bouton de lecture et la mesure des images, que `bind()` cherchent tous deux dans le conteneur
				const button = { ...listening(), classList: { toggle() {} } };

				const scene = Object.assign(Object.create(TownScene.prototype), {
					container: { qs: () => button, qsa: () => [], addEventListener() {} },
					listeners: { signal: null },
					renderer: { domElement: canvas }, labels: { domElement: layer },
					address: TownScene.getAddress("", 0),
					pig: { element: pigElement, label: {}, jump: () => calls.push("jump") },
					places: { getElements: () => [], has: () => false }, quay: { getElements: () => [] }, curve: { element: {} }, closingCard: { element: cardElement },
					treasuryCurve: { follow() {} }, decor: { touch() {} }, month: 4,
					sheets: { has: key => [TownScene.PIG, "closing:68", "result:4"].includes(key) }, convoyTags: new Map(),
					bindPlayer() {}, bindScrub() {}, bindKeys() {}, bindOverview() {}, play() {},
					pick: () => calls.push("pick"),
					showPlace: place => calls.push(["showPlace", place])
				});

				scene.bind();

				const event = { isPrimary: true, isTrusted: false, button: 0, clientX: 10, clientY: 10, pointerId: 1, target: target(pigElement, cardElement) };
				layer.listeners.pointerdown(event);
				canvas.listeners.pointerup(event);

				return calls;

			};

			process.stdout.write(JSON.stringify({
				label: click(pigElement => pigElement),
				scene: click(() => ({ closest: () => null })),
				// Le nom d\'une ligne de la carte des écritures, puis le titre de la carte
				line: click((pigElement, cardElement) => ({ closest: selector => (selector === ".town-scene-label") ? cardElement : { dataset: { townPlace: "closing:68" } } })),
				card: click((pigElement, cardElement) => ({ closest: selector => (selector === ".town-scene-label") ? cardElement : null }))
			}));
		');

		$this->assertEquals(['jump', ['showPlace', 'pig']], $clicks['label'], 'un clic sur l\'étiquette du cochon le fait sauter et ouvre sa fiche');
		$this->assertEquals([['showPlace', 'closing:68']], $clicks['line'], 'un clic sur une ligne de la carte des écritures ouvre la fiche de son écriture');
		$this->assertEquals([['showPlace', 'result:4']], $clicks['card'], 'un clic ailleurs sur la carte ouvre la fiche du résultat du mois montré');
		$this->assertEquals(['pick'], $clicks['scene'], 'un clic hors des étiquettes vise la scène');

	}

	/**
	 * La banque dit l'emprunt comme les associés disent leur compte courant : « dû X » tant que la structure doit,
	 * rouge quand la dette monte. Sous le montant d'un lieu, la ligne de complément dit ce qu'il porte sans la
	 * trésorerie, et rien sous l'euro ni au débit ; l'État n'en a pas, la subvention qui lui reste à amortir ne se dit
	 * que dans sa fiche. La malle se tait sous 1 % de ce que la trésorerie a fait passer.
	 */
	public function testBankComplementsAndQuietOther(): void {

		$result = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const source = ["town.js", "townVehicles.js", "townCurves.js", "townLedger.js"].map(file => readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/').' + file, "utf8")).join("\n");
			const { TownScene, TownFlows, TownLedger } = new Function("document", source + "; return { TownScene, TownFlows, TownLedger };")(document);

			const plain = text => (text === null) ? null : text.replace(/[  ]/g, " ");
			const zeros = [0, 0, 0];

			// Un emprunt de 10 000 € reçu en février sur un reste de 5 000 €, la paie due, du capital, et une subvention
			// à amortir que l État ne dit pas sous son montant
			const places = {
				bank: [{ account: "16400000", label: "", in: [0, 10000, 0], out: [0, 0, 0] }],
				staff: [{ account: "64100000", label: "", in: zeros, out: [2000, 2000, 2000] }],
				state: [{ account: "74000000", label: "", in: [100, 0, 0], out: zeros }]
			};
			const balances = {
				16: { opening: 5000, months: zeros },
				421: { opening: 1800.4, months: zeros },
				101: { opening: 0.4, months: zeros },
				13: { opening: 300, months: zeros }
			};

			const scene = Object.assign(Object.create(TownScene.prototype), {
				flows: new TownFlows(places, { monthLength: TownScene.MONTH, months: 3, coin: 100 }, balances),
				ledger: new TownLedger(places, balances, TownScene.MONTH, 3),
				format: new Intl.NumberFormat("fr", { style: "currency", currency: "EUR", maximumFractionDigits: 0 }),
				signed: new Intl.NumberFormat("fr", { style: "currency", currency: "EUR", maximumFractionDigits: 0, signDisplay: "exceptZero" }),
				texts: {
					bank: { owed: "dû {value}", owing: "doit {value}" },
					associates: { owed: "dû {value}", owing: "doivent {value}" },
					complements: { staff: "{value} dû aux salariés", associates: "{value} de capital", state: "{value} de subvention à amortir" }
				}
			});

			const read = (place, month) => {
				const [amount, sense, , complement] = scene.readPlace(place, (month + 1) * TownScene.MONTH - TownFlows.STOP, 0);
				return [plain(amount), sense, plain(complement)];
			};

			const quiet = share => {
				const flows = new TownFlows({ other: [{ account: "47100000", label: "", in: [share], out: [0] }] }, { monthLength: TownScene.MONTH, months: 1, coin: 100, moved: 100000 });
				return flows.isQuiet("other");
			};

			process.stdout.write(JSON.stringify({
				bank: [0, 1].map(month => read("bank", month)),
				staff: read("staff", 0),
				state: [0, 1].map(month => read("state", month)),
				quiet: [999, 1000].map(quiet)
			}));
		');

		$this->assertEquals(['dû 5 000 €', 0, NULL], $result['bank'][0] ?? NULL, 'la banque dit le reste de l\'emprunt, sans couleur tant que rien ne bouge');
		$this->assertEquals(['dû 15 000 €', -1, NULL], $result['bank'][1] ?? NULL, 'un emprunt reçu fait monter la dette, en rouge');
		$this->assertEquals('1 800 € dû aux salariés', $result['staff'][2] ?? NULL, 'les salaires disent ce qui reste dû, sous leur montant');
		$this->assertEquals([['+100 €', 1, NULL], ['+100 €', 1, NULL]], $result['state'] ?? NULL, 'l\'État ne dit pas les 300 € de subvention qui lui restent à amortir, sa fiche les garde (mutant : la racine 13 rendue à COMPLEMENTS)');
		$this->assertEquals([TRUE, FALSE], $result['quiet'] ?? NULL, 'la malle se tait à 0,999 % de ce que la trésorerie a fait passer, et parle à 1 %');

	}

	/**
	 * Un lieu dit que la clôture change sa ligne de complément pendant toute la clôture, et seulement quand ses
	 * écritures du dernier jour la changent : ni avant la clôture, ni pour l'État, dont la subvention ne se dit que dans
	 * sa fiche, ni pour la banque.
	 */
	public function testClosingTellsThePlaceWhoseLineItChanges(): void {

		$closed = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const source = ["town.js", "townVehicles.js", "townCurves.js", "townLedger.js"].map(file => readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/').' + file, "utf8")).join("\n");
			const { TownScene, TownFlows, TownLedger } = new Function("document", source + "; return { TownScene, TownFlows, TownLedger };")(document);

			const zeros = [0, 0, 0];

			// La clôture constate 200 € de paie due de plus et reprend 200 € de la subvention, sans toucher à l emprunt
			const places = {
				bank: [{ account: "16400000", label: "", in: zeros, out: zeros }],
				staff: [{ account: "64100000", label: "", in: zeros, out: [2000, 2000, 2000] }],
				state: [{ account: "74000000", label: "", in: [100, 0, 0], out: zeros }]
			};
			const balances = {
				16: { opening: 5000, months: zeros },
				421: { opening: 1800, months: zeros, lastDay: 200 },
				13: { opening: 300, months: zeros, lastDay: -200 }
			};

			const scene = Object.assign(Object.create(TownScene.prototype), {
				flows: new TownFlows(places, { monthLength: TownScene.MONTH, months: 3, coin: 100 }, balances),
				ledger: new TownLedger(places, balances, TownScene.MONTH, 3),
				format: new Intl.NumberFormat("fr", { style: "currency", currency: "EUR", maximumFractionDigits: 0 }),
				signed: new Intl.NumberFormat("fr", { style: "currency", currency: "EUR", maximumFractionDigits: 0, signDisplay: "exceptZero" }),
				texts: {
					bank: { owed: "dû {value}", owing: "doit {value}" },
					associates: { owed: "dû {value}", owing: "doivent {value}" },
					complements: { staff: "{value} dû aux salariés", associates: "{value} de capital", state: "{value} de subvention à amortir" }
				}
			});

			const end = 3 * TownScene.MONTH;
			const read = (place, closing) => scene.readPlace(place, end, closing)[5];

			process.stdout.write(JSON.stringify({ staff: [0, .01, .5, 1].map(closing => read("staff", closing)), state: read("state", .5), bank: read("bank", .5) }));
		');

		$this->assertEquals([FALSE, TRUE, TRUE, TRUE], $closed['staff'], 'les salaires le disent dès que la clôture commence et jusqu\'à sa fin, pas avant');
		$this->assertFalse($closed['state'], 'l\'État, dont la clôture reprend la subvention sans qu\'il la dise, ne le dit pas');
		$this->assertFalse($closed['bank'], 'la banque, qui n\'a pas de ligne de complément, non plus');

	}

	/**
	 * Un lieu n'a rien à dire quand son montant arrondi est nul et qu'il n'a pas de ligne de complément : la banque et
	 * les associés à « dû 0 € » comme les autres, et un lieu à 0 € qui porte un capital garde son rang. L'État à 0 € n'a
	 * rien à dire, même avec une subvention à amortir, que seule sa fiche dit.
	 */
	public function testPlaceIsEmptyOnlyWithoutAmountNorLine(): void {

		$empty = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const source = ["town.js", "townVehicles.js", "townCurves.js", "townLedger.js"].map(file => readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/').' + file, "utf8")).join("\n");
			const { TownScene, TownFlows, TownLedger } = new Function("document", source + "; return { TownScene, TownFlows, TownLedger };")(document);

			const zeros = [0, 0, 0];
			const end = 3 * TownScene.MONTH;

			// Aucun flux de l exercice : seuls les soldes d ouverture décident
			const read = (opening) => {

				const places = {
					bank: [{ account: "16400000", label: "", in: zeros, out: zeros }],
					associates: [{ account: "45500000", label: "", in: zeros, out: zeros }],
					staff: [{ account: "64100000", label: "", in: zeros, out: zeros }],
					state: [{ account: "74000000", label: "", in: zeros, out: zeros }]
				};
				const balances = Object.fromEntries(Object.entries(opening).map(([root, value]) => [root, { opening: value, months: zeros }]));

				const scene = Object.assign(Object.create(TownScene.prototype), {
					flows: new TownFlows(places, { monthLength: TownScene.MONTH, months: 3, coin: 100 }, balances),
					ledger: new TownLedger(places, balances, TownScene.MONTH, 3),
					format: new Intl.NumberFormat("fr", { style: "currency", currency: "EUR", maximumFractionDigits: 0 }),
					signed: new Intl.NumberFormat("fr", { style: "currency", currency: "EUR", maximumFractionDigits: 0, signDisplay: "exceptZero" }),
					texts: {
						bank: { owed: "dû {value}", owing: "doit {value}" },
						associates: { owed: "dû {value}", owing: "doivent {value}" },
						complements: { staff: "{value} dû aux salariés", associates: "{value} de capital", state: "{value} de subvention à amortir" }
					}
				});

				return Object.fromEntries(Object.keys(places).map(place => [place, scene.readPlace(place, end, 0)[4]]));

			};

			process.stdout.write(JSON.stringify({ nothing: read({ 16: 0, 455: 0, 421: 0, 101: 0, 13: 0 }), lines: read({ 16: 0, 455: 0, 421: 0, 101: 1000, 13: 300 }) }));
		');

		$this->assertEquals(['bank' => TRUE, 'associates' => TRUE, 'staff' => TRUE, 'state' => TRUE], $empty['nothing'], 'sans montant ni ligne, chaque lieu n\'a rien à dire, banque et associés à « dû 0 € » compris (mutants : amount === 0 et net === 0 rendus faux)');
		$this->assertEquals(['bank' => TRUE, 'associates' => FALSE, 'staff' => TRUE, 'state' => TRUE], $empty['lines'], 'les associés à 0 € qui portent un capital ont encore à dire, pas l\'État qui porte une subvention à amortir (mutant : sans la condition sur la ligne)');

	}

	/**
	 * Le tas du stock ne se monte que devant un hangar, et que pour un stock d'au moins un euro, au 1er jour ou à la
	 * clôture.
	 */
	public function testStockNeedsAHangarAndAStock(): void {

		$mounted = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const source = ["town.js", "townVehicles.js", "townCurves.js", "townLedger.js"].map(file => readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/').' + file, "utf8")).join("\n");
			const { TownScene, TownLedger } = new Function("document", source + "; return { TownScene, TownLedger };")(document);

			// Une cagette absente de la cuisson arrête le montage avant three : seul compte qu il soit allé la chercher
			const mount = (hangar, opening, lastDay, closes) => {
				let built = false;
				const scene = Object.assign(Object.create(TownScene.prototype), {
					closes, field: { hangar },
					ledger: new TownLedger({}, { 3: { opening, months: [0], lastDay } }, TownScene.MONTH, 1),
					build: () => { built = true; return null; }
				});
				scene.mountStock({});
				return built;
			};

			process.stdout.write(JSON.stringify({
				noHangar: mount(null, -5000, 0, true),
				zero: mount({}, 0, 0, true),
				cents: mount({}, -0.4, 0, true),
				closingOnly: mount({}, 0, -3000, true),
				closingOfAnOpenYear: mount({}, 0, -3000, false)
			}));
		');

		$this->assertEquals([
			'noHangar' => FALSE,
			'zero' => FALSE,
			'cents' => FALSE,
			'closingOnly' => TRUE,
			'closingOfAnOpenYear' => FALSE
		], $mounted, 'le tas se monte devant le hangar pour un stock d\'au moins un euro, au 1er jour ou à la clôture d\'un exercice clos, et seulement alors');

	}

	/**
	 * Un stock d'au moins un euro montre au moins une cagette, même sous une demi-cagette, et un stock qui ne vaut pas
	 * un euro n'en montre aucune. Le tas dit aussi si la clôture a commencé, pour le rang de son étiquette.
	 */
	public function testSmallStockShowsOneCrate(): void {

		$counts = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const source = ["town.js", "townVehicles.js", "townCurves.js", "townLedger.js"].map(file => readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/').' + file, "utf8")).join("\n");
			const { TownScene, TownLedger } = new Function("document", source + "; return { TownScene, TownLedger };")(document);

			const read = (opening, closing = 0, index = 0) => {
				const scene = Object.assign(Object.create(TownScene.prototype), {
					crate: 2000,
					ledger: new TownLedger({}, { 3: { opening, months: [0], lastDay: 0 } }, TownScene.MONTH, 1),
					texts: { stock: { name: "de stock", change: "{value}" } },
					format: { format: value => String(value) },
					signed: { format: value => String(value) }
				});
				return scene.readStock(closing)[index];
			};

			process.stdout.write(JSON.stringify({ counts: [read(-600), read(-0.6), read(-0.4), read(-5000)], closing: [read(-600, 0, 3), read(-600, .01, 3)] }));
		');

		$this->assertEquals([FALSE, TRUE], $counts['closing'], 'le tas dit que la clôture a commencé dès sa première part, pas avant');
		$this->assertEquals([1, 1, 0, 3], $counts['counts'], 'une cagette dès que le stock arrondi passe 0 €, aucune en dessous, et une par 2 000 € au-delà (mutant : arrondi sans plancher)');

	}

}
?>
