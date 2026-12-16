<?php
/**
 * La page publique de la scène 3D, que tout le monde ouvre sans compte sous l'adresse de la structure et du jeton qu'elle a tiré
 * (`ConfigurationLib::openScene()`). Seul l'état en décide (`Configuration::acceptScenePublic()`), et tout refus rend le même
 * écran : une structure ou un jeton inconnus, une page refermée, une structure close ou sans plan ne se distinguent pas.
 */
$closed = function(\stdClass $data): never {

	$action = new ViewAction($data, ':closed');
	$action->setStatusCode(404);

	throw $action;

};

$getConfiguration = function(\stdClass $data) use($closed): \map\Configuration {

	$eStructure = \structure\StructureLib::getById(GET('structure'));

	if($eStructure->empty()) {
		$closed($data);
	}

	// Le jeton se lit dans la base de la structure, ouverte sans la migrer le temps de la lecture
	$eConfiguration = \structure\StructureLib::runByStructures(
		new \Collection([$eStructure]),
		fn() => \map\ConfigurationLib::getBySceneToken($eStructure, GET('token'))
	)[$eStructure['id']];

	if($eConfiguration->empty() or $eConfiguration->acceptScenePublic() === FALSE) {
		$closed($data);
	}

	// Après le contrôle, jamais avant : la connexion migre la base de la structure
	\structure\StructureLib::connectDatabase($eStructure);

	return $eConfiguration;

};

new Page()
	->get('/ferme/{structure}/3d/{token}', function($data) use($closed, $getConfiguration) {

		$data->eConfiguration = $getConfiguration($data);
		$data->eStructure = $data->eConfiguration['structure'];

		// La saison en cours, ou la plus proche de celles que la structure a ouvertes
		$data->season = max($data->eConfiguration['seasonFirst'], min($data->eConfiguration['seasonLast'], \Clock::year()));

		$data->scene = \map\SceneLib::getForPublic($data->eConfiguration, $data->season);

		// Un plan qui a perdu ses parcelles depuis l'ouverture n'a plus rien à montrer
		if($data->scene['center'] === NULL) {
			$closed($data);
		}

		$data->bake = \scene\BakeLib::getCatalogAndVersions();
		$data->weeks = getWeeksInYear($data->season);
		$data->week = \map\SceneLib::getWeekOpen($data->season);
		$data->day = \map\SceneLib::getDayOpen($data->season);

		throw new ViewAction($data);

	})
	/**
	 * Le modèle importé d'un bâtiment ou d'un élément posé dans la scène, servi par le jeton de la page comme `decorUpload:model` le
	 * sert aux membres (`DecorUploadLib::getPublic()`). Tout refus rend l'écran de la page fermée.
	 */
	->get('/ferme/{structure}/3d/{token}/modele/{id}', function($data) use($closed, $getConfiguration) {

		$eConfiguration = $getConfiguration($data);
		$eDecorUpload = \map\DecorUploadLib::getPublic($eConfiguration, GET('id', 'int'));

		if($eDecorUpload->empty()) {
			$closed($data);
		}

		$path = \storage\DriverLib::directory().'/'.new \media\MapDecorUploadUi()->getBasenameByHash($eDecorUpload['hash']);

		if(is_file($path) === FALSE) {
			$closed($data);
		}

		// Le fichier vient de l'utilisateur et se sert sous l'adresse du site : le navigateur ne doit pas deviner un autre type que le binaire annoncé
		header('X-Content-Type-Options: nosniff');

		throw new DataAction(file_get_contents($path), \media\MediaUi::getMimeType($eDecorUpload['hash']));

	});
?>
