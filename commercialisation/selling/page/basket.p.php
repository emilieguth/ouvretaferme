<?php
/**
 * La page Paniers (chantier panier, lots B1 et B2) : les paniers actifs de la structure en tuiles, et
 * pour le panier choisi, ses compositions. Une structure sans panier actif n'a pas cette page, ni son
 * entrée au menu.
 */
new Page(function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

		$data->eStructure->validate('canSelling');

		$data->cProduct = \selling\BasketLib::getByStructure($data->eStructure);

		if($data->cProduct->empty()) {
			throw new NotExistsAction('No basket');
		}

		$data->eProduct = \selling\BasketLib::getSelected($data->cProduct, GET('panier', '?int'));
		$data->eProduct['structure'] = $data->eStructure;

	})
	// Les compositions de l'année en cours et celles à venir, sans choix d'année (retour du 2026-12-06) : une adresse
	// qui en porte une encore l'ignore
	->get('/ferme/{id}/paniers', function($data) {

		$data->page = GET('page', 'int');

		\selling\BasketLib::fillCompositions($data->eProduct, \Clock::year().'-01-01', $data->page);

		$data->acceptCreate = new \selling\Sale(['structure' => $data->eStructure])->acceptCreate();

		throw new ViewAction($data);

	})
	// La synthèse est devenue l'onglet Paniers de l'analyse des ventes (retour du 2026-12-05) : les adresses de la page
	// Paniers mènent au même panier, à l'année qu'elles portent ou sinon à celle du bilan (retour du 2026-12-06).
	->get('/ferme/{id}/paniers/synthese', function($data) {

		throw new PermanentRedirectAction(\selling\BasketUi::urlAnalyze($data->eStructure, $data->eProduct, GET('year', 'int', \selling\BasketUi::getAnalyzeYear())));

	})
	->get('/ferme/{id}/paniers/synthese/tous', function($data) {

		throw new PermanentRedirectAction(\selling\BasketUi::urlAnalyze($data->eStructure, new \product\Product(), GET('year', 'int', \selling\BasketUi::getAnalyzeYear())));

	});
?>
