<?php
namespace account;

class DataObserverLib {

	public static function getAnonymizeRules(): array {

		return [
			'account\\Account' => [
				'class' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'description' => [\data\AnonymizeSetting::REFERENCE, 'libellé du compte : celui du plan de référence, ou celui que la structure a écrit, qui peut nommer une personne', 'Compte'],
				'vatClass' => [\data\AnonymizeSetting::KEEP, 'code de classe de TVA'],
			],
			'account\\AncillaryMove' => [
				'parentClass' => [\data\AnonymizeSetting::KEEP, 'numéro de compte, chiffres seuls'],
				'operations' => [\data\AnonymizeSetting::KEEP, 'identifiants seuls, en json, qui ne se réécrit pas valeur par valeur'],
				'cashes' => [\data\AnonymizeSetting::KEEP, 'identifiants et empreintes seuls, en json, qui ne se réécrit pas valeur par valeur'],
				'products' => [\data\AnonymizeSetting::KEEP, 'identifiants et noms de propriétés seuls, en json, qui ne se réécrit pas valeur par valeur'],
			],
			'account\\Configuration' => [
				'profileAccountNumber' => [\data\AnonymizeSetting::KEEP, 'racines de compte de vente par profil de produit, en json, chiffres seuls sur les lignes de la dev ; le json ne se réécrit pas valeur par valeur'],
				'vatRof' => [\data\AnonymizeSetting::KEEP, 'code d\'obligation de TVA (TVA1 à TVA999), sans rien d\'une personne'],
				'taxReturnRof' => [\data\AnonymizeSetting::KEEP, 'code d\'obligation de la liasse (BA1 à BA99999, IS1 à IS99999), sans rien d\'une personne'],
			],
		];

	}

}
?>
