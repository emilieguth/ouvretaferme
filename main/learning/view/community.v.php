<?php
new AdaptativeView('/groupe/{id}/formations', function($data, CommunityCommonTemplate $t) {

	$t->tab = 'learning';
	$t->title = s("Formations");

	if($data->cCourseMember->notEmpty()) {

		$t->mainTitle = new \learning\CatalogUi()->getCommunityMemberTitle($data->eStructure, $data->datesUpcoming);

		echo new \learning\CatalogUi()->getCommunityMember($data->eStructure, $data->cCourseShown, $data->types, $data->type);

		return;

	}

	// Le titre seul dans la bande, sans les gestes de la liste : créer une formation est le bouton
	// de l'introduction.
	if($data->eCourseStart->notEmpty()) {

		echo new \learning\CourseStartUi()->getIntroduction($data->eStructure);

		return;

	}

	$t->mainTitle = \learning\CourseUi::getCommunityTitle($data->eStructure, $data->reviewsNew);
	$t->mainTabs = \learning\CourseUi::getCommunityTabs($data->eStructure, 'all', $data->datesUpcoming);

	echo new \learning\CourseUi()->getCommunityList($data->eStructure, $data->cCourse, $data->types, $data->type, $data->withRequested, $data->states, $data->state);

});

new AdaptativeView('/groupe/{id}/formations/dates', function($data, CommunityCommonTemplate $t) {

	$t->tab = 'learning';
	$t->title = s("Dates");

	if($data->closing) {

		$t->mainTitle = new \learning\DateUpcomingUi()->getClosingTitle($data->eStructure, $data->closingDates);

		echo new \learning\DateUpcomingUi()->getClosingList($data->cDateClosingReady, $data->ccDateClosing);

	} else if($data->isTeam) {

		$t->mainTitle = \learning\CourseUi::getCommunityTitle($data->eStructure, $data->reviewsNew);
		$t->mainTabs = \learning\CourseUi::getCommunityTabs($data->eStructure, 'dates', $data->cDate->count());

		echo new \learning\DateUpcomingUi()->getTeamList($data->eStructure, $data->ccDate, $data->datesByMonth, $data->states, $data->state);

	} else {

		$t->mainTitle = new \learning\DateUpcomingUi()->getTitle($data->eStructure, $data->cDate->count(), $data->hasLearningShared);

		if($data->isRun) {

			echo new \learning\DateUpcomingUi()->getSupervised($data->eStructure, $data->cCourseSupervised, $data->joinable, $data->joinableUnverified, $data->eUserOnline);
			echo new \learning\DateUpcomingUi()->getRunList($data->ccDateRun);

			if($data->ccDateRunPast->notEmpty()) {
				echo '<h3 class="mt-2">'.s("Dates passées").'</h3>';
				echo new \learning\DateUpcomingUi()->getRunList($data->ccDateRunPast);
			}

			if($data->cDate->notEmpty()) {
				echo '<h3>'.s("Vos inscriptions").'</h3>';
				echo new \learning\DateUpcomingUi()->getMemberList($data->eCommunity, $data->ccDate);
			}

		} else {
			echo new \learning\DateUpcomingUi()->getMemberList($data->eCommunity, $data->ccDate);
		}

	}

});

new AdaptativeView('/groupe/{id}/formations/inscriptions', function($data, CommunityCommonTemplate $t) {

	$t->tab = 'learning';
	$t->title = s("Dernières inscriptions");
	$t->mainTitle = \learning\CourseUi::getCommunityTitle($data->eStructure, $data->reviewsNew);
	$t->mainTabs = \learning\CourseUi::getCommunityTabs($data->eStructure, 'last', $data->datesUpcoming);

	echo new \learning\DateEnrollmentLastUi()->getTab($data->cEnrollmentLast);

});

new AdaptativeView('/groupe/{id}/formations/integrer', function($data, CommunityCommonTemplate $t) {

	$t->tab = 'learning';
	$t->title = s("Intégrer sur votre site");
	$t->mainTitle = new \learning\DateEnrollmentUi()->getIntegrationTitle($data->eStructure);

	echo new \learning\DateEnrollmentUi()->getIntegration($data->eStructure, $data->eCommunity, $data->withPublic);

});

new AdaptativeView('/groupe/{id}/formations/avis', function($data, CommunityCommonTemplate $t) {

	$t->tab = 'learning';
	$t->title = s("Avis");
	$t->mainTitle = new \learning\ReviewUi()->getInboxTitle($data->eStructure, $data->reviewsNew);

	echo new \learning\ReviewUi()->getInbox($data->eStructure, $data->cReviewNew, $data->cReviewRead, $data->older);

});

new AdaptativeView('/groupe/{id}/formations/encadrants', function($data, CommunityCommonTemplate $t) {

	$t->tab = 'learning';
	$t->title = s("Encadrants");
	$t->mainTitle = new \learning\SupervisorUi()->getCommunityTitle($data->eStructure, $data->cSupervisor);

	echo new \learning\SupervisorUi()->getList($data->cSupervisor, $data->withAccount);

});

new AdaptativeView('/groupe/{id}/formations/questions', function($data, CommunityCommonTemplate $t) {

	$t->tab = 'learning';
	$t->title = s("Questions d'inscription");
	$t->mainTitle = new \learning\EnrollmentQuestionUi()->getCommunityTitle($data->eStructure, $data->cEnrollmentQuestion, \learning\EnrollmentQuestion::ENROLLMENT);

	echo new \learning\EnrollmentQuestionUi()->getList($data->eStructure, $data->cEnrollmentQuestion, \learning\EnrollmentQuestion::ENROLLMENT);

});

new AdaptativeView('/groupe/{id}/formations/questionnaire', function($data, CommunityCommonTemplate $t) {

	$t->tab = 'learning';
	$t->title = s("Questionnaire de satisfaction");
	$t->mainTitle = new \learning\EnrollmentQuestionUi()->getCommunityTitle($data->eStructure, $data->cEnrollmentQuestion, \learning\EnrollmentQuestion::SURVEY);

	echo new \learning\EnrollmentQuestionUi()->getSurveyIntro($data->eStructure, $data->eCommunity);
	echo new \learning\EnrollmentQuestionUi()->getList($data->eStructure, $data->cEnrollmentQuestion, \learning\EnrollmentQuestion::SURVEY);

});

new AdaptativeView('/groupe/{id}/formations/questionnaire/reponses', function($data, CommunityCommonTemplate $t) {

	$ui = new \learning\SurveyResponseUi();

	$t->tab = 'learning';
	$t->title = s("Questionnaires de satisfaction");
	$t->mainTitle = $ui->getCommunityTitle($data->eStructure);

	echo $ui->getCommunity($data->summary);

});

new AdaptativeView('updateSurveyIntro', function($data, PanelTemplate $t) {

	return new \learning\EnrollmentQuestionUi()->updateSurveyIntro($data->eStructure, $data->eCommunity);

});

new AdaptativeView('updateEnrollment', function($data, PanelTemplate $t) {

	return new \learning\DateEnrollmentUi()->updateSettings($data->eStructure, $data->eCommunity);

});
?>
