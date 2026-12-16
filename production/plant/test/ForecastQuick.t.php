<?php
namespace plant;

/**
 * Une valeur saisie sur place dans le panneau des séries du prévisionnel, le rendement d'une culture ou la surface
 * d'une série : la réponse porte de quoi rendre, derrière le panneau, la ligne de chaque espèce touchée et la tête de
 * l'écran (`plant/forecast:doQuick`). Ailleurs, la même saisie ne recharge que son panneau.
 *
 * Les routes se jouent sur la structure du décor (F1), dans la transaction du test.
 *
 * Lancement : dev/test package=plant file=ForecastQuick
 */
class ForecastQuickTest extends \series\SeriesFixtureTest {

	private function createForecast(Plant $ePlant): Forecast {

		$eForecast = new Forecast([
			'structure' => $this->eStructure,
			'season' => $this->getSeason(),
			'plant' => $ePlant,
			'unit' => Forecast::KG,
			'quantity' => 10,
			'privatePrice' => 2.0,
			'privatePart' => 100,
			'proPrice' => NULL,
			'proPart' => 0,
		]);

		// Sans ForecastLib::create() ni build() : le décor pose une prévision valide, aux parts complémentaires, sur une
		// saison de la structure
		Forecast::model()->insert($eForecast);

		return $eForecast;

	}

	/**
	 * Le rendement saisi depuis le prévisionnel est écrit, et la réponse rend la ligne de l'espèce, qui n'est plus sans
	 * rendement, avec la tête de l'écran.
	 */
	public function testYieldFromForecast(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation();
		$ePlant = $eCultivation['plant'];
		$this->createForecast($ePlant);

		$action = $this->run('@module/series/Cultivation/doQuick', ['id' => $eCultivation['id'], 'property' => 'yieldExpected', 'yieldExpected' => '2', 'origin' => 'forecast']);

		if($this->assertTrue($action instanceof \ViewAction, 'depuis le prévisionnel, la saisie rend l\'écran derrière le panneau') === FALSE) {
			return;
		}

		$data = $this->getData($action);

		$this->assertEquals(2.0, (float)\series\Cultivation::model()->select(['yieldExpected'])->whereId($eCultivation['id'])->get()['yieldExpected'], 'le rendement est écrit');
		$this->assertEquals([$ePlant['id']], $data->cPlant->getIds(), 'la ligne rendue est celle de l\'espèce de la culture');
		$this->assertEquals(0, $data->ccForecast[$ePlant['id']]->first()['withoutYield'], 'l\'espèce n\'est plus sans rendement');
		$this->assertTrue(isset($data->month, $data->monthTotals), 'la tête de l\'écran est rendue avec la ligne');

	}

	/**
	 * Hors du prévisionnel, la même saisie garde sa réponse : son panneau se recharge, rien d'autre.
	 */
	public function testYieldElsewhere(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation();

		$action = $this->run('@module/series/Cultivation/doQuick', ['id' => $eCultivation['id'], 'property' => 'yieldExpected', 'yieldExpected' => '2']);

		$this->assertTrue($action instanceof \ReloadLayerAction, 'sans origine, seul le panneau se recharge');

	}

	/**
	 * Qui planifie sans lire le prévisionnel écrit le rendement, mais une origine forgée ne lui rend pas les chiffres
	 * de vente de l'écran : sa saisie ne recharge que son panneau.
	 */
	public function testYieldWithoutAnalyze(): void {

		$eCultivation = $this->createCultivation();
		$this->createForecast($eCultivation['plant']);

		$action = $this->run('@module/series/Cultivation/doQuick', ['id' => $eCultivation['id'], 'property' => 'yieldExpected', 'yieldExpected' => '2', 'origin' => 'forecast'], planner: TRUE);

		$this->assertTrue($action instanceof \ReloadLayerAction, 'sans le droit d\'analyse, seul le panneau se recharge');
		$this->assertEquals(2.0, (float)\series\Cultivation::model()->select(['yieldExpected'])->whereId($eCultivation['id'])->get()['yieldExpected'], 'le rendement est écrit');

	}

	/**
	 * La surface d'une série change la récolte de chacune de ses espèces : la réponse rend la ligne de l'espèce que le
	 * prévisionnel montre.
	 */
	public function testAreaFromForecast(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation();
		$ePlant = $eCultivation['plant'];
		$this->createForecast($ePlant);

		$action = $this->run('@module/series/Series/doQuick', ['id' => $eCultivation['series']['id'], 'property' => 'areaTarget', 'areaTarget' => '30', 'origin' => 'forecast']);

		if($this->assertTrue($action instanceof \ViewAction, 'depuis le prévisionnel, la surface rend l\'écran derrière le panneau') === FALSE) {
			return;
		}

		$this->assertEquals([$ePlant['id']], $this->getData($action)->cPlant->getIds(), 'la ligne rendue est celle de l\'espèce de la série');

	}

	private function getData(\Action $action): \stdClass {

		return new \ReflectionProperty($action, 'data')->getValue($action);

	}

	/**
	 * Joue la route sous le premier membre de l'équipe, ou, avec `planner`, sous un membre qui planifie sans lire le
	 * prévisionnel, posé dans le cache des membres comme le fait `toolbox/test/Rights.t.php` : l'équipe du décor
	 * n'a pas ce rôle.
	 */
	private function run(string $path, array $input, bool $planner = FALSE): \Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\structure\MemberLib::clearCache();

		if($planner) {
			$this->connectPlanner();
		} else {
			\user\ConnectionLib::setOnline($this->getMember());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];

		$input = ['structure' => (string)$this->eStructure['id']] + $input;
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input];

		try {
			\Page::execute(\Route::getCompatiblePages($path), new \stdClass());
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$requestMethod->setValue(NULL, $requestMethodBefore);
			\structure\MemberLib::clearCache();
			\dev\ErrorPhpLib::resetHiddenParameters();
		}

		throw new \Exception($path.' n\'a levé aucune action');

	}

	private function connectPlanner(): void {

		// Un identifiant hors de la table des utilisateurs : ce membre n'existe que dans le cache
		$eUser = new \user\User(['id' => 940000]);
		\user\ConnectionLib::setOnline($eUser);

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			// Le chargement de la structure lit la vue de ventes et les outils épinglés du membre, et écrit la visite du
			// jour quand elle manque : déjà datée d'aujourd'hui, ce membre sans ligne en base n'est pas écrit
			'viewSellingSales' => \structure\Member::SALE,
			'viewToolboxFavorites' => NULL,
			'visitedAt' => \Clock::datetime(),
			'role' => new \structure\Role([
				'admin' => FALSE,
				'accounting' => \structure\Role::DENIED,
				'accountingAnalyze' => FALSE,
				'selling' => FALSE,
				'planning' => \structure\Role::FULL,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$property = new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
		$property->setValue(NULL, $property->getValue() + [
			$eUser['id'] => new \Collection([$this->eStructure['id'] => $eMember]),
		]);

	}

}
?>
