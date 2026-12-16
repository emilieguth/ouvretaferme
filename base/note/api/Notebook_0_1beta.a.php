<?php
namespace note;

/**
 * Les carnets de la structure de la clé, les onglets de la liste des notes (`page/notebook.p.php`,
 * `NotebookLib::getByStructure()`). Un carnet se crée en dernier ; son ordre ne se change qu'à l'écran.
 * Supprimer un carnet range ses notes dans « Non classé », que la note désigne par un `notebook` nul.
 */
class Notebook_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'general';
	public string $scopeUsage = 'notes';

	public function __construct() {

		$this->list('notebookList');

		$this->create('notebook');
		$this->read('notebook/{id}');
		$this->update('notebook/{id}');
		$this->delete('notebook/{id}');

		$this->element(
			'note\Notebook',
			fn() => [
				'id', 'name', 'position'
			]
		);

	}

	/**
	 * Fermée avec les notes (`Note_0_1betaApi::load()`). Hors lecture, `ModuleApi` juge le droit de chaque geste sur
	 * le carnet, `Notebook::canWrite()` comme à l'écran : qui gère la structure.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		Note_0_1betaApi::validateOpen($data);

		parent::load($data, $routeInfo);

	}

	public function getNewModel(\ApiData $data): NotebookModel {

		return new NotebookModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): Notebook {

		return new Notebook([
			'structure' => $data->eStructure
		]);

	}

}
?>
