<?php
new AdaptativeView('import', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("Importer des fichiers FEC pour {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlConnected('/financialYear/fec:import');

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Importer des fichiers FEC"), back: NULL);

	if($data->cImportProgress->notEmpty()) {

		if($data->eStructure->canManageAccounting()) {
			echo new \company\AccountingHelpUi()->getBanner($data->eStructure, $data->eAccountingHelp);
		}

		echo new \financialYear\ImportUi()->getProgress($data->eStructure, $data->cImportProgress);

		echo new \financialYear\ImportUi()->getHistory($data->cImport, $data->cImportProgress);

	} else if($data->eStructure->canManageAccounting() === FALSE) {

		echo new \financialYear\ImportUi()->getHistory($data->cImport) ?: \main\DesignUi::getBlockEmpty(s("Aucun fichier FEC n'a été importé"));

	} else if($data->eStructure['cFinancialYear']->empty()) {

		echo \main\DesignUi::getCallout('todo', s("<link>Créez votre premier exercice comptable</link> pour y importer votre fichier FEC !", ['link' => '<a href="'.\structure\StructureUi::urlConnected('/financialYear/:create').'">']));

	} else if($data->hasVatGate) {

		echo new \financialYear\HasVatUi()->getGate($data->eStructure, $data->eFinancialYearHasVat, $data->eConfiguration, $data->gesture, $data->isHasVatWritable);

	} else {

		echo '<div id="fec-import-content">';

			if($data->cFinancialYearDone->notEmpty()) {
				echo new \financialYear\ImportUi()->getDone($data->eStructure, $data->cFinancialYearDone);
			} else if($data->lot['cImport']->empty()) {
				// L'aide à la reprise est une affiche, qui prend la largeur de la feuille : son hôte ne porte ni
				// padding ni borne. Le refus d'une structure de formation est un bloc d'information, borné à la
				// largeur du tunnel dessous.
				$wrapper = $data->eStructure->acceptRealService() ? 'util-start-wrapper' : 'onboarding-bound';
				echo '<div class="'.$wrapper.'">'.new \company\AccountingHelpUi()->getBanner($data->eStructure, $data->eAccountingHelp).'</div>';
			}

			echo new \financialYear\ImportUi()->getContent($data->eStructure, $data->lot, $data->problems, FALSE, $data->cImport, $data->cFinancialYearDone->notEmpty());

		echo '</div>';

	}

});

new AdaptativeView('finish', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("Finir la reprise de l'exercice {value}", $data->e->getLabel());
	$t->canonical = \structure\StructureUi::urlConnected('/financialYear/fec:finish').'&id='.$data->e['id'];

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Finir la reprise de l'exercice {value}", $data->e->getLabel()), back: \structure\StructureUi::urlConnected('/financialYear/fec:import'));

	echo new \financialYear\ImportUi()->getFinish($data->eStructure, $data->e, $data->finish);

});

new JsonView('deposit', function($data, AjaxTemplate $t) {

	$t->qs('#fec-import-content')->innerHtml(
		new \financialYear\ImportUi()->getDone($data->eStructure, $data->cFinancialYearDone).
		new \financialYear\ImportUi()->getContent($data->eStructure, $data->lot, $data->problems, $data->accepted, $data->cImport, $data->cFinancialYearDone->notEmpty())
	);

});

new JsonView('check', function($data, AjaxTemplate $t) {

	$t->qs('#fec-import-progress')->innerHtml(new \financialYear\ImportUi()->getProgressContent($data->eStructure, $data->cImportProgress));

});

new JsonView('weigh', function($data, AjaxTemplate $t) {

	if($data->lot['cImport']->notEmpty()) {
		$t->qs('#fec-import-weigh')->outerHtml(new \financialYear\ImportUi()->getWeigh($data->lot));
	}

});

new AdaptativeView('ties', function($data, PanelTemplate $t) {

	return new \financialYear\ImportUi()->getTies($data->eStructure, $data->e, $data->ties);

});

new AdaptativeView('view', function($data, PanelTemplate $t) {

	return new \financialYear\FecUi()->getView($data->eStructureIdentity, $data->e, $data->fecInfo);

});

?>
