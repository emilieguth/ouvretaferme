<?php
namespace cash;

class DataObserverLib {

	public static function getAnonymizeRules(): array {

		return [
			'cash\\Archive' => [
				'sha256' => [\data\AnonymizeSetting::KEEP, 'empreinte hexadécimale, dont une suite de chiffres passe pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
				'csv' => [\data\AnonymizeSetting::CLEAR, 'export complet d\'un cahier de caisse'],
			],
			'cash\\Cash' => [
				'description' => [\data\AnonymizeSetting::CLEAR, 'libellé saisi, qui peut nommer un client'],
				'accountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'accountingHash' => [\data\AnonymizeSetting::KEEP, 'empreinte hexadécimale, dont une suite de chiffres passe pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
				'proofReason' => [\data\AnonymizeSetting::KEEP, 'motif d\'un justificatif manquant, choisi dans une liste'],
				'proofReasonText' => [\data\AnonymizeSetting::CLEAR, 'raison tapée d\'un justificatif manquant, qui peut nommer un tiers'],
			],
			'cash\\Import' => [
				'result' => [\data\AnonymizeSetting::KEEP, 'compteurs de l\'import et identifiants techniques des transactions, faits de chiffres qui passent pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
				'raw' => [\data\AnonymizeSetting::CLEAR, 'réponse complète du prestataire de paiement'],
				'rawPayouts' => [\data\AnonymizeSetting::CLEAR, 'réponse complète du prestataire de paiement'],
			],
			'cash\\Register' => [
				'accountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'bankAccountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'feeAccountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'selectedMonth' => [\data\AnonymizeSetting::KEEP, 'mois affiché'],
			],
			'cash\\Transaction' => [
				'paymentExternalId' => [\data\AnonymizeSetting::KEEP, 'identifiant de transaction du prestataire, sans usage hors de son compte, dont les chiffres passent pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
				'externalId' => [\data\AnonymizeSetting::KEEP, 'identifiant de transaction du prestataire, sans usage hors de son compte, dont les chiffres passent pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
				'balanceId' => [\data\AnonymizeSetting::KEEP, 'identifiant de mouvement du prestataire'],
				'description' => [\data\AnonymizeSetting::CLEAR, 'libellé du prestataire, qui peut nommer un client'],
				'dispute' => [\data\AnonymizeSetting::KEEP, 'identifiant de litige du prestataire, sans usage hors de son compte'],
			],
		];

	}

}
?>
