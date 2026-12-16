<?php
new AdaptativeView('/ferme/{id}/contacts', function($data, DynamicTemplate $t) {

	$t->title = s("Contacts de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlCommunicationsMailing($data->eStructure);

	if($t instanceof StructureTemplate) {
		$t->nav = 'communications';
		$t->subNav = 'mailing';
	} else if($t instanceof AmapTemplate) {
		$t->nav = 'amap-mailing';
		$t->subNav = NULL;
	}

	if($t instanceof StructureTemplate) {
		$t->subNavTarget = $t->canonical;
	}

	// Sans contact et sans recherche, le bloc vide porte « Nouveaux contacts » (ContactUi::getList()) : la tête ne le double pas
	$create = ($data->nContact > 0 or $data->search->empty(['source', 'cShop']) === FALSE);

	$t->mainTitle = \mail\HeaderUi::getMailing($data->eStructure, level: $t->getTitleLevel(), create: $create);

	$tabs = \mail\HeaderUi::getMailingTabs($data->eStructure, $data->counts, \structure\Member::CONTACT);

	// Le gabarit d'un collectif porte les onglets dans sa bande, celui d'une ferme dans l'écran.
	if($t instanceof GroupTemplate) {
		$t->mainTabs = $tabs;
	} else {
		echo \main\DesignUi::getPageTabs($tabs);
	}

	echo new \mail\ContactUi()->getSearch($data->eStructure, $data->search);
	echo new \mail\ContactUi()->getList($data->eStructure, $data->cContact, $data->nContact, $data->page, $data->search);

});
?>
