<?php
namespace plant;

/**
 * Le décompte des votes de la campagne des variétés préférées (demande du 02/10/2026), que l'ardoise de son affiche montre.
 *
 * Un vote est une variété sur laquelle une structure s'est prononcée (`Variety.ratingStatus = RATED`),
 * compté toutes structures réunies par `VarietyLib::countVotes()` sur la table commune des votes
 * (`aggregate\VarietyRating`). Ce que le test éprouve d'abord est que la table suit chaque écriture
 * du statut, par les deux chemins qui l'écrivent, sans quoi le décompte ne bougerait pas après un vote.
 *
 * Le décor est la ferme F1 : la variété y est créée dans la transaction de la méthode, qui emporte
 * aussi la ligne de la table commune.
 *
 * Lancement : dev/test package=plant file=CampaignVotes
 */
class CampaignVotesTest extends PlantFixtureTest {

	public function testVoteCountsOnceRated(): void {

		$before = VarietyLib::countVotes();

		$eVariety = $this->createVariety();

		$this->assertEquals($before, VarietyLib::countVotes(), 'une variété que personne n\'a notée n\'est pas un vote');

		VarietyLib::updateRatingStatus($eVariety, Variety::RATED);

		$this->assertEquals($before + 1, VarietyLib::countVotes(), 'la variété notée compte');

		VarietyLib::updateRatingStatus($eVariety, Variety::WAITING);

		$this->assertEquals($before, VarietyLib::countVotes(), 'une note retirée ne compte plus');

	}

	public function testSkippingARatedVarietyForgetsTheCount(): void {

		$eVariety = $this->createVariety();

		VarietyLib::updateRatingStatus($eVariety, Variety::RATED);

		$rated = VarietyLib::countVotes();

		// L'écran écarte une variété par doUpdateProperties, donc par update() et non par updateRatingStatus()
		$eVariety['ratingStatus'] = Variety::SKIPPED;
		VarietyLib::update($eVariety, ['ratingStatus']);

		$this->assertEquals($rated - 1, VarietyLib::countVotes(), 'une variété écartée après avoir été notée ne compte plus');

	}

}
?>
