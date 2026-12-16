<?php
namespace proof;

/**
 * Le prélèvement d'une échéance rejeté puis présenté de nouveau (chantier pieces-justificatives, lot
 * echeancier-401, arbitrage Q7 du 2026-11-27) :
 * - à l'engagement, le rejet rattaché à l'échéancier remet l'échéance au 401 de son fournisseur, sans charge
 *   ni TVA, et le prélèvement présenté de nouveau règle ce 401, dans la fenêtre de l'échéance ou après : une
 *   seule charge, deux groupes soldés ;
 * - l'échéance suivante, rattachée, n'est pas la rivale de ce règlement ; une opération du même montant non
 *   rattachée l'est ;
 * - un rejet d'un autre montant, antérieur au prélèvement ou non rattaché n'est pas reconnu, et un prélèvement
 *   n'est rejeté qu'une fois ;
 * - un débit en double, un rejet seulement rattaché, un troisième débit après une dette remise déjà réglée,
 *   une dette remise réglée par une opération non rattachée et une dette remise chez un autre tiers laissent
 *   l'opération à attribuer, sans charge, et le panneau dit qu'une autre opération a déjà prélevé l'échéance ;
 *   il demande d'enregistrer le rejet tant qu'un rejet de cette échéance reste à écrire (arbitrage Q10) ;
 * - à plus de 7 jours de l'échéance sans rejet écrit, le fournisseur déjà facturé arrête l'opération ;
 * - la trésorerie et le livre des recettes ne reconnaissent aucun rejet.
 *
 * Le décor vit dans la transaction du test.
 *
 * Lancement : dev/test package=proof file=PaymentScheduleRejection
 */
class PaymentScheduleRejectionTest extends PaymentScheduleFixtureTest {

	public function testEachRegime(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->connectAuthor();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$accountingTypes = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS)
				? [\financialYear\FinancialYear::CASH]
				: [\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH];

			foreach($accountingTypes as $accountingType) {

				$this->setRegime($accountingMode, $accountingType, $hasVat);

				$regime = $accountingMode.', '.$accountingType.($hasVat ? ', assujettie' : ', non assujettie');

				if($accountingType === \financialYear\FinancialYear::ACCRUAL) {
					$this->checkRepresented($regime, '2026-08-12', TRUE);
					$this->checkRepresented($regime, '2026-08-25', FALSE);
					$this->checkLateWithoutRejection($regime);
					$this->checkRivals($regime);
					$this->checkNotRecognized($regime);
					$this->checkTaken($regime);
					$this->checkThird($regime);
					$this->checkSecondRejection($regime);
					$this->checkSettledElsewhere($regime);
					$this->checkOtherThirdParty($regime);
				} else {
					$this->checkClosed($regime);
				}

			}

		});

	}

	/**
	 * Le prélèvement rejeté puis présenté de nouveau le `$date`, dans la fenêtre de l'échéance (`$inWindow`) ou
	 * après : le rejet au 401 au crédit, le nouveau prélèvement qui le règle.
	 */
	private function checkRepresented(string $regime, string $date, bool $inWindow): void {

		$regime .= $inWindow ? ', dans la fenêtre' : ', après la fenêtre';

		$amount = $this->getAmount();

		[$eProof, $eThirdParty, $eCashflowFirst] = $this->createWritten($amount);

		$eCashflowRejection = $this->createRejection($eProof, $eThirdParty, '2026-08-10', $amount);

		$eCashflowCandidate = $this->getCandidate($eCashflowRejection);
		$this->assertEquals(\preaccounting\BankLib::REASON_PROOF_SCHEDULE_REJECTION, $eCashflowCandidate['reason'], $regime.' : le rejet reste à attribuer, l\'import ne l\'écrit pas');

		$this->assertEquals(
			[[$eThirdParty->getSupplierAccountLabel(), \journal\Operation::CREDIT, $amount, $eThirdParty['id'], $eProof['number'], 0.0]],
			$this->describe(\preaccounting\BankLib::getAllocateOperations($this->eStructure, \bank\CashflowLib::getById($eCashflowRejection['id']), $amount, $this->getFinancialYear())),
			$regime.' : le panneau du rejet propose le 401 du fournisseur au crédit, avec la pièce de l\'échéancier, sans TVA'
		);

		$allocate = $this->getAllocate($eCashflowRejection, 'bank-history');
		$this->assertEquals([[$eThirdParty->getSupplierAccountLabel(), \journal\Operation::CREDIT, $amount]], $allocate['lines'], $regime.' : la page présente cette ligne');

		$eCashflowSecond = $this->createInstallmentCashflow($eProof, $eThirdParty, $date, $amount);

		if($inWindow) {

			$eCashflowCandidate = $this->getCandidate($eCashflowSecond);
			$this->assertEquals(\preaccounting\BankLib::REASON_PROOF_SCHEDULE, $eCashflowCandidate['reason'], $regime.' : le rejet seulement rattaché, le nouveau prélèvement attend');
			$this->assertTakenPanel($eCashflowSecond, FALSE, $regime.', rejet seulement rattaché');

		}

		$this->allocateRejection($eCashflowRejection, $eThirdParty, $eProof, $amount);

		$this->assertEquals(\bank\Cashflow::ALLOCATED, \bank\CashflowLib::getById($eCashflowRejection['id'])['status'], $regime.' : le rejet est écrit');

		$cOperationRejection = $this->getWritten($eCashflowRejection);
		$this->assertEquals(
			[[$eThirdParty->getSupplierAccountLabel(), \journal\Operation::CREDIT, $amount], [\account\AccountLabelLib::pad(\account\AccountSetting::BANK_ACCOUNT_CLASS), \journal\Operation::DEBIT, $amount]],
			$this->getAccounts($cOperationRejection),
			$regime.' : le rejet écrit la banque au débit contre le 401 au crédit'
		);

		$eCashflowCandidate = $this->getCandidate($eCashflowSecond);

		$this->assertEquals(NULL, $eCashflowCandidate['reason'], $regime.' : le nouveau prélèvement est proposé');
		$this->assertTrue(
			$eCashflowCandidate['proposal'] !== NULL and $eCashflowCandidate['proposal']['eOperationInvoice']->is($this->getSupplierLine($cOperationRejection)),
			$regime.' : il règle la dette que le rejet a remise au 401'
		);

		$this->assertEquals(1, $this->importOnly($eCashflowSecond), $regime.' : l\'import l\'écrit');

		$cOperationSecond = $this->getWritten($eCashflowSecond);

		$this->assertEquals(
			[[$eThirdParty->getSupplierAccountLabel(), \journal\Operation::DEBIT, $amount], [\account\AccountLabelLib::pad(\account\AccountSetting::BANK_ACCOUNT_CLASS), \journal\Operation::CREDIT, $amount]],
			$this->getAccounts($cOperationSecond),
			$regime.' : le nouveau prélèvement écrit le 401 au débit contre la banque, sans charge'
		);

		$this->assertSettled([$this->getSupplierLine($cOperationRejection), $this->getSupplierLine($cOperationSecond)], $regime.' : la dette remise et son règlement');

		$lettering = $this->getLettering($this->getSupplierLine($cOperationRejection))[0];
		$letteringFirst = $this->getLettering($this->getSupplierLine($this->getWritten($eCashflowFirst)))[0];

		$this->assertTrue($letteringFirst !== NULL and $letteringFirst !== $lettering, $regime.' : le groupe de la charge et du premier prélèvement garde sa lettre');
		$this->assertEquals(1, $this->countCharges($eThirdParty), $regime.' : une seule charge');
		$this->assertEquals(0.0, $this->getSupplierBalance($eThirdParty), $regime.' : le 401 du fournisseur est soldé');

	}

	/**
	 * Un nouveau prélèvement à plus de 7 jours de l'échéance, sans rejet écrit : il ne règle aucune échéance
	 * (`getInstallmentIndex()` rend NULL), donc l'échéancier ne l'arrête pas, aucune facture ouverte ne le règle,
	 * et le fournisseur, facturé dès la première échéance écrite, l'arrête avant toute charge directe
	 * (`REASON_THIRD_PARTY_INVOICE`).
	 */
	private function checkLateWithoutRejection(string $regime): void {

		$amount = $this->getAmount();

		[$eProof, $eThirdParty] = $this->createWritten($amount);

		$eCashflowCandidate = $this->getCandidate($this->createInstallmentCashflow($eProof, $eThirdParty, '2026-08-25', $amount));

		$this->assertEquals(
			[\preaccounting\BankLib::REASON_THIRD_PARTY_INVOICE, NULL, NULL],
			[$eCashflowCandidate['reason'], $eCashflowCandidate['installmentTaken'], $eCashflowCandidate['proposal']],
			$regime.', à plus de 7 jours sans rejet écrit : le fournisseur déjà facturé arrête l\'opération, sans charge ni règlement'
		);

	}

	/**
	 * Des mensualités égales : l'échéance suivante, prélevée et rattachée, règle la sienne et n'est pas la
	 * rivale du règlement de la dette remise. Non rattachée, une opération du même montant l'est.
	 */
	private function checkRivals(string $regime): void {

		foreach([TRUE, FALSE] as $isAttached) {

			$case = $regime.($isAttached ? ', échéance suivante rattachée' : ', opération du même montant non rattachée');

			$amount = $this->getAmount();

			[$eProof, $eThirdParty] = $this->createWritten($amount);

			$this->allocateRejection($this->createRejection($eProof, $eThirdParty, '2026-08-10', $amount), $eThirdParty, $eProof, $amount);

			$eCashflowSecond = $this->createInstallmentCashflow($eProof, $eThirdParty, '2026-08-12', $amount);

			if($isAttached) {
				$eCashflowNext = $this->createInstallmentCashflow($eProof, $eThirdParty, '2026-09-05', $amount);
			} else {
				$eCashflowNext = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'PRLV AUTRE '.uniqid(), '2026-09-05');
			}

			$this->assertEquals(
				$isAttached ? NULL : \preaccounting\BankLib::REASON_INVOICE_PAYMENTS,
				$this->getCandidate($eCashflowSecond)['reason'],
				$case.' : le règlement de la dette remise'
			);

			if($isAttached) {
				$this->assertEquals(\preaccounting\BankLib::REASON_PROOF_SCHEDULE, $this->getCandidate($eCashflowNext, '2026-09-01')['reason'], $case.' : l\'échéance suivante attend sa saisie');
			}

		}

	}

	/** Ce qui n'est pas un rejet : un autre montant, un crédit antérieur au prélèvement, un crédit non rattaché, un second rejet. */
	private function checkNotRecognized(string $regime): void {

		$amount = $this->getAmount();

		[$eProof, $eThirdParty] = $this->createWritten($amount);

		$credits = [
			'd\'un autre montant' => $this->createRejection($eProof, $eThirdParty, '2026-08-10', $amount + 1),
			'antérieur au prélèvement' => $this->createRejection($eProof, $eThirdParty, '2026-08-01', $amount),
			'non rattaché' => $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'REJET PRLV '.uniqid(), '2026-08-10'),
		];

		foreach($credits as $case => $eCashflow) {
			$this->assertTrue($this->getCandidate($eCashflow)['reason'] !== \preaccounting\BankLib::REASON_PROOF_SCHEDULE_REJECTION, $regime.', crédit '.$case.' : pas un rejet');
		}

		// Le crédit antérieur reste rattaché : le rejet suivant prend le prélèvement, puis un second ne trouve plus rien
		$eCashflowRejection = $this->createRejection($eProof, $eThirdParty, '2026-08-10', $amount);
		$eCashflowRejectionAgain = $this->createRejection($eProof, $eThirdParty, '2026-08-11', $amount);

		$this->assertEquals(\preaccounting\BankLib::REASON_PROOF_SCHEDULE_REJECTION, $this->getCandidate($eCashflowRejection)['reason'], $regime.' : le premier rejet du prélèvement est reconnu');
		$this->assertTrue($this->getCandidate($eCashflowRejectionAgain)['reason'] !== \preaccounting\BankLib::REASON_PROOF_SCHEDULE_REJECTION, $regime.' : un second rejet du même prélèvement n\'ouvre pas une seconde dette');

	}

	/** Un débit en double, sans rejet : l'échéance est déjà prélevée. */
	private function checkTaken(string $regime): void {

		$amount = $this->getAmount();

		[$eProof, $eThirdParty] = $this->createWritten($amount);

		$eCashflowSecond = $this->createInstallmentCashflow($eProof, $eThirdParty, '2026-08-07', $amount);

		$this->assertEquals(\preaccounting\BankLib::REASON_PROOF_SCHEDULE, $this->getCandidate($eCashflowSecond)['reason'], $regime.', débit en double : l\'opération reste à attribuer');
		$this->assertTakenPanel($eCashflowSecond, FALSE, $regime.', débit en double');

	}

	/** Un troisième débit de la même échéance, après une dette remise déjà réglée par le deuxième. */
	private function checkThird(string $regime): void {

		$amount = $this->getAmount();

		[$eProof, $eThirdParty] = $this->createWritten($amount);

		$this->allocateRejection($this->createRejection($eProof, $eThirdParty, '2026-08-10', $amount), $eThirdParty, $eProof, $amount);

		$eCashflowSecond = $this->createInstallmentCashflow($eProof, $eThirdParty, '2026-08-11', $amount);
		$this->assertEquals(1, $this->importOnly($eCashflowSecond), $regime.' : le deuxième prélèvement règle la dette remise');

		$eCashflowThird = $this->createInstallmentCashflow($eProof, $eThirdParty, '2026-08-12', $amount);

		$this->assertEquals(\preaccounting\BankLib::REASON_PROOF_SCHEDULE, $this->getCandidate($eCashflowThird)['reason'], $regime.', troisième débit : l\'opération reste à attribuer');
		$this->assertTakenPanel($eCashflowThird, TRUE, $regime.', troisième débit');
		$this->assertEquals(1, $this->countCharges($eThirdParty), $regime.', troisième débit : une seule charge');

	}

	/**
	 * Deux prélèvements rejetés de la même échéance, le premier rejet écrit et réglé par le deuxième prélèvement,
	 * le second seulement rattaché : le troisième débit demande encore d'enregistrer un rejet.
	 */
	private function checkSecondRejection(string $regime): void {

		$amount = $this->getAmount();

		[$eProof, $eThirdParty] = $this->createWritten($amount);

		$this->allocateRejection($this->createRejection($eProof, $eThirdParty, '2026-08-08', $amount), $eThirdParty, $eProof, $amount);

		$eCashflowSecond = $this->createInstallmentCashflow($eProof, $eThirdParty, '2026-08-10', $amount);
		$this->assertEquals(1, $this->importOnly($eCashflowSecond), 'contrôle du décor : le deuxième prélèvement règle la dette remise');

		$eCashflowRejectionSecond = $this->createRejection($eProof, $eThirdParty, '2026-08-11', $amount);
		$this->assertEquals(\preaccounting\BankLib::REASON_PROOF_SCHEDULE_REJECTION, $this->getCandidate($eCashflowRejectionSecond)['reason'], 'contrôle du décor : le second rejet est reconnu');

		$eCashflowThird = $this->createInstallmentCashflow($eProof, $eThirdParty, '2026-08-12', $amount);

		$this->assertEquals(\preaccounting\BankLib::REASON_PROOF_SCHEDULE, $this->getCandidate($eCashflowThird)['reason'], $regime.', second rejet seulement rattaché : l\'opération reste à attribuer');
		$this->assertTakenPanel($eCashflowThird, FALSE, $regime.', second rejet seulement rattaché');

	}

	/**
	 * La dette remise réglée par une opération que l'échéancier ne porte pas : l'échéance reste prise, et le
	 * prélèvement rattaché qui suit ne règle pas une autre facture ouverte du fournisseur au même montant.
	 */
	private function checkSettledElsewhere(string $regime): void {

		$amount = $this->getAmount();

		[$eProof, $eThirdParty] = $this->createWritten($amount);

		$this->allocateRejection($this->createRejection($eProof, $eThirdParty, '2026-08-10', $amount), $eThirdParty, $eProof, $amount);

		$eCashflowOther = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'PRLV AUTRE '.uniqid(), '2026-08-11');

		// Par le modèle : le tiers et le moyen de paiement suggérés viennent de l'import du relevé, que le décor ne joue pas
		\bank\Cashflow::model()->update($eCashflowOther, [
			'suggestedThirdParty' => $eThirdParty,
			'suggestedMethod' => $this->getMethod(),
		]);

		$this->assertEquals(1, $this->importOnly($eCashflowOther), 'contrôle du décor : une opération non rattachée règle la dette remise');

		$this->createOpenInvoice($eThirdParty, $amount);

		$eCashflowThird = $this->createInstallmentCashflow($eProof, $eThirdParty, '2026-08-12', $amount);

		$eCashflowCandidate = $this->getCandidate($eCashflowThird);

		$this->assertEquals(
			[\preaccounting\BankLib::REASON_PROOF_SCHEDULE, \preaccounting\BankLib::INSTALLMENT_TAKEN],
			[$eCashflowCandidate['reason'], $eCashflowCandidate['installmentTaken']],
			$regime.', dette remise réglée ailleurs : l\'échéance reste prise, l\'autre facture n\'est pas réglée'
		);
		$this->assertTakenPanel($eCashflowThird, TRUE, $regime.', dette remise réglée ailleurs');

	}

	/**
	 * La dette remise écrite chez un autre tiers que celui du justificatif, que son SIREN rend certain :
	 * getSettlement() ne trouve rien, et l'échéance reste prise, sans charge de l'historique.
	 */
	private function checkOtherThirdParty(string $regime): void {

		$amount = $this->getAmount();

		[$eProof, $eThirdParty] = $this->createWritten($amount, $this->getSiren());

		$eThirdPartyOther = $this->createThirdPartyByName('Autre fournisseur '.uniqid());

		$this->allocateRejection($this->createRejection($eProof, $eThirdParty, '2026-08-10', $amount), $eThirdPartyOther, $eProof, $amount);

		$eCashflowSecond = $this->createInstallmentCashflow($eProof, $eThirdParty, '2026-08-12', $amount);

		$eCashflowCandidate = $this->getCandidate($eCashflowSecond);

		$this->assertEquals(\preaccounting\BankLib::REASON_PROOF_SCHEDULE, $eCashflowCandidate['reason'], $regime.', dette remise chez un autre tiers : l\'opération reste à attribuer');
		$this->assertTrue($eCashflowCandidate['proposal'] === NULL or $eCashflowCandidate['proposal']['eOperationInvoice']->empty(), $regime.', dette remise chez un autre tiers : aucun règlement proposé');
		$this->assertTakenPanel($eCashflowSecond, TRUE, $regime.', dette remise chez un autre tiers');

	}

	/** En trésorerie et au livre des recettes, le crédit rattaché n'est pas un rejet et rien n'est proposé au 401. */
	private function checkClosed(string $regime): void {

		$amount = $this->getAmount();

		[$eProof, $eThirdParty] = $this->createSchedule([['date' => '2026-08-05', 'amount' => $amount], ['date' => '2026-09-05', 'amount' => $amount]]);
		$this->createInstallmentCashflow($eProof, $eThirdParty, '2026-08-05', $amount);

		$eCashflowRejection = $this->createRejection($eProof, $eThirdParty, '2026-08-10', $amount);

		$this->assertTrue($this->getCandidate($eCashflowRejection)['reason'] !== \preaccounting\BankLib::REASON_PROOF_SCHEDULE_REJECTION, $regime.' : le crédit n\'est pas un rejet');

		$cOperation = \preaccounting\BankLib::getAllocateOperations($this->eStructure, \bank\CashflowLib::getById($eCashflowRejection['id']), $amount, $this->getFinancialYear());
		$this->assertTrue($cOperation->find(fn(\journal\Operation $eOperation) => str_starts_with((string)$eOperation['accountLabel'], self::SUPPLIER))->empty(), $regime.' : rien n\'est proposé au 401');

	}

	/**
	 * Le panneau d'une échéance déjà prélevée, sans charge. `$isRejected` : les rejets des prélèvements d'avant
	 * sont tous écrits, et le panneau ne demande plus d'en enregistrer (arbitrage Q10 du 2026-11-27).
	 */
	private function assertTakenPanel(\bank\Cashflow $eCashflow, bool $isRejected, string $case): void {

		$allocate = $this->getAllocate($eCashflow);

		$this->assertEquals(
			[\preaccounting\BankLib::REASON_PROOF_SCHEDULE, FALSE, TRUE, $isRejected, []],
			[$allocate['refusal'], $allocate['isWritable'], $allocate['isInstallmentTaken'], $allocate['isInstallmentRejected'], $allocate['lines']],
			$case.' : le panneau dit que l\'échéance est déjà prélevée, sans charge'.($isRejected ? ', rejet déjà écrit' : ', rejet à enregistrer')
		);

	}

	/**
	 * Un échéancier de deux mensualités égales, sa première échéance prélevée le 2026-08-05 et écrite avec son
	 * règlement depuis la fiche.
	 *
	 * @return array{Proof, \thirdParty\ThirdParty, \bank\Cashflow}
	 */
	private function createWritten(float $amount, ?string $siren = NULL): array {

		[$eProof, $eThirdParty] = $this->createSchedule([
			['date' => '2026-08-05', 'amount' => $amount],
			['date' => '2026-09-05', 'amount' => $amount],
		]);

		if($siren !== NULL) {

			// Par le modèle : le SIREN d'une fiche et celui lu sur le justificatif viennent de leur lecture, que le décor ne joue pas
			\thirdParty\ThirdParty::model()->update($eThirdParty, ['siren' => $siren]);
			Proof::model()->update($eProof, ['siren' => $siren]);

		}

		$eCashflow = $this->createInstallmentCashflow($eProof, $eThirdParty, '2026-08-05', $amount);

		$this->assertEquals([], $this->createJournal($eProof, $eThirdParty, '2026-08-05', $amount), 'contrôle du décor : la première échéance et son règlement sont écrits');

		return [WritingLib::getProof($eProof['id']), \thirdParty\ThirdPartyLib::getById($eThirdParty['id']), $eCashflow];

	}

	/** Une facture du fournisseur au 401, au crédit, ouverte, du `2026-08-01`. */
	private function createOpenInvoice(\thirdParty\ThirdParty $eThirdParty, float $amount): void {

		\journal\OperationLib::createFromValues([
			'financialYear' => $this->getFinancialYear()['id'],
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_BUY)['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => self::SUPPLIER,
			'accountLabel' => $eThirdParty->getSupplierAccountLabel(),
			'thirdParty' => $eThirdParty['id'],
			'date' => '2026-08-01',
			'paymentDate' => NULL,
			'description' => 'Facture du décor',
			'document' => 'FA-'.uniqid(),
			'documentDate' => '2026-08-01',
			'amount' => $amount,
			'type' => \journal\Operation::CREDIT,
			'vatRate' => 0,
		]);

	}

	/** Le rejet du prélèvement, que la banque suggère au fournisseur, rattaché à l'échéancier. */
	private function createRejection(Proof $eProof, \thirdParty\ThirdParty $eThirdParty, string $date, float $amount): \bank\Cashflow {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'REJET PRLV '.uniqid(), $date);

		// Par le modèle : le tiers et le moyen de paiement suggérés viennent de l'import du relevé, que le décor ne joue pas
		\bank\Cashflow::model()->update($eCashflow, [
			'suggestedThirdParty' => $eThirdParty,
			'suggestedMethod' => $this->getMethod(),
		]);

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'contrôle du décor : le rejet du '.$date.' se rattache à l\'échéancier');

		return \bank\CashflowLib::getById($eCashflow['id']);

	}

	/** Le rejet écrit par le panneau d'attribution, au 401 de `$eThirdParty`, avec la pièce de l'échéancier. */
	private function allocateRejection(\bank\Cashflow $eCashflow, \thirdParty\ThirdParty $eThirdParty, Proof $eProof, float $amount): void {

		$action = $this->runPage('doAllocate', 'POST', [
			'id' => (string)$eCashflow['id'],
			'financialYear' => (string)$this->getFinancialYear()['id'],
			'journalCode' => (string)\journal\JournalCodeLib::askBank()['id'],
			'paymentMethod' => (string)$this->getMethod()['id'],
			'paymentDate' => $eCashflow['date'],
			'date' => [0 => $eCashflow['date']],
			'accountNumber' => [0 => self::SUPPLIER],
			'accountLabel' => [0 => $eThirdParty->getSupplierAccountLabel()],
			'description' => [0 => 'Rejet de prélèvement'],
			'document' => [0 => $eProof['number']],
			'thirdParty' => [0 => (string)$eThirdParty['id']],
			'type' => [0 => \journal\Operation::CREDIT],
			'amount' => [0 => (string)$amount],
			'vatRate' => [0 => '0'],
			'vatValue' => [0 => '0'],
		], 'bank/cashflow');

		$this->assertEquals([], $this->getFails($action), 'contrôle du décor : le rejet s\'écrit au panneau');

	}

	/** L'opération telle que la source bancaire la classe, sur le mois de `$from`. */
	private function getCandidate(\bank\Cashflow $eCashflow, string $from = '2026-08-01'): \bank\Cashflow {

		$cCashflow = \preaccounting\BankLib::getCandidates($this->eStructure, $from, date('Y-m-t', strtotime($from)), \preaccounting\BankLib::getHistory());

		if($this->assertTrue($cCashflow->offsetExists($eCashflow['id']), 'l\'opération est de la source') === FALSE) {
			return new \bank\Cashflow(['reason' => NULL, 'proposal' => NULL]);
		}

		return $cCashflow[$eCashflow['id']];

	}

	/**
	 * L'import du mois d'août sur la seule opération du cas : les autres prêtes sont décochées le temps de
	 * l'appel, comme le fait l'écran.
	 */
	private function importOnly(\bank\Cashflow $eCashflow): int {

		$cCashflow = \preaccounting\BankLib::getCandidates($this->eStructure, '2026-08-01', '2026-08-31', \preaccounting\BankLib::getHistory());

		foreach($cCashflow->find(fn(\bank\Cashflow $e) => $e->is($eCashflow) === FALSE and $e['reason'] === NULL) as $eCashflowOther) {
			$eCashflowOther['declined'] = TRUE;
			\bank\CashflowLib::update($eCashflowOther, ['declined']);
		}

		return \preaccounting\BankLib::import($this->eStructure, '2026-08-01', '2026-08-31');

	}

	/** Les lignes écrites pour l'opération, par son rattachement. */
	private function getWritten(\bank\Cashflow $eCashflow): \Collection {

		$hashes = \journal\Operation::model()
			->whereId('IN', \journal\OperationCashflow::model()->whereCashflow($eCashflow)->getColumn('operation'))
			->getColumn('hash');

		return \journal\Operation::model()
			->select(['id', 'hash', 'accountLabel', 'type', 'amount', 'thirdParty', 'document', 'lettering', 'letteredAt'])
			->whereHash('IN', array_values(array_unique($hashes)))
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	private function getSupplierLine(\Collection $cOperation): \journal\Operation {

		return $cOperation->find(fn(\journal\Operation $eOperation) => str_starts_with($eOperation['accountLabel'], self::SUPPLIER))->first() ?? new \journal\Operation();

	}

	/** Compte, sens et montant de chaque ligne, triés. */
	private function getAccounts(\Collection $cOperation): array {

		$lines = [];

		foreach($cOperation as $eOperation) {
			$lines[] = [$eOperation['accountLabel'], $eOperation['type'], (float)$eOperation['amount']];
		}

		sort($lines);

		return $lines;

	}

	/** Compte, sens, montant, tiers, pièce et taux de chaque ligne proposée. */
	private function describe(\Collection $cOperation): array {

		$lines = [];

		foreach($cOperation as $eOperation) {
			$lines[] = [$eOperation['accountLabel'], $eOperation['type'], (float)$eOperation['amount'], $eOperation['thirdParty']['id'], $eOperation['document'], (float)$eOperation['vatRate']];
		}

		return $lines;

	}

	/** Les lignes de charge, en classe 6, des écritures qui portent le fournisseur sur une de leurs lignes. */
	private function countCharges(\thirdParty\ThirdParty $eThirdParty): int {

		$hashes = \journal\Operation::model()
			->whereThirdParty($eThirdParty)
			->getColumn('hash');

		return \journal\Operation::model()
			->whereHash('IN', array_values(array_unique($hashes)))
			->whereAccountLabel('LIKE', \account\AccountSetting::CHARGE_ACCOUNT_CLASS.'%')
			->count();

	}

	/** Le solde du 401 du fournisseur, crédit moins débit. */
	private function getSupplierBalance(\thirdParty\ThirdParty $eThirdParty): float {

		$cOperation = \journal\Operation::model()
			->select(['type', 'amount'])
			->whereThirdParty($eThirdParty)
			->whereAccountLabel('LIKE', self::SUPPLIER.'%')
			->getCollection();

		return round($cOperation->sum(fn(\journal\Operation $eOperation) => ($eOperation['type'] === \journal\Operation::CREDIT) ? $eOperation['amount'] : -$eOperation['amount']), 2);

	}

	/** @return array{0: ?string, 1: ?string} la lettre et sa date, relues en base */
	private function getLettering(\journal\Operation $eOperation): array {

		$eOperationRead = \journal\Operation::model()
			->select(['lettering', 'letteredAt'])
			->whereId($eOperation['id'])
			->get();

		return [$eOperationRead['lettering'], $eOperationRead['letteredAt']];

	}

	/** Les lignes portent la même lettre soldée, en majuscules et datée. */
	private function assertSettled(array $operations, string $message): void {

		$letterings = array_map(fn(\journal\Operation $eOperation) => $this->getLettering($eOperation), $operations);

		$this->assertEquals(1, count(array_unique(array_column($letterings, 0))), $message.' portent la même lettre');
		$this->assertTrue($letterings[0][0] !== NULL and \journal\LetteringLib::isPartial($letterings[0][0]) === FALSE, $message.' : une lettre soldée');
		$this->assertTrue($letterings[0][1] !== NULL, $message.' : datée');

	}

}
?>
