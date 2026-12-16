<?php
new AdaptativeView('create', function($data, StructureTemplate $t) {

	$t->title = s("Nouvel abonnement");

	$t->nav = 'selling';
	$t->subNav = 'pass';

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Nouvel abonnement"), back: \structure\StructureUi::urlSellingPasses($data->eStructure));

	echo new \pass\OfferUi()->create($data->e, $data->cProduct, $data->products);

});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \pass\OfferUi()->update($data->e, $data->cProduct, $data->products, $data->period);
});

new JsonView('queryProduct', function($data, AjaxTemplate $t) {
	$t->push('results', \product\ProductUi::getAutocompleteResults($data->cProduct));
});

new AdaptativeView('addProduct', function($data, AjaxTemplate $t) {
	$t->qs('#pass-tunnel-search')->insertAdjacentHtml('beforebegin', new \pass\OfferUi()->getContentProduct(new \util\FormUi(), $data->eProduct, TRUE));
});
?>
