<?php
/**
 * Le bac des séries, servi à part.
 *
 * Il pèse le plus gros du HTML de la page d'assolement — une carte par culture —
 * alors qu'il ne s'ouvre pas toujours. La page ne rend plus que sa coque, et son
 * contenu arrive au premier clic sur « Assoler mes séries ».
 */
new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('index', function($data) {

		// La garde de la page d'assolement qui l'ouvre, sans quoi tout membre lirait les cultures de la saison
		$data->e->validate('canProduction');

		$data->eStructure = $data->e;
		$data->season = GET('season', 'int') ?: \Clock::year();

		$data->ccCultivation = \series\CultivationLib::getForSelector($data->eStructure, $data->season);

		// Les jardins jumeaux sont relevés par la page d'assolement (`SeriesUi::getSelectorShell()`) : le bac n'en
		// tire qu'un lien, que la rotation par jardin garde elle-même.
		$data->rotation = (GET('rotation', 'bool') and $data->eStructure->canManage()) ?
			\series\GardenChairsUi::url($data->eStructure, $data->season) :
			NULL;

		throw new \ViewAction($data);

	});
?>
