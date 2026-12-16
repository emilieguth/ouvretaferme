<?php
namespace thirdParty;

class DataObserverLib {

	public static function getAnonymizeRules(): array {

		return [
			'thirdParty\\ThirdParty' => [
				'legalName' => [\data\AnonymizeSetting::CLEAR, 'raison sociale d\'un tiers'],
				'name' => [\data\AnonymizeSetting::FAKE, 'nom d\'un tiers', 'Tiers'],
				'siret' => [\data\AnonymizeSetting::CLEAR, 'SIRET d\'un tiers'],
				'siren' => [\data\AnonymizeSetting::CLEAR, 'SIREN d\'un tiers'],
				'vatNumber' => [\data\AnonymizeSetting::CLEAR, 'numéro de TVA d\'un tiers'],
				'supplierAccountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte auxiliaire du fournisseur, formé sur son nom'],
				'customerAccountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte auxiliaire du client, formé sur son nom'],
				'electronicAddresses' => [\data\AnonymizeSetting::CLEAR, 'adresses électroniques, dérivées du SIREN'],
				'memos' => [\data\AnonymizeSetting::CLEAR, 'libellés bancaires appris, qui nomment le tiers'],
				'fingerprints' => [\data\AnonymizeSetting::CLEAR, 'empreintes dérivées du nom du tiers'],
				'roles' => [\data\AnonymizeSetting::KEEP, 'rôles du tiers'],
				'normalizedName' => [\data\AnonymizeSetting::CLEAR, 'nom du tiers normalisé'],
				'legalStreet1' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un tiers'],
				'legalStreet2' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un tiers'],
				'legalPostcode' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un tiers'],
				'legalCity' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un tiers'],
				'legalCityCode' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un tiers'],
				'profession' => [\data\AnonymizeSetting::CLEAR, 'profession d\'un tiers personne physique'],
				'lastName' => [\data\AnonymizeSetting::CLEAR, 'nom d\'un tiers personne physique'],
				'firstNames' => [\data\AnonymizeSetting::CLEAR, 'prénoms d\'un tiers personne physique'],
				'contactName' => [\data\AnonymizeSetting::CLEAR, 'nom d\'un contact'],
				'contactEmail' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un contact'],
				'contactPhone' => [\data\AnonymizeSetting::CLEAR, 'téléphone d\'un contact'],
			],
		];

	}

}
?>
