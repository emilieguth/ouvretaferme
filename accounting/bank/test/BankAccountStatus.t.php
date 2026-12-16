<?php
namespace bank;

/**
 * Supprimer ou désactiver un compte bancaire (R-40 à R-46). Un compte dont une opération est rapprochée,
 * passée en écriture ou rattachée à un justificatif ne se supprime plus : il se désactive, ne reçoit plus
 * rien, et ses opérations restent à travailler. Les cas limites cités (CL-nn) sont ceux de la
 * spécification du chantier import-bank-pdf ; la lecture d'un relevé pendant la désactivation (CL-99) et
 * le relevé à trancher (CL-103) sont dans `StatementRead.t.php`.
 *
 * Il étend le décor des justificatifs pour CL-97 : le dépôt d'un justificatif écrit son fichier sur le
 * disque, que ce décor retire au `tearDown()`.
 *
 * Lancement : dev/test package=bank file=BankAccountStatus
 */
class BankAccountStatusTest extends \proof\ProofFixtureTest {

	/** R-40 : un compte sans rien de lié se supprime, il n'a pas à se désactiver. */
	public function testEmptyAccountIsDeleted(): void {

		$eBankAccount = $this->getAccount();

		$this->assertFalse($eBankAccount['hasCashflowLinked'], 'aucune opération liée');
		$this->assertTrue($eBankAccount->acceptDelete(), 'le compte se supprime');
		$this->assertFalse($eBankAccount->acceptDeactivate(), 'il ne se désactive pas');

		$fw = $this->buildStatus($eBankAccount, BankAccount::INACTIVE);

		$this->assertTrue($fw->has('BankAccount::status.transition'), 'la désactivation est refusée, lu : '.json_encode($fw->get()));

	}

	/** CL-96 : une seule opération rapprochée d'une vente, aucune en écriture. */
	public function testReconciledAccountIsDeactivated(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createSaleReconciled(19.90);

		$eBankAccount = $this->getAccount();

		$this->assertTrue($eBankAccount['hasCashflowLinked'], 'une opération est liée');
		$this->assertFalse($eBankAccount->acceptDelete(), 'le compte ne se supprime pas');
		$this->assertTrue($eBankAccount->acceptDeactivate(), 'il se désactive');

	}

	/** CL-97 : un justificatif rattaché suffit, il serait détaché sans que personne le voie. */
	public function testProofBlocksDelete(): void {

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -12.0, 'Achat du décor bancaire');

		$fw = $this->attachCashflow($this->depositOk(), $eCashflow);

		$this->assertTrue($fw->ok(), 'le justificatif est rattaché, lu : '.json_encode($fw->get()));

		$eBankAccount = $this->getAccount();

		$this->assertTrue($eBankAccount['hasCashflowLinked'], 'l\'opération justifiée compte comme liée');
		$this->assertFalse($eBankAccount->acceptDelete(), 'le compte ne se supprime pas');

	}

	/** CL-98, CL-100, R-42, R-44 : le compte par défaut et connecté se désactive, perd les deux, et ne reçoit plus rien. */
	public function testDeactivation(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createSaleReconciled(19.90);

		// Sans `build()` : la connexion et le compte par défaut se posent au retour de la banque et par le
		// formulaire, deux gestes que ce cas ne rejoue pas
		BankAccount::model()->whereId('!=', $this->getBankAccount())->update(['isDefault' => FALSE]);
		BankAccount::model()->update($this->getBankAccount(), ['isDefault' => TRUE, 'enableBankingAccountId' => 'compte-du-decor']);

		$this->assertTrue(BankAccountLib::getDefaultAccount()->is($this->getBankAccount()), 'le compte du décor est le compte par défaut');

		$eBankAccount = $this->getAccount();

		$fw = $this->buildStatus($eBankAccount, BankAccount::INACTIVE);

		$this->assertTrue($fw->ok(), 'la désactivation passe, lu : '.json_encode($fw->get()));

		BankAccountLib::update($eBankAccount, ['status']);

		$eBankAccount = $this->getAccount();

		$this->assertEquals(BankAccount::INACTIVE, $eBankAccount['status'], 'le compte est désactivé');
		$this->assertFalse($eBankAccount['isDefault'], 'il n\'est plus le compte par défaut');
		$this->assertEquals(NULL, $eBankAccount['enableBankingAccountId'], 'sa connexion bancaire est retirée');
		$this->assertFalse(BankAccountLib::getDefaultAccount()->is($eBankAccount), 'le journal propose un autre compte');

		$this->assertFalse($eBankAccount->acceptImport(), 'aucun relevé ne s\'y importe');
		$this->assertFalse($eBankAccount->acceptConnectEnableBanking(), 'il ne se reconnecte pas à la banque');
		$this->assertFalse($eBankAccount->acceptDelete(), 'il ne se supprime pas sans être réactivé');

		$this->assertFalse(BankAccountLib::getAll()->offsetExists($eBankAccount['id']), 'il sort des choix de compte');

		$cBankAccount = BankAccountLib::getList();

		$this->assertTrue($cBankAccount->offsetExists($eBankAccount['id']), 'il reste au menu');
		$this->assertEquals(BankAccount::INACTIVE, $cBankAccount->last()['status'], 'après les comptes actifs');

		$fw = $this->buildStatus($eBankAccount, BankAccount::INACTIVE);

		$this->assertTrue($fw->has('BankAccount::status.transition'), 'il ne se désactive pas deux fois, lu : '.json_encode($fw->get()));

	}

	/** R-42 : le choix du compte d'un OFX ne propose que les comptes actifs. */
	public function testImportRefusesInactiveAccount(): void {

		$eBankAccount = $this->deactivate();

		$fw = new \FailWatch();

		new Import()->build(['account'], ['account' => $eBankAccount['id']]);

		$this->assertTrue($fw->has('Import::account.active'), 'le compte désactivé est refusé, lu : '.json_encode($fw->get()));

	}

	/** R-42 : un OFX déposé pendant la désactivation est refusé sous le verrou du compte, après le contrôle de la page. */
	public function testOfxRefusedOnAccountDeactivatedMeanwhile(): void {

		$eBankAccount = $this->deactivate();

		$filepath = tempnam(sys_get_temp_dir(), 'ofx');
		file_put_contents($filepath, 'OFXHEADER:100');

		$fw = new \FailWatch();

		$eImport = ImportLib::importFile(\structure\Structure::getConnected(), $eBankAccount, $filepath, 'decor-compte.ofx');

		unlink($filepath);

		$this->assertTrue($fw->has('Import::account.active'), 'l\'import est refusé, lu : '.json_encode($fw->get()));
		$this->assertTrue($eImport->empty(), 'rien n\'est importé');

	}

	/** R-42 : le compte d'un OFX choisi puis désactivé avant l'écriture du choix est refusé sous le verrou. */
	public function testAccountChoiceRefusedOnAccountDeactivatedMeanwhile(): void {

		// Sans `build()` : un import sans compte vient d'un fichier OFX d'un autre compte, que ce cas ne lit pas
		$eImport = new Import([
			'filename' => 'autre-compte.ofx',
			'account' => new BankAccount(),
			'source' => Import::OFX,
			'processedAt' => \Clock::datetime(),
			'status' => Import::FULL,
			'result' => ['imported' => []],
		]);

		ImportLib::create($eImport);

		$eImport = ImportLib::getById($eImport['id']);

		$fw = new \FailWatch();

		$eImport->build(['account'], ['account' => $this->getBankAccount()['id']]);

		$this->assertTrue($fw->ok(), 'le compte actif est accepté au choix, lu : '.json_encode($fw->get()));

		$this->deactivate();

		ImportLib::update($eImport, ['account']);

		$this->assertTrue($fw->has('Import::account.active'), 'le choix est refusé à l\'écriture, lu : '.json_encode($fw->get()));
		$this->assertTrue(ImportLib::getById($eImport['id'])['account']->empty(), 'l\'import reste sans compte');

	}

	/** CL-101 : une opération ancienne d'un compte désactivé se rapproche comme sur un compte actif. */
	public function testInactiveAccountIsReconciled(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->deactivate();

		$eReconciliation = $this->createSaleReconciled(19.90);

		$this->assertTrue($eReconciliation->notEmpty(), 'le rapprochement est posé');
		$this->assertTrue($eReconciliation['cashflow']['account']->is($this->getBankAccount()), 'sur le compte désactivé');

	}

	/** CL-102, R-45 : réactivé, le compte reçoit de nouveau ses imports et ses trous réapparaissent. */
	public function testReactivation(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->cover($this->getDay(-10), $this->getDay(-9));
		$this->cover($this->getDay(-3), $this->getDay(-2));

		$this->assertTrue(ImportLib::getGapsByAccount($this->getBankAccount()) !== [], 'le compte actif a des trous');

		$eBankAccount = $this->deactivate();

		$this->assertEquals([], ImportLib::getGapsByAccount($eBankAccount), 'aucun trou sur le compte désactivé, il ne serait jamais comblé');

		$fw = $this->buildStatus($eBankAccount, BankAccount::ACTIVE);

		$this->assertTrue($fw->ok(), 'la réactivation passe, lu : '.json_encode($fw->get()));

		BankAccountLib::update($eBankAccount, ['status']);

		$eBankAccount = $this->getAccount();

		$this->assertTrue($eBankAccount->acceptImport(), 'les imports sont possibles de nouveau');
		$this->assertTrue($eBankAccount->acceptConnectEnableBanking(), 'la connexion bancaire aussi');
		$this->assertTrue(ImportLib::getGapsByAccount($eBankAccount) !== [], 'les trous réapparaissent');

		$fw = $this->buildStatus($eBankAccount, BankAccount::ACTIVE);

		$this->assertTrue($fw->has('BankAccount::status.transition'), 'un compte actif ne se réactive pas, lu : '.json_encode($fw->get()));

	}

	/** Le compte du décor tel que la page le lit, avec ce que son `applyElement()` pose. */
	private function getAccount(): BankAccount {

		$eBankAccount = BankAccountLib::getById($this->getBankAccount()['id']);
		$eBankAccount['hasCashflowLinked'] = BankAccountLib::hasCashflowLinked($eBankAccount);

		return $eBankAccount;

	}

	private function buildStatus(BankAccount $eBankAccount, string $status): \FailWatch {

		$fw = new \FailWatch();

		$eBankAccount->build(['status'], ['status' => $status]);

		return $fw;

	}

	/**
	 * Sans `build()` : la désactivation d'un compte dont aucune opération n'est liée serait refusée
	 * (`BankAccount::status.transition`), et ces cas ne portent que sur ce qu'elle ferme.
	 */
	private function deactivate(): BankAccount {

		$eBankAccount = $this->getAccount();
		$eBankAccount['status'] = BankAccount::INACTIVE;

		BankAccountLib::update($eBankAccount, ['status']);

		return $this->getAccount();

	}

	/** Sans `build()` : la période et le statut d'un import viennent de la lecture de son fichier, que ce cas ne rejoue pas. */
	private function cover(string $from, string $to): void {

		$eImport = new Import([
			'filename' => 'couverture-du-decor.ofx',
			'account' => $this->getBankAccount(),
			'source' => Import::OFX,
			'startDate' => $from.' 00:00:00',
			'endDate' => $to.' 23:59:59',
			'processedAt' => \Clock::datetime(),
			'status' => Import::FULL,
			'result' => [],
		]);

		ImportLib::create($eImport);

	}

	private function getDay(int $days): string {

		return date('Y-m-d', strtotime(\Clock::date().' '.$days.' days'));

	}

}
?>
