<?php
namespace sequence;

/**
 * Une espèce dans un itinéraire technique, avec sa conduite : écartements ou densité, mode de
 * semis, rendement attendu, et la répartition des variétés qu'on y met. C'est le modèle dont
 * series\Cultivation est l'exemplaire daté, et les deux portent les mêmes colonnes de conduite.
 *
 * L'itinéraire ne se change pas : une culture naît dans le sien, et une même espèce n'y figure
 * qu'une fois (UNIQUE sur sequence, plant). Déplacer une espèce d'un itinéraire à l'autre reviendrait
 * à la recréer, ce que l'appelant fait en deux appels s'il le veut.
 *
 * La répartition des variétés se poste sous `varieties` dans la forme où elle se lit, une part par
 * variété (`variety`, `partPercent`), et SliceLib::getInputFromList() la ramène aux listes
 * parallèles du formulaire, que SliceLib::prepare() lit. Une part sans variété vaut la variété
 * inconnue du référentiel partagé.
 */
class Crop_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'production';
	public string $scopeUsage = 'sequence';

	public function __construct() {

		$this->list(
			'sequenceCropList',
			[
				'?sequence' => Crop::getValidator('sequence'),
				'?plant' => Crop::getValidator('plant')
			]
		);

		/**
		 * L'itinéraire se désigne par 'sequence' dans le corps et se charge avant la construction :
		 * CropLib::create() l'attend sur l'élément pour y rattacher la culture et recompter les espèces
		 * de l'itinéraire.
		 */
		$this->create('sequenceCrop');
		$this->read('sequenceCrop/{id}');
		$this->update('sequenceCrop/{id}');
		$this->delete('sequenceCrop/{id}');

		$this->listBy('sequenceCrop/{id}/flowsList', fn(\ApiData $data) => new FlowModel()
			->whereStructure($data->eStructure)
			->whereCrop($data->e));

		$this->element(
			'sequence\Crop',
			fn() => [
				'id',
				'sequence', 'plant',
				'startWeek', 'startAction',
				'distance', 'rows', 'rowSpacing', 'plantSpacing', 'density',
				'mainUnit', 'seedling', 'seedlingSeeds', 'yieldExpected',
				'varieties'
			],
			[
				// La correlation sert les deux sens : en sortie le second argument est l'élément, en
				// entrée la valeur brute du corps. Une closure qui ne typerait que l'élément ferait
				// une erreur fatale dès qu'un POST porte la propriété, `varieties` étant écrivable.
				'varieties' => fn(\ApiData $data, mixed $value, string $direction) => match($direction) {
					'out' => $data->exportCollection($value['cSlice']),
					'in' => (is_array($value) and array_is_list($value)) ? SliceLib::getInputFromList($value, \series\Cultivation::PERCENT) : $value
				}
			]
		);

	}

	public function load(\ApiData $data, array $routeInfo): void {

		parent::load($data, $routeInfo);

		if($routeInfo['requestRoute'] !== 'sequenceCrop') {
			return;
		}

		if(array_key_exists('sequence', $data->body) === FALSE) {
			throw new \ApiException('Missing sequence', 'missing_sequence', 400);
		}

		$eSequence = new SequenceModel()
			->select(Sequence::getSelection())
			->whereStructure($data->eStructure)
			->whereId($data->body['sequence'])
			->get();

		if($eSequence->empty()) {
			throw new \ApiException('Unknown sequence', 'unknown_sequence', 404);
		}

		$data->e['sequence'] = $eSequence;

	}

	/**
	 * La culture se relit avec les colonnes de son itinéraire, comme la page la charge
	 * (crop.p.php, applyElement()) : sa construction lit l'utilisation du sol de l'itinéraire, et
	 * CropLib::update() en recalcule les écartements.
	 */
	public function getSelection(\ModuleModel $m): array {

		$selection = Crop::getSelection();
		$selection['sequence'] = SequenceElement::getSelection();

		return $selection;

	}

	/**
	 * CropLib::update() ne recalcule les écartements que sur les cinq champs qui les disent, et la
	 * répartition des variétés ne se construit qu'avec l'espèce qu'elle répartit (Crop::properties()).
	 */
	public function getStandalonePropertiesUpdate(\ApiData $data): array {

		return [
			'group' => [
				['distance', 'density', 'rows', 'plantSpacing', 'rowSpacing'],
				['plant', 'varieties'],
			]
		] + parent::getStandalonePropertiesUpdate($data);

	}

	public function getList(\ApiData $data): CropModel {

		return $this->getNewModel($data)
			->whereSequence(fn() => $data->get('sequence'), if: $data->exists('sequence'))
			->wherePlant(fn() => $data->get('plant'), if: $data->exists('plant'));

	}

	public function getNewModel(\ApiData $data): CropModel {

		return new CropModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): Crop {

		return new Crop([
			'structure' => $data->eStructure,
			'cSlice' => new \Collection()
		]);

	}

}
?>
