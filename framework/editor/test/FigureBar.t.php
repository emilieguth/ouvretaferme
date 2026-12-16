<?php
namespace editor;

/**
 * La barre d'une figure sélectionnée vit dans le DOM de l'éditeur, et la liste de son menu « Disposition »
 * part dans <body> tant qu'il est ouvert (`Lime.Dropdown.open()`). Le brouillon, pris toutes les cinq
 * secondes, enregistrait le contenu avec cette barre et sans sa liste : récupéré au rechargement, il
 * rendait une barre que `EditorFigure.select()` tient pour déjà dessinée et dont le menu ne s'ouvre plus.
 *
 * Le contenu qui s'enregistre, brouillon ou envoi, se lit par `Editor.getHtml()`. editor.js tourne dans
 * node sur un DOM réduit à ce que `getHtml()`, `EditorDraft` et le glisser d'un média touchent : c'est son
 * code qui s'exécute, et non une relecture du source. Le serveur, lui, ne garde que les enfants qu'il connaît à une figure,
 * et un cas le prouve sur ce que le navigateur postait.
 *
 * La barre d'un média, dessinée au survol (`EditorFormat.displayMedia()`), s'écrit en HTML depuis les attributs du
 * média, qu'un contenu enregistré par un envoi direct garnit à sa guise : une valeur y reste une valeur.
 *
 * Lancement : dev/test package=editor file=FigureBar
 */
class FigureBarTest extends \Test {

	const FIGURE = '<figure data-interactive="true" data-widget="figure"><div class="editor-media" data-type="image" data-xyz="abc"></div></figure>';

	public function testTheDraftOfAnOpenMenuCarriesNoBar(): void {

		$result = $this->play('
			write();
			select(figure);
			openMenu();
			dragOut();
			EditorDraft.save("#news-content");
		');

		$this->assertEquals('<p>Texte ajouté</p>'.self::FIGURE, $result['stored'], 'le brouillon porte le contenu, sans les barres de la figure et du média ni l\'emplacement d\'un média sorti');
		$this->assertEquals(1, $result['boxes'], 'la barre reste à l\'écran pendant ce temps');

	}

	/**
	 * Un brouillon écrit avant `Editor.getHtml()`, menu ouvert : la barre sans sa liste. Récupéré, il ne
	 * rend plus de barre, et `EditorFigure.select()` pourra en dessiner une neuve.
	 */
	public function testARestoredDraftLosesItsBar(): void {

		$result = $this->play('
			write();
			select(figure);
			openMenu();
			const stale = instance.innerHTML;
			fragments[stale] = instance.cloneNode().children;
			sessionStorage.setItem("editor-draft:website-News-content-1", JSON.stringify({html: stale, at: 1}));
			EditorDraft.end("#news-content");
			EditorDraft.start("#news-content", "<p>Texte</p>"+ figure.outerHTML);
		');

		$this->assertTrue(str_contains($result['innerHTML'], 'Texte ajouté'), 'le brouillon est récupéré');
		$this->assertEquals(0, $result['boxes'], 'sans la barre de la figure');
		$this->assertFalse(str_contains($result['innerHTML'], 'dropdown-placeholder'), 'ni l\'emplacement de sa liste');
		$this->assertFalse(str_contains($result['innerHTML'], 'selected'), 'et la figure n\'est plus tenue pour sélectionnée');

	}

	/**
	 * Sortable laisse un emplacement dans la figure qu'un glisser vide de son seul média, pour qu'on puisse
	 * l'y reposer. Au lâcher dans une autre figure, la figure vidée quitte l'écran, et le brouillon ne la
	 * porte pas.
	 */
	public function testAFigureEmptiedByADragLeavesTheScreen(): void {

		$result = $this->play('
			const lone = emptiable();
			drag(lone, () => {
				const moved = lone.qsa(".editor-media")[0];
				moved.remove();
				figure.append(moved);
			});
			EditorDraft.touch("#news-content");
			EditorDraft.save("#news-content");
		');

		$this->assertEquals([2], $result['figures'], 'une seule figure reste, avec les deux médias');
		$this->assertEquals(0, $result['placeholders'], 'sans emplacement de média');
		$this->assertEquals('<p>Texte</p><figure data-interactive="true" data-widget="figure"><div class="editor-media" data-type="image" data-xyz="abc"></div><div class="editor-media" data-type="image" data-xyz="def"></div></figure>', $result['stored'], 'le brouillon ne porte pas la figure vidée');

	}

	public function testAMediaDroppedBackKeepsItsFigure(): void {

		$result = $this->play('
			const lone = emptiable();
			drag(lone, () => {
				const moved = lone.qsa(".editor-media")[0];
				moved.remove();
				figure.append(moved);
			}, () => {
				const moved = figure.qsa(".editor-media")[1];
				moved.remove();
				lone.insertAdjacentElement("afterbegin", moved);
			});
		');

		$this->assertEquals([1, 1], $result['figures'], 'les deux figures restent, chacune avec son média');
		$this->assertEquals(0, $result['placeholders'], 'sans emplacement de média');

	}

	/**
	 * L'emplacement laissé dans la figure vidée est une copie du média glissé, qui porte son image, sa barre
	 * et les classes que Sortable pose sur lui. Il n'en garde que la forme d'un média.
	 */
	public function testThePlaceholderOfADraggedMediaIsEmpty(): void {

		$result = $this->play('
			const lone = emptiable();
			const alone = lone.qsa(".editor-media")[0];
			[new Element("img"), new Element("div", {class: "editor-box-media"}), new Element("span"), new Text("légende du média")].forEach(child => alone.append(child));
			drag(lone, () => {
				alone.remove();
				figure.append(alone);
			}, () => {
				observed = lone.qsa(".editor-media-placeholder").map(placeholder => placeholder.outerHTML);
			});
		');

		$this->assertEquals(['<div class="editor-media editor-media-placeholder" data-type="image" data-xyz="def"></div>'], $result['observed'], 'un seul emplacement, sans les enfants du média ni les classes du glisser');
		$this->assertEquals([2], $result['figures'], 'au lâcher, la figure vidée part comme avant');

	}

	/**
	 * Un brouillon pris pendant un glisser, ou par un editor.js antérieur, porte une figure réduite à sa
	 * légende. Récupéré, il ne la rend pas.
	 */
	public function testARestoredDraftDropsAnEmptiedFigure(): void {

		$result = $this->play('
			const lone = emptiable();
			lone.qsa(".editor-media")[0].remove();
			const stale = instance.innerHTML;
			fragments[stale] = instance.cloneNode().children;
			sessionStorage.setItem("editor-draft:website-News-content-1", JSON.stringify({html: stale, at: 1}));
			lone.remove();
			EditorFigure.reorganizeInstance = reorganizeInstance;
			EditorDraft.end("#news-content");
			EditorDraft.start("#news-content", "<p>Texte</p>"+ figure.outerHTML);
		');

		$this->assertEquals([1], $result['figures'], 'seule la figure qui porte un média est rendue');
		$this->assertFalse(str_contains($result['innerHTML'], 'Légende'), 'la légende part avec sa figure');

	}

	public function testSelectingAFigureLeavesNoDraft(): void {

		$result = $this->play('
			select(figure);
			deselect(figure);
			EditorDraft.instances["#news-content"].dirty = true;
			EditorDraft.save("#news-content");
		');

		$this->assertEquals(NULL, $result['stored'], 'une figure sélectionnée puis quittée n\'est pas une modification');

	}

	public function testAFigureWithoutCaptionCountsAndResizes(): void {

		// Une figure collée peut arriver sans légende (`EditorMutation._figureAccept()`)
		$result = $this->play('
			try {
				EditorFigure.updateCaption(figure);
				EditorFigure.resize("#news-content", figure, "compressed");
				observed = figure.getAttribute("data-size");
			} catch(e) {
				observed = e.message;
			}
		');

		$this->assertEquals('compressed', $result['observed'], 'la légende absente ne bloque ni son compteur ni la disposition');

	}

	public function testTheServerKeepsNoBarFromAPostedFigure(): void {

		$posted = '<p>Texte</p><figure data-interactive="true" data-widget="figure" class="selected"><div class="editor-media" data-type="image" data-w="400" data-h="300" data-url="https://media.example.org/editor/abc.jpg" data-color="#ffffff" data-xyz="abc" data-xyz-w="400" data-xyz-h="300" data-xyz-version="1"></div>'.
			'<div id="figure-1-box-figure" class="editor-box-figure"><div class="editor-box-figure-container"><div><button class="dropdown-toggle editor-box-figure-toggle" data-dropdown="bottom-start"><span class="editor-box-figure-label">Disposition</span></button><div data-dropdown-id="dropdown-3-placeholder" class="dropdown-placeholder"></div></div><a class="editor-action" data-action="figure-move"></a></div></div>'.
			'<div class="editor-box-figcaption"><span class="editor-action">0</span>/400</div>'.
			'<span contenteditable="false"></span></figure>';

		$xml = new XmlLib()->fromHtml($posted, ['acceptFigure' => TRUE]);

		foreach(['box', 'dropdown', 'Disposition', '/400'] as $trace) {
			$this->assertFalse(str_contains($xml, $trace), 'la valeur enregistrée ne porte pas « '.$trace.' » : '.$xml);
		}

		$this->assertTrue(str_contains($xml, '<figure interactive="true"><image '), 'la figure et son image restent : '.$xml);

	}

	/**
	 * Un hash qui ferme son attribut, survolé dans l'éditeur, n'ajoute aucun élément à la barre du média. La barre
	 * s'écrit par `insertAdjacentHTML()`, qui exécuterait le `onerror` d'une image.
	 */
	public function testAHostileHashStaysAValueInTheMediaBar(): void {

		$result = $this->play('
			const hostile = new Element("div", {class: "editor-media", "data-type": "image", "data-xyz": "\\"><img src=jjjjjjjjj onerror=alert(1)>j", "data-xyz-w": "3000", "data-xyz-h": "2000"});
			hostile.dataset = {type: "image"};
			hostile.insertAdjacentHTML = (position, html) => observed = html;
			dom["#figure-2"] = new Element("figure", {id: "figure-2", "data-interactive": "false"}, [hostile]);
			dom["#figure-2"].parentElement = {}; // au premier niveau de l\'éditeur, sans bloc autour
			EditorFormat.displayMedia("#news-content", "#figure-2", hostile);
		');

		$this->assertTrue(str_contains((string)$result['observed'], 'data-action="media-crop"'), 'la barre porte le recadrage, qui lit le hash : '.$result['observed']);
		$this->assertEquals(0, preg_match('/<img[\s\/>]/i', (string)$result['observed']), 'et aucune image : '.$result['observed']);

	}

	/**
	 * Un éditeur qui porte un paragraphe et une figure, puis `$gestures`. `write()` modifie le paragraphe ;
	 * `select()`, `openMenu()` et `dragOut()` posent ce que `EditorFigure.select()`, `EditorFormat`,
	 * `Lime.Dropdown.open()` et `actionMoveMediaOpen()` laissent dans l'éditeur. `emptiable()` ajoute une
	 * figure d'un seul média et sa légende, et `drag()` joue sur elle les rappels que Sortable appelle, un
	 * `onChange` après chaque déplacement donné ; `reorganizeInstance` y est celle d'editor.js, qui retire
	 * une figure sans média. Le DOM ne connaît que les sélecteurs `balise`, `.classe` et
	 * `[attribut="valeur"]`, combinés et séparés par des virgules, précédés au plus de l'identifiant de
	 * l'éditeur, et lève sur tout autre plutôt que de ne rien trouver ; `innerHTML` ne s'y écrit que d'un
	 * fragment déclaré dans `fragments`.
	 */
	private function play(string $gestures): array {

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

				descendants() {
					return [];
				}

			}

			class Element {

				constructor(tag, attributes = {}, children = []) {
					this.tag = tag;
					this.attributes = {...attributes};
					this.children = [];
					this.style = {};
					this.offsetHeight = 0;
					children.forEach(child => this.append(child));
				}

				// Vivant, comme le NodeList du navigateur : un enfant retiré en sort aussitôt
				get childNodes() {
					return this.children;
				}

				getAttribute(name) {
					return this.attributes[name] ?? null;
				}

				setAttribute(name, value) {
					this.attributes[name] = String(value);
				}

				insertAdjacentElement(position, child) {

					if(position !== "afterbegin") {
						throw new Error("position inconnue du DOM du test : "+ position);
					}

					child.parent = this;
					this.children.unshift(child);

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

				removeAttribute(name) {
					delete this.attributes[name];
				}

				matches(selectors) {

					return selectors.split(",").some(selector => {

						const parts = selector.trim().match(/^([a-z]*)(?:\.([a-z-]+))?(?:\[([a-z-]+)="([^"]*)"\])?$/);

						if(parts === null) {
							throw new Error("sélecteur inconnu du DOM du test : "+ selector);
						}

						const [, tag, name, attribute, value] = parts;

						return (
							(tag === "" || tag === this.tag) &&
							(name === undefined || (this.attributes.class ?? "").split(" ").includes(name)) &&
							(attribute === undefined || this.attributes[attribute] === value)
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

				replaceChildren(fragment) {
					this.innerHTML = fragment.html;
				}

				get innerHTML() {
					return this.children.map(child => child.outerHTML).join("");
				}

				set innerHTML(html) {

					if(html === "") {
						this.children = [];
						return;
					}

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

			}

			const fragments = {};

			let observed = null;

			const storage = {};

			const sessionStorage = {
				getItem: key => storage[key] ?? null,
				setItem: (key, value) => storage[key] = value,
				removeItem: key => delete storage[key]
			};

			const media = new Element("div", {class: "editor-media", "data-type": "image", "data-xyz": "abc"});
			const figure = new Element("figure", {"data-interactive": "true", "data-widget": "figure"}, [media]);

			const paragraph = new Element("p", {}, [new Text("Texte")]);

			const instance = new Element("div", {id: "news-content", "data-draft": "website-News-content-1"}, [paragraph, figure]);

			// L\'éditeur d\'une actualité, à figures libres : une photo s\'y prend seule dans sa mosaïque (`data-figure-mosaic`)
			instance.dataset = {draft: "website-News-content-1", draftOwner: "1", figureOnlyImage: "0", figureMosaic: "1"};
			instance.parentElement = {qs: () => null};
			instance.insertAdjacentHTML = () => {};
			instance.dispatchEvent = () => {};

			const dom = {"#news-content": instance};

			// `#news-content` seul, ou suivi d\'un sélecteur cherché dans l\'éditeur
			const find = selector => {

				const [id, ...rest] = selector.split(" ");

				if(dom[id] === undefined) {
					return [];
				}

				return (rest.length === 0) ? [dom[id]] : dom[id].qsa(rest.join(" "));

			};

			const first = (nodes, each) => {

				const node = nodes[0] ?? null;

				if(node !== null && each) {
					each(node);
				}

				return node;

			};

			const sortables = new Map();

			class Sortable {

				constructor(element, options) {
					this.element = element;
					this.options = options;
					sortables.set(element, this);
				}

				static get(element) {
					return sortables.get(element);
				}

				destroy() {
					sortables.delete(this.element);
				}

			}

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

			const context = vm.createContext({
				document: new Proxy({}, {
					get: (target, name) => (name === "createElement") ? (tag => (tag === "template") ? template() : noop) : noop
				}),
				window: noop,
				Lime: noop,
				sessionStorage: sessionStorage,
				CustomEvent: class {},
				setInterval: () => 1,
				clearInterval: () => {},
				Sortable: Sortable,
				GalleryEditor: noop,
				ImageConf: {imageCropRequiredFactor: 1.1},
				getComputedStyle: () => ({paddingBottom: "0px"}),
				qs: (selector, each) => first(find(selector), each),
				qsa: (selector, each) => {
					const nodes = find(selector);
					if(each) {
						nodes.forEach(each);
					}
					return nodes;
				}
			});

			// L\'échappement de lime.js, que la barre d\'un média emploie, sur le String du contexte
			vm.runInContext('.json_encode($this->getEscaping()).', context);

			const {EditorDraft, EditorFigure, EditorFormat, Editor} = vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/framework/editor/static/js/editor.js').', "utf8") +"\n;({EditorDraft, EditorFigure, EditorFormat, Editor})", context);

			const reorganizeInstance = EditorFigure.reorganizeInstance;
			EditorFigure.reorganizeInstance = () => {};
			Editor.labels = {};

			EditorDraft.start("#news-content", instance.innerHTML);

			const toggle = new Element("button", {class: "dropdown-toggle editor-box-figure-toggle", "data-dropdown": "bottom-start"}, [new Text("Disposition")]);
			const list = new Element("div", {class: "dropdown-list editor-box-figure-list"}, [new Element("button", {class: "dropdown-item", "data-action": "resize"})]);

			const select = figure => {
				media.append(new Element("div", {class: "editor-box-media"}));
				figure.append(new Element("div", {id: "figure-1-box-figure", class: "editor-box-figure"}, [
					new Element("div", {class: "editor-box-figure-container"}, [new Element("div", {}, [toggle, list])])
				]));
				figure.append(new Element("div", {class: "editor-box-figcaption"}, [new Text("0/400")]));
				figure.classList.add("selected");
				EditorDraft.touch("#news-content");
			};

			const write = () => {
				paragraph.append(new Text(" ajouté"));
				EditorDraft.touch("#news-content");
			};

			const openMenu = () => {
				list.parent.append(new Element("div", {"data-dropdown-id": "dropdown-3-placeholder", class: "dropdown-placeholder"}));
				list.remove();
			};

			const dragOut = () => {
				figure.append(new Element("div", {class: "editor-media editor-media-placeholder", "data-type": "image"}));
			};

			const emptiable = () => {
				const lone = new Element("figure", {"data-interactive": "true", "data-widget": "figure"}, [
					new Element("div", {class: "editor-media", "data-type": "image", "data-xyz": "def"}),
					new Element("figcaption", {}, [new Text("Légende")])
				]);
				instance.append(lone);
				return lone;
			};

			const drag = (from, ...moves) => {
				EditorFigure.reorganizeInstance = reorganizeInstance;
				EditorFormat.actionMoveMediaOpen("#news-content");
				const options = Sortable.get(from).options;
				const dragged = from.qsa(".editor-media")[0];
				EditorFormat.currentMedia["#news-content"] = dragged;
				options.onStart();
				dragged.classList.add(options.chosenClass);
				dragged.classList.add("sortable-ghost");
				moves.forEach(move => {
					move();
					options.onChange();
				});
				dragged.classList.remove("sortable-ghost");
				dragged.classList.remove(options.chosenClass);
				options.onEnd();
			};

			const deselect = figure => {
				figure.classList.remove("selected");
				figure.qsa(".editor-box-figure, .editor-box-figcaption", box => box.remove());
			};

			'.$gestures.'

			const stored = sessionStorage.getItem("editor-draft:website-News-content-1");

			process.stdout.write(JSON.stringify({
				stored: (stored === null) ? null : JSON.parse(stored).html,
				innerHTML: instance.innerHTML,
				boxes: instance.qsa(".editor-box-figure").length,
				figures: instance.qsa("figure").map(figure => figure.qsa(".editor-media").length),
				placeholders: instance.qsa(".editor-media-placeholder").length,
				observed: observed
			}));
		';

		// Sans résultat, l'échec est déjà dit : les assertions du test échouent ensuite sur des valeurs nulles
		// au lieu de lever sur une clé absente
		return $this->evalNode($script) ?? ['stored' => NULL, 'innerHTML' => '', 'boxes' => NULL, 'figures' => NULL, 'placeholders' => NULL, 'observed' => NULL];

	}

	/**
	 * `String.prototype.encode()` et `attr()`, lus dans lime.js.
	 */
	private function getEscaping(): string {

		$lime = file_get_contents(LIME_DIRECTORY.'/framework/util/static/js/lime.js');

		$start = strpos($lime, 'String.prototype.encode = function() {');
		$end = strpos($lime, 'String.prototype.toFqn = function() {');

		if($start === FALSE or $end === FALSE or $end < $start) {
			throw new \Exception('lime.js ne porte plus String.prototype.encode suivi de String.prototype.toFqn : le test lit l\'échappement entre ces deux repères');
		}

		return substr($lime, $start, $end - $start);

	}

}
?>
