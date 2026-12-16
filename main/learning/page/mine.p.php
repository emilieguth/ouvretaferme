<?php
/**
 * Les formations du compte : d'abord ses inscriptions à des dates à venir, qu'il peut annuler, et
 * celles qui ont été annulées, jusqu'à la fin de leur date, puis
 * les formations que ses promotions lui ouvrent, une section par promotion, celles qu'il suit et
 * n'a pas finies, celles que ses réseaux lui montrent et où il ne s'est pas inscrit, une section
 * par réseau (`ShareLib::getNetworkCoursesByUser()`), et celles qu'il a suivies en entier. Une formation se commence depuis sa fiche, en
 * s'y inscrivant.
 */
new Page(function($data) {

		if(\learning\LearningSetting::isActiveAnywhere() === FALSE) {
			throw new NotExistsAction();
		}

	})
	->get('/mes-formations', function($data) {

		\user\ConnectionLib::checkLogged();

		$eUser = \user\ConnectionLib::getOnline();

		// La requête n'est qu'un préfiltre : chaque date repasse par la porte avant d'être montrée.
		$data->cDateSupervised = \learning\DateLib::getSupervisedOnline()->find(fn(\learning\Date $eDate) => $eDate->assertSupervise());
		\learning\DateEnrollmentLib::fillConfirmedByDates($data->cDateSupervised);

		// La fiche d'une formation s'ouvre à qui l'encadre, brouillon compris (`Course::assertTraineeRead()`,
		// décidé le 2026-12-10) : la porte de la date a jugé le réseau et l'adhésion, il reste la ligne
		// d'encadrant, lue une fois par réseau et non par date.
		$coursesStaff = [];

		foreach($data->cDateSupervised as $eDate) {

			$eStructureCommunity = $eDate['course']['community'];
			$coursesStaff[$eStructureCommunity['id']] ??= \learning\StaffLib::getCoursesByUser($eStructureCommunity, $eUser);

			$eDate['course']['isReadable'] = in_array($eDate['course']['id'], $coursesStaff[$eStructureCommunity['id']], TRUE);

		}

		$data->cDateAnimable = \learning\DateLib::getAnimableOnline();

		$data->cDateEnrollment = \learning\DateEnrollmentLib::getUpcomingByUser($eUser, withCanceled: TRUE);
		\learning\DateEnrollmentLib::fillLosesLessonsByCourses($data->cDateEnrollment);
		\learning\VisioLib::fillZoomMeetingByEnrollments($data->cDateEnrollment);

		$data->cDateEnrollmentSurvey = \learning\DateEnrollmentLib::getSurveyOpenByUser($eUser);

		$cCourseEnrolled = \learning\EnrollmentLib::getByUser($eUser)->getColumnCollection('course', 'course');

		$cShareSection = \learning\ShareLib::getByUser($eUser);
		$cCourseSection = $cShareSection->getColumnCollection('course', 'course');

		$cCourseNetwork = \learning\ShareLib::getNetworkCoursesByUser($eUser);

		\learning\ShareLib::fillProposed($eUser, $cCourseNetwork);

		// Une formation inscrite se range dans « À suivre » ou « Suivies en entier », et ne paraît
		// plus sous son réseau ; une formation ouverte à une promotion se range sous la promotion,
		// qu'on s'y soit inscrit ou non.
		$cCourseProposed = $cCourseNetwork->find(fn(\learning\Course $eCourse) => $eCourse['proposed'], clone: FALSE);
		$cCourse = $cCourseEnrolled->find(fn(\learning\Course $eCourse) => $cCourseSection->offsetExists($eCourse['id']) === FALSE, clone: FALSE);

		// Les trois ensembles ne partagent aucune formation : chacune n'a qu'un élément à l'écran, qui
		// reçoit ses compteurs.
		$cCourseShown = new \Collection()
			->mergeCollection($cCourse, reindex: FALSE)
			->mergeCollection($cCourseSection, reindex: FALSE)
			->mergeCollection($cCourseProposed, reindex: FALSE);

		\learning\CourseLib::fillCounts($cCourseShown);
		\learning\ProgressLib::fillDone($eUser, $cCourseShown);

		foreach($cCourseSection as $eCourse) {
			$eCourse['eShare'] = \learning\ShareLib::getWindowByUserAndCourse($eUser, $eCourse);
		}

		foreach($cCourse as $eCourse) {

			// Une formation repassée en brouillon reste dans la liste de son inscrit, sans mener à une
			// fiche qu'il ne peut plus ouvrir. `getByUser()` a posé `canRead()` : reste l'état, ou le
			// droit d'écrire qui lit aussi le brouillon (`Course::assertRead()`).
			$eCourse['isReadable'] = ($eCourse->acceptRead() or $eCourse->assertWrite());

			$eCourse['remaining'] = $eCourse['lessons'] - $eCourse['done'];

			// Les totaux ne comptent que les leçons estimées : la soustraction rend zéro quand aucune
			// des leçons restantes ne l'est, que l'annotation de la carte lirait « il reste 0 min ».
			$remainingMinutes = ($eCourse['minutes'] ?? 0) - $eCourse['doneMinutes'];
			$eCourse['remainingMinutes'] = ($remainingMinutes > 0) ? $remainingMinutes : NULL;

		}

		$data->ccShareSection = $cShareSection->reindex(['key']);

		// Une section par réseau, par nom de réseau, chacune dans l'ordre de la règle : la date la plus
		// proche d'abord, puis l'en ligne.
		$data->ccCourseProposed = new \Collection();

		foreach($cCourseProposed as $eCourse) {

			$communityId = $eCourse['community']['id'];

			if($data->ccCourseProposed->offsetExists($communityId) === FALSE) {
				$data->ccCourseProposed[$communityId] = new \Collection();
			}

			$data->ccCourseProposed[$communityId][$eCourse['id']] = $eCourse;

		}

		$data->ccCourseProposed->sort(fn(\Collection $cCourseFirst, \Collection $cCourseSecond) => (
			\L::getCollator(TRUE)->compare($cCourseFirst->first()['community']['name'], $cCourseSecond->first()['community']['name']) ?:
			($cCourseFirst->first()['community']['id'] <=> $cCourseSecond->first()['community']['id'])
		));

		$data->cCourseRunning = $cCourse->find(fn(\learning\Course $eCourse) => $eCourse->isDone() === FALSE);
		$data->cCourseDone = $cCourse->find(fn(\learning\Course $eCourse) => $eCourse->isDone());
		$data->started = $data->cCourseRunning->find(fn(\learning\Course $eCourse) => $eCourse['started'])->count();
		$data->hasCatalog = \learning\LearningSetting::$active;

		throw new ViewAction($data);

	});
?>
