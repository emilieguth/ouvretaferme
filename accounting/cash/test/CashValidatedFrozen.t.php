<?php
namespace cash;

/**
 * Une ligne de caisse validée est intangible (CGI, art. 286, I, 3° bis ; BOI-TVA-DECLA-30-10-30, § 90) : ses montants,
 * sa date et son libellé ne se rouvrent plus, et le cahier qui la porte ne se supprime plus. Restent ouverts le compte
 * qui lui manque, hors de sa signature, et son rapprochement bancaire, journalisé avec l'opération d'avant (§ 100).
 * L'associé qui manque se complète de même, dans `CashAssociate`, qui rend la structure société.
 *
 * Relevé à l'inventaire de conformité du 18/10/2026 (F1-b) : une ligne validée rouvrait son compte rempli, le
 * rapprochement d'une ligne validée s'écrivait sans trace ni signature, et un cahier de lignes validées se supprimait.
 *
 * Aucun cas ne parcourt les quatre régimes : ce qui fige une ligne ne lit que son statut, sa source et les comptes
 * de son cahier, jamais le mode de l'exercice ni la TVA.
 */
class CashValidatedFrozenTest extends RegisterFixtureTest {

	const ACCOUNT_PURCHASE = '601';
	const ACCOUNT_BANK = '512';

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function testAValidatedLineKeepsItsValues(): void {

		$eRegister = $this->createRegisterOpen(100.0);

		$eCash = $this->createValidated($eRegister, Cash::BUY_MANUAL, Cash::DEBIT, 20.0, self::ACCOUNT_PURCHASE);

		$this->assertFalse($eCash->acceptUpdate(), 'une dépense validée ne se modifie plus');
		$this->assertEquals([], CashLib::getPropertiesUpdate()($eCash), 'aucun de ses champs ne se rouvre');

		$eCash = $this->createValidated($eRegister, Cash::BANK_MANUAL, Cash::DEBIT, 30.0, self::ACCOUNT_BANK);

		$this->assertTrue($eCash->acceptUpdate(), 'un versement validé se rapproche encore');
		$this->assertEquals(['cashflow'], CashLib::getPropertiesUpdate()($eCash), 'et seul son rapprochement s\'ouvre');

	}

	public function testAMissingAccountIsCompletedOnce(): void {

		$eRegister = $this->createRegisterOpen(100.0, hasAccounts: TRUE);

		$eCash = $this->createValidated($eRegister, Cash::BUY_MANUAL, Cash::DEBIT, 20.0);

		$this->assertTrue($eCash->acceptUpdate(), 'une dépense validée sans compte se complète');
		$this->assertEquals(['accountNumber'], CashLib::getPropertiesUpdate()($eCash), 'par son compte seul');

		$this->update($eCash, ['accountNumber' => self::ACCOUNT_PURCHASE]);

		$eCash = CashLib::getById($eCash['id']);

		$this->assertEquals(self::ACCOUNT_PURCHASE, $eCash['accountNumber'], 'le compte est posé');
		$this->assertFalse($eCash->acceptUpdate(), 'et ne se change plus');
		$this->assertEquals([], CashLib::getPropertiesUpdate()($eCash));

	}

	/**
	 * Rattacher puis détacher : chaque changement d'une ligne validée se journalise avec l'opération et la
	 * source d'avant, et la ligne est signée de nouveau.
	 */
	public function testAReconciliationOfAValidatedLineIsLogged(): void {

		$eRegister = $this->createRegisterOpen(100.0);
		$eCash = $this->createValidated($eRegister, Cash::BANK_MANUAL, Cash::DEBIT, 30.0);

		$eCashflow = $this->createCashflow(\bank\Cashflow::CREDIT, 30.0, 'Versement d\'espèces');

		CashLib::reconcile(CashLib::getById($eCash['id']), $eCashflow);
		$this->assertLastSignatureMatches($eCash);

		CashLib::detachCashflow(CashLib::getById($eCash['id']));
		$this->assertLastSignatureMatches($eCash);

		$this->assertEquals([
			[NULL, $eCashflow['id'], Cash::BANK_MANUAL, Cash::BANK_CASHFLOW],
			[$eCashflow['id'], NULL, Cash::BANK_CASHFLOW, Cash::BANK_CASHFLOW],
		], $this->getReconciliationLogs($eCash), 'deux changements, chacun avec son avant et son après');

	}

	/** Toute sauvegarde d'un versement sans opération choisie repasse par le détachement : sans changement, rien ne s'écrit. */
	public function testAReconciliationWithoutChangeLeavesNoTrace(): void {

		$eRegister = $this->createRegisterOpen(100.0);
		$eCash = $this->createValidated($eRegister, Cash::BANK_MANUAL, Cash::DEBIT, 30.0);

		$nSignature = $this->countSignatures($eCash);

		CashLib::detachCashflow(CashLib::getById($eCash['id']));

		$this->assertEquals($nSignature, $this->countSignatures($eCash), 'aucun maillon de plus');
		$this->assertEquals([], $this->getReconciliationLogs($eCash), 'aucune trace');

	}

	/** Le second de deux rapprochements concurrents a lu la ligne avant le premier : il ne l'écrase pas. */
	public function testAReconciledLineIsNotReconciledAgain(): void {

		$eRegister = $this->createRegisterOpen(100.0);
		$eCash = $this->createValidated($eRegister, Cash::BANK_MANUAL, Cash::DEBIT, 30.0);

		$eCashRead = CashLib::getById($eCash['id']);

		$eCashflowFirst = $this->createCashflow(\bank\Cashflow::CREDIT, 30.0, 'Versement d\'espèces');
		$eCashflowSecond = $this->createCashflow(\bank\Cashflow::CREDIT, 30.0, 'Versement d\'espèces repris');

		CashLib::reconcile(CashLib::getById($eCash['id']), $eCashflowFirst);

		try {
			CashLib::reconcile($eCashRead, $eCashflowSecond);
			$this->assertTrue(FALSE, 'le second rapprochement lève');
		} catch(\Exception) {
			$this->assertEquals($eCashflowFirst['id'], CashLib::getById($eCash['id'])['cashflow']['id'], 'le second rapprochement lève et la ligne garde le premier');
		}

	}

	/** L'appelant a lu la ligne en brouillon, puis elle a été validée : le maillon signe ce que la base porte. */
	public function testAReconciliationSignsTheStoredLine(): void {

		$eRegister = $this->createRegisterOpen(100.0);
		$eCash = $this->createCash($eRegister, Cash::BANK_MANUAL, Cash::DEBIT, 30.0);

		$eCashRead = CashLib::getById($eCash['id']);

		CashLib::validateUntilDate($eCash['register'], $eCash['date']);

		CashLib::reconcile($eCashRead, $this->createCashflow(\bank\Cashflow::CREDIT, 30.0, 'Versement d\'espèces'));

		$this->assertLastSignatureMatches($eCash);
		$this->assertEquals(1, count($this->getReconciliationLogs($eCash)), 'et le rapprochement d\'une ligne validée se journalise');

	}

	public function testAReconciliationOfADraftIsNotLogged(): void {

		$eRegister = $this->createRegisterOpen(100.0);
		$eCash = $this->createCash($eRegister, Cash::BANK_MANUAL, Cash::DEBIT, 30.0);

		CashLib::reconcile(CashLib::getById($eCash['id']), $this->createCashflow(\bank\Cashflow::CREDIT, 30.0, 'Versement d\'espèces'));

		$this->assertEquals([], $this->getReconciliationLogs($eCash), 'un brouillon se modifie encore librement');
		$this->assertLastSignatureMatches($eCash);

	}

	/**
	 * Le rapprochement proposé par la suggestion écrivait la ligne en direct, sans la signer : le dernier maillon
	 * signait encore la ligne sans son opération bancaire.
	 */
	public function testASuggestedReconciliationSignsAndLogs(): void {

		$eRegister = $this->createRegisterOpen(100.0);
		$eCash = $this->createValidated($eRegister, Cash::BANK_MANUAL, Cash::DEBIT, 30.0);

		$eCashflow = $this->createCashflow(\bank\Cashflow::CREDIT, 30.0, 'Versement d\'espèces');

		SuggestionLib::associateExisting(CashLib::getById($eCash['id']), \bank\CashflowLib::getById($eCashflow['id']));

		$this->assertEquals([$eCashflow['id'], Cash::BANK_CASHFLOW], [CashLib::getById($eCash['id'])['cashflow']['id'], CashLib::getById($eCash['id'])['source']], 'la ligne est rapprochée');
		$this->assertLastSignatureMatches($eCash);
		$this->assertEquals([[NULL, $eCashflow['id'], Cash::BANK_MANUAL, Cash::BANK_CASHFLOW]], $this->getReconciliationLogs($eCash), 'et le rapprochement est journalisé');

	}

	public function testARegisterWithAValidatedLineIsNotDeleted(): void {

		$eRegister = $this->createRegisterOpen(100.0);
		$this->createValidated($eRegister, Cash::BUY_MANUAL, Cash::DEBIT, 20.0);

		$eRegister = RegisterLib::getById($eRegister['id']);

		$this->assertFalse($eRegister->acceptDelete(), 'le cahier se clôture, il ne se supprime plus');

		try {
			RegisterLib::delete($eRegister);
			$this->assertTrue(FALSE, 'la suppression lève, même appelée sans la garde');
		} catch(\Exception) {
			$this->assertEquals(1, Register::model()->whereId($eRegister['id'])->count(), 'la suppression lève, même appelée sans la garde');
		}

	}

	/** Le solde initial ouvre le cahier sans en être une opération : seul, ou avec des brouillons, le cahier part. */
	public function testARegisterOfDraftsIsDeleted(): void {

		$eRegister = $this->createRegisterOpen(100.0);
		$this->createCash($eRegister, Cash::BUY_MANUAL, Cash::DEBIT, 20.0);

		$eRegister = RegisterLib::getById($eRegister['id']);

		$this->assertTrue($eRegister->acceptDelete(), 'un cahier de brouillons se supprime encore');

		RegisterLib::delete($eRegister);

		$this->assertEquals(0, Register::model()->whereId($eRegister['id'])->count(), 'et part');

	}

	private function countSignatures(Cash $eCash): int {

		return \securing\Signature::model()
			->whereSource(\securing\Signature::CASH)
			->whereReference($eCash['id'])
			->count();

	}

	/** Chaque changement de rapprochement de la ligne, dans l'ordre : opération d'avant, d'après, source d'avant, d'après. */
	private function getReconciliationLogs(Cash $eCash): array {

		$cLog = \securing\Log::model()
			->select(['data'])
			->whereEvent(\securing\LogSetting::EVENT_CASH_CASHFLOW)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$logs = [];

		foreach($cLog as $eLog) {

			if($eLog['data']['cash']['id'] === $eCash['id']) {
				$logs[] = [$eLog['data']['before']['id'] ?? NULL, $eLog['data']['after']['id'] ?? NULL, $eLog['data']['sourceBefore'], $eLog['data']['sourceAfter']];
			}

		}

		return $logs;

	}

	/** Le geste de la page : les champs que la ligne ouvre, construits sur les valeurs postées, puis écrits. */
	private function update(Cash $eCash, array $input): void {

		$properties = CashLib::getPropertiesUpdate()($eCash);

		$fw = new \FailWatch();

		$eCash->build($properties, $input);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('modification refusée : '.json_encode($fw->get())));

		CashLib::update($eCash, $properties);

	}

	private function createValidated(Register $eRegister, string $source, string $type, float $amount, ?string $accountNumber = NULL): Cash {

		$eCash = $this->createCash($eRegister, $source, $type, $amount, $accountNumber);

		CashLib::validateUntilDate($eCash['register'], $eCash['date']);

		$eCash = CashLib::getById($eCash['id']);

		$this->assertEquals(Cash::VALID, $eCash['status'], 'la ligne du décor est validée');

		return $eCash;

	}

	private function createCash(Register $eRegister, string $source, string $type, float $amount, ?string $accountNumber = NULL): Cash {

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => CashUi::getFirstDate(),
			'type' => $type,
			'source' => $source,
			'description' => 'Ligne du décor',
			'amountIncludingVat' => $amount,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
			'accountNumber' => $accountNumber,
		]);

		CashLib::create($eCash); // Sans build() : il demanderait le compte que certains cas laissent justement manquer, sur une ligne qu'ils valident ensuite.

		return $eCash;

	}

}
?>
