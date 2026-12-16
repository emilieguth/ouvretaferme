<?php
namespace learning;

require_once __DIR__.'/LearningNetworkFixture.t.php';

/**
 * Le circuit du catalogue public d'une formation de réseau (lot L14), côté réseau : le réseau demande,
 * retire sa demande ou sa formation, et redemande après un refus ; les écrans de la liste, de l'onglet
 * Diffusion et du catalogue suivent l'état de la formation.
 *
 * Chaque geste est joué par sa route (`executePage()`), pour que le droit (`canUpdate`) et l'état
 * (`acceptCatalog*`) soient ceux du produit. Les décisions de l'équipe de Ouvretaferme (accepter,
 * refuser, retirer avec un motif) passent par son administration, que la copie publique n'emporte
 * pas : elles sont éprouvées à part, hors de cette copie.
 *
 * Lancement : dev/test package=learning file=CatalogCircuit
 */
class CatalogCircuitTest extends LearningNetworkFixtureTest {

	/**
	 * Demander puis retirer la demande, par l'équipe du réseau ; la demande est refusée sur un
	 * brouillon, avec son message, et sur une formation déjà proposée.
	 */
	public function testRequest(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourseDraft = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE);
		$this->assertEquals([\FailAction::class, 'Course::catalog.published'], $this->executePage('learning/course:doCatalogRequest', ['id' => $eCourseDraft['id']]), 'un brouillon ne se propose pas');
		$this->assertEquals(Course::PRIVATE, $this->getCourse($eCourseDraft['id'])['catalog'], 'le brouillon reste privé');

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doCatalogRequest', ['id' => $eCourse['id']]), 'la demande part');

		$eCourse = $this->getCourse($eCourse['id']);
		$this->assertEquals(Course::PROPOSED, $eCourse['catalog'], 'la formation est proposée');
		$this->assertTrue($eCourse['catalogAt'] !== NULL, 'la date de la demande est posée');
		$this->assertEquals(NULL, $eCourse['catalogReason'], 'aucun motif');

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->executePage('learning/course:doCatalogRequest', ['id' => $eCourse['id']]), 'une demande en cours ne se redemande pas');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doCatalogWithdraw', ['id' => $eCourse['id']]), 'la demande se retire');
		$this->assertEquals(Course::PRIVATE, $this->getCourse($eCourse['id'])['catalog'], 'la formation redevient privée');

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->executePage('learning/course:doCatalogWithdraw', ['id' => $eCourse['id']]), 'une formation privée n\'a rien à retirer');

	}

	/**
	 * Le circuit est réservé aux formations de réseau : ni un groupe de formation, ni l'équipe de
	 * Ouvretaferme, dont les formations sont au catalogue d'office.
	 */
	public function testNetworkOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourseEducation = $this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), Course::PUBLISHED, Course::PRIVATE);
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->executePage('learning/course:doCatalogRequest', ['id' => $eCourseEducation['id']]), 'un groupe de formation ne demande pas le catalogue');
		$this->assertEquals(\NotExpectedAction::class, $this->executeView('formation/'.$eCourseEducation['id'].'/catalogue', []), 'ni n\'a d\'onglet Diffusion à rejoindre');

		$eCourseTeam = $this->createCourse(new \structure\Structure(), Course::PUBLISHED, Course::ACCEPTED);
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->executePage('learning/course:doCatalogWithdraw', ['id' => $eCourseTeam['id']]), 'une formation de l\'équipe ne sort pas du catalogue par le circuit');

	}

	/**
	 * La roue d'une ligne de la liste mène à l'onglet Diffusion, sur une formation de réseau seulement.
	 */
	public function testListActions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE);
		$this->assertTrue(str_contains($this->getList($eCourse), 'href="'.CatalogUi::urlCourse($eCourse).'"'), 'la roue de la ligne d\'une formation de réseau mène au catalogue public');

		$eCourseEducation = $this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), Course::PUBLISHED, Course::PRIVATE);
		$list = $this->getList($eCourseEducation);

		$this->assertTrue(str_contains($list, '/formation/'.$eCourseEducation['id'].'/edition'), 'la liste du groupe de formation porte bien sa ligne');
		$this->assertFalse(str_contains($list, CatalogUi::urlCourse($eCourseEducation)), 'mais pas d\'entrée Catalogue public');

	}

	/**
	 * La diffusion est un onglet de l'éditeur d'une formation de réseau en ligne (retour
	 * du 03/10, point 5) et une section de l'organisation d'une formation à dates (05/11), sur chaque
	 * type qu'on crée, une formation mixte ne se créant pas ainsi mais par ses séances, et l'ancienne
	 * adresse y mène. Une formation de groupe n'a pas de diffusion.
	 */
	public function testDiffusionTab(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		foreach([Course::ONSITE, Course::REMOTE, Course::ONLINE] as $type) {

			$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: $type);
			$edition = $this->renderEdition($eCourse);

			$this->assertEquals($type === Course::ONLINE, str_contains($edition, '?tab=diffusion"'), $type.', l\'onglet de la diffusion en ligne seulement');
			$this->assertEquals($type !== Course::ONLINE, str_contains($edition, '?tab=organisation"'), $type.', l\'organisation à dates seulement');

			$this->assertEquals(\PermanentRedirectAction::class, $this->executeView('formation/'.$eCourse['id'].'/catalogue', []), $type.', l\'ancienne adresse redirige');

		}

		$eCourseEducation = $this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), Course::PUBLISHED, Course::PRIVATE);

		$this->assertFalse(str_contains($this->renderEdition($eCourseEducation), '?tab=diffusion"'), 'une formation de groupe n\'a pas de diffusion');

		// La carte de l'aperçu, lue comme un visiteur : en paiement direct dans le circuit du catalogue,
		// elle dit déjà comment payer. Le paiement est posé sur l'élément lu, sans passer par le circuit,
		// qui n'est pas le sujet de la carte.
		$eCourseCard = $this->executeView('formation/'.$eCourse['id'].'/edition', ['tab' => 'diffusion'])->eCourse;

		$this->assertEquals('', CourseUi::getCardAccess($eCourseCard), 'hors du circuit, aucune ligne d\'accès');

		$eCourseCard['offer'] = Course::NETWORK;

		$this->assertTrue(CourseUi::getCardAccess($eCourseCard) !== '', 'dans le circuit, la ligne d\'accès dit comment payer');

		// Une formation à des dates dit sur sa carte sa prochaine date (planche carte-hierarchie,
		// piste B). La date passe par build(), dans dix jours pour être acceptée.
		$eCourseDated = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$this->createLesson($this->createChapter($eCourseDated, 'zzTest module de la carte datée'), 'zzTest leçon de la carte datée', 15);

		$eDate = new Date(['course' => $eCourseDated]);

		$fw = new \FailWatch();

		$eDate->build(DateLib::getPropertiesCreate(), [
			'sequences' => ['0'],
			'startAt' => ['0' => ['date' => $this->day(10), 'time' => '09:00']],
			'endAt' => ['0' => ['time' => '17:00']],
			'mode' => ['0' => $eCourseDated->getDefaultSequence()['mode']],
			'place' => ['0' => 'Salle des fêtes, Crest'],
			'seats' => '',
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('date refusée : '.json_encode($fw->get())));

		DateLib::create($eDate);

		$dataDated = $this->executeView('formation/'.$eCourseDated['id'].'/edition', ['tab' => 'diffusion']);
		$eCourseDatedCard = $dataDated->eCourse;

		$this->assertEquals('organisation', $dataDated->tab, 'l\'ancien onglet de la diffusion mène à l\'organisation');

		$this->assertEquals($this->day(10).' 09:00:00', $eCourseDatedCard['dateNext'], 'la prochaine date en tête de carte');

	}

	private function renderEdition(Course $eCourse): string {

		$data = $this->executeView('formation/'.$eCourse['id'].'/edition', []);

		if(is_string($data)) {
			throw new \Exception('l\'éditeur de la formation '.$eCourse['id'].' a levé '.$data);
		}

		return new CourseUi()->getEdition($data->eCourse, $data->cChapter, $data->cDate, $data->cStaff, $data->tab, $data->withDiffusion);

	}

	/**
	 * Le catalogue public ne change pas : il montre les formations retenues et publiées, et elles
	 * seules. Une formation de réseau retenue s'y lit comme une formation de l'équipe.
	 */
	public function testCatalog(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$cCourse = [];

		foreach([Course::PROPOSED, Course::REFUSED, Course::ACCEPTED] as $catalog) {
			$cCourse[$catalog] = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, $catalog);
		}

		$eCourseDraft = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::ACCEPTED);

		$catalog = CourseLib::getCatalog()->getIds();

		$this->assertFalse(in_array($cCourse[Course::PROPOSED]['id'], $catalog), 'une demande n\'y est pas');
		$this->assertFalse(in_array($cCourse[Course::REFUSED]['id'], $catalog), 'un refus n\'y est pas');
		$this->assertTrue(in_array($cCourse[Course::ACCEPTED]['id'], $catalog), 'une formation retenue y est');
		$this->assertFalse(in_array($eCourseDraft['id'], $catalog), 'retenue mais dépubliée, elle n\'y paraît pas');

		$this->actAs($this->eUserReader);

		$this->assertTrue($this->getCourse($cCourse[Course::ACCEPTED]['id'])->assertRead(), 'un compte hors du réseau lit la formation retenue');
		$this->assertFalse($this->getCourse($cCourse[Course::PROPOSED]['id'])->assertRead(), 'pas une demande');
		$this->assertFalse($this->getCourse($cCourse[Course::REFUSED]['id'])->assertRead(), 'ni un refus');

		$data = $this->executeView('formations', []);
		$this->assertTrue(new CatalogUi()->getFormations($data->cCourseFeatured, $data->cThemeCatalog, $data->courses, $data->isLogged) !== '', 'le catalogue se rend');

		$this->actAs(new \user\User());
		$this->assertFalse($this->getCourse($cCourse[Course::ACCEPTED]['id'])->canReadLessons(), 'le catalogue n\'ouvre pas les leçons sans compte');

	}

	/**
	 * Les trois sections de « Mes formations » : « À suivre », la section du réseau et « Suivies en
	 * entier ». Le compte, membre du réseau, s'en voit proposer une formation, s'inscrit à deux
	 * autres, retenues au catalogue pour qu'il puisse les lire, et lit l'unique leçon de la seconde.
	 */
	public function testMineGrids(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourseShared = $this->seed();
		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');
		$this->assertEquals([], $this->shareNetwork($eCourseShared), 'formation ouverte aux membres du réseau');

		$eCourseRunning = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::ACCEPTED);
		$this->createLesson($this->createChapter($eCourseRunning, 'zzTest grilles · à suivre'), 'zzTest leçon à lire', 10);

		$eCourseDone = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::ACCEPTED);
		$eLessonDone = $this->createLesson($this->createChapter($eCourseDone, 'zzTest grilles · suivie'), 'zzTest leçon lue', 10);

		$this->actAs($this->eUserReader);

		EnrollmentLib::create(new Enrollment(['user' => $this->eUserReader, 'course' => $eCourseRunning, 'structure' => $this->eStructureFarm]));

		$eEnrollmentDone = new Enrollment(['user' => $this->eUserReader, 'course' => $eCourseDone, 'structure' => $this->eStructureFarm]);
		EnrollmentLib::create($eEnrollmentDone);
		ProgressLib::done($eEnrollmentDone, $eLessonDone);

		$data = $this->executeView('mes-formations', []);

		$this->assertTrue($data->cCourseRunning->offsetExists($eCourseRunning['id']), '« À suivre » porte la formation commencée');
		$this->assertTrue($data->ccCourseProposed->offsetExists($this->eStructureNetwork['id']), 'la section du réseau porte la formation proposée');
		$this->assertTrue($data->cCourseDone->offsetExists($eCourseDone['id']), '« Suivies en entier » porte la formation lue');

	}

	/**
	 * Réglages ne perd rien (porte L14, question 1) : une formation de groupe, qui n'a pas de page
	 * Catalogue public, y garde sa thématique et son niveau. Le niveau posté s'enregistre ; la roue
	 * n'offre pas la page.
	 */
	public function testSettingsEducation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), Course::DRAFT, Course::PRIVATE);

		$data = $this->executeView('learning/course:updateSettings', ['id' => $eCourse['id']]);
		$settings = new CourseUi()->updateSettings($data->e)->body;

		$this->assertTrue(str_contains($settings, 'data-wrapper="theme"'), 'la thématique reste');
		$this->assertTrue(str_contains($settings, 'data-wrapper="level"'), 'le niveau reste');

		$eLevelOther = LevelLib::getAll()->find(fn(Level $eLevel) => $eLevel['id'] !== $this->eLevel['id'])->first();

		$input = [
			'id' => (string)$eCourse['id'],
			'name' => $eCourse['name'],
			'summary' => 'Une formation du décor de test.',
			'theme' => (string)$this->eTheme['id'],
			'level' => (string)$eLevelOther['id'],
			'type' => $eCourse['type'],
		];

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdateSettings', $input), 'les réglages s\'enregistrent');
		$this->assertEquals($eLevelOther['id'], $this->getCourse($eCourse['id'])['level']['id'], 'le niveau posté est enregistré');

		$this->assertFalse(str_contains($this->getEditionHead($eCourse), CatalogUi::urlCourse($eCourse)), 'la roue d\'un groupe n\'offre pas la page');

	}

	/**
	 * La liste de l'administration lit l'index `(catalog, status)`, jamais la table entière. La
	 * requête citée est celle de `CourseLib::getByCatalog()`, recopiée ici pour l'`EXPLAIN`.
	 */
	public function testExplain(): void {

		$sql = new CourseModel()
			->select(['id'])
			->whereCatalog(Course::PROPOSED)
			->whereCommunity('!=', NULL)
			->getSql();

		$rows = Course::model()->pdo()->query('EXPLAIN '.$sql)->fetchAll(\PDO::FETCH_ASSOC);

		// Le générateur nomme les index par leur rang : celui de `(catalog, status)` se lit dans la base.
		$index = Course::model()->pdo()->query('SHOW INDEX FROM '.Course::model()->getDatabase().'.'.Course::model()->getTable().' WHERE Column_name = \'catalog\' AND Seq_in_index = 1')->fetch(\PDO::FETCH_ASSOC)['Key_name'];

		$this->assertEquals('ref', $rows[0]['type'], 'accès par index : '.json_encode($rows));
		$this->assertEquals($index, $rows[0]['key'], 'l\'index (catalog, status) : '.json_encode($rows));

	}

	private function getList(Course $eCourse): string {

		$data = $this->executeView('groupe/'.$eCourse['community']['id'].'/formations', []);

		if(is_string($data)) {
			throw new \Exception('la liste des formations du groupe '.$eCourse['community']['id'].' a levé '.$data);
		}

		return new CourseUi()->getCommunityList($data->eStructure, $data->cCourse, $data->types, $data->type, $data->withRequested, $data->states, $data->state);

	}

	/** La formation telle que la liste des formations de son réseau la prépare. */

	private function getEditionHead(Course $eCourse): string {

		$data = $this->executeView('formation/'.$eCourse['id'].'/edition', []);

		if(is_string($data)) {
			throw new \Exception('l\'éditeur de la formation '.$eCourse['id'].' a levé '.$data);
		}

		return new CourseUi()->getEditionHead($data->eCourse);

	}

}
?>
