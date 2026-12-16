<?php
namespace structure;

class Role_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'general';
	public string $scopeUsage = 'team';

	public function __construct() {

		$this->list('roleList');

		// Un rôle s'écrit par qui administre la structure, jamais sous un jeton OAuth (`Role::canAdminister()`).
		$this->create('role', addValidate: ['canAdminister']);
		$this->read('role/{id}');
		$this->update('role/{id}', addValidate: ['canAdminister']);
		$this->delete('role/{id}', addValidate: ['canAdminister']);

		$this->element(
			'structure\Role',
			fn() => [
				'id', 'name', 'fqn',
				'visibility', 'admin',
				'planning', 'selling',
				'productionObserve', 'productionAnalyze',
				'commercialisationAnalyze', 'accounting', 'accountingAnalyze',
				'learning'
			]
		);

	}

	/**
	 * Les rôles que l'écran montre, comme RoleLib::getByStructure() : les rôles publics, admin compris,
	 * que memberList désigne. Un rôle privé (fantôme, référent d'AMAP) n'est ni listé ni lu par son id.
	 */
	public function getNewModel(\ApiData $data): RoleModel {

		return new \structure\RoleModel()
			->whereStructure($data->eStructure)
			->whereVisibility(Role::PUBLIC);

	}

	/**
	 * Le rôle porte la structure de la clé, à laquelle `getNewModel()` le borne déjà : les droits qui
	 * s'écrivent dépendent du type de la structure (`RoleLib::getRights()`), comme à l'écran.
	 */
	public function getById(\ApiData $data): Role {

		$e = parent::getById($data);
		$e['structure'] = $data->eStructure;

		return $e;

	}

	public function getNewElement(\ApiData $data): Role {

		return RoleLib::getCreateElement($data->eStructure);

	}

}
?>
