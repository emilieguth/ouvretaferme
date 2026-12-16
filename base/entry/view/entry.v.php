<?php
new JsonView('read', function($data, AjaxTemplate $t) {

	$t->push('results', \entry\EntryUi::getResults($data->eStructure, $data->reading, $data->cElement, $data->intentions, $data->cAction, $data->completion, $data->receipt, $data->attach, $data->typed, $data->search, $data->cElementClose, $data->retyped));
	$t->push('entry', \entry\EntryUi::getEntry($data->reading, $data->completion, $data->receipt, $data->pad, $data->hint, $data->search));

});

/**
 * Les instructions de l'accueil, communes à l'écriture et à l'annulation faites depuis le « + » sur son écran :
 * `HomeLib::getChange()` a décidé en PHP de ce qui se redessine, elles s'appliquent telles quelles. Les
 * colonnes rendues entières se reposent en fin d'accueil, où elles sont toujours, et s'y posent aussi
 * quand l'accueil n'en avait pas encore. La file n'a qu'une tuile, qui se trouve par sa classe.
 */
$writeHome = function(AjaxTemplate $t, \structure\Structure $eStructure, array $change): void {

	$uiDashboard = new \dashboard\DashboardUi();

	if($change['columns'] !== NULL) {

		$t->qs('#dashboard > .dashboard-columns')->remove();
		$t->qs('#dashboard')->insertAdjacentHtml('beforeend', $uiDashboard->getColumns($eStructure, $change['columns']['blocks'], $change['columns']['contributions'], $change['columns']['queue'], titles: $change['columns']['titles']));

		return;

	}

	if($change['queue'] !== NULL) {
		$t->qs('#dashboard .dashboard-queue')->outerHtml($uiDashboard->getQueue($eStructure, $change['queue']));
	}

	foreach($change['replace'] as $block => $entry) {
		$t->qs('#'.\dashboard\DashboardUi::getBlockId($block))->outerHtml($uiDashboard->getBlock($eStructure, $block, $entry, column: $entry['column']));
	}

	foreach($change['remove'] as $block) {
		$t->qs('#'.\dashboard\DashboardUi::getBlockId($block))->remove();
	}

};

/**
 * L'écriture pose sa pastille, puis, faite depuis l'accueil, les blocs qu'elle y change (`HomeLib::getChange()`).
 * La pastille vient en tête : elle part de la ligne de confirmation, qu'elle mesure à son arrivée, et
 * les instructions s'appliquent dans l'ordre. `written` dit au champ que l'écriture a eu lieu :
 * `Ajax.Query` résout aussi une réponse en erreur, le champ ne se vide que sur celle-ci.
 *
 * La pastille et l'événement sont ceux de l'intention écrite (`IntentionUi`).
 */
new JsonView('doWrite', function($data, AjaxTemplate $t) use($writeHome) {

	$reading = $data->reading;
	/** @var class-string<\entry\IntentionUi> $ui */
	$ui = \entry\EntryUi::getIntentions()[$reading['intention']];

	$t->js()->toast(...$ui::getWriteToast($reading), undo: \entry\EntryUi::getUndo($data->eStructure, $reading['undo']), from: \entry\EntryUi::TOAST_FROM, key: \entry\EntryUi::TOAST_KEY);

	if($data->homeChange !== NULL) {
		$writeHome($t, $data->eStructure, $data->homeChange);
	}

	$t->push('written', TRUE);
	$t->push('event', $ui::getWriteEvent($data->eStructure, $reading));

	// Le jour dit reste en jeton pour la saisie suivante : une série de récoltes de la veille ne le
	// redit pas à chaque ligne.
	$t->push('date', ($data->date === NULL) ? NULL : ['value' => $data->date, 'label' => \entry\DateComplementUi::getToken($data->date)]);

	// La personne dont le temps s'est écrit reste avec lui : la journée d'une autre se saisit d'affilée.
	$t->push('user', \entry\TimeIntentionUi::getUserToken($reading['eUser']));

	// Le verbe reste aussi, et l'objet écrit fait proposer la suite (`IntentionLib::getAgain()`), sous ce verbe
	// seulement : l'id d'un client ou d'une intervention ne désigne pas une espèce.
	$t->push('intention', $reading['intention']);
	$t->push('again', $reading['object']->empty() ? NULL : $reading['intention'].':'.$reading['object']['id']);

});

new JsonView('doCancel', function($data, AjaxTemplate $t) use($writeHome) {

	if($data->homeChange !== NULL) {
		$writeHome($t, $data->eStructure, $data->homeChange);
	}

	/** @var class-string<\entry\IntentionUi> $ui */
	$ui = \entry\EntryUi::getIntentions()[$data->intention];

	$t->push('cancelled', $ui::getCancelEvent($data->eStructure, $data->cancellation));

	$t->js()->toast(...$ui::getCancelToast($data->cancellation));

});
?>
