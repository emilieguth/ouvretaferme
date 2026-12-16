<?php
namespace structure;

/**
 * Le périmètre d'intervention d'un réseau (`Community.departments`), que lit l'outil des aides :
 * une liste de codes de `SchoolLib::DEPARTMENTS`, chacun une fois et dans l'ordre de cette liste, celui où
 * l'outil les propose à la saisie, et la liste vide quand rien n'est posté. La recherche d'un
 * département, que le périmètre et l'outil des aides partagent, se joue ici aussi.
 *
 * Lancement : dev/test package=structure file=CommunityDepartments
 */
class CommunityDepartmentsTest extends \Test {

	public function testKnownCodesSorted(): void {

		$eCommunity = $this->build(['971', '63', '2A', '15']);

		$this->assertEquals(['15', '2A', '63', '971'], $eCommunity['departments'], 'dans l\'ordre de SchoolLib::DEPARTMENTS, quel que soit l\'ordre de saisie');

		// La Corse au rang de l'ancien 20, comme l'autocomplétion la propose, et non après le 29.
		$this->assertEquals(['19', '2A', '2B', '21'], $this->build(['21', '2B', '2A', '19'])['departments'], 'la Corse entre le 19 et le 21');

	}

	// « Un autre département » : par le début du nom ou du code, sans tenir compte des accents ni de la casse.
	public function testDepartments(): void {

		$this->assertEquals(['05'], CommunityLib::getDepartments('hautes-alp'));
		$this->assertEquals(['05'], CommunityLib::getDepartments('05'));
		$this->assertEquals(['2A', '2B', '21', '22', '23', '24', '25', '26', '27', '28', '29'], CommunityLib::getDepartments('2'), 'la Corse parmi les codes qui commencent par 2, dans l\'ordre de SchoolLib::DEPARTMENTS');
		$this->assertEquals(['974'], CommunityLib::getDepartments('La Réu'));
		$this->assertEquals(['974'], CommunityLib::getDepartments('974'));
		$this->assertEquals(['2A'], CommunityLib::getDepartments('2a'));
		$this->assertEquals(count(SchoolLib::DEPARTMENTS), count(CommunityLib::getDepartments('')));
		$this->assertEquals([], CommunityLib::getDepartments('zzz'));
		$this->assertEquals(['67', '68'], CommunityLib::getDepartments('rhin'), 'au début de chaque mot du nom');
		$this->assertEquals(['2A', '2B'], CommunityLib::getDepartments('corse'));
		$this->assertEquals(['04', '05', '06'], CommunityLib::getDepartments('alpes'));
		$this->assertEquals([], CommunityLib::getDepartments('hin'), 'pas au milieu d\'un mot');
		$this->assertEquals(['42', '37', '43', '44', '45', '49', '71'], CommunityLib::getDepartments('loire'), 'le nom entier devant, puis l\'ordre des codes');
		$this->assertEquals(['42', '43'], CommunityLib::getDepartments('loire', ['37', '44', '45', '49', '71']), 'sans ce qui est déjà choisi');
		$this->assertEquals(['2B'], CommunityLib::getDepartments('corse', ['2A']));

	}

	public function testDuplicateCollapses(): void {

		$eCommunity = $this->build(['63', '15', '63']);

		$this->assertEquals(['15', '63'], $eCommunity['departments'], 'un code posté deux fois compte une fois, la liste restant rangée et indexée de 0');

	}

	public function testEmptyIsEmptyList(): void {

		$this->assertEquals([], $this->build(NULL)['departments'], 'rien de posté');
		$this->assertEquals([], $this->build([])['departments'], 'une liste vide');

	}

	/**
	 * Un code hors de la liste, un entier, un tableau imbriqué : le POST est contournable, la liste ne
	 * l'est pas.
	 */
	public function testUnknownIsRefused(): void {

		foreach([['99'], ['15', 'XX'], [63], [['15']], ['2a']] as $departments) {

			$fw = new \FailWatch();

			new Community()->build(['departments'], ['departments' => $departments]);

			$this->assertTrue($fw->has('Community::departments.unknown'), json_encode($departments).' est refusé');

		}

	}

	private function build(?array $departments): Community {

		$eCommunity = new Community();

		$fw = new \FailWatch();
		$eCommunity->build(['departments'], ['departments' => $departments]);
		$this->assertFalse($fw->ko(), json_encode($departments).' passe');

		return $eCommunity;

	}

}
?>
