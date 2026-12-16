<?php
namespace main;

/**
 * Les lignes d'un formulaire (`\main\FormRowsUi`, `MainFormRows`) : l'ajout jusqu'au plafond, où le
 * bouton disparait, le bouton qui revient après un retrait, le rang jamais réutilisé, le focus donné
 * au champ neuf, et une tête de table qui ne compte pas comme une ligne. La table s'arme une seule
 * fois.
 *
 * `sort.js` et `formRows.js` tournent dans node, tels quels, chargés dans un ordre puis dans l'autre :
 * chacun ne fait que déclarer sa classe, `MainSort` n'est lu qu'à l'`onrender`. L'écran simulé porte
 * une table à tête et deux lignes, le bouton d'ajout sous le même parent, et un gabarit dont `{index}`
 * devient le rang de la ligne posée.
 *
 * Lancement : dev/test package=main file=FormRows
 */
class FormRowsTest extends \Test {

	public function testRows(): void {

		foreach([['sort.js', 'formRows.js'], ['formRows.js', 'sort.js']] as $files) {

			$order = implode(' puis ', $files);

			$sources = array_map(fn(string $file) => file_get_contents(LIME_DIRECTORY.'/main/main/static/js/'.$file), $files);

			$result = \scene\NodeTest::run($this, strtr(self::SCRIPT, ['__SOURCES__' => json_encode($sources)]), 'ce test éprouve les lignes d\'un formulaire');

			if($this->assertTrue(isset($result['steps'], $result['sortables']), $order.', node rend les étapes') === FALSE) {
				continue;
			}

			// [geste, rangs des lignes après le geste, bouton caché, champ qui a le focus]
			$expected = [
				['au rendu', ['0', '1'], FALSE, NULL],
				['ajout', ['0', '1', '2'], FALSE, '2'],
				['ajout', ['0', '1', '2', '3'], TRUE, '3'],
				['retrait de la ligne 1', ['0', '2', '3'], FALSE, '3'],
				['ajout', ['0', '2', '3', '4'], TRUE, '4'],
				['retrait de la ligne 4', ['0', '2', '3'], FALSE, '4'],
			];

			$this->assertEquals(count($expected), count($result['steps']), $order.', une étape par geste');

			foreach($expected as $position => [$gesture, $rows, $hidden, $focused]) {

				$step = $result['steps'][$position] ?? NULL;

				if($this->assertTrue($step !== NULL, $order.', '.$gesture.' a tourné') === FALSE) {
					continue;
				}

				$this->assertEquals($rows, $step['rows'], $order.', '.$gesture.', les rangs des lignes, la tête n\'en étant pas une');
				$this->assertEquals($hidden, $step['hidden'], $order.', '.$gesture.', le bouton '.($hidden ? 'disparait au plafond' : 'reste sous le plafond'));
				$this->assertEquals($focused, $step['focused'], $order.', '.$gesture.', le champ qui a le focus');

			}

			$this->assertEquals(1, $result['sortables'], $order.', la table armée deux fois ne porte qu\'un Sortable');
			$this->assertEquals('[data-form-row]', $result['draggable'], $order.', seules les lignes se rangent');

		}

	}

	private const SCRIPT = <<<'JS'
class Element {

	constructor(attributes = {}, children = []) {

		this.attributeMap = attributes;
		this.dataset = {};
		this.children = [];
		this.parentElement = null;
		this.classes = new Set((attributes.class ?? '').split(' ').filter(name => name !== ''));

		Object.keys(attributes)
			.filter(name => name.startsWith('data-'))
			.forEach(name => this.dataset[name.substring(5).replace(/-([a-z])/g, (match, letter) => letter.toUpperCase())] = attributes[name]);

		children.forEach(child => this.append(child));

	}

	get classList() {
		return {
			toggle: (name, force) => force ? this.classes.add(name) : this.classes.delete(name),
			contains: name => this.classes.has(name)
		};
	}

	get lastElementChild() {
		return this.children[this.children.length - 1] ?? null;
	}

	append(child) {
		child.parentElement = this;
		this.children.push(child);
	}

	remove() {
		this.parentElement.children.splice(this.parentElement.children.indexOf(this), 1);
		this.parentElement = null;
	}

	// `[attribut]`, ou le champ visible d'une ligne
	matches(selector) {

		if(selector === 'input:not([type="hidden"]), textarea') {
			return this.attributeMap.field !== undefined;
		}

		return this.attributeMap[/^\[([\w-]+)\]$/.exec(selector)[1]] !== undefined;

	}

	firstParent(selector) {

		let node = this.parentElement;

		while(node !== null && node.matches(selector) === false) {
			node = node.parentElement;
		}

		return node;

	}

	qsa(selector) {
		return this.children.flatMap(child => [...(child.matches(selector) ? [child] : []), ...child.qsa(selector)]);
	}

	qs(selector) {
		return this.qsa(selector)[0] ?? null;
	}

	// Le gabarit d'une ligne : `row:<rang>`
	insertAdjacentHTML(position, html) {

		const index = /^row:(\d+)$/.exec(html)[1];

		this.append(row(index));

	}

	focus() {
		focused = this.attributeMap.field;
	}

}

const E = (attributes, children) => new Element(attributes, children);

const row = index => E({'data-form-row': '', 'data-row': index}, [
	E({field: index}),
	E({'data-remove': index})
]);

let focused = null;
let sortables = 0;
let draggable = null;

class Sortable {

	constructor(node, options) {
		node.sortable = this;
		draggable = options.draggable;
		sortables++;
	}

	static get(node) {
		return node.sortable;
	}

}

const template = {innerHTML: 'row:{index}'};
const qs = selector => (selector === '#template') ? template : null;

// Une classe déclarée dans un eval ne vit que dans l'eval : elle se pose sur l'objet global
eval(__SOURCES__.join('\n') + '\nglobalThis.MainSort = MainSort; globalThis.MainFormRows = MainFormRows;');

const table = E({'data-form-rows': ''}, [E({'data-head': ''}), row('0'), row('1')]);
const button = E({'data-form-template': '#template', 'data-index': '2', 'data-max': '4', class: 'btn'});

E({}, [table, button]);

MainFormRows.init(table);
MainFormRows.init(table);

const steps = [];
const state = () => steps.push({
	rows: table.qsa('[data-form-row]').map(line => line.dataset.row),
	hidden: button.classList.contains('hide'),
	focused: focused
});

const remove = index => MainFormRows.remove(table.qsa('[data-remove]').find(link => link.attributeMap['data-remove'] === index));

state();
MainFormRows.add(button);
state();
MainFormRows.add(button);
state();
remove('1');
state();
MainFormRows.add(button);
state();
remove('4');
state();

process.stdout.write(JSON.stringify({steps, sortables, draggable}));
JS;

}
?>
