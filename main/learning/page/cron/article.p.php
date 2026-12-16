<?php
/**
 * Rappelle sur le Discord de l'équipe les articles d'aide à relire, avec les sources à rouvrir : les
 * modules de la formation publiée des articles (`LearningSetting::$courseArticles`), lus comme
 * ouvretaferme.org/articles les montre, dont une source a été lue avant le dernier 1er janvier, ne porte
 * pas de date lisible, ou qui n'ont pas de sources (`LessonLib::getArticlesToReview()`).
 *
 * Tourne chaque lundi et ne dit rien tant qu'aucun article n'est à relire, ni quand la formation n'est
 * pas publiée. Un article est rappelé chaque semaine jusqu'à ce que ses sources soient redatées.
 *
 * Dix articles par message : Discord refuse un message dont les blocs enrichis dépassent 6 000
 * caractères, et chaque article y porte son titre, son lien et ses sources.
 */
new Page()
	->cron('review', function($data) {

		$cCourse = \learning\CourseLib::getTutorialById(\learning\CourseLib::getTutorialCommunity(), \learning\LearningSetting::$courseArticles);

		if($cCourse->empty()) {
			return;
		}

		$cChapter = \learning\LessonLib::getArticlesToReview($cCourse->first());

		for($offset = 0; $offset < $cChapter->count(); $offset += 10) {
			\communication\TeamChannelLib::send(...new \learning\HelpArticleUi()->getReviewDiscord($cChapter->slice($offset, min(10, $cChapter->count() - $offset))));
		}

	}, interval: '0 9 * * 1');
?>
