<?php
new AdaptativeView('index', function($data, StructureTemplate $t) {

	$t->title = s("Archivage des cahiers de caisse");
	$t->nav = 'cash';

	$t->mainTitle = \main\DesignUi::getPageHeader(
		$t->title,
		back: \structure\StructureUi::urlCash(),
		create: new \cash\Archive()->assertCreate() ? \main\DesignUi::getCreateButton(\structure\StructureUi::urlConnected('/cash/archives:create'), s("Nouvelle archive")) : ''
	);

	echo new \cash\ArchiveUi()->getList($data->cArchive);

});

new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \cash\ArchiveUi()->create($data->e);
});