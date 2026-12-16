<?php
namespace account;

/**
 * Un compte livré par le plan s'aligne sur sa ligne du plan générique corrigée, sans toucher à ce
 * qu'une écriture désigne.
 *
 * Une écriture porte le numéro de son compte (`journalOperation.accountNumber`), pas son id : un
 * compte employé, dans n'importe quel exercice de la structure, garde donc son numéro et son statut,
 * et ne prend que le libellé. Un compte que rien n'emploie prend les trois, et garde son id.
 *
 * Corrections de référence : celles de `migration/2026-10-20-comptabilite-libelles-plans.md`, lues
 * dans le PCG consolidé au 1er janvier 2026 le 20/10/2026.
 *
 * Lancement : dev/test package=account file=AccountGenericSynchronize
 */
class AccountGenericSynchronizeTest extends AccountingTest {

	public function tearDown(): void {

		AccountLib::emptyCache($this->eStructure, $this->financialYearByYear('2026'));

		parent::tearDown();

	}

	/** Le 6268 que le PCG ne connaît pas devient 6278, sur la même ligne. */
	public function testAnUnusedAccountTakesItsNewNumber(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		// Sans AccountLib::delete() : un compte du plan ne se supprime pas par le produit, et le décor
		// reproduit le plan général, qui n'a pas de 6278 à côté de son 6268
		Account::model()
			->whereFinancialYear($eFinancialYear)
			->whereClass('6278')
			->delete();

		$eAccount = $this->createPlanAccount('6268', 'Autres frais et commissions sur prestations de services');

		$properties = AccountLib::synchronizeWithGeneric($eAccount, $this->getGeneric('6278', 'Autres frais et commissions sur prestations de services', Account::ACTIVE));

		$this->assertEquals(['class'], $properties, 'seul le numéro diffère');

		$eAccountWritten = $this->read($eAccount);

		$this->assertEquals('6278', $eAccountWritten['class'], 'le compte porte le numéro du PCG');
		$this->assertEquals(Account::ACTIVE, $eAccountWritten['status'], 'et reste actif');

	}

	/** Un numéro que le plan de l'exercice porte déjà ne se reprend pas : le plan n'en porte qu'un par exercice. */
	public function testANumberAlreadyInThePlanIsNotTaken(): void {

		$eAccount = $this->createPlanAccount('6268', 'Autres frais et commissions sur prestations de services');

		$this->assertEquals([], AccountLib::synchronizeWithGeneric($eAccount, $this->getGeneric('6278', 'Autres frais et commissions sur prestations de services', Account::ACTIVE)), 'le 6278 du plan agricole est déjà là');
		$this->assertEquals('6268', $this->read($eAccount)['class'], 'le compte garde son numéro');

	}

	/** Le 6355, en double du 6352, se désactive quand rien ne l'emploie. */
	public function testAnUnusedAccountIsDisabled(): void {

		$eAccount = $this->getPlanAccount('6355');

		$properties = AccountLib::synchronizeWithGeneric($eAccount, $this->getGeneric('6355', 'Taxes sur le chiffre d’affaires non récupérables', Account::INACTIVE));

		$this->assertEquals(['status'], $properties, 'seul le statut diffère');
		$this->assertEquals(Account::INACTIVE, $this->read($eAccount)['status'], 'le compte est désactivé');

	}

	/** Le 6351 employé prend le libellé du PCG, et rien d'autre ne bouge. */
	public function testAUsedAccountOnlyTakesItsLabel(): void {

		$eAccount = $this->getPlanAccount('6351');

		$this->createOperationOn('2026', '6351');

		// Un numéro et un statut cibles différents des siens, pour voir qu'aucun des deux ne passe
		$properties = AccountLib::synchronizeWithGeneric($eAccount, $this->getGeneric('63519', 'Impôts directs (sauf impôts sur les bénéfices)', Account::INACTIVE));

		$this->assertEquals(['description'], $properties, 'le numéro et le statut d\'un compte employé ne bougent pas');

		$eAccountWritten = $this->read($eAccount);

		$this->assertEquals('Impôts directs (sauf impôts sur les bénéfices)', $eAccountWritten['description'], 'le libellé est celui du PCG');
		$this->assertEquals('6351', $eAccountWritten['class'], 'le numéro reste celui des écritures');
		$this->assertEquals(Account::ACTIVE, $eAccountWritten['status'], 'le compte reste actif');

	}

	/**
	 * Une écriture d'un exercice clos emploie le compte autant qu'une écriture de l'exercice ouvert.
	 *
	 * Le compte de l'exercice suivant porte le même numéro : le désactiver le retirerait des sélecteurs
	 * de saisie pendant que le passé l'emploie encore.
	 */
	public function testAnEntryOfAClosedExerciceKeepsTheAccountActive(): void {

		$eAccount = $this->getPlanAccount('6355');

		$this->createOperationOn('2025', '6355');

		$this->assertEquals([], AccountLib::synchronizeWithGeneric($eAccount, $this->getGeneric('6355', 'Taxes sur le chiffre d’affaires non récupérables', Account::INACTIVE)), 'rien à écrire');
		$this->assertEquals(Account::ACTIVE, $this->read($eAccount)['status'], 'le compte reste actif');

	}

	/** Rejouée, la synchronisation ne trouve plus rien à écrire. */
	public function testASecondSynchronizationWritesNothing(): void {

		$eAccount = $this->getPlanAccount('6351');
		$eGenericAccount = $this->getGeneric('6351', 'Impôts directs (sauf impôts sur les bénéfices)', Account::ACTIVE);

		$this->assertEquals(['description'], AccountLib::synchronizeWithGeneric($eAccount, $eGenericAccount), 'la première passe corrige le libellé');
		$this->assertEquals([], AccountLib::synchronizeWithGeneric($this->read($eAccount), $eGenericAccount), 'la seconde ne trouve rien');

	}

	private function getGeneric(string $class, string $description, string $status): \company\GenericAccount {

		return new \company\GenericAccount([
			'class' => $class,
			'description' => $description,
			'status' => $status,
		]);

	}

	/**
	 * Le compte du plan de la structure de référence, remis tel que le plan l'a livré : la reprise de
	 * `migration/2026-10-20-comptabilite-libelles-plans.md` a pu passer sur la base de dev.
	 */
	private function getPlanAccount(string $class): Account {

		$delivered = [
			'6351' => ['description' => 'Taxe professionnelle', 'status' => Account::ACTIVE],
			'6355' => ['description' => 'Taxes sur le chiffre d’affaires non récupérables', 'status' => Account::ACTIVE],
		][$class];

		$eAccount = Account::model()
			->select(Account::getSelection())
			->whereFinancialYear($this->financialYearByYear('2026'))
			->whereClass($class)
			->whereCustom(FALSE)
			->get();

		if($eAccount->empty()) {
			throw new \Exception('Le plan de l\'exercice 2026 de la structure de référence #'.static::STRUCTURE.' ne porte pas le '.$class);
		}

		// Sans AccountLib::update() : il ne laisse modifier ni le libellé ni le statut d'un compte du plan,
		// et c'est l'état livré par le plan que le décor reproduit
		Account::model()->update($eAccount, $delivered);

		return $this->read($eAccount);

	}

	private function createPlanAccount(string $class, string $description): Account {

		$eAccount = new Account([
			'financialYear' => $this->financialYearByYear('2026'),
			'class' => $class,
			'description' => $description,
			'custom' => FALSE,
			'visible' => TRUE,
			'status' => Account::ACTIVE,
			// SPECIAL(user) ne se peuple pas hors session web
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		AccountLib::create($eAccount);

		return $this->read($eAccount);

	}

	private function read(Account $eAccount): Account {

		return Account::model()
			->select(Account::getSelection())
			->whereId($eAccount['id'])
			->get();

	}

	private function createOperationOn(string $year, string $accountNumber): void {

		$eOperation = new \journal\Operation([
			'financialYear' => $this->financialYearByYear($year),
			'date' => $year.'-08-07',
			'accountNumber' => $accountNumber,
			'accountLabel' => AccountLabelLib::pad($accountNumber),
			'journalCode' => \journal\JournalCodeLib::getByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => 'Écriture de test',
			'type' => \journal\Operation::DEBIT,
			'amount' => 10.00,
		]);

		// Sans build() : il refuse une écriture dans un exercice clos, et c'est l'écriture d'un exercice
		// clos que le décor reproduit, passée avant la clôture
		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		// `AccountLib::getUsed()` mémoïse par structure : l'écriture ne s'y voit pas sans purge
		AccountLib::emptyCache($this->eStructure, $this->financialYearByYear('2026'));

	}

}
?>
