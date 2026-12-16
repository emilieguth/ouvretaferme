<?php
namespace toolbox;

/**
 * Le décor des tests de doublons (lot r40), commun à `CompositionDuplicateTest`, dont les refus
 * laissent la transaction du test ouverte, et à `CompositionDuplicateRollBackTest`, dont les refus
 * l'annulent.
 *
 * La structure éprouvée n'a pas de plan : tout ce que le test écrit est neuf, et rien d'elle ne peut
 * être abîmé par un `rollBack()` qui viderait la pile.
 */
abstract class CompositionDuplicateFixtureTest extends \dev\TransactionTest {

	/**
	 * La structure, sa base connectée : ses espèces, ses actions et son matériel y vivent. La migration
	 * de la dev l'a déjà mise à jour, et une migration ne jouerait pas dans la transaction du cas.
	 */
	private static function connect(\structure\Structure $eStructure): \structure\Structure {

		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		return $eStructure;

	}

	protected function getTransactionModel(): \ModuleModel {
		return CompositionPlan::model();
	}

	public function setUp(): void {

		CompositionFixtureTest::open();

		parent::setUp();

	}

	/**
	 * Une taille telle que le panneau « Ajouter une taille » la remet à `CompositionFormulaLib::add()`.
	 * Elle se pose sans `build()` : `build()` vérifierait le nom contre la base, et les filets
	 * s'éprouvent justement sur deux tailles que ce contrôle a laissées passer ensemble.
	 */
	protected function getFormula(CompositionPlan $eCompositionPlan, string $name, float $price): CompositionFormula {

		return new CompositionFormula([
			'plan' => $eCompositionPlan,
			'name' => $name,
			'price' => $price,
			'baskets' => 10,
		]);

	}

	/**
	 * F1, qui n'a pas de plan de paniers. Vide, avec un échec qui le dit, quand le décor s'en écarte.
	 */
	protected function getStructureWithoutPlan(): \structure\Structure {

		$eStructure = CompositionFixtureTest::getStructureWithoutPlan();

		if($eStructure->empty()) {
			$this->assertFail('F1 a un plan de paniers : le contrôle ne verrait rien');
			return $eStructure;
		}

		return self::connect($eStructure);

	}

	/**
	 * Un plan écrit par le départ, une taille « Le panier » à 18 €, sur une structure qui n'en avait pas.
	 */
	protected function createStarted(): CompositionPlan {

		$eStructure = $this->getStructureWithoutPlan();

		$eCompositionPlan = CompositionPlanLib::getForStart($eStructure, 2026);
		$eCompositionPlan['weeks'] = range(10, 40);
		$eCompositionPlan['reference'] = CompositionPlan::COMMUNITY;
		$eCompositionPlan['climate'] = NULL;
		$eCompositionPlan['cCompositionFormula']->first()->merge(['name' => 'Le panier', 'price' => 18.0, 'baskets' => 10]);

		CompositionPlanLib::create($eCompositionPlan);

		$eCompositionPlanWritten = CompositionPlanLib::getByStructure($eStructure);
		$eCompositionPlanWritten['structure'] = $eStructure;

		return $eCompositionPlanWritten;

	}

}
?>
