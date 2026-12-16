<?php
namespace main;

/**
 * La poignée au clavier (`dragHandle.js`) : la flèche déplace l'élément d'un rang dans la liste qui le porte, et
 * appelle les crochets de son Sortable comme un glisser d'un rang.
 *
 * `dragHandle.js` tourne dans node, chargé tel quel, sur un écran simulé : une liste de quatre rangs suivie d'une
 * ligne qui n'en est pas un, un plan dont chaque rang porte la liste de ses sous-rangs, et une liste dont `onMove`
 * refuse une place. Le titre d'une sous-liste porte la poignée de son rang du plan, comme le module d'une formation
 * (`\learning\CourseUi`) : il n'est pas un rang de la sous-liste. Sortable est simulé : il ne retient que ses
 * options, et chaque crochet note son appel.
 *
 * `restore()` y tourne aussi, sur une liste rendue de nouveau, que le document simulé retrouve par son sélecteur.
 *
 * Lancement : dev/test package=main file=DragHandle
 */
class DragHandleTest extends \Test {

	/**
	 * Chaque cas rend l'ordre des rangs de chaque liste, les crochets appelés avec leurs rangs (`onEnd` : rangs parmi
	 * les enfants, puis parmi les éléments qu'on glisse, comme Sortable les compte), si la flèche a été prise à la page,
	 * et si la poignée garde le focus.
	 */
	public function testMove(): void {

		$results = $this->play()['move'] ?? [];

		if($results === []) {
			return;
		}

		// cas => [ordre des listes, crochets appelés, flèche prise, focus sur la poignée]
		$expected = [
			'monter le troisième' => [['list' => ['1', '3', '2', '4']], ['start list 2', 'change list 1', 'end list 2 1 2 1'], TRUE, TRUE],
			'descendre le deuxième' => [['list' => ['1', '3', '2', '4']], ['start list 1', 'change list 2', 'end list 1 2 1 2'], TRUE, TRUE],
			'monter le premier' => [['list' => ['1', '2', '3', '4']], [], TRUE, FALSE],
			'descendre le dernier, la ligne qui suit n\'est pas un rang' => [['list' => ['1', '2', '3', '4']], [], TRUE, FALSE],
			'une flèche avec Maj' => [['list' => ['1', '2', '3', '4']], [], FALSE, FALSE],
			'une autre touche' => [['list' => ['1', '2', '3', '4']], [], FALSE, FALSE],
			'un sous-rang descendu dans sa liste' => [['plan' => ['A', 'B'], 'A' => ['A2', 'A1'], 'B' => ['B1']], ['start A 1', 'change A 2', 'end A 1 2 0 1'], TRUE, TRUE],
			'un rang du plan monté avec ses sous-rangs' => [['plan' => ['B', 'A'], 'A' => ['A1', 'A2'], 'B' => ['B1']], ['start plan 1', 'change plan 0', 'end plan 1 0 1 0'], TRUE, TRUE],
			'un sous-rang au bout de sa liste ne passe pas à la suivante' => [['plan' => ['A', 'B'], 'A' => ['A1', 'A2'], 'B' => ['B1']], [], TRUE, FALSE],
			'la poignée du titre d\'une sous-liste range le rang du plan' => [['plan' => ['B', 'A'], 'A' => ['A1', 'A2'], 'B' => ['B1']], ['start plan 0', 'change plan 1', 'end plan 0 1 0 1'], TRUE, TRUE],
			'une place que onMove refuse' => [['list' => ['1', '2', '3', '4']], ['move list 2 1'], TRUE, FALSE],
			'une liste désactivée' => [['list' => ['1', '2', '3', '4']], [], FALSE, FALSE],
		];

		foreach($expected as $case => [$orders, $calls, $prevented, $focused]) {

			if($this->assertTrue(isset($results[$case]), $case.', le cas a tourné') === FALSE) {
				continue;
			}

			$result = $results[$case];

			$this->assertEquals($orders, $result['orders'], $case.', l\'ordre des listes');
			$this->assertEquals($calls, $result['calls'], $case.', les crochets du Sortable');
			$this->assertEquals($prevented, $result['prevented'], $case.', la flèche prise à la page');
			$this->assertEquals($focused, $result['focused'], $case.', le focus rendu à la poignée');

		}

	}

	/**
	 * Chaque cas rend ce qui a le focus après `restore()` : la poignée du nouveau rendu, le champ où l'utilisateur l'a
	 * posé pendant l'envoi, ou `body`.
	 */
	public function testRestore(): void {

		$results = $this->play()['restore'] ?? [];

		if($results === []) {
			return;
		}

		$expected = [
			'la poignée retrouvée dans le nouveau rendu' => 'nouvelle poignée',
			'le focus posé ailleurs pendant l\'envoi y reste' => 'autre champ',
			'une poignée absente du nouveau rendu laisse le focus sur body' => 'body',
		];

		foreach($expected as $case => $focused) {
			$this->assertEquals($focused, $results[$case] ?? NULL, $case);
		}

	}

	private ?array $results = NULL;

	private function play(): array {

		if($this->results !== NULL) {
			return $this->results;
		}

		$source = file_get_contents(LIME_DIRECTORY.'/main/main/static/js/dragHandle.js');

		if($this->assertDecorPresent(str_contains($source, "\nclass MainDragHandle {"), 'dragHandle.js déclare la classe MainDragHandle') === FALSE) {
			return [];
		}

		$this->results = \scene\NodeTest::run($this, strtr(self::SCRIPT, ['__SOURCE__' => json_encode($source)]), 'ce test éprouve la poignée au clavier');

		return $this->results;

	}

	private const SCRIPT = <<<'JS'
// Un sélecteur simple, `.classe`, `[attribut]` ou `*` : dragHandle.js ne reçoit pas d'autre sélecteur ici.
const matchOne = (element, selector) => {

	if(selector === '*') {
		return true;
	} else if(selector.startsWith('.')) {
		return element.classes.includes(selector.substring(1));
	} else if(/^\[[\w-]+\]$/.test(selector)) {
		return element.attributeMap[selector.slice(1, -1)] !== undefined;
	}

	throw new Error('Sélecteur inconnu : '+ selector);

};

class Element {

	constructor(name, classes = [], attributes = {}, children = []) {

		this.name = name;
		this.classes = classes;
		this.attributeMap = attributes;
		this.children = [];
		this.parentElement = null;
		this.sortable = undefined;

		children.forEach(child => this.append(child));

	}

	get nodeName() {
		return 'DIV';
	}

	get previousElementSibling() {
		return this.parentElement === null ? null : (this.parentElement.children[this.parentElement.children.indexOf(this) - 1] ?? null);
	}

	get nextElementSibling() {
		return this.parentElement === null ? null : (this.parentElement.children[this.parentElement.children.indexOf(this) + 1] ?? null);
	}

	matches(selector) {
		return matchOne(this, selector);
	}

	closest(selector) {

		for(let node = this; node !== null; node = node.parentElement) {

			if(node.matches(selector)) {
				return node;
			}

		}

		return null;

	}

	contains(node) {

		for(; node !== null; node = node.parentElement) {

			if(node === this) {
				return true;
			}

		}

		return false;

	}

	detach() {

		if(this.parentElement !== null) {
			this.parentElement.children.splice(this.parentElement.children.indexOf(this), 1);
			this.parentElement = null;
		}

	}

	append(child) {
		child.detach();
		child.parentElement = this;
		this.children.push(child);
	}

	insertBefore(child, reference) {

		if(focused !== null && child.contains(focused)) {
			focused = null;
		}

		if(reference === null) {
			this.append(child);
			return;
		}

		child.detach();
		child.parentElement = this;
		this.children.splice(this.children.indexOf(reference), 0, child);

	}

	focus() {
		focused = this;
	}

}

let focused = null;
let calls = [];
let listener = null;

// Le nouveau rendu : ce que `querySelector()` y trouve, par sélecteur.
let rendered = {};

const body = new Element('body');

const document = {
	body: body,
	get activeElement() {
		return focused ?? body;
	},
	querySelector: selector => rendered[selector] ?? null,
	delegateEventListener: (type, selector, callback) => {

		if(type === 'keydown' && selector === '.util-drag-handle') {
			listener = callback;
		}

	}
};

const getComputedStyle = () => ({display: 'block'});

const Sortable = {
	get: node => node.sortable
};

const arm = (list, name, options = {}) => {

	const index = value => value === undefined ? '' : ' '+ value;

	list.sortable = {
		options: {
			handle: '.util-drag-handle',
			draggable: '[data-id]',
			// Une liste retient son ordre à onStart pour le reprendre après un refus (block.js, planning.js, sort.js) :
			// l'élément y est encore à sa place de départ.
			onStart: e => {

				if(list.children.indexOf(e.item) !== e.oldIndex) {
					throw new Error('onStart de '+ name +' après le déplacement');
				}

				calls.push('start '+ name + index(e.oldIndex));

			},
			onChange: e => calls.push('change '+ name + index(e.newIndex)),
			onEnd: e => {

				if(e.from !== list || e.to !== list || e.item.parentElement !== list) {
					throw new Error('champs faux à onEnd de '+ name);
				}

				calls.push('end '+ name + index(e.oldIndex) + index(e.newIndex) + index(e.oldDraggableIndex) + index(e.newDraggableIndex));

			},
			...options
		}
	};

};

const handle = () => new Element('handle', ['util-drag-handle']);

const row = (id, children = []) => new Element(id, [], {'data-id': id}, [handle(), ...children]);

const getList = (options = {}) => {

	const list = new Element('list', [], {}, [...['1', '2', '3', '4'].map(id => row(id)), new Element('foot', [], {'data-foot': ''})]);

	arm(list, 'list', options);

	return {list};

};

const getPlan = () => {

	const a = new Element('A', [], {}, [new Element('A-title', [], {'data-title': ''}, [handle()]), row('A1'), row('A2')]);
	const b = new Element('B', [], {}, [row('B1')]);
	const plan = new Element('plan', [], {}, [row('A', [a]), row('B', [b])]);

	arm(plan, 'plan');
	arm(a, 'A');
	arm(b, 'B');

	return {plan, A: a, B: b};

};

const findHandle = (lists, id) => {

	const search = node => node.attributeMap['data-id'] === id || node.name === id ? node.children[0] : node.children.map(search).find(found => found !== undefined);

	return Object.values(lists).map(search).find(found => found !== undefined);

};

eval(__SOURCE__ + '\nglobalThis.MainDragHandle = MainDragHandle;');

const cases = {
	'monter le troisième': [getList, '3', 'ArrowUp'],
	'descendre le deuxième': [getList, '2', 'ArrowDown'],
	'monter le premier': [getList, '1', 'ArrowUp'],
	'descendre le dernier, la ligne qui suit n\'est pas un rang': [getList, '4', 'ArrowDown'],
	'une flèche avec Maj': [getList, '3', 'ArrowUp', {shiftKey: true}],
	'une autre touche': [getList, '3', 'Enter'],
	'un sous-rang descendu dans sa liste': [getPlan, 'A1', 'ArrowDown'],
	'un rang du plan monté avec ses sous-rangs': [getPlan, 'B', 'ArrowUp'],
	'un sous-rang au bout de sa liste ne passe pas à la suivante': [getPlan, 'A2', 'ArrowDown'],
	'la poignée du titre d\'une sous-liste range le rang du plan': [getPlan, 'A-title', 'ArrowDown'],
	'une place que onMove refuse': [() => getList({onMove: e => {
		calls.push('move list '+ e.dragged.name +' '+ e.related.name);
		return false;
	}}), '2', 'ArrowUp'],
	'une liste désactivée': [() => getList({disabled: true}), '3', 'ArrowUp']
};

const output = {move: {}, restore: {}};

for(const [name, [build, id, key, modifiers]] of Object.entries(cases)) {

	const lists = build();
	const target = findHandle(lists, id);
	const event = {key, altKey: false, ctrlKey: false, metaKey: false, shiftKey: false, ...(modifiers ?? {}), prevented: false, preventDefault() { this.prevented = true; }};

	calls = [];
	focused = null;

	listener.call(target, event);

	output.move[name] = {
		orders: Object.fromEntries(Object.entries(lists).map(([list, node]) => [list, node.children.filter(child => child.attributeMap['data-id'] !== undefined).map(child => child.name)])),
		calls: calls,
		prevented: event.prevented,
		focused: focused === target
	};

}

// La poignée tenue est retirée du document avec l'ancien rendu ; `focused` dit où le focus est tombé.
const restores = {
	'la poignée retrouvée dans le nouveau rendu': [null, true],
	'le focus posé ailleurs pendant l\'envoi y reste': ['autre champ', true],
	'une poignée absente du nouveau rendu laisse le focus sur body': [null, false]
};

for(const [name, [elsewhere, present]] of Object.entries(restores)) {

	const handleNew = new Element('nouvelle poignée', ['util-drag-handle']);
	const other = new Element('autre champ');

	rendered = present ? {'#row-3 .util-drag-handle': handleNew} : {};
	focused = (elsewhere === null) ? null : other;

	MainDragHandle.restore('#row-3 .util-drag-handle');

	output.restore[name] = document.activeElement.name;

}

process.stdout.write(JSON.stringify(output));
JS;

}
?>
