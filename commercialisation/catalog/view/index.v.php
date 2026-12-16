<?php
new AdaptativeView('/ferme/{id}/catalogues', function($data, StructureTemplate $t) {

	$t->nav = 'selling';
	$t->subNav = 'catalog';

	$t->title = s("Catalogues de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlSellingCatalog($data->eStructure);

	if($data->cCatalog->empty()) {

		$t->mainTitle = \main\DesignUi::getPageHeader(s("Catalogues de produits"));

		if($data->tip === NULL) {

			$start = '<p>'.s("Les catalogues de produits permettent de gérer facilement et de façon centralisée vos disponibilités du moment. Ils sont particulièrement indiqués si vous voulez partager facilement la même gamme de produits ou vos stocks entre plusieurs boutiques en ligne.").'</p>';

			echo \main\DesignUi::getStartPoster(
				title: s("Gérez vos catalogues de produits sur {siteName}"),
				word: s("catalogues de produits"),
				content: $start,
				friend: 'brochure',
				friendAbove: TRUE
			);

		}

		echo '<h3>'.s("Créer un premier catalogue").'</h3>';

		if($data->hasProducts === FALSE) {
			echo new \product\ProductUi()->getWarning($data->eStructure);
		} else {
			echo new \catalog\CatalogUi()->create(new \catalog\Catalog([
				'structure' => $data->eStructure
			]))->body;
		}


	} else {

		$t->mainTitle = \main\DesignUi::getPageHeader(
			s("Catalogues de produits"),
			create: $data->eStructure->canManage() ? \main\DesignUi::getCreateButton('/catalog/catalog:create?structure='.$data->eStructure['id'], s("Nouveau catalogue")) : ''
		);

		echo new \catalog\CatalogUi()->getList($data->eStructure, $data->cCatalog, $data->products, $data->eCatalogSelected);

	}


});
?>
