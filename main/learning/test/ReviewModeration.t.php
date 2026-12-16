<?php
namespace learning;

require_once __DIR__.'/LearningReviewFixture.t.php';

/**
 * Ce qui arrive à un avis après sa publication (lot L15c) : le réseau répond et signale, l'auteur
 * retire, et la notification du réseau suit l'état de l'avis. Chaque geste passe par sa route, pour
 * que le droit et l'état soient ceux de la page. Ce que l'équipe de Ouvretaferme garde, masque et
 * réaffiche se joue par les pages de son administration, qui ne sont pas publiées : leur test les suit.
 *
 * Masquer écrit à l'auteur, un compte fictif en `example.org` : aucun e-mail ne s'écrit en base.
 *
 * Lancement : dev/test package=learning file=ReviewModeration
 */
class ReviewModerationTest extends LearningReviewFixtureTest {

	public function testAnswer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eReview, $eUser] = $this->seedReview();

		$this->actAs($eUser);
		$this->assertEquals(['NotAllowedAction', NULL], $this->executePage('learning/review:doAnswer', ['id' => $eReview['id'], 'answer' => 'Merci']), 'l\'auteur ne répond pas à son avis');

		// Un POST forgé par qui lit la formation sans l'écrire, le cas d'un autre réseau comme d'une
		// ferme : `Course::canWrite()` est faux pour les deux.
		$this->actAs($this->eUserReader);
		$this->assertEquals(['NotAllowedAction', NULL], $this->executePage('learning/review:doAnswer', ['id' => $eReview['id'], 'answer' => 'Merci']), 'un lecteur ne répond pas');
		$this->assertEquals(['NotAllowedAction', NULL], $this->executePage('learning/review:doReport', ['id' => $eReview['id'], 'reportReason' => 'zzTest']), 'ni ne signale');

		$this->actAs($this->eUserAdmin);
		$this->assertEquals(['FailAction', 'Review::answer.empty'], $this->executePage('learning/review:doAnswer', ['id' => $eReview['id'], 'answer' => '']), 'une réponse vide');
		$this->assertEquals(['ReloadAction', NULL], $this->executePage('learning/review:doAnswer', ['id' => $eReview['id'], 'answer' => 'Merci de votre retour.']), 'le réseau répond');

		$eReview = $this->getReviewById($eReview['id']);

		$this->assertEquals(['Merci de votre retour.', $this->eUserAdmin['id']], [$eReview['answer'], $eReview['answeredBy']['id']], 'la réponse et son auteur');

		$this->assertEquals(['ReloadAction', NULL], $this->executePage('learning/review:doDeleteAnswer', ['id' => $eReview['id']]), 'la réponse se retire');
		$this->assertEquals([NULL, NULL], [$this->getReviewById($eReview['id'])['answer'], $this->getReviewById($eReview['id'])['answeredAt']], 'sans laisser de trace');

	}

	/**
	 * Le réseau signale un avis, une fois, avec son motif ; ni l'auteur ni un lecteur ne le peuvent.
	 */
	public function testReport(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eReview, $eUser] = $this->seedReview();

		$this->actAs($eUser);
		$this->assertEquals(['NotAllowedAction', NULL], $this->executePage('learning/review:doReport', ['id' => $eReview['id'], 'reportReason' => 'zzTest']), 'l\'auteur ne signale pas');

		$this->actAs($this->eUserAdmin);
		$this->assertEquals(['FailAction', 'Review::reportReason.empty'], $this->executePage('learning/review:doReport', ['id' => $eReview['id'], 'reportReason' => '']), 'un signalement sans motif');
		$this->assertEquals(['ReloadAction', NULL], $this->executePage('learning/review:doReport', ['id' => $eReview['id'], 'reportReason' => 'zzTest hors sujet']), 'le réseau signale');

		$eReview = $this->getReviewById($eReview['id']);

		$this->assertEquals([Review::REPORTED, 'zzTest hors sujet'], [$eReview['status'], $eReview['reportReason']], 'l\'avis est signalé, avec son motif');
		$this->assertEquals(['NotExpectedAction', NULL], $this->executePage('learning/review:doReport', ['id' => $eReview['id'], 'reportReason' => 'zzTest encore']), 'un signalement par avis');

	}

	public function testDelete(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eReview, $eUser] = $this->seedReview();

		$eReview['hideReason'] = 'zzTest';
		ReviewLib::hide($eReview);

		$this->assertEquals(['NotAllowedAction', NULL], $this->executePage('learning/review:doDelete', ['id' => $eReview['id']]), 'qui écrit la formation ne retire pas un avis');

		$this->actAs($eUser);
		$this->assertEquals(['ReloadAction', NULL], $this->executePage('learning/review:doDelete', ['id' => $eReview['id']]), 'l\'auteur retire son avis, masqué compris');
		$this->actAs($this->eUserAdmin);

		$this->assertTrue($this->getReviewById($eReview['id'])->empty(), 'retiré');

	}

	/**
	 * La notification du réseau se décrit au passage de la file, par ce que l'avis est devenu : un avis
	 * masqué entre-temps n'est pas annoncé.
	 */
	public function testNotification(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eReview] = $this->seedReview();

		$eNotification = NotificationLib::describe(NotificationLib::REVIEW, $this->eStructureNetwork, $eReview['id']);

		$this->assertEquals(['author' => 'zzTest S.', 'rating' => 4, 'course' => $eReview['course']['name'], 'courseId' => $eReview['course']['id']], $eNotification['content'], 'l\'auteur signé, la note et la formation');
		$this->assertTrue(NotificationLib::describe(NotificationLib::REVIEW, $this->eStructureFarm, $eReview['id'])->empty(), 'rien pour une autre structure');

		$eReview['hideReason'] = 'zzTest';
		ReviewLib::hide($eReview);

		$this->assertTrue(NotificationLib::describe(NotificationLib::REVIEW, $this->eStructureNetwork, $eReview['id'])->empty(), 'rien pour un avis masqué');

	}

	/**
	 * Un avis publié par une personne de la ferme, sur la formation du réseau que le compte 1 écrit.
	 *
	 * @return array{0: Review, 1: \user\User}
	 */
	private function seedReview(): array {

		[$eCourse] = $this->seedCatalog();

		$eUser = $this->createPerson();
		$this->followDate($eCourse, $eUser);

		$this->assertEquals(['ReloadAction', NULL], $this->writeReview($eCourse, $eUser, 4, 'zzTest avis'), 'avis publié');

		return [$this->getReview($eCourse, $eUser), $eUser];

	}

}
?>
