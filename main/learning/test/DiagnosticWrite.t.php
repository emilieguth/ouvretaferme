<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Ce que le diagnostic de positionnement écrit et ce qu'il change aux inscriptions (planche du
 * 2026-12-13) : les deux formations qui donnent le diagnostic à un réseau, l'écriture d'un diagnostic
 * et son double envoi, la demande d'échange, le diagnostic attaché à l'inscription faite connecté, le
 * statut prérempli, puis le réglage « Compte pour s'inscrire » et le refus d'une inscription sans
 * compte.
 *
 * Le décor est celui de `LearningDateFixtureTest`, dans la transaction du test.
 *
 * Lancement : dev/test package=learning file=DiagnosticWrite
 */
class DiagnosticWriteTest extends LearningDateFixtureTest {

	const ANSWERS_LEVEL_1 = ['Q1a' => 4, 'Q1b' => 1, 'Q1c' => 2, 'Q3' => 1, 'Q4' => [2], 'TB' => 1, 'Q7' => [1, 0, 1, 1, 1], 'VM' => 1, 'V2' => 0, 'TB2' => 1, 'Q5' => [0, 2]];

	/**
	 * Le niveau d'une formation se pose en base sur les deux formations du réseau, comme le fait le
	 * fichier de `migration/` : sans `build()`, aucun écran ne l'écrit.
	 */
	private function setDiagnostic(Course $eCourse, ?string $level): Course {

		$eCourse['diagnostic'] = $level;
		CourseLib::update($eCourse, ['diagnostic']);

		return $this->getCourse($eCourse['id']);

	}

	/**
	 * @return array{0: Course, 1: Course}
	 */
	private function seedDiagnostic(): array {

		[$eCourse1] = $this->seedCourse(quiz: FALSE);
		[$eCourse2] = $this->seedCourse(quiz: FALSE, first: FALSE);

		return [
			$this->setDiagnostic($eCourse1, Course::LEVEL_1),
			$this->setDiagnostic($eCourse2, Course::LEVEL_2),
		];

	}

	private function createDiagnostic(\user\User $eUser, array $answers): Diagnostic {

		$e = new Diagnostic([
			'community' => $this->eStructureNetwork,
			'user' => $eUser,
			'step' => 'Q5',
		]);

		$fw = new \FailWatch();

		$e->build(['answers'], ['answers' => $answers]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('diagnostic refusé : '.json_encode($this->getFails($fw))));

		DiagnosticLib::create($e);

		return DiagnosticLib::getById($e['id']);

	}

	private function getNetwork(): \structure\Structure {

		$eStructureCommunity = \structure\StructureLib::getById($this->eStructureNetwork['id']);
		$eStructureCommunity['community'] = \structure\CommunityLib::getByStructure($eStructureCommunity);

		return $eStructureCommunity;

	}

	private function setAccount(bool $account): void {

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);

		$fw = new \FailWatch();

		CommunityLib::updateEnrollment($this->eStructureNetwork, [
			'learningConfirm' => $eCommunity['learningConfirm'] ? '1' : '0',
			'learningAccount' => $account ? '1' : '0',
			'learningOnlineConfirm' => $eCommunity['learningOnlineConfirm'],
			'learningConditions' => $eCommunity['learningConditions'],
			'learningAdvanceWaiting' => $eCommunity['learningAdvanceWaiting'] ? '1' : '0',
			'learningMailContact' => $eCommunity['learningMailContact'] ? '1' : '0',
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('réglage refusé : '.json_encode($this->getFails($fw))));

	}

	public function testCourses(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->assertTrue(DiagnosticLib::getCoursesByCommunity($this->eStructureNetwork)->empty(), 'sans formation marquée, pas de diagnostic');

		[$eCourse1, $eCourse2] = $this->seedDiagnostic();

		$cCourse = DiagnosticLib::getCoursesByCommunity($this->eStructureNetwork);
		$this->assertEquals([1 => $eCourse1['id'], 2 => $eCourse2['id']], [1 => $cCourse[1]['id'], 2 => $cCourse[2]['id']], 'une formation par niveau');

		// Deux formations au même niveau : le diagnostic ne choisit pas la première venue.
		$eCourseOther = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$this->setDiagnostic($eCourseOther, Course::LEVEL_1);

		$this->assertTrue(DiagnosticLib::getCoursesByCommunity($this->eStructureNetwork)->empty(), 'deux formations au niveau 1, pas de diagnostic');

		// Une formation en brouillon ne compte pas.
		$eCourseOther['status'] = Course::DRAFT;
		CourseLib::update($eCourseOther, ['status']);

		$this->assertEquals(2, DiagnosticLib::getCoursesByCommunity($this->eStructureNetwork)->count(), 'la formation en brouillon sort du compte');

	}

	public function testCreate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->seedDiagnostic();
		$eUser = $this->createPerson();

		$e = $this->createDiagnostic($eUser, self::ANSWERS_LEVEL_1);

		$this->assertEquals(Diagnostic::LEVEL_1, $e['result'], 'résultat figé à l\'écriture');
		$this->assertEquals(37, $e['prerequisite'], 'prérequis figés');

		$eDiagnosticAgain = $this->createDiagnostic($eUser, self::ANSWERS_LEVEL_1);
		$this->assertEquals($e['id'], $eDiagnosticAgain['id'], 'un double envoi rend la ligne écrite');

		$eDiagnosticOther = $this->createDiagnostic($eUser, ['Q3' => 2] + self::ANSWERS_LEVEL_1);
		$this->assertDiffer($e['id'], $eDiagnosticOther['id'], 'd\'autres réponses font un autre diagnostic');

		$this->assertEquals($eDiagnosticOther['id'], DiagnosticLib::getLastByUser($this->eStructureNetwork, $eUser)['id'], 'le dernier diagnostic du compte');

		// Une étape sans réponse ne s'écrit pas.
		$eDiagnosticIncomplete = new Diagnostic(['community' => $this->eStructureNetwork, 'user' => $eUser, 'step' => 'Q5']);

		$fw = new \FailWatch();
		$eDiagnosticIncomplete->build(['answers'], ['answers' => ['VM' => NULL] + self::ANSWERS_LEVEL_1]);
		$this->assertEquals([['Diagnostic::answers.step', 'answers']], $this->getFails($fw), 'VM sans réponse, une étape d\'avant : le bloc entier');

		// Sur l'étape qu'on quitte, chaque champ sans réponse porte son fail, et lui seul.
		$fw = new \FailWatch();
		new Diagnostic(['community' => $this->eStructureNetwork, 'user' => $eUser, 'step' => 'Q1'])->build(['answers'], ['answers' => ['Q1a' => 0]]);
		$this->assertEquals([['Diagnostic::answers.step', 'answers[Q1b]'], ['Diagnostic::answers.step', 'answers[Q1c]']], $this->getFails($fw), 'Q1, les deux listes sans réponse');

		$fw = new \FailWatch();
		new Diagnostic(['community' => $this->eStructureNetwork, 'user' => $eUser, 'step' => 'Q7'])->build(['answers'], ['answers' => ['Q7' => [2, NULL, 2, NULL, 2]] + self::ANSWERS_LEVEL_1]);
		$this->assertEquals([['Diagnostic::answers.step', 'answers[Q7][1]'], ['Diagnostic::answers.step', 'answers[Q7][3]']], $this->getFails($fw), 'Q7, les lignes sans réponse');

		$fw = new \FailWatch();
		new Diagnostic(['community' => $this->eStructureNetwork, 'user' => $eUser, 'step' => 'Q4'])->build(['answers'], ['answers' => ['Q4' => NULL] + self::ANSWERS_LEVEL_1]);
		$this->assertEquals([['Diagnostic::answers.step', 'answers[Q4]']], $this->getFails($fw), 'Q4, la question entière');

		// « Retour » recule sans juger l'étape.
		$eDiagnosticBack = new Diagnostic(['community' => $this->eStructureNetwork, 'user' => $eUser, 'step' => 'Q5']);

		$fw = new \FailWatch();
		$eDiagnosticBack->build(['answers'], ['answers' => ['VM' => NULL] + self::ANSWERS_LEVEL_1, 'direction' => 'back']);
		$this->assertEquals([], $this->getFails($fw), 'le retour passe sans VM');

	}

	public function testCall(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->seedDiagnostic();
		$eUser = $this->createPerson();

		$e = $this->createDiagnostic($eUser, self::ANSWERS_LEVEL_1);
		$this->assertFalse($e->acceptCall(), 'pas d\'échange sur un niveau 1 direct');

		// Le profil de la concertation, qui propose l'échange.
		$e = $this->createDiagnostic($eUser, ['Q1a' => 1, 'Q1b' => 2, 'Q1c' => 5, 'Q3' => 2, 'Q4' => [2, 3, 4], 'TB' => 1, 'Q7' => [2, 2, 2, 2, 2], 'VM' => 1, 'V2' => 2, 'TB2' => 1, 'QA' => [0, 0, 1, 0, 1, 0], 'V7' => 0, 'Q5' => [1, 2]]);
		$this->assertEquals(Diagnostic::CONCERTATION, $e['result'], 'concertation');
		$this->assertTrue($e->acceptCall(), 'échange proposé');

		$fw = new \FailWatch();
		$e->build(['callPhone', 'callSlot', 'callNote'], ['callPhone' => '', 'callNote' => '']);
		$this->assertEquals(['Diagnostic::callPhone.empty', 'Diagnostic::callSlot.empty'], array_column($this->getFails($fw), 0), 'téléphone et créneau demandés');

		$fw = new \FailWatch();
		$e->build(['callPhone', 'callSlot', 'callNote'], ['callPhone' => '06 00 00 00 00', 'callSlot' => Diagnostic::MORNING, 'callNote' => '']);
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('échange refusé : '.json_encode($this->getFails($fw))));

		DiagnosticLib::call($e);

		$e = DiagnosticLib::getById($e['id']);
		$this->assertTrue($e->hasCall(), 'échange demandé');
		$this->assertFalse($e->acceptCall(), 'une seule demande');

	}

	/**
	 * Le diagnostic part avec l'inscription faite connecté sur une date d'une formation du diagnostic,
	 * et préremplit son statut ; une formation hors du diagnostic n'en prend aucun.
	 */
	public function testEnrollment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse1] = $this->seedDiagnostic();
		$eDate = $this->createDate($eCourse1, 20);

		$eUser = $this->createPerson();
		$eDiagnostic = $this->createDiagnostic($eUser, self::ANSWERS_LEVEL_1);

		$e = DateEnrollmentLib::getPublicCreateElement($eDate, $this->getNetwork(), $eUser);
		DateEnrollmentLib::fillForm($e);

		$this->assertEquals(DateEnrollment::SOLIDARITY, $e['trainee'], 'statut prérempli par la situation du diagnostic');

		$e['structure'] = new \structure\Structure();
		$e['committedAt'] = \Clock::datetime();

		$fw = new \FailWatch();
		$this->writeBefore($eDate, fn() => DateEnrollmentLib::createPublic($e));
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('inscription refusée : '.json_encode($this->getFails($fw))));

		$e = $this->getLine($e['id']);
		$this->assertEquals($eDiagnostic['id'], $e['diagnostic']['id'], 'le diagnostic part avec l\'inscription');
		$this->assertEquals(Diagnostic::LEVEL_1, $e['diagnostic']['result'], 'lu par la sélection de la ligne');

		// Une formation du réseau hors du diagnostic.
		[$eCourseOther] = $this->seedCourse(quiz: FALSE, first: FALSE);
		$eDateOther = $this->createDate($eCourseOther, 20);

		$eDateEnrollmentOther = DateEnrollmentLib::getPublicCreateElement($eDateOther, $this->getNetwork(), $eUser);
		$eDateEnrollmentOther['structure'] = new \structure\Structure();
		$eDateEnrollmentOther['trainee'] = DateEnrollment::FARMER;
		$eDateEnrollmentOther['committedAt'] = \Clock::datetime();

		$fw = new \FailWatch();
		$this->writeBefore($eDateOther, fn() => DateEnrollmentLib::createPublic($eDateEnrollmentOther));
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('inscription refusée : '.json_encode($this->getFails($fw))));

		$this->assertTrue($this->getLine($eDateEnrollmentOther['id'])['diagnostic']->empty(), 'pas de diagnostic hors de ses formations');

	}

	/**
	 * Le réglage s'écrit par le panneau, et une fois allumé, l'inscription sans compte se refuse côté
	 * serveur ; un compte s'inscrit toujours, et un réseau qui ne l'allume pas reste tel quel.
	 */
	public function testAccount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 20);
		$eUser = $this->createPerson();

		$this->assertFalse(\structure\CommunityLib::getByStructure($this->eStructureNetwork)['learningAccount'], 'éteint par défaut');

		$eDateEnrollmentVisitor = DateEnrollmentLib::getPublicCreateElement($eDate, $this->getNetwork(), new \user\User());
		$this->assertTrue($eDateEnrollmentVisitor->acceptAccount(), 'sans le réglage, un visiteur s\'inscrit');

		$this->setAccount(TRUE);

		$this->assertTrue(\structure\CommunityLib::getByStructure($this->eStructureNetwork)['learningAccount'], 'réglage écrit');

		$eDateEnrollmentVisitor = DateEnrollmentLib::getPublicCreateElement($eDate, $this->getNetwork(), new \user\User());
		$this->assertFalse($eDateEnrollmentVisitor->acceptAccount(), 'le réglage refuse un visiteur');
		$this->assertFalse($eDateEnrollmentVisitor->acceptPublicCreate(), 'l\'inscription publique aussi');

		$eDateEnrollmentMember = DateEnrollmentLib::getPublicCreateElement($eDate, $this->getNetwork(), $eUser);
		$this->assertTrue($eDateEnrollmentMember->acceptAccount(), 'un compte s\'inscrit');
		$this->assertTrue($eDateEnrollmentMember->acceptPublicCreate(), 'et passe la garde entière');

		$this->setAccount(FALSE);

		$this->assertTrue(DateEnrollmentLib::getPublicCreateElement($eDate, $this->getNetwork(), new \user\User())->acceptAccount(), 'réglage éteint de nouveau');

	}

}
?>
