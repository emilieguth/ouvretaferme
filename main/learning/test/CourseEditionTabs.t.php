<?php
namespace learning;

/**
 * L'éditeur d'une formation en onglets (chantier edition-formation, R1) : l'organisation (les dates),
 * les leçons, la fiche technique et les encadrants (retours du 30/09, points 5 et 6).
 * L'organisation n'existe que pour une formation à dates, qui s'ouvre dessus ; les autres s'ouvrent
 * sur les leçons. Chaque onglet est une page à son adresse (`?tab=`). La fiche technique se lit ici, champ par champ, et se modifie par son propre
 * panneau ; chaque encadrant ouvre le sien.
 *
 * Les formations et leur groupe sont construits en mémoire : aucune lecture ni écriture en base.
 */
class CourseEditionTabsTest extends \Test {

	/**
	 * Une formation de réseau à dates a cinq onglets, les dates d'abord, qui ouvrent l'éditeur quand
	 * l'adresse ne demande aucun onglet. Sa diffusion n'en est pas un : elle se lit dans son
	 * organisation (05/11).
	 */
	public function testDated(): void {

		$eCourse = $this->getCourseInMemory($this->getNetworkInMemory(), Course::ONSITE);

		$this->assertEquals(['dates', 'organisation', 'lessons', 'details', 'staff'], CourseUi::getEditionNames($eCourse, FALSE), 'cinq onglets, les dates d\'abord');
		$this->assertEquals(['dates', 'organisation', 'lessons', 'details', 'staff'], CourseUi::getEditionNames($eCourse, TRUE), 'pas d\'onglet de diffusion quand la page la retient');

		$edition = new CourseUi()->getEdition($eCourse, new \Collection(), new \Collection());

		$this->assertEquals(['dates'], $this->getSelected($edition), 'les dates choisies sans onglet demandé : '.$edition);

		$edition = new CourseUi()->getEdition($eCourse, new \Collection(), new \Collection(), new \Collection(), 'staff');

		$this->assertEquals(['staff'], $this->getSelected($edition), 'l\'onglet demandé choisi');

	}

	/**
	 * Une formation en ligne, de réseau, de groupe ou de l'équipe, n'a pas d'organisation : trois
	 * onglets, les leçons d'abord.
	 */
	public function testOnline(): void {

		$courses = [
			'réseau' => $this->getCourseInMemory($this->getNetworkInMemory(), Course::ONLINE),
			'groupe' => $this->getCourseInMemory($this->getEducationInMemory(), Course::ONLINE),
			'équipe' => $this->getCourseInMemory(new \structure\Structure(), Course::ONLINE),
		];

		foreach($courses as $who => $eCourse) {

			$this->assertEquals(['lessons', 'details', 'staff'], CourseUi::getEditionNames($eCourse, FALSE), $who.', trois onglets, les leçons d\'abord');

			$edition = new CourseUi()->getEdition($eCourse, new \Collection());

			$this->assertEquals(['lessons'], $this->getSelected($edition), $who.', les leçons choisies sans onglet demandé');

		}

	}

	/**
	 * Chaque onglet est une page (retour du 05/11) : un lien vers l'éditeur sur lui, que la
	 * navigation pousse dans l'historique, et que `Lime.Tab` ne prend pas en charge, faute de
	 * `data-tab`. L'écran ne rend que le panneau de l'onglet demandé.
	 */
	public function testTabsArePages(): void {

		$eCourse = $this->getCourseInMemory($this->getNetworkInMemory(), Course::ONSITE);
		$eCourse['id'] = 42;

		$edition = new CourseUi()->getEdition($eCourse, new \Collection(), new \Collection(), new \Collection(), 'details');

		preg_match_all('#<a href="/formation/42/edition\?tab=([a-z]+)" class="tab-item[^"]*">#', $edition, $matches);

		$this->assertEquals(['dates', 'organisation', 'lessons', 'details', 'staff'], $matches[1], 'un lien par onglet, vers sa page : '.$edition);
		$this->assertFalse(str_contains($edition, 'data-tab='), 'aucun onglet à la charge de Lime.Tab');
		$this->assertFalse(str_contains($edition, 'Lime.Tab.restore'), 'ni d\'onglet retenu par le navigateur');
		$this->assertEquals(1, substr_count($edition, 'class="tab-panel'), 'un seul panneau');

	}

	/**
	 * L'onglet « Fiche technique » : un seul geste pour la modifier, qui ouvre son panneau. Une
	 * formation en ligne de réseau y ajoute son prix et son financement, avec leur propre geste.
	 */
	public function testDetailsEmpty(): void {

		$eCourse = $this->getCourseInMemory($this->getNetworkInMemory(), Course::ONLINE);

		$details = $this->getPanel(new CourseUi()->getEdition($eCourse, new \Collection(), tab: 'details'));

		$this->assertEquals(1, substr_count($details, 'course:updatePrice?id=1'), 'le prix avec son geste : '.$details);
		$this->assertEquals(1, substr_count($details, 'href="/learning/course:updateDetails?id=1"'), 'un seul geste');

	}

	/**
	 * Un champ rempli se lit comme sur la fiche : l'éditeur rend les enjeux et les objectifs, le reste
	 * est du texte encodé.
	 */
	public function testDetailsFilled(): void {

		$eCourse = $this->getCourseInMemory($this->getNetworkInMemory(), Course::ONLINE);
		$eCourse['audience'] = 'Maraîchers <b>installés</b>';

		$details = $this->getPanel(new CourseUi()->getEdition($eCourse, new \Collection(), tab: 'details'));

		$this->assertTrue(str_contains($details, 'Maraîchers &lt;b&gt;installés&lt;/b&gt;'), 'le texte encodé');

	}

	/**
	 * L'onglet des encadrants, sans encadrant : l'ajout, sans « M'ajouter comme encadrant », retiré
	 * le 2026-12-10.
	 */
	public function testStaffEmpty(): void {

		$eCourse = $this->getCourseInMemory($this->getNetworkInMemory(), Course::ONSITE);

		$staff = $this->getPanel(new CourseUi()->getEdition($eCourse, new \Collection(), tab: 'staff'));

		$this->assertTrue(str_contains($staff, 'href="/learning/staff:create?course=1"'), 'l\'ajout : '.$staff);
		$this->assertFalse(str_contains($staff, 'origin=self'), 'sans « M\'ajouter »');

	}

	/**
	 * Avec des encadrants : un lien par encadrant vers son panneau (modifier et retirer), et son nom
	 * encodé.
	 */
	public function testStaff(): void {

		$eCourse = $this->getCourseInMemory($this->getNetworkInMemory(), Course::ONLINE);

		$cStaff = new \Collection([
			11 => new Staff(['id' => 11, 'supervisor' => new Supervisor(['id' => 21, 'name' => 'Ada <b>Martin</b>', 'description' => NULL, 'handicap' => FALSE, 'status' => Supervisor::ACTIVE]), 'role' => 'formatrice', 'contact' => TRUE]),
			12 => new Staff(['id' => 12, 'supervisor' => new Supervisor(['id' => 22, 'name' => 'Bruno Lefèvre', 'description' => 'Maraîcher dans la Drôme.', 'handicap' => TRUE, 'status' => Supervisor::INACTIVE]), 'role' => 'maraîcher formateur', 'contact' => FALSE]),
		]);

		$staff = $this->getPanel(new CourseUi()->getEdition($eCourse, new \Collection(), cStaff: $cStaff, tab: 'staff'));

		$this->assertTrue(str_contains($staff, 'href="/learning/staff:update?id=11"'), 'le panneau du premier : '.$staff);
		$this->assertTrue(str_contains($staff, 'href="/learning/staff:update?id=12"'), 'et celui du second');
		$this->assertTrue(str_contains($staff, 'Ada &lt;b&gt;Martin&lt;/b&gt;'), 'le nom encodé');

	}

	/**
	 * Les onglets choisis d'un éditeur, par le `?tab=` de leur lien.
	 */
	private function getSelected(string $html): array {

		preg_match_all('#\?tab=([a-z]+)" class="tab-item selected"#', $html, $matches);

		return $matches[1];

	}

	/**
	 * Le panneau de l'onglet rendu, le seul.
	 */
	private function getPanel(string $html): string {
		return substr($html, strpos($html, '<div class="tab-panel selected">'));
	}

	private function getNetworkInMemory(): \structure\Structure {

		return new \structure\Structure([
			'id' => 1,
			'name' => 'Réseau de test',
			'type' => \structure\Structure::COMMUNITY,
			'communityType' => \structure\Structure::NETWORK,
			'legalEmail' => 'contact@reseau.example.org',
		]);

	}

	private function getEducationInMemory(): \structure\Structure {

		return new \structure\Structure([
			'id' => 2,
			'name' => 'Groupe de test',
			'type' => \structure\Structure::COMMUNITY,
			'communityType' => \structure\Structure::EDUCATION,
			'legalEmail' => 'contact@groupe.example.org',
		]);

	}

	private function getCourseInMemory(\structure\Structure $eStructure, string $type): Course {

		return new Course([
			'id' => 1,
			'community' => $eStructure,
			'type' => $type,
			'status' => Course::DRAFT,
			'level' => new Level(),
			'theme' => new Theme(),
			'subtheme' => new Subtheme(),
			'summary' => NULL,
			'copiedFrom' => new Course(),
			'readers' => 0,
			'requested' => 0,
			'shares' => 0,
			'lessons' => 0,
			'minutes' => NULL,
			'externalOnly' => FALSE,
			'externalUrl' => NULL,
			'priceFunded' => NULL,
			'price' => NULL,
			'funding' => NULL,
			'fundingNote' => NULL,
			'checks' => new \Set(),
			'description' => NULL,
			'objectives' => NULL,
			'objectivesListedAt' => NULL,
			'cObjective' => new \Collection(),
			'audience' => NULL,
			'prerequisites' => NULL,
			'access' => NULL,
			'accessibility' => NULL,
			'recognition' => NULL,
			'preparation' => NULL,
			'eSupervisorContact' => new Supervisor(),
		]);

	}

}
?>
