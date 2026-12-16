<?php
namespace thirdParty;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Le rôle des colonnes du package que leur modèle ne dit pas : le rôle, le module visé, la raison. */
	public static function getExportProperties(): array {

		return [
			'thirdParty\\ThirdParty' => [
				'electronicAddresses' => [\portability\ExportLib::ROLE_VALUE, NULL, 'adresses de facturation électronique du tiers'],
				'memos' => [\portability\ExportLib::ROLE_VALUE, NULL, 'libellés bancaires appris, en clés avec leur poids'],
				'fingerprints' => [\portability\ExportLib::ROLE_VALUE, NULL, 'empreintes du nom du tiers, en clés avec leur poids'],
				'roles' => [\portability\ExportLib::ROLE_VALUE, NULL, 'nombre d\'écritures par rôle'],
				'normalizedName' => [\portability\ExportLib::ROLE_VALUE, NULL, 'mots du nom du tiers'],
			],
		];

	}

}
?>
