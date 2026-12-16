<?php
namespace financialYear;

/**
 * Le plan comptable d'un exercice se change tant qu'aucune écriture n'y est enregistrée.
 *
 * L'onboarding crée l'exercice au plan agricole sans demander (`company/page/public.p.php`,
 * doCreate), et le plan ne figurait pas dans `getPropertiesUpdate()` : une SCI passée par
 * l'onboarding le 25/09/2026 ne pouvait plus en sortir. Il suit désormais la même
 * règle que le mode de tenue : modifiable jusqu'à la première écriture.
 *
 * Les comptes étant rattachés à l'exercice, changer de plan remplace ceux du plan générique par ceux
 * du nouveau plan, et garde les comptes que la structure a créés. Les trames livrées sont refaites sur
 * le nouveau plan quand la structure n'en a créé aucune.
 *
 * L'exercice du test est posé en 2031, loin de tout exercice réel de la structure de référence.
 *
 * Lancement : dev/test package=financialYear file=PlanUpdate
 */
class PlanUpdateTest extends \account\AccountingTest {

	const CUSTOM_CLASS = '4671999';

	private function createFinancialYear(string $taxSystem = FinancialYear::BA_REEL_NORMAL): FinancialYear {

		\structure\Structure::setConnected(\structure\StructureLib::getById(self::STRUCTURE));
		\user\ConnectionLib::setOnline(new \user\User(['id' => 1]));

		$eFinancialYear = new FinancialYear([
			'startDate' => '2031-01-01',
			'endDate' => '2031-12-31',
			'status' => FinancialYear::OPEN,
			'taxSystem' => $taxSystem,
			'plan' => FinancialYear::AGRICULTURAL,
			'accountingType' => FinancialYear::ACCRUAL,
			'accountingMode' => FinancialYear::ACCOUNTING,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
		]);

		FinancialYearLib::create($eFinancialYear);

		$eAccount = new \account\Account([
			'class' => self::CUSTOM_CLASS,
			'description' => 'Compte courant de l\'associé du test',
			'custom' => TRUE,
			'financialYear' => $eFinancialYear,
		]);

		\account\Account::model()->insert($eAccount);

		$eFinancialYear = FinancialYearLib::getById($eFinancialYear['id']);
		$eFinancialYear['nOperation'] = 0;
		$eFinancialYear['eOld'] = clone $eFinancialYear;

		return $eFinancialYear;

	}

	private function changePlan(FinancialYear $eFinancialYear, string $plan): void {

		$properties = (FinancialYearLib::getPropertiesUpdate())($eFinancialYear);

		$eFinancialYear->build(['plan'], ['plan' => $plan]);

		FinancialYearLib::update($eFinancialYear, $properties);

	}

	/** @return string[] */
	private function getClasses(FinancialYear $eFinancialYear, bool $custom): array {

		return \account\Account::model()
			->select(['class'])
			->whereFinancialYear($eFinancialYear)
			->whereCustom($custom)
			->getColumn('class');

	}

	/** @return string[] */
	private function getGenericClasses(string $plan): array {

		return \company\GenericAccount::model()
			->select(['class'])
			->wherePlan(\company\PlanLib::getLastByType($plan))
			->getColumn('class');

	}

	public function testThePlanIsEditableUntilTheFirstOperation(): void {

		$eFinancialYear = $this->createFinancialYear();

		$this->assertTrue(in_array('plan', (FinancialYearLib::getPropertiesUpdate())($eFinancialYear), TRUE), 'sans écriture, le plan se change');

		$eFinancialYear['nOperation'] = 1;

		$this->assertTrue(in_array('plan', (FinancialYearLib::getPropertiesUpdate())($eFinancialYear), TRUE) === FALSE, 'une écriture le fige');

	}

	public function testTheAccountsFollowTheNewPlan(): void {

		$eFinancialYear = $this->createFinancialYear();

		$genericGeneral = $this->getGenericClasses(FinancialYear::GENERAL);
		$genericAgricultural = $this->getGenericClasses(FinancialYear::AGRICULTURAL);

		$this->assertTrue(array_diff($genericAgricultural, $genericGeneral) !== [], 'les deux plans ont des comptes différents, sinon le test ne prouverait rien');

		$this->changePlan($eFinancialYear, FinancialYear::GENERAL);

		$this->assertEquals(FinancialYear::GENERAL, FinancialYearLib::getById($eFinancialYear['id'])['plan'], 'l\'exercice est au plan général');

		$classes = $this->getClasses($eFinancialYear, FALSE);
		$classesCustom = $this->getClasses($eFinancialYear, TRUE);

		$this->assertEquals([], array_diff($classes, $genericGeneral), 'aucun compte du plan agricole ne reste');
		$this->assertEquals([], array_diff($genericGeneral, $classes, $classesCustom), 'tous les comptes du plan général sont posés');
		$this->assertTrue(in_array(self::CUSTOM_CLASS, $classesCustom, TRUE), 'le compte créé par la structure est conservé');

		$this->assertEquals(count($classes), count(array_unique($classes)), 'aucun compte en double');

	}

	public function testTheDefaultPatternsAreRebuiltOnTheNewPlan(): void {

		foreach(\journal\Pattern::model()->select(['id'])->getCollection() as $ePattern) {
			\journal\PatternLib::delete($ePattern);
		}

		$eFinancialYear = $this->createFinancialYear();

		\journal\PatternLib::createDefault($eFinancialYear);

		$this->changePlan($eFinancialYear, FinancialYear::GENERAL);

		$cPattern = \journal\Pattern::model()->select(\journal\Pattern::getSelection())->getCollection();

		$this->assertTrue($cPattern->count() > 0, 'les trames livrées sont refaites');

		foreach($cPattern as $ePattern) {
			$this->assertEquals(FALSE, \journal\PatternLib::hasMissingAccount($ePattern, $eFinancialYear), 'la trame « '.$ePattern['name'].' » ne cite que des comptes du plan général');
		}

	}

	public function testAPatternOfTheStructureIsKept(): void {

		$eFinancialYear = $this->createFinancialYear();

		$ePattern = new \journal\Pattern([
			'name' => 'Trame du test',
			'isDefault' => FALSE,
			'status' => \journal\Pattern::ACTIVE,
		]);

		\journal\PatternLib::create($ePattern);

		$this->changePlan($eFinancialYear, FinancialYear::GENERAL);

		$this->assertTrue(\journal\Pattern::model()->whereId($ePattern['id'])->exists(), 'une trame créée par la structure n\'est pas touchée');

	}

	public function testTheMicroEntrepriseStaysOnTheGeneralPlan(): void {

		$eFinancialYear = $this->createFinancialYear(FinancialYear::MICRO_ENTREPRISE);

		$this->changePlan($eFinancialYear, FinancialYear::AGRICULTURAL);

		$this->assertEquals(FinancialYear::GENERAL, FinancialYearLib::getById($eFinancialYear['id'])['plan'], 'la micro-entreprise garde le plan général, comme à la création');

	}

}
?>
