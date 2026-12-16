<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Les cartes de la page publique des formations d'un réseau (lot G124, `CourseLib::getDatedByCommunity()`
 * et `DatePublicUi::getList()`). Une carte porte toutes les dates à venir de sa formation, celles dont
 * les inscriptions sont en pause et les complètes comprises, et seules les dates qui mènent à une
 * inscription ont un lien vers la page de la date. Ce que VIVEA prend en charge se lit sur ces seules
 * dates, avec la règle de l'accueil (`\main\TrainingLib::isViveaFree()`).
 *
 * Le réseau G3 du décor peut porter d'autres formations datées : seules celles du test se lisent.
 * L'horloge est figée à midi par `LearningDateFixtureTest::setUp()`.
 *
 * Lancement : dev/test package=learning file=CourseDated
 */
class CourseDatedTest extends LearningDateFixtureTest {

	/**
	 * La date en pause et la date complète restent sur la carte, sans lien vers leur page ; la date
	 * ouverte mène au formulaire (step=2), qui garde l'intégration.
	 */
	public function testDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		[$eDateOpen, $eDatePaused, $eDateComplete] = $this->createDates($eCourse, [10, 20, 30]);

		$this->pause($eDatePaused);
		$this->complete($eDateComplete);

		$eCourseDated = $this->getDated($eCourse);

		$this->assertEquals([$eDateOpen['id'], $eDatePaused['id'], $eDateComplete['id']], array_values($eCourseDated['cDate']->getIds()), 'les trois dates, dans l\'ordre du calendrier');
		$this->assertEquals(0, $eCourseDated['datesMore'], 'toutes sur la carte, aucune à annoncer');
		$this->assertTrue($this->getDate($eCourseDated, $eDatePaused)->isEnrollmentPaused(), 'la date en pause le reste');
		$this->assertTrue($this->getDate($eCourseDated, $eDateComplete)->isComplete(), 'la date complète le reste');

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);

		foreach(['hors intégration' => FALSE, 'intégrée' => TRUE] as $label => $embed) {

			$h = $this->getUi($embed)->getList(new \Collection([$eCourseDated['id'] => $eCourseDated]));

			$this->assertTrue(str_contains($h, 'href="'.DatePublicUi::urlQuery(DatePublicUi::urlDate($eCommunity, $eDateOpen), ['step' => 2], $embed).'"'), $label.', la date ouverte mène au formulaire');

			foreach(['en pause' => $eDatePaused, 'complète' => $eDateComplete] as $state => $eDateClosed) {
				$this->assertFalse(str_contains($h, 'href="'.DatePublicUi::urlDate($eCommunity, $eDateClosed)), $label.', la date '.$state.' ne mène nulle part');
			}

		}

	}

	/**
	 * Gratuit avec VIVEA quand toutes les dates proposées le sont, prise en charge quand VIVEA en finance
	 * une au moins, rien sans VIVEA. Une date en pause ne compte pas.
	 */
	public function testVivea(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourseFree] = $this->seedCourse(quiz: FALSE);
		[$eCourseMixed] = $this->seedCourse(quiz: FALSE, first: FALSE);
		[$eCourseNone] = $this->seedCourse(quiz: FALSE, first: FALSE);
		[$eCoursePaused] = $this->seedCourse(quiz: FALSE, first: FALSE);

		[$eDateFree, $eDateFreeOther] = $this->createDates($eCourseFree, [10, 20]);
		$this->fund($eDateFree, 0.0);
		$this->fund($eDateFreeOther, 0.0);

		[$eDateMixedFree, $eDateMixedPaid] = $this->createDates($eCourseMixed, [10, 20]);
		$this->fund($eDateMixedFree, 0.0);
		$this->fund($eDateMixedPaid, 120.0);

		[$eDateNone] = $this->createDates($eCourseNone, [10]);
		$this->unfund($eDateNone);

		[$eDatePausedFree, $eDatePausedNone] = $this->createDates($eCoursePaused, [10, 20]);
		$this->fund($eDatePausedFree, 0.0);
		$this->pause($eDatePausedFree);
		$this->unfund($eDatePausedNone);

		$this->assertEquals([TRUE, TRUE], $this->getVivea($eCourseFree), 'deux dates gratuites avec VIVEA');
		$this->assertEquals([FALSE, TRUE], $this->getVivea($eCourseMixed), 'une gratuite, une payante : prise en charge');
		$this->assertEquals([FALSE, FALSE], $this->getVivea($eCourseNone), 'sans VIVEA');
		$this->assertEquals([FALSE, FALSE], $this->getVivea($eCoursePaused), 'la date gratuite est en pause, la seule proposée est sans VIVEA');

	}

	/**
	 * Les dates de la formation aux jours `$offsets`, dans l'ordre donné.
	 *
	 * @return Date[]
	 */
	private function createDates(Course $eCourse, array $offsets): array {
		return array_map(fn(int $offset) => $this->createDate($eCourse, $offset), $offsets);
	}

	private function pause(Date $eDate): void {

		$eDate = DateLib::getById($eDate['id']);

		$fw = new \FailWatch();

		$eDate->build(['enrollmentPaused'], ['enrollmentPaused' => '1']);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('pause refusée : '.json_encode($fw->get())));

		DateLib::update($eDate, ['enrollmentPaused']);

	}

	/**
	 * La date financée par VIVEA au prix `$priceFunded`. Hors de `build()`, qui vérifierait que le
	 * financeur est une valeur de l'enum et que le prix est positif, ce qu'ils sont : le cas éprouve la
	 * lecture de la carte, pas le formulaire de la date.
	 */
	private function fund(Date $eDate, float $priceFunded): void {

		$this->customizeDate($eDate, [
			'funding' => new \Set(Course::VIVEA),
			'priceFunded' => $priceFunded
		]);

	}

	/**
	 * La date sans financeur, quel que soit celui de sa formation. Hors de `build()`, pour la raison de
	 * `fund()`.
	 */
	private function unfund(Date $eDate): void {

		$this->customizeDate($eDate, ['funding' => NULL]);

	}

	/**
	 * La formation telle que la page publique du réseau la prépare pour un visiteur, que le cas exige
	 * sur la page.
	 */
	private function getDated(Course $eCourse): Course {

		$cCourse = CourseLib::getDatedByCommunity($this->eStructureNetwork, new \user\User());

		$eCourseDated = $cCourse->find(fn(Course $eCourseFound) => $eCourseFound->is($eCourse))->first();

		if($eCourseDated === NULL) {
			throw new \Exception('la formation '.$eCourse['id'].' n\'est pas sur la page');
		}

		return $eCourseDated;

	}

	private function getDate(Course $eCourseDated, Date $eDate): Date {
		return $eCourseDated['cDate']->find(fn(Date $eDateFound) => $eDateFound->is($eDate))->first();
	}

	/**
	 * @return array{0: bool, 1: bool} `viveaFree` puis `viveaFunded`
	 */
	private function getVivea(Course $eCourse): array {

		$eCourseDated = $this->getDated($eCourse);

		return [$eCourseDated['viveaFree'], $eCourseDated['viveaFunded']];

	}

	private function getUi(bool $embed): DatePublicUi {

		$eStructureCommunity = \structure\StructureLib::getById($this->eStructureNetwork['id']);

		return new DatePublicUi($eStructureCommunity, \structure\CommunityLib::getByStructure($eStructureCommunity), $embed);

	}

}
?>
