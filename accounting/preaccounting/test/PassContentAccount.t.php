<?php
namespace preaccounting;

/**
 * Le compte de chaque produit du contenu d'un abonnement à l'export : l'article de la souscription, une ligne par taux
 * au produit de l'offre, se répartit entre les produits de son taux au prorata du hors taxes que la facture finale leur
 * donne (`\pass\PassLib::getAccountProducts()`), chacun à son compte, celui de l'offre servant de repli
 * (`\selling\Item::getAccountShares()`).
 *
 * Le contenu du décor, 87,30 € TTC, est 63,30 € à 5,5 % et 24,00 € à 20 % chez une structure assujettie :
 * - des carottes au 7011, 30,00 HT ;
 * - des poireaux au 7012, au 7022 pour un professionnel, 20,00 HT ;
 * - des radis sans compte, qui prennent celui de l'offre, le 708 choisi pour les abonnements, 10,00 HT ;
 * - du persil offert, au 7014, 0,00 HT : il n'ouvre aucun compte ;
 * - un pot de miel, variante d'un miel au 7061, 20,00 HT, au compte de la tête de famille.
 * Non assujettie, le prix se partage sur la valeur du contenu (`\pass\PassLib::getTotals()`), au centime inférieur, le
 * dernier prenant le reste : 31,17, 20,78, 10,39, 0,00 et 24,96. Au livre des recettes, tout va au 70.
 *
 * Lancement : dev/test package=preaccounting file=PassContentAccount
 */
class PassContentAccountTest extends AssetPurchaseFixtureTest {

	private const ACCOUNT_PASS = '708';

	/** Les comptes de produit attendus d'une souscription, par régime, assujettissement et clientèle. */
	private const EXPECTED = [
		'accounting / TVA / private' => ['70110000' => -30.0, '70120000' => -20.0, '70800000' => -10.0, '70610000' => -20.0],
		'accounting / TVA / pro' => ['70110000' => -30.0, '70220000' => -20.0, '70800000' => -10.0, '70610000' => -20.0],
		'accounting / sans TVA / private' => ['70110000' => -31.17, '70120000' => -20.78, '70800000' => -10.39, '70610000' => -24.96],
		'accounting / sans TVA / pro' => ['70110000' => -31.17, '70220000' => -20.78, '70800000' => -10.39, '70610000' => -24.96],
		'cash-receipts / TVA / private' => ['70000000' => -80.0],
		'cash-receipts / TVA / pro' => ['70000000' => -80.0],
		'cash-receipts / sans TVA / private' => ['70000000' => -87.3],
		'cash-receipts / sans TVA / pro' => ['70000000' => -87.3],
	];

	/** L'assujettissement de la structure et les structures ouvertes aux abonnements avant le cas, que la transaction ne rend pas à leur mémoire. */
	private bool $hasVat;
	private array $structures;

	public function setUp(): void {

		parent::setUp();

		$this->hasVat = \structure\Structure::getConnected()->conf()['hasVat'];
		$this->structures = \pass\PassSetting::$structures;

		\pass\PassSetting::$structures = [$this->eStructure['id']];
		ItemLib::clearCache();
		\pass\PassLib::clearCache();

	}

	public function tearDown(): void {

		parent::tearDown();

		\structure\Structure::getConnected()->conf()['hasVat'] = $this->hasVat;
		\pass\PassSetting::$structures = $this->structures;
		\account\ConfigurationLib::forgetAll();
		ItemLib::clearCache();
		\pass\PassLib::clearCache();

	}

	/**
	 * Chaque produit à son compte, dans chaque régime et chaque tenue, que la vente se lise avec toutes celles de la
	 * structure ou seule, née après elles (`\pass\PassLib::getSaleForAccount()`), et que la structure soit ouverte aux
	 * abonnements ou en soit sortie.
	 */
	public function testEachRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->openContentAccounts();
		$this->setPlan(\financialYear\FinancialYear::AGRICULTURAL);
		$this->setPassAccounts(['privateAccountNumber' => self::ACCOUNT_PASS]);

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$accountingTypes = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => [\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH],
				\financialYear\FinancialYear::CASH_RECEIPTS => [\financialYear\FinancialYear::CASH],
			};

			foreach($accountingTypes as $accountingType) {

				$this->setAccountingMode($accountingMode);
				$this->setAccountingType($accountingType);
				$this->setHasVat($hasVat);

				foreach([\selling\Item::PRIVATE, \selling\Item::PRO] as $type) {

					$key = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA').' / '.$type;
					$label = $key.' / '.$accountingType;

					\pass\PassLib::clearCache();

					$batch = $this->exportInvoice($this->createSubscription($hasVat, $type));
					$eSaleAlone = $this->createSubscription($hasVat, $type);

					\pass\PassSetting::$structures = [];
					$alone = $this->exportInvoice($eSaleAlone);
					\pass\PassSetting::$structures = [$this->eStructure['id']];

					$this->assertEquals(self::EXPECTED[$key], $batch, $label.' : avec toutes');
					$this->assertEquals(self::EXPECTED[$key], $alone, $label.' : seule, la structure fermée aux abonnements');

				}

			}

		});

	}

	/** Les comptes de la souscription sont ceux des lignes de sa facture finale, produit par produit. */
	public function testSameAsTheInvoiceContent(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->prepareAccrual();

		$eSale = $this->createSubscription(TRUE, \selling\Item::PRIVATE);
		$accounts = $this->getContentAccounts(\selling\Item::PRIVATE);

		$expected = [];

		foreach(\pass\PassLib::getInvoiceContent($eSale)['lines'] as $line) {
			if($line['amount'] !== 0.0) {
				$expected[$accounts[$line['name']]] = round(($expected[$accounts[$line['name']]] ?? 0.0) - $line['amount'], 2);
			}
		}

		$this->assertEquals($expected, $this->exportInvoice($eSale), 'les montants de la facture finale');

	}

	/**
	 * L'avoir d'une livraison annulée retire à chaque produit ce que son PDF lui retire (`\pass\PassLib::getCreditNoteContent()`),
	 * le premier avoir comme le second, qui tient compte de celui d'avant. À 20 %, le premier prend 4,16 / 1,2 = 3,4666…
	 * soit 3,47 HT, et le second la base de leur cumul, 8,32 / 1,2 = 6,9333… soit 6,93, moins 3,47 : 3,46
	 * (`\pass\PassLib::getCreditNoteVat()`).
	 */
	public function testCreditNotes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->prepareAccrual();

		$eSale = $this->createSubscription(TRUE, \selling\Item::PRIVATE);
		$accounts = $this->getContentAccounts(\selling\Item::PRIVATE);

		$exportedByCredit = [];

		foreach(['premier avoir' => [1, 13.47, '3,47'], 'second avoir' => [2, 13.46, '3,46']] as $label => [$position, $amount, $amountRate]) {

			$eInvoiceCredit = $this->createCreditNote($eSale, [[-10.55, 5.5], [-4.16, 20.0]], $position);
			$eSaleCredit = \selling\SaleLib::getById($eInvoiceCredit['sales'][0]);

			$expected = [];
			$total = 0.0;

			foreach(\pass\PassLib::getCreditNoteContent($eSaleCredit)['lines'] as $line) {
				if($line['amount'] !== 0.0) {
					$expected[$accounts[$line['name']]] = round(($expected[$accounts[$line['name']]] ?? 0.0) - $line['amount'], 2);
					$total = round($total - $line['amount'], 2);
				}
			}

			$this->assertEquals($amount, $total, $label.' : le hors taxes de l\'avoir, 10,00 à 5,5 % et '.$amountRate.' à 20 %');
			$this->assertEquals(4, count($expected), $label.' : quatre comptes, le persil offert n\'en ouvre pas');

			ksort($expected);

			$exported = $this->aggregateProducts($this->generateInvoice($this->getInvoiceForFec($eInvoiceCredit['id'])));
			ksort($exported);

			$this->assertEquals($expected, $exported, $label.' : les montants du PDF');

			$exportedByCredit[$eInvoiceCredit['id']] = $exported;

		}

		// Un avoir ne compte que ceux d'avant lui : le second ne change pas le premier
		foreach($exportedByCredit as $invoiceId => $exported) {

			$exportedAgain = $this->aggregateProducts($this->generateInvoice($this->getInvoiceForFec($invoiceId)));
			ksort($exportedAgain);

			$this->assertEquals($exported, $exportedAgain, 'l\'avoir '.$invoiceId.' relu après le second');

		}

	}

	/**
	 * Une ligne de la plateforme qui désigne un produit par son rang (BT-126) va au compte de ce produit, et une ligne par
	 * article se répartit comme lui.
	 */
	public function testElectronicLines(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->prepareAccrual();

		$eSale = $this->createSubscription(TRUE, \selling\Item::PRIVATE, withPayment: FALSE);
		[$itemReduced, $itemNormal] = $this->getItemIds($eSale);

		$eInvoicing = $this->createInvoicing($this->createInvoice($eSale));

		// Sans build() : la plateforme rend la base hors taxes de chaque taux (BT-116)
		\invoicing\Invoicing::model()->update($eInvoicing, ['vatByRate' => [
			['vatRate' => 5.5, 'amount' => 60.00, 'vat' => 3.30],
			['vatRate' => 20.0, 'amount' => 20.00, 'vat' => 4.00],
		]]);

		foreach([
			['les carottes', $itemReduced.'-1-1', 30.0, 5.5, [['7011', 30.0]]],
			['les poireaux', $itemReduced.'-2-1', 20.0, 5.5, [['7012', 20.0]]],
			['les radis, au compte de l\'offre', $itemReduced.'-3-1', 10.0, 5.5, [[self::ACCOUNT_PASS, 10.0]]],
			['le pot de miel', $itemNormal.'-5-1', 20.0, 20.0, [['7061', 20.0]]],
			['un rang qu\'aucun produit du taux ne porte, les parts de l\'article', $itemNormal.'-2-1', 20.0, 20.0, [['7061', 20.0]]],
			['une ligne par article', (string)$itemReduced, 60.0, 5.5, [['7011', 30.0], ['7012', 20.0], [self::ACCOUNT_PASS, 10.0]]],
			['une ligne par article, d\'un autre montant, au prorata', (string)$itemReduced, -6.0, 5.5, [['7011', -3.0], ['7012', -2.0], [self::ACCOUNT_PASS, -1.0]]],
		] as [$label, $identifier, $amount, $vatRate, $expected]) {

			$eLine = new \invoicing\Line([
				'invoicing' => $this->getInvoicing($eInvoicing),
				'identifier' => $identifier,
				'accountNumber' => NULL,
				'netPriceExcludingVat' => $amount,
				'vatRate' => $vatRate,
			]);

			$this->assertEquals($expected, $eLine->getAccountShares($amount), $label);

		}

		$this->setLines($eInvoicing, [
			[$itemReduced.'-1-1', 15.0, 5.5], [$itemReduced.'-1-2', 15.0, 5.5],
			[$itemReduced.'-2-1', 10.0, 5.5], [$itemReduced.'-2-2', 10.0, 5.5],
			[$itemReduced.'-3-1', 5.0, 5.5], [$itemReduced.'-3-2', 5.0, 5.5],
			[$itemNormal.'-5-1', 10.0, 20.0], [$itemNormal.'-5-2', 10.0, 20.0],
		]);

		$this->assertEquals(
			['70110000' => -30.0, '70120000' => -20.0, '70800000' => -10.0, '70610000' => -20.0],
			$this->aggregateProducts($this->generate($this->getInvoicing($eInvoicing))),
			'la finale de la plateforme, une ligne par produit et par livraison'
		);

	}

	/**
	 * L'acompte repris par la finale de la plateforme se ventile sur les comptes des produits, au prorata de ce que la
	 * finale leur donne (`FecLib::generateInvoicingDepositTakeover()`), même quand ses lignes sont une par taux.
	 */
	public function testDepositTakeover(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->prepareAccrual();

		$eSale = $this->createSubscription(TRUE, \selling\Item::PRIVATE, withPayment: FALSE);
		[$itemReduced, $itemNormal] = $this->getItemIds($eSale);

		// Sans build() : la vente quitte son abonnement le temps du règlement, que `\pass\PassLib::invoiceOnPayment()`
		// facturerait lui-même
		\selling\Sale::model()->update($eSale, ['pass' => new \pass\Pass()]);
		$ePaymentDeposit = $this->createPayment(\selling\SaleLib::getById($eSale['id']), 30.00);
		\selling\Sale::model()->update($eSale, ['pass' => $eSale['pass']]);

		$eInvoiceDeposit = $this->setInvoiceGenerated($this->createInvoiceDeposit($eSale, $ePaymentDeposit));
		$eInvoiceFinal = $this->createInvoice($eSale);
		$this->createPayment($eInvoiceFinal, 57.30);

		$eInvoicingDeposit = $this->createInvoicing($eInvoiceDeposit);

		// Sans build() : la synchronisation écrit la pièce que rend la plateforme, un acompte (BT-3 à 386)
		\invoicing\Invoicing::model()->update($eInvoicingDeposit, ['profile' => \invoicing\Invoicing::DEPOSIT, 'type' => 386]);

		$eInvoicingFinal = $this->createInvoicing($eInvoiceFinal);

		// Sans build() : la plateforme rend la base hors taxes de chaque taux (BT-116), et la finale cite son acompte (BG-3)
		\invoicing\Invoicing::model()->update($eInvoicingFinal, [
			'vatByRate' => [
				['vatRate' => 5.5, 'amount' => 60.00, 'vat' => 3.30],
				['vatRate' => 20.0, 'amount' => 20.00, 'vat' => 4.00],
			],
			'deposits' => [$eInvoicingDeposit['id']],
		]);

		$this->setLines($eInvoicingFinal, [
			[(string)$itemReduced, 60.0, 5.5],
			[(string)$itemNormal, 20.0, 20.0],
		]);

		$fec = $this->aggregateFec($this->generate($this->getInvoicing($eInvoicingFinal)));
		$products = array_filter($fec, fn(string $label) => str_starts_with($label, '7'), ARRAY_FILTER_USE_KEY);

		$this->assertEquals(-80.0, round(array_sum($products), 2), 'tout le hors taxes de la vente, finale et reprise');

		// La reprise de 30,00 TTC se ventile au prorata de ce que la finale donne à chaque compte sous chaque taux
		$this->assertEquals(['70110000', '70120000', '70800000', '70610000'], array_map(strval(...), array_keys($products)), 'les comptes des produits');
		$this->assertTrue(abs($products['70110000'] - 3 * $products['70800000']) <= 0.03, 'les carottes trois fois les radis : '.json_encode($products));
		$this->assertTrue(abs($products['70120000'] - 2 * $products['70800000']) <= 0.02, 'les poireaux deux fois les radis : '.json_encode($products));

	}

	/**
	 * Un article de souscription n'est signalé sans compte que si l'un de ses produits n'en a pas, ni lui, ni le
	 * compte des abonnements, ni le compte d'office du plan.
	 */
	public function testMissingAccount(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->prepareAccrual();
		$this->setPassAccounts([]);
		$this->setPlan(\financialYear\FinancialYear::AGRICULTURAL);

		$eSale = $this->createSubscription(TRUE, \selling\Item::PRIVATE);
		[$itemReduced, $itemNormal] = $this->getItemIds($eSale);

		$this->assertEquals([$itemReduced], $this->getMissingItemIds($eSale), 'agricole sans compte des abonnements : l\'article des radis sans compte');
		$this->assertTrue($this->isListed(), 'agricole sans compte des abonnements : la liste des ventes à compléter le nomme');

		$cItem = \selling\ItemLib::getBySale($eSale);

		$this->assertFalse($cItem->find(fn($eItem) => $eItem['id'] === $itemReduced, limit: 1)->hasAccountNumber(), 'les radis sans compte');
		$this->assertTrue($cItem->find(fn($eItem) => $eItem['id'] === $itemNormal, limit: 1)->hasAccountNumber(), 'le miel a le sien');

		$eProductRadish = $this->getContentProduct('Radis du panier');
		$eProductRadish['privateAccountNumber'] = '7013';
		\product\ProductLib::update($eProductRadish, ['privateAccountNumber']);

		$this->assertEquals([], $this->getMissingItemIds($eSale), 'chaque produit a son compte');
		$this->assertFalse($this->isListed(), 'chaque produit a son compte : la liste ne le nomme plus');

		$eProductParsley = $this->getContentProduct('Persil offert');
		$eProductParsley['privateAccountNumber'] = NULL;
		\product\ProductLib::update($eProductParsley, ['privateAccountNumber']);

		$this->assertEquals([], $this->getMissingItemIds($eSale), 'le persil offert n\'ouvre aucun compte, sans compte il ne manque à rien');

		$eProductRadish['privateAccountNumber'] = NULL;
		\product\ProductLib::update($eProductRadish, ['privateAccountNumber']);

		$this->setPlan(\financialYear\FinancialYear::GENERAL);

		$this->assertEquals([], $this->getMissingItemIds($eSale), 'plan général : le 701 d\'office');
		$this->assertFalse($this->isListed(), 'plan général : la liste ne le nomme pas');

		$this->setPlan(\financialYear\FinancialYear::AGRICULTURAL);
		$this->setPassAccounts(['privateAccountNumber' => self::ACCOUNT_PASS]);

		$this->assertEquals([], $this->getMissingItemIds($eSale), 'le compte des abonnements');
		$this->assertFalse($this->isListed(), 'le compte des abonnements : la liste ne le nomme pas');

	}

	/**
	 * Un compte de produit écrit puis relu dans la même réponse, comme le choix d'un compte depuis l'écran du mois
	 * (`preaccounting/page/sale.p.php`, doChooseAccount) : les parts et la liste des articles sans compte lisent le
	 * nouveau, l'écriture vidant ce que la réponse avait gardé.
	 */
	public function testAccountWrittenThenRead(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->prepareAccrual();
		$this->setPassAccounts([]);

		$eSale = $this->createSubscription(TRUE, \selling\Item::PRIVATE);
		[$itemReduced, ] = $this->getItemIds($eSale);

		$getAccounts = fn() => array_column(\selling\ItemLib::getBySale($eSale)->find(fn($eItem) => $eItem['id'] === $itemReduced, limit: 1)->getAccountShares(100.0), 0);

		// Le compte de l'offre, que l'article porte et qui sert de repli à ses produits
		$eProductOffer = \product\ProductLib::getById(\selling\ItemLib::getBySale($eSale)->first()['product']['id']);
		$eProductOffer['privateAccountNumber'] = '708';
		\product\ProductLib::update($eProductOffer, ['privateAccountNumber']);

		$this->assertEquals(['7011', '7012', '708'], $getAccounts(), 'les radis au compte de l\'offre');
		$this->assertEquals([], $this->getMissingItemIds($eSale), 'le compte de l\'offre couvre les radis');
		$this->assertFalse($this->isListed(), 'le compte de l\'offre couvre les radis : la liste');

		$eProductOffer['privateAccountNumber'] = NULL;
		\product\ProductLib::update($eProductOffer, ['privateAccountNumber']);

		$this->assertEquals(['7011', '7012', NULL], $getAccounts(), 'l\'offre sans compte, les radis sans compte, relu dans la même réponse');
		$this->assertEquals([$itemReduced], $this->getMissingItemIds($eSale), 'l\'offre sans compte, l\'article des radis sans compte, relu dans la même réponse');
		$this->assertTrue($this->isListed(), 'l\'offre sans compte, l\'article des radis sans compte, relu dans la même réponse : la liste');

		$eProductRadish = $this->getContentProduct('Radis du panier');
		$eProductRadish['privateAccountNumber'] = '7013';
		\product\ProductLib::update($eProductRadish, ['privateAccountNumber']);

		$this->assertEquals(['7011', '7012', '7013'], $getAccounts(), 'les radis à leur compte, relu dans la même réponse');
		$this->assertEquals([], $this->getMissingItemIds($eSale), 'plus d\'article sans compte, relu dans la même réponse');
		$this->assertFalse($this->isListed(), 'plus d\'article sans compte, relu dans la même réponse : la liste');

	}

	/**
	 * Toutes les livraisons annulées, en un avoir ou en six d'une livraison : chaque compte de produit et la TVA reviennent
	 * à zéro, dans chaque régime. À 20 %, chaque avoir de 4,00 TTC prend la base de son cumul
	 * (`\pass\PassLib::getCreditNoteVat()`), 3,33, 3,34, 3,33, 3,33, 3,34 puis 3,33 HT, et les six reprennent les 20,00 HT
	 * et les 4,00 de TVA de la finale. À 5,5 %, une livraison vaut 10,00 HT tout rond.
	 *
	 * Le professionnel de `createSubscriptionPro()` est hors taxes : chaque avoir de 0,50 € prend la taxe de son cumul,
	 * 0,03, 0,03, 0,02, 0,03, 0,03 puis 0,03, et sa facture la prend de sa vente. Les six rendent les 0,17 € de la finale,
	 * quand six factures recalculées sur leur base en rendraient 0,18 €.
	 */
	public function testEverythingCanceled(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->openContentAccounts();
		$this->setPlan(\financialYear\FinancialYear::AGRICULTURAL);
		$this->setPassAccounts(['privateAccountNumber' => self::ACCOUNT_PASS]);

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$accountingTypes = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => [\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH],
				\financialYear\FinancialYear::CASH_RECEIPTS => [\financialYear\FinancialYear::CASH],
			};

			$vatRate = $hasVat ? 5.5 : 0.0;

			$cases = $hasVat ? [
				'en un avoir' => [FALSE, [[[-63.30, 5.5], [-24.00, 20.0]]]],
				'en six avoirs' => [FALSE, array_fill(0, 6, [[-10.55, 5.5], [-4.00, 20.0]])],
			] : [
				'en un avoir' => [FALSE, [[[-87.30, 0.0]]]],
				'en six avoirs' => [FALSE, array_fill(0, 6, [[-14.55, 0.0]])],
			];

			$cases += [
				'professionnel, en un avoir' => [TRUE, [[[-3.00, $vatRate]]]],
				'professionnel, en six avoirs' => [TRUE, array_fill(0, 6, [[-0.50, $vatRate]])],
			];

			foreach($accountingTypes as $accountingType) {

				$this->setAccountingMode($accountingMode);
				$this->setAccountingType($accountingType);
				$this->setHasVat($hasVat);

				foreach($cases as $case => [$isPro, $creditNotes]) {

					$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA').' / '.$accountingType.' / '.$case;

					\pass\PassLib::clearCache();

					$eSale = $isPro ? $this->createSubscriptionPro($hasVat) : $this->createSubscription($hasVat, \selling\Item::PRIVATE);
					$subscription = $this->aggregateProductsAndVat($this->generateInvoice($this->getInvoiceForFec($eSale['invoice']['id'])));
					$balance = $subscription;

					foreach($creditNotes as $position => $items) {

						$eInvoiceCredit = $this->createCreditNote($eSale, $items, $position + 1);

						// Remboursé du jour : en trésorerie et au livre des recettes, l'avoir s'écrit à son règlement
						$this->createPayment($eInvoiceCredit, $eInvoiceCredit['priceIncludingVat']);

						foreach($this->aggregateProductsAndVat($this->generateInvoice($this->getInvoiceForFec($eInvoiceCredit['id']))) as $account => $amount) {
							$balance[$account] = round(($balance[$account] ?? 0.0) + $amount, 2);
						}

					}

					$this->assertTrue($subscription !== [], $label.' : témoin, la souscription écrit ses comptes');
					$this->assertEquals(array_map(fn(float $amount) => 0.0, $subscription), $balance, $label);

				}

			}

		});

	}

	/**
	 * Les débits d'une cagnotte lisent leurs articles vente par vente (`FecWalletLib::generate()`) : les parts de leurs
	 * produits se lisent en autant de requêtes pour un débit que pour dix.
	 */
	public function testWalletDebits(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->prepareAccrual();

		$cSale = new \Collection();

		for($debit = 0; $debit < 10; $debit++) {
			$cSale[] = $this->createSubscription(TRUE, \selling\Item::PRIVATE, withPayment: FALSE);
		}

		$readShares = function(\Collection $cSaleDebited): array {

			$cItemDebited = [];

			foreach($cSaleDebited as $eSale) {
				$cItemDebited[] = \selling\ItemLib::getBySale($eSale);
			}

			\pass\PassLib::clearCache();

			$shares = [];

			$queries = $this->countQueries(function() use($cItemDebited, &$shares) {

				foreach($cItemDebited as $cItem) {
					foreach($cItem as $eItem) {
						$shares[] = $eItem->getAccountShares(1.0);
					}
				}

			});

			return [$queries, $shares];

		};

		// Une première lecture pour les caches de la structure (exercice, réglages), que l'export a déjà ouverts
		$readShares($cSale->slice(0, 1));

		[$queriesOne, $sharesOne] = $readShares($cSale->slice(0, 1));
		[$queriesTen, $sharesTen] = $readShares($cSale);

		$this->assertEquals(array_merge(...array_fill(0, 10, $sharesOne)), $sharesTen, 'les mêmes parts pour chaque débit');
		$this->assertTrue($queriesOne > 0, 'les parts lisent les ventes d\'abonnement');
		$this->assertEquals($queriesOne, $queriesTen, 'autant de requêtes de parts pour un débit que pour dix');

	}

	private function prepareAccrual(): void {

		$this->openContentAccounts();
		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);
		$this->setHasVat(TRUE);
		$this->setPlan(\financialYear\FinancialYear::AGRICULTURAL);
		$this->setPassAccounts(['privateAccountNumber' => self::ACCOUNT_PASS]);

	}

	/** Les comptes des produits que le plan du décor n'a pas : l'export n'écrit que sur un compte du plan. */
	private function openContentAccounts(): void {

		$this->openAccount('7061', 'Ventes de miel');
		$this->openAccount('7022', 'Ventes de légumes aux professionnels');

	}

	/** La souscription du décor, réglée du jour sauf à le refuser, donc facturée (`\pass\PassLib::invoiceOnPayment()`). */
	private function createSubscription(bool $hasVat, string $type, bool $withPayment = TRUE): \selling\Sale {

		$eProductHoney = $this->createProductWithAccounts('Miel du décor', '7061', NULL);
		$eProductJar = $this->createProductWithAccounts('Pot de miel du panier', NULL, NULL);

		// Sans build() : une variante ne porte jamais de compte (`Product::VARIANT_FORBIDDEN`), elle prend ceux de sa tête de famille
		\product\Product::model()->update($eProductJar, ['variantOf' => $eProductHoney]);

		$eSale = $this->createPassSaleWithContent(
			$hasVat ? [[63.30, 5.5], [24.00, 20.0]] : [[87.30, 0.0]],
			[
				[$this->createProductWithAccounts('Carottes du panier', '7011', NULL), 30.00, 5.5],
				[$this->createProductWithAccounts('Poireaux du panier', '7012', '7022'), 20.00, 5.5],
				[$this->createProductWithAccounts('Radis du panier', NULL, NULL), 10.00, 5.5],
				[$this->createProductWithAccounts('Persil offert', '7014', NULL), 0.00, 5.5],
				[\product\ProductLib::getById($eProductJar['id']), 24.00, 20.0],
			],
			$hasVat,
			$type
		);

		if($withPayment) {
			$this->createPayment($eSale, $eSale['priceIncludingVat']);
		}

		return \selling\SaleLib::getById($eSale['id']);

	}

	/**
	 * La souscription d'un client professionnel, hors taxes, réglée du jour : 3,00 € de poireaux à 5,5 %, six livraisons de
	 * 0,50 €. La finale porte 0,17 € de taxe, 16,5 c arrondis, quand chaque livraison prise seule en porterait 0,03 €.
	 */
	private function createSubscriptionPro(bool $hasVat): \selling\Sale {

		$eSale = $this->createPassSaleWithContent(
			[[3.00, $hasVat ? 5.5 : 0.0]],
			[[$this->createProductWithAccounts('Poireaux du panier', '7012', '7022'), 3.00, 5.5]],
			$hasVat,
			\selling\Item::PRO,
			['customer' => $this->getCustomerPro(), 'type' => \selling\Sale::PRO, 'taxes' => \selling\Sale::EXCLUDING]
		);

		$this->createPayment($eSale, $eSale['priceIncludingVat']);

		return \selling\SaleLib::getById($eSale['id']);

	}

	private function getCustomerPro(): \selling\Customer {

		return $this->once('customerPro', function() {

			$eCustomer = new \selling\Customer([
				'structure' => $this->getStructureFull(),
				'type' => \selling\Customer::PRO,
				'destination' => \selling\Customer::COLLECTIVE,
				'name' => 'Restaurant du décor FEC '.uniqid(),
				'email' => 'fec-fixture-ai-pro-'.uniqid().'@example.org',
				'invoiceCountry' => \user\CountryLib::getByCode('FR'),
				'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			]);

			\selling\CustomerLib::create($eCustomer);

			return \selling\CustomerLib::getById($eCustomer['id']);

		});

	}

	private function createProductWithAccounts(string $name, ?string $private, ?string $pro): \product\Product {

		$eProduct = $this->createProduct($name);

		$eProduct['privateAccountNumber'] = $private;
		$eProduct['proAccountNumber'] = $pro;

		\product\ProductLib::update($eProduct, ['privateAccountNumber', 'proAccountNumber']);

		return \product\ProductLib::getById($eProduct['id']);

	}

	private function getContentProduct(string $name): \product\Product {

		return \product\Product::model()
			->select(\product\Product::getSelection())
			->whereStructure($this->eStructure)
			->whereName($name)
			->sort(['id' => SORT_DESC])
			->get();

	}

	/** Le compte attendu de chaque produit du contenu, par son nom. */
	private function getContentAccounts(string $type): array {

		return [
			'Carottes du panier' => '70110000',
			'Poireaux du panier' => ($type === \selling\Item::PRO) ? '70220000' : '70120000',
			'Radis du panier' => '70800000',
			'Persil offert' => '70140000',
			'Pot de miel du panier' => '70610000',
		];

	}

	/** @return array{0: int, 1: int} L'article à 5,5 %, puis celui à 20 % */
	private function getItemIds(\selling\Sale $eSale): array {

		$cItem = \selling\ItemLib::getBySale($eSale);
		$cItem->sort(['id' => SORT_ASC]);

		return $cItem->getIds();

	}

	/** Les comptes de produit de la facture de la vente, en solde signé. */
	private function exportInvoice(\selling\Sale $eSale): array {

		return $this->aggregateProducts($this->generateInvoice($this->getInvoiceForFec($eSale['invoice']['id'])));

	}

	private function aggregateProducts(array $fec): array {
		return array_filter($this->aggregateFec($fec), fn(string $label) => str_starts_with($label, '7'), ARRAY_FILTER_USE_KEY);
	}

	// Les comptes de produit et ceux de la TVA collectée
	private function aggregateProductsAndVat(array $fec): array {
		return array_filter($this->aggregateFec($fec), fn(string $label) => str_starts_with($label, '7') or str_starts_with($label, '445'), ARRAY_FILTER_USE_KEY);
	}

	/**
	 * L'avoir d'une livraison annulée de la souscription, `$items` comme pour `createSaleWithItems()`, facturé du jour,
	 * la livraison de `$position` annulée par lui. Il prend le client, les taxes et l'assujettissement de la souscription,
	 * comme dans `PassLib::refund()`.
	 */
	private function createCreditNote(\selling\Sale $eSale, array $items, int $position): \selling\Invoice {

		$eSaleCredit = $this->createSaleWithItems($items, [
			'deliveredAt' => \Clock::date(),
			'customer' => $eSale['customer'],
			'type' => $eSale['type'],
			'taxes' => $eSale['taxes'],
			'hasVat' => $eSale['hasVat'],
		], withPayment: FALSE);

		$eProduct = \selling\ItemLib::getBySale($eSale)->first()['product'];

		// Sans build() : l'avoir d'une livraison annulée naît de `PassLib::refund()`, qui exige une structure ouverte aux
		// abonnements ; ses lignes portent le produit de l'offre, comme celles de la souscription
		\selling\Item::model()
			->whereSale($eSaleCredit)
			->update(['product' => $eProduct, 'accountNumber' => NULL]);

		\selling\Sale::model()->update($eSaleCredit, [
			'duplicateOf' => $eSale,
			'pass' => $eSale['pass'],
		]);

		// Sans DeliveryLib::cancel() : le cas pose la livraison annulée par l'avoir
		\pass\Delivery::model()
			->wherePass($eSale['pass'])
			->wherePosition($position)
			->update(['status' => \pass\Delivery::CANCELED, 'creditNote' => $eSaleCredit]);

		// Le partage entre base et taxe que `PassLib::refund()` pose sur chaque avoir d'abonnement
		\pass\PassLib::updateCreditNoteVat(\selling\SaleLib::getById($eSaleCredit['id']));

		// L'avoir a pu être lu pour ses comptes avant de devenir celui de l'abonnement
		\pass\PassLib::clearCache();

		return $this->createInvoice($eSaleCredit);

	}

	private function getInvoicing(\invoicing\Invoicing $eInvoicing): \invoicing\Invoicing {
		return InvoicingLib::getByIds([$eInvoicing['id']])->first();
	}

	/** Les lignes de la pièce, remplacées par celles données en `[identifiant, HT, taux]`, sans compte choisi. */
	private function setLines(\invoicing\Invoicing $eInvoicing, array $lines): void {

		\invoicing\Line::model()->whereInvoicing($eInvoicing)->delete();

		foreach($lines as [$identifier, $amount, $vatRate]) {

			// Sans build() : la synchronisation écrit la ligne que rend la plateforme, aucun formulaire ne la saisit
			\invoicing\LineLib::createIgnore(new \invoicing\Line([
				'invoicing' => $eInvoicing,
				'identifier' => $identifier,
				'name' => 'Ligne '.$identifier,
				'description' => '',
				'netPriceExcludingVat' => $amount,
				'netPriceIncludingVat' => round($amount * (1 + $vatRate / 100), 2),
				'vatRate' => $vatRate,
				'accountNumber' => NULL,
			]));

		}

	}

	/** Les articles de cette vente que la liste des factures du mois montre sans compte. */
	private function getMissingItemIds(\selling\Sale $eSale): array {

		$ids = [];

		foreach(ResumeLib::getMissingAccounts($this->getStructureAccounting(), 'invoice', date('Y-m-01', strtotime(\Clock::date())), date('Y-m-t', strtotime(\Clock::date())), \invoicing\Invoicing::OUT) as $eItemMissing) {
			foreach($eItemMissing['cLineCouple'] as $eItem) {
				if($eItem instanceof \selling\Item and $eItem['sale']->is($eSale)) {
					$ids[] = $eItem['id'];
				}
			}
		}

		sort($ids);

		return $ids;

	}

	/** La liste des articles sans compte des ventes réglées du jour nomme-t-elle l'abonnement (`ItemLib::filterMissingAccount()`). */
	private function isListed(): bool {

		$search = new \Search(['from' => \Clock::date(), 'to' => \Clock::date()]);

		return in_array('Abonnement du décor', ItemLib::getForAccountingCheck($this->getStructureAccounting(), $search, 'invoice')->getColumn('name'), TRUE);

	}

	/** Le plan de l'exercice du jour, écrit en base comme `setAccountingType()`. */
	private function setPlan(string $plan): void {

		\financialYear\FinancialYear::model()
			->whereStartDate('<=', \Clock::date())
			->whereEndDate('>=', \Clock::date())
			->update(['plan' => $plan]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function setPassAccounts(array $accounts): void {

		$eConfiguration = \structure\Structure::getConnected()->conf(\account\Configuration::class);

		$fw = new \FailWatch();

		$eConfiguration->build(['profileAccountNumber'], ['profileAccountNumber' => [\product\Product::PASS => $accounts]], new \PropertyList('update'));
		\account\ConfigurationLib::update($eConfiguration, ['profileAccountNumber']);

		$fw->validate();

		\account\ConfigurationLib::forgetAll();

	}

}
?>
