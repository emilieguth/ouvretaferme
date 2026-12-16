<?php
namespace financialYear;

/**
 * Les acomptes d'achat sans facture définitive au dernier jour de l'exercice, que la clôture propose en facture non
 * parvenue (`ClosingAccrualLib::getPurchaseDeposits()`, décidé le 2026-12-07).
 *
 * L'acompte du décor reprend la facture de l'avis : 200 sachets de graines à 1,78 € HT et 5,5 %, un transport de
 * 31,25 € HT à 20 %. Posé à la main : 356,00 € HT et 19,58 € de TVA d'un côté, 31,25 € et 6,25 € de l'autre, soit
 * 387,25 € HT, 25,83 € de TVA et 413,08 € TTC. Les montants attendus viennent de ce calcul, pas de ce que rend le code.
 *
 * L'acompte entre au journal par l'import de l'écran de précomptabilité (`preaccounting\ImportLib::do()`), le chemin du
 * produit. Les pièces d'un tour sortent du décor des tours suivants par leur statut, sans `build()` : leur retrait
 * n'est pas le geste éprouvé.
 *
 * Lancement : dev/test package=financialYear file=ClosingAccrualPurchaseDeposit
 */
class ClosingAccrualPurchaseDepositTest extends \preaccounting\FecFixtureTest {

	const EXCLUDING_VAT = 387.25;
	const VAT = 25.83;
	const INCLUDING_VAT = 413.08;

	/**
	 * Les quatre régimes, et pour la comptabilité complète l'engagement et la trésorerie. Au livre des recettes, rien
	 * n'est proposé. Ailleurs, l'acompte arrive décoché, au 408, sur le compte choisi :
	 * - à l'engagement, importé au 409 pour son TTC, sa TVA en attente au 44589 et tenue au 44587 : la charge, toute sa TVA au
	 *   44586 et le TTC au 408, réglé ou non (verdict de droit du 2026-12-07) ;
	 * - en trésorerie, la même écriture, réglé ou non : le règlement écrit l'acompte au 409 avec sa TVA au 44566
	 *   contre-passée au 44587, et la déduit à son règlement (verdict de droit du 2026-12-07).
	 */
	public function testAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA').' : ';

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);
			$this->setVatChargeability(\structure\Configuration::DEBIT);

			$charge = $hasVat ? self::EXCLUDING_VAT : self::INCLUDING_VAT;

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {

				$eInvoicing = $this->createDeposit();
				$this->importDeposit($eInvoicing);

				$this->assertEquals(NULL, $this->getCandidate($eInvoicing), $label.'le livre des recettes n\'a pas le point');
				$this->removeDeposit($eInvoicing);
				return;

			}

			// L'engagement : la pièce entre au 409 à sa date, avec sa TVA
			$eInvoicing = $this->createDeposit();

			$this->assertEquals(NULL, $this->getCandidate($eInvoicing), $label.'pas encore importé, l\'acompte n\'est nulle part au bilan');

			$this->importDeposit($eInvoicing);

			$candidate = $this->getCandidate($eInvoicing);

			if($this->assertDecorPresent($candidate !== NULL, $label.'l\'acompte importé au 409 est proposé') === FALSE) {
				return;
			}

			$vat = $hasVat ? self::VAT : 0.0;
			$lines = array_values(array_filter([
				$this->pad(self::ACCOUNT_PURCHASE).' D '.$charge,
				$hasVat ? $this->pad(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS).' D '.self::VAT : NULL,
				$this->pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS).' C '.self::INCLUDING_VAT,
			]));

			$this->assertEquals([ClosingAccrualLib::FAMILY_SUPPLIER, FALSE, $charge, $vat, self::INCLUDING_VAT], [$candidate['family'], $candidate['isChecked'], $candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat']], $label.'engagement, décoché, toute la TVA au 44586');
			$this->assertEquals(\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS), $candidate['counterpartLabel'], $label.'la dette au 408');
			$this->assertEquals($lines, $this->getLines($candidate), $label.'engagement, la forme d\'une facture non parvenue, ni 409 ni 44587');

			// Réglé, l'acompte reste au 409 pour son TTC : son règlement ne déduit rien, la TVA reste entière
			$this->createPaymentOnInvoicing($eInvoicing, self::INCLUDING_VAT, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, self::INCLUDING_VAT, 'Acompte du décor', $this->getDepositDate()), ['paidAt' => $this->getDepositDate()]);

			$this->assertEquals($lines, $this->getLines($this->getCandidate($eInvoicing)), $label.'engagement réglé, la même écriture');

			$this->removeDeposit($eInvoicing);

			// La trésorerie, l'acompte jamais réglé : rien n'est au 409, la dette se constate avec toute sa TVA
			$this->setAccountingType(FinancialYear::CASH);

			$eInvoicing = $this->createDeposit();

			$candidate = $this->getCandidate($eInvoicing);

			if($this->assertDecorPresent($candidate !== NULL, $label.'en trésorerie, l\'acompte jamais réglé est proposé') === FALSE) {
				return;
			}

			$this->assertEquals([FALSE, $charge, $vat, self::INCLUDING_VAT], [$candidate['isChecked'], $candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat']], $label.'trésorerie non réglé, décoché, toute la TVA');
			$this->assertEquals(ClosingAccrualLib::GROUP_SUPPLIER_DEPOSIT, $this->getGroupOf($candidate), $label.'sous son propre titre');
			$this->assertEquals($lines, $this->getLines($candidate), $label.'trésorerie non réglé, la même écriture qu\'à l\'engagement');

			// Réglé en partie avant le dernier jour, 100,00 € sur 413,08 € : le règlement déduit sa part de TVA et la
			// tient au 44587, la constatation reste entière
			$this->createPaymentOnInvoicing($eInvoicing, 100.00, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 100.00, 'Acompte du décor', $this->getDepositDate()), ['paidAt' => $this->getDepositDate()]);

			$candidate = $this->getCandidate($eInvoicing);

			$this->assertEquals([$charge, $vat, self::INCLUDING_VAT], [$candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat']], $label.'trésorerie réglé en partie, toute la TVA');
			$this->assertEquals($lines, $this->getLines($candidate), $label.'trésorerie réglé en partie, la même écriture');

			// Réglé pour le reste avant le dernier jour
			$this->createPaymentOnInvoicing($eInvoicing, round(self::INCLUDING_VAT - 100.00, 2), $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, round(self::INCLUDING_VAT - 100.00, 2), 'Acompte du décor', $this->getDepositDate()), ['paidAt' => $this->getDepositDate()]);

			$candidate = $this->getCandidate($eInvoicing);

			if($this->assertDecorPresent($candidate !== NULL, $label.'en trésorerie, l\'acompte réglé est proposé') === FALSE) {
				return;
			}

			$this->assertEquals([$charge, $vat, self::INCLUDING_VAT], [$candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat']], $label.'trésorerie réglé, toute la TVA');
			$this->assertEquals($lines, $this->getLines($candidate), $label.'trésorerie réglé, la même écriture');

			$this->removeDeposit($eInvoicing);

		});

	}

	/**
	 * Une facture définitive datée au plus tard du dernier jour solde l'acompte. Datée après, l'acompte reste proposé,
	 * sauf à l'engagement quand la définitive est elle-même proposée par sa période : la charge serait constatée deux
	 * fois. Un acompte daté après le dernier jour n'est pas de l'exercice ; daté d'un exercice précédent, il revient.
	 */
	public function testSettledByItsFinal(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eInvoicing = $this->createDeposit();
		$eInvoicingFinal = $this->createInvoicingIn(self::INCLUDING_VAT, 5.5, ['date' => $this->dayAfterEnd(-1)]);

		// Sans `build()` : le lien de la définitive à son acompte est posé par la synchronisation
		// (`SuperpdpSynchronizer::linkFinalToDeposits()`), aucun formulaire ne l'écrit.
		\invoicing\Invoicing::model()->update($eInvoicing, ['depositOf' => $eInvoicingFinal]);

		$this->assertEquals(NULL, $this->getCandidate($eInvoicing), 'une définitive de l\'exercice solde l\'acompte');

		// Sans `build()` : la date de la définitive, sur le côté de la clôture que le cas éprouve.
		\invoicing\Invoicing::model()->update($eInvoicingFinal, ['date' => $this->dayAfterEnd(10)]);

		$this->assertEquals(TRUE, $this->getCandidate($eInvoicing) !== NULL, 'une définitive arrivée après la clôture laisse l\'acompte ouvert');

		$this->setAccountingType(FinancialYear::ACCRUAL);
		$this->importDeposit($eInvoicing);

		$this->assertEquals(TRUE, $this->getCandidate($eInvoicing) !== NULL, 'à l\'engagement aussi, sans période sur la définitive');

		// Sans `build()` : la période de la définitive, qui la fait proposer elle-même (getSupplierInvoices()).
		\invoicing\Invoicing::model()->update($eInvoicingFinal, ['periodStartDate' => $this->dayAfterEnd(-20)]);

		$this->assertEquals(NULL, $this->getCandidate($eInvoicing), 'à l\'engagement, la définitive proposée par sa période remplace l\'acompte');

		$this->setAccountingType(FinancialYear::CASH);

		$eInvoicingAfter = $this->createDeposit(['date' => $this->dayAfterEnd(1)]);
		$this->assertEquals(NULL, $this->getCandidate($eInvoicingAfter), 'un acompte daté après le dernier jour n\'est pas de l\'exercice');

		$eInvoicingBefore = $this->createDeposit(['date' => $this->dayBeforeStart(30)]);
		$this->assertEquals(TRUE, $this->getCandidate($eInvoicingBefore) !== NULL, 'un acompte d\'un exercice précédent revient tant que rien ne le solde');

	}

	/**
	 * Le compte se choisit sur la ligne : sans compte habituel du fournisseur, la case reste inactive, et une clé postée
	 * est refusée. Un compte hors des charges est refusé sur le champ de la ligne.
	 */
	public function testAccountChosen(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'Fournisseur sans habitude '.uniqid()]);
		\thirdParty\ThirdPartyLib::create($eThirdParty); // Sans build() : il ne vérifierait que le nom, requis et unique, que uniqid() rend unique.

		$eInvoicing = $this->createDeposit(['seller' => $eThirdParty]);

		$candidate = $this->getCandidate($eInvoicing);

		$this->assertEquals([TRUE, ['']], [$candidate['isAccountMissing'], $this->getAccountNumbers($candidate)], 'sans compte habituel, aucun compte proposé');
		$this->assertEquals(TRUE, $candidate['isAccountChosen'], 'le compte se choisit sur la ligne, comme celui d\'un justificatif');

		$fw = new \FailWatch();
		$this->assertEquals(FALSE, ClosingAccrualLib::applySelection([$candidate], [$candidate['key']])[0]['isChecked'], 'sans compte, la case postée ne coche rien');
		$this->assertEquals(TRUE, $fw->has('Reconciliation::candidateAccountMissing'), 'et le refus est dit');

		$fw = new \FailWatch();
		$refused = ClosingAccrualLib::applyProofAccounts($this->getFinancialYear(), [$candidate], $this->getAccounts(), ['accountNumber' => [$candidate['key'] => \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS]])[0];
		$this->assertEquals([TRUE, TRUE], [$fw->has('Reconciliation::proofAccountCharge'), $refused['isAccountMissing']], 'un compte hors des charges est refusé');

		$chosen = ClosingAccrualLib::applyProofAccounts($this->getFinancialYear(), [$candidate], $this->getAccounts(), ['accountNumber' => [$candidate['key'] => self::ACCOUNT_PURCHASE]])[0];

		$this->assertEquals([FALSE, [$this->pad(self::ACCOUNT_PURCHASE)]], [$chosen['isAccountMissing'], $this->getAccountNumbers($chosen)], 'le compte choisi porte tout le montant');
		$this->assertEquals(FALSE, $chosen['isChecked'], 'un compte choisi ne coche rien : la livraison se demande');
		$this->assertEquals(TRUE, ClosingAccrualLib::applySelection([$chosen], [$chosen['key']])[0]['isChecked'], 'avec son compte, la case coche');

	}

	/**
	 * Le fournisseur qui a un compte de charge habituel le donne à l'acompte, et l'acompte arrive quand même décoché : la
	 * livraison se demande, elle ne se déduit pas d'un compte.
	 */
	public function testAccountProposedFromTheSupplier(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'Fournisseur habituel '.uniqid()]);
		\thirdParty\ThirdPartyLib::create($eThirdParty); // Sans build() : il ne vérifierait que le nom, requis et unique, que uniqid() rend unique.

		$this->createPurchases(\bank\BankSetting::SUGGESTION_THIRD_PARTY_MIN, $eThirdParty);

		$candidate = $this->getCandidate($this->createDeposit(['seller' => \thirdParty\ThirdPartyLib::getById($eThirdParty['id'])]));

		if($this->assertDecorPresent($candidate !== NULL, 'l\'acompte du fournisseur habituel est proposé') === FALSE) {
			return;
		}

		$this->assertEquals([[$this->pad(self::ACCOUNT_PURCHASE)], FALSE, FALSE], [$this->getAccountNumbers($candidate), $candidate['isAccountMissing'], $candidate['isChecked']], 'le compte habituel est proposé, la case reste décochée');

	}

	/**
	 * Écrit, l'acompte se relit coché avec son compte et aucune trace ne le lie : sa définitive solde l'acompte, pas la
	 * constatation. L'ouverture contre-passe toute son écriture par son 408, que le nouvel exercice soit à l'engagement
	 * ou en trésorerie.
	 */
	public function testWrittenReadBackAndOpening(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eInvoicing = $this->createDeposit();

		$candidate = ClosingAccrualLib::applyProofAccounts($this->getFinancialYear(), [$this->getCandidate($eInvoicing)], $this->getAccounts(), ['accountNumber' => [$this->getCandidate($eInvoicing)['key'] => self::ACCOUNT_PURCHASE]])[0];
		$candidate['isChecked'] = TRUE;

		$eFinancialYear = $this->getFinancialYear();

		ClosingAccrualLib::writeEntry(
			$eFinancialYear,
			ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_ACCRUAL, ReconciliationLib::CHECK_ACCRUAL),
			[$candidate],
			ClosingAccrualLib::getEntryLines([$candidate], $this->getAccounts(), $eFinancialYear),
			FinancialYearUi::getReconciliationDescription(ReconciliationLib::CHECK_ACCRUAL, $eFinancialYear)
		);

		$this->assertEquals(0, Accrual::model()->whereInvoicing($eInvoicing)->count(), 'aucune trace : la définitive solde l\'acompte, pas la constatation');

		$check = $this->getAccrualCheck();
		$candidateRead = NULL;

		foreach($check['candidates'] as $candidateCheck) {
			if($candidateCheck['source'] === ClosingAccrualLib::SOURCE_PURCHASE_DEPOSIT and $candidateCheck['id'] === $eInvoicing['id']) {
				$candidateRead = $candidateCheck;
			}
		}

		if($this->assertDecorPresent($candidateRead !== NULL, 'l\'acompte écrit reste proposé') === FALSE) {
			return;
		}

		$this->assertEquals([TRUE, [$this->pad(self::ACCOUNT_PURCHASE)]], [$candidateRead['isChecked'], $this->getAccountNumbers($candidateRead)], 'relu coché, sur son compte');
		$this->assertEquals([], $check['manualCandidates'], 'aucune ligne du groupe ne revient en saisie');

		if($this->assertDecorPresent(\structure\Structure::getConnected()->acceptAccrual(), 'la structure '.static::STRUCTURE.' passe la porte de l\'engagement, que l\'ouverture lit') === FALSE) {
			return;
		}

		foreach([FinancialYear::ACCRUAL, FinancialYear::CASH] as $accountingType) {

			// L'exercice suivant n'a pas à exister : l'extourne ne lit que son type et ses dates
			$eFinancialYearNext = new FinancialYear([
				'id' => 0,
				'startDate' => $this->dayAfterEnd(1),
				'endDate' => date('Y-m-d', strtotime($eFinancialYear['endDate'].' +1 year')),
				'accountingMode' => FinancialYear::ACCOUNTING,
				'accountingType' => $accountingType,
			]);

			[, $ccOperation] = OpeningLib::getReversableData($eFinancialYear, $eFinancialYearNext, \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_RETAINED));

			$reversed = [];

			foreach($ccOperation as $cOperation) {
				foreach($cOperation as $eOperation) {
					$reversed[] = $eOperation['accountLabel'].' '.match($eOperation['type']) {
						\journal\Operation::DEBIT => 'D',
						\journal\Operation::CREDIT => 'C',
					}.' '.(float)$eOperation['amount'];
				}
			}

			sort($reversed);

			$this->assertEquals([
				$this->pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS).' D '.self::INCLUDING_VAT,
				$this->pad(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS).' C '.self::VAT,
				$this->pad(self::ACCOUNT_PURCHASE).' C '.self::EXCLUDING_VAT,
			], $reversed, $accountingType.' : l\'ouverture contre-passe toute l\'écriture');

		}

	}

	/**
	 * À l'engagement, une facture définitive arrivée sans le lien de la plateforme vers son acompte, dont le 409 a été
	 * lettré à la main au plus tard le dernier jour : l'acompte est soldé, sa charge est entrée avec la définitive, et le
	 * proposer la constaterait deux fois. Un lettrage partiel, sans date, le laisse proposé.
	 */
	public function testLetteredDepositLeftOut(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$this->setAccountingType(FinancialYear::ACCRUAL);

		$eInvoicing = $this->createDeposit();
		$this->importDeposit($eInvoicing);

		if($this->assertDecorPresent($this->getCandidate($eInvoicing) !== NULL, 'l\'acompte importé au 409 est proposé') === FALSE) {
			return;
		}

		$eInvoicingFinal = $this->createInvoicingIn(self::INCLUDING_VAT, 5.5, ['date' => $this->dayAfterEnd(-10)]);
		$this->importDeposit($eInvoicingFinal);

		$this->assertEquals(TRUE, \invoicing\InvoicingLib::getById($eInvoicingFinal['id'])['depositOf']->empty(), 'la définitive ne porte aucun lien vers l\'acompte');

		$hash = \invoicing\InvoicingLib::getById($eInvoicing['id'])['accountingHash'];
		$cOperationDeposit = $this->getDepositOperations($hash);

		$cOperationPartial = $this->createDepositCredit($eInvoicing, 100.00);
		$this->letter($cOperationDeposit, $cOperationPartial);

		$this->assertEquals(TRUE, $this->getCandidate($eInvoicing) !== NULL, 'lettré en partie, sans date de lettrage, l\'acompte reste proposé');

		$cOperationRest = $this->createDepositCredit($eInvoicing, round(self::INCLUDING_VAT - 100.00, 2));
		$this->letter($this->getDepositOperations($hash), $cOperationPartial, $cOperationRest);

		$this->assertEquals(TRUE, $this->getDepositOperations($hash)->find(fn(\journal\Operation $eOperation) => $eOperation['letteredAt'] === NULL)->empty(), 'le 409 de l\'acompte est lettré');
		$this->assertEquals(NULL, $this->getCandidate($eInvoicing), 'lettré au plus tard le dernier jour, l\'acompte n\'est plus proposé');

	}

	/**
	 * L'acompte de 2026 constaté à la clôture de 2026, dont l'ouverture de 2027 extourne le 408 : la clôture de 2027 le
	 * propose coché, sur le compte que 2026 lui a donné, en trésorerie comme à l'engagement. Un acompte de 2026 que la
	 * clôture n'a pas constaté arrive décoché.
	 */
	public function testPreviousAccruedArrivesCheckedCash(): void {
		$this->runPreviousAccrued(FinancialYear::CASH);
	}

	public function testPreviousAccruedArrivesCheckedAccrual(): void {
		$this->runPreviousAccrued(FinancialYear::ACCRUAL);
	}

	/**
	 * La même clôture de 2026, mais l'ouverture de 2027 laisse le journal des extournes décoché : la dette est restée au
	 * 408 par les à-nouveaux, et la clôture de 2027 ne propose plus l'acompte, qu'elle constaterait une seconde fois.
	 */
	public function testPreviousAccruedNotReversedLeftOut(): void {

		if($this->requireTwoYears(FinancialYear::CASH) === FALSE) {
			return;
		}

		$eInvoicing = $this->createDeposit(['date' => '2026-11-15']);

		$this->setClock('2026-12-20 10:00:00');
		$this->writeClosing([$this->getCandidate($eInvoicing)]);

		$this->closeAndOpen(isReversableChecked: FALSE);

		$this->setClock('2027-12-20 10:00:00');

		$this->assertEquals(NULL, $this->getCandidate($eInvoicing), 'sans extourne, l\'acompte constaté en 2026 n\'est plus proposé');

	}

	/**
	 * Un acompte daté de 2026, exercice tenu au livre des recettes, qui l'a passé en charge à son paiement : la clôture
	 * de 2027, en trésorerie, ne le propose pas. Un acompte de 2027 l'est.
	 */
	public function testReceiptsYearBeforeLeftOut(): void {

		if($this->requireTwoYears(FinancialYear::CASH) === FALSE) {
			return;
		}

		$this->setYear('2026-06-01', FinancialYear::CASH, FinancialYear::CASH_RECEIPTS);

		$eInvoicingBefore = $this->createDeposit(['date' => '2026-11-15']);

		$this->setClock('2027-11-16 10:00:00');
		$eInvoicing = $this->createDeposit(['date' => '2027-11-15']);

		$this->setClock('2027-12-20 10:00:00');

		$this->assertEquals([FALSE, TRUE], [$this->getCandidate($eInvoicingBefore) !== NULL, $this->getCandidate($eInvoicing) !== NULL], 'l\'acompte de l\'exercice au livre des recettes n\'est pas proposé, celui de 2027 l\'est');

	}

	private function runPreviousAccrued(string $accountingType): void {

		if($this->requireTwoYears($accountingType) === FALSE) {
			return;
		}

		$eInvoicing = $this->createDeposit(['date' => '2026-11-15']);
		$eInvoicingNotAccrued = $this->createDeposit(['date' => '2026-11-16']);

		// Un autre fournisseur qui numérote son acompte comme le premier
		$eThirdPartyOther = new \thirdParty\ThirdParty(['name' => 'Fournisseur au même numéro '.uniqid()]);
		\thirdParty\ThirdPartyLib::create($eThirdPartyOther); // Sans build() : il ne vérifierait que le nom, requis et unique, que uniqid() rend unique.

		$eInvoicingSameNumber = $this->createDeposit(['date' => '2026-11-17', 'number' => $eInvoicing['number'], 'seller' => $eThirdPartyOther]);

		if($accountingType === FinancialYear::ACCRUAL) {
			$this->importDeposit($eInvoicing);
		}

		$this->setClock('2026-12-20 10:00:00');

		$candidate = $this->getCandidate($eInvoicing);

		if($this->assertDecorPresent($candidate !== NULL, $accountingType.' : l\'acompte de 2026 est proposé à la clôture de 2026') === FALSE) {
			return;
		}

		$this->writeClosing([$candidate]);

		$this->closeAndOpen();

		$this->setClock('2027-12-20 10:00:00');

		$candidate = $this->getCandidate($eInvoicing);

		if($this->assertDecorPresent($candidate !== NULL, $accountingType.' : l\'acompte constaté en 2026 et extourné en 2027 est proposé') === FALSE) {
			return;
		}

		$this->assertEquals([TRUE, TRUE, TRUE, '2026-12-31', [$this->pad(self::ACCOUNT_PURCHASE)]], [$candidate['isPrevious'], $candidate['isPreviousAccrued'], $candidate['isChecked'], $candidate['previousClosingDate'], $this->getAccountNumbers($candidate)], $accountingType.' : coché, sur le compte que 2026 lui a donné');

		if($accountingType === FinancialYear::CASH) {
			$this->assertEquals(FALSE, $this->getCandidate($eInvoicingNotAccrued)['isChecked'], $accountingType.' : l\'acompte que 2026 n\'a pas constaté arrive décoché');
			$this->assertEquals([$eInvoicing['number'], FALSE, FALSE], [$this->getCandidate($eInvoicingSameNumber)['document'], $this->getCandidate($eInvoicingSameNumber)['isChecked'], $this->getCandidate($eInvoicingSameNumber)['isPreviousAccrued']], $accountingType.' : l\'acompte d\'un autre fournisseur au même numéro, que 2026 n\'a pas constaté, arrive décoché');
		}

	}

	/** Des achats saisis comme au livre journal, un par groupe, qui donnent au fournisseur son compte habituel. */
	private function createPurchases(int $count, \thirdParty\ThirdParty $eThirdParty): void {

		$_POST['journalCode'] = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_BUY)['id'];

		for($i = 0; $i < $count; $i++) {

			$cOperation = \journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), [
				'financialYear' => $this->getFinancialYear()['id'],
				'date' => [0 => \Clock::date()],
				'accountNumber' => [0 => self::ACCOUNT_PURCHASE],
				'accountLabel' => [0 => $this->pad(self::ACCOUNT_PURCHASE)],
				'description' => [0 => 'Achat du décor'],
				'document' => [0 => ''],
				'thirdParty' => [0 => $eThirdParty['id']],
				'type' => [0 => \journal\Operation::DEBIT],
				'amount' => [0 => 10.0],
				'vatRate' => [0 => 0.0],
				'vatValue' => [0 => 0.0],
			]);

			if($cOperation->empty()) {
				throw new \Exception('la saisie du décor a échoué sur le compte '.self::ACCOUNT_PURCHASE);
			}

		}

		$_POST = [];

	}

	/** L'acompte de l'avis, reçu par la plateforme : deux lignes, aucun règlement. */
	private function createDeposit(array $properties = []): \invoicing\Invoicing {

		return $this->createInvoicingIn(self::INCLUDING_VAT, 5.5, $properties + [
			'profile' => \invoicing\Invoicing::DEPOSIT,
			'type' => 386,
			'date' => $this->getDepositDate(),
			'priceExcludingVat' => self::EXCLUDING_VAT,
			'vat' => self::VAT,
			'paymentAmount' => 0.0,
			'vatByRate' => [
				['vatRate' => 5.5, 'amount' => 356.00, 'vat' => 19.58],
				['vatRate' => 20.0, 'amount' => 31.25, 'vat' => 6.25],
			],
		]);

	}

	private function getDepositDate(): string {

		return $this->dayAfterEnd(-30);

	}

	/** L'import de l'écran de précomptabilité, sur le mois de l'acompte : c'est lui qui l'écrit au 409. */
	private function importDeposit(\invoicing\Invoicing $eInvoicing): void {

		$this->setAdminOnline();

		\preaccounting\ImportLib::do($this->getStructureAccounting(), 'invoicing', substr($eInvoicing['date'], 0, 7).'-01', $this->getRegister(), \invoicing\Invoicing::IN);

	}

	private function removeDeposit(\invoicing\Invoicing $eInvoicing): void {

		// Sans `build()` : le retrait du décor n'est pas le geste éprouvé, et seul le statut sort la pièce des lectures.
		\invoicing\Invoicing::model()->update($eInvoicing, ['status' => \invoicing\Invoicing::ERROR]);

	}

	private function requireCashAccounting(): bool {

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		$this->setAccountingMode(FinancialYear::ACCOUNTING);
		$this->setAccountingType(FinancialYear::CASH);
		$this->setHasVat(TRUE);
		$this->setVatChargeability(\structure\Configuration::DEBIT);

		return TRUE;

	}

	/**
	 * Les exercices 2026 et 2027 de la structure de référence, contigus et tenus de la même façon, le jour au 16/11/2026,
	 * comme ClosingAccrualPreviousTest.
	 */
	private function requireTwoYears(string $accountingType): bool {

		$this->setClock('2026-11-16 10:00:00');

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		if(
			$this->assertDecorPresent($this->getFinancialYear()['endDate'] === '2026-12-31', 'un exercice 2026 de la structure de référence, clos au 31/12') === FALSE or
			$this->assertDecorPresent($this->getYear('2027-12-31')['startDate'] === '2027-01-01', 'un exercice 2027 de la structure de référence, contigu') === FALSE
		) {
			return FALSE;
		}

		$this->setYear('2026-06-01', $accountingType);
		$this->setYear('2027-06-01', $accountingType);
		$this->setHasVat(TRUE);
		$this->setVatChargeability(\structure\Configuration::DEBIT);

		return TRUE;

	}

	/** La tenue et le mode de l'exercice qui porte le jour, écrits sans build() comme `setAccountingType()` le fait de l'exercice du jour. */
	private function setYear(string $date, string $accountingType, string $accountingMode = FinancialYear::ACCOUNTING): void {

		FinancialYear::model()
			->whereStartDate('<=', $date)
			->whereEndDate('>=', $date)
			->update(['accountingType' => $accountingType, 'accountingMode' => $accountingMode]);

		FinancialYearLib::deleteCache($this->eStructure);

	}

	private function getYear(string $date): FinancialYear {
		return FinancialYearLib::getFinancialYearForDate($date, FinancialYearLib::getAll());
	}

	/** La constatation de l'exercice du jour, l'acompte coché sur le compte d'achat, comme la page l'écrit. */
	private function writeClosing(array $candidates): void {

		$eFinancialYear = $this->getFinancialYear();

		$candidates = array_map(function(array $candidate) {
			$candidate = ClosingAccrualLib::applyProofAccounts($this->getFinancialYear(), [$candidate], $this->getAccounts(), ['accountNumber' => [$candidate['key'] => self::ACCOUNT_PURCHASE]])[0];
			$candidate['isChecked'] = TRUE;
			return $candidate;
		}, $candidates);

		ClosingAccrualLib::writeEntry(
			$eFinancialYear,
			ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_ACCRUAL, ReconciliationLib::CHECK_ACCRUAL),
			$candidates,
			ClosingAccrualLib::getEntryLines($candidates, $this->getAccounts(), $eFinancialYear),
			FinancialYearUi::getReconciliationDescription(ReconciliationLib::CHECK_ACCRUAL, $eFinancialYear)
		);

	}

	/**
	 * La clôture de 2026 puis l'ouverture de 2027 telles que l'écran les passe, comme ClosingAccrualPreviousTest : le
	 * journal des extournes est coché d'office à l'écran ; décoché, la constatation reste au 408 par les à-nouveaux.
	 */
	private function closeAndOpen(bool $isReversableChecked = TRUE): void {

		$eFinancialYearPrevious = $this->getYear('2026-12-31');

		\journal\OperationLib::setNumbers($eFinancialYearPrevious);

		// Sans `build()` ni la clôture entière : le cas ne regarde que l'ouverture qui suit un exercice clos
		FinancialYear::model()->whereId($eFinancialYearPrevious['id'])->update(['status' => FinancialYear::CLOSE, 'closeDate' => '2027-01-05']);
		FinancialYearLib::deleteCache($this->eStructure);

		$this->setAdminOnline();

		$journalCodes = $isReversableChecked ? [(string)\journal\JournalCodeLib::askReversable()['id']] : [];

		FinancialYearLib::openFinancialYear($this->getYear('2027-12-31'), $journalCodes);

		FinancialYearLib::deleteCache($this->eStructure);

	}

	private function getDepositOperations(string $hash): \Collection {

		return \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereHash($hash)
			->whereAccountLabel('LIKE', \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS.'%')
			->getCollection();

	}

	/** Une écriture au crédit du 409 du fournisseur, saisie comme au livre journal, qui solde l'acompte avec sa définitive. */
	private function createDepositCredit(\invoicing\Invoicing $eInvoicing, float $amount): \Collection {

		$_POST['journalCode'] = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_BUY)['id'];

		$cOperation = \journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $this->getFinancialYear()['id'],
			'date' => [0 => $this->dayAfterEnd(-5)],
			'accountNumber' => [0 => \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS],
			'accountLabel' => [0 => $this->pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS)],
			'description' => [0 => 'Acompte soldé par la définitive'],
			'document' => [0 => ''],
			'thirdParty' => [0 => $eInvoicing['seller']['id']],
			'type' => [0 => \journal\Operation::CREDIT],
			'amount' => [0 => $amount],
			'vatRate' => [0 => 0.0],
			'vatValue' => [0 => 0.0],
		]);

		$_POST = [];

		if($cOperation->empty()) {
			throw new \Exception('la saisie du décor a échoué sur le compte '.\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS);
		}

		return \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereId('IN', $cOperation->getIds())
			->whereAccountLabel('LIKE', \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS.'%')
			->getCollection();

	}

	/** Le lettrage manuel du 409, comme la vue d'un tiers le pose (`journal\LetteringLib::letter()`). */
	private function letter(\Collection ...$ccOperation): void {

		$ids = array_merge(...array_map(fn(\Collection $cOperation) => $cOperation->getIds(), $ccOperation));

		$cOperation = \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereId('IN', $ids)
			->getCollection();

		$fw = new \FailWatch();

		\journal\LetteringLib::letter($this->getFinancialYear(), $cOperation, $cOperation->getIds());

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('lettrage du décor refusé : '.json_encode($fw->get())));

	}

	/** Les lignes d'écriture d'une candidate cochée, compte, sens et montant, dans leur ordre. */
	private function getLines(array $candidate): array {

		$candidate = ClosingAccrualLib::applyProofAccounts($this->getFinancialYear(), [$candidate], $this->getAccounts(), ['accountNumber' => [$candidate['key'] => self::ACCOUNT_PURCHASE]])[0];
		$candidate['isChecked'] = TRUE;

		return array_map(fn(array $line) => $line['accountLabel'].' '.match($line['type']) {
			\journal\Operation::DEBIT => 'D',
			\journal\Operation::CREDIT => 'C',
		}.' '.(float)$line['amount'], ClosingAccrualLib::getEntryLines([$candidate], $this->getAccounts(), $this->getFinancialYear()));

	}

	private function getGroupOf(array $candidate): string {

		$check = $this->getAccrualCheck();

		foreach(ClosingAccrualLib::getScreenData($this->getFinancialYear(), $check)['groups'] as $group) {
			foreach($group['candidates'] as $candidateGroup) {
				if($candidateGroup['key'] === $candidate['key']) {
					return $group['key'];
				}
			}
		}

		return '';

	}

	private function getAccrualCheck(): array {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		$checks = ClosingLib::getChecks($eStructure, $eFinancialYear, ClosingLib::getChecksData($eStructure, $eFinancialYear));

		return array_values(array_filter($checks, fn($check) => $check['key'] === 'accrual'))[0];

	}

	/** L'acompte posé par le cas, retrouvé parmi les candidates, ou NULL quand il n'est pas proposé. */
	private function getCandidate(\invoicing\Invoicing $eInvoicing): ?array {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		foreach(ClosingAccrualLib::getCandidates($eStructure, $eFinancialYear, \account\AccountLib::deferred($eStructure, $eFinancialYear)) as $candidate) {

			if($candidate['source'] === ClosingAccrualLib::SOURCE_PURCHASE_DEPOSIT and $candidate['id'] === $eInvoicing['id']) {
				return $candidate;
			}

		}

		return NULL;

	}

	/** Les comptes d'une candidate, en chaînes : un numéro de compte tout en chiffres devient un entier en clé de tableau. */
	private function getAccountNumbers(array $candidate): array {

		return array_map(strval(...), array_keys($candidate['accounts']));

	}

	private function pad(string $class): string {

		return \account\AccountLabelLib::pad($class);

	}

	/** Un jour compté depuis le dernier de l'exercice : 0 est ce dernier jour, 1 le premier de l'exercice suivant. */
	private function dayAfterEnd(int $days): string {

		return date('Y-m-d', strtotime($this->getFinancialYear()['endDate'].' '.($days < 0 ? $days : '+'.$days).' days'));

	}

	private function dayBeforeStart(int $days): string {

		return date('Y-m-d', strtotime($this->getFinancialYear()['startDate'].' -'.$days.' days'));

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		// Sans `build()` : le décor bascule l'assujettissement pour chaque régime de la boucle, sans
		// la date d'effet que le formulaire de configuration exigerait et que le cas n'éprouve pas.
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
