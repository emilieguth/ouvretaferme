<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Le formateur d'une date (lot L6 des inscriptions) : on le choisit parmi les personnes de la
 * formation, une date passée ou annulée ne change plus de formateur, et la personne qui anime une
 * date ne se retire ni de la formation tant que la date est à venir, ni de son réseau tant qu'une
 * date la nomme. La formation, elle, se supprime avec ses dates.
 *
 * Tout s'écrit par les routes du produit, dans la transaction, sous le conseiller du réseau du
 * décor (`LearningNetworkFixtureTest`).
 *
 * Lancement : dev/test package=learning file=DateSupervisor
 */
class DateSupervisorTest extends LearningDateFixtureTest {

	/**
	 * Une personne de la formation se choisit, se change et se retire ; une personne du réseau qui
	 * n'est pas de la formation, ou d'un autre réseau, est refusée, comme une personne désactivée,
	 * sauf si elle anime déjà la date.
	 */
	public function testPick(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed(Course::ONSITE);
		$eDate = $this->createDate($eCourse, 5);

		$this->actAs($this->eUserAdmin);

		$eSupervisorAda = $this->createSupervisor('zzTest Ada Martin', 'zztest.ada-l6@example.org');
		$eSupervisorBob = $this->createSupervisor('zzTest Bob Roy', 'zztest.bob-l6@example.org');
		$eSupervisorCarla = $this->createSupervisor('zzTest Carla Petit', 'zztest.carla-l6@example.org');

		$this->addStaff($eCourse, $eSupervisorAda);
		$this->addStaff($eCourse, $eSupervisorBob);

		$data = $this->executeView('learning/date:updateSupervisor', ['id' => (string)$eDate['id']]);

		if($this->assertTrue($data instanceof \stdClass, 'le panneau s\'ouvre') === FALSE) {
			return;
		}

		$this->assertEquals([$eSupervisorAda['id'], $eSupervisorBob['id']], $this->getIds($data->e['cStaffChoice']->getColumnCollection('supervisor')), 'il propose les deux personnes de la formation, pas Carla');

		$this->assertEquals([\ReloadAction::class, NULL], $this->setSupervisor($eDate, $eSupervisorAda), 'Ada choisie');
		$this->assertEquals($eSupervisorAda['id'], $this->getSupervisorId($eDate), 'Ada anime la date');

		$this->assertEquals([\ReloadAction::class, NULL], $this->setSupervisor($eDate, $eSupervisorBob), 'Bob la remplace');
		$this->assertEquals($eSupervisorBob['id'], $this->getSupervisorId($eDate), 'Bob anime la date');

		$this->assertEquals([\FailAction::class, 'Date::supervisor.owned'], $this->setSupervisor($eDate, $eSupervisorCarla), 'Carla, du réseau mais pas de la formation, est refusée');
		$this->assertTrue(AlertUi::getError('Date::supervisor.owned') !== NULL, 'le refus a son message');
		$this->assertEquals($eSupervisorBob['id'], $this->getSupervisorId($eDate), 'Bob anime toujours la date');

		$this->assertEquals([\FailAction::class, 'Date::supervisor.owned'], $this->setSupervisor($eDate, '999999999'), 'une personne inconnue est refusée');

		// Bob désactivé reste sur la date qu'il anime ; Ada désactivée ne s'y pose plus.
		$this->assertEquals(\stdClass::class, $this->setStatus($eSupervisorBob, Supervisor::INACTIVE), 'Bob désactivé');
		$this->assertEquals(\stdClass::class, $this->setStatus($eSupervisorAda, Supervisor::INACTIVE), 'Ada désactivée');

		$data = $this->executeView('learning/date:updateSupervisor', ['id' => (string)$eDate['id']]);
		$this->assertEquals([$eSupervisorBob['id']], $this->getIds($data->e['cStaffChoice']->getColumnCollection('supervisor')), 'le panneau ne propose plus que Bob, qui anime déjà la date');

		$this->assertEquals([\ReloadAction::class, NULL], $this->setSupervisor($eDate, $eSupervisorBob), 'Bob, désactivé, se garde');
		$this->assertEquals([\FailAction::class, 'Date::supervisor.owned'], $this->setSupervisor($eDate, $eSupervisorAda), 'Ada, désactivée, est refusée');

		$this->assertEquals([\ReloadAction::class, NULL], $this->setSupervisor($eDate, ''), 'le formateur se retire');
		$this->assertEquals(NULL, $this->getSupervisorId($eDate), 'la date n\'a plus de formateur');

	}

	/**
	 * Une date passée ou annulée ne change plus de formateur, et la personne qui l'animait reste
	 * nommée.
	 */
	public function testClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$today = \Clock::date();

		$eCourse = $this->seed(Course::ONSITE);
		$eDatePast = $this->createDate($eCourse, 5);
		$eDateCanceled = $this->createDate($eCourse, 6);

		$this->actAs($this->eUserAdmin);

		$eSupervisorAda = $this->createSupervisor('zzTest Ada Martin', 'zztest.ada-l6@example.org');
		$eSupervisorBob = $this->createSupervisor('zzTest Bob Roy', 'zztest.bob-l6@example.org');

		$this->addStaff($eCourse, $eSupervisorAda);
		$this->addStaff($eCourse, $eSupervisorBob);

		$this->assertEquals([\ReloadAction::class, NULL], $this->setSupervisor($eDatePast, $eSupervisorAda), 'Ada anime la première date');
		$this->assertEquals([\ReloadAction::class, NULL], $this->setSupervisor($eDateCanceled, $eSupervisorAda), 'et la seconde');

		$this->setClock($this->day(8).' 12:00:00');

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->setSupervisor($eDatePast, $eSupervisorBob), 'une date passée ne change plus de formateur');
		$this->assertEquals($eSupervisorAda['id'], $this->getSupervisorId($eDatePast), 'Ada reste la formatrice de la date passée');

		$this->setClock($today.' 12:00:00');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/date:doCancel', ['id' => (string)$eDateCanceled['id']]), 'la seconde date est annulée');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->setSupervisor($eDateCanceled, $eSupervisorBob), 'une date annulée ne change plus de formateur');
		$this->assertEquals($eSupervisorAda['id'], $this->getSupervisorId($eDateCanceled), 'Ada reste nommée sur la date annulée');

	}

	/**
	 * La personne qui anime une date à venir ne se retire pas de la formation ; une fois la date
	 * passée, elle se retire, et sa fiche ne se supprime pas tant qu'une date la nomme. La
	 * formation se supprime avec ses dates, et ses liaisons partent avec elle.
	 */
	public function testDelete(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$today = \Clock::date();

		$eCourse = $this->seed(Course::ONSITE);
		$eDate = $this->createDate($eCourse, 5);

		$this->actAs($this->eUserAdmin);

		$eSupervisorAda = $this->createSupervisor('zzTest Ada Martin', 'zztest.ada-l6@example.org');
		$eStaffAda = $this->addStaff($eCourse, $eSupervisorAda);

		$this->assertEquals([\ReloadAction::class, NULL], $this->setSupervisor($eDate, $eSupervisorAda), 'Ada anime la date');

		$this->assertEquals([\FailAction::class, 'Staff::deleteAnimates'], $this->executePage('learning/staff:doDelete', ['id' => (string)$eStaffAda['id']]), 'Ada ne se retire pas de la formation tant que la date est à venir');
		$this->assertTrue(AlertUi::getError('Staff::deleteAnimates') !== NULL, 'le refus a son message');
		$this->assertTrue(Staff::model()->whereId($eStaffAda['id'])->exists(), 'sa liaison reste');

		$this->setClock($this->day(8).' 12:00:00');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/staff:doDelete', ['id' => (string)$eStaffAda['id']]), 'la date passée, Ada se retire de la formation');
		$this->assertEquals($eSupervisorAda['id'], $this->getSupervisorId($eDate), 'et reste la formatrice de la date passée');

		$this->assertEquals([\FailAction::class, 'Supervisor::deleteAnimates'], $this->executePage('learning/supervisor:doDelete', ['id' => (string)$eSupervisorAda['id']]), 'sa fiche ne se supprime pas tant qu\'une date la nomme');
		$this->assertTrue(AlertUi::getError('Supervisor::deleteAnimates') !== NULL, 'le refus a son message');

		$this->setClock($today.' 12:00:00');

		$eCourseOther = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$eDateOther = $this->createDate($eCourseOther, 5);
		$this->addStaff($eCourseOther, $eSupervisorAda);

		$this->assertEquals([\ReloadAction::class, NULL], $this->setSupervisor($eDateOther, $eSupervisorAda), 'Ada anime une date à venir d\'une autre formation');

		CourseLib::delete($this->getCourse($eCourseOther['id']));

		$this->assertFalse(Course::model()->whereId($eCourseOther['id'])->exists(), 'cette formation se supprime');
		$this->assertEquals(0, Date::model()->whereCourse($eCourseOther)->count(), 'avec sa date');
		$this->assertEquals(0, Staff::model()->whereCourse($eCourseOther)->count(), 'et sans laisser de liaison');

	}

	private function createSupervisor(string $name, string $email): Supervisor {

		$result = $this->executePage('learning/supervisor:doCreate', [
			'community' => (string)$this->eStructureNetwork['id'],
			'name' => $name,
			'role' => 'formatrice',
			'description' => '',
			'email' => $email,
			'handicap' => '0',
			'contact' => '0'
		]);

		$this->assertEquals([\ReloadAction::class, NULL], $result, $name.' ajoutée au réseau');

		return Supervisor::model()
			->select(Supervisor::getSelection())
			->whereCommunity($this->eStructureNetwork)
			->whereName($name)
			->get();

	}

	private function addStaff(Course $eCourse, Supervisor $eSupervisor): Staff {

		$result = $this->executePage('learning/staff:doCreate', [
			'course' => (string)$eCourse['id'],
			'source' => 'pick',
			'supervisor' => (string)$eSupervisor['id'],
			'role' => 'formatrice',
			'contact' => '0'
		]);

		$this->assertEquals([\ReloadAction::class, NULL], $result, $eSupervisor['name'].' rattachée à la formation');

		return Staff::model()
			->select(Staff::getSelection())
			->whereCourse($eCourse)
			->whereSupervisor($eSupervisor)
			->get();

	}

	private function setSupervisor(Date $eDate, Supervisor|string $supervisor): array {

		return $this->executePage('learning/date:doUpdateSupervisor', [
			'id' => (string)$eDate['id'],
			'supervisor' => is_string($supervisor) ? $supervisor : (string)$supervisor['id']
		]);

	}

	/**
	 * Le geste de l'interrupteur de la liste des encadrants : la classe de ce qu'il rend.
	 */
	private function setStatus(Supervisor $eSupervisor, string $status): string {

		$data = $this->executeView('learning/supervisor:doUpdateStatus', ['id' => (string)$eSupervisor['id'], 'status' => $status], 'POST');

		return is_string($data) ? $data : get_class($data);

	}

	private function getSupervisorId(Date $eDate): ?int {

		$eDateRead = Date::model()
			->select('supervisor')
			->whereId($eDate['id'])
			->get();

		return $eDateRead['supervisor']->empty() ? NULL : $eDateRead['supervisor']['id'];

	}

	private function getIds(\Collection $c): array {

		$ids = $c->getIds();
		sort($ids);

		return $ids;

	}

}
?>
