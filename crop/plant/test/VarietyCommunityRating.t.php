<?php
namespace plant;

/**
 * Les avis des structures sur une variété de référence, dans la bibliothèque de cultures.
 *
 * Le contrat est d'anonymat : une moyenne de quelques structures redonne leurs notes, et seule une
 * structure qui consent et reste ouverte entre dans le compte. La référence est neuve, posée dans la
 * transaction, donc rien de la base ne s'y ajoute ; les structures aussi.
 *
 * Les avis se lisent dans la table commune des votes (`aggregate\VarietyRating`) : chaque variété et
 * chaque note posées hors des Lib s'y recopient par `VarietyLib::synchronizeRating()`, comme le fait
 * l'écriture du produit.
 *
 * Lancement : dev/test package=plant file=VarietyCommunityRating
 */
class VarietyCommunityRatingTest extends PlantFixtureTest {

	private \reference\PlantVariety $ePlantVariety;
	private int $plantId;
	private int $plantReferenceId;
	private array $structures;
	private int $number = 0;

	public function setUp(): void {

		parent::setUp();

		// Une espèce de structure et le modèle qu'elle copie : la variété de référence pointe le modèle, la variété notée l'espèce de sa structure.
		$ePlant = Plant::model()->select(['id', 'reference'])->where('reference IS NOT NULL')->get();

		$this->plantId = $ePlant['id'];
		$this->plantReferenceId = $ePlant['reference']['id'];

		$this->ePlantVariety = $this->createPlantVariety();

		$this->structures = [];

		// Hors de build() : ces structures n'existent que pour compter, et le décor du dépôt sort par construction de `getInstalledSql()`.
		for($position = 0; $position < 8; $position++) {

			$eStructure = new \structure\Structure([
				'name' => 'Avis '.$position,
				'legalEmail' => 'avis'.$position.'@example.org',
				'type' => \structure\Structure::PRODUCER,
				'producerType' => \structure\Structure::REAL,
				'consentData' => TRUE,
				'status' => \structure\Structure::ACTIVE,
			]);

			\structure\Structure::model()->insert($eStructure);

			$this->structures[] = $eStructure['id'];

		}

	}

	private function createPlantVariety(): \reference\PlantVariety {

		$this->number++;

		$key = 'test-avis-'.$this->number.'-'.uniqid();

		// Hors de build() : une référence ne se crée par aucun formulaire de ce paquet, et seul son identifiant sert ici.
		$ePlantVariety = new \reference\PlantVariety(['name' => substr($key, 0, 50), 'fqn' => $key, 'plant' => new \reference\Plant(['id' => $this->plantReferenceId])]);
		\reference\PlantVariety::model()->insert($ePlantVariety);

		return $ePlantVariety;

	}

	/**
	 * Hors de build() : le décor veut aussi des états que le formulaire de notation ne produit pas,
	 * une variété notée sans note globale notamment.
	 */
	private function createVarietyRated(int $structureId, ?int $ratingOverall, string $ratingStatus = Variety::RATED, \reference\PlantVariety $ePlantVariety = new \reference\PlantVariety()): Variety {

		$this->number++;

		$eVariety = new Variety([
			'name' => 'Avis '.$this->number,
			'plant' => new Plant(['id' => $this->plantId]),
			'structure' => new \structure\Structure(['id' => $structureId]),
			'reference' => $ePlantVariety->notEmpty() ? $ePlantVariety : $this->ePlantVariety,
			'ratingStatus' => $ratingStatus,
			'ratingOverall' => $ratingOverall,
			'ratingComment' => 'Commentaire qui signe son auteur',
		]);

		Variety::model()->insert($eVariety);

		VarietyLib::synchronizeRating($eVariety);

		return $eVariety;

	}

	/**
	 * Hors de build() : le décor veut aussi un critère retiré, un état que le formulaire de création ne pose pas.
	 */
	private function createCriterion(string $status): \reference\PlantCriterion {

		$ePlantCriterion = new \reference\PlantCriterion(['name' => 'Critère '.uniqid(), 'type' => \reference\PlantCriterion::QUALITY, 'status' => $status]);

		\reference\PlantCriterion::model()->insert($ePlantCriterion);

		return $ePlantCriterion;

	}

	/**
	 * Hors de build() : le décor pose une note par critère sans passer par l'écran de notation.
	 */
	private function createVarietyRating(Variety $eVariety, int $criterionId, int $value): void {

		$eVarietyRating = new VarietyRating([
			'structure' => $eVariety['structure'],
			'variety' => $eVariety,
			'criterion' => new \reference\PlantCriterion(['id' => $criterionId]),
			'value' => $value,
		]);

		VarietyRating::model()->insert($eVarietyRating);

		VarietyLib::synchronizeRating($eVariety);

	}

	private function getRatings(): array {
		return VarietyLib::getRatingByReferences([$this->ePlantVariety['id']]);
	}

	public function testOverallNeedsFiveStructures(): void {

		foreach(array_slice($this->structures, 0, 4) as $structureId) {
			$this->createVarietyRated($structureId, 4);
		}

		$this->assertEquals([], $this->getRatings());
		$this->assertEquals(NULL, VarietyRatingLib::getCommunityByReference($this->ePlantVariety)['overall']);

		$this->createVarietyRated($this->structures[4], 2);

		$rating = $this->getRatings()[$this->ePlantVariety['id']];

		$this->assertEquals(5, $rating['structures']);
		$this->assertEquals(3.6, $rating['value']);

	}

	public function testUnratedVarietiesDoNotCount(): void {

		foreach(array_slice($this->structures, 0, 4) as $structureId) {
			$this->createVarietyRated($structureId, 4);
		}

		$this->createVarietyRated($this->structures[4], NULL);
		$this->createVarietyRated($this->structures[5], 5, Variety::WAITING);

		$this->assertEquals([], $this->getRatings());

	}

	public function testClosedOrNotConsentingStructuresDoNotCount(): void {

		foreach(array_slice($this->structures, 0, 6) as $structureId) {
			$this->createVarietyRated($structureId, 4);
		}

		$this->assertEquals(6, $this->getRatings()[$this->ePlantVariety['id']]['structures']);

		// Hors de build() : le décor ferme une structure et retire un consentement sans passer par leurs écrans.
		\structure\Structure::model()->whereId($this->structures[0])->update(['status' => \structure\Structure::CLOSED]);
		\structure\Structure::model()->whereId($this->structures[1])->update(['consentData' => FALSE]);

		$this->assertEquals([], $this->getRatings());

	}

	/**
	 * Une structure qui rattache deux variétés à la même référence ne compte qu'une fois, et sa
	 * moyenne ne pèse pas plus que celle d'une autre.
	 */
	public function testAStructureWithTwoVarietiesWeighsOnce(): void {

		foreach(array_slice($this->structures, 0, 4) as $structureId) {
			$this->createVarietyRated($structureId, 5);
			$this->createVarietyRated($structureId, 3);
		}

		$this->assertEquals([], $this->getRatings());

		$this->createVarietyRated($this->structures[4], 1);

		$rating = $this->getRatings()[$this->ePlantVariety['id']];

		$this->assertEquals(5, $rating['structures']);
		$this->assertEquals(3.4, $rating['value']);

	}

	public function testCriteriaHaveTheirOwnThreshold(): void {

		$ePlantCriterionEnough = $this->createCriterion(\reference\PlantCriterion::ACTIVE);
		$ePlantCriterionShort = $this->createCriterion(\reference\PlantCriterion::ACTIVE);

		foreach(array_slice($this->structures, 0, 5) as $position => $structureId) {

			$eVariety = $this->createVarietyRated($structureId, 4);

			$this->createVarietyRating($eVariety, $ePlantCriterionEnough['id'], 2);

			if($position < 4) {
				$this->createVarietyRating($eVariety, $ePlantCriterionShort['id'], 5);
			}

		}

		$community = VarietyRatingLib::getCommunityByReference($this->ePlantVariety);

		$this->assertEquals(1, count($community['criteria']));
		$this->assertEquals(5, $community['criteria'][0]['structures']);
		$this->assertEquals(2.0, $community['criteria'][0]['value']);
		$this->assertEquals($ePlantCriterionEnough['name'], $community['criteria'][0]['name']);

	}

	public function testInactiveCriterionDoesNotCount(): void {

		$ePlantCriterion = $this->createCriterion(\reference\PlantCriterion::INACTIVE);

		foreach(array_slice($this->structures, 0, 5) as $structureId) {
			$this->createVarietyRating($this->createVarietyRated($structureId, 4), $ePlantCriterion['id'], 3);
		}

		$this->assertEquals([], VarietyRatingLib::getCommunityByReference($this->ePlantVariety)['criteria']);

	}

	public function testAnotherReferenceDoesNotCount(): void {

		$ePlantVarietyOther = $this->createPlantVariety();

		foreach(array_slice($this->structures, 0, 5) as $structureId) {
			$this->createVarietyRated($structureId, 4, Variety::RATED, $ePlantVarietyOther);
		}

		$this->assertEquals([], $this->getRatings());
		$this->assertEquals(['overall' => NULL, 'criteria' => []], VarietyRatingLib::getCommunityByReference($this->ePlantVariety));

	}

	/**
	 * Les étoiles lisent la valeur que le chiffre écrit : 3,96 vaut 4,0 pour les deux.
	 */
	public function testAverageIsRoundedToTheWrittenValue(): void {

		$average = VarietyLib::getCommunityAverage([[4], [4], [4], [4], [4], [4], [4], [4], [4], [4], [4], [4], [4], [4], [4], [4], [4], [4], [4], [4], [4], [4], [4], [4], [3]]);

		$this->assertEquals(4.0, $average['value']);

	}

	public function testReturnsCarryNoCommentNorStructure(): void {

		$ePlantCriterion = $this->createCriterion(\reference\PlantCriterion::ACTIVE);

		foreach(array_slice($this->structures, 0, 5) as $structureId) {
			$this->createVarietyRating($this->createVarietyRated($structureId, 4), $ePlantCriterion['id'], 3);
		}

		$community = VarietyRatingLib::getCommunityByReference($this->ePlantVariety);

		$this->assertEquals(['overall', 'criteria'], array_keys($community));
		$this->assertEquals(['value', 'structures'], array_keys($community['overall']));
		$this->assertEquals(['name', 'value', 'structures'], array_keys($community['criteria'][0]));

		$this->assertEquals(['id', 'structure', 'variety', 'reference', 'overall', 'criteria', 'updatedAt'], \aggregate\VarietyRating::model()->getProperties(), 'la table commune ne recopie pas le commentaire');

	}

}
?>
