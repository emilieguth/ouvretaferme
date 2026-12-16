<?php
// Le tableau du prévisionnel d'une saison, tel qu'il est en base : rien n'y est semé, contrairement à l'ouverture de
// l'écran (`ForecastLib::getByStructure()`).
$load = function($data): void {

	$data->season = GET('season', 'int');

	if($data->eStructure->conf(\map\Configuration::class)->checkSeason($data->season) === FALSE) {
		throw new NotExistsAction('Season '.$data->season);
	}

	$data->ccForecast = \plant\ForecastLib::getReadOnlyWithCultivations($data->eStructure, $data->season);

};

// Un fichier de données est réservé à qui administre la structure, quand l'écran et son PDF s'ouvrent à qui analyse la
// production. Chaque route porte sa garde (ImportExportGuardSentinel).
new Page(fn($data) => \structure\StructureLib::load($data))
	->get('exportForecast', function($data) use($load) {

		$data->eStructure->validate('canManage');

		$load($data);

		$export = \plant\CsvLib::getExportForecast($data->ccForecast);
		array_unshift($export, new \plant\CsvUi()->getExportForecastHeader());

		throw new CsvAction($export, 'previsionnel-'.$data->season.'.csv');

	})
	->get('exportForecastXlsx', function($data) use($load) {

		$data->eStructure->validate('canManage');

		$load($data);

		$sheets = new \plant\CsvUi()->getForecastXlsx($data->eStructure, $data->season, $data->ccForecast, \plant\ForecastLib::getTotals($data->ccForecast));

		throw new XlsxAction($sheets, 'previsionnel-'.$data->season.'.xlsx');

	});
?>
