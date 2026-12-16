<?php
new AdaptativeView('/@/liasse-fiscale', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("La liasse fiscale {year} de {structure}", ['year' => $data->eFinancialYear->getLabel(), 'structure' => $data->eStructure['name']]);
	$t->canonical = \taxReturn\TaxReturnUi::url($data->eStructure, $data->eFinancialYear);

	Asset::css('vat', 'vat.css');
	Asset::css('taxReturn', 'taxReturn.css');

	$uiTaxReturn = new \taxReturn\TaxReturnUi();
	$uiDeposit = new \taxReturn\DepositUi();

	$isEmpty = $data->taxReturnData['isEmpty'];

	$t->mainTitle = $uiTaxReturn->getTitle($data->eStructure, $data->eFinancialYear, $uiDeposit->getState($data->eStructure, $data->eFinancialYear, $data->eDepositShown, $data->cDeposit),
		tools: $isEmpty ? '' : new \taxReturn\PdfUi()->getPdf($data->eStructure, $data->eFinancialYear, $data->eDepositShown),
		create: $isEmpty ? '' : $uiDeposit->getCreate($data->eStructure, $data->eFinancialYear, $data->eDepositShown)
	);

	if($isEmpty) {
		echo $uiTaxReturn->getEmpty();
		return;
	}

	echo '<div id="tax-return">';

		echo $uiTaxReturn->getDurations($data->eStructure, $data->eFinancialYear, $data->formShown, $data->months, $data->monthsPrevious, $data->taxReturnData['ancillary'], $data->isAncillaryWritable);
		echo $uiTaxReturn->getNotices($data->eFinancialYear, $data->formShown, $data->versionGap, $data->versionYear, $data->taxReturnData['ancillary']);

		// Une liasse déposée ne rappelle pas en tête les alertes confirmées au dépôt : elles restent dans sa photo
		if($data->eDepositShown->empty()) {
			echo new \taxReturn\ControlUi()->get($data->eStructure, $data->eFinancialYear, $data->taxReturnData['controls'], $data->taxReturnData['isToFillOpen'], $data->descriptions, $data->isWritable);
		} else {
			echo $uiDeposit->getWithdrawn($data->eStructure, $data->eFinancialYear, $data->eDepositShown, $data->cDeposit);
			echo $uiDeposit->getChanges($data->eFinancialYear, $data->eDepositShown);
		}
		echo $uiTaxReturn->getSheets($data->eStructure, $data->eFinancialYear, $data->taxReturnData, $data->associates, $data->descriptions, $data->isWritable);
		echo $uiTaxReturn->getUnclassified($data->eStructure, $data->eFinancialYear, $data->taxReturnData['taxReturn']['unclassified'], $data->descriptions);

	echo '</div>';

});

new JsonView('case', function($data, AjaxTemplate $t) {

	$uiTaxReturn = new \taxReturn\TaxReturnUi();

	foreach($data->codes as $code) {
		$t->qs('#tax-return-case-'.$code)->innerHtml($uiTaxReturn->getEntryRows($data->eStructure, $data->eFinancialYear, $code, $data->taxReturnData, TRUE));
	}

	$uiDeclaration = new \taxReturn\DeclarationUi();

	$generalExpenses = array_keys(\taxReturn\DeclarationLib::GENERAL_EXPENSES);

	foreach(array_diff(\taxReturn\DeclarationUi::getBodyCodes($data->declarationCodes), $generalExpenses) as $code) {
		$t->qs('#tax-return-case-'.$code)->innerHtml($uiDeclaration->getBodyRows($data->eStructure, $data->eFinancialYear, $code, $data->taxReturnData['declaration'], TRUE));
	}

	// Une saisie du cadre G peut le faire passer du tableau à la phrase « Néant », et inversement
	if(array_intersect($data->declarationCodes, $generalExpenses) !== []) {
		$t->qs('#tax-return-general-expenses')->outerHtml($uiDeclaration->getGeneralExpenses($data->eStructure, $data->eFinancialYear, $data->taxReturnData['declaration'], TRUE));
	}

	// Les parts du cadre F se calculent sur le résultat de la page 1, qu'une case à renseigner de l'incrément 1 ne touche pas
	if(
		$data->isResult and
		$data->taxReturnData['declaration']['isCompany']
	) {
		$t->qs('#tax-return-shares')->outerHtml(new \taxReturn\ShareUi()->getShares($data->eStructure, $data->eFinancialYear, \taxReturn\TaxReturnLib::FORM_2139, $data->taxReturnData['cAssociate'], $data->taxReturnData['shares'], TRUE));
	}

	// Toute case saisie ou vidée change les cases à renseigner, donc les contrôles
	$t->qs('#tax-return-controls')->outerHtml(new \taxReturn\ControlUi()->get($data->eStructure, $data->eFinancialYear, $data->taxReturnData['controls'], $data->taxReturnData['isToFillOpen'], $data->descriptions, TRUE));

});

new AdaptativeView('/@/liasse-fiscale:lines', function($data, PanelTemplate $t) {

	Asset::css('taxReturn', 'taxReturn.css');

	return new \taxReturn\LineUi()->getPanel($data->eStructure, $data->eFinancialYear, $data->group, $data->taxReturnData['result'], $data->isWritable, $data->case);

});

new AdaptativeView('createLine', function($data, PanelTemplate $t) {

	return new \taxReturn\LineUi()->create($data->eStructure, $data->eFinancialYear, $data->e);

});

new AdaptativeView('updateLine', function($data, PanelTemplate $t) {

	return new \taxReturn\LineUi()->update($data->eStructure, $data->eFinancialYear, $data->e);

});

new JsonView('updateLines', function($data, AjaxTemplate $t) {

	$uiTaxReturn = new \taxReturn\TaxReturnUi();
	$result = $data->taxReturnData['result'];

	$t->js()->closePanel('#panel-tax-return-line');

	$t->qs('#tax-return-lines-'.$data->group)->outerHtml(new \taxReturn\LineUi()->getLines($data->eStructure, $data->eFinancialYear, $data->group, $result, TRUE));

	// Le cadre C s'affiche aussi dans l'onglet du 2139-E, ouvert ou non sous le panneau
	if($data->group === \taxReturn\ResultLib::PROVISIONS) {
		$t->qs('#tax-return-provisions')->outerHtml(new \taxReturn\ProvisionUi()->getProvisions($data->eStructure, $data->eFinancialYear, $data->taxReturnData['provisions'], $data->taxReturnData['excess'], $result, TRUE));
	}

	foreach($data->codes as $code) {
		$t->qs('#tax-return-case-'.$code)->innerHtml($uiTaxReturn->getEntryRows($data->eStructure, $data->eFinancialYear, $code, $data->taxReturnData, TRUE));
	}

	$uiDeclaration = new \taxReturn\DeclarationUi();

	foreach(\taxReturn\DeclarationUi::getBodyCodes($data->declarationCodes) as $code) {
		$t->qs('#tax-return-case-'.$code)->innerHtml($uiDeclaration->getBodyRows($data->eStructure, $data->eFinancialYear, $code, $data->taxReturnData['declaration'], TRUE));
	}

	if($data->taxReturnData['declaration']['isCompany']) {
		$t->qs('#tax-return-shares')->outerHtml(new \taxReturn\ShareUi()->getShares($data->eStructure, $data->eFinancialYear, \taxReturn\TaxReturnLib::FORM_2139, $data->taxReturnData['cAssociate'], $data->taxReturnData['shares'], TRUE));
	}

	$t->qs('#tax-return-controls')->outerHtml(new \taxReturn\ControlUi()->get($data->eStructure, $data->eFinancialYear, $data->taxReturnData['controls'], $data->taxReturnData['isToFillOpen'], $data->descriptions, TRUE));

});

new AdaptativeView('createAssociate', function($data, PanelTemplate $t) {

	Asset::css('taxReturn', 'taxReturn.css');

	return new \taxReturn\AssociateUi()->create($data->eStructure, $data->eFinancialYear, $data->e, $data->accounts);

});

new AdaptativeView('updateAssociate', function($data, PanelTemplate $t) {

	Asset::css('taxReturn', 'taxReturn.css');

	return new \taxReturn\AssociateUi()->update($data->eStructure, $data->eFinancialYear, $data->e, $data->accounts);

});

new JsonView('updateAssociates', function($data, AjaxTemplate $t) {

	$associates = $data->associates;

	$t->js()->closePanel('#panel-tax-return-associate');

	$t->qs('#tax-return-associates')->outerHtml(new \taxReturn\AssociateUi()->getList($data->eStructure, $data->eFinancialYear, \taxReturn\TaxReturnLib::FORM_2139, $data->taxReturnData['cAssociate'], $associates['accounts'], $associates['cThirdPartyProposed'], $associates['eFinancialYearCopied'], TRUE));
	$t->qs('#tax-return-shares')->outerHtml(new \taxReturn\ShareUi()->getShares($data->eStructure, $data->eFinancialYear, \taxReturn\TaxReturnLib::FORM_2139, $data->taxReturnData['cAssociate'], $data->taxReturnData['shares'], TRUE));
	$t->qs('#tax-return-capital')->outerHtml(new \taxReturn\ShareUi()->getCapital($data->eStructure, $data->eFinancialYear, \taxReturn\TaxReturnLib::FORM_2139, $data->taxReturnData['capital'], TRUE));

	$t->qs('#tax-return-controls')->outerHtml(new \taxReturn\ControlUi()->get($data->eStructure, $data->eFinancialYear, $data->taxReturnData['controls'], $data->taxReturnData['isToFillOpen'], $data->descriptions, TRUE));

});

new JsonView('updateAssociates2143', function($data, AjaxTemplate $t) {

	$associates = $data->associates;
	$uiDeclaration = new \taxReturn\Declaration2143Ui();
	$declaration = $data->taxReturnData['declaration'];

	$t->js()->closePanel('#panel-tax-return-associate');

	$t->qs('#tax-return-associates')->outerHtml(new \taxReturn\AssociateUi()->getList($data->eStructure, $data->eFinancialYear, \taxReturn\TaxReturnLib::FORM_2143, $data->taxReturnData['cAssociate'], $associates['accounts'], $associates['cThirdPartyProposed'], $associates['eFinancialYearCopied'], TRUE));
	$t->qs('#tax-return-shares')->outerHtml(new \taxReturn\ShareUi()->getShares($data->eStructure, $data->eFinancialYear, \taxReturn\TaxReturnLib::FORM_2143, $data->taxReturnData['cAssociate'], $data->taxReturnData['shares'], TRUE));
	$t->qs('#tax-return-capital')->outerHtml($uiDeclaration->getCapital($data->eStructure, $data->eFinancialYear, $data->taxReturnData['capital'], TRUE));

	// L'abattement des fiches se recopie en XJ, puis en ligne e du 2143-SD, qui entre dans ses totaux
	$updates = new \taxReturn\Form2143Ui()->getFiscalUpdates($data->eStructure, $data->eFinancialYear, [\taxReturn\Form2143_2026Lib::RESULT_YOUNG_FARMER], $data->taxReturnData['result']);

	foreach($updates['inner'] as $selector => $html) {
		$t->qs($selector)->innerHtml($html);
	}

	foreach(\taxReturn\Declaration2143Ui::getBodyCodes($data->declarationCodes) as $code) {
		$t->qs('#tax-return-case-'.$code)->innerHtml($uiDeclaration->getBodyRows($data->eStructure, $data->eFinancialYear, $code, $declaration, TRUE));
	}

	$t->qs('#tax-return-controls')->outerHtml(new \taxReturn\Form2143ControlUi()->get($data->eStructure, $data->eFinancialYear, $data->taxReturnData['controls'], $data->taxReturnData['isToFillOpen'], $data->descriptions, TRUE));

});

new JsonView('updateAssociates2033', function($data, AjaxTemplate $t) {

	$associates = $data->associates;

	$t->js()->closePanel('#panel-tax-return-associate');

	$t->qs('#tax-return-associates')->outerHtml(new \taxReturn\AssociateUi()->getList($data->eStructure, $data->eFinancialYear, \taxReturn\TaxReturnLib::FORM_2065_2033, $data->taxReturnData['cAssociate'], $associates['accounts'], $associates['cThirdPartyProposed'], $associates['eFinancialYearCopied'], TRUE));
	$t->qs('#tax-return-capital')->outerHtml(new \taxReturn\ShareUi()->getCapital2033($data->taxReturnData['capital']));

	$uiForm2065 = new \taxReturn\Form2065Ui();
	$form2065 = $data->taxReturnData['form2065'];

	foreach(\taxReturn\Form2065_2026Lib::RESULT as $code) {
		$t->qs('#tax-return-case-'.$code)->innerHtml($uiForm2065->getBodyRows($data->eStructure, $data->eFinancialYear, $code, $form2065, TRUE));
	}

	if($form2065['isPartners']) {
		$t->qs('#tax-return-partners')->outerHtml($uiForm2065->getPartners($data->eStructure, $data->eFinancialYear, $form2065, $data->taxReturnData['cAssociate'], TRUE));
	}

	$t->qs('#tax-return-corporate-tax')->outerHtml(new \taxReturn\Form2033Ui()->getCorporateTax($data->eStructure, $data->eFinancialYear, $data->taxReturnData, TRUE));

	$t->qs('#tax-return-controls')->outerHtml(new \taxReturn\Form2033ControlUi()->get($data->eStructure, $data->eFinancialYear, $data->taxReturnData['controls'], $data->taxReturnData['isToFillOpen'], $data->descriptions, TRUE));

});

new AdaptativeView('createSubsidiary', function($data, PanelTemplate $t) {

	return new \taxReturn\SubsidiaryUi()->create($data->eStructure, $data->eFinancialYear, $data->e);

});

new AdaptativeView('updateSubsidiary', function($data, PanelTemplate $t) {

	return new \taxReturn\SubsidiaryUi()->update($data->eStructure, $data->eFinancialYear, $data->e);

});

new JsonView('updateSubsidiaries', function($data, AjaxTemplate $t) {

	$t->js()->closePanel('#panel-tax-return-subsidiary');

	$t->qs('#tax-return-subsidiaries')->outerHtml(new \taxReturn\SubsidiaryUi()->getList($data->eStructure, $data->eFinancialYear, $data->cSubsidiary, TRUE));

	if($data->isForm2033) {
		$t->qs('#tax-return-controls')->outerHtml(new \taxReturn\Form2033ControlUi()->get($data->eStructure, $data->eFinancialYear, $data->taxReturnData['controls'], $data->taxReturnData['isToFillOpen'], $data->descriptions, TRUE));
	}

});

new JsonView('updateShares', function($data, AjaxTemplate $t) {

	$uiShare = new \taxReturn\ShareUi();

	$eAssociate = $data->taxReturnData['cAssociate'][$data->eAssociate['id']];
	$case = $data->taxReturnData['shares']['associates'][$eAssociate['id']][$data->code];

	foreach(\taxReturn\ShareUi::getColumns($data->code) as $column) {
		$t->qs('#'.\taxReturn\ShareUi::getCellId($eAssociate, $data->code, $column))
			->setAttribute('class', $uiShare->getCellClass($case, $column))
			->innerHtml($uiShare->getCellContent($data->eStructure, $data->eFinancialYear, $eAssociate, $data->code, $case, TRUE, $column));
	}

	$t->qs('#tax-return-shares-total')->innerHtml($uiShare->getTotalCells($data->eFinancialYear, $data->taxReturnData['shares']));

	$uiControl = $data->isForm2143 ? new \taxReturn\Form2143ControlUi() : new \taxReturn\ControlUi();

	$t->qs('#tax-return-controls')->outerHtml($uiControl->get($data->eStructure, $data->eFinancialYear, $data->taxReturnData['controls'], $data->taxReturnData['isToFillOpen'], $data->descriptions, TRUE));

});

new AdaptativeView('form2033', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("La liasse fiscale {year} de {structure}", ['year' => $data->eFinancialYear->getLabel(), 'structure' => $data->eStructure['name']]);
	$t->canonical = \taxReturn\TaxReturnUi::url($data->eStructure, $data->eFinancialYear);

	Asset::css('vat', 'vat.css');
	Asset::css('taxReturn', 'taxReturn.css');

	$uiForm = new \taxReturn\Form2033Ui();
	$uiDeposit = new \taxReturn\DepositUi();

	$isEmpty = $data->taxReturnData['isEmpty'];

	$t->mainTitle = $uiForm->getTitle($data->eStructure, $data->eFinancialYear, $uiDeposit->getState($data->eStructure, $data->eFinancialYear, $data->eDepositShown, $data->cDeposit),
		tools: $isEmpty ? '' : new \taxReturn\PdfUi()->getPdf($data->eStructure, $data->eFinancialYear, $data->eDepositShown),
		create: $isEmpty ? '' : $uiDeposit->getCreate($data->eStructure, $data->eFinancialYear, $data->eDepositShown, $data->eDepositSend)
	);

	if($isEmpty) {
		echo $uiForm->getEmpty();
		return;
	}

	echo '<div id="tax-return">';

		echo $uiForm->getDurations($data->eStructure, $data->eFinancialYear, $data->formShown, $data->months, $data->monthsPrevious, $data->ancillaryShown, FALSE);
		echo $uiForm->getNotices($data->eFinancialYear, $data->formShown, $data->versionGap, $data->versionYear, $data->ancillaryShown);

		// Une liasse déposée ne rappelle pas en tête les alertes confirmées au dépôt : elles restent dans sa photo
		if($data->eDepositShown->empty()) {
			echo new \taxReturn\Form2033ControlUi()->get($data->eStructure, $data->eFinancialYear, $data->taxReturnData['controls'], $data->taxReturnData['isToFillOpen'], $data->descriptions, $data->isWritable);
		} else {
			echo $uiDeposit->getWithdrawn($data->eStructure, $data->eFinancialYear, $data->eDepositShown, $data->cDeposit);
			echo $uiDeposit->getChanges($data->eFinancialYear, $data->eDepositShown);
		}

		echo $uiForm->getTaxReturn($data->eStructure, $data->eFinancialYear, $data->taxReturnData, $data->associates, $data->descriptions, $data->isWritable);
		echo $uiForm->getUnclassified($data->eStructure, $data->eFinancialYear, $data->taxReturnData['taxReturn']['unclassified'], $data->descriptions);
	echo '</div>';

});

new JsonView('caseForm2033', function($data, AjaxTemplate $t) {

	$uiForm = new \taxReturn\Form2033Ui();

	foreach($data->codes as $code) {
		$t->qs('#tax-return-case-'.$code)->innerHtml($uiForm->getEntryRows($data->eStructure, $data->eFinancialYear, $code, $data->taxReturnData, TRUE));
	}

	$uiForm2065 = new \taxReturn\Form2065Ui();

	foreach($data->codes2065 as $code) {
		$t->qs('#tax-return-case-'.$code)->innerHtml($uiForm2065->getBodyRows($data->eStructure, $data->eFinancialYear, $code, $data->taxReturnData['form2065'], TRUE));
	}

	if($data->isCorporateTaxChanged) {
		$t->qs('#tax-return-corporate-tax')->outerHtml($uiForm->getCorporateTax($data->eStructure, $data->eFinancialYear, $data->taxReturnData, TRUE));
	}

	// Toute case saisie ou vidée change les cases à renseigner, donc les contrôles
	$t->qs('#tax-return-controls')->outerHtml(new \taxReturn\Form2033ControlUi()->get($data->eStructure, $data->eFinancialYear, $data->taxReturnData['controls'], $data->taxReturnData['isToFillOpen'], $data->descriptions, TRUE));

});

new AdaptativeView('form2143', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("La liasse fiscale {year} de {structure}", ['year' => $data->eFinancialYear->getLabel(), 'structure' => $data->eStructure['name']]);
	$t->canonical = \taxReturn\TaxReturnUi::url($data->eStructure, $data->eFinancialYear);

	Asset::css('vat', 'vat.css');
	Asset::css('taxReturn', 'taxReturn.css');

	$uiForm = new \taxReturn\Form2143Ui();
	$uiDeposit = new \taxReturn\DepositUi();

	$isEmpty = $data->taxReturnData['isEmpty'];

	$t->mainTitle = $uiForm->getTitle($data->eStructure, $data->eFinancialYear, $uiDeposit->getState($data->eStructure, $data->eFinancialYear, $data->eDepositShown, $data->cDeposit),
		tools: $isEmpty ? '' : new \taxReturn\PdfUi()->getPdf($data->eStructure, $data->eFinancialYear, $data->eDepositShown),
		create: $isEmpty ? '' : $uiDeposit->getCreate($data->eStructure, $data->eFinancialYear, $data->eDepositShown, $data->eDepositSend)
	);

	if($isEmpty) {
		echo $uiForm->getEmpty();
		return;
	}

	echo '<div id="tax-return">';

		echo $uiForm->getDurations($data->eStructure, $data->eFinancialYear, $data->formShown, $data->months, $data->monthsPrevious, $data->taxReturnData['ancillary'], $data->isAncillaryWritable);
		echo $uiForm->getNotices($data->eFinancialYear, $data->formShown, $data->versionGap, $data->versionYear, $data->taxReturnData['ancillary']);

		// Une liasse déposée ne rappelle pas en tête les alertes confirmées au dépôt : elles restent dans sa photo
		if($data->eDepositShown->empty()) {
			echo new \taxReturn\Form2143ControlUi()->get($data->eStructure, $data->eFinancialYear, $data->taxReturnData['controls'], $data->taxReturnData['isToFillOpen'], $data->descriptions, $data->isWritable);
		} else {
			echo $uiDeposit->getWithdrawn($data->eStructure, $data->eFinancialYear, $data->eDepositShown, $data->cDeposit);
			echo $uiDeposit->getChanges($data->eFinancialYear, $data->eDepositShown);
		}

		echo $uiForm->getSheets($data->eStructure, $data->eFinancialYear, $data->taxReturnData, $data->associates, $data->descriptions, $data->isWritable);
		echo $uiForm->getUnclassified($data->eStructure, $data->eFinancialYear, $data->taxReturnData['taxReturn']['unclassified'], $data->descriptions);
	echo '</div>';

});

// Les cases de la 2079-BIO et de la 2069-RCI ne changent qu'elles, ni les autres feuillets ni les contrôles, qui ne les
// lisent pas
new JsonView('caseCredit', function($data, AjaxTemplate $t) {

	$uiCredit = new \taxReturn\CreditUi();

	$t->qs('#tax-return-credit-bio')->outerHtml($uiCredit->getBio($data->eStructure, $data->eFinancialYear, $data->credit, TRUE));
	$t->qs('#tax-return-credit-rci')->outerHtml($uiCredit->getRci($data->eStructure, $data->eFinancialYear, $data->credit, TRUE));

});

new JsonView('caseForm2143', function($data, AjaxTemplate $t) {

	$uiForm = new \taxReturn\Form2143Ui();

	// Une exportation change la colonne France et les totaux de sa ligne, une réévaluation les acquisitions de la sienne,
	// un virement ses sorties, une provision saisie la ligne de comptes d'où elle se retire et une échéance de la 2150 la
	// part à un an au plus : leur cadre se redessine avec ses totaux, et ceux de la 2150 avec les renvois qu'ils portent
	// au bilan
	if(in_array($data->code, array_column(\taxReturn\Form2143_2026Lib::SALES, 1), TRUE)) {
		$t->qs('#tax-return-sales')->innerHtml($uiForm->getSales($data->eStructure, $data->eFinancialYear, $data->taxReturnData['taxReturn'], $data->taxReturnData['sales'], $data->taxReturnData['toFill'], TRUE));
	} else if(in_array($data->code, \taxReturn\Form2143_2026Lib::FIXED_ASSETS_REVALUATIONS, TRUE)) {
		$t->qs('#tax-return-fixed-assets-increases')->outerHtml($uiForm->getFixedAssetsIncreases($data->eStructure, $data->eFinancialYear, $data->taxReturnData['assets'], $data->taxReturnData['toFill'], TRUE));
	} else if(in_array($data->code, \taxReturn\Form2143_2026Lib::FIXED_ASSETS_TRANSFERS, TRUE)) {
		$t->qs('#tax-return-fixed-assets-decreases')->outerHtml($uiForm->getFixedAssetsDecreases($data->eStructure, $data->eFinancialYear, $data->taxReturnData['assets'], $data->taxReturnData['toFill'], TRUE));
	} else if(in_array($data->code, \taxReturn\Form2143_2026Lib::PROVISIONS_ENTRIES, TRUE)) {
		$t->qs('#tax-return-provisions2149')->outerHtml($uiForm->getProvisionsTable($data->eStructure, $data->eFinancialYear, $data->taxReturnData['provisions'], $data->taxReturnData['toFill'], TRUE));
	} else if(in_array($data->code, \taxReturn\Form2143_2026Lib::RECEIVABLES_ENTRIES, TRUE)) {
		$t->qs('#tax-return-receivables2150')->outerHtml($uiForm->getReceivablesTable($data->eStructure, $data->eFinancialYear, $data->taxReturnData['debts'], $data->taxReturnData['toFill'], TRUE));
		$t->qs('#tax-return-notes2144')->outerHtml($uiForm->getDebtsNotes2144($data->eFinancialYear, $data->taxReturnData['debts']));
	} else if(in_array($data->code, \taxReturn\Form2143_2026Lib::DEBTS_ENTRIES, TRUE)) {
		$t->qs('#tax-return-debts2150')->outerHtml($uiForm->getDebtsTable($data->eStructure, $data->eFinancialYear, $data->taxReturnData['debts'], $data->taxReturnData['toFill'], TRUE));
		$t->qs('#tax-return-notes2145')->outerHtml($uiForm->getDebtsNotes2145($data->eFinancialYear, $data->taxReturnData['debts']));
	} else if(
		$data->isResult === FALSE and
		$data->isDetails === FALSE and
		$data->isDeclaration === FALSE
	) {
		$t->qs('#tax-return-case-'.$data->code)->innerHtml($uiForm->getEntryRows($data->eStructure, $data->eFinancialYear, $data->code, $data->taxReturnData, TRUE));
	}

	$updates = $uiForm->getFiscalUpdates($data->eStructure, $data->eFinancialYear, $data->codes2151, $data->taxReturnData['result']);

	foreach($updates['outer'] as $selector => $html) {
		$t->qs($selector)->outerHtml($html);
	}

	foreach($updates['inner'] as $selector => $html) {
		$t->qs($selector)->innerHtml($html);
	}

	foreach($uiForm->getDetailsUpdates($data->eStructure, $data->eFinancialYear, $data->codesDetails, $data->taxReturnData['details']) as $selector => $html) {
		$t->qs($selector)->innerHtml($html);
	}

	$uiDeclaration = new \taxReturn\Declaration2143Ui();
	$declaration = $data->taxReturnData['declaration'];

	foreach(array_diff(\taxReturn\Declaration2143Ui::getBodyCodes($data->declarationCodes), \taxReturn\Form2143_2026Lib::SHARED) as $code) {
		$t->qs('#tax-return-case-'.$code)->innerHtml($uiDeclaration->getBodyRows($data->eStructure, $data->eFinancialYear, $code, $declaration, TRUE));
	}

	// Le cadre D ne s'affiche qu'à une entreprise individuelle, et une saisie peut le faire passer du tableau à la
	// phrase « Néant », et inversement
	if(
		$declaration['isCompany'] === FALSE and
		array_intersect($data->declarationCodes, \taxReturn\Form2143_2026Lib::SHARED) !== []
	) {
		$t->qs('#tax-return-general-expenses')->outerHtml($uiDeclaration->getGeneralExpenses($data->eStructure, $data->eFinancialYear, $declaration, TRUE));
	}

	// Les parts du cadre C se calculent sur les lignes du 2143-SD
	if(
		$declaration['isCompany'] and
		$data->declarationCodes !== []
	) {
		$t->qs('#tax-return-shares')->outerHtml(new \taxReturn\ShareUi()->getShares($data->eStructure, $data->eFinancialYear, \taxReturn\TaxReturnLib::FORM_2143, $data->taxReturnData['cAssociate'], $data->taxReturnData['shares'], TRUE));
	}

	// Toute case saisie ou vidée change les cases à renseigner, donc les contrôles
	$t->qs('#tax-return-controls')->outerHtml(new \taxReturn\Form2143ControlUi()->get($data->eStructure, $data->eFinancialYear, $data->taxReturnData['controls'], $data->taxReturnData['isToFillOpen'], $data->descriptions, TRUE));

});

new JsonView('updatePartner', function($data, AjaxTemplate $t) {

	$t->qs('#tax-return-partner-'.$data->eAssociate['id'].'-'.$data->code)->outerHtml(new \taxReturn\Form2065Ui()->getPartnerCell($data->eStructure, $data->eFinancialYear, $data->taxReturnData['cAssociate'][$data->eAssociate['id']], $data->code, $data->taxReturnData['form2065']['partners'][$data->eAssociate['id']][$data->code], TRUE));

});

new JsonView('linesForm2033', function($data, AjaxTemplate $t) {

	$uiForm = new \taxReturn\Form2033Ui();

	$t->js()->closePanel('#panel-tax-return-line');

	$t->qs('#tax-return-provisions2033')->outerHtml($uiForm->getNotDeductible($data->eStructure, $data->eFinancialYear, $data->taxReturnData, TRUE));

	foreach($data->codes as $code) {
		$t->qs('#tax-return-case-'.$code)->innerHtml($uiForm->getEntryRows($data->eStructure, $data->eFinancialYear, $code, $data->taxReturnData, TRUE));
	}

	$uiForm2065 = new \taxReturn\Form2065Ui();

	foreach(\taxReturn\Form2065_2026Lib::RESULT as $code) {
		$t->qs('#tax-return-case-'.$code)->innerHtml($uiForm2065->getBodyRows($data->eStructure, $data->eFinancialYear, $code, $data->taxReturnData['form2065'], TRUE));
	}

	$t->qs('#tax-return-corporate-tax')->outerHtml($uiForm->getCorporateTax($data->eStructure, $data->eFinancialYear, $data->taxReturnData, TRUE));

	$t->qs('#tax-return-controls')->outerHtml(new \taxReturn\Form2033ControlUi()->get($data->eStructure, $data->eFinancialYear, $data->taxReturnData['controls'], $data->taxReturnData['isToFillOpen'], $data->descriptions, TRUE));

});

new JsonView('linesForm2143', function($data, AjaxTemplate $t) {

	$uiForm = new \taxReturn\Form2143Ui();

	$t->js()->closePanel('#panel-tax-return-line');

	$t->qs('#'.\taxReturn\LineUi::getLinesId($data->group, $data->case))->outerHtml(new \taxReturn\LineUi()->getLines($data->eStructure, $data->eFinancialYear, $data->group, $data->taxReturnData['result'], TRUE, $data->case));

	foreach($uiForm->getFiscalUpdates($data->eStructure, $data->eFinancialYear, $data->codes, $data->taxReturnData['result'])['inner'] as $selector => $html) {
		$t->qs($selector)->innerHtml($html);
	}

	foreach($uiForm->getDetailsUpdates($data->eStructure, $data->eFinancialYear, $data->codesDetails, $data->taxReturnData['details']) as $selector => $html) {
		$t->qs($selector)->innerHtml($html);
	}

	// La 2151 se recopie aux lignes 1, 3 et 7 du 2143-SD, dont le cadre C répartit le résultat
	$uiDeclaration = new \taxReturn\Declaration2143Ui();

	foreach(\taxReturn\Declaration2143Ui::getBodyCodes($data->declarationCodes) as $code) {
		$t->qs('#tax-return-case-'.$code)->innerHtml($uiDeclaration->getBodyRows($data->eStructure, $data->eFinancialYear, $code, $data->taxReturnData['declaration'], TRUE));
	}

	if($data->taxReturnData['declaration']['isCompany']) {
		$t->qs('#tax-return-shares')->outerHtml(new \taxReturn\ShareUi()->getShares($data->eStructure, $data->eFinancialYear, \taxReturn\TaxReturnLib::FORM_2143, $data->taxReturnData['cAssociate'], $data->taxReturnData['shares'], TRUE));
	}

	$t->qs('#tax-return-controls')->outerHtml(new \taxReturn\Form2143ControlUi()->get($data->eStructure, $data->eFinancialYear, $data->taxReturnData['controls'], $data->taxReturnData['isToFillOpen'], $data->descriptions, TRUE));

});

new AdaptativeView('microCorporate', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("La liasse fiscale {year} de {structure}", ['year' => $data->eFinancialYear->getLabel(), 'structure' => $data->eStructure['name']]);
	$t->canonical = \taxReturn\TaxReturnUi::url($data->eStructure, $data->eFinancialYear);

	$uiTaxReturn = new \taxReturn\TaxReturnUi();

	$t->mainTitle = $uiTaxReturn->getTitle($data->eStructure, $data->eFinancialYear, new \taxReturn\DepositUi()->getState($data->eStructure, $data->eFinancialYear, new \taxReturn\Deposit(), new Collection()));

	echo $uiTaxReturn->getMicroCorporate($data->eStructure, $data->eFinancialYear, $data->canUpdate);

});

new AdaptativeView('gate', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("La liasse fiscale {year} de {structure}", ['year' => $data->eFinancialYear->getLabel(), 'structure' => $data->eStructure['name']]);
	$t->canonical = \taxReturn\TaxReturnUi::url($data->eStructure, $data->eFinancialYear);

	$uiTaxReturn = new \taxReturn\TaxReturnUi();

	$t->mainTitle = $uiTaxReturn->getTitle($data->eStructure, $data->eFinancialYear, new \taxReturn\DepositUi()->getState($data->eStructure, $data->eFinancialYear, new \taxReturn\Deposit(), new Collection()));

	echo $uiTaxReturn->getGate($data->eStructure, $data->eFinancialYear, $data->eConfiguration, $data->isIncomeTaxMissing, $data->isHasVatMissing, $data->isAncillaryMissing, $data->isGateWritable);

});

new AdaptativeView('ancillaryCorporate', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("La liasse fiscale {year} de {structure}", ['year' => $data->eFinancialYear->getLabel(), 'structure' => $data->eStructure['name']]);
	$t->canonical = \taxReturn\TaxReturnUi::url($data->eStructure, $data->eFinancialYear);

	$uiTaxReturn = new \taxReturn\TaxReturnUi();

	$t->mainTitle = $uiTaxReturn->getTitle($data->eStructure, $data->eFinancialYear, new \taxReturn\DepositUi()->getState($data->eStructure, $data->eFinancialYear, new \taxReturn\Deposit(), new Collection()));

	echo $uiTaxReturn->getAncillaryCorporate($data->eFinancialYear, $data->formCorporate);

});

new AdaptativeView('ancillaryIncomplete', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("La liasse fiscale {year} de {structure}", ['year' => $data->eFinancialYear->getLabel(), 'structure' => $data->eStructure['name']]);
	$t->canonical = \taxReturn\TaxReturnUi::url($data->eStructure, $data->eFinancialYear);

	$uiTaxReturn = new \taxReturn\TaxReturnUi();

	$t->mainTitle = $uiTaxReturn->getTitle($data->eStructure, $data->eFinancialYear, new \taxReturn\DepositUi()->getState($data->eStructure, $data->eFinancialYear, new \taxReturn\Deposit(), new Collection()));

	echo $uiTaxReturn->getAncillaryIncomplete($data->eFinancialYear, $data->threshold, $data->canWriteIncome, $data->canUpdateAssociates);

});

new AdaptativeView('/@/liasse-fiscale:updateAncillary', function($data, PanelTemplate $t) {

	return new \taxReturn\TaxReturnUi()->getUpdateAncillary($data->eStructure, $data->eFinancialYear);

});

new AdaptativeView('notProduced', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("La liasse fiscale {year} de {structure}", ['year' => $data->eFinancialYear->getLabel(), 'structure' => $data->eStructure['name']]);
	$t->canonical = \taxReturn\TaxReturnUi::url($data->eStructure, $data->eFinancialYear);

	$uiTaxReturn = new \taxReturn\TaxReturnUi();

	$t->mainTitle = $uiTaxReturn->getTitle($data->eStructure, $data->eFinancialYear, new \taxReturn\DepositUi()->getState($data->eStructure, $data->eFinancialYear, new \taxReturn\Deposit(), new Collection()));

	echo $uiTaxReturn->getNotProduced($data->eFinancialYear, $data->form);

});

new AdaptativeView('noReturn', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("La liasse fiscale {year} de {structure}", ['year' => $data->eFinancialYear->getLabel(), 'structure' => $data->eStructure['name']]);
	$t->canonical = \taxReturn\TaxReturnUi::url($data->eStructure, $data->eFinancialYear);

	$uiTaxReturn = new \taxReturn\TaxReturnUi();

	$t->mainTitle = $uiTaxReturn->getTitle($data->eStructure, $data->eFinancialYear, new \taxReturn\DepositUi()->getState($data->eStructure, $data->eFinancialYear, new \taxReturn\Deposit(), new Collection()));

	echo $uiTaxReturn->getNoReturn($data->eStructure, $data->eFinancialYear, $data->canUpdate);

});

new AdaptativeView('plan', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("La liasse fiscale {year} de {structure}", ['year' => $data->eFinancialYear->getLabel(), 'structure' => $data->eStructure['name']]);
	$t->canonical = \taxReturn\TaxReturnUi::url($data->eStructure, $data->eFinancialYear);

	$uiTaxReturn = new \taxReturn\TaxReturnUi();

	$t->mainTitle = $uiTaxReturn->getTitle($data->eStructure, $data->eFinancialYear, new \taxReturn\DepositUi()->getState($data->eStructure, $data->eFinancialYear, new \taxReturn\Deposit(), new Collection()));

	echo $uiTaxReturn->getPlan($data->eFinancialYear);

});

new AdaptativeView('/@/liasse-fiscale:detail', function($data, PanelTemplate $t) {

	$class = \taxReturn\TaxReturnUi::getClass($data->formShown);

	return new $class()->getDetail($data->eStructure, $data->eFinancialYear, $data->code, $data->taxReturn, $data->descriptions, $data->sums, $data->isCredit, $data->entry);

});
new AdaptativeView('/@/liasse-fiscale:detailResult', function($data, PanelTemplate $t) {

	return new \taxReturn\ResultUi()->getDetail($data->eStructure, $data->eFinancialYear, $data->code, $data->taxReturnData['result'], $data->taxReturnData['taxReturn']['cases'], $data->descriptions);

});

new AdaptativeView('/@/liasse-fiscale:detailExemption', function($data, PanelTemplate $t) {

	return new \taxReturn\ExemptionUi()->getDetail($data->eStructure, $data->eFinancialYear, $data->exemption, $data->taxReturnData['disposalTotals'], $data->taxReturnData['declaration']['cases'], $data->isWritable);

});

new AdaptativeView('/@/liasse-fiscale:detailLine', function($data, PanelTemplate $t) {

	return new \taxReturn\LineUi()->getDetail($data->eStructure, $data->eFinancialYear, $data->key, $data->disposals, $data->disposalTotals);

});

new AdaptativeView('detailDeferred', function($data, PanelTemplate $t) {

	return new \taxReturn\LineUi()->getDeferredDetail($data->eStructure, $data->eFinancialYear, $data->disposalTotals);

});

new AdaptativeView('detailLoss', function($data, PanelTemplate $t) {

	return new \taxReturn\LineUi()->getLossDetail($data->eStructure, $data->eFinancialYear, $data->key, $data->disposalTotals);

});

new AdaptativeView('detailOperatorDebit', function($data, PanelTemplate $t) {

	return new \taxReturn\LineUi()->getOperatorDebitDetail($data->eStructure, $data->eFinancialYear, $data->operatorDebit, $data->descriptions, $data->isForm2143);

});

new AdaptativeView('detailEntryReceivables', function($data, PanelTemplate $t) {

	return new \taxReturn\LineUi()->getEntryReceivablesDetail($data->eStructure, $data->eFinancialYear, $data->receivables, $data->descriptions, $data->isForm2143);

});

new AdaptativeView('detailMicroGrants', function($data, PanelTemplate $t) {

	return new \taxReturn\LineUi()->getMicroGrantsDetail($data->eStructure, $data->eFinancialYear, $data->grants, $data->isForm2143);

});

new AdaptativeView('detailGrantsLeft', function($data, PanelTemplate $t) {

	return new \taxReturn\LineUi()->getGrantsLeftDetail($data->eStructure, $data->eFinancialYear, $data->grantsLeft, $data->grantsLeftGap, $data->isForm2143);

});

new AdaptativeView('/@/liasse-fiscale:detailFixedAsset', function($data, PanelTemplate $t) {

	return new \taxReturn\FixedAssetUi()->getDetailFixedAsset($data->eStructure, $data->eFinancialYear, $data->accountLabel, $data->row, $data->column, $data->balances, $data->descriptions, $data->cAsset);

});

new AdaptativeView('/@/liasse-fiscale:detailDisposal', function($data, PanelTemplate $t) {

	return new \taxReturn\FixedAssetUi()->getDetailDisposal($data->eStructure, $data->eFinancialYear, $data->disposal, $data->isWritable, $data->isForm2143);

});

new JsonView('updateDisposals', function($data, AjaxTemplate $t) {

	$uiTaxReturn = new \taxReturn\TaxReturnUi();

	$t->js()->closePanel('#panel-tax-return-detail');

	$t->qs('#tax-return-disposals')->outerHtml(new \taxReturn\FixedAssetUi()->getDisposals($data->eStructure, $data->eFinancialYear, $data->taxReturnData['disposals'], $data->taxReturnData['disposalTotals']));

	foreach($data->codes as $code) {
		$t->qs('#tax-return-case-'.$code)->innerHtml($uiTaxReturn->getEntryRows($data->eStructure, $data->eFinancialYear, $code, $data->taxReturnData, TRUE));
	}

	$uiDeclaration = new \taxReturn\DeclarationUi();

	foreach(\taxReturn\DeclarationUi::getBodyCodes($data->declarationCodes) as $code) {
		$t->qs('#tax-return-case-'.$code)->innerHtml($uiDeclaration->getBodyRows($data->eStructure, $data->eFinancialYear, $code, $data->taxReturnData['declaration'], TRUE));
	}

	if($data->taxReturnData['declaration']['isCompany']) {
		$t->qs('#tax-return-shares')->outerHtml(new \taxReturn\ShareUi()->getShares($data->eStructure, $data->eFinancialYear, \taxReturn\TaxReturnLib::FORM_2139, $data->taxReturnData['cAssociate'], $data->taxReturnData['shares'], TRUE));
	}

	$t->qs('#tax-return-controls')->outerHtml(new \taxReturn\ControlUi()->get($data->eStructure, $data->eFinancialYear, $data->taxReturnData['controls'], $data->taxReturnData['isToFillOpen'], $data->descriptions, TRUE));

});

new JsonView('updateDisposals2143', function($data, AjaxTemplate $t) {

	$t->js()->closePanel('#panel-tax-return-detail');

	$uiForm = new \taxReturn\Form2143Ui();

	$t->qs('#tax-return-disposals2152')->outerHtml($uiForm->getDisposals($data->eStructure, $data->eFinancialYear, $data->taxReturnData['disposals']));

	// Une cession fait varier la section B de la 2151 jusqu'au résultat, le cadre des travailleurs indépendants de la
	// 2151-ter, et le 2143-SD, dont le cadre C répartit le résultat
	$updates = $uiForm->getFiscalUpdates($data->eStructure, $data->eFinancialYear, $data->codes2151, $data->taxReturnData['result']);

	foreach($updates['outer'] as $selector => $html) {
		$t->qs($selector)->outerHtml($html);
	}

	foreach($updates['inner'] as $selector => $html) {
		$t->qs($selector)->innerHtml($html);
	}

	foreach($uiForm->getDetailsUpdates($data->eStructure, $data->eFinancialYear, $data->codesDetails, $data->taxReturnData['details']) as $selector => $html) {
		$t->qs($selector)->innerHtml($html);
	}

	$uiDeclaration = new \taxReturn\Declaration2143Ui();

	foreach(\taxReturn\Declaration2143Ui::getBodyCodes($data->declarationCodes) as $code) {
		$t->qs('#tax-return-case-'.$code)->innerHtml($uiDeclaration->getBodyRows($data->eStructure, $data->eFinancialYear, $code, $data->taxReturnData['declaration'], TRUE));
	}

	if($data->taxReturnData['declaration']['isCompany']) {
		$t->qs('#tax-return-shares')->outerHtml(new \taxReturn\ShareUi()->getShares($data->eStructure, $data->eFinancialYear, \taxReturn\TaxReturnLib::FORM_2143, $data->taxReturnData['cAssociate'], $data->taxReturnData['shares'], TRUE));
	}

	$t->qs('#tax-return-controls')->outerHtml(new \taxReturn\Form2143ControlUi()->get($data->eStructure, $data->eFinancialYear, $data->taxReturnData['controls'], $data->taxReturnData['isToFillOpen'], $data->descriptions, TRUE));

});

new AdaptativeView('/@/liasse-fiscale:detailShare', function($data, PanelTemplate $t) {

	return new \taxReturn\ShareUi()->getDetail($data->eStructure, $data->eFinancialYear, $data->formShown, $data->eAssociate, $data->code, $data->taxReturnData['shares']);

});

new AdaptativeView('/@/liasse-fiscale:detailProvision', function($data, PanelTemplate $t) {

	return new \taxReturn\ProvisionUi()->getDetail($data->eStructure, $data->eFinancialYear, $data->line, $data->accounts, $data->cases, $data->descriptions, $data->cows, $data->isForm2033);

});

new JsonView('updateProvisions', function($data, AjaxTemplate $t) {

	$t->qs('#tax-return-provisions')->outerHtml(new \taxReturn\ProvisionUi()->getProvisions($data->eStructure, $data->eFinancialYear, $data->taxReturnData['provisions'], $data->taxReturnData['excess'], $data->taxReturnData['result'], TRUE));
	$t->qs('#tax-return-controls')->outerHtml(new \taxReturn\ControlUi()->get($data->eStructure, $data->eFinancialYear, $data->taxReturnData['controls'], $data->taxReturnData['isToFillOpen'], $data->descriptions, TRUE));

});
new AdaptativeView('createDeposit', function($data, PanelTemplate $t) {

	return new \taxReturn\DepositUi()->create($data->eStructure, $data->eFinancialYear, $data->e, $data->controls, $data->descriptions);

});

new AdaptativeView('updateDeposit', function($data, PanelTemplate $t) {

	return new \taxReturn\DepositUi()->update($data->eStructure, $data->eFinancialYear, $data->e);

});
?>
