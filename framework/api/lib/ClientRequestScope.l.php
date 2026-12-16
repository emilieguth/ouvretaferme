<?php
namespace api;

class ClientRequestScopeLib extends ClientRequestScopeCrud {

	/**
	 * Les droits demandés, avec leur raison, en sous-sélection de la lecture d'une demande.
	 */
	public static function delegateByRequest(): ClientRequestScopeModel {

		return new ClientRequestScopeModel()
			->select(['id', 'reason', 'scope' => ['name']])
			->sort(['id' => SORT_ASC])
			->delegateCollection('request');

	}

}
?>
