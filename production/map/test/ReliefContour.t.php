<?php
namespace map;

/**
 * Les courbes de niveau et le bord du relief (`static/js/scene.js`, `MapSceneRelief`), éprouvés sous node tels que le
 * navigateur charge le fichier : aucune courbe sur une altitude que l'IGN n'a pas mesurée, hors des tuiles reçues comme au-delà
 * de la grille, des courbes qui s'effacent avant cette limite, et un sol qui rejoint le plat au-delà de la grille sans marche.
 *
 * Le relief se monte par son constructeur, sur huit tuiles de l'IGN écrites dans le scénario, une pente régulière : la tuile du
 * milieu manque, et le milieu de la grille tombe hors des tuiles reçues. Aucune écriture, aucune base ouverte.
 *
 * Lancement : dev/test package=map file=ReliefContour
 */
class ReliefContourTest extends \Test {

	public function testNoContourWhereTheAltitudeIsNotMeasured(): void {

		$result = $this->run();

		$this->assertTrue(($result['measured'] ?? 0) > 0 and ($result['unmeasured'] ?? 0) > 0, 'la grille porte des points mesurés et des points hors des tuiles : le scénario éprouve bien les deux');
		$this->assertEquals(0, $result['unmeasuredWeighted'] ?? -1, 'aucune courbe sur un point de la grille hors des tuiles');
		$this->assertEquals(0, $result['beyondWeighted'] ?? -1, 'aucune courbe au-delà de la grille');
		$this->assertEquals(0, $result['borderWeighted'] ?? -1, 'aucune courbe sur le bord de la grille, au-delà duquel le sol quitte la mesure pour rejoindre le plat');
		$this->assertEquals(0, $result['neighbourWeighted'] ?? -1, 'aucune courbe sur les huit voisins d\'un point hors des tuiles, que smoothen() mêle aussi');
		$this->assertEquals(1, $result['inner'] ?? 0, 'des courbes pleines loin de toute limite');

	}

	public function testTheContoursFadeBeforeTheLimit(): void {

		$result = $this->run();

		foreach(['fromBorder' => 'depuis le bord de la grille', 'fromHoleEast' => 'vers l\'est depuis le trou', 'fromHoleWest' => 'vers l\'ouest depuis le trou'] as $ramp => $label) {

			$fade = $result[$ramp] ?? [];

			$this->assertTrue(count($fade) > 5, 'la rampe se lit en plusieurs points, '.$label);
			$this->assertEquals(0, $fade[0] ?? -1, 'nulle sur la limite, '.$label);
			$this->assertEquals(1, $fade[count($fade) - 1] ?? 0, 'pleine passée la rampe, '.$label);

			$rising = TRUE;

			for($i = 1; $i < count($fade); $i++) {
				if($fade[$i] < $fade[$i - 1]) {
					$rising = FALSE;
				}
			}

			$this->assertTrue($rising, 'le poids monte sans à-coup vers l\'intérieur, '.$label.' : '.implode(', ', $fade));
			$this->assertTrue(count(array_filter($fade, fn(float $weight) => $weight > 0 and $weight < 1)) >= 3, 'des courbes à demi effacées le long de la rampe, '.$label);

		}

		// Trois pas en diagonale du coin du trou, soit 12 √2 = 16,97 m : la rampe, qui part d'un pas en diagonale (5,66 m) et dure
		// CONTOUR_FADE = 40 m, en est à 28 % de sa course, et son poids à 0,195. Une distance qui compterait la diagonale pour un
		// pas droit tomberait à 12 m et à 0,07
		$this->assertTrue(abs(($result['diagonal'] ?? 0) - 0.195) < 0.005, 'en diagonale du coin sud-ouest du trou, à 17 m de lui, une courbe à demi effacée : '.($result['diagonal'] ?? 'absent'));

	}

	public function testTheGroundMeetsTheFlatBeyondTheGrid(): void {

		$result = $this->run();

		$this->assertTrue(($result['edgeStep'] ?? 1) < 1e-3, 'aucune marche au bord de la grille : '.($result['edgeStep'] ?? 'absent'));
		$this->assertTrue(($result['flatGap'] ?? 1) < 1e-6, 'le sol a rejoint le plat à FLAT mètres du bord');
		$this->assertTrue(($result['flatSpread'] ?? 1) < 1e-6, 'le plat est le même tout autour de la grille, sans arête tirée de chaque point du bord');
		$this->assertTrue(($result['edgeSpread'] ?? 0) > 1, 'le bord de la grille n\'est pas plat : le scénario éprouve bien le raccord');

	}

	public function testTheBuiltReliefStillCarvesWater(): void {

		$result = $this->run();

		$this->assertEquals([], $result['shadowed'] ?? ['absent'], 'aucune propriété du relief ne masque une méthode de sa classe');
		$this->assertEquals('', $result['carveError'] ?? 'absent', 'une étendue d\'eau se creuse dans le relief monté par son constructeur');
		$this->assertTrue(($result['carved'] ?? 0) > 0, 'le sol est plus bas sous l\'étendue d\'eau');
		$this->assertTrue(($result['restored'] ?? 1) < 1e-9, 'l\'étendue retirée, le sol reprend ses hauteurs');

	}

	private function run(): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(value));

			const { readFileSync } = require("node:fs");
			const vm = require("node:vm");

			const document = { addEventListener: () => {}, createElement: () => ({ getContext: () => new Proxy({}, { get: () => () => ({}) }) }) };
			const source = ["base/scene/static/js/plan.js", "base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js"].map(file => readFileSync(directory + "/" + file, "utf8")).join("\n");
			const { MapSceneRelief } = vm.runInContext(source + "\n;({ MapSceneRelief })", vm.createContext({ window: {}, document, console, atob }));

			// Trois tuiles sur trois de 64 points sur 64, un point de l\'IGN par pas de la grille de 760 m sur 760 m : la tuile du
			// milieu manque, et les points de la grille de 252 m à 508 m vers l\'est et vers le nord à la fois sont hors des tuiles. Le
			// trou est à l\'est de certains points et à l\'ouest d\'autres. Une pente régulière, en décimètres
			const size = 64;
			const tile = (x, y) => {

				const decimeters = new Int16Array(size * size);

				for(let j = 0; j < size; j++) {
					for(let i = 0; i < size; i++) {
						const ii = x * size + i;
						const jj = y * size + j;
						decimeters[j * size + i] = Math.round((100 + .3 * ii + .2 * jj + Math.sin(ii / 5) * 2) * 10);
					}
				}

				return { x, y, altitudes: Buffer.from(decimeters.buffer).toString("base64") };

			};

			const relief = { size, divisions: { lat: 1, lng: 1 }, tiles: [[0, 0], [1, 0], [2, 0], [0, 1], [2, 1], [0, 2], [1, 2], [2, 2]].map(([x, y]) => tile(x, y)) };

			const step = MapSceneRelief.STEP;
			const island = { reach: [{ x: 0, n: 0 }, { x: 760, n: 760 }], offset: { x: 0, n: 0 }, plateau: [{ x: 40, n: 40 }, { x: 80, n: 80 }] };
			const geometry = {
				land: { islands: [island], moved: island => island.reach },
				unproject: p => [p.x / step + .5, p.n / step + .5],
				zones: new Map([[1, [{ x: 50, n: 50 }, { x: 60, n: 60 }]]])
			};

			const built = MapSceneRelief.build(relief, geometry);

			// Le point (i, j) de la grille lit les quatre points de l\'IGN de (i, j) à (i + 1, j + 1)
			const hole = index => index + 1 >= size && index < 2 * size;
			const measured = (i, j) => (hole(i) && hole(j)) === false;

			let counts = { measured: 0, unmeasured: 0, unmeasuredWeighted: 0, borderWeighted: 0, neighbourWeighted: 0 };

			for(let j = 0; j < built.nn; j++) {
				for(let i = 0; i < built.nx; i++) {

					const weight = built.weight(built.x0 + i * step, built.n0 + j * step);

					if(measured(i, j)) {
						counts.measured++;
					} else {
						counts.unmeasured++;
						counts.unmeasuredWeighted += (weight > 0) ? 1 : 0;
					}

					if(i === 0 || j === 0 || i === built.nx - 1 || j === built.nn - 1) {
						counts.borderWeighted += (weight > 0) ? 1 : 0;
					}

					const neighbour = [-1, 0, 1].some(di => [-1, 0, 1].some(dj => measured(i + di, j + dj) === false));

					if(measured(i, j) && neighbour) {
						counts.neighbourWeighted += (weight > 0) ? 1 : 0;
					}

				}
			}

			let beyondWeighted = 0;

			for(const [x, n] of [[-1, 100], [-50, 100], [100, -1], [100, 800], [800, 100], [-10, -10], [770, 770]]) {
				beyondWeighted += (built.weight(x, n) > 0) ? 1 : 0;
			}

			// Vers l\'intérieur, depuis le bord ouest de la grille, puis de part et d\'autre du trou
			const ramp = (from, direction, n) => {

				const values = [];

				for(let d = 0; d <= step * Math.SQRT2 + MapSceneRelief.CONTOUR_FADE + 8; d += 4) {
					values.push(Math.round(built.weight(from + direction * d, n) * 1000) / 1000);
				}

				return values;

			};

			const shadowed = [];
			const raw = built.heights.slice();
			let carveError = "";
			let carved = 0;
			let restored = 1;

			for(const key of Object.keys(built)) {
				if(typeof MapSceneRelief.prototype[key] === "function") {
					shadowed.push(key);
				}
			}

			try {

				const rectangle = { origin: { x: 100, n: 100 }, u: { x: 1, n: 0 }, w: { x: 0, n: 1 }, length: 12, width: 8 };

				built.carve("mare", rectangle);
				carved = Math.max(...raw.map((height, k) => height - built.heights[k]));

				built.carve("mare", null);
				restored = Math.max(...raw.map((height, k) => Math.abs(height - built.heights[k])));

			} catch(error) {
				carveError = error.message;
			}

			const edgeStep = Math.max(...[20, 100, 180].map(n => Math.abs(built.altitude(-.0001, n) - built.altitude(0, n))));
			const far = [[-MapSceneRelief.FLAT, 20], [-MapSceneRelief.FLAT, 740], [100, -MapSceneRelief.FLAT], [100, 760 + MapSceneRelief.FLAT], [-MapSceneRelief.FLAT * 2, -MapSceneRelief.FLAT * 2]].map(([x, n]) => built.altitude(x, n));
			const edge = [20, 60, 100, 140, 180].map(n => built.altitude(0, n));

			emit({
				...counts,
				beyondWeighted,
				inner: built.weight(100, 100),
				fromBorder: ramp(0, 1, 100),
				fromHoleEast: ramp(508, 1, 380),
				fromHoleWest: ramp(252, -1, 380),
				diagonal: built.weight(240, 240),
				shadowed,
				carveError,
				carved,
				restored,
				edgeStep,
				flatGap: Math.max(...far.map(altitude => Math.abs(altitude - built.plain))),
				flatSpread: Math.max(...far) - Math.min(...far),
				edgeSpread: Math.max(...edge) - Math.min(...edge)
			});
		';

		return $this->evalNode($script) ?? [];

	}

}
?>
