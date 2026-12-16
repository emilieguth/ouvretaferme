<?php
/**
 * L'accueil en réglage, rendu sous le même gabarit que l'accueil (L43) : « Terminer » y ramène par un
 * lien, et la navigation ajax passe de l'un à l'autre sans recharger la page.
 */
new AdaptativeView('/ferme/{id}/accueil/personnaliser', function($data, StructureTemplate $t) {

	$t->title = s("Réglage du tableau de bord de {value}", $data->eStructure['name']);

	// Mêmes réglages de gabarit que l'accueil (`view/dashboard.v.php`), pour la même raison : le
	// réglage est l'accueil, et ses bandes prennent toute la largeur.
	$t->mainContainer = FALSE;
	$t->template .= ' structure-dashboard ';

	$t->homeNav = 'dashboard';
	$t->news = $data->hasNews;
	$t->home = $data->home;

	echo new \dashboard\DashboardUi()->getBoard($data->eStructure, $data->blocks, $data->contributions, $data->queue, $data->today, TRUE, shortcuts: $data->shortcuts, titles: $data->titles);

});

/**
 * Le bloc touché, rendu à neuf : éteint, il revient en cadre estompé, rallumé, en bloc plein ou en
 * emplacement qui se remplit. L'interrupteur fait partie du nœud, il n'y a donc rien à basculer à part.
 */
new JsonView('doUpdateHidden', function($data, AjaxTemplate $t) {

	$dashboardUi = new \dashboard\DashboardUi();

	$t->qs('#'.\dashboard\DashboardUi::getBlockId($data->name))->outerHtml($dashboardUi->getBlock($data->eStructure, $data->name, $data->entry, $data->section, $data->entry['column']));

});

/**
 * La file rendue à neuf, à sa place (L161b) : éteinte, elle revient en cadre estompé, rallumée, avec ses
 * lignes, ou en cadre si aucune n'attend.
 */
new JsonView('doUpdateQueueHidden', function($data, AjaxTemplate $t) {

	$t->qs('#'.\dashboard\DashboardUi::getBlockId(\dashboard\DashboardSetting::QUEUE))->outerHtml(new \dashboard\DashboardUi()->getQueueSetting($data->eStructure, $data->contributions[\dashboard\DashboardSetting::QUEUE] ?? [], $data->queue['chosen']));

});

/**
 * La carte du raccourci et la rangée de la tête, où il paraît ou d'où il part (L113).
 */
new JsonView('doUpdateShortcutHidden', function($data, AjaxTemplate $t) {

	$dashboardUi = new \dashboard\DashboardUi();

	$t->qs('#'.\dashboard\PreferenceUi::getShortcutId($data->name))->outerHtml($dashboardUi->getShortcutRow($data->eStructure, $data->name, $data->shortcuts[$data->name]));

	$t->qs('#dashboard-head-shortcuts')->outerHtml($dashboardUi->getShortcuts($data->eStructure, $data->shortcutsChosen, TRUE));

});

/**
 * La rangée de la tête seule, après un rang de raccourci : les cartes sont déjà à leur place sous le doigt.
 */
new JsonView('doUpdateShortcutPositions', function($data, AjaxTemplate $t) {

	$t->qs('#dashboard-head-shortcuts')->outerHtml(new \dashboard\DashboardUi()->getShortcuts($data->eStructure, $data->shortcutsChosen, TRUE));

});
/**
 * Les deux colonnes qu'un bloc vient de quitter et de rejoindre, rendues à neuf : leurs Sortable se
 * réarment à leur rendu (`preference.js`).
 */
new JsonView('doUpdatePositions', function($data, AjaxTemplate $t) {

	$dashboardUi = new \dashboard\DashboardUi();

	$cells = $dashboardUi->getCells($data->eStructure, $data->blocks, $data->contributions, $data->queue, TRUE);

	foreach($data->columns as $column) {
		$t->qs('#'.\dashboard\DashboardUi::getColumnId($column))->outerHtml($dashboardUi->getColumn($data->eStructure, $column, $cells[$column], TRUE, $data->titles));
	}

});

/**
 * Le titre de la colonne renommée, seul : le reste de l'accueil ne lit pas ce nom.
 */
new JsonView('doUpdateTitle', function($data, AjaxTemplate $t) {

	$t->qs('#'.\dashboard\PreferenceUi::getColumnTitleId($data->column))->outerHtml(new \dashboard\PreferenceUi()->getColumnTitle($data->eStructure, $data->column, $data->titles));

});

/**
 * Le bloc lu sur la vue choisie, seul, et retiré comme par sa route quand il n'a plus rien à dire.
 */
new JsonView('doUpdateView', function($data, AjaxTemplate $t) {

	$node = $t->qs('#'.\dashboard\DashboardUi::getBlockId($data->block));

	if($data->entry === NULL) {
		$node->remove();
	} else {
		$node->outerHtml(new \dashboard\DashboardUi()->getBlock($data->eStructure, $data->block, $data->entry, NULL, $data->entry['column']));
	}

});
?>
