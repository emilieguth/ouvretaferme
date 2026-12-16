<?php
namespace town;

/**
 * Les étiquettes du quai face à ce que les étiquettes des lieux évitent (`spreadPiles()`, `static/js/town.js`), éprouvées
 * sous node sur le fichier servi : un bâtiment de lieu, le cochon, le véhicule garé, une plaque ou ce que pose le canevas
 * écarte l'étiquette d'un tas comme une étiquette déjà posée, sans entrer dans ce que spreadPiles() rend aux bulles.
 *
 * Lancement : dev/test package=town file=Quay
 */
class QuayTest extends \Test {

	/**
	 * Une étiquette du quai qu'un obstacle couvrirait se retire, à `gap` pixels près, que l'obstacle porte ou non le nom d'un
	 * lieu ; un obstacle n'est jamais rendu avec les places prises.
	 */
	public function testQuayLabelWithdrawsFromAnObstacle(): void {

		$labels = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene };")(document);

			// Tenue à l échelle 1, l étiquette se lit en pixels
			TownScene.FAMILY_FLOOR = TownScene.FAMILY_CEILING = 1;
			const labels = { domElement: { style: { setProperty() {} } } };

			// Les coins d un volume sont donnés en pixels du canevas, que `tagPoint` projette
			const tagPoint = { set: (x, y) => ({ project: () => ({ x: -1 + x / 200, y: 1 - y / 150 }) }) };

			// Sur un canevas de 400 × 300, une étiquette de 100 × 40 au-dessus d un tas dont le haut est à 150 pixels : son
			// centre se tient à (200, 150 - PILE_AIR - 20)
			const tag = { pile: { weight: 100, box: [[190, 150, 0], [210, 170, 0]] }, width: 100, height: 40, pointX: 0, pointY: 0 };
			tag.label = { visible: true, center: { set() {} }, getWorldPosition: () => ({ project: () => ({ x: 0, y: 0 }) }) };

			const scene = { pileTags: [tag], tagPoint, camera: {}, labels, familyScale: 1, getScreenTop: TownScene.prototype.getScreenTop };

			const gap = 4;
			const y = 150 - TownScene.PILE_AIR - 20;
			// Un obstacle de 60 × 30 centré sur l étiquette, et deux autres au-dessus d elle, le premier à `gap` pixels de son
			// bord haut, le second à un pixel de moins
			const over = { x: 200, y, width: 60, height: 30 };
			const clear = { x: 200, y: y - 35 - gap, width: 60, height: 30 };
			const close = { x: 200, y: y - 34 - gap, width: 60, height: 30 };

			const view = obstacles => {
				const placed = TownScene.prototype.spreadPiles.call(scene, 400, 300, gap, [], obstacles);
				return { shown: tag.label.visible, placed: placed.length, obstacle: placed.some(box => obstacles.includes(box)) };
			};

			process.stdout.write(JSON.stringify({
				none: view([]),
				over: view([over]),
				place: view([{ ...over, label: tag.label }]),
				clear: view([clear]),
				close: view([close])
			}));
		');

		$this->assertEquals(['shown' => TRUE, 'placed' => 1, 'obstacle' => FALSE], $labels['none'], 'sans obstacle, l\'étiquette se pose au-dessus de son tas');
		$this->assertEquals(['shown' => FALSE, 'placed' => 0, 'obstacle' => FALSE], $labels['over'], 'un bâtiment sur sa place la retire, et n\'est pas rendu aux bulles');
		$this->assertEquals(['shown' => FALSE, 'placed' => 0, 'obstacle' => FALSE], $labels['place'], 'le bâtiment d\'un lieu, qui porte son nom, la retire aussi');
		$this->assertEquals(['shown' => TRUE, 'placed' => 1, 'obstacle' => FALSE], $labels['clear'], 'à gap pixels de son bord, l\'obstacle la laisse');
		$this->assertEquals(['shown' => FALSE, 'placed' => 0, 'obstacle' => FALSE], $labels['close'], 'un pixel plus près, elle se retire');

	}

	/**
	 * Un lieu à 0 € sans ligne de complément (`empty`), posé sur la place d'une famille, lui cède sa place et se retire ; un
	 * lieu qui a quelque chose à dire la garde, et la famille se retire. Le tas protégé (`pile`), que l'étiquette nomme, ne
	 * l'écarte pas.
	 */
	public function testEmptyPlaceYieldsToAFamily(): void {

		$labels = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene };")(document);

			TownScene.FAMILY_FLOOR = TownScene.FAMILY_CEILING = 1;
			const labels = { domElement: { style: { setProperty() {} } } };
			const tagPoint = { set: (x, y) => ({ project: () => ({ x: -1 + x / 200, y: 1 - y / 150 }) }) };

			// Une étiquette de 100 × 40 au-dessus d un tas dont le haut est à 150 pixels, comme dans le cas des obstacles. La boite
			// protégée du tas monte jusqu à elle (`TownQuay.getBox()`)
			const tag = { pile: { weight: 100, box: [[190, 150, 0], [210, 170, 0]] }, width: 100, height: 40, pointX: 0, pointY: 0 };
			tag.label = { visible: true, center: { set() {} }, getWorldPosition: () => ({ project: () => ({ x: 0, y: 0 }) }) };

			const scene = { pileTags: [tag], tagPoint, camera: {}, labels, familyScale: 1, getScreenTop: TownScene.prototype.getScreenTop };
			const y = 150 - TownScene.PILE_AIR - 20;

			const view = (empty, obstacles = []) => {
				const place = { x: 200, y, width: 80, height: 30, empty, placed: true };
				TownScene.prototype.spreadPiles.call(scene, 400, 300, 4, [place], obstacles);
				return { family: tag.label.visible, place: place.placed };
			};

			process.stdout.write(JSON.stringify({
				empty: view(true),
				said: view(false),
				pile: view(true, [{ x: 200, y: 140, width: 20, height: 60, pile: true }])
			}));
		');

		$this->assertEquals(['family' => TRUE, 'place' => FALSE], $labels['empty'], 'le lieu vide cède sa place à la famille et se retire (mutant : empty ignoré)');
		$this->assertEquals(['family' => FALSE, 'place' => TRUE], $labels['said'], 'un lieu qui dit quelque chose garde sa place, la famille se retire');
		$this->assertEquals(['family' => TRUE, 'place' => FALSE], $labels['pile'], 'son tas protégé ne l\'écarte pas (mutant : les tas comptés comme obstacles)');

	}

	/**
	 * Le quai se replie tout entier quand l'étiquette entière la plus large passerait sous l'échelle 0,9 entre deux tas
	 * voisins, et se déplie dès qu'elle tient : chaque étiquette prend son nom court et sa classe, se retire de la place le
	 * temps d'une mesure sans quitter la page, puis se montre à l'échelle de sa forme debout, sans dépasser 1. Sa largeur
	 * entière ne se remesure que dépliée.
	 */
	public function testQuayFoldsUnderNinePixels(): void {

		$labels = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene };")(document);

			const writes = [];
			const labels = { domElement: { style: { setProperty: (name, value) => writes.push(value) } } };

			// Trois étiquettes du quai, entières de 100 × 40 à l échelle 1, debout de 25 × 60, sur un canevas de 1000 × 600, à
			// `step` pixels l une de l autre. Leur page ne connait que leur classe, leur premier texte et leur visibilité
			const tag = index => {

				const classes = new Set();
				const element = {
					firstChild: { textContent: "Carburant,\nélectricité, eau" },
					lastChild: { textContent: "4 004 €" },
					get children() { return [this.firstChild, this.lastChild]; },
					classList: { toggle: (name, on) => on ? classes.add(name) : classes.delete(name), contains: name => classes.has(name) },
					style: { visibility: "" },
					get offsetWidth() { return (classes.has("town-scene-folded") ? 25 : 100) * entry.scale; },
					get offsetHeight() { return (classes.has("town-scene-folded") ? 60 : 40) * entry.scale; }
				};

				const entry = { index, at: 0, scale: 1, element, scaled: true, folded: false, fullWidth: 0, reshaped: false, measured: null, width: 0, height: 0, pointX: 0, pointY: 0 };
				entry.pile = { weight: 100 - index, box: [[0, 300, 0], [0, 300, 0]], name: "Carburant,\nélectricité, eau", shortName: "Carburant" };
				entry.label = { visible: true, center: { set() {} }, getWorldPosition: () => ({ project: () => ({ x: -1 + entry.at / 500, y: 0 }) }) };

				return entry;

			};

			const quay = [tag(0), tag(1), tag(2)];
			const scene = { pileTags: quay, tagPoint: {}, camera: {}, labels, familyScale: 1, foldedYield: 1, getScreenTop: () => 300, spreadPiles: TownScene.prototype.spreadPiles };

			// Une image : la mesure, à l échelle que la page porte, puis la pose
			const frame = step => {
				quay.forEach(entry => { entry.at = 100 + entry.index * step; entry.scale = scene.familyScale; });
				TownScene.measureTags(quay, scene.familyScale);
				scene.spreadPiles(1000, 600, 8, []);
				return {
					scale: scene.familyScale,
					folded: quay.map(entry => entry.element.classList.contains("town-scene-folded")),
					text: quay[0].element.firstChild.textContent,
					shown: quay.map(entry => entry.label.visible && entry.element.style.visibility === ""),
					measured: quay.map(entry => entry.width),
					whole: quay.map(entry => entry.fullWidth)
				};
			};

			const fits = frame(96);
			const fold = frame(95);
			const standing = frame(95);
			const unfold = frame(106);
			const whole = frame(106);

			process.stdout.write(JSON.stringify({ fits, fold, standing, unfold, whole }));
		');

		$this->assertEquals([FALSE, FALSE, FALSE], $labels['fits']['folded'], 'à 96 pixels d\'écart, l\'étiquette de 100 tient à 0,9 : le quai reste entier');
		$this->assertEquals(.9, $labels['fits']['scale'], 'et prend l\'échelle qui la fait tenir');
		$this->assertEquals([100, 100, 100], $labels['fits']['whole'], 'sa largeur entière se garde à l\'échelle 1');

		$this->assertEquals([TRUE, TRUE, TRUE], $labels['fold']['folded'], 'un pixel plus près, elle passerait sous 0,9 : tout le quai se replie');
		$this->assertEquals('Carburant', $labels['fold']['text'], 'chaque étiquette prend son nom court');
		$this->assertEquals([0, 0, 0], $labels['fold']['measured'], 'elle ne prend aucune place tant qu\'elle n\'a pas de mesure debout');
		$this->assertEquals([FALSE, FALSE, FALSE], $labels['fold']['shown'], 'et ne se voit pas, sans quitter la page qui la mesure');

		$this->assertEquals([25, 25, 25], $labels['standing']['measured'], 'à l\'image suivante, elle se mesure debout');
		$this->assertEquals([TRUE, TRUE, TRUE], $labels['standing']['shown'], 'et se montre');
		$this->assertEquals(1, $labels['standing']['scale'], 'debout, 25 pixels dans 89 : elle grandit jusqu\'à l\'échelle 1, pas au-delà');
		$this->assertEquals([100, 100, 100], $labels['standing']['whole'], 'sa largeur entière reste celle de sa forme entière');

		$this->assertEquals("Carburant,\nélectricité, eau", $labels['unfold']['text'], 'à 106 pixels, l\'étiquette entière tient à l\'échelle 1 : elle reprend son nom');
		$this->assertEquals([FALSE, FALSE, FALSE], $labels['unfold']['folded'], 'et le quai se déplie tout entier');
		$this->assertEquals([TRUE, TRUE, TRUE], $labels['whole']['shown'], 'puis se montre, remesuré');
		$this->assertEquals([100, 100, 100], $labels['whole']['measured'], 'à sa taille entière');

	}

	/**
	 * Debout, une étiquette du quai monte plus haut que son tas, au plus jusqu'au pied de l'enseigne, jamais dessus : elle
	 * se pose quand son haut se tient à `gap` pixels de la boite de l'enseigne que rend `getObstacles()`, et se retire un
	 * pixel plus près, comme `spread()` la lui passe.
	 */
	public function testFoldedQuayLabelStopsAtTheSignFoot(): void {

		$labels = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene };")(document);

			TownScene.FAMILY_FLOOR = TownScene.FAMILY_FOLDED_CEILING = 1;
			const labels = { domElement: { style: { setProperty() {} } } };

			// Les coins d un volume sont donnés en pixels du canevas, que `tagPoint` projette
			const tagPoint = { set: (x, y) => ({ project: () => ({ x: -1 + x / 200, y: 1 - y / 150 }) }) };

			// Sur un canevas de 400 × 300, une étiquette repliée de 25 × 80 au-dessus d un tas dont le haut est à 200 pixels : elle
			// va de 200 - PILE_AIR - 80 à 200 - PILE_AIR
			const tag = { folded: true, fullWidth: 0, pile: { weight: 100, box: [[190, 200, 0], [210, 220, 0]] }, width: 25, height: 80, pointX: 0, pointY: 0 };
			tag.label = { visible: true, center: { set() {} }, getWorldPosition: () => ({ project: () => ({ x: 0, y: 0 }) }) };

			const gap = 4;
			const top = 200 - TownScene.PILE_AIR - 80;

			// L enseigne, de 300 pixels de large, dont le pied est à `foot`
			const view = foot => {
				const decor = { getLetterBoxes: () => [], getSignCorners: () => [[[50, foot - 30, 0], [350, foot, 0]]] };
				const scene = { pileTags: [tag], tagPoint, camera: {}, labels, familyScale: 1, foldedYield: 1, decor, obstacleSources: [], overlays: [], getScreenTop: TownScene.prototype.getScreenTop, getScreenBox: TownScene.prototype.getScreenBox };
				const { letters, obstacles } = TownScene.prototype.getObstacles.call(scene, 400, 300);
				TownScene.prototype.spreadPiles.call(scene, 400, 300, gap, letters, obstacles);
				return tag.label.visible;
			};

			process.stdout.write(JSON.stringify({ clear: view(top - gap), touching: view(top - gap + 1), over: view(top + 20), none: view(-100) }));
		');

		$this->assertTrue($labels['clear'], 'son haut à gap pixels du pied de l\'enseigne, elle se pose');
		$this->assertFalse($labels['touching'], 'un pixel plus haut, elle se retire');
		$this->assertFalse($labels['over'], 'elle ne monte jamais sur l\'enseigne');
		$this->assertTrue($labels['none'], 'l\'enseigne loin au-dessus, elle se pose');

	}

	/**
	 * Debout, une étiquette que l'enseigne retirerait à l'échelle du quai la fait rapetisser, d'un centième à la fois, jusqu'à
	 * la plus grande échelle où elle se pose, au plus jusqu'à la lettre de l'étiquette entière (`foldedYield`, 10 px contre 11,5
	 * hors téléphone). Celle qui ne tiendrait pas même là se retire, et le quai garde son échelle. Une étiquette entière ne
	 * rapetisse pas, ni une repliée dont la lettre est celle de l'étiquette entière, comme au téléphone.
	 */
	public function testFoldedQuayShrinksBeforeLosingAFamily(): void {

		$labels = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene };")(document);

			// Les coins d un volume sont donnés en pixels du canevas, que `tagPoint` projette
			const tagPoint = { set: (x, y) => ({ project: () => ({ x: -1 + x / 200, y: 1 - y / 150 }) }) };

			// Sur un canevas de 400 × 300, une étiquette repliée de 25 × 80 à l échelle 1, au-dessus d un tas dont le haut est à 200
			// pixels : à l échelle `s`, son haut est à 200 - PILE_AIR - 80 × s
			const gap = 4;
			const top = 200 - TownScene.PILE_AIR - 80;

			// Entière, elle prend la même échelle au plus
			TownScene.FAMILY_CEILING = 1;

			// L enseigne, de 300 pixels de large, dont le pied est à `foot`
			const view = (foot, folded = true, foldedYield = 10 / 11.5) => {
				const writes = [];
				const labels = { domElement: { style: { setProperty: (name, value) => writes.push(value) } } };
				const tag = { folded, fullWidth: 0, pile: { weight: 100, box: [[190, 200, 0], [210, 220, 0]] }, width: 25, height: 80, pointX: 0, pointY: 0 };
				tag.label = { visible: true, center: { set() {} }, getWorldPosition: () => ({ project: () => ({ x: 0, y: 0 }) }) };
				const decor = { getLetterBoxes: () => [], getSignCorners: () => [[[50, foot - 30, 0], [350, foot, 0]]] };
				const scene = { pileTags: [tag], tagPoint, camera: {}, labels, familyScale: 1, foldedYield, decor, obstacleSources: [], overlays: [], getScreenTop: TownScene.prototype.getScreenTop, getScreenBox: TownScene.prototype.getScreenBox };
				const { letters, obstacles } = TownScene.prototype.getObstacles.call(scene, 400, 300);
				TownScene.prototype.spreadPiles.call(scene, 400, 300, gap, letters, obstacles);
				return { shown: tag.label.visible, scale: scene.familyScale, writes };
			};

			process.stdout.write(JSON.stringify({ clear: view(top - gap), touching: view(top - gap + 1), deep: view(top + 6), over: view(top + 20), whole: view(top - gap + 1, false), phone: view(top - gap + 1, true, 1) }));
		');

		$this->assertEquals(['shown' => TRUE, 'scale' => 1, 'writes' => []], $labels['clear'], 'son haut à gap pixels du pied de l\'enseigne, elle se pose à l\'échelle 1, sans rien écrire');
		$this->assertEquals(['shown' => TRUE, 'scale' => .98, 'writes' => ['0.98']], $labels['touching'], 'un pixel plus haut, le quai passe à 0,98, la plus grande échelle où elle se pose (mutant : aucune descente)');
		$this->assertEquals(['shown' => TRUE, 'scale' => .87, 'writes' => ['0.87']], $labels['deep'], 'six pixels dedans, elle se pose encore à 0,87, la lettre de 10 px (mutant : borne foldedYield retirée ou relevée)');
		$this->assertEquals(['shown' => FALSE, 'scale' => 1, 'writes' => []], $labels['over'], 'vingt pixels dedans, elle ne tiendrait pas à 0,87 : elle se retire, et le quai garde son échelle');
		$this->assertEquals(['shown' => FALSE, 'scale' => 1, 'writes' => []], $labels['whole'], 'une étiquette entière ne rapetisse pas : elle se retire comme avant (mutant : la descente sans le repli)');
		$this->assertEquals(['shown' => FALSE, 'scale' => 1, 'writes' => []], $labels['phone'], 'au téléphone, la lettre repliée est celle de l\'étiquette entière : rien ne rapetisse, elle se retire comme avant (mutant : foldedYield ignoré)');

	}

	/**
	 * Le nom court d'une famille est ce qui précède sa première virgule, ou son premier mot quand cela passe 13 signes.
	 */
	public function testQuayShortName(): void {

		$names = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownQuay } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownQuay };")(document);

			process.stdout.write(JSON.stringify(["Carburant, électricité, eau", "Semences et plants", "Services", "Autres achats", "Marchandises, emballages", "Fournitures, petit équipement"].map(name => TownQuay.getShortName(name))));
		');

		$this->assertEquals(['Carburant', 'Semences', 'Services', 'Autres achats', 'Marchandises', 'Fournitures'], $names);

	}

	// Lance `$script` sous node et rend ce qu'il émet
	private function node(string $script): array {

		return \scene\NodeTest::run($this, $script, 'ce test éprouve les étiquettes du quai');

	}

}
