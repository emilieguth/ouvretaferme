<?php
namespace series;

/**
 * Un nom de série, d'espèce ou de planche relu dans la page part en texte quand l'assolement le recolle dans du HTML.
 *
 * Le PHP encode les noms à l'émission (`data-name`, `data-search-plant`, le nom du sélecteur), le navigateur les
 * décode à la lecture (`dataset`, `textContent`, `innerText`) : `place.js` les recollait tels quels dans une chaîne
 * HTML, et un nom porteur d'une balise s'exécutait chez quiconque ouvrait l'assolement. Les trois chemins éprouvés
 * sont ceux qui le faisaient : le fantôme d'une série tirée du sélecteur (`SeriesDrag::buildGhost()`), le repère des
 * blocs hors de vue (`SeriesResize::paintJumpers()`, par la série puis par l'espèce) et la fenêtre de longueur à
 * assoler (`SeriesSize::ask()`).
 *
 * Le vrai `place.js` tourne dans node, avec le vrai `String.prototype.encode()` de `lime.js`, sur des nœuds factices
 * qui gardent tout ce qui leur est écrit en HTML. Le nom piégé porte aussi `$&`, qu'une chaîne de remplacement de
 * `replace()` interpréterait.
 *
 * Lancement : dev/test package=series file=PlaceNameEncoded
 */
class PlaceNameEncodedTest extends \Test {

	const NAME = 'Courgette $& <img src=x onerror="globalThis.placeXss = 1">';
	const BED = 'Planche $` <img src=x onerror="globalThis.placeXss = 2">';

	public function testSelectorGhost(): void {

		$result = $this->run('ghost');

		$this->assertEquals('', $result['error'], 'le fantôme se construit');
		$this->assertEquals([], $result['tags'], 'aucune balise venue du nom dans le HTML écrit');
		$this->assertEquals(self::NAME, $result['text'], 'le nom du fantôme est son texte, à l\'identique');

	}

	public function testJumperSeries(): void {

		$result = $this->run('jumperSeries');

		$this->assertEquals('', $result['error'], 'le repère se peint');
		$this->assertEquals([], $result['tags'], 'aucune balise venue du nom de série');
		$this->assertTrue($result['encoded'], 'le nom de série s\'écrit encodé dans le repère');

	}

	public function testJumperPlant(): void {

		$result = $this->run('jumperPlant');

		$this->assertEquals('', $result['error'], 'le repère se peint');
		$this->assertEquals([], $result['tags'], 'aucune balise venue du nom d\'espèce');
		$this->assertTrue($result['encoded'], 'le nom d\'espèce s\'écrit encodé dans le repère');

	}

	public function testSizeWindow(): void {

		$result = $this->run('size');

		$this->assertEquals('', $result['error'], 'la fenêtre de longueur s\'ouvre');
		$this->assertEquals([], $result['tags'], 'aucune balise venue du nom de série ni du nom de planche');
		$this->assertTrue($result['encoded'], 'le nom de série s\'écrit encodé, $& compris');
		$this->assertTrue($result['bedEncoded'], 'le nom de planche s\'écrit encodé, $` compris');

	}

	private function run(string $scene): array {

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const lime = fs.readFileSync('.json_encode(LIME_DIRECTORY.'/framework/util/static/js/lime.js').', "utf8");
			const encodeSource = lime.match(/String\.prototype\.encode = function\(\) \{[\s\S]*?\n\}\n/);
			const source = fs.readFileSync('.json_encode(__DIR__.'/../static/js/place.js').', "utf8");

			const NAME = '.json_encode(self::NAME).';
			const BED = '.json_encode(self::BED).';
			const written = [];

			const style = () => ({setProperty() {}, removeProperty() {}, getPropertyValue: () => ""});

			class Fake {
				constructor(tag = "div") {
					this.tagName = tag.toUpperCase();
					this.dataset = {};
					this.style = style();
					this.children = [];
					this.text = "";
					this.classList = {add() {}, remove() {}, toggle() {}, contains: () => false};
					this.offsetHeight = 40;
					this.offsetWidth = 200;
				}
				set innerHTML(html) { written.push(String(html)); }
				set textContent(text) { this.text = String(text); }
				get textContent() { return this.text; }
				insertAdjacentHTML(position, html) { written.push(String(html)); }
				append(...nodes) { this.children.push(...nodes); }
				prepend(...nodes) { this.children.unshift(...nodes); }
				setAttribute() {}
				removeAttribute() {}
				remove() {}
				qs(selector, callback) { return null; }
				qsa() { return []; }
				closest() { return null; }
				getBoundingClientRect() { return {top: 100, bottom: 140, left: 10, right: 210, width: 200, height: 40}; }
			}

			const target = {addEventListener() {}, removeEventListener() {}, delegateEventListener() {}};
			const document = Object.assign(Object.create(target), {
				body: new Fake("body"),
				createElement: tag => new Fake(tag),
				querySelectorAll: () => []
			});

			const nodes = {};
			const qs = (selector, callback) => {
				const node = nodes[selector] ?? null;
				if(node !== null && callback !== undefined) {
					callback(node);
				}
				return node;
			};

			const context = vm.createContext({
				window: Object.assign(Object.create(target), {innerWidth: 1200, innerHeight: 800, matchMedia: () => ({matches: false, addEventListener() {}, addListener() {}})}),
				document,
				qs,
				qsa: () => [],
				Lime: {getZIndex: () => 1000, Asset: {icon: () => ""}, Dropdown: {isOpen: () => false, close() {}}},
				MutationObserver: class { observe() {} disconnect() {} },
				setTimeout, clearTimeout
			});

			vm.runInContext(encodeSource[0], context);
			vm.runInContext(source + ";globalThis.SeriesDrag = SeriesDrag; globalThis.SeriesResize = SeriesResize; globalThis.SeriesSize = SeriesSize; globalThis.SeriesPlace = SeriesPlace;", context);

			let error = "";
			let text = null;
			const encode = vm.runInContext("String.prototype.encode", context);

			try {

				switch('.json_encode($scene).') {

					case "ghost" : {
						const node = new Fake();
						node.qs = selector => (selector === ".series-selector-name") ? {textContent: NAME} : null;
						const ghost = context.SeriesDrag.buildGhost({source: "selector", node, startX: 0, startY: 110});
						text = ghost.children[0].children.find(child => child.className === "series-selector-name")?.textContent ?? null;
						break;
					}

					case "jumperSeries" : {
						const place = new Fake();
						place.dataset = {series: "1", name: NAME};
						nodes["#place-context"] = place;
						context.SeriesResize.series = "1";
						context.SeriesResize.getJumperCounts = () => ({up: 1, down: 0, left: 0, right: 0});
						context.SeriesResize.paintJumpers();
						break;
					}

					case "jumperPlant" : {
						const block = new Fake();
						block.dataset = {searchPlant: NAME};
						context.SeriesResize.series = null;
						context.SeriesPlace.series = null;
						context.SeriesResize.getJumperBlocks = () => [block];
						context.SeriesResize.getJumperCounts = () => ({up: 0, down: 2, left: 0, right: 0});
						context.SeriesResize.paintJumpers();
						break;
					}

					case "size" : {
						const place = new Fake();
						place.dataset = {use: "bed", name: NAME};
						nodes["#place-context"] = place;
						const cell = new Fake();
						cell.qs = selector => ({innerText: BED});
						const node = new Fake();
						node.dataset = {fill: "0", length: "100", bed: "5"};
						node.closest = () => cell;
						context.SeriesSize.ask(node, 50, () => {});
						break;
					}

				}

			} catch(e) {
				error = String(e && e.stack || e);
			}

			const html = written.join("\n");

			process.stdout.write(JSON.stringify({
				error,
				text,
				tags: (html.match(/<img[^>]*>/g) ?? []),
				encoded: html.includes(encode.call(NAME)),
				bedEncoded: html.includes(encode.call(BED))
			}));
		';

		return $this->evalNode($script) ?? ['error' => 'node ne rend rien', 'text' => NULL, 'tags' => NULL, 'encoded' => FALSE, 'bedEncoded' => FALSE];

	}

}
?>
