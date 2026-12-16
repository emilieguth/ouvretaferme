<?php
namespace util;

/**
 * Un appui à côté d'un panneau ne le ferme pas quand une saisie y est en cours (`Lime.Panel.hasInput()`). Un éditeur
 * prérempli, comme les règles d'un salon, n'en est pas une tant qu'il porte le contenu qu'il avait en démarrant
 * (`Editor.isChanged()`) ; un brouillon repris en est une, puisque ce n'est pas ce que le serveur a rendu.
 *
 * editor.js tourne entier dans node, et `hasInput()` est lu dans lime.js : c'est leur code qui s'exécute, sur un DOM
 * réduit à ce que `Editor.startInstance()`, `Editor.getHtml()`, `EditorDraft` et `hasInput()` touchent. L'observateur
 * de mutations et la barre de mise en forme ne tournent pas : le premier n'a pas d'équivalent dans node, la seconde
 * s'écrit dans <body>, hors du contenu que l'éditeur compare.
 *
 * Lancement : dev/test package=util file=PanelInput
 */
class PanelInputTest extends \Test {

	public function testAnIntactPrefilledEditorIsNoInput(): void {

		$result = $this->play('start();');

		$this->assertEquals(FALSE, $result['input'], 'les règles préremplies, laissées telles quelles, laissent le panneau se fermer');

	}

	public function testAWordAddedIsAnInput(): void {

		$result = $this->play('
			start();
			write();
		');

		$this->assertEquals(TRUE, $result['input'], 'un mot ajouté garde le panneau ouvert');

	}

	public function testAnEditorBackToItsStartIsNoInput(): void {

		$result = $this->play('
			start();
			const added = write();
			added.remove();
		');

		$this->assertEquals(FALSE, $result['input'], 'le mot retiré, l\'éditeur revient à son départ');

	}

	/**
	 * Les barres d'une figure sélectionnée vivent dans l'éditeur le temps de la sélection : `Editor.getHtml()` les
	 * retire, comme le `class=""` qu'une figure quittée garde.
	 */
	public function testASelectedFigureIsNoInput(): void {

		$selected = $this->play('
			start();
			select();
		');

		$this->assertEquals(FALSE, $selected['input'], 'une figure sélectionnée n\'est pas une saisie');

		$deselected = $this->play('
			start();
			select();
			deselect();
		');

		$this->assertEquals(FALSE, $deselected['input'], 'ni une figure sélectionnée puis quittée');

	}

	public function testARestoredDraftIsAnInput(): void {

		$result = $this->play('
			const stale = "<p>Soyez courtois et brefs</p>";
			fragments[stale] = [new Element("p", {}, [new Text("Soyez courtois et brefs")])];
			sessionStorage.setItem("editor-draft-owner", "1");
			sessionStorage.setItem("editor-draft:forum-Board-rules-1", JSON.stringify({html: stale, at: 1}));
			start();
		');

		$this->assertEquals(1, $result['bars'], 'le brouillon est repris');
		$this->assertEquals(TRUE, $result['input'], 'et garde le panneau ouvert');

	}

	public function testAnEditorSavedIsNoInputAnyMore(): void {

		$result = $this->play('
			start();
			write();
			EditorDraft.flushForm(form);
		');

		$this->assertEquals(FALSE, $result['input'], 'ce qui vient d\'être enregistré devient le départ');

	}

	/**
	 * Sans départ connu, le doute garde le panneau ouvert : une zone que l'éditeur n'a pas démarrée, ou un éditeur
	 * marqué démarré par un autre chemin que `Editor.startInstance()`.
	 */
	public function testAnEditorWithoutStartFollowsItsContent(): void {

		$filled = $this->play('');

		$this->assertEquals(TRUE, $filled['input'], 'une zone non démarrée qui porte du texte garde le panneau ouvert');

		$empty = $this->play('instance.children = [];');

		$this->assertEquals(FALSE, $empty['input'], 'vide, elle le laisse se fermer');

		$unknown = $this->play('instance.setAttribute("data-started", "1");');

		$this->assertEquals(TRUE, $unknown['input'], 'un éditeur démarré dont le départ est inconnu garde le panneau ouvert');

	}

	public function testATextFieldChangedIsAnInput(): void {

		$intact = $this->play('start();');

		$this->assertEquals(FALSE, $intact['input'], 'le titre laissé tel quel n\'est pas une saisie');

		$changed = $this->play('
			start();
			title.value = "Entraide";
		');

		$this->assertEquals(TRUE, $changed['input'], 'le titre changé en est une, éditeur intact');

	}

	/**
	 * Un panneau qui porte un formulaire, un titre et l'éditeur des règles d'un salon, prérempli d'un paragraphe et
	 * d'une figure, puis `$gestures`. `start()` démarre l'éditeur, `write()` ajoute un mot au paragraphe et le rend,
	 * `select()` et `deselect()` posent et retirent ce que `EditorFigure.select()` laisse dans l'éditeur. Le DOM ne
	 * connaît que les sélecteurs `balise`, `.classe`, `[attribut]` et `[attribut="valeur"]`, combinés et séparés par des
	 * virgules, précédés au plus d'un identifiant, et lève sur tout autre plutôt que de ne rien trouver ; `innerHTML` ne
	 * s'y écrit que d'un fragment déclaré dans `fragments`.
	 */
	private function play(string $gestures): array {

		$lime = file_get_contents(__DIR__.'/../static/js/lime.js');

		$start = strpos($lime, "\n\tstatic hasInput(panel) {");
		$end = ($start === FALSE) ? FALSE : strpos($lime, "\n\t};\n", $start);

		if($this->assertTrue($start !== FALSE and $end !== FALSE, 'lime.js déclare Lime.Panel.hasInput()') === FALSE) {
			return ['input' => NULL, 'bars' => NULL];
		}

		$hasInput = substr($lime, $start, $end - $start + 4);

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const noop = new Proxy(function() {}, {
				get: (target, name) => (name === Symbol.toPrimitive) ? () => "" : noop,
				apply: () => noop,
				construct: () => noop
			});

			class Text {

				constructor(value) {
					this.value = value;
				}

				cloneNode() {
					return new Text(this.value);
				}

				remove() {
					this.parent.children.splice(this.parent.children.indexOf(this), 1);
					this.parent = null;
				}

				get outerHTML() {
					return this.value;
				}

				get textContent() {
					return this.value;
				}

			}

			class Element {

				constructor(tag, attributes = {}, children = []) {

					this.tag = tag;
					this.attributes = {...attributes};
					this.children = [];
					this.parent = null;

					children.forEach(child => this.append(child));

					// `data-xxx-yyy` se lit `dataset.xxxYyy`, comme dans le navigateur
					this.dataset = new Proxy({}, {
						get: (target, name) => this.attributes["data-"+ String(name).replace(/[A-Z]/g, letter => "-"+ letter.toLowerCase())]
					});

				}

				get id() {
					return this.attributes.id;
				}

				get parentElement() {
					return this.parent;
				}

				getAttribute(name) {
					return this.attributes[name] ?? null;
				}

				setAttribute(name, value) {
					this.attributes[name] = String(value);
				}

				removeAttribute(name) {
					delete this.attributes[name];
				}

				append(child) {
					child.parent = this;
					this.children.push(child);
				}

				remove() {
					this.parent.children.splice(this.parent.children.indexOf(this), 1);
					this.parent = null;
				}

				cloneNode() {
					return new Element(this.tag, this.attributes, this.children.map(child => child.cloneNode()));
				}

				get classList() {

					const classes = () => (this.attributes.class ?? "").split(" ").filter(name => name !== "");

					return {
						add: name => this.attributes.class = [...classes().filter(other => other !== name), name].join(" "),
						remove: (...names) => {
							if(this.attributes.class !== undefined) {
								this.attributes.class = classes().filter(other => names.includes(other) === false).join(" ");
							}
						}
					};

				}

				matches(selectors) {

					return selectors.split(",").some(selector => {

						const parts = selector.trim().match(/^([a-z]*)(?:\.([a-z-]+))?(?:\[([a-z-]+)(?:="([^"]*)")?\])?$/);

						if(parts === null) {
							throw new Error("sélecteur inconnu du DOM du test : "+ selector);
						}

						const [, tag, name, attribute, value] = parts;

						return (
							(tag === "" || tag === this.tag) &&
							(name === undefined || (this.attributes.class ?? "").split(" ").includes(name)) &&
							(attribute === undefined || (value === undefined ? this.attributes[attribute] !== undefined : this.attributes[attribute] === value))
						);

					});

				}

				descendants() {
					return this.children.flatMap(child => (child instanceof Element) ? [child, ...child.descendants()] : []);
				}

				qsa(selectors, each) {

					const nodes = this.descendants().filter(node => node.matches(selectors));

					if(each) {
						nodes.forEach(each);
					}

					return nodes;

				}

				qs(selectors, each) {
					return first(this.qsa(selectors), each);
				}

				querySelectorAll(selectors) {
					return this.qsa(selectors);
				}

				querySelector(selectors) {
					return this.qs(selectors);
				}

				replaceChildren(fragment) {
					this.innerHTML = fragment.html;
				}

				get innerHTML() {
					return this.children.map(child => child.outerHTML).join("");
				}

				set innerHTML(html) {

					if(fragments[html] === undefined) {
						throw new Error("fragment non déclaré au DOM du test");
					}

					this.children = [];
					fragments[html].forEach(child => this.append(child.cloneNode()));

				}

				get outerHTML() {
					const attributes = Object.entries(this.attributes).map(([name, value]) => " "+ name +"=\""+ value +"\"").join("");
					return "<"+ this.tag + attributes +">"+ this.innerHTML +"</"+ this.tag +">";
				}

				get textContent() {
					return this.children.map(child => child.textContent).join("");
				}

				// La barre d\'un brouillon repris, seule écrite ainsi sur l\'éditeur
				insertAdjacentHTML() {
					bars++;
				}

				dispatchEvent() {
				}

			}

			const fragments = {};

			let bars = 0;

			const storage = {};

			const sessionStorage = {
				getItem: key => storage[key] ?? null,
				setItem: (key, value) => storage[key] = value,
				removeItem: key => delete storage[key]
			};

			const paragraph = new Element("p", {}, [new Text("Soyez courtois")]);
			const media = new Element("div", {class: "editor-media", "data-type": "image", "data-xyz": "abc"});
			const figure = new Element("figure", {"data-interactive": "true", "data-widget": "figure"}, [media]);

			// Comme le rend `EditorUi` : la zone éditable, non démarrée, avec son brouillon et son compte
			const instance = new Element("div", {contenteditable: "true", id: "forum-rules", "data-draft": "forum-Board-rules-1", "data-draft-owner": "1", "data-started": "0", class: "editor"}, [paragraph, figure]);

			const title = new Element("input", {type: "text", name: "name"});
			title.type = "text";
			title.value = "Annonces";
			title.defaultValue = "Annonces";

			const form = new Element("form", {}, [title, new Element("div", {}, [instance])]);
			const panel = new Element("div", {class: "panel"}, [form]);
			const body = new Element("body", {}, [panel]);

			// Un identifiant seul, ou suivi d\'un sélecteur cherché dessous
			const find = selector => {

				const [id, ...rest] = selector.split(" ");
				const node = body.descendants().find(node => "#"+ node.id === id);

				if(node === undefined) {
					return [];
				}

				return (rest.length === 0) ? [node] : node.qsa(rest.join(" "));

			};

			const first = (nodes, each) => {

				const node = nodes[0] ?? null;

				if(node !== null && each) {
					each(node);
				}

				return node;

			};

			// Le <template> où `EditorDraft` décode un brouillon : il rend le HTML reçu, que le nettoyage de la reprise ne
			// peut pas analyser ici (DraftClean l\'éprouve), et ne le tient jamais pour vide
			const template = () => {

				let html = "";

				return {
					set innerHTML(value) {
						html = value;
					},
					content: {
						// Le fragment que pose `replaceChildren()` : le HTML reçu
						get html() {
							return html;
						},
						childNodes: [],
						querySelector: () => noop,
						querySelectorAll: () => []
					}
				};

			};

			const document = new Proxy({}, {
				get: (target, name) => (name === "createElement") ? (tag => (tag === "input") ? {type: "", value: ""} : ((tag === "template") ? template() : noop)) : noop
			});

			const context = vm.createContext({
				document: document,
				window: noop,
				Lime: noop,
				sessionStorage: sessionStorage,
				CustomEvent: class {},
				setInterval: () => 1,
				clearInterval: () => {},
				GalleryEditor: noop,
				qs: (selector, each) => first(find(selector), each),
				qsa: (selector, each) => {
					const nodes = find(selector);
					if(each) {
						nodes.forEach(each);
					}
					return nodes;
				}
			});

			const {Editor, EditorDraft, EditorFormat, EditorMutation} = vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/framework/editor/static/js/editor.js').', "utf8") +"\n;({Editor, EditorDraft, EditorFormat, EditorMutation})", context);

			const Panel = vm.runInContext("(class {"+ '.json_encode($hasInput).' +"})", context);

			EditorMutation.observe = () => {};
			EditorFormat.start = () => {};
			Editor.labels = {};

			const start = () => Editor.startInstance("#forum-rules");

			const write = () => {
				const added = new Text(" et brefs");
				paragraph.append(added);
				return added;
			};

			const select = () => {
				media.append(new Element("div", {class: "editor-box-media"}));
				figure.append(new Element("div", {id: "figure-1-box-figure", class: "editor-box-figure"}));
				figure.append(new Element("div", {class: "editor-box-figcaption"}, [new Text("0/400")]));
				figure.classList.add("selected");
			};

			const deselect = () => {
				figure.classList.remove("selected");
				figure.qsa(".editor-box-figure, .editor-box-figcaption", box => box.remove());
				media.qsa(".editor-box-media", box => box.remove());
			};

			'.$gestures.'

			process.stdout.write(JSON.stringify({
				input: Panel.hasInput(panel),
				bars: bars
			}));
		';

		// Sans résultat, l'échec est déjà dit : les assertions du test échouent ensuite sur des valeurs nulles
		// au lieu de lever sur une clé absente
		return $this->evalNode($script) ?? ['input' => NULL, 'bars' => NULL];

	}

}
?>
