<?php
namespace product;

/**
 * Les prix pro saisis toutes taxes comprises, `Configuration.proPriceInput`.
 *
 * Une structure qui facture la TVA peut saisir ses prix pro TTC. Ils restent enregistrés hors taxes,
 * à 4 décimales : `build()` convertit le prix posté quand le formulaire poste sa base à `including`
 * (`Product::isProPriceInputIncluding()` et ses pendants sur la grille, l'offre et la ligne de vente)
 * et que le réglage l'admet. 3,00 € TTC à 5,5 % s'enregistrent 2,8436 € HT, qui reviennent 3,00 €.
 *
 * Chaque cas construit l'élément sur la liste exacte que la page lui donne (le quick ou la liste du Lib),
 * sans rien écrire en base. Le réglage se pose dans le mémo de `ConfigurationLib::getByStructure()` de
 * la structure 4 du décor, qui facture la TVA, et le mémo est vidé après chaque méthode : la structure
 * relit alors sa ligne.
 *
 * Lancement : dev/test package=product file=ProPriceInputAi
 */
class ProPriceInputAiTest extends \Test {

	public function tearDown(): void {

		foreach([ConfigurationLib::class, \structure\ConfigurationLib::class] as $class) {
			$property = new \ReflectionProperty($class, 'cachedByStructure');
			$configurations = $property->getValue();
			unset($configurations[\structure\FixtureLib::F1]);
			$property->setValue(NULL, $configurations);
		}

		parent::tearDown();

	}

	private function getStructure(string $proPriceInput): \structure\Structure {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		$this->assertTrue($eStructure->notEmpty(), 'la structure '.\structure\FixtureLib::F1.' du décor est absente : sème-la par structure/configure/fixtureAi write=1');
		$this->assertTrue($eStructure->conf()['hasVat'], 'la structure '.\structure\FixtureLib::F1.' du décor ne facture plus la TVA : aucune conversion ne serait admise');

		$eStructure->conf(Configuration::class)['proPriceInput'] = $proPriceInput;

		return $eStructure;

	}

	/**
	 * Un produit vendu aux professionnels à 5,5 %, construit en mémoire : seuls le canal, le taux et la structure
	 * comptent pour ses prix pro.
	 */
	private function getProduct(\structure\Structure $eStructure): Product {

		$vat = array_search(5.5, ProductSetting::getVatRates($eStructure));

		$this->assertTrue($vat !== FALSE, 'le taux de 5,5 % est inconnu du pays de la structure');

		return new Product([
			'id' => 1,
			'structure' => $eStructure,
			'pro' => TRUE,
			'vat' => $vat,
			'variantOf' => new Product(),
			'priceMode' => Product::VARIANT,
			'proPrice' => NULL,
			'proPriceInitial' => NULL,
			'proPriceSteps' => [],
		]);

	}

	private function build(\Element $e, array $properties, array $input): \FailWatch {

		$fw = new \FailWatch();

		$e->build($properties, $input);

		return $fw;

	}

	/** Le quick du prix pro : 3,00 € TTC s'enregistrent 2,8436 € HT, qui se relisent 3,00 €. */
	public function testProductQuickRoundTrips(): void {

		$eProduct = $this->getProduct($this->getStructure(Configuration::INCLUDING));

		$fw = $this->build($eProduct, ['proPriceInput', 'proPrice', 'proPriceDiscount'], ['proPriceInput' => Configuration::INCLUDING, 'proPrice' => '3.00', 'proPriceDiscount' => '']);

		$this->assertTrue($fw->ok(), 'le prix TTC se construit : '.implode(', ', array_keys($fw->get())));
		$this->assertEquals(2.8436, $eProduct['proPrice'], 'enregistré hors taxes à 4 décimales');
		$this->assertEquals(3.0, $eProduct->calcPriceIncludingVat($eProduct['proPrice']), 'relu au centime saisi');

	}

	/**
	 * La première variante, construite avant que la famille naisse : son rattachement est posé et non construit,
	 * et son taux vient du produit, auquel 5,00 € TTC à 5,5 % s'enregistrent 4,7393 € HT.
	 */
	public function testFirstVariantConvertsAtTheProductRate(): void {

		$eProduct = $this->getProduct($this->getStructure(Configuration::INCLUDING));

		$fw = new \FailWatch();

		$eProductVariant = VariantLib::buildFirstVariant($eProduct, [
			'name' => ['new' => 'Pot de 500 g'],
			'profile' => Product::FOOD,
			'pro' => '1',
			'private' => '0',
			'proPriceInput' => Configuration::INCLUDING,
			'proPrice' => '5.00',
			'proPriceDiscount' => '4.50',
		]);

		$this->assertTrue($fw->ok(), 'la variante se construit : '.implode(', ', array_keys($fw->get())));
		$this->assertEquals($eProduct['vat'], $eProductVariant['vat'], 'au taux du produit');
		$this->assertEquals(4.7393, $eProductVariant['proPriceInitial'], 'le prix de base enregistré hors taxes');
		$this->assertEquals(4.2654, $eProductVariant['proPrice'], 'le prix remisé enregistré hors taxes');

	}

	/** Le prix remisé et les paliers convertissent comme le prix. */
	public function testProductDiscountAndStepsConvert(): void {

		$eProduct = $this->getProduct($this->getStructure(Configuration::INCLUDING));

		$fw = $this->build($eProduct, ['proPriceInput', 'proPrice', 'proPriceDiscount', 'proPriceSteps'], [
			'proPriceInput' => Configuration::INCLUDING,
			'proPrice' => '3.00',
			'proPriceDiscount' => '2.50',
			'proPriceSteps' => [['from' => '10', 'price' => '2.00']],
		]);

		$this->assertTrue($fw->ok(), 'les prix TTC se construisent : '.implode(', ', array_keys($fw->get())));
		$this->assertEquals(2.8436, $eProduct['proPriceInitial'], 'le prix de base remisé');
		$this->assertEquals(excluding_from_including(2.5, 5.5, precision: 4), $eProduct['proPrice'], 'le prix remisé');
		$this->assertEquals(excluding_from_including(2.0, 5.5, precision: 4), $eProduct['proPriceSteps'][0]['price'], 'le palier');

	}

	/** Le réglage HT, ou un formulaire qui ne poste pas sa base (l'API), laissent le prix tel quel. */
	public function testExcludingAndApiKeepThePrice(): void {

		$eProduct = $this->getProduct($this->getStructure(Configuration::EXCLUDING));

		$this->build($eProduct, ['proPriceInput', 'proPrice'], ['proPriceInput' => Configuration::INCLUDING, 'proPrice' => '3.00']);
		$this->assertEquals(3.0, $eProduct['proPrice'], 'un onglet ouvert en TTC après le retour au HT n\'est plus converti');

		$eProduct = $this->getProduct($this->getStructure(Configuration::INCLUDING));

		$this->build($eProduct, ['proPriceInput', 'proPrice'], ['proPriceInput' => Configuration::EXCLUDING, 'proPrice' => '3.00']);
		$this->assertEquals(3.0, $eProduct['proPrice'], 'un onglet ouvert en HT avant le passage au TTC reste HT');

		$eProduct = $this->getProduct($this->getStructure(Configuration::INCLUDING));

		$fw = $this->build($eProduct, ['proPrice'], ['proPriceInput' => Configuration::INCLUDING, 'proPrice' => '3.00']);
		$this->assertTrue($fw->ok(), 'sans la base dans la liste, le prix se construit');
		$this->assertEquals(3.0, $eProduct['proPrice'], 'une liste qui ne construit pas la base, comme celle de l\'API, reste HT');

	}

	/** Une base postée hors de l'enum se refuse sur son champ. */
	public function testUnknownInputIsRefused(): void {

		$eProduct = $this->getProduct($this->getStructure(Configuration::INCLUDING));

		$fw = $this->build($eProduct, ['proPriceInput', 'proPrice'], ['proPriceInput' => 'gross', 'proPrice' => '3.00']);

		$this->assertTrue($fw->has('Product::proPriceInput.check'), 'la base inconnue est refusée');
		$this->assertEquals(3.0, $eProduct['proPrice'], 'et le prix n\'est pas converti');

	}

	/** Le réglage ne s'ouvre qu'à une structure qui facture la TVA. */
	public function testSettingNeedsVat(): void {

		$eStructure = $this->getStructure(Configuration::EXCLUDING);

		$this->assertTrue($eStructure->conf(Configuration::class)->acceptUpdateProPriceInput(), 'une structure qui facture la TVA choisit sa base');

		$eStructure->conf()['hasVat'] = FALSE;
		$eStructure->conf(Configuration::class)['proPriceInput'] = Configuration::INCLUDING;

		$this->assertFalse($eStructure->conf(Configuration::class)->acceptUpdateProPriceInput(), 'une structure sans TVA n\'a pas de base à choisir');
		$this->assertFalse($eStructure->conf(Configuration::class)->isProPriceIncluding(), 'un réglage TTC resté en base ne vaut plus sans TVA');

	}

	/** Le prix personnalisé d'un client pro convertit, celui d'un particulier jamais. */
	public function testGridConvertsForProOnly(): void {

		$eStructure = $this->getStructure(Configuration::INCLUDING);

		foreach([\selling\Customer::PRO => 2.8436, \selling\Customer::PRIVATE => 3.0] as $type => $expected) {

			$eGrid = new \selling\Grid([
				'structure' => $eStructure,
				'product' => $this->getProduct($eStructure),
				'customer' => new \selling\Customer(['id' => 1, 'type' => $type]),
				'group' => new \selling\CustomerGroup(),
			]);

			$fw = $this->build($eGrid, ['priceInput', 'price', 'priceDiscount'], ['priceInput' => Configuration::INCLUDING, 'price' => '3.00', 'priceDiscount' => '']);

			$this->assertTrue($fw->ok(), 'le prix personnalisé se construit : '.implode(', ', array_keys($fw->get())));
			$this->assertEquals($expected, $eGrid['price'], 'client '.$type);

		}

	}

	/** Le prix d'un catalogue pro convertit, celui d'un catalogue aux particuliers jamais. */
	public function testOfferConvertsForProOnly(): void {

		$eStructure = $this->getStructure(Configuration::INCLUDING);

		foreach([\catalog\Offer::PRO => 2.8436, \catalog\Offer::PRIVATE => 3.0] as $type => $expected) {

			$eOffer = new \catalog\Offer([
				'structure' => $eStructure,
				'type' => $type,
				'product' => $this->getProduct($eStructure),
				'priceSource' => \catalog\Offer::OFFER,
				'packaging' => NULL,
				'priceSteps' => [],
			]);

			$fw = $this->build($eOffer, ['priceInput', 'price'], ['priceInput' => Configuration::INCLUDING, 'price' => '3.00']);

			$this->assertTrue($fw->ok(), 'le prix de l\'offre se construit : '.implode(', ', array_keys($fw->get())));
			$this->assertEquals($expected, $eOffer['price'], 'catalogue '.$type);

		}

	}

	/**
	 * Une ligne d'une vente pro hors taxes convertit au taux de la ligne et tient son montant, que le serveur
	 * calcule ; une vente sans TVA garde le prix tel quel.
	 */
	public function testItemConvertsAndLocksThePrice(): void {

		$eStructure = $this->getStructure(Configuration::INCLUDING);

		foreach([TRUE => 2.8436, FALSE => 3.0] as $hasVat => $expected) {

			$eItem = new \selling\Item([
				'structure' => $eStructure,
				'sale' => new \selling\Sale(['type' => \selling\Customer::PRO, 'taxes' => \selling\Sale::EXCLUDING, 'hasVat' => (bool)$hasVat, 'preparationStatus' => \selling\Sale::DRAFT]),
				'product' => new Product(),
				'vatRate' => 5.5,
				'number' => 7.0,
				'packaging' => NULL,
				'price' => NULL,
				'unitPriceInitial' => NULL,
				'locked' => \selling\Item::UNIT_PRICE,
			]);

			$fw = $this->build($eItem, ['unitPriceInput', 'unitPrice', 'locked'], ['unitPriceInput' => Configuration::INCLUDING, 'unitPrice' => '3.00']);

			$this->assertTrue($fw->ok(), 'le prix de la ligne se construit : '.implode(', ', array_keys($fw->get())));
			$this->assertEquals($expected, $eItem['unitPrice'], $hasVat ? 'vente avec TVA' : 'vente sans TVA');

			if($hasVat) {
				$this->assertEquals(\selling\Item::PRICE, $eItem['locked'], 'le montant est tenu et se calcule au serveur');
				$this->assertEquals(3.0, $eItem->calcUnitPriceIncludingVat($eItem['unitPrice']), 'relu au centime saisi');
			} else {
				$this->assertEquals(\selling\Item::UNIT_PRICE, $eItem['locked'], 'le cadenas d\'une ligne HT ne bouge pas');
			}

		}

	}

	/**
	 * Le pavé de la page de vente (`/selling/item:doUpdateMerchant`) construit la ligne sur la liste de la caisse :
	 * elle convertit comme le formulaire et tient le montant ; la liste de l'API ne construit pas la base.
	 */
	public function testMerchantConvertsAndApiKeepsThePrice(): void {

		$eStructure = $this->getStructure(Configuration::INCLUDING);

		foreach(['web' => 2.8436, 'api' => 3.0] as $origin => $expected) {

			$eItem = new \selling\Item([
				'structure' => $eStructure,
				'sale' => new \selling\Sale(['type' => \selling\Customer::PRO, 'taxes' => \selling\Sale::EXCLUDING, 'hasVat' => TRUE, 'preparationStatus' => \selling\Sale::DRAFT, 'profile' => \selling\Sale::SALE]),
				'product' => new Product(),
				'nature' => \selling\Item::GOOD,
				'vatRate' => 5.5,
				'unitPriceInitial' => NULL,
			]);

			$fw = new \FailWatch();

			$eItem->buildIndex(\selling\ItemLib::getPropertiesCreateMarketSale(($origin === 'api') ? 'api' : NULL), [
				'unitPriceInput' => [12 => Configuration::INCLUDING],
				'locked' => [12 => \selling\Item::UNIT_PRICE],
				'number' => [12 => '7'],
				'unitPrice' => [12 => '3.00'],
				'unitPriceDiscount' => [12 => ''],
				'unitPriceInitial' => [12 => ''],
				'packaging' => [12 => ''],
			] + (
				// Le pavé désactive le montant qu'il tient et ne le poste pas ; l'API le poste avec son cadenas
				($origin === 'api') ? ['price' => [12 => '21']] : []
			), 12);

			$this->assertTrue($fw->ok(), 'la ligne du pavé se construit : '.implode(', ', array_keys($fw->get())));
			$this->assertEquals($expected, $eItem['unitPrice'], ($origin === 'api') ? 'l\'API' : 'le pavé');

			if($origin === 'web') {
				$this->assertEquals(\selling\Item::PRICE, $eItem['locked'], 'le montant est tenu et se calcule au serveur');
			}

		}

	}

	/**
	 * Un produit sans prix pro le déduit du prix particulier : à 4 décimales en saisie toutes taxes comprises, pour
	 * que le pro retrouve le prix particulier une fois la TVA rajoutée, au centime en saisie hors taxes, comme avant
	 * le réglage, et tel quel sans TVA. 3,00 € TTC à 5,5 % donnent 2,8436 € HT, ou 2,84 €.
	 */
	public function testProPriceComesFromThePrivatePrice(): void {

		foreach([Configuration::INCLUDING => 2.8436, Configuration::EXCLUDING => 2.84] as $proPriceInput => $expected) {

			$eProduct = $this->getProduct($this->getStructure($proPriceInput));
			$eProduct['privatePrice'] = 3.0;

			$this->assertEquals($expected, $eProduct->calcProMagicPrice(TRUE), 'saisie '.$proPriceInput);

			if($proPriceInput === Configuration::INCLUDING) {
				$this->assertEquals(3.0, $eProduct->calcPriceIncludingVat($eProduct->calcProMagicPrice(TRUE)), 'saisie '.$proPriceInput.' : le prix particulier se retrouve');
			}

			$this->assertEquals(3.0, $eProduct->calcProMagicPrice(FALSE), 'saisie '.$proPriceInput.', vente sans TVA : le prix particulier tel quel');

		}

		$eProduct['privatePrice'] = NULL;

		$this->assertEquals(NULL, $eProduct->calcProMagicPrice(TRUE), 'sans prix particulier, rien à déduire');

	}

	/**
	 * Une structure qui saisit ses prix pro hors taxes garde les montants d'avant le réglage, même si le formulaire
	 * poste une base : le prix enregistré est celui saisi, la ligne de vente garde son cadenas et son montant, la
	 * facture ses totaux. Un produit à 3,00 € HT, et 7 kg à 2,50 € HT à 5,5 %, soit 17,50 € HT et 18,46 € TTC.
	 */
	public function testExcludingKeepsTheAmounts(): void {

		$eStructure = $this->getStructure(Configuration::EXCLUDING);

		foreach([Configuration::EXCLUDING, Configuration::INCLUDING] as $proPriceInput) {

			$eProduct = $this->getProduct($eStructure);

			$fw = $this->build($eProduct, ['proPriceInput', 'proPrice', 'proPriceDiscount'], ['proPriceInput' => $proPriceInput, 'proPrice' => '3.00', 'proPriceDiscount' => '']);

			$this->assertTrue($fw->ok(), 'le prix du produit se construit : '.implode(', ', array_keys($fw->get())));
			$this->assertEquals(3.0, $eProduct['proPrice'], 'produit, base postée '.$proPriceInput);

			$eItem = $this->getItem($eStructure, 5.5, 7.0);

			$fw = $this->build($eItem, ['unitPriceInput', 'unitPrice', 'locked'], ['unitPriceInput' => $proPriceInput, 'unitPrice' => '2.50', 'locked' => \selling\Item::UNIT_PRICE]);

			$this->assertTrue($fw->ok(), 'la ligne se construit : '.implode(', ', array_keys($fw->get())));
			$this->assertEquals(2.5, $eItem['unitPrice'], 'ligne, base postée '.$proPriceInput);
			$this->assertEquals(\selling\Item::UNIT_PRICE, $eItem['locked'], 'ligne, base postée '.$proPriceInput.' : le cadenas posté');

		}

		$eItem['locked'] = \selling\Item::PRICE;

		$eInvoice = $this->getInvoice(new \Collection([$eItem]));

		$this->assertEquals(17.5, $eItem['price'], 'le montant de la ligne');
		$this->assertEquals(17.5, $eInvoice['priceExcludingVat'], 'le total hors taxes de la facture');
		$this->assertEquals(18.46, round($eInvoice['priceIncludingVat'], 2), 'le total toutes taxes comprises de la facture');

	}

	/**
	 * Une facture de plusieurs lignes saisies toutes taxes comprises, dont la vente et la facture calculent les totaux
	 * comme le produit. Le hors taxes de chaque ligne est arrondi au centime (`Item::calcPrice()`) avant que la TVA se
	 * calcule sur le total de chaque taux : par taux, le total facturé s'écarte de la somme des prix saisis d'au plus
	 * un demi-centime de hors taxes par ligne et le hors taxes à 4 décimales de chaque unité, rendus toutes taxes
	 * comprises, plus le demi-centime de l'arrondi de la TVA. L'écart grandit donc avec le nombre de lignes : dix
	 * lignes à 3,00 € TTC à 5,5 % sont facturées 29,96 € TTC, et non 30,00 €.
	 */
	public function testInvoiceTotalStaysWithinTheRoundingOfItsLines(): void {

		$eStructure = $this->getStructure(Configuration::INCLUDING);

		// Par ligne : le taux, la quantité et le prix unitaire saisi toutes taxes comprises
		$lines = array_merge(
			array_fill(0, 10, [5.5, 1.0, '3.00']),
			[[5.5, 7.0, '3.00'], [5.5, 2.5, '4.90'], [20.0, 3.0, '1.99'], [20.0, 1.0, '12.35'], [20.0, 0.75, '8.40']]
		);

		$cItem = new \Collection();
		$included = [];

		foreach($lines as [$vatRate, $number, $unitPrice]) {

			$eItem = $this->getItem($eStructure, $vatRate, $number);

			$fw = $this->build($eItem, ['unitPriceInput', 'unitPrice', 'locked'], ['unitPriceInput' => Configuration::INCLUDING, 'unitPrice' => $unitPrice, 'locked' => \selling\Item::UNIT_PRICE]);

			$this->assertTrue($fw->ok(), 'la ligne se construit : '.implode(', ', array_keys($fw->get())));

			$cItem[] = $eItem;

			$included[(string)$vatRate] ??= ['amount' => 0.0, 'lines' => 0, 'quantity' => 0.0];
			$included[(string)$vatRate]['amount'] += (float)$unitPrice * $number;
			$included[(string)$vatRate]['lines']++;
			$included[(string)$vatRate]['quantity'] += $number;

		}

		$eInvoice = $this->getInvoice($cItem);

		$this->assertEquals(2, count($eInvoice['vatByRate']), 'un total par taux');

		$invoiced = 0.0;

		foreach($eInvoice['vatByRate'] as ['vatRate' => $vatRate, 'amount' => $amount, 'vat' => $vat]) {

			['amount' => $amountIncluded, 'lines' => $count, 'quantity' => $quantity] = $included[(string)$vatRate];

			$bound = ($count * 0.005 + $quantity * 0.00005) * (1 + $vatRate / 100) + 0.005;
			$gap = abs(round($amount + $vat - $amountIncluded, 2));

			$this->assertTrue($gap <= $bound, 'à '.$vatRate.' %, l\'écart de '.$gap.' € reste sous '.round($bound, 4).' € pour '.$count.' lignes');
			$this->assertEquals(match((string)$vatRate) {
				'5.5' => 0.03,
				'20' => 0.01,
			}, $gap, 'à '.$vatRate.' %, l\'écart du jeu');

			$invoiced += $amount + $vat;

		}

		$this->assertEquals(round($invoiced, 2), round($eInvoice['priceIncludingVat'], 2), 'le total de la facture est la somme de ses taux');

		$cItemTen = $cItem->find(fn($eItem) => $eItem['vatRate'] === 5.5 and $eItem['number'] === 1.0);

		$this->assertEquals(29.96, round($this->getInvoice($cItemTen)['priceIncludingVat'], 2), 'dix lignes à 3,00 € TTC à 5,5 %');

	}

	/** Une ligne d'une vente pro hors taxes avec TVA, en brouillon, sans prix : ce que le formulaire d'ajout construit. */
	private function getItem(\structure\Structure $eStructure, float $vatRate, float $number): \selling\Item {

		return new \selling\Item([
			'structure' => $eStructure,
			'sale' => new \selling\Sale(['type' => \selling\Customer::PRO, 'taxes' => \selling\Sale::EXCLUDING, 'hasVat' => TRUE, 'preparationStatus' => \selling\Sale::DRAFT, 'profile' => \selling\Sale::SALE, 'structure' => $eStructure, 'discountPercentCalculated' => 0.0]),
			'product' => new Product(),
			'nature' => \selling\Item::GOOD,
			'discountable' => TRUE,
			'vatRate' => $vatRate,
			'number' => $number,
			'packaging' => NULL,
			'price' => NULL,
			'unitPriceInitial' => NULL,
			'locked' => \selling\Item::UNIT_PRICE,
		]);

	}

	/**
	 * Les lignes construites, tarifées comme `ItemLib` les enregistre, totalisées par `SaleLib::fillTotals()` sur une
	 * vente, puis par `InvoiceLib::fillFinalForCreate()` sur une facture, sans rien écrire. La vente porte un id
	 * qu'aucune vente n'a : la facture y cherche des liens de paiement à retirer, et n'en trouve aucun. Elle ne
	 * porte pas d'abonnement, que la facture lit pour choisir son calcul, comme toute vente chargée par `SaleLib`.
	 */
	private function getInvoice(\Collection $cItem): \selling\Invoice {

		$eSale = $cItem->first()['sale'];

		foreach($cItem as $eItem) {
			$eItem['sale'] = $eSale;
			\selling\ItemLib::preparePricing($eItem);
			\selling\ItemLib::recalculateNetPricing($eItem);
		}

		$eSale->merge([
			'id' => PHP_INT_MAX,
			'organic' => FALSE,
			'conversion' => FALSE,
			'nature' => \selling\Sale::GOOD,
			'pass' => new \pass\Pass(),
			'cItem' => $cItem,
		]);

		\selling\SaleLib::fillTotals($eSale, $cItem);

		$eInvoice = new \selling\Invoice([
			'structure' => $eSale['structure'],
			'customer' => new \selling\Customer(['type' => $eSale['type']]),
			'deposits' => [],
			'paymentDepositAmount' => NULL,
			'nature' => NULL,
			'organic' => FALSE,
			'conversion' => FALSE,
			'date' => '2026-10-28',
		]);

		\selling\InvoiceLib::fillFinalForCreate($eInvoice, new \Collection([$eSale]));

		return $eInvoice;

	}

}
?>
