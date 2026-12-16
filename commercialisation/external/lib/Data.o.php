<?php
namespace external;

class DataObserverLib {

	public static function getAnonymizeTruncate(): array {

		return [
			'external\\File' => [\data\AnonymizeSetting::TRUNCATE_ALL, 'photo ou PDF de chaque document de vente déposé, dont l\'en-tête porte le nom, l\'adresse et le téléphone de la structure, celui d\'une facture le nom et l\'adresse du client : les fichiers ne partent pas, et leurs lignes ne servent à rien sans eux', ['external-file']],
		];

	}

	public static function getAnonymizeRules(): array {

		return [
			'external\\Document' => [
				'scale' => [\data\AnonymizeSetting::KEEP, 'numéro de la balance'],
				'report' => [\data\AnonymizeSetting::KEEP, 'numéro du rapport de la balance'],
				'number' => [\data\AnonymizeSetting::KEEP, 'numéro de facture ou de ticket de caisse'],
				'software' => [\data\AnonymizeSetting::KEEP, 'nom du logiciel émetteur'],
				'datePhrase' => [\data\AnonymizeSetting::CLEAR, 'phrase d\'un client recopiée d\'une conversation, qui peut nommer une personne ou un lieu'],
				'vatRates' => [\data\AnonymizeSetting::KEEP, 'taux et montants de TVA seuls, en json, qui ne se réécrit pas valeur par valeur'],
				'seller' => [\data\AnonymizeSetting::CLEAR, 'émetteur imprimé sur le document : nom, SIRET, adresse et e-mail, qui peuvent désigner une personne'],
				'buyer' => [\data\AnonymizeSetting::CLEAR, 'client imprimé sur le document : nom, SIRET, adresse et e-mail, qui peuvent désigner une personne'],
				'remarks' => [\data\AnonymizeSetting::CLEAR, 'phrases recopiées du document, qui peuvent nommer le client ou un dépositaire'],
			],
			'external\\Line' => [
				'number' => [\data\AnonymizeSetting::KEEP, 'numéro ou référence d\'article imprimé sur le document'],
				'label' => [\data\AnonymizeSetting::KEEP, 'libellé d\'article imprimé sur le document, un nom de produit'],
				'unitPrinted' => [\data\AnonymizeSetting::CLEAR, 'unité imprimée, ou mots d\'un client autour d\'une quantité recopiés d\'une conversation, qui peuvent nommer quelqu\'un'],
			],
			'external\\Mapping' => [
				'number' => [\data\AnonymizeSetting::KEEP, 'numéro ou référence d\'article imprimé sur le document'],
				'label' => [\data\AnonymizeSetting::KEEP, 'libellé d\'article imprimé sur le document, un nom de produit'],
			],
			'external\\SheetMapping' => [
				'label' => [\data\AnonymizeSetting::FAKE, 'nom d\'une AMAP lu sur sa feuille AmapJ, qui peut porter le nom d\'une personne ou d\'un lieu, et reste unique par logiciel', 'AMAP'],
			],
		];

	}

}
?>
