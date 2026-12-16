<?php
namespace financialYear;

/**
 * La clôture en trésorerie d'une facture reçue dont une déclaration a déjà déduit la taxe avant le règlement
 * (ClosingAccrualLib::getVatDeducted(), vat\DeclarationPurchaseLib::getDeductedDueAt()) : la dette se constate au 401, et
 * la taxe que la déclaration a déduite se solde au débit du 44585 au lieu d'être posée une seconde fois au 44586. La
 * taxe d'un bien est exigible à la livraison (CGI, art. 269, 2, a) et se déduit au titre du mois où le droit naît
 * (CGI, art. 271, I, 2 et 3) : c'est la déclaration de ce mois qui l'a constatée, au 44566 ou au 44562 contre le 44585.
 *
 * Le décor est celui de ClosingAccrualTrace : l'exercice 2026 de la structure de référence, tenu en trésorerie, et les
 * pièces que chaque cas pose. Une facture de novembre 2026 est déclarée par la CA3 de novembre, déposée le 10/12/2026 ;
 * la clôture se lit au 31/12/2026. Les montants attendus sont posés à la main depuis la règle : 100 € HT à 20 %, 20 € de
 * taxe, déduits par la CA3, la clôture débite 100 au 607 et 20 au 44585 et crédite 120 au 401.
 *
 * Seules les pièces du cas se lisent, par leur clé : la structure de référence porte ses propres pièces.
 *
 * Lancement : dev/test package=financialYear file=ClosingAccrualDeclared
 */
class ClosingAccrualDeclaredTest extends \preaccounting\FecFixtureTest {

	const string ACCOUNT_ASSET = '2154';
	const string ACCOUNT_SERVICE = '6226';

	/**
	 * Un bien de 100 € HT déclaré en novembre, rien de réglé : la facture arrive cochée, sa taxe au débit du 44585 et
	 * plus rien au 44586. Écrite, la clôture solde le 44585 que la constatation avait crédité.
	 */
	public function testGoods(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);
		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$candidate = $this->getCandidate($eInvoicing);

		$this->assertEquals(TRUE, $candidate['isChecked'], 'la facture tracée arrive cochée');
		$this->assertEquals([$this->label(self::ACCOUNT_PURCHASE) => 20.00], $candidate['vatDeducted'], 'toute sa taxe est déjà déduite');
		$this->assertEquals([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS).' C 120',
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS).' D 20',
			$this->label(self::ACCOUNT_PURCHASE).' D 100',
		], $this->getLines([$candidate]), 'la charge, le 44585 au débit, la dette au 401');

		$this->writeClosing([$candidate]);

		$this->assertEquals(0.0, $this->getDeductedBalance($eInvoicing), 'le 44585 de la facture est soldé par la clôture');

	}

	/** Du matériel de 10 000 € HT, 2 000 € au 44562 par la trace : la clôture solde le 44585 par cette part, la dette reste au 401. */
	public function testAsset(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(10000.00, self::ACCOUNT_ASSET);
		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$this->assertEquals([$eInvoicing['id'] => ['vat' => 0.0, 'vatAsset' => 2000.00]], $this->getRemaining($eInvoicing), 'la trace au 44562');

		$candidate = $this->getCandidate($eInvoicing);

		$this->assertEquals([$this->label(self::ACCOUNT_ASSET) => 2000.00], $candidate['vatDeducted'], 'la part 44562 sur l\'immobilisation');
		$this->assertEquals([
			$this->label(self::ACCOUNT_ASSET).' D 10000',
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS).' C 12000',
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS).' D 2000',
		], $this->getLines([$candidate]), 'l\'immobilisation, le 44585, la dette au 401');

		$this->writeClosing([$candidate]);

		$this->assertEquals(0.0, $this->getDeductedBalance($eInvoicing), 'le 44585 de la facture est soldé');

	}

	/**
	 * Un bien de 100 € HT à 20 % et une prestation de 50 € HT à 10 %, sur une facture qui ne dit rien de son
	 * exigibilité : la clôture met la taxe de la prestation en attente (44589). Sur le choix de la période, la
	 * déclaration a tout déduit, 25 € : le bien se sert d'abord, 20 €, la prestation prend les 5 € qui restent. Une trace
	 * qui n'aurait couvert que le bien laisse la prestation au 44589.
	 */
	public function testGoodsAndPendingService(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createMixed();
		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$candidate = $this->getCandidate($eInvoicing);

		$this->assertEquals([
			$this->label(self::ACCOUNT_PURCHASE) => $this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS),
			$this->label(self::ACCOUNT_SERVICE) => $this->label(\account\AccountSetting::VAT_BUY_PENDING_CLASS),
		], $this->sortByAccount($candidate['vatLabels']), 'le bien à payer, la prestation en attente, comme aujourd\'hui');
		$this->assertEquals([$this->label(self::ACCOUNT_PURCHASE) => 20.00, $this->label(self::ACCOUNT_SERVICE) => 5.00], $candidate['vatDeducted'], 'la trace couvre les deux');
		$this->assertEquals([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS).' C 175',
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS).' D 25',
			$this->label(self::ACCOUNT_PURCHASE).' D 100',
			$this->label(self::ACCOUNT_SERVICE).' D 50',
		], $this->getLines([$candidate]), 'toute la taxe au 44585');

		// Sans `build()` : la trace ramenée à la taxe du bien est celle qu'aurait écrite une déclaration qui n'en prend que
		// le bien, le cas ne regarde que la part qui reste à la prestation
		\vat\DeclarationPurchase::model()->whereInvoicing($eInvoicing)->update(['vat' => 20.00]);

		$candidate = $this->getCandidate($eInvoicing);

		$this->assertEquals([$this->label(self::ACCOUNT_PURCHASE) => 20.00], $candidate['vatDeducted'], 'la trace ne couvre que le bien');
		$this->assertEquals([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS).' C 175',
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS).' D 20',
			$this->label(\account\AccountSetting::VAT_BUY_PENDING_CLASS).' D 5',
			$this->label(self::ACCOUNT_PURCHASE).' D 100',
			$this->label(self::ACCOUNT_SERVICE).' D 50',
		], $this->getLines([$candidate]), 'la prestation garde son 44589');

	}

	/**
	 * Réglée pour moitié le 15/12/2026, après la période et avant le dernier jour : le règlement a repris 10 € de la
	 * trace (20 × 60 / 120), il en reste 10 €, ce qui reste dû de la facture, 50 € HT et 10 € de taxe.
	 */
	public function testPartlyPaidBeforeEnd(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);
		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$this->pay($eInvoicing, 60.00, '2026-12-15');

		$this->assertEquals([$eInvoicing['id'] => ['vat' => 10.00, 'vatAsset' => 0.0]], $this->getRemaining($eInvoicing), 'le reste de la trace au dernier jour');

		$candidate = $this->getCandidate($eInvoicing);

		$this->assertEquals([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS).' C 60',
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS).' D 10',
			$this->label(self::ACCOUNT_PURCHASE).' D 50',
		], $this->getLines([$candidate]), 'la moitié due, sa taxe au 44585');

		$this->pay($eInvoicing, 60.00, '2027-01-15');

		$this->assertEquals([$eInvoicing['id'] => ['vat' => 10.00, 'vatAsset' => 0.0]], $this->getRemaining($eInvoicing), 'un règlement d\'après le dernier jour ne change pas le reste');

	}

	/**
	 * Ce que l'écran dit sous la facture tracée (bout 1b-4c) : la période de la CA3 qui l'a déduite et les 20 € de sa
	 * trace, cochée ou non, l'écran cachant la phrase sur la case cochée. Une facture livrée en décembre, que la CA3 de
	 * novembre ne déclare pas, n'a pas de phrase.
	 */
	public function testScreenSignal(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);
		$eInvoicingDecember = $this->createPurchase(50.00, deliveredAt: '2026-12-05');
		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$candidate = $this->getCandidate($eInvoicing);
		$candidateDecember = $this->getCandidate($eInvoicingDecember);

		$this->assertEquals(['from' => '2026-11-01', 'to' => '2026-11-30'], $candidate['vatDeductedPeriod'], 'la période de la CA3 qui a déduit la taxe');
		$this->assertEquals(['from' => '2026-11-01', 'to' => '2026-11-30', 'amount' => 20.00], ClosingAccrualLib::getDeductedSignal($candidate), 'la phrase dit la période et les 20 € de la trace');
		$this->assertEquals([NULL, NULL], [$candidateDecember['vatDeductedPeriod'], ClosingAccrualLib::getDeductedSignal($candidateDecember)], 'une facture que la CA3 ne déclare pas n\'a pas de phrase');

		$screen = $this->getScreenData([$candidate, $candidateDecember]);
		$signals = array_column(array_merge(...array_column($screen['groups'], 'candidates')), 'deductedSignal', 'key');

		$this->assertEquals([$candidate['key'] => ['from' => '2026-11-01', 'to' => '2026-11-30', 'amount' => 20.00], $candidateDecember['key'] => NULL], $signals, 'les groupes portent la phrase de la seule facture tracée');

	}

	/** Réglée de 60 € sur 120 € avant le dernier jour, la facture laisse 10 € de sa trace, que la phrase dit. */
	public function testScreenSignalPartlyPaid(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);
		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$this->pay($eInvoicing, 60.00, '2026-12-15');

		$this->assertEquals(['from' => '2026-11-01', 'to' => '2026-11-30', 'amount' => 10.00], ClosingAccrualLib::getDeductedSignal($this->getCandidate($eInvoicing)), 'la phrase dit le reste de la trace');

	}

	/**
	 * Une trace plus forte que la taxe de la facture, 25 € pour 20 € : la clôture n'en solde que 20 €, la taxe due. Plus
	 * faible, 15 € : les 5 € qu'elle ne couvre pas restent au 44586.
	 */
	public function testCapped(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);
		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		// Sans `build()` : une trace qui dépasse la taxe due est celle d'acomptes repris au-delà (DeclarationPurchaseLib::getTaken()),
		// le cas ne regarde que le plafond de la clôture
		\vat\DeclarationPurchase::model()->whereInvoicing($eInvoicing)->update(['vat' => 25.00]);

		$this->assertEquals([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS).' C 120',
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS).' D 20',
			$this->label(self::ACCOUNT_PURCHASE).' D 100',
		], $this->getLines([$this->getCandidate($eInvoicing)]), 'jamais plus que la taxe de la facture');

		\vat\DeclarationPurchase::model()->whereInvoicing($eInvoicing)->update(['vat' => 15.00]);

		$this->assertEquals([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS).' C 120',
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS).' D 15',
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS).' D 5',
			$this->label(self::ACCOUNT_PURCHASE).' D 100',
		], $this->getLines([$this->getCandidate($eInvoicing)]), 'le surplus garde le 44586');

	}

	/**
	 * Deux bornes que la trace ne passe pas : sa déclaration finit après le dernier jour, ou sa constatation est écrite
	 * dans l'exercice suivant, comme quand la déclaration est déposée une fois l'exercice clos. La clôture est alors celle
	 * d'aujourd'hui : décochée, au 44586.
	 */
	public function testTraceOutsideYear(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eFinancialYearNext = FinancialYearLib::getFinancialYearForDate('2027-01-15', FinancialYearLib::getAll());

		if($this->assertDecorPresent($eFinancialYearNext->notEmpty(), 'un exercice 2027 de la structure de référence') === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);
		$eDeclaration = $this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$unchanged = [
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS).' C 120',
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS).' D 20',
			$this->label(self::ACCOUNT_PURCHASE).' D 100',
		];

		// Sans `build()` : la période de janvier 2027 demanderait la CA3 et l'exercice suivants, le cas ne regarde que la date
		// de fin que la trace lit
		\vat\Declaration::model()->update($eDeclaration, ['from' => '2027-01-01', 'to' => '2027-01-31']);

		$candidate = $this->getCandidate($eInvoicing);

		$this->assertEquals([[], FALSE, $unchanged], [$candidate['vatDeducted'], $candidate['isChecked'], $this->getLines([$candidate])], 'déclaration finie après le dernier jour');

		\vat\Declaration::model()->update($eDeclaration, ['from' => '2026-11-01', 'to' => '2026-11-30']);

		$this->assertEquals(TRUE, $this->getCandidate($eInvoicing)['isChecked'], 'remise en novembre, la trace compte de nouveau');

		// Sans `build()` : une constatation écrite dans l'exercice suivant est celle d'une déclaration déposée après la
		// clôture (DeclarationPurchaseLib::writeFinding()), le cas ne regarde que l'exercice où elle vit
		\journal\Operation::model()
			->whereHash($this->getTrace($eInvoicing)['hash'])
			->update(['financialYear' => $eFinancialYearNext['id']]);

		$candidate = $this->getCandidate($eInvoicing);

		$this->assertEquals([[], FALSE, $unchanged], [$candidate['vatDeducted'], $candidate['isChecked'], $this->getLines([$candidate])], 'constatation dans l\'exercice suivant');

	}

	/**
	 * Le livre des recettes n'a pas le point et sa déclaration n'écrit pas de constatation : aucune candidate, aucun
	 * 44585. Lu comme le bilan d'entrée qui le suit le lit (`ClosingAccrualLib::getUnsettled()`, EntryBalanceLib), la
	 * facture garde ses comptes d'aujourd'hui.
	 */
	public function testCashReceiptsAndEntryBalance(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$this->setAccountingMode(FinancialYear::CASH_RECEIPTS);

		$eInvoicing = $this->createPurchase(100.00);
		$this->depositNovember();

		$this->assertEquals(NULL, $this->getTrace($eInvoicing)['hash'] ?? NULL, 'aucune constatation au livre des recettes');
		$this->assertEquals([], $this->getCandidates(), 'aucune candidate');
		$this->assertEquals([], $this->getRemaining($eInvoicing), 'aucun reste de trace');

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		$unsettled = array_values(array_filter(
			ClosingAccrualLib::getUnsettled($eStructure, $eFinancialYear, \account\AccountLib::deferred($eStructure, $eFinancialYear), $eFinancialYear['startDate']),
			fn(array $candidate) => $candidate['source'] === ClosingAccrualLib::SOURCE_INVOICING and $candidate['id'] === $eInvoicing['id']
		));

		if($this->assertEquals(1, count($unsettled), 'le bilan d\'entrée lit la facture due') === FALSE) {
			return;
		}

		$this->assertEquals([[], [$this->label(self::ACCOUNT_PURCHASE) => $this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS)], 120.00], [$unsettled[0]['vatDeducted'], $unsettled[0]['vatLabels'], $unsettled[0]['amountIncludingVat']], 'comme aujourd\'hui');

	}

	/**
	 * Les quatre régimes croisés avec la tenue. Seule la comptabilité complète tenue en trésorerie et assujettie solde le
	 * 44585 : à l'engagement la facture est entrée par son import et n'est pas proposée, le livre des recettes n'a pas
	 * le point, et sans TVA aucune déclaration ne trace rien. Le livre des recettes n'a qu'une tenue, la trésorerie.
	 */
	public function testAcrossRegimes(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$tenues = ($accountingMode === FinancialYear::ACCOUNTING) ? [FinancialYear::ACCRUAL, FinancialYear::CASH] : [FinancialYear::CASH];

			foreach($tenues as $accountingType) {

				$label = $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$this->setClock('2026-11-16 10:00:00');
				$this->setAccountingMode($accountingMode);
				$this->setAccountingType($accountingType);
				$this->setHasVat($hasVat);

				$eInvoicing = $this->createPurchase(100.00);

				if($hasVat) {
					$this->depositNovember();
				}

				$this->setClock('2026-12-20 10:00:00');

				$candidate = $this->findCandidate($eInvoicing);

				if($accountingMode === FinancialYear::CASH_RECEIPTS) {
					$this->assertEquals([], $this->getCandidates(), $label.' : le livre des recettes n\'a pas le point');
				} else if($accountingType === FinancialYear::ACCRUAL) {
					$this->assertEquals(NULL, $candidate, $label.' : à l\'engagement, la facture n\'est pas proposée');
					$this->assertEquals([], array_filter(array_column($this->getCandidates(), 'vatDeducted')), $label.' : aucune candidate ne solde de 44585');
				} else if($hasVat) {
					$this->assertEquals([TRUE, [$this->label(self::ACCOUNT_PURCHASE) => 20.00]], [$candidate['isChecked'], $candidate['vatDeducted']], $label.' : cochée, sa taxe au 44585');
					$this->assertEquals(['from' => '2026-11-01', 'to' => '2026-11-30', 'amount' => 20.00], ClosingAccrualLib::getDeductedSignal($candidate), $label.' : la phrase sous la facture');
				} else {
					$this->assertEquals([FALSE, [], 0.0], [$candidate['isChecked'], $candidate['vatDeducted'], $candidate['vat']], $label.' : sans TVA, rien de déduit');
					$this->assertEquals(NULL, ClosingAccrualLib::getDeductedSignal($candidate), $label.' : sans TVA, pas de phrase');
				}

				// La facture du tour sort du décor des tours suivants, sans `build()` : le retrait n'est pas le geste éprouvé
				\invoicing\Invoicing::model()->update($eInvoicing, ['date' => '2025-12-31']);

			}

		});

	}

	/** Une vente due et un justificatif d'achat, sans trace : leurs comptes d'aujourd'hui, rien au 44585, décochés. */
	public function testCustomerAndProofUnchanged(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eSale = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => '2026-12-21'], withPayment: FALSE);
		$eProof = $this->createProof();

		$this->depositNovember();
		$this->setClock('2026-12-20 10:00:00');

		$candidates = $this->getCandidates();

		$sale = array_values(array_filter($candidates, fn(array $candidate) => $candidate['source'] === ClosingAccrualLib::SOURCE_SALE and $candidate['id'] === $eSale['id']));
		$proof = array_values(array_filter($candidates, fn(array $candidate) => $candidate['source'] === ClosingAccrualLib::SOURCE_PROOF and $candidate['id'] === $eProof['id']));

		if($this->assertDecorPresent(count($sale) === 1 and count($proof) === 1, 'la vente et le justificatif du cas sont proposés') === FALSE) {
			return;
		}

		$this->assertEquals([FALSE, [], [$this->label(self::ACCOUNT_SALE) => $this->label(\account\AccountSetting::VAT_CHARGES_TO_COLLECT_CLASS)]], [$sale[0]['isChecked'], $sale[0]['vatDeducted'], $sale[0]['vatLabels']], 'la vente, sa TVA à établir');
		$this->assertEquals([FALSE, []], [$proof[0]['isChecked'], $proof[0]['vatDeducted']], 'le justificatif, rien de déduit');

	}

	/**
	 * Un avoir reçu tracé, à montants négatifs comme à montants positifs (`Invoicing::isReversedEntry()`) : sa
	 * déclaration a passé la constatation au débit du 44585 (D 44585 / C 44566), et la clôture la solde au crédit du
	 * 44585, la créance sur le fournisseur au débit du 401.
	 */
	public function testCreditNote(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$expected = [
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS).' D 120',
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS).' C 20',
			$this->label(self::ACCOUNT_PURCHASE).' C 100',
		];

		foreach(['montants positifs' => 100.00, 'montants négatifs' => -100.00] as $label => $amountExcludingVat) {

			// Reçus en novembre : la CA3 de novembre ne trace que ce qui est arrivé dans sa période
			$this->setClock('2026-11-16 10:00:00');

			// L'avoir cite une facture de novembre plus forte que lui, comme vat\DeclarationPurchaseEntryTest : la ligne de
			// taxe de la période reste positive, l'avoir la diminue
			$eInvoicingCited = $this->createPurchase(200.00);
			// Le montant à payer d'un avoir à montants négatifs est négatif lui aussi : la ventilation se mesure sur le plus
			// fort des deux (`preaccounting\RatioTransactionLib::splitByVat()`)
			$eInvoicing = $this->createPurchase($amountExcludingVat, properties: [
				'type' => 381,
				'paymentAmount' => min(0.0, round($amountExcludingVat * 1.2, 2)),
				'raw' => ['preceding_invoice_references' => [['reference' => $eInvoicingCited['number']]]],
			]);
			$this->depositNovember();

			if($this->requireTrace($eInvoicing) === FALSE) {
				return;
			}

			$candidate = $this->getCandidate($eInvoicing);

			$this->assertEquals([TRUE, [$this->label(self::ACCOUNT_PURCHASE) => -20.00]], [$candidate['isChecked'], $candidate['vatDeducted']], 'avoir à '.$label.' : coché, sa part déduite dans le sens de la créance');
			$this->assertEquals($expected, $this->getLines([$candidate]), 'avoir à '.$label.' : le 44585 au crédit, la créance au 401');

			// L'avoir du tour et sa facture sortent du décor du tour suivant, sans `build()` : le retrait n'est pas le geste éprouvé
			\invoicing\Invoicing::model()->whereId('IN', [$eInvoicing['id'], $eInvoicingCited['id']])->update(['date' => '2025-12-31']);

		}

	}

	/**
	 * Le nombre de requêtes du reste de la trace (DeclarationPurchaseLib::getDeductedDueAt()) ne dépend pas du nombre de
	 * factures : une, puis dix factures tracées et réglées pour moitié le 15/12/2026, avant le dernier jour.
	 */
	public function testQueriesIndependentOfInvoicings(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$cInvoicing = new \Collection();

		for($i = 0; $i < 10; $i++) {
			$eInvoicing = $this->createPurchase(100.00);
			$cInvoicing[$eInvoicing['id']] = $eInvoicing;
		}

		$this->depositNovember();

		foreach($cInvoicing as $eInvoicing) {
			$this->pay($eInvoicing, 60.00, '2026-12-15');
		}

		$cInvoicingOne = new \Collection([$cInvoicing->first()['id'] => $cInvoicing->first()]);

		$count = function(\Collection $cInvoicing): array {

			$before = \Database::getQueryCount();
			$remaining = \vat\DeclarationPurchaseLib::getDeductedDueAt($this->getStructureAccounting(), $cInvoicing, $this->getFinancialYear());

			return [\Database::getQueryCount() - $before, $remaining];

		};

		// Une première lecture à blanc : les caches de la structure, des comptes et des exercices ne se comptent pas
		$count($cInvoicingOne);

		[$queriesOne, $remainingOne] = $count($cInvoicingOne);
		[$queriesTen, $remainingTen] = $count($cInvoicing);

		$this->assertEquals(array_fill_keys($cInvoicing->getIds(), ['vat' => 10.00, 'vatAsset' => 0.0]), $remainingTen, 'chacune garde 10 € de sa trace');
		$this->assertEquals($remainingOne, array_intersect_key($remainingTen, $remainingOne), 'la première se lit seule comme avec les autres');
		$this->assertEquals($queriesOne, $queriesTen, 'autant de requêtes pour dix factures que pour une ('.$queriesOne.' et '.$queriesTen.')');

	}

	/**
	 * La part que la constatation du dépôt peut créditer au 44586 (DeclarationPurchaseLib::getAccruedRoom()) se lit en un
	 * nombre de requêtes qui ne dépend pas du nombre de traces : cinq biens livrés le 15/12/2026, constatés par la
	 * clôture de 2026 au 44586, puis la CA3 de décembre, qui fige l'écriture. Une, deux puis cinq traces : chacune a 20 €
	 * de place, la taxe que la clôture a débitée.
	 */
	public function testFindingQueriesIndependentOfInvoicings(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$cInvoicing = new \Collection();

		for($i = 0; $i < 5; $i++) {
			$eInvoicing = $this->createPurchase(100.00, deliveredAt: '2026-12-15');
			$cInvoicing[$eInvoicing['id']] = $eInvoicing;
		}

		$candidates = [];

		foreach($cInvoicing as $eInvoicing) {
			$candidates[] = ['isChecked' => TRUE] + $this->getCandidate($eInvoicing);
		}

		$this->writeClosing($candidates);

		$this->depositDecember();

		foreach($cInvoicing as $eInvoicing) {
			if($this->requireTrace($eInvoicing) === FALSE) {
				return;
			}
		}

		// La sélection de writeFinding()
		$cDeclarationPurchase = \vat\DeclarationPurchase::model()
			->select([
				'id', 'vat', 'vatAsset',
				'invoicing' => ['number', 'seller'],
			])
			->whereInvoicing('IN', $cInvoicing->getIds())
			->getCollection(index: 'id');

		$getAccruedRoom = new \ReflectionMethod(\vat\DeclarationPurchaseLib::class, 'getAccruedRoom');
		$eFinancialYear = $this->getFinancialYear();

		$count = function(int $traces) use($getAccruedRoom, $eFinancialYear, $cDeclarationPurchase): array {

			$cDeclarationPurchaseRead = new \Collection(array_slice($cDeclarationPurchase->getArrayCopy(), 0, $traces, TRUE));

			$before = \Database::getQueryCount();
			$room = $getAccruedRoom->invoke(NULL, $eFinancialYear, $cDeclarationPurchaseRead);

			return [\Database::getQueryCount() - $before, $room];

		};

		// Une première lecture à blanc : les caches de la structure, des comptes et des exercices ne se comptent pas
		$count(1);

		[$queriesOne, $roomOne] = $count(1);
		[$queriesTwo, ] = $count(2);
		[$queriesFive, $roomFive] = $count(5);

		$this->assertEquals(array_fill_keys($cDeclarationPurchase->getIds(), 20.00), $roomFive, 'chaque trace a la place des 20 € que la clôture a débités');
		$this->assertEquals($roomOne, array_intersect_key($roomFive, $roomOne), 'la première se lit seule comme avec les autres');
		$this->assertEquals([$queriesOne, $queriesOne], [$queriesTwo, $queriesFive], 'autant de requêtes pour deux et cinq traces que pour une ('.$queriesOne.', '.$queriesTwo.' et '.$queriesFive.')');

	}

	/**
	 * L'export des factures reçues lit la part déduite de leurs règlements et sa part au 44586 (`vatDeclarationPurchase`)
	 * en un nombre de requêtes qui ne dépend pas du nombre de factures tracées : cinq biens de novembre déduits par la CA3
	 * de novembre, chacun réglé 120 € le 15/12/2026. Une, deux puis cinq factures : chacune solde ses 20 € au 44585.
	 */
	public function testExportQueriesIndependentOfInvoicings(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$invoicingIds = [];

		for($i = 0; $i < 5; $i++) {
			$invoicingIds[] = $this->createPurchase(100.00)['id'];
		}

		$this->depositNovember();

		foreach(\invoicing\InvoicingLib::getByIds($invoicingIds) as $eInvoicing) {
			$this->pay($eInvoicing, 120.00, '2026-12-15');
		}

		$cAccount = $this->getAccounts();
		$tableDeclarationPurchase = \vat\DeclarationPurchase::model()->getTable();

		$export = function(int $invoicings) use($cAccount, $invoicingIds, $tableDeclarationPurchase): array {

			$cInvoicing = \preaccounting\InvoicingLib::getByIds(array_slice($invoicingIds, 0, $invoicings));

			ob_start();
			\Database::setDebug(TRUE);

			try {
				[$fec, ] = new \preaccounting\FecInvoicingLib($cAccount, cInvoicing: $cInvoicing)->generate();
			} finally {
				\Database::setDebug(FALSE);
				$trace = ob_get_clean();
			}

			$queries = count(array_filter(explode("\n", $trace), fn(string $line) => preg_match('/FROM (`[^`]+`\.)?`'.preg_quote($tableDeclarationPurchase, '/').'` AS `m1`/', $line) === 1));

			$deducted = [];

			foreach($fec as $line) {
				if(\account\AccountLabelLib::isFromClass($line[\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL], \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS)) {
					$deducted[$line[\preaccounting\FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID]] = round(($deducted[$line[\preaccounting\FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID]] ?? 0.0) + (float)$line[\preaccounting\FecLib::FEC_COLUMN_DEBIT] - (float)$line[\preaccounting\FecLib::FEC_COLUMN_CREDIT], 2);
				}
			}

			return [$queries, $deducted];

		};

		// Une première lecture à blanc : les caches de la structure, des comptes et des exercices ne se comptent pas
		$export(1);

		[$queriesOne, $deductedOne] = $export(1);
		[$queriesTwo, ] = $export(2);
		[$queriesFive, $deductedFive] = $export(5);

		$this->assertEquals(array_fill_keys($invoicingIds, 20.00), $deductedFive, 'chaque règlement solde au 44585 les 20 € que la CA3 a déduits');
		$this->assertEquals($deductedOne, array_intersect_key($deductedFive, $deductedOne), 'la première s\'exporte seule comme avec les autres');
		$this->assertEquals([$queriesOne, $queriesOne], [$queriesTwo, $queriesFive], 'autant de lectures des traces pour deux et cinq factures que pour une ('.$queriesOne.', '.$queriesTwo.' et '.$queriesFive.')');

	}

	/**
	 * La ligne du 44585 se rapproche de sa facture sous la collation de `document`, insensible à la casse, comme quand elle
	 * se cherchait par le numéro de la facture : un bien de novembre numéroté « FC-… », déduit par la CA3, dont la ligne
	 * de clôture porte « fc-… ». Elle solde toujours ses 20 € au 44585, à l'export (AccrualLib::getVatClosing()) comme au
	 * dépôt (AccrualLib::getVatClosingByInvoicing()).
	 */
	public function testClosingDeductedNumberCase(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00, properties: ['number' => 'FC-'.strtoupper(uniqid())]);
		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$this->writeClosing([$this->getCandidate($eInvoicing)]);

		$mOperationDeducted = fn() => \journal\Operation::model()
			->whereHash($this->getClosingHash())
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS.'%')
			->whereThirdParty($eInvoicing['seller']);

		// Sans `build()` : un numéro de pièce qui ne diffère de celui de la facture que par la casse est celui d'une ligne
		// reprise à la main, le cas ne regarde que le rapprochement
		$mOperationDeducted()->update(['document' => strtolower($eInvoicing['number'])]);

		$this->assertEquals([strtolower($eInvoicing['number']) => 20.00], $mOperationDeducted()->select(['document', 'amount'])->getCollection()->getColumn('amount', 'document'), 'la clôture a débité 20 € au 44585 sous le numéro en minuscules');

		$eInvoicingRead = \invoicing\Invoicing::model()
			->select(['id', 'number', 'seller'])
			->whereId($eInvoicing['id'])
			->get();

		$this->assertEquals(['vat' => 20.00, 'deducted' => 20.00], AccrualLib::getVatClosing($eInvoicingRead), 'à l\'export, les 20 € soldés au 44585 reviennent à la facture');
		$this->assertEquals(
			[$eInvoicing['id'] => [$this->getFinancialYear()['id'] => ['vat' => 20.00, 'deducted' => 20.00]]],
			AccrualLib::getVatClosingByInvoicing(new \Collection([$eInvoicing['id'] => $eInvoicingRead]), new \Collection([$this->getFinancialYear()])),
			'au dépôt, les 20 € soldés au 44585 reviennent à la facture'
		);

	}

	/**
	 * La place d'une trace quand la clôture a soldé une part de la taxe au 44585 (DeclarationPurchaseLib::getAccruedRoom()) :
	 * la CA3 de novembre trace 15 € sur les 20 € d'un bien, la clôture de 2026 solde ces 15 € au 44585 et débite les 5 € qui
	 * restent au 44586, puis la CA3 de décembre fige l'écriture. La constatation ne peut créditer au 44586 que ces 5 €.
	 */
	public function testFindingRoomAfterClosingSettledDeducted(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);
		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		// Sans `build()` : la trace ramenée à 15 € est celle d'une déclaration qui n'aurait pris qu'une part, le cas ne
		// regarde que ce que la clôture laisse au 44586
		\vat\DeclarationPurchase::model()->whereInvoicing($eInvoicing)->update(['vat' => 15.00]);

		$candidate = $this->getCandidate($eInvoicing);

		$this->assertEquals([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS).' C 120',
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS).' D 15',
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS).' D 5',
			$this->label(self::ACCOUNT_PURCHASE).' D 100',
		], $this->getLines([$candidate]), 'la clôture solde 15 € au 44585 et débite 5 € au 44586');

		$this->writeClosing([$candidate]);
		$this->depositDecember();

		// La sélection de writeFinding()
		$cDeclarationPurchase = \vat\DeclarationPurchase::model()
			->select([
				'id', 'vat', 'vatAsset',
				'invoicing' => ['number', 'seller'],
			])
			->whereInvoicing($eInvoicing)
			->getCollection(index: 'id');

		$room = new \ReflectionMethod(\vat\DeclarationPurchaseLib::class, 'getAccruedRoom')->invoke(NULL, $this->getFinancialYear(), $cDeclarationPurchase);

		$this->assertEquals(array_fill_keys($cDeclarationPurchase->getIds(), 5.00), $room, 'la place est le débit du 44586 de la clôture, 20 € moins les 15 € soldés au 44585');

	}

	/**
	 * Le règlement à l'engagement en 2027 d'un bien tracé dont la clôture a soldé la taxe au 44585 : rien ne bascule,
	 * le 44566 a pris la taxe à la constatation. Une prestation tracée de la même facture n'est pas plus en attente au
	 * 44589 : sur la facture mixte, ni le 44586 ni le 44589 ne bougent, et le 44566 n'a pris que les 25 € de la trace.
	 */
	public function testPaidAtAccrualAfterTracedClosing(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);
		$eInvoicingMixed = $this->createMixed();
		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE or $this->requireTrace($eInvoicingMixed) === FALSE) {
			return;
		}

		$this->writeClosing([$this->getCandidate($eInvoicing), $this->getCandidate($eInvoicingMixed)]);

		$aggregates = $this->payNextYearAtAccrual([[$eInvoicing, 120.00], [$eInvoicingMixed, 175.00]]);

		if($aggregates === NULL) {
			return;
		}

		$this->assertEquals([$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => 120.00, $this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -120.00], $aggregates[0], 'le bien : la dette et la banque, rien en TVA');
		$this->assertEquals([$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => 175.00, $this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -175.00], $aggregates[1], 'la facture mixte : ni 44589 ni 44566');

	}

	/**
	 * Une trace de 15 € sur 20 : la clôture solde 15 € au 44585 et laisse 5 € au 44586. Réglée à l'engagement en 2027,
	 * la facture bascule ces 5 € du 44586 au 44566, et le 44586 de la facture finit à zéro.
	 */
	public function testPaidAtAccrualPartlyTraced(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);
		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		// Sans `build()` : la trace ramenée à 15 € est celle d'une déclaration qui n'aurait pris qu'une part, le cas ne
		// regarde que ce que la clôture laisse au 44586
		\vat\DeclarationPurchase::model()->whereInvoicing($eInvoicing)->update(['vat' => 15.00]);

		$this->writeClosing([$this->getCandidate($eInvoicing)]);

		$aggregates = $this->payNextYearAtAccrual([[$eInvoicing, 120.00]]);

		if($aggregates === NULL) {
			return;
		}

		$this->assertEquals([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => 120.00,
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 5.00,
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => -5.00,
			$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -120.00,
		], $aggregates[0], 'les 5 € restés au 44586 passent au 44566');

	}

	/**
	 * Deux factures sous le même numéro, de deux fournisseurs : l'une tracée et soldée au 44585 par la clôture, l'autre
	 * livrée en décembre, jamais tracée, constatée au 44586. Le règlement de la seconde bascule ses 20 € du 44586 au
	 * 44566 : la facture se reconnaît par son fournisseur, pas par son seul numéro.
	 */
	public function testPaidAtAccrualHomonym(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'Fournisseur homonyme du décor '.uniqid()]);

		// Sans build() : il ne vérifierait que le nom, que le test pose lui-même
		\thirdParty\ThirdPartyLib::create($eThirdParty);

		$this->setClock('2026-12-16 10:00:00');
		$eInvoicingOther = $this->createPurchase(100.00, deliveredAt: '2026-12-15', properties: ['number' => $eInvoicing['number'], 'seller' => $eThirdParty]);

		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$this->assertEquals(NULL, $this->getTrace($eInvoicingOther)['hash'] ?? NULL, 'la facture de décembre n\'est pas tracée');

		$this->writeClosing([$this->getCandidate($eInvoicing), ['isChecked' => TRUE] + $this->getCandidate($eInvoicingOther)]);

		$aggregates = $this->payNextYearAtAccrual([[$eInvoicing, 120.00], [$eInvoicingOther, 120.00]]);

		if($aggregates === NULL) {
			return;
		}

		$this->assertEquals(NULL, $aggregates[0][$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT)] ?? NULL, 'la facture tracée ne bascule rien');
		$this->assertEquals([-20.00, 20.00], [$aggregates[1][$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS)] ?? NULL, $aggregates[1][$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT)] ?? NULL], 'l\'homonyme jamais tracée bascule son 44586');

	}

	/**
	 * La déclaration déposée après l'écriture de clôture : la clôture a posé la taxe au 44586, la constatation écrit
	 * ensuite D 44566 / C 44585, et le dépôt refait la taxe de l'écriture de clôture, qui se reprend encore : D 44585 20
	 * au lieu de D 44586 20 (`ClosingAccrualLib::writeDeducted()`). Le 44585 de la facture est soldé dès le dépôt, et le
	 * règlement de 2027 à l'engagement ne solde que la dette (D 401 120 / C 512 120) : le 44566 n'est pas débité une
	 * seconde fois. Dans le décor la constatation reste dans l'exercice 2026, que rien ne clôt avant elle.
	 */
	public function testDeclaredAfterClosingEntry(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);
		$candidate = $this->getCandidate($eInvoicing);

		$this->assertEquals([[], FALSE], [$candidate['vatDeducted'], $candidate['isChecked']], 'sans trace, la clôture pose la taxe au 44586');

		$this->writeClosing([['isChecked' => TRUE] + $candidate]);
		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		// Lu avant le règlement, dont l'horloge en 2027 ne retrouve plus l'écriture des dettes de 2026
		$this->assertEquals(0.0, $this->getDeductedBalance($eInvoicing), 'le 44585 de la facture est soldé dès le dépôt');

		$aggregates = $this->payNextYearAtAccrual([[$eInvoicing, 120.00]]);

		if($aggregates === NULL) {
			return;
		}

		$this->assertEquals([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => 120.00,
			$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -120.00,
		], $aggregates[0], 'le règlement ne solde que la dette : la clôture refaite a soldé le 44585');

	}

	/**
	 * La déclaration déposée après l'écriture de clôture, le règlement importé avant elle, en 2027 tenu à l'engagement :
	 * la clôture débite 20 au 44586, le règlement du 15/01/2027 les bascule au 44566 (D 44566 20 / C 44586 20). La
	 * déclaration de novembre, déposée le 22/01/2027, déduit toujours 20 €, mais la constatation n'écrit rien : la taxe
	 * est déjà au 44566. Au grand livre, 44566 à 20, le 44585, le 44586 et le 401 à zéro.
	 *
	 * La trace porte son empreinte sans écriture : un second passage du dépôt ne la rejoue pas, le règlement garde sa
	 * part de la trace, et la clôture de 2026 ne la lit pas plus qu'une constatation écrite en 2027. L'export du
	 * règlement, refait après le dépôt, rend la pièce du journal.
	 */
	public function testPaidAtAccrualBeforeLateDeposit(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);
		$eFinancialYearClosed = $this->getFinancialYear();

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();

		if($this->closeYear(FinancialYear::ACCRUAL) === FALSE) {
			return;
		}

		$payment = $this->payAndImport($eInvoicing, 120.00, '2027-01-15');

		if($payment === NULL) {
			return;
		}

		[$ePayment, $hashPayment] = $payment;

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => 120.00,
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00,
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => -20.00,
			$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -120.00,
		]), $this->sortByAccount($this->aggregateOperations($hashPayment)), 'avant le dépôt, le règlement bascule le 44586 de la clôture au 44566');

		$eDeclaration = $this->depositNovember('2027-01-22 10:00:00', '2027-01-25 10:00:00');

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$eDeclarationPurchase = $this->getTrace($eInvoicing);

		$this->assertEquals([20.00, 0.00], [(float)$eDeclarationPurchase['vat'], (float)$eDeclarationPurchase['vatAsset']], 'la déclaration déduit toujours la taxe de la facture');
		$this->assertEquals([], $this->aggregateOperations($eDeclarationPurchase['hash']), 'la constatation n\'écrit rien : la taxe est déjà au 44566');

		$hashes = [$hashClosing, $hashPayment, $eDeclarationPurchase['hash']];
		$expected = [
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 0.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		];

		$this->assertEquals($expected, $this->getBalances($hashes), 'la taxe déduite une fois, au 44566 ; le 44585, le 44586 et le 401 soldés');

		// Second passage du dépôt : la trace a son empreinte, il n'en écrit rien de plus
		\vat\DeclarationPurchaseLib::writeEntry($eDeclaration);

		$this->assertEquals($expected, $this->getBalances($hashes), 'un second passage du dépôt ne rejoue pas la trace');
		$this->assertEquals(0, \journal\Operation::model()->whereVatDeclaration($eDeclaration)->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS.'%')->count(), 'aucune ligne au 44585 rattachée à la déclaration');

		$this->assertEquals([$ePayment['id'] => ['vat' => 20.00, 'vatAsset' => 0.00]], \vat\DeclarationPurchaseLib::getDeducted($this->getStructureAccounting(), $eInvoicing), 'le règlement garde sa part de la trace');

		$this->assertEquals([], \vat\DeclarationPurchaseLib::getDeductedDueAt($this->getStructureAccounting(), new \Collection([$eInvoicing['id'] => $eInvoicing]), $eFinancialYearClosed), 'la clôture de 2026 ne lit pas la trace, comme elle ne lirait pas une constatation écrite en 2027');

		$this->assertEquals(
			$this->sortByAccount($this->aggregateOperations($hashPayment)),
			$this->sortByAccount($this->aggregateFec($this->getPaymentExport($ePayment))),
			'l\'export du règlement refait après le dépôt rend la pièce du journal'
		);

	}

	/**
	 * Deux règlements de 60 € autour du dépôt, en 2027 tenu à l'engagement : le premier, importé avant le dépôt, bascule
	 * 10 € du 44586 au 44566 ; la constatation n'écrit que le reste, au 44586 que la clôture de 2026, close, a débité :
	 * D 44566 10 / C 44586 10, et la trace le porte (`vatAccrued`) ; le second, importé après, ne bascule rien
	 * (D 401 60 / C 512 60). Au grand livre, 44566 à 20, le 44585, le 44586 et le 401 à zéro, dès le dépôt pour le
	 * 44586. La constatation écrite en 2027 n'est pas plus lue par la clôture de 2026 que la trace sans écriture.
	 */
	public function testPaidAtAccrualAroundLateDeposit(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);
		$eFinancialYearClosed = $this->getFinancialYear();

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();

		if($this->closeYear(FinancialYear::ACCRUAL) === FALSE) {
			return;
		}

		$paymentFirst = $this->payAndImport($eInvoicing, 60.00, '2027-01-15');

		if($paymentFirst === NULL) {
			return;
		}

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => 60.00,
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 10.00,
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => -10.00,
			$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -60.00,
		]), $this->sortByAccount($this->aggregateOperations($paymentFirst[1])), 'le premier règlement bascule 10 € au 44566');

		$this->depositNovember('2027-01-22 10:00:00', '2027-01-28 10:00:00');

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$eDeclarationPurchase = $this->getTrace($eInvoicing);

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 10.00,
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => -10.00,
		]), $this->sortByAccount($this->aggregateOperations($eDeclarationPurchase['hash'])), 'la constatation n\'écrit que la part que le premier règlement n\'a pas basculée, au 44586');
		$this->assertEquals(10.00, (float)$eDeclarationPurchase['vatAccrued'], 'la trace porte la part créditée au 44586');
		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => -60.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		], $this->getBalances([$hashClosing, $paymentFirst[1], $eDeclarationPurchase['hash']]), 'après le dépôt, le 44586 et le 44585 soldés, le 401 attend le second règlement');

		$paymentSecond = $this->payAndImport($eInvoicing, 60.00, '2027-01-26');

		if($paymentSecond === NULL) {
			return;
		}

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => 60.00,
			$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -60.00,
		]), $this->sortByAccount($this->aggregateOperations($paymentSecond[1])), 'le second règlement ne bascule rien : la constatation a soldé le 44586');

		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 0.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		], $this->getBalances([$hashClosing, $paymentFirst[1], $eDeclarationPurchase['hash'], $paymentSecond[1]]), 'la taxe déduite une fois, au 44566 ; le 44585, le 44586 et le 401 soldés');

		$this->assertEquals([], \vat\DeclarationPurchaseLib::getDeductedDueAt($this->getStructureAccounting(), new \Collection([$eInvoicing['id'] => $eInvoicing]), $eFinancialYearClosed), 'la clôture de 2026 ne lit pas la constatation écrite en 2027');

	}

	/**
	 * L'ordre de testPaidAtAccrualBeforeLateDeposit() pour un avoir reçu de 100 € HT, 20 € de taxe, à montants positifs
	 * comme à montants négatifs (`Invoicing::isReversedEntry()`) : la clôture crédite 20 au 44586 (D 401 120 / C 607 100 / C 44586 20), le remboursement de 120 € du
	 * 15/01/2027 les reporte au 44566 (D 512 120 / C 401 120, D 44586 20 / C 44566 20). La déclaration de novembre,
	 * déposée le 22/01/2027, trace −20 et la constatation n'écrit rien pour l'avoir. Au grand livre, 44566 à −20, le
	 * 44585, le 44586 et le 401 à zéro.
	 */
	public function testCreditNoteRefundedBeforeLateDepositPositive(): void {
		$this->assertCreditNoteRefundedAroundLateDeposit(100.00, [120.00, 20.00], 0.00);
	}

	public function testCreditNoteRefundedBeforeLateDepositNegative(): void {
		$this->assertCreditNoteRefundedAroundLateDeposit(-100.00, [120.00, 20.00], 0.00);
	}

	/**
	 * Le miroir de testPaidAtAccrualAroundLateDeposit() pour le même avoir : le remboursement de 60 € du 15/01/2027
	 * reporte 10 € du 44586 au 44566 (D 512 60 / C 401 60, D 44586 10 / C 44566 10) ; la constatation n'écrit que le
	 * reste, au 44586 que la clôture a crédité, D 44586 10 / C 44566 10 ; le remboursement de 60 € du 26/01/2027 ne
	 * reporte rien (D 512 60 / C 401 60). Au grand livre, 44566 à −20, le 44585, le 44586 et le 401 à zéro. Les deux
	 * signes de l'avoir donnent les mêmes écritures : la ventilation du remboursement partiel compte dans le sens du
	 * document (`preaccounting\RatioTransactionLib::isOverpaid()`).
	 */
	public function testCreditNoteRefundedAroundLateDeposit(): void {
		$this->assertCreditNoteRefundedAroundLateDeposit(100.00, [60.00, 10.00], -10.00, [60.00, 10.00]);
	}

	public function testCreditNoteRefundedAroundLateDepositNegative(): void {
		$this->assertCreditNoteRefundedAroundLateDeposit(-100.00, [60.00, 10.00], -10.00, [60.00, 10.00]);
	}

	/**
	 * Un avoir reçu en novembre 2026, constaté par la clôture, 2027 tenu à l'engagement : remboursé par virement le
	 * 15/01/2027, la CA3 de novembre déposée le 22/01/2027, puis remboursé du reste le 26/01/2027 s'il y en a un. Les
	 * montants attendus sont ceux que le test donne, débit positif.
	 *
	 * @param array{0: float, 1: float} $refundBefore Le remboursement d'avant le dépôt et sa taxe
	 * @param float $findingExpected Ce que la constatation débite au 44566 pour l'avoir
	 * @param array{0: float, 1: float}|null $refundAfter Le remboursement d'après le dépôt et sa taxe
	 */
	private function assertCreditNoteRefundedAroundLateDeposit(float $amountExcludingVat, array $refundBefore, float $findingExpected, ?array $refundAfter = NULL): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$label = ($amountExcludingVat > 0.0) ? 'avoir à montants positifs' : 'avoir à montants négatifs';
		$sign = ($amountExcludingVat > 0.0) ? 1 : -1;

		// L'avoir cite une facture de novembre plus forte que lui, comme testCreditNote() : la ligne de taxe de la période
		// reste positive. Cette facture, ni réglée ni constatée par la clôture, n'entre que dans la constatation du dépôt
		$eInvoicingCited = $this->createPurchase(200.00);
		$eInvoicing = $this->createPurchase($amountExcludingVat, properties: [
			'type' => 381,
			'paymentAmount' => min(0.0, round($amountExcludingVat * 1.2, 2)),
			'raw' => ['preceding_invoice_references' => [['reference' => $eInvoicingCited['number']]]],
		]);

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();

		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 120.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 0.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => -20.00,
		], $this->getBalances([$hashClosing]), $label.' : la clôture crédite 20 au 44586, la créance au 401');

		if($this->closeYear(FinancialYear::ACCRUAL) === FALSE) {
			return;
		}

		[$amountBefore, $vatBefore] = $refundBefore;
		$paymentBefore = $this->payAndImport($eInvoicing, $sign * $amountBefore, '2027-01-15', \bank\Cashflow::CREDIT);

		if($paymentBefore === NULL) {
			return;
		}

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => -$amountBefore,
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => -$vatBefore,
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => $vatBefore,
			$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => $amountBefore,
		]), $this->sortByAccount($this->aggregateOperations($paymentBefore[1])), $label.' : avant le dépôt, le remboursement reporte le 44586 de la clôture au 44566');

		$this->depositNovember('2027-01-22 10:00:00', '2027-01-25 10:00:00');

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$eDeclarationPurchase = $this->getTrace($eInvoicing);

		$this->assertEquals([-20.00, 0.00], [(float)$eDeclarationPurchase['vat'], (float)$eDeclarationPurchase['vatAsset']], $label.' : la déclaration trace la taxe de l\'avoir');

		// La constatation est commune aux traces de la déclaration : seules les lignes qui nomment l'avoir lui reviennent
		$finding = $this->aggregateFinding($eDeclarationPurchase['hash'], $eInvoicing);

		$this->assertEquals(($findingExpected === 0.00) ? [] : $this->sortByAccount([
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => $findingExpected,
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => -$findingExpected,
		]), $this->sortByAccount($finding), $label.' : la constatation n\'écrit que la part que le remboursement n\'a pas reportée, au 44586 que la clôture a crédité');
		$this->assertEquals($findingExpected, (float)$eDeclarationPurchase['vatAccrued'], $label.' : la trace porte la part au 44586, signée comme elle');

		$hashes = [$hashClosing, $paymentBefore[1]];

		if($refundAfter !== NULL) {

			[$amountAfter, $vatAfter] = $refundAfter;
			$paymentAfter = $this->payAndImport($eInvoicing, $sign * $amountAfter, '2027-01-26', \bank\Cashflow::CREDIT);

			if($paymentAfter === NULL) {
				return;
			}

			$this->assertEquals($this->sortByAccount([
				$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => -$amountAfter,
				$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => $amountAfter,
			]), $this->sortByAccount($this->aggregateOperations($paymentAfter[1])), $label.' : après le dépôt, le remboursement de '.$vatAfter.' € de taxe ne reporte rien');

			$hashes[] = $paymentAfter[1];

		}

		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 0.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => -20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		], $this->getBalances($hashes, $finding), $label.' : la taxe de l\'avoir reprise une fois, au 44566 ; le 44585, le 44586 et le 401 soldés');

	}

	/**
	 * Le même ordre, 2027 tenu en trésorerie : le règlement du 15/01/2027 débite le 44566 sans passer par le 44586, et
	 * la constatation reste entière, D 44566 20 / C 44585 20, que la déclaration qui prend le règlement reclassera
	 * (DeclarationPurchaseLib::writePayments()).
	 */
	public function testPaidInCashYearBeforeLateDeposit(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);

		if($this->closeYear(FinancialYear::CASH) === FALSE) {
			return;
		}

		$payment = $this->payAndImport($eInvoicing, 120.00, '2027-01-15');

		if($payment === NULL) {
			return;
		}

		$aggregate = $this->aggregateOperations($payment[1]);

		$this->assertEquals([20.00, NULL], [$aggregate[$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT)] ?? NULL, $aggregate[$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS)] ?? NULL], 'en trésorerie, le règlement débite le 44566 sans passer par le 44586');

		$this->depositNovember('2027-01-22 10:00:00', '2027-01-25 10:00:00');

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00,
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS) => -20.00,
		]), $this->sortByAccount($this->aggregateOperations($this->getTrace($eInvoicing)['hash'])), 'la constatation entière');

	}

	/**
	 * Réglée au cahier de caisse en 2027 tenu à l'engagement, une facture dont la clôture a soldé 15 € au 44585 et laissé
	 * 5 € au 44586 : la caisse ne bascule que ces 5 €, du 44586 au 44566, et ne touche pas au 44585.
	 */
	public function testPaidInRegisterAfterPartlyTracedClosing(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);
		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		// Sans `build()` : la trace ramenée à 15 € est celle d'une déclaration qui n'aurait pris qu'une part, le cas ne
		// regarde que ce que la clôture laisse au 44586
		\vat\DeclarationPurchase::model()->whereInvoicing($eInvoicing)->update(['vat' => 15.00]);

		$this->writeClosing([$this->getCandidate($eInvoicing)]);

		if($this->closeYear(FinancialYear::ACCRUAL) === FALSE) {
			return;
		}

		$this->assertEquals([
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 5.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => -5.00,
		], $this->payInRegister($eInvoicing, 120.00), 'les 5 € restés au 44586 passent au 44566, rien au 44585');

	}

	/**
	 * Réglées au cahier de caisse en 2027 tenu à l'engagement, deux factures constatées au 44586 par la clôture : la
	 * première, que la déclaration de novembre déposée après l'écriture de clôture a tracée, n'a plus rien au 44586,
	 * le dépôt ayant refait sa taxe au 44585 dans l'écriture de clôture (`ClosingAccrualLib::writeDeducted()`) : son
	 * règlement ne mouvemente aucun compte de taxe ; la seconde, livrée en décembre et jamais tracée, bascule ses 20 € au
	 * 44566.
	 */
	public function testPaidInRegisterAfterLateDeposit(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);

		$this->setClock('2026-12-16 10:00:00');
		$eInvoicingUntraced = $this->createPurchase(100.00, deliveredAt: '2026-12-15');

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing), ['isChecked' => TRUE] + $this->getCandidate($eInvoicingUntraced)]);
		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$this->assertEquals(NULL, $this->getTrace($eInvoicingUntraced)['hash'] ?? NULL, 'la facture de décembre n\'est pas tracée');

		if($this->closeYear(FinancialYear::ACCRUAL) === FALSE) {
			return;
		}

		$this->assertEquals([
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 0.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		], $this->payInRegister($eInvoicing, 120.00), 'la facture tracée ne mouvemente aucun compte de taxe');

		$this->assertEquals([
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => -20.00,
		], $this->payInRegister($eInvoicingUntraced, 120.00), 'la facture jamais tracée bascule son 44586 au 44566');

	}

	/**
	 * L'ordre de testPaidAtAccrualBeforeLateDeposit(), le règlement versé au cahier de caisse : la clôture débite 20 au
	 * 44586 (D 607 100 / D 44586 20 / C 401 120) ; le règlement en espèces de 120 € du 15/01/2027, importé au journal
	 * avant le dépôt, solde la dette contre le compte du cahier et bascule la taxe au 44566 (D 401 120 / C 5113 120,
	 * D 44566 20 / C 44586 20). La déclaration de novembre, déposée le 22/01/2027, déduit toujours 20 €, la constatation
	 * n'écrit rien et la trace reçoit son empreinte. Au grand livre, 44566 à 20, le 44585, le 44586 et le 401 à zéro.
	 *
	 * L'import du cahier pose l'empreinte de sa pièce sur le règlement (preaccounting\ImportLib::importCash()), que la
	 * constatation lit comme celle d'un virement.
	 */
	public function testPaidInRegisterBeforeLateDeposit(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();

		if($this->closeYear(FinancialYear::ACCRUAL) === FALSE) {
			return;
		}

		$payment = $this->payInRegisterAndImport($eInvoicing, 120.00);

		if($payment === NULL) {
			return;
		}

		[$ePayment, $hashPayment] = $payment;

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => 120.00,
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00,
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => -20.00,
			$this->label(self::ACCOUNT_REGISTER) => -120.00,
		]), $this->sortByAccount($this->aggregateOperations($hashPayment)), 'avant le dépôt, la caisse bascule le 44586 de la clôture au 44566');

		$eDeclaration = $this->depositNovember('2027-01-22 10:00:00', '2027-01-25 10:00:00');

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$eDeclarationPurchase = $this->getTrace($eInvoicing);

		$this->assertEquals([20.00, 0.00], [(float)$eDeclarationPurchase['vat'], (float)$eDeclarationPurchase['vatAsset']], 'la déclaration déduit toujours la taxe de la facture');
		$this->assertEquals([], $this->aggregateOperations($eDeclarationPurchase['hash']), 'la constatation n\'écrit rien : la caisse a déjà porté la taxe au 44566');

		$hashes = [$hashClosing, $hashPayment, $eDeclarationPurchase['hash']];
		$expected = [
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 0.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		];

		$this->assertEquals($expected, $this->getBalances($hashes), 'la taxe déduite une fois, au 44566 ; le 44585, le 44586 et le 401 soldés');

		// Second passage du dépôt : la trace a son empreinte, il n'en écrit rien de plus
		\vat\DeclarationPurchaseLib::writeEntry($eDeclaration);

		$this->assertEquals($expected, $this->getBalances($hashes), 'un second passage du dépôt ne rejoue pas la trace');
		$this->assertEquals([$ePayment['id'] => ['vat' => 20.00, 'vatAsset' => 0.00]], \vat\DeclarationPurchaseLib::getDeducted($this->getStructureAccounting(), $eInvoicing), 'le règlement de caisse garde sa part de la trace');

	}

	/**
	 * Une facture disparue des candidates après l'écriture se relit du groupe passé (ClosingAccrualLib::getCandidatesFromWritten()) :
	 * le 44585 y est un compte de TVA, pas une charge.
	 */
	public function testWrittenRead(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);
		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$this->writeClosing([$this->getCandidate($eInvoicing)]);

		$eFinancialYear = $this->getFinancialYear();

		$cOperationWritten = \journal\Operation::model()
			->select(['accountLabel', 'amount', 'type', 'document', 'thirdParty' => ['name']])
			->whereHash($this->getClosingHash())
			->getCollection();

		$manualCandidates = ClosingAccrualLib::getCandidatesFromWritten([], $cOperationWritten, \account\AccountLib::deferred($this->getStructureAccounting(), $eFinancialYear));

		$this->assertEquals([[$this->label(self::ACCOUNT_PURCHASE) => ['amountExcludingVat' => 100.00, 'vat' => 20.00]], [$this->label(self::ACCOUNT_PURCHASE) => $this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS)]], [$manualCandidates[0]['accounts'] ?? NULL, $manualCandidates[0]['vatLabels'] ?? NULL], 'la charge, sa taxe au 44585');

	}

	/**
	 * Suite (a), trésorerie vers trésorerie : un bien de 100 € HT livré le 15/12/2026, la clôture de 2026 débite 20 au
	 * 44586 (D 607 100 / D 44586 20 / C 401 120), puis la CA3 de décembre, déposée le 10/01/2027, rattache et fige cette
	 * écriture. La constatation crédite le 44586 qu'elle a débité, D 44566 20 / C 44586 20, et la trace le porte : au
	 * bilan de 2026, le 44585 et le 44586 sont soldés. En 2027 tenu en trésorerie, l'extourne recrédite le 44586
	 * (C 607 100 / C 44586 20 / D 401 120, posée à la main : le décor ne joue pas l'ouverture) et le règlement du
	 * 15/01/2027 le débite à la place du 44585 (D 607 100 / D 44586 20 / C 512 120). Le 44566 n'est débité qu'une fois.
	 */
	public function testFindingAfterFrozenClosingThenCash(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00, deliveredAt: '2026-12-15');

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();

		$this->depositDecember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$eDeclarationPurchase = $this->getTrace($eInvoicing);
		$finding = $this->aggregateFinding($eDeclarationPurchase['hash'], $eInvoicing);

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00,
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => -20.00,
		]), $this->sortByAccount($finding), 'la constatation crédite le 44586 que la clôture figée a débité');
		$this->assertEquals(20.00, (float)$eDeclarationPurchase['vatAccrued'], 'la trace porte la part au 44586');
		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => -120.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		], $this->getBalances([$hashClosing], $finding), 'au bilan de 2026, le 44585 et le 44586 soldés, la dette au 401');

		if($this->closeYear(FinancialYear::CASH) === FALSE) {
			return;
		}

		$payment = $this->payAndImport($eInvoicing, 120.00, '2027-01-15');

		if($payment === NULL) {
			return;
		}

		$this->assertEquals($this->sortByAccount([
			$this->label(self::ACCOUNT_PURCHASE) => 100.00,
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => 20.00,
			$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -120.00,
		]), $this->sortByAccount($this->aggregateOperations($payment[1])), 'en trésorerie, le règlement débite le 44586 que la trace nomme');

		// Les deux exercices bout à bout, ce que l'à-nouveau de 2027 reprend de 2026
		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 0.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		], $this->getBalances([$hashClosing, $payment[1]], $this->sumAggregates([$finding, $this->getReversal(120.00, 20.00)])), 'l\'extourne et le règlement de 2027 soldent le 44586 et le 401, le 44566 débité une fois');

	}

	/**
	 * La suite (a) en trésorerie, réglée en deux fois 60 € en 2027 : chaque règlement débite 10 au 44586 à la place du
	 * 44585 (D 607 50 / D 44586 10 / C 512 60), la part déduite que getDeducted() répartit par règlement.
	 */
	public function testFindingAfterFrozenClosingThenCashPartial(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00, deliveredAt: '2026-12-15');

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashes = [$this->getClosingHash()];
		$this->depositDecember();

		if($this->requireTrace($eInvoicing) === FALSE or $this->closeYear(FinancialYear::CASH) === FALSE) {
			return;
		}

		$finding = $this->aggregateFinding($this->getTrace($eInvoicing)['hash'], $eInvoicing);

		foreach(['2027-01-15', '2027-01-26'] as $date) {

			$payment = $this->payAndImport($eInvoicing, 60.00, $date);

			if($payment === NULL) {
				return;
			}

			$this->assertEquals($this->sortByAccount([
				$this->label(self::ACCOUNT_PURCHASE) => 50.00,
				$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => 10.00,
				$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -60.00,
			]), $this->sortByAccount($this->aggregateOperations($payment[1])), 'le règlement du '.$date.' débite 10 au 44586');

			$hashes[] = $payment[1];

		}

		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 0.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		], $this->getBalances($hashes, $this->sumAggregates([$finding, $this->getReversal(120.00, 20.00)])), 'sur les deux exercices, l\'extourne et les deux règlements soldent le 44586 et le 401');

	}

	/**
	 * La suite (a), le règlement importé en 2027, tenu en trésorerie, avant le dépôt de la CA3 de décembre : il débite le
	 * 44566 (D 607 100 / D 44566 20 / C 512 120). Au dépôt, la constatation crédite le 44586 (D 44566 20 / C 44586 20).
	 * La CA3 de janvier, qui prend le règlement, le reclasse D 44586 20 / C 44566 20 au lieu du 44585. Le 44566 finit à
	 * 20, débité une fois.
	 */
	public function testFindingAfterFrozenClosingPaidBeforeDeposit(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00, deliveredAt: '2026-12-15');

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();

		// 2027 en trésorerie, 2026 encore ouvert : la constatation de décembre reste dans 2026
		$this->setClock('2027-01-05 10:00:00');
		$this->setAccountingMode(FinancialYear::ACCOUNTING);
		$this->setAccountingType(FinancialYear::CASH);

		if($this->assertDecorPresent(FinancialYearLib::getFinancialYearForDate('2027-01-05', FinancialYearLib::getAll())->notEmpty(), 'un exercice 2027 de la structure de référence') === FALSE) {
			return;
		}

		$payment = $this->payAndImport($eInvoicing, 120.00, '2027-01-05');

		if($payment === NULL) {
			return;
		}

		$this->assertEquals($this->sortByAccount([
			$this->label(self::ACCOUNT_PURCHASE) => 100.00,
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00,
			$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -120.00,
		]), $this->sortByAccount($this->aggregateOperations($payment[1])), 'avant le dépôt, le règlement débite le 44566');

		$this->depositDecember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$eDeclarationPurchase = $this->getTrace($eInvoicing);
		$finding = $this->aggregateFinding($eDeclarationPurchase['hash'], $eInvoicing);

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00,
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => -20.00,
		]), $this->sortByAccount($finding), 'la constatation crédite le 44586');

		$eDeclaration = $this->depositPeriod('2027-01-01', '2027-01-31', '2027-02-19', '2027-02-10 10:00:00', '2027-02-12 10:00:00');
		$reclass = $this->getReclass($eDeclaration, $eInvoicing, $eDeclarationPurchase['hash']);

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => -20.00,
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => 20.00,
		]), $this->sortByAccount($reclass), 'le reclassement du règlement débite le 44586 que la trace nomme');

		// La clôture et la constatation sont de 2026, le règlement et son reclassement de 2027, avec l'extourne
		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 0.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		], $this->getBalances([$hashClosing, $payment[1]], $this->sumAggregates([$finding, $reclass, $this->getReversal(120.00, 20.00)])), 'le 44566 débité une fois sur les deux exercices ; le 44585, le 44586 et le 401 soldés');

	}

	/**
	 * Suite (a), trésorerie vers engagement : la constatation crédite le 44586 comme en trésorerie, et le règlement du
	 * 15/01/2027, rien n'étant contre-passé, solde la dette sans rien basculer (D 401 120 / C 512 120).
	 */
	public function testFindingAfterFrozenClosingThenAccrual(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00, deliveredAt: '2026-12-15');

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();
		$this->depositDecember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$eDeclarationPurchase = $this->getTrace($eInvoicing);
		$finding = $this->aggregateFinding($eDeclarationPurchase['hash'], $eInvoicing);

		$aggregates = $this->payNextYearAtAccrual([[$eInvoicing, 120.00]]);

		if($aggregates === NULL) {
			return;
		}

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => 120.00,
			$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -120.00,
		]), $aggregates[0], 'à l\'engagement, le règlement ne bascule rien : la constatation a soldé le 44586');

		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 0.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		], $this->getBalances([$hashClosing], $this->sumAggregates([$finding, $aggregates[0]])), 'le 44566 débité une fois ; le 44585, le 44586 et le 401 soldés');

	}

	/**
	 * Suite (b), trésorerie vers engagement, le cas d'origine : la clôture de 2026 débite 20 au 44586, 2026 se clôt, 2027
	 * est tenu à l'engagement et la CA3 de novembre est déposée le 22/01/2027. La constatation, écrite en 2027, crédite le
	 * 44586 (D 44566 20 / C 44586 20) : le 44586 est soldé dès le dépôt, et rien n'est au 44585. Le règlement du
	 * 26/01/2027 ne bascule rien.
	 */
	public function testFindingNextYearAtAccrual(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();

		if($this->closeYear(FinancialYear::ACCRUAL) === FALSE) {
			return;
		}

		$this->depositNovember('2027-01-22 10:00:00', '2027-01-25 10:00:00');

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$eDeclarationPurchase = $this->getTrace($eInvoicing);
		$finding = $this->aggregateFinding($eDeclarationPurchase['hash'], $eInvoicing);

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00,
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => -20.00,
		]), $this->sortByAccount($finding), 'la constatation de 2027 crédite le 44586 de la clôture de 2026, close');
		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => -120.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		], $this->getBalances([$hashClosing], $finding), 'dès le dépôt, le 44585 et le 44586 soldés');

		$payment = $this->payAndImport($eInvoicing, 120.00, '2027-01-26');

		if($payment === NULL) {
			return;
		}

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => 120.00,
			$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -120.00,
		]), $this->sortByAccount($this->aggregateOperations($payment[1])), 'le règlement ne bascule rien');

		$this->assertEquals(0.00, $this->getBalances([$hashClosing, $payment[1]], $finding)[\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS], 'le 401 soldé');

	}

	/**
	 * Le type de 2027 changé après la constatation de la suite (b) : l'écran le fige dès qu'une écriture est dans
	 * l'exercice (`FinancialYearLib::getPropertiesUpdate()`), la constatation en est une, mais le script de
	 * requalification (`AccountingTypeLib::requalify()`) passe outre. 2027 repassé en trésorerie, l'ouverture rejouée
	 * contre-passerait la clôture (C 44586 20, posée à la main) et le règlement du 26/01/2027 débite le 44586 que la trace
	 * nomme (D 607 100 / D 44586 20 / C 512 120) : les deux exercices restent soldés au 44585 et au 44586.
	 */
	public function testFindingNextYearAtAccrualRequalifiedToCash(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();

		if($this->closeYear(FinancialYear::ACCRUAL) === FALSE) {
			return;
		}

		$this->depositNovember('2027-01-22 10:00:00', '2027-01-25 10:00:00');

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$finding = $this->aggregateFinding($this->getTrace($eInvoicing)['hash'], $eInvoicing);

		$eFinancialYearNext = FinancialYearLib::getFinancialYearForDate('2027-01-25', FinancialYearLib::getAll());

		$this->assertTrue(\journal\OperationLib::countByFinancialYear($eFinancialYearNext) > 0, 'la constatation est une écriture de 2027 : l\'écran fige le type');

		if($this->assertDecorPresent(AccountingTypeLib::requalify($eFinancialYearNext, FinancialYear::CASH), 'le script requalifie 2027 en trésorerie') === FALSE) {
			return;
		}

		FinancialYearLib::deleteCache($this->eStructure);

		$payment = $this->payAndImport($eInvoicing, 120.00, '2027-01-26');

		if($payment === NULL) {
			return;
		}

		$this->assertEquals($this->sortByAccount([
			$this->label(self::ACCOUNT_PURCHASE) => 100.00,
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => 20.00,
			$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -120.00,
		]), $this->sortByAccount($this->aggregateOperations($payment[1])), 'requalifié en trésorerie, le règlement débite le 44586 que la trace nomme');

		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 0.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		], $this->getBalances([$hashClosing, $payment[1]], $this->sumAggregates([$finding, $this->getReversal(120.00, 20.00)])), 'le 44566 débité une fois ; le 44585, le 44586 et le 401 soldés');

	}

	/**
	 * Suite (b), trésorerie vers trésorerie : l'extourne de 2027 a déjà crédité le 44586 (`OpeningLib::isReversing()`),
	 * la constatation reste au 44585 (D 44566 20 / C 44585 20), et le règlement du 26/01/2027 le débite (D 607 100 /
	 * D 44585 20 / C 512 120). Rien ne change.
	 */
	public function testFindingNextYearAtCashKeeps44585(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();

		if($this->closeYear(FinancialYear::CASH) === FALSE) {
			return;
		}

		$this->depositNovember('2027-01-22 10:00:00', '2027-01-25 10:00:00');

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$eDeclarationPurchase = $this->getTrace($eInvoicing);
		$finding = $this->aggregateFinding($eDeclarationPurchase['hash'], $eInvoicing);

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00,
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS) => -20.00,
		]), $this->sortByAccount($finding), 'l\'ouverture contre-passe : la constatation reste au 44585');
		$this->assertEquals(0.00, (float)$eDeclarationPurchase['vatAccrued'], 'rien au 44586 sur la trace');

		$payment = $this->payAndImport($eInvoicing, 120.00, '2027-01-26');

		if($payment === NULL) {
			return;
		}

		$this->assertEquals($this->sortByAccount([
			$this->label(self::ACCOUNT_PURCHASE) => 100.00,
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS) => 20.00,
			$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -120.00,
		]), $this->sortByAccount($this->aggregateOperations($payment[1])), 'le règlement débite le 44585');

		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 0.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		], $this->getBalances([$hashClosing, $payment[1]], $this->sumAggregates([$finding, $this->getReversal(120.00, 20.00)])), 'sur les deux exercices, le 44566 débité une fois ; le 44585, le 44586 et le 401 soldés');

	}

	/**
	 * La CA3 de novembre déposée le 22/12/2026, après l'écriture des dettes et avant que rien ne la fige, constate au
	 * 44585 (D 44566 20 / C 44585 20), puisque « Reprendre les écritures » la referait au 44585 : le dépôt la refait
	 * lui-même dans l'écriture des dettes, qui passe de D 607 100 / D 44586 20 / C 401 120 à D 607 100 / D 44585 20 /
	 * C 401 120. Si 2026 se clôt sans reprise, son bilan porte C 401 120 et D 44566 20, le 44585 et le 44586 soldés. En
	 * 2027 à l'engagement, sans contre-passation, le règlement du 15/01/2027 solde la dette (D 401 120 / C 512 120).
	 */
	public function testFindingBeforeFreezeSettlesBoth(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();

		$this->depositNovember('2026-12-22 10:00:00', '2026-12-23 10:00:00');

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$eDeclarationPurchase = $this->getTrace($eInvoicing);
		$finding = $this->aggregateFinding($eDeclarationPurchase['hash'], $eInvoicing);

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00,
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS) => -20.00,
		]), $this->sortByAccount($finding), 'l\'écriture des dettes se reprend encore : la constatation reste au 44585');

		$this->assertEquals($this->sortByAccount([
			$this->label(self::ACCOUNT_PURCHASE) => 100.00,
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS) => 20.00,
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => -120.00,
		]), $this->sortByAccount($this->aggregateOperations($hashClosing)), 'le dépôt refait la taxe de l\'écriture des dettes au 44585');

		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => -120.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		], $this->getBalances([$hashClosing], $finding), 'sans reprise, le bilan de 2026 ne porte plus que la dette et la taxe déduite');

		$aggregates = $this->payNextYearAtAccrual([[$eInvoicing, 120.00]]);

		if($aggregates === NULL) {
			return;
		}

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => 120.00,
			$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -120.00,
		]), $this->sortByAccount($aggregates[0]), 'le règlement de 2027 ne solde que la dette');

		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 0.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		], $this->getBalances([$hashClosing], $this->sumAggregates([$finding, $aggregates[0]])), 'sur les deux exercices, le 44566 débité une fois, le reste soldé');

	}

	/**
	 * Le min : 120 € TTC livrés le 15/11/2026, 60 € réglés le 05/12/2026 (D 607 50 / D 44566 10 / C 512 60). La clôture
	 * ne constate que le reste, D 44586 10. La CA3 de novembre, déposée le 22/01/2027 après la clôture de 2026, trace 20
	 * (ce qui restait dû au 30/11) : la constatation crédite 10 au 44586, sa part de la clôture, et 10 au 44585. La CA3
	 * de décembre, qui prend le règlement du 05/12, le reclasse au 44585 (D 44585 10 / C 44566 10), et le règlement de
	 * 2027 ne bascule rien. Le 44566 finit à 20.
	 */
	public function testFindingTakesAtMostTheClosingShare(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);

		$paymentDecember = $this->payAndImport($eInvoicing, 60.00, '2026-12-05');

		if($paymentDecember === NULL) {
			return;
		}

		$this->setClock('2026-12-20 10:00:00');
		$candidate = $this->getCandidate($eInvoicing);

		$this->assertEquals([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS).' C 60',
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS).' D 10',
			$this->label(self::ACCOUNT_PURCHASE).' D 50',
		], $this->getLines([$candidate]), 'la clôture ne constate que le reste dû');

		$this->writeClosing([['isChecked' => TRUE] + $candidate]);
		$hashClosing = $this->getClosingHash();

		if($this->closeYear(FinancialYear::ACCRUAL) === FALSE) {
			return;
		}

		$this->depositNovember('2027-01-22 10:00:00', '2027-01-23 10:00:00');

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$eDeclarationPurchase = $this->getTrace($eInvoicing);
		$finding = $this->aggregateFinding($eDeclarationPurchase['hash'], $eInvoicing);

		$this->assertEquals(20.00, (float)$eDeclarationPurchase['vat'], 'la trace prend ce qui restait dû au 30/11');
		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00,
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS) => -10.00,
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => -10.00,
		]), $this->sortByAccount($finding), 'la constatation crédite au 44586 sa part de la clôture, le reste au 44585');
		$this->assertEquals(10.00, (float)$eDeclarationPurchase['vatAccrued'], 'la trace porte 10 au 44586');

		$eDeclarationDecember = $this->depositDecember('2027-01-24 10:00:00', '2027-01-25 10:00:00');
		$reclass = $this->getReclass($eDeclarationDecember, $eInvoicing, $eDeclarationPurchase['hash']);

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => -10.00,
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS) => 10.00,
		]), $this->sortByAccount($reclass), 'le règlement de décembre, antérieur à la fin de 2026, se reclasse au 44585');

		$payment = $this->payAndImport($eInvoicing, 60.00, '2027-01-26');

		if($payment === NULL) {
			return;
		}

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => 60.00,
			$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -60.00,
		]), $this->sortByAccount($this->aggregateOperations($payment[1])), 'le règlement de 2027 ne bascule rien');

		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 0.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		], $this->getBalances([$hashClosing, $paymentDecember[1], $payment[1]], $this->sumAggregates([$finding, $reclass])), 'le 44566 débité une fois ; le 44585, le 44586 et le 401 soldés');

	}

	/**
	 * Une immobilisation de 1 000 € HT, suite (b) vers l'engagement : la clôture débite 200 au 44586, la constatation
	 * crédite le 44586 contre le 44562 (D 44562 200 / C 44586 200), et le règlement ne bascule rien. La clôture constate
	 * la dette au 401 et le règlement à l'engagement la solde au 404 : les deux se lisent ensemble, l'écart vient de la
	 * clôture et non de la constatation.
	 */
	public function testFindingAssetNextYearAtAccrual(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(1000.00, self::ACCOUNT_ASSET);

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();

		if($this->closeYear(FinancialYear::ACCRUAL) === FALSE) {
			return;
		}

		$this->depositNovember('2027-01-22 10:00:00', '2027-01-25 10:00:00');

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$eDeclarationPurchase = $this->getTrace($eInvoicing);
		$finding = $this->aggregateFinding($eDeclarationPurchase['hash'], $eInvoicing);

		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::VAT_ASSET_CLASS) => 200.00,
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => -200.00,
		]), $this->sortByAccount($finding), 'la constatation crédite le 44586 contre le 44562');

		$payment = $this->payAndImport($eInvoicing, 1200.00, '2027-01-26');

		if($payment === NULL) {
			return;
		}

		$aggregate = $this->aggregateOperations($payment[1]);

		$this->assertEquals([1200.00, NULL, NULL], [
			$aggregate[$this->label(\account\AccountSetting::THIRD_ACCOUNT_ASSET_SUPPLIER_DEBT_CLASS)] ?? NULL,
			$aggregate[$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS)] ?? NULL,
			$aggregate[$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS)] ?? NULL,
		], 'le règlement solde la dette sans basculer');

		$balances = $this->byClass($this->sumAggregates([$this->aggregateOperations($hashClosing), $finding, $aggregate]), [\account\AccountSetting::VAT_ASSET_CLASS, \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS, \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, \account\AccountSetting::THIRD_ACCOUNT_ASSET_SUPPLIER_DEBT_CLASS]);

		$this->assertEquals([
			\account\AccountSetting::VAT_ASSET_CLASS => 200.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => -1200.00,
			\account\AccountSetting::THIRD_ACCOUNT_ASSET_SUPPLIER_DEBT_CLASS => 1200.00,
		], $balances, 'le 44562 débité une fois ; le 44585 et le 44586 soldés ; la dette constatée au 401, soldée au 404');

	}

	/**
	 * La facture de la suite (a) encore due à la fin de 2027, tenu en trésorerie. La clôture de 2027 propose la facture de
	 * 2026, que la clôture de 2026 a constatée et que l'ouverture de 2027 a extournée (C 44586 20 / D 401 120) : elle
	 * arrive cochée (`ClosingAccrualLib::applyPrevious()`). La trace de la CA3 de décembre compte pour la clôture de 2027
	 * (`vat\DeclarationPurchaseLib::getDeductedDueAt()`, exercices de la suite), mais la constatation a tout crédité au
	 * 44586 (`vatAccrued`) : rien ne reste au 44585, et la reconstatation débite le 44586 (D 607 100 / D 44586 20 /
	 * C 401 120). À la fin de 2027, la dette est au 401, le 44566 débité une fois, le 44585 et le 44586 soldés.
	 */
	public function testFindingStillDueAtNextClosing(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00, deliveredAt: '2026-12-15');

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();
		$this->depositDecember();

		if($this->requireTrace($eInvoicing) === FALSE or $this->closeYear(FinancialYear::CASH) === FALSE) {
			return;
		}

		// L'ouverture de 2027 telle que l'écran la passe, journal des extournes coché : sans l'extourne, la facture
		// constatée resterait au 401 par les à-nouveaux et la clôture de 2027 ne la proposerait pas
		\journal\OperationLib::setNumbers(FinancialYearLib::getFinancialYearForDate('2026-12-31', FinancialYearLib::getAll()));
		$this->setAdminOnline();
		FinancialYearLib::openFinancialYear(FinancialYearLib::getFinancialYearForDate('2027-01-15', FinancialYearLib::getAll()), [(string)\journal\JournalCodeLib::askReversable()['id']]);

		$reversal = $this->aggregateOperations(\journal\Operation::model()
			->select('hash')
			->whereFinancialYear(FinancialYearLib::getFinancialYearForDate('2027-01-15', FinancialYearLib::getAll()))
			->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_ACCRUAL.\journal\JournalSetting::HASH_LETTER_RETAINED)
			->get()['hash'] ?? '');

		$this->assertEquals($this->getReversal(120.00, 20.00) + [$this->label(self::ACCOUNT_PURCHASE) => -100.00], $reversal, 'l\'ouverture de 2027 extourne la constatation de 2026 (C 607 100 / C 44586 20 / D 401 120)');

		$finding = $this->aggregateFinding($this->getTrace($eInvoicing)['hash'], $eInvoicing);

		$this->setClock('2027-12-20 10:00:00');

		$candidate = $this->getCandidate($eInvoicing);

		$this->assertEquals([TRUE, TRUE, TRUE, []], [$candidate['isPrevious'] ?? NULL, $candidate['isPreviousAccrued'] ?? NULL, $candidate['isChecked'] ?? NULL, $candidate['vatDeducted'] ?? NULL], 'la clôture de 2027 propose la facture de 2026, cochée, rien au 44585');
		$this->assertEquals([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS).' C 120',
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS).' D 20',
			$this->label(self::ACCOUNT_PURCHASE).' D 100',
		], $this->getLines([$candidate]), 'la reconstatation débite le 44586');

		$this->writeClosing([$candidate]);
		$hashClosingNext = $this->getClosingHash();

		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => -120.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		], $this->getBalances([$hashClosing, $hashClosingNext], $this->sumAggregates([$finding, $reversal])), 'à la fin de 2027, la dette au 401, le 44566 débité une fois, le 44585 et le 44586 soldés');

		// Les clôtures de 2026 et de 2027 ont constaté la facture : l'ouverture de 2027 ayant extourné la première, les deux
		// lecteurs ne rendent que la seconde, et non la somme des deux
		$eInvoicingRead = \invoicing\InvoicingLib::getByIds([$eInvoicing['id']])->first();
		$eFinancialYearNext = FinancialYearLib::getFinancialYearForDate('2027-12-31', FinancialYearLib::getAll());

		$this->assertEquals(['vat' => 20.00, 'deducted' => 0.00], AccrualLib::getVatClosing($eInvoicingRead), 'à l\'export, la constatation de 2027 seule');
		$this->assertEquals(
			[$eInvoicing['id'] => [$eFinancialYearNext['id'] => ['vat' => 20.00, 'deducted' => 0.00]]],
			AccrualLib::getVatClosingByInvoicing(new \Collection([$eInvoicing['id'] => $eInvoicingRead]), new \Collection([$eFinancialYearNext, FinancialYearLib::getFinancialYearForDate('2026-12-31', FinancialYearLib::getAll())])),
			'au dépôt, la constatation de 2027 seule'
		);

	}

	/**
	 * Hors de la trésorerie assujettie, rien de neuf : à l'engagement il n'y a pas de trace, au livre des recettes la
	 * trace n'a pas de constatation, sans TVA aucune déclaration. Aucune trace ne porte de part au 44586 et aucune
	 * écriture de la déclaration ne passe au 44586.
	 */
	public function testFindingAcrossRegimes(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$tenues = ($accountingMode === FinancialYear::ACCOUNTING) ? [FinancialYear::ACCRUAL] : [FinancialYear::CASH];

			foreach($tenues as $accountingType) {

				$label = $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$this->setClock('2026-11-16 10:00:00');
				$this->setAccountingMode($accountingMode);
				$this->setAccountingType($accountingType);
				$this->setHasVat($hasVat);

				$this->createPurchase(100.00);

				if($hasVat) {

					$eDeclaration = $this->depositNovember();

					$this->assertEquals(0, \journal\Operation::model()->whereVatDeclaration($eDeclaration)->whereAccountLabel('LIKE', \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS.'%')->whereJournalCode(\journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD))->whereOperation(NULL)->count(), $label.' : rien au 44586 par la déclaration');

				}

				$this->assertEquals(0, \vat\DeclarationPurchase::model()->whereVatAccrued('!=', 0.0)->count(), $label.' : aucune trace ne porte de part au 44586');

			}

		});

	}

	/**
	 * Voie C, condition 3 : l'écriture des dettes que le dépôt refait est celle que « Reprendre les écritures » écrirait,
	 * ligne pour ligne. Deux factures : celle de novembre, que la CA3 déposée le 22/12/2026 trace, et celle du 05/12,
	 * qu'elle ne prend pas. Avant le dépôt, D 607 150 / D 44586 30 / C 401 180 ; après, la taxe de la première passe au
	 * 44585 (D 44585 20), celle de la seconde reste au 44586 (D 44586 10). La reprise cochée refait les mêmes lignes, et
	 * la refaire encore ne change rien.
	 */
	public function testDeductedMatchesReprise(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);

		$this->setClock('2026-12-15 10:00:00');
		$eInvoicingDecember = $this->createPurchase(50.00, deliveredAt: '2026-12-05');

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing), ['isChecked' => TRUE] + $this->getCandidate($eInvoicingDecember)]);

		$this->assertEquals($this->sortByAccount([
			$this->label(self::ACCOUNT_PURCHASE) => 150.00,
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => 30.00,
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => -180.00,
		]), $this->sortByAccount($this->aggregateOperations($this->getClosingHash())), 'avant le dépôt, la taxe des deux factures au 44586');

		$eDeclaration = $this->depositNovember('2026-12-22 10:00:00', '2026-12-23 10:00:00');

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$this->assertEquals([['declaration' => $eDeclaration['id'], 'from' => '2026-11-01', 'to' => '2026-11-30']], $this->getClosingLogs($eDeclaration), 'le journal des actions dit, une fois, que la déclaration de novembre a refait l\'écriture');

		$hashClosing = $this->getClosingHash();
		$entryDeposit = $this->getEntrySignature($hashClosing);
		$finding = $this->aggregateFinding($this->getTrace($eInvoicing)['hash'], $eInvoicing);

		$this->assertEquals($this->sortByAccount([
			$this->label(self::ACCOUNT_PURCHASE) => 150.00,
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS) => 20.00,
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => 10.00,
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => -180.00,
		]), $this->sortByAccount($this->aggregateOperations($hashClosing)), 'après le dépôt, la taxe tracée au 44585, l\'autre au 44586');

		$balances = [
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => -180.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 10.00,
		];

		$this->assertEquals($balances, $this->getBalances([$hashClosing], $finding), 'après le dépôt, le 44585 soldé, le 44586 porte la facture que rien n\'a déduite');

		foreach(['la reprise cochée', 'la reprise refaite'] as $label) {

			$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing), ['isChecked' => TRUE] + $this->getCandidate($eInvoicingDecember)]);

			$this->assertEquals($entryDeposit, $this->getEntrySignature($this->getClosingHash()), $label.' écrit les lignes du dépôt, ligne pour ligne');
			$this->assertEquals($balances, $this->getBalances([$this->getClosingHash()], $finding), $label.' garde les soldes');

		}

	}

	/**
	 * Après le dépôt du 22/12/2026, la reprise décochée et l'écriture retirée (le point écrit sans ligne) laissent la
	 * constatation seule : D 44566 20 / C 44585 20, le 401 et le 44586 à zéro.
	 */
	public function testDeductedThenUncheckedOrRemoved(): void {

		foreach(['décochée' => FALSE, 'retirée' => TRUE] as $label => $isRemoved) {

			if($this->requireCash() === FALSE) {
				return;
			}

			$eInvoicing = $this->createPurchase(100.00);

			$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
			$this->depositNovember('2026-12-22 10:00:00', '2026-12-23 10:00:00');

			if($this->requireTrace($eInvoicing) === FALSE) {
				return;
			}

			$finding = $this->aggregateFinding($this->getTrace($eInvoicing)['hash'], $eInvoicing);

			$this->writeClosing($isRemoved ? [] : [['isChecked' => FALSE] + $this->getCandidate($eInvoicing)]);

			$hashClosing = $this->getClosingHash();

			$this->assertEquals([], $hashClosing === NULL ? [] : $this->aggregateOperations($hashClosing), 'reprise '.$label.' : plus aucune ligne');
			$this->assertEquals([
				\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 0.00,
				\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
				\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => -20.00,
				\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
			], $this->getBalances([], $finding), 'reprise '.$label.' : la constatation seule');

			// La facture du tour sort du décor du tour suivant, sans `build()` : le retrait n'est pas le geste éprouvé
			\invoicing\Invoicing::model()->whereId($eInvoicing['id'])->update(['date' => '2025-12-31', 'vatDueDate' => '2025-12-31']);

		}

	}

	/**
	 * Voie C, condition 1 : une écriture des dettes dont une ligne est numérotée n'est jamais refaite. Toutes ses lignes
	 * numérotées, puis la seule ligne du 401 : le dépôt du 22/12/2026 n'en touche aucune, et la constatation part au 44586
	 * (D 44566 20 / C 44586 20, règle C1), qui solde la taxe de l'écriture.
	 */
	public function testDeductedNeverTouchesNumbered(): void {

		foreach(['toutes les lignes' => NULL, 'la seule ligne du 401' => \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS] as $label => $class) {

			if($this->requireCash() === FALSE) {
				return;
			}

			$eInvoicing = $this->createPurchase(100.00);

			$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
			$hashClosing = $this->getClosingHash();

			// Sans `OperationLib::update()` : le décor ne pose que le numéro qu'une validation aurait donné
			\journal\Operation::model()
				->whereHash($hashClosing)
				->where($class === NULL ? 'TRUE' : 'accountLabel LIKE '.\journal\Operation::model()->format($class.'%'))
				->update(['number' => 990000]);

			$entryBefore = $this->getEntrySignature($hashClosing, TRUE);

			$eDeclaration = $this->depositNovember('2026-12-22 10:00:00', '2026-12-23 10:00:00');

			if($this->requireTrace($eInvoicing) === FALSE) {
				return;
			}

			$finding = $this->aggregateFinding($this->getTrace($eInvoicing)['hash'], $eInvoicing);

			$this->assertEquals($entryBefore, $this->getEntrySignature($hashClosing, TRUE), $label.' numérotée : le dépôt ne touche aucune ligne');
			$this->assertEquals([], $this->getClosingLogs($eDeclaration), $label.' numérotée : rien au journal des actions');
			$this->assertEquals($this->sortByAccount([
				$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00,
				$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => -20.00,
			]), $this->sortByAccount($finding), $label.' numérotée : la constatation au 44586');
			$this->assertEquals([
				\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => -120.00,
				\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
				\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
				\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
			], $this->getBalances([$hashClosing], $finding), $label.' numérotée : le 44585 et le 44586 soldés');

			\invoicing\Invoicing::model()->whereId($eInvoicing['id'])->update(['date' => '2025-12-31', 'vatDueDate' => '2025-12-31']);

			// Les lignes numérotées du tour restent dans le décor : la reprise du tour suivant ne les retirerait pas
			\journal\Operation::model()->whereHash($hashClosing)->update(['number' => NULL]);

		}

	}

	/**
	 * Réglée le 10/12/2026, avant le dépôt du 22/12 : l'écriture des dettes écrite le 01/12 (D 607 100 / D 44586 20 /
	 * C 401 120) ne se refait pas, la facture n'est plus à constater (la cible vaut zéro), et le point la dit à reprendre.
	 * Après la reprise, qui retire l'écriture, et la CA3 de décembre : 44566 D 20, le 44585, le 44586 et le 401 soldés,
	 * 512 C 120.
	 */
	public function testDeductedPaidBeforeFinding(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);

		$this->setClock('2026-12-01 10:00:00');
		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();
		$entryBefore = $this->getEntrySignature($hashClosing);

		$payment = $this->payAndImport($eInvoicing, 120.00, '2026-12-10');

		if($payment === NULL) {
			return;
		}

		$eDeclaration = $this->depositNovember('2026-12-22 10:00:00', '2026-12-23 10:00:00');

		$this->assertEquals($entryBefore, $this->getEntrySignature($hashClosing), 'la facture réglée n\'est plus à constater : rien ne bouge');
		$this->assertEquals([], $this->getClosingLogs($eDeclaration), 'rien ne bouge : rien au journal des actions');
		$this->assertEquals(NULL, $this->findCandidate($eInvoicing), 'la facture réglée n\'est plus proposée');

		$eFinancialYear = $this->getFinancialYear();
		$cOperationWritten = \journal\Operation::model()->select(['type', 'amount'])->whereHash($hashClosing)->getCollection();
		$entryData = ClosingAccrualLib::getEntryData($this->getCandidates(), [], $cOperationWritten, \account\AccountLib::deferred($this->getStructureAccounting(), $eFinancialYear), $eFinancialYear);

		$this->assertTrue($entryData['isDiverging'], 'le point dit l\'écriture à reprendre');

		$this->writeClosing([]);

		$eDeclarationDecember = $this->depositDecember();

		$hashes = [$payment[1]];
		$eDeclarationPurchase = $this->getTrace($eInvoicing);

		if($eDeclarationPurchase->notEmpty() and $eDeclarationPurchase['hash'] !== NULL) {
			$hashes[] = $eDeclarationPurchase['hash'];
		}

		$aggregate = $this->getReclass($eDeclarationDecember, $eInvoicing, $eDeclarationPurchase['hash'] ?? '');

		foreach($hashes as $hash) {
			$aggregate = $this->sumAggregates([$aggregate, $this->aggregateOperations($hash)]);
		}

		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 0.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
			\account\AccountSetting::BANK_ACCOUNT_CLASS => -120.00,
		], $this->byClass($aggregate, [\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS, \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS, \account\AccountSetting::BANK_ACCOUNT_CLASS]), 'après la reprise et la CA3 de décembre, la taxe une fois au 44566, le reste soldé');

	}

	/**
	 * Réglée le 28/12/2026, après le dépôt du 22/12 : l'écriture des dettes refaite porte D 44585 20, la constatation
	 * C 44585 20, le règlement D 607 100 / D 44585 20 / C 512 120 (il débite le 44585 que la trace nomme). Sans reprise,
	 * 44585 D 20 et 401 C 120 ; la reprise retire l'écriture d'une facture réglée, et tout est soldé, 512 C 120.
	 */
	public function testDeductedPaidAfterFinding(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();

		$this->depositNovember('2026-12-22 10:00:00', '2026-12-23 10:00:00');

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$finding = $this->aggregateFinding($this->getTrace($eInvoicing)['hash'], $eInvoicing);

		$payment = $this->payAndImport($eInvoicing, 120.00, '2026-12-28');

		if($payment === NULL) {
			return;
		}

		$classes = [\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS, \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS, \account\AccountSetting::BANK_ACCOUNT_CLASS];

		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => -120.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 20.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
			\account\AccountSetting::BANK_ACCOUNT_CLASS => -120.00,
		], $this->byClass($this->sumAggregates([$finding, $this->aggregateOperations($hashClosing), $this->aggregateOperations($payment[1])]), $classes), 'sans reprise, le 44585 débité deux fois pour un crédit');

		$this->writeClosing([]);

		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 0.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
			\account\AccountSetting::BANK_ACCOUNT_CLASS => -120.00,
		], $this->byClass($this->sumAggregates([$finding, $this->aggregateOperations($payment[1])]), $classes), 'après la reprise, le cumul soldé');

	}

	/**
	 * La reprise refait, ligne pour ligne, l'écriture que le dépôt a refaite, sur les pièces que la voie C doit tenir :
	 * réglée pour moitié le 05/12 (D 607 50 / D 44586 10 / C 401 60 devient D 44585 10), un avoir et sa facture (la
	 * taxe nette, 20 €, au 44585), une immobilisation (D 44585 2 000), deux vendeurs au même numéro (seule la pièce
	 * tracée change), une facture à deux taux (25 € au 44585). Les parts déplacées sont posées à la main, par facture.
	 */
	public function testDeductedMatchesRepriseOnEachShape(): void {

		$shapes = [
			'partielle' => function(): array {
				$eInvoicing = $this->createPurchase(100.00);
				$this->payAndImport($eInvoicing, 60.00, '2026-12-05');
				return [[$eInvoicing], [$eInvoicing['id'] => 10.00]];
			},
			'avoir' => function(): array {
				$eInvoicingCited = $this->createPurchase(200.00);
				$eInvoicing = $this->createPurchase(100.00, properties: [
					'type' => 381,
					'raw' => ['preceding_invoice_references' => [['reference' => $eInvoicingCited['number']]]],
				]);
				return [[$eInvoicingCited, $eInvoicing], [$eInvoicingCited['id'] => 40.00, $eInvoicing['id'] => -20.00]];
			},
			'immobilisation' => function(): array {
				$eInvoicing = $this->createPurchase(10000.00, self::ACCOUNT_ASSET);
				return [[$eInvoicing], [$eInvoicing['id'] => 2000.00]];
			},
			'homonyme' => function(): array {
				$eInvoicing = $this->createPurchase(100.00);
				$eThirdParty = new \thirdParty\ThirdParty(['name' => 'Fournisseur homonyme du décor '.uniqid()]);
				// Sans build() : il ne vérifierait que le nom, que le test pose lui-même
				\thirdParty\ThirdPartyLib::create($eThirdParty);
				$this->setClock('2026-12-16 10:00:00');
				$eInvoicingOther = $this->createPurchase(100.00, deliveredAt: '2026-12-15', properties: ['number' => $eInvoicing['number'], 'seller' => $eThirdParty]);
				return [[$eInvoicing, $eInvoicingOther], [$eInvoicing['id'] => 20.00]];
			},
			'deux taux' => function(): array {
				$eInvoicing = $this->createInvoicingIn(175.00, 20.0, [
					'date' => '2026-11-15',
					'vatDueDate' => '2026-11-15',
					'priceExcludingVat' => 150.00,
					'vat' => 25.00,
					'vatByRate' => [
						['vatRate' => 20.0, 'amount' => 100.00, 'vat' => 20.00],
						['vatRate' => 10.0, 'amount' => 50.00, 'vat' => 5.00],
					],
					'paymentAmount' => 0.0,
				]);
				// Les deux lignes au compte du bien, écrites sans LineLib::update() : le décor ne pose que le compte
				\invoicing\Line::model()->whereInvoicing($eInvoicing)->update(['accountNumber' => self::ACCOUNT_PURCHASE]);
				return [[$this->reload($eInvoicing)], [$eInvoicing['id'] => 25.00]];
			},
		];

		foreach($shapes as $label => $create) {

			if($this->requireCash() === FALSE) {
				return;
			}

			[$cInvoicing, $moved] = $create();

			$this->setClock('2026-12-20 10:00:00');

			$candidates = array_map(fn($eInvoicing) => ['isChecked' => TRUE] + $this->getCandidate($eInvoicing), $cInvoicing);
			$this->writeClosing($candidates);
			$hashClosing = $this->getClosingHash();
			$deducted = $this->aggregateOperations($hashClosing)[$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS)] ?? 0.0;

			$this->assertEquals(0.0, $deducted, $label.' : avant le dépôt, rien au 44585');

			$this->depositNovember('2026-12-22 10:00:00', '2026-12-23 10:00:00');

			$entryDeposit = $this->getEntrySignature($hashClosing);
			$aggregateDeposit = $this->aggregateOperations($hashClosing);

			$this->assertEquals(round(array_sum($moved), 2), $aggregateDeposit[$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS)] ?? 0.0, $label.' : la part déplacée au 44585');

			// La reprise relit les candidates telles que l'écran les montre après le dépôt
			$this->writeClosing(array_map(fn($eInvoicing) => ['isChecked' => TRUE] + $this->getCandidate($eInvoicing), $cInvoicing));

			$this->assertEquals($entryDeposit, $this->getEntrySignature($this->getClosingHash()), $label.' : la reprise écrit les lignes du dépôt, ligne pour ligne');

			// Les factures du tour sortent du décor du tour suivant, sans `build()` : le retrait n'est pas le geste éprouvé
			\invoicing\Invoicing::model()->whereId('IN', array_map(fn($eInvoicing) => $eInvoicing['id'], $cInvoicing))->update(['date' => '2025-12-31', 'vatDueDate' => '2025-12-31']);

		}

	}

	/**
	 * Les quatre régimes : la voie C ne vaut qu'en comptabilité tenue en trésorerie et assujettie. Au livre des recettes,
	 * ou sans TVA, il n'y a ni écriture des dettes au 44586 ni constatation au 44585 : writeDeducted() ne rend rien, et
	 * l'écriture n'est pas touchée.
	 */
	public function testDeductedAcrossRegimes(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ' assujettie' : ' non assujettie');

			if($this->requireCash() === FALSE) {
				return;
			}

			$this->setAccountingMode($accountingMode);
			$this->setHasVat($hasVat);

			$eInvoicing = $this->createPurchase(100.00);
			$candidate = $this->findCandidate($eInvoicing);

			$hashClosing = NULL;

			if($candidate !== NULL) {
				$this->writeClosing([['isChecked' => TRUE] + $candidate]);
				$hashClosing = $this->getClosingHash();
			}

			$entryBefore = ($hashClosing === NULL) ? [] : $this->getEntrySignature($hashClosing);

			$eDeclaration = $this->depositNovember('2026-12-22 10:00:00', '2026-12-23 10:00:00');

			$isMoving = ($accountingMode === FinancialYear::ACCOUNTING and $hasVat);

			if($isMoving) {
				$this->assertEquals(20.0, $this->aggregateOperations($hashClosing)[$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS)] ?? 0.0, $label.' : la taxe passe au 44585');
				$this->assertEquals(1, count($this->getClosingLogs($eDeclaration)), $label.' : une ligne au journal des actions');
			} else {
				$this->assertEquals($entryBefore, ($hashClosing === NULL) ? [] : $this->getEntrySignature($hashClosing), $label.' : rien ne bouge');
				$this->assertEquals([], $this->getClosingLogs($eDeclaration), $label.' : rien au journal des actions');
				$this->assertEquals([], ClosingAccrualLib::writeDeducted(\structure\Structure::getConnected(), $this->getFinancialYear(), [$eInvoicing['id']]), $label.' : writeDeducted() ne rend rien');
			}

			\invoicing\Invoicing::model()->whereId($eInvoicing['id'])->update(['date' => '2025-12-31', 'vatDueDate' => '2025-12-31']);

		});

	}

	/**
	 * Voie C, condition 2 : une écriture des dettes que le dépôt du 22/12/2026 ne touche pas n'entre pas
	 * au journal des actions. La facture décochée avant le dépôt, puis l'écriture retirée (le point écrit sans ligne) :
	 * la constatation part seule au 44585 (D 44566 20 / C 44585 20), l'écriture n'a aucune ligne à refaire.
	 */
	public function testDeductedNotLoggedWithoutEntry(): void {

		foreach(['décochée' => FALSE, 'retirée' => TRUE] as $label => $isRemoved) {

			if($this->requireCash() === FALSE) {
				return;
			}

			$eInvoicing = $this->createPurchase(100.00);

			$this->writeClosing($isRemoved ? [] : [['isChecked' => FALSE] + $this->getCandidate($eInvoicing)]);
			$hashClosing = $this->getClosingHash();

			$eDeclaration = $this->depositNovember('2026-12-22 10:00:00', '2026-12-23 10:00:00');

			if($this->requireTrace($eInvoicing) === FALSE) {
				return;
			}

			$this->assertEquals([], $hashClosing === NULL ? [] : $this->aggregateOperations($hashClosing), 'facture '.$label.' : l\'écriture des dettes reste vide');
			$this->assertEquals($this->sortByAccount([
				$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00,
				$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS) => -20.00,
			]), $this->sortByAccount($this->aggregateFinding($this->getTrace($eInvoicing)['hash'], $eInvoicing)), 'facture '.$label.' : la constatation au 44585');
			$this->assertEquals([], $this->getClosingLogs($eDeclaration), 'facture '.$label.' : rien au journal des actions');

			// La facture du tour sort du décor du tour suivant, sans `build()` : le retrait n'est pas le geste éprouvé
			\invoicing\Invoicing::model()->whereId($eInvoicing['id'])->update(['date' => '2025-12-31', 'vatDueDate' => '2025-12-31']);

		}

	}

	/**
	 * Le dépôt du 22/12/2026 refait l'écriture, puis 2026 se clôt et 2027 s'ouvre en trésorerie : l'extourne contre-passe
	 * l'écriture refaite (C 607 100 / C 44585 20 / D 401 120), le règlement du 26/01/2027 débite le 44585 que la trace
	 * nomme (D 607 100 / D 44585 20 / C 512 120). Sur les deux exercices, 44566 D 20, le reste soldé, 512 C 120.
	 */
	public function testDeductedThenNextYearAtCash(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();

		$this->depositNovember('2026-12-22 10:00:00', '2026-12-23 10:00:00');

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$finding = $this->aggregateFinding($this->getTrace($eInvoicing)['hash'], $eInvoicing);
		$closing = $this->aggregateOperations($hashClosing);

		// L'extourne posée à la main, contraire de l'écriture refaite (OpeningLib::getReversableData())
		$reversal = array_map(fn($amount) => -$amount, $closing);

		if($this->closeYear(FinancialYear::CASH) === FALSE) {
			return;
		}

		$payment = $this->payAndImport($eInvoicing, 120.00, '2027-01-26');

		if($payment === NULL) {
			return;
		}

		$this->assertEquals($this->sortByAccount([
			$this->label(self::ACCOUNT_PURCHASE) => 100.00,
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS) => 20.00,
			$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -120.00,
		]), $this->sortByAccount($this->aggregateOperations($payment[1])), 'le règlement débite le 44585');

		$this->assertEquals([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 0.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
			\account\AccountSetting::BANK_ACCOUNT_CLASS => -120.00,
		], $this->byClass($this->sumAggregates([$closing, $finding, $reversal, $this->aggregateOperations($payment[1])]), [\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS, \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS, \account\AccountSetting::BANK_ACCOUNT_CLASS]), 'sur les deux exercices, la taxe une fois au 44566, le reste soldé');

	}

	/**
	 * Le règlement du 15/01/2027 exporté avant le dépôt, 2026 encore ouvert, 2027 tenu en trésorerie puis à
	 * l'engagement. En trésorerie, il débite le 44566 (D 607 100 / D 44566 20 / C 512 120) ; la CA3 de novembre déposée
	 * le 22/01/2027 constate entière (D 44566 20 / C 44585 20), la facture restant due au 31/12/2026, et l'écriture des
	 * dettes passe au 44585 (D 607 100 / D 44585 20 / C 401 120). À l'engagement, le règlement ne s'exporte pas avant que
	 * la clôture de 2026 l'ait constatée : aucune part n'est basculée du 44586 au 44566 tant que l'écriture des dettes se
	 * refait, et la voie C ne rencontre jamais une part qu'un règlement de 2027 aurait prise.
	 */
	public function testDeductedAfterNextYearPayment(): void {

		foreach([FinancialYear::CASH, FinancialYear::ACCRUAL] as $accountingType) {

			if($this->requireCash() === FALSE) {
				return;
			}

			$eInvoicing = $this->createPurchase(100.00);

			$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
			$hashClosing = $this->getClosingHash();

			$this->setClock('2027-01-02 10:00:00');

			if($this->assertDecorPresent($this->getFinancialYear()['startDate'] === '2027-01-01', 'un exercice 2027 de la structure de référence') === FALSE) {
				return;
			}

			$this->setAccountingType($accountingType);

			if($accountingType === FinancialYear::ACCRUAL) {

				// À l'engagement, le règlement attend la clôture de 2026, qui constate la facture (FecPaymentLib::isAwaitingClosing())
				$this->setClock('2027-01-15 18:00:00');
				$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Virement fournisseur du décor', '2027-01-15');
				$ePayment = $this->createPaymentOnInvoicing($eInvoicing, 120.00, $eCashflow, ['paidAt' => '2027-01-15']);
				$this->setAdminOnline();
				\preaccounting\ImportLib::do($this->getStructureAccounting(), 'invoicing', '2027-01-01', $this->getRegister(), \invoicing\Invoicing::IN);

				$this->assertEquals(NULL, \payment\PaymentLib::getById($ePayment['id'])['accountingHash'], '2027 à l\'engagement : le règlement ne s\'exporte pas tant que 2026 est ouvert');

				\invoicing\Invoicing::model()->whereId($eInvoicing['id'])->update(['date' => '2025-12-31', 'vatDueDate' => '2025-12-31']);
				continue;

			}

			$payment = $this->payAndImport($eInvoicing, 120.00, '2027-01-15');

			if($payment === NULL) {
				return;
			}

			$this->depositNovember('2027-01-22 10:00:00', '2027-01-25 10:00:00');

			$eDeclarationPurchase = $this->getTrace($eInvoicing);
			$finding = ($eDeclarationPurchase->empty() or $eDeclarationPurchase['hash'] === NULL) ? [] : $this->aggregateOperations($eDeclarationPurchase['hash']);

			$expected = match($accountingType) {
				FinancialYear::ACCRUAL => [
					'paiement' => [
						$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => 120.00,
						$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00,
						$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => -20.00,
						$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -120.00,
					],
					'constatation' => [],
					'dettes' => [
						$this->label(self::ACCOUNT_PURCHASE) => 100.00,
						$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => 20.00,
						$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => -120.00,
					],
				],
				FinancialYear::CASH => [
					'paiement' => [
						$this->label(self::ACCOUNT_PURCHASE) => 100.00,
						$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00,
						$this->label(\account\AccountSetting::BANK_ACCOUNT_CLASS) => -120.00,
					],
					'constatation' => [
						$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00,
						$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS) => -20.00,
					],
					'dettes' => [
						$this->label(self::ACCOUNT_PURCHASE) => 100.00,
						$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS) => 20.00,
						$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => -120.00,
					],
				],
			};

			$this->assertEquals(array_map(fn($aggregate) => $this->sortByAccount($aggregate), $expected), [
				'paiement' => $this->sortByAccount($this->aggregateOperations($payment[1])),
				'constatation' => $this->sortByAccount($finding),
				'dettes' => $this->sortByAccount($this->aggregateOperations($hashClosing)),
			], '2027 '.$accountingType.' : le règlement, la constatation et l\'écriture des dettes');

			\invoicing\Invoicing::model()->whereId($eInvoicing['id'])->update(['date' => '2025-12-31', 'vatDueDate' => '2025-12-31']);

		}

	}

	/**
	 * Requalifiée à l'engagement après que le dépôt a refait l'écriture des dettes, 2026 garde l'écriture telle quelle,
	 * et un nouveau passage ne déplace plus rien : la voie C ne vaut qu'en trésorerie.
	 */
	public function testDeductedThenRequalified(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();

		$this->depositNovember('2026-12-22 10:00:00', '2026-12-23 10:00:00');

		$entryDeposit = $this->getEntrySignature($hashClosing);

		$eFinancialYear = FinancialYearLib::getById($this->getFinancialYear()['id']);

		if($this->assertDecorPresent(AccountingTypeLib::requalify($eFinancialYear, FinancialYear::ACCRUAL), 'le script requalifie 2026 à l\'engagement') === FALSE) {
			return;
		}

		FinancialYearLib::deleteCache($this->eStructure);

		$this->assertEquals($entryDeposit, $this->getEntrySignature($hashClosing), 'la requalification ne touche pas l\'écriture refaite');
		$this->assertEquals([], ClosingAccrualLib::writeDeducted(\structure\Structure::getConnected(), FinancialYearLib::getById($eFinancialYear['id']), [$eInvoicing['id']]), 'à l\'engagement, plus rien ne se déplace');

	}

	/**
	 * La CA12 de 2026, déposée le 20/04/2027 après la clôture de 2026 : l'exercice est clos et ses écritures numérotées,
	 * la voie C ne s'applique pas, et la constatation suit la règle de l'exercice figé : 2027 tenu en trésorerie
	 * contre-passe l'écriture des dettes (C 44586 20), la constatation reste au 44585 (D 44566 20 / C 44585 20), comme
	 * testFindingNextYearAtCashKeeps44585().
	 */
	public function testDeductedCa12AfterClosing(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();
		if($this->closeYear(FinancialYear::CASH) === FALSE) {
			return;
		}

		// La clôture numérote les écritures de l'exercice (closeFinancialYear()), sans `OperationLib::update()` : le décor
		// ne pose que le numéro qu'elle aurait donné
		\journal\Operation::model()->whereHash($hashClosing)->update(['number' => 990000]);

		$entryBefore = $this->getEntrySignature($hashClosing);

		$this->depositPeriod('2026-01-01', '2026-12-31', '2027-05-05', '2027-04-20 10:00:00', '2027-04-21 10:00:00', \vat\Declaration::CA12);

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$this->assertEquals($entryBefore, $this->getEntrySignature($hashClosing), 'l\'exercice clos : l\'écriture des dettes n\'est pas touchée');
		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00,
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS) => -20.00,
		]), $this->sortByAccount($this->aggregateOperations($this->getTrace($eInvoicing)['hash'])), 'la constatation au 44585, l\'ouverture de 2027 contre-passant le 44586');

	}

	/**
	 * La CA12 de 2026 déposée par un dépôt qui a lu 2026 ouvert, puis attendu que la clôture le valide : la liste des
	 * exercices ouverts lue avant le verrou le porte encore, la base le porte clos. Le dépôt écrit ce qu'écrit un dépôt
	 * lancé après la clôture (testDeductedCa12AfterClosing) : l'écriture des dettes n'est pas touchée, la constatation
	 * va au 44585 et rien ne va dans l'exercice clos.
	 */
	public function testDeductedCa12ClosedDuringTheWait(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase(100.00);

		$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
		$hashClosing = $this->getClosingHash();
		if($this->closeYear(FinancialYear::CASH) === FALSE) {
			return;
		}

		\journal\Operation::model()->whereHash($hashClosing)->update(['number' => 990000]);

		$eFinancialYear = FinancialYearLib::getFinancialYearForDate('2026-12-31', FinancialYearLib::getAll());

		// La liste qu'un dépôt lit avant d'attendre la clôture : 2026 encore ouvert, puis validé clos en base sans que la
		// mémoïsation de la requête le sache. Sans `build()` ni la clôture, comme closeYear()
		FinancialYear::model()->whereId($eFinancialYear['id'])->update(['status' => FinancialYear::OPEN]);
		FinancialYearLib::deleteCache($this->eStructure);
		// La liste n'est pas indexée par identifiant : `offsetExists()` y lirait une position
		$this->assertTrue(in_array($eFinancialYear['id'], FinancialYearLib::getOpenFinancialYears()->getIds()), 'contrôle du décor, la liste lue avant l\'attente porte 2026');
		FinancialYear::model()->whereId($eFinancialYear['id'])->update(['status' => FinancialYear::CLOSE]);

		$entryBefore = $this->getEntrySignature($hashClosing);

		$this->depositPeriod('2026-01-01', '2026-12-31', '2027-05-05', '2027-04-20 10:00:00', '2027-04-21 10:00:00', \vat\Declaration::CA12);

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$this->assertEquals($entryBefore, $this->getEntrySignature($hashClosing), 'l\'exercice clos pendant l\'attente : l\'écriture des dettes n\'est pas touchée');
		$this->assertEquals($this->sortByAccount([
			$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00,
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS) => -20.00,
		]), $this->sortByAccount($this->aggregateOperations($this->getTrace($eInvoicing)['hash'])), 'la constatation au 44585, comme après la clôture');
		$this->assertEquals(0, \journal\Operation::model()->whereHash($this->getTrace($eInvoicing)['hash'])->whereFinancialYear($eFinancialYear)->count(), 'aucune ligne de la constatation dans l\'exercice clos');

	}

	/**
	 * L'envoi EDI de la CA3 de décembre, période du dernier jour, rattache l'écriture des dettes : la CA3 de novembre
	 * déposée pendant que l'envoi attend son compte rendu ne la refait pas (elle est tenue pour figée) et constate au
	 * 44586 (C1). Envoi accepté : la CA3 de décembre se dépose, rien ne bouge, le 44585 et le 44586 soldés. Envoi rejeté :
	 * l'écriture redevient libre, D 44586 20 en face de la constatation C 44586 20 ; la reprise qui suit la laisse au
	 * 44586, la trace ayant pris sa part au 44586. Puis 2027 à l'engagement (D 401 120 / C 512 120) ou en trésorerie
	 * (extourne de l'écriture des dettes, règlement du 26/01/2027) : sur les deux exercices, 44566 D 20, le reste soldé,
	 * 512 C 120.
	 */
	public function testDeductedWithTransmissionPending(): void {

		foreach([['acceptée', TRUE, FinancialYear::ACCRUAL], ['acceptée', TRUE, FinancialYear::CASH], ['rejetée', FALSE, FinancialYear::ACCRUAL], ['rejetée', FALSE, FinancialYear::CASH]] as [$label, $isAccepted, $accountingType]) {

			if($this->requireCash() === FALSE) {
				return;
			}

			$this->setAdminOnline();

			foreach(\vat\Declaration::model()->select('id')->whereFrom('2026-12-01')->whereTo('2026-12-31')->getCollection() as $eDeclarationExisting) {
				\vat\DeclarationLib::delete($eDeclarationExisting);
			}

			$eFinancialYear = FinancialYearLib::getFinancialYearForDate('2026-12-31', FinancialYearLib::getAll());

			$eDeclarationDecember = new \vat\Declaration([
				'from' => '2026-12-01',
				'to' => '2026-12-31',
				'limit' => '2027-01-19',
				'status' => \vat\Declaration::DRAFT,
				'cerfa' => \vat\Declaration::CA3,
				'cerfaYear' => 2026,
				'financialYear' => $eFinancialYear,
				'data' => [],
				'collectedData' => \vat\DeclarationPurchaseLib::getCollectedTaken($this->eStructure, $eFinancialYear, \vat\VatLib::getSearchForPeriod('2026-12-01', '2026-12-31')),
			]);

			// Posée sans build(), comme depositPeriod() ; enregistrée avant la facture, qu'elle ne compte donc pas : seule la CA3
			// de novembre la trace
			\vat\DeclarationLib::create($eDeclarationDecember);

			$eInvoicing = $this->createPurchase(100.00);

			$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
			$hashClosing = $this->getClosingHash();
			$entryBefore = $this->getEntrySignature($hashClosing);

			// L'envoi de décembre, comme edi\TransmissionLib::create() le fait : ses écritures rattachées
			$this->setClock('2027-01-05 10:00:00');
			$this->setAdminOnline();
			$operationIds = \vat\DeclarationLib::attachOperations($eDeclarationDecember);

			$this->assertTrue(\journal\Operation::model()->whereHash($hashClosing)->whereVatDeclaration($eDeclarationDecember)->exists(), $label.' : l\'envoi rattache l\'écriture des dettes');

			$this->depositNovember('2027-01-08 10:00:00', '2027-01-09 10:00:00');

			if($this->requireTrace($eInvoicing) === FALSE) {
				return;
			}

			$finding = $this->aggregateOperations($this->getTrace($eInvoicing)['hash']);

			$this->assertEquals($entryBefore, $this->getEntrySignature($hashClosing), $label.' : l\'écriture rattachée n\'est pas refaite');
			$this->assertEquals($this->sortByAccount([
				$this->label(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) => 20.00,
				$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => -20.00,
			]), $this->sortByAccount($finding), $label.' : la constatation au 44586 (C1)');

			if($isAccepted) {
				\vat\DeclarationLib::declareTransmitted($eDeclarationDecember, '2027-01-10 10:00:00', \user\ConnectionLib::getOnline());
			} else {
				\journal\OperationLib::detachFromVatDeclaration($eDeclarationDecember, $operationIds);
				\vat\DeclarationPurchaseLib::release($eDeclarationDecember);
				// La reprise de 2026, que le décor lit par l'horloge
				$this->setClock('2026-12-30 10:00:00');
				$this->writeClosing([['isChecked' => TRUE] + $this->getCandidate($eInvoicing)]);
				$hashClosing = $this->getClosingHash();
			}

			$this->assertEquals([
				\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => -120.00,
				\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
				\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
				\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
			], $this->getBalances([$hashClosing], $finding), 'envoi '.$label.($isAccepted ? '' : ' puis reprise').' : le 44585 et le 44586 soldés');

			$closing = $this->aggregateOperations($hashClosing);

			if($accountingType === FinancialYear::ACCRUAL) {

				$aggregates = $this->payNextYearAtAccrual([[$eInvoicing, 120.00]]);

				if($aggregates === NULL) {
					return;
				}

				$next = $aggregates[0];

			} else {

				if($this->closeYear(FinancialYear::CASH) === FALSE) {
					return;
				}

				$payment = $this->payAndImport($eInvoicing, 120.00, '2027-01-26');

				if($payment === NULL) {
					return;
				}

				// L'extourne posée à la main, contraire de l'écriture des dettes (OpeningLib::getReversableData())
				$next = $this->sumAggregates([array_map(fn($amount) => -$amount, $closing), $this->aggregateOperations($payment[1])]);

			}

			$this->assertEquals([
				\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 0.00,
				\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
				\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
				\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
				\account\AccountSetting::BANK_ACCOUNT_CLASS => -120.00,
			], $this->byClass($this->sumAggregates([$closing, $finding, $next]), [\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS, \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS, \account\AccountSetting::BANK_ACCOUNT_CLASS]), 'envoi '.$label.', 2027 '.$accountingType.' : sur les deux exercices, la taxe une fois au 44566, le reste soldé');

			// 2026 rouvert pour le tour suivant, sans `build()` : closeYear() l'a clos de la même façon
			FinancialYear::model()->whereId($eFinancialYear['id'])->update(['status' => FinancialYear::OPEN]);
			FinancialYearLib::deleteCache($this->eStructure);

			\invoicing\Invoicing::model()->whereId($eInvoicing['id'])->update(['date' => '2025-12-31', 'vatDueDate' => '2025-12-31']);

			foreach(\vat\Declaration::model()->select('id')->whereFrom('2026-12-01')->whereTo('2026-12-31')->getCollection() as $eDeclarationExisting) {
				\journal\Operation::model()->whereVatDeclaration($eDeclarationExisting)->update(['vatDeclaration' => NULL, 'number' => NULL]);
			}

		}

	}

	/**
	 * Les lignes d'une écriture, comparables d'un passage à l'autre : compte, sens, montant, tiers, libellé, pièce,
	 * journal et date, avec le numéro et la déclaration quand le cas les éprouve. Triées : l'ordre n'est pas la règle.
	 *
	 * @return list<string>
	 */
	private function getEntrySignature(string $hash, bool $withFreeze = FALSE): array {

		$signature = [];

		foreach(\journal\Operation::model()
			->select(['accountLabel', 'type', 'amount', 'thirdParty', 'description', 'document', 'journalCode', 'date', 'number', 'vatDeclaration'])
			->whereHash($hash)
			->getCollection() as $eOperation) {

			$line = [
				$eOperation['accountLabel'],
				$eOperation['type'],
				(string)(float)$eOperation['amount'],
				(string)($eOperation['thirdParty']['id'] ?? ''),
				$eOperation['description'],
				(string)$eOperation['document'],
				(string)($eOperation['journalCode']['id'] ?? ''),
				$eOperation['date'],
			];

			if($withFreeze) {
				$line[] = (string)$eOperation['number'];
				$line[] = (string)($eOperation['vatDeclaration']['id'] ?? '');
			}

			$signature[] = implode('|', $line);

		}

		sort($signature);

		return $signature;

	}

	/**
	 * Les données des lignes du journal des actions qui disent que le dépôt de la déclaration a refait la taxe de
	 * l'écriture des dettes (`vat\DeclarationPurchaseLib::writeFinding()`). Celles d'autres déclarations, que la structure
	 * de référence ou un tour précédent ont pu poser, ne se lisent pas.
	 *
	 * @return list<array>
	 */
	private function getClosingLogs(\vat\Declaration $eDeclaration): array {

		$logs = [];

		foreach(\securing\Log::model()
			->select(['data', 'module', 'level'])
			->whereEvent(\securing\LogSetting::EVENT_VAT_CERFA_CLOSING)
			->sort(['id' => SORT_ASC])
			->getCollection() as $eLog) {

			if($eLog['data']['declaration'] !== $eDeclaration['id']) {
				continue;
			}

			$this->assertEquals([\securing\Log::ACCOUNTING, \securing\Log::USER], [$eLog['module'], $eLog['level']], 'la ligne relève de la comptabilité, posée par un geste');

			// Le json relu en base ne garde pas l'ordre des clés écrites
			$data = $eLog['data'];
			ksort($data);

			$logs[] = $data;

		}

		return $logs;

	}

	/**
	 * Ce qu'une extourne de l'écriture de clôture d'une facture passe au 401 et au 44586, débit positif, posé à la main
	 * (`OpeningLib::getReversableData()`) : le décor ne joue pas l'ouverture.
	 *
	 * @return array<string, float>
	 */
	private function getReversal(float $amountIncludingVat, float $vat): array {

		return [
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) => $amountIncludingVat,
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS) => -$vat,
		];

	}

	/**
	 * Le reclassement d'un règlement que la déclaration écrit au dépôt (`vat\DeclarationPurchaseLib::writePayments()`) :
	 * les lignes rattachées à la déclaration qui nomment la facture, hors de la constatation, soldées par compte.
	 *
	 * @return array<string, float>
	 */
	private function getReclass(\vat\Declaration $eDeclaration, \invoicing\Invoicing $eInvoicing, string $hashFinding): array {

		$aggregate = [];

		foreach(\journal\Operation::model()
			->select(['accountLabel', 'amount', 'type'])
			->whereVatDeclaration($eDeclaration)
			->whereHash('!=', $hashFinding)
			->whereJournalCode(\journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD))
			->whereDescription('LIKE', '%'.$eInvoicing['number'].'%')
			->getCollection() as $eOperation) {

			$aggregate[$eOperation['accountLabel']] = round(($aggregate[$eOperation['accountLabel']] ?? 0.0) + match($eOperation['type']) {
				\journal\Operation::DEBIT => (float)$eOperation['amount'],
				\journal\Operation::CREDIT => -(float)$eOperation['amount'],
			}, 2);

		}

		return $aggregate;

	}

	/**
	 * @param list<array<string, float>> $aggregates
	 * @return array<string, float>
	 */
	private function sumAggregates(array $aggregates): array {

		$sum = [];

		foreach($aggregates as $aggregate) {
			foreach($aggregate as $label => $amount) {
				$sum[$label] = round(($sum[$label] ?? 0.0) + $amount, 2);
			}
		}

		return $sum;

	}

	private function requireCash(): bool {

		$this->setClock('2026-11-16 10:00:00');

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		if($this->assertDecorPresent($this->getFinancialYear()['endDate'] === '2026-12-31', 'un exercice 2026 de la structure de référence, clos au 31/12') === FALSE) {
			return FALSE;
		}

		$this->setAccountingMode(FinancialYear::ACCOUNTING);
		$this->setAccountingType(FinancialYear::CASH);
		$this->setHasVat(TRUE);
		$this->setVatChargeability(\structure\Configuration::DEBIT);

		return TRUE;

	}

	/** Les groupes de l'écran, tels que la page les prépare pour les candidates données. */
	private function getScreenData(array $candidates): array {

		$eFinancialYear = $this->getFinancialYear();
		$cAccount = \account\AccountLib::deferred($this->getStructureAccounting(), $eFinancialYear);

		$check = [
			'candidates' => $candidates,
			'manualCandidates' => [],
			'cOperationWritten' => new \Collection(),
		] + ClosingAccrualLib::getEntryData($candidates, [], new \Collection(), $cAccount, $eFinancialYear);

		return ClosingAccrualLib::getScreenData($eFinancialYear, $check);

	}

	/** L'assujettissement de la structure à toute date, comme vat\DeclarationPurchaseEntryTest : la déclaration le lit dans l'historique. */
	private function setHasVat(bool $hasVat): void {

		\structure\ConfigurationHistory::model()->whereStructure($this->eStructure)->whereField('hasVat')->delete();

		// Écrite sans ConfigurationHistoryLib : le décor ne pose que la réponse à une date
		$eConfigurationHistory = new \structure\ConfigurationHistory([
			'structure' => $this->eStructure,
			'field' => 'hasVat',
			'value' => ['hasVat' => $hasVat],
			'effectiveAt' => '2000-01-01',
		]);

		\structure\ConfigurationHistory::model()->insert($eConfigurationHistory);

		// Sans `build()` : le décor bascule l'assujettissement sans la date d'effet que le formulaire exigerait
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	/** Un bien reçu, livré et facturé le jour dit, sa taxe exigible à la livraison, rien de réglé. */
	private function createPurchase(float $amountExcludingVat, string $account = self::ACCOUNT_PURCHASE, string $deliveredAt = '2026-11-15', array $properties = []): \invoicing\Invoicing {

		$vat = round($amountExcludingVat * 0.2, 2);

		$eInvoicing = $this->createInvoicingIn(round($amountExcludingVat + $vat, 2), 20.0, $properties + [
			'date' => $deliveredAt,
			'vatDueDate' => $deliveredAt,
			'paymentAmount' => 0.0,
		]);

		// La ligne du décor passe au compte du cas, écrite sans LineLib::update() : le décor ne pose que le compte
		\invoicing\Line::model()
			->whereInvoicing($eInvoicing)
			->update(['accountNumber' => $account]);

		return $this->reload($eInvoicing);

	}

	/** Un bien de 100 € HT à 20 % et une prestation de 50 € HT à 10 %, sans exigibilité dite, déduits sur le choix de la période. */
	private function createMixed(): \invoicing\Invoicing {

		$eInvoicing = $this->createInvoicingIn(175.00, 20.0, [
			'date' => '2026-11-15',
			'priceExcludingVat' => 150.00,
			'vat' => 25.00,
			'vatByRate' => [
				['vatRate' => 20.0, 'amount' => 100.00, 'vat' => 20.00],
				['vatRate' => 10.0, 'amount' => 50.00, 'vat' => 5.00],
			],
			'paymentAmount' => 0.0,
			'vatDeductionChoice' => \invoicing\Invoicing::PERIOD,
		]);

		// La ligne à 10 % passe à la prestation, écrite sans LineLib::update() : le décor ne pose que le compte
		\invoicing\Line::model()
			->whereInvoicing($eInvoicing)
			->whereVatRate(10.0)
			->update(['accountNumber' => self::ACCOUNT_SERVICE]);

		return $this->reload($eInvoicing);

	}

	/** Un justificatif d'achat lu, 120 € TTC à 20 %, comme ClosingAccrualProofTest le pose. */
	private function createProof(): \proof\Proof {

		$eProof = new \proof\Proof([
			'fileName' => 'facture-decor-'.uniqid().'.pdf',
			'type' => \proof\Proof::PDF,
			'size' => 1000,
			'files' => 1,
			'status' => \proof\Proof::ACTIVE,
			'retentionDate' => \Clock::date(),
			'expiresAt' => \proof\ProofLib::getExpiresAt(\structure\Structure::getConnected(), \Clock::date()),
			'reading' => \proof\Proof::READ,
			'readAt' => \Clock::datetime(),
			'direction' => \proof\Proof::IN,
			'thirdPartyName' => NULL,
			'number' => NULL,
			'date' => '2026-11-20',
			'amount' => 120.00,
			'vatByRate' => [['rate' => 20, 'base' => 100.00, 'amount' => 20.00]],
			'currency' => 'EUR',
			'thirdParty' => new \thirdParty\ThirdParty(),
			'invoicing' => new \invoicing\Invoicing(),
			'createdAt' => \Clock::datetime(),
		]);

		// Sans `ProofLib::create()` ni `build()` : le dépôt exige ses fichiers et pousse la lecture dans la file, le cas veut
		// un justificatif déjà lu
		\proof\Proof::model()->insert($eProof);

		return $eProof;

	}

	private function reload(\invoicing\Invoicing $eInvoicing): \invoicing\Invoicing {
		return \invoicing\InvoicingLib::getByIds([$eInvoicing['id']])->first();
	}

	/**
	 * La CA3 de novembre 2026, déposée le jour dit (le 10/12/2026 sauf mention), comme vat\DeclarationPurchaseEntryTest la
	 * dépose : les déclarations de la période posées par la structure de référence partent d'abord. Elle relève de
	 * l'exercice 2026, même déposée en 2027.
	 */
	private function depositNovember(string $declaredAt = '2026-12-10 10:00:00', string $after = '2026-12-20 10:00:00'): \vat\Declaration {
		return $this->depositPeriod('2026-11-01', '2026-11-30', '2026-12-19', $declaredAt, $after);
	}

	/**
	 * La CA3 de décembre 2026, déposée le jour dit, comme depositNovember() : sa période porte le dernier jour de
	 * l'exercice, et son dépôt fige l'écriture de clôture des dettes qu'il rattache (`vat\DeclarationLib::declare()`).
	 */
	private function depositDecember(string $declaredAt = '2027-01-10 10:00:00', string $after = '2027-01-12 10:00:00'): \vat\Declaration {
		return $this->depositPeriod('2026-12-01', '2026-12-31', '2027-01-19', $declaredAt, $after);
	}

	private function depositPeriod(string $from, string $to, string $limit, string $declaredAt, string $after, string $cerfa = \vat\Declaration::CA3): \vat\Declaration {

		$this->setClock($declaredAt);
		$this->setAdminOnline();

		foreach(\vat\Declaration::model()->select('id')->whereFrom($from)->whereTo($to)->getCollection() as $eDeclarationExisting) {
			\vat\DeclarationLib::delete($eDeclarationExisting);
		}

		$eFinancialYear = FinancialYearLib::getFinancialYearForDate($to, FinancialYearLib::getAll());

		// Posée sans build(), comme vat\DeclarationPurchaseEntryTest : ce cas ne regarde que la trace que le dépôt écrit
		$eDeclaration = new \vat\Declaration([
			'from' => $from,
			'to' => $to,
			'limit' => $limit,
			'status' => \vat\Declaration::DRAFT,
			'cerfa' => $cerfa,
			'cerfaYear' => (int)substr($to, 0, 4),
			'financialYear' => $eFinancialYear,
			'data' => [],
			'collectedData' => \vat\DeclarationPurchaseLib::getCollectedTaken($this->eStructure, $eFinancialYear, \vat\VatLib::getSearchForPeriod($from, $to)),
		]);

		\vat\DeclarationLib::create($eDeclaration);
		\vat\DeclarationLib::declare($eDeclaration);

		$this->setClock($after);

		return $eDeclaration;

	}

	private function getTrace(\invoicing\Invoicing $eInvoicing): \vat\DeclarationPurchase {

		return \vat\DeclarationPurchase::model()
			->select(\vat\DeclarationPurchase::getSelection())
			->whereInvoicing($eInvoicing)
			->get();

	}

	private function requireTrace(\invoicing\Invoicing $eInvoicing): bool {
		return $this->assertDecorPresent(($this->getTrace($eInvoicing)['hash'] ?? NULL) !== NULL, 'la CA3 de novembre trace la facture et écrit sa constatation');
	}

	/** Le règlement rapproché d'un virement du jour dit. */
	private function pay(\invoicing\Invoicing $eInvoicing, float $amount, string $date): void {

		$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, $amount, 'Virement fournisseur du décor', $date);

		$this->createPaymentOnInvoicing($eInvoicing, $amount, $eCashflow, ['paidAt' => $date]);

	}

	/**
	 * L'exercice 2026 clos, 2027 tenu à l'engagement, chaque facture réglée le 15/01/2027 de son montant, puis les
	 * règlements de janvier importés : les lignes de chaque règlement, par compte, débit positif. NULL sans exercice 2027.
	 *
	 * @param list<array{0: \invoicing\Invoicing, 1: float}> $payments
	 * @return list<array<string, float>>|null
	 */
	private function payNextYearAtAccrual(array $payments): ?array {

		// 2026 par sa date et non par l'horloge, qu'un dépôt de la CA3 de décembre a déjà portée en 2027
		$eFinancialYear = FinancialYearLib::getFinancialYearForDate('2026-12-31', FinancialYearLib::getAll());

		if($this->assertDecorPresent(FinancialYearLib::getFinancialYearForDate('2027-01-15', FinancialYearLib::getAll())->notEmpty(), 'un exercice 2027 de la structure de référence') === FALSE) {
			return NULL;
		}

		// Sans `build()` ni la clôture : le cas ne regarde que le règlement qui suit un exercice clos
		FinancialYear::model()->whereId($eFinancialYear['id'])->update(['status' => FinancialYear::CLOSE]);
		FinancialYearLib::deleteCache($this->eStructure);

		$this->setClock('2027-01-20 10:00:00');
		$this->setAccountingMode(FinancialYear::ACCOUNTING);
		$this->setAccountingType(FinancialYear::ACCRUAL);

		$cPayment = [];

		foreach($payments as [$eInvoicing, $amount]) {

			$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, $amount, 'Virement fournisseur du décor', '2027-01-15');
			$cPayment[] = $this->createPaymentOnInvoicing($eInvoicing, $amount, $eCashflow, ['paidAt' => '2027-01-15']);

		}

		$this->setAdminOnline();
		\preaccounting\ImportLib::do($this->getStructureAccounting(), 'invoicing', '2027-01-01', $this->getRegister(), \invoicing\Invoicing::IN);

		$aggregates = [];

		foreach($cPayment as $ePayment) {

			$hash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

			if($this->assertDecorPresent($hash !== NULL, 'le règlement du 15/01/2027 entre') === FALSE) {
				return NULL;
			}

			$aggregate = $this->aggregateOperations($hash);

			// L'ordre des comptes d'une pièce ne porte pas la règle
			ksort($aggregate, SORT_STRING);

			$aggregates[] = $aggregate;

		}

		return $aggregates;

	}

	/**
	 * L'exercice 2026 clos, 2027 tenu à l'engagement ou en trésorerie, l'horloge au 02/01/2027. FALSE sans exercice 2027.
	 */
	private function closeYear(string $accountingType): bool {

		// 2026 par sa date et non par l'horloge, qu'un dépôt de la CA3 de décembre a déjà portée en 2027
		$eFinancialYear = FinancialYearLib::getFinancialYearForDate('2026-12-31', FinancialYearLib::getAll());

		if($this->assertDecorPresent(FinancialYearLib::getFinancialYearForDate('2027-01-15', FinancialYearLib::getAll())->notEmpty(), 'un exercice 2027 de la structure de référence') === FALSE) {
			return FALSE;
		}

		// Sans `build()` ni la clôture : le cas ne regarde que le règlement qui suit un exercice clos
		FinancialYear::model()->whereId($eFinancialYear['id'])->update(['status' => FinancialYear::CLOSE]);
		FinancialYearLib::deleteCache($this->eStructure);

		$this->setClock('2027-01-02 10:00:00');
		$this->setAccountingMode(FinancialYear::ACCOUNTING);
		$this->setAccountingType($accountingType);

		return TRUE;

	}

	/**
	 * Un règlement par virement du jour dit, importé au journal avec les règlements du mois : le règlement relu et
	 * l'empreinte de sa pièce. NULL si l'import ne l'a pas pris. Le remboursement d'un avoir est un virement reçu, et le
	 * règlement prend le signe de son document : négatif sur un avoir à montants négatifs.
	 *
	 * @return array{0: \payment\Payment, 1: string}|null
	 */
	private function payAndImport(\invoicing\Invoicing $eInvoicing, float $amount, string $date, string $cashflowType = \bank\Cashflow::DEBIT): ?array {

		$this->setClock($date.' 18:00:00');

		$eCashflow = $this->createCashflowOnBankAccount($cashflowType, abs($amount), 'Virement fournisseur du décor', $date);
		$ePayment = $this->createPaymentOnInvoicing($eInvoicing, $amount, $eCashflow, ['paidAt' => $date]);

		$this->setAdminOnline();
		\preaccounting\ImportLib::do($this->getStructureAccounting(), 'invoicing', substr($date, 0, 7).'-01', $this->getRegister(), \invoicing\Invoicing::IN);

		$ePayment = \payment\PaymentLib::getById($ePayment['id']);

		if($this->assertDecorPresent($ePayment['accountingHash'] !== NULL, 'le règlement du '.$date.' entre') === FALSE) {
			return NULL;
		}

		return [$ePayment, $ePayment['accountingHash']];

	}

	/**
	 * Un règlement en espèces du jour, versé au cahier de caisse et validé : les lignes que l'export de caisse en rend,
	 * soldées par compte de taxe (44566, 44585, 44586), débit positif.
	 *
	 * @return array<string, float>
	 */
	private function payInRegister(\invoicing\Invoicing $eInvoicing, float $amount): array {

		$this->setClock('2027-01-15 10:00:00');

		$eRegister = \cash\RegisterLib::getById($this->getRegister()['id']);

		$ePayment = $this->createPaymentOnInvoicing($eInvoicing, $amount, new \bank\Cashflow(), [
			'method' => $this->getMethod(),
			'methodName' => $this->getMethod()['name'],
			'paidAt' => \Clock::date(),
		]);

		$this->setAdminOnline();

		\cash\SuggestionLib::import($eRegister, \cash\Cash::INVOICING, $ePayment['id']);
		\cash\CashLib::validateUntilDate($eRegister, \Clock::date());

		$aggregate = [];

		// La ligne telle que l'export la lit, avec sa facture reçue
		$cCash = \preaccounting\CashLib::getForAccountingCheck($this->eStructure, new \Search(['from' => \Clock::date(), 'to' => \Clock::date()]), FALSE);

		foreach(\cash\Cash::model()->wherePayment($ePayment)->getColumn('id') as $id) {
			foreach($this->aggregateFec($this->generateCash($cCash[$id])) as $label => $amountSigned) {
				$aggregate[$label] = round(($aggregate[$label] ?? 0.0) + $amountSigned, 2);
			}
		}

		return $this->byClass($aggregate, [\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS, \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS]);

	}

	/**
	 * Un règlement en espèces du 15/01/2027, versé au cahier de caisse, validé puis importé au journal avec les lignes
	 * du mois : le règlement relu et l'empreinte de sa pièce. NULL si l'import ne l'a pas pris.
	 *
	 * @return array{0: \payment\Payment, 1: string}|null
	 */
	private function payInRegisterAndImport(\invoicing\Invoicing $eInvoicing, float $amount): ?array {

		$this->setClock('2027-01-15 10:00:00');

		$eRegister = \cash\RegisterLib::getById($this->getRegister()['id']);

		$ePayment = $this->createPaymentOnInvoicing($eInvoicing, $amount, new \bank\Cashflow(), [
			'method' => $this->getMethod(),
			'methodName' => $this->getMethod()['name'],
			'paidAt' => \Clock::date(),
		]);

		$this->setAdminOnline();

		\cash\SuggestionLib::import($eRegister, \cash\Cash::INVOICING, $ePayment['id']);
		\cash\CashLib::validateUntilDate($eRegister, \Clock::date());

		$this->importCash();

		$ePayment = \payment\PaymentLib::getById($ePayment['id']);

		if($this->assertDecorPresent($ePayment['accountingHash'] !== NULL, 'le règlement de caisse du 15/01/2027 entre') === FALSE) {
			return NULL;
		}

		return [$ePayment, $ePayment['accountingHash']];

	}

	/**
	 * Le solde des pièces données au 401, au 44566, au 44585 et au 44586, débit positif : ce que le grand livre de la
	 * facture porte sur ces comptes.
	 *
	 * @param list<string> $hashes
	 * @param array<string, float> $aggregate Des lignes déjà soldées par libellé de compte, qui s'ajoutent aux pièces
	 * @return array<string, float>
	 */
	private function getBalances(array $hashes, array $aggregate = []): array {

		foreach($hashes as $hash) {
			foreach($this->aggregateOperations($hash) as $label => $amountSigned) {
				$aggregate[$label] = round(($aggregate[$label] ?? 0.0) + $amountSigned, 2);
			}
		}

		return $this->byClass($aggregate, [\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS, \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS]);

	}

	/**
	 * @param array<string, float> $aggregate Les soldes par libellé de compte
	 * @param list<string> $classes
	 * @return array<string, float> Le solde de chaque classe, zéro si aucun compte ne la porte
	 */
	private function byClass(array $aggregate, array $classes): array {

		$balances = array_fill_keys($classes, 0.0);

		foreach($aggregate as $label => $amountSigned) {
			foreach($classes as $class) {
				if(str_starts_with((string)$label, $class)) {
					$balances[$class] = round($balances[$class] + $amountSigned, 2);
				}
			}
		}

		return $balances;

	}

	/**
	 * Les lignes que l'export des règlements rend pour le règlement, avec la sélection et le plan de comptes de l'import
	 * (ResumeLib::selectPayments()).
	 */
	private function getPaymentExport(\payment\Payment $ePayment): array {

		$ePaymentExport = \payment\Payment::model()
			->select(\preaccounting\ResumeLib::getPaymentSelection())
			->whereId($ePayment['id'])
			->get();

		$eFinancialYear = FinancialYearLib::getFinancialYearForDate($ePaymentExport['cashflow']['date'], FinancialYearLib::getAll());

		[$fec, ] = new \preaccounting\FecPaymentLib(\account\AccountLib::deferred($this->eStructure, $eFinancialYear), new \Collection([$ePaymentExport]))->generate();

		return $fec;

	}

	private function getRemaining(\invoicing\Invoicing $eInvoicing): array {
		return \vat\DeclarationPurchaseLib::getDeductedDueAt($this->getStructureAccounting(), new \Collection([$eInvoicing['id'] => $eInvoicing]), $this->getFinancialYear());
	}

	private function getCandidates(): array {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		return ClosingAccrualLib::getCandidates($eStructure, $eFinancialYear, \account\AccountLib::deferred($eStructure, $eFinancialYear));

	}

	private function findCandidate(\invoicing\Invoicing $eInvoicing): ?array {

		foreach($this->getCandidates() as $candidate) {

			if($candidate['source'] === ClosingAccrualLib::SOURCE_INVOICING and $candidate['id'] === $eInvoicing['id']) {
				return $candidate;
			}

		}

		return NULL;

	}

	/** La candidate de la facture, que le cas exige proposée. */
	private function getCandidate(\invoicing\Invoicing $eInvoicing): array {

		$candidate = $this->findCandidate($eInvoicing);

		$this->assertDecorPresent($candidate !== NULL, 'la facture '.$eInvoicing['number'].' est proposée');

		return $candidate ?? [];

	}

	/** Les lignes d'écriture lues compte, sens et montant, triées par compte. */
	private function getLines(array $candidates): array {

		$lines = ClosingAccrualLib::getEntryLines($candidates, $this->getAccounts(), $this->getFinancialYear());

		$summary = array_map(fn(array $line) => $line['accountLabel'].' '.match($line['type']) {
			\journal\Operation::DEBIT => 'D',
			\journal\Operation::CREDIT => 'C',
		}.' '.(float)$line['amount'], $lines);

		// L'ordre des lignes ne porte pas la règle : elles se comparent triées par compte
		sort($summary);

		return $summary;

	}

	/** Le geste de la page : le groupe des seules candidates données, toutes cochées, écrit par writeEntry(). */
	private function writeClosing(array $candidates): void {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();
		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);

		$entry = ClosingAccrualLib::getEntryData($candidates, [], new \Collection(), $cAccount, $eFinancialYear)['entry'];

		ClosingAccrualLib::writeEntry(
			$eFinancialYear,
			ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_ACCRUAL, ReconciliationLib::CHECK_ACCRUAL),
			$candidates,
			$entry,
			'Constatation du décor'
		);

	}

	private function getClosingHash(): ?string {
		return ReconciliationLib::getEntryHash(ReconciliationLib::getByCheck($this->getFinancialYear(), ReconciliationLib::CHECK_ACCRUAL));
	}

	/** Le solde signé du 44585 pour la facture : sa ligne de constatation, puis sa ligne de l'écriture de clôture. */
	private function getDeductedBalance(\invoicing\Invoicing $eInvoicing): float {

		$balance = 0.0;

		// Lus avant la requête : les fonctions de or() s'exécutent sur le modèle, qui ne connaît pas le test
		$hashTrace = $this->getTrace($eInvoicing)['hash'];
		$hashClosing = $this->getClosingHash();
		$number = $eInvoicing['number'];

		$cOperation = \journal\Operation::model()
			->select(['amount', 'type'])
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS.'%')
			->or(
				fn() => $this
					->whereHash($hashTrace)
					->whereDescription('LIKE', '%'.$number.'%'),
				fn() => $this
					->whereHash($hashClosing)
					->whereDocument($number),
			)
			->getCollection();

		foreach($cOperation as $eOperation) {
			$balance = round($balance + match($eOperation['type']) {
				\journal\Operation::DEBIT => $eOperation['amount'],
				\journal\Operation::CREDIT => -$eOperation['amount'],
			}, 2);
		}

		return $balance;

	}

	/**
	 * Les lignes de la constatation qui nomment la facture, soldées par libellé de compte, débit positif : la pièce porte
	 * sous une seule empreinte les traces de toute la déclaration (DeclarationPurchaseLib::writeFinding()).
	 *
	 * @return array<string, float>
	 */
	private function aggregateFinding(string $hash, \invoicing\Invoicing $eInvoicing): array {

		$aggregate = [];

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'amount', 'type'])
			->whereHash($hash)
			->whereDescription('LIKE', '%'.$eInvoicing['number'].'%')
			->getCollection();

		foreach($cOperation as $eOperation) {
			$aggregate[$eOperation['accountLabel']] = round(($aggregate[$eOperation['accountLabel']] ?? 0.0) + match($eOperation['type']) {
				\journal\Operation::DEBIT => (float)$eOperation['amount'],
				\journal\Operation::CREDIT => -(float)$eOperation['amount'],
			}, 2);
		}

		return $aggregate;

	}

	/** Une table par compte, triée par compte : l'ordre des comptes d'une pièce ne porte pas la règle. */
	private function sortByAccount(array $byAccount): array {

		ksort($byAccount, SORT_STRING);

		return $byAccount;

	}

	private function label(string $class): string {
		return \account\AccountLabelLib::pad($class);
	}

}
?>
