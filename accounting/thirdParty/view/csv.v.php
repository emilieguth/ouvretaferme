<?php
new AdaptativeView('importThirdParties', function($data, StructureTemplate $t) {

	$t->title = s("Importer des tiers");
	$t->nav = 'feature';
	$t->subNav = 'settings-accounting';

	$t->mainTitle = \main\DesignUi::getPageHeader(
		s("Importer des tiers"),
		back: \structure\StructureUi::urlDataImport($data->eStructure)
	);

	if($data->created !== NULL) {
		echo new \thirdParty\CsvUi()->getCreated($data->eStructure, $data->created);
	}

	echo new \thirdParty\CsvUi()->getIntroduction();

	echo new \main\CsvUi()->getImportButton($data->eStructure, \structure\StructureUi::urlConnected('/thirdParty/csv:doImportThirdParties', $data->eStructure));

});

new AdaptativeView('importThirdPartyFile', function($data, StructureTemplate $t) {

	$t->title = s("Importer des tiers");
	$t->nav = 'feature';
	$t->subNav = 'settings-accounting';

	$t->mainTitle = \main\DesignUi::getPageHeader(
		p("Votre fichier CSV contient {value} tiers", "Votre fichier CSV contient {value} tiers", count($data->data['import'])),
		back: \structure\StructureUi::urlDataImport($data->eStructure),
		tools: '<a href="'.\structure\StructureUi::urlConnected('/thirdParty/csv:importThirdParties', $data->eStructure).'&reset" class="btn btn-outline-secondary">'.\main\DesignUi::getGestureLabel('upload', s("Téléverser un autre fichier")).'</a>'
	);

	echo new \thirdParty\CsvUi()->getThirdParties($data->eStructure, $data->data);

});
?>
