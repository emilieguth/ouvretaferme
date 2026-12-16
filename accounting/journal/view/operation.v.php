<?php
new AdaptativeView(['/@/journal/operation/{id}', '/journal/operation/'], function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'operations';

	$t->title = new \journal\OperationUi()->getTitle($data->e, $data->e['financialYear']);
	$t->canonical = \structure\StructureUi::urlJournal($data->eStructure).'/livre-journal';

	$t->mainTitle = new \journal\OperationReadUi()->getHeader($data->e);

	echo new \journal\OperationReadUi()->getSummary($data->e, $data->isExcludingVat);
	echo new \journal\OperationReadUi()->getUtil($data->e);
	echo new \journal\OperationReadUi()->getLinked($data->e);

});
new AdaptativeView('lock', function($data, PanelTemplate $t) {

	return new \journal\OperationWriteUi()->getLock($data->eStructure, $data->e, $data->cRegister);

});
new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \journal\OperationWriteUi()->getUpdate($data->eStructure, $data->eFinancialYear, $data->cOperation, $data->cPaymentMethod, $data->cJournalCode, $data->eCashflow, $data->e, $data->hasVat, $data->restrictsIntracomGoods, $data->withoutProof, $data->withoutProofFound, $data->proofUpload, $data->eOperationBearer, $data->eProofOperationRemovable);

});
new JsonView('doUpdate', function($data, AjaxTemplate $t) {

	// Objectif : permettre à l'utilisateur de faire page arrière sans se retrouver avec une 404.
	$t->js()->replaceHistory(\structure\StructureUi::urlConnected('/journal/operation:update').'&id='.$data->cOperation->first()['id']);
	$t->js()->location($data->url);

});

new AdaptativeView('delete', function($data, PanelTemplate $t) {

	return new \journal\OperationWriteUi()->getDelete($data->eStructure, $data->cOperation, $data->e, $data->assetAcquisitions);

});

new AdaptativeView('create', function($data, PanelTemplate $t) {

		return new \journal\OperationWriteUi()->create(
			$data->eStructure,
			$data->e,
			$data->eStructure['eFinancialYear'],
			$data->cPaymentMethod,
			$data->cJournalCode,
			$data->hasVat,
			$data->nextDocument,
			$data->restrictsIntracomGoods,
			$data->ePatternSelected,
			$data->cPatternOperation,
			$data->proofWriting,
			$data->isCommon,
			$data->proofUpload,
			$data->correction,
		);

});

new JsonView('checkProof', function($data, AjaxTemplate $t) {

	$t->qs('#journal-operation-proof [data-proof-chosen]')->innerHtml(new \journal\OperationWriteUi()->getProofChosen($data->proofName));

});

new AdaptativeView('updatePropertyCollection', function($data, PanelTemplate $t) {

	return new \journal\OperationWriteUi()->updatePropertyCollection($data->eStructure, $data->properties, $data->cOperation, $data->cJournalCode, $data->eOperationCommon);

});

new JsonView('selectThirdParty', function($data, AjaxTemplate $t) {

	$form = new \util\FormUi();
	$form->open('journal-operation-create');

	$index = $data->index;
	$suffix = '['.$index.']';
	$disabled = [];

	$eOperation = new \journal\Operation(['thirdParty' => $data->eThirdParty]);

	$t->qs('[data-wrapper="thirdParty'.$suffix.'"]')->innerHtml($form->dynamicField($eOperation, 'thirdParty'.$suffix, function($d) use($form, $index, $disabled, $suffix) {
		$d->autocompleteDispatch = '[data-third-party="'.$form->getId().'"][data-index="'.$index.'"]';
		$d->attributes['data-index'] = $index;
		if(in_array('thirdParty', $disabled) === TRUE) {
			$d->attributes['disabled'] = TRUE;
		}
		$d->attributes['data-third-party'] = $form->getId();
		$d->default = fn($e, $property) => get('thirdParty');
	}));

});

/**
 * Le champ d'immobilisation d'une ligne, rejoué quand son compte change.
 *
 * Une vue à part plutôt qu'une branche dans selectAccount : cette dernière réécrit quatre champs de
 * la ligne et n'est appelée de nulle part, la brancher pour ce seul besoin changerait le reste sans
 * qu'on l'ait demandé.
 */
new JsonView('assetField', function($data, AjaxTemplate $t) {

	$form = new \util\FormUi();
	$form->open($data->form);

	$suffix = '['.$data->index.']';

	// Vidé plutôt que masqué : rien ne doit être posté quand le compte n'appelle plus de fiche.
	$t->qs('[data-wrapper="asset'.$suffix.'"]')->innerHtml(
		\journal\OperationWriteUi::getAssetField($form, $data->eOperation, $data->eStructure['eFinancialYear'], $suffix, $data->index, $data->cAssetSettleable, $data->date)
	);

});

new JsonView('selectAccount', function($data, AjaxTemplate $t) {

	$form = new \util\FormUi();
	$form->open('journal-operation-create');

	$index = $data->index;
	$suffix = '['.$index.']';
	$eOperation = new \journal\Operation(['account' => $data->eAccount, 'accountLabel' => \account\AccountLabelLib::pad($data->eAccount['class'])]);
	$disabled = [];

	$t->qs('[data-wrapper="account'.$suffix.'"]')->innerHtml($form->dynamicField($eOperation, 'account'.$suffix, function($d) use($form, $index, $disabled, $suffix) {
		$d->autocompleteDispatch = '[data-account="'.$form->getId().'"][data-index="'.$index.'"]';
		$d->attributes['data-index'] = $index;
		if(in_array('account', $disabled) === TRUE) {
			$d->attributes['disabled'] = TRUE;
		}
		$d->attributes['data-account'] = $form->getId();
		$d->default = fn($e, $property) => get('account');
	}));

	$t->qs('[data-wrapper="accountLabel'.$suffix.'"]')->innerHtml($form->dynamicField($eOperation, 'accountLabel'.$suffix, function($d) use($form, $index, $suffix) {
		$d->autocompleteDispatch = '[data-account-label="'.$form->getId().'"][data-index="'.$index.'"]';
		$d->attributes['data-wrapper'] = 'accountLabel'.$suffix;
		$d->attributes['data-index'] = $index;
		$d->attributes['data-account-label'] = $form->getId();
		$d->label .=  ' '.\util\FormUi::asterisk();
	}));

});

new JsonView('addOperation', function($data, AjaxTemplate $t) {

	$form = new \util\FormUi();
	$form->open('journal-operation-create');
	$defaultValues = [];

	$t->qs('.operation-create-several-container')->setAttribute('data-columns', $data->index + 1);
	$t->qs('.operation-create-several-container')->setAttribute('style', '--columns-number:'.$data->index + 1);
	$t->qs('.operation-create[data-index="'.($data->index - 1).'"]')->insertAdjacentHtml(
		'afterend',
		\journal\OperationWriteUi::getFieldsCreateGrid(
			$form,
			$data->eOperation,
			new \bank\Cashflow(),
			$data->eStructure['eFinancialYear'],
			'['.$data->index.']',
			$defaultValues,
			[],
			$data->cPaymentMethod,
			$data->hasVat,
			$data->restrictsIntracomGoods,
		)
	);
	$t->qs('.operation-create-tabs .tabs-item')->innerHtml(\journal\OperationWriteUi::getCreateTabs($data->eStructure['eFinancialYear'], $data->index + 1, $data->index));
	$t->js()->eval('Operation.refreshTabs()');
	$t->qs('#add-operation')->setAttribute('post-index', $data->index + 1);
	$t->js()->eval('Operation.showOrHideDeleteOperation()');
	$t->js()->eval('Operation.preFillNewOperation('.$data->index.')');
	$t->js()->eval('OperationAmount.fillRemainder('.$data->index.')');

});

new JsonView('selectPattern', function($data, AjaxTemplate $t) {

	$form = new \util\FormUi();
	$form->open('journal-operation-create');

	$index = $data->patternNext;
	$columns = $index + $data->cPatternOperation->count();

	foreach($data->patternRemove as $removed) {
		$t->qsa('#operation-create-list .operation-create[data-index="'.$removed.'"]')->remove();
	}

	foreach($data->cPatternOperation as $eOperation) {

		// Depuis un justificatif réglé par l'opération bancaire, la grille n'a pas de payeur devant les charges
		$anchor = ($index === 0)
			? '#operation-create-list .operation-create-headers'
			: '#operation-create-list .operation-create[data-index="'.($index - 1).'"]';

		$t->qs($anchor)->insertAdjacentHtml(
			'afterend',
			\journal\OperationWriteUi::getFieldsCreateGrid(
				$form,
				$eOperation,
				new \bank\Cashflow(),
				$data->eStructure['eFinancialYear'],
				'['.$index.']',
				$eOperation->getArrayCopy(),
				[],
				$data->cPaymentMethod,
				$data->hasVat,
				$data->restrictsIntracomGoods,
			)
		);

		$index++;

	}

	$t->qs('#operation-create-list')->setAttribute('data-columns', $columns);
	$t->qs('#operation-create-list')->setAttribute('style', '--columns-number:'.$columns);

	$t->qs('#operation-create-list')->setAttribute('onrender', $columns > 1 ? 'OperationAmount.checkAmounts(0);' : '');
	$t->qs('.operation-create-tabs .tabs-item')->innerHtml(\journal\OperationWriteUi::getCreateTabs($data->eStructure['eFinancialYear'], $columns, min($data->patternNext, $columns - 1)));
	$t->js()->eval('Operation.refreshTabs()');
	$t->qs('#add-operation')->setAttribute('post-index', $columns);

	$t->qs('#pattern-choice')->setAttribute('data-pattern-applied', $data->ePatternSelected->notEmpty() ? $data->ePatternSelected['name'] : '');
	$t->qs('#pattern-choice')->setAttribute('data-pattern-applied-id', $data->ePatternSelected->notEmpty() ? $data->ePatternSelected['id'] : '');

	$t->qsa('#journal-operation-create [name="pattern"]')->remove();
	$t->qsa('#journal-operation-create .pattern-vat-gap')->remove();

	if($data->patternVatGap !== NULL) {
		$t->qs('#pattern-choice-context .form-control-label')->insertAdjacentHtml('beforeend', \journal\PatternUi::getVatGap($data->patternVatGap));
	}

	if($data->ePatternSelected->notEmpty()) {
		$t->qs('#pattern-choice-context')->insertAdjacentHtml('beforeend', $form->hidden('pattern', $data->ePatternSelected));
	}

	// Sur un justificatif, le champ nomme la trame dont parle la réponse, celle d'un refus comprise, et la
	// pièce comptable reste le numéro de la pièce, jamais celui de la trame
	if($data->patternFromProof) {
		$ePatternNamed = ($data->patternRefusal === NULL) ? $data->ePatternSelected : $data->ePatternRefused;
		$t->qs('#pattern-choice')->value($ePatternNamed->notEmpty() ? $ePatternNamed['name'] : '');
	} else {
		$t->js()->eval('JournalPattern.spreadDocument('.json_encode((string)($data->ePatternSelected['document'] ?? '')).')');
	}
	$t->js()->eval('Operation.showOrHideDeleteOperation()');
	$t->js()->eval('OperationAmount.checkAmounts(0)');
	$t->js()->eval('Operation.toggleAssetRow()');
	$t->js()->eval('Operation.togglePaymentRows()');

	if($data->patternRefusal !== NULL) {
		$t->js()->errors($data->patternRefusal);
	}

});

new JsonView('query', function($data, AjaxTemplate $t) {

	$results = [];
	$found = FALSE;
	$notLinked = FALSE;

	$nThirdParty = $data->cOperation->find(fn($e) => $e['isThirdParty'] === TRUE)->count();

	// Le livre des recettes ne parle pas d'écriture comptable
	if($data->eStructure['eFinancialYear']->isCashReceipts()) {
		$titleAll = s("Toutes les écritures");
		$titleThirdParty = p("Écriture liée au tiers", "Écritures liées au tiers", $nThirdParty);
		$titleOthers = s("Toutes les autres écritures");
	} else {
		$titleAll = s("Toutes les écritures comptables (non liées au tiers)");
		$titleThirdParty = p("Écriture comptable liée au tiers", "Écritures comptables liées au tiers", $nThirdParty);
		$titleOthers = s("Toutes les autres écritures comptables");
	}

	foreach($data->cOperation as $eOperation) {

		if($nThirdParty === 0 and $notLinked === FALSE) {

			$results[] = [
				'type' => 'title',
				'itemHtml' => '<div>'.$titleAll.'</div>',
				'itemText' => $titleAll,
			];

			$notLinked = TRUE;

		} else if($found === FALSE and $eOperation['isThirdParty'] === TRUE) {

			$results[] = [
				'type' => 'title',
				'itemHtml' => '<div>'.$titleThirdParty.'</div>',
				'itemText' => $titleThirdParty,
			];

			$found = TRUE;

		} else if($found === TRUE and $eOperation['isThirdParty'] === FALSE) {

			$results[] = [
				'type' => 'title',
				'itemHtml' => '<div>'.$titleOthers.'</div>',
				'itemText' => $titleOthers,
			];

			$found = NULL;

		}

		$results[] = \journal\OperationWriteUi::getAutocomplete($data->eCashflow, $eOperation);

	}

	$t->push('results', $results);

});

new JsonView('queryForDeferral', function($data, AjaxTemplate $t) {

	$results = [];

	foreach($data->cOperation as $eOperation) {
		$results [] = \journal\OperationWriteUi::getAutocompleteDeferral($data->eStructure, $eOperation);
	}

	$t->push('results', $results);

});

new JsonView('queryDescription', function($data, AjaxTemplate $t) {

	$results = [];
	foreach($data->descriptions as $description) {
		$results[] = \journal\OperationWriteUi::getAutocompleteDescriptions($description);
	}

	$t->push('results', $results);

});

?>
