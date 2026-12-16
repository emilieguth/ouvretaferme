<?php
namespace learning;

require_once __DIR__.'/LearningTutorialFixture.t.php';

/**
 * Les pages de l'aide et des articles qu'un salon de la communauté propose pour des titres de sujets
 * (`LessonLib::getRelated()`) : les mots qui disent le sujet, le rang des pages, et l'extrait découpé pour
 * le surlignage.
 *
 * Le réseau des tutoriels est celui du décor (`LearningTutorialFixtureTest`).
 *
 * Lancement : dev/test package=learning file=LessonRelated
 */
class LessonRelatedTest extends LearningTutorialFixtureTest {

	/**
	 * Les mots d'un titre perdent les tournures de question, les mots courts, les nombres et le pluriel ; les plus
	 * fréquents de plusieurs titres passent devant, à égalité dans l'ordre où ils viennent.
	 */
	public function testTerms(): void {

		$this->assertEquals(['recuperer', 'tva', 'carburant', 'tracteur'], LessonLib::getRelatedTerms(['Comment récupérer la TVA sur le carburant du tracteur ?']), 'les tournures de question et les mots courts sortent, « TVA » reste, sans accent');

		$this->assertEquals(['stripe', 'vente', 'compta'], LessonLib::getRelatedTerms(['Les ventes Stripe en compta', 'Stripe en 2026']), 'le mot de deux titres passe devant, le pluriel et l\'année sortent');

		$this->assertEquals([], LessonLib::getRelatedTerms(['Bonjour, merci !', '']), 'un titre sans sujet ne cherche rien');

		$this->assertEquals(['prix', 'mois', 'stock'], LessonLib::getRelatedTerms(['Prix du mois', 'Mes stocks']), 'un mot court garde son s ou son x, un mot long perd celui du pluriel');

		$this->assertEquals(['micro-ba', 'tenir', 'comptabilite', 'sortir', 'stock'], LessonLib::getRelatedTerms(['Micro-BA : dois-je tenir une comptabilité ?', 'Peut-on sortir un stock ?']), 'une question inversée perd son pronom puis se juge sur son verbe, un mot composé garde son trait d\'union');

	}

	/**
	 * Une page dont le titre porte un mot passe devant celle qui ne le porte que dans son texte, et une page sans le mot
	 * ne sort pas. L'extrait vient du texte et marque le mot trouvé. Avec deux mots, une page qui n'en porte qu'un dans
	 * son texte ne sort pas, celle qui le porte dans son titre sort.
	 */
	public function testRanking(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE);
		$eChapter = $this->createChapter($eCourse, 'zzTest module des rapprochements');

		$eLessonText = $this->createLessonWritten($eChapter, 'zzTest lettrer', 3);
		$this->createText($eLessonText, '<p>Chaque mois, le zzrapprochement bancaire relie un débit à son échéancier.</p>');

		$eLessonTitle = $this->createLessonWritten($eChapter, 'zzTest zzrapprochement des comptes', 3);
		$this->createText($eLessonTitle, '<p>Un zzrapprochement se fait depuis la banque.</p>');

		$eLessonWithout = $this->createLessonWritten($eChapter, 'zzTest saisir', 3);
		$this->createText($eLessonWithout, '<p>Une facture se saisit depuis sa pièce.</p>');

		$cCourse = CourseLib::getTutorialById($this->eStructureTutorial, $eCourse['id']);

		$related = LessonLib::getRelated($cCourse, new \Collection(), ['Mon zzrapprochement'], 3);

		$this->assertEquals([$eLessonTitle['id'], $eLessonText['id']], array_map(fn(array $page) => $page['eLesson']['id'], $related), 'le titre passe devant le texte, la leçon sans le mot ne sort pas');
		$this->assertEquals(['help', 'help'], array_column($related, 'kind'), 'une formation de l\'aide rend des pages de l\'aide');

		$marked = array_values(array_filter($related[1]['segments'], fn(array $segment) => $segment['mark']));

		$this->assertEquals([['text' => 'zzrapprochement', 'mark' => TRUE]], $marked, 'l\'extrait marque le mot trouvé, et lui seul');

		$this->assertEquals([], LessonLib::getRelated($cCourse, new \Collection(), ['Mon zzrapprochement'], 0), 'une limite nulle ne rend rien');

		$related = LessonLib::getRelated($cCourse, new \Collection(), ['zzrapprochement zzbetterave'], 3);

		$this->assertEquals([$eLessonTitle['id']], array_map(fn(array $page) => $page['eLesson']['id'], $related), 'avec deux mots, un seul vu dans le texte ne suffit pas, le titre suffit');

		// La colonne d'un salon cherche pour chaque sujet en une fois : chaque groupe rend ce que rend sa recherche seule.
		$byKey = LessonLib::getRelatedByKey($cCourse, new \Collection(), ['a' => ['Mon zzrapprochement'], 'b' => ['zzrapprochement zzbetterave'], 'c' => ['le la']], 3);
		$ids = fn(array $pages) => array_map(fn(array $page) => $page['eLesson']['id'], $pages);

		$this->assertEquals(['a', 'b', 'c'], array_keys($byKey), 'chaque groupe garde sa clé');
		$this->assertEquals([$eLessonTitle['id'], $eLessonText['id']], $ids($byKey['a']), 'un groupe rend ses pages comme sa recherche seule');
		$this->assertEquals([$eLessonTitle['id']], $ids($byKey['b']), 'un mot cherché pour un autre groupe ne change pas les pages de celui-ci');
		$this->assertEquals([], $byKey['c'], 'un groupe sans mot qui dise son sujet ne rend rien');

	}

	/**
	 * Un article est un module entier : ses leçons qui portent le mot n'en font qu'une page, au nom du module.
	 */
	public function testArticle(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE);
		$eChapter = $this->createChapter($eCourse, 'zzTest comptabiliser le zzgazole');

		foreach(['première', 'seconde'] as $name) {
			$this->createText($this->createLessonWritten($eChapter, 'zzTest '.$name, 3), '<p>Le zzgazole des machines.</p>');
		}

		$cCourse = CourseLib::getTutorialById($this->eStructureTutorial, $eCourse['id']);

		$related = LessonLib::getRelated(new \Collection(), $cCourse, ['zzgazole du tracteur'], 3);

		$this->assertEquals(1, count($related), 'deux leçons du même article font une page');
		$this->assertEquals('article', $related[0]['kind'], 'une formation d\'articles rend des articles');
		$this->assertTrue($related[0]['eChapter']->is($eChapter), 'la page est le module');
		$this->assertTrue($related[0]['eLesson']->empty(), 'un article ne nomme pas de leçon');

	}

	private function createText(Lesson $eLesson, string $content): void {

		$eBlock = new \block\Block([
			'owner' => BlockOwnerLib::LESSON,
			'reference' => $eLesson['id'],
			'eOwner' => $eLesson,
			'parent' => new \block\Block(),
		]);

		$fw = new \FailWatch();

		$eBlock->build(['type', 'content'], ['type' => \block\BlockTypeLib::TEXT, 'content' => $content], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('texte refusé : '.json_encode($fw->get())));

		\block\BlockLib::create($eBlock);

	}

}
?>
