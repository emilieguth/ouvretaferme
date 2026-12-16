<?php
namespace cash;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Ce qu'une copie n'emporte pas. */
	public static function getExportModulesOut(): array {

		return [
			'cash\\Import' => 'imports des transactions du prestataire d\'encaissement, dont le compte rendu liste les identifiants chez lui',
			'cash\\Transaction' => 'transactions du prestataire d\'encaissement, identifiées chez lui par une colonne qui n\'accepte pas d\'être vide',
		];

	}

	/** Les modules dont une ligne ne part qu'avec la ligne qu'elle vise : la propriété qui la vise, puis la raison. */
	public static function getExportModulesFollow(): array {

		return [
			'cash\\Cash' => ['register', 'lignes d\'un cahier ; celles d\'un cahier supprimé restent, marquées supprimées, sans lui (`RegisterLib::delete()`)'],
		];

	}

	/** Le rôle des colonnes du package que leur modèle ne dit pas : le rôle, le module visé, la raison. */
	public static function getExportProperties(): array {

		return [
			'cash\\Cash' => [
				'position' => [\portability\ExportLib::ROLE_VALUE, NULL, 'rang dans le cahier'],
			],
			'cash\\Register' => [
				'stripe' => [\portability\ExportLib::ROLE_EMPTY, NULL, 'identifiant du compte Stripe en production, que le bac à sable lirait comme relié'],
				'sumup' => [\portability\ExportLib::ROLE_EMPTY, NULL, 'identifiant du compte SumUp en production, que le bac à sable lirait comme relié'],
				'operations' => [\portability\ExportLib::ROLE_VALUE, NULL, 'nombre de lignes'],
			],
		];

	}

}
?>
