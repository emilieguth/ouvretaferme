<?php
new AdaptativeView('/@/journal/trames', function($data, StructureTemplate $t) {

	$t->nav = 'feature';
	$t->subNav = 'settings-accounting';

	$t->title = s("Les trames de saisie de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlJournal($data->eStructure).'/trames';

	$omnibox = $data->isPatternEmpty ? '' : new \journal\PatternUi()->getLibrarySearch($data->eStructure, $data->cPattern, $data->accounts, $data->accountNumber);

	$t->mainTitle = new \journal\PatternUi()->getLibraryTitle($data->eStructure, $data->isPatternEmpty === FALSE, $omnibox);

	if($data->isPatternEmpty) {
		echo new \journal\PatternUi()->getEmpty();
		return;
	}

	echo new \journal\PatternUi()->getLibrary($data->eStructure, $data->cPattern, $data->accountNumber);

});

new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \journal\PatternUi()->create($data->eStructure, $data->e);

});

new AdaptativeView('createFromOperations', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'operations';

	$t->title = ($data->refusal === NULL) ? s("Nouvelle trame") : s("Pas de trame à tirer de cette écriture");

	$t->mainTitle = new \journal\PatternUi()->getDraftTitle($data->eStructure, $data->eOperation, $data->origin, $data->refusal);

	if($data->refusal !== NULL) {

		echo new \journal\PatternUi()->getDraftRefusal($data->eStructure, $data->eOperation, $data->origin, $data->refusal);

		return;

	}

	echo new \journal\PatternUi()->createFromOperations($data->e, $data->cPatternLine, $data->hasVat, $data->eOperation, $data->origin);

});

new AdaptativeView('update', function($data, StructureTemplate $t) {

	$t->nav = 'feature';
	$t->subNav = 'settings-accounting';

	$t->title = s("Trame « {value} »", $data->e['name']);

	$t->mainTitle = new \journal\PatternUi()->getEditTitle($data->eStructure, $data->e);

	echo new \journal\PatternUi()->update($data->e, $data->cPatternLine, $data->hasVat);

});

new JsonView('query', function($data, AjaxTemplate $t) {

	$results = [];

	if($data->cCashflowSimilar->notEmpty()) {

		$results[] = [
			'type' => 'title',
			'itemHtml' => p("Opération similaire", "Opérations similaires", $data->cCashflowSimilar->count()),
		];

		foreach($data->cCashflowSimilar as $eCashflowSimilar) {
			$results[] = \journal\PatternUi::getSimilarAutocomplete($eCashflowSimilar);
		}

		$results[] = [
			'type' => 'title',
			'itemHtml' => s("Trames"),
		];

	}

	foreach($data->cPattern as $ePattern) {
		$results[] = \journal\PatternUi::getAutocomplete($ePattern, $data->search->get('thirdParty', new \thirdParty\ThirdParty()));
	}

	if($data->cPattern->empty()) {

		if($data->search->get('name')) {
			$message = s("Aucune trame ne correspond à « {value} ».", encode($data->search->get('name')));
		} else if($data->patternsActive === 0 and $data->patternsTotal > 0) {
			$message = s("Toutes vos trames sont désactivées.");
		} else if($data->patternsTotal > 0) {
			$message = s("Aucune de vos trames ne peut s'appliquer à cet exercice.");
		} else {
			$message = s("Vous n'avez pas encore de trame. Une trame rejoue une ventilation habituelle en un clic.");
		}

		$results[] = [
			'type' => 'title',
			'itemHtml' => $message,
		];

	} else if($data->patternsLeft > 0) {

		$results[] = [
			'type' => 'title',
			'itemHtml' => p("et {value} autre, tapez pour filtrer", "et {value} autres, tapez pour filtrer", $data->patternsLeft),
		];

	}

	$results[] = [
		'type' => 'link',
		'link' => \structure\StructureUi::urlJournal($data->eStructure).'/trames',
		'target' => '_blank',
		'itemHtml' => \Asset::icon('gear').' '.s("Gérer mes trames"),
	];

	$t->push('results', $results);

});

new JsonView('addLine', function($data, AjaxTemplate $t) {

	$t->qs('#pattern-line-list')->setAttribute('data-columns', $data->index + 1);
	$t->qs('#pattern-line-list')->setAttribute('style', '--columns-number:'.($data->index + 1));
	$t->qs('#pattern-line-list')->insertAdjacentHtml(
		'beforeend',
		new \journal\PatternUi()->getLineFields(new \util\FormUi(), $data->ePatternLine, $data->index, $data->hasVat)
	);
	$t->qs('#pattern-add-line')->setAttribute('post-index', $data->index + 1);
	$t->qs('.pattern-line-tabs .tabs-item')->innerHtml(\journal\OperationWriteUi::getCreateTabs(new \financialYear\FinancialYear(), $data->index + 1, $data->index));

	$t->js()->eval('JournalPattern.suggestAmountMode(qs(\'#pattern-line-list div.pattern-line[data-index="'.$data->index.'"]\')); JournalPattern.refreshLines()');

});

?>
