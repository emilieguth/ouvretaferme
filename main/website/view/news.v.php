<?php
new AdaptativeView('create', function($data, DynamicTemplate $t) {

	if($t instanceof StructureTemplate) {
		$t->nav = 'communications';
		$t->subNav = 'website';
	} else if($t instanceof AmapTemplate) {
		$t->nav = 'amap-website';
		$t->subNav = NULL;
	}

	$t->title = s("Ajouter une actualité");
	$t->mainTitle = new \website\NewsUi()->createTitle($data->e, $t->getTitleLevel());

	echo new \website\NewsUi()->create($data->e);
});

new AdaptativeView('update', function($data, DynamicTemplate $t) {

	if($t instanceof StructureTemplate) {
		$t->nav = 'communications';
		$t->subNav = 'website';
	} else if($t instanceof AmapTemplate) {
		$t->nav = 'amap-website';
		$t->subNav = NULL;
	}

	$t->title = s("Modifier une actualité");
	$t->mainTitle = new \website\NewsUi()->updateTitle($data->e, $t->getTitleLevel());

	echo new \website\NewsUi()->update($data->e);

});
?>
