<?php
namespace learning;

require_once __DIR__.'/LearningReviewFixture.t.php';

/**
 * Les formations en production, jouées en dev (lot ouverture-6659) : `LearningSetting::$active` à
 * faux, seules les structures de `LearningSetting::STRUCTURE_BETA` ouvertes. En dev, la liste porte le
 * réseau du décor (`COMMUNITY_NETWORK`) et celui des tutoriels ; le groupe de formation du décor
 * (`COMMUNITY_EDUCATION`) et tout réseau de la base hors du décor en sont absents.
 *
 * Le décor s'écrit avant la bascule, par les Lib, comme les autres tests du package : ce fichier
 * éprouve ce que voit et fait une structure ouverte ou fermée, pas la façon dont ses formations sont
 * nées. La bascule se fait par `simulateProduction()`, et `tearDown()` rend la valeur de départ.
 *
 * Lancement : dev/test package=learning file=ProductionAccess
 */
class ProductionAccessTest extends LearningReviewFixtureTest {

	private bool $activeInitial;

	public function setUp(): void {

		parent::setUp();

		$this->activeInitial = LearningSetting::$active;

	}

	public function tearDown(): void {

		LearningSetting::$active = $this->activeInitial;

		parent::tearDown();

	}

	/**
	 * La question posée à l'élément : ouverte pour une formation du réseau listé, fermée pour celle
	 * d'un groupe absent de la liste et pour une formation de l'équipe, qui suit l'ouverture à tous.
	 */
	public function testElement(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourseNetwork = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE);
		$eCourseEducation = $this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), Course::PUBLISHED, Course::PRIVATE);
		$eCourseTeam = $this->createCourse(new \structure\Structure(), Course::PUBLISHED, Course::ACCEPTED);

		$this->assertTrue($eCourseEducation->acceptRead(), 'en dev, tout est ouvert');

		$this->simulateProduction();

		$this->assertTrue($this->eStructureNetwork->acceptLearning(), 'le réseau listé est ouvert');
		$this->assertFalse($this->getCommunity(self::COMMUNITY_EDUCATION)->acceptLearning(), 'le groupe absent de la liste est fermé');

		$this->assertTrue($eCourseNetwork->acceptRead(), 'une formation du réseau listé se lit');
		$this->assertTrue($eCourseNetwork->acceptWrite(), 'et s\'écrit');

		$this->assertFalse($eCourseEducation->acceptRead(), 'une formation du groupe fermé ne se lit pas');
		$this->assertFalse($eCourseEducation->acceptWrite(), 'ni ne s\'écrit');

		$this->assertFalse($eCourseTeam->acceptRead(), 'une formation de l\'équipe ne se lit pas');
		$this->assertFalse($eCourseTeam->acceptWrite(), 'ni ne s\'écrit');

		$this->assertFalse($eCourseNetwork->acceptCatalog(), 'le catalogue public reste fermé, même au réseau listé');

	}

	/**
	 * L'onglet Diffusion est préparé en production comme en dev, puisque l'annonce aux membres et la
	 * page publique y vivent : seul le catalogue public en est retiré. L'ancienne adresse de la page
	 * redirige donc aussi en production.
	 */
	public function testDiffusion(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE);

		$this->simulateProduction();

		$data = $this->executeView('formation/'.$eCourse['id'].'/edition', ['tab' => 'diffusion']);
		$this->assertTrue($data instanceof \stdClass, 'l\'éditeur se prépare ('.(is_string($data) ? $data : 'vue').')');

		$this->assertTrue($data->withDiffusion, 'l\'onglet Diffusion est là');
		$this->assertFalse($data->eCourse['withCatalog'], 'sans le catalogue public');
		$this->assertTrue($data->eCourse['eCommunity']->notEmpty(), 'avec la page publique du réseau');

		$this->assertEquals(\PermanentRedirectAction::class, $this->executeView('formation/'.$eCourse['id'].'/catalogue', []), 'l\'ancienne adresse redirige vers l\'onglet');

	}

	/**
	 * L'équipe du réseau listé lit sa fiche, ouvre son éditeur et ses pages de groupe, écrit un
	 * module, et sa page publique répond.
	 */
	public function testListedReadsAndWrites(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eLesson = $this->getLesson(LessonLib::getByCourse($eCourse)->first()['id']);

		$this->simulateProduction();

		$this->actAs($this->eUserAdmin);

		$this->assertTrue($this->executeView('formation/'.$eCourse['id'], []) instanceof \stdClass, 'la fiche se lit');
		$this->assertTrue($this->executeView('formation/lecon/'.$eLesson['id'], []) instanceof \stdClass, 'la leçon se lit');
		$this->assertTrue($this->executeView('formation/'.$eCourse['id'].'/edition', []) instanceof \stdClass, 'l\'éditeur s\'ouvre');
		$this->assertTrue($this->executeView('groupe/'.$this->eStructureNetwork['id'].'/formations', []) instanceof \stdClass, 'la liste du groupe s\'ouvre');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/chapter:doCreate', ['course' => (string)$eCourse['id'], 'name' => 'zzTest module ouvert']), 'un module s\'écrit');

		$this->assertTrue($this->executeView($this->getPublicPath($this->eStructureNetwork).'/formations', []) instanceof \stdClass, 'la page publique du réseau répond');

		$this->assertTrue(BlockOwnerLib::canRead($eLesson), 'les blocs de la leçon se lisent');

	}

	/**
	 * Une formation d'une structure absente de la liste n'existe pas : sa fiche et sa leçon, pour un
	 * membre comme pour un visiteur, et les pages du groupe. Les adresses d'action forgées sont
	 * refusées par l'état de l'élément, que la page valide.
	 */
	public function testAbsentStructure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eStructureEducation = $this->getCommunity(self::COMMUNITY_EDUCATION);

		$eCourse = $this->createCourse($eStructureEducation, Course::PUBLISHED, Course::PRIVATE);
		$eChapter = $this->createChapter($eCourse, 'zzTest module');
		$eLesson = $this->getLesson($this->createLesson($eChapter, 'zzTest leçon', 10)['id']);

		$this->simulateProduction();

		$this->assertEquals(\NotExistsAction::class, $this->executeView('formation/'.$eCourse['id'], []), 'la fiche n\'existe pas pour l\'équipe du groupe');
		$this->assertEquals(\NotExistsAction::class, $this->executeView('formation/lecon/'.$eLesson['id'], []), 'ni la leçon');
		$this->assertEquals(\NotExistsAction::class, $this->executeView('groupe/'.$eStructureEducation['id'].'/formations', []), 'ni la liste du groupe');

		$this->assertEquals(\NotExpectedAction::class, $this->executeView('formation/'.$eCourse['id'].'/edition', []), 'l\'éditeur forgé est refusé');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->executePage('learning/chapter:doCreate', ['course' => (string)$eCourse['id'], 'name' => 'zzTest module fermé']), 'un module forgé est refusé');
		$this->assertEquals(\NotExpectedAction::class, $this->executeView('learning/progress:mine', ['id' => (string)$eCourse['id']]), 'le journal du stagiaire ne s\'ouvre pas');

		$this->assertFalse(BlockOwnerLib::canRead($eLesson), 'les blocs de la leçon ne se lisent pas');
		$this->assertFalse(BlockOwnerLib::canWrite($eLesson), 'ni ne s\'écrivent');

		$this->actAs(new \user\User());

		$this->assertEquals(\NotExistsAction::class, $this->executeView('formation/'.$eCourse['id'], []), 'un visiteur n\'est pas renvoyé à la connexion');

	}

	/**
	 * Une formation de l'équipe n'existe pas en production, lien direct compris.
	 */
	public function testTeam(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse(new \structure\Structure(), Course::PUBLISHED, Course::ACCEPTED);

		$this->simulateProduction();

		$this->assertEquals(\NotExistsAction::class, $this->executeView('formation/'.$eCourse['id'], []), 'la fiche n\'existe pas');

	}

	/**
	 * Un autre réseau que celui de la liste : sa page publique, son intégration et sa racine ne
	 * parlent pas de formations, et les inscrits d'une de ses dates ne se gèrent pas.
	 */
	public function testAbsentNetwork(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eStructureOther = $this->createNetworkOther();
		$this->join($this->eUserAdmin, $eStructureOther);

		$eCourse = $this->createCourse($eStructureOther, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$eDate = $this->createDate($eCourse, 10);
		$eDateEnrollment = $this->enrollRequested($eDate, $this->eUserReader);

		$this->simulateProduction();

		$this->assertEquals(\NotExistsAction::class, $this->executeView($this->getPublicPath($eStructureOther).'/formations', []), 'la page publique n\'existe pas');
		$this->assertEquals(\NotExistsAction::class, $this->executeView('reseau/embed-learning.js', ['id' => (string)$eStructureOther['id'], 'target' => 'zztest']), 'ni son intégration');
		$this->assertEquals(\NotExpectedAction::class, $this->executeView('formation/date/'.$eDate['id'], []), 'la liste des inscrits d\'une date forgée est refusée');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->executePage('learning/dateEnrollment:doConfirm', ['id' => (string)$eDateEnrollment['id']]), 'une demande forgée ne se confirme pas');

		$data = $this->executeView($this->getPublicPath($eStructureOther), []);
		$this->assertFalse(($data instanceof \stdClass) and isset($data->cDate), 'la racine du réseau ne lit pas ses dates');

	}

	/**
	 * Les deux crons balaient toute la base : en production, ils ne retiennent que les dates des
	 * structures ouvertes. Une date de demain et une date finie hier, sur le réseau listé et sur un
	 * autre réseau, toutes deux au catalogue pour que l'invitation à l'avis ne les écarte pas pour une
	 * autre raison.
	 */
	public function testCrons(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$mail = $this->getLastMail();

		$this->actAs($this->eUserAdmin);

		[$eCourseListed] = $this->seedCatalog();

		$eStructureOther = $this->createNetworkOther();
		$this->join($this->eUserAdmin, $eStructureOther);

		$eCourseOther = $this->createCourse($eStructureOther, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$eCourseOther['catalog'] = Course::ACCEPTED;
		CourseLib::update($eCourseOther, ['catalog']);

		$remind = [
			'réseau listé' => $this->age($this->enrollConfirmed($this->createDate($eCourseListed, 1), $this->createPerson())),
			'autre réseau' => $this->age($this->enrollConfirmed($this->createDate($eCourseOther, 1), $this->createPerson())),
		];

		$review = [
			'réseau listé' => $this->followDate($eCourseListed, $this->createPerson(), -1),
			'autre réseau' => $this->followDate($eCourseOther, $this->createPerson(), -1),
		];

		$this->assertEquals(2, count(array_intersect(DateEnrollmentLib::getRemindable()->getIds(), [$remind['réseau listé']['id'], $remind['autre réseau']['id']])), 'en dev, le rappel retient les deux dates');

		$this->simulateProduction();

		$this->assertTrue(LearningSetting::isActiveAnywhere(), 'les crons tournent dès qu\'une structure est ouverte');

		$remindable = DateEnrollmentLib::getRemindable()->getIds();
		$this->assertTrue(in_array($remind['réseau listé']['id'], $remindable), 'le rappel retient la date du réseau listé');
		$this->assertFalse(in_array($remind['autre réseau']['id'], $remindable), 'et pas celle de l\'autre réseau');

		$cDateEnrollment = new \Collection();

		foreach($review as $eDateEnrollment) {
			$cDateEnrollment[$eDateEnrollment['id']] = $eDateEnrollment;
		}

		$this->assertEquals([$review['réseau listé']['id']], DateEnrollmentLib::getReviewableAmong($cDateEnrollment)->getIds(), 'l\'invitation à l\'avis ne retient que la date du réseau listé');

		$this->assertEquals($mail, $this->getLastMail(), 'aucun e-mail enregistré');

	}

	/**
	 * L'API des formations déclare ses routes même quand les formations ne sont pas ouvertes à tous :
	 * c'est la structure de la clé qui décide (`Course_0_1betaApi::validateStructure()`, éprouvée
	 * de bout en bout par `TutorialApi.t.php`). Les routes sont lues à vide, puis rendues telles
	 * qu'elles étaient.
	 */
	public function testApi(): void {

		$property = new \ReflectionProperty(\Api::class, 'routes');
		$routes = $property->getValue();

		$this->simulateProduction();

		$property->setValue(NULL, []);

		try {

			foreach(['Chapter', 'Course', 'Date', 'DateEnrollment', 'Lesson'] as $module) {
				$class = __NAMESPACE__.'\\'.$module.'_0_1betaApi';
				new $class();
			}

			$declared = array_merge(...array_values(array_map(fn(array $routes) => array_column($routes, 'class'), $property->getValue())));

			foreach(['Chapter', 'Course', 'Date', 'DateEnrollment', 'Lesson'] as $module) {
				$this->assertTrue(in_array(__NAMESPACE__.'\\'.$module.'_0_1betaApi', $declared, TRUE), $module.' déclare ses routes');
			}

		} finally {
			$property->setValue(NULL, $routes);
		}

	}

	/**
	 * « Mes formations » s'ouvre dès qu'une structure est ouverte, et ne liste que ce qui se lit.
	 */
	public function testMine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->simulateProduction();

		$this->actAs($this->eUserAdmin);

		$data = $this->executeView('mes-formations', []);

		$this->assertTrue($data instanceof \stdClass, 'la page s\'ouvre');
		$closed = fn(Course $eCourse) => ($eCourse->acceptLearning() === FALSE);

		$this->assertEquals([], $data->cCourseRunning->find($closed)->getIds(), 'aucune formation à suivre d\'une structure fermée');
		$this->assertEquals([], $data->cCourseDone->find($closed)->getIds(), 'ni suivie');

	}

	/**
	 * « Mes formations » paraît au menu du compte d'un membre du réseau listé et d'un membre d'une
	 * ferme qui lui est rattachée, pas à celui d'un compte sans structure ni d'un membre du seul
	 * groupe fermé.
	 */
	public function testMenu(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->seed();

		$eUserAlone = $this->createUser('zztest.menu-seul@example.org');

		$eUserEducation = $this->createUser('zztest.menu-groupe@example.org');
		$this->join($eUserEducation, $this->getCommunity(self::COMMUNITY_EDUCATION));

		$this->simulateProduction();

		$isOpen = fn(\user\User $eUser) => CourseLib::isOpenByStructures(\structure\StructureLib::getByUser($eUser, index: ['type', 'id']));

		$this->assertTrue($isOpen($this->eUserAdmin), 'membre du réseau listé');
		$this->assertTrue($isOpen($this->eUserReader), 'membre d\'une ferme rattachée au réseau listé');
		$this->assertFalse($isOpen($eUserAlone), 'compte sans structure');
		$this->assertFalse($isOpen($eUserEducation), 'membre du seul groupe fermé');

		LearningSetting::$active = TRUE;

		$this->assertTrue($isOpen($eUserAlone), 'ouvert à tous, le menu paraît partout');

	}

	/**
	 * L'observateur de connexion cherche par adresse à chaque connexion du parc
	 * (`DateEnrollmentLib::attachByUser()`) : la requête lit l'index unique `(email, date)`, dont
	 * l'adresse est la première colonne, jamais la table entière.
	 */
	public function testEmailIndex(): void {

		$sql = new DateEnrollmentModel()
			->select(['id', 'date', 'status'])
			->whereEmail('zztest.index@example.org')
			->whereUser(NULL)
			->getSql();

		$rows = DateEnrollment::model()->pdo()->query('EXPLAIN '.$sql)->fetchAll(\PDO::FETCH_ASSOC);

		// Le générateur nomme les index par leur rang : celui qui commence par `email` se lit dans la base.
		$index = DateEnrollment::model()->pdo()->query('SHOW INDEX FROM '.DateEnrollment::model()->getDatabase().'.'.DateEnrollment::model()->getTable().' WHERE Column_name = \'email\' AND Seq_in_index = 1')->fetch(\PDO::FETCH_ASSOC)['Key_name'];

		// L'index que retient l'optimiseur dépend du volume de la table : sur une base presque vide, celle d'une
		// installation neuve, `(user, date)` lui vaut autant. Le contrat est que l'adresse ouvre un index.
		$this->assertEquals('ref', $rows[0]['type'], 'accès par index : '.json_encode($rows));
		$this->assertTrue(in_array($index, explode(',', (string)$rows[0]['possible_keys']), TRUE), 'l\'index (email, date) se propose : '.json_encode($rows));

	}

	/**
	 * Le paiement en ligne reste fermé tant que les formations ne sont pas ouvertes à tous, sur une
	 * formation en ligne comme sur une date. Le paiement en direct passe, et s'écrit hors du circuit
	 * du catalogue, que la production n'ouvre pas : aucune formation n'y change d'état.
	 */
	public function testOffer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$mail = $this->getLastMail();

		$this->actAs($this->eUserAdmin);

		$eCourseOnline = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONLINE);
		$eCourseOnsite = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$eDate = $this->createDate($eCourseOnsite, 10);

		$this->simulateProduction();

		// Le panneau du paiement d'une formation en ligne est fermé avec le catalogue public
		// (`Course::acceptUpdateOffer()`) : l'étape se juge sur le `build()` que ferait son POST.
		$this->assertEquals(\NotExpectedAction::class, $this->executeView('learning/course:updateOffer', ['id' => (string)$eCourseOnline['id']]), 'le panneau du paiement d\'une formation en ligne est fermé');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->executePage('learning/course:doUpdateOffer', ['id' => (string)$eCourseOnline['id'], 'offer' => Course::NETWORK]), 'et son POST refusé');

		$eCourseOnline = $this->getCourse($eCourseOnline['id']);

		foreach([Course::NETWORK => [], Course::TRAINEE => ['Course::offer.paid'], Course::NONE => []] as $offer => $expected) {

			$fw = new \FailWatch();
			$eCourseOnline->build(['offer'], ['offer' => $offer]);

			$this->assertEquals($expected, array_column($this->getFails($fw), 0), 'formation en ligne, paiement '.$offer);

		}

		// Le réseau est dans `STRUCTURE_BETA` : le paiement du stagiaire lui est ouvert
		// (`Date::acceptPaidOffer()`), et ne s'arrête qu'à sa connexion Stripe absente.
		$this->assertEquals([\FailAction::class, 'Date::offer.account'], $this->postDate($eDate, ['offer' => Date::TRAINEE]), 'date payée en ligne, refusée sans connexion Stripe');
		$this->assertEquals([\ReloadAction::class, NULL], $this->postDate($eDate, ['offer' => Date::NETWORK]), 'en direct, enregistrée');
		$this->assertEquals(Date::NONE, DateLib::getById($eDate['id'])['offer'], 'hors du circuit');
		$this->assertEquals([\ReloadAction::class, NULL], $this->postDate($eDate, ['offer' => Date::NONE]), 'posté hors du circuit, enregistrée aussi');

		$eCourseOnline['onlinePayment'] = TRUE;
		$eCourseOnline['onlinePaymentLinked'] = TRUE;

		$html = CourseUi::getOfferField(new \util\FormUi(), $eCourseOnline, $eCourseOnline);

		$this->assertTrue($this->isLocked($html, Course::TRAINEE), 'à l\'écran, le paiement en ligne est fermé');
		$this->assertFalse($this->isLocked($html, Course::NETWORK), 'pas le paiement en direct');

		$data = $this->executeView('learning/date:update', ['id' => (string)$eDate['id']]);
		$html = new DateUi()->update($data->e)->body;

		$this->assertTrue($this->isLocked($html, Date::TRAINEE), 'sur une date aussi');
		$this->assertFalse($this->isLocked($html, Date::NETWORK), 'où le paiement en direct reste ouvert');

		// Connexion Stripe faite, la date d'un réseau de `STRUCTURE_BETA` ouvre le paiement en ligne à
		// l'écran comme son étape `Date::offer.paid` l'accepte, quand sa formation le refuse encore.
		$data->e['course']['onlinePayment'] = TRUE;
		$data->e['priceCustom'] = TRUE;
		$data->e['price'] = 30.0;
		$html = new DateUi()->update($data->e)->body;

		$this->assertFalse($this->isLocked($html, Date::TRAINEE), 'compte relié et prix fixé, la date ouvre le paiement en ligne');
		$this->assertFalse(str_contains($html, s("Pas encore disponible.")), 'sans la raison de la formation');

		// Le catalogue fermé, le panneau de la date garde le choix du paiement : le réseau y choisit le
		// paiement en ligne avant lui.
		$this->assertTrue($data->e->hasOfferChoice(), 'le panneau de la date porte le choix du paiement');

		$this->assertEquals($mail, $this->getLastMail(), 'aucun e-mail enregistré');

	}

	private function isLocked(string $html, string $offer): bool {

		$this->assertEquals(1, preg_match('/<input[^>]*value="'.$offer.'"[^>]*>/', $html, $match), 'le panneau porte le paiement '.$offer);

		return str_contains($match[0] ?? '', 'disabled');

	}

	/**
	 * La liste de production ne se lit pas dans `STRUCTURE_BETA`, qui prend en dev sa branche de dev :
	 * elle se lit dans `STRUCTURE_BETA_PROD`. Chaque structure listée doit être un réseau ou un groupe
	 * de formation de la copie de production, seuls à écrire des formations (`Course::acceptWrite()`) :
	 * une ferme listée n'ouvrirait rien. Une structure créée après la dernière copie n'y est pas et ne
	 * se juge pas : le réseau demandé le 2026-09-29 était dans ce cas, et c'est l'équipe qui a dit que
	 * c'est un réseau. La copie publique vide les deux valeurs, et une liste vide n'ouvre alors les
	 * tutoriels à aucun réseau.
	 */
	public function testProductionList(): void {

		$structures = LearningSetting::STRUCTURE_BETA_PROD;

		if($structures === []) {
			$this->assertEquals(NULL, LearningSetting::STRUCTURE_TUTORIAL, 'sans liste de production, aucun réseau ne publie de tutoriels');
			return;
		}

		// Le réseau des tutoriels doit rejoindre la liste de production, sans quoi ses formations
		// resteraient fermées en production.
		$this->assertTrue(in_array(LearningSetting::STRUCTURE_TUTORIAL, $structures, TRUE), 'le réseau des tutoriels est dans la liste de production');

		foreach($structures as $structure) {

			$eStructure = \structure\StructureLib::getById($structure);

			if($eStructure->empty()) {
				continue;
			}

			$this->assertTrue($eStructure->isCommunity(), 'la structure '.$structure.' est un réseau ou un groupe de formation dans la copie de production');

		}

	}

	private function simulateProduction(): void {
		LearningSetting::$active = FALSE;
	}

	/**
	 * La confirmation reculée de deux jours, comme dans `DateEnrollmentRemind.t.php` : le rappel ne
	 * suit pas une confirmation de moins de 24 heures. Écrite hors du Lib, qui n'a pas de raison de
	 * dater une confirmation dans le passé.
	 */
	private function age(DateEnrollment $eDateEnrollment): DateEnrollment {

		DateEnrollment::model()
			->whereId($eDateEnrollment['id'])
			->update(['confirmedAt' => new \Sql('NOW() - INTERVAL 2 DAY')]);

		return $this->getLine($eDateEnrollment['id']);

	}

	private function getPublicPath(\structure\Structure $eStructure): string {
		return 'reseau/'.\structure\CommunityLib::getByStructure($eStructure)['fqn'];
	}

	/**
	 * Un réseau avec une adresse, autre que celui de la liste, monté dans la transaction du test : le
	 * premier réseau venu de la base ne garantissait ni d'exister, ni de rester hors de la liste.
	 */
	private function createNetworkOther(): \structure\Structure {

		$eStructure = new \structure\Structure([
			'name' => 'zzTest autre réseau',
			'type' => \structure\Structure::COMMUNITY,
			'communityType' => \structure\Structure::NETWORK,
			'legalEmail' => 'zztest.autre-reseau@example.org',
		]);

		// Hors de StructureLib::create(), dont le CREATE DATABASE validerait la transaction du test et
		// laisserait le réseau en base : build() n'aurait vérifié que le nom et l'adresse, posés ici en dur.
		\structure\Structure::model()->insert($eStructure);

		// Ses étapes que lisent les écrans du réseau : réglages, rôles et adresse.
		\structure\FeatureLib::createForStructure($eStructure);
		\structure\RoleLib::createForStructure($eStructure);
		\structure\CommunityLib::createForStructure($eStructure);

		return $this->getCommunity($eStructure['id']);

	}

}
?>
