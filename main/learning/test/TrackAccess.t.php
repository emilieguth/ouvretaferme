<?php
namespace learning;

require_once __DIR__.'/LearningNetworkFixture.t.php';

/**
 * Les accès au suivi des stagiaires (lot L11a) : le nombre de lecteurs de la ligne Suivi de la
 * Fiche technique, et l'onglet Stagiaires de l'éditeur, qui a pris la place de l'entrée de la roue
 * (décidé le 2026-12-11). Une seule condition pour les deux, `Course::assertTrack()` : qui peut ouvrir le suivi (`canUpdate` et `acceptTrack`, la
 * paire de la route), sur une formation ouverte à quelqu'un.
 *
 * Chaque écran est préparé par sa page (`executeView()`), puis rendu par la vue, pour que le test
 * lise ce que la page pose et non un élément monté à la main, sauf le catalogue de l'équipe, dont la
 * page d'administration n'est pas publiée : il se prépare par `CourseLib::getTeamCatalog()`, qu'elle
 * appelle. Les deux sens sont éprouvés : le lien
 * pour l'équipe, aucun lien pour un stagiaire, aucun sur une formation ouverte à personne ni sur
 * une formation de l'équipe Ouvretaferme, qui n'a pas de suivi.
 */
class TrackAccessTest extends LearningNetworkFixtureTest {

	/**
	 * Groupe de formation : rien tant que la formation n'est ouverte à aucune promotion ; une fois
	 * partagée, l'éditeur ouvre le suivi. La roue de la ligne n'y mène plus.
	 */
	public function testEducation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCommunity = $this->getCommunity(self::COMMUNITY_EDUCATION);
		$eCourse = $this->createCourse($eCommunity, Course::PUBLISHED, Course::PRIVATE);
		$url = ProgressUi::urlTrack($eCourse);

		$row = $this->getListRow($eCommunity, $eCourse);
		$this->assertEquals(0, substr_count($row, $url), 'ouverte à personne, aucun accès dans la liste : '.$row);

		$edition = $this->getEdition($eCourse);
		$this->assertTrue(str_contains($edition, '<a href="/groupe/'.$eCommunity['id'].'/formations"'), 'le disque de retour ramène aux formations du groupe : '.$edition);
		$this->assertEquals(0, substr_count($edition, $url), 'ouverte à personne, aucun accès dans l\'éditeur');

		$this->share($eCourse, [
			$this->createSection($eCommunity, 'zzTest promotion du suivi', [$this->eUserReader])['id'] => [\Clock::date(), NULL]
		]);

		$this->assertEquals(0, $this->getListData($eCommunity)->cCourse[$eCourse['id']]['readers'], 'partagée, aucun lecteur encore');

		$row = $this->getListRow($eCommunity, $eCourse);
		$this->assertEquals(0, substr_count($row, $url), 'la roue ne porte plus l\'accès au suivi : '.$row);

		$tabs = $this->getEditionRow($eCourse);
		$this->assertTrue(str_contains($tabs, '<a href="'.$url.'"'), 'partagée, l\'onglet Stagiaires ouvre le suivi, même à zéro : '.$tabs);

		$this->assertNoAccessFor($this->eUserReader, $eCommunity, $eCourse, 'un stagiaire de la promotion');

	}

	/**
	 * Réseau : l'éditeur ouvre le suivi sans attendre de partage. La roue d'une ligne n'y mène plus.
	 */
	public function testNetwork(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed();
		$url = ProgressUi::urlTrack($eCourse);

		$row = $this->getListRow($this->eStructureNetwork, $eCourse);
		$this->assertEquals(0, substr_count($row, $url), 'la roue du réseau ne porte plus le suivi : '.$row);

		// Une formation de réseau a des inscrits sans partage : le suivi ne l'attend pas.
		$tabs = $this->getEditionRow($eCourse);
		$this->assertTrue(str_contains($tabs, '<a href="'.$url.'"'), 'ouverte à personne, l\'onglet Stagiaires ouvre déjà le suivi : '.$tabs);

		$this->assertEquals([], $this->shareNetwork($eCourse), 'l\'ouverture aux membres');

		EnrollmentLib::create(new Enrollment(['user' => $this->eUserReader, 'course' => $eCourse, 'structure' => $this->eStructureFarm]));

		$this->assertEquals(1, $this->getListData($this->eStructureNetwork)->cCourse[$eCourse['id']]['readers'], 'partagée, un lecteur');

		$tabs = $this->getEditionRow($eCourse);
		$this->assertTrue(str_contains($tabs, '<a href="'.$url.'"'), 'l\'onglet Stagiaires ouvre le suivi : '.$tabs);

		$this->assertNoAccessFor($this->eUserReader, $this->eStructureNetwork, $eCourse, 'un stagiaire d\'une ferme rattachée');

	}

	/**
	 * Une formation de l'équipe n'a pas de suivi (`acceptTrack()`) : l'éditeur, préparé par sa page,
	 * ne propose rien, et la roue du catalogue de l'équipe non plus.
	 */
	public function testTeam(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse(new \structure\Structure(), Course::PUBLISHED, Course::ACCEPTED);
		$url = ProgressUi::urlTrack($eCourse);

		$edition = $this->getEdition($eCourse);
		$this->assertEquals(0, substr_count($edition, $url), 'l\'éditeur d\'une formation de l\'équipe');

		// Le catalogue de l'administration, privée, préparé par le Lib que sa page appelle
		$html = new CourseUi()->getTeamList(...CourseLib::getTeamCatalog(ThemeLib::getAll()));
		$this->assertTrue(str_contains($html, 'href="'.CourseUi::urlEdition($eCourse).'"'), 'la formation est dans le catalogue');
		$this->assertEquals(0, substr_count($html, $url), 'sans accès au suivi');

	}

	/**
	 * La fiche que lit le stagiaire ne change pas : aucun lien vers le suivi de l'équipe.
	 */
	public function testFiche(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed();
		$this->assertEquals([], $this->shareNetwork($eCourse), 'l\'ouverture aux membres');
		EnrollmentLib::create(new Enrollment(['user' => $this->eUserReader, 'course' => $eCourse, 'structure' => $this->eStructureFarm]));

		$this->actAs($this->eUserReader);

		$data = $this->executeView('formation/'.$eCourse['id'], []);
		$this->assertTrue($data instanceof \stdClass, 'la fiche s\'ouvre au stagiaire : '.(is_string($data) ? $data : ''));

		$html = new CourseUi()->getFiche($data->eCourse, $data->cChapter, $data->cStaff, $data->eEnrollment, $data->cProgress, $data->cStructure, $data->isLogged, $data->cDate);

		$this->assertTrue(str_contains($html, encode($eCourse['name'])), 'la fiche est rendue');
		$this->assertEquals(0, substr_count($html, ProgressUi::urlTrack($eCourse)), 'sans lien vers le suivi');

	}

	/**
	 * Les écrans que la page prépare pour l'équipe, rendus sous le compte `$eUser`, qui n'a pas le
	 * droit d'ouvrir le suivi : la page de la liste et celle de l'éditeur le refuseraient, et le
	 * test ne vise pas cette porte-là. Il vérifie que la condition des trois accès pèse le compte
	 * et pas seulement la formation.
	 */
	private function assertNoAccessFor(\user\User $eUser, \structure\Structure $eCommunity, Course $eCourse, string $who): void {

		$dataList = $this->getListData($eCommunity);
		$dataEdition = $this->getEditionData($eCourse);

		$this->actAs($eUser);

		$url = ProgressUi::urlTrack($eCourse);

		$this->assertFalse($dataEdition->eCourse->canUpdate(), $who.' ne modifie pas la formation');

		$row = $this->findRow($this->renderList($dataList), $eCourse);
		$this->assertEquals(0, substr_count($row, $url), $who.', aucun accès dans la liste : '.$row);

		$edition = $this->renderEdition($dataEdition);
		$this->assertEquals(0, substr_count($edition, $url), $who.', aucun accès dans l\'éditeur');

		$this->actAs($this->eUserAdmin);

	}

	private function getListData(\structure\Structure $eCommunity): \stdClass {

		$data = $this->executeView('groupe/'.$eCommunity['id'].'/formations', []);

		if(is_string($data)) {
			throw new \Exception('la liste des formations du groupe '.$eCommunity['id'].' a levé '.$data);
		}

		return $data;

	}

	private function renderList(\stdClass $data): string {
		return new CourseUi()->getCommunityList($data->eStructure, $data->cCourse, $data->types, $data->type, $data->withRequested, $data->states, $data->state);
	}

	private function getListRow(\structure\Structure $eCommunity, Course $eCourse): string {
		return $this->findRow($this->renderList($this->getListData($eCommunity)), $eCourse);
	}

	/**
	 * La ligne de la formation dans le tableau, seule : le groupe en porte d'autres, dont les
	 * liens ne regardent pas le test.
	 */
	private function findRow(string $html, Course $eCourse): string {

		// Un rang porte aussi les classes de ce qu'il fait (util-table-row-open) : il se découpe par sa classe.
		foreach(preg_split('/<div class="util-table-row(?: [^"]*)?">/', $html) as $row) {

			if(str_contains($row, 'href="'.CourseUi::urlEdition($eCourse).'"')) {
				return $row;
			}

		}

		throw new \Exception('la formation '.$eCourse['id'].' n\'est pas dans la liste');

	}

	private function getEditionData(Course $eCourse): \stdClass {

		$data = $this->executeView('formation/'.$eCourse['id'].'/edition', ['tab' => 'details']);

		if(is_string($data)) {
			throw new \Exception('l\'éditeur de la formation '.$eCourse['id'].' a levé '.$data);
		}

		return $data;

	}

	/**
	 * Les endroits de l'éditeur qui peuvent mener au suivi : la tête, la rangée des onglets et la
	 * ligne Suivi de la Fiche technique, rendus sur la même formation.
	 */
	private function getEdition(Course $eCourse): string {
		return $this->renderEdition($this->getEditionData($eCourse));
	}

	/**
	 * La rangée des onglets seule : la ligne Suivi de la Fiche technique mène aussi au suivi, et ne
	 * dit rien de l'onglet Stagiaires.
	 */
	private function getEditionRow(Course $eCourse): string {

		$data = $this->getEditionData($eCourse);

		return new CourseUi()->getEditionLinks($data->eCourse, $data->withDiffusion, 'details');

	}

	private function renderEdition(\stdClass $data): string {

		$ui = new CourseUi();

		return $ui->getEditionHead($data->eCourse).$ui->getEditionLinks($data->eCourse, $data->withDiffusion, 'details').$ui->getEditionPresentation($data->eCourse);

	}

}
?>
