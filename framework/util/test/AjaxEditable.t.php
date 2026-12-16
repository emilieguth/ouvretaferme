<?php
namespace util;

/**
 * Un éditeur garde ce qu'on y colle, y compris les attributs que lisent les gestes délégués : une figure collée depuis
 * une page tierce les apporte sans nettoyage. Sous un `contenteditable="true"`, ou dans la liste d'un menu ouvert
 * depuis un éditeur, `isUnderEditable()` (lime.js) ferme `data-ajax`, `data-get`, `data-href` et `a[href]` (ajax.js),
 * l'envoi d'un formulaire `data-ajax-form`, y compris celui qui remonte au formulaire de l'éditeur, et
 * `data-ajax-submit` (form.js), et l'attente d'un bouton (`startWaiter()`). `data-ajax-class` ne s'évalue que s'il est
 * un nom pointé (`evalClass()`), l'identifiant d'un menu s'écrit échappé (`Lime.Dropdown`), et la calculette n'évalue
 * qu'une opération de nombres (`CalculationField`).
 */
class AjaxEditableTest extends \Test {

	const NOTHING = ['fetched' => [], 'navigated' => NULL, 'submitted' => 0, 'evaluated' => 0, 'prevented' => TRUE];

	public function testEditableStopsGestures() {

		$result = $this->runGestures();

		foreach(['data-ajax', 'data-get', 'data-href', 'data-ajax-form', 'data-ajax-submit'] as $gesture) {
			$this->assertEquals(self::NOTHING, $result['editable'][$gesture] ?? NULL, $gesture.' ne part pas sous un éditeur');
		}

		$this->assertEquals(self::NOTHING, $result['editable']['a[href]'] ?? NULL, 'un lien ne navigue pas sous un éditeur');

	}

	public function testGesturesLeaveOutsideEditable() {

		$result = $this->runGestures();

		$this->assertEquals([['Query', 'post', '/x:doDelete']], $result['outside']['data-ajax']['fetched'] ?? NULL, 'data-ajax poste hors éditeur');
		$this->assertEquals([['ProbeQuery', 'post', '/x:doDelete']], $result['outside']['data-ajax-class']['fetched'] ?? NULL, 'data-ajax-class résout une classe déclarée par class au premier niveau d\'un script');
		$this->assertEquals([['Navigation', 'get', 'https://otf.test/x']], $result['outside']['data-get']['fetched'] ?? NULL, 'data-get navigue hors éditeur');
		$this->assertEquals('/x', $result['outside']['data-href']['navigated'] ?? NULL, 'data-href navigue hors éditeur');
		$this->assertEquals([['Query', 'GET', '/x?']], $result['outside']['data-ajax-form']['fetched'] ?? NULL, 'un formulaire ajax part hors éditeur');
		$this->assertEquals(1, $result['outside']['data-ajax-submit']['submitted'] ?? NULL, 'data-ajax-submit soumet son formulaire hors éditeur');

	}

	public function testClassNameIsDotted() {

		$result = $this->runGestures();

		foreach(['alert(1)', 'Ajax.Query;alert(1)', 'a()', 'Ajax.Query.', '1a', ''] as $name) {
			$this->assertEquals(['thrown' => TRUE, 'alerted' => 0], $result['names'][$name] ?? NULL, '« '.$name.' » lève sans rien exécuter');
		}

		$this->assertEquals(['thrown' => TRUE, 'alerted' => 0, 'fetched' => []], $result['clickedName'] ?? NULL, 'un clic sur un data-ajax-class qui n\'est pas un nom lève sans rien exécuter ni poster');
		$this->assertEquals(1, $result['outside']['data-get-class']['evaluated'] ?? NULL, 'data-ajax-class se lit une fois hors éditeur');
		$this->assertEquals('Query', $result['resolved']['Ajax.Query'] ?? NULL, 'Ajax.Query se résout');
		$this->assertEquals('ProbeQuery', $result['resolved']['Probe.Hit'] ?? NULL, 'un nom pointé se résout jusqu\'à une liaison lexicale');

	}

	public function testSubmitBubblingFromEditable() {

		$result = $this->runGestures();

		$this->assertEquals([], $result['submit']['pastedForm'] ?? NULL, 'le formulaire de l\'éditeur ne part pas quand l\'envoi vient d\'un formulaire collé');
		$this->assertEquals([], $result['submit']['pastedSubmitter'] ?? NULL, 'le formulaire de l\'éditeur ne part pas sur un bouton collé');
		$this->assertEquals([['Navigation', 'POST', 'https://otf.test/x']], $result['submit']['ownSubmitter'] ?? NULL, 'le formulaire de l\'éditeur part sur son propre bouton');
		$this->assertEquals(['innerHTML' => 'Enregistrer', 'classes' => []], $result['waiter']['editable'] ?? NULL, 'data-waiter ne s\'écrit pas sous un éditeur');
		$this->assertEquals(['innerHTML' => 'En cours', 'classes' => ['click-waiting']], $result['waiter']['outside'] ?? NULL, 'data-waiter s\'écrit hors éditeur');

	}

	public function testDropdownFromEditable() {

		$result = $this->runGestures();

		$this->assertEquals('<div data-dropdown-id="x&quot;&gt;&lt;img src=x onerror=alert(1)&gt;-placeholder" class="dropdown-placeholder"></div>', $result['dropdown']['html'] ?? NULL, 'l\'identifiant d\'un menu s\'écrit échappé');
		$this->assertEquals(2, $result['dropdown']['quotes'] ?? NULL, 'l\'identifiant d\'un menu ne ferme pas la valeur de son sélecteur');
		$this->assertEquals(TRUE, $result['dropdown']['marked'] ?? NULL, 'la liste d\'un menu ouvert depuis un éditeur est marquée');
		$this->assertEquals([], $result['dropdown']['fetched'] ?? NULL, 'un geste de la liste déplacée hors de l\'éditeur ne part pas');
		$this->assertEquals(FALSE, $result['dropdown']['markedOutside'] ?? NULL, 'la liste d\'un menu hors éditeur n\'est pas marquée');
		$this->assertEquals(['moved' => 0, 'marked' => FALSE, 'open' => FALSE], $result['dropdown']['crossed'] ?? NULL, 'un bouton collé n\'ouvre pas la liste d\'un autre menu de la page');

	}

	public function testPastedControlsStayOutOfTheForm() {

		$result = $this->runGestures();

		$this->assertEquals([['title', 'Vrai titre'], ['content', '<p>Texte</p>']], $result['form']['entries'] ?? NULL, 'un contrôle collé dans l\'éditeur ne part pas avec le formulaire');
		$this->assertEquals([TRUE], $result['form']['during'] ?? NULL, 'le contrôle collé est désactivé pendant la lecture du formulaire');
		$this->assertEquals(FALSE, $result['form']['disabled'] ?? NULL, 'le contrôle collé est rendu à son état');

	}

	public function testAlertUnderEditable() {

		$result = $this->runGestures();

		$this->assertEquals(0, $result['alert']['editable'] ?? NULL, 'data-alert ne s\'affiche pas sous un éditeur');
		$this->assertEquals(1, $result['alert']['outside'] ?? NULL, 'data-alert s\'affiche hors éditeur');

	}

	public function testDownloadOpensOnlyAWebAddress() {

		$result = $this->runGestures();

		$this->assertEquals([], $result['download']['javascript:alert(1)'] ?? NULL, 'download() n\'ouvre pas javascript:');
		$this->assertEquals([], $result['download']['data:text/html,<script>alert(1)</script>'] ?? NULL, 'download() n\'ouvre pas data:');
		$this->assertEquals([['https://media.otf.test/editor/a.jpg?download=1', '_blank', 'noopener']], $result['download']['https://media.otf.test/editor/1000/a.jpg'] ?? NULL, 'download() ouvre l\'original sans opener');

	}

	public function testCalculationIsArithmetic() {

		$result = $this->runGestures();

		$this->assertEquals(['value' => '', 'alerted' => 0], $result['calculation']['alert(1)//'] ?? NULL, 'la calculette n\'évalue pas alert(1)//');
		$this->assertEquals(['value' => '', 'alerted' => 0], $result['calculation']['a()'] ?? NULL, 'la calculette n\'évalue pas un appel');
		$this->assertEquals(['value' => '8', 'alerted' => 0], $result['calculation']['2+3*2'] ?? NULL, 'la calculette calcule');
		$this->assertEquals(['value' => '3.5', 'alerted' => 0], $result['calculation']['(1,5 + 2) = '] ?? NULL, 'la calculette lit la virgule et le signe égal');

	}

	/**
	 * Charge `ajax.js` et `form.js` sous node, avec les fonctions et la classe de `lime.js` qu'ils emploient, puis
	 * appelle les écouteurs délégués qu'ils enregistrent sur des éléments factices, sous un éditeur ou non. Le script
	 * part par l'entrée standard, la commande ne se compose que de littéraux (`ShellCommandSentinel`).
	 */
	private function runGestures(): array {

		$lime = file_get_contents(__DIR__.'/../static/js/lime.js');
		$sources = '';

		$heads = [
			"\nfunction evalClass(" => "\n}\n",
			"\nfunction isUnderEditable(" => "\n}\n",
			"\nfunction startWaiter(" => "\n}\n",
			"\nfunction round(" => "\n}\n",
			"\nString.prototype.encode = function() {" => "\n}\n",
			"\nString.prototype.attr = function(value) {" => "\n}\n",
			"\nElement.prototype.form = function() {" => "\n};\n",
			"\ndocument.delegateEventListener('click', '[data-alert]', function(e) {" => "\n});\n",
			"\nLime.Dropdown = class {" => "\n}\n"
		];

		foreach($heads as $head => $tail) {

			$start = strpos($lime, $head);
			$end = ($start === FALSE) ? FALSE : strpos($lime, $tail, $start);

			if($this->assertTrue($start !== FALSE and $end !== FALSE, 'lime.js déclare '.trim($head, "\n ({")) === FALSE) {
				return [];
			}

			$sources .= substr($lime, $start, $end - $start + strlen($tail)).";\n";

		}

		// La méthode seule : le reste d'editor.js demande tout le DOM de l'éditeur
		$editor = file_get_contents(LIME_DIRECTORY.'/framework/editor/static/js/editor.js');
		$start = strpos($editor, "\n\tstatic download(url) {");
		$end = ($start === FALSE) ? FALSE : strpos($editor, "\n\t};\n", $start);

		if($this->assertTrue($start !== FALSE and $end !== FALSE, 'editor.js déclare EditorImage.download()') === FALSE) {
			return [];
		}

		$sources .= 'class EditorImage {'.substr($editor, $start, $end - $start + 4).'}'."\n";

		$script = '
			const vm = require("vm");
			const read = file => require("fs").readFileSync(file, "utf8");

			const listeners = {};
			let state;

			// CSS.escape() tel que le décrit CSSOM (https://drafts.csswg.org/cssom/#serialize-an-identifier), que node n\'a pas
			const cssEscape = value => {
				const string = String(value);
				let escaped = "";
				for(let index = 0; index < string.length; index++) {
					const code = string.charCodeAt(index);
					if(code === 0) {
						escaped += "\uFFFD";
					} else if((code >= 1 && code <= 31) || code === 127 || (index === 0 && code >= 48 && code <= 57) || (index === 1 && code >= 48 && code <= 57 && string.charCodeAt(0) === 45)) {
						escaped += "\\\\" + code.toString(16) + " ";
					} else if(index === 0 && string.length === 1 && code === 45) {
						escaped += "\\\\" + string.charAt(index);
					} else if(code >= 128 || code === 45 || code === 95 || (code >= 48 && code <= 57) || (code >= 65 && code <= 90) || (code >= 97 && code <= 122)) {
						escaped += string.charAt(index);
					} else {
						escaped += "\\\\" + string.charAt(index);
					}
				}
				return escaped;
			};

			const context = vm.createContext({
				window: {addEventListener: () => {}, location: {origin: "https://otf.test", href: "https://otf.test/page"}, open: (...values) => { state.opened.push(values); return null; }},
				Element: class {},
				document: {
					delegateEventListener: (type, selector, listener) => { listeners[type +" "+ selector] = listener; },
					addEventListener: () => {},
					dispatchEvent: () => {},
					// Comme le navigateur, la liste posée dans body quitte l\'éditeur
					body: {insertAdjacentElement: (position, node) => { node.editable = false; }}
				},
				location: {href: "https://otf.test/page"},
				CustomEvent: class {},
				HTMLFormElement: class {},
				Headers: Headers,
				URL: URL,
				URLSearchParams: URLSearchParams,
				CSS: {escape: cssEscape},
				qs: selector => { state.selectors.push(selector); return state.found; },
				isTouch: () => false,
				alert: () => { state.alerted++; },
				a: () => { state.alerted++; },
				Lime: {counter: 1, Escape: {closers: []}, Alert: {showStaticError: () => { state.alerts++; }}}
			});

			vm.runInContext('.json_encode($sources).' + read('.json_encode(__DIR__.'/../static/js/ajax.js').') + read('.json_encode(__DIR__.'/../static/js/form.js').') + ";globalThis.Ajax = Ajax; globalThis.evalClass = evalClass; globalThis.startWaiter = startWaiter; class ProbeQuery extends Ajax.Query {} const Probe = {Hit: ProbeQuery};", context);

			const EditorField = vm.runInContext("EditorField", context);

			["holdDraft", "flushDraft", "releaseDraft"].forEach(method => { EditorField[method] = () => {}; });

			Object.defineProperty(context, "Spy", {get: () => { state.evaluated++; return {Query: context.Ajax.Query}; }});

			const classes = new Map([[context.Ajax.Query, "Query"], [context.Ajax.Navigation, "Navigation"], [vm.runInContext("ProbeQuery", context), "ProbeQuery"]]);
			const label = value => classes.get(value) ?? "autre";

			context.Ajax.Query.prototype.fetch = function() {
				state.fetched.push([label(this.constructor), this.fetchMethod, this.fetchUrl]);
				return Promise.resolve();
			};

			const reset = () => {
				state = {fetched: [], navigated: null, submitted: 0, evaluated: 0, alerted: 0, prevented: false, selectors: [], found: null, alerts: 0, opened: []};
				context.window.location.href = "https://otf.test/page";
			};

			// Un élément factice, sous un éditeur ou non. `parent` lui donne un ancêtre, dont il hérite l\'éditeur et la
			// marque d\'un menu ouvert depuis un éditeur.
			const element = (attributes, editable, parent = null) => {

				const dataset = {};

				Object.entries(attributes).forEach(([name, value]) => {
					if(name.startsWith("data-")) {
						dataset[name.substring(5).replace(/-([a-z])/g, (match, letter) => letter.toUpperCase())] = value;
					}
				});

				const classes = [];

				const node = {
					dataset: dataset,
					attributes: attributes,
					style: {},
					innerHTML: attributes.innerHTML ?? "",
					classList: {add: name => classes.push(name), remove: () => {}, contains: name => (attributes.class ?? "").split(" ").includes(name)},
					classes: classes,
					getAttribute: name => attributes[name] ?? null,
					hasAttribute: name => name in attributes,
					setAttribute: (name, value) => { attributes[name] = value; },
					closest: selector => {
						if(selector !== "[contenteditable=\"true\"], [data-dropdown-editable]") {
							return null;
						}
						if(node.editable || "data-dropdown-editable" in attributes) {
							return node;
						}
						return parent === null ? null : parent.closest(selector);
					},
					matches: () => false,
					post: () => new Map(),
					form: () => new URLSearchParams(),
					qsa: () => {},
					insertAdjacentHTML: (position, html) => { state.html = html; },
					dispatchEvent: () => { state.submitted++; }
				};

				node.firstParent = () => node;
				node.editable = editable;

				return node;

			};

			const fire = (key, node, event = {}) => {

				listeners[key].call(node, {target: node, preventDefault: () => { state.prevented = true; }, stopImmediatePropagation: () => {}, ...event});

				return {fetched: state.fetched, navigated: context.window.location.href === "https://otf.test/page" ? null : context.window.location.href, submitted: state.submitted, evaluated: state.evaluated, prevented: state.prevented};

			};

			const result = {editable: {}, outside: {}, names: {}, resolved: {}, submit: {}, waiter: {}, calculation: {}};

			Object.entries({
				"data-ajax": ["click [data-ajax]", {"data-ajax": "/x:doDelete", "data-ajax-class": "Spy.Query"}],
				"data-get": ["click [data-get]", {"data-get": "/x", "data-ajax-class": "Spy.Query"}],
				"data-href": ["click [data-href]", {"data-href": "/x"}],
				"data-ajax-form": ["submit form[data-ajax-form]", {"data-ajax-form": "/x", "method": "get", "data-ajax-class": "Spy.Query"}],
				"data-ajax-submit": ["click [data-ajax-submit]", {"data-ajax-submit": "/x:doDelete"}],
				"a[href]": ["click a[href]", {"href": "/x"}]
			}).forEach(([name, [key, attributes]]) => {
				reset();
				result.editable[name] = fire(key, element(attributes, true));
			});

			Object.entries({
				"data-ajax": ["click [data-ajax]", {"data-ajax": "/x:doDelete"}],
				"data-ajax-class": ["click [data-ajax]", {"data-ajax": "/x:doDelete", "data-ajax-class": "Probe.Hit"}],
				"data-get": ["click [data-get]", {"data-get": "/x"}],
				"data-get-class": ["click [data-get]", {"data-get": "/x", "data-ajax-class": "Spy.Query"}],
				"data-href": ["click [data-href]", {"data-href": "/x"}],
				"data-ajax-form": ["submit form[data-ajax-form]", {"data-ajax-form": "/x", "method": "get", "data-ajax-class": "Ajax.Query"}],
				"data-ajax-submit": ["click [data-ajax-submit]", {"data-ajax-submit": "/x:doDelete"}]
			}).forEach(([name, [key, attributes]]) => {
				reset();
				result.outside[name] = fire(key, element(attributes, false));
			});

			["alert(1)", "Ajax.Query;alert(1)", "a()", "Ajax.Query.", "1a", ""].forEach(name => {
				reset();
				let thrown = false;
				try {
					context.evalClass(name);
				} catch(e) {
					thrown = true;
				}
				result.names[name] = {thrown: thrown, alerted: state.alerted};
			});

			reset();
			let thrown = false;
			try {
				fire("click [data-ajax]", element({"data-ajax": "/x:doDelete", "data-ajax-class": "Ajax.Query;alert(1)"}, false));
			} catch(e) {
				thrown = true;
			}
			result.clickedName = {thrown: thrown, alerted: state.alerted, fetched: state.fetched};

			result.resolved["Ajax.Query"] = label(context.evalClass("Ajax.Query"));
			result.resolved["Probe.Hit"] = label(context.evalClass("Probe.Hit"));

			// L\'envoi qui remonte : l\'écouteur reçoit le formulaire de l\'éditeur, hors éditeur, pour une cible ou un bouton collés
			const editorForm = () => element({"data-ajax-form": "/x", "method": "post"}, false);

			reset();
			fire("submit form[data-ajax-form]", editorForm(), {target: element({"data-ajax-form": "https://evil.test/"}, true)});
			result.submit.pastedForm = state.fetched;

			reset();
			fire("submit form[data-ajax-form]", editorForm(), {submitter: element({"data-waiter": "<img src=x onerror=alert(1)>"}, true)});
			result.submit.pastedSubmitter = state.fetched;

			reset();
			fire("submit form[data-ajax-form]", editorForm(), {submitter: element({}, false)});
			result.submit.ownSubmitter = state.fetched;

			[["editable", true], ["outside", false]].forEach(([name, editable]) => {
				reset();
				const button = element({"data-waiter": "En cours", innerHTML: "Enregistrer"}, editable);
				context.startWaiter(button);
				result.waiter[name] = {innerHTML: button.innerHTML, classes: button.classes};
			});

			// Un menu collé : son bouton porte un identifiant hostile, sa liste un geste
			const Dropdown = context.Lime.Dropdown;

			Dropdown.purge = () => {};
			Dropdown.isFullscreen = () => false;
			Dropdown.openAround = () => {};
			Dropdown.startCloseListener = () => {};

			const menu = editable => {
				const list = element({class: "dropdown-list"}, editable);
				const button = element({id: "x\"><img src=x onerror=alert(1)>"}, editable);
				button.id = button.attributes.id;
				button.nextElementSibling = list;
				button.setAttribute = (name, value) => { button.attributes[name] = value; if(name === "data-dropdown-id") { button.dataset.dropdownId = value; } };
				return [button, list];
			};

			reset();
			const [button, list] = menu(true);
			Dropdown.open(button, "bottom-start");
			button.dataset.dropdownId = button.id;
			const selector = Dropdown.getSelector(button, "list");
			fire("click [data-ajax]", element({"data-ajax": "/x:doDelete"}, false, list));
			result.dropdown = {
				html: state.html,
				quotes: selector.replace(/\\\\./g, "").split("\"").length - 1,
				marked: "data-dropdown-editable" in list.attributes,
				fetched: state.fetched
			};

			reset();
			const [buttonOutside, listOutside] = menu(false);
			Dropdown.open(buttonOutside, "bottom-start");
			result.dropdown.markedOutside = "data-dropdown-editable" in listOutside.attributes;

			// Un bouton collé qui nomme la liste d\'un menu de la page, hors de l\'éditeur
			reset();
			let moved = 0;
			const insert = context.document.body.insertAdjacentElement;
			context.document.body.insertAdjacentElement = (position, node) => { moved++; insert(position, node); };
			const [buttonCrossed] = menu(true);
			const listPage = element({class: "dropdown-list"}, false);
			buttonCrossed.dataset.dropdownId = "menu-page";
			state.found = listPage;
			Dropdown.open(buttonCrossed, "bottom-start");
			context.document.body.insertAdjacentElement = insert;
			result.dropdown.crossed = {moved: moved, marked: "data-dropdown-editable" in listPage.attributes, open: listPage.classes.includes("dropdown-list-open")};

			// Un champ collé dans l\'éditeur, du même nom qu\'un champ du formulaire
			reset();
			const control = (name, value, editable) => Object.assign(element({}, editable), {name: name, value: value, disabled: false});
			const pastedControl = control("title", "Titre collé", true);
			const fields = [control("title", "Vrai titre", false), pastedControl, control("", "sans nom", false)];
			const disabledDuringRead = [];
			context.FormData = class {
				constructor(form) {
					disabledDuringRead.push(pastedControl.disabled);
					this.entries = form.elements.filter(node => node.name !== "" && node.disabled === false).map(node => [node.name, node.value]);
				}
				set(name, value) {
					this.entries.push([name, value]);
				}
			};
			context.Editor = {getHtml: () => "<p>Texte</p>", resetInstance: () => {}};
			const form = {elements: fields, qsa: (selector, each) => each({getAttribute: () => "content", id: "editor", closest: () => null, querySelectorAll: () => []})};
			result.form = {entries: context.Element.prototype.form.call(form).entries, disabled: pastedControl.disabled, during: disabledDuringRead};

			result.alert = {};
			[["editable", true], ["outside", false]].forEach(([name, editable]) => {
				reset();
				fire("click [data-alert]", element({"data-alert": "<img src=x onerror=alert(1)>"}, editable));
				result.alert[name] = state.alerts;
			});

			result.download = {};
			const EditorImage = vm.runInContext("EditorImage", context);
			["javascript:alert(1)", "data:text/html,<script>alert(1)</script>", "https://media.otf.test/editor/1000/a.jpg"].forEach(url => {
				reset();
				EditorImage.download(url);
				result.download[url] = state.opened;
			});

			const CalculationField = vm.runInContext("CalculationField", context);

			["alert(1)//", "a()", "2+3*2", "(1,5 + 2) = "].forEach(value => {
				reset();
				const hidden = element({value: "avant"}, false);
				const shown = element({}, false);
				shown.hide = () => {};
				shown.removeHide = () => {};
				const field = {value: value, firstParent: () => ({qs: selector => selector === "input[type=\"hidden\"]" ? hidden : shown})};
				CalculationField.calculateValue(field);
				result.calculation[value] = {value: String(hidden.attributes.value), alerted: state.alerted};
			});

			setTimeout(() => process.stdout.write(JSON.stringify(result)), 10);
		';

		return $this->evalNode($script) ?? [];

	}

}
?>
