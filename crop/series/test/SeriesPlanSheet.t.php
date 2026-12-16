<?php
namespace series;
/**
 * La fiche d'une série ouverte par sa loupe dans Séries : celle du plan d'assolement (`/series/place:sheet`). Séries ne
 * pose la loupe que pour qui voit la production, mais la route s'ouvre en `canRead`, à tout membre de la structure, vendeur
 * compris, et non en `canProduction` comme la fiche qu'elle remplace : ce test ne garde pas cette frontière, relevée hors
 * lot (L8f/securite-plan.md). L'observateur de la production la lit, et une série d'une autre structure, demandée sous
 * l'adresse de la sienne, est refusée. Les gestes de la fiche et leurs droits sont éprouvés par `PlaceSheetTest`.
 *
 * Le membre connecté est injecté dans le cache de `MemberLib` par réflexion, comme `SeriesCreateRightTest` : aucune
 * adhésion n'est écrite. La série est celle du décor de `SeriesFixtureTest`, dans la transaction du cas.
 *
 * Lancement : dev/test package=series file=SeriesPlanSheet
 */
class SeriesPlanSheetTest extends SeriesFixtureTest {

	/** Un identifiant par membre injecté : `MemberLib::$cMemberOnline` est indexé par utilisateur. */
	private int $userId = 940000;

	private array $cMemberOnlineInitial;

	public function setUp(): void {

		parent::setUp();

		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();

	}

	public function tearDown(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);

		parent::tearDown();

	}

	public function testOpenToProduction(): void {

		$eSeries = $this->getCultivation()['series'];

		foreach([
			'le planning limité' => ['planning' => \structure\Role::LIMITED],
			'l\'observateur' => ['observe' => TRUE],
		] as $who => $role) {
			$this->connectAs(...$role);
			$this->assertEquals(\ViewAction::class, $this->callRoute($eSeries['id']), $who.' ouvre la fiche');
		}

	}

	/**
	 * Séries pose la loupe sur chaque série de la saison, la fiche vide qu'elle ouvre, la récolte par semaine sur la ligne de
	 * chaque culture et la piste de la récolte par semaine sur celle de l'espèce.
	 */
	public function testRendered(): void {

		$eCultivation = $this->getCultivation();
		$season = $eCultivation['season'];

		$this->connectAs(planning: \structure\Role::FULL);

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		// Les actions principales que la page de Séries charge pour la structure
		\work\ActionLib::getMainByStructure($eStructure);

		$ccCultivation = CultivationLib::getForArea($eStructure, $season, \structure\Member::PLANT);
		CultivationLib::fillHarvestedByWeek($eStructure, $season, $ccCultivation);

		// Une récolte prévue donne une étendue à la série, que la ligne ne doit pas porter
		foreach($ccCultivation as $cCultivation) {
			foreach($cCultivation as $eCultivationPlan) {
				$eCultivationPlan['harvestWeeksExpected'] = [$season.'-W20'];
			}
		}

		$h = (string)new CultivationUi()->displayByArea($season, $eStructure, $ccCultivation);

		$this->assertTrue(str_contains($h, 'data-series="'.$eCultivation['series']['id'].'"'), 'la ligne de la série porte son identifiant');
		$this->assertTrue(str_contains($h, 'data-series-plan-sheet'), 'la loupe');
		$this->assertTrue(str_contains($h, 'id="place-sheet"'), 'la fiche à ouvrir');
		$this->assertTrue(str_contains($h, 'data-series-plan-harvest="'), 'la récolte par semaine d\'une culture');
		$this->assertTrue(str_contains($h, 'data-series-plan-weekly'), 'la piste de l\'espèce');

		// Une série de la saison reste à l'écran quand sa barre sort de la fenêtre de la barre des années : elle ne porte
		// pas l'étendue que seriesPlan.js lit pour masquer, et la fenêtre n'a donc pas d'état vide (décidé le 2026-12-06)
		$this->assertFalse(str_contains($h, 'data-series-plan-first='), 'aucune série de la saison ne se masque par la fenêtre');
		$this->assertFalse(str_contains($h, 'id="series-plan-empty"'), 'ni état vide de la fenêtre sur Séries');

	}

	/**
	 * Récoltes suit la règle de Séries : une série de la saison reste à l'écran quand sa récolte sort de la fenêtre de la
	 * barre des années, sa ligne ne portant pas d'étendue, et la fenêtre n'a pas d'état vide (décidé le 2026-12-06).
	 */
	public function testRenderedHarvesting(): void {

		$season = $this->getCultivation()['season'];

		$this->connectAs(planning: \structure\Role::FULL);

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		// Les actions principales que la page de Récoltes charge pour la structure
		\work\ActionLib::getMainByStructure($eStructure);

		$ccCultivation = CultivationLib::getForHarvesting($eStructure, $season);

		if($this->assertDecorPresent($ccCultivation->notEmpty(), 'une culture de la saison sur Récoltes') === FALSE) {
			return;
		}

		// Une récolte prévue donne une étendue à la série, que la ligne ne doit pas porter
		foreach($ccCultivation as $cCultivation) {
			foreach($cCultivation as $eCultivationHarvest) {
				$eCultivationHarvest['harvestWeeksExpected'] = [$season.'-W20'];
			}
		}

		$h = (string)new CultivationUi()->displayByHarvesting($ccCultivation);

		$this->assertTrue(str_contains($h, 'id="series-plan-bar"'), 'la barre des années de Récoltes');
		$this->assertFalse(str_contains($h, 'data-series-plan-first='), 'aucune série de la saison ne se masque par la fenêtre');
		$this->assertFalse(str_contains($h, 'id="series-plan-empty"'), 'ni état vide de la fenêtre sur Récoltes');

	}

	/**
	 * Séries ne rend que les colonnes de chiffres que l'Affichage allume, et nomme les autres dans data-series-plan-absent,
	 * que seriesPlan.js lit pour recharger l'écran quand on en allume une (`SeriesPlanConsole.display()`).
	 */
	public function testRenderedColumns(): void {

		$season = $this->getCultivation()['season'];

		$this->connectAs(planning: \structure\Role::FULL, columns: [\structure\Member::VARIETY, \structure\Member::LENGTH, \structure\Member::TOTAL]);

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);
		\work\ActionLib::getMainByStructure($eStructure);

		$ccCultivation = CultivationLib::getForArea($eStructure, $season, \structure\Member::PLANT);
		CultivationLib::fillHarvestedByWeek($eStructure, $season, $ccCultivation);

		$h = (string)new CultivationUi()->displayByArea($season, $eStructure, $ccCultivation);

		$this->assertTrue(str_contains($h, 'data-series-plan-setting="'.\structure\Member::LENGTH.'"'), 'le linéaire allumé est rendu');
		$this->assertTrue(str_contains($h, 'data-series-plan-setting="'.\structure\Member::TOTAL.'"'), 'l\'objectif de récolte allumé est rendu');
		$this->assertFalse(str_contains($h, 'data-series-plan-setting="'.\structure\Member::AREA.'"'), 'la surface éteinte n\'est pas rendue');
		$this->assertFalse(str_contains($h, 'data-series-plan-setting="'.\structure\Member::HARVESTED.'"'), 'la récolte obtenue éteinte n\'est pas rendue');
		$this->assertTrue(str_contains($h, 'data-series-plan-absent="'.implode(' ', [\structure\Member::AREA, \structure\Member::HARVESTED, \structure\Member::YIELD, \structure\Member::YIELD_EXPECTED, \structure\Member::SALES, \structure\Member::WORKED]).'"'), 'les colonnes éteintes sont nommées pour le rechargement');

	}

	public function testBoundToStructure(): void {

		$eSeries = $this->getCultivation()['series'];

		// La route lit la série dans la base de la structure demandée : celle de F1 n'y est pas, et un identifiant que F2
		// porterait aussi bute sur `validateProperty('structure')`
		$this->connectAs(planning: \structure\Role::FULL, structure: \structure\FixtureLib::F2);
		$this->assertTrue(in_array($this->callRoute($eSeries['id'], \structure\FixtureLib::F2), [\NotExistsAction::class, \NotAllowedAction::class], TRUE), 'la série de F1 sous l\'adresse de F2');

		$this->connectAs(planning: \structure\Role::FULL);
		$this->assertEquals(\NotExistsAction::class, $this->callRoute(0), 'une série qui n\'existe pas');

	}

	private function callRoute(int $id, int $structure = self::STRUCTURE): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		$input = ['id' => $structure, 'series' => $id];
		[$_GET, $_POST, $_REQUEST] = [$input, [], $input];

		try {
			$pages = \Route::getCompatiblePages('series/place:sheet');
			$pages[201] = new \ReflectionMethod(\Page::class, 'getIndexPages')->invoke(NULL, 'series/place:sheet');
			ksort($pages);

			\Page::execute($pages, new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			// La route a ouvert la base de sa structure : le cas suivant repart de celle du décor
			\structure\StructureLib::connectDatabase($this->eStructure, migrate: FALSE);
		}

	}

	private static function getMemberCache(): \ReflectionProperty {
		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
	}

	private function connectAs(string $planning = \structure\Role::DENIED, bool $observe = FALSE, int $structure = self::STRUCTURE, ?array $columns = NULL): void {

		$eUser = new \user\User(['id' => $this->userId++]);
		\user\ConnectionLib::setOnline($eUser);

		// Les propriétés que le chargement d'une structure lit sur son membre, que le produit pose toujours en base
		$eMember = new \structure\Member([
			'structure' => $structure,
			'viewSellingSales' => \structure\Member::SALE,
			'viewToolboxFavorites' => NULL,
			'viewSeriesColumns' => $columns,
			'viewSeriesHidden' => NULL,
			'viewSeriesMonths' => NULL,
			'viewSeriesTables' => NULL,
			'visitedAt' => \Clock::datetime(),
			'role' => new \structure\Role([
				'admin' => FALSE,
				'accounting' => \structure\Role::DENIED,
				'accountingAnalyze' => FALSE,
				'selling' => FALSE,
				'planning' => $planning,
				'productionAnalyze' => FALSE,
				'productionObserve' => $observe,
				'commercialisation' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$property = self::getMemberCache();
		$property->setValue(NULL, $property->getValue() + [
			$eUser['id'] => new \Collection([$structure => $eMember]),
		]);

	}

}
?>
