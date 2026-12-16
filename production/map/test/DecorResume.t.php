<?php
namespace map;

/**
 * La pose du décor reprise par une scène remontée (`static/js/sceneDecor.js`, `MapSceneDecor::suspend()` et `resume()`, et
 * `static/js/sceneLayer.js`, `MapSceneLayer::suspend()` et `resume()`), éprouvée sous node telle que le navigateur charge ses
 * fichiers. Allumer ou éteindre le relief remonte la scène sur le décor relu au serveur : la séance passe d'une scène à l'autre par
 * les ids de ses éléments, « Annuler » la défait toujours jusqu'à son ouverture, et « Terminer » envoie ses retraits.
 *
 * Aucune écriture, aucune base ouverte : `send()` relève ce qui partirait, et le dessin est neutre.
 *
 * Lancement : dev/test package=map file=DecorResume
 */
class DecorResumeTest extends \Test {

	public function testCancelUndoesTheSessionAcrossTheRemount(): void {

		$result = $this->run('
			const before = gestures([element({ id: 12 }), element({ id: 11, p: { x: 5, n: 5 } }), element({ id: 10 })]);
			const suspended = before.suspend();

			// La fermeture de la scène d avant envoie ses retraits en attente (`dispose()`)
			before.sendRemovals();

			const after = pose([element({ id: 12 }), element({ id: 11, p: { x: 9, n: 9 } }), element({ id: 10 })]);
			const fresh = new Set(after.elements);

			after.resume(JSON.parse(JSON.stringify(suspended)));

			const resumed = {
				active: after.active,
				family: after.family,
				selected: after.selected?.id ?? null,
				shown: after.elements.map(e => e.id).sort(),
				removals: after.removals.map(e => e.id),
				fresh: after.journal.every(operation => (operation.type === "adopt") ? operation.elements.every(e => fresh.has(e)) : fresh.has(operation.e)),
				types: after.journal.map(operation => operation.type),
				terrain: after.terrainOpening,
				zoneTerrains: [...after.zoneTerrainOpening]
			};

			after.cancel();
			await settled();

			emit({ sentBefore: before.sent, removalsBefore: before.removals.length, letGo: before.released, resumed, sent: after.sent, shown: after.elements.map(e => e.id).sort(), drawn: after.elements.every(e => e.root !== null), active: after.active });
		');

		$this->assertEquals([], $result['sentBefore'] ?? NULL, "la scène d'avant n'envoie pas les retraits de la séance en se fermant");
		$this->assertEquals(0, $result['removalsBefore'] ?? NULL, "les retraits sortent de la scène d'avant avec la séance");
		$this->assertEquals(1, $result['letGo'] ?? NULL, "le geste en cours se lâche, comme au premier « Annuler »");

		$resumed = $result['resumed'] ?? [];

		$this->assertTrue($resumed['active'] ?? FALSE, "la scène remontée rouvre la pose");
		$this->assertEquals('water', $resumed['family'] ?? NULL, "sur la famille montrée");
		$this->assertEquals(11, $resumed['selected'] ?? NULL, "l'élément choisi reste choisi");
		$this->assertEquals([10, 11], $resumed['shown'] ?? NULL, "l'élément retiré reste hors de la scène relue");
		$this->assertEquals([12], $resumed['removals'] ?? NULL, "son retrait attend toujours « Terminer »");
		$this->assertTrue($resumed['fresh'] ?? FALSE, "le journal porte les éléments de la scène relue, pas ceux d'avant");
		$this->assertEquals(['adopt', 'create', 'update', 'delete'], $resumed['types'] ?? NULL, "le journal garde ses gestes dans leur ordre");
		$this->assertEquals(['grass' => 'mixed'], $resumed['terrain'] ?? NULL, "le terrain d'ouverture est celui de la séance, pas celui relu");
		$this->assertEquals([[375, ['soil' => 'dark']]], $resumed['zoneTerrains'] ?? NULL, "comme celui de chaque parcelle");

		$this->assertEquals([['update', 11, ['x' => 1, 'n' => 1]], ['delete', 10], ['unadopt', [12]]], $result['sent'] ?? NULL, "« Annuler » défait la séance du dernier geste au premier, sur les ids relus");
		$this->assertEquals([11, 12], $result['shown'] ?? NULL, "le retiré revient, le posé s'en va");
		$this->assertTrue($result['drawn'] ?? FALSE, "ce qui revient est dessiné");
		$this->assertFalse($result['active'] ?? TRUE, "« Annuler » ferme la pose");

	}

	public function testDoneSendsTheRemovalAfterTheRemount(): void {

		$result = $this->run('
			const before = gestures([element({ id: 12 }), element({ id: 11 }), element({ id: 10 })]);
			const after = pose([element({ id: 12 }), element({ id: 11 }), element({ id: 10 })]);

			after.resume(before.suspend());
			after.done();
			await settled();

			emit({ sent: after.sent, pending: after.removals.length });
		');

		$this->assertEquals([['doDelete', ['id' => 12]]], $result['sent'] ?? NULL, "« Terminer » envoie le retrait fait avant la remontée");
		$this->assertEquals(0, $result['pending'] ?? NULL, "plus rien n'attend");

	}

	public function testAnElementGoneMeanwhileLeavesTheSession(): void {

		$result = $this->run('
			const before = gestures([element({ id: 12 }), element({ id: 11 }), element({ id: 10 })]);
			const after = pose([element({ id: 12 }), element({ id: 11 })]);

			after.resume(before.suspend());

			emit({ types: after.journal.map(operation => operation.type), ids: after.journal.map(operation => operation.e?.id ?? null) });
		');

		$this->assertEquals(['adopt', 'update', 'delete'], $result['types'] ?? NULL, "la pose supprimée par une autre fenêtre n'a plus rien à défaire");
		$this->assertEquals([NULL, 11, 12], $result['ids'] ?? NULL, "les autres gestes restent sur leurs éléments");

	}

	public function testOutsideThePoseOnlyTheLayersCardIsResumed(): void {

		$result = $this->run('
			const reading = pose([element({ id: 10 })]);
			reading.active = false;

			const suspended = reading.suspend();
			const after = pose([element({ id: 10 })]);
			after.active = false;
			after.resume(suspended);

			emit({ session: suspended.session, active: after.active, layers: after.layersResumed });
		');

		$this->assertTrue(array_key_exists('session', $result) and $result['session'] === NULL, "hors de la pose, il n'y a pas de séance à reprendre");
		$this->assertFalse($result['active'] ?? TRUE, "la scène remontée reste hors de la pose");
		$this->assertEquals(['active' => 0, 'open' => TRUE], $result['layers'] ?? NULL, "la carte des calques est reprise");

	}

	public function testTheLayersCardComesBackOpenOnItsActiveLayer(): void {

		$result = $this->run('
			const card = (layers, open) => {
				const hidden = new Set(open ? [] : ["hide"]);
				const calls = [];
				const layer = Object.assign(Object.create(MapSceneLayer.prototype), {
					layers,
					active: MapSceneLayer.BASE,
					card: { classList: { contains: token => hidden.has(token) } },
					render: () => calls.push("render"),
					changed: () => calls.push("changed"),
					toggle: () => calls.push("toggle")
				});
				return { layer, calls };
			};

			const before = card([{ id: 5 }, { id: 6 }], true);
			before.layer.active = 6;
			const suspended = before.layer.suspend();

			const kept = card([{ id: 5 }, { id: 6 }], false);
			kept.layer.resume(suspended);

			const gone = card([{ id: 5 }], false);
			gone.layer.resume(suspended);

			const closed = card([{ id: 5 }], false);
			closed.layer.resume({ active: 5, open: false });

			emit({ suspended, kept: [kept.layer.active, kept.calls], gone: gone.layer.active, closed: closed.calls });
		');

		$this->assertEquals(['active' => 6, 'open' => TRUE], $result['suspended'] ?? NULL, "la carte relève son calque actif et qu'elle est ouverte");
		$this->assertEquals([6, ['render', 'changed', 'toggle']], $result['kept'] ?? NULL, "la carte remontée reprend le calque actif, le dit au décor et se rouvre");
		$this->assertEquals(0, $result['gone'] ?? NULL, "un calque supprimé pendant la lecture rend le calque de base");
		$this->assertEquals(['render', 'changed'], $result['closed'] ?? NULL, "une carte fermée reste fermée");

	}

	/**
	 * Joue un scénario sous node avec les fichiers de la scène, et rend ce qu'il émet. `pose(elements)` ouvre une pose sur ces
	 * éléments ; `send()` relève chaque requête dans `sent`, et `update()`, `delete()` et `unadopt()` des gestes défaits relèvent
	 * leur élément : seuls `suspend()`, `resume()`, `cancel()`, `done()` et `sendRemovals()` sont réels. `gestures(elements)` joue
	 * sur la première une séance complète, le troisième élément ayant été adopté avec le décor par défaut : adoption, pose du premier,
	 * déplacement du deuxième, retrait du troisième, le deuxième choisi, un geste en main. `element(values)` est un élément du décor
	 * déjà dessiné, et `settled()` attend que les réponses de la file soient lues.
	 */
	private function run(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(value));

			(async () => {
				const { readFileSync } = await import("node:fs");
				const vm = await import("node:vm");

				const source = ["base/scene/static/js/plan.js", "base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "production/map/static/js/sceneDecor.js", "production/map/static/js/sceneDecorDefault.js", "production/map/static/js/sceneLayer.js"].map(file => readFileSync(directory + "/" + file, "utf8")).join("\n");
				const { MapSceneDecor, MapSceneLayer } = vm.runInContext(source + "\n;({ MapSceneDecor, MapSceneLayer })", vm.createContext({ window: {}, document: { addEventListener: () => {} }, console }));

				const element = values => ({ id: null, kit: "abri", area: null, layer: null, model: null, hedge: false, gate: null, seed: null, p: { x: 0, n: 0 }, root: {}, bad: null, ...values });

				const pose = elements => {

					const decor = Object.create(MapSceneDecor.prototype);

					return Object.assign(decor, {
						active: false,
						closed: false,
						frozen: null,
						tracing: null,
						selected: null,
						chosen: null,
						family: null,
						released: 0,
						elements: [...elements],
						journal: [],
						removals: [],
						fallback: [],
						sent: [],
						layersResumed: null,
						terrain: { grass: "meadow" },
						terrainOpening: {},
						zoneTerrainOpening: new Map(),
						layers: {
							suspend: () => ({ active: 0, open: true }),
							resume: layers => { decor.layersResumed = layers; }
						},
						send: (route, body) => {
							const values = body();
							if(values === null) {
								return Promise.resolve(null);
							}
							decor.sent.push([route, values]);
							return Promise.resolve(values.id);
						},
						update: (e, before, after) => decor.sent.push(["update", e.id, after.p]),
						delete: e => decor.sent.push(["delete", e.id]),
						unadopt: adopted => decor.sent.push(["unadopt", adopted.map(e => e.id)]),
						build: e => { e.root = {}; },
						drop: e => { e.root = null; },
						select: e => { decor.selected = e; },
						choose: area => { decor.chosen = area; },
						restore: (e, state) => Object.assign(e, state),
						letGo: () => { decor.released++; return false; },
						queueWalk: () => {},
						refresh: () => {},
						chooseTerrain: () => {},
						chooseAreaTerrain: () => {},
						setMode: on => {
							decor.active = on;
							decor.journal = [];
							decor.terrainOpening = { ...decor.terrain };
						}
					});

				};

				const gestures = elements => {

					const decor = pose(elements);
					const [adopted, moved, created] = elements;

					decor.active = true;
					decor.family = "water";
					decor.terrainOpening = { grass: "mixed" };
					decor.zoneTerrainOpening = new Map([[375, { soil: "dark" }]]);

					decor.journal = [
						{ type: "adopt", elements: [adopted] },
						{ type: "create", e: created },
						{ type: "update", e: moved, before: { p: { x: 1, n: 1 } }, after: { p: { x: 5, n: 5 } } },
						{ type: "delete", e: adopted, before: { p: { x: 0, n: 0 } } }
					];

					decor.elements.splice(decor.elements.indexOf(adopted), 1);
					decor.removals = [adopted];
					decor.selected = moved;

					return decor;

				};

				const settled = () => new Promise(resolve => setTimeout(resolve, 0));

				'.$scenario.'
			})().catch(error => process.stdout.write(JSON.stringify({ error: String(error.stack) })));
		';

		$process = proc_open(['node', '-'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, NULL, ['PATH' => getenv('PATH')]);

		if($this->assertTrue(is_resource($process), "node ne se lance pas ici : ce test éprouve la scène sous node, l'installer sur la machine qui lance les tests") === FALSE) {
			return [];
		}

		fwrite($pipes[0], $script);
		fclose($pipes[0]);

		$output = stream_get_contents($pipes[1]);
		$errors = stream_get_contents($pipes[2]);

		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($process);

		$result = json_decode($output, TRUE);

		$this->assertTrue(is_array($result) and array_key_exists('error', $result) === FALSE, 'node rend son résultat : '.$output.$errors);

		return $result ?? [];

	}

}
?>
