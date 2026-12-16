<?php
namespace toolbox;

/**
 * La suppression d'une taille des Paniers de l'année (lot L-paniers-supprimer-taille) : un plan garde
 * une taille au moins, l'état le dit (`CompositionFormula::acceptDelete()`) et le Lib le redit sous
 * verrou (`CompositionFormulaLib::delete()`), qui détache les dérivées sans toucher à leurs semaines.
 * La suppression du plan emporte toutes ses tailles, la dernière comprise (`deleteByPlan()`).
 *
 * Chaque refus a son pendant : la taille qu'on refuse de supprimer seule part quand une autre reste.
 *
 * Le décor est un plan 2099 sur F1, qu'aucune structure n'emploie, écrit par les Lib comme l'écrit la
 * page. Isolation : une transaction par méthode, annulée par `\dev\TransactionTest`.
 *
 * Lancement : dev/test package=toolbox file=CompositionFormulaDelete
 */
class CompositionFormulaDeleteTest extends \dev\TransactionTest {

	/** Quatre semaines suffisent à voir des semaines composées partir ou rester. */
	const WEEKS = [20, 21, 22, 23];

	protected function getTransactionModel(): \ModuleModel {
		return CompositionPlan::model();
	}

	public function setUp(): void {

		CompositionFixtureTest::open();

		parent::setUp();

	}

	/**
	 * Seule au plan, la taille ne se supprime pas : l'état la refuse, et le Lib appelé quand même la
	 * refuse par `deleteLast` sans rien écrire. Avec une autre taille, elle part avec ses semaines.
	 */
	public function testLast(): void {

		$eCompositionPlan = $this->createPlan([16.0]);

		if($this->assertDecorPresent($eCompositionPlan->notEmpty(), 'F1 sans plan de paniers') === FALSE) {
			return;
		}

		$eCompositionFormula = $this->getFormulas($eCompositionPlan)[0];

		$this->assertFalse($eCompositionFormula->acceptDelete(), 'la seule taille ne se supprime pas');

		$fw = new \FailWatch();

		CompositionFormulaLib::delete($eCompositionFormula);

		$this->assertEquals(['CompositionFormula::deleteLast'], array_column($fw->get(), 1), 'le Lib la refuse aussi');
		$this->assertEquals(1, CompositionFormula::model()->wherePlan($eCompositionPlan)->count(), 'la taille reste');
		$this->assertTrue(CompositionWeek::model()->whereFormula($eCompositionFormula)->exists(), 'ses semaines aussi');

		$eCompositionFormulaOther = $this->add($eCompositionPlan, 'Grand panier', 25.0);

		$eCompositionFormula = $this->getFormulas($eCompositionPlan)[0];

		$this->assertTrue($eCompositionFormula->acceptDelete(), 'avec une autre taille, elle se supprime');

		CompositionFormulaLib::delete($eCompositionFormula);

		$this->assertEquals([$eCompositionFormulaOther['id']], CompositionFormulaLib::getByPlan($eCompositionPlan)->getIds(), 'l\'autre reste seule');
		$this->assertFalse(CompositionWeek::model()->whereFormula($eCompositionFormula)->exists(), 'les semaines de la taille supprimée partent');
		$this->assertTrue(CompositionWeek::model()->whereFormula($eCompositionFormulaOther)->exists(), 'celles de l\'autre restent');

	}

	/**
	 * Deux onglets suppriment chacun l'une des deux dernières tailles, et tous deux ont lu
	 * `acceptDelete()` avant d'envoyer. La seconde suppression arrive sur un plan où sa taille est
	 * seule : le compte refait sous verrou la refuse. Les deux requêtes sont jouées l'une après
	 * l'autre, sur deux éléments lus avant la première : l'attente sur le verrou elle-même demande
	 * deux connexions, hors de portée d'un test.
	 */
	public function testConcurrent(): void {

		$eCompositionPlan = $this->createPlan([16.0, 25.0]);

		if($this->assertDecorPresent($eCompositionPlan->notEmpty(), 'F1 sans plan de paniers') === FALSE) {
			return;
		}

		[$eCompositionFormulaFirst, $eCompositionFormulaSecond] = $this->getFormulas($eCompositionPlan);

		$this->assertTrue($eCompositionFormulaFirst->acceptDelete() and $eCompositionFormulaSecond->acceptDelete(), 'les deux onglets voient chacun une autre taille');

		$fw = new \FailWatch();
		CompositionFormulaLib::delete($eCompositionFormulaFirst);
		$this->assertEquals([], array_column($fw->get(), 1), 'la première suppression passe');

		$fw = new \FailWatch();
		CompositionFormulaLib::delete($eCompositionFormulaSecond);
		$this->assertEquals(['CompositionFormula::deleteLast'], array_column($fw->get(), 1), 'la seconde est refusée');

		$this->assertEquals([$eCompositionFormulaSecond['id']], CompositionFormulaLib::getByPlan($eCompositionPlan)->getIds(), 'le plan garde la seconde');

	}

	/**
	 * La base supprimée, sa dérivée se détache et garde ses semaines telles qu'elles sont.
	 */
	public function testDerived(): void {

		$eCompositionPlan = $this->createPlan([16.0]);

		if($this->assertDecorPresent($eCompositionPlan->notEmpty(), 'F1 sans plan de paniers') === FALSE) {
			return;
		}

		$eCompositionFormulaBase = $this->getFormulas($eCompositionPlan)[0];
		$eCompositionFormulaDerived = $this->add($eCompositionPlan, 'Grand panier', 25.0, $eCompositionFormulaBase);

		$this->assertEquals($eCompositionFormulaBase['id'], CompositionFormulaLib::getByPlanAndId($eCompositionPlan, $eCompositionFormulaDerived['id'])['base']['id'], 'le grand s\'appuie sur le petit');

		$weeksBefore = $this->getWeeks($eCompositionFormulaDerived);

		$this->assertTrue($weeksBefore !== [], 'le grand a des semaines composées');

		CompositionFormulaLib::delete($eCompositionFormulaBase);

		$this->assertTrue(CompositionFormulaLib::getByPlanAndId($eCompositionPlan, $eCompositionFormulaDerived['id'])['base']->empty(), 'le grand est détaché');
		$this->assertEquals($weeksBefore, $this->getWeeks($eCompositionFormulaDerived), 'ses semaines restent telles quelles');

	}

	/**
	 * Le plan supprimé emporte toutes ses tailles, la dernière comprise, sans le refus de la dernière.
	 */
	public function testPlan(): void {

		$eCompositionPlan = $this->createPlan([16.0, 25.0]);

		if($this->assertDecorPresent($eCompositionPlan->notEmpty(), 'F1 sans plan de paniers') === FALSE) {
			return;
		}

		$fw = new \FailWatch();

		CompositionPlanLib::delete($eCompositionPlan);

		$this->assertEquals([], array_column($fw->get(), 1), 'aucun refus');
		$this->assertEquals(0, CompositionFormula::model()->wherePlan($eCompositionPlan)->count(), 'toutes les tailles partent');
		$this->assertTrue(CompositionPlanLib::getByStructure($eCompositionPlan['structure'])->empty(), 'le plan aussi');

	}

	/**
	 * Un plan 2099 sur F1 aux tailles de `$prices`, posé comme le départ le pose ; vide quand F1 porte
	 * déjà un plan.
	 */
	private function createPlan(array $prices): CompositionPlan {

		$eStructure = CompositionFixtureTest::getStructureWithoutPlan();

		if($eStructure->empty()) {
			return new CompositionPlan();
		}

		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		$eCompositionPlan = CompositionPlanLib::getForStart($eStructure, 2099);
		$eCompositionPlan['weeks'] = self::WEEKS;
		$eCompositionPlan['reference'] = CompositionPlan::COMMUNITY;
		$eCompositionPlan['climate'] = NULL;

		$eCompositionPlan['cCompositionSpecies']->map(fn(CompositionSpecies $e) => $e['status'] = CompositionSpecies::NATURAL);

		$formulas = [];

		foreach(array_values($prices) as $index => $price) {

			$formulas[] = new CompositionFormula([
				'plan' => $eCompositionPlan,
				'name' => 'Taille '.$index,
				'price' => $price,
				'baskets' => 10,
				'gap' => 5,
				'linesMin' => 4,
				'linesMax' => 6 + 4 * $index,
				'version' => 0,
			]);

		}

		$eCompositionPlan['cCompositionFormula'] = new \Collection($formulas);

		CompositionPlanLib::create($eCompositionPlan);

		$eCompositionPlan = CompositionPlanLib::getByStructure($eStructure);
		$eCompositionPlan['structure'] = $eStructure;

		return $eCompositionPlan;

	}

	/**
	 * Les tailles du plan dans l'ordre des positions, en liste, telles que la page les lit avant un
	 * geste : leur plan porte sa structure, dont `acceptDelete()` lit l'état.
	 */
	private function getFormulas(CompositionPlan $eCompositionPlan): array {

		$formulas = [];

		foreach(CompositionFormulaLib::getByPlan($eCompositionPlan) as $eCompositionFormula) {
			$eCompositionFormula['plan'] = $eCompositionPlan;
			$formulas[] = $eCompositionFormula;
		}

		return $formulas;

	}

	/** Une taille ajoutée comme l'ajoute le panneau « Ajouter un panier » (`CompositionFormulaLib::add()`). */
	private function add(CompositionPlan $eCompositionPlan, string $name, float $price, CompositionFormula $eCompositionFormulaBase = new CompositionFormula()): CompositionFormula {

		$eCompositionFormula = new CompositionFormula([
			'plan' => $eCompositionPlan,
			'name' => $name,
			'price' => $price,
			'baskets' => 10,
			'base' => $eCompositionFormulaBase,
		]);

		CompositionFormulaLib::add($eCompositionFormula);

		return $eCompositionFormula;

	}

	/** Les lignes de chaque semaine de la taille, semaine => espèce => quantité. */
	private function getWeeks(CompositionFormula $eCompositionFormula): array {

		$weeks = [];

		foreach(CompositionLineLib::getByFormula($eCompositionFormula) as $eCompositionLine) {
			$weeks[$eCompositionLine['week']['week']][$eCompositionLine['species']['id']] = (float)$eCompositionLine['quantity'];
		}

		ksort($weeks);

		return $weeks;

	}

}
?>
