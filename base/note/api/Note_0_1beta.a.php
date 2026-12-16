<?php
namespace note;

/**
 * Les notes de la structure de la clé, celles que la liste des notes montre à un administrateur
 * (`page/note.p.php`, `NoteLib::getByStructure()`) : toutes, celles réservées aux administrateurs
 * comprises. La clé agit comme un administrateur, donc chaque note qu'elle écrit est signée du compte
 * d'API et non d'une personne.
 *
 * `content` se poste en HTML, que l'éditeur nettoie comme le texte saisi à l'écran
 * (`Note::properties()`), et se lit dans la forme où il est enregistré.
 *
 * Les rattachements se lisent dans `targets`, une valeur `<type>:<id>` par objet, la forme que l'omnibox
 * de l'écran poste, et se remplacent tous ensemble par `note/{id}/targets`, comme le panneau de l'écran. Ils
 * ne se postent pas avec la note (`NoteLib::getPropertiesCreate()`). L'épingle se pose de même par
 * `note/{id}/pinned`, sans changer la date de modification sur laquelle la liste se trie.
 */
class Note_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'general';
	public string $scopeUsage = 'notes';

	public function __construct() {

		$this->list(
			'noteList',
			[
				'?notebook' => new \FilterValidator('serial'),
				'?pinned' => new \FilterValidator('bool')
			]
		);

		$this->create('note');
		$this->read('note/{id}');
		$this->update('note/{id}');
		$this->delete('note/{id}');

		$this->requestPut('note/{id}/targets', [
			'targets' => new \ArrayValidator(new \FilterValidator('text8'))
		], function(\ApiData $data) {

			$this->updateProperty($data, 'cTarget', $data->get('targets'));

		});

		$this->requestPut('note/{id}/pinned', [
			'pinned' => new \FilterValidator('bool')
		], function(\ApiData $data) {

			$this->updateProperty($data, 'pinned', $data->get('pinned'));

		});

		$this->element(
			'note\Note',
			fn() => [
				'id', 'notebook', 'title', 'content', 'readers', 'pinned', 'targets', 'updatedAt'
			],
			[
				'targets' => fn(\ApiData $data, Note $e) => $e['cTarget']->makeArray(fn(Target $eTarget) => $eTarget->getValue())
			]
		);

	}

	/**
	 * Notes fermées, la ressource l'est en lecture comme en écriture (`NoteLib::isOpen()`), comme les écrans
	 * que `NoteLib::load()` garde. Le refus vient avant le chargement de l'élément, pour qu'un 404 ne dise pas
	 * quel identifiant existe.
	 *
	 * Hors lecture, `ModuleApi` juge le droit de chaque geste sur la note, `Note::canWrite()` comme à l'écran : qui
	 * gère la structure, quels que soient son auteur et ses lecteurs.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		self::validateOpen($data);

		parent::load($data, $routeInfo);

	}

	public static function validateOpen(\ApiData $data): void {

		if(NoteLib::isOpen($data->eStructure) === FALSE) {
			$fw = new \FailWatch();
			Note::fail('closed');
			throw new \ResourceApiException($fw);
		}

	}

	public function getList(\ApiData $data): NoteModel {

		return $this->getNewModel($data)
			->whereNotebook(fn() => $data->get('notebook'), if: $data->exists('notebook'))
			->wherePinned(fn() => $data->get('pinned'), if: $data->exists('pinned'));

	}

	/**
	 * Les rattachements sortent comme les badges de l'écran (`TargetLib::putByNotes()`) : rangés, et sans
	 * ceux dont l'objet a disparu. Rendus, ceux-là feraient refuser par `Note::cTarget.cast` la liste relue
	 * puis renvoyée, que l'écran enregistre en les retirant.
	 */
	public function getById(\ApiData $data): Note {

		$eNote = parent::getById($data);

		TargetLib::putByNotes($data->eStructure, new \Collection([$eNote]));

		return $eNote;

	}

	public function afterList(\ApiData $data, \Collection $cNote): void {
		TargetLib::putByNotes($data->eStructure, $cNote);
	}

	public function getNewModel(\ApiData $data): NoteModel {

		return new NoteModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): Note {

		return new Note([
			'structure' => $data->eStructure,
			'cTarget' => new \Collection()
		]);

	}

	/**
	 * Une propriété que l'écran écrit seule (`doUpdateTargets`, `doUpdatePinned`), construite et écrite comme
	 * `ModuleApi::update()` le fait pour la note.
	 */
	private function updateProperty(\ApiData $data, string $property, mixed $value): void {

		if($data->e->acceptUpdate() === FALSE) {
			throw new \ApiException('Can not update', 'accept_update', 412, []);
		}

		$fw = new \FailWatch();

		$data->e->build([$property], [$property => $value], new \PropertyList('update', 'api'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

		NoteLib::update($data->e, [$property]);

		$data->pushObject(NULL, $this->getById($data));

	}

}
?>
