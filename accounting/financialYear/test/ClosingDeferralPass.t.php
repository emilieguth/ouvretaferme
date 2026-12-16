<?php
namespace financialYear;

/**
 * La clôture d'un exercice qui porte une souscription d'abonnement : la vente de souscription porte toutes les
 * livraisons, et la clôture n'en garde dans l'exercice que la part des livraisons faites au dernier jour (CGI, art. 38,
 * 2 bis ; PCG 1214-41 et 1214-48).
 *
 * - entrée en comptabilité par sa facture, la part des livraisons qui restent part au 487 ;
 * - pas encore entrée, sa facture datée après ou absente, la part livrée se constate au 4181 ;
 * - en trésorerie, la part livrée moins ce qui est réglé au dernier jour est une créance ;
 * - au livre des recettes, rien.
 *
 * Les valeurs sont posées à la main dans le plan du lot (S1-c, points 9 et 10) : 10 livraisons, 110,00 € TTC à 5,5 %,
 * soit 104,27 € HT et 5,73 € de TVA.
 *
 * L'abonnement est écrit directement en base : la comptabilité ne lit que `Pass.sale`, `Pass.deliveries`, `Sale.pass`
 * et l'état et la date des livraisons, et la souscription par `PassLib::subscribe()` exige le catalogue et l'offre
 * d'une structure ouverte aux abonnements (`PassSetting::isActive()`), que le décor de la comptabilité n'a pas. Les
 * tests du paquet `pass` éprouvent la souscription elle-même.
 *
 * Lancement : dev/test package=financialYear file=ClosingDeferralPass
 */
class ClosingDeferralPassTest extends \preaccounting\FecFixtureTest {

	const LEGAL_CATEGORY_GAEC = \structure\StructureSetting::CATEGORIE_GAEC;

	/** Facturée dans l'exercice, 4 livraisons faites sur 10 : 6 dixièmes du HT au 487, rien en FAE. */
	public function testInvoicedAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSale(10, 4, $hasVat);
			$eInvoice = $this->createInvoice($eSale);

			$deferral = $this->findDeferral($eSale);
			$accrual = $this->findAccrual($eSale);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([NULL, NULL], [$deferral, $accrual], $label.' : rien au livre des recettes');
				return;
			}

			$this->assertEquals(NULL, $accrual, $label.' : entrée par sa facture, pas de FAE');
			$this->assertEquals(
				[ClosingDeferralLib::SOURCE_PASS, $eInvoice['number'], $hasVat ? 62.56 : 66.00, 6, 10],
				[$deferral['source'], $deferral['document'], $deferral['amountExcludingVat'], $deferral['deliveriesRemaining'], $deferral['deliveriesTotal']],
				$label.' : la part des 6 livraisons qui restent'
			);

		});

	}

	/** Sans facture ni empreinte, 4 livraisons sur 10 : la part livrée en FAE, rien au 487. */
	public function testNotEnteredAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSale(10, 4, $hasVat);

			$deferral = $this->findDeferral($eSale);
			$accrual = $this->findAccrual($eSale);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([NULL, NULL], [$deferral, $accrual], $label.' : rien au livre des recettes');
				return;
			}

			$this->assertEquals(NULL, $deferral, $label.' : pas entrée, rien à reporter');
			$this->assertEquals(
				$hasVat ? [44.00, 41.71, 2.29] : [44.00, 44.00, 0.0],
				[$accrual['amountIncludingVat'], $accrual['amountExcludingVat'], $accrual['vat']],
				$label.' : 110 × 4 / 10'
			);
			$this->assertEquals(
				[ClosingAccrualLib::SOURCE_PASS, \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS), 4, 10],
				[$accrual['source'], $accrual['counterpartLabel'], $accrual['deliveriesDone'], $accrual['deliveriesTotal']],
				$label.' : au 4181'
			);

		});

	}

	/** Une facture datée après la clôture : la souscription n'est pas entrée, la part livrée va en FAE. */
	public function testInvoicedAfter(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eSale = $this->createPassSale(10, 4);
		$eInvoice = $this->createInvoice($eSale);

		// Sans InvoiceLib : une facture datée après la clôture, que le formulaire refuserait dans le futur
		\selling\Invoice::model()->update($eInvoice, ['date' => $this->dayAfterEnd(5)]);

		$this->assertEquals(NULL, $this->findDeferral($eSale), 'pas de report');
		$this->assertEquals([44.00, $eInvoice['number']], [$this->findAccrual($eSale)['amountIncludingVat'] ?? NULL, $this->findAccrual($eSale)['document'] ?? NULL], 'la FAE sous le numéro de la facture');

	}

	/**
	 * Facturée, 4 livraisons faites sur 10 et 2 annulées : une livraison annulée n'est plus due, son avoir a rendu sa
	 * part (`\pass\PassLib::refund()`). Facturé au plus tard le dernier jour, l'avoir retire les 2 livraisons du report ;
	 * facturé après, elles restent au 487 de l'exercice, que l'avoir n'a pas encore corrigé.
	 */
	public function testCanceledDeliveries(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eSale = $this->createPassSale(10, 4);
		$this->createInvoice($eSale);

		$eSaleCredit = $this->createSaleWithItems([[22.00, 5.5]], ['deliveredAt' => \Clock::date()], withPayment: FALSE);
		$eInvoiceCredit = $this->createInvoice($eSaleCredit);

		// Sans build() : l'avoir d'une livraison annulée naît de `PassLib::refund()`, qui exige une structure ouverte aux
		// abonnements ; la comptabilité n'en lit que le montant négatif, l'origine, l'abonnement et la facture
		\selling\Sale::model()->update($eSaleCredit, [
			'priceIncludingVat' => -22.00,
			'priceExcludingVat' => -20.85,
			'duplicateOf' => $eSale,
			'pass' => $eSale['pass'],
		]);

		// Sans DeliveryLib::cancel() : le cas pose deux livraisons annulées par un avoir facturé à une date choisie
		\pass\Delivery::model()
			->wherePass($eSale['pass'])
			->wherePosition('IN', [9, 10])
			->update(['status' => \pass\Delivery::CANCELED, 'creditNote' => $eSaleCredit]);

		$deferral = $this->findDeferral($eSale);
		$this->assertEquals([4, 10, 41.71], [$deferral['deliveriesRemaining'] ?? NULL, $deferral['deliveriesTotal'] ?? NULL, $deferral['amountExcludingVat'] ?? NULL], 'avoir facturé dans l\'exercice : 4 livraisons restent');

		// Sans InvoiceLib : une facture datée après la clôture, que le formulaire refuserait dans le futur
		\selling\Invoice::model()->update($eInvoiceCredit, ['date' => $this->dayAfterEnd(5)]);

		$this->assertEquals(6, $this->findDeferral($eSale)['deliveriesRemaining'] ?? NULL, 'avoir facturé après la clôture : les 2 livraisons restent au report');

	}

	/** Toutes les livraisons faites : rien au 487 ; aucune faite et pas entrée : rien en FAE. */
	public function testNothingLeft(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eSaleDone = $this->createPassSale(10, 10);
		$this->createInvoice($eSaleDone);

		$eSaleNone = $this->createPassSale(10, 0);

		$this->assertEquals(NULL, $this->findDeferral($eSaleDone), 'toutes livrées, rien à reporter');
		$this->assertEquals(NULL, $this->findAccrual($eSaleNone), 'aucune livrée, rien à constater');

	}

	/** L'avoir d'un abonnement porte `Sale.pass` sans être la vente de souscription : il n'est pas lu. */
	public function testCreditNoteIgnored(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eSale = $this->createPassSale(10, 4);

		$eSaleOther = $this->createSaleWithItems([[110.00, 5.5]], ['deliveredAt' => \Clock::date()], withPayment: FALSE);
		// L'avoir que l'arrêt d'un abonnement posera (S2) porte le même abonnement
		\selling\Sale::model()->update($eSaleOther, ['pass' => $eSale['pass']]);

		$this->assertEquals(NULL, $this->findAccrual($eSaleOther), 'l\'autre vente de l\'abonnement n\'est pas lue');
		$this->assertEquals(44.00, $this->findAccrual($eSale)['amountIncludingVat'] ?? NULL, 'la souscription reste lue');

	}

	/**
	 * En trésorerie, 4 livraisons faites et 20,00 € réglés et importés avant la fin : créance de 24,00 €. Le règlement
	 * payé que rien n'a importé n'est pas dans les comptes, et la créance le compte encore dû (avis du 01/12/2026).
	 */
	public function testCashPartlyPaid(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(FinancialYear::ACCOUNTING);
		$this->setAccountingType(FinancialYear::CASH);
		$this->setHasVat(TRUE);

		$eSale = $this->createPassSale(10, 4);
		$eInvoice = $this->createInvoice($eSale);

		$this->addPaymentReconciled($eInvoice, 20.00);

		$this->assertEquals(44.00, $this->findAccrual($eSale)['amountIncludingVat'] ?? NULL, 'le règlement pas encore importé reste dû');

		$this->import();

		$accrual = $this->findAccrual($eSale);

		$this->assertEquals(
			[ClosingAccrualLib::SOURCE_PASS, 24.00],
			[$accrual['source'] ?? NULL, $accrual['amountIncludingVat'] ?? NULL],
			'la part livrée moins le réglé'
		);
		$this->assertEquals(\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS), $accrual['counterpartLabel'], 'au 4181');

		// Le réglé couvre la part livrée
		$this->addPaymentReconciled($eInvoice, 30.00);
		$this->import();

		$this->assertEquals(NULL, $this->findAccrual($eSale), 'rien quand le réglé couvre la part livrée');

	}

	/** En trésorerie, la facture d'une souscription n'est pas due entière : seule la part livrée l'est. */
	public function testCashInvoiceNotDueWhole(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(FinancialYear::ACCOUNTING);
		$this->setAccountingType(FinancialYear::CASH);
		$this->setHasVat(TRUE);

		$eSale = $this->createPassSale(10, 4);
		$eInvoice = $this->createInvoice($eSale);

		$candidates = array_values(array_filter($this->getAccrualCandidates(), fn(array $candidate) => $candidate['document'] === $eInvoice['number']));

		$this->assertEquals([[ClosingAccrualLib::SOURCE_PASS, 44.00]], array_map(fn(array $candidate) => [$candidate['source'], $candidate['amountIncludingVat']], $candidates), 'la part livrée seule, sous la facture');

	}

	/**
	 * Deux taux sur la même souscription, 110,00 € TTC à 5,5 % et 120,00 € TTC à 20 % : 104,27 + 100,00 = 204,27 € HT
	 * et 5,73 + 20,00 = 25,73 € de TVA. Pas entrée, 4 livraisons sur 10 : 92,00 € TTC, 81,71 € HT, 10,29 € de TVA en FAE.
	 * Facturée, 6 sur 10 restent : 122,56 € HT au 487.
	 */
	public function testTwoRates(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$items = [[110.00, 5.5], [120.00, 20.0]];

		$eSaleNotEntered = $this->createPassSale(10, 4, items: $items);
		$accrual = $this->findAccrual($eSaleNotEntered);

		$this->assertEquals([92.00, 81.71, 10.29], [$accrual['amountIncludingVat'] ?? NULL, $accrual['amountExcludingVat'] ?? NULL, $accrual['vat'] ?? NULL], 'la FAE porte 4 dixièmes de chaque taux');

		$eSaleInvoiced = $this->createPassSale(10, 4, items: $items);
		$this->createInvoice($eSaleInvoiced);

		$deferral = $this->findDeferral($eSaleInvoiced);

		$this->assertEquals([122.56, 122.56], [$deferral['amountExcludingVat'] ?? NULL, round(array_sum($deferral['accounts'] ?? []), 2)], '6 dixièmes du HT des deux taux, ventilés sans écart');

	}

	/**
	 * Deux clôtures à l'engagement. 2026 reporte 62,56 € au 487 pour la souscription facturée, daté du 1er janvier 2027.
	 * En 2027, 4 livraisons de plus : 2 restent, 104,27 × 2 / 10 = 20,85 €, proposés par la pièce du report de 2026. La
	 * souscription facturée en 2026 dont 2026 n'a rien reporté n'est pas reprise.
	 */
	public function testDeferralTwoClosings(): void {

		if($this->requireTwoYears(FinancialYear::ACCRUAL) === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(10, 4);
		$eInvoice = $this->createInvoice($eSale);

		$eSaleNotWritten = $this->createPassSale(10, 4);
		$this->createInvoice($eSaleNotWritten);

		$deferral = $this->findDeferral($eSale);

		$this->writeDeferral([['isChecked' => TRUE] + $deferral]);

		$cDeferral = \journal\DeferralLib::getByFinancialYear($this->getFinancialYear())->find(fn($eDeferral) => $eDeferral['operation']['document'] === $eInvoice['number']);

		$this->assertEquals(
			[[\journal\Deferral::PRODUCT, '2027-01-01', '2027-01-01', 62.56]],
			array_map(fn($eDeferral) => [$eDeferral['type'], $eDeferral['startDate'], $eDeferral['endDate'], $eDeferral['amount']], $cDeferral->getArrayCopy()),
			'le report de 2026, daté du lendemain de la clôture'
		);

		$this->setDone($eSale, [5, 6, 7, 8], '2027-03-01');
		$this->setDone($eSaleNotWritten, [5, 6, 7, 8], '2027-03-01');

		$this->setClock('2027-12-20 10:00:00');

		$deferral = $this->findDeferral($eSale);

		$this->assertEquals(
			[ClosingDeferralLib::SOURCE_PASS, $eInvoice['number'], 20.85, 2, 10],
			[$deferral['source'] ?? NULL, $deferral['document'] ?? NULL, $deferral['amountExcludingVat'] ?? NULL, $deferral['deliveriesRemaining'] ?? NULL, $deferral['deliveriesTotal'] ?? NULL],
			'2027 reporte la part des 2 livraisons qui restent'
		);
		$this->assertEquals(NULL, $this->findDeferral($eSaleNotWritten), 'sans report en 2026, la pièce de 2026 n\'est pas de 2027');

	}

	/**
	 * R7, deuxième tiret : 2026 tenu en trésorerie, la souscription facturée en 2026, 2027 à l'engagement. 2026 n'a
	 * aucun report à reproposer (`getCandidates()` ne rend rien hors engagement), et la pièce de 2026 n'est pas de 2027 :
	 * la clôture de 2027 ne la propose ni au 487 ni en FAE. Écart assumé (`../charte.md`, R7).
	 */
	public function testCashThenAccrual(): void {

		if($this->requireTwoYears(FinancialYear::CASH) === FALSE) {
			return;
		}

		$this->setYear('2027-06-01', FinancialYear::ACCRUAL);

		$eSale = $this->createPassSale(10, 4);
		$this->createInvoice($eSale);

		$this->assertEquals(NULL, $this->findDeferral($eSale), 'en trésorerie, rien au 487');

		$this->setDone($eSale, [5, 6, 7, 8], '2027-03-01');

		$this->setClock('2027-12-20 10:00:00');

		$this->assertEquals([NULL, NULL], [$this->findDeferral($eSale), $this->findAccrual($eSale)], 'la clôture de 2027 ne la propose pas');

	}

	/**
	 * Deux clôtures en trésorerie : 2026 constate la créance de 44,00 € au 4181, que l'ouverture de 2027 extourne. La
	 * clôture de 2027 la repropose cochée, encore due pour les 4 mêmes livraisons, sous la ligne 4181 du groupe de 2026.
	 */
	public function testCashTwoClosingsReversed(): void {

		if($this->requireTwoYears(FinancialYear::CASH) === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(10, 4);

		$accrual = $this->findAccrual($eSale);

		$this->assertEquals(44.00, $accrual['amountIncludingVat'] ?? NULL, '2026 : la part livrée, rien de réglé');

		$this->writeAccrual([['isChecked' => TRUE] + $accrual]);
		$this->closeAndOpen(TRUE);

		$this->setClock('2027-12-20 10:00:00');

		$accrual = $this->findAccrual($eSale);

		$this->assertEquals(
			[TRUE, TRUE, TRUE, 44.00],
			[$accrual['isPrevious'] ?? NULL, $accrual['isPreviousAccrued'] ?? NULL, $accrual['isChecked'] ?? NULL, $accrual['amountIncludingVat'] ?? NULL],
			'constatée en 2026 et extournée, la créance revient cochée'
		);

	}

	/**
	 * La même constatation, l'ouverture de 2027 sans extourne : le 4181 reste aux à-nouveaux, et la clôture de 2027 ne
	 * le constate pas une seconde fois.
	 */
	public function testCashTwoClosingsNotReversed(): void {

		if($this->requireTwoYears(FinancialYear::CASH) === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(10, 4);

		$this->writeAccrual([['isChecked' => TRUE] + $this->findAccrual($eSale)]);
		$this->closeAndOpen(FALSE);

		$this->setClock('2027-12-20 10:00:00');

		$this->assertEquals(NULL, $this->findAccrual($eSale), 'restée au bilan, la créance n\'est pas reproposée');

	}

	/**
	 * Deux souscriptions d'un même client partagent sa ligne au 4181, dont la pièce les cite toutes deux
	 * (`ClosingAccrualUi::getEntryDocument()`) : chacune s'y retrouve à la clôture suivante.
	 */
	public function testCashTwoClosingsSameCustomer(): void {

		if($this->requireTwoYears(FinancialYear::CASH) === FALSE) {
			return;
		}

		$eSaleFirst = $this->createPassSale(10, 4);
		$eSaleSecond = $this->createPassSale(10, 4);

		$this->assertEquals($eSaleFirst['customer']['id'], $eSaleSecond['customer']['id'], 'le même client');

		$candidates = [['isChecked' => TRUE] + $this->findAccrual($eSaleFirst), ['isChecked' => TRUE] + $this->findAccrual($eSaleSecond)];

		$this->assertEquals($eSaleFirst['document'].', '.$eSaleSecond['document'], ClosingAccrualUi::getEntryDocument(['candidates' => $candidates]), 'une seule pièce pour les deux');

		$this->writeAccrual($candidates);
		$this->closeAndOpen(FALSE);

		$this->setClock('2027-12-20 10:00:00');

		$this->assertEquals([NULL, NULL], [$this->findAccrual($eSaleFirst), $this->findAccrual($eSaleSecond)], 'restées au bilan, ni l\'une ni l\'autre n\'est reproposée');

	}

	/** La même ligne partagée, extournée à l'ouverture : les deux reviennent cochées. */
	public function testCashTwoClosingsSameCustomerReversed(): void {

		if($this->requireTwoYears(FinancialYear::CASH) === FALSE) {
			return;
		}

		$eSaleFirst = $this->createPassSale(10, 4);
		$eSaleSecond = $this->createPassSale(10, 4);

		$this->writeAccrual([['isChecked' => TRUE] + $this->findAccrual($eSaleFirst), ['isChecked' => TRUE] + $this->findAccrual($eSaleSecond)]);
		$this->closeAndOpen(TRUE);

		$this->setClock('2027-12-20 10:00:00');

		foreach([$eSaleFirst, $eSaleSecond] as $eSale) {

			$accrual = $this->findAccrual($eSale);

			$this->assertEquals(
				[TRUE, TRUE, TRUE],
				[$accrual['isPrevious'] ?? NULL, $accrual['isPreviousAccrued'] ?? NULL, $accrual['isChecked'] ?? NULL],
				'souscription '.$eSale['document'].' : constatée en 2026 et extournée, elle revient cochée'
			);

		}

	}

	/**
	 * Une facture confirmée n'a son numéro qu'à sa génération : d'ici là, le report de la souscription porte la pièce
	 * de la vente, et la page des reports s'affiche.
	 */
	public function testInvoiceAwaitingNumber(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eSale = $this->createPassSale(10, 4);
		$eInvoice = $this->createInvoice($eSale);

		// Sans InvoiceLib : la facture d'avant sa génération, que createInvoice() numérote aussitôt
		\selling\Invoice::model()->update($eInvoice, ['number' => NULL]);

		$deferral = $this->findDeferral($eSale);

		$this->assertEquals(
			[$eSale['document'], $eInvoice['date'], 62.56],
			[$deferral['document'] ?? NULL, $deferral['documentDate'] ?? NULL, $deferral['amountExcludingVat'] ?? NULL],
			'la pièce de la vente, la date de la facture'
		);

		$this->assertEquals((string)$eSale['document'], ClosingDeferralUi::getEntryDocument($deferral), 'la pièce de la page des reports');

	}

	/**
	 * Une souscription livrée en 2026 et encaissée au cahier le 10 janvier 2027, l'encaissement importé : sa seule
	 * empreinte est datée de 2027. La clôture de 2026 à l'engagement la constate pour sa part livrée, 44,00 € au 4181,
	 * et non pour son montant entier par les ventes passées au cahier après la fin d'exercice.
	 */
	public function testRegisterAfterEnd(): void {

		if($this->requireTwoYears(FinancialYear::ACCRUAL) === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(10, 4);

		$this->setClock('2027-01-10 10:00:00');

		$ePayment = $this->createPayment($eSale, 110.00, $this->getMethod());
		$this->createCashSelling($eSale, $ePayment, 110.00, 5.5);

		$this->setClock('2026-12-20 10:00:00');

		$candidates = array_values(array_filter($this->getAccrualCandidates(), fn(array $candidate) => $candidate['id'] === $eSale['id'] and in_array($candidate['source'], [ClosingAccrualLib::SOURCE_SALE, ClosingAccrualLib::SOURCE_PASS], TRUE)));

		$this->assertEquals([[ClosingAccrualLib::SOURCE_PASS, 44.00]], array_map(fn(array $candidate) => [$candidate['source'], $candidate['amountIncludingVat']], $candidates), 'la part livrée seule, sous l\'abonnement');

	}

	/**
	 * Livre des recettes en 1988, réel à l'engagement en 1989. Le bilan d'entrée de 1989 porte la créance de la part
	 * livrée en 1988, 44,00 €, et la clôture de 1989 ne la constate pas en FAE : 1988 n'est pas de la suite à
	 * l'engagement.
	 */
	public function testBookThenAccrual(): void {

		$this->setAdminOnline();
		$this->setClock('1988-11-10 10:00:00');

		\bank\BankAccountLib::create(new \bank\BankAccount([
			'description' => 'Compte bancaire du décor 1988',
			'accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS,
		]));

		$financialYears = [];

		foreach([[1988, FinancialYear::MICRO_BA, FinancialYear::CASH_RECEIPTS, FinancialYear::CASH], [1989, FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::ACCOUNTING, FinancialYear::ACCRUAL]] as [$year, $taxSystem, $accountingMode, $accountingType]) {

			$eFinancialYear = FinancialYearLib::initializeFirst($this->eStructure, [
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'taxSystem' => $taxSystem,
				'accountingMode' => $accountingMode,
				'accountingType' => $accountingType,
				'plan' => FinancialYear::AGRICULTURAL,
				'legalCategory' => self::LEGAL_CATEGORY_GAEC,
			], origin: 'onboarding');

			$financialYears[] = FinancialYear::model()->select(FinancialYear::getSelection())->whereId($eFinancialYear['id'])->get();

		}

		FinancialYearLib::deleteCache($this->eStructure);

		[$eFinancialYearBook, $eFinancialYearReal] = $financialYears;

		$eSale = $this->createPassSale(10, 4);

		// Le livre clos, comme ClosingLib le laisse : la clôture d'un livre n'écrit rien que l'ouverture lise
		FinancialYear::model()->update($eFinancialYearBook, ['status' => FinancialYear::CLOSE, 'closeDate' => \Clock::date()]);
		$eFinancialYearBook['status'] = FinancialYear::CLOSE;
		FinancialYearLib::deleteCache($this->eStructure);

		$cOperation = EntryBalanceLib::getProposal($eFinancialYearBook, $eFinancialYearReal)
			->find(fn($eOperation) => $eOperation['entryRule'] === EntryBalanceLib::RULE_RECEIVABLE and $eOperation['document'] === $eSale['document']);

		$this->assertEquals([[\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS), \journal\Operation::DEBIT, 44.00]], array_map(fn($eOperation) => [$eOperation['accountLabel'], $eOperation['type'], $eOperation['amount']], $cOperation->getArrayCopy()), 'le bilan d\'entrée porte la part livrée encore due, au 4181');

		$this->setClock('1989-12-20 10:00:00');

		$this->assertEquals(NULL, $this->findAccrual($eSale), '1989 ne la constate pas en FAE');

	}

	/** L'import des règlements de factures du mois, qui fait entrer en produit le règlement rapproché. */
	private function import(): void {

		$this->setAdminOnline();

		\preaccounting\ImportLib::do($this->getStructureAccounting(), 'invoice', substr(\Clock::date(), 0, 7).'-01', $this->getRegister(), \invoicing\Invoicing::OUT);

	}

	/**
	 * Les exercices 2026 et 2027 de la structure de référence, contigus, sous la même tenue, le jour posé en 2026 et la
	 * structure assujettie.
	 */
	private function requireTwoYears(string $accountingType): bool {

		$this->setClock('2026-11-16 10:00:00');

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		if(
			$this->assertDecorPresent($this->getFinancialYear()['endDate'] === '2026-12-31', 'un exercice 2026 de la structure de référence, clos au 31/12') === FALSE or
			$this->assertDecorPresent(FinancialYearLib::getFinancialYearForDate('2027-12-31', FinancialYearLib::getAll())['startDate'] === '2027-01-01', 'un exercice 2027 de la structure de référence, contigu') === FALSE
		) {
			return FALSE;
		}

		$this->setYear('2026-06-01', $accountingType);
		$this->setYear('2027-06-01', $accountingType);
		$this->setHasVat(TRUE);

		return TRUE;

	}

	/** La tenue de l'exercice qui porte le jour, à l'engagement ou en trésorerie, toujours en comptabilité. */
	private function setYear(string $date, string $accountingType): void {

		FinancialYear::model()
			->whereStartDate('<=', $date)
			->whereEndDate('>=', $date)
			->update(['accountingType' => $accountingType, 'accountingMode' => FinancialYear::ACCOUNTING]);

		FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Des livraisons de l'abonnement de la vente faites à une date, par leur rang. */
	private function setDone(\selling\Sale $eSale, array $positions, string $date): void {

		// Sans DeliveryLib::done() : le cas pose l'état fait à une date, que done() daterait du jour du geste
		\pass\Delivery::model()
			->wherePass($eSale['pass'])
			->wherePosition('IN', $positions)
			->update(['status' => \pass\Delivery::DONE, 'date' => $date]);

	}

	/** Le geste de la page des reports : le groupe des seules candidates données. */
	private function writeDeferral(array $selected): void {

		$eFinancialYear = $this->getFinancialYear();
		$cAccount = $this->getAccountPlan();

		ClosingDeferralLib::writeEntry(
			$eFinancialYear,
			ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_DEFERRAL, ReconciliationLib::CHECK_DEFERRAL),
			$selected,
			ClosingDeferralLib::getEntryLines($selected, $cAccount, $eFinancialYear),
			FinancialYearUi::getReconciliationDescription(ReconciliationLib::CHECK_DEFERRAL, $eFinancialYear)
		);

	}

	/** Le geste de la page des créances et dettes : le groupe des seules candidates données. */
	private function writeAccrual(array $candidates): void {

		$eFinancialYear = $this->getFinancialYear();
		$cAccount = $this->getAccountPlan();

		$entry = ClosingAccrualLib::getEntryData($candidates, [], new \Collection(), $cAccount, $eFinancialYear)['entry'];

		ClosingAccrualLib::writeEntry(
			$eFinancialYear,
			ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_ACCRUAL, ReconciliationLib::CHECK_ACCRUAL),
			$candidates,
			$entry,
			'Constatation du décor'
		);

	}

	/** 2026 clos et 2027 ouvert, l'extourne cochée ou non, comme ClosingAccrualPreviousTest. */
	private function closeAndOpen(bool $isReversableChecked): void {

		$eFinancialYearPrevious = $this->getFinancialYear();

		\journal\OperationLib::setNumbers($eFinancialYearPrevious);

		// Sans `build()` ni la clôture entière : le cas ne regarde que l'ouverture qui suit un exercice clos
		FinancialYear::model()->whereId($eFinancialYearPrevious['id'])->update(['status' => FinancialYear::CLOSE, 'closeDate' => '2027-01-05']);
		FinancialYearLib::deleteCache($this->eStructure);

		$this->setAdminOnline();

		$journalCodes = $isReversableChecked ? [(string)\journal\JournalCodeLib::askReversable()['id']] : [];

		FinancialYearLib::openFinancialYear(FinancialYearLib::getFinancialYearForDate('2027-12-31', FinancialYearLib::getAll()), $journalCodes);

		FinancialYearLib::deleteCache($this->eStructure);

	}

	private function getAccrualCandidates(): array {

		FinancialYearLib::deleteCache($this->eStructure);

		return ClosingAccrualLib::getCandidates($this->getStructureAccounting(), $this->getFinancialYear(), $this->getAccountPlan());

	}

	private function findAccrual(\selling\Sale $eSale): ?array {

		foreach($this->getAccrualCandidates() as $candidate) {
			if($candidate['source'] === ClosingAccrualLib::SOURCE_PASS and $candidate['id'] === $eSale['id']) {
				return $candidate;
			}
		}

		return NULL;

	}

	private function findDeferral(\selling\Sale $eSale): ?array {

		FinancialYearLib::deleteCache($this->eStructure);

		foreach(ClosingDeferralLib::getCandidates($this->getStructureAccounting(), $this->getFinancialYear(), $this->getAccountPlan()) as $candidate) {
			if($candidate['source'] === ClosingDeferralLib::SOURCE_PASS and $candidate['id'] === $eSale['id']) {
				return $candidate;
			}
		}

		return NULL;

	}

	private function getAccountPlan(): \Collection {

		return \account\AccountLib::deferred($this->getStructureAccounting(), $this->getFinancialYear());

	}

	private function dayAfterEnd(int $days): string {

		return date('Y-m-d', strtotime($this->getFinancialYear()['endDate'].' +'.$days.' days'));

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
