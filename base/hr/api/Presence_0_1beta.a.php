<?php
namespace hr;

class Presence_0_1betaApi extends \ModuleApi {

	// Les présences se gèrent depuis l'écran d'équipe, au même titre que les membres et les rôles.
	public string $scopeName = 'general';
	public string $scopeUsage = 'hr';

	public function __construct() {

		$this->list(
			'presenceList',
			[
				'?user' => Presence::getValidator('user')
			]
		);

		$this->create('presence');
		$this->read('presence/{id}');
		$this->update('presence/{id}');
		// Pas `delete()` : la dernière période emporterait la personne hors de l'équipe (décidé le 2026-11-05). Sortir du
		// planning est un geste de l'écran, et la route `teammate` n'expose pas de suppression.
		$this->requestDelete('presence/{id}', [], function(\ApiData $data) {

			if($data->e->acceptDelete() === FALSE) {
				throw new \ApiException('Can not delete', 'accept_delete', 412, []);
			}

			$fw = new \FailWatch();

			if(PresenceLib::deleteUnlessLast($data->e) === FALSE) {
				throw new \ApiException('The last presence of a teammate can only be deleted from the web interface', 'last_presence_not_deletable', 412);
			}

			if($fw->has('Presence::deleteHrClosed')) {
				throw new \ApiException('A presence with a contract or absences can not be deleted while HR is closed', 'hr_closed', 412);
			}

			// `PresenceLib::deleteKeepingTeam()` raccourcit par build() les absences que la période emporte, et n'efface rien
			// si l'une d'elles est refusée.
			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

		});

		$this->element(
			'hr\Presence',
			fn() => [
				'id', 'user', 'from', 'to'
			]
		);

	}

	/**
	 * Les présences ne s'ouvrent qu'à qui gère la structure (`Presence::canRead()`), en lecture comme en écriture.
	 * `ModuleApi` juge l'écriture sur l'élément (`Presence::canWrite()`), pas la lecture : sans ce refus, un membre
	 * qui n'a que le scope `general.hr` lirait le planning de toute l'équipe.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		if($routeInfo['requestMethod'] === 'GET') {
			$data->validateManage();
		}

		parent::load($data, $routeInfo);

	}

	public function getList(\ApiData $data): PresenceModel {

		return $this->getNewModel($data)
			->whereUser(fn() => $data->get('user'), if: $data->exists('user'));

	}

	public function getNewModel(\ApiData $data): PresenceModel {

		return new \hr\PresenceModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): Presence {

		return new \hr\Presence([
			'structure' => $data->eStructure
		]);

	}

}
?>
