<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * La réservation aux abonnés Pilotage se dit là où le prix se lit (lot G156) : en tête de la fiche
 * publique et sur chaque date de la fiche, au visiteur comme au compte connecté, et sous le prix des
 * prochaines dates de l'équipe du réseau. Les écrans lisent `Course::hasSubscriptionCheck()` sur la
 * formation et les dates que leur page charge : le test éprouve que ces sélections portent `checks`
 * et y répondent oui pour une formation réservée, non pour une autre.
 *
 * Le réseau du décor tient le rôle du réseau de Ouvretaferme le temps de chaque méthode. Sans le package
 * subscription, comme dans la copie publique du dépôt, aucune formation ne se réserve : chaque cas
 * éprouve ce refus du panneau du prix, et la fiche n'a pas de réservation à dire.
 *
 * Lancement : dev/test package=learning file=CourseReservedFiche
 */
class CourseReservedFicheTest extends LearningDateFixtureTest {

	private ?int $structureSubscriptionInitial;

	public function setUp(): void {

		parent::setUp();

		$this->structureSubscriptionInitial = LearningSetting::$structureSubscription;
		LearningSetting::$structureSubscription = self::COMMUNITY_NETWORK;

	}

	public function tearDown(): void {

		LearningSetting::$structureSubscription = $this->structureSubscriptionInitial;

		parent::tearDown();

	}

	/**
	 * Une formation à 30 €, réservée ou non par le panneau du prix, au catalogue public, avec une date
	 * dans dix jours.
	 */
	private function seedCourseDated(bool $reserved, bool $first): Course {

		[$eCourse] = $this->seedCourse(quiz: FALSE, first: $first);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdatePrice', [
			'id' => (string)$eCourse['id'],
			'paid' => '1',
			'priceFunded' => '',
			'price' => '30',
			'fundingNote' => '',
		] + ($reserved ? ['reserved' => (string)Course::HAS_SUBSCRIPTION] : [])), 'décor : le prix de la formation');

		// La place au catalogue posée sans la demande du réseau, qui exige une date à venir que le
		// décor n'a pas encore semée : c'est elle qui ouvre la fiche au visiteur.
		$eCourse = $this->getCourse($eCourse['id']);
		$eCourse['catalog'] = Course::ACCEPTED;
		CourseLib::update($eCourse, ['catalog']);

		$this->createDate($this->getCourse($eCourse['id']), 10);

		return $this->getCourse($eCourse['id']);

	}

	/**
	 * Sans le package subscription, le panneau du prix refuse la réservation comme hors du réseau.
	 */
	private function assertSubscriptionPackage(): bool {

		if(\structure\StructureSetting::hasSubscriptionPackage()) {
			return TRUE;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$this->assertEquals([\FailAction::class, 'Course::reserved.network'], $this->executePage('learning/course:doUpdatePrice', [
			'id' => (string)$eCourse['id'],
			'paid' => '1',
			'priceFunded' => '',
			'price' => '30',
			'fundingNote' => '',
			'reserved' => (string)Course::HAS_SUBSCRIPTION,
		]), 'sans le package subscription, la réservation se refuse');

		return FALSE;

	}

	/**
	 * La fiche publique, lue par le visiteur sans compte puis par le compte connecté : la formation
	 * de la tête et chacune de ses dates disent la réservation, une autre formation non.
	 */
	public function testFiche(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		if($this->assertSubscriptionPackage() === FALSE) {
			return;
		}

		$eCourseReserved = $this->seedCourseDated(TRUE, TRUE);
		$eCourseOther = $this->seedCourseDated(FALSE, FALSE);

		$readers = [
			'le visiteur' => new \user\User(),
			'le compte connecté' => $this->eUserAdmin,
		];

		foreach($readers as $who => $eUser) {

			$this->actAs($eUser);

			foreach([[$eCourseReserved, TRUE], [$eCourseOther, FALSE]] as [$eCourse, $reserved]) {

				$what = $who.', '.($reserved ? 'formation réservée' : 'autre formation');

				$data = $this->executeView('formation/'.$eCourse['id'], []);

				if($this->assertDecorPresent($data instanceof \stdClass, $what.' : la fiche s\'ouvre') === FALSE) {
					continue;
				}

				$this->assertTrue($data->eCourse->offsetExists('checks'), $what.' : la tête charge checks');
				$this->assertEquals($reserved, $data->eCourse->hasSubscriptionCheck(), $what.' : la tête');

				$this->assertEquals(1, $data->cDate->count(), $what.' : une date sur la fiche');

				foreach($data->cDate as $eDate) {
					$this->assertEquals($reserved, $eDate['course']->hasSubscriptionCheck(), $what.' : la date');
				}

			}

		}

		$this->actAs($this->eUserAdmin);

	}

	/**
	 * Les prochaines dates de l'équipe du réseau : la date d'une formation réservée le dit, une autre
	 * non.
	 */
	public function testTeam(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		if($this->assertSubscriptionPackage() === FALSE) {
			return;
		}

		$eCourseReserved = $this->seedCourseDated(TRUE, TRUE);
		$eCourseOther = $this->seedCourseDated(FALSE, FALSE);

		$data = $this->executeView('groupe/'.self::COMMUNITY_NETWORK.'/formations/dates', []);

		if($this->assertDecorPresent(($data instanceof \stdClass and $data->isTeam), 'l\'équipe du réseau ouvre ses prochaines dates') === FALSE) {
			return;
		}

		foreach([[$eCourseReserved, TRUE], [$eCourseOther, FALSE]] as [$eCourse, $reserved]) {

			$what = $reserved ? 'formation réservée' : 'autre formation';

			$cDate = $data->cDate->find(fn(Date $eDate) => $eDate['course']->is($eCourse));

			$this->assertEquals(1, $cDate->count(), $what.' : sa date est listée');

			foreach($cDate as $eDate) {
				$this->assertEquals($reserved, $eDate['course']->hasSubscriptionCheck(), $what.' : la date');
			}

		}

	}

}
?>
