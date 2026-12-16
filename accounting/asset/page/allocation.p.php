<?php
new \asset\AllocationPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

})
	/**
	 * La subvention est posée ici, et les candidats aussi : l'UI ne va pas chercher sa donnée. Le
	 * reste à affecter sert deux fois, pour borner le champ à l'écran et pour l'annoncer. Elle ne garde
	 * que la création : un détachement se juge sur l'affectation qu'il supprime.
	 */
	->getCreateElement(function($data) {

		$data->eGrant = \asset\AssetLib::getById(REQUEST('grant'))->validate('acceptAllocate');

		$data->eGrant['cAssetAllocatable'] = \asset\AllocationLib::getAllocatableAssets($data->eGrant);
		$data->eGrant['remainingAmount'] = \asset\AllocationLib::getRemainingAmount($data->eGrant);

		return new \asset\Allocation([
			'grant' => $data->eGrant,
		]);

	})
	->create(function($data) {

		throw new ViewAction($data);

	})
	->doCreate(function($data) {

		\securing\LogLib::createByValues(
			\securing\LogSetting::ASSET_UPDATE,
			['asset' => $data->eGrant]
		);

		// Vers la fiche et non par un rechargement, en remplaçant l'adresse du panneau dans l'historique :
		// rechargé ou rouvert par Retour, le panneau d'une subvention entièrement affectée se refuserait
		// (`acceptAllocate()`).
		throw new RedirectAction(\structure\StructureUi::urlConnected('/immobilisation/'.$data->eGrant['id'], $data->eStructure).'&success=asset\\Allocation::created', 'replace');

	})
	// Gardée par `Allocation::acceptDelete()` : un rattachement se supprime tant qu'aucune dotation de
	// la subvention n'a été inscrite depuis sa création, quel que soit l'état de la subvention.
	->doDelete(function($data) {

		\securing\LogLib::createByValues(
			\securing\LogSetting::ASSET_UPDATE,
			['asset' => $data->e['grant']]
		);

		throw new ReloadAction('asset', 'Allocation::deleted');

	});
?>
