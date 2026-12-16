<?php
namespace taxReturn;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Ce qu'une copie n'emporte pas. */
	public static function getExportModulesOut(): array {

		return [
			'taxReturn\\Deposit' => 'liasses déposées, dont la photo porte les associés en entier',
		];

	}

	/** Le rôle des colonnes du package que leur modèle ne dit pas : le rôle, le module visé, la raison. */
	public static function getExportProperties(): array {

		return [
			'taxReturn\\Associate' => [
				'shares' => [\portability\ExportLib::ROLE_VALUE, NULL, 'nombre de parts'],
				'compensation' => [\portability\ExportLib::ROLE_VALUE, NULL, 'montant'],
				'interest' => [\portability\ExportLib::ROLE_VALUE, NULL, 'montant'],
				'youngFarmerAllowance' => [\portability\ExportLib::ROLE_VALUE, NULL, 'montant'],
			],
			'taxReturn\\Entry' => [
				'value' => [\portability\ExportLib::ROLE_VALUE, NULL, 'montant d\'une case'],
				'computed' => [\portability\ExportLib::ROLE_VALUE, NULL, 'montant calculé d\'une case'],
			],
			'taxReturn\\Subsidiary' => [
				'shares' => [\portability\ExportLib::ROLE_VALUE, NULL, 'nombre de parts'],
			],
		];

	}

}
?>
