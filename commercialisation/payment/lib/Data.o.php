<?php
namespace payment;

class DataObserverLib {

	public static function getAnonymizeRules(): array {

		return [
			'payment\\Link' => [
				'paymentLinkId' => [\data\AnonymizeSetting::SECRET, 'lien de paiement vivant en production'],
				'checkoutId' => [\data\AnonymizeSetting::SECRET, 'page de paiement SumUp vivante en production'],
				'url' => [\data\AnonymizeSetting::SECRET, 'lien de paiement vivant en production'],
				'redirectUrl' => [\data\AnonymizeSetting::KEEP, 'adresse de retour dans le produit'],
			],
			'payment\\Method' => [
				'name' => [\data\AnonymizeSetting::FAKE, 'intitulé de moyen de paiement écrit par la structure, qui peut porter un nom ou un numéro', 'Moyen de paiement'],
				'fqn' => [\data\AnonymizeSetting::KEEP, 'code de moyen de paiement'],
				'cardProviderOther' => [\data\AnonymizeSetting::FAKE, 'nom de prestataire de carte bancaire écrit par la structure, qui peut porter un nom', 'Prestataire'],
				'phone' => [\data\AnonymizeSetting::FAKE_PHONE, 'numéro de téléphone Wero de la structure, souvent celui d\'une personne'],
				'limitCustomers' => [\data\AnonymizeSetting::KEEP, 'identifiants de clients'],
				'limitGroups' => [\data\AnonymizeSetting::KEEP, 'identifiants de groupes'],
				'excludeCustomers' => [\data\AnonymizeSetting::KEEP, 'identifiants de clients'],
				'excludeGroups' => [\data\AnonymizeSetting::KEEP, 'identifiants de groupes'],
			],
			'payment\\Payment' => [
				'methodName' => [\data\AnonymizeSetting::KEEP, 'intitulé de moyen de paiement'],
				'onlineCheckoutId' => [\data\AnonymizeSetting::CLEAR, 'référence de paiement en ligne de production'],
				'externalId' => [\data\AnonymizeSetting::KEEP, 'identifiant de transaction du prestataire, sans usage hors de son compte, dont les chiffres passent pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
				'accountingHash' => [\data\AnonymizeSetting::KEEP, 'jeton tiré au hasard (`\journal\OperationLib::generateHash()`) qui relie le règlement à son groupe d\'écritures, copié avec lui, et ne se calcule sur aucune donnée ; ses chiffres passent pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
			],
			'payment\\Wallet' => [
				'accountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'description' => [\data\AnonymizeSetting::CLEAR, 'libellé saisi, qui peut nommer un client'],
				'accountingHash' => [\data\AnonymizeSetting::KEEP, 'empreinte hexadécimale, dont une suite de chiffres passe pour un téléphone ou un SIRET', [\data\AnonymizeSetting::RESIDUE_PHONE, \data\AnonymizeSetting::RESIDUE_SIRET]],
			],
		];

	}

}
?>
