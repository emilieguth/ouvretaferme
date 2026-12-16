<?php
namespace sequence;

class SequenceLib extends SequenceCrud {

	use \Notifiable;

	/**
	 * La publication dans la communauté, que la tête montre à qui gère la ferme (`SequenceUi::getPublication()`) :
	 * `itinerary` à NULL quand la communauté est fermée au compte, sinon posé par elle, avec la suspension du compte.
	 */
	public static function fillPublication(Sequence $eSequence, \user\User $eUser): void {

		$eSequence['itinerary'] = NULL;

		if(\main\ForumLib::isOpen($eUser)) {
			self::notify('fillPublication', $eSequence);
		}

	}

	public static function getPropertiesCreate(?string $origin = NULL): array {

		// L'API pose les espèces de l'itinéraire en une liste (`plantsList`). Créer l'itinéraire poste ses productions en
		// blocs, comme Ajouter une série (`crops`, Sequence::properties()), et le build de Crop borne chaque espèce à la
		// structure
		return match($origin) {
			'api' => ['name', 'cycle', 'perennialLifetime', 'description', 'use', 'bedWidth', 'alleyWidth', 'plantsList'],
			default => ['name', 'cycle', 'perennialLifetime', 'mode', 'description', 'use', 'bedWidth', 'alleyWidth', 'crops'],
		};

	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['name', 'description', 'use', 'bedWidth', 'alleyWidth', 'perennialLifetime', 'mode'];
	}

	public static function countByStructure(\structure\Structure $eStructure): array {

		return Sequence::model()
			->select([
				// SUM() d'aucune ligne vaut NULL : une structure sans itinéraire en compte 0
				Sequence::ACTIVE => new \Sql('COALESCE(SUM(status = "'.Sequence::ACTIVE.'"), 0)', 'int'),
				Sequence::CLOSED => new \Sql('COALESCE(SUM(status = "'.Sequence::CLOSED.'"), 0)', 'int')
			])
			->whereStructure($eStructure)
			->get()
			->getArrayCopy() ?: [Sequence::ACTIVE => 0, Sequence::CLOSED => 0];

	}

	public static function getCreateElement(): Sequence {
		return new Sequence([
			'id' => NULL,
			'cycle' => Sequence::ANNUAL
		]);
	}

	public static function create(Sequence $e): void {

		if($e->offsetExists('cCropCreate')) {
			self::createWithCrops($e, $e['cCropCreate']);
			return;
		}

		$e->expects(['cPlant', 'cycle']);

		Sequence::model()->beginTransaction();

		$e['plants'] = count($e['cPlant']);

		Sequence::model()->insert($e);

		$cCrop = new \Collection();

		foreach($e['cPlant'] as $ePlant) {
			$cCrop[] = new Crop([
				'plant' => $ePlant,
				'structure' => $e['structure'],
				'sequence' => $e
			]);
		}

		Crop::model()->insert($cCrop);

		Sequence::model()->commit();

		self::placeFeature($e['structure']);

	}

	/**
	 * Allume `Feature::hasSequences` au premier itinéraire : le panneau de création d'une série ne propose de partir
	 * d'un itinéraire qu'à une structure qui en a créé un. Rien ne l'éteint, comme `hasCultivations`.
	 */
	private static function placeFeature(\structure\Structure $eStructure): void {

		if($eStructure->conf(\structure\Feature::class)['hasSequences'] === FALSE) {
			\structure\FeatureLib::updateFeature($eStructure, 'hasSequences', TRUE);
		}

	}

	public static function createFromSeries(Sequence $eSequence, \series\Series $eSeries, \Collection $cAction): void {

		$eSequence['cycle'] = Sequence::ANNUAL;
		$eSequence['structure'] = $eSeries['structure'];
		$eSequence->merge($eSeries->extracts(['plants', 'use', 'bedWidth', 'alleyWidth', 'mode']));

		$cCultivation = \series\CultivationLib::getBySeries($eSeries);

		$cCrop = new \Collection();
		$cSliceCrop = new \Collection();

		foreach($cCultivation as $eCultivation) {

			$eCrop = new Crop([
				'sequence' => $eSequence,
				'structure' => $eCultivation['structure']
			]);
			$eCrop->merge($eCultivation->extracts(['plant', 'distance', 'rows', 'rowSpacing', 'plantSpacing', 'density', 'mainUnit', 'yieldExpected', 'seedling', 'seedlingSeeds']));

			$cCrop[$eCultivation['id']] = $eCrop;

			// Variétés
			$cSliceCultivation = \series\SliceLib::getByCultivation($eCultivation);
			$sliceTotal = match($eCultivation['varietiesUnit']) {
				\series\Cultivation::PERCENT => 100,
				\series\Cultivation::AREA => $cSliceCultivation->sum('partArea'),
				\series\Cultivation::LENGTH => $cSliceCultivation->sum('partLength'),
				\series\Cultivation::PLANT => $cSliceCultivation->sum('partPlant'),
				\series\Cultivation::TRAY => $cSliceCultivation->sum('partTray')
			};

			foreach($cSliceCultivation as $eSliceCultivation) {

				$eSliceCrop = new Slice([
					'sequence' => $eSequence,
					'crop' => $eCrop,
					'structure' => $eSliceCultivation['structure'],
					'partPercent' => ($sliceTotal > 0) ? match($eCultivation['varietiesUnit']) {

						\series\Cultivation::PERCENT => (int)$eSliceCultivation['partPercent'],
						\series\Cultivation::AREA => (int)($eSliceCultivation['partArea'] / $sliceTotal * 100),
						\series\Cultivation::LENGTH => (int)($eSliceCultivation['partLength'] / $sliceTotal * 100),
						\series\Cultivation::PLANT => (int)($eSliceCultivation['partPlant'] / $sliceTotal * 100),
						\series\Cultivation::TRAY => (int)($eSliceCultivation['partTray'] / $sliceTotal * 100),

					} : 0
				]);
				$eSliceCrop->merge($eSliceCultivation->extracts(['plant', 'variety']));

				$cSliceCrop[] = $eSliceCrop;

			}

			$distribute = 100 - $cSliceCrop->sum('partPercent');

			foreach($cSliceCrop as $eSliceCrop) {

				if($distribute === 0) {
					break;
				}

				$eSliceCrop['partPercent']++;
				$distribute--;

			}


		}

		// Interventions
		$cActionMain = \work\ActionLib::getMainByStructure($eSeries['structure']);
		$cActionFull = new \Collection()
			->mergeCollection($cActionMain)
			->mergeCollection($cAction);

		$cTask = \series\TaskLib::getBySeries($eSeries, $cActionFull);
		$cFlow = new \Collection();

		foreach($cTask as $eTask) {

			if($eTask['action']['fqn'] === ACTION_RECOLTE) {
				continue;
			}

			$week = week_number($eTask['display']);
			$year = week_year($eTask['display']) - $eSeries['season'];

			$eFlow = new Flow([
				'sequence' => $eSequence,
				'crop' => $eTask['cultivation']->empty() ? new Crop() : $cCrop[$eTask['cultivation']['id']],
				'weekOnly' => $week,
				'yearOnly' => $year,
				'structure' => $eTask['structure'],
			]);
			$eFlow->merge($eTask->extracts(['plant', 'action', 'methods', 'tools', 'products', 'description', 'fertilizer']));

			$cFlow[] = $eFlow;


		}

		foreach($cCultivation as $eCultivation) {

			$harvestWeeks = $eCultivation['harvestWeeks'] ?? $eCultivation['harvestWeeksExpected'] ?? [];

			if($harvestWeeks === []) {
				continue;
			}

			$eFlow = new Flow([
				'sequence' => $eSequence,
				'crop' => $eCultivation->empty() ? new Crop() : $cCrop[$eCultivation['id']],
				'action' => $cActionMain[ACTION_RECOLTE],
				'structure' => $eCultivation['structure']
			]);

			FlowLib::buildHarvest($eFlow, $harvestWeeks, $eSeries['season']);

			$eFlow->merge($eCultivation->extracts(['plant', 'action']));

			$cFlow[] = $eFlow;

		}

		// Ces années n'ont pas traversé build(), et une série admet une intervention à n'importe quelle distance de sa saison.
		[$yearMin, $yearMax] = Flow::model()->getPropertyRange('yearOnly');

		foreach($cFlow as $eFlow) {

			foreach([$eFlow['yearOnly'] ?? NULL, $eFlow['yearStart'] ?? NULL, $eFlow['yearStop'] ?? NULL] as $year) {

				if($year !== NULL and ($year < $yearMin or $year > $yearMax)) {

					Sequence::fail('seriesYear', [$eSeries['season'] + $year]);
					return;

				}

			}

		}

		Sequence::model()->beginTransaction();

			Sequence::model()->insert($eSequence);

			// Il nous faut les IDs
			foreach($cCrop as $eCrop) {
				Crop::model()->insert($eCrop);
			}

			Flow::model()->insert($cFlow);
			Slice::model()->insert($cSliceCrop);

			self::recalculate($eSequence['structure'], $eSequence);

			\series\Series::model()->update($eSeries, [
				'sequence' => $eSequence
			]);

		Sequence::model()->commit();

		self::placeFeature($eSequence['structure']);


	}

	/**
	 * Dupliquer un itinéraire, une copie par décalage de `$input['shift']`, nommée par `$input['name']` aux mêmes clés,
	 * 0 à n-1 (sequence:doDuplicate). Les interventions d'implantation et de récolte se copient toujours, les autres
	 * si leur action est dans `$actions`, des identifiants d'actions. Chaque copie se décale en mémoire avant la
	 * première écriture : un nom refusé, un décalage de plus de SequenceSetting::SHIFT_MAX semaines ou une intervention
	 * que le décalage sort des années de l'itinéraire n'écrit aucune copie. Toutes s'écrivent ensuite dans une
	 * transaction, chacune recalculée une fois.
	 */
	public static function duplicate(Sequence $eSequence, array $actions, array $input): \Collection {

		$properties = ['name', 'description', 'cycle', 'perennialLifetime', 'structure', 'plants', 'use', 'bedWidth', 'alleyWidth', 'mode', 'comment'];
		$eSequence->expects($properties);

		// Une copie par décalage, numérotés de 0 sans trou, chacun avec son nom : une copie retirée au milieu du
		// formulaire ne revient pas avec un décalage nul
		$count = count($input['shift']);

		if(
			$count === 0 or
			$count > \series\SeriesSetting::DUPLICATE_LIMIT or
			array_keys($input['shift']) !== range(0, $count - 1) or
			array_keys($input['name']) !== range(0, $count - 1) or
			array_filter([...$input['shift'], ...$input['name']], fn($value) => is_scalar($value) === FALSE) !== []
		) {
			throw new \NotExpectedAction('Invalid copies');
		}

		$cFlow = Flow::model()
			->select(Flow::model()->getProperties())
			->select(['action' => ['fqn', 'name']])
			->whereSequence($eSequence)
			->getCollection(NULL, NULL, 'id');

		$always = [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION, ACTION_RECOLTE];

		$cFlow = $cFlow->find(fn(Flow $eFlow) => (
			in_array($eFlow['action']['fqn'], $always, TRUE) or
			in_array($eFlow['action']['id'], $actions)
		));

		$fw = new \FailWatch();

		$copies = [];

		foreach($input['shift'] as $index => $shift) {

			$eSequenceNew = new Sequence($eSequence->extracts($properties));
			$eSequenceNew['duplicateOf'] = $eSequence;
			$eSequenceNew['status'] = Sequence::ACTIVE;

			$eSequenceNew->build(['name'], ['name' => $input['name'][$index]], new \PropertyList()->setWrapper(fn() => 'sequence-copy-'.$index.'-name'));

			$shift = (int)$shift;

			if(abs($shift) > SequenceSetting::SHIFT_MAX) {
				Flow::fail('increment.check', wrapper: 'sequence-copy-'.$index);
				continue;
			}

			$cFlowNew = new \Collection();

			foreach($cFlow as $eFlow) {

				$eFlowNew = clone $eFlow;
				$eFlowNew['sequence'] = $eSequence;

				// Le refus s'écrit dans la rangée de la copie, où l'intervention se nomme : la frise d'une pérenne ne montre que
				// sa première saison
				if(FlowLib::shift($eFlowNew, $shift, fail: FALSE) === FALSE) {
					Sequence::fail('copyShift.check', [$eFlow, $shift], wrapper: 'sequence-copy-'.$index);
					continue 2;
				}

				$cFlowNew[] = $eFlowNew;

			}

			$copies[] = [$eSequenceNew, $cFlowNew];

		}

		$fw->validate();

		// Les productions et les parts de l'original, lues une fois pour toutes les copies
		$cCropOriginal = Crop::model()
			->select([
				'id',
				'structure', 'sequence', 'plant',
				'startWeek', 'startAction',
				'distance', 'rows', 'rowSpacing', 'plantSpacing', 'density',
				'seedling', 'seedlingSeeds', 'yieldExpected', 'mainUnit'
			])
			->whereSequence($eSequence)
			->getCollection(NULL, NULL, 'id');

		$cSliceOriginal = Slice::model()
			->select(Slice::model()->getProperties())
			->whereSequence($eSequence)
			->getCollection(NULL, NULL, 'id');

		$cSequenceNew = new \Collection();

		Sequence::model()->beginTransaction();

			foreach($copies as [$eSequenceNew, $cFlowNew]) {

				Sequence::model()->insert($eSequenceNew);

				$cCrop = self::duplicateCrops($cCropOriginal, $eSequenceNew);

				foreach($cFlowNew as $eFlowNew) {

					$eFlowNew['id'] = NULL;
					$eFlowNew['sequence'] = $eSequenceNew;

					if($eFlowNew['crop']->notEmpty()) {
						$eFlowNew['crop'] = $cCrop[$eFlowNew['crop']['id']];
					}

				}

				if($cFlowNew->notEmpty()) {
					Flow::model()->insert($cFlowNew);
				}

				self::duplicateSlices($cSliceOriginal, $eSequenceNew, $cCrop);

				// La semaine de départ de chaque production suit le décalage
				self::recalculate($eSequenceNew['structure'], $eSequenceNew);

				$cSequenceNew[] = $eSequenceNew;

			}

		Sequence::model()->commit();

		self::placeFeature($eSequence['structure']);

		return $cSequenceNew;

	}

	// Une copie des productions `$cCrop` de l'original dans `$eSequenceNew`, indexée par la production d'origine
	private static function duplicateCrops(\Collection $cCrop, Sequence $eSequenceNew): \Collection {

		$cCropNew = new \Collection();

		foreach($cCrop as $id => $eCrop) {

			$eCropNew = clone $eCrop;
			$eCropNew['id'] = NULL;
			$eCropNew['sequence'] = $eSequenceNew;

			// La boucle permet de peupler l'ID
			Crop::model()->insert($eCropNew);

			$cCropNew[$id] = $eCropNew;

		}

		return $cCropNew;

	}

	private static function duplicateSlices(\Collection $cSlice, Sequence $eSequenceNew, \Collection $cCrop): void {

		if($cSlice->empty()) {
			return;
		}

		$cSliceNew = new \Collection();

		foreach($cSlice as $eSlice) {

			$eSliceNew = clone $eSlice;
			$eSliceNew['id'] = NULL;
			$eSliceNew['sequence'] = $eSequenceNew;
			$eSliceNew['crop'] = $cCrop[$eSlice['crop']['id']];

			$cSliceNew[] = $eSliceNew;

		}

		Slice::model()->insert($cSliceNew);

	}

	// `$notify` à FALSE pour qui écrit aussi les productions de l'itinéraire et ne le signale qu'une fois (updateWithCrops()).
	public static function update(Sequence $e, array $properties, bool $notify = TRUE): void {

		$e->expects(['id', 'use']);

		Sequence::model()->beginTransaction();

		Sequence::model()
			->select($properties)
			->update($e);

		// Mise à jour de l'utilisation libre ou planche => mettre à jour les densités
		if(in_array('use', $properties)) {

			switch($e['use']) {

				case Sequence::BED :
					Crop::model()
						->whereSequence($e)
						->whereDistance(Crop::SPACING)
						->update([
							'rowSpacing' => NULL,
							'density' => NULL
						]);
					break;

				case Sequence::BLOCK :
					Crop::model()
						->whereSequence($e)
						->whereDistance(Crop::SPACING)
						->update([
							'rows' => NULL,
							'density' => NULL
						]);
					break;

			}

		}

		if(
			array_intersect(['bedWidth', 'alleyWidth'], $properties) and
			$e['use'] === Sequence::BED
		) {
			CropLib::updateDensityBySequence($e);
		}

		Sequence::model()->commit();

		if($notify) {
			self::changed($e);
		}

	}

	/**
	 * Modifier l'itinéraire poste l'itinéraire et toutes ses productions, comme Modifier la série
	 * (\series\SeriesLib::prepareUpdate()) : une production qui porte `crop[n]` se modifie, une autre se crée, et une
	 * production de l'itinéraire absente du formulaire se supprime. Les semaines de la frise se lisent sur la saison de
	 * référence que le formulaire poste (`season`), et deviennent les semaines relatives de l'itinéraire avant que
	 * Crop::actions ne les lise. Rien ne s'écrit ici, updateWithCrops() écrit le tout.
	 */
	public static function prepareUpdate(Sequence $e, array $input): array {

		$e->expects(['structure', 'cycle', 'cCrop']);

		$properties = self::getPropertiesUpdate();

		$e->build($properties, $input, new \PropertyList('update'));

		$crops = self::prepareCrops($e, $input);

		return ($crops === []) ? [] : [$properties, ...$crops];

	}

	/**
	 * Les productions postées par Créer ou Modifier l'itinéraire, `[à modifier, à créer, à supprimer]`, ou un tableau
	 * vide sur un refus qui ne se rattache à aucun bloc. Une production qui porte `crop[n]` est l'une de `$e['cCrop']`.
	 */
	public static function prepareCrops(Sequence $e, array $input): array {

		$season = var_filter($input['season'] ?? NULL, 'int', 0);
		$perennial = ($e['cycle'] === Sequence::PERENNIAL);

		$plants = array_map(intval(...), var_filter($input['plant'] ?? [], 'array'));
		$crops = array_map(intval(...), var_filter($input['crop'] ?? [], 'array'));

		if($plants === []) {
			Sequence::fail('plantsList.check');
			return [];
		}

		if(array_unique($plants) !== $plants) {
			Crop::fail('plant.duplicate');
			return [];
		}

		// Une production d'un autre itinéraire, ou postée deux fois, ne se modifie pas d'ici
		foreach($crops as $crop) {

			if(
				$e['cCrop']->offsetExists($crop) === FALSE or
				count(array_keys($crops, $crop)) > 1
			) {
				Crop::fail('sequence.listed');
				return [];
			}

		}

		// Les semaines se réécrivent production par production dans `actions`, qui doit être un tableau. Une récolte vidée
		// ne poste rien (FormUi::weeks()) : elle se lit comme une liste vide, que CropLib::writeFlows() retire
		$input['actions'] = var_filter($input['actions'] ?? [], 'array', []);
		$input['harvestWeeksExpected'] = var_filter($input['harvestWeeksExpected'] ?? [], 'array', []);

		// Les espèces enregistrées, avant que le build ne les remplace sur les productions de l'itinéraire
		$plantsBefore = [];

		foreach($e['cCrop'] as $eCrop) {
			$plantsBefore[$eCrop['id']] = $eCrop['plant']['id'];
		}

		$propertiesCrop = ['plant', 'varieties', 'seedling', 'seedlingSeeds', 'distance', 'density', 'rows', 'plantSpacing', 'rowSpacing', 'mainUnit', 'yieldExpected', 'actions', 'harvestWeeksExpected'];

		$cCropUpdate = new \Collection();
		$cCropCreate = new \Collection();
		$built = TRUE;

		foreach($plants as $index => $plant) {

			$crop = $crops[$index] ?? NULL;

			if($crop !== NULL) {
				$eCrop = $e['cCrop'][$crop];
			} else {
				$eCrop = new Crop([
					'structure' => $e['structure'],
					'distance' => Crop::SPACING,
					'seedling' => NULL
				]);
			}

			$eCrop['sequence'] = $e;
			$eCrop['season'] = $season;

			// Une intervention commune à l'itinéraire suit la première production du formulaire (FlowLib::shiftFollowing())
			$eCrop['isFirst'] = ($index === array_key_first($plants));

			$posted = var_filter($input['actions'][$index] ?? [], 'array');

			$input['actions'][$index] = self::prepareActions($posted, var_filter($input['seedling'][$index] ?? NULL, '?string'), $season, $perennial);
			$input['harvestWeeksExpected'][$index] ??= [];

			// Le bloc montre une ligne de variété vide à une production qui n'en a pas : laissée telle quelle, elle ne pose
			// aucune variété, là où SliceLib::prepare() en ferait une part de variété inconnue
			if(($input['varieties'][$index]['variety'] ?? NULL) === ['']) {
				$input['varieties'][$index] = ['variety' => [], 'varietyCreate' => [], 'varietyPartPercent' => []];
			}

			$fw = new \FailWatch();

			$eCrop->buildIndex($propertiesCrop, $input, $index, ($crop !== NULL) ? new \PropertyList('update') : new \PropertyList());

			if($fw->ok()) {
				self::checkCropWeeks($eCrop, $posted, $index, isNew: ($crop === NULL));
			} else {
				$built = FALSE;
			}

			if($crop !== NULL) {
				$cCropUpdate->append($eCrop);
			} else {
				$cCropCreate->append($eCrop);
			}

		}

		$cCropDelete = $e['cCrop']->find(fn(Crop $eCrop) => in_array($eCrop['id'], $crops, TRUE) === FALSE);

		// Les contrôles entre blocs lisent l'espèce de chacun, qu'un bloc refusé n'a pas toujours
		if($built === FALSE) {
			return [$cCropUpdate, $cCropCreate, $cCropDelete];
		}

		// Une production retirée dont un autre bloc, ajouté ou gardé, reprend l'espèce perdrait ses interventions et les
		// séries qui la citent : on la garde plutôt que de la remplacer
		$plantsDeleted = array_map(fn(Crop $eCrop) => $eCrop['plant']['id'], iterator_to_array($cCropDelete));

		if(
			$cCropCreate->find(fn(Crop $eCrop) => in_array($eCrop['plant']['id'], $plantsDeleted, TRUE))->notEmpty() or
			$cCropUpdate->find(fn(Crop $eCrop) => in_array($eCrop['plant']['id'], $plantsDeleted, TRUE))->notEmpty()
		) {
			Crop::fail('plant.removed');
			return [];
		}

		$cCropUpdate = self::sortCropUpdate($cCropUpdate, $plantsBefore);

		if($cCropUpdate === NULL) {
			Crop::fail('plant.swap');
			return [];
		}

		return [$cCropUpdate, $cCropCreate, $cCropDelete];

	}

	/**
	 * Les productions gardées dans un ordre d'écriture qui ne passe jamais par deux fois la même espèce sur l'itinéraire
	 * (UNIQUE sequence, plant) : une production qui prend l'espèce d'une autre s'écrit après elle. NULL quand des
	 * productions échangent leurs espèces en cercle, ce qu'aucun ordre n'écrit.
	 */
	private static function sortCropUpdate(\Collection $cCropUpdate, array $plantsBefore): ?\Collection {

		$pending = iterator_to_array($cCropUpdate);
		$cCropSorted = new \Collection();

		while($pending !== []) {

			$ready = array_filter($pending, fn(Crop $eCrop) => (
				$eCrop['plant']['id'] === $plantsBefore[$eCrop['id']] or
				array_filter($pending, fn(Crop $eCropOther) => $eCropOther->is($eCrop) === FALSE and $plantsBefore[$eCropOther['id']] === $eCrop['plant']['id']) === []
			));

			if($ready === []) {
				return NULL;
			}

			foreach($ready as $key => $eCrop) {
				$cCropSorted->append($eCrop);
				unset($pending[$key]);
			}

		}

		return $cCropSorted;

	}

	/**
	 * Les semaines d'implantation de la frise, « 2026-W18 » sur la saison de référence, dans la forme que Crop::actions
	 * lit, une semaine et son année relative. Une semaine hors de l'itinéraire part avec une année qui n'en est pas une,
	 * que Crop::actions refuse. Une étape vide ne part pas.
	 */
	private static function prepareActions(array $posted, ?string $seedling, int $season, bool $perennial): array {

		$actions = [];

		// Seules les étapes de l'implantation postée se lisent, comme sur une série (Cultivation::properties()) : la frise
		// poste aussi celles des autres implantations, cachées, avec l'année seule
		$kept = match($seedling) {
			Crop::SOWING => [ACTION_SEMIS_DIRECT],
			Crop::YOUNG_PLANT => [ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION],
			Crop::YOUNG_PLANT_BOUGHT => [ACTION_PLANTATION],
			default => []
		};

		foreach($kept as $fqn) {

			$week = $posted[$fqn] ?? NULL;

			if($week === NULL or $week === '') {
				continue;
			}

			$converted = Flow::fromSeasonWeek($season, $week, $perennial);

			$actions[$fqn] = ($converted === NULL) ?
				['week' => $week, 'year' => 2] :
				['week' => Flow::toSeasonWeek($season, ...$converted), 'year' => $converted[1] ?? 0];

		}

		return $actions;

	}

	/**
	 * Ce que le build d'une production de la frise ne peut pas savoir : l'étape vidée (`actionsCleared`), que
	 * CropLib::writeFlows() lit comme une intervention à supprimer, l'étape de départ, qu'une production ajoutée demande et
	 * qu'une production ne vide pas, comme une série (\series\SeriesLib::checkStart()), et les bornes d'une annuelle, de
	 * la semaine 40 de l'année précédente à la semaine 12 de la suivante (Flow::buildPeriodOnly()).
	 */
	private static function checkCropWeeks(Crop $eCrop, array $posted, int $index, bool $isNew): void {

		$kept = match($eCrop['seedling']) {
			Crop::SOWING => [ACTION_SEMIS_DIRECT],
			Crop::YOUNG_PLANT => [ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION],
			Crop::YOUNG_PLANT_BOUGHT => [ACTION_PLANTATION],
			NULL => []
		};

		$eCrop['actionsCleared'] = array_values(array_filter($kept, fn(string $fqn) => ($posted[$fqn] ?? NULL) === ''));

		if($isNew and $eCrop['seedling'] === NULL) {
			Crop::fail('seedling.check', wrapper: 'seedling['.$index.']');
			return;
		}

		if($kept !== []) {

			$start = match($eCrop['seedling']) {
				Crop::SOWING => ACTION_SEMIS_DIRECT,
				Crop::YOUNG_PLANT, Crop::YOUNG_PLANT_BOUGHT => ACTION_PLANTATION,
			};

			if(
				in_array($start, $eCrop['actionsCleared'], TRUE) or
				($isNew and isset($eCrop['actions'][$start]) === FALSE)
			) {
				Crop::fail('actions.start', wrapper: 'actions['.$index.']['.$start.']');
				return;
			}

		}

		if($eCrop['sequence']['cycle'] === Sequence::PERENNIAL) {
			return;
		}

		$weeks = [];

		foreach($eCrop['actions'] as $fqn => [$week, $year]) {
			$weeks['actions['.$index.']['.$fqn.']'][] = [$week, $year];
		}

		foreach($eCrop['harvestWeeksExpected'] as $week) {
			$weeks['harvestWeeksExpected['.$index.']'][] = [week_number($week), week_year($week) - $eCrop['season']];
		}

		foreach($weeks as $wrapper => $list) {

			foreach($list as [$week, $year]) {

				if($year === -1 and $week < SequenceSetting::MIN_WEEK_MINUS_1) {
					Flow::fail('weekTooSoonAnnual', wrapper: $wrapper);
					return;
				}

				if($year === 1 and $week > SequenceSetting::MIN_WEEK_PLUS_1) {
					Flow::fail('weekTooLateAnnual', wrapper: $wrapper);
					return;
				}

			}

		}

	}

	/**
	 * Écrit ce que prepareUpdate() a lu, dans une transaction, et ne signale l'itinéraire qu'une fois, à la fin. Les
	 * retraits partent en dernier, comme sur une série
	 * (\series\SeriesLib::updateWithCultivations()) : l'itinéraire n'est jamais sans production, et une intervention
	 * commune ne passe sur la production restante que s'il n'en reste qu'une (CropLib::delete()). Les interventions de
	 * la frise s'écrivent sur celles que le formulaire a montrées, lues avant toute écriture.
	 */
	public static function updateWithCrops(Sequence $e, array $properties, \Collection $cCropUpdate, \Collection $cCropCreate, \Collection $cCropDelete): void {

		$e->expects(['structure', 'cycle']);

		$cFlow = FlowLib::getBySequence($e, ($e['cycle'] === Sequence::PERENNIAL) ? 1 : NULL);

		Sequence::model()->beginTransaction();

		$fw = new \FailWatch();

		self::update($e, $properties, notify: FALSE);

		foreach($cCropUpdate as $eCrop) {
			CropLib::update($eCrop, ['plant', 'varieties', 'seedling', 'seedlingSeeds', 'distance', 'density', 'rows', 'plantSpacing', 'rowSpacing', 'mainUnit', 'yieldExpected'], notify: FALSE);
		}

		foreach($cCropCreate as $eCrop) {

			// Une production ajoutée naît sans intervention : writeFlows() crée ses étapes avec celles des autres
			$actions = $eCrop['actions'];
			$eCrop['actions'] = [];

			CropLib::create($eCrop, notify: FALSE);

			// Une production refusée a annulé toute la transaction (Module::rollBack()) : la suivante s'écrirait hors d'elle
			$fw->validate(onKo: fn() => Sequence::model()->rollBack());

			$eCrop['actions'] = $actions;

		}

		foreach([...$cCropUpdate, ...$cCropCreate] as $eCrop) {
			CropLib::writeFlows($eCrop, $cFlow, $eCrop['isFirst']);
		}

		foreach($cCropDelete as $eCrop) {
			CropLib::delete($eCrop, notify: FALSE);
		}

		// Les interventions de la frise s'écrivent sans recalcul, l'itinéraire se recalcule ici une seule fois
		self::recalculate($e['structure'], $e);

		$fw->validate(onKo: fn() => Sequence::model()->rollBack());

		Sequence::model()->commit();

		self::changed($e);

	}

	/**
	 * Écrit Créer l'itinéraire (create(), sur les productions que `crops` a lues) dans une transaction : l'itinéraire,
	 * chaque production (CropLib::create(), qui compte l'itinéraire), puis les interventions de leurs frises, comme une
	 * production ajoutée dans Modifier l'itinéraire (CropLib::writeFlows()). L'itinéraire se recalcule une seule fois, à
	 * la fin. Un itinéraire neuf n'a rien à signaler (changed()) : rien ne le recopie encore.
	 */
	private static function createWithCrops(Sequence $e, \Collection $cCrop): void {

		$e->expects(['structure', 'cycle']);

		Sequence::model()->beginTransaction();

		$fw = new \FailWatch();

		// Chaque production ajoute la sienne (CropLib::create())
		$e['plants'] = 0;

		Sequence::model()->insert($e);

		foreach($cCrop as $eCrop) {

			// Une production naît sans intervention : writeFlows() crée ses étapes
			$actions = $eCrop['actions'];
			$eCrop['actions'] = [];

			CropLib::create($eCrop, notify: FALSE);

			// Une production refusée a annulé toute la transaction (Module::rollBack()) : la suivante s'écrirait hors
			// d'elle, sur un itinéraire qui n'existe plus
			$fw->validate(onKo: fn() => Sequence::model()->rollBack());

			$eCrop['actions'] = $actions;

		}

		foreach($cCrop as $eCrop) {
			CropLib::writeFlows($eCrop, new \Collection(), $eCrop['isFirst']);
		}

		self::recalculate($e['structure'], $e);

		$fw->validate(onKo: fn() => Sequence::model()->rollBack());

		Sequence::model()->commit();

		self::placeFeature($e['structure']);

	}

	/**
	 * Un itinéraire vient de changer, ses cultures ou ses interventions comprises : ce qui en garde une copie la
	 * recopie (la publication dans la communauté, `forum\SequenceObserverLib`). Émis au bout de chaque écriture, une
	 * seule fois pour une écriture qui en enchaîne plusieurs.
	 */
	public static function changed(Sequence $e): void {
		self::notify('updated', $e);
	}

	public static function delete(Sequence $e): void {

		$e->expects(['id', 'structure']);

		Sequence::model()->beginTransaction();

		Sequence::model()
			->whereDuplicateOf($e)
			->update([
				'duplicateOf' => new Sequence()
			]);

		Crop::model()
			->whereSequence($e)
			->delete();

		Flow::model()
			->whereSequence($e)
			->delete();

		Slice::model()
			->whereSequence($e)
			->delete();

		\gallery\Photo::model()
			->whereStructure($e['structure'])
			->whereSequence($e)
			->delete();

		\series\Series::model()
			->whereStructure($e['structure'])
			->whereSequence($e)
			->update([
				'sequence' => new Sequence()
			]);

		\series\Cultivation::model()
			->whereStructure($e['structure'])
			->whereSequence($e)
			->update([
				'sequence' => new Sequence(),
				'crop' => new Crop()
			]);

		Sequence::model()->delete($e);

		Sequence::model()->commit();

		self::notify('deleted', $e);

	}

	public static function recalculate(\structure\Structure $eStructure, Sequence $e): void {

		self::doRecalculate(
			Crop::model(),
			Flow::model(),
			'sequence',
			'crop',
			new \Sql('MIN(IF(weekOnly IS NOT NULL, CAST(weekOnly AS SIGNED) + yearOnly * 100, CAST(weekStart AS SIGNED) + yearStart * 100))', 'int'),
			new \Sql('MIN(IF(weekOnly IS NOT NULL, CAST(weekOnly AS SIGNED) + yearOnly * 100, CAST(weekStop AS SIGNED) + yearStop * 100))', 'int'),
			$eStructure,
			$e,
			['id', 'plant']
		);

	}

	public static function doRecalculate(
		\ModuleModel $mCrop,
		\ModuleModel $mFlow,
		string $propertySequence,
		string $propertyCrop,
		\Sql $start,
		\Sql $stop,
		\structure\Structure $eStructure,
		\Element $e,
		array $selectCrop
	): \Collection {

		$e->expects(['cycle']);

		$cAction = \work\Action::model()
			->select('id', 'fqn')
			->or(
				fn() => $this->whereFqn('IN', [ACTION_PLANTATION, ACTION_SEMIS_DIRECT]),
				fn() => $this->whereSoil(TRUE)
			)
			->whereStructure($eStructure)
			->getCollection( index: 'id');

		$e['bedStartCalculated'] = NULL;
		$e['bedStopCalculated'] = NULL;

		$cCrop = $mCrop
			->select($selectCrop)
			->where($propertySequence, $e)
			->getCollection(NULL, NULL, 'id');

		foreach($cCrop as $eCrop) {
			
			$eCrop->merge([
				'startWeek' => NULL,
				'startAction' => NULL
			]);

		}


		// Date d'implantation
		$cFlow = $mFlow
			->select([
				'start' => $start,
				'stop' => $stop,
				'action',
				$propertyCrop => [
					'plant' => ['fqn']
				]
			])
			->whereAction('IN', $cAction)
			->where($propertySequence, $e)
			->group([$propertyCrop, 'action'])
			->sort(new \Sql('('.$propertyCrop.' IS NULL)'))
			->getCollection();

		foreach($cFlow as $eFlow) {

			$actionFqn = $cAction[$eFlow['action']['id']]['fqn'];

			// Cas des actions spécifiques traité en premier
			if($eFlow[$propertyCrop]->notEmpty()) {

				$currentCrop = $eFlow[$propertyCrop]['id'];

				switch($actionFqn) {

					case ACTION_PLANTATION :
					case ACTION_SEMIS_DIRECT :
						if($cCrop[$currentCrop]['startWeek'] === NULL or $eFlow['start'] < $cCrop[$currentCrop]['startWeek']) {
							$cCrop[$currentCrop]['startWeek'] = $eFlow['start'];
							$cCrop[$currentCrop]['startAction'] = match($actionFqn) {
								ACTION_PLANTATION => Crop::PLANTING,
								ACTION_SEMIS_DIRECT => Crop::SOWING,
							};
						}
						break;

				}

			}
			// Cas des actions partagées traité après
			else {

				foreach($cCrop as $currentCrop => $currentValue) {

					switch($actionFqn) {

						case ACTION_PLANTATION :
						case ACTION_SEMIS_DIRECT :
							if($currentValue['startWeek']=== NULL or $eFlow['start'] < $currentValue['startWeek']) {
								$cCrop[$currentCrop]['startWeek'] = $eFlow['start'];
								$cCrop[$currentCrop]['startAction'] = match($actionFqn) {
									ACTION_PLANTATION => Crop::PLANTING,
									ACTION_SEMIS_DIRECT => Crop::SOWING,
								};
							}
							break;

					}

				}

			}

			if($e['bedStartCalculated'] === NULL or $eFlow['start'] < $e['bedStartCalculated']) {
				$e['bedStartCalculated'] = $eFlow['start'];
			}
			if($e['bedStopCalculated'] === NULL or $eFlow['stop'] > $e['bedStopCalculated']) {
				$e['bedStopCalculated'] = $eFlow['stop'];
			}

		}

		foreach($cCrop as $eCrop) {

			$mCrop
				->select(['startWeek', 'startAction'])
				->update($eCrop);

		}

		return $cCrop;

	}

}
?>
