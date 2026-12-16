<?php
namespace learning;

/**
 * Le lecteur d'une leçon montre à côté des étapes une copie de la capture de l'étape choisie
 * (`LearningReader`). Son bouton ouvre en grand (`EditorZoom`) la capture de l'étape, celle de son
 * texte, que le lecteur cache : c'est elle qui porte la section, dont les captures sont les voisines,
 * et le focus revient au bouton. À la souris, un clic sur la copie passe à l'étape suivante, la
 * dernière revenant à la première ; au doigt, il ouvre la capture comme le bouton. Ctrl, Cmd et Maj
 * laissent la copie suivre son lien. La copie n'ouvre rien d'elle-même, `EditorZoom` écoutant
 * `data-zoom` sur toute la page.
 *
 * Le script tourne dans node, sur des nœuds factices qui ne portent que ce que `start()`, `select()`
 * et `move()` lisent, et sur un `EditorZoom` qui note ce qu'on lui demande : c'est le code du lecteur
 * qui s'exécute, et non une relecture du source.
 *
 * Lancement : dev/test package=learning file=ReaderZoom
 */
class ReaderZoomTest extends \Test {

	public function testTheButtonOpensTheCaptureOfTheStep(): void {

		$result = $this->play('
			LearningReader.start(reader);
			click(button);
			observed.opened = opened.map(([element, opener]) => [element === steps[1].media, opener === button]);
			observed.selected = selected();
		');

		$this->assertEquals([[TRUE, TRUE]], $result['opened'], 'le bouton ouvre la capture de l\'étape choisie, et le focus lui reviendra');
		$this->assertEquals(1, $result['selected'], 'le lecteur reste sur l\'étape');

	}

	public function testAClickOnTheCopyGoesToTheNextStep(): void {

		$result = $this->play('
			LearningReader.start(reader);
			observed.copy = capture.children[0].getAttributeNames();
			observed.prevented = click(capture.children[0]).prevented;
			observed.next = selected();
			click(capture.children[0]);
			observed.last = selected();
			click(capture.children[0]);
			observed.first = selected();
			observed.opened = opened.length;
		');

		$this->assertEquals(['href', 'target', 'class'], $result['copy'], 'la copie perd tout ce qui ouvrirait l\'agrandi d\'elle-même');
		$this->assertTrue($result['prevented'], 'le clic ne suit pas le lien');
		$this->assertEquals([2, 3, 1], [$result['next'], $result['last'], $result['first']], 'chaque clic passe à l\'étape suivante qui a une capture, et la dernière revient à la première');
		$this->assertEquals(0, $result['opened'], 'sans ouvrir l\'agrandi');

	}

	public function testAModifiedClickKeepsTheTab(): void {

		$result = $this->play('
			LearningReader.start(reader);
			const copy = capture.children[0];
			observed.prevented = [click(copy, {ctrlKey: true}).prevented, click(copy, {metaKey: true}).prevented, click(copy, {shiftKey: true}).prevented];
			observed.selected = selected();
			observed.opened = opened.length;
		');

		$this->assertEquals([FALSE, FALSE, FALSE], $result['prevented'], 'Ctrl, Cmd et Maj suivent le lien, dans un autre onglet');
		$this->assertEquals([1, 0], [$result['selected'], $result['opened']], 'sans changer d\'étape ni ouvrir l\'agrandi');

	}

	public function testATouchOnTheCopyOpensItsCapture(): void {

		$result = $this->play('
			coarse = true;
			LearningReader.start(reader);
			const copy = capture.children[0];
			click(copy);
			observed.selected = selected();
			LearningReader.select(reader, steps[0]);
			observed.stale = [capture.children[0] === copy, button.hidden];
			click(copy);
			observed.opened = opened.map(([element, opener]) => [element === steps[1].media, opener === copy]);
		');

		$this->assertEquals(1, $result['selected'], 'le doigt ne change pas d\'étape en touchant la capture');
		$this->assertEquals([TRUE, TRUE], $result['stale'], 'une étape sans capture garde la copie de la précédente, sans bouton');
		$this->assertEquals([[TRUE, TRUE], [TRUE, TRUE]], $result['opened'], 'toucher la copie ouvre la capture qu\'elle montre, et le focus lui reviendra');

	}

	/**
	 * Le script part par l'entrée standard de node, la commande ne se compose que de littéraux
	 * (`ShellCommandSentinel`).
	 */
	private function play(string $scenario): array {

		$script = '
			const vm = require("vm");
			const source = require("fs").readFileSync('.json_encode(__DIR__.'/../static/js/learning.js').', "utf8");

			// Un nœud répond à `closest()` pour les sélecteurs qu\'on lui donne, puis à ceux de ses parents.
			class Node {

				constructor(attributes = {}, selectors = []) {
					this.attributes = new Map(Object.entries(attributes));
					this.selectors = selectors;
					this.classes = new Set();
					this.classList = {
						add: name => this.classes.add(name),
						remove: name => this.classes.delete(name),
						contains: name => this.classes.has(name),
						toggle: (name, force) => force ? this.classes.add(name) : this.classes.delete(name)
					};
					this.children = [];
					this.parent = null;
					this.listeners = [];
					this.queries = {};
					this.style = {};
				}

				getAttributeNames() {
					return Array.from(this.attributes.keys());
				}

				removeAttribute(name) {
					this.attributes.delete(name);
				}

				addEventListener(type, listener) {
					this.listeners.push([type, listener]);
				}

				closest(selector) {
					return this.selectors.includes(selector) ? this : (this.parent === null ? null : this.parent.closest(selector));
				}

				matches(selector) {
					return this.selectors.includes(selector);
				}

				qs(selector) {
					return this.queries[selector] ?? null;
				}

				qsa(selector, callback) {
					const nodes = (selector === ":scope > .block-step-media") ? this.children.slice() : (this.queries[selector] ?? []);
					if(callback) {
						nodes.forEach(callback);
					}
					return nodes;
				}

				prepend(node) {
					node.parent = this;
					this.children.unshift(node);
				}

				remove() {
					this.parent.children = this.parent.children.filter(node => node !== this);
				}

				contains(node) {
					return node !== null && (node === this || this.children.some(child => child.contains(node)));
				}

				scrollIntoView() {
				}

				cloneNode() {
					const copy = new Node(Object.fromEntries(this.attributes), [".learning-reader-capture > .block-step-media"]);
					copy.queries["img"] = {complete: true, naturalWidth: 2, naturalHeight: 1, classList: {toggle() {}}};
					return copy;
				}

			}

			const opened = [];
			const EditorZoom = {
				open: (element, opener) => opened.push([element, opener]),
				isModifiedClick: e => (e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0)
			};

			let coarse = false;

			const context = vm.createContext({
				EditorZoom,
				ResizeObserver: class { observe() {} unobserve() {} },
				location: {hash: ""},
				document: {activeElement: null, addEventListener() {}},
				matchMedia: query => ({matches: (query === "(pointer: coarse)") ? coarse : false}),
				getComputedStyle: () => ({position: "static"})
			});
			vm.runInContext(source + ";globalThis.LearningReader = LearningReader;", context);
			const LearningReader = context.LearningReader;

			const reader = new Node({}, [".learning-reader"]);
			const view = new Node();
			const capture = new Node();
			const button = new Node({}, [".learning-reader-zoom"]);

			capture.parent = view;
			view.parent = reader;

			reader.queries[".learning-reader-view"] = view;
			reader.queries[".learning-reader-capture"] = capture;
			reader.queries[".learning-reader-zoom"] = button;

			// La première étape n\'a pas de capture, les trois suivantes en ont une.
			const steps = [null, "a", "b", "c"].map(name => {

				const step = new Node({}, [".util-procedure-substep, .util-procedure-step", ".util-procedure-step"]);
				step.parent = reader;

				step.media = (name === null) ? null : new Node({href: "/block-item/"+ name +".jpg", target: "_blank", class: "block-step-media", "data-zoom": "/block-item/"+ name +".jpg", "data-zoom-label": "Observer", "data-zoom-caption": "2. Pailler"});
				step.queries[":scope > .block-step-media"] = step.media;

				return step;

			});

			reader.queries[LearningReader.STEPS] = steps;

			const selected = () => steps.findIndex(step => step.classList.contains("selected"));

			const click = (target, options = {}) => {
				const event = {target, button: 0, ctrlKey: false, metaKey: false, shiftKey: false, ...options, prevented: false};
				event.preventDefault = () => { event.prevented = true; };
				reader.listeners.filter(([type]) => type === "click").forEach(([, listener]) => listener(event));
				return event;
			};

			const observed = {};

			'.$scenario.'

			process.stdout.write(JSON.stringify(observed));
		';

		return $this->evalNode($script) ?? [];

	}

}
?>
