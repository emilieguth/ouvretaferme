<?php
new AdaptativeView('/ferme/{id}/permanences', function($data, AmapTemplate $t) {

	$t->title = s("Les permanences de {value}", $data->eStructure['name']);

	$t->nav = 'amap-customer';
	$t->subNav = 'duty';

	$uiDuty = new \amap\DutyUi();

	$t->mainTitle = $uiDuty->getTitle($data->eStructure, $data->planningSend, level: $t->getTitleLevel(), help: $data->help);

	echo $uiDuty->getScreen($data->eStructure, $data->eConfiguration, $data->cDistribution, $data->columns, $data->summary, $data->filter, $data->seasonMissing, $data->hasDistribution, $data->seasonCreate);

});

/**
 * Les trois gestes renvoient le planning (`page/duty.p.php`, `$refresh`) : ses colonnes peuvent changer
 * avec le nom d'un poste. Il revient sous le filtre que le geste a reposté.
 */
new AdaptativeView('doCreate', function($data, AjaxTemplate $t) {

	$t->qs('#amap-duty-planning')->outerHtml(\amap\DutyUi::getPlanning($data->eStructure, $data->cDistribution, $data->columns, $data->summary, $data->filter));
	$t->js()->closePanel('#panel-amap-duty-create');
	$t->js()->success('amap', 'Duty::created');

});

new AdaptativeView('doUpdate', function($data, AjaxTemplate $t) {

	$t->qs('#amap-duty-planning')->outerHtml(\amap\DutyUi::getPlanning($data->eStructure, $data->cDistribution, $data->columns, $data->summary, $data->filter));
	$t->js()->closePanel('#panel-amap-duty-update');
	$t->js()->success('amap', 'Duty::updated');

});

new AdaptativeView('doDelete', function($data, AjaxTemplate $t) {

	$t->qs('#amap-duty-planning')->outerHtml(\amap\DutyUi::getPlanning($data->eStructure, $data->cDistribution, $data->columns, $data->summary, $data->filter));
	$t->js()->closePanel('#panel-amap-duty-update');
	$t->js()->success('amap', 'Duty::deleted');

});

new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \amap\DutyUi()->create($data->e, $data->filter);
});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \amap\DutyUi()->update($data->e, $data->filter);
});
?>
