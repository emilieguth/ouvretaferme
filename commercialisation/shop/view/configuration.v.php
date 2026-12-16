<?php
new AdaptativeView('update', function($data, StructureTemplate $t) {

	$t->title = s("Paramétrer la boutique");
	$t->nav = 'selling';
	$t->subNav = 'shop';

	$t->mainTitle = \main\DesignUi::getPageHeader(
		$t->title,
		back: \shop\ShopUi::adminUrl($data->eStructure, $data->e)
	);
	
	echo new \shop\ShopUi()->update($data->e, $data->eStructure, $data->cCustomize, $data->eSaleExample);

});

new AdaptativeView('updateOutOfStock', function($data, PanelTemplate $t) {
	return new \amap\ConfigurationUi()->updateOutOfStock($data->e);
});
?>
