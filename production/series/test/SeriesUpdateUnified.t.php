<?php
namespace series;
/**
 * L'écran qui modifie la série et ses productions d'un même enregistrement (SeriesUi::update()), lu par
 * SeriesLib::prepareUpdate() puis écrit par SeriesLib::updateWithCultivations().
 *
 * Une production qui porte `cultivation[n]` se modifie, une autre se crée, et une production de la série
 * absente du formulaire se supprime. Les refus arrivent avant toute écriture : une série sans production,
 * une production d'une autre série. Une implantation faite ne se déplace pas, même postée, et la saison
 * change avec une semaine d'implantation sans que l'une écrase l'autre.
 *
 * Lancement : dev/test package=series file=SeriesUpdateUnified
 */
class SeriesUpdateUnifiedTest extends SeriesFixtureTest {

	/**
	 * Le formulaire tel que l'écran le poste, une entrée par production : l'espèce, l'identifiant d'une
	 * production existante, et ce que le cas change de ses champs.
	 */
	private function getInput(Series $eSeries, array $productions, array $series = []): array {

		$input = $series + [
			'name' => $eSeries['name'],
			'season' => (string)$eSeries['season'],
			'mode' => $eSeries['mode'],
			'use' => $eSeries['use'],
			'areaTarget' => (string)$eSeries['areaTarget'],
			'lengthTarget' => '',
			'bedWidth' => '',
			'alleyWidth' => '',
		];

		foreach($productions as $index => $production) {

			$production += ['cultivation' => new Cultivation(), 'fields' => []];

			$fields = $production['fields'] + [
				'varietiesUnit' => Cultivation::PERCENT,
				'varietiesTool' => '',
				'varieties' => ['variety' => [''], 'varietyCreate' => [''], 'varietyPartPercent' => ['100']],
				'distance' => Cultivation::SPACING,
				'density' => '',
				'rows' => '',
				'plantSpacing' => '',
				'rowSpacing' => '',
				'seedling' => '',
				'seedlingSeeds' => '',
				'yieldExpected' => '',
				'mainUnit' => Cultivation::KG,
				'actions' => [],
				'harvestPeriodExpected' => Cultivation::MONTH,
			];

			$input['plant'][$index] = (string)$production['plant']['id'];

			if($production['cultivation']->notEmpty()) {
				$input['cultivation'][$index] = (string)$production['cultivation']['id'];
			}

			foreach($fields as $property => $value) {
				$input[$property][$index] = $value;
			}

		}

		return $input;

	}

	private function getSeriesForUpdate(Series $eSeries): Series {

		$eSeriesUpdate = SeriesLib::getById($eSeries['id']);
		$eSeriesUpdate['structure'] = $this->eStructure;

		return $eSeriesUpdate;

	}

	private function update(Series $eSeries, array $input): \FailWatch {

		$fw = new \FailWatch();

		$prepare = SeriesLib::prepareUpdate($eSeries, $input);

		if($fw->ok()) {
			SeriesLib::updateWithCultivations($eSeries, ...$prepare);
		}

		return $fw;

	}

	private function countCultivations(Series $eSeries): int {

		return Cultivation::model()
			->whereSeries($eSeries)
			->count();

	}

	public function testAddsAProduction(): void {

		$eCultivation = $this->getCultivation();
		$eSeries = $this->getSeriesForUpdate($eCultivation['series']);
		$ePlantAdded = $this->createPlant();

		$fw = $this->update($eSeries, $this->getInput($eSeries, [
			['plant' => $eCultivation['plant'], 'cultivation' => $eCultivation],
			['plant' => $ePlantAdded],
		]));

		$this->assertTrue($fw->ok(), 'la production ajoutée s\'enregistre : '.$fw);
		$this->assertEquals(2, $this->countCultivations($eSeries), 'la série porte deux productions');
		$this->assertTrue(Cultivation::model()->whereSeries($eSeries)->wherePlant($ePlantAdded)->exists(), 'la production ajoutée est sur la nouvelle espèce');
		$this->assertEquals(2, SeriesLib::getById($eSeries['id'])['plants'], 'le compteur de la série suit');

	}

	public function testRemovesAProduction(): void {

		$eCultivation = $this->getCultivation();
		$eCultivationRemoved = $this->createCultivation($eCultivation['series'], $this->createPlant());
		$eSeries = $this->getSeriesForUpdate($eCultivation['series']);

		$fw = $this->update($eSeries, $this->getInput($eSeries, [
			['plant' => $eCultivation['plant'], 'cultivation' => $eCultivation],
		]));

		$this->assertTrue($fw->ok(), 'le retrait s\'enregistre : '.$fw);
		$this->assertEquals(1, $this->countCultivations($eSeries), 'il reste une production');
		$this->assertTrue(CultivationLib::getById($eCultivationRemoved['id'])->empty(), 'la production retirée est supprimée');

	}

	public function testRemovingTheLastProductionIsRefusedWithoutWriting(): void {

		$eCultivation = $this->getCultivation();
		$eSeries = $this->getSeriesForUpdate($eCultivation['series']);

		$input = $this->getInput($eSeries, [], ['name' => 'Nom qui ne doit pas s\'écrire']);

		$fw = new \FailWatch();

		$prepare = SeriesLib::prepareUpdate($eSeries, $input);

		$this->assertEquals([], $prepare, 'rien n\'est préparé');
		$this->assertTrue($fw->has('Series::plantsCheck'), 'le refus a son message : '.$fw);
		$this->assertEquals(1, $this->countCultivations($eSeries), 'la production reste');
		$this->assertTrue(SeriesLib::getById($eSeries['id'])['name'] !== 'Nom qui ne doit pas s\'écrire', 'la série reste telle quelle');

	}

	public function testDoneImplantationIsNotMoved(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eCultivation = $this->getCultivation();
		$eSeries = $this->getSeriesForUpdate($eCultivation['series']);

		$weekDone = $this->getSeason().'-W10';
		$weekPosted = $this->getSeason().'-W14';

		$eTask = $this->createTask($eCultivation, ACTION_PLANTATION, Task::DONE, $weekDone);

		$fw = $this->update($eSeries, $this->getInput($eSeries, [
			['plant' => $eCultivation['plant'], 'cultivation' => $eCultivation, 'fields' => [
				'seedling' => Cultivation::YOUNG_PLANT_BOUGHT,
				'actions' => [ACTION_PLANTATION => $weekPosted],
			]],
		]));

		$this->assertTrue($fw->ok(), 'l\'enregistrement passe : '.$fw);

		$eTaskAfter = Task::model()
			->select('doneWeek', 'plannedWeek', 'status')
			->whereId($eTask['id'])
			->get();

		$this->assertEquals(Task::DONE, $eTaskAfter['status'], 'la plantation reste faite');
		$this->assertEquals($weekDone, $eTaskAfter['doneWeek'], 'la plantation faite reste sur sa semaine');
		$this->assertEquals(1, Task::model()->whereSeries($eSeries)->whereAction($this->getAction(ACTION_PLANTATION))->count(), 'aucune seconde plantation n\'est créée');

	}

	public function testSeasonAndWeekChangeTogether(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$seasonNew = $this->getSeason() + 1;

		if($this->assertDecorPresent($this->eStructure->conf(\map\Configuration::class)->checkSeason($seasonNew), 'la saison '.$seasonNew.' est ouverte sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eCultivation = $this->getCultivation();
		$eSeries = $this->getSeriesForUpdate($eCultivation['series']);

		$eTask = $this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $this->getSeason().'-W20');

		$weekPosted = $seasonNew.'-W12';

		$fw = $this->update($eSeries, $this->getInput($eSeries, [
			['plant' => $eCultivation['plant'], 'cultivation' => $eCultivation, 'fields' => [
				'seedling' => Cultivation::YOUNG_PLANT_BOUGHT,
				'actions' => [ACTION_PLANTATION => $weekPosted],
			]],
		], ['season' => (string)$seasonNew]));

		$this->assertTrue($fw->ok(), 'l\'enregistrement passe : '.$fw);
		$this->assertEquals($seasonNew, SeriesLib::getById($eSeries['id'])['season'], 'la série change de saison');
		$this->assertEquals($seasonNew, CultivationLib::getById($eCultivation['id'])['season'], 'sa production la suit');

		$eTaskAfter = Task::model()
			->select('plannedWeek')
			->whereId($eTask['id'])
			->get();

		$this->assertEquals($weekPosted, $eTaskAfter['plannedWeek'], 'la plantation passe sur la semaine postée, sans décalage de saison');

	}

	public function testClosedSeriesIsRefused(): void {

		$eCultivation = $this->getCultivation();
		$eSeries = $eCultivation['series'];

		$this->closeSeries($eSeries);

		$eSeriesUpdate = $this->getSeriesForUpdate($eSeries);

		$this->assertFalse($eSeriesUpdate->acceptPlan(), 'une série clôturée ne s\'ouvre pas à l\'écran de modification');

	}

	public function testSchoolIsRefused(): void {

		$eCultivation = $this->getCultivation();
		$eSeries = $this->getSeriesForUpdate($eCultivation['series']);

		$this->assertTrue($eSeries->acceptPlan(), 'une série ouverte d\'une structure qui produit s\'ouvre à l\'écran de modification');

		// Copie en mémoire : seule l'école compte ici, la structure du décor n'est pas modifiée en base
		$eSeries['structure'] = clone $this->eStructure;
		$eSeries['structure']['producerType'] = \structure\Structure::SCHOOL;

		$this->assertFalse($eSeries->acceptPlan(), 'une structure école n\'écrit pas ses productions par l\'écran de modification');
		$this->assertFalse($eSeries->assertPlan(), 'une structure école ne voit aucun lien vers l\'écran de modification');

	}

	// Les liens vers l'écran sont rendus sur des séries de listes, qui ne portent que l'id de leur structure
	public function testAssertPlanOnListedSeries(): void {

		$eCultivation = $this->getCultivation();

		$eSeriesListed = Series::model()
			->select(Series::getSelection())
			->whereId($eCultivation['series']['id'])
			->get();

		$this->assertTrue($eSeriesListed->assertPlan(), 'le lien vers l\'écran de modification s\'affiche sur une série ouverte d\'une liste');

	}

	public function testChangePlantKeepsInput(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eCultivation = $this->getCultivation();
		$eSeries = $this->getSeriesForUpdate($eCultivation['series']);
		$ePlantNew = $this->createPlant();

		$weekPosted = $this->getSeason().'-W16';

		$input = $this->getInput($eSeries, [
			['plant' => $eCultivation['plant'], 'cultivation' => $eCultivation, 'fields' => [
				'seedling' => Cultivation::YOUNG_PLANT_BOUGHT,
				'density' => '12',
				'actions' => [ACTION_PLANTATION => $weekPosted],
			]],
		]);

		$fw = new \FailWatch();

		$eCultivationChanged = CultivationLib::getById($eCultivation['id']);

		SeriesLib::fillChangePlant($eSeries, $eCultivationChanged, $ePlantNew, $input, 0);

		$this->assertTrue($fw->ok(), 'la saisie est relue sans refus : '.$fw);
		$this->assertTrue($eCultivationChanged['plant']->is($ePlantNew), 'la production passe sur la nouvelle espèce');
		$this->assertEquals(Cultivation::YOUNG_PLANT_BOUGHT, $eCultivationChanged['seedling'], 'l\'implantation saisie reste');
		$this->assertEquals(12.0, (float)$eCultivationChanged['density'], 'la densité saisie reste');
		$this->assertEquals($weekPosted, $eCultivationChanged['actions'][ACTION_PLANTATION] ?? NULL, 'la semaine de plantation saisie reste');
		$this->assertTrue($eCultivationChanged['cSlice']->empty(), 'les variétés de l\'ancienne espèce ne suivent pas');

	}

	/**
	 * L'écran ne porte plus l'itinéraire technique (décidé le 2026-12-05) : l'enregistrer garde celui de la
	 * série, même quand une requête forgée en poste un vide, et ses productions gardent leur culture.
	 */
	public function testSequenceIsKept(): void {

		$eSequence = $this->createSequence(1);
		$eCrop = \sequence\Crop::model()
			->select('id', 'plant')
			->whereSequence($eSequence)
			->get();

		$eCultivation = $this->getCultivation();

		// Le décor rattache la série à l'itinéraire comme le fait une création depuis l'itinéraire, sans
		// rejouer son formulaire : build() n'a rien à juger sur une série et une culture que le test pose
		Series::model()->update($eCultivation['series'], ['sequence' => $eSequence]);
		Cultivation::model()->update($eCultivation, ['plant' => $eCrop['plant'], 'sequence' => $eSequence, 'crop' => $eCrop]);

		$eSeries = $this->getSeriesForUpdate($eCultivation['series']);
		$eCultivation = CultivationLib::getById($eCultivation['id']);

		$this->assertFalse(in_array('sequence', SeriesLib::getPropertiesUpdate()($eSeries), TRUE), 'l\'écran ne construit pas l\'itinéraire');
		$this->assertTrue(in_array('sequence', SeriesLib::getPropertiesUpdate('api')($eSeries), TRUE), 'l\'API le change encore');

		$fw = $this->update($eSeries, $this->getInput($eSeries, [
			['plant' => $eCultivation['plant'], 'cultivation' => $eCultivation],
		], ['sequence' => '']));

		$this->assertTrue($fw->ok(), 'la modification s\'enregistre : '.$fw);
		$this->assertEquals($eSequence['id'], SeriesLib::getById($eSeries['id'])['sequence']['id'], 'la série garde son itinéraire');
		$this->assertEquals($eCrop['id'], CultivationLib::getById($eCultivation['id'])['crop']['id'], 'la production garde sa culture');

	}

	public function testCultivationOfAnotherSeriesIsRefused(): void {

		$eCultivation = $this->getCultivation();
		$eSeries = $this->getSeriesForUpdate($eCultivation['series']);

		$eCultivationOther = $this->createCultivation($this->createSeries('Autre série du décor'), $this->createPlant());

		$fw = new \FailWatch();

		$prepare = SeriesLib::prepareUpdate($eSeries, $this->getInput($eSeries, [
			['plant' => $eCultivation['plant'], 'cultivation' => $eCultivationOther],
		]));

		$this->assertEquals([], $prepare, 'rien n\'est préparé');
		$this->assertTrue($fw->has('Cultivation::series.listed'), 'le refus a son message : '.$fw);
		$this->assertTrue(AlertUi::getError('Cultivation::series.listed') !== NULL, 'le message existe');
		$this->assertEquals($eCultivationOther['series']['id'], CultivationLib::getById($eCultivationOther['id'])['series']['id'], 'la production de l\'autre série n\'a pas bougé');

	}

	/**
	 * Une pérenne en plant autoproduit, son année de culture posée à `$perennialSeason`, plantée en semaine 10 de la
	 * saison si `$planted`, puis le formulaire qui poste le mode `$seedling`, un semis direct et une plantation en semaine 14.
	 */
	private function updatePerennial(int $perennialSeason, bool $planted, string $seedling = Cultivation::SOWING): array {

		$eSeries = $this->createSeriesPerennial();

		// Une année de culture au-delà de la première ne se pose que par la continuation d'une saison sur l'autre, que
		// build() ne connaît pas : le décor la pose sur la série du cas
		Series::model()->update($eSeries, ['perennialSeason' => $perennialSeason]);

		$eCultivation = $this->createCultivation($eSeries, $this->createPlant());

		// Le mode d'implantation se choisit dans le formulaire de création, que le décor ne joue pas
		Cultivation::model()->update($eCultivation, ['seedling' => Cultivation::YOUNG_PLANT, 'seedlingSeeds' => 2]);

		$eTask = $planted ? $this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $this->getSeason().'-W10') : new Task();

		$eSeries = $this->getSeriesForUpdate($eSeries);
		$eCultivation = CultivationLib::getById($eCultivation['id']);

		$fw = $this->update($eSeries, $this->getInput($eSeries, [
			['plant' => $eCultivation['plant'], 'cultivation' => $eCultivation, 'fields' => [
				'seedling' => $seedling,
				'seedlingSeeds' => '5',
				'actions' => [ACTION_SEMIS_DIRECT => $this->getSeason().'-W14', ACTION_PLANTATION => $this->getSeason().'-W14'],
			]],
		]));

		return [$fw, $eSeries, CultivationLib::getById($eCultivation['id']), $planted ? Task::model()->select('plannedWeek')->whereId($eTask['id'])->get() : $eTask];

	}

	public function testInstalledPerennialKeepsItsImplantation(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE or $this->requireAction(ACTION_SEMIS_DIRECT) === FALSE) {
			return;
		}

		[$fw, $eSeries, $eCultivation] = $this->updatePerennial(2, planted: FALSE);

		$this->assertTrue($fw->ok(), 'l\'enregistrement passe : '.$fw);
		$this->assertEquals(Cultivation::YOUNG_PLANT, $eCultivation['seedling'], 'le mode d\'implantation reste celui de la première année');
		$this->assertEquals(2, $eCultivation['seedlingSeeds'], 'les graines par plant restent');
		$this->assertEquals(0, Task::model()->whereSeries($eSeries)->whereAction('IN', [$this->getAction(ACTION_SEMIS_DIRECT), $this->getAction(ACTION_PLANTATION)])->count(), 'aucune intervention d\'implantation n\'est créée');

	}

	/**
	 * Une production ajoutée ou replantée en année 2 ou plus porte une intervention d'implantation dans la saison :
	 * elle n'est pas installée, ses semaines se déplacent encore.
	 */
	public function testPlantedPerennialMovesItsImplantation(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE or $this->requireAction(ACTION_SEMIS_DIRECT) === FALSE) {
			return;
		}

		[$fw, , $eCultivation, $eTask] = $this->updatePerennial(2, planted: TRUE, seedling: Cultivation::YOUNG_PLANT);

		$this->assertTrue($fw->ok(), 'l\'enregistrement passe : '.$fw);
		$this->assertEquals(5, $eCultivation['seedlingSeeds'], 'les graines par plant d\'une production plantée dans la saison changent');
		$this->assertEquals($this->getSeason().'-W14', $eTask['plannedWeek'], 'la plantation de la saison se déplace sur la semaine postée');

	}

	public function testFirstYearPerennialWritesItsImplantation(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE or $this->requireAction(ACTION_SEMIS_DIRECT) === FALSE) {
			return;
		}

		[$fw, $eSeries, $eCultivation] = $this->updatePerennial(1, planted: TRUE);

		$this->assertTrue($fw->ok(), 'l\'enregistrement passe : '.$fw);
		$this->assertEquals(Cultivation::SOWING, $eCultivation['seedling'], 'en première année, le mode d\'implantation change');
		$this->assertEquals(1, Task::model()->whereSeries($eSeries)->whereAction($this->getAction(ACTION_SEMIS_DIRECT))->count(), 'le semis direct est créé');

	}

}
?>
