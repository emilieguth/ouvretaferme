<?php
namespace projection;

class DataObserverLib {

	public static function getAnonymizeRules(): array {

		return [
			'projection\\ProjectionLine' => [
				'source' => [\data\AnonymizeSetting::KEEP, 'source d\'une ligne du prévisionnel, choisie dans une liste'],
				'comment' => [\data\AnonymizeSetting::CLEAR, 'texte libre'],
			],
			'projection\\ProjectionInvestment' => [
				'name' => [\data\AnonymizeSetting::CLEAR, 'libellé libre d\'un investissement, qui peut nommer un lieu ou une personne'],
			],
		];

	}

}
?>
