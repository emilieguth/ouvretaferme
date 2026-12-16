<?php
namespace asset;

class DataObserverLib {

	public static function getAnonymizeRules(): array {

		return [
			'asset\\Asset' => [
				'accountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'accountLabel' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'description' => [\data\AnonymizeSetting::KEEP, 'désigne un bien (« Tunnel pépi », « Clôture »), jamais une personne'],
			],
			'asset\\Depreciation' => [
				'reason' => [\data\AnonymizeSetting::CLEAR, 'texte libre'],
			],
			'asset\\Import' => [
				'name' => [\data\AnonymizeSetting::CLEAR, 'nom du fichier déposé, qui peut nommer la structure'],
				'content' => [\data\AnonymizeSetting::CLEAR, 'document du cabinet comptable'],
			],
			'asset\\Revision' => [
				'reason' => [\data\AnonymizeSetting::CLEAR, 'texte libre'],
			],
		];

	}

}
?>
