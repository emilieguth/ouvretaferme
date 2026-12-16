<?php
namespace company;

/**
 * Le plan comptable générique alimente les comptes d'un exercice neuf
 * (\account\AccountLib::duplicateForFinancialYear). Comme `account` porte un UNIQUE
 * (financialYear, class), deux lignes de même classe dans un même plan font échouer la
 * création de l'exercice, et donc l'activation de la comptabilité.
 *
 * Cas vu le 2026-08-25 : la classe 445662 (TVA déductible intracommunautaire) existait deux
 * fois dans le plan association, et « Duplicate entry '3-445662' » remontait à l'utilisateur.
 *
 * Lancement : dev/test package=company file=GenericAccountUnique
 */
class GenericAccountUniqueTest extends \Test {

	/** Aucune classe en double dans un même plan comptable. */
	public function testNoDuplicateClassInPlan(): void {

		$cPlan = Plan::model()
			->select(Plan::getSelection())
			->getCollection();

		$this->assertTrue($cPlan->count() > 0, 'des plans comptables existent');

		foreach($cPlan as $ePlan) {

			$cGenericAccount = GenericAccount::model()
				->select(['class', 'total' => new \Sql('COUNT(*)', 'int')])
				->wherePlan($ePlan)
				->group('class')
				->having(new \Sql('COUNT(*) > 1'))
				->getCollection();

			$this->assertEquals(
				0,
				$cGenericAccount->count(),
				'plan '.$ePlan['type'].' '.$ePlan['year'].' : classes en double ('.implode(', ', $cGenericAccount->getColumn('class')).')'
			);

		}

	}

	/**
	 * La source utilisée pour un exercice neuf est celle du dernier plan du type demandé :
	 * un plan d'une autre année ne doit pas s'y ajouter.
	 */
	public function testSourceIsLastPlanOnly(): void {

		foreach([Plan::AGRICULTURAL, Plan::ASSOCIATION, Plan::GENERAL] as $type) {

			$ePlan = PlanLib::getLastByType($type);

			if($ePlan->empty()) {
				continue;
			}

			$cGenericAccount = GenericAccount::model()
				->select(GenericAccount::getSelection())
				->wherePlan($ePlan)
				->sort(['class' => SORT_ASC, 'id' => SORT_ASC])
				->getCollection(index: 'class');

			$total = GenericAccount::model()->wherePlan($ePlan)->count();

			$this->assertEquals($total, $cGenericAccount->count(), $type.' : autant de comptes que de classes distinctes');

		}

	}

}
