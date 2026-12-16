<?php
namespace financialYear;

/**
 * La clôture d'un exercice tenu en trésorerie qui porte une souscription d'abonnement réglée d'avance : le produit que
 * ses règlements importés ont fait entrer au-delà des livraisons faites se reporte au 487, hors taxe, au plus la part
 * des livraisons qui restent à faire (PCG 1214-48, CGI art. 38, 2 bis ; avis D2 et D3 du 30/11/2026, avis du
 * 01/12/2026).
 *
 * - réglée d'avance, importée et facturée, 3 livraisons faites sur 6 : la moitié du HT au 487, la même part qu'à
 *   l'engagement ;
 * - réglée d'avance sans import : rien au 487, rien n'est entré en produit ;
 * - réglée en partie, 30,00 € HT importés pour 10,00 € livrés : 20,00 € au 487 ;
 * - facturée à l'engagement l'exercice précédent, sans report, puis réglée en trésorerie : rien au 487 ;
 * - entrée l'exercice précédent sans report : le report ne dépasse pas ce que l'exercice a reçu, et le montant écarté est
 *   dit sur la ligne, sans case quand l'exercice n'a rien reçu, comme entré avant l'exercice quand l'exercice précédent
 *   n'est pas clôturé, comme resté au résultat d'une clôture passée sinon ; après un report partiel de la clôture
 *   précédente, le report ne dépasse pas ce que l'exercice a reçu plus ce que l'ouverture lui a rendu ;
 * - réglée par acomptes : rien au 487, les acomptes restent au 4191 (`ClosingAccrualPassDepositTest`) ;
 * - le report et ce que l'exercice garde font, au centime, le produit importé, sur un prix que 6 ne divise pas et une
 *   livraison annulée ;
 * - l'ouverture suivante contre-passe exactement le report, que l'exercice suivant soit tenu en trésorerie ou à
 *   l'engagement ;
 * - le report réécrit remplace le premier ;
 * - une ligne saisie à la main postée en trésorerie n'est pas lue.
 *
 * Le livre des recettes n'a rien à reporter. L'abonnement est posé par `createPassSale()` du décor FEC, la facture par
 * `createInvoice()`, et le règlement rapproché d'un mouvement bancaire par `addPaymentReconciled()`, ce qui lui donne
 * la date à laquelle l'import le fait entrer en produit.
 *
 * Lancement : dev/test package=financialYear file=ClosingDeferralPassCash
 */
class ClosingDeferralPassCashTest extends \preaccounting\FecFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/**
	 * Réglée d'avance, 63,30 € TTC à 5,5 % soit 60,00 € HT, facturée et le règlement importé, 3 livraisons faites sur 6 :
	 * en trésorerie, 30,00 € HT au 487, cochés ; sans TVA, 31,65 €. L'engagement, témoin, reporte la même part.
	 */
	public function testCashPaidAhead(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSale(6, 3, $hasVat, [[63.30, 5.5]]);
			$eInvoice = $this->createInvoice($eSale);

			$this->addPaymentReconciled($eInvoice, 63.30);
			$this->import();

			$deferral = $this->findDeferral($eSale);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals(NULL, $deferral, $label.' : rien au livre des recettes');
				return;
			}

			$expected = [ClosingDeferralLib::FAMILY_PRODUCT, TRUE, $hasVat ? 30.00 : 31.65, 3, 6];

			$this->assertEquals(
				$expected,
				[$deferral['family'] ?? NULL, $deferral['isChecked'] ?? NULL, $deferral['amountExcludingVat'] ?? NULL, $deferral['deliveriesRemaining'] ?? NULL, $deferral['deliveriesTotal'] ?? NULL],
				$label.' : en trésorerie, la part des 3 livraisons qui restent, cochée'
			);

			$this->setRegime($accountingMode);

			$deferral = $this->findDeferral($eSale);

			$this->assertEquals(
				$expected,
				[$deferral['family'] ?? NULL, $deferral['isChecked'] ?? NULL, $deferral['amountExcludingVat'] ?? NULL, $deferral['deliveriesRemaining'] ?? NULL, $deferral['deliveriesTotal'] ?? NULL],
				$label.' : à l\'engagement, la même part'
			);

		});

	}

	/**
	 * Réglée d'avance de 63,30 € et facturée, 3 livraisons faites sur 6, le règlement payé sans rapprochement ni cahier :
	 * rien ne l'a importé, rien n'est entré en produit, rien ne se reporte (constat B de la seconde relecture).
	 */
	public function testCashPaidNotImported(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(6, 3, TRUE, [[63.30, 5.5]]);
		$eInvoice = $this->createInvoice($eSale);
		$this->createPayment($eInvoice, 63.30, $this->getMethodTransfer());

		$this->assertEquals(NULL, $this->findDeferral($eSale), 'rien au 487');

	}

	/**
	 * Réglée en partie, 31,65 € TTC importés sur 63,30 € soit 30,00 € HT sur 60,00 €, une livraison faite sur 6 : le
	 * produit des livraisons à faire vaut 50,00 €, mais seuls 20,00 € sont entrés au-delà du livré, et le report vaut
	 * 20,00 € (constat G de la seconde relecture, avis du 01/12/2026). Reporté plus gardé font le produit importé.
	 */
	public function testCashPartlyPaid(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(6, 1, TRUE, [[63.30, 5.5]]);
		$eInvoice = $this->createInvoice($eSale);

		$operationLast = $this->getOperationLast();

		$this->addPaymentReconciled($eInvoice, 31.65);
		$this->import();

		$product = -$this->getBalance($operationLast, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS);

		if($this->assertEquals(30.00, $product, 'décor : 30,00 € HT importés') === FALSE) {
			return;
		}

		$deferral = $this->findDeferral($eSale);

		if($this->assertEquals([20.00, 5], [$deferral['amountExcludingVat'] ?? NULL, $deferral['deliveriesRemaining'] ?? NULL], 'le produit entré au-delà du livré, 5 livraisons restent') === FALSE) {
			return;
		}

		$this->writeDeferral([$deferral]);

		$this->assertEquals(10.00, -$this->getBalance($operationLast, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS), 'l\'exercice garde le produit de la livraison faite');

	}

	/**
	 * 2026 à l'engagement : la souscription facturée et importée, 3 livraisons faites sur 6, son report laissé décoché.
	 * 2027 en trésorerie : la facture réglée et le règlement importé. Le produit est entré en 2026 par la pièce de la
	 * facture, et 2027 ne le reporte pas (constat C de la seconde relecture) : la souscription est écartée, et sa ligne dit
	 * les 30,00 € que la clôture de 2026 n'a pas reportés.
	 */
	public function testAccrualThenCash(): void {

		if($this->requireTwoYears(FinancialYear::CASH, FinancialYear::ACCRUAL) === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(6, 3, TRUE, [[63.30, 5.5]]);
		$eInvoice = $this->setInvoiceGenerated($this->createInvoice($eSale));

		$this->import();

		if($this->assertEquals(30.00, $this->findDeferral($eSale)['amountExcludingVat'] ?? NULL, 'décor : 2026 à l\'engagement propose le report') === FALSE) {
			return;
		}

		$this->closeAndOpen();

		$this->setClock('2027-02-01 10:00:00');

		$this->addPaymentReconciled($eInvoice, 63.30);
		$this->import();

		$this->assertEquals(NULL, $this->findDeferral($eSale), '2027 en trésorerie : rien au 487');

		$excluded = $this->findExcluded($eSale);

		// Entré 60,00 € par la facture de 2026 moins livré 30,00 € = 30,00 €, sous les parts qui restent, et 2027 n'a rien reçu en produit
		$this->assertEquals([0.0, 30.00, 3, []], [$excluded['amountExcludingVat'] ?? NULL, $excluded['amountNotDeferred'] ?? NULL, $excluded['deliveriesRemaining'] ?? NULL, $excluded['accounts'] ?? NULL], '2027 : la souscription écartée, et le montant que la clôture de 2026 n\'a pas reporté');

		// Texte-contrat demandé par le juge de droit du lot : le montant que la clôture n'a pas reporté est dit à l'écran
		$this->assertTrue(str_contains($this->getDeferralRow($eSale), $this->getNotDeferredSentence(30.00)), '2027 : la ligne dit le montant resté au résultat de 2026');

	}

	/**
	 * 2026 en trésorerie : 31,65 € TTC importés sur 63,30 €, soit 30,00 € HT, une livraison faite sur 6, le report de
	 * 20,00 € laissé décoché. 2027 en trésorerie : 10,55 € TTC de plus importés, 10,00 € HT. Le produit entré et non livré
	 * vaut 30,00 €, mais 20,00 € en sont restés au résultat de 2026 : 2027 ne reporte que les 10,00 € qu'il a reçus, et
	 * la ligne dit les 20,00 € écartés.
	 */
	public function testCashEnteredBefore(): void {

		if($this->requireTwoYears(FinancialYear::CASH) === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(6, 1, TRUE, [[63.30, 5.5]]);
		$eInvoice = $this->createInvoice($eSale);

		$this->addPaymentReconciled($eInvoice, 31.65);
		$this->import();

		if($this->assertEquals(20.00, $this->findDeferral($eSale)['amountExcludingVat'] ?? NULL, 'décor : 2026 propose le report') === FALSE) {
			return;
		}

		$this->closeAndOpen();

		$this->setClock('2027-02-01 10:00:00');

		$this->addPaymentReconciled($eInvoice, 10.55);
		$this->import();

		$deferral = $this->findDeferral($eSale);

		$this->assertEquals([10.00, 5], [$deferral['amountExcludingVat'] ?? NULL, $deferral['deliveriesRemaining'] ?? NULL], '2027 : le produit reçu dans l\'exercice seul');

		// Entré 40,00 € moins livré 10,00 € = 30,00 € sous les 50,00 € des parts qui restent, moins les 10,00 € reçus en 2027
		$this->assertEquals(20.00, $deferral['amountNotDeferred'] ?? NULL, '2027 : le montant que la clôture de 2026 n\'a pas reporté');

		$row = $this->getDeferralRow($eSale);

		$this->assertTrue(str_contains($row, $this->getNotDeferredSentence(20.00)), '2027 : la ligne dit le montant resté au résultat de 2026');
		$this->assertFalse(str_contains($row, $this->getPreviousOpenSentenceEnd()), '2027 : 2026 clôturé, la ligne ne parle pas d\'un exercice précédent ouvert');

	}

	/**
	 * Le même décor, le report de 20,00 € écrit en 2026 : l'ouverture de 2027 l'a rendu à l'exercice, et 2027 reporte
	 * les 30,00 € entrés et non livrés, sans rien écarter ni rien en dire.
	 */
	public function testCashDeferredBeforeSaysNothing(): void {

		if($this->requireTwoYears(FinancialYear::CASH) === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(6, 1, TRUE, [[63.30, 5.5]]);
		$eInvoice = $this->createInvoice($eSale);

		$this->addPaymentReconciled($eInvoice, 31.65);
		$this->import();

		$deferral = $this->findDeferral($eSale);

		if($this->assertEquals(20.00, $deferral['amountExcludingVat'] ?? NULL, 'décor : 2026 propose le report') === FALSE) {
			return;
		}

		$this->writeDeferral([$deferral]);
		$this->closeAndOpen();

		$this->setClock('2027-02-01 10:00:00');

		$this->addPaymentReconciled($eInvoice, 10.55);
		$this->import();

		$deferral = $this->findDeferral($eSale);

		// Entré 40,00 € moins livré 10,00 € = 30,00 €, sous les 50,00 € des parts qui restent, sans plafond à l'exercice
		$this->assertEquals([30.00, 0.0], [$deferral['amountExcludingVat'] ?? NULL, $deferral['amountNotDeferred'] ?? NULL], '2027 : tout le produit entré et non livré, rien d\'écarté');

		$row = $this->getDeferralRow($eSale);

		$this->assertTrue($row !== '', 'décor : la ligne de la souscription est rendue');
		$this->assertFalse(str_contains($row, $this->getNotDeferredSentenceEnd()), '2027 : la ligne ne dit rien d\'un montant écarté');

	}

	/**
	 * 2026 en trésorerie : 31,65 € TTC importés sur 63,30 €, soit 30,00 € HT, une livraison faite sur 6, le report de
	 * 20,00 € laissé décoché. 2027 ne reçoit rien et ne livre rien : le plafond ramène le report à zéro. La souscription
	 * n'est pas proposée, valider l'étape n'écrit rien pour elle, et l'étape dit les 20,00 € écartés sur sa ligne, sans
	 * case.
	 */
	public function testCashNothingReceivedExcluded(): void {

		if($this->requireTwoYears(FinancialYear::CASH) === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(6, 1, TRUE, [[63.30, 5.5]]);
		$eInvoice = $this->createInvoice($eSale);

		$this->addPaymentReconciled($eInvoice, 31.65);
		$this->import();

		if($this->assertEquals(20.00, $this->findDeferral($eSale)['amountExcludingVat'] ?? NULL, 'décor : 2026 propose le report') === FALSE) {
			return;
		}

		$this->closeAndOpen();

		$this->setClock('2027-02-01 10:00:00');

		$this->assertEquals(NULL, $this->findDeferral($eSale), '2027 : la souscription n\'est pas candidate');

		$excluded = $this->findExcluded($eSale);

		// Entré 30,00 € moins livré 10,00 € = 20,00 €, sous les 50,00 € des parts qui restent, et 2027 n'a rien reçu
		$this->assertEquals([0.0, 20.00, 5, []], [$excluded['amountExcludingVat'] ?? NULL, $excluded['amountNotDeferred'] ?? NULL, $excluded['deliveriesRemaining'] ?? NULL, $excluded['accounts'] ?? NULL], '2027 : la souscription écartée, et le montant que la clôture de 2026 n\'a pas reporté');

		$check = $this->getDeferralCheck();

		if($this->assertTrue($check !== NULL, '2027 en trésorerie : l\'étape des reports paraît pour la seule souscription écartée') === FALSE) {
			return;
		}

		// Le geste de la page : la clé que la souscription porterait, postée de force, ne sélectionne rien
		$candidates = ClosingDeferralLib::applySelection($check['candidates'], [ClosingDeferralLib::getKey(['family' => ClosingDeferralLib::FAMILY_PRODUCT, 'source' => ClosingDeferralLib::SOURCE_PASS, 'id' => $eSale['id']])]);
		$entry = ClosingDeferralLib::getEntryLines(ClosingDeferralLib::getSelected($candidates, []), $this->getAccountPlan(), $this->getFinancialYear());

		$this->assertEquals([[], [], NULL], [$check['candidates'], $entry, $check['amount']], '2027 : rien à cocher, rien à écrire, aucun montant à reporter');

		// Texte-contrat demandé par le juge de droit du lot : le montant que la clôture n'a pas reporté est dit à l'écran
		$row = $this->getDeferralRow($eSale);

		$this->assertTrue(str_contains($row, $this->getNotDeferredSentence(20.00)), '2027 : la ligne dit le montant resté au résultat de 2026');
		$this->assertFalse(str_contains($row, $this->getPreviousOpenSentenceEnd()), '2027 : 2026 clôturé, la ligne ne parle pas d\'un exercice précédent ouvert');

		// Le lendemain du dernier jour, l'étape se saisit : la ligne écartée reste sans case, aucune clé à poster pour elle
		$eFinancialYear = $this->getFinancialYear();
		$this->setClock('2028-01-02 10:00:00');

		$row = $this->findRow(new ClosingDeferralUi()->listForClosing($eFinancialYear, $check), $eSale);

		$this->assertTrue($eFinancialYear->acceptCheck(), 'décor : l\'étape de 2027 se saisit le 02/01/2028');
		$this->assertTrue(str_contains($row, $this->getNotDeferredSentence(20.00)), '2027 en saisie : la ligne dit encore le montant resté au résultat de 2026');
		$this->assertFalse(str_contains($row, '<input'), '2027 en saisie : la ligne écartée n\'a pas de case');

	}

	/**
	 * Le même décor, le report de 20,00 € écrit en 2026 : 2027 ne reçoit rien, et reporte de nouveau les 20,00 € que
	 * l'ouverture lui a rendus. La souscription est candidate, jamais écartée.
	 */
	public function testCashDeferredBeforeNotExcluded(): void {

		if($this->requireTwoYears(FinancialYear::CASH) === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(6, 1, TRUE, [[63.30, 5.5]]);
		$eInvoice = $this->createInvoice($eSale);

		$this->addPaymentReconciled($eInvoice, 31.65);
		$this->import();

		$deferral = $this->findDeferral($eSale);

		if($this->assertEquals(20.00, $deferral['amountExcludingVat'] ?? NULL, 'décor : 2026 propose le report') === FALSE) {
			return;
		}

		$this->writeDeferral([$deferral]);
		$this->closeAndOpen();

		$this->setClock('2027-02-01 10:00:00');

		$deferral = $this->findDeferral($eSale);

		$this->assertEquals([20.00, 0.0], [$deferral['amountExcludingVat'] ?? NULL, $deferral['amountNotDeferred'] ?? NULL], '2027 : le report rendu par l\'ouverture, rien d\'écarté');
		$this->assertEquals(NULL, $this->findExcluded($eSale), '2027 : la souscription n\'est pas écartée');

	}

	/**
	 * 2026 en trésorerie : 31,65 € TTC importés sur 63,30 €, soit 30,00 € HT, une livraison faite sur 6, et 2026 reste
	 * ouvert. 2027 reçoit à son premier jour une écriture au journal de bilan, qui lui ouvre l'écran de clôture
	 * (`FinancialYear::acceptCloseView()`), et ne reçoit rien de la souscription : son report est écarté. La clôture de
	 * 2026 n'a pas eu lieu, et la ligne le dit : ces 20,00 € sont ceux que 2026 propose de reporter.
	 */
	public function testCashPreviousOpen(): void {

		if($this->requireTwoYears(FinancialYear::CASH) === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(6, 1, TRUE, [[63.30, 5.5]]);
		$eInvoice = $this->createInvoice($eSale);

		$this->addPaymentReconciled($eInvoice, 31.65);
		$this->import();

		if($this->assertEquals(20.00, $this->findDeferral($eSale)['amountExcludingVat'] ?? NULL, 'décor : 2026 propose le report') === FALSE) {
			return;
		}

		$this->createOpeningOperation('2027-01-01');

		$this->setClock('2027-02-01 10:00:00');

		$eFinancialYear = $this->getFinancialYear();

		$this->assertTrue($eFinancialYear->acceptCloseView(), 'décor : l\'écran de clôture de 2027 s\'ouvre');
		$this->assertTrue(FinancialYearLib::getPreviousNotClosed($eFinancialYear)->notEmpty(), 'décor : 2026 n\'est pas clôturé');

		$excluded = $this->findExcluded($eSale);

		$this->assertEquals([0.0, 20.00, TRUE], [$excluded['amountExcludingVat'] ?? NULL, $excluded['amountNotDeferred'] ?? NULL, $excluded['isPreviousOpen'] ?? NULL], '2027 : la souscription écartée pour les 20,00 € reçus en 2026, 2026 ouvert');

		// Le même jour, la clôture de 2026 propose de reporter ces 20,00 €
		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);
		$candidatesPrevious = array_values(array_filter(
			ClosingDeferralLib::getCandidates($this->getStructureAccounting(), $eFinancialYearPrevious, \account\AccountLib::deferred($this->getStructureAccounting(), $eFinancialYearPrevious)),
			fn(array $candidate) => ($candidate['source'] === ClosingDeferralLib::SOURCE_PASS and $candidate['id'] === $eSale['id'])
		));

		$this->assertEquals([20.00], array_column($candidatesPrevious, 'amountExcludingVat'), '2026 : la clôture propose de reporter les 20,00 €');

		// Texte-contrat demandé par le juge de droit du lot : la ligne ne dit pas d'une clôture qui n'a pas eu lieu qu'elle n'a pas reporté
		$row = $this->getDeferralRow($eSale);

		$this->assertTrue(str_contains($row, $this->getPreviousOpenSentence(20.00)), '2027 : la ligne dit les 20,00 € entrés avant 2027, et 2026 non clôturé');
		$this->assertFalse(str_contains($row, $this->getNotDeferredSentenceEnd()), '2027 : la ligne ne dit pas qu\'une clôture précédente n\'a pas reporté');

	}

	/**
	 * 2025 en trésorerie : 30,00 € HT reçus, une livraison faite sur 6, et 2025 clos sans report. 2026 reste ouvert et ne
	 * reçoit rien. 2027 reçoit à son premier jour une écriture au journal de bilan, qui lui ouvre l'écran de clôture, et ne
	 * reçoit rien non plus. Les 20,00 € écartés en 2027 sont entrés en 2025 : la ligne dit qu'ils sont entrés avant 2027
	 * et que 2026 n'est pas clôturé, sans dire que sa clôture les reportera, et la clôture de 2026 les écarte aussi.
	 */
	public function testCashEnteredBeforePreviousOpen(): void {

		$eSale = $this->enterIn2025();

		if($eSale->empty()) {
			return;
		}

		$this->createOpeningOperation('2027-01-01');
		$this->setClock('2027-02-01 10:00:00');

		if($this->assertPreviousOpen() === FALSE) {
			return;
		}

		$excluded = $this->findExcluded($eSale);

		$this->assertEquals([0.0, 20.00, TRUE], [$excluded['amountExcludingVat'] ?? NULL, $excluded['amountNotDeferred'] ?? NULL, $excluded['isPreviousOpen'] ?? NULL], '2027 : la souscription écartée pour les 20,00 € entrés en 2025, 2026 ouvert');

		$this->assertEquals([[], [20.00]], $this->getPreviousProposal($eSale), '2026 : la clôture ne propose rien et écarte les 20,00 € entrés en 2025');

		// Texte-contrat demandé par le juge de droit du lot : la ligne ne dit pas d'une clôture ouverte qu'elle reportera ce montant
		$row = $this->getDeferralRow($eSale);

		$this->assertTrue(str_contains($row, $this->getPreviousOpenSentence(20.00)), '2027 : la ligne dit les 20,00 € entrés avant 2027, et 2026 non clôturé');
		$this->assertFalse(str_contains($row, $this->getNotDeferredSentenceEnd()), '2027 : la ligne ne dit pas qu\'une clôture précédente n\'a pas reporté');

	}

	/**
	 * Le même décor, et 2026 ouvert reçoit 10,00 € HT de plus : les 30,00 € écartés en 2027 sont entrés pour 20,00 € en
	 * 2025, clos sans report, et pour 10,00 € en 2026, que sa clôture propose au même moment de reporter. La ligne de 2027
	 * dit les 30,00 € entrés avant 2027 et 2026 non clôturé.
	 */
	public function testCashEnteredInTwoYearsPreviousOpen(): void {

		$eSale = $this->enterIn2025();

		if($eSale->empty()) {
			return;
		}

		$this->setClock('2026-06-02 10:00:00');

		$this->addPaymentReconciled($eSale['invoice'], 10.55);
		$this->import();

		$this->createOpeningOperation('2027-01-01');
		$this->setClock('2027-02-01 10:00:00');

		if($this->assertPreviousOpen() === FALSE) {
			return;
		}

		$excluded = $this->findExcluded($eSale);

		// Entré 40,00 € moins livré 10,00 € = 30,00 €, et 2027 n'a rien reçu
		$this->assertEquals([0.0, 30.00, TRUE], [$excluded['amountExcludingVat'] ?? NULL, $excluded['amountNotDeferred'] ?? NULL, $excluded['isPreviousOpen'] ?? NULL], '2027 : la souscription écartée pour les 30,00 € entrés en 2025 et 2026, 2026 ouvert');

		$this->assertEquals([[10.00], []], $this->getPreviousProposal($eSale), '2026 : la clôture propose de reporter les 10,00 € reçus en 2026');

		$row = $this->getDeferralRow($eSale);

		$this->assertTrue(str_contains($row, $this->getPreviousOpenSentence(30.00)), '2027 : la ligne dit les 30,00 € entrés avant 2027, et 2026 non clôturé');
		$this->assertFalse(str_contains($row, $this->getNotDeferredSentenceEnd()), '2027 : la ligne ne dit pas qu\'une clôture précédente n\'a pas reporté les 30,00 €');

	}

	/**
	 * Le même décor, et 2026 reçoit 10,00 € HT de plus, qu'il reporte : sa clôture coche le report de 10,00 € proposé à
	 * côté des 20,00 € restés au résultat de 2025, puis 2026 est clos. 2027 ne reçoit rien et ne livre rien. L'ouverture
	 * de 2027 lui rend les 10,00 € reportés : il ne reporte que ceux-là, et les 20,00 € restent écartés.
	 */
	public function testCashDeferredPartlyBefore(): void {

		$eSale = $this->enterIn2025();

		if($eSale->empty()) {
			return;
		}

		$this->setClock('2026-06-02 10:00:00');

		$this->addPaymentReconciled($eSale['invoice'], 10.55);
		$this->import();

		$deferral = $this->findDeferral($eSale);

		if($this->assertEquals([10.00, 20.00], [$deferral['amountExcludingVat'] ?? NULL, $deferral['amountNotDeferred'] ?? NULL], 'décor : 2026 propose 10,00 € et écarte les 20,00 € entrés en 2025') === FALSE) {
			return;
		}

		$this->writeDeferral([$deferral]);

		$operationLast = $this->getOperationLast();

		$this->closeAndOpen();

		$this->setClock('2027-02-01 10:00:00');

		// L'extourne de l'ouverture porte le report au crédit du produit, hors de l'empreinte de la vente et de ses règlements
		$this->assertEquals(-10.00, $this->getBalance($operationLast, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS), '2027 : l\'ouverture rend au produit les 10,00 € reportés');

		$deferral = $this->findDeferral($eSale);

		// Entré 40,00 € moins livré 10,00 € = 30,00 €, au plus ce que 2027 a reçu, rien, plus ce que 2026 a reporté, 10,00 €
		$this->assertEquals([10.00, 20.00], [$deferral['amountExcludingVat'] ?? NULL, $deferral['amountNotDeferred'] ?? NULL], '2027 : le report rendu par l\'ouverture, et les 20,00 € restés au résultat de 2025');

		$row = $this->getDeferralRow($eSale);

		$this->assertTrue(str_contains($row, $this->getNotDeferredSentence(20.00)), '2027 : la ligne dit les 20,00 € restés au résultat d\'un exercice passé');
		$this->assertFalse(str_contains($row, $this->getPreviousOpenSentenceEnd()), '2027 : 2026 clôturé, la ligne ne parle pas d\'un exercice précédent ouvert');

	}

	/**
	 * 10,00 € à 5,5 % au 707 et 7,00 € à 20 % au 706, 2 livraisons faites, réglée 12,00 € en 2026, qui reporte la part
	 * reçue et non livrée, 5,70 € HT, sur deux lignes de produit, une par compte. 2027 ne reçoit rien et ne livre rien :
	 * il reporte de nouveau ce que l'ouverture lui a rendu, la somme des deux lignes, et n'écarte rien.
	 */
	public function testCashDeferredTwoRatesBefore(): void {

		if($this->requireTwoYears(FinancialYear::CASH) === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(6, 2, TRUE, [[10.00, 5.5], [7.00, 20.0, new \product\Product(), '706']]);
		$eInvoice = $this->createInvoice($eSale);

		$this->addPaymentReconciled($eInvoice, 12.00);
		$this->import();

		$deferral = $this->findDeferral($eSale);

		if($this->assertTrue($deferral !== NULL and $deferral['amountExcludingVat'] > 0.0, '2026 : un report') === FALSE) {
			return;
		}

		$this->writeDeferral([$deferral]);

		$cDeferral = \journal\DeferralLib::getByFinancialYear($this->getFinancialYear());
		$lines = 0;

		foreach($cDeferral as $eDeferral) {
			if($eDeferral['type'] === \journal\Deferral::PRODUCT and $eDeferral['operation']['document'] === $deferral['document']) {
				$lines++;
			}
		}

		if($this->assertEquals(2, $lines, 'décor : 2026 reporte la pièce sur deux lignes de produit') === FALSE) {
			return;
		}

		$this->closeAndOpen();

		$this->setClock('2027-02-01 10:00:00');

		$deferralNext = $this->findDeferral($eSale);

		$this->assertEquals([$deferral['amountExcludingVat'], 0.0], [$deferralNext['amountExcludingVat'] ?? NULL, $deferralNext['amountNotDeferred'] ?? NULL], '2027 : le report vaut les deux lignes reportées par 2026, rien n\'est écarté');

	}

	/**
	 * Une souscription de 63,30 € TTC en 6 livraisons, une faite, reçue en 2025 pour 31,65 €, soit 30,00 € HT, puis 2025
	 * clos sans report. Vide quand le décor n'a pas d'exercice 2025.
	 */
	private function enterIn2025(): \selling\Sale {

		if($this->requireTwoYears(FinancialYear::CASH) === FALSE) {
			return new \selling\Sale();
		}

		$eFinancialYearFirst = FinancialYearLib::getFinancialYearForDate('2025-06-02', FinancialYearLib::getAll());

		if($this->assertDecorPresent($eFinancialYearFirst->notEmpty() and $eFinancialYearFirst['startDate'] === '2025-01-01', 'un exercice 2025 de la structure '.static::STRUCTURE.', contigu à 2026') === FALSE) {
			return new \selling\Sale();
		}

		// Sans build() : 2025 est rouvert le temps d'y recevoir la souscription, un exercice clos refusant toute écriture
		FinancialYear::model()->whereId($eFinancialYearFirst['id'])->update(['status' => FinancialYear::OPEN, 'accountingType' => FinancialYear::CASH, 'accountingMode' => FinancialYear::ACCOUNTING]);
		FinancialYearLib::deleteCache($this->eStructure);

		$this->setClock('2025-06-02 10:00:00');

		$eSale = $this->createPassSale(6, 1, TRUE, [[63.30, 5.5]]);
		$eSale['invoice'] = $this->createInvoice($eSale);

		$this->addPaymentReconciled($eSale['invoice'], 31.65);
		$this->import();

		if($this->assertEquals(20.00, $this->findDeferral($eSale)['amountExcludingVat'] ?? NULL, 'décor : 2025 propose le report') === FALSE) {
			return new \selling\Sale();
		}

		\journal\OperationLib::setNumbers($this->getFinancialYear());

		// Sans `build()` ni la clôture entière : le cas ne regarde que les exercices qui suivent un exercice clos sans report
		FinancialYear::model()->whereId($eFinancialYearFirst['id'])->update(['status' => FinancialYear::CLOSE, 'closeDate' => '2026-01-05']);
		FinancialYearLib::deleteCache($this->eStructure);

		return $eSale;

	}

	/** L'écran de clôture de l'exercice du jour s'ouvre, et l'exercice précédent n'est pas clôturé. */
	private function assertPreviousOpen(): bool {

		$eFinancialYear = $this->getFinancialYear();
		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		return (
			$this->assertTrue($eFinancialYear->acceptCloseView(), 'décor : l\'écran de clôture s\'ouvre') and
			$this->assertEquals(TRUE, $eFinancialYearPrevious->notEmpty() and $eFinancialYearPrevious['status'] !== FinancialYear::CLOSE, 'décor : l\'exercice précédent n\'est pas clôturé')
		);

	}

	/**
	 * Ce que la clôture de l'exercice précédent fait au même moment de la souscription : les parts reportées qu'elle
	 * propose, et les montants qu'elle écarte.
	 *
	 * @return array{0: list<float>, 1: list<float>}
	 */
	private function getPreviousProposal(\selling\Sale $eSale): array {

		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($this->getFinancialYear());

		$candidatesPrevious = ClosingDeferralLib::getCandidatesWithExcluded($this->getStructureAccounting(), $eFinancialYearPrevious, \account\AccountLib::deferred($this->getStructureAccounting(), $eFinancialYearPrevious));
		$isPass = fn(array $candidate) => ($candidate['source'] === ClosingDeferralLib::SOURCE_PASS and $candidate['id'] === $eSale['id']);

		return [
			array_values(array_column(array_filter($candidatesPrevious['candidates'], $isPass), 'amountExcludingVat')),
			array_values(array_column(array_filter($candidatesPrevious['excluded'], $isPass), 'amountNotDeferred')),
		];

	}

	/** Une écriture au premier jour de l'exercice dans un journal de bilan, comme une saisie à la main d'à-nouveau. */
	private function createOpeningOperation(string $date): void {

		\journal\OperationLib::createFromValues([
			'financialYear' => FinancialYearLib::getFinancialYearForDate($date, FinancialYearLib::getAll())['id'],
			'date' => $date,
			'accountNumber' => '512',
			'accountLabel' => \account\AccountLabelLib::pad('512'),
			'journalCode' => \journal\JournalCodeLib::getForBilan()->first()['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => 'À-nouveau saisi',
			'type' => \journal\Operation::DEBIT,
			'amount' => 10.00,
		]);

		FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Le report écrit, puis écrit de nouveau depuis les candidates relues, comme après une réouverture de l'étape : le
	 * second remplace le premier, et le 487 porte 30,00 € une seule fois.
	 */
	public function testCashRewritten(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(6, 3, TRUE, [[63.30, 5.5]]);
		$eInvoice = $this->createInvoice($eSale);

		$this->addPaymentReconciled($eInvoice, 63.30);
		$this->import();

		$deferral = $this->findDeferral($eSale);

		if($this->assertEquals(30.00, $deferral['amountExcludingVat'] ?? NULL, 'décor : le report proposé') === FALSE) {
			return;
		}

		$this->writeDeferral([$deferral]);

		$this->assertEquals(30.00, $this->findDeferral($eSale)['amountExcludingVat'] ?? NULL, 'le report écrit ne change pas la candidate');

		$this->writeDeferral([$this->findDeferral($eSale)]);

		$this->assertEquals([-30.00, 30.00], $this->getDeferralBalances($eInvoice), 'le 487 au crédit une seule fois');

	}

	/**
	 * Une ligne de produit saisie à la main, postée comme l'écran la poste à l'engagement : en trésorerie, l'étape n'en
	 * lit aucune. L'engagement, témoin, la lit.
	 */
	public function testCashManualRowForged(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$input = [
			'manual' => [0 => '1'],
			'family' => [0 => ClosingDeferralLib::FAMILY_PRODUCT],
			'startDate' => [0 => '2026-12-01'],
			'endDate' => [0 => '2027-03-31'],
			'amount' => [0 => '100.00'],
		];

		$this->assertEquals([], ClosingDeferralLib::getManualRows($this->getFinancialYear(), $input, []), 'en trésorerie, aucune ligne lue');

		$this->setRegime(FinancialYear::ACCOUNTING);

		$this->assertEquals(1, count(ClosingDeferralLib::getManualRows($this->getFinancialYear(), $input, [])), 'à l\'engagement, la ligne lue');

	}

	/**
	 * Deux acomptes de 5,00 € sur une souscription de 30,00 €, 3 livraisons faites sur 6 : les acomptes sont au 4191,
	 * rien n'est entré en produit, rien ne se reporte au 487.
	 */
	public function testCashDepositsNotDeferred(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSale(6, 3, $hasVat, [[30.00, 5.5]]);

			foreach([5.00, 5.00] as $amount) {
				$this->createInvoiceDeposit($eSale, $this->createPaymentOnSubscription($eSale, $amount));
			}

			$this->assertEquals(NULL, $this->findDeferral($eSale), $label.' : réglée par acomptes, rien au 487');

		});

	}

	/**
	 * 63,31 € TTC, que 6 ne divise pas, 2 livraisons faites et la sixième annulée par son avoir de 10,56 € : la facture
	 * réglée d'avance et importée, le report des 3 livraisons qui restent, mesuré par leurs parts, et le produit que
	 * l'exercice garde font, au centime, le produit importé, et le 487 porte le report au crédit.
	 */
	public function testCashShareAddsUp(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSale(6, 2, $hasVat, [[63.31, 5.5]]);
			$eInvoice = $this->createInvoice($eSale);

			// L'avoir de la sixième livraison rend sa part, 10,56 € : 63,31 € font cinq parts de 10,55 € et une dernière de 10,56 €
			$eSaleCredit = $this->createSaleWithItems([[10.56, $hasVat ? 5.5 : 0.0]], ['deliveredAt' => \Clock::date(), 'hasVat' => $hasVat], withPayment: FALSE);
			$this->createInvoice($eSaleCredit);

			// Sans build() : l'avoir d'une livraison annulée naît de `PassLib::refund()`, qui exige une structure ouverte aux
			// abonnements ; la comptabilité n'en lit que le montant négatif, l'origine, l'abonnement et la facture
			\selling\Sale::model()->update($eSaleCredit, [
				'priceIncludingVat' => -10.56,
				'priceExcludingVat' => $hasVat ? -10.01 : -10.56,
				'duplicateOf' => $eSale,
				'pass' => $eSale['pass'],
			]);

			// Sans DeliveryLib::cancel() : le cas pose une livraison annulée par un avoir facturé dans l'exercice
			\pass\Delivery::model()
				->wherePass($eSale['pass'])
				->wherePosition(6)
				->update(['status' => \pass\Delivery::CANCELED, 'creditNote' => $eSaleCredit]);

			$operationLast = $this->getOperationLast();

			$this->addPaymentReconciled($eInvoice, 63.31);
			$this->import();

			$deferral = $this->findDeferral($eSale);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals(NULL, $deferral, $label.' : rien au livre des recettes');
				return;
			}

			$product = -$this->getBalance($operationLast, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS);

			if($this->assertEquals([3, 6], [$deferral['deliveriesRemaining'] ?? NULL, $deferral['deliveriesTotal'] ?? NULL], $label.' : 3 livraisons restent, l\'annulée n\'en est plus') === FALSE) {
				return;
			}

			$deferred = $deferral['amountExcludingVat'];

			// Le produit net de l'avoir, 50,00 € HT ou 52,75 € sans TVA, moins les deux parts livrées de 10,55 €, 20,00 € HT
			// ou 21,10 € : le prorata du produit importé au nombre de livraisons dirait 30,01 € et 31,66 €
			$this->assertEquals($hasVat ? 30.0 : 31.65, $deferred, $label.' : le report des parts qui restent');

			$this->writeDeferral([$deferral]);

			$kept = -$this->getBalance($operationLast, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS);

			$this->assertEquals(
				[$product, -$deferred],
				[round($deferred + $kept, 2), $this->getBalance($operationLast, \account\AccountSetting::ACCRUED_EXPENSE_CLASS)],
				$label.' : reporté plus gardé font le produit importé, le report au crédit du 487'
			);

		});

	}

	/**
	 * 10,00 € en 6 livraisons, cinq parts de 1,66 € et une dernière de 1,70 €, cinq faites, la facture réglée d'avance et
	 * importée : le report est la part de la sixième, 1,61 € HT, 1,70 € sans TVA, et le produit des cinq faites,
	 * 7,87 € HT, reste à l'exercice. Le prorata du nombre de livraisons dirait 1,58 € et 1,67 €.
	 */
	public function testCashPriceNotDivisible(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSale(6, 5, $hasVat, [[10.00, 5.5]]);
			$eInvoice = $this->createInvoice($eSale);

			$this->addPaymentReconciled($eInvoice, 10.00);
			$this->import();

			$deferral = $this->findDeferral($eSale);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals(NULL, $deferral, $label.' : rien au livre des recettes');
				return;
			}

			$this->assertEquals([$hasVat ? 1.61 : 1.70, 1, 6], [$deferral['amountExcludingVat'] ?? NULL, $deferral['deliveriesRemaining'] ?? NULL, $deferral['deliveriesTotal'] ?? NULL], $label.' : la part de la sixième livraison');

		});

	}

	/**
	 * 2026 en trésorerie reporte 30,00 € au 487 et 2027 est tenu en trésorerie : l'ouverture contre-passe le report, et
	 * le 487 et le produit reviennent à zéro sur les écritures de report.
	 *
	 * Hors de `eachRegime()` : clore 2026 et ouvrir 2027 ne se rejoue pas dans la même méthode.
	 */
	public function testReversedInCash(): void {

		$this->assertReversed(FinancialYear::CASH);

	}

	/** La même chose quand 2027 passe à l'engagement, où l'ouverture n'extourne pas tout le journal. */
	public function testReversedInAccrual(): void {

		$this->assertReversed(FinancialYear::ACCRUAL);

	}

	/**
	 * À deux taux, le décor de `ClosingDeferralPassJournalTest::testCashTwoRatesPartlyPaid()` : 17,00 € en 6 livraisons,
	 * 10,00 € à 5,5 % et 7,00 € à 20 %, 2 faites, réglée 12,00 €, 2026 en trésorerie avec TVA. Le report est réparti
	 * taux par taux (`ClosingDeferralLib::fitAccountsByRate()`), sur le compte de produit que les deux taux partagent
	 * dans ce décor, hors taxe et sans compte de TVA. L'ouverture de 2027, tenu en trésorerie, solde le 487 et chaque
	 * compte mouvementé par le report.
	 */
	public function testReversedTwoRatesInCash(): void {

		$this->assertReversedTwoRates(FinancialYear::CASH);

	}

	/** La même chose quand 2027 passe à l'engagement, où l'ouverture n'extourne pas tout le journal. */
	public function testReversedTwoRatesInAccrual(): void {

		$this->assertReversedTwoRates(FinancialYear::ACCRUAL);

	}

	private function assertReversedTwoRates(string $accountingTypeNext): void {

		if($this->requireTwoYears($accountingTypeNext) === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(6, 2, TRUE, [[10.00, 5.5], [7.00, 20.0]]);
		$eInvoice = $this->createInvoice($eSale);

		$this->addPaymentReconciled($eInvoice, 12.00);
		$this->import();

		$deferral = $this->findDeferral($eSale);

		if($this->assertTrue($deferral !== NULL, '2026 : un report') === FALSE) {
			return;
		}

		$this->writeDeferral([$deferral]);

		$balances = $this->getDeferralBalancesByAccount($eInvoice);
		$products = array_filter($balances, fn(string $account) => str_starts_with($account, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS), ARRAY_FILTER_USE_KEY);

		$this->assertEquals(-$deferral['amountExcludingVat'], array_sum(array_filter($balances, fn(string $account) => str_starts_with($account, \account\AccountSetting::ACCRUED_EXPENSE_CLASS), ARRAY_FILTER_USE_KEY)), '2026 : le report au crédit du 487');
		$this->assertEquals($deferral['amountExcludingVat'], round(array_sum($products), 2), '2026 : le report au débit des comptes de produit des deux taux');
		$this->assertEquals([], array_filter($balances, fn(string $account) => str_starts_with($account, \account\AccountSetting::ACCRUED_EXPENSE_CLASS) === FALSE and str_starts_with($account, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS) === FALSE, ARRAY_FILTER_USE_KEY), '2026 : aucun autre compte, TVA comprise, n\'est mouvementé par le report hors taxe');

		$this->closeAndOpen();

		$this->assertEquals(array_fill_keys(array_keys($balances), 0.0), $this->getDeferralBalancesByAccount($eInvoice), 'l\'ouverture de 2027 solde le 487 et chaque compte mouvementé par le report');

	}

	private function assertReversed(string $accountingTypeNext): void {

		if($this->requireTwoYears($accountingTypeNext) === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(6, 3, TRUE, [[63.30, 5.5]]);
		$eInvoice = $this->createInvoice($eSale);

		$this->addPaymentReconciled($eInvoice, 63.30);
		$this->import();

		$deferral = $this->findDeferral($eSale);

		if($this->assertEquals(30.00, $deferral['amountExcludingVat'] ?? NULL, '2026 : la part des 3 livraisons qui restent') === FALSE) {
			return;
		}

		$this->writeDeferral([$deferral]);

		$this->assertEquals([-30.00, 30.00], $this->getDeferralBalances($eInvoice), '2026 : 487 au crédit, produit au débit');

		$this->closeAndOpen();

		$this->assertEquals([0.0, 0.0], $this->getDeferralBalances($eInvoice), 'l\'ouverture de 2027 contre-passe exactement le report');

	}

	/**
	 * Le solde, débit moins crédit, du 487 et du produit sur les écritures de report de la pièce et leur contre-passation
	 * à l'ouverture, aux OD de bilan. Les à-nouveaux, qui reportent aussi le 487, ont leur propre journal.
	 */
	private function getDeferralBalances(\selling\Invoice $eInvoice): array {

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);

		$balances = [];

		foreach([\account\AccountSetting::ACCRUED_EXPENSE_CLASS, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS] as $class) {

			$balance = 0.0;

			$cOperation = \journal\Operation::model()
				->select(['type', 'amount'])
				->whereAccountLabel('LIKE', $class.'%')
				->whereDescription('LIKE', '%'.$eInvoice['number'].'%')
				->or(
					fn() => $this->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_DEFERRAL),
					fn() => $this->whereJournalCode($eJournalCode),
				)
				->getCollection();

			foreach($cOperation as $eOperation) {
				$balance += ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'];
			}

			$balances[] = round($balance, 2);

		}

		return $balances;

	}

	/**
	 * Le solde, débit moins crédit, de chaque compte sur les écritures de report de la pièce et leur contre-passation à
	 * l'ouverture, sous son numéro, comme `getDeferralBalances()` mais sans s'arrêter au 487 et au produit.
	 *
	 * @return array<string, float>
	 */
	private function getDeferralBalancesByAccount(\selling\Invoice $eInvoice): array {

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);

		$balances = [];

		$cOperation = \journal\Operation::model()
			->select(['type', 'amount', 'accountLabel'])
			->whereDescription('LIKE', '%'.$eInvoice['number'].'%')
			->or(
				fn() => $this->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_DEFERRAL),
				fn() => $this->whereJournalCode($eJournalCode),
			)
			->getCollection();

		foreach($cOperation as $eOperation) {
			$amount = ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'];
			$balances[$eOperation['accountLabel']] = round(($balances[$eOperation['accountLabel']] ?? 0.0) + $amount, 2);
		}

		ksort($balances);

		return $balances;

	}

	/**
	 * La ligne de la souscription dans le tableau de l'étape des reports, rendu comme l'écran de clôture le prépare
	 * (`ClosingLib::getScreenChecks()`) : celle qui mène à sa vente.
	 */
	private function getDeferralRow(\selling\Sale $eSale): string {

		$check = $this->getDeferralCheck();

		if($check === NULL) {
			return '';
		}

		return $this->findRow(new ClosingDeferralUi()->listForClosing($this->getFinancialYear(), $check), $eSale);

	}

	/** La ligne d'un tableau rendu qui mène à la vente. */
	private function findRow(string $html, \selling\Sale $eSale): string {

		foreach(explode('<tr', $html) as $row) {
			if(str_contains($row, \selling\SaleUi::url($eSale))) {
				return $row;
			}
		}

		return '';

	}

	/** L'étape des reports telle que l'écran de clôture la prépare, NULL quand l'écran ne la montre pas. */
	private function getDeferralCheck(): ?array {

		FinancialYearLib::deleteCache($this->eStructure);

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		$checks = ClosingLib::getScreenChecks($eStructure, $eFinancialYear, ClosingLib::getChecksData($eStructure, $eFinancialYear));

		return array_values(array_filter($checks, fn(array $check) => $check['key'] === ReconciliationLib::CHECK_DEFERRAL))[0] ?? NULL;

	}

	private function getNotDeferredSentence(float $amount): string {
		return s("Une clôture précédente n'a pas reporté {value} de livraisons à venir, qui restent dans le résultat de son exercice.", ['value' => \util\TextUi::money($amount)]);
	}

	private function getPreviousOpenSentence(float $amount): string {
		return s("{value} de livraisons à venir sont entrés dans les produits avant cet exercice. L'exercice précédent n'est pas clôturé, et sa clôture peut encore reporter ce qu'il a reçu.",['value' => \util\TextUi::money($amount)]);
	}

	/** La phrase de l'exercice précédent ouvert sans son montant, pour dire qu'elle n'est pas là, quel que soit le montant. */
	private function getPreviousOpenSentenceEnd(): string {

		$sentence = s("{value} de livraisons à venir sont entrés dans les produits avant cet exercice. L'exercice précédent n'est pas clôturé, et sa clôture peut encore reporter ce qu'il a reçu.", ['value' => '{value}']);

		return substr($sentence, strpos($sentence, '{value}') + strlen('{value}'));

	}

	/** La phrase sans son montant, pour dire qu'elle n'est pas là, quel que soit le montant. */
	private function getNotDeferredSentenceEnd(): string {

		$sentence = s("Une clôture précédente n'a pas reporté {value} de livraisons à venir, qui restent dans le résultat de son exercice.", ['value' => '{value}']);

		return substr($sentence, strpos($sentence, '{value}') + strlen('{value}'));

	}

	/** L'exercice 2026 de la structure en comptabilité tenue en trésorerie, le jour posé en 2026 et la structure assujettie. */
	private function requireCashYear(): bool {

		$this->setClock('2026-11-16 10:00:00');

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		$this->setAccountingMode(FinancialYear::ACCOUNTING);
		$this->setAccountingType(FinancialYear::CASH);
		$this->setHasVat(TRUE);

		return TRUE;

	}

	/**
	 * Les exercices 2026 et 2027 de la structure, contigus, chacun sous la tenue donnée, 2026 en trésorerie sauf à en
	 * donner une autre, le jour posé en 2026 et la structure assujettie.
	 */
	private function requireTwoYears(string $accountingTypeNext, string $accountingType = FinancialYear::CASH): bool {

		$this->setClock('2026-11-16 10:00:00');

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		if(
			$this->assertDecorPresent($this->getFinancialYear()['endDate'] === '2026-12-31', 'un exercice 2026 de la structure '.static::STRUCTURE.', clos au 31/12') === FALSE or
			$this->assertDecorPresent(FinancialYearLib::getFinancialYearForDate('2027-12-31', FinancialYearLib::getAll())['startDate'] === '2027-01-01', 'un exercice 2027 de la structure '.static::STRUCTURE.', contigu') === FALSE
		) {
			return FALSE;
		}

		$this->setYear('2026-06-01', $accountingType);
		$this->setYear('2027-06-01', $accountingTypeNext);
		$this->setHasVat(TRUE);

		return TRUE;

	}

	/** La tenue de l'exercice qui porte le jour, à l'engagement ou en trésorerie, toujours en comptabilité. */
	private function setYear(string $date, string $accountingType): void {

		// Sans build() : le décor pose un régime que l'exercice ouvert refuserait de changer à l'écran
		FinancialYear::model()
			->whereStartDate('<=', $date)
			->whereEndDate('>=', $date)
			->update(['accountingType' => $accountingType, 'accountingMode' => FinancialYear::ACCOUNTING]);

		FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Un règlement encaissé sur la vente de souscription, sans la facture d'acompte que le produit crée et génère dès que
	 * la vente passe réglée en partie (`pass\PassLib::invoiceOnPayment()`) : sa génération rend un PDF, qu'un test ne
	 * rend pas, et le cas pose lui-même la facture d'acompte qu'il éprouve.
	 */
	private function createPaymentOnSubscription(\selling\Sale $eSale, float $amount, \payment\Method $eMethod = new \payment\Method()): \payment\Payment {

		// Sans build() : la vente quitte son abonnement le temps du règlement, que `SaleLib::update()` lit pour facturer
		\selling\Sale::model()->update($eSale, ['pass' => new \pass\Pass()]);

		$ePayment = $this->createPayment(\selling\SaleLib::getById($eSale['id']), $amount, $eMethod);

		// Sans build() : la vente retrouve son abonnement, que la clôture lit
		\selling\Sale::model()->update($eSale, ['pass' => $eSale['pass']]);

		return $ePayment;

	}

	/** L'import des règlements de factures du mois, qui fait entrer en produit le règlement rapproché. */
	private function import(): void {

		$this->setAdminOnline();

		\preaccounting\ImportLib::do($this->getStructureAccounting(), 'invoice', substr(\Clock::date(), 0, 7).'-01', $this->getRegister(), \invoicing\Invoicing::OUT);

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

	/** 2026 clos et 2027 ouvert, le journal des constatations extourné, comme `ClosingDeferralPassTest`. */
	private function closeAndOpen(): void {

		$eFinancialYearPrevious = $this->getFinancialYear();

		\journal\OperationLib::setNumbers($eFinancialYearPrevious);

		// Sans `build()` ni la clôture entière : le cas ne regarde que l'ouverture qui suit un exercice clos
		FinancialYear::model()->whereId($eFinancialYearPrevious['id'])->update(['status' => FinancialYear::CLOSE, 'closeDate' => '2027-01-05']);
		FinancialYearLib::deleteCache($this->eStructure);

		$this->setAdminOnline();

		FinancialYearLib::openFinancialYear(FinancialYearLib::getFinancialYearForDate('2027-12-31', FinancialYearLib::getAll()), [(string)\journal\JournalCodeLib::askReversable()['id']]);

		FinancialYearLib::deleteCache($this->eStructure);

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

	private function findExcluded(\selling\Sale $eSale): ?array {

		FinancialYearLib::deleteCache($this->eStructure);

		foreach(ClosingDeferralLib::getCandidatesWithExcluded($this->getStructureAccounting(), $this->getFinancialYear(), $this->getAccountPlan())['excluded'] as $candidate) {
			if($candidate['id'] === $eSale['id']) {
				return $candidate;
			}
		}

		return NULL;

	}

	private function getOperationLast(): int {

		return \journal\Operation::model()
			->select(['last' => new \Sql('MAX(id)', 'int')])
			->get()['last'] ?? 0;

	}

	/** Le solde des écritures écrites depuis `$operationLast` sur une classe de comptes, débit moins crédit. */
	private function getBalance(int $operationLast, string $class): float {

		$balance = 0.0;

		$cOperation = \journal\Operation::model()
			->select(['type', 'amount'])
			->whereId('>', $operationLast)
			->whereAccountLabel('LIKE', $class.'%')
			->getCollection();

		foreach($cOperation as $eOperation) {
			$balance += ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'];
		}

		return round($balance, 2);

	}

	private function getAccountPlan(): \Collection {

		return \account\AccountLib::deferred($this->getStructureAccounting(), $this->getFinancialYear());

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
