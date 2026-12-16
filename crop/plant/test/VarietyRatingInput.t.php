<?php
namespace plant;

/**
 * Ce que les étoiles de l'écran de notation postent, lu par le `build()` des actions (`doRate`,
 * `doRateOverall`, `varietyRating.p.php`). Les notes sont des radios (`\main\DesignUi::getRatingField()`) :
 * une note jamais touchée ne poste rien, la croix « sans avis » poste une chaîne vide, une étoile poste
 * sa valeur. Les deux premiers donnent NULL sur la note globale et aucune note sur un critère.
 *
 * Le décor est la ferme F1 : la variété et les critères sont posés dans la transaction de la méthode.
 *
 * Lancement : dev/test package=plant file=VarietyRatingInput
 */
class VarietyRatingInputTest extends PlantFixtureTest {

	/**
	 * Hors de build() : un critère du référentiel ne se crée par aucun formulaire de ce paquet.
	 */
	private function createCriterion(): \reference\PlantCriterion {

		$ePlantCriterion = new \reference\PlantCriterion(['name' => 'Critère '.uniqid(), 'type' => \reference\PlantCriterion::QUALITY, 'status' => \reference\PlantCriterion::ACTIVE]);

		\reference\PlantCriterion::model()->insert($ePlantCriterion);

		return $ePlantCriterion;

	}

	/**
	 * Une variété dont l'espèce retient les critères donnés, sans référence commune : le tiroir ne
	 * propose alors que ceux-là, et `buildFromInput()` ne lit qu'eux.
	 */
	private function createVarietyWithCriteria(array $cPlantCriterion): Variety {

		$eVariety = $this->createVariety();

		$eVariety['plant']['criteria'] = array_map(fn(\reference\PlantCriterion $e) => $e['id'], $cPlantCriterion);
		$eVariety['plant']['reference'] = new \reference\Plant();

		return $eVariety;

	}

	private function build(Variety $eVariety, array $properties, array $input): \FailWatch {

		$fw = new \FailWatch();

		$eVariety->build($properties, $input, new \PropertyList('update'));

		return $fw;

	}

	public function testUntouchedPostsNothing(): void {

		$ePlantCriterion = $this->createCriterion();
		$eVariety = $this->createVarietyWithCriteria([$ePlantCriterion]);

		$fw = $this->build($eVariety, ['ratingOverall', 'ratingList'], []);

		$this->assertTrue($fw->ok(), 'lu : '.json_encode(array_column($fw->get(), 1)));
		$this->assertEquals(NULL, $eVariety['ratingOverall'], 'une note globale jamais touchée reste sans avis');
		$this->assertEquals(0, $eVariety['cVarietyRating']->count(), 'un critère jamais touché n\'a pas de note');

	}

	public function testClearPostsEmpty(): void {

		$ePlantCriterion = $this->createCriterion();
		$eVariety = $this->createVarietyWithCriteria([$ePlantCriterion]);

		$fw = $this->build($eVariety, ['ratingOverall', 'ratingList'], [
			'ratingOverall' => '',
			'value' => [$ePlantCriterion['id'] => ''],
		]);

		$this->assertTrue($fw->ok(), 'lu : '.json_encode(array_column($fw->get(), 1)));
		$this->assertEquals(NULL, $eVariety['ratingOverall'], 'la croix ramène la note globale à sans avis');
		$this->assertEquals(0, $eVariety['cVarietyRating']->count(), 'la croix retire la note du critère');

	}

	public function testStarPostsItsValue(): void {

		$ePlantCriterion = $this->createCriterion();
		$ePlantCriterionOther = $this->createCriterion();
		$eVariety = $this->createVarietyWithCriteria([$ePlantCriterion, $ePlantCriterionOther]);

		$fw = $this->build($eVariety, ['ratingOverall', 'ratingList'], [
			'ratingOverall' => '1',
			'value' => [$ePlantCriterion['id'] => '5', $ePlantCriterionOther['id'] => ''],
		]);

		$this->assertTrue($fw->ok(), 'lu : '.json_encode(array_column($fw->get(), 1)));
		$this->assertEquals(1, $eVariety['ratingOverall']);
		$this->assertEquals(1, $eVariety['cVarietyRating']->count(), 'seul le critère noté porte une note');
		$this->assertEquals(5, $eVariety['cVarietyRating'][$ePlantCriterion['id']]['value']);

	}

	/** Le geste de la ligne repliée : le JS poste la valeur du radio sous `ratingOverall`, quel que soit son nom. */
	public function testLinePostsTheProperty(): void {

		$eVariety = $this->createVariety();

		$fw = $this->build($eVariety, ['ratingOverall'], ['ratingOverall' => '4']);

		$this->assertTrue($fw->ok(), 'lu : '.json_encode(array_column($fw->get(), 1)));
		$this->assertEquals(4, $eVariety['ratingOverall']);

	}

	public function testOutOfScaleIsRefused(): void {

		$ePlantCriterion = $this->createCriterion();
		$eVariety = $this->createVarietyWithCriteria([$ePlantCriterion]);

		$fw = $this->build($eVariety, ['ratingOverall', 'ratingList'], [
			'ratingOverall' => '6',
			'value' => [$ePlantCriterion['id'] => '0'],
		]);

		$this->assertTrue($fw->has('Variety::ratingOverall.check'), 'six étoiles sur cinq, lu : '.json_encode(array_column($fw->get(), 1)));
		$this->assertTrue($fw->has('VarietyRating::value.check'), 'zéro étoile sur un critère, lu : '.json_encode(array_column($fw->get(), 1)));

	}

}
?>
