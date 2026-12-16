<?php
namespace block;

require_once __DIR__.'/OpenTypeFixture.php';

/**
 * L'admission par le type qui reçoit (`BlockLib::getTypesByParent()`), le point d'admission de tout le
 * moteur. Les scopes s'éprouvent sur les types du moteur et sur les parents de décor de
 * `OpenTypeFixture.php`, un corps qui admet les contenus (`BOX`), un corps qui admet aussi les conteneurs
 * (`PART`), et un parent à liste fixe dont l'enfant admet les contenus (`DECK`, comme un volet sous un
 * Accordéon). Rien ici n'écrit ni ne lit la base.
 *
 * Lancement : dev/test package=block file=BlockScope
 */
class BlockScopeTest extends \Test {

	const OWNER = \learning\BlockOwnerLib::LESSON;

	// Les types de l'objet que les cas proposent, conteneurs du moteur et parents de décor compris.
	const TYPES = [
		BlockTypeLib::TEXT,
		BlockTypeLib::SECTION,
		BlockTypeLib::CALLOUT,
		BlockTypeLib::STEPS,
		BlockTypeLib::ACCORDION,
		BlockTypeLib::TABS,
		BlockTypeLib::TABLE,
		\blockFixture\BlockTypeLib::BOX,
		\blockFixture\BlockTypeLib::PART,
		\blockFixture\BlockTypeLib::DECK,
	];

	/**
	 * Sans scope, un parent admet sa liste fixe, comme avant le scope : c'est ce que lisent aujourd'hui
	 * `Block::type.allowed` et les blocs à écrire de chaque « + ».
	 */
	public function testWithoutScopeTheFixedListStands(): void {

		foreach([BlockTypeLib::STEPS, BlockTypeLib::ACCORDION, BlockTypeLib::TABS, BlockTypeLib::FIGURE, BlockTypeLib::ANSWERS, BlockTypeLib::TEXT] as $type) {
			$this->assertEquals(BlockTypeLib::getChildren($type), BlockLib::getTypesByParent($type, self::TYPES), $type.' : sans scope, la liste fixe de getChildren()');
		}

		$this->assertEquals([\blockFixture\BlockTypeLib::BOX], BlockLib::getTypesByParent(\blockFixture\BlockTypeLib::DECK, self::TYPES), 'un parent à liste fixe garde sa liste, même quand son enfant admet les types de l\'objet');

	}

	public function testContentsLeaveContainersOut(): void {

		$this->assertEquals(
			[BlockTypeLib::TEXT, BlockTypeLib::STEPS, BlockTypeLib::TABLE],
			BlockLib::getTypesByParent(\blockFixture\BlockTypeLib::BOX, self::TYPES),
			'un corps de contenus admet les types de l\'objet qui ne sont pas des conteneurs, dans leur ordre'
		);

	}

	/**
	 * Un corps qui admet les conteneurs n'admet pas ceux qui en admettent eux-mêmes : une Section
	 * n'entre jamais dans une Section.
	 */
	public function testContainersLeaveTheirOwnKindOut(): void {

		$typesByParent = BlockLib::getTypesByParent(\blockFixture\BlockTypeLib::PART, self::TYPES);

		$this->assertEquals(
			[BlockTypeLib::TEXT, BlockTypeLib::CALLOUT, BlockTypeLib::STEPS, BlockTypeLib::ACCORDION, BlockTypeLib::TABS, BlockTypeLib::TABLE, \blockFixture\BlockTypeLib::BOX, \blockFixture\BlockTypeLib::DECK],
			$typesByParent,
			'un corps de conteneurs admet tout l\'objet, sauf les types qui admettent les conteneurs'
		);

		$this->assertFalse(in_array(\blockFixture\BlockTypeLib::PART, $typesByParent, TRUE), 'un corps de conteneurs ne s\'admet pas lui-même');
		$this->assertFalse(in_array(BlockTypeLib::SECTION, $typesByParent, TRUE), 'ni une Section, qui admet aussi les conteneurs');

		$this->assertEquals([BlockTypeLib::TEXT, BlockTypeLib::STEPS, BlockTypeLib::TABLE], BlockLib::getTypesByParent(BlockTypeLib::PANEL, self::TYPES), 'un volet n\'admet que des contenus');
		$this->assertEquals([BlockTypeLib::TEXT, BlockTypeLib::STEPS, BlockTypeLib::TABLE], BlockLib::getTypesByParent(BlockTypeLib::CALLOUT, self::TYPES), 'un Encadré non plus');
		$this->assertFalse(in_array(BlockTypeLib::SECTION, BlockLib::getTypesByParent(BlockTypeLib::SECTION, self::TYPES), TRUE), 'une Section n\'entre pas dans une Section');
		$this->assertTrue(in_array(BlockTypeLib::ACCORDION, BlockLib::getTypesByParent(BlockTypeLib::SECTION, self::TYPES), TRUE), 'un conteneur entre dans une Section');

	}

	/**
	 * Les blocs à écrire du « + » descendent d'un niveau : sous un parent à liste fixe de l'objet, un
	 * enfant qui admet les types de l'objet reçoit les siens, rangés sous `<entrée>-<type du parent>`.
	 */
	public function testNewBlocksReachTheSecondLevel(): void {

		$cBlockNew = BlockLib::getNew(self::OWNER, 0, [BlockTypeLib::TEXT, BlockTypeLib::CALLOUT, BlockTypeLib::STEPS, \blockFixture\BlockTypeLib::DECK]);

		$box = \blockFixture\BlockTypeLib::BOX;

		$this->assertTrue($cBlockNew->offsetExists($box.'-'.\blockFixture\BlockTypeLib::DECK), 'l\'enfant à liste fixe du parent de l\'objet a son bloc à écrire');
		$this->assertTrue($cBlockNew->offsetExists(BlockTypeLib::TEXT.'-'.$box), 'un contenu de l\'objet a son bloc à écrire sous l\'enfant qui admet les contenus');
		$this->assertTrue($cBlockNew->offsetExists(BlockTypeLib::STEPS.'-'.$box), 'les Étapes aussi');
		$this->assertFalse($cBlockNew->offsetExists(BlockTypeLib::CALLOUT.'-'.$box), 'un conteneur n\'a pas de bloc à écrire dans un corps de contenus');

		$eBlockNew = $cBlockNew[BlockTypeLib::TEXT.'-'.$box];

		$this->assertEquals([$box, BlockTypeLib::TEXT, BlockTypeLib::TEXT], [$eBlockNew['parentType'], $eBlockNew['type'], $eBlockNew['choice']], 'le bloc à écrire nomme son parent, son type et son entrée');

		$this->assertTrue($cBlockNew->offsetExists(BlockTypeLib::ITEM.'-'.BlockTypeLib::STEPS), 'l\'étape des Étapes garde le sien, au premier tour');

	}

	/**
	 * Les blocs à écrire des types de la leçon : les enfants des listes fixes, et dans chaque corps, ce
	 * qu'il admet.
	 */
	public function testEngineTypesKeepTheirNewBlocks(): void {

		$types = \learning\BlockOwnerLib::getTypes(self::OWNER);

		$keys = array_keys(BlockLib::getNew(self::OWNER, 0, $types)->getArrayCopy());

		foreach($types as $parentType) {
			foreach(BlockTypeLib::getChildren($parentType) as $type) {
				$this->assertTrue(in_array($type.'-'.$parentType, $keys, TRUE), $parentType.' : son enfant à liste fixe a son bloc à écrire');
			}
		}

		$this->assertTrue(in_array(BlockTypeLib::TEXT.'-'.BlockTypeLib::PANEL, $keys, TRUE), 'un Texte a son bloc à écrire dans un volet');
		$this->assertTrue(in_array(BlockTypeLib::ACCORDION.'-'.BlockTypeLib::SECTION, $keys, TRUE), 'un Accordéon a le sien dans une Section');
		$this->assertFalse(in_array(BlockTypeLib::SECTION.'-'.BlockTypeLib::SECTION, $keys, TRUE), 'une Section n\'en a pas dans une Section');
		$this->assertFalse(in_array(BlockTypeLib::ACCORDION.'-'.BlockTypeLib::CALLOUT, $keys, TRUE), 'un conteneur n\'en a pas dans un Encadré');

	}

}
?>
