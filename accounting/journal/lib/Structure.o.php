<?php
namespace journal;

class StructureObserverLib {

	// L'intitulé d'une ligne de modèle d'écriture est tapé librement et peut nommer un tiers réel
	public static function getDemoPropertiesExclude(): array {

		return [
			'journal\\PatternLine' => ['description'],
		];

	}

}
?>
