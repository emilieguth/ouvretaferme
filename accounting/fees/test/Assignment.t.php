<?php
namespace fees;

/**
 * Une écriture sans tiers qui ne se modifie plus, comptée pour un bénéficiaire de la déclaration des honoraires
 * (`DeclarationLib::assign()`) : le relevé, le Contrôle, la clôture et le dépôt la lisent chez lui, et l'écriture reste
 * sans tiers.
 *
 * Le décor pose ses propres exercices, à partir de 2031, où la structure F1 n'en a aucun. Une écriture validée (un
 * numéro posé) ne se modifie plus (`\journal\Operation::acceptUpdate()`), comme celle d'un exercice clos.
 *
 * Lancement : dev/test package=fees file=Assignment
 */
class AssignmentTest extends \account\AccountingTest {

	public function testAssignedCountsForTheBeneficiary(): void {

		$year = 2031;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$year) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$eFinancialYear = $this->createFinancialYear($year, $accountingMode);

			$eThirdParty = $this->createThirdParty('Avocat');
			$this->createCharge($eFinancialYear, $year.'-02-01', '62260000', 2500.00, $eThirdParty);

			$eOperationValidated = $this->createCharge($eFinancialYear, $year.'-03-01', '62260000', 300.00, number: 12);
			$eOperationUpdatable = $this->createCharge($eFinancialYear, $year.'-04-01', '62260000', 50.00);

			$before = BeneficiaryLib::getByYear($year);

			$this->assertEquals(2, count($before['withoutThirdParty']['operations']), $label.' : deux écritures sans tiers');

			$fw = new \FailWatch();
			DeclarationLib::assign($year, new Assignment(['operation' => $eOperationValidated, 'thirdParty' => $eThirdParty]));
			$this->assertTrue($fw->ok(), $label.' : l\'écriture validée est comptée, lu : '.json_encode($fw->get()));

			$report = BeneficiaryLib::getByYear($year);
			$beneficiary = $report['beneficiaries'][$eThirdParty['id']];

			$this->assertEquals([$eOperationUpdatable['id']], array_map(fn(array $detail) => $detail['eOperation']['id'], $report['withoutThirdParty']['operations']), $label.' : seule l\'écriture modifiable reste sans bénéficiaire');
			$this->assertEquals(50.00, $report['withoutThirdParty']['total'], $label.' : le total sans tiers suit');
			$this->assertEquals(2800.00, $beneficiary['total'], $label.' : la somme rejoint le bénéficiaire');
			$this->assertEquals([Amount::H => 2800.00], $beneficiary['groups'], $label.' : dans son groupe');
			$this->assertEquals([FALSE, TRUE], array_column($beneficiary['operations'], 'assigned'), $label.' : l\'écriture comptée est marquée');
			$this->assertEquals([$eOperationValidated['id']], array_map(fn(array $detail) => $detail['eOperation']['id'], $report['assigned']), $label.' : le Contrôle la montre à part');
			$this->assertTrue($report['assigned'][0]['eThirdParty']->is($eThirdParty), $label.' : avec son bénéficiaire');
			$this->assertEquals($before['checkCount'] - 1, $report['checkCount'], $label.' : le compteur ne la compte plus');
			$this->assertTrue(\journal\OperationLib::getById($eOperationValidated['id'])['thirdParty']->empty(), $label.' : l\'écriture reste sans tiers');

			$year += 1;

		});

	}

	/** Une somme comptée fait passer le seuil, toutes natures additionnées. */
	public function testAssignedReachesTheThreshold(): void {

		$eFinancialYear = $this->createFinancialYear(2031);

		$eThirdParty = $this->createThirdParty('Expert');
		$this->createCharge($eFinancialYear, '2031-02-01', '62260000', 2200.00, $eThirdParty);
		$eOperation = $this->createCharge($eFinancialYear, '2031-03-01', '62260000', 300.00, number: 12);

		$this->assertFalse(BeneficiaryLib::getByYear(2031)['beneficiaries'][$eThirdParty['id']]['isRetained'], 'sous le seuil sans elle');

		DeclarationLib::assign(2031, new Assignment(['operation' => $eOperation, 'thirdParty' => $eThirdParty]));

		$this->assertTrue(BeneficiaryLib::getByYear(2031)['beneficiaries'][$eThirdParty['id']]['isRetained'], 'retenu avec elle');

	}

	public function testAssignRefused(): void {

		$eFinancialYear = $this->createFinancialYear(2031);
		$this->createFinancialYear(2032);

		$eThirdParty = $this->createThirdParty('Avocat');
		$this->createCharge($eFinancialYear, '2031-02-01', '62260000', 2500.00, $eThirdParty);

		$eOperationUpdatable = $this->createCharge($eFinancialYear, '2031-03-01', '62260000', 300.00);
		$eOperationValidated = $this->createCharge($eFinancialYear, '2031-04-01', '62260000', 300.00, number: 12);
		$eOperationWithThirdParty = $this->createCharge($eFinancialYear, '2031-05-01', '62260000', 300.00, $eThirdParty, number: 13);

		$this->assertRefused(fn() => DeclarationLib::assign(2031, new Assignment(['operation' => $eOperationUpdatable, 'thirdParty' => $eThirdParty])), 'Assignment::operation.updatable', 'une écriture qui se modifie se rattache');
		$this->assertRefused(fn() => DeclarationLib::assign(2031, new Assignment(['operation' => $eOperationWithThirdParty, 'thirdParty' => $eThirdParty])), 'Assignment::operation.check', 'une écriture qui a son tiers');
		$this->assertRefused(fn() => DeclarationLib::assign(2032, new Assignment(['operation' => $eOperationValidated, 'thirdParty' => $eThirdParty])), 'Assignment::operation.check', 'une écriture d\'une autre année');
		$this->assertTrue(DeclarationLib::getByYear(2032)->empty(), 'un geste refusé ne crée pas de déclaration');

		DeclarationLib::assign(2031, new Assignment(['operation' => $eOperationValidated, 'thirdParty' => $eThirdParty]));

		$this->assertRefused(fn() => DeclarationLib::assign(2031, new Assignment(['operation' => $eOperationValidated, 'thirdParty' => $eThirdParty])), 'Assignment::operation.check', 'une écriture déjà comptée');
		$this->assertEquals(1, Assignment::model()->count(), 'une seule affectation');

		DeclarationLib::declare(2031);

		$this->assertRefused(fn() => DeclarationLib::unassign(2031, $eOperationValidated), 'Declaration::status.declared', 'une déclaration déposée ne se retire pas');
		$this->assertEquals(1, Assignment::model()->count(), 'l\'affectation reste');

	}

	/** L'écriture fait foi : rattachée depuis à un tiers, c'est lui qui reçoit la somme, et une seule fois. */
	public function testOperationThirdPartyWins(): void {

		$eFinancialYear = $this->createFinancialYear(2031);

		$eThirdPartyAssigned = $this->createThirdParty('Avocat');
		$eThirdPartyOperation = $this->createThirdParty('Expert');

		$eOperation = $this->createCharge($eFinancialYear, '2031-03-01', '62260000', 300.00, number: 12);

		DeclarationLib::assign(2031, new Assignment(['operation' => $eOperation, 'thirdParty' => $eThirdPartyAssigned]));

		// Hors `OperationLib` : l'écriture validée refuse le geste, le décor pose l'état qu'une écriture rouverte laisserait
		$eOperation['thirdParty'] = $eThirdPartyOperation;
		\journal\Operation::model()->select(['thirdParty'])->update($eOperation);

		$report = BeneficiaryLib::getByYear(2031);

		$this->assertEquals(300.00, $report['beneficiaries'][$eThirdPartyOperation['id']]['total'], 'le tiers de l\'écriture');
		$this->assertFalse(array_key_exists($eThirdPartyAssigned['id'], $report['beneficiaries']), 'pas le tiers de l\'affectation');
		$this->assertEquals([], $report['assigned'], 'plus rien à montrer comme compté');

	}

	public function testUnassign(): void {

		$eFinancialYear = $this->createFinancialYear(2031);

		$eThirdParty = $this->createThirdParty('Avocat');
		$eOperation = $this->createCharge($eFinancialYear, '2031-03-01', '62260000', 300.00, number: 12);

		DeclarationLib::unassign(2031, $eOperation);

		$this->assertTrue(DeclarationLib::getByYear(2031)->empty(), 'rien à retirer ne crée pas de déclaration');

		DeclarationLib::assign(2031, new Assignment(['operation' => $eOperation, 'thirdParty' => $eThirdParty]));
		DeclarationLib::unassign(2031, $eOperation);

		$report = BeneficiaryLib::getByYear(2031);

		$this->assertEquals([$eOperation['id']], array_map(fn(array $detail) => $detail['eOperation']['id'], $report['withoutThirdParty']['operations']), 'l\'écriture revient au Contrôle');
		$this->assertEquals(0, Assignment::model()->count(), 'l\'affectation est effacée');

	}

	/** Un tiers qui n'existait que par l'affectation se supprime : l'écriture revient au Contrôle, et se recompte. */
	public function testDeletedThirdParty(): void {

		$eFinancialYear = $this->createFinancialYear(2031);

		$eThirdPartyDeleted = $this->createThirdParty('Avocat');
		$eThirdParty = $this->createThirdParty('Expert');

		$eOperation = $this->createCharge($eFinancialYear, '2031-03-01', '62260000', 300.00, number: 12);

		DeclarationLib::assign(2031, new Assignment(['operation' => $eOperation, 'thirdParty' => $eThirdPartyDeleted]));

		// acceptDelete() lit la facturation de la structure connectée, que le décor ne charge pas en entier
		$eStructure = \structure\Structure::getConnected();
		\structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($eStructure['id'])
			->get($eStructure);

		$this->assertFalse(\thirdParty\ThirdPartyLib::getById($eThirdPartyDeleted['id'])->acceptDelete(), 'un tiers compté dans une déclaration ne se supprime pas depuis sa fiche');
		$this->assertTrue(\thirdParty\ThirdPartyLib::getById($eThirdParty['id'])->acceptDelete(), 'un tiers sans écriture ni affectation se supprime');

		// Hors de la fiche, le Lib supprime le tiers sans relire acceptDelete() : la ligne restée sur l'écriture est périmée
		\thirdParty\ThirdPartyLib::delete($eThirdPartyDeleted);

		$report = BeneficiaryLib::getByYear(2031);

		$this->assertEquals([$eOperation['id']], array_map(fn(array $detail) => $detail['eOperation']['id'], $report['withoutThirdParty']['operations']), 'l\'écriture revient au Contrôle');
		$this->assertEquals([], $report['beneficiaries'], 'aucun bénéficiaire sans fiche');

		$fw = new \FailWatch();
		DeclarationLib::assign(2031, new Assignment(['operation' => $eOperation, 'thirdParty' => $eThirdParty]));
		$this->assertTrue($fw->ok(), 'la ligne périmée ne bloque pas, lu : '.json_encode($fw->get()));

		$this->assertEquals(300.00, BeneficiaryLib::getByYear(2031)['beneficiaries'][$eThirdParty['id']]['total'], 'recomptée pour le nouveau bénéficiaire');
		$this->assertEquals(1, Assignment::model()->count(), 'une seule ligne pour l\'écriture');

	}

	/** Le geste se construit par build() : un bénéficiaire vide est refusé sous son champ, un identifiant inconnu n'est pas compté. */
	public function testBuild(): void {

		$eFinancialYear = $this->createFinancialYear(2031);

		$eThirdParty = $this->createThirdParty('Avocat');
		$eOperation = $this->createCharge($eFinancialYear, '2031-03-01', '62260000', 300.00, number: 12);

		$cases = [
			'Assignment::thirdParty.check' => ['operation' => $eOperation['id'], 'thirdParty' => ''],
			'Assignment::thirdParty.unknown' => ['operation' => $eOperation['id'], 'thirdParty' => 999999],
			'Assignment::operation.unknown' => ['operation' => 999999, 'thirdParty' => $eThirdParty['id']],
		];

		foreach($cases as $fail => $input) {
			$this->assertRefused(fn() => new Assignment()->build(['operation', 'thirdParty'], $input), $fail, $fail);
		}

		$fw = new \FailWatch();

		$eAssignment = new Assignment();
		$eAssignment->build(['operation', 'thirdParty'], ['operation' => $eOperation['id'], 'thirdParty' => $eThirdParty['id']]);

		$this->assertTrue($fw->ok(), 'l\'écriture et le bénéficiaire de la structure se construisent, lu : '.json_encode($fw->get()));

		DeclarationLib::assign(2031, $eAssignment);

		$this->assertEquals(300.00, BeneficiaryLib::getByYear(2031)['beneficiaries'][$eThirdParty['id']]['total'], 'comptée pour le bénéficiaire construit');

	}

	/** Le dépôt garde les affectations, celles d'un tiers sous le seuil comprises, et la photo porte la somme comptée. */
	public function testDeclareKeepsAssignments(): void {

		$eFinancialYear = $this->createFinancialYear(2031);

		$eThirdPartyRetained = $this->createThirdParty('Avocat', complete: TRUE);
		$eThirdPartyBelow = $this->createThirdParty('Expert');

		$this->createCharge($eFinancialYear, '2031-02-01', '62260000', 2500.00, $eThirdPartyRetained);

		$eOperationRetained = $this->createCharge($eFinancialYear, '2031-03-01', '62260000', 300.00, number: 12);
		$eOperationBelow = $this->createCharge($eFinancialYear, '2031-04-01', '62260000', 100.00, number: 13);

		DeclarationLib::assign(2031, new Assignment(['operation' => $eOperationRetained, 'thirdParty' => $eThirdPartyRetained]));
		DeclarationLib::assign(2031, new Assignment(['operation' => $eOperationBelow, 'thirdParty' => $eThirdPartyBelow]));

		$fw = new \FailWatch();
		DeclarationLib::declare(2031);
		$this->assertTrue($fw->ok(), 'déclarée, lu : '.json_encode($fw->get()));

		$snapshot = DeclarationLib::getSnapshot(DeclarationLib::getByYear(2031));

		$this->assertEquals(2, Assignment::model()->count(), 'les deux affectations restent');
		$this->assertEquals([Amount::H => ['computed' => 2800.00, 'declared' => 2800.00]], $snapshot['beneficiaries'][0]['amounts'], 'la photo porte la somme comptée');
		$this->assertEquals([], BeneficiaryLib::getByYear(2031)['withoutThirdParty']['operations'], 'aucune écriture ne revient au Contrôle');

	}

	/** La clôture lit la même chose que le relevé : l'écriture comptée quitte les écritures sans tiers. */
	public function testClosingReadsTheSame(): void {

		$eFinancialYear = $this->createFinancialYear(2031);

		$eThirdParty = $this->createThirdParty('Expert');
		$this->createCharge($eFinancialYear, '2031-02-01', '62260000', 2200.00, $eThirdParty);
		$eOperation = $this->createCharge($eFinancialYear, '2031-03-01', '62260000', 300.00, number: 12);

		$before = $this->getFees($eFinancialYear)[2031];

		$this->assertEquals(1, $before['withoutThirdParty']['operations'], 'avant, l\'écriture sans tiers est signalée');
		$this->assertEquals(0, $before['retained'], 'et le bénéficiaire sous le seuil');

		DeclarationLib::assign(2031, new Assignment(['operation' => $eOperation, 'thirdParty' => $eThirdParty]));

		$after = $this->getFees($eFinancialYear)[2031];

		$this->assertEquals(NULL, $after['withoutThirdParty'], 'après, plus d\'écriture sans tiers');
		$this->assertEquals(1, $after['retained'], 'le bénéficiaire passe le seuil');
		$this->assertEquals(2500.00, $after['total'], 'avec la somme comptée');

	}

	/**
	 * À l'engagement, une charge réglée sur deux années civiles paraît sans tiers dans les deux déclarations : elle y est
	 * comptée une fois par année, chacune pour la part payée dans l'année, et retirer l'une laisse l'autre.
	 */
	public function testAccrualTwoYears(): void {

		$eFinancialYear = $this->createFinancialYear(2031, accountingType: \financialYear\FinancialYear::ACCRUAL, endDate: '2032-06-30');

		$eThirdParty = $this->createThirdParty('Architecte');

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		$eOperation = $this->createLine($eFinancialYear, $hash, '2031-09-01', '62260000', \journal\Operation::DEBIT, 2500.00, new \thirdParty\ThirdParty(), 12);
		$this->createLine($eFinancialYear, $hash, '2031-09-01', '40100000', \journal\Operation::CREDIT, 2500.00, new \thirdParty\ThirdParty(), 12, ['lettering' => 'AF']);

		foreach(['2031-10-01' => 1800.00, '2032-02-01' => 700.00] as $date => $amount) {
			$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
			$this->createLine($eFinancialYear, $hash, $date, '40100000', \journal\Operation::DEBIT, $amount, new \thirdParty\ThirdParty(), 13, ['lettering' => 'AF']);
			$this->createLine($eFinancialYear, $hash, $date, '51200000', \journal\Operation::CREDIT, $amount, new \thirdParty\ThirdParty(), 13);
		}

		$eOperation = \journal\OperationLib::getById($eOperation['id']);

		foreach([2031 => 1800.00, 2032 => 700.00] as $year => $paid) {
			$this->assertEquals([$paid], array_column(BeneficiaryLib::getByYear($year)['withoutThirdParty']['operations'], 'amount'), $year.' : sans tiers pour la part payée dans l\'année');
		}

		foreach([2031, 2032] as $year) {
			$fw = new \FailWatch();
			DeclarationLib::assign($year, new Assignment(['operation' => $eOperation, 'thirdParty' => $eThirdParty]));
			$this->assertTrue($fw->ok(), $year.' : comptée, lu : '.json_encode($fw->get()));
		}

		$this->assertEquals(2, Assignment::model()->whereOperation($eOperation)->count(), 'une ligne par déclaration');
		$this->assertEquals(1800.00, BeneficiaryLib::getByYear(2031)['beneficiaries'][$eThirdParty['id']]['total'], '2031 : la part payée en 2031');
		$this->assertEquals(700.00, BeneficiaryLib::getByYear(2032)['beneficiaries'][$eThirdParty['id']]['total'], '2032 : la part payée en 2032');

		DeclarationLib::unassign(2031, $eOperation);

		$report2031 = BeneficiaryLib::getByYear(2031);

		$this->assertEquals([1800.00], array_column($report2031['withoutThirdParty']['operations'], 'amount'), '2031 : revenue au Contrôle');
		$this->assertFalse(array_key_exists($eThirdParty['id'], $report2031['beneficiaries']), '2031 : plus de bénéficiaire');
		$this->assertEquals(700.00, BeneficiaryLib::getByYear(2032)['beneficiaries'][$eThirdParty['id']]['total'], '2032 : l\'affectation reste');

	}

	/** L'année que la fiche du tiers ouvre : celle de sa dernière écriture du relevé, ou d'une écriture comptée pour lui. */
	public function testLastYearByThirdParty(): void {

		$this->setClock('2033-06-01 10:00:00');

		$eFinancialYear2031 = $this->createFinancialYear(2031);
		$eFinancialYear2032 = $this->createFinancialYear(2032);

		$eThirdParty = $this->createThirdParty('Avocat');
		$eThirdPartyAssigned = $this->createThirdParty('Expert');
		$eThirdPartyNone = $this->createThirdParty('Client');

		$this->createCharge($eFinancialYear2031, '2031-02-01', '62260000', 500.00, $eThirdParty);
		$this->createCharge($eFinancialYear2032, '2032-02-01', '62270000', 500.00, $eThirdParty);
		$this->createCharge($eFinancialYear2032, '2032-03-01', '60100000', 500.00, $eThirdPartyNone);

		$eOperation = $this->createCharge($eFinancialYear2031, '2031-03-01', '62260000', 300.00, number: 12);
		DeclarationLib::assign(2031, new Assignment(['operation' => $eOperation, 'thirdParty' => $eThirdPartyAssigned]));

		$this->assertEquals(2032, BeneficiaryLib::getLastYearByThirdParty($eThirdParty), 'la plus récente, frais d\'actes compris');
		$this->assertEquals(2031, BeneficiaryLib::getLastYearByThirdParty($eThirdPartyAssigned), 'l\'année de l\'affectation');
		$this->assertEquals(NULL, BeneficiaryLib::getLastYearByThirdParty($eThirdPartyNone), 'aucune écriture du relevé');

	}

	private function assertRefused(\Closure $gesture, string $fail, string $label): void {

		$fw = new \FailWatch();
		$gesture();

		$this->assertTrue($fw->has($fail), $label.', lu : '.json_encode($fw->get()));

	}

	private function getFees(\financialYear\FinancialYear $eFinancialYear): array {
		return new \ReflectionMethod(\financialYear\ClosingLib::class, 'getFees')->invoke(NULL, $eFinancialYear);
	}

	/**
	 * Un exercice, de trésorerie et de l'année civile sauf demande contraire. Hors `FinancialYearLib::create()` et hors
	 * `build()` : le Lib sèmerait les trames et écrirait au journal de sécurité, et build() refuserait un exercice au-delà
	 * de l'année en cours ; le régime fiscal et la catégorie sont recopiés du dernier exercice de la structure, qui a passé
	 * build().
	 */
	private function createFinancialYear(int $year, string $accountingMode = \financialYear\FinancialYear::ACCOUNTING, string $accountingType = \financialYear\FinancialYear::CASH, ?string $endDate = NULL): \financialYear\FinancialYear {

		$eFinancialYear = new \financialYear\FinancialYear([
			'startDate' => $year.'-01-01',
			'endDate' => $endDate ?? $year.'-12-31',
			'status' => \financialYear\FinancialYear::OPEN,
			'accountingType' => $accountingType,
			'accountingMode' => $accountingMode,
			'plan' => \financialYear\FinancialYear::AGRICULTURAL,
		] + \financialYear\FinancialYearLib::getLastFinancialYear()->extracts(['taxSystem', 'legalCategory']));

		\financialYear\FinancialYear::model()->insert($eFinancialYear);

		return \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

	}

	/** `$complete` pose ce que la déclaration demande d'une personne morale, pour un bénéficiaire prêt à déposer. */
	private function createThirdParty(string $name, bool $complete = FALSE): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty(['name' => $name.' '.uniqid()] + ($complete ? [
			'type' => \thirdParty\ThirdParty::LEGAL,
			'legalStreet1' => '1 rue de la Gare',
			'legalPostcode' => '63000',
			'legalCity' => 'CLERMONT-FERRAND',
			'legalCityCode' => '63113',
		] : []));

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return \thirdParty\ThirdPartyLib::getById($eThirdParty['id']);

	}

	/**
	 * Une charge payée à sa date et sa contrepartie en banque. Hors `OperationLib::create()` et hors `build()` : le relevé
	 * ne lit que le compte, le tiers, la date, le montant et ce qui fait `acceptUpdate()`, et build() refuserait une date
	 * d'un exercice du décor qui n'est pas celui du jour, et un numéro de validation posé à la main.
	 */
	private function createCharge(\financialYear\FinancialYear $eFinancialYear, string $date, string $accountLabel, float $amount, \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty(), ?int $number = NULL): \journal\Operation {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		$eOperation = $this->createLine($eFinancialYear, $hash, $date, $accountLabel, \journal\Operation::DEBIT, $amount, $eThirdParty, $number);
		$this->createLine($eFinancialYear, $hash, $date, '51200000', \journal\Operation::CREDIT, $amount, new \thirdParty\ThirdParty(), $number);

		return \journal\OperationLib::getById($eOperation['id']);

	}

	private function createLine(\financialYear\FinancialYear $eFinancialYear, string $hash, string $date, string $accountLabel, string $type, float $amount, \thirdParty\ThirdParty $eThirdParty, ?int $number, array $values = []): \journal\Operation {

		$eOperation = new \journal\Operation($values + [
			'hash' => $hash,
			'financialYear' => $eFinancialYear,
			'accountNumber' => rtrim($accountLabel, '0'),
			'accountLabel' => $accountLabel,
			'thirdParty' => $eThirdParty->empty() ? NULL : $eThirdParty,
			'date' => $date,
			'description' => 'TEST '.$accountLabel,
			'amount' => round($amount, 2),
			'type' => $type,
			'isOpening' => FALSE,
			'number' => $number,
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		return $eOperation;

	}

}
?>
