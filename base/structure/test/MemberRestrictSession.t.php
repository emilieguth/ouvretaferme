<?php
namespace structure;

/**
 * Une session ouverte par le formulaire signé d'une autre instance ne sert que les structures qu'il nomme
 * (`\user\RemoteLoginLib::restrictStructures()`, décidé le 2026-11-27 pour hier) : les adhésions de la personne en
 * ligne (`MemberLib::getOnline()`), ses structures (`StructureLib::getOnline()`) et le droit de lecture qui en part
 * (`Structure::canRead()`). Sans borne, rien ne change ; une borne vide n'ouvre aucune structure.
 *
 * Décor : le compte `decor.c.admin@example.org`, qui adhère à F6, à F8 et à d'autres structures, lu sans rien écrire.
 * La borne vit dans la session du processus, que chaque cas retire.
 *
 * Lancement : dev/test package=structure file=MemberRestrictSession
 */
class MemberRestrictSessionTest extends \Test {

	const EMAIL_USER = 'decor.c.admin@example.org';

	const STRUCTURE_FIRST = FixtureLib::F6;
	const STRUCTURE_SECOND = FixtureLib::F8;

	// Une structure du décor à laquelle le compte n'adhère pas
	const STRUCTURE_OUTSIDE = FixtureLib::F1;

	private \user\User $eUserInitial;
	private \user\User $eUser;

	/** Les structures où le compte adhère, triées */
	private array $members = [];

	public function init(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->eUser = \user\UserLib::getByEmail(self::EMAIL_USER, \user\User::getSelection());

	}

	public function tearDown(): void {

		\session\SessionLib::delete('remoteStructures');
		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	public function testWithoutBound(): void {

		if($this->connect() === FALSE) {
			return;
		}

		$this->assertEquals(NULL, \user\RemoteLoginLib::getRestrictedStructures(), 'aucune borne');
		$this->assertEquals($this->members, $this->getMembers(), 'toutes les adhésions');
		$this->assertEquals($this->members, $this->getStructures(), 'toutes les structures');

	}

	public function testPartialBound(): void {

		if($this->connect() === FALSE) {
			return;
		}

		\user\RemoteLoginLib::restrictStructures([self::STRUCTURE_FIRST, self::STRUCTURE_OUTSIDE]);

		$this->assertEquals([self::STRUCTURE_FIRST, self::STRUCTURE_OUTSIDE], \user\RemoteLoginLib::getRestrictedStructures(), 'la borne relue');
		$this->assertEquals([self::STRUCTURE_FIRST], $this->getMembers(), 'les adhésions bornées, sans celle que le compte n\'a pas');
		$this->assertEquals([self::STRUCTURE_FIRST], $this->getStructures(), 'les structures bornées');

		$this->assertTrue($this->read(self::STRUCTURE_FIRST)->canRead(), 'la structure de la borne se lit');
		$this->assertTrue($this->read(self::STRUCTURE_FIRST)->canManage(), 'et se gère');
		$this->assertFalse($this->read(self::STRUCTURE_SECOND)->canRead(), 'l\'autre adhésion ne se lit plus');
		$this->assertFalse($this->read(self::STRUCTURE_OUTSIDE)->canRead(), 'nommée par la borne, une structure sans adhésion ne s\'ouvre pas');

	}

	public function testEmptyBound(): void {

		if($this->connect() === FALSE) {
			return;
		}

		\user\RemoteLoginLib::restrictStructures([]);

		$this->assertEquals([], \user\RemoteLoginLib::getRestrictedStructures(), 'la borne vide relue');
		$this->assertEquals([], $this->getMembers(), 'aucune adhésion');
		$this->assertEquals([], $this->getStructures(), 'aucune structure');
		$this->assertFalse($this->read(self::STRUCTURE_FIRST)->canRead(), 'aucune lecture');

	}

	/**
	 * La borne s'applique après le mémo des adhésions : la retirer rend de nouveau toutes celles du compte.
	 */
	public function testBoundAfterCache(): void {

		if($this->connect() === FALSE) {
			return;
		}

		\user\RemoteLoginLib::restrictStructures([self::STRUCTURE_SECOND]);
		$this->assertEquals([self::STRUCTURE_SECOND], $this->getMembers(), 'bornée');

		\session\SessionLib::delete('remoteStructures');
		$this->assertEquals($this->members, $this->getMembers(), 'sans borne, le mémo rend tout');
		$this->assertEquals($this->members, $this->getStructures(), 'les structures aussi');

	}

	private function connect(): bool {

		if($this->assertDecorPresent($this->eUser->notEmpty(), 'le compte '.self::EMAIL_USER.' du décor') === FALSE) {
			return FALSE;
		}

		\user\ConnectionLib::setOnline($this->eUser);

		$this->members = array_keys(MemberLib::getActiveByUser($this->eUser)->getArrayCopy());
		sort($this->members);

		return $this->assertDecorPresent(
			in_array(self::STRUCTURE_FIRST, $this->members, TRUE) and
			in_array(self::STRUCTURE_SECOND, $this->members, TRUE) and
			in_array(self::STRUCTURE_OUTSIDE, $this->members, TRUE) === FALSE,
			'le compte '.self::EMAIL_USER.' membre de F6 et de F8, pas de F1'
		);

	}

	private function getMembers(): array {

		$members = array_keys(MemberLib::getOnline()->getArrayCopy());
		sort($members);

		return $members;

	}

	private function getStructures(): array {

		$structures = [];

		foreach(StructureLib::getOnline() as $cStructure) {
			foreach($cStructure as $eStructure) {
				$structures[] = $eStructure['id'];
			}
		}

		sort($structures);

		return $structures;

	}

	private function read(int $id): Structure {
		return StructureLib::getById($id);
	}

}
?>
