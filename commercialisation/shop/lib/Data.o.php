<?php
namespace shop;

class DataObserverLib {

	public static function getAnonymizeRules(): array {

		return [
			'shop\\Date' => [
				'description' => [\data\AnonymizeSetting::CLEAR, 'message de la structure, qui peut nommer un lieu ou une personne'],
				'points' => [\data\AnonymizeSetting::KEEP, 'identifiants de points de retrait'],
				'catalogs' => [\data\AnonymizeSetting::KEEP, 'identifiants de catalogues'],
			],
			'shop\\Department' => [
				'icon' => [\data\AnonymizeSetting::KEEP, 'nom d\'icône'],
				'name' => [\data\AnonymizeSetting::KEEP, 'rayon de boutique'],
				'catalogs' => [\data\AnonymizeSetting::KEEP, 'identifiants de catalogues'],
			],
			'shop\\Design' => [
				'fqn' => [\data\AnonymizeSetting::KEEP, 'code de thème écrit par OTF'],
				'name' => [\data\AnonymizeSetting::KEEP, 'gabarit de boutique'],
			],
			'shop\\Point' => [
				'name' => [\data\AnonymizeSetting::FAKE, 'point de retrait, souvent le nom d\'une personne ou d\'un lieu privé', 'Point de retrait'],
				'zone' => [\data\AnonymizeSetting::CLEAR, 'zone de livraison'],
				'description' => [\data\AnonymizeSetting::CLEAR, 'texte libre'],
				'place' => [\data\AnonymizeSetting::CLEAR, 'lieu de retrait'],
				'address' => [\data\AnonymizeSetting::CLEAR, 'adresse de retrait'],
			],
			'shop\\Redirect' => [
				'fqn' => [\data\AnonymizeSetting::FAKE_SLUG, 'ancienne adresse d\'une boutique, formée sur son nom ; libellé distinct de celui des boutiques, qui partagent les mêmes numéros', 'ancienne-boutique'],
			],
			'shop\\Share' => [
				'label' => [\data\AnonymizeSetting::KEEP, 'intitulé de partage'],
			],
			'shop\\Shop' => [
				'fqn' => [\data\AnonymizeSetting::FAKE_SLUG, 'adresse de la boutique, formée sur son nom', 'boutique'],
				'name' => [\data\AnonymizeSetting::FAKE, 'nom de boutique, qui nomme la structure', 'Boutique'],
				'logo' => [\data\AnonymizeSetting::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'shop-logo'],
				'banner' => [\data\AnonymizeSetting::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'shop-banner'],
				'email' => [\data\AnonymizeSetting::FAKE_EMAIL, 'adresse de la boutique'],
				'openingDelivery' => [\data\AnonymizeSetting::CLEAR, 'message de la structure, qui peut nommer un lieu'],
				'paymentTransferHow' => [\data\AnonymizeSetting::CLEAR, 'consigne de virement, qui porte l\'IBAN'],
				'paymentOfflineHow' => [\data\AnonymizeSetting::CLEAR, 'consigne de paiement, qui peut porter une adresse'],
				'description' => [\data\AnonymizeSetting::CLEAR, 'présentation de la structure'],
				'terms' => [\data\AnonymizeSetting::CLEAR, 'conditions de vente, qui nomment la structure'],
				'limitCustomers' => [\data\AnonymizeSetting::KEEP, 'identifiants de clients'],
				'limitGroups' => [\data\AnonymizeSetting::KEEP, 'identifiants de groupes'],
				'customTitleFont' => [\data\AnonymizeSetting::KEEP, 'nom de police'],
				'customFont' => [\data\AnonymizeSetting::KEEP, 'nom de police'],
				'embedUrl' => [\data\AnonymizeSetting::CLEAR, 'adresse du site de la structure'],
				'commentCaption' => [\data\AnonymizeSetting::CLEAR, 'consigne du champ de commentaire écrite par la structure, où elle laisse ses coordonnées'],
			],
		];

	}

}
?>
