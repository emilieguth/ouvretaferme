<?php
// La participation s'écrit sous la structure du producteur qui la porte
new \shop\SharePage(fn($data) => \structure\StructureLib::connectByIds(\shop\Share::model(), [INPUT('id')]))
	->getElement(function($data) {

		$data->eStructure = \structure\Structure::getConnected();

		return \shop\ShareLib::getById(INPUT('id'))->validateProperty('structure', $data->eStructure);

	})
	->update(function($data) {
		
		$data->e['cPaymentMethod'] = \payment\MethodLib::getDefaultForShop($data->e['structure']);

		throw new \ViewAction($data);

	})
	->quick(['label'])
	->doUpdate(fn() => throw new ReloadAction('shop', 'Share::updated'))
	->doDelete(fn($data) => $data->e->isSelf() ?
		throw new RedirectAction(\structure\StructureUi::urlSellingShop($data->e['structure']).'?success=shop\\Share::deletedSelf') :
		throw new ReloadAction('shop', 'Share::deleted'));
?>