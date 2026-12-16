<?php
namespace selling;

/**
 * Le pavé d'un article sur la page d'une vente (`KeypadUi`), par ce que ses scripts et ses actions lisent : la feuille
 * de la saisie rapide poste vers `doUpdateMerchant` des champs indexés par l'article, que `ItemLib::checkNewItems()`
 * relit, et le panneau « Modifier un article » poste ses cases sans index vers `doUpdate`. L'apparence des deux
 * fenêtres, et l'absence de corbeille, sont éprouvées dans Chrome.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=ItemKeypad
 */
class ItemKeypadTest extends StallFixtureTest {

	/** La liste des articles d'une vente, telle que sa page la rend, lue par XPath. */
	private function renderList(Sale $eSale): \DOMXPath {

		$eSale = SaleLib::getById($eSale['id']);

		$cItem = ItemLib::getBySale($eSale, withIngredients: TRUE);
		GridLib::applyPriceStepsByCustomer($cItem, $eSale['customer'], $eSale['type']);

		return $this->parse(new ItemUi()->getBySale($eSale, $cItem), '');

	}

	/** Le panneau « Modifier un article », préparé comme `item.p.php` le prépare, lu par XPath. */
	private function renderUpdate(Item $eItem, ?string $locked = NULL, array $values = []): \DOMXPath {

		$eItem = ItemLib::getById($eItem['id'], Item::getSelection());

		if($locked !== NULL) {
			$eItem['locked'] = $locked;
		}

		$eItem->merge($values);

		GridLib::applyPriceStepsByCustomer(new \Collection([$eItem]), CustomerLib::getById($eItem['sale']['customer']), $eItem['sale']['type']);

		return $this->parse(new ItemUi()->update($eItem)->body, '');

	}

	/** Les champs d'un formulaire, tels que le navigateur les posterait. */
	private function getPost(\DOMXPath $xpath, \DOMElement $form): array {

		$pairs = [];

		foreach($xpath->query('.//input[@name]', $form) as $input) {
			$pairs[] = rawurlencode($input->getAttribute('name')).'='.rawurlencode($input->getAttribute('value'));
		}

		parse_str(implode('&', $pairs), $post);

		return $post;

	}

	private function createSaleWithItem(Customer $eCustomer): Item {

		$eSale = $this->createSaleDraft($eCustomer);

		return $this->createItem($eSale, $this->getProduct(), number: 2.0, unitPrice: 3.0)->first();

	}

	/** La feuille de chaque article poste vers `doUpdateMerchant` des champs indexés par l'article. */
	public function testSheet(): void {

		foreach(['particulier' => $this->getCustomerOther(), 'professionnel' => $this->getCustomerPro()] as $case => $eCustomer) {

			$eItem = $this->createSaleWithItem($eCustomer);
			$id = $eItem['id'];

			$xpath = $this->renderList($eItem['sale']);

			$sheet = '//*[@id="item-keypad-'.$id.'"]';
			$form = $xpath->query($sheet.'//form[@data-ajax-form="/selling/item:doUpdateMerchant"]')->item(0);

			$this->assertTrue($form !== NULL, $case.' : la feuille poste vers doUpdateMerchant');

			if($form === NULL) {
				continue;
			}

			$post = $this->getPost($xpath, $form);

			$this->assertEquals('standalone', $post['type'][$id] ?? NULL, $case.' : la ligne se relit comme un article de la vente');
			$this->assertTrue(isset($post['locked'][$id]), $case.' : le verrou est indexé par l\'article, que checkNewItems() parcourt');

			foreach(['number', 'unitPrice', 'unitPriceDiscount', 'price'] as $property) {
				$this->assertTrue(isset($post[$property][$id]), $case.' : '.$property.' est indexé par l\'article');
			}

			$this->assertEquals($eCustomer['type'] === Customer::PRO, isset($post['packaging'][$id]), $case.' : le colisage suit le type de vente');

			$this->assertTrue($xpath->query('//a[@data-item="'.$id.'"][@onclick="SellingItemKeypad.open(this)"]')->length > 0, $case.' : une cellule de la ligne ouvre sa feuille');

		}

	}

	/** Les champs de la feuille, postés tels quels avec une quantité changée, écrivent l'article. */
	public function testSheetPost(): void {

		foreach(['particulier' => $this->getCustomerOther(), 'professionnel' => $this->getCustomerPro()] as $case => $eCustomer) {

			$eItem = $this->createSaleWithItem($eCustomer);
			$id = $eItem['id'];

			$xpath = $this->renderList($eItem['sale']);
			$form = $xpath->query('//*[@id="item-keypad-'.$id.'"]//form')->item(0);

			$this->assertTrue($form !== NULL, $case.' : la feuille porte son formulaire');

			if($form === NULL) {
				continue;
			}

			$post = $this->getPost($xpath, $form);

			$post['number'][$id] = '5';
			$post['price'][$id] = '';

			// La coche de préparation, posée comme doUpdatePrepared la pose : build() n'aurait rien à vérifier sur un booléen
			Item::model()->update($eItem, ['prepared' => TRUE]);

			$eSale = SaleLib::getById($eItem['sale']['id']);

			$fw = new \FailWatch();
			$cItemSale = ItemLib::checkNewItems($eSale, $post)->validate('assertWrite');
			$this->assertTrue($fw->ok(), $case.' : '.json_encode($fw->get()));

			ItemLib::updateSaleCollection($eSale, $cItemSale);

			$eItemSaved = ItemLib::getBySale($eSale)->find(fn(Item $e) => $e['product']->is($this->getProduct()))->first();

			$this->assertEquals(5.0, (float)$eItemSaved['number'], $case.' : la quantité postée est écrite');
			$this->assertEquals(3.0, (float)$eItemSaved['unitPrice'], $case.' : le prix unitaire posté reste');
			$this->assertEquals(15.0, (float)$eItemSaved['price'], $case.' : le montant verrouillé est recalculé');
			$this->assertTrue($eItemSaved['prepared'], $case.' : un article préparé le reste quand sa quantité change');

		}

	}

	/** Le panneau poste ses cases sans index vers `doUpdate`. */
	public function testPanel(): void {

		foreach(['particulier' => $this->getCustomerOther(), 'professionnel' => $this->getCustomerPro()] as $case => $eCustomer) {

			$eItem = $this->createSaleWithItem($eCustomer);

			$xpath = $this->renderUpdate($eItem);
			$form = $xpath->query('//form[@data-ajax-form="/selling/item:doUpdate"]')->item(0);

			$this->assertTrue($form !== NULL, $case.' : le panneau poste vers doUpdate');

			if($form === NULL) {
				continue;
			}

			$this->assertEquals('SellingKeypad.init(this)', $form->getAttribute('onrender'), $case.' : les cases se branchent au rendu');

			$post = $this->getPost($xpath, $form);

			foreach(['number', 'unitPrice', 'unitPriceDiscount', 'price', 'locked'] as $property) {
				$this->assertTrue(isset($post[$property]) and is_array($post[$property]) === FALSE, $case.' : '.$property.' est posté sans index');
			}

			$this->assertEquals($eCustomer['type'] === Customer::PRO, isset($post['packaging']), $case.' : le colisage suit le type de vente');

		}

	}

	/**
	 * Chaque case verrouillée porte la classe `disabled`, que lisent `Item.lock()` et le pavé (`SellingKeypad.refreshLock()`)
	 * pour ne pas la réécrire. Le prix unitaire la perdait, ses attributs remplaçant ceux du verrou.
	 */
	public function testPanelLocked(): void {

		$eItem = $this->createSaleWithItem($this->getCustomerOther());

		foreach([Item::NUMBER => 'number', Item::UNIT_PRICE => 'unitPrice', Item::PRICE => 'price'] as $locked => $property) {

			$xpath = $this->renderUpdate($eItem, $locked);

			foreach(['number', 'unitPrice', 'price'] as $field) {

				$input = $xpath->query('//input[@name="'.$field.'"]')->item(0);
				$classes = explode(' ', $input?->getAttribute('class') ?? '');

				$this->assertEquals($field === $property, in_array('disabled', $classes), $locked.' : '.$field.' est verrouillé seulement sous son propre cadenas');

			}

		}

	}

	/**
	 * Deux cases vides parmi la quantité, le prix unitaire et le montant, et aucune n'est verrouillée, à l'ouverture comme
	 * en cours de saisie : la case calculée vidée faute d'opérande ouvre les trois cadenas. Deux cases de nouveau remplies,
	 * la troisième prend le verrou et se calcule (`Item.relock()`, dans item.js : la règle ne vit que dans le navigateur, le
	 * serveur enregistre les trois cases postées). Le cadenas ouvert verrouille sa case et rend le focus au
	 * premier champ libre ; le cadenas fermé de la quantité ou du prix unitaire passe le verrou au montant, celui du montant
	 * au prix unitaire, et donne le focus au champ qu'il ouvre (`Item.lock()`). Le prix unitaire verrouillé perd son prix remisé, et le bouton qui le rouvre
	 * attend qu'il se déverrouille (`Item.setLock()`).
	 */
	public function testLockKeepsCalculated(): void {

		// [verrou, vendu, prix unitaire, montant, gestes] => [vendu, prix unitaire, montant, verrou du champ caché, cadenas
		// fermé, champ au focus, prix remisé, bouton de la remise indisponible], et en dernier le prix remisé déjà saisi. Un
		// verrou NULL ouvre la ligne sans cadenas fermé, le champ caché portant le montant.
		$cases = [
			'montant calculé, vendu vidé' => ['price', '5', '1.50', '7.5', [['type', 'number', '']], ['', '1.50', '', 'price', '', NULL, '', FALSE]],
			'montant calculé, vendu revenu' => ['price', '5', '1.50', '7.5', [['type', 'number', ''], ['type', 'number', '2']], ['2', '1.50', '3', 'price', 'price', NULL, '', FALSE]],
			'prix unitaire calculé, vendu vidé' => ['unit-price', '5', '1.5', '7.5', [['type', 'number', '']], ['', '', '7.5', 'unit-price', '', NULL, '', FALSE]],
			'prix unitaire calculé, vendu revenu' => ['unit-price', '5', '1.5', '7.5', [['type', 'number', ''], ['type', 'number', '3']], ['3', '2.5', '7.5', 'unit-price', 'unit-price', NULL, '', TRUE]],
			'montant calculé, prix unitaire vidé' => ['price', '5', '1.50', '7.5', [['type', 'unitPrice', '']], ['5', '', '', 'price', '', NULL, '', FALSE]],
			'montant calculé, prix unitaire retapé' => ['price', '5', '1.50', '7.5', [['type', 'unitPrice', ''], ['type', 'unitPrice', '2']], ['5', '2', '10', 'price', 'price', NULL, '', FALSE]],
			'vendu vidé, montant tapé' => ['price', '5', '1.50', '7.5', [['type', 'number', ''], ['type', 'price', '30']], ['20', '1.50', '30', 'number', 'number', NULL, '', FALSE]],
			'vendu et prix unitaire vidés' => ['price', '5', '1.50', '7.5', [['type', 'number', ''], ['type', 'unitPrice', '']], ['', '', '', 'price', '', NULL, '', FALSE]],
			'ouverte sans deux cases, vendu tapé' => [NULL, '', '9', '', [['type', 'number', '2']], ['2', '9', '18', 'price', 'price', NULL, '', FALSE]],
			'ouverte sans deux cases, montant tapé' => [NULL, '', '9', '', [['type', 'price', '27']], ['3', '9', '27', 'number', 'number', NULL, '', FALSE]],
			'ouverte vide, une seule case tapée' => [NULL, '', '', '', [['type', 'number', '2']], ['2', '', '', 'price', '', NULL, '', FALSE]],
			'ouverte sans deux cases, cadenas ouvert du prix unitaire' => [NULL, '', '9', '', [['lock', 'unit-price']], ['', '9', '', 'price', '', NULL, '', FALSE]],
			'deux cases vides, cadenas ouvert du prix unitaire, prix remisé saisi' => [NULL, '', '9', '', [['lock', 'unit-price']], ['', '9', '', 'price', '', NULL, '1.20', FALSE], '1.20'],
			'cadenas ouvert du prix unitaire' => ['price', '5', '1.50', '7.5', [['lock', 'unit-price']], ['5', '1.5', '7.5', 'unit-price', 'unit-price', 'number', '', TRUE]],
			'cadenas ouvert de la quantité' => ['price', '5', '1.50', '7.5', [['lock', 'number']], ['5', '1.50', '7.5', 'number', 'number', 'unitPrice', '', FALSE]],
			'cadenas fermé de la quantité' => ['number', '5', '1.50', '7.5', [['lock', 'number']], ['5', '1.50', '7.5', 'price', 'price', 'number', '', FALSE]],
			'cadenas fermé du prix unitaire' => ['unit-price', '5', '1.50', '7.5', [['lock', 'unit-price']], ['5', '1.50', '7.5', 'price', 'price', 'unitPrice', '', FALSE]],
			'cadenas fermé du montant' => ['price', '5', '1.50', '7.5', [['lock', 'price']], ['5', '1.5', '7.5', 'unit-price', 'unit-price', 'price', '', TRUE]],
			'cadenas ouvert du prix unitaire, prix remisé saisi' => ['price', '5', '1.50', '7.5', [['lock', 'unit-price']], ['5', '1.5', '7.5', 'unit-price', 'unit-price', 'number', '', TRUE], '1.20'],
		];

		$source = file_get_contents(LIME_DIRECTORY.'/commercialisation/selling/static/js/item.js');
		$start = strpos($source, "\nclass Item {");
		$end = ($start === FALSE) ? FALSE : strpos($source, "\n}\n", $start);

		if($this->assertDecorPresent($start !== FALSE and $end !== FALSE, 'item.js déclare la classe Item') === FALSE) {
			return;
		}

		// Une ligne d'article réduite à ce que lit le calcul : les trois cases, leurs cadenas, le verrou et la remise
		$script = 'const qs = () => null; class PriceInitial { static getContainer() { return null; } static hide() { PriceInitial.hidden(); } }'.substr($source, $start, $end - $start + 2).'
			const play = ([locked, number, unitPrice, price, gestures, discount]) => {

				const classes = names => {
					const list = new Set(names);
					return {has: name => list.has(name), contains: name => list.has(name), add: name => list.add(name), remove: name => list.delete(name), toggle: (name, on) => on ? list.add(name) : list.delete(name)};
				};

				let focused = null;

				const wrapper = {dataset: {}, fields: {}, anchors: []};
				const values = {number, unitPrice, unitPriceDiscount: discount, price, locked: locked ?? "price"};

				for(const name of Object.keys(values)) {
					wrapper.fields[name] = {name: name, value: values[name], dataset: {}, classList: classes([]), firstParent: () => wrapper, focus: function() { focused = this.name; }};
				}

				for(const [property, name] of [["number", "number"], ["unit-price", "unitPrice"], ["price", "price"]]) {
					const anchor = {name: "", dataset: {locked: property}, classList: classes(property === locked ? ["item-write-locked"] : []), nextElementSibling: wrapper.fields[name], firstParent: () => wrapper};
					anchor.matches = selector => selector === "a.item-write-locked" && anchor.classList.has("item-write-locked");
					wrapper.fields[name].previousElementSibling = anchor;
					if(property === locked) {
						wrapper.fields[name].classList.add("disabled");
					}
					wrapper.anchors.push(anchor);
				}

				// Le bouton de la remise, que sa croix referme en vidant le prix remisé (`PriceInitial.hide()`)
				const link = {dataset: {visible: (discount === "") ? "0" : "1", priceDiscountReference: "1"}, hasAttribute: () => false, classList: classes(locked === "unit-price" ? ["disabled"] : [])};
				PriceInitial.hidden = () => {
					link.dataset.visible = "0";
					wrapper.fields.unitPriceDiscount.value = "";
				};

				const byName = selector => {
					const name = selector.match(/name\^?="([a-zA-Z]+)/)[1];
					return wrapper.fields[name] ?? null;
				};

				wrapper.qs = selector => {
					if(selector === "a[data-locked]") {
						return wrapper.anchors[0];
					}
					if(selector === "a[data-locked].item-write-locked") {
						return wrapper.anchors.find(anchor => anchor.classList.has("item-write-locked")) ?? null;
					}
					if(selector === "a[data-locked]:not(.item-write-locked)") {
						return wrapper.anchors.find(anchor => anchor.classList.has("item-write-locked") === false) ?? null;
					}
					if(selector === "[data-price-discount=\"link\"]") {
						return link;
					}
					return byName(selector);
				};

				wrapper.qsa = (selector, callback) => {
					const match = selector.match(/data-locked="([a-z-]+)"/);
					wrapper.anchors.filter(anchor => match === null || anchor.dataset.locked === match[1]).forEach(callback);
				};

				for(const [gesture, target, value] of gestures) {
					if(gesture === "lock") {
						Item.lock(wrapper.anchors.find(anchor => anchor.dataset.locked === target));
					} else {
						wrapper.fields[target].value = value;
						Item.recalculateLock(wrapper.fields[target]);
					}
				}

				return [String(wrapper.fields.number.value), String(wrapper.fields.unitPrice.value), String(wrapper.fields.price.value), wrapper.fields.locked.value, wrapper.anchors.filter(anchor => anchor.classList.has("item-write-locked")).map(anchor => anchor.dataset.locked).join(","), focused, String(wrapper.fields.unitPriceDiscount.value), link.classList.has("disabled")];

			};
			process.stdout.write(JSON.stringify('.json_encode(array_values(array_map(fn(array $case) => [...array_slice($case, 0, 5), $case[6] ?? ''], $cases))).'.map(play)));
		';

		$results = \scene\NodeTest::run($this, $script, 'ce test éprouve le calcul des cases d\'un article');

		if($this->assertTrue(count($results) === count($cases), 'node rend un résultat par cas') === FALSE) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][5], $results[$position], $case);
		}

	}

}
?>
