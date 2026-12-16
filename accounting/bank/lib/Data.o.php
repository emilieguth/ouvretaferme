<?php
namespace bank;

class DataObserverLib {

	public static function getAnonymizeRules(): array {

		return [
			'bank\\Annotation' => [
				'text' => [\data\AnonymizeSetting::CLEAR, 'note libre sur une opération bancaire'],
			],
			'bank\\BankAccount' => [
				'bankId' => [\data\AnonymizeSetting::KEEP, 'code banque'],
				'accountId' => [\data\AnonymizeSetting::CLEAR, 'numéro de compte bancaire'],
				'accountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'iban' => [\data\AnonymizeSetting::CLEAR, 'IBAN de la structure'],
				'bic' => [\data\AnonymizeSetting::KEEP, 'code de la banque, qui n\'identifie pas le titulaire'],
				'description' => [\data\AnonymizeSetting::KEEP, 'libellé du compte (« Compte courant »)'],
				'enableBankingSessionId' => [\data\AnonymizeSetting::SECRET, 'session bancaire vivante'],
				'enableBankingAccountId' => [\data\AnonymizeSetting::SECRET, 'compte bancaire connecté'],
				'enableBankingIban' => [\data\AnonymizeSetting::SECRET, 'IBAN de la connexion bancaire'],
				'aspspName' => [\data\AnonymizeSetting::KEEP, 'nom de la banque'],
				'enableBankingBalanceType' => [\data\AnonymizeSetting::KEEP, 'code de type de solde'],
			],
			'bank\\Cashflow' => [
				'fitid' => [\data\AnonymizeSetting::KEEP, 'identifiant technique de l\'opération dans le relevé, fait de chiffres qui passent pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
				'name' => [\data\AnonymizeSetting::FAKE, 'libellé bancaire, qui nomme le payeur ou le bénéficiaire', 'Opération'],
				'memo' => [\data\AnonymizeSetting::CLEAR, 'complément de libellé bancaire'],
				'remittance' => [\data\AnonymizeSetting::CLEAR, 'lignes du libellé bancaire, qui nomment le payeur ou le bénéficiaire'],
				'thirdPartyIban' => [\data\AnonymizeSetting::CLEAR, 'IBAN du tiers'],
				'transactionCode' => [\data\AnonymizeSetting::KEEP, 'code d\'opération bancaire'],
				'fingerprint' => [\data\AnonymizeSetting::CLEAR, 'empreinte de dédoublonnage, faite des mots du libellé bancaire'],
				'proofReason' => [\data\AnonymizeSetting::KEEP, 'motif d\'un justificatif manquant, choisi dans une liste'],
				'proofReasonText' => [\data\AnonymizeSetting::CLEAR, 'raison tapée d\'un justificatif manquant, qui peut nommer un tiers'],
			],
			'bank\\Import' => [
				'filename' => [\data\AnonymizeSetting::CLEAR, 'nom du fichier de relevé'],
				'result' => [\data\AnonymizeSetting::KEEP, 'compteurs de l\'import et identifiants techniques des opérations, faits de chiffres qui passent pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
				'bankId' => [\data\AnonymizeSetting::KEEP, 'code banque'],
				'accountId' => [\data\AnonymizeSetting::CLEAR, 'numéro de compte bancaire'],
				'ofx' => [\data\AnonymizeSetting::CLEAR, 'relevé bancaire complet'],
				'raw' => [\data\AnonymizeSetting::CLEAR, 'relevé bancaire complet'],
				'refusal' => [\data\AnonymizeSetting::KEEP, 'motif du refus d\'un relevé PDF'],
				'hash' => [\data\AnonymizeSetting::FAKE_HASH, 'hash d\'un fichier privé du stockage, remplacé par la même empreinte salée que sa ligne de media\\Media, pour que les deux se rejoignent encore', 'bank-statement'],
				'fileHash' => [\data\AnonymizeSetting::CLEAR, 'empreinte du contenu du relevé déposé, qui confirme qui détient un fichier connu'],
			],
			'bank\\Reconciliation' => [
				'accountingHash' => [\data\AnonymizeSetting::KEEP, 'empreinte hexadécimale, dont une suite de chiffres passe pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
			],
		];

	}

}
?>
