<?php
namespace account;

/**
 * Un numéro de compte n'est unique que dans son exercice.
 *
 * Une structure a créé 70111 et 70112 sur son exercice 2026 le 07/10/2026, pendant que 2025 était
 * encore ouvert : la recopie de `AccountLib::create()` ne descend que vers les exercices suivants, et
 * l'import des ventes de 2025 manquait de ces comptes. Les créer sur 2025 lui répondait « Cet numéro
 * de compte existe déjà », parce que le contrôle de doublon ne bornait sa recherche par l'exercice
 * qu'à la modification. Une fois le contrôle borné, la recopie vers 2026 aurait levé sur la clé unique
 * (financialYear, class) : elle saute désormais les exercices qui portent déjà le numéro.
 *
 * Depuis le 08/11/2026, la recopie descend aussi vers les exercices antérieurs encore ouverts, jamais
 * vers un exercice clos.
 *
 * Décor : F1, exercices 2025 clos et 2026 ouvert ; deux cas rouvrent 2025 dans leur transaction.
 *
 * Lancement : dev/test package=account file=AccountFinancialYearDuplicate
 */
class AccountFinancialYearDuplicateTest extends AccountingTest {

	const CLASS_TEST = '70119';

	public function testSameClassOnAnEarlierFinancialYearIsAccepted(): void {

		// Le compte est créé sur 2026 tant que 2025 est clos, qui ne reçoit donc pas la recopie. Puis 2025 se rouvre
		// comme dans testCreateCopiesToAnEarlierOpenFinancialYear() : un exercice clos ne reçoit plus de compte
		// (`Account::financialYear.closed`), et seul le contrôle de doublon est éprouvé ici
		$this->createAccount($this->financialYearByYear('2026'));

		\financialYear\FinancialYear::model()->update($this->financialYearByYear('2025'), ['status' => \financialYear\FinancialYear::OPEN, 'closeDate' => NULL]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$fw = $this->build($this->financialYearByYear('2025'));
		$this->assertFalse($fw->has('Account::class.duplicate'), 'le numéro d\'un autre exercice n\'est pas un doublon, lu : '.json_encode($fw->get()));

		$fw = $this->build($this->financialYearByYear('2026'));
		$this->assertTrue($fw->has('Account::class.duplicate'), 'le numéro du même exercice reste un doublon');

	}

	public function testCreateOnAnEarlierFinancialYearSkipsTheYearsThatHaveIt(): void {

		$this->createAccount($this->financialYearByYear('2026'));
		$this->createAccount($this->financialYearByYear('2025'));

		$financialYearIds = Account::model()
			->whereClass(self::CLASS_TEST)
			->getColumn('financialYear')
			->getIds();

		$this->assertTrue(in_array($this->financialYearByYear('2025')['id'], $financialYearIds), 'le compte existe sur 2025');
		$this->assertEquals(array_unique($financialYearIds), $financialYearIds, 'une ligne par exercice, sans seconde ligne sur 2026 ni après');

	}

	/**
	 * Une autre structure a créé 70113 sur son exercice 2026 le 02/11/2026, pendant que 2025 était encore
	 * ouvert : la facture de décembre 2025 qui le demandait ne pouvait plus s'importer, sans qu'aucun
	 * compte ne s'affiche à paramétrer.
	 */
	public function testCreateCopiesToAnEarlierOpenFinancialYear(): void {

		$eFinancialYear2025 = $this->financialYearByYear('2025');

		// L'exercice 2025 du décor est clos : le rouvrir sans passer par le Lib, qui le rouvrirait avec ses
		// écritures, est tout ce que ce cas demande pour éprouver la recopie
		\financialYear\FinancialYear::model()->update($eFinancialYear2025, ['status' => \financialYear\FinancialYear::OPEN, 'closeDate' => NULL]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->createAccount($this->financialYearByYear('2026'));

		$this->assertTrue(in_array($eFinancialYear2025['id'], $this->getFinancialYearIds()), 'le compte créé sur 2026 existe aussi sur 2025, encore ouvert');

	}

	public function testCreateDoesNotCopyToAnEarlierClosedFinancialYear(): void {

		$this->createAccount($this->financialYearByYear('2026'));

		$this->assertFalse(in_array($this->financialYearByYear('2025')['id'], $this->getFinancialYearIds()), 'un exercice clos ne reçoit pas le compte');

	}

	private function getFinancialYearIds(): array {

		return Account::model()
			->whereClass(self::CLASS_TEST)
			->getColumn('financialYear')
			->getIds();

	}

	private function build(\financialYear\FinancialYear $eFinancialYear): \FailWatch {

		$fw = new \FailWatch();

		$eAccount = new Account();
		$eAccount->build(['financialYear', 'class', 'description'], [
			'financialYear' => $eFinancialYear['id'],
			'class' => self::CLASS_TEST,
			'description' => 'Compte de test',
		]);

		return $fw;

	}

	private function createAccount(\financialYear\FinancialYear $eFinancialYear): void {

		// build() est écarté : ce cas éprouve la recopie de create(), le contrôle de doublon a son propre test ci-dessus
		AccountLib::create(new Account([
			'financialYear' => $eFinancialYear,
			'class' => self::CLASS_TEST,
			'description' => 'Compte de test',
			'visible' => TRUE,
			'status' => Account::ACTIVE,
			// SPECIAL(user) ne se peuple pas hors session web
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]));

	}

}
?>
