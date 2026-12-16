<?php
/**
 * L'inscription à une date d'une formation de réseau, et la liste de ses inscrits.
 *
 * La personne s'inscrit depuis la pile de la date sur la fiche, et s'y désinscrit. Le réseau tient
 * la liste d'une date : il confirme une demande, donne une place à qui attend, annule une
 * inscription, et exporte la liste. Tous les écrans du réseau passent par `DateEnrollment::canManage()`,
 * qui est le droit d'écrire la formation.
 */
/**
 * La réponse du pointage (lot L8e) : la ligne de la personne, la présence de la fiche, l'état des
 * envois et leurs disques (lot G196). La date est relue pour son compte de confirmées, et le résultat au quiz
 * de la seule ligne, qui en a une colonne dès l'ouverture. Sans leçon, l'état des attestations de
 * présence se relit sur toutes les places de la date, et l'envoi se redessine avec lui (lot L8f).
 */
$renderAttendance = function($data): void {

	$data->eDate = \learning\DateLib::getById($data->e['date']['id']);
	$data->eDate['eCommunity'] = $data->eDate['course']['community']->community();
	$data->eDate['canWrite'] = $data->eDate->assertWrite();
	$data->eDate['canReadSurvey'] = $data->eDate->canReadSurvey();

	\learning\DateEnrollmentLib::fillCounts(new Collection([$data->eDate]));
	\learning\DateEnrollmentLib::fillAttendedByDate($data->eDate);

	$cDateEnrollment = \learning\DateEnrollmentLib::getByDate($data->eDate);
	\learning\DateEnrollmentLib::fillAttestationRecipients($data->eDate, $cDateEnrollment);
	\learning\DateCertificateLib::fillMailed($data->eDate, $cDateEnrollment);
	\learning\CommunityLib::fillRefunded($cDateEnrollment);
	\learning\CommunityLib::fillPaidSale($cDateEnrollment);
	\learning\ObjectiveAnswerLib::fillDate($data->eDate, $cDateEnrollment);
	\learning\DateEnrollmentLib::fillPersonalColumns($data->eDate, $cDateEnrollment);

	$data->eDateEnrollment = $cDateEnrollment->find(fn(\learning\DateEnrollment $e) => $e['id'] === $data->e['id'])->first();

	if($data->eDate->isQuizOpened()) {
		$data->eDate['eLessonQuiz'] = \learning\LessonLib::getLastQuiz($data->eDate['course']);
		\learning\ProgressLib::fillDateQuiz($data->eDate, new Collection([$data->eDateEnrollment]));
	}

	throw new ViewAction($data, ':attendance');

};

new \learning\DateEnrollmentPage(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->getCreateElement(function($data) {

		$eDate = \learning\DateLib::getById(INPUT('date'))->validate();

		$eDateEnrollment = \learning\DateEnrollmentLib::getCreateElement($eDate, \user\ConnectionLib::getOnline());

		// Le bouton ne se propose plus sur une date annulée, passée, close, en pause ou déjà prise, mais
		// une fiche ouverte la veille le montre encore : le refus porte un message, là où la validation
		// d'`acceptCreate()` par la page n'en a pas. Les refus définitifs passent avant la pause, dont le
		// message invite à revenir. Une formation déjà suivie, ou prise à une autre date, le dit.
		if($eDateEnrollment['userRefusal'] !== NULL) {
			throw new FailAction('learning\DateEnrollment::'.$eDateEnrollment['userRefusal']);
		} else if($eDate['offer'] === \learning\Date::TRAINEE) {
			// Une place que la personne paie passe par le tunnel public, seul à mener au paiement
			throw new FailAction('learning\DateEnrollment::trainee');
		} else if($eDateEnrollment->acceptOpen() === FALSE) {
			throw new FailAction('learning\DateEnrollment::closed');
		} else if($eDateEnrollment->acceptEnd() === FALSE) {
			throw new FailAction('learning\DateEnrollment::ended');
		} else if($eDateEnrollment->acceptPause() === FALSE) {
			throw new FailAction('learning\DateEnrollment::paused');
		}

		return $eDateEnrollment;

	})
	/**
	 * Annuler, confirmer, donner une place pèsent l'état de la ligne et non celui de la formation :
	 * la structure qui l'écrit doit être ouverte aux formations pour chacun de ces gestes.
	 */
	->applyElement(function($data, \learning\DateEnrollment $eDateEnrollment) {
		$eDateEnrollment['date']['course']->validate('acceptLearning');
	})
	/**
	 * Le panneau s'ouvre sur le formulaire, que `doCreate` juge en entier, engagements compris : la
	 * fiche d'où l'on vient a déjà dit la formation (décidé le 2026-11-11).
	 */
	->create(function($data) {

		\learning\DateEnrollmentLib::fillCounts(new Collection([$data->e['date']]));

		if($data->e['date']->isComplete()) {

			// Ouverte hors d'un panneau, `FailAction` n'aurait d'autre page que son texte brut : la fiche
			// dit que la date est complète. En 302, car une place peut se libérer.
			if(Route::getRequestedWith() === 'http') {
				throw new RedirectAction(\learning\CourseUi::url($data->e['date']['course']), httpStatus: 'HTTP/1.1 302 Found');
			}

			throw new FailAction('learning\DateEnrollment::full');

		}

		\learning\DateEnrollmentLib::fillForm($data->e);

		$data->status = \learning\DateEnrollmentLib::getStatusForNew($data->e['date'], $data->e['eStructureCommunity']->getCommunity('learningConfirm'));

		// La page entière seule poste l'origine : le panneau recharge l'écran qu'il recouvre.
		$data->origin = (Route::getRequestedWith() === 'ajax') ? '' : 'course';

		throw new ViewAction($data);

	})
	/**
	 * Rendu seul, le panneau se rechargerait par une requête ajax, que sa lecture ne sait pas venue de la
	 * page entière, et l'inscription envoyée lui ferait refuser la date : la page entière, qui poste son
	 * origine, mène à la fiche de la formation.
	 */
	->doCreate(function($data) {

		if(POST('origin') === 'course') {
			throw new RedirectAction(\learning\CourseUi::url($data->e['date']['course']).'?success=learning\\DateEnrollment::'.$data->e['status'], httpStatus: 'HTTP/1.1 302 Found');
		}

		throw new ReloadAction('learning', 'DateEnrollment::'.$data->e['status']);

	})
	->write('doCancel', function($data) {

		// La ligne annulée depuis un autre onglet se dit, au lieu de l'erreur que rendrait `validate:`.
		$data->e->validate('acceptCancelMine', onFail: fn() => throw new FailAction('learning\DateEnrollment::changed'));

		// Mes formations ne redessine que ses inscriptions, où la ligne annulée reste jusqu'à la fin de sa
		// date, sauf quand l'annulation retire l'accès aux leçons, qui change aussi la carte de la
		// formation : la page se recharge alors.
		$fromMine = (POST('origin') === 'mine');
		$losesLessons = ($fromMine and \learning\DateEnrollmentLib::losesLessons($data->e));

		$fw = new FailWatch();

		\learning\DateEnrollmentLib::cancel($data->e, \learning\DateEnrollment::USER);

		$fw->validate();

		if($fromMine) {

			if($losesLessons) {
				throw new ReloadAction('learning', 'DateEnrollment::canceled');
			}

			$data->cDateEnrollment = \learning\DateEnrollmentLib::getUpcomingByUser($data->e['user'], withCanceled: TRUE);

			\learning\DateEnrollmentLib::fillLosesLessonsByCourses($data->cDateEnrollment);
			\learning\VisioLib::fillZoomMeetingByEnrollments($data->cDateEnrollment);

			throw new ViewAction($data, ':doCancelMine');

		}

		// Le rechargement rouvrirait la fiche, qui refuse (`assertRead`) la personne dont l'annulation
		// vient de retirer le seul accès : elle part vers les dates publiques du réseau, celles que
		// l'e-mail d'une ligne publique donne pour « les autres dates ». Relue après l'annulation,
		// pour peser le droit que la fiche pèsera.
		$eCourse = \learning\CourseLib::getById($data->e['date']['course']['id']);

		if($eCourse->assertRead() === FALSE) {
			$eCommunity = \structure\CommunityLib::getByStructure($eCourse['community']);
			throw new RedirectAction(\learning\DatePublicUi::urlQuery(\learning\DatePublicUi::urlList($eCommunity), ['success' => 'learning\DateEnrollment::canceled'], FALSE));
		}

		throw new ReloadAction('learning', 'DateEnrollment::canceled');

	}, validate: ['canCancel'])
	/**
	 * La porte de l'état se pose dans le corps : rouvert sur une place annulée, par le rechargement qui
	 * suit l'annulation en page entière ou par son adresse, le panneau mène à la liste des inscrits.
	 * Tout autre état fermé garde son refus.
	 */
	->read('cancelByCommunity', function($data) {

		if($data->e['status'] === \learning\DateEnrollment::CANCELED) {
			throw new RedirectAction(\learning\DateEnrollmentUi::urlList($data->e['date']), httpStatus: 'HTTP/1.1 302 Found');
		}

		$data->e->validate('acceptCancel');

		// La page entière seule poste l'origine : le panneau recharge l'écran qu'il recouvre.
		$data->origin = (Route::getRequestedWith() === 'ajax') ? '' : 'list';

		\learning\DateEnrollmentLib::fillCancelByCommunity($data->e);
		\learning\CommunityLib::fillRefunded(new Collection([$data->e]));
		\learning\CommunityLib::fillPaidSale(new Collection([$data->e]));

		$data->mail = \learning\DateEnrollmentLib::getCancelByCommunityPreviewMail($data->e);

		throw new ViewAction($data);

	}, validate: ['canManage'])
	->write('doCancelByCommunity', function($data) {

		$fw = new FailWatch();

		\learning\DateEnrollmentLib::cancel($data->e, \learning\DateEnrollment::COMMUNITY);

		$fw->validate();

		// Sans origine postée, le panneau se recharge sur l'écran qu'il recouvre. La page entière en poste
		// une : recharger son adresse rouvrirait l'annulation fermée.
		if(POST('origin') === 'list') {
			throw new RedirectAction(\learning\DateEnrollmentUi::urlList($data->e['date']).'?success=learning\\DateEnrollment::canceledByCommunity', httpStatus: 'HTTP/1.1 302 Found');
		}

		throw new ReloadAction('learning', 'DateEnrollment::canceledByCommunity');

	}, validate: ['canManage', 'acceptCancel'])
	->write('doConfirm', function($data) {

		$fw = new FailWatch();

		$mailed = \learning\DateEnrollmentLib::confirm($data->e);

		$fw->validate();

		// Un compte fermé ne reçoit pas l'e-mail de confirmation : le message ne le lui promet pas.
		throw new ReloadAction('learning', $mailed ? 'DateEnrollment::confirmedByCommunity' : 'DateEnrollment::confirmedByCommunityWithoutMail');

	}, validate: ['canManage', 'acceptConfirm'])
	->write('doGiveSeat', function($data) {

		$fw = new FailWatch();

		\learning\DateEnrollmentLib::giveSeat($data->e);

		$fw->validate();

		throw new ReloadAction('learning', 'DateEnrollment::seatGiven');

	}, validate: ['canManage', 'acceptGiveSeat'])
	/**
	 * Le pointage d'une date finie : ni `acceptCancel()` ni `acceptUpdate()`, fermés sur une date
	 * passée, mais `acceptAttend()`. Il est à l'encadrement de la date (`canAttend()`), pas seulement
	 * à qui écrit la formation.
	 */
	->write('doAttend', function($data) use($renderAttendance) {

		\learning\DateEnrollmentLib::attend($data->e);

		$renderAttendance($data);

	}, validate: ['canAttend', 'acceptAttend'])
	->write('doUnattend', function($data) use($renderAttendance) {

		\learning\DateEnrollmentLib::unattend($data->e);

		$renderAttendance($data);

	}, validate: ['canAttend', 'acceptAttend'])
	->quick(['attendedMinutes'], action: $renderAttendance, validate: ['canAttend', 'acceptAttendedMinutes']);

/**
 * Le niveau de départ d'un membre, rattrapé ou repris depuis la fiche jusqu'au début de la date
 * (`acceptLevel()`), comme par la page de l'inscription d'une ligne publique. Il remplace celui déjà
 * donné ; un envoi sans aucun cran n'écrit rien et le dit.
 */
new \learning\DateEnrollmentPage(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->applyElement(function($data, \learning\DateEnrollment $eDateEnrollment) {
		\learning\DateEnrollmentLib::fillLevels($eDateEnrollment);
	})
	->read('updateLevel', fn($data) => throw new ViewAction($data), validate: ['canLevel', 'acceptLevel'])
	->write('doLevel', function($data) {

		$fw = new FailWatch();

		$data->e->build(['levels'], $_POST);

		if($data->e['cObjectiveAnswer']->empty()) {
			\learning\DateEnrollment::fail('levels.empty');
		}

		$fw->validate();

		\learning\ObjectiveAnswerLib::updateBefore($data->e, $data->e['cObjectiveAnswer']);

		$fw->validate();

		throw new ReloadAction('learning', 'DateEnrollment::levels');

	}, validate: ['canLevel', 'acceptLevel']);

/**
 * L'attestation de présence d'une formation sans leçon (lot L8f), au compte de la place depuis la
 * fiche et à l'équipe depuis la roue de la liste (`canRead()`). Le PDF se rend par l'adresse signée
 * de `pdf:presence`, que le navigateur sans tête lit sans compte connecté : le droit et l'état se
 * jugent ici, `lessons` posé avant que la page juge.
 */
new \learning\DateEnrollmentPage(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->applyElement(function($data, \learning\DateEnrollment $eDateEnrollment) {
		\learning\DateEnrollmentLib::fillLessons(new Collection([$eDateEnrollment]));
	})
	->read('/formation/date/inscription/{id}/attestation', function($data) {

		$content = \main\PdfLib::build('/learning/pdf:presence?id='.$data->e['id'], footer: \main\PdfUi::getPagingFooter());

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new PdfAction($content, \learning\AttestationUi::getPresenceFilename($data->e));

	}, validate: ['canRead', 'acceptPresenceAttestation']);

/**
 * La date d'arrivée d'un déplacement, postée par le panneau : une autre date de la même formation,
 * lue comme au panneau (`DateEnrollmentLib::fillMoveDate()`), et ce qui la ferme refusé comme sous
 * le verrou de `DateEnrollmentLib::move()`.
 */
$getMoveElement = function(\learning\DateEnrollment $e): \learning\DateEnrollment {

	$eDate = \learning\DateLib::getById(POST('date'));

	if($eDate->empty()) {
		\learning\DateEnrollment::fail('date.check');
		return new \learning\DateEnrollment();
	}

	if(
		$eDate['course']->is($e['date']['course']) === FALSE or
		$eDate->is($e['date'])
	) {
		throw new NotExpectedAction('Date of another course');
	}

	\learning\DateEnrollmentLib::fillMoveDate($e, $eDate);

	if($eDate['moveRefusal'] !== NULL) {
		\learning\DateEnrollment::fail($eDate['moveRefusal'], wrapper: 'date');
	}

	return \learning\DateEnrollmentLib::getMoveElement($e, $eDate);

};

/**
 * Le mail de clôture d'une date que VIVEA finance (lot G194), renvoyé à la main depuis la roue de la
 * place : la garde lit la page que la place a reçue, puisque sans replay il ne repart qu'avec elle.
 */
new \learning\DateEnrollmentPage(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->applyElement(function($data, \learning\DateEnrollment $eDateEnrollment) {
		$eDateEnrollment['eDateCertificate'] = \learning\DateCertificateLib::getMailed($eDateEnrollment);
	})
	->write('doResendClosing', function($data) {

		\learning\DateCertificateLib::resend($data->e);

		throw new ReloadAction('learning', 'DateEnrollment::closingResent');

	}, validate: ['canManage', 'acceptResendClosing']);

/**
 * La fiche d'une inscription, ouverte depuis la liste des inscrits : ce que la personne a donné en
 * s'inscrivant, copié sur la ligne, et ses réponses aux questions du réseau.
 */
new \learning\DateEnrollmentPage(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->read('get', function($data) {

		$data->e['cEnrollmentAnswer'] = \learning\EnrollmentAnswerLib::getByDateEnrollment($data->e);

		// Les gestes de la roue se font aussi dans la fiche : ce que la roue de la liste lit, la page le lit ici.
		$data->e['date']['eCommunity'] = $data->e['date']['course']['community']->community();
		\learning\DateEnrollmentLib::fillLosesLessons($data->e['date']['course'], new Collection([$data->e]));
		\learning\DateEnrollmentLib::fillLessons(new Collection([$data->e]));
		\learning\CommunityLib::fillRefunded(new Collection([$data->e]));
		\learning\CommunityLib::fillPaidSale(new Collection([$data->e]));

		if($data->e['diagnostic']->notEmpty()) {
			$data->e['diagnostic'] = \learning\DiagnosticLib::getById($data->e['diagnostic']);
			\learning\DiagnosticLib::fill($data->e['diagnostic']);
		}

		throw new ViewAction($data);

	}, validate: ['canManage', 'acceptManage'])
	/**
	 * L'équipe complète et corrige ce que la personne a donné en s'inscrivant, depuis sa fiche, par une
	 * liste à elle (`DateEnrollment::getPropertiesPersonalByCommunity()`), sans rien écrire sur le
	 * compte. Seuls les champs postés s'écrivent : un champ que le panneau ne montrait pas garde sa
	 * valeur, alors que `build()` le lirait vide. L'adresse se poste en bloc, dès que l'un de ses
	 * quatre champs l'est.
	 */
	->read('updatePersonal', function($data) {

		throw new ViewAction($data);

	}, validate: ['canManage', 'acceptUpdatePersonal'])
	->write('doUpdatePersonal', function($data) {

		$fw = new FailWatch();

		$properties = $data->e->getPropertiesPersonalByCommunity();

		$data->e->build($properties, $_POST, new PropertyList(\learning\DateEnrollment::BUILD_PERSONAL));

		$fw->validate();

		// L'adresse s'écrit en bloc ou pas du tout : `updatePersonal()` écrit ses quatre colonnes sous
		// `deliveryAddress`, que `build()` vient de juger entière ou vide sur les quatre champs.
		$addressPosted = (post_exists('deliveryStreet1') or post_exists('deliveryStreet2') or post_exists('deliveryPostcode') or post_exists('deliveryCity'));

		$propertiesPosted = array_values(array_filter($properties, fn(string $property) => match($property) {
			'deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity' => FALSE,
			'deliveryAddress' => $addressPosted,
			default => post_exists($property)
		}));

		\learning\DateEnrollmentLib::updatePersonal($data->e, $propertiesPosted, POST('fingerprint'));

		$fw->validate();

		throw new ReloadAction('learning', 'DateEnrollment::personalUpdated');

	}, validate: ['canManage', 'acceptUpdatePersonal'])
	->read('updateVivea', function($data) {

		// La page entière seule poste l'origine : le panneau recharge l'écran qu'il recouvre.
		$data->origin = (Route::getRequestedWith() === 'ajax') ? '' : 'list';

		// Le prix que le statut « non finançable » préremplit, `LearningDate.changeViveaPrice()`.
		$data->e['pricePublic'] = \learning\DateEnrollmentLib::getPriceForNew($data->e['date'], \learning\DateEnrollment::PUBLIC, $data->e['subscribedAt']);
		\learning\CommunityLib::fillRefunded(new Collection([$data->e]));
		\learning\CommunityLib::fillPaidSale(new Collection([$data->e]));

		throw new ViewAction($data);

	}, validate: ['canManage', 'acceptUpdateVivea'])
	->write('doUpdateVivea', function($data) {

		$fw = new FailWatch();

		$properties = \learning\DateEnrollmentLib::getPropertiesVivea()($data->e);

		$data->e->build($properties, $_POST);

		$fw->validate();

		// Le lien part pour une place que sa page laisse payer (`DateEnrollment::acceptPay()`), et son
		// refus arrive avant l'enregistrement : un suivi écrit sans le lien demandé laisserait croire
		// à l'équipe que rien n'a été enregistré.
		$sendPayment = (POST('sendPayment', 'bool') and $data->e->acceptPay());

		if($sendPayment) {

			$refusal = \learning\DateEnrollmentLib::getMailPaymentRefusal($data->e);

			if($refusal !== NULL) {
				// Le refus du lien parti dans l'heure dit comment enregistrer le suivi sans lui.
				\learning\DateEnrollment::fail(($refusal === 'paymentMailed') ? 'sendPayment.mailed' : $refusal);
			}

			$fw->validate();

		}

		\learning\DateEnrollmentLib::updateVivea($data->e, $properties);

		$fw->validate();

		if($sendPayment) {
			\learning\DateEnrollmentLib::mailPayment($data->e);
			$fw->validate();
		}

		// Sur une date sans financement VIVEA, le panneau ne tient que par le blocage : levé, son
		// adresse refuserait, et la page entière mène à la liste des inscrits.
		if(POST('origin') === 'list') {

			if($data->e->acceptUpdateVivea()) {
				throw new RedirectAction(\learning\DateEnrollmentUi::urlUpdateVivea($data->e).'&success=learning\\DateEnrollment::viveaUpdated', httpStatus: 'HTTP/1.1 302 Found');
			}

			throw new RedirectAction(\learning\DateEnrollmentUi::urlList($data->e['date']).'?success=learning\\DateEnrollment::viveaUpdated', httpStatus: 'HTTP/1.1 302 Found');

		}

		throw new ReloadAction('learning', 'DateEnrollment::viveaUpdated');

	}, validate: ['canManage', 'acceptUpdateVivea'])
	->read('updatePrice', fn($data) => throw new ViewAction($data), validate: ['canManage', 'acceptUpdatePrice'])
	->write('doUpdatePrice', function($data) {

		$fw = new FailWatch();

		$data->e->build(['price'], $_POST);

		$fw->validate();

		\learning\DateEnrollmentLib::updatePrice($data->e);

		$fw->validate();

		throw new ReloadAction('learning', 'DateEnrollment::priceUpdated');

	}, validate: ['canManage', 'acceptUpdatePrice'])
	->write('doMailPayment', function($data) {

		$fw = new FailWatch();

		\learning\DateEnrollmentLib::mailPayment($data->e);

		$fw->validate();

		throw new ReloadAction('learning', 'DateEnrollment::paymentMailed');

	}, validate: ['canManage', 'acceptMailPayment'])
	->write('doMailAttestation', function($data) {

		$fw = new FailWatch();

		\learning\DateEnrollmentLib::mailAttestation($data->e);

		$fw->validate();

		// Posée par le suivi VIVEA ouvert en page entière, que le rechargement rouvrirait sans elle.
		if(POST('origin') === 'list') {
			throw new RedirectAction(\learning\DateEnrollmentUi::urlUpdateVivea($data->e).'&success=learning\\DateEnrollment::attestationAsked', httpStatus: 'HTTP/1.1 302 Found');
		}

		throw new ReloadAction('learning', 'DateEnrollment::attestationAsked');

	}, validate: ['canManage', 'acceptMailAttestation'])
	->read('move', function($data) {

		// Une vente réglée sans règlement reçu sur la ligne, ou remboursée, ne se lit pas dans
		// `acceptMove()`.
		$paymentState = \learning\DateEnrollmentLib::getPaymentState($data->e);

		if($paymentState !== NULL) {
			throw new FailAction(match($paymentState) {
				'paid' => 'learning\DateEnrollment::move.paid',
				'refunded' => 'learning\DateEnrollment::move.refunded'
			});
		}

		$data->cDate = \learning\DateEnrollmentLib::getMoveDates($data->e);
		$data->e['moveOpen'] = $data->cDate->find(fn(\learning\Date $eDate) => $eDate['moveRefusal'] === NULL)->notEmpty();

		throw new ViewAction($data);

	}, validate: ['canManage', 'acceptMove'])
	/**
	 * Le panneau redessine ce qui suit le choix de la date sans rien écrire : la ligne telle qu'elle
	 * arrivera, et l'e-mail qui partira.
	 */
	->read('doMovePreview', function($data) use($getMoveElement) {

		$fw = new FailWatch();

		$data->eDateEnrollment = $getMoveElement($data->e);

		$fw->validate();

		// Seuls les champs que le panneau montre déjà : au choix de la date, aucun n'est posté.
		$properties = array_filter(\learning\DateEnrollmentLib::getPropertiesMove()($data->eDateEnrollment), fn(string $property) => post_exists($property));

		$data->eDateEnrollment->build($properties, $_POST);

		$fw->validate();

		$data->mail = \learning\DateEnrollmentLib::getMovePreviewMail($data->eDateEnrollment);

		throw new ViewAction($data);

	}, method: 'post', validate: ['canManage', 'acceptMove'])
	->write('doMove', function($data) use($getMoveElement) {

		$fw = new FailWatch();

		$eDateEnrollment = $getMoveElement($data->e);

		$fw->validate();

		$eDateEnrollment->build(\learning\DateEnrollmentLib::getPropertiesMove()($eDateEnrollment), $_POST);

		$fw->validate();

		\learning\DateEnrollmentLib::move($eDateEnrollment);

		$fw->validate();

		throw new ReloadAction('learning', 'DateEnrollment::moved');

	}, validate: ['canManage', 'acceptMove']);

/**
 * L'équipe ajoute une personne à une date, depuis la tête de la liste de ses inscrits : ce que la
 * page publique demande sans compte, hors engagements, et le prix d'une date qu'elle paie, prérempli
 * par celui du statut (`DateEnrollmentLib::getPriceForNew()`). Le décompte des places finançables
 * dit au panneau si le statut VIVEA se demande encore.
 */
new \learning\DateEnrollmentPage(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->getCreateElement(function($data) {

		$eDate = \learning\DateLib::getById(INPUT('date'))->validate('canWrite');

		$eDate['course']->validate('acceptLearning');

		\learning\DateEnrollmentLib::fillCounts(new Collection([$eDate]));

		return \learning\DateEnrollmentLib::getCommunityCreateElement($eDate);

	})
	->create(function($data) {

		$data->mail = \learning\DateEnrollmentLib::getExampleMail($data->e['date'], \learning\DateEnrollment::CUSTOMIZE_ADDED);
		$data->e['memberPick'] = \learning\DateEnrollmentLib::acceptMemberPick($data->e['date']);

		throw new ViewAction($data);

	}, page: 'createByCommunity', validate: ['canManage', 'acceptCreateByCommunity'])
	/**
	 * La recherche de l'onglet « Un membre du réseau », sous les mêmes portes que le panneau : le nom
	 * et la structure des membres dont le nom contient la saisie, jamais leur adresse.
	 */
	->create(function($data) {

		if(\learning\DateEnrollmentLib::acceptMemberPick($data->e['date']) === FALSE) {
			throw new NotExpectedAction('Member pick');
		}

		$data->cDateEnrollmentMember = \learning\DateEnrollmentLib::getMembersForDate($data->e['date'], POST('query'));

		throw new ViewAction($data);

	}, method: 'post', page: 'queryMember', validate: ['canManage', 'acceptCreateByCommunity'])
	->create(function($data) {

		$fw = new FailWatch();

		// L'onglet « Un membre du réseau » ne poste que l'identifiant du membre, dont le serveur tire
		// l'identité (`DateEnrollmentLib::getMemberInput()`).
		$input = (POST('source') === 'member') ? \learning\DateEnrollmentLib::getMemberInput($data->e['date'], POST('member', '?string'), $_POST) : $_POST;

		$fw->validate();

		$data->e->build(\learning\DateEnrollmentLib::getPropertiesCreateByCommunity()($data->e), $input);

		$fw->validate();

		\learning\DateEnrollmentLib::createByCommunity($data->e);

		$fw->validate();

		// Sur une date passée, rien n'est parti (`DateEnrollmentLib::createByCommunity()`).
		throw new ReloadAction('learning', $data->e['past'] ? 'DateEnrollment::createdByCommunityPast' : 'DateEnrollment::createdByCommunity');

	}, method: 'post', page: 'doCreateByCommunity', validate: ['canManage', 'acceptCreateByCommunity']);

/**
 * La liste des inscrits d'une date et sa feuille d'émargement, pour l'encadrement de la date
 * (`Date::canRun()`), et son export, pour qui écrit la formation seulement. La liste est un écran du
 * réseau : elle en prend le gabarit, et la barre « Changer » y passe d'une date à l'autre de la
 * formation.
 *
 * Ce qui écrit la formation ou ses inscriptions (confirmer, déplacer, annuler, ajouter, le quiz, les
 * attestations, la feuille signée, la roue de la date) reste à qui l'écrit : `canWrite` dit à l'écran
 * ce qu'il montre, et chaque geste garde sa propre porte.
 */
new Page(function($data) {

		\user\ConnectionLib::checkLogged();

		$data->eDate = \learning\DateLib::getById(INPUT('id'))->validate('canRun', 'acceptWrite');
		$data->eDate['canWrite'] = $data->eDate->assertWrite();
		$data->eDate['canReadSurvey'] = $data->eDate->canReadSurvey();
		$data->eCourse = $data->eDate['course'];

		$data->cDateEnrollment = \learning\DateEnrollmentLib::getByDate($data->eDate);

		// Le bouton d'ouverture juge le nombre de confirmées, le résultat au quiz le rapporte au même
		// nombre : la liste et l'export les lisent tous deux.
		\learning\DateEnrollmentLib::fillCounts(new Collection([$data->eDate]));
		\learning\DateEnrollmentLib::fillLinkRecipients(new Collection([$data->eDate]));
		\learning\VisioLib::fillZoomMeeting(new Collection([$data->eDate]));
		$data->eDate['eLessonQuiz'] = \learning\LessonLib::getLastQuiz($data->eCourse);

		// Le bouton d'envoi du questionnaire juge qu'il a au moins une question à poser.
		$data->eDate['surveyQuestions'] = $data->eDate->isSurveyMailed() ? 0 : \learning\EnrollmentQuestionLib::getSurveyByCourse($data->eCourse)->count();

		if($data->eDate->isQuizOpened()) {
			\learning\ProgressLib::fillDateQuiz($data->eDate, $data->cDateEnrollment);
		}

	})
	->get('/formation/date/{id}', function($data) {

		$data->origin = GET('origin', \learning\CourseUi::ORIGINS, '');

		\learning\DateEnrollmentLib::fillAttendedByDate($data->eDate);
		\learning\DateEnrollmentLib::fillAttestationRecipients($data->eDate, $data->cDateEnrollment);
		\learning\DateCertificateLib::fillMailed($data->eDate, $data->cDateEnrollment);

		$data->cDateSheet = \learning\DateSheetLib::getByDate($data->eDate);
		$data->eDate['sheets'] = $data->cDateSheet->count();

		\learning\DateEnrollmentLib::fillLosesLessons($data->eCourse, $data->cDateEnrollment);
		\learning\ObjectiveAnswerLib::fillDate($data->eDate, $data->cDateEnrollment);
		\learning\DateEnrollmentLib::fillPersonalColumns($data->eDate, $data->cDateEnrollment);
		\learning\CommunityLib::fillRefunded($data->cDateEnrollment);
		\learning\CommunityLib::fillPaidSale($data->cDateEnrollment);

		$data->eStructure = \structure\StructureLib::getById($data->eCourse['community']);
		$data->eDate['eCommunity'] = \structure\CommunityLib::getByStructure($data->eStructure);

		// L'adresse d'inscription que l'état vide propose de copier, seulement si elle inscrit : fermée
		// (lot annuaire), elle mène au site de l'organisme, qui a sa propre adresse.
		$data->publicUrl = ($data->eDate->acceptPublicEnroll($data->eStructure) and $data->eCourse->isExternal() === FALSE)
			? \learning\DatePublicUi::urlDate($data->eDate['eCommunity'], $data->eDate)
			: '';

		$data->cDate = \learning\DateLib::getByCourse($data->eCourse);

		throw new CommunityAction($data);

	})
	// L'ancienne adresse de la page, que gardent des favoris et des e-mails déjà partis.
	->get('/formation/date/{id}/inscrits', fn($data) => throw new PermanentRedirectAction(\learning\DateEnrollmentUi::urlList($data->eDate, GET('origin', \learning\CourseUi::ORIGINS, ''))))
	/**
	 * La feuille d'émargement (lot L8e), rendue par l'adresse signée de `pdf:sheet`, que le navigateur
	 * sans tête lit sans compte connecté : le droit est jugé par la Page, l'état ici.
	 */
	->get('/formation/date/{id}/emargement', function($data) {

		if($data->eDate->acceptSheet() === FALSE) {
			throw new NotAllowedAction();
		}

		$content = \main\PdfLib::build('/learning/pdf:sheet?id='.$data->eDate['id'], footer: \main\PdfUi::getPagingFooter());

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new PdfAction($content, \learning\SheetUi::getFilename($data->eDate));

	})
	/**
	 * Le fichier porte ce que la liste de l'encadrant ne montre pas, adresse e-mail, téléphone, sexe,
	 * adresse et réponses de chaque inscrit (décidé le 2026-12-10) : il reste à l'équipe du réseau.
	 */
	->get('export', function($data) {

		if($data->eDate->canWrite() === FALSE) {
			throw new NotAllowedAction();
		}

		\learning\DateEnrollmentLib::fillExport($data->eDate, $data->cDateEnrollment);

		throw new CsvAction(new \learning\DateEnrollmentUi()->getExport($data->eDate, $data->cDateEnrollment), 'inscrits-'.$data->eDate['id'].'.csv');

	});
?>
