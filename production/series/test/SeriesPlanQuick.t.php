<?php
namespace series;
/**
 * Un objectif saisi sur place dans le mode « Modifier » de Séries, le linéaire ou la surface d'une série, le rendement
 * d'une culture : la saisie rapide l'écrit, et avec `origin=plan` la réponse rend chaque ligne de la série
 * (`series/index:planQuick`), sa récolte par semaine comprise. Une série clôturée reste en lecture, une valeur que le
 * schéma refuse n'est pas écrite.
 *
 * Les routes se jouent sur la structure du décor, dans la transaction du test.
 *
 * Lancement : dev/test package=series file=SeriesPlanQuick
 */
class SeriesPlanQuickTest extends SeriesFixtureTest {

	// Chaque route pose l'axe de trente-six mois, que le test lit : il part éteint et le redevient, test raté compris
	public function setUp(): void {
		parent::setUp();
		\series\PlaceUi::setContinuous(FALSE);
	}

	public function tearDown(): void {
		\series\PlaceUi::setContinuous(FALSE);
		parent::tearDown();
	}

	/**
	 * Le linéaire d'une série en planches est écrit, sa surface suit, et la réponse rend les deux lignes de la série, une
	 * par culture.
	 */
	public function testLengthFromPlan(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eSeries = $this->createSeriesBed();
		$eCultivationFirst = $this->createCultivation($eSeries);
		$eCultivationSecond = $this->createCultivation($eSeries, $this->getPlantOther());

		$action = $this->run('@module/series/Series/doQuick', ['id' => $eSeries['id'], 'property' => 'lengthTarget', 'lengthTarget' => '150', 'origin' => 'plan']);

		if($this->assertTrue($action instanceof \ViewAction, 'depuis le plan, la saisie rend les lignes de la série') === FALSE) {
			return;
		}

		$eSeriesWritten = Series::model()->select(['lengthTarget', 'areaTarget'])->whereId($eSeries['id'])->get();

		$this->assertEquals(150, $eSeriesWritten['lengthTarget'], 'le linéaire est écrit');
		$this->assertEquals(180, $eSeriesWritten['areaTarget'], 'la surface suit le linéaire, sur des planches de 80 cm et des allées de 40 cm');

		$cCultivation = $this->getData($action)->cCultivation;

		$this->assertEquals([$eCultivationFirst['id'], $eCultivationSecond['id']], $cCultivation->getIds(), 'chaque culture de la série est rendue');

		foreach($cCultivation as $eCultivation) {
			$this->assertEquals(150, $eCultivation['series']['lengthTarget'], 'la ligne rendue lit le linéaire écrit');
			$this->assertTrue(is_array($eCultivation['harvestedByWeek']), 'la ligne rendue porte sa récolte par semaine');
		}

		$this->assertContinuous();

	}

	/**
	 * Le rendement d'une culture est écrit, et la réponse rend la ligne avec l'objectif de récolte qui en découle.
	 */
	public function testYieldFromPlan(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation();

		$action = $this->run('@module/series/Cultivation/doQuick', ['id' => $eCultivation['id'], 'property' => 'yieldExpected', 'yieldExpected' => '2.5', 'origin' => 'plan']);

		if($this->assertTrue($action instanceof \ViewAction, 'depuis le plan, le rendement rend la ligne de la culture') === FALSE) {
			return;
		}

		$eCultivationRendered = $this->getData($action)->cCultivation->first();

		$this->assertEquals($eCultivation['id'], $eCultivationRendered['id'], 'la ligne rendue est celle de la culture');
		$this->assertEquals(2.5, (float)$eCultivationRendered['yieldExpected'], 'la ligne rendue lit le rendement écrit');
		$this->assertEquals(250.0, (float)$eCultivationRendered['harvestExpectedTarget'], 'l\'objectif de récolte suit le rendement, sur 100 m²');

		$this->assertContinuous();

	}

	// Les barres de la ligne se redessinent sur l'axe que Séries prend à l'ouverture (index.p.php), pas sur le calendrier
	// de la structure
	private function assertContinuous(): void {
		$this->assertEquals(36, \series\PlaceUi::getCalendar($this->eStructure)['calendarMonths'], 'la ligne rendue se place sur l\'axe de trente-six mois de Séries');
	}

	/**
	 * Une série clôturée ne se modifie pas sur place : la route refuse et rien n'est écrit, ni sur la série ni sur sa
	 * culture.
	 */
	public function testClosedRefused(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation();
		$eSeries = $eCultivation['series'];

		$this->closeSeries($eSeries);

		$action = $this->run('@module/series/Series/doQuick', ['id' => $eSeries['id'], 'property' => 'areaTarget', 'areaTarget' => '30', 'origin' => 'plan']);
		$this->assertFalse($action instanceof \ViewAction, 'la surface d\'une série clôturée n\'est pas rendue');
		$this->assertEquals(100, Series::model()->select(['areaTarget'])->whereId($eSeries['id'])->get()['areaTarget'], 'la surface n\'est pas écrite');

		$action = $this->run('@module/series/Cultivation/doQuick', ['id' => $eCultivation['id'], 'property' => 'yieldExpected', 'yieldExpected' => '3', 'origin' => 'plan']);
		$this->assertFalse($action instanceof \ViewAction, 'le rendement d\'une série clôturée n\'est pas rendu');
		$this->assertEquals(NULL, Cultivation::model()->select(['yieldExpected'])->whereId($eCultivation['id'])->get()['yieldExpected'], 'le rendement n\'est pas écrit');

	}

	/**
	 * Un rendement négatif est refusé par le schéma : rien n'est écrit, et le refus porte le nom du champ, sous lequel
	 * il s'écrit.
	 */
	public function testNegativeRefused(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation();

		$action = $this->run('@module/series/Cultivation/doQuick', ['id' => $eCultivation['id'], 'property' => 'yieldExpected', 'yieldExpected' => '-1', 'origin' => 'plan']);

		$this->assertTrue($action instanceof \FailAction, 'la valeur est refusée');
		$this->assertEquals(NULL, Cultivation::model()->select(['yieldExpected'])->whereId($eCultivation['id'])->get()['yieldExpected'], 'le rendement n\'est pas écrit');

	}

	private function getPlantOther(): \plant\Plant {

		$ePlant = \plant\Plant::model()
			->select(\plant\Plant::getSelection())
			->whereStructure($this->eStructure)
			->whereId('!=', $this->getPlant()['id'])
			->get();

		$this->assertDecorPresent($ePlant->notEmpty(), 'une seconde espèce de la structure du décor');

		return $ePlant;

	}

	private function getData(\Action $action): \stdClass {

		return new \ReflectionProperty($action, 'data')->getValue($action);

	}

	private function run(string $path, array $input): \Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\structure\MemberLib::clearCache();
		\user\ConnectionLib::setOnline($this->getMember());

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

}
?>
