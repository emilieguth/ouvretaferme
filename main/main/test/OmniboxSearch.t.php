<?php
namespace main;

/**
 * La recherche d'une liste tirée de son `\Search` (`OmniboxUi::getSearchTokens()`, `getSearchSuggestions()`) : le
 * jeton de chaque critère de l'adresse, nommé par la liste que la page a chargée, et des adresses qui gardent
 * les autres critères.
 */
class OmniboxSearchTest extends \Test {

	private const URL = '/liste';

	private function getFields(): array {

		return [
			['name' => 'customerName', 'group' => 'Client', 'text' => 'Clients nommés {value}'],
			['name' => 'document', 'group' => 'Numéro', 'text' => 'Vente n° {value}', 'pattern' => '^[0-9]+$'],
			['name' => 'paymentMethod', 'group' => 'Mode de règlement', 'values' => [12 => 'Espèces', -1 => 'Sans mode de règlement']],
			['name' => 'coming', 'group' => 'À livrer d\'ici', 'values' => [0 => 'Aujourd\'hui', 7 => '7 jours'], 'tokens' => [0 => 'À livrer aujourd\'hui', 7 => 'À livrer d\'ici 7 jours']],
			['name' => 'deliveredAt', 'group' => 'Date', 'values' => ['2026-11' => 'novembre 2026'], 'format' => fn(string $value) => (strlen($value) === 10) ? 'Livrées le '.$value : NULL],
			['name' => 'late', 'group' => 'Retard de livraison', 'values' => [1 => 'Hier']],
		];

	}

	private function getToken(array $tokens, string $group): ?array {
		return array_find($tokens, fn(array $token) => $token['group'] === $group);
	}

	private function getQuery(string $url): array {

		parse_str((string)parse_url($url, PHP_URL_QUERY), $query);

		return $query;

	}

	public function testEmpty() {

		$this->assertEquals([], OmniboxUi::getSearchTokens(new \Search([]), $this->getFields(), self::URL), 'une recherche sans critère n\'a pas de jeton');

	}

	public function testNamed() {

		$search = new \Search(['customerName' => 'Épicerie & fils', 'paymentMethod' => '12', 'coming' => 0, 'late' => TRUE]);
		$tokens = OmniboxUi::getSearchTokens($search, $this->getFields(), self::URL);

		$this->assertEquals(4, count($tokens), 'un jeton par critère posé, le zéro de la fenêtre compris');
		$this->assertEquals('Clients nommés Épicerie & fils', $this->getToken($tokens, 'Client')['label'], 'le critère libre reprend sa phrase');
		$this->assertEquals('Espèces', $this->getToken($tokens, 'Mode de règlement')['label'], 'un id se nomme par la liste chargée');
		$this->assertEquals('À livrer aujourd\'hui', $this->getToken($tokens, 'À livrer d\'ici')['label'], 'le jeton prend le libellé qui dit sa famille');
		$this->assertEquals('Hier', $this->getToken($tokens, 'Retard de livraison')['label'], 'une case cochée se lit comme la valeur 1');

		// La croix d'un jeton retire son critère et garde les autres.
		$this->assertEquals(['customerName' => 'Épicerie & fils', 'coming' => '0', 'late' => '1'], $this->getQuery($this->getToken($tokens, 'Mode de règlement')['url']), 'la croix d\'un jeton garde les autres critères');

	}

	public function testUnknown() {

		$search = new \Search(['paymentMethod' => '99', 'coming' => 10, 'deliveredAt' => '2026-11-27']);
		$tokens = OmniboxUi::getSearchTokens($search, $this->getFields(), self::URL);

		$this->assertEquals(3, count($tokens), 'une valeur hors de la liste filtre la liste, elle fait donc un jeton');
		$this->assertEquals(s("{group} {value}", ['group' => 'Mode de règlement', 'value' => '99']), $this->getToken($tokens, 'Mode de règlement')['label'], 'un id absent de la liste chargée prend la phrase neutre');
		$this->assertEquals('Livrées le 2026-11-27', $this->getToken($tokens, 'Date')['label'], 'format nomme une valeur que la liste ne porte pas');
		$this->assertEquals(['coming' => '10', 'deliveredAt' => '2026-11-27'], $this->getQuery($this->getToken($tokens, 'Mode de règlement')['url']), 'la croix retire la valeur inconnue');

	}

	public function testSuggestions() {

		$search = new \Search(['paymentMethod' => '12']);
		$suggestions = OmniboxUi::getSearchSuggestions($search, $this->getFields(), self::URL.'?sort=id');

		$typed = array_find($suggestions, fn(array $one) => $one['group'] === 'Client');

		$this->assertTrue($typed['typed'], 'un critère libre se propose en modèle du texte tapé');
		$this->assertEquals(self::URL.'?sort=id&paymentMethod=12&customerName={value}', $typed['url'], 'le modèle garde le tri et les autres critères, et laisse la place du texte en clair');
		// Une valeur de l'adresse qui porte la marque reste encodée : seule celle du critère libre est remplacée.
		$marked = OmniboxUi::getSearchSuggestions(new \Search(['customerName' => '{value}']), $this->getFields(), self::URL);

		$this->assertEquals(1, substr_count(array_find($marked, fn(array $one) => $one['group'] === 'Numéro')['url'], '{value}'), 'une marque venue de l\'adresse n\'est pas celle du texte tapé');

		$quoted = OmniboxUi::getSearchTokens(new \Search(['late' => TRUE, 'coming' => 7]), $this->getFields(), '/a"b');

		$this->assertEquals('/a%22b?late=1', $this->getToken($quoted, 'À livrer d\'ici')['url'], 'un guillemet du chemin est encodé avant le href');

		$this->assertEquals('^[0-9]+$', array_find($suggestions, fn(array $one) => $one['group'] === 'Numéro')['pattern'], 'le motif du critère passe au JS');

		$none = array_find($suggestions, fn(array $one) => ($one['value'] ?? NULL) === '-1');

		$this->assertEquals(['sort' => 'id', 'paymentMethod' => '-1'], $this->getQuery($none['url']), 'un choix remplace la valeur de son critère');

		$today = array_find($suggestions, fn(array $one) => $one['group'] === 'À livrer d\'ici' and $one['value'] === '0');

		$this->assertEquals('À livrer aujourd\'hui', $today['token'], 'le choix porte le libellé de son jeton');
		$this->assertEquals(['sort' => 'id', 'coming' => '0', 'paymentMethod' => '12'], $this->getQuery($today['url']), 'un choix garde les autres critères');

	}

	/**
	 * Une famille en puces garde sa valeur retenue à sa place, cernée, qui mène à la liste sans elle. Chaque choix y
	 * porte sa teinte, son icône ou sa pastille de calendrier.
	 */
	public function testChips() {

		$fields = [
			['name' => 'paymentStatus', 'group' => 'Règlement', 'values' => ['paid' => 'Payé', 'to-pay' => 'À payer'], 'tints' => ['paid' => 'badge-success', 'to-pay' => 'badge-warning'], 'colors' => ['to-pay' => '#FFEB3B'], 'chips' => TRUE],
			['name' => 'paymentMethod', 'group' => 'Mode de règlement', 'values' => [12 => 'Espèces', 13 => 'Troc'], 'icons' => [12 => 'cash-coin'], 'chips' => TRUE],
			['name' => 'deliveredAt', 'group' => 'Date', 'values' => ['2026-11' => 'novembre 2026'], 'calendar' => ['2026-11' => ['nov.', '2026']], 'chips' => TRUE],
			['name' => 'coming', 'group' => 'À livrer d\'ici', 'values' => [7 => '7 jours']],
		];

		$search = new \Search(['paymentStatus' => 'to-pay', 'coming' => 7]);
		$suggestions = OmniboxUi::getSearchSuggestions($search, $fields, self::URL);

		$find = fn(string $group, string $value) => array_find($suggestions, fn(array $one) => $one['group'] === $group and $one['value'] === $value);

		$this->assertTrue($find('Règlement', 'to-pay')['selected'] ?? FALSE, 'la valeur retenue reste suggérée, cernée');
		$this->assertEquals(['coming' => '7'], $this->getQuery($find('Règlement', 'to-pay')['url']), 'la valeur retenue mène à la liste sans elle, comme son jeton');
		$this->assertFalse(isset($find('Règlement', 'paid')['selected']), 'une autre valeur n\'est pas retenue');
		$this->assertEquals(['paymentStatus' => 'paid', 'coming' => '7'], $this->getQuery($find('Règlement', 'paid')['url']), 'une autre valeur remplace la retenue');

		$this->assertEquals('badge-success', $find('Règlement', 'paid')['tint'], 'la teinte de la valeur passe au JS');
		$this->assertEquals('#FFEB3B', $find('Règlement', 'to-pay')['color'], 'la couleur saisie de la valeur passe au JS');
		$this->assertFalse(isset($find('Règlement', 'to-pay')['tint']), 'la couleur saisie l\'emporte sur les classes de la marque');
		$this->assertFalse(isset($find('Règlement', 'paid')['color']), 'une valeur sans couleur n\'en porte pas');

		$this->assertEquals(\Asset::directory('util').'/lib/bootstrap-icons-1.13.1.svg#cash-coin', $find('Mode de règlement', '12')['icon'], 'l\'icône est l\'adresse de son symbole');
		$this->assertFalse(isset($find('Mode de règlement', '13')['icon']), 'un mode sans icône n\'en porte pas');

		$this->assertEquals(['nov.', '2026'], $find('Date', '2026-11')['calendar'], 'le mois et l\'année de la pastille passent au JS');

		$this->assertTrue(array_find($suggestions, fn(array $one) => $one['group'] === 'À livrer d\'ici')['selected'] ?? FALSE, 'une famille en lignes garde aussi sa valeur retenue');

	}

	/**
	 * Une recherche à route ne pose aucune suggestion dans la page : la boîte rappelle à sa route le corps de la page
	 * et les critères posés, sous leur nom dans l'adresse, la structure du corps passant avant eux.
	 */
	public function testRemoteBody() {

		$fields = [
			['name' => 'plant', 'group' => 'Espèce', 'search' => fn(string $query) => [], 'values' => [12 => 'Carotte']],
			['name' => 'use', 'group' => 'Utilisation', 'values' => ['bed' => 'Planches'], 'chips' => TRUE],
		];

		$html = OmniboxUi::getFromSearch(new \Search(['plant' => '12', 'use' => 'bed']), $fields, self::URL, suggestionsUrl: '/liste:query', suggestionsBody: ['id' => 4, 'status' => 'closed']);

		$this->assertEquals(1, preg_match('/data-suggestions-body="([^"]*)"/', $html, $match), 'la boîte porte le corps de sa route');
		$this->assertEquals(['id' => 4, 'status' => 'closed', 'plant' => '12', 'use' => 'bed'], json_decode(html_entity_decode($match[1]), TRUE), 'le corps porte la structure, le contexte de l\'adresse et les critères posés');
		$this->assertFalse(str_contains($html, 'data-suggestions="'), 'aucune suggestion ne voyage avec la page');

	}

	public function testReservedNames() {

		foreach(['query', 'id', 'structure'] as $name) {

			try {
				OmniboxUi::getFromSearch(new \Search([]), [['name' => $name, 'group' => 'Critère', 'text' => '{value}']], self::URL, suggestionsUrl: '/liste:query');
				$this->assertFail('un critère nommé '.$name.' est refusé');
			} catch(\Exception $e) {
				$this->assertEquals('Field name '.$name.' is reserved', $e->getMessage(), 'un critère nommé '.$name.' remplacerait le texte tapé ou la structure du corps');
			}

		}

		try {
			OmniboxUi::getFromSearch(new \Search([]), [['name' => 'plant', 'group' => 'Espèce', 'search' => fn(string $query) => [], 'values' => []]], self::URL);
			$this->assertFail('un champ search sans route est refusé');
		} catch(\Exception $e) {
			$this->assertEquals('Field plant expects suggestionsUrl', $e->getMessage(), 'un champ search ne se cherche que par la route');
		}

	}

	/**
	 * Ce que la route répond : les listes filtrées par le texte, la ligne du critère libre écrite sur le texte reçu
	 * (le JS distant n'en fabrique pas), puis les choix des champs `search`, dans l'ordre des champs.
	 */
	public function testResults() {

		$asked = [];

		$fields = [
			['name' => 'document', 'group' => 'Numéro', 'text' => 'Vente n° {value}', 'pattern' => '^[0-9]+$'],
			['name' => 'name', 'group' => 'Nom', 'text' => 'Nommés {value}'],
			['name' => 'plant', 'group' => 'Espèce', 'search' => function(string $query) use(&$asked) {
				$asked[] = $query;
				return [12 => 'Carotte <b>', 13 => 'Céleri'];
			}, 'values' => [], 'partial' => TRUE],
			['name' => 'use', 'group' => 'Utilisation', 'values' => ['bed' => 'Planches', 'block' => 'Surface libre'], 'chips' => TRUE],
		];

		$search = new \Search(['use' => 'bed']);

		$idle = OmniboxUi::getSearchResults($search, $fields, self::URL, '');

		$this->assertEquals([], $asked, 'sans texte, la route ne cherche pas');
		$this->assertEquals(['Utilisation', 'Utilisation'], array_column($idle, 'group'), 'sans texte, seules les listes répondent');
		$this->assertTrue($idle[0]['selected'] ?? FALSE, 'la puce retenue reste cernée en mode distant');

		$results = OmniboxUi::getSearchResults($search, $fields, self::URL, 'Été & co');

		$this->assertEquals(['Été & co'], $asked, 'le champ search reçoit le texte tapé');
		$this->assertEquals(['Nom', 'Espèce', 'Espèce'], array_column($results, 'group'), 'le motif écarte le numéro, aucune liste ne contient le texte, l\'ordre est celui des champs');

		$this->assertEquals('Nommés Été & co', $results[0]['label'], 'la ligne du critère libre reprend le texte reçu');
		$this->assertFalse(isset($results[0]['typed']), 'la ligne est écrite, pas un modèle');
		$this->assertEquals(['use' => 'bed', 'name' => 'Été & co'], $this->getQuery($results[0]['url']), 'le texte va encodé dans l\'adresse, avec les autres critères');

		$this->assertEquals(['group' => 'Espèce', 'value' => '12', 'label' => 'Carotte <b>', 'url' => self::URL.'?plant=12&use=bed', 'partial' => TRUE], $results[1], 'un choix de la route ne porte que sa valeur, son libellé, son adresse et la coupe');

		$numbered = OmniboxUi::getSearchResults($search, $fields, self::URL, '42');

		$this->assertEquals(['use' => 'bed', 'document' => '42'], $this->getQuery($numbered[0]['url']), 'un texte qui suit le motif fait sa ligne');

		$filtered = OmniboxUi::getSearchResults($search, $fields, self::URL, 'surface');

		$this->assertEquals(['Nom', 'Espèce', 'Espèce', 'Utilisation'], array_column($filtered, 'group'), 'une liste ne garde que les choix qui contiennent le texte, quelle que soit la casse');
		$this->assertEquals('block', $filtered[3]['value'], 'le choix qui répond');

	}

	/**
	 * Un clic dans une boîte repliée et dépliée (`util-omnibox-folded`), lu par l'écouteur de clic du document que pose
	 * omnibox.js, joué dans node sur des nœuds factices : c'est son code qui s'exécute. La ligne « Voir les N autres »
	 * a quitté le document quand le clic arrive (`showMore()`), comme un jeton ôté : seule la première garde la boîte
	 * dépliée.
	 */
	public function testShowMoreKeepsAFoldedBoxUnfolded() {

		$this->assertEquals(['more' => FALSE, 'token' => TRUE, 'outside' => TRUE], $this->clickInFoldedBox(), 'la ligne qui déplie garde la boîte dépliée, un jeton ôté ou un clic au-dehors la replie');

	}

	/**
	 * Un clic dans le champ, lu par les écouteurs que pose omnibox.js et joué dans node sur des nœuds factices. Après un
	 * choix à la souris, le champ garde le focus et la liste est fermée : le clic la rouvre. Un champ qui reçoit le focus
	 * par ce clic l'a rouverte par le focusin, une liste ouverte n'a rien à rouvrir, et le plein écran garde le geste du
	 * doigt. Un clic sans appui, comme celui qu'un script envoie après un clic, ne relit pas l'appui de ce clic.
	 */
	public function testClickInFocusedFieldReopensTheList() {

		$this->assertEquals([
			'focused' => 1,
			'unfocused' => 0,
			'open' => 0,
			'fullscreen' => 0,
			'stale' => 0
		], $this->clickInField(), 'seul un clic dans le champ qui avait déjà le focus, liste fermée et hors du plein écran, rouvre la liste');

	}

	private function clickInField(): array {

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const listeners = {};

			const document = {
				activeElement: null,
				addEventListener: () => {},
				delegateEventListener: (type, selector, listener) => listeners[type +" "+ selector] = listener
			};

			const window = {addEventListener: () => {}, visualViewport: {addEventListener: () => {}}};

			const list = {open: false};
			const box = {qs: selector => (selector === ".util-omnibox-list.is-open" && list.open) ? list : null};
			const input = {matches: selector => selector === ".util-omnibox-input", closest: selector => (selector === "a, input") ? input : null};
			const field = {};

			const context = vm.createContext({document: document, window: window, Element: class {}, qsa: () => {}, CustomEvent: class {}});

			const UtilOmnibox = vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/main/main/static/js/omnibox.js').', "utf8") +"\n;UtilOmnibox", context);

			let renders;
			UtilOmnibox.getBox = () => box;
			UtilOmnibox.render = () => renders++;

			const click = ({focused, open = false, fullscreen = false, press = true}) => {

				renders = 0;
				list.open = open;
				box.omniboxPlaceholder = fullscreen ? {} : undefined;

				document.activeElement = focused ? input : null;

				if(press) {
					listeners["pointerdown .util-omnibox-input"].call(input, {target: input});
				}

				// Le clic donne le focus au champ qui ne l avait pas, et son focusin rend la liste lui-même.
				document.activeElement = input;

				listeners["click .util-omnibox-field"].call(field, {target: input});

				return renders;

			};

			const result = {
				focused: click({focused: true}),
				unfocused: click({focused: false}),
				open: click({focused: true, open: true}),
				fullscreen: click({focused: true, fullscreen: true})
			};

			// Le clic précédent a lu son appui : celui qui arrive sans le sien ne le relit pas.
			click({focused: true});
			result.stale = click({focused: true, press: false});

			process.stdout.write(JSON.stringify(result));
		';

		return $this->evalNode($script) ?? [];

	}

	/**
	 * L'appui long sur une suggestion, joué dans node sur les écouteurs que pose omnibox.js : tenu, il applique la valeur
	 * comme le clic, sans refermer la liste, et le clic qui le termine ne choisit rien de plus. Une suggestion qui mène à
	 * la même liste, un critère de plus, rouvre la recherche de la page qui répond. Le clic simple applique et referme,
	 * un appui qui glisse reste un clic, et au doigt le menu du navigateur ne s'ouvre pas.
	 */
	public function testLongPressAppliesAndKeepsTheListOpen() {

		$this->assertEquals([
			'click' => ['applied' => ['confirmed'], 'open' => FALSE],
			'press' => ['applied' => ['confirmed'], 'open' => TRUE],
			'slide' => ['applied' => ['confirmed'], 'open' => FALSE],
			'navigation' => ['navigated' => ['/liste?status=confirmed'], 'reopened' => TRUE],
			'away' => ['navigated' => ['/autre'], 'reopened' => FALSE],
			'inherited' => ['reopened' => TRUE, 'suggestions' => ['confirmed true', 'draft false'], 'held' => TRUE, 'loaded' => TRUE],
			'menu' => ['touch' => TRUE, 'mouse' => FALSE]
		], $this->pressItem(), 'un appui long applique la valeur et laisse la recherche ouverte, le clic simple la referme');

	}

	private function pressItem(): array {

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const listeners = {};
			const listen = prefix => (type, listener) => (listeners[prefix + type] ??= []).push(listener);

			let boxes = [];

			const document = {
				activeElement: null,
				// À la souris : au doigt, choisir referme le clavier (`pick()`)
				body: {dataset: {touch: "no"}},
				location: {href: "http://localhost/liste", pathname: "/liste"},
				addEventListener: listen("document "),
				delegateEventListener: (type, selector, listener) => listeners[type +" "+ selector] = listener,
				querySelectorAll: () => boxes
			};

			const window = {addEventListener: listen("window "), visualViewport: {addEventListener: () => {}}};

			// Sans écouteur, un geste ne fait rien : le test rougit sur le résultat attendu, pas sur une erreur.
			const emit = (name, event) => (listeners[name] ?? []).forEach(listener => listener(event));

			let timers = [];

			class Element {}

			// Une boîte dont les suggestions viennent d\'une route, avec le jeton que le choix vient de poser.
			let remote = false;

			const makeBox = () => {
				const box = new Element();
				const loaded = [];
				box.dataset = remote ? {suggestionsUrl: "/liste:query"} : {};
				box.qsa = () => remote ? [{dataset: {group: "État", value: "confirmed"}, classList: {contains: () => false}}] : [];
				box.addEventListener = (type, listener) => loaded.push(listener);
				box.load = () => loaded.forEach(listener => listener());
				const classes = ["util-omnibox", "util-omnibox-folded", "is-unfolded"];
				box.classList = {contains: name => classes.includes(name)};
				box.list = {open: true};
				box.list.classList = {remove: name => (name === "is-open") ? box.list.open = false : null};
				// Un champ vide : le choix n\'y laisse aucun mot (`UtilOmnibox.getRest()`).
				box.input = {value: "", focus: () => document.activeElement = box.input, blur: () => document.activeElement = null};
				box.qs = selector => (selector === ".util-omnibox-list") ? box.list : (selector === ".util-omnibox-input" ? box.input : null);
				box.dispatchEvent = () => true;
				box.isConnected = true;
				return box;
			};

			const navigated = [];
			let replaced = null;

			const Ajax = {
				Navigation: class {
					static isUrlValid() {
						return true;
					}
					url(url) {
						this.href = url;
						return this;
					}
					fetch() {
						navigated.push(this.href);
						// La réponse remplace le contenu de la page, et la boîte avec lui.
						boxes.forEach(box => box.isConnected = false);
						replaced = makeBox();
						boxes = [replaced];
						return Promise.resolve({});
					}
				}
			};

			const context = vm.createContext({
				document: document,
				window: window,
				Element: Element,
				qsa: () => {},
				CustomEvent: class {},
				URL: URL,
				Ajax: Ajax,
				setTimeout: callback => timers.push(callback),
				clearTimeout: () => timers = []
			});

			vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/main/main/static/js/omnibox.js').', "utf8"), context);
			const UtilOmnibox = vm.runInContext("UtilOmnibox", context);

			let applied;
			let reopened;
			UtilOmnibox.addToken = (box, group, value) => applied.push(value);
			UtilOmnibox.change = () => {};
			UtilOmnibox.render = () => {};
			UtilOmnibox.unfold = box => reopened = (box === replaced);

			const play = ({href = null, hold = false, slide = 0, suggestions = undefined}) => {

				applied = [];
				reopened = false;
				timers = [];
				navigated.length = 0;
				remote = (suggestions !== undefined);

				const box = makeBox();
				box.omniboxSuggestions = suggestions;
				boxes = [box];

				const item = new Element();
				item.classList = {contains: () => false};
				item.dataset = {group: "État", value: "confirmed", label: "Confirmé"};
				item.isConnected = true;
				item.closest = selector => selector.includes("util-omnibox-item") ? item : (selector === ".util-omnibox" ? box : null);
				if(href !== null) {
					item.href = href;
					item.getAttribute = () => href;
				}

				const pointer = {target: item, button: 0, pointerType: "mouse", clientX: 10, clientY: 10};

				emit("window pointerdown", pointer);
				emit("document pointermove", {...pointer, clientX: 10 + slide});

				if(hold) {
					timers.forEach(callback => callback());
				}

				emit("document pointerup", pointer);

				let stopped = false;
				const click = {target: item, detail: 1, preventDefault: () => {}, stopPropagation: () => stopped = true};

				emit("window click", click);

				if(stopped === false) {
					listeners["click .util-omnibox :is(.util-omnibox-item, .util-omnibox-action)"].call(item, click);
				}

				return box;

			};

			const menu = pointerType => {
				let prevented = false;
				const item = new Element();
				item.closest = () => item;
				emit("window pointerdown", {target: null, button: 2, pointerType: pointerType});
				emit("document contextmenu", {target: item, preventDefault: () => prevented = true});
				return prevented;
			};

			(async () => {

				const result = {};

				const clicked = play({});
				result.click = {applied: applied, open: clicked.list.open};

				const pressed = play({hold: true});
				result.press = {applied: applied, open: pressed.list.open};

				const slid = play({hold: true, slide: 20});
				result.slide = {applied: applied, open: slid.list.open};

				play({href: "/liste?status=confirmed", hold: true});
				await new Promise(resolve => setImmediate(resolve));
				result.navigation = {navigated: [...navigated], reopened: reopened};

				play({href: "/autre", hold: true});
				await new Promise(resolve => setImmediate(resolve));
				result.away = {navigated: [...navigated], reopened: reopened};

				// La remplaçante n\'a encore rien lu : elle montre les suggestions d\'avant, qu\'aucun choix ne prend jusqu\'à sa lecture.
				// Un choix pris sur la remplaçante lit d\'abord sa suggestion : tant qu\'elle ne la lit pas, rien n\'est pris.
				const reaches = box => {
					let read = false;
					try {
						UtilOmnibox.pick(box, {classList: {contains: () => { read = true; return false; }}});
					} catch(error) {
					}
					return read;
				};

				play({href: "/liste?status=confirmed", hold: true, suggestions: [{group: "État", value: "confirmed"}, {group: "État", value: "draft", selected: true}]});
				await new Promise(resolve => setImmediate(resolve));
				result.inherited = {
					reopened: reopened,
					suggestions: replaced.omniboxSuggestions.map(one => one.value +" "+ one.selected),
					held: reaches(replaced) === false
				};
				replaced.load();
				result.inherited.loaded = reaches(replaced);

				result.menu = {touch: menu("touch"), mouse: menu("mouse")};

				process.stdout.write(JSON.stringify(result));

			})();
		';

		return $this->evalNode($script) ?? [];

	}

	private function clickInFoldedBox(): array {

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const clicks = [];

			const document = {
				addEventListener: (type, listener) => (type === "click") ? clicks.push(listener) : null,
				delegateEventListener: () => {}
			};

			const window = {addEventListener: () => {}, visualViewport: {addEventListener: () => {}}};

			class Element {

				constructor(classes) {
					this.classList = {contains: name => classes.includes(name)};
				}

			}

			const box = new Element(["util-omnibox", "util-omnibox-folded", "is-unfolded"]);
			box.contains = () => false;

			const qsa = (selector, callback) => (selector === ".util-omnibox-folded.is-unfolded") ? [box].forEach(callback) : null;

			const context = vm.createContext({document: document, window: window, Element: Element, qsa: qsa, CustomEvent: class {}});

			const UtilOmnibox = vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/main/main/static/js/omnibox.js').', "utf8") +"\n;UtilOmnibox", context);

			let folded;
			UtilOmnibox.fold = () => folded = true;

			const click = path => {
				folded = false;
				clicks.forEach(listener => listener({target: path[0], composedPath: () => path}));
				return folded;
			};

			process.stdout.write(JSON.stringify({
				more: click([new Element(["util-omnibox-more-label"]), new Element(["util-omnibox-item", "util-omnibox-more"]), box, document]),
				token: click([new Element(["util-omnibox-token"]), box, document]),
				outside: click([new Element(["page-title"]), document])
			}));
		';

		return $this->evalNode($script) ?? [];

	}

	/**
	 * Entrée sans rien sous le curseur prend la première suggestion, jamais la valeur retenue : celle-ci reste en tête de
	 * sa famille, et la prendre retirerait le critère qu'on vient d'ouvrir la recherche pour compléter.
	 */
	public function testEnterSkipsTheRetainedValue() {

		$this->assertEquals(['picked' => 'paid'], $this->pressEnter(), 'Entrée prend la première valeur proposée, pas la retenue');

	}

	private function pressEnter(): array {

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const document = {
				addEventListener: () => {},
				delegateEventListener: () => {},
				querySelectorAll: () => []
			};

			const window = {addEventListener: () => {}, visualViewport: {addEventListener: () => {}}};

			const context = vm.createContext({
				document: document,
				window: window,
				Element: class {},
				qsa: () => {},
				CustomEvent: class {},
				URL: URL,
				setTimeout: () => {},
				clearTimeout: () => {}
			});

			vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/main/main/static/js/omnibox.js').', "utf8"), context);
			const UtilOmnibox = vm.runInContext("UtilOmnibox", context);

			// La famille État telle que la liste la rend, la valeur retenue en tête.
			const items = [
				{value: "draft", classes: ["util-omnibox-item", "is-selected"]},
				{value: "paid", classes: ["util-omnibox-item"]}
			];

			// Le dernier sélecteur composé : les classes exigées, puis celles que :not() écarte.
			const matches = (item, selector) => {
				const compound = selector.trim().split(/\s+(?![^(]*\))/).pop();
				const excluded = (compound.match(/:not\(([^)]*)\)/)?.[1] ?? "").split(",").map(one => one.trim()).filter(one => one.startsWith(".")).map(one => one.slice(1));
				const required = compound.replace(/:(not|is)\([^)]*\)/g, "").split(".").filter(one => one !== "");
				return required.every(name => item.classes.includes(name)) && excluded.every(name => item.classes.includes(name) === false);
			};

			let picked = null;
			UtilOmnibox.pick = (box, item) => picked = item.value;

			const box = {
				dataset: {},
				qs: selector => items.find(item => matches(item, selector)) ?? null,
				dispatchEvent: () => true
			};

			UtilOmnibox.enter(box);

			process.stdout.write(JSON.stringify({picked: picked}));
		';

		return $this->evalNode($script) ?? [];

	}

	/**
	 * Les mots tapés que le jeton choisi n'a pas pris restent dans le champ (`UtilOmnibox.getRest()`), joué dans node sur
	 * le code d'omnibox.js : « pucerons courgette » pose Courgette et laisse « pucerons ». Un mot est pris quand chacune
	 * de ses parties se lit dans ce que la suggestion cherche, accents et majuscules repliés ; quand aucun ne s'y lit, le
	 * jeton a été trouvé autrement (synonyme du serveur, ligne qui reprend le texte tapé) et il a tout pris.
	 */
	public function testUntakenWordsStayInTheField() {

		$this->assertEquals([
			'pucerons',
			'',
			'',
			'Pucerons',
			'rose',
			'',
			''
		], $this->getRest([
			['pucerons courgette', 'courgette'],
			['cou', 'courge'],
			['pucerons courgette', ''],
			['Pucerons  Céleri', 'celeri a couper'],
			["l'ail rose", 'ail'],
			['zzz', 'courge'],
			['', 'courge']
		]), 'le champ garde les mots que le jeton n\'a pas pris, et se vide quand il les a tous pris ou n\'en a lu aucun');

	}

	private function getRest(array $cases): array {

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const document = {
				addEventListener: () => {},
				delegateEventListener: () => {},
				querySelectorAll: () => []
			};

			const window = {addEventListener: () => {}, visualViewport: {addEventListener: () => {}}};

			const context = vm.createContext({
				document: document,
				window: window,
				Element: class {},
				qsa: () => {},
				CustomEvent: class {},
				URL: URL,
				setTimeout: () => {},
				clearTimeout: () => {}
			});

			vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/main/main/static/js/omnibox.js').', "utf8"), context);
			const UtilOmnibox = vm.runInContext("UtilOmnibox", context);

			const cases = '.json_encode($cases).';

			process.stdout.write(JSON.stringify(cases.map(([typed, search]) => {
				const input = {value: typed};
				const box = {qs: selector => (selector === ".util-omnibox-input") ? input : null};
				return UtilOmnibox.getRest(box, {omniboxSearch: search});
			})));
		';

		return $this->evalNode($script) ?? [];

	}

}
?>
