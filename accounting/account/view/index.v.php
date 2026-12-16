<?php
new AdaptativeView('index', function($data, StructureTemplate $t) {

	$t->nav = 'feature';
	$t->subNav = 'settings-accounting';

	$t->title = s("Tous les comptes de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlJournal($data->eStructure).'/';

	$t->mainTitle = new \account\AccountUi()->getManageTitle($data->eStructure, new \account\AccountUi()->getOmnibox($data->search, $data->cAccount->count()));

	if($data->eStructure['cFinancialYear']->count() > 1) {
		echo new \account\AccountUi()->getTabs($data->eStructure, $data->eStructure['cFinancialYear'], $data->eFinancialYearSelected);
	}
	echo new \account\AncillaryUi()->getMoves($data->cAncillaryMove);
	echo new \account\AccountUi()->list($data->eStructure, $data->eFinancialYearSelected, $data->cAccount, $data->cJournalCode);

});

new AdaptativeView('start', function($data, StructureTemplate $t) {

	$t->nav = 'feature';
	$t->subNav = 'settings-accounting';

	$t->title = s("Tous les comptes de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlJournal($data->eStructure).'/';

	$t->mainTitle = new \account\AccountUi()->getManageTitle($data->eStructure);

	echo new \account\AccountUi()->getStart($data->eStructure);

});

new JsonView('doQuick', function($data, AjaxTemplate $t) {

	$selector = '#'.\account\AccountUi::getCellId($data->e, $data->property);

	// Le contenu de la cellule, et non la cellule : un <td> analysé hors d'un tableau est retiré par le navigateur
	$t->qs($selector)->innerHtml(new \account\AccountUi()->getCell($data->eStructure, $data->e, $data->property));
	$t->js()->highlight([$selector]);

});

new JsonView('query', function($data, AjaxTemplate $t) {

	$results = [];

	if(GET('canHaveNoAccountOption', 'bool') === TRUE) {

		$results[] = \account\AccountUi::getAutocompleteWithout($data->eStructure);

	}

	$cAccountThirdParty = new Collection();
	$cAccountJournalCode = new Collection();
	$cAccountUsed = new Collection();
	$cAccountRegister = new Collection();
	$cAccountOthers = new Collection();

	foreach($data->cAccount as $eAccount) {
		if(($eAccount['isThirdParty'] ?? FALSE) === TRUE) {
			$cAccountThirdParty->append($eAccount);
		} else if(($eAccount['register'] ?? FALSE) === TRUE) {
			$cAccountRegister->append($eAccount);
		} else if($data->cAccountByJournalCode->notEmpty() and $data->cAccountByJournalCode->find(fn($e) => $e->is($eAccount))->notEmpty()) {
			$cAccountJournalCode->append($eAccount);
		} else if(($eAccount['used'] ?? FALSE) === TRUE) {
			$cAccountUsed->append($eAccount);
		} else {
			$cAccountOthers->append($eAccount);
		}
	}

	if($cAccountThirdParty->notEmpty()) {

		$results[] = [
			'type' => 'title',
			'itemHtml' => '<div>'.s("Numéros de compte trouvés par le tiers").'</div>',
			'itemText' => s("Numéros de compte trouvés par le tiers"),
		];

		foreach($cAccountThirdParty as $eAccount) {
			$results[] = \account\AccountUi::getAutocomplete($data->eStructure, $eAccount, $data->search);
		}

	}

	if($cAccountRegister->notEmpty()) {

		$results[] = [
			'type' => 'title',
			'itemHtml' => '<div>'.s("Numéros de compte déjà utilisés dans ce cahier de caisse").'</div>',
			'itemText' => s("Numéros de compte déjà utilisés dans ce cahier de caisse"),
		];

		foreach($cAccountRegister as $eAccount) {
			$results[] = \account\AccountUi::getAutocomplete($data->eStructure, $eAccount, $data->search);
		}
	}

	if($cAccountJournalCode->notEmpty()) {

		$results[] = [
			'type' => 'title',
			'itemHtml' => '<div>'.s("Numéros de compte pour ce journal").'</div>',
			'itemText' => s("Numéros de compte pour ce journal)"),
		];

		foreach($cAccountJournalCode as $eAccount) {
			$results[] = \account\AccountUi::getAutocomplete($data->eStructure, $eAccount, $data->search);
		}
	}

	if($cAccountUsed->notEmpty()) {

		$results[] = [
			'type' => 'title',
			'itemHtml' => '<div>'.s("Numéros de compte déjà utilisés (par numéro puis ordre décroissant d'utilisation)").'</div>',
			'itemText' => s("Numéros de compte déjà utilisés (par numéro puis ordre décroissant d'utilisation)"),
		];

		foreach($cAccountUsed as $eAccount) {
			$results[] = \account\AccountUi::getAutocomplete($data->eStructure, $eAccount, $data->search);
		}
	}

	if($cAccountOthers->notEmpty()) {

		if($cAccountThirdParty->empty() and $cAccountUsed->empty()) {
			$text = s("Tous les numéros de compte");
		} else {
			$text = s("Tous les autres numéros de compte");
		}

		$results[] = [
			'type' => 'title',
			'itemHtml' => '<div>'.$text.'</div>',
			'itemText' => $text,
		];

		foreach($cAccountOthers as $eAccount) {
			$results[] = \account\AccountUi::getAutocomplete($data->eStructure, $eAccount, $data->search);
		}

	}

	foreach($data->cAccountNature as $eAccount) {
		$results[] = \account\AccountUi::getAutocomplete($data->eStructure, $eAccount, $data->search, $data->natures[$eAccount['class']]);
	}

	if(isset($data->eStructure['eFinancialYear']) and $data->eStructure['eFinancialYear']->notEmpty() and $data->eStructure['eFinancialYear']->isCashReceipts() === FALSE) {
		$results[] = \account\AccountUi::getAutocompleteCreate($data->eStructure);
	}

	$t->push('results', $results);

});

new JsonView('queryLabel', function($data, AjaxTemplate $t) {

	$results = array_map(function($label) use ($data) { return \account\AccountUi::getAutocompleteLabel(POST('query'), $data->eStructure, $label); }, $data->labels);

	$t->push('results', $results);

});

new AdaptativeView('create', function($data, PanelTemplate $t) {

	$data->e['eStructure'] = $data->eStructure;
	return new \account\AccountUi()->create($data->eStructure, $data->e);

});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	$data->e['eStructure'] = $data->eStructure;
	return new \account\AccountUi()->update($data->eStructure, $data->e);

});

new AdaptativeView('doUpdate', function($data, AjaxTemplate $t) {

	$t->qs('#panel-account-create')->replacePanel(new \account\AccountUi()->update($data->eStructure, $data->e));

	$selectors = [];

	// Le contenu de la cellule, et non la cellule : un <td> analysé hors d'un tableau est retiré par le navigateur
	foreach(\account\AccountUi::getPropertiesRepainted($data->propertiesChanged) as $property) {
		$selector = '#'.\account\AccountUi::getCellId($data->e, $property);
		$t->qs($selector)->innerHtml(new \account\AccountUi()->getCell($data->eStructure, $data->e, $property));
		$selectors[] = $selector;
	}

	if(in_array('status', $data->propertiesChanged)) {
		if($data->e['status'] === \account\Account::ACTIVE) {
			$t->qs('#'.\account\AccountUi::getLineId($data->e))->removeClass('tr-disabled');
		} else {
			$t->qs('#'.\account\AccountUi::getLineId($data->e))->addClass('tr-disabled');
		}
	}

	$t->js()->highlight($selectors);

});
?>
