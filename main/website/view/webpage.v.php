<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \website\WebpageUi()->create($data->eWebsite);
});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \website\WebpageUi()->update($data->e);
});

new AdaptativeView('updateContent', function($data, DynamicTemplate $t) {

	if($t instanceof StructureTemplate) {
		$t->nav = 'communications';
		$t->subNav = 'website';
	} else if($t instanceof AmapTemplate) {
		$t->nav = 'amap-website';
		$t->subNav = NULL;
	}

	$t->title = s("Modifier une page");
	$t->mainTitle = new \website\WebpageUi()->updateTitle($data->e, $t->getTitleLevel());

	echo new \website\WebpageUi()->updateContent($data->e);

});

new JsonView('doUpdateContent', function($data, AjaxTemplate $t) {
	$t->js()->success('website', 'Webpage::contentUpdate');
});
?>
