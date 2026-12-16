<?php
namespace sequence;

class Crop extends CropElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'plant' => ['name', 'fqn', 'vignette'],
			'cSlice' => SliceLib::delegateByCrop(),
		];

	}

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	public function format(string $property, array $options = []): ?string {

		switch($property) {

			case 'yieldExpected' :
				return \sequence\CropUi::getYield($this, 'yieldExpected', 'mainUnit', $options);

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

			if($this['distance'] !== Crop::SPACING) {
				$value = NULL;
			}

			return TRUE;

		};

		$l->property('plant')
			->replaceCheck(function(\plant\Plant $ePlant): bool {

				$this->expects(['structure']);

				return (
					$ePlant->empty() === FALSE and
					\plant\Plant::model()
						->select('structure')
						->get($ePlant) and
					$ePlant['structure']->is($this['structure'])
				);

			});

		$l->property('seedlingSeeds')
			->addAfterCast('seedling', function(?int &$seeds, \PropertyList $l): bool {

				if($l->isInvalid('seedling')) { // L'implantation génère déjà une erreur
					return TRUE;
				}

				$this->expects(['seedling']);

				if(in_array($this['seedling'], [Crop::SOWING, Crop::YOUNG_PLANT]) === FALSE) {
					$seeds = NULL;
				} else {
					$seeds = (int)$seeds;
				}

				return TRUE;

			});

		$l->property('density')
			->addAfterCast('distance', function(?float &$density, \PropertyList $l): bool {

				if($l->isInvalid('distance')) { // La distance génère déjà une erreur
					return TRUE;
				}

				$this->expects(['distance']);

				if($this['distance'] !== Crop::DENSITY) {
					$density = NULL;
				}

				return TRUE;

			});

		$l->property('rowSpacing')
			->addAfterCast('spacing', $spacing)
			->addAfterCast('use', function(?float &$rowSpacing): bool {

				switch($this['sequence']['use']) {

					case Sequence::BED :
						$this['rowSpacing'] = NULL;
						return TRUE;

					case Sequence::BLOCK :
						return Crop::model()->check('rowSpacing', $rowSpacing);

				}

			});

		$l->property('rows')
			->addAfterCast('spacing', $spacing)
			->addAfterCast('use', function(?int &$rows): bool {

				switch($this['sequence']['use']) {

					case Sequence::BED :
						return Crop::model()->check('rows', $rows);

					case Sequence::BLOCK :
						$this['rows'] = NULL;
						return TRUE;

				}

			});

		$l->property('plantSpacing')
			->addAfterCast('spacing', $spacing);

		$l->property('varieties')
			// varieties et actions ne sont pas des colonnes : aucun cast ne précède ces étapes, qui
			// reçoivent la valeur postée telle quelle, de n'importe quel type
			->addBeforeCast('type', fn(mixed $varieties): bool => SliceLib::isInput($varieties))
			->replaceCheck(function(mixed $varieties, \PropertyList $l, string $wrapper) {

				if($l->isBuilt('plant') === FALSE) {
					return TRUE;
				}

				$this['cSlice'] = SliceLib::prepare($this, $varieties, $wrapper);

				return TRUE;

			});

		$l->property('actions')
			->replaceSet(function(mixed $actions, \PropertyList $l, string $wrapper): bool {

				if($l->isInvalid('seedling')) { // L'implantation génère déjà une erreur
					return TRUE;
				}

				$this->expects(['seedling']);

				if($actions !== NULL and is_array($actions) === FALSE) {
					throw new \FailException('sequence\Crop::actions.check', wrapper: $wrapper);
				}

				// Une intervention sans semaine, ou d'une autre implantation, ne crée rien. Une semaine
				// ou une année qui n'en sont pas sont refusées, même là où elles ne seraient pas lues.
				foreach($actions ?? [] as $action) {

					$week = is_array($action) ? ($action['week'] ?? NULL) : NULL;
					$year = is_array($action) ? ($action['year'] ?? 0) : 0;

					if(
						($action !== NULL and is_array($action) === FALSE) or
						($week !== NULL and $week !== '' and (is_string($week) === FALSE or \Filter::check('week', $week) === FALSE)) or
						in_array($year, [-1, 0, 1, '-1', '0', '1'], TRUE) === FALSE
					) {
						throw new \FailException('sequence\Crop::actions.check', wrapper: $wrapper);
					}

				}

				$this['actions'] = [];

				$check = function($action) use($actions) {

					$year = (int)($actions[$action]['year'] ?? 0);
					$week = ($actions[$action]['week'] ?? NULL);

					if(
						\Filter::check('week', $week) and
						in_array($year, [-1, 0, 1])
					) {
						$this['actions'][$action] = [week_number($week), $year];
					}

				};

				switch($this['seedling']) {

					case Crop::SOWING :
						$check->call($this, ACTION_SEMIS_DIRECT);
						break;

					case Crop::YOUNG_PLANT :
						$check->call($this, ACTION_SEMIS_PEPINIERE);
						$check->call($this, ACTION_PLANTATION);
						break;

					case Crop::YOUNG_PLANT_BOUGHT :
						$check->call($this, ACTION_PLANTATION);
						break;

				}

				return TRUE;

			});

		// La récolte de la frise (Modifier l'itinéraire), une liste de semaines « 2026-W18 » lues sur la saison de référence
		// du formulaire (`season`). Ce n'est pas une colonne : CropLib::writeFlows() en tire l'intervention de récolte, de la
		// première à la dernière semaine. Une semaine hors de l'itinéraire est refusée, comme une étape d'implantation
		$l->property('harvestWeeksExpected')
			->replaceSet(function(mixed $weeks, \PropertyList $l, string $wrapper): bool {

				$this->expects([
					'season',
					'sequence' => ['cycle']
				]);

				if($weeks !== NULL and is_array($weeks) === FALSE) {
					throw new \FailException('sequence\Crop::harvestWeeksExpected.check', wrapper: $wrapper);
				}

				$harvest = [];

				foreach($weeks ?? [] as $week) {

					// Le champ des semaines vidé peut poster une semaine vide (FormUi::weeks())
					if($week === '') {
						continue;
					}

					$converted = Flow::fromSeasonWeek($this['season'], $week, $this['sequence']['cycle'] === Sequence::PERENNIAL);

					if($converted === NULL) {
						throw new \FailException('sequence\Crop::harvestWeeksExpected.check', wrapper: $wrapper);
					}

					$harvest[] = Flow::toSeasonWeek($this['season'], ...$converted);

				}

				$harvest = array_values(array_unique($harvest));
				sort($harvest);

				$this['harvestWeeksExpected'] = $harvest;

				return TRUE;

			});

	}

	public function build(array $properties, array $input, \PropertyList $l = new \PropertyList()): void {

		$this->expects([
			'sequence' => ['use']
		]);

		parent::build($properties, $input, $l);

	}

}
?>
