<?php
// Le droit d'écrire se lit dans Configuration::canWrite(), que les actions de ModulePage valident d'office (FlagSentinel)
new \map\ConfigurationPage(function($data) {

		\structure\StructureLib::load($data);

	})
	->getCreateElement(function($data) {

		return new \map\Configuration([
			'structure' => $data->eStructure,
		]);

	})
	->doCreate(function($data) {
		throw new \VoidAction();
	});

new \map\ConfigurationPage(fn($data) => \structure\StructureLib::load($data))
	->getElement(fn($data) => \map\ConfigurationLib::getById(INPUT('id', 'int'))->validateProperty('structure', $data->eStructure))
	->write('doSeasonFirst', function($data) {

		$data->increment = POST('increment', 'int');
		\map\ConfigurationLib::updateSeasonFirst($data->e, $data->increment);

		$redirect = \structure\StructureUi::urlCultivationSeries($data->e['structure'], \structure\Member::AREA, season: $data->e['seasonFirst'] + $data->increment);
		throw new RedirectAction($redirect);

	})
	->write('doSeasonLast', function($data) {

		$data->increment = POST('increment', 'int');
		\map\ConfigurationLib::updateSeasonLast($data->e, $data->increment);

		$redirect = \structure\StructureUi::urlCultivationSeries($data->e['structure'], \structure\Member::AREA, season: $data->e['seasonLast'] + $data->increment);
		throw new RedirectAction($redirect);

	})
	->doUpdateProperties('doUpdatePlanningDelayedMax', ['planningDelayedMax'], fn() => throw new ReloadAction())
	// Le délai entre deux familles, choisi dans le jeton de l'onglet Rotations : la grille se redessine sur ses années
	->doUpdateProperties('doUpdateRotationYears', ['rotationYears'], fn() => throw new ReloadAction());

/**
 * La surface de la pépinière, en panneau sur la Pépinière : seule `nurseryArea` s'écrit, et la page se recharge pour
 * recompter sa place.
 */
new \map\ConfigurationPage(fn($data) => \structure\StructureLib::load($data))
	->getElement(fn($data) => \map\ConfigurationLib::getById(INPUT('id', 'int'))->validateProperty('structure', $data->eStructure))
	->update(fn($data) => throw new ViewAction($data), page: 'updateNursery')
	->doUpdateProperties('doUpdateNursery', ['nurseryArea'], fn() => throw new ReloadAction());

/**
 * La page publique de la scène, ouverte et fermée depuis la carte Partager de l'onglet 3D, qui seule se rend en réponse.
 */
new \map\ConfigurationPage(fn($data) => \structure\StructureLib::load($data))
	->getElement(fn($data) => \map\ConfigurationLib::getById(INPUT('id', 'int'))->validateProperty('structure', $data->eStructure))
	->write('doOpenScene', function($data) {

		\map\ConfigurationLib::openScene($data->e);

		throw new ViewAction($data, ':share');

	}, addValidate: ['acceptShareScene', 'acceptOpenScene'])
	->write('doCloseScene', function($data) {

		\map\ConfigurationLib::closeScene($data->e);

		throw new ViewAction($data, ':share');

	}, addValidate: ['acceptCloseScene']);

/**
 * L'écran « Les cultures ». Les horaires de la journée y restent alors qu'ils appartiennent au temps de travail
 * (`structure\Configuration.timeRange`) : le formulaire écrit les deux lignes, chacune construite par son `build()`.
 * `hasWorkingTime()` lit le type et les drapeaux de la structure, qu'un délégué ne garantit pas au-delà de son id :
 * l'élément prend la structure que la page a ouverte.
 */
new \map\ConfigurationPage(fn($data) => \structure\StructureLib::load($data))
	->getElement(fn($data) => \map\ConfigurationLib::getById(INPUT('id', 'int'))->validateProperty('structure', $data->eStructure))
	->applyElement(function($data, \map\Configuration $e) {
		$e['structure'] = $data->eStructure;
	})
	->update(function($data) {

		$data->e['cPlantRotationExclude'] = \plant\PlantLib::getByIds($data->e['rotationExclude'], sort: 'name');
		$data->e['eConfigurationStructure'] = \structure\ConfigurationLib::readByStructure($data->eStructure);

		throw new ViewAction($data);

	}, page: 'updateCrop')
	->write('doUpdateCrop', function($data) {

		$fw = new FailWatch();

		$properties = \map\ConfigurationLib::getPropertiesCrop();
		$data->e->build($properties, $_POST, new \PropertyList('update'));

		$eConfigurationStructure = \structure\ConfigurationLib::readByStructure($data->e['structure']);
		$propertiesStructure = $data->e['structure']->hasWorkingTime() ? ['timeRange'] : [];

		if($propertiesStructure !== []) {
			$eConfigurationStructure->build($propertiesStructure, $_POST, new \PropertyList('update'));
		}

		$fw->validate();

		\map\Configuration::model()->beginTransaction();

			\map\ConfigurationLib::update($data->e, $properties);

			if($propertiesStructure !== []) {
				\structure\ConfigurationLib::update($eConfigurationStructure, $propertiesStructure);
			}

		\map\Configuration::model()->commit();

		throw new ReloadAction('map', 'Configuration::updatedCrop');

	});
?>
