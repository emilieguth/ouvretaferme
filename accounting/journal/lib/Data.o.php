<?php
namespace journal;

class DataObserverLib {

	public static function getAnonymizeRules(): array {

		return [
			'journal\\JournalCode' => [
				'name' => [\data\AnonymizeSetting::KEEP, 'intitulé de journal'],
				'code' => [\data\AnonymizeSetting::KEEP, 'code de journal'],
			],
			'journal\\Operation' => [
				'hash' => [\data\AnonymizeSetting::KEEP, 'empreinte hexadécimale, dont une suite de chiffres passe pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
				'accountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'accountLabel' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte auxiliaire, formé sur le nom du tiers (« 401 » suivi du fournisseur)'],
				'description' => [\data\AnonymizeSetting::FAKE, 'libellé d\'écriture, souvent recopié du relevé bancaire', 'Écriture'],
				'document' => [\data\AnonymizeSetting::KEEP, 'numéro de pièce, souvent une référence bancaire faite de chiffres ; il rattache les écritures d\'une même pièce entre elles, au lettrage et aux justificatifs, qu\'une valeur fictive par ligne délierait', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET, \data\AnonymizeSetting::RESIDUE_IBAN]],
				'vatAccountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'lettering' => [\data\AnonymizeSetting::KEEP, 'code de lettrage'],
			],
			'journal\\OperationCashflow' => [
				'hash' => [\data\AnonymizeSetting::KEEP, 'empreinte hexadécimale, dont une suite de chiffres passe pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
			],
			'journal\\Pattern' => [
				'name' => [\data\AnonymizeSetting::KEEP, 'intitulé de trame'],
				'document' => [\data\AnonymizeSetting::KEEP, 'numéro de pièce, souvent une référence bancaire faite de chiffres ; il rattache les écritures d\'une même pièce entre elles, au lettrage et aux justificatifs, qu\'une valeur fictive par ligne délierait', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET, \data\AnonymizeSetting::RESIDUE_IBAN]],
				'privateAccountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'privateAccountLabel' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte auxiliaire, formé sur le nom du tiers (« 401 » suivi du fournisseur)'],
			],
			'journal\\PatternLine' => [
				'accountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'accountLabel' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte auxiliaire, formé sur le nom du tiers (« 401 » suivi du fournisseur)'],
				'description' => [\data\AnonymizeSetting::KEEP, 'libellé de trame'],
			],
		];

	}

}
?>
