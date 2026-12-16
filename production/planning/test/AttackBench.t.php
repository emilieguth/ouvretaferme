<?php
namespace planning;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';

/**
 * Le banc d'attaque de `planning` (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : les routes de
 * la saisie par espèce de l'écran Récoltes, contre une espèce de F1 jouée par l'administrateur de F2. L'espèce, ses
 * séries et leurs récoltes vivent dans la base de la structure, que `\dev\ApiTest` ouvre sur F1 et couvre de sa
 * transaction.
 *
 * Le paquet entre au banc par la saisie par espèce (chantier prod, lot recoltes-par-espece) : ses autres routes
 * `->post()` restent déclarées, jusqu'à l'entrée des paquets de production/ (L6 du chantier 15b).
 *
 * Lancement : dev/test package=planning file=AttackBench
 */
class AttackBenchTest extends HarvestFixtureTest {

	use \structure\AttackBenchFixture;

	const PAGES = ['production/planning/page'];

	const MODULES = [];

	const UNCOVERED = [];

	const ELEMENTS = [];

	/**
	 * La saisie d'un jour de la semaine ouverte, aujourd'hui (`getInput()`), dans l'unité de la série que l'espèce
	 * fabriquée reçoit ; la série du détail, ou celle qu'« Associer » propose, est celle-ci.
	 */
	const INPUTS = [
		'planning/harvestWeek:doHarvestSpecies' => ['id' => \structure\FixtureLib::F1, 'date' => 'today', 'open' => 'today', 'harvestUnit' => \series\Cultivation::KG, 'harvestMore' => '1'],
		'planning/harvestWeek:doHarvestSeries' => ['id' => \structure\FixtureLib::F1, 'date' => 'today', 'open' => 'today', 'harvestUnit' => \series\Cultivation::KG, 'harvestMore' => '1', 'cultivation' => 'cultivation'],
		'planning/harvestWeek:doHarvestRelease' => ['id' => \structure\FixtureLib::F1, 'date' => 'today', 'open' => 'today', 'harvestUnit' => \series\Cultivation::KG, 'cultivation' => 'cultivation'],
		'planning/harvestWeek:doAssociate' => ['id' => \structure\FixtureLib::F1, 'cultivation' => 'cultivation'],
		'planning/harvestWeek:opener' => ['id' => \structure\FixtureLib::F1, 'week' => 'week', 'screen' => 'week', 'open' => 'today'],
	];

	/** Les saisies par espèce désignent l'espèce par `plant`, sur la structure de l'adresse. */
	const POSTS = [
		'planning/harvestWeek:doHarvestSpecies' => ['plantReceiving', 'plant'],
		'planning/harvestWeek:doHarvestSeries' => ['plantReceiving', 'plant'],
		'planning/harvestWeek:doHarvestRelease' => ['plantReceiving', 'plant'],
		'planning/harvestWeek:doAssociate' => ['plantReceiving', 'plant'],
	];

	const ATTACK_A_ONLY = [];

	/** Les routes `->get()` laissées hors du rejeu dans les cas que dit `AttackBenchFixture`, chacune avec le contrôle qui la borne. */
	const EXCEPTIONS = [
		'planning/taskWeek:/ferme/{id}/planning-v2/{screen}' => 'ne désigne aucun élément et ne lit rien : la redirection permanente de l\'ancienne adresse du planning vers son écran sous /planning/, derrière la garde du constructeur (canPlanningLimited), l\'écran d\'arrivée gardant la sienne',
		'planning/taskWeek:/ferme/{id}/planning-v2/{screen}/{a}' => 'ne désigne aucun élément et ne lit rien : la redirection permanente de l\'ancienne adresse du planning vers son écran sous /planning/, derrière la garde du constructeur (canPlanningLimited), l\'écran d\'arrivée gardant la sienne',
		'planning/taskWeek:/ferme/{id}/planning-v2/{screen}/{a}/{b}' => 'ne désigne aucun élément et ne lit rien : la redirection permanente de l\'ancienne adresse du planning vers son écran sous /planning/, derrière la garde du constructeur (canPlanningLimited), l\'écran d\'arrivée gardant la sienne',
	];

	const OUTSIDE = [
		'Routes `->post()` hors de la saisie par espèce, rejouées par POSTS ou déclarées avec leur raison quand les paquets de production/ entreront au banc en L6 du chantier 15b' => [
			'planning/dashboard:doReminderCreate',
			'planning/dashboard:doReminderCheck',
			'planning/dashboard:doReminderUncheck',
			'planning/dashboard:doReminderUpdate',
			'planning/dashboard:doSalesDays',
			'planning/dashboard:doReminderDelete',
			'planning/harvestWeek:stock',
			'planning/harvestWeek:query',
			'planning/harvestWeek:doSalesDays',
			'planning/harvestWeek:doHarvest',
			'planning/harvestWeek:doHarvestDelete',
			'planning/harvestWeek:doBatchHarvest',
			'planning/taskDay:doDone',
			'planning/taskDay:doTodo',
			'planning/taskDay:doTime',
			'planning/taskDay:doPlanned',
			'planning/taskDay:query',
			'planning/taskDay:queryAction',
			'planning/taskDay:getCultivationFields',
			'planning/taskDay:getWhen',
			'planning/taskDay:doCreate',
			'planning/taskDay:doHarvestCreate',
			'planning/taskDay:doBatchDone',
			'planning/taskDay:doBatchTodo',
			'planning/taskDay:doBatchPlannedDate',
			'planning/taskDay:doBatchPlannedWeek',
			'planning/taskDay:doBatchIncrement',
			'planning/taskDay:doBatchUser',
			'planning/taskDay:doBatchDelete',
			'planning/taskDay:doBatchTime',
			'planning/taskDay:doBatchHarvest',
			'planning/taskDay:doReminderCheck',
			'planning/taskDay:doReminderUncheck',
			'planning/taskDay:doReminderUpdate',
			'planning/taskDay:doReminderDelete',
			'planning/taskDetail:doTime',
			'planning/taskDetail:doUser',
			'planning/taskDetail:doHarvest',
			'planning/taskWeek:doDone',
			'planning/taskWeek:doTodo',
			'planning/taskWeek:release',
			'planning/taskWeek:doPlanned',
			'planning/taskWeek:doUnplanned',
			'planning/taskWeek:doTimeExpected',
			'planning/taskWeek:doTime',
			'planning/taskWeek:doTimeTeam',
			'planning/taskWeek:doUser',
			'planning/taskWeek:doHarvest',
			'planning/taskWeek:doHarvestCreate',
			'planning/taskWeek:doCreate',
			'planning/taskWeek:doBatchDone',
			'planning/taskWeek:doBatchTodo',
			'planning/taskWeek:doBatchPlannedDate',
			'planning/taskWeek:doBatchPlannedWeek',
			'planning/taskWeek:doBatchIncrement',
			'planning/taskWeek:doBatchPostpone',
			'planning/taskWeek:doBatchUser',
			'planning/taskWeek:doBatchDelete',
			'planning/taskWeek:doBatchTime',
			'planning/taskWeek:doBatchHarvest',
			'planning/taskWeek:doOrder',
			'planning/taskWeek:doDensity',
			'planning/taskWeek:doColor',
			'planning/taskWeek:doReminders',
			'planning/taskWeek:doSalesDays',
			'planning/taskWeek:getReminderWhen',
			'planning/taskWeek:doReminderCreate',
			'planning/taskWeek:doReminderCheck',
			'planning/taskWeek:doReminderUncheck',
			'planning/taskWeek:doReminderUpdate',
			'planning/taskWeek:doReminderDelete',
			'planning/taskYear:query',
			'planning/taskYear:doDone',
			'planning/taskYear:doTodo',
			'planning/taskYear:doCreate',
			'planning/taskYear:doHarvestCreate',
			'planning/timeDay:doWorkingTime',
			'planning/timeDay:doTime',
			'planning/timeDay:doDone',
			'planning/timeDay:doTodo',
			'planning/timeDay:doCreate',
		],
	];

	const BREACHES = [];

	const UNJUDGED = [];

	/** La série de l'espèce fabriquée en dernier, qui reçoit la semaine. */
	private \series\Cultivation $eCultivationReceiving;

	public function setUp(): void {

		parent::setUp();

		$this->setUpAttackers();

	}

	/** L'écran ouvre la structure de son adresse, `id`, et y cherche l'espèce postée. */
	protected static function getStructureFields(): array {
		return [
			'planning/harvestWeek:doHarvestSpecies' => 'id',
			'planning/harvestWeek:doHarvestSeries' => 'id',
			'planning/harvestWeek:doHarvestRelease' => 'id',
			'planning/harvestWeek:doAssociate' => 'id',
			'planning/harvestWeek:opener' => 'id',
		];
	}

	/** Le pavé de « Nouvelle récolte » sur une espèce, que le nom d'une espèce vendue du bloc du bas demande (`harvestWeek:opener`). */
	protected static function getGetRoutes(): array {
		return [
			'planning/harvestWeek:opener' => ['plantReceiving', 'plant'],
		];
	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	protected function createElement(string $element): \Element {

		return match($element) {
			'plantReceiving' => $this->createPlantReceiving(),
		};

	}

	/** Aujourd'hui, jour de la semaine ouverte, et la série de la dernière espèce fabriquée. */
	protected function getInput(string $name, mixed $value): mixed {

		return match($value) {
			'today' => \Clock::date(),
			'week' => \Clock::week(),
			'cultivation' => $this->eCultivationReceiving['id'],
			default => $value,
		};

	}

	/**
	 * Une espèce neuve de F1 et sa série, prévue en récolte sur la semaine de l'horloge du décor : la ligne de l'espèce
	 * reçoit par cette série, que « Associer » propose aussi.
	 */
	private function createPlantReceiving(): \plant\Plant {

		$ePlant = $this->createPlant();

		$eCultivation = $this->createCultivation($this->createSeries('Série du banc '.uniqid()), $ePlant);

		$eCultivation['harvestPeriodExpected'] = \series\Cultivation::WEEK;
		$eCultivation->build(['harvestWeeksExpected'], ['harvestWeeksExpected' => [\Clock::week()]]);

		\series\CultivationLib::update($eCultivation, ['harvestPeriodExpected', 'harvestWeeksExpected']);

		$this->eCultivationReceiving = $eCultivation;

		return $ePlant;

	}

}
?>
