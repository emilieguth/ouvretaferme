<?php
namespace town;

/**
 * Les convois du bourg (`static/js/townConvoys.js`, `TownConvoys`), éprouvés sous node sur le fichier servi, avec three
 * et la pièce de la paire du bourg, sans la scène : le mois où part chaque racine, la clôture quand le dernier jour
 * porte le plus, ce qui ne part pas, l'avancée d'un convoi dans son mois ou pendant la clôture, le voyage de ses pièces
 * en arc jusqu'à la barre, et ses étiquettes. Les soldes sont écrits ici, au format de `TownLib::getBalances()` :
 * aucune base n'est lue.
 *
 * Lancement : dev/test package=town file=Convoys
 */
class ConvoysTest extends \Test {

	public function testConvoyLeavesInItsHeaviestMonth(): void {

		$result = $this->run('
			const twelve = values => Array.from({ length: 12 }, (_, index) => values[index] ?? 0);

			emit({
				// Les dotations, au débit, se lisent négatives ; le premier mois en porte, mais moins que mars
				usage: TownConvoys.getConvoy({ opening: 0, months: twelve([-100, 0, -300, -50]) }, -1),
				grant: TownConvoys.getConvoy({ opening: 1200, months: twelve([0, 0, 0, 0, 0, 40, 0, 0, 80]) }, 1),
				closing: TownConvoys.getConvoy({ opening: 0, months: twelve([-100, 0, -300]), lastDay: -2400 }, -1),
				lighter: TownConvoys.getConvoy({ opening: 0, months: twelve([-100, 0, -300]), lastDay: -200 }, -1),
				empty: TownConvoys.getConvoy({ opening: 5000, months: twelve([]) }, 1),
				crumbs: TownConvoys.getConvoy({ opening: 0, months: twelve([.2, .2]) }, 1),
				reversed: TownConvoys.getConvoy({ opening: 0, months: twelve([0, 300]) }, -1)
			});
		');

		$this->assertEquals(['amount' => 450, 'month' => 2, 'closing' => FALSE], $result['usage'] ?? NULL, 'le convoi de l\'usure part en mars, son mois le plus lourd, avec tout son montant');
		$this->assertEquals(['amount' => 120, 'month' => 8, 'closing' => FALSE], $result['grant'] ?? NULL, 'celui de la quote-part en septembre, sans compter l\'à-nouveau');
		$this->assertEquals(['amount' => 2800, 'month' => 11, 'closing' => TRUE], $result['closing'] ?? NULL, 'quand le dernier jour d\'un exercice clos porte le plus, il part à la clôture');
		$this->assertEquals(['amount' => 600, 'month' => 2, 'closing' => FALSE], $result['lighter'] ?? NULL, 'un dernier jour plus léger que le mois le plus lourd compte dans le montant, sans changer le départ');
		$this->assertTrue(array_key_exists('empty', $result) and $result['empty'] === NULL, 'une racine sans écriture n\'a pas de convoi');
		$this->assertTrue(array_key_exists('crumbs', $result) and $result['crumbs'] === NULL, 'ni une racine sous 50 centimes');
		$this->assertTrue(array_key_exists('reversed', $result) and $result['reversed'] === NULL, 'ni une racine dont le montant va dans l\'autre sens');

	}

	public function testConvoyTravelsDuringItsMonth(): void {

		$result = $this->run('
			const month = { amount: 1, month: 2, closing: false };
			const closing = { amount: 1, month: 11, closing: true };
			const at = (convoy, share, part = 0) => TownConvoys.getProgress(convoy, share * 20, part, 20);

			emit({
				month: [at(month, 2.4), at(month, 2.5), at(month, 2.65), at(month, 2.8), at(month, 3.5)],
				during: at(month, 12, .5),
				closing: [at(closing, 11.85), at(closing, 12), at(closing, 12, .5), at(closing, 12, 1)],
				trips: [TownConvoys.getTrip(0, 10, 0), TownConvoys.getTrip(0, 10, TownConvoys.SHARE), TownConvoys.getTrip(9, 10, 1), TownConvoys.getTrip(9, 10, .3)]
			});
		');

		$round = fn(array $values) => array_map(fn($value) => round($value, 3), $values);

		$this->assertEquals([0.0, 0.0, 0.5, 1.0, 1.0], $round($result['month'] ?? []), 'un convoi part au milieu de son mois et arrive trois dixièmes de mois plus tard');
		$this->assertEquals(1, $result['during'] ?? NULL, 'la clôture ne relance pas un convoi parti dans son mois');
		$this->assertEquals([0.0, 0.0, 0.5, 1.0], $round($result['closing'] ?? []), 'celui de la clôture voyage pendant elle, avec la teinte pâle du dernier mois');
		$this->assertEquals([0.0, 1.0, 1.0, 0.0], $round($result['trips'] ?? []), 'la première pièce part avec le convoi, la dernière arrive avec lui');

	}

	public function testPiecesJumpOverTheBourgToTheBar(): void {

		$result = $this->run('
			const twelve = values => Array.from({ length: 12 }, (_, index) => values[index] ?? 0);
			const balances = {
				"455": { opening: -3000, months: twelve([]) },
				"68": { opening: 0, months: twelve([-100, 0, -2900]) },
				"747": { opening: 0, months: twelve([0, 0, 0, 0, 0, 0, 500]) }
			};

			const asked = [];
			const convoys = create(balances, {
				to: (month, sign, target) => {
					asked.push([month, sign]);
					target.set(60, 4, -58 + 9.6 * month);
				}
			});

			const sample = time => {
				convoys.update(time, 0);
				const flying = Object.fromEntries(convoys.convoys.map(({ root, mesh }) => {
					const heights = Array.from({ length: mesh.count }, (_, index) => {
						const matrix = new THREE.Matrix4();
						mesh.getMatrixAt(index, matrix);
						return new THREE.Vector3().setFromMatrixPosition(matrix).y;
					});
					return [root, { count: mesh.count, top: Math.max(0, ...heights) }];
				}));
				const labels = convoys.getLabels().map(({ root, amount, sign, position }) => ({ root, amount, sign, height: position.y }));
				const heads = Object.fromEntries(convoys.convoys.filter(({ head }) => head !== null).map(({ root, head }) => [root, head.position.y]));
				return { flying, labels, heads };
			};

			const before = sample(2.4 * 20);
			const usage = sample(2.65 * 20);
			const grant = sample(6.65 * 20);
			const after = sample(3.5 * 20);

			const roots = convoys.convoys.map(({ root, count, mesh }) => ({ root, count, color: "#" + mesh.material.color.getHexString() }));

			let disposed = 0;
			convoys.convoys.forEach(({ mesh }) => mesh.addEventListener("dispose", () => disposed++));
			convoys.dispose();

			const from = convoys.convoys.map(({ from }) => from.toArray());

			emit({ roots, before, usage, grant, after, asked: [...new Set(asked.map(pair => pair.join()))], disposed, from });
		');

		$this->assertEquals([
			['root' => '68', 'count' => 30, 'color' => '#9a9aa6'],
			['root' => '747', 'count' => 5, 'color' => '#6aa84f']
		], $result['roots'] ?? NULL, 'une pièce grise par 100 € d\'usure, une verte par 100 € de quote-part, et aucun convoi pour une autre racine');

		$this->assertEquals(0, ($result['before']['flying']['68']['count'] ?? -1) + ($result['before']['flying']['747']['count'] ?? -1), 'avant le milieu de son mois, aucune pièce ne vole');
		$this->assertEquals([], $result['before']['labels'] ?? NULL, 'ni aucune étiquette');

		$this->assertTrue(($result['usage']['flying']['68']['count'] ?? 0) > 0, 'au milieu du voyage, des pièces de l\'usure volent');
		$this->assertTrue(($result['usage']['flying']['68']['top'] ?? 0) > 16, 'en arc, au-dessus du bourg ('.round($result['usage']['flying']['68']['top'] ?? 0, 2).' m)');
		$this->assertEquals(0, $result['usage']['flying']['747']['count'] ?? -1, 'celles de la quote-part attendent leur mois');

		$label = $result['usage']['labels'][0] ?? [];
		$this->assertEquals(['root' => '68', 'amount' => 3000, 'sign' => -1], array_intersect_key($label, ['root' => 1, 'amount' => 1, 'sign' => 1]), 'l\'étiquette de l\'usure dit tout son montant, en charge');
		$this->assertEquals(8.0, round(($label['height'] ?? 0) - ($result['usage']['heads']['68'] ?? 0), 2), 'à 8 m au-dessus de la tête du convoi');

		$label = $result['grant']['labels'][0] ?? [];
		$this->assertEquals(['root' => '747', 'amount' => 500, 'sign' => 1], array_intersect_key($label, ['root' => 1, 'amount' => 1, 'sign' => 1]), 'celle de la quote-part, en juillet, en produit');
		$this->assertEquals(3.6, round(($label['height'] ?? 0) - ($result['grant']['heads']['747'] ?? 0), 2), 'à 3,6 m au-dessus de la tête du convoi');

		$this->assertEquals(0, $result['after']['flying']['68']['count'] ?? -1, 'arrivé, le convoi ne montre plus rien');
		$this->assertEquals(['2,-1', '6,1'], $result['asked'] ?? NULL, 'chaque convoi vise la barre de son mois, l\'usure en charge, la quote-part en produit');
		$this->assertEquals(2, $result['disposed'] ?? 0, 'le retrait libère ses deux maillages');
		$this->assertEquals([[-30, 1.2, -40], [-55, 1.2, 40]], $result['from'] ?? NULL, 'chaque convoi part de son lieu, à hauteur de pile');

	}

	/**
	 * Un convoi lance une pièce par pièce de la trésorerie, comme à la maquette (`trous.js`), jusqu'à ce que l'année fait
	 * passer de pièces dans la trésorerie (`TownScene.COINS_PER_YEAR`). Au-delà, il ne lance pas plus de
	 * `TownConvoys.MOST` pièces : chacune en vaut alors plusieurs, et le convoi garde tout son montant.
	 */
	public function testConvoyHasAtMostItsCeilingOfPieces(): void {

		$result = $this->run('
			const twelve = values => Array.from({ length: 12 }, (_, index) => values[index] ?? 0);
			const convoys = create({ "68": { opening: 0, months: twelve([-100000]) } }, { to() {} });
			const year = create({ "68": { opening: 0, months: twelve([-40000]) } }, { to() {} });
			emit({ most: convoys.constructor.MOST, convoys: convoys.convoys.map(({ count, amount, mesh }) => [count, amount, mesh.instanceMatrix.count]), year: year.convoys.map(({ count }) => count) });
		');

		$this->assertEquals([400], $result['year'] ?? NULL, 'quatre cents pièces de 100 €, ce qu\'une année fait passer : le convoi les lance toutes');

		$this->assertEquals([[$result['most'], 100000, $result['most']]], $result['convoys'] ?? NULL, 'mille pièces de 100 € ramenées au plafond, qui porte tout le montant');
		$this->assertTrue(($result['most'] ?? 1000) < 1000, 'le plafond est sous le millier de pièces');

	}

	/**
	 * Joue un scénario sous node avec `townConvoys.js` chargé comme le navigateur le charge, après `MapScene`, dont il
	 * lit la courbe de lissage, et rend ce qu'il émet. Le scénario dispose de `create(balances, { to })`, qui monte des
	 * convois sur la pièce de la paire du bourg, une pièce pour 100 €, la concession et l'État en départ, posés sur le
	 * plateau.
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
				const { sceneBuildModel } = await import("file://" + directory + "/base/scene/static/js/model.js");

				const load = file => readFileSync(directory + "/" + file);
				const json = file => JSON.parse(load(file).toString("utf8"));
				const bin = load("accounting/town/static/model/models.bin");
				const town = { index: json("accounting/town/static/model/models.json"), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };

				const files = ["production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "accounting/town/static/js/townConvoys.js"];
				const source = files.map(file => load(file).toString("utf8")).join("\n");
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {} }, console });
				const { TownConvoys } = vm.runInContext(source + "\n;({ TownConvoys })", context);

				const geometry = sceneBuildModel(THREE, town, "piece").parts[0].geometry;
				const material = color => new THREE.MeshToonMaterial({ color: new THREE.Color(color) });

				const create = (balances, { to }) => new TownConvoys(THREE, { geometry, material, balances, coin: 100, monthLength: 20, from: { "68": [-30, -40], "747": [-55, 40] }, to });

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve les convois');

	}

}
?>
