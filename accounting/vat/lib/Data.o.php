<?php
namespace vat;

class DataObserverLib {

	public static function getAnonymizeRules(): array {

		return [
			'vat\\Declaration' => [
				'data' => [\data\AnonymizeSetting::KEEP, 'montants déclarés'],
				'collectedData' => [\data\AnonymizeSetting::KEEP, 'montants collectés, et factures reçues comptées en identifiants, dates et montants, sans donnée qui nomme quelqu\'un'],
				'refundApplicant' => [\data\AnonymizeSetting::CLEAR, 'nom du demandeur de remboursement'],
				'refundQuality' => [\data\AnonymizeSetting::KEEP, 'qualité du demandeur'],
				'refundIban' => [\data\AnonymizeSetting::CLEAR, 'IBAN déclaré'],
				'refundBic' => [\data\AnonymizeSetting::KEEP, 'code de la banque, qui n\'identifie pas le titulaire'],
				'refundPlace' => [\data\AnonymizeSetting::CLEAR, 'lieu de signature'],
			],
			'vat\\DeclarationPurchase' => [
				'hash' => [\data\AnonymizeSetting::KEEP, 'empreinte hexadécimale de l\'écriture de constatation, dont une suite de chiffres passe pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
			],
			'vat\\DeclarationProof' => [
				'thirdPartyName' => [\data\AnonymizeSetting::CLEAR, 'nom d\'un tiers recopié du justificatif'],
				'number' => [\data\AnonymizeSetting::CLEAR, 'numéro de facture, qui désigne avec sa date et son montant la pièce d\'un fournisseur réel'],
			],
		];

	}

}
?>
