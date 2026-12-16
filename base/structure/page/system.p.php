<?php
// Venue de la communauté avec un jeton (`SystemUi::ORIGINS`), la ferme y retourne une fois enregistrée ; sans jeton, ou
// avec un autre, l'écran se recharge sur lui-même.
$back = function($data): void {

	$url = \structure\SystemUi::urlOrigin($data->e, POST('origin', \structure\SystemUi::ORIGINS));

	if($url !== NULL) {
		throw new RedirectAction($url);
	}

};

new \structure\SystemPage(fn($data) => \structure\StructureLib::connectByIds(\structure\System::model(), [INPUT('id')]))
	->update(function($data) {

		$data->e['structure'] = \structure\StructureLib::getById($data->e['structure']);
		$data->origin = GET('origin', \structure\SystemUi::ORIGINS);

		throw new ViewAction($data);

	}, page: 'updatePlace')
	->doUpdateProperties('doUpdatePlace', ['place', 'placeLngLat', 'altitude'], function($data) use($back) {
		$back($data);
		throw new ReloadAction('structure', 'System::updatedPlace');
	})
	->update(function($data) {

		$data->e['structure'] = \structure\StructureLib::getById($data->e['structure']);
		$data->e['cProduction'] = \structure\ProductionLib::getByStructure($data->e['structure']);
		$data->e['inviteKey'] = GET('inviteKey', '?string');
		$data->e['aidQuery'] = GET('aidQuery', '?string');

		// Une case ne poste que son métier : les autres champs d'un atelier déjà pris repartent avec lui,
		// `replaceCollection()` recréant chaque atelier, sans quoi revenir sur la page les effacerait.
		$data->e['propertiesProduction'] = \structure\ProductionLib::getPropertiesUpdate();

		$data->e['productionsOpen'] = \structure\ProductionLib::getDomainOpen($data->e['cProduction']);

		throw new ViewAction($data);

	}, page: 'updateProductions')
	->doUpdateProperties('doUpdateProductions', ['productionsList'], function($data) {

		$inviteKey = POST('inviteKey', '?string');
		$aidQuery = POST('aidQuery', '?string');

		// Une sélection d'aides venue de /aides-agricoles mène à l'outil. Une invitation l'emporte : la page d'arrivée
		// est la seule à la porter. L'adresse de l'outil dépend du type, que `$data->e` ne donne pas.
		if(
			$aidQuery !== NULL and
			$inviteKey === NULL and
			\structure\StructureSetting::hasAidPackage()
		) {
			throw new RedirectAction(\structure\StructureUi::getObserverEntries('getAidUrls', \structure\StructureLib::getById($data->e['structure']), $aidQuery)['selection']);
		}

		throw new RedirectAction(\structure\StructureUi::urlStart($data->e['structure'], $inviteKey));

	})
	->update(function($data) {

		$data->e['structure'] = \structure\StructureLib::getById($data->e['structure']);
		$data->e['cProduction'] = \structure\ProductionLib::getByStructure($data->e['structure']);

		$data->eStructure = $data->e['structure'];
		$data->origin = GET('origin', \structure\SystemUi::ORIGINS);

		throw new ViewAction($data);

	})
	->doUpdate(function($data) use($back) {
		$back($data);
		throw new ReloadAction('structure', 'System::updated');
	})
	->doUpdateProperties(
		'doUpdateShare',
		fn(\structure\System $e) => \structure\SystemLib::getPropertiesShare(),
		fn($data) => throw new ViewAction($data),
		for: 'share'
	);
?>
