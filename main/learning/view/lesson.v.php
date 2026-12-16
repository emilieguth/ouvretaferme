<?php
/**
 * La leçon dans le gabarit des pages publiques, comme `/faq` : la bande, puis la colonne du module à
 * côté du contenu. Le contenu se lit d'abord, ses fichiers, le geste qui valide la leçon, la fin de
 * la formation quand toutes les leçons sont suivies, puis la paire qui mène à la suite. Sous un
 * réseau, la page se pose dans le conteneur des pages publiques (`DatePublicUi::getPublic()`), qui
 * lui donne la couleur de sa phase.
 *
 * La même page sert la leçon ouverte par le lien d'un module, sous son gabarit à elle
 * (`learning\ChapterLinkTemplate`) : chaque adresse qu'elle rend reste dans le module.
 */
$renderReading = function(BaseTemplate $t, \learning\Lesson $eLesson, \learning\Course $eCourse, Collection $cChapter, Collection $cProgress, \learning\Enrollment $eEnrollment, Collection $cStructure, bool $isLogged, \learning\Chapter $eChapterModule) {

	$lessonUi = new \learning\LessonUi();

	$t->template .= ' presentation learning-lesson';
	$t->title = $eLesson['name'];
	$t->header = '';
	$t->mainContainer = FALSE;

	$content = $lessonUi->getFeature($eLesson, $isLogged);
	$content .= $lessonUi->getObjective($eLesson);
	$content .= $lessonUi->getContent($eLesson, $eCourse);
	$content .= new \learning\AttachmentUi()->getReader($eLesson, $eChapterModule);

	$content .= match($eLesson['validation']) {
		\learning\Lesson::QUIZ => new \learning\QuizUi()->get($eLesson, $eEnrollment, $cProgress, $cStructure, $isLogged, $eChapterModule),
		\learning\Lesson::DECLARED => new \learning\ProgressUi()->getFollow($eLesson, $eEnrollment, $cProgress, $cStructure, $isLogged),
	};
	$content .= $lessonUi->getEnd($eCourse);
	$content .= $lessonUi->getPager($eLesson, $eCourse, $eChapterModule);
	$content .= $lessonUi->getReading($eLesson);

	$h = $lessonUi->getHero($eLesson, $eCourse, $cChapter, $eChapterModule);
	$h .= $lessonUi->getBody($eCourse, $lessonUi->getSide($eLesson, $eCourse, $cChapter, $cProgress, $eEnrollment, $eChapterModule), $content);

	if($eCourse->isNetwork() === FALSE) {
		echo $h;
		return;
	}

	$t->template .= ' learning-public';

	echo \learning\DatePublicUi::getPublic($h, $eLesson['chapter']['phase']);

};

new AdaptativeView('/formation/lecon/{id}', function($data, BaseTemplate $t) use($renderReading) {
	$renderReading($t, $data->eLesson, $data->eCourse, $data->cChapter, $data->cProgress, $data->eEnrollment, $data->cStructure, $data->isLogged, $data->eChapterModule);
});

new AdaptativeView('/formation/module/{token}/lecon/{id}', function($data, \learning\ChapterLinkTemplate $t) use($renderReading) {
	$renderReading($t, $data->eLesson, $data->eCourse, $data->cChapter, $data->cProgress, $data->eEnrollment, $data->cStructure, $data->isLogged, $data->eChapterModule);
});

new AdaptativeView('edition', function($data, AdminTemplate $t) {

	$ui = new \learning\LessonUi();

	$t->title = $data->eLesson['name'];

	$t->header = new \main\AdminUi()->getHeader('learning');

	// L'éditeur de blocs, partagé, laisse sa marge à l'écran qui l'appelle, là où la formation enchaîne sur une section en `mt-2`.
	echo '<div class="mb-2">'.$ui->getEditionHead($data->eLesson, $data->cChapter).'</div>';

	echo $ui->getEdition($data->eLesson, $data->tab, $data->mode);

});

new AdaptativeView('editionCommunity', function($data, CommunityCommonTemplate $t) {

	$ui = new \learning\LessonUi();

	$t->tab = 'learning';
	$t->title = $data->eLesson['name'];
	$t->mainTitle = $ui->getEditionHead($data->eLesson, $data->cChapter);

	$edition = $ui->getEditionTabs($data->eLesson, $data->tab, $data->mode, $ui->getEditionRecord($data->eLesson, $data->cChapter));

	$t->mainTabs = $edition['items'];
	$t->mainTabsAttributes = $edition['attributes'];
	$t->mainTabsFold = TRUE;

	echo $edition['panels'];
	echo $ui->getEditionBar($data->eLesson);

});

new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \learning\LessonUi()->create($data->e, $data->origin);

});

new AdaptativeView('updateSettings', function($data, PanelTemplate $t) {

	return new \learning\LessonUi()->updateSettings($data->e);

});

new JsonView('doPoseQuiz', function($data, AjaxTemplate $t) {

	$t->js()->success('learning', 'Lesson::quizPosed');
	$t->qs('#lesson-quiz')->outerHtml(new \learning\QuestionUi()->getEditor($data->e));

});

new JsonView('doUnposeQuiz', function($data, AjaxTemplate $t) {

	$t->js()->success('learning', 'Lesson::quizUnposed');
	$t->qs('#lesson-quiz')->outerHtml(new \learning\QuestionUi()->getEditor($data->e));

});

new JsonView('quizThreshold', function($data, AjaxTemplate $t) {

	$t->qs('#lesson-quiz-threshold')->outerHtml(new \learning\QuestionUi()->getThreshold($data->e));

});
?>
