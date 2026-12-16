<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Dupliquer une date (lot G142) : le panneau d'ajout reprend les réglages d'une date de la formation,
 * sans ses jours, ses liens, ses inscrits ni ce qui a été fait sur elle, et l'envoi passe par
 * `build()` comme un ajout. La date copiée doit être de la formation de la route.
 *
 * Les propriétés reprises se lisent sur `DateLib::getPropertiesCreate()`, jamais nommées ici : la
 * liste change avec le schéma, et ce qui se juge est qu'elles suivent la date copiée.
 *
 * Tout s'écrit par les routes du produit, dans la transaction, sous le conseiller du réseau du
 * décor (`LearningNetworkFixtureTest`).
 *
 * Lancement : dev/test package=learning file=DateDuplicate
 */
class DateDuplicateTest extends LearningDateFixtureTest {

	/**
	 * Le panneau préremplit les réglages et les horaires des deux séances, laisse les jours et les
	 * liens à saisir, et reprend le formateur tant qu'il est proposé à une date neuve.
	 */
	public function testPrefill(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDateSource, $eSupervisorAda] = $this->createSource();

		$data = $this->executeView('learning/date:create', ['course' => (string)$eCourse['id'], 'from' => (string)$eDateSource['id']]);

		if($this->assertTrue($data instanceof \stdClass, 'le panneau de duplication s\'ouvre') === FALSE) {
			return;
		}

		$e = $data->e;

		$this->assertTrue($e['eDateSource']->is($eDateSource), 'le panneau sait quelle date il copie');
		$this->assertEquals($this->getCopied($eDateSource), $this->getCopied($e), 'les réglages de la date copiée sont repris');
		$this->assertEquals([], $e->extracts(['link', 'sharedFolderUrl', 'externalUrl']), 'aucun lien n\'est prérempli');

		$this->assertEquals(
			[[FALSE, '09:00', '12:00', DateSequence::ONSITE, 'Salle des fêtes, Crest'], [FALSE, '14:00', '16:30', DateSequence::REMOTE, NULL]],
			$this->getSequences($e['cDateSequence']),
			'deux séances neuves, aux horaires, au mode et au lieu de la date copiée'
		);

		$this->assertTrue($e['supervisor']->is($eSupervisorAda), 'le formateur de la date copiée est repris');

		$this->assertEquals(\stdClass::class, $this->setStatus($eSupervisorAda, Supervisor::INACTIVE), 'Ada désactivée');

		$data = $this->executeView('learning/date:create', ['course' => (string)$eCourse['id'], 'from' => (string)$eDateSource['id']]);

		$this->assertTrue($data->e['supervisor']->empty(), 'désactivée, Ada n\'est plus reprise, bien qu\'elle anime la date copiée');

	}

	/**
	 * La copie garde l'état de la date copiée : personnalisée, avec ses valeurs ; non personnalisée,
	 * sans valeur à elle, et elle suit sa formation.
	 */
	public function testPriceCustom(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDateSource] = $this->createSource();

		$e = $this->executeView('learning/date:create', ['course' => (string)$eCourse['id'], 'from' => (string)$eDateSource['id']])->e;

		$this->assertEquals([TRUE, 90.0, 280.0, Course::VIVEA, 'zzTest conditions'], [$e['priceCustom'], $e['priceFunded'], $e['price'], $e['funding']->get(), $e['fundingNote']], 'personnalisée, la copie l\'est aussi, avec ses valeurs');

		$eDateFollowing = $this->createDate($eCourse, 30);

		$e = $this->executeView('learning/date:create', ['course' => (string)$eCourse['id'], 'from' => (string)$eDateFollowing['id']])->e;

		$this->assertEquals([FALSE, NULL, NULL, NULL, NULL], [$e['priceCustom'], $e['priceFunded'], $e['price'], $e['funding'], $e['fundingNote']], 'non personnalisée, la copie suit sa formation');

	}

	/**
	 * L'envoi écrit une date neuve, planifiée, sans inscrit, sans pause ni geste de la date copiée,
	 * avec les réglages postés et le formateur repris ; les liens ne s'écrivent que postés.
	 */
	public function testCreate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDateSource, $eSupervisorAda] = $this->createSource();

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/date:doCreate', $this->getPosted($eCourse, $eDateSource, 20) + [
			'supervisor' => (string)$eSupervisorAda['id']
		]), 'la copie est ajoutée');

		$eDate = $this->getDateLast($eCourse);

		$this->assertFalse($eDate->is($eDateSource), 'une date neuve est écrite');
		$this->assertEquals($this->getCopied($eDateSource), $this->getCopied($eDate), 'avec les réglages de la date copiée');
		$this->assertEquals(
			[[TRUE, '09:00', '12:00', DateSequence::ONSITE, 'Salle des fêtes, Crest'], [TRUE, '14:00', '16:30', DateSequence::REMOTE, NULL]],
			$this->getSequences($eDate['cDateSequence']),
			'ses deux séances'
		);
		$this->assertEquals($this->day(20).' 09:00:00', $eDate['startAt'], 'aux jours postés');
		$this->assertTrue($eDate['supervisor']->is($eSupervisorAda), 'animée par Ada');
		$this->assertEquals(
			[Date::PLANNED, FALSE, NULL, NULL, NULL, NULL, NULL],
			[$eDate['status'], $eDate['enrollmentPaused'], $eDate['quizOpenedAt'], $eDate['linkMailedAt'], $eDate['link'], $eDate['sharedFolderUrl'], $eDate['externalUrl']],
			'planifiée, sans pause, sans quiz ouvert ni lien envoyé, et sans lien non posté'
		);
		$this->assertEquals([0, 0], [DateEnrollment::model()->whereDate($eDate)->count(), DateSheet::model()->whereDate($eDate)->count()], 'sans inscrit ni feuille');
		$this->assertEquals(2, DateEnrollment::model()->whereDate($eDateSource)->count(), 'les inscrits restent sur la date copiée');

		$redirect = NULL;

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('learning/date:doCreate', $this->getPosted($eCourse, $eDateSource, 25) + [
			'link' => $eDateSource['link'],
			'sharedFolderUrl' => $eDateSource['sharedFolderUrl'],
			'externalUrl' => $eDateSource['externalUrl'],
			'origin' => 'inscrits'
		], redirect: $redirect), 'une seconde copie, depuis la page des inscrits, avec les liens');

		$this->assertTrue(str_contains((string)$redirect, 'tab=dates'), 'elle ramène à l\'onglet des dates');

		$eDate = $this->getDateLast($eCourse);

		$this->assertEquals(
			[$eDateSource['link'], $eDateSource['sharedFolderUrl'], $eDateSource['externalUrl']],
			[$eDate['link'], $eDate['sharedFolderUrl'], $eDate['externalUrl']],
			'les liens postés sont écrits'
		);
		$this->assertTrue($eDate['supervisor']->empty(), 'sans formateur posté, la copie n\'en a pas');

	}

	/**
	 * Un jour vide et un formateur d'une autre formation sont refusés ; une date d'une autre formation,
	 * du même réseau ou d'un autre, ne se copie pas.
	 */
	public function testRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDateSource] = $this->createSource();

		$posted = $this->getPosted($eCourse, $eDateSource, 20);
		$posted['startAt']['0']['date'] = '';

		$this->assertEquals([\FailAction::class, 'DateSequence::startAt.check'], $this->executePage('learning/date:doCreate', $posted), 'un jour vide est refusé');

		$eCourseOther = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$eSupervisorBob = $this->createSupervisor('zzTest Bob Roy', 'zztest.bob-g142@example.org');
		$this->addStaff($eCourseOther, $eSupervisorBob);

		$this->assertEquals([\FailAction::class, 'Date::supervisor.owned'], $this->executePage('learning/date:doCreate', $this->getPosted($eCourse, $eDateSource, 20) + [
			'supervisor' => (string)$eSupervisorBob['id']
		]), 'Bob, d\'une autre formation, est refusé');

		$eDateOther = $this->createDateOther($eCourseOther);

		$this->assertTrue($eDateOther->canRead(), 'la date de l\'autre formation du réseau est lisible');
		$this->assertEquals(\NotExpectedAction::class, $this->executeView('learning/date:create', ['course' => (string)$eCourse['id'], 'from' => (string)$eDateOther['id']]), 'une date d\'une autre formation du réseau ne se copie pas');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->executePage('learning/date:doCreate', ['from' => (string)$eDateOther['id']] + $this->getPosted($eCourse, $eDateSource, 20)), 'ni à l\'envoi');

		$eStructureOther = $this->getCommunity(\structure\FixtureLib::G7);

		if($this->assertDecorPresent($eStructureOther->notEmpty() and $eStructureOther->isNetwork(), 'le réseau '.\structure\FixtureLib::G7.' du décor commun') === FALSE) {
			return;
		}

		$eDateNetwork = $this->createDateOther($this->createCourse($eStructureOther, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE));

		$this->assertEquals(\NotExpectedAction::class, $this->executeView('learning/date:create', ['course' => (string)$eCourse['id'], 'from' => (string)$eDateNetwork['id']]), 'une date d\'un autre réseau ne se copie pas');

		$count = Date::model()->whereCourse($eCourse)->count();
		$this->assertEquals(1, $count, 'aucune date n\'a été ajoutée à la formation');

	}

	/**
	 * La date copiée, écrite par `doCreate` comme un ajout : deux séances, l'une sur place et
	 * l'autre en visio, VIVEA, des places finançables, une liste d'attente, des prix, les trois
	 * liens, Ada pour formatrice, deux inscrits, les inscriptions en pause, le quiz ouvert et le
	 * lien envoyé.
	 *
	 * @return array{0: Course, 1: Date, 2: Supervisor}
	 */
	private function createSource(): array {

		$eCourse = $this->seed(Course::ONSITE);

		$this->actAs($this->eUserAdmin);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/date:doCreate', $this->getPosted($eCourse, new Date(), 10) + [
			'link' => 'https://visio.example.org/zztest-g142',
			'sharedFolderUrl' => 'https://dossier.example.org/zztest-g142',
			'externalUrl' => 'https://organisme.example.org/zztest-g142',
		]), 'la date à copier est ajoutée');

		$eDateSource = $this->getDateLast($eCourse);

		$eSupervisorAda = $this->createSupervisor('zzTest Ada Martin', 'zztest.ada-g142@example.org');
		$this->addStaff($eCourse, $eSupervisorAda);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/date:doUpdateSupervisor', [
			'id' => (string)$eDateSource['id'],
			'supervisor' => (string)$eSupervisorAda['id']
		]), 'Ada anime la date à copier');

		$this->enrollConfirmed($eDateSource, $this->createPerson());
		$this->enrollConfirmed($eDateSource, $this->createPerson());

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('learning/date:doUpdateEnrollmentPaused', [
			'id' => (string)$eDateSource['id'],
			'enrollmentPaused' => '1'
		]), 'ses inscriptions sont en pause');

		// Sans `build()`, qui ne les construit pas : ce sont les traces de l'ouverture du quiz et de
		// l'envoi du lien, que leurs gestes posent avec des e-mails que ce test n'éprouve pas.
		$eDateSource = DateLib::getById($eDateSource['id']);
		$eDateSource['quizOpenedAt'] = \Clock::datetime();
		$eDateSource['linkMailedAt'] = \Clock::datetime();
		DateLib::update($eDateSource, ['quizOpenedAt', 'linkMailedAt']);

		return [$eCourse, DateLib::getById($eDateSource['id']), $eSupervisorAda];

	}

	/**
	 * Le formulaire envoyé, sur deux jours qui se suivent à partir de `$offset` : la date copiée, ou à
	 * défaut la date à copier.
	 */
	private function getPosted(Course $eCourse, Date $eDateSource, int $offset): array {

		$posted = ['course' => (string)$eCourse['id']] + $this->postSequences([
			[$this->day($offset), '09:00', '12:00', DateSequence::ONSITE, 'Salle des fêtes, Crest'],
			[$this->day($offset + 1), '14:00', '16:30', DateSequence::REMOTE],
		]) + [
			'minutes' => '6',
			'seats' => '12',
			'seatsVivea' => '4',
			'waitingList' => '1',
			'priceCustom' => '1',
			'priceFunded' => '90',
			'price' => '280',
			'funding' => [Course::VIVEA],
			'fundingNote' => 'zzTest conditions',
		];

		if($eDateSource->notEmpty()) {
			$posted['from'] = (string)$eDateSource['id'];
		}

		return $posted;

	}

	/**
	 * Une date d'une autre formation, écrite par le Lib comme `doCreate` la prépare : la formation
	 * d'un autre réseau n'est pas de ceux que le conseiller du décor administre.
	 */
	private function createDateOther(Course $eCourse): Date {

		$posted = $this->getPosted($eCourse, new Date(), 10);

		$eDate = new Date(['course' => $eCourse]);

		$fw = new \FailWatch();

		$eDate->build(DateLib::getPropertiesCreate(), $posted, new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('date refusée : '.json_encode($fw->get())));

		DateLib::create($eDate);

		return DateLib::getById($eDate['id']);

	}

	/**
	 * Les réglages que la duplication reprend, ceux que l'ajout construit hors séances et liens, les
	 * financeurs lus par leur valeur : deux `Set` égaux sont deux objets.
	 */
	private function getCopied(Date $e): array {

		$properties = array_diff(DateLib::getPropertiesCreate(), ['sequences', 'link', 'sharedFolderUrl', 'externalUrl']);

		return $e->extracts($properties, fn($value) => ($value instanceof \Set) ? $value->get() : $value);

	}

	/**
	 * Chaque séance : écrite ou non, ses horaires, son mode et son lieu.
	 */
	private function getSequences(\Collection $cDateSequence): array {

		$sequences = [];

		foreach($cDateSequence as $eDateSequence) {
			$sequences[] = [
				$eDateSequence->exists(),
				substr($eDateSequence['startAt'], 11, 5),
				substr($eDateSequence['endAt'], 11, 5),
				$eDateSequence['mode'],
				$eDateSequence['place']
			];
		}

		return $sequences;

	}

	private function getDateLast(Course $eCourse): Date {

		return Date::model()
			->select(Date::getSelection())
			->whereCourse($eCourse)
			->sort(['id' => SORT_DESC])
			->get();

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

	private function addStaff(Course $eCourse, Supervisor $eSupervisor): void {

		$result = $this->executePage('learning/staff:doCreate', [
			'course' => (string)$eCourse['id'],
			'source' => 'pick',
			'supervisor' => (string)$eSupervisor['id'],
			'role' => 'formatrice',
			'contact' => '0'
		]);

		$this->assertEquals([\ReloadAction::class, NULL], $result, $eSupervisor['name'].' rattachée à la formation');

	}

	/**
	 * Le geste de l'interrupteur de la liste des encadrants : la classe de ce qu'il rend.
	 */
	private function setStatus(Supervisor $eSupervisor, string $status): string {

		$data = $this->executeView('learning/supervisor:doUpdateStatus', ['id' => (string)$eSupervisor['id'], 'status' => $status], 'POST');

		return is_string($data) ? $data : get_class($data);

	}

}
?>
