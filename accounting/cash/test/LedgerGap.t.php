<?php
namespace cash;

/**
 * L'écart entre les cahiers et leur compte au grand livre (`LedgerGapLib`), que la page du cahier et le point
 * `cashLedger` de la clôture lisent par le même calcul (décidé le 2026-12-16).
 *
 * Sur F7 : 2026, premier exercice, ouvert, sans écriture ni cahier. Chaque cas pose ses cahiers, leurs opérations
 * validées et les écritures que leur import aurait écrites, rattachées par leur hash comme le fait l'import. Les
 * valeurs attendues sont posées à la main d'après ces mouvements. Chaque cas parcourt les quatre régimes : au livre des
 * recettes, la caisse n'a pas de compte à comparer, ni sur la page ni à la clôture.
 *
 * Lancement : dev/test package=cash file=LedgerGap
 */
class LedgerGapTest extends \preaccounting\FecFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F7;

	/** L'assujettissement mémoïsé avant que setHasVat() le change, rendu en fin de cas. */
	private ?bool $hasVatSaved = NULL;

	public function tearDown(): void {

		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

		if($this->hasVatSaved !== NULL) {
			\structure\Structure::getConnected()->conf()['hasVat'] = $this->hasVatSaved;
			$this->hasVatSaved = NULL;
		}

		parent::tearDown();

	}

	/**
	 * Un cahier seul sur le 5313, ouvert à 30 € au premier jour du premier exercice, sans à-nouveau, puis 100 € importés :
	 * 130 € au cahier, 100 € au compte. Les 30 € manquent aux à-nouveaux, que la structure saisit.
	 */
	public function testAlone(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eRegister = $this->createRegisterOn('5313', 30.00);
		$this->createImported($eRegister, '2026-03-02', Cash::CREDIT, Cash::SELL_MANUAL, 100.00, '707');

		$this->eachRegimeCompared($eRegister, function(string $label, array $comparison) use ($eRegister) {

			$this->assertEquals(['53130000', FALSE, [$eRegister['id'] => 130.00], 130.00, 100.00, 30.00], $this->line($comparison), $label.' : le cahier face à son compte');
			$this->assertEquals([[LedgerGapLib::OPENING_MISSING, 30.00]], $this->causes($comparison), $label.' : les à-nouveaux à saisir');

		});

	}

	/**
	 * Deux cahiers sur le 5312 : le premier ouvert à 50 € avec 20 € importés, le second à zéro avec 30 € importés dont
	 * l'écriture a été ramenée à 25 €. Le compte se compare à leur somme : 100 € aux cahiers, 45 € au compte, 55 €
	 * d'écart, faits du solde initial absent des à-nouveaux et de l'écriture modifiée.
	 */
	public function testShared(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eRegisterFirst = $this->createRegisterOn('5312', 50.00);
		$this->createImported($eRegisterFirst, '2026-02-10', Cash::CREDIT, Cash::SELL_MANUAL, 20.00, '707');

		$eRegisterSecond = $this->createRegisterOn('5312', 0.0);
		$this->createImported($eRegisterSecond, '2026-02-11', Cash::CREDIT, Cash::SELL_MANUAL, 30.00, '707', 25.00);

		// Un compte partagé se compare à la plus ancienne validation de ses cahiers : les deux sont validés au même jour
		$this->validateUntil($eRegisterFirst, '2026-02-28');
		$this->validateUntil($eRegisterSecond, '2026-02-28');

		$this->eachRegimeCompared($eRegisterSecond, function(string $label, array $comparison) use ($eRegisterFirst, $eRegisterSecond) {

			$this->assertEquals(['53120000', TRUE, [$eRegisterFirst['id'] => 70.00, $eRegisterSecond['id'] => 30.00], 100.00, 45.00, 55.00], $this->line($comparison), $label.' : le compte face à la somme de ses cahiers');
			$this->assertEquals([[LedgerGapLib::OPENING_MISSING, 50.00], [LedgerGapLib::CHANGED, 5.00]], $this->causes($comparison), $label.' : deux causes, la plus grosse en tête');

		});

	}

	/**
	 * Une opération validée qui attend son import ne compte pas : 40 € importés et 10 € validés non importés sur le 5314,
	 * ouvert à zéro. 40 € au cahier, 40 € au compte, aucun écart ; les 10 € restent à part.
	 */
	public function testPendingNotCounted(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eRegister = $this->createRegisterOn('5314', 0.0);
		$this->createImported($eRegister, '2026-05-04', Cash::CREDIT, Cash::SELL_MANUAL, 40.00, '707');
		$this->createCashValidated($eRegister, '2026-05-05', Cash::CREDIT, Cash::SELL_MANUAL, 10.00);

		$this->eachRegimeCompared($eRegister, function(string $label, array $comparison) {

			$this->assertEquals(['53140000', FALSE, [array_key_first($comparison['registers']) => 40.00], 40.00, 40.00, 0.0], $this->line($comparison), $label.' : sans écart');
			$this->assertEquals(10.00, $comparison['pending'], $label.' : l\'opération en attente laissée à part');
			$this->assertFalse(LedgerGapLib::isGap($comparison), $label.' : la page ne signale rien');

		});

	}

	/**
	 * Le premier jour après un exercice clos dans Ouvretaferme : le cahier du 5315 commence le 01/01/2026 avec 30 €, et
	 * les à-nouveaux n'ont rien. Ils reprennent le bilan de 2025 et ne bougent pas (PCG art. 112-2) : la cause est relevée,
	 * sans geste qui l'écrive encore.
	 */
	public function testOpeningAfterClosing(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createFinancialYearBefore(\financialYear\FinancialYear::ACCOUNTING);
		$this->closeFinancialYearBefore();

		$eRegister = $this->createRegisterOn('5315', 30.00);

		$this->eachRegimeCompared($eRegister, function(string $label, array $comparison) {

			$this->assertEquals(30.00, $comparison['gap'], $label.' : 30 € d\'écart');

			$causes = LedgerGapLib::getCauses($comparison, $this->getFinancialYear());

			$this->assertEquals([[LedgerGapLib::OPENING_CLOSED, 30.00]], $this->causes($comparison), $label.' : les espèces du premier jour');
			$this->assertEquals(['2026-01-01', '2025-01-01'], [$causes[0]['date'], $causes[0]['eFinancialYear']['startDate']], $label.' : le jour et l\'exercice clos');

		});

	}

	/**
	 * Après 2025 clos, deux cahiers sur le 5316 : le premier ouvert en 2025 à 190,22 €, que les à-nouveaux portent sur le
	 * 5319, qu'aucun cahier ne tient ; le second a reçu 62,60 € le 22/12/2025, validés et jamais importés. Le compte n'a
	 * pas d'à-nouveau : 252,82 € d'écart, faits de ces deux causes.
	 */
	public function testOpeningOtherAccountAndOmitted(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createFinancialYearBefore(\financialYear\FinancialYear::ACCOUNTING);

		$this->createRegisterOn('5316', 190.22, '2025-01-01');
		$eRegisterCheck = $this->createRegisterOn('5316', 0.0, '2025-01-01');
		$this->createCashValidated($eRegisterCheck, '2025-12-22', Cash::CREDIT, Cash::SELL_MANUAL, 62.60);

		$this->closeFinancialYearBefore();
		$this->openAccount('5319', 'Caisse du décor');
		$this->createOpening('5319', 190.22);

		// Deux autres comptes de caisse qui ne peuvent pas expliquer l'écart : l'un le dépasse, l'autre va dans l'autre sens
		$this->openAccount('5320', 'Grande caisse du décor');
		$this->createOpening('5320', 500.00);
		$this->openAccount('5321', 'Caisse créditrice du décor');
		$this->createOpening('5321', -20.00);

		$this->eachRegimeCompared($eRegisterCheck, function(string $label, array $comparison) {

			$this->assertEquals([252.82, 0.0], [$comparison['register'], $comparison['journal']], $label.' : les deux cahiers face au compte vide');

			$causes = LedgerGapLib::getCauses($comparison, $this->getFinancialYear());

			$this->assertEquals([[LedgerGapLib::OPENING_OTHER_ACCOUNT, 190.22], [LedgerGapLib::OPENING_OMITTED, 62.60]], $this->causes($comparison), $label.' : l\'autre compte débiteur, puis les opérations omises, sans les comptes qui dépassent l\'écart ou vont dans l\'autre sens');
			$this->assertEquals('53190000', $causes[0]['accountLabel'], $label.' : le compte qu\'aucun cahier ne tient');
			$this->assertEquals(['2025-12-22', '2025-12-22'], [$causes[1]['first'], $causes[1]['last']], $label.' : le jour des opérations omises');

		});

	}

	/**
	 * Les à-nouveaux d'un premier exercice qui ne tombent pas sur le cahier : 30 € au cahier du 5317, 50 € d'à-nouveau.
	 */
	public function testOpeningDifferent(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eRegister = $this->createRegisterOn('5317', 30.00);
		$this->createOpening('5317', 50.00);

		$this->eachRegimeCompared($eRegister, function(string $label, array $comparison) {

			$this->assertEquals([LedgerGapLib::OPENING_DIFFERENT, -20.00], $this->causes($comparison)[0], $label.' : 20 € de moins au cahier');

		});

	}

	/** Une correction du solde initial datée en cours d'exercice n'est jamais importée : 98 € au cahier du 5318. */
	public function testInitialInPeriod(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eRegister = $this->createRegisterOn('5318', 0.0);
		$this->createCashValidated($eRegister, '2026-11-01', Cash::CREDIT, Cash::INITIAL_CORRECTION, 98.00);

		$this->eachRegimeCompared($eRegister, function(string $label, array $comparison) use ($eRegister) {

			$causes = LedgerGapLib::getCauses($comparison, $this->getFinancialYear());

			$this->assertEquals([[LedgerGapLib::INITIAL, 98.00]], $this->causes($comparison), $label.' : le solde initial de l\'exercice');
			$this->assertTrue($causes[0]['eRegister']->is($eRegister), $label.' : le cahier à corriger');

		});

	}

	/**
	 * Les écritures du compte : une opération importée dont l'écriture a disparu (30 €), une autre dont l'écriture est
	 * passée sur un autre compte de caisse (12 €), une écriture saisie à la main (7 €) et une écriture rapprochée d'une
	 * opération bancaire (5 €), sur le 5311 d'un cahier ouvert à zéro.
	 */
	public function testJournalCauses(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eRegister = $this->createRegisterOn('5311', 0.0);

		$hashDeleted = $this->createImported($eRegister, '2026-03-02', Cash::CREDIT, Cash::SELL_MANUAL, 30.00, '707');
		$hashElsewhere = $this->createImported($eRegister, '2026-03-03', Cash::CREDIT, Cash::SELL_MANUAL, 12.00, '707');

		// Sans OperationLib : le cas pose l'état qu'une suppression à la main ou une modification du compte aurait laissé
		\journal\Operation::model()->whereHash($hashDeleted)->delete();
		$this->openAccount('5310', 'Autre caisse du décor');
		\journal\Operation::model()->whereHash($hashElsewhere)->whereAccountLabel('53110000')->update(['accountNumber' => '5310', 'accountLabel' => '53100000']);

		$this->createEntry('5311', '2026-02-01', \journal\Operation::DEBIT, 7.00, NULL);
		$eOperationBank = $this->createEntry('5311', '2026-02-02', \journal\Operation::DEBIT, 5.00, NULL);

		// Sans OperationCashflowLib : le cas ne lit que l'existence du rapprochement, pas l'opération bancaire
		$eOperationCashflow = new \journal\OperationCashflow([
			'operation' => $eOperationBank,
			'cashflow' => new \bank\Cashflow(['id' => 999999]),
			'hash' => $eOperationBank['hash'],
		]);
		\journal\OperationCashflow::model()->insert($eOperationCashflow);

		$this->eachRegimeCompared($eRegister, function(string $label, array $comparison) {

			$this->assertEquals([42.00, 12.00, 30.00], [$comparison['register'], $comparison['journal'], $comparison['gap']], $label.' : 42 € au cahier, 12 € au compte');

			$this->assertEquals([
				[LedgerGapLib::DELETED, 30.00],
				[LedgerGapLib::ELSEWHERE, 12.00],
				[LedgerGapLib::MANUAL, -7.00],
				[LedgerGapLib::BANK, -5.00],
			], $this->causes($comparison), $label.' : chaque écriture à sa cause');

		});

	}

	/**
	 * Une écriture du compte venue d'une opération du cahier datée hors de la période : l'opération du 30/12/2025, dans un
	 * 2025 au livre des recettes, écrite le 01/01/2026. Le cahier la compte à l'ouverture, le compte dans l'exercice.
	 */
	public function testOutside(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createFinancialYearBefore(\financialYear\FinancialYear::CASH_RECEIPTS);

		$eRegister = $this->createRegisterOn('5319', 0.0, '2025-01-01');
		$eCash = $this->createCashValidated($eRegister, '2025-12-30', Cash::CREDIT, Cash::SELL_MANUAL, 15.00);
		$this->closeFinancialYearBefore();

		$eOperation = $this->createEntry('5319', '2026-01-01', \journal\Operation::DEBIT, 15.00, NULL);
		CashLib::setImported($eCash, $eOperation['hash']);

		$this->eachRegimeCompared($eRegister, function(string $label, array $comparison) {

			$this->assertEquals(0.0, $comparison['gap'], $label.' : les deux côtés comptent les 15 €');
			$this->assertEquals([[LedgerGapLib::OPENING_MISSING, 15.00], [LedgerGapLib::OUTSIDE, -15.00]], $this->causes($comparison), $label.' : l\'ouverture et l\'écriture hors période se compensent');

		});

	}

	/**
	 * L'écriture de correction du premier jour après un exercice clos : 30 € au cahier du 5315 que les à-nouveaux n'ont
	 * pas. Datée du 01/01/2026, survenue le 31/12/2025, elle passe sur le compte du cahier par son seul hash de
	 * correction, que la saisie ordinaire n'a pas, et l'écart tombe à zéro. Supprimée, l'écart revient.
	 */
	public function testCorrectionClosed(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createFinancialYearBefore(\financialYear\FinancialYear::ACCOUNTING);
		$this->closeFinancialYearBefore();

		$eRegister = $this->createRegisterOn('5315', 30.00);

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$correction = LedgerGapLib::getCorrection($eRegister, LedgerGapLib::OPENING_CLOSED, NULL);

		if($this->assertDecorPresent($correction !== NULL, 'la cause a son écriture') === FALSE) {
			return;
		}

		$this->assertEquals(['2026-01-01', '2025-12-31', '53150000'], [$correction['date'], $correction['occurredAt'], $correction['accountLabel']], 'le premier jour ouvert, et la fin de l\'exercice clos pour survenance');
		$this->assertEquals([LedgerGapLib::ORIGIN_SALE, LedgerGapLib::ORIGIN_CONTRIBUTION, LedgerGapLib::ORIGIN_OTHER], $correction['origins'], 'une vente, un apport ou une autre origine');
		$this->assertEquals(new Cash()->getPrivateAccount($this->getFinancialYear()), $correction['contributionClass'], 'l\'apport au compte de l\'exploitant ou de l\'associé, selon la forme de l\'exercice');

		// Le compte du cahier ne s'ouvre à la saisie que pour le hash de correction
		$this->assertEquals(['Operation::accountLabel.register'], $this->buildOnRegisterAccount('53150000', \journal\JournalSetting::HASH_LETTER_WRITE), 'la saisie ordinaire refusée');
		$this->assertEquals([], $this->buildOnRegisterAccount('53150000', \journal\JournalSetting::HASH_LETTER_CASH_LEDGER), 'la correction acceptée');

		$hash = $this->createCorrection($correction, LedgerGapLib::ORIGIN_CONTRIBUTION);

		$cOperation = \journal\OperationLib::getByHash($hash);

		$this->assertEquals(2, $cOperation->count(), 'deux lignes, un seul groupe');

		foreach($cOperation as $eOperation) {
			$this->assertEquals(['2026-01-01', '2025-12-31', NULL], [$eOperation['date'], $eOperation['occurredAt'], $eOperation['number']], 'datée du premier jour ouvert, survenue en 2025, née non validée');
		}

		$this->eachRegimeCompared($eRegister, function(string $label, array $comparison) {

			$this->assertEquals([30.00, 30.00, 0.0], [$comparison['register'], $comparison['journal'], $comparison['gap']], $label.' : la correction compte avec les à-nouveaux');
			$this->assertEquals([], $this->causes($comparison), $label.' : plus de cause');

		});

		\journal\OperationLib::deleteByHash($hash);

		$this->eachRegimeCompared($eRegister, function(string $label, array $comparison) {

			$this->assertEquals([[LedgerGapLib::OPENING_CLOSED, 30.00]], $this->causes($comparison), $label.' : l\'écart revient avec la suppression du groupe');

		});

	}

	/**
	 * Les deux causes du compte que deux cahiers tiennent sur le 5316 : 190,22 € d'à-nouveaux sur le 5319 passés sur le
	 * 5316, puis 62,60 € de chèques omis apportés par l'exploitant, au 22/12/2025. L'écart tombe à zéro, et le 5319 ne
	 * se propose plus.
	 */
	public function testCorrectionOtherAccountAndOmitted(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createFinancialYearBefore(\financialYear\FinancialYear::ACCOUNTING);

		$this->createRegisterOn('5316', 190.22, '2025-01-01');
		$eRegisterCheck = $this->createRegisterOn('5316', 0.0, '2025-01-01');
		$this->createCashValidated($eRegisterCheck, '2025-12-22', Cash::CREDIT, Cash::SELL_MANUAL, 62.60);

		$this->closeFinancialYearBefore();
		$this->openAccount('5319', 'Caisse du décor');
		$this->createOpening('5319', 190.22);

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$correctionOther = LedgerGapLib::getCorrection($eRegisterCheck, LedgerGapLib::OPENING_OTHER_ACCOUNT, '53190000');
		$correctionOmitted = LedgerGapLib::getCorrection($eRegisterCheck, LedgerGapLib::OPENING_OMITTED, NULL);

		if($this->assertDecorPresent($correctionOther !== NULL and $correctionOmitted !== NULL, 'les deux causes ont leur écriture') === FALSE) {
			return;
		}

		$this->assertEquals([NULL, []], [$correctionOther['occurredAt'], $correctionOther['origins']], 'un virement entre comptes de caisse, sans origine ni survenance');
		$this->assertEquals('2025-12-22', $correctionOmitted['occurredAt'], 'le jour des chèques omis');
		$this->assertEquals(['2025-12-22', '2025-12-22', ['2025-12']], [$correctionOmitted['omittedFrom'], $correctionOmitted['omittedTo'], $correctionOmitted['omittedMonths']], 'les jours et le mois des chèques omis, qui nomment la déclaration');
		$this->assertEquals([NULL, []], [$correctionOther['omittedFrom'], $correctionOther['omittedMonths']], 'un virement entre comptes de caisse, sans vente omise');

		// La note nomme la déclaration des chèques omis selon la fréquence de l'exercice des ventes, et laisse la période
		// à compléter sans réglages de TVA
		$notes = [];

		foreach([
			\financialYear\FinancialYear::MONTHLY => \vat\Declaration::CA3,
			\financialYear\FinancialYear::QUARTERLY => \vat\Declaration::CA3,
			\financialYear\FinancialYear::ANNUALLY => \vat\Declaration::CA12A,
			'none' => NULL,
		] as $frequency => $cerfa) {

			$correction = $correctionOmitted;
			$correction['eFinancialYearPrevious'] = clone $correction['eFinancialYearPrevious'];
			$correction['eFinancialYearPrevious']['vatFrequency'] = $frequency;
			$correction['vatCerfaSale'] = $cerfa;

			$notes[$frequency] = $this->getCorrectionNote($correction);

		}

		$this->assertTrue(str_contains($notes[\financialYear\FinancialYear::MONTHLY], 'le 22/12/2025 et omises de la déclaration de décembre 2025.'), 'déclaration mensuelle');
		$this->assertTrue(str_contains($notes[\financialYear\FinancialYear::QUARTERLY], 'omises de la déclaration du 4e trimestre 2025.'), 'déclaration trimestrielle');
		$this->assertTrue(str_contains($notes[\financialYear\FinancialYear::ANNUALLY], 'omises de la CA12A de 2025.'), 'déclaration annuelle');
		$this->assertTrue(str_contains($notes['none'], 'Elles relèvent de la déclaration de TVA de …, qui les a omises.'), 'période à compléter');
		$this->assertTrue(str_contains($notes['none'], 'base hors taxe de … €, au taux de … %, soit … € de TVA'), 'calcul à compléter');

		$this->createCorrection($correctionOther, NULL);
		$this->createCorrection($correctionOmitted, LedgerGapLib::ORIGIN_CONTRIBUTION);

		$this->eachRegimeCompared($eRegisterCheck, function(string $label, array $comparison) {

			$this->assertEquals([252.82, 252.82, 0.0], [$comparison['register'], $comparison['journal'], $comparison['gap']], $label.' : les deux corrections comptent avec les à-nouveaux');
			$this->assertEquals([], $this->causes($comparison), $label.' : plus de cause, ni le 5319 ramené à zéro');

		});

	}

	/**
	 * Une ligne de l'écriture de correction sur le compte d'un autre cahier actif est refusée : le hash de correction
	 * ouvrirait ce compte aussi.
	 */
	public function testCorrectionOtherRegisterRefused(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createFinancialYearBefore(\financialYear\FinancialYear::ACCOUNTING);
		$this->closeFinancialYearBefore();

		$eRegister = $this->createRegisterOn('5315', 30.00);
		$this->createRegisterOn('5318', 0.0);

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$correction = LedgerGapLib::getCorrection($eRegister, LedgerGapLib::OPENING_CLOSED, NULL);

		if($this->assertDecorPresent($correction !== NULL, 'la cause a son écriture') === FALSE) {
			return;
		}

		$input = $this->getCorrectionInput($correction, LedgerGapLib::ORIGIN_CONTRIBUTION);
		$input['accountLabel'][1] = '53180000';
		$input['accountNumber'][1] = $this->openAccount('5318', 'Caisse du décor')['class'];

		$this->assertEquals(['Operation::cashLedger.register'], $this->createCorrectionRefused($correction, $input), 'une ligne sur le compte d\'un autre cahier');

	}

	/**
	 * La vente omise de 30 € à 5,5 % d'une structure redevable : sa TVA de 1,56 € reste hors des ventes et de la taxe de
	 * la période, et la déclaration la préremplit sur la ligne des insuffisances (`vat\VatLib::getCashLedgerSaleTax()`).
	 */
	public function testCorrectionSaleVatAccrual(): void {
		$this->correctionSaleVat(\financialYear\FinancialYear::ACCRUAL);
	}

	public function testCorrectionSaleVatCash(): void {
		$this->correctionSaleVat(\financialYear\FinancialYear::CASH);
	}

	/** La vente omise, ses bases et sa TVA, dans la tenue `$accountingType` des deux exercices. */
	private function correctionSaleVat(string $accountingType): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createFinancialYearBefore(\financialYear\FinancialYear::ACCOUNTING, $accountingType);
		$this->closeFinancialYearBefore();

		$eRegister = $this->createRegisterOn('5315', 30.00);

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType($accountingType);
		$this->setHasVat(TRUE);

		$this->assertEquals($accountingType, $this->getFinancialYear()['accountingType'], $accountingType.' : la tenue de l\'exercice de la correction');

		$correction = LedgerGapLib::getCorrection($eRegister, LedgerGapLib::OPENING_CLOSED, NULL);

		if($this->assertDecorPresent($correction !== NULL and $correction['hasVatSale'] and $correction['hasVat'], 'une vente omise d\'une structure redevable') === FALSE) {
			return;
		}

		$search = new \Search(['minDate' => $correction['date'], 'maxDate' => $correction['date'], 'financialYear' => new \financialYear\FinancialYear()]);

		$turnoverBefore = \vat\VatLib::getTurnoverOperations($search)->getArrayCopy();
		$taxesBefore = \vat\VatLib::getForCheck($this->getStructureAccounting(), $search)['taxes'];

		$input = $this->getCorrectionInput($correction, LedgerGapLib::ORIGIN_SALE);
		$input['amount'][1] = '28.44';
		$input['vatValue'][1] = '1.56';
		$input['vatRate'][1] = '5.5';
		$input['vatRule'][1] = \journal\Operation::VAT_STD_COLLECTED;

		$this->setAdminOnline();

		$result = \journal\OperationCreateLib::create($this->getStructureAccounting(), LedgerGapLib::prepareCorrection($correction, $input), NULL, \journal\JournalSetting::HASH_LETTER_CASH_LEDGER, $correction['occurredAt'], [$correction['accountLabel'] => $correction['amount']]);

		$this->assertEquals(3, \journal\OperationLib::getByHash($result['cOperation']->first()['hash'])->count(), 'le 53, le 778 et sa TVA');
		$this->assertEquals($turnoverBefore, \vat\VatLib::getTurnoverOperations($search)->getArrayCopy(), 'les ventes de la période ne bougent pas');
		$this->assertEquals($taxesBefore, \vat\VatLib::getForCheck($this->getStructureAccounting(), $search)['taxes'], 'la taxe de la période non plus');
		$this->assertEquals(1.56, \vat\VatLib::getCashLedgerSaleTax($search, 2), 'la TVA de la vente omise, pour la ligne des insuffisances');

	}

	/**
	 * Un exercice au plan du secteur non lucratif ne propose pas d'apport, même sous une forme qui en porte un ailleurs :
	 * une association déclarée 9220, puis une association enregistrée par erreur en SARL. Le même exercice au plan
	 * agricole propose l'apport de l'associé.
	 */
	public function testCorrectionAssociationPlanWithoutContribution(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createFinancialYearBefore(\financialYear\FinancialYear::ACCOUNTING);
		$this->closeFinancialYearBefore();

		$eRegister = $this->createRegisterOn('5315', 30.00);

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$origins = [];

		foreach([
			'association 9220' => [\financialYear\FinancialYear::ASSOCIATION, 9220],
			'association en SARL' => [\financialYear\FinancialYear::ASSOCIATION, \structure\StructureSetting::CATEGORIE_JURIDIQUE_SARL],
			'SARL agricole' => [\financialYear\FinancialYear::AGRICULTURAL, \structure\StructureSetting::CATEGORIE_JURIDIQUE_SARL],
		] as $label => [$plan, $legalCategory]) {

			\financialYear\FinancialYear::model()
				->whereId($this->getFinancialYear()['id'])
				->update(['plan' => $plan, 'legalCategory' => $legalCategory]);

			\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

			$correction = LedgerGapLib::getCorrection($eRegister, LedgerGapLib::OPENING_CLOSED, NULL);

			if($this->assertDecorPresent($correction !== NULL, $label.' : la cause a son écriture') === FALSE) {
				return;
			}

			$origins[$label] = [$correction['origins'], $correction['contributionClass']];

		}

		$this->assertEquals([LedgerGapLib::ORIGIN_SALE, LedgerGapLib::ORIGIN_OTHER], $origins['association 9220'][0], 'association 9220 : ni 108 ni 455');
		$this->assertEquals([[LedgerGapLib::ORIGIN_SALE, LedgerGapLib::ORIGIN_OTHER], NULL], $origins['association en SARL'], 'association en SARL : le plan l\'emporte sur la forme');
		$this->assertEquals([[LedgerGapLib::ORIGIN_SALE, LedgerGapLib::ORIGIN_CONTRIBUTION, LedgerGapLib::ORIGIN_OTHER], \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS], $origins['SARL agricole'], 'SARL agricole : l\'apport de l\'associé');

	}

	/** Le montant sur le compte du cahier est celui de la cause, ni plus ni moins. */
	public function testCorrectionAmountRefused(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createFinancialYearBefore(\financialYear\FinancialYear::ACCOUNTING);
		$this->closeFinancialYearBefore();

		$eRegister = $this->createRegisterOn('5315', 30.00);

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$correction = LedgerGapLib::getCorrection($eRegister, LedgerGapLib::OPENING_CLOSED, NULL);

		if($this->assertDecorPresent($correction !== NULL, 'la cause a son écriture') === FALSE) {
			return;
		}

		$input = $this->getCorrectionInput($correction, LedgerGapLib::ORIGIN_CONTRIBUTION);
		$input['amount'] = array_fill_keys(array_keys($input['amount']), '60.00');
		$input['amountIncludingVAT'] = $input['amount'];

		$this->assertEquals(['Operation::cashLedger.amount'], $this->createCorrectionRefused($correction, $input), '60 € au lieu de 30');

	}

	/**
	 * La date de la correction suit les écritures validées : une écriture validée au 10/03/2026 la pousse au 11/03/2026,
	 * et la survenance reste la fin de l'exercice clos.
	 */
	public function testCorrectionDateAfterValidated(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createFinancialYearBefore(\financialYear\FinancialYear::ACCOUNTING);
		$this->closeFinancialYearBefore();

		$eRegister = $this->createRegisterOn('5315', 30.00);

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eOperation = $this->createEntry('512', '2026-03-10', \journal\Operation::DEBIT, 10.00, NULL);

		// Sans la validation du livre-journal, qui numérote tout l'exercice jusqu'à la date : le cas ne lit que la
		// date de la dernière écriture numérotée
		\journal\Operation::model()->whereHash($eOperation['hash'])->update(['number' => 1]);

		$this->assertEquals('2026-03-11', LedgerGapLib::getCorrectionDate($this->getFinancialYear()), 'le lendemain de la dernière écriture validée');

		$correction = LedgerGapLib::getCorrection($eRegister, LedgerGapLib::OPENING_CLOSED, NULL);

		if($this->assertDecorPresent($correction !== NULL, 'la cause a son écriture') === FALSE) {
			return;
		}

		$this->assertEquals(['2026-03-11', '2025-12-31'], [$correction['date'], $correction['occurredAt']], 'la date ouverte et la survenance');

	}

	/**
	 * La modification en place de l'écriture de correction garde son hash, qui ouvre le compte des cahiers : elle ne
	 * change pas ce que le groupe y porte. Un libellé changé passe, 500 € au lieu de 30 sont refusés, et une ligne
	 * déplacée sur le compte d'un autre cahier actif aussi.
	 */
	public function testCorrectionUpdate(): void {

		$hash = $this->createCorrectionClosedOn5315();

		if($hash === NULL) {
			return;
		}

		$input = $this->getUpdateInput($hash);
		$input['description'] = array_fill_keys(array_keys($input['description']), 'Ventes en espèces du 31/12/2025');

		$this->assertTrue($this->updateCorrection($input) === [], 'le libellé change');
		$this->assertTrue(\journal\OperationLib::isCashLedgerHash(\journal\OperationLib::getByHash($hash)->first()['hash']), 'le groupe garde son hash');

		$input = $this->getUpdateInput($hash);
		$input['amount'] = array_fill_keys(array_keys($input['amount']), 500.00);

		$this->assertEquals(['Operation::cashLedger.amount'], $this->updateCorrection($input), '500 € sur le compte du cahier');

	}

	public function testCorrectionUpdateOtherRegister(): void {

		$hash = $this->createCorrectionClosedOn5315();

		if($hash === NULL) {
			return;
		}

		$this->createRegisterOn('5318', 0.0);

		$input = $this->getUpdateInput($hash);
		$index = array_search(\journal\Operation::CREDIT, $input['type'], TRUE);
		$input['accountNumber'][$index] = $this->openAccount('5318', 'Caisse du décor')['class'];
		$input['accountLabel'][$index] = '53180000';

		$this->assertEquals(['Operation::cashLedger.register'], $this->updateCorrection($input), 'la contrepartie sur le compte d\'un autre cahier');

	}

	/** Le décor de `testCorrectionClosed()` et sa correction en apport. NULL sans le décor. */
	private function createCorrectionClosedOn5315(): ?string {

		if($this->requireFinancialYear() === FALSE) {
			return NULL;
		}

		$this->createFinancialYearBefore(\financialYear\FinancialYear::ACCOUNTING);
		$this->closeFinancialYearBefore();

		$eRegister = $this->createRegisterOn('5315', 30.00);

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$correction = LedgerGapLib::getCorrection($eRegister, LedgerGapLib::OPENING_CLOSED, NULL);

		if($this->assertDecorPresent($correction !== NULL, 'la cause a son écriture') === FALSE) {
			return NULL;
		}

		return $this->createCorrection($correction, LedgerGapLib::ORIGIN_CONTRIBUTION);

	}

	/** L'entrée que le formulaire de modification poste pour le groupe `$hash`, tel qu'il est (`journal/operation:doUpdate`). */
	private function getUpdateInput(string $hash): array {

		$cOperation = \journal\OperationLib::getByHash($hash);

		$input = [
			'hash' => $hash,
			'financialYear' => $cOperation->first()['financialYear']['id'],
			'journalCode' => $cOperation->first()['journalCode']['id'],
		];

		foreach(array_values($cOperation->getArrayCopy()) as $index => $eOperation) {

			$input['id'][$index] = $eOperation['id'];
			$input['date'][$index] = $eOperation['date'];
			$input['accountNumber'][$index] = $eOperation['accountNumber'];
			$input['accountLabel'][$index] = $eOperation['accountLabel'];
			$input['description'][$index] = $eOperation['description'];
			$input['document'][$index] = '';
			$input['thirdParty'][$index] = '';
			$input['type'][$index] = $eOperation['type'];
			$input['amount'][$index] = (float)$eOperation['amount'];
			$input['vatRate'][$index] = 0.0;
			$input['vatValue'][$index] = 0.0;

		}

		return $input;

	}

	/**
	 * Les refus de l'enregistrement de la correction, joué comme `OperationCreateLib::create()` le passe à
	 * `prepareOperations()`. Ses écritures restent dans la transaction du cas, qui s'arrête là : `create()` annulerait
	 * avec elle celle du cas.
	 */
	private function createCorrectionRefused(array $correction, array $input): array {

		$this->setAdminOnline();

		$fw = new \FailWatch();

		try {
			\journal\OperationLib::prepareOperations(
				$this->getStructureAccounting(),
				LedgerGapLib::prepareCorrection($correction, $input),
				hashLetter: \journal\JournalSetting::HASH_LETTER_CASH_LEDGER,
				manualFrom: \journal\CashReceiptsBookLib::FROM_JOURNAL,
				cashLedgerAmounts: [$correction['accountLabel'] => $correction['amount']]
			);
		} catch(\FailAction) {
		}

		return array_column($fw->get(), 1);

	}

	/**
	 * Les refus de la modification, jouée comme `journal/operation:doUpdate`. Ses écritures restent dans la transaction du
	 * cas, qui s'arrête là.
	 */
	private function updateCorrection(array $input): array {

		$this->setAdminOnline();

		$fw = new \FailWatch();

		try {
			\journal\OperationLib::prepareOperations($this->getStructureAccounting(), $input, 'update', manualFrom: \journal\CashReceiptsBookLib::FROM_JOURNAL);
		} catch(\FailAction) {
		}

		return array_column($fw->get(), 1);

	}

	/** L'entrée que le formulaire poste pour l'écriture de correction préremplie (`LedgerGapLib::getCorrectionOperations()`). */
	private function getCorrectionInput(array $correction, ?string $origin): array {

		$input = [
			'financialYear' => $correction['eFinancialYear']['id'],
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
		];

		foreach(LedgerGapLib::getCorrectionOperations($correction, $origin)->getArrayCopy() as $index => $eOperation) {

			// Le compte que la structure choisit quand l'écriture le laisse vide : l'associé d'une société qui en a plusieurs
			if($eOperation['account']->empty()) {
				$eOperation['account'] = $this->openAccount('758', 'Produits divers du décor');
				$eOperation['accountLabel'] = \account\AccountLabelLib::pad('758');
			}

			$input['date'][$index] = $correction['date'];
			$input['accountNumber'][$index] = $eOperation['account']['class'];
			$input['accountLabel'][$index] = $eOperation['accountLabel'];
			$input['description'][$index] = 'Correction du décor';
			$input['type'][$index] = $eOperation['type'];
			$input['amount'][$index] = (string)$eOperation['amount'];
			$input['amountIncludingVAT'][$index] = (string)$eOperation['amount'];
			$input['vatValue'][$index] = '0';
			$input['vatRate'][$index] = '0';
			$input['document'][$index] = '';
			$input['thirdParty'][$index] = '';
			$input['paymentDate'][$index] = '';
			$input['paymentMethod'][$index] = '';

		}

		return $input;

	}

	/** Enregistre l'écriture de correction comme l'action du formulaire (`journal/operation:doCreate`). Rend son hash. */
	private function createCorrection(array $correction, ?string $origin): string {

		$this->setAdminOnline();

		$input = LedgerGapLib::prepareCorrection($correction, $this->getCorrectionInput($correction, $origin));

		$result = \journal\OperationCreateLib::create($this->getStructureAccounting(), $input, NULL, \journal\JournalSetting::HASH_LETTER_CASH_LEDGER, $correction['occurredAt'], [$correction['accountLabel'] => $correction['amount']]);

		$hash = $result['cOperation']->first()['hash'];

		$this->assertTrue(\journal\OperationLib::isCashLedgerHash($hash), 'le hash de correction');

		return $hash;

	}

	/**
	 * Les refus de la saisie d'une ligne sur `$accountLabel` sous un hash de la lettre `$hashLetter`, construite comme
	 * `OperationLib::prepareOperations()` construit chaque ligne, sans date pour ne pas en faire un report à nouveau.
	 */
	private function buildOnRegisterAccount(string $accountLabel, string $hashLetter): array {

		$eOperation = new \journal\Operation([
			'financialYear' => $this->getFinancialYear(),
			'hash' => \journal\OperationLib::generateHash($hashLetter),
		]);

		$fw = new \FailWatch();

		$eOperation->build(['accountLabel'], ['accountLabel' => $accountLabel], new \PropertyList(origin: 'entry'));

		return array_column($fw->get(), 1);

	}

	/**
	 * Les quatre régimes, la comptabilité complète à l'engagement puis en trésorerie. Au livre des recettes, ni la page ni
	 * la clôture ne comparent. En comptabilité complète, la page et la clôture rendent la même comparaison, et les causes
	 * font l'écart.
	 */
	private function eachRegimeCompared(Register $eRegister, \Closure $scenario): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eRegister, $scenario) {

			$this->setHasVat($hasVat);
			$this->setRegime($accountingMode);

			$accountingTypes = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING) ?
				[\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH] :
				[\financialYear\FinancialYear::CASH];

			foreach($accountingTypes as $accountingType) {
				$this->setAccountingType($accountingType);
				$this->compareInRegime($eRegister, $scenario, $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA'), $accountingMode);
			}

		});

	}

	/** Une comparaison dans le régime que le cas vient de poser, puis le scénario. */
	private function compareInRegime(Register $eRegister, \Closure $scenario, string $label, string $accountingMode): void {

		$comparison = LedgerGapLib::getByRegister(RegisterLib::getById($eRegister['id']));
		$checks = $this->getChecks();

		// Au livre des recettes, la page compare dans l'exercice suivant de F7, tenu en comptabilité complète
		if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
			$this->assertTrue($comparison === NULL or $comparison['date'] > $this->getFinancialYear()['endDate'], $label.' : pas de comparaison sur la page dans un exercice au livre des recettes');
			$this->assertFalse(isset($checks['cashLedger']), $label.' : pas de point de clôture au livre des recettes');
			return;
		}

		if($this->assertDecorPresent($comparison !== NULL, $label.' : le compte du cahier se compare') === FALSE) {
			return;
		}

		$closing = array_values(array_filter(
			\financialYear\ClosingLib::getChecksData($this->getStructureAccounting(), $this->getFinancialYear())['cashLedgerAccounts'],
			fn(array $account) => $account['accountLabel'] === $comparison['accountLabel']
		));

		$this->assertEquals([$this->line($comparison)], array_map(fn(array $account) => $this->line($account), $closing), $label.' : la clôture rend la comparaison de la page');
		$this->assertEquals(LedgerGapLib::isGap($comparison), $checks['cashLedger']['accounts'] !== [], $label.' : la clôture signale l\'écart que la page signale');

		$this->assertEquals($comparison['gap'], round(array_sum(array_column(LedgerGapLib::getCauses($comparison, $this->getFinancialYear()), 'amount')), 2), $label.' : les causes font l\'écart');

		$scenario($label, $comparison);

	}

	private function line(array $comparison): array {

		return [
			$comparison['accountLabel'],
			$comparison['isShared'],
			$comparison['registers'],
			$comparison['register'],
			$comparison['journal'],
			$comparison['gap'],
		];

	}

	private function causes(array $comparison): array {
		return array_map(fn(array $cause) => [$cause['type'], $cause['amount']], LedgerGapLib::getCauses($comparison, $this->getFinancialYear()));
	}

	private function getChecks(): array {

		$eFinancialYear = $this->getFinancialYear();
		$eStructure = $this->getStructureAccounting();

		$checks = [];

		foreach(\financialYear\ClosingLib::getChecks($eStructure, $eFinancialYear, \financialYear\ClosingLib::getChecksData($eStructure, $eFinancialYear)) as $check) {
			$checks[$check['key']] = $check;
		}

		return $checks;

	}

	/**
	 * L'exercice 2025 qui précède celui de F7, ouvert le temps que le cas y écrive.
	 *
	 * Sans build(), qui refuserait un exercice ouvert avant un exercice qui existe déjà : le cas veut un passé.
	 */
	private function createFinancialYearBefore(string $accountingMode, string $accountingType = \financialYear\FinancialYear::CASH): void {

		\financialYear\FinancialYearLib::create(new \financialYear\FinancialYear([
			'startDate' => '2025-01-01',
			'endDate' => '2025-12-31',
			'status' => \financialYear\FinancialYear::OPEN,
			'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
			'plan' => \financialYear\FinancialYear::AGRICULTURAL,
			'accountingMode' => $accountingMode,
			'accountingType' => $accountingType,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
		]));

		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

	}

	/**
	 * Clôt l'exercice 2025 une fois ses opérations posées.
	 *
	 * Sans ClosingLib, qui écrirait la clôture entière : le cas ne regarde que le statut et la date de clôture, qui font
	 * ensemble un exercice clos (`FinancialYear::isClosed()`).
	 */
	private function closeFinancialYearBefore(): void {

		\financialYear\FinancialYear::model()
			->whereStartDate('2025-01-01')
			->update(['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => '2026-03-31']);

		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

	}

	/** L'à-nouveau débiteur du compte `$accountNumber` au premier jour de l'exercice de F7. */
	private function createOpening(string $accountNumber, float $amount): void {

		$eFinancialYear = $this->getFinancialYear();

		$eOperation = new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'date' => $eFinancialYear['startDate'],
			'accountNumber' => $accountNumber,
			'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
			'journalCode' => \journal\JournalCodeLib::getByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => 'À-nouveau du décor',
			'type' => \journal\Operation::DEBIT,
			'amount' => $amount,
			'isOpening' => TRUE,
		]);

		// Sans build() : un à-nouveau ne se saisit pas, l'ouverture de l'exercice ou la reprise d'un FEC l'écrit
		$eOperation['occurredAt'] = $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

	/**
	 * Une ligne du compte `$accountNumber` dans l'exercice de F7, avec sa contrepartie au 707, sous le hash `$hash` ou un
	 * hash neuf. Rend la ligne du compte.
	 */
	private function createEntry(string $accountNumber, string $date, string $type, float $amount, ?string $hash): \journal\Operation {

		$hash ??= \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach([[$accountNumber, $type], ['707', ($type === \journal\Operation::DEBIT) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT]] as [$class, $typeOperation]) {

			$this->openAccount($class, 'Compte '.$class.' du décor');

			\journal\OperationLib::createFromValues([
				'financialYear' => $this->getFinancialYear()['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'thirdParty' => NULL,
				'date' => $date,
				'paymentDate' => NULL,
				'description' => 'Écriture du décor',
				'document' => 'TEST-'.$class,
				'amount' => $amount,
				'type' => $typeOperation,
				'vatRate' => 0,
			]);

		}

		return \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereHash($hash)
			->whereAccountLabel(\account\AccountLabelLib::pad($accountNumber))
			->get();

	}

	/** Un cahier tenu sur le compte de caisse `$accountNumber`, ouvert à `$date` par son solde initial. */
	private function createRegisterOn(string $accountNumber, float $initial, string $date = '2026-01-01'): Register {

		$eRegister = new Register([
			'paymentMethod' => $this->getMethod(),
			'hasAccounts' => TRUE,
			'accountNumber' => $accountNumber,
			'bankAccountNumber' => self::ACCOUNT_REGISTER_BANK,
		]);

		$this->setAdminOnline();

		// Sans build(), qui contrôlerait que le compte est libre et de la classe du mode : le cas pose deux cahiers sur
		// un même compte, comme une structure qui les y a paramétrés
		RegisterLib::create($eRegister);

		CashLib::create(new Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => Cash::CREDIT,
			'source' => Cash::INITIAL,
			'amountIncludingVat' => $initial,
		]));

		return RegisterLib::getById($eRegister['id']);

	}

	private function createCashValidated(Register $eRegister, string $date, string $type, string $source, float $amount): Cash {

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => $type,
			'source' => $source,
			'amountIncludingVat' => $amount,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
			'description' => 'Ligne du décor ('.$source.')',
		]);

		// Une correction du solde initial se donne par le solde initial réel, que le cahier tire de `expected`
		if($source === Cash::INITIAL_CORRECTION) {
			$eCash['expected'] = round(CashLib::getInitialAmount($eRegister) + $amount, 2);
		}

		// Sans build(), qui borne le compte à la source : le cas ne lit que le montant de la ligne
		CashLib::create($eCash);
		CashLib::validateUntilDate($eRegister, $date);

		return $eCash;

	}

	/**
	 * Une opération validée du cahier et l'écriture que son import aurait passée sur le compte du cahier et sur
	 * `$counterpart`, rattachées par le hash que l'import pose sur la ligne (`CashLib::setImported()`). `$amountJournal`
	 * est le montant de l'écriture quand elle a été modifiée après l'import. Rend le hash.
	 */
	private function createImported(Register $eRegister, string $date, string $type, string $source, float $amount, string $counterpart, ?float $amountJournal = NULL): string {

		$eCash = $this->createCashValidated($eRegister, $date, $type, $source, $amount);

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		[$typeRegister, $typeOther] = match($type) {
			Cash::CREDIT => [\journal\Operation::DEBIT, \journal\Operation::CREDIT],
			Cash::DEBIT => [\journal\Operation::CREDIT, \journal\Operation::DEBIT],
		};

		foreach([[$eRegister['accountNumber'], $typeRegister], [$counterpart, $typeOther]] as [$class, $typeOperation]) {

			$this->openAccount($class, 'Compte '.$class.' du décor');

			\journal\OperationLib::createFromValues([
				'financialYear' => \financialYear\FinancialYearLib::getFinancialYearForDate($date, \financialYear\FinancialYearLib::getAll())['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'thirdParty' => NULL,
				'date' => $date,
				'paymentDate' => NULL,
				'description' => 'Import du décor',
				'document' => 'TEST-'.$class,
				'amount' => $amountJournal ?? $amount,
				'type' => $typeOperation,
				'vatRate' => 0,
			]);

		}

		CashLib::setImported($eCash, $hash);

		return $hash;

	}

	/**
	 * La date de validation du cahier, comme la pose sa validation (`RegisterLib::close()`).
	 *
	 * Sans RegisterLib::close(), qui contrôlerait aussi l'import et le brouillard : le cas ne lit que la date.
	 */
	private function validateUntil(Register $eRegister, string $date): void {
		Register::model()->whereId($eRegister['id'])->update(['closedAt' => $date]);
	}

	private function setHasVat(bool $hasVat): void {

		$this->hasVatSaved ??= \structure\Structure::getConnected()->conf()['hasVat'];

		// Sans build() : il n'y vérifierait que la présence de la valeur, que le test pose toujours
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

	}

	/** Le texte de note que l'écran de correction propose pour une vente omise (`LedgerGapUi::getCorrectionVat()`). */
	private function getCorrectionNote(array $correction): string {

		$method = new \ReflectionMethod(\cash\LedgerGapUi::class, 'getCorrectionVat');
		$lines = $method->invoke(new \cash\LedgerGapUi(), $correction, fn(float $amount) => \util\TextUi::money($amount));

		return html_entity_decode(strip_tags($lines[1]['text']));

	}

}
?>
