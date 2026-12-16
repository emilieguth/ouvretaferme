<?php
namespace proof;

class DataObserverLib {

	public static function getAnonymizeRules(): array {

		return [
			'proof\\Email' => [
				'messageKey' => [\data\AnonymizeSetting::KEEP, 'empreinte technique de l\'identifiant de l\'e-mail'],
				'fromName' => [\data\AnonymizeSetting::FAKE, 'nom de l\'expéditeur d\'un e-mail reçu', 'Expéditeur'],
				'fromEmail' => [\data\AnonymizeSetting::FAKE_EMAIL, 'adresse de l\'expéditeur d\'un e-mail reçu'],
				'subject' => [\data\AnonymizeSetting::CLEAR, 'objet d\'un e-mail reçu, qui peut nommer un tiers ou une personne'],
			],
			'proof\\File' => [
				'sha256' => [\data\AnonymizeSetting::KEEP, 'empreinte hexadécimale de dédoublonnage, dont une suite de chiffres passe pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
				'hash' => [\data\AnonymizeSetting::FAKE_HASH, 'hash d\'un fichier privé du stockage, remplacé par la même empreinte salée que sa ligne de media\\Media, pour que les deux se rejoignent encore', 'proof-file'],
			],
			'proof\\Folder' => [
				'name' => [\data\AnonymizeSetting::CLEAR, 'nom libre d\'un dossier de justificatifs, donné par la structure'],
			],
			'proof\\Operation' => [
				'hash' => [\data\AnonymizeSetting::KEEP, 'empreinte hexadécimale, dont une suite de chiffres passe pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
			],
			'proof\\OperationMissing' => [
				'hash' => [\data\AnonymizeSetting::KEEP, 'empreinte hexadécimale, dont une suite de chiffres passe pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
				'reasonText' => [\data\AnonymizeSetting::CLEAR, 'raison tapée d\'un justificatif manquant, qui peut nommer un tiers'],
			],
			'proof\\Proof' => [
				'fileName' => [\data\AnonymizeSetting::CLEAR, 'nom du fichier déposé, qui peut nommer un client ou un fournisseur'],
				'name' => [\data\AnonymizeSetting::CLEAR, 'nom donné au justificatif par la structure, qui peut nommer un tiers'],
				'readHash' => [\data\AnonymizeSetting::KEEP, 'empreinte technique des fichiers lus'],
				'thirdPartyName' => [\data\AnonymizeSetting::CLEAR, 'nom d\'un tiers lu sur la pièce'],
				'thirdPartyNameDoubtful' => [\data\AnonymizeSetting::CLEAR, 'nom d\'un tiers lu sur la pièce, que rien n\'a confirmé'],
				'siren' => [\data\AnonymizeSetting::CLEAR, 'SIREN lu, qui désigne une personne en entreprise individuelle'],
				'siret' => [\data\AnonymizeSetting::CLEAR, 'SIRET lu, qui désigne une personne en entreprise individuelle'],
				'vatNumber' => [\data\AnonymizeSetting::CLEAR, 'numéro de TVA lu sur la pièce'],
				'number' => [\data\AnonymizeSetting::KEEP, 'numéro de facture, fait de chiffres qui passent pour un SIRET', [\data\AnonymizeSetting::RESIDUE_SIRET]],
				'numberKey' => [\data\AnonymizeSetting::KEEP, 'numéro de facture normalisé, fait de chiffres qui passent pour un SIRET', [\data\AnonymizeSetting::RESIDUE_SIRET]],
				'installments' => [\data\AnonymizeSetting::KEEP, 'dates et montants des échéances lues, sans nom'],
				'vatByRate' => [\data\AnonymizeSetting::KEEP, 'montants de TVA par taux'],
				'currency' => [\data\AnonymizeSetting::KEEP, 'code de devise'],
				'text' => [\data\AnonymizeSetting::CLEAR, 'texte de la pièce, qui nomme tiers et personnes'],
			],
			'proof\\Suggestion' => [
				'hash' => [\data\AnonymizeSetting::KEEP, 'empreinte hexadécimale, dont une suite de chiffres passe pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
			],
		];

	}

}
?>
