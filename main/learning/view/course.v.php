<?php
new AdaptativeView('/formation/{id}', function($data, LearningTemplate $t) {

	$ui = new \learning\CourseUi();

	$t->title = $data->eCourse['name'];
	$t->menu = $ui->getMenu($data->eCourse, $data->cChapterMenu, $data->cProgress, $data->isLogged, $data->hasCatalog);

	echo $ui->getFiche($data->eCourse, $data->cChapter, $data->cStaff, $data->eEnrollment, $data->cProgress, $data->cStructure, $data->isLogged, $data->cDate);

});

new AdaptativeView('edition', function($data, AdminTemplate $t) {

	$ui = new \learning\CourseUi();

	$t->title = $data->eCourse['name'];

	$t->header = new \main\AdminUi()->getHeader('learning');

	echo '<div class="mb-2">'.$ui->getEditionHead($data->eCourse).'</div>';

	echo $ui->getEdition($data->eCourse, $data->cChapter, $data->cDate, $data->cStaff, $data->tab, $data->withDiffusion);

});

new AdaptativeView('editionCommunity', function($data, CommunityCommonTemplate $t) {

	$ui = new \learning\CourseUi();

	$t->tab = 'learning';
	$t->title = $data->eCourse['name'];
	$t->mainTitle = $ui->getEditionHead($data->eCourse, origin: $data->origin);

	$edition = $ui->getEditionTabs($data->eCourse, $data->cChapter, $data->cDate, $data->cStaff, $data->tab, $data->withDiffusion, $data->origin);

	$t->mainTabs = $edition['items'];
	$t->mainTabsFold = TRUE;

	echo $edition['panel'];

});

new AdaptativeView('bilan', function($data, AdminTemplate $t) {

	$ui = new \learning\CourseUi();
	$uiUsage = new \learning\UsageUi();

	$t->title = $data->eCourse['name'];

	$t->header = new \main\AdminUi()->getHeader('learning');

	echo '<div class="mb-2">'.$ui->getEditionHead($data->eCourse, $uiUsage->getSeason($data->eCourse, $data->usage, $data->indicator)).'</div>';

	echo '<div class="tabs tabs-h tabs-h-fold">';
		echo '<div class="tabs-item">'.$ui->getEditionLinks($data->eCourse, $data->withDiffusion, 'usage').'</div>';
		echo '<div class="tab-panel selected">'.$uiUsage->get($data->eCourse, $data->cChapter, $data->usage, $data->indicator, $data->withDiffusion).'</div>';
	echo '</div>';

});

new AdaptativeView('bilanCommunity', function($data, CommunityCommonTemplate $t) {

	$ui = new \learning\CourseUi();
	$uiUsage = new \learning\UsageUi();

	$t->tab = 'learning';
	$t->title = $data->eCourse['name'];
	$t->mainTitle = $ui->getEditionHead($data->eCourse, $uiUsage->getSeason($data->eCourse, $data->usage, $data->indicator));

	$t->mainTabs = $ui->getEditionLinks($data->eCourse, $data->withDiffusion, 'usage');
	$t->mainTabsFold = TRUE;

	echo '<div class="tab-panel selected">'.$uiUsage->get($data->eCourse, $data->cChapter, $data->usage, $data->indicator, $data->withDiffusion).'</div>';

});

new AdaptativeView('start', function($data, AdminTemplate $t) {

	$t->title = $data->eCourse->exists() ? $data->eCourse['name'] : s("Nouvelle formation");

	$t->header = new \main\AdminUi()->getHeader('learning');

	echo new \learning\CourseStartUi()->getStart($data->eCourse, $data->step);

});

new AdaptativeView('startCommunity', function($data, CommunityCommonTemplate $t) {

	$t->tab = 'learning';
	$t->title = $data->eCourse->exists() ? $data->eCourse['name'] : s("Nouvelle formation");
	$t->mainTitle = '';

	echo new \learning\CourseStartUi()->getStart($data->eCourse, $data->step);

});

new AdaptativeView('updateOffer', function($data, PanelTemplate $t) {

	return new \learning\CourseUi()->updateOffer($data->e);

});

new AdaptativeView('updateDetails', function($data, PanelTemplate $t) {

	return new \learning\CourseUi()->updateDetails($data->e, $data->origin);

});

new AdaptativeView('updatePrice', function($data, PanelTemplate $t) {

	return new \learning\CourseUi()->updatePrice($data->e, $data->origin);

});

new AdaptativeView('updateChecks', function($data, PanelTemplate $t) {

	return new \learning\CourseUi()->updateChecks($data->e);

});

new AdaptativeView('updateQuestions', function($data, PanelTemplate $t) {

	return new \learning\EnrollmentQuestionUi()->updateCourse($data->e);

});

new AdaptativeView('updateSurveyQuestions', function($data, PanelTemplate $t) {

	return new \learning\EnrollmentQuestionUi()->updateCourseSurvey($data->e);

});

new AdaptativeView('updateExternal', function($data, PanelTemplate $t) {

	return new \learning\CourseUi()->updateExternal($data->e);

});

new AdaptativeView('updateCourseOnline', function($data, PanelTemplate $t) {

	return new \learning\CourseUi()->updateCourseOnline($data->e);

});

new AdaptativeView('updateSettings', function($data, PanelTemplate $t) {

	return new \learning\CourseUi()->updateSettings($data->e, $data->origin);

});

new AdaptativeView('publish', function($data, PanelTemplate $t) {

	return new \learning\CourseUi()->publish($data->e, $data->cChapter, $data->propertiesMissing, $data->cLessonMissing, $data->programEmpty, $data->recommended);

});

new AdaptativeView('duplicate', function($data, PanelTemplate $t) {

	return new \learning\CourseUi()->duplicate($data->eCourse, $data->eCourseNew, $data->cChapter);

});

new AdaptativeView('share', function($data, PanelTemplate $t) {

	if($data->e['community']->isNetwork()) {
		return new \learning\ShareUi()->shareNetwork($data->e, $data->cChapter, $data->eShare);
	}

	return new \learning\ShareUi()->share($data->e, $data->cChapter, $data->cSection, $data->cShare);

});

// Le formulaire est en cours de saisie : seuls l'annonce pesée et le bloc d'envoi sont réécrits,
// les cases et les dates restent telles que la personne les a laissées.
new JsonView('doSharePreview', function($data, AjaxTemplate $t) {

	$t->qs('#learning-share-weigh')->outerHtml(new \learning\ShareUi()->getAnnounceWeigh($data->e, $data->cShare));
	$t->qs('#learning-share-send')->outerHtml(new \learning\ShareUi()->getAnnounceSend(new \util\FormUi(), $data->e, $data->cShare));

});

new AdaptativeView('delete', function($data, PanelTemplate $t) {

	return new \learning\CourseUi()->delete($data->e, $data->dates, $data->eDate, $data->mails);

});

// Le panneau d'où part le test reste ouvert : seul le message dit que l'e-mail est parti.
new JsonView('doShareTestMail', function($data, AjaxTemplate $t) {

	$t->js()->success('learning', 'Share::tested', ['email' => $data->email]);

});

// L'interrupteur de la formation, et chacune de ses dates : la pause de la formation cache
// l'interrupteur de la date et se lit dans ses chiffres. Rien d'autre de l'éditeur ne lit la pause.
new JsonView('doUpdateEnrollmentPaused', function($data, AjaxTemplate $t) {

	$t->qs('#learning-course-enrollment-'.$data->e['id'])->outerHtml(\learning\CourseUi::getEnrollmentSwitch($data->e));

	foreach($data->cDate as $eDate) {
		$t->qs('#learning-date-deck-'.$eDate['id'])->outerHtml(new \learning\DateUi()->getEditionDeck($eDate));
	}

	$t->js()->success('learning', $data->e['enrollmentPaused'] ? 'Course::enrollmentPaused' : 'Course::enrollmentResumed');

});

// Une formation de réseau qui vient de paraître et que ses membres attendent : l'éditeur rouvre sur
// l'onglet Diffusion, où l'annonce est le geste plein, comme le panneau de publication l'a dit.
new JsonView('doUpdateStatus', function($data, AjaxTemplate $t) {

	$t->ajaxRedirect(\learning\CatalogUi::urlCourse($data->e), purgeLayers: TRUE);
	$t->js()->success('learning', 'Course::published');

});

new AdaptativeView('unpublish', function($data, PanelTemplate $t) {

	return new \learning\CourseUi()->unpublish($data->e, $data->cChapter);

});

new JsonView('getSubthemeField', function($data, AjaxTemplate $t) {

	$t->qs('#learning-course-subtheme-field')->outerHtml(\learning\CourseUi::getSubthemeField(new \util\FormUi(['columns' => $data->columns]), $data->eCourse));

});
?>
