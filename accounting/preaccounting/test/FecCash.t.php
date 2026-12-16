<?php
namespace preaccounting;

/**
 * Génération FEC des caisses (FecCashLib), en trésorerie sur la structure du décor.
 *
 * Chaque cas (source × type × TVA) pose sa ligne de caisse dans le cahier du décor, l'importe au livre
 * journal par le chemin de l'écran de précomptabilité, régénère ses écritures FEC et vérifie :
 *   - équilibre débit = crédit (comptabilité à l'engagement) ;
 *   - total des écritures = montant TTC de la ligne ;
 *   - le montant de TVA des lignes 445* = ligne.vat (et aucune ligne TVA si vat = 0) ;
 *   - concordance compte par compte avec les journal\Operation portant le même hash : ce que l'import
 *     a écrit, l'export le retrouve (non-régression forte).
 *
 * Les lignes étaient empruntées à la copie de production (quinze opérations réelles de #7) : un
 * rechargement ou une saisie dans le produit les déplaçait. Elles sont posées ici, avec les mêmes
 * montants, dans la transaction de la méthode.
 *
 * Le mode « livre des recettes » (isCashReceipts) s'écrit sur l'exercice du jour, dans la transaction,
 * plutôt que de basculer le cache en mémoire : c'est en base que l'export lit le régime.
 *
 * Lancement : dev/test package=preaccounting file=FecCash
 */
class FecCashTest extends FecFixtureTest {

	const ACCOUNTING_TYPE = \financialYear\FinancialYear::CASH;

	// -------------------------------------------------------------------------
	// Cas par source
	// -------------------------------------------------------------------------

	/** Un versement du cahier vers la banque, constaté depuis le mouvement bancaire. */
	public function testBankCashflowDebit(): void {

		$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, 110.00, 'Versement du décor FEC');

		$this->checkCaseCash($this->createCash(\cash\Cash::BANK_CASHFLOW, \cash\Cash::DEBIT, 110.00, ['cashflow' => $eCashflow]));

	}

	/** Un retrait de la banque vers le cahier. */
	public function testBankCashflowCredit(): void {

		$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 380.00, 'Retrait du décor FEC');

		$this->checkCaseCash($this->createCash(\cash\Cash::BANK_CASHFLOW, \cash\Cash::CREDIT, 380.00, ['cashflow' => $eCashflow]));

	}

	/** Un versement saisi à la main, sur le compte bancaire du cahier. */
	public function testBankManual(): void {

		$this->checkCaseCash($this->createCash(\cash\Cash::BANK_MANUAL, \cash\Cash::DEBIT, 400.00, ['accountNumber' => $this->getRegister()['bankAccountNumber']]));

	}

	/** Un prélèvement privé d'une société : le produit exige le compte courant de l'associé avant l'import. */
	public function testPrivate(): void {

		if($this->requireAssociateAccount() === FALSE) {
			return;
		}

		$this->checkCaseCash($this->createCash(\cash\Cash::PRIVATE, \cash\Cash::DEBIT, 50.00, ['accountNumber' => $this->getAssociateAccount()['class']]));

	}

	/**
	 * Le même prélèvement sans compte : l'export retombe sur la classe des associés, la structure hôte
	 * étant une société, et l'import l'écarte tant que l'associé n'est pas nommé.
	 */
	public function testPrivateWithoutAccountFallsBackToAssociateClass(): void {

		$eCash = $this->createCash(\cash\Cash::PRIVATE, \cash\Cash::DEBIT, 50.00);

		$this->assertTrue($eCash['accountNumber'] === NULL, 'la ligne privée d\'une société ne reçoit aucun compte à sa création');

		$fec = $this->generateCash($eCash);
		$aggregated = $this->aggregateFec($fec);

		$this->assertEquals(50.00, $this->totals($fec)['debit'], 'total débit = TTC');
		$this->assertTrue(isset($aggregated[\account\AccountLabelLib::pad(\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS)]), 'la contrepartie est la classe des associés : '.implode(', ', array_keys($aggregated)));

		$this->importCash();

		$this->assertTrue($this->getCashForFec($eCash['id'])['accountingHash'] === NULL, 'l\'import écarte la ligne privée sans associé nommé');

	}

	/**
	 * Le même prélèvement daté hors de tout exercice, que l'export atteint sur une période libre : aucun exercice
	 * ne dit la forme juridique, donc ni le compte de l'exploitant ni celui des associés. La ligne manque son
	 * compte comme une opération diverse qui n'en porte pas, au lieu de partir au FEC sur une contrepartie vide.
	 */
	public function testPrivateWithoutAccountOutsideFinancialYearIsMissing(): void {

		$startDate = \financialYear\FinancialYearLib::getAll()->getColumn('startDate');
		$date = date('Y-m-d', strtotime(min($startDate).' -1 day'));

		$eCash = $this->createCash(\cash\Cash::PRIVATE, \cash\Cash::DEBIT, 50.00, ['date' => $date]);

		$this->assertTrue($eCash['accountNumber'] === NULL, 'la ligne privée ne porte aucun compte');

		$fecCashLib = new FecCashLib(
			$this->getAccounts(),
			eStructure: $this->eStructure,
			search: $this->getSearch(),
			cCash: new \Collection([$eCash]),
		);

		[$fec, ] = $fecCashLib->generate();

		$this->assertEquals([], $fec, 'aucune écriture ne part sans contrepartie');
		$this->assertEquals([FecLib::MISSING_CASH_ACCOUNT => FecLib::MISSING_CASH_ACCOUNT], $fecCashLib->getMissingByCash()[$eCash['id']]['reasons'] ?? [], 'la ligne est signalée sans compte');

	}

	public function testOtherDebit(): void {

		$this->checkCaseCash($this->createCashWithVat(\cash\Cash::OTHER, \cash\Cash::DEBIT, 0.54, 0.0, \account\AccountSetting::CHARGES_OTHER_CLASS));

	}

	public function testOtherCredit(): void {

		$this->checkCaseCash($this->createCashWithVat(\cash\Cash::OTHER, \cash\Cash::CREDIT, 30.00, 0.0, (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS));

	}

	/** Un écart de caisse : `CashLib::createBalance()` pose lui-même le compte de charge sur un cahier à comptes. */
	public function testBalance(): void {

		$this->checkCaseCash($this->createCash(\cash\Cash::BALANCE, \cash\Cash::DEBIT, 135.05));

	}

	public function testBuyManualWithVat(): void {

		$this->checkCaseCash($this->createCashWithVat(\cash\Cash::BUY_MANUAL, \cash\Cash::DEBIT, 57.51, 20.0, self::ACCOUNT_PURCHASE));

	}

	public function testBuyManualWithoutVat(): void {

		$this->checkCaseCash($this->createCashWithVat(\cash\Cash::BUY_MANUAL, \cash\Cash::DEBIT, 380.00, 0.0, self::ACCOUNT_PURCHASE));

	}

	public function testSellManualWithVat(): void {

		$this->checkCaseCash($this->createCashWithVat(\cash\Cash::SELL_MANUAL, \cash\Cash::CREDIT, 115.00, 5.5, self::ACCOUNT_SALE));

	}

	public function testSellManualWithoutVat(): void {

		$this->checkCaseCash($this->createCashWithVat(\cash\Cash::SELL_MANUAL, \cash\Cash::CREDIT, 50.00, 0.0, self::ACCOUNT_SALE));

	}

	/** L'encaissement d'une facture (generateSellingLines) : le règlement de la vente est passé à sa facture. */
	public function testSellInvoice(): void {

		$eSale = $this->createSaleWithItems([[48.70, 5.5]]);
		$eInvoice = $this->createInvoice($eSale);
		$ePayment = \payment\PaymentLib::getById($eSale['cPayment']->first()['id']);

		$this->assertTrue($ePayment['invoice']->notEmpty() and $ePayment['invoice']->is($eInvoice), 'le règlement de la vente est porté par sa facture');

		$this->checkCaseCash($this->createCashSelling($eInvoice, $ePayment, 48.70, 5.5));

	}

	/** L'encaissement d'une vente (generateSellingLines), à 20 %, réglée en deux fois : la ligne porte un des deux règlements. */
	public function testSellSale(): void {

		$this->checkCaseCash($this->createCashSellSale());

	}

	/**
	 * Ventilation marché (generateMarketLines) : la ligne porte le règlement groupé du marché, et c'est
	 * la clôture du marché, postérieure à NEW_MARKET_CASH_VENTILATION_FROM, qui ouvre ce chemin.
	 */
	public function testSellSaleMarket(): void {

		$eCash = $this->createCashMarket();

		$this->assertTrue($eCash['sale']['closedAt'] > PreaccountingSetting::NEW_MARKET_CASH_VENTILATION_FROM, 'le marché du décor est clos après la bascule de ventilation');

		$this->checkCaseCash($eCash);

	}

	/** Source « initial » : non gérée par le switch, aucune ligne générée. */
	public function testInitialProducesNothing(): void {

		$eCash = $this->getCashForFec(\cash\CashLib::getInitialByRegister($this->getRegister())['id']);

		$this->assertEquals(\cash\Cash::INITIAL, $eCash['source'], 'la première ligne du cahier est son solde initial');
		$this->assertEquals(0, count($this->generateCash($eCash)), 'le solde initial ne génère aucune ligne');

	}

	// -------------------------------------------------------------------------
	// Vente surpayée : où atterrit le trop-perçu
	//
	// Le cas nominal est traité à l'import en caisse, qui scinde le règlement en deux
	// opérations : la vente et le trop-perçu à 0 % de TVA. Ne reste ici que le cas d'un
	// surpaiement survenu APRÈS, sur une ligne déjà créée pour le montant entier du règlement :
	// le trop-perçu n'a alors aucune contrepartie et doit être logé, en charge / produit
	// s'il est mineur, en compte d'attente au-delà du seuil de la structure.
	//
	// La ligne de 100,00 sur une vente de 200,00 réglée en deux fois sert de base : on
	// gonfle paymentAmount en mémoire pour rendre la vente surpayée.
	// -------------------------------------------------------------------------

	/** Trop-perçu au-delà du seuil de rapprochement : compte d'attente, décision forcée à la clôture. */
	public function testOverpaidOverThresholdGoesToWaitingAccount(): void {

		$this->checkOverpaid(50.00, \account\AccountSetting::WAITING_ACCOUNT_SUBCLASS);

	}

	/** Trop-perçu sous le seuil : produit divers, soldé sans intervention. */
	public function testOverpaidUnderThresholdGoesToProduct(): void {

		$this->checkOverpaid(2.00, \account\AccountSetting::PRODUCT_OTHER_CLASS);

	}

	/**
	 * Ligne déjà scindée à l'import en caisse : elle ne porte plus que la part vendue, le
	 * trop-perçu vit dans une opération séparée. Aucune ligne d'écart ne doit s'y ajouter,
	 * sinon il serait comptabilisé deux fois.
	 */
	public function testOverpaidAlreadySplitAddsNothing(): void {

		$eCash = $this->createCashSellSale();

		$price = $eCash['sale']['priceIncludingVat'];
		$eCash['sale']['paymentAmount'] = round($price + 50.00, 2);

		// Ce que la scission aurait laissé dans la ligne : la part vendue du règlement
		$eCash['amountIncludingVat'] = round($eCash['payment']['amountIncludingVat'] * $price / $eCash['sale']['paymentAmount'], 2);

		$fec = $this->generateCash($eCash);
		$totals = $this->totals($fec);

		$this->assertTrue(abs($totals['debit'] - $totals['credit']) <= 0.005, 'ligne scindée équilibrée (D='.$totals['debit'].' C='.$totals['credit'].')');
		$this->assertEquals(round($eCash['amountIncludingVat'], 2), $totals['debit'], 'ligne scindée : débit = TTC de la ligne');

		foreach([\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS, \account\AccountSetting::PRODUCT_OTHER_CLASS] as $class) {
			$this->assertFalse(
				array_key_exists(\account\AccountLabelLib::pad((string)$class), $this->aggregateFec($fec)),
				'ligne scindée : aucune ligne '.$class
			);
		}

	}

	public function testMarketOverpaymentSplitGoesToItsAccount(): void {

		$eCash = $this->createCashMarket();

		$this->assertEquals(\selling\Sale::MARKET, $eCash['sale']['profile'], 'la ligne est rattachée à une vente de marché');

		// Ce que cash\SuggestionLib::importCreateFromRatios() pose pour le trop-perçu d'un marché
		$eCash['amountIncludingVat'] = 3.36;
		$eCash['amountExcludingVat'] = 3.36;
		$eCash['vat'] = 0.0;
		$eCash['vatRate'] = 0.0;
		$eCash['accountNumber'] = (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS;

		$fec = $this->generateCash($eCash);
		$totals = $this->totals($fec);

		$this->assertTrue(abs($totals['debit'] - $totals['credit']) <= 0.005, 'trop-perçu de marché équilibré (D='.$totals['debit'].' C='.$totals['credit'].')');
		$this->assertEquals(-3.36, $this->aggregateFec($fec)[\account\AccountLabelLib::pad((string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS)] ?? NULL, 'trop-perçu de marché au crédit du 471');

	}

	private function checkOverpaid(float $overpayment, string|int $expectedClass): void {

		$eCash = $this->createCashSellSale();

		$eCash['sale']['paymentAmount'] = round($eCash['sale']['priceIncludingVat'] + $overpayment, 2);

		$fec = $this->generateCash($eCash);
		$totals = $this->totals($fec);

		// L'écriture reste équilibrée et la contrepartie de trésorerie garde le montant de la ligne
		$this->assertTrue(abs($totals['debit'] - $totals['credit']) <= 0.005, 'surpayé équilibré (D='.$totals['debit'].' C='.$totals['credit'].')');
		$this->assertEquals(round($eCash['amountIncludingVat'], 2), $totals['debit'], 'surpayé : débit = TTC de la ligne');

		// Part du trop-perçu revenant à ce règlement, logée sur le compte attendu
		$expected = round($eCash['amountIncludingVat'] * $overpayment / $eCash['sale']['paymentAmount'], 2);
		$gap = $this->aggregateFec($fec)[\account\AccountLabelLib::pad((string)$expectedClass)] ?? NULL;

		$this->assertTrue($gap !== NULL, 'surpayé : ligne '.$expectedClass.' présente');
		$this->assertTrue(abs(abs($gap) - $expected) <= 0.01, 'surpayé : ligne '.$expectedClass.' = '.$expected.' (obtenu '.abs($gap ?? 0).')');

	}

	// -------------------------------------------------------------------------
	// Mode « livre des recettes » (isCashReceipts) : la contrepartie caisse disparaît
	// -------------------------------------------------------------------------

	public function testCashReceiptsDropsCashCounterpart(): void {

		$eCash = $this->createCashSellSale();

		// Référence à l'engagement : la contrepartie caisse (un seul côté débit) vaut le TTC.
		$totalsAccrual = $this->totals($this->generateCash($eCash));
		$this->assertEquals(round($eCash['amountIncludingVat'], 2), $totalsAccrual['debit'], 'engagement : débit = TTC');

		$this->setAccountingMode(\financialYear\FinancialYear::CASH_RECEIPTS);

		$totals = $this->totals($this->generateCash($eCash));

		// En recettes, generateSellingLines n'émet PAS la ligne de caisse :
		// il ne reste que produits + TVA, tous du même côté (crédit pour un encaissement).
		$this->assertEquals(0.0, $totals['debit'], 'recettes : aucune contrepartie caisse au débit');
		$this->assertEquals(round($eCash['amountIncludingVat'], 2), $totals['credit'], 'recettes : produits + TVA = TTC');

	}

	// -------------------------------------------------------------------------
	// Cœur de vérification
	// -------------------------------------------------------------------------

	private function checkCaseCash(\cash\Cash $eCash): void {

		$this->assertTrue($eCash->notEmpty(), 'la ligne de caisse est posée');

		$this->importCash();

		$eCash = $this->getCashForFec($eCash['id']);
		$id = $eCash['id'];

		$fec = $this->generateCash($eCash);
		$this->assertTrue(count($fec) > 0, 'ligne #'.$id.' génère des lignes');

		$ttc = round($eCash['amountIncludingVat'], 2);
		$totals = $this->totals($fec);

		// Équilibre + total = TTC (les deux côtés valent le TTC en comptabilité à l'engagement)
		$this->assertTrue(abs($totals['debit'] - $totals['credit']) <= 0.005, 'ligne #'.$id.' équilibrée (D='.$totals['debit'].' C='.$totals['credit'].')');
		$this->assertEquals($ttc, $totals['debit'], 'ligne #'.$id.' total débit = TTC');
		$this->assertEquals($ttc, $totals['credit'], 'ligne #'.$id.' total crédit = TTC');

		// TVA : somme des lignes 445* ≈ ligne.vat (0 si pas de TVA, donc aucune ligne 445*).
		// Tolérance 1 centime : en multi-TVA/multi-comptes (marché), l'arrondi par compte
		// peut décaler la somme TVA d'un centime, absorbé côté HT (total = TTC préservé).
		$vat = round($eCash['vat'] ?? 0, 2);
		$this->assertTrue(abs($vat - $this->vatTotal($fec)) <= 0.01, 'ligne #'.$id.' TVA ≈ ligne.vat (ligne '.$vat.' vs FEC '.$this->vatTotal($fec).')');

		$this->assertMatchesJournal($eCash, $fec);

	}

	// -------------------------------------------------------------------------
	// Décor propre au fichier
	// -------------------------------------------------------------------------

	/** Une vente de 200,00 à 20 %, réglée en deux fois, dont la ligne de caisse porte le premier règlement. */
	private function createCashSellSale(): \cash\Cash {

		$eSale = $this->createSaleWithItems([[200.00, 20.0]], withPayment: FALSE);

		$ePayment = $this->createPayment($eSale, 100.00);
		$this->createPayment($eSale, 100.00);

		return $this->createCashSelling(\selling\SaleLib::getById($eSale['id']), $ePayment, 100.00, 20.0);

	}

	/** Un marché clos de deux ventes de caisse à 5,5 %, dont la ligne porte le règlement groupé. */
	private function createCashMarket(): \cash\Cash {

		$eSaleMarket = $this->createMarket([100.00, 114.85], \Clock::date(), $this->getMethod());
		$this->setMarketItemsAccount($eSaleMarket);

		$ePaymentGroup = $this->getMarketPaymentGroup($eSaleMarket);

		$this->assertTrue($ePaymentGroup->notEmpty(), 'la clôture du marché a fait naître son règlement groupé');

		return $this->createCashSelling($eSaleMarket, $ePaymentGroup, 214.85, 5.5);

	}

}
?>
