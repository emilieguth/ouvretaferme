<?php
new \structure\StructurePage()
	->read('/ferme/{id}/releves-de-prix/methode', function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

		// Même accès que les relevés de prix eux-mêmes : load() ne vérifie que canRead.
		$data->eStructure->validate('canManage', 'acceptQuotation');

		// La page ne sert que du texte et des constantes : rien à préparer, et rien
		// qui dépende de la zone ou de la date regardées. C'est voulu — la méthode ne
		// change pas selon ce qu'on est en train de lire.
		$data->filters = \quotation\ResultLib::getFilters($_GET);

		throw new \ViewAction($data);

	});
?>
