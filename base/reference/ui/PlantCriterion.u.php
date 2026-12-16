<?php
namespace reference;

class PlantCriterionUi {

	/**
	 * Describe properties
	 */
	public static function p(string $property): \PropertyDescriber {

		$d = PlantCriterion::model()->describer($property, [
			'name' => s("Critère"),
			'type' => s("Famille"),
		]);

		switch($property) {

			case 'type' :
				// Chaque famille répond à une question que se pose la personne qui
				// choisit une variété, d'où des intitulés de son point de vue.
				$d->values = [
					PlantCriterion::PRODUCTION => s("Production"),
					PlantCriterion::RESISTANCE => s("Résistances"),
					PlantCriterion::WORK => s("Travail"),
					PlantCriterion::QUALITY => s("Commercialisation"),
				];
				$d->required = TRUE;
				break;

		}

		return $d;

	}

}
?>
