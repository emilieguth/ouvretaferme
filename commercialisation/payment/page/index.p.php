<?php
new Page(function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

	})
	->get('/ferme/{id}/cagnottes', function($data) {

		$data->eStructure->validate('canManage');

		$data->search = new Search([
			'customerName' => GET('customerName'),
		], GET('sort', default: 'name'));

		$data->cCustomer = \payment\WalletLib::getCustomersByStructure($data->eStructure, $data->search);

		// « Désactiver la cagnotte » ne s'offre pas tant qu'elle règle encore un abonnement
		\pass\PassLib::fillWalletHeld($data->cCustomer);

		// Sans cagnotte active, l'écran a déjà sa bande pour en activer une.
		if($data->eStructure->conf(\structure\Feature::class)['hasWallet']) {
			$data->tip = \structure\TipLib::pickOne($data->eUserOnline, 'selling-wallet');
		}

		throw new ViewAction($data);

	});

?>
