<?php
namespace town;

/**
 * Ce que le bourg lit des comptes de bilan sans la trésorerie (`static/js/townLedger.js`), éprouvé sous node : le
 * moment où le mouvement d'un mois passe dans le solde d'une racine, la part de la clôture, le stock qui ne bouge qu'à
 * l'inventaire, et le rangement du tas de cagettes devant le hangar.
 *
 * Lancement : dev/test package=town file=Ledger
 */
class LedgerTest extends \Test {

	private function node(string $script): array {

		return \scene\NodeTest::run($this, '
			const { readFileSync } = require("node:fs");
			// Le tas compte ses coins par `TownScene.getBox()` : la scène se charge avec lui, comme dans la page
			const source = ["town.js", "townVehicles.js", "townCurves.js", "townBubbles.js", "townSky.js", "townLedger.js"].map(file => readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/').' + file, "utf8")).join("\n");
			const { TownLedger, TownStock } = new Function("document", source + "; return { TownLedger, TownStock };")({ addEventListener() {} });
			const emit = result => process.stdout.write(JSON.stringify(result));
		'.$script, 'ce test éprouve les calculs du bourg');

	}

	/**
	 * Le salaire dû (421) : versé par la trésorerie à 0,7 de son mois, avec les pièces des salaires, puis dû de nouveau
	 * à 0,8, ce que la paie écrit sans elle. Avant son moment, le mois n'a rien joué ; un dixième de mois après, tout.
	 */
	public function testAMonthPassesAtTheMomentOfItsRoot(): void {

		$result = $this->node('
			const places = { staff: [{ account: "42100000", label: "", in: [0, 0], out: [0, 3000] }] };
			const ledger = new TownLedger(places, { 421: { opening: 1000, months: [0, 3000] } }, 10, 2);
			const at = part => Math.round(ledger.at("421", 10 + 10 * part, 0));
			emit({ start: at(0), before: at(.69), paid: at(.8), owed: at(.9), end: at(.99), first: Math.round(ledger.at("421", 5, 0)) });
		');

		$this->assertEquals(1000, $result['first'] ?? NULL, 'le premier mois, sans mouvement, garde l\'ouverture');
		$this->assertEquals(1000, $result['start'] ?? NULL, 'au premier jour du mois, rien n\'a bougé (mutant : le mouvement au début du mois)');
		$this->assertEquals(1000, $result['before'] ?? NULL, 'juste avant 0,7, le salaire n\'est pas versé (mutant : tout au milieu du mois)');
		$this->assertEquals(-2000, $result['paid'] ?? NULL, 'un dixième de mois après 0,7, le salaire versé a fait baisser la dette');
		$this->assertEquals(1000, $result['owed'] ?? NULL, 'un dixième de mois après 0,8, le salaire du mois est dû de nouveau');
		$this->assertEquals(1000, $result['end'] ?? NULL, 'et le mois se termine sur ce qu\'il a écrit');

	}

	/**
	 * Le capital (101) se souscrit en tête de mois, la racine sans moment à elle se joue au milieu, et la part
	 * `closing` du dernier jour s'ajoute en proportion, sans rien jouer avant la clôture.
	 */
	public function testMomentsAndClosing(): void {

		$result = $this->node('
			const ledger = new TownLedger({}, { 101: { opening: 0, months: [5000] }, 28: { opening: 0, months: [800], lastDay: 200 } }, 10, 1);
			emit({
				capital: [.05, .25].map(part => Math.round(ledger.at("101", 10 * part, 0))),
				middle: [.45, .65].map(part => Math.round(ledger.at("28", 10 * part, 0))),
				closing: [0, .5, 1].map(closing => Math.round(ledger.at("28", 9.9, closing)))
			});
		');

		$this->assertEquals([0, 5000], $result['capital'] ?? NULL, 'le capital passe à 0,1 de son mois, souscrit avant l\'apport versé à 0,16');
		$this->assertEquals([0, 800], $result['middle'] ?? NULL, 'une racine sans moment se joue au milieu du mois');
		$this->assertEquals([800, 900, 1000], $result['closing'] ?? NULL, 'le dernier jour s\'ajoute à la part de la clôture, et seulement elle (mutant : tout à la clôture)');

	}

	/**
	 * Le stock (3, au débit) ne bouge pas pendant l'exercice : celui du 1er jour, puis celui de l'inventaire à la
	 * clôture.
	 */
	public function testStockMovesOnlyAtClosing(): void {

		$result = $this->node('
			const ledger = new TownLedger({}, { 3: { opening: -4912, months: [0, -1000], lastDay: -12955 } }, 10, 2);
			emit({ open: ledger.stockAt(0), closed: ledger.stockAt(1), change: ledger.getStockChange() });
		');

		$this->assertEquals(4912, $result['open'] ?? NULL, 'pendant l\'exercice, le stock est celui du 1er jour, lu au débit');
		$this->assertEquals(18867, $result['closed'] ?? NULL, 'à la clôture, celui de l\'inventaire');
		$this->assertEquals(13955, $result['change'] ?? NULL, 'et l\'exercice lui a ajouté ses écritures et celles du dernier jour');

	}

	/**
	 * Le tas : trois cagettes de front sur deux rangs puis en hauteur, depuis son coin posé à côté de la porte du
	 * hangar, au plus sa capacité, sa sphère englobante refaite quand il change, et l'étiquette réécrite seulement quand
	 * elle change, à son rang de clôture pendant la clôture.
	 */
	public function testStockPile(): void {

		$result = $this->node('
			const spots = [];
			const THREE = {
				Group: class { constructor() { this.children = []; this.userData = {}; } add(child) { this.children.push(child); } },
				Matrix4: class { compose(position) { this.at = [position.x, position.y, position.z]; return this; } },
				Vector3: class { set(x, y, z) { Object.assign(this, { x, y, z }); return this; } setScalar() { return this; } },
				Quaternion: class {},
				InstancedMesh: class { constructor() { this.count = 0; } setMatrixAt(index, matrix) { spots[index] = matrix.at; } dispose() {} }
			};

			let writes = 0;
			const element = { firstChild: { set textContent(value) { writes++; } }, lastChild: { textContent: "" } };
			const tag = { element, active: true, label: { position: { set(x, y, z) { this.at = [x, y, z]; } } } };

			const stock = new TownStock(THREE, [{ geometry: null, color: 0 }], () => null, [0, 0], 8, tag);

			// La sphère englobante qu un clic sur le tas vide a calculée, que three garderait
			stock.meshes[0].boundingSphere = { radius: -1 };
			stock.update(20, "1 000 €", "de stock", false);
			const full = stock.meshes[0].count;
			const above = (JSON.stringify(tag.above) === JSON.stringify(stock.getCorners()));
			const sphere = (stock.meshes[0].boundingSphere === null);
			stock.update(20, "1 000 €", "de stock", false);
			const again = writes;
			const rank = tag.rank;
			const kept = tag.kept;
			stock.update(3, "300 €", "de stock", true);
			const changed = writes;
			const active = tag.active;
			const label = tag.label.position.at;
			const closing = tag.rank;
			const closingKept = tag.kept;
			stock.update(0, "0 €", "de stock", false);

			emit({ spots, full, above, sphere, again, writes: changed, count: stock.meshes[0].count, label, corner: stock.at, active, empty: tag.active, ranks: [rank, closing, tag.rank], kept: [kept, closingKept, tag.kept] });
		');

		$this->assertEquals([-7.26, -1.2], $result['corner'] ?? NULL, 'le coin du tas est à l\'ouest de la porte, dans le hangar, contre sa façade');

		$spots = array_map(fn($spot) => array_map(fn($value) => round($value, 2), $spot), $result['spots'] ?? []);
		$this->assertEquals([-9.36, 0.0, -1.2], $spots[0] ?? NULL, 'la première cagette est à gauche du premier rang');
		$this->assertEquals([-5.16, 0.0, -1.2], $spots[2] ?? NULL, 'trois de front');
		$this->assertEquals([-9.36, 0.0, -2.65], $spots[3] ?? NULL, 'puis un second rang, plus au fond du hangar');
		$this->assertEquals([-9.36, 1.02, -1.2], $spots[6] ?? NULL, 'puis en hauteur (mutant : quatre de front)');

		$this->assertEquals(8, $result['full'] ?? NULL, 'le tas ne montre jamais plus que sa capacité');
		$this->assertTrue($result['above'] ?? FALSE, 'son étiquette se tient contre le tas montré (mutant : above jamais posé)');
		$this->assertTrue($result['sphere'] ?? FALSE, 'la sphère englobante se refait avec le tas : faite sur un tas vide, elle écarterait tout clic sur ses cagettes');
		$this->assertEquals(1, $result['again'] ?? NULL, 'une étiquette qui ne change pas ne se réécrit pas');
		$this->assertEquals(2, $result['writes'] ?? NULL, 'elle se réécrit quand le montant change');
		$this->assertEquals(0, $result['count'] ?? NULL, 'le tas redescend avec le stock, jusqu\'à rien');
		$this->assertEquals([TRUE, FALSE], [$result['active'] ?? NULL, $result['empty'] ?? NULL], 'l\'étiquette se montre avec le tas, et se retire quand il est vide');
		$this->assertEquals([-7.26, 2.82, -0.5], array_map(fn($value) => round($value, 2), $result['label'] ?? []), 'l\'étiquette est au-dessus du tas et en avant de son premier rang');
		$this->assertEquals([1.5, 1, 1.5], $result['ranks'] ?? NULL, 'elle se range après les lieux, avec eux pendant la clôture, et après eux de nouveau quand la lecture revient dans l\'exercice');
		$this->assertEquals([FALSE, TRUE, FALSE], $result['kept'] ?? NULL, 'elle ne passe sur un bâtiment que pendant la clôture, et se retire sinon faute de cran libre (mutant : kept toute l\'année)');

	}

}
?>
