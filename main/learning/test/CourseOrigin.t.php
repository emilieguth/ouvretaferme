<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * La liste où ramène la flèche de l'éditeur d'une formation de réseau : Dates quand on
 * en vient, Toutes sinon. L'origine voyage par l'adresse, de l'éditeur à la page des inscrits d'une
 * date et retour, et une origine que le produit ne pose pas se lit comme un lien sans origine.
 * L'écran se juge dans Chrome, ce test juge la donnée que les pages préparent et l'adresse du retour.
 *
 * Lancement : dev/test package=learning file=CourseOrigin
 */
class CourseOriginTest extends LearningDateFixtureTest {

	/**
	 * L'éditeur lit l'origine sur chacun de ses onglets, que ses liens se passent.
	 */
	public function testEdition(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);

		$urlAll = '/groupe/'.$this->eStructureNetwork['id'].'/formations';
		$urlDates = DateUpcomingUi::url($this->eStructureNetwork);

		$this->assertEquals($urlDates, $this->getBack($eCourse, ['origin' => 'dates']), 'venue de Dates, la flèche y ramène');
		$this->assertEquals($urlDates, $this->getBack($eCourse, ['tab' => 'staff', 'origin' => 'dates']), 'sur un autre onglet aussi');
		$this->assertEquals($urlAll, $this->getBack($eCourse, []), 'sans origine, Toutes');
		$this->assertEquals($urlAll, $this->getBack($eCourse, ['origin' => 'zztest']), 'une origine inconnue, Toutes');
		$this->assertEquals($urlAll, $this->getBack($eCourse, ['origin' => ['dates']]), 'une origine en tableau, Toutes');

	}

	/**
	 * La page des inscrits garde l'origine pour la rendre à l'éditeur, et l'écarte quand le produit
	 * ne la pose pas.
	 */
	public function testEnrolled(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONSITE);
		$eDate = $this->createDate($eCourse, 5);

		$this->assertEquals('dates', $this->getOrigin('formation/date/'.$eDate['id'], ['origin' => 'dates']), 'venue de l\'éditeur ouvert depuis Dates');
		$this->assertEquals('', $this->getOrigin('formation/date/'.$eDate['id'], []), 'sans origine');
		$this->assertEquals('', $this->getOrigin('formation/date/'.$eDate['id'], ['origin' => 'inscrits']), 'une origine d\'un autre écran');

	}

	/**
	 * Une formation de l'équipe s'édite sous l'administration, où le retour ne change pas.
	 */
	public function testTeam(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse(new \structure\Structure(), Course::DRAFT, Course::PRIVATE);

		$this->assertEquals('/learning/admin/course', CourseUi::urlList($eCourse, 'dates'), 'l\'équipe garde sa liste');

	}

	private function getBack(Course $eCourse, array $get): string {
		return CourseUi::urlList($eCourse, $this->getOrigin('formation/'.$eCourse['id'].'/edition', $get));
	}

	private function getOrigin(string $path, array $get): string {

		$data = $this->executeView($path, $get);

		if(is_string($data)) {
			throw new \Exception($path.' a levé '.$data);
		}

		return $data->origin;

	}

}
?>
