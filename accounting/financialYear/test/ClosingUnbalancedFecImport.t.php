<?php
namespace financialYear;

/**
 * Un groupe d'écritures repris d'un FEC et déséquilibré ne bloque pas la clôture : la règle du
 * 2026-11-22 ne demande que l'équilibre de l'ensemble importé, que le point de la balance juge sur
 * l'exercice entier. Le point des groupes déséquilibrés compte ces écritures à part, reste conforme
 * quand elles sont seules, et garde son lien vers le livre-journal filtré.
 *
 * Un groupe se reconnaît comme importé par sa lettre ou par la colonne `import` de ses lignes. La
 * colonne suit les lignes quand un rattachement renomme le groupe en `a`, puis une dissociation en `w`.
 *
 * Sur F7, exercice 2026, qui ne porte aucune écriture : les comptes attendus sont ceux du décor.
 *
 * Lancement : dev/test package=financialYear file=ClosingUnbalancedFecImport
 */
class ClosingUnbalancedFecImportTest extends \bank\BankFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F7;

	private const ACCOUNT_CHARGE = '627';
	private const ACCOUNT_SUPPLIER = '401';

	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		// createdBy est un SPECIAL(user) : l'import du décor et l'archive de la clôture datent leur geste de
		// l'utilisateur connecté
		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->setAdminOnline();

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	/** Deux groupes importés qui se compensent, dont un d'à-nouveau, ne bloquent pas. */
	public function testFecImportGroupsDoNotBlock(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->createGroup(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT, [[self::ACCOUNT_CHARGE, 100.0], [self::ACCOUNT_SUPPLIER, -98.0]]);
		$this->createGroup(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT, [[self::ACCOUNT_CHARGE, -2.0]], isOpening: TRUE);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $this->getLabel($accountingMode, $hasVat);
			$checks = $this->getChecks($accountingMode, $hasVat);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertFalse(isset($checks['unbalancedOperations']), $label.'pas de point au livre des recettes');
				return;
			}

			$this->assertEquals(
				[ClosingLib::STATUS_OK, 0, 0, 2, TRUE],
				$this->getState($checks['unbalancedOperations']),
				$label.'les deux groupes importés sont comptés à part, le point reste conforme et garde son lien'
			);

			$this->assertEquals(ClosingLib::STATUS_OK, $checks['balance']['status'], $label.'la balance de l\'exercice est équilibrée');

		});

		$this->assertEquals(2, \journal\OperationLib::countUnbalanced($this->getFinancialYear()), 'le compte des groupes déséquilibrés du livre-journal les garde tous deux');

	}

	/** Une saisie déséquilibrée bloque, même quand des écritures importées le sont aussi. */
	public function testWriteGroupBlocks(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->createGroup(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT, [[self::ACCOUNT_CHARGE, 100.0], [self::ACCOUNT_SUPPLIER, -98.0]]);
		$this->createGroup(\journal\JournalSetting::HASH_LETTER_WRITE, [[self::ACCOUNT_CHARGE, -2.0]]);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				return;
			}

			$this->assertEquals(
				[ClosingLib::STATUS_BLOCKING, 1, 1, 1, TRUE],
				$this->getState($this->getChecks($accountingMode, $hasVat)['unbalancedOperations']),
				$this->getLabel($accountingMode, $hasVat).'la saisie bloque, le groupe importé reste compté à part'
			);

		});

		$this->assertEquals(2, \journal\OperationLib::countUnbalanced($this->getFinancialYear()), 'le livre-journal compte les deux groupes');

	}

	/**
	 * Rattaché en trésorerie, un groupe importé prend la lettre `a`, puis `w` à la dissociation : la colonne
	 * `import` de ses lignes le garde hors du blocage.
	 */
	public function testAttachedFecImportGroupStaysOut(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->requalifyAsCash();

		$operationId = $this->createAttachableGroup($this->createFecImport());

		$this->attachThenDissociate($operationId, function(string $step) {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($step) {

				if($accountingMode === FinancialYear::CASH_RECEIPTS) {
					return;
				}

				$this->assertEquals(
					ClosingLib::STATUS_OK,
					$this->getChecks($accountingMode, $hasVat)['unbalancedOperations']['status'],
					$this->getLabel($accountingMode, $hasVat).$step.', le groupe importé ne bloque pas'
				);

			});

		});

	}

	/**
	 * Rattachés au même mouvement, un groupe importé et une saisie, tous deux déséquilibrés, deviennent un
	 * seul groupe `a`. Il ne bloque pas le point des groupes, une ligne importée suffisant (choix du
	 * 2026-11-22) : la saisie déséquilibrée fait bloquer la clôture par la balance de l'exercice, sauf si
	 * un autre déséquilibre de l'exercice la compense. Le décor équilibre l'ensemble importé avec la
	 * banque (100,00 au débit, 40,00 de banque et 60,00 de FEC au crédit), pour que seule la saisie
	 * déséquilibre la balance.
	 */
	public function testAttachedTogetherWithAWriteGroupBlocksByTheBalance(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->requalifyAsCash();

		$eImport = $this->createFecImport();
		$operationIdImported = $this->createAttachableGroup($eImport);
		$this->createGroup(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT, [[self::ACCOUNT_SUPPLIER, -60.0]], eImport: $eImport);

		$hashWrite = $this->createGroup(\journal\JournalSetting::HASH_LETTER_WRITE, [[self::ACCOUNT_CHARGE, -30.0]]);
		$operationIdWrite = \journal\Operation::model()
			->select('id')
			->whereHash($hashWrite)
			->get()['id'];

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -40.0, 'Rattachement commun du décor');

		\bank\CashflowLib::attach($eCashflow, \journal\OperationLib::getOperationsForAttach([$operationIdImported, $operationIdWrite]), new \thirdParty\ThirdParty());

		$hash = \journal\OperationLib::getById($operationIdImported)['hash'];

		$this->assertTrue(str_ends_with($hash, \journal\JournalSetting::HASH_LETTER_ATTACH), 'rattaché, le groupe prend la lettre a');
		$this->assertEquals($hash, \journal\OperationLib::getById($operationIdWrite)['hash'], 'la saisie est fondue dans le même groupe');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				return;
			}

			$label = $this->getLabel($accountingMode, $hasVat);
			$checks = $this->getChecks($accountingMode, $hasVat);

			$this->assertEquals(
				[ClosingLib::STATUS_OK, 0, 0, 2, TRUE],
				$this->getState($checks['unbalancedOperations']),
				$label.'le groupe commun porte une ligne importée et ne bloque pas le point des groupes, pas plus que le second groupe importé'
			);

			$this->assertEquals(ClosingLib::STATUS_BLOCKING, $checks['balance']['status'], $label.'la saisie déséquilibrée bloque par la balance');

		});

	}

	/**
	 * Trou déclaré du lot L1-4a : un groupe importé avant la colonne `import` (MigrateLib::do322 ne la
	 * remplit pas pour le passé) n'a que sa lettre pour le dire. Rattaché, il la perd, et il redevient
	 * bloquant. Le remplir après coup demanderait de rattacher chaque ligne à son import par l'exercice,
	 * ce qui est ambigu dès que deux imports partagent un exercice, et ne retrouverait pas les groupes
	 * déjà renommés.
	 */
	public function testAttachedGroupImportedBeforeTheColumnBlocks(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->requalifyAsCash();

		$operationId = $this->createAttachableGroup(new Import());

		$this->attachThenDissociate($operationId, function(string $step) {

			$this->assertEquals(
				ClosingLib::STATUS_BLOCKING,
				$this->getChecks(FinancialYear::ACCOUNTING, TRUE)['unbalancedOperations']['status'],
				$step.', le groupe sans colonne import bloque'
			);

		});

	}

	/** La clôture va au bout sur un exercice dont seuls des groupes importés sont déséquilibrés. */
	public function testClosingGoesThrough(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->createGroup(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT, [[self::ACCOUNT_CHARGE, 100.0], [self::ACCOUNT_SUPPLIER, -98.0]]);
		$this->createGroup(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT, [[self::ACCOUNT_SUPPLIER, -2.0]]);

		$eFinancialYear = FinancialYearLib::getById($this->getFinancialYear()['id']);

		$this->assertTrue(ClosingLib::closeFinancialYear($this->eStructure, $eFinancialYear), 'la clôture passe');
		$this->assertTrue(FinancialYearLib::getById($eFinancialYear['id'])->isClosed(), 'l\'exercice est clôturé');

	}

	/**
	 * Une clôture partie d'un exercice qu'une autre clôture a validé pendant son attente : l'élément lu ouvert, la base le
	 * porte clos. Elle refuse sans rien écrire, ni dotation ni numéro, au lieu de clore une seconde fois.
	 */
	public function testClosingAYearClosedMeanwhileIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->createGroup(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT, [[self::ACCOUNT_CHARGE, 100.0], [self::ACCOUNT_SUPPLIER, -100.0]]);

		$eFinancialYear = FinancialYearLib::getById($this->getFinancialYear()['id']);

		// Sans `build()` ni la clôture : la clôture concurrente n'a laissé, pour ce cas, que son statut validé
		FinancialYear::model()->whereId($eFinancialYear['id'])->update(['status' => FinancialYear::CLOSE]);

		$this->assertFalse($eFinancialYear->isClosed(), 'contrôle du décor, l\'élément est lu ouvert');
		$this->assertFalse(ClosingLib::closeFinancialYear($this->eStructure, $eFinancialYear), 'la clôture est refusée');
		$this->assertEquals(0, \journal\Operation::model()->whereFinancialYear($eFinancialYear)->whereNumber('!=', NULL)->count(), 'aucune écriture n\'est numérotée');

	}

	/** Le groupe à rattacher : une charge de 100,00 sans contrepartie, que le mouvement de 40,00 ne solde pas. */
	private function createAttachableGroup(Import $eImport): int {

		$hash = $this->createGroup(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT, [[self::ACCOUNT_CHARGE, 100.0]], eImport: $eImport);

		return \journal\Operation::model()
			->select('id')
			->whereHash($hash)
			->get()['id'];

	}

	/** Rattache l'écriture à un mouvement de banque, puis l'en dissocie, et juge le point après chaque geste. */
	private function attachThenDissociate(int $operationId, \Closure $assert): void {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -40.0, 'Rattachement du décor');

		\bank\CashflowLib::attach($eCashflow, \journal\OperationLib::getOperationsForAttach([$operationId]), new \thirdParty\ThirdParty());

		$this->assertTrue(str_ends_with(\journal\OperationLib::getById($operationId)['hash'], \journal\JournalSetting::HASH_LETTER_ATTACH), 'rattaché, le groupe prend la lettre a');
		$assert('rattaché');

		\journal\OperationLib::unlinkCashflow(\bank\CashflowLib::getById($eCashflow['id']), 'dissociate');

		$this->assertTrue(str_ends_with(\journal\OperationLib::getById($operationId)['hash'], \journal\JournalSetting::HASH_LETTER_WRITE), 'dissocié, le groupe prend la lettre w');
		$assert('dissocié');

	}

	private function createFecImport(): Import {

		// Sans build() : le point ne lit de l'import que sa présence sur les lignes, et le formulaire ne crée
		// un import que depuis un fichier FEC, que ce cas n'a pas besoin de lire.
		$eImport = new Import([
			'financialYear' => $this->getFinancialYear(),
			'filename' => 'FEC du décor',
			'status' => Import::DONE,
			'content' => '',
		]);

		Import::model()->insert($eImport);

		return $eImport;

	}

	/**
	 * Un groupe d'écritures au journal des achats, daté du jour, une ligne par compte et montant (débit
	 * positif, crédit négatif).
	 */
	private function createGroup(string $letter, array $lines, bool $isOpening = FALSE, Import $eImport = new Import()): string {

		$hash = \journal\OperationLib::generateHash($letter);
		$cOperation = new \Collection();

		foreach($lines as [$account, $amount]) {

			$cOperation->append(new \journal\Operation([
				'financialYear' => $this->getFinancialYear(),
				'hash' => $hash,
				'journalCode' => $this->getJournalCode(-1.0),
				'accountNumber' => $account,
				'accountLabel' => \account\AccountLabelLib::pad($account),
				'thirdParty' => new \thirdParty\ThirdParty(),
				'date' => \Clock::date(),
				'paymentDate' => NULL,
				'description' => 'Écriture du décor',
				'document' => 'FEC-'.uniqid(),
				'amount' => abs($amount),
				'type' => ($amount > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
				'vatRate' => 0.0,
				'isOpening' => $isOpening,
				'import' => $eImport,
			]));

		}

		// Sans build() : la saisie refuse un groupe déséquilibré, et c'est ce groupe que le cas éprouve.
		\journal\OperationLib::createCollection($cOperation);

		return $hash;

	}

	/** [statut, poids, compte bloquant en lignes, compte des groupes importés, présence du lien] */
	private function getState(array $check): array {

		return [$check['status'], $check['weight'], $check['count'], $check['countFecImport'], $check['url'] !== NULL];

	}

	private function getChecks(string $accountingMode, bool $hasVat): array {

		$eFinancialYear = clone FinancialYearLib::getById($this->getFinancialYear()['id']);
		$eFinancialYear['accountingMode'] = $accountingMode;
		$eFinancialYear['hasVat'] = $hasVat;

		$data = ClosingLib::getChecksData($this->eStructure, $eFinancialYear);

		$checks = [];

		foreach(ClosingLib::getChecks($this->eStructure, $eFinancialYear, $data) as $check) {
			$checks[$check['key']] = $check;
		}

		return $checks;

	}

	private function getLabel(string $accountingMode, bool $hasVat): string {

		return $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';

	}

	/** L'exercice du jour, sans écriture, et ce que le rattachement lit : les comptes de banque et de charge, le journal des achats. */
	private function requireDecor(): bool {

		return (
			$this->requireAccount(\account\AccountSetting::BANK_ACCOUNT_CLASS) and
			$this->requireAccount(self::ACCOUNT_CHARGE) and
			$this->assertTrue($this->getJournalCode(-1.0)->notEmpty(), 'la structure '.static::STRUCTURE.' porte le journal des achats') and
			$this->assertEquals(0, \journal\OperationLib::countByFinancialYear($this->getFinancialYear()), 'l\'exercice du décor ne porte aucune écriture')
		);

	}

}
?>
