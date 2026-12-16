<?php
namespace main;

/**
 * Le compteur des requêtes en vol de MainJuiciness (juiciness.js) monte à `ajaxBeforeFetch` et descend à
 * `ajaxAfterFetch`, deux événements émis par ajax.js. Un voile ne part que lorsqu'il revient à 0 : une
 * réponse dont le rendu lève sans émettre `ajaxAfterFetch` le laisserait à 1, et plus aucun voile ne
 * partirait de la page jusqu'au prochain chargement complet.
 *
 * ajax.js et juiciness.js tournent dans node, sur un document factice qui ne porte que ce que leur
 * chargement et une requête lisent : c'est leur code qui s'exécute, et non une relecture du source. Le
 * réseau est remplacé par une réponse fixe, qui remplace un nœud (`qs(…)->outerHtml(…)`). Son rendu lève
 * comme un onrender qui casse : `renderOuter()` remonte l'exception de `parseRender()`, qui n'a pas de
 * `try`. Une instruction de fenêtre (`js()`) ne convient pas : ajax.js la rend dans sa propre promesse,
 * dont l'échec n'atteint pas la requête.
 *
 * Lancement : dev/test package=main file=Juiciness
 */
class JuicinessTest extends \Test {

	public function testInstructionThatThrows(): void {

		foreach(['Query', 'Navigation'] as $request) {

			$result = $this->request($request, TRUE);

			$this->assertEquals(['ajaxBeforeFetch', 'ajaxAfterFetch'], $result['events'], $request.' : la réponse qui lève referme la requête qu\'elle a ouverte');
			$this->assertEquals(TRUE, $result['failed'], $request.' : la requête dont le rendu lève est comptée en échec');
			$this->assertEquals(0, $result['inFlight'], $request.' : le compteur revient à 0 après une instruction qui lève');
			$this->assertEquals('rendu cassé', $result['error'], $request.' : l\'erreur du rendu remonte, elle n\'est pas avalée');

		}

	}

	public function testInstructionThatSucceeds(): void {

		foreach(['Query', 'Navigation'] as $request) {

			$result = $this->request($request, FALSE);

			$this->assertEquals(['ajaxBeforeFetch', 'ajaxAfterFetch'], $result['events'], $request);
			$this->assertEquals(FALSE, $result['failed'], $request);
			$this->assertEquals(0, $result['inFlight'], $request);
			$this->assertEquals('', $result['error'], $request.' : une réponse rendue sans erreur n\'en fait remonter aucune');

		}

	}

	/**
	 * Trois cartes voisines retirées par une même réponse, puis une instruction qui vise l'une d'elles par
	 * son identifiant, comme une vue qui retire puis remplace. Chaque carte vit dans sa propre bande
	 * positionnée, comme une ligne de la frise d'une série, et la page factice reflue à chaque retrait : une
	 * bande vidée se replie et les suivantes remontent. Deux défauts poseraient les copies trop haut : une
	 * carte mesurée après le retrait d'une voisine (l'annonce avant toute instruction l'évite), et une copie
	 * placée d'après la position de sa bande au moment de l'annonce (la bande se mesure au moment d'écrire).
	 */
	public function testVanish(): void {

		$result = $this->vanish(FALSE);

		$this->assertEquals('', $result['error'], 'le rendu ne lève pas');
		$this->assertEquals(['card-4'], $result['remaining'], 'les trois cartes quittent la liste dans leur instruction');
		$this->assertEquals(0, $result['found'], 'aucune copie ne répond à l\'identifiant d\'une carte retirée');
		$this->assertEquals([100, 140, 180], $result['tops'], 'chaque copie est posée à la place qu\'avait sa carte dans la fenêtre, alors que sa bande est remontée');
		$this->assertEquals([[], [], []], $result['identifiers'], 'une copie ne porte ni id, ni name, ni for, ni data-ajax, elle ni ses enfants');
		$this->assertEquals([TRUE, TRUE, TRUE], $result['inert'], 'une copie est inerte');
		$this->assertEquals('table', $result['tableCopies'], 'une ligne de tableau part sans copie');
		$this->assertEquals([], $result['afterEnd'], 'une copie se retire à la fin de son animation');
		$this->assertEquals(0, $result['inFlight']);

		$this->assertEquals(['copie item-1', 'copie item-2', 'item-3', 'copie item-4', 'copie item-5'], $result['itemsOrder'], 'chaque copie est posée à la place de son nœud dans son parent, et deux voisins partis ensemble gardent leur ordre, qu\'ils soient retirés dans l\'ordre de la page ou à rebours');
		$this->assertEquals(['line-3', 'copie line-1'], $result['linesOrder'], 'une copie dont le voisin est parti sans copie va en dernier dans son parent');
		$this->assertEquals(['', '', 'copie solo-1'], $result['wrapOrder'], 'une copie dont le parent est parti dans la même réponse va dans le bloc conteneur');
		$this->assertEquals(['item-1' => 600, 'item-2' => 640, 'item-4' => 720, 'item-5' => 760, 'line-1' => 800, 'solo-1' => 920], $result['placeTops'], 'la copie posée dans son parent garde les coordonnées du nœud, mesurées sur le bloc conteneur');

	}

	/**
	 * Dans un onglet caché, requestAnimationFrame attend le retour sur l'onglet : une copie posée alors
	 * paraitrait d'un coup, sur des mesures périmées. Les cartes partent sèches.
	 */
	public function testVanishInHiddenTab(): void {

		$result = $this->vanish(TRUE);

		$this->assertEquals('', $result['error'], 'le rendu ne lève pas');
		$this->assertEquals(['card-4'], $result['remaining'], 'les trois cartes quittent la liste');
		$this->assertEquals([], $result['tops'], 'aucune copie n\'est posée dans un onglet caché');

	}

	/**
	 * Le repli (data-vanish-collapse), par le même chemin d'ajax.js. La page factice reprend la pile du
	 * planning : des blocs dans une grille d'une colonne à écart de 20, chacun porteur de ses cartes. Une
	 * carte du milieu d'un bloc part, puis la seule carte d'un autre bloc et ce bloc vidé, dans l'ordre de la
	 * réponse du planning. À côté, une grille de deux colonnes, où le repli ne rendrait la place qu'à une
	 * rangée, et une carte dont le parent part sans copie : ces deux-là gardent le fondu.
	 */
	public function testVanishCollapse(): void {

		$result = $this->vanishCollapse();

		$this->assertEquals('', $result['error'], 'le rendu ne lève pas');
		$this->assertEquals(['card-1a', 'repli card-1b', 'card-1c'], $result['blockOrder'], 'la copie qui se replie est posée dans le flux, à la place de sa carte');
		$this->assertEquals(['height' => '40px', 'overflow' => 'hidden', 'position' => NULL, 'inert' => TRUE], $result['cardCopy'], 'la copie qui se replie part de la hauteur du nœud, sans position, et reste inerte');
		$this->assertEquals(['block-1', 'repli block-2', 'block-3'], $result['pileOrder'], 'le bloc vidé laisse sa propre copie, qui se replie');
		$this->assertEquals(['card-2'], $result['blockCopyCards'], 'la copie du bloc porte celle de la carte retirée avec lui');
		$this->assertEquals(1, $result['card2Copies'], 'la carte partie avec son bloc n\'a pas de copie à elle');
		$this->assertEquals([['block-3', 'marginTop', ['0px', '-20px'], 250, 'cubic-bezier(0.2, 0.8, 0.3, 1)', 'add']], $result['animations'], 'l\'écart de la grille se rend par le bloc qui suit, à la durée et sur la courbe du repli ; un parent en bloc n\'en a pas à rendre');
		$this->assertEquals(['fondu m-1', 'm-2'], $result['multiOrder'], 'dans une grille de plusieurs colonnes, le nœud part en fondu');
		$this->assertEquals(['fondu solo-1'], $result['soloCopies'], 'une carte dont le parent part sans copie part en fondu');
		$this->assertEquals(['repli r-1', 'r-2', 'r-3', 'r-5', 'fondu r-4'], $result['rowsOrder'], 'le premier nœud dont le voisin est redessiné garde la tête ; celui dont les deux voisins sont redessinés part en fondu, faute de place à reprendre');
		$this->assertEquals(['p-1', 'p-2', 'repli p-3', 'repli p-4', 'p-5'], $result['pairOrder'], 'deux voisins qui partent ensemble se replient à leur place, le suivant du second redessiné');
		$this->assertEquals(['f-1', 'f-2', 'repli f-3', 'f-5', 'fondu f-4'], $result['pairFadeOrder'], 'une copie qui se replie ne prend pas pour repère la copie en fondu de son voisin, posée hors du flux');
		$this->assertEquals(['repli card-1b', 'repli r-1', 'repli p-3', 'repli p-4', 'repli f-3'], $result['afterEnd'], 'une copie qui se replie se retire à sa fin d\'animation, pas à celle d\'une autre');
		$this->assertEquals(TRUE, $result['cancelled'], 'la marge du voisin revient à la fin de la copie');

	}

	/**
	 * La porte des packages : un script qui a changé un nœud sans requête l'éclaire tout de suite, même
	 * pendant qu'une autre requête est en vol, et le voile se retire à sa propre fin d'animation, pas à
	 * celle d'un enfant.
	 */
	public function testFlash(): void {

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const makeNode = () => {
				const node = {classes: new Set(), listeners: []};
				node.classList = {
					add: name => node.classes.add(name),
					remove: name => node.classes.delete(name),
					contains: name => node.classes.has(name)
				};
				node.addEventListener = (type, listener) => node.listeners.push(listener);
				node.removeEventListener = (type, listener) => node.listeners = node.listeners.filter(item => item !== listener);
				node.end = (target, animationName) => node.listeners.slice().forEach(listener => listener({target, animationName}));
				return node;
			};

			const context = vm.createContext({document: {addEventListener: () => {}}});
			vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/main/main/static/js/juiciness.js').', "utf8") + ";globalThis.MainJuiciness = MainJuiciness;", context);

			const row = makeNode();
			const child = makeNode();

			context.MainJuiciness.inFlight = 1;
			context.MainJuiciness.flash(row);
			const during = Array.from(row.classes);

			context.MainJuiciness.flash(row);
			const listenersAfterSecondCall = row.listeners.length;

			row.end(child, "util-celebrate-spill");
			const afterChild = Array.from(row.classes);

			row.end(row, "util-flash");

			process.stdout.write(JSON.stringify({
				during,
				listenersAfterSecondCall,
				afterChild,
				afterEnd: Array.from(row.classes),
				listeners: row.listeners.length
			}));
		';

		$result = $this->runNode($script, ['during', 'listenersAfterSecondCall', 'afterChild', 'afterEnd', 'listeners']);

		$this->assertEquals(['util-flash'], $result['during'], 'le voile se pose tout de suite, même avec une requête en vol');
		$this->assertEquals(1, $result['listenersAfterSecondCall'], 'un second appel pendant le voile ne le relance pas');
		$this->assertEquals(['util-flash'], $result['afterChild'], 'la fin d\'animation d\'un enfant ne retire pas le voile');
		$this->assertEquals([], $result['afterEnd'], 'le voile se retire à sa propre fin d\'animation');
		$this->assertEquals(0, $result['listeners'], 'l\'écouteur part avec le voile');

	}

	private function vanish(bool $hidden): array {

		$response = json_encode(['__instructions' => [
			['qs', '#card-1', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#card-2', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#card-3', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#row-1', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#card-2', [['outerHtml', ['<div id="card-2"></div>']]]],
			['qs', '#item-2', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#item-1', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#item-4', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#item-5', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#line-1', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#line-2', [['remove', [[]]]]],
			['qs', '#solo-1', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#band-solo', [['remove', [[]]]]],
		]]);

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			class CustomEvent extends Event {
				constructor(name, options = {}) {
					super(name, options);
					this.detail = options.detail;
					this.bubbles_ = options.bubbles === true;
				}
			}

			class FakeElement {

				constructor(tag, attributes = {}, children = []) {
					this.tag = tag;
					this.attributeMap = new Map(Object.entries(attributes));
					this.children = [];
					this.parentElement = null;
					this.style = {};
					this.listeners = {};
					this.position = "static";
					this.classes = new Set();
					this.classList = {
						add: (...names) => names.forEach(name => this.classes.add(name)),
						remove: (...names) => names.forEach(name => this.classes.delete(name)),
						contains: name => this.classes.has(name)
					};
					this.clientTop = 0;
					this.clientLeft = 0;
					this.scrollTop = 0;
					this.scrollLeft = 0;
					children.forEach(child => this.append(child));
				}

				get id() { return this.attributeMap.get("id") ?? ""; }
				get attributes() { return Array.from(this.attributeMap.keys()).map(name => ({name})); }
				getAttribute(name) { return this.attributeMap.get(name) ?? null; }
				setAttribute(name, value) { this.attributeMap.set(name, value); }
				removeAttribute(name) { this.attributeMap.delete(name); }

				get parentNode() { return this.parentElement; }

				get nextSibling() {
					if(this.parentElement === null) {
						return null;
					}
					const siblings = this.parentElement.children;
					return siblings[siblings.indexOf(this) + 1] ?? null;
				}

				insertBefore(child, reference) {
					child.parentElement = this;
					this.children.splice(this.children.indexOf(reference), 0, child);
				}

				get isConnected() {
					let node = this;
					while(node.parentElement !== null) { node = node.parentElement; }
					return node === document;
				}

				append(child) {
					child.parentElement = this;
					this.children.push(child);
				}

				remove() {
					if(this.parentElement !== null) {
						this.parentElement.children = this.parentElement.children.filter(child => child !== this);
						this.parentElement = null;
					}
				}

				descendants() {
					return this.children.flatMap(child => [child, ...child.descendants()]);
				}

				querySelectorAll(selector) {
					return (selector === "*") ? this.descendants() : [];
				}

				matches(selector) {
					return selector.split(",").map(item => item.trim()).includes(this.tag);
				}

				cloneNode() {
					const copy = new FakeElement(this.tag, Object.fromEntries(this.attributeMap), this.children.map(child => child.cloneNode()));
					this.classes.forEach(name => copy.classes.add(name));
					return copy;
				}

				// Une mise en page en colonne : une carte mesure 40, une enveloppe la somme de ce qu elle porte dans le
				// flux, une copie en position absolue rien. Une enveloppe vidée se replie et celles d en dessous
				// remontent, comme les bandes de la frise d une série.
				flowHeight() {
					if(this.style.position === "absolute") {
						return 0;
					}
					return ["section", "ul"].includes(this.tag) ? this.children.reduce((sum, child) => sum + child.flowHeight(), 0) : 40;
				}

				getBoundingClientRect() {
					if(this.box) {
						return this.box;
					}
					const parent = this.parentElement.getBoundingClientRect();
					const siblings = this.parentElement.children;
					const above = siblings.slice(0, siblings.indexOf(this)).reduce((sum, sibling) => sum + sibling.flowHeight(), 0);
					return {top: parent.top + above, left: parent.left, width: 300, height: this.flowHeight()};
				}

				renderOuter(html) {
					const replacement = new FakeElement("div", {id: html.match(/id="([^"]+)"/)[1]});
					const index = this.parentElement.children.indexOf(this);
					replacement.parentElement = this.parentElement;
					this.parentElement.children[index] = replacement;
					this.parentElement = null;
					return replacement;
				}

				addEventListener(type, listener) {
					(this.listeners[type] ??= []).push(listener);
				}

				removeEventListener(type, listener) {
					this.listeners[type] = (this.listeners[type] ?? []).filter(item => item !== listener);
				}

				dispatchEvent(event) {
					Object.defineProperty(event, "target", {value: this, configurable: true});
					let node = this;
					do {
						(node.listeners[event.type] ?? []).slice().forEach(listener => listener(event));
						node = node.parentElement;
					} while(node !== null && event.bubbles_);
					return true;
				}

			}

			const document = new FakeElement("#document");
			document.delegateEventListener = () => {};
			document.hidden = '.($hidden ? 'true' : 'false').';
			document.body = new FakeElement("body");
			document.append(document.body);

			const cards = [1, 2, 3, 4].map(rank => new FakeElement("div", {id: "card-"+ rank, "data-ajax": "/carte"}, [
				new FakeElement("input", {name: "done", id: "done-"+ rank}),
				new FakeElement("label", {for: "done-"+ rank})
			]));
			const bands = cards.map(card => new FakeElement("section", {}, [card]));
			bands.forEach(band => band.position = "relative");
			const list = new FakeElement("div", {}, bands);
			list.box = {top: 100, left: 20, width: 300, height: 160};
			document.body.append(list);
			document.body.box = {top: 0, left: 0, width: 1000, height: 1000};

			// Une liste statique dans une enveloppe positionnée : le parent d une carte n est pas son bloc conteneur.
			const item = (prefix, rank) => new FakeElement("div", {id: prefix +"-"+ rank, "data-card": prefix +"-"+ rank});
			const items = new FakeElement("ul", {}, [1, 2, 3, 4, 5].map(rank => item("item", rank)));
			const lines = new FakeElement("ul", {}, [1, 2, 3].map(rank => item("line", rank)));
			const bandSolo = new FakeElement("section", {id: "band-solo"}, [item("solo", 1)]);
			const wrap = new FakeElement("div", {}, [items, lines, bandSolo]);
			wrap.position = "relative";
			wrap.box = {top: 600, left: 20, width: 300, height: 400};
			document.body.append(wrap);

			const table = new FakeElement("table", {}, [new FakeElement("tr", {id: "row-1"})]);
			table.box = {top: 400, left: 0, width: 300, height: 40};
			document.body.append(table);

			const frames = [];

			const context = vm.createContext({
				window: {scrollY: 0, scrollX: 0, addEventListener() {}},
				document,
				CustomEvent,
				Event,
				Element: FakeElement,
				HTMLFormElement: class {submit() {}},
				Headers,
				URLSearchParams,
				Promise,
				setTimeout,
				clearTimeout,
				console: {log: () => {}},
				Lime: {},
				requestAnimationFrame: callback => frames.push(callback),
				getComputedStyle: node => ({
					position: node.position,
					transform: "none",
					filter: "none",
					contain: "none",
					gridTemplateColumns: "none",
					animationName: node.classList.contains("util-vanish") ? "util-vanish" : "none"
				}),
				qs: (selector, callback) => {
					const node = document.descendants().find(item => "#"+ item.id === selector) ?? null;
					return (node !== null && callback) ? callback(node) : node;
				},
				fetch: () => Promise.resolve({ok: true, headers: new Headers(), text: () => Promise.resolve('.json_encode($response).')})
			});

			vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/framework/util/static/js/ajax.js').', "utf8") + ";globalThis.Ajax = Ajax;", context);
			vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/main/main/static/js/juiciness.js').', "utf8") + ";globalThis.MainJuiciness = MainJuiciness;", context);

			let error = "";

			process.on("unhandledRejection", reason => {
				error = reason instanceof Error ? reason.message : String(reason);
			});

			new context.Ajax.Query().method("get").url("/juiciness").fetch().catch(() => {});

			setTimeout(() => {

				frames.splice(0).forEach(callback => callback());

				const copies = bands.flatMap(band => band.children.filter(child => child.classList.contains("util-vanish")));
				const remaining = bands.flatMap(band => band.children.filter(child => child.classList.contains("util-vanish") === false).map(child => child.id));
				const identifiers = copies.map(copy => [copy, ...copy.descendants()].flatMap(node => node.attributes.map(attribute => attribute.name)).filter(name => ["id", "name", "for"].includes(name) || name.startsWith("data-ajax")));

				const name = node => node.classList.contains("util-vanish") ? "copie "+ node.getAttribute("data-card") : node.id;
				const wrapCopies = [items, lines, wrap].flatMap(parent => parent.children).filter(node => node.classList.contains("util-vanish"));

				const result = {
					itemsOrder: items.children.map(name),
					linesOrder: lines.children.map(name),
					wrapOrder: wrap.children.map(name),
					placeTops: wrapCopies.map(copy => ({[copy.getAttribute("data-card")]: 600 + parseFloat(copy.style.top)})).reduce((all, one) => Object.assign(all, one), {}),
					error,
					remaining,
					found: document.descendants().filter(node => node.id === "card-2").length,
					tops: copies.map(copy => copy.parentElement.getBoundingClientRect().top + parseFloat(copy.style.top)),
					identifiers,
					inert: copies.map(copy => copy.getAttribute("inert") !== null),
					tableCopies: table.children.length === 0 && document.body.children.every(child => child.classList.contains("util-vanish") === false) ? "table" : "copie",
					inFlight: context.MainJuiciness.inFlight
				};

				copies.forEach(copy => {
					const event = new CustomEvent("animationend");
					event.animationName = "util-vanish";
					copy.dispatchEvent(event);
				});

				result.afterEnd = bands.flatMap(band => band.children).filter(child => child.classList.contains("util-vanish")).map(child => child.tag);

				process.stdout.write(JSON.stringify(result));

			}, 100);
		';

		return $this->runNode($script, ['itemsOrder', 'linesOrder', 'wrapOrder', 'placeTops', 'error', 'remaining', 'found', 'tops', 'identifiers', 'inert', 'tableCopies', 'afterEnd', 'inFlight']);

	}

	private function vanishCollapse(): array {

		$response = json_encode(['__instructions' => [
			['qs', '#card-1b', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#card-2', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#block-2', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#m-1', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#solo-1', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#band', [['remove', [[]]]]],
			['qs', '#r-2', [['outerHtml', ['<div id="r-2"></div>']]]],
			['qs', '#r-3', [['outerHtml', ['<div id="r-3"></div>']]]],
			['qs', '#r-5', [['outerHtml', ['<div id="r-5"></div>']]]],
			['qs', '#r-1', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#r-4', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#p-5', [['outerHtml', ['<div id="p-5"></div>']]]],
			['qs', '#p-3', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#p-4', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#f-5', [['outerHtml', ['<div id="f-5"></div>']]]],
			['qs', '#f-3', [['remove', [['vanish' => TRUE]]]]],
			['qs', '#f-4', [['remove', [['vanish' => TRUE]]]]],
		]]);

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			class CustomEvent extends Event {
				constructor(name, options = {}) {
					super(name, options);
					this.detail = options.detail;
					this.bubbles_ = options.bubbles === true;
				}
			}

			const animations = [];

			// Un élément porte son style calculé (computed) ; une copie le reprend de son nœud.
			class FakeElement {

				constructor(tag, attributes = {}, computed = {}, children = []) {
					this.tag = tag;
					this.attributeMap = new Map(Object.entries(attributes));
					this.computed = {position: "static", float: "none", display: "block", rowGap: "normal", flexDirection: "row", flexWrap: "nowrap", gridAutoFlow: "row", gridTemplateColumns: "none", ...computed};
					this.children = [];
					this.parentElement = null;
					this.style = {};
					this.listeners = {};
					this.classes = new Set();
					this.classList = {
						add: (...names) => names.forEach(name => this.classes.add(name)),
						remove: (...names) => names.forEach(name => this.classes.delete(name)),
						contains: name => this.classes.has(name)
					};
					this.clientTop = 0;
					this.clientLeft = 0;
					this.scrollTop = 0;
					this.scrollLeft = 0;
					children.forEach(child => this.append(child));
				}

				get id() { return this.attributeMap.get("id") ?? ""; }
				get attributes() { return Array.from(this.attributeMap.keys()).map(name => ({name})); }
				getAttribute(name) { return this.attributeMap.get(name) ?? null; }
				setAttribute(name, value) { this.attributeMap.set(name, value); }
				removeAttribute(name) { this.attributeMap.delete(name); }

				get parentNode() { return this.parentElement; }

				sibling(offset) {
					if(this.parentElement === null) {
						return null;
					}
					const siblings = this.parentElement.children;
					return siblings[siblings.indexOf(this) + offset] ?? null;
				}

				get nextSibling() { return this.sibling(1); }
				get previousSibling() { return this.sibling(-1); }
				get nextElementSibling() { return this.sibling(1); }
				get previousElementSibling() { return this.sibling(-1); }

				get isConnected() {
					let node = this;
					while(node.parentElement !== null) { node = node.parentElement; }
					return node === document;
				}

				contains(other) {
					for(let node = other; node !== null; node = node.parentElement) {
						if(node === this) {
							return true;
						}
					}
					return false;
				}

				insertBefore(child, reference) {
					child.parentElement = this;
					this.children.splice(this.children.indexOf(reference), 0, child);
				}

				after(child) {
					child.parentElement = this.parentElement;
					this.parentElement.children.splice(this.parentElement.children.indexOf(this) + 1, 0, child);
				}

				append(child) {
					child.parentElement = this;
					this.children.push(child);
				}

				prepend(child) {
					child.parentElement = this;
					this.children.unshift(child);
				}

				remove() {
					if(this.parentElement !== null) {
						this.parentElement.children = this.parentElement.children.filter(child => child !== this);
						this.parentElement = null;
					}
				}

				descendants() {
					return this.children.flatMap(child => [child, ...child.descendants()]);
				}

				querySelectorAll(selector) {
					return (selector === "*") ? this.descendants() : [];
				}

				matches(selector) {
					return selector.split(",").map(item => item.trim()).some(item => item.startsWith("[") ? this.attributeMap.has(item.slice(1, -1)) : item === this.tag);
				}

				cloneNode() {
					const copy = new FakeElement(this.tag, Object.fromEntries(this.attributeMap), this.computed, this.children.map(child => child.cloneNode()));
					this.classes.forEach(name => copy.classes.add(name));
					return copy;
				}

				getBoundingClientRect() {
					return {top: 0, left: 0, width: 300, height: 40};
				}

				renderOuter(html) {
					const replacement = new FakeElement("div", {id: html.match(/id="([^"]+)"/)[1]});
					const index = this.parentElement.children.indexOf(this);
					replacement.parentElement = this.parentElement;
					this.parentElement.children[index] = replacement;
					this.parentElement = null;
					return replacement;
				}

				animate(keyframes, options) {
					const animation = {target: this, keyframes, options, cancelled: false, finished: new Promise(() => {}), cancel() { this.cancelled = true; }};
					animations.push(animation);
					return animation;
				}

				addEventListener(type, listener) {
					(this.listeners[type] ??= []).push(listener);
				}

				removeEventListener(type, listener) {
					this.listeners[type] = (this.listeners[type] ?? []).filter(item => item !== listener);
				}

				dispatchEvent(event) {
					Object.defineProperty(event, "target", {value: this, configurable: true});
					let node = this;
					do {
						(node.listeners[event.type] ?? []).slice().forEach(listener => listener(event));
						node = node.parentElement;
					} while(node !== null && event.bubbles_);
					return true;
				}

			}

			const document = new FakeElement("#document");
			document.delegateEventListener = () => {};
			document.hidden = false;
			document.body = new FakeElement("body");
			document.append(document.body);

			const card = (id, collapse = true) => new FakeElement("div", collapse ? {id, "data-card": id, "data-vanish-collapse": ""} : {id, "data-card": id});
			const block = (id, cards) => new FakeElement("div", {id, "data-card": id, "data-vanish-collapse": ""}, {}, cards);

			const pile = new FakeElement("div", {}, {display: "grid", gridTemplateColumns: "300px", rowGap: "20px"}, [
				block("block-1", [card("card-1a"), card("card-1b"), card("card-1c")]),
				block("block-2", [card("card-2")]),
				block("block-3", [card("card-3")])
			]);
			const multi = new FakeElement("div", {}, {display: "grid", gridTemplateColumns: "100px 100px", rowGap: "20px"}, [card("m-1"), card("m-2")]);
			const band = new FakeElement("div", {id: "band"}, {}, [card("solo-1")]);

			// Des voisins que la même réponse redessine : r-1 garde la tête, r-4 n a plus rien qui dise sa place.
			const rows = new FakeElement("div", {}, {}, [1, 2, 3, 4, 5].map(rank => card("r-"+ rank)));

			// Deux voisins qui partent ensemble, le suivant du second redessiné : p-4 se replie aussi, f-4 part en
			// fondu, et la copie de f-3 ne prend pas la sienne, posée en dernier, pour repère.
			const pair = new FakeElement("div", {}, {}, [1, 2, 3, 4, 5].map(rank => card("p-"+ rank)));
			const pairFade = new FakeElement("div", {}, {}, [1, 2, 3, 4, 5].map(rank => card("f-"+ rank, rank !== 4)));

			[pile, multi, band, rows, pair, pairFade].forEach(node => document.body.append(node));

			const blockOne = pile.children[0];

			const context = vm.createContext({
				window: {scrollY: 0, scrollX: 0, addEventListener() {}},
				document,
				CustomEvent,
				Event,
				Element: FakeElement,
				HTMLFormElement: class {submit() {}},
				Headers,
				URLSearchParams,
				Promise,
				setTimeout,
				clearTimeout,
				console: {log: () => {}},
				Lime: {},
				requestAnimationFrame: callback => frames.push(callback),
				getComputedStyle: node => {
					const name = ["util-vanish-collapse", "util-vanish"].find(item => node.classList.contains(item)) ?? "none";
					return {
						...node.computed,
						transform: "none",
						filter: "none",
						contain: "none",
						animationName: name,
						animationDuration: name === "util-vanish-collapse" ? "0.25s" : "0.15s",
						animationTimingFunction: "cubic-bezier(0.2, 0.8, 0.3, 1)"
					};
				},
				qs: (selector, callback) => {
					const node = document.descendants().find(item => "#"+ item.id === selector) ?? null;
					return (node !== null && callback) ? callback(node) : node;
				},
				fetch: () => Promise.resolve({ok: true, headers: new Headers(), text: () => Promise.resolve('.json_encode($response).')})
			});

			const frames = [];

			vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/framework/util/static/js/ajax.js').', "utf8") + ";globalThis.Ajax = Ajax;", context);
			vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/main/main/static/js/juiciness.js').', "utf8") + ";globalThis.MainJuiciness = MainJuiciness;", context);

			let error = "";

			process.on("unhandledRejection", reason => {
				error = reason instanceof Error ? reason.message : String(reason);
			});

			new context.Ajax.Query().method("get").url("/juiciness").fetch().catch(() => {});

			setTimeout(() => {

				frames.splice(0).forEach(callback => callback());

				const name = node => node.classList.contains("util-vanish-collapse") ? "repli "+ node.getAttribute("data-card") : (node.classList.contains("util-vanish") ? "fondu "+ node.getAttribute("data-card") : node.id);
				const copies = document.descendants().filter(node => node.classList.contains("util-vanish-collapse") || node.classList.contains("util-vanish"));
				const cardCopy = blockOne.children[1];
				const blockCopy = pile.children[1];

				const result = {
					error,
					blockOrder: blockOne.children.map(name),
					cardCopy: {height: cardCopy.style.height ?? null, overflow: cardCopy.style.overflow ?? null, position: cardCopy.style.position ?? null, inert: cardCopy.getAttribute("inert") !== null},
					pileOrder: pile.children.map(name),
					blockCopyCards: blockCopy.children.map(node => node.getAttribute("data-card")),
					card2Copies: document.descendants().filter(node => node.getAttribute("data-card") === "card-2").length,
					animations: animations.map(({target, keyframes, options}) => [target.id, Object.keys(keyframes[0])[0], keyframes.map(frame => Object.values(frame)[0]), options.duration, options.easing, options.composite]),
					multiOrder: multi.children.map(name),
					soloCopies: copies.filter(node => node.getAttribute("data-card") === "solo-1").map(name),
					rowsOrder: rows.children.map(name),
					pairOrder: pair.children.map(name),
					pairFadeOrder: pairFade.children.map(name)
				};

				const end = new CustomEvent("animationend");
				end.animationName = "util-vanish-collapse";
				blockCopy.dispatchEvent(end);

				result.afterEnd = document.descendants().filter(node => node.classList.contains("util-vanish-collapse")).map(name);
				result.cancelled = animations.length === 1 && animations[0].cancelled;

				process.stdout.write(JSON.stringify(result));

			}, 100);
		';

		return $this->runNode($script, ['error', 'blockOrder', 'cardCopy', 'pileOrder', 'blockCopyCards', 'card2Copies', 'animations', 'multiOrder', 'soloCopies', 'rowsOrder', 'pairOrder', 'pairFadeOrder', 'afterEnd', 'cancelled']);

	}

	private function request(string $request, bool $throws): array {

		$response = json_encode(['__instructions' => [['qs', '#juiciness', [['outerHtml', ['<div id="juiciness"></div>']]]]]]);

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			class CustomEvent extends Event {
				constructor(name, options = {}) {
					super(name, options);
					this.detail = options.detail;
				}
			}

			const document = new EventTarget();
			document.delegateEventListener = () => {};
			document.querySelector = () => null;
			document.body = {};

			const context = vm.createContext({
				window: {scrollY: 0, location: {origin: "http://juiciness.test"}, addEventListener() {}},
				document,
				CustomEvent,
				Event,
				EventTarget,
				Element: class {},
				HTMLFormElement: class {submit() {}},
				Headers,
				URLSearchParams,
				Promise,
				setTimeout,
				clearTimeout,
				console,
				Lime: {
					Alert: {hideStaticErrors: () => {}},
					History: {push: () => {}}
				},
				qs: (selector, callback) => (selector !== "#juiciness") ? null : callback({
					renderOuter: () => {
						if('.($throws ? 'true' : 'false').') {
							throw new Error("rendu cassé");
						}
						return {};
					}
				}),
				fetch: () => Promise.resolve({ok: true, headers: new Headers(), text: () => Promise.resolve('.json_encode($response).')})
			});

			vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/framework/util/static/js/ajax.js').', "utf8") + ";globalThis.Ajax = Ajax;", context);
			vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/main/main/static/js/juiciness.js').', "utf8") + ";globalThis.MainJuiciness = MainJuiciness;", context);

			const events = [];
			let failed = null;

			document.addEventListener("ajaxBeforeFetch", () => events.push("ajaxBeforeFetch"));
			document.addEventListener("ajaxAfterFetch", event => {
				events.push("ajaxAfterFetch");
				failed = event.detail.failed;
			});

			let error = "";

			process.on("unhandledRejection", reason => {
				error = reason instanceof Error ? reason.message : String(reason);
			});

			new context.Ajax['.json_encode($request).']().method("get").url("/juiciness").fetch().catch(() => {});

			setTimeout(() => {
				process.stdout.write(JSON.stringify({events, failed, inFlight: context.MainJuiciness.inFlight, error}));
			}, 100);
		';

		return $this->runNode($script, ['events', 'failed', 'inFlight', 'error']);

	}

	/**
	 * Le script part par l'entrée standard de node, la commande ne se compose que de littéraux
	 * (`ShellCommandSentinel`).
	 */
	private function runNode(string $script, array $keys): array {

		$process = proc_open(['node', '-'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

		fwrite($pipes[0], $script);
		fclose($pipes[0]);

		$output = stream_get_contents($pipes[1]);
		$errors = stream_get_contents($pipes[2]);

		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($process);

		$result = json_decode($output, TRUE);

		$this->assertTrue(is_array($result), 'node rend son résultat : '.$output.$errors);

		return $result ?? array_fill_keys($keys, NULL) + ['error' => $errors];

	}

}
?>
