<?php
namespace learning;

/**
 * Le tableau des formations d'un réseau (lot L10f) et les gestes de l'onglet, montés à droite de
 * son titre. Les formations et leur réseau sont construits en mémoire : aucune lecture ni écriture
 * en base.
 */
class CourseNetworkTableTest extends \Test {

	/**
	 * Les leçons et les lecteurs ne concernent qu'une formation en ligne : dans un réseau qui en a
	 * une, leurs deux colonnes restent ; dans un réseau qui n'a que des formations à dates, elles
	 * disparaissent, en tête comme en ligne.
	 */
	public function testLessonsAndReadersOnline(): void {

		$eStructureNetwork = $this->getNetworkInMemory();

		$eCourse = $this->getCourseInMemory($eStructureNetwork, Course::ONSITE, dateNext: '2026-10-02 09:00:00', dates: 1);

		$html = $this->getTable($eStructureNetwork, $eCourse, types: [Course::ONSITE => 1, Course::REMOTE => 0, Course::MIXED => 0, Course::ONLINE => 1]);
		$htmlDated = $this->getTable($eStructureNetwork, $eCourse);

		$this->assertEquals(count($this->getCellClasses($htmlDated, 'util-table-head')) + 2, count($this->getCellClasses($html, 'util-table-head')), 'un réseau qui a une formation en ligne garde les deux colonnes en tête');
		$this->assertEquals(count($this->getCellClasses($htmlDated, 'util-table-row')) + 2, count($this->getCellClasses($html, 'util-table-row')), 'et en ligne');

	}

	/**
	 * La prochaine date ne concerne qu'une formation à dates : dans un réseau qui n'a que des
	 * formations en ligne, sa colonne disparaît, en tête comme en ligne. Le compte se lit sur toute la
	 * liste, avant le filtre du type : une formation en ligne d'un réseau qui en a à dates la garde.
	 */
	public function testNextDateDated(): void {

		$eStructureNetwork = $this->getNetworkInMemory();

		$eCourse = $this->getCourseInMemory($eStructureNetwork, Course::ONLINE);

		$htmlOnline = $this->getTable($eStructureNetwork, $eCourse);
		$htmlMixed = $this->getTable($eStructureNetwork, $eCourse, types: [Course::ONSITE => 1, Course::REMOTE => 0, Course::MIXED => 0, Course::ONLINE => 1]);

		$this->assertEquals(count($this->getCellClasses($htmlMixed, 'util-table-head')) - 1, count($this->getCellClasses($htmlOnline, 'util-table-head')), 'un réseau tout en ligne perd la colonne en tête');
		$this->assertEquals(count($this->getCellClasses($htmlMixed, 'util-table-row')) - 1, count($this->getCellClasses($htmlOnline, 'util-table-row')), 'et en ligne');

	}

	/**
	 * Sans « À confirmer », la colonne disparaît en tête comme en ligne.
	 */
	public function testWithoutRequested(): void {

		$eStructureNetwork = $this->getNetworkInMemory();

		$eCourse = $this->getCourseInMemory($eStructureNetwork, Course::ONSITE, dateNext: '2026-10-02 09:00:00', dates: 1);

		$html = $this->getTable($eStructureNetwork, $eCourse);
		$htmlWithout = $this->getTable($eStructureNetwork, $eCourse, withRequested: FALSE);

		$this->assertEquals(count($this->getCellClasses($html, 'util-table-head')) - 1, count($this->getCellClasses($htmlWithout, 'util-table-head')), 'la tête, sans la colonne');
		$this->assertEquals(count($this->getCellClasses($html, 'util-table-row')) - 1, count($this->getCellClasses($htmlWithout, 'util-table-row')), 'la ligne, sans la colonne');

	}

	/**
	 * La colonne se décide sur les deux réglages du réseau, à une date et en ligne, et sur les demandes
	 * de la liste : un réglage ne vaut que pour les inscriptions suivantes, et un réseau passé sans confirmation garde les
	 * demandes déjà envoyées.
	 */
	public function testHasRequested(): void {

		$eStructureConfirm = $this->getNetworkInMemory(confirm: TRUE);
		$eStructureDirect = $this->getNetworkInMemory(confirm: FALSE);

		$cCourseNone = new \Collection([
			$this->getCourseInMemory($eStructureDirect, Course::ONSITE, requested: 0),
			$this->getCourseInMemory($eStructureDirect, Course::ONLINE),
		]);

		$cCourseOne = new \Collection([
			$this->getCourseInMemory($eStructureDirect, Course::ONSITE, requested: 0),
			$this->getCourseInMemory($eStructureDirect, Course::REMOTE, requested: 1),
		]);

		$this->assertFalse(DateEnrollmentLib::hasRequested($eStructureDirect, $cCourseNone), 'sans confirmation ni demande, la colonne est masquée');
		$this->assertTrue(DateEnrollmentLib::hasRequested($eStructureDirect, $cCourseOne), 'sans confirmation, une demande encore en attente la garde');
		$this->assertTrue(DateEnrollmentLib::hasRequested($eStructureConfirm, $cCourseNone), 'un réseau qui confirme la garde, même sans demande');
		$this->assertFalse(DateEnrollmentLib::hasRequested($eStructureDirect, new \Collection()), 'une liste vide, sans confirmation');

		$cCourseOnline = new \Collection([
			$this->getCourseInMemory($eStructureDirect, Course::ONSITE, requested: 0),
			$this->getCourseInMemory($eStructureDirect, Course::ONLINE, requested: 1),
		]);

		$this->assertTrue(DateEnrollmentLib::hasRequested($eStructureDirect, $cCourseOnline), 'sans confirmation, une demande en ligne encore en attente la garde');

		foreach([\structure\Community::FUNDING, \structure\Community::ALWAYS] as $onlineConfirm) {
			$this->assertTrue(DateEnrollmentLib::hasRequested($this->getNetworkInMemory(confirm: FALSE, onlineConfirm: $onlineConfirm), $cCourseNone), $onlineConfirm.' : un réseau qui confirme en ligne la garde, même sans demande ni confirmation des dates');
		}

	}

	/**
	 * Les gestes de la bande, pour les deux types de groupe : la création, et « Encadrants »
	 * pour toute l'équipe ; seul qui gère le réseau y a aussi les inscriptions (`CommunityFeature.t.php`).
	 */
	public function testActions(): void {

		$eStructureNetwork = $this->getNetworkInMemory();

		$html = CourseUi::getCommunityTitle($eStructureNetwork, 0);

		$this->assertTrue(str_contains($html, 'href="/learning/course:create?community='.$eStructureNetwork['id'].'"'), 'la création, le type se choisissant dans le parcours');
		$this->assertTrue(str_contains($html, 'href="/groupe/'.$eStructureNetwork['id'].'/formations/encadrants"'), 'qui ne gère pas le réseau y trouve « Encadrants » : '.$html);
		$this->assertFalse(str_contains($html, 'updateEnrollment'), 'les inscriptions réservées à qui gère le réseau');

		$eStructureEducation = new \structure\Structure([
			'id' => 2,
			'type' => \structure\Structure::COMMUNITY,
			'communityType' => \structure\Structure::EDUCATION,
		]);
		// Les formations allumées, que la structure qui porte cet id en base n'a peut-être pas
		$eStructureEducation->conf(\structure\Feature::class)['hasCommunityLearning'] = TRUE;

		$html = CourseUi::getCommunityTitle($eStructureEducation, 0);

		$this->assertTrue(str_contains($html, 'href="/learning/course:create?community=2"'), 'un groupe de formation a sa création');
		$this->assertTrue(str_contains($html, 'href="/groupe/2/formations/encadrants"'), 'et ses encadrants');

	}

	/**
	 * L'administration vide mène à la création. L'onglet vide d'un groupe n'a plus d'écran vide : il
	 * est le parcours de création (`CourseStart.t.php`).
	 */
	public function testEmpty(): void {

		$html = new CourseUi()->getTeamList(new \Collection(), new \Collection());

		$this->assertTrue(str_contains($html, 'href="/learning/course:create"'), 'l\'administration sans formation mène à la création');

	}

	/**
	 * L'état d'un chiffre réduit la liste au téléphone seulement, où ses chiffres se lisent : le
	 * bureau, qui ne les montre pas, garde toutes les formations, et celle que l'état écarte ne
	 * quitte que le téléphone. Sans état, aucune ne le quitte.
	 */
	public function testStateHidesOnPhoneOnly(): void {

		$eStructureNetwork = $this->getNetworkInMemory();

		$eCourseRequested = $this->getCourseInMemory($eStructureNetwork, Course::ONSITE, dateNext: '2026-10-02 09:00:00', dates: 1, requested: 1);
		$eCourseOther = $this->getCourseInMemory($eStructureNetwork, Course::ONSITE, dateNext: '2026-10-02 09:00:00', dates: 1);
		$eCourseOther['id'] = 2;

		$cCourse = new \Collection([1 => $eCourseRequested, 2 => $eCourseOther]);

		DateSheetLib::fillCountByCourse($cCourse);
		DateEnrollmentLib::fillCountByCourse($cCourse);

		$types = [Course::ONSITE => 2, Course::REMOTE => 0, Course::MIXED => 0, Course::ONLINE => 0];
		$states = CourseLib::countByState($cCourse);

		$this->assertEquals([['phone' => TRUE], ['phone' => FALSE]], $this->getRowsShown(new CourseUi()->getCommunityList($eStructureNetwork, $cCourse, $types, NULL, TRUE, $states, CourseLib::STATE_REQUESTED)), 'les deux formations sont rendues, celle sans demande quitte le téléphone');
		$this->assertEquals([['phone' => TRUE], ['phone' => TRUE]], $this->getRowsShown(new CourseUi()->getCommunityList($eStructureNetwork, $cCourse, $types, NULL, TRUE, $states, NULL)), 'sans état, les deux restent au téléphone');

	}

	/**
	 * Les rangs du tableau, chacun avec ce que dit sa classe de son affichage au téléphone.
	 */
	private function getRowsShown(string $html): array {

		$document = new \DOMDocument();
		$errors = libxml_use_internal_errors(TRUE);
		$document->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>');
		libxml_clear_errors();
		libxml_use_internal_errors($errors);

		$rows = [];

		foreach(new \DOMXPath($document)->query('//div[contains(concat(" ", @class, " "), " util-table-row ")]') as $node) {
			$rows[] = ['phone' => in_array('hide-sm-down', explode(' ', $node->getAttribute('class')), TRUE) === FALSE];
		}

		return $rows;

	}

	/**
	 * Les classes des cellules d'une rangée, dans l'ordre.
	 */
	private function getCellClasses(string $html, string $row): array {

		// libxml ne connaît pas les balises SVG des icônes et le dirait en avertissement.
		$document = new \DOMDocument();
		$errors = libxml_use_internal_errors(TRUE);
		$document->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>');
		libxml_clear_errors();
		libxml_use_internal_errors($errors);

		// Un rang porte aussi les classes de ce qu'il fait (util-table-row-open) : la rangée se trouve par sa classe.
		$node = new \DOMXPath($document)->query('//div[contains(concat(" ", @class, " "), " '.$row.' ")]')->item(0);

		$classes = [];

		foreach($node->childNodes as $cell) {
			$classes[] = $cell->getAttribute('class');
		}

		return $classes;

	}

	/**
	 * Sans `$types`, le réseau n'a que la formation montrée : le compte par type, que la page pose sur
	 * toute la liste avant le filtre, se déduit d'elle.
	 */
	private function getTable(\structure\Structure $eStructure, Course $eCourse, bool $withRequested = TRUE, ?array $types = NULL): string {

		DateSheetLib::fillCountByCourse(new \Collection([$eCourse]));
		DateEnrollmentLib::fillCountByCourse(new \Collection([$eCourse]));

		$types ??= [Course::ONSITE => 0, Course::REMOTE => 0, Course::MIXED => 0, Course::ONLINE => 0, $eCourse['type'] => 1];

		return new CourseUi()->getCommunityList($eStructure, new \Collection([$eCourse]), $types, NULL, $withRequested, array_fill_keys(CourseLib::STATES, 0), NULL);

	}

	private function getNetworkInMemory(bool $confirm = TRUE, string $onlineConfirm = \structure\Community::IMMEDIATE): \structure\Structure {

		$eStructure = new \structure\Structure([
			'id' => 1,
			'name' => 'Réseau de test',
			'type' => \structure\Structure::COMMUNITY,
			'communityType' => \structure\Structure::NETWORK,
			'community' => new \structure\Community(['learningConfirm' => $confirm, 'learningOnlineConfirm' => $onlineConfirm]),
		]);

		// Les formations allumées, que la structure qui porte cet id en base n'a peut-être pas
		$eStructure->conf(\structure\Feature::class)['hasCommunityLearning'] = TRUE;

		return $eStructure;

	}

	private function getCourseInMemory(\structure\Structure $eStructure, string $type, ?string $dateNext = NULL, int $dates = 0, int $requested = 0): Course {

		$eCourse = new Course([
			'id' => 1,
			'name' => 'Réussir sa certification bio',
			'community' => $eStructure,
			'type' => $type,
			'status' => Course::DRAFT,
			'catalog' => Course::PRIVATE,
			'catalogBadge' => NULL,
			'level' => new Level(['name' => 'Porteur de projet']),
			'theme' => new Theme(['name' => 'Maraîchage', 'icon' => 'leaf', 'color' => Theme::COLORS['production']]),
			'subtheme' => new Subtheme(),
			'vignette' => NULL,
			'lessons' => 5,
			'readers' => 0,
			'shares' => 0,
			'cShare' => new \Collection(),
			'sheets' => 0,
		]);

		if($eCourse->isDated()) {
			$eCourse['dateNext'] = $dateNext;
			$eCourse['dates'] = $dates;
		}

		$eCourse['requested'] = $requested;

		return $eCourse;

	}

}
?>
