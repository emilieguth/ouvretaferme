<?php
namespace hr;

class Absence_0_1betaApi extends \ModuleApi {

	// Cf. hr\Presence : même écran, même audience.
	public string $scopeName = 'general';
	public string $scopeUsage = 'hr';

	public function __construct() {

		$this->list(
			'absenceList',
			[
				'?user' => Absence::getValidator('user')
			]
		);

		// Une création de l'API est une absence validée pour la personne que le corps nomme : le geste de validation,
		// que l'écran réserve à qui gère (`Absence::canValidate()`, absence.p.php). `canCreate()` ouvre aussi la
		// demande qu'une personne au planning fait pour elle-même, qui reste à l'écran.
		$this->create('absence', validate: ['canValidate']);
		$this->read('absence/{id}');
		$this->update('absence/{id}');
		$this->delete('absence/{id}');

		$this->element(
			'hr\Absence',
			fn() => [
				'id', 'user', 'type', 'unit', 'status', 'from', 'to', 'duration', 'createdAt'
			]
		);

	}

	/**
	 * RH éteinte, la ressource est fermée en lecture comme en écriture. Le refus vient avant le chargement de
	 * l'élément, pour qu'un 404 ne dise pas quel identifiant existe.
	 *
	 * Hors lecture, `ModuleApi` juge le droit de chaque geste sur l'absence. Une modification ou un retrait suit
	 * `Absence::canUpdate()` et `canDelete()`, qui retombent sur `canWrite()` : qui gère, ou sa propre demande tant
	 * qu'elle attend.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		if($data->eStructure->acceptHr() === FALSE) {
			$fw = new \FailWatch();
			Absence::fail('hrClosed');
			throw new \ResourceApiException($fw);
		}

		parent::load($data, $routeInfo);

	}

	public function getList(\ApiData $data): AbsenceModel {

		return $this->getNewModel($data)
			->whereUser(fn() => $data->get('user'), if: $data->exists('user'));

	}

	public function getNewModel(\ApiData $data): AbsenceModel {

		return new \hr\AbsenceModel()
			->whereStructure($data->eStructure);

	}

	/**
	 * Une clé d'API saisit comme le gérant : l'absence est validée d'emblée, et à la journée, la seule unité que
	 * l'API sait créer (`AbsenceLib::getPropertiesCreate()`). La durée se poste, en jours.
	 */
	public function getNewElement(\ApiData $data): Absence {

		return new \hr\Absence([
			'structure' => $data->eStructure,
			'unit' => Absence::DAY,
			'status' => Absence::VALIDATED
		]);

	}

}
?>
