<?php
namespace block;

/**
 * Ce que l'éditeur pose sur une liste d'étapes et sur le corps d'une Section pour ses gestes depuis le
 * plan (`BlockLib::fillEditor()`) : le numéro d'une étape, la place d'une sous-étape, le dernier élément
 * d'une étape, après lequel une étape ou une sous-étape neuve se pose, et les entrées d'un « + » de corps,
 * que `isOrdered()` borne à leur place. Les arbres sont montés en mémoire : rien ici n'écrit ni ne lit
 * la base.
 *
 * Lancement : dev/test package=block file=BlockPlanSteps
 */
class BlockPlanStepsTest extends \Test {

	const OWNER = \learning\BlockOwnerLib::LESSON;

	const TYPES = [
		BlockTypeLib::SECTION,
		BlockTypeLib::TEXT,
		BlockTypeLib::STEPS,
	];

	public function testStepsAreNumberedWithTheirEnd(): void {

		$eBlockSteps = $this->getBlock(1, BlockTypeLib::STEPS, 0, children: [
			$this->getBlock(10, BlockTypeLib::ITEM, 0, title: 'Le nom'),
			$this->getBlock(11, BlockTypeLib::ITEM, 1, title: 'L\'icône'),
			$this->getBlock(12, BlockTypeLib::SUBSTEP, 2, content: '<p>Un <b>arceau</b></p>'),
			$this->getBlock(13, BlockTypeLib::SUBSTEP, 3, content: '<p>Un demi-arceau</p>'),
			$this->getBlock(14, BlockTypeLib::ITEM, 4, title: 'Le badge'),
		]);

		BlockLib::fillEditor($eBlockSteps, self::TYPES);

		$cBlock = $eBlockSteps['cBlock'];

		$this->assertEquals([1, 2, 2, 2, 3], array_values($cBlock->getColumn('stepNumber')), 'une sous-étape porte le numéro de son étape');
		$this->assertEquals([10, 13, 13, 13, 14], array_values($cBlock->getColumn('stepEnd')), 'une étape finit à sa dernière sous-étape, ou à elle-même');
		$this->assertEquals([0, 1], [$cBlock[12]['substepIndex'], $cBlock[13]['substepIndex']], 'une sous-étape a son rang sous son étape, « a. » au rang 0');
		$this->assertEquals(2, $cBlock[11]['substepCount'], 'une étape compte ses sous-étapes');
		$this->assertEquals(0, $cBlock[14]['substepCount'], 'une étape sans sous-étape n\'en compte aucune');
		$this->assertEquals('Un arceau', $cBlock[12]['planName'], 'une sous-étape se nomme au plan par son texte lu, sans balise');

	}

	/**
	 * Une Section mêle contenus et Sous-sections dans n'importe quel ordre : chaque « + » de son corps
	 * offre l'un et l'autre. Le « + » qui termine le corps d'une Sous-section offre aussi une Sous-section,
	 * qui naît à côté d'elle (`BlockUi::getInsert()`).
	 */
	public function testSubsectionIsOfferedWhereTheBodyAdmitsIt(): void {

		$eBlockSection = $this->getBlock(2, BlockTypeLib::SECTION, 0, title: 'Partie', children: [
			$this->getBlock(20, BlockTypeLib::TEXT, 0, content: '<p>Un</p>'),
			$this->getBlock(21, BlockTypeLib::TEXT, 1, content: '<p>Deux</p>'),
			$this->getBlock(22, BlockTypeLib::SUBSECTION, 2, title: 'Sous-partie'),
		]);

		BlockLib::fillEditor($eBlockSection, self::TYPES);

		$cBlock = $eBlockSection['cBlock'];

		$this->assertTrue(array_key_exists(BlockTypeLib::SUBSECTION, $eBlockSection['childChoices']), 'le « + » de tête, avant deux textes, propose une Sous-section');
		$this->assertTrue(array_key_exists(BlockTypeLib::SUBSECTION, $cBlock[20]['choices']), 'entre deux textes aussi');
		$this->assertTrue(array_key_exists(BlockTypeLib::TEXT, $cBlock[22]['choices']), 'après une Sous-section, un texte s\'offre');
		$this->assertTrue(array_key_exists(BlockTypeLib::SUBSECTION, $cBlock[22]['childChoices']), 'le « + » qui termine la Sous-section offre la suivante');
		$this->assertTrue(array_key_exists(BlockTypeLib::TEXT, $cBlock[22]['childChoices']), 'et ses contenus');

		$eBlockEmpty = $this->getBlock(3, BlockTypeLib::SECTION, 1, title: 'Vide');

		BlockLib::fillEditor($eBlockEmpty, self::TYPES);

		$this->assertTrue(array_key_exists(BlockTypeLib::SUBSECTION, $eBlockEmpty['childChoices']), 'un corps vide propose la première Sous-section');

	}

	private function getBlock(int $id, string $type, int $position, ?string $title = NULL, ?string $content = NULL, array $children = []): Block {

		$cBlock = new \Collection();

		foreach($children as $eBlockChild) {
			$cBlock[$eBlockChild['id']] = $eBlockChild;
		}

		return new Block([
			'id' => $id,
			'owner' => self::OWNER,
			'reference' => 1,
			'type' => $type,
			'variant' => NULL,
			'position' => $position,
			'title' => $title,
			'content' => $content,
			'cBlock' => $cBlock,
		]);

	}

}
?>
