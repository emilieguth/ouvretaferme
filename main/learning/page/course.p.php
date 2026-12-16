<?php
/**
 * Une formation : sa fiche, lue par le lecteur, et son éditeur, tenu par son auteur.
 *
 * L'auteur est l'équipe Ouvretaferme (`community` nul, droits d'administrateur) ou l'équipe d'un
 * groupe de formation ou d'un réseau. Les deux éditent à la même adresse : seul le gabarit change,
 * l'administration pour l'une, les écrans du groupe pour l'autre.
 */

/**
 * Le gabarit de l'éditeur suit l'auteur : une formation de groupe s'édite parmi les écrans du
 * groupe, qui demandent la structure entière.
 */
$renderEdition = function($data, string $view) {

	if($data->eCourse->isTeam()) {
		throw new ViewAction($data, ':'.$view);
	}

	$data->eStructure = \structure\StructureLib::getById($data->eCourse['community']);

	throw new CommunityAction($data, ':'.$view.'Community');

};

/**
 * La diffusion de la formation, onglet d'une formation en ligne et section de l'organisation d'une
 * formation à dates : la page publique du réseau, dont elle donne l'adresse, et ses membres, que
 * `CourseLib::fillEditionHead()` a déjà comptés avec leur annonce (`members`, `cShare`), et ceux que l'e-mail
 * déjà parti n'a pas atteints (`unannounced`). Le catalogue public n'y
 * paraît que sous `acceptCatalog()` : où en est sa demande, le paiement de la formation en ligne, et
 * la carte que le catalogue montrera, préparée comme le catalogue la prépare pour un visiteur.
 * `offered` dit si la formation peut se proposer au catalogue (`Course::catalog.offer`). Les deux
 * réponses voyagent sur la formation, que l'écran reçoit. `fillCounts()` pose aussi les dates à
 * venir que la carte lit (`DateLib::fillUpcoming()`).
 */
$loadEditionDiffusion = function(\learning\Course $eCourse): void {

	$eCourse['eCommunity'] = $eCourse['community']->community();
	$eCourse['withCatalog'] = $eCourse->acceptCatalog();

	// Les membres d'un réseau qui n'ont pas reçu l'e-mail déjà parti, comme ceux arrivés depuis, que
	// le deck propose de prévenir : ceux que le renvoi atteindrait (`ShareLib::claimAnnounceMembers()`).
	$eCourse['unannounced'] = (
		$eCourse->isNetwork() and
		$eCourse['cShare']->notEmpty() and
		$eCourse->acceptShareAudience()
	) ? \learning\ShareLib::getAnnounceTargets($eCourse, $eCourse['cShare'])->count() : 0;

	if($eCourse['withCatalog']) {

		$cCourse = new Collection([$eCourse['id'] => $eCourse]);

		\learning\CourseLib::fillCounts($cCourse);
		\learning\CourseLib::fillGoals($cCourse);
		\learning\ProgressLib::fillDone(new \user\User(), $cCourse);

		$eCourse['offered'] = \learning\CourseLib::isOffered($eCourse);

	}

};

/**
 * Les dates de l'onglet Dates, préparées comme l'éditeur les montre : leurs chiffres, à qui
 * partirait le lien de la visio et l'adresse d'inscription que leur roue copie. L'éditeur les lit
 * ainsi, et la pause de la formation, qui redessine chacune d'elles.
 */
$loadEditionDates = function(\learning\Course $eCourse): \Collection {

	$cDate = $eCourse->isDated()
		? \learning\DateLib::getByCourse($eCourse)
		: new Collection();

	\learning\DateEnrollmentLib::fillCounts($cDate);
	\learning\DateEnrollmentLib::fillLinkRecipients($cDate);
	\learning\DateEnrollmentLib::fillPublicUrl($eCourse, $cDate);
	\learning\VisioLib::fillZoomMeeting($cDate);
	\learning\VisioLib::fillZoomGuestCount($eCourse);

	return $cDate;

};

/**
 * Dupliquer copie une formation dans son groupe, par qui peut la modifier.
 */
$getDuplicate = function(): array {

	$eCourse = \learning\CourseLib::getById(INPUT('id'))->validate('canUpdate', 'acceptUpdate');

	$eCourseNew = \learning\CourseLib::getCreateElement($eCourse['community'])->validate('canCreate', 'acceptCreate');

	return [$eCourse, $eCourseNew];

};

new Page()
	->get('/formation/{id}', function($data) {

		$data->eCourse = \learning\CourseLib::getById(GET('id'))->validate();

		if($data->eCourse->acceptLearning() === FALSE) {
			throw new NotExistsAction();
		}

		// La formation des articles se lit à leurs adresses. Temporaire (302) : dépubliée, elle reprend sa fiche
		if($data->eCourse->isArticles()) {
			throw new RedirectAction(\learning\HelpArticleUi::URL_ARTICLES, httpStatus: 'HTTP/1.1 302 Found');
		}

		// La fiche d'une formation qui s'offre à l'inscription se lit sans compte ni droit de lecture :
		// c'est d'elle qu'on s'inscrit.
		if($data->eCourse->assertPublicRead() === FALSE) {
			\user\ConnectionLib::checkLogged();
		}

		$data->eCourse->validate('assertTraineeRead');

		$eUser = \user\ConnectionLib::getOnline();

		$data->cChapter = \learning\ChapterLib::getByCourse($data->eCourse);
		$data->cStaff = \learning\StaffLib::getByCourse($data->eCourse);

		$data->eEnrollment = \learning\EnrollmentLib::getByUserAndCourse($eUser, $data->eCourse);
		// L'inscription quittée garde l'attestation d'une formation finie (`CourseUi::getStart()`).
		$data->eCourse['eEnrollmentLeft'] = $data->eEnrollment->empty() ? \learning\EnrollmentLib::getLeftByUserAndCourse($eUser, $data->eCourse) : new \learning\Enrollment();
		// Une ligne par compte et par formation : une inscription confirmée exclut la demande.
		$data->eCourse['eEnrollmentRequest'] = $data->eEnrollment->empty() ? \learning\EnrollmentLib::getRequestByUserAndCourse($eUser, $data->eCourse) : new \learning\Enrollment();
		$data->cProgress = \learning\ProgressLib::getDoneByUserAndCourse($eUser, $data->eCourse);

		\learning\ProgressLib::fillChapterDone($data->cChapter, $data->cProgress);
		\learning\LessonLib::fillChapterFormat($data->cChapter);

		// Le nombre de leçons compte les leçons vides, comme `Course::isDone()` ; leur durée ne compte
		// pas (`ChapterLib::getByCourse()`).
		$data->eCourse['lessons'] = \learning\ChapterLib::countLessons($data->cChapter);
		$data->eCourse['minutes'] = \learning\ChapterLib::sumMinutes($data->cChapter);
		$data->eCourse['done'] = $data->cProgress->count();
		\learning\ProgressLib::fillStarted($eUser, new Collection([$data->eCourse]));

		// Sans leçon, chaque date pointée délivre son attestation de présence (lot L8f).
		$data->eCourse['cDateEnrollmentAttended'] = ($eUser->notEmpty() and $data->eCourse->isDated() and $data->eCourse['lessons'] === 0)
			? \learning\DateEnrollmentLib::getPresenceByCourse($data->eCourse, $eUser)
			: new Collection();

		$data->cStructure = $eUser->empty() ? new Collection() : \learning\EnrollmentLib::getStructures();
		$data->isLogged = $eUser->notEmpty();
		$data->hasCatalog = \learning\LearningSetting::$active;

		// Le compte d'un visiteur se crée sur place tant que les formations sont ouvertes à tous
		// (`account.p.php`) ; fermées, la première leçon le renvoie à la connexion.
		$data->eCourse['withAccountCreate'] = $data->hasCatalog;

		$data->eCourse['canProgress'] = $data->eCourse->canProgress();
		$data->eCourse['canFollow'] = $data->eCourse->canFollow($data->eEnrollment);
		$data->eCourse['eLessonFirst'] = \learning\CourseLib::getFirstLinked($data->cChapter, $data->eCourse);
		$data->eCourse['eLessonResume'] = \learning\CourseLib::getResume($data->cChapter, $data->cProgress, $data->eCourse);
		$data->eCourse['acceptEnrollment'] = new \learning\Enrollment(['user' => $eUser, 'course' => $data->eCourse])->acceptCreate();

		$data->eCourse['withEnroll'] = $data->eCourse->isEnrollFirst();

		// Le compte créé sur place revient ici, le panneau d'inscription ouvert, quand l'inscription
		// peut partir en demande (`account:doCreate`).
		$data->eCourse['withEnrollPanel'] = ($eUser->notEmpty() and get_exists('enroll'));

		// Les leçons ne s'ouvrent qu'à l'inscrit : avant, le menu ne les liste pas, et le programme les
		// montre sans y mener.
		$data->cChapterMenu = $data->eCourse['withEnroll'] ? new Collection() : $data->cChapter;

		$data->eCourse['isDateConfirmed'] = ($data->eCourse->isDated() and \learning\DateEnrollmentLib::hasConfirmed($eUser, $data->eCourse));
		\learning\ResponseLib::fillCourseQuiz($eUser, $data->eCourse, $data->cChapter);
		$data->eCourse['eShare'] = \learning\ShareLib::getWindowByUserAndCourse($eUser, $data->eCourse);
		\learning\ReviewLib::fillCourse($data->eCourse, $eUser);

		$data->cDate = $data->eCourse->isDated()
			? \learning\DateLib::getUpcomingByCourse($data->eCourse)
			: new Collection();

		// La tête ne dit un prix que si toutes les dates planifiées à venir disent le même, lues comme
		// la carte les lit : `cDate` garde aussi les dates annulées.
		\learning\DateLib::fillUpcoming(new Collection([$data->eCourse]));

		\learning\DateEnrollmentLib::fillForCourse($data->cDate, $eUser);

		// Hors de ses lecteurs, la fiche ne se lit que de ses inscrits, qui gardent leurs dates et n'en
		// ont pas d'autre où s'inscrire, et de ses encadrants, qui les lisent toutes
		// (`Course::assertTraineeRead()`).
		if(
			$data->eCourse->assertPublicRead() === FALSE and
			$data->eCourse->isStaffUser() === FALSE
		) {
			$data->cDate = $data->cDate->find(fn(\learning\Date $eDate) => $eDate['eDateEnrollment']->isOpen());
		}

		// Qui encadre les dates lit sur chacune ses places confirmées et le lien à envoyer, et ouvre ses
		// inscrits ; qui encadre une formation en ligne en ouvre la grille de suivi (`Course::canReadTrack()`).
		$data->eCourse['canRunDates'] = (
			$data->eCourse->isDated() and
			$data->eCourse->canRunDates()
		);

		if($data->eCourse['canRunDates']) {
			\learning\DateEnrollmentLib::fillCounts($data->cDate);
			\learning\DateEnrollmentLib::fillLinkRecipients($data->cDate);
		}

		// Qui écrit la formation a le suivi dans son éditeur : la fiche n'en donne l'entrée qu'aux autres.
		$data->eCourse['withTrack'] = (
			$data->eCourse->canUpdate() === FALSE and
			$data->eCourse->assertReadTrack()
		);

		\learning\DateEnrollmentLib::fillLosesLessons($data->eCourse, $data->cDate->getColumnCollection('eDateEnrollment'));

		// Qui a déjà sa ligne, inscription, demande ou place à une date, ne lit pas la pause en tête
		// de la fiche : elle ne ferme que les nouvelles inscriptions.
		$data->eCourse['hasEnrollmentLine'] = (
			$data->eEnrollment->notEmpty() or
			$data->eCourse['eEnrollmentRequest']->notEmpty() or
			$data->eCourse['isDateConfirmed'] or
			$data->cDate->find(fn(\learning\Date $eDate) => $eDate['eDateEnrollment']->isOpen())->notEmpty()
		);

		// Le réseau se lit une fois : son réglage des formations en ligne décide du bouton
		// « S'inscrire », et un visiteur s'inscrit sur la page publique de la date, dont l'adresse est
		// celle du réseau.
		$isVisitor = ($eUser->empty() and $data->cDate->notEmpty());

		$eCommunity = ($data->eCourse->isNetwork() or $isVisitor)
			? \structure\CommunityLib::getByStructure($data->eCourse['community'])
			: new \structure\Community();

		$data->eCourse['onlineConfirm'] = \learning\EnrollmentLib::getOnlineConfirmByCommunity($data->eCourse, $eCommunity);
		\learning\EnrollmentLib::fillPanel($data->eCourse, $eUser);

		// L'adresse publique d'une date, où s'inscrit le visiteur, et tout compte sur une place qu'il
		// paie (`DateEnrollmentUi::getFicheAction()`).
		foreach($data->cDate as $eDate) {
			$eDate['eCommunity'] = $eCommunity;
		}

		// Sans date planifiée à venir, aucune pile ne porte le lien vers le site de l'organisme (lot
		// annuaire) : la fiche le pose alors en tête. Une date annulée ne porte pas de porte.
		$data->eCourse['hasDatePlanned'] = $data->cDate->contains(fn(\learning\Date $eDate): bool => $eDate['status'] === \learning\Date::PLANNED);

		throw new ViewAction($data);

	})
	/**
	 * L'attestation de suivi (F69), calculée à la demande et jamais stockée : elle se délivre au
	 * compte inscrit qui a suivi toutes les leçons, comme la fiche la compte (`Course::isDone()`), et au
	 * compte qui a quitté la formation après l'avoir finie, tant qu'elle est publiée.
	 * Le PDF se rend par l'adresse signée de `pdf:attestation`, que le navigateur sans tête lit sans
	 * compte connecté : c'est ici, et seulement ici, que se jugent le droit et l'état.
	 */
	->get('/formation/{id}/attestation', function($data) {

		$eCourse = \learning\CourseLib::getById(GET('id'))->validate();

		$eUser = \user\ConnectionLib::getOnline();

		$eEnrollment = \learning\EnrollmentLib::getByUserAndCourse($eUser, $eCourse);
		$eEnrollmentLeft = $eEnrollment->empty() ? \learning\EnrollmentLib::getLeftByUserAndCourse($eUser, $eCourse) : new \learning\Enrollment();

		// Quitter une formation finie ne retire pas l'attestation (décidé le 2026-12-11) : la personne
		// partie n'a plus la lecture, la formation doit seulement vivre encore.
		if($eEnrollmentLeft->notEmpty()) {
			$eCourse->validate('acceptRead');
			$eEnrollment = $eEnrollmentLeft;
		} else {
			$eCourse->validate('assertRead');
			$eEnrollment->validate();
		}

		$cChapter = \learning\ChapterLib::getByCourse($eCourse);

		$eCourse['lessons'] = \learning\ChapterLib::countLessons($cChapter);
		$eCourse['done'] = \learning\ProgressLib::getDoneByUserAndCourse($eUser, $eCourse)->count();

		if($eCourse->acceptAttestation($eEnrollment) === FALSE) {
			throw new NotAllowedAction();
		}

		$content = \main\PdfLib::build('/learning/pdf:attestation?id='.$eCourse['id'].'&user='.$eEnrollment['user']['id'], footer: \main\PdfUi::getPagingFooter());

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new PdfAction($content, \learning\AttestationUi::getFilename($eCourse));

	})
	/**
	 * L'éditeur, un onglet par page (`CourseUi::getEdition()`) : l'adresse dit lequel (`?tab=`), le
	 * premier qui existe pour la formation quand elle n'en dit aucun. Seul l'onglet demandé se
	 * prépare, la tête étant celle de tous (`CourseLib::fillEditionHead()`). La diffusion d'une formation à dates
	 * est une section de son organisation (05/11) : `?tab=diffusion`, posé par les liens d'avant, y
	 * mène. L'origine (`?origin=`) dit la liste où ramène la flèche de la tête.
	 */
	->get('/formation/{id}/edition', function($data) use($renderEdition, $loadEditionDates, $loadEditionDiffusion) {

		$data->eCourse = \learning\CourseLib::getById(GET('id'))->validate('canUpdate', 'acceptUpdate');

		$data->origin = GET('origin', \learning\CourseUi::ORIGINS, '');

		\learning\CourseLib::fillEditionHead($data->eCourse);

		$data->withDiffusion = $data->eCourse->acceptDiffusion();

		$tabs = \learning\CourseUi::getEditionNames($data->eCourse, $data->withDiffusion);
		$tab = GET('tab');

		if(
			$tab === 'diffusion' and
			$data->eCourse->isDated()
		) {
			$tab = 'organisation';
		}

		$data->tab = in_array($tab, $tabs, TRUE) ? $tab : $tabs[0];

		$data->cChapter = new Collection();
		$data->cDate = new Collection();
		$data->cStaff = new Collection();

		switch($data->tab) {

			case 'dates' :
				$data->cDate = $loadEditionDates($data->eCourse);
				break;

			case 'lessons' :

				$data->cChapter = \learning\ChapterLib::getByCourse($data->eCourse);
				\learning\ChapterLib::fillHolds($data->eCourse, $data->cChapter);
				\learning\LessonLib::fillChapterFormat($data->cChapter);

				$data->eCourse['lessons'] = \learning\ChapterLib::countLessons($data->cChapter);
				$data->eCourse['minutes'] = \learning\ChapterLib::sumMinutes($data->cChapter);
				break;

			case 'details' :

				// Les lecteurs et les demandes de la ligne Suivi.
				$cCourse = new Collection([$data->eCourse['id'] => $data->eCourse]);
				\learning\EnrollmentLib::fillReaders($cCourse);
				\learning\EnrollmentLib::fillRequests($cCourse);
				break;

			case 'staff' :
				$data->cStaff = \learning\StaffLib::getByCourse($data->eCourse);
				$data->eCourse['eSupervisorContact'] = \learning\SupervisorLib::getContactByCourse($data->eCourse);
				\learning\SupervisorLib::fillStates($data->eCourse['community'], $data->cStaff->getColumnCollection('supervisor'));
				break;

			case 'organisation' :

				// La prochaine date (`eDateNext`), que la clôture des inscriptions et la carte du catalogue lisent.
				\learning\DateLib::fillUpcoming(new Collection([$data->eCourse]));

				if($data->withDiffusion) {
					$loadEditionDiffusion($data->eCourse);
				}
				break;

			case 'diffusion' :
				$loadEditionDiffusion($data->eCourse);
				break;

		}

		if(
			$data->eCourse->acceptEnrollmentQuestions() and
			$data->tab === \learning\CourseUi::getEditionEnrollmentTab($data->eCourse)
		) {
			\learning\EnrollmentQuestionLib::fillByCourse($data->eCourse);
		}

		if(
			$data->eCourse->acceptSurveyQuestions() and
			$data->tab === \learning\CourseUi::getEditionEnrollmentTab($data->eCourse)
		) {
			\learning\EnrollmentQuestionLib::fillSurveyByCourse($data->eCourse);
		}

		$renderEdition($data, 'edition');

	})
	/**
	 * Le Bilan d'une formation en ligne, sous les onglets de l'éditeur mais sur une page à elle, parce
	 * que sa période, choisie à côté du titre, gouverne tout l'écran. Une formation à dates n'en a pas
	 * (`acceptUsage()`). Les chiffres sont ceux de `GET course/{id}/usage` (`UsageLib::get()`). Le pas
	 * se lit après la période, qui dit lesquels elle admet, et l'indicateur choisi n'est que de l'écran.
	 */
	->get('/formation/{id}/bilan', function($data) use($renderEdition) {

		$data->eCourse = \learning\CourseLib::getById(GET('id'))->validate('canUpdate', 'acceptUpdate', 'acceptUsage');

		\learning\CourseLib::fillEditionHead($data->eCourse);

		// Le Bilan rapporte ses taux aux inscrits.
		\learning\EnrollmentLib::fillReaders(new Collection([$data->eCourse['id'] => $data->eCourse]));

		$data->cChapter = \learning\ChapterLib::getByCourse($data->eCourse);

		$data->withDiffusion = $data->eCourse->acceptDiffusion();

		$period = GET('period', \learning\UsageLib::PERIODS, \learning\UsageLib::PERIOD_DEFAULT);
		$steps = \learning\UsageLib::getSteps($period);
		$step = GET('step', $steps, \learning\UsageLib::STEP_DEFAULT);

		$data->usage = \learning\UsageLib::get($data->eCourse, $data->cChapter, $period, $step);
		$data->usage['steps'] = $steps;
		$data->indicator = GET('indicator', \learning\UsageUi::INDICATORS, \learning\UsageUi::INDICATOR_DEFAULT);

		$renderEdition($data, 'bilan');

	})
	/**
	 * Le parcours de création, une fois la formation écrite : ses étapes y reviennent par leur nom,
	 * et il s'ouvre sur la troisième, la première date ou le premier module selon le type. Le module
	 * prend le numéro qui suit ceux de la formation, que le champ montre en préfixe.
	 */
	->get('/formation/{id}/demarrer', function($data) use($renderEdition) {

		$data->eCourse = \learning\CourseLib::getById(GET('id'))->validate('canUpdate', 'acceptUpdate');

		\learning\CourseLib::fillChoices($data->eCourse);

		\learning\CourseLib::fillCounts(new Collection([$data->eCourse]));

		$step = GET('etape', ['type', 'formation'], NULL);

		if(
			$step === 'type' and
			$data->eCourse->isNetwork() === FALSE
		) {
			$step = NULL;
		}

		$data->step = $step ?? ($data->eCourse->isDated() ? 'date' : 'module');

		if($data->step === 'formation') {
			$data->eCourse['missingForPublication'] = \learning\CourseLib::getMissingForPublication($data->eCourse, \learning\ChapterLib::getByCourse($data->eCourse));
		}

		$renderEdition($data, 'start');

	})
	/**
	 * L'ancienne page Mode de diffusion et catalogue, devenue l'onglet Diffusion de l'éditeur (retour
	 * du 03/10, point 5). L'adresse reste, pour les liens déjà posés, et mène à l'onglet
	 * avec les mêmes portes.
	 */
	->get('/formation/{id}/catalogue', function($data) {

		$eCourse = \learning\CourseLib::getById(GET('id'))->validate('canUpdate', 'acceptDiffusion');

		throw new PermanentRedirectAction(\learning\CatalogUi::urlCourse($eCourse));

	})
	->get('duplicate', function($data) use($getDuplicate) {

		[$data->eCourse, $data->eCourseNew] = $getDuplicate();

		$data->cChapter = \learning\ChapterLib::getByCourse($data->eCourse);
		$data->eCourse['lessons'] = \learning\ChapterLib::countLessons($data->cChapter);
		\learning\DateLib::fillUpcoming(new Collection([$data->eCourse]));

		throw new ViewAction($data);

	})
	->post('doDuplicate', function($data) use($getDuplicate) {

		[$eCourse, $eCourseNew] = $getDuplicate();

		$fw = new FailWatch();

		$eCourseNew->build(['name'], $_POST, new PropertyList('create'));

		$fw->validate();

		$eCourseCopy = \learning\CourseLib::duplicate($eCourse, $eCourseNew);

		throw new RedirectAction(\learning\CourseUi::urlEdition($eCourseCopy).'?success=learning\\Course::duplicated');

	})
	->post('doUpdatePositions', function($data) {

		$eCourse = \learning\CourseLib::getById(POST('id'))->validate('canUpdate', 'acceptUpdate');

		$positions = json_decode(POST('positions'), TRUE);

		if(is_array($positions) === FALSE) {
			throw new NotExpectedAction('Positions');
		}

		$fw = new FailWatch();

		\learning\ChapterLib::updatePositions($eCourse, array_map(intval(...), $positions));

		$fw->validate();

		throw new VoidAction();

	})
	/**
	 * Le groupe de la sous-thématique, rechargé quand la thématique change dans le formulaire d'une
	 * formation, écrite ou en création. Une formation déjà écrite garde sa sous-thématique quand on
	 * revient à sa thématique ; ailleurs, le choix repart de zéro. Les sous-thématiques sont lisibles
	 * de tous (`Subtheme::canRead()`) : sans formation, la route ne demande aucun droit.
	 */
	->post('getSubthemeField', function($data) {

		if(POST('id')) {
			$data->eCourse = \learning\CourseLib::getById(POST('id'))->validate('canUpdate');
		} else {
			$data->eCourse = new \learning\Course([
				'subtheme' => new \learning\Subtheme(),
			]);
		}

		$data->columns = (POST('columns', 'int') === 1) ? 1 : 2;

		$data->eCourse['theme'] = \learning\ThemeLib::getById(POST('theme'));
		$data->eCourse['cSubtheme'] = \learning\SubthemeLib::getByTheme($data->eCourse['theme']);

		if(
			$data->eCourse['subtheme']->notEmpty() and
			$data->eCourse['cSubtheme']->offsetExists($data->eCourse['subtheme']['id']) === FALSE
		) {
			$data->eCourse['subtheme'] = new \learning\Subtheme();
		}

		throw new ViewAction($data);

	});

/**
 * Un panneau ouvert depuis « Avant de publier » le dit par son adresse, puis par son formulaire, jamais
 * par `HTTP_REFERER` : la correction enregistrée y ramène par l'historique, où la liste se redessine
 * (`CourseUi::getOriginClose()`). Sans origine, la page dessous se recharge.
 */
$getOrigin = fn(): string => GET('origin', [\learning\CourseUi::ORIGIN_PUBLISH], '');

$getBack = fn(string $fqn): Action => (POST('origin') === \learning\CourseUi::ORIGIN_PUBLISH)
	? new BackAction('learning', $fqn)
	: new ReloadAction('learning', $fqn);

new \learning\CoursePage()
	->getCreateElement(function($data) {

		$community = INPUT('community', '?int');

		return \learning\CourseLib::getCreateElement(
			$community === NULL ? new \structure\Structure() : \structure\StructureLib::getById($community)->validate(),
			INPUT('type', [\learning\Course::ONSITE, \learning\Course::REMOTE, \learning\Course::ONLINE], \learning\Course::ONLINE)
		);

	})
	/**
	 * Le parcours de création, avant que la formation ne soit écrite : le type dans un réseau, puis
	 * la formation, que `doCreate` écrit. Une adresse de réseau qui ne porte pas de type, ou qui y
	 * ramène par le nom de l'étape (`etape`), s'ouvre sur le type ; le type posté par l'étape, ou
	 * par le bouton d'un filtre vide, mène à la formation. L'étape envoyée sans type, qui demande la
	 * formation (`etape=formation`), est refusée sous les tuiles.
	 */
	->create(function($data) use($renderEdition) {

		$type = GET('type', [\learning\Course::ONSITE, \learning\Course::REMOTE, \learning\Course::ONLINE], NULL);

		if($data->e->isNetwork()) {

			$fw = new FailWatch();

			if($type === NULL and GET('etape') === 'formation') {
				\learning\Course::fail('type.missing');
			}

			$fw->validate();

			$data->e['type'] = $type;

			$data->step = ($type === NULL or GET('etape') === 'type') ? 'type' : 'formation';

		} else {
			$data->step = 'formation';
		}

		\learning\CourseLib::fillChoices($data->e);

		// Rien n'est encore écrit : le conseil de l'étape juge une formation vide, comme le ferait la
		// publication.
		if($data->step === 'formation') {
			$data->e->merge(['summary' => NULL, 'price' => NULL, 'priceFunded' => NULL]);
			$data->e['missingForPublication'] = \learning\CourseLib::getMissingForPublication($data->e, new Collection());
		}

		$data->eCourse = $data->e;

		$renderEdition($data, 'start');

	})
	->doCreate(fn($data) => throw new RedirectAction(\learning\CourseUi::urlStart($data->e)))
	->update(function($data) use($getOrigin) {

		\learning\CourseLib::fillChoices($data->e);
		$data->e['dated'] = \learning\DateLib::existsByCourse($data->e);
		$data->origin = $getOrigin();

		throw new ViewAction($data);

	}, page: 'updateSettings')
	/**
	 * Une formation qui n'a pas encore posé sa liste d'objectifs la reçoit remplie d'après son texte,
	 * que l'enregistrement pose (`CourseLib::getPropertiesSheet()`), avec ce que la liste n'en reprend
	 * pas.
	 */
	->update(function($data) use($getOrigin) {

		$data->origin = $getOrigin();

		$data->e['objectivesProposed'] = ($data->e->isObjectivesListed() === FALSE);
		$data->e['objectivesLeft'] = [];

		if($data->e['objectivesProposed']) {
			$data->e['cObjective'] = \learning\ObjectiveLib::getProposed($data->e);
			$data->e['objectivesLeft'] = \learning\ObjectiveLib::getLeftOut($data->e);
			$data->e['objectivesProposed'] = $data->e['cObjective']->notEmpty();
		}

		\learning\ObjectiveAnswerLib::fillAnswers($data->e['cObjective']);

		throw new ViewAction($data);

	}, page: 'updateDetails')
	/**
	 * La page de la formation n'est obligatoire que si une de ses dates à venir n'a pas la sienne
	 * (`Course::externalUrl.uncovered`) : le champ ne porte l'astérisque que dans ce cas.
	 */
	->update(function($data) {

		$data->e['externalUrlRequired'] = (\learning\DateLib::hasExternalUrlOnEachUpcoming($data->e) === FALSE);

		// L'aide de la clôture dit quand la prochaine date ferme ses inscriptions (`eDateNext`).
		\learning\DateLib::fillUpcoming(new Collection([$data->e]));

		throw new ViewAction($data);

	}, page: 'updateExternal', validate: ['canUpdate', 'acceptUpdateExternal'])
	->update(function($data) {

		$data->e['cCourseOnline'] = \learning\CourseLib::getOnlineByCommunity($data->e['community']);

		throw new ViewAction($data);

	}, page: 'updateCourseOnline', validate: ['canUpdate', 'acceptUpdateCourseOnline'])
	/**
	 * Le paiement du stagiaire d'une formation en ligne (lot L15a), depuis son onglet Diffusion. Le
	 * choix ferme le paiement en ligne tant que le réseau ne peut pas le prendre, d'où la connexion Stripe lue
	 * ici ; l'étape `Course::offer.account` refuse le même POST de son côté.
	 */
	->update(function($data) {

		\learning\CommunityLib::fillOnlinePayment($data->e);

		throw new ViewAction($data);

	}, page: 'updateOffer', validate: ['canUpdate', 'acceptUpdateOffer'])
	->doUpdate(fn() => throw new ReloadAction('learning', 'Course::offerUpdated'), propertiesUpdate: ['offer'], page: 'doUpdateOffer', validate: ['canUpdate', 'acceptUpdateOffer'])
	/**
	 * Le prix et le financement d'une formation de réseau, depuis son éditeur : le panneau poste
	 * « Inscription soumise à abonnement », « Formation payante » puis les quatre champs, et le prix
	 * abonné, et n'écrit qu'eux. L'inscription soumise et le prix abonné ne se montrent qu'au réseau
	 * qui en décide : ailleurs, ils ne postent rien et restent à non et à vide.
	 */
	->update(function($data) use($getOrigin) {

		$data->origin = $getOrigin();

		$data->e['reserved'] = $data->e->getSubscriptionCheck();
		$data->e['acceptSubscriptionCheck'] = $data->e->acceptSubscriptionCheck();
		$data->e['paid'] = $data->e->isPaid();
		$data->e['acceptPriceSubscribed'] = $data->e->acceptPriceSubscribed();

		throw new ViewAction($data);

	}, page: 'updatePrice', validate: ['canUpdate', 'acceptUpdatePrice'])
	->doUpdate(fn() => throw $getBack('Course::priceUpdated'), propertiesUpdate: ['reserved', 'paid', ...\learning\CourseLib::getPropertiesPrice(), 'priceSubscribed'], page: 'doUpdatePrice', validate: ['canUpdate', 'acceptUpdatePrice'])
	/**
	 * Les questions du réseau que la formation pose, depuis son éditeur. Le panneau poste celles qui
	 * restent cochées, et seules les questions actives du réseau de la formation s'écartent
	 * (`EnrollmentQuestionExclusionLib::synchronizeByCourse()`).
	 */
	->update(function($data) {

		\learning\EnrollmentQuestionLib::fillByCourse($data->e);

		throw new ViewAction($data);

	}, page: 'updateQuestions', validate: ['canUpdate', 'acceptEnrollmentQuestions'])
	->write('doUpdateQuestions', function($data) {

		\learning\EnrollmentQuestionExclusionLib::synchronizeByCourse($data->e, \learning\EnrollmentQuestion::ENROLLMENT, array_map(intval(...), POST('questions', 'array', [])));

		throw new ReloadAction('learning', 'EnrollmentQuestion::courseUpdated');

	}, validate: ['canUpdate', 'acceptEnrollmentQuestions'])
	/**
	 * Les questions du questionnaire du réseau que la formation pose, et celles qu'elle remplace pour
	 * elle seule, depuis son éditeur. Comme à l'inscription, le panneau poste celles qui restent cochées.
	 */
	->update(function($data) {

		\learning\EnrollmentQuestionLib::fillSurveyByCourse($data->e);

		throw new ViewAction($data);

	}, page: 'updateSurveyQuestions', validate: ['canUpdate', 'acceptSurveyQuestions'])
	->write('doUpdateSurveyQuestions', function($data) {

		\learning\EnrollmentQuestionExclusionLib::synchronizeByCourse($data->e, \learning\EnrollmentQuestion::SURVEY, array_map(intval(...), POST('questions', 'array', [])));

		throw new ReloadAction('learning', 'EnrollmentQuestion::courseUpdated');

	}, validate: ['canUpdate', 'acceptSurveyQuestions'])
	/**
	 * Ce que Ouvretaferme vérifie sur une structure avant de l'inscrire, depuis l'éditeur d'une
	 * formation datée de réseau. L'inscription soumise à abonnement se règle avec le prix.
	 */
	->update(page: 'updateChecks', validate: ['canUpdate', 'acceptChecks'])
	->doUpdate(fn() => throw new ReloadAction('learning', 'Course::checksUpdated'), propertiesUpdate: ['checks'], page: 'doUpdateChecks', validate: ['canUpdate', 'acceptChecks'])
	->update(function($data) {

		$data->cChapter = \learning\ChapterLib::getByCourse($data->e);
		$data->e['lessons'] = \learning\ChapterLib::countLessons($data->cChapter);
		\learning\DateLib::fillUpcoming(new Collection([$data->e]));

		[$data->propertiesMissing, $data->cLessonMissing, $data->programEmpty] = \learning\CourseLib::getMissingForPublication($data->e, $data->cChapter);
		$data->recommended = \learning\CourseLib::getRecommendedForPublication($data->e);

		if($data->e->isNetwork()) {
			$data->e['shares'] = \learning\ShareLib::countByCourse($data->e);
			$data->e['members'] = \learning\ShareLib::countMembers($data->e);
		} else if($data->e->isTeam() === FALSE) {
			$data->e['shares'] = \learning\ShareLib::countByCourse($data->e);
			$data->e['sections'] = $data->e['community']->getCommunity('sections');
		}

		throw new ViewAction($data);

	}, page: 'publish')
	/** Seul ce panneau dit combien de lecteurs ont déjà commencé la formation. */
	->update(function($data) {

		$data->cChapter = \learning\ChapterLib::getByCourse($data->e);
		$data->e['lessons'] = \learning\ChapterLib::countLessons($data->cChapter);
		\learning\DateLib::fillUpcoming(new Collection([$data->e]));

		\learning\EnrollmentLib::fillReaders(new Collection([$data->e]));

		throw new ViewAction($data);

	}, page: 'unpublish')
	->update(function($data) {

		$data->cChapter = \learning\ChapterLib::getByCourse($data->e);
		$data->e['lessons'] = \learning\ChapterLib::countLessons($data->cChapter);
		\learning\DateLib::fillUpcoming(new Collection([$data->e]));

		// Les partages tels que le panneau les posterait : l'annonce aux membres, cochée d'avance, ou
		// les promotions déjà partagées, seules cochées.
		if($data->e['community']->isNetwork()) {

			$data->e['members'] = \learning\ShareLib::countMembers($data->e);
			$data->eShare = \learning\ShareLib::getForNetworkPanel($data->e);

			$data->cShare = new Collection([$data->eShare->getKey() => $data->eShare]);

		} else {

			$data->cSection = \learning\ShareLib::getSections($data->e);

			$data->cShare = new Collection();

			foreach($data->cSection as $eSection) {

				if($eSection['eShare']->exists()) {
					$data->cShare[$eSection['eShare']->getKey()] = $eSection['eShare'];
				}

			}

		}

		\learning\ShareLib::fillAnnounceSend($data->e, $data->cShare);

		throw new ViewAction($data);

	}, page: 'share', addValidate: ['acceptShare'])
	/**
	 * Le panneau d'un groupe recalcule l'annonce quand une case ou une date change : les partages
	 * se construisent comme à l'enregistrement, et rien ne s'écrit ni ne part.
	 */
	->update(function($data) {

		// Le panneau d'un réseau n'a rien à recalculer : il n'a pas de choix.
		if($data->e['community']->isNetwork()) {
			throw new NotExpectedAction('Network panel is not recomputed');
		}

		$fw = new FailWatch();

		$data->cShare = \learning\ShareLib::buildFromInput($data->e, $_POST);

		$fw->validate();

		\learning\ShareLib::fillAnnounceSend($data->e, $data->cShare);

		throw new ViewAction($data);

	}, method: 'post', page: 'doSharePreview', addValidate: ['acceptShare'])
	/**
	 * L'e-mail que le panneau montre, à qui le demande et jamais à une adresse postée. Les promotions
	 * d'un groupe se lisent dans le formulaire, comme à l'enregistrement ; un réseau envoie l'e-mail
	 * de ses membres, quel que soit le choix.
	 */
	->write('doShareTestMail', function($data) {

		if($data->e['community']->isNetwork()) {
			$cShare = new Collection([\learning\ShareLib::getForNetworkPanel($data->e)]);
		} else {

			$fw = new FailWatch();

			$cShare = \learning\ShareLib::buildFromInput($data->e, $_POST);

			$fw->validate();

			if($cShare->empty()) {
				throw new NotExpectedAction('No section to announce');
			}

		}

		$data->email = \user\ConnectionLib::getOnline()['email'];

		\learning\ShareLib::sendTest($data->e, $cShare, $data->email);

		throw new ViewAction($data);

	}, addValidate: ['acceptShare'])
	/**
	 * Le circuit du catalogue public, côté réseau (lot L14). Chaque geste construit `catalog` avec
	 * l'état où il mène, jamais lu dans le POST : une valeur postée mènerait où elle veut, jusqu'à
	 * l'acceptation que seule l'équipe décide.
	 */
	->write('doCatalogRequest', function($data) {

		$fw = new FailWatch();

		$data->e->build(['catalog'], ['catalog' => \learning\Course::PROPOSED]);

		$fw->validate();

		\learning\CourseLib::updateCatalog($data->e);

		throw new ReloadAction('learning', 'Course::catalogRequested');

	}, validate: ['canUpdate', 'acceptCatalogRequest'])
	->write('doCatalogWithdraw', function($data) {

		$fw = new FailWatch();

		$data->e->build(['catalog'], ['catalog' => \learning\Course::PRIVATE]);

		$fw->validate();

		\learning\CourseLib::updateCatalog($data->e);

		throw new ReloadAction('learning', 'Course::catalogWithdrawn');

	}, validate: ['canUpdate', 'acceptCatalogWithdraw'])
	->doUpdate(fn() => throw $getBack('Course::updated'), page: 'doUpdateSettings')
	/**
	 * La fiche technique, depuis son onglet ou la roue : le panneau poste les huit champs du détail, et
	 * « Qui peut s'inscrire » là où la formation le règle (`CourseLib::getPropertiesSheet()`), et
	 * n'écrit qu'eux, pour que les réglages et le détail ne se vident pas l'un l'autre. `doUpdate`
	 * prend une liste fixe : celle-ci dépend de la formation, d'où l'écriture à la main.
	 */
	->write('doUpdateDetails', function($data) use($getBack) {

		$properties = \learning\CourseLib::getPropertiesSheet($data->e);

		$fw = new FailWatch();

		$data->e->build($properties, $_POST, new PropertyList('update'));

		$fw->validate();

		\learning\CourseLib::update($data->e, $properties);

		$fw->validate();

		throw $getBack('Course::detailsUpdated');

	}, validate: ['canUpdate', 'acceptUpdate'])
	/**
	 * Le réglage de l'inscription, depuis l'onglet Organisation (lot annuaire), et sa clôture.
	 * `externalOnly` passe avant `externalUrl` : les étapes `externalUrl.unlinked` et
	 * `externalUrl.uncovered` lisent la nouvelle valeur du réglage.
	 */
	->doUpdate(fn() => throw new ReloadAction('learning', 'Course::externalUpdated'), propertiesUpdate: ['externalOnly', 'externalUrl', 'enrollmentEndDays'], page: 'doUpdateExternal', validate: ['canUpdate', 'acceptUpdateExternal'])
	->doUpdate(fn() => throw new ReloadAction('learning', 'Course::courseOnlineUpdated'), propertiesUpdate: ['courseOnline'], page: 'doUpdateCourseOnline', validate: ['canUpdate', 'acceptUpdateCourseOnline'])
	/**
	 * Les étapes du parcours de création, revues par leur nom une fois la formation écrite. Chacune
	 * n'écrit que ce qu'elle montre, pour la même raison que `doUpdateStatus` ci-dessous : les
	 * enjeux, les objectifs et le reste, qu'elles ne postent pas, se videraient.
	 */
	->doUpdate(fn($data) => throw new RedirectAction(\learning\CourseUi::urlStart($data->e).'?etape=formation'), propertiesUpdate: ['type'], page: 'doUpdateStartType')
	->doUpdate(fn($data) => throw new RedirectAction(\learning\CourseUi::urlStart($data->e)), propertiesUpdate: ['name', 'summary', 'theme', 'subtheme', 'level'], page: 'doUpdateStart')
	/**
	 * Le premier module et ses leçons, d'un seul envoi : un formulaire ne poste qu'à une adresse.
	 * Chaque élément passe par son `build()`, le module comme depuis son panneau, les leçons par
	 * `buildIndex()` pour que leurs refus se rattachent à leur ligne. Une ligne laissée vide, ou
	 * faite d'espaces, n'est pas une leçon : l'auteur en a ajouté une de trop, ou n'en veut aucune.
	 * Le cast du cadriciel la réduirait à un nom vide, que le schéma refuse.
	 *
	 * Les leçons naissent sans durée : le parcours n'en demande que les titres, et la durée reste
	 * facultative, même sous une formation déjà publiée, que cette adresse atteint aussi.
	 */
	->write('doCreateProgram', function($data) {

		$fw = new FailWatch();

		$eChapter = new \learning\Chapter(['course' => $data->e]);
		$eChapter->build(['name'], $_POST, new PropertyList('create'));

		// Une valeur qui n'est pas une chaîne ne vient pas du formulaire, et le cast en texte la
		// convertirait avec un avertissement : elle est écartée comme une ligne vide.
		$names = array_filter(POST('lessonName', 'array'), fn($name) => is_string($name) and trim($name) !== '');

		$cLesson = new Collection();

		if(count($names) > \learning\Chapter::LESSONS_START_MAX) {
			\learning\Course::fail('lessons.tooMany');
		} else {

			foreach(array_keys($names) as $index) {

				$eLesson = new \learning\Lesson([
					'course' => $data->e,
					'chapter' => $eChapter
				]);

				$eLesson->buildIndex(['name'], ['name' => $names], $index, new PropertyList('create'));

				$cLesson[] = $eLesson;

			}

		}

		$fw->validate();

		\learning\ChapterLib::createWithLessons($eChapter, $cLesson);

		throw new RedirectAction(\learning\CourseUi::urlEdition($data->e).'?tab=lessons&success=learning\\Course::created');

	}, validate: ['canUpdate', 'acceptUpdate'])
	/**
	 * Publier et dépublier n'écrivent que l'état, et c'est pourquoi ils ont leur page : une valeur
	 * non postée vaut NULL (`framework/core/Data.php`), donc un geste qui ne poste que `status` sur
	 * la liste entière de `getPropertiesUpdate()` viderait la présentation, le classement et les
	 * objectifs au passage.
	 *
	 * Une formation de réseau publiée se voit de ses membres, et l'e-mail d'annonce reste à leur
	 * envoyer : l'éditeur rouvre alors sur l'onglet Diffusion, dès que le réseau a un membre hors de
	 * son équipe. Republiée, une formation garde l'e-mail d'avant sa dépublication, et le texte du
	 * panneau de publication le dit : l'éditeur se recharge seulement.
	 */
	->doUpdate(function($data) {

		if(
			$data->e['status'] === \learning\Course::PUBLISHED and
			$data->e->isNetwork() and
			\learning\ShareLib::countByCourse($data->e) === 0 and
			\learning\ShareLib::countMembers($data->e) > 0
		) {
			throw new ViewAction($data);
		}

		throw new ReloadAction('learning', match($data->e['status']) {
			\learning\Course::PUBLISHED => 'Course::published',
			\learning\Course::DRAFT => 'Course::unpublished'
		});

	}, propertiesUpdate: ['status'], page: 'doUpdateStatus');

/**
 * Une place confirmée retient la formation (`Course::acceptDelete()`), qui lit le compte : il se
 * pose avant la validation.
 */
new \learning\CoursePage()
	->applyElement(function($data, \learning\Course $e) {
		\learning\DateEnrollmentLib::fillCountByCourse(new Collection([$e]));
	})
	/**
	 * Le panneau qui pèse la suppression et montre l'e-mail qui partira, celui de la première personne
	 * prévenue (`getCourseDeletedMails()`, exactement ce que `CourseLib::delete()` envoie). Le test
	 * part par une date à venir de la formation, celle des personnes prévenues.
	 */
	->read('delete', function($data) {

		$cDate = \learning\DateLib::getByCourse($data->e);

		$data->dates = $cDate->count();
		$data->eDate = $cDate->find(fn(\learning\Date $eDate) => $eDate->isPast() === FALSE and $eDate['status'] === \learning\Date::PLANNED)->first() ?? new \learning\Date();
		$data->mails = \learning\DateEnrollmentLib::getCourseDeletedMails($data->e);

		throw new ViewAction($data);

	}, validate: ['canDelete', 'acceptDelete'])
	->doDelete(fn($data) => throw new RedirectAction(\learning\CourseUi::urlList($data->e).'?success=learning\\Course::deleted'));

/**
 * La pause des nouvelles inscriptions, depuis l'en-tête de l'éditeur. Elle ne se règle que tant que
 * la formation prend des inscriptions (`Course::acceptUpdateEnrollmentPaused()`), qui pour une
 * formation datée lit ses dates à venir : le compte se pose avant la validation. La réponse redessine
 * l'interrupteur et chaque date, dont la bande et les chiffres disent la pause, préparées comme
 * l'éditeur les prépare.
 */
new \learning\CoursePage()
	->applyElement(function($data, \learning\Course $e) {
		\learning\CourseLib::fillHasDateUpcoming($e);
	})
	->doUpdate(function($data) use($loadEditionDates) {

		$data->cDate = $loadEditionDates($data->e);

		throw new ViewAction($data);

	}, propertiesUpdate: ['enrollmentPaused'], page: 'doUpdateEnrollmentPaused', validate: ['canUpdate', 'acceptUpdateEnrollmentPaused']);

/**
 * L'enregistrement de l'ouverture, sous la même condition que les écrans qui l'offrent
 * (`Course::acceptShareAudience()`) : un réseau qui n'a aucun membre hors de son équipe, ou dont la
 * formation datée n'a pas de date à venir, ou un groupe sans promotion, n'ouvre rien, même par un
 * envoi écrit à la main. Le panneau ouvert par son adresse reste sous `acceptShare()` seul, et dit
 * lui-même qu'il n'a rien à proposer. Ce qu'elle juge se pose avant la validation.
 *
 * Un réseau n'y envoie que l'e-mail d'annonce, la première fois ou aux membres qui ne l'ont pas
 * reçu (`ShareLib::announceMembers()`) : ses membres voient déjà la formation publiée.
 */
new \learning\CoursePage()
	->applyElement(function($data, \learning\Course $e) {

		if($e->isNetwork()) {
			$e['members'] = \learning\ShareLib::countMembers($e);
			\learning\CourseLib::fillHasDateUpcoming($e);
		} else if($e->isTeam() === FALSE) {
			$e['sections'] = $e['community']->getCommunity('sections');
		}

	})
	->write('doShare', function($data) {

		$fw = new FailWatch();

		$cShare = \learning\ShareLib::buildFromInput($data->e, $_POST);

		$fw->validate();

		\learning\ShareLib::synchronizeCourse($data->e, $cShare);

		if($data->e->isNetwork()) {

			\learning\ShareLib::announceMembers($data->e);

			throw new ReloadAction('learning', 'Share::membersOpened');

		}

		\learning\ShareLib::announce($data->e);

		throw new ReloadAction('learning', 'Share::saved');

	}, addValidate: ['acceptShareAudience']);
?>
