<?php
/**
 * Les dates d'une formation de réseau, depuis son éditeur : on les ajoute, on les modifie, on les
 * annule et on les supprime dans un panneau. Elles se lisent sur la fiche et sur les cartes.
 *
 * Le panneau « Modifier la date » poste aussi le paiement du stagiaire, que `doUpdate` construit après
 * les prix (`DateLib::getPropertiesOffer()`) : sa liste dépend de la date, et `ModulePage::doUpdate()`
 * ne prend une closure que posée sur la page.
 */
new \learning\DatePage(propertiesUpdate: fn(\learning\Date $e) => [...\learning\DateLib::getPropertiesUpdate(), ...\learning\DateLib::getPropertiesOffer($e, post_exists('offer'))])
	->getCreateElement(function($data) {

		$eCourse = \learning\CourseLib::getById(INPUT('course'))->validate('canUpdate', 'acceptUpdate');

		$eDate = new \learning\Date([
			'course' => $eCourse,
			'supervisor' => new \learning\Supervisor(),
			'eDateSource' => new \learning\Date(),
			// Une formation en ligne n'a pas de date : `Date::acceptWrite()` la refuse ensuite.
			'cDateSequence' => $eCourse->isDated() ? new Collection([$eCourse->getDefaultSequence()]) : new Collection(),
			'startAt' => NULL,
			'endAt' => NULL,
			'minutes' => NULL,
			'priceCustom' => FALSE,
			'priceFunded' => NULL,
			'price' => NULL,
			'funding' => NULL,
			'fundingNote' => NULL,
			'seatsVivea' => NULL,
			'waitingList' => FALSE
		]);

		/**
		 * Dupliquer une date (`from`) préremplit l'ajout d'après elle. Elle n'a qu'à être lisible, pas
		 * modifiable : refaire la session passée ou annulée est le cas courant. Elle doit être de
		 * cette formation, même lisible ailleurs : ses réglages ne valent que pour elle. `from`
		 * voyage par le formulaire jusqu'à l'envoi, qui refait les mêmes contrôles.
		 */
		if(input_exists('from')) {

			$eDateSource = \learning\DateLib::getById(INPUT('from'))
				->validateProperty('course', $eCourse)
				->validate('canRead');

			\learning\VisioLib::fillZoomMeeting(new Collection([$eDateSource]));

			\learning\DateLib::fillStaff($eDate);
			\learning\DateLib::prepareDuplicate($eDate, $eDateSource);

		}

		return $eDate;

	})
	->create()
	/**
	 * La première date posée depuis le parcours de création le termine : on arrive dans l'éditeur de
	 * la formation. `origin` voyage par le formulaire de l'étape. Dupliquée depuis la page des
	 * inscrits d'une autre date, la nouvelle date n'est pas sur cette page : on revient à l'onglet
	 * des dates.
	 *
	 * Le formateur ne s'envoie qu'en duplication, où le panneau le reprend de la date copiée.
	 */
	->doCreate(function($data) {

		if(POST('origin') === 'start') {
			throw new RedirectAction(\learning\CourseUi::urlEdition($data->e['course']).'?tab=dates&success=learning\\Course::created');
		}

		if(POST('origin') === 'inscrits') {
			throw new RedirectAction(\learning\CourseUi::urlEdition($data->e['course']).'?tab=dates&success=learning\\Date::created');
		}

		throw new ReloadAction('learning', 'Date::created');

	}, propertiesCreate: fn(\learning\Date $e) => $e['eDateSource']->empty() ? \learning\DateLib::getPropertiesCreate() : [...\learning\DateLib::getPropertiesCreate(), 'supervisor'])
	->update(function($data) {

		// La page entière seule poste l'origine : le panneau recharge l'écran qu'il recouvre.
		$data->origin = (Route::getRequestedWith() === 'ajax') ? '' : 'dates';

		// Le choix du paiement ferme le paiement en ligne tant que la connexion Stripe du réseau n'encaisse
		// pas, et dit pourquoi (`CourseUi::getOfferField()`).
		if(
			$data->e->hasOfferChoice() and
			$data->e->acceptUpdateOffer()
		) {
			\learning\CommunityLib::fillOnlinePayment($data->e['course']);
		}

		throw new ViewAction($data);

	})
	/**
	 * Rendu seul, le panneau se rechargerait par une requête ajax, que sa lecture ne sait pas venue de la
	 * page entière : la page entière, qui poste son origine, rouvre l'adresse du panneau. Une date portée
	 * dans le passé ne se modifie plus (`acceptUpdate()`) : son adresse refuserait, et la page entière
	 * mène aux dates de l'éditeur.
	 */
	->doUpdate(function($data) {

		if(POST('origin') === 'dates') {

			if($data->e->acceptUpdate()) {
				throw new RedirectAction(\learning\DateUi::urlUpdate($data->e).'&success=learning\\Date::updated', httpStatus: 'HTTP/1.1 302 Found');
			}

			throw new RedirectAction(\learning\CourseUi::urlEdition($data->e['course']).'?tab=dates&success=learning\\Date::updated', httpStatus: 'HTTP/1.1 302 Found');

		}

		throw new ReloadAction('learning', 'Date::updated');

	})
	/**
	 * La porte de l'état se pose dans le corps (`acceptUpdate()` est `acceptCancel()`) : rouvert sur
	 * une date annulée, par le rechargement qui suit l'annulation en page entière ou par son adresse,
	 * le panneau mène aux dates de l'éditeur. Tout autre état fermé garde son refus.
	 */
	->update(function($data) {

		if($data->e['status'] === \learning\Date::CANCELED) {
			throw new RedirectAction(\learning\CourseUi::urlEdition($data->e['course']).'?tab=dates', httpStatus: 'HTTP/1.1 302 Found');
		}

		$data->e->validate('acceptCancel');

		// La page entière seule poste l'origine : le panneau recharge l'écran qu'il recouvre.
		$data->origin = (Route::getRequestedWith() === 'ajax') ? '' : 'dates';

		\learning\DateEnrollmentLib::fillCounts(new Collection([$data->e]));

		\learning\DateEnrollmentLib::fillLosesLessonsByDate($data->e);

		$data->mail = \learning\DateEnrollmentLib::getCancelPreviewMail($data->e);

		throw new ViewAction($data);

	}, page: 'cancel', validate: ['canUpdate', 'acceptWrite'])
	->write('doCancel', function($data) {

		$fw = new FailWatch();

		\learning\DateLib::cancel($data->e);

		$fw->validate();

		// Sans origine postée, le panneau se recharge sur l'écran qu'il recouvre. La page entière en poste
		// une : recharger son adresse rouvrirait l'annulation fermée.
		if(POST('origin') === 'dates') {
			throw new RedirectAction(\learning\CourseUi::urlEdition($data->e['course']).'?tab=dates&success=learning\\Date::canceled', httpStatus: 'HTTP/1.1 302 Found');
		}

		throw new ReloadAction('learning', 'Date::canceled');

	}, addValidate: ['acceptCancel'])
	/**
	 * Supprimée depuis la page de ses inscrits (`DateUi::getEnrolledGear()`), la date n'a plus de page où
	 * revenir : l'origine voyage par le geste, jamais par `HTTP_REFERER`, et ramène à l'onglet des dates.
	 */
	->doDelete(function($data) {

		if(POST('origin') === 'inscrits') {
			throw new RedirectAction(\learning\CourseUi::urlEdition($data->e['course']).'?tab=dates&success=learning\\Date::deleted');
		}

		throw new ReloadAction('learning', 'Date::deleted');

	});

new \learning\DatePage()
	/**
	 * La pause des nouvelles inscriptions de la date seule, depuis sa roue de l'éditeur. Les chiffres
	 * de la tête, qui disent la pause, et la roue sont redessinés.
	 * Fermée par celle de la formation, la date ne se règle pas (`Date::acceptUpdateEnrollmentPaused()`).
	 * Depuis la page des inscrits, qui n'a pas la pile, l'origine voyage par le geste et la page se recharge.
	 */
	->doUpdate(function($data) {

		if(POST('origin') === 'inscrits') {
			throw new ReloadAction('learning', $data->e['enrollmentPaused'] ? 'Date::enrollmentPaused' : 'Date::enrollmentResumed');
		}

		\learning\DateEnrollmentLib::fillCounts(new Collection([$data->e]));
		\learning\DateEnrollmentLib::fillPublicUrl($data->e['course'], new Collection([$data->e]));
		\learning\VisioLib::fillZoomMeeting(new Collection([$data->e]));

		throw new ViewAction($data);

	}, propertiesUpdate: ['enrollmentPaused'], page: 'doUpdateEnrollmentPaused', validate: ['canUpdate', 'acceptUpdateEnrollmentPaused']);

/**
 * Qui anime la date, depuis sa roue ou sa porte dans l'éditeur : une personne qui encadre la
 * formation, ou aucune. Une personne désactivée n'est plus proposée, sauf à la date qu'elle anime
 * déjà ; l'étape `Date::supervisor.owned` juge la même liste.
 */
new \learning\DatePage()
	->applyElement(fn($data, \learning\Date $e) => \learning\DateLib::fillStaff($e))
	->update(fn($data) => throw new ViewAction($data), page: 'updateSupervisor')
	->doUpdate(fn() => throw new ReloadAction('learning', 'Date::supervisorUpdated'), propertiesUpdate: ['supervisor'], page: 'doUpdateSupervisor');

/**
 * Le formateur membre du réseau prend une date sans formateur d'une formation qu'il encadre, depuis
 * Mes formations (« Je l'anime »). La fiche écrite est la sienne, posée par `fillSupervisorOnline()`,
 * jamais une valeur postée : l'étape `Date::supervisor.owned` accepte toute personne de la formation,
 * et un identifiant posté ferait animer un collègue sans son accord.
 *
 * Réussi, le geste recharge Mes formations, où la date passe dans les siennes. Refusé, la date reste
 * à un autre ou s'est close : seules les dates qu'il peut prendre changent, et se redessinent avec
 * le refus.
 */
new \learning\DatePage()
	->applyElement(function($data, \learning\Date $e) {

		\learning\DateLib::fillSupervisorOnline(new Collection([$e]));
		$e['cStaff'] = \learning\StaffLib::getByCourse($e['course']);

	})
	->write('doAnimate', function($data) {

		$fw = new FailWatch();

		$data->e->build(['supervisor'], ['supervisor' => $data->e['eSupervisorOnline']['id']]);

		$fw->validate();

		\learning\DateLib::animate($data->e);

		$fw->validate(onKo: function(\FailWatch $fw) use($data) {
			$data->fw = $fw;
			$data->cDateAnimable = \learning\DateLib::getAnimableOnline();
			throw new ViewAction($data);
		});

		throw new ReloadAction('learning', 'Date::animated', highlight: ['#learning-mine-supervise-'.$data->e['id']]);

	}, validate: ['canAnimate', 'acceptAnimate']);

/**
 * L'ouverture du quiz d'une date, depuis la liste de ses inscrits. Le geste vaut dès le premier jour
 * et jusqu'après la date : il ne passe donc pas par `update()`, dont `acceptUpdate()` le fermerait à
 * la fin de la date, mais par le droit d'écrire la formation et `acceptOpenQuiz()`. Le nombre de
 * confirmées et la leçon quiz se posent avant la validation, qui les juge.
 *
 * Les trois panneaux qui suivent (le quiz, le lien de la visio, les attestations) se jugent comme
 * l'annulation d'une date : la porte de l'état se pose dans le corps, et rouvert sur l'état que son
 * geste vient de produire, par le rechargement qui suit le geste en page entière ou par son adresse,
 * le panneau mène à la liste des inscrits. La page entière seule poste l'origine, et le geste qui la
 * reçoit y mène avec son succès : recharger son adresse rouvrirait le panneau fermé. Tout autre état
 * fermé garde son refus.
 */
new \learning\DatePage()
	->applyElement(function($data, \learning\Date $e) {

		\learning\DateEnrollmentLib::fillCounts(new Collection([$e]));
		$e['eLessonQuiz'] = \learning\LessonLib::getLastQuiz($e['course']);

	})
	->read('openQuiz', function($data) {

		if($data->e->isQuizOpened()) {
			throw new RedirectAction(\learning\DateEnrollmentUi::urlList($data->e), httpStatus: 'HTTP/1.1 302 Found');
		}

		$data->e->validate('acceptOpenQuiz');

		$data->origin = (Route::getRequestedWith() === 'ajax') ? '' : 'list';

		$data->mail = \learning\DateEnrollmentLib::getQuizPreviewMail($data->e);

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptWrite'])
	->write('doOpenQuiz', function($data) {

		$fw = new FailWatch();

		\learning\DateLib::openQuiz($data->e);

		$fw->validate();

		if(POST('origin') === 'list') {
			throw new RedirectAction(\learning\DateEnrollmentUi::urlList($data->e).'?success=learning\\Date::quizOpened', httpStatus: 'HTTP/1.1 302 Found');
		}

		throw new ReloadAction('learning', 'Date::quizOpened');

	}, addValidate: ['acceptOpenQuiz']);

/**
 * L'envoi du lien de la visio aux personnes confirmées, depuis la carte de la date dans l'éditeur
 * ou la liste de ses inscrits. Comme l'ouverture du quiz, le geste a son état à lui :
 * `acceptSendLink()`, qui le laisse ouvert jusqu'à la fin de la date et le ferme quand plus personne
 * n'attend le lien. Le nombre de personnes qui le recevront se pose avant la validation, qui le juge,
 * et le panneau le chiffre. Il est à l'encadrement de la date (`canRun()`) : le panneau ne mène au
 * suivi VIVEA d'une personne bloquée que pour qui écrit la formation (`canWrite`).
 */
new \learning\DatePage()
	->applyElement(function($data, \learning\Date $e) {

		\learning\DateEnrollmentLib::fillLinkRecipients(new Collection([$e]));
		$e['canWrite'] = $e->assertWrite();

	})
	->read('sendLink', function($data) {

		if(
			$data->e->isLinkOpen() and
			$data->e->isLinkMailed() and
			$data->e['linkRecipients'] === 0 and
			$data->e['linkGuests'] === 0
		) {
			throw new RedirectAction(\learning\DateEnrollmentUi::urlList($data->e), httpStatus: 'HTTP/1.1 302 Found');
		}

		$data->e->validate('acceptSendLink');

		$data->origin = (Route::getRequestedWith() === 'ajax') ? '' : 'list';

		if($data->e->hasViveaFunding()) {
			\learning\DateEnrollmentLib::fillLinkPanel($data->e);
		}

		\learning\VisioLib::fillZoomMeeting(new Collection([$data->e]));

		$data->mail = \learning\DateEnrollmentLib::getLinkPreviewMail($data->e);

		throw new ViewAction($data);

	}, validate: ['canRun', 'acceptWrite'])
	->write('doSendLink', function($data) {

		$fw = new FailWatch();

		\learning\DateLib::sendLink($data->e, POST('dateEnrollments', 'array'));

		$fw->validate();

		if(POST('origin') === 'list') {
			throw new RedirectAction(\learning\DateEnrollmentUi::urlList($data->e).'?success=learning\\Date::linkMailed', httpStatus: 'HTTP/1.1 302 Found');
		}

		throw new ReloadAction('learning', 'Date::linkMailed');

	}, validate: ['canRun', 'acceptWrite'], addValidate: ['acceptSendLink']);

/**
 * Le lien de la visio et le dossier partagé d'une date, seuls, depuis la roue de la liste de ses
 * inscrits : l'encadrement de la date les pose sans toucher au reste de la date, qui demande
 * d'écrire la formation. `DateLib::update()` remet l'envoi du lien à vide quand il change.
 */
new \learning\DatePage()
	->update(fn($data) => throw new ViewAction($data), page: 'updateLink', validate: ['canRun', 'acceptUpdateLink'])
	->doUpdate(fn() => throw new ReloadAction('learning', 'Date::linkUpdated'), propertiesUpdate: ['link', 'sharedFolderUrl'], page: 'doUpdateLink', validate: ['canRun', 'acceptUpdateLink']);

/**
 * La réunion Zoom d'une date en visio du réseau de `LearningSetting::$structureZoom`, créée par un
 * administrateur du réseau seulement (`Date::canCreateZoomMeeting()`, décidé le 2026-12-01) : qui
 * écrit la formation sans l'administrer, comme l'encadrement de la date, pose le lien à la main par
 * la route précédente. Son adresse commune devient le lien de la visio, par le même chemin. Le
 * geste disparaît une fois ce lien posé ; une réunion créée dont le lien n'a pas été écrit le garde,
 * et il repose alors l'adresse gardée sans rien recréer.
 */
new \learning\DatePage()
	->applyElement(fn($data, \learning\Date $e) => \learning\VisioLib::fillZoomMeeting(new Collection([$e])))
	->write('doCreateZoomMeeting', function($data) {

		$fw = new FailWatch();

		$allowMultipleDevices = \learning\VisioLib::createZoomMeeting($data->e);

		$fw->validate();

		throw new ReloadAction('learning', match($allowMultipleDevices) {
			NULL => 'Date::zoomLinkPosed',
			TRUE => 'Date::zoomCreatedMultipleDevices',
			FALSE => 'Date::zoomCreated',
		});

	}, validate: ['canCreateZoomMeeting', 'acceptCreateZoomMeeting']);

/**
 * L'envoi des attestations de présence d'une date finie d'une formation sans leçon (lot L8f), depuis
 * la liste de ses inscrits. Les places de la date se lisent avant la validation : le panneau ne
 * s'ouvre que s'il reste quelqu'un à qui écrire (`acceptSendAttestations()`), et le chiffre ;
 * l'envoi ne juge que la date (`hasPresenceAttestations()`), puis dit par un message qu'il refuse
 * une formation sans objectifs (`acceptAttestations()`), que l'attestation doit citer, ou qu'il n'a
 * rien envoyé.
 * Le geste se refait pour les personnes pointées après un envoi ; une place ne reçoit la sienne
 * qu'une fois (`DateEnrollmentLib::sendAttestations()`).
 */
new \learning\DatePage()
	->applyElement(fn($data, \learning\Date $e) => \learning\DateEnrollmentLib::fillAttestationRecipients($e, \learning\DateEnrollmentLib::getByDate($e)))
	->read('sendAttestations', function($data) {

		if(
			$data->e['attestationMailed'] > 0 and
			$data->e['attestationRecipients'] === 0
		) {
			throw new RedirectAction(\learning\DateEnrollmentUi::urlList($data->e), httpStatus: 'HTTP/1.1 302 Found');
		}

		$data->e->validate('acceptSendAttestations');

		$data->origin = (Route::getRequestedWith() === 'ajax') ? '' : 'list';

		$data->mail = \learning\DateEnrollmentLib::getAttestationPreviewMail($data->e);

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptWrite'])
	->write('doSendAttestations', function($data) {

		$data->e->validate('acceptAttestations', onFail: fn() => throw new FailAction('learning\Date::attestationsObjectives'));

		if(\learning\DateEnrollmentLib::sendAttestations($data->e) === 0) {
			throw new FailAction('learning\Date::attestationsAlreadyMailed');
		}

		if(POST('origin') === 'list') {
			throw new RedirectAction(\learning\DateEnrollmentUi::urlList($data->e).'?success=learning\\Date::attestationsMailed', httpStatus: 'HTTP/1.1 302 Found');
		}

		throw new ReloadAction('learning', 'Date::attestationsMailed');

	}, addValidate: ['hasPresenceAttestations']);

/**
 * Les documents de fin de formation d'une date que VIVEA finance (lot G194), depuis la liste de ses
 * inscrits, sous le droit de l'envoi des attestations : le panneau prend le PDF des certificats de
 * VIVEA et, s'il y en a un, le lien du replay, montre quelle page part à quelle place, puis l'envoi
 * fait partir un e-mail par place. Les places et les pages se lisent avant la validation, que l'envoi
 * rejoue sur elles (`DateCertificateLib`). Le geste reste ouvert après un premier envoi, pour un second
 * PDF.
 */
new \learning\DatePage()
	->applyElement(fn($data, \learning\Date $e) => \learning\DateCertificateLib::fillMailed($e, \learning\DateEnrollmentLib::getByDate($e)))
	->read('sendClosing', function($data) {

		\learning\DateCertificateLib::fillRecap($data->e);
		\learning\DateCertificateLib::fillLeft($data->e);

		$data->origin = (Route::getRequestedWith() === 'ajax') ? '' : 'list';

		$data->mail = \learning\DateCertificateLib::getPreviewMail($data->e);

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptClosing'])
	/**
	 * Un PDF par requête, posté par `LearningDateCertificate.upload()` hors du formulaire de l'envoi : la
	 * réponse redessine le fichier, les pages et le bouton d'envoi, jamais le lien du replay en cours de
	 * saisie.
	 */
	->write('doUploadCertificates', function($data) {

		$upload = Upload::get('file');

		$fw = new FailWatch();

		if($upload->isTooBig()) {
			Fail::log('media\\attachmentSize');
		} else if($upload->ok() === FALSE) {
			\learning\DateCertificate::fail('file.check');
		}

		$fw->validate();

		\learning\DateCertificateLib::upload($data->e, \learning\AttachmentLib::getNameByFilename($upload->name), $upload->getContent());

		$fw->validate();

		$data->e = \learning\DateLib::getById($data->e['id']);
		\learning\DateCertificateLib::fillMailed($data->e, \learning\DateEnrollmentLib::getByDate($data->e));
		\learning\DateCertificateLib::fillRecap($data->e);
		\learning\DateCertificateLib::fillLeft($data->e);

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptClosing'])
	/**
	 * L'e-mail du panneau, redessiné sur le replay saisi sans rien écrire, comme le bouton d'envoi
	 * le recompte : l'aperçu montre ce qui partira si l'équipe envoie maintenant.
	 */
	->read('doClosingPreview', function($data) {

		$fw = new FailWatch();

		$data->e->build(['replayUrl'], $_POST);

		$fw->validate();

		$data->mail = \learning\DateCertificateLib::getPreviewMail($data->e);

		throw new ViewAction($data);

	}, method: 'post', validate: ['canWrite', 'acceptClosing'])
	->write('doSendClosing', function($data) {

		$fw = new FailWatch();

		// Le replay est facultatif : sans lui, l'envoi ne porte que les certificats du PDF.
		$data->e->build(['replayUrl'], $_POST);

		if($data->e->acceptClosingSend() === FALSE) {
			\learning\DateCertificate::fail('fileMissing');
		}

		$fw->validate();

		$assignments = \learning\DateCertificateLib::getAssignments($data->e, POST('certificate', 'array'));

		$fw->validate();

		// Le lien s'enregistre après un envoi qui part : un envoi refusé ne vide pas le replay de la date.
		if(\learning\DateCertificateLib::send($data->e, $assignments) === 0) {
			throw new FailAction('learning\DateCertificate::nothingSent');
		}

		\learning\DateLib::update($data->e, ['replayUrl']);

		if(POST('origin') === 'list') {
			throw new RedirectAction(\learning\DateEnrollmentUi::urlList($data->e).'?success=learning\\DateCertificate::sent', httpStatus: 'HTTP/1.1 302 Found');
		}

		throw new ReloadAction('learning', 'DateCertificate::sent');

	}, validate: ['canWrite', 'acceptClosing']);

/**
 * L'envoi du questionnaire de satisfaction d'une date, depuis la liste de ses inscrits, dans la forme
 * de l'ouverture du quiz : le geste vaut dès le premier jour et ensuite, à l'administrateur du réseau
 * et à l'encadrant de la date (`canSendSurvey()`), et non à qui écrit la formation. Le nombre de
 * confirmées et celui des questions se posent avant la validation, qui les juge.
 */
new \learning\DatePage()
	->applyElement(function($data, \learning\Date $e) {

		\learning\DateEnrollmentLib::fillCounts(new Collection([$e]));
		$e['surveyQuestions'] = \learning\EnrollmentQuestionLib::getSurveyByCourse($e['course'])->count();

	})
	->read('sendSurvey', function($data) {

		if($data->e->isSurveyMailed()) {
			throw new RedirectAction(\learning\DateEnrollmentUi::urlList($data->e), httpStatus: 'HTTP/1.1 302 Found');
		}

		$data->e->validate('acceptSendSurvey');

		$data->origin = (Route::getRequestedWith() === 'ajax') ? '' : 'list';

		$data->mail = \learning\DateEnrollmentLib::getSurveyPreviewMail($data->e);

		throw new ViewAction($data);

	}, validate: ['canSendSurvey'])
	->write('doSendSurvey', function($data) {

		$fw = new FailWatch();

		\learning\DateLib::sendSurvey($data->e);

		$fw->validate();

		if(POST('origin') === 'list') {
			throw new RedirectAction(\learning\DateEnrollmentUi::urlList($data->e).'?success=learning\\Date::surveyMailed', httpStatus: 'HTTP/1.1 302 Found');
		}

		throw new ReloadAction('learning', 'Date::surveyMailed');

	}, validate: ['canSendSurvey', 'acceptSendSurvey']);

/**
 * L'e-mail de test des panneaux qui écrivent aux inscrits d'une date, à qui le demande et jamais à
 * une adresse postée, rendu sur la personne d'exemple : la route ne lit que la date et le type.
 * Annuler une place, ajouter une personne et la déplacer demandent le même droit que la date
 * (`DateEnrollment::canManage()`, l'écriture de la formation), d'où une seule route. L'e-mail du
 * lien de la visio part aussi du panneau d'envoi de l'encadrement (`canRun()`) : c'est le seul type
 * que la route lui ouvre.
 */
new \learning\DatePage()
	->write('doTestMail', function($data) {

		$allowed = match(POST('type')) {
			\learning\DateEnrollment::CUSTOMIZE_LINKED => TRUE,
			\learning\DateEnrollment::CUSTOMIZE_SURVEY => $data->e->canSendSurvey(),
			default => $data->e->canWrite()
		};

		if($allowed === FALSE) {
			throw new NotAllowedAction();
		}

		$type = match(POST('type')) {
			\learning\DateEnrollment::CUSTOMIZE_LINKED,
			\learning\DateEnrollment::CUSTOMIZE_QUIZ_OPENED,
			\learning\DateEnrollment::CUSTOMIZE_ATTESTATION,
			\learning\DateEnrollment::CUSTOMIZE_DATE_CANCELED,
			\learning\DateEnrollment::CUSTOMIZE_COURSE_DELETED,
			\learning\DateEnrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY,
			\learning\DateEnrollment::CUSTOMIZE_ADDED,
			\learning\DateEnrollment::CUSTOMIZE_MOVED,
			\learning\DateEnrollment::CUSTOMIZE_SURVEY,
			\learning\DateEnrollment::CUSTOMIZE_CLOSING => POST('type'),
			default => throw new NotExpectedAction('Unknown mail type')
		};

		$data->email = \user\ConnectionLib::getOnline()['email'];

		\learning\DateEnrollmentLib::sendTest($data->e, $type, $data->email);

		throw new ViewAction($data);

	}, validate: ['canRun', 'acceptWrite']);

/**
 * La durée de formation d'une date finie (lot L8e), éditée sur place sous le titre de la liste de
 * ses inscrits : hors de `acceptUpdate()`, fermé sur une date passée. La réponse redessine le
 * tableau des places, dont les heures des présentes suivent la durée, et la ligne de durée.
 */
new \learning\DatePage()
	->quick(['minutes'], action: function($data) {

		$data->e = \learning\DateLib::getById($data->e['id']);
		$data->e['canWrite'] = $data->e->assertWrite();
		$data->e['canReadSurvey'] = $data->e->canReadSurvey();

		\learning\DateEnrollmentLib::fillCounts(new Collection([$data->e]));
		\learning\DateEnrollmentLib::fillAttendedByDate($data->e);

		$data->cDateEnrollment = \learning\DateEnrollmentLib::getByDate($data->e);

		\learning\DateEnrollmentLib::fillAttestationRecipients($data->e, $data->cDateEnrollment);
		\learning\DateCertificateLib::fillMailed($data->e, $data->cDateEnrollment);
		\learning\CommunityLib::fillRefunded($data->cDateEnrollment);
		\learning\CommunityLib::fillPaidSale($data->cDateEnrollment);
		\learning\ObjectiveAnswerLib::fillDate($data->e, $data->cDateEnrollment);
		\learning\DateEnrollmentLib::fillPersonalColumns($data->e, $data->cDateEnrollment);

		if($data->e->isQuizOpened()) {
			$data->e['eLessonQuiz'] = \learning\LessonLib::getLastQuiz($data->e['course']);
			\learning\ProgressLib::fillDateQuiz($data->e, $data->cDateEnrollment);
		}

		throw new ViewAction($data, ':minutes');

	}, validate: ['canWrite', 'acceptAttendance']);
?>
