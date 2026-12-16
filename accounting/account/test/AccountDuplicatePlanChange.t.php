<?php
namespace account;

/**
 * Un exercice ouvert sur un autre plan que son précédent garde les comptes que la structure a créés.
 *
 * `AccountLib::duplicateForFinancialYear()` repartait du seul plan générique quand le plan changeait, et
 * ne reprenait que les comptes des cahiers : un compte personnalisé de l'exercice précédent manquait au
 * nouveau plan, alors qu'une fiche client, un produit ou un compte bancaire le citent par son numéro.
 * Le changement de plan d'un exercice existant (`AccountLib::replacePlan()`) les gardait déjà : les
 * deux chemins rendent désormais le même plan.
 *
 * Décor : F1, exercices 2026 et 2027 ouverts au plan agricole. L'exercice 2026 passe au plan général pour
 * que 2027, dont c'est l'exercice précédent, reparte du générique agricole, comme
 * `RegisterAccountRecreated`.
 *
 * Lancement : dev/test package=account file=AccountDuplicatePlanChange
 */
class AccountDuplicatePlanChangeTest extends \bank\BankFixtureTest {

	/**
	 * Un compte porte son auteur, que `SPECIAL(user)` ne peuple qu'avec un utilisateur connecté : la recopie
	 * se joue dans le produit à l'ouverture d'un exercice, par un membre de la structure.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->setAdminOnline();

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

	}

	public function testTheCustomAccountsSurviveAPlanChange(): void {

		$passage = 0;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$passage) {

			$passage++;
			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode, $hasVat);

			$classCustom = '4019999'.$passage;
			$classPlan = '6069999'.$passage;

			$this->createAccount($classCustom, TRUE);
			$this->createAccount($classPlan, FALSE);

			$cAccount = $this->duplicateFromGeneric();

			if($this->assertTrue($cAccount->offsetExists($classCustom), $label.' : le compte personnalisé '.$classCustom.' passe au nouveau plan')) {
				$this->assertEquals(
					['Compte de la structure '.$classCustom, TRUE],
					[$cAccount[$classCustom]['description'], $cAccount[$classCustom]['custom']],
					$label.' : avec son libellé, et toujours personnalisé'
				);
			}

			$this->assertFalse($cAccount->offsetExists($classPlan), $label.' : un compte du plan précédent reste derrière, le nouveau plan repart bien du générique');
			$this->assertTrue($cAccount->offsetExists('512'), $label.' : le générique est posé');

		});

	}

	private function setRegime(string $accountingMode, bool $hasVat): void {

		// Sans `build()` : le régime d'un exercice se choisit à son ouverture, le cas ne lit que la recopie
		foreach(['2026', '2027'] as $year) {
			\financialYear\FinancialYear::model()->update($this->financialYearByYear($year), ['accountingMode' => $accountingMode]);
		}

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Un compte de 2026, personnalisé ou livré par le plan. Sans `build()` : le formulaire ne crée que des
	 * comptes personnalisés, quand le cas a besoin aussi d'un compte du plan que le générique agricole ne
	 * porte pas.
	 */
	private function createAccount(string $class, bool $custom): void {

		$eAccount = new Account([
			'financialYear' => $this->financialYearByYear('2026'),
			'class' => $class,
			'description' => 'Compte de la structure '.$class,
			'custom' => $custom,
			'visible' => TRUE,
			'status' => Account::ACTIVE,
		]);

		Account::model()->insert($eAccount);

	}

	/**
	 * L'exercice 2027 refait à partir du générique agricole, ses comptes rendus par numéro.
	 */
	private function duplicateFromGeneric(): \Collection {

		$eFinancialYear2026 = $this->financialYearByYear('2026');
		$eFinancialYear2027 = $this->financialYearByYear('2027');

		// Sans `build()` : le plan d'un exercice se choisit à son ouverture, et seul compte ici que celui de
		// 2026 diffère de celui de 2027
		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear2026['id'])
			->update(['plan' => \financialYear\FinancialYear::GENERAL]);

		// Écrit hors du Lib : la recopie ne se joue que sur un exercice sans compte, état que seul l'effacement
		// du plan pose, et le cas ne regarde que ce qu'elle écrit
		Account::model()
			->whereFinancialYear($eFinancialYear2027)
			->delete();

		AccountLib::duplicateForFinancialYear(\financialYear\FinancialYearLib::getById($eFinancialYear2027['id']));

		return Account::model()
			->select(['class', 'description', 'custom'])
			->whereFinancialYear($eFinancialYear2027)
			->getCollection(index: 'class');

	}

}
?>
