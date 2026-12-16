<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \learning\ChapterUi()->create($data->e, $data->origin);

});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \learning\ChapterUi()->update($data->e, $data->origin);

});

new AdaptativeView('link', function($data, PanelTemplate $t) {

	return new \learning\ChapterUi()->link($data->e);

});

/**
 * Le lien qui apparait dit sa création, sans message.
 */
new JsonView('doOpenLink', function($data, AjaxTemplate $t) {

	$t->qs('#panel-learning-chapter-link')->replacePanel(new \learning\ChapterUi()->link($data->e));

});

/**
 * L'adresse changée s'éclaire, sans quoi rien ne la distingue de l'ancienne.
 */
new JsonView('doRenewLink', function($data, AjaxTemplate $t) {

	$t->qs('#panel-learning-chapter-link')->replacePanel(new \learning\ChapterUi()->link($data->e));
	$t->js()->highlight(['#'.\learning\ChapterUi::getLinkId($data->e)]);

});
?>
