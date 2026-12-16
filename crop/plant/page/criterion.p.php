<?php
new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('/ferme/{id}/varietes/criteres', function($data) {

		$data->eStructure = $data->e->validate('assertIntelligenceVegetable');

		$data->cPlant = \plant\PlantLib::getForCriteria($data->eStructure);
		$data->cPlantCriterionByType = \reference\PlantCriterionLib::getAllByType();
		$data->votes = \plant\VarietyLib::countVotes();

		$data->filter = GET('filter', ['none'], NULL);

		throw new \ViewAction($data);

	});

// ReloadAction et non une redirection en dur : le bloc s'affiche aussi sur la page
// des variétés préférées, et l'enregistrement doit y rester.
new \plant\PlantPage(fn($data) => \structure\StructureLib::load($data))
	// La garde de l'écran vaut aussi pour son écriture, dont le classement entre dans celui
	// de la communauté.
	->applyElement(function($data, \plant\Plant $e) {
		$data->eStructure->validate('assertIntelligenceVegetable');
	})
	->doUpdateProperties('doToggle', ['criteria'], function($data) {

		// La ligne rendue en réponse montre aussi ce que la communauté retient, que
		// l'écriture ne touche pas et que la sélection de l'élément ne charge pas.
		$data->e['criteriaReference'] = \reference\PlantCriterionLib::getReferenceByPlant(new \Collection([$data->e]))[$data->e['id']];

		$data->cPlantCriterionByType = \reference\PlantCriterionLib::getAllByType();

		throw new \ViewAction($data);

	});
?>
