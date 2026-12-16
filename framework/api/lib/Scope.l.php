<?php
namespace api;

class ScopeLib extends ScopeCrud {

	/**
	 * Dans l'ordre de `ApiSetting::getNamesGrouped()`, celui des cases et de l'aide de l'écran d'admin.
	 */
	public static function getAll(): \Collection {

		$positions = array_flip(array_merge(...array_values(ApiSetting::getNamesGrouped())));

		return Scope::model()
			->select(Scope::getSelection())
			->getCollection()
			->sort(fn(Scope $eScope1, Scope $eScope2) => $positions[$eScope1['name']] <=> $positions[$eScope2['name']]);

	}

	/**
	 * Les cases de l'écran d'admin, que `Client::cScope.renamed` borne de même à l'enregistrement.
	 */
	public static function getAllForClient(Client $eClient): \Collection {

		$cScopeCarried = $eClient['cScope'];

		return self::getAll()->find(fn(Scope $eScope) => self::isOfferedToClient($eScope, $cScopeCarried));

	}

	/**
	 * Un ancien nom (`ApiSetting::SCOPE_NAMES_RENAMED`) ne reste offert qu'au client qui le porte, pour qu'on
	 * puisse le lui retirer, et ne s'offre plus à un autre.
	 */
	public static function isOfferedToClient(Scope $eScope, \Collection $cScopeCarried): bool {

		return (
			array_key_exists($eScope['name'], ApiSetting::SCOPE_NAMES_RENAMED) === FALSE or
			in_array($eScope['name'], $cScopeCarried->getColumn('name'), TRUE)
		);

	}

	/**
	 * Le contrôle des routes porte sur le scope exact : un accès en écriture ne donne les routes en lecture
	 * que si son `:read` est dans la liste. Les noms peuvent venir d'un formulaire tels que postés.
	 */
	public static function getNamesWithRead(array $names): array {

		foreach($names as $name) {
			if(is_string($name) and str_ends_with($name, ':write')) {
				$names[] = substr($name, 0, -strlen(':write')).':read';
			}
		}

		return array_values(array_unique($names));

	}

	public static function getByNames(array $names): \Collection {

		return Scope::model()
			->select(Scope::getSelection())
			->whereName('IN', $names)
			->sort(['name' => SORT_ASC])
			->getCollection();

	}

}
?>
