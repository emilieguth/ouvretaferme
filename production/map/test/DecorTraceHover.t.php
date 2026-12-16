<?php
namespace map;

/**
 * Le tracé qu'on pose suit le pointeur sans refaire toute sa ligne (`static/js/sceneDecor.js`, `MapSceneDecor.shapeTrace()`) : le
 * corps, sur les points posés, ne se refait que lorsqu'ils changent, et seul le bout, de son dernier point au pointeur, se refait à
 * chaque point de la grille. Le verdict compose les deux morceaux (`traceRefusal()`) comme `refusal()` juge la ligne entière.
 *
 * Éprouvé sous node avec les fichiers de la scène. Le volume n'y est pas monté : `build()` est remplacé par un relevé de ce qu'il
 * refait, et `contacts()` par ce que touche chaque morceau, posé par le scénario. Aucune écriture, aucune base ouverte.
 *
 * Lancement : dev/test package=map file=DecorTraceHover
 */
class DecorTraceHoverTest extends \Test {

	public function testAHoverRebuildsOnlyTheTail(): void {

		$result = $this->run('
			const tracer = trace("bande-fleurie", [{ x: 0, n: 0 }, { x: 100, n: 0 }]);

			aim(tracer, { x: 100, n: 10 });
			aim(tracer, { x: 100, n: 20 });
			aim(tracer, { x: 100, n: 30 });
			const hover = tracer.built.splice(0);

			// Un clic pose le point visé : la liste change, le corps se refait une fois au geste suivant
			tracer.tracing.points = [...tracer.tracing.points, { x: 100, n: 30 }];
			aim(tracer, { x: 110, n: 30 });
			aim(tracer, { x: 120, n: 30 });
			const plotted = tracer.built.splice(0);

			// Le pointeur revenu sur le dernier point, ou perdu, la ligne n\'a plus de bout : rien ne se refait
			const tail = tracer.tracing.tail;
			aim(tracer, null);
			const ended = { built: tracer.built.splice(0), dropped: tracer.dropped.includes(tail), kept: tracer.tracing.tail !== null };

			emit({ hover, plotted, ended, shown: tracer.told.at(-1) });
		');

		$this->assertEquals(['body', 'tail', 'tail', 'tail'], $result['hover'] ?? NULL, "trois points de la grille survolés refont trois fois le bout, une seule fois le corps");
		$this->assertEquals(['body', 'tail', 'tail'], $result['plotted'] ?? NULL, "un point posé refait le corps une fois, puis le bout seul");
		$this->assertEquals([], $result['ended']['built'] ?? NULL, "sans bout, le corps déjà monté sur les points posés ne se refait pas");
		$this->assertTrue($result['ended']['dropped'] ?? FALSE, "le bout se retire de la scène");
		$this->assertFalse($result['ended']['kept'] ?? TRUE, "le tracé ne garde plus de bout");
		$this->assertEquals('130 m', $result['shown'] ?? NULL, "la longueur dite est celle de toute la ligne");

	}

	public function testTheVerdictJoinsBodyAndTail(): void {

		$result = $this->run('
			const verdict = (body, tail, cursor = { x: 100, n: 10 }) => {
				const tracer = trace("bande-fleurie", [{ x: 0, n: 0 }, { x: 100, n: 0 }], { body, tail });
				aim(tracer, cursor);
				return [tracer.tracing.e.bad, tracer.tracing.tail.bad, tracer.painted.includes(tracer.tracing.tail)];
			};

			emit({
				clear: verdict({}, {}),
				tailElement: verdict({}, { element: true }),
				bodyBed: verdict({ bed: true }, {}),
				across: verdict({}, { islands: [2] }),
				outside: verdict({}, { islands: [1, null] }),
				// Le corps fait 900 m et le bout 200 : chaque morceau tient sous les 1 000 m d\'un tracé, la ligne entière non
				long: (() => {
					const tracer = trace("bande-fleurie", [{ x: 0, n: 0 }, { x: 900, n: 0 }], {});
					aim(tracer, { x: 900, n: 200 });
					return tracer.tracing.e.bad;
				})()
			});
		');

		$this->assertEquals([NULL, NULL, TRUE], $result['clear'] ?? FALSE, "rien ne gêne : le corps et le bout sont permis, et le bout prend la couleur de son verdict");
		$this->assertEquals(['element', 'element', TRUE], $result['tailElement'] ?? NULL, "un élément sous le bout refuse toute la ligne, bout compris");
		$this->assertEquals(['bed', 'bed', TRUE], $result['bodyBed'] ?? NULL, "une planche sous le corps refuse la ligne, le bout ne passant que sur le terrain libre");
		$this->assertEquals([NULL, NULL, TRUE], $result['across'] ?? FALSE, "le corps sur un ilot et le bout sur un autre : la ligne enjambe le pli et se pose");
		$this->assertEquals('outside', $result['outside'][0] ?? NULL, "un coin du bout hors de portée refuse la ligne");
		$this->assertEquals('long', $result['long'] ?? NULL, "la longueur se juge sur toute la ligne, pas sur chaque morceau");

	}

	public function testAPipeIsRebuiltWhole(): void {

		$result = $this->run('
			const tracer = trace("tuyau", [{ x: 0, n: 0 }, { x: 100, n: 0 }]);

			aim(tracer, { x: 100, n: 10 });
			aim(tracer, { x: 100, n: 20 });

			emit({ built: tracer.built, tail: tracer.tracing.tail !== null });
		');

		$this->assertEquals(['body', 'body'], $result['built'] ?? NULL, "un tuyau se refait entier à chaque point : sa pastille se pose au milieu de toute sa ligne");
		$this->assertFalse($result['tail'] ?? TRUE, "un tuyau n'a pas de bout");

	}

	public function testAFreehandStrokeFeedsTheBodyByChunks(): void {

		$result = $this->run('
			const tracer = trace("bande-fleurie", []);
			const step = MapSceneDecor.FREEHAND_BODY;

			tracer.tracing.freehand = { line: [] };

			const draw = count => {
				for(let i = 0; i < count; i++) {
					tracer.tracing.freehand.line.push({ x: tracer.tracing.freehand.line.length, n: 0 });
					tracer.shapeTrace();
				}
				return tracer.built.splice(0);
			};

			// Avant le premier paquet versé, la ligne se refait entière dès son second point ; ensuite, le corps ne se refait qu\'une
			// fois par paquet
			const start = draw(step - 1);
			const first = draw(1);
			const between = draw(step - 1);
			const second = draw(1);

			emit({ step, start: start.filter(part => part === "body").length, first, between, second });
		');

		$step = $result['step'] ?? 0;

		$this->assertEquals($step - 2, $result['start'] ?? NULL, "avant le premier paquet, chaque mètre refait la ligne entière, encore courte, à partir de son second point");
		$this->assertEquals(['body'], $result['first'] ?? NULL, "le premier paquet versé monte le corps, sans bout au point qui le ferme");
		$this->assertEquals(array_fill(0, $step - 1, 'tail'), $result['between'] ?? NULL, "entre deux paquets, seul le bout se refait");
		$this->assertEquals(['body'], $result['second'] ?? NULL, "le paquet suivant refait le corps une fois");

	}

	/**
	 * Joue un scénario sous node avec les fichiers de la scène, et rend ce qu'il émet. `trace()` met en main un tracé du kit sur
	 * des points posés, dans une pose sans volume : `built` relève chaque morceau refait, `dropped` chaque morceau retiré,
	 * `painted` chaque morceau mis à la couleur de son verdict, `told` chaque mot dit. `contacts` donne ce que touche le corps
	 * (`body`) et le bout (`tail`) : un seul ilot, ni planche ni élément, par défaut.
	 */
	private function run(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(value));

			const { readFileSync } = require("node:fs");
			const vm = require("node:vm");

			const page = { window: { removeEventListener: () => {} }, document: { addEventListener: () => {} }, console, getComputedStyle: () => ({ marginTop: "0px" }), setTimeout: () => 0, clearTimeout };
			const source = ["base/scene/static/js/plan.js", "base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "production/map/static/js/sceneLayer.js", "production/map/static/js/sceneDecor.js"].map(file => readFileSync(directory + "/" + file, "utf8")).join("\n");
			const { MapSceneDecor } = vm.runInContext(source + "\n;({ MapSceneDecor })", vm.createContext(page));

			const trace = (kit, points, contacts = {}) => {

				const e = MapSceneDecor.element(kit, { x: 0, n: 0 });
				const touched = part => ({ islands: new Set(part.islands ?? [1]), bed: part.bed ?? false, element: part.element ?? false });

				const tracer = Object.assign(Object.create(MapSceneDecor.prototype), {
					active: true,
					elements: [],
					tracePoints: 1000,
					sheet: { dataset: { length: "{value} m" } },
					built: [],
					dropped: [],
					painted: [],
					told: [],
					tracing: { e, points, kept: 0, cursor: null, before: null, reversed: false, freehand: null, strokes: [], shaped: null, verdict: null, contacts: null, tail: null },
					build(part) {
						const body = (part === this.tracing.e);
						this.built.push(body ? "body" : "tail");
						Object.assign(part, { root: {}, pad: { visible: false }, path: part.trace });
						part.bad = null;
					},
					drop(part) {
						this.dropped.push(part);
					},
					contacts(part) {
						return touched((part === this.tracing.e) ? (contacts.body ?? {}) : (contacts.tail ?? {}));
					},
					paintRefusal(part) {
						this.painted.push(part);
					},
					beyondLimit: () => false,
					startRefusal: () => null,
					tell(part, text) {
						this.told.push(text);
					},
					refusalText: (part, bad = part.bad) => bad,
					hush: () => {},
					refresh: () => {}
				});

				return tracer;

			};

			const aim = (tracer, p) => {
				tracer.tracing.cursor = p;
				tracer.shapeTrace();
			};

			'.$scenario.'
		';

		return $this->evalNode($script) ?? [];

	}

}
