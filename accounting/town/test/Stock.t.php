<?php
namespace town;

/**
 * Le stock du bourg, éprouvé sous node : ce que dit sa ligne à la clôture, le tas rangé dans le hangar, et son étiquette,
 * qui se tient contre lui.
 *
 * Lancement : dev/test package=town file=Stock
 */
class StockTest extends \Test {

	/**
	 * Un stock parti de zéro ne redit pas son montant à côté de lui-même : à la clôture, sa ligne dit seulement sa date.
	 * Un stock du 1er jour qui change dit ce que l'exercice a changé, et la ligne garde son nom avant la clôture.
	 */
	public function testStockFromZeroSaysItsAmountOnce(): void {

		$lines = $this->node('
			const read = (opening, lastDay, closing) => {
				const scene = Object.assign(Object.create(TownScene.prototype), {
					crate: 2000,
					ledger: new TownLedger({}, { 3: { opening, months: [0], lastDay } }, TownScene.MONTH, 1),
					texts: { stock: { name: "de stock", change: "{value} au 31 décembre", dated: "de stock au 31 décembre" } },
					format: { format: value => String(value) },
					signed: { format: value => "+" + value }
				});
				const [, amount, complement] = scene.readStock(closing);
				return [amount, complement];
			};

			emit({
				fromZero: read(0, -13955, 1),
				fromZeroBefore: read(0, -13955, 0),
				fromCents: read(-.4, -13955, 1),
				changed: read(-24628, -3577, 1),
				unchanged: read(-24628, 0, 1)
			});
		');

		$this->assertEquals(['13955', 'de stock au 31 décembre'], $lines['fromZero'], 'parti de zéro, le stock de la clôture se dit une fois, la ligne dit sa date');
		$this->assertEquals(['0', 'de stock'], $lines['fromZeroBefore'], 'avant la clôture, la ligne garde son nom');
		$this->assertEquals('de stock au 31 décembre', $lines['fromCents'][1], 'un stock du 1er jour sous l\'euro compte pour zéro, comme son montant arrondi');
		$this->assertEquals(['28205', '+3577 au 31 décembre'], $lines['changed'], 'un stock du 1er jour qui change dit ce que l\'exercice a changé');
		$this->assertEquals(['24628', 'de stock'], $lines['unchanged'], 'un stock qui ne change pas garde son nom');

	}

	/**
	 * Les huit coins du hangar viennent de sa boite cuite, à son échelle et à sa place dans le champ.
	 */
	public function testHangarCornersComeFromItsModel(): void {

		$corners = $this->node('
			const { model, at: [x, z], scale } = TownField.HANGAR;
			const models = { [model]: { box: [[-5, 0, -9], [5, 7, 9]] } };
			emit({ corners: TownField.getHangarCorners(models), wanted: TownScene.getBox(x - 5 * scale, x + 5 * scale, z - 9 * scale, z + 9 * scale, 7 * scale) });
		');

		$this->assertEquals($corners['wanted'], $corners['corners'], 'le hangar se borne à sa boite, à son échelle, posée à sa place');

	}

	/**
	 * Le tas est rangé dans le hangar, contre sa façade et le long de son mur ouest : même à son plus haut, il tient entre
	 * les murs et sous l'avant-toit, à l'ouest des places de l'équipement et de tout ce qui passe la porte. Il monte de
	 * deux rangs en deux rangs, couche après couche, puis recule vers le fond.
	 */
	public function testStockIsStoredInTheHangar(): void {

		$read = $this->node('
			const models = { [TownField.HANGAR.model]: TownField.HANGARS[TownField.HANGAR.model] };
			const door = TownField.getHangarDoor(models);
			const stock = { at: [door[0] + TownStock.FROM_DOOR[0], door[1] + TownStock.FROM_DOOR[1]], meshes: [{ count: TownStock.MOST }] };
			const corners = TownStock.prototype.getCorners.call(stock);
			const span = (points, axis) => [Math.min(...points.map(point => point[axis])), Math.max(...points.map(point => point[axis]))];

			// Les places de l équipement, une caisse de 3 m sur 2 (`TownVehicles.STORE`), et le plus à l ouest de ce que le
			// chargeur parcourt (`TownPeople.DOCK`)
			const store = Math.min(...TownVehicles.STORE.map(([x]) => x - 1.5));
			const dock = Math.min(...[TownPeople.DOCK.take, TownPeople.DOCK.drop, ...TownPeople.DOCK.around].map(([x]) => x));

			emit({
				stock: { x: span(corners, 0), y: span(corners, 1), z: span(corners, 2) },
				store,
				dock,
				door,
				spots: [0, 5, 6, 29, 30, 239].map(index => TownStock.getSpot([0, 0], index).map(value => Math.round(value * 100) / 100)),
				most: TownStock.MOST,
				top: [TownStock.getTop(24), TownStock.getTop(31), TownStock.getTop(TownStock.MOST)],
				rows: [1, 30, 31].map(count => TownStock.prototype.getCorners.call({ at: [0, 0], meshes: [{ count }] })).map(corners => span(corners, 2).map(value => Math.round(value * 100) / 100))
			});
		');

		// `enter()` amène chaque caisse de la colonne ouest en droite depuis `aside`, à l'est de sa place, et aucune n'approche
		// le tas plus que sa place. Qu'aucun corps ne passe dans la bande est un constat au détecteur des collisions, qu'aucun
		// test ne tient : cette borne en garde la largeur, 15 cm décidés le 2026-11-03
		$this->assertTrue($read['stock']['x'][1] < $read['store'] - .15, 'le tas laisse 15 cm aux places de l\'équipement ('.$read['stock']['x'][1].' contre '.$read['store'].')');
		$this->assertTrue($read['stock']['x'][1] < $read['dock'] - 1, 'le tas reste à l\'ouest du chargeur et de sa brouette');
		$this->assertTrue($read['stock']['x'][1] < $read['door'][0] - 3, 'le tas reste à l\'ouest de la baie, où glisse la caisse de l\'équipement');
		$this->assertEquals(5.1, $read['stock']['y'][1], 'à son plus haut, le tas monte sur cinq couches, sous l\'avant-toit');
		$this->assertEquals(240, $read['most'], 'le hangar tient deux cent quarante cagettes : huit blocs de cinq couches de six');

		$this->assertEquals([[-2.1, 0, 0], [2.1, 0, -1.45], [-2.1, 1.02, 0], [2.1, 4.08, -1.45], [-2.1, 0, -2.9], [2.1, 4.08, -21.75]], $read['spots'], 'trois de front sur deux rangs, cinq couches, puis deux rangs plus au fond (getSpot())');
		$this->assertEquals([4.08, 5.1, 5.1], $read['top'], 'le tas monte jusqu\'à cinq couches, puis recule sans monter');
		$this->assertEquals([[-2.17, .73], [-2.17, .73], [-5.07, .73]], $read['rows'], 'ses coins suivent les rangs qu\'il occupe, du devant vers le fond');

	}

	/**
	 * Le tas, plein, tient entre les murs du hangar, lus sur son modèle : sa boite va jusqu'au débord du toit et ne dit rien
	 * d'eux. Un mur se lit par son plan, le plus grand triangle plat de son côté, et par ce qui en saille vers l'intérieur,
	 * soubassement et poteaux, sur la longueur et la hauteur que le tas occupe. Le tas se lit à ses cagettes, plus étroites
	 * que leur pas. Le long du mur est se lisent celui qui charge à son poste, sa brouette et le tas de la récolte. Les allers
	 * de son corps se lisent dans `RacketTest::testLoaderStaysInsideTheEastWall()`, ceux de sa brouette nulle part.
	 */
	public function testStockStaysInsideTheWalls(): void {

		$read = $this->node('
			const directory = '.json_encode(LIME_DIRECTORY).';

			// Les crochets de la cuisson font lire three en module ES, qu aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {

				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");
				const { sceneBuildModel } = await import("file://" + directory + "/base/scene/static/js/model.js");
				const pair = file => { const bin = readFileSync(directory + "/" + file + ".bin"); return { index: JSON.parse(readFileSync(directory + "/" + file + ".json").toString("utf8")), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) }; };

				const { HANGAR, HANGARS, LEAVES, BACK } = TownField;
				const closed = [...LEAVES, BACK];
				const triangles = sceneBuildModel(THREE, pair("base/scene/static/model/models"), HANGAR.model).parts.filter(({ name }) => closed.includes(name) === false).flatMap(({ geometry }) => {
					const position = geometry.attributes.position;
					return Array.from({ length: position.count / 3 }, (_, rank) => [0, 1, 2].map(corner => [
						HANGAR.at[0] + HANGAR.scale * position.getX(3 * rank + corner),
						HANGAR.scale * position.getY(3 * rank + corner),
						HANGAR.at[1] + HANGAR.scale * position.getZ(3 * rank + corner)
					]));
				});

				// Le tas plein, à ses cagettes
				const [low, high] = pair("accounting/town/static/model/models").index.models[TownStock.MODEL].box.map(corner => corner.map(value => value * TownStock.SCALE));
				const door = TownField.getHangarDoor({ [HANGAR.model]: HANGARS[HANGAR.model] });
				const at = [door[0] + TownStock.FROM_DOOR[0], door[1] + TownStock.FROM_DOOR[1]];
				const spots = Array.from({ length: TownStock.MOST }, (_, index) => TownStock.getSpot(at, index));
				const stock = [0, 1, 2].map(axis => [Math.min(...spots.map(spot => spot[axis] + low[axis])), Math.max(...spots.map(spot => spot[axis] + high[axis]))]);

				// `axis` est celui qui traverse le mur, `along` celui qui le longe, `outward` le côté du dehors
				const center = [HANGAR.at[0], 0, HANGAR.at[1]];
				const span = (corners, axis) => [Math.min(...corners.map(corner => corner[axis])), Math.max(...corners.map(corner => corner[axis]))];
				const read = (axis, along, outward) => {
					const flat = triangles.filter(corners => span(corners, axis)[1] - span(corners, axis)[0] < 1e-3 && (corners[0][axis] - center[axis]) * outward > 0);
					const area = ([a, b, c]) => new THREE.Vector3(...b).sub(new THREE.Vector3(...a)).cross(new THREE.Vector3(...c).sub(new THREE.Vector3(...a))).length();
					const plane = flat.reduce((largest, corners) => area(corners) > area(largest) ? corners : largest)[0][axis];
					const facing = flat.filter(corners => {
						const [lengthFrom, lengthTo] = span(corners, along);
						return lengthTo > stock[along][0] && lengthFrom < stock[along][1] && span(corners, 1)[0] < stock[1][1];
					});
					return { plane, inner: outward * Math.min(...facing.map(corners => corners[0][axis] * outward)) };
				};

				// Le long du mur est : celui qui charge à son poste, sa brouette devant lui, et le tas de la récolte plein
				const { models } = pair("base/scene/static/model/models").index;
				const post = TownPeople.POSTS[TownPeople.LOADER];
				const [[crateLow], [crateHigh]] = models.caisse.box;
				const crate = TownVehicles.CRATE / (crateHigh - crateLow) * TownPeople.SCALE;
				const size = (crateHigh - crateLow) * crate;
				const harvest = Array.from({ length: TownHarvest.MOST }, (_, index) => TownHarvest.getPileSpot([size * TownHarvest.GAP, 0, 0], index)[0] + size / 2);

				emit({
					stock: { x: stock[0], z: stock[2] },
					west: read(0, 2, -1),
					east: read(0, 2, 1),
					front: read(2, 0, 1),
					back: read(2, 0, -1),
					along: post.at[0] === post.facing[0],
					loader: post.at[0] + models[TownPeople.CAST[TownPeople.LOADER]].box[1][0] * TownPeople.SCALE,
					barrow: post.at[0] + models.brouette.box[1][0] * TownPeople.SCALE,
					harvest: Math.max(...harvest)
				});

			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		');

		$this->assertTrue($read['west']['inner'] > $read['west']['plane'] and $read['east']['inner'] < $read['east']['plane'], 'soubassement et poteaux saillent des deux longs murs vers l\'intérieur ('.json_encode([$read['west'], $read['east']]).')');
		$this->assertTrue($read['front']['inner'] < $read['front']['plane'] and $read['back']['inner'] > $read['back']['plane'], 'et de la façade et du pignon ('.json_encode([$read['front'], $read['back']]).')');
		$this->assertTrue($read['stock']['x'][0] > $read['west']['inner'], 'le tas reste à l\'intérieur du mur ouest, poteaux compris ('.$read['stock']['x'][0].' contre '.$read['west']['inner'].')');
		$this->assertTrue($read['stock']['x'][1] < $read['east']['inner'], 'et à l\'intérieur du mur est ('.$read['stock']['x'][1].' contre '.$read['east']['inner'].')');
		$this->assertTrue($read['stock']['z'][1] < $read['front']['inner'], 'il reste derrière la façade de la porte ('.$read['stock']['z'][1].' contre '.$read['front']['inner'].')');
		$this->assertTrue($read['stock']['z'][0] > $read['back']['inner'], 'à son plus haut, il ne passe pas le pignon du fond ('.$read['stock']['z'][0].' contre '.$read['back']['inner'].')');

		$this->assertTrue($read['along'], 'celui qui charge regarde le long du mur est : sa boite et sa brouette se lisent en largeur');
		$this->assertTrue($read['loader'] < $read['east']['inner'], 'celui qui charge, à son poste, reste en deçà du soubassement et des poteaux du mur est ('.$read['loader'].' contre '.$read['east']['inner'].')');
		$this->assertTrue($read['barrow'] < $read['east']['inner'], 'sa brouette aussi ('.$read['barrow'].' contre '.$read['east']['inner'].')');

		// Le tas de la récolte se borne au plan du mur et non à son soubassement, où il entre de 6 cm, admis le 2026-11-03
		$this->assertTrue($read['harvest'] < $read['east']['plane'], 'et le tas de la récolte plein ('.$read['harvest'].' contre '.$read['east']['plane'].')');

	}

	/**
	 * L'étiquette du tas se tient contre lui, le pied à `BESIDE` pixels de son dessus. Quand les places qui le touchent sont
	 * prises, elle passe à son montant seul, puis à un point, toujours contre lui, plutôt que de prendre un cran libre plus
	 * loin, où elle ne nommerait plus rien. Le tas lui-même compte ses coins d'un bord à l'autre de ses cagettes.
	 */
	public function testStockLabelStandsAgainstItsPile(): void {

		$read = $this->node('
			// Le tas sous le point de l étiquette, au centre d un canevas de 400 × 300
			const pile = { x: 200, y: 200, width: 120, height: 60 };

			const read = walls => {
				const point = { x: 0, y: 0, z: .5 };
				const [amount, line] = [{ textContent: "1 000 €", offsetWidth: 40, offsetHeight: 12 }, { textContent: "de stock", offsetWidth: 80, offsetHeight: 16 }];
				const stocked = {
					element: { firstChild: amount, lastChild: line, children: [amount, line], querySelector: () => amount, offsetWidth: 100, offsetHeight: 30, style: {}, classList: { toggle() {} } },
					label: { visible: true, center: { set() {} }, getWorldPosition: () => ({ project: () => point }) },
					lift: 0, rank: 1, kept: false, active: true, beside: null, above: "pile", below: null, avoids: null, gap: TownScene.BESIDE, order: 0, measured: null, width: 0, height: 0, depth: 0, x: 0, y: 0, pointX: 0, pointY: 0, visible: false, placed: false, empty: false, place: false, holds: false, notch: null, shapes: true, shape: TownScene.WHOLE, shapeShown: TownScene.WHOLE, sizes: null, chrome: null, tied: true, offsetX: 0, offsetY: 0, shownX: null, shownY: null
				};
				const scene = {
					tags: [stocked], obstacleSources: [() => walls], overlays: [], pileTags: [], familyScale: 1, bubbles: { tags: [] }, outline: null, starLabel: null, closingTag: null, flightCover: null, phone: false,
					stock: { tag: stocked },
					labels: { getSize: () => ({ width: 400, height: 300 }), domElement: { style: { setProperty() {} } } },
					camera: { updateMatrixWorld() {} },
					decor: { getLetterBoxes: () => [], getSignCorners: () => [] },
					spread: TownScene.prototype.spread,
					getOpeningBox: () => null,
					getObstacles: TownScene.prototype.getObstacles,
					spreadPiles: TownScene.prototype.spreadPiles,
					getScreenTop: TownScene.prototype.getScreenTop,
					getScreenBox: corners => ({ pile })[corners] ?? null
				};
				scene.spread(0);
				return { placed: stocked.placed, shape: stocked.shape, at: [stocked.x, stocked.y] };
			};

			// Le dessus du tas pris, et ses deux flancs à un pas de lui : seul un point y tient encore
			const sides = [{ x: 200, y: 120, width: 400, height: 100 }, { x: 40, y: 200, width: 80, height: 100 }, { x: 360, y: 200, width: 80, height: 100 }];

			emit({ free: read([]), squeezed: read(sides), top: TownStock.getTop(7), corners: TownStock.prototype.getCorners.call({ at: [0, 0], meshes: [{ count: 7 }] }) });
		');

		$this->assertEquals(['placed' => TRUE, 'shape' => 'whole', 'at' => [200, 170 - 8 - 15]], $read['free'], 'entière, le pied à 8 pixels du dessus du tas (mutant : above nul, elle reste sur son point)');
		$this->assertEquals(['placed' => TRUE, 'shape' => 'point', 'at' => [200 + 60 + 8 + 6, 200]], $read['squeezed'], 'un point au flanc du tas, et non un cran libre plus loin (mutant : tied ignoré)');
		$this->assertEquals(2.04, $read['top'], 'sept cagettes montent sur deux couches');

		$xs = array_unique(array_map(fn($corner) => round($corner[0], 2), $read['corners']));
		$zs = array_unique(array_map(fn($corner) => round($corner[2], 2), $read['corners']));
		sort($xs);
		sort($zs);
		$this->assertEquals([-3.15, 3.15], array_values($xs), 'trois cagettes de front, centrées sur la deuxième, d\'un bord à l\'autre (getSpot())');
		$this->assertEquals([-2.18, .73], array_values($zs), 'deux rangs, d\'un bord à l\'autre, le second vers le fond du hangar');

	}

	private function node(string $script): array {

		return \scene\NodeTest::run($this, '
			const { readFileSync } = require("node:fs");
			const document = { addEventListener() {} };
			const source = ["town.js", "townVehicles.js", "townCurves.js", "townBubbles.js", "townLedger.js", "townPeople.js", "townField.js"].map(file => readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/').' + file, "utf8")).join("\n");
			const { TownScene, TownLedger, TownStock, TownField, TownHarvest, TownVehicles, TownPeople } = new Function("document", source + "; return { TownScene, TownLedger, TownStock, TownField, TownHarvest, TownVehicles, TownPeople };")(document);
			const emit = result => process.stdout.write(JSON.stringify(result));
		'.$script, 'ce test éprouve l\'étiquette du stock du bourg');

	}

}
?>
