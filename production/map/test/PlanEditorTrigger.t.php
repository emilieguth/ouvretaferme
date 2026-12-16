<?php
namespace map;

/**
 * plan.js se charge sur toutes les vues du plan, drawing.js sur la seule Carte, et une navigation ajax peut les amener dans un
 * ordre ou dans l'autre (`PlanUi::__construct()`, `MapboxUi::load()`). Sous node, chaque cas charge les vrais fichiers dans cet
 * ordre : plan.js se réveille sans drawing.js, et l'éditeur plein écran s'ouvre avant que le geste parte, quel que soit l'ordre.
 *
 * Aucune écriture, aucune base ouverte.
 *
 * Lancement : dev/test package=map file=PlanEditorTrigger
 */
class PlanEditorTriggerTest extends \Test {

	const string PLAN = 'production/map/static/js/plan.js';
	const string DRAWING = 'production/map/static/js/drawing.js';

	public function testPlanWakesUpWithoutDrawing(): void {

		$result = $this->run([self::PLAN], '
			result.errors = wakeup();
			result.zoneRefreshHandler = typeof MapCartography.zoneRefreshHandler;
		');

		$this->assertEquals([], $result['errors']);
		$this->assertEquals('function', $result['zoneRefreshHandler']);

	}

	public function testEditorOpensBeforeTheGesture(): void {

		foreach([[self::PLAN, self::DRAWING], [self::DRAWING, self::PLAN]] as $files) {

			$result = $this->run($files, '
				result.errors = wakeup();
				click({ "data-drawing": "polygon", "data-drawing-map": "'.PlanUi::MAP.'" });
			');

			$this->assertEquals([], $result['errors']);
			$this->assertEquals(['open', 'start'], $result['calls'], implode(' puis ', $files));

		}

	}

	public function testAnotherMapKeepsItsPage(): void {

		$result = $this->run([self::PLAN, self::DRAWING], '
			click({ "data-drawing": "polygon", "data-drawing-map": "onboarding-map" });
		');

		$this->assertEquals(['start'], $result['calls']);

	}

	public function testDisabledTriggerDoesNothing(): void {

		$result = $this->run([self::PLAN, self::DRAWING], '
			click({ "data-drawing": "polygon", "data-drawing-map": "'.PlanUi::MAP.'" }, ["disabled"]);
		');

		$this->assertEquals([], $result['calls']);

	}

	private function run(array $files, string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const files = '.json_encode($files).';

			const { readFileSync } = require("node:fs");
			const vm = require("node:vm");

			const any = new Proxy(function() {}, {
				get: (target, key) => (key === Symbol.toPrimitive) ? () => 0 : any,
				apply: () => any,
				construct: () => any
			});

			const listeners = {};
			const delegates = [];

			const context = vm.createContext({
				window: { addEventListener: () => {}, matchMedia: () => ({ matches: true }) },
				document: {
					addEventListener: (type, listener) => (listeners[type] ??= []).push(listener),
					delegateEventListener: (type, selector, listener) => delegates.push({ type, selector, listener }),
					documentElement: any,
					body: any
				},
				CustomEvent: class { constructor(type) { this.type = type; } },
				qs: () => null,
				qsa: () => [],
				Lime: any,
				Ajax: any,
				console
			});

			vm.runInContext(readFileSync(directory + "/production/map/static/js/cartography.js", "utf8") + "\n;Object.assign(this, { MapCartography });", context);

			const calls = [];

			files.forEach(file => {

				vm.runInContext(readFileSync(directory + "/" + file, "utf8"), context);

				if(file === '.json_encode(self::PLAN).') {
					vm.runInContext("Object.assign(this, { MapPlanEditor });", context);
					context.MapPlanEditor.open = () => calls.push("open");
				} else {
					vm.runInContext("Object.assign(this, { MapDrawing });", context);
					context.MapDrawing.start = () => calls.push("start");
				}

			});

			const { MapCartography } = context;

			const wakeup = () => {

				const errors = [];

				(listeners["navigation.wakeup"] ?? []).forEach(listener => {
					try {
						listener();
					} catch(error) {
						errors.push(String(error));
					}
				});

				return errors;

			};

			// Un sélecteur `[attribut]` ou `[attribut="valeur"]` se lit sur les attributs du déclencheur, et un événement passe
			// par les écouteurs délégués dans leur ordre de pose, comme sur le document
			const click = (attributes, classes = []) => {

				const trigger = {
					classList: { contains: name => classes.includes(name) },
					matches: selector => {
						const [, name, value] = selector.match(/^\[([a-z-]+)(?:="(.*)")?\]$/) ?? [];
						return (name !== undefined && name in attributes && (value === undefined || attributes[name] === value));
					},
					dispatchEvent: event => fire(event.type, trigger)
				};

				const fire = (type, target) => delegates
					.filter(delegate => delegate.type === type && target.matches(delegate.selector))
					.forEach(delegate => delegate.listener.call(target, { target }));

				fire("click", trigger);

			};

			const result = { calls };

			'.$scenario.'

			process.stdout.write(JSON.stringify(result));
		';

		return $this->evalNode($script) ?? [];

	}

}
?>
