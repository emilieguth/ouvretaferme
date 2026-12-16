<?php
namespace series;

/**
 * Après la clôture d'une série, le panneau propose d'évaluer ses variétés (chantier bibliotheque, lot
 * L2-noter-apres-cloture) : celles que la structure n'a jamais évaluées, et celles dont la note a plus de
 * `PlantSetting::RATING_REFRESH_YEARS` ans. Les notes s'écrivent d'un coup par `plant/varietyRating:doRateCollection`,
 * qui peut aussi donner l'accord au partage, jamais le retirer.
 *
 * Le décor est la ferme F1 : espèces, variétés, séries et tranches se posent dans la transaction de la méthode. Les
 * espèces du décor naissent hors du légume, et la campagne ne couvre que lui : `createPlantVegetable()` les y range.
 *
 * Lancement : dev/test package=series file=SeriesCloseRate
 */
class SeriesCloseRateTest extends \planning\HarvestFixtureTest {

	/**
	 * Le décor n'a aucune production, et l'évaluation ne sert qu'au maraîchage et au légume de plein champ
	 * (`Structure::assertIntelligenceVegetable()`). Posée dans la mémoïsation de `Structure::productions()` et non en
	 * base, la production n'atteint pas le cache Redis des productions, qui survivrait à la transaction.
	 */
	public function setUp(): void {

		parent::setUp();

		new \ReflectionProperty(\structure\Structure::class, 'cProduction')->setValue(NULL, [$this->eStructure['id'] => new \Collection([new \structure\Production(['fqn' => 'maraichage'])])]);

	}

	public function tearDown(): void {

		new \ReflectionProperty(\structure\Structure::class, 'cProduction')->setValue(NULL, []);

		parent::tearDown();

	}

	/**
	 * Hors de build() : l'usage d'une espèce vient du référentiel à sa création, qu'aucun formulaire du décor ne pose.
	 */
	private function createPlantVegetable(): \plant\Plant {

		$ePlant = $this->createPlant();
		$ePlant['usageVegetable'] = TRUE;

		\plant\Plant::model()
			->select(['usageVegetable'])
			->update($ePlant);

		return $ePlant;

	}

	/**
	 * Hors de build() : une note ancienne ne se donne par aucun geste du produit, qui date toujours du jour.
	 */
	private function setRating(\plant\Variety $eVariety, string $status, ?int $overall = NULL, ?string $ratedAt = NULL): void {

		$eVariety['ratingStatus'] = $status;
		$eVariety['ratingOverall'] = $overall;
		$eVariety['ratedAt'] = $ratedAt;

		\plant\Variety::model()
			->select(['ratingStatus', 'ratingOverall', 'ratedAt'])
			->update($eVariety);

	}

	private function getVarietySaved(\plant\Variety $eVariety): \plant\Variety {

		return \plant\Variety::model()
			->select(['ratingStatus', 'ratingOverall', 'ratedAt'])
			->whereId($eVariety)
			->get();

	}

	/** Une série de l'espèce, une culture, et une tranche par variété. */
	private function createSeriesWith(\plant\Plant $ePlant, array $varieties): Series {

		$eSeries = $this->createSeries('Série évaluée '.uniqid());
		$eCultivation = $this->createCultivation($eSeries, $ePlant);

		foreach($varieties as $eVariety) {
			$this->createSlice($eCultivation, $eVariety, 100 / count($varieties));
		}

		return $eSeries;

	}

	private function getStructureSaved(): \structure\Structure {

		return \structure\Structure::model()
			->select(['consentData'])
			->whereId($this->eStructure)
			->get();

	}

	/**
	 * Hors de build() : l'accord au partage se retire par les paramètres, et un type de ferme ne change par aucun
	 * formulaire ; le décor pose l'état que le cas éprouve.
	 */
	private function setStructure(array $values): void {

		\structure\Structure::model()
			->whereId($this->eStructure)
			->update($values);

	}

	public function testListKeepsWhatIsToRate(): void {

		$ePlant = $this->createPlantVegetable();

		$eVarietyWaiting = $this->createVariety($ePlant);
		$eVarietyRecent = $this->createVariety($ePlant);
		$eVarietyOld = $this->createVariety($ePlant);
		$eVarietySkipped = $this->createVariety($ePlant);

		$this->setRating($eVarietyRecent, \plant\Variety::RATED, 4, date('Y-m-d', \Clock::shift('- 1 year')));
		$this->setRating($eVarietyOld, \plant\Variety::RATED, 3, date('Y-m-d', \Clock::shift('- 3 year')));
		$this->setRating($eVarietySkipped, \plant\Variety::SKIPPED);

		$ePlantOther = $this->createPlant();
		$eVarietyOther = $this->createVariety($ePlantOther);

		$cSeries = new \Collection();
		$cSeries[] = $this->createSeriesWith($ePlant, [$eVarietyWaiting, $eVarietyRecent, $eVarietyOld, $eVarietySkipped]);
		$cSeries[] = $this->createSeriesWith($ePlantOther, [$eVarietyOther]);

		$cPlant = \plant\VarietyRatingLib::getToRateBySeries($this->eStructure, $cSeries);

		$this->assertEquals([$ePlant['id']], $cPlant->getIds(), 'seule l\'espèce légumière est proposée');
		$this->assertEquals(
			[$eVarietyWaiting['id'], $eVarietyOld['id']],
			array_values(array_intersect([$eVarietyWaiting['id'], $eVarietyRecent['id'], $eVarietyOld['id'], $eVarietySkipped['id']], $cPlant[$ePlant['id']]['cVariety']->getIds())),
			'la variété jamais évaluée et celle de plus de deux ans reviennent, la récente et l\'ignorée non'
		);
		$this->assertEquals(2, $cPlant[$ePlant['id']]['cVariety']->count());

	}

	public function testRatedAtFollowsTheStatus(): void {

		$this->setClock('2026-12-06 10:00:00');

		$eVariety = $this->createVariety();

		\plant\VarietyLib::updateRatingStatus($eVariety, \plant\Variety::RATED);
		$this->assertEquals('2026-12-06', $this->getVarietySaved($eVariety)['ratedAt'], 'une note se date du jour');

		$this->setRating($eVariety, \plant\Variety::RATED, 4, '2024-11-15');
		\plant\VarietyLib::updateRatingStatus($eVariety, \plant\Variety::SKIPPED);
		$this->assertEquals('2024-11-15', $this->getVarietySaved($eVariety)['ratedAt'], 'ignorer garde la date de la dernière note');

		\plant\VarietyLib::updateRatingStatus($eVariety, \plant\Variety::WAITING);
		$this->assertEquals(NULL, $this->getVarietySaved($eVariety)['ratedAt'], 'un avis retiré perd sa date');

	}

	public function testCloseOpensTheRating(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$ePlant = $this->createPlantVegetable();
		$eSeries = $this->createSeriesWith($ePlant, [$this->createVariety($ePlant)]);
		$eSeriesEmpty = $this->createSeries('Série sans variété '.uniqid());

		$action = $this->executePage('series/series:doCloseCollection', ['structure' => $this->eStructure['id'], 'ids' => [$eSeries['id']]], 'POST');
		$this->assertEquals(\ViewAction::class, get_class($action), 'une variété à évaluer : le panneau passe à l\'évaluation');

		$action = $this->executePage('series/series:doCloseCollection', ['structure' => $this->eStructure['id'], 'ids' => [$eSeriesEmpty['id']]], 'POST');
		$this->assertEquals(\ReloadAction::class, get_class($action), 'rien à évaluer : la clôture recharge comme avant');

		$this->assertEquals(Series::CLOSED, Series::model()->select(['status'])->whereId($eSeries)->get()['status'], 'la série est close avant que le panneau change');

	}

	public function testRateCollectionWrites(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$this->setClock('2026-12-06 10:00:00');

		$ePlant = $this->createPlantVegetable();
		$eVarietyRated = $this->createVariety($ePlant);
		$eVarietyLeft = $this->createVariety($ePlant);

		$action = $this->executePage('plant/varietyRating:doRateCollection', [
			'structure' => $this->eStructure['id'],
			'ids' => [$eVarietyRated['id'], $eVarietyLeft['id']],
			'ratingOverall' => [$eVarietyRated['id'] => '4', $eVarietyLeft['id'] => ''],
		], 'POST');

		$this->assertEquals(\ReloadAction::class, get_class($action));

		$eVarietySaved = $this->getVarietySaved($eVarietyRated);
		$this->assertEquals(\plant\Variety::RATED, $eVarietySaved['ratingStatus']);
		$this->assertEquals(4, $eVarietySaved['ratingOverall']);
		$this->assertEquals('2026-12-06', $eVarietySaved['ratedAt']);

		$eVarietySaved = $this->getVarietySaved($eVarietyLeft);
		$this->assertEquals(\plant\Variety::WAITING, $eVarietySaved['ratingStatus'], 'une variété sans étoile n\'écrit rien');
		$this->assertEquals(NULL, $eVarietySaved['ratedAt']);

	}

	/**
	 * Hors de build() : un critère du référentiel ne se crée par aucun formulaire de ce paquet, et l'espèce le retient
	 * comme le fait `plant/criterion:doToggle`.
	 */
	private function createCriterionFor(\plant\Plant $ePlant): \reference\PlantCriterion {

		$ePlantCriterion = new \reference\PlantCriterion(['name' => 'Critère '.uniqid(), 'type' => \reference\PlantCriterion::QUALITY, 'status' => \reference\PlantCriterion::ACTIVE]);

		\reference\PlantCriterion::model()->insert($ePlantCriterion);

		\plant\Plant::model()->update($ePlant, ['criteria' => [(string)$ePlantCriterion['id']]]);

		return $ePlantCriterion;

	}

	private function getCriteriaSaved(\plant\Variety $eVariety): array {

		$values = [];

		$cVarietyRating = \plant\VarietyRating::model()
			->select(['criterion', 'value'])
			->whereVariety($eVariety)
			->getCollection();

		foreach($cVarietyRating as $eVarietyRating) {
			$values[$eVarietyRating['criterion']['id']] = $eVarietyRating['value'];
		}

		return $values;

	}

	/**
	 * Une variété ouverte (`ratingList[<variété>]`) poste ses critères avec sa note ; une variété notée sans être
	 * ouverte garde ceux qu'elle avait.
	 */
	public function testRateCollectionWritesCriteria(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$this->setClock('2026-12-06 10:00:00');

		$ePlant = $this->createPlantVegetable();
		$ePlantCriterion = $this->createCriterionFor($ePlant);

		$eVarietyOpened = $this->createVariety($ePlant);
		$eVarietyKept = $this->createVariety($ePlant);

		$eVarietyRating = new \plant\VarietyRating([
			'structure' => $this->eStructure,
			'variety' => $eVarietyKept,
			'criterion' => $ePlantCriterion,
			'value' => 2,
		]);

		\plant\VarietyRating::model()->insert($eVarietyRating);

		$action = $this->executePage('plant/varietyRating:doRateCollection', [
			'structure' => $this->eStructure['id'],
			'ids' => [$eVarietyOpened['id'], $eVarietyKept['id']],
			'ratingOverall' => [$eVarietyOpened['id'] => '4', $eVarietyKept['id'] => '3'],
			'ratingList' => [$eVarietyOpened['id'] => '1'],
			'value' => [
				$eVarietyOpened['id'] => [$ePlantCriterion['id'] => '5'],
				$eVarietyKept['id'] => [$ePlantCriterion['id'] => '1'],
			],
		], 'POST');

		$this->assertEquals(\ReloadAction::class, get_class($action));

		$this->assertEquals(4, $this->getVarietySaved($eVarietyOpened)['ratingOverall']);
		$this->assertEquals([$ePlantCriterion['id'] => 5], $this->getCriteriaSaved($eVarietyOpened), 'la variété ouverte écrit ses critères');

		$this->assertEquals(3, $this->getVarietySaved($eVarietyKept)['ratingOverall']);
		$this->assertEquals([$ePlantCriterion['id'] => 2], $this->getCriteriaSaved($eVarietyKept), 'une variété fermée garde ses critères, quoi que porte value');

	}

	public function testRateCollectionGivesConsent(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$this->setStructure(['consentData' => FALSE]);

		$ePlant = $this->createPlantVegetable();
		$eVariety = $this->createVariety($ePlant);

		$input = [
			'structure' => $this->eStructure['id'],
			'ids' => [$eVariety['id']],
			'ratingOverall' => [$eVariety['id'] => '5'],
		];

		$action = $this->executePage('plant/varietyRating:doRateCollection', $input + ['consentData' => '0'], 'POST');
		$this->assertEquals(\NotAllowedAction::class, get_class($action), 'sans accord, une note est refusée');
		$this->assertEquals(\plant\Variety::WAITING, $this->getVarietySaved($eVariety)['ratingStatus']);

		$action = $this->executePage('plant/varietyRating:doRateCollection', $input + ['consentData' => '1'], 'POST');
		$this->assertEquals(\ReloadAction::class, get_class($action));
		$this->assertTrue($this->getStructureSaved()['consentData'], 'l\'interrupteur donne l\'accord avec les notes');
		$this->assertEquals(5, $this->getVarietySaved($eVariety)['ratingOverall']);

	}

	public function testRateCollectionNeverWithdrawsConsent(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eVariety = $this->createVariety($this->createPlantVegetable());

		$this->executePage('plant/varietyRating:doRateCollection', [
			'structure' => $this->eStructure['id'],
			'ids' => [$eVariety['id']],
			'ratingOverall' => [$eVariety['id'] => ''],
			'consentData' => '0',
		], 'POST');

		$this->assertTrue($this->getStructureSaved()['consentData'], 'retirer l\'accord reste aux paramètres');

	}

	public function testRateCollectionRefusesNonVegetable(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eVariety = $this->createVariety($this->createPlant());

		$action = $this->executePage('plant/varietyRating:doRateCollection', [
			'structure' => $this->eStructure['id'],
			'ids' => [$eVariety['id']],
			'ratingOverall' => [$eVariety['id'] => '3'],
		], 'POST');

		$this->assertEquals(\NotExpectedAction::class, get_class($action), 'une espèce hors de la campagne ne se note pas');
		$this->assertEquals(\plant\Variety::WAITING, $this->getVarietySaved($eVariety)['ratingStatus']);

	}

	/**
	 * Un membre qui n'administre pas la structure ne clôt pas de série (`Series::canWrite()`), et la route ne lui
	 * laisse rien noter : la note se donne sous la garde de Variétés préférées (`Structure::assertIntelligenceVegetable()`).
	 */
	public function testPlannerNeitherClosesNorRates(): void {

		$eUserPlanner = \user\UserLib::getByEmail('decor.f1.planning@example.org');

		if($this->assertDecorPresent($eUserPlanner->notEmpty(), 'decor.f1.planning@example.org, membre au planning de F1') === FALSE) {
			return;
		}

		$ePlant = $this->createPlantVegetable();
		$eVariety = $this->createVariety($ePlant);
		$eSeries = $this->createSeriesWith($ePlant, [$eVariety]);

		$eUserOnline = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($eUserPlanner);

		try {

			$action = $this->executePage('series/series:doCloseCollection', ['structure' => $this->eStructure['id'], 'ids' => [$eSeries['id']]], 'POST');
			$this->assertEquals(\NotAllowedAction::class, get_class($action), 'la clôture est refusée avant l\'évaluation');

			$action = $this->executePage('plant/varietyRating:doRateCollection', [
				'structure' => $this->eStructure['id'],
				'ids' => [$eVariety['id']],
				'ratingOverall' => [$eVariety['id'] => '4'],
			], 'POST');
			$this->assertDiffer(\ReloadAction::class, get_class($action), 'la route refuse un membre qui n\'administre pas');

		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

		$this->assertEquals(\plant\Variety::WAITING, $this->getVarietySaved($eVariety)['ratingStatus']);

	}

	/** Une structure sans production légumière ne passe pas la garde, même administrée. */
	public function testRateCollectionRefusesWithoutVegetable(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eVariety = $this->createVariety($this->createPlantVegetable());

		new \ReflectionProperty(\structure\Structure::class, 'cProduction')->setValue(NULL, [$this->eStructure['id'] => new \Collection([new \structure\Production(['fqn' => 'elevage'])])]);

		$action = $this->executePage('plant/varietyRating:doRateCollection', [
			'structure' => $this->eStructure['id'],
			'ids' => [$eVariety['id']],
			'ratingOverall' => [$eVariety['id'] => '4'],
		], 'POST');

		$this->assertDiffer(\ReloadAction::class, get_class($action), 'sans légume, la route refuse');
		$this->assertEquals(\plant\Variety::WAITING, $this->getVarietySaved($eVariety)['ratingStatus']);

	}

	public function testRateCollectionRefusesConsentOnSchool(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$this->setStructure(['consentData' => FALSE, 'producerType' => \structure\Structure::SCHOOL]);

		$eVariety = $this->createVariety($this->createPlantVegetable());

		$action = $this->executePage('plant/varietyRating:doRateCollection', [
			'structure' => $this->eStructure['id'],
			'ids' => [$eVariety['id']],
			'ratingOverall' => [$eVariety['id'] => '3'],
			'consentData' => '1',
		], 'POST');

		$this->assertDiffer(\ReloadAction::class, get_class($action), 'une ferme école ne donne pas l\'accord par ce panneau');
		$this->assertFalse($this->getStructureSaved()['consentData']);

	}

}
?>
