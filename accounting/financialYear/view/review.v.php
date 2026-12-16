<?php
new AdaptativeView('index', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("Revue manuelle de l'exercice {year} de {structure}", ['year' => \financialYear\FinancialYearUi::getYear($data->e), 'structure' => $data->eStructure['name']]);

	$t->mainTitle = new \financialYear\ReviewUi()->getTitle($data->eStructure, $data->e);

	echo new \financialYear\ReviewUi()->display($data->eStructure, $data->e, $data->cycles, $data->states, $data->summary, $data->isClosed, $data->questionOpened);

});

new AdaptativeView('hasVatGate', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("Revue manuelle de l'exercice {year} de {structure}", ['year' => \financialYear\FinancialYearUi::getYear($data->e), 'structure' => $data->eStructure['name']]);

	$t->mainTitle = new \financialYear\ReviewUi()->getTitle($data->eStructure, $data->e);

	echo new \financialYear\HasVatUi()->getGate($data->eStructure, $data->eFinancialYearHasVat, $data->eConfiguration, $data->gesture, $data->isHasVatWritable);

});

new AdaptativeView('question', function($data, PanelTemplate $t) {

	return new \financialYear\ReviewUi()->getQuestion($data->eStructure, $data->e, $data->questionKey, $data->question, $data->state, $data->accounts, $data->book, $data->isWritable, $data->loansLink, $data->loansAccrued);

});

new JsonView('doUpdate', function($data, AjaxTemplate $t) {

	$t->js()->closePanel('#panel-review-question');

	$t->qs('#review-progress')->outerHtml(new \financialYear\ReviewUi()->getProgress($data->summary, FALSE));
	$t->qs('#review-cycle-'.$data->cycle['cycle'])->outerHtml(new \financialYear\ReviewUi()->getCycle($data->eStructure, $data->e, $data->cycle, $data->states));

});
?>
