<?php
/**
 * Une leçon réussie change aussi la colonne, qui la coche et compte une leçon suivie de plus : elle
 * se redessine avec le quiz, et seulement dans ce cas. Si la réussite termine la formation, la fin
 * se pose sous le quiz ; celle qu'une réussite précédente a posée part d'abord, une nouvelle tentative
 * ne redessinant que le quiz. Le reste de la page ne bouge pas.
 */
new JsonView('doAnswer', function($data, AjaxTemplate $t) {

	$t->qs('#learning-quiz')->outerHtml(new \learning\QuizUi()->get($data->eLesson, $data->eEnrollment, $data->cProgress, $data->cStructure, TRUE, $data->eChapterModule));

	if($data->passed) {

		$t->qs('#learning-lesson-side')->outerHtml(new \learning\LessonUi()->getSide($data->eLesson, $data->eCourse, $data->cChapter, $data->cProgress, $data->eEnrollment, $data->eChapterModule));

		if($data->eCourse['withEnd']) {
			$t->qs('#learning-lesson-end')->remove();
			$t->qs('#learning-quiz')->insertAdjacentHtml('afterend', new \learning\LessonUi()->getEnd($data->eCourse));
		}

	}

});

new JsonView('retry', function($data, AjaxTemplate $t) {

	$t->qs('#learning-quiz')->outerHtml(new \learning\QuizUi()->get($data->eLesson, $data->eEnrollment, $data->cProgress, $data->cStructure, TRUE, $data->eChapterModule));

});
?>
