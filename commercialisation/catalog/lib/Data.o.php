<?php
namespace catalog;

class DataObserverLib {

	public static function getAnonymizeRules(): array {

		return [
			'catalog\\Catalog' => [
				'name' => [\data\AnonymizeSetting::KEEP, 'intitulé de catalogue'],
				'comment' => [\data\AnonymizeSetting::CLEAR, 'texte libre'],
			],
			'catalog\\Offer' => [
				'promotionCustom' => [\data\AnonymizeSetting::KEEP, 'libellé de promotion'],
				'priceSteps' => [\data\AnonymizeSetting::KEEP, 'paliers de prix'],
				'limitCustomers' => [\data\AnonymizeSetting::KEEP, 'identifiants de clients'],
				'limitGroups' => [\data\AnonymizeSetting::KEEP, 'identifiants de groupes'],
				'limitShops' => [\data\AnonymizeSetting::KEEP, 'identifiants de boutiques'],
				'excludeCustomers' => [\data\AnonymizeSetting::KEEP, 'identifiants de clients'],
				'excludeGroups' => [\data\AnonymizeSetting::KEEP, 'identifiants de groupes'],
				'excludeShops' => [\data\AnonymizeSetting::KEEP, 'identifiants de boutiques'],
			],
		];

	}

}
?>
