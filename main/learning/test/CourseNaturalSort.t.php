<?php
namespace learning;

require_once __DIR__.'/LearningFixture.t.php';

/**
 * Les listes de formations rangées par nom suivent l'ordre des nombres qu'il porte : « Module 2 »
 * avant « Module 10 ». MySQL ne sait pas ranger ainsi, le tri se fait donc après lecture.
 */
class CourseNaturalSortTest extends LearningFixtureTest {

	/** Dans le désordre, pour que l'ordre de création ne donne pas le bon résultat par hasard */
	const NUMBERS = [10, 2, 11, 1, 3, 9, 4, 8, 5, 7, 6];

	const PREFIX = 'zzTest Module ';

	public function testTeam(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$this->createModules(new \structure\Structure());

		$this->assertEquals($this->getExpected(), $this->getNames(CourseLib::getForTeam()), 'formations de l\'équipe');

	}

	public function testCommunity(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureCommunity = $this->getCommunity(self::COMMUNITY_EDUCATION);

		if($this->assertDecorPresent($eStructureCommunity->notEmpty(), 'le groupe de formation '.self::COMMUNITY_EDUCATION.' du décor commun') === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$this->createModules($eStructureCommunity);

		$this->assertEquals($this->getExpected(), $this->getNames(CourseLib::getByCommunity($eStructureCommunity)), 'formations d\'un groupe');

	}

	private function createModules(\structure\Structure $eStructureCommunity): void {

		foreach(self::NUMBERS as $number) {

			$eCourse = $this->createCourse($eStructureCommunity, Course::DRAFT, Course::ACCEPTED);

			$fw = new \FailWatch();

			$eCourse->build(['name'], ['name' => self::PREFIX.$number]);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('nom de la formation refusé : '.json_encode($fw->get())));

			CourseLib::update($eCourse, ['name']);

		}

	}

	/**
	 * Les noms des formations du test, dans l'ordre de la liste : la base de dev en porte d'autres.
	 *
	 * @return string[]
	 */
	private function getNames(\Collection $cCourse): array {

		return array_values(array_filter(
			$cCourse->getColumn('name'),
			fn(string $name) => str_starts_with($name, self::PREFIX)
		));

	}

	/**
	 * @return string[]
	 */
	private function getExpected(): array {
		return array_map(fn(int $number) => self::PREFIX.$number, range(1, 11));
	}

}
?>
