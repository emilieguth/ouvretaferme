<?php
namespace payment;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Les modules communs du package qu'une copie emporte, bornés par leur colonne `structure`. */
	public static function getExportModulesCommon(): array {

		return [
			'payment\\Configuration' => 'réglages de paiement de la structure',
			'payment\\Method' => 'moyens de paiement de la structure ; les lignes sans structure sont le référentiel commun',
			'payment\\Payment' => 'règlements de ses ventes et de ses factures',
			'payment\\Wallet' => 'mouvements des cagnottes de ses clients',
		];

	}

	/** Ce qu'une copie n'emporte pas. */
	public static function getExportModulesOut(): array {

		return [
			'payment\\DateEnrollmentSale' => 'vente née d\'une inscription à une formation, que la copie n\'emporte pas',
			'payment\\Link' => 'liens de paiement ouverts chez un prestataire, que le bac à sable ne peut pas suivre',
		];

	}

	/** Les modules dont une ligne ne part qu'avec la ligne qu'elle vise : la propriété qui la vise, puis la raison. */
	public static function getExportModulesFollow(): array {

		return [
			'payment\\Wallet' => ['customer', 'mouvements de la cagnotte d\'un client ; d\'anciennes lignes visent un client supprimé, ce que `CustomerLib::delete()` refuse désormais'],
		];

	}

	/** Le rôle des colonnes du package que leur modèle ne dit pas : le rôle, le module visé, la raison. */
	public static function getExportProperties(): array {

		return [
			'payment\\Configuration' => [
				'cardPartner' => [\portability\ExportLib::ROLE_EMPTY, NULL, 'prestataire d\'encaissement choisi, dont la connexion ne part pas'],
			],
			'payment\\Method' => [
				'limitCustomers' => [\portability\ExportLib::ROLE_JSON, 'selling\\Customer', 'liste de clients'],
				'limitGroups' => [\portability\ExportLib::ROLE_JSON, 'selling\\CustomerGroup', 'liste de groupes de clients'],
				'excludeCustomers' => [\portability\ExportLib::ROLE_JSON, 'selling\\Customer', 'liste de clients'],
				'excludeGroups' => [\portability\ExportLib::ROLE_JSON, 'selling\\CustomerGroup', 'liste de groupes de clients'],
			],
			'payment\\Payment' => [
				'partnerId' => [\portability\ExportLib::ROLE_EMPTY, NULL, 'identifiant d\'un événement chez la plateforme agréée de la production'],
				'onlineCheckoutId' => [\portability\ExportLib::ROLE_EMPTY, NULL, 'identifiant d\'une session de paiement chez le prestataire de la production'],
				'externalId' => [\portability\ExportLib::ROLE_EMPTY, NULL, 'identifiant du paiement chez le prestataire de la production'],
			],
		];

	}

}
?>
