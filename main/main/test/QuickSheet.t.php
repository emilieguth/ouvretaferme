<?php
namespace main;

/**
 * L'envoi de la feuille de modification rapide (`QuickSheetUi`, `MainQuickSheet`) : la question de `quickConfirm` se
 * pose avant que `form.js` envoie le formulaire, et un refus le retient. Une feuille sans question envoie sans rien
 * demander, et un formulaire hors de la feuille ouverte n'est pas le sien.
 *
 * quickSheet.js tourne dans node tel quel, `MainKeypad` et `Lime.Escape` doublés. L'écoute de `window` en capture reçoit l'envoi la
 * première, comme dans le navigateur ; `form.js`, qui écoute le document en capture, vient ensuite, et seulement si
 * l'envoi n'a pas été arrêté (`stopImmediatePropagation()`). Le test relève dans l'ordre la question posée et l'envoi.
 *
 * La réponse réussie de l'envoi ferme la feuille, celle d'une recherche partie de sa case (l'autocomplétion) la laisse
 * ouverte : l'écoute de `ajaxAfterFetch` sur le document reçoit chaque réponse avec son déclencheur.
 *
 * La feuille ouverte se cale sur la zone visible, que le clavier du téléphone réduit : `visualViewport` est doublé, et
 * le test relève ce que la feuille pose à chaque changement. Le placement qui en découle s'éprouve dans Chrome.
 *
 * Lancement : dev/test package=main file=QuickSheet
 */
class QuickSheetTest extends \Test {

	public function testConfirmBeforeSubmit(): void {

		// [question posée par la feuille, réponse à la question, formulaire envoyé] => [ce qui s'est passé, dans l'ordre]
		$cases = [
			'la question acceptée' => [s("Voulez-vous continuer ?"), TRUE, 'sheet', ['confirm', 'envoi']],
			'la question refusée' => [s("Voulez-vous continuer ?"), FALSE, 'sheet', ['confirm']],
			'une feuille sans question' => [NULL, FALSE, 'sheet', ['envoi']],
			'un formulaire hors de la feuille ouverte' => [s("Voulez-vous continuer ?"), FALSE, 'other', ['envoi']],
			'aucune feuille ouverte' => [s("Voulez-vous continuer ?"), FALSE, 'closed', ['envoi']],
		];

		$results = $this->play(array_values(array_map(fn($case) => array_slice($case, 0, 3), $cases)));

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][3], $results[$position], $case.', la question et l\'envoi ne se suivent pas comme attendu');
		}

	}

	public function testCloseOnSubmitResponseOnly(): void {

		// [déclencheur de la requête, réponse refusée] => la feuille fermée
		$cases = [
			'la réponse de l\'envoi par la touche OK ou Entrée' => ['form', FALSE, TRUE],
			'la réponse de l\'envoi par le bouton OK' => ['submit', FALSE, TRUE],
			'le refus de l\'envoi' => ['form', TRUE, FALSE],
			'la réponse d\'une recherche de la case' => ['input', FALSE, FALSE],
			'la réponse d\'un autre formulaire' => ['other', FALSE, FALSE],
		];

		$results = $this->run(self::CLOSE, array_values(array_map(fn($case) => array_slice($case, 0, 2), $cases)));

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][2], $results[$position], $case.', la feuille ne se ferme pas comme attendu');
		}

	}

	public function testFollowTheVisibleArea(): void {

		// [événement, hauteur de la zone visible, son haut] => [hauteur de la feuille, son haut, écoutes posées]. `window`
		// est le redimensionnement de la fenêtre, qui seul annonce parfois la hauteur que le clavier laisse
		$cases = [
			'l\'ouverture, clavier baissé, la barre de la page retirée' => ['open', 800, 0, ['800px', '0px', 3]],
			'le clavier qui se lève' => ['resize', 440, 0, ['440px', '0px', 3]],
			'le clavier qui grandit' => ['resize', 300, 0, ['300px', '0px', 3]],
			'la zone visible qui défile' => ['scroll', 300, 120, ['300px', '120px', 3]],
			'le clavier qui se baisse' => ['resize', 800, 0, ['800px', '0px', 3]],
			'le clavier annoncé par la fenêtre' => ['window', 440, 0, ['440px', '0px', 3]],
			'la fermeture' => ['close', 800, 0, ['440px', '0px', 0]],
			'le clavier qui se lève, feuille fermée' => ['resize', 300, 0, ['440px', '0px', 0]],
			'la fenêtre redimensionnée, feuille fermée' => ['window', 300, 0, ['440px', '0px', 0]],
		];

		$results = $this->run(self::VIEWPORT, array_values(array_map(fn($case) => array_slice($case, 0, 3), $cases)));

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][3], $results[$position], $case.', la feuille ne suit pas la zone visible comme attendu');
		}

	}

	/**
	 * Le champ d'une autocomplétion prend le curseur après son propre `onrender`, qui suit celui de la feuille : posé
	 * avant, `AutocompleteField.start()` trouverait un champ qui a déjà le curseur et ouvrirait la liste sur OK.
	 */
	public function testAnAutocompleteTakesTheCursorAfterItsRender(): void {

		$results = $this->run(self::FOCUS, [['autocomplete'], ['text']]);

		if($results === NULL) {
			return;
		}

		$this->assertEquals(['start', 'focus'], $results[0], 'le curseur d\'une autocomplétion se pose après le rendu de son champ');
		$this->assertEquals(['focus', 'start'], $results[1], 'le curseur d\'un texte se pose à l\'ouverture de la feuille');

	}

	private function play(array $cases): ?array {
		return $this->run(self::SCRIPT, $cases);
	}

	private function run(string $script, array $cases): ?array {

		$source = file_get_contents(LIME_DIRECTORY.'/main/main/static/js/quickSheet.js');

		if($this->assertDecorPresent(str_contains($source, 'class MainQuickSheet extends MainKeypad'), 'quickSheet.js déclare la classe MainQuickSheet') === FALSE) {
			return NULL;
		}

		$script = strtr($script, [
			'__SOURCE__' => json_encode($source),
			'__CASES__' => json_encode($cases),
		]);

		$results = \scene\NodeTest::run($this, $script, 'ce test éprouve l\'envoi de la feuille de modification rapide');

		if($this->assertTrue(count($results) === count($cases), 'node rend un résultat par cas') === FALSE) {
			return NULL;
		}

		return $results;

	}

	private const SCRIPT = <<<'JS'
const vm = require('vm');

const listeners = [];
const log = [];
let answer = true;

const context = vm.createContext({
	window: {addEventListener: (type, listener, capture) => listeners.push([type, listener, capture])},
	document: {addEventListener: () => {}},
	confirm: () => {
		log.push('confirm');
		return answer;
	},
	MainKeypad: class {},
	Lime: {Escape: {register: () => {}}},
});

vm.runInContext(__SOURCE__ + '\nthis.MainQuickSheet = MainQuickSheet;', context);

const node = (children = []) => ({
	dataset: {},
	contains: target => target === node || children.includes(target),
});

const results = __CASES__.map(([question, accepted, target]) => {

	log.length = 0;
	answer = accepted;

	const form = node();
	const sheet = {contains: candidate => candidate === form};
	const other = node();

	if(question !== null) {
		form.dataset.quickSheetConfirm = question;
		other.dataset.quickSheetConfirm = question;
	}

	const quickSheet = context.MainQuickSheet;
	quickSheet.sheet = (target === 'closed') ? null : sheet;
	quickSheet.current = (target === 'closed') ? null : quickSheet;

	let stopped = false;

	const event = {
		target: (target === 'other') ? other : form,
		defaultPrevented: false,
		preventDefault() {
			this.defaultPrevented = true;
		},
		stopImmediatePropagation() {
			stopped = true;
		},
	};

	// Le navigateur : les écoutes de window en capture, puis celle de form.js sur le document
	listeners.filter(([type, , capture]) => type === 'submit' && capture === true).forEach(([, listener]) => {
		if(stopped === false) {
			listener(event);
		}
	});

	if(stopped === false) {
		log.push('envoi');
	}

	return [...log];

});

process.stdout.write(JSON.stringify(results));
JS;

	private const CLOSE = <<<'JS'
const vm = require('vm');

const listeners = [];

const context = vm.createContext({
	window: {addEventListener: () => {}},
	document: {addEventListener: (type, listener) => listeners.push([type, listener])},
	MainKeypad: class {},
	Lime: {Escape: {register: () => {}}},
});

vm.runInContext(__SOURCE__ + '\nthis.MainQuickSheet = MainQuickSheet;', context);

const results = __CASES__.map(([trigger, failed]) => {

	const form = {};
	const other = {};
	const triggers = {
		form: form,
		submit: {form: form, type: 'submit'},
		input: {form: form, type: 'text'},
		other: {form: other, type: 'submit'},
	};

	let closed = false;

	const quickSheet = context.MainQuickSheet;
	quickSheet.sheet = {isConnected: true, qs: () => form};
	quickSheet.current = quickSheet;
	quickSheet.close = () => {
		closed = true;
	};

	listeners.filter(([type]) => type === 'ajaxAfterFetch').forEach(([, listener]) => listener({detail: {failed: failed, trigger: triggers[trigger]}}));

	return closed;

});

process.stdout.write(JSON.stringify(results));
JS;

	private const VIEWPORT = <<<'JS'
const vm = require('vm');

// Les écoutes posées, celles de la zone visible et celles de la fenêtre, avec leur cible
const listeners = [];

const target = name => ({
	addEventListener: (type, listener) => listeners.push([name, type, listener]),
	removeEventListener: (type, listener) => {
		const position = listeners.findIndex(([one, other, third]) => one === name && other === type && third === listener);
		if(position !== -1) {
			listeners.splice(position, 1);
		}
	},
});

// La page ouverte garde sa barre de défilement, 15 px pris sur la zone visible, jusqu'à ce que `util-sheet-open` la retire
let visible = 800;
let scrolling = true;

const viewport = {
	get height() {
		return scrolling ? visible - 15 : visible;
	},
	offsetTop: 0,
	...target('viewport'),
};

const context = vm.createContext({
	window: {...target('window'), visualViewport: viewport},
	document: {addEventListener: () => {}, body: {dataset: {}, classList: {add: () => scrolling = false, remove: () => scrolling = true}}},
	MainKeypad: class {
		static forgetText() {}
	},
	Lime: {Escape: {register: () => {}}, getZIndex: () => 1102},
});

vm.runInContext(__SOURCE__ + '\nthis.MainQuickSheet = MainQuickSheet;', context);

// Une feuille sans pavé ni champ à focaliser : seul compte ce qu'elle reçoit dans son style
const properties = {};
const sheet = {
	style: {setProperty: (name, value) => properties[name] = value},
	qs: () => null,
	remove: () => {},
};

const quickSheet = context.MainQuickSheet;

const results = __CASES__.map(([event, height, top]) => {

	visible = height;
	viewport.offsetTop = top;

	if(event === 'open') {
		quickSheet.open(sheet);
	} else if(event === 'close') {
		quickSheet.close();
	} else if(event === 'window') {
		listeners.filter(([name, type]) => name === 'window' && type === 'resize').forEach(([, , listener]) => listener());
	} else {
		listeners.filter(([name, type]) => name === 'viewport' && type === event).forEach(([, , listener]) => listener());
	}

	// L'écoute de `submit` que quickSheet.js pose sur la fenêtre à son chargement ne compte pas
	return [properties['--util-sheet-viewport-height'] ?? null, properties['--util-sheet-viewport-top'] ?? null, listeners.filter(([, type]) => type !== 'submit').length];

});

process.stdout.write(JSON.stringify(results));
JS;

	private const FOCUS = <<<'JS'
const vm = require('vm');

const log = [];
const timers = [];

const context = vm.createContext({
	window: {addEventListener: () => {}, removeEventListener: () => {}, visualViewport: {height: 800, offsetTop: 0, addEventListener: () => {}, removeEventListener: () => {}}},
	document: {addEventListener: () => {}, body: {dataset: {}, classList: {add: () => {}, remove: () => {}}}},
	setTimeout: callback => timers.push(callback),
	MainKeypad: class {
		static forgetText() {}
	},
	AutocompleteField: {focus: () => log.push('focus')},
	Lime: {Escape: {register: () => {}}, getZIndex: () => 1102},
});

vm.runInContext(__SOURCE__ + '\nthis.MainQuickSheet = MainQuickSheet;', context);

const results = __CASES__.map(([kind]) => {

	log.length = 0;
	timers.length = 0;

	const field = {
		value: '',
		matches: selector => (selector === '[data-autocomplete-url]') ? (kind === 'autocomplete') : (selector === 'input[type="text"], input:not([type])'),
		focus: () => log.push('focus'),
		select: () => {},
	};

	const sheet = {
		style: {setProperty: () => {}},
		qs: selector => selector.startsWith('.util-keypad-fields :is(') ? field : null,
		remove: () => {},
	};

	// Le rendu : le `onrender` de la feuille, puis celui du champ, puis la file des minuteries
	context.MainQuickSheet.open(sheet);
	log.push('start');
	timers.forEach(callback => callback());

	context.MainQuickSheet.close();

	return [...log];

});

process.stdout.write(JSON.stringify(results));
JS;

}
?>
