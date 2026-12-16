<?php
namespace selling;

/**
 * Le témoin `paymentConditionEntered` de « Facturer un client », que `invoice.js` tient à 1 quand le texte des conditions
 * de paiement est écrit pour un avoir (`Invoice.checkPaymentConditionEntered()`), et que l'étape `paymentCondition.credit`
 * de `Invoice::properties()` lit à l'envoi. Le brouillon de l'éditeur l'emporte et le rend : le texte laissé par une
 * facture ne passe pas sur un avoir. Une recherche de ventes relancée garde ce texte et l'échéance saisie.
 *
 * Les vrais fichiers tournent dans node, sur un formulaire réduit à ce qu'ils touchent : une vente à 20 €, un avoir de 10 €.
 *
 * Lancement : dev/test package=selling file=CreditNoteConditionScript
 */
class CreditNoteConditionScriptTest extends \Test {

	public function testWritten(): void {

		$this->assertEquals('0', $this->play('select(credit);')['entered'], 'avoir, texte intact');
		$this->assertEquals('1', $this->play('select(credit); write();')['entered'], 'avoir, texte écrit');
		$this->assertEquals('0', $this->play('select(sale); write();')['entered'], 'facture, texte écrit');
		$this->assertEquals('0', $this->play('select(sale, credit); write();')['entered'], 'une vente et un avoir qui font une facture');

	}

	// Le texte écrit suit la sélection, et le brouillon s'écrit de nouveau avec le témoin
	public function testSelectionChanged(): void {

		$result = $this->play('select(sale); write(); select(credit);');

		$this->assertEquals('1', $result['entered'], 'écrit, puis la sélection devient un avoir');
		$this->assertEquals(2, $result['touched'], 'le brouillon s\'écrit de nouveau');

		$this->assertEquals('0', $this->play('select(credit); write(); select(sale);')['entered'], 'puis une facture');
		$this->assertEquals('1', $this->play('select(credit); write(); select();')['entered'], 'sans aucune vente, rien ne change');

	}

	public function testDraft(): void {

		$this->assertEquals('1', $this->play('restore({paymentConditionEntered: "1"}); select(credit);')['entered'], 'brouillon d\'un avoir');
		$this->assertEquals('0', $this->play('restore({paymentConditionEntered: "0"}); select(credit);')['entered'], 'brouillon d\'une facture');
		$this->assertEquals('1', $this->play('restore({paymentConditionEntered: "0"}); select(credit); write();')['entered'], 'brouillon d\'une facture, repris pour un avoir');
		$this->assertEquals('0', $this->play('restore({}); select(credit);')['entered'], 'brouillon sans témoin');
		$this->assertEquals('0', $this->play('select(credit); write(); cancel(); select(credit);')['entered'], '« Revenir à la version initiale »');

	}

	/**
	 * La recherche des ventes redessine le formulaire (`Sale.submitInvoiceSearch()`) : ce que le vendeur y a saisi reste à
	 * lui, et le brouillon d'une facture précédente reste écarté d'un avoir.
	 */
	public function testSearch(): void {

		$this->assertEquals('1', $this->play('select(sale); write(); await search(); select(credit);')['entered'], 'écrit sur une facture, recherche, avoir');
		$this->assertEquals('1', $this->play('select(sale); write(); await search(); await search(); select(credit);')['entered'], 'deux recherches');
		$this->assertEquals('0', $this->play('select(credit); write(); await search(); select(sale);')['entered'], 'écrit sur un avoir, recherche, facture');
		$this->assertEquals('0', $this->play('select(credit); await search(); select(credit);')['entered'], 'texte intact');
		$this->assertEquals('0', $this->play('select(credit); write(""); await search(); select(credit);')['entered'], 'texte vidé : celui de la configuration est revenu');
		$this->assertEquals('0', $this->play('draft = "0"; restore({paymentConditionEntered: "0"}); await search(); select(credit);')['entered'], 'brouillon d\'une facture précédente');

	}

	public function testDueDateSearch(): void {

		$this->assertEquals(['2026-12-31', '1'], $this->play('setDueDate("2026-12-31"); await search(); select(credit);')['dueDate'], 'l\'échéance saisie reste');
		$this->assertEquals(['2026-12-31', '1'], $this->play('setDueDate("2026-12-31"); await search(); await search();')['dueDate'], 'deux recherches');
		$this->assertEquals(['2026-12-25', '0'], $this->play('await search(); select(credit);')['dueDate'], 'celle de la configuration reste la sienne');

	}

	private function play(string $gestures): array {

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const listeners = {};
			const delegated = {};

			const getSale = price => ({firstParent: () => ({dataset: {priceExcludingVat: price}, classList: {remove: () => {}, add: () => {}}})});
			const sale = getSale("20");
			const credit = getSale("-10");

			let dom;
			let selected = [];
			let touched = 0;

			// Le témoin gardé avec le brouillon, null sans brouillon
			let draft = null;

			// Le formulaire tel que le serveur le rend. `text` est vide tant que le champ porte le texte de la configuration
			const draw = () => {

				selected = [];
				dom = {
					"#invoice-customize": {dataset: {}},
					"#invoice-customize [name=\"paymentConditionEntered\"]": {value: "0"},
					"#invoice-customize [data-name=\"paymentCondition\"]": {
						id: "editor",
						text: "",
						matches: selector => selector === "#invoice-customize [data-name=\"paymentCondition\"]"
					},
					"#invoice-dates": {dataset: {}},
					"#invoice-dates [name=\"dueDate\"]": {value: "2026-12-25", dataset: {}},
					"#invoice-dates [name=\"dueDateEntered\"]": {value: "0"}
				};

			};

			const getEditor = () => dom["#invoice-customize [data-name=\"paymentCondition\"]"];
			const getEntered = () => dom["#invoice-customize [name=\"paymentConditionEntered\"]"].value;

			const context = vm.createContext({
				document: {
					addEventListener: (type, listener) => listeners[type] = listener,
					delegateEventListener: (type, selector, listener) => delegated[type +" "+ selector] = listener,
					location: {href: {setArgument: () => "/"}}
				},
				window: {addEventListener: () => {}},
				Editor: {isChanged: editor => editor.text !== ""},
				EditorDraft: {
					touch: () => touched++,
					save: () => draft = (getEditor().text === "") ? null : getEntered()
				},
				Ajax: {Query: class {
					method() { return this; }
					url() { return this; }
					async fetch() {
						draw();
						if(draft !== null) {
							restore({paymentConditionEntered: draft});
						}
					}
				}},
				qs: selector => dom[selector],
				qsa: (selector, callback) => selector.endsWith(":checked") ? selected : [sale, credit].forEach(node => callback?.(node))
			});

			const directory = '.json_encode(LIME_DIRECTORY.'/commercialisation/selling/static/js/').';

			vm.runInContext(fs.readFileSync(directory +"sale.js", "utf8"), context);
			vm.runInContext(fs.readFileSync(directory +"invoice.js", "utf8"), context);

			const select = (...sales) => {
				selected = sales;
				delegated["input #invoice-create-sales [name=\"sales[]\"]"]({});
			};
			const write = (text = "écrit") => {
				getEditor().text = text;
				delegated["input #invoice-customize [data-name=\"paymentCondition\"]"]({});
			};
			const restore = fields => {
				getEditor().text = "brouillon";
				listeners.editorDraftRestore({target: getEditor(), detail: {fields: fields}});
			};
			const cancel = () => listeners.editorDraftCancel({target: getEditor()});
			const setDueDate = value => {
				dom["#invoice-dates [name=\"dueDate\"]"].value = value;
				delegated["input #invoice-dates [name=\"dueDate\"]"]({});
			};
			const search = async () => {
				vm.runInContext("Sale", context).submitInvoiceSearch({firstParent: () => ({qs: () => ({value: "90"})})});
				await new Promise(resolve => setTimeout(resolve));
			};

			(async () => {

				draw();

				'.$gestures.'

				process.stdout.write(JSON.stringify({
					entered: getEntered(),
					touched: touched,
					dueDate: [dom["#invoice-dates [name=\"dueDate\"]"].value, dom["#invoice-dates [name=\"dueDateEntered\"]"].value]
				}));

			})();
		';

		return $this->evalNode($script) ?? ['entered' => NULL, 'touched' => NULL, 'dueDate' => NULL];

	}

}
?>
