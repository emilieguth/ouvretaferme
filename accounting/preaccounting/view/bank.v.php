<?php
new AdaptativeView('/@/import/banque', function($data, StructureTemplate $t) {

	// Le geste n'a rien à écrire tant que la porte de TVA prend la place de la liste
	if($data->hasVatGate) {
		$generate = '';
	} else {
		// Dans son contenant, que le geste de la case repeint (`doDecline`)
		$generate = '<span id="preaccounting-bank-generate" class="preaccounting-import-generate">'.new \preaccounting\SaleUi()->getGenerate($data->eStructure, $data->from, 'bank', $data->nReady, '/preaccounting/bank:doImport').'</span>';
	}

	$uiBank = new \preaccounting\BankUi();

	$uiBank->setMeta($t, $data->eStructure, $data->from, $generate);

	if($data->hasVatGate) {
		echo new \financialYear\HasVatUi()->getGate($data->eStructure, $data->eFinancialYearHasVat, $data->eConfiguration, $data->gesture, $data->isHasVatWritable);
		return;
	}

	echo $uiBank->getMonthTitle($data->from);
	echo $uiBank->getContent($data->eStructure, $data->cCashflow, $data->from, $data->nReady, $data->unproposedIds);

});

// L'interrupteur ne change que lui-même et le nombre des boutons : l'opération reste où on l'a décochée
new AdaptativeView('doDecline', function($data, AjaxTemplate $t) {

	$t->qs('#'.\preaccounting\BankUi::getSwitchId($data->eCashflow))->outerHtml(
		new \preaccounting\BankUi()->getSwitch($data->eStructure, $data->eCashflow, $data->from)
	);

	$t->qs('#preaccounting-bank-generate')->innerHtml(
		new \preaccounting\SaleUi()->getGenerate($data->eStructure, $data->from, 'bank', $data->nReady, '/preaccounting/bank:doImport')
	);

	$t->qs('#preaccounting-import-footer')->innerHtml(
		new \preaccounting\SaleUi()->getFooter($data->eStructure, $data->from, 'bank', $data->nReady, \preaccounting\BankUi::SECTIONS, '/preaccounting/bank:doImport')
	);

});
?>
