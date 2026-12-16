<?php
namespace financialYear;

/**
 * La clôture d'un exercice qui porte une souscription d'abonnement réglée par acomptes ou facturée en une fois.
 *
 * - en trésorerie, un acompte encaissé sans aucune livraison faite est une avance de l'abonné, déjà au 4191 :
 *   la clôture n'a rien à proposer ;
 * - en trésorerie, la part livrée que les acomptes ont réglée est reprise en produit, au débit du 4191, à côté de
 *   la créance au 4181 de ce qui reste dû (CGI, art. 38, 2 bis ; avis D1 du 30/11/2026), et l'ouverture suivante
 *   extourne la reprise ;
 * - à l'engagement, les acomptes restent au 4191 et la part livrée se constate entière au 4181, sans compensation
 *   avec l'avance (PCG 112-2) ;
 * - à l'engagement, la souscription facturée reporte au 487 la part des livraisons qui restent.
 *
 * Le livre des recettes n'a ni constatation ni report : il ne propose rien dans aucun des cas.
 *
 * L'abonnement est posé en base par `createPassSale()` du décor FEC, et les factures sont créées par
 * `createInvoice()` et `createInvoiceDeposit()` : `PassLib::subscribe()` et le règlement d'une échéance génèrent
 * chacun le PDF de leur facture, quand la clôture ne lit que la facture confirmée et ses écritures. En trésorerie, un
 * acompte n'est au 4191 qu'une fois importé : le décor le rapproche d'un virement et l'importe
 * (`createDepositImported()`), sauf dans le cas qui éprouve un acompte réglé sans import.
 *
 * Lancement : dev/test package=financialYear file=ClosingAccrualPassDeposit
 */
class ClosingAccrualPassDepositTest extends \preaccounting\FecFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/** Hors engagement, un acompte de 5,00 € réglé, aucune livraison faite : aucune candidate. */
	public function testCashDepositNothingDelivered(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$before = $this->getCandidateKeys();

			$eSale = $this->createPassSale(6, 0, $hasVat, [[30.00, 5.5]]);
			$this->createInvoiceDeposit($eSale, $this->createPaymentOnSubscription($eSale, 5.00));

			$this->assertEquals([], array_values(array_diff($this->getCandidateKeys(), $before)), $label.' : aucune candidate');

		});

	}

	/**
	 * Deux acomptes de 5,00 €, 3 livraisons faites sur 6 d'une souscription de 30,00 € : à l'engagement, les acomptes
	 * importés sont au 4191, et la clôture constate la part livrée entière, 15,00 € TTC au 4181, sans rien proposer
	 * au 4191.
	 */
	public function testAccrualDepositsHalfDelivered(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$before = $this->getCandidateKeys();
			$operationLast = $this->getOperationLast();

			$eSale = $this->createPassSale(6, 3, $hasVat, [[30.00, 5.5]]);

			foreach([5.00, 5.00] as $amount) {
				$this->createInvoiceDeposit($eSale, $this->createPaymentOnSubscription($eSale, $amount));
			}

			\preaccounting\ImportLib::do($this->getStructureAccounting(), 'invoice', substr(\Clock::date(), 0, 7).'-01', new \cash\Register(), \invoicing\Invoicing::OUT);

			$candidates = array_values(array_filter($this->getAccrualCandidates(), fn(array $candidate) => in_array(self::getCandidateKey($candidate), $before, TRUE) === FALSE));

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $candidates, $label.' : rien au livre des recettes');
				return;
			}

			$this->assertEquals(-10.0, $this->getImportedBalance($operationLast, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS), $label.' : les deux acomptes importés au crédit du 4191');

			$this->assertEquals(
				[[ClosingAccrualLib::SOURCE_PASS, $eSale['id'], \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS), 15.0, 3, 6]],
				array_map(fn(array $candidate) => [$candidate['source'], $candidate['id'], $candidate['counterpartLabel'], $candidate['amountIncludingVat'], $candidate['deliveriesDone'], $candidate['deliveriesTotal']], $candidates),
				$label.' : la part livrée entière au 4181, rien au 4191'
			);

		});

	}

	/**
	 * Facturée dans l'exercice, 3 livraisons faites sur 6 : à l'engagement, la moitié du HT au 487. 63,30 € TTC à
	 * 5,5 % font 60,00 € HT, dont 30,00 € restent ; sans TVA, 63,30 € dont 31,65 € restent.
	 */
	public function testAccrualDeferralHalf(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSale(6, 3, $hasVat, [[63.30, 5.5]]);
			$this->createInvoice($eSale);

			$deferrals = array_values(array_filter($this->getDeferralCandidates(), fn(array $candidate) => $candidate['source'] === ClosingDeferralLib::SOURCE_PASS and $candidate['id'] === $eSale['id']));

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $deferrals, $label.' : rien au livre des recettes');
				return;
			}

			$this->assertEquals(
				[[$hasVat ? 30.00 : 31.65, 3, 6]],
				array_map(fn(array $candidate) => [$candidate['amountExcludingVat'], $candidate['deliveriesRemaining'], $candidate['deliveriesTotal']], $deferrals),
				$label.' : la part des 3 livraisons qui restent'
			);

		});

	}

	/**
	 * Deux acomptes de 5,00 €, 3 livraisons faites sur 6 d'une souscription de 30,00 € : en trésorerie, 10,00 € repris
	 * en produit au débit du 4191, cochés, et la créance de 5,00 € au 4181. À 5,5 %, la reprise fait 9,48 € HT et
	 * 0,52 € de TVA, au 44587 que l'acompte a mouvementé. À l'engagement, témoin, rien au 4191.
	 */
	public function testCashDepositsHalfDelivered(): void {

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
				$this->createDepositImported($eSale, $amount);
			}

			$candidates = $this->getPassCandidates($eSale);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $candidates, $label.' : rien au livre des recettes');
				return;
			}

			$this->assertEquals(
				[
					[ClosingAccrualLib::SOURCE_PASS, self::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS), 5.0, FALSE],
					[ClosingAccrualLib::SOURCE_PASS_DEPOSIT, self::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS), 10.0, TRUE],
				],
				array_map(fn(array $candidate) => [$candidate['source'], $candidate['counterpartLabel'], $candidate['amountIncludingVat'], $candidate['isChecked']], $candidates),
				$label.' : la créance de ce qui reste dû au 4181, les acomptes repris au 4191, cochés'
			);

			$deposit = $candidates[1] ?? [];

			$this->assertEquals(
				$hasVat ? [9.48, 0.52] : [10.0, 0.0],
				[$deposit['amountExcludingVat'] ?? NULL, $deposit['vat'] ?? NULL],
				$label.' : le HT et la TVA de la part reprise'
			);

			if($hasVat) {
				$this->assertEquals([self::pad(\account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS)], array_values(array_unique($deposit['vatLabels'] ?? [])), $label.' : la TVA reprise au 44587, que l\'acompte a mouvementé');
			}

			$this->setRegime(FinancialYear::ACCOUNTING);

			$this->assertEquals([ClosingAccrualLib::SOURCE_PASS], array_column($this->getPassCandidates($eSale), 'source'), $label.' : à l\'engagement, rien au 4191');

		});

	}

	/**
	 * Deux acomptes de 10,00 €, 3 livraisons faites sur 6 d'une souscription de 30,00 € : la part livrée, 15,00 €, est
	 * reprise en produit, aucune créance, et 5,00 € d'acomptes restent au 4191 pour les livraisons à faire.
	 */
	public function testCashDepositsBeyondDelivered(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSale(6, 3, $hasVat, [[30.00, 5.5]]);

			foreach([10.00, 10.00] as $amount) {
				$this->createDepositImported($eSale, $amount);
			}

			$candidates = $this->getPassCandidates($eSale);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $candidates, $label.' : rien au livre des recettes');
				return;
			}

			$this->assertEquals(
				[[ClosingAccrualLib::SOURCE_PASS_DEPOSIT, 15.0, $hasVat ? 14.22 : 15.0]],
				array_map(fn(array $candidate) => [$candidate['source'], $candidate['amountIncludingVat'], $candidate['amountExcludingVat']], $candidates),
				$label.' : la part livrée reprise, 5,00 € restent au 4191'
			);

		});

	}

	/**
	 * Un acompte de 5,00 € importé, 3 livraisons faites sur 6, puis la finale que la résiliation émet quand elle garde des
	 * livraisons (`pass\PassLib::cancel()`), et un règlement de 5,00 € sur elle rapproché et importé : l'import de ce
	 * règlement reprend l'acompte, le 4191 ne porte plus rien, et la créance vaut la part livrée moins les deux
	 * règlements entrés en produit, 5,00 €. Aucune reprise.
	 */
	public function testCashDepositAndFinalPayment(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$operationLast = $this->getOperationLast();

			$eSale = $this->createPassSale(6, 3, $hasVat, [[30.00, 5.5]]);

			$this->createDepositImported($eSale, 5.00);
			$this->payFinalImported($eSale, 5.00);

			$candidates = $this->getPassCandidates($eSale);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $candidates, $label.' : rien au livre des recettes');
				return;
			}

			$this->assertEquals(0.0, $this->getImportedBalance($operationLast, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS), $label.' : décor, l\'import du règlement de la finale a repris l\'acompte');

			$this->assertEquals(
				[[ClosingAccrualLib::SOURCE_PASS, 5.0]],
				array_map(fn(array $candidate) => [$candidate['source'], $candidate['amountIncludingVat']], $candidates),
				$label.' : la part livrée moins les règlements entrés en produit'
			);

		});

	}

	/**
	 * Un acompte de 10,00 € importé, 3 livraisons faites sur 6, puis la finale réglée en deux fois : 5,00 € par virement
	 * rapproché le 10/11, sans import, et 10,00 € mis au cahier le 16/11 et importés par le seul import du cahier. Le
	 * virement, plus ancien, porte la reprise des acomptes (`preaccounting\FecLib::isDepositTakeoverPayment()`) :
	 * l'import du cahier met ses 10,00 € en produit sans reprendre l'acompte, qui reste au 4191. Les deux règlements
	 * entrés en produit ou au 4191 font 20,00 € pour 15,00 € livrés : la reprise ne vaut que les 5,00 € que le règlement
	 * du cahier laisse à la part livrée, aucune créance, et 5,00 € restent au 4191.
	 */
	public function testCashFinalPaidTwiceOneImported(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$operationLast = $this->getOperationLast();

		$eSale = $this->createPassSale(6, 3, TRUE, [[30.00, 5.5]]);

		$this->createDepositImported($eSale, 10.00);

		$eInvoiceFinal = $this->createInvoice($eSale);

		$this->setClock('2026-11-10 10:00:00');
		$ePaymentBank = $this->createPayment($eInvoiceFinal, 5.00, $this->getMethodTransfer());
		$this->reconcileInvoicePayment($eInvoiceFinal, 5.00);

		$this->setClock('2026-11-16 10:00:00');
		$this->createCashSelling($eInvoiceFinal, $this->createPayment($eInvoiceFinal, 10.00), 10.00, 5.5);
		$this->importCash();

		$this->assertEquals(
			[-10.0, -9.48, NULL],
			[
				$this->getImportedBalance($operationLast, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS),
				$this->getImportedBalance($operationLast, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS),
				\payment\PaymentLib::getById($ePaymentBank['id'])['accountingHash'],
			],
			'décor : l\'acompte encore au 4191, le règlement du cahier en produit sans reprise, le virement pas importé'
		);

		$candidates = $this->getPassCandidates($eSale);

		$this->assertEquals(
			[[ClosingAccrualLib::SOURCE_PASS_DEPOSIT, 5.0]],
			array_map(fn(array $candidate) => [$candidate['source'], $candidate['amountIncludingVat']], $candidates),
			'la part livrée que le règlement du cahier laisse, reprise ; aucune créance'
		);

	}

	/**
	 * Un acompte de 5,00 € réglé et sa facture générée, sans rapprochement ni import, 3 livraisons faites sur 6, puis la
	 * finale et un règlement de 5,00 € sur elle rapproché et importé. L'import de ce règlement reprend l'acompte, importé
	 * ou non (`preaccounting\FecLib::generateDepositTakeover()`) : le journal porte en produit le règlement et l'acompte.
	 * La créance vaut la part livrée moins ces 10,00 €, 5,00 € (constat 9 de la relecture 4).
	 */
	public function testCashDepositTakenOverNotImported(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$operationLast = $this->getOperationLast();

		$eSale = $this->createPassSale(6, 3, TRUE, [[30.00, 5.5]]);

		$this->setInvoiceGenerated($this->createInvoiceDeposit($eSale, $this->createPaymentOnSubscription($eSale, 5.00, $this->getMethodTransfer())));
		$this->payFinalImported($eSale, 5.00);

		// 10,00 € TTC entrés : le règlement en produit et TVA collectée, l'acompte en produit et au 44587 par la reprise
		$this->assertEquals(
			[5.0, -8.44, -1.30, -0.26],
			[
				$this->getImportedBalance($operationLast, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS),
				$this->getImportedBalance($operationLast, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS),
				$this->getImportedBalance($operationLast, \account\AccountSetting::VAT_SELL_CLASS_PREFIX),
				$this->getImportedBalance($operationLast, \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS),
			],
			'décor : la reprise débite le 4191 et met l\'acompte en produit'
		);

		$this->assertEquals(
			[[ClosingAccrualLib::SOURCE_PASS, 5.0]],
			array_map(fn(array $candidate) => [$candidate['source'], $candidate['amountIncludingVat']], $this->getPassCandidates($eSale)),
			'la part livrée moins le règlement et l\'acompte entrés en produit'
		);

	}

	/**
	 * La suite entière, 2026 et 2027 en trésorerie : deux acomptes de 5,00 € importés au 4191, 3 livraisons faites sur 6
	 * d'une souscription de 30,00 €. La clôture de 2026 reprend 10,00 € en produit, l'ouverture de 2027 les extourne, et
	 * la finale réglée et importée en 2027 reprend l'acompte entier. Le 4191 est à zéro sur chacun des deux exercices,
	 * et le produit des deux exercices vaut le HT de la souscription, une fois.
	 *
	 * Vert sans le correctif d'`Opening.l.php` : en trésorerie suivie de trésorerie, l'ouverture extourne tout le journal
	 * des constatations (`OpeningLib::isReversing()`). C'est le cas d'à côté, vers l'engagement, qui en dépend.
	 *
	 * Hors de `eachRegime()` : clore 2026 et ouvrir 2027 ne se rejoue pas dans la même méthode. Assujettie seulement :
	 * sans TVA, la reprise n'a pas de ligne au 44587 et le solde du 4191 et du produit est le même.
	 */
	public function testCashRepriseReversedInCash(): void {

		$this->assertChainToFinal(FinancialYear::CASH);

	}

	/**
	 * La même suite, 2027 à l'engagement : l'ouverture n'y extourne que les constatations saisies à la main
	 * (`OpeningLib::isReversing()`), et la reprise au 4191 doit en être, faute de quoi la finale importée à l'engagement
	 * reprendrait l'acompte une seconde fois. Rouge sans le correctif d'`Opening.l.php`.
	 */
	public function testCashRepriseReversedInAccrual(): void {

		$this->assertChainToFinal(FinancialYear::ACCRUAL);

	}

	private function assertChainToFinal(string $accountingTypeNext): void {

		if($this->requireTwoYears($accountingTypeNext) === FALSE) {
			return;
		}

		$operationLast = $this->getOperationLast();

		$eSale = $this->createPassSale(6, 3, TRUE, [[30.00, 5.5]]);

		foreach([5.00, 5.00] as $amount) {
			$this->createDepositImported($eSale, $amount);
		}

		$deposit = $this->getPassCandidate($eSale, ClosingAccrualLib::SOURCE_PASS_DEPOSIT);

		if($this->assertEquals(10.0, $deposit['amountIncludingVat'] ?? NULL, '2026 : les acomptes repris pour la part livrée') === FALSE) {
			return;
		}

		$this->writeAccrual([$deposit]);

		$this->assertEquals(
			[10.0, -$deposit['amountExcludingVat'], -$deposit['vat']],
			$this->getAccrualBalances($operationLast),
			'2026 : 4191 au débit, produit et 44587 au crédit'
		);

		$eFinancialYear2026 = $this->getFinancialYear();

		$this->closeAndOpen();

		$this->assertEquals([0.0, 0.0, 0.0], $this->getAccrualBalances($operationLast), 'l\'ouverture de 2027 extourne exactement la reprise');

		$this->setClock('2027-02-01 10:00:00');

		$eInvoiceFinal = $this->createInvoice($eSale);
		$remaining = round($eInvoiceFinal['priceIncludingVat'] - 10.00, 2);

		$this->createPayment($eInvoiceFinal, $remaining, $this->getMethodTransfer());
		$this->reconcileInvoicePayment($eInvoiceFinal, $remaining);
		$this->importMonth();

		$eFinancialYear2027 = $this->getFinancialYear();
		$hashes = $this->getChainHashes($eSale, $eInvoiceFinal);

		$this->assertEquals(
			[0.0, 0.0],
			[
				$this->getChainBalance($operationLast, $hashes, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS, $eFinancialYear2026),
				$this->getChainBalance($operationLast, $hashes, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS, $eFinancialYear2027),
			],
			'le 4191 à zéro en 2026 comme en 2027'
		);

		$this->assertEquals(
			-\selling\SaleLib::getById($eSale['id'])['priceExcludingVat'],
			round(
				$this->getChainBalance($operationLast, $hashes, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS, $eFinancialYear2026) +
				$this->getChainBalance($operationLast, $hashes, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS, $eFinancialYear2027),
				2
			),
			'le produit des deux exercices vaut le HT de la souscription, une fois'
		);

	}

	/**
	 * Deux acomptes de 10,00 € réglés sans rapprochement ni cahier, 3 livraisons faites sur 6 : rien ne les a importés,
	 * le 4191 ne porte rien, et la clôture ne reprend rien (constat 4 de la relecture). Aucun règlement n'est dans les
	 * comptes : la part livrée, 15,00 €, est une créance (avis du 01/12/2026).
	 */
	public function testCashDepositNotImported(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(6, 3, TRUE, [[30.00, 5.5]]);

		foreach([10.00, 10.00] as $amount) {
			$this->createInvoiceDeposit($eSale, $this->createPaymentOnSubscription($eSale, $amount));
		}

		$this->assertEquals(
			[[ClosingAccrualLib::SOURCE_PASS, 15.0]],
			array_map(fn(array $candidate) => [$candidate['source'], $candidate['amountIncludingVat']], $this->getPassCandidates($eSale)),
			'aucun acompte repris, la part livrée due'
		);

	}

	/**
	 * Deux acomptes de 5,00 € importés, 3 livraisons faites sur 6, puis la finale facturée et réglée de 1,00 € avant le
	 * dernier jour, sans import : son règlement n'a pas repris les acomptes, qui sont encore au 4191, et la clôture les
	 * reprend (constat 3 de la relecture). Le règlement de 1,00 €, que rien n'a importé, n'est pas dans les comptes : la
	 * créance est de 5,00 € (avis du 01/12/2026).
	 */
	public function testCashFinalPaidNotImported(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(6, 3, TRUE, [[30.00, 5.5]]);

		foreach([5.00, 5.00] as $amount) {
			$this->createDepositImported($eSale, $amount);
		}

		$eInvoiceFinal = $this->createInvoice($eSale);
		$this->createPayment($eInvoiceFinal, 1.00, $this->getMethodTransfer());

		$this->assertEquals(
			[[ClosingAccrualLib::SOURCE_PASS, 5.0], [ClosingAccrualLib::SOURCE_PASS_DEPOSIT, 10.0]],
			array_map(fn(array $candidate) => [$candidate['source'], $candidate['amountIncludingVat']], $this->getPassCandidates($eSale)),
			'la créance de ce qui reste dû, les acomptes repris'
		);

	}

	/**
	 * Deux acomptes de 5,00 € importés, 3 livraisons faites sur 6, la reprise laissée décochée : rien n'est écrit au
	 * 4191 par la clôture, rien n'est extourné à l'ouverture. Témoin, vert sans aucun correctif.
	 */
	public function testCashRepriseUnchecked(): void {

		if($this->requireTwoYears(FinancialYear::ACCRUAL) === FALSE) {
			return;
		}

		$operationLast = $this->getOperationLast();

		$eSale = $this->createPassSale(6, 3, TRUE, [[30.00, 5.5]]);

		foreach([5.00, 5.00] as $amount) {
			$this->createDepositImported($eSale, $amount);
		}

		$receivable = $this->getPassCandidate($eSale, ClosingAccrualLib::SOURCE_PASS);

		if($this->assertEquals(5.0, $receivable['amountIncludingVat'] ?? NULL, 'décor : la créance de ce qui reste dû') === FALSE) {
			return;
		}

		$this->writeAccrual([$receivable]);
		$this->closeAndOpen();

		$this->assertEquals(
			0,
			\journal\Operation::model()
				->whereId('>', $operationLast)
				->whereAccountLabel('LIKE', \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS.'%')
				->or(
					fn() => $this->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_ACCRUAL),
					fn() => $this->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_ACCRUAL.\journal\JournalSetting::HASH_LETTER_RETAINED),
				)
				->count(),
			'aucune ligne au 4191 écrite ni extournée'
		);

	}

	/**
	 * La créance et la reprise écrites, puis la finale et un règlement de 15,00 € sur elle, importé avant le dernier jour :
	 * son import reprend les acomptes, les règlements couvrent la part livrée, et les deux candidates disparaissent. Relues depuis le groupe écrit, les lignes de la créance reviennent en saisie, celles de la
	 * reprise non : leur 4191 n'est la contrepartie d'aucune ligne saisie (constat 6 de la relecture).
	 */
	public function testCashRepriseRewritten(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$operationLast = $this->getOperationLast();

		$eSale = $this->createPassSale(6, 3, TRUE, [[30.00, 5.5]]);

		foreach([5.00, 5.00] as $amount) {
			$this->createDepositImported($eSale, $amount);
		}

		$candidates = $this->getPassCandidates($eSale);

		if($this->assertEquals([ClosingAccrualLib::SOURCE_PASS, ClosingAccrualLib::SOURCE_PASS_DEPOSIT], array_column($candidates, 'source'), 'décor : la créance et la reprise') === FALSE) {
			return;
		}

		// La créance, que rien n'a réglé après le dernier jour, se propose décochée : le cas la coche
		$this->writeAccrual(array_map(fn(array $candidate) => ['isChecked' => TRUE] + $candidate, $candidates));

		$this->payFinalImported($eSale, 15.00);

		$this->assertEquals([], $this->getPassCandidates($eSale), 'décor : le règlement fait disparaître les deux candidates');

		$cOperationWritten = \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereId('>', $operationLast)
			->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_ACCRUAL)
			->sort(['id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		$document = $cOperationWritten->find(fn($eOperation) => \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS), limit: 1, default: new \journal\Operation(['document' => NULL]))['document'];

		$manualCandidates = array_values(array_filter(
			ClosingAccrualLib::getCandidatesFromWritten($this->getAccrualCandidates(), $cOperationWritten, $this->getAccountPlan()),
			fn(array $candidate) => $candidate['document'] === $document
		));

		$this->assertEquals(
			[],
			array_values(array_filter(array_keys(array_merge(...array_column($manualCandidates, 'accounts'))), fn($account) => \account\AccountLabelLib::isFromClass((string)$account, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS))),
			'aucune ligne saisie au 4191'
		);

		$this->assertEquals(5.0, round(array_sum(array_column($manualCandidates, 'amountIncludingVat')), 2), 'la créance revient en saisie, la reprise non');

	}

	/**
	 * Un acompte de 115,00 € importé, une livraison faite sur deux d'une souscription de 230,00 € à deux taux (110,00 €
	 * à 5,5 %, 120,00 € à 20 %) : la reprise vaut l'acompte entier. Le HT et la TVA arrondis chacun par le prorata
	 * feraient 102,14 € et 12,87 €, un centime de trop : la TVA prend l'écart (constat 7 de la relecture).
	 */
	public function testCashRepriseTwoRates(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(2, 1, TRUE, [[110.00, 5.5], [120.00, 20.0]]);

		$this->createDepositImported($eSale, 115.00);

		$deposit = $this->getPassCandidate($eSale, ClosingAccrualLib::SOURCE_PASS_DEPOSIT);

		$this->assertEquals(
			[115.0, 115.0, 115.0],
			[
				$deposit['amountIncludingVat'] ?? NULL,
				round(($deposit['amountExcludingVat'] ?? 0.0) + ($deposit['vat'] ?? 0.0), 2),
				round(array_sum(array_map(fn(array $byAccount) => $byAccount['amountExcludingVat'] + $byAccount['vat'], $deposit['accounts'] ?? [])), 2),
			],
			'la reprise rend au 4191 exactement l\'acompte'
		);

	}

	/**
	 * Un acompte de 30,00 € importé, 3 livraisons faites sur 6 d'une souscription de 60,00 € à 5,5 % : la reprise prend
	 * tout ce que la souscription porte au 4191, et sa TVA est ce que l'acompte a mis au 44587, la moitié des 3,13 € de
	 * la vente, 1,57 €. La moitié du HT de la vente, 56,87 €, ferait 28,44 € et n'en laisserait que 1,56 € : la reprise
	 * fait 28,43 € et 1,57 €, et une fois écrite, le 4191 et le 44587 de la souscription sont soldés. Un acompte de
	 * 20,00 € qui règle toute une souscription de 20,00 € livrée y met 1,04 €, témoin.
	 */
	public function testCashRepriseVatOfDeposit(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		foreach([[60.00, 3, 30.00, 28.43, 1.57], [20.00, 6, 20.00, 18.96, 1.04]] as [$price, $done, $amount, $amountExcludingVat, $vat]) {

			$operationLast = $this->getOperationLast();

			$eSale = $this->createPassSale(6, $done, TRUE, [[$price, 5.5]]);
			$this->createDepositImported($eSale, $amount);

			if($this->assertEquals($vat, $this->getImportedBalance($operationLast, \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS), 'décor : l\'import de l\'acompte de '.$amount.' € met sa TVA au débit du 44587') === FALSE) {
				continue;
			}

			$candidates = $this->getPassCandidates($eSale);

			$this->assertEquals(
				[[ClosingAccrualLib::SOURCE_PASS_DEPOSIT, $amount, $amountExcludingVat, $vat]],
				array_map(fn(array $candidate) => [$candidate['source'], $candidate['amountIncludingVat'], $candidate['amountExcludingVat'], $candidate['vat']], $candidates),
				$amount.' € : la reprise de tout l\'acompte, sa TVA celle du 44587'
			);

			$this->writeAccrual($candidates);

			$this->assertEquals(
				[0.0, 0.0],
				[
					$this->getImportedBalance($operationLast, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS),
					$this->getImportedBalance($operationLast, \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS),
				],
				$amount.' € : la reprise écrite, le 4191 et le 44587 de la souscription soldés'
			);

		}

	}

	/**
	 * 10,00 € en 6 livraisons, cinq parts de 1,66 € et une dernière de 1,70 €. Cinq faites, la sixième annulée par son
	 * avoir de 1,70 €, la finale réglée 10,00 € et l'avoir remboursé, importés : l'abonné a réglé net 8,30 €, ce que
	 * valent les cinq parts livrées, et ne doit rien. Le prorata du nombre de livraisons dirait 8,33 € livrés et une
	 * créance de 0,03 €.
	 */
	public function testCashPriceNotDivisibleRefunded(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(6, 5, TRUE, [[10.00, 5.5]]);

		$this->payFinalImported($eSale, 10.00);

		$ePaymentRefund = $this->createCreditNoteRefunded($eSale, 1.70, \Clock::date(), TRUE);

		// Sans DeliveryLib::cancel() : la livraison annulée cite l'avoir que `PassLib::refund()` aurait émis, ici celui du décor
		\pass\Delivery::model()
			->wherePass($eSale['pass'])
			->wherePosition(6)
			->update(['status' => \pass\Delivery::CANCELED, 'creditNote' => $ePaymentRefund['sale']]);

		$this->assertEquals([], $this->getPassCandidates($eSale), 'le réglé net couvre les cinq parts livrées, aucune créance');

	}

	/**
	 * Facturée dans l'exercice, 10,00 € en 6 livraisons, 2 faites : à l'engagement, le 487 porte la part des 4 livraisons
	 * qui restent, trois de 1,66 € et une de 1,70 €, 6,68 € TTC, 6,33 € HT. Le prorata du nombre de livraisons dirait
	 * 6,32 € HT, et 6,67 € sans TVA. La même souscription non facturée constate au 4181 la part des 2 livraisons faites,
	 * 3,32 € TTC, là où le prorata dirait 3,33 €.
	 */
	public function testAccrualDeferralPriceNotDivisible(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSale(6, 2, $hasVat, [[10.00, 5.5]]);
			$this->createInvoice($eSale);

			$deferrals = array_values(array_filter($this->getDeferralCandidates(), fn(array $candidate) => $candidate['source'] === ClosingDeferralLib::SOURCE_PASS and $candidate['id'] === $eSale['id']));

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $deferrals, $label.' : rien au livre des recettes');
				return;
			}

			$this->assertEquals(
				[[$hasVat ? 6.33 : 6.68, 4, 6]],
				array_map(fn(array $candidate) => [$candidate['amountExcludingVat'], $candidate['deliveriesRemaining'], $candidate['deliveriesTotal']], $deferrals),
				$label.' : la part des 4 livraisons qui restent'
			);

			$eSaleNotInvoiced = $this->createPassSale(6, 2, $hasVat, [[10.00, 5.5]]);

			$this->assertEquals(
				[[3.32, 2, 6]],
				array_map(fn(array $candidate) => [$candidate['amountIncludingVat'], $candidate['deliveriesDone'], $candidate['deliveriesTotal']], $this->getPassCandidates($eSaleNotInvoiced)),
				$label.' : non facturée, la part des 2 livraisons faites au 4181'
			);

		});

	}

	/**
	 * Une souscription de 66,00 € en 6 livraisons, 4 faites et 2 annulées, réglée 55,00 €, et 22,00 € remboursés sur
	 * les avoirs des deux livraisons annulées avant le dernier jour : le réglé net est de 33,00 €, la part livrée de
	 * 44,00 €, la créance de 11,00 € (bout 2).
	 */
	public function testCashRefundedOnCreditNotes(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$eSale = $this->createPassSaleRefunded(\Clock::date());

		$this->assertEquals(
			[[ClosingAccrualLib::SOURCE_PASS, 11.0]],
			array_map(fn(array $candidate) => [$candidate['source'], $candidate['amountIncludingVat']], $this->getPassCandidates($eSale)),
			'la part livrée moins le réglé net des remboursements'
		);

	}

	/** Le même remboursement réglé après le dernier jour : il ne se déduit pas, le réglé couvre la part livrée. Témoin. */
	public function testCashRefundedAfterLastDay(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$eSale = $this->createPassSaleRefunded('2027-01-10');

		$this->assertEquals([], $this->getPassCandidates($eSale), 'aucune créance');

	}

	/**
	 * L'avis du 01/12/2026, premier cas : un acompte de 20,00 € importé au 4191, 3 livraisons faites sur 6 d'une
	 * souscription de 30,00 €, 5,00 € remboursés sur l'avoir d'une livraison annulée et importés. La reprise vaut
	 * l'acompte entier, aucune créance.
	 */
	public function testCashRefundImported(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(6, 3, TRUE, [[30.00, 5.5]]);

		$this->createDepositImported($eSale, 20.00);
		$this->createCreditNoteRefunded($eSale, 5.00, \Clock::date(), TRUE);

		$candidates = $this->getPassCandidates($eSale);

		$this->assertEquals(
			[[ClosingAccrualLib::SOURCE_PASS_DEPOSIT, 20.0, 0.0]],
			array_map(fn(array $candidate) => [$candidate['source'], $candidate['amountIncludingVat'], $candidate['refundMissing'] ?? NULL], $candidates),
			'l\'acompte entier repris, aucune créance'
		);

		$this->assertBounds($candidates, deposits: 20.00, refundedImported: 5.00, delivered: 15.00);

	}

	/**
	 * L'avis du 01/12/2026, second cas : un acompte de 55,00 € importé au 4191, 4 livraisons faites sur 6 d'une
	 * souscription de 66,00 €, 22,00 € remboursés sur les avoirs des deux livraisons annulées et importés. La reprise
	 * vaut l'acompte entier, la créance 11,00 €.
	 */
	public function testCashRefundImportedReceivable(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(6, 4, TRUE, [[66.00, 5.5]]);

		$this->createDepositImported($eSale, 55.00);

		foreach([1, 2] as $position) {
			$this->createCreditNoteRefunded($eSale, 11.00, \Clock::date(), TRUE);
		}

		$candidates = $this->getPassCandidates($eSale);

		$this->assertEquals(
			[[ClosingAccrualLib::SOURCE_PASS, 11.0], [ClosingAccrualLib::SOURCE_PASS_DEPOSIT, 55.0]],
			array_map(fn(array $candidate) => [$candidate['source'], $candidate['amountIncludingVat']], $candidates),
			'la créance de 11,00 €, l\'acompte entier repris'
		);

		$this->assertBounds($candidates, deposits: 55.00, refundedImported: 22.00, delivered: 44.00);

	}

	/**
	 * Le premier cas de l'avis, le remboursement de 5,00 € rendu sans être importé : la reprise vaut 15,00 €, les
	 * 5,00 € restent au 4191, et la ligne de reprise nomme le remboursement absent des écritures.
	 */
	public function testCashRefundNotImported(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$eSale = $this->createPassSale(6, 3, TRUE, [[30.00, 5.5]]);

		$this->createDepositImported($eSale, 20.00);
		$this->createCreditNoteRefunded($eSale, 5.00, \Clock::date(), FALSE);

		$candidates = $this->getPassCandidates($eSale);

		$this->assertEquals(
			[[ClosingAccrualLib::SOURCE_PASS_DEPOSIT, 15.0, 5.0]],
			array_map(fn(array $candidate) => [$candidate['source'], $candidate['amountIncludingVat'], $candidate['refundMissing'] ?? NULL], $candidates),
			'15,00 € repris, le remboursement absent des écritures nommé'
		);

		$this->assertBounds($candidates, deposits: 20.00, refundedImported: 0.00, delivered: 15.00);

	}

	/**
	 * Le même cas, puis le remboursement importé dans l'exercice : la ligne ne nomme plus de remboursement absent, la
	 * reprise prend l'acompte entier, et la clôture écrite solde le 4191 de la souscription.
	 */
	public function testCashRefundImportedLater(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$operationLast = $this->getOperationLast();

		$eSale = $this->createPassSale(6, 3, TRUE, [[30.00, 5.5]]);

		$this->createDepositImported($eSale, 20.00);
		$ePaymentRefund = $this->createCreditNoteRefunded($eSale, 5.00, \Clock::date(), FALSE);

		$deposit = $this->getPassCandidate($eSale, ClosingAccrualLib::SOURCE_PASS_DEPOSIT);

		if($this->assertEquals([15.0, 5.0], [$deposit['amountIncludingVat'] ?? NULL, $deposit['refundMissing'] ?? NULL], 'décor : 15,00 € repris, le remboursement absent des écritures') === FALSE) {
			return;
		}

		$this->setImported($ePaymentRefund, 5.5);

		$candidates = $this->getPassCandidates($eSale);

		$this->assertEquals(
			[[ClosingAccrualLib::SOURCE_PASS_DEPOSIT, 20.0, 0.0]],
			array_map(fn(array $candidate) => [$candidate['source'], $candidate['amountIncludingVat'], $candidate['refundMissing'] ?? NULL], $candidates),
			'l\'acompte entier repris, plus aucun remboursement absent'
		);

		$this->writeAccrual($candidates);

		$this->assertEquals(0.0, $this->getImportedBalance($operationLast, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS), 'le 4191 soldé par la clôture écrite');

	}

	/**
	 * Les deux bornes de l'avis du 01/12/2026 : la reprise ne dépasse jamais les acomptes au 4191, et la reprise, moins
	 * ce que les remboursements importés ont retiré du produit, plus la créance, vaut la part livrée.
	 */
	private function assertBounds(array $candidates, float $deposits, float $refundedImported, float $delivered): void {

		$reprise = array_sum(array_column(array_filter($candidates, fn(array $candidate) => $candidate['source'] === ClosingAccrualLib::SOURCE_PASS_DEPOSIT), 'amountIncludingVat'));
		$due = array_sum(array_column(array_filter($candidates, fn(array $candidate) => $candidate['source'] === ClosingAccrualLib::SOURCE_PASS), 'amountIncludingVat'));

		$this->assertTrue($reprise <= $deposits, 'la reprise ne dépasse pas les acomptes');
		$this->assertEquals($delivered, round($reprise - $refundedImported + $due, 2), 'reprise - Rp + créance = livré');

	}

	/**
	 * Un groupe de clôture où la créance au 411 d'une facture (12,00 € dont 2,00 € de TVA au 44587) précède la reprise
	 * des acomptes d'une souscription d'un autre client : la reprise ouvre sa propre pièce, et la créance garde son
	 * rapport HT sur TTC, 10 / 12. Mêlée à la reprise, son 4191 au débit faisait écarter sa TVA, et le rapport valait 1
	 * (constat 1 de la relecture).
	 */
	public function testEntryBalanceRatioBeforeReprise(): void {

		$line = fn(int $id, string $class, string $type, float $amount) => new \journal\Operation([
			'id' => $id,
			'hash' => 'cloture-du-decor-p',
			'accountLabel' => self::pad($class),
			'type' => $type,
			'amount' => $amount,
		]);

		$cOperation = new \Collection([
			$line(1, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS, \journal\Operation::DEBIT, 12.00),
			$line(2, (string)\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS, \journal\Operation::CREDIT, 10.00),
			$line(3, \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS, \journal\Operation::CREDIT, 2.00),
			$line(4, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS, \journal\Operation::DEBIT, 10.55),
			$line(5, (string)\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS, \journal\Operation::CREDIT, 10.00),
			$line(6, \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS, \journal\Operation::CREDIT, 0.55),
		]);

		$this->assertEquals(0.8333, round(EntryBalanceLib::getHtRatiosByPiece($cOperation)[1] ?? 1.0, 4), 'le rapport HT sur TTC de la créance au 411');

	}

	/**
	 * L'exercice 2026 en trésorerie, en comptabilité, la structure assujettie, le jour posé en 2026.
	 */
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
	 * Une souscription de 66,00 € en 6 livraisons, 4 faites, résiliée en gardant ses livraisons faites : sa finale réglée
	 * 55,00 € par un règlement rapproché et importé, et deux avoirs de livraison annulée de 11,00 € chacun, remboursés
	 * en entier par un règlement daté de `$refundedAt`.
	 */
	private function createPassSaleRefunded(string $refundedAt): \selling\Sale {

		$eSale = $this->createPassSale(6, 4, TRUE, [[66.00, 5.5]]);

		$this->payFinalImported($eSale, 55.00);

		foreach([1, 2] as $position) {
			$this->createCreditNoteRefunded($eSale, 11.00, $refundedAt, FALSE);
		}

		return \selling\SaleLib::getById($eSale['id']);

	}

	/**
	 * L'avoir d'une livraison annulée de la souscription, de `$amount` TTC à 5,5 %, remboursé en entier par un règlement
	 * daté de `$refundedAt`, importé ou non.
	 */
	private function createCreditNoteRefunded(\selling\Sale $eSale, float $amount, string $refundedAt, bool $isImported): \payment\Payment {

		$eSaleCredit = $this->createSaleWithItems([[$amount, 5.5]], withPayment: FALSE);

		// Sans build() : l'avoir d'une livraison annulée naît de `PassLib::refund()`, qui exige une structure ouverte aux
		// abonnements ; la comptabilité n'en lit que le montant négatif, l'origine et l'abonnement
		$credit = [
			'priceIncludingVat' => -$amount,
			'priceExcludingVat' => -round($amount / 1.055, 2),
			'duplicateOf' => $eSale,
			'pass' => $eSale['pass'],
		];

		\selling\Sale::model()->update($eSaleCredit, $credit);

		$ePaymentRefund = $this->createPayment(\selling\SaleLib::getById($eSaleCredit['id']), -$amount);

		// Sans build() : le règlement fait recalculer la vente depuis ses articles, positifs, et l'avoir retrouve son montant
		\selling\Sale::model()->update($eSaleCredit, $credit);

		// Sans build() : la date du remboursement est ce que le cas éprouve, le règlement du décor naît du jour
		\payment\Payment::model()->update($ePaymentRefund, ['paidAt' => $refundedAt]);
		$ePaymentRefund['paidAt'] = $refundedAt;

		if($isImported) {
			$this->setImported($ePaymentRefund, 5.5);
		}

		return $ePaymentRefund;

	}

	/**
	 * Le remboursement noté sur un avoir de livraison, porté au journal à sa date en produit hors taxe négatif, comme son
	 * import l'y porte, et son empreinte posée sur lui. Sans l'import : le décor pose le remboursement sur la vente de
	 * l'avoir, sans la facture qui le porte en production (`pass\PassLib::addRefund()`), et la clôture ne lit du journal
	 * que l'empreinte du règlement et la date de ses lignes.
	 */
	private function setImported(\payment\Payment $ePayment, float $vatRate): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_IMPORT_SELLING);
		$amountExcludingVat = $this->splitVat($ePayment['amountIncludingVat'], $vatRate)['amountExcludingVat'];

		$eOperation = new \journal\Operation([
			'financialYear' => $this->getFinancialYear(),
			'date' => $ePayment['paidAt'] ?? \Clock::date(),
			'accountNumber' => (string)\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS,
			'accountLabel' => self::pad((string)\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS),
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'hash' => $hash,
			'description' => 'Règlement importé du décor',
			'type' => ($amountExcludingVat >= 0.0) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT,
			'amount' => abs($amountExcludingVat),
			'vatRate' => $vatRate,
		]);

		// Sans build() ni OperationLib : une ligne seule, sans sa contrepartie, que la clôture lit par son empreinte
		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		// Sans build() : l'empreinte est ce que l'import pose sur le règlement qu'il porte
		\payment\Payment::model()->update($ePayment, ['accountingHash' => $hash]);

	}

	/**
	 * Le règlement d'un acompte, encaissé sur la vente de souscription, sans la facture d'acompte que le produit crée et
	 * génère dès que la vente passe réglée en partie (`pass\PassLib::invoiceOnPayment()`) : sa génération rend un PDF,
	 * qu'un test ne rend pas, et l'appelant pose lui-même la facture d'acompte par `createInvoiceDeposit()`. Il ne sert
	 * qu'aux acomptes : un règlement de la vente sans facture d'acompte est un état que le produit n'atteint pas.
	 */
	private function createPaymentOnSubscription(\selling\Sale $eSale, float $amount, \payment\Method $eMethod = new \payment\Method()): \payment\Payment {

		// Sans build() : la vente quitte son abonnement le temps du règlement, que `SaleLib::update()` lit pour facturer
		\selling\Sale::model()->update($eSale, ['pass' => new \pass\Pass()]);

		$ePayment = $this->createPayment(\selling\SaleLib::getById($eSale['id']), $amount, $eMethod);

		// Sans build() : la vente retrouve son abonnement, que la clôture lit
		\selling\Sale::model()->update($eSale, ['pass' => $eSale['pass']]);

		return $ePayment;

	}

	/**
	 * Un acompte réglé par virement sur la vente, sa facture d'acompte, le règlement rapproché d'un mouvement du jour
	 * puis importé : c'est l'import qui le porte au 4191 en trésorerie (`preaccounting\FecLib`, branche `$isDeposit`).
	 */
	private function createDepositImported(\selling\Sale $eSale, float $amount): \selling\Invoice {

		$eInvoice = $this->setInvoiceGenerated($this->createInvoiceDeposit($eSale, $this->createPaymentOnSubscription($eSale, $amount, $this->getMethodTransfer())));

		$this->reconcileInvoicePayment($eInvoice, $amount);
		$this->importMonth();

		return $eInvoice;

	}

	/**
	 * La finale de la souscription, que la résiliation émet quand elle garde des livraisons (`pass\PassLib::cancel()`),
	 * et un règlement de `$amount` sur elle par virement, rapproché d'un mouvement du jour puis importé.
	 */
	private function payFinalImported(\selling\Sale $eSale, float $amount): \selling\Invoice {

		$eInvoiceFinal = $this->createInvoice($eSale);

		$this->createPayment($eInvoiceFinal, $amount, $this->getMethodTransfer());
		$this->reconcileInvoicePayment($eInvoiceFinal, $amount);
		$this->importMonth();

		return $eInvoiceFinal;

	}

	private function importMonth(): void {

		$this->setAdminOnline();

		\preaccounting\ImportLib::do($this->getStructureAccounting(), 'invoice', substr(\Clock::date(), 0, 7).'-01', $this->getRegister(), \invoicing\Invoicing::OUT);

	}

	/** Les empreintes de la suite : règlements de la vente et de sa finale, pièce de la finale à l'engagement. */
	private function getChainHashes(\selling\Sale $eSale, \selling\Invoice $eInvoiceFinal): array {

		$hashes = \payment\Payment::model()
			->or(
				fn() => $this->whereSale($eSale),
				fn() => $this->whereInvoice($eInvoiceFinal),
			)
			->getColumn('accountingHash');

		$hashes[] = \selling\InvoiceLib::getById($eInvoiceFinal['id'])['accountingHash'];

		return array_values(array_unique(array_filter($hashes)));

	}

	/**
	 * Le solde, débit moins crédit, sur une classe de comptes, des écritures de la suite dans un exercice : imports de ses
	 * pièces et constatations de clôture et leur extourne, sans les à-nouveaux.
	 */
	private function getChainBalance(int $operationLast, array $hashes, string $class, FinancialYear $eFinancialYear): float {

		$balance = 0.0;

		$cOperation = \journal\Operation::model()
			->select(['type', 'amount'])
			->whereId('>', $operationLast)
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereAccountLabel('LIKE', $class.'%')
			->or(
				fn() => $this->whereHash('IN', $hashes),
				fn() => $this->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_ACCRUAL),
				fn() => $this->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_ACCRUAL.\journal\JournalSetting::HASH_LETTER_RETAINED),
			)
			->getCollection();

		foreach($cOperation as $eOperation) {
			$balance += ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'];
		}

		return round($balance, 2);

	}

	/**
	 * Les exercices 2026 et 2027 de la structure, contigus, 2026 en trésorerie et 2027 sous la tenue donnée, le jour posé
	 * en 2026 et la structure assujettie.
	 */
	private function requireTwoYears(string $accountingTypeNext): bool {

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

		$this->setYear('2026-06-01', FinancialYear::CASH);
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

	/**
	 * Le solde, débit moins crédit, des lignes de constatation de clôture et de leur extourne écrites depuis
	 * `$operationLast`, sur le 4191, le produit et le 44587. Les à-nouveaux, qui reportent aussi le 4191 et le 44587,
	 * ont leur propre groupe et n'y sont pas.
	 */
	private function getAccrualBalances(int $operationLast): array {

		$balances = [];

		foreach([\account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS, \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS] as $class) {

			$balance = 0.0;

			$cOperation = \journal\Operation::model()
				->select(['type', 'amount'])
				->whereId('>', $operationLast)
				->whereAccountLabel('LIKE', $class.'%')
				->or(
					fn() => $this->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_ACCRUAL),
					fn() => $this->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_ACCRUAL.\journal\JournalSetting::HASH_LETTER_RETAINED),
				)
				->getCollection();

			foreach($cOperation as $eOperation) {
				$balance += ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'];
			}

			$balances[] = round($balance, 2);

		}

		return $balances;

	}

	/** La candidate d'une souscription de la source donnée, sa créance au 4181 ou ses acomptes repris, vide sans elle. */
	private function getPassCandidate(\selling\Sale $eSale, string $source): array {

		return array_values(array_filter($this->getPassCandidates($eSale), fn(array $candidate) => $candidate['source'] === $source))[0] ?? [];

	}

	/** Les candidates de créances et dettes d'une souscription, sa créance au 4181 puis ses acomptes repris. */
	private function getPassCandidates(\selling\Sale $eSale): array {

		return array_values(array_filter(
			$this->getAccrualCandidates(),
			fn(array $candidate) => $candidate['id'] === $eSale['id'] and in_array($candidate['source'], [ClosingAccrualLib::SOURCE_PASS, ClosingAccrualLib::SOURCE_PASS_DEPOSIT], TRUE)
		));

	}

	private static function pad(string $class): string {
		return \account\AccountLabelLib::pad($class);
	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		// Sans build() : il vérifierait que l'assujettissement est posé et, pour un changement daté, la confirmation de
		// l'historique remplacé ; le décor l'écrit d'emblée, sans date d'effet ni historique à remplacer
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	private function getOperationLast(): int {

		return \journal\Operation::model()
			->select(['last' => new \Sql('MAX(id)', 'int')])
			->get()['last'] ?? 0;

	}

	/** Le solde des écritures écrites depuis `$operationLast` sur une classe de comptes, débit moins crédit. */
	private function getImportedBalance(int $operationLast, string $class): float {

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

	private function getAccrualCandidates(): array {

		FinancialYearLib::deleteCache($this->eStructure);

		return ClosingAccrualLib::getCandidates($this->getStructureAccounting(), $this->getFinancialYear(), $this->getAccountPlan());

	}

	private function getDeferralCandidates(): array {

		FinancialYearLib::deleteCache($this->eStructure);

		return ClosingDeferralLib::getCandidates($this->getStructureAccounting(), $this->getFinancialYear(), $this->getAccountPlan());

	}

	/** Les candidates de créances et dettes du moment, par source et identifiant, pour lire celles qu'un décor ajoute. */
	private function getCandidateKeys(): array {

		return array_map(fn(array $candidate) => self::getCandidateKey($candidate), $this->getAccrualCandidates());

	}

	private static function getCandidateKey(array $candidate): string {

		return $candidate['source'].'-'.$candidate['id'];

	}

	private function getAccountPlan(): \Collection {

		return \account\AccountLib::deferred($this->getStructureAccounting(), $this->getFinancialYear());

	}

}
?>
