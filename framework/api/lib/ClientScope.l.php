<?php
namespace api;

class ClientScopeLib extends ClientScopeCrud {

	public static function getScopesByClient(Client $eClient): \Collection {

		return ClientScope::model()
			->select(['scope' => Scope::getSelection()])
			->whereClient($eClient)
			->getCollection()
			->getColumnCollection('scope');

	}

	/**
	 * Aligne les lignes du client sur `$eClient['cScope']`. Le jeton déjà émis garde ses scopes : un scope
	 * retiré n'est refusé qu'à son renouvellement (`ScopeRepositoryLib::finalizeScopes()`), un scope ajouté
	 * attend un nouveau consentement.
	 */
	public static function synchronizeByClient(Client $eClient): void {

		$eClient->expects(['id', 'cScope']);

		$cClientScope = ClientScope::model()
			->select(['id', 'scope'])
			->whereClient($eClient)
			->getCollection();

		$scopeIds = $eClient['cScope']->getIds();
		$scopeIdsExisting = $cClientScope->getColumnCollection('scope')->getIds();

		foreach($cClientScope as $eClientScope) {
			if(in_array($eClientScope['scope']['id'], $scopeIds) === FALSE) {
				self::delete($eClientScope);
			}
		}

		foreach($eClient['cScope'] as $eScope) {
			if(in_array($eScope['id'], $scopeIdsExisting) === FALSE) {
				self::create(new ClientScope([
					'client' => $eClient,
					'scope' => $eScope,
				]));
			}
		}

	}

	public static function delegateByClient(): ClientScopeModel {

		return ClientScope::model()
			->select(['scope' => Scope::getSelection()])
			->delegateCollection('client', callback: fn(\Collection $cClientScope) => $cClientScope->getColumnCollection('scope'));

	}

}
?>
