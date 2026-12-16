<?php
namespace series;

class Cultivation_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'production';
	public string $scopeUsage = 'crops';

	public function __construct() {

		$this->list(
			'seriesCultivationList',
			[
				'?season' => Cultivation::getValidator('season'),
				'?series' => Cultivation::getValidator('series'),
			]
		);

		$this->create('seriesCultivation', function(\ApiData $data, array $properties) {

			$eSeries = $data->e['series'];

			$l = new \PropertyList('create', 'api');

			$data->e->build($properties, $this->convertProperties($data, $properties, $l), $l);

			if($data->e['series']->is($eSeries)) {
				$data->e['series'] = $eSeries;
			}

		});
		$this->read('seriesCultivation/{id}');
		$this->update('seriesCultivation/{id}');
		$this->delete('seriesCultivation/{id}');

		$this->element(
			'series\Cultivation',
			fn() => [
				'id',
				'series', 'season', 'plant',
				'distance', 'rows', 'rowSpacing', 'plantSpacing', 'density',
				'varietiesUnit', 'varietiesTool',
				'area', 'areaPermanent', 'length', 'lengthPermanent',
				'seedling', 'seedlingSeeds',
				'harvestedByUnit', 'mainUnit', 'unitWeight', 'bunchWeight', 'yieldExpected',
				'harvestMonths', 'harvestWeeks',
				'harvestPeriodExpected', 'harvestMonthsExpected', 'harvestWeeksExpected',
				'varieties'
			],
			[
				// La correlation sert les deux sens, l'élément en sortie et la valeur brute du corps en
				// entrée. La répartition se poste dans la forme où elle se lit, une part par variété dans
				// l'unité de `varietiesUnit`, que SliceLib::getInputFromList() ramène à celle du formulaire.
				'varieties' => fn(\ApiData $data, mixed $value, string $direction) => match($direction) {
					'out' => $data->exportCollection($value['cSlice']),
					'in' => self::getVarietiesInput($value, $data->body)
				}
			]
		);

	}

	/**
	 * Une unité ou un plateau invalides sont refusés par la construction de `varietiesUnit` et de
	 * `varietiesTool` : ils ne servent ici qu'à ranger les parts, et le pourcentage tient lieu d'unité
	 * le temps de ce refus. Une valeur qui n'est pas une liste passe telle quelle : SliceLib::isInput()
	 * la refuse, sauf la forme du formulaire, que SliceLib::prepare() lit.
	 */
	public static function getVarietiesInput(mixed $varieties, array $body): mixed {

		if(is_array($varieties) === FALSE or array_is_list($varieties) === FALSE) {
			return $varieties;
		}

		$unit = $body['varietiesUnit'] ?? NULL;

		if(in_array($unit, Cultivation::model()->getPropertyEnum('varietiesUnit'), TRUE) === FALSE) {
			$unit = Cultivation::PERCENT;
		}

		$tray = $body['varietiesTool'] ?? NULL;

		return \sequence\SliceLib::getInputFromList($varieties, $unit, is_int($tray) ? $tray : NULL);

	}

	/**
	 * Une culture se construit dans sa série (Cultivation::build()), que la page charge avant de
	 * construire (cultivation.p.php, getCreateElement()). Le corps la désigne par `series`, que la
	 * construction vérifie ensuite ouverte et de la structure : elle la remplace alors par sa seule
	 * référence, et la création remet la série chargée, que CultivationLib::create() lit.
	 *
	 * Sans série chargée, la construction ne peut pas commencer : une série absente, ou que la structure
	 * ne porte pas, est refusée ici sous les clés que la construction emploie pour une propriété absente
	 * et pour une valeur refusée. Une série inconnue n'est pas une série clôturée, et ne reçoit pas
	 * `series.open`.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		parent::load($data, $routeInfo);

		if($routeInfo['requestRoute'] !== 'seriesCultivation') {
			return;
		}

		$fw = new \FailWatch();

		if(array_key_exists('series', $data->body) === FALSE) {
			Cultivation::fail('series.missing');
		} else {

			$eSeries = new SeriesModel()
				->select(Series::getSelection())
				->whereStructure($data->eStructure)
				->whereId($data->body['series'])
				->get();

			if($eSeries->empty()) {
				Cultivation::fail('series.check');
			} else {
				$data->e['series'] = $eSeries;
			}

		}

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

	}

	public function getList(\ApiData $data): CultivationModel {

		return $this->getNewModel($data)
			->whereSeason(fn() => $data->get('season'), if: $data->exists('season'))
			->whereSeries(fn() => $data->get('series'), if: $data->exists('series'));

	}

	public function getNewModel(\ApiData $data): CultivationModel {

		return new \series\CultivationModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): Cultivation {

		return new \series\Cultivation([
			'structure' => $data->eStructure
		]);

	}

	public function getStandalonePropertiesUpdate(\ApiData $data): array {

		return [
			'group' => [
				['harvestPeriodExpected', 'harvestMonthsExpected', 'harvestWeeksExpected'],
				['distance', 'density', 'rows', 'plantSpacing', 'rowSpacing'],
				['plant', 'varietiesUnit', 'varietiesTool', 'varieties'],
			]
		] + parent::getStandalonePropertiesUpdate($data);

	}

}
?>
