<?php
new \asset\AncillaryPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	$data->eAsset = \asset\AssetLib::getById(REQUEST('asset'))->validate();

})
	/**
	 * L'exercice est celui que la structure a choisi, jamais un exercice posté. L'élément part sans
	 * catégorie : « Non, activité agricole » n'en poste aucune, et la ligne de l'exercice est alors retirée.
	 */
	->getCreateElement(function($data) {

		$data->eFinancialYear = $data->eStructure['eFinancialYear'];
		$data->eAncillaryExisting = \asset\AncillaryLib::getByAsset($data->eAsset, $data->eFinancialYear);

		return new \asset\Ancillary([
			'asset' => $data->eAsset,
			'financialYear' => $data->eFinancialYear,
			'incomeCategory' => NULL,
			'partPercent' => NULL,
		]);

	})
	/**
	 * Le panneau repart de l'affectation de l'exercice, ou de 100 % pour une fiche qui n'en a pas : le cas
	 * courant est un bien propre à l'activité annexe (B5-P8).
	 */
	->create(function($data) {

		$data->categories = \asset\AncillaryLib::getCategories($data->eFinancialYear, $data->eAncillaryExisting);

		if($data->eAncillaryExisting->notEmpty()) {
			$data->e['incomeCategory'] = $data->eAncillaryExisting['incomeCategory'];
			$data->e['partPercent'] = $data->eAncillaryExisting['partPercent'];
		} else {
			$data->e['partPercent'] = 100.0;
		}

		throw new ViewAction($data);

	})
	->doCreate(
		function($data) {

			\securing\LogLib::createByValues(
				\securing\LogSetting::ASSET_UPDATE,
				['asset' => $data->eAsset]
			);

			throw new ReloadAction('asset', $data->e->exists() ? 'Ancillary::created' : 'Ancillary::deleted');

		},
		// « Non, activité agricole » poste une catégorie vide : il retire la ligne au lieu d'en construire une
		// que le schéma refuserait (B5-3).
		propertiesCreate: fn() => (POST('incomeCategory') === '') ? [] : \asset\AncillaryLib::getPropertiesCreate()
	);
