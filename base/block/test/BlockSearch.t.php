<?php
namespace block;

require_once __DIR__.'/../../../main/learning/test/LearningFixture.t.php';

/**
 * `BlockLib::search()` : les objets d'un usage dont un bloc porte le texte cherché, avec le passage
 * qui le porte, dans l'ordre des références demandées. Le titre d'un bloc se cherche comme son texte,
 * et les enfants d'un parent comme les blocs de premier niveau.
 *
 * Lancement : dev/test package=block file=BlockSearch
 */
class BlockSearchTest extends \learning\LearningFixtureTest {

	const OWNER = \learning\BlockOwnerLib::LESSON;

	public function testSearch(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eChapter = $this->createChapter($this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), \learning\Course::DRAFT, \learning\Course::PRIVATE), 'Module');

		$eLessonTitle = $this->createLesson($eChapter, 'Leçon au titre', 1);
		$this->createBlock($eLessonTitle, BlockTypeLib::STEPS, BlockTypeLib::NUMBERS, 'Ouvrir la zzserre');

		$eLessonText = $this->createLesson($eChapter, 'Leçon au texte', 1);
		$eBlockSteps = $this->createBlock($eLessonText, BlockTypeLib::STEPS, BlockTypeLib::NUMBERS, 'Fermer');

		$eBlockItem = new Block([
			'owner' => self::OWNER,
			'reference' => $eLessonText['id'],
			'parent' => $eBlockSteps,
			'type' => BlockTypeLib::ITEM,
			'variant' => NULL,
			// Hors de `build()`, qui lirait l'étape depuis le formulaire de l'éditeur : le texte de
			// l'enfant est ce que le test cherche, pas la saisie qui le pose.
			'title' => 'Aérer',
			'content' => '<main><p>La zzSerre s\'aère le matin.</p><p>Puis la zzserre se referme.</p></main>',
		]);

		BlockLib::create($eBlockItem);

		$eLessonLink = $this->createLesson($eChapter, 'Leçon au lien', 1);

		$eBlockLink = new Block([
			'owner' => self::OWNER,
			'reference' => $eLessonLink['id'],
			'type' => BlockTypeLib::TEXT,
			// Hors de `build()`, dont l'éditeur pourrait réécrire le lien : c'est le mot de l'adresse,
			// absent du texte lu, que le test cherche.
			'title' => NULL,
			'content' => '<main><p>Lisez <a href="https://www.ouvretaferme.org/zzserre">la fiche</a>.</p></main>',
		]);

		BlockLib::create($eBlockLink);

		$this->assertEquals([], BlockLib::search(self::OWNER, [$eLessonLink['id']], 'zzserre'), 'un mot qui n\'est que dans l\'adresse d\'un lien ne fait pas sortir la leçon');
		$this->assertEquals([$eLessonLink['id'] => 'Lisez la fiche.'], BlockLib::search(self::OWNER, [$eLessonLink['id']], 'la fiche'), 'le texte du lien la fait sortir, collé à sa ponctuation');

		$eLessonNone = $this->createLesson($eChapter, 'Leçon sans le mot', 1);
		$this->createBlock($eLessonNone, BlockTypeLib::STEPS, BlockTypeLib::NUMBERS, 'Arroser');

		$references = [$eLessonText['id'], $eLessonNone['id'], $eLessonTitle['id']];

		$this->assertEquals([
			$eLessonText['id'] => 'Aérer La zzSerre s\'aère le matin. Puis la zzserre se…',
			$eLessonTitle['id'] => 'Ouvrir la zzserre',
		], BlockLib::search(self::OWNER, $references, 'ZZSERRE'), 'un passage par leçon, celui du premier bloc trouvé, dans l\'ordre des références demandées');

		$this->assertEquals([$eLessonTitle['id']], array_keys(BlockLib::search(self::OWNER, [$eLessonTitle['id'], $eLessonNone['id']], 'zzserre')), 'une leçon hors des références ne sort pas');
		$this->assertEquals([], BlockLib::search(self::OWNER, [], 'zzserre'), 'aucune référence, aucun passage');
		$this->assertEquals([], BlockLib::search(self::OWNER, $references, " \t "), 'un texte blanc ne cherche rien');
		$this->assertEquals([], BlockLib::search(\learning\BlockOwnerLib::LESSON.'zz', $references, 'zzserre'), 'un autre usage ne lit pas ces blocs');

	}

	/**
	 * L'apostrophe tapée au clavier trouve l'apostrophe courbe de l'éditeur, le trait d'union ses
	 * variantes, et oe la ligature, dans les deux sens, alors que la collation les distingue. Un mot
	 * plus long que la marge de l'extrait n'emporte pas le texte cherché.
	 */
	public function testSigns(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eChapter = $this->createChapter($this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), \learning\Course::DRAFT, \learning\Course::PRIVATE), 'Module');

		$eLessonCurly = $this->createText($eChapter, '<main><p>Ouvrez l’onglet zzcarte en haut‑à‑droite.</p></main>');
		$eLessonLigature = $this->createText($eChapter, '<main><p>Le zzcœur du sujet, puis le zzoeil.</p></main>');
		$eLessonLongBefore = $this->createText($eChapter, '<main><p>Le '.str_repeat('a', 60).'zzmot finit ici.</p></main>');
		$eLessonLongAfter = $this->createText($eChapter, '<main><p>Il commence par zzmot'.str_repeat('b', 60).' puis finit.</p></main>');

		$references = [$eLessonCurly['id'], $eLessonLigature['id'], $eLessonLongBefore['id'], $eLessonLongAfter['id']];

		$this->assertEquals([$eLessonCurly['id']], array_keys(BlockLib::search(self::OWNER, $references, 'l\'onglet ZZCARTE')), 'l\'apostrophe droite trouve la courbe');
		$this->assertEquals([$eLessonCurly['id']], array_keys(BlockLib::search(self::OWNER, $references, 'haut-à-droite')), 'le trait d\'union trouve le trait insécable');
		$this->assertEquals([$eLessonLigature['id']], array_keys(BlockLib::search(self::OWNER, $references, 'zzcoeur')), 'oe trouve œ');
		$this->assertEquals([$eLessonLigature['id']], array_keys(BlockLib::search(self::OWNER, $references, 'zzœil')), 'œ trouve oe');

		$excerpts = BlockLib::search(self::OWNER, $references, 'zzmot');

		$this->assertEquals([$eLessonLongBefore['id'], $eLessonLongAfter['id']], array_keys($excerpts), 'les deux leçons au mot trop long sortent');

		foreach($excerpts as $excerpt) {
			$this->assertTrue(str_contains($excerpt, 'zzmot'), 'l\'extrait garde le texte cherché au début ou à la fin d\'un mot trop long : '.$excerpt);
		}

	}

	/**
	 * Chaque occurrence se marque, repliée comme la recherche la compare, et le reste garde son texte d'origine : la
	 * ligature et l'accent restent ceux du texte.
	 */
	public function testMarks(): void {

		$this->assertEquals([
			['text' => 'Le ', 'mark' => FALSE],
			['text' => 'Cœur', 'mark' => TRUE],
			['text' => ' et le ', 'mark' => FALSE],
			['text' => 'coeur', 'mark' => TRUE],
			['text' => '.', 'mark' => FALSE],
		], BlockLib::getMarks('Le Cœur et le coeur.', 'coeur'), 'les deux occurrences, la ligature comprise');

		$this->assertEquals([['text' => 'Élagage', 'mark' => TRUE]], BlockLib::getMarks('Élagage', 'elagage'), 'le texte entier');
		$this->assertEquals([['text' => 'Rien ici', 'mark' => FALSE]], BlockLib::getMarks('Rien ici', 'zz'), 'un texte sans le mot reste entier');
		$this->assertEquals([], BlockLib::getMarks('', 'zz'), 'un texte vide ne rend rien');

	}

	/**
	 * En mot entier, un mot ne se trouve ni au milieu ni au début d'un mot plus long, et porte le s ou le x d'un pluriel ;
	 * le marquage et l'extrait suivent la même règle.
	 */
	public function testWord(): void {

		$this->assertEquals(NULL, BlockLib::find('pour obtenir l\'aide', 'tenir', word: TRUE), 'pas au milieu d\'un mot');
		$this->assertEquals(NULL, BlockLib::find('souscrire un contrat', 'sous', word: TRUE), 'pas au début d\'un mot');
		$this->assertEquals([4, 6], BlockLib::find('les ventes du jour', 'vente', word: TRUE), 'le pluriel se prend avec le mot');
		$this->assertEquals([3, 8], BlockLib::find('au micro-ba, simple', 'micro-ba', word: TRUE), 'un mot composé se trouve entier');
		$this->assertEquals([7, 5], BlockLib::find('pour obtenir', 'tenir'), 'sans mot entier, le mot se prend partout');

		$this->assertEquals([
			['text' => 'Obtenir ou ', 'mark' => FALSE],
			['text' => 'tenir', 'mark' => TRUE],
		], BlockLib::getMarks('Obtenir ou tenir', 'tenir', word: TRUE), 'seul le mot entier se marque');

		$this->assertEquals('Tenir', BlockLib::getExcerpt('Tenir', 'tenir', word: TRUE), 'l\'extrait vient du mot entier');
		$this->assertEquals(NULL, BlockLib::getExcerpt('Obtenir', 'tenir', word: TRUE), 'un texte sans le mot entier n\'a pas d\'extrait');

	}

	private function createText(\learning\Chapter $eChapter, string $content): \learning\Lesson {

		$eLesson = $this->createLesson($eChapter, 'Leçon', 1);

		$eBlock = new Block([
			'owner' => self::OWNER,
			'reference' => $eLesson['id'],
			'type' => BlockTypeLib::TEXT,
			// Hors de `build()`, dont l'éditeur pourrait réécrire les signes que le test éprouve.
			'title' => NULL,
			'content' => $content,
		]);

		BlockLib::create($eBlock);

		return $eLesson;

	}

}
?>
