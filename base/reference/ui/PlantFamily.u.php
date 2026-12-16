<?php
namespace reference;

/**
 * Ui class for families
 *
 */
class PlantFamilyUi {

	public static function getLetterVignette(PlantFamily $ePlantFamily): string {

		\Asset::css('plant', 'family.css');

		if($ePlantFamily->empty()) {

			return '<div class="family-vignette-letter family-vignette-letter-empty">–</div>';

		} else {

			$ePlantFamily->expects(['name', 'color']);

			return '<div class="family-vignette-letter" style="background-color: '.$ePlantFamily['color'].'">'.mb_substr($ePlantFamily['name'], 0, 2).'</div>';

		}


	}

	/**
	 * Describe properties
	 */
	public static function p(string $property): \PropertyDescriber {

		$d = PlantFamily::model()->describer($property, [
			'name' => s("Nom"),
			'fqn' => s("Nom qualifié"),
			'color' => s("Couleur"),
		]);

		return $d;

	}

}
?>
