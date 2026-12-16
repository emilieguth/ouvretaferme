<?php
namespace invoicing;

class DataObserverLib {

	public static function getAnonymizeRules(): array {

		return [
			'invoicing\\Event' => [
				'statusCode' => [\data\AnonymizeSetting::KEEP, 'code de statut de la plateforme'],
				'statusText' => [\data\AnonymizeSetting::KEEP, 'libellé de statut de la plateforme'],
				'reason' => [\data\AnonymizeSetting::CLEAR, 'texte libre de l\'émetteur'],
				'details' => [\data\AnonymizeSetting::CLEAR, 'réponse complète de la plateforme'],
				'attachmentHash' => [\data\AnonymizeSetting::FAKE_HASH, 'hash d\'un fichier privé du stockage, remplacé par la même empreinte salée que sa ligne de media\\Media, pour que les deux se rejoignent encore', 'invoicing-event'],
				'attachmentFilename' => [\data\AnonymizeSetting::CLEAR, 'nom de fichier'],
			],
			'invoicing\\Invoicing' => [
				'processingRule' => [\data\AnonymizeSetting::KEEP, 'code de traitement'],
				'number' => [\data\AnonymizeSetting::KEEP, 'numéro de facture, fait de chiffres qui passent pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
				'comment' => [\data\AnonymizeSetting::CLEAR, 'texte libre'],
				'deposits' => [\data\AnonymizeSetting::KEEP, 'références d\'acomptes'],
				'depositsReference' => [\data\AnonymizeSetting::KEEP, 'numéros des factures d\'acompte, faits de chiffres qui passent pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
				'purchaseOrderReference' => [\data\AnonymizeSetting::KEEP, 'référence de commande, faite de chiffres qui passent pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
				'notes' => [\data\AnonymizeSetting::CLEAR, 'mentions libres de la facture'],
				'buyerElectronicAddress' => [\data\AnonymizeSetting::CLEAR, 'adresse électronique, dérivée du SIREN de l\'acheteur'],
				'buyerReference' => [\data\AnonymizeSetting::KEEP, 'référence acheteur'],
				'sellerElectronicAddress' => [\data\AnonymizeSetting::CLEAR, 'adresse électronique, dérivée du SIREN du vendeur'],
				'depositOfReference' => [\data\AnonymizeSetting::KEEP, 'numéro de la facture finale, fait de chiffres qui passent pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
				'allowances' => [\data\AnonymizeSetting::KEEP, 'remises'],
				'charges' => [\data\AnonymizeSetting::KEEP, 'frais'],
				'vatByRate' => [\data\AnonymizeSetting::KEEP, 'ventilation de TVA'],
				'vatDueDateCode' => [\data\AnonymizeSetting::KEEP, 'code de TVA'],
				'pdpStatus' => [\data\AnonymizeSetting::KEEP, 'statut'],
				'pdpPendingStatus' => [\data\AnonymizeSetting::KEEP, 'statut'],
				'accountingHash' => [\data\AnonymizeSetting::KEEP, 'empreinte hexadécimale, dont une suite de chiffres passe pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
				'raw' => [\data\AnonymizeSetting::CLEAR, 'facture électronique complète, avec les coordonnées des parties'],
				'rawUbl' => [\data\AnonymizeSetting::CLEAR, 'facture électronique complète, avec les coordonnées des parties'],
			],
			'invoicing\\Line' => [
				'identifier' => [\data\AnonymizeSetting::KEEP, 'identifiant de ligne, fait de chiffres qui passent pour un SIRET', [\data\AnonymizeSetting::RESIDUE_SIRET]],
				'name' => [\data\AnonymizeSetting::FAKE, 'libellé de ligne de facture, qui peut nommer une personne ou porter ses coordonnées', 'Article'],
				'description' => [\data\AnonymizeSetting::CLEAR, 'description libre de ligne'],
				'sellerIdentifier' => [\data\AnonymizeSetting::KEEP, 'référence produit du vendeur, faite de chiffres qui passent pour un SIRET', [\data\AnonymizeSetting::RESIDUE_SIRET]],
				'buyerIdentifier' => [\data\AnonymizeSetting::KEEP, 'référence produit de l\'acheteur'],
				'buyerOrderReference' => [\data\AnonymizeSetting::KEEP, 'référence de commande'],
				'buyerAccountingReference' => [\data\AnonymizeSetting::KEEP, 'référence comptable de l\'acheteur'],
				'unitCodeQuantity' => [\data\AnonymizeSetting::KEEP, 'code d\'unité'],
				'allowances' => [\data\AnonymizeSetting::KEEP, 'remises'],
				'attributes' => [\data\AnonymizeSetting::CLEAR, 'attributs de produit écrits par le vendeur, qui peuvent porter ses coordonnées'],
				'vatCode' => [\data\AnonymizeSetting::KEEP, 'code de TVA'],
				'vatDueDateCode' => [\data\AnonymizeSetting::KEEP, 'code de TVA'],
				'vatExemptionReason' => [\data\AnonymizeSetting::KEEP, 'mention d\'exonération normalisée'],
				'numberCode' => [\data\AnonymizeSetting::KEEP, 'code'],
				'accountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'proposedAccountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'dictionaryNature' => [\data\AnonymizeSetting::KEEP, 'code de nature, pris dans la liste de NatureLib'],
			],
			'invoicing\\OutgoingEvent' => [
				'statusCode' => [\data\AnonymizeSetting::KEEP, 'code de statut'],
				'options' => [\data\AnonymizeSetting::CLEAR, 'options d\'envoi, qui recopient des identifiants de la facture et ne servent qu\'à rejouer l\'envoi'],
				'attachmentHash' => [\data\AnonymizeSetting::FAKE_HASH, 'hash d\'un fichier privé du stockage, remplacé par la même empreinte salée que sa ligne de media\\Media, pour que les deux se rejoignent encore', 'invoicing-event'],
				'attachmentFilename' => [\data\AnonymizeSetting::CLEAR, 'nom de fichier'],
				'lastError' => [\data\AnonymizeSetting::CLEAR, 'réponse de la plateforme, qui cite les parties'],
			],
			'invoicing\\Pdf' => [
				'name' => [\data\AnonymizeSetting::CLEAR, 'nom de fichier, qui porte le nom de la structure'],
			],
			'invoicing\\PdfContent' => [
				'hash' => [\data\AnonymizeSetting::FAKE_HASH, 'hash d\'un fichier privé du stockage, remplacé par la même empreinte salée que sa ligne de media\\Media, pour que les deux se rejoignent encore', 'invoicing-pdf'],
			],
		];

	}

}
?>
