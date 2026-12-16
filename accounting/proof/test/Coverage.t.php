<?php
namespace proof;

/**
 * Un rattachement partiel ne justifie que ce qu'il couvre (G4-1, chantier pieces-justificatives) :
 * - un groupe de 250 € sur deux charges, 150 et 100, qu'un justificatif de 80 € couvre, laisse 170 €
 *   non justifiés, répartis 102 et 68 au prorata des charges, dans la balance ;
 * - le livre journal filtré sur les écritures sans justificatif liste le groupe, auquel la balance
 *   renvoie, et sa ligne porteuse dit ce qu'il couvre, 80 € sur 250 € ;
 * - le point de clôture ne le compte pas : il porte une pièce (R-121) ;
 * - un justificatif sans TTC couvre tout, deux justificatifs qui atteignent le total aussi, et une
 *   facture électronique reçue justifie le groupe quel que soit le TTC de ses justificatifs ;
 * - le justificatif compte aussi quand il est rattaché à l'opération bancaire dont le groupe est issu.
 *
 * Lancement : dev/test package=proof file=Coverage
 */
class CoverageTest extends ProofFixtureTest {

	const ACCOUNT_OTHER = '6061';

	public function setUp(): void {

		parent::setUp();

		$this->connectAs(\structure\Role::FULL);

	}

	public function testPartialGroupCountsItsUncoveredShare(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eThirdParty = $this->createThirdPartyByName('Fournisseur couvert en partie');

		$hash = $this->createSplitGroup($eThirdParty);
		$eProof = $this->setAmount($this->depositOk(), 80.0);

		$this->assertTrue($this->attachOperation($eProof, $hash)->ok(), 'le justificatif de 80 € se rattache au groupe de 250 €');

		$this->assertEquals([$hash => ['covered' => 80.0, 'total' => 250.0]], CoverageLib::getPartialByHashes([$hash]), 'le groupe est couvert en partie');

		$cOperation = CoverageLib::getUncoveredOperations(fn(\journal\OperationModel $mOperation) => $mOperation->whereHash($hash));
		$this->assertEquals([102.0, 68.0], array_values($cOperation->getColumn('uncovered')), 'les 170 € non couverts se répartissent au prorata des charges');

		$amounts = \journal\TrialBalanceLib::extractWithoutProofByAccounts(new \Search(['precision' => 8]), $this->getFinancialYear());
		$this->assertEquals([102.0, 68.0], [$amounts[$this->pad(self::ACCOUNT_PURCHASE)] ?? 'absent', $amounts[$this->pad(self::ACCOUNT_OTHER)] ?? 'absent'], 'la balance compte la part non couverte de chaque compte');

		// Une écriture sans justificatif de l'exercice précédent, que le livre journal filtré ne doit pas lister
		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($this->getFinancialYear());

		if($this->assertDecorPresent($eFinancialYearPrevious->notEmpty(), 'la structure '.static::STRUCTURE.' porte un exercice avant celui du jour') === FALSE) {
			return;
		}

		$hashPrevious = $this->createOperationGroup(40.0, 'Achat du décor hors exercice', $eFinancialYearPrevious['endDate'], [[self::ACCOUNT_OTHER, \journal\Operation::DEBIT], [\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT]]);

		\journal\Operation::model()
			->whereHash($hashPrevious)
			->update(['financialYear' => $eFinancialYearPrevious]);

		$this->assertEquals([$hash], $this->getJournalHashes(self::ACCOUNT_OTHER), 'le compte à 68 € n\'ouvre pas une liste vide au livre journal, qui reste borné à l\'exercice');

		$eOperation = $this->getBearer($hash);
		$this->assertTrue($eOperation['isJustified'], 'l\'écriture porte son justificatif');
		$this->assertEquals(['covered' => 80.0, 'total' => 250.0], $eOperation['coverage'], 'et dit ce qu\'il couvre');

		$this->assertFalse($this->isMissing($hash), 'le point de clôture ne le compte pas (R-121)');

	}

	public function testProofWithoutAmountCoversAll(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$hash = $this->createSplitGroup();

		$this->assertTrue($this->attachOperation($this->depositOk(), $hash)->ok(), 'un justificatif sans valeurs se rattache');

		$this->assertEquals([], CoverageLib::getPartialByHashes([$hash]), 'il couvre tout le groupe');
		$this->assertEquals([], $this->getJournalHashes(self::ACCOUNT_OTHER), 'qui ne figure pas au livre journal filtré');
		$this->assertEquals(NULL, $this->getBearer($hash)['coverage'], 'ni ne dit de couverture');

	}

	public function testProofsReachingTheTotalCoverAll(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$hash = $this->createSplitGroup();

		$this->assertTrue($this->attachOperation($this->setAmount($this->depositOk(), 80.0), $hash)->ok(), 'un premier justificatif de 80 € se rattache');
		$this->assertTrue($this->attachOperation($this->setAmount($this->depositOk(self::getImage('png'), 'ticket.png'), 170.0), $hash)->ok(), 'un second de 170 €');

		$this->assertEquals([], CoverageLib::getPartialByHashes([$hash]), 'les deux couvrent le groupe');

	}

	public function testReceivedInvoicingJustifiesWhateverTheProofs(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$hash = $this->createSplitGroup();

		$this->assertTrue($this->attachOperation($this->setAmount($this->depositOk(), 80.0), $hash)->ok(), 'le justificatif de 80 € se rattache');
		$this->createInvoicingReceived($hash, 250.0);

		$this->assertEquals([], CoverageLib::getPartialByHashes([$hash]), 'la facture électronique reçue justifie le groupe entier');
		$this->assertEquals(NULL, $this->getBearer($hash)['coverage'], 'et l\'écriture ne dit pas de couverture');

	}

	public function testDocumentNumberJustifiesWhateverTheProofs(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$hash = $this->createSplitGroup();

		$this->assertTrue($this->attachOperation($this->setAmount($this->depositOk(), 80.0), $hash)->ok(), 'le justificatif de 80 € se rattache');

		// Sans OperationLib : seul compte ici le numéro posé sur une ligne du groupe, que la saisie aurait écrit sur toutes
		\journal\Operation::model()
			->whereHash($hash)
			->whereAccountLabel('LIKE', self::ACCOUNT_PURCHASE.'%')
			->update(['document' => 'FA-CLASSEUR-250']);

		$this->assertEquals([], CoverageLib::getPartialByHashes([$hash]), 'le numéro de pièce justifie le groupe entier (G4-1, décidé le 2026-11-13)');
		$this->assertEquals([], CoverageLib::getUncoveredOperations(fn(\journal\OperationModel $mOperation) => $mOperation->whereHash($hash))->getIds(), 'aucune part non couverte ne reste à la balance');
		$this->assertEquals(NULL, $this->getBearer($hash)['coverage'], 'et l\'écriture ne dit pas de couverture');
		$this->assertTrue($this->getBearer($hash)['isJustified'], 'elle est justifiée');

	}

	public function testProofOnTheCashflowCovers(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -250.0, 'Débit du décor couvert en partie');
		$hash = $this->createSplitGroup();
		$this->linkCashflow($eCashflow, $hash);

		$this->assertTrue($this->attachCashflow($this->setAmount($this->depositOk(), 80.0), $eCashflow)->ok(), 'le justificatif de 80 € se rattache à l\'opération bancaire');

		$this->assertEquals([$hash => ['covered' => 80.0, 'total' => 250.0]], CoverageLib::getPartialByHashes([$hash]), 'il ne couvre qu\'une partie du groupe qui en est issu');

	}

	/** Un achat de 250 € sur deux charges, 150 au compte d'achat et 100 à un autre, contre la banque. Rend son hash. */
	private function createSplitGroup(\thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty()): string {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		$lines = [
			[self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT, 150.0],
			[self::ACCOUNT_OTHER, \journal\Operation::DEBIT, 100.0],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT, 250.0],
		];

		foreach($lines as [$class, $type, $amount]) {

			// Sans OperationLib, comme `createOperationGroup()` : seul compte ici un groupe équilibré de
			// lignes de montants différents, que le plan de l'exercice et le formulaire de saisie ne jugent pas
			$eOperation = new \journal\Operation([
				'financialYear' => $this->getFinancialYear(),
				'journalCode' => $this->getJournalCode(-$amount),
				'hash' => $hash,
				'accountLabel' => $this->pad($class),
				'thirdParty' => $eThirdParty,
				'date' => $this->getFinancialYear()['startDate'],
				'description' => 'Achat du décor couvert en partie',
				'amount' => $amount,
				'type' => $type,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

		return $hash;

	}

	private function pad(string $class): string {
		return \account\AccountLabelLib::pad($class);
	}

	/** Les valeurs comme « Compléter » les pose : `build()` puis `update()`, un achat du montant donné. */
	private function setAmount(Proof $eProof, float $amount): Proof {

		$fw = new \FailWatch();

		$eProof = $this->reload($eProof);

		$values = ['direction' => Proof::IN, 'amount' => $amount, 'currency' => 'EUR'];

		$l = new \PropertyList('update');
		$eProof->build(array_keys($values), $values, $l);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('valeurs refusées : '.json_encode($fw->get())));

		ProofLib::update($eProof, $l->getBuilt());

		return $this->reload($eProof);

	}

	/** Le livre journal filtré comme la balance y renvoie, sur un compte. */
	private function getJournalHashes(string $class): array {

		$hashes = \journal\OperationLib::applySearch(new \Search([
				'financialYear' => $this->getFinancialYear(),
				'withoutProof' => TRUE,
				'accountLabel' => $this->pad($class),
			]))
			->select('hash')
			->whereAccountLabel('LIKE', $this->pad($class).'%')
			->getColumn('hash');

		return array_values(array_unique($hashes));

	}

	/** La ligne porteuse du groupe, telle que le livre journal la remplit. */
	private function getBearer(string $hash): \journal\Operation {

		$cOperation = \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereHash($hash)
			->sort(['id' => SORT_ASC])
			->getCollection();

		OperationLib::fillOperations($cOperation);

		return $cOperation->first();

	}

	private function isMissing(string $hash): bool {

		return \journal\Operation::model()
			->whereHash($hash)
			->where(\journal\OperationLib::getMissingDocumentSql($this->eStructure))
			->exists();

	}

}
?>
