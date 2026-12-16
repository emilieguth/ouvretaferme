<?php
namespace series;

/**
 * L'objectif d'une série modifié dans la carte de la série armée du bac de l'Assolement : la saisie rapide l'écrit, et
 * avec `origin=place` la réponse redessine la carte sur place (`series/place:doQuick`) au lieu de recharger le panneau.
 * Le champ ne s'offre que sous la garde de la route, `canWrite()` et `acceptUpdate()`, et la route refuse tout ce que
 * le champ n'offre pas : une série d'une autre structure, une série clôturée, un membre qui ne gère pas la structure,
 * une valeur que le schéma refuse, une propriété hors de la saisie rapide.
 *
 * Les routes se jouent sur la structure du décor, dans la transaction du test.
 *
 * Lancement : dev/test package=series file=PlaceFigures
 */
class PlaceFiguresTest extends SeriesFixtureTest {

	// La saisie rapide poste vers cette action : sa présence dans le rendu est ce qui ouvre le champ
	const ACTION = 'data-ajax-form="/@module/series/Series/doQuick"';

	const EMAIL_PLANNING = 'decor.f1.planning@example.org';

	/**
	 * Une série en planches : le linéaire est écrit, et la réponse redessine chaque carte de la série, une par culture.
	 */
	public function testLengthFromPlace(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eSeries = $this->createSeriesBed();
		$eCultivation = $this->createCultivation($eSeries);

		$action = $this->run(['id' => $eSeries['id'], 'property' => 'lengthTarget', 'lengthTarget' => '150']);

		if($this->assertTrue($action instanceof \ViewAction, 'depuis la carte, la saisie redessine la carte') === FALSE) {
			return;
		}

		$this->assertEquals(150, Series::model()->select(['lengthTarget'])->whereId($eSeries['id'])->get()['lengthTarget'], 'le linéaire est écrit');
		$this->assertEquals([$eCultivation['id']], $this->getData($action)->cCultivation->getIds(), 'la carte de chaque culture de la série est redessinée');

	}

	/**
	 * Une série en surface : la saisie porte sur la surface, dans son unité.
	 */
	public function testAreaFromPlace(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation();
		$eSeries = $eCultivation['series'];

		$action = $this->run(['id' => $eSeries['id'], 'property' => 'areaTarget', 'areaTarget' => '40']);

		$this->assertTrue($action instanceof \ViewAction, 'la surface se modifie depuis la carte');
		$this->assertEquals(40, Series::model()->select(['areaTarget'])->whereId($eSeries['id'])->get()['areaTarget'], 'la surface est écrite');

	}

	/**
	 * Le champ suit la garde de la route : offert à qui gère la structure sur une série ouverte, retiré sur une série
	 * clôturée, et à un membre qui ne fait que planifier.
	 */
	public function testFieldFollowsRouteGuard(): void {

		if($this->requireMember() === FALSE or $this->requirePlanning() === FALSE) {
			return;
		}

		$eSeries = $this->createSeriesBed();
		$eSeries = SeriesLib::getById($eSeries['id']);

		$this->assertTrue(str_contains(PlaceUi::getPlaceFigures($eSeries), self::ACTION), 'qui gère la structure modifie l\'objectif d\'une série ouverte');

		$this->online($this->getPlanning());
		$this->assertFalse(str_contains(PlaceUi::getPlaceFigures($eSeries), self::ACTION), 'un membre qui planifie lit l\'objectif sans le modifier');

		$this->online($this->getMember());
		$this->closeSeries($eSeries);
		$this->assertFalse(str_contains(PlaceUi::getPlaceFigures(SeriesLib::getById($eSeries['id'])), self::ACTION), 'l\'objectif d\'une série clôturée se lit sans se modifier');

	}

	/**
	 * Une série d'une autre structure est refusée, et rien ne s'écrit sur elle.
	 */
	public function testForeignRefused(): void {

		if($this->requireMember() === FALSE or $this->requireStructureForeign() === FALSE) {
			return;
		}

		$eSeries = $this->createSeriesForeign();

		$action = $this->run(['id' => $eSeries['id'], 'property' => 'lengthTarget', 'lengthTarget' => '150']);

		$this->assertFalse($action instanceof \ViewAction, 'la série d\'une autre structure n\'est pas redessinée');
		$this->assertEquals(100, Series::model()->select(['lengthTarget'])->whereId($eSeries['id'])->get()['lengthTarget'], 'le linéaire de l\'autre structure n\'est pas écrit');

	}

	/**
	 * Une série clôturée est refusée par `acceptUpdate()`, et rien ne s'écrit.
	 */
	public function testClosedRefused(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eSeries = $this->createSeriesBed();
		$this->closeSeries($eSeries);

		$action = $this->run(['id' => $eSeries['id'], 'property' => 'lengthTarget', 'lengthTarget' => '150']);

		$this->assertFalse($action instanceof \ViewAction, 'une série clôturée n\'est pas redessinée');
		$this->assertEquals(100, Series::model()->select(['lengthTarget'])->whereId($eSeries['id'])->get()['lengthTarget'], 'le linéaire n\'est pas écrit');

	}

	/**
	 * Un membre qui planifie sans gérer la structure est refusé, même depuis la carte.
	 */
	public function testPlanningRefused(): void {

		if($this->requireMember() === FALSE or $this->requirePlanning() === FALSE) {
			return;
		}

		$eSeries = $this->createSeriesBed();

		$action = $this->run(['id' => $eSeries['id'], 'property' => 'lengthTarget', 'lengthTarget' => '150'], $this->getPlanning());

		$this->assertFalse($action instanceof \ViewAction, 'la saisie d\'un membre qui planifie n\'est pas redessinée');
		$this->assertEquals(100, Series::model()->select(['lengthTarget'])->whereId($eSeries['id'])->get()['lengthTarget'], 'le linéaire n\'est pas écrit');

	}

	/**
	 * Zéro et une valeur négative sont refusés par le schéma, et rien ne s'écrit.
	 */
	public function testZeroAndNegativeRefused(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eSeries = $this->createSeriesBed();

		foreach(['0', '-5'] as $value) {

			$action = $this->run(['id' => $eSeries['id'], 'property' => 'lengthTarget', 'lengthTarget' => $value]);

			$this->assertTrue($action instanceof \FailAction, 'le linéaire '.$value.' est refusé');
			$this->assertEquals(100, Series::model()->select(['lengthTarget'])->whereId($eSeries['id'])->get()['lengthTarget'], 'le linéaire '.$value.' n\'est pas écrit');

		}

	}

	/**
	 * Une propriété hors de la saisie rapide lève `NotAllowedAction`, et rien ne s'écrit.
	 */
	public function testPropertyOutsideRefused(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eSeries = $this->createSeriesBed();

		$action = $this->run(['id' => $eSeries['id'], 'property' => 'area', 'area' => '500']);

		$this->assertTrue($action instanceof \NotAllowedAction, 'la surface assolée ne se saisit pas sur place');
		$this->assertEquals(NULL, Series::model()->select(['area'])->whereId($eSeries['id'])->get()['area'], 'la surface assolée n\'est pas écrite');

	}

	/**
	 * Le jumeau d'une série en planches du décor chez une autre structure, posé par le modèle : `SeriesLib::create()`
	 * borne la série à la structure connectée, et le témoin n'a besoin que d'une ligne portant une autre structure.
	 */
	private function createSeriesForeign(): Series {

		$this->stopOnClosedTransaction('avant createSeriesForeign()');

		$eSeries = new Series([
			'structure' => $this->getStructureForeign(),
			'sequence' => new \sequence\Sequence(),
			'name' => 'Série en planches d\'une autre structure',
			'cycle' => Series::ANNUAL,
			'use' => Series::BED,
			'mode' => Series::OPEN_FIELD,
			'season' => $this->getSeason(),
			'plants' => 1,
			'areaTarget' => NULL,
			'lengthTarget' => 100,
			'bedWidth' => 80,
			'alleyWidth' => 40,
			'perennialFirst' => new Series(),
			'duplicateOf' => new Series(),
			'createdBy' => $this->getMember(),
		]);

		Series::model()->insert($eSeries);

		return $eSeries;

	}

	/** Le membre du décor qui planifie sans gérer la structure (`FixtureLib::ROLE_PLANNING`). */
	private function getPlanning(): \user\User {

		return $this->once('planning', fn() => \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::EMAIL_PLANNING)
			->get());

	}

	private function requirePlanning(): bool {

		$eUser = $this->getPlanning();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le membre '.self::EMAIL_PLANNING.' du décor') === FALSE) {
			return FALSE;
		}

		$this->online($eUser);
		$canManage = $this->eStructure->canManage();
		$this->online($this->getMember());

		return $this->assertDecorPresent($canManage === FALSE, 'le membre '.self::EMAIL_PLANNING.' planifie sans gérer la structure '.static::STRUCTURE);

	}

	private function online(\user\User $eUser): void {

		\structure\MemberLib::clearCache();
		\user\ConnectionLib::setOnline($eUser);

	}

	private function getData(\Action $action): \stdClass {

		return new \ReflectionProperty($action, 'data')->getValue($action);

	}

	private function run(array $input, \user\User $eUser = new \user\User()): \Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$this->online($eUser->empty() ? $this->getMember() : $eUser);

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];

		$input = ['structure' => (string)$this->eStructure['id'], 'origin' => 'place'] + $input;
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input];

		try {
			\Page::execute(\Route::getCompatiblePages('@module/series/Series/doQuick'), new \stdClass());
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$requestMethod->setValue(NULL, $requestMethodBefore);
			$this->online($this->getMember());
			\dev\ErrorPhpLib::resetHiddenParameters();
		}

		throw new \Exception('@module/series/Series/doQuick n\'a levé aucune action');

	}

}
?>
