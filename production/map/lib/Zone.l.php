<?php
namespace map;

class ZoneLib extends ZoneCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {

		// Le contour donne sa surface et se construit donc avant elle. Une parcelle créée sur la carte l'est en dessinant son contour ;
		// celle du panneau peut se dessiner plus tard, son contour ne part pas et reste vide
		return match($origin) {
			'map' => ['name', 'coordinates', 'area'],
			default => ['name', 'coordinates', 'area', 'seasonFirst']
		};

	}

	/**
	 * En modification, le contour ne se construit que par l'API : build() pose NULL sur une propriété absente de l'entrée, et le
	 * panneau, qui ne le porte pas, l'effacerait à chaque enregistrement. Le web le redessine sur la carte (zone:doUpdateShape).
	 *
	 * Dans le panneau, la surface se saisit tant que la parcelle n'a pas de contour pour la donner : le panneau n'a pas de carte
	 * où le redessiner. La liste d'une page qui ne désigne aucune parcelle (ZonePage) porte la surface.
	 */
	public static function getPropertiesUpdate(?string $origin = NULL, Zone $e = new Zone()): array {

		if($origin === 'api') {
			return ['name', 'coordinates', 'area', 'seasonFirst', 'seasonLast'];
		}

		if($e->notEmpty()) {

			$e->expects(['coordinates']);

			if($e['coordinates'] !== NULL) {
				return ['name', 'seasonFirst', 'seasonLast'];
			}

		}

		return ['name', 'area', 'seasonFirst', 'seasonLast'];

	}

	public static function getByStructure(\structure\Structure $eStructure, mixed $id = NULL, ?int $season = NULL): \Collection|Zone {

		if($id !== NULL) {
			Zone::model()->whereId($id);
		}

		SeasonLib::whereSeason(Zone::model(), $season);

		Zone::model()
			->select(Zone::getSelection())
			->whereStructure($eStructure);

		if($id !== NULL) {
			return Zone::model()->get();
		} else {
			return Zone::model()
				->getCollection()
				->sort('name', natural: TRUE);
		}

	}

	/**
	 * La dernière fois qu'une famille de la série qu'on assole est passée sur la planche, parmi les années du suivi
	 * des rotations (`Configuration::getRotationSeasons()`, celles de l'onglet Rotations) : l'année de son implantation
	 * (`\series\Cultivation::getRotationYear()`), ou pour une pérenne restée en place, la saison où elle a été posée
	 * (`since`) et la dernière où elle y était.
	 *
	 * @param array<int, array<int, true>> $passages année => familles de la série arrivées sur la planche, seule l'année est lue
	 * @param array<int, array<int, array<int, true>>> $inPlace année => saison de pose => familles restées en place, seules les années sont lues
	 * @param int[] $rotationSeasons de la plus récente à la plus ancienne
	 * @return ?array{0: int, 1: int} première et dernière saison, NULL quand la famille n'y est pas passée
	 */
	public static function getFamilyLast(array $passages, array $inPlace, array $rotationSeasons): ?array {

		foreach($rotationSeasons as $season) {

			// Une pérenne en place passe avant une arrivée de la même saison : elles finissent toutes deux cette saison,
			// et seule la pérenne dit depuis quand la famille occupe la planche sans interruption
			if(($inPlace[$season] ?? []) !== []) {
				return [min(array_keys($inPlace[$season])), $season];
			}

			if(($passages[$season] ?? []) !== []) {
				return [$season, $season];
			}

		}

		return NULL;

	}

	/**
	 * Le délai de rotation d'une planche pour la série éprouvée. Une culture restée en place depuis la saison
	 * précédente n'y revient pas : seule une autre série de sa famille posée la même saison s'y signale encore.
	 */
	public static function getRotation(?int $rotation, bool $continued): ?int {

		if($continued and $rotation !== 0) {
			return NULL;
		} else {
			return $rotation;
		}

	}

	public static function test(\Collection $cZone, \Search $search, \series\Series $eSeries): void {

		$eSeries->expects([
			'use',
			'bedStartCalculated', 'bedStopCalculated'
		]);

		if($eSeries['use'] !== \series\Series::BED) {
			return;
		}

		$rotations = [];
		$passages = [];
		$inPlace = [];

		// Les cultures passées sur chaque planche, année d'implantation par année, avec les familles de la série qu'elles y
		// ont portées
		$cultures = [];

		// Les planches où la culture éprouvée était la saison précédente : elle y reste en place, sans y revenir
		$continued = [];

		$cPlantFamily = $eSeries['cCultivation']
			->getColumnCollection('plant')
			->getColumnCollection('family')
			->find(fn($ePlantFamily) => $ePlantFamily->notEmpty());

		if($cPlantFamily->empty()) {
			$rotationSeasons = [];
		} else {

			// L'année de la série éprouvée est celle de sa première implantation (`\series\Cultivation::getRotationYear()`),
			// parmi ses cultures qui ont une famille
			$year = NULL;

			foreach($eSeries['cCultivation'] as $eCultivation) {
				if($eCultivation['plant']['family']->notEmpty()) {
					$year = min($year ?? $eCultivation->getRotationYear($eSeries), $eCultivation->getRotationYear($eSeries));
				}
			}

			$rotationSeasons = $eSeries['structure']->conf(Configuration::class)->getRotationSeasons($year);

		}

		if($cPlantFamily->notEmpty()) {

			$rotationLimit = 5;
			$rotationExclude = $eSeries['structure']->conf(Configuration::class)['rotationExclude'];

			$cPlant = \plant\Plant::model()
				->select(['id', 'family'])
				->whereStructure($eSeries['structure'])
				->whereFamily('IN', $cPlantFamily)
				->getCollection(index: 'id');

			$plants = $cPlant->getIds();

			$culture = BedLib::getCulture($eSeries);

			$cCultivationRotation = \series\Cultivation::model()
				->select([
					'series' => ['cycle', 'perennialFirst'],
					'season', 'startWeek', 'plant'
				])
				->whereSeries('!=', $eSeries)
				->whereStructure($eSeries['structure'])
				// La saison suivante porte les séries implantées dès l'année éprouvée, un ail d'automne
				->whereSeason('BETWEEN', new \Sql(($year - $rotationLimit).' AND '.($year + 1)))
				->wherePlant('IN', $plants)
				->wherePlant('NOT IN', $rotationExclude, if: $rotationExclude)
				->getCollection(index: ['series', NULL]);

			// Les familles qu'une série voisine partage avec la série éprouvée, une série pouvant en porter plusieurs, et
			// le délai de son implantation la plus récente. Une culture implantée hors du suivi, après l'année éprouvée ou
			// plus de cinq ans avant, ne compte pas.
			$families = [];
			$rotationsBySeries = [];
			$cSeriesRotation = [];

			foreach($cCultivationRotation as $seriesId => $cCultivation) {

				foreach($cCultivation as $eCultivation) {

					$rotation = $year - $eCultivation->getRotationYear($eCultivation['series']);

					if($rotation < 0 or $rotation > $rotationLimit) {
						continue;
					}

					$families[$seriesId][$cPlant[$eCultivation['plant']['id']]['family']['id']] = TRUE;
					$rotationsBySeries[$seriesId] = min($rotationsBySeries[$seriesId] ?? $rotation, $rotation);
					$cSeriesRotation[$seriesId] = $eCultivation['series'];

				}

			}

			foreach(\series\Place::model()
				->select(['bed', 'series'])
				->whereSeries('IN', array_keys($families))
				->getCollection() as $ePlace) {

				$eSeriesRotation = $cSeriesRotation[$ePlace['series']['id']];
				$rotation = $rotationsBySeries[$ePlace['series']['id']];
				$bedId = $ePlace['bed']['id'];

				// Les autres saisons de la culture éprouvée, une pérenne, ne sont pas un retour de sa famille
				if(BedLib::getCulture($eSeriesRotation) === $culture) {

					if($rotation === 1) {
						$continued[$bedId] = TRUE;
					}

				} else {

					// Une planche peut porter la famille sur plusieurs années : c'est le passage le plus récent qui compte
					$rotations[$bedId] = min($rotations[$bedId] ?? $rotation, $rotation);

				}

				$cultures[$bedId][$year - $rotation][BedLib::getCulture($eSeriesRotation)] = $families[$ePlace['series']['id']];

			}

			// Un passage ne se compte que la saison où une culture arrive : une pérenne restée en place ne compte qu'une fois.
			// Ses saisons suivantes, la plus ancienne du suivi comprise, retiennent celle où elle a été posée, cherchée sur
			// toutes les saisons lues.
			$kept = [];
			$readFirst = $year - $rotationLimit;

			foreach($cultures as $bedId => $seasonsRead) {

				$seasons = array_intersect_key($seasonsRead, array_flip($rotationSeasons));

				foreach($seasons as $season => $list) {

					foreach($list as $culture => $familiesOf) {

						if(isset($seasonsRead[$season - 1][$culture])) {

							$since = $season - 1;

							while(isset($seasonsRead[$since - 1][$culture])) {
								$since--;
							}

							$kept[] = [$bedId, $season, $culture, $since, $familiesOf];

						} else {
							$passages[$bedId][$season] = ($passages[$bedId][$season] ?? []) + $familiesOf;
						}

					}

				}

			}

			// Une pérenne déjà là à la plus ancienne saison lue a pu être posée avant : ses saisons sur la planche se
			// cherchent alors parmi toutes celles de sa culture
			$older = [];

			foreach($kept as [$bedId, , $culture, $since]) {
				if($since === $readFirst) {
					$older[$culture] = TRUE;
				}
			}

			if($older !== []) {

				$perennials = [];

				foreach(\series\Place::model()
					->select(['bed', 'season', 'series' => ['perennialFirst']])
					->join(\series\Series::model(), 'm1.series = m2.id')
					->where('m1.structure', $eSeries['structure'])
					->where('m2.perennialFirst', 'IN', array_keys($older))
					->where('m1.season', '<', $readFirst)
					->getCollection() as $ePlace) {
					$perennials[$ePlace['bed']['id']][$ePlace['series']['perennialFirst']['id']][$ePlace['season']] = TRUE;
				}

				foreach($kept as $key => [$bedId, , $culture, $since]) {

					if($since === $readFirst) {

						while(isset($perennials[$bedId][$culture][$since - 1])) {
							$since--;
						}

						$kept[$key][3] = $since;

					}

				}

			}

			foreach($kept as [$bedId, $season, , $since, $familiesOf]) {
				$inPlace[$bedId][$season][$since] = ($inPlace[$bedId][$season][$since] ?? []) + $familiesOf;
			}

		}

		$filterMode = $search->get('mode');

		foreach($cZone as ['cPlot' => $cPlot]) {

			foreach($cPlot as $ePlot) {

				$hasGreenhouse = ($ePlot['mode'] === Plot::GREENHOUSE);

				foreach($ePlot['cBed'] as $eBed) {

					// La surface libre n'a ni largeur, ni rotation, ni occupation à comparer : seul le mode de son jardin la concerne
					if($eBed['plotFill'] or $eBed['zoneFill']) {
						$eBed['test'] = [
							'hasGreenhouse' => $hasGreenhouse,
							'rotationLast' => NULL
						];
						continue;
					}

					$eBed['test'] = [
						'sameWidth' => ($eSeries['bedWidth'] === $eBed['width']),
						'hasGreenhouse' => $hasGreenhouse,
						'rotation' => self::getRotation($rotations[$eBed['id']] ?? NULL, isset($continued[$eBed['id']])),
						'rotationLast' => self::getFamilyLast($passages[$eBed['id']] ?? [], $inPlace[$eBed['id']] ?? [], $rotationSeasons),
						'free' => 0,
						'reason' => NULL,
						'rest' => NULL,
						'blockName' => NULL,
						'blockStopWeek' => NULL,
						'hide' => FALSE,
						'mismatch' => (
							in_array($filterMode, [Plot::GREENHOUSE, Plot::OPEN_FIELD]) and
							$filterMode !== $ePlot['mode']
						)
					];

					if(
						$eSeries['bedStartCalculated'] !== NULL and
						$eSeries['bedStopCalculated'] !== NULL
					) {

						$occupiedLength = 0;
						$blockStopPosition = NULL;
						$blockName = NULL;
						$perennialName = NULL;

						foreach($eBed['cPlace'] as $ePlace) {

							if(
								$ePlace['series']->empty() or
								$ePlace['series']->is($eSeries)
							) {
								continue;
							}

							if(
								$ePlace['series']['bedStartCalculated'] === NULL or
								$ePlace['series']['bedStopCalculated'] === NULL
							) {

								if($ePlace['series']['cycle'] === \series\Series::PERENNIAL) {

									$eBed['test']['free'] = NULL;
									$perennialName = $ePlace['series']['name'];

								}

								continue;

							}

							$placeStart = $ePlace['series']['bedStartCalculated'] + ($ePlace['series']['season'] - $eSeries['season']) * 100;
							$placeStop = $ePlace['series']['bedStopCalculated'] + ($ePlace['series']['season'] - $eSeries['season']) * 100;

							$free = min($placeStop - $eSeries['bedStartCalculated'], $eSeries['bedStopCalculated'] - $placeStart);

							if($free <= 2) {

								if($eBed['test']['free'] !== NULL) {
									$eBed['test']['free'] = max($eBed['test']['free'], max($free, 0));
								}

							} else {

								$eBed['test']['free'] = NULL;

								$occupiedLength += ($ePlace['length'] ?? $eBed['length']);

								if(
									$blockStopPosition === NULL or
									$placeStop > $blockStopPosition
								) {
									$blockStopPosition = $placeStop;
									$blockName = $ePlace['series']['name'];
								}

							}

						}

						if($perennialName !== NULL) {

							$eBed['test']['reason'] = 'perennial';
							$eBed['test']['blockName'] = $perennialName;

						} else if($eBed['test']['free'] === NULL) {

							$rest = max(0, ($eBed['length'] ?? 0) - $occupiedLength);

							if($rest > 0) {

								$eBed['test']['reason'] = 'rest';
								$eBed['test']['rest'] = $rest;

							} else if(
								$blockStopPosition !== NULL and
								$blockStopPosition < $eSeries['bedStopCalculated']
							) {

								$eBed['test']['reason'] = 'freeAfter';
								$eBed['test']['blockName'] = $blockName;
								$eBed['test']['blockStopWeek'] = (($blockStopPosition % 100) + 100) % 100;

							} else {
								$eBed['test']['reason'] = 'occupied';
							}

						} else if($eBed['test']['free'] > 0) {
							$eBed['test']['reason'] = 'almost';
						} else {
							$eBed['test']['reason'] = 'free';
						}

					}

				}

			}

		}

	}

	public static function create(Zone $e): void {

		Zone::model()->beginTransaction();

		Zone::model()->insert($e);

		// On crée le jardin inféodé à la parcelle
		PlotLib::createFromZone($e);

		Zone::model()->commit();

	}

	public static function updateShape(Zone $e): void {

		Zone::model()->beginTransaction();

		// L'ancien contour se lit sous verrou, première lecture de la transaction : un second mouvement simultané attend, et part du
		// contour que le premier a écrit, donc de jardins et de traits déjà déplacés une fois (PlotLib::update() fait de même)
		$coordinatesBefore = Zone::model()
			->select('coordinates')
			->whereId($e)
			->getForUpdate()['coordinates'];

		$motion = MapLib::getMotion($coordinatesBefore, $e['coordinates']);

		self::update($e, ['area', 'coordinates']);

		if($motion !== NULL) {
			PlotLib::moveByZone($e, $motion);
			DrawLib::moveByZone($e, $motion);
		}

		Zone::model()->commit();

	}

	public static function update(Zone $e, array $properties): void {

		$e['updatedAt'] = new \Sql('NOW()');
		$properties[] = 'updatedAt';

		Zone::model()->beginTransaction();

		Zone::model()
			->select($properties)
			->update($e);

		if(in_array('area', $properties)) {

			Plot::model()
				->whereZoneFill(TRUE)
				->whereZone($e)
				->update([
					'area' => $e['area']
				]);

			Bed::model()
				->whereZoneFill(TRUE)
				->whereZone($e)
				->update([
					'area' => $e['area']
				]);

		}

		if(in_array('seasonFirst', $properties)) {

			Plot::model()
				->whereZone($e)
				->whereZoneFill(TRUE)
				->update([
					'seasonFirst' => $e['seasonFirst']
				]);

			Bed::model()
				->whereZone($e)
				->whereZoneFill(TRUE)
				->update([
					'seasonFirst' => $e['seasonFirst']
				]);

			if($e['seasonFirst'] !== NULL) {

				Plot::model()
					->whereZone($e)
					->where('seasonFirst <'.$e['seasonFirst'])
					->update([
						'seasonFirst' => $e['seasonFirst']
					]);

				Bed::model()
					->whereZone($e)
					->where('seasonFirst <'.$e['seasonFirst'])
					->whereStatus(Bed::ACTIVE)
					->update([
						'seasonFirst' => $e['seasonFirst']
					]);

			}

		}

		if(in_array('seasonLast', $properties)) {

			Plot::model()
				->whereZone($e)
				->whereZoneFill(TRUE)
				->update([
					'seasonLast' => $e['seasonLast']
				]);

			Bed::model()
				->whereZone($e)
				->whereZoneFill(TRUE)
				->update([
					'seasonLast' => $e['seasonLast']
				]);

			if($e['seasonLast'] !== NULL) {

				Plot::model()
					->whereZone($e)
					->where('seasonLast IS NULL OR seasonLast > '.$e['seasonLast'])
					->update([
						'seasonLast' => $e['seasonLast']
					]);

				Bed::model()
					->whereZone($e)
					->where('seasonLast IS NULL OR seasonLast > '.$e['seasonLast'])
					->whereStatus(Bed::ACTIVE)
					->update([
						'seasonLast' => $e['seasonLast']
					]);

			}

		}

		Zone::model()->commit();

	}

	public static function delete(Zone $e): void {

		$e->expects(['id', 'structure']);

		if(\series\Place::model()
				->whereStructure($e['structure'])
				->whereZone($e)
				->exists()) {
			Zone::fail('deleteUsed');
			return;
		}

		Zone::model()->beginTransaction();

		DecorLib::deleteByZone($e);
		DrawLib::deleteByZone($e);
		\toolbox\GaugeLib::deactivateByZone($e);

		Plot::model()
			->whereZone($e)
			->delete();

		Bed::model()
			->whereZone($e)
			->delete();

		Zone::model()->delete($e);

		Zone::model()->commit();

	}

}
?>
