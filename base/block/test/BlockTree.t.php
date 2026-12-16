<?php
namespace block;

require_once __DIR__.'/BlockDecor.t.php';

/**
 * L'arbre à plusieurs niveaux et le verrou de l'objet, avant que les conteneurs ne portent leurs blocs :
 * la lecture, la suppression et la copie descendent à toute profondeur (`BlockLib::buildTree()`,
 * `getSubtree()`), et toute transaction tient les lignes de son objet puis relit ce qu'elle touche
 * (`BlockLib::lockObject()`, refus `Block::gone`).
 *
 * La descendance se pose ici par `BlockLib::create()`, qui écrit à la place qu'on lui donne, sous une
 * étape : un arbre que l'admission refuserait, pour éprouver la lecture, la copie et le retrait à toute
 * profondeur, quel que soit le type qui la porte.
 *
 * Lancement : dev/test package=block file=BlockTree
 */
class BlockTreeTest extends BlockDecorTest {

	public function testTreeReadsEveryLevel(): void {

		$eLesson = $this->createLesson();

		$eBlockSteps = $this->addSteps($eLesson, 'Semer');
		$eBlockItem = $this->getFirstChild($eBlockSteps);
		$this->addTextUnder($eBlockItem, 'Sous l\'étape');

		$eBlockRead = BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id'])->first();

		$this->assertEquals(['Sous l\'étape'], $this->getTextsOf($eBlockRead['cBlock']->first()['cBlock']), 'la lecture d\'un objet porte les petits-enfants sous leur parent');
		$this->assertEquals(['Sous l\'étape'], $this->getTextsOf(BlockLib::getWithChildren($eBlockSteps['id'])['cBlock']->first()['cBlock']), 'un bloc relu avec ses enfants porte aussi leur descendance');

	}

	public function testDeleteTakesTheWholeDescendance(): void {

		$eLesson = $this->createLesson();

		$eBlockSteps = $this->addSteps($eLesson, 'Semer');
		$eBlockText = $this->addTextUnder($this->getFirstChild($eBlockSteps), 'Sous l\'étape');

		BlockLib::delete($this->reload($eBlockSteps));

		$this->assertTrue(BlockLib::getById($eBlockText['id'])->empty(), 'le petit-enfant part avec son ancêtre');
		$this->assertEquals(0, Block::model()->whereOwner(self::OWNER)->whereReference($eLesson['id'])->count(), 'la leçon ne garde aucune ligne');

	}

	/**
	 * Un enfant retiré laisse ses frères et son parent ; le dernier enfant retiré d'un parent à liste fixe
	 * l'emporte, comme avant, avec toute sa descendance.
	 */
	public function testDeleteLastChildTakesItsParent(): void {

		$eLesson = $this->createLesson();

		$eBlockSteps = $this->addSteps($eLesson, 'Semer');
		$eBlockItem = $this->getFirstChild($eBlockSteps);
		$this->addTextUnder($eBlockItem, 'Sous l\'étape');

		BlockLib::delete($this->reload($eBlockItem));

		$this->assertTrue(BlockLib::getById($eBlockSteps['id'])->empty(), 'le parent sans enfant part');
		$this->assertEquals(0, Block::model()->whereOwner(self::OWNER)->whereReference($eLesson['id'])->count(), 'rien ne reste de l\'étape ni de ce qu\'elle portait');

	}

	public function testDuplicateCopiesEveryLevelWithoutAnchors(): void {

		$eLesson = $this->createLesson();

		$eBlockSteps = $this->addSteps($eLesson, 'Semer');
		$this->addTextUnder($this->getFirstChild($eBlockSteps), 'Sous l\'étape', 'sous-l-etape');

		$fw = new \FailWatch();

		$eBlockCopy = BlockLib::duplicate($this->reload($eBlockSteps));

		$this->assertEquals([], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()), 'la copie passe');

		$eBlockCopyRead = BlockLib::getWithChildren($eBlockCopy['id']);
		$eBlockTextCopy = $eBlockCopyRead['cBlock']->first()['cBlock']->first();

		$this->assertEquals(['Sous l\'étape'], [strip_tags($eBlockTextCopy['content'])], 'le petit-enfant est copié sous la copie de son parent');
		$this->assertEquals(NULL, $eBlockTextCopy['anchor'], 'la copie d\'un bloc ancré dans la descendance naît sans ancre');
		$this->assertEquals([0, 1], $this->getPositions($eLesson), 'la copie se range après l\'original, rangs contigus');

	}

	/**
	 * L'objet ne porte qu'une vidéo : une copie qui en porterait une seconde plus bas dans la descendance
	 * se refuse comme celle de la vidéo elle-même, sans rien écrire.
	 */
	public function testDuplicateRefusesANestedVideo(): void {

		$eLesson = $this->createLesson();

		$eBlockSteps = $this->addSteps($eLesson, 'Semer');
		$this->addUnder($this->getFirstChild($eBlockSteps), [
			'type' => BlockTypeLib::VIDEO,
			'variant' => BlockTypeLib::FULL,
			'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
			'title' => 'Le semis',
		]);

		$count = Block::model()->whereOwner(self::OWNER)->whereReference($eLesson['id'])->count();

		$fw = new \FailWatch();

		$this->assertTrue(BlockLib::duplicate($this->reload($eBlockSteps))->empty(), 'aucune copie');
		$this->assertEquals([['Block::url.video', 'url']], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()), 'refus nommé');
		$this->assertEquals($count, Block::model()->whereOwner(self::OWNER)->whereReference($eLesson['id'])->count(), 'rien n\'est écrit');

	}

	/**
	 * La lecture écarte un bloc vide à toute profondeur, et retire l'instant d'une étape, à toute
	 * profondeur, d'un objet sans vidéo.
	 */
	public function testReadableFiltersEveryLevel(): void {

		$eLesson = $this->createLesson();

		$eBlockSteps = $this->addSteps($eLesson, 'Semer');
		$eBlockItem = $this->getFirstChild($eBlockSteps);
		$this->addTextUnder($eBlockItem, 'Sous l\'étape');
		$this->addUnder($eBlockItem, ['type' => BlockTypeLib::TEXT, 'content' => NULL]);

		$eBlockInner = $this->addUnder($eBlockItem, ['type' => BlockTypeLib::STEPS, 'variant' => BlockTypeLib::NUMBERS, 'title' => 'Arroser', 'content' => '<main><p>Arroser</p></main>']);
		$eBlockInnerItem = $this->getFirstChild($eBlockInner);
		$eBlockInnerItem['settings'] = ['at' => 30];
		BlockLib::update($eBlockInnerItem, ['settings']);

		$eBlockItemRead = BlockLib::getReadable(self::OWNER, $eLesson['id'])->first()['cBlock']->first();

		$this->assertEquals(2, $eBlockItemRead['cBlock']->count(), 'le texte vide sous l\'étape est écarté, le texte écrit et les Étapes restent');
		$this->assertEquals([], $eBlockItemRead['cBlock']->find(fn(Block $eBlock) => $eBlock['type'] === BlockTypeLib::STEPS)->first()['cBlock']->first()['settings'], 'sans vidéo, l\'instant d\'une étape imbriquée est retiré');

	}

	/**
	 * Une écriture sur un bloc retiré entre-temps n'écrit rien et le dit : la transaction relit le bloc,
	 * son parent et son voisin sur les lignes tenues.
	 */
	public function testStaleWritesAreRefused(): void {

		$eLesson = $this->createLesson();

		$eBlockA = $this->addText($eLesson, 'A');
		$eBlockB = $this->addText($eLesson, 'B');

		$eBlockStale = $this->reload($eBlockA);

		BlockLib::delete($this->reload($eBlockA));

		$fw = new \FailWatch();
		$eBlockStale['content'] = '<main><p>A modifié</p></main>';
		BlockLib::update($eBlockStale, ['content']);
		$this->assertEquals([['Block::gone', NULL]], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()), 'modifier un bloc retiré est refusé');

		$fw = new \FailWatch();
		BlockLib::incrementPosition($eBlockStale, 1);
		$this->assertEquals([['Block::gone', NULL]], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()), 'déplacer un bloc retiré est refusé');

		$fw = new \FailWatch();
		$this->assertTrue(BlockLib::duplicate($eBlockStale)->empty(), 'copier un bloc retiré ne rend rien');
		$this->assertEquals([['Block::gone', NULL]], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()), 'copier un bloc retiré est refusé');

		$fw = new \FailWatch();
		$this->addText($eLesson, 'C', $eBlockStale);
		$this->assertEquals([['Block::gone', NULL]], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()), 'poser un bloc après un bloc retiré est refusé');

		$this->assertEquals(['B'], $this->getTexts($eLesson), 'rien n\'est écrit');
		$this->assertEquals([0], $this->getPositions($eLesson), 'rangs contigus');

		$this->assertTrue($this->reload($eBlockB)->notEmpty(), 'le voisin reste');

	}

	/**
	 * Le rang lu par l'écran avant le verrou se relit sous lui : un bloc posé après un voisin dont le
	 * rang a changé entre-temps se range après sa place réelle.
	 */
	public function testNeighbourPositionIsReadUnderLock(): void {

		$eLesson = $this->createLesson();

		$eBlockA = $this->addText($eLesson, 'A');
		$eBlockB = $this->addText($eLesson, 'B');

		$eBlockBStale = $this->reload($eBlockB);

		BlockLib::delete($this->reload($eBlockA));

		$this->addText($eLesson, 'C', $eBlockBStale);

		$this->assertEquals(['B', 'C'], $this->getTexts($eLesson), 'le bloc se range après son voisin');
		$this->assertEquals([0, 1], $this->getPositions($eLesson), 'rangs contigus, sans trou ni doublon');

	}

	/**
	 * Le verrou tient toutes les lignes de l'objet jusqu'à la fin de la transaction qui l'a pris : la
	 * transaction du test reste ouverte autour de l'écriture, dont la transaction se referme sans libérer
	 * les verrous.
	 */
	public function testLockHoldsEveryRowOfTheObject(): void {

		$eLesson = $this->createLesson();

		$this->addText($eLesson, 'A');
		$this->addText($eLesson, 'B');
		$eBlockC = $this->addText($eLesson, 'C');

		BlockLib::incrementPosition($this->reload($eBlockC), -1);

		// Les verrous de la connexion du test, sur les lignes de la table : le compte d'une table système
		// que l'ORM ne décrit pas, d'où la requête écrite à la main.
		try {
			$locked = (int)Block::model()->pdo()->query('
				SELECT COUNT(DISTINCT l.LOCK_DATA) AS n
				FROM performance_schema.data_locks l
				JOIN performance_schema.threads t ON t.THREAD_ID = l.THREAD_ID
				WHERE t.PROCESSLIST_ID = CONNECTION_ID()
				AND l.OBJECT_NAME = \'block\'
				AND l.LOCK_TYPE = \'RECORD\'
				AND l.INDEX_NAME = \'PRIMARY\'
			')->fetch()['n'];
		} catch(\Exception) {
			$locked = NULL;
		}

		if($this->assertDecorPresent($locked !== NULL, 'le droit de lire performance_schema.data_locks') === FALSE) {
			return;
		}

		$this->assertTrue($locked >= 3, 'les trois lignes de la leçon sont tenues');

	}

	private function addText(\learning\Lesson $eLesson, string $text, Block $eBlockAfter = new Block()): Block {

		// Hors build(), dispense des tests : le voisin posé ici peut avoir disparu, cas que le test éprouve.
		$eBlock = new Block([
			'owner' => self::OWNER,
			'reference' => $eLesson['id'],
			'parent' => new Block(),
			'type' => BlockTypeLib::TEXT,
			'content' => '<main><p>'.$text.'</p></main>',
			'eBlockAfter' => $eBlockAfter,
			'eBlockBefore' => new Block(),
		]);

		BlockLib::create($eBlock);

		return $eBlock;

	}

	private function addSteps(\learning\Lesson $eLesson, string $title): Block {

		// Hors build(), dispense des tests : le décor pose des Étapes au premier niveau, que build() admettrait.
		$eBlock = new Block([
			'owner' => self::OWNER,
			'reference' => $eLesson['id'],
			'parent' => new Block(),
			'type' => BlockTypeLib::STEPS,
			'variant' => BlockTypeLib::NUMBERS,
			'title' => $title,
			'content' => '<main><p>'.$title.'</p></main>',
		]);

		BlockLib::create($eBlock);

		return $eBlock;

	}

	/**
	 * Un bloc posé sous un parent quelconque, en dernier : `create()` écrit à la place qu'on lui donne,
	 * sans l'admission de `build()`, que ce décor ne traverse pas.
	 */
	private function addUnder(Block $eBlockParent, array $values): Block {

		$eBlock = new Block($values + [
			'owner' => self::OWNER,
			'reference' => $eBlockParent['reference'],
			'parent' => $eBlockParent,
			'title' => NULL,
			'content' => NULL,
			'url' => NULL,
			'anchor' => NULL,
		]);

		BlockLib::create($eBlock);

		return $eBlock;

	}

	private function addTextUnder(Block $eBlockParent, string $text, ?string $anchor = NULL): Block {
		return $this->addUnder($eBlockParent, ['type' => BlockTypeLib::TEXT, 'content' => '<main><p>'.$text.'</p></main>', 'anchor' => $anchor]);
	}

	private function getFirstChild(Block $eBlockParent): Block {

		return Block::model()
			->select(Block::getSelection())
			->whereParent($eBlockParent)
			->sort(['position' => SORT_ASC])
			->get();

	}



	private function getTexts(\learning\Lesson $eLesson): array {
		return $this->getTextsOf(BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id']));
	}


}
?>
