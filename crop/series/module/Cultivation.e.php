<?php
namespace series;

class Cultivation extends CultivationElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'series' => SeriesElement::getSelection(),
			'structure' => ['name'],
			'plant' => \plant\PlantElement::getSelection(),
			'varietiesTool' => ['name', 'routineValue'],
			'cSlice' => SliceLib::delegateByCultivation(),
			'sequence' => ['name', 'mode'],
			'harvestedByUnit' => function(Cultivation $e): ?array {

				if($e['harvestedByUnit'] === NULL) {
					return NULL;
				}
				$e->sortUnits('harvestedByUnit');

				return $e['harvestedByUnit'];

			},
			'yieldByUnit' => function(Cultivation $e): ?array {

				if($e['harvestedByUnit'] === NULL) {
					return NULL;
				}

				$yield = $e['harvestedByUnit'];

				if($e['mainUnit'] === Cultivation::KG) {

					$yield[Cultivation::KG] ??= 0;

					if(isset($yield[Cultivation::BUNCH]) and $e['bunchWeight']) {
						$yield[Cultivation::KG] += $yield[Cultivation::BUNCH] * $e['bunchWeight'];
						unset($yield[Cultivation::BUNCH]);
					}

					if(isset($yield[Cultivation::UNIT]) and $e['unitWeight']) {
						$yield[Cultivation::KG] += $yield[Cultivation::UNIT] * $e['unitWeight'];
						unset($yield[Cultivation::UNIT]);
					}

				}

				return $yield;

			},
			'harvestExpected' => function(Cultivation $e): ?float {

				if($e['yieldExpected'] === NULL) {
					return NULL;
				}

				if($e['area'] !== NULL) {
					return round($e['yieldExpected'] * $e['area']);
				} else {
					return NULL;
				}

			},
			'harvestExpectedTarget' => function(Cultivation $e): ?float {

				if($e['yieldExpected'] === NULL) {
					return NULL;
				}

				return $e['series']['areaTarget'] ? round($e['yieldExpected'] * $e['series']['areaTarget']) : NULL;

			},
			'yield' => new \Sql('IF(area IS NOT NULL AND harvested IS NOT NULL, ROUND(harvested / area * 10) / 10, NULL)', 'float'),
		];

	}

	/** Les étapes d'implantation qu'un mode d'implantation porte, aucune tant qu'il n'est pas choisi. */
	public static function getImplantationActions(?string $seedling): array {

		return match($seedling) {
			Cultivation::SOWING => [ACTION_SEMIS_DIRECT],
			Cultivation::YOUNG_PLANT => [ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION],
			Cultivation::YOUNG_PLANT_BOUGHT => [ACTION_PLANTATION],
			NULL => []
		};

	}

	/**
	 * L'année où la culture compte dans le suivi des rotations (onglet Rotations, rotation par jardin, délai à la pose) :
	 * celle de son implantation, que `startWeek` compte depuis sa saison. Un ail planté à l'automne pour la saison
	 * suivante y est donc de l'année de sa plantation. Une pérenne, et
	 * une culture sans implantation, restent à leur saison : la pérenne est sur la planche chaque année où elle a une
	 * saison.
	 */
	public function getRotationYear(Series $eSeries): int {

		$this->expects(['season', 'startWeek']);
		$eSeries->expects(['cycle']);

		if(
			$eSeries['cycle'] === Series::PERENNIAL or
			$this['startWeek'] === NULL
		) {
			return $this['season'];
		}

		return $this['season'] + $this->getStartYears();

	}

	/**
	 * L'écart en années entre l'implantation et la saison. `startWeek` vaut semaine + (année - saison) * 100
	 * (`SeriesLib`) : une culture peut commencer plusieurs années avant ou après sa saison, d'où la division arrondie
	 * vers le bas.
	 */
	protected function getStartYears(): int {
		return (int)floor($this['startWeek'] / 100);
	}

	public function getStartWeek(int $year): string {

		$years = $this->getStartYears();

		return ($year + $years).'-W'.sprintf('%02d', $this['startWeek'] - $years * 100);

	}

	/**
	 * Une production enregistrée d'une pérenne au-delà de sa première année a été semée et plantée une saison
	 * précédente, comme Series::getBedDates() la tient en place dès la semaine 1 : sa saison n'a plus que la récolte.
	 * Une production neuve d'une telle série se plante dans la saison, elle n'est pas installée, et une production
	 * qui porte une intervention d'implantation dans la saison (`implanted`, posé par SeriesLib à partir de getTasksOfCultivation()) non plus :
	 * ajoutée en année 2 ou replantée, elle garde ses semaines à la vue et au déplacement.
	 */
	public function isInstalled(): bool {

		// La série d'une production neuve n'a pas toujours d'année de culture (series:addPlant) : elle ne se lit pas
		if($this->exists() === FALSE) {
			return FALSE;
		}

		$this->expects(['series' => ['cycle', 'perennialSeason']]);

		if($this['series']['cycle'] !== Series::PERENNIAL or $this['series']['perennialSeason'] <= 1) {
			return FALSE;
		}

		$this->expects(['implanted']);

		return ($this['implanted'] === FALSE);

	}

	/**
	 * Sans mode d'implantation, ou sans la semaine de son semis direct ou de sa plantation, une production ne termine pas
	 * sa série, comme SeriesWrite.updateMissing() le lit sur la frise de l'écran de modification. Une production
	 * installée n'a plus rien à choisir. `cTaskFrise` porte les interventions d'implantation de la production et de la
	 * série (SeriesLib::fillSheet()).
	 */
	public function isStartMissing(): bool {

		if($this->isInstalled()) {
			return FALSE;
		}

		$this->expects(['seedling', 'cTaskFrise']);

		if($this['seedling'] === NULL) {
			return TRUE;
		}

		$start = match($this['seedling']) {
			Cultivation::SOWING => ACTION_SEMIS_DIRECT,
			Cultivation::YOUNG_PLANT, Cultivation::YOUNG_PLANT_BOUGHT => ACTION_PLANTATION,
		};

		return $this['cTaskFrise']->find(fn(Task $eTask) => $eTask['action']['fqn'] === $start and ($eTask['doneWeek'] ?? $eTask['plannedWeek']) !== NULL)->empty();

	}

	public function getYoungPlants(Slice $eSlice = new Slice(),  ?bool &$targeted = NULL, ?int $safetyMargin = NULL, ?string &$error = NULL): ?int {

		$this->expects([
			'series' => ['use', 'area', 'areaTarget', 'length', 'lengthTarget'],
			'distance',
		]);

		$safetyMarginMultiplier = (1 + ($safetyMargin ?? 0) / 100);

		if($eSlice->empty()) {
			$slicePercent = 100;
			$varietiesUnit = Cultivation::PERCENT;
		} else {

			switch($this['varietiesUnit']) {

				case Cultivation::PLANT :
					return round($eSlice['partPlant'] * $safetyMarginMultiplier);

				case Cultivation::TRAY :
					$this->expects([
						'varietiesTool' => ['routineValue']
					]);
					return round($eSlice['partTray'] * $this['varietiesTool']['routineValue']['value'] * $safetyMarginMultiplier);

			}

			$slicePercent = $eSlice['partPercent'];
			$varietiesUnit = $this['varietiesUnit'];

		}

		if($this['density'] === NULL) {
			$error = 'density';
			return NULL;
		}

		if(
			($this['series']['use'] === Series::BLOCK) or
			($this['series']['use'] === Series::BED and $this['distance'] === Cultivation::DENSITY)
		) {

			if($this['series']['area'] !== NULL) {
				$area = $this['series']['area'];
				$targeted = FALSE;
			} else if($this['series']['areaTarget'] !== NULL) {
				$area = $this['series']['areaTarget'];
				$targeted = TRUE;
			} else {
				$error = 'area';
				return NULL;
			}

			switch($varietiesUnit) {

				case Cultivation::PERCENT :
					return round($area * $this['density'] * $slicePercent / 100 * $safetyMarginMultiplier);

				case Cultivation::AREA :
					return round($eSlice['partArea'] * $this['density'] * $safetyMarginMultiplier);

				case Cultivation::LENGTH :
					// `series.area` est bâtie place par place, avec la largeur de chaque planche (Place.l.php:171) :
					// une longueur ne s'y convertit que par sa part de la longueur totale, comme dans getArea().
					$length = $this['series']['length'] ?? $this['series']['lengthTarget'];

					if($length === NULL) {
						$error = 'length';
						return NULL;
					}

					return round($eSlice['partLength'] / $length * $area * $this['density'] * $safetyMarginMultiplier);

			};

		} else {

			if($this['series']['length'] !== NULL) {
				$length = $this['series']['length'];
				$targeted = FALSE;
			} else if($this['series']['lengthTarget'] !== NULL) {
				$length = $this['series']['lengthTarget'];
				$targeted = TRUE;
			} else {
				$error = 'length';
				return NULL;
			}

			$plantsByMeter = (100 / $this['plantSpacing']) * $this['rows'];

			switch($varietiesUnit) {

				case Cultivation::PERCENT :
					return round($length * $plantsByMeter * $slicePercent / 100 * $safetyMarginMultiplier);

				case Cultivation::LENGTH :
					return round($eSlice['partLength'] * $plantsByMeter * $safetyMarginMultiplier);

			}

		}

	}

	public function getSeeds(Slice $eSlice = new Slice(),  ?bool &$targeted = NULL, ?int $safetyMargin = NULL, ?string &$error = NULL): ?int {

		$youngPlants = self::getYoungPlants($eSlice, $targeted, $safetyMargin, $error);

		if($youngPlants !== NULL) {

			switch($this['seedling']) {

				case Cultivation::SOWING :
				case Cultivation::YOUNG_PLANT :
					return $youngPlants * $this['seedlingSeeds'];

				case Cultivation::YOUNG_PLANT_BOUGHT :
					return NULL;

			}

		}

		return NULL;

	}

	public function getHarvestExpectedOrTarget(): ?float {

		$this->expects([
			'series' => ['area', 'areaTarget'],
			'yieldExpected',
		]);

		$area = $this['series']['area'] ?? $this['series']['areaTarget'];

		if($area === NULL or $this['yieldExpected'] === NULL) {
			return NULL;
		}

		return $this['yieldExpected'] * $area;

	}

	/**
	 * Les semaines de récolte que la culture garde au plan, et la récolte prévue qui leur revient :
	 * `['weeks' => [semaine ISO, …], 'harvest' => ?float]`, `harvest` comme `getHarvestExpectedOrTarget()`.
	 * NULL quand la culture ne compte plus au plan.
	 *
	 * Une série clôturée ne récoltera plus rien : ses semaines passées restent au plan, avec leur part de la
	 * récolte prévue, et une série clôturée avant sa première récolte n'y compte plus (signalé le 2026-11-03).
	 * Les paniers (`toolbox\CompositionLib::getCultivations()`) et le prévisionnel financier
	 * (`plant\ForecastMonthLib`) étalent ainsi la même récolte.
	 */
	public function getHarvestKept(): ?array {

		$this->expects([
			'series' => ['area', 'areaTarget', 'status'],
			'yieldExpected', 'harvestWeeksExpected',
		]);

		$weeks = $this['harvestWeeksExpected'] ?? [];
		$harvest = $this->getHarvestExpectedOrTarget();

		if($this['series']->isClosed()) {

			$weeksPassed = array_values(array_filter($weeks, fn(string $week) => $week <= \Clock::week()));

			if($weeksPassed === []) {
				return NULL;
			}

			if($harvest !== NULL) {
				$harvest = $harvest * count($weeksPassed) / count($weeks);
			}

			$weeks = $weeksPassed;

		}

		return [
			'weeks' => $weeks,
			'harvest' => $harvest,
		];

	}

	public function calculateHarvestedNormalized() {

		$this->expects(['mainUnit', 'harvestedByUnit', 'bunchWeight', 'unitWeight']);

		if($this['harvestedByUnit'] === NULL) {
			$this['harvestedNormalized'] = NULL;
			return;
		}

		if($this['mainUnit'] === Cultivation::KG) {

			$result = $this['harvestedByUnit'][Cultivation::KG] ?? 0;

			if(isset($this['harvestedByUnit'][Cultivation::BUNCH]) and $this['bunchWeight']) {
				$result += $this['harvestedByUnit'][Cultivation::BUNCH] * $this['bunchWeight'];
			}

			if(isset($this['harvestedByUnit'][Cultivation::UNIT]) and $this['unitWeight']) {
				$result += $this['harvestedByUnit'][Cultivation::UNIT] * $this['unitWeight'];
			}

			$this['harvestedNormalized'] = ($result > 0) ? $result : NULL;
		} else {
			$this['harvestedNormalized'] = $this['harvested'];
		}

	}

	// ⚠️ `canPlanning()` et non `canWrite()`, dont le parent répond « est membre » : sans droit de
	// rôle, toute adhésion lisait et écrivait le plan de culture.
	public function canRead(): bool {

		$this->expects(['structure']);

		return $this['structure']->canPlanning();

	}

	public function canWrite(): bool {

		$this->expects(['structure']);

		return $this['structure']->canPlanning();

	}

	// Une culture ne se modifie plus quand sa série est clôturée : ses
	// interventions sont terminées, rouvrir la série est le passage obligé.
	public function acceptWrite(): bool {

		$this->expects(['structure']);

		return $this['structure']->acceptWrite();

	}

	public function acceptUpdate(): bool {

		$this->expects(['series']);

		return (
			$this->acceptWrite() and
			$this['series']->isOpen()
		);

	}

	public function sortUnits(string $property): void {

		$this->expects(['harvestedByUnit']);

		if($this['harvestedByUnit'] === NULL) {
			throw new \Exception('harvestedByUnit must not be NULL');
		}

		uksort($this['harvestedByUnit'], function($key1, $key2) {

			if($key1 === $this['mainUnit']) {
				return -1;
			}

			if($key2 === $this['mainUnit']) {
				return 1;
			}

			return strcmp($key1, $key2);

		});

	}

	public function getHarvestBounds(): array {

		$this->expects(['harvestWeeks', 'harvestWeeksExpected']);

		$min = NULL;
		$max = NULL;

		if($this['harvestWeeksExpected'] !== NULL) {

			$min = min($this['harvestWeeksExpected']);
			$max = max($this['harvestWeeksExpected']);

		}

		if($this['harvestWeeks'] !== NULL) {

			$min = ($min === NULL) ? min($this['harvestWeeks']) : min($min, min($this['harvestWeeks']));
			$max = ($max === NULL) ? max($this['harvestWeeks']) : max($max, max($this['harvestWeeks']));

		}

		return [$min, $max];

	}

	/**
	 * Les semaines de récolte prévues, triées, celles d'une récolte prévue par mois comprises : ce que la frise du
	 * formulaire montre (CultivationUi::getFriseHarvestTile()), et ce à quoi SeriesLib compare la liste postée.
	 */
	public function getHarvestWeeksShown(): array {

		$this->expects(['harvestWeeksExpected', 'harvestMonthsExpected']);

		$weeks = $this['harvestWeeksExpected'] ?: \util\DateLib::convertMonthsToWeeks($this['harvestMonthsExpected'] ?? []);
		sort($weeks);

		return $weeks;

	}

	/**
	 * La récolte attendue semaine par semaine : l'objectif de la culture, ou à défaut celui de la surface visée, réparti
	 * également sur ses semaines de récolte prévues.
	 */
	public function getHarvestExpectedByWeek(): array {

		$this->expects(['harvestExpected', 'harvestExpectedTarget', 'harvestWeeksExpected']);

		$expected = $this['harvestExpected'] ?? $this['harvestExpectedTarget'];

		if($expected === NULL or $expected <= 0 or $this['harvestWeeksExpected'] === NULL or $this['harvestWeeksExpected'] === []) {
			return [];
		}

		return array_fill_keys($this['harvestWeeksExpected'], $expected / count($this['harvestWeeksExpected']));

	}

	public function format(string $property, array $options = []): ?string {

		switch($property) {

			case 'yield' :
			case 'yieldExpected' :
			case 'harvested' :
			case 'harvestExpected' :
			case 'harvestExpectedTarget' :
				return \sequence\CropUi::getYield($this, $property, 'mainUnit', $options);

			default :
				return parent::format($property, $options);

		}

	}

	public static function properties(\PropertyList $l): void {

		$spacing = function(float|int|null &$value, \PropertyList $l): bool {

			if($l->isInvalid('distance')) { // La distance génère déjà une erreur
				return TRUE;
			}

			$this->expects(['distance']);

			if($this['distance'] !== Cultivation::SPACING) {
				$value = NULL;
			}

			return TRUE;

		};

		$l->property('series')
			->addAfterCheck('open', function(Series $eSeries): bool {

				$this->expects(['structure']);

				return Series::model()
					->whereStructure($this['structure'])
					->whereStatus(Series::OPEN)
					->exists($eSeries);

			});

		$l->property('crop')
			->replaceCheck(function(\sequence\Crop $eCrop): bool {

				return (
					$eCrop->empty() or
					\sequence\Crop::model()
						->select([
							'id'
						])
						->get($eCrop)
				);

			})
			// Le formulaire ne propose que les espèces de l'itinéraire de la série, l'API les désigne
			// par leur référence
			->addAfterCheck('sequence', function(\sequence\Crop $eCrop): bool {

				if($eCrop->empty()) {
					return TRUE;
				}

				$this->expects(['sequence']);

				return \sequence\Crop::model()
					->whereSequence($this['sequence'])
					->exists($eCrop);

			});

		$l->property('harvest')
			->addAfterCast('array', function(&$harvest): bool {

				if($harvest === []) {
					$harvest = NULL;
				}

				return (
					$harvest === NULL or
					is_array($harvest)
				);

			})
			->replaceCheck(function(?array &$harvest): bool {

				if($harvest === NULL) {
					return TRUE;
				}

				foreach($harvest as $month) {
					if(\Filter::check('month', $month) === FALSE) {
						return FALSE;
					}
				}

				return TRUE;

			});

		$l->property('plant')
			->addAfterCast('owned', function(\plant\Plant $ePlant, \PropertyList $l): bool {

				if($l->for === 'update') {

					if($ePlant->empty()) {
						$ePlant->merge($this['plant']);
						return TRUE;
					}

				}

				if(
					$ePlant->empty() === FALSE and
					\plant\Plant::model()
						->select('structure', 'name', 'cycle')
						->get($ePlant) and
					$ePlant['structure']->is($this['structure'])
				) {
					return TRUE;
				} else {
					throw new \BuildElementError();
				}

			})
			->addAfterCheck('unused', function(\plant\Plant $ePlant, \PropertyList $l): bool {

				if($l->for === 'update') {

					if($ePlant->is($this['plant'])) {
						return TRUE;
					}

					$this->expects('series');

					return Cultivation::model()
						->whereSeries($this['series'])
						->wherePlant($ePlant)
						->whereId('!=', $this['plant'])
						->exists() === FALSE;

				} else {
					return TRUE;
				}

			});

		$l->property('varietiesTool')
			->replaceCheck(function(\work\Tool $eTool, \PropertyList $l) {

				$l->expectsBuilt('varietiesUnit');

				if($this['varietiesUnit'] === Cultivation::TRAY) {

					return \work\Tool::model()
						->whereStructure($this['structure'])
						->whereRoutineName('tray')
						->exists($eTool);

				} else {
					return $eTool->empty();
				}

			});

		$l->property('varieties')
			// varieties et actions ne sont pas des colonnes : aucun cast ne précède ces étapes, qui
			// reçoivent la valeur postée telle quelle, de n'importe quel type
			->addBeforeCast('type', fn(mixed $varieties): bool => \sequence\SliceLib::isInput($varieties))
			->replaceCheck(function(mixed $varieties, \PropertyList $l, string $wrapper) {

				$l->expectsBuilt(['varietiesUnit', 'varietiesTool']);

				// Comme pour l'espèce d'un itinéraire (sequence\Crop) : une espèce refusée a déjà son erreur, et
				// les variétés ne se rapportent à aucune
				if($l->isBuilt('plant') === FALSE) {
					return TRUE;
				}

				$this['cSlice'] = \sequence\SliceLib::prepare($this, $varieties, $wrapper);

				if($this['cSlice']->empty()) {
					$this['varietiesUnit'] = Cultivation::PERCENT;
					$this['varietiesTool'] = new \work\Tool();
				}

				return TRUE;

			});

		$l->property('seedlingSeeds')
			->addAfterCast('seedling', function(?int &$seeds, \PropertyList $l): bool {

				if($l->isInvalid('seedling')) { // L'implantation génère déjà une erreur
					return TRUE;
				}

				$this->expects(['seedling']);

				if(in_array($this['seedling'], [Cultivation::SOWING, Cultivation::YOUNG_PLANT]) === FALSE) {
					$seeds = NULL;
				} else {
					$seeds = (int)$seeds;
				}

				return TRUE;

			});

		$l->property('rowSpacing')
			->addAfterCast('spacing', $spacing);

		$l->property('rows')
			->addAfterCast('spacing', $spacing);

		$l->property('plantSpacing')
			->addAfterCast('spacing', $spacing);

		$l->property('stagger')
			->addAfterCast('spacing', function(bool &$stagger): bool {

				$this->expects(['distance']);

				if($this['distance'] !== Cultivation::SPACING) {
					$stagger = FALSE;
				}

				return TRUE;

			});

		// Les mois et les semaines ne sont lus que dans la période choisie, mais une valeur qui n'est pas
		// une liste de textes est refusée dans l'une comme dans l'autre.
		$isPeriods = fn(mixed $periods): bool => ($periods === NULL or (is_array($periods) and array_filter($periods, fn($period) => is_string($period) === FALSE) === []));

		$l->property('harvestMonthsExpected')
			->addBeforeCast('type', $isPeriods)
			->addAfterCheck('months', function(?array $months, \PropertyList $l): bool {

				if($l->isInvalid('harvestPeriodExpected')) { // La période génère déjà une erreur
					return TRUE;
				}

				$this->expects(['harvestPeriodExpected']);

				if($this['harvestPeriodExpected'] !== Cultivation::MONTH) {
					return TRUE;
				}

				return ($months === NULL or array_filter($months, fn($month) => \Filter::check('month', $month) === FALSE) === []);

			})
			->replaceSet(function(?array $months, \PropertyList $l): bool {

				if($l->isInvalid('harvestPeriodExpected')) { // La période génère déjà une erreur
					return TRUE;
				}

				$this->expects(['harvestPeriodExpected']);

				if($this['harvestPeriodExpected'] !== Cultivation::MONTH) {
					return TRUE;
				}

				// Une liste vide vaut l'absence de période, la seule que les lectures de la récolte connaissent (getHarvestBounds())
				if($months === []) {
					$months = NULL;
				}

				$this['harvestMonthsExpected'] = $months;

				if($months === NULL) {
					$this['harvestWeeksExpected'] = NULL;
				} else {
					$this['harvestWeeksExpected'] = \util\DateLib::convertMonthsToWeeks($months);
				}

				return TRUE;

			});

		$l->property('harvestWeeksExpected')
			->addBeforeCast('type', $isPeriods)
			->addAfterCheck('weeks', function(?array $weeks, \PropertyList $l): bool {

				if($l->isInvalid('harvestPeriodExpected')) { // La période génère déjà une erreur
					return TRUE;
				}

				$this->expects(['harvestPeriodExpected']);

				if($this['harvestPeriodExpected'] !== Cultivation::WEEK) {
					return TRUE;
				}

				return ($weeks === NULL or array_filter($weeks, fn($week) => \Filter::check('week', $week) === FALSE) === []);

			})
			->replaceSet(function(?array $weeks, \PropertyList $l): bool {

				if($l->isInvalid('harvestPeriodExpected')) { // La période génère déjà une erreur
					return TRUE;
				}

				$this->expects(['harvestPeriodExpected']);

				if($this['harvestPeriodExpected'] !== Cultivation::WEEK) {
					return TRUE;
				}

				// Une liste vide vaut l'absence de période, la seule que les lectures de la récolte connaissent (getHarvestBounds())
				if($weeks === []) {
					$weeks = NULL;
				}

				$this['harvestWeeksExpected'] = $weeks;

				if($weeks === NULL) {
					$this['harvestMonthsExpected'] = NULL;
				} else {
					$this['harvestMonthsExpected'] = \util\DateLib::convertWeeksToMonths($weeks);
				}

				return TRUE;

			});

		$l->property('actions')
			->replaceSet(function(mixed $actions, \PropertyList $l, string $wrapper): bool {

				if($l->isInvalid('seedling')) { // L'implantation génère déjà une erreur
					return TRUE;
				}

				$this->expects(['seedling']);

				if($actions !== NULL and is_array($actions) === FALSE) {
					throw new \FailException('series\Cultivation::actions.check', wrapper: $wrapper);
				}

				$this['actions'] = [];

				$kept = self::getImplantationActions($this['seedling']);

				// Une semaine qui n'existe pas (2027-W53) est refusée plutôt qu'écartée : l'écarter laissait la culture
				// sans son intervention d'implantation, sans rien dire à qui l'avait envoyée
				foreach($kept as $fqn) {

					$week = $actions[$fqn] ?? NULL;

					if($week === NULL or $week === '') {
						continue;
					}

					if(\Filter::check('week', $week) === FALSE) {
						throw new \FailException('series\Cultivation::actions.check', wrapper: $wrapper.'['.$fqn.']');
					}

					$this['actions'][$fqn] = $week;

				}

				// Une étape postée vide, que la frise a vidée (SeriesWrite.erase()), retire sa semaine à l'intervention
				// qui la porte (CultivationLib::writeTasks()). Une étape que le POST ne nomme pas ne change pas
				$this['actionsCleared'] = array_values(array_filter($kept, fn(string $fqn) => ($actions[$fqn] ?? NULL) === ''));

				// L'étape de départ (semis direct ou plantation) date la série : vidée, elle laisserait une production sans
				// début. L'écran la refuse avant l'envoi, le serveur aussi, un POST se forgeant
				if($kept !== []) {

					$start = match($this['seedling']) {
						Cultivation::SOWING => ACTION_SEMIS_DIRECT,
						Cultivation::YOUNG_PLANT, Cultivation::YOUNG_PLANT_BOUGHT => ACTION_PLANTATION,
					};

					if(in_array($start, $this['actionsCleared'], TRUE)) {
						throw new \FailException('series\Cultivation::actions.start', wrapper: $wrapper.'['.$start.']');
					}

				}

				return TRUE;

			});

		// Le matériel des étapes d'implantation de la frise, par fqn. Une étape que le mode d'implantation ne
		// retient pas n'a pas d'intervention où verser son matériel : sa clé tombe avec elle.
		$l->property('actionsTools')
			->replaceSet(function(mixed $actionsTools, \PropertyList $l, string $wrapper): bool {

				// Une implantation refusée laisse les étapes sans valeur, et des étapes refusées ont déjà leur erreur
				if($l->isInvalid('seedling') or $l->isInvalid('actions')) {
					return TRUE;
				}

				$l->expectsBuilt('actions');

				if($actionsTools !== NULL and is_array($actionsTools) === FALSE) {
					throw new \FailException('series\Cultivation::actionsTools.check', wrapper: $wrapper);
				}

				$this['actionsTools'] = [];
				$this['actionsToolsNew'] = [];

				$cAction = \work\ActionLib::getByStructure($this['structure'], fqn: array_keys($this['actions']), index: 'fqn');
				$toolsKept = $this->getImplantationTools($cAction);

				foreach(array_keys($this['actions']) as $fqn) {

					$tools = $actionsTools[$fqn] ?? [];
					$cToolNew = $this->buildToolsNew($tools, $wrapper.'['.$fqn.']');

					if(\sequence\FlowLib::isReferences($tools) === FALSE) {
						throw new \FailException('series\Cultivation::actionsTools.check', wrapper: $wrapper);
					}

					$eAction = $cAction[$fqn] ?? new \work\Action();

					if($eAction->notEmpty()) {
						$this['actionsToolsNew'][$fqn] = $cToolNew;
					}

					// Comme une intervention modifiée (Task.e.php), le matériel déjà posé sur l'intervention reste, même rattaché à une autre action
					$tools = ($eAction->empty() or $tools === []) ? [] : \work\ToolLib::filterForWork($this['structure'], $eAction, array_map(intval(...), $tools), $toolsKept[$fqn] ?? []);

					// Le plateau des variétés part sur le semis en pépinière, comme quand rien n'est choisi (CultivationLib::createTasks())
					if(
						$fqn === ACTION_SEMIS_PEPINIERE and
						$this->offsetExists('varietiesTool') and
						$this['varietiesTool']->notEmpty()
					) {
						$tools[] = $this['varietiesTool']['id'];
					}

					$this['actionsTools'][$fqn] = array_values(array_unique($tools));

				}

				return TRUE;

			});

	}

	/**
	 * Le matériel qu'une étape de la frise demande de créer arrive sous \work\Tool::getCreateReference(), parmi les
	 * références de `$tools`. Il en sort, et revient en matériels à créer, que CultivationLib::createToolsNew() enregistre
	 * avec les interventions. Un nom pris par un produit est refusé, l'index unique du nom les mettant en concurrence ;
	 * celui d'un matériel actif reprend ce matériel à l'enregistrement.
	 */
	private function buildToolsNew(mixed &$tools, string $wrapper): \Collection {

		$cToolNew = new \Collection();

		if(is_array($tools) === FALSE) {
			return $cToolNew;
		}

		$names = [];

		foreach($tools as $key => $tool) {

			$name = \work\Tool::getCreateName($tool);

			if($name !== NULL) {
				$names[mb_strtolower($name)] = $name;
				unset($tools[$key]);
			}

		}

		if($names === []) {
			return $cToolNew;
		}

		// Les droits qu'exige la création d'un matériel depuis sa page (tool.p.php), sur la structure relue avec son statut
		$eStructure = \structure\StructureLib::getById($this['structure']['id']);

		if(
			new \work\Tool(['structure' => $eStructure])->canCreate() === FALSE or
			$eStructure->active() === FALSE
		) {
			throw new \FailException('series\Cultivation::tools.create', wrapper: $wrapper);
		}

		foreach($names as $name) {

			// Le refus du nom tombe sur la tuile de l'étape, pas sur le nom de la série
			$eTool = \work\ToolLib::getNewTool($this['structure'], NULL);
			$eTool->build(['name'], ['name' => $name], new \PropertyList()->setWrapper(fn() => $wrapper));

			$eToolExisting = \work\ToolLib::getActiveByName($this['structure'], $name);

			if(
				$eToolExisting->notEmpty() and
				in_array($eToolExisting['routineName'], \work\RoutineLib::getProducts(), TRUE)
			) {
				throw new \FailException('series\Cultivation::tools.product', [$name], wrapper: $wrapper);
			}

			$cToolNew[] = $eTool;

		}

		return $cToolNew;

	}

	/**
	 * Le matériel en base de l'intervention que chaque étape d'implantation de la frise écrit, par fqn : la première de
	 * l'action sur cette production ou sur la série, comme CultivationLib::writeTasks(). Rien pour une production neuve.
	 */
	private function getImplantationTools(\Collection $cAction): array {

		if($cAction->empty() or $this->exists() === FALSE or $this['series']->empty()) {
			return [];
		}

		$tools = [];

		$cTask = Task::model()
			->select(['cultivation', 'tools', 'action' => ['fqn']])
			->whereSeries($this['series'])
			->whereAction('IN', $cAction)
			->sort(['plannedWeek' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		foreach($cTask as $eTask) {
			if($eTask['cultivation']->empty() or $eTask['cultivation']->is($this)) {
				$tools[$eTask['action']['fqn']] ??= $eTask['tools'];
			}
		}

		return $tools;

	}

	public function build(array $properties, array $input, \PropertyList $l = new \PropertyList()): void {

		$this->expects([
			'series' => ['use']
		]);

		parent::build($properties, $input, $l);

	}

}
?>
