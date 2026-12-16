<?php
/**
 * L'écriture créée depuis un justificatif payé de sa poche (lot 3, L3b) : « Payé par » réécrit la
 * contrepartie, que le serveur rebâtit depuis le justificatif plutôt que de lire la grille postée.
 */
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canProof', 'canManageAccounting');

})
	->post('selectPaidBy', function($data) {

		$eProof = \proof\WritingLib::getProof(POST('proof', 'int'));

		if($eProof->empty()) {
			throw new NotExpectedAction('Proof not writable');
		}

		$eFinancialYear = \proof\WritingLib::getFinancialYearForJournal($eProof, $data->eStructure['eFinancialYear']);

		if(\proof\WritingLib::isWritable($data->eStructure, $eProof, $eFinancialYear) === FALSE) {
			throw new NotExpectedAction('Proof not writable');
		}

		$proofWriting = \proof\WritingLib::prepareJournal($data->eStructure, $eProof, $eFinancialYear);

		$payer = POST('paidBy');

		$isAssociate = ($payer === \proof\WritingLib::ASSOCIATE and $proofWriting['withAssociate']);

		// En trésorerie, l'opération est le seul payeur et sa banque ne passe pas par la grille : rien à rebâtir
		$isCashflow = ($payer === \proof\WritingLib::CASHFLOW and $proofWriting['eCashflowPayment']->notEmpty() and $proofWriting['accrual']);

		if($isAssociate === FALSE and $isCashflow === FALSE and $proofWriting['cAccountPayer']->offsetExists($payer) === FALSE) {
			throw new NotExpectedAction('Payer');
		}

		// À l'engagement, l'associé règle la facture d'un fournisseur nommé : la ligne du payeur est celle du 401
		$column = \proof\WritingLib::getPayerColumn($proofWriting, $payer, $eFinancialYear);
		$data->isAssociate = ($isAssociate and $column === $payer);

		$data->index = POST('index', 'int');
		$data->eFinancialYear = $eFinancialYear;
		$data->eOperation = \proof\WritingLib::getPayerOperation($proofWriting, $column, $proofWriting['cOperationCharge'], $eFinancialYear);

		$data->cPaymentMethod = \payment\MethodLib::getByStructure($data->eStructure, NULL, FALSE, NULL);
		$data->hasVat = \structure\ConfigurationLib::getHasVatByDate($data->eStructure, $eFinancialYear['endDate']);
		$data->restrictsIntracomGoods = (\vat\DeclarationLib::getCerfa($eFinancialYear) === \vat\Declaration::CA12);

		// Revenue à « Un associé », la ligne du payeur reprend l'associé que son champ a gardé
		$data->eThirdParty = $data->isAssociate ? \thirdParty\ThirdPartyLib::getById(POST('associate', '?int')) : new \thirdParty\ThirdParty();
		['eAccount' => $data->eAccount, 'nextClass' => $data->nextClass, 'accountLabel' => $accountLabel] = \proof\WritingLib::getAssociateLine($data->eThirdParty, $eFinancialYear);

		if($data->eThirdParty->notEmpty()) {
			$data->eOperation['thirdParty'] = $data->eThirdParty;
			$data->eOperation['accountLabel'] = $accountLabel;
		}

		throw new ViewAction($data);

	})
	->post('selectAssociate', function($data) {

		$eFinancialYear = \financialYear\FinancialYearLib::getById(POST('financialYear', 'int'));

		if($eFinancialYear->empty()) {
			throw new NotExpectedAction('Financial year');
		}

		$data->index = POST('index', 'int');
		$data->eThirdParty = \thirdParty\ThirdPartyLib::getById(POST('thirdParty', '?int'));
		$data->eAccount = $data->eThirdParty->empty() ? new \account\Account() : \account\AccountLib::getAssociate($data->eThirdParty, $eFinancialYear);
		$data->nextClass = ($data->eThirdParty->notEmpty() and $data->eAccount->empty()) ? \account\AccountLib::getNextAssociateClass() : NULL;
		$data->accountLabel = $data->eAccount->empty() ? '' : \account\AccountLabelLib::pad($data->eAccount['class']);

		throw new ViewAction($data);

	});
?>
