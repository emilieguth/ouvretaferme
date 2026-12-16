<?php
new \hr\WorkingTimePage(fn($data) => \structure\StructureLib::load($data))
	->getCreateElement(function($data) {

		$data->eUserTime = \user\UserLib::getById(INPUT('user'));

		return new \hr\WorkingTime([
			'structure' => $data->eStructure,
			'user' => $data->eUserTime
		]);

	})
	// Sous horaires, la journée se poste par ses horaires : la liste dépend de la structure de l'élément.
	->doCreate(function($data) {
		throw new ReloadAction();
	}, propertiesCreate: fn(\hr\WorkingTime $e) => \hr\WorkingTimeLib::getPropertiesCreate(NULL, $e['structure']));
?>
