<?php
new JsonView('selectPaidBy', function($data, AjaxTemplate $t) {

	$form = new \util\FormUi();
	$form->open('journal-operation-create');

	if($data->isAssociate) {
		$data->eOperation['accountPlaceholder'] = new \proof\ProofUi()->getAssociatePlaceholder($data->eThirdParty, $data->eAccount, $data->nextClass);
	}

	$t->qs('#operation-create-list .operation-create[data-index="'.$data->index.'"]')->outerHtml(
		\journal\OperationWriteUi::getFieldsCreateGrid(
			$form,
			$data->eOperation,
			new \bank\Cashflow(),
			$data->eFinancialYear,
			'['.$data->index.']',
			$data->eOperation->getArrayCopy(),
			$data->isAssociate ? ['accountNumber', 'accountLabel', 'thirdParty'] : [],
			$data->cPaymentMethod,
			$data->hasVat,
			$data->restrictsIntracomGoods,
		)
	);

	$t->js()->eval('Operation.refreshTabs()');
	$t->js()->eval('Operation.showOrHideDeleteOperation()');

});

new JsonView('selectAssociate', function($data, AjaxTemplate $t) {

	$t->qs('#operation-create-list input[data-wrapper="accountNumber['.$data->index.']"][placeholder]')->setAttribute('placeholder', new \proof\ProofUi()->getAssociatePlaceholder($data->eThirdParty, $data->eAccount, $data->nextClass));

	// Le numéro d'un compte à créer ne s'écrit qu'à l'enregistrement : la ligne reste vide jusque-là. L'attribut et
	// la valeur s'écrivent tous deux, `operation.js` lisant le champ tantôt par l'un, tantôt par l'autre
	$t->qs('#operation-create-list input[data-wrapper="accountLabel['.$data->index.']"]')
		->setAttribute('value', $data->accountLabel)
		->value($data->accountLabel);

});
?>
