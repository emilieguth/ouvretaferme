<?php
new \asset\AssetPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

	$cFinancialYear = \financialYear\FinancialYearLib::getAll();
	$financialYear = POST('financialYear', 'int');

	$eFinancialYear = $cFinancialYear->offsetExists($financialYear)
		? $cFinancialYear[$financialYear]
		: $data->eStructure['eFinancialYear'];

	if($eFinancialYear->acceptAdd() === FALSE) {
		throw new RedirectAction(\structure\StructureUi::urlAssets($data->eStructure));
	}

	// Asset::build() lit le régime sur l'exercice de la structure connectée, qui est cet objet.
	// Posé après la garde : urlAssets() lit cette même propriété, et le renvoi vise l'exercice sélectionné.
	$data->eStructure['eFinancialYear'] = $eFinancialYear;

})
	->get('index', function($data) {

		$data->eAccountingHelp = \company\AccountingHelpLib::getPendingByStructure($data->eStructure);

		throw new ViewAction($data);

	})
	->post('doImportAssets', function($data) {

		$fw = new FailWatch();

		\asset\CsvLib::uploadAssets($data->eStructure);

		if($fw->ok()) {
			throw new RedirectAction(\structure\StructureUi::urlConnected('/asset/csv:importAssets', $data->eStructure).'&id='.$data->eStructure['id']);
		} else {
			throw new RedirectAction(\structure\StructureUi::urlConnected('/asset/csv:importAssets', $data->eStructure).'&id='.$data->eStructure['id'].'&error='.$fw->getLast());
		}

	})
	->get('importAssets', function($data) {

		if(get_exists('reset')) {
			\asset\CsvLib::reset($data->eStructure);
		}

		$data->data = \asset\CsvLib::getAssets($data->eStructure, $data->eStructure['eFinancialYear']);

		throw new ViewAction($data, $data->data ? ':importFile' : NULL);

	})
	->post('doCreateAssets', function($data) {

		$data->data = \asset\CsvLib::getAssets($data->eStructure, $data->eStructure['eFinancialYear']);

		if(
			$data->data === NULL or
			$data->data['errorsCount'] > 0
		) {
			throw new RedirectAction(\structure\StructureUi::urlConnected('/asset/csv:importAssets', $data->eStructure).'&id='.$data->eStructure['id']);
		}

		$fw = new FailWatch();

		\asset\CsvLib::importAssets(
			$data->eStructure['eFinancialYear'],
			$data->data['import'],
			$data->data['fileName'] ?? NULL,
			$data->data['fileContent'] ?? NULL
		);

		$fw->validate();

		\asset\CsvLib::reset($data->eStructure);

		// loadFinancialYear() lit financialYear dans l'adresse et pose la vue du membre sur cet exercice : sans lui, la garde jugerait l'exercice sélectionné et renverrait au registre sans confirmation.
		throw new RedirectAction(\structure\StructureUi::urlConnected('/asset/csv', $data->eStructure).'&id='.$data->eStructure['id'].'&financialYear='.$data->eStructure['eFinancialYear']['id'].'&created');

	})
;
