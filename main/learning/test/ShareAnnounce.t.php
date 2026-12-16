<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * L'e-mail d'annonce d'une formation partagée (F35, lot L4d) : à qui il part, une seule fois par
 * compte et par formation, et ce qu'il dit.
 *
 * Aucun test n'envoie : `ShareLib::claimAnnounce()` réclame les partages et pose les annonces comme
 * le produit, puis rend les e-mails au lieu de les remettre à `SendLib`. Le compte 1 du décor est
 * administrateur de la ferme rattachée, et son adresse est de celles que la dev envoie
 * réellement : `ShareLib::announce()` et `announceOpened()`, qui envoient, ne se lancent jamais ici.
 * Chaque test relève le dernier e-mail écrit en base avant et après, qui ne doit pas bouger.
 *
 * Le décor est celui de `LearningDateFixture` : un réseau réel, dont le lecteur fictif devient
 * membre hors de l'équipe (`seedMember()`), l'horloge figée à midi. Les ouvertures datées (ouverture
 * à venir, échéance) n'existent plus que pour une promotion, et s'éprouvent sur le groupe du décor.
 *
 * Lancement : dev/test package=learning file=ShareAnnounce
 */
class ShareAnnounceTest extends LearningDateFixtureTest {

	private int $lastMail;

	public function setUp(): void {

		parent::setUp();

		$this->lastMail = $this->getLastMail();

	}

	public function tearDown(): void {

		$this->assertEquals($this->lastMail, $this->getLastMail(), 'aucun e-mail écrit en base');

		parent::tearDown();

	}

	/**
	 * Ouverte aux membres : un e-mail par membre du réseau hors de l'équipe, qu'il ait rattaché une
	 * structure ou non, aucun pour l'équipe, un compte fermé, suspendu ou sorti du réseau. Le
	 * partage est réclamé, et un second passage n'envoie plus rien.
	 */
	public function testMembers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedMember();

		$eChapter = $this->createChapter($eCourse, 'zzTest module');
		$this->createLesson($eChapter, 'zzTest leçon 1', 30);
		$this->createLesson($eChapter, 'zzTest leçon 2', 30);

		$eUserAlone = $this->createUser('zztest.membre-seul@example.org');
		$this->join($eUserAlone, $this->eStructureNetwork, 'member');

		$eUserClosed = $this->createMember();
		\user\DropLib::closeNow($eUserClosed);

		$eUserSuspended = $this->createMember();
		// Aucun Lib ne suspend un compte : c'est un geste d'administration de la base. Le décor pose
		// l'état tel quel, `build()` n'ayant rien à juger sur une colonne qu'aucun formulaire n'écrit.
		\user\User::model()->update($eUserSuspended, ['status' => \user\User::SUSPENDED]);

		$eUserOut = $this->createMember();
		$this->leave($eUserOut, $this->eStructureNetwork);

		$eUserTeam = $this->createPerson();
		$this->join($eUserTeam, $this->eStructureNetwork);

		$this->assertEquals([], $this->shareNetwork($eCourse), 'décor : formation ouverte aux membres du réseau');

		$mails = $this->claim($eCourse);

		$this->assertTrue(isset($mails[self::EMAIL_READER]), 'le lecteur, membre du réseau, est prévenu');
		$this->assertTrue(isset($mails[$eUserAlone['email']]), 'un membre sans structure rattachée est prévenu');
		$this->assertFalse(isset($mails[$eUserTeam['email']]), 'l\'équipe du réseau n\'est pas prévenue');
		$this->assertFalse(isset($mails[$eUserSuspended['email']]), 'un compte suspendu n\'est pas prévenu');
		$this->assertFalse(isset($mails[$eUserOut['email']]), 'un compte sorti du réseau n\'est pas prévenu');

		foreach(array_keys($mails) as $email) {
			$this->assertTrue($email !== '', 'chaque e-mail a une adresse, celle du compte fermé étant vide');
		}

		[$title, , $html] = $mails[self::EMAIL_READER];

		$this->assertEquals(s("{value} vous propose une formation", $this->eStructureNetwork['name']), $title, 'sujet');
		$this->assertTrue(str_contains($html, encode($this->eStructureNetwork['name'])), 'le réseau est nommé');
		$this->assertFalse(str_contains($html, encode($this->eStructureFarm['name'])), 'la ferme du lecteur ne l\'est pas');
		$this->assertTrue(str_contains($html, s("Voir la formation et s'inscrire")), 'le bouton');
		$this->assertTrue(str_contains($html, '/formation/'.$eCourse['id']), 'le bouton mène à la formation');
		$this->assertTrue(str_contains($html, '2 leçons'), 'la durée compte les leçons');
		$this->assertFalse(str_contains($html, s("Échéance")), 'pas d\'échéance pour un réseau');
		$this->assertTrue(str_contains($html, encode($this->eLevel['name'])), 'le niveau');

		$this->assertEquals(0, $this->countToAnnounce($eCourse), 'le partage est réclamé');
		$this->assertEquals([], $this->claim($eCourse), 'un second passage n\'envoie rien');

	}

	/**
	 * Promotion ouverte dans trois jours : rien à l'enregistrement, ni dans la liste du cron ; le jour
	 * venu, la formation y entre et l'annonce part, une fois.
	 */
	public function testFuture(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eSection] = $this->seedSection();

		$this->share($eCourse, [$eSection['id'] => [$this->day(3), NULL]]);

		$this->assertEquals([], $this->claim($eCourse), 'rien avant l\'ouverture');
		$this->assertEquals(1, $this->countToAnnounce($eCourse), 'le partage attend son jour');
		$this->assertFalse(ShareLib::getCoursesToAnnounce()->offsetExists($eCourse['id']), 'le cron ne la prend pas avant son jour');

		$this->setClock($this->day(3).' 08:00:00');

		$this->assertTrue(ShareLib::getCoursesToAnnounce()->offsetExists($eCourse['id']), 'le cron la prend le jour de l\'ouverture');
		$this->assertTrue(isset($this->claim($eCourse)[self::EMAIL_READER]), 'le stagiaire est prévenu le jour de l\'ouverture');
		$this->assertFalse(ShareLib::getCoursesToAnnounce()->offsetExists($eCourse['id']), 'le cron ne la reprend plus');
		$this->assertEquals([], $this->claim($eCourse), 'un second passage n\'envoie rien');

	}

	/**
	 * Une échéance déjà passée quand le partage s'ouvre (un cron manqué, une saisie à rebours) : la
	 * formation ne se coche plus, l'annonce ne part pas, et le partage est marqué pour ne plus être
	 * relu.
	 */
	public function testDuePast(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eSection] = $this->seedSection();

		$this->share($eCourse, [$eSection['id'] => [$this->day(-10), $this->day(-1)]]);

		$this->assertEquals([], $this->claim($eCourse), 'aucun e-mail après l\'échéance');
		$this->assertEquals(0, $this->countToAnnounce($eCourse), 'le partage est marqué annoncé');

	}

	/**
	 * Avec une échéance à venir, la date se lit en clair.
	 */
	public function testDue(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eSection] = $this->seedSection();

		$this->share($eCourse, [$eSection['id'] => [\Clock::date(), $this->day(30)]]);

		$html = $this->claim($eCourse)[self::EMAIL_READER][2];

		$this->assertTrue(str_contains($html, \util\DateUi::textual($this->day(30), \util\DateUi::DATE)), 'l\'échéance');

	}

	/**
	 * Une formation datée : la prochaine date, sa durée et son prix, lu sur la date qui reprend celui
	 * de sa formation.
	 */
	public function testDated(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eCourse['price'] = 120.0;
		CourseLib::update($eCourse, ['price']);

		$eDate = $this->createDate($eCourse, 5);

		ShareLib::deleteByCourse($eCourse);
		$this->assertEquals([], $this->shareNetwork($eCourse), 'décor : partage reposé après la date');

		$html = $this->claim($this->getCourse($eCourse['id']))[self::EMAIL_READER][2];

		$this->assertTrue(str_contains($html, 'Prochaine date'), 'la prochaine date');
		$this->assertTrue(str_contains($html, DateUi::getDays(DateLib::getById($eDate['id']))), 'le jour de la prochaine date');
		$this->assertTrue(str_contains($html, 'pour les autres publics'), 'le prix repris de la formation');
		$this->assertTrue(str_contains($html, 'Durée'), 'la durée de la date');

	}

	/**
	 * Une formation datée sans date à venir : ni prochaine date ni prix.
	 */
	public function testDatedWithoutDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$html = $this->claim($eCourse)[self::EMAIL_READER][2];

		$this->assertFalse(str_contains($html, 'Prochaine date'), 'pas de prochaine date');
		$this->assertFalse(str_contains($html, 'Prix'), 'pas de prix sans date');

	}

	/**
	 * Un membre déjà inscrit à la formation la connaît, de même que celui dont la demande attend : ni
	 * l'un ni l'autre n'est prévenu.
	 */
	public function testEnrolled(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedMember();

		EnrollmentLib::create(new Enrollment([
			'user' => $this->eUserReader,
			'course' => $eCourse,
			'structure' => new \structure\Structure()
		]));

		$eUserRequested = $this->createMember();

		// Une demande écrite telle que la pose l'inscription d'un réseau qui confirme : `build()` n'y
		// jugerait que la structure du compte, que le test laisse vide, et `EnrollmentLib::create()`
		// n'écrit qu'une inscription confirmée.
		$eEnrollmentRequested = new Enrollment([
			'user' => $eUserRequested,
			'course' => $eCourse,
			'structure' => new \structure\Structure(),
			'status' => Enrollment::REQUESTED,
			'fundingRequested' => TRUE,
			'confirmedAt' => NULL
		]);

		Enrollment::model()->insert($eEnrollmentRequested);

		$this->assertEquals([], $this->shareNetwork($eCourse), 'décor : formation ouverte aux membres du réseau');

		$mails = $this->claim($eCourse);

		$this->assertFalse(isset($mails[self::EMAIL_READER]), 'un inscrit n\'est pas prévenu');
		$this->assertFalse(isset($mails[$eUserRequested['email']]), 'une demande en attente non plus');

	}

	/**
	 * L'e-mail ne part qu'une fois par compte : le renvoyer par l'onglet Diffusion n'atteint pas le
	 * compte déjà prévenu, et ne réclame aucune ligne de plus.
	 */
	public function testOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedMember();

		$this->assertEquals([], $this->shareNetwork($eCourse), 'décor : ouverte aux membres');
		$this->assertTrue(isset($this->claim($eCourse)[self::EMAIL_READER]), 'premier envoi');
		$this->assertEquals(0, $this->countToAnnounce($eCourse), 'la ligne est réclamée');

		$this->assertEquals([], $this->shareNetwork($eCourse), 'décor : renvoyée aux membres');

		$this->forgetMemoization();

		$this->assertFalse(isset($this->claimed(ShareLib::claimAnnounceMembers($eCourse))[self::EMAIL_READER]), 'renvoyer ne prévient pas deux fois');
		$this->assertEquals(1, Share::model()->whereCourse($eCourse)->count(), 'toujours une ligne');

	}

	/**
	 * Une formation dépubliée garde ses partages : le cron ne la prend pas, et rien n'est réclamé.
	 */
	public function testDraft(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedMember();

		$this->assertEquals([], $this->shareNetwork($eCourse), 'décor : formation ouverte aux membres du réseau');

		// Posé sans `build()`, comme `createCourse()` : la dépublication par l'écran passe par un
		// panneau qui n'a rien à juger ici.
		$eCourse['status'] = Course::DRAFT;
		CourseLib::update($eCourse, ['status']);

		$this->assertFalse(ShareLib::getCoursesToAnnounce()->offsetExists($eCourse['id']), 'le cron ne prend pas un brouillon');
		$this->assertEquals([], $this->claim($this->getCourse($eCourse['id'])), 'rien pour un brouillon');
		$this->assertEquals(1, $this->countToAnnounce($eCourse), 'le partage attend la publication');

	}

	/**
	 * Une promotion d'un groupe de formation : ses stagiaires sont prévenus, sous le nom du groupe.
	 */
	public function testSection(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eSection] = $this->seedSection();

		$this->share($eCourse, [$eSection['id'] => [\Clock::date(), NULL]]);

		$mails = $this->claim($eCourse);

		$this->assertTrue(isset($mails[self::EMAIL_READER]), 'le stagiaire de la promotion est prévenu');

		[$title, , $html] = $mails[self::EMAIL_READER];

		$this->assertEquals('Une nouvelle formation pour votre promotion', $title, 'sujet');
		$this->assertTrue(str_contains($html, 'Groupe'), 'le groupe et non le réseau');
		$this->assertTrue(str_contains($html, 'votre promotion «&nbsp;zzTest promotion&nbsp;»'), 'la promotion est nommée entre guillemets');
		$this->assertTrue(str_contains($html, 'Aucune, la formation reste ouverte'), 'sans échéance, la ligne le dit');

	}

	/**
	 * Les annonces partent avec leur formation.
	 */
	public function testDelete(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedMember();

		$this->assertEquals([], $this->shareNetwork($eCourse), 'décor : formation ouverte aux membres du réseau');
		$this->assertTrue(isset($this->claim($eCourse)[self::EMAIL_READER]), 'décor : annonce partie');

		CourseLib::delete($eCourse);

		$this->assertEquals(0, Announcement::model()->whereCourse($eCourse)->count(), 'plus aucune annonce de la formation');

	}

	/**
	 * Le panneau d'un réseau compte autant de membres que l'enregistrement en prévient, et seulement
	 * un nombre : aucune adresse ne descend à l'écran (condition C1 du lot G131-1).
	 */
	public function testTargetsNetwork(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedMember();

		$this->createMember();

		$eUserTeam = $this->createPerson();
		$this->join($eUserTeam, $this->eStructureNetwork);

		$cShare = $this->buildNetwork($eCourse);

		ShareLib::fillAnnounceSend($eCourse, $cShare);

		$this->assertPanelCountsOnly($eCourse, $cShare);
		$this->assertTrue($eCourse['eUserAnnounce']->empty(), 'l\'e-mail d\'un réseau ne nomme personne : aucun destinataire');

		$targets = $eCourse['targets'];

		$this->assertTrue($targets >= 2, 'le lecteur et le membre fictif au moins');
		$this->assertEquals($targets, $cShare['members']['targets'], 'l\'annonce porte le même nombre');

		$this->assertEquals([], $this->shareNetwork($eCourse), 'décor : formation ouverte aux membres du réseau');

		$this->assertEquals($targets, count($this->claim($eCourse)), 'autant d\'e-mails que le panneau l\'annonçait');

		$cShare = new \Collection(['members' => ShareLib::getForNetworkPanel($eCourse)]);

		ShareLib::fillAnnounceSend($eCourse, $cShare);

		$this->assertEquals(0, $eCourse['targets'], 'une annonce partie ne compte plus personne');

	}

	/**
	 * Un e-mail renvoyé depuis l'onglet Diffusion ne prévient que les membres arrivés depuis le
	 * premier envoi, et le panneau le compte avant l'envoi ; le cron, lui, ne renvoie rien.
	 */
	public function testTargetsReopened(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedMember();

		$this->assertEquals([], $this->shareNetwork($eCourse), 'décor : formation ouverte aux membres du réseau');
		$this->assertTrue(isset($this->claim($eCourse)[self::EMAIL_READER]), 'décor : e-mail parti');

		$eUserLater = $this->createMember();

		$cShare = $this->buildNetwork($eCourse);

		ShareLib::fillAnnounceSend($eCourse, $cShare);

		$this->assertEquals(1, $eCourse['targets'], 'seul le membre arrivé depuis est compté');

		$this->assertEquals([], $this->claim($eCourse), 'le cron ne renvoie rien');

		$this->forgetMemoization();

		$this->assertEquals([$eUserLater['email']], array_keys($this->claimed(ShareLib::claimAnnounceMembers($eCourse))), 'et seul lui est prévenu par le renvoi');

	}

	/**
	 * Une promotion qui ouvre aujourd'hui compte ses stagiaires, une promotion qui ouvre plus tard
	 * n'en compte aucun : son annonce part le matin de l'ouverture. Le destinataire montré est un
	 * stagiaire de la promotion qui part, fabriqué.
	 */
	public function testTargetsSection(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eSection] = $this->seedSection();

		$cShare = $this->buildSection($eCourse, [$eSection['id'] => [$this->day(3), NULL]]);

		ShareLib::fillAnnounceSend($eCourse, $cShare);

		$this->assertEquals(0, $eCourse['targets'], 'ouverte plus tard : personne à l\'enregistrement');
		$this->assertEquals(0, $cShare['section-'.$eSection['id']]['targets'], 'ni sur la promotion');

		$cShare = $this->buildSection($eCourse, [$eSection['id'] => [\Clock::date(), $this->day(10)]]);

		ShareLib::fillAnnounceSend($eCourse, $cShare);

		$this->assertPanelCountsOnly($eCourse, $cShare);

		$this->assertEquals(1, $eCourse['targets'], 'ouverte aujourd\'hui : le stagiaire');
		$this->assertEquals(1, $cShare['section-'.$eSection['id']]['targets'], 'compté sur sa promotion');
		$this->assertFalse($eCourse['eUserAnnounce']->exists(), 'un destinataire fabriqué');
		$this->assertEquals([$eSection['id']], $eCourse['eUserAnnounce']['cSection']->getIds(), 'stagiaire de la promotion qui part');
		$this->assertEquals($this->day(10), $eCourse['eUserAnnounce']['dueAt'], 'avec son échéance');

		$this->share($eCourse, [$eSection['id'] => [\Clock::date(), $this->day(10)]]);

		$this->assertEquals([self::EMAIL_READER], array_keys($this->claim($eCourse)), 'le stagiaire compté est prévenu');

	}

	/**
	 * L'e-mail de test est celui que le stagiaire recevra, titré `[test]`, et il ne réclame rien :
	 * l'annonce part ensuite comme si aucun test n'avait été envoyé (condition C3 du lot G131-1).
	 */
	public function testTestMail(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eSection] = $this->seedSection();

		$this->share($eCourse, [$eSection['id'] => [\Clock::date(), NULL]]);

		$cShare = $this->buildSection($eCourse, [$eSection['id'] => [\Clock::date(), NULL]]);

		[$titleTest, , $htmlTest] = ShareLib::getTestMail($eCourse, $cShare);

		$this->assertEquals(0, Announcement::model()->whereCourse($eCourse)->count(), 'aucune annonce posée');
		$this->assertEquals(1, $this->countToAnnounce($eCourse), 'le partage n\'est pas réclamé');

		$mails = $this->claim($eCourse);

		$this->assertTrue(isset($mails[self::EMAIL_READER]), 'l\'annonce part après le test');

		[$title, , $html] = $mails[self::EMAIL_READER];

		$this->assertEquals('[test] '.$title, $titleTest, 'le titre, marqué comme un test');
		$this->assertEquals($html, $htmlTest, 'l\'e-mail que le stagiaire reçoit');

	}

	/** Le panneau ne reçoit que des nombres, et un destinataire sans compte ni adresse. */
	private function assertPanelCountsOnly(Course $eCourse, \Collection $cShare): void {

		$this->assertTrue(is_int($eCourse['targets']), 'la formation porte un nombre');
		$this->assertFalse($eCourse['eUserAnnounce']->offsetExists('email'), 'le destinataire montré n\'a pas d\'adresse');

		foreach($cShare as $eShare) {
			$this->assertTrue(is_int($eShare['targets']), 'chaque partage porte un nombre');
		}

		$values = $eCourse->getArrayCopy();

		foreach($cShare as $eShare) {
			$values = array_merge($values, $eShare->getArrayCopy());
		}

		foreach($values as $property => $value) {
			$this->assertFalse(($value instanceof \Collection and $value->first() instanceof \user\User), 'aucune liste de comptes : '.$property);
		}

	}

	/** Les partages d'un réseau tels que le panneau les posterait, membres cochés. */
	private function buildNetwork(Course $eCourse): \Collection {

		$fw = new \FailWatch();

		$cShare = ShareLib::buildFromInput($eCourse, ['audience' => Share::MEMBERS]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('partage refusé : '.json_encode($this->getFails($fw))));

		return $cShare;

	}

	/** Les partages d'un groupe tels que le panneau les posterait, comme `share()` sans rien écrire. */
	private function buildSection(Course $eCourse, array $posted): \Collection {

		$input = ['section' => [], 'opensAt' => [], 'dueAt' => []];

		foreach($posted as $section => [$opensAt, $dueAt]) {
			$input['section'][] = (string)$section;
			$input['opensAt'][$section] = $opensAt;
			$input['dueAt'][$section] = $dueAt ?? '';
		}

		$fw = new \FailWatch();

		$cShare = ShareLib::buildFromInput($eCourse, $input);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('partage refusé : '.json_encode($this->getFails($fw))));

		return $cShare;

	}

	/** Les e-mails réclamés, indexés par adresse. */
	private function claim(Course $eCourse): array {
		return $this->claimed($this->claimList($eCourse));
	}

	private function claimList(Course $eCourse): array {

		$this->forgetMemoization();

		return ShareLib::claimAnnounce($eCourse);

	}

	private function claimed(array $mails): array {

		$claimed = [];

		foreach($mails as ['to' => $to, 'content' => $content]) {
			$claimed[$to] = $content;
		}

		return $claimed;

	}

	private function countToAnnounce(Course $eCourse): int {

		return Share::model()
			->whereCourse($eCourse)
			->whereAnnouncedAt(NULL)
			->count();

	}

	/**
	 * La formation en ligne du décor, le lecteur devenu membre du réseau hors de son équipe.
	 */
	private function seedMember(): Course {

		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		return $this->seed();

	}

	/** Un compte fictif membre du réseau hors de son équipe. */
	private function createMember(): \user\User {

		$eUser = $this->createPerson();
		$this->join($eUser, $this->eStructureNetwork, 'member');

		return $eUser;

	}

	/**
	 * Une formation du groupe de formation du décor et une promotion où le lecteur est stagiaire.
	 *
	 * @return array{0: Course, 1: \structure\Section}
	 */
	private function seedSection(): array {

		$this->actAs($this->eUserAdmin);

		$eStructureEducation = $this->getCommunity(self::COMMUNITY_EDUCATION);

		// Un stagiaire est un membre du groupe qui n'encadre pas : `join()` le ferait administrateur.
		$eMember = \structure\MemberLib::getByUserAndStructure($this->eUserReader, $eStructureEducation);

		if($eMember->empty()) {
			\structure\MemberLib::create(new \structure\Member([
				'user' => $this->eUserReader,
				'structure' => $eStructureEducation,
				'role' => \structure\RoleLib::getOne($eStructureEducation, 'student'),
				'status' => \structure\Member::IN
			]));
		}

		$eSection = $this->createSection($eStructureEducation, 'zzTest promotion', [$this->eUserReader]);

		$eCourse = $this->createCourse($eStructureEducation, Course::PUBLISHED, Course::PRIVATE);

		return [$eCourse, $eSection];

	}

}
?>
