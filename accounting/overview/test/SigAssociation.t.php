<?php
namespace overview;

/**
 * Au plan des associations, 73 et 755 sont des produits d'exploitation : 73 « Concours publics » et 755
 * « Contributions financières » (ANC 2018-06, art. 320-2), que le modèle de compte de résultat range sous
 * les produits d'exploitation, les concours publics sur la ligne des subventions d'exploitation
 * (ANC 2018-06, art. 422-1). Les SIG y lisent 73 avec les subventions d'exploitation, dans l'EBE, et 755 avec
 * les autres produits d'exploitation, sous l'EBE. Aux autres plans, 73 reste de la production et 755 une
 * quote-part de résultat sur opérations faites en commun.
 *
 * Le même décor, une écriture en 7300 et une en 7551, se lit sous les trois plans : seul le plan de l'exercice
 * change entre deux lectures. Un compte du plan d'une structure a au moins quatre chiffres (`Account::class.size`),
 * d'où 7300 pour un concours public. Chaque catégorie attendue se déduit à la main de ces articles et de
 * `SigLib::compute()`, qui additionne les catégories en soldes : une écriture de 100 € au crédit déplace sa
 * catégorie et chaque solde qui l'additionne de 100 €, et laisse à zéro ceux qui la précèdent.
 *
 * Lancement : dev/test package=overview file=SigAssociation
 */
class SigAssociationTest extends \preaccounting\FecFixtureTest {

	const AMOUNT = 100.0;

	public function testPublicFundingAndFinancialContributionsFollowThePlan(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$before = $this->computeByPlan();
			$this->write('7300');
			$afterPublicFunding = $this->computeByPlan();
			$this->write('7551');
			$afterContribution = $this->computeByPlan();

			// Concours publics : avec les subventions d'exploitation, donc dans l'EBE, sans rien produire
			$this->assertDelta($before, $afterPublicFunding, \financialYear\FinancialYear::ASSOCIATION, [
				SigLib::SUBVENTIONS_EXPLOITATION => self::AMOUNT,
				SigLib::PRODUCTION_IMMOBILISEE => 0.0,
				SigLib::PRODUCTION_EXERCICE => 0.0,
				SigLib::VALEUR_AJOUTEE => 0.0,
				SigLib::EBE => self::AMOUNT,
				SigLib::RESULTAT_EXPLOITATION => self::AMOUNT,
				SigLib::RESULTAT_NET => self::AMOUNT,
			], $label.', plan associatif, 7300');

			// Contributions financières : autres produits d'exploitation, sous l'EBE et dans le résultat d'exploitation
			$this->assertDelta($afterPublicFunding, $afterContribution, \financialYear\FinancialYear::ASSOCIATION, [
				SigLib::AUTRES_PRODUITS_EXPLOITATION => self::AMOUNT,
				SigLib::QP_RESULTAT_POSITIF => 0.0,
				SigLib::EBE => 0.0,
				SigLib::RESULTAT_EXPLOITATION => self::AMOUNT,
				SigLib::RCAI => self::AMOUNT,
				SigLib::RESULTAT_NET => self::AMOUNT,
			], $label.', plan associatif, 7551');

			foreach([\financialYear\FinancialYear::AGRICULTURAL, \financialYear\FinancialYear::GENERAL] as $plan) {

				// Aux plans agricole et général, 73 est la production autoconsommée : production de l'exercice, valeur ajoutée, EBE
				$this->assertDelta($before, $afterPublicFunding, $plan, [
					SigLib::SUBVENTIONS_EXPLOITATION => 0.0,
					SigLib::PRODUCTION_IMMOBILISEE => self::AMOUNT,
					SigLib::PRODUCTION_EXERCICE => self::AMOUNT,
					SigLib::VALEUR_AJOUTEE => self::AMOUNT,
					SigLib::EBE => self::AMOUNT,
					SigLib::RESULTAT_NET => self::AMOUNT,
				], $label.', plan '.$plan.', 7300');

				// et 755 une quote-part de résultat sur opérations faites en commun, après le résultat d'exploitation
				$this->assertDelta($afterPublicFunding, $afterContribution, $plan, [
					SigLib::AUTRES_PRODUITS_EXPLOITATION => 0.0,
					SigLib::QP_RESULTAT_POSITIF => self::AMOUNT,
					SigLib::EBE => 0.0,
					SigLib::RESULTAT_EXPLOITATION => 0.0,
					SigLib::RCAI => self::AMOUNT,
					SigLib::RESULTAT_NET => self::AMOUNT,
				], $label.', plan '.$plan.', 7551');

				// Le plan range autrement les mêmes écritures, sans en compter une deux fois ni en perdre une
				$this->assertEquals(
					$afterContribution[$plan][SigLib::RESULTAT_NET],
					$afterContribution[\financialYear\FinancialYear::ASSOCIATION][SigLib::RESULTAT_NET],
					$label.' : le résultat net est le même aux plans '.$plan.' et association'
				);

			}

		});

	}

	/**
	 * Chaque catégorie attendue a bougé de son montant entre deux lectures sous ce plan.
	 */
	private function assertDelta(array $before, array $after, string $plan, array $expected, string $label): void {

		foreach($expected as $category => $amount) {
			$this->assertEquals($amount, round($after[$plan][$category] - $before[$plan][$category], 2), $label.' déplace '.$category.' de '.$amount);
		}

	}

	/**
	 * Les SIG de l'exercice du jour lus sous chacun des trois plans, sur les mêmes écritures.
	 *
	 * @return array<string, array<string, float>>
	 */
	private function computeByPlan(): array {

		$values = [];

		foreach([\financialYear\FinancialYear::ASSOCIATION, \financialYear\FinancialYear::AGRICULTURAL, \financialYear\FinancialYear::GENERAL] as $plan) {

			$this->setPlan($plan);

			$values[$plan] = SigLib::compute($this->getFinancialYear());

			if($values[$plan] === []) {
				$values[$plan] = array_fill_keys(SigLib::ACCOUNTS_ORDER, 0.0);
			}

			$values[$plan] = array_map(fn($value) => round((float)$value, 2), $values[$plan]);

		}

		return $values;

	}

	private function write(string $class): void {

		$eFinancialYear = $this->getFinancialYear();

		$this->openAccount($class, 'Compte '.$class.' du décor');

		\journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => $class,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'date' => \Clock::date(),
			'paymentDate' => NULL,
			'description' => 'TEST '.$class,
			'document' => 'TEST-'.$class,
			'amount' => self::AMOUNT,
			'type' => \journal\Operation::CREDIT,
			'vatRate' => 0,
		]);

	}

	/**
	 * Le plan de l'exercice du jour, écrit sans `build()` ni `FinancialYearLib::update()` : le produit
	 * remplace tout le plan de comptes et les trames quand le plan change, et le test veut au contraire lire
	 * les mêmes écritures sous plusieurs plans. Un tableau et non l'élément, pour la raison que donne
	 * `FecFixtureTest::setAccountingMode()`.
	 */
	private function setPlan(string $plan): void {

		\financialYear\FinancialYear::model()
			->whereStartDate('<=', \Clock::date())
			->whereEndDate('>=', \Clock::date())
			->update(['plan' => $plan]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * L'assujettissement écrit sans `build()` : le test pose l'état dont il a besoin, que le formulaire de la
	 * configuration n'a pas à valider ici, et `AccountingTest::setUp()` a retiré l'historique qui primerait sur lui.
	 */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

	}

}
?>
