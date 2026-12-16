<?php
namespace selling;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Les modules communs du package qu'une copie emporte, bornés par leur colonne `structure`. */
	public static function getExportModulesCommon(): array {

		return [
			'selling\\Configuration' => 'réglages de vente de la structure',
			'selling\\Customer' => 'clients de la structure',
			'selling\\CustomerGroup' => 'groupes de ses clients',
			'selling\\Grid' => 'prix par client ou par groupe',
			'selling\\History' => 'historique de ses ventes et de ses factures, que leur fiche affiche',
			'selling\\Invoice' => 'factures de la structure',
			'selling\\Item' => 'lignes de ses ventes',
			'selling\\Sale' => 'ventes de la structure',
			'selling\\StockSale' => 'lien entre un mouvement de stock et sa vente',
		];

	}

	/** Les référentiels communs du package : aucune ligne ne part, leurs identifiants restent dans la copie. */
	public static function getExportModulesReference(): array {

		return [
			'selling\\Event' => 'référentiel des événements de l\'historique des ventes',
		];

	}

	/** Ce qu'une copie n'emporte pas. */
	public static function getExportModulesOut(): array {

		return [
			'selling\\Archive' => 'archive figée en CSV, qui garde le nom des personnes qui tenaient la caisse',
			'selling\\Campaign' => 'campagnes d\'e-mails et leurs destinataires : le bac à sable n\'envoie rien',
			'selling\\CustomerInvite' => 'lien d\'un client à une invitation, qui ne part pas',
			'selling\\ExternalRegister' => 'registre commun des documents de vente déposés, tenu pour les tâches du parc',
			'selling\\MarketDevice' => 'postes de caisse appairés, avec leur clé et leur secret',
			'selling\\MarketDeviceAlert' => 'alertes d\'un poste de caisse, qui ne part pas',
			'selling\\MarketDeviceDraft' => 'ventes en cours d\'un poste de caisse, qui ne part pas',
			'selling\\MarketDeviceNotPaid' => 'clés d\'envoi des ventes en paiement différé d\'un poste de caisse, qui ne partent pas',
			'selling\\MarketDeviceSetAside' => 'tickets mis de côté d\'un poste de caisse, qui ne part pas',
			'selling\\Pdf' => 'documents générés, dont aucun fichier ne suit la copie',
			'selling\\PdfContent' => 'fichiers des documents générés, dont aucun ne suit la copie',
		];

	}

	/** Le rôle des colonnes du package que leur modèle ne dit pas : le rôle, le module visé, la raison. */
	public static function getExportProperties(): array {

		return [
			'selling\\Configuration' => [
				'documentSales' => [\portability\ExportLib::ROLE_VALUE, NULL, 'compteur de numérotation'],
				'documentInvoices' => [\portability\ExportLib::ROLE_VALUE, NULL, 'compteur de numérotation'],
				'documentCustomers' => [\portability\ExportLib::ROLE_VALUE, NULL, 'compteur de numérotation'],
			],
			'selling\\Customer' => [
				'document' => [\portability\ExportLib::ROLE_VALUE, NULL, 'numéro de client'],
				'groups' => [\portability\ExportLib::ROLE_JSON, 'selling\\CustomerGroup', 'liste de groupes de clients'],
			],
			'selling\\Grid' => [
				'priceSteps' => [\portability\ExportLib::ROLE_VALUE, NULL, 'paliers de prix, quantités et montants'],
			],
			'selling\\Invoice' => [
				'document' => [\portability\ExportLib::ROLE_VALUE, NULL, 'numéro de facture'],
				'sales' => [\portability\ExportLib::ROLE_JSON, 'selling\\Sale', 'liste des ventes facturées'],
				'deposits' => [\portability\ExportLib::ROLE_JSON, 'selling\\Invoice', 'liste des factures d\'acompte'],
				'vatByRate' => [\portability\ExportLib::ROLE_VALUE, NULL, 'TVA par taux'],
			],
			'selling\\Item' => [
				'shop' => [\portability\ExportLib::ROLE_ELEMENT, 'shop\\Shop', 'boutique de la vente, qui peut être celle d\'une autre structure'],
				'shopDate' => [\portability\ExportLib::ROLE_ELEMENT, 'shop\\Date', 'vente ouverte dans une boutique, qui peut être celle d\'une autre structure'],
			],
			'selling\\Sale' => [
				'document' => [\portability\ExportLib::ROLE_VALUE, NULL, 'numéro de vente'],
				'marketSales' => [\portability\ExportLib::ROLE_VALUE, NULL, 'nombre de ventes'],
				'marketSequence' => [\portability\ExportLib::ROLE_VALUE, NULL, 'rang dans le marché'],
				'sharedSales' => [\portability\ExportLib::ROLE_VALUE, NULL, 'nombre de ventes'],
				'crc32' => [\portability\ExportLib::ROLE_VALUE, NULL, 'somme de contrôle'],
				'vatByRate' => [\portability\ExportLib::ROLE_VALUE, NULL, 'TVA par taux'],
				'catalogs' => [\portability\ExportLib::ROLE_JSON, 'catalog\\Catalog', 'liste de catalogues, dont ceux d\'autres structures dans une boutique partagée'],
				'shop' => [\portability\ExportLib::ROLE_ELEMENT, 'shop\\Shop', 'boutique de la vente, qui peut être celle d\'une autre structure'],
				'shopDate' => [\portability\ExportLib::ROLE_ELEMENT, 'shop\\Date', 'vente ouverte dans une boutique, qui peut être celle d\'une autre structure'],
				'shopPoint' => [\portability\ExportLib::ROLE_ELEMENT, 'shop\\Point', 'point de retrait, qui peut être celui d\'une autre structure'],
				'sharedParent' => [\portability\ExportLib::ROLE_ELEMENT, 'selling\\Sale', 'vente mère d\'une boutique partagée, qui est celle d\'une autre structure'],
				'sharedCustomer' => [\portability\ExportLib::ROLE_ELEMENT, 'selling\\Customer', 'client de la structure qui tient la boutique partagée'],
			],
		];

	}

}
?>
