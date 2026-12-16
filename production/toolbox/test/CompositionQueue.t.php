<?php
namespace toolbox;

/**
 * Les envois des paniers (`ToolboxCompositionQueue`, dans `composition.js`), joués sous node avec le `ajax.js` du
 * cadriciel : un clic donné pendant l'envoi du précédent compte, un seul envoi part pour plusieurs clics, et un échec
 * rend le nombre enregistré. Par le délégué `[data-ajax]`, le verrou d'`Ajax.Query` refusait le second clic sans rien
 * dire.
 *
 * La page est simulée : ses lignes portent 1,4 kg, au pas de 0,2 et au minimum de 1.
 *
 * Lancement : dev/test package=toolbox file=CompositionQueue
 */
class CompositionQueueTest extends \Test {

	/** Le nombre suit chaque clic, et un seul envoi porte la dernière quantité. */
	public function testClicks(): void {

		$this->assertPlay(['sent' => [], 'shown' => '2 kg'], 'plus(1); plus(1); plus(1); end();', 'trois clics se lisent aussitôt, sans attendre d\'envoi');
		$this->assertPlay(['sent' => ['quantity 1 2'], 'shown' => '2 kg'], 'plus(1); plus(1); plus(1);', 'trois clics, un envoi');
		$this->assertPlay(['sent' => ['quantity 1 1.6', 'quantity 1 2'], 'shown' => '2 kg', 'most' => 1], 'plus(1); await sending(); plus(1); plus(1);', 'deux clics donnés pendant l\'envoi partent à sa suite');
		$this->assertPlay(['shown' => '1,8 kg'], 'plus(1); await sending(); plus(1); while(sent.length < 2) { await wait(1); } end();', 'la réponse du premier envoi ne ramène pas le nombre du second');
		$this->assertPlay(['sent' => ['quantity 1 1'], 'shown' => '1 kg'], 'minus(1); minus(1); minus(1); minus(1);', 'le moins s\'arrête au minimum');
		$this->assertPlay(['sent' => ['quantity 1 1.6', 'quantity 2 1.2'], 'shown' => '1,6 kg', 'most' => 1], 'plus(1); minus(2);', 'deux lignes gardent chacune leur quantité');

	}

	/** Comme tout clic hors d'un menu ouvert, le plus d'une carte le ferme ; celui du menu le laisse ouvert. */
	public function testDropdown(): void {

		$this->assertPlay(['closed' => 1], 'plus(1); end();', 'le plus d\'une carte ferme le menu ouvert');
		$this->assertPlay(['closed' => 0], 'const closest = lines[1].increase.closest; lines[1].increase.closest = selector => (selector === "[data-dropdown-keep]") ? {} : closest(selector); plus(1); end();', 'le plus du menu le garde');

	}

	/** Les cases et les lectures prennent leur tour, et font partir aussitôt la quantité qui attend. */
	public function testOrder(): void {

		$this->assertPlay(['sent' => ['doCreate 1', 'doDelete 1', 'doCreate 2'], 'most' => 1], 'check(1, true); check(1, false); check(2, true);', 'chaque case part, dans l\'ordre des gestes');
		$this->assertPlay(['sent' => ['quantity 1 1.6', 'getMenu 1'], 'most' => 1], 'plus(1); read(1);', 'un menu ouvert après un plus se lit après son envoi');
		$this->assertPlay(['sent' => ['getMenu 1']], 'const cell = getButton(); read(1, cell); read(1, cell);', 'un menu demandé deux fois ne se lit qu\'une');

	}

	/** Une ligne retirée, une semaine remise à la proposition ou une quantité tapée l'emportent sur ce qui attend. */
	public function testDiscard(): void {

		$this->assertPlay(['sent' => []], 'plus(1); click(getButton("/toolbox/compositionLine:doDelete", {species: 1}));', 'la ligne retirée n\'envoie plus sa quantité');
		$this->assertPlay(['sent' => []], 'plus(1); plus(2); click(getButton("/toolbox/compositionWeek:doReset", {}));', 'ni les lignes de la semaine remise à la proposition');
		$this->assertPlay(['sent' => []], 'plus(1); submit({species: 1});', 'ni la ligne dont la quantité se tape');
		$this->assertPlay(['sent' => ['quantity 1 1.6']], 'plus(1); click(getButton("/toolbox/compositionLine:doDelete", {species: 2}));', 'la quantité d\'une autre ligne part');

	}

	/** Après un refus ou une coupure, le nombre enregistré revient, et rien d'autre ne part pour cette ligne. */
	public function testFailure(): void {

		$this->assertPlay(['sent' => ['quantity 1 1.6'], 'shown' => '1,4 kg', 'alerts' => 0], 'answers.push("refused"); plus(1); await sending(); plus(1);', 'un refus, que le cadriciel affiche');
		$this->assertPlay(['sent' => ['quantity 1 1.6'], 'shown' => '1,4 kg', 'alerts' => 1], 'answers.push("cut"); plus(1); await sending(); plus(1);', 'une coupure, que l\'écran dit');
		$this->assertPlay(['sent' => ['quantity 1 1.6', 'quantity 1 1.8'], 'shown' => '1,6 kg', 'alerts' => 1], 'answers.push("done", "cut"); plus(1); await sending(); plus(1);', 'le second envoi manqué rend la quantité du premier');
		$this->assertPlay(['sent' => ['quantity 1 1.6', 'quantity 2 1.6'], 'shown' => '1,4 kg'], 'answers.push("cut"); plus(1); plus(2);', 'une autre ligne part quand même');
		$this->assertPlay(['sent' => ['doCreate 1'], 'checks' => [[1, FALSE]], 'alerts' => 1], 'answers.push("cut"); check(1, true);', 'la case revient à son état');
		$this->assertPlay(['sent' => ['getMenu 1', 'quantity 1 1.6'], 'alerts' => 0], 'answers.push("cut"); read(1); plus(1);', 'une lecture manquée laisse partir la suite');

	}

	/** Sur l'écran suivant, l'envoi part quand même, et sa réponse n'y rend que son refus. */
	public function testLeftScreen(): void {

		$this->assertPlay(['sent' => ['quantity 1 1.6'], 'rendered' => [['qs', 'js']]], 'plus(1);', 'sur son écran, la réponse se rend en entier');
		$this->assertPlay(['sent' => ['quantity 1 1.6'], 'rendered' => [['js']]], 'plus(1); container.dataset.formula = "2";', 'sur une autre taille, il n\'en reste que les erreurs');
		$this->assertPlay(['sent' => ['quantity 1 1.6'], 'alerts' => 1], 'answers.push("cut"); plus(1); container = null;', 'hors des paniers, une coupure se dit encore');

	}

	/** Une réponse attend que le doigt posé sur un bouton se lève : le remplacer lui ferait perdre son clic. */
	public function testPress(): void {

		$this->assertPlay(['rendered' => []], 'plus(1); await sending(); press(); await wait(60); end();', 'le doigt posé, la réponse arrivée ne remplace rien');
		$this->assertPlay(['sent' => ['quantity 1 1.6', 'quantity 1 1.8'], 'shown' => '1,8 kg'], 'plus(1); await sending(); press(); await wait(60); lift(); plus(1);', 'le clic qui suit compte');
		$this->assertPlay(['rendered' => [['qs', 'js']]], 'plus(1); await sending(); press();', 'un lever qui n\'arrive jamais ne bloque pas la suite');
		$this->assertPlay(['rendered' => []], 'plus(1); await sending(); press(); await wait(10); lift(); await wait(18); end();', 'le doigt levé, la réponse attend encore 300 ms');
		$this->assertPlay(['rendered' => []], 'plus(1); await sending(); press(); lift(); await wait(20); press(); lift(); await wait(20); end();', 'et chaque appui de la rafale la retient de nouveau');

	}

	/** Le navigateur demande confirmation tant qu'une écriture n'est pas enregistrée. */
	public function testUnload(): void {

		$this->assertPlay(['asked' => TRUE], 'plus(1); end();', 'un clic pas encore parti');
		$this->assertPlay(['asked' => TRUE], 'plus(1); await sending(); end();', 'un envoi sans réponse');
		$this->assertPlay(['asked' => FALSE], 'read(1); end();', 'une lecture se quitte librement');
		$this->assertPlay(['asked' => FALSE], 'plus(1);', 'et une quantité enregistrée');

	}

	/**
	 * Le pas d'un clic au suivant se calcule dans le navigateur comme sur le serveur, qui refuserait une autre
	 * quantité.
	 */
	public function testSteps(): void {

		$speciesId = array_key_first(CompositionLib::getSource()['units']);
		$eUnit = new \product\Unit(['id' => CompositionLib::getSource()['units'][$speciesId]['unit']]);

		$cases = [];
		$expected = [];

		foreach([[0.1, 0.2], [0.1, 0.5], [0.2, 0.4], [0.05, 0.05], [0.25, 0.5], [0.3, 0.3], [1.0, 1.0]] as [$step, $minimum]) {

			foreach([0.05, 0.1, 0.2, 0.25, 0.3, 0.35, 0.6, 0.7, 1.0, 1.15, 1.4, 2.0, 2.07, 9.9, 12.0] as $quantity) {

				$eCompositionLine = new CompositionLine(['species' => new CompositionSpecies(['id' => $speciesId]), 'unit' => $eUnit, 'quantity' => $quantity]);

				CompositionWeekLib::applySteps(new \Collection([new CompositionWeek(['cCompositionLine' => new \Collection([$eCompositionLine])])]), [$speciesId => ['step' => $step, 'minimum' => $minimum]], CompositionLib::getSource());

				$this->assertEquals([$step, $minimum], [$eCompositionLine['step'], $eCompositionLine['minimum']], 'la ligne porte son pas et son minimum');

				$cases[] = [$quantity, $step, $minimum];
				$expected[] = [
					'less' => ($eCompositionLine['quantityLess'] === NULL) ? NULL : (float)$eCompositionLine['quantityLess'],
					'more' => (float)$eCompositionLine['quantityMore']
				];

			}

		}

		$steps = $this->run('process.stdout.write(JSON.stringify('.json_encode($cases).'.map(values => Queue.getSteps(...values))));');

		$steps = array_map(fn(array $step) => ['less' => ($step['less'] === NULL) ? NULL : (float)$step['less'], 'more' => (float)$step['more']], $steps);

		$this->assertEquals($expected, $steps, 'le moins et le plus mènent aux quantités du serveur');

	}

	private function assertPlay(array $expected, string $gestures, string $message): void {
		$this->assertEquals($expected, array_intersect_key($this->play($gestures), $expected), $message);
	}

	/**
	 * Joue des gestes, laisse partir tout ce qui attend, sauf s'ils finissent par `end()`, et rend :
	 * - `sent`, les requêtes parties, et `most`, le plus grand nombre à la fois ;
	 * - `shown`, la quantité de la première ligne ;
	 * - `rendered`, les instructions rendues par réponse ;
	 * - `checks`, les cases reposées ;
	 * - `alerts`, le nombre de messages de coupure ;
	 * - `asked`, si quitter la page demande confirmation.
	 */
	private function play(string $gestures): array {

		return $this->run('
			const end = () => {
				let asked = false;
				handlers.beforeunload({preventDefault: () => asked = true});
				process.stdout.write(JSON.stringify({sent, shown: lines[1].link.textContent, rendered, checks, most, alerts, asked, closed}));
				process.exit(0);
			};
			(async () => {
				'.$gestures.'
				const start = Date.now();
				do {
					await wait(10);
				} while(Queue.getAll().length > 0 && Date.now() - start < 2000);
				end();
			})();
		');

	}

	/**
	 * Les délais de `composition.js` passent dix fois plus vite. Le serveur simulé répond en 20 ms, dans l'ordre, ce
	 * que dit `answers`, et accepte au-delà. Sa réponse réécrit la ligne, comme la vraie remplace la carte.
	 */
	private function run(string $script): array {

		return \scene\NodeTest::run($this, '
			const vm = require("vm");
			const fs = require("fs");

			const sent = [], answers = [], rendered = [], checks = [], handlers = {};
			let flying = 0, most = 0, alerts = 0, closed = 0;

			const wait = delay => new Promise(resolve => setTimeout(resolve, delay));

			const fakeFetch = (url, settings) => new Promise((resolve, reject) => {

				const body = new URLSearchParams(settings.body);

				sent.push(url.includes("doQuick") ? "quantity "+ body.get("species") +" "+ body.get("quantity") : url.split(":")[1] +" "+ body.get("species"));
				most = Math.max(most, ++flying);

				const answer = answers.shift() ?? "done";

				setTimeout(() => {
					flying--;
					if(answer === "cut") {
						reject(new TypeError("Failed to fetch"));
					} else {
						resolve({ok: true, status: 200, headers: {get: () => null}, text: () => Promise.resolve(JSON.stringify({
							refused: answer === "refused",
							saved: (answer === "done" && body.has("quantity")) ? [body.get("species"), body.get("quantity")] : null,
							__instructions: [["qs", "main", []], ["js", [["errors", []]]]]
						}))});
					}
				}, 20);

			});

			class Element {

				constructor(properties) {
					Object.assign(this, {attributes: {}, dataset: {}, isConnected: true}, properties);
				}

				closest() { return this; }
				matches() { return false; }
				getAttribute(name) { return this.attributes[name] ?? null; }
				hasAttribute(name) { return name in this.attributes; }
				setAttribute(name, value) { this.attributes[name] = value; }
				removeAttribute(name) { delete this.attributes[name]; }
				dispatchEvent() {}
				qsa() {}

			}

			const getBody = about => new URLSearchParams({structure: 1, formula: 1, week: 20, ...about});

			const getButton = (url, about) => new Element({dataset: {ajax: url}, post: () => getBody(about)});

			const getLine = species => {

				const link = {textContent: "1,4 kg"};
				const number = {dataset: {step: "0.2", minimum: "1"}};
				const box = {dataset: {quantity: "1.4"}, closest: () => number, querySelector: selector => (selector === ".util-quick") ? link : null};

				const getStep = () => {
					const step = getButton("/@module/toolbox/CompositionLine/doQuick", {species});
					step.closest = selector => (selector === "[data-dropdown-keep]") ? null : (selector === "a") ? step : number;
					step.matches = () => true;
					step.classList = {toggle: () => {}};
					return step;
				};

				const decrease = getStep(), increase = getStep();

				number.querySelector = selector => ({".toolbox-composition-number-decrease": decrease, ".toolbox-composition-number-increase": increase, ".util-quick-inline": box})[selector];

				return {link, box, decrease, increase};

			};

			const lines = {1: getLine(1), 2: getLine(2)};

			let container = {dataset: {structure: "1", formula: "1", failed: "échec"}};

			// Seuls les écouteurs de la file sont retenus
			const listen = (name, listener) => {
				if(listener.toString().includes("ToolboxCompositionQueue")) {
					handlers[name] = listener;
				}
			};

			const document = {
				documentElement: {lang: "fr"},
				delegateEventListener: (name, selector, listener) => listen(name, listener),
				addEventListener: listen,
				dispatchEvent: () => {},
				getElementById: id => lines[id.match(/^toolbox-composition-quantity-card-20-(\d)$/)?.[1]]?.box ?? null,
				querySelector: selector => (selector === ".toolbox-composition-weeks[data-formula]") ? container : null,
				querySelectorAll: selector => selector.startsWith("[data-dropdown-display]") ? [{}] : []
			};

			const window = {addEventListener: listen, matchMedia: () => ({matches: true, addEventListener: () => {}})};

			const context = vm.createContext({
				window, document, Element, Headers, AbortSignal, AbortController, DOMException, URLSearchParams, FormData, clearTimeout,
				setTimeout: (callback, delay) => setTimeout(callback, delay / 10),
				matchMedia: window.matchMedia,
				CustomEvent: class {},
				HTMLFormElement: class {},
				fetch: fakeFetch,
				Lime: {
					Alert: {hideErrors: () => {}, showStaticError: () => alerts++},
					Escape: {register: () => {}},
					Dropdown: {purge: () => {}, close: () => closed++},
					History: {currentTimestamp: 1}
				}
			});

			vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/framework/util/static/js/ajax.js').', "utf8") +";globalThis.Ajax = Ajax;", context);

			context.Ajax.Query.prototype.renderOk = json => {

				rendered.push(json.__instructions.map(([type]) => type));

				if(json.saved) {
					const {box, link} = lines[json.saved[0]];
					box.dataset.quantity = json.saved[1];
					link.textContent = json.saved[1].replace(".", ",") +" kg";
				}

				return Promise.resolve(json.refused === true);

			};
			context.Ajax.Query.prototype.renderKo = () => Promise.resolve();

			vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/framework/util/static/js/number.js').', "utf8"), context);
			vm.runInContext(fs.readFileSync('.json_encode(__DIR__.'/../static/js/composition.js').', "utf8") +";globalThis.Queue = ToolboxCompositionQueue; globalThis.Species = ToolboxCompositionWeekSpecies;", context);

			const Queue = context.Queue;

			context.Species.check = ({body}, checked) => checks.push([parseInt(body.get("species")), checked]);

			const click = target => handlers.click({target, preventDefault: () => {}, stopImmediatePropagation: () => {}});
			const plus = species => click(lines[species].increase);
			const minus = species => click(lines[species].decrease);
			const submit = about => {
				context.FormData = function() { return getBody(about); };
				handlers.submit({target: {matches: () => true}});
			};

			const check = (species, checked) => Queue.add({url: "/toolbox/compositionLine:"+ (checked ? "doCreate" : "doDelete"), body: getBody({species}), checked});
			const read = (species, trigger = getButton()) => Queue.add({url: "/toolbox/compositionLine:getMenu", body: getBody({species}), trigger});

			const press = () => handlers.pointerdown();
			const lift = () => handlers.pointerup();

			const sending = async () => {
				while(flying === 0) {
					await wait(1);
				}
			};

			'.$script, 'ce test éprouve les envois des paniers');

	}

}
?>
