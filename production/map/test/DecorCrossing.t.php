<?php
namespace map;

/**
 * Un tracé passe d'un ilot à l'autre d'un seul geste (`static/js/sceneDecor.js`) : chacun de ses points s'enregistre ôté du
 * décalage de son ilot et se relit avec lui (`MapSceneDecor.coordinates()`, `ScenePlanGeometry.project`), et ce qu'il enjambe
 * de l'écart que la scène a resserré pèse dans le plafond du décor comme le serveur le mesure (`MapSceneDecor.traceLength()`,
 * `DecorLib::getTraceCost()`).
 *
 * Aucune écriture, aucune base ouverte : deux parcelles de 100 m de côté, à 400 m l'une de l'autre, écrites dans le scénario.
 *
 * Lancement : dev/test package=map file=DecorCrossing
 */
class DecorCrossingTest extends \Test {

	/**
	 * Une clôture enregistrée d'une parcelle à l'autre, relue dans une saison où celle de l'est n'existe pas encore et où une
	 * troisième, plus loin, fait un autre ilot : le bout de l'est se projette avec son décalage (`fence`, `stored`, `season`).
	 */
	private const ADRIFT = '
		const stored = [center, [center[0] + 500 / kx, center[1]]];
		const season = new ScenePlanGeometry({ ...plan, zones: [plan.zones[0], { id: 3, coordinates: square(900, 0, 50) }] });

		const touched = { islands: new Set([season.land.islands[0]]), bed: false, element: false };
		Object.assign(decor, { geometry: season, tracePoints: 1000, layers: { typeOf: () => null }, elements: [], removals: [], onBed: () => false, contacts: () => touched, tracing: null });

		const fence = { ...MapSceneDecor.element("cloture", { x: 0, n: 0 }), thick: .6 };
		decor.layStored(fence, stored);
		fence.path = fence.trace;
	';

	public function testACrossingTraceIsReadWhereItWasDrawn(): void {

		$result = $this->run('
			const [west, east] = [1, 2].map(id => land.islands.find(island => island.zones[0].id === id));
			const line = crossing(west, east);
			const read = line.map(p => geometry.project(decor.coordinates(p)));
			const away = Math.max(...line.map((p, i) => Math.hypot(p.x - read[i].x, p.n - read[i].n)));

			// Le bout du tracé, au centre de la parcelle de l\'est dans la scène, s\'enregistre au centre réel de cette parcelle
			const [lng, lat] = decor.coordinates(line.at(-1));
			const end = Math.hypot((lng - center[0]) * kx - 500, (lat - center[1]) * ky);

			emit({
				islands: land.islands.length,
				squeezed: Math.hypot(east.offset.x - west.offset.x, east.offset.n - west.offset.n),
				sides: [decor.islandOf(line[0]) === west, decor.islandOf(line.at(-1)) === east],
				away,
				end
			});
		');

		$this->assertEquals(2, $result['islands'] ?? NULL, "les deux parcelles font deux ilots");
		$this->assertTrue(($result['squeezed'] ?? 0) > 100, "la scène resserre l'écart entre eux : ".($result['squeezed'] ?? 'rien')." m");
		$this->assertEquals([TRUE, TRUE], $result['sides'] ?? NULL, "le tracé part d'un ilot et finit sur l'autre");
		$this->assertTrue(($result['away'] ?? 1) < .01, "chaque point se relit où il a été posé, à moins d'un centimètre : ".($result['away'] ?? 'rien')." m");
		$this->assertTrue(($result['end'] ?? 1) < .01, "le bout s'enregistre au centre réel de la parcelle de l'est, et non à la place qu'il aurait sur l'ilot de l'ouest : écart de ".($result['end'] ?? 'rien')." m");

	}

	public function testACrossingTraceWeighsItsRealLength(): void {

		$limit = new \ReflectionMethod(SceneUi::class, 'getDecorTraceLimit')->invoke(NULL);

		$result = $this->run('
			const traceLimit = '.json_encode($limit).';
			const [west, east] = [1, 2].map(id => land.islands.find(island => island.zones[0].id === id));
			const line = crossing(west, east);

			Object.assign(decor, { traceLimit, layers: { typeOf: () => null }, elements: [], removals: [] });

			const fence = { ...MapSceneDecor.element("cloture", { x: 0, n: 0 }), thick: .6 };
			MapSceneDecor.prototype.lay.call(decor, fence, line);

			const shown = MapSceneDecor.lengthOf(fence.trace);
			const real = decor.traceLength(fence, fence.trace);

			// Le plafond posé entre la longueur affichée et la longueur réelle : seule la seconde le passe
			decor.traceLimit = { ...traceLimit, length: decor.cost(fence) - (real - shown) / 2 };

			emit({
				shown,
				real,
				cost: decor.cost(fence),
				coordinates: fence.trace.map(q => decor.coordinates(ScenePlanGeometry.add(fence.p, q))),
				beyond: decor.beyondLimit(fence)
			});
		');

		$eDecor = new Decor([
			'kit' => 'cloture',
			'trace' => $result['coordinates'] ?? [],
			'width' => NULL,
			'model' => NULL,
			'hedge' => FALSE,
			'layer' => new DecorLayer(),
			'zone' => new Zone(),
			'plot' => new Plot()
		]);

		$server = new \ReflectionMethod(DecorLib::class, 'getTraceCost')->invoke(NULL, $eDecor);

		$this->assertTrue(($result['real'] ?? 0) > ($result['shown'] ?? 0) + 100, "le segment du pli compte l'écart réel : ".($result['real'] ?? 'rien')." m contre ".($result['shown'] ?? 'rien')." m à l'écran");
		$this->assertTrue(abs(($result['cost'] ?? 0) - $server) < .5, "la scène pèse la clôture comme le serveur : ".($result['cost'] ?? 'rien')." contre ".$server);
		$this->assertTrue($result['beyond'] ?? FALSE, "un plafond que la longueur affichée tiendrait refuse la longueur réelle");

	}

	public function testAClickedTraceWeighsItsRealLengthFromItsBody(): void {

		$limit = new \ReflectionMethod(SceneUi::class, 'getDecorTraceLimit')->invoke(NULL);

		$result = $this->run('
			const traceLimit = '.json_encode($limit).';
			const [west, east] = [1, 2].map(id => land.islands.find(island => island.zones[0].id === id));
			const line = crossing(east, west);

			// Le corps posé au clic sur l\'ilot de l\'est, le bout survolé sur celui de l\'ouest, comme `shapeTrace()` les monte
			const fence = { ...MapSceneDecor.element("cloture", { x: 0, n: 0 }), thick: .6 };
			const touched = { islands: new Set([east]), bed: false, element: false };

			Object.assign(decor, { traceLimit, tracePoints: 1000, layers: { typeOf: () => null }, elements: [], removals: [], contacts: () => touched });
			MapSceneDecor.prototype.lay.call(decor, fence, line.slice(0, 5));
			decor.tracing = { e: fence, freehand: null, contacts: touched };

			const shown = MapSceneDecor.lengthOf(line);
			const real = decor.traceLength({ p: { x: 0, n: 0 } }, line);

			decor.traceLimit = { ...traceLimit, length: (shown + real) / 2 };

			emit({
				shown,
				real,
				verdict: decor.traceRefusal(fence, {}, line)
			});
		');

		$this->assertTrue(($result['real'] ?? 0) > ($result['shown'] ?? 0) + 100, "la ligne survolée enjambe l'écart resserré : ".($result['real'] ?? 'rien')." m contre ".($result['shown'] ?? 'rien')." m à l'écran");
		$this->assertEquals('limit', $result['verdict'] ?? NULL, "le survol pèse toute la ligne depuis la place du corps, et un plafond que la longueur affichée tiendrait la refuse");

	}

	public function testATraceBeyondEveryReachWeighsWhereItIsRead(): void {

		$result = $this->run('
			// Treize parcelles rondes à l\'ouest font un troisième ilot, qui resserre celui des deux carrés
			const ring = (x, n) => Array.from({ length: 11 }, (_, i) => [center[0] + (x + 20 * Math.cos(Math.PI * i / 5)) / kx, center[1] + (n + 20 * Math.sin(Math.PI * i / 5)) / ky]);
			const rings = Array.from({ length: 13 }, (_, k) => ({ id: 10 + k, coordinates: ring(-200 - 60 * (k % 4), 60 * Math.floor(k / 4)) }));
			const crowded = new ScenePlanGeometry({ ...plan, zones: [...plan.zones, ...rings] });
			Object.assign(decor, { geometry: crowded });

			// Une ligne à main levée dont la boite ne touche que la portée d\'un ilot, mais dont des points, hors de toute portée, se
			// relisent sur un autre
			const line = [[8, 197], [-48, 250], [-98, 203], [-71, 225], [-49, 235]].map(([x, n]) => ({ x, n }));
			const islands = crowded.land.islands;
			const box = MapSceneDecor.extent(line);
			const fence = { p: { x: 0, n: 0 } };

			emit({
				islands: islands.length,
				touched: islands.filter(island => MapSceneDecor.apart(MapSceneDecor.extent(island.reach), box) === false).length,
				read: new Set(line.map(p => decor.islandOf(p, false))).size,
				shown: MapSceneDecor.lengthOf(line),
				real: MapSceneDecor.lengthOf(line.map(p => decor.real(p))),
				weighed: decor.traceLength(fence, line)
			});
		');

		$this->assertEquals([3, 1, 2], [$result['islands'] ?? NULL, $result['touched'] ?? NULL, $result['read'] ?? NULL], "trois ilots, une seule portée touchée par la boite, deux ilots qui relisent les points");
		$this->assertTrue(($result['real'] ?? 0) > ($result['shown'] ?? 0) + 50, "les points relus sur l'autre ilot allongent la ligne enregistrée : ".($result['real'] ?? 'rien')." m contre ".($result['shown'] ?? 'rien')." m à l'écran");
		$this->assertTrue(abs(($result['weighed'] ?? 0) - ($result['real'] ?? 0)) < .01, "la scène pèse la ligne comme elle l'enregistrera : ".($result['weighed'] ?? 'rien')." contre ".($result['real'] ?? 'rien')." m");

	}

	public function testATraceOnAnIslandMissingThisSeasonIsNotEdited(): void {

		$limit = new \ReflectionMethod(SceneUi::class, 'getDecorTraceLimit')->invoke(NULL);

		$result = $this->run(self::ADRIFT.'
			decor.traceLimit = '.json_encode($limit).';

			const rewritten = fence.trace.map(q => decor.coordinates(ScenePlanGeometry.add(fence.p, q)));
			const moved = Math.max(...rewritten.map((c, i) => Math.hypot((c[0] - stored[i][0]) * kx, (c[1] - stored[i][1]) * ky)));

			// Déplacer un point ou changer la largeur repasse par `refusal()`, prolonger par `traceRefusal()`
			const edited = decor.refusal(fence);
			decor.tracing = { e: fence, freehand: null, contacts: touched };
			const extended = decor.traceRefusal(fence, {}, fence.trace.map(q => ScenePlanGeometry.add(fence.p, q)));
			decor.tracing = null;

			// La saison qui porte les deux parcelles relit la clôture à sa place
			Object.assign(decor, { geometry: new ScenePlanGeometry({ ...plan, zones: [...plan.zones, { id: 3, coordinates: square(900, 0, 50) }] }) });

			emit({ islands: season.land.islands.length, moved, adrift: fence.adrift, edited, extended, home: decor.adrift(stored) });
		');

		$this->assertEquals(2, $result['islands'] ?? NULL, "la saison a deux ilots, sans celui de l'est");
		$this->assertTrue(($result['moved'] ?? 0) > 100, "réécrite telle quelle, la clôture aurait son bout de l'est déplacé de ".($result['moved'] ?? 'rien')." m, sans que l'écran le montre");
		$this->assertTrue($result['adrift'] ?? FALSE, "la clôture se reconnait comme posée sur un ilot absent de la saison");
		$this->assertEquals(['season', 'season'], [$result['edited'] ?? NULL, $result['extended'] ?? NULL], "ni déplacer un point, ni changer la largeur, ni prolonger : tout geste qui la réécrirait est refusé");
		$this->assertFalse($result['home'] ?? TRUE, "la saison qui porte ses deux parcelles la laisse s'éditer");

	}

	/**
	 * Le glissé d'un bout de la clôture hors saison : chaque pas est refusé et le dit, et le relâché ne fait partir aucune
	 * écriture, que `doUpdatePosition` aurait faite avec le décalage d'un autre ilot.
	 */
	public function testDraggingAPointOfATraceAdriftWritesNothing(): void {

		$result = $this->run(self::ADRIFT.'
			const listeners = {};
			page.window.addEventListener = (type, listener) => { listeners[type] = listener; };

			const sent = [];
			let said = null;

			Object.assign(decor, {
				active: true, selected: fence, point: null, notice: 0, journal: [], closed: true, queue: Promise.resolve(),
				refusals: { season: "Impossible de modifier ce tracé cette saison" },
				pick: event => event.point,
				tell: (element, text) => { said = text; },
				hush: () => { said = null; },
				refresh: () => {},
				adopt: () => {},
				queueWalk: () => {},
				cost: () => 0,
				reshape: (element, line) => {
					MapSceneDecor.prototype.lay.call(decor, element, line);
					element.path = element.trace;
					element.bad = decor.refusal(element);
				},
				send: (route, body) => { sent.push([route, body()]); return Promise.resolve(null); }
			});

			const end = MapSceneDecor.lineOf(fence).at(-1);
			const at = (dx, dn) => ({ clientX: dx, clientY: dn, point: { x: end.x + dx, n: end.n + dn } });

			decor.bend({ button: 0, isPrimary: true, preventDefault: () => {}, clientX: 0, clientY: 0 }, { dataset: { handle: "end", index: String(fence.trace.length - 1) } });

			listeners.pointermove(at(10, 0));
			const during = said;
			listeners.pointermove(at(35, 0));
			listeners.pointerup();
			const after = said;

			// La poignée du milieu, qui insère un point avant tout pas
			said = null;
			decor.bend({ button: 0, isPrimary: true, preventDefault: () => {}, clientX: 0, clientY: 0 }, { dataset: { handle: "middle", index: "0" } });
			const inserted = { said, points: fence.trace.length };

			emit({ sent, during, after, journal: decor.journal.length, inserted });
		');

		$this->assertEquals('Impossible de modifier ce tracé cette saison', $result['during'] ?? NULL, "le premier pas du glissé est refusé, et le refus se dit");
		$this->assertEquals('Impossible de modifier ce tracé cette saison', $result['after'] ?? NULL, "le refus reste dit après le relâché");
		$this->assertEquals([], $result['sent'] ?? NULL, "aucune écriture ne part au relâché");
		$this->assertEquals(0, $result['journal'] ?? NULL, "et « Annuler » n'a rien à défaire");
		$this->assertEquals(['said' => 'Impossible de modifier ce tracé cette saison', 'points' => 2], $result['inserted'] ?? NULL, "la poignée du milieu n'insère pas de point, et le dit");

	}

	/**
	 * Quel que soit le geste qui le demande, et « Annuler » qui rejoue une modification en sens inverse en est un, le tracé hors
	 * saison ne fait partir aucune réécriture de ses points. Son modèle ou son tuyau, qui ne portent aucun point, partent encore.
	 */
	public function testATraceAdriftNeverSendsItsPosition(): void {

		$result = $this->run(self::ADRIFT.'
			const sent = [];

			Object.assign(decor, {
				journal: [], closed: true, queue: Promise.resolve(),
				adopt: () => {},
				queueWalk: () => {},
				cost: () => 0,
				send: (route, body) => { sent.push(route); return Promise.resolve(null); }
			});

			const before = decor.describe(fence);
			const moved = { ...before, p: { x: before.p.x + 10, n: before.p.n } };

			decor.update(fence, before, moved, true);
			decor.update(fence, moved, before, false);
			decor.update(fence, before, { ...before, model: "bois" }, true);

			emit({ sent, journal: decor.journal.map(operation => operation.after.model ?? null) });
		');

		$this->assertEquals(['doUpdateEnclosure'], $result['sent'] ?? NULL, "ni le geste ni son rejeu ne réécrivent les points ; le changement de modèle part");
		$this->assertEquals(['bois'], $result['journal'] ?? NULL, "« Annuler » ne garde que le changement de modèle");

	}

	/**
	 * Un tracé d'une saison qui porte tous ses ilots, glissé là où chaque pas est refusé, revient à sa ligne et n'écrit rien :
	 * rien n'a changé.
	 */
	public function testADragWhoseEveryStepIsRefusedWritesNothing(): void {

		$result = $this->run('
			const listeners = {};
			page.window.addEventListener = (type, listener) => { listeners[type] = listener; };

			const sent = [];
			const [west, east] = [1, 2].map(id => land.islands.find(island => island.zones[0].id === id));
			const fence = { ...MapSceneDecor.element("cloture", { x: 0, n: 0 }), thick: .6 };
			MapSceneDecor.prototype.lay.call(decor, fence, crossing(west, east).filter((p, i, line) => i === 0 || i === line.length - 1));

			Object.assign(decor, {
				active: true, selected: fence, tracing: null, point: null, notice: 0, journal: [], closed: true, queue: Promise.resolve(),
				refusals: { outside: "hors de portée" },
				pick: event => event.point,
				tell: () => {},
				hush: () => {},
				refresh: () => {},
				adopt: () => {},
				queueWalk: () => {},
				cost: () => 0,
				// Chaque pas sort de la portée, et la ligne admise que le refus rend se juge sans la monter
				reshape: (element, line) => {
					MapSceneDecor.prototype.lay.call(decor, element, line);
					element.bad = "outside";
				},
				send: route => { sent.push(route); return Promise.resolve(null); }
			});

			const opening = MapSceneDecor.lineOf(fence);
			const end = opening.at(-1);

			decor.bend({ button: 0, isPrimary: true, preventDefault: () => {}, clientX: 0, clientY: 0 }, { dataset: { handle: "end", index: "1" } });
			listeners.pointermove({ clientX: 30, clientY: 0, point: { x: end.x + 30, n: end.n } });
			listeners.pointerup();

			emit({ adrift: fence.adrift, sent, journal: decor.journal.length });
		');

		$this->assertFalse($result['adrift'] ?? TRUE, "le tracé n'est pas hors saison");
		$this->assertEquals([], $result['sent'] ?? NULL, "un glissé tout refusé n'écrit rien");
		$this->assertEquals(0, $result['journal'] ?? NULL, "ni ne laisse de geste à défaire");

	}

	/**
	 * Joue un scénario sous node avec le plan, la scène et son décor. `land`, `geometry` et `decor` portent deux parcelles de
	 * 100 m, à 400 m l'une de l'autre ; `crossing()` rend une ligne de la scène qui va de l'une à l'autre, un point tous les 10 m.
	 */
	private function run(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(value));

			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {
				const { readFileSync } = await import("node:fs");
				const vm = await import("node:vm");

				const page = { window: { removeEventListener: () => {} }, document: { addEventListener: () => {} }, console, getComputedStyle: () => ({ marginTop: "0px" }), setTimeout: () => 0, clearTimeout };

				const source = ["base/scene/static/js/plan.js", "base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "production/map/static/js/sceneLayer.js", "production/map/static/js/sceneDecor.js"].map(file => readFileSync(directory + "/" + file, "utf8")).join("\n");
				const { MapSceneDecor, ScenePlanGeometry } = vm.runInContext(source + "\n;({ MapSceneDecor, ScenePlanGeometry })", vm.createContext(page));

				const center = [2, 45];
				const kx = 111320 * Math.cos(center[1] * Math.PI / 180);
				const ky = 110540;
				const square = (x, n, half) => [[x - half, n - half], [x + half, n - half], [x + half, n + half], [x - half, n + half], [x - half, n - half]].map(([qx, qn]) => [center[0] + qx / kx, center[1] + qn / ky]);
				const plan = { center, zones: [{ id: 1, coordinates: square(0, 0, 50) }, { id: 2, coordinates: square(500, 0, 50) }], plots: [], beds: [], bedsDrawn: [] };

				const geometry = new ScenePlanGeometry(plan);
				const land = geometry.land;
				const decor = Object.assign(Object.create(MapSceneDecor.prototype), { geometry, origin: { lng0: center[0], lat0: center[1], kx, ky } });

				const crossing = (from, to) => {
					const a = ScenePlanGeometry.add(from.center, from.offset);
					const b = ScenePlanGeometry.add(to.center, to.offset);
					const count = Math.ceil(ScenePlanGeometry.length(ScenePlanGeometry.sub(b, a)) / 10);
					return Array.from({ length: count + 1 }, (_, i) => ScenePlanGeometry.lerp(a, b, i / count));
				};

				'.$scenario.'
			})();
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve le décor de la scène du plan');

	}

}
?>
