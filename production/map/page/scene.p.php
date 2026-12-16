<?php
new \structure\StructurePage()
	->read(['/ferme/{id}/plan-3d', '/ferme/{id}/plan-3d/{season}'], function($data) {

		\structure\StructureLib::connectDatabase($data->e);
		\map\MapLib::load($data, $data->e);
		\map\SceneLib::load($data, $data->eStructure, $data->season);

		$data->decor = $data->eStructure->canManage();

		throw new \ViewAction($data, ':scene');

	})
	// La scène que la bascule du relief remonte, relue pour le décor que la séance a pu changer depuis l'ouverture de la page
	->read('get', function($data) {

		\structure\StructureLib::connectDatabase($data->e);
		\map\MapLib::load($data, $data->e);

		// L'équipe se met en forme à l'écran (`SceneUi::get()`), et aucun geste de la séance ne la change : la scène remontée garde
		// celle de la page
		$scene = \map\SceneLib::getForPlan($data->eStructure, $data->season);
		unset($scene['team']);

		throw new \JsonAction(['scene' => $scene]);

	});
?>
