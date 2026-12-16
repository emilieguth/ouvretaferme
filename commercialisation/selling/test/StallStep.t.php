<?php
namespace selling;

/**
 * Les gestes de l'étal que porte `SellingStall`. − et + d'une carte (`step()`) : un colis ou une unité de moins ou de
 * plus sur la ligne du bon, sans ouvrir le pavé, la ligne retirée à zéro, + ou « +1 » qui met au bon une carte qui n'y
 * est pas, « +1 » passant le focus au + qui prend sa place, avec son contour au clavier, et
 * sur un retour, une quantité négative, le pavé ouvert comme au toucher de la carte. Le clic ne remonte jamais à la
 * carte. Une carte touchée (`touch()`) ouvre le pavé de sa ligne, qu'elle crée hors du bon, Vendu vide. Le pavé passe
 * de sa ligne à sa feuille (`open()`), sous la vignette, le nom et le stock du produit, et y retourne (`close()`), qui
 * retire une ligne restée sans quantité ; `getKeypad()` le trouve où qu'il soit. Dans le pavé, la case touchée hors de
 * son champ y met le focus (`focusField()`), le bouton Colisage et la croix de sa case posent et retirent le colisage
 * (`packaging()`). Une touche remplace la sélection du champ, celle du
 * focus comme celle de la personne, et sans sélection s'écrit au curseur, au clavier (`type()`) comme au pavé
 * (`press()`, `selectField()`), et un champ verrouillé ne prend ni le focus ni la touche (`refreshLock()`,
 * `focusField()`). Dans la recherche, les jetons se lisent par genre
 * (`getFilters()`), un mot tapé et les jetons filtrent ensemble les cartes et le compte (`search()`), une catégorie vidée
 * par les autres filtres quitte la liste (`writeSuggestions()`), et Échap ne vide que le mot tapé (`closeEscape()`).
 *
 * `SellingStall` tourne dans node, extraite telle quelle de `stall.js` après `MainKeypad` (keypad.js du socle) et
 * `SellingKeypad` (keypad.js), dont elle hérite la saisie, avec `round()` et `toFqn()` de `lime.js`. Les
 * nœuds sont des doublures qui ne portent que ce que le geste lit ; l'effet de l'écriture, du déplacement du pavé et
 * du retrait de la ligne est éprouvé dans Chrome.
 *
 * Lancement : dev/test package=selling file=StallStep
 */
class StallStepTest extends \Test {

	public function testStep(): void {

		// [quantité de la ligne, NULL hors du bon, pas, ligne ouverte dans la feuille, bouton « +1 », detail du clic] => [geste, valeur écrite, carte reprise au clavier, ligne ajoutée, + repris au clavier]
		$cases = [
			'un colis de plus' => ['1', 1, FALSE, FALSE, 1, ['write', '2', FALSE, FALSE, NULL]],
			'un colis de moins' => ['2', -1, FALSE, FALSE, 1, ['write', '1', FALSE, FALSE, NULL]],
			'le dernier colis retiré' => ['1', -1, FALSE, FALSE, 1, ['remove', NULL, TRUE, FALSE, NULL]],
			'une demi-unité retirée' => ['0.5', -1, FALSE, FALSE, 1, ['remove', NULL, TRUE, FALSE, NULL]],
			'une unité ajoutée à une quantité décimale' => ['1.5', 1, FALSE, FALSE, 1, ['write', '2.5', FALSE, FALSE, NULL]],
			'moins sur un retour' => ['-2', -1, FALSE, FALSE, 1, ['open', NULL, FALSE, FALSE, NULL]],
			'plus sur un retour' => ['-2', 1, FALSE, FALSE, 1, ['open', NULL, FALSE, FALSE, NULL]],
			'plus hors du bon' => [NULL, 1, FALSE, FALSE, 1, ['write', '1', FALSE, TRUE, NULL]],
			'+1 hors du bon, à la souris' => [NULL, 1, FALSE, TRUE, 1, ['write', '1', FALSE, TRUE, FALSE]],
			'+1 hors du bon, au clavier' => [NULL, 1, FALSE, TRUE, 0, ['write', '1', FALSE, TRUE, TRUE]],
			'moins hors du bon' => [NULL, -1, FALSE, FALSE, 1, [NULL, NULL, FALSE, FALSE, NULL]],
			'plus sur la ligne ouverte' => ['1', 1, TRUE, FALSE, 1, [NULL, NULL, FALSE, FALSE, NULL]],
			'moins sur la ligne ouverte' => ['1', -1, TRUE, FALSE, 1, [NULL, NULL, FALSE, FALSE, NULL]],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => array_slice($case, 0, 5), $cases)), '([number, delta, open, plusOne, detail]) => {

			let gesture = null;
			let value = null;
			let focused = false;
			let stopped = false;
			let added = false;
			let plusFocused = null;

			const field = {value: number ?? ""};
			const row = {classList: {contains: name => open && name === "util-basket-row-open"}};
			const plus = {focus: options => plusFocused = options.focusVisible};
			const card = {dataset: {product: "1"}, focus: () => focused = true, qs: () => plus};
			const button = {closest: () => card, classList: {contains: name => plusOne && name === "stall-card-add"}};

			SellingStall.getRow = () => (number === null) ? null : row;
			SellingStall.add = () => { added = true; return row; };
			SellingStall.getKeypad = () => ({qs: () => field});
			SellingStall.refresh = () => {};
			SellingStall.write = (node, written) => { gesture = "write"; value = written; };
			SellingStall.open = () => gesture = "open";
			SellingStall.remove = () => gesture = "remove";

			SellingStall.step({stopPropagation: () => stopped = true, detail}, button, delta);

			return [gesture, value, focused, stopped, added, plusFocused];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {

			[$gesture, $value, $focused, $stopped, $added, $plusFocused] = $results[$position];
			[$gestureExpected, $valueExpected, $focusedExpected, $addedExpected, $plusFocusedExpected] = $cases[$case][5];

			$this->assertEquals($gestureExpected, $gesture, $case.', le geste n\'est pas le bon');
			$this->assertEquals($valueExpected, $value, $case.', la quantité écrite n\'est pas la bonne');
			$this->assertEquals($focusedExpected, $focused, $case.', le clavier '.($focusedExpected ? 'ne revient pas' : 'revient').' sur la carte');
			$this->assertTrue($stopped, $case.', le clic remonte à la carte');
			$this->assertEquals($addedExpected, $added, $case.', la ligne '.($addedExpected ? 'n\'entre pas' : 'entre').' au bon');
			$this->assertEquals($plusFocusedExpected, $plusFocused, $case.', le focus du + n\'est pas le bon (NULL : il reste où il est, sinon son contour)');

		}

	}

	/**
	 * Au poids, − et + vont du multiple de vente que la carte porte (`data-step`), et le dernier pas qui passe sous zéro
	 * retire la ligne ; sans multiple, une unité.
	 */
	public function testStepByMultiple(): void {

		// [quantité de la ligne, NULL hors du bon, pas, multiple de la carte] => [geste, valeur écrite]
		$cases = [
			'un demi-kilo de plus' => ['10', 1, '0.5', ['write', '10.5']],
			'un demi-kilo de moins' => ['10', -1, '0.5', ['write', '9.5']],
			'un quart de kilo de plus' => ['1', 1, '0.25', ['write', '1.25']],
			'un multiple de moins sur une quantité tapée' => ['1.3', -1, '0.5', ['write', '0.8']],
			'le dernier multiple retiré' => ['0.5', -1, '0.5', ['remove', NULL]],
			'un reste sous le multiple retiré' => ['0.3', -1, '0.5', ['remove', NULL]],
			'sans multiple' => ['2', 1, NULL, ['write', '3']],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => array_slice($case, 0, 3), $cases)), '([number, delta, step]) => {

			let gesture = null;
			let value = null;

			const field = {value: number ?? ""};
			const row = {classList: {contains: () => false}};
			const card = {dataset: (step === null) ? {product: "1"} : {product: "1", step}, focus: () => {}, qs: () => ({focus: () => {}})};
			const button = {closest: () => card, classList: {contains: () => false}};

			SellingStall.getRow = () => (number === null) ? null : row;
			SellingStall.add = () => row;
			SellingStall.getKeypad = () => ({qs: () => field});
			SellingStall.refresh = () => {};
			SellingStall.write = (node, written) => { gesture = "write"; value = written; };
			SellingStall.open = () => gesture = "open";
			SellingStall.remove = () => gesture = "remove";

			SellingStall.step({stopPropagation: () => {}, detail: 1}, button, delta);

			return [gesture, value];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][3], $results[$position], $case.', la quantité ne suit pas le multiple de la carte');
		}

	}

	/**
	 * L'anneau retenu à l'ouverture est celui de ce qui ouvre, lu avant que le pavé d'une autre ligne se referme et rende
	 * le focus à sa propre carte.
	 */
	public function testOpenReadsRingBeforeClose(): void {

		// [anneau sur ce qui ouvre, anneau sur la carte que la fermeture reprend] => [anneau retenu]
		$cases = [
			'à la souris, après un pavé ouvert au clavier' => [FALSE, TRUE, FALSE],
			'au clavier, après un pavé ouvert à la souris' => [TRUE, FALSE, TRUE],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => array_slice($case, 0, 2), $cases)), '([opening, previous]) => {

			const row = {
				classList: {contains: () => false},
				closest: () => row,
				qs: () => { throw "arrêt"; }
			};

			global.document = {activeElement: {matches: () => opening}};

			SellingStall.getSheet = () => ({});
			SellingStall.getOpenRow = () => ({});
			SellingStall.close = () => global.document.activeElement = {matches: () => previous};

			try {
				SellingStall.open(row, {});
			} catch(e) {
				if(e !== "arrêt") throw e;
			}

			return SellingStall.openerRing;

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][2], $results[$position], $case.', l\'anneau retenu n\'est pas celui de ce qui ouvre');
		}

	}

	/**
	 * Le pavé rend le clavier avec l'anneau de focus seulement si ce qui l'a ouvert le portait et que le dernier geste dans
	 * le pavé vient du clavier : ouvert à la souris puis rempli au clavier, la carte reprend le focus sans anneau.
	 */
	public function testCloseRingFollowsOpener(): void {

		// [anneau sur ce qui a ouvert, dernier geste au clavier] => [anneau rendu]
		$cases = [
			'venu au clavier, Entrée' => [TRUE, TRUE, TRUE],
			'venu au clavier, OK à la souris' => [TRUE, FALSE, FALSE],
			'ouvert à la souris, Entrée' => [FALSE, TRUE, FALSE],
			'ouvert à la souris, OK à la souris' => [FALSE, FALSE, FALSE],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => array_slice($case, 0, 2), $cases)), '([ring, keyboard]) => {

			let visible = null;

			const card = {focus: options => visible = options.focusVisible};
			const keypad = {qs: () => ({value: "3"}), querySelectorAll: () => [], replaceWith: () => {}};
			const row = {
				dataset: {product: "1"},
				isConnected: true,
				classList: {remove: () => {}, contains: () => false},
				qs: selector => ({":scope > [name^=\"product[\"]": {before: () => {}}, ":scope > .util-keypad": keypad})[selector] ?? null
			};
			const sheet = {hidden: false, qs: () => keypad, qsa: () => {}};

			global.document = {body: {classList: {remove: () => {}}}};
			global.qs = selector => ({"#stall-keypad-sheet": sheet, "#stall-rows .util-basket-row-open": row, "#stall-card-1": card})[selector] ?? null;
			global.qsa = (selector, callback) => (selector === "#stall-rows .util-basket-row-open") ? callback(row) : null;

			SellingStall.refresh = () => {};
			SellingStall.isWide = () => true;
			SellingStall.getSheet = () => sheet;
			SellingStall.getOpenRow = () => row;
			SellingStall.getKeypad = () => keypad;
			SellingStall.saved = null;
			SellingStall.opener = card;
			SellingStall.openerRing = ring;
			SellingStall.keyboard = keyboard;

			SellingStall.close(true);

			return visible;

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][2], $results[$position], $case.', l\'anneau de focus rendu à la carte n\'est pas le bon');
		}

	}

	/**
	 * Toute carte touchée ouvre le pavé de sa ligne, sans rien écrire : au bon, seuls − et + changent la quantité, et hors
	 * du bon la ligne y entre Vendu vide, que le pavé remplit. Dans la gamme d'une caisse, le toucher retient le produit
	 * ou le retire, et n'ouvre jamais le pavé, que seul son bouton ouvre (`openCard()`).
	 */
	public function testTouch(): void {

		// [gamme, au bon] => [ligne ajoutée, ligne retirée, pavé ouvert]
		$cases = [
			'au bon' => [FALSE, TRUE, [FALSE, FALSE, TRUE]],
			'hors du bon' => [FALSE, FALSE, [TRUE, FALSE, TRUE]],
			'gamme, au bon' => [TRUE, TRUE, [FALSE, TRUE, FALSE]],
			'gamme, hors du bon' => [TRUE, FALSE, [TRUE, FALSE, FALSE]],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => [$case[0], $case[1]], $cases)), '([range, inTicket]) => {

			let added = false;
			let removed = false;
			let value = null;
			let opened = false;

			const row = {};
			const card = {dataset: {product: "1"}};

			SellingStall.isRange = () => range;
			SellingStall.getRow = () => inTicket ? row : null;
			SellingStall.add = () => { added = true; return row; };
			SellingStall.remove = target => removed = (target === row);
			SellingStall.write = (node, written) => value = written;
			SellingStall.open = (target, opener) => opened = (target === row && opener === card);

			SellingStall.touch(card);

			return [added, removed, value, opened];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			[$added, $removed, $value, $opened] = $results[$position];
			[$expectedAdded, $expectedRemoved, $expectedOpened] = $cases[$case][2];
			$this->assertEquals($expectedAdded, $added, $case.', la ligne '.($expectedAdded ? 'n\'entre pas' : 'entre une seconde fois').' au bon');
			$this->assertEquals($expectedRemoved, $removed, $case.', la ligne '.($expectedRemoved ? 'reste' : 'part').' du bon');
			$this->assertEquals(NULL, $value, $case.', le toucher écrit une quantité');
			$this->assertEquals($expectedOpened, $opened, $case.', le pavé '.($expectedOpened ? 'ne s\'ouvre pas' : 's\'ouvre').' depuis la carte');
		}

	}

	/** Dans la gamme d'une caisse, le bouton du pavé ouvre celui de la ligne retenue, sans que le toucher de la carte suive. */
	public function testOpenCard(): void {

		$results = $this->play([[TRUE], [FALSE]], '([inTicket]) => {

			let stopped = false;
			let opened = false;

			const row = {};
			const card = {dataset: {product: "1"}};
			const button = {closest: () => card};

			SellingStall.getRow = () => inTicket ? row : null;
			SellingStall.open = (target, opener) => opened = (target === row && opener === card);

			SellingStall.openCard({stopPropagation: () => stopped = true}, button);

			return [stopped, opened];

		}');

		if($results === NULL) {
			return;
		}

		$this->assertEquals([TRUE, TRUE], $results[0], 'ligne retenue, le geste s\'arrête au bouton et le pavé s\'ouvre');
		$this->assertEquals([TRUE, FALSE], $results[1], 'sans ligne, rien ne s\'ouvre');

	}

	/**
	 * Le rendu d'un nœud qui contient l'étal rejoue son onrender (`parseRender()`, lime.js) : `init()` rejouée sur le même
	 * étal, dont la feuille est déjà dans le formulaire, ne l'en retire pas et n'y pose rien d'autre. Rejouée, elle
	 * retirait la feuille et posait le texte « null » à sa place, et toucher une carte n'ouvrait plus rien.
	 */
	public function testInitTwiceKeepsTheSheet(): void {

		$results = $this->play([[2]], '([inits]) => {

			const appended = [];
			let removed = 0;
			let listened = 0;

			const node = () => ({addEventListener: () => listened++});

			const sheet = node();
			const ticket = node();
			let sheetInStall = true;

			const form = {
				addEventListener: () => {},
				qs: selector => (selector === ":scope > #stall-keypad-sheet" && sheetInStall === false) ? {remove: () => removed++} : null,
				append: child => { appended.push(child); sheetInStall = false; }
			};

			const stall = {
				dataset: {},
				addEventListener: () => {},
				closest: selector => (selector === "form") ? form : null,
				qs: selector => (selector === "#stall-keypad-sheet") ? (sheetInStall ? sheet : null) : ticket,
				querySelectorAll: () => []
			};

			globalThis.qs = selector => (selector === "#stall-search") ? {dataset: {}} : null;
			globalThis.ResizeObserver = class { observe() {} disconnect() {} };

			// Rejouée sans garde, l\'initialisation lève plus loin, sur la feuille qui manque : ce qu\'elle a fait avant compte
			let thrown = null;

			try {
				for(let i = 0; i < inits; i++) {
					SellingStall.init(stall);
				}
			} catch(e) {
				thrown = String(e);
			}

			return [appended.length, appended.every(child => child === sheet), removed, thrown];

		}');

		if($results === NULL) {
			return;
		}

		[$appended, $sheetOnly, $removed, $thrown] = $results[0];

		$this->assertEquals(1, $appended, 'la feuille du pavé passe au formulaire une fois, et une seule');
		$this->assertTrue($sheetOnly, 'le formulaire reçoit autre chose que la feuille du pavé (le texte « null »)');
		$this->assertEquals(0, $removed, 'la seconde initialisation retire la feuille du pavé du formulaire');
		$this->assertEquals(NULL, $thrown, 'la seconde initialisation lève');

	}

	/**
	 * − qui retire une ligne ne referme le pavé que s'il est ouvert sur elle : celui d'une autre ligne reste ouvert.
	 */
	public function testRemoveKeepsAnotherPad(): void {

		// [pavé ouvert sur la ligne retirée]
		$results = $this->play([[TRUE], [FALSE]], '([open]) => {

			let closed = false;
			let removed = false;
			let keyboard = false;

			global.qs = selector => (selector === "#stall-card-1") ? {focus: () => keyboard = true} : null;
			SellingStall.close = () => closed = true;
			SellingStall.refresh = () => {};

			SellingStall.remove({dataset: {product: "1"}, classList: {contains: name => name === "util-basket-row-open" && open}, remove: () => removed = true});

			return [open, closed, removed, keyboard];

		}');

		if($results === NULL) {
			return;
		}

		foreach($results as [$open, $closed, $removed, $keyboard]) {
			$this->assertEquals($open, $closed, $open ? 'le pavé de la ligne retirée reste ouvert' : 'le pavé d\'une autre ligne se referme');
			$this->assertTrue($removed, 'la ligne quitte le bon');
			$this->assertEquals($open, $keyboard, $open ? 'le clavier ne revient pas sur la carte de la ligne retirée' : 'le clavier quitte le pavé d\'une autre ligne');
		}

	}


	/**
	 * Le pavé est dans sa ligne, fermée ; ouverte, dans la feuille du pavé, et nulle part pour une ligne fermée qui ne
	 * le porte plus.
	 */
	public function testGetKeypad(): void {

		// [où est le pavé] => le pavé rendu
		$cases = [
			'dans la ligne' => ['row', 'own'],
			'dans la feuille, la ligne ouverte' => ['sheet', 'moved'],
			'dans la feuille, la ligne fermée' => ['closed', NULL],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => [$case[0]], $cases)), '([where]) => {

			const own = {name: "own"};
			const moved = {name: "moved"};
			const row = {
				qs: selector => (selector === ":scope > .util-keypad" && where === "row") ? own : null,
				classList: {contains: name => name === "util-basket-row-open" && where === "sheet"}
			};

			SellingStall.getSheet = () => ({qs: selector => (selector === ".util-keypad") ? moved : null});

			return SellingStall.getKeypad(row)?.name ?? null;

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][1], $results[$position], $case.', le pavé rendu n\'est pas le bon');
		}

	}

	/**
	 * La ligne qui s'ouvre passe son pavé, avec les touches, dans la feuille, pose la vignette, le nom et le stock dans sa
	 * tête, montre la feuille, bloque le défilement de la page et marque la ligne et sa carte ; le pavé d'une autre ligne
	 * rentre d'abord dans la sienne. La ligne déjà ouverte ne fait que reprendre le focus sur Vendu.
	 */
	public function testOpen(): void {

		// [une autre ligne ouverte, la ligne déjà ouverte] => [où est le pavé, touches posées, où est le stock, vignette,
		// nom, feuille cachée, défilement bloqué, ligne marquée, carte marquée, focus sur Vendu, autre ligne refermée,
		// copie du pavé prise avant que ses touches et son stock n'y entrent, bon relu]
		$cases = [
			'aucune ligne ouverte' => [FALSE, FALSE, ['sheet', TRUE, 'head', 'vignette', 'Chou blanc', FALSE, TRUE, TRUE, 'stall-card-open', TRUE, FALSE, 'row', TRUE]],
			'une autre ligne ouverte' => [TRUE, FALSE, ['sheet', TRUE, 'head', 'vignette', 'Chou blanc', FALSE, TRUE, TRUE, 'stall-card-open', TRUE, TRUE, 'row', TRUE]],
			'la ligne déjà ouverte' => [FALSE, TRUE, ['sheet', FALSE, NULL, '', '', TRUE, FALSE, TRUE, NULL, TRUE, FALSE, 'déjà prise', FALSE]],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => array_slice($case, 0, 2), $cases)), '([another, already]) => {

			const marks = {};
			const classes = new Set(already ? ["util-basket-row-open"] : []);

			let focused = false;
			let keys = false;
			let locked = false;
			let closed = false;

			const stock = {};
			const number = {focus: () => focused = true};
			const keypad = {
				parent: already ? "sheet" : "row",
				cloneNode: deep => ({copy: deep && keys === false && stock.parent === undefined ? keypad.parent : "trop tard"}),
				qs: selector => (selector === ".stall-keypad-holder") ? {append: () => keys = true} : number,
				qsa: (selector, callback) => {
					if(selector === ":scope > .stall-keypad-stock") {
						callback(stock);
					}
				}
			};
			const row = {
				dataset: {product: "1"},
				classList: {add: name => classes.add(name), contains: name => classes.has(name)},
				closest: () => row,
				scrollIntoView: () => {},
				qs: selector => ({
					":scope > .util-keypad": (keypad.parent === "row") ? keypad : null,
					":scope > span": {innerHTML: "vignette"},
					".stall-row-name > b": {innerHTML: "Chou blanc"}
				})[selector] ?? null
			};

			const vignette = {innerHTML: ""};
			const name = {innerHTML: ""};
			const title = {append: node => node.parent = "head"};
			const head = {qs: selector => ({".selling-keypad-vignette": vignette, ".selling-keypad-title": title, ".selling-keypad-title > h3": name})[selector]};
			const body = {append: node => node.parent = "sheet"};
			const sheet = {hidden: true, qs: selector => ({".util-sheet-head": head, ".util-sheet-body": body, ".util-keypad": (keypad.parent === "sheet") ? keypad : null})[selector] ?? null};

			global.document = {body: {classList: {add: () => locked = true}}, activeElement: {matches: () => false}};
			global.qs = selector => {
				if(selector === "#stall-keys") return {};
				const match = selector.match(/^#stall-card-(\\d+)$/);
				return match ? {classList: {add: name => marks[match[1]] = name}} : null;
			};

			SellingStall.getSheet = () => sheet;
			SellingStall.getOpenRow = () => another ? {} : (already ? row : null);
			SellingStall.close = () => closed = true;
			SellingStall.isWide = () => false;
			SellingStall.saved = {copy: "déjà prise"};

			let refreshed = false;
			SellingStall.refresh = () => refreshed = true;
			SellingStall.refreshLock = () => {};

			SellingStall.open(row);

			return [keypad.parent, keys, stock.parent ?? null, vignette.innerHTML, name.innerHTML, sheet.hidden, locked, classes.has("util-basket-row-open"), marks["1"] ?? null, focused, closed, SellingStall.saved?.copy ?? null, refreshed];

		}');

		if($results === NULL) {
			return;
		}

		$labels = ['le pavé n\'est pas au bon endroit', 'les touches', 'le stock n\'est pas au bon endroit', 'la vignette de la tête', 'le nom de la tête', 'la feuille', 'le défilement de la page', 'la marque de la ligne', 'la marque de la carte', 'le focus sur Vendu', 'le pavé de l\'autre ligne', 'la copie du pavé', 'le bon relu'];

		foreach(array_keys($cases) as $position => $case) {
			foreach($cases[$case][2] as $rank => $expected) {
				$this->assertEquals($expected, $results[$position][$rank], $case.', '.$labels[$rank]);
			}
		}

	}

	/**
	 * Le bouton du pied ouvre la feuille du bon, et la referme au second geste ; ouverte, il reste marqué. Au téléphone, la
	 * feuille bloque le défilement de la page et prend le focus pour Échap. Au bureau, elle est à côté du panneau, qui
	 * garde l'un et l'autre.
	 */
	public function testOpenTicket(): void {

		// [bureau, gestes sur le bouton] => [feuille cachée, défilement bloqué, focus pris, bouton marqué]
		$cases = [
			'au téléphone' => [FALSE, 1, [FALSE, TRUE, TRUE, TRUE]],
			'au bureau' => [TRUE, 1, [FALSE, FALSE, FALSE, TRUE]],
			'au téléphone, refermée' => [FALSE, 2, [TRUE, FALSE, TRUE, FALSE]],
			'au bureau, refermée' => [TRUE, 2, [TRUE, FALSE, FALSE, FALSE]],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => [$case[0], $case[1]], $cases)), '([wide, clicks]) => {

			let locked = false;
			let focused = false;

			const ticket = {hidden: true, qs: () => ({focus: () => focused = true})};
			const chosen = new Set();
			const opener = {classList: {add: name => chosen.add(name), remove: name => chosen.delete(name)}};

			global.document = {body: {classList: {add: () => locked = true, remove: () => locked = false}}};
			global.qs = selector => (selector === "#stall-ticket") ? ticket : null;
			global.qsa = (selector, callback) => (selector === ".stall-submit-ticket") ? callback(opener) : null;
			SellingStall.resize = () => {};
			SellingStall.getStall = () => null;
			SellingStall.isWide = () => wide;

			for(let click = 0; click < clicks; click++) {
				SellingStall.toggleTicket();
			}

			return [ticket.hidden, locked, focused, chosen.has("btn-chosen")];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][2], $results[$position], $case.', la feuille du bon ne s\'ouvre ni ne se referme comme il faut');
		}

	}

	/**
	 * Le pavé rentre dans sa ligne, avant le champ du produit, avec le stock, et les touches chez elles ; la feuille se
	 * cache, et le défilement de la page se débloque, sauf sous la feuille du bon ouverte au téléphone. La ligne sans
	 * quantité quitte le bon, sans que `remove()` referme une seconde fois.
	 */
	public function testClose(): void {

		// [Vendu tapé, feuille du bon ouverte, bureau, OK, Vendu de la copie prise à l'ouverture] => [où est le pavé, où
		// est le stock, feuille cachée, touches rangées, défilement débloqué, ligne retirée, fermetures, pavé dans la
		// ligne, copie oubliée]
		$cases = [
			'une quantité, le bon fermé au téléphone' => ['3', FALSE, FALSE, TRUE, '1', ['row', 'keypad', TRUE, TRUE, TRUE, FALSE, 1, 'tapé', TRUE]],
			'une quantité, le bon ouvert au téléphone' => ['3', TRUE, FALSE, TRUE, '1', ['row', 'keypad', TRUE, TRUE, FALSE, FALSE, 1, 'tapé', TRUE]],
			'une quantité, au bureau' => ['3', TRUE, TRUE, TRUE, '1', ['row', 'keypad', TRUE, TRUE, TRUE, FALSE, 1, 'tapé', TRUE]],
			'Vendu vide' => ['', FALSE, FALSE, TRUE, '1', ['row', 'keypad', TRUE, TRUE, TRUE, TRUE, 1, 'tapé', TRUE]],
			'Vendu à zéro' => ['0', FALSE, FALSE, TRUE, '1', ['row', 'keypad', TRUE, TRUE, TRUE, TRUE, 1, 'tapé', TRUE]],
			'sans OK, les valeurs d\'avant' => ['3', FALSE, FALSE, FALSE, '1', ['gone', 'keypad', TRUE, TRUE, TRUE, FALSE, 1, 'copie', TRUE]],
			'sans OK, une carte touchée hors du bon' => ['3', FALSE, FALSE, FALSE, '', ['gone', 'keypad', TRUE, TRUE, TRUE, TRUE, 1, 'copie', TRUE]],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => array_slice($case, 0, 5), $cases)), '([number, ticketOpen, wide, commit, savedNumber]) => {

			const classes = new Set(["util-basket-row-open"]);

			let closes = 0;
			let removed = false;
			let unlocked = false;
			let keysHome = false;

			const field = {value: number};
			const stock = {parent: "head"};
			const copy = {name: "copie", parent: null, qs: () => ({value: savedNumber})};
			const keypad = {
				name: "tapé",
				parent: "sheet",
				append: node => node.parent = "keypad",
				qs: () => field,
				querySelectorAll: () => [],
				replaceWith: node => {
					node.parent = keypad.parent;
					keypad.parent = "gone";
				}
			};
			const product = {before: node => node.parent = "row"};
			const row = {
				dataset: {product: "1"},
				classList: {remove: name => classes.delete(name), contains: name => classes.has(name)},
				qs: selector => ({
					":scope > [name^=\\"product[\\"]": product,
					":scope > .util-keypad": [keypad, copy].find(node => node.parent === "row") ?? null
				})[selector] ?? null,
				remove: () => removed = true
			};
			const sheet = {
				hidden: false,
				qs: selector => ([".util-sheet-body > .util-keypad", ".util-keypad"].includes(selector) && keypad.parent === "sheet") ? keypad : null,
				qsa: (selector, callback) => {
					if(selector === ".selling-keypad-title > .stall-keypad-stock" && stock.parent === "head") {
						callback(stock);
					}
				}
			};

			global.document = {body: {classList: {remove: () => unlocked = true}}};
			global.qs = selector => ({
				"#stall-keypad-sheet": sheet,
				"#stall-rows .util-basket-row-open": classes.has("util-basket-row-open") ? row : null,
				"#stall-keys": {},
				"#stall-keys-home": {append: () => keysHome = true},
				"#stall-ticket": {hidden: ticketOpen === false}
			})[selector] ?? null;
			global.qsa = (selector, callback) => {
				if(selector === "#stall-rows .util-basket-row-open" && classes.has("util-basket-row-open")) {
					callback(row);
				}
			};

			// La vraie fermeture, comptée : une boucle entre close() et remove() la rappellerait
			SellingStall.closeOnce ??= SellingStall.close;
			SellingStall.close = (...args) => {
				closes++;
				if(closes > 3) {
					throw new Error("close() et remove() bouclent");
				}
				SellingStall.closeOnce(...args);
			};
			SellingStall.refresh = () => {};
			SellingStall.isWide = () => wide;
			SellingStall.saved = copy;

			SellingStall.close(commit);

			return [keypad.parent, stock.parent, sheet.hidden, keysHome, unlocked, removed, closes, row.qs(":scope > .util-keypad")?.name ?? null, SellingStall.saved === null];

		}');

		if($results === NULL) {
			return;
		}

		$labels = ['le pavé n\'est pas rentré dans sa ligne', 'le stock n\'est pas rentré dans le pavé', 'la feuille', 'les touches', 'le défilement de la page', 'la ligne sans quantité', 'le nombre de fermetures', 'le pavé de la ligne', 'la copie'];

		foreach(array_keys($cases) as $position => $case) {
			foreach($cases[$case][5] as $rank => $expected) {
				$this->assertEquals($expected, $results[$position][$rank], $case.', '.$labels[$rank]);
			}
		}

	}

	/**
	 * Le pavé refermé rend le clavier à ce qui l'a ouvert : la carte touchée, ou le crayon de la ligne ouverte depuis le
	 * bon, et la carte quand la ligne, sans quantité, a quitté le bon.
	 */
	public function testCloseGivesFocusBack(): void {

		// [ouvert depuis la carte, Vendu tapé, OK] => [clavier]
		$cases = [
			'depuis la carte, OK' => [TRUE, '3', TRUE, 'card'],
			'depuis la carte, sans OK' => [TRUE, '3', FALSE, 'card'],
			'depuis le bon, OK' => [FALSE, '3', TRUE, 'row'],
			'depuis le bon, Vendu vide' => [FALSE, '', TRUE, 'card'],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => array_slice($case, 0, 3), $cases)), '([fromCard, number, commit]) => {

			const classes = new Set(["util-basket-row-open"]);

			let keyboard = null;

			const field = {value: number};
			const keypad = {parent: "sheet", append: () => {}, qs: () => field, querySelectorAll: () => [], replaceWith: () => {}};
			const card = {focus: () => keyboard = "card"};
			const row = {
				dataset: {product: "1"},
				isConnected: true,
				classList: {remove: name => classes.delete(name), contains: name => classes.has(name)},
				qs: selector => ({
					":scope > [name^=\\"product[\\"]": {before: node => node.parent = "row"},
					":scope > .util-keypad": (keypad.parent === "row") ? keypad : null,
					".stall-row-edit": {focus: () => keyboard = "row"}
				})[selector] ?? null,
				remove: () => row.isConnected = false
			};
			const sheet = {hidden: false, qs: selector => (keypad.parent === "sheet") ? keypad : null, qsa: () => {}};

			global.document = {body: {classList: {remove: () => {}}}};
			global.qs = selector => ({
				"#stall-keypad-sheet": sheet,
				"#stall-rows .util-basket-row-open": classes.has("util-basket-row-open") ? row : null,
				"#stall-card-1": card,
				"#stall-ticket": null
			})[selector] ?? null;
			global.qsa = (selector, callback) => {
				if(selector === "#stall-rows .util-basket-row-open" && classes.has("util-basket-row-open")) {
					callback(row);
				}
			};

			SellingStall.refresh = () => {};
			SellingStall.isWide = () => true;
			SellingStall.saved = null;
			SellingStall.opener = fromCard ? card : null;

			SellingStall.close(commit);

			return [keyboard, SellingStall.opener];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][3], $results[$position][0], $case.', le clavier ne revient pas à ce qui a ouvert le pavé');
			$this->assertEquals(NULL, $results[$position][1], $case.', la carte qui a ouvert le pavé reste retenue');
		}

	}

	/** OK referme le pavé en gardant ce qui a été tapé ; la corbeille retire la ligne, dont le pavé se referme sans rien garder. */
	public function testPressOkCommits(): void {

		$results = $this->play([['ok'], ['trash']], '([key]) => {

			let closed = null;
			let removed = false;

			SellingStall.getOpenRow = () => ({});
			SellingStall.getKeypad = () => ({});
			SellingStall.close = commit => closed = commit ?? false;
			SellingStall.remove = () => removed = true;

			SellingStall.press({dataset: {key}});

			return [closed, removed];

		}');

		if($results === NULL) {
			return;
		}

		$this->assertEquals([TRUE, FALSE], $results[0], 'OK garde la saisie');
		$this->assertEquals([NULL, TRUE], $results[1], 'la corbeille retire la ligne');

	}

	/**
	 * Entrée dans un champ du pavé vaut OK et n'envoie pas le formulaire ; ailleurs, sans ligne ouverte, elle laisse
	 * l'envoi.
	 */
	public function testEnterInKeypadCommits(): void {

		// [cible dans les champs du pavé, ligne ouverte] => [fermeture, envoi empêché]
		$cases = [
			'un champ du pavé ouvert' => [TRUE, TRUE, [TRUE, TRUE]],
			'un champ hors du pavé' => [FALSE, TRUE, [NULL, FALSE]],
			'un champ du pavé, aucune ligne ouverte' => [TRUE, FALSE, [NULL, FALSE]],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => array_slice($case, 0, 2), $cases)), '([inKeypad, open]) => {

			let closed = null;
			let prevented = false;

			SellingStall.getOpenRow = () => open ? {} : null;
			SellingStall.close = commit => closed = commit ?? false;

			SellingStall.enter({
				key: "Enter",
				target: {matches: selector => inKeypad && selector === ".util-keypad-fields input", click: () => {}},
				preventDefault: () => prevented = true
			});

			return [closed, prevented];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][2], $results[$position], $case);
		}

	}

	/**
	 * Le bon ne suit pas la saisie : pour la ligne ouverte, il lit la copie du pavé prise à l'ouverture, et une carte
	 * touchée hors du bon n'y montre sa ligne qu'à OK.
	 */
	public function testRefreshReadsSaved(): void {

		// [ligne ouverte, Vendu de la copie, montant de la copie] => [pavé lu par la ligne, pavé lu par la carte, ligne
		// cachée, total, articles, « Aucun article » en vue]
		$cases = [
			'une ligne fermée' => [FALSE, '1', '5', ['tapé', 'tapé', FALSE, '12', '1', FALSE]],
			'la ligne ouverte, déjà au bon' => [TRUE, '1', '5', ['copie', 'copie', FALSE, '5', '1', FALSE]],
			'la ligne d\'une carte touchée hors du bon' => [TRUE, '', '', ['copie', 'copie', TRUE, '0', '0', TRUE]],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => array_slice($case, 0, 3), $cases)), '([open, savedNumber, savedPrice]) => {

			const fields = (number, price) => ({"[name^=\"number[\"]": {value: number}, "[name^=\"price[\"]": {value: price}});
			const keypad = {name: "tapé", fields: fields("3", "12"), qsa: () => {}, qs: selector => keypad.fields[selector]};
			const copy = {name: "copie", fields: fields(savedNumber, savedPrice), qs: selector => copy.fields[selector]};

			const classes = new Set(open ? ["util-basket-row-open"] : []);
			const row = {
				dataset: {product: "1"},
				classList: {contains: name => classes.has(name), toggle: (name, on) => on ? classes.add(name) : classes.delete(name)},
				qs: selector => (selector === ":scope > .util-keypad") ? keypad : null
			};

			let rowKeypad = null;
			let cardKeypad = null;
			let articles = null;
			let total = null;
			let empty = null;

			const toggle = node => ({classList: {toggle: (name, on) => node.hidden = on}});
			const nodes = {"#stall-rows-empty": {}};

			global.money = value => String(value);
			global.qsa = (selector, callback) => {
				if(selector === "#stall-rows > .stall-row") return [row];
				if(selector === ".stall-articles") callback({set textContent(value) { articles = value; }});
				if(selector === ".stall-amount") callback({set textContent(value) { total = value; }});
			};
			global.qs = selector => {
				if(selector === "#stall-card-1") return {};
				if(selector in nodes) return toggle(nodes[selector]);
				return null;
			};

			SellingStall.getStall = () => ({dataset: {labelArticle: "{value}", labelArticles: "{value}", taxes: ""}});
			SellingStall.formatPrice = () => {};
			SellingStall.writeRow = (stall, row, read) => rowKeypad = read.name;
			SellingStall.writeCard = (card, row, read) => cardKeypad = read.name;
			SellingStall.writeKeypadStock = () => {};
			SellingStall.saved = open ? copy : null;

			SellingStall.refresh();

			empty = nodes["#stall-rows-empty"].hidden === false;

			return [rowKeypad, cardKeypad, classes.has("hide"), total, articles, empty];

		}');

		if($results === NULL) {
			return;
		}

		$labels = ['le pavé que lit la ligne', 'le pavé que lit la carte', 'la ligne cachée', 'le total', 'les articles', '« Aucun article »'];

		foreach(array_keys($cases) as $position => $case) {
			foreach($cases[$case][3] as $rank => $expected) {
				$this->assertEquals($expected, $results[$position][$rank], $case.', '.$labels[$rank]);
			}
		}

	}

	/**
	 * Le libellé, l'unité ou le vide d'une case touchés mettent le focus dans son champ ; un lien, le cadenas ou la
	 * corbeille, ou le champ lui-même, gardent leur geste, et hors d'une case rien ne bouge. La case d'un champ verrouillé
	 * refuse le geste, sans focus.
	 */
	public function testFocusField(): void {

		// [dans une case, cible interactive, champ verrouillé] => [focus posé, refus joué]
		$cases = [
			'le libellé' => [TRUE, FALSE, FALSE, [TRUE, FALSE]],
			'un lien de la case' => [TRUE, TRUE, FALSE, [FALSE, FALSE]],
			'hors d\'une case' => [FALSE, FALSE, FALSE, [FALSE, FALSE]],
			'le libellé d\'un champ verrouillé' => [TRUE, FALSE, TRUE, [FALSE, TRUE]],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => array_slice($case, 0, 3), $cases)), '([inBox, interactive, locked]) => {

			let focused = false;
			let refused = false;

			const field = {focus: () => focused = true, classList: {contains: name => locked && name === "disabled"}};
			const box = {qs: selector => selector === "input.util-keypad-input" ? field : null};
			const target = {closest: selector => (selector === ".util-keypad-field") ? (inBox ? box : null) : (interactive ? {} : null)};

			global.MainJuiciness = {refuse: node => refused = (node === box)};

			SellingStall.focusField(target);

			return [focused, refused];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][3][0], $results[$position][0], $case.', le focus '.($cases[$case][3][0] ? 'ne va pas' : 'va').' au champ');
			$this->assertEquals($cases[$case][3][1], $results[$position][1], $case.', le refus '.($cases[$case][3][1] ? 'ne joue pas' : 'joue'));
		}

	}

	/**
	 * Une touche du pavé remplace la valeur que le focus a sélectionnée, et sans elle s'écrit à la fin de la valeur, où
	 * que soit le curseur ; l'effacement fait de même, et le signe inverse la valeur. Un champ verrouillé ne reçoit rien,
	 * et la touche ne va à aucun autre.
	 */
	public function testPressReplacesThenAppends(): void {

		// [valeur du champ, touches, champ du focus verrouillé, valeur sélectionnée par le focus] => [valeur écrite, champ écrit]
		$cases = [
			'la première touche remplace la valeur sélectionnée' => ['10', ['5'], FALSE, TRUE, ['5', 'focus']],
			'la seconde s\'ajoute' => ['10', ['5', '3'], FALSE, TRUE, ['53', 'focus']],
			'la virgule d\'abord' => ['10', ['comma', '5'], FALSE, TRUE, ['0.5', 'focus']],
			'une seconde virgule n\'écrit rien' => ['10', ['5', 'comma', '3', 'comma'], FALSE, TRUE, ['5.3', 'focus']],
			'le premier effacement vide la valeur sélectionnée' => ['10', ['back'], FALSE, TRUE, ['', 'focus']],
			'l\'effacement après une touche retire un chiffre' => ['10', ['5', '3', 'back'], FALSE, TRUE, ['5', 'focus']],
			'le signe inverse la valeur' => ['10', ['sign'], FALSE, FALSE, ['-10', 'focus']],
			'le signe inversé deux fois' => ['10', ['sign', 'sign'], FALSE, FALSE, ['10', 'focus']],
			'le signe garde la valeur sélectionnée' => ['10', ['sign'], FALSE, TRUE, ['-10', 'focus']],
			'le signe après une virgule garde le chiffre' => ['10', ['8', 'comma', 'sign'], FALSE, TRUE, ['-8', 'focus']],
			'le signe sur un champ vide attend le chiffre' => ['', ['sign', '5'], FALSE, TRUE, ['-5', 'focus']],
			'le signe sur le seul moins le retire' => ['', ['sign', 'sign', '5'], FALSE, TRUE, ['5', 'focus']],
			'la virgule sur une sélection qui en porte une la remplace' => ['9.00', ['comma', '5'], FALSE, TRUE, ['0.5', 'focus']],
			'sans la sélection du focus, la touche s\'écrit à la fin' => ['12.5', ['7'], FALSE, FALSE, ['12.57', 'focus']],
			'la virgule s\'ajoute à la valeur gardée' => ['125', ['comma', '5'], FALSE, FALSE, ['125.5', 'focus']],
			'l\'effacement sans sélection retire le dernier chiffre' => ['125', ['back'], FALSE, FALSE, ['12', 'focus']],
			'le champ verrouillé' => ['25.00', ['4'], TRUE, TRUE, ['25.00', 'focus']],
			'une cinquième décimale n\'écrit rien' => ['10', ['9', 'comma', '6', '5', '5', '5', '5'], FALSE, TRUE, ['9.6555', 'focus']],
			'la décimale de trop après une valeur pleine n\'écrit rien' => ['1.2345', ['6'], FALSE, FALSE, ['1.2345', 'focus']],
			'l\'effacement rouvre la dernière décimale' => ['1.2345', ['back', '6'], FALSE, FALSE, ['1.2346', 'focus']],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => array_slice($case, 0, 4), $cases)), '([value, keys, locked, selected]) => {

			'.$this->getEditor().'

			const focus = make("number[1]", value, locked);
			const free = make("unitPrice[1]", "", false);
			const keypad = {contains: node => node === focus || node === free, qs: selector => selector.startsWith(".util-keypad-field:not(.hide)") ? free : null};

			SellingStall.getOpenRow = () => ({});
			SellingStall.getKeypad = () => keypad;
			SellingStall.keyField = focus;
			SellingStall.keySelected = selected;

			if(locked === false) {
				focus.focus();
			}

			keys.forEach(key => SellingStall.press({dataset: {key}}));

			const field = (document.activeElement === free) ? "free" : "focus";

			return [(field === "focus") ? focus.value : free.value, field];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][4], $results[$position], $case);
		}

	}

	/**
	 * Sans champ actif, comme après le verrou posé sur celui qui l'était, une touche du pavé n'écrit nulle part et ne
	 * donne le focus à aucun champ.
	 */
	public function testPressWithoutField(): void {

		// [touche] => [valeur du champ libre, focus donné]
		$cases = [
			'un chiffre' => ['5', ['', FALSE]],
			'l\'effacement' => ['back', ['', FALSE]],
			'la virgule' => ['comma', ['', FALSE]],
			'le signe' => ['sign', ['', FALSE]],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => [$case[0]], $cases)), '([key]) => {

			'.$this->getEditor().'

			const free = make("unitPrice[1]", "", false);
			let focused = false;
			free.focus = () => focused = true;
			const keypad = {contains: node => node === free, qs: () => free};

			SellingStall.getOpenRow = () => ({});
			SellingStall.getKeypad = () => keypad;
			SellingStall.keyField = null;

			SellingStall.press({dataset: {key}});

			return [free.value, focused];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][1], $results[$position], $case);
		}

	}

	/**
	 * Le clavier tape un chiffre et le Retour arrière comme dans un champ numérique, que le navigateur écrit sur la
	 * sélection ou au curseur ; la virgule et le point, et le signe moins, jouent leur touche du pavé ; les flèches, la
	 * tabulation et les raccourcis restent au navigateur, un autre caractère, % compris, n'écrit rien, et hors d'un champ
	 * du pavé ouvert rien ne change.
	 */
	public function testType(): void {

		// [touche, Ctrl, dans un champ du pavé, ligne ouverte, case qui montre le texte tapé] => [touche du pavé jouée, défaut empêché]
		$cases = [
			'un chiffre' => ['7', FALSE, TRUE, TRUE, FALSE, [NULL, FALSE]],
			'la virgule' => [',', FALSE, TRUE, TRUE, FALSE, ['comma', TRUE]],
			'le point' => ['.', FALSE, TRUE, TRUE, FALSE, ['comma', TRUE]],
			'le signe moins' => ['-', FALSE, TRUE, TRUE, FALSE, ['sign', TRUE]],
			'le pourcentage, sans touche du pavé' => ['%', FALSE, TRUE, TRUE, FALSE, [NULL, TRUE]],
			'Retour arrière' => ['Backspace', FALSE, TRUE, TRUE, FALSE, [NULL, FALSE]],
			'le signe plus' => ['+', FALSE, TRUE, TRUE, FALSE, [NULL, TRUE]],
			'une lettre' => ['e', FALSE, TRUE, TRUE, FALSE, [NULL, TRUE]],
			'un chiffre sous un texte tapé que le champ ne porte pas' => ['7', FALSE, TRUE, TRUE, TRUE, ['7', TRUE]],
			'Retour arrière sous ce texte' => ['Backspace', FALSE, TRUE, TRUE, TRUE, ['back', TRUE]],
			'une flèche sous ce texte' => ['ArrowLeft', FALSE, TRUE, TRUE, TRUE, [NULL, FALSE]],
			'une flèche' => ['ArrowLeft', FALSE, TRUE, TRUE, FALSE, [NULL, FALSE]],
			'un raccourci' => ['5', TRUE, TRUE, TRUE, FALSE, [NULL, FALSE]],
			'hors d\'un champ du pavé' => ['5', FALSE, FALSE, TRUE, FALSE, [NULL, FALSE]],
			'aucune ligne ouverte' => ['5', FALSE, TRUE, FALSE, FALSE, [NULL, FALSE]],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => array_slice($case, 0, 5), $cases)), '([key, ctrl, inKeypad, open, typed]) => {

			let pressed = null;
			let prevented = false;

			SellingStall.getOpenRow = () => open ? {} : null;
			SellingStall.keyTextBox = typed ? {dataset: {}} : null;
			SellingStall.press = button => pressed = button.dataset.key;

			SellingStall.type({
				key,
				ctrlKey: ctrl,
				metaKey: false,
				altKey: false,
				isComposing: false,
				target: {matches: () => inKeypad},
				preventDefault: () => prevented = true
			});

			return [pressed, prevented];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][5], $results[$position], $case);
		}

	}

	/**
	 * Le pavé tient le texte tapé : une virgule au bout de la valeur, ou un moins seul, que le champ numérique ne porte
	 * pas, se montre dans la case, avec le séparateur de la langue du navigateur, et le champ garde le nombre déjà écrit ;
	 * la touche suivante l'écrit. Un moins seul ne passe pas OK, ni une saisie que le champ ne lit pas, qu'il prendrait
	 * pour une quantité nulle.
	 */
	public function testSeparator(): void {

		// [langue du navigateur, valeur du champ, touches] => [valeur, texte montré par la case]
		$cases = [
			'la virgule attend son chiffre' => ['fr-FR', '8', ['comma'], ['8', '8,']],
			'le chiffre suivant l\'écrit' => ['fr-FR', '8', ['comma', '5'], ['8.5', NULL]],
			'une langue qui écrit le point' => ['en-US', '8', ['comma'], ['8', '8.']],
			'une langue à un autre séparateur montre la virgule' => ['ar-EG', '8', ['comma'], ['8', '8,']],
			'rien avant la virgule' => ['fr-FR', '', ['comma'], ['0', '0,']],
			'un moins seul' => ['fr-FR', '', ['sign'], ['', '-']],
			'un moins avant la virgule' => ['fr-FR', '', ['sign', 'comma', '5'], ['-0.5', NULL]],
			'l\'effacement retire la virgule' => ['fr-FR', '8', ['comma', 'back'], ['8', NULL]],
			'un second séparateur n\'écrit rien' => ['fr-FR', '8', ['comma', '5', 'comma'], ['8.5', NULL]],
			'un zéro après la virgule reste' => ['fr-FR', '8', ['comma', '0'], ['8.0', NULL]],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => array_slice($case, 0, 3), $cases)), '([language, value, keys]) => {

			'.$this->getEditor().'

			Object.defineProperty(globalThis, "navigator", {value: {language}, configurable: true});

			const field = make("number[1]", value, false);
			const keypad = {contains: node => node === field, qs: () => field};

			SellingStall.getOpenRow = () => ({});
			SellingStall.getKeypad = () => keypad;
			SellingStall.keyField = field;
			SellingStall.keySelected = false;

			field.focus();

			keys.forEach(key => SellingStall.press({dataset: {key}}));

			return [field.value, field.box.dataset.typed ?? null];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][3], $results[$position], $case);
		}

		// [touches avant OK] => [OK refusé, pavé validé]
		$commits = [
			'OK sur un moins seul' => [['sign'], [TRUE, FALSE]],
			'OK sur une virgule au bout' => [['8', 'comma'], [FALSE, TRUE]],
			'OK sur un nombre' => [['8'], [FALSE, TRUE]],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => [$case[0]], $commits)), '([keys]) => {

			'.$this->getEditor().'

			Object.defineProperty(globalThis, "navigator", {value: {language: "fr-FR"}, configurable: true});

			let refused = false;
			let validated = false;

			const field = make("number[1]", "", false);
			const keypad = {contains: node => node === field, qs: () => field};

			globalThis.MainJuiciness = {refuse: () => refused = true};

			SellingStall.getOpenRow = () => ({});
			SellingStall.getKeypad = () => keypad;
			SellingStall.validate = () => validated = true;
			SellingStall.keyField = field;
			SellingStall.keySelected = false;

			field.focus();

			[...keys, "ok"].forEach(key => SellingStall.press({dataset: {key}}));

			return [refused, validated];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($commits) as $position => $case) {
			$this->assertEquals($commits[$case][1], $results[$position], $case);
		}

		// [champ illisible, OK] => [refusé, pavé fermé]
		$closes = [
			'OK sur une saisie illisible' => [TRUE, TRUE, [TRUE, FALSE]],
			'OK sur une saisie lisible' => [FALSE, TRUE, [FALSE, TRUE]],
			'Échap sur une saisie illisible' => [TRUE, FALSE, [FALSE, TRUE]],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => array_slice($case, 0, 2), $closes)), '([unreadable, commit]) => {

			let refused = false;
			let closed = false;

			const field = {validity: {badInput: unreadable}, closest: () => ({}), focus: () => {}};

			globalThis.MainJuiciness = {refuse: () => refused = true};
			global.qsa = () => closed = true;
			global.qs = () => null;

			SellingStall.getSheet = () => null;
			SellingStall.getOpenRow = () => ({});
			SellingStall.getKeypad = () => ({querySelectorAll: () => [field]});

			SellingStall.close(commit);

			return [refused, closed];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($closes) as $position => $case) {
			$this->assertEquals($closes[$case][2], $results[$position], $case);
		}

	}

	/**
	 * Le champ touché garde la valeur que le focus a sélectionnée, que le relâché du clic déplacerait, et la première
	 * touche du pavé la remplace encore : elle s'écrivait à la suite, « 68 » touché puis 8 donnant « 688 ». Après une
	 * frappe, ou au clic suivant, le toucher place le curseur et la touche écrit à la suite.
	 */
	public function testSelectField(): void {

		// [rien tapé depuis le focus, clics] => [sélections posées, la valeur après la touche 8 sur « 68 »]
		$cases = [
			'le focus sans clic' => [TRUE, 0, [0, '8']],
			'le clic qui donne le focus' => [TRUE, 1, [1, '8']],
			'le clic suivant' => [TRUE, 2, [1, '688']],
			'après une frappe' => [FALSE, 1, [0, '688']],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => array_slice($case, 0, 2), $cases)), '([untouched, clicks]) => {

			'.$this->getEditor().'

			let selected = 0;

			const field = make("number[1]", "68", false);
			field.matches = () => true;
			field.select = () => selected++;

			const keypad = {contains: node => node === field, qs: () => null};

			SellingStall.getOpenRow = () => ({});
			SellingStall.getKeypad = () => keypad;
			SellingStall.keyField = field;
			SellingStall.keySelected = untouched;
			SellingStall.keyClick = true;

			field.focus();

			for(let click = 0; click < clicks; click++) {
				SellingStall.selectField(field);
			}

			SellingStall.press({dataset: {key: "8"}});

			return [selected, field.value];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][2], $results[$position], $case);
		}

	}

	/**
	 * Le champ verrouillé sort de la tabulation, les autres y reviennent, et celui qui vient de recevoir le verrou rend le
	 * focus au panneau de la feuille, pas au premier champ libre : aucun champ n'est plus actif.
	 */
	public function testRefreshLock(): void {

		// [le focus sur le champ qui reçoit le verrou] => [tabulation du champ verrouillé, attribut retiré du champ libre, champ libre au focus, panneau de la feuille au focus, champ actif]
		$cases = [
			'le focus ailleurs' => [FALSE, [-1, TRUE, FALSE, FALSE, 'free']],
			'le focus sur le champ verrouillé' => [TRUE, [-1, TRUE, FALSE, TRUE, NULL]],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => [$case[0]], $cases)), '([onLocked]) => {

			let freeFocused = false;

			let panelFocused = false;

			const panel = {focus: () => panelFocused = true};
			const locked = {tabIndex: 0, classList: {contains: name => name === "disabled"}, removeAttribute: () => {}, closest: selector => (selector === ".util-sheet-panel") ? panel : null};
			const free = {tabIndex: -1, removed: false, classList: {contains: () => false}, removeAttribute: function(name) { this.removed = (name === "tabindex"); }, focus: () => freeFocused = true};
			const keypad = {
				qsa: (selector, callback) => selector.startsWith("input") ? [locked, free].forEach(callback) : null,
				qs: () => free,
				contains: node => node === locked || node === free
			};

			SellingStall.getOpenRow = () => ({});
			SellingStall.getKeypad = () => keypad;
			SellingStall.keyField = onLocked ? locked : free;

			SellingStall.refreshLock();

			return [locked.tabIndex, free.removed, freeFocused, panelFocused, (SellingStall.keyField === free) ? "free" : SellingStall.keyField];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][1], $results[$position], $case);
		}

	}

	/**
	 * La pastille du stock dans le pavé prend l'état de celle de la carte, que le pavé soit dans sa ligne ou ouvert dans
	 * la feuille, et ne bouge pas sans carte.
	 */
	public function testWriteKeypadStock(): void {

		// [la carte en alerte, la ligne ouverte, une carte, le pavé déjà en alerte] => [la pastille du pavé en alerte, la pastille du pavé neutre]
		$cases = [
			'carte en alerte, pavé dans la ligne' => [TRUE, FALSE, TRUE, FALSE, [TRUE, FALSE]],
			'carte neutre, pavé dans la ligne' => [FALSE, FALSE, TRUE, FALSE, [FALSE, TRUE]],
			'carte en alerte, pavé ouvert' => [TRUE, TRUE, TRUE, FALSE, [TRUE, FALSE]],
			'carte revenue au neutre, pavé en alerte' => [FALSE, FALSE, TRUE, TRUE, [FALSE, TRUE]],
			'sans carte' => [TRUE, FALSE, FALSE, FALSE, [FALSE, TRUE]],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => [$case[0], $case[1], $case[2], $case[3]], $cases)), '([warning, open, withCard, before]) => {

			const classes = names => {
				const list = new Set(names);
				return {contains: name => list.has(name), toggle: (name, on) => on ? list.add(name) : list.delete(name)};
			};

			const stock = {classList: classes(["badge", before ? "badge-warning" : "badge-neutral"])};
			const source = {classList: classes(["badge", warning ? "badge-warning" : "badge-neutral"])};
			const card = withCard ? {qs: selector => (selector === ":scope > .stall-card-stock") ? source : null} : null;
			const row = {
				classList: {contains: name => open && name === "util-basket-row-open"},
				qs: selector => (open === false && selector === ":scope > .util-keypad > .stall-keypad-stock") ? stock : null
			};

			SellingStall.getSheet = () => ({qs: selector => (open && selector === ".selling-keypad-title > .stall-keypad-stock") ? stock : null});

			SellingStall.writeKeypadStock(card, row);

			return [stock.classList.contains("badge-warning"), stock.classList.contains("badge-neutral")];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][4], $results[$position], $case);
		}

	}

	/**
	 * Le bouton Colisage pose le colisage et la croix de sa case le retire, dans le pavé de la ligne ouverte ; le focus va
	 * au champ du colisage posé, ou à la quantité qui se compte alors dans l'unité du produit.
	 */
	public function testPackagingToggle(): void {

		// [colisage posé] => [geste, champ au focus]
		$cases = [
			'le colisage retiré' => [TRUE, ['remove', 'number']],
			'le colisage posé' => [FALSE, ['add', 'packaging']],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => [$case[0]], $cases)), '([hasPackaging]) => {

			let gesture = null;
			let focused = null;

			const wrapper = {classList: {contains: name => name === "hide" && hasPackaging === false}};
			const packaging = {closest: () => wrapper, focus: () => focused = "packaging"};
			const number = {focus: () => focused = "number"};
			const keypad = {qs: selector => ({"[name^=\\"packaging\\"]": packaging, "[name^=\\"number\\"]": number})[selector]};

			global.Item = {addPackaging: () => gesture = "add", removePackaging: () => gesture = "remove"};
			SellingStall.refresh = () => {};

			// Le bouton touché retrouve son pavé, dans la feuille comme dans une ligne fermée sans ligne ouverte
			SellingStall.getOpenRow = () => null;
			SellingStall.packaging({closest: selector => (selector === ".item-write") ? keypad : null});

			return [gesture, focused];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			[$gesture, $focused] = $results[$position];
			[$gestureExpected, $focusedExpected] = $cases[$case][1];
			$this->assertEquals($gestureExpected, $gesture, $case.', le geste n\'est pas le bon');
			$this->assertEquals($focusedExpected, $focused, $case.', le focus ne va pas au bon champ');
		}

	}

	/**
	 * La touche Remise pose la case du prix remisé quand elle n'est pas là, par le bouton caché qui la déplie, et y passe
	 * le focus ; la case en vue, elle la retire par sa croix et rend le focus au prix unitaire. Le prix unitaire
	 * verrouillé, le bouton indisponible, elle ne fait rien.
	 */
	public function testPressDiscount(): void {

		// [case du prix remisé en vue, bouton indisponible] => [bouton basculé, focus au prix remisé, croix cliquée, focus au prix unitaire]
		$cases = [
			'la case en vue' => [TRUE, FALSE, FALSE, FALSE, TRUE, TRUE],
			'la case absente' => [FALSE, FALSE, TRUE, TRUE, FALSE, FALSE],
			'le prix unitaire verrouillé' => [FALSE, TRUE, FALSE, FALSE, FALSE, FALSE],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => [$case[0], $case[1]], $cases)), '([visible, disabled]) => {

			let switched = false;
			let focused = false;
			let removed = false;
			let back = false;

			const discount = {focus: () => focused = true};
			const unitPrice = {focus: () => back = true};
			const trash = {click: () => removed = true};
			const link = {dataset: {visible: visible ? "1" : "0"}, classList: {contains: name => disabled && name === "disabled"}};

			globalThis.PriceInitial = {switch: target => switched = (target === link)};

			SellingStall.getOpenRow = () => ({});
			SellingStall.getKeypad = () => ({qs: selector => ({
				"[data-price-discount=\"link\"]": link,
				"[data-price-discount=\"trash\"]": trash,
				"[name^=\"unitPriceDiscount\"]": discount
			})[selector] ?? unitPrice});

			SellingStall.press({dataset: {key: "discount"}});

			return [switched, focused, removed, back];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals(array_slice($cases[$case], 2), $results[$position], $case);
		}

	}

	/** Chaque jeton dit son genre devant sa valeur, et la composition n'a que son genre. */
	public function testGetFilters(): void {

		// [valeurs des jetons] => filtres
		$cases = [
			'aucun jeton' => [[], []],
			'une catégorie et un catalogue' => [['category:12', 'catalog:89'], ['category' => '12', 'catalog' => '89']],
			'les produits sans catégorie' => [['category:empty'], ['category' => 'empty']],
			'une période de vente' => [['sold:30'], ['sold' => '30']],
			'la composition' => [['composed'], ['composed' => 'composed']],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => [$case[0]], $cases)), '([values]) => {

			global.qs = () => ({});
			global.UtilOmnibox = {getTokens: () => values.map(value => ({value: value}))};

			return SellingStall.getFilters();

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][1], $results[$position], $case.', les filtres lus ne sont pas les bons');
		}

	}

	/**
	 * Chaque catégorie de la liste dit le nombre de produits que laissent les autres filtres, et celle qu'ils vident
	 * quitte la liste, comme la famille entière quand une seule catégorie reste. Les autres familles restent telles
	 * quelles, et la liste ouverte se refait.
	 */
	public function testWriteSuggestions(): void {

		// [liste ouverte, produits par catégorie] => [valeurs proposées, détails, liste refaite]
		$cases = [
			'la liste ouverte' => [TRUE, ['12' => 3, '14' => 1], [['composed', 'sold:15', 'category:12', 'category:14', 'catalog:89'], [NULL, NULL, '3', '1', NULL], TRUE]],
			'la liste fermée' => [FALSE, ['12' => 3, '14' => 1], [['composed', 'sold:15', 'category:12', 'category:14', 'catalog:89'], [NULL, NULL, '3', '1', NULL], FALSE]],
			'une catégorie vidée' => [TRUE, ['12' => 3, '14' => 0, '16' => 2], [['composed', 'sold:15', 'category:12', 'catalog:89'], [NULL, NULL, '3', NULL], TRUE]],
			'une seule catégorie restante' => [TRUE, ['12' => 3], [['composed', 'sold:15', 'catalog:89'], [NULL, NULL, NULL], TRUE]],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => [$case[0], $case[1]], $cases)), '([open, counts]) => {

			let suggestions = null;
			let rendered = false;

			const base = [
				{group: "Vendus récemment", label: "Dans la dernière composition", value: "composed"},
				{group: "Vendus récemment", label: "Vendus ces 15 jours", value: "sold:15"},
				{group: "Catégorie", label: "Légumes", value: "category:12", detail: "5"},
				{group: "Catégorie", label: "Fruits", value: "category:14", detail: "2"},
				{group: "Catalogue", label: "Magasins", value: "catalog:89", token: "Catalogue Magasins"}
			];

			const box = {qs: () => open ? {} : null};

			SellingStall.getSuggestions = () => base;
			global.UtilOmnibox = {setSuggestions: (node, list) => suggestions = list, render: () => rendered = true};

			SellingStall.writeSuggestions(box, counts);

			return [suggestions.map(one => one.value), suggestions.map(one => one.detail ?? null), rendered];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][2], $results[$position], $case.', la liste proposée n\'est pas la bonne');
		}

	}

	/**
	 * Le mot tapé et les jetons filtrent ensemble : le mot cherche dans ce que les jetons gardent. Le bout du champ dit le
	 * nombre de produits en vue, et rien quand le vide le dit. Le champ est écouté à chaque frappe et à chaque jeton, et
	 * Entrée sans ligne visée ne pose aucun filtre.
	 */
	public function testSearchWord(): void {

		$source = file_get_contents(LIME_DIRECTORY.'/commercialisation/selling/static/js/stall.js');
		$this->assertTrue(str_contains($source, "document.delegateEventListener('input', '#stall-search .util-omnibox-input', () => SellingStall.search());"), 'le champ de recherche n\'est plus écouté');
		$this->assertTrue(str_contains($source, "document.delegateEventListener('omnibox', '#stall-search', () => SellingStall.search());"), 'un jeton posé ou retiré laisse l\'étal tel quel');
		$this->assertTrue(str_contains($source, "document.delegateEventListener('omniboxenter', '#stall-search', e => e.preventDefault());"), 'Entrée sans ligne visée pose la première ligne');

		// [mot tapé, jetons] => [cartes en vue, compte, produits comptés par catégorie, vide montré]
		$cases = [
			'toma' => ['toma', [], [['tomate-ronde'], '1 produit', ['1' => 1], FALSE]],
			'Tomate, avec la majuscule' => ['Tomate', [], [['tomate-ronde'], '1 produit', ['1' => 1], FALSE]],
			'le champ vide' => ['', [], [['tomate-ronde', 'carotte'], '2 produits', ['1' => 1, '2' => 1], FALSE]],
			'une catégorie' => ['', ['category:2'], [['carotte'], '1 produit', ['1' => 1, '2' => 1], FALSE]],
			'un mot tapé sous une catégorie' => ['toma', ['category:2'], [[], '', ['1' => 1], TRUE]],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => [$case[0], $case[1]], $cases)), '([word, values]) => {

			const node = (properties = {}) => ({classList: {toggle: () => {}, add: () => {}, remove: () => {}}, ...properties});
			const hidden = {};
			const card = (name, category) => node({dataset: {name: name, category: category, product: name}, classList: {toggle: (cls, on) => hidden[name] = on}});
			const cards = [card("tomate-ronde", "1"), card("carotte", "2")];
			const group = node({qsa: (selector, callback) => cards.forEach(callback)});
			const count = {textContent: null};
			let empty = null;
			let counted = null;

			const stall = node({
				dataset: {labelProduct: "{value} produit", labelProducts: "{value} produits"},
				qsa: (selector, callback) => (selector === ".stall-category") ? callback(group) : null
			});
			// Une boite hors du formulaire de composition, sans champ de catalogue à tenir
			const box = {qs: () => count, closest: () => null};

			global.Item = {searchCatalogsPrices: {}, writeCatalogPrice: () => {}};
			global.UtilOmnibox = {getTokens: () => values.map(value => ({value: value}))};
			global.qs = selector => ({"#stall-search": box, "#stall-search .util-omnibox-input": {value: word}, "#stall-empty": {classList: {toggle: (cls, on) => empty = (on === false)}}})[selector] ?? node();
			SellingStall.getStall = () => stall;
			SellingStall.arrange = () => {};
			SellingStall.writeSuggestions = (node, counts) => counted = counts;

			SellingStall.search();

			return [cards.map(card => card.dataset.name).filter(name => hidden[name] === false), count.textContent, counted, empty];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][2][0], $results[$position][0], $case.', les cartes en vue ne sont pas les bonnes');
			$this->assertEquals($cases[$case][2][1], $results[$position][1], $case.', le compte n\'est pas le bon');
			$this->assertEquals($cases[$case][2][2], $results[$position][2], $case.', les catégories ne sont pas recomptées sous les autres filtres');
			$this->assertEquals($cases[$case][2][3], $results[$position][3], $case.', le vide '.($cases[$case][2][3] ? 'ne se montre pas' : 'se montre'));
		}

	}

	/**
	 * Échap dans le champ de recherche où l'on a tapé, ou dont la liste est ouverte, ferme la liste et vide le mot, les
	 * jetons gardés, et retient l'appui : le panneau de la vente reste ouvert. Le champ vide, ou le focus ailleurs, Échap referme le pavé ouvert, et le clavier
	 * revient sur la ligne, ou sur la carte quand la ligne, sans quantité, a quitté le bon.
	 */
	public function testEscapeClearsSearch(): void {

		// [focus dans le champ, texte du champ, pavé ouvert, liste ouverte] => [liste fermée et mot vidé, pavé fermé, appui retenu]
		$cases = [
			'un mot tapé' => [TRUE, 'toma', FALSE, FALSE, [TRUE, FALSE, TRUE]],
			'un mot tapé, un pavé ouvert' => [TRUE, 'toma', TRUE, FALSE, [TRUE, FALSE, TRUE]],
			'la liste ouverte, le champ vide' => [TRUE, '', FALSE, TRUE, [TRUE, FALSE, TRUE]],
			'le champ vide, un pavé ouvert' => [TRUE, '', TRUE, FALSE, [FALSE, TRUE, TRUE]],
			'le focus ailleurs, un pavé ouvert' => [FALSE, 'toma', TRUE, FALSE, [FALSE, TRUE, TRUE]],
			'le champ vide, rien d\'ouvert' => [TRUE, '', FALSE, FALSE, [FALSE, FALSE, FALSE]],
		];

		$results = $this->play(array_values(array_map(fn(array $case) => array_slice($case, 0, 4), $cases)), '([focused, word, open, listOpen]) => {

			let dismissed = null;
			let searched = false;
			let closed = false;

			const box = {id: "stall-search", qs: () => listOpen ? {} : null};
			const search = {value: word, closest: selector => (selector === "#stall-search") ? box : null};
			const row = {dataset: {product: "1"}};

			global.document = {activeElement: focused ? search : null};
			global.UtilOmnibox = {dismiss: node => dismissed = node, clear: () => { throw new Error("la croix retire aussi les jetons"); }};
			global.qs = selector => ({"#stall-search .util-omnibox-input": search, "#stall-rows .util-basket-row-open": open ? row : null, "#stall-ticket": null})[selector] ?? null;
			SellingStall.close = () => closed = true;
			SellingStall.search = () => searched = true;

			const held = SellingStall.closeEscape();

			return [dismissed === box && searched && search.value === "", closed, held];

		}');

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			[$clearedExpected, $closedExpected, $heldExpected] = $cases[$case][4];
			$this->assertEquals($clearedExpected, $results[$position][0], $case.', la liste et le mot '.($clearedExpected ? 'restent' : 'sont fermés'));
			$this->assertEquals($closedExpected, $results[$position][1], $case.', le pavé '.($closedExpected ? 'reste ouvert' : 'se ferme'));
			$this->assertEquals($heldExpected, $results[$position][2], $case.', l\'appui '.($heldExpected ? 'atteint le panneau' : 'est retenu'));
		}

	}

	/**
	 * Un champ numérique tel que le pavé l'emploie : il garde la valeur qu'un script lui écrit, sa case porte le texte
	 * que le pavé y montre, et le focus le rend actif. Le pavé repart sans texte tapé à chaque cas.
	 */
	private function getEditor(): string {

		return '
			const editor = {activeElement: null};
			global.document = editor;
			SellingStall.keyText = null;
			SellingStall.keyTextBox = null;
			const make = (name, value, disabled) => {
				const field = {name, value, step: "0.0001", box: {dataset: {}}, classList: {contains: className => disabled && className === "disabled"}, dispatchEvent: () => {}};
				field.closest = () => field.box;
				field.focus = () => editor.activeElement = field;
				return field;
			};
		';

	}

	/**
	 * Joue `$gesture`, une fonction js qui reçoit un cas et rend son résultat, sur chacun des cas.
	 */
	private function play(array $cases, string $gesture): ?array {

		$sources = '';

		foreach([['main/main/static/js/keypad.js', "\nclass MainKeypad {"], ['commercialisation/selling/static/js/keypad.js', "\nclass SellingKeypad extends MainKeypad {"], ['commercialisation/selling/static/js/stall.js', "\nclass SellingStall extends SellingKeypad {"],['framework/util/static/js/lime.js', "\nfunction round("], ['framework/util/static/js/lime.js', "\nString.prototype.toFqn = function() {"]] as [$file, $head]) {

			$source = file_get_contents(LIME_DIRECTORY.'/'.$file);

			$start = strpos($source, $head);
			$end = ($start === FALSE) ? FALSE : strpos($source, "\n}\n", $start);

			if($this->assertDecorPresent($start !== FALSE and $end !== FALSE, $file.' déclare '.trim($head, "\n {(")) === FALSE) {
				return NULL;
			}

			$sources .= substr($source, $start, $end - $start + 2);

		}

		$script = $sources.'
			process.stdout.write(JSON.stringify('.json_encode($cases).'.map('.$gesture.')));
		';

		$results = \scene\NodeTest::run($this, $script, 'ce test éprouve les gestes de l\'étal');

		if($this->assertTrue(count($results) === count($cases), 'node rend un résultat par cas') === FALSE) {
			return NULL;
		}

		return $results;

	}

}
?>
