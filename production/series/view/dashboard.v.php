<?php
new JsonView('doUpdateActions', function($data, AjaxTemplate $t) {

	$t->js()->ajax('GET', \dashboard\DashboardUi::urlBlock($data->eStructure, 'series-week'));

});

/**
 * La réponse d'une coche ou d'une décoche du bloc de la semaine, à la granularité que la page a décidée
 * (`series/dashboard`), sans message de succès : la marque se redessine cochée ou vide, comme au planning.
 */
new JsonView('doTask', function($data, AjaxTemplate $t) {

	$ui = new \series\DashboardUi();

	$line = '#'.\series\DashboardUi::getWeekTaskId($data->eTask['id']);
	$action = $data->eTask['action']['id'];

	$t->qs('#'.\series\DashboardUi::getWeekValueId())->outerHtml($ui->getWeekValue($data->week['done'], $data->week['todo'], $data->week['late']));

	switch($data->change) {

		case 'line' :
			$t->qs($line)->outerHtml($ui->getWeekTask($data->eStructure, $data->week['week'], $data->task));
			$t->qs('#'.\series\DashboardUi::getWeekSummaryId($action))->outerHtml($ui->getWeekSummary($data->action));
			break;

		case 'remove' :
			$t->qs($line)->remove(vanish: TRUE);
			$t->qs('#'.\series\DashboardUi::getWeekSummaryId($action))->outerHtml($ui->getWeekSummary($data->action));
			break;

		case 'fold' :
			$t->qs('#'.\series\DashboardUi::getWeekActionId($action))->outerHtml($ui->getWeekAction($data->eStructure, $data->week['week'], $data->week['lateUrl'], $data->action, open: TRUE));
			break;

		case 'empty' :
			$t->qs('#'.\series\DashboardUi::getWeekActionId($action))->remove(vanish: TRUE);
			break;

	}

});
?>
