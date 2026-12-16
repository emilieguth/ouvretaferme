<?php
new AdaptativeView('/declaration-des-honoraires', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("La déclaration des honoraires de {value}", $data->eStructure['name']);
	$t->canonical = \fees\FeesUi::url($data->eStructure, $data->year, $data->tab);

	$t->mainTitle = new \fees\FeesUi()->getHeader($data->eStructure, $data->year, $data->years, $data->eDeclaration, $data->report);

	echo new \fees\FeesUi()->getTabs($data->eStructure, $data->year, $data->tab, $data->report['checkCount']);

	switch($data->tab) {

		case NULL:
			if($data->isDeclared) {
				echo new \fees\FeesUi()->getDeclared($data->eStructure, $data->year, $data->eDeclaration, $data->snapshot, $data->eHistory);
			} else {
				echo new \fees\FeesUi()->getBeneficiaries($data->eStructure, $data->year, $data->report);
			}
			break;

		case 'check':
			echo new \fees\FeesUi()->getCheck($data->eStructure, $data->year, $data->eDeclaration, $data->report, $data->updatable, $data->balanceLinks, $data->cThirdParty);
			break;

		case 'history':
			echo new \fees\FeesUi()->getHistory($data->cHistory, $data->historyTotals);
			break;

	}

});
new JsonView('updateBeneficiary', function($data, AjaxTemplate $t) {

	$ui = new \fees\FeesUi();
	$id = $data->beneficiary['eThirdParty']['id'];

	// Le contenu des deux corps, et pas les corps : l'état ouvert de la ligne est sur le premier
	$t->qs('#fees-beneficiary-'.$id)->innerHtml($ui->getBeneficiaryHead($data->beneficiary));
	$t->qs('#fees-beneficiary-'.$id.'-detail')->innerHtml($ui->getBeneficiaryDetail($data->eStructure, $data->year, $data->beneficiary, TRUE));
	$t->qs('#fees-state')->outerHtml($ui->getState($data->eDeclaration, $data->report));
	$t->qs('#fees')->outerHtml($ui->getTabs($data->eStructure, $data->year, NULL, $data->report['checkCount']));
	$t->qs('#fees-declare')->outerHtml($ui->getDeclare($data->eStructure, $data->year, $data->retained));

});

new AdaptativeView('/fees/assign', function($data, PanelTemplate $t) {

	return new \fees\AssignmentUi()->create($data->eStructure, $data->year, $data->eOperation, $data->assignable);

});
?>
