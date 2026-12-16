<?php
namespace main;

/**
 * L'appui long sur un rang d'une liste à cases, au téléphone (`DesignUi::getListPress()`) : tenu 500 ms, il coche
 * la case du rang et ouvre le mode de sélection, où un toucher sur un rang, ses liens compris, bascule sa case ; la
 * dernière case décochée, le toucher rend le rang à ses liens. Le défilement l'emporte, le clic qui termine l'appui
 * est avalé, le mode vaut pour le groupe de la barre, ou pour la liste qui n'en a pas, et le bureau ne change pas. Le
 * bureau commence à 768 px, ou, pour une liste util-table-stack-md-down, que la classe soit sur la liste ou sur la
 * table de son `tbody`, à 992 px.
 *
 * `MainListPress` tourne dans node, extraite telle quelle de `listPress.js`, sur un écran simulé : une liste
 * `data-list-press` avec un rang à la case désactivée, un rang sans case et un intertitre, une liste sans
 * l'attribut, une seconde liste qui le porte, une table dont les deux `tbody` le portent sous un même
 * `data-batch`, une liste et une table util-table-stack-md-down, puis une liste qui a son propre mode de sélection
 * (`data-list-press="mode"`, le Plan de culture), avec un intertitre sans case `batch[]`. La fenêtre a une largeur, que lit `matchMedia()`,
 * et `getComputedStyle()` rend `--util-table-stack-cards` comme la feuille du socle le pose. La case simulée fait ce que fait le navigateur à son clic : elle se
 * bascule, envoie à l'écouteur de `window` un clic à `detail` 0, revient en arrière si ce clic est empêché, puis
 * émet `input`, que la barre compte. Les minuteries sont tenues par le test.
 *
 * Lancement : dev/test package=main file=ListPress
 */
class ListPressTest extends \Test {

	/**
	 * Un ou plusieurs gestes sur l'écran, puis les cases cochées, le dernier clic ou menu empêché, et le nombre de
	 * fois que la barre a été prévenue.
	 */
	public function testPress(): void {

		// [largeur de la fenêtre, cases cochées avant, gestes [geste, cible]] => [cases cochées, empêché, barre prévenue,
		// et quand le cas les compte, `listpress` émis, appuis refusés d'un tremblement]
		$cases = [
			'un appui long sur le nom' => [360, [], [['long', 'name-1']], [['1'], TRUE, 1, 1, 0]],
			'un appui long sur le chevron' => [360, [], [['long', 'cover-1']], [['1'], TRUE, 1]],
			'un appui long sur le blanc du rang, puis le clic du relâchement' => [360, [], [['long', 'blank-1']], [['1'], TRUE, 1]],
			'un appui court sur le nom' => [360, [], [['short', 'name-1']], [[], FALSE, 0]],
			'un appui long qui tremble sous le seuil' => [360, [], [['tremble', 'name-1']], [['1'], TRUE, 1]],
			'un défilement commencé sur le rang' => [360, [], [['scroll', 'name-1']], [[], FALSE, 0]],
			'un glissé de côté commencé sur le rang' => [360, [], [['scrollSide', 'name-1']], [[], FALSE, 0]],
			'un pointercancel en cours d\'appui' => [360, [], [['cancel', 'name-1']], [[], FALSE, 0]],
			'un défilement de la page en cours d\'appui' => [360, [], [['scrollEvent', 'name-1']], [[], FALSE, 0]],
			'un appui long du bouton droit' => [360, [], [['right', 'name-1']], [[], FALSE, 0]],
			'un appui long à la souris sous 768 px' => [360, [], [['longMouse', 'name-1']], [['1'], TRUE, 1]],
			'un appui long sur un rang sans case' => [360, [], [['long', 'name-4']], [[], TRUE, 0, 0, 1]],
			'un appui long sur un rang à la case désactivée' => [360, [], [['long', 'name-3']], [[], TRUE, 0]],
			'un appui long sur l\'intertitre' => [360, [], [['long', 'title']], [[], FALSE, 0]],
			'un appui long dans une liste sans l\'attribut' => [360, [], [['long', 'name-5']], [[], FALSE, 0]],
			'un rang remplacé par une réponse avant 500 ms' => [360, [], [['replace', 'name-1']], [[], FALSE, 0]],
			'dans le mode, un toucher sur un autre rang' => [360, ['1'], [['tap', 'name-2']], [['1', '2'], TRUE, 1]],
			'dans le mode, un toucher sur un rang coché' => [360, ['1', '2'], [['tap', 'name-2']], [['1'], TRUE, 1]],
			'dans le mode, un toucher sur la case d\'un autre rang' => [360, ['1'], [['tap', 'check-2']], [['1', '2'], FALSE, 1]],
			'dans le mode, un toucher sur l\'étiquette de la case d\'un autre rang' => [360, ['1'], [['tap', 'label-2']], [['1', '2'], FALSE, 1]],
			'dans le mode, un toucher sur le lien du dossier' => [360, ['1'], [['tap', 'folder-2']], [['1', '2'], TRUE, 1]],
			'dans le mode, un appui long sur un autre rang' => [360, ['1'], [['long', 'name-2']], [['1', '2'], TRUE, 1]],
			'dans le mode, un appui long sans clic au relâchement' => [360, ['1'], [['longSilent', 'name-2']], [['1'], FALSE, 0]],
			'dans le mode, un toucher pris aussi par l\'écouteur d\'un écran' => [360, ['1'], [['tapTwice', 'name-2']], [['1', '2'], TRUE, 1]],
			'le dernier rang décoché, puis un toucher' => [360, ['1'], [['tap', 'name-1'], ['tap', 'name-1']], [[], FALSE, 1]],
			'seule la case désactivée cochée, un toucher' => [360, ['3'], [['tap', 'name-1']], [['3'], FALSE, 0]],
			'une case cochée dans une autre liste, un toucher' => [360, ['7'], [['tap', 'name-1']], [['7'], FALSE, 0]],
			'une case cochée dans un autre tbody du même groupe, un toucher' => [360, ['8'], [['tap', 'name-9']], [['8', '9'], TRUE, 1]],
			'une case cochée dans une autre liste, un appui long' => [360, ['7'], [['long', 'name-1']], [['1', '7'], TRUE, 1]],
			'un appui long sans clic au relâchement, puis un toucher sur le même rang' => [360, [], [['longSilent', 'name-1'], ['tap', 'name-1']], [[], TRUE, 2]],
			'un appui long sans clic au relâchement, puis Entrée au clavier' => [360, [], [['longSilent', 'name-1'], ['key', 'name-1']], [[], TRUE, 2]],
			'un appui long au bureau' => [1199, [], [['long', 'name-1']], [[], FALSE, 0]],
			'au bureau, une case cochée, un toucher' => [1199, ['1'], [['tap', 'name-2']], [['1'], FALSE, 0]],
			'le menu du navigateur au doigt' => [360, [], [['menuTouch', 'name-1']], [[], TRUE, 0]],
			'le menu du navigateur à la souris' => [360, [], [['menuMouse', 'name-1']], [[], FALSE, 0]],
			'le menu du navigateur au doigt sur un rang sans case, dont l\'appui long est refusé' => [360, [], [['menuTouch', 'name-4']], [[], TRUE, 0]],
			'le menu du navigateur au doigt sur l\'intertitre' => [360, [], [['menuTouch', 'title']], [[], FALSE, 0]],
			'dans le mode, un toucher sur un rang sans case' => [360, ['1'], [['tap', 'name-4']], [['1'], TRUE, 0]],
			'dans le mode, un toucher sur un rang à la case désactivée' => [360, ['1'], [['tap', 'name-3']], [['1'], TRUE, 0]],
			'à 800 px, un appui long dans une liste en table' => [800, [], [['long', 'name-1']], [[], FALSE, 0]],
			'à 800 px, un appui long dans une liste util-table-stack-md-down' => [800, [], [['long', 'name-10']], [['10'], TRUE, 1]],
			'à 991 px, un appui long dans une liste util-table-stack-md-down' => [991, [], [['long', 'name-10']], [['10'], TRUE, 1]],
			'à 992 px, un appui long dans une liste util-table-stack-md-down' => [992, [], [['long', 'name-10']], [[], FALSE, 0]],
			'à 800 px, dans le mode, un toucher sur un autre rang d\'une liste util-table-stack-md-down' => [800, ['10'], [['tap', 'name-11']], [['10', '11'], TRUE, 1]],
			'à 992 px, une case cochée, un toucher sur un autre rang d\'une liste util-table-stack-md-down' => [992, ['10'], [['tap', 'name-11']], [['10'], FALSE, 0]],
			'à 800 px, le menu du navigateur au doigt dans une liste util-table-stack-md-down' => [800, [], [['menuTouch', 'name-10']], [[], TRUE, 0]],
			'à 800 px, le menu du navigateur au doigt dans une liste en table' => [800, [], [['menuTouch', 'name-1']], [[], FALSE, 0]],
			'à 800 px, un appui long dans le tbody d\'une table util-table-stack-md-down' => [800, [], [['long', 'name-12']], [['12'], TRUE, 1]],
			'à 992 px, un appui long dans le tbody d\'une table util-table-stack-md-down' => [992, [], [['long', 'name-12']], [[], FALSE, 0]],
			'à 1100 px, un appui long dans une liste util-table-stack-md-down' => [1100, [], [['long', 'name-10']], [[], FALSE, 0]],
			'à 1400 px, un appui long dans une liste util-table-stack-md-down' => [1400, [], [['long', 'name-10']], [[], FALSE, 0]],
			'un appui long qu\'un autre geste a déjà pris' => [360, [], [['longTaken', 'name-1']], [[], FALSE, 0, 0, 0]],
			'dans une liste qui a son mode, un appui long' => [360, [], [['long', 'name-13']], [['13'], TRUE, 1, 1, 0]],
			'dans une liste qui a son mode, une case cochée, un appui long sur un autre rang' => [360, ['13'], [['long', 'name-14']], [['13', '14'], TRUE, 1, 1, 0]],
			'dans une liste qui a son mode, un appui long sur un rang coché' => [360, ['13'], [['long', 'name-13']], [['13'], TRUE, 0, 1, 0]],
			'dans une liste qui a son mode, une case cochée, un toucher sur un autre rang' => [360, ['13'], [['tap', 'name-14']], [['13'], FALSE, 0, 0, 0]],
			'dans une liste qui a son mode, une case cochée, un toucher sur le lien du dossier' => [360, ['13'], [['tap', 'folder-14']], [['13'], FALSE, 0, 0, 0]],
			'dans une liste qui a son mode, une case cochée, un toucher sur la case d\'un autre rang' => [360, ['13'], [['tap', 'check-14']], [['13', '14'], FALSE, 1, 0, 0]],
			'dans une liste qui a son mode, un appui long sur l\'intertitre' => [360, [], [['long', 'mode-title']], [[], FALSE, 0, 0, 0]],
			'dans une liste qui a son mode, une case cochée, un toucher sur l\'intertitre' => [360, ['13'], [['tap', 'mode-title']], [['13'], FALSE, 0, 0, 0]],
			'dans une liste qui a son mode, le menu du navigateur au doigt sur l\'intertitre' => [360, [], [['menuTouch', 'mode-title']], [[], FALSE, 0, 0, 0]],
			'dans une liste qui a son mode, un appui long au bureau' => [1199, [], [['long', 'name-13']], [[], FALSE, 0, 0, 0]],
			'dans une liste qui a son mode, un appui long dans un champ du rang' => [360, ['13'], [['long', 'field-14']], [['13'], FALSE, 0, 0, 0]],
			'dans une liste qui a son mode, le menu du navigateur au doigt dans un champ du rang' => [360, ['13'], [['menuTouch', 'field-14']], [['13'], FALSE, 0, 0, 0]],
			'le menu du navigateur au doigt dans un champ d\'un rang' => [360, [], [['menuTouch', 'field-1']], [[], TRUE, 0, 0, 0]],
		];

		$results = $this->play(array_values(array_map(fn($case) => array_slice($case, 0, 3), $cases)));

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {

			[$checked, $prevented, $changes, $events, $refusals] = $results[$position];
			[$checkedExpected, $preventedExpected, $changesExpected] = $cases[$case][3];

			$this->assertEquals($checkedExpected, $checked, $case.', les cases cochées ne sont pas les bonnes');
			$this->assertEquals($preventedExpected, $prevented, $case.', le dernier geste '.($preventedExpected ? 'passe au navigateur' : 'est empêché'));
			$this->assertEquals($changesExpected, $changes, $case.', la barre n\'a pas été prévenue autant de fois que la case a changé');

			if(count($cases[$case][3]) === 5) {
				$this->assertEquals($cases[$case][3][3], $events, $case.', listpress n\'a pas été émis autant de fois qu\'attendu');
				$this->assertEquals($cases[$case][3][4], $refusals, $case.', le rang n\'a pas tremblé autant de fois qu\'attendu');
			}

		}

	}

	private function play(array $cases): ?array {

		$source = file_get_contents(LIME_DIRECTORY.'/main/main/static/js/listPress.js');

		$start = strpos($source, "\nclass MainListPress {");
		$end = ($start === FALSE) ? FALSE : strpos($source, "\n}\n", $start);

		if($this->assertDecorPresent($start !== FALSE and $end !== FALSE, 'listPress.js déclare la classe MainListPress') === FALSE) {
			return NULL;
		}

		$script = strtr(self::SCRIPT, [
			'__CLASS__' => json_encode(substr($source, $start, $end - $start + 2)),
			'__CASES__' => json_encode($cases),
		]);

		$results = \scene\NodeTest::run($this, $script, 'ce test éprouve l\'appui long des rangs d\'une liste à cases');

		if($this->assertTrue(count($results) === count($cases), 'node rend un résultat par cas') === FALSE) {
			return NULL;
		}

		return $results;

	}

	/*
	 * L'écran simulé. Un sélecteur se découpe au premier niveau, hors des parenthèses et des crochets : la
	 * virgule sépare les choix, l'espace et `>` les ancêtres. Un composé lit `*`, l'élément, l'identifiant, les
	 * classes, les attributs (présence, `=` ou `^=`), `:checked`, `:disabled` et `:not()`, ce que la classe pose.
	 */
	private const SCRIPT = <<<'JS'
const vm = require('vm');

const context = vm.createContext({process});

context.CLASS = __CLASS__;
context.CASES = __CASES__;

vm.runInContext(`

const split = (text, separator) => {

	const parts = [];
	let depth = 0;
	let quoted = false;
	let current = '';

	for(const character of text) {

		if(character === '"') {
			quoted = (quoted === false);
		} else if(quoted === false && (character === '(' || character === '[')) {
			depth++;
		} else if(quoted === false && (character === ')' || character === ']')) {
			depth--;
		}

		if(depth === 0 && quoted === false && character === separator) {
			parts.push(current);
			current = '';
		} else {
			current += character;
		}

	}

	parts.push(current);

	return parts.map(part => part.trim()).filter(part => part !== '');

};

const closing = (text, start, open, close) => {

	let depth = 0;
	let quoted = false;

	for(let position = start; position < text.length; position++) {
		if(text[position] === '"') {
			quoted = (quoted === false);
		} else if(quoted) {
			continue;
		} else if(text[position] === open) {
			depth++;
		} else if(text[position] === close && --depth === 0) {
			return position;
		}
	}

	throw new Error('Sélecteur non fermé : '+ text);

};

const matchCompound = (node, text) => {

	let position = 0;

	while(position < text.length) {

		const character = text[position];

		if(character === '*') {

			position++;

		} else if(character === '[') {

			const end = closing(text, position, '[', ']');
			const [, name, prefix, value] = text.slice(position + 1, end).match(/^([\\w-]+)(?:(\\^?)="(.*)")?$/);
			const actual = node.getAttribute(name);

			if(actual === null || (value !== undefined && ((prefix === '^') ? actual.startsWith(value) === false : actual !== value))) {
				return false;
			}

			position = end + 1;

		} else if(character === ':') {

			const name = text.slice(position + 1).match(/^[\\w-]+/)[0];
			position += 1 + name.length;

			if(name === 'checked' || name === 'disabled') {

				if(node[name] !== true) {
					return false;
				}

			} else if(name === 'not') {

				const end = closing(text, position, '(', ')');

				if(node.matches(text.slice(position + 1, end))) {
					return false;
				}

				position = end + 1;

			} else {
				throw new Error('Pseudo-classe inconnue : '+ name);
			}

		} else if(character === '#' || character === '.') {

			const name = text.slice(position + 1).match(/^[\\w-]+/)[0];

			if((character === '#') ? (node.id !== name) : (node.classes.has(name) === false)) {
				return false;
			}

			position += 1 + name.length;

		} else {

			const name = text.slice(position).match(/^[\\w-]+/)[0];

			if(node.tagName !== name) {
				return false;
			}

			position += name.length;

		}

	}

	return true;

};

const matchComplex = (node, text) => {

	const tokens = split(text.replace(/\\s*>\\s*/g, ' > '), ' ');

	let index = tokens.length - 1;
	let current = node;

	if(matchCompound(current, tokens[index]) === false) {
		return false;
	}

	index--;

	while(index >= 0) {

		if(tokens[index] === '>') {

			current = current.parentNode;

			if(current === null || matchCompound(current, tokens[index - 1]) === false) {
				return false;
			}

			index -= 2;

		} else {

			do {
				current = current.parentNode;
			} while(current !== null && matchCompound(current, tokens[index]) === false);

			if(current === null) {
				return false;
			}

			index--;

		}

	}

	return true;

};

class Node {
}

class Element extends Node {

	constructor(tagName, attributes = {}, children = []) {

		super();

		this.tagName = tagName;
		this.parentNode = null;
		this.children = [];
		this.attributes = attributes;
		this.classes = new Set((attributes.class ?? '').split(' ').filter(name => name !== ''));
		this.checked = false;
		this.disabled = (attributes.disabled !== undefined);
		this.root = false;

		children.forEach(child => this.append(child));

	}

	append(child) {
		child.parentNode = this;
		this.children.push(child);
	}

	get id() {
		return this.attributes.id ?? '';
	}

	get parentElement() {
		return this.parentNode;
	}

	get isConnected() {

		let node = this;

		while(node.parentNode !== null) {
			node = node.parentNode;
		}

		return node.root;

	}

	getAttribute(name) {
		return (name === 'class') ? Array.from(this.classes).join(' ') : (this.attributes[name] ?? null);
	}

	matches(selector) {
		return split(selector, ',').some(complex => matchComplex(this, complex));
	}

	closest(selector) {

		let node = this;

		while(node !== null && node.matches(selector) === false) {
			node = node.parentNode;
		}

		return node;

	}

	getDescendants() {
		return this.children.flatMap(child => [child, ...child.getDescendants()]);
	}

	qsa(selector) {
		return this.getDescendants().filter(node => node.matches(selector));
	}

	qs(selector) {
		return this.getDescendants().find(node => node.matches(selector)) ?? null;
	}

	// Seul listpress est émis sur un rang : la liste qui a son mode l'y ouvrirait
	dispatchEvent(event) {
		events.push(event.type);
		return true;
	}

	contains(other) {

		while(other !== null && other !== this) {
			other = other.parentNode;
		}

		return (other === this);

	}

	// Le clic du navigateur sur une case : elle se bascule, le clic part, elle revient si le clic est empêché, puis
	// son « input » prévient la barre
	click(detail = 0) {

		if(this.disabled) {
			return null;
		}

		this.checked = (this.checked === false);

		const event = dispatchClick(this, detail);

		if(event.defaultPrevented) {
			this.checked = (this.checked === false);
		} else {
			changes++;
		}

		return event;

	}

}

const E = (tagName, attributes, children) => new Element(tagName, attributes, children);

class CustomEvent {
	constructor(type) {
		this.type = type;
	}
}

// Un rang : case présente, absente ou désactivée ; le nom et le chevron mènent à la fiche
const row = (id, check) => E('div', {class: 'util-table-row', id: 'row-'+ id}, [
	...((check === null) ? [] : [E('div', {}, [
		E('label', {'data-probe': 'label-'+ id}, [E('input', {type: 'checkbox', name: 'batch[]', value: id, 'data-probe': 'check-'+ id, ...((check === 'disabled') ? {disabled: ''} : {})})])
	])]),
	E('div', {}, [E('a', {href: '/'+ id, 'data-probe': 'name-'+ id})]),
	E('div', {'data-probe': 'blank-'+ id}, [E('textarea', {'data-probe': 'field-'+ id})]),
	E('div', {}, [E('a', {href: '/folder/'+ id, 'data-probe': 'folder-'+ id})]),
	E('div', {}, [E('a', {href: '/'+ id, 'data-probe': 'cover-'+ id})])
]);

const screen = () => {

	const body = E('body', {}, [
		E('div', {'data-list-press': ''}, [E('div', {'data-probe': 'title', class: 'util-table-title'}), row('1', 'yes'), row('2', 'yes'), row('3', 'disabled'), row('4', null)]),
		E('div', {}, [row('5', 'yes')]),
		E('div', {'data-list-press': ''}, [row('7', 'yes')]),
		E('table', {'data-batch': '#group'}, [E('tbody', {'data-list-press': ''}, [row('8', 'yes')]), E('tbody', {'data-list-press': ''}, [row('9', 'yes')])]),
		E('div', {class: 'util-table-stack util-table-stack-md-down', 'data-list-press': ''}, [row('10', 'yes'), row('11', 'yes')]),
		E('table', {class: 'util-table-stack util-table-stack-md-down'}, [E('tbody', {'data-list-press': ''}, [row('12', 'yes')])]),
		E('div', {'data-list-press': 'mode'}, [E('div', {'data-probe': 'mode-title', class: 'series-item-title'}, [E('label', {}, [E('input', {type: 'checkbox'})])]), row('13', 'yes'), row('14', 'yes')])
	]);

	body.root = true;

	return body;

};

let body = null;
let width = 360;
let now = 0;
let timers = [];
let changes = 0;
let listeners = 1;
let events = [];
let refusals = 0;

const window = {
	matchMedia: query => {

		const min = /^\\(min-width: (\\d+)px\\)$/.exec(query);

		if(min === null) {
			throw new Error('requête de média inconnue : '+ query);
		}

		return {matches: width >= parseInt(min[1])};

	},
	// La feuille du socle : --util-table-stack-cards sur une util-table-stack en cartes, sous 768 px, et pour une
	// util-table-stack-md-down sous 992 px
	getComputedStyle: element => ({
		getPropertyValue: name => {

			if(name !== '--util-table-stack-cards') {
				throw new Error('propriété inconnue : '+ name);
			}

			if(element.matches('.util-table-stack') === false) {
				return '';
			}

			const mdDown = element.matches('.util-table-stack-md-down');

			return (width < 768 || (mdDown && width < 992)) ? ' 1' : '';

		}
	})
};

const setTimeout = (callback, delay) => {
	const timer = {callback, at: now + delay};
	timers.push(timer);
	return timer;
};

const clearTimeout = timer => {
	timers = timers.filter(item => item !== timer);
};

const advance = delay => {

	now += delay;

	timers.filter(timer => timer.at <= now).forEach(timer => {
		timers = timers.filter(item => item !== timer);
		timer.callback();
	});

};

const event = (target, values) => ({
	target,
	defaultPrevented: false,
	preventDefault() {
		this.defaultPrevented = true;
	},
	stopPropagation() {
	},
	...values
});

// Les écouteurs de « window » en capture, seuls à voir le clic avant les liens : celui du socle, et celui d'un
// écran qui appelle aussi click() en tête du sien
const dispatchClick = (target, detail) => {

	const click = event(target, {detail});

	for(let listener = 0; listener < listeners; listener++) {
		MainListPress.click(click);
	}

	return click;

};

// Un clic de pointeur : sur une case, le navigateur la bascule ; ailleurs, le clic part, et sur une étiquette non
// empêché, il clique sa case
const tap = (target, detail) => {

	if(target.tagName === 'input') {
		return target.click(detail);
	}

	const click = dispatchClick(target, detail);
	const label = target.closest('label');

	if(click.defaultPrevented === false && label !== null) {
		label.qs('input').click(0);
	}

	return click;

};

// Une classe déclarée dans un eval ne vit que dans l'eval : elle se pose sur l'objet global
eval(CLASS + 'globalThis.MainListPress = MainListPress;');

// Le refus d'un appui long (MainJuiciness.refuse(), juiciness.js) n'est qu'un mouvement, qui se juge dans Chrome
globalThis.MainJuiciness = {refuse: () => refusals++};

const down = (target, pointerType, button = 0, defaultPrevented = false) => MainListPress.down(event(target, {pointerType, button, clientX: 100, clientY: 100, defaultPrevented}));
const move = (target, distance, side = 0) => MainListPress.move(event(target, {clientX: 100 + side, clientY: 100 + distance}));

const results = CASES.map(([screenWidth, checked, gestures]) => {

	body = screen();
	width = screenWidth;
	now = 0;
	timers = [];
	changes = 0;
	listeners = 1;
	events = [];
	refusals = 0;
	MainListPress.press = null;
	MainListPress.swallow = null;

	body.qsa('[name="batch[]"]').forEach(input => input.checked = checked.includes(input.attributes.value));

	let prevented = false;

	gestures.forEach(([gesture, probe]) => {

		const target = body.qs('[data-probe="'+ probe +'"]');

		prevented = false;

		switch(gesture) {

			case 'long' :
			case 'longMouse' :
				down(target, (gesture === 'long') ? 'touch' : 'mouse');
				advance(600);
				MainListPress.cancel();
				prevented = tap(target, 1).defaultPrevented;
				break;

			// Le glisser d'une pastille de frise a pris le pointeur à son pointerdown
			case 'longTaken' :
				down(target, 'touch', 0, true);
				advance(600);
				MainListPress.cancel();
				prevented = tap(target, 1).defaultPrevented;
				break;

			case 'longSilent' :
				down(target, 'touch');
				advance(600);
				MainListPress.cancel();
				break;

			case 'short' :
			case 'tap' :
			case 'tapTwice' :
				listeners = (gesture === 'tapTwice') ? 2 : 1;
				down(target, 'touch');
				advance((gesture === 'short') ? 100 : 50);
				MainListPress.cancel();
				prevented = tap(target, 1).defaultPrevented;
				listeners = 1;
				break;

			case 'tremble' :
				down(target, 'touch');
				move(target, 4);
				advance(600);
				MainListPress.cancel();
				prevented = tap(target, 1).defaultPrevented;
				break;

			// Le navigateur qui défile n'émet pas de clic
			case 'scroll' :
			case 'scrollSide' :
				down(target, 'touch');
				(gesture === 'scroll') ? move(target, 20) : move(target, 0, 20);
				advance(600);
				MainListPress.cancel();
				break;

			case 'cancel' :
			case 'scrollEvent' :
				down(target, 'touch');
				advance(200);
				MainListPress.cancel();
				advance(600);
				break;

			case 'right' :
				down(target, 'mouse', 2);
				advance(600);
				MainListPress.cancel();
				break;

			// Une réponse ajax remplace le rang sous le doigt
			case 'replace' : {
				down(target, 'touch');
				advance(200);
				const old = target.closest('.util-table-row');
				const list = old.parentNode;
				const fresh = row('1', 'yes');
				fresh.parentNode = list;
				list.children.splice(list.children.indexOf(old), 1, fresh);
				old.parentNode = null;
				advance(600);
				break;
			}

			case 'key' :
				prevented = dispatchClick(target, 0).defaultPrevented;
				break;

			case 'menuTouch' :
			case 'menuMouse' : {
				down(target, (gesture === 'menuTouch') ? 'touch' : 'mouse');
				advance(100);
				const menu = event(target, {});
				MainListPress.contextmenu(menu);
				prevented = menu.defaultPrevented;
				MainListPress.cancel();
				break;
			}

			default :
				throw new Error('Geste inconnu : '+ gesture);

		}

	});

	return [body.qsa('[name="batch[]"]').filter(input => input.checked).map(input => input.attributes.value).sort(), prevented, changes, events.filter(type => type === 'listpress').length, refusals];

});

process.stdout.write(JSON.stringify(results));

`, context);
JS;

}
?>
