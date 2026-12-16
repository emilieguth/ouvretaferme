<?php
namespace block;

require_once __DIR__.'/BlockDecor.t.php';

/**
 * Une Section écrite avant son fond et la forme de son surtitre, telle que la production les garde
 * jusqu'au passage de leurs reprises (`migration/2026-11-12-block-section-fond`,
 * `2026-11-13-block-section-surtitre`) : les entrées de lecture la rendent en carte et en texte
 * (`BlockLib::fillFormerSections()`), sans rien écrire, et la copie d'un objet comme la reprise des
 * conteneurs la voient encore telle qu'elle est en base.
 *
 * Lancement : dev/test package=block file=BlockFormerSection
 */
class BlockFormerSectionTest extends BlockDecorTest {

	public function testFormerSectionReads(): void {

		$eLesson = $this->createLesson();

		$eBlockSection = $this->insertFormer($eLesson, BlockTypeLib::SECTION, 'Partie', NULL);
		$this->insertFormer($eLesson, BlockTypeLib::TEXT, NULL, '<p>Après</p>');

		// Hors build() et hors BlockLib, dispense des tests : le réglage d'une Section d'avant la forme du
		// surtitre, que `castSection()` complète désormais à toute écriture.
		Block::model()->update($eBlockSection, ['settings' => ['kicker' => 'Avant']]);

		$check = function(Block $eBlock, string $entry): void {
			$this->assertEquals(BlockTypeLib::CARD, $eBlock['variant'], $entry.' : la carte');
			$this->assertEquals(['kicker' => 'Avant', 'kickerStyle' => BlockTypeLib::KICKER_TEXT], $eBlock['settings'], $entry.' : le surtitre gardé, en texte');
		};

		$check(BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id'])->first(), 'getByOwnerAndReference()');
		$check(BlockLib::getReadable(self::OWNER, $eLesson['id'])->first(), 'getReadable()');
		$check(BlockLib::getReadableReferences(self::OWNER, [$eLesson['id']])[$eLesson['id']]->first(), 'getReadableReferences()');
		$check(BlockLib::getWithChildren($eBlockSection['id']), 'getWithChildren()');

		$this->assertTrue(is_string(new BlockUi()->render(BlockLib::getReadable(self::OWNER, $eLesson['id']))), 'la lecture se rend sans lever');

		$eBlockStored = Block::model()
			->select(['variant', 'settings'])
			->whereId($eBlockSection['id'])
			->get();

		$this->assertEquals(NULL, $eBlockStored['variant'], 'rien n\'est écrit : la variante reste vide en base');
		$this->assertEquals(['kicker' => 'Avant'], $eBlockStored['settings'], 'ni le réglage');

		$this->assertTrue(in_array([self::OWNER, $eLesson['id']], BlockLib::getObjectsToConvert(), TRUE), 'la reprise des conteneurs reconnaît toujours la Section d\'avant');

	}

	/**
	 * La copie d'un objet recopie la base : la Section copiée reste d'avant, et sa reprise la prendra.
	 */
	public function testFormerSectionCopy(): void {

		$eLesson = $this->createLesson();
		$eLessonCopy = $this->createLesson();

		$this->insertFormer($eLesson, BlockTypeLib::SECTION, 'Partie', NULL);
		$this->insertFormer($eLesson, BlockTypeLib::TEXT, NULL, '<p>Après</p>');

		BlockLib::duplicateByOwnerAndReference(self::OWNER, $eLesson['id'], $eLessonCopy['id']);

		$eBlockCopy = Block::model()
			->select(['variant'])
			->whereOwner(self::OWNER)
			->whereReference($eLessonCopy['id'])
			->whereType(BlockTypeLib::SECTION)
			->get();

		$this->assertTrue($eBlockCopy->notEmpty(), 'la Section est copiée');
		$this->assertEquals(NULL, $eBlockCopy['variant'], 'sans variante, comme sa source');
		$this->assertTrue(in_array([self::OWNER, $eLessonCopy['id']], BlockLib::getObjectsToConvert(), TRUE), 'la copie reste à reprendre');

	}

	/**
	 * Un bloc construit à la main sans réglage reçoit celui d'un bloc neuf de son type.
	 */
	public function testCreateSetsDefaultSettings(): void {

		$eLesson = $this->createLesson();

		$eBlockSection = $this->addBlock($eLesson, BlockTypeLib::SECTION, 'Partie', NULL);

		$eBlockStored = Block::model()
			->select(['variant', 'settings'])
			->whereId($eBlockSection['id'])
			->get();

		$this->assertEquals(BlockTypeLib::CARD, $eBlockStored['variant'], 'la variante d\'un bloc neuf');
		$this->assertEquals(BlockTypeLib::getDefaultSettings(BlockTypeLib::SECTION), $eBlockStored['settings'], 'et son réglage');

	}

}
?>
