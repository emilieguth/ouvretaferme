<?php
namespace projection;

class StructureObserverLib {

	/**
	 * Le drapeau de lancement est un paramètre pour qu'un test lise la bêta, que le dev lance toujours.
	 */
	public static function getFeatures(bool $isActive = ProjectionSetting::IS_ACTIVE): array {

		return [
			'projection-projection' => [
				'launched' => $isActive,
				'accepts' => fn(\structure\Structure $eStructure): bool => ProjectionSetting::isBeta($eStructure),
			],
		];

	}

}
?>
