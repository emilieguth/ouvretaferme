<?php
new \asset\DepreciationPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	$data->eAsset = \asset\AssetLib::getById(REQUEST('asset'))->validate('acceptDepreciate');

}, propertiesCreate: fn(\asset\Depreciation $e) => \asset\DepreciationLib::getPropertiesCreate($e['financialYear']->isMicro() ? 'micro' : NULL))
	/**
	 * La fiche et l'exercice sont posés ici, pas construits depuis le POST : la date porte à la
	 * clôture de l'exercice courant, l'exercice est celui de la décision.
	 *
	 * DepreciationLib::getPropertiesCreate() ne laisse construire que amount, type, nonDeductible et reason : le POST
	 * ne peut donc pas les écraser. Ils doivent être posés avant le build, qui les lit pour plafonner
	 * le montant.
	 */
	->getCreateElement(function($data) {

		$eFinancialYear = $data->eStructure['eFinancialYear'];

		$data->eDepreciation = \asset\DepreciationLib::getByFinancialYearForAsset($data->eAsset, $eFinancialYear);

		$data->eAsset['netValueAtClosing'] = \asset\DepreciationLib::getNetValueAtClosing($data->eAsset, $eFinancialYear);
		// Bornée à zéro comme le segment qu'ouvrira la dépréciation (`DepreciationLib::create()`).
		$data->eAsset['amortizableBaseAtClosing'] = max(0.0, \asset\DepreciationLib::getAmortizableBaseAtClosing($data->eAsset, $eFinancialYear));
		$data->eAsset['hasAmortizationPlan'] = \asset\AmortizationLib::isAmortizable($data->eAsset);
		$data->eAsset['deductibleCeilingAtClosing'] = $eFinancialYear->isMicro() ? NULL : \asset\DepreciationLib::getDeductibleCeilingAtClosing($data->eAsset, $eFinancialYear);

		return new \asset\Depreciation([
			'asset' => $data->eAsset,
			'financialYear' => $eFinancialYear,
			'date' => $eFinancialYear['endDate'],
			// Le sens est posé ici et non laissé au défaut du schéma : le describer et le plafond de
			// build() le lisent sur l'élément, avant tout enregistrement.
			'way' => \asset\Depreciation::DOTATION,
		]);

	})
	->create(function($data) {

		throw new ViewAction($data);

	})
	->doCreate(function($data) {

		\securing\LogLib::createByValues(
			\securing\LogSetting::ASSET_UPDATE,
			['asset' => $data->eAsset]
		);

		throw new ReloadAction('asset', 'Depreciation::created');

	});
