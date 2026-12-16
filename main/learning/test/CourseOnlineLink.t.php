<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Le lien d'une formation à dates vers la formation en ligne du même réseau qui la prolonge (lot
 * G73) : ce que l'écriture accepte et refuse, la lecture qui tait une cible dépubliée, la fiche, la
 * colonne de droite d'une date et les e-mails d'inscription qui la reçoivent, la suppression de la
 * cible, et la copie qui garde le lien dans le réseau et le perd hors de lui.
 *
 * Lancement : dev/test package=learning file=CourseOnlineLink
 */
class CourseOnlineLinkTest extends LearningDateFixtureTest {

	/**
	 * Le panneau de l'éditeur accepte une formation en ligne du même réseau, publiée ou non, et la
	 * valeur vide. Il refuse une formation d'un autre réseau, une formation à dates et la formation
	 * elle-même, et une formation en ligne ne se prolonge pas.
	 */
	public function testWrite(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eCourseOnline = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONLINE);
		$eCourseDraft = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE, type: Course::ONLINE);
		$eCourseDated = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$eCourseOther = $this->createCourse($this->getNetworkOther(), Course::PUBLISHED, Course::PRIVATE, type: Course::ONLINE);

		$this->assertEquals([\ReloadAction::class, NULL], $this->write($eCourse, $eCourseOnline), 'une formation en ligne publiée du réseau');
		$this->assertTrue($this->getCourse($eCourse['id'])['courseOnline']->is($eCourseOnline), 'le lien est écrit');

		$this->assertEquals([\ReloadAction::class, NULL], $this->write($eCourse, $eCourseDraft), 'un brouillon du réseau, que la lecture taira');

		$this->assertEquals([\FailAction::class, 'Course::courseOnline.network'], $this->write($eCourse, $eCourseOther), 'une formation d\'un autre réseau');
		$this->assertEquals([\FailAction::class, 'Course::courseOnline.network'], $this->write($eCourse, $eCourseDated), 'une formation à dates');
		$this->assertEquals([\FailAction::class, 'Course::courseOnline.network'], $this->write($eCourse, $eCourse), 'la formation elle-même');
		$this->assertTrue(AlertUi::getError('Course::courseOnline.network') !== NULL, 'le refus a son message');
		$this->assertTrue($this->getCourse($eCourse['id'])['courseOnline']->is($eCourseDraft), 'un refus n\'écrit rien');

		$this->assertEquals([\ReloadAction::class, NULL], $this->write($eCourse, new Course()), 'aucune formation');
		$this->assertTrue($this->getCourse($eCourse['id'])['courseOnline']->empty(), 'le lien est retiré');

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->write($eCourseOnline, $eCourseDraft), 'une formation en ligne ne se prolonge pas');
		$this->assertTrue($this->getCourse($eCourseOnline['id'])['courseOnline']->empty(), 'et rien n\'est écrit sur elle');

	}

	/**
	 * La lecture tait une cible en brouillon et la rend une fois publiée, sur la fiche, sur la date
	 * que lit la colonne de droite de la page publique et dans les e-mails d'une place confirmée et
	 * d'une place donnée, prise par le réseau ou réservée sur la page publique.
	 */
	public function testRead(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eCourseOnline = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE, type: Course::ONLINE);
		$url = \Lime::getUrl().CourseUi::url($eCourseOnline);

		$this->assertEquals([\ReloadAction::class, NULL], $this->write($eCourse, $eCourseOnline), 'le lien vers le brouillon');

		$eDate = $this->createDate($this->getCourse($eCourse['id']), 20);
		$eDateEnrollment = $this->enrollConfirmed($eDate, $this->createPerson());

		$this->assertTrue($this->getCourse($eCourse['id'])->getCourseOnline()->empty(), 'brouillon, la fiche ne le montre pas');
		$this->assertTrue(DateLib::getById($eDate['id'])['course']->getCourseOnline()->empty(), 'ni la date');
		$this->assertFalse(str_contains($this->getMail($eDateEnrollment, 'confirmed'), $url), 'ni l\'e-mail de confirmation');

		$this->setStatus($eCourseOnline, Course::PUBLISHED);

		$this->assertTrue($this->getCourse($eCourse['id'])->getCourseOnline()->is($eCourseOnline), 'publiée, la fiche la montre');
		$this->assertTrue(DateLib::getById($eDate['id'])['course']->getCourseOnline()->is($eCourseOnline), 'la date aussi');
		$this->assertTrue(str_contains($this->getMail($eDateEnrollment, 'confirmed'), $url), 'l\'e-mail de confirmation porte son adresse');
		$this->assertTrue(str_contains($this->getMail($eDateEnrollment, 'seatGiven'), $url), 'l\'e-mail d\'une place donnée aussi');

		$eDateEnrollmentPublic = $this->enrollPublicConfirmed($eDate, 'zztest.formation-en-ligne@example.org');
		$this->assertTrue(str_contains($this->getMail($eDateEnrollmentPublic, 'created'), $url), 'une place réservée sur la page publique la porte aussi');
		$this->assertTrue(str_contains($this->getMail($eDateEnrollmentPublic, 'added'), $url), 'comme une place prise par le réseau');

	}

	/**
	 * Une formation en ligne sans date peut passer à dates (étape `Course::type.dated`) : le lien
	 * reste en base et ne se lit plus.
	 */
	public function testTargetTypeChanged(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eCourseOnline = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONLINE);

		$this->assertEquals([\ReloadAction::class, NULL], $this->write($eCourse, $eCourseOnline), 'le lien est écrit');
		$this->assertTrue($this->getCourse($eCourse['id'])->getCourseOnline()->is($eCourseOnline), 'en ligne, la cible se lit');

		$eCourseOnline = $this->getCourse($eCourseOnline['id']);

		$fw = new \FailWatch();

		$eCourseOnline->build(['type'], ['type' => Course::ONSITE]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('changement de type refusé : '.json_encode($fw->get())));

		CourseLib::update($eCourseOnline, ['type']);

		$this->assertTrue($this->getCourse($eCourse['id'])['courseOnline']->is($eCourseOnline), 'le lien reste en base');
		$this->assertTrue($this->getCourse($eCourse['id'])->getCourseOnline()->empty(), 'passée à dates, la cible ne se lit plus');

	}

	/**
	 * La suppression de la formation en ligne retire le lien de toutes les formations qui la
	 * citaient.
	 */
	public function testDeleteTarget(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eCourseOnline = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONLINE);

		$this->assertEquals([\ReloadAction::class, NULL], $this->write($eCourse, $eCourseOnline), 'le lien est écrit');

		CourseLib::delete($this->getCourse($eCourseOnline['id']));

		$this->assertTrue($this->getCourse($eCourse['id'])['courseOnline']->empty(), 'la cible supprimée, le lien est vide');

	}

	/**
	 * Une copie dans le même réseau garde le lien, une copie dans un autre réseau le perd : la cible
	 * n'y serait pas lisible.
	 */
	public function testDuplicate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eCourseOnline = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONLINE);

		$this->assertEquals([\ReloadAction::class, NULL], $this->write($eCourse, $eCourseOnline), 'le lien est écrit');

		$eCourseSame = $this->duplicate($this->getCourse($eCourse['id']), $this->eStructureNetwork);
		$this->assertTrue($this->getCourse($eCourseSame['id'])['courseOnline']->is($eCourseOnline), 'copiée dans le réseau, la formation garde le lien');

		$eCourseOther = $this->duplicate($this->getCourse($eCourse['id']), $this->getNetworkOther());
		$this->assertTrue($this->getCourse($eCourseOther['id'])['courseOnline']->empty(), 'copiée dans un autre réseau, elle le perd');

	}

	/**
	 * Le panneau de l'éditeur, joué par sa route.
	 */
	private function write(Course $eCourse, Course $eCourseOnline): array {

		return $this->executePage('learning/course:doUpdateCourseOnline', [
			'id' => (string)$eCourse['id'],
			'courseOnline' => $eCourseOnline->empty() ? '' : (string)$eCourseOnline['id'],
		]);

	}

	private function setStatus(Course $eCourse, string $status): void {

		// Posé sans `build()`, donc sans l'étape `Course::status.classified` : la formation en ligne
		// du décor n'a aucune leçon, et c'est sa publication, pas son contenu, que le test éprouve.
		$eCourse['status'] = $status;
		CourseLib::update($eCourse, ['status']);

	}

	/**
	 * Le texte HTML de l'e-mail `$event` de la ligne, relue telle que l'envoi la lit.
	 */
	private function getMail(DateEnrollment $e, string $event): string {
		return DateEnrollmentLib::getMails($this->getLine($e['id']), $event)[0]['content'][2];
	}

	/**
	 * Le chemin de `page/course.p.php` : l'élément neuf du réseau visé, le titre construit, puis la
	 * copie.
	 */
	private function duplicate(Course $eCourse, \structure\Structure $eStructure): Course {

		$eCourseNew = CourseLib::getCreateElement($eStructure);

		$fw = new \FailWatch();

		$eCourseNew->build(['name'], ['name' => 'zzTest copie'], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('titre de la copie refusé : '.json_encode($fw->get())));

		return CourseLib::duplicate($eCourse, $eCourseNew);

	}

	private function getNetworkOther(): \structure\Structure {

		$eStructure = $this->getCommunity(\structure\FixtureLib::G7);

		if($eStructure->empty() or $eStructure->isNetwork() === FALSE) {
			throw new \Exception('le réseau '.\structure\FixtureLib::G7.' est absent de cette base, ou n\'est pas un réseau');
		}

		return $eStructure;

	}

}
?>
