<?php
namespace toolbox;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';

/**
 * Le banc d'attaque de `toolbox` (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : les routes
 * d'écriture d'une taille des Paniers de l'année, contre une taille de F1 jouée par l'administrateur de F2 et par un
 * lecteur qui n'est pas membre de F1. Les tailles vivent dans la base de la structure, que `\dev\ApiTest` ouvre sur
 * F1 et couvre de sa transaction.
 *
 * Le paquet entre au banc par la suppression d'une taille (chantier communaute, lot L-paniers-supprimer-taille) : les
 * autres modules et les routes `->post()` hors des tailles restent déclarés, jusqu'à l'entrée des paquets de
 * production/ (L6 du chantier 15b).
 *
 * Lancement : dev/test package=toolbox file=AttackBench
 */
class AttackBenchTest extends \dev\ApiTest {

	use \structure\AttackBenchFixture;

	/** La saison du plan que le banc pose sur F1, qu'aucune structure n'emploie. */
	const SEASON = 2099;

	const PAGES = ['production/toolbox/page'];

	const MODULES = [
		CompositionFormula::class,
	];

	const UNCOVERED = [
		CompositionLine::class => 'hors de la taille d\'un panier, que le banc juge seule : la ligne d\'un panier entre au banc avec les paquets de production/ en L6 du chantier 15b',
		CompositionSpecies::class => 'hors de la taille d\'un panier, que le banc juge seule : l\'espèce d\'un plan de paniers entre au banc avec les paquets de production/ en L6 du chantier 15b',
		CompositionWeek::class => 'hors de la taille d\'un panier, que le banc juge seule : la semaine d\'un panier entre au banc avec les paquets de production/ en L6 du chantier 15b',
		Equipment::class => 'hors de la taille d\'un panier, que le banc juge seule : le matériel entre au banc avec les paquets de production/ en L6 du chantier 15b',
		EquipmentReading::class => 'hors de la taille d\'un panier, que le banc juge seule : le relevé d\'un compteur de matériel entre au banc avec les paquets de production/ en L6 du chantier 15b',
		Gauge::class => 'hors de la taille d\'un panier, que le banc juge seule : le pluviomètre entre au banc avec les paquets de production/ en L6 du chantier 15b',
		Maintenance::class => 'hors de la taille d\'un panier, que le banc juge seule : l\'entretien entre au banc avec les paquets de production/ en L6 du chantier 15b',
		MaintenanceDone::class => 'hors de la taille d\'un panier, que le banc juge seule : l\'entretien fait entre au banc avec les paquets de production/ en L6 du chantier 15b',
		Rain::class => 'hors de la taille d\'un panier, que le banc juge seule : le relevé de pluie entre au banc avec les paquets de production/ en L6 du chantier 15b',
		WaterMeter::class => 'hors de la taille d\'un panier, que le banc juge seule : le compteur d\'eau entre au banc avec les paquets de production/ en L6 du chantier 15b',
		WaterReading::class => 'hors de la taille d\'un panier, que le banc juge seule : le relevé d\'eau entre au banc avec les paquets de production/ en L6 du chantier 15b',
	];

	const ELEMENTS = [];

	/** L'ajout d'une taille demande ce que le panneau d'ajout demande : sans quoi le témoin rencontre le refus de saisie ; la liste des espèces, une semaine livrée du plan. */
	const INPUTS = [
		'toolbox/compositionFormula:doCreate' => ['name' => 'Panier du banc', 'price' => '40', 'baskets' => '10'],
		'toolbox/compositionLine:getSpecies' => ['week' => '20'],
	];

	/**
	 * L'ajout d'une taille lit le plan de la structure postée, sans identifiant qui le désigne : F1, avec son plan. La
	 * liste des espèces d'une semaine désigne la taille, dont elle lit la semaine.
	 */
	const POSTS = [
		'toolbox/compositionFormula:doCreate' => ['structureWithPlan', 'structure'],
		'toolbox/compositionLine:getSpecies' => [CompositionFormula::class, 'formula'],
	];

	/** La taille s'ajoute au plan de la structure postée : avec `structure` à B, B l'ajoute chez lui. */
	const ATTACK_A_ONLY = [
		'toolbox/compositionFormula:doCreate' => 'la taille s\'ajoute au plan de la structure postée, que la garde du constructeur borne (canManage, acceptComposition)',
	];

	const EXCEPTIONS = [];

	const OUTSIDE = [
		'Routes `->post()` hors de la taille d\'un panier, rejouées par POSTS ou déclarées avec leur raison quand les paquets de production/ entreront au banc en L6 du chantier 15b' => [
			'toolbox/catalog:query',
			'toolbox/composition:doStart',
			'toolbox/composition:doWeeks',
			'toolbox/composition:doRemoveWeeks',
			'toolbox/composition:doSettings',
			'toolbox/composition:doSynchronize',
			'toolbox/composition:doAddSpecies',
			'toolbox/composition:queryAddProduct',
			'toolbox/composition:doAddStartSpecies',
			'toolbox/compositionLine:getMenu',
			'toolbox/compositionSale:doUpdate',
			'toolbox/density:calculate',
			'toolbox/favorite:doToggle',
			'toolbox/fertilization:calculate',
			'toolbox/fertilization:crop',
			'toolbox/fertilization:query',
			'toolbox/fertilization:material',
			'toolbox/tool:doForget',
			'toolbox/treatment:doCreate',
			'toolbox/treatment:doUpdateProduct',
		],
	];

	const BREACHES = [];

	const UNJUDGED = [];

	public function setUp(): void {

		parent::setUp();

		CompositionFixtureTest::useSource();

		$this->setUpAttackers();

	}

	protected function getTransactionModel(): \ModuleModel {
		return new CompositionFormulaModel();
	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testCompositionFormula(): void {
		$this->attackModule(CompositionFormula::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	protected function createElement(string $element): \Element {

		return match($element) {
			'structureWithPlan' => $this->getPlan()['structure'],
			CompositionFormula::class => $this->createFormula(),
		};

	}

	/**
	 * Le plan 2099 de F1, posé au premier appel avec une seule taille, comme le départ le pose
	 * (`CompositionPlanLib::create()`), puis relu tel quel.
	 */
	private function getPlan(): CompositionPlan {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		$eCompositionPlan = CompositionPlanLib::getByStructure($eStructure);

		if($eCompositionPlan->empty()) {

			$eCompositionPlan = CompositionPlanLib::getForStart($eStructure, self::SEASON);
			$eCompositionPlan['weeks'] = [20, 21, 22, 23];
			$eCompositionPlan['reference'] = CompositionPlan::COMMUNITY;
			$eCompositionPlan['climate'] = NULL;

			$eCompositionPlan['cCompositionSpecies']->map(fn(CompositionSpecies $e) => $e['status'] = CompositionSpecies::NATURAL);

			$eCompositionPlan['cCompositionFormula'] = new \Collection([
				new CompositionFormula([
					'plan' => $eCompositionPlan,
					'name' => 'Petit panier',
					'price' => 16.0,
					'baskets' => 10,
					'gap' => 5,
					'linesMin' => 4,
					'linesMax' => 6,
					'version' => 0,
				]),
			]);

			CompositionPlanLib::create($eCompositionPlan);

			$eCompositionPlan = CompositionPlanLib::getByStructure($eStructure);

		}

		$eCompositionPlan['structure'] = $eStructure;

		return $eCompositionPlan;

	}

	/**
	 * Une taille neuve du plan 2099 de F1, ajoutée comme l'ajoute la page (`CompositionFormulaLib::add()`) : chaque
	 * appel en ajoute une, et le plan garde donc toujours une autre taille que celle qu'on rend, sans quoi le témoin
	 * de la suppression rencontrerait le refus de la dernière taille.
	 */
	private function createFormula(): CompositionFormula {

		$eCompositionFormula = new CompositionFormula([
			'plan' => $this->getPlan(),
			'name' => 'Taille '.uniqid(),
			'price' => 25.0,
			'baskets' => 10,
		]);

		CompositionFormulaLib::add($eCompositionFormula);

		return $eCompositionFormula;

	}

}
?>
