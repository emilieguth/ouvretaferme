<?php
namespace block;

require_once __DIR__.'/BlockDecor.t.php';

/**
 * Le critère de la reprise des blocs en conteneurs (`BlockLib::getObjectsToConvert()`) : chacune des
 * trois formes d'avant désigne son objet, une leçon qui n'en porte aucune n'est pas désignée, et une
 * leçon qui en porte plusieurs ne l'est qu'une fois. Chaque cas monte ses leçons dans la transaction de
 * la méthode (`BlockDecorTest`) : leurs blocs sont les seuls de leur objet, et la dev porte peut-être ces
 * formes dans d'autres leçons, que le cas ne regarde pas.
 *
 * Lancement : dev/test package=block file=BlockConvert
 */
class BlockConvertTest extends BlockDecorTest {

	public function testItemUnderAccordionOrTabs(): void {

		foreach([BlockTypeLib::ACCORDION, BlockTypeLib::TABS] as $type) {

			$eLesson = $this->createLesson();

			$eBlockParent = $this->insertFormer($eLesson, $type, NULL, NULL);
			$this->insertFormer($eLesson, BlockTypeLib::ITEM, 'Volet', '<main><p>Texte du volet</p></main>', $eBlockParent);

			$this->assertTrue($this->isToConvert($eLesson), $type.' et son volet');

		}

	}

	public function testCalloutWithContent(): void {

		$eLesson = $this->createLesson();

		$this->insertFormer($eLesson, BlockTypeLib::CALLOUT, NULL, '<main><p>Attention</p></main>', variant: BlockTypeLib::INFO);

		$this->assertTrue($this->isToConvert($eLesson), 'un Encadré qui porte un texte');

	}

	public function testTopLevelBlockAfterSection(): void {

		$eLesson = $this->createLesson();

		$this->insertFormer($eLesson, BlockTypeLib::SECTION, 'Partie', NULL);
		$this->insertFormer($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Suite</p></main>');

		$this->assertTrue($this->isToConvert($eLesson), 'un Texte qui suit une Section sans variante');

	}

	/**
	 * Depuis que contenus et Sections se mêlent, un bloc de premier niveau suit une Section exprès : la
	 * reprise, rejouée par `data/upgrade`, ne le désigne pas, et ne range sous une Section que ce qui suit
	 * une Section d'avant, sans variante.
	 */
	public function testTopLevelBlockAfterSectionWithVariant(): void {

		$eLesson = $this->createLesson();

		$section = ['settings' => BlockTypeLib::getDefaultSettings(BlockTypeLib::SECTION)];

		$this->addBlock($eLesson, BlockTypeLib::SECTION, 'Partie', NULL, new Block(), $section);
		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Après</p></main>');

		$this->assertFalse($this->isToConvert($eLesson), 'un Texte qui suit une Section écrite par l\'éditeur');

		$eLessonMixed = $this->createLesson();

		$eBlockFormer = $this->insertFormer($eLessonMixed, BlockTypeLib::SECTION, 'Ancienne', NULL);
		$this->insertFormer($eLessonMixed, BlockTypeLib::TEXT, NULL, '<main><p>Dans l\'ancienne</p></main>');
		$this->insertFormer($eLessonMixed, BlockTypeLib::SECTION, 'Neuve', NULL, variant: BlockTypeLib::CARD);
		$this->insertFormer($eLessonMixed, BlockTypeLib::TEXT, NULL, '<main><p>Après la neuve</p></main>');

		BlockLib::convertToContainers(self::OWNER, $eLessonMixed['id']);

		$this->assertEquals(['Dans l\'ancienne'], $this->getTextsOf(BlockLib::getWithChildren($eBlockFormer['id'])['cBlock']), 'la Section d\'avant prend ce qui la suit');
		$this->assertEquals(
			[BlockTypeLib::SECTION, BlockTypeLib::SECTION, BlockTypeLib::TEXT],
			array_values(BlockLib::getByOwnerAndReference(self::OWNER, $eLessonMixed['id'])->getColumn('type')),
			'le Texte qui suit la Section à variante reste au premier niveau'
		);
		$this->assertEquals([0, 1, 2], $this->getPositions($eLessonMixed), 'rangs contigus');
		$this->assertFalse($this->isToConvert($eLessonMixed), 'reprise, la leçon ne l\'est plus');

	}

	public function testLessonWithoutFormerShape(): void {

		$eLesson = $this->createLesson();

		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Introduction</p></main>');
		$this->addBlock($eLesson, BlockTypeLib::CALLOUT, 'Encadré sans texte', NULL);
		$eBlockSteps = $this->addBlock($eLesson, BlockTypeLib::STEPS, 'Étape 1', '<main><p>Étape</p></main>');
		$this->addBlock($eLesson, BlockTypeLib::SECTION, 'Partie 1', NULL);
		$this->addBlock($eLesson, BlockTypeLib::SECTION, 'Partie 2', NULL);

		// Les étapes se rangent dans leur fratrie : la cinquième prend le rang 4, au-delà de celui de la
		// première Section (3), et ne doit pas passer pour un bloc de premier niveau qui la suit.
		foreach([2, 3, 4, 5] as $step) {
			$this->addBlock($eLesson, BlockTypeLib::ITEM, 'Étape '.$step, '<main><p>Étape</p></main>', $eBlockSteps);
		}

		$this->assertEquals(4, Block::model()->whereParent($eBlockSteps)->getValue(new \Sql('MAX(position)', 'int')), 'une étape au rang 4');

		$this->assertFalse($this->isToConvert($eLesson), 'des blocs avant la première Section, un Encadré sans texte, des étapes au-delà du rang de la Section, puis des Sections seules');

		$eLessonEmpty = $this->createLesson();

		$this->assertFalse($this->isToConvert($eLessonEmpty), 'une leçon sans bloc');

	}

	public function testLessonWithSeveralShapesComesOnce(): void {

		$eLesson = $this->createLesson();

		$this->insertFormer($eLesson, BlockTypeLib::SECTION, 'Partie', NULL);
		$eBlockAccordion = $this->insertFormer($eLesson, BlockTypeLib::ACCORDION, NULL, NULL);
		$this->insertFormer($eLesson, BlockTypeLib::ITEM, 'Volet', '<main><p>Texte du volet</p></main>', $eBlockAccordion);
		$this->insertFormer($eLesson, BlockTypeLib::CALLOUT, NULL, '<main><p>Attention</p></main>', variant: BlockTypeLib::INFO);

		$objects = BlockLib::getObjectsToConvert();

		$this->assertEquals(1, count(array_filter($objects, fn(array $object) => $object === [self::OWNER, $eLesson['id']])), 'une paire pour trois formes');

		$sorted = $objects;
		usort($sorted, fn(array $a, array $b) => $a <=> $b);

		$this->assertEquals($sorted, $objects, 'rangées par usage puis par objet');
		$this->assertEquals(count($objects), count(array_unique(array_map(fn(array $object) => $object[0].' '.$object[1], $objects))), 'sans doublon');

	}

	private function isToConvert(\learning\Lesson $eLesson): bool {
		return in_array([self::OWNER, $eLesson['id']], BlockLib::getObjectsToConvert(), TRUE);
	}

}
?>
