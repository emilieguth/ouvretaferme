<?php
/**
 * Les formations d'un groupe de formation ou d'un réseau, dans l'onglet « Formations » du groupe.
 *
 * L'équipe du groupe y entre : c'est elle qui les écrit. Les deux les listent en tableau ; un réseau
 * y ajoute ses dates et un filtre par type. Un membre d'un réseau qui n'est pas de l'équipe n'entre
 * que dans la liste, où il lit les formations que le réseau partage à ses structures (lot
 * glacons-parcours, choix 1 A) : elle a son propre bloc, le dernier du fichier.
 *
 * L'équipe y retrouve aussi les avis donnés sur ses formations, qu'elle marque lus pour toute
 * l'équipe, et ses encadrants.
 */
new Page(function($data) {

		\user\ConnectionLib::checkLogged();

		// Le droit avant `acceptLearning()`, qui lit les fonctionnalités du groupe : elles ne se lisent que sur le
		// groupe ouvert, ouvert sans migrer comme ses autres écrans.
		$data->eStructure = \structure\StructureLib::getById(INPUT('id'))->validate('canRead');

		if(($data->eStructure->isEducation() or $data->eStructure->isNetwork()) === FALSE) {
			throw new NotExpectedAction('Not a training community');
		}

		\structure\StructureLib::connectDatabase($data->eStructure, migrate: FALSE);

		if($data->eStructure->acceptLearning() === FALSE) {
			throw new NotExistsAction();
		}

		if($data->eStructure->getMember()->isRole('learning', \structure\Role::FULL) === FALSE) {
			throw new NotAllowedAction($data->eStructure);
		}

	})
	/**
	 * Les avis donnés sur les formations du groupe, au catalogue public ou non (lot glacons-parcours,
	 * choix 4 A), les nouveaux en tête de la première page.
	 */
	->get('/groupe/{id}/formations/avis', function($data) {

		$before = GET('before', '?int');

		$data->cReviewNew = ($before === NULL) ? \learning\ReviewLib::getNewByStructure($data->eStructure) : new Collection();
		$data->cReviewRead = \learning\ReviewLib::getReadByStructure($data->eStructure, $before, \learning\ReviewLib::READ_PER_PAGE + 1);
		$data->older = $data->cReviewRead->cut(\learning\ReviewLib::READ_PER_PAGE);

		$data->reviewsNew = \learning\ReviewLib::countNewByStructure($data->eStructure);

		throw new CommunityAction($data);

	})
	/**
	 * Les encadrants du groupe, que toute son équipe ajoute, corrige, désactive et supprime
	 * (`page/supervisor.p.php`), chacun avec le nombre de formations qu'il encadre.
	 */
	->get('/groupe/{id}/formations/encadrants', function($data) {

		$data->cSupervisor = \learning\SupervisorLib::getByCommunity($data->eStructure);
		$data->withAccount = \user\ConnectionLib::isSuper();

		throw new CommunityAction($data);

	})
	/**
	 * Les questions qu'un réseau pose à l'inscription à ses formations, que toute son équipe écrit
	 * (`page/enrollmentQuestion.p.php`). Seul un réseau inscrit par un formulaire.
	 */
	->get('/groupe/{id}/formations/questions', function($data) {

		$data->eStructure->validate('isNetwork');

		$data->cEnrollmentQuestion = \learning\EnrollmentQuestionLib::getByCommunity($data->eStructure, \learning\EnrollmentQuestion::ENROLLMENT);

		throw new CommunityAction($data);

	})
	/**
	 * Les questions du questionnaire de satisfaction que le réseau envoie après ses dates, et le texte
	 * qu'il place en tête, que toute son équipe écrit, comme les questions d'inscription.
	 */
	->get('/groupe/{id}/formations/questionnaire', function($data) {

		$data->eStructure->validate('isNetwork');

		$data->eCommunity = $data->eStructure->community();
		$data->cEnrollmentQuestion = \learning\EnrollmentQuestionLib::getByCommunity($data->eStructure, \learning\EnrollmentQuestion::SURVEY);

		throw new CommunityAction($data);

	})
	/**
	 * Les réponses au questionnaire de satisfaction de toutes les formations du réseau, une ligne par
	 * formation (`SurveyResponseLib::getByCommunity()`), et leur export.
	 */
	->get('/groupe/{id}/formations/questionnaire/reponses', function($data) {

		$data->eStructure->validate('isNetwork');

		$data->summary = \learning\SurveyResponseLib::getByCommunity($data->eStructure);

		throw new CommunityAction($data);

	})
	->get('exportSurveys', function($data) {

		$data->eStructure->validate('isNetwork');

		$summary = \learning\SurveyResponseLib::getByCommunity($data->eStructure);

		throw new CsvAction(new \learning\SurveyResponseUi()->getCommunityExport($summary), 'questionnaires-'.$data->eStructure['id'].'.csv');

	})
	/**
	 * Le droit d'écrire le texte d'introduction est celui d'écrire une question du questionnaire : il se
	 * lit sur une question neuve du réseau, qui n'est pas écrite.
	 */
	->get('updateSurveyIntro', function($data) {

		$data->eStructure->validate('isNetwork');

		\learning\EnrollmentQuestionLib::getCreateElement($data->eStructure, new \learning\Course(), \learning\EnrollmentQuestion::SURVEY)->validate('canWrite', 'acceptWrite');

		$data->eCommunity = $data->eStructure->community();

		throw new ViewAction($data);

	})
	->post('doUpdateSurveyIntro', function($data) {

		$data->eStructure->validate('isNetwork');

		\learning\EnrollmentQuestionLib::getCreateElement($data->eStructure, new \learning\Course(), \learning\EnrollmentQuestion::SURVEY)->validate('canWrite', 'acceptWrite');

		\learning\CommunityLib::updateSurveyIntro($data->eStructure, $_POST);

		throw new ReloadAction('learning', 'EnrollmentQuestion::surveyIntroUpdated');

	})
	->post('doReadAllReviews', function($data) {

		\learning\ReviewLib::readAllByStructure($data->eStructure);

		throw new ReloadAction();

	})
	/**
	 * Seul un réseau date ses formations, et donc reçoit des inscriptions à une date.
	 */
	->get('updateEnrollment', function($data) {

		$data->eStructure->validate('canManage', 'isNetwork');

		$data->eCommunity = $data->eStructure->community();

		throw new ViewAction($data);

	})
	->post('doUpdateEnrollment', function($data) {

		$data->eStructure->validate('canManage', 'isNetwork');

		\learning\CommunityLib::updateEnrollment($data->eStructure, $_POST);

		throw new ReloadAction('learning', 'DateEnrollment::settingsUpdated');

	})
	/**
	 * La page publique d'un réseau à diffuser : son adresse, le code qui l'embarque, et l'aperçu de
	 * ce que le code affiche, tant qu'elle a quelque chose à montrer, une date à venir d'une formation
	 * publiée ou une formation en ligne publiée.
	 */
	->get('/groupe/{id}/formations/integrer', function($data) {

		$data->eStructure->validate('canManage', 'isNetwork');

		$data->eCommunity = $data->eStructure->community();
		$data->withPublic = (
			\learning\DateLib::existsPublicByCommunity($data->eStructure) or
			\learning\CourseLib::existsPublicOnlineByCommunity($data->eStructure)
		);

		throw new CommunityAction($data);

	})
	/**
	 * Les dernières inscriptions reçues sur les dates à venir et les formations en ligne d'un réseau, en
	 * onglet de ses formations. Elles nomment des personnes : la page est dans le bloc de l'équipe.
	 */
	->get('/groupe/{id}/formations/inscriptions', function($data) {

		if($data->eStructure->isNetwork() === FALSE) {
			throw new NotExpectedAction('Not a network');
		}

		$data->cEnrollmentLast = \learning\NetworkHomeLib::getLastEnrollments($data->eStructure, \learning\DateEnrollmentLib::LAST_TAB);

		$data->reviewsNew = \learning\ReviewLib::countNewByStructure($data->eStructure);
		$data->datesUpcoming = \learning\DateLib::countUpcomingByCommunity($data->eStructure);

		throw new CommunityAction($data);

	});

/**
 * La liste, ouverte aussi au membre d'un réseau qui n'est pas de l'équipe : mêmes portes que le
 * premier bloc, sauf la dernière, que la route pose elle-même.
 */
new Page(function($data) {

		\user\ConnectionLib::checkLogged();

		// Le droit avant `acceptLearning()`, qui lit les fonctionnalités du groupe : elles ne se lisent que sur le
		// groupe ouvert, ouvert sans migrer comme ses autres écrans.
		$data->eStructure = \structure\StructureLib::getById(INPUT('id'))->validate('canRead');

		if(($data->eStructure->isEducation() or $data->eStructure->isNetwork()) === FALSE) {
			throw new NotExpectedAction('Not a training community');
		}

		\structure\StructureLib::connectDatabase($data->eStructure, migrate: FALSE);

		if($data->eStructure->acceptLearning() === FALSE) {
			throw new NotExistsAction();
		}

	})
	->get('/groupe/{id}/formations', function($data) {

		// Les formations que le réseau montre au membre, que la vue distingue de la liste de l'équipe,
		// puis celles du type retenu.
		$data->cCourseMember = new Collection();
		$data->cCourseShown = new Collection();

		// La vue de l'équipe est celle de qui écrit les formations, la même porte que les pages d'équipe
		// plus haut : un rôle que le réseau s'est donné avec le droit complet y entre.
		if($data->eStructure->getMember()->isRole('learning', \structure\Role::FULL) === FALSE) {

			$eUser = \user\ConnectionLib::getOnline();

			$cCourse = \learning\ShareLib::getNetworkCoursesByUserAndCommunity($eUser, $data->eStructure);

			// L'encadrement du réseau à qui le réseau ne montre aucune formation n'a rien à lire ici : il
			// encadre depuis les prochaines dates.
			if(
				$data->eStructure->isNetwork() and
				$cCourse->empty() and
				$data->eStructure->getMember()->isRole('learning', \structure\Role::LIMITED)
			) {
				throw new RedirectAction(\learning\DateUpcomingUi::url($data->eStructure));
			}

			if($data->eStructure->isNetwork() === FALSE or $cCourse->empty()) {
				throw new NotAllowedAction($data->eStructure);
			}

			// Le bandeau ne relit pas les formations que la page vient de lire (`Lime.s.php`).
			$data->hasLearningShared = TRUE;

			// Toutes les formations que le réseau montre au membre : celles où le compte est inscrit
			// avec son avancement, les autres avec « S'inscrire ».
			\learning\CourseLib::fillCounts($cCourse);
			\learning\ProgressLib::fillDone($eUser, $cCourse);
			\learning\ShareLib::fillProposed($eUser, $cCourse);

			$data->types = \learning\CourseLib::countByType($cCourse);
			$data->type = GET('type', [\learning\Course::ONSITE, \learning\Course::REMOTE, \learning\Course::MIXED, \learning\Course::ONLINE], NULL);

			$data->cCourseMember = $cCourse;
			$data->cCourseShown = ($data->type === NULL)
				? $cCourse
				: $cCourse->find(fn(\learning\Course $eCourse) => $eCourse['type'] === $data->type, clone: FALSE);

			// Le compteur du bouton « Dates » reprend les comptes que `fillCounts()` vient
			// de poser sur toutes les formations montrées, avant le filtre : seule une formation datée
			// en porte un.
			$data->datesUpcoming = array_sum($cCourse->find(fn(\learning\Course $eCourse) => $eCourse->isDated())->getColumn('dates'));

			$data->cCourse = new Collection();

			throw new CommunityAction($data);

		}

		$cCourse = \learning\CourseLib::getByCommunity($data->eStructure);

		// Un groupe sans formation n'a pas de liste à montrer : son onglet présente les formations, avec
		// le bouton qui ouvre le parcours de création (`course:create`).
		if($cCourse->empty()) {

			$data->eCourseStart = \learning\CourseLib::getCreateElement($data->eStructure)->validate('canCreate', 'acceptCreate');

			throw new CommunityAction($data);

		}

		$data->eCourseStart = new \learning\Course();

		// Le filtre « Type » d'un réseau compte toute la liste, puis la réduit au type retenu avant
		// les compteurs, qui ne se paient que pour les lignes affichées. Les demandes à confirmer se
		// lisent avant lui : leur colonne ne doit pas paraître ni disparaître d'un onglet du filtre à
		// l'autre. Le filtre clone les formations, qui gardent leur compte et leur marque.
		if($data->eStructure->isNetwork()) {

			\learning\DateEnrollmentLib::fillRequested($cCourse);
			\learning\EnrollmentLib::fillRequests($cCourse);
			\learning\CourseLib::fillCatalogBadge($cCourse);

			$data->withRequested = \learning\DateEnrollmentLib::hasRequested($data->eStructure, $cCourse);

			$data->types = \learning\CourseLib::countByType($cCourse);
			$data->type = GET('type', [\learning\Course::ONSITE, \learning\Course::REMOTE, \learning\Course::MIXED, \learning\Course::ONLINE], NULL);

			if($data->type !== NULL) {
				$cCourse = $cCourse->find(fn(\learning\Course $eCourse) => $eCourse['type'] === $data->type);
			}

		} else {
			$data->types = [];
			$data->type = NULL;
			$data->withRequested = FALSE;
		}

		\learning\CourseLib::fillCounts($cCourse);

		// Les chiffres d'un réseau comptent la liste du type retenu, et l'état choisi la réduit au
		// téléphone (`CourseUi::getNetworkTable()`), qui la rend donc entière. Un état dont le chiffre
		// est nul n'a pas de lien, il ne filtre donc pas : le lien était périmé.
		if($data->eStructure->isNetwork()) {

			$data->states = \learning\CourseLib::countByState($cCourse);
			$data->state = GET('state', \learning\CourseLib::STATES, NULL);

			if($data->state !== NULL and $data->states[$data->state] === 0) {
				$data->state = NULL;
			}

		} else {
			$data->states = [];
			$data->state = NULL;
		}

		\learning\EnrollmentLib::fillReaders($cCourse);
		\learning\DateSheetLib::fillCountByCourse($cCourse);
		\learning\DateEnrollmentLib::fillCountByCourse($cCourse);

		// Seul le tableau d'un groupe de formation dit à qui ses formations sont ouvertes, mais les deux
		// tableaux lisent le nombre de partages, qui ouvre l'accès au suivi.
		\learning\ShareLib::fillShares($cCourse);

		$data->cCourse = $cCourse;
		$data->reviewsNew = \learning\ReviewLib::countNewByStructure($data->eStructure);
		$data->datesUpcoming = $data->eStructure->isNetwork() ? \learning\DateLib::countUpcomingByCommunity($data->eStructure) : 0;

		throw new CommunityAction($data);

	})
	/**
	 * Les dates à venir de toutes les formations d'un réseau, dans l'ordre du calendrier, en page
	 * sœur de la liste. Les portes se suivent dans cet ordre : un groupe de formation ne date pas ses
	 * formations, l'équipe lit toutes les dates, brouillons compris, avec leurs comptes, et le membre
	 * qui n'est pas de l'équipe ne lit que celles des formations que le réseau lui ouvre, avec son
	 * inscription. L'encadrement y lit aussi les dates passées des formations qu'il encadre, et l'équipe
	 * celles qui attendent leurs certificats VIVEA (`DateLib::STATE_CLOSING`).
	 */
	->get('/groupe/{id}/formations/dates', function($data) {

		if($data->eStructure->isNetwork() === FALSE) {
			throw new NotExpectedAction('Not a network');
		}

		$data->isTeam = $data->eStructure->getMember()->isRole('learning', \structure\Role::FULL);

		// La liste où mène la ligne de « À faire » qui compte les dates à certifier : leur seule lecture, celle
		// de l'accueil, sans les dates à venir.
		$data->closing = ($data->isTeam and GET('state') === \learning\DateLib::STATE_CLOSING);

		if($data->closing) {

			$cDateClosing = \learning\NetworkHomeLib::getClosing(\learning\CourseLib::getByCommunity($data->eStructure))['cDateCertificate'];

			$data->closingDates = $cDateClosing->count();
			$data->cDateClosingReady = $cDateClosing->find(fn(\learning\Date $eDate) => $eDate['certificateHash'] !== NULL);
			$data->ccDateClosing = \learning\DateLib::groupByMonth($cDateClosing->find(fn(\learning\Date $eDate) => $eDate['certificateHash'] === NULL));

		} else if($data->isTeam) {

			$data->cDate = \learning\DateLib::getUpcomingByCourses(\learning\CourseLib::getByCommunity($data->eStructure));

			\learning\DateEnrollmentLib::fillCounts($data->cDate);

			// Les chiffres comptent toutes les dates, et l'état choisi les réduit au téléphone
			// (`DateUpcomingUi::getTeamList()`), qui les rend donc toutes. Un état dont le chiffre est nul
			// n'a pas de lien, il ne filtre donc pas : le lien était périmé.
			$data->states = \learning\DateLib::countByState($data->cDate);
			$data->state = GET('state', \learning\DateLib::STATES, NULL);

			if($data->state !== NULL and $data->states[$data->state] === 0) {
				$data->state = NULL;
			}

			$data->ccDate = \learning\DateLib::groupByMonth($data->cDate);
			$data->datesByMonth = \learning\DateLib::countByMonth($data->ccDate, $data->state);

			// La tête des formations, commune à leurs trois onglets.
			$data->reviewsNew = \learning\ReviewLib::countNewByStructure($data->eStructure);

		} else {

			$eUser = \user\ConnectionLib::getOnline();

			$cCourse = \learning\ShareLib::getNetworkCoursesByUserAndCommunity($eUser, $data->eStructure);

			// L'encadrement du réseau (`Role::LIMITED`) voit les dates des formations publiées du réseau
			// et de celles qu'il encadre : les inscrits de la date pour ces dernières (`Course::canRunDates()`,
			// une requête par formation qu'il encadre, déjà filtrées par `StaffLib::getCoursesByUser()`).
			// Seule l'équipe du réseau ajoute un encadrant à une formation : sans fiche active, que le
			// réseau crée, il n'en encadre aucune et lit les dates seules.
			$data->isRun = FALSE;
			$data->ccDateRun = new Collection();
			$data->ccDateRunPast = new Collection();
			$data->cCourseSupervised = new Collection();
			$data->joinable = FALSE;
			$data->joinableUnverified = FALSE;

			if($data->eStructure->getMember()->isRole('learning', \structure\Role::LIMITED)) {

				$data->isRun = TRUE;

				$coursesRun = \learning\StaffLib::getCoursesByUser($data->eStructure, $eUser);

				$cCourseRun = \learning\CourseLib::getByCommunity($data->eStructure)->find(fn(\learning\Course $eCourse) => (
					$eCourse['status'] !== \learning\Course::DRAFT or
					in_array($eCourse['id'], $coursesRun, TRUE)
				));

				foreach($cCourseRun as $eCourse) {

					$supervised = in_array($eCourse['id'], $coursesRun, TRUE);

					$eCourse['canRunDates'] = ($supervised and $eCourse->canRunDates());

					// La rangée d'une formation qu'il n'encadre pas mène à sa fiche quand il la lit.
					$eCourse['readable'] = ($eCourse['canRunDates'] === FALSE and $eCourse->assertPublicRead());

				}

				$data->ccDateRun = \learning\DateLib::groupByMonth(\learning\DateLib::getUpcomingByCourses($cCourseRun));

				// Les formations qu'il encadre ouvrent la page, chacune vers sa fiche, avec sa prochaine date.
				// Une fiche du réseau à son adresse, saisie avant sa connexion, attend qu'il la rejoigne
				// (`supervisor:doJoin`), ou qu'il vérifie son adresse.
				$data->cCourseSupervised = $cCourseRun->find(fn(\learning\Course $eCourse) => $eCourse['canRunDates']);
				\learning\DateLib::fillUpcoming($data->cCourseSupervised);

				$data->joinable = \learning\SupervisorLib::hasJoinable($data->eStructure, $eUser);
				$data->joinableUnverified = \learning\SupervisorLib::hasJoinableUnverified($data->eStructure, $eUser);
				$data->eUserOnline = $eUser;

				// Ses dates passées, des seules formations dont il lit les inscrits : il y retrouve la liste
				// de chaque date, et les réponses au questionnaire de celles qu'il a animées
				// (`Date::canReadSurvey()`).
				$data->ccDateRunPast = \learning\DateLib::groupByMonth(\learning\DateLib::getPastByCourses($cCourseRun->find(fn(\learning\Course $eCourse) => $eCourse['canRunDates'])));

			}

			if($cCourse->empty() and $data->isRun === FALSE) {
				throw new NotAllowedAction($data->eStructure);
			}

			// Le bandeau ne relit pas les formations que la page vient de lire (`Lime.s.php`). La tête
			// s'en sert aussi : sans formation montrée, `/groupe/{id}/formations` renvoie l'encadrant ici,
			// et n'est pas un retour (`DateUpcomingUi::getTitle()`).
			$data->hasLearningShared = $cCourse->notEmpty();

			// La lecture d'une formation datée coûte une requête (`Course::isConfirmedTrainee()`) : elle se
			// pose une fois par formation, que ses dates partagent (`DateLib::getUpcomingByCourses()`).
			foreach($cCourse as $eCourse) {
				$eCourse['readable'] = $eCourse->canRead();
			}

			$data->cDate = \learning\DateLib::getUpcomingByCourses($cCourse);

			\learning\DateEnrollmentLib::fillForCourse($data->cDate, $eUser);
			\learning\DateEnrollmentLib::fillLosesLessonsByDates($data->cDate);

			// La page publique du réseau, où s'inscrit le membre qui ne lit pas encore la formation, et
			// celui qui paie sa place (`DateEnrollmentUi::getFicheAction()`).
			$data->eCommunity = $data->eStructure->community();

			foreach($data->cDate as $eDate) {
				$eDate['eCommunity'] = $data->eCommunity;
			}

			$data->ccDate = \learning\DateLib::groupByMonth($data->cDate);

		}

		throw new CommunityAction($data);

	});
?>
