<?php
namespace map;

/**
 * Le choix d'une série d'un clic sur la scène (`static/js/scene.js`, `MapScene.touched()`, `following()` et `uncovering()`), éprouvé
 * sous node : là où plusieurs séries se superposent sur une planche, un clic répété les atteint l'une après l'autre, y compris quand
 * la fiche de la série choisie s'ouvre sur le point cliqué.
 *
 * Aucune écriture, aucune base ouverte.
 *
 * Lancement : dev/test package=map file=SceneSelection
 */
class SceneSelectionTest extends \Test {

	public function testFollowingCyclesThroughSeries(): void {

		$result = $this->run('
			emit({
				first: MapScene.following([12, 15, 19], null),
				second: MapScene.following([12, 15, 19], 12),
				third: MapScene.following([12, 15, 19], 15),
				loop: MapScene.following([12, 15, 19], 19),
				elsewhere: MapScene.following([12, 15, 19], 40),
				alone: MapScene.following([12], 12),
				twice: [MapScene.following([12, 12, 15], 12), MapScene.following([12, 12, 15], 15)]
			});
		');

		$this->assertEquals(12, $result['first'] ?? NULL, "sans série choisie, la première en place");
		$this->assertEquals(15, $result['second'] ?? NULL, "la série choisie cède à la suivante");
		$this->assertEquals(19, $result['third'] ?? NULL, "puis à la troisième");
		$this->assertEquals(12, $result['loop'] ?? NULL, "après la dernière, la première revient");
		$this->assertEquals(12, $result['elsewhere'] ?? NULL, "une série choisie ailleurs repart de la première");
		$this->assertEquals(12, $result['alone'] ?? NULL, "une série seule reste choisie");
		$this->assertEquals([15, 12], $result['twice'] ?? NULL, "une série qui tient l'endroit par deux portions ne se suit pas elle-même");

	}

	public function testTouchedFollowsSelectionOfTheSameBed(): void {

		// Planche 3 : les séries 12 et 15 se superposent de 0 à 6 m, la 12 tient seule de 6 à 10 m, rien au-delà.
		// Planche 4 : les mêmes séries superposées, pour un clic qui change de planche
		$result = $this->run('
			const spans = new Map([
				[3, [{ from: 0, to: 10, series: 12 }, { from: 0, to: 6, series: 15 }]],
				[4, [{ from: 0, to: 8, series: 12 }, { from: 0, to: 8, series: 15 }]]
			]);

			const touched = (selected, bed, along) => MapScene.prototype.touched.call({ spans, selected }, bed, along);

			let selected = null;
			const clicks = [];

			for(let i = 0; i < 4; i++) {
				selected = touched(selected, 3, 2);
				clicks.push(selected);
			}

			emit({
				clicks,
				single: [touched(null, 3, 8), touched({ kind: "series", id: 12, bed: 3 }, 3, 8)],
				leaving: touched({ kind: "series", id: 15, bed: 3 }, 3, 8),
				otherBed: touched({ kind: "series", id: 12, bed: 3 }, 4, 2),
				afterBed: touched({ kind: "bed", id: 3, bed: 3 }, 3, 2),
				bare: touched({ kind: "series", id: 12, bed: 3 }, 3, 11),
				unplanted: touched(null, 9, 1)
			});
		');

		$series = fn(int $id, int $bed) => ['kind' => 'series', 'id' => $id, 'bed' => $bed];
		$bed = fn(int $id) => ['kind' => 'bed', 'id' => $id, 'bed' => $id];

		$this->assertEquals([$series(12, 3), $series(15, 3), $series(12, 3), $series(15, 3)], $result['clicks'] ?? NULL, "quatre clics au même endroit alternent entre les deux séries superposées");
		$this->assertEquals([$series(12, 3), $series(12, 3)], $result['single'] ?? NULL, "là où une seule série tient, elle reste choisie au second clic");
		$this->assertEquals($series(12, 3), $result['leaving'] ?? NULL, "un clic hors de la portion de la série choisie prend la série qui tient cet endroit");
		$this->assertEquals($series(12, 4), $result['otherBed'] ?? NULL, "un clic sur une autre planche repart de sa première série");
		$this->assertEquals($series(12, 3), $result['afterBed'] ?? NULL, "après une planche choisie, la première série");
		$this->assertEquals($bed(3), $result['bare'] ?? NULL, "là où aucune série ne tient, la planche");
		$this->assertEquals($bed(9), $result['unplanted'] ?? NULL, "une planche sans série se choisit elle-même");

	}

	public function testUncoveringRaisesThePointAboveABarringSheet(): void {

		// Un canevas de 360 sur 450 posé à 100 px du haut de la fenêtre, sous une barre fixe de 36 px. Au téléphone la fiche le
		// barre de 264 px au bas de la frise ; au bureau elle tient une colonne à droite d'un canevas de 1180 px
		$result = $this->run('
			const bar = { left: 0, top: 0, right: 360, bottom: 36 };
			const canvas = { left: 0, top: 100, right: 360, bottom: 550 };
			const phone = { left: 12, top: 264, right: 348, bottom: 732 };

			const wide = { left: 0, top: 100, right: 1180, bottom: 700 };
			const column = { left: 804, top: 172, right: 1164, bottom: 560 };

			emit({
				covered: MapScene.uncovering({ x: 180, y: 400 }, canvas, phone, bar),
				justAbove: MapScene.uncovering({ x: 180, y: 250 }, canvas, phone, bar),
				clear: MapScene.uncovering({ x: 180, y: 182 }, canvas, phone, bar),
				again: MapScene.uncovering({ x: 180, y: 400 - MapScene.uncovering({ x: 180, y: 400 }, canvas, phone, bar) }, canvas, phone, bar),
				desktop: MapScene.uncovering({ x: 900, y: 300 }, wide, column, bar),
				hidden: MapScene.uncovering({ x: 180, y: 400 }, canvas, { left: 0, top: 0, right: 0, bottom: 0 }, bar),
				thin: MapScene.uncovering({ x: 180, y: 400 }, canvas, { left: 12, top: 140, right: 348, bottom: 732 }, bar)
			});
		');

		$this->assertEquals(218, $result['covered'] ?? NULL, "un point sous la fiche remonte au milieu de la bande libre, à 182 px");
		$this->assertEquals(68, $result['justAbove'] ?? NULL, "un point à moins d'un doigt du haut de la fiche remonte aussi");
		$this->assertEquals(0, $result['clear'] ?? NULL, "un point dans la bande libre ne déplace rien");
		$this->assertEquals(0, $result['again'] ?? NULL, "le point remonté ne déplace plus rien au clic suivant");
		$this->assertEquals(0, $result['desktop'] ?? NULL, "une fiche en colonne ne déplace rien, même sur le point cliqué");
		$this->assertEquals(0, $result['hidden'] ?? NULL, "une fiche cachée ne déplace rien");
		$this->assertEquals(0, $result['thin'] ?? NULL, "une bande trop mince pour y viser une planche ne déplace rien");

	}

	public function testUncoveringStartsTheBandBelowWhatHidesTheCanvasTop(): void {

		// La page est défilée : le haut du canevas est sorti de la fenêtre, à -67 px, et la fiche monte à 136 px. La barre fixe
		// de 36 px recouvre le canevas ; une barre qui défile avec la page est sortie elle aussi, et le canevas commence alors
		// au haut de la fenêtre
		$result = $this->run('
			const canvas = { left: 0, top: -67, right: 360, bottom: 383 };
			const sheet = { left: 12, top: 136, right: 348, bottom: 604 };

			const fixed = { left: 0, top: 0, right: 360, bottom: 36 };
			const scrolled = { left: 0, top: -376, right: 360, bottom: -340 };

			const raised = MapScene.uncovering({ x: 180, y: 188 }, canvas, sheet, fixed);

			emit({
				raised,
				again: MapScene.uncovering({ x: 180, y: 188 - raised }, canvas, sheet, fixed),
				window: MapScene.uncovering({ x: 180, y: 188 }, canvas, sheet, scrolled),
				thin: MapScene.uncovering({ x: 180, y: 188 }, canvas, { left: 12, top: 83, right: 348, bottom: 551 }, fixed),
				least: MapScene.uncovering({ x: 180, y: 188 }, canvas, { left: 12, top: 84, right: 348, bottom: 552 }, fixed)
			});
		');

		$this->assertEquals(102, $result['raised'] ?? NULL, "le point remonte au milieu de ce qui se voit entre la barre et la fiche, à 86 px, et non sous la barre");
		$this->assertEquals(0, $result['again'] ?? NULL, "le point remonté sous une page défilée ne déplace plus rien au clic suivant");
		$this->assertEquals(120, $result['window'] ?? NULL, "sans barre fixe, la bande part du haut de la fenêtre, et le point remonte à 68 px");
		$this->assertEquals(0, $result['thin'] ?? NULL, "47 px entre la barre et la fiche ne déplacent rien, quel que soit le canevas caché au-dessus");
		$this->assertEquals(128, $result['least'] ?? NULL, "48 px entre la barre et la fiche suffisent, le point remonte à 60 px");

	}

	/**
	 * Joue un scénario sous node avec les fichiers de la scène chargés comme le navigateur les charge, et rend ce qu'il émet.
	 */
	private function run(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(value));

			(async () => {
				const { readFileSync } = await import("node:fs");
				const vm = await import("node:vm");

				const source = ["base/scene/static/js/plan.js", "base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js"].map(file => readFileSync(directory + "/" + file, "utf8")).join("\n");
				const context = vm.createContext({ window: { addEventListener: () => {} }, document: { addEventListener: () => {}, createElement: () => ({}) }, console });
				const { MapScene } = vm.runInContext(source + "\n;({ MapScene })", context);

				'.$scenario.'
			})();
		';

		return $this->evalNode($script) ?? [];

	}

}
?>
