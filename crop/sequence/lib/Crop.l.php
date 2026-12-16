<?php
namespace sequence;

class CropLib extends CropCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['plant', 'distance', 'density', 'rows', 'plantSpacing', 'rowSpacing', 'seedling', 'seedlingSeeds', 'yieldExpected', 'mainUnit', 'varieties', 'actions'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['yieldExpected', 'mainUnit', 'plant', 'distance', 'density', 'rows', 'plantSpacing', 'rowSpacing', 'seedling', 'seedlingSeeds', 'varieties', 'actions'];
	}

	public static function getBySequence(Sequence $eSequence): \Collection {

		return Crop::model()
			->select(Crop::getSelection())
			->whereSequence($eSequence)
			->getCollection(NULL, NULL, 'id');

	}

	public static function getFromQuery(\structure\Structure $eStructure, \Collection $cAction, string $query, \Search $search = new \Search()): \Collection {

		if(str_starts_with($query, '#') and ctype_digit(substr($query, 1))) {
			Crop::model()->where('m2.id', substr($query, 1));
		} else if($query !== '') {
			Crop::model()->where('m2.name', 'LIKE', '%'.$query.'%');
		}

		$cPlant = \plant\PlantLib::getFromQuery($query, $eStructure);

		Crop::model()->select([
			'cCrop' => new CropModel()
				->select(Crop::getSelection())
				->delegateCollection('sequence', 'id', fn($c) => $c->sort(CropLib::sortByPlant()), propertyParent: 'sequence')
		]);

		return self::getByStructure($eStructure, $cAction, TRUE, $search, cPlantPriority: $cPlant);

	}

	public static function getByStructure(\structure\Structure $eStructure, \Collection $cAction, bool $indexByPlant, \Search $search = new \Search(), \Collection $cPlantPriority = new \Collection()): \Collection {

		if($search->has('tool') and $search->get('tool')->notEmpty()) {

			$cSequenceTool = Flow::model()
				->whereStructure($eStructure)
				->where('JSON_CONTAINS(tools, \''.(int)$search->get('tool')['id'].'\') OR JSON_CONTAINS(products, \''.(int)$search->get('tool')['id'].'\')')
				->getColumn('sequence');

		} else {
			$cSequenceTool = new \Collection();
		}

		$cCrop = Crop::model()
			->select([
				'sequence' => SequenceElement::getSelection(),
				'cFlow' => Flow::model()
					->select(Flow::getSelection())
					->whereAction('IN', $cAction)
					->sort(new \Sql('IF(seasonStart IS NOT NULL, seasonStart, seasonOnly) ASC, IF(yearStart IS NOT NULL, yearStart, yearOnly) ASC, IF(weekStart IS NOT NULL, weekStart, weekOnly) ASC'))
					->delegateCollection('crop', ['action', NULL])
			] + Crop::getSelection())
			->join(Sequence::model(), 'm2.id = m1.sequence')
			->where('m1.structure', $eStructure)
			->where('m1.sequence', 'IN', $search->get('sequences'), if: $search->get('sequences'))
			->where('m1.plant', $search->get('plant'), if: $search->get('plant')?->notEmpty())
			->where('m1.plant', 'IN', $search->get('plants'), if: $search->get('plants')?->notEmpty())
			->where('m2.id', 'IN', $cSequenceTool, if: $cSequenceTool->notEmpty())
			->where('m2.name', 'LIKE', '%'.$search->get('name').'%', if: $search->get('name'))
			->where('m2.use', $search->get('use'), if: $search->get('use'))
			->where('m2.status', $search->get('status', Sequence::ACTIVE))
			->sort([
				'startWeek' => SORT_ASC,
				'name' => SORT_ASC
			])
			->getCollection(index: $indexByPlant ? ['plant', NULL] : NULL);

		if($indexByPlant) {
			\series\CultivationLib::orderByPlant($cCrop, $cPlantPriority);
		}

		return $cCrop;

	}

	public static function sortByPlant(): \Closure {
		return function(Crop $e1, Crop $e2) {
			return \L::getCollator()->compare($e1['plant']['name'], $e2['plant']['name']);
		};
	}

	// `$notify` à FALSE pour qui écrit plusieurs productions d'un coup et ne signale l'itinéraire qu'une fois.
	public static function create(Crop $e, bool $notify = TRUE): void {

		$e->expects([
			'sequence' => ['structure'],
			'cSlice'
		]);

		$e['structure'] = $e['sequence']['structure'];

		SliceLib::createVariety($e['cSlice']);

		self::calculateDistance($e, $e['sequence']);

		Crop::model()->beginTransaction();

		try {

			parent::create($e);

			self::createFlows($e);

			$fw = new \FailWatch();

			// Ajout de la répartition des variétés
			SliceLib::createCollection($e['cSlice']);

			if($fw->ok()) {

				Sequence::model()->update($e['sequence'], [
					'plants' => new \Sql('plants + 1')
				]);

				Crop::model()->commit();

				if($notify) {
					SequenceLib::changed($e['sequence']);
				}

			} else {
				Crop::model()->rollBack();
			}

		}
		catch(\DuplicateException) {

			Crop::fail('plant.duplicate');

			Crop::model()->rollBack();

		}

	}

	public static function update(Crop $e, array $properties, bool $notify = TRUE): void {

		Crop::model()->beginTransaction();

		$key = array_search('varieties', $properties);

		if($key !== FALSE) {

			SliceLib::createVariety($e['cSlice']);

			// Les variétés inchangées gardent leurs parts, qu'un enregistrement de l'itinéraire repostait à l'identique
			if(SliceLib::isSame($e, $e['cSlice']) === FALSE) {
				SliceLib::deleteByCrop($e);
				SliceLib::createCollection($e['cSlice']);
			}

			unset($properties[$key]);

		}

		$distanceUpdate = array_intersect(['distance', 'density', 'rows', 'rowSpacing', 'plantSpacing'], $properties);

		if(count($distanceUpdate) === 5) {
			self::calculateDistance($e, $e['sequence']);
		} else if(count($distanceUpdate) > 0) {
			throw new \Exception('Properties must be updated together');
		}

		if(array_delete($properties, 'actions')) {
			self::createFlows($e);
		}

		// L'API modifie les implantations seules, et il ne reste alors aucune colonne à écrire
		if($properties !== []) {
			parent::update($e, $properties);
		}

		// Mise à jour l'espèce -> mettre à jour également le flow
		if(in_array('plant', $properties)) {

			Flow::model()
				->whereCrop($e)
				->update([
					'plant' => $e['plant']
				]);

		}

		Crop::model()->commit();

		if($notify) {
			SequenceLib::changed($e['sequence']);
		}

	}

	// `$recalculate` à FALSE pour qui recalcule ensuite l'itinéraire une seule fois (SequenceLib::updateWithCrops(), par writeFlows()).
	public static function createFlows(Crop $e, bool $recalculate = TRUE): void {

		$e->expects(['actions']);

		// Une production créée sans étape (SequenceLib::createWithCrops(), qui les écrit ensuite par writeFlows()) n'a rien à lire
		if($e['actions'] === []) {
			return;
		}

		$cAction = \work\ActionLib::getByStructure($e['structure'], fqn: array_keys($e['actions']), index: 'fqn');
		$eCategory = \work\CategoryLib::getByStructure($e['structure'], fqn: CATEGORIE_CULTURE);

		foreach($e['actions'] as $action => [$week, $year]) {

			$eAction = $cAction[$action];

			$eFlow = new \sequence\Flow([
				'action' => $eAction,
				'category' => $eCategory,
				'sequence' => $e['sequence'],
				'crop' => $e,
				'weekOnly' => $week,
				'yearOnly' => ($e['sequence']['cycle'] === Sequence::PERENNIAL) ? NULL : $year,
				'seasonOnly' => ($e['sequence']['cycle'] === Sequence::PERENNIAL) ? 1 : NULL
			]);

			FlowLib::create($eFlow, notify: FALSE, recalculate: $recalculate);

		}

	}

	/**
	 * Les étapes de la frise d'une production (Modifier l'itinéraire) écrites sur ses interventions, comme
	 * \series\CultivationLib::writeTasks() pour une série : une semaine changée déplace l'intervention qui la porte, et
	 * l'implantation décale avec elle les autres interventions de sa production (FlowLib::shiftFollowing()) ; une étape
	 * sans intervention la crée, une étape vidée la supprime. La récolte inchangée ne s'écrit pas, changée elle passe de la
	 * première à la dernière semaine. Une étape que plusieurs interventions portent ne bouge pas (FlowLib::acceptFrise()),
	 * un POST forgé non plus. `$cFlow` porte les interventions de l'itinéraire lues avant toute écriture, celles que le
	 * formulaire a montrées. L'appelant recalcule et signale l'itinéraire.
	 */
	public static function writeFlows(Crop $e, \Collection $cFlow, bool $first): void {

		$e->expects([
			'id', 'structure', 'season', 'actions', 'actionsCleared', 'harvestWeeksExpected',
			'sequence' => ['cycle']
		]);

		$perennial = ($e['sequence']['cycle'] === Sequence::PERENNIAL);

		$cFlowCrop = $cFlow->find(fn(Flow $eFlow) => $eFlow['crop']->is($e));

		$create = [];
		$shift = 0;

		// Une semaine vidée dans la frise se lit comme une semaine changée en aucune
		$actions = $e['actions'] + array_fill_keys($e['actionsCleared'], NULL);

		foreach($actions as $fqn => $week) {

			$cFlowStep = $cFlowCrop->find(fn(Flow $eFlow) => $eFlow['action']['fqn'] === $fqn);

			if(FlowLib::acceptFrise($cFlowStep, harvest: FALSE) === FALSE) {
				continue;
			}

			if($cFlowStep->empty()) {

				if($week !== NULL) {
					$create[$fqn] = $week;
				}

				continue;

			}

			$eFlow = $cFlowStep->first();

			if($week === NULL) {
				FlowLib::delete($eFlow, notify: FALSE, recalculate: FALSE);
				continue;
			}

			[$weekNumber, $year] = $week;
			$year = $perennial ? NULL : $year;

			if($eFlow['weekOnly'] === $weekNumber and $eFlow['yearOnly'] === $year) {
				continue;
			}

			// Les autres interventions suivent l'implantation, pas la pépinière
			if(in_array($fqn, [ACTION_SEMIS_DIRECT, ACTION_PLANTATION], TRUE)) {
				$shift = ($weekNumber + ($year ?? 0) * 52) - ($eFlow['weekOnly'] + ($eFlow['yearOnly'] ?? 0) * 52);
			}

			$eFlow['weekOnly'] = $weekNumber;
			$eFlow['yearOnly'] = $year;

			FlowLib::update($eFlow, ['weekOnly', 'yearOnly'], notify: FALSE, recalculate: FALSE);

		}

		if($create !== []) {

			// createFlows() lit les étapes à créer sur `actions`
			$e['actions'] = $create;
			self::createFlows($e, recalculate: FALSE);

		}

		self::writeHarvest($e, $cFlowCrop->find(fn(Flow $eFlow) => $eFlow['action']['fqn'] === ACTION_RECOLTE));

		FlowLib::shiftFollowing($e, $shift, $first);

	}

	private static function writeHarvest(Crop $e, \Collection $cFlowHarvest): void {

		if(FlowLib::acceptFrise($cFlowHarvest, harvest: TRUE) === FALSE) {
			return;
		}

		$perennial = ($e['sequence']['cycle'] === Sequence::PERENNIAL);

		// Les semaines que la frise a montrées, quelle que soit l'espèce que l'intervention portait
		$shown = array_merge([], ...array_values(self::getHarvestsFromFlow($cFlowHarvest, $e['season'])));
		sort($shown);

		$weeks = $e['harvestWeeksExpected'];

		if($weeks === $shown) {
			return;
		}

		if($weeks === []) {
			FlowLib::delete($cFlowHarvest->first(), notify: FALSE, recalculate: FALSE);
			return;
		}

		if($cFlowHarvest->empty()) {

			$cAction = \work\ActionLib::getByStructure($e['structure'], fqn: [ACTION_RECOLTE], index: 'fqn');

			$eFlow = new Flow([
				'action' => $cAction[ACTION_RECOLTE],
				'sequence' => $e['sequence'],
				'crop' => $e,
				'seasonOnly' => $perennial ? 1 : NULL,
				'frequency' => NULL
			]);

			FlowLib::buildHarvest($eFlow, $weeks, $e['season'], $perennial);

			// Une période a toujours une fréquence (Flow::buildPeriodInterval())
			if($eFlow['weekOnly'] === NULL) {
				$eFlow['frequency'] = Flow::W1;
			}

			FlowLib::create($eFlow, notify: FALSE, recalculate: FALSE);

		} else {

			$eFlow = $cFlowHarvest->first();

			FlowLib::buildHarvest($eFlow, $weeks, $e['season'], $perennial);

			if($eFlow['weekOnly'] === NULL) {
				$eFlow['frequency'] ??= Flow::W1;
			} else {
				$eFlow['frequency'] = NULL;
			}

			FlowLib::update($eFlow, ['weekOnly', 'yearOnly', 'weekStart', 'yearStart', 'weekStop', 'yearStop', 'frequency'], notify: FALSE, recalculate: FALSE);

		}

	}

	public static function updateDensityBySequence(Sequence $eSequence): void {

		$eSequence->expects(['bedWidth', 'alleyWidth']);

		Crop::model()
			->whereSequence($eSequence)
			->whereDistance(Crop::SPACING)
			->update([
				'density' => new \Sql('IF('.Crop::model()->field('rows').' IS NOT NULL AND plantSpacing IS NOT NULL, '.Crop::model()->field('rows').' / ('.($eSequence['bedWidth'] + ($eSequence['alleyWidth'] ?? 0)).' / 100) * 100 / plantSpacing, NULL)')
			]);

	}

	/**
	 * Les interventions principales de chaque production, rangées par action dans la forme que getByStructure() donne à
	 * la liste des itinéraires, pour les frises de la fiche (`SequenceUi::getSheetFrises()`). À la différence de la liste,
	 * qui ne charge que les interventions d'une production, une intervention commune à l'itinéraire se dessine ici sur
	 * chaque production, comme sur la fiche d'une série. Chaque production reçoit aussi son itinéraire entier, dont la
	 * frise lit le cycle.
	 */
	public static function fillFlows(Sequence $eSequence, \Collection $cFlow, \Collection $cAction): void {

		$cCrop = $eSequence['cCrop'];

		$actions = $cAction->getIds();

		foreach($cCrop as $eCrop) {
			$eCrop['sequence'] = $eSequence;
			$eCrop['cFlow'] = new \Collection();
		}

		foreach($cFlow as $eFlow) {

			if(in_array($eFlow['action']['id'], $actions) === FALSE) {
				continue;
			}

			foreach($cCrop as $eCrop) {

				if($eFlow['crop']->notEmpty() and $eFlow['crop']->is($eCrop) === FALSE) {
					continue;
				}

				$action = $eFlow['action']['id'];

				if($eCrop['cFlow']->offsetExists($action) === FALSE) {
					$eCrop['cFlow'][$action] = new \Collection();
				}

				$eCrop['cFlow'][$action][] = $eFlow;

			}

		}

	}

	public static function getHarvestsFromFlow(\Collection $cFlow, int $referenceYear, string $group = 'week'): array {

		$harvests = [];

		foreach($cFlow as $eFlow) {

			if($eFlow['action']['fqn'] !== ACTION_RECOLTE) {
				continue;
			}

			$ePlant = $eFlow['plant'];

			if($eFlow['weekOnly'] !== NULL) {

				$week = ($referenceYear + $eFlow['yearOnly']).'-W'.sprintf('%02d', $eFlow['weekOnly']);

				$harvests[$ePlant['id']][] = match($group) {
					'week' => $week,
					'month' => \util\DateLib::convertWeeksToMonths([$week])[0]
				};

			} else {

				for($year = $eFlow['yearStart']; $year <= $eFlow['yearStop']; $year++) {

					for(
						$weekNumber = ($year === $eFlow['yearStart'] ? $eFlow['weekStart'] : 1);
						$weekNumber <= ($year === $eFlow['yearStop'] ? $eFlow['weekStop'] : 52);
						$weekNumber++
					) {

						$week = ($referenceYear + $year).'-W'.sprintf('%02d', round($weekNumber));

						$harvests[$ePlant['id']][] = match($group) {
							'week' => $week,
							'month' => \util\DateLib::convertWeeksToMonths([$week])[0]
						};

					}

				}

			}

		}

		foreach($harvests as $plant => $list) {

			$harvests[$plant] = array_unique($list);
			natsort($harvests[$plant]);

		}

		return $harvests;

	}

	public static function calculateDistance(Crop|\series\Cultivation $eCrop, Sequence|\series\Series $eSequence): void {

		$eCrop->expects([
			'distance', 'rows', 'rowSpacing', 'plantSpacing', 'density'
		]);

		$eSequence->expects(['use', 'bedWidth', 'alleyWidth']);

		switch($eCrop['distance']) {

			case Crop::SPACING :
				$eCrop['density'] = self::calculateDensity($eCrop, $eSequence);
				break;

			case Crop::DENSITY :
				$eCrop['rows'] = NULL;
				$eCrop['rowSpacing'] = NULL;
				$eCrop['plantSpacing'] = NULL;
				break;

		}

	}

	public static function calculateDensity(Crop|\series\Cultivation $eCrop, Sequence|\series\Series $eSequence): ?float {

		return match($eSequence['use']) {
			Sequence::BLOCK => ($eCrop['rowSpacing'] !== NULL and $eCrop['plantSpacing'] !== NULL) ? (100 / $eCrop['rowSpacing'] * 100 / $eCrop['plantSpacing']) : NULL,
			Sequence::BED => ($eCrop['rows'] !== NULL and $eCrop['plantSpacing'] !== NULL) ? ($eCrop['rows'] / (($eSequence['bedWidth'] + $eSequence['alleyWidth']) / 100) * 100 / $eCrop['plantSpacing']) : NULL
		};

	}

	public static function delete(Crop $e, bool $notify = TRUE): void {

		$e->expects(['id', 'structure', 'sequence']);

		if(
			Crop::model() // Il doit rester au moins une culture
				->whereSequence($e['sequence'])
				->count() === 1) {
			Crop::fail('deleteOnly');
			return;
		}

		Crop::model()->beginTransaction();

			Flow::model()
				->whereCrop($e)
				->delete();

			\series\Cultivation::model()
					->whereStructure($e['structure'])
					->whereCrop($e)
					->update([
						'crop' => NULL
					]);

			Slice::model()
				->whereCrop($e)
				->delete();

			Crop::model()->delete($e);

			// Mets à jour le compteur de productions
			$cCrop = self::getBySequence($e['sequence']);

			$e['sequence']['plants'] = $cCrop->count();

			Sequence::model()
				->select('plants')
				->update($e['sequence']);

			// on passe les actions générales sur la culture restante
			if($e['sequence']['plants'] === 1) {

				$eCropRemaining = $cCrop->first();

				Flow::model()
					->whereSequence($e['sequence'])
					->whereCrop(NULL)
					->update([
						'crop' => $eCropRemaining,
						'plant' => $eCropRemaining['plant']
					]);

			}

		Crop::model()->commit();

		if($notify) {
			SequenceLib::changed($e['sequence']);
		}

	}

}
?>
