<?php
new \asset\DepreciationPage(function($data) {

		 \structure\StructureLib::load($data, accounting: TRUE);

		 $data->eStructure->validate('canManageAccounting');

		 $data->eAsset = \asset\AssetLib::getById(REQUEST('asset'))->validate();

		 $data->eAsset['recoverableAmount'] = \asset\DepreciationLib::getRecoverableAmount(
			 $data->eAsset,
			 $data->eStructure['eFinancialYear']
		 );

		 $data->eAsset['hasAmortizationPlan'] = \asset\AmortizationLib::isAmortizable($data->eAsset);

		 $data->eAsset['depreciationBalance'] = \asset\DepreciationLib::getBalance(
			 $data->eAsset,
			 $data->eStructure['eFinancialYear']
		 );

		 $data->eAsset->validate('acceptRecover');

	 }, propertiesCreate: \asset\DepreciationLib::getPropertiesCreate('recovery')
)
	/**
	 * Une reprise est un mouvement du compte 29 comme la dotation, dans l'autre sens : même module,
	 * même table, seul le sens change. Le montant reste positif, c'est way qui décide.
	 */
	->getCreateElement(function($data) {

		$eFinancialYear = $data->eStructure['eFinancialYear'];

		$data->eDepreciation = \asset\DepreciationLib::getByFinancialYearForAsset($data->eAsset, $eFinancialYear);

		return new \asset\Depreciation([
			'asset' => $data->eAsset,
			'financialYear' => $eFinancialYear,
			'date' => $eFinancialYear['endDate'],
			'way' => \asset\Depreciation::RECOVERY,
			// La nature suit celle de ce qu'on reprend : une dépréciation exceptionnelle se reprend au
			// 7876, une normale au 7816. L'utilisateur n'a donc pas à la choisir une seconde fois.
			'type' => \asset\DepreciationLib::getTypeToRecover($data->eAsset),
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

		throw new ReloadAction('asset', 'Depreciation::recovered');

	});
