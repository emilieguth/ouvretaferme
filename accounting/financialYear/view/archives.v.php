<?php
new AdaptativeView('index', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = $data->eStructure['eFinancialYear']->isCashReceipts() ? s("Archivages du livre des recettes") : s("Archivages de données de comptabilité");
	$t->canonical = \structure\StructureUi::urlConnected('/account/archive/');

	$t->mainTitle = new \financialYear\ArchiveUi()->getManageTitle($data->eStructure);

	echo new \financialYear\ArchiveUi()->getList($data->cArchive, $data->eStructure['eFinancialYear']->isCashReceipts());

});

new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \financialYear\ArchiveUi()->create($data->e);
});
