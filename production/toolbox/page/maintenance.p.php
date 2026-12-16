<?php
// Le matériel d'un entretien n'est pas construit (`Maintenance::properties()`) : il vient du lien qui
// ouvre le panneau, et doit être un matériel suivi de la structure. `frequency` dit ce que le panneau
// coche : « Une seule fois » pour un entretien neuf (retour du 01/10), « Régulièrement »
// pour un entretien modifié qui a une fréquence.
new \toolbox\MaintenancePage(fn($data) => \structure\StructureLib::load($data))
	->getCreateElement(function($data) {

		$eEquipment = \toolbox\EquipmentLib::getById(INPUT('equipment', 'int'), ['id', 'structure', 'meter', 'status', 'tool' => ['name']])->validateProperty('structure', $data->eStructure);

		if($eEquipment->acceptUpdate() === FALSE) {
			throw new NotExistsAction('Equipment');
		}

		\toolbox\EquipmentLib::fillReadingLast($eEquipment);

		return new \toolbox\Maintenance([
			'structure' => $data->eStructure,
			'equipment' => $eEquipment,
			'frequency' => 'once'
		]);

	})
	->create()
	->doCreate(fn($data) => throw new ReloadAction('toolbox', 'Maintenance::created'));

new \toolbox\MaintenancePage(fn($data) => \structure\StructureLib::load($data))
	// La sélection de l'entretien remplace le seul matériel par ce que le panneau en montre : à gauche de `+`, la clé l'emporte.
	->getElement(fn($data) => \toolbox\MaintenanceLib::getById(INPUT('id', 'int'), ['equipment' => ['meter', 'tool' => ['name']]] + \toolbox\Maintenance::getSelection())->validateProperty('structure', $data->eStructure))
	->applyElement(function($data, \toolbox\Maintenance $e) {
		$e['frequency'] = $e->isRegular() ? 'regular' : 'once';
	})
	->update(function($data) {

		\toolbox\EquipmentLib::fillReadingLast($data->e['equipment']);

		throw new ViewAction($data);

	})
	->doUpdate(fn($data) => throw new ReloadAction('toolbox', 'Maintenance::updated'), propertiesUpdate: ['name', 'everyValue', 'everyMonths', 'plannedValue', 'plannedDate'])
	->doUpdateProperties('doUpdateStatus', ['status'], fn($data) => throw new ReloadAction('toolbox', 'Maintenance::deleted'));

// « Ignorer ce retard » et la croix du planning se jugent sur l'échéance du jour, que le carnet montre
// (`MaintenanceLib::getFromBook()`).
new \toolbox\MaintenancePage(fn($data) => \structure\StructureLib::load($data))
	->getElement(fn($data) => \toolbox\MaintenanceLib::getById(POST('id', 'int'), ['id', 'structure', 'equipment'])->validateProperty('structure', $data->eStructure))
	->applyElement(function($data, \toolbox\Maintenance $e) {
		$e->merge(\toolbox\MaintenanceLib::getFromBook($data->eStructure, $e)->validateProperty('structure', $data->eStructure));
	})
	->write('doIgnore', function($data) {

		\toolbox\MaintenanceLib::ignore($data->e);

		throw new ReloadAction('toolbox', 'Maintenance::ignored');

	}, validate: ['canUpdate', 'acceptIgnore'])
	// La croix du planning : le même geste qu'« Ignorer ce retard », sur un entretien bientôt dû aussi,
	// et dont la réponse ne remplace que les zones dues de la semaine.
	->write('doSkip', function($data) {

		\toolbox\MaintenanceLib::ignore($data->e);

		$data->week = POST('week', fn($value) => \Filter::check('week', $value), \Clock::week());
		$data->dues = \planning\DueLib::getForWeek($data->eStructure, $data->week);
		$data->success = ['toolbox', 'Maintenance::skipped'];

		throw new ViewAction($data, 'planning/due:skip');

	}, validate: ['canUpdate', 'acceptSkip'])
	// Le décalage à la semaine suivante (retour 15 du 04/10), sur tout entretien que le planning
	// montre, « Une seule fois » compris : décalé, il reste dû.
	->write('doPostpone', function($data) {

		$data->week = POST('week', fn($value) => \Filter::check('week', $value), \Clock::week());

		\toolbox\MaintenanceLib::postpone($data->e);

		$data->dues = \planning\DueLib::getForWeek($data->eStructure, $data->week);
		$data->success = ['toolbox', 'Maintenance::postponed'];

		throw new ViewAction($data, 'planning/due:postpone');

	}, validate: ['canUpdate', 'acceptUpdate']);
?>
