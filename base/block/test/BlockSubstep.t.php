<?php
namespace block;

require_once __DIR__.'/BlockDecor.t.php';

/**
 * Les sous-étapes et les sous-sections (lot L16-sous-etapes-sections-gif de doc-blocs) : une
 * sous-étape est la sœur des étapes et appartient à celle qui la précède, une liste commence par une
 * étape ; une Sous-section ne vit que dans une Section, après ses contenus (`BlockLib::isOrdered()`).
 * Chaque écriture qui change un ordre le juge : création, échange, rangement depuis le plan,
 * déplacement, retrait et copie.
 *
 * Lancement : dev/test package=block file=BlockSubstep
 */
class BlockSubstepTest extends BlockDecorTest {

	public function testSubsectionIsAdmittedInASectionOnly(): void {

		$types = \learning\BlockOwnerLib::getTypes(self::OWNER);

		$this->assertFalse(in_array(BlockTypeLib::SUBSECTION, $types, TRUE), 'une Sous-section n\'est pas un type de premier niveau');
		$this->assertTrue(in_array(BlockTypeLib::SUBSECTION, BlockLib::getTypesByParent(BlockTypeLib::SECTION, $types), TRUE), 'une Section l\'admet');
		$this->assertFalse(in_array(BlockTypeLib::SUBSECTION, BlockLib::getTypesByParent(BlockTypeLib::CALLOUT, $types), TRUE), 'un Encadré non');

		$typesBySubsection = BlockLib::getTypesByParent(BlockTypeLib::SUBSECTION, $types);

		$this->assertTrue(in_array(BlockTypeLib::ACCORDION, $typesBySubsection, TRUE), 'une Sous-section admet un Accordéon');
		$this->assertTrue(in_array(BlockTypeLib::CALLOUT, $typesBySubsection, TRUE), 'et un Encadré');
		$this->assertTrue(in_array(BlockTypeLib::STEPS, $typesBySubsection, TRUE), 'et les contenus');
		$this->assertFalse(in_array(BlockTypeLib::SECTION, $typesBySubsection, TRUE), 'mais pas une Section');
		$this->assertFalse(in_array(BlockTypeLib::SUBSECTION, $typesBySubsection, TRUE), 'ni une Sous-section');

	}

	public function testStepsStartWithAStep(): void {

		$eLesson = $this->createLesson();

		$eBlockSteps = $this->addBlock($eLesson, BlockTypeLib::STEPS, 'Première', '<main><p>Un</p></main>');
		$eBlockFirst = BlockLib::getWithChildren($eBlockSteps['id'])['cBlock']->first();

		$eBlockSubstep = $this->addSubstep($eLesson, $eBlockSteps, 'a');

		$this->assertEquals([BlockTypeLib::ITEM, BlockTypeLib::SUBSTEP], $this->getChildTypes($eBlockSteps), 'une sous-étape suit son étape');

		$fw = new \FailWatch();

		$this->addSubstep($eLesson, $eBlockSteps, 'avant', ['eBlockBefore' => $this->reload($eBlockFirst)]);

		$this->assertEquals(['Block::parent.place'], $this->getFails($fw), 'une sous-étape ne se pose pas en tête');

		$fw = new \FailWatch();

		BlockLib::incrementPosition($this->reload($eBlockSubstep), -1);

		$this->assertEquals(['Block::parent.place'], $this->getFails($fw), 'ni ne monte en tête');
		$this->assertEquals([BlockTypeLib::ITEM, BlockTypeLib::SUBSTEP], $this->getChildTypes($eBlockSteps), 'rien n\'a bougé');

	}

	public function testStepTakesItsSubsteps(): void {

		$eLesson = $this->createLesson();

		$eBlockSteps = $this->addBlock($eLesson, BlockTypeLib::STEPS, 'Première', '<main><p>Un</p></main>');
		$eBlockFirst = BlockLib::getWithChildren($eBlockSteps['id'])['cBlock']->first();

		$this->addSubstep($eLesson, $eBlockSteps, 'a');
		$this->addSubstep($eLesson, $eBlockSteps, 'b');
		$this->addBlock($eLesson, BlockTypeLib::ITEM, 'Seconde', '<main><p>Deux</p></main>', $eBlockSteps);
		$this->addSubstep($eLesson, $eBlockSteps, 'c');

		$eBlockCopy = BlockLib::duplicate($this->reload($eBlockFirst));

		$this->assertTrue($eBlockCopy->notEmpty(), 'l\'étape se copie');
		$this->assertEquals(['Première', 'a', 'b', 'Première', 'a', 'b', 'Seconde', 'c'], $this->getChildLabels($eBlockSteps), 'avec ses sous-étapes, après la dernière d\'entre elles');

		BlockLib::delete($this->reload($eBlockFirst));

		$this->assertEquals(['Première', 'a', 'b', 'Seconde', 'c'], $this->getChildLabels($eBlockSteps), 'retirée, elle emporte les siennes, et la liste commence par une étape');
		$this->assertEquals([0, 1, 2, 3, 4], $this->getChildPositions($eBlockSteps), 'rangs contigus');

	}

	public function testContentFollowsASubsection(): void {

		$eLesson = $this->createLesson();

		$eBlockSection = $this->addBlock($eLesson, BlockTypeLib::SECTION, 'Partie', NULL);
		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Chapo</p></main>', $eBlockSection);
		$eBlockSubsection = $this->addBlock($eLesson, BlockTypeLib::SUBSECTION, 'Colonne', NULL, $eBlockSection);
		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Dedans</p></main>', $eBlockSubsection);

		$this->assertEquals([BlockTypeLib::TEXT, BlockTypeLib::SUBSECTION], $this->getChildTypes($eBlockSection), 'le chapo puis la Sous-section');

		$fw = new \FailWatch();

		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Après</p></main>', $eBlockSection);

		$this->assertEquals([], $this->getFails($fw), 'un contenu suit une Sous-section dans sa Section');
		$this->assertEquals([BlockTypeLib::TEXT, BlockTypeLib::SUBSECTION, BlockTypeLib::TEXT], $this->getChildTypes($eBlockSection), 'hors de la Sous-section, à sa suite');

		$eBlockTop = new Block(['owner' => self::OWNER, 'parent' => new Block(), 'eOwner' => $eLesson]);

		$this->assertFalse(in_array(BlockTypeLib::SUBSECTION, BlockLib::getTypesAllowed($eBlockTop), TRUE), 'une Sous-section ne se pose pas au premier niveau');

	}

	/**
	 * Une Section retirée prolonge le corps de la Section juste avant elle, dans son ordre. Sans Section
	 * juste avant, ses blocs prennent sa place au premier niveau, et ses Sous-sections s'y défont.
	 */
	public function testSectionRemovedKeepsTheOrder(): void {

		$eLesson = $this->createLesson();

		$eBlockFirst = $this->addBlock($eLesson, BlockTypeLib::SECTION, 'Première', NULL);
		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>A</p></main>', $eBlockFirst);
		$this->addBlock($eLesson, BlockTypeLib::SUBSECTION, 'S1', NULL, $eBlockFirst);

		$eBlockSecond = $this->addBlock($eLesson, BlockTypeLib::SECTION, 'Seconde', NULL);
		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>B</p></main>', $eBlockSecond);
		$eBlockSubsection = $this->addBlock($eLesson, BlockTypeLib::SUBSECTION, 'S2', NULL, $eBlockSecond);
		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>C</p></main>', $eBlockSubsection);

		BlockLib::delete($this->reload($eBlockSecond));

		$this->assertEquals(['A', 'S1', 'B', 'S2'], $this->getChildLabels($eBlockFirst), 'à la fin de la Section d\'avant, dans l\'ordre de lecture');
		$this->assertEquals([0, 1, 2, 3], $this->getChildPositions($eBlockFirst), 'rangs contigus');

		BlockLib::delete($this->reload($eBlockFirst));

		$this->assertEquals(['A', 'B', 'C'], $this->getTextsOf(BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id'])), 'sans Section d\'avant, les Sous-sections se défont et leurs blocs prennent leur place');
		$this->assertEquals([0, 1, 2], $this->getPositions($eLesson), 'rangs contigus');

	}

	/**
	 * Un bloc de premier niveau entre deux Sections sépare leurs corps : la seconde retirée, ses blocs
	 * restent après lui, et non dans la première.
	 */
	public function testSectionRemovedAfterABlock(): void {

		$eLesson = $this->createLesson();

		$eBlockFirst = $this->addBlock($eLesson, BlockTypeLib::SECTION, 'Première', NULL);
		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>A</p></main>', $eBlockFirst);
		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Entre</p></main>');

		$eBlockSecond = $this->addBlock($eLesson, BlockTypeLib::SECTION, 'Seconde', NULL);
		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>B</p></main>', $eBlockSecond);
		$this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Fin</p></main>');

		BlockLib::delete($this->reload($eBlockSecond));

		$this->assertEquals(['A'], $this->getChildLabels($eBlockFirst), 'la Section d\'avant ne change pas');
		$this->assertEquals(['Entre', 'B', 'Fin'], $this->getTextsOf(BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id'])), 'ses blocs prennent sa place');
		$this->assertEquals([0, 1, 2, 3], $this->getPositions($eLesson), 'rangs contigus');

	}

	public function testTreeMixesSubsectionsAndContents(): void {

		$eLesson = $this->createLesson();

		$types = \learning\BlockOwnerLib::getTypes(self::OWNER);

		$eBlockSection = $this->addBlock($eLesson, BlockTypeLib::SECTION, 'Partie', NULL);
		$eBlockText = $this->addBlock($eLesson, BlockTypeLib::TEXT, NULL, '<main><p>Chapo</p></main>', $eBlockSection);
		$eBlockSubsection = $this->addBlock($eLesson, BlockTypeLib::SUBSECTION, 'Colonne', NULL, $eBlockSection);

		$fw = new \FailWatch();

		BlockLib::updateTree(self::OWNER, $eLesson['id'], [
			[$eBlockSection['id'], NULL],
			[$eBlockSubsection['id'], $eBlockSection['id']],
			[$eBlockText['id'], $eBlockSection['id']],
		], $types);

		$this->assertEquals([], $this->getFails($fw), 'le plan range un contenu après une Sous-section');
		$this->assertEquals([BlockTypeLib::SUBSECTION, BlockTypeLib::TEXT], $this->getChildTypes($eBlockSection), 'à la suite de la Sous-section');

		BlockLib::updateTree(self::OWNER, $eLesson['id'], [
			[$eBlockSection['id'], NULL],
			[$eBlockText['id'], $eBlockSection['id']],
			[$eBlockSubsection['id'], $eBlockSection['id']],
		], $types);

		$fw = new \FailWatch();

		BlockLib::move($this->reload($eBlockText), $eBlockSection, $types);

		$this->assertEquals([], $this->getFails($fw), '« Déplacer vers » aussi, qui pose le bloc à la fin');
		$this->assertEquals([BlockTypeLib::SUBSECTION, BlockTypeLib::TEXT], $this->getChildTypes($eBlockSection), 'après la Sous-section');

	}

	private function addSubstep(\learning\Lesson $eLesson, Block $eBlockSteps, string $text, array $values = []): Block {
		return $this->addBlock($eLesson, BlockTypeLib::SUBSTEP, NULL, '<main><p>'.$text.'</p></main>', $this->reload($eBlockSteps), ['settings' => []] + $values);
	}

	private function getChildren(Block $eBlockParent): \Collection {
		return BlockLib::getWithChildren($eBlockParent['id'])['cBlock'];
	}

	private function getChildTypes(Block $eBlockParent): array {
		return array_values($this->getChildren($eBlockParent)->getColumn('type'));
	}

	private function getChildPositions(Block $eBlockParent): array {
		return array_values($this->getChildren($eBlockParent)->getColumn('position'));
	}

	// Le titre d'une étape ou d'une Sous-section, le texte d'une sous-étape ou d'un Texte.
	private function getChildLabels(Block $eBlockParent): array {

		$labels = [];

		foreach($this->getChildren($eBlockParent) as $eBlock) {
			$labels[] = $eBlock['title'] ?? $this->getTextsOf(new \Collection([$eBlock]))[0] ?? trim(strip_tags($eBlock['content']));
		}

		return $labels;

	}

	private function getFails(\FailWatch $fw): array {
		return array_map(fn(array $fail) => $fail[1], $fw->get());
	}

}
?>
