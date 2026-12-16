<?php
namespace learning;

require_once __DIR__.'/LearningNetworkFixture.t.php';

/**
 * La roue d'une formation (lot menus-formation, retour du 29/09 sur la formation 4 du
 * réseau 6659 : « le terme est modifier non ? Et puis les menus sont différents »). Elle était
 * écrite trois fois, avec trois ordres, deux libellés pour le même geste et deux classes de bouton.
 * Elle n'a plus qu'une source, `CourseUi::getActions()`, et ce fichier le vérifie par le rendu : la
 * roue lue dans chaque tableau qui liste des formations (l'équipe, un réseau, un groupe) est
 * identique, octet pour octet, à celle de l'éditeur de la même formation. Une roue réécrite à la
 * main dans une liste divergera tôt ou tard, et c'est ici qu'elle échouera.
 *
 * Chaque écran est préparé par sa page (`executeView()`) puis rendu par l'UI, pour lire ce que la
 * page pose et non un élément monté à la main. Le catalogue de l'équipe fait exception : sa page
 * d'administration n'est pas publiée, il se prépare par `CourseLib::getTeamCatalog()`, qu'elle appelle.
 *
 * Lancement : dev/test package=learning file=CourseMenu
 */
class CourseMenuTest extends LearningNetworkFixtureTest {

	/**
	 * Formation de réseau publiée et annoncée : la dépublication est présente, et la roue du tableau
	 * du réseau est celle de l'éditeur. Le suivi n'y est plus : c'est l'onglet Stagiaires (décidé le
	 * 2026-12-11, `TrackTab`). L'annonce aux membres n'a pas d'entrée : elle se
	 * fait et se retire depuis l'onglet Diffusion (décidé le 2026-10-27), et la diffusion elle-même
	 * n'en a plus (décidé le 2026-11-26). La roue s'ouvre sur la fiche, et les panneaux qui modifient
	 * la formation n'y sont plus (décidé le 2026-12-10, `testDoors()`).
	 */
	public function testNetwork(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed();
		$this->assertEquals([], $this->shareNetwork($eCourse), 'l\'annonce aux membres');

		$edition = $this->getEditionMenu($eCourse);

		$this->assertEquals([FALSE, FALSE, FALSE, TRUE], $this->getConditionalItems($edition, $eCourse), 'la dépublication, sans entrée pour le suivi, la diffusion ni l\'annonce : '.$edition);

		$this->assertEquals($edition, $this->getListMenu($this->eStructureNetwork, $eCourse), 'le tableau du réseau porte la roue de l\'éditeur');

	}

	/**
	 * Les trois panneaux qui modifient la formation ont quitté la roue (décidé le 2026-12-10), et
	 * chacun garde une porte sur la page de la formation : la présentation et la fiche technique par
	 * le « Modifier » de leur bloc, dans l'onglet Fiche technique. « Paramétrer la formation », qui
	 * réunissait les réglages d'inscription, est retiré : chacun se règle par le panneau de sa
	 * section, dans l'onglet où la formation règle ses inscriptions
	 * (`CourseUi::getEditionEnrollmentTab()`), l'Organisation d'une formation à dates, la Fiche
	 * technique d'une formation en ligne. Une formation de groupe garde la présentation.
	 */
	public function testDoors(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourseDated = $this->seed(Course::ONSITE);
		$eCourseOnline = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONLINE);
		$eCourseEducation = $this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), Course::DRAFT, Course::PRIVATE);

		foreach(['à dates' => $eCourseDated, 'en ligne' => $eCourseOnline, 'de groupe' => $eCourseEducation] as $case => $eCourse) {

			$menu = $this->getEditionMenu($eCourse);

			foreach(['updateSettings', 'updateParameters', 'updateDetails'] as $panel) {
				$this->assertFalse(str_contains($menu, 'course:'.$panel.'?'), 'formation '.$case.' : la roue ne porte plus '.$panel.' : '.$menu);
			}

			$details = $this->renderTab($eCourse, 'details');

			$this->assertEquals(1, substr_count($details, 'href="/learning/course:updateSettings?id='.$eCourse['id'].'"'), 'formation '.$case.' : la présentation s\'ouvre depuis la Fiche technique');
			$this->assertEquals(1, substr_count($details, 'href="/learning/course:updateDetails?id='.$eCourse['id'].'"'), 'formation '.$case.' : la fiche technique s\'ouvre depuis son onglet');

		}

		// Les réglages que portait « Paramétrer la formation », chacun par le panneau de sa section.
		$doors = [
			'à dates' => [$eCourseDated, ['course:updateExternal', 'course:updatePrice', 'course:updateCourseOnline', 'enrollmentQuestion:create']],
			'en ligne' => [$eCourseOnline, ['course:updatePrice', 'enrollmentQuestion:create']],
		];

		foreach($doors as $case => [$eCourse, $paths]) {

			$tab = $this->renderTab($eCourse, CourseUi::getEditionEnrollmentTab($eCourse));

			foreach($paths as $path) {
				$this->assertEquals(1, preg_match('#href="/learning/'.preg_quote($path, '#').'\?[^"]*\b(id|course)='.$eCourse['id'].'"#', $tab), 'formation '.$case.' : '.$path.' s\'ouvre depuis l\'onglet '.CourseUi::getEditionEnrollmentTab($eCourse));
			}

		}

	}

	/** Le panneau d'un onglet de l'éditeur, tel que sa page le prépare. */
	private function renderTab(Course $eCourse, string $tab): string {

		$data = $this->executeView('formation/'.$eCourse['id'].'/edition', ['tab' => $tab]);

		if(is_string($data)) {
			throw new \Exception('l\'onglet '.$tab.' de la formation '.$eCourse['id'].' a levé '.$data);
		}

		return new CourseUi()->getEdition($data->eCourse, $data->cChapter, $data->cDate, $data->cStaff, $data->tab, $data->withDiffusion);

	}

	/**
	 * Formation de groupe en brouillon, ouverte à personne : ni catalogue, ni suivi, ni dépublication.
	 * Sa ligne mène à la fiche par le visuel et par la roue.
	 */
	public function testEducation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCommunity = $this->getCommunity(self::COMMUNITY_EDUCATION);
		$eCourse = $this->createCourse($eCommunity, Course::DRAFT, Course::PRIVATE);

		$edition = $this->getEditionMenu($eCourse);

		$this->assertEquals([FALSE, FALSE, FALSE, FALSE], $this->getConditionalItems($edition, $eCourse), 'ni catalogue, ni suivi, ni ouverture, ni dépublication : '.$edition);

		$this->assertEquals($edition, $this->getListMenu($eCommunity, $eCourse), 'la liste du groupe porte la roue de l\'éditeur');

		$row = $this->getListRow($eCommunity, $eCourse);
		$this->assertEquals(2, substr_count($row, 'href="'.CourseUi::url($eCourse).'"'), 'la fiche, par le visuel et par la roue : '.$row);
		$this->assertTrue(CourseUi::getCoverPlay($eCourse) !== '', 'le visuel de la ligne se rend');

		$fiche = $this->executeView('formation/'.$eCourse['id'], []);
		$this->assertTrue($fiche instanceof \stdClass, 'le bouton mène à une fiche qui s\'ouvre, brouillon compris : '.(is_string($fiche) ? $fiche : ''));

	}

	/**
	 * Formation de l'équipe Ouvretaferme, dans son catalogue d'administration.
	 */
	public function testTeam(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse(new \structure\Structure(), Course::PUBLISHED, Course::ACCEPTED);

		$edition = $this->getEditionMenu($eCourse);

		$this->assertEquals([FALSE, FALSE, FALSE, TRUE], $this->getConditionalItems($edition, $eCourse), 'la dépublication seule : '.$edition);

		// Le catalogue de l'administration, privée, préparé par le Lib que sa page appelle
		$list = new CourseUi()->getTeamList(...CourseLib::getTeamCatalog(ThemeLib::getAll()));

		$this->assertEquals($edition, $this->findMenu($this->findRow($list, $eCourse), $eCourse), 'le catalogue de l\'équipe porte la roue de l\'éditeur');

		// Le visuel mène à la fiche, publiée comme en brouillon : l'équipe relit ce qu'elle écrit.
		$eCourseDraft = $this->createCourse(new \structure\Structure(), Course::DRAFT, Course::PRIVATE);

		$list = new CourseUi()->getTeamList(...CourseLib::getTeamCatalog(ThemeLib::getAll()));

		foreach(['publiée' => $eCourse, 'en brouillon' => $eCourseDraft] as $case => $eCourseListed) {

			$row = $this->findRow($list, $eCourseListed);

			$this->assertTrue(str_contains($row, 'href="'.CourseUi::url($eCourseListed).'"'), 'formation de l\'équipe '.$case.' : la ligne mène à la fiche : '.$row);

			$fiche = $this->executeView('formation/'.$eCourseListed['id'], []);
			$this->assertTrue($fiche instanceof \stdClass, 'formation de l\'équipe '.$case.' : la fiche s\'ouvre : '.(is_string($fiche) ? $fiche : ''));

		}

	}

	/**
	 * Les panneaux de la formation et de la leçon se préparent, la roue de la leçon ouvre son panneau
	 * sans menu, et le module se modifie, nom et résumé.
	 */
	public function testWording(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), Course::DRAFT, Course::PRIVATE);
		$eLesson = $this->createLesson($this->createChapter($eCourse, 'zzTest module du menu'), 'zzTest leçon du menu', 10);

		$data = $this->executeView('learning/course:updateSettings', ['id' => $eCourse['id']]);
		$this->assertTrue($data instanceof \stdClass, 'le panneau de la formation se prépare : '.(is_string($data) ? $data : ''));

		$data = $this->executeView('learning/lesson:updateSettings', ['id' => $eLesson['id']]);
		$this->assertTrue($data instanceof \stdClass, 'le panneau de la leçon se prépare : '.(is_string($data) ? $data : ''));

		$this->assertTrue(str_contains(new LessonUi()->getEditionActions($eLesson), 'href="/learning/lesson:updateSettings?id='.$eLesson['id'].'"'), 'la roue de la leçon ouvre son panneau');

		$this->assertEquals(s("Le module a bien été modifié."), AlertUi::getSuccess('Chapter::updated'), 'le module se modifie, nom et résumé, il ne se renomme plus seulement');

	}

	/**
	 * Une ligne de leçon, dans le programme de l'éditeur, n'a plus de roue : son nom et son chevron
	 * mènent à l'éditeur de la leçon, dont le panneau porte la modification et la suppression.
	 */
	public function testLessonRow(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), Course::DRAFT, Course::PRIVATE);
		$eLesson = $this->createLesson($this->createChapter($eCourse, 'zzTest module de la roue'), 'zzTest leçon de la roue', 10);

		$data = $this->executeView('formation/'.$eCourse['id'].'/edition', []);
		$this->assertTrue($data instanceof \stdClass, 'l\'éditeur de la formation s\'ouvre : '.(is_string($data) ? $data : ''));

		$edition = new CourseUi()->getEdition($data->eCourse, $data->cChapter, $data->cDate);

		$this->assertFalse(str_contains($edition, 'lesson:updateSettings'), 'la ligne n\'ouvre plus le panneau de la leçon');
		$this->assertTrue(str_contains($edition, 'href="'.LessonUi::urlEdition($eLesson).'"'), 'la ligne mène à l\'éditeur de la leçon');

	}

	/** La roue de l'éditeur, seule, sans « Publier » ni « Partager » posés devant elle. */
	private function getEditionMenu(Course $eCourse): string {

		$data = $this->executeView('formation/'.$eCourse['id'].'/edition', []);

		if(is_string($data)) {
			throw new \Exception('l\'éditeur de la formation '.$eCourse['id'].' a levé '.$data);
		}

		return $this->findMenu(new CourseUi()->getEditionHead($data->eCourse), $eCourse);

	}

	private function getListMenu(\structure\Structure $eCommunity, Course $eCourse): string {
		return $this->findMenu($this->getListRow($eCommunity, $eCourse), $eCourse);
	}

	private function getListRow(\structure\Structure $eCommunity, Course $eCourse): string {

		$data = $this->executeView('groupe/'.$eCommunity['id'].'/formations', []);

		if(is_string($data)) {
			throw new \Exception('la liste des formations du groupe '.$eCommunity['id'].' a levé '.$data);
		}

		$list = new CourseUi()->getCommunityList($data->eStructure, $data->cCourse, $data->types, $data->type, $data->withRequested, $data->states, $data->state);

		return $this->findRow($list, $eCourse);

	}

	/** La ligne de la formation dans le tableau, repérée par le lien de son nom vers l'éditeur. */
	private function findRow(string $html, Course $eCourse): string {

		// Un rang porte aussi les classes de ce qu'il fait (util-table-row-open) : il se découpe par sa classe.
		foreach(preg_split('/<div class="util-table-row(?: [^"]*)?">/', $html) as $row) {

			if(preg_match('/href="'.preg_quote(CourseUi::urlEdition($eCourse), '/').'"(?: class="[^"]*")?><b>/', $row) === 1) {
				return $row;
			}

		}

		throw new \Exception('la formation '.$eCourse['id'].' n\'est pas dans la liste');

	}

	/**
	 * La roue de la formation dans un fragment : du bouton, quels que soient sa classe et l'ordre de
	 * ses attributs, jusqu'à la fin de sa liste, que ferme toujours « Supprimer ». Rien n'est
	 * normalisé, pour qu'une classe, un libellé ou un attribut qui diverge fasse échouer la
	 * comparaison.
	 */
	private function findMenu(string $html, Course $eCourse): string {

		$pattern = '/<button [^>]*class="[^"]*dropdown-toggle"[^>]*>'.preg_quote(\Asset::icon('gear-fill'), '/').'<\/button><div class="dropdown-list"><div class="dropdown-title">'.preg_quote(encode($eCourse['name']), '/').'<\/div>.*?href="\/learning\/course:delete\?id='.$eCourse['id'].'"[^>]*>[^<]*<\/a><\/div>/s';

		if(preg_match($pattern, $html, $match) !== 1) {
			throw new \Exception('aucune roue de la formation '.$eCourse['id'].' dans '.$html);
		}

		return $match[0];

	}

	/**
	 * Les entrées que la roue a portées ou porte sous condition, présentes ou non : le catalogue, le
	 * suivi des stagiaires, l'ouverture d'un réseau déjà ouvert et la dépublication.
	 *
	 * @return bool[]
	 */
	private function getConditionalItems(string $menu, Course $eCourse): array {

		return [
			str_contains($menu, 'href="'.CatalogUi::urlCourse($eCourse).'"'),
			str_contains($menu, 'href="'.ProgressUi::urlTrack($eCourse).'"'),
			str_contains($menu, 'href="/learning/course:share?id='.$eCourse['id'].'"'),
			str_contains($menu, 'href="/learning/course:unpublish?id='.$eCourse['id'].'"'),
		];

	}

}
?>
