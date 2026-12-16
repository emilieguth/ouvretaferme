<?php
namespace financialYear;

class DataObserverLib {

	public static function getAnonymizeRules(): array {

		return [
			'financialYear\\ArchiveDocument' => [
				'sha256' => [\data\AnonymizeSetting::KEEP, 'empreinte hexadécimale, dont une suite de chiffres passe pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
				'type' => [\data\AnonymizeSetting::KEEP, 'type de document'],
				'csv' => [\data\AnonymizeSetting::CLEAR, 'export comptable complet'],
			],
			'financialYear\\Check' => [
				'checkKey' => [\data\AnonymizeSetting::KEEP, 'clé du point de clôture'],
				'signature' => [\data\AnonymizeSetting::KEEP, 'empreinte des montants contrôlés'],
			],
			'financialYear\\Document' => [
				'type' => [\data\AnonymizeSetting::KEEP, 'type de document'],
			],
			'financialYear\\File' => [
				'type' => [\data\AnonymizeSetting::KEEP, 'type de document'],
				'reference' => [\data\AnonymizeSetting::KEEP, 'référence technique'],
				'name' => [\data\AnonymizeSetting::CLEAR, 'nom du fichier déposé'],
				'content' => [\data\AnonymizeSetting::CLEAR, 'document comptable de la structure'],
			],
			'financialYear\\FinancialYear' => [
				'legalName' => [\data\AnonymizeSetting::CLEAR, 'raison sociale figée dans l\'exercice, qui nomme une personne en entreprise individuelle'],
				'siret' => [\data\AnonymizeSetting::CLEAR, 'SIRET figé dans l\'exercice, qui désigne une personne en entreprise individuelle'],
				'vatNumber' => [\data\AnonymizeSetting::CLEAR, 'numéro de TVA figé dans l\'exercice'],
				'legalStreet1' => [\data\AnonymizeSetting::CLEAR, 'adresse figée dans l\'exercice'],
				'legalStreet2' => [\data\AnonymizeSetting::CLEAR, 'adresse figée dans l\'exercice'],
				'legalPostcode' => [\data\AnonymizeSetting::CLEAR, 'adresse figée dans l\'exercice'],
				'legalCity' => [\data\AnonymizeSetting::CLEAR, 'adresse figée dans l\'exercice'],
				'legalEmail' => [\data\AnonymizeSetting::FAKE_EMAIL, 'adresse électronique figée dans l\'exercice'],
			],
			'financialYear\\Import' => [
				'filename' => [\data\AnonymizeSetting::CLEAR, 'nom du fichier déposé'],
				'delimiter' => [\data\AnonymizeSetting::KEEP, 'séparateur de colonnes'],
				'content' => [\data\AnonymizeSetting::CLEAR, 'FEC complet'],
				'rules' => [\data\AnonymizeSetting::KEEP, 'règles d\'import, dont les dates écrites avec des points passent pour un téléphone', [\data\AnonymizeSetting::RESIDUE_PHONE]],
			],
			'financialYear\\Inventory' => [
				'accountLabel' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'variationAccountLabel' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'hash' => [\data\AnonymizeSetting::KEEP, 'empreinte technique'],
			],
			'financialYear\\Pdf' => [
				'name' => [\data\AnonymizeSetting::CLEAR, 'nom de fichier, qui porte le nom de la structure'],
				'type' => [\data\AnonymizeSetting::KEEP, 'type de document'],
			],
			'financialYear\\PdfContent' => [
				'hash' => [\data\AnonymizeSetting::FAKE_HASH, 'hash d\'un fichier privé du stockage, remplacé par la même empreinte salée que sa ligne de media\\Media, pour que les deux se rejoignent encore', 'financial-year-pdf'],
			],
			'financialYear\\Reconciliation' => [
				'checkKey' => [\data\AnonymizeSetting::KEEP, 'clé du point de clôture'],
				'accountLabel' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte auxiliaire, formé sur le nom du tiers (« 401 » suivi du fournisseur)'],
				'hash' => [\data\AnonymizeSetting::KEEP, 'empreinte technique'],
			],
			'financialYear\\ResultAllocation' => [
				'accountLabel' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte auxiliaire, formé sur le nom du tiers (« 401 » suivi du fournisseur)'],
				'hash' => [\data\AnonymizeSetting::KEEP, 'empreinte technique'],
			],
			'financialYear\\Review' => [
				'questionKey' => [\data\AnonymizeSetting::KEEP, 'clé de la question de revue'],
				'comment' => [\data\AnonymizeSetting::CLEAR, 'texte libre, qui peut nommer un tiers ou un associé'],
			],
			'financialYear\\SelfConsumption' => [
				'hash' => [\data\AnonymizeSetting::KEEP, 'empreinte technique'],
			],
			'financialYear\\SelfConsumptionReversal' => [
				'hash' => [\data\AnonymizeSetting::KEEP, 'empreinte technique'],
			],
		];

	}

}
?>
