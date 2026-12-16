<?php
// Le déplacement vers un sous-compte de l'activité annexe, et son annulation (\account\AncillaryMoveLib).
// La porte de l'activité annexe est vérifiée par acceptMoveAncillary() et acceptCancel() : fermée, aucune route ne répond.
new \account\AccountPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canManageAccounting');

})
	->applyElement(function($data, \account\Account $e) {

		$e['eStructure'] = $data->eStructure;

	})
	->read('move', function($data) {

		$data->movable = \account\AncillaryMoveLib::getMovable($data->e);

		if(\account\AncillaryMoveLib::isMovable($data->movable) === FALSE) {
			throw new RedirectAction(\structure\StructureUi::urlConnected('/account/').'&financialYear='.$data->e['financialYear']['id']);
		}

		$data->movable['nOperationLocked'] = $data->movable['cOperation']->count() - $data->movable['nOperationMovable'];
		$data->movable['nCashLocked'] = $data->movable['cCash']->count() - $data->movable['nCashMovable'];
		$data->movable['nProductLocked'] = $data->movable['cProduct']->count() - $data->movable['nProductMovable'];
		$data->movable['amountOperation'] = \account\AncillaryMoveLib::sumOperations($data->movable['cOperationMovable'], $data->e['class']);
		$data->movable['amountCash'] = \account\AncillaryMoveLib::sumCashes($data->movable['cCashMovable']);
		$data->movable['operationGroups'] = \account\AncillaryMoveLib::groupOperationsByMonth($data->movable['cOperation'], $data->e['class']);
		$data->movable['cashGroups'] = \account\AncillaryMoveLib::groupCashesByFinancialYear($data->movable['cCash'], $data->movable['cFinancialYear']);

		// La pesée nomme les exercices de ce qui part, pas tous ceux où le sous-compte existe
		$operationFinancialYearIds = $data->movable['cOperationMovable']->getColumnCollection('financialYear')->getIds();
		$cashFinancialYearIds = array_keys(array_filter($data->movable['cashGroups'], fn($group) => $group['nMovable'] > 0));

		$data->movable['cFinancialYearOperation'] = $data->movable['cFinancialYear']->find(fn($eFinancialYear) => in_array($eFinancialYear['id'], $operationFinancialYearIds));
		$data->movable['cFinancialYearCash'] = $data->movable['cFinancialYear']->find(fn($eFinancialYear) => in_array($eFinancialYear['id'], $cashFinancialYearIds));

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptMoveAncillary'])
	->write('doMove', function($data) {

		$fw = new FailWatch();

		\account\AncillaryMoveLib::move(
			$data->e,
			POST('operations', 'array', []),
			POST('cashes', 'array', []),
			POST('products', 'array', [])
		);

		$fw->validate();

		throw new RedirectAction(\structure\StructureUi::urlConnected('/account/').'&financialYear='.$data->e['financialYear']['id'].'&success=account\\AncillaryMove::moved');

	}, validate: ['canWrite', 'acceptMoveAncillary']);

new \account\AncillaryMovePage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canManageAccounting');

})
	->read('cancel', function($data) {

		$data->cancellable = \account\AncillaryMoveLib::getCancellable($data->e);

		$data->cancellable['amountOperation'] = \account\AncillaryMoveLib::sumOperations($data->cancellable['cOperation'], $data->e['parentClass']);
		$data->cancellable['nCashStaying'] = count($data->e['cashes']) - $data->cancellable['cCash']->count();
		$data->cancellable['nProductRefused'] = $data->cancellable['gaps'][\account\AncillaryMoveLib::GAP_REFUSED];
		$data->cancellable['nOperationDeleted'] = count($data->e['operations']) - $data->cancellable['cOperation']->count() - $data->cancellable['cOperationStaying']->count();

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptCancel'])
	->write('doCancel', function($data) {

		$fw = new FailWatch();

		\account\AncillaryMoveLib::cancel($data->e);

		$fw->validate();

		throw new RedirectAction(\structure\StructureUi::urlConnected('/account/').'&financialYear='.$data->e['account']['financialYear']['id'].'&success=account\\AncillaryMove::cancelled');

	}, validate: ['canWrite', 'acceptCancel']);
?>
