<?php
namespace selling;

class DataObserverLib {

	public static function getAnonymizeTruncate(): array {

		return [
			'selling\\MarketDeviceDraft' => [\data\AnonymizeSetting::TRUNCATE_ALL, 'ventes en cours des postes de caisse, éphémères, qui citent un client'],
		];

	}

	public static function getAnonymizeRules(): array {

		return [
			'selling\\Archive' => [
				'sha256' => [\data\AnonymizeSetting::KEEP, 'empreinte technique'],
				'csv' => [\data\AnonymizeSetting::CLEAR, 'export complet des ventes'],
			],
			'selling\\Campaign' => [
				'to' => [\data\AnonymizeSetting::CLEAR, 'liste des destinataires'],
				'subject' => [\data\AnonymizeSetting::FAKE, 'objet écrit par la structure, qui la nomme souvent', 'Campagne'],
				'content' => [\data\AnonymizeSetting::CLEAR, 'message écrit par la structure, signé de son nom'],
				'attachment' => [\data\AnonymizeSetting::CLEAR, 'pièce jointe, dont la table est vidée avec celle des e-mails en attente'],
				'attachmentName' => [\data\AnonymizeSetting::CLEAR, 'nom du fichier joint, choisi par la structure, qui la nomme souvent'],
				'consent' => [\data\AnonymizeSetting::CLEAR, 'adresses e-mail des destinataires consentants'],
				'limited' => [\data\AnonymizeSetting::CLEAR, 'adresses e-mail des destinataires retenus'],
			],
			'selling\\Configuration' => [
				'paymentMode' => [\data\AnonymizeSetting::CLEAR, 'consigne de paiement, qui porte souvent l\'IBAN'],
				'orderFormPaymentCondition' => [\data\AnonymizeSetting::CLEAR, 'mentions de la structure, qui portent souvent son IBAN'],
				'orderFormHeader' => [\data\AnonymizeSetting::CLEAR, 'mentions de la structure, qui portent souvent son adresse'],
				'orderFormFooter' => [\data\AnonymizeSetting::CLEAR, 'mentions de la structure, qui portent souvent son adresse'],
				'deliveryNoteHeader' => [\data\AnonymizeSetting::CLEAR, 'mentions de la structure, qui portent souvent son adresse'],
				'deliveryNoteFooter' => [\data\AnonymizeSetting::CLEAR, 'mentions de la structure, qui portent souvent son adresse'],
				'defaultElectronicAddress' => [\data\AnonymizeSetting::CLEAR, 'adresse électronique, dérivée du SIREN'],
				'invoicePrefix' => [\data\AnonymizeSetting::KEEP, 'préfixe de numérotation'],
				'invoicePaymentCondition' => [\data\AnonymizeSetting::CLEAR, 'mentions de la structure, qui portent souvent son IBAN'],
				'invoiceHeader' => [\data\AnonymizeSetting::CLEAR, 'mentions de la structure, qui portent souvent son adresse'],
				'invoiceFooter' => [\data\AnonymizeSetting::CLEAR, 'mentions de la structure, qui portent souvent son adresse'],
				'invoiceCollection' => [\data\AnonymizeSetting::CLEAR, 'mention écrite par la structure, qui peut porter son IBAN'],
				'invoiceLateFees' => [\data\AnonymizeSetting::KEEP, 'mention légale type'],
				'invoiceDiscount' => [\data\AnonymizeSetting::CLEAR, 'mention écrite par la structure, qui peut porter son IBAN'],
				'walletCustomerAccountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'walletGiftVoucherAccountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
			],
			'selling\\Customer' => [
				'name' => [\data\AnonymizeSetting::FAKE, 'nom d\'un client', 'Client'],
				'firstName' => [\data\AnonymizeSetting::FAKE, 'prénom d\'un client', 'Prénom'],
				'lastName' => [\data\AnonymizeSetting::FAKE, 'nom d\'un client', 'Nom'],
				'commercialName' => [\data\AnonymizeSetting::FAKE, 'enseigne d\'un client', 'Enseigne'],
				'legalName' => [\data\AnonymizeSetting::CLEAR, 'raison sociale d\'un client'],
				'number' => [\data\AnonymizeSetting::KEEP, 'numéro de client'],
				'email' => [\data\AnonymizeSetting::FAKE_EMAIL, 'adresse d\'un client'],
				'phone' => [\data\AnonymizeSetting::FAKE_PHONE, 'téléphone d\'un client'],
				'contactName' => [\data\AnonymizeSetting::CLEAR, 'nom d\'un contact'],
				'groups' => [\data\AnonymizeSetting::KEEP, 'identifiants de groupes'],
				'orderFormEmail' => [\data\AnonymizeSetting::FAKE_EMAIL, 'adresse d\'un client'],
				'deliveryNoteEmail' => [\data\AnonymizeSetting::FAKE_EMAIL, 'adresse d\'un client'],
				'invoiceEmail' => [\data\AnonymizeSetting::FAKE_EMAIL, 'adresse d\'un client'],
				'invoiceStreet1' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un client'],
				'invoiceStreet2' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un client'],
				'invoicePostcode' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un client'],
				'invoiceCity' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un client'],
				'electronicAddress' => [\data\AnonymizeSetting::CLEAR, 'adresse électronique, dérivée du SIREN'],
				'siret' => [\data\AnonymizeSetting::CLEAR, 'SIRET d\'un client'],
				'vatNumber' => [\data\AnonymizeSetting::CLEAR, 'numéro de TVA d\'un client'],
				'deliveryStreet1' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un client'],
				'deliveryStreet2' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un client'],
				'deliveryPostcode' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un client'],
				'deliveryCity' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un client'],
				'accountingAccountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte auxiliaire du client, formé sur son nom'],
			],
			'selling\\CustomerGroup' => [
				'name' => [\data\AnonymizeSetting::FAKE, 'intitulé choisi par la structure, qui porte parfois le nom d\'un client', 'Groupe'],
			],
			'selling\\Event' => [
				'fqn' => [\data\AnonymizeSetting::KEEP, 'code d\'événement écrit par OTF'],
				'name' => [\data\AnonymizeSetting::KEEP, 'intitulé d\'événement'],
			],
			'selling\\ExternalRegister' => [
				'software' => [\data\AnonymizeSetting::KEEP, 'nom d\'un logiciel de caisse'],
				'readLines' => [\data\AnonymizeSetting::KEEP, 'numéros d\'article, quantités, unités, montants et empreinte, sans libellé ni personne'],
			],
			'selling\\Grid' => [
				'priceSteps' => [\data\AnonymizeSetting::KEEP, 'paliers de prix'],
			],
			'selling\\History' => [
				'comment' => [\data\AnonymizeSetting::CLEAR, 'texte libre'],
			],
			'selling\\Invoice' => [
				'number' => [\data\AnonymizeSetting::KEEP, 'numéro de facture'],
				'customerElectronicAddress' => [\data\AnonymizeSetting::CLEAR, 'adresse électronique, dérivée du SIREN'],
				'structureElectronicAddress' => [\data\AnonymizeSetting::CLEAR, 'adresse électronique, dérivée du SIREN'],
				'sales' => [\data\AnonymizeSetting::KEEP, 'identifiants de ventes'],
				'deposits' => [\data\AnonymizeSetting::KEEP, 'références d\'acomptes'],
				'comment' => [\data\AnonymizeSetting::CLEAR, 'texte libre'],
				'vatByRate' => [\data\AnonymizeSetting::KEEP, 'ventilation de TVA'],
				'accountingHash' => [\data\AnonymizeSetting::KEEP, 'empreinte technique'],
				'paymentCondition' => [\data\AnonymizeSetting::CLEAR, 'mentions de la structure, qui portent souvent son IBAN'],
				'header' => [\data\AnonymizeSetting::CLEAR, 'mentions de la structure, qui portent souvent son adresse'],
				'footer' => [\data\AnonymizeSetting::CLEAR, 'mentions de la structure, qui portent souvent son adresse'],
			],
			'selling\\Item' => [
				'name' => [\data\AnonymizeSetting::FAKE, 'libellé de ligne de vente, qui porte parfois le nom du client', 'Article'],
				'reference' => [\data\AnonymizeSetting::KEEP, 'référence de produit'],
				'additional' => [\data\AnonymizeSetting::CLEAR, 'complément écrit sur la ligne, qui peut nommer le client'],
				'origin' => [\data\AnonymizeSetting::KEEP, 'origine'],
				'accountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
			],
			'selling\\MarketDevice' => [
				'key' => [\data\AnonymizeSetting::KEEP, 'identifiant technique tiré par l\'appareil, sans donnée personnelle'],
				'secret' => [\data\AnonymizeSetting::SECRET, 'secret de scellement tiré par l\'appareil, hors des données signées du service'],
				'chainHash' => [\data\AnonymizeSetting::KEEP, 'empreinte technique tirée par l\'appareil, sans donnée personnelle'],
			],
			'selling\\MarketDeviceAlert' => [
				'chainHashExpected' => [\data\AnonymizeSetting::KEEP, 'empreinte technique tirée par l\'appareil, sans donnée personnelle'],
			],
			'selling\\MarketDeviceNotPaid' => [
				'key' => [\data\AnonymizeSetting::KEEP, 'identifiant technique tiré par l\'appareil pour un envoi en paiement différé, sans donnée personnelle'],
				'sha256' => [\data\AnonymizeSetting::KEEP, 'empreinte technique de l\'envoi'],
			],
			'selling\\MarketDeviceSetAside' => [
				'key' => [\data\AnonymizeSetting::KEEP, 'identifiant technique tiré par l\'appareil pour une vente déclarée, sans donnée personnelle'],
				'content' => [\data\AnonymizeSetting::KEEP, 'ids, nombres, heure de vente et empreintes tirés par l\'appareil, aucun libellé'],
				'sha256' => [\data\AnonymizeSetting::KEEP, 'empreinte technique du contenu'],
			],
			'selling\\Pdf' => [
				'name' => [\data\AnonymizeSetting::CLEAR, 'nom de fichier, qui porte le nom du client'],
			],
			'selling\\PdfContent' => [
				'hash' => [\data\AnonymizeSetting::FAKE_HASH, 'hash d\'un fichier privé du stockage, remplacé par la même empreinte salée que sa ligne de media\\Media, pour que les deux se rejoignent encore', 'pdf-content'],
			],
			'selling\\Sale' => [
				'vatByRate' => [\data\AnonymizeSetting::KEEP, 'ventilation de TVA'],
				'accountingHash' => [\data\AnonymizeSetting::KEEP, 'empreinte technique'],
				'marketChainHash' => [\data\AnonymizeSetting::KEEP, 'empreinte technique tirée par l\'appareil, sans donnée personnelle'],
				'marketSeal' => [\data\AnonymizeSetting::KEEP, 'sceau technique calculé par l\'appareil, sans donnée personnelle'],
				'catalogs' => [\data\AnonymizeSetting::KEEP, 'identifiants de catalogues'],
				'orderFormPaymentCondition' => [\data\AnonymizeSetting::CLEAR, 'mentions de la structure, qui portent souvent son IBAN'],
				'orderFormHeader' => [\data\AnonymizeSetting::CLEAR, 'mentions de la structure, qui portent souvent son adresse'],
				'orderFormFooter' => [\data\AnonymizeSetting::CLEAR, 'mentions de la structure, qui portent souvent son adresse'],
				'deliveryNoteHeader' => [\data\AnonymizeSetting::CLEAR, 'mentions de la structure, qui portent souvent son adresse'],
				'deliveryNoteFooter' => [\data\AnonymizeSetting::CLEAR, 'mentions de la structure, qui portent souvent son adresse'],
				'shopComment' => [\data\AnonymizeSetting::CLEAR, 'message libre du client'],
				'deliveryStreet1' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un client'],
				'deliveryStreet2' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un client'],
				'deliveryPostcode' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un client'],
				'deliveryCity' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un client'],
				'comment' => [\data\AnonymizeSetting::CLEAR, 'texte libre'],
			],
		];

	}

}
?>
