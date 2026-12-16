<?php
namespace entry;

/**
 * Où se posent l'éventail et le champ du « + » au bureau (HN-B78, décidé le 2026-10-31).
 *
 * Sous le « + » de la tête de la colonne, les ronds s'alignent en colonne sous la croix au lieu de l'entourer
 * d'un arc (`EntryCreate.drawListBelow()`), comme sous celui de la rangée des univers d'une structure sans tableau
 * de bord (HN-B85, décidé le 2026-11-01). La case de la barre du téléphone garde sa colonne au-dessus d'elle.
 * Le champ s'ouvre ensuite centré sur la page, à droite de la nav, avec la place du ticket encore absent
 * (`EntryCreate.center()`), sauf au tactile, où le déroulant s'ouvre en plein écran.
 *
 * entry.js tourne dans node, sur des nœuds factices qui ne portent que les mesures que ces méthodes lisent :
 * c'est son code qui s'exécute, et non une relecture du source.
 *
 * Lancement : dev/test package=entry file=CreatePlacement
 */
class CreatePlacementTest extends \Test {

	public function testHeadPlusOpensAColumnBelow(): void {

		$result = $this->play('
			const trigger = makeTrigger(".structure-nav-actions", {left: 211, top: 13, width: 29, height: 29});
			EntryCreate.open(trigger);
		');

		$this->assertEquals(['entry-fan-list-below'], $result['classes'], 'le « + » de la tête ouvre la colonne, sous lui');
		$this->assertEquals(['left' => '204.5px', 'top' => '54px', 'right' => '', 'bottom' => ''], $result['parts'], 'la colonne s\'aligne sous la croix, le centre des ronds sur celui du « + »');
		$this->assertEquals(['0', '1', '2', '3'], $result['indexes'], 'le rond le plus proche de la croix jaillit le premier');

	}

	public function testRowPlusOpensAColumnBelow(): void {

		$result = $this->play('
			const trigger = makeTrigger(".entry-create", {left: 211, top: 13, width: 29, height: 29});
			EntryCreate.open(trigger);
		');

		$this->assertEquals(['entry-fan-list-below'], $result['classes'], 'le « + » de la rangée ouvre la même colonne, sous lui');
		$this->assertEquals(['left' => '204.5px', 'top' => '54px', 'right' => '', 'bottom' => ''], $result['parts'], 'alignée sous la croix');
		$this->assertEquals(['0', '1', '2', '3'], $result['indexes']);
		$this->assertEquals([''], array_unique($result['places']), 'aucun rond n\'est posé sur un arc');

	}

	public function testPhoneBarKeepsItsColumnAbove(): void {

		$result = $this->play('
			const trigger = makeTrigger(".structure-nav-bar", {left: 300, top: 690, width: 40, height: 40});
			EntryCreate.open(trigger);
		');

		$this->assertEquals([], $result['classes'], 'la barre du téléphone garde sa colonne, au-dessus d\'elle');
		$this->assertEquals(['3', '2', '1', '0'], $result['indexes'], 'la colonne monte de la barre');

	}

	public function testFieldIsCenteredWithItsReceipt(): void {

		$result = $this->play('
			const trigger = makeTrigger(".structure-nav-actions", {left: 211, top: 13, width: 29, height: 29});
			trigger.dataset.dropdownDisplay = "around";
			trigger.stick = {offset: {x: 5, y: 5}, moved: false, move: () => trigger.stick.moved = true};
			EntryCreate.center(trigger, makeList());
			result.offset = trigger.stick.offset.x;
			result.moved = trigger.stick.moved;
		');

		// Le champ (624) et la place du ticket (260,5 - 6,5) font 878 px, centrés sur la page de 952 px qui
		// commence à 247 : le déroulant part de 284, à 73 px du bord du « + ».
		$this->assertEquals(73, $result['offset'], 'le champ et la place du ticket se centrent ensemble sur la page');
		$this->assertTrue($result['moved'], 'le déroulant se repose à son nouvel écart');

	}

	public function testTouchFieldOpensFullscreen(): void {

		$result = $this->play('
			const trigger = makeTrigger(".structure-nav-actions", {left: 211, top: 13, width: 29, height: 29});
			trigger.dataset.dropdownDisplay = "fullscreen";
			EntryCreate.center(trigger, makeList());
			result.passed = true;
		');

		// Au tactile, le cadriciel ouvre le déroulant en plein écran, sans `Lime.Stick` : le champ n'a pas d'écart
		// à prendre, et la saisie continue derrière lui (focus, jeton de l'intention), ce qu'une erreur arrêterait.
		$this->assertTrue($result['passed'] ?? FALSE, 'le plein écran du tactile se passe de centrage, sans erreur');

	}

	public function testFieldIsCenteredAgainWhenTheWindowIsResized(): void {

		$result = $this->play('
			const EntryField = vm.runInContext("EntryField", context);
			EntryField.reset = () => {};
			EntryField.getBody = () => ({});

			const input = new Node();
			input.focus = () => {};
			opened = makeList();
			omnibox = new Node([], {".util-omnibox-input": input});
			omnibox.closest = selector => (selector === ".entry-create-list") ? opened : null;

			const trigger = makeTrigger(".structure-nav-actions", {left: 211, top: 13, width: 29, height: 29});
			trigger.dataset.entryCreate = "";
			create.isConnected = true;
			EntryCreate.create = create;
			EntryCreate.trigger = trigger;

			EntryCreate.choose(new Node());
			const offsets = [trigger.stick.offset.x];

			main.rect = {left: 247, top: 0, width: 1353, height: 700};
			listeners.resize.forEach(listener => listener());
			offsets.push(trigger.stick.offset.x);

			EntryCreate.close();

			result.offsets = offsets;
			result.listening = listeners.resize.length;
		');

		// La page passe de 952 à 1353 px : le champ et la place du ticket (878 px) y partent de 484,5, à 273,5 px du
		// bord du « + » au lieu de 73.
		$this->assertEquals([73, 273.5], $result['offsets'], 'le champ ouvert se recentre quand la fenêtre change de largeur');
		$this->assertEquals(0, $result['listening'], 'le champ fermé ne suit plus la fenêtre');

	}

	private function play(string $gestures): array {

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const ignore = {addEventListener: () => {}, delegateEventListener: () => {}};

			class Node {

				constructor(selectors = [], children = {}) {
					this.selectors = selectors;
					this.children = children;
					this.dataset = {};
					this.hidden = true;
					this.offsetWidth = 0;
					this.rect = {left: 0, top: 0, width: 0, height: 0};
					this.computed = {};
					const classes = new Set();
					this.classes = classes;
					this.classList = {
						add: name => classes.add(name),
						remove: name => classes.delete(name),
						toggle: (name, on) => on ? classes.add(name) : classes.delete(name),
						contains: name => classes.has(name)
					};
					const properties = {};
					this.style = {
						left: "", top: "", right: "", bottom: "",
						setProperty: (name, value) => properties[name] = value,
						removeProperty: name => delete properties[name],
						getPropertyValue: name => properties[name] ?? ""
					};
				}

				closest(selector) {
					return selector.split(", ").some(one => this.selectors.includes(one)) ? this : null;
				}

				qs(selector) {
					return this.children[selector] ?? null;
				}

				qsa(selector) {
					return this.children[selector] ?? [];
				}

				append() {
				}

				getBoundingClientRect() {
					return {...this.rect, right: this.rect.left + this.rect.width, bottom: this.rect.top + this.rect.height};
				}

			}

			const parts = [0, 1, 2, 3].map(() => {
				const round = new Node();
				round.offsetWidth = 42;
				return new Node([], {".entry-fan-round": round});
			});

			const column = new Node();
			const fan = new Node([], {".entry-fan-parts": column, ".entry-fan-part": parts, ".entry-fan-heart": new Node()});
			const create = new Node([], {".entry-fan": fan});

			const main = new Node();
			main.rect = {left: 247, top: 0, width: 952, height: 700};

			const makeTrigger = (selector, box) => {
				const square = new Node();
				square.rect = box;
				square.offsetWidth = box.width;
				square.computed = {borderTopLeftRadius: "14.5px", fontSize: "13px"};
				const trigger = new Node([selector], {".structure-nav-section-icon": square});
				trigger.rect = box;
				return trigger;
			};

			const makeList = () => {
				const list = new Node();
				list.offsetWidth = 624;
				list.computed = {marginLeft: "6.5px", marginRight: "260.5px"};
				return list;
			};

			// Le champ ouvert par un rond (`choose()`), et ce que le cadriciel fait du déroulant qui le porte.
			let omnibox = null;
			let opened = null;

			const listeners = {resize: []};

			const context = vm.createContext({
				document: {...ignore, body: new Node()},
				window: {
					...ignore,
					visualViewport: ignore,
					innerWidth: 1199,
					innerHeight: 700,
					getComputedStyle: node => node.computed,
					matchMedia: () => ({matches: true}),
					addEventListener: (type, listener) => (listeners[type] ?? []).push(listener),
					removeEventListener: (type, listener) => listeners[type] = (listeners[type] ?? []).filter(one => one !== listener)
				},
				qs: selector => ({".entry-create": create, "main": main, "#entry-omnibox": omnibox, "body > .entry-fan": fan, ".entry-create-list": opened})[selector] ?? null,
				Structure: {TABS_COLUMN: ""},
				MutationObserver: class {
					observe() {
					}
					disconnect() {
					}
				},
				Lime: {
					Dropdown: {
						toggle: trigger => {
							trigger.dataset.dropdownDisplay = "around";
							trigger.stick = {offset: {x: 5, y: 5}, move: () => {}};
						}
					}
				},
				UtilOmnibox: {render: () => {}}
			});

			const EntryCreate = vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/base/entry/static/js/entry.js').', "utf8") +"\n;EntryCreate", context);

			const result = {};

			'.$gestures.'

			result.classes = [...fan.classes].sort();
			result.parts = {left: column.style.left, top: column.style.top, right: column.style.right, bottom: column.style.bottom};
			result.places = parts.map(part => part.style.left + part.style.top);
			result.indexes = parts.map(part => String(part.style.getPropertyValue("--entry-fan-index")));

			process.stdout.write(JSON.stringify(result));
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve la place de l\'éventail et du champ du « + »');

	}

}
?>
