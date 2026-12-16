<?php
new Page()
	->remote('amortization', 'accounting', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'));
		\structure\StructureLib::connectDatabase($data->eStructure);
		$data->eFinancialYear = \financialYear\FinancialYearLib::getById(GET('financialYear'));
		$data->eStructure['eFinancialYear'] = $data->eFinancialYear;

		$data->assetAmortizations = \asset\AmortizationLib::getByFinancialYear($data->eFinancialYear, 'asset');
		$data->grantAmortizations = \asset\AmortizationLib::getByFinancialYear($data->eFinancialYear, 'grant');
		$data->inProgressAmortizations = \asset\AmortizationLib::getByFinancialYear($data->eFinancialYear, 'inProgress');

		// Au livre des recettes, le document ne tient que les fiches, comme l'écran du registre
		$data->cashReceiptsRegister = $data->eFinancialYear->isCashReceipts()
			? \asset\AmortizationLib::getCashReceiptsRegister(\asset\AmortizationLib::applyEnteredByFinancialYear($data->assetAmortizations, $data->eFinancialYear), $data->eFinancialYear)
			: NULL;

		$data->eStructureIdentity = \financialYear\FinancialYearLib::getIdentity($data->eStructure, $data->eFinancialYear);

		throw new ViewAction($data);

	})
	->remote('acquisition', 'accounting', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'));
		\structure\StructureLib::connectDatabase($data->eStructure);
		$data->eFinancialYear = \financialYear\FinancialYearLib::getById(GET('financialYear'));
		$data->eStructure['eFinancialYear'] = $data->eFinancialYear;

		$data->cAsset = asset\AssetLib::getAcquisitions($data->eFinancialYear, 'asset');
		$data->cAssetGrant = asset\AssetLib::getAcquisitions($data->eFinancialYear, 'grant');

		$data->eStructureIdentity = \financialYear\FinancialYearLib::getIdentity($data->eStructure, $data->eFinancialYear);

		throw new ViewAction($data);

	})
	->remote('projection', 'accounting', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'));
		\structure\StructureLib::connectDatabase($data->eStructure);
		$data->eFinancialYear = \financialYear\FinancialYearLib::getById(GET('financialYear'));
		$data->eStructure['eFinancialYear'] = $data->eFinancialYear;

		$data->projection = \asset\AmortizationLib::getProjection($data->eFinancialYear, \asset\AmortizationLib::PROJECTION_FINANCIAL_YEARS, $data->eFinancialYear['endDate']);

		$data->eStructureIdentity = \financialYear\FinancialYearLib::getIdentity($data->eStructure, $data->eFinancialYear);

		throw new ViewAction($data);

	})
;
