<?php
namespace structure;

/**
 * Les conditions de participation d'un réseau à ses formations tiennent une convention et des
 * conditions générales entières : celles de la FRAB AuRA font à peu près 7 400 caractères
 * (décidé le 2026-11-05, le schéma ne les borne plus que par la colonne).
 *
 * Lancement : dev/test package=structure file=CommunityLearningConditions
 */
class CommunityLearningConditionsTest extends \Test {

	public function testLongConditionsAreKept(): void {

		$text = '<p>'.str_repeat('Article 1. La participation aux formations du réseau suppose l\'acceptation des présentes conditions générales. ', 70).'</p>';

		$this->assertTrue(mb_strlen($text) > 7400, 'le texte éprouvé dépasse la convention de la FRAB AuRA');

		$fw = new \FailWatch();

		$eCommunity = new Community();
		$eCommunity->build(['learningConditions'], ['learningConditions' => $text]);

		$this->assertFalse($fw->has('Community::learningConditions.check'), 'les conditions longues ne sont pas refusées');
		$this->assertTrue(mb_strlen($eCommunity['learningConditions']) > 7400, 'et sont gardées entières');

	}

}
?>
