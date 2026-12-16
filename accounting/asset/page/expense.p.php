<?php
new \asset\ExpensePage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

})
	->getCreateElement(function($data) {

		return new \asset\Expense([
			'asset' => \asset\AssetLib::getById(REQUEST('asset'))->validate(),
		]);

	})
	->create()
	->create(function($data) {

		$excludedOperationIds = array_filter(array_map(intval(...), explode(',', POST('excludedOperations'))));

		$data->cOperation = \asset\ExpenseLib::getOperationsForQuery($data->e['asset'], POST('query'), $excludedOperationIds);

		throw new ViewAction($data, ':query');

	}, method: 'post', page: 'query')
	/**
	 * Le panneau poste une liste de lignes et un montant par ligne : les frais se construisent tous, puis
	 * s'écrivent tous ou aucun, pour qu'un plafond dépassé sur une ligne ne laisse pas les autres imputées.
	 */
	->create(function($data) {

		$fw = new FailWatch();

		$cExpense = \asset\ExpenseLib::buildCollection($data->e['asset'], POST('operation', 'array'), POST('amount', 'array'));

		$fw->validate();

		\asset\ExpenseLib::createCollection($cExpense);

		$fw->validate();

		\securing\LogLib::createByValues(
			\securing\LogSetting::ASSET_UPDATE,
			['asset' => $data->e['asset']]
		);

		// Le panneau s'ouvre depuis la fiche, qui revient sur l'onglet où se lit ce qu'on vient d'imputer
		throw new RedirectAction(\structure\StructureUi::urlConnected('/immobilisation/'.$data->e['asset']['id']).'&tab='.\asset\AssetUi::TAB_EXPENSE.'&success=asset\\'.(($cExpense->count() > 1) ? 'Expense::createdSeveral' : 'Expense::created'));

	}, method: 'post', page: 'doCreateCollection')
	->quick(['amount'], action: function($data) {

		\securing\LogLib::createByValues(
			\securing\LogSetting::ASSET_UPDATE,
			['asset' => $data->e['asset']]
		);

		throw new ReloadAction('asset', 'Expense::updated');

	})
	->doDelete(function($data) {

		\securing\LogLib::createByValues(
			\securing\LogSetting::ASSET_UPDATE,
			['asset' => $data->e['asset']]
		);

		throw new ReloadAction('asset', 'Expense::deleted');

	});
