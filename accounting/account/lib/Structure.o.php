<?php
namespace account;

class StructureObserverLib {

	/**
	 * Les activités annexes. Le drapeau de lancement est un paramètre pour qu'un test lise la
	 * fonctionnalité lancée, qu'aucune base ne lance encore.
	 */
	public static function getFeatures(bool $isActive = AccountSetting::IS_ANCILLARY_ACTIVE): array {

		return [
			'account-ancillary' => [
				'launched' => $isActive,
				'accepts' => fn(\structure\Structure $eStructure): bool => in_array($eStructure['id'], AccountSetting::ANCILLARY_STRUCTURE_BETA),
			],
		];

	}

}
?>
