<?php
namespace learning;

require_once __DIR__.'/LearningTutorialFixture.t.php';

/**
 * Le rappel des articles d'aide à relire (`LessonLib::getArticlesToReview()`) : un module de la
 * formation des articles revient quand une de ses sources a été lue avant le dernier 1er janvier, quand
 * une date de lecture ne se lit pas, ou quand il n'a pas de sources. Les sources se lisent dans les
 * sections de sources de ses leçons, une par entrée de liste, « lu le 17 novembre 2026 » après le lien.
 *
 * La formation est publiée dans le réseau des tutoriels du décor (`LearningTutorialFixtureTest`).
 *
 * Lancement : dev/test package=learning file=HelpArticleReview
 */
class HelpArticleReviewTest extends LearningTutorialFixtureTest {

	public function testArticlesToReview(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE);

		$eChapterRead = $this->createChapter($eCourse, 'zzTest article relu');
		$eLessonRead = $this->createLessonWritten($eChapterRead, 'zzTest première leçon', 3);
		$this->createSources($this->createLessonWritten($eChapterRead, 'zzTest en résumé', 3), [
			'Une règle (<a url="https://www.legifrance.gouv.fr/codes/zzTest-article">legifrance.gouv.fr</a>, lu le 17 novembre 2026)',
			'Une autre (<a url="https://bofip.impots.gouv.fr/bofip/1-PGP.html?a=1&amp;b=2">bofip.impots.gouv.fr</a>, lu le 1er octobre 2026)',
		]);

		$eChapterUndated = $this->createChapter($eCourse, 'zzTest article sans date');
		$this->createSources($this->createLessonWritten($eChapterUndated, 'zzTest en résumé', 3), [
			'Une règle (<a url="https://www.legifrance.gouv.fr/">legifrance.gouv.fr</a>, lu le 17 novembre 2026)',
			'Une règle sans date (<a url="https://www.legifrance.gouv.fr/">legifrance.gouv.fr</a>)',
		]);

		$eChapterWrongDate = $this->createChapter($eCourse, 'zzTest article à la date impossible');
		$this->createSources($this->createLessonWritten($eChapterWrongDate, 'zzTest en résumé', 3), [
			'Une règle sans lien, lu le 31 novembre 2026',
		]);

		$eChapterNone = $this->createChapter($eCourse, 'zzTest article sans sources');
		$this->createLessonWritten($eChapterNone, 'zzTest leçon', 3);

		$this->actAs(new \user\User());

		$eCourseRead = CourseLib::getTutorialById($this->eStructureTutorial, $eCourse['id'])->first();

		$this->setClock('2026-12-31 09:00:00');

		$cChapter = LessonLib::getArticlesToReview($eCourseRead);

		$this->assertEquals([$eChapterUndated['id'], $eChapterWrongDate['id'], $eChapterNone['id']], $cChapter->getIds(), 'le 31 décembre, les sources lues dans l\'année ne reviennent pas, une date illisible ou impossible et un module sans sources si');
		$this->assertEquals([['url' => 'https://www.legifrance.gouv.fr/', 'readAt' => '2026-11-17'], ['url' => 'https://www.legifrance.gouv.fr/', 'readAt' => NULL]], $cChapter[$eChapterUndated['id']]['sources'], 'chaque source avec son lien et sa date, nulle quand elle ne se lit pas');
		$this->assertEquals([['url' => NULL, 'readAt' => NULL]], $cChapter[$eChapterWrongDate['id']]['sources'], 'une source sans lien, à la date impossible');
		$this->assertEquals([], $cChapter[$eChapterNone['id']]['sources'], 'aucune source');

		$this->setClock('2027-01-04 09:00:00');

		$cChapter = LessonLib::getArticlesToReview($eCourseRead);

		$this->assertEquals([$eChapterRead['id'], $eChapterUndated['id'], $eChapterWrongDate['id'], $eChapterNone['id']], $cChapter->getIds(), 'le premier lundi de l\'année, les sources lues l\'année d\'avant reviennent');
		$this->assertEquals([
			['url' => 'https://www.legifrance.gouv.fr/codes/zzTest-article', 'readAt' => '2026-11-17'],
			['url' => 'https://bofip.impots.gouv.fr/bofip/1-PGP.html?a=1&b=2', 'readAt' => '2026-10-01'],
		], $cChapter[$eChapterRead['id']]['sources'], 'les sources de toutes les leçons du module, « 1er » compris, adresse décodée');

		$this->assertEquals([], LessonLib::getArticleSources(\block\BlockLib::getReadableReferences(BlockOwnerLib::LESSON, [$eLessonRead['id']])[$eLessonRead['id']]), 'une leçon sans section de sources n\'en cite aucune');

	}

	/**
	 * La section des sources d'une leçon, une entrée de liste par source, comme le report des articles
	 * l'a écrite.
	 */
	private function createSources(Lesson $eLesson, array $items): void {

		$eSection = $this->createBlock($eLesson, \block\BlockTypeLib::SECTION, \block\BlockTypeLib::SOURCES, 'Sources');

		$eBlock = new \block\Block([
			'owner' => BlockOwnerLib::LESSON,
			'reference' => $eLesson['id'],
			'parent' => $eSection,
			'type' => \block\BlockTypeLib::TEXT,
			'content' => '<ul><li>'.implode('</li><li>', $items).'</li></ul>',
		]);

		// Hors de `build()` : le décor pose le texte tel que le report l'a écrit, que le formulaire de
		// l'éditeur n'aurait pas à vérifier autrement.
		\block\BlockLib::create($eBlock);

	}

}
?>
