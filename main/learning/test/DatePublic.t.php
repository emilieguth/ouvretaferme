<?php
namespace learning;

require_once __DIR__.'/LearningNetworkFixture.t.php';

/**
 * La page publique des formations d'un réseau (lot L10c) : la liste des dates qu'elle propose et
 * celles qu'elle tait, la racine du réseau, l'inscription sans compte et son jeton, le doublon et
 * la réouverture, le plafond par adresse, le débit par poste, l'annulation par le jeton, les
 * e-mails d'une ligne sans compte, le rattachement au compte qui se connecte (arbitrages 1 a et 4),
 * la même inscription avec et sans session, la lecture ouverte à une personne confirmée
 * (arbitrage 3 a), et le verrou de la date sur deux connexions.
 *
 * Le décor est celui de `LearningNetworkFixtureTest`, réseau G3 du décor commun. Les routes se jouent par leur adresse, comme le navigateur les demande :
 * une route du domaine réseau n'a pas d'autre nom. Les personnes sont fictives, en `example.org`.
 *
 * Chaque envoi de la page compte dans le débit du poste (`learning-enrollment-ip`, 20 par heure),
 * que le lanceur partage avec les autres tests : le compteur est vidé avant et après chaque test.
 *
 * Lancement : dev/test package=learning file=DatePublic
 */
class DatePublicTest extends LearningNetworkFixtureTest {

	const THROTTLE = 'learning-enrollment-ip';

	private int $people = 0;

	/**
	 * Les données de la dernière `ViewAction` rendue par `call()`, pour lire l'élément que la page
	 * prépare à la vue.
	 */
	private ?\stdClass $viewData = NULL;

	/**
	 * La dernière `ViewAction` levée par `call()`, pour la rendre : son chemin seul ne dit pas si le
	 * cadriciel y trouve une vue, un nom sans « : » en tête étant lu comme une adresse de fichier.
	 */
	private ?\ViewAction $viewAction = NULL;

	/**
	 * Le statut HTTP de la dernière redirection levée par `call()` : un 301 resterait dans le
	 * navigateur, qui ne reverrait plus l'adresse servie autrement.
	 */
	private ?string $redirectStatus = NULL;

	public function setUp(): void {

		parent::setUp();

		\user\ThrottleLib::clear(self::THROTTLE, getIp());

	}

	public function tearDown(): void {

		\user\ThrottleLib::clear(self::THROTTLE, getIp());

		parent::tearDown();

	}

	/**
	 * Les dates que la liste propose, et celles qu'elle tait : brouillon, passée, annulée, d'un autre
	 * réseau. Passée ou annulée, la date se lit encore sur sa fiche, le brouillon et l'autre
	 * réseau rendent la 404. Une formation en ligne n'a pas de date, `Date::acceptPublicRead()`
	 * l'écarte par `isDated()` et la liste par son type.
	 */
	public function testList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);

		$eCourseDraft = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE, type: Course::ONSITE);
		$eDateDraft = $this->createDate($eCourseDraft, NULL);

		$eDatePast = $this->createDate($eDate['course'], NULL);
		$eDatePast = $this->writeSequences($eDatePast, [[$this->day(-10).' 09:00:00', $this->day(-10).' 17:00:00']]);

		$eDateCanceled = $this->createDate($eDate['course'], NULL);
		DateLib::cancel($eDateCanceled);

		$eStructureOther = $this->getNetworkOther();
		$eCourseOther = $this->createCourse($eStructureOther, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$eDateOther = $this->createDate($eCourseOther, NULL);

		$this->actAs(new \user\User());

		$data = $this->executeView($this->getPath().'/formations', []);

		$this->assertTrue($data instanceof \stdClass, 'la liste se lit sans compte');

		$dates = [];

		foreach($data->cCourseDated as $eCourseDated) {
			$dates = array_merge($dates, $eCourseDated['cDate']->getIds());
		}

		$this->assertTrue(in_array($eDate['id'], $dates), 'la date planifiée à venir est proposée');

		foreach(['brouillon' => $eDateDraft, 'passée' => $eDatePast, 'annulée' => $eDateCanceled, 'd\'un autre réseau' => $eDateOther] as $label => $eDateHidden) {
			$this->assertFalse(in_array($eDateHidden['id'], $dates), 'la date '.$label.' est tue');
		}

		foreach(['brouillon' => $eDateDraft, 'd\'un autre réseau' => $eDateOther] as $label => $eDateHidden) {
			$this->assertEquals([\ViewAction::class, '/error:404'], $this->call('GET', $this->getPath().'/formations/'.$eDateHidden['id']), 'la date '.$label.' ne s\'ouvre pas');
		}

		foreach(['passée' => $eDatePast, 'annulée' => $eDateCanceled] as $label => $eDateClosed) {

			$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $this->getPath().'/formations/'.$eDateClosed['id']), 'la date '.$label.' se lit');

			$data = $this->executeView($this->getPath().'/formations/'.$eDateClosed['id'], []);

			$this->assertEquals(1, $data->step, 'la date '.$label.' se lit sur sa fiche');
			$this->assertTrue($data->e['date']->is($eDateClosed), 'la date '.$label.' est celle de l\'adresse');
			$this->assertEquals([$eDate['id']], $data->cDateOther->getIds(), 'la date '.$label.' mène à l\'autre date à venir de sa formation');

		}

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $this->getPath().'/formations/'.$eDate['id']), 'la fiche de la date proposée s\'ouvre');
		$this->assertEquals([\ViewAction::class, '/error:404'], $this->call('GET', 'reseau/'.\structure\CommunityLib::getByStructure($eStructureOther)['fqn'].'/formations/'.$eDate['id']), 'et pas sous l\'adresse d\'un autre réseau');

	}

	/**
	 * Une date passée ou annulée se lit sur sa fiche et mène aux autres dates, mais rien ne s'y
	 * inscrit : ni par l'adresse du formulaire, ni par celle de l'ancienne étape 3, ni par l'envoi, ni
	 * par le jeton d'une ligne qui l'était avant.
	 */
	public function testClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDatePast = $this->seedDate(NULL);
		$eDateCanceled = $this->createDate($eDatePast['course'], NULL);
		$eDateNext = $this->createDate($eDatePast['course'], NULL);

		$this->actAs(new \user\User());

		// Une ligne par date, ouverte tant que la date l'est.
		$tokens = [];

		foreach(['passée' => $eDatePast, 'annulée' => $eDateCanceled] as $label => $eDate) {

			$this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', $this->getInput('zztest.ferme-'.$eDate['id'].'@example.org'));

			$eDateEnrollment = $this->getLineByEmail($eDate, 'zztest.ferme-'.$eDate['id'].'@example.org');
			// Les cases à recocher par le jeton, comme sur la ligne que l'équipe ajoute : `build()`
			// refuserait un `committedAt` vide, que `acceptCommit()` attend pour avoir une route à fermer.
			DateEnrollment::model()->update($eDateEnrollment, ['committedAt' => NULL]);

			$this->assertTrue($this->getLineByEmail($eDate, $eDateEnrollment['email'])->acceptCommit(), 'la date '.$label.' encore ouverte, sa ligne se coche par le jeton');

			$tokens[$label] = $eDateEnrollment['token'];

		}

		$eDatePast = $this->writeSequences($eDatePast, [[$this->day(-10).' 09:00:00', $this->day(-10).' 17:00:00']]);
		DateLib::cancel($eDateCanceled);

		// En pause aussi, comme la date 7 de FRAB AuRA : le refus d'une date fermée ne promet pas de
		// rouvrir, contrairement au message de la pause.
		$eDatePast['enrollmentPaused'] = TRUE;
		DateLib::update($eDatePast, ['enrollmentPaused']);

		foreach(['passée' => $eDatePast, 'annulée' => $eDateCanceled] as $label => $eDate) {

			$path = $this->getPath().'/formations/'.$eDate['id'];
			$email = 'zztest.ferme-nouveau-'.$eDate['id'].'@example.org';

			foreach([2, 3] as $step) {
				$data = $this->executeView($path, ['step' => $step]);
				$this->assertEquals(1, $data->step, 'la date '.$label.' sert sa fiche à l\'adresse ?step='.$step);
			}

			$this->assertEquals([$eDateNext['id']], $data->cDateOther->getIds(), 'la date '.$label.' mène à l\'autre date à venir');

			$result = $this->call('POST', $path.'/:doCreate', $this->getInput($email));
			$this->assertFalse(in_array($result[0], [\RedirectAction::class, \ViewAction::class], TRUE), 'la date '.$label.' refuse l\'inscription');
			$this->assertTrue($result !== [\FailAction::class, 'learning\DateEnrollment::paused'], 'sans le message de la pause');
			$this->assertTrue($this->getLineByEmail($eDate, $email)->empty(), 'et n\'écrit aucune ligne');

			$pathToken = $this->getPath().'/inscription/'.$tokens[$label];

			$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $pathToken), 'la ligne de la date '.$label.' se lit par son jeton');
			$this->assertFalse(in_array($this->call('POST', $pathToken.'/:doCommit', ['committedAt' => '1', 'conditions' => '1'])[0], [\RedirectAction::class, \ViewAction::class], TRUE), 'mais ne se coche plus');
			$this->assertEquals(NULL, DateEnrollmentLib::getByToken($tokens[$label])['committedAt'], 'et rien n\'est écrit');

		}

	}

	/**
	 * La fiche d'une date prépare toutes les autres dates à venir de sa formation, sans elle : l'écran
	 * n'en montre d'abord que `DatePublicUi::OTHERS_VISIBLE` et déplie les suivantes sans requête. Le
	 * formulaire n'en a pas. Le bloc de droite rechargé par `:side` prépare les mêmes, sous les mêmes
	 * refus que la page.
	 */
	public function testOtherDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$eDateOther = $this->createDate($eDate['course'], NULL);

		$this->actAs(new \user\User());

		$data = $this->executeView($this->getPath().'/formations/'.$eDate['id'], []);

		$this->assertEquals(1, $data->step, 'l\'adresse nue sert la fiche');
		$this->assertEquals([$eDateOther['id']], $data->cDateOther->getIds(), 'l\'autre date de la formation suit, sans la date elle-même');

		$data = $this->executeView($this->getPath().'/formations/'.$eDate['id'], ['step' => 2]);

		$this->assertEquals([2, 0], [$data->step, $data->cDateOther->count()], 'le formulaire ne les prépare pas');

		$data = $this->executeView($this->getPath().'/formations/'.$eDateOther['id'].'/:side', []);

		$this->assertTrue($data->e['date']->is($eDateOther), 'le bloc de droite se recharge pour la date choisie');
		$this->assertEquals([$eDate['id']], $data->cDateOther->getIds(), 'et propose les autres dates, sans elle');

		// Le même jour pour toutes : l'ordre du calendrier les départage par leur id.
		$this->actAs($this->eUserAdmin);

		$dates = [$eDateOther['id']];

		for($i = 1; $i <= DatePublicUi::OTHERS_VISIBLE + 1; $i++) {
			$dates[] = $this->createDate($eDate['course'], NULL)['id'];
		}

		$this->actAs(new \user\User());

		$data = $this->executeView($this->getPath().'/formations/'.$eDate['id'], []);

		$this->assertEquals($dates, $data->cDateOther->getIds(), 'au-delà de ce que l\'écran montre d\'abord, toutes les dates suivent');
		$this->assertEquals(0, $data->e['date']['publicRank'], 'la première date à venir a le premier rang');

		$data = $this->executeView($this->getPath().'/formations/'.end($dates).'/:side', []);

		$this->assertEquals(count($dates), $data->e['date']['publicRank'], 'la dernière, choisie dans la partie dépliée, a le dernier rang');

		$this->actAs($this->eUserAdmin);

		$eCourseDraft = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE, type: Course::ONSITE);
		$eDateDraft = $this->createDate($eCourseDraft, NULL);

		$eCourseOther = $this->createCourse($this->getNetworkOther(), Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$eDateNetworkOther = $this->createDate($eCourseOther, NULL);

		$this->actAs(new \user\User());

		foreach(['brouillon' => $eDateDraft, 'd\'un autre réseau' => $eDateNetworkOther] as $label => $eDateHidden) {
			$this->assertEquals([\ViewAction::class, '/error:404'], $this->call('GET', $this->getPath().'/formations/'.$eDateHidden['id'].'/:side'), 'le bloc de droite de la date '.$label.' ne se lit pas');
		}

	}

	/**
	 * Les formations en ligne du réseau paraissent sous ses dates dès qu'elles sont publiées, sans
	 * qu'il les ait ouvertes à ses membres (09/10). Leur carte mène à la fiche, sur le
	 * domaine du produit, et sort de l'iframe quand la page est intégrée.
	 */
	public function testListOnline(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed();
		$eCourseDraft = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE);
		$eCourseDated = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$eCourseOther = $this->createCourse($this->getNetworkOther(), Course::PUBLISHED, Course::PRIVATE);

		$this->assertEquals(0, Share::model()->whereCourse($eCourse)->count(), 'la formation publiée n\'est ouverte à personne');

		$this->actAs(new \user\User());

		$data = $this->executeView($this->getPath().'/formations', []);

		$this->assertTrue($data instanceof \stdClass, 'la liste se lit sans compte');

		$courses = $data->cCourse->getIds();

		$this->assertTrue(in_array($eCourse['id'], $courses), 'la formation en ligne publiée est proposée');

		foreach(['brouillon' => $eCourseDraft, 'datée' => $eCourseDated, 'd\'un autre réseau' => $eCourseOther] as $label => $eCourseHidden) {
			$this->assertFalse(in_array($eCourseHidden['id'], $courses), 'la formation '.$label.' n\'est pas parmi les formations en ligne');
		}

		$cCourse = $data->cCourse->find(fn(Course $eCourseListed) => $eCourseListed->is($eCourse));
		$link = '<a href="'.\Lime::getUrl().CourseUi::url($eCourse).'"';

		$h = $this->getUi()->getList(new \Collection(), $cCourse);

		$this->assertEquals(1, substr_count($h, $link), 'la carte mène à la fiche, sur le domaine du produit : '.$h);
		$this->assertFalse(str_contains($h, 'target="_blank"'), 'dans le même onglet hors intégration');

		$eStructureCommunity = \structure\StructureLib::getById($this->eStructureNetwork['id']);
		$h = new DatePublicUi($eStructureCommunity, \structure\CommunityLib::getByStructure($eStructureCommunity), TRUE)->getList(new \Collection(), $cCourse);

		$this->assertEquals(1, preg_match('/'.preg_quote($link, '/').'[^>]* target="_blank"/', $h), 'intégrée, la carte sort de l\'iframe : '.$h);

		$this->actAs($this->eUserAdmin);

	}

	/**
	 * La racine du réseau : la liste quand une date ou une formation en ligne est proposée, sinon les
	 * relevés s'il en a, sinon la 404. `/formations` sans date rend l'état vide, pas une erreur
	 * (arbitrage 6).
	 */
	public function testRoot(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->seedDate(NULL);

		$this->actAs(new \user\User());

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $this->getPath()), 'un réseau qui propose une date montre sa liste à sa racine');

		$eStructureNothing = $this->getNetworkWithout(FALSE);
		$eStructureQuotation = $this->getNetworkWithout(TRUE, $eStructureNothing);

		$pathQuotation = 'reseau/'.\structure\CommunityLib::getByStructure($eStructureQuotation)['fqn'];
		$pathNothing = 'reseau/'.\structure\CommunityLib::getByStructure($eStructureNothing)['fqn'];

		$this->assertEquals(\TemporaryRedirectAction::class, $this->call('GET', $pathQuotation)[0], 'sans date, la racine d\'un réseau qui relève des prix mène aux relevés');
		$this->assertEquals([\ViewAction::class, '/error:404'], $this->call('GET', $pathNothing), 'sans date ni relevés, la racine est une 404');

		$data = $this->executeView($pathNothing.'/formations', []);

		$this->assertTrue($data instanceof \stdClass, 'la liste d\'un réseau sans date se sert');
		$this->assertEquals(0, $data->cCourseDated->count(), 'vide');

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($eStructureNothing, Course::PUBLISHED, Course::PRIVATE);

		$this->actAs(new \user\User());

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $pathNothing), 'sans date, une formation en ligne publiée suffit à la racine');
		$this->assertEquals(0, $this->viewData->cCourseDated->count(), 'aucune date');
		$this->assertEquals([$eCourse['id']], $this->viewData->cCourse->getIds(), 'et sa formation en ligne');

		$view = $this->renderView();

		$this->assertTrue(str_contains($view, '<a href="'.\Lime::getUrl().CourseUi::url($eCourse).'"'), 'la vue se rend avec la carte de la formation : '.$view);

	}

	/**
	 * Le jeton est tiré par le serveur : celui qu'un formulaire forgé poste est ignoré. L'adresse est
	 * rangée en minuscules. L'envoi répond par l'écran « envoyé », qui ne porte ni le jeton ni le
	 * geste d'annulation : seul l'e-mail les porte (remède a de la relecture).
	 */
	public function testToken(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);

		$this->actAs(new \user\User());

		$forged = str_repeat('a', 30);

		$result = $this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', $this->getInput('Zztest.Jeton@Example.org') + ['token' => $forged]);

		$eDateEnrollment = $this->getLineByEmail($eDate, 'zztest.jeton@example.org');

		$this->assertTrue($eDateEnrollment->notEmpty(), 'la ligne est écrite à l\'adresse en minuscules');
		$this->assertTrue($eDateEnrollment['user']->empty(), 'sans compte');
		$this->assertTrue(preg_match('/^[0-9a-f]{30}$/', $eDateEnrollment['token']) === 1, 'le jeton a trente caractères hexadécimaux');
		$this->assertTrue($eDateEnrollment['token'] !== $forged, 'le jeton posté est ignoré');
		$this->assertEquals([\ViewAction::class, NULL], $result, 'l\'écran « envoyé » répond à l\'envoi, sans redirection');
		$this->assertEquals(DateEnrollment::REQUESTED, $eDateEnrollment['status'], 'le réseau confirme : demande');

		DateEnrollmentLib::fillLessons(new \Collection([$eDateEnrollment]));

		$sent = $this->getUi()->getSent($eDateEnrollment);

		$this->assertTrue(str_contains($sent, 'Zztest'), 'l\'écran remercie par le prénom saisi');
		$this->assertFalse(str_contains($sent, $eDateEnrollment['token']), 'il ne porte pas le jeton');
		$this->assertFalse(str_contains($sent, ':doCancel'), 'ni le geste d\'annulation');
		$this->assertTrue($eDateEnrollment['mailedAt'] !== NULL, 'le jeton part dans l\'accusé de réception');

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $this->getPath().'/inscription/'.$eDateEnrollment['token']), 'la page du jeton se lit sans compte');
		$this->assertEquals([\ViewAction::class, '/error:404'], $this->call('GET', $this->getPath().'/inscription/'.$forged), 'un jeton inconnu rend la 404');
		$this->assertEquals([\ViewAction::class, '/error:404'], $this->call('GET', 'reseau/'.\structure\CommunityLib::getByStructure($this->getNetworkOther())['fqn'].'/inscription/'.$eDateEnrollment['token']), 'comme le jeton lu sous l\'adresse d\'un autre réseau');

	}

	/**
	 * L'invitation à créer un compte promet les leçons de la formation : l'écran « envoyé »,
	 * l'accusé de réception et le rappel ne la portent que si la formation en a. Un présentiel sans
	 * leçon se suit sans compte, l'attestation de présence passant par le jeton (lot L8f).
	 */
	public function testAccountCardFollowsLessons(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$card = 'se suivent avec un compte';

		$eDate = $this->seedDate(NULL);

		$this->actAs(new \user\User());

		$this->assertEquals([\ViewAction::class, NULL], $this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', $this->getInput('zztest.sans-lecon@example.org')), 'l\'envoi sur une formation sans leçon');
		$this->assertFalse(str_contains(stripslashes($this->renderView()), 'href="'.\Lime::getUrl().'/inscription"'), 'l\'écran « envoyé » ne promet pas de leçon');

		$eDateEnrollment = $this->getLineByEmail($eDate, 'zztest.sans-lecon@example.org');

		$this->assertFalse(str_contains(implode(' ', DateEnrollmentLib::getMails($eDateEnrollment, 'created')[0]['content']), $card), 'l\'accusé de réception non plus');
		$this->assertFalse(str_contains(implode(' ', DateEnrollmentLib::getMails($eDateEnrollment, 'reminded')[0]['content']), $card), 'ni le rappel');

		$this->actAs($this->eUserAdmin);

		$this->createLesson($this->createChapter($eDate['course'], 'zzTest module'), 'zzTest leçon', 30);

		$this->actAs(new \user\User());

		$this->assertEquals([\ViewAction::class, NULL], $this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', $this->getInput('zztest.avec-lecon@example.org')), 'l\'envoi sur la même formation, qui a maintenant une leçon');
		$this->assertTrue(str_contains(stripslashes($this->renderView()), 'href="'.\Lime::getUrl().'/inscription"'), 'l\'écran « envoyé » invite à créer le compte');

		$eDateEnrollment = $this->getLineByEmail($eDate, 'zztest.avec-lecon@example.org');

		$this->assertTrue(str_contains(implode(' ', DateEnrollmentLib::getMails($eDateEnrollment, 'created')[0]['content']), $card), 'l\'accusé de réception aussi');
		$this->assertTrue(str_contains(implode(' ', DateEnrollmentLib::getMails($eDateEnrollment, 'reminded')[0]['content']), $card), 'et le rappel');

	}

	/**
	 * Une adresse n'a qu'une ligne ouverte par date. Renvoyée, elle reçoit la même réponse qu'une
	 * adresse neuve, rien ne s'écrit, et l'accusé repart avec son lien, une fois par heure au plus.
	 * Annulée, sa ligne se rouvre sous le même jeton. L'annulation se fait par un POST, un GET sur son
	 * adresse n'écrit rien.
	 */
	public function testDuplicateCancelReopen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$email = 'zztest.doublon@example.org';

		$this->actAs(new \user\User());

		$this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', $this->getInput($email));

		$eDateEnrollment = $this->getLineByEmail($eDate, $email);
		$token = $eDateEnrollment['token'];

		$mailedAt = $this->getMailedAt($eDate, $email);

		$this->assertTrue($mailedAt !== NULL, 'un accusé à l\'inscription');

		$input = ['firstName' => 'Zzautre'] + $this->getInput($email);

		// L'accusé est daté de trente minutes plus tôt : `NOW()` compte en secondes, et un renvoi
		// dans la même seconde laisserait la date inchangée même sans la borne.
		DateEnrollment::model()->update($eDateEnrollment, ['mailedAt' => new \Sql('NOW() - INTERVAL 30 MINUTE')]);

		$mailedAt = $this->getMailedAt($eDate, $email);

		$this->assertEquals([\ViewAction::class, NULL], $this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', $input), 'la même adresse reçoit la même réponse');
		$this->assertEquals('Zztest', $this->getLineByEmail($eDate, $email)['firstName'], 'sans rien écrire');
		$this->assertEquals($mailedAt, $this->getMailedAt($eDate, $email), 'ni renvoyer l\'accusé dans l\'heure');

		DateEnrollment::model()->update($eDateEnrollment, ['mailedAt' => new \Sql('NOW() - INTERVAL 2 HOUR')]);

		$mailedAt = $this->getMailedAt($eDate, $email);

		$this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', $input);

		$this->assertTrue($this->getMailedAt($eDate, $email) > $mailedAt, 'une heure plus tard, l\'accusé repart');
		$this->assertTrue(str_contains(implode(' ', DateEnrollmentLib::getMails($this->getLineByEmail($eDate, $email), 'created')[0]['content']), '/inscription/'.$token), 'avec le lien de la ligne');

		DateEnrollment::model()->update($eDateEnrollment, ['mailedAt' => new \Sql('NOW() - INTERVAL 59 MINUTE')]);

		$mailedAt = $this->getMailedAt($eDate, $email);

		$this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', $input);

		$this->assertEquals($mailedAt, $this->getMailedAt($eDate, $email), 'et pas davantage dans l\'heure qui suit');
		$pathCancel = $this->getPath().'/inscription/'.$token.'/:doCancel';

		$this->assertEquals(['aucune route', NULL], $this->call('GET', $pathCancel), 'l\'annulation n\'a pas de route en GET');
		$this->assertEquals(DateEnrollment::REQUESTED, $this->getLineByEmail($eDate, $email)['status'], 'et n\'écrit rien');

		$this->assertEquals(\RedirectAction::class, $this->call('POST', $pathCancel)[0], 'le POST annule');

		$eDateEnrollmentCanceled = $this->getLineByEmail($eDate, $email);

		$this->assertEquals(DateEnrollment::CANCELED, $eDateEnrollmentCanceled['status'], 'la ligne est annulée');
		$this->assertEquals(DateEnrollment::USER, $eDateEnrollmentCanceled['canceledBy'], 'à la demande de la personne');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->call('POST', $pathCancel), 'une ligne annulée ne s\'annule pas deux fois');

		$this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', $this->getInput($email));

		$eDateEnrollmentReopened = $this->getLineByEmail($eDate, $email);

		$this->assertEquals($eDateEnrollment['id'], $eDateEnrollmentReopened['id'], 'la ligne annulée se rouvre');
		$this->assertEquals($token, $eDateEnrollmentReopened['token'], 'sous le même jeton');
		$this->assertEquals(DateEnrollment::REQUESTED, $eDateEnrollmentReopened['status'], 'en demande');

	}

	/**
	 * Une adresse déjà inscrite à la date, retapée sans compte : `createPublic()` rend sans rien écrire,
	 * et l'écran « envoyé » se rend par sa vue (G183a). Avant, la vue levait faute de `priceCustom`,
	 * posé seulement sur le chemin qui écrit la ligne.
	 */
	public function testSentRetyped(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$email = 'zztest.retapee@example.org';

		$this->actAs(new \user\User());

		$this->assertEquals([\ViewAction::class, NULL], $this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', $this->getInput($email)), 'décor : l\'adresse s\'inscrit');

		$this->assertSent($eDate, $email, 'l\'adresse retapée');

	}

	/**
	 * L'adresse d'une ligne prise par un compte, tapée sans compte : la même réponse, sans rien écrire,
	 * et l'écran « envoyé » se rend par sa vue (G183a).
	 */
	public function testSentAccountAddress(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$email = 'zztest.adresse-compte@example.org';

		$this->actAs(new \user\User());

		$this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', $this->getInput($email));

		DateEnrollmentLib::attachByUser($this->createUser($email));

		$this->actAs(new \user\User());

		$this->assertTrue($this->getLineByEmail($eDate, $email)['user']->notEmpty(), 'décor : la ligne de l\'adresse est celle d\'un compte');

		$this->assertSent($eDate, $email, 'l\'adresse d\'un compte');

	}

	/**
	 * Cinq lignes ouvertes par adresse sur les dates à venir du réseau, et la sixième refusée par un
	 * message (décidé le 2026-12-05), le même qu'un compte existe à l'adresse ou non. Une ligne
	 * annulée, une date passée ou une ligne d'un autre réseau ne comptent pas.
	 */
	public function testOpenMax(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$email = 'zztest.plafond@example.org';

		$cDate = new \Collection([$eDate]);

		for($i = 1; $i <= DateEnrollmentLib::PUBLIC_OPEN_MAX; $i++) {
			$cDate[] = $this->createDate($eDate['course'], NULL);
		}

		$this->actAs(new \user\User());

		$dates = $cDate->getIds();

		foreach(array_slice($dates, 0, DateEnrollmentLib::PUBLIC_OPEN_MAX) as $date) {
			$this->assertEquals(\ViewAction::class, $this->call('POST', $this->getPath().'/formations/'.$date.'/:doCreate', $this->getInput($email))[0], 'inscription à la date '.$date);
		}

		$dateLast = $dates[DateEnrollmentLib::PUBLIC_OPEN_MAX];

		$this->assertRefusedOpenMax(DateLib::getById($dateLast), $email, 'la sixième ligne ouverte');

		// Une ligne d'un autre réseau à la même adresse : ni elle ne compte, ni elle n'est refusée.
		$this->actAs($this->eUserAdmin);

		$eStructureOther = $this->getNetworkOther();
		$eDateOther = $this->createDate($this->createCourse($eStructureOther, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE), NULL);

		$this->actAs(new \user\User());

		$this->call('POST', 'reseau/'.\structure\CommunityLib::getByStructure($eStructureOther)['fqn'].'/formations/'.$eDateOther['id'].'/:doCreate', $this->getInput($email));

		$this->assertTrue($this->getLineByEmail($eDateOther, $email)->notEmpty(), 'l\'autre réseau a son propre plafond');
		$this->assertRefusedOpenMax(DateLib::getById($dateLast), $email, 'et ne libère rien ici');

		// Une date devenue passée ne compte plus.
		$eDatePast = DateLib::getById($dates[0]);
		$eDatePast = $this->writeSequences($eDatePast, [[$this->day(-10).' 09:00:00', $this->day(-10).' 17:00:00']]);

		$this->call('POST', $this->getPath().'/formations/'.$dateLast.'/:doCreate', $this->getInput($email));

		$this->assertTrue($this->getLineByEmail(DateLib::getById($dateLast), $email)->notEmpty(), 'une date passée libère une ligne');

		// Une ligne annulée ne compte plus.
		$this->actAs($this->eUserAdmin);

		$eDateNext = $this->createDate($eDate['course'], NULL);

		$this->actAs(new \user\User());

		$this->assertRefusedOpenMax($eDateNext, $email, 'de nouveau cinq');

		$this->call('POST', $this->getPath().'/inscription/'.$this->getLineByEmail(DateLib::getById($dates[1]), $email)['token'].'/:doCancel');

		$this->call('POST', $this->getPath().'/formations/'.$eDateNext['id'].'/:doCreate', $this->getInput($email));

		$this->assertTrue($this->getLineByEmail($eDateNext, $email)->notEmpty(), 'une ligne annulée libère une ligne');

		// Un compte à l'adresse, qui ne s'est pas connecté depuis : ses cinq lignes restent sans compte,
		// et le refus ne change pas. Une ligne de ce compte sur la date n'y change rien non plus.
		$eUserAccount = $this->createUser($email);

		$this->actAs($this->eUserAdmin);

		$eDateFull = $this->createDate($eDate['course'], NULL);
		$eDateAccount = $this->createDate($eDate['course'], NULL);

		$this->actAs(new \user\User());

		$this->assertRefusedOpenMax($eDateFull, $email, 'l\'adresse d\'un compte');

		$this->createLineOfAccount($eDateAccount, $eUserAccount, $email);

		$this->assertRefusedOpenMax($eDateAccount, $email, 'l\'adresse d\'un compte inscrit à la date', expectedLines: 1);

	}

	/**
	 * Vingt envois par poste et par heure : le vingt et unième est refusé, quelle que soit l'adresse.
	 */
	public function testThrottle(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		if(\Cache::isDisabled()) {
			$this->assertFail('Redis est coupé : le débit ne compte rien, il ne s\'éprouve pas');
			return;
		}

		$eDate = $this->seedDate(NULL);

		$this->actAs(new \user\User());

		for($i = 1; $i < DateEnrollmentLib::PUBLIC_POST_MAX; $i++) {
			\user\ThrottleLib::hit(self::THROTTLE, getIp(), DateEnrollmentLib::PUBLIC_POST_WINDOW);
		}

		$this->assertEquals(\ViewAction::class, $this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', $this->getInput('zztest.debit-1@example.org'))[0], 'le vingtième envoi passe');
		$this->assertEquals([\FailAction::class, 'DateEnrollment::throttled'], $this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', $this->getInput('zztest.debit-2@example.org')), 'le vingt et unième est refusé, à une autre adresse');
		$this->assertTrue($this->getLineByEmail($eDate, 'zztest.debit-2@example.org')->empty(), 'sans rien écrire');

	}

	/**
	 * Les e-mails d'une ligne sans compte : un accusé de réception pour chacun des trois états, à
	 * l'adresse saisie, avec le lien à jeton ; la place obtenue part à la même adresse. Aucun ne porte
	 * le pied du gabarit, dont la documentation et la foire aux questions s'adressent aux comptes.
	 */
	public function testMails(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(1);
		$urlCommunity = \structure\CommunityUi::url(\structure\CommunityLib::getByStructure($this->eStructureNetwork));

		$this->setConfirm(FALSE);

		$eDateEnrollmentConfirmed = $this->createLinePublic($eDate, 'zztest.courriel-confirme@example.org');
		$eDateEnrollmentWaiting = $this->createLinePublic($eDate, 'zztest.courriel-attente@example.org');

		$this->setConfirm(TRUE);

		$eDateRequested = $this->createDate($eDate['course'], NULL);
		$eDateEnrollmentRequested = $this->createLinePublic($eDateRequested, 'zztest.courriel-demande@example.org');

		$expected = [
			DateEnrollment::CONFIRMED => $eDateEnrollmentConfirmed,
			DateEnrollment::WAITING => $eDateEnrollmentWaiting,
			DateEnrollment::REQUESTED => $eDateEnrollmentRequested,
		];

		$subjects = [];

		foreach($expected as $status => $eDateEnrollment) {

			$this->assertEquals($status, $eDateEnrollment['status'], 'état de la ligne '.$eDateEnrollment['email']);

			$mails = DateEnrollmentLib::getMails($eDateEnrollment, 'created');

			$this->assertEquals([$eDateEnrollment['email']], array_column($mails, 'to'), 'un accusé de réception, à l\'adresse saisie ('.$status.')');
			$this->assertTrue(str_contains(implode(' ', $mails[0]['content']), $urlCommunity.'/inscription/'.$eDateEnrollment['token']), 'qui porte le lien à jeton ('.$status.')');
			$this->assertFalse(str_contains(implode(' ', $mails[0]['content']), \Lime::getUrl().\main\MailSoftwareUi::URL_HELP), 'sans le pied du gabarit ('.$status.')');

			$subjects[] = $mails[0]['content'][0];

		}

		$this->assertEquals(3, count(array_unique($subjects)), 'trois accusés différents');

		DateEnrollmentLib::cancel($this->getLineByEmail($eDate, 'zztest.courriel-confirme@example.org'), DateEnrollment::USER);
		DateEnrollmentLib::giveSeat($this->getLineByEmail($eDate, 'zztest.courriel-attente@example.org'));

		$eDateEnrollmentSeat = $this->getLineByEmail($eDate, 'zztest.courriel-attente@example.org');

		$this->assertEquals(DateEnrollment::CONFIRMED, $eDateEnrollmentSeat['status'], 'la place libérée est donnée');

		$mails = DateEnrollmentLib::getMails($eDateEnrollmentSeat, 'seatGiven');

		$this->assertEquals(['zztest.courriel-attente@example.org'], array_column($mails, 'to'), 'la place obtenue part à l\'adresse saisie');
		$this->assertTrue(str_contains(implode(' ', $mails[0]['content']), $urlCommunity.'/inscription/'.$eDateEnrollmentSeat['token']), 'avec le lien à jeton');
		$this->assertFalse(str_contains(implode(' ', $mails[0]['content']), \Lime::getUrl().\main\MailSoftwareUi::URL_HELP), 'sans le pied du gabarit');

		DateLib::cancel($eDate);

		$mails = DateEnrollmentLib::getMails($this->getLineByEmail($eDate, 'zztest.courriel-attente@example.org'), 'canceled');

		$this->assertFalse(str_contains(implode(' ', $mails[0]['content']), \Lime::getUrl().\main\MailSoftwareUi::URL_HELP), 'l\'annulation de la date non plus');

		$eDateEnrollmentAttached = $this->getLineByEmail($eDate, 'zztest.courriel-attente@example.org');
		$eDateEnrollmentAttached['user'] = $this->createUser('zztest.courriel-compte@example.org');

		$this->assertTrue(str_contains(implode(' ', DateEnrollmentLib::getMails($eDateEnrollmentAttached, 'canceled')[0]['content']), \Lime::getUrl().\main\MailSoftwareUi::URL_HELP), 'rattachée à un compte, la ligne retrouve le pied');

	}

	/**
	 * Une demande s'appelle une demande jusqu'à ce qu'une place soit donnée, pour la ligne comme dans
	 * les e-mails de la personne, y compris une fois annulée : l'annulation garde `confirmedAt`, qui
	 * dit ce qu'elle était. Une ligne rouverte après une place perdue redevient une demande, parce que
	 * la réouverture repose `confirmedAt`. La personne qui annule n'écrit pas au réseau.
	 */
	public function testRequestWording(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setConfirm(FALSE);

		$eDateConfirmed = $this->seedDate(NULL);
		$this->createLinePublic($eDateConfirmed, 'zztest.mot-inscription@example.org');

		$this->setConfirm(TRUE);

		$eDateRequested = $this->createDate($eDateConfirmed['course'], NULL);
		$this->createLinePublic($eDateRequested, 'zztest.mot-demande@example.org');
		$this->createLinePublic($eDateRequested, 'zztest.mot-demande-reseau@example.org');

		$eDateEnrollmentRequested = $this->getLineByEmail($eDateRequested, 'zztest.mot-demande@example.org');
		$eDateEnrollmentConfirmed = $this->getLineByEmail($eDateConfirmed, 'zztest.mot-inscription@example.org');

		$this->assertEquals([DateEnrollment::REQUESTED, DateEnrollment::CONFIRMED], [$eDateEnrollmentRequested['status'], $eDateEnrollmentConfirmed['status']], 'une demande et une inscription');

		$received = implode(' ', DateEnrollmentLib::getMails($eDateEnrollmentRequested, 'created')[0]['content']);

		$this->assertTrue(str_contains($received, 'Annulez votre demande') and str_contains($received, 'Voir ma demande'), 'l\'accusé d\'une demande parle de demande');
		$this->assertFalse(str_contains($received, 'votre inscription'), 'et jamais d\'inscription');

		$received = implode(' ', DateEnrollmentLib::getMails($eDateEnrollmentConfirmed, 'created')[0]['content']);

		$this->assertTrue(str_contains($received, 'Annulez votre inscription') and str_contains($received, 'Voir mon inscription'), 'celui d\'une inscription parle d\'inscription');

		DateEnrollmentLib::cancel($eDateEnrollmentRequested, DateEnrollment::USER);
		DateEnrollmentLib::cancel($eDateEnrollmentConfirmed, DateEnrollment::USER);
		DateEnrollmentLib::cancel($this->getLineByEmail($eDateRequested, 'zztest.mot-demande-reseau@example.org'), DateEnrollment::COMMUNITY);

		$this->assertTrue($this->getLineByEmail($eDateRequested, 'zztest.mot-demande@example.org')->isRequest(), 'une demande annulée reste une demande');
		$this->assertFalse($this->getLineByEmail($eDateConfirmed, 'zztest.mot-inscription@example.org')->isRequest(), 'une inscription annulée reste une inscription');

		$eDateEnrollmentCommunity = $this->getLineByEmail($eDateRequested, 'zztest.mot-demande-reseau@example.org');

		[$subject] = DateEnrollmentLib::getMails($eDateEnrollmentCommunity, 'canceled')[0]['content'];

		$this->assertTrue(str_contains($subject, 'Votre demande du'), 'le réseau annule une demande : '.$subject);
		$this->assertTrue($eDateEnrollmentCommunity->isRequest(), 'et la ligne le reste');

		// La personne qui annule n'écrit pas au réseau, qu'elle annule une demande ou une inscription.
		$this->assertEquals([], DateEnrollmentLib::getMails($this->getLineByEmail($eDateRequested, 'zztest.mot-demande@example.org'), 'canceled'), 'aucun envoi au réseau quand le stagiaire annule sa demande');
		$this->assertEquals([], DateEnrollmentLib::getMails($this->getLineByEmail($eDateConfirmed, 'zztest.mot-inscription@example.org'), 'canceled'), 'ni son inscription');

		$eStructureNetwork = \structure\StructureLib::getById($this->eStructureNetwork['id']);

		// L'adresse d'envoi ne reçoit pas de réponse : l'annulation par le réseau donne la sienne.
		$contact = 'écrivez à '.encode($eStructureNetwork['name']).' à l\'adresse '.\main\MailSoftwareUi::linkTag('mailto:'.$eStructureNetwork['legalEmail']).encode($eStructureNetwork['legalEmail']).'</a>';

		$this->assertTrue(str_contains(implode(' ', DateEnrollmentLib::getMails($eDateEnrollmentCommunity, 'canceled')[0]['content']), $contact), 'l\'annulation par le réseau donne son adresse de contact');

		// Place obtenue, perdue, puis redemandée : le mot suit l'état de la ligne à chaque pas.
		$eDateRoundTrip = $this->createDate($eDateConfirmed['course'], NULL);
		$this->createLinePublic($eDateRoundTrip, 'zztest.mot-aller-retour@example.org');

		$eDateEnrollment = $this->getLineByEmail($eDateRoundTrip, 'zztest.mot-aller-retour@example.org');
		$this->assertTrue($eDateEnrollment->isRequest(), 'envoyée, c\'est une demande');

		DateEnrollmentLib::confirm($eDateEnrollment);

		$eDateEnrollment = $this->getLineByEmail($eDateRoundTrip, 'zztest.mot-aller-retour@example.org');
		$this->assertEquals(DateEnrollment::CONFIRMED, $eDateEnrollment['status'], 'place obtenue');
		$this->assertFalse($eDateEnrollment->isRequest(), 'confirmée, c\'est une inscription');

		DateEnrollmentLib::cancel($eDateEnrollment, DateEnrollment::COMMUNITY);

		$eDateEnrollment = $this->getLineByEmail($eDateRoundTrip, 'zztest.mot-aller-retour@example.org');
		[$subject] = DateEnrollmentLib::getMails($eDateEnrollment, 'canceled')[0]['content'];

		$this->assertTrue(str_contains($subject, 'Votre inscription du'), 'place perdue, l\'e-mail parle d\'inscription : '.$subject);
		$this->assertFalse($eDateEnrollment->isRequest(), 'et la ligne aussi');

		$this->createLinePublic($eDateRoundTrip, 'zztest.mot-aller-retour@example.org');

		$eDateEnrollment = $this->getLineByEmail($eDateRoundTrip, 'zztest.mot-aller-retour@example.org');
		$this->assertEquals([DateEnrollment::REQUESTED, NULL], [$eDateEnrollment['status'], $eDateEnrollment['confirmedAt']], 'redemandée, la ligne rouverte attend de nouveau une place');

		$received = implode(' ', DateEnrollmentLib::getMails($eDateEnrollment, 'created')[0]['content']);
		$this->assertTrue(str_contains($received, 'Voir ma demande') and str_contains($received, 'Annulez votre demande'), 'l\'accusé repart en demande');

		DateEnrollmentLib::cancel($eDateEnrollment, DateEnrollment::USER);

		$eDateEnrollment = $this->getLineByEmail($eDateRoundTrip, 'zztest.mot-aller-retour@example.org');

		$this->assertEquals([], DateEnrollmentLib::getMails($eDateEnrollment, 'canceled'), 'annulée par la personne, rien ne part au réseau');
		$this->assertTrue($eDateEnrollment->isRequest(), 'et la ligne reste une demande');

	}

	/**
	 * Le rattachement au compte qui se connecte (arbitrage 4) : une ligne sans compte prend le
	 * compte ; si le compte a déjà sa ligne sur la date, reste l'ouverte, puis celle qui vaut le
	 * plus, à égalité celle du compte, et celle du compte si les deux sont annulées.
	 */
	public function testAttach(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(1);
		$eCourse = $eDate['course'];

		$eUser = $this->createPerson();

		// Chaque cas sur sa date, la ligne sans compte et celle du compte dans les états voulus.
		$cases = [
			'seule' => [NULL, DateEnrollment::REQUESTED, 'public'],
			'confirmée sans compte contre compte en attente' => [DateEnrollment::WAITING, DateEnrollment::CONFIRMED, 'public'],
			'deux demandes' => [DateEnrollment::REQUESTED, DateEnrollment::REQUESTED, 'account'],
			'deux annulées' => [DateEnrollment::CANCELED, DateEnrollment::CANCELED, 'account'],
			'annulée sans compte' => [DateEnrollment::REQUESTED, DateEnrollment::CANCELED, 'account'],
			'annulée du compte' => [DateEnrollment::CANCELED, DateEnrollment::REQUESTED, 'public'],
		];

		$lines = [];

		foreach($cases as $label => [$statusAccount, $statusPublic, $kept]) {

			$eDateCase = ($label === 'confirmée sans compte contre compte en attente') ? $eDate : $this->createDate($eCourse, NULL);

			$this->setConfirm($statusPublic !== DateEnrollment::CONFIRMED);

			$eDateEnrollmentPublic = $this->createLinePublic($eDateCase, $eUser['email']);

			$eDateEnrollmentAccount = ($statusAccount === NULL) ? new DateEnrollment() : $this->createLineAccount($eDateCase, $eUser);

			if($statusPublic === DateEnrollment::CANCELED) {
				DateEnrollmentLib::cancel($eDateEnrollmentPublic, DateEnrollment::USER);
			}

			if($statusAccount === DateEnrollment::CANCELED) {
				DateEnrollmentLib::cancel($eDateEnrollmentAccount, DateEnrollment::USER);
			}

			$this->assertEquals($statusPublic, DateEnrollmentLib::getById($eDateEnrollmentPublic['id'])['status'], $label.' : ligne sans compte dans l\'état voulu');

			if($statusAccount !== NULL) {
				$this->assertEquals($statusAccount, DateEnrollmentLib::getById($eDateEnrollmentAccount['id'])['status'], $label.' : ligne du compte dans l\'état voulu');
			}

			$lines[$label] = [$eDateCase, $eDateEnrollmentPublic, $eDateEnrollmentAccount, $kept];

		}

		$this->setConfirm(TRUE);

		UserObserverLib::logIn($eUser);

		foreach($lines as $label => [$eDateCase, $eDateEnrollmentPublic, $eDateEnrollmentAccount, $kept]) {

			$cDateEnrollment = DateEnrollment::model()
				->select(['id', 'user', 'email'])
				->whereDate($eDateCase)
				->where('user = '.$eUser['id'].' OR email = '.DateEnrollment::model()->format($eUser['email']))
				->getCollection();

			$this->assertEquals(1, $cDateEnrollment->count(), $label.' : une seule ligne reste');

			$eDateEnrollmentKept = $cDateEnrollment->first();

			$this->assertEquals($eUser['id'], $eDateEnrollmentKept['user']['id'], $label.' : elle porte le compte');
			$this->assertEquals(($kept === 'public') ? $eDateEnrollmentPublic['id'] : $eDateEnrollmentAccount['id'], $eDateEnrollmentKept['id'], $label.' : c\'est celle attendue ('.$kept.')');

		}

		$this->assertEquals(0, DateEnrollment::model()->whereEmail($eUser['email'])->whereUser(NULL)->count(), 'plus aucune ligne sans compte à cette adresse');

	}

	/**
	 * La même inscription postée avec et sans session : sans compte, la ligne prend la saisie ; avec
	 * un compte qui ne lit pas la formation, elle prend le compte et un jeton, et la saisie de
	 * l'identité est ignorée (arbitrage 2). Un compte qui lit la formation ouvre aussi le formulaire de
	 * la page publique.
	 */
	public function testWithAndWithoutSession(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$input = $this->getInput('zztest.session@example.org');
		$path = $this->getPath().'/formations/'.$eDate['id'].'/:doCreate';

		$this->actAs(new \user\User());

		$this->assertEquals(\ViewAction::class, $this->call('POST', $path, $input)[0], 'sans session');

		$eDateEnrollmentGuest = $this->getLineByEmail($eDate, 'zztest.session@example.org');

		$this->assertTrue($eDateEnrollmentGuest['user']->empty(), 'la ligne n\'a pas de compte');
		$this->assertEquals('Zztest', $eDateEnrollmentGuest['firstName'], 'elle porte la saisie');

		$eUserOutside = $this->createUser('zztest.hors-reseau@example.org');

		$this->actAs($eUserOutside);

		$this->assertFalse(CourseLib::getById($eDate['course']['id'])->canRead(), 'le compte ne lit pas la formation');
		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $this->getPath().'/formations/'.$eDate['id'], ['step' => 2]), 'il ouvre le formulaire de la page publique');
		$this->assertEquals(\ViewAction::class, $this->call('POST', $path, $input)[0], 'avec session');

		$eDateEnrollmentOnline = DateEnrollmentLib::getByDateAndUser($eDate, $eUserOutside);

		$this->assertTrue($eDateEnrollmentOnline->notEmpty(), 'la ligne prend le compte');
		$this->assertTrue($eDateEnrollmentOnline['token'] !== NULL, 'et un jeton');
		$this->assertEquals(NULL, $eDateEnrollmentOnline['email'], 'l\'adresse postée est ignorée');
		$this->assertEquals($eUserOutside['email'], $eDateEnrollmentOnline->getEmail(), 'c\'est celle du compte qui sert');

		$this->assertEquals([\ViewAction::class, ':/reseau/{fqn}/inscription/{token}'], $this->call('GET', $this->getPath().'/formations/'.$eDate['id']), 'inscrit, il lit sa ligne à la place de la fiche');

		$eUserMember = $this->createPerson();
		$this->join($eUserMember, $this->eStructureNetwork, 'member');

		$this->actAs($eUserMember);

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $this->getPath().'/formations/'.$eDate['id']), 'un membre du réseau ne lit pas la formation ouverte aux membres : il lit la fiche publique de la date');

		$eUserTeam = $this->createPerson();
		$this->join($eUserTeam, $this->eStructureNetwork);

		$this->actAs($eUserTeam);

		$this->assertTrue(CourseLib::getById($eDate['course']['id'])->canRead(), 'l\'équipe du réseau lit la formation');
		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $this->getPath().'/formations/'.$eDate['id'], ['step' => 2]), 'elle ouvre le formulaire de la page publique, sans renvoi à la fiche de la formation');

	}

	/**
	 * Un compte s'inscrit par la page publique au nom d'une de ses structures, avec le champ du
	 * panneau du membre : le formulaire la présélectionne, l'envoi l'écrit sur la ligne, une structure qui
	 * n'est pas la sienne est refusée, et « à titre personnel » reste possible. Le visiteur garde le
	 * nom en texte libre.
	 */
	public function testOnlineStructure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$path = $this->getPath().'/formations/'.$eDate['id'];

		$eUser = $this->createPerson();

		$this->actAs($eUser);

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $path, ['step' => 2]), 'le formulaire se sert au compte');
		$this->assertTrue($this->viewData->e['cStructure']->offsetExists($this->eStructureFarm['id']), 'elle propose les structures du compte');

		$this->assertEquals([\FailAction::class, 'DateEnrollment::structure.owned'], $this->call('POST', $path.'/:doCreate', ['structure' => (string)$this->eStructureNetwork['id']] + $this->getInput('zztest.structure-autre@example.org')), 'une structure qui n\'est pas au compte est refusée');
		$this->assertTrue(DateEnrollmentLib::getByDateAndUser($eDate, $eUser)->empty(), 'rien ne s\'écrit');

		$this->assertEquals(\ViewAction::class, $this->call('POST', $path.'/:doCreate', ['structure' => (string)$this->eStructureFarm['id']] + $this->getInput('zztest.structure@example.org'))[0], 'au nom de sa ferme');

		$eDateEnrollment = DateEnrollmentLib::getByDateAndUser($eDate, $eUser);

		$this->assertEquals($this->eStructureFarm['id'], $eDateEnrollment['structure']['id'] ?? NULL, 'la ligne porte la structure du compte');
		$this->assertEquals(NULL, $eDateEnrollment['structureName'], 'et pas de nom en texte libre');

		$eUserPersonal = $this->createPerson();

		$this->actAs($eUserPersonal);

		$this->assertEquals(\ViewAction::class, $this->call('POST', $path.'/:doCreate', ['structure' => ''] + $this->getInput('zztest.structure-personnel@example.org'))[0], 'à titre personnel');
		$this->assertTrue(DateEnrollmentLib::getByDateAndUser($eDate, $eUserPersonal)['structure']->empty(), 'la ligne n\'a pas de structure');

		$this->actAs(new \user\User());

		$this->assertEquals(\ViewAction::class, $this->call('POST', $path.'/:doCreate', ['structure' => (string)$this->eStructureFarm['id']] + $this->getInput('zztest.structure-visiteur@example.org'))[0], 'sans compte');

		$eDateEnrollmentGuest = $this->getLineByEmail($eDate, 'zztest.structure-visiteur@example.org');

		$this->assertTrue($eDateEnrollmentGuest['structure']->empty(), 'le visiteur n\'écrit pas de structure, même postée');
		$this->assertEquals('zzTest structure', $eDateEnrollmentGuest['structureName'], 'il garde le texte libre');

	}

	/**
	 * Une formation qui pose des critères a une page publique, qui n'inscrit qu'un compte (décidé le
	 * 2026-11-06) : un visiteur lit la fiche et, à la place du formulaire, la demande de se
	 * connecter, et un envoi forgé sans compte n'écrit rien. Un compte ouvre le formulaire, où ses
	 * structures sont jugées comme sur la fiche : la ferme F3, sans ventes, est refusée, et « à titre
	 * personnel » aussi.
	 */
	public function testChecksAccount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$path = $this->getPath().'/formations/'.$eDate['id'];

		$eCourse = CourseLib::getById($eDate['course']['id']);
		$eCourse['checks'] = new \Set(Course::HAS_SALE);
		CourseLib::update($eCourse, ['checks']);

		$this->actAs(new \user\User());

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $path, ['step' => 2]), 'le visiteur lit l\'adresse du formulaire');
		$this->assertFalse($this->viewData->online, 'sans compte, qui lui demande de se connecter (`getChecksAccount()`)');
		$this->assertTrue($this->call('POST', $path.'/:doCreate', $this->getInput('zztest.criteres-visiteur@example.org'))[0] !== \ViewAction::class, 'son inscription forgée est refusée');
		$this->assertTrue($this->getLineByEmail($eDate, 'zztest.criteres-visiteur@example.org')->empty(), 'rien ne s\'écrit');

		$eUser = $this->createPerson();

		$this->actAs($eUser);

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $path, ['step' => 2]), 'le compte ouvre le formulaire');
		$this->assertEquals([], $this->viewData->e['cStructure']->getIds(), 'aucune de ses structures n\'est admise');
		$this->assertEquals([$this->eStructureFarm['id']], $this->viewData->e['cStructureRefused']->getIds(), 'sa ferme est refusée');

		$this->assertEquals([\FailAction::class, 'DateEnrollment::structure.eligible'], $this->call('POST', $path.'/:doCreate', ['structure' => (string)$this->eStructureFarm['id']] + $this->getInput('zztest.criteres-ferme@example.org')), 'au nom de sa ferme, refusé');
		$this->assertEquals([\FailAction::class, 'DateEnrollment::structure.eligible'], $this->call('POST', $path.'/:doCreate', $this->getInput('zztest.criteres-personnel@example.org')), 'à titre personnel, refusé');
		$this->assertTrue(DateEnrollmentLib::getByDateAndUser($eDate, $eUser)->empty(), 'rien ne s\'écrit');

	}

	/**
	 * Le formulaire en connecté hors du réseau (mineur 8 de l'ui, tranché) : le compte ne
	 * ressaisit pas son identité, et le statut ne vient que d'une inscription précédente de la
	 * même personne. Sans elle, aucun défaut, comme pour l'anonyme, qui saisit son identité.
	 */
	public function testFormAccount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$eDateNext = $this->createDate($eDate['course'], NULL);
		$input = ['step' => 2];

		$eUserOutside = $this->createUser('zztest.formulaire-compte@example.org');

		$this->actAs($eUserOutside);

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $this->getPath().'/formations/'.$eDate['id'], $input), 'le compte ouvre le formulaire');
		$this->assertEquals(NULL, $this->viewData->e['trainee'], 'sans inscription précédente, aucun statut d\'office');
		$this->assertFalse(str_contains($this->getStepsHtml(), 'name="email"'), 'le compte ne ressaisit pas son adresse');
		$this->assertEquals(0, preg_match('/data-waiter="1"/', $this->getStepsHtml()), 'le bouton d\'envoi garde son libellé pendant l\'attente, un « 1 » le remplacerait');

		$this->createLineAccount($eDate, $eUserOutside);

		$this->actAs($eUserOutside);

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $this->getPath().'/formations/'.$eDateNext['id'], $input), 'une autre date');
		$this->assertEquals(DateEnrollment::FARMER, $this->viewData->e['trainee'], 'le statut de l\'inscription précédente est repris');

		$this->actAs(new \user\User());

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $this->getPath().'/formations/'.$eDate['id'], $input), 'l\'anonyme ouvre le formulaire');
		$this->assertEquals(NULL, $this->viewData->e['trainee'], 'sans statut d\'office');
		$this->assertTrue(str_contains($this->getStepsHtml(), 'name="email"'), 'mais saisit son adresse');

	}

	/**
	 * Le formulaire porte les engagements, que l'envoi juge avec le reste : sans la présence ou sans
	 * les conditions, le refus paraît dans le même envoi que celui d'un champ manquant, sur son
	 * groupe, et rien ne s'écrit ; tout coché, la ligne s'écrit d'un envoi. L'adresse de l'ancienne
	 * troisième étape mène au formulaire en 302, intégration gardée.
	 */
	public function testCommitmentForm(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$path = $this->getPath().'/formations/'.$eDate['id'];
		$urlDate = DatePublicUi::urlDate(\structure\CommunityLib::getByStructure($this->eStructureNetwork), $eDate);

		$fw = new \FailWatch();
		CommunityLib::updateEnrollment($this->eStructureNetwork, ['learningConfirm' => '0', 'learningOnlineConfirm' => \structure\Community::FUNDING, 'learningConditions' => '<p>zzTest conditions</p>', 'learningMailContact' => '1']);
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('conditions refusées : '.json_encode($this->getFails($fw))));

		$this->actAs(new \user\User());

		$this->assertEquals([\RedirectAction::class, $urlDate.'?step=2'], $this->call('GET', $path, ['step' => 3]), 'l\'ancienne troisième étape mène au formulaire');
		$this->assertEquals('HTTP/1.1 302 Found', $this->redirectStatus, 'en 302, que le navigateur ne garde pas');
		$this->assertEquals([\RedirectAction::class, $urlDate.'?step=2&embed=1'], $this->call('GET', $path, ['step' => 3, 'embed' => 1]), 'intégrée, la redirection garde l\'iframe');

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $path, ['step' => 2]), 'le formulaire se sert');
		$html = $this->getStepsHtml();
		$this->assertTrue(str_contains($html, 'data-ajax-form="'.$urlDate.'/:doCreate"'), 'il envoie à doCreate');
		$this->assertTrue(str_contains($html, 'data-wrapper="committedAt conditions"'), 'la présence et les conditions forment un seul bloc, où leurs deux refus se posent');

		$email = 'zztest.engagements@example.org';
		$withoutName = $this->getInput($email);
		unset($withoutName['firstName']);

		$this->assertEquals([\FailAction::class, 'DateEnrollment::firstName.required, DateEnrollment::committedAt.commitment'], $this->call('POST', $path.'/:doCreate', ['commitment' => ['cancel', 'conditions']] + $withoutName), 'sans la présence, refusé avec le prénom manquant');
		$this->assertEquals([\FailAction::class, 'DateEnrollment::firstName.required, DateEnrollment::conditions.accepted'], $this->call('POST', $path.'/:doCreate', ['commitment' => ['presence', 'cancel']] + $withoutName), 'sans les conditions, refusé avec le prénom manquant');
		$this->assertEquals([\FailAction::class, 'DateEnrollment::conditions.accepted'], $this->call('POST', $path.'/:doCreate', ['commitment' => ['presence', 'cancel']] + $this->getInput($email)), 'sans les conditions, le reste rempli');
		$this->assertTrue($this->getLineByEmail($eDate, $email)->empty(), 'rien ne s\'écrit');

		$before = \Clock::datetime();

		$this->assertEquals([\ViewAction::class, NULL], $this->call('POST', $path.'/:doCreate', $this->getInput($email)), 'tout coché, l\'inscription s\'envoie');

		$eDateEnrollment = $this->getLineByEmail($eDate, $email);

		$this->assertTrue($eDateEnrollment->notEmpty(), 'la ligne s\'écrit d\'un seul envoi');
		$this->assertTrue($eDateEnrollment['committedAt'] >= $before and $eDateEnrollment['conditionsAcceptedAt'] >= $before, 'avec l\'heure de l\'engagement et celle des conditions');

	}

	/**
	 * L'engagement d'annuler au plus tôt ne se demande qu'à une personne finançable VIVEA, dans le bloc
	 * des engagements, sur la page publique comme sur le panneau du membre (G31, décidé le 2026-11-05).
	 */
	public function testViveaCancel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);

		// Hors de `build()` : il vérifierait que VIVEA est parmi les financeurs de la formation, et
		// le formulaire de la date n'est pas ce que le cas éprouve.
		Date::model()->update($eDate, ['priceCustom' => TRUE, 'funding' => new \Set(Course::VIVEA)]);

		$path = $this->getPath().'/formations/'.$eDate['id'];
		$commitments = ['presence', 'conditions'];
		$farmer = ['vivea' => DateEnrollment::FARMER, 'viveaAlready' => '0'];

		$this->actAs(new \user\User());

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $path, ['step' => 2]), 'le formulaire se sert');
		$this->assertTrue(str_contains($this->getStepsHtml(), 'data-wrapper="committedAt cancel"'), 'la case entre dans le bloc des engagements, où son refus se pose, et `LearningDate.changeVivea()` la montre ou la cache');

		$email = 'zztest.vivea-sans-annulation@example.org';
		$this->assertEquals([\FailAction::class, 'DateEnrollment::vivea.cancel'], $this->call('POST', $path.'/:doCreate', ['commitment' => $commitments] + $farmer + $this->getInput($email)), 'finançable, la case est exigée');
		$this->assertTrue($this->getLineByEmail($eDate, $email)->empty(), 'rien ne s\'écrit');

		$email = 'zztest.vivea-annulation@example.org';
		$this->assertEquals(\ViewAction::class, $this->call('POST', $path.'/:doCreate', ['commitment' => ['presence', 'cancel', 'conditions']] + $farmer + $this->getInput($email))[0], 'finançable, case cochée');
		$this->assertEquals(DateEnrollment::FARMER, $this->getLineByEmail($eDate, $email)['vivea'], 'la ligne s\'écrit');

		$email = 'zztest.vivea-public@example.org';
		$this->assertEquals(\ViewAction::class, $this->call('POST', $path.'/:doCreate', ['commitment' => $commitments, 'vivea' => DateEnrollment::PUBLIC] + $this->getInput($email))[0], 'non finançable, la case n\'est pas demandée');
		$this->assertEquals(DateEnrollment::PUBLIC, $this->getLineByEmail($eDate, $email)['vivea'], 'la ligne s\'écrit');

		// Le panneau du membre s'ouvre à qui lit la formation : l'équipe du réseau.
		$eUser = $this->createPerson();
		$this->join($eUser, $this->eStructureNetwork);

		$eUserPublic = $this->createPerson();
		$this->join($eUserPublic, $this->eStructureNetwork);

		$create = function(\user\User $eUser, array $input) use($eDate): array {

			$this->actAs($eUser);
			$result = $this->executePage('learning/dateEnrollment:doCreate', ['date' => (string)$eDate['id'], 'structure' => '', 'trainee' => DateEnrollment::FARMER] + $input + self::PERSONAL);
			$this->actAs($this->eUserAdmin);

			return $result;

		};

		$this->assertEquals([\FailAction::class, 'DateEnrollment::vivea.cancel'], $create($eUser, ['commitment' => $commitments] + $farmer), 'le panneau du membre l\'exige aussi d\'une personne finançable');
		$this->assertTrue(DateEnrollmentLib::getByDateAndUser($eDate, $eUser)->empty(), 'rien ne s\'écrit');
		$this->assertEquals(\ReloadAction::class, $create($eUser, ['commitment' => ['presence', 'cancel', 'conditions']] + $farmer)[0], 'case cochée, la ligne s\'écrit');
		$this->assertEquals(\ReloadAction::class, $create($eUserPublic, ['commitment' => $commitments, 'vivea' => DateEnrollment::PUBLIC])[0], 'et ne la demande pas en non finançable');
		$this->assertEquals(DateEnrollment::PUBLIC, DateEnrollmentLib::getByDateAndUser($eDate, $eUserPublic)['vivea'], 'la ligne s\'écrit');

	}

	/**
	 * Sans session, la page publique ne relit ni ne réécrit une ligne qui porte un compte : une
	 * ligne rattachée garde l'adresse saisie, et un inconnu qui la tape ne doit ni la rouvrir, ni y
	 * poser son nom, ni recevoir quoi que ce soit (bloquant 1 de la relecture). L'adresse d'un compte
	 * sans ligne sur la date s'inscrit et reçoit son accusé (décidé le 2026-12-05), mais la page du
	 * jeton ne s'ouvre qu'à ce compte connecté, qui reprend alors la ligne. Sans session ou avec un
	 * autre compte, ni la page ni l'annulation ne s'ouvrent.
	 */
	public function testAccountLineUntouched(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$email = 'zztest.titulaire@example.org';
		$path = $this->getPath().'/formations/'.$eDate['id'].'/:doCreate';

		$this->actAs(new \user\User());

		$this->call('POST', $path, $this->getInput($email));

		$eUser = $this->createUser($email);

		DateEnrollmentLib::attachByUser($eUser);
		DateEnrollmentLib::cancel($this->getLineByEmail($eDate, $email), DateEnrollment::USER);

		$mailedAt = $this->getMailedAt($eDate, $email);

		$this->actAs(new \user\User());

		$this->assertEquals([\ViewAction::class, NULL], $this->call('POST', $path, ['firstName' => 'Zzintrus'] + $this->getInput($email)), 'l\'inconnu reçoit la réponse de tous');

		$eDateEnrollment = $this->getLineByEmail($eDate, $email);

		$this->assertEquals($eUser['id'], $eDateEnrollment['user']['id'], 'la ligne garde son compte');
		$this->assertEquals(DateEnrollment::CANCELED, $eDateEnrollment['status'], 'elle n\'est pas rouverte');
		$this->assertEquals('Zztest', $eDateEnrollment['firstName'], 'le nom saisi par l\'inconnu n\'y est pas');
		$this->assertEquals($mailedAt, $eDateEnrollment['mailedAt'], 'rien n\'est parti à l\'adresse');
		$this->assertEquals(1, DateEnrollment::model()->whereDate($eDate)->whereEmail($email)->count(), 'aucune seconde ligne');

		$emailAccount = 'zztest.compte-existant@example.org';
		$eUserAccount = $this->createUser($emailAccount);

		$this->actAs(new \user\User());

		$this->assertEquals([\ViewAction::class, NULL], $this->call('POST', $path, $this->getInput($emailAccount)), 'l\'adresse d\'un compte reçoit la même réponse');

		$eDateEnrollmentAccount = $this->getLineByEmail($eDate, $emailAccount);

		$this->assertTrue($eDateEnrollmentAccount->notEmpty() and $eDateEnrollmentAccount['user']->empty(), 'la ligne s\'écrit sans compte');
		$this->assertTrue($eDateEnrollmentAccount['mailedAt'] !== NULL, 'l\'accusé part à l\'adresse du compte');

		$pathToken = $this->getPath().'/inscription/'.$eDateEnrollmentAccount['token'];

		$this->assertEquals([\ViewAction::class, ':accountRequired'], $this->call('GET', $pathToken), 'sans session, la page du jeton demande de se connecter');
		$this->assertFalse($this->viewData->logged, 'en le proposant');
		$this->assertAccountRequiredPage($eDate, $emailAccount, 'sans session');
		$this->assertEquals([\ViewAction::class, ':accountRequired'], $this->call('POST', $pathToken.'/:doCancel'), 'et l\'annulation aussi');

		$this->actAs($eUser);

		$this->assertEquals([\ViewAction::class, ':accountRequired'], $this->call('GET', $pathToken), 'un autre compte ne lit pas la page');
		$this->assertTrue($this->viewData->logged, 'qui lui dit de changer de compte');
		$this->assertAccountRequiredPage($eDate, $emailAccount, 'avec un autre compte');
		$this->assertEquals([\ViewAction::class, ':accountRequired'], $this->call('POST', $pathToken.'/:doCancel'), 'ni n\'annule');

		$eDateEnrollmentAccount = $this->getLineByEmail($eDate, $emailAccount);

		$this->assertTrue($eDateEnrollmentAccount['user']->empty(), 'la ligne reste sans compte');
		$this->assertTrue($eDateEnrollmentAccount->isOpen(), 'et ouverte');

		$this->actAs($eUserAccount);

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $pathToken), 'le compte de l\'adresse lit la page');
		$this->assertTrue($this->getLineByEmail($eDate, $emailAccount)['user']->empty(), 'sans la reprendre, une lecture n\'écrivant rien');
		$this->assertEquals(\RedirectAction::class, $this->call('POST', $pathToken.'/:doCancel')[0], 'il annule');
		$this->assertEquals(DateEnrollment::CANCELED, $this->getLineByEmail($eDate, $emailAccount)['status'], 'la ligne est annulée');

	}

	/**
	 * Le scénario de la relecture : une ligne sans compte sur la date, puis le compte de l'adresse
	 * qui s'y inscrit depuis un navigateur déjà connecté, puis le lien de l'accusé suivi sans session.
	 * La connexion fond la ligne du jeton dans celle du compte et supprime le jeton : elle mène donc à
	 * la page de la date (`DatePublicUi::urlLogin()`), qui lit la ligne gardée, jamais à un 404.
	 */
	public function testAccountLineMergedAtLogin(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$email = 'zztest.fusion@example.org';

		$eUserAccount = $this->createUser($email);

		$this->actAs(new \user\User());

		$this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', $this->getInput($email));

		$eDateEnrollmentToken = $this->getLineByEmail($eDate, $email);

		$this->assertTrue($eDateEnrollmentToken->notEmpty() and $eDateEnrollmentToken['user']->empty(), 'la ligne s\'écrit sans compte');

		// La clé `[email, date]` n'admet pas deux lignes à la même adresse : celle du compte garde
		// l'adresse sous laquelle elle s'est écrite.
		$this->createLineOfAccount($eDate, $eUserAccount, 'zztest.ligne-compte@example.org');

		$pathToken = $this->getPath().'/inscription/'.$eDateEnrollmentToken['token'];

		$this->assertEquals([\ViewAction::class, ':accountRequired'], $this->call('GET', $pathToken), 'sans session, le lien demande de se connecter');

		\learning\UserObserverLib::logIn($eUserAccount);

		$this->actAs($eUserAccount);

		$this->assertTrue(DateEnrollmentLib::getByToken($eDateEnrollmentToken['token'])->empty(), 'la connexion a fondu la ligne du jeton');

		$eDateEnrollmentKept = DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereDate($eDate)
			->whereUser($eUserAccount)
			->get();

		$this->assertEquals([\ViewAction::class, ':/reseau/{fqn}/inscription/{token}'], $this->call('GET', $this->getPath().'/formations/'.$eDate['id']), 'la page de la date, où mène la connexion, s\'ouvre');
		$this->assertTrue($this->viewData->eDateEnrollment->is($eDateEnrollmentKept), 'sur la ligne gardée');

	}

	/**
	 * Un compte hors du réseau qui tient une ligne ouverte sans jeton, venue de la fiche du temps où
	 * il était du réseau, lit l'état de sa ligne sur la page publique, jamais une page d'erreur
	 * (remarque 10 de la relecture). Sans jeton, pas de geste d'annulation ici.
	 */
	public function testAccountLineWithoutToken(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$eUser = $this->createUser('zztest.ancien-membre@example.org');

		$eDateEnrollment = $this->createLineAccount($eDate, $eUser);

		$this->assertEquals(NULL, $eDateEnrollment['token'], 'la ligne du membre n\'a pas de jeton');

		$this->actAs($eUser);

		$this->assertFalse(CourseLib::getById($eDate['course']['id'])->canRead(), 'le compte ne lit plus la formation');
		$this->assertEquals([\ViewAction::class, ':/reseau/{fqn}/inscription/{token}'], $this->call('GET', $this->getPath().'/formations/'.$eDate['id']), 'il lit sa ligne à la place de la fiche');

		$view = $this->renderView();

		$this->assertTrue(str_contains($view, 'id="learning-public-enrollment"'), 'la vue de sa ligne se rend : '.substr(strip_tags($view), 0, 200));

		// Depuis une ancienne adresse du réseau, la même redirection que la page d'une inscription.
		\structure\CommunityRedirectLib::create(new \structure\CommunityRedirect([
			'fqn' => 'zztest-ancienne-adresse-compte',
			'structure' => $this->eStructureNetwork,
		]));

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);

		$this->assertEquals([\RedirectAction::class, DatePublicUi::urlDate($eCommunity, $eDate)], $this->call('GET', 'reseau/zztest-ancienne-adresse-compte/formations/'.$eDate['id']), 'depuis une ancienne adresse, vers l\'adresse actuelle');

		// Posé comme la page le pose sur la ligne qu'elle rend.
		$eDateEnrollment['losesLessons'] = DateEnrollmentLib::losesLessons($eDateEnrollment);

		$h = $this->getEnrollmentHtml($eDateEnrollment);

		$this->assertTrue(str_contains($h, DatePublicUi::urlDate($eCommunity, $eDate).'/:doCancel'), 'le geste d\'annulation passe par la date, sans jeton');
		$this->assertTrue(str_contains($h, 'data-confirm="'), 'et se confirme');

	}

	/**
	 * La personne connectée annule sa propre ligne sans jeton, par les règles de l'annulation par le
	 * jeton (point 7 de la contre-recette) : `DateEnrollmentLib::cancel()` et `acceptCancel()`, le
	 * droit étant celui du compte (`canCancel()`) et non d'un jeton. Personne d'autre ne l'atteint :
	 * ni sans session, ni sous un autre compte, qui n'a pas de ligne sur la date, ni le compte lui-même
	 * sous l'adresse d'un autre réseau, que la date ne concerne pas.
	 */
	public function testAccountLineCancel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$eUser = $this->createUser('zztest.annule-compte@example.org');

		$eDateEnrollment = $this->createLineAccount($eDate, $eUser);
		$path = $this->getPath().'/formations/'.$eDate['id'].'/:doCancel';

		$this->actAs(new \user\User());

		$this->assertEquals([\ViewAction::class, '/error:404'], $this->call('POST', $path), 'sans session, la date n\'a pas de ligne à annuler');

		$this->actAs($this->createUser('zztest.annule-autre@example.org'));

		$this->assertEquals([\ViewAction::class, '/error:404'], $this->call('POST', $path), 'un autre compte non plus');
		$this->actAs($eUser);

		$pathOther = 'reseau/'.\structure\CommunityLib::getByStructure($this->getNetworkOther())['fqn'].'/formations/'.$eDate['id'].'/:doCancel';

		$this->assertEquals([\ViewAction::class, '/error:404'], $this->call('POST', $pathOther), 'sous l\'adresse d\'un autre réseau, la date n\'existe pas');
		$this->assertEquals(DateEnrollment::REQUESTED, DateEnrollmentLib::getById($eDateEnrollment['id'])['status'], 'la ligne est intacte');

		$this->assertEquals([\ViewAction::class, NULL], $this->call('POST', $path), 'le compte annule sa ligne');

		// La réponse est du JSON d'instructions ajax, dont les accents sont échappés.
		$view = $this->renderView();
		$instructions = json_encode(json_decode($view, TRUE), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

		$this->assertTrue(str_contains($instructions, '#learning-public-enrollment'), 'la vue repeint la ligne dans son nouvel état : '.substr($view, 0, 300));

		$eDateEnrollmentCanceled = DateEnrollmentLib::getById($eDateEnrollment['id']);

		$this->assertEquals(DateEnrollment::CANCELED, $eDateEnrollmentCanceled['status'], 'elle est annulée');
		$this->assertEquals(DateEnrollment::USER, $eDateEnrollmentCanceled['canceledBy'], 'à sa demande');

		$this->actAs($eUser);

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->call('POST', $path), 'une ligne annulée ne s\'annule pas deux fois');

	}

	/**
	 * Connecté, la liste dit l'état de la ligne ouverte du compte sur une date et mène à la page de
	 * cette ligne, au lieu de proposer de s'y inscrire de nouveau (point 3 de la contre-recette), sur
	 * `/formations` comme à la racine du réseau. Sans session, la même date propose l'inscription.
	 */
	public function testListOwnLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$eUser = $this->createUser('zztest.liste-compte@example.org');

		$this->createLineAccount($eDate, $eUser);

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);
		$link = 'href="'.DatePublicUi::urlDate($eCommunity, $eDate).'"';

		foreach(['/formations' => 'la liste', '' => 'la racine'] as $suffix => $label) {

			$this->actAs($eUser);

			$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $this->getPath().$suffix), $label.' se sert au compte');

			$cCourse = $this->getCourseDated($eDate);

			$this->assertEquals(DateEnrollment::REQUESTED, $this->getDateDated($cCourse, $eDate)['eDateEnrollment']['status'], $label.' dit l\'état de sa demande');
			$this->assertTrue(str_contains($this->getUi()->getList($cCourse), $link), $label.' mène à la page de sa demande');

		}

		$this->actAs(new \user\User());

		$this->call('GET', $this->getPath().'/formations');

		$cCourse = $this->getCourseDated($eDate);

		$this->assertTrue(str_contains($this->getUi()->getList($cCourse), 'href="'.DatePublicUi::urlQuery(DatePublicUi::urlDate($eCommunity, $eDate), ['step' => 2], FALSE).'"'), 'sans session, la date propose l\'inscription, aux engagements');
		$this->assertFalse($this->getDateDated($cCourse, $eDate)['eDateEnrollment']->isOpen(), 'sans état de demande');

	}

	/**
	 * Une ancienne adresse du réseau mène à la même page sous l'adresse actuelle, à la racine comme
	 * sur la liste et la page d'une inscription (remarque 8 de la relecture).
	 */
	public function testOldAddress(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);

		$eCommunityRedirect = new \structure\CommunityRedirect([
			'fqn' => 'zztest-ancienne-adresse',
			'structure' => $this->eStructureNetwork,
		]);

		\structure\CommunityRedirect::model()->insert($eCommunityRedirect);

		$this->actAs(new \user\User());

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);

		$this->assertEquals([\TemporaryRedirectAction::class, \structure\CommunityUi::url($eCommunity)], $this->call('GET', 'reseau/zztest-ancienne-adresse'), 'la racine');
		$this->assertEquals([\RedirectAction::class, DatePublicUi::urlList($eCommunity)], $this->call('GET', 'reseau/zztest-ancienne-adresse/formations'), 'la liste');
		$this->assertEquals([\RedirectAction::class, DatePublicUi::urlDate($eCommunity, $eDate).'?embed=1'], $this->call('GET', 'reseau/zztest-ancienne-adresse/formations/'.$eDate['id'], ['embed' => 1]), 'une date, intégrée ou non');

		$this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', $this->getInput('zztest.ancienne@example.org'));

		$token = $this->getLineByEmail($eDate, 'zztest.ancienne@example.org')['token'];

		$this->assertEquals([\RedirectAction::class, DatePublicUi::urlEnrollment($eCommunity, $token)], $this->call('GET', 'reseau/zztest-ancienne-adresse/inscription/'.$token), 'la page d\'une inscription');
		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $this->getPath().'/formations'), 'l\'adresse actuelle se sert sans détour');

	}

	/**
	 * Une inscription confirmée ouvre la fiche d'une formation datée à qui ne la lirait pas
	 * autrement (arbitrage 3 a) ; une demande ne l'ouvre pas.
	 */
	public function testCanReadConfirmed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$eUser = $this->createUser('zztest.confirme-lecture@example.org');

		$this->actAs($eUser);

		$this->assertFalse(CourseLib::getById($eDate['course']['id'])->canRead(), 'le compte hors du réseau ne lit pas la formation');

		$this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', $this->getInput('zztest.ignoree@example.org'));

		$eDateEnrollment = DateEnrollmentLib::getByDateAndUser($eDate, $eUser);

		$this->assertEquals(DateEnrollment::REQUESTED, $eDateEnrollment['status'], 'sa demande est écrite');
		$this->assertFalse(CourseLib::getById($eDate['course']['id'])->canRead(), 'une demande n\'ouvre pas la fiche');

		DateEnrollmentLib::confirm($eDateEnrollment);

		$this->actAs($eUser);

		$this->assertTrue(CourseLib::getById($eDate['course']['id'])->canRead(), 'une inscription confirmée l\'ouvre');

	}

	/**
	 * Le verrou de la date, sur deux connexions réelles, pour deux adresses sans compte sur une date
	 * à une place : A écrit et garde sa transaction trois secondes, B attend le verrou, puis voit A et
	 * part en attente. Données écrites hors de la transaction du test et effacées à la fin.
	 */
	public function testLockTwoConnections(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		Course::model()->rollBack();

		$eCourse = new Course();

		try {

			$this->actAs($this->eUserAdmin);

			$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
			$eDate = $this->createDate($eCourse, 1);

			$load = '$eStructure = \\structure\\StructureLib::getById('.$this->eStructureNetwork['id'].');'
				.'$eStructure["community"] = \\structure\\CommunityLib::getByStructure($eStructure);'
				.'$e = \\learning\\DateEnrollmentLib::getPublicCreateElement(\\learning\\DateLib::getById('.$eDate['id'].'), $eStructure, new \\user\\User());'
				.'$e["firstName"] = "Zztest"; $e["lastName"] = "Verrou"; $e["email"] = "%s"; $e["trainee"] = \\learning\\DateEnrollment::FARMER; $e["committedAt"] = \\Clock::datetime();';

			$processA = $this->spawn(sprintf($load, 'zztest.verrou-a@example.org')
				.'\\learning\\DateEnrollment::model()->beginTransaction();'
				.'\\learning\\DateEnrollmentLib::createPublic($e);'
				.'sleep(3);'
				.'\\learning\\DateEnrollment::model()->commit();');

			sleep(1);

			$processB = $this->spawn(sprintf($load, 'zztest.verrou-b@example.org')
				.'$t = microtime(TRUE);'
				.'\\learning\\DateEnrollmentLib::createPublic($e);'
				.'echo "WAIT:", microtime(TRUE) - $t;');

			$outputB = $this->finish($processB);
			$this->finish($processA);

			$this->assertTrue(preg_match('/WAIT:([0-9.]+)/', $outputB, $match) === 1, 'le second processus a rendu son attente : '.$outputB);
			$this->assertTrue((float)($match[1] ?? 0) > 1.0, 'B a attendu le COMMIT de A ('.round((float)($match[1] ?? 0), 2).' s)');

			$this->assertEquals(DateEnrollment::REQUESTED, $this->getLineByEmail($eDate, 'zztest.verrou-a@example.org')['status'], 'A a pris la place');
			$this->assertEquals(DateEnrollment::WAITING, $this->getLineByEmail($eDate, 'zztest.verrou-b@example.org')['status'], 'B, qui a attendu le verrou, voit A et part en attente');

		} finally {

			if($eCourse->notEmpty()) {
				CourseLib::delete(CourseLib::getById($eCourse['id']));
			}

			Course::model()->beginTransaction();

		}

	}

	/**
	 * La fiche d'une formation qui pose des critères (lot G150) : à un compte dont aucune structure ne
	 * les remplit, le refus prend la place du geste qui mène au formulaire, sur la fiche comme sur
	 * l'encart d'une autre date choisie à côté, et le formulaire n'a ni champ ni envoi. Le visiteur
	 * garde le geste, le formulaire lui demandant de se connecter, et le compte admis aussi.
	 */
	public function testChecksFiche(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$path = $this->getPath().'/formations/'.$eDate['id'];

		$eCourse = CourseLib::getById($eDate['course']['id']);
		$eCourse['checks'] = new \Set(Course::HAS_SALE);
		CourseLib::update($eCourse, ['checks']);

		// La ferme F3 n'a ni ventes ni factures : elle ne remplit pas le critère tant que le cas ne le lui donne pas.
		\structure\FeatureLib::updateFeature($this->eStructureFarm, 'hasSales', FALSE);
		\structure\FeatureLib::updateFeature($this->eStructureFarm, 'hasInvoices', FALSE);

		$urlEnroll = DatePublicUi::urlQuery(DatePublicUi::urlDate(\structure\CommunityLib::getByStructure($this->eStructureNetwork), $eDate), ['step' => 2], FALSE);

		$offersEnroll = fn(): bool => str_contains($this->getUi()->getSide($this->viewData->e['date'], $this->viewData->cDateOther, $this->viewData->online), 'href="'.$urlEnroll.'"');

		$this->actAs(new \user\User());

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $path), 'le visiteur lit la fiche');
		$this->assertTrue($offersEnroll(), 'il garde le geste, qui mène à la connexion');

		$eUser = $this->createPerson();

		$this->actAs($eUser);

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $path), 'le compte refusé lit la fiche');
		$this->assertEquals([], $this->viewData->e['date']['course']['cStructureEligible']->getIds(), 'aucune de ses structures n\'est admise');
		$this->assertFalse($offersEnroll(), 'le geste ne lui est pas proposé');

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $path.'/:side'), 'l\'encart de la date choisie à côté');
		$this->assertFalse($offersEnroll(), 'ne le lui propose pas non plus');

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $path, ['step' => 2]), 'son formulaire se sert par l\'adresse');
		$html = $this->getStepsHtml();
		$this->assertFalse(str_contains($html, 'type="submit"'), 'sans envoi');
		$this->assertFalse(str_contains($html, 'name="trainee"'), 'ni champ');

		\structure\FeatureLib::updateFeature($this->eStructureFarm, 'hasSales', TRUE);

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $path), 'le compte admis lit la fiche');
		$this->assertEquals([$this->eStructureFarm['id']], $this->viewData->e['date']['course']['cStructureEligible']->getIds(), 'sa ferme est admise');
		$this->assertTrue($offersEnroll(), 'le geste lui est proposé');

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $path, ['step' => 2]), 'son formulaire');
		$this->assertTrue(str_contains($this->getStepsHtml(), 'type="submit"'), 'a son envoi');

	}

	/**
	 * La page de la date situe la formation sous son titre comme sa fiche (`CourseUi::getFicheContext()`) :
	 * elle charge le nom du niveau et le volume du programme, que la date ne porte pas avec sa
	 * formation. Le formulaire d'inscription garde sa tête courte et ne les charge pas.
	 */
	public function testFicheContext(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$path = $this->getPath().'/formations/'.$eDate['id'];

		$eChapter = $this->createChapter($eDate['course'], 'zzTest module de la ligne');
		$this->createLesson($eChapter, 'zzTest premier point', 30);
		$this->createLesson($eChapter, 'zzTest second point', 45);

		$this->actAs(new \user\User());

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $path), 'le visiteur lit la fiche');

		$eCourse = $this->viewData->e['date']['course'];

		$this->assertEquals($this->eLevel['name'], $eCourse['level']['name'], 'le nom du niveau est chargé');
		$this->assertEquals($this->eTheme['name'], $eCourse['theme']['name'], 'celui de la thématique aussi');
		$this->assertEquals(2, $eCourse['lessons'], 'les points du programme sont comptés');
		$context = CourseUi::getFicheContext($eCourse, 'mt-1 mb-0');

		$this->assertTrue(str_contains($context, \util\TextUi::nonBreaking(encode($this->eLevel['name']))), 'la ligne dit le niveau');
		$this->assertTrue(str_contains($this->getStepsHtml(), $context), 'la page de la date porte la ligne');

		$this->assertEquals([\ViewAction::class, NULL], $this->call('GET', $path, ['step' => 2]), 'le formulaire se sert');

		$form = $this->getStepsHtml();

		$this->assertTrue(str_contains($form, 'type="submit"'), 'et se rend');
		$this->assertFalse(str_contains($form, \util\TextUi::nonBreaking(encode($this->eLevel['name']))), 'sans la ligne');

	}

	/**
	 * Sur la liste, la carte d'une formation dit le prix de ses dates (lot G150), avec les lignes de la
	 * fiche de chacune, quand toutes disent le même.
	 */
	public function testListPricesSame(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$this->setCoursePrice($eDate['course']);
		$eDateNext = $this->createDate($eDate['course'], NULL);

		$prices = $this->getListPrices($eDate);

		$this->assertEquals(2, $this->getCourseDated($eDate)->first()['cDate']->count(), 'la carte porte les deux dates');
		$this->assertTrue($prices !== [], 'elle dit leur prix');
		$this->assertEquals($this->getSummaryPrices($this->getDateDated($this->getCourseDated($eDate), $eDateNext)), $prices, 'avec les lignes de la fiche de chacune');

	}

	/**
	 * Une date au prix personnalisé qui en dit un autre : la carte ne dit aucun prix plutôt qu'un prix
	 * faux pour l'une de ses dates, et chaque fiche dit le sien (lot G150).
	 */
	public function testListPricesDiffer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$this->setCoursePrice($eDate['course']);
		$eDateNext = $this->createDate($eDate['course'], NULL);

		// Le prix posé sans le panneau de la date, qui ne fait que ce build() sur les mêmes propriétés.
		$eDateNext = DateLib::getById($eDateNext['id']);
		$fw = new \FailWatch();
		$eDateNext->build(['priceCustom', ...CourseLib::getPropertiesPrice()], ['priceCustom' => '1', 'priceFunded' => '', 'price' => '60', 'fundingNote' => ''], new \PropertyList('update'));
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('prix de la date refusé : '.json_encode($fw->get())));
		DateLib::update($eDateNext, ['priceCustom', ...CourseLib::getPropertiesPrice()]);

		$prices = $this->getListPrices($eDate);
		$cCourse = $this->getCourseDated($eDate);

		$this->assertTrue($this->getSummaryPrices($this->getDateDated($cCourse, $eDate)) !== $this->getSummaryPrices($this->getDateDated($cCourse, $eDateNext)), 'décor : les deux fiches disent des prix différents');
		$this->assertEquals([], $prices, 'la carte n\'en dit aucun');

	}

	/**
	 * Les lignes du prix de la carte nomment VIVEA, et `isListPricesVivea()` le dit, d'où la carte retire
	 * la mention de son titre (lot G199j). Une formation que VIVEA finance sans prix financé ne dit
	 * que son prix, et le prédicat le dit aussi. Le libellé se lit pour que le prédicat, qui suit les
	 * branches de `getSummaryPrices()`, ne s'en écarte pas sans rougir.
	 */
	public function testListPricesVivea(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedDate(NULL);
		$this->createDate($eDate['course'], NULL);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdatePrice', ['id' => (string)$eDate['course']['id'], 'paid' => '1', 'priceFunded' => '30', 'price' => '90', 'funding' => [Course::VIVEA], 'fundingNote' => '']), 'décor : 30 € avec VIVEA, 90 € sans');

		$this->assertTrue($this->isListPricesNamingVivea($eDate), 'les lignes du prix de la carte nomment VIVEA');
		$this->assertTrue($this->isListPricesVivea($eDate), 'le prédicat le dit, la mention se retire');

		$this->actAs($this->eUserAdmin);
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdatePrice', ['id' => (string)$eDate['course']['id'], 'paid' => '1', 'priceFunded' => '', 'price' => '90', 'funding' => [Course::VIVEA], 'fundingNote' => '']), 'décor : 90 €, VIVEA sans prix financé');

		$this->assertTrue($this->getListPrices($eDate) !== [], 'décor : la carte dit encore un prix');
		$this->assertFalse($this->isListPricesNamingVivea($eDate), 'qui ne nomme pas VIVEA');
		$this->assertFalse($this->isListPricesVivea($eDate), 'le prédicat le dit, la mention reste');

	}

	/**
	 * Un libellé des lignes du prix de la carte nomme VIVEA, sous le nom que lui donne le describer.
	 */
	private function isListPricesNamingVivea(Date $eDate): bool {

		$vivea = CourseUi::getFundingLabels(new \Set(Course::VIVEA))[0];

		return array_find(array_keys($this->getListPrices($eDate)), fn(string $label) => str_contains($label, $vivea)) !== NULL;

	}

	private function isListPricesVivea(Date $eDate): bool {
		return new \ReflectionMethod(DatePublicUi::class, 'isListPricesVivea')->invoke(NULL, $this->getCourseDated($eDate)->first());
	}

	/**
	 * Les lignes du prix de la carte de la formation de `$eDate`, sur la liste lue par un visiteur.
	 */
	private function getListPrices(Date $eDate): array {

		$this->actAs(new \user\User());

		$this->viewData = $this->executeView($this->getPath().'/formations', []);

		return new \ReflectionMethod(DatePublicUi::class, 'getListPrices')->invoke(NULL, $this->getCourseDated($eDate)->first());

	}

	/**
	 * La formation à 90 €, posée par la route du panneau du prix comme l'équipe la pose.
	 */
	private function setCoursePrice(Course $eCourse): void {
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdatePrice', ['id' => (string)$eCourse['id'], 'paid' => '1', 'priceFunded' => '', 'price' => '90', 'fundingNote' => '']), 'décor : la formation à 90 €');
	}

	private function getSummaryPrices(Date $eDate): array {
		return new \ReflectionMethod(DatePublicUi::class, 'getSummaryPrices')->invoke(NULL, $eDate);
	}

	/**
	 * L'envoi du formulaire d'inscription, identité et engagements compris, en chaînes comme le
	 * navigateur les poste.
	 */
	private function getInput(string $email): array {

		return [
			'firstName' => 'Zztest',
			'lastName' => 'Public',
			'email' => $email,
			'structureName' => 'zzTest structure',
			// « Au nom de » d'un compte, à titre personnel ; la page sans compte ne le lit pas.
			'structure' => '',
			'trainee' => DateEnrollment::FARMER,
			'commitment' => ['presence', 'cancel', 'conditions'],
		] + self::PERSONAL;

	}

	/**
	 * Le plafond atteint : le refus de tous (`email.openMax`), et aucune ligne de plus à l'adresse sur
	 * la date.
	 */
	private function assertRefusedOpenMax(Date $eDate, string $email, string $case, int $expectedLines = 0): void {

		$this->assertEquals([\FailAction::class, 'DateEnrollment::email.openMax'], $this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', $this->getInput($email)), $case.' reçoit le refus du plafond');
		$this->assertEquals($expectedLines, DateEnrollment::model()->whereDate($eDate)->whereEmail($email)->count(), $case.' n\'écrit aucune ligne');

	}

	/**
	 * Une ligne de compte sur la date, à l'adresse saisie, comme `attachByUser()` la laisse : écrite hors
	 * `build()`, pour poser l'état sans passer par une connexion, qui rattacherait aussi les lignes
	 * sans compte que le cas éprouve.
	 */
	private function createLineOfAccount(Date $eDate, \user\User $eUser, string $email): void {

		$this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', ['firstName' => 'Zzcompte'] + $this->getInput('zztest.ligne-compte@example.org'));

		$eDateEnrollment = $this->getLineByEmail($eDate, 'zztest.ligne-compte@example.org');

		DateEnrollment::model()->update($eDateEnrollment, ['user' => $eUser, 'email' => $email]);

	}

	/**
	 * Un envoi que la page tait sur une adresse qui a déjà sa ligne à la date : la réponse de tous, la
	 * ligne telle qu'avant et aucune autre, et l'écran « envoyé », que la vue rend en JSON, ou le
	 * message de ce qui l'en empêche (`renderView()`).
	 */
	private function assertSent(Date $eDate, string $email, string $case): void {

		$properties = ['status', 'canceledBy', 'canceledAt', 'requestedAt', 'mailedAt', 'firstName', 'price', 'priceCustom', 'paidAt', 'token'];

		$written = $this->getLineByEmail($eDate, $email)->extracts($properties);

		$this->assertEquals([\ViewAction::class, NULL], $this->call('POST', $this->getPath().'/formations/'.$eDate['id'].'/:doCreate', ['firstName' => 'Zzautre'] + $this->getInput($email)), $case.' reçoit la réponse de tous');
		$this->assertEquals($written, $this->getLineByEmail($eDate, $email)->extracts($properties), $case.' n\'écrit rien sur sa ligne');
		$this->assertEquals(1, DateEnrollment::model()->whereDate($eDate)->whereEmail($email)->count(), $case.' n\'ajoute aucune ligne');

		$view = $this->renderView();

		$this->assertTrue(json_decode($view) !== NULL, $case.' rend l\'écran « envoyé » : '.substr($view, 0, 200));

	}

	/**
	 * Le dernier accusé de réception parti pour la ligne de l'adresse sur la date. Il se lit sur la
	 * ligne et non dans la file des e-mails : en dev, `SendLib` n'écrit rien pour une adresse hors de
	 * `MailSetting::$devSendOnly`, et l'y ajouter ferait partir un vrai envoi chez le prestataire.
	 */
	private function getMailedAt(Date $eDate, string $email): ?string {
		return $this->getLineByEmail($eDate, $email)['mailedAt'];
	}

	/**
	 * La carte de la formation de `$eDate` sur la dernière page jouée.
	 */
	private function getCourseDated(Date $eDate): \Collection {
		return $this->viewData->cCourseDated->find(fn(Course $eCourseListed) => $eCourseListed->is($eDate['course']));
	}

	private function getDateDated(\Collection $cCourse, Date $eDate): Date {
		return $cCourse->first()['cDate']->find(fn(Date $eDateListed) => $eDateListed->is($eDate))->first();
	}

	private function getUi(): DatePublicUi {

		$eStructureCommunity = \structure\StructureLib::getById($this->eStructureNetwork['id']);

		return new DatePublicUi($eStructureCommunity, \structure\CommunityLib::getByStructure($eStructureCommunity), FALSE);

	}

	/**
	 * La page du jeton telle que la route la rend : `course.lessons` posé, qui dit si la place délivre
	 * une attestation de présence (lot L8f).
	 */
	private function getEnrollmentHtml(DateEnrollment $eDateEnrollment): string {

		DateEnrollmentLib::fillLessons(new \Collection([$eDateEnrollment]));

		return $this->getUi()->getEnrollment($eDateEnrollment);

	}

	/**
	 * La page de la porte de connexion, rendue entière, titre et métadonnées compris : elle ne
	 * contient l'adresse de la ligne sous aucune forme, ce qui dirait à qui tient le lien que cette
	 * adresse a un compte (décidé le 2026-12-05). Sa connexion mène à la page de la date, jamais au
	 * jeton, que la connexion peut supprimer.
	 */
	private function assertAccountRequiredPage(Date $eDate, string $email, string $case): void {

		$view = $this->renderView();
		$viewDecoded = html_entity_decode(urldecode(stripslashes($view)));

		$this->assertTrue(str_contains($viewDecoded, '/user/log:'), $case.', la page se rend : '.$view);
		$this->assertFalse(str_contains(strtolower($viewDecoded), strtolower($email)), $case.', la page ne contient pas l\'adresse');
		$this->assertFalse(str_contains($viewDecoded, explode('@', $email)[0]), $case.', ni sa partie locale');
		$this->assertTrue(str_contains(stripslashes($view), urlencode(DatePublicUi::urlDate($this->viewData->eCommunity, $eDate))), $case.', la connexion mène à la page de la date');

	}

	/**
	 * La dernière vue levée, rendue par le cadriciel comme il la servirait, ou le message qui l'en
	 * empêche.
	 */
	private function renderView(): string {

		// `ViewAction::run()` ouvre son propre tampon et ne le referme pas.
		$level = ob_get_level();
		ob_start();

		try {
			$this->viewAction->run();
			$error = NULL;
		} catch(\Exception $e) {
			$error = $e->getMessage();
		}

		$rendered = '';

		while(ob_get_level() > $level) {
			$rendered = ob_get_clean().$rendered;
		}

		return $error ?? $rendered;

	}

	/**
	 * La page de la date telle que `getSteps()` la rend, sur les données de la dernière page jouée.
	 */
	private function getStepsHtml(): string {

		$data = $this->viewData;

		return $this->getUi()->getSteps($data->e, $data->step, $data->status, $data->cChapter, $data->cStaff, $data->online);

	}

	private function getPath(): string {
		return 'reseau/'.\structure\CommunityLib::getByStructure($this->eStructureNetwork)['fqn'];
	}

	/**
	 * Une formation publiée et datée du réseau, ouverte à ses fermes, et une date dans dix jours.
	 */
	private function seedDate(?int $seats): Date {

		$eCourse = $this->seed(Course::ONSITE);

		$this->assertEquals([], $this->shareNetwork($eCourse), 'formation ouverte aux membres du réseau');

		return $this->createDate($eCourse, $seats);

	}

	private function createDate(Course $eCourse, ?int $seats): Date {

		$eDate = new Date(['course' => $eCourse]);

		$fw = new \FailWatch();

		$eDate->build(DateLib::getPropertiesCreate(), $this->postSequences([
			[$this->day(10), '09:00', '17:00', $eCourse->getDefaultSequence()['mode'], 'Salle des fêtes, Crest'],
		]) + [
			'link' => 'https://visio.example.org/zztest',
			'seats' => ($seats === NULL) ? '' : (string)$seats,
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('date refusée : '.json_encode($fw->get())));

		DateLib::create($eDate);

		return DateLib::getById($eDate['id']);

	}

	private function createUser(string $email): \user\User {

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Public',
			'email' => $email,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		\user\UserLib::create($eUser);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création du compte refusée : '.json_encode($fw->get())));

		return $this->getUser($eUser['id']);

	}

	/**
	 * Une personne de la ferme rattachée, qui lit donc une formation ouverte aux fermes du réseau.
	 */
	private function createPerson(): \user\User {

		$this->people++;

		$eUser = $this->createUser('zztest.public-membre-'.$this->people.'@example.org');

		$this->join($eUser, $this->eStructureFarm);

		return $eUser;

	}

	/**
	 * Une ligne sans compte écrite par le Lib, comme `doCreate` la prépare.
	 */
	private function createLinePublic(Date $eDate, string $email): DateEnrollment {

		$eStructureCommunity = \structure\StructureLib::getById($this->eStructureNetwork['id']);
		$eStructureCommunity['community'] = \structure\CommunityLib::getByStructure($eStructureCommunity);

		$e = DateEnrollmentLib::getPublicCreateElement($eDate, $eStructureCommunity, new \user\User());
		$e['firstName'] = 'Zztest';
		$e['lastName'] = 'Public';
		$e['email'] = $email;
		$e['trainee'] = DateEnrollment::FARMER;
		$e['committedAt'] = \Clock::datetime();

		$fw = new \FailWatch();

		DateEnrollmentLib::createPublic($e);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('inscription publique refusée : '.json_encode($this->getFails($fw))));

		return DateEnrollmentLib::getById($e['id'], DateEnrollment::getSelection());

	}

	/**
	 * La ligne du compte, écrite par le chemin du panneau du membre.
	 */
	private function createLineAccount(Date $eDate, \user\User $eUser): DateEnrollment {

		$e = DateEnrollmentLib::getCreateElement($eDate, $eUser);
		$e['structure'] = new \structure\Structure();
		$e['trainee'] = DateEnrollment::FARMER;
		$e['committedAt'] = \Clock::datetime();

		DateEnrollmentLib::create($e);

		return DateEnrollmentLib::getByDateAndUser($eDate, $eUser);

	}

	private function getLineByEmail(Date $eDate, string $email): DateEnrollment {

		return DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereDate($eDate)
			->whereEmail($email)
			->get();

	}

	private function setConfirm(bool $confirm): void {

		$fw = new \FailWatch();

		CommunityLib::updateEnrollment($this->eStructureNetwork, ['learningConfirm' => $confirm ? '1' : '0', 'learningOnlineConfirm' => \structure\Community::FUNDING, 'learningMailContact' => '1']);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('réglage refusé : '.json_encode($this->getFails($fw))));

	}

	/**
	 * Un autre réseau de la base qui a une adresse, pour les dates et les jetons qu'on lit sous la
	 * mauvaise adresse.
	 */
	private function getNetworkOther(): \structure\Structure {

		foreach($this->getNetworks() as $eStructure) {
			if($eStructure['id'] !== $this->eStructureNetwork['id']) {
				return $eStructure;
			}
		}

		throw new \Exception('aucun autre réseau avec une adresse dans cette base');

	}

	/**
	 * Un réseau sans date ni formation en ligne proposée, qui relève des prix (`$withQuotation`) ou
	 * non : les deux autres issues de la racine. Ouvert aux formations, pour que sa racine ne doive
	 * ces issues qu'à ce qu'il ne propose pas. Faute d'un réseau qui relève des prix, le test ouvre les relevés, dans
	 * sa transaction, sur un autre réseau du décor que `$eStructureExcluded`.
	 */
	private function getNetworkWithout(bool $withQuotation, \structure\Structure $eStructureExcluded = new \structure\Structure()): \structure\Structure {

		$eStructureCandidate = new \structure\Structure();

		foreach($this->getNetworks() as $eStructure) {

			if(
				$eStructure->is($eStructureExcluded) or
				$eStructure->acceptLearning() === FALSE or
				DateLib::existsPublicByCommunity($eStructure) or
				CourseLib::getPublicOnlineByCommunity($eStructure)->notEmpty()
			) {
				continue;
			}

			if(($eStructure->acceptGroupQuotationSetting() and $eStructure->acceptGroupQuotation()) === $withQuotation) {
				return $eStructure;
			}

			if($eStructureCandidate->empty() and $eStructure->acceptGroupQuotationSetting()) {
				$eStructureCandidate = $eStructure;
			}

		}

		if($withQuotation and $eStructureCandidate->notEmpty()) {

			$eFeature = \structure\FeatureLib::readByStructure($eStructureCandidate);
			$eFeature['hasQuotation'] = TRUE;

			\structure\FeatureLib::update($eFeature, ['hasQuotation']);

			$this->forgetMemoization();

			return $eStructureCandidate;

		}

		throw new \Exception('aucun réseau sans date ni formation en ligne '.($withQuotation ? 'qui relève des prix' : 'ni relevés').' dans cette base');

	}

	private function getNetworks(): \Collection {

		$structures = \structure\Community::model()
			->select('structure')
			->getCollection()
			->getColumnCollection('structure')
			->getIds();

		return \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId('IN', $structures)
			->whereType(\structure\Structure::COMMUNITY)
			->whereCommunityType(\structure\Structure::NETWORK)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * La route jouée par son adresse, comme `CommunityAddress::callRoute()` : la classe de l'action,
	 * et la vue d'une `ViewAction`, l'adresse d'une redirection ou le refus d'une `FailAction`.
	 *
	 * @return array{0: string, 1: ?string}
	 */
	private function call(string $method, string $path, array $input = []): array {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = match($method) {
			'GET' => [$input, [], $input],
			'POST' => [[], $input, $input],
		};

		try {

			$pages = \Route::getCompatiblePages($path);

			// Aucune route sous cette méthode : le cadriciel servirait la 404.
			if($pages === []) {
				return ['aucune route', NULL];
			}

			// Ce que le démarrage de l'application pose avant toute page (`main\PageLib::common()`), que
			// `Page::execute()` ne rejoue pas et dont le gabarit a besoin pour rendre une vue. `isLogged`
			// reste à faux même pour un compte connecté : la navigation du compte lirait le reste de
			// `common()`, et aucun de ces tests ne porte sur elle. `ccStructureUser` est donc la collection
			// vide que `common()` pose hors connexion, que le pied de page passe à `getFooterUsageLinks`.
			$data = new \stdClass();
			$data->eUserOnline = \user\ConnectionLib::getOnline();
			$data->isLogged = FALSE;
			$data->ccStructureUser = new \Collection();
			$data->browserObsolete = FALSE;
			$data->logInExternal = NULL;

			\Page::execute($pages, $data);
			return ['aucune action', NULL];

		} catch(\ViewAction $action) {
			$this->viewData = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
			$this->viewAction = $action;
			return [\ViewAction::class, new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action)];
		} catch(\RedirectAction | \PermanentRedirectAction $action) {
			$this->redirectStatus = ($action instanceof \RedirectAction) ? new \ReflectionProperty($action, 'httpStatus')->getValue($action) : NULL;
			return [get_class($action), new \ReflectionProperty($action, 'url')->getValue($action)];
		} catch(\FailAction $action) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
			return [\FailAction::class, is_string($fail) ? $fail : implode(', ', array_column($fail->format(), 0))];
		} catch(\Action $action) {
			return [get_class($action), NULL];
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			$this->actAs(\user\ConnectionLib::getOnline());
		}

	}

	/**
	 * Le code du processus voyage par l'environnement, comme dans `DateEnrollment.t.php` : la commande
	 * ne se compose que de littéraux (`ShellCommandSentinel`).
	 */
	private function spawn(string $code): array {

		$process = proc_open(
			['php', 'framework/lime.php', '-e', 'dev', '-r', 'eval(getenv(\'DATE_PUBLIC_RACE\'));'],
			[1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
			$pipes,
			LIME_DIRECTORY,
			['DATE_PUBLIC_RACE' => $code] + getenv()
		);

		return [$process, $pipes];

	}

	private function finish(array $spawned): string {

		[$process, $pipes] = $spawned;

		$output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);

		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($process);

		return $output;

	}

}
?>
