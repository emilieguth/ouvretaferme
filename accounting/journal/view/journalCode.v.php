<?php
new AdaptativeView('/@/journal/journalCode', function($data, StructureTemplate $t) {

	$t->nav = 'feature';
	$t->subNav = 'settings-accounting';

	$t->title = s("Tous les journaux de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlJournal($data->eStructure).'/journalCode';

	$t->mainTitle = new \journal\JournalCodeUi()->getManageTitle($data->eStructure);

	echo new \journal\JournalCodeUi()->getManage($data->eStructure, $data->cJournalCode);


});

new AdaptativeView('/@/journal/journalCode:create', function($data, PanelTemplate $t) {

	return new \journal\JournalCodeUi()->create($data->eStructure, $data->e);

});

new AdaptativeView('/@/journal/journalCode:accounts', function($data, PanelTemplate $t) {

	return new \journal\JournalCodeUi()->accounts($data->eStructure, $data->e, $data->cAccount);

});

?>
