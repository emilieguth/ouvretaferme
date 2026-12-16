<?php
namespace main;

/**
 * Une liste rangée à la poignée qui enregistre son ordre (`\main\SortUi`, `MainSort`) : les envois
 * partent l'un après l'autre, chacun avec l'ordre lu à son dépôt, et à la dernière réponse la liste
 * reprend l'ordre que le serveur a accepté en dernier, jamais sous le doigt.
 *
 * `sort.js` tourne dans node, chargé tel quel, sur un écran simulé : une liste de quatre rangs
 * numérotés, suivie d'une ligne qui n'est pas un rang, et une table de deux modules dont chacun est
 * aussi la liste de ses leçons, numérotées sur toute la table. Sortable est simulé : un geste saisit
 * un rang, le déplace, puis le lâche, et ne le lâche qu'à la fin du cas quand le cas le tient.
 * `Ajax.Query` retient chaque envoi, auquel le cas répond quand il veut : accepté, refusé par une
 * `FailAction`, ou coupé. Le refus se lit par `Ajax.Instruction`, celle du `ajax.js` du cadriciel.
 *
 * Lancement : dev/test package=main file=Sort
 */
class SortTest extends \Test {

	/**
	 * Chaque cas rend l'ordre affiché, les numéros, l'ordre posté par chaque envoi dans l'ordre où ils
	 * sont partis, et le nombre de Sortable armés.
	 */
	public function testQueue(): void {

		$results = $this->play();

		if($results === NULL) {
			return;
		}

		// cas => [ordre affiché, numéros, ordres postés, Sortable armés]
		$expected = [
			'un dépôt accepté' => [['4', '1', '2', '3'], ['1', '2', '3', '4'], [['4', '1', '2', '3']], 1],
			'un dépôt à sa place de départ' => [['1', '2', '3', '4'], ['1', '2', '3', '4'], [], 1],
			'deux gestes rapides, le second part à la réponse du premier' => [['3', '4', '1', '2'], ['1', '2', '3', '4'], [['4', '1', '2', '3'], ['3', '4', '1', '2']], 1],
			'un refus' => [['1', '2', '3', '4'], ['1', '2', '3', '4'], [['4', '1', '2', '3']], 1],
			'le premier accepté, le second refusé' => [['4', '1', '2', '3'], ['1', '2', '3', '4'], [['4', '1', '2', '3'], ['3', '4', '1', '2']], 1],
			'une coupure, puis un geste accepté' => [['3', '4', '1', '2'], ['1', '2', '3', '4'], [['4', '1', '2', '3'], ['3', '4', '1', '2']], 1],
			'une coupure seule' => [['1', '2', '3', '4'], ['1', '2', '3', '4'], [['4', '1', '2', '3']], 1],
			'un refus pendant qu\'un rang est tenu, reposé à sa place' => [['1', '2', '3', '4'], ['1', '2', '3', '4'], [['4', '1', '2', '3']], 1],
			'un rang tenu quand le second envoi part' => [['3', '4', '1', '2'], ['1', '2', '3', '4'], [['4', '1', '2', '3'], ['3', '4', '1', '2']], 1],
			'la liste armée deux fois' => [['4', '1', '2', '3'], ['1', '2', '3', '4'], [['4', '1', '2', '3']], 1],
		];

		foreach($expected as $case => [$order, $numbers, $posted, $sortables]) {

			if($this->assertTrue(isset($results['list'][$case]), $case.', le cas a tourné') === FALSE) {
				continue;
			}

			$result = $results['list'][$case];

			$this->assertEquals($order, $result['order'], $case.', l\'ordre affiché');
			$this->assertEquals($numbers, $result['numbers'], $case.', les numéros suivent l\'ordre affiché');
			$this->assertEquals($posted, $result['posted'], $case.', les ordres postés, dans l\'ordre de leur départ');
			$this->assertEquals($sortables, $result['sortables'], $case.', les Sortable armés');
			$this->assertTrue($result['lastIsFoot'], $case.', la ligne qui finit la liste sans être un rang reste la dernière');

		}

		$this->assertEquals(['url' => '/test:doUpdatePositions', 'positions' => '[4,1,2,3]', 'parent' => '7'], $results['body'], 'un envoi poste l\'ordre en entiers et les attributs post-* de la liste, sans leur préfixe');

	}

	/**
	 * Deux listes emboîtées : déplacer un module renumérote les modules et les leçons de toute la
	 * table, et un refus remet les numéros d'avant.
	 */
	public function testNested(): void {

		$results = $this->play();

		if($results === NULL) {
			return;
		}

		// cas => [modules, leçons de chaque module, numéros des modules, numéros des leçons, ordres postés]
		$expected = [
			'un module déplacé en tête' => [['20', '10'], [['21', '22'], ['11', '12', '13']], ['1', '2'], ['1', '2', '3', '4', '5'], [['/chapter', ['20', '10']]]],
			'une leçon déplacée dans son module' => [['10', '20'], [['13', '11', '12'], ['21', '22']], ['1', '2'], ['1', '2', '3', '4', '5'], [['/lesson', ['13', '11', '12']]]],
			'un module déplacé, refusé' => [['10', '20'], [['11', '12', '13'], ['21', '22']], ['1', '2'], ['1', '2', '3', '4', '5'], [['/chapter', ['20', '10']]]],
		];

		foreach($expected as $case => [$chapters, $lessons, $chapterNumbers, $lessonNumbers, $posted]) {

			if($this->assertTrue(isset($results['nested'][$case]), $case.', le cas a tourné') === FALSE) {
				continue;
			}

			$result = $results['nested'][$case];

			$this->assertEquals($chapters, $result['chapters'], $case.', l\'ordre des modules');
			$this->assertEquals($lessons, $result['lessons'], $case.', l\'ordre des leçons de chaque module');
			$this->assertEquals($chapterNumbers, $result['chapterNumbers'], $case.', les numéros des modules');
			$this->assertEquals($lessonNumbers, $result['lessonNumbers'], $case.', les numéros des leçons, comptés sur toute la table');
			$this->assertEquals($posted, $result['posted'], $case.', ce qui part, et vers quelle action');

		}

	}

	private ?array $results = NULL;

	private function play(): ?array {

		if($this->results !== NULL) {
			return $this->results;
		}

		$source = file_get_contents(LIME_DIRECTORY.'/main/main/static/js/sort.js');

		if($this->assertDecorPresent(str_contains($source, "\nclass MainSort {"), 'sort.js déclare la classe MainSort') === FALSE) {
			return NULL;
		}

		$results = \scene\NodeTest::run($this, strtr(self::SCRIPT, ['__SOURCE__' => json_encode($source), '__AJAX__' => json_encode(file_get_contents(LIME_DIRECTORY.'/framework/util/static/js/ajax.js'))]), 'ce test éprouve la file des envois d\'une liste rangée à la poignée');

		if($this->assertTrue(isset($results['list'], $results['nested'], $results['body']), 'node rend les trois parties du résultat') === FALSE) {
			return NULL;
		}

		$this->results = $results;

		return $results;

	}

	private const SCRIPT = <<<'JS'
const camel = name => name.replace(/-([a-z])/g, (match, letter) => letter.toUpperCase());

// Un sélecteur d'attribut seul, `[data-x]` : sort.js n'en lit pas d'autre.
const attribute = selector => {

	const match = /^\[([\w-]+)\]$/.exec(selector);

	if(match === null) {
		throw new Error('Sélecteur inconnu : '+ selector);
	}

	return match[1];

};

class Element {

	constructor(attributes = {}, children = []) {

		this.attributeMap = attributes;
		this.dataset = {};
		this.children = [];
		this.parentNode = null;
		this.root = false;
		this.text = '';

		Object.keys(attributes)
			.filter(name => name.startsWith('data-'))
			.forEach(name => this.dataset[camel(name.substring(5))] = attributes[name]);

		children.forEach(child => this.append(child));

	}

	get attributes() {
		return Object.keys(this.attributeMap).map(name => ({name, value: this.attributeMap[name]}));
	}

	get textContent() {
		return this.text;
	}

	set textContent(value) {
		this.text = String(value);
	}

	get nextElementSibling() {
		const siblings = this.parentNode.children;
		return siblings[siblings.indexOf(this) + 1] ?? null;
	}

	get isConnected() {

		let node = this;

		while(node.parentNode !== null) {
			node = node.parentNode;
		}

		return node.root;

	}

	detach() {

		if(this.parentNode !== null) {
			this.parentNode.children.splice(this.parentNode.children.indexOf(this), 1);
			this.parentNode = null;
		}

	}

	append(child) {
		child.detach();
		child.parentNode = this;
		this.children.push(child);
	}

	insertBefore(child, reference) {

		if(reference === null) {
			this.append(child);
			return;
		}

		child.detach();
		child.parentNode = this;
		this.children.splice(this.children.indexOf(reference), 0, child);

	}

	matches(selector) {
		return this.attributeMap[attribute(selector)] !== undefined;
	}

	closest(selector) {

		let node = this;

		while(node !== null && node.matches(selector) === false) {
			node = node.parentNode;
		}

		return node;

	}

	qsa(selector, callback = null) {

		const found = this.children.flatMap(child => [...(child.matches(selector) ? [child] : []), ...child.qsa(selector)]);

		if(callback !== null) {
			found.forEach(callback);
		}

		return found;

	}

}

const E = (attributes, children) => new Element(attributes, children);

let sortables = 0;

class Sortable {

	constructor(node, options) {
		this.options = options;
		node.sortable = this;
		sortables++;
	}

	static get(node) {
		return node.sortable;
	}

}

let requests = [];

// Le refus se lit par le cadriciel : Ajax.Instruction est celle de ajax.js, chargé dans un contexte à part.
const vm = require('vm');
const framework = vm.createContext({
	window: {addEventListener: () => {}, scrollY: 0},
	document: {delegateEventListener: () => {}, addEventListener: () => {}},
	HTMLFormElement: class {}
});

vm.runInContext(__AJAX__ +';globalThis.Ajax = Ajax;', framework);

const Ajax = {
	Instruction: framework.Ajax.Instruction,
	Query: class {

		url(url) {
			this.address = url;
			return this;
		}

		body(body) {
			this.values = body;
			return this;
		}

		fetch() {
			return new Promise((resolve, reject) => requests.push({url: this.address, body: this.values, resolve, reject}));
		}

	}
};

eval(__SOURCE__ + '\nglobalThis.MainSort = MainSort;');

const flush = () => new Promise(resolve => setImmediate(resolve));

// La réponse au n-ième envoi parti : accepté, refusé par une FailAction, ou coupé.
const answer = async (index, kind) => {

	await flush();

	const request = requests[index];

	if(kind === 'ok') {
		request.resolve({__instructions: []});
	} else if(kind === 'refused') {
		request.resolve({__instructions: [['js', [['errors', [[['Chapter::positionsIncomplete', 'Refusé', null]]]]]]]});
	} else {
		request.reject('');
	}

	await flush();

};

// Sortable déplace le rang tenu au fil du geste : il est à sa nouvelle place avant d'être lâché.
const grab = (list, id, position) => {

	const row = list.children.find(child => child.dataset.sortId === id);
	const old = list.children.indexOf(row);

	Sortable.get(list).options.onStart();

	row.detach();
	list.insertBefore(row, list.children[position] ?? null);

	return {list, row, old};

};

const release = hold => Sortable.get(hold.list).options.onEnd({oldIndex: hold.old, newIndex: hold.list.children.indexOf(hold.row)});

const move = (list, id, position) => release(grab(list, id, position));

const getList = () => {

	const list = E({'data-sort-url': '/test:doUpdatePositions', 'post-parent': '7'}, [
		...['1', '2', '3', '4'].map(id => E({'data-sort-id': id}, [E({'data-sort-number': ''})])),
		E({'data-foot': ''})
	]);

	E({}, [list]).root = true;

	list.qsa('[data-sort-number]').forEach((number, index) => number.textContent = index + 1);

	return list;

};

const listCases = {
	'un dépôt accepté': async list => {
		move(list, '4', 0);
		await answer(0, 'ok');
	},
	'un dépôt à sa place de départ': async list => {
		move(list, '2', 1);
		await flush();
	},
	'deux gestes rapides, le second part à la réponse du premier': async list => {
		move(list, '4', 0);
		move(list, '3', 0);
		await flush();
		if(requests.length !== 1) {
			throw new Error('le second envoi est parti avant la réponse au premier');
		}
		await answer(0, 'ok');
		await answer(1, 'ok');
	},
	'un refus': async list => {
		move(list, '4', 0);
		await answer(0, 'refused');
	},
	'le premier accepté, le second refusé': async list => {
		move(list, '4', 0);
		move(list, '3', 0);
		await answer(0, 'ok');
		await answer(1, 'refused');
	},
	'une coupure, puis un geste accepté': async list => {
		move(list, '4', 0);
		move(list, '3', 0);
		await answer(0, 'cut');
		await answer(1, 'ok');
	},
	'une coupure seule': async list => {
		move(list, '4', 0);
		await answer(0, 'cut');
	},
	'un refus pendant qu\'un rang est tenu, reposé à sa place': async list => {
		move(list, '4', 0);
		const hold = grab(list, '2', 3);
		await answer(0, 'refused');
		if(list.children[3] !== hold.row) {
			throw new Error('la liste a repris son ordre sous le doigt');
		}
		hold.list.children.splice(3, 1);
		hold.list.children.splice(hold.old, 0, hold.row);
		release(hold);
		await flush();
	},
	'un rang tenu quand le second envoi part': async list => {
		move(list, '4', 0);
		move(list, '3', 0);
		const hold = grab(list, '2', 0);
		await answer(0, 'ok');
		hold.list.children.splice(0, 1);
		hold.list.children.splice(hold.old, 0, hold.row);
		release(hold);
		await answer(1, 'ok');
	},
	'la liste armée deux fois': async list => {
		MainSort.init(list);
		move(list, '4', 0);
		await answer(0, 'ok');
	}
};

const getTable = () => {

	const chapter = (id, lessons) => E({'data-sort-id': id, 'data-sort-url': '/lesson'}, [
		E({'data-title': ''}, [E({'data-sort-number': 'chapter'})]),
		...lessons.map(lesson => E({'data-sort-id': lesson}, [E({'data-sort-number': 'lesson'})]))
	]);

	const table = E({'data-sort-numbering': '', 'data-sort-url': '/chapter'}, [
		E({'data-head': ''}),
		chapter('10', ['11', '12', '13']),
		chapter('20', ['21', '22'])
	]);

	E({}, [table]).root = true;

	MainSort.renumber(table);

	return table;

};

const nestedCases = {
	'un module déplacé en tête': async table => {
		move(table, '20', 1);
		await answer(0, 'ok');
	},
	'une leçon déplacée dans son module': async table => {
		move(table.children[1], '13', 1);
		await answer(0, 'ok');
	},
	'un module déplacé, refusé': async table => {
		move(table, '20', 1);
		await answer(0, 'refused');
	}
};

(async () => {

	const output = {list: {}, nested: {}, body: null};

	for(const [name, play] of Object.entries(listCases)) {

		const list = getList();

		requests = [];
		sortables = 0;

		MainSort.init(list);
		await play(list);

		output.list[name] = {
			order: MainSort.getOrder(list),
			numbers: list.qsa('[data-sort-number]').map(number => number.textContent),
			posted: requests.map(request => JSON.parse(request.body.positions).map(String)),
			sortables: sortables,
			lastIsFoot: list.children[list.children.length - 1].dataset.foot !== undefined
		};

		if(name === 'un dépôt accepté') {
			output.body = {url: requests[0].url, ...requests[0].body};
		}

	}

	for(const [name, play] of Object.entries(nestedCases)) {

		const table = getTable();

		requests = [];

		MainSort.init(table);
		MainSort.getRows(table).forEach(chapter => MainSort.init(chapter));

		await play(table);

		output.nested[name] = {
			chapters: MainSort.getOrder(table),
			lessons: MainSort.getRows(table).map(chapter => MainSort.getOrder(chapter)),
			chapterNumbers: table.qsa('[data-sort-number]').filter(number => number.dataset.sortNumber === 'chapter').map(number => number.textContent),
			lessonNumbers: table.qsa('[data-sort-number]').filter(number => number.dataset.sortNumber === 'lesson').map(number => number.textContent),
			posted: requests.map(request => [request.url, JSON.parse(request.body.positions).map(String)])
		};

	}

	process.stdout.write(JSON.stringify(output));

})().catch(error => process.stdout.write(JSON.stringify(String(error.stack))));
JS;

}
?>
