<?php
namespace selling;

/**
 * Ce qu'un article vendu et une ligne de facture électronique donnent à leurs comptes à l'export
 * (`Item::getAccountShares()`, `\invoicing\Line::getAccountShares()`), et la question que posent les listes des comptes
 * manquants (`hasAccountNumber()`).
 *
 * Un article ordinaire s'écrit en entier au compte de `Item::getAccountNumber()`, avec le montant que l'appelant lui
 * donne et son signe : un hors taxes, le toutes taxes comprises d'un achat sans TVA récupérable, le négatif d'un avoir.
 * Chaque article du décor se tient sur une marche de la cascade du compte : le sien, celui de son produit, celui de la
 * tête de famille d'une variante, celui que la configuration donne au profil, le compte particulier sur lequel retombe
 * un professionnel, aucun, et le 70 du livre des recettes pour un article sans produit. Une ligne de facture
 * électronique prend son compte, sinon celui de l'article qu'elle recouvre, sinon aucun.
 *
 * Les comptes attendus sont écrits à la main, d'après la cascade de `getAccountNumber()`. Articles et lignes sont en
 * mémoire, sur F1 connectée ; la configuration des profils y est posée en mémoire et oubliée en `tearDown()`.
 *
 * Lancement : dev/test package=selling file=ItemAccountShares
 */
class ItemAccountSharesTest extends \preaccounting\FecFixtureTest {

	/** Les montants que l'appelant peut donner : positif, négatif d'un avoir, nul. */
	private const AMOUNTS = [12.34, -5.5, 0.0];

	/** L'assujettissement de la structure avant le cas, que la transaction ne rend pas à sa mémoire. */
	private bool $hasVat;

	public function setUp(): void {

		parent::setUp();

		$this->hasVat = \structure\Structure::getConnected()->conf()['hasVat'];

		\account\ConfigurationLib::forgetAll();

		\structure\Structure::getConnected()->conf(\account\Configuration::class)['profileAccountNumber'] = [
			\product\Product::getAccountingProfile(\product\Product::PLANT) => ['proAccountNumber' => '70111', 'privateAccountNumber' => '70112'],
			\product\Product::getAccountingProfile(\product\Product::SERVICE) => ['privateAccountNumber' => '706'],
		];

	}

	public function tearDown(): void {

		parent::tearDown();

		\structure\Structure::getConnected()->conf()['hasVat'] = $this->hasVat;
		\account\ConfigurationLib::forgetAll();

	}

	/**
	 * Une vente de 12,00 € TTC, à 5,5 % quand la structure est assujettie, son article au 707. À l'export, en comptabilité, le produit va au 707 ; au livre
	 * des recettes, au 70, sans lire le compte de l'article (`RatioTransactionLib::getAccountFromItem()`). Hors taxes
	 * assujettie : 12,00 / 1,055 = 11,37.
	 */
	public function testExportEachRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$label = $accountingMode.' '.($hasVat ? 'assujettie' : 'non assujettie');

			$eSale = $this->createSaleWithItems([[12.00, $hasVat ? 5.5 : 0.0]], ['hasVat' => $hasVat]);

			$products = array_filter($this->aggregateFec($this->generateSale($this->getSaleForFec($eSale['id']))), fn(string $accountLabel) => str_starts_with($accountLabel, '7'), ARRAY_FILTER_USE_KEY);

			$expected = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => '70700000',
				\financialYear\FinancialYear::CASH_RECEIPTS => '70000000',
			};

			$this->assertEquals([$expected => $hasVat ? -11.37 : -12.00], $products, $label.' : le produit de la vente');

		});

	}

	public function testItemAlone(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		foreach([
			['le compte de l\'article', ['accountNumber' => '7071'], '7071'],
			['le compte particulier du produit', ['product' => $this->getProduct(['privateAccountNumber' => '7012'])], '7012'],
			['le compte pro du produit', ['type' => Item::PRO, 'product' => $this->getProduct(['proAccountNumber' => '7013', 'privateAccountNumber' => '7012'])], '7013'],
			['la tête de famille d\'une variante', ['product' => $this->getProduct(['variantOf' => $this->getProduct(['privateAccountNumber' => '7014'])])], '7014'],
			['le profil', ['product' => $this->getProduct()], '70112'],
			['le profil, en pro', ['type' => Item::PRO, 'product' => $this->getProduct()], '70111'],
			['le compte particulier du produit, en pro', ['type' => Item::PRO, 'product' => $this->getProduct(['privateAccountNumber' => '7012'], \product\Product::SERVICE)], '7012'],
			['le compte particulier du profil, en pro', ['type' => Item::PRO, 'product' => $this->getProduct([], \product\Product::SERVICE)], '706'],
			['aucun compte', ['product' => $this->getProduct([], \product\Product::OTHER)], NULL],
			['sans produit', [], NULL],
		] as [$label, $properties, $accountNumber]) {

			$eItem = $this->getItem($properties);

			foreach(self::AMOUNTS as $amount) {
				$this->assertEquals([[$accountNumber, $amount]], $eItem->getAccountShares($amount), $label.', '.$amount.' : l\'article seul');
			}

			$this->assertEquals($eItem->getAccountNumber(), $accountNumber, $label.' : le compte de getAccountNumber()');
			$this->assertEquals($accountNumber !== NULL, $eItem->hasAccountNumber(), $label.' : hasAccountNumber()');

		}

	}

	/** Une vente a tous ses comptes quand chaque article en a un (`Sale::hasAllAccounts()`). */
	public function testSaleAllAccounts(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eItemWith = $this->getItem(['accountNumber' => '7071']);
		$eItemWithout = $this->getItem(['product' => $this->getProduct([], \product\Product::OTHER)]);

		$this->assertTrue(new Sale(['cItem' => new \Collection([$eItemWith])])->hasAllAccounts(), 'chaque article a son compte');
		$this->assertFalse(new Sale(['cItem' => new \Collection([$eItemWith, $eItemWithout])])->hasAllAccounts(), 'un article sans compte');

	}

	/**
	 * Les articles qui attendent un compte, sur l'écran d'import des ventes
	 * (`ResumeLib::getMissingAccounts()`) : l'article sans compte y a son rang, son voisin au 707 non. Chacun
	 * porte un nom à lui, l'écran regroupant les articles du mois par nom.
	 */
	public function testMissingAccountsSale(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eItemWith, $eItemWithout, $eSale] = $this->createSaleWithOneItemWithoutAccount();

		// À l'engagement, la vente livrée un mois échu entre à l'écran de son mois sans attendre son règlement
		$from = substr($this->getFinancialYear()['startDate'], 0, 7).'-01';
		Sale::model()->update($eSale, ['deliveredAt' => $this->getFinancialYear()['startDate']]);

		$cItemMissing = \preaccounting\ResumeLib::getMissingAccounts($this->getStructureAccounting(), 'sale', $from, date('Y-m-t', strtotime($from)), \invoicing\Invoicing::OUT);
		$ids = $cItemMissing->getIds();

		$this->assertTrue(in_array($eItemWithout['id'], $ids), 'l\'article sans compte attend son compte');
		$this->assertFalse(in_array($eItemWith['id'], $ids), 'l\'article au 707 n\'attend rien');

	}

	/**
	 * La ligne du cahier de caisse d'une vente nomme les articles sans compte qui la retiennent
	 * (`FecCashLib::getMissingByCash()`), et eux seuls.
	 */
	public function testCashMissingItems(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[, $eItemWithout, $eSale] = $this->createSaleWithOneItemWithoutAccount();

		$ePayment = \payment\PaymentLib::getById($eSale['cPayment']->first()['id']);
		$eCash = $this->getCashForFec($this->createCashSelling($eSale, $ePayment, 30.00, 5.5)['id']);

		$fecCashLib = new \preaccounting\FecCashLib(
			$this->getAccounts(),
			eStructure: $this->eStructure,
			search: $this->getSearch(),
			cCash: new \Collection([$eCash]),
		);

		$fecCashLib->generate();

		$missing = $fecCashLib->getMissingByCash()[$eCash['id']] ?? ['reasons' => [], 'cItem' => new \Collection()];

		$this->assertEquals([$eItemWithout['id']], $missing['cItem']->getIds(), 'seul l\'article sans compte retient la ligne');

	}

	/** Au livre des recettes, l'article sans produit prend le 70 de l'exercice. */
	public function testItemCashReceipts(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);

		$eItem = $this->getItem();

		$this->assertEquals([['70', 12.34]], $eItem->getAccountShares(12.34), 'sans produit, au livre des recettes');
		$this->assertTrue($eItem->hasAccountNumber(), 'le 70 est un compte');

	}

	public function testLine(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eItemProduct = $this->getItem(['product' => $this->getProduct(['privateAccountNumber' => '7012'])]);
		$eItemWithout = $this->getItem(['product' => $this->getProduct([], \product\Product::OTHER)]);

		$eInvoicingFinal = new \invoicing\Invoicing(['invoice' => new Invoice(['id' => 1]), 'profile' => \invoicing\Invoicing::FINAL]);
		$eInvoicingDeposit = new \invoicing\Invoicing(['invoice' => new Invoice(['id' => 1]), 'profile' => \invoicing\Invoicing::DEPOSIT]);
		$eInvoicingExternal = new \invoicing\Invoicing(['invoice' => new Invoice(), 'profile' => \invoicing\Invoicing::FINAL]);

		foreach([
			['le compte de la ligne avant celui de l\'article', ['accountNumber' => '606', 'invoicing' => $eInvoicingFinal, 'item' => $eItemProduct], '606'],
			['le compte de l\'article recouvert', ['accountNumber' => NULL, 'invoicing' => $eInvoicingFinal, 'item' => $eItemProduct], '7012'],
			['un compte vide passe à l\'article', ['accountNumber' => '', 'invoicing' => $eInvoicingFinal, 'item' => $eItemProduct], '7012'],
			['un article sans compte', ['accountNumber' => NULL, 'invoicing' => $eInvoicingFinal, 'item' => $eItemWithout], NULL],
			['un acompte ne recouvre aucun article', ['accountNumber' => NULL, 'invoicing' => $eInvoicingDeposit, 'item' => $eItemProduct], NULL],
			['une facture reçue d\'un autre logiciel', ['accountNumber' => NULL, 'invoicing' => $eInvoicingExternal], NULL],
		] as [$label, $properties, $accountNumber]) {

			$eLine = new \invoicing\Line($properties + ['identifier' => '1']);

			foreach(self::AMOUNTS as $amount) {
				$this->assertEquals([[$accountNumber, $amount]], $eLine->getAccountShares($amount), $label.', '.$amount.' : la ligne seule');
			}

			$this->assertEquals($eLine->getAccountNumber(), $accountNumber, $label.' : le compte de getAccountNumber()');
			$this->assertEquals($accountNumber !== NULL, $eLine->hasAccountNumber(), $label.' : hasAccountNumber()');

		}

	}

	/**
	 * Une vente réglée de 30,00 € à 5,5 % : un article au 707 et un article sans compte, chacun sous un nom à lui.
	 * @return array{0: Item, 1: Item, 2: Sale} l'article au 707, l'article sans compte, la vente
	 */
	private function createSaleWithOneItemWithoutAccount(): array {

		$eSale = $this->createSaleWithItems([[10.00, 5.5], [20.00, 5.5]]);

		$cItem = Item::model()
			->select(Item::getSelection())
			->whereSale($eSale)
			->sort('id')
			->getCollection();

		$eItemWith = $cItem->first();
		$eItemWithout = $cItem->last();

		$eItemWith['name'] = 'Article au 707 '.$eItemWith['id'];
		ItemLib::update($eItemWith, ['name']);

		$eItemWithout['name'] = 'Article sans compte '.$eItemWithout['id'];
		$eItemWithout['accountNumber'] = NULL;
		ItemLib::update($eItemWithout, ['name', 'accountNumber']);

		return [$eItemWith, $eItemWithout, $eSale];

	}

	private function setHasVat(bool $hasVat): void {

		// Sans build() : le décor écrit l'assujettissement d'emblée, sans date d'effet ni historique à remplacer
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	/** Un produit en mémoire, sans compte sauf ceux que le cas pose. */
	private function getProduct(array $properties = [], string $profile = \product\Product::PLANT): \product\Product {

		return new \product\Product($properties + [
			'profile' => $profile,
			'variantOf' => new \product\Product(),
			'proAccountNumber' => NULL,
			'privateAccountNumber' => NULL,
		]);

	}

	/** Un article particulier en mémoire, livré dans l'exercice du jour de F1. */
	private function getItem(array $properties = []): Item {

		return new Item($properties + [
			'structure' => \structure\Structure::getConnected(),
			'type' => Item::PRIVATE,
			'accountNumber' => NULL,
			'product' => new \product\Product(),
			'deliveredAt' => \Clock::date(),
		]);

	}

}
?>
