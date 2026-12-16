<?php
namespace learning;

/**
 * L'inscription d'une personne à une date d'une formation de réseau, et ce qu'elle devient : à
 * confirmer par le réseau, confirmée, en liste d'attente, ou annulée par l'un ou l'autre.
 *
 * Une ligne par personne et par date (`UNIQUE [user, date]`) : se réinscrire rouvre la ligne annulée
 * au lieu d'en écrire une seconde (`DateEnrollmentLib::create()`). Elle ne crée pas d'`Enrollment`,
 * qui porte le suivi des leçons : suivre les leçons reste un geste à part.
 *
 * Une ligne venue de la page publique du réseau peut n'avoir pas de compte (`user` vide) : elle porte
 * alors l'identité saisie (`firstName`, `lastName`, `email`, `structureName`), unique par adresse et
 * par date, jusqu'à ce qu'un compte à la même adresse se connecte (`UserObserverLib::logIn()`). Toute
 * ligne publique porte un jeton (`token`), l'adresse de la ligne dans les e-mails, par laquelle elle
 * se relit et s'annule. Le nom et l'adresse d'une ligne se lisent toujours par `getName()` et
 * `getEmail()` (contrôle : `DateEnrollmentContactSentinel`).
 */
class DateEnrollment extends DateEnrollmentElement {

	const CUSTOMIZE_LINKED = 'learning-date-linked';
	const CUSTOMIZE_QUIZ_OPENED = 'learning-date-quiz';
	const CUSTOMIZE_ATTESTATION = 'learning-date-attestation';
	const CUSTOMIZE_DATE_CANCELED = 'learning-date-canceled';
	const CUSTOMIZE_COURSE_DELETED = 'learning-course-deleted';
	const CUSTOMIZE_CANCELED_BY_COMMUNITY = 'learning-date-canceled-community';
	const CUSTOMIZE_ADDED = 'learning-date-added';
	const CUSTOMIZE_MOVED = 'learning-date-moved';
	const CUSTOMIZE_SURVEY = 'learning-date-survey';
	const CUSTOMIZE_CLOSING = 'learning-date-closing';

	// La liste que construit l'équipe qui complète ou corrige une inscription (`DateEnrollmentLib::updatePersonal()`)
	const BUILD_PERSONAL = 'personal';

	// La réponse « Je ne sais pas » au statut VIVEA, que le formulaire d'inscription poste à la place d'une
	// valeur de l'enum : elle s'écrit finançable, avec `viveaUnsure` (étape `unsure` de `vivea`)
	const VIVEA_UNSURE = 'unsure';

	public static function getSelection(): array {

		return parent::getSelection() + [
			'date' => Date::getSelection(),
			'user' => ['firstName', 'lastName', 'email'],
			'structure' => ['name', 'organic'],
			// La liste des inscrits n'en montre que le résultat : la fiche relit le diagnostic entier.
			'diagnostic' => ['result'],
		];

	}

	/**
	 * La personne lit sa propre ligne ; le réseau lit toutes celles de ses dates.
	 */
	public function canRead(): bool {

		$this->expects(['user']);

		return (
			$this['user']->isOnline() or
			$this->canManage()
		);

	}

	/**
	 * S'inscrire demande de lire la formation, comme la commencer (`Enrollment::canCreate()`) : un
	 * réseau qui ne l'a pas partagée avec la ferme ne reçoit pas d'inscription de sa part.
	 */
	public function canCreate(): bool {

		$this->expects(['user', 'date' => ['course']]);

		return (
			$this['user']->isOnline() and
			$this['date']['course']->canRead()
		);

	}

	/**
	 * La personne annule sa propre inscription depuis la fiche ; le réseau annule par `canManage()`,
	 * depuis la liste, et l'e-mail part alors dans l'autre sens.
	 */
	public function canCancel(): bool {

		$this->expects(['user']);

		return $this['user']->isOnline();

	}

	/**
	 * Le niveau de départ se donne par la personne elle-même, jamais par l'équipe : depuis la fiche,
	 * le membre de la ligne ; par la page de l'inscription, le jeton tient lieu de droit.
	 */
	public function canLevel(): bool {

		$this->expects(['user']);

		return $this['user']->isOnline();

	}

	/**
	 * Confirmer, donner une place, annuler au nom du réseau, lire la liste et l'exporter : ce que
	 * peut l'équipe qui écrit la formation.
	 */
	public function canManage(): bool {

		$this->expects(['date' => ['course']]);

		return $this['date']['course']->canWrite();

	}

	/**
	 * Pointer la personne et corriger ses heures : un geste de l'encadrement de la date
	 * (`Date::canRun()`), quand le reste de la ligne demande d'écrire la formation.
	 */
	public function canAttend(): bool {

		$this->expects(['date' => ['course']]);

		return $this['date']->canRun();

	}

	/**
	 * La fiche d'une inscription se lit tant que sa formation reste datée et s'écrit encore, comme la
	 * liste qui y mène (`Date::acceptWrite()`).
	 */
	public function acceptManage(): bool {

		$this->expects(['status', 'date']);

		return (
			$this->isPaying() === FALSE and
			$this['date']->acceptWrite()
		);

	}

	/**
	 * Le prix d'une place se pose à la main sur une ligne ouverte qui n'est pas réglée, pour une date
	 * payée par la personne : une ligne payée garde le montant de son règlement.
	 */
	public function acceptUpdatePrice(): bool {

		$this->expects(['paidAt', 'date' => ['offer', 'endAt']]);

		return (
			$this->acceptManage() and
			$this->isOpen() and
			$this['paidAt'] === NULL and
			$this['date']['offer'] === Date::TRAINEE and
			$this['date']->isPast() === FALSE
		);

	}

	/**
	 * La personne ajoutée par l'équipe accepte les conditions du réseau sur la page de son
	 * inscription, une fois, tant qu'elle ne doit rien : une place due s'accepte en payant.
	 */
	public function acceptCommit(): bool {

		$this->expects(['committedAt', 'date' => ['endAt']]);

		return (
			$this->isOpen() and
			$this['committedAt'] === NULL and
			$this->isDue() === FALSE and
			$this['date']->isPast() === FALSE
		);

	}

	/**
	 * Le niveau de départ se donne ou se reprend par la page de l'inscription jusqu'à l'heure de début
	 * de la date, sur une ligne ouverte d'une formation qui a des objectifs listés (`cObjective`, posé
	 * par `ObjectiveAnswerLib` ou la page). Après, plus rien ne s'écrit : le départ est celui qu'on
	 * avait en arrivant.
	 */
	public function acceptLevel(): bool {

		$this->expects(['status', 'cObjective', 'date' => ['startAt']]);

		return (
			$this->isOpen() and
			$this['cObjective']->notEmpty() and
			$this['date']['startAt'] > \Clock::datetime()
		);

	}

	/**
	 * La personne qui a reçu le questionnaire de satisfaction y répond une fois, par le lien de son
	 * e-mail, tant qu'il est ouvert (`Date::isSurveyOpen()`). Une ligne annulée depuis l'envoi répond
	 * encore : elle a reçu le questionnaire comme les autres.
	 */
	public function acceptAnswerSurvey(): bool {

		$this->expects(['surveyMailedAt', 'surveyAnswered', 'date' => ['surveyMailedAt']]);

		return (
			$this['surveyMailedAt'] !== NULL and
			$this['surveyAnswered'] === FALSE and
			$this['date']->isSurveyOpen()
		);

	}

	/**
	 * Une place tenue qui doit encore son prix se paie depuis la page de l'inscription, tant que la
	 * date n'est pas passée. Elle a déjà sa place : aucun refus de place. Une place en attente n'en a
	 * pas, elle paie quand on la lui donne.
	 */
	public function acceptPay(): bool {

		$this->expects(['date' => ['endAt']]);

		return (
			$this->isTaken() and
			$this->isDue() and
			$this['date']->isPast() === FALSE
		);

	}

	/**
	 * L'équipe ajoute une personne à une date planifiée qu'elle écrit, par le même panneau qu'elle
	 * paie ou non sa place, sauf quand la formation inscrit sur le site de l'organisme. Une date en
	 * pause ou pleine reçoit l'ajout, l'équipe en est avertie (`Date::getEnrollAlerts()`) et
	 * n'inscrit pas en liste d'attente. Une date passée le reçoit aussi, pour la personne venue sans
	 * s'être inscrite, que l'équipe pointe ensuite : rien ne lui est envoyé et sa place n'a pas de
	 * prix (décidé le 2026-12-11). La même question cache le bouton et ferme la route ;
	 * `createByCommunity()` la relit sous le verrou (`DateEnrollmentLib::getLockedByCommunity()`).
	 */
	public function acceptCreateByCommunity(): bool {

		$this->expects(['date' => ['status', 'course' => ['externalOnly']]]);

		return (
			$this['date']->acceptWrite() and
			$this['date']['status'] === Date::PLANNED and
			$this['date']['course']->isExternal() === FALSE
		);

	}

	/**
	 * L'équipe fait passer une ligne ouverte sur une autre date de la même formation, tant que sa date
	 * se tient et qu'elle n'est pas réglée : un règlement reste attaché à la date payée, et son
	 * remboursement est à l'équipe. Une vente payée sans règlement reçu se lit au panneau et sous le
	 * verrou (`DateEnrollmentLib::move()`) : aucune requête ici, l'API ne lisant que les `accept*`.
	 */
	public function acceptMove(): bool {

		$this->expects(['paidAt', 'date' => ['endAt', 'course' => ['externalOnly']]]);

		return (
			$this->acceptCancel() and
			$this->acceptManage() and
			$this['paidAt'] === NULL and
			$this['date']['course']->isExternal() === FALSE
		);

	}

	public function assertCreateByCommunity(): bool {

		return (
			$this->acceptCreateByCommunity() and
			$this->canManage()
		);

	}

	/**
	 * Le lien de paiement repart à une place que la personne doit encore et qu'elle peut payer.
	 */
	public function acceptMailPayment(): bool {

		return (
			$this->acceptManage() and
			$this->acceptPay()
		);

	}

	/**
	 * La partie payer depuis la page publique : la ligne attend son paiement, ne prend aucune place
	 * et ne paraît nulle part.
	 */
	public function isPaying(): bool {

		$this->expects(['status']);

		return ($this['status'] === DateEnrollment::PAYING);

	}

	/**
	 * Ce que la ligne doit encore : un prix posé et aucun paiement reçu. Un prix à 0 est gratuit.
	 */
	public function isDue(): bool {

		$this->expects(['price', 'paidAt']);

		return (
			$this['price'] !== NULL and
			$this['price'] > 0 and
			$this['paidAt'] === NULL
		);

	}

	/**
	 * Ce que la place doit encore : une place tenue, ou partie payer depuis la page publique. Une place
	 * annulée ou en liste d'attente ne doit rien, même avec un prix posé et aucun paiement reçu. Ce
	 * qu'elle a déjà payé se lit toujours (`isPaid()`).
	 */
	public function isOwing(): bool {

		return (
			(
				$this->isPaying() or
				$this->isTaken()
			) and
			$this->isDue()
		);

	}

	/**
	 * La ligne tient une place de la date : une demande la tient déjà (règle 1 de `DateEnrollmentLib`),
	 * comme une inscription confirmée. C'est la seule liste des statuts qui tiennent une place, que
	 * lisent `acceptPay()` et `isOwing()`.
	 */
	public function isTaken(): bool {

		$this->expects(['status']);

		return in_array($this['status'], [DateEnrollment::REQUESTED, DateEnrollment::CONFIRMED], TRUE);

	}

	public function isPaid(): bool {

		$this->expects(['paidAt']);

		return ($this['paidAt'] !== NULL);

	}

	/**
	 * Une place réglée puis remboursée en entier, ou dont la contestation est perdue : elle reste
	 * prise, seul le paiement est tombé, et elle n'est plus à payer. `refundedAt` est posé par
	 * `CommunityLib::fillRefunded()`, que chaque page qui en parle appelle : `acceptMailPayment()` ne
	 * la lit donc pas, la page jugeant la ligne avant qu'elle l'ait.
	 */
	public function isRefunded(): bool {

		$this->expects(['refundedAt']);

		return (
			$this['refundedAt'] !== NULL and
			$this->isPaid() === FALSE
		);

	}

	/**
	 * Une place dont la vente a perdu une partie de son règlement, remboursée ou contestée : elle reste
	 * payée, et la liste comme la fiche le disent. Même origine que `isRefunded()`.
	 */
	public function isRefundedInPart(): bool {

		$this->expects(['refundedAt']);

		return (
			$this['refundedAt'] !== NULL and
			$this->isPaid()
		);

	}

	/**
	 * Une place qui doit encore son prix alors qu'une de ses ventes a reçu un paiement : réglée en
	 * partie, en trop, ou par une vente à un autre prix que le sien. Le règlement est à reprendre sur
	 * la vente, pas par un nouveau lien. `paidSale` est posé par `CommunityLib::fillPaidSale()`, avec
	 * `refundedAt`, sur la même règle qu'`isRefunded()`. Il n'est lu que d'une place qui doit son prix :
	 * un écran qui ne dessine que des places sans prix ne le pose pas.
	 */
	public function isPaymentUnmatched(): bool {

		if($this->isOwing() === FALSE) {
			return FALSE;
		}

		$this->expects(['paidSale']);

		return (
			$this['paidSale'] and
			$this->isRefunded() === FALSE
		);

	}

	/**
	 * L'état de la ligne, la seule règle que la liste des inscrits range et que la fiche affiche, dans
	 * cet ordre : `unmatched`, le règlement reçu ne correspond pas au prix, puis `due`, la place doit
	 * son prix et n'est pas remboursée, enfin son statut. Lu par `isOwing()`, une ligne en attente ou
	 * annulée ne doit rien, même avec un prix. Lit `refundedAt` et `paidSale`, que la page pose
	 * (`CommunityLib::fillRefunded()`, `CommunityLib::fillPaidSale()`).
	 */
	public function getState(): string {

		if($this->isPaymentUnmatched()) {
			return 'unmatched';
		}

		if(
			$this->isOwing() and
			$this->isRefunded() === FALSE
		) {
			return 'due';
		}

		return $this['status'];

	}

	/**
	 * Une place à vérifier que plusieurs ventes ont reçu un paiement : aucun écran ne lui calcule de
	 * reste sur leur somme, chaque vente se vérifiant sur sa fiche. `cSalePaid` est posé avec `paidSale`.
	 */
	public function isPaidBySeveralSales(): bool {

		$this->expects(['cSalePaid']);

		return ($this['cSalePaid']->count() > 1);

	}

	/**
	 * Ce qui reste à régler d'une place à vérifier par une seule vente, négatif pour un trop-perçu.
	 * `paymentReceived` est posé avec `paidSale`.
	 */
	public function getPaymentRemaining(): float {

		$this->expects(['price', 'paymentReceived']);

		return round($this['price'] - $this['paymentReceived'], 2);

	}

	/**
	 * La date prend des inscriptions (`acceptOpen()`), elles ne sont pas closes (`acceptEnd()`) ni en
	 * pause (`acceptPause()`). La ligne est celle que `DateEnrollmentPage::getCreateElement()` a
	 * chargée, existante ou neuve : aucune requête ici, l'API ne lisant que les `accept*`.
	 */
	public function acceptCreate(): bool {

		return (
			$this->acceptOpen() and
			$this->acceptEnd() and
			$this->acceptPause()
		);

	}

	/**
	 * Une date planifiée et à venir d'une formation publiée, dont les inscriptions ne sont pas
	 * fermées sur le site de l'organisme (lot annuaire), sur laquelle la personne n'a pas de ligne
	 * encore ouverte, et que rien ne ferme à la personne (`userRefusal`, posé par
	 * `DateEnrollmentLib::getCreateElement()` et `fillForCourse()`). Un refus définitif, que la page
	 * dit avant celui, passager, de la pause.
	 */
	public function acceptOpen(): bool {

		$this->expects(['status', 'userRefusal', 'date' => ['status', 'endAt', 'course' => ['type', 'community', 'externalOnly']]]);

		return (
			$this->isOpen() === FALSE and
			$this['userRefusal'] === NULL and
			$this['date']['status'] === Date::PLANNED and
			$this['date']->isPast() === FALSE and
			$this['date']['course']->isDated() and
			$this['date']['course']->isExternal() === FALSE and
			$this['date']['course']->acceptRead()
		);

	}

	/**
	 * Le délai de la formation n'est pas passé (`Date::isEnrollmentEnded()`). Une question à part,
	 * comme la pause, pour que la page qui refuse dise que les inscriptions sont closes, avant la
	 * pause, qui ne rouvre rien d'une date close. Relu sous le verrou de la date
	 * (`DateEnrollmentLib::getClosedReason()`).
	 */
	public function acceptEnd(): bool {

		$this->expects(['date']);

		return ($this['date']->isEnrollmentEnded() === FALSE);

	}

	/**
	 * Ni la date ni sa formation ne sont en pause (`Date::isEnrollmentPaused()`). Une question à part,
	 * pour que la page qui refuse dise quoi faire ensuite. Relu sous le verrou de la date
	 * (`DateEnrollmentLib::getClosedReason()`).
	 */
	public function acceptPause(): bool {

		$this->expects(['date']);

		return ($this['date']->isEnrollmentPaused() === FALSE);

	}

	/**
	 * L'inscription par la page publique du réseau de l'adresse (`$eStructureCommunity`, posé par
	 * `DateEnrollmentLib::getPublicCreateElement()`) : la date y paraît, la ligne chargée n'est pas
	 * déjà ouverte, et la formation n'inscrit pas sur le site de l'organisme. Aucun droit à tenir, la
	 * page est ouverte à tous ; le doublon, le plafond par adresse et la limite par poste se lisent
	 * sous le verrou, dans `createPublic()`. Pas d'inscription pendant une pause, ni sur une date
	 * close, annulée ou passée, dont la page se lit encore. Une formation de `Course::hasChecks()` se juge
	 * sur une structure, qu'un visiteur n'a pas : elle n'inscrit qu'un compte (décidé le 2026-11-06),
	 * que le formulaire invite à se connecter.
	 */
	public function acceptPublicCreate(): bool {

		$this->expects(['user', 'date' => ['status', 'endAt', 'course' => ['externalOnly', 'checks']]]);

		return (
			$this->acceptPublicRead() and
			$this['date']->acceptPublicEnroll($this['eStructureCommunity']) and
			$this->acceptEnd() and
			$this->acceptPause() and
			$this['date']['course']->isExternal() === FALSE and
			(
				$this['user']->notEmpty() or
				$this['date']['course']->hasChecks() === FALSE
			) and
			$this->acceptAccount()
		);

	}

	/**
	 * Un réseau qui demande un compte pour s'inscrire (`Community::learningAccount`) n'inscrit à ses
	 * dates qu'un compte connecté : son compte garde l'inscription, et le diagnostic qu'il a fait.
	 */
	public function acceptAccount(): bool {

		$this->expects(['user', 'eStructureCommunity']);

		return (
			$this['user']->notEmpty() or
			$this['eStructureCommunity']->getCommunity('learningAccount') === FALSE
		);

	}

	/**
	 * La page d'une date sur l'adresse publique, avant toute inscription : la date s'y lit, annulée ou
	 * passée comprise, sans l'état de l'inscription. Fermée sur Ouvretaferme (lot annuaire), la date
	 * s'y ouvre encore, pour mener au site de l'organisme : une adresse déjà partagée par le réseau
	 * ne devient pas une 404.
	 */
	public function acceptPublicRead(): bool {

		$this->expects(['status', 'date', 'eStructureCommunity']);

		return (
			$this->isOpen() === FALSE and
			$this['date']->acceptPublicRead($this['eStructureCommunity'])
		);

	}

	/**
	 * Une ligne annulée ne s'annule pas deux fois, et une date passée garde ses inscrits tels qu'ils
	 * sont venus.
	 */
	public function acceptCancel(): bool {

		$this->expects(['date' => ['endAt']]);

		return (
			$this->isOpen() and
			$this['date']->isPast() === FALSE
		);

	}

	/**
	 * La personne annule elle-même une place qu'elle n'a pas réglée : une place payée s'annule par
	 * l'équipe, qui décide du remboursement.
	 */
	public function acceptCancelMine(): bool {

		$this->expects(['paidAt']);

		return (
			$this->acceptCancel() and
			$this->isPaid() === FALSE
		);

	}

	public function acceptConfirm(): bool {

		$this->expects(['status']);

		return (
			$this['status'] === DateEnrollment::REQUESTED and
			$this->acceptCancel()
		);

	}

	/**
	 * Seulement l'état de la ligne : une date pleine reçoit la personne, l'équipe en est avertie, et
	 * le plafond VIVEA se compte sous le verrou de la date, dans `DateEnrollmentLib::giveSeat()`.
	 */
	public function acceptGiveSeat(): bool {

		$this->expects(['status']);

		return (
			$this['status'] === DateEnrollment::WAITING and
			$this->acceptCancel()
		);

	}

	/**
	 * L'équipe pointe une personne confirmée, une fois la date finie (`Date::acceptAttendance()`).
	 * Une demande restée à confirmer, une personne en attente ou une annulée ne sont pas venues au
	 * titre de la date. Ne passe pas par `acceptCancel()`, qui refuse la date passée.
	 */
	public function acceptAttend(): bool {

		$this->expects(['status', 'date']);

		return (
			$this['status'] === DateEnrollment::CONFIRMED and
			$this['date']->acceptAttendance()
		);

	}

	/**
	 * Les heures ne se corrigent que sur une personne pointée : une valeur posée sans pointage
	 * resterait en base sans que rien ne l'affiche, et reviendrait au pointage suivant.
	 */
	public function acceptAttendedMinutes(): bool {

		return (
			$this->acceptAttend() and
			$this->isAttended()
		);

	}

	/**
	 * La place relève de l'attestation de présence (lot L8f) : confirmée et pointée, sur une date
	 * planifiée et finie, d'une formation sans leçon. Une formation à leçons a l'attestation de suivi
	 * (`Course::acceptAttestation()`), qui additionne déjà les dates pointées, et les deux ne se
	 * délivrent jamais ensemble. `lessons` est posé sur la formation de la date par
	 * `DateEnrollmentLib::fillLessons()`.
	 */
	public function hasPresenceAttestation(): bool {

		$this->expects(['status', 'attendedAt', 'date' => ['status', 'endAt', 'course' => ['lessons']]]);

		return (
			$this['status'] === DateEnrollment::CONFIRMED and
			$this->isAttended() and
			$this['date']['status'] === Date::PLANNED and
			$this['date']->isPast() and
			$this['date']['course']['lessons'] === 0
		);

	}

	/**
	 * L'attestation de présence se délivre à une place qui en relève, et seulement quand la formation
	 * a ses objectifs : l'article L6353-1 du code du travail veut qu'elle les cite, et une attestation
	 * qui les tairait ne vaudrait rien. Aucun droit ici : la page à jeton n'a pas de compte, et la
	 * route de la fiche pose `canRead()` à côté.
	 */
	public function acceptPresenceAttestation(): bool {

		$this->expects(['date' => ['course' => ['objectives', 'objectivesListedAt', 'cObjective']]]);

		return (
			$this->hasPresenceAttestation() and
			$this['date']['course']->hasObjectives()
		);

	}

	/**
	 * L'attestation de présence attend encore son e-mail : la place en relève, elle a une adresse,
	 * et aucun envoi ne l'a encore portée. Les objectifs n'y entrent pas : une place qui attend la
	 * sienne sur une formation qui n'en a pas encore, c'est ce qui fait paraître « Écrire les
	 * objectifs » à l'équipe. Une place dépointée puis repointée a gardé sa trace
	 * d'envoi (`attestationMailedAt` ne se vide jamais) et ne la reçoit pas une seconde fois.
	 */
	public function isAttestationAwaited(): bool {

		$this->expects(['attestationMailedAt']);

		return (
			$this->hasPresenceAttestation() and
			$this['attestationMailedAt'] === NULL and
			$this->getEmail() !== NULL
		);

	}

	/**
	 * La place reçoit le mail de clôture d'une date que VIVEA finance (lot G194) : confirmée, pointée
	 * présente, et avec une adresse.
	 */
	public function isClosingRecipient(): bool {

		$this->expects(['status', 'attendedAt']);

		return (
			$this['status'] === DateEnrollment::CONFIRMED and
			$this->isAttended() and
			$this->getEmail() !== NULL
		);

	}

	/**
	 * La place attend le replay seul : elle reçoit le mail de clôture, n'a encore rien reçu, et la date a
	 * un replay. Sans replay, une place sans page n'a rien à recevoir, comme celle qu'un envoi a laissée
	 * « Sans certificat » : elle rentre dans le compte dès qu'un replay est saisi. Le bouton du panneau
	 * (`DateCertificateUi::getSubmit()`) et l'envoi (`DateCertificateLib::send()`) la lisent avec la page
	 * retrouvée et le choix à faire ; la fiche de la date et la colonne Certificat, par
	 * `isClosingAwaited()`, qui l'englobe.
	 */
	public function isReplayAwaited(Date $eDate): bool {

		$eDate->expects(['replayUrl']);
		$this->expects(['closingMailedAt']);

		return (
			$this->isClosingRecipient() and
			$this['closingMailedAt'] === NULL and
			$eDate['replayUrl'] !== NULL
		);

	}

	/**
	 * La place attend quelque chose du prochain envoi des documents de fin de formation : une page du
	 * dépôt en cours retrouvée à son nom (`eDateCertificateFound`), un choix de page à faire
	 * (`closingRequired`), ou le replay seul (`isReplayAwaited()`). Une place sans rien de cela est
	 * « Sans certificat ». La fiche de la date et la colonne Certificat en jugent par cette règle, que
	 * `DateCertificateLib::fillMailed()` prépare.
	 */
	public function isClosingAwaited(Date $eDate): bool {

		$this->expects(['eDateCertificateFound', 'closingRequired']);

		return (
			$this->isClosingRecipient() and
			(
				$this['eDateCertificateFound']->notEmpty() or
				$this['closingRequired'] or
				$this->isReplayAwaited($eDate)
			)
		);

	}

	/**
	 * La page de la place manque au PDF de VIVEA déposé : elle est finançable, aucune page du dépôt en
	 * cours ne la nomme, et aucune page libre ne peut la servir (`closingState` à `missing` sans choix à
	 * faire). Redéposer le PDF complet la lui donne. Sans dépôt en cours, rien ne manque encore.
	 */
	public function isClosingPageMissing(Date $eDate): bool {

		$eDate->expects(['cDateCertificate']);
		$this->expects(['closingState', 'closingRequired']);

		return (
			$this->isClosingRecipient() and
			$eDate['cDateCertificate']->notEmpty() and
			$this['closingState'] === 'missing' and
			$this['closingRequired'] === FALSE
		);

	}

	/**
	 * Ce que la colonne Certificat de la liste dit de la place, sur ce que
	 * `DateCertificateLib::fillMailed()` a posé, dans cet ordre :
	 * - `sent`, son certificat est parti ;
	 * - `pageMissing`, sa page manque au PDF déposé (`isClosingPageMissing()`) ;
	 * - `awaited`, le prochain envoi lui porte quelque chose (`isClosingAwaited()`, la règle de la fiche
	 *   et du panneau), même après un replay seul quand un second PDF la nomme ;
	 * - `replay`, elle a reçu le replay seul ;
	 * - `withoutCertificate`, l'envoi l'atteint et n'a rien à lui porter ;
	 * - `withoutEmail`, pointée présente, elle n'a pas d'adresse et l'envoi ne l'atteint pas ;
	 * - NULL, rien ne la concerne (non confirmée, absente).
	 */
	public function getClosingStatus(Date $eDate): ?string {

		$this->expects(['closingMailedAt', 'eDateCertificate']);

		if($this['eDateCertificate']->notEmpty()) {
			return 'sent';
		}

		if($this->isClosingPageMissing($eDate)) {
			return 'pageMissing';
		}

		if($this->isClosingAwaited($eDate)) {
			return 'awaited';
		}

		if($this['closingMailedAt'] !== NULL) {
			return 'replay';
		}

		if($this->isClosingRecipient()) {
			return 'withoutCertificate';
		}

		if($this['status'] === DateEnrollment::CONFIRMED and $this->isAttended()) {
			return 'withoutEmail';
		}

		return NULL;

	}

	/**
	 * Le mail de clôture se renvoie à la main, depuis la roue de la place, une fois parti : rien ne
	 * repart tout seul. Il repart avec la page que la place a reçue (`eDateCertificate`) ou le replay de
	 * la date, et ne se renvoie pas vide.
	 */
	public function acceptResendClosing(): bool {

		$this->expects(['closingMailedAt', 'date', 'eDateCertificate']);

		return (
			$this['closingMailedAt'] !== NULL and
			$this['date']->acceptClosing() and
			(
				$this['eDateCertificate']->notEmpty() or
				$this['date']['replayUrl'] !== NULL
			) and
			$this->isClosingRecipient()
		);

	}

	public function isAttended(): bool {

		$this->expects(['attendedAt']);

		return ($this['attendedAt'] !== NULL);

	}

	/**
	 * Les heures de la personne présente : celles que l'équipe a corrigées, sinon la durée de la date,
	 * qui suit donc une durée changée après le pointage.
	 */
	public function getAttendedMinutes(): int {

		$this->expects(['attendedMinutes', 'date']);

		return $this['attendedMinutes'] ?? $this['date']->getMinutes();

	}

	/**
	 * Une ligne neuve n'a pas encore d'état (`status` à `NULL`), elle n'est donc pas ouverte.
	 */
	public function isOpen(): bool {

		$this->expects(['status']);

		return in_array($this['status'], [DateEnrollment::REQUESTED, DateEnrollment::CONFIRMED, DateEnrollment::WAITING], TRUE);

	}

	/**
	 * Une demande tant qu'aucune place n'a été donnée, une inscription ensuite : c'est le mot que la
	 * personne lit à l'écran et dans les e-mails. L'annulation ne garde pas l'état d'avant, mais elle
	 * ne remet pas `confirmedAt` à `NULL`, qui dit donc aussi ce qu'était une ligne annulée. La
	 * réouverture le repose selon le nouvel état.
	 */
	public function isRequest(): bool {

		$this->expects(['confirmedAt']);

		return $this['confirmedAt'] === NULL;

	}

	/**
	 * Le compte d'abord, la saisie de la page publique sinon : une ligne rattachée garde sa saisie,
	 * mais c'est le compte que la personne tient à jour. Échappé, comme `User::getName()`.
	 */
	public function getName(): string {

		$this->expects(['user', 'firstName', 'lastName']);

		if($this['user']->notEmpty()) {
			return $this['user']->getName();
		}

		return encode($this['firstName']).' '.encode($this['lastName']);

	}

	/**
	 * Le prénom et le nom tels quels, non échappés, pour l'export : ils suivent `getName()`. Un compte
	 * peut n'avoir pas de prénom, une saisie de la page publique en a toujours un.
	 */
	public function getFirstName(): ?string {

		$this->expects(['user', 'firstName']);

		return $this['user']->notEmpty() ? $this['user']['firstName'] : $this['firstName'];

	}

	public function getLastName(): string {

		$this->expects(['user', 'lastName']);

		return $this['user']->notEmpty() ? $this['user']['lastName'] : $this['lastName'];

	}

	/**
	 * `NULL` quand le compte est fermé : `DropLib::closeNow()` vide son adresse, et la saisie de la
	 * ligne ne se relit pas à sa place, la personne ayant retiré son adresse en fermant son compte.
	 * Même forme que `Review::getAuthorEmail()`.
	 */
	public function getEmail(): ?string {

		$this->expects(['user', 'email']);

		if($this['user']->notEmpty()) {
			return $this['user']['email'];
		}

		return $this['email'];

	}

	/**
	 * Une ligne venue de la page publique : elle se relit et s'annule par son jeton, depuis l'e-mail,
	 * y compris quand elle a un compte (connecté hors du réseau, ou rattachée depuis).
	 */
	public function isPublic(): bool {

		$this->expects(['token']);

		return ($this['token'] !== NULL);

	}

	/**
	 * Quinze octets rendent trente caractères, la longueur exacte que la colonne fixe (précédent
	 * `quotation\Invitation::getNewToken()`).
	 */
	public function getNewToken(): string {
		return bin2hex(random_bytes(15));
	}

	public static function properties(\PropertyList $l): void {

		// Vide, une ligne de date payante n'aurait plus de prix à payer ni à afficher : on pose 0
		// pour une place offerte.
		$l->property('price')
			->addAfterCheck('empty', fn(?float $price): bool => ($price !== NULL));

		// Des heures saisies, comme la durée de la date (`Date::castHours()`), et jamais plus que
		// cette durée : une personne ne reste pas plus longtemps que la formation.
		$l->property('attendedMinutes')
			->addBeforeCast('hours', fn(mixed &$value): bool => Date::castHours($value))
			->addAfterCheck('tooHigh', fn(?int $minutes): bool => (
				$minutes === NULL or
				$minutes <= $this['date']->getMinutes()
			));

		// Les colonnes d'identité sont nullables pour les lignes de membre, qui n'en portent aucune ;
		// sur la page publique, elles sont exigées. `structureName` reste facultative (à titre
		// personnel), et le schéma juge sa longueur.
		$l->property('email')
			->required()
			->addAfterCast('lowercase', function(?string &$email): bool {

				if($email !== NULL) {
					$email = mb_strtolower($email);
				}

				return TRUE;

			});

		$l->property('firstName')->required();
		$l->property('lastName')->required();

		// Repris de `Enrollment::properties()` : « Aucune, à titre personnel » poste une chaîne vide,
		// rien de coché ne poste rien, et le cast ferait des deux le même élément vide.
		$l->property('structure')
			->addBeforeCast('chosen', fn(mixed $structure): bool => $structure !== NULL)
			->addAfterCheck('owned', function(\structure\Structure $eStructure): bool {

				if($eStructure->empty()) {
					return TRUE;
				}

				return EnrollmentLib::getStructures()->offsetExists($eStructure['id']);

			})
			// Les critères d'une formation de `Course::hasChecks()` se relisent à l'envoi dans la
			// comptabilité de la seule structure choisie : le formulaire a pu s'ouvrir avant qu'elle ne
			// change. Les critères se lisent sur une structure : une inscription à titre personnel est refusée.
			->addAfterCheck('eligible', function(\structure\Structure $eStructure): bool {

				$eCourse = $this['date']['course'];

				if($eCourse->hasChecks() === FALSE) {
					return TRUE;
				}

				if($eStructure->empty()) {
					return FALSE;
				}

				$cStructure = EnrollmentLib::getStructures()->find(fn(\structure\Structure $eStructureOwned) => $eStructureOwned['id'] === $eStructure['id']);

				return DateEnrollmentLib::getStructureRefusals($eCourse, $cStructure) === [];

			})
			// Lu avant le verrou pour que le refus se pose sous le champ, et relu sous le verrou de la
			// date par `create()` et `createPublic()`.
			->addAfterCheck('enrolled', fn(\structure\Structure $eStructure): bool => DateEnrollmentLib::isStructureEnrolled($eStructure, $this['user'], $this['date']) === FALSE);

		// Les engagements du formulaire postent `commitment[]` : `presence` toujours, `conditions` quand
		// le réseau en a écrit. `cancel` se coche dans le même bloc, mais dépend du statut VIVEA et se
		// juge avec lui (étape `cancel` de `vivea`). Les refus tournent avant le cast, où la valeur est
		// encore le tableau posté ; le cast fait ensuite de la valeur l'heure de l'engagement, que
		// le schéma juge comme un `datetime`. Rien de coché ne poste rien : `$value` vaut alors
		// `NULL`, et le refus s'applique.
		$l->property('committedAt')
			->replaceArgument(fn() => 'commitment')
			->addBeforeCast('commitment', function(mixed $value): bool {

				$commitments = is_array($value) ? $value : [];

				return in_array('presence', $commitments, TRUE);

			})
			->replaceCast(function(mixed &$value): bool {

				$value = \Clock::datetime();

				return TRUE;

			});

		// La case des conditions est une pseudo-propriété et non une étape de `committedAt` : `build()`
		// arrête la chaîne d'une propriété à son premier refus, et les deux refus des engagements doivent
		// paraître ensemble quand rien n'est coché. Son nom est aussi celui du `data-wrapper` sous
		// lequel le refus se pose. N'étant pas au modèle, elle n'écrit sur l'élément que l'heure de
		// l'acceptation, remise à NULL à la réouverture d'une ligne quand le réseau n'a plus de conditions.
		$l->property('conditions')
			->replaceArgument(fn() => 'commitment')
			->addBeforeCast('accepted', function(mixed $value): bool {

				$this['conditionsAcceptedAt'] = NULL;

				if($this->hasConditions() === FALSE) {
					return TRUE;
				}

				$commitments = is_array($value) ? $value : [];

				if(in_array('conditions', $commitments, TRUE) === FALSE) {
					return FALSE;
				}

				$this['conditionsAcceptedAt'] = \Clock::datetime();

				return TRUE;

			});

		// Seule une personne finançable s'engage à annuler au plus tôt (décidé le 2026-11-05). La case
		// poste `commitment[]` comme les autres engagements, et ne se demande qu'avec eux, à
		// l'inscription : l'équipe qui pose le statut ne construit pas `committedAt`. Le refus se
		// pose sur le bloc des engagements, qui porte la case, et non sur le statut.
		// « Je ne sais pas » compte comme finançable (décidé le 2026-12-14) : la place, le prix, les
		// questions qui suivent et la case d'annulation sont ceux d'une personne finançable, et l'équipe
		// du réseau bascule ensuite le statut s'il le faut. Une autre réponse ne touche pas à
		// `viveaUnsure` : un déplacement garde le doute, le suivi VIVEA de l'équipe le lève
		// (`DateEnrollmentLib::updateVivea()`).
		$l->property('vivea')
			->required()
			->addBeforeCast('unsure', function(mixed &$vivea, \PropertyList $l): bool {

				if($vivea === DateEnrollment::VIVEA_UNSURE) {
					$vivea = DateEnrollment::FARMER;
					$this['viveaUnsure'] = TRUE;
					$l->addBuilt('viveaUnsure');
				}

				return TRUE;

			})
			->addAfterCheck('cancel', function(?string $vivea, \PropertyList $l): bool {

				if(
					$vivea !== DateEnrollment::FARMER or
					$l->hasProperty('committedAt') === FALSE
				) {
					return TRUE;
				}

				$commitments = is_array($l->input['commitment'] ?? NULL) ? $l->input['commitment'] : [];

				if(in_array('cancel', $commitments, TRUE)) {
					return TRUE;
				}

				throw new \FailException('learning\DateEnrollment::vivea.cancel', wrapper: 'cancel');

			});

		$l->property('viveaAlready')->required(fn() => $this['vivea'] === DateEnrollment::FARMER);

		$l->property('viveaChanged')->required(fn() => (
			$this['vivea'] === DateEnrollment::FARMER and
			$this['viveaAlready'] === TRUE
		));

		// Construit après le statut VIVEA, que la règle lit (`getPersonalAsked()`). « Aucun de ces
		// statuts » et « Non précisé » postent une chaîne vide, que le cast rend à NULL : seule la
		// valeur brute distingue la réponse « aucun » d'un statut que la personne n'a pas choisi. Une
		// personne finançable en donne un, sans choix vide. L'équipe qui complète une inscription n'a
		// rien à exiger ici : elle ne vide pas un statut rempli (`DateEnrollmentLib::updatePersonal()`).
		$l->property('trainee')
			->addBeforeCast('chosen', function(mixed $trainee, \PropertyList $l): bool {

				if(
					$l->for === DateEnrollment::BUILD_PERSONAL or
					($this->getPersonalAsked()['trainee'] ?? FALSE) === FALSE
				) {
					return TRUE;
				}

				return (
					$trainee !== NULL and
					($trainee !== '' or $this->isViveaFarmer() === FALSE)
				);

			});

		// Le niveau de départ, comme les réponses aux questions : construit sur les objectifs que le
		// serveur a posés sur l'élément (`cObjective`), jamais sur les clés postées. Chaque refus est
		// celui d'un objectif, sous `rating[<objectif>]`, et l'étape elle-même ne refuse rien.
		$l->property('levels')
			->addBeforeCast('built', function(mixed $value, \PropertyList $l): bool {

				$this['cObjectiveAnswer'] = ObjectiveAnswerLib::buildBefore($this['cObjective'], $l->input);

				return TRUE;

			});

		self::propertiesPersonal($l);

	}

	/**
	 * Les champs personnels d'une inscription, les mêmes sur une date (`DateEnrollment`) et sur une
	 * formation en ligne (`Enrollment::properties()` les reprend). Chaque champ n'est exigé que là où
	 * l'inscription le demande (`getPersonalAsked()`, décidé le 2026-12-10) : ailleurs il reste
	 * facultatif, ou n'est pas demandé et s'écrit NULL même posté
	 * (`DateEnrollmentLib::preparePersonalAsked()`). Le complément d'adresse seul est facultatif.
	 * L'adresse se juge en bloc par la pseudo-propriété `deliveryAddress`, construite après ses quatre
	 * champs : un seul refus pour l'adresse entière, sous le `data-wrapper` du groupe que
	 * `FormUi::addressGroup()` pose. Exigée, elle se donne entière ; facultative, entière ou pas du
	 * tout, puisqu'une ville vaut une adresse (`getAddressLines()`). La date de naissance suit la règle
	 * du compte (`\user\User::checkBirthDate()`), qui reçoit la même date.
	 *
	 * L'équipe qui complète une inscription (`BUILD_PERSONAL`) ne se voit rien exiger : elle peut
	 * l'enregistrer incomplète, et ce qu'elle ne peut pas vider se juge sur la ligne relue sous verrou.
	 */
	public static function propertiesPersonal(\PropertyList $l): void {

		$required = fn(string $property): \Closure => fn(\PropertyList $l): bool => (
			$l->for !== DateEnrollment::BUILD_PERSONAL and
			($this->getPersonalAsked()[$property] ?? FALSE)
		);

		$l->property('phone')->required($required('phone'));

		$l->property('birthDate')
			->required($required('birthDate'))
			->addAfterCheck('past', fn(?string $birthDate): bool => \user\User::checkBirthDate($birthDate));

		$l->property('sex')->required($required('sex'));

		$l->property('deliveryAddress')
			->addAfterCheck('empty', function(mixed $value, \PropertyList $l): bool {

				if(($l->for !== DateEnrollment::BUILD_PERSONAL and ($this->getPersonalAsked()['deliveryAddress'] ?? FALSE)) === FALSE) {
					return TRUE;
				}

				return $this['deliveryCity'] !== NULL;

			})
			->addAfterCheck('incomplete', fn(): bool => (
				(
					$this['deliveryStreet1'] === NULL and
					$this['deliveryStreet2'] === NULL and
					$this['deliveryPostcode'] === NULL and
					$this['deliveryCity'] === NULL
				) or
				(
					$this['deliveryStreet1'] !== NULL and
					$this['deliveryPostcode'] !== NULL and
					$this['deliveryCity'] !== NULL
				)
			));

		// Les réponses se construisent sur les questions que le serveur a posées sur l'élément, jamais
		// sur les clés postées : un index forgé ne désigne aucune question. Chaque refus est celui d'une
		// réponse, sous `value[<question>]`, et l'étape elle-même ne refuse rien.
		$l->property('answers')
			->addBeforeCast('built', function(mixed $value, \PropertyList $l): bool {

				$this['cEnrollmentAnswer'] = EnrollmentAnswerLib::buildByQuestions($this['cEnrollmentQuestion'], $l->input);

				return TRUE;

			});

	}

	/**
	 * Le statut VIVEA se demande quand VIVEA finance la date, ou à défaut sa formation : un réseau
	 * n'a pas d'autre réglage qui le dise.
	 */
	public function hasViveaQuestion(): bool {

		$this->expects(['date']);

		return $this['date']->hasViveaFunding();

	}

	/**
	 * Ce que l'inscription demande à la personne (décidé le 2026-12-10), la seule règle que lisent le
	 * formulaire, le `build()` et l'écriture : une propriété présente se demande, et sa valeur dit si
	 * elle est exigée. Absente, elle ne se demande pas et s'écrit NULL, même postée
	 * (`DateEnrollmentLib::preparePersonalAsked()`).
	 *
	 * - Financée par VIVEA (`isViveaFarmer()`) : tout est exigé, ce que VIVEA demande.
	 * - Sinon le téléphone est facultatif, la naissance et le sexe ne se demandent pas.
	 * - Une place qui se paie (`isPriced()`) exige le statut professionnel, « Aucun de ces statuts »
	 *   compris, et l'adresse d'un chef d'exploitation ou d'un cotisant solidaire, que sa facture porte
	 *   (code de commerce, L441-9, pour un achat professionnel). L'adresse d'un autre statut ne se
	 *   demande pas.
	 * - L'équipe qui ajoute une personne (`byCommunity`) n'a pas toujours son adresse sous la main :
	 *   statut et adresse y sont facultatifs, et la fiche dit ensuite ce qui manque
	 *   (`getPersonalMissing()`).
	 *
	 * Le statut VIVEA et le statut professionnel sont construits avant les champs qu'ils commandent
	 * (`DateEnrollmentLib::getPropertiesCreate()`).
	 *
	 * @return array<string, bool>
	 */
	public function getPersonalAsked(): array {

		$this->expects(['vivea', 'trainee', 'byCommunity', 'date']);

		if($this->isViveaFarmer()) {
			return ['phone' => TRUE, 'trainee' => TRUE, 'birthDate' => TRUE, 'sex' => TRUE, 'deliveryAddress' => TRUE];
		}

		if($this['byCommunity']) {
			return ['phone' => FALSE, 'trainee' => FALSE, 'deliveryAddress' => FALSE];
		}

		if($this->isPriced() === FALSE) {
			return ['phone' => FALSE, 'trainee' => FALSE];
		}

		return ['phone' => FALSE, 'trainee' => TRUE] + ($this->isProfessional() ? ['deliveryAddress' => TRUE] : []);

	}

	/**
	 * La place se paie, en ligne ou à l'organisme : le prix « Autre public » de la date, celui d'une
	 * personne que VIVEA ne finance pas, dépasse 0. Il se lit sur la date et non sur la ligne, dont le
	 * prix ne se pose qu'à l'écriture et reste vide hors du paiement en ligne
	 * (`DateEnrollmentLib::getPriceForNew()`).
	 */
	public function isPriced(): bool {

		$this->expects(['date']);

		$price = $this['date']->getPrice();

		return (
			$price !== NULL and
			$price > 0.0
		);

	}

	/**
	 * Chef d'exploitation ou cotisant solidaire : le statut d'une personne qui paie sa place pour son
	 * activité, et dont la facture porte donc l'adresse.
	 */
	public function isProfessional(): bool {

		$this->expects(['trainee']);

		return in_array($this['trainee'], [DateEnrollment::FARMER, DateEnrollment::SOLIDARITY], TRUE);

	}

	/**
	 * Ce qui manque à une inscription ouverte, que sa fiche et la liste de sa date signalent, dates
	 * passées comprises. À une personne financée, chacun des cinq champs que VIVEA demande. À une
	 * autre, le téléphone ou l'adresse, jamais le seul statut : vide, il peut vouloir dire « Aucun de
	 * ces statuts », et la base ne distingue pas les deux. Rien sur une inscription que l'équipe ne
	 * complète plus (`acceptUpdatePersonal()`).
	 *
	 * @return string[]
	 */
	public function getPersonalMissing(): array {

		$this->expects(['phone', 'trainee', 'birthDate', 'sex', 'deliveryCity']);

		if($this->acceptUpdatePersonal() === FALSE) {
			return [];
		}

		$values = [
			'phone' => $this['phone'],
			'trainee' => $this['trainee'],
			'birthDate' => $this['birthDate'],
			'sex' => $this['sex'],
			'deliveryAddress' => $this['deliveryCity'],
		];

		if($this->isViveaFarmer() === FALSE) {
			unset($values['trainee'], $values['birthDate'], $values['sex']);
		}

		return array_keys(array_filter($values, fn(?string $value): bool => $value === NULL));

	}

	/**
	 * Il manque l'adresse que la facture d'une personne non financée doit porter : chef
	 * d'exploitation ou cotisant solidaire, sur une place qui se paie, ajouté par l'équipe sans elle.
	 */
	public function isAddressMissingForInvoice(): bool {

		return (
			$this->isViveaFarmer() === FALSE and
			$this->isPriced() and
			$this->isProfessional() and
			in_array('deliveryAddress', $this->getPersonalMissing(), TRUE)
		);

	}

	/**
	 * Les champs que l'équipe complète et corrige, dans l'ordre du panneau. Chez une personne non
	 * financée, la naissance et le sexe n'y sont que remplis, pour les corriger ou les vider : vides,
	 * ils ne se demandent pas.
	 *
	 * @return string[]
	 */
	public function getPropertiesPersonalByCommunity(): array {

		$this->expects(['birthDate', 'sex']);

		$financed = $this->isViveaFarmer();

		return array_merge(
			['phone', 'trainee'],
			($financed or $this['birthDate'] !== NULL) ? ['birthDate'] : [],
			($financed or $this['sex'] !== NULL) ? ['sex'] : [],
			['deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'deliveryAddress']
		);

	}

	/**
	 * Ce que l'équipe ne peut pas vider une fois rempli : les cinq champs d'une personne financée,
	 * l'adresse d'un chef d'exploitation ou d'un cotisant solidaire qui paie, jugée sur le statut
	 * posté. Tout autre champ d'une personne non financée se vide.
	 *
	 * @return string[]
	 */
	public function getPersonalKept(): array {

		if($this->isViveaFarmer()) {
			return ['phone', 'trainee', 'birthDate', 'sex', 'deliveryAddress'];
		}

		if(
			$this->isPriced() and
			$this->isProfessional()
		) {
			return ['deliveryAddress'];
		}

		return [];

	}

	/**
	 * L'empreinte de ce que le panneau « Compléter » montre, qu'il poste et que l'écriture compare à la
	 * ligne relue sous verrou (`DateEnrollmentLib::updatePersonal()`) : les champs du panneau, le statut
	 * VIVEA qui dit lesquels se demandent, la date et la demande, qu'un déplacement ou une réinscription
	 * changent. Un collègue qui a enregistré entre-temps n'est pas effacé par un panneau ouvert avant.
	 */
	public function getPersonalFingerprint(): string {

		$this->expects(['date', 'vivea', 'requestedAt', 'phone', 'trainee', 'birthDate', 'sex', 'deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity']);

		return sha1(json_encode([
			$this['date']['id'],
			$this['vivea'],
			$this['requestedAt'],
			$this['phone'],
			$this['trainee'],
			$this['birthDate'],
			$this['sex'],
			$this['deliveryStreet1'],
			$this['deliveryStreet2'],
			$this['deliveryPostcode'],
			$this['deliveryCity'],
		]));

	}

	/**
	 * L'équipe complète et corrige l'inscription, sans borne de temps : date passée et documents
	 * envoyés compris. Une inscription annulée ou d'une date annulée n'a plus rien à compléter, et un
	 * compte fermé a effacé ces valeurs exprès (`UserObserverLib::dropClose()`).
	 */
	public function acceptUpdatePersonal(): bool {

		$this->expects(['status', 'date']);

		return (
			$this->acceptManage() and
			$this->isOpen() and
			$this['date']['status'] === Date::PLANNED and
			$this->getEmail() !== NULL
		);

	}

	/**
	 * Le lien de la visio qu'un e-mail donne à cette inscription, posé par `VisioLib::fillVisioLink()` :
	 * son lien personnel sur une date qui a une réunion Zoom, NULL tant qu'il n'est pas créé, le lien
	 * de la date ailleurs.
	 */
	public function getVisioLink(): ?string {

		$this->expects(['visioLink']);

		return $this['visioLink'];

	}

	/**
	 * La personne lit le lien de la visio : sa place est confirmée et le lien lui est parti, ou sa
	 * confirmation l'a porté. C'est la seule règle de lecture, sur la fiche comme dans les e-mails.
	 * Une place due ne lit pas le lien avant son paiement, même parti avant que l'équipe ne pose
	 * le prix.
	 */
	public function isLinkMailed(): bool {

		$this->expects(['status', 'linkMailedAt', 'price', 'paidAt']);

		return (
			$this['status'] === DateEnrollment::CONFIRMED and
			$this['linkMailedAt'] !== NULL and
			$this->isDue() === FALSE
		);

	}

	/**
	 * La personne a une place confirmée à une visio à venir et n'a pas reçu le lien : elle lit qu'il
	 * lui sera envoyé.
	 */
	public function isLinkAwaited(): bool {

		$this->expects(['status', 'linkMailedAt', 'date']);

		return (
			$this['status'] === DateEnrollment::CONFIRMED and
			$this['linkMailedAt'] === NULL and
			$this['date']->isLinkOpen()
		);

	}

	/**
	 * L'équipe suit le statut, un blocage ou le plafond tant que la ligne est ouverte sur une date pas
	 * passée que VIVEA finance, y compris pour une personne non finançable, qui peut y revenir. Un
	 * blocage posé se lève dans tous les cas, sans quoi la personne ne recevrait jamais le lien.
	 * Le panneau reste alors entier : changer de motif ou cocher le plafond n'envoie rien et ne sert
	 * qu'à l'équipe qui suit la personne.
	 */
	public function acceptUpdateVivea(): bool {

		$this->expects(['status', 'vivea', 'viveaBlock', 'date']);

		return (
			$this->acceptManage() and
			$this->isOpen() and
			$this['date']['status'] === Date::PLANNED and
			$this['date']->isPast() === FALSE and
			(
				$this['viveaBlock'] !== NULL or
				$this['date']->hasViveaFunding()
			)
		);

	}

	/**
	 * Une ligne ouverte, en attente comprise, posée en finançable.
	 */
	public function isOpenFarmer(): bool {

		return (
			$this->isOpen() and
			$this['vivea'] === DateEnrollment::FARMER
		);

	}

	/**
	 * Le montant du statut choisi par la personne, celui que redisent l'écran qui suit l'envoi et les
	 * e-mails : le prix de l'équipe quand elle en a posé un, le public financé pour une personne
	 * finançable par VIVEA, le prix abonné pour une inscription faite au nom d'une structure dont
	 * l'abonnement a été reconnu (`subscribedAt`), ou l'autre public quand le réseau a vidé ce prix
	 * depuis, l'autre public sinon. Une date que VIVEA ne finance pas ne demande aucun statut : avec
	 * deux montants, rien ne dit lequel vaut pour cette personne, d'où NULL, sauf en paiement en
	 * ligne, qui fait payer l'autre public à tous (`DateEnrollmentLib::getPriceForNew()`).
	 */
	public function getPriceChosen(): ?float {

		$this->expects(['vivea', 'price', 'priceCustom', 'subscribedAt', 'date' => ['offer']]);

		$eDate = $this['date'];

		if($this['priceCustom']) {
			return $this['price'];
		}

		if($this['vivea'] === DateEnrollment::FARMER) {
			return $eDate->getPriceFunded() ?? $eDate->getPrice();
		}

		if($this['subscribedAt'] !== NULL) {
			return $eDate->getPriceSubscribed() ?? $eDate->getPrice();
		}

		if(
			$this['vivea'] === DateEnrollment::PUBLIC or
			$eDate['offer'] === Date::TRAINEE or
			$eDate->getPriceFunded() === NULL
		) {
			return $eDate->getPrice();
		}

		return NULL;

	}

	/**
	 * Ce que la personne réglera directement avec l'organisme, hors de Ouvretaferme : un montant non
	 * nul, sur une date qui ne fait pas payer en ligne, pour une personne que VIVEA ne finance pas.
	 * NULL quand il n'y a rien à dire.
	 */
	public function getPriceOffline(): ?float {

		$this->expects(['vivea', 'date' => ['offer']]);

		if(
			$this['date']['offer'] === Date::TRAINEE or
			$this['vivea'] === DateEnrollment::FARMER
		) {
			return NULL;
		}

		$price = $this->getPriceChosen();

		return ($price !== NULL and $price > 0.0) ? $price : NULL;

	}

	/**
	 * Financée par VIVEA : posée en finançable, sur une date que VIVEA finance encore.
	 */
	public function isViveaFarmer(): bool {

		$this->expects(['vivea', 'date']);

		return (
			$this['vivea'] === DateEnrollment::FARMER and
			$this['date']->hasViveaFunding()
		);

	}

	/**
	 * L'attestation MSA se demande sur un blocage qui l'attend, à une personne qui a encore une
	 * adresse. Le délai retient un double clic ou un second envoi trop proche, pas un droit.
	 */
	public function acceptMailAttestation(): bool {

		$this->expects(['viveaBlock', 'viveaAttestationMailedAt']);

		return (
			$this->acceptUpdateVivea() and
			$this->isViveaFarmer() and
			$this['viveaBlock'] === DateEnrollment::ATTESTATION and
			$this->getEmail() !== NULL and
			(
				$this['viveaAttestationMailedAt'] === NULL or
				$this['viveaAttestationMailedAt'] <= date('Y-m-d H:i:s', \Clock::shift(LearningSetting::VIVEA_ATTESTATION_FROM))
			)
		);

	}

	/**
	 * Les champs que la personne a donnés au réseau en s'inscrivant, lus sur la ligne seule et jamais
	 * sur le compte : un réseau ne lit que ce qui lui a été donné. `NULL` sur une inscription d'avant
	 * ces champs, ou d'un compte fermé depuis (`UserObserverLib::dropClose()`). Non échappés.
	 */
	public function getPhone(): ?string {

		$this->expects(['phone']);

		return $this['phone'];

	}

	public function getBirthDate(): ?string {

		$this->expects(['birthDate']);

		return $this['birthDate'];

	}

	public function getSex(): ?string {

		$this->expects(['sex']);

		return $this['sex'];

	}

	public function getAddress(): ?string {

		return self::getAddressLines($this);

	}

	/**
	 * L'adresse d'une inscription sur plusieurs lignes, comme `\user\User::getDeliveryAddress()`, pour
	 * une date et pour une formation en ligne (`Enrollment::getAddress()`). Une adresse se pose en
	 * bloc (`deliveryAddress`) : une ville vaut une adresse.
	 */
	public static function getAddressLines(DateEnrollment|Enrollment $e): ?string {

		$e->expects(['deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity']);

		if($e['deliveryCity'] === NULL) {
			return NULL;
		}

		$address = $e['deliveryStreet1']."\n";

		if($e['deliveryStreet2'] !== NULL) {
			$address .= $e['deliveryStreet2']."\n";
		}

		$address .= $e['deliveryPostcode'].' '.$e['deliveryCity'];

		return $address;

	}

	/**
	 * Le réseau a-t-il écrit des conditions que la personne doit accepter ? Le groupe est chargé avec
	 * la ligne par `DateEnrollmentLib::getCreateElement()`, aucune requête ici.
	 */
	public function hasConditions(): bool {

		$this->expects(['eStructureCommunity']);

		return $this['eStructureCommunity']->getCommunity('learningConditions') !== NULL;

	}

}
?>
