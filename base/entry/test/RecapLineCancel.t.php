<?php
namespace entry;

/**
 * Un article rouvert depuis le ticket d'une vente revient dans le champ pour qu'on en corrige la
 * quantité (`EntryField.retype()`). La croix du champ annule alors la correction : l'article reprend son jeton,
 * à sa place, tel qu'il était, et reste dans la vente (HN-B79, décidé le 2026-10-31). Une fois la ligne corrigée
 * repassée en jetons, il n'y a plus rien à rendre, et la croix n'efface que la frappe.
 *
 * entry.js tourne dans node, sur une boîte factice qui ne porte que ses jetons et son champ : c'est son code
 * qui s'exécute, et non une relecture du source. La relecture de la phrase par le serveur (`refresh()`) n'a pas
 * lieu, les jetons suffisant à dire ce que la vente garde.
 * L'article se rouvre avec ce que lui passe sa ligne du ticket (`pick()`, `case 'line'`) : la ligne qu'on tapait,
 * frappe (`typing`) et produit choisi (`held`), vides quand rien d'autre n'est tapé.
 *
 * Lancement : dev/test package=entry file=RecapLineCancel
 */
class RecapLineCancelTest extends \Test {

	public function testCrossGivesTheLineBack(): void {

		$result = $this->play('
			EntryField.retype(box, 0, "", []);
			const retyped = input.value;
			input.value = "Carotte botte primeur 5 bottes";
			EntryField.clearTyping(box);
			result.retyped = retyped;
		');

		$this->assertEquals('Carotte botte primeur 3 bottes', $result['retyped'], 'l\'article rouvert revient dans le champ');
		$this->assertEquals(['customer:Vente La Pomme', 'line:Carotte botte primeur 3 bottes', 'line:Poireau 2 kg'], $result['tokens'], 'la croix rend le jeton de l\'article, à sa place et tel qu\'il était');
		$this->assertEquals('', $result['input'], 'la correction tapée s\'efface');

	}

	/**
	 * La ligne qu'on tapait quand l'article s'est rouvert revient avec lui : la frappe au champ, le produit choisi
	 * qui attendait sa quantité en jeton, après les articles validés.
	 */
	public function testCrossGivesTheOpenLineBack(): void {

		$result = $this->play('
			EntryField.retype(box, 0, "pomme rambour", [{value: "9", label: "Poireau", icon: undefined}]);
			input.value = "Carotte botte primeur 5 bottes";
			EntryField.clearTyping(box);
		');

		$this->assertEquals(['customer:Vente La Pomme', 'line:Carotte botte primeur 3 bottes', 'line:Poireau 2 kg', 'line:Poireau'], $result['tokens'], 'la croix rend l\'article et le produit qui attendait sa quantité');
		$this->assertEquals('pomme rambour ', $result['input'], 'la frappe mise de côté revient au champ');

	}

	public function testCrossAfterTheLineIsReadAgain(): void {

		$result = $this->play('
			EntryField.retype(box, 0, "", []);
			input.value = "Carotte botte primeur 5 bottes";
			box.entry = {
				rest: "",
				tokens: [
					{group: "customer", value: "1", label: "Vente La Pomme"},
					{group: "line", value: "2", label: "Poireau 2 kg"},
					{group: "line", value: "3", label: "Carotte botte primeur 5 bottes"}
				]
			};
			EntryField.validate(box);
			input.value = "nav";
			EntryField.clearTyping(box);
		');

		$this->assertEquals(['customer:Vente La Pomme', 'line:Poireau 2 kg', 'line:Carotte botte primeur 5 bottes'], $result['tokens'], 'la ligne corrigée et relue garde sa correction, l\'ancien jeton ne revient pas');
		$this->assertEquals('', $result['input'], 'la croix efface la frappe');

	}

	/**
	 * L'article rouvert garde sa place derrière le jeton qui le suivait, même quand un jeton d'avant est parti : le
	 * client retiré pendant la correction ne le fait pas glisser derrière l'article suivant (HN-B136). Si celui qui le
	 * suivait est parti, il revient après le dernier jeton.
	 */
	public function testCrossKeepsThePlaceWithoutTheCustomer(): void {

		$result = $this->play('
			EntryField.retype(box, 0, "", []);
			box.querySelectorAll(".util-omnibox-token")[0].remove();
			input.value = "Carotte botte primeur 5 bottes";
			EntryField.clearTyping(box);
		');

		$this->assertEquals(['line:Carotte botte primeur 3 bottes', 'line:Poireau 2 kg'], $result['tokens'], 'l\'article revient devant celui qui le suivait');

		$result = $this->play('
			EntryField.retype(box, 0, "", []);
			box.querySelectorAll(".util-omnibox-token")[1].remove();
			input.value = "Carotte botte primeur 5 bottes";
			EntryField.clearTyping(box);
		');

		$this->assertEquals(['customer:Vente La Pomme', 'line:Carotte botte primeur 3 bottes'], $result['tokens'], 'celui qui le suivait parti, l\'article revient après le dernier jeton');

	}

	/**
	 * Une vente qui porte son client et deux articles validés, puis `$gestures`.
	 */
	private function play(string $gestures): array {

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const ignore = {addEventListener: () => {}, delegateEventListener: () => {}};

			class Node {

				constructor(className, dataset = {}) {
					this.className = className;
					this.dataset = dataset;
					this.classList = {add: name => this.className += " "+ name};
				}

				remove() {
					children.splice(children.indexOf(this), 1);
				}

				// Comme le DOM : un nœud sorti du champ ne reçoit rien devant lui.
				before(node) {
					if(children.includes(this)) {
						children.splice(children.indexOf(this), 0, node);
					}
				}

			}

			const children = [];

			const matches = (node, selector) => {
				if(selector === ".util-omnibox-token") {
					return node.className.startsWith("util-omnibox-token");
				} else if(selector === ".util-omnibox-token[data-group=\"line\"]") {
					return node.className.startsWith("util-omnibox-token") && node.dataset.group === "line";
				} else {
					return node.className === selector.substring(1);
				}
			};

			const box = {
				querySelectorAll: selector => children.filter(node => matches(node, selector)),
				qs: selector => children.find(node => matches(node, selector)) ?? null,
				qsa: (selector, callback) => children.filter(node => matches(node, selector)).forEach(callback),
				contains: node => children.includes(node)
			};

			const input = new Node("util-omnibox-input");
			input.value = "";
			input.setSelectionRange = () => {};

			const tail = new Node("util-omnibox-tail");

			const addToken = (group, value, label) => {
				const token = new Node("util-omnibox-token", {group: group, value: value, label: label});
				tail.before(token);
				return token;
			};

			children.push(input, tail);

			addToken("customer", "1", "Vente La Pomme");
			addToken("line", "3", "Carotte botte primeur 3 bottes");
			addToken("line", "2", "Poireau 2 kg");

			const context = vm.createContext({
				document: ignore,
				window: {...ignore, visualViewport: ignore},
				UtilOmnibox: {
					addToken: (box, group, value, label) => addToken(group, value, label),
					synchronizeFields: () => {}
				}
			});

			const EntryField = vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/base/entry/static/js/entry.js').', "utf8") +"\n;EntryField", context);

			EntryField.refresh = () => {};

			const result = {};

			'.$gestures.'

			result.tokens = box.querySelectorAll(".util-omnibox-token").map(token => token.dataset.group +":"+ token.dataset.label);
			result.input = input.value;

			process.stdout.write(JSON.stringify(result));
		';

		// Sans résultat, l'échec est déjà dit : les assertions du test échouent ensuite sur des valeurs nulles
		// au lieu de lever sur une clé absente
		return $this->evalNode($script) ?? ['retyped' => NULL, 'tokens' => NULL, 'input' => NULL];

	}

}
?>
