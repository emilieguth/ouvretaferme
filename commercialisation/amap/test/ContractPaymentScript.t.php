<?php
namespace amap;

/**
 * Le règlement d'un contrat montre, sous les cartes des modes, les champs que le mode coché demande
 * (`AmapContractPayment.refreshMode()`), et les nombres de règlements suivent les dates d'échéance posées
 * (`AmapContractPayment.refresh()`).
 *
 * Le JavaScript livré (`contractPayment.js`) tourne sous node, sur un formulaire simulé dont chaque nœud ne
 * porte que sa classe `hide`. Chaque geste passe par le gestionnaire de `change` que le script déclare,
 * comme dans le navigateur. Un sélecteur que la simulation ne connait pas lève, pour qu'un sélecteur
 * renommé dans le script fasse rougir le test au lieu de le laisser passer à vide. Rien n'est posté.
 *
 * Lancement : dev/test package=amap file=ContractPaymentScript
 */
class ContractPaymentScriptTest extends \Test {

	const SCRIPT = LIME_DIRECTORY.'/commercialisation/amap/static/js/contractPayment.js';

	const FIELDS = ['invoicing', 'paymentDates', 'paymentCounts', 'paymentMin', 'walletOnline', 'paymentCheckOrder', 'paymentIban', 'paymentTransferLabel', 'wallet', 'other', 'card'];

	public function testTheScheduleShowsItsDatesCountsAndCheckOrder(): void {

		$this->assertEquals(
			$this->expectFields(['paymentDates', 'paymentCounts', 'paymentMin', 'walletOnline', 'paymentCheckOrder', 'other']),
			$this->getFields(['mode' => 'schedule']),
			'l\'échéancier montre ses dates, ses nombres de règlements, son minimum par échéance, la recharge en ligne et l\'ordre des chèques, sans la carte quand la recharge n\'est pas encaissée en ligne'
		);

	}

	public function testTheWalletShowsTheCardOnlyWhenTheRefillIsCollectedOnline(): void {

		$this->assertEquals(
			$this->expectFields(['walletOnline', 'paymentCheckOrder', 'wallet']),
			$this->getFields(['mode' => 'schedule', 'steps' => [['mode' => 'wallet']]]),
			'passée de l\'échéancier à la cagnotte, la page cache les dates et la carte quand la recharge n\'est pas encaissée en ligne'
		);

		$this->assertEquals(
			$this->expectFields(['walletOnline', 'paymentCheckOrder', 'wallet', 'card']),
			$this->getFields(['mode' => 'wallet', 'walletOnline' => '1']),
			'la cagnotte montre la carte quand la recharge est encaissée en ligne'
		);

	}

	public function testTheSaleOpensTheIbanWithTheTransferAndTheOrderWithTheCheck(): void {

		$this->assertEquals(
			$this->expectFields(['paymentCheckOrder', 'paymentIban', 'paymentTransferLabel', 'other', 'card']),
			$this->getFields(['mode' => 'sale', 'transfer' => TRUE]),
			'la vente à la livraison ouvre l\'IBAN et le libellé quand le virement est coché, et l\'ordre des chèques quand le chèque l\'est'
		);

		$this->assertEquals(
			$this->expectFields(['paymentIban', 'paymentTransferLabel', 'other', 'card']),
			$this->getFields(['mode' => 'sale', 'transfer' => TRUE, 'check' => FALSE]),
			'le virement seul ouvre l\'IBAN et le libellé, sans l\'ordre des chèques'
		);

		$this->assertEquals(
			$this->expectFields(['paymentCheckOrder', 'other', 'card']),
			$this->getFields(['mode' => 'sale']),
			'le chèque seul ouvre l\'ordre des chèques, sans l\'IBAN ni le libellé'
		);

		$this->assertEquals(
			$this->expectFields(['other', 'card']),
			$this->getFields(['mode' => 'sale', 'check' => FALSE]),
			'sans virement ni chèque, la vente à la livraison ne demande ni IBAN, ni libellé, ni ordre des chèques'
		);

	}

	public function testTheInvoiceShowsItsRhythmWithoutDates(): void {

		$this->assertEquals(
			$this->expectFields(['invoicing', 'other', 'card']),
			$this->getFields(['mode' => 'invoice', 'invoicing' => Contract::MONTHLY]),
			'la facture ne montre pas son rythme, ou montre des dates'
		);

		$this->assertEquals(
			$this->expectFields(['invoicing', 'other', 'card']),
			$this->getFields(['mode' => 'invoice', 'invoicing' => Contract::BY_DELIVERY, 'steps' => [['invoicing' => Contract::MONTHLY]]]),
			'un changement de rythme change les champs de la facture'
		);

		$this->assertEquals(
			$this->expectFields(['invoicing', 'other', 'card']),
			$this->getFields(['mode' => 'schedule', 'dates' => ['2027-03-01'], 'steps' => [['mode' => 'invoice']]]),
			'passée de l\'échéancier à la facture, la page montre encore les dates ou cache le rythme'
		);

	}

	public function testACountAboveTheDatesIsHiddenUnlessChecked(): void {

		$this->assertEquals(
			['counts' => [1 => TRUE, 2 => TRUE, 3 => FALSE, 4 => TRUE], 'byCount' => [2 => '01/03/2027 et 01/04/2027']],
			$this->getCounts(['mode' => 'schedule', 'dates' => ['2027-04-01', '2027-03-01'], 'checked' => [2, 4]]),
			'avec deux dates, un nombre de trois est caché, un nombre de quatre coché reste en vue, et le nombre deux donne ses dates dans l\'ordre'
		);

	}

	public function testWithoutDatesOnePaymentStaysOffered(): void {

		$this->assertEquals(
			['counts' => [1 => TRUE, 2 => FALSE, 3 => FALSE, 4 => FALSE], 'byCount' => []],
			$this->getCounts(['mode' => 'schedule']),
			'sans date posée, le règlement en une fois reste proposé'
		);

	}

	public function testThreeDatesAreListedInOrder(): void {

		$this->assertEquals(
			['counts' => [1 => TRUE, 2 => TRUE, 3 => TRUE, 4 => FALSE], 'byCount' => [1 => '01/03/2027', 3 => '01/03/2027, 01/04/2027 et 01/05/2027']],
			$this->getCounts(['mode' => 'schedule', 'dates' => ['2027-05-01', '2027-03-01', '2027-04-01'], 'checked' => [1, 3]]),
			'le nombre un donne sa date, le nombre trois ses trois dates dans l\'ordre'
		);

	}

	public function testUncheckingACountKeepsItUntilTheDatesChange(): void {

		$scene = ['mode' => 'schedule', 'dates' => ['2027-03-01', '2027-04-01'], 'checked' => [2, 4], 'steps' => [['uncheck' => 4]]];

		$this->assertEquals(
			['counts' => [1 => TRUE, 2 => TRUE, 3 => FALSE, 4 => TRUE], 'byCount' => [2 => '01/03/2027 et 01/04/2027']],
			$this->getCounts($scene),
			'le nombre décoché ne glisse pas sous le curseur'
		);

		$scene['steps'][] = ['dates' => ['2027-03-01', '2027-04-01', '2027-05-01']];

		$this->assertEquals(
			['counts' => [1 => TRUE, 2 => TRUE, 3 => TRUE, 4 => FALSE], 'byCount' => [2 => '01/03/2027 et 01/04/2027']],
			$this->getCounts($scene),
			'le nombre décoché est caché au changement des dates qui suit'
		);

	}

	public function testTheAddButtonHidesAtTheLimit(): void {

		$this->assertEquals(
			['add' => FALSE],
			$this->getFields(['mode' => 'schedule', 'dates' => ['2027-03-01', '2027-04-01'], 'limit' => 2], ['add'], []),
			'avec autant de dates que de distributions, le bouton d\'ajout est caché'
		);

		$this->assertEquals(
			['add' => TRUE],
			$this->getFields(['mode' => 'schedule', 'dates' => ['2027-03-01'], 'limit' => 2], ['add'], []),
			'sous le plafond, le bouton d\'ajout reste en vue'
		);

	}

	/**
	 * Le moyen par défaut propose les moyens cochés, la carte cachée comprise, sous l'échéancier
	 * seulement, avec deux moyens au moins. Un moyen choisi puis décoché passe au chèque, sinon au
	 * premier restant.
	 * Moyens de la simulation : 2 le virement, 3 le chèque, 4 la carte, cachée sous l'échéancier sans
	 * recharge par carte.
	 */
	public function testTheMethodDefaultFollowsTheAcceptedMethods(): void {

		$read = fn(array $scene): array => $this->getFields($scene, ['methodsDefault'], ['paymentMethodDefault']);

		$this->assertEquals(
			['paymentMethodDefault' => TRUE, 'methodsDefault' => ['2*', '3', '4']],
			$read(['mode' => 'schedule', 'walletOnline' => '1', 'transfer' => TRUE, 'methodDefault' => 2]),
			'sous l\'échéancier, les trois moyens cochés ne sont pas proposés, le virement choisi'
		);

		$this->assertEquals(
			['paymentMethodDefault' => TRUE, 'methodsDefault' => ['2', '3*']],
			$read(['mode' => 'schedule', 'walletOnline' => '1', 'transfer' => TRUE, 'methodDefault' => 4, 'steps' => [['method' => 4]]]),
			'la carte choisie puis décochée ne passe pas au chèque, mais au premier moyen'
		);

		$this->assertEquals(
			['paymentMethodDefault' => TRUE, 'methodsDefault' => ['2*', '4']],
			$read(['mode' => 'schedule', 'walletOnline' => '1', 'transfer' => TRUE, 'methodDefault' => 3, 'steps' => [['method' => 3]]]),
			'le chèque choisi puis décoché ne passe pas au premier moyen restant'
		);

		$this->assertEquals(
			['paymentMethodDefault' => TRUE, 'methodsDefault' => ['3', '4*']],
			$read(['mode' => 'schedule', 'methodDefault' => 4]),
			'la carte cochée et cachée sous l\'échéancier sort du moyen par défaut, que le pointage accepte pourtant'
		);

		$this->assertEquals(
			['paymentMethodDefault' => FALSE, 'methodsDefault' => ['2*', '3', '4']],
			$read(['mode' => 'sale', 'transfer' => TRUE, 'methodDefault' => 2]),
			'hors échéancier, le moyen par défaut reste en vue'
		);

	}

	/**
	 * Les champs de `FIELDS`, visibles pour ceux de `$visible`, cachés pour les autres.
	 */
	private function expectFields(array $visible): array {
		return array_combine(self::FIELDS, array_map(fn(string $field) => in_array($field, $visible, TRUE), self::FIELDS));
	}

	private function getFields(array $scene, array $more = [], array $fields = self::FIELDS): array {
		$result = $this->runSteps($scene);
		return array_map(fn(string $field) => $result[$field] ?? NULL, array_combine([...$fields, ...$more], [...$fields, ...$more]));
	}

	private function getCounts(array $scene): array {
		$result = $this->runSteps($scene);
		return ['counts' => $result['counts'] ?? NULL, 'byCount' => $result['byCount'] ?? NULL];
	}

	/**
	 * Monte le formulaire, coche le mode `mode` par le gestionnaire de `change`, joue chaque geste de
	 * `steps` de la même façon, puis rend ce que l'écran montre : chaque groupe vu ou caché, les nombres de
	 * règlements vus et la ligne de dates de chaque nombre en vue. Un geste coche un autre mode (`mode`),
	 * décoche un nombre (`uncheck`), remplace les dates (`dates`) ou change le rythme (`invoicing`).
	 */
	private function runSteps(array $scene): array {

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const scene = '.json_encode($scene).';

			const unknown = selector => { throw new Error("sélecteur inconnu de la simulation : " + selector); };

			class Node {

				constructor(properties = {}) {
					const classes = new Set();
					this.classList = {
						toggle: (name, force) => { (force ?? !classes.has(name)) ? classes.add(name) : classes.delete(name); },
						contains: name => classes.has(name)
					};
					this.dataset = properties.dataset ?? {};
					this.value = properties.value ?? "";
					this.checked = properties.checked ?? false;
					this.name = properties.name ?? "";
					this.label = null;
				}

				visible() {
					return this.classList.contains("hide") === false;
				}

				firstParent(selector) {
					switch(selector) {
						case "form" : return form;
						case "label" : return this.label ?? unknown("label");
					}
					return unknown(selector);
				}

			}

			const labelled = properties => {
				const input = new Node(properties);
				input.label = new Node();
				return input;
			};

			const qsaOf = list => (selector, callback) => {
				const nodes = list(selector);
				if(callback) {
					nodes.forEach(callback);
				}
				return nodes;
			};

			const modes = ["wallet", "schedule", "sale", "invoice"].map(value => new Node({name: "paymentMode", value: value, checked: value === scene.mode}));
			const invoicing = new Node({name: "invoicing", value: scene.invoicing ?? "", checked: scene.invoicing !== undefined});

			const methods = [
				labelled({name: "paymentMethods[]", value: "2", checked: scene.transfer ?? false}),
				labelled({name: "paymentMethods[]", value: "3", checked: scene.check ?? true}),
				labelled({name: "paymentMethods[]", value: "4", checked: true})
			];

			const defaults = methods.map(input => labelled({name: "paymentMethodDefault", value: input.value, checked: input.value === String(scene.methodDefault ?? "")}));

			const wrappers = {};
			["invoicing", "paymentDates", "paymentCounts", "paymentMin", "walletOnline", "paymentMethodDefault", "paymentCheckOrder", "paymentIban", "paymentTransferLabel"].forEach(name => { wrappers[name] = new Node(); });

			const wallet = new Node();
			const other = new Node();

			const form = {
				dataset: {transfer: "2", check: "3", card: "4", walletOnline: scene.walletOnline ?? ""},
				qs: selector => {
					if(selector === "[name=\"paymentMode\"]:checked") {
						return modes.find(input => input.checked) ?? null;
					}
					if(selector === "[name=\"invoicing\"]:checked") {
						return invoicing.checked ? invoicing : null;
					}
					const found = selector.match(/^\[name="paymentMethods\[\]"\]\[value="(\d+)"\]$/);
					return found ? (methods.find(input => input.value === found[1]) ?? null) : unknown(selector);
				},
				qsa: qsaOf(selector => {
					const wrapper = selector.match(/^\[data-wrapper="(\w+)"\]$/);
					if(wrapper) {
						return wrappers[wrapper[1]] ? [wrappers[wrapper[1]]] : unknown(selector);
					}
					switch(selector) {
						case "[name=\"paymentMethodDefault\"]" : return defaults;
						case ".amap-contract-payment-wallet" : return [wallet];
						case ".amap-contract-payment-other" : return [other];
					}
					return unknown(selector);
				})
			};

			const counts = [1, 2, 3, 4].map(count => labelled({name: "paymentCounts[]", value: String(count), checked: (scene.checked ?? []).includes(count)}));

			const byCountNodes = [1, 2, 3, 4].map(count => {
				const node = new Node({dataset: {count: String(count)}});
				const dates = {textContent: ""};
				node.qs = selector => (selector === ".amap-contract-payment-count-dates") ? dates : unknown(selector);
				node.dates = dates;
				return node;
			});

			const countsNode = {
				qsa: qsaOf(selector => (selector === "input[name=\"paymentCounts[]\"]") ? counts : unknown(selector)),
				qs: selector => {
					const found = selector.match(/^input\[name="paymentCounts\[\]"\]\[value="(\d+)"\]$/);
					return found ? (counts.find(input => input.value === found[1]) ?? null) : unknown(selector);
				}
			};

			const byCount = {
				dataset: {and: "{list} et {last}"},
				qsa: qsaOf(selector => (selector === "[data-count]") ? byCountNodes : unknown(selector))
			};

			const dateInputs = [];
			const setDates = dates => { dateInputs.splice(0, dateInputs.length, ...dates.map(date => new Node({name: "paymentDates[]", value: date}))); };
			setDates(scene.dates ?? []);

			const add = new Node({dataset: {limit: String(scene.limit ?? 24)}});

			const documentNodes = {
				"#amap-contract-payment-add": add,
				"#amap-contract-payment-counts": countsNode,
				"#amap-contract-payment-by-count": byCount
			};

			const handlers = {};

			const context = vm.createContext({
				document: {delegateEventListener: (type, selector, callback) => { handlers[type + " " + selector] = callback; }},
				qs: selector => (selector in documentNodes) ? documentNodes[selector] : unknown(selector),
				qsa: qsaOf(selector => {
					switch(selector) {
						case ".amap-contract-payment-line" : return dateInputs;
						case ".amap-contract-payment-line input[type=\"date\"]" : return dateInputs;
					}
					return unknown(selector);
				})
			});

			vm.runInContext(fs.readFileSync('.json_encode(self::SCRIPT).', "utf8"), context);

			const change = input => {
				const handler = handlers["change form.amap-contract-payment input, form.amap-contract-payment select"];
				if(handler === undefined) {
					throw new Error("le script ne déclare plus le gestionnaire de change du formulaire du contrat");
				}
				handler({delegateTarget: input});
			};

			const checkMode = value => {
				modes.forEach(input => { input.checked = (input.value === value); });
				change(modes.find(input => input.value === value));
			};

			checkMode(scene.mode);

			(scene.steps ?? []).forEach(step => {
				if(step.mode !== undefined) {
					checkMode(step.mode);
				}
				if(step.uncheck !== undefined) {
					const input = counts.find(input => input.value === String(step.uncheck));
					input.checked = false;
					change(input);
				}
				if(step.dates !== undefined) {
					setDates(step.dates);
					change(dateInputs[0] ?? new Node({name: "paymentDates[]"}));
				}
				if(step.method !== undefined) {
					const input = methods.find(input => input.value === String(step.method));
					input.checked = (input.checked === false);
					change(input);
				}
				if(step.invoicing !== undefined) {
					invoicing.value = step.invoicing;
					invoicing.checked = true;
					change(invoicing);
				}
			});

			const result = {};

			Object.keys(wrappers).forEach(name => { result[name] = wrappers[name].visible(); });

			result.wallet = wallet.visible();
			result.other = other.visible();
			result.card = methods[2].label.visible();
			result.add = add.visible();

			result.methodsDefault = defaults.filter(input => input.label.visible()).map(input => input.value + (input.checked ? "*" : ""));

			result.counts = {};
			counts.forEach(input => { result.counts[input.value] = input.label.visible(); });

			result.byCount = {};
			byCountNodes.filter(node => node.visible()).forEach(node => { result.byCount[node.dataset.count] = node.dates.textContent; });

			process.stdout.write(JSON.stringify(result));
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve le règlement d\'un contrat');

	}

}
?>
