<?php
namespace block;

require_once __DIR__.'/BlockDecor.t.php';

/**
 * La place de la barre horizontale : au premier niveau seulement, entre deux Sections, avant la
 * première ou après la dernière, jamais dans un corps. Le serveur (`getTypesByParent()`), le « + »
 * de l'éditeur (`fillEditor()`) et la lecture (`BlockUi::render()`) en disent la même chose.
 *
 * Lancement : dev/test package=block file=BlockDividerPlace
 */
class BlockDividerPlaceTest extends BlockDecorTest {

	public function testNoBodyAdmitsDivider(): void {

		$types = \learning\BlockOwnerLib::getTypes(self::OWNER);

		$this->assertTrue(in_array(BlockTypeLib::DIVIDER, $types, TRUE), 'proposée au premier niveau d\'une leçon');

		foreach([BlockTypeLib::SECTION, BlockTypeLib::SUBSECTION, BlockTypeLib::PANEL, BlockTypeLib::CALLOUT] as $parentType) {
			$this->assertFalse(in_array(BlockTypeLib::DIVIDER, BlockLib::getTypesByParent($parentType, $types), TRUE), 'refusée sous '.$parentType);
		}

	}

	public function testBetweenSections(): void {

		$eLesson = $this->createLesson();

		$types = \learning\BlockOwnerLib::getTypes(self::OWNER);
		$section = ['settings' => BlockTypeLib::getDefaultSettings(BlockTypeLib::SECTION)];
		$getFails = fn(\FailWatch $fw) => array_map(fn(array $fail) => $fail[1], $fw->get());

		$eBlockFirst = $this->addBlock($eLesson, BlockTypeLib::SECTION, 'Première', NULL, new Block(), $section);
		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Dans la première</p></main>', $eBlockFirst);

		$fw = new \FailWatch();
		$eBlockDivider = $this->addBlock($eLesson, BlockTypeLib::DIVIDER, NULL, NULL);
		$this->assertEquals([], $getFails($fw), 'une barre suit une Section au premier niveau');

		$eBlockSecond = $this->addBlock($eLesson, BlockTypeLib::SECTION, 'Seconde', NULL, new Block(), $section);
		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Dans la seconde</p></main>', $eBlockSecond);

		$fw = new \FailWatch();
		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Après</p></main>');
		$this->assertEquals([], $getFails($fw), 'un Texte de premier niveau suit une Section');

		$fw = new \FailWatch();
		BlockLib::move($this->reload($eBlockDivider), $eBlockSecond, $types);
		$this->assertEquals(['Block::parent.place'], $getFails($fw), 'une barre n\'entre pas dans une Section');

		$this->assertEquals(
			[BlockTypeLib::SECTION, BlockTypeLib::DIVIDER, BlockTypeLib::SECTION, BlockTypeLib::TEXT],
			array_values(BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id'])->getColumn('type')),
			'la barre est restée entre les deux'
		);

		// Le « + » de chaque bloc de premier niveau offre tout le premier niveau, et aucun corps la barre.
		$cBlock = BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id']);

		foreach($cBlock as $eBlock) {
			BlockLib::fillEditor($eBlock, $types);
		}

		foreach($cBlock as $eBlock) {
			$this->assertEquals(array_keys(BlockLib::getChoices($types)), array_keys($eBlock['choices']), 'le « + » sous '.$eBlock['type']);
			$this->assertFalse(array_key_exists(BlockTypeLib::DIVIDER, $eBlock['childChoices']), 'le « + » du corps de '.$eBlock['type']);
		}

		// À la lecture, la barre ferme la Section du dessus.
		$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.new BlockUi()->render(BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id'])), LIBXML_NOERROR);
		$this->assertTrue($document->querySelector('body > .block-list > section.block-section + hr.block-divider + section.block-section') !== NULL, 'la barre se lit entre deux sections, hors de chacune');

	}

	/**
	 * Une barre restée dans une Section, posée avant ce lot, en sort par « Déplacer vers » le premier
	 * niveau : elle se range juste après la Section qui la portait.
	 */
	public function testMoveOutOfSection(): void {

		$eLesson = $this->createLesson();

		$types = \learning\BlockOwnerLib::getTypes(self::OWNER);
		$section = ['settings' => BlockTypeLib::getDefaultSettings(BlockTypeLib::SECTION)];

		$eBlockIntro = $this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Intro</p></main>');
		$eBlockFirst = $this->addBlock($eLesson, BlockTypeLib::SECTION, 'Première', NULL, new Block(), $section);
		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Dans la première</p></main>', $eBlockFirst);
		$eBlockDivider = $this->addBlock($eLesson, BlockTypeLib::DIVIDER, NULL, NULL, $eBlockFirst);
		$this->addBlock($eLesson, BlockTypeLib::SECTION, 'Seconde', NULL, new Block(), $section);

		$fw = new \FailWatch();
		BlockLib::move($this->reload($eBlockDivider), new Block(), $types);
		$this->assertEquals([], array_map(fn(array $fail) => $fail[1], $fw->get()), 'le premier niveau la reçoit');

		$this->assertEquals(
			[BlockTypeLib::TEXT, BlockTypeLib::SECTION, BlockTypeLib::DIVIDER, BlockTypeLib::SECTION],
			array_values(BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id'])->getColumn('type')),
			'juste après la Section qui la portait'
		);
		$this->assertEquals([0, 1, 2, 3], $this->getPositions($eLesson), 'rangs contigus');
		$this->assertEquals(['Dans la première'], $this->getTextsOf(BlockLib::getWithChildren($eBlockFirst['id'])['cBlock']), 'la Section garde le reste de son corps');

		// Avant la première Section, le « + » d'un bloc offre tout le premier niveau.
		$eBlockIntro = BlockLib::getWithChildren($eBlockIntro['id']);
		BlockLib::fillEditor($eBlockIntro, $types);
		$this->assertTrue(array_key_exists(BlockTypeLib::TEXT, $eBlockIntro['choices']), 'avant toute Section, tout se pose');

	}

}
?>
