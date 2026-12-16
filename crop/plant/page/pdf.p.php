<?php
/**
 * Le prévisionnel financier d'une saison en PDF. `\main\PdfLib::build()` fait lire la route distante par un navigateur
 * sans tête, sans compte connecté : c'est la route qui signe l'adresse qui juge le droit, celui de l'écran, la route
 * distante relit seulement ce que le document montre. Rien n'y est semé, contrairement à l'ouverture de l'écran
 * (`ForecastLib::getByStructure()`).
 */
$checkSeason = function($data): void {

	$data->season = GET('season', 'int');

	if($data->eStructure->conf(\map\Configuration::class)->checkSeason($data->season) === FALSE) {
		throw new NotExistsAction('Season '.$data->season);
	}

};

new Page(fn($data) => \structure\StructureLib::load($data))
	->get('downloadForecast', function($data) use($checkSeason) {

		$data->eStructure->validate('canAnalyzeProduction');

		$checkSeason($data);

		$filename = \plant\PdfUi::getForecastFilename($data->season);
		$content = \main\PdfLib::build('/plant/pdf:getForecast?structure='.$data->eStructure['id'].'&season='.$data->season, $filename, footer: \main\PdfUi::getPagingFooter());

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new PdfAction($content, $filename);

	})
	->remote('getForecast', 'selling', function($data) use($checkSeason) {

		$checkSeason($data);

		$data->ccForecast = \plant\ForecastLib::getReadOnlyWithCultivations($data->eStructure, $data->season);
		$data->totals = \plant\ForecastLib::getTotals($data->ccForecast);

		$data->month = \plant\ForecastMonthLib::getBySeason($data->eStructure, $data->season);
		$data->monthTotals = \plant\ForecastMonthLib::getTotals($data->month);

		throw new ViewAction($data);

	});
?>
