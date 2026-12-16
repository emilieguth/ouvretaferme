<?php
namespace hr;

class Teammate_0_1betaApi extends \ModuleApi {

	// L'équipe se gère depuis l'écran d'équipe, au même titre que les présences, les membres et les rôles.
	public string $scopeName = 'general';
	public string $scopeUsage = 'hr';

	public function __construct() {

		$this->list(
			'teammateList',
			[
				'?user' => Teammate::getValidator('user')
			]
		);

		$this->create('teammate');
		$this->read('teammate/{id}');

		$this->element(
			'hr\Teammate',
			fn() => [
				'id', 'user'
			]
		);

	}

	/**
	 * L'écran d'équipe ne s'ouvre qu'à qui gère la structure (`Teammate::canRead()`), en lecture comme à la création.
	 * `ModuleApi` juge la création sur l'élément (`Teammate::canWrite()`), pas la lecture : sans ce refus, un membre
	 * qui n'a que le scope `general.hr` lirait le planning que l'écran lui ferme.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		if($routeInfo['requestMethod'] === 'GET') {
			$data->validateManage();
		}

		parent::load($data, $routeInfo);

	}

	public function getList(\ApiData $data): TeammateModel {

		return $this->getNewModel($data)
			->whereUser(fn() => $data->get('user'), if: $data->exists('user'));

	}

	public function getNewModel(\ApiData $data): TeammateModel {

		return new \hr\TeammateModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): Teammate {

		return new \hr\Teammate([
			'structure' => $data->eStructure
		]);

	}

}
?>
