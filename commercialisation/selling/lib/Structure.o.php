<?php
namespace selling;

class StructureObserverLib {

	public static function createStructure(\structure\Structure $eStructure): void {
		ConfigurationLib::createForStructure($eStructure);
	}

	public static function getDuplicateCounts(\structure\Structure $eStructure): array {
		return SchoolLib::getDuplicateCounts($eStructure);
	}

	public static function getDemoModulesExclude(): array {

		return [
			// Une archive est un CSV figé à sa création : il garde le nom des personnes qui tenaient la caisse,
			// que l'anonymisation des comptes ne peut pas y réécrire.
			'selling\\Archive',
			// Une campagne porte les adresses de ses destinataires et un message signé de la structure d'origine.
			'selling\\Campaign',
			'selling\\Grid',
			'selling\\History',
			// Le lien pend à une invitation, que la copie écarte
			'selling\\CustomerInvite',
			// Le registre des documents déposés suit la même règle que ceux de la comptabilité : aucun registre ne se copie
			'selling\\ExternalRegister',
			'selling\\Pdf',
			'selling\\PdfContent',
			// Rien d'un poste de caisse ne part (décidé le 2026-11-14) : ni le service et son secret, ni
			// ses alertes, ni ses ventes en cours, ni les clés d'envoi de ses ventes en paiement différé, ni ses ventes
			// mises de côté. `DemoMarketDeviceSentinel` y tient tout module neuf de la famille.
			'selling\\MarketDevice',
			'selling\\MarketDeviceAlert',
			'selling\\MarketDeviceDraft',
			'selling\\MarketDeviceNotPaid',
			'selling\\MarketDeviceSetAside',
		];

	}

	// Les types d'événements des ventes sont communs à toutes les structures
	public static function getDemoModulesWhole(): array {
		return ['selling\\Event'];
	}

	public static function getDemoPropertiesExclude(): array {

		return [
			// Ce qu'un poste de caisse a posé sur la vente qu'il a envoyée part avec lui : son numéro de suite,
			// le maillon de sa chaîne, son sceau et l'heure qu'il a dite
			'selling\\Sale' => ['deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'marketSequence', 'marketChainHash', 'marketSeal', 'marketSoldAt'],
			'selling\\Invoice' => ['paymentCondition', 'header', 'footer', 'comment', 'customerElectronicAddress', 'structureElectronicAddress'],
			'selling\\Customer' => ['name', 'firstName', 'lastName', 'commercialName', 'contactName', 'email', 'phone', 'siret', 'vatNumber', 'electronicAddress', 'legalName', 'invoiceStreet1', 'invoiceStreet2', 'invoicePostcode', 'invoiceCity', 'deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'electronicAddress', 'orderFormEmail', 'deliveryNoteEmail', 'invoiceEmail'],
		];

	}

	// Ce que la démonstration montre bien que l'anonymisation ne le garde pas en clair (décidé le 2026-11-14)
	public static function getDemoPropertiesShow(): array {

		return [
			'selling\\CustomerGroup' => [
				'name' => 'intitulé du groupe de clients, lu dans les ventes et les tarifs',
			],
			'selling\\Item' => [
				'name' => 'libellé de la ligne de vente, sans lequel une vente ne se lit pas',
			],
		];

	}

}
?>
