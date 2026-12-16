<?php
namespace preaccounting;

/**
 * Le toucher d'un rang de la page des rapprochements, dans la carte : un toucher sur la carte ouvre sa feuille, de la
 * banque comme de la caisse, et la case du rang, visible au téléphone comme au bureau, est le seul geste qui le coche.
 * La page ne porte pas l'appui long du socle (`\main\DesignUi::getListPress()`), qui cache la case des cartes :
 * tenir une carte ne coche rien, même quand `listPress.js`, chargé par une autre liste au fil de la navigation, écoute
 * la page. Un geste du plateau garde le sien. La liste est en cartes sous 768 px ; en table, le lien de la carte n'y
 * est plus, et ceux des cellules suivent leur adresse.
 *
 * `Reconciliate` et `MainListPress` tournent dans node, extraites telles quelles de `reconciliate.js` et de
 * `listPress.js`, sur un écran simulé, une table par section et un `tbody` par indice, rendus sans `data-list-press`
 * comme la page (`testNoListPress()`). Un geste `resize` change la largeur de la fenêtre et appelle `Reconciliate.followCards()`, ce que fait le
 * `ResizeObserver` de la feuille, et la feuille (`Reconciliate.openSheet()`, `Reconciliate.closeSheet()`) est doublée.
 * Les gestes `mode`, `fail`, `sheet` et `reload` jouent les réponses que `Reconciliate.followResponse()` reçoit
 * d'`ajaxAfterFetch` : celle du formulaire de la feuille, réussie ou refusée, celle d'un lien de la feuille hors du
 * formulaire, puis celle du rechargement, qui remplace la page, sa feuille masquée. `close` ferme la feuille à la main. `replace` remplace un rang seul, comme une réponse en `outerHtml`.
 *
 * Lancement : dev/test package=preaccounting file=ReconciliateTouch
 */
class ReconciliateTouchTest extends \Test {

	public function testTouch(): void {

		// [largeur de l'écran, cases cochées avant, gestes [geste, cible]] => [cases cochées, feuille ouverte, empêché, barre prévenue]
		$cases = [
			'un appui court sur la carte' => [360, [], [['short', 'cover-1']], [[], 'reconciliate-cashflow-1', TRUE, 0]],
			'un appui court sur une carte de la caisse' => [360, [], [['short', 'cover-3']], [[], 'reconciliate-cash-3', TRUE, 0]],
			// Tenir la carte ne coche rien : le relâchement est un toucher, qui ouvre la feuille
			'un appui long sur la carte' => [360, [], [['long', 'cover-1']], [[], 'reconciliate-cashflow-1', TRUE, 0]],
			'un appui long sur la carte, une case cochée' => [360, ['2'], [['long', 'cover-1']], [['2'], 'reconciliate-cashflow-1', TRUE, 0]],
			'un toucher sur la case' => [360, [], [['tap', 'check-1']], [['1'], NULL, FALSE, 1]],
			'un appui long sur la case' => [360, [], [['long', 'check-1']], [['1'], NULL, FALSE, 1]],
			'la case cochée, un toucher la décoche' => [360, ['1'], [['tap', 'check-1']], [[], NULL, FALSE, 1]],
			// Une case cochée n'ouvre aucun mode : un toucher sur une autre carte ouvre sa feuille
			'une case cochée, un toucher sur un autre rang' => [360, ['1'], [['tap', 'cover-2']], [['1'], 'reconciliate-cashflow-2', TRUE, 0]],
			'deux cases de deux indices et de deux sections' => [360, [], [['tap', 'check-1'], ['tap', 'check-4'], ['tap', 'check-3']], [['1', '3', '4'], NULL, FALSE, 3]],
			'un toucher sur un geste du plateau' => [360, [], [['tap', 'swipe-1']], [[], NULL, FALSE, 0]],
			// La borne de la fenêtre : la dernière largeur en cartes, puis la première en table
			'à 766 px, un clic sur la carte' => [766, [], [['short', 'cover-1']], [[], 'reconciliate-cashflow-1', TRUE, 0]],
			'à 768 px, un clic qui atteint le lien de la carte' => [768, [], [['short', 'cover-1']], [[], NULL, FALSE, 0]],
			'à 1199 px, un clic sur la référence' => [1199, [], [['short', 'link-1']], [[], NULL, FALSE, 0]],
			// La table cache le lien de la carte, qui ne garde pas d'adresse à suivre ailleurs que la feuille
			'à 1199 px, un clic qui atteint le lien de la carte' => [1199, [], [['short', 'cover-1']], [[], NULL, FALSE, 0]],
			'à 1199 px, la case cochée, un clic sur la référence' => [1199, ['1'], [['short', 'link-1']], [['1'], NULL, FALSE, 0]],
			'la feuille ouverte à 766 px, puis à 768 px' => [766, [], [['short', 'cover-1'], ['resize', 768]], [[], NULL, TRUE, 0]],
			'la feuille ouverte à 360 px, puis à 766 px' => [360, [], [['short', 'cover-1'], ['resize', 766]], [[], 'reconciliate-cashflow-1', TRUE, 0]],
			// Le rechargement qui suit « Modifier » rouvre la feuille, où « Rapprocher » a pu s'ouvrir
			'le mode enregistré depuis la feuille, puis la page rechargée' => [360, [], [['short', 'cover-4'], ['mode', NULL], ['reload', NULL]], [[], 'reconciliate-cashflow-4', TRUE, 0]],
			'le mode enregistré depuis la feuille, puis la page rechargée en table' => [360, [], [['short', 'cover-4'], ['mode', NULL], ['resize', 1199], ['reload', NULL]], [[], NULL, TRUE, 0]],
			'le mode refusé, puis une autre réponse' => [360, [], [['short', 'cover-4'], ['fail', NULL], ['reload', NULL]], [[], NULL, TRUE, 0]],
			'la page rechargée sans geste de la feuille' => [360, [], [['short', 'cover-4'], ['reload', NULL]], [[], NULL, TRUE, 0]],
			// Seul le formulaire de la feuille la fait rouvrir : un lien de la feuille qui laisse le rang en place ne la garde pas
			'un lien de la feuille hors du formulaire, puis la page rechargée' => [360, [], [['short', 'cover-4'], ['sheet', NULL], ['reload', NULL]], [[], NULL, TRUE, 0]],
			// La feuille rouverte ne garde plus le rang : fermée à la main, elle ne se rouvre pas à la réponse suivante
			'le mode enregistré, la feuille rouverte puis fermée, puis une autre réponse' => [360, [], [['short', 'cover-4'], ['mode', NULL], ['reload', NULL], ['close', NULL], ['reload', NULL]], [[], NULL, TRUE, 0]],
			// Une réponse qui remplace le rang seul le détache, et son parentElement vaut null
			'la feuille ouverte, puis son rang remplacé' => [360, [], [['short', 'cover-1'], ['replace', 'cashflow-1']], [[], NULL, TRUE, 0]],
		];

		$results = $this->play(array_values(array_map(fn($case) => array_slice($case, 0, 3), $cases)));

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {

			[$checked, $sheet, $prevented, $changes] = $results[$position];
			[$checkedExpected, $sheetExpected, $preventedExpected, $changesExpected] = $cases[$case][3];

			$this->assertEquals($checkedExpected, $checked, $case.', les cases cochées ne sont pas les bonnes');
			$this->assertEquals($sheetExpected, $sheet, $case.', la feuille ouverte n\'est pas la bonne');
			$this->assertEquals($preventedExpected, $prevented, $case.', le dernier geste '.($preventedExpected ? 'passe au navigateur' : 'est empêché'));
			$this->assertEquals($changesExpected, $changes, $case.', la barre n\'a pas été prévenue autant de fois que la case a changé');

		}

	}

	/**
	 * La table de la page, rendue avec deux indices, ne porte `data-list-press` sur aucun de ses `tbody` : c'est
	 * l'attribut qui, au téléphone, cache la case des cartes (component.css) et donne leur appui long à `MainListPress`.
	 * Le rang est réduit à sa case, que la table rend telle quelle.
	 */
	public function testNoListPress(): void {

		$ui = new class extends ReconciliateUi {

			public function table(\structure\Structure $eStructure, \Collection $cElement): string {
				return $this->getTable($eStructure, $cElement);
			}

			protected function getRow(\structure\Structure $eStructure, \bank\Cashflow|\cash\Cash $eElement): string {
				return '<tr><td class="td-checkbox"><input type="checkbox" name="batch[]" value="'.$eElement['id'].'"/></td></tr>';
			}

		};

		$cCashflow = new \Collection([
			1 => new \bank\Cashflow(['id' => 1, 'reconciliateConfidence' => 3]),
			2 => new \bank\Cashflow(['id' => 2, 'reconciliateConfidence' => 2]),
		]);

		$document = new \DOMDocument();
		$document->loadHTML('<?xml encoding="utf-8"?>'.$ui->table(new \structure\Structure(['id' => 1]), $cCashflow), LIBXML_NOERROR);

		$xpath = new \DOMXPath($document);

		$this->assertEquals(2, $xpath->query('//tbody')->length, 'la table rend un tbody par indice');
		$this->assertEquals(0, $xpath->query('//*[@data-list-press]')->length, 'la table porte data-list-press, qui cache la case des cartes au téléphone');
		$this->assertEquals(2, $xpath->query('//tbody/tr/td/input[@name="batch[]"]')->length, 'chaque rang garde sa case');

	}

	private function play(array $cases): ?array {

		$classes = '';

		foreach(['accounting/preaccounting/static/js/reconciliate.js' => 'Reconciliate', 'main/main/static/js/listPress.js' => 'MainListPress'] as $file => $class) {

			// Le saut de ligne de tête : une classe peut ouvrir son fichier
			$source = "\n".file_get_contents(LIME_DIRECTORY.'/'.$file);

			$start = strpos($source, "\nclass ".$class." {");
			$end = ($start === FALSE) ? FALSE : strpos($source, "\n}\n", $start);

			if($this->assertDecorPresent($start !== FALSE and $end !== FALSE, $file.' déclare la classe '.$class) === FALSE) {
				return NULL;
			}

			$classes .= substr($source, $start, $end - $start + 2);

		}

		$script = strtr(self::SCRIPT, [
			'__CLASSES__' => json_encode($classes),
			'__CASES__' => json_encode($cases),
		]);

		$results = \scene\NodeTest::run($this, $script, 'ce test éprouve le toucher des rangs de rapprochement');

		if($this->assertTrue(count($results) === count($cases), 'node rend un résultat par cas') === FALSE) {
			return NULL;
		}

		return $results;

	}

	/*
	 * L'écran simulé. Un sélecteur se découpe au premier niveau, hors des parenthèses et des crochets : la
	 * virgule sépare les choix, l'espace et `>` les ancêtres. Un composé lit `*`, l'élément, l'identifiant, les
	 * classes, les attributs (présence ou `=`), `:checked`, `:disabled` et `:not()`, ce que les deux classes posent.
	 */
	private const SCRIPT = <<<'JS'
const vm = require('vm');

const context = vm.createContext({process});

context.CLASSES = __CLASSES__;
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
			const [, name, value] = text.slice(position + 1, end).match(/^([\\w-]+)(?:="(.*)")?$/);
			const actual = node.getAttribute(name);

			if(actual === null || (value !== undefined && actual !== value)) {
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

	// listpress, que l'appui long émet sur le rang avant de le cocher : aucune liste de Rapprocher ne l'écoute
	dispatchEvent() {
		return true;
	}

	contains(other) {

		while(other !== null && other !== this) {
			other = other.parentNode;
		}

		return (other === this);

	}

	// Le clic du navigateur sur une case : elle se bascule, le clic part, elle revient si le clic est empêché, puis
	// son « oninput » prévient la barre
	click(detail = 0) {

		if(this.disabled) {
			return null;
		}

		this.checked = (this.checked === false);

		const event = dispatchClick(this, detail);

		if(event.defaultPrevented) {
			this.checked = (this.checked === false);
		} else {
			Reconciliate.changeSelection();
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

// Un rang de la liste : sa case, le lien de la pièce et le geste du plateau, que seule la table ou le glissé montrent,
// puis le lien qui couvre la carte, à côté du gabarit de sa feuille
const row = (type, id) => E('tr', {class: 'util-table-stack-lead', id: 'reconciliate-'+ type +'-'+ id}, [
	E('td', {class: 'td-checkbox'}, [E('label', {}, [E('input', {type: 'checkbox', name: 'batch[]', value: id, 'data-probe': 'check-'+ id})])]),
	E('td', {}, [E('a', {href: '/facture/'+ id, 'data-probe': 'link-'+ id})]),
	E('td', {class: 'util-list-swipe'}, [E('a', {class: 'util-list-swipe-action', 'data-ajax': '/preaccounting/suggestion:doIgnore', 'data-probe': 'swipe-'+ id})]),
	E('td', {}, [E('a', {href: '#reconciliate-sheet', class: 'util-link-cover', 'data-probe': 'cover-'+ id}), E('template')])
]);

const title = () => E('tr', {class: 'tr-title'}, [E('td', {}, [E('label', {}, [E('input', {type: 'checkbox', class: 'batch-all'})])])]);

// La banque, en deux indices, puis la caisse : une table par section, un tbody par indice, et une barre pour les deux
const table = (type, groups) => E('table', {class: 'util-table-stack reconciliate-list-table'}, groups.map(ids => E('tbody', {}, [title(), ...ids.map(id => row(type, id))])));

const screen = () => {

	const body = E('body', {}, [
		E('div', {class: 'reconciliate-list', 'data-batch': '#batch-reconciliate'}, [table('cashflow', [['1', '2'], ['4']]), table('cash', [['3']])]),
		E('div', {class: 'util-sheet', id: 'reconciliate-sheet'}, [E('div', {class: 'util-sheet-panel'}, [
			E('form', {'data-ajax-form': '/preaccounting/suggestion:doUpdatePaymentMethod'}, [E('button', {type: 'submit'})]),
			E('a', {class: 'util-tile', 'data-ajax': '/preaccounting/suggestion:doIgnore', 'data-probe': 'sheet-link'})
		])])
	]);

	body.root = true;

	return body;

};

let body = null;
let width = 360;
let now = 0;
let timers = [];
let sheet = null;
let changes = 0;

const window = {
	matchMedia: query => ({matches: query.startsWith('(min-width: ') && width >= parseInt(query.slice(12))}),
	// La feuille du socle : --util-table-stack-cards sur une util-table-stack en cartes, sous 768 px
	getComputedStyle: element => ({
		getPropertyValue: name => {

			if(name !== '--util-table-stack-cards') {
				throw new Error('propriété inconnue : '+ name);
			}

			// Une propriété héritée : le tbody la lit sur sa table
			return (element.closest('.util-table-stack') !== null && width < 768) ? ' 1' : '';

		}
	})
};

const qs = selector => body.qs(selector);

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

// Les deux écouteurs de « window » en capture, seuls à voir le clic avant les liens : celui de listPress.js, qu'une
// autre liste a pu charger plus tôt dans la navigation, puis celui de reconciliate.js
const dispatchClick = (target, detail) => {

	const click = event(target, {detail});

	MainListPress.click(click);
	Reconciliate.touch(click);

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
eval(CLASSES + 'globalThis.Reconciliate = Reconciliate; globalThis.MainListPress = MainListPress;');

// Le ResizeObserver de la feuille est doublé par le geste « resize »
globalThis.ResizeObserver = class {
	observe() {
	}
	disconnect() {
	}
};

Reconciliate.openSheet = row => {
	Reconciliate.sheetRow = row;
	sheet = row.id;
};

Reconciliate.closeSheet = () => {
	Reconciliate.sheetRow = null;
	sheet = null;
};

Reconciliate.changeSelection = () => {
	changes++;
};

const down = (target, pointerType, button = 0) => MainListPress.down(event(target, {pointerType, button, clientX: 100, clientY: 100}));

const results = CASES.map(([screenWidth, checked, gestures]) => {

	body = screen();
	width = screenWidth;
	now = 0;
	timers = [];
	sheet = null;
	Reconciliate.sheetRow = null;
	Reconciliate.sheetKeep = null;
	changes = 0;
	MainListPress.press = null;
	MainListPress.swallow = null;

	body.qsa('[name="batch[]"]').forEach(input => input.checked = checked.includes(input.attributes.value));

	let prevented = false;

	gestures.forEach(([gesture, probe]) => {

		// La fenêtre change de largeur : ce que le ResizeObserver de la feuille signale
		if(gesture === 'resize') {
			width = probe;
			Reconciliate.followCards();
			return;
		}

		// La réponse du formulaire de la feuille, que son bouton a envoyé
		if(gesture === 'mode' || gesture === 'fail') {
			Reconciliate.followResponse?.({detail: {failed: (gesture === 'fail'), trigger: body.qs('#reconciliate-sheet button')}});
			return;
		}

		// La réponse d'un lien de la feuille, hors de son formulaire
		if(gesture === 'sheet') {
			Reconciliate.followResponse?.({detail: {failed: false, trigger: body.qs('[data-probe="sheet-link"]')}});
			return;
		}

		if(gesture === 'close') {
			Reconciliate.closeSheet();
			return;
		}

		// Le rechargement remplace la page et rend sa feuille masquée ; l'observateur voit la liste quitter la page, puis
		// la réponse arrive, sans nœud qui l'ait envoyée
		if(gesture === 'reload') {
			body.root = false;
			body = screen();
			sheet = null;
			Reconciliate.followCards();
			Reconciliate.followResponse?.({detail: {failed: false, trigger: undefined}});
			return;
		}

		// Le rang remplacé seul, dans son tbody, que l'observateur suit encore
		if(gesture === 'replace') {
			const old = body.qs('#reconciliate-'+ probe);
			const parent = old.parentNode;
			const [type, id] = probe.split('-');
			const fresh = row(type, id);
			fresh.parentNode = parent;
			parent.children[parent.children.indexOf(old)] = fresh;
			old.parentNode = null;
			Reconciliate.followCards();
			return;
		}

		const target = body.qs('[data-probe="'+ probe +'"]');

		prevented = false;

		switch(gesture) {

			case 'long' :
				down(target, 'touch');
				advance(600);
				MainListPress.cancel();
				prevented = tap(target, 1).defaultPrevented;
				break;

			case 'short' :
			case 'tap' :
				down(target, 'touch');
				advance((gesture === 'short') ? 100 : 50);
				MainListPress.cancel();
				prevented = tap(target, 1).defaultPrevented;
				break;

			default :
				throw new Error('Geste inconnu : '+ gesture);

		}

	});

	return [body.qsa('[name="batch[]"]').filter(input => input.checked).map(input => input.attributes.value).sort(), sheet, prevented, changes];

});

process.stdout.write(JSON.stringify(results));

`, context);
JS;

}
