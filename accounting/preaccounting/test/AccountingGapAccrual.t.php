<?php
namespace preaccounting;

/**
 * L'écart de règlement selon la tenue (D9, bout 14 de l'étude), sur la structure du décor, dont
 * le seuil `reconciliationDifferenceAmountMax` est lu, jamais posé.
 *
 * Sous le seuil, l'écart se solde en charge ou en produit dans toutes les tenues, et à l'engagement le
 * client est crédité du dû entier puis lettré. Au-delà, la comptabilité de trésorerie l'envoie en compte
 * d'attente, le livre des recettes en charge ou en produit, faute de compte d'attente à solder à la clôture
 * (`AccountLib::getGapAccountNumber()`), quand l'engagement ne solde rien : le client porte la différence,
 * reste ouvert et n'est pas lettré,
 * et les écrans, qui lisent le même `Payment::getAccountingGap()`, annoncent zéro. Plusieurs règlements
 * sur un document coupent la gestion automatique, mais chaque pièce reste équilibrée : à l'engagement
 * chaque règlement solde ce qu'il paie, en trésorerie la part de trop-perçu de chaque règlement est
 * logée sur le compte que le trop-perçu entier appelle. L'export écrit la même pièce que l'import.
 *
 * Le document est daté du premier jour de l'exercice et le mouvement du jour, comme ImportAccrual.
 *
 * Lancement : dev/test package=preaccounting file=AccountingGapAccrual
 */
class AccountingGapAccrualTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];
	private const ITEMS_NO_VAT = [[120.00, 0.0]];

	/**
	 * Un règlement seul : sous le seuil l'écart est soldé. Au-delà, un règlement inférieur au dû est un
	 * règlement partiel dans les deux tenues, qui n'écrit que sa part, et seul le trop-perçu de la
	 * trésorerie va en attente quand l'engagement laisse le client ouvert.
	 */
	public function testSinglePaymentAcrossTenues(): void {

		if($this->requireFinancialYear() === FALSE or $this->requireThreshold(3.00) === FALSE) {
			return;
		}

		// [réglé, écart annoncé en trésorerie, écart annoncé à l'engagement, compte de l'écart]
		$cases = [
			'client qui paie un peu moins' => [118.00, 2.00, 2.00, \account\AccountSetting::CHARGES_OTHER_CLASS],
			'client qui paie un peu plus' => [122.00, -2.00, -2.00, \account\AccountSetting::PRODUCT_OTHER_CLASS],
			'client qui paie la moitié' => [60.00, 0.00, 0.00, (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS],
			'client qui paie bien plus' => [130.00, -10.00, 0.00, (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS],
		];

		foreach($cases as $case => [$paid, $gap, $gapAccrual, $account]) {

			$this->eachTenue(function(bool $isAccrual, string $accountingMode, bool $hasVat, string $tenue) use($case, $paid, $gap, $gapAccrual, $account) {

				$label = $case.' ('.$tenue.')';
				$isSettled = ($gapAccrual !== 0.0);

				[, $ePayment] = $this->createInvoiceReconciled($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, $paid);

				$ePayment = $this->getExportedPayment($ePayment['id'], $label);

				if($ePayment->empty()) {
					return;
				}

				$aggregated = $this->aggregateFec($ePayment['operations']);

				if($isAccrual) {

					$this->assertEquals($gapAccrual, $ePayment['accountingGap'], $label.' : écart annoncé');
					$this->assertEquals($gapAccrual, $this->sumFromClass($aggregated, $account), $label.' : ligne d\'écart en '.$account);
					$this->assertEquals(0.0, $this->sumFromClass($aggregated, (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS), $label.' : jamais de compte d\'attente à l\'engagement');
					$this->assertEquals($isSettled ? -120.00 : -$paid, $this->sumFromClass($aggregated, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : le client crédité du dû si l\'écart est soldé, du réglé sinon');

				} else {

					// Le livre des recettes n'a pas de compte d'attente : le trop-perçu y est un produit
					$accountGap = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS and $gap < 0) ? \account\AccountSetting::PRODUCT_OTHER_CLASS : $account;

					$this->assertEquals($gap, $ePayment['accountingGap'], $label.' : écart annoncé');
					$this->assertEquals($gap, $this->sumFromClass($aggregated, $accountGap), $label.' : ligne d\'écart en '.$accountGap);

					if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
						$this->assertEquals(0.0, $this->sumFromClass($aggregated, (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS), $label.' : jamais de compte d\'attente au livre des recettes');
					}
					$this->assertEquals(0.0, $this->sumFromClass($aggregated, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : pas de client en trésorerie');

				}

				if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {
					$this->assertEquals($paid, $this->sumFromClass($aggregated, \account\AccountSetting::BANK_ACCOUNT_CLASS), $label.' : la banque au débit du réglé');
				}

				$this->assertBalanced($ePayment['operations'], $accountingMode, $paid, $label);

			});

		}

	}

	/** L'import réel : sous le seuil le client est lettré, au-delà il reste ouvert sous une lettre partielle. */
	public function testImportLettersOnlyWhatIsSettled(): void {

		if($this->requireFinancialYear() === FALSE or $this->requireThreshold(3.00) === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoiceSettled, $ePaymentSettled] = $this->createInvoiceReconciled(self::ITEMS_VAT, 118.00);
		[$eInvoiceOpen, $ePaymentOpen] = $this->createInvoiceReconciled(self::ITEMS_VAT, 60.00);

		$this->import($this->getDocumentMonth());
		$this->import($this->getPaymentMonth());

		$settledInvoiceHash = \selling\InvoiceLib::getById($eInvoiceSettled['id'])['accountingHash'];
		$settledPaymentHash = \payment\PaymentLib::getById($ePaymentSettled['id'])['accountingHash'];
		$openInvoiceHash = \selling\InvoiceLib::getById($eInvoiceOpen['id'])['accountingHash'];
		$openPaymentHash = \payment\PaymentLib::getById($ePaymentOpen['id'])['accountingHash'];

		$this->assertDiffer(NULL, $settledPaymentHash, 'sous le seuil : le règlement est importé');
		$this->assertDiffer(NULL, $openPaymentHash, 'au-delà du seuil : le règlement est importé');

		$settled = $this->aggregateOperations($settledPaymentHash);
		$this->assertEquals(2.00, $this->sumFromClass($settled, \account\AccountSetting::CHARGES_OTHER_CLASS), 'sous le seuil : l\'écart en charge');
		$this->assertEquals(-120.00, $this->sumFromClass($settled, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'sous le seuil : le client crédité du dû');
		$this->assertEquals(0.0, $this->sumFromClass($settled, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS) + $this->sumFromClass($this->aggregateOperations($settledInvoiceHash), \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'sous le seuil : le client est soldé');
		$this->assertLettered([$settledInvoiceHash, $settledPaymentHash], 'sous le seuil');

		$open = $this->aggregateOperations($openPaymentHash);
		$this->assertEquals(0.0, $this->sumFromClass($open, \account\AccountSetting::CHARGES_OTHER_CLASS) + $this->sumFromClass($open, (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS), 'au-delà du seuil : aucune ligne d\'écart');
		$this->assertEquals(-60.00, $this->sumFromClass($open, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'au-delà du seuil : le client crédité du réglé');
		$this->assertEquals(60.00, $this->sumFromClass($open, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS) + $this->sumFromClass($this->aggregateOperations($openInvoiceHash), \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'au-delà du seuil : le client doit encore 60');
		$letterings = $this->getLetterings([$openInvoiceHash, $openPaymentHash]);
		$this->assertTrue(count($letterings) === 2 and count(array_unique($letterings)) === 1 and preg_match('/^[a-z]+@$/', first($letterings)) === 1, 'au-delà du seuil : la facture et le règlement forment un groupe partiel, en minuscules et sans date : '.implode(', ', $letterings));

	}

	/** L'écran de la banque lit la même règle : un trop-perçu au-delà du seuil ne s'annonce qu'en trésorerie, où il va en attente. */
	public function testBankScreenFollowsTheTenue(): void {

		if($this->requireFinancialYear() === FALSE or $this->requireThreshold(3.00) === FALSE) {
			return;
		}

		foreach([
			'engagement' => [\financialYear\FinancialYear::ACCRUAL, 0.0],
			'trésorerie' => [\financialYear\FinancialYear::CASH, -10.00],
		] as $tenue => [$accountingType, $gap]) {

			$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
			$this->setAccountingType($accountingType);

			[, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 130.00);

			$eCashflow = \bank\Cashflow::model()
				->select(\bank\Cashflow::getSelection())
				->whereId($ePayment['cashflow']['id'])
				->get();

			\bank\CashflowLib::attachAccountingGap(new \Collection([$eCashflow]));

			$this->assertEquals($gap, $eCashflow['accountingGap'], $tenue.' : l\'écart que la banque annonce sur le mouvement');

		}

	}

	/**
	 * Plusieurs règlements : la gestion automatique se tait, chaque pièce reste équilibrée, et le client
	 * porte à l'engagement ce qui n'est pas réglé ou trop réglé.
	 */
	public function testSeveralPaymentsStayBalanced(): void {

		if($this->requireFinancialYear() === FALSE or $this->requireThreshold(3.00) === FALSE) {
			return;
		}

		// [premier règlement, second règlement, parts de trop-perçu en trésorerie]
		$cases = [
			'deux règlements qui dépassent' => [50.00, 80.00, [3.85, 6.15]],
			'deux règlements qui n\'atteignent pas' => [50.00, 40.00, [0.0, 0.0]],
		];

		foreach($cases as $case => [$first, $second, $shares]) {

			foreach([TRUE, FALSE] as $isAccrual) {

				$label = $case.' ('.($isAccrual ? 'engagement' : 'trésorerie').')';

				$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
				$this->setAccountingType($isAccrual ? \financialYear\FinancialYear::ACCRUAL : \financialYear\FinancialYear::CASH);

				[$eInvoice, $ePaymentFirst] = $this->createInvoiceReconciled(self::ITEMS_VAT, $first);
				$ePaymentSecond = $this->addPaymentReconciled($eInvoice, $second);

				$third = 0.0;

				foreach([[$ePaymentFirst, $first, $shares[0]], [$ePaymentSecond, $second, $shares[1]]] as [$ePayment, $paid, $share]) {

					$ePayment = $this->getExportedPayment($ePayment['id'], $label);

					if($ePayment->empty()) {
						continue;
					}

					$aggregated = $this->aggregateFec($ePayment['operations']);

					$this->assertEquals(0.0, $ePayment['accountingGap'], $label.' : aucun écart annoncé sur le règlement de '.$paid);
					$this->assertEquals($paid, $this->sumFromClass($aggregated, \account\AccountSetting::BANK_ACCOUNT_CLASS), $label.' : la banque au débit de '.$paid);
					$this->assertBalanced($ePayment['operations'], \financialYear\FinancialYear::ACCOUNTING, $paid, $label.', règlement de '.$paid);

					if($isAccrual) {
						$this->assertEquals(-$paid, $this->sumFromClass($aggregated, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : le client crédité de '.$paid);
					} else {
						$this->assertEquals(-$share, $this->sumFromClass($aggregated, (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS), $label.' : la part de trop-perçu du règlement de '.$paid.' en attente');
					}

					$third += $this->sumFromClass($aggregated, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS);

				}

				if($isAccrual) {
					$this->assertEquals(round(120.00 - $first - $second, 2), round(120.00 + $third, 2), $label.' : le client porte la différence, non lettrée');
				}

			}

		}

	}

	/** L'export écrit ce que l'import écrit : le trop-perçu logé en trésorerie, la même pièce à l'engagement. */
	public function testExportWritesTheSamePiece(): void {

		if($this->requireFinancialYear() === FALSE or $this->requireThreshold(3.00) === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		foreach([
			'trop-perçu sous le seuil' => [122.00, -2.00, \account\AccountSetting::PRODUCT_OTHER_CLASS],
			'trop-perçu au-delà du seuil' => [130.00, -10.00, (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS],
		] as $case => [$paid, $gap, $account]) {

			[$eInvoice, ] = $this->createInvoiceReconciled(self::ITEMS_VAT, $paid);

			$fec = $this->generateInvoice($eInvoice, settleOverpayment: TRUE);
			$aggregated = $this->aggregateFec($fec);

			$this->assertEquals($gap, $this->sumFromClass($aggregated, $account), $case.' : l\'export loge le trop-perçu en '.$account);
			$this->assertEquals($paid, $this->sumFromClass($aggregated, \account\AccountSetting::BANK_ACCOUNT_CLASS), $case.' : la banque au débit du réglé');
			$this->assertBalanced($fec, \financialYear\FinancialYear::ACCOUNTING, $paid, $case.' : export');

			$totals = $this->totals($this->generateInvoice($eInvoice));
			$this->assertEquals(-$gap, round($totals['debit'] - $totals['credit'], 2), $case.' : sans la ligne, la pièce serait déséquilibrée du trop-perçu');

		}

		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);

		foreach([118.00, 122.00, 60.00, 130.00] as $paid) {

			$label = 'engagement, réglé '.$paid;

			[$eInvoice, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, $paid);

			$exported = array_values(array_filter($this->generateInvoice($eInvoice), fn($line) => $line[FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID] === $ePayment['id']));
			$ePaymentImported = $this->getExportedPayment($ePayment['id'], $label);

			if($ePaymentImported->empty()) {
				continue;
			}

			$this->assertTrue(count($exported) > 0, $label.' : l\'export écrit la pièce du règlement');
			$this->assertEquals($this->summarize($ePaymentImported['operations']), $this->summarize($exported), $label.' : l\'export et l\'import écrivent la même pièce');

		}

	}

	/**
	 * Les tenues qu'un règlement peut rencontrer : les quatre régimes, où la comptabilité complète est
	 * à l'engagement, puis la comptabilité complète en trésorerie, seule à écrire un compte d'attente.
	 */
	private function eachTenue(\Closure $scenario): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($scenario) {

			$this->setRegime($accountingMode);

			$isAccrual = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);
			$scenario($isAccrual, $accountingMode, $hasVat, ($isAccrual ? 'engagement' : 'livre des recettes').', '.($hasVat ? 'TVA' : 'sans TVA'));

		});

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$scenario(FALSE, \financialYear\FinancialYear::ACCOUNTING, TRUE, 'comptabilité complète en trésorerie');

	}

	private function getThreshold(): float {

		return (float)\structure\Structure::getConnected()->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax'];

	}

	/** Les montants du test sont posés autour du seuil de la structure hôte : un autre seuil les rendrait muets. */
	private function requireThreshold(float $threshold): bool {

		return $this->assertEquals($threshold, $this->getThreshold(), 'la structure '.static::STRUCTURE.' solde automatiquement les écarts jusqu\'à '.$threshold.' €');

	}

	/** Le règlement tel que l'import du jour le relit, parmi les règlements non importés, avec ses lignes. */
	private function getExportedPayment(int $paymentId, string $label): \payment\Payment {

		$ePayment = ResumeLib::getPayments($this->getStructureAccounting(), 'invoice', \Clock::date(), \Clock::date(), \invoicing\Invoicing::OUT)
			->find(fn($e) => $e['id'] === $paymentId, limit: 1, default: new \payment\Payment());

		if($ePayment->empty()) {
			$this->assertFail($label.' : règlement #'.$paymentId.' introuvable parmi les règlements non importés');
		}

		return $ePayment;

	}

	/**
	 * Une pièce équilibrée, sauf au livre des recettes qui n'écrit pas la contrepartie bancaire : son net
	 * vaut alors le mouvement (même lecture que bank\AccountingGapTest).
	 */
	private function assertBalanced(array $fec, string $accountingMode, float $paid, string $label): void {

		$totals = $this->totals($fec);

		if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {
			$this->assertEquals($totals['debit'], $totals['credit'], $label.' : pièce équilibrée');
			return;
		}

		$outsideBank = 0.0;

		foreach($fec as $line) {
			if(\account\AccountLabelLib::isFromClass((string)$line[FecLib::FEC_COLUMN_ACCOUNT_LABEL], \account\AccountSetting::BANK_ACCOUNT_CLASS) === FALSE) {
				$outsideBank += $line[FecLib::FEC_COLUMN_CREDIT] - $line[FecLib::FEC_COLUMN_DEBIT];
			}
		}

		$this->assertEquals($paid, round($outsideBank, 2), $label.' : le net de la pièce vaut le mouvement bancaire');

	}

	/**
	 * La pièce réduite à ce que les deux chemins doivent partager : le solde par classe de compte, l'export
	 * suffixant le tiers du numéro d'auxiliaire et numérotant ses lignes autrement.
	 */
	private function summarize(array $fec): array {

		$summary = [];

		foreach($this->aggregateFec($fec) as $accountLabel => $amount) {
			$class = substr((string)$accountLabel, 0, 3);
			$summary[$class] = round(($summary[$class] ?? 0) + $amount, 2);
		}

		ksort($summary);

		return $summary;

	}

	/** Le mois du document : le premier de l'exercice, échu par construction. */
	private function getDocumentMonth(): string {

		return substr($this->getFinancialYear()['startDate'], 0, 7).'-01';

	}

	/** Le mois du mouvement bancaire : celui du jour. */
	private function getPaymentMonth(): string {

		return substr(\Clock::date(), 0, 7).'-01';

	}

	private function import(string $from): bool {

		$this->setAdminOnline();

		return ImportLib::do($this->getStructureAccounting(), 'invoice', $from, $this->getRegister(), \invoicing\Invoicing::OUT);

	}

	private function getLetterings(array $hashes): array {

		$cOperation = \journal\Operation::model()
			->select(['id', 'lettering', 'letteredAt'])
			->whereHash('IN', $hashes)
			->whereLettering('!=', NULL)
			->getCollection();

		$letterings = [];

		foreach($cOperation as $eOperation) {
			$letterings[] = $eOperation['lettering'].'@'.$eOperation['letteredAt'];
		}

		return $letterings;

	}

	/** Les lignes de tiers de ces groupes partagent une lettre, datée du jour du mouvement qui a soldé. */
	private function assertLettered(array $hashes, string $label): void {

		$letterings = array_values($this->getLetterings($hashes));

		$this->assertEquals(2, count($letterings), $label.' : 2 lignes lettrées');
		$this->assertEquals(1, count(array_unique($letterings)), $label.' : une seule lettre : '.implode(', ', $letterings));
		$this->assertTrue(str_ends_with((string)first($letterings), '@'.\Clock::date()), $label.' : lettrées au jour du mouvement');

	}

}
?>
