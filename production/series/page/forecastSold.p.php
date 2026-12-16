<?php
new Page(function($data) {

	\structure\StructureLib::load($data, parameterName: 'id');

})
	// Un onglet du « Prévisionnel financier » : le vendu ne se montre qu'à qui peut aussi analyser les ventes
	->get(['/ferme/{id}/previsionnel-realise', '/ferme/{id}/previsionnel-realise/{season}'], function($data) {

		$data->eStructure->validate('canAnalyzeProduction', 'canAnalyzeCommercialisation');

		$data->season = \structure\MemberLib::getDynamicSeason($data->eStructure, GET('season', 'int'));

		\work\ActionLib::getMainByStructure($data->eStructure);

		$data->sold = \plant\ForecastSoldLib::getBySeason($data->eStructure, $data->season);

		$data->search = \plant\ForecastSoldLib::getSearch(GET('sort'));
		$data->sold['groups'] = \plant\ForecastSoldLib::sortGroups($data->sold['groups'], $data->search, $data->sold['cPlant']);

		throw new ViewAction($data, ':forecastSold');

	})
	// Le tableau par espèce trié par une colonne, pour l'écran qui l'affiche déjà. La saison demandée n'est pas retenue
	// pour le membre, comme le fait la page entière. Une saison hors de la structure est refusée.
	->get('list', function($data) {

		$data->eStructure->validate('canAnalyzeProduction', 'canAnalyzeCommercialisation');

		$data->season = GET('season', 'int');

		if($data->eStructure->conf(\map\Configuration::class)->checkSeason($data->season) === FALSE) {
			throw new NotExistsAction('Season '.$data->season);
		}

		$data->sold = \plant\ForecastSoldLib::getBySeason($data->eStructure, $data->season);

		$data->search = \plant\ForecastSoldLib::getSearch(GET('sort'));
		$data->sold['groups'] = \plant\ForecastSoldLib::sortGroups($data->sold['groups'], $data->search, $data->sold['cPlant']);

		throw new ViewAction($data);

	});
?>
