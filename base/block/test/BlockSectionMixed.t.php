<?php
namespace block;

require_once __DIR__.'/BlockDecor.t.php';

/**
 * Sections et contenus mêlés (décidé le 2026-11-13) : au premier niveau comme dans une Section, un
 * contenu ou un conteneur suit une Section ou une Sous-section et la précède, dans n'importe quel
 * ordre. La création, l'échange, le rangement du premier niveau, le plan, « Déplacer vers » et le
 * « + » de l'éditeur l'admettent tous, et la lecture rend ce qui suit une Section hors d'elle.
 * Ce qui reste refusé : une Section dans une Section, une Sous-section hors d'une Section, une barre
 * dans un corps (`BlockDividerPlace`).
 *
 * Lancement : dev/test package=block file=BlockSectionMixed
 */
class BlockSectionMixedTest extends BlockDecorTest {

	public function testTopLevelAroundSections(): void {

		$eLesson = $this->createLesson();

		$types = \learning\BlockOwnerLib::getTypes(self::OWNER);
		$getFails = fn(\FailWatch $fw) => array_map(fn(array $fail) => $fail[1], $fw->get());
		$getTypes = fn() => array_values(BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id'])->getColumn('type'));

		$eBlockSection = $this->addBlock($eLesson, BlockTypeLib::SECTION, 'Partie', NULL, new Block(), ['settings' => BlockTypeLib::getDefaultSettings(BlockTypeLib::SECTION)]);
		$eBlockInside = $this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Dedans</p></main>', $eBlockSection);

		$fw = new \FailWatch();
		$eBlockAfter = $this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Après</p></main>');
		$eBlockCallout = $this->addBlock($eLesson, BlockTypeLib::CALLOUT, 'Encadré', '<main><p>Note</p></main>');
		$this->assertEquals([], $getFails($fw), 'un Texte et un Encadré suivent une Section au premier niveau');
		$this->assertEquals([BlockTypeLib::SECTION, BlockTypeLib::TEXT, BlockTypeLib::CALLOUT], $getTypes(), 'hors d\'elle, à sa suite');

		$fw = new \FailWatch();
		BlockLib::incrementPosition($this->reload($eBlockAfter), -1);
		$this->assertEquals([], $getFails($fw), 'le Texte passe avant la Section');
		$this->assertEquals([BlockTypeLib::TEXT, BlockTypeLib::SECTION, BlockTypeLib::CALLOUT], $getTypes(), 'échangés');

		$fw = new \FailWatch();
		BlockLib::updatePositions(self::OWNER, $eLesson['id'], [$eBlockCallout['id'], $eBlockSection['id'], $eBlockAfter['id']]);
		$this->assertEquals([], $getFails($fw), 'le premier niveau se range dans n\'importe quel ordre');
		$this->assertEquals([BlockTypeLib::CALLOUT, BlockTypeLib::SECTION, BlockTypeLib::TEXT], $getTypes(), 'rangé');

		$fw = new \FailWatch();
		BlockLib::move($this->reload($eBlockInside), new Block(), $types);
		$this->assertEquals([], $getFails($fw), '« Déplacer vers » le premier niveau sort un bloc de sa Section');
		$this->assertEquals([BlockTypeLib::CALLOUT, BlockTypeLib::SECTION, BlockTypeLib::TEXT, BlockTypeLib::TEXT], $getTypes(), 'juste après elle');
		$this->assertEquals([0, 1, 2, 3], $this->getPositions($eLesson), 'rangs contigus');

		// Le « + » de chaque bloc de premier niveau, une Section comprise, offre tout le premier niveau.
		$cBlock = BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id']);

		foreach($cBlock as $eBlock) {
			BlockLib::fillEditor($eBlock, $types);
		}

		foreach($cBlock as $eBlock) {
			$this->assertEquals(array_keys(BlockLib::getChoices($types)), array_keys($eBlock['choices']), 'le « + » après '.$eBlock['type']);
		}

		// À la lecture, ce qui suit la Section se lit hors d'elle.
		$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.new BlockUi()->render(BlockLib::getReadable(self::OWNER, $eLesson['id'])), LIBXML_NOERROR);

		$this->assertEquals(1, $document->querySelectorAll('section.block-section')->length, 'une seule section');
		$this->assertEquals(0, $document->querySelectorAll('section.block-section .block-list > *')->length, 'vide, puisque son Texte en est sorti');

	}

	public function testContentsAndSubsectionsInASection(): void {

		$eLesson = $this->createLesson();

		$types = \learning\BlockOwnerLib::getTypes(self::OWNER);
		$getFails = fn(\FailWatch $fw) => array_map(fn(array $fail) => $fail[1], $fw->get());

		$eBlockSection = $this->addBlock($eLesson, BlockTypeLib::SECTION, 'Partie', NULL, new Block(), ['settings' => BlockTypeLib::getDefaultSettings(BlockTypeLib::SECTION)]);
		$eBlockSubsection = $this->addBlock($eLesson, BlockTypeLib::SUBSECTION, 'Première', NULL, $eBlockSection);
		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Dans la première</p></main>', $eBlockSubsection);

		$fw = new \FailWatch();
		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Fin de partie</p></main>', $eBlockSection);
		$this->assertEquals([], $getFails($fw), 'un contenu suit la Sous-section, à la fin de la Section');

		// L'entrée Sous-section du « + » qui termine la première la pose juste après elle, dans la Section.
		$fw = new \FailWatch();
		$this->addBlock($eLesson, BlockTypeLib::SUBSECTION, 'Seconde', NULL, $eBlockSection, ['eBlockAfter' => $this->reload($eBlockSubsection)]);
		$this->assertEquals([], $getFails($fw), 'une Sous-section suit une Sous-section');

		$this->assertEquals(
			[BlockTypeLib::SUBSECTION, BlockTypeLib::SUBSECTION, BlockTypeLib::TEXT],
			array_values(BlockLib::getWithChildren($eBlockSection['id'])['cBlock']->getColumn('type')),
			'la seconde juste après la première, le contenu à la fin'
		);

		// Le « + » qui termine le corps d'une Sous-section offre ses contenus et une Sous-section ; celui d'un
		// corps de Section, contenus et Sous-sections mêlés.
		$eBlockTree = BlockLib::getWithChildren($eBlockSection['id']);
		BlockLib::fillEditor($eBlockTree, $types);

		$eBlockFirst = $eBlockTree['cBlock'][$eBlockSubsection['id']];

		$this->assertTrue(array_key_exists(BlockTypeLib::SUBSECTION, $eBlockFirst['childChoices']), 'le « + » du corps de la Sous-section offre une Sous-section');
		$this->assertTrue(array_key_exists(BlockTypeLib::SUBSECTION, $eBlockFirst['cBlock']->first()['choices']), 'celui de son dernier bloc aussi');
		$this->assertTrue(array_key_exists(BlockTypeLib::TEXT, $eBlockFirst['childChoices']), 'et ses contenus');
		$this->assertFalse(array_key_exists(BlockTypeLib::SECTION, $eBlockFirst['childChoices']), 'jamais une Section');

		foreach($eBlockTree['cBlock'] as $eBlockChild) {
			$this->assertTrue(array_key_exists(BlockTypeLib::TEXT, $eBlockChild['choices']) and array_key_exists(BlockTypeLib::SUBSECTION, $eBlockChild['choices']), 'après '.$eBlockChild['type'].', contenu et Sous-section');
		}

		// L'entrée Sous-section d'un « + » de ce corps ne pose sa Sous-section à côté de celle-ci que si le
		// « + » la désigne (`data-block-insert-sibling`, `BlockEditor.fillMenu()`) : un Encadré en dernier
		// compris, qui a son propre corps.
		$this->addBlock($eLesson, BlockTypeLib::CALLOUT, 'Note', '<main><p>Dans la note</p></main>', $eBlockSubsection);

		$eBlockTree = BlockLib::getWithChildren($eBlockSection['id']);
		BlockLib::fillEditor($eBlockTree, $types);

		$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.new BlockUi()->getItem($eBlockTree), LIBXML_NOERROR);

		foreach($document->querySelectorAll('#block-'.$eBlockSubsection['id'].' > [data-block-body] .block-insert') as $insert) {
			if(str_contains($insert->getAttribute('data-block-choices'), BlockTypeLib::SUBSECTION)) {
				$this->assertEquals((string)$eBlockSubsection['id'], $insert->getAttribute('data-block-insert-sibling'), 'un « + » du corps qui offre une Sous-section désigne la sienne');
			}
		}

		$this->assertFalse(in_array(BlockTypeLib::SECTION, BlockLib::getTypesByParent(BlockTypeLib::SECTION, $types), TRUE), 'une Section n\'entre toujours pas dans une Section');

	}

}
?>
