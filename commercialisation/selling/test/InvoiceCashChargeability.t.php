<?php
namespace selling;

/**
 * La mention « TVA exigible sur les encaissements » d'une facture qui vend un bien de l'activité annexe
 * (chantier multi-activités, bout 7).
 *
 * BOI-TVA-SECT-80-10-20-30 § 310 : l'activité annexe rattachée au régime simplifié agricole voit la TVA de ses
 * livraisons de biens exigible à l'encaissement, et la facture doit le dire. La mention se fige à la création
 * (`InvoiceLib::fillVatMentions()`), comme les quatre mentions de TVA qui l'ont précédée.
 *
 * Ce que le fichier tient, cas limite par cas limite du cadrage :
 * - B7-1 : un bien dont le compte, lu par `Item::getAccountNumber()`, est rangé dans une catégorie commerciale ;
 *   le compte vient de la ligne, ou du produit quand la ligne n'en porte pas ;
 * - B7-2 : une facture mixte, légumes et bien de l'annexe, porte la mention ;
 * - B7-CL-01 à 04, 07 et 08, et la facture créée sans structure connectée (file de la SAS, formation), qui ne
 *   doit ni lever ni porter la mention ;
 * - B7-CL-05 : l'option pour les débits ne retire pas la mention.
 *
 * Les deux chemins de création sont ceux du produit : la facture finale reçoit ses ventes de
 * `SaleLib::getAcceptedForInvoice()`, que la page et l'API appellent par le `build()` de `sales`, et l'acompte
 * lit les siennes par `ItemLib::getBySale()`. C'est la sélection de ces deux lectures que `getAccountNumber()`
 * éprouve ici : une colonne qui manquerait y lèverait à la création de la facture.
 *
 * Le décor est F1, dans la bêta de la porte en dev (`AccountSetting::ANCILLARY_STRUCTURE_BETA`). La porte
 * elle-même (`IS_ANCILLARY_ACTIVE`) est une constante, que le test ne peut pas fermer : B7-CL-06 s'éprouve par la
 * case de la structure décochée, que `Account::isAncillaryWritable()` lit juste après elle. La case, la lettre et
 * l'option pour les débits sont posées en mémoire, où `ConfigurationLib::getByStructure()` et `Structure::conf()` les
 * mémoïsent, et rendues par `tearDown()` : le rollback défait la base, pas la mémoire.
 *
 * Nommé sans le suffixe `Ai` : les fichiers neufs du chantier n'en portent pas (charte, point 1).
 *
 * Lancement : dev/test package=selling file=InvoiceCashChargeability
 */
class InvoiceCashChargeabilityTest extends \preaccounting\FecFixtureTest {

	/** Un sous-compte de vente de marchandises créé par la structure pour son activité annexe. */
	const ACCOUNT_ANCILLARY = '70791';

	/** Un sous-compte de l'annexe ouvert sur le seul exercice 2027, pour B7-CL-07. */
	const ACCOUNT_ANCILLARY_2027 = '70792';

	const DATE = '2026-10-07';

	private array $accountingSaved = [];
	private array $configurationSaved = [];

	public function setUp(): void {

		parent::setUp();

		$eStructure = \structure\Structure::getConnected();

		$this->accountingSaved = $eStructure->conf(\account\Configuration::class)->extracts(['hasAncillaryActivity', 'ancillaryTaxOfficeInformedAt']);
		$this->configurationSaved = $eStructure->conf()->extracts(['vatDebitsOption']);

		$this->setAncillary(TRUE, '2026-01-15');
		$eStructure->conf()['vatDebitsOption'] = FALSE;

		// Décor : le régime de TVA se choisit à la création de l'exercice, que F1 a passée sans lui ; la transaction
		// de la méthode le rend tel quel. Un tableau et non l'élément, pour écrire les deux exercices ouverts.
		\financialYear\FinancialYear::model()
			->whereStartDate('>=', '2026-01-01')
			->update(['vatSystem' => \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	public function tearDown(): void {

		$eStructure = \structure\Structure::getConnected();

		foreach($this->accountingSaved as $property => $value) {
			$eStructure->conf(\account\Configuration::class)[$property] = $value;
		}

		foreach($this->configurationSaved as $property => $value) {
			$eStructure->conf()[$property] = $value;
		}

		parent::tearDown();

	}

	public function testThePortIsOpenForTheFixture(): void {

		$this->assertTrue(\account\Account::isAncillaryOpen(), 'F1 est dans la bêta de la porte en dev : sans elle, le reste du fichier ne mesure rien');
		$this->assertTrue(\account\Account::isAncillaryWritable(), 'et sa case est cochée par setUp()');

	}

	/** B7-1 : un bien vendu sur un compte de l'annexe, compte posé sur la ligne. */
	public function testAGoodOfTheAncillaryActivityCarriesTheMention(): void {

		$this->createAncillaryAccount(self::ACCOUNT_ANCILLARY, \account\Account::COMMERCIAL_SALES);

		$eInvoice = $this->createFinal($this->createSaleWithItems([[12.0, 20.0, new \product\Product(), self::ACCOUNT_ANCILLARY]], withPayment: FALSE));

		$this->assertTrue($eInvoice['mentionCashChargeability'], 'la facture porte la mention');
		$this->assertFalse($eInvoice['mentionArticle293'] or $eInvoice['mentionArticle262'] or $eInvoice['mentionArticle259'] or $eInvoice['mentionAutoliquidation'], 'et aucune des mentions d\'une facture sans TVA');

	}

	/** B7-1 : la ligne sans compte prend celui de son produit, par le même chemin que l'export. */
	public function testTheAccountOfTheProductCounts(): void {

		$this->createAncillaryAccount(self::ACCOUNT_ANCILLARY, \account\Account::COMMERCIAL_SALES);

		$eProduct = $this->createProduct('Confiture du décor');
		$eProduct['privateAccountNumber'] = self::ACCOUNT_ANCILLARY;
		$eProduct['proAccountNumber'] = self::ACCOUNT_ANCILLARY;
		\product\ProductLib::update($eProduct, ['privateAccountNumber', 'proAccountNumber']);

		$eSale = $this->createSaleWithItems([[8.0, 5.5, $eProduct]], withPayment: FALSE);

		$this->assertEquals(NULL, ItemLib::getBySale($eSale)->first()['accountNumber'], 'la ligne ne porte pas de compte, sans quoi le cas n\'éprouverait pas le produit');

		$this->assertTrue($this->createFinal($eSale)['mentionCashChargeability'], 'le compte du produit range la ligne dans l\'annexe');

	}

	/** B7-1 : un bien vendu sous une catégorie de services reste une livraison. */
	public function testAGoodUnderTheServicesCategoryCarriesTheMention(): void {

		$this->createAncillaryAccount(self::ACCOUNT_ANCILLARY, \account\Account::COMMERCIAL_SERVICES);

		$eInvoice = $this->createFinal($this->createSaleWithItems([[12.0, 20.0, new \product\Product(), self::ACCOUNT_ANCILLARY]], withPayment: FALSE));

		$this->assertTrue($eInvoice['mentionCashChargeability'], 'la mention suit la nature de la ligne, pas le nom de la catégorie');

	}

	/** B7-1 : la catégorie non commerciale n'est pas visée par le § 310. */
	public function testTheNonCommercialCategoryDoesNotCarryTheMention(): void {

		$this->createAncillaryAccount(self::ACCOUNT_ANCILLARY, \account\Account::NON_COMMERCIAL);

		$eInvoice = $this->createFinal($this->createSaleWithItems([[12.0, 20.0, new \product\Product(), self::ACCOUNT_ANCILLARY]], withPayment: FALSE));

		$this->assertFalse($eInvoice['mentionCashChargeability'], 'aucune mention');

	}

	/** B7-2 : légumes et bien de l'annexe sur la même facture, une seule mention en pied. */
	public function testAMixedInvoiceCarriesTheMention(): void {

		$this->createAncillaryAccount(self::ACCOUNT_ANCILLARY, \account\Account::COMMERCIAL_SALES);

		$eInvoice = $this->createFinal($this->createSaleWithItems([
			[10.0, 5.5],
			[12.0, 20.0, new \product\Product(), self::ACCOUNT_ANCILLARY],
		], withPayment: FALSE));

		$this->assertTrue($eInvoice['mentionCashChargeability'], 'la facture mixte porte la mention');

	}

	/** B7-CL-01 : des légumes seuls. */
	public function testVegetablesAloneCarryNoMention(): void {

		$this->createAncillaryAccount(self::ACCOUNT_ANCILLARY, \account\Account::COMMERCIAL_SALES);

		$eInvoice = $this->createFinal($this->createSaleWithItems([[10.0, 5.5]], withPayment: FALSE));

		$this->assertFalse($eInvoice['mentionCashChargeability'], 'aucune mention sur le compte agricole');

	}

	/** B7-CL-02 : un repas vendu en « Commerciale, ventes », ligne de nature service. */
	public function testAServiceCarriesNoMention(): void {

		$this->createAncillaryAccount(self::ACCOUNT_ANCILLARY, \account\Account::COMMERCIAL_SALES);

		$eSale = $this->createSaleWithItems([[12.0, 10.0, new \product\Product(), self::ACCOUNT_ANCILLARY]], withPayment: FALSE);

		$eItem = ItemLib::getBySale($eSale)->first();
		$eItem['nature'] = Item::SERVICE;
		ItemLib::update($eItem, ['nature']);

		$this->assertFalse($this->createFinal($eSale)['mentionCashChargeability'], 'une prestation de services est déjà exigible à l\'encaissement : aucune mention');

	}

	/** B7-CL-03 : un bien de l'annexe sur une facture sans TVA. */
	public function testAnInvoiceWithoutVatCarriesNoMention(): void {

		$this->createAncillaryAccount(self::ACCOUNT_ANCILLARY, \account\Account::COMMERCIAL_SALES);

		$eSale = $this->createSaleWithItems([[12.0, 20.0, new \product\Product(), self::ACCOUNT_ANCILLARY]], ['hasVat' => FALSE], withPayment: FALSE);

		$eInvoice = $this->createFinal($eSale);

		$this->assertFalse($eInvoice['hasVat'], 'la facture est bien sans TVA, sans quoi le cas n\'éprouverait rien');
		$this->assertFalse($eInvoice['mentionCashChargeability'], 'aucune mention');

	}

	/** B7-CL-04 : la lettre au service des impôts n'est pas posée. */
	public function testWithoutTheLetterNoMention(): void {

		$this->createAncillaryAccount(self::ACCOUNT_ANCILLARY, \account\Account::COMMERCIAL_SALES);
		$this->setAncillary(TRUE, NULL);

		$eInvoice = $this->createFinal($this->createSaleWithItems([[12.0, 20.0, new \product\Product(), self::ACCOUNT_ANCILLARY]], withPayment: FALSE));

		$this->assertFalse($eInvoice['mentionCashChargeability'], 'aucune mention sans la lettre');

	}

	/**
	 * B7-CL-05 : l'option pour les débits est cochée, la mention reste. Cette option (article 269 du CGI, 2, c) ne
	 * vise que les prestations de services, et la livraison d'un bien de l'annexe reste exigible à l'encaissement
	 * (article 298 bis du CGI, I, 2°), sans option possible.
	 */
	public function testWithTheDebitsOptionMention(): void {

		$this->createAncillaryAccount(self::ACCOUNT_ANCILLARY, \account\Account::COMMERCIAL_SALES);
		\structure\Structure::getConnected()->conf()['vatDebitsOption'] = TRUE;

		$eInvoice = $this->createFinal($this->createSaleWithItems([[12.0, 20.0, new \product\Product(), self::ACCOUNT_ANCILLARY]], withPayment: FALSE));

		$this->assertTrue($eInvoice['mentionCashChargeability'], 'la mention reste, l\'option ne vaut que pour les services');

	}

	/** B7-CL-06 : la structure n'a pas déclaré d'activité annexe. */
	public function testWithoutTheAncillaryActivityNoMention(): void {

		$this->createAncillaryAccount(self::ACCOUNT_ANCILLARY, \account\Account::COMMERCIAL_SALES);
		$this->setAncillary(FALSE, NULL);

		$eInvoice = $this->createFinal($this->createSaleWithItems([[12.0, 20.0, new \product\Product(), self::ACCOUNT_ANCILLARY]], withPayment: FALSE));

		$this->assertFalse($eInvoice['mentionCashChargeability'], 'aucune mention');

	}

	/** Une structure hors du régime simplifié agricole n'a pas d'annexe rattachée. */
	public function testOutsideTheAgriculturalRegimeNoMention(): void {

		$this->createAncillaryAccount(self::ACCOUNT_ANCILLARY, \account\Account::COMMERCIAL_SALES);

		// Décor : même raison que setUp()
		\financialYear\FinancialYear::model()
			->whereStartDate('>=', '2026-01-01')
			->update(['vatSystem' => \financialYear\FinancialYear::REEL_SIMPLIFIE]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eInvoice = $this->createFinal($this->createSaleWithItems([[12.0, 20.0, new \product\Product(), self::ACCOUNT_ANCILLARY]], withPayment: FALSE));

		$this->assertFalse($eInvoice['mentionCashChargeability'], 'aucune mention au réel simplifié');

	}

	/**
	 * B7-CL-07 : la catégorie de l'exercice de la date de la facture fait foi.
	 *
	 * Un compte créé ou rangé sur un exercice gagne aussi les exercices antérieurs encore ouverts
	 * (`AccountLib::create()`, `propagateIncomeCategory()`) : un compte rangé en 2027 et pas en 2026 n'existe que
	 * si 2026 est clos quand on le range.
	 */
	public function testTheExerciseOfTheDateDecides(): void {

		// Décor : la clôture du produit exige un exercice prêt à clore, que F1 n'est pas ; le cas ne lit que l'état
		// qui arrête la recopie, et la transaction de la méthode le rend tel quel
		\financialYear\FinancialYear::model()
			->whereId($this->financialYearByYear('2026')['id'])
			->update(['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => '2027-03-31']);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->createAncillaryAccount(self::ACCOUNT_ANCILLARY_2027, \account\Account::COMMERCIAL_SALES, $this->financialYearByYear('2027'));

		$items = [[12.0, 20.0, new \product\Product(), self::ACCOUNT_ANCILLARY_2027]];

		$this->assertFalse($this->createFinal($this->createSaleWithItems($items, withPayment: FALSE), self::DATE)['mentionCashChargeability'], 'datée de 2026, où le compte n\'est pas rangé : aucune mention');
		$this->assertTrue($this->createFinal($this->createSaleWithItems($items, withPayment: FALSE), '2027-01-15')['mentionCashChargeability'], 'datée de 2027, où il l\'est : la mention');

	}

	/** B7-CL-08 : un acompte puis sa facture finale calculent chacun leur mention. */
	public function testADepositAndItsFinalEachCarryTheMention(): void {

		$this->createAncillaryAccount(self::ACCOUNT_ANCILLARY, \account\Account::COMMERCIAL_SALES);

		$eSale = $this->createSaleWithItems([[12.0, 20.0, new \product\Product(), self::ACCOUNT_ANCILLARY]], withPayment: FALSE);
		$ePayment = $this->createPayment($eSale, 5.0, $this->getMethodTransfer());

		$eInvoiceDeposit = $this->createInvoiceDeposit($eSale, $ePayment);

		$this->assertEquals(Invoice::DEPOSIT, $eInvoiceDeposit['profile'], 'l\'acompte est créé');
		$this->assertTrue($eInvoiceDeposit['mentionCashChargeability'], 'l\'acompte porte la mention');

		// Une finale refuse un acompte encore à générer (handleDepositsBeforeCreate())
		$this->setInvoiceGenerated($eInvoiceDeposit);

		$eInvoiceFinal = $this->createFinal($eSale);

		$this->assertEquals([$eInvoiceDeposit['id']], $eInvoiceFinal['deposits'], 'la finale reprend bien l\'acompte');
		$this->assertTrue($eInvoiceFinal['mentionCashChargeability'], 'et calcule sa propre mention');

	}

	/**
	 * Un abonnement vend chacun des produits de son contenu, que sa ligne porte sous le produit de l'offre : son acompte
	 * porte la mention dès qu'un produit est un bien de l'annexe (`Item::getAccountShares()`), et des légumes seuls non.
	 */
	public function testASubscriptionIsJudgedOnItsContent(): void {

		$this->createAncillaryAccount(self::ACCOUNT_ANCILLARY, \account\Account::COMMERCIAL_SALES);

		$eProductJam = $this->createProduct('Confiture du panier');
		$eProductJam['privateAccountNumber'] = self::ACCOUNT_ANCILLARY;
		$eProductJam['proAccountNumber'] = self::ACCOUNT_ANCILLARY;
		\product\ProductLib::update($eProductJam, ['privateAccountNumber', 'proAccountNumber']);

		$eProductLeek = $this->createProduct('Poireaux du panier');

		foreach([
			'de la confiture parmi les légumes' => [[[$eProductLeek, 20.00, 5.5], [$eProductJam, 10.00, 5.5]], TRUE],
			'des légumes seuls' => [[[$eProductLeek, 30.00, 5.5]], FALSE],
		] as $case => [$content, $mention]) {

			$eSale = $this->createPassSaleWithContent([[31.65, 5.5]], $content);

			// Sans build() : la vente quitte son abonnement le temps du règlement, que `\pass\PassLib::invoiceOnPayment()`
			// facturerait lui-même
			Sale::model()->update($eSale, ['pass' => new \pass\Pass()]);
			$ePayment = $this->createPayment(SaleLib::getById($eSale['id']), 10.0, $this->getMethodTransfer());
			Sale::model()->update($eSale, ['pass' => $eSale['pass']]);

			$this->assertEquals($mention, $this->createInvoiceDeposit($eSale, $ePayment)['mentionCashChargeability'], $case);

		}

	}

	/**
	 * La file de la SAS (`Subscription.l.php`, `Statement.l.php`) et la formation (`Billing.l.php`) créent des factures
	 * avec TVA sans structure connectée : la porte lit `Structure::getConnected()`, qui lèverait. Le calcul est éprouvé
	 * par `fillFinalForCreate()`, le seul morceau de la création qui l'appelle, pour ne pas faire dépendre le cas de
	 * tout ce que `create()` écrit autour.
	 */
	public function testWithoutAConnectedStructureNothingIsRaised(): void {

		$this->createAncillaryAccount(self::ACCOUNT_ANCILLARY, \account\Account::COMMERCIAL_SALES);

		$eSale = $this->createSaleWithItems([[12.0, 20.0, new \product\Product(), self::ACCOUNT_ANCILLARY]], withPayment: FALSE);
		$cSale = SaleLib::getAcceptedForInvoice($eSale['customer'], [$eSale['id']]);

		$eStructureConnected = \structure\Structure::getConnected();

		foreach([
			'sans structure connectée' => NULL,
			'une autre structure connectée' => new \structure\Structure(['id' => PHP_INT_MAX]),
		] as $label => $eStructureOther) {

			// Ce que create() pose avant fillFinalForCreate()
			$eInvoice = $this->buildFinal($cSale, self::DATE);
			$eInvoice->merge([
				'deposits' => [],
				'paymentDepositAmount' => NULL,
				'nature' => NULL,
				'organic' => FALSE,
				'conversion' => FALSE,
			]);

			if($eStructureOther === NULL) {
				\structure\Structure::resetConnected();
			} else {
				\structure\Structure::setConnected($eStructureOther);
			}

			try {
				InvoiceLib::fillFinalForCreate($eInvoice, $cSale);
			} finally {
				\structure\Structure::setConnected($eStructureConnected);
			}

			$this->assertTrue($eInvoice['hasVat'], $label.' : la facture a de la TVA, sans quoi le cas n\'éprouverait rien');
			$this->assertFalse($eInvoice['mentionCashChargeability'], $label.' : rien ne lève, et aucune mention');

		}

	}

	/** La case de l'activité annexe et la date de la lettre, en mémoire où `ConfigurationLib::getByStructure()` les mémoïse. */
	private function setAncillary(bool $hasAncillaryActivity, ?string $informedAt): void {

		$eConfiguration = \structure\Structure::getConnected()->conf(\account\Configuration::class);

		$eConfiguration['hasAncillaryActivity'] = $hasAncillaryActivity;
		$eConfiguration['ancillaryTaxOfficeInformedAt'] = $informedAt;

	}

	/**
	 * Un sous-compte de l'annexe, recopié par `AccountLib::create()` sur les exercices qui suivent. Hors build(),
	 * qui refuse une catégorie hors de la porte web : le cas pose la catégorie que le plan de comptes aurait
	 * enregistrée, pas le geste qui l'enregistre, éprouvé par `account/AncillaryCategory`.
	 */
	private function createAncillaryAccount(string $class, string $incomeCategory, \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): void {

		$eAccount = new \account\Account([
			'financialYear' => $eFinancialYear->notEmpty() ? $eFinancialYear : $this->financialYearByYear('2026'),
			'class' => $class,
			'description' => 'Activité annexe du décor '.$class,
			'visible' => TRUE,
			'status' => \account\Account::ACTIVE,
			'incomeCategory' => $incomeCategory,
			// SPECIAL(user) ne se peuple pas hors session web
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		\account\AccountLib::create($eAccount);

	}

	/** La facture finale telle que la page la construit : ses ventes viennent du `build()` de `sales`. */
	private function buildFinal(\Collection $cSale, string $date): Invoice {

		$this->assertDecorPresent($cSale->notEmpty(), 'la vente du décor est facturable (SaleLib::getAcceptedForInvoice())');

		$eInvoice = InvoiceLib::getNew($this->getStructureFull(), Invoice::FINAL);

		$eInvoice->merge([
			'customer' => CustomerLib::getById($cSale->first()['customer']['id']),
			'status' => Invoice::DRAFT,
			'date' => $date,
			'cSale' => $cSale,
			'sales' => $cSale->getIds(),
		]);

		return $eInvoice;

	}

	private function createFinal(Sale $eSale, string $date = self::DATE): Invoice {

		$eInvoice = $this->buildFinal(SaleLib::getAcceptedForInvoice($eSale['customer'], [$eSale['id']]), $date);

		InvoiceLib::create($eInvoice);

		return InvoiceLib::getById($eInvoice['id']);

	}

}
