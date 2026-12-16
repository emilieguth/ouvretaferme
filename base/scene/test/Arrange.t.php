<?php
namespace scene;

/**
 * Le rangement des planches sans tracé (`ScenePlanGeometry.arrange()`, `static/js/plan.js`), éprouvé sous node tel que le
 * navigateur charge le fichier, sur des plans écrits par le test en mètres autour d'un même centre. Les jardins sans tracé
 * d'une zone en partagent le contour : leurs planches se posent l'une après l'autre, jamais au même endroit.
 *
 * Aucune écriture, aucune base ouverte.
 *
 * Lancement : dev/test package=scene file=Arrange
 */
class ArrangeTest extends \Test {

	public function testUndrawnGardensOfAZoneDoNotOverlap(): void {

		$result = $this->run('
			const g = geometry(
				[zone(1, [[0, 0], [100, 0], [100, 60], [0, 60]])],
				[garden(10, 1, "Serre 10"), garden(2, 1, "Serre 2"), garden(1, 1, "Serre 1")],
				[...beds(10, 5), ...beds(2, 5), ...beds(1, 5)]
			);
			const rectangle = g.plots.get(1).rectangle;
			const across = bed => ScenePlanGeometry.dot(ScenePlanGeometry.sub(bed.origin, rectangle.origin), rectangle.w);
			const of = plot => g.beds.filter(bed => bed.plot === plot);
			emit({
				beds: g.beds.length,
				overlaps: overlaps(g, g.beds),
				outside: g.beds.filter(bed => inside(g, bed, g.zones.get(1)) === false).length,
				order: [1, 2, 10].map(plot => Math.min(...of(plot).map(across))),
				gap: Math.min(...of(2).map(across)) - Math.max(...of(1).map(bed => across(bed) + bed.width))
			});
		');

		$this->assertEquals(15, $result['beds'] ?? NULL, 'les planches des trois abris sont toutes posées');
		$this->assertEquals(0, $result['overlaps'] ?? NULL, 'trois abris sans tracé d\'une même zone ne posent aucune planche sur une autre');
		$this->assertEquals(0, $result['outside'] ?? NULL, 'les trois abris tiennent dans leur zone');

		$order = $result['order'] ?? [0, 0, 0];
		$this->assertTrue($order[0] < $order[1] and $order[1] < $order[2], 'les abris se suivent par nom, Serre 2 avant Serre 10');
		$this->assertTrue(($result['gap'] ?? 0) >= 2 - 1e-6, 'deux abris voisins laissent entre eux le passage de GARDEN_GAP');

	}

	public function testFirstGardenKeepsTheCornerOfItsZone(): void {

		// Une zone en trapèze : le coin de son rectangle n'est pas dans la zone, et le premier abri y reste quand même
		$result = $this->run('
			const g = geometry(
				[zone(1, [[0, 0], [100, 0], [100, 60], [30, 60]])],
				[garden(1, 1, "A"), garden(2, 1, "B")],
				[...beds(1, 5), ...beds(2, 5)]
			);
			const first = g.beds.find(bed => bed.plot === 1);
			emit({ distance: ScenePlanGeometry.length(ScenePlanGeometry.sub(first.origin, g.plots.get(1).rectangle.origin)) });
		');

		$this->assertTrue(($result['distance'] ?? 1) < 1e-9, 'le premier abri sans tracé garde le coin du rectangle de sa zone, comme avant');

	}

	public function testGardensFollowTheOutlineOfTheirZone(): void {

		$result = $this->run('
			const plots = ["A", "B", "C", "D", "E", "F", "G", "H"].map((name, i) => garden(i + 1, 1, name));
			const g = geometry(
				[zone(1, [[0, 0], [120, 0], [120, 50], [40, 50]])],
				plots,
				plots.flatMap(plot => beds(plot.id, 5))
			);
			const following = g.beds.filter(bed => bed.plot !== 1);
			emit({
				beds: following.length,
				outside: following.filter(bed => inside(g, bed, g.zones.get(1)) === false).length,
				overlaps: overlaps(g, g.beds)
			});
		');

		$this->assertEquals(35, $result['beds'] ?? NULL, 'les sept abris qui suivent le premier sont posés');
		$this->assertEquals(0, $result['outside'] ?? NULL, 'aucun abri qui suit le premier ne tombe dans un coin du rectangle hors de la zone');
		$this->assertEquals(0, $result['overlaps'] ?? NULL, 'aucun abri ne se pose sur un autre');

	}

	public function testCrowdedZoneKeepsItsFormerArrangement(): void {

		// Cinq abris dans une zone qui n'en tient que quatre, deux par rang sur deux rangs : chacun reste dans son coin comme avant
		$result = $this->run('
			const zones = [zone(1, [[0, 0], [50, 0], [50, 15], [0, 15]])];
			const plots = ["A", "B", "C", "D", "E"].map((name, i) => garden(i + 1, 1, name));
			const g = geometry(zones, plots, plots.flatMap(plot => beds(plot.id, 5)));
			const key = (geometry, plot) => geometry.beds.filter(bed => bed.plot === plot).map(bed => [bed.origin.x, bed.origin.n, bed.length, bed.width].map(v => v.toFixed(9)).join()).join(";");
			emit({
				beds: g.beds.length,
				moved: plots.filter(plot => key(g, plot.id) !== key(geometry(zones, [plot], beds(plot.id, 5)), plot.id)).map(plot => plot.name)
			});
		');

		$this->assertEquals(25, $result['beds'] ?? NULL, 'une zone trop petite garde toutes les planches de ses abris');
		$this->assertEquals([], $result['moved'] ?? NULL, 'dans une zone où tous les abris ne tiennent pas, chacun garde la place qu\'il aurait seul, au coin de la zone');

	}

	public function testGardenWiderThanItsZoneKeepsItsFormerArrangement(): void {

		// Un abri plus large que la zone trouve sa place au bord, puis ses rangs passent le bout du rectangle : la zone ne tient pas
		$result = $this->run('
			const zones = [zone(1, [[0, 0], [30, 0], [30, 6], [0, 6]])];
			const short = (plot, count) => beds(plot, count).map(bed => ({ ...bed, length: 5 }));
			const plots = [garden(1, 1, "A"), garden(2, 1, "B")];
			const g = geometry(zones, plots, [...short(1, 2), ...short(2, 20)]);
			const key = (geometry, plot) => geometry.beds.filter(bed => bed.plot === plot).map(bed => [bed.origin.x, bed.origin.n].map(v => v.toFixed(9)).join()).join(";");
			emit({ same: key(g, 2) === key(geometry(zones, [plots[1]], short(2, 20)), 2) });
		');

		$this->assertTrue($result['same'] ?? FALSE, 'un abri dont les rangs passent le bout de sa zone garde la place qu\'il aurait seul');

	}

	public function testZoneThatHoldsItsGardensIsArranged(): void {

		// La même zone, un abri de moins : les quatre tiennent et se rangent
		$result = $this->run('
			const plots = ["A", "B", "C", "D"].map((name, i) => garden(i + 1, 1, name));
			const g = geometry([zone(1, [[0, 0], [50, 0], [50, 15], [0, 15]])], plots, plots.flatMap(plot => beds(plot.id, 5)));
			emit({ beds: g.beds.length, overlaps: overlaps(g, g.beds), outside: g.beds.filter(bed => inside(g, bed, g.zones.get(1)) === false).length });
		');

		$this->assertEquals(20, $result['beds'] ?? NULL, 'les quatre abris posent leurs planches');
		$this->assertEquals(0, $result['overlaps'] ?? NULL, 'quatre abris qui tiennent dans leur zone ne se posent pas les uns sur les autres');
		$this->assertEquals(0, $result['outside'] ?? NULL, 'quatre abris qui tiennent restent dans leur zone');

	}

	public function testGardenAloneKeepsTheStepOfItsRows(): void {

		// Des planches de longueurs différentes sur plusieurs rangs : le pas reste celui de chaque planche, comme avant le partage
		$result = $this->run('
			const lengths = [30, 10, 30, 10, 30, 10];
			const g = geometry(
				[zone(1, [[0, 0], [60, 0], [60, 2], [0, 2]])],
				[garden(1, 1, "A")],
				lengths.map((length, i) => ({ ...beds(1, 1)[0], id: 100 + i, name: String(i + 1), length }))
			);
			const rectangle = g.plots.get(1).rectangle;
			const along = bed => ScenePlanGeometry.dot(ScenePlanGeometry.sub(bed.origin, rectangle.origin), rectangle.u);
			emit({ offsets: g.beds.map(along).map(v => Math.round(v * 1000) / 1000) });
		');

		$this->assertEquals([0, 11, 62, 33, 124, 55], $result['offsets'] ?? NULL, 'un jardin seul dans sa zone place chaque rang au pas de sa planche, sa longueur plus un mètre, comme avant le partage des rangs');

	}

	public function testGardenAvoidsANotchOfItsZone(): void {

		// Une échancrure de 4 m entre dans la zone par son petit côté, entre les coins de tout bloc qui la chevauche
		$result = $this->run('
			const g = geometry(
				[zone(1, [[0, 0], [60, 0], [60, 30], [0, 30], [0, 18], [25, 18], [25, 14], [0, 14]])],
				[garden(1, 1, "A"), garden(2, 1, "B")],
				[...beds(1, 2), ...beds(2, 10)]
			);
			const following = g.beds.filter(bed => bed.plot === 2);
			emit({ beds: following.length, outside: following.filter(bed => inside(g, bed, g.zones.get(1)) === false).length });
		');

		$this->assertEquals(10, $result['beds'] ?? NULL, 'l\'abri qui suit pose ses dix planches');
		$this->assertEquals(0, $result['outside'] ?? NULL, 'aucune planche de l\'abri qui suit ne tombe dans l\'échancrure de la zone');

	}

	public function testDrawnGardenKeepsItsOwnRows(): void {

		$result = $this->run('
			const zones = [zone(1, [[0, 0], [100, 0], [100, 60], [0, 60]])];
			const drawn = garden(5, 1, "A", [[50, 10], [90, 10], [90, 40], [50, 40]]);
			const alone = geometry(zones, [drawn], beds(5, 8));
			const beside = geometry(zones, [garden(1, 1, "0"), drawn, garden(2, 1, "1")], [...beds(1, 5), ...beds(5, 8), ...beds(2, 5)]);
			const key = g => g.beds.filter(bed => bed.plot === 5).map(bed => [bed.origin.x, bed.origin.n, bed.length, bed.width].map(v => v.toFixed(9)).join()).join(";");
			emit({ same: key(alone) === key(beside), count: beside.beds.filter(bed => bed.plot === 5).length });
		');

		$this->assertEquals(8, $result['count'] ?? NULL, 'le jardin tracé pose ses huit planches');
		$this->assertTrue($result['same'] ?? FALSE, 'un jardin tracé range ses planches sans tracé dans son contour, que la zone ait d\'autres jardins ou non');

	}

	private function run(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(value));

			const { readFileSync } = require("node:fs");
			const vm = require("node:vm");

			const source = readFileSync(directory + "/base/scene/static/js/plan.js", "utf8");
			const { ScenePlanGeometry } = vm.runInContext(source + "\n;({ ScenePlanGeometry })", vm.createContext({ window: {}, document: { addEventListener: () => {} }, console }));

			// Un point du plan donné en mètres, à l\'est et au nord du centre, en longitude et latitude
			const kx = 111320 * Math.cos(45 * Math.PI / 180);
			const at = ([x, n]) => [3 + x / kx, 45 + n / 110540];
			const ring = points => [...points, points[0]].map(at);

			const zone = (id, points) => ({ id, coordinates: ring(points) });
			const garden = (id, zone, name, points = null) => ({ id, zone, name, mode: "greenhouse", area: 100, zoneFill: false, decorGreenhouse: null, coordinates: (points === null) ? null : ring(points) });
			const beds = (plot, count) => Array.from({ length: count }, (_, i) => ({ id: plot * 100 + i, plot, name: String(i + 1), width: 80, length: 20, alleyWidth: null, plotFill: false, zoneFill: false }));
			const geometry = (zones, plots, beds) => new ScenePlanGeometry({ center: [3, 45], zones, plots, beds, bedsDrawn: [] });

			const inside = (g, bed, points) => g.corners(bed).every(corner => ScenePlanGeometry.inside(corner, points));

			// Deux rectangles se recouvrent quand aucun de leurs côtés ne les sépare
			const overlap = (g, r, s) => {
				const [p, q] = [g.corners(r), g.corners(s)];
				return [r.w, r.u, s.w, s.u].every(axis => {
					const [a, b] = [p, q].map(points => points.map(point => ScenePlanGeometry.dot(point, axis)));
					return Math.max(...a) > Math.min(...b) + 1e-6 && Math.max(...b) > Math.min(...a) + 1e-6;
				});
			};
			const overlaps = (g, beds) => beds.reduce((sum, bed, i) => sum + beds.slice(i + 1).filter(other => overlap(g, bed, other)).length, 0);

			'.$scenario.'
		';

		return NodeTest::run($this, $script, 'ce test éprouve la scène');

	}

}
?>
