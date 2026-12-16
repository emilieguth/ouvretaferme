<?php
namespace plant;

/**
 * La table commune des votes (`aggregate\VarietyRating`) suit l'avis de la structure sur sa variété :
 * une ligne tant que la variété est notée, qui recopie sa note globale, ses notes par critère et sa
 * référence, et plus de ligne dès qu'elle ne l'est plus ou qu'elle est supprimée. Chaque cas emprunte
 * le chemin d'écriture d'un geste de l'écran de notation.
 *
 * Le décor est la ferme F1 : la variété et le critère sont posés dans la transaction de la méthode,
 * qui emporte aussi la ligne de la table commune.
 *
 * Lancement : dev/test package=plant file=VarietyRatingCommon
 */
class VarietyRatingCommonTest extends PlantFixtureTest {

	private function getRow(Variety $eVariety, array $properties = ['reference', 'overall', 'criteria']): \aggregate\VarietyRating {

		return \aggregate\VarietyRating::model()
			->select($properties)
			->whereStructure($eVariety['structure'])
			->whereVariety($eVariety)
			->get();

	}

	/**
	 * Hors de build() : un critère du référentiel ne se crée par aucun formulaire de ce paquet.
	 */
	private function createCriterion(): \reference\PlantCriterion {

		$ePlantCriterion = new \reference\PlantCriterion(['name' => 'Critère '.uniqid(), 'type' => \reference\PlantCriterion::QUALITY, 'status' => \reference\PlantCriterion::ACTIVE]);

		\reference\PlantCriterion::model()->insert($ePlantCriterion);

		return $ePlantCriterion;

	}

	/**
	 * Le geste « Enregistrer » du tiroir : la note globale et les notes par critère par update(), puis
	 * le statut par updateRatingStatus() (`doRate`, `varietyRating.p.php`).
	 */
	private function rate(Variety $eVariety, int $overall, \reference\PlantCriterion $ePlantCriterion, int $value): void {

		$eVariety['ratingOverall'] = $overall;
		$eVariety['cVarietyRating'] = new \Collection([
			$ePlantCriterion['id'] => new VarietyRating([
				'structure' => $eVariety['structure'],
				'variety' => $eVariety,
				'criterion' => $ePlantCriterion,
				'value' => $value,
			]),
		]);

		VarietyLib::update($eVariety, ['ratingOverall', 'ratingList']);
		VarietyLib::updateRatingStatus($eVariety, Variety::RATED);

	}

	public function testRateWritesTheRow(): void {

		$eVariety = $this->createVariety();
		$ePlantCriterion = $this->createCriterion();

		$eVariety['ratingOverall'] = 4;
		VarietyLib::update($eVariety, ['ratingOverall']);

		$this->assertTrue($this->getRow($eVariety)->empty(), 'une note sans le statut n\'est pas encore un vote');

		$this->rate($eVariety, 4, $ePlantCriterion, 3);

		$eVarietyRating = $this->getRow($eVariety);

		$this->assertEquals(4, $eVarietyRating['overall']);
		$this->assertEquals([$ePlantCriterion['id'] => 3], $eVarietyRating['criteria']);
		$this->assertTrue($eVarietyRating['reference']->empty(), 'une variété sans référence a sa ligne, sans référence');

		$this->rate($eVariety, 2, $ePlantCriterion, 5);

		$eVarietyRating = $this->getRow($eVariety);

		$this->assertEquals(2, $eVarietyRating['overall'], 'la note changée remplace la précédente');
		$this->assertEquals([$ePlantCriterion['id'] => 5], $eVarietyRating['criteria']);

		$this->assertEquals(1, \aggregate\VarietyRating::model()->whereStructure($eVariety['structure'])->whereVariety($eVariety)->count(), 'un second vote ne double pas la ligne');

	}

	/**
	 * Chaque enregistrement réécrit la ligne et remet `updatedAt` au jour : la reprise de `MigrateLib::do359()` date
	 * une note de cette colonne, qui est donc celui du dernier vote.
	 */
	public function testRateRewritesUpdatedAt(): void {

		$eVariety = $this->createVariety();
		$ePlantCriterion = $this->createCriterion();

		$this->rate($eVariety, 4, $ePlantCriterion, 3);

		// Hors de build() : une ligne ancienne ne s'écrit par aucun geste du produit.
		\aggregate\VarietyRating::model()
			->whereStructure($eVariety['structure'])
			->whereVariety($eVariety)
			->update(['updatedAt' => '2026-11-08 10:00:00']);

		$this->rate($eVariety, 2, $ePlantCriterion, 5);

		$today = \aggregate\VarietyRating::model()->pdo()->select('SELECT CURDATE()')->fetchColumn();

		$this->assertEquals($today, substr($this->getRow($eVariety, ['updatedAt'])['updatedAt'], 0, 10), 'le vote réécrit remet la ligne au jour');

	}

	public function testRateOverallFollowsTheVariety(): void {

		$eVarietyReference = $this->createVarietyGlobal();

		$eVariety = $this->createVariety();
		$eVariety['reference'] = $eVarietyReference;

		// Hors de build() : le rattachement à une référence se pose à la création, d'après un nom que le décor ne connaît pas.
		Variety::model()
			->select(['reference'])
			->update($eVariety);

		// Le geste de la ligne repliée : la note globale seule (`doRateOverall`).
		$eVariety['ratingOverall'] = 5;
		VarietyLib::update($eVariety, ['ratingOverall']);
		VarietyLib::updateRatingStatus($eVariety, Variety::RATED);

		$eVarietyRating = $this->getRow($eVariety);

		$this->assertEquals(5, $eVarietyRating['overall']);
		$this->assertEquals([], $eVarietyRating['criteria']);
		$this->assertTrue($eVarietyRating['reference']->is($eVarietyReference));

	}

	public function testWithdrawRemovesTheRow(): void {

		$eVariety = $this->createVariety();

		$this->rate($eVariety, 4, $this->createCriterion(), 3);

		$this->assertTrue($this->getRow($eVariety)->notEmpty());

		// Le geste « Retirer mon avis » (`doDeleteRating`).
		$eVariety['ratingOverall'] = NULL;
		$eVariety['cVarietyRating'] = new \Collection();
		VarietyLib::update($eVariety, ['ratingOverall', 'ratingList']);
		VarietyLib::updateRatingStatus($eVariety, Variety::WAITING);

		$this->assertTrue($this->getRow($eVariety)->empty());

	}

	public function testSkipRemovesTheRow(): void {

		$eVariety = $this->createVariety();

		$this->rate($eVariety, 4, $this->createCriterion(), 3);

		// Le geste « Ignorer » (`doSkip`), par update() seul.
		$eVariety['ratingStatus'] = Variety::SKIPPED;
		VarietyLib::update($eVariety, ['ratingStatus']);

		$this->assertTrue($this->getRow($eVariety)->empty());

	}

	public function testDeleteRemovesTheRow(): void {

		$eVariety = $this->createVariety();

		$this->rate($eVariety, 4, $this->createCriterion(), 3);

		VarietyLib::delete($eVariety);

		$this->assertTrue($this->getRow($eVariety)->empty());

	}

}
?>
