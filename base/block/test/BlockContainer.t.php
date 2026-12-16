<?php
namespace block;

require_once __DIR__.'/BlockDecor.t.php';

/**
 * Les conteneurs : la naissance récursive (`BlockLib::create()`), la reprise des formes d'avant
 * (`convertToContainers()`), le déplacement (`move()`), le rangement depuis le plan (`updateTree()`), étapes
 * comprises, une
 * Section retirée qui garde ses blocs, un volet vidé qui reste.
 *
 * Lancement : dev/test package=block file=BlockContainer
 */
class BlockContainerTest extends BlockDecorTest {

	public function testAccordionIsBornWithPanelAndText(): void {

		$eLesson = $this->createLesson();

		$eBlockAccordion = $this->addBlock($eLesson, BlockTypeLib::ACCORDION, 'Volet', '<main><p>Texte</p></main>');

		$eBlockPanel = BlockLib::getWithChildren($eBlockAccordion['id'])['cBlock']->first();

		$this->assertEquals([BlockTypeLib::PANEL, 'Volet', NULL], [$eBlockPanel['type'], $eBlockPanel['title'], $eBlockPanel['content']], 'l\'Accordéon naît avec un volet titré, sans texte');
		$this->assertEquals(['Texte'], $this->getTextsOf($eBlockPanel['cBlock']), 'le volet naît avec un Texte qui porte le texte posté');

	}

	public function testEmptiedPanelStays(): void {

		$eLesson = $this->createLesson();

		$eBlockAccordion = $this->addBlock($eLesson, BlockTypeLib::ACCORDION, 'Volet', '<main><p>Texte</p></main>');
		$eBlockPanel = BlockLib::getWithChildren($eBlockAccordion['id'])['cBlock']->first();

		BlockLib::delete($this->reload($eBlockPanel['cBlock']->first()));

		$this->assertTrue($this->reload($eBlockPanel)->notEmpty(), 'un volet vidé reste, prêt à recevoir');

		BlockLib::delete($this->reload($eBlockPanel));

		$this->assertTrue($this->reload($eBlockAccordion)->empty(), 'le dernier volet retiré emporte l\'Accordéon');

	}

	public function testConversionTakesFormerShapesOnce(): void {

		$eLesson = $this->createLesson();

		$this->insertFormer($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Intro</p></main>');
		$eBlockSection = $this->insertFormer($eLesson, BlockTypeLib::SECTION, 'Partie', NULL);
		$eBlockAccordion = $this->insertFormer($eLesson, BlockTypeLib::ACCORDION, NULL, NULL);
		$eBlockItem = $this->insertFormer($eLesson, BlockTypeLib::ITEM, 'Volet', '<main><p>Texte du volet</p></main>', $eBlockAccordion);
		$eBlockCallout = $this->insertFormer($eLesson, BlockTypeLib::CALLOUT, 'Attention', '<main><p>Prudence</p></main>', variant: BlockTypeLib::WARNING);

		BlockLib::convertToContainers(self::OWNER, $eLesson['id']);

		$this->assertEquals([BlockTypeLib::TEXT, BlockTypeLib::SECTION], array_values(BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id'])->getColumn('type')), 'au premier niveau, l\'introduction puis la Section');
		$this->assertEquals([0, 1], $this->getPositions($eLesson), 'rangs contigus');

		$eBlockSectionRead = BlockLib::getWithChildren($eBlockSection['id']);
		$this->assertEquals([$eBlockAccordion['id'], $eBlockCallout['id']], array_values($eBlockSectionRead['cBlock']->getIds()), 'les blocs qui suivaient la Section sont à elle, dans leur ordre');

		$eBlockPanel = $this->reload($eBlockItem);
		$this->assertEquals([BlockTypeLib::PANEL, BlockTypeLib::PLAIN, NULL], [$eBlockPanel['type'], $eBlockPanel['variant'], $eBlockPanel['content']], 'le volet d\'avant devient un volet sans sorte, sans texte');
		$this->assertEquals(['Texte du volet'], $this->getTextsOf(BlockLib::getWithChildren($eBlockItem['id'])['cBlock']), 'son texte est dans un Texte');
		$this->assertEquals(['Prudence'], $this->getTextsOf(BlockLib::getWithChildren($eBlockCallout['id'])['cBlock']), 'le texte de l\'Encadré est dans un Texte');
		$this->assertEquals('Attention', $this->reload($eBlockCallout)['title'], 'l\'Encadré garde son titre');

		$count = $this->countBlocks($eLesson);

		BlockLib::convertToContainers(self::OWNER, $eLesson['id']);

		$this->assertEquals($count, $this->countBlocks($eLesson), 'rejouée, la reprise ne change rien');
		$this->assertFalse(in_array([self::OWNER, $eLesson['id']], BlockLib::getObjectsToConvert(), TRUE), 'la leçon n\'est plus à reprendre');

	}

	public function testSectionRemovedKeepsItsBlocks(): void {

		$eLesson = $this->createLesson();

		$eBlockFirst = $this->addBlock($eLesson, BlockTypeLib::SECTION, 'Première', NULL);
		$eBlockSecond = $this->addBlock($eLesson, BlockTypeLib::SECTION, 'Seconde', NULL);
		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>A</p></main>', $eBlockFirst);
		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>B</p></main>', $eBlockSecond);

		BlockLib::delete($this->reload($eBlockSecond));

		$this->assertEquals(['A', 'B'], $this->getTextsOf(BlockLib::getWithChildren($eBlockFirst['id'])['cBlock']), 'les blocs d\'une Section retirée rejoignent la Section d\'avant');

		BlockLib::delete($this->reload($eBlockFirst));

		$this->assertEquals(['A', 'B'], $this->getTextsOf(BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id'])), 'sans Section avant elle, ils prennent sa place au premier niveau');
		$this->assertEquals([0, 1], $this->getPositions($eLesson), 'rangs contigus');

	}

	public function testMove(): void {

		$eLesson = $this->createLesson();

		$types = \learning\BlockOwnerLib::getTypes(self::OWNER);

		$eBlockText = $this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Texte</p></main>');
		$eBlockAccordion = $this->addBlock($eLesson, BlockTypeLib::ACCORDION, 'Volet', '<main><p>Dans le volet</p></main>');
		$eBlockPanel = BlockLib::getWithChildren($eBlockAccordion['id'])['cBlock']->first();

		BlockLib::move($this->reload($eBlockText), $eBlockPanel, $types);

		$this->assertEquals(['Dans le volet', 'Texte'], $this->getTextsOf(BlockLib::getWithChildren($eBlockPanel['id'])['cBlock']), 'le Texte va en fin du volet');
		$this->assertEquals([0], $this->getPositions($eLesson), 'le premier niveau se resserre');

		BlockLib::move($this->reload($eBlockText), new Block(), $types);

		$this->assertEquals([BlockTypeLib::ACCORDION, BlockTypeLib::TEXT], array_values(BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id'])->getColumn('type')), 'sous l\'Accordéon, au premier niveau');

		foreach([
			'un volet ne quitte pas son Accordéon' => [$eBlockPanel, new Block()],
			'un conteneur n\'entre pas dans un volet' => [$eBlockAccordion, $eBlockPanel],
			'un bloc n\'entre pas dans un parent à liste fixe' => [$eBlockText, $eBlockAccordion],
		] as $case => [$eBlock, $eBlockParent]) {

			$fw = new \FailWatch();

			BlockLib::move($this->reload($eBlock), $eBlockParent, $types);

			$this->assertEquals(['Block::parent.place'], array_map(fn(array $fail) => $fail[1], $fw->get()), $case);

		}

	}

	/**
	 * La rangée d'un bloc dans le plan (`planRow`), qui décide si sa barre garde ses gestes au-dessus de
	 * 768 px : au premier niveau, sous une liste d'étapes et dans un conteneur, sauf le volet seul d'un
	 * Accordéon, dont la rangée est celle du parent (`planOnly`). `panelEnd` est le dernier volet.
	 */
	public function testPlanRow(): void {

		$eLesson = $this->createLesson();

		$types = \learning\BlockOwnerLib::getTypes(self::OWNER);

		$eBlockSteps = $this->addBlock($eLesson, BlockTypeLib::STEPS, 'Première', '<main><p>Un</p></main>');
		$eBlockAlone = $this->addBlock($eLesson, BlockTypeLib::ACCORDION, 'Seul', '<main><p>Dans le volet</p></main>');
		$eBlockPair = $this->addBlock($eLesson, BlockTypeLib::ACCORDION, 'Premier', '<main><p>Un</p></main>');
		$eBlockPanelSecond = $this->addBlock($eLesson, BlockTypeLib::PANEL, 'Second', NULL, $eBlockPair);

		$cBlock = BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id']);

		foreach($cBlock as $eBlock) {
			BlockLib::fillEditor($eBlock, $types);
		}

		$eBlockSteps = BlockLib::findInTree($cBlock, $eBlockSteps['id']);
		$eBlockAlone = BlockLib::findInTree($cBlock, $eBlockAlone['id']);
		$eBlockPair = BlockLib::findInTree($cBlock, $eBlockPair['id']);

		$this->assertTrue($eBlockSteps['planRow'], 'un bloc du premier niveau a sa rangée');
		$this->assertTrue($eBlockSteps['cBlock']->first()['planRow'], 'une étape a la sienne');

		$this->assertTrue($eBlockAlone['planOnly'], 'un Accordéon d\'un seul volet tient sur une rangée');
		$this->assertFalse($eBlockAlone['cBlock']->first()['planRow'], 'son volet n\'a pas la sienne : sa barre garde ses gestes');
		$this->assertEquals($eBlockAlone['cBlock']->first()['id'], $eBlockAlone['panelEnd'], 'son volet seul est le dernier');

		$this->assertFalse($eBlockPair['planOnly'], 'un Accordéon de deux volets a la rangée de chacun');
		$this->assertEquals([TRUE, TRUE], array_values($eBlockPair['cBlock']->getColumn('planRow')), 'chaque volet a sa rangée');
		$this->assertEquals($eBlockPanelSecond['id'], $eBlockPair['panelEnd'], 'le volet neuf se pose après le second');

	}

	public function testUpdateTree(): void {

		$eLesson = $this->createLesson();

		$types = \learning\BlockOwnerLib::getTypes(self::OWNER);

		$eBlockIntro = $this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Intro</p></main>');
		$eBlockSection = $this->addBlock($eLesson, BlockTypeLib::SECTION, 'Partie', NULL);

		BlockLib::updateTree(self::OWNER, $eLesson['id'], [[$eBlockSection['id'], NULL], [$eBlockIntro['id'], $eBlockSection['id']]], $types);

		$this->assertEquals(['Intro'], $this->getTextsOf(BlockLib::getWithChildren($eBlockSection['id'])['cBlock']), 'le Texte glissé entre dans la Section');

		$fw = new \FailWatch();
		BlockLib::updateTree(self::OWNER, $eLesson['id'], [[$eBlockSection['id'], NULL], [$eBlockIntro['id'], NULL]], $types);
		$this->assertEquals([], array_map(fn(array $fail) => $fail[1], $fw->get()), 'un bloc de premier niveau suit une Section');
		$this->assertEquals([BlockTypeLib::SECTION, BlockTypeLib::TEXT], array_values(BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id'])->getColumn('type')), 'hors d\'elle, à sa suite');

		BlockLib::updateTree(self::OWNER, $eLesson['id'], [[$eBlockSection['id'], NULL], [$eBlockIntro['id'], $eBlockSection['id']]], $types);

		$fw = new \FailWatch();
		BlockLib::updateTree(self::OWNER, $eLesson['id'], [[$eBlockSection['id'], NULL]], $types);
		$this->assertEquals(['Block::positionsIncomplete'], array_map(fn(array $fail) => $fail[1], $fw->get()), 'un arbre qui oublie un bloc est refusé');

		$this->assertEquals(['Intro'], $this->getTextsOf(BlockLib::getWithChildren($eBlockSection['id'])['cBlock']), 'rien n\'a changé');

	}

	/**
	 * Le plan range aussi les étapes : une liste d'étapes est une seule fratrie, chaque étape suivie de
	 * ses sous-étapes, qui ne quitte pas sa liste et ne commence jamais par une sous-étape.
	 */
	public function testUpdateTreeSteps(): void {

		$eLesson = $this->createLesson();

		$types = \learning\BlockOwnerLib::getTypes(self::OWNER);

		$eBlockSteps = $this->addBlock($eLesson, BlockTypeLib::STEPS, 'Première', '<main><p>Un</p></main>');
		$eBlockStepFirst = BlockLib::getWithChildren($eBlockSteps['id'])['cBlock']->first();
		$eBlockStepSecond = $this->addBlock($eLesson, BlockTypeLib::ITEM, 'Seconde', '<main><p>Deux</p></main>', $eBlockSteps);
		$eBlockSubstep = $this->addBlock($eLesson, BlockTypeLib::SUBSTEP, NULL, '<main><p>Deux a</p></main>', $eBlockSteps);
		$eBlockStepsOther = $this->addBlock($eLesson, BlockTypeLib::STEPS, 'Ailleurs', '<main><p>Autre</p></main>');
		$eBlockStepOther = BlockLib::getWithChildren($eBlockStepsOther['id'])['cBlock']->first();

		$getOrder = fn(Block $eBlock) => array_values(BlockLib::getWithChildren($eBlock['id'])['cBlock']->getIds());
		$getFails = fn(\FailWatch $fw) => array_map(fn(array $fail) => $fail[1], $fw->get());

		$tree = fn(array $steps, array $stepsOther) => array_merge(
			[[$eBlockSteps['id'], NULL]],
			array_map(fn(int $id) => [$id, $eBlockSteps['id']], $steps),
			[[$eBlockStepsOther['id'], NULL]],
			array_map(fn(int $id) => [$id, $eBlockStepsOther['id']], $stepsOther)
		);

		$changed = BlockLib::updateTree(self::OWNER, $eLesson['id'], $tree([$eBlockStepSecond['id'], $eBlockSubstep['id'], $eBlockStepFirst['id']], [$eBlockStepOther['id']]), $types);

		$this->assertEquals([$eBlockStepSecond['id'], $eBlockSubstep['id'], $eBlockStepFirst['id']], $getOrder($eBlockSteps), 'la seconde étape passe en tête avec sa sous-étape');
		$this->assertEquals([$eBlockSteps['id']], $changed, 'seule la liste d\'étapes a changé');

		$fw = new \FailWatch();
		BlockLib::updateTree(self::OWNER, $eLesson['id'], $tree([$eBlockSubstep['id'], $eBlockStepSecond['id'], $eBlockStepFirst['id']], [$eBlockStepOther['id']]), $types);
		$this->assertEquals(['Block::parent.place'], $getFails($fw), 'une sous-étape avant toute étape est refusée');

		$fw = new \FailWatch();
		BlockLib::updateTree(self::OWNER, $eLesson['id'], $tree([$eBlockStepSecond['id'], $eBlockSubstep['id']], [$eBlockStepOther['id'], $eBlockStepFirst['id']]), $types);
		$this->assertEquals(['Block::parent.place'], $getFails($fw), 'une étape ne passe pas d\'une liste à l\'autre');

		$fw = new \FailWatch();
		BlockLib::updateTree(self::OWNER, $eLesson['id'], [[$eBlockSteps['id'], NULL], [$eBlockStepsOther['id'], NULL]], $types);
		$this->assertEquals(['Block::positionsIncomplete'], $getFails($fw), 'un arbre sans les étapes est refusé');

		$this->assertEquals([$eBlockStepSecond['id'], $eBlockSubstep['id'], $eBlockStepFirst['id']], $getOrder($eBlockSteps), 'les refus n\'ont rien changé');

	}

}
?>
