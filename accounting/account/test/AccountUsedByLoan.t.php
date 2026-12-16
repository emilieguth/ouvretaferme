<?php
namespace account;

/**
 * Le compte qu'un emprunt nomme ne se supprime plus (lot 2 du prévisionnel, bout 7, CL-25), comme celui d'un compte
 * bancaire ou d'un cahier de caisse. Un compte vit par exercice et se recopie sur les suivants : supprimer la ligne
 * d'un exercice laisserait le numéro ailleurs, et détacher l'emprunt perdrait un rattachement qui vaut encore
 * sur les autres exercices.
 *
 * Lancement : dev/test package=account file=AccountUsedByLoan
 */
class AccountUsedByLoanTest extends AccountingTest {

	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		// createdBy est un SPECIAL(user), lu sur l'utilisateur connecté
		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get());

	}

	public function tearDown(): void {

		$this->emptyUsedCache();

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	/** Le contrôle sait ne pas trouver : un emprunt sur un compte voisin laisse le compte supprimable. */
	public function testAnAccountWithoutLoanStillDeletes(): void {

		$eAccount = $this->createCustomAccount('16485');

		$this->createLoanOn('16486000');

		$this->assertEquals(TRUE, $eAccount->acceptDelete(), 'aucun emprunt ne nomme ce compte');

	}

	/** Le contrôle sait trouver : l'emprunt qui nomme le compte en ferme la suppression. */
	public function testAnAccountNamedByALoanCannotBeDeleted(): void {

		$eAccount = $this->createCustomAccount('16487');

		$this->assertEquals(TRUE, $eAccount->acceptDelete(), 'inemployé : supprimable');

		$this->createLoanOn('16487000');

		$this->assertEquals(FALSE, $eAccount->acceptDelete(), 'nommé par un emprunt : plus supprimable');

	}

	/** Le numéro se compare par préfixe : un emprunt sur un sous-compte garde aussi le compte qui le contient. */
	public function testALoanOnASubAccountKeepsItsParent(): void {

		$eAccount = $this->createCustomAccount('16488');

		$this->createLoanOn('16488100');

		$this->assertEquals(FALSE, $eAccount->acceptDelete(), 'le sous-compte de l\'emprunt garde le compte qui le contient');

	}

	private function createCustomAccount(string $class): Account {

		$eAccount = new Account([
			'financialYear' => $this->financialYearByYear('2026'),
			'class' => $class,
			'description' => 'Compte de test '.$class,
			'custom' => TRUE,
			'visible' => TRUE,
			'status' => Account::ACTIVE,
		]);

		AccountLib::create($eAccount);

		$this->emptyUsedCache();

		return $eAccount;

	}

	private function createLoanOn(string $accountLabel): void {

		// Écrit sans build() : le cas ne lit que le compte de l'emprunt, et les termes du contrat, que build()
		// vérifierait, n'y jouent aucun rôle
		\loan\LoanLib::create(new \loan\Loan([
			'name' => 'Prêt de test',
			'status' => \loan\Loan::SIGNED,
			'accountLabel' => $accountLabel,
			'capital' => 12000.0,
			'releasedAt' => '2026-01-01',
			'firstDueAt' => '2026-02-01',
			'frequency' => \loan\Loan::MONTHLY,
			'dues' => 12,
			'rate' => 0.0,
			'method' => \loan\Loan::CONSTANT_PAYMENT,
			'deferral' => 0,
		]));

		$this->emptyUsedCache();

	}

	/** `AccountLib::getUsed()` mémoïse par structure : ce qu'un test vient d'écrire ne s'y voit pas sans purge. */
	private function emptyUsedCache(): void {

		AccountLib::emptyCache($this->eStructure, $this->financialYearByYear('2026'));

	}

}
?>
