<?php
namespace learning;

/**
 * Les inscriptions aux dates d'une formation de réseau.
 *
 * Quatre règles, tranchées au plan du lot L10b et que tout geste respecte :
 * - une demande à confirmer tient une place : places prises = à confirmer + confirmées ;
 * - une place libérée reste au réseau tant que la liste d'attente n'est pas vide : il ne reste alors
 *   aucune place, et une nouvelle inscription part en attente derrière celles qui attendent ; sur
 *   les formations d'un réseau qui le choisit (`structure\Community::learningAdvanceWaiting`), elle
 *   va d'office aux personnes en attente, dans l'ordre de leur envoi (`cancel()`, décidé le 2026-11-06) ;
 * - le réglage du réseau (`structure\Community::learningConfirm`) ne vaut que pour les inscriptions
 *   suivantes, rien n'est réécrit quand il change, et jamais pour une place payée, confirmée par son
 *   paiement (`synchronizePaid()`, validé le 2026-11-24) ;
 * - se réinscrire rouvre la ligne annulée, une ligne par personne et par date.
 *
 * La page publique du réseau inscrit aussi sans compte (`createPublic()`) : la ligne porte alors
 * l'identité saisie et un jeton, et se rattache au compte qui se connecte avec la même adresse
 * (`attachByUser()`). Les quatre règles valent pour elle telles quelles.
 *
 * Chaque changement d'état prévient l'autre côté par e-mail (`getMails()`), mis en file par
 * `SendLib`, donc dans la transaction de l'écriture, sauf l'annulation par la personne : le réseau
 * la lit dans ses dernières inscriptions (`getLastByCommunity()`).
 */
class DateEnrollmentLib extends DateEnrollmentCrud {

	/**
	 * Les e-mails qui peuvent porter le lien de la visio (`DateEnrollmentUi::getFacts()`, `withLink`) :
	 * `getMails()` leur pose le lien que la personne reçoit (`VisioLib::fillVisioLink()`).
	 */
	const MAILS_LINKED = ['created', 'confirmed', 'seatGiven', 'paid', 'added', 'moved', 'reminded', 'linkMailed'];

	const OPEN = [DateEnrollment::REQUESTED, DateEnrollment::CONFIRMED, DateEnrollment::WAITING];

	/**
	 * L'e-mail du lien de la visio, que le réseau écrit sous le bouton. Le haut de l'e-mail et
	 * l'annulation restent au code, d'où le rendu que la déclaration fournit (`mail`) : le lien
	 * d'annulation d'une ligne publique ne doit pas dépendre de ce que le réseau écrit.
	 */
	public static function getCustomizeTypes(): array {

		return [
			DateEnrollment::CUSTOMIZE_LINKED => [
				'variables' => ['formation', 'date', 'dudate', 'debut', 'fin', 'connexion', 'visio', 'dossier', 'preparation'],
				'blocks' => [],
				// Le panneau et la suppression la passent telle que la personnalisation la délègue, réduite à son identifiant.
				'accept' => fn(\structure\Structure $eStructure): bool => \structure\StructureLib::getById($eStructure, ['type'])->isCommunity(),
				'example' => fn(\structure\Structure $eStructure, \Element $eShop, int $example): DateEnrollment => self::getLinkedExample($eStructure, $example),
				'ui' => DateEnrollmentUi::class,
				'mail' => fn(\Element $eElement, ?string $subject, string $template): array => new DateEnrollmentUi()->getLinkedPreview($eElement, $subject, $template),
				'label' => fn(): string => DateEnrollmentUi::getCustomizeLabel(DateEnrollment::CUSTOMIZE_LINKED)
			],
			...self::getCustomizeDateTypes()
		];

	}

	/**
	 * Les e-mails qu'un geste de l'équipe fait partir aux inscrits d'une date : le réseau écrit le
	 * titre et un texte qui passe sous le haut de l'e-mail, le code garde le reste.
	 */
	private static function getCustomizeDateTypes(): array {

		$types = [];

		foreach([
			DateEnrollment::CUSTOMIZE_QUIZ_OPENED,
			DateEnrollment::CUSTOMIZE_ATTESTATION,
			DateEnrollment::CUSTOMIZE_DATE_CANCELED,
			DateEnrollment::CUSTOMIZE_COURSE_DELETED,
			DateEnrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY,
			DateEnrollment::CUSTOMIZE_ADDED,
			DateEnrollment::CUSTOMIZE_MOVED,
			DateEnrollment::CUSTOMIZE_SURVEY,
			DateEnrollment::CUSTOMIZE_CLOSING
		] as $type) {

			$types[$type] = [
				// Le déplacement dit aussi la date que la personne quitte, le mail de clôture le replay.
				'variables' => match($type) {
					DateEnrollment::CUSTOMIZE_MOVED => ['formation', 'reseau', 'date', 'dudate', 'ancienne'],
					DateEnrollment::CUSTOMIZE_CLOSING => ['formation', 'reseau', 'date', 'dudate', 'replay'],
					default => ['formation', 'reseau', 'date', 'dudate']
				},
				'blocks' => [],
				'accept' => fn(\structure\Structure $eStructure): bool => \structure\StructureLib::getById($eStructure, ['type'])->isCommunity(),
				'example' => fn(\structure\Structure $eStructure, \Element $eShop, int $example): DateEnrollment => self::getCustomizeExample($type, $eStructure, $example),
				'ui' => DateEnrollmentUi::class,
				'mail' => fn(\Element $eElement, ?string $subject, string $template): array => new DateEnrollmentUi()->getCustomizePreview($type, $eElement, $subject, $template),
				'label' => fn(): string => DateEnrollmentUi::getCustomizeLabel($type)
			];

		}

		return $types;

	}

	/**
	 * La personne d'exemple des e-mails d'une date : une ligne de la page publique fabriquée, jamais
	 * écrite, à une adresse où rien n'est délivré, sur la date d'où l'on vient (`$dateId`) ou l'une
	 * de celles du réseau (`getExample()`). Une ligne sans compte, parce que l'e-mail de test et
	 * l'aperçu ne doivent nommer personne de réel.
	 */
	public static function getCustomizeExample(string $type, \structure\Structure $eStructure, int $dateId = 0): DateEnrollment {

		$e = self::getExample($eStructure, $dateId, withLink: FALSE);

		// Une formation ne se supprime plus dès qu'une place y est confirmée (`Course::acceptDelete()`) :
		// son e-mail ne part qu'à des demandes et à des attentes, et l'exemple en est une.
		$request = ($type === DateEnrollment::CUSTOMIZE_COURSE_DELETED);

		$e->merge([
			'status' => $request ? DateEnrollment::REQUESTED : DateEnrollment::CONFIRMED,
			'confirmedAt' => $request ? NULL : \Clock::datetime(),
			'canceledBy' => match($type) {
				DateEnrollment::CUSTOMIZE_DATE_CANCELED, DateEnrollment::CUSTOMIZE_COURSE_DELETED => DateEnrollment::DATE,
				DateEnrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY => DateEnrollment::COMMUNITY,
				DateEnrollment::CUSTOMIZE_QUIZ_OPENED, DateEnrollment::CUSTOMIZE_ATTESTATION, DateEnrollment::CUSTOMIZE_ADDED, DateEnrollment::CUSTOMIZE_MOVED, DateEnrollment::CUSTOMIZE_SURVEY, DateEnrollment::CUSTOMIZE_CLOSING => NULL
			},
			'linkMailedAt' => NULL,
			'token' => 'exemple',
			'email' => 'exemple@example.org',
			'firstName' => NULL,
			'lastName' => '',
			'accountExists' => TRUE,
			'readsCourse' => FALSE,
			'losesLessons' => FALSE,
			'vivea' => NULL,
			'attendedMinutes' => NULL,
			'eCommunity' => \structure\CommunityLib::getByStructure($eStructure)
		]);

		if($type === DateEnrollment::CUSTOMIZE_QUIZ_OPENED) {

			$eLessonQuiz = $e['date']['course']->exists() ? LessonLib::getLastQuiz($e['date']['course']) : new Lesson();

			if($eLessonQuiz->empty()) {
				$eLessonQuiz = new Lesson(['id' => NULL, 'questions' => 10, 'needed' => 7]);
			} else {
				LessonLib::fillQuizCounts($eLessonQuiz);
			}

			$e['date']['eLessonQuiz'] = $eLessonQuiz;

		}

		// Le questionnaire d'exemple n'est pas parti : il ferme `SURVEY_DAYS` jours après aujourd'hui,
		// sur les questions que la formation poserait, ou sur celles du réseau sans formation.
		if($type === DateEnrollment::CUSTOMIZE_SURVEY) {
			$e['date']['surveyMailedAt'] = NULL;
			$e['date']['surveyQuestions'] = $e['date']['course']->exists()
				? EnrollmentQuestionLib::getSurveyByCourse($e['date']['course'])->count()
				: EnrollmentQuestionLib::getByCommunity($eStructure, EnrollmentQuestion::SURVEY)->count();
		}

		// L'aperçu et l'e-mail de test vont à l'équipe et montrent l'e-mail avec le certificat, sans
		// page réelle. Le replay est celui de la date, qui peut ne pas en avoir ; seule la date
		// fabriquée, faute d'aucune date au réseau, en prend un d'exemple.
		if($type === DateEnrollment::CUSTOMIZE_CLOSING) {
			if($e['date']['id'] === NULL) {
				$e['date']['replayUrl'] = 'https://replay.example.org/exemple';
			}
			$e['withCertificate'] = TRUE;
		}

		// La date quittée, une semaine avant celle de l'exemple : l'e-mail de test ne nomme aucune
		// autre date réelle.
		if($type === DateEnrollment::CUSTOMIZE_MOVED) {
			$e['eDateFrom'] = new Date([
				'startAt' => date('Y-m-d H:i:s', strtotime($e['date']['startAt'].' - 7 DAY')),
				'endAt' => date('Y-m-d H:i:s', strtotime($e['date']['endAt'].' - 7 DAY'))
			]);
		}

		return $e;

	}

	protected static function getLinkedExample(\structure\Structure $eStructure, int $dateId = 0): DateEnrollment {
		return self::getExample($eStructure, $dateId, withLink: TRUE);
	}

	/**
	 * L'e-mail d'un panneau de la date sur la personne d'exemple, jamais sur un inscrit, avec le titre
	 * et le texte que le réseau a écrits : l'e-mail de test, et l'aperçu de l'ajout, dont personne
	 * n'est encore saisi.
	 */
	public static function getExampleMail(Date $eDate, string $type): array {

		$eStructure = $eDate['course']['community'];

		[$subject, $template] = CommunityLib::getMailTemplate($eStructure, $type);

		$ui = new DateEnrollmentUi();

		return ($type === DateEnrollment::CUSTOMIZE_LINKED)
			? $ui->getLinkedPreview(self::getLinkedExample($eStructure, $eDate['id']), $subject, $template)
			: $ui->getCustomizePreview($type, self::getCustomizeExample($type, $eStructure, $eDate['id']), $subject, $template);

	}

	public static function getTestMail(Date $eDate, string $type): array {

		[$title, $text, $html] = self::getExampleMail($eDate, $type);

		return ['[test] '.$title, $text, $html];

	}

	public static function sendTest(Date $eDate, string $type, string $email): void {

		\main\MailLib::getInstance()
			->setTo($email)
			->setContent(...self::getTestMail($eDate, $type))
			->send();

	}

	/**
	 * L'e-mail que le panneau d'un geste montre : celui de la première de ces lignes qui le recevra,
	 * rendu comme à l'envoi (`getMails()`), ou rien quand le geste n'écrit à personne. Chaque ligne
	 * porte déjà ce que le geste lui pose avant l'envoi. Le jeton d'une place tient lieu de connexion
	 * à sa page publique (avis signé, annulation, attestation) : l'aperçu en pose un d'exemple, et
	 * l'équipe ne lit jamais celui de la personne.
	 */
	public static function getPreviewMail(\Collection $cDateEnrollment, string $event): array {

		foreach($cDateEnrollment as $eDateEnrollment) {

			$eDateEnrollmentPreview = clone $eDateEnrollment;
			$eDateEnrollmentPreview['token'] = 'exemple';

			$mails = self::getMails($eDateEnrollmentPreview, $event, preview: TRUE);

			if($mails !== []) {
				return $mails[0]['content'];
			}

		}

		return [];

	}

	/**
	 * Les lignes que l'annulation de la date annule (`cancelByDate()`), dans l'état où l'e-mail les lit.
	 */
	public static function getCancelPreviewMail(Date $eDate): array {

		$cDateEnrollment = self::getOpenByDate($eDate);

		foreach($cDateEnrollment as $eDateEnrollment) {
			$eDateEnrollment['date'] = $eDate;
			$eDateEnrollment['canceledBy'] = DateEnrollment::DATE;
		}

		return self::getPreviewMail($cDateEnrollment, 'canceled');

	}

	/**
	 * Les personnes confirmées, comme `sendQuizOpened()`.
	 */
	public static function getQuizPreviewMail(Date $eDate): array {

		LessonLib::fillQuizCounts($eDate['eLessonQuiz']);

		$cDateEnrollment = DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereDate($eDate)
			->whereStatus(DateEnrollment::CONFIRMED)
			->getCollection();

		foreach($cDateEnrollment as $eDateEnrollment) {
			$eDateEnrollment['date'] = $eDate;
		}

		return self::getPreviewMail($cDateEnrollment, 'quizOpened');

	}

	/**
	 * Les personnes qui attendent le lien (`getLinkRecipients()`), comme s'il venait de partir.
	 */
	public static function getLinkPreviewMail(Date $eDate): array {

		$cDateEnrollment = self::getLinkRecipients(new \Collection([$eDate]));

		foreach($cDateEnrollment as $eDateEnrollment) {
			$eDateEnrollment['linkMailedAt'] = \Clock::datetime();
		}

		return self::getPreviewMail($cDateEnrollment, 'linkMailed');

	}

	/**
	 * Les personnes pointées qui attendent leur attestation, comme `sendAttestations()`.
	 */
	public static function getAttestationPreviewMail(Date $eDate): array {

		$cDateEnrollment = self::getByDate($eDate);

		self::fillLessons($cDateEnrollment);

		return self::getPreviewMail($cDateEnrollment->find(fn(DateEnrollment $eDateEnrollment) => $eDateEnrollment->isAttestationAwaited()), 'attestationMailed');

	}

	/**
	 * Ce que le panneau d'annulation d'une place par l'équipe dit : la perte des leçons
	 * (`losesLessons`), et la place donnée à une personne en attente (`advancesWaiting`), sous les
	 * conditions où `cancel()` appelle `advanceWaiting()`, et seulement si quelqu'un attend. Après la
	 * clôture des inscriptions, la place que quelqu'un attend reste libre (`seatStaysFree`).
	 */
	public static function fillCancelByCommunity(DateEnrollment $e): void {

		$e->expects(['status', 'date' => ['course' => ['type', 'community']]]);

		$eDate = $e['date'];

		self::fillLosesLessons($eDate['course'], new \Collection([$e]));

		$waitedFor = self::isWaitedFor($e);
		$ended = ($waitedFor and self::isEnrollmentEnded($eDate));

		$e['advancesWaiting'] = ($waitedFor and $ended === FALSE);
		$e['seatStaysFree'] = $ended;

	}

	/**
	 * La ligne que l'équipe annule (`cancel()`), dans l'état où l'e-mail la lit.
	 */
	public static function getCancelByCommunityPreviewMail(DateEnrollment $e): array {

		$eDateEnrollment = clone $e;
		$eDateEnrollment['canceledBy'] = DateEnrollment::COMMUNITY;

		return self::getPreviewMail(new \Collection([$eDateEnrollment]), 'canceled');

	}

	/**
	 * Une inscription fabriquée, jamais écrite et sans inscrit réel, sur une date du réseau qui n'est
	 * pas annulée, et porte un lien pour l'e-mail du lien (`$withLink`) : celle d'où l'on vient
	 * (`$dateId`), à défaut la prochaine, à défaut la dernière, ou une date d'exemple tant qu'il n'en
	 * a aucune.
	 */
	private static function getExample(\structure\Structure $eStructure, int $dateId, bool $withLink): DateEnrollment {

		$eStructure = \structure\StructureLib::getById($eStructure, ['id', 'name', 'legalEmail']);

		$mDate = fn(): DateModel => Date::model()
			->select(Date::getSelection())
			->whereCourse('IN', Course::model()->select('id')->whereCommunity($eStructure)->getSql())
			->whereLink('!=', NULL, if: $withLink)
			->whereStatus(Date::PLANNED);

		$eDate = ($dateId > 0) ? $mDate()->whereId($dateId)->get() : new Date();

		if($eDate->empty()) {

			$eDate = $mDate()
				->whereStartAt('>=', \Clock::datetime())
				->sort(['startAt' => SORT_ASC, 'id' => SORT_ASC])
				->get();

		}

		if($eDate->empty()) {

			$eDate = $mDate()
				->sort(['startAt' => SORT_DESC, 'id' => SORT_DESC])
				->get();

		}

		if($eDate->empty()) {

			$startAt = date('Y-m-d', strtotime(\Clock::date().' + 7 DAY')).' 14:00:00';
			$endAt = date('Y-m-d', strtotime(\Clock::date().' + 7 DAY')).' 17:00:00';

			$eDate = new Date([
				'id' => NULL,
				'course' => new Course([
					'id' => NULL,
					'community' => $eStructure,
					'name' => NULL,
					'preparation' => NULL,
					'funding' => NULL,
					'courseOnline' => new Course()
				]),
				'status' => Date::PLANNED,
				'link' => 'https://visio.example.org/exemple',
				'sharedFolderUrl' => 'https://partage.example.org/exemple',
				'startAt' => $startAt,
				'endAt' => $endAt,
				'minutes' => 180,
				'waitingList' => FALSE,
				'priceCustom' => FALSE,
				'funding' => NULL,
				'cDateSequence' => new \Collection([
					new DateSequence(['id' => NULL, 'startAt' => $startAt, 'endAt' => $endAt, 'mode' => DateSequence::REMOTE, 'place' => NULL])
				])
			]);

			$eSupervisorContact = new Supervisor();

		} else {
			$eSupervisorContact = SupervisorLib::getContactByCourse($eDate['course']);
		}

		// Le lien de la date, jamais un lien personnel : l'aperçu et l'e-mail de test vont à l'équipe.
		return new DateEnrollment([
			'date' => $eDate,
			'visioLink' => $eDate['link'],
			'status' => DateEnrollment::CONFIRMED,
			'linkMailedAt' => \Clock::datetime(),
			'price' => NULL,
			'priceCustom' => FALSE,
			'paidAt' => NULL,
			'subscribedAt' => NULL,
			'token' => NULL,
			'user' => new \user\User(),
			'firstName' => NULL,
			'structure' => new \structure\Structure(),
			'structureName' => NULL,
			'eStructureCommunity' => $eStructure,
			'eSupervisorContact' => $eSupervisorContact
		]);

	}

	/**
	 * Les lignes ouvertes sans compte qu'une même adresse peut tenir sur les dates à venir d'un
	 * réseau. Au-dessus des 4 dates à venir du plus grand réseau et des 2 lignes ouvertes par personne
	 * et par réseau mesurées en base le 2026-09-27 ; chaque inscription envoie un accusé de réception
	 * à l'adresse saisie, la borne dit donc aussi combien d'e-mails une boîte qui n'a rien demandé
	 * peut recevoir. Une ligne avec compte n'y est pas soumise.
	 */
	const PUBLIC_OPEN_MAX = 5;

	/**
	 * Les envois de la page publique par poste et par heure. Une adresse neuve à chaque envoi
	 * échappe à `PUBLIC_OPEN_MAX`, et remplirait les places (une demande à confirmer en tient une)
	 * en faisant partir un e-mail par envoi ; 20 laisse un réseau inscrire depuis son bureau un groupe
	 * de 12, le plus grand nombre de places mesuré sur une date. Compté par `user\ThrottleLib`, qui
	 * ne compte rien sans Redis.
	 */
	const PUBLIC_POST_MAX = 20;
	const PUBLIC_POST_WINDOW = 3600;

	/**
	 * Les e-mails qu'une équipe fait partir par jour en ajoutant des personnes ou en renvoyant un lien
	 * de paiement : n'importe quelle adresse peut être saisie, et l'e-mail part sous celle du site. Au
	 * moins dix fois les 10 inscriptions reçues en un jour par un réseau, le plus mesuré en base le
	 * 2026-11-04. Compté par `user\ThrottleLib`, qui ne compte rien sans Redis.
	 */
	const COMMUNITY_MAIL_MAX = 100;
	const COMMUNITY_MAIL_WINDOW = 86400;

	/**
	 * Le lien de paiement d'une place ne repart pas avant ce délai, pour qu'un double clic ou une
	 * roue rouverte n'envoie pas deux fois le même e-mail à la personne.
	 */
	const PAYMENT_MAIL_WINDOW = 3600;

	/**
	 * Les lignes que le tableau de bord d'un réseau montre sous « Dernières inscriptions ». Il
	 * annonce ce qui vient d'arriver et mène à la liste de la date, qui les porte toutes.
	 */
	const LAST_MAX = 5;

	/**
	 * Les lignes de l'onglet « Dernières inscriptions » des formations d'un réseau, qui remonte plus
	 * loin que le tableau de bord sans devenir la liste de toutes les inscriptions.
	 */
	const LAST_TAB = 30;

	/**
	 * `public` : la page publique sans compte, qui demande l'identité et la ferme en texte libre ;
	 * `publicOnline` : la même page pour un compte connecté, dont l'identité est celle du compte et
	 * qui s'inscrit au nom d'une de ses structures, comme sur le panneau du membre. Sinon ce panneau,
	 * sur la fiche.
	 *
	 * Toujours les champs personnels, les réponses aux questions du réseau et le niveau de départ,
	 * et le statut VIVEA seulement quand VIVEA finance la date : ailleurs il reste `NULL`, et une
	 * valeur postée à la main ne s'écrit pas. Le statut VIVEA puis le statut professionnel passent
	 * avant les champs personnels, dont ils disent ce qui se demande (`DateEnrollment::getPersonalAsked()`).
	 */
	public static function getPropertiesCreate(?string $origin = NULL): \Closure {

		$properties = match($origin) {
			'public' => ['firstName', 'lastName', 'email', 'structureName', 'committedAt', 'conditions'],
			'publicOnline' => ['structure', 'committedAt', 'conditions'],
			NULL => ['structure', 'committedAt', 'conditions'],
		};

		return fn(DateEnrollment $e) => array_merge(
			$properties,
			$e->hasViveaQuestion() ? ['vivea', 'viveaAlready', 'viveaChanged'] : [],
			['trainee'],
			DateEnrollmentLib::getPropertiesPersonal(),
			['deliveryAddress', 'answers', 'levels']
		);

	}

	/**
	 * Les colonnes personnelles d'une inscription, celles que la ligne copie du formulaire et que le
	 * compte reçoit : les mêmes sur une formation en ligne (`EnrollmentLib::getPropertiesCreate()`).
	 */
	public static function getPropertiesPersonal(): array {
		return ['phone', 'birthDate', 'sex', 'deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity'];
	}

	/**
	 * Un champ personnel que l'inscription ne demande pas (`getPersonalAsked()`) s'écrit NULL, même
	 * posté, après le `build()` et avant l'écriture : sur la ligne, et donc sur le compte, qui ne
	 * reçoit que les valeurs posées (`updateUser()`). Les champs restent pourtant dans la liste
	 * construite : un champ absent de l'envoi y devient NULL, alors qu'absent de la liste, il
	 * garderait la valeur du compte que `preparePersonal()` a posée et la donnerait au réseau.
	 */
	public static function preparePersonalAsked(DateEnrollment|Enrollment $e): void {

		$asked = $e->getPersonalAsked();

		foreach(['phone', 'birthDate', 'sex'] as $property) {

			if(array_key_exists($property, $asked) === FALSE) {
				$e[$property] = NULL;
			}

		}

		if(array_key_exists('deliveryAddress', $asked) === FALSE) {

			foreach(['deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity'] as $property) {
				$e[$property] = NULL;
			}

		}

	}

	/**
	 * L'édition rapide des heures d'une personne pointée (lot L8e), seule écriture de la ligne par
	 * un formulaire après l'inscription.
	 */
	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['attendedMinutes'];
	}

	/**
	 * La ligne de la personne sur la date si elle existe, annulée ou non, sinon une ligne neuve sans
	 * état : c'est ce que lit `DateEnrollment::acceptCreate()`. Elle porte le réseau et son groupe
	 * (`eStructureCommunity`), dont le réglage et les conditions servent au formulaire du panneau
	 * et au refus des cases dans `build()`, et ce qui ferme la formation à la personne (`userRefusal`,
	 * `getUserRefusal()`).
	 */
	public static function getCreateElement(Date $eDate, \user\User $eUser): DateEnrollment {

		$eDateEnrollment = self::getByDateAndUser($eDate, $eUser);

		if($eDateEnrollment->empty()) {
			$eDateEnrollment = new DateEnrollment([
				'date' => $eDate,
				'user' => $eUser,
				'status' => NULL,
				'trainee' => NULL,
			] + array_fill_keys(self::getPropertiesPersonal(), NULL));
		}

		$eStructureCommunity = \structure\StructureLib::getById($eDate['course']['community']);
		// Lu ici plutôt que par `community()`, qui garde le groupe en cache statique pour tout le
		// processus : les conditions changées par le réglage doivent se lire à la demande suivante.
		$eStructureCommunity['community'] = \structure\CommunityLib::getByStructure($eStructureCommunity);

		$eDateEnrollment['eStructureCommunity'] = $eStructureCommunity;
		$eDateEnrollment['userRefusal'] = self::getUserRefusal($eDate['course'], $eUser);
		$eDateEnrollment['byCommunity'] = FALSE;

		self::preparePersonal($eDateEnrollment);
		self::prepareLevels($eDateEnrollment);

		return $eDateEnrollment;

	}

	/**
	 * La ligne que lit `DateEnrollment::acceptPublicCreate()` sur la page publique : celle du compte
	 * connecté sur la date s'il y en a un, sinon une ligne neuve sans état. Sans compte, l'adresse
	 * n'est connue qu'au `build()` : la ligne de la même adresse se relit sous le verrou, dans
	 * `createPublic()`. `$eStructureCommunity` est le réseau de l'adresse, que la date doit porter.
	 */
	public static function getPublicCreateElement(Date $eDate, \structure\Structure $eStructureCommunity, \user\User $eUser): DateEnrollment {

		$eDateEnrollment = self::getByDateAndUser($eDate, $eUser);

		if($eDateEnrollment->empty()) {
			$eDateEnrollment = new DateEnrollment([
				'date' => $eDate,
				'user' => $eUser,
				'status' => NULL,
				'token' => NULL,
				'firstName' => NULL,
				'lastName' => NULL,
				'email' => NULL,
				'structure' => new \structure\Structure(),
				'structureName' => NULL,
				'trainee' => NULL,
			] + array_fill_keys(self::getPropertiesPersonal(), NULL));
		}

		$eDateEnrollment['eStructureCommunity'] = $eStructureCommunity;
		$eDateEnrollment['byCommunity'] = FALSE;

		self::preparePersonal($eDateEnrollment);
		self::prepareLevels($eDateEnrollment);

		return $eDateEnrollment;

	}

	/**
	 * Les questions que la date pose (`cEnrollmentQuestion`), et avec un compte, la copie du compte
	 * (`eUserPersonal`) qui préremplit les champs personnels et reçoit ce que la personne écrit. Une
	 * copie relue, jamais le compte connecté : `\user\UserLib::update()` et l'observateur de `selling`
	 * lisent l'adresse entière et le pays, et l'écriture ne doit rien changer à la session.
	 *
	 * Le préremplissage ne reprend que le compte, l'adresse en bloc, et jamais la copie d'une ligne
	 * rouverte : `attachByUser()` rattache une ligne anonyme à quiconque se connecte avec son adresse
	 * e-mail, vérifiée ou non, et sa copie personnelle est celle de la personne qui l'a remplie.
	 */
	public static function preparePersonal(DateEnrollment|Enrollment $e): void {

		$eCourse = ($e instanceof DateEnrollment) ? $e['date']['course'] : $e['course'];

		$e['cEnrollmentQuestion'] = EnrollmentQuestionLib::getByCourse($eCourse);
		$e['cEnrollmentAnswer'] = new \Collection();

		// Une ligne rouverte ne garde pas le statut d'une inscription où VIVEA finançait la date :
		// `build()` le repose quand la question se pose encore. Les deux réponses qui en dépendent de
		// même. Un blocage ou le plafond restent : se réinscrire ne lève pas ce que VIVEA a refusé.
		$e['vivea'] = NULL;
		$e['viveaAlready'] = NULL;
		$e['viveaChanged'] = NULL;

		if($e instanceof DateEnrollment) {
			$e['viveaUnsure'] = FALSE;
		}

		$e['eStructureAddress'] = new \structure\Structure();
		$e['structureAddressFollows'] = FALSE;

		if($e['user']->empty()) {
			$e['eUserPersonal'] = new \user\User();
			return;
		}

		$eUserPersonal = \user\UserLib::getById($e['user']['id']);

		foreach(['phone', 'birthDate', 'sex'] as $property) {
			$e[$property] = $eUserPersonal[$property];
		}

		foreach(['deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity'] as $property) {
			$e[$property] = $eUserPersonal->hasDeliveryAddress() ? $eUserPersonal[$property] : NULL;
		}

		$e['eUserPersonal'] = $eUserPersonal;

	}

	/**
	 * Les objectifs de la formation, dont la grille du niveau de départ demande un niveau
	 * (`cObjective`), vide pour une formation qui n'en a pas listé, et le niveau construit
	 * (`cObjectiveAnswer`), vide tant que `build()` ne l'a pas lu. Le niveau d'une ligne rouverte ne
	 * se préremplit pas, comme ses réponses aux questions. Une date commencée, qui prend encore des
	 * inscriptions jusqu'à sa fin, n'a plus de grille : le niveau de départ se donne avant le début
	 * (`DateEnrollment::acceptLevel()`), à l'inscription comme au rattrapage.
	 */
	public static function prepareLevels(DateEnrollment $e): void {

		$e['date']->expects(['startAt', 'course']);

		$e['cObjective'] = ($e['date']['startAt'] > \Clock::datetime()) ? ObjectiveLib::getByCourse($e['date']['course']) : new \Collection();
		$e['cObjectiveAnswer'] = new \Collection();

	}

	/**
	 * La page de l'inscription : les objectifs de la formation et le niveau de départ déjà donné, que
	 * la grille préremplit (`cObjectiveAnswer`, indexé par objectif).
	 */
	public static function fillLevels(DateEnrollment $e): void {

		self::prepareLevels($e);

		$e['cObjectiveAnswer'] = ObjectiveAnswerLib::getBeforeByDateEnrollment($e);

	}

	/**
	 * La ligne peut encore donner son niveau de départ et n'en a donné aucun.
	 */
	public static function isLevelMissing(DateEnrollment $e): bool {

		self::prepareLevels($e);

		return (
			$e->acceptLevel() and
			ObjectiveAnswerLib::getBeforeByDateEnrollment($e)->empty()
		);

	}

	/**
	 * Ce que l'inscription écrit sur le compte, après la ligne et dans sa transaction : le téléphone,
	 * la date de naissance et le sexe un à un, quand l'inscription les a reçus, puisqu'un champ qu'elle
	 * ne demande pas reste vide (`preparePersonalAsked()`) ; l'adresse en bloc, complément vide compris,
	 * avec le pays du compte. Un compte sans pays ne reçoit pas l'adresse, qui reste sur la ligne :
	 * `\user\UserLib::update()` écrirait un pays vide que le panneau du compte refuse. Le compte d'un
	 * administrateur de la plateforme garde son téléphone, qui reçoit son code de connexion et que le
	 * panneau du compte refuse de changer (`User::phone.administrator`) : le numéro saisi reste sur la
	 * ligne. Les fiches client du compte reçoivent le téléphone et l'adresse par l'observateur de
	 * `selling`, comme depuis le panneau du compte.
	 *
	 * L'adresse de la structure au nom de laquelle la personne s'inscrit, que le formulaire préremplit
	 * sur un compte qui n'en a pas, reste sur la ligne si la personne l'a laissée telle quelle : le
	 * compte la recopierait sur ses fiches client chez toutes les structures
	 * (`selling\UserObserverLib`), pour une adresse que la personne n'a pas saisie. Le serveur la
	 * compare à celle de la structure relue. Le prénom d'un compte qui n'en avait pas, demandé par le
	 * panneau d'une formation en ligne (`Enrollment::isFirstNameMissing()`), s'écrit avec le reste.
	 */
	public static function updateUser(DateEnrollment|Enrollment $e): void {

		$eUserPersonal = $e['eUserPersonal'];

		if($eUserPersonal->empty()) {
			return;
		}

		$properties = [];

		if(
			$e instanceof Enrollment and
			$e->isFirstNameMissing() and
			$eUserPersonal['firstName'] !== NULL
		) {
			$properties[] = 'firstName';
		}

		foreach($eUserPersonal->isSuperAccount() ? ['birthDate', 'sex'] : ['phone', 'birthDate', 'sex'] as $property) {

			if($e[$property] !== NULL) {
				$eUserPersonal[$property] = $e[$property];
				$properties[] = $property;
			}

		}

		if(
			$e['deliveryCity'] !== NULL and
			$eUserPersonal['deliveryCountry']->notEmpty() and
			self::isStructureAddress($e) === FALSE
		) {

			foreach(['deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity'] as $property) {
				$eUserPersonal[$property] = $e[$property];
			}

			$properties = array_merge($properties, ['deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'deliveryCountry']);

		}

		if($properties !== []) {
			\user\UserLib::update($eUserPersonal, $properties);
		}

	}

	/**
	 * L'adresse de l'inscription est celle du siège d'une structure du compte, relue ici, et non celle
	 * que le formulaire a posée : la personne l'a laissée telle que le formulaire la préremplit. Toutes
	 * les structures du compte comptent, et non la seule cochée : une adresse préremplie reste telle
	 * quelle quand « Au nom de » change après coup.
	 */
	private static function isStructureAddress(DateEnrollment|Enrollment $e): bool {

		$cStructure = EnrollmentLib::getStructures();

		return $cStructure->find(fn(\structure\Structure $eStructure) => (
			$eStructure['legalStreet1'] === $e['deliveryStreet1'] and
			$eStructure['legalStreet2'] === $e['deliveryStreet2'] and
			$eStructure['legalPostcode'] === $e['deliveryPostcode'] and
			$eStructure['legalCity'] === $e['deliveryCity']
		))->notEmpty();

	}

	/**
	 * Après la ligne, dans sa transaction : ses réponses et son niveau de départ, qui remplacent ceux
	 * d'une ligne rouverte, puis le compte (`updateUser()`).
	 */
	private static function createPersonal(DateEnrollment $e): void {

		EnrollmentAnswerLib::createByDateEnrollment($e, $e['cEnrollmentAnswer']);
		ObjectiveAnswerLib::createBefore($e, $e['cObjectiveAnswer']);

		self::updateUser($e);

	}

	public static function getByToken(string $token): DateEnrollment {

		if(strlen($token) !== 30 or ctype_xdigit($token) === FALSE) {
			return new DateEnrollment();
		}

		// Une ligne partie payer n'existe pas encore pour la personne : son jeton ne part qu'avec
		// l'accusé de son paiement.
		return DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereToken($token)
			->whereStatus('!=', DateEnrollment::PAYING)
			->get();

	}

	public static function getByDateAndUser(Date $eDate, \user\User $eUser): DateEnrollment {

		if($eUser->empty()) {
			return new DateEnrollment();
		}

		return DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereUser($eUser)
			->whereDate($eDate)
			->get();

	}

	/**
	 * Le statut de stagiaire de la dernière inscription de la personne qui en donne un, proposé
	 * d'office à la suivante : il change rarement d'une date à l'autre. Une inscription sans statut ne
	 * dit rien, « Aucun de ces statuts » ou statut jamais demandé : la question se repose.
	 */
	public static function getLastTrainee(\user\User $eUser): ?string {

		$eDateEnrollment = DateEnrollment::model()
			->select('trainee')
			->whereUser($eUser)
			->whereTrainee('!=', NULL)
			->sort(['requestedAt' => SORT_DESC])
			->get();

		return $eDateEnrollment->empty() ? NULL : $eDateEnrollment['trainee'];

	}

	/**
	 * Ce que l'export d'une date ajoute à ses lignes : les réponses de chacune
	 * (`cEnrollmentAnswer`), et sur la date ses colonnes de questions (`cEnrollmentQuestion`), celles
	 * que la formation pose et celles qui ont reçu une réponse, puis `withVivea`, quand VIVEA finance
	 * la date ou qu'une ligne porte un statut VIVEA d'un financement retiré depuis, et
	 * `withSubscription`, quand la formation a un prix abonné ou qu'une ligne en porte la marque d'un
	 * prix vidé depuis. Puis le niveau de départ, une colonne par objectif (`ObjectiveAnswerLib::fillDate()`).
	 */
	public static function fillExport(Date $eDate, \Collection $cDateEnrollment): void {

		EnrollmentAnswerLib::fillByDateEnrollments($cDateEnrollment);
		ObjectiveAnswerLib::fillDate($eDate, $cDateEnrollment);

		$funding = $eDate->getFunding();

		$eDate['cEnrollmentQuestion'] = EnrollmentQuestionLib::getForExport($eDate['course'], EnrollmentAnswerLib::getQuestionsAnswered($cDateEnrollment));
		$eDate['withVivea'] = (
			($funding !== NULL and $funding->value(Course::VIVEA)) or
			array_filter($cDateEnrollment->getColumn('vivea')) !== []
		);
		$eDate['withSubscription'] = (
			$eDate['course']['priceSubscribed'] !== NULL or
			array_filter($cDateEnrollment->getColumn('subscribedAt')) !== []
		);

	}

	/**
	 * Ce que la liste des inscrits d'une date lit sur toutes ses lignes, annulées comprises, pour que
	 * ses colonnes ne changent pas d'un tableau à l'autre : la naissance et le code postal, qu'une date
	 * que VIVEA finance montre toujours et une autre seulement quand une ligne les porte
	 * (`withBirthDate`, `withPostcode`), et une ligne financée ouverte à qui il manque quelque chose
	 * (`personalMissing`), qui garde la colonne VIVEA après la date.
	 */
	public static function fillPersonalColumns(Date $eDate, \Collection $cDateEnrollment): void {

		$vivea = $eDate->hasViveaFunding();

		$eDate['withBirthDate'] = ($vivea or $cDateEnrollment->find(fn(DateEnrollment $e) => $e->getBirthDate() !== NULL)->notEmpty());
		$eDate['withPostcode'] = ($vivea or $cDateEnrollment->find(fn(DateEnrollment $e) => $e['deliveryPostcode'] !== NULL)->notEmpty());

		$eDate['personalMissing'] = $cDateEnrollment->find(fn(DateEnrollment $e) => $e->isViveaFarmer() and $e->getPersonalMissing() !== [])->notEmpty();

	}

	/**
	 * Toutes les lignes d'une date, pour sa liste et son export, dans l'ordre des demandes.
	 */
	public static function getByDate(Date $eDate): \Collection {

		return DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereDate($eDate)
			->whereStatus('!=', DateEnrollment::PAYING)
			->sort(['requestedAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les personnes confirmées d'une date, pour sa feuille d'émargement, par nom puis par prénom.
	 * Rangées après lecture : le nom d'une ligne est celui du compte, sinon sa saisie de la page
	 * publique (`DateEnrollment::getLastName()`), ce qu'aucune colonne ne porte seule.
	 */
	public static function getConfirmedByDate(Date $eDate): \Collection {

		$collator = \L::getCollator();

		return DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereDate($eDate)
			->whereStatus(DateEnrollment::CONFIRMED)
			->getCollection()
			->sort(fn(DateEnrollment $e1, DateEnrollment $e2) => (
				$collator->compare($e1->getLastName(), $e2->getLastName()) ?:
				$collator->compare($e1->getFirstName() ?? '', $e2->getFirstName() ?? '')
			));

	}

	/**
	 * Les inscriptions confirmées des dates, dans l'ordre où elles ont été créées, avec l'adresse à
	 * laquelle leurs e-mails partent (`DateEnrollment::getEmail()`).
	 */
	public static function getConfirmedByDates(\Collection $cDate): \Collection {

		return DateEnrollment::model()
			->select(['id', 'date', 'email', 'user' => ['email']])
			->whereDate('IN', $cDate)
			->whereStatus(DateEnrollment::CONFIRMED)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les personnes confirmées de chaque date, rangées par nom comme l'émargement, posées sur la date
	 * (`cDateEnrollmentConfirmed`), pour le formateur qui l'anime. La sélection s'arrête au nom et à
	 * la structure : le formateur n'est pas l'équipe du réseau, il ne lit ni les coordonnées, ni le
	 * paiement, ni le financement, ni le jeton qui relit et annule une inscription publique.
	 */
	public static function fillConfirmedByDates(\Collection $cDate): void {

		if($cDate->empty()) {
			return;
		}

		$collator = \L::getCollator();

		$ccDateEnrollment = DateEnrollment::model()
			->select([
				'id', 'date', 'firstName', 'lastName', 'structureName',
				'user' => ['firstName', 'lastName'],
				'structure' => ['name'],
			])
			->whereDate('IN', $cDate)
			->whereStatus(DateEnrollment::CONFIRMED)
			->getCollection(index: ['date', 'id']);

		foreach($cDate as $eDate) {

			$cDateEnrollment = $ccDateEnrollment[$eDate['id']] ?? new \Collection();

			$eDate['cDateEnrollmentConfirmed'] = $cDateEnrollment->sort(fn(DateEnrollment $e1, DateEnrollment $e2) => (
				$collator->compare($e1->getLastName(), $e2->getLastName()) ?:
				$collator->compare($e1->getFirstName() ?? '', $e2->getFirstName() ?? '')
			));

		}

	}

	/**
	 * Les demandes à confirmer sur les dates à venir de chaque formation de réseau d'une liste
	 * (`requested`), en une requête groupée par formation. Les formations en ligne n'ont pas de date
	 * et ne portent pas le compte.
	 *
	 * La jointure sur `Date` rattache la demande à sa formation, la citation garde la règle « à
	 * venir » de `DateLib::applyUpcoming()`. Les deux tables ont un `status` : sans `m1.`, MySQL
	 * refuse la condition comme ambiguë.
	 */
	public static function fillRequested(\Collection $cCourse): void {

		// Sans clone : les compteurs se posent sur les éléments de la liste, pas sur des copies.
		$cCourseDated = $cCourse->find(fn(Course $eCourse) => $eCourse->isDated(), clone: FALSE);

		if($cCourseDated->empty()) {
			return;
		}

		$cDateEnrollmentCount = DateEnrollment::model()
			->select([
				'course' => new \Sql('m2.course', 'int'),
				'requested' => new \Sql('COUNT(*)', 'int')
			])
			->join(Date::model(), 'm1.date = m2.id')
			->where('m1.status', DateEnrollment::REQUESTED)
			->where('m1.date', 'IN', DateLib::applyUpcoming(new DateModel())
				->select('id')
				->whereCourse('IN', $cCourseDated)
				->getSql())
			->group(new \Sql('m2.course'))
			->getCollection(index: 'course');

		foreach($cCourseDated as $eCourse) {
			$eCourse['requested'] = $cDateEnrollmentCount[$eCourse['id']]['requested'] ?? 0;
		}

	}

	/**
	 * Ce que la suppression d'une formation effacerait sur ses dates, passées comprises, en une
	 * requête groupée par formation : `enrollmentsConfirmed`, qui la retient
	 * (`Course::acceptDelete()`), `enrollmentsRequested` et `enrollmentsWaiting`, que la
	 * confirmation de suppression nomme. Une place pointée est confirmée (`acceptAttend()`). Une
	 * formation en ligne n'a pas de date : ses trois comptes valent 0.
	 */
	public static function fillCountByCourse(\Collection $cCourse): void {

		if($cCourse->empty()) {
			return;
		}

		$cDateEnrollmentCount = DateEnrollment::model()
			->select([
				'course' => new \Sql('m2.course', 'int'),
				'confirmed' => new \Sql('SUM(m1.status = \''.DateEnrollment::CONFIRMED.'\')', 'int'),
				'requested' => new \Sql('SUM(m1.status = \''.DateEnrollment::REQUESTED.'\')', 'int'),
				'waiting' => new \Sql('SUM(m1.status = \''.DateEnrollment::WAITING.'\')', 'int')
			])
			->join(Date::model(), 'm1.date = m2.id')
			->where('m2.course', 'IN', $cCourse)
			->where('m1.status', 'IN', [DateEnrollment::CONFIRMED, DateEnrollment::REQUESTED, DateEnrollment::WAITING])
			->group(new \Sql('m2.course'))
			->getCollection(index: 'course');

		foreach($cCourse as $eCourse) {

			$eDateEnrollmentCount = $cDateEnrollmentCount->offsetExists($eCourse['id']) ? $cDateEnrollmentCount[$eCourse['id']] : new DateEnrollment(['confirmed' => 0, 'requested' => 0, 'waiting' => 0]);

			$eCourse['enrollmentsConfirmed'] = $eDateEnrollmentCount['confirmed'];
			$eCourse['enrollmentsRequested'] = $eDateEnrollmentCount['requested'];
			$eCourse['enrollmentsWaiting'] = $eDateEnrollmentCount['waiting'];

		}

	}

	/**
	 * Le réseau a-t-il des demandes à confirmer, présentes ou à venir : oui tant qu'il confirme ses
	 * inscriptions, à une date (`structure\Community::learningConfirm`) ou en ligne, ne serait-ce que
	 * celles qui demandent une prise en charge (`learningOnlineConfirm`), et sinon tant qu'une de ses
	 * formations porte encore une demande. Les réglages ne valent que pour les inscriptions suivantes :
	 * un réseau qui vient de passer sans confirmation garde celles déjà envoyées.
	 *
	 * `$cCourse` est toute la liste du réseau, jamais celle d'un type filtré : la réponse décide d'une
	 * colonne du tableau, qui ne change pas d'un onglet du filtre à l'autre. Lit `requested`, posé par
	 * `fillRequested()` sur les formations datées et par `EnrollmentLib::fillRequests()` sur les
	 * formations en ligne.
	 */
	public static function hasRequested(\structure\Structure $eStructure, \Collection $cCourse): bool {

		if(
			$eStructure->getCommunity('learningConfirm') or
			$eStructure->getCommunity('learningOnlineConfirm') !== \structure\Community::IMMEDIATE
		) {
			return TRUE;
		}

		return $cCourse
			->find(fn(Course $eCourse) => $eCourse['requested'] > 0)
			->notEmpty();

	}

	/**
	 * Les demandes d'inscription qu'un réseau doit encore confirmer, toutes dates à venir de ses
	 * formations confondues : les mêmes que `fillRequested()` compte par formation.
	 */
	public static function countRequestedByCommunity(\structure\Structure $eStructureCommunity): int {

		$mCourse = new CourseModel()
			->select('id')
			->whereCommunity($eStructureCommunity);

		$mDate = DateLib::applyUpcoming(new DateModel())
			->select('id')
			->whereCourse('IN', $mCourse->getSql('t'));

		return DateEnrollment::model()
			->whereStatus(DateEnrollment::REQUESTED)
			->whereDate('IN', $mDate->getSql())
			->count();

	}

	/**
	 * Les dates à venir d'une liste de formations qui portent une demande à confirmer (`requested`)
	 * ou une liste d'attente (`waiting`), en une requête groupée par date, la plus proche d'abord.
	 * Chaque ligne nomme sa date (`dateId`) et sa formation (`courseId`) par leur identifiant : le
	 * nom de la formation est déjà dans `$cCourse`, et le charger ici coûterait une requête de plus.
	 * Les demandes sont celles que `countRequestedByCommunity()` compte, pour la liste d'un réseau.
	 */
	public static function getPendingByCourses(\Collection $cCourse): \Collection {

		if($cCourse->empty()) {
			return new \Collection();
		}

		return DateEnrollment::model()
			->select([
				'dateId' => new \Sql('m1.date', 'int'),
				'courseId' => new \Sql('m2.course', 'int'),
				'requested' => new \Sql('SUM(m1.status = \''.DateEnrollment::REQUESTED.'\')', 'int'),
				'waiting' => new \Sql('SUM(m1.status = \''.DateEnrollment::WAITING.'\')', 'int')
			])
			->join(Date::model(), 'm1.date = m2.id')
			->where('m1.status', 'IN', [DateEnrollment::REQUESTED, DateEnrollment::WAITING])
			->where('m1.date', 'IN', DateLib::applyUpcoming(new DateModel())
				->select('id')
				->whereCourse('IN', $cCourse)
				->getSql())
			->group(new \Sql('m1.date, m2.course, m2.startAt'))
			->sort(new \Sql('m2.startAt ASC, m1.date ASC'))
			->getCollection();

	}

	/**
	 * Les dernières inscriptions reçues par un réseau sur ses dates à venir, et les dernières
	 * annulations, à la place de l'inscription annulée : le réseau ne reçoit pas d'e-mail quand la
	 * personne annule (`getMails()`). Chaque ligne se range à son dernier événement, l'annulation ou
	 * la demande, la plus récente en tête, avec les places prises de sa date (`taken`).
	 *
	 * Une ligne en liste d'attente n'y entre pas : elle ne tient pas de place, et c'est le remplissage
	 * que le tableau de bord rapporte. Sa sortie y entre, comme celle d'une demande, rien ne gardant
	 * sur une ligne annulée qu'elle attendait. Une ligne annulée avec sa date n'y entre pas, sa date
	 * n'étant plus à venir, ni une ligne partie payer, invisible jusqu'à son paiement. Celle que la
	 * purge rend à une annulation d'avant (`purgePaying()`) y retrouve la place de cette annulation.
	 * `$number` borne la liste, celle du tableau de bord par défaut. `$cCourse` la borne aux formations
	 * qu'un encadrant suit, sur son accueil du réseau : elles sont toutes du réseau.
	 *
	 * Formations et dates sont citées et non jointes : les trois tables vivent dans la base commune.
	 */
	public static function getLastByCommunity(\structure\Structure $eStructureCommunity, int $number = self::LAST_MAX, ?\Collection $cCourse = NULL): \Collection {

		if($cCourse !== NULL and $cCourse->empty()) {
			return new \Collection();
		}

		$mCourse = new CourseModel()
			->select('id')
			->whereCommunity($eStructureCommunity)
			->whereId('IN', $cCourse, if: $cCourse !== NULL);

		$mDate = DateLib::applyUpcoming(new DateModel())
			->select('id')
			->whereCourse('IN', $mCourse->getSql('t'));

		$cDateEnrollment = DateEnrollment::model()
			->select([
				'id', 'status', 'requestedAt', 'canceledBy', 'canceledAt',
				'user' => ['firstName', 'lastName'],
				'firstName', 'lastName',
				'structure' => ['name'],
				'structureName',
				'date' => [
					'startAt', 'seats',
					'course' => ['name']
				]
			])
			->whereDate('IN', $mDate->getSql())
			->whereStatus('IN', [DateEnrollment::REQUESTED, DateEnrollment::CONFIRMED, DateEnrollment::CANCELED])
			->sort(new \Sql('IF(m1.status = '.DateEnrollment::model()->format(DateEnrollment::CANCELED).', m1.canceledAt, m1.requestedAt) DESC, m1.id DESC'))
			->getCollection(0, $number);

		self::fillCounts($cDateEnrollment->getColumnCollection('date'));

		return $cDateEnrollment;

	}

	/**
	 * Les lignes par état sur chaque date d'une liste, en une requête groupée, les places qui
	 * restent (`remaining`) et l'écart aux places (`over`), `NULL` l'un et l'autre quand la date ne
	 * limite pas ses places.
	 */
	public static function fillCounts(\Collection $cDate): void {

		if($cDate->empty()) {
			return;
		}

		$cDateEnrollmentCount = DateEnrollment::model()
			->select([
				'date',
				'status',
				'count' => new \Sql('COUNT(*)', 'int'),
				'countVivea' => new \Sql('COUNT(IF(vivea = "'.DateEnrollment::FARMER.'", 1, NULL))', 'int')
			])
			->whereDate('IN', $cDate)
			->group(['date', 'status'])
			->getCollection();

		foreach($cDate as $eDate) {

			$counts = [
				DateEnrollment::REQUESTED => 0,
				DateEnrollment::CONFIRMED => 0,
				DateEnrollment::WAITING => 0,
				DateEnrollment::CANCELED => 0,
			];

			$takenVivea = 0;

			foreach($cDateEnrollmentCount as $eDateEnrollmentCount) {

				if($eDateEnrollmentCount['date']['id'] === $eDate['id']) {

					$counts[$eDateEnrollmentCount['status']] = $eDateEnrollmentCount['count'];

					if(in_array($eDateEnrollmentCount['status'], [DateEnrollment::REQUESTED, DateEnrollment::CONFIRMED], TRUE)) {
						$takenVivea += $eDateEnrollmentCount['countVivea'];
					}

				}

			}

			$eDate['takenVivea'] = $takenVivea;

			self::setCounts($eDate, $counts);

			$eDate['takenPublic'] = $eDate['taken'] - $eDate['takenVivea'];

		}

	}

	/**
	 * Les personnes confirmées pointées présentes sur une date (`attended`), que la ligne de durée
	 * rapporte au nombre de confirmées. Lu par l'index de la date et de l'état.
	 */
	public static function fillAttendedByDate(Date $eDate): void {

		$eDate['attended'] = DateEnrollment::model()
			->whereDate($eDate)
			->whereStatus(DateEnrollment::CONFIRMED)
			->where('attendedAt IS NOT NULL')
			->count();

	}

	/**
	 * Les comptes qui disent où en est la clôture de chaque date d'une liste, en une requête groupée :
	 * les places confirmées (`confirmed`), celles qui sont pointées présentes (`attended`), parmi elles
	 * celles qui ont une adresse, celle du compte quand la place en a un comme `DateEnrollment::getEmail()`
	 * (`attendedWithEmail`), et les places qui ont reçu le mail de clôture (`closingMailed`), comme
	 * `DateCertificateLib::fillMailed()` les compte, quel que soit leur statut. Zéro partout sur une date
	 * sans place.
	 */
	public static function fillClosingCounts(\Collection $cDate): void {

		if($cDate->empty()) {
			return;
		}

		$confirmed = 'm1.status = \''.DateEnrollment::CONFIRMED.'\'';

		$cDateEnrollmentCount = DateEnrollment::model()
			->select([
				'dateId' => new \Sql('m1.date', 'int'),
				'confirmed' => new \Sql('SUM('.$confirmed.')', 'int'),
				'attended' => new \Sql('SUM('.$confirmed.' AND m1.attendedAt IS NOT NULL)', 'int'),
				'attendedWithEmail' => new \Sql('SUM('.$confirmed.' AND m1.attendedAt IS NOT NULL AND IF(m1.user IS NULL, m1.email, m2.email) IS NOT NULL)', 'int'),
				'closingMailed' => new \Sql('SUM(m1.closingMailedAt IS NOT NULL)', 'int')
			])
			->join(\user\User::model(), 'm1.user = m2.id', 'LEFT')
			->where('m1.date', 'IN', $cDate->getIds())
			->group(new \Sql('m1.date'))
			->getCollection(index: 'dateId');

		foreach($cDate as $eDate) {

			$eDateEnrollmentCount = $cDateEnrollmentCount->offsetExists($eDate['id']) ? $cDateEnrollmentCount[$eDate['id']] : NULL;

			foreach(['confirmed', 'attended', 'attendedWithEmail', 'closingMailed'] as $count) {
				$eDate[$count] = ($eDateEnrollmentCount === NULL) ? 0 : $eDateEnrollmentCount[$count];
			}

		}

	}

	/**
	 * Les places confirmées et pointées de ces comptes aux dates de la formation, dans l'ordre des
	 * jours : ce que le relevé et l'attestation de suivi additionnent (`fillAttended()`), et ce dont
	 * la fiche d'une formation sans leçon tire une attestation de présence par place (lot L8f).
	 */
	public static function getAttendedByCourse(Course $eCourse, \Collection $cUser): \Collection {

		if($cUser->empty()) {
			return new \Collection();
		}

		return DateEnrollment::model()
			->select([
				'id', 'user', 'status', 'attendedAt', 'attendedMinutes',
				'date' => Date::getSelection()
			])
			->whereUser('IN', $cUser)
			->whereDate('IN', new DateModel()
				->select('id')
				->whereCourse($eCourse)
				->getSql())
			->whereStatus(DateEnrollment::CONFIRMED)
			->where('attendedAt IS NOT NULL')
			->getCollection()
			->sort(fn(DateEnrollment $e1, DateEnrollment $e2) => strcmp($e1['date']['startAt'], $e2['date']['startAt']));

	}

	/**
	 * Pose sur chaque stagiaire, après `ProgressLib::fillSummary()`, ses présences pointées aux dates
	 * de la formation (lot L8e-3), que le relevé, l'attestation et le journal lisent :
	 * - `cDateEnrollmentAttended` : ses places confirmées et pointées, dans l'ordre des jours ;
	 * - `minutesAttended` et `attendedModes` : leurs heures additionnées et leurs modes réunis ;
	 * - `minutesRetained` : la durée retenue, les leçons validées plus ces heures, `NULL` comme
	 *   `minutesValidated` quand rien n'y entre, ni leçon estimée ni date pointée ;
	 * - `followedFrom` et `followedTo` : la période suivie, de la première leçon ou date pointée à la
	 *   dernière, que l'attestation écrit.
	 *
	 * Les places se comptent d'abord une à une (`fillAttendance()`), puis s'additionnent par
	 * compte. Les dates se citent par `getSql()`, même base ; les lignes se lisent par la clé unique
	 * `[user, date]`. `Date::getSelection()` charge les séances, que la durée d'une date additionne.
	 */
	public static function fillAttended(Course $eCourse, \Collection $cUser): void {

		$cDateEnrollment = self::getAttendedByCourse($eCourse, $cUser);

		self::fillAttendance($cDateEnrollment);

		foreach($cUser as $eUser) {

			$eUser->expects(['minutesValidated', 'firstDoneAt', 'lastDoneAt']);

			$cDateEnrollmentUser = $cDateEnrollment->find(fn(DateEnrollment $e) => $e['user']['id'] === $eUser['id']);

			$eUser['cDateEnrollmentAttended'] = $cDateEnrollmentUser;
			$eUser['minutesAttended'] = (int)$cDateEnrollmentUser->sum('minutesAttended');
			$eUser['attendedModes'] = self::mergeModes($cDateEnrollmentUser->makeArray(fn(DateEnrollment $e) => $e['attendedModes']));
			$eUser['minutesRetained'] = ($eUser['minutesValidated'] === NULL and $cDateEnrollmentUser->empty())
				? NULL
				: ($eUser['minutesValidated'] ?? 0) + $eUser['minutesAttended'];

			$followedAts = array_merge(
				array_filter([$eUser['firstDoneAt'], $eUser['lastDoneAt']]),
				...$cDateEnrollmentUser->makeArray(fn(DateEnrollment $e) => [$e['date']['startAt'], $e['date']['endAt']])
			);

			$eUser['followedFrom'] = $followedAts ? min($followedAts) : NULL;
			$eUser['followedTo'] = $followedAts ? max($followedAts) : NULL;

		}

	}

	/**
	 * Pose sur chaque place ses heures pointées (`minutesAttended`) et les modes de sa date
	 * (`attendedModes`) : rien sur une place qui n'est pas pointée. Seule une place confirmée se
	 * pointe (`DateEnrollment::acceptAttend()`), et elle ne s'annule plus une fois la date passée
	 * (`acceptCancel()`) : être pointée suffit. Une date mixte compte en entier, le pointage se
	 * faisant par date et non par séance (porte du 03/10). Une place sans compte n'a ni relevé ni
	 * attestation de suivi : elle se lit ici seule.
	 *
	 * Le nom dit ce qui est posé, comme `fillLosesLessons()` : un `fillXxxByY()` de
	 * ce Lib filtre par `Y` (`fillAttendedByDate()`).
	 */
	public static function fillAttendance(\Collection $cDateEnrollment): void {

		foreach($cDateEnrollment as $eDateEnrollment) {

			$attended = $eDateEnrollment->isAttended();

			$eDateEnrollment['minutesAttended'] = $attended ? $eDateEnrollment->getAttendedMinutes() : 0;
			$eDateEnrollment['attendedModes'] = $attended ? $eDateEnrollment['date']->getModes() : [];

		}

	}

	/**
	 * Les modes de plusieurs places réunis, sans doublon, dans l'ordre de `DateSequence::mode` comme
	 * `Date::getModes()`.
	 *
	 * @param string[][] $modes
	 * @return string[]
	 */
	private static function mergeModes(array $modes): array {

		$merged = array_merge(...$modes);

		return array_values(array_filter(
			[DateSequence::ONSITE, DateSequence::REMOTE],
			fn(string $mode) => in_array($mode, $merged)
		));

	}

	/**
	 * La présence aux heures saisies les plus longues d'une date, que la durée de la date ne peut pas
	 * passer en dessous. Une présence sans heures saisies suit la durée de la date et n'est pas lue.
	 */
	public static function getLongestAttendanceByDate(Date $eDate): DateEnrollment {

		return DateEnrollment::model()
			->select([
				'id', 'attendedMinutes', 'firstName', 'lastName',
				'user' => ['firstName', 'lastName']
			])
			->whereDate($eDate)
			->whereAttendedMinutes('!=', NULL)
			->sort(['attendedMinutes' => SORT_DESC])
			->get();

	}

	/**
	 * Le compte d'une seule date, lu sous son verrou. La même requête que `fillCounts()`, par la même
	 * raison d'index. Les limites, les prix et les financeurs se relisent avec : l'équipe a pu les
	 * changer depuis que l'écran a chargé la date, c'est aux limites que le compte se compare et aux
	 * prix que l'inscription se facture. Les quatre valeurs se relisent avec `priceCustom`, qui
	 * choisit entre celles de la date et celles de sa formation, et le prix abonné avec elles, que
	 * seule la formation porte.
	 */
	private static function countByDate(Date $eDate): void {

		$eDateLocked = new DateModel()
			->select(['seats', 'seatsVivea', 'waitingList', 'priceCustom', 'priceFunded', 'price', 'funding', 'fundingNote'])
			->whereId($eDate)
			->getForUpdate();

		$eCourseLocked = new CourseModel()
			->select(['priceFunded', 'price', 'priceSubscribed', 'funding', 'fundingNote'])
			->whereId($eDate['course'])
			->getForUpdate();

		$eDate->merge($eDateLocked);
		$eDate['course']->merge($eCourseLocked);

		self::fillCounts(new \Collection([$eDate]));

	}

	/**
	 * Les places prises comptent les demandes à confirmer (règle 1) ; des places baissées sous ce
	 * nombre sont acceptées à l'écriture de la date, d'où le plancher à zéro. Dès qu'une personne
	 * attend, la place libérée reste au réseau (règle 2). L'écart des places prises aux places
	 * (`over`) n'a pas de plancher : le tableau de bord de l'équipe en tire le nombre d'inscrits en
	 * trop, et la date pile pleine à zéro (décidé le 2026-12-02).
	 */
	private static function setCounts(Date $eDate, array $counts): void {

		$eDate['requested'] = $counts[DateEnrollment::REQUESTED];
		$eDate['confirmed'] = $counts[DateEnrollment::CONFIRMED];
		$eDate['waiting'] = $counts[DateEnrollment::WAITING];
		$eDate['canceled'] = $counts[DateEnrollment::CANCELED];
		$eDate['taken'] = $eDate['requested'] + $eDate['confirmed'];

		$eDate['over'] = ($eDate['seats'] === NULL) ? NULL : $eDate['taken'] - $eDate['seats'];

		if($eDate['seats'] === NULL) {
			$eDate['remaining'] = NULL;
		} else if($eDate['waiting'] > 0) {
			$eDate['remaining'] = 0;
		} else {
			$eDate['remaining'] = max(0, $eDate['seats'] - $eDate['taken']);
		}

	}

	/**
	 * Sur la fiche et sur la liste publique d'un réseau : les comptes de chaque date, et la ligne de
	 * la personne connectée sur chacune (`eDateEnrollment`, sans état si elle ne s'y est jamais
	 * inscrite ou si personne n'est connecté), avec ce qui ferme la formation à la personne
	 * (`userRefusal`). Une formation de `Course::hasChecks()` porte en plus les structures de la
	 * personne qui peuvent s'y inscrire (`cStructureEligible`) et celles qui ne le peuvent pas
	 * (`cStructureRefused`), d'après la seule base commune (`getStructureRefusalsCommon()`) : la
	 * comptabilité de chacune ne s'ouvre qu'au formulaire d'inscription (`fillStructures()`). Les
	 * formations de toutes les dates se lisent ensemble, une liste de réseau en montrant plusieurs.
	 * Chaque ligne porte aussi `eCommunity` (`fillWaitingEnded()`), les objectifs de sa formation
	 * (`cObjective`) et son niveau de départ (`cObjectiveAnswerBefore`), que le membre rattrape depuis
	 * la fiche, et chaque date `zoomJoinUrl`, qui retient son lien commun à une personne inscrite
	 * (`Date::getTraineeLink()`).
	 */
	public static function fillForCourse(\Collection $cDate, \user\User $eUser): void {

		self::fillCounts($cDate);

		if($cDate->empty()) {
			return;
		}

		$cDateEnrollment = $eUser->empty() ? new \Collection() : DateEnrollment::model()
			->select(DateEnrollment::model()->getProperties())
			->whereUser($eUser)
			->whereDate('IN', $cDate)
			->whereStatus('!=', DateEnrollment::PAYING)
			->getCollection(index: 'date');

		$cCourse = $cDate->getColumnCollection('course', 'id');

		$refusals = self::getUserRefusals($cCourse, $eUser);
		$structures = self::getStructuresByCourses($cCourse, $eUser);
		$ccObjective = $cDateEnrollment->empty() ? new \Collection() : ObjectiveLib::getByCourses($cCourse);

		ObjectiveAnswerLib::fillBefore($cDateEnrollment);

		foreach($cDate as $eDate) {

			if($cDateEnrollment->offsetExists($eDate['id'])) {

				$eDateEnrollment = $cDateEnrollment[$eDate['id']];
				$eDateEnrollment['date'] = $eDate;
				$eDateEnrollment['cObjective'] = $ccObjective->offsetExists($eDate['course']['id']) ? $ccObjective[$eDate['course']['id']] : new \Collection();

			} else {
				$eDateEnrollment = new DateEnrollment([
					'date' => $eDate,
					'user' => $eUser,
					'status' => NULL,
					'linkMailedAt' => NULL,
					'price' => NULL,
					'paidAt' => NULL,
					'vivea' => NULL,
				]);
			}

			$eDateEnrollment['userRefusal'] = $refusals[$eDate['course']['id']] ?? NULL;

			$eDate['eDateEnrollment'] = $eDateEnrollment;

			if(array_key_exists($eDate['course']['id'], $structures)) {
				[$eDate['course']['cStructureEligible'], $eDate['course']['cStructureRefused']] = $structures[$eDate['course']['id']];
			}

		}

		self::fillWaitingEnded($cDateEnrollment);

		VisioLib::fillZoomMeeting($cDate);

	}

	/**
	 * Sur la fiche publique d'une date de `Course::hasChecks()`, et sur l'encart d'une autre date
	 * choisie à côté : les structures du compte connecté qui peuvent s'inscrire à sa formation
	 * (`cStructureEligible`) et celles qui ne le peuvent pas (`cStructureRefused`), comme sur la liste
	 * (`fillForCourse()`), d'après la seule base commune.
	 */
	public static function fillStructuresByCourse(Course $eCourse, \user\User $eUser): void {

		$structures = self::getStructuresByCourses(new \Collection([$eCourse['id'] => $eCourse]), $eUser);

		[$eCourse['cStructureEligible'], $eCourse['cStructureRefused']] = $structures[$eCourse['id']];

	}

	/**
	 * Les structures de la personne connectée qui peuvent s'inscrire à chaque formation de
	 * `Course::hasChecks()`, puis celles qui ne le peuvent pas, d'après la base commune. Un
	 * visiteur n'en a aucune, et ne lit pas de refus : il s'inscrit par la page publique.
	 *
	 * @return array [course => [\Collection admises, \Collection refusées]]
	 */
	private static function getStructuresByCourses(\Collection $cCourse, \user\User $eUser): array {

		$cCourseChecked = $cCourse->find(fn(Course $eCourse) => $eCourse->hasChecks());

		if($cCourseChecked->empty()) {
			return [];
		}

		// `getStructures()` lit les structures du compte connecté : `$eUser` en est un, il ne sert ici
		// qu'à écarter le visiteur sans requête.
		$cStructure = $eUser->empty() ? new \Collection() : EnrollmentLib::getStructures();

		$structures = [];

		if($cStructure->notEmpty()) {
			CourseLib::fillChecksMissingCommon($cCourseChecked, $cStructure);
		}

		foreach($cCourseChecked as $eCourse) {
			$refusals = $cStructure->empty() ? [] : self::filterRefusals($eCourse['checksMissingCommon']);
			$structures[$eCourse['id']] = self::splitStructures($cStructure, $refusals);
		}

		return $structures;

	}

	/**
	 * Ce que le formulaire d'inscription propose à un compte, le même dans le panneau du membre et
	 * sur la page publique : ses structures (`fillStructures()`), celle que « Au nom de » coche, et le
	 * statut de sa dernière inscription. Rien n'est encore choisi à titre personnel.
	 */
	public static function fillForm(DateEnrollment $e): void {

		self::fillStructures($e);

		$e['structure'] = EnrollmentLib::getPreselected($e['date']['course'], $e['cStructure']);
		$e['isPersonal'] = FALSE;
		// Le statut que le diagnostic de positionnement vient de demander, quand la date en relève, puis
		// celui de la dernière inscription du compte.
		$e['trainee'] = DiagnosticLib::getTrainee(DiagnosticLib::getForEnrollment($e['date'], $e['user'])) ?? self::getLastTrainee($e['user']);

		self::prepareStructureAddress($e);

		// Le prix du formulaire change avec « Au nom de » : le prix abonné se lit pour chaque structure
		// proposée, comme l'écriture la lira pour celle qui sera envoyée (`getSubscribedAtForNew()`).
		foreach($e['cStructure'] as $eStructure) {
			$eStructure['subscribed'] = (self::getSubscribedAtForNew($e['date'], $eStructure) !== NULL);
		}

	}

	/**
	 * Un compte sans adresse trouve celle du siège de la structure que « Au nom de » coche, qu'il
	 * corrige si besoin (`eStructureAddress`, que le formulaire nomme). Elle suit « Au nom de » tant
	 * qu'il ne l'a pas modifiée (`structureAddressFollows`, `LearningDate.changeStructureAddress()`),
	 * et ne va sur le compte que modifiée (`updateUser()`).
	 */
	public static function prepareStructureAddress(DateEnrollment|Enrollment $e): void {

		if(
			$e['eUserPersonal']->empty() or
			$e['deliveryCity'] !== NULL
		) {
			return;
		}

		$e['structureAddressFollows'] = TRUE;

		if($e['structure']->empty()) {
			return;
		}

		// Seules les structures du compte préremplissent : un identifiant posté hors de `cStructure` ne prête pas son adresse.
		if($e['cStructure']->offsetExists($e['structure']['id']) === FALSE) {
			return;
		}

		$eStructure = $e['cStructure'][$e['structure']['id']];

		if($eStructure->hasLegalAddress() === FALSE) {
			return;
		}

		$e['deliveryStreet1'] = $eStructure['legalStreet1'];
		$e['deliveryStreet2'] = $eStructure['legalStreet2'];
		$e['deliveryPostcode'] = $eStructure['legalPostcode'];
		$e['deliveryCity'] = $eStructure['legalCity'];
		$e['eStructureAddress'] = $eStructure;

	}

	/**
	 * Pose sur la ligne du formulaire d'inscription les structures de la personne qui peuvent
	 * s'inscrire (`cStructure`), et pour une formation de `Course::hasChecks()` celles qui ne le
	 * peuvent pas (`cStructureRefused`). C'est ici que la comptabilité de chaque structure s'ouvre,
	 * une fois par ouverture du formulaire (accepté le 2026-11-01, et gardé le 2026-11-11 quand le
	 * formulaire est devenu la première page après « S'inscrire »).
	 */
	public static function fillStructures(DateEnrollment $e): void {

		$eCourse = $e['date']['course'];

		$cStructure = EnrollmentLib::getStructures($eCourse);

		if($eCourse->hasChecks()) {
			[$e['cStructure'], $e['cStructureRefused']] = self::splitStructures($cStructure, self::getStructureRefusals($eCourse, $cStructure));
		} else {
			$e['cStructure'] = $cStructure;
			$e['cStructureRefused'] = new \Collection();
		}

	}

	/**
	 * L'ordre de `$cStructure` est gardé des deux côtés : c'est celui de « Au nom de ».
	 *
	 * @return \Collection[] [admises, refusées]
	 */
	private static function splitStructures(\Collection $cStructure, array $refusals): array {

		$cStructureEligible = new \Collection();
		$cStructureRefused = new \Collection();

		foreach($cStructure as $eStructure) {

			if(array_key_exists($eStructure['id'], $refusals)) {
				$cStructureRefused[$eStructure['id']] = $eStructure;
			} else {
				$cStructureEligible[$eStructure['id']] = $eStructure;
			}

		}

		return [$cStructureEligible, $cStructureRefused];

	}

	/**
	 * Les structures refusées par les critères de la formation, avec ce qui manque à chacune, lus
	 * dans leur comptabilité (`CourseLib::fillChecksMissing()`). Une structure admise n'y figure pas.
	 *
	 * @return array [structure => \Set]
	 */
	public static function getStructureRefusals(Course $eCourse, \Collection $cStructure): array {

		if($cStructure->empty()) {
			return [];
		}

		CourseLib::fillChecksMissing(new \Collection([$eCourse]), $cStructure);

		return self::filterRefusals($eCourse['checksMissing']);

	}

	/**
	 * Les mêmes refus d'après la seule base commune (`CourseLib::fillChecksMissingCommon()`) : un refus
	 * qu'elle rend est sûr, une structure qu'elle admet peut encore être refusée par sa comptabilité.
	 *
	 * @return array [structure => \Set]
	 */
	public static function getStructureRefusalsCommon(Course $eCourse, \Collection $cStructure): array {

		if($cStructure->empty()) {
			return [];
		}

		CourseLib::fillChecksMissingCommon(new \Collection([$eCourse]), $cStructure);

		return self::filterRefusals($eCourse['checksMissingCommon']);

	}

	private static function filterRefusals(array $checksMissing): array {
		return array_filter($checksMissing, fn(\Set $checks) => $checks->get() !== 0);
	}

	/**
	 * L'état que prend une inscription envoyée maintenant : en attente quand la date le dit
	 * (`Date::isWaitingForNew()`, règle 2, y compris quand l'inscription serait immédiate), sinon à
	 * confirmer ou confirmée selon le réglage du réseau. À l'écriture, les comptes de la date sont
	 * ceux lus sous son verrou ; le panneau d'inscription pose la même question pour choisir son
	 * titre et son bouton.
	 */
	public static function getStatusForNew(Date $eDate, bool $confirm): string {

		if($eDate->isWaitingForNew()) {
			return DateEnrollment::WAITING;
		}

		return $confirm ? DateEnrollment::REQUESTED : DateEnrollment::CONFIRMED;

	}

	/**
	 * Ce que les comptes lus sous le verrou refusent à l'inscription qui arrive : `full`, la date
	 * complète, `vivea.full`, une personne finançable après les places finançables, sans liste.
	 * Une personne n'y passe jamais en silence en non finançable : elle paierait sans l'avoir lu.
	 */
	private static function getSeatRefusal(Date $eDate, ?string $vivea): ?string {

		if($eDate->isComplete()) {
			return 'full';
		}

		if(
			$vivea === DateEnrollment::FARMER and
			$eDate->isViveaFull() and
			$eDate->hasWaitingList() === FALSE
		) {
			return 'vivea.full';
		}

		return NULL;

	}

	/**
	 * Les dates, parmi `$cDate`, où une ligne au nom de `$eStructure` d'une autre personne que `$eUser`
	 * n'est pas annulée, sur une formation réservée aux abonnés (`Course::hasSubscriptionCheck()`) : une structure
	 * n'y a qu'une inscription par date, jusqu'à ce qu'elle soit annulée (décidé le 2026-11-26). Les
	 * autres formations ne la portent pas : une place payée n'a pas à être refusée à une seconde
	 * personne de la structure. Une ligne partie payer compte, comme pour la même personne
	 * (`getMoveRefusal()`) : payée, elle prendrait sa place sans que rien ne puisse plus la refuser
	 * (`synchronizePaid()`). La ligne de
	 * `$eUser` lui-même n'est pas comptée : sur la page publique, une réinscription la relit ouverte et
	 * repart en accusé de réception. Seul un compte s'inscrit au nom d'une structure (`create()`,
	 * `createPublic()`), donc une ligne sans compte, que `user != …` écarte, n'en porte jamais.
	 *
	 * @return int[]
	 */
	public static function getStructureEnrolledDates(\structure\Structure $eStructure, \user\User $eUser, \Collection $cDate): array {

		if($eStructure->empty()) {
			return [];
		}

		$cDateReserved = $cDate->find(fn(Date $eDate) => $eDate['course']->hasSubscriptionCheck());

		if($cDateReserved->empty()) {
			return [];
		}

		return new DateEnrollmentModel()
			->select('date')
			->whereDate('IN', $cDateReserved)
			->whereStructure($eStructure)
			->whereStatus('!=', DateEnrollment::CANCELED)
			->whereUser('!=', $eUser)
			->getColumn('date')
			->getIds();

	}

	public static function isStructureEnrolled(\structure\Structure $eStructure, \user\User $eUser, Date $eDate): bool {
		return self::getStructureEnrolledDates($eStructure, $eUser, new \Collection([$eDate])) !== [];
	}

	/**
	 * Pourquoi la date ne prend plus d'inscription depuis que la page l'a chargée : `closed`, la date
	 * annulée, supprimée ou finie, ou la formation inscrite sur le site de l'organisme, `ended`, le
	 * délai de la formation passé, `paused`, la date ou sa formation en pause, NULL, elle en prend.
	 * Les refus définitifs passent avant la pause, comme sur la page (`DateEnrollment::acceptOpen()`,
	 * `acceptEnd()`), et se jugent par les prédicats de la date relue, qui portent seuls leur règle.
	 * Appelé sous les verrous de la formation et de la date (`DateLib::lock()`) : la formation se
	 * relit par `getForUpdate()`, une lecture verrouillante qui voit la dernière version validée quel
	 * que soit l'instantané de la transaction. Une date ou une formation supprimée entre la page et
	 * l'envoi ne se relit plus : elle ferme.
	 */
	private static function getClosedReason(Date $eDate): ?string {

		$eDateLocked = new DateModel()
			->select(['status', 'startAt', 'endAt', 'enrollmentPaused'])
			->whereId($eDate)
			->get();

		$eCourseLocked = new CourseModel()
			->select(['type', 'externalOnly', 'enrollmentPaused', 'enrollmentEndDays', 'community' => ['type', 'communityType']])
			->whereId($eDate['course'])
			->getForUpdate();

		if(
			$eDateLocked->empty() or
			$eCourseLocked->empty()
		) {
			return 'closed';
		}

		$eDateLocked['course'] = $eCourseLocked;

		if(
			$eDateLocked['status'] !== Date::PLANNED or
			$eDateLocked->isPast() or
			$eCourseLocked['externalOnly']
		) {
			return 'closed';
		}

		if($eDateLocked->isEnrollmentEnded()) {
			return 'ended';
		}

		if(
			$eCourseLocked['enrollmentPaused'] or
			$eDateLocked['enrollmentPaused']
		) {
			return 'paused';
		}

		return NULL;

	}

	/**
	 * Inscrit la personne, ou rouvre sa ligne annulée (`doCreate` vide l'id de l'élément chargé :
	 * la ligne se retrouve ici, sous le verrou).
	 */
	public static function create(DateEnrollment $e): void {

		$e->expects(['date' => ['course' => ['type', 'community', 'checks']], 'user', 'structure', 'trainee', 'committedAt']);

		self::preparePersonalAsked($e);

		$eDate = $e['date'];

		DateEnrollment::model()->beginTransaction();

			// Le verrou d'abord, toute lecture ensuite : en REPEATABLE READ, la première lecture de
			// la transaction fige la vue, et une lecture posée avant le verrou cacherait une
			// inscription concurrente validée pendant l'attente.
			DateLib::lock($eDate);

			$eDateEnrollmentExisting = new DateEnrollmentModel()
				->select(['id', 'status'])
				->whereUser($e['user'])
				->whereDate($eDate)
				->get();

			$closed = self::getClosedReason($eDate);

			if(
				$closed !== NULL or
				($eDateEnrollmentExisting->notEmpty() and $eDateEnrollmentExisting->isOpen())
			) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail($closed ?? 'closed');
				return;
			}

			// Une inscription concurrente de la même personne à une autre date de la formation attend
			// le même verrou, celui de la formation : la relecture la voit.
			$userRefusal = self::getUserRefusal($eDate['course'], $e['user']);

			if($userRefusal !== NULL) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail($userRefusal);
				return;
			}

			// Relu sous le verrou de la date après l'étape `enrolled` de `build()` : deux personnes de la
			// même structure qui s'inscrivent au même instant attendent ce verrou, et la seconde voit la
			// ligne de la première.
			if(self::isStructureEnrolled($e['structure'], $e['user'], $eDate)) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail('structure.enrolled');
				return;
			}

			self::countByDate($eDate);

			$seatRefusal = self::getSeatRefusal($eDate, $e['vivea']);

			if($seatRefusal !== NULL) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail($seatRefusal);
				return;
			}

			$confirm = \structure\CommunityLib::getByStructure($eDate['course']['community'])['learningConfirm'];

			$e['status'] = self::getStatusForNew($eDate, $confirm);
			$e['requestedAt'] = new \Sql('NOW()');
			$e['confirmedAt'] = ($e['status'] === DateEnrollment::CONFIRMED) ? new \Sql('NOW()') : NULL;
			$e['canceledBy'] = NULL;
			$e['canceledAt'] = NULL;
			$e['remindedAt'] = NULL;
			$e['subscribedAt'] = self::getSubscribedAtForNew($eDate, $e['structure']);
			$e['price'] = self::getPriceForNew($eDate, $e['vivea'], $e['subscribedAt']);
			$e['priceCustom'] = FALSE;
			$e['paidAt'] = NULL;
			self::prepareLinkMailed($e, $eDate);
			self::prepareVivea($e);

			if($eDateEnrollmentExisting->empty()) {
				parent::create($e);
			} else {
				$e['id'] = $eDateEnrollmentExisting['id'];
				parent::update($e, array_merge(['structure', 'trainee', 'vivea', 'viveaUnsure', 'viveaAlready', 'viveaChanged', 'linkMailedAt', 'status', 'requestedAt', 'committedAt', 'conditionsAcceptedAt', 'confirmedAt', 'canceledBy', 'canceledAt', 'remindedAt', 'price', 'priceCustom', 'subscribedAt'], self::getPropertiesPersonal()));
			}

			self::createPersonal($e);

			// L'e-mail se rend sur la ligne relue et non sur `$e` : sorti de `build()`, « Au nom de »
			// n'y est qu'un identifiant, sans le nom que l'e-mail écrit.
			$eDateEnrollmentWritten = new DateEnrollmentModel()
				->select(DateEnrollment::getSelection())
				->whereId($e['id'])
				->get();

			self::send(self::getMails($eDateEnrollmentWritten, 'created'));

		DateEnrollment::model()->commit();

	}

	/**
	 * L'inscription par la page publique, avec ou sans compte, dans la transaction et sous le verrou
	 * de `create()`. La page dit au visiteur une date fermée, la limite par poste et une date sans
	 * place pour le statut posté, aucun de ces refus ne dépendant de l'adresse, et à un compte ce qui
	 * ferme la formation à sa personne (`getUserRefusal()`), puisque c'est la sienne. Trois refus
	 * dépendent de l'adresse, parce que la personne n'en sortirait pas sans eux : un paiement commencé
	 * avec elle (`email.payingPending`), une inscription annulée qui a reçu un règlement, que seule
	 * l'équipe reprend (`email.canceledPaid`), et le plafond `PUBLIC_OPEN_MAX` atteint par l'adresse
	 * (`email.openMax`), sans quoi la personne se croirait inscrite. Ce dernier se lit avant la ligne
	 * d'un compte à l'adresse, et compte les seules lignes sans compte : il dit la même chose qu'un
	 * compte existe à l'adresse ou non. Il apprend en revanche à qui tape une adresse qu'elle a au
	 * moins `PUBLIC_OPEN_MAX` inscriptions en cours auprès du réseau, ce qui est accepté (décidé le
	 * 2026-12-05) : sans le refus, la sixième inscription se perdait sans que personne le sache. Pour
	 * tout le reste, l'écran répond « envoyé », et c'est l'e-mail parti à l'adresse saisie qui porte le
	 * vrai cas. Sans cela, taper une adresse suffirait à apprendre si elle est inscrite, à quelle date,
	 * et à quel nom.
	 *
	 * Avec un compte, la ligne est celle du compte. Sans compte, la ligne de l'adresse se relit parmi
	 * les seules lignes sans compte : une ligne rattachée garde son adresse (`attachByUser()`), et un
	 * inconnu qui la taperait écrirait sur l'inscription d'un compte et lirait son prénom. Selon ce
	 * qu'on trouve :
	 * - une ligne ouverte : rien ne s'écrit, l'accusé de réception repart avec son lien ;
	 * - une ligne partie payer : rien ne s'écrit, le lien reprend tant qu'il vaut, sinon le refus ;
	 * - une ligne annulée qui a reçu un règlement, payée (`paidAt`), ou retenue par sa vente quand elle
	 *   repartirait payer : rien ne s'écrit ni ne part, et le refus donne l'adresse à qui écrire ;
	 * - une ligne d'un compte à cette adresse sur la date : rien ne s'écrit ni ne part ;
	 * - le plafond `PUBLIC_OPEN_MAX` atteint par l'adresse : rien ne s'écrit ni ne part, et le refus le
	 *   dit ;
	 * - sinon la ligne s'écrit, ou se rouvre en gardant son jeton, et l'accusé part.
	 *
	 * L'accusé part aussi à l'adresse d'un compte existant pour une ligne sans compte. La page de son
	 * jeton ne s'ouvre alors qu'à ce compte connecté (`getUserToAttach()`, page `public`), qui reprend
	 * la ligne à sa connexion (`attachByUser()`).
	 *
	 * Tout accusé est borné à un par heure pour une adresse et une date (`mailedAt`), quel que soit le
	 * nombre d'envois : la borne vit sur la ligne, donc tient sans Redis, que la limite par poste
	 * n'a pas.
	 *
	 * Le jeton est tiré ici et jamais lu du formulaire : il n'est pas dans `getPropertiesCreate()`. Il
	 * ne revient jamais à celui qui envoie : seul l'e-mail le porte. `$e['status']` est toujours posé,
	 * celui de la ligne écrite, ou celui qu'aurait pris une ligne neuve : c'est ce que l'écran dit.
	 */
	public static function createPublic(DateEnrollment $e): void {

		$e->expects(['date' => ['course'], 'user', 'trainee', 'committedAt', 'eStructureCommunity']);

		self::preparePersonalAsked($e);

		$e['paymentUrl'] = NULL;

		$ip = getIp();

		if(\user\ThrottleLib::isExceeded('learning-enrollment-ip', $ip, self::PUBLIC_POST_MAX)) {
			DateEnrollment::fail('throttled');
			return;
		}

		\user\ThrottleLib::hit('learning-enrollment-ip', $ip, self::PUBLIC_POST_WINDOW);

		$eDate = $e['date'];
		$withUser = $e['user']->notEmpty();

		DateEnrollment::model()->beginTransaction();

			// Même raison que dans `create()` : le verrou avant toute lecture.
			DateLib::lock($eDate);

			$closed = self::getClosedReason($eDate);

			if($closed !== NULL) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail($closed);
				return;
			}

			// Un compte se relit comme dans `create()`, sous le même verrou : son inscription à une autre
			// date de la formation, ou la formation déjà suivie. Le refus ne dit rien d'une adresse
			// tapée, c'est celle du compte connecté.
			if($withUser) {

				$userRefusal = self::getUserRefusal($eDate['course'], $e['user']);

				if($userRefusal !== NULL) {
					DateEnrollment::model()->commit();
					DateEnrollment::fail($userRefusal);
					return;
				}

				// Seul un compte s'inscrit au nom d'une structure, l'une des siennes (étape `owned`).
				if(self::isStructureEnrolled($e['structure'], $e['user'], $eDate)) {
					DateEnrollment::model()->commit();
					DateEnrollment::fail('structure.enrolled');
					return;
				}

			}

			self::countByDate($eDate);

			// Avant de relire la ligne de l'adresse : après, « envoyé » contre un refus dirait si cette
			// adresse est inscrite. Ce refus ne dépend que de la date et du statut posté.
			$seatRefusal = self::getSeatRefusal($eDate, $e['vivea']);

			if($seatRefusal !== NULL) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail($seatRefusal);
				return;
			}

			$mDateEnrollmentExisting = new DateEnrollmentModel()
				->select(DateEnrollment::getSelection())
				->whereDate($eDate);

			if($withUser) {
				$mDateEnrollmentExisting->whereUser($e['user']);
			} else {
				$mDateEnrollmentExisting
					->whereEmail($e['email'])
					->whereUser(NULL);
			}

			$eDateEnrollmentExisting = $mDateEnrollmentExisting->get();

			// Avant toute branche : l'écran « envoyé » se rend sur cet élément, y compris quand rien ne
			// s'écrit, et en relit le statut et le prix (`DateEnrollment::getPriceChosen()`).
			$e['status'] = self::getStatusForNew($eDate, $e['eStructureCommunity']->getCommunity('learningConfirm'));
			$e['subscribedAt'] = self::getSubscribedAtForNew($eDate, $e['structure']);
			$e['price'] = self::getPriceForNew($eDate, $e['vivea'], $e['subscribedAt']);
			$e['priceCustom'] = FALSE;
			$e['paidAt'] = NULL;

			if(
				$eDateEnrollmentExisting->notEmpty() and
				$eDateEnrollmentExisting->isOpen()
			) {
				self::sendReceived($eDateEnrollmentExisting);
				DateEnrollment::model()->commit();
				return;
			}

			// Une adresse retapée pendant un paiement commencé n'écrit rien : la première saisie fait
			// foi, et la personne reprend son lien tant qu'il vaut pour ce qu'elle doit.
			if(
				$eDateEnrollmentExisting->notEmpty() and
				$eDateEnrollmentExisting->isPaying()
			) {

				$resume = (
					$e['status'] !== DateEnrollment::WAITING and
					$eDateEnrollmentExisting['price'] === $e['price'] and
					$eDateEnrollmentExisting['requestedAt'] > date('Y-m-d H:i:s', \Clock::shift('NOW - '.LearningSetting::PAYING_LINK_DAYS.' DAYS'))
				);

				DateEnrollment::model()->commit();

				if($resume) {
					self::preparePaymentUrl($e, $eDateEnrollmentExisting);
				} else {
					DateEnrollment::fail('email.payingPending');
				}

				return;

			}

			// Payée puis annulée, la ligne ne se rouvre que par l'équipe : la rouvrir ici remettrait
			// en jeu une place déjà réglée. Le refus dit à qui écrire.
			if(
				$eDateEnrollmentExisting->notEmpty() and
				$eDateEnrollmentExisting['paidAt'] !== NULL
			) {
				DateEnrollment::model()->commit();
				$e['eSupervisorContact'] = SupervisorLib::getContactByCourse($eDate['course']);
				DateEnrollment::fail('email.canceledPaid', [$e]);
				return;
			}

			if($withUser === FALSE) {

				if(self::countOpenByEmail($e['email'], $e['eStructureCommunity']) >= self::PUBLIC_OPEN_MAX) {
					DateEnrollment::model()->commit();
					DateEnrollment::fail('email.openMax', [self::PUBLIC_OPEN_MAX]);
					return;
				}

				if(self::existsWithUserByEmail($eDate, $e['email'])) {
					DateEnrollment::model()->commit();
					return;
				}

			}

			// Une place due part payer avant de compter : la ligne n'apparaît qu'au paiement reçu
			// (`synchronizePaid()`). Sur une date à liste, la personne attend sans payer, et paie
			// quand une place lui est donnée.
			$paying = (
				$e['status'] !== DateEnrollment::WAITING and
				$e['price'] !== NULL and
				$e['price'] > 0 and
				CommunityLib::acceptOnlinePayment($e['eStructureCommunity'])
			);

			// Une ligne qu'une vente a déjà payée sans la payer ne repart pas payer : la vente neuve du
			// lien la ferait payer deux fois, et une ligne partie payer qui porte un paiement ne paraît
			// dans aucune liste ni ne s'efface (`purgePaying()`). L'équipe la reprend, comme une ligne
			// payée puis annulée, et le refus est le même.
			if(
				$paying and
				$eDateEnrollmentExisting->notEmpty() and
				self::getPaymentState($eDateEnrollmentExisting) === 'paid'
			) {
				DateEnrollment::model()->commit();
				$e['eSupervisorContact'] = SupervisorLib::getContactByCourse($eDate['course']);
				DateEnrollment::fail('email.canceledPaid', [$e]);
				return;
			}

			if($paying) {
				$e['status'] = DateEnrollment::PAYING;
			}

			$e['requestedAt'] = new \Sql('NOW()');
			$e['confirmedAt'] = ($e['status'] === DateEnrollment::CONFIRMED) ? new \Sql('NOW()') : NULL;
			$e['remindedAt'] = NULL;

			// Une ligne annulée qui repart payer garde la trace de son annulation, qu'elle retrouve
			// si le paiement n'arrive pas (`purgePaying()`).
			if(
				$paying and
				$eDateEnrollmentExisting->notEmpty()
			) {
				$e['canceledBy'] = $eDateEnrollmentExisting['canceledBy'];
				$e['canceledAt'] = $eDateEnrollmentExisting['canceledAt'];
			} else {
				$e['canceledBy'] = NULL;
				$e['canceledAt'] = NULL;
			}

			self::prepareLinkMailed($e, $eDate);
			self::prepareVivea($e);

			$properties = array_merge(['structureName', 'trainee', 'vivea', 'viveaUnsure', 'viveaAlready', 'viveaChanged', 'linkMailedAt', 'status', 'requestedAt', 'committedAt', 'conditionsAcceptedAt', 'confirmedAt', 'canceledBy', 'canceledAt', 'remindedAt', 'token', 'price', 'priceCustom', 'subscribedAt'], self::getPropertiesPersonal());

			// Le dernier diagnostic de positionnement du compte pour le réseau part avec l'inscription
			// (décidé le 2026-12-13). Conseillé et non exigé : une inscription sans diagnostic s'écrit
			// pareil, et une obligation se lirait sur cette même relation.
			$e['diagnostic'] = DiagnosticLib::getForEnrollment($eDate, $e['user']);
			$properties[] = 'diagnostic';

			if($withUser) {
				$properties[] = 'structure';
			} else {
				$properties = array_merge($properties, ['firstName', 'lastName', 'email']);
			}

			if($eDateEnrollmentExisting->empty()) {
				$e['token'] = $e->getNewToken();
				$e['mailedAt'] = NULL;
				parent::create($e);
			} else {
				$e['id'] = $eDateEnrollmentExisting['id'];
				$e['token'] = $eDateEnrollmentExisting['token'] ?? $e->getNewToken();
				parent::update($e, $properties);
			}

			self::createPersonal($e);

			$eDateEnrollmentWritten = new DateEnrollmentModel()
				->select(DateEnrollment::getSelection())
				->whereId($e['id'])
				->get();

			// L'accusé part avec le paiement reçu : avant, la ligne n'existe pour personne.
			if($paying === FALSE) {
				self::sendReceived($eDateEnrollmentWritten);
			}

		DateEnrollment::model()->commit();

		if($paying) {
			self::preparePaymentUrl($e, $eDateEnrollmentWritten);
		} else if($e['diagnostic']->notEmpty()) {
			DiagnosticLib::sendToCommunity(DiagnosticLib::getById($e['diagnostic']), $eDateEnrollmentWritten);
		}

	}

	/**
	 * Les propriétés du panneau où l'équipe ajoute une personne : celles de la page publique sans
	 * compte, sans les engagements, que la personne prend elle-même depuis la page de son inscription
	 * (`commit()`), et avec le prix sur une date qu'elle paie, tant que la date n'est pas passée :
	 * après elle, aucun paiement ne se prend (`DateEnrollment::acceptPay()`).
	 */
	public static function getPropertiesCreateByCommunity(): \Closure {

		return fn(DateEnrollment $e) => array_merge(
			array_values(array_diff(DateEnrollmentLib::getPropertiesCreate('public')($e), ['committedAt', 'conditions', 'levels'])),
			($e['date']['offer'] === Date::TRAINEE and $e['date']->isPast() === FALSE) ? ['price'] : []
		);

	}

	/**
	 * La ligne neuve du panneau de l'équipe : sans compte, prix prérempli par celui du statut, et ce
	 * que la page publique prépare (`preparePersonal()`). L'adresse n'est connue qu'au `build()` :
	 * la ligne de la même adresse se relit sous le verrou, dans `createByCommunity()`.
	 */
	public static function getCommunityCreateElement(Date $eDate): DateEnrollment {

		$price = $eDate->isPast() ? NULL : self::getPriceForNew($eDate, NULL, NULL);

		$eDateEnrollment = new DateEnrollment([
			'date' => $eDate,
			'user' => new \user\User(),
			'status' => NULL,
			'token' => NULL,
			'firstName' => NULL,
			'lastName' => NULL,
			'email' => NULL,
			'structure' => new \structure\Structure(),
			'structureName' => NULL,
			'trainee' => NULL,
			'byCommunity' => TRUE,
			'price' => $price,
			'pricePublic' => $price,
		] + array_fill_keys(self::getPropertiesPersonal(), NULL));

		self::preparePersonal($eDateEnrollment);
		self::prepareLevels($eDateEnrollment);

		return $eDateEnrollment;

	}

	/**
	 * L'équipe ajoute une personne à une date, à son adresse. La ligne prend une place confirmée sous
	 * le verrou de la date, comme quand l'équipe donne une place (`giveSeat()`), même en pause ou
	 * au-delà des places, la liste d'attente gardant son rang, et son jeton porte
	 * l'e-mail qui part. Une place due la garde sans échéance et se paie depuis la page de
	 * l'inscription ; une place gratuite y attend que la personne accepte les conditions
	 * (`commit()`). Un prix autre que celui du statut est celui de l'équipe (`priceCustom`).
	 *
	 * Selon ce que l'adresse a déjà sur la date :
	 * - une ligne ouverte : rien ne s'écrit, `email.enrolled` ;
	 * - une ligne partie payer : reprise, son lien retiré après le commit, sa vente gardée pour un
	 *   paiement qui arriverait encore ;
	 * - une ligne annulée : rouverte avec son jeton, son règlement gardé si elle en a un.
	 *
	 * Sur une date passée, la personne est venue sans s'être inscrite : rien ne lui est envoyé, ni
	 * l'e-mail de l'ajout ni le lien de paiement, et sa place n'a pas de prix, aucun paiement ne se
	 * prenant après la date (`DateEnrollment::acceptPay()`). Le passé se juge sur la date relue sous
	 * le verrou, qu'une modification de ses séances a pu faire passer depuis la page.
	 */
	public static function createByCommunity(DateEnrollment $e): void {

		$e->expects(['date' => ['offer', 'endAt', 'course' => ['community']], 'email', 'trainee', 'vivea', 'price', 'cEnrollmentAnswer', 'eUserPersonal']);

		self::preparePersonalAsked($e);

		$eDate = $e['date'];
		$eStructureCommunity = \structure\StructureLib::getById($eDate['course']['community']);

		if(
			$eDate->isPast() === FALSE and
			\user\ThrottleLib::isExceeded('learning-community-mail', $eStructureCommunity['id'], self::COMMUNITY_MAIL_MAX)
		) {
			DateEnrollment::fail('throttledCommunity');
			return;
		}

		// Ajoutée par l'équipe, la personne n'a pas de structure : aucun prix abonné.
		$priceForNew = $eDate->isPast() ? NULL : self::getPriceForNew($eDate, $e['vivea'], NULL);

		if(
			$eDate['offer'] !== Date::TRAINEE or
			$eDate->isPast()
		) {
			$e['price'] = $priceForNew;
		}

		if(self::acceptPriceOnline($e) === FALSE) {
			return;
		}

		$eDateEnrollmentPaying = new DateEnrollment();

		DateEnrollment::model()->beginTransaction();

			// Même raison que dans `create()` : le verrou avant toute lecture.
			DateLib::lock($eDate);

			// L'équipe inscrit sur une date en pause, pleine ou passée, à sa charge (`Date::getEnrollAlerts()`) :
			// seule une date qui n'est plus planifiée, ou inscrite sur le site de l'organisme, la refuse.
			$eDateLocked = self::getLockedByCommunity($eDate);

			if($eDateLocked->empty()) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail('closed');
				return;
			}

			// La page dit sur cette lecture si un e-mail est parti (`past`).
			$past = $eDateLocked->isPast();
			$e['past'] = $past;

			if($past) {
				$priceForNew = NULL;
				$e['price'] = NULL;
			}

			$eDateEnrollmentExisting = new DateEnrollmentModel()
				->select(['id', 'user', 'status', 'token', 'price', 'paidAt'])
				->whereDate($eDate)
				->whereEmail($e['email'])
				->getForUpdate();

			// La ligne d'un compte appartient à son titulaire : l'équipe ne la rouvre pas contre son
			// annulation, ni ne réécrit son identité, comme la page publique (`existsWithUserByEmail()`).
			if(
				$eDateEnrollmentExisting->notEmpty() and
				(
					$eDateEnrollmentExisting->isOpen() or
					$eDateEnrollmentExisting['user']->notEmpty()
				)
			) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail('email.enrolled');
				return;
			}

			self::countByDate($eDate);

			if(
				$e['vivea'] === DateEnrollment::FARMER and
				$eDate->isViveaFull()
			) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail('noSeatVivea', wrapper: 'vivea');
				return;
			}

			// Une ligne déjà réglée garde le montant de son règlement.
			if(
				$eDateEnrollmentExisting->notEmpty() and
				$eDateEnrollmentExisting['paidAt'] !== NULL
			) {
				$e['price'] = $eDateEnrollmentExisting['price'];
				$e['paidAt'] = $eDateEnrollmentExisting['paidAt'];
			} else {
				$e['paidAt'] = NULL;
			}

			$e['priceCustom'] = ($e['price'] !== $priceForNew);
			$e['status'] = DateEnrollment::CONFIRMED;
			$e['requestedAt'] = new \Sql('NOW()');
			$e['confirmedAt'] = new \Sql('NOW()');
			$e['committedAt'] = NULL;
			$e['conditionsAcceptedAt'] = NULL;
			$e['canceledBy'] = NULL;
			$e['canceledAt'] = NULL;
			$e['remindedAt'] = NULL;
			$e['subscribedAt'] = NULL;
			self::prepareLinkMailed($e, $eDate);
			self::prepareVivea($e);

			if($past) {
				$e['linkMailedAt'] = NULL;
			}

			$properties = array_merge(['firstName', 'lastName', 'email', 'structureName', 'trainee', 'vivea', 'viveaUnsure', 'viveaAlready', 'viveaChanged', 'linkMailedAt', 'status', 'requestedAt', 'committedAt', 'conditionsAcceptedAt', 'confirmedAt', 'canceledBy', 'canceledAt', 'remindedAt', 'token', 'price', 'priceCustom', 'paidAt', 'subscribedAt'], self::getPropertiesPersonal());

			if($eDateEnrollmentExisting->empty()) {
				$e['user'] = new \user\User();
				$e['token'] = $e->getNewToken();
				parent::create($e);
			} else {

				if($eDateEnrollmentExisting->isPaying()) {
					$eDateEnrollmentPaying = $eDateEnrollmentExisting;
				}

				$e['id'] = $eDateEnrollmentExisting['id'];
				$e['token'] = $eDateEnrollmentExisting['token'] ?? $e->getNewToken();
				parent::update($e, $properties);

			}

			self::createPersonal($e);

			$eDateEnrollmentWritten = new DateEnrollmentModel()
				->select(DateEnrollment::getSelection())
				->whereId($e['id'])
				->get();

			if($past === FALSE) {
				self::sendByCommunity($eDateEnrollmentWritten, $eStructureCommunity);
			}

		DateEnrollment::model()->commit();

		// Après le commit : retirer un lien appelle Stripe.
		if($eDateEnrollmentPaying->notEmpty()) {
			CommunityLib::cancelPayment($eDateEnrollmentPaying);
		}

	}

	/**
	 * La date relue sous les verrous de la formation et de la date (`DateLib::lock()`) pour l'ajout
	 * par l'équipe, vide quand elle n'en prend plus : supprimée, plus planifiée, ou sa formation
	 * inscrivant sur le site de l'organisme. Une date passée en prend encore, à la différence de
	 * `getClosedReason()` : l'équipe y ajoute la personne venue sans s'être inscrite. La formation se
	 * relit par `getForUpdate()`, pour la même raison que dans `getClosedReason()`.
	 */
	private static function getLockedByCommunity(Date $eDate): Date {

		$eDateLocked = new DateModel()
			->select(['status', 'endAt'])
			->whereId($eDate)
			->get();

		$eCourseLocked = new CourseModel()
			->select(['externalOnly'])
			->whereId($eDate['course'])
			->getForUpdate();

		if(
			$eDateLocked->empty() or
			$eCourseLocked->empty() or
			$eDateLocked['status'] !== Date::PLANNED or
			$eCourseLocked['externalOnly']
		) {
			return new Date();
		}

		return $eDateLocked;

	}

	/**
	 * L'e-mail d'une ligne ajoutée par l'équipe (`getAddedEvent()`). Compté dans la borne du réseau.
	 */
	private static function sendByCommunity(DateEnrollment $e, \structure\Structure $eStructureCommunity): void {

		\user\ThrottleLib::hit('learning-community-mail', $eStructureCommunity['id'], self::COMMUNITY_MAIL_WINDOW);

		self::preparePaymentMailed($e);

		self::send(self::getMails($e, self::getAddedEvent($e)));

	}

	/**
	 * Le lien de paiement d'une place due, sinon l'e-mail de l'ajout, qui ne demande pas le prix. Une
	 * place due dont ce qu'elle a déjà réglé retient le lien (`isPaymentHeld()`) reçoit le second :
	 * une place rouverte par l'équipe garde les ventes de sa ligne.
	 */
	private static function getAddedEvent(DateEnrollment $e): string {

		return ($e->isDue() and self::isPaymentHeld($e) === FALSE) ? 'paymentMailed' : 'added';

	}

	/**
	 * L'équipe choisit au panneau d'ajout un membre de son réseau plutôt que de retaper son identité
	 * (décidé le 2026-12-11) : seulement sur une formation de réseau, et pour un rôle qui lit tout le
	 * réseau. Un rôle borné à des sections (`SectionLib::getScope()`) n'en voit qu'une partie dans la
	 * liste des membres, et le panneau ne lui en montre pas plus.
	 */
	public static function acceptMemberPick(Date $eDate): bool {

		$eDate->expects(['course' => ['community']]);

		return (
			$eDate['course']->isNetwork() and
			\structure\SectionLib::getScope($eDate['course']['community']) === NULL
		);

	}

	/**
	 * Les membres du réseau de la date que l'équipe peut choisir, dont le nom contient la saisie :
	 * présents, d'une adhésion active, d'un compte actif. Une ligne par structure que le membre
	 * apporte au réseau (`AffiliationLib::getByCommunity()`), puisque la structure part sur la place,
	 * ou une seule à titre personnel quand il n'en apporte aucune. Chacune est indexée par son
	 * identifiant, `<compte>-<structure>` (0 à titre personnel), et dit si une ligne ouverte de la
	 * date porte déjà le compte ou son adresse (`enrolled`). La recherche ne lit que le nom : l'adresse
	 * ne sert qu'à cette comparaison, et ne sort jamais d'ici. Rangées par nom, puis par structure.
	 */
	public static function getMembersForDate(Date $eDate, string $search): \Collection {

		$eDate->expects(['course' => ['community']]);

		$search = trim($search);

		if(
			$search === '' or
			self::acceptMemberPick($eDate) === FALSE
		) {
			return new \Collection();
		}

		$cDateEnrollment = new \Collection();

		foreach(self::getMemberCandidates($eDate) as $member => $eDateEnrollment) {

			if(mb_stripos($eDateEnrollment['firstName'].' '.$eDateEnrollment['lastName'], $search) !== FALSE) {
				$cDateEnrollment[$member] = $eDateEnrollment;
			}

		}

		return $cDateEnrollment;

	}

	/**
	 * Le membre que l'équipe a choisi (`member`), relu dans la liste que le serveur calcule et jamais
	 * pris de l'envoi : un identifiant qui n'y est pas, d'un autre réseau, d'un membre parti ou d'un
	 * compte fermé, ne désigne personne et reçoit le même refus qu'un identifiant inexistant. Le
	 * prénom, le nom, l'adresse du compte et le nom de la structure remplacent ceux de l'envoi ; la
	 * ligne ne se relie pas au compte (G126), qui garde ses données.
	 */
	public static function getMemberInput(Date $eDate, ?string $member, array $input): array {

		$cDateEnrollment = self::acceptMemberPick($eDate) ? self::getMemberCandidates($eDate) : new \Collection();

		if(
			$member === NULL or
			$cDateEnrollment->offsetExists($member) === FALSE
		) {
			DateEnrollment::fail('member.check');
			return $input;
		}

		$eDateEnrollment = $cDateEnrollment[$member];

		// La ligne d'un compte ne porte pas d'adresse : le refus par adresse de `createByCommunity()` ne la voit pas.
		if($eDateEnrollment['enrolled']) {
			DateEnrollment::fail('email.enrolled');
			return $input;
		}

		return [
			'firstName' => $eDateEnrollment['firstName'],
			'lastName' => $eDateEnrollment['lastName'],
			'email' => $eDateEnrollment['email'],
			'structureName' => $eDateEnrollment['structureName'],
		] + $input;

	}

	/**
	 * Les lignes que `getMembersForDate()` filtre et que `getMemberInput()` relit, chacune une
	 * inscription non écrite qui porte l'identité que le membre recevrait.
	 */
	private static function getMemberCandidates(Date $eDate): \Collection {

		$eStructureCommunity = $eDate['course']['community'];

		$cUser = \structure\MemberLib::getUsersActiveByStructure($eStructureCommunity);

		if($cUser->empty()) {
			return new \Collection();
		}

		$ccStructure = \structure\AffiliationLib::groupStructuresByUser(\structure\AffiliationLib::getByCommunity($eStructureCommunity));

		$emails = array_values(array_filter($cUser->getColumn('email'), fn(?string $email) => $email !== NULL));

		// Une ligne ouverte se reconnait à l'adresse posée par l'équipe, ou au compte qui s'est inscrit lui-même.
		$cDateEnrollmentOpen = DateEnrollment::model()
			->select(['user', 'email'])
			->whereDate($eDate)
			->whereStatus('IN', self::OPEN)
			->or(
				fn() => $this->whereUser('IN', $cUser),
				...($emails === [] ? [] : [fn() => $this->whereEmail('IN', $emails)])
			)
			->getCollection();

		$usersEnrolled = $cDateEnrollmentOpen->getColumnCollection('user')->getIds();
		$emailsEnrolled = array_map(mb_strtolower(...), array_values(array_filter($cDateEnrollmentOpen->getColumn('email'), fn(?string $email) => $email !== NULL)));

		$cDateEnrollment = new \Collection();

		foreach($cUser as $eUser) {

			// Sans ferme apportée, une ligne à titre personnel.
			$cStructure = $ccStructure->offsetExists($eUser['id']) ? $ccStructure[$eUser['id']] : new \Collection([new \structure\Structure()]);

			foreach($cStructure as $eStructure) {

				$member = $eUser['id'].'-'.($eStructure->empty() ? 0 : $eStructure['id']);

				$cDateEnrollment[$member] = new DateEnrollment([
					'member' => $member,
					'user' => new \user\User(),
					'firstName' => $eUser['firstName'],
					'lastName' => $eUser['lastName'],
					'email' => $eUser['email'],
					'structureName' => $eStructure->empty() ? NULL : $eStructure['name'],
					'enrolled' => (
						in_array($eUser['id'], $usersEnrolled) or
						($eUser['email'] !== NULL and in_array(mb_strtolower($eUser['email']), $emailsEnrolled, TRUE))
					),
				]);

			}

		}

		return $cDateEnrollment->sort(['firstName' => SORT_ASC, 'lastName' => SORT_ASC, 'structureName' => SORT_ASC]);

	}

	/**
	 * Les autres dates à venir de la formation d'une ligne, où l'équipe peut la déplacer
	 * (`move()`), avec leurs comptes, les lignes que la même personne y a (`cDateEnrollmentPerson`),
	 * ce qui ferme chacune au déplacement (`moveRefusal`, `getMoveRefusal()`) et ce dont l'équipe est
	 * avertie (`Date::getEnrollAlerts()`). Lu hors du verrou :
	 * `move()` relit tout sous le sien.
	 */
	public static function getMoveDates(DateEnrollment $e): \Collection {

		$e->expects(['structure', 'date' => ['course']]);

		$eCourse = $e['date']['course'];

		$cDate = DateLib::applyUpcoming(Date::model())
			->select(Date::getSelectionWithoutCourse())
			->whereCourse($eCourse)
			->whereId('!=', $e['date'])
			->sort(['startAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id')
			->setColumn('course', $eCourse);

		if($cDate->empty()) {
			return $cDate;
		}

		self::fillCounts($cDate);

		$cDateEnrollmentPerson = self::applyPerson(DateEnrollment::model(), $e)
			->select(self::getPropertiesPerson())
			->whereDate('IN', $cDate)
			->getCollection();

		$datesStructure = self::getStructureEnrolledDates($e['structure'], $e['user'], $cDate);

		foreach($cDate as $eDate) {

			$eDate['structureEnrolled'] = in_array($eDate['id'], $datesStructure, TRUE);
			$eDate['cDateEnrollmentPerson'] = $cDateEnrollmentPerson->find(fn(DateEnrollment $eDateEnrollmentPerson) => $eDateEnrollmentPerson['date']->is($eDate));
			$eDate['moveRefusal'] = self::getMoveRefusal($e, $eDate);

		}

		return $cDate;

	}

	/**
	 * La date choisie au panneau, lue comme une date de `getMoveDates()`, pour que son aperçu dise ce
	 * que `move()` fera.
	 */
	public static function fillMoveDate(DateEnrollment $e, Date $eDate): void {

		self::fillCounts(new \Collection([$eDate]));

		$eDate['cDateEnrollmentPerson'] = self::applyPerson(DateEnrollment::model(), $e)
			->select(self::getPropertiesPerson())
			->whereDate($eDate)
			->getCollection();

		$eDate['structureEnrolled'] = self::isStructureEnrolled($e['structure'], $e['user'], $eDate);
		$eDate['moveRefusal'] = self::getMoveRefusal($e, $eDate);

	}

	/**
	 * Ce qu'une ligne de la même personne laisse à la ligne déplacée qui la remplace
	 * (`moveDateEnrollment()`), et ce qui dit si elle peut partir.
	 */
	private static function getPropertiesPerson(): array {
		return array_merge(['id', 'date', 'user', 'status', 'conditionsAcceptedAt', 'viveaBlock', 'viveaCapped', 'price', 'paidAt'], self::getPropertiesPersonal());
	}

	/**
	 * Les lignes de la même personne : par son compte et par son adresse, chacune étant unique sur
	 * une date (`UNIQUE [user, date]` et `[email, date]`). Une ligne de compte ne porte pas toujours
	 * d'adresse, une ligne de la page publique jamais de compte.
	 */
	private static function applyPerson(DateEnrollmentModel $m, DateEnrollment $e): DateEnrollmentModel {

		$e->expects(['user', 'email']);

		if($e['user']->empty()) {
			return $m->whereEmail($e['email']);
		}

		if($e['email'] === NULL) {
			return $m->whereUser($e['user']);
		}

		return $m->or(
			fn() => $this->whereUser($e['user']),
			fn() => $this->whereEmail($e['email'])
		);

	}

	/**
	 * Pourquoi la ligne ne peut pas passer sur cette date, ou NULL. La date porte les lignes de la
	 * même personne (`cDateEnrollmentPerson`). Les règles sont celles de l'équipe qui ajoute une
	 * personne (`createByCommunity()`) :
	 * - `closed` : la date ne se tient plus, ou sa formation inscrit sur le site de l'organisme ;
	 * - `move.enrolled` : la personne y a une ligne ouverte, ou partie payer ;
	 * - `move.emailEnrolled` : une ligne annulée d'un autre compte porte la même adresse, et l'équipe ne
	 *   touche pas à la ligne d'un compte ;
	 * - `move.replacedPaid` : sa ligne annulée y est réglée, et ses ventes iraient à la ligne déplacée ;
	 * - `move.replacedRefunded` : sa ligne annulée y a été remboursée, et ses ventes iraient de même à
	 *   la ligne déplacée, qui porterait une vente payée puis remboursée. Le remboursement ne rouvre
	 *   donc pas la date ;
	 * - `move.structure` : une autre personne y est inscrite au nom de la même structure, sur une
	 *   formation réservée aux abonnés (`getStructureEnrolledDates()`, posé en `structureEnrolled`).
	 * Sinon une ligne annulée de la personne est remplacée par celle qui arrive (`move()`). Une date
	 * en pause ou pleine reçoit la ligne : l'équipe en est avertie (`Date::getEnrollAlerts()`).
	 */
	public static function getMoveRefusal(DateEnrollment $e, Date $eDate): ?string {

		$eDate->expects(['status', 'endAt', 'cDateEnrollmentPerson', 'structureEnrolled', 'course' => ['externalOnly']]);

		if(
			$eDate['status'] !== Date::PLANNED or
			$eDate->isPast() or
			$eDate['course']['externalOnly']
		) {
			return 'closed';
		}

		foreach($eDate['cDateEnrollmentPerson'] as $eDateEnrollmentPerson) {

			if($eDateEnrollmentPerson['status'] !== DateEnrollment::CANCELED) {
				return 'move.enrolled';
			}

			if(
				$eDateEnrollmentPerson['user']->notEmpty() and
				$eDateEnrollmentPerson['user']->is($e['user']) === FALSE
			) {
				return 'move.emailEnrolled';
			}

			$refusal = match(self::getPaymentState($eDateEnrollmentPerson)) {
				'paid' => 'move.replacedPaid',
				'refunded' => 'move.replacedRefunded',
				NULL => NULL
			};

			if($refusal !== NULL) {
				return $refusal;
			}

		}

		if($eDate['structureEnrolled']) {
			return 'move.structure';
		}

		return NULL;

	}

	/**
	 * Ce que la ligne a réglé, qui la retient sur sa date : NULL si rien, `paid` pour un règlement reçu
	 * ou une vente payée, `refunded` pour une place remboursée en entier. Une vente remboursée reste
	 * payée (`CommunityLib::hasPaidSale()`) : seul le remboursement de la ligne la distingue, que
	 * `CommunityLib::fillRefunded()` pose sur l'élément passé (`refundedAt`).
	 */
	public static function getPaymentState(DateEnrollment $e): ?string {

		$e->expects(['id', 'price', 'paidAt']);

		if($e->isPaid()) {
			return 'paid';
		}

		if(CommunityLib::hasPaidSale($e) === FALSE) {
			return NULL;
		}

		CommunityLib::fillRefunded(new \Collection([$e]));

		return $e->isRefunded() ? 'refunded' : 'paid';

	}

	/**
	 * Le statut VIVEA, posé par l'équipe quand VIVEA finance la date d'arrivée, et le prix d'une date
	 * que la personne paie, comme à l'ajout par l'équipe (`getPropertiesCreateByCommunity()`).
	 */
	public static function getPropertiesMove(): \Closure {

		return fn(DateEnrollment $e) => array_merge(
			$e->hasViveaQuestion() ? ['vivea', 'viveaAlready', 'viveaChanged'] : [],
			($e['date']['offer'] === Date::TRAINEE) ? ['price'] : []
		);

	}

	/**
	 * La ligne telle qu'elle arrivera sur la date, que le panneau montre et que `move()` écrit, sans
	 * rien écrire : la date quittée (`eDateFrom`), le statut VIVEA de la personne gardé là où VIVEA
	 * finance l'arrivée, non finançable quand les places VIVEA de l'arrivée sont prises, le prix de
	 * son statut, et ce que dira le panneau de la place quittée (`advancesWaiting`).
	 */
	public static function getMoveElement(DateEnrollment $e, Date $eDateTo): DateEnrollment {

		$e->expects(['status', 'vivea', 'subscribedAt', 'date' => ['course' => ['type', 'community']]]);

		$eDateEnrollment = clone $e;
		$eDateEnrollment['eDateFrom'] = $e['date'];
		$eDateEnrollment['date'] = $eDateTo;
		$eDateEnrollment['advancesWaiting'] = self::advancesWaiting($e);

		if($eDateEnrollment->hasViveaQuestion() === FALSE) {
			$eDateEnrollment['vivea'] = NULL;
		} else if(
			$eDateEnrollment['vivea'] === DateEnrollment::FARMER and
			$eDateTo->isViveaFull()
		) {
			// Le panneau pose alors `vivea` en non finançable (`getViveaFields()`) : l'aperçu et le
			// prix partent du statut que l'envoi postera.
			$eDateEnrollment['vivea'] = DateEnrollment::PUBLIC;
		}

		$eDateEnrollment['price'] = self::getPriceForNew($eDateTo, $eDateEnrollment['vivea'], $e['subscribedAt']);
		$eDateEnrollment['pricePublic'] = self::getPriceForNew($eDateTo, DateEnrollment::PUBLIC, $e['subscribedAt']);
		$eDateEnrollment['priceCustom'] = FALSE;

		return $eDateEnrollment;

	}

	/**
	 * L'e-mail que recevra la ligne déplacée, sur l'état que `move()` lui donnera. La ligne du panneau
	 * reçoit `priceCustom` tel que `move()` l'écrira : un prix posé par l'équipe ne suit plus le
	 * statut VIVEA quand le panneau se redessine.
	 */
	public static function getMovePreviewMail(DateEnrollment $e): array {

		$eDateEnrollment = clone $e;

		self::prepareMove($eDateEnrollment);

		$e['priceCustom'] = $eDateEnrollment['priceCustom'];

		return self::getPreviewMail(new \Collection([$eDateEnrollment]), 'moved');

	}

	/**
	 * La place libérée revient à qui attend sous les conditions où `cancel()` et `move()` appellent
	 * `advanceWaiting()`, et seulement si quelqu'un attend, avant la clôture des inscriptions.
	 */
	private static function advancesWaiting(DateEnrollment $e): bool {

		return (
			self::isWaitedFor($e) and
			self::isEnrollmentEnded($e['date']) === FALSE
		);

	}

	/**
	 * Quelqu'un attend la place de la ligne, qui irait à la liste d'attente sous les conditions où
	 * `cancel()` et `move()` appellent `advanceWaiting()`, clôture des inscriptions mise à part.
	 */
	private static function isWaitedFor(DateEnrollment $e): bool {

		$eDate = $e['date'];

		return (
			$eDate['course']->isTeam() === FALSE and
			in_array($e['status'], [DateEnrollment::REQUESTED, DateEnrollment::CONFIRMED], TRUE) and
			\structure\CommunityLib::getByStructure($eDate['course']['community'])['learningAdvanceWaiting'] and
			DateEnrollment::model()
				->whereDate($eDate)
				->whereStatus(DateEnrollment::WAITING)
				->exists()
		);

	}

	/**
	 * Les inscriptions de la date sont closes par le délai de sa formation, relu en base pour ce
	 * qu'annoncent les panneaux : les appelants tiennent la date sans la formation entière.
	 * L'écriture relit sous verrou (`isWaitingHeldForUpdate()`).
	 */
	private static function isEnrollmentEnded(Date $eDate): bool {

		$eDateRead = new DateModel()
			->select(['startAt', 'course' => ['type', 'externalOnly', 'enrollmentEndDays', 'community' => ['type', 'communityType']]])
			->whereId($eDate)
			->get();

		return (
			$eDateRead->notEmpty() and
			$eDateRead->isEnrollmentEnded()
		);

	}

	/**
	 * La liste d'attente retenue, relue sous le verrou de la date pour la place que
	 * `advanceWaiting()` donnerait : la formation se relit en `for-update`, comme dans
	 * `getClosedReason()`. Deux raisons la retiennent, la clôture par le délai (décidé le 2026-11-18)
	 * et la fin de la date, que le délai de 0 ne couvre pas : il laisse le premier jour ouvert
	 * jusqu'à minuit, quand la date finit avant. Les autres raisons de `getClosedReason()`, qui en
	 * rend une seule et dans son ordre, la laissent avancer : une date annulée avant son délai, en
	 * pause, ou d'une formation inscrite chez l'organisme.
	 */
	private static function isWaitingHeldForUpdate(Date $eDate): bool {

		$eDateLocked = new DateModel()
			->select(['startAt', 'endAt'])
			->whereId($eDate)
			->get();

		$eCourseLocked = new CourseModel()
			->select(['type', 'externalOnly', 'enrollmentEndDays', 'community' => ['type', 'communityType']])
			->whereId($eDate['course'])
			->getForUpdate();

		if(
			$eDateLocked->empty() or
			$eCourseLocked->empty()
		) {
			return FALSE;
		}

		$eDateLocked['course'] = $eCourseLocked;

		return (
			$eDateLocked->isEnrollmentEnded() or
			$eDateLocked->isPast()
		);

	}

	/**
	 * Ce que la date d'arrivée donne à la ligne : une place confirmée, comme toute place que donne
	 * l'équipe, et les envois de la date quittée remis à vide. Le lien de la visio se lit sur la date
	 * d'arrivée (`prepareLinkMailed()`).
	 */
	private static function prepareMove(DateEnrollment $e): void {

		$e['status'] = DateEnrollment::CONFIRMED;
		$e['confirmedAt'] = \Clock::datetime();
		$e['priceCustom'] = ($e['price'] !== self::getPriceForNew($e['date'], $e['vivea'], $e['subscribedAt']));
		$e['remindedAt'] = NULL;
		$e['mailedAt'] = NULL;
		$e['paymentMailedAt'] = NULL;

		self::prepareVivea($e);
		self::prepareLinkMailed($e, $e['date']);

	}

	/**
	 * L'équipe fait passer une ligne ouverte sur une autre date de la même formation (`$e`, la ligne
	 * de `getMoveElement()` construite par `getPropertiesMove()`). La même ligne change de date : son
	 * identité, son jeton, ses réponses, ses engagements et son suivi VIVEA la suivent ; sa place,
	 * son prix et ses envois se recalculent sur l'arrivée (`prepareMove()`). Un seul e-mail part à la
	 * personne (`moved`), et la place quittée suit la règle de l'annulation (`advanceWaiting()`).
	 *
	 * Les deux dates se verrouillent dans l'ordre de leur id, puis tout se relit sous les verrous :
	 * la ligne, ce qui ferme l'arrivée (`getMoveRefusal()`) et ses comptes. Une ligne annulée de la
	 * personne sur l'arrivée part sans e-mail après avoir versé ce qui manque à la ligne déplacée,
	 * comme au rattachement d'une ligne à un compte (`attachByUser()`) : les clés uniques de la date
	 * n'en admettent pas deux.
	 */
	public static function move(DateEnrollment $e): void {

		$e->expects(['eDateFrom', 'user', 'structure', 'email', 'vivea', 'subscribedAt', 'price', 'date' => ['offer', 'course' => ['type', 'community', 'checks']]]);

		$eDateFrom = $e['eDateFrom'];
		$eDateTo = $e['date'];
		$eStructureCommunity = \structure\StructureLib::getById($eDateTo['course']['community']);

		if(\user\ThrottleLib::isExceeded('learning-community-mail', $eStructureCommunity['id'], self::COMMUNITY_MAIL_MAX)) {
			DateEnrollment::fail('throttledCommunity');
			return;
		}

		if($eDateTo['offer'] !== Date::TRAINEE) {
			$e['price'] = self::getPriceForNew($eDateTo, $e['vivea'], $e['subscribedAt']);
		}

		if(self::acceptPriceOnline($e) === FALSE) {
			return;
		}

		DateEnrollment::model()->beginTransaction();

			// Deux déplacements croisés prennent les deux mêmes verrous dans le même ordre.
			foreach(($eDateFrom['id'] < $eDateTo['id']) ? [$eDateFrom, $eDateTo] : [$eDateTo, $eDateFrom] as $eDate) {
				DateLib::lock($eDate);
			}

			$eDateEnrollmentLocked = new DateEnrollmentModel()
				->select(['id', 'date', 'status', 'price', 'paidAt'])
				->whereId($e)
				->getForUpdate();

			if(
				$eDateEnrollmentLocked->empty() or
				$eDateEnrollmentLocked->isOpen() === FALSE or
				$eDateEnrollmentLocked['date']->is($eDateFrom) === FALSE
			) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail('changed');
				return;
			}

			// La ligne relue et non `$e`, qui porte déjà le prix de la date d'arrivée.
			$paymentState = self::getPaymentState($eDateEnrollmentLocked);

			if($paymentState !== NULL) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail(match($paymentState) {
					'paid' => 'move.paid',
					'refunded' => 'move.refunded'
				});
				return;
			}

			// Relue après les verrous, comme dans `getClosedReason()` : la date par une lecture simple,
			// la formation par une lecture verrouillante.
			$eDateToLocked = new DateModel()
				->select(['status', 'endAt'])
				->whereId($eDateTo)
				->get();

			if($eDateToLocked->empty()) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail('closed');
				return;
			}

			$eDateTo->merge($eDateToLocked);

			$eDateTo['course']->merge(new CourseModel()
				->select(['externalOnly'])
				->whereId($eDateTo['course'])
				->getForUpdate());

			self::countByDate($eDateTo);

			$eDateTo['cDateEnrollmentPerson'] = self::applyPerson(new DateEnrollmentModel(), $e)
				->select(self::getPropertiesPerson())
				->whereDate($eDateTo)
				->option('for-update')
				->getCollection();

			$eDateTo['structureEnrolled'] = self::isStructureEnrolled($e['structure'], $e['user'], $eDateTo);

			$refusal = self::getMoveRefusal($e, $eDateTo);

			if($refusal !== NULL) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail($refusal, wrapper: 'date');
				return;
			}

			if(
				$e['vivea'] === DateEnrollment::FARMER and
				$eDateTo->isViveaFull()
			) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail('noSeatVivea');
				return;
			}

			// La ligne quitte la réunion Zoom de sa date avant que l'e-mail du déplacement ne lise son
			// lien : un lien personnel ne fait entrer que dans la séance de la date où il a été créé.
			// Les lignes de la personne effacées à l'arrivée partent avec le leur.
			VisioLib::deleteZoomRegistrants(new \Collection([$e, ...$eDateTo['cDateEnrollmentPerson']]));

			foreach($eDateTo['cDateEnrollmentPerson'] as $eDateEnrollmentPerson) {
				self::moveDateEnrollment($eDateEnrollmentPerson, $e);
				CommunityLib::moveEnrollment($eDateEnrollmentPerson, $e);
				parent::delete($eDateEnrollmentPerson);
			}

			self::prepareMove($e);

			parent::update($e, ['date', 'status', 'confirmedAt', 'vivea', 'viveaUnsure', 'viveaAlready', 'viveaChanged', 'price', 'priceCustom', 'linkMailedAt', 'remindedAt', 'mailedAt', 'paymentMailedAt']);

			$eDateEnrollmentWritten = new DateEnrollmentModel()
				->select(DateEnrollment::getSelection())
				->whereId($e['id'])
				->get();

			$eDateEnrollmentWritten['eDateFrom'] = $eDateFrom;

			\user\ThrottleLib::hit('learning-community-mail', $eStructureCommunity['id'], self::COMMUNITY_MAIL_WINDOW);

			self::preparePaymentMailed($eDateEnrollmentWritten);

			self::send(self::getMails($eDateEnrollmentWritten, 'moved'));

			$eDateEnrollmentFrom = new DateEnrollment(['date' => $eDateFrom, 'status' => $eDateEnrollmentLocked['status']]);

			if(self::advancesWaiting($eDateEnrollmentFrom)) {
				self::advanceWaiting($eDateFrom);
			}

		DateEnrollment::model()->commit();

		// Après le commit : retirer un lien appelle Stripe. Le lien d'une place due vaut l'ancien prix,
		// la page de l'inscription en fera un neuf.
		if($eDateEnrollmentLocked->isDue()) {
			CommunityLib::cancelPayment($e);
		}

	}

	/**
	 * Ce qui retient le lien de paiement d'une place due : les envois du jour du réseau épuisés, ce
	 * que la place a déjà réglé (`getPaymentRefusal()`), un lien parti il y a moins d'une heure. Le
	 * suivi VIVEA le demande avant d'enregistrer, pour qu'un refus n'arrive pas sur un suivi déjà
	 * écrit, et `mailPayment()` le relit avant d'envoyer. La fenêtre d'une heure est celle de la
	 * condition de l'écriture de `mailPayment()`, lue ici sur la ligne chargée par la page.
	 */
	public static function getMailPaymentRefusal(DateEnrollment $e): ?string {

		$e->expects(['paymentMailedAt', 'date' => ['course' => ['community']]]);

		if(\user\ThrottleLib::isExceeded('learning-community-mail', $e['date']['course']['community']['id'], self::COMMUNITY_MAIL_MAX)) {
			return 'throttledCommunity';
		}

		$refusal = self::getPaymentRefusal($e);

		if($refusal !== NULL) {
			return $refusal;
		}

		if(
			$e['paymentMailedAt'] !== NULL and
			$e['paymentMailedAt'] >= date('Y-m-d H:i:s', \Clock::shift('-'.self::PAYMENT_MAIL_WINDOW.' seconds'))
		) {
			return 'paymentMailed';
		}

		return NULL;

	}

	/**
	 * Ce que la place due a déjà réglé, qui retient tout lien de paiement : `refunded`, réglée à son
	 * prix puis remboursée en entier, ou `paymentUnmatched`, une vente qui a reçu un paiement sans
	 * payer la place, dont le règlement se reprend sur la vente. L'état vient de `getPaymentState()`,
	 * où `paid` ne peut venir que d'une vente : les appelants ne lisent qu'une place due, sans
	 * paiement reçu sur la ligne.
	 */
	private static function getPaymentRefusal(DateEnrollment $e): ?string {

		return match(self::getPaymentState($e)) {
			'refunded' => 'refunded',
			'paid' => 'paymentUnmatched',
			NULL => NULL
		};

	}

	/**
	 * Une place due dont le lien de paiement ne part pas avec la place qu'on lui donne
	 * (`preparePaymentMailed()`), et dont l'e-mail ne demande pas le prix.
	 */
	private static function isPaymentHeld(DateEnrollment $e): bool {

		return (
			$e->isDue() and
			self::getPaymentRefusal($e) !== NULL
		);

	}

	/**
	 * L'équipe renvoie le lien de paiement d'une place due, sauf refus de `getMailPaymentRefusal()`,
	 * relu ici. Ces relectures ne tiennent aucun verrou : seule la date posée dans la condition de
	 * l'écriture garde la course, et deux clics n'envoient qu'un e-mail. Une ligne de compte venue
	 * sans jeton en reçoit un, la page de l'inscription étant celle où l'on paie.
	 */
	public static function mailPayment(DateEnrollment $e): void {

		$refusal = self::getMailPaymentRefusal($e);

		if($refusal !== NULL) {
			DateEnrollment::fail($refusal);
			return;
		}

		self::prepareToken($e);

		$e['paymentMailedAt'] = \Clock::datetime();

		$mailedBefore = new \Sql('NOW() - INTERVAL '.self::PAYMENT_MAIL_WINDOW.' SECOND');

		$affected = DateEnrollment::model()
			->select(['paymentMailedAt'])
			->or(
				fn() => $this->wherePaymentMailedAt(NULL),
				fn() => $this->wherePaymentMailedAt('<', $mailedBefore)
			)
			->update($e);

		if($affected === 0) {
			DateEnrollment::fail('paymentMailed');
			return;
		}

		\user\ThrottleLib::hit('learning-community-mail', $e['date']['course']['community']['id'], self::COMMUNITY_MAIL_WINDOW);

		self::send(self::getMails($e, 'paymentMailed'));

	}

	/**
	 * Une place due se paie depuis la page de son inscription, que seul un jeton ouvre : une ligne de
	 * compte, qui n'en a pas, en reçoit un avant l'e-mail qui le porte.
	 */
	private static function prepareToken(DateEnrollment $e): void {

		if($e['token'] !== NULL) {
			return;
		}

		$e['token'] = $e->getNewToken();

		$affected = DateEnrollment::model()
			->select(['token'])
			->whereToken(NULL)
			->update($e);

		// Un autre envoi l'a tiré entre-temps : c'est le sien que la page ouvre.
		if($affected === 0) {
			$e['token'] = DateEnrollment::model()
				->select(['token'])
				->whereId($e)
				->get()['token'];
		}

	}

	/**
	 * Une place donnée qui doit encore son prix : l'e-mail qui la donne porte le lien de paiement,
	 * par le jeton de la ligne, tiré pour une ligne de compte qui n'en a pas. Ce que la place a déjà
	 * réglé retient le lien (`isPaymentHeld()`), comme au renvoi. Les envois du jour du réseau et la
	 * fenêtre d'une heure de `getMailPaymentRefusal()` ne le retiennent pas : l'e-mail part avec la
	 * place, quoi qu'il arrive, et n'est pas un renvoi.
	 */
	private static function preparePaymentMailed(DateEnrollment $e): void {

		$e->expects(['token', 'price', 'paidAt']);

		if(
			$e->isDue() === FALSE or
			self::isPaymentHeld($e)
		) {
			return;
		}

		self::prepareToken($e);

		$e['paymentMailedAt'] = \Clock::datetime();

		DateEnrollment::model()
			->select(['paymentMailedAt'])
			->update($e);

	}

	/**
	 * La personne ajoutée par l'équipe accepte, sur la page de son inscription, les engagements et les
	 * conditions que le tunnel lui aurait fait cocher (`acceptCommit()`). L'heure se pose dans la
	 * condition de l'écriture : une seule acceptation compte.
	 */
	public static function commit(DateEnrollment $e): void {

		$affected = DateEnrollment::model()
			->select(['committedAt', 'conditionsAcceptedAt'])
			->whereCommittedAt(NULL)
			->whereStatus('IN', self::OPEN)
			->update($e);

		if($affected === 0) {
			DateEnrollment::fail('changed');
		}

	}

	/**
	 * Le lien de paiement d'une ligne qui part payer, créé après le commit : l'appel à Stripe ne se fait
	 * pas sous le verrou de la date. Sans lien, la ligne reste invisible et la purge l'efface.
	 */
	private static function preparePaymentUrl(DateEnrollment $e, DateEnrollment $eDateEnrollmentPaying): void {

		$e['paymentUrl'] = CommunityLib::getPaymentUrl($eDateEnrollmentPaying, NULL);

		if($e['paymentUrl'] !== NULL) {
			return;
		}

		// Une date remplie entre le verrou et le lien se dit telle ; tout autre échec dit que le
		// paiement ne répond pas.
		$eDate = DateLib::getById($e['date']['id']);
		self::fillCounts(new \Collection([$eDate]));

		DateEnrollment::fail(($eDate['seats'] !== NULL and $eDate['taken'] >= $eDate['seats']) ? 'full' : 'paymentUnavailable');

	}

	/**
	 * L'adresse où paie une place tenue qui doit encore son prix (`acceptPay()`). Elle a déjà sa
	 * place, donc seul le paiement peut manquer : NULL et le fail `paymentUnavailable`.
	 */
	public static function getPaymentUrl(DateEnrollment $e, string $redirectUrl): ?string {

		$paymentUrl = CommunityLib::getPaymentUrl($e, $redirectUrl);

		if($paymentUrl === NULL) {
			DateEnrollment::fail('paymentUnavailable');
		}

		return $paymentUrl;

	}

	/**
	 * Ce que doit une inscription qui arrive. Seule l'offre `Date::TRAINEE` fait payer la personne :
	 * finançable par VIVEA, elle ne paie rien en ligne ; au nom d'une structure dont l'abonnement a été
	 * reconnu à l'inscription (`$subscribedAt`, `getSubscribedAtForNew()`), elle paie le prix abonné,
	 * ou le prix « Autre public » quand le réseau l'a vidé depuis, au recalcul d'une ligne marquée ;
	 * sinon elle paie le prix « Autre public » de la date. Les autres offres laissent le prix vide,
	 * hors du paiement.
	 */
	public static function getPriceForNew(Date $eDate, ?string $vivea, ?string $subscribedAt): ?float {

		$eDate->expects(['offer']);

		if($eDate['offer'] !== Date::TRAINEE) {
			return NULL;
		}

		if($vivea === DateEnrollment::FARMER) {
			return 0.0;
		}

		if($subscribedAt !== NULL) {
			return $eDate->getPriceSubscribed() ?? $eDate->getPrice();
		}

		return $eDate->getPrice();

	}

	/**
	 * Ce que le formulaire public rappelle à une personne que l'envoi mènera au paiement de sa place
	 * (`createPublic()`) : le prix « Autre public » de la date (`paymentDue`) et le prix abonné
	 * (`paymentDueSubscribed`), chacun avec son détail au taux du réseau. NULL quand l'envoi ne mène
	 * pas au paiement : liste d'attente, rien à payer, ou aucune connexion qui encaisse. Le rappel se
	 * montre selon le statut VIVEA et la structure choisis (`LearningDate.changePaymentDue()`).
	 */
	public static function fillPaymentDue(DateEnrollment $e, string $status): void {

		$eDate = $e['date'];

		$e['paymentDue'] = NULL;
		$e['paymentDueSubscribed'] = NULL;

		if(
			$status === DateEnrollment::WAITING or
			CommunityLib::acceptOnlinePayment($e['eStructureCommunity']) === FALSE
		) {
			return;
		}

		$vatRate = \structure\CommunityLib::getLearningVatRate($e['eStructureCommunity']);

		$price = self::getPriceForNew($eDate, DateEnrollment::PUBLIC, NULL);

		if($price !== NULL and $price > 0.0) {
			$e['paymentDue'] = self::getPaymentDue($price, $vatRate);
		}

		// Le prix d'une inscription dont l'abonnement serait reconnu aujourd'hui, par la même règle que l'envoi.
		$priceSubscribed = self::getPriceForNew($eDate, DateEnrollment::PUBLIC, \Clock::date());

		if(
			$eDate->hasPriceSubscribed() and
			$priceSubscribed !== NULL and
			$priceSubscribed > 0.0
		) {
			$e['paymentDueSubscribed'] = self::getPaymentDue($priceSubscribed, $vatRate);
		}

	}

	/**
	 * Ce que le formulaire public rappelle à une personne qui réglera sa place directement au réseau
	 * (`DateEnrollment::getPriceOffline()`, la règle de l'écran qui suit l'envoi et des e-mails) : le
	 * prix de l'autre public (`paymentOffline`) et, sur une date qui en a un, le prix abonné
	 * (`paymentOfflineSubscribed`). NULL quand il n'y a rien à régler hors de Ouvretaferme, et pour une
	 * personne qui entre en liste d'attente, comme le rappel du paiement en ligne (`fillPaymentDue()`).
	 * Le rappel se montre selon le statut VIVEA et la structure choisis (`LearningDate.changePaymentDue()`).
	 */
	public static function fillPaymentOffline(DateEnrollment $e, string $status): void {

		$e['paymentOffline'] = NULL;
		$e['paymentOfflineSubscribed'] = NULL;

		if($status === DateEnrollment::WAITING) {
			return;
		}

		// La ligne que l'envoi écrira, au statut VIVEA que le rappel suppose : non finançable quand la date
		// pose la question, aucun sinon
		$eDateEnrollment = clone $e;
		$eDateEnrollment['vivea'] = $e->hasViveaQuestion() ? DateEnrollment::PUBLIC : NULL;
		$eDateEnrollment['price'] = NULL;
		$eDateEnrollment['priceCustom'] = FALSE;
		$eDateEnrollment['subscribedAt'] = NULL;

		$e['paymentOffline'] = $eDateEnrollment->getPriceOffline();

		if($e['date']->hasPriceSubscribed()) {
			$eDateEnrollment['subscribedAt'] = \Clock::date();
			$e['paymentOfflineSubscribed'] = $eDateEnrollment->getPriceOffline();
		}

	}

	/**
	 * Un prix toutes taxes comprises, avec son hors taxes et sa TVA au centime, tels que la vente de la
	 * place les écrira : le hors taxes arrondi d'abord à quatre décimales, comme le prix net de
	 * l'article (`selling\ItemLib::recalculateNetPricing()`), puis au centime, et la TVA par
	 * différence (`selling\SaleLib::getVatByRate()`), pour que les deux fassent toujours le prix.
	 *
	 * @return array{amountIncludingVat: float, amountExcludingVat: float, vat: float, vatRate: float}
	 */
	public static function getPaymentDue(float $amountIncludingVat, float $vatRate): array {

		$amountExcludingVat = round(round($amountIncludingVat / (1 + $vatRate / 100), 4), 2);

		return [
			'amountIncludingVat' => $amountIncludingVat,
			'amountExcludingVat' => $amountExcludingVat,
			'vat' => round($amountIncludingVat - $amountExcludingVat, 2),
			'vatRate' => $vatRate,
		];

	}

	/**
	 * Le jour où le prix abonné d'une formation (`Course::priceSubscribed`) est reconnu à une
	 * inscription faite au nom de `$eStructure` : aujourd'hui, si la structure tient ce jour une ligne
	 * d'abonnement Gestion ou Pilotage, payée, offerte par l'équipe ou à l'essai, sinon NULL. La
	 * gratuité de toutes les structures ne le donne pas (décidé le 2026-11-15), l'essai le donne
	 * (décidé le 2026-11-25). Lu une fois, à l'inscription ou à sa réouverture, jamais ensuite : un
	 * abonnement qui s'arrête ne retire pas le prix abonné, un abonnement pris après ne le donne pas.
	 * Une inscription à titre personnel, sans compte ou ajoutée par l'équipe n'a pas de structure,
	 * donc pas de prix abonné, et une date dont le prix abonné n'est pas plus bas que son « Autre
	 * public » n'a rien à reconnaître (`Date::hasPriceSubscribed()`).
	 */
	public static function getSubscribedAtForNew(Date $eDate, \structure\Structure $eStructure): ?string {

		if(
			$eStructure->empty() or
			$eDate->hasPriceSubscribed() === FALSE
		) {
			return NULL;
		}

		// La ligne se juge au jour des portes, que le cookie de date simulée déplace en dev
		// (`SubscriptionLib::getAccessDate()`) ; la marque porte le jour de l'inscription, qui ne se
		// recalcule jamais.
		return \structure\StructureLib::hasSubscribedFeature($eStructure, \structure\Structure::FEATURE_LEARNING_SUBSCRIBED) ? \Clock::date() : NULL;

	}

	/**
	 * Une inscription de la date, hors celles parties payer, porte un prix à payer : l'offre ne change
	 * plus (`Date::offer.enrolled`).
	 */
	public static function existsPricedByDate(Date $eDate): bool {

		return new DateEnrollmentModel()
			->whereDate($eDate)
			->whereStatus('!=', DateEnrollment::PAYING)
			->wherePrice('>', 0)
			->exists();

	}

	/**
	 * L'accusé de réception d'une ligne de la page publique, s'il n'en est pas parti un depuis une
	 * heure pour cette ligne, c'est-à-dire pour cette adresse et cette date. La date se pose dans la
	 * condition de l'écriture : deux envois simultanés sur la même ligne n'en font partir qu'un.
	 *
	 * L'accusé part aussi à l'adresse d'un compte existant pour une ligne sans compte, avec son lien :
	 * la page du jeton ne s'ouvre qu'à ce compte connecté (`getUserToAttach()`), son titulaire n'ayant
	 * rien demandé à une page où il ne s'est pas connecté (décidé le 2026-12-05).
	 */
	private static function sendReceived(DateEnrollment $e): void {

		$e->expects(['user', 'email']);

		$e['mailedAt'] = new \Sql('NOW()');

		// Lue hors des closures de `or()`, que le cadriciel lie au modèle : `self` y désignerait
		// `DateEnrollmentModel`.
		$mailedBefore = new \Sql('NOW() - INTERVAL '.self::PUBLIC_POST_WINDOW.' SECOND');

		$affected = DateEnrollment::model()
			->select(['mailedAt'])
			->or(
				fn() => $this->whereMailedAt(NULL),
				fn() => $this->whereMailedAt('<', $mailedBefore)
			)
			->update($e);

		if($affected > 0) {
			self::send(self::getMails($e, 'created'));
		}

	}

	/**
	 * Le compte à l'adresse d'une ligne sans compte, qui la reprendra à sa connexion
	 * (`attachByUser()`), vide pour une ligne d'un compte ou une adresse sans compte. La page du jeton
	 * ne s'ouvre qu'à lui, connecté : l'accusé lui parvient sans qu'il ait rien demandé
	 * (`sendReceived()`).
	 */
	public static function getUserToAttach(DateEnrollment $e): \user\User {

		$e->expects(['user', 'email']);

		if($e['user']->notEmpty()) {
			return new \user\User();
		}

		return \user\UserLib::getByEmail($e['email'], ['id']);

	}

	/**
	 * Une ligne d'un compte à cette adresse sur la date : celle qu'un compte a prise en se connectant
	 * (`attachByUser()`) garde l'adresse saisie, et la clé `[email, date]` refuserait une seconde
	 * ligne.
	 */
	private static function existsWithUserByEmail(Date $eDate, string $email): bool {

		return new DateEnrollmentModel()
			->whereEmail($email)
			->whereDate($eDate)
			->whereUser('!=', NULL)
			->exists();

	}

	/**
	 * Les lignes ouvertes sans compte d'une adresse sur les dates à venir d'un réseau, que borne
	 * `PUBLIC_OPEN_MAX`. Lues par l'index `[email, date]`, la citation bornant aux dates du réseau.
	 */
	private static function countOpenByEmail(string $email, \structure\Structure $eStructureCommunity): int {

		return new DateEnrollmentModel()
			->whereEmail($email)
			->whereUser(NULL)
			->whereStatus('IN', self::OPEN)
			->whereDate('IN', DateLib::applyPublicByCommunity(new DateModel(), $eStructureCommunity)
				->select('id')
				->getSql())
			->count();

	}

	/**
	 * Le réseau confirme une demande. La demande tenait déjà sa place (règle 1) : aucun compte à
	 * refaire, donc pas de verrou. L'état se lit dans la condition de l'écriture, qui ne touche rien
	 * si la ligne a changé entre-temps. Rend vrai quand l'e-mail de confirmation part : un compte
	 * fermé n'en reçoit pas (`getMails()`), et le message de l'équipe ne le promet pas.
	 */
	public static function confirm(DateEnrollment $e): bool {

		$e['status'] = DateEnrollment::CONFIRMED;
		$e['confirmedAt'] = new \Sql('NOW()');

		DateEnrollment::model()->beginTransaction();

			// La trace dépend du lien de la date : lue sous le verrou que prennent son envoi et son
			// changement, sinon la confirmation porterait un lien que personne n'a envoyé.
			DateLib::lock($e['date']);

			$e['date'] = DateLib::getById($e['date']['id']);

			self::prepareLinkMailed($e, $e['date']);

			$affected = DateEnrollment::model()
				->select(['status', 'confirmedAt', 'linkMailedAt'])
				->whereStatus(DateEnrollment::REQUESTED)
				->update($e);

			// Rien d'écrit : la ligne a changé d'état depuis que l'écran l'a montrée.
			if($affected === 0) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail('changed');
				return FALSE;
			}

			$mails = self::getMails($e, 'confirmed');

			self::send($mails);

		DateEnrollment::model()->commit();

		return ($mails !== []);

	}

	/**
	 * Le réseau donne une place à une personne en attente, même sur une date pleine, à sa charge
	 * comme à l'ajout (`Date::getEnrollAlerts()`) : une personne qui attend ne passe pas après une
	 * personne que l'équipe ajoute. Le plafond VIVEA se compte sous le verrou de la date, comme à
	 * l'inscription. Les personnes qui attendent n'empêchent pas ce geste, c'est lui qui les sert.
	 */
	public static function giveSeat(DateEnrollment $e): void {

		$e->expects(['date']);

		$eDate = $e['date'];

		DateEnrollment::model()->beginTransaction();

			// Même raison que dans `create()` : le verrou avant toute lecture.
			DateLib::lock($eDate);

			self::countByDate($eDate);

			// Relu sous le verrou : l'équipe a pu changer le statut depuis que l'écran a chargé la ligne
			// (`updateVivea()`), et c'est lui que le plafond compte.
			$vivea = new DateEnrollmentModel()
				->select(['vivea'])
				->whereId($e)
				->getForUpdate()['vivea'];

			if(
				$vivea === DateEnrollment::FARMER and
				$eDate->isViveaFull()
			) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail('noSeatVivea');
				return;
			}

			$e['status'] = DateEnrollment::CONFIRMED;
			$e['confirmedAt'] = new \Sql('NOW()');

			$e['date'] = DateLib::getById($eDate['id']);

			self::prepareLinkMailed($e, $e['date']);

			$affected = DateEnrollment::model()
				->select(['status', 'confirmedAt', 'linkMailedAt'])
				->whereStatus(DateEnrollment::WAITING)
				->update($e);

			// Rien d'écrit : la ligne a changé d'état depuis que l'écran l'a montrée.
			if($affected === 0) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail('changed');
				return;
			}

			self::preparePaymentMailed($e);

			self::send(self::getMails($e, 'seatGiven'));

		DateEnrollment::model()->commit();

	}

	/**
	 * Annule une ligne ouverte, par la personne (`USER`), par le réseau (`COMMUNITY`) ou avec sa date
	 * (`DATE`), et prévient la personne quand elle n'annule pas elle-même. La place libérée reste au
	 * réseau (règle 2), sauf quand le réseau de la formation la donne d'office
	 * (`structure\Community::learningAdvanceWaiting`) : une ligne qui tenait une place la rend alors aux
	 * personnes en attente (`advanceWaiting()`) ; jamais avec la date, qui n'a plus de place à donner,
	 * ni sur une formation de l'équipe, sans réseau.
	 *
	 * Le verrou de la date d'abord, comme dans `create()`, puis l'état relu sous lui : c'est l'état
	 * relu qui dit si une place se libère, le réseau ayant pu donner une place à la ligne depuis que
	 * l'écran l'a montrée. L'annulation avec la date tient déjà ce verrou (`DateLib::cancel()`).
	 */
	public static function cancel(DateEnrollment $e, string $canceledBy): void {

		$e->expects(['date' => ['course' => ['community']]]);

		$eDate = $e['date'];

		DateEnrollment::model()->beginTransaction();

			if($canceledBy !== DateEnrollment::DATE) {
				DateLib::lock($eDate);
			}

			$eDateEnrollmentLocked = new DateEnrollmentModel()
				->select(['status'])
				->whereId($e)
				->getForUpdate();

			// Rien à écrire : la ligne a changé d'état depuis que l'écran l'a montrée. L'annulation
			// avec la date passe sur ses lignes déjà annulées sans rien en dire.
			if(
				$eDateEnrollmentLocked->empty() or
				in_array($eDateEnrollmentLocked['status'], self::OPEN, TRUE) === FALSE
			) {

				DateEnrollment::model()->commit();

				if($canceledBy !== DateEnrollment::DATE) {
					DateEnrollment::fail('changed');
				}

				return;

			}

			// L'e-mail se rend sur l'état relu, avant l'écriture : seul l'état distingue une attente
			// d'une demande, qui gardent toutes deux `confirmedAt` vide (`DateEnrollment::isRequest()`).
			$e['status'] = $eDateEnrollmentLocked['status'];
			$e['canceledBy'] = $canceledBy;

			$mails = self::getMails($e, 'canceled');

			$e['status'] = DateEnrollment::CANCELED;
			$e['canceledAt'] = new \Sql('NOW()');

			DateEnrollment::model()
				->select(['status', 'canceledBy', 'canceledAt'])
				->update($e);

			// La date annulée emporte sa réunion Zoom, et avec elle tous les liens personnels
			// (`DateLib::cancel()`).
			if($canceledBy !== DateEnrollment::DATE) {
				VisioLib::deleteZoomRegistrants(new \Collection([$e]));
			}

			self::send($mails);

			if(
				$canceledBy !== DateEnrollment::DATE and
				$eDate['course']->isTeam() === FALSE and
				in_array($eDateEnrollmentLocked['status'], [DateEnrollment::REQUESTED, DateEnrollment::CONFIRMED], TRUE) and
				\structure\CommunityLib::getByStructure($eDate['course']['community'])['learningAdvanceWaiting']
			) {
				self::advanceWaiting($eDate);
			}

		DateEnrollment::model()->commit();

		// Après le commit : retirer un lien appelle Stripe.
		CommunityLib::cancelPayment($e);

	}

	/**
	 * Les places libres de la date vont aux personnes qui attendent, la plus ancienne d'abord, dans
	 * l'état qu'une inscription prendrait s'il restait une place : confirmée, ou à confirmer quand le
	 * réseau confirme (règle 3), une demande tenant déjà sa place (règle 1). Une demande qui doit son
	 * prix est confirmée par son paiement, comme une place due. Les places libres sont
	 * les places moins celles prises, et non `remaining`, qui vaut zéro dès que quelqu'un attend. Sans
	 * nombre de places, toutes avancent dans la limite des places finançables, que la file ne dépasse
	 * jamais pour une personne finançable. Chacune reçoit l'e-mail de son nouvel état, `seatGiven`
	 * confirmée, `seatRequested` à confirmer. Appelée sous le verrou de la date, qui fige les comptes
	 * et le nombre de places.
	 *
	 * Les lignes se verrouillent par leur id et leur statut VIVEA : la sélection entière verrouillerait
	 * aussi le compte et la structure de chaque ligne, que rien ici n'écrit.
	 *
	 * Une fois les inscriptions de la date closes par le délai de sa formation, ou la date finie, la
	 * place libérée ne va à personne, même si quelqu'un attend (décidé le 2026-11-18) : seule l'équipe
	 * la donne encore.
	 */
	private static function advanceWaiting(Date $eDate): void {

		if(self::isWaitingHeldForUpdate($eDate)) {
			return;
		}

		self::countByDate($eDate);

		if($eDate['waiting'] === 0) {
			return;
		}

		if($eDate['seats'] === NULL) {
			$free = NULL;
		} else {

			$free = $eDate['seats'] - $eDate['taken'];

			// Des places baissées sous le nombre de places prises (`setCounts()`) n'en laissent aucune.
			if($free <= 0) {
				return;
			}

		}

		$freeVivea = ($eDate['seatsVivea'] !== NULL and $eDate->hasViveaFunding()) ? $eDate['seatsVivea'] - $eDate['takenVivea'] : NULL;

		$cDateEnrollmentWaiting = new DateEnrollmentModel()
			->select(['id', 'vivea'])
			->whereDate($eDate)
			->whereStatus(DateEnrollment::WAITING)
			->sort(['requestedAt' => SORT_ASC, 'id' => SORT_ASC])
			->option('for-update')
			->getCollection();

		// Dans l'ordre de la file : une personne finançable au plafond reste en attente, et la suivante
		// non finançable passe. La borne des places s'applique donc après ce tri.
		$ids = [];

		foreach($cDateEnrollmentWaiting as $eDateEnrollmentWaiting) {

			if($free !== NULL and count($ids) >= $free) {
				break;
			}

			if($freeVivea !== NULL and $eDateEnrollmentWaiting['vivea'] === DateEnrollment::FARMER) {

				if($freeVivea <= 0) {
					continue;
				}

				$freeVivea--;

			}

			$ids[] = $eDateEnrollmentWaiting['id'];

		}

		if($ids === []) {
			return;
		}

		$confirm = \structure\CommunityLib::getByStructure($eDate['course']['community'])['learningConfirm'];
		$status = $confirm ? DateEnrollment::REQUESTED : DateEnrollment::CONFIRMED;

		$cDateEnrollment = new DateEnrollmentModel()
			->select(DateEnrollment::getSelection())
			->whereId('IN', $ids)
			->sort(['requestedAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		foreach($cDateEnrollment as $eDateEnrollment) {

			$eDateEnrollment['status'] = $status;
			$eDateEnrollment['confirmedAt'] = ($status === DateEnrollment::CONFIRMED) ? new \Sql('NOW()') : NULL;

			self::prepareLinkMailed($eDateEnrollment, $eDateEnrollment['date']);

			DateEnrollment::model()
				->select(['status', 'confirmedAt', 'linkMailedAt'])
				->whereStatus(DateEnrollment::WAITING)
				->update($eDateEnrollment);

			self::preparePaymentMailed($eDateEnrollment);

			self::send(self::getMails($eDateEnrollment, match($status) {
				DateEnrollment::CONFIRMED => 'seatGiven',
				DateEnrollment::REQUESTED => 'seatRequested',
			}));

		}

	}

	/**
	 * La date est annulée : toutes ses lignes encore ouvertes passent à « Annulée » avec leur date
	 * (`DATE`), et chacun reçoit l'e-mail qui l'annonce. Une ligne déjà annulée, par la personne ou
	 * à l'unité par le réseau, garde qui l'a annulée et quand. Appelée sous la transaction de
	 * `DateLib::cancel()`, après l'écriture de la date, qui en tient le verrou. Rend le nombre de
	 * lignes annulées.
	 */
	public static function cancelByDate(Date $eDate): int {

		// Une ligne partie payer n'a rien reçu ni rien à annuler : son lien ne se paie plus, et la purge
		// l'efface.
		$cDateEnrollmentPaying = DateEnrollment::model()
			->select(['id', 'status'])
			->whereDate($eDate)
			->whereStatus(DateEnrollment::PAYING)
			->getCollection();

		foreach($cDateEnrollmentPaying as $eDateEnrollmentPaying) {
			CommunityLib::cancelPayment($eDateEnrollmentPaying);
		}

		$cDateEnrollment = self::getOpenByDate($eDate);

		foreach($cDateEnrollment as $eDateEnrollment) {

			$eDateEnrollment['date'] = $eDate;

			self::cancel($eDateEnrollment, DateEnrollment::DATE);

		}

		return $cDateEnrollment->count();

	}

	/**
	 * Les lignes encore ouvertes d'une date : celles que son annulation annule, et dont le panneau
	 * d'annulation dit si l'une perd l'accès aux leçons.
	 */
	public static function getOpenByDate(Date $eDate): \Collection {

		return DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereDate($eDate)
			->whereStatus('IN', self::OPEN)
			->getCollection();

	}

	/**
	 * Annuler cette ligne retire-t-il au compte de la ligne l'accès aux leçons de la formation
	 * (`losesLessons`) ? C'est `Course::canReadLessons()` posé pour ce compte et non pour le compte
	 * connecté : l'e-mail et la confirmation partent pendant le geste d'un autre, l'équipe du réseau
	 * quand elle annule une ligne ou une date. Lot L10e, option A tranchée : l'accès
	 * suit la confirmation, et la règle est dite là où elle s'applique.
	 *
	 * La réponse se dérive de `readsCourse` (`fillReadsCourse()`, lot L10e-lien), posé sur les seules
	 * lignes confirmées. Vrai seulement si toutes ces conditions tiennent :
	 * - la ligne a un compte, et elle est confirmée au moment de l'annulation (`wasConfirmed()`) : une
	 *   demande ou une attente n'a jamais donné l'accès, même quand le compte a commencé la formation
	 *   par un autre droit (reprise R3) ;
	 * - le compte ne lira plus la fiche une fois la ligne annulée (`readsCourse` faux) ;
	 * - la formation a au moins une leçon : sans leçon, il n'y a rien à perdre, alors que le droit de
	 *   lire la fiche se perd comme ailleurs.
	 * Le test `DateEnrollmentLessons` compare cette réponse au droit réel, compte de la ligne connecté,
	 * avant et après l'annulation.
	 *
	 * Toutes les lignes sont de la formation `$eCourse` : la liste des inscrits la pose sur chacune
	 * de ses lignes.
	 */
	public static function fillLosesLessons(Course $eCourse, \Collection $cDateEnrollment): void {

		// Sans clone : la réponse se pose sur les lignes de l'appelant, pas sur des copies.
		self::fillReadsCourse($eCourse, $cDateEnrollment->find(fn(DateEnrollment $eDateEnrollment) => self::wasConfirmed($eDateEnrollment), clone: FALSE));

		self::fillLosesLessonsFromReading($eCourse, $cDateEnrollment);

	}

	/**
	 * Le compte de la ligne lira-t-il encore la fiche de la formation une fois cette ligne annulée
	 * (`readsCourse`), quel que soit l'état de la ligne ? C'est `Course::canRead()` posé pour ce
	 * compte, la date de la ligne retirée de ses dates confirmées. Le lien « Voir les autres dates »
	 * des e-mails d'annulation le suit : la fiche pour qui la lit encore, la page publique du réseau
	 * sinon, que la ligne annulée ait été confirmée ou seulement demandée (lot L10e-lien).
	 *
	 * Vrai si l'une de ces conditions tient :
	 * - il est de l'équipe du réseau (`Course::canWrite()`, lue sur ses adhésions comme
	 *   `MemberLib::getOnline()` les lit) ;
	 * - il a une autre ligne confirmée sur une autre date de la formation, passée comprise
	 *   (`hasConfirmed()`, la date de la ligne exclue : la réponse est la même avant et après
	 *   l'écriture), et la formation est datée.
	 * - la formation est retenue au catalogue public, qui l'ouvre à tous (lot L14) ;
	 * - il est de l'équipe de Ouvretaferme et la formation lui a été proposée (`Course::isDecider()`,
	 *   que `canDecide()` pose pour le compte connecté).
	 * `Course::isTeam()` est toujours faux sur une formation datée, et l'inscription aux leçons n'y
	 * ouvre rien : elle ne vaut droit de lecture que pour une formation en ligne, qui n'a pas de
	 * date, donc aucune ligne ici. Aucun partage non plus : une formation datée est d'un réseau, dont
	 * l'ouverture aux membres ne donne pas la lecture. Une ligne sans compte ne lit rien.
	 *
	 * Une requête par condition pour toute la liste, jamais une par ligne, et aucune quand aucune
	 * ligne n'a de compte.
	 */
	public static function fillReadsCourse(Course $eCourse, \Collection $cDateEnrollment): void {

		$eCourse->expects(['type', 'community', 'catalog']);

		$users = [];
		$usersDeciding = [];

		foreach($cDateEnrollment as $eDateEnrollment) {

			$eDateEnrollment['readsCourse'] = FALSE;

			if($eDateEnrollment['user']->notEmpty()) {

				$users[] = $eDateEnrollment['user']['id'];

				if(Course::isDecider($eDateEnrollment['user'])) {
					$usersDeciding[] = $eDateEnrollment['user']['id'];
				}

			}

		}

		if($users === []) {
			return;
		}

		$cDateEnrollmentOther = $eCourse->isDated()
			? DateEnrollment::model()
				->select(['user', 'date'])
				->whereUser('IN', $users)
				->whereStatus(DateEnrollment::CONFIRMED)
				->whereDate('IN', new DateModel()
					->select('id')
					->whereCourse($eCourse)
					->getSql())
				->getCollection()
			: new \Collection();

		$usersKeeping = self::getStaffUsers($eCourse['community'], $users);

		if(
			$eCourse['catalog'] === Course::ACCEPTED or
			$eCourse->acceptTutorial()
		) {
			$usersKeeping = $users;
		} else if($eCourse['catalog'] !== Course::PRIVATE) {
			$usersKeeping = array_merge($usersKeeping, $usersDeciding);
		}

		foreach($cDateEnrollment as $eDateEnrollment) {

			if($eDateEnrollment['user']->empty()) {
				continue;
			}

			$user = $eDateEnrollment['user']['id'];
			$date = $eDateEnrollment['date']['id'];

			$hasOther = $cDateEnrollmentOther->find(fn(DateEnrollment $eDateEnrollmentOther) => (
				$eDateEnrollmentOther['user']['id'] === $user and
				$eDateEnrollmentOther['date']['id'] !== $date
			))->notEmpty();

			$eDateEnrollment['readsCourse'] = (
				in_array($user, $usersKeeping, TRUE) or
				$hasOther
			);

		}

	}

	/**
	 * Une ligne à compte qui donnait l'accès : confirmée avant l'écriture ; après, l'e-mail lit une
	 * ligne annulée, dont `confirmedAt` dit ce qu'elle était (`DateEnrollment::isRequest()` :
	 * l'annulation le garde, la réouverture le repose selon le nouvel état, et aucun geste ne ramène
	 * une ligne confirmée en attente).
	 */
	private static function wasConfirmed(DateEnrollment $eDateEnrollment): bool {

		return (
			$eDateEnrollment['user']->notEmpty() and
			(
				$eDateEnrollment['status'] === DateEnrollment::CONFIRMED or
				(
					$eDateEnrollment['status'] === DateEnrollment::CANCELED and
					$eDateEnrollment->isRequest() === FALSE
				)
			)
		);

	}

	/**
	 * `losesLessons` posé d'après `readsCourse`, que l'appelant a posé au moins sur les lignes
	 * confirmées : la seule écriture de la règle, pour la liste des inscrits comme pour l'e-mail
	 * d'annulation. La lecture des leçons ne se paie que si une ligne perd la fiche.
	 */
	private static function fillLosesLessonsFromReading(Course $eCourse, \Collection $cDateEnrollment): void {

		$cDateEnrollmentLosing = $cDateEnrollment->find(fn(DateEnrollment $eDateEnrollment) => (
			self::wasConfirmed($eDateEnrollment) and
			$eDateEnrollment['readsCourse'] === FALSE
		), clone: FALSE);

		// Une formation en ligne n'a pas de date : une ligne confirmée n'y a jamais donné l'accès.
		$losesLessons = (
			$cDateEnrollmentLosing->notEmpty() and
			$eCourse->isDated() and
			ChapterLib::hasLessons($eCourse)
		);

		foreach($cDateEnrollment as $eDateEnrollment) {
			$eDateEnrollment['losesLessons'] = FALSE;
		}

		foreach($cDateEnrollmentLosing as $eDateEnrollment) {
			$eDateEnrollment['losesLessons'] = $losesLessons;
		}

	}

	/**
	 * La même question pour les lignes ouvertes d'une date, que son annulation annulerait :
	 * `losesLessons` est vrai sur la date si l'une d'elles perd l'accès. Le panneau d'annulation de
	 * la date le dit, sans nommer personne.
	 */
	public static function fillLosesLessonsByDate(Date $eDate): void {

		$eDate->expects(['course']);

		$cDateEnrollment = self::getOpenByDate($eDate);
		self::fillLosesLessons($eDate['course'], $cDateEnrollment);

		$eDate['losesLessons'] = $cDateEnrollment->find(fn(DateEnrollment $eDateEnrollment) => $eDateEnrollment['losesLessons'])->notEmpty();

	}

	/**
	 * La même question pour la ligne de la personne connectée sur chaque date d'une liste passée par
	 * `fillForCourse()`, toutes formations confondues : `fillLosesLessons()` ne prend que les lignes
	 * d'une formation, d'où un appel par formation. Seule une ligne confirmée en paie la lecture.
	 */
	public static function fillLosesLessonsByDates(\Collection $cDate): void {

		foreach($cDate->getColumnCollection('course', 'course') as $eCourse) {

			$cDateEnrollment = $cDate
				->find(fn(Date $eDate) => $eDate['course']['id'] === $eCourse['id'], clone: FALSE)
				->getColumnCollection('eDateEnrollment');

			self::fillLosesLessons($eCourse, $cDateEnrollment);

		}

	}

	/**
	 * La même question pour des lignes de formations différentes, celles de Mes formations
	 * (`getUpcomingByUser()`) : un appel de `fillLosesLessons()` par formation.
	 */
	public static function fillLosesLessonsByCourses(\Collection $cDateEnrollment): void {

		$cCourse = new \Collection();

		foreach($cDateEnrollment as $eDateEnrollment) {
			$cCourse[$eDateEnrollment['date']['course']['id']] = $eDateEnrollment['date']['course'];
		}

		foreach($cCourse as $eCourse) {

			self::fillLosesLessons($eCourse, $cDateEnrollment->find(fn(DateEnrollment $eDateEnrollment) => $eDateEnrollment['date']['course']['id'] === $eCourse['id'], clone: FALSE));

		}

	}

	/**
	 * La même question pour une seule ligne, que le panneau de la personne pose avant qu'elle
	 * n'annule. L'e-mail d'annulation pose en plus `readsCourse` sur sa ligne (`fillCanceled()`).
	 */
	public static function losesLessons(DateEnrollment $e): bool {

		$e->expects(['user', 'status', 'date' => ['course']]);

		self::fillLosesLessons($e['date']['course'], new \Collection([$e]));

		return $e['losesLessons'];

	}

	/**
	 * Parmi ces comptes, ceux de l'équipe du réseau : les adhésions présentes d'une structure active,
	 * lues comme `MemberLib::getOnline()` les lit pour `Course::canWrite()`.
	 *
	 * @param int[] $users
	 * @return int[]
	 */
	public static function getStaffUsers(\structure\Structure $eStructureCommunity, array $users): array {

		$cMember = \structure\Member::model()
			->select(\structure\Member::getSelection())
			->whereUser('IN', $users)
			->whereStructure($eStructureCommunity)
			->whereStructureStatus(\structure\Member::ACTIVE)
			->whereStatus(\structure\Member::IN)
			->getCollection();

		$staff = [];

		foreach($cMember as $eMember) {

			if($eMember->isStaff()) {
				$staff[] = $eMember['user']['id'];
			}

		}

		return $staff;

	}

	/**
	 * Pointe la personne présente : l'heure et qui l'a pointée. Les heures ne s'écrivent pas, elles
	 * suivent la durée de la date tant que l'équipe ne les corrige pas (`getAttendedMinutes()`).
	 */
	public static function attend(DateEnrollment $e): void {

		$e['attendedAt'] = \Clock::datetime();
		$e['attendedBy'] = \user\ConnectionLib::getOnline();

		self::update($e, ['attendedAt', 'attendedBy']);

	}

	/**
	 * Retire le pointage, et avec lui les heures corrigées : pointée de nouveau, la personne repart
	 * de la durée de la date.
	 */
	public static function unattend(DateEnrollment $e): void {

		$e['attendedAt'] = NULL;
		$e['attendedBy'] = new \user\User();
		$e['attendedMinutes'] = NULL;

		self::update($e, ['attendedAt', 'attendedBy', 'attendedMinutes']);

	}

	/**
	 * Ce que la suppression d'une formation écrit aux lignes encore ouvertes de ses dates à venir,
	 * rendu avant l'effacement, qui emporte ce que l'e-mail lit, et envoyé par `CourseLib::delete()`
	 * après son commit. Une date annulée a déjà écrit à ses lignes, que son annulation a toutes
	 * passées en CANCELED, hors de `OPEN`. Une date passée n'attend plus personne, comme le veut
	 * `Date::acceptCancel()`. Une ligne partie payer ne reçoit rien, comme à l'annulation d'une date.
	 * `CourseLib::delete()` tient le verrou de la formation, que toute inscription prend d'abord
	 * (`DateLib::lock()`).
	 *
	 * @return array<array{to: string, content: array}>
	 */
	public static function getCourseDeletedMails(Course $eCourse): array {

		$cDate = Date::model()
			->select(['id', 'endAt'])
			->whereCourse($eCourse)
			->getCollection()
			->find(fn(Date $eDate) => $eDate->isPast() === FALSE);

		if($cDate->empty()) {
			return [];
		}

		$cDateEnrollment = DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereDate('IN', $cDate)
			->whereStatus('IN', self::OPEN)
			->getCollection();

		$mails = [];

		foreach($cDateEnrollment as $eDateEnrollment) {
			$mails = array_merge($mails, self::getMails($eDateEnrollment, 'courseDeleted'));
		}

		return $mails;

	}

	/**
	 * Avec la formation, sans rien écrire à personne : `getCourseDeletedMails()` a rendu leurs
	 * e-mails avant. Appelée par
	 * `DateLib::deleteByCourse()`, sous la transaction de `CourseLib::delete()`. Rend les lignes dont
	 * le paiement se retire après le commit, l'appel à Stripe restant hors de la transaction
	 * (`cancelPaymentByLines()`) : celles parties payer, et celles qui doivent encore leur prix.
	 */
	public static function deleteByDate(Date $eDate): \Collection {

		$cDateEnrollment = DateEnrollment::model()
			->select(['id', 'status', 'price', 'paidAt'])
			->whereDate($eDate)
			->getCollection();

		$cDateEnrollmentPayment = $cDateEnrollment->find(fn(DateEnrollment $e) => $e->isPaying() or $e->isDue());

		foreach($cDateEnrollment as $eDateEnrollment) {
			EnrollmentAnswerLib::deleteByDateEnrollment($eDateEnrollment);
			ObjectiveAnswerLib::deleteByDateEnrollment($eDateEnrollment);
			parent::delete($eDateEnrollment);
		}

		return $cDateEnrollmentPayment;

	}

	/**
	 * Le paiement des lignes effacées avec leur formation ne se paie plus. Comme à la purge, la vente
	 * de l'abandon et le client créé pour elle partent avec une ligne partie payer ; une place due
	 * garde sa vente, seul son lien se retire.
	 */
	public static function cancelPaymentByLines(\Collection $cDateEnrollment): void {

		foreach($cDateEnrollment as $eDateEnrollment) {
			CommunityLib::cancelPayment($eDateEnrollment, delete: $eDateEnrollment->isPaying());
		}

	}

	/**
	 * La ligne du compte sur l'une des dates de chacune de ces formations, passées comprises,
	 * indexée par formation, avec le jour de sa date : sa place confirmée s'il en a une, sinon sa
	 * demande ou sa place en liste d'attente. C'est ce que la carte d'une formation datée d'un réseau
	 * dit de lui (`ShareLib::fillProposed()`).
	 */
	public static function getOpenByUserAndCourses(\user\User $eUser, \Collection $cCourse): \Collection {

		if($cCourse->empty()) {
			return new \Collection();
		}

		$cDateEnrollment = DateEnrollment::model()
			->select([
				'id', 'status',
				'date' => ['startAt'],
				'course' => new \Sql('m2.course', 'int')
			])
			->join(Date::model(), 'm1.date = m2.id')
			->where('m1.user', $eUser)
			->where('m1.status', 'IN', [DateEnrollment::REQUESTED, DateEnrollment::WAITING, DateEnrollment::CONFIRMED])
			->where('m2.course', 'IN', $cCourse)
			->getCollection();

		$cDateEnrollmentByCourse = new \Collection();

		foreach($cDateEnrollment as $eDateEnrollment) {

			$courseId = $eDateEnrollment['course'];

			if(
				$cDateEnrollmentByCourse->offsetExists($courseId) === FALSE or
				$eDateEnrollment['status'] === DateEnrollment::CONFIRMED
			) {
				$cDateEnrollmentByCourse[$courseId] = $eDateEnrollment;
			}

		}

		return $cDateEnrollmentByCourse;

	}

	/**
	 * Le réseau de la formation (`eCommunity`) sur chaque attente dont la date a clos ses
	 * inscriptions : la ligne dit alors si les places libérées lui revenaient d'office
	 * (`DateEnrollmentUi::getWaitingEnded()`). Un réseau vide sur les autres lignes, et une requête par
	 * réseau concerné, aucune dans le cas courant.
	 */
	public static function fillWaitingEnded(\Collection $cDateEnrollment): void {

		$communities = [];

		foreach($cDateEnrollment as $eDateEnrollment) {

			$eDate = $eDateEnrollment['date'];

			if(
				$eDateEnrollment['status'] === DateEnrollment::WAITING and
				$eDate->isEnrollmentEnded()
			) {
				$structureId = $eDate['course']['community']['id'];
				$communities[$structureId] ??= \structure\CommunityLib::getByStructure($eDate['course']['community']);
				$eDateEnrollment['eCommunity'] = $communities[$structureId];
			} else {
				$eDateEnrollment['eCommunity'] = new \structure\Community();
			}

		}

	}

	/**
	 * Les inscriptions encore ouvertes de la personne à des dates qui ne sont pas finies, toutes
	 * formations et tous réseaux confondus, la plus proche d'abord : la section « Mes inscriptions »
	 * de Mes formations, où elle peut les annuler (`DateEnrollment::acceptCancel()`, la même borne).
	 * `$withCanceled` y ajoute les annulées, qui restent dans la section jusqu'à la fin de leur date
	 * pour dire par qui et quand (`DateEnrollmentUi::getCanceledText()`). Chacune porte le réseau de
	 * sa formation (`eCommunity`), dont l'adresse mène à la page de l'inscription.
	 */
	public static function getUpcomingByUser(\user\User $eUser, bool $withCanceled = FALSE): \Collection {

		$cDateEnrollment = DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereUser($eUser)
			->whereStatus('IN', $withCanceled ? [...self::OPEN, DateEnrollment::CANCELED] : self::OPEN)
			->whereDate('IN', new DateModel()
				->select('id')
				->whereEndAt('>=', \Clock::datetime())
				->getSql())
			->getCollection();

		self::fillCommunity($cDateEnrollment);

		return $cDateEnrollment->sort(fn(DateEnrollment $e1, DateEnrollment $e2) => strcmp($e1['date']['startAt'], $e2['date']['startAt']));

	}

	/**
	 * Les questionnaires de satisfaction que la personne a reçus et auxquels elle peut encore
	 * répondre, pour le rappel de Mes formations, chacun avec le réseau de sa formation
	 * (`eCommunity`), dont l'adresse mène au questionnaire par le jeton de la ligne.
	 */
	public static function getSurveyOpenByUser(\user\User $eUser): \Collection {

		$cDateEnrollment = DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereUser($eUser)
			->whereSurveyMailedAt('>', date('Y-m-d H:i:s', strtotime(\Clock::datetime().' - '.Date::SURVEY_DAYS.' DAY')))
			->whereSurveyAnswered(FALSE)
			->getCollection()
			->find(fn(DateEnrollment $eDateEnrollment) => $eDateEnrollment->acceptAnswerSurvey());

		self::fillCommunity($cDateEnrollment);

		return $cDateEnrollment->sort(fn(DateEnrollment $e1, DateEnrollment $e2) => strcmp($e1['date']['startAt'], $e2['date']['startAt']));

	}

	/**
	 * Le réseau de la formation (`eCommunity`) sur chaque ligne, une requête par réseau.
	 */
	private static function fillCommunity(\Collection $cDateEnrollment): void {

		$communities = [];

		foreach($cDateEnrollment as $eDateEnrollment) {
			$structureId = $eDateEnrollment['date']['course']['community']['id'];
			$communities[$structureId] ??= \structure\CommunityLib::getByStructure($eDateEnrollment['date']['course']['community']);
			$eDateEnrollment['eCommunity'] = $communities[$structureId];
		}

	}

	/**
	 * Ce qui ferme chaque formation de `Course::hasChecks()` à la personne, par formation :
	 * `enrolled`, une ligne ouverte à une date à venir, `followed`, la formation déjà suivie
	 * (`getCoursesFollowedByUser()`), qui prime. Chacun s'inscrit pour lui-même (décidé le
	 * 2026-11-01) : l'inscription d'un autre membre de la même structure ne ferme rien. Une formation
	 * ouverte à la personne n'y figure pas. Deux requêtes au plus pour toutes les formations, aucune
	 * pour un visiteur ou hors de `Course::hasChecks()`.
	 *
	 * @return array [course => string]
	 */
	private static function getUserRefusals(\Collection $cCourse, \user\User $eUser): array {

		$cCourseChecked = $cCourse->find(fn(Course $eCourse) => $eCourse->hasChecks());

		if(
			$eUser->empty() or
			$cCourseChecked->empty()
		) {
			return [];
		}

		$coursesEnrolled = DateEnrollment::model()
			->join(Date::model(), 'm1.date = m2.id')
			->where('m1.user', $eUser)
			->where('m1.status', 'IN', self::OPEN)
			->where('m2.course', 'IN', $cCourseChecked)
			->where('m2.endAt >= NOW()')
			->getColumn(new \Sql('DISTINCT m2.course', 'int'));

		$refusals = array_fill_keys($coursesEnrolled, 'enrolled');

		foreach(self::getCoursesFollowedByUser($eUser) as $course) {
			if($cCourseChecked->offsetExists($course)) {
				$refusals[$course] = 'followed';
			}
		}

		return $refusals;

	}

	/**
	 * `getUserRefusals()` pour une formation : NULL quand elle est ouverte à la personne.
	 */
	public static function getUserRefusal(Course $eCourse, \user\User $eUser): ?string {
		return self::getUserRefusals(new \Collection([$eCourse['id'] => $eCourse]), $eUser)[$eCourse['id']] ?? NULL;
	}

	/**
	 * Les formations que la personne a déjà suivies, lues par l'unique `[user, date]`. Suivie veut
	 * dire confirmée à une date passée (décidé le 2026-10-31) : une demande, une place en liste
	 * d'attente ou une confirmation à venir laissent la formation se proposer, et une ligne annulée
	 * ne compte jamais. C'est la personne qui a suivi, et non sa structure (décidé le 2026-11-01).
	 *
	 * @return int[]
	 */
	public static function getCoursesFollowedByUser(\user\User $eUser): array {

		if($eUser->empty()) {
			return [];
		}

		return self::applyFollowed(DateEnrollment::model())
			->where('m1.user', $eUser)
			->getColumn(new \Sql('DISTINCT m2.course', 'int'));

	}

	private static function applyFollowed(DateEnrollmentModel $m): DateEnrollmentModel {

		return $m
			->join(Date::model(), 'm1.date = m2.id')
			->where('m1.status', DateEnrollment::CONFIRMED)
			->where('m2.endAt < NOW()');

	}

	/**
	 * La personne a-t-elle une inscription confirmée à l'une des dates de la formation, passées
	 * comprises ? C'est ce qui ouvre « Commencer la formation » sur une formation datée
	 * (`Enrollment::acceptCreate()`) : la fiche ne charge que les dates à venir, et la journée
	 * passée n'enlève pas l'accès aux leçons. Une date annulée a annulé ses lignes avec elle.
	 */
	public static function hasConfirmed(\user\User $eUser, Course $eCourse): bool {

		if($eUser->empty()) {
			return FALSE;
		}

		return DateEnrollment::model()
			->join(Date::model(), 'm1.date = m2.id')
			->where('m1.user', $eUser)
			->where('m1.status', DateEnrollment::CONFIRMED)
			->where('m2.course', $eCourse)
			->exists();

	}

	/**
	 * La personne est-elle confirmée à une date de la formation dont le réseau a ouvert le quiz ? Une
	 * seule suffit : inscrite à deux dates, elle passe dès que l'une l'ouvre. Une ligne annulée ne
	 * compte plus, même après un quiz réussi. C'est la question de `Lesson::canAnswer()`.
	 */
	public static function hasQuizOpened(\user\User $eUser, Course $eCourse): bool {

		if($eUser->empty()) {
			return FALSE;
		}

		return DateEnrollment::model()
			->join(Date::model(), 'm1.date = m2.id')
			->where('m1.user', $eUser)
			->where('m1.status', DateEnrollment::CONFIRMED)
			->where('m2.course', $eCourse)
			->where('m2.quizOpenedAt IS NOT NULL')
			->exists();

	}

	/**
	 * La personne a-t-elle, à une date de la formation, une demande qui attend la confirmation du
	 * réseau ou une place en liste d'attente : inscrite, elle n'est pas encore confirmée. Les dates
	 * se citent par `getSql()`, même base ; les lignes se lisent par la clé unique `[user, date]`.
	 */
	public static function hasUnconfirmed(\user\User $eUser, Course $eCourse): bool {

		if($eUser->empty()) {
			return FALSE;
		}

		return DateEnrollment::model()
			->whereUser($eUser)
			->whereDate('IN', new DateModel()
				->select('id')
				->whereCourse($eCourse)
				->getSql())
			->whereStatus('IN', [DateEnrollment::REQUESTED, DateEnrollment::WAITING])
			->exists();

	}

	/**
	 * Les inscriptions à qui le rappel part : confirmées, pas encore rappelées, confirmées depuis plus
	 * de 24 heures (la confirmation vient de leur écrire), à une date planifiée qui commence demain
	 * ou après-demain. Deux jours et non un : le passage d'une nuit manquée est rattrapé par celui
	 * de la nuit suivante. Jamais le jour même, où le rappel arriverait trop tard pour servir.
	 *
	 * Les dates se citent par l'index `startAt`, les lignes se lisent par `[date, status, requestedAt]`.
	 */
	public static function getRemindable(): \Collection {

		return self::applyRemindable(DateEnrollment::model(), new \Sql('NOW()'))
			->select(DateEnrollment::getSelection())
			->getCollection();

	}

	/**
	 * Les conditions du rappel, au passage `$at` du cron (`LearningSetting::REMIND_TIME`), écrites une
	 * seule fois pour `getRemindable()`, qui passe `NOW()`, et pour `isRemindAhead()`, qui passe le
	 * dernier passage où la ligne peut être rappelée.
	 */
	private static function applyRemindable(DateEnrollmentModel $mDateEnrollment, \Sql $at): DateEnrollmentModel {

		return $mDateEnrollment
			->whereDate('IN', self::applyLearning(new DateModel())
				->select('id')
				->whereStatus(Date::PLANNED)
				->whereStartAt('>=', new \Sql('DATE('.$at.') + INTERVAL '.LearningSetting::REMIND_FROM_DAYS.' DAY'))
				->whereStartAt('<', new \Sql('DATE('.$at.') + INTERVAL '.(LearningSetting::REMIND_TO_DAYS + 1).' DAY'))
				->getSql())
			->whereStatus(DateEnrollment::CONFIRMED)
			->whereRemindedAt(NULL)
			->whereConfirmedAt('<', new \Sql($at.' - INTERVAL '.LearningSetting::REMIND_CONFIRMED_DAYS.' DAY'));

	}

	/**
	 * Le rappel partira-t-il avant la date, pour que l'écran de retour du paiement l'annonce ? Jugé au
	 * dernier passage du cron qui peut le prendre, `REMIND_FROM_DAYS` jour avant la date à
	 * `REMIND_TIME`, encore à venir : la ligne doit alors être confirmée depuis assez longtemps, pas
	 * encore rappelée, et sa date planifiée, sur un réseau ouvert. Une ligne confirmée trop tard
	 * n'est jamais rappelée, et l'écran ne le promet pas, ni à une ligne sans adresse, que `remind()`
	 * marque rappelée sans e-mail. Au passage lui-même, la phrase peut manquer d'une seconde, jamais
	 * annoncer un rappel qui ne part pas (déduit).
	 */
	public static function isRemindAhead(DateEnrollment $e): bool {

		$e->expects(['id', 'user', 'email', 'date' => ['startAt']]);

		if($e->getEmail() === NULL) {
			return FALSE;
		}

		$at = new \Sql('TIMESTAMP(DATE('.DateEnrollment::model()->format($e['date']['startAt']).') - INTERVAL '.LearningSetting::REMIND_FROM_DAYS.' DAY, '.DateEnrollment::model()->format(LearningSetting::REMIND_TIME).')');

		return self::applyRemindable(DateEnrollment::model(), $at)
			->whereId($e)
			->where(new \Sql($at.' > NOW()'))
			->exists();

	}

	/**
	 * Le rappel d'avant la date, une fois par ligne : la date d'envoi se pose dans la condition de
	 * l'écriture, et l'e-mail ne part que si la ligne a été écrite. Une ligne par transaction : une
	 * chute n'emporte que la sienne, que le passage suivant reprend. Rend le nombre d'e-mails remis à
	 * `SendLib`, comme `\amap\DutyLib::remind()` : une place dont le compte est fermé est marquée
	 * rappelée sans e-mail, et le passage suivant ne la relit pas.
	 *
	 * Le rappel d'une personne qui n'a pas reçu le lien, qu'il reste à poser ou à envoyer
	 * (`DateEnrollment::isLinkAwaited()`), part quand même, en disant que le lien suit
	 * (`DateEnrollmentUi::getFacts()`) : il ne révèle pas un lien que le réseau n'a pas envoyé.
	 */
	public static function remind(): int {

		$sent = 0;

		foreach(self::getRemindable() as $eDateEnrollment) {

			$eDateEnrollment['remindedAt'] = new \Sql('NOW()');

			DateEnrollment::model()->beginTransaction();

				$affected = DateEnrollment::model()
					->select(['remindedAt'])
					->whereRemindedAt(NULL)
					->update($eDateEnrollment);

				if($affected === 0) {
					DateEnrollment::model()->commit();
					continue;
				}

				$mails = self::getMails($eDateEnrollment, 'reminded');

				self::send($mails);

			DateEnrollment::model()->commit();

			$sent += count($mails);

		}

		return $sent;

	}

	/**
	 * Le lien de la visio part aux lignes que `DateLib::sendLink()` a retenues sous son verrou : la
	 * trace de chacune se pose avant son e-mail, dont le gabarit la lit, et c'est à partir de là
	 * que la personne le lit sur la fiche. Une ligne sans lien à lui donner, faute de lien personnel
	 * sur une date qui a une réunion Zoom (`VisioLib::fillVisioLink()`), ne reçoit rien et garde sa
	 * trace vide. Rend le nombre d'e-mails partis.
	 */
	public static function sendLinked(\Collection $cDateEnrollment): int {

		$sent = 0;

		VisioLib::fillVisioLink($cDateEnrollment);

		// Le même périmètre que `getLinkRecipients()` : un blocage ne retient que sur une date financée.
		$dateIdsVivea = [];

		foreach($cDateEnrollment as $eDateEnrollment) {

			if($eDateEnrollment['date']->hasViveaFunding()) {
				$dateIdsVivea[] = $eDateEnrollment['date']['id'];
			}

		}

		foreach($cDateEnrollment as $eDateEnrollment) {

			// Une place due attend son paiement : le lien part avec lui (`synchronizePaid()`).
			if(
				$eDateEnrollment->isDue() or
				$eDateEnrollment['visioLink'] === NULL
			) {
				continue;
			}

			$eDateEnrollment['linkMailedAt'] = \Clock::datetime();

			$affected = DateEnrollment::model()
				->select(['linkMailedAt'])
				->whereLinkMailedAt(NULL)
				->whereViveaBlock(NULL, if: in_array($eDateEnrollment['date']['id'], $dateIdsVivea))
				->update($eDateEnrollment);

			if($affected === 0) {
				continue;
			}

			$mails = self::getMails($eDateEnrollment, 'linkMailed');

			self::send($mails);

			$sent += count($mails);

		}

		return $sent;

	}

	/**
	 * Les lignes à qui le lien de la visio de ces dates peut partir : les confirmées qui ont une
	 * adresse, qui ne l'ont pas reçu et que VIVEA ne bloque pas. Un compte fermé garde sa place
	 * confirmée et n'a plus d'adresse (`DateEnrollment::getEmail()`), rien ne lui part. L'envoi
	 * (`DateLib::sendLink()`) et le nombre que l'écran annonce (`fillLinkRecipients()`) lisent cette
	 * seule liste.
	 */
	public static function getLinkRecipients(\Collection $cDate): \Collection {

		$dateIdsVivea = $cDate->find(fn(Date $eDate) => $eDate->hasViveaFunding())->getIds();

		// Le financement retiré, plus rien ne se pointe dans l'extranet VIVEA : le blocage ne retient plus.
		return DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereDate('IN', $cDate)
			->whereStatus(DateEnrollment::CONFIRMED)
			->whereLinkMailedAt(NULL)
			->getCollection()
			->find(fn(DateEnrollment $eDateEnrollment) => (
				$eDateEnrollment->getEmail() !== NULL and
				$eDateEnrollment->isDue() === FALSE and
				(
					$eDateEnrollment['viveaBlock'] === NULL or
					in_array($eDateEnrollment['date']['id'], $dateIdsVivea) === FALSE
				)
			));

	}

	/**
	 * Ce que le panneau d'envoi d'une date VIVEA liste : les personnes qui peuvent recevoir le lien,
	 * et celles que VIVEA bloque, sous les cases, qui l'attendent sans pouvoir être cochées.
	 */
	public static function fillLinkPanel(Date $eDate): void {

		$eDate['cDateEnrollmentRecipient'] = self::getLinkRecipients(new \Collection([$eDate]));

		$eDate['cDateEnrollmentBlocked'] = DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereDate($eDate)
			->whereStatus(DateEnrollment::CONFIRMED)
			->whereLinkMailedAt(NULL)
			->whereViveaBlock('!=', NULL)
			->getCollection()
			->find(fn(DateEnrollment $eDateEnrollment) => $eDateEnrollment->isDue() === FALSE);

	}

	/**
	 * La trace de lecture du lien à l'écriture d'une place confirmée. Hors VIVEA, une personne
	 * confirmée après l'envoi reçoit le lien avec sa confirmation. Sur une date que VIVEA finance, elle
	 * attend d'être cochée à l'envoi, quoi qu'il soit déjà parti. L'appelant tient le verrou de la
	 * date : la date se relit ici, celle qu'il a en main pouvant précéder le verrou.
	 *
	 * Sur une date qui a une réunion Zoom, la confirmation ne porte le lien que si l'inscription a
	 * déjà son lien personnel : il se crée par un appel réseau, qui n'a pas sa place dans la
	 * transaction de l'appelant. Sans lui, la personne l'attend, et l'envoi suivant de l'équipe le
	 * lui crée (`DateLib::sendLink()`).
	 */
	private static function prepareLinkMailed(DateEnrollment $e, Date $eDateLocked): void {

		$eDate = DateLib::getById($eDateLocked['id']);

		$e['linkMailedAt'] = (
			$e['status'] === DateEnrollment::CONFIRMED and
			$e->isDue() === FALSE and
			$eDate->isLinkMailed() and
			$eDate->hasViveaFunding() === FALSE and
			self::hasVisioLink($e, $eDate)
		) ? \Clock::datetime() : NULL;

	}

	private static function hasVisioLink(DateEnrollment $e, Date $eDate): bool {

		// Une ligne neuve n'a pas encore d'identifiant, donc pas de lien personnel.
		$eDateEnrollmentLink = new DateEnrollment(['id' => $e->exists() ? $e['id'] : NULL, 'date' => $eDate]);

		VisioLib::fillVisioLink(new \Collection([$eDateEnrollmentLink]));

		return ($eDateEnrollmentLink['visioLink'] !== NULL);

	}

	/**
	 * Les deux questions VIVEA ne s'écrivent que sur le chemin qui les pose : une valeur postée à la
	 * main hors de ce chemin ne reste pas.
	 */
	private static function prepareVivea(DateEnrollment $e): void {

		if($e['vivea'] !== DateEnrollment::FARMER) {
			$e['viveaUnsure'] = FALSE;
			$e['viveaAlready'] = NULL;
		}

		if($e['viveaAlready'] !== TRUE) {
			$e['viveaChanged'] = NULL;
		}

	}

	/**
	 * Le panneau du suivi VIVEA. Le statut ne s'y pose que sur une date que VIVEA finance : il reste
	 * vide ailleurs, et `required` y refuserait d'enregistrer, donc de lever un blocage.
	 */
	public static function getPropertiesVivea(): \Closure {

		return fn(DateEnrollment $e) => array_merge(
			$e->hasViveaQuestion() ? ['vivea'] : [],
			['viveaBlock', 'viveaCapped'],
			$e->acceptUpdatePrice() ? ['price'] : []
		);

	}

	/**
	 * L'équipe complète et corrige l'inscription (`dateEnrollment:doUpdatePersonal`) : seuls les champs
	 * postés de sa liste s'écrivent, sur la ligne et jamais sur le compte, dont le téléphone peut
	 * recevoir un code de connexion. Sous le verrou de la date, la ligne relue doit être celle que le
	 * panneau montrait (`DateEnrollment::getPersonalFingerprint()`) et rester ouverte à l'équipe
	 * (`acceptUpdatePersonal()`), sinon rien ne s'écrit (`changed`). Un champ que l'inscription exige,
	 * rempli en base, ne se vide pas (`getPersonalKept()`) ; vide, il peut le rester, et la fiche le
	 * signale.
	 */
	public static function updatePersonal(DateEnrollment $e, array $properties, ?string $fingerprint): void {

		$e->expects(['date']);

		DateEnrollment::model()->beginTransaction();

			// Le verrou de la date d'abord, comme toute écriture d'une inscription (`create()`), puis la
			// ligne, puis ce qui la ferme : une annulation, un déplacement ou un compte fermé passés
			// depuis l'ouverture du panneau se lisent ici.
			DateLib::lock($e['date']);

			$eDateEnrollmentLocked = new DateEnrollmentModel()
				->select(DateEnrollment::getSelection())
				->whereId($e)
				->getForUpdate();

			if($eDateEnrollmentLocked['date']->is($e['date']) === FALSE) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail('changed');
				return;
			}

			$eDateEnrollmentLocked['date'] = $e['date'];
			$eDateEnrollmentLocked['date']['status'] = Date::model()
				->select('status')
				->whereId($e['date'])
				->get()['status'];

			if(
				$eDateEnrollmentLocked->acceptUpdatePersonal() === FALSE or
				$eDateEnrollmentLocked->getPersonalFingerprint() !== $fingerprint
			) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail('changed');
				return;
			}

			// Ce qui ne se vide plus se juge sur le statut posté (`getPersonalKept()`), et sur la ligne
			// relue : un champ rempli en base, posté vide.
			$eDateEnrollmentPosted = clone $eDateEnrollmentLocked;

			if(in_array('trainee', $properties, TRUE)) {
				$eDateEnrollmentPosted['trainee'] = $e['trainee'];
			}

			$propertiesEmptied = array_filter($eDateEnrollmentPosted->getPersonalKept(), function(string $property) use($e, $eDateEnrollmentLocked, $properties): bool {

				$column = ($property === 'deliveryAddress') ? 'deliveryCity' : $property;

				return (
					in_array($property, $properties, TRUE) and
					$e[$column] === NULL and
					$eDateEnrollmentLocked[$column] !== NULL
				);

			});

			if($propertiesEmptied !== []) {

				DateEnrollment::model()->commit();

				foreach($propertiesEmptied as $property) {
					DateEnrollment::fail($property.'.kept');
				}

				return;

			}

			$columns = [];

			foreach($properties as $property) {
				$columns = array_merge($columns, ($property === 'deliveryAddress') ? ['deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity'] : [$property]);
			}

			if($columns !== []) {
				DateEnrollment::model()
					->select($columns)
					->update($e);
			}

		DateEnrollment::model()->commit();

	}

	/**
	 * L'équipe corrige le statut d'une personne, sous le verrou de la date : le retour en finançable
	 * se refuse quand la ligne tient une place et que les places finançables sont prises. En non
	 * finançable, le blocage et le plafond n'ont plus d'objet, et l'un retiendrait son lien
	 * alors qu'elle paie. Revenue en finançable, ses réponses restent vides : l'équipe corrige un
	 * statut sans reposer les questions d'inscription, que personne ne relit pour décider. Sur une
	 * date que la personne paie, le panneau poste aussi le prix, qui devient celui de l'équipe
	 * (`priceCustom`) dès qu'il diffère de celui du statut.
	 */
	public static function updateVivea(DateEnrollment $e, array $properties): void {

		$e->expects(['date', 'vivea']);

		$pricePosted = in_array('price', $properties, TRUE);

		if(
			$pricePosted and
			self::acceptPriceOnline($e) === FALSE
		) {
			return;
		}

		DateEnrollment::model()->beginTransaction();

			// Même raison que dans `create()` : le verrou avant toute lecture.
			DateLib::lock($e['date']);

			self::countByDate($e['date']);

			$eDateEnrollmentLocked = new DateEnrollmentModel()
				->select(['status', 'vivea', 'price', 'priceCustom', 'paidAt', 'subscribedAt'])
				->whereId($e)
				->getForUpdate();

			// Une annulation passée depuis que le panneau s'est ouvert, celle de la date comprise, qui
			// annule ses lignes : un blocage posé ici survivrait à une réouverture.
			if($eDateEnrollmentLocked['status'] === DateEnrollment::CANCELED) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail('changed');
				return;
			}

			if(
				$e['vivea'] === DateEnrollment::FARMER and
				$eDateEnrollmentLocked['vivea'] !== DateEnrollment::FARMER and
				$eDateEnrollmentLocked['status'] !== DateEnrollment::WAITING and
				$e['date']->isViveaFull()
			) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail('vivea.fullTeam');
				return;
			}

			if(in_array('vivea', $properties, TRUE)) {

				if($e['vivea'] === DateEnrollment::PUBLIC) {
					$e['viveaBlock'] = NULL;
					$e['viveaCapped'] = FALSE;
				}

				// Le statut posé ici est celui que l'équipe a vérifié : le doute de la personne est levé.
				$e['viveaUnsure'] = FALSE;

				self::prepareVivea($e);

				$properties = array_merge($properties, ['viveaUnsure', 'viveaAlready', 'viveaChanged']);

				// Le prix suit le statut, sauf posé par l'équipe ou déjà réglé. Le panneau qui le montre
				// le poste, et c'est alors celui de l'équipe.
				if(
					$pricePosted === FALSE and
					$eDateEnrollmentLocked['priceCustom'] === FALSE and
					$eDateEnrollmentLocked['paidAt'] === NULL
				) {
					$e['price'] = self::getPriceForNew($e['date'], $e['vivea'], $eDateEnrollmentLocked['subscribedAt']);
					$properties[] = 'price';
				}

			}

			if(in_array('price', $properties, TRUE)) {

				// Réglée depuis que le panneau s'est ouvert : le montant d'un règlement ne se réécrit pas.
				if($eDateEnrollmentLocked['paidAt'] !== NULL) {
					DateEnrollment::model()->commit();
					DateEnrollment::fail('changed');
					return;
				}

				if($pricePosted) {
					$e['priceCustom'] = ($e['price'] !== self::getPriceForNew($e['date'], $e['vivea'], $eDateEnrollmentLocked['subscribedAt']));
					$properties[] = 'priceCustom';
				}

			}

			self::update($e, $properties);

		DateEnrollment::model()->commit();

		// Après le commit, l'appel à Stripe hors de la transaction : le lien parti portait l'ancien
		// montant.
		if(
			in_array('price', $properties, TRUE) and
			$e['price'] !== $eDateEnrollmentLocked['price']
		) {
			CommunityLib::cancelPayment($e);
		}

	}

	/**
	 * Le prix d'une place posé par l'équipe, qui ne suit plus le statut (`priceCustom`). Le lien de
	 * paiement déjà parti portait l'ancien montant : il se retire après le commit, l'appel à Stripe
	 * restant hors de la transaction, et le prochain paiement en crée un au nouveau prix.
	 */
	/**
	 * Un prix au-dessus de 0 se paie en ligne : sans paiement ouvert pour le réseau, le lien envoyé
	 * mènerait à une page qui ne peut pas encaisser. L'appel lit la connexion, hors de tout verrou.
	 */
	private static function acceptPriceOnline(DateEnrollment $e): bool {

		$e->expects(['price', 'date' => ['course' => ['community']]]);

		if(
			$e['price'] !== NULL and
			$e['price'] > 0 and
			CommunityLib::acceptOnlinePayment(\structure\StructureLib::getById($e['date']['course']['community'])) === FALSE
		) {
			DateEnrollment::fail('price.online');
			return FALSE;
		}

		return TRUE;

	}

	public static function updatePrice(DateEnrollment $e): void {

		$e->expects(['date', 'price']);

		if(self::acceptPriceOnline($e) === FALSE) {
			return;
		}

		DateEnrollment::model()->beginTransaction();

			$eDateEnrollmentLocked = new DateEnrollmentModel()
				->select(['status', 'paidAt'])
				->whereId($e)
				->getForUpdate();

			// Réglée ou annulée depuis que le panneau s'est ouvert : le montant d'un règlement ne se
			// réécrit pas.
			if(
				$eDateEnrollmentLocked['paidAt'] !== NULL or
				in_array($eDateEnrollmentLocked['status'], self::OPEN, TRUE) === FALSE
			) {
				DateEnrollment::model()->commit();
				DateEnrollment::fail('changed');
				return;
			}

			$e['priceCustom'] = TRUE;

			self::update($e, ['price', 'priceCustom']);

		DateEnrollment::model()->commit();

		CommunityLib::cancelPayment($e);

	}

	/**
	 * Un lien changé ou effacé n'est plus celui que les personnes ont reçu : aucune ne le lit plus, et
	 * le panneau d'envoi les propose toutes. Un tableau, car l'écriture porte sur toutes les lignes
	 * de la date, et `select()` n'en écrit qu'une. Sous la transaction de `DateLib::update()`.
	 */
	public static function clearLinkMailed(Date $eDate): void {

		DateEnrollment::model()
			->whereDate($eDate)
			->whereLinkMailedAt('!=', NULL)
			->update(['linkMailedAt' => NULL]);

	}

	/**
	 * Demande à la personne son attestation MSA. La trace se pose dans la condition de l'écriture :
	 * deux gestes simultanés n'envoient qu'un e-mail.
	 */
	public static function mailAttestation(DateEnrollment $e): void {

		$e['viveaAttestationMailedAt'] = \Clock::datetime();

		$limit = date('Y-m-d H:i:s', \Clock::shift(LearningSetting::VIVEA_ATTESTATION_FROM));

		DateEnrollment::model()->beginTransaction();

			$affected = DateEnrollment::model()
				->select(['viveaAttestationMailedAt'])
				->or(
					fn() => $this->whereViveaAttestationMailedAt(NULL),
					fn() => $this->whereViveaAttestationMailedAt('<=', $limit)
				)
				->update($e);

			if($affected > 0) {
				self::send(self::getMails($e, 'attestationAsked'));
			}

		DateEnrollment::model()->commit();

		if($affected === 0) {
			DateEnrollment::fail('attestationRecent');
		}

	}

	/**
	 * L'adresse d'inscription de chaque date (`publicUrl`), que sa roue copie : vide quand la date
	 * est passée ou annulée, ou quand elle s'inscrit sur le site de l'organisme.
	 */
	public static function fillPublicUrl(Course $eCourse, \Collection $cDate): void {

		// Une formation sans date ne lit pas son réseau.
		if($cDate->empty()) {
			return;
		}

		$eCommunity = $eCourse['community']->community();

		foreach($cDate as $eDate) {
			$eDate['publicUrl'] = $eDate->hasPublicEnrollment() ? DatePublicUi::urlDate($eCommunity, $eDate) : '';
		}

	}

	/**
	 * Le nombre de personnes à qui le lien de la visio partirait, sur chaque date (`linkRecipients`) :
	 * `Date::acceptSendLink()` le juge, le panneau de l'envoi le chiffre. Une personne qui n'aura pas
	 * de lien Zoom tant que son adresse est celle d'une autre (`VisioLib::getSameEmailIds()`) n'y
	 * compte pas : l'envoi, qui la signale, ne se redemande pas pour elle. Les invités de la
	 * formation qui attendent leur lien Zoom se comptent à part (`linkGuests`,
	 * `VisioLib::fillZoomGuests()`) : ils ne sont pas des personnes confirmées.
	 */
	public static function fillLinkRecipients(\Collection $cDate): void {

		if($cDate->empty()) {
			return;
		}

		$sameEmailIds = VisioLib::getSameEmailIds($cDate);

		$cDateEnrollment = self::getLinkRecipients($cDate)->find(fn(DateEnrollment $eDateEnrollment) => in_array($eDateEnrollment['id'], $sameEmailIds, TRUE) === FALSE);

		foreach($cDate as $eDate) {
			$eDate['linkRecipients'] = $cDateEnrollment->find(fn(DateEnrollment $eDateEnrollment) => $eDateEnrollment['date']['id'] === $eDate['id'])->count();
		}

		VisioLib::fillZoomGuests($cDate);

	}

	/**
	 * Les places d'un compte qui délivrent une attestation de présence, dans l'ordre des jours : une
	 * par date pointée d'une formation sans leçon, pour la fiche (lot L8f).
	 */
	public static function getPresenceByCourse(Course $eCourse, \user\User $eUser): \Collection {

		$cDateEnrollment = self::getAttendedByCourse($eCourse, new \Collection([$eUser]));

		self::fillLessons($cDateEnrollment);

		return $cDateEnrollment->find(fn(DateEnrollment $eDateEnrollment) => $eDateEnrollment->acceptPresenceAttestation());

	}

	/**
	 * Pose `lessons` sur la formation de la date de chaque place, ce qu'attend
	 * `DateEnrollment::acceptPresenceAttestation()` : une requête groupée pour toutes les formations
	 * de la collection. La fiche, la page à jeton, la route de l'attestation et son rendu PDF
	 * l'appellent sur leurs places avant de juger.
	 */
	public static function fillLessons(\Collection $cDateEnrollment): void {

		$lessons = self::countLessons(array_unique($cDateEnrollment->makeArray(fn(DateEnrollment $e) => $e['date']['course']['id'])));

		foreach($cDateEnrollment as $eDateEnrollment) {
			$eDateEnrollment['date']['course']['lessons'] = $lessons[$eDateEnrollment['date']['course']['id']] ?? 0;
		}

	}

	/**
	 * Le nombre de leçons par formation, une formation sans leçon absente du tableau.
	 *
	 * @param int[] $courses
	 * @return array<int, int>
	 */
	private static function countLessons(array $courses): array {

		if($courses === []) {
			return [];
		}

		return Lesson::model()
			->select([
				'course',
				'count' => new \Sql('COUNT(*)', 'int')
			])
			->whereCourse('IN', $courses)
			->group('course')
			->getCollection(index: 'course')
			->makeArray(fn(Lesson $eLesson) => $eLesson['count'], preserveKeys: TRUE);

	}

	/**
	 * Ce que la liste des inscrits d'une date dit des attestations de présence (lot L8f), lu sur ses
	 * places déjà chargées (`getByDate()`) :
	 * - `course.lessons`, sur la date et sur la date de chaque place, une seule formation pour toutes ;
	 * - `attestationRecipients` : les places qui attendent la leur
	 *   (`DateEnrollment::isAttestationAwaited()`), que `Date::acceptSendAttestations()` juge et que
	 *   le panneau de l'envoi chiffre ;
	 * - `attestationMailed` et `attestationMailedAt` : les places pointées qui l'ont reçue, et le
	 *   dernier envoi, que la ligne de présence écrit.
	 */
	public static function fillAttestationRecipients(Date $eDate, \Collection $cDateEnrollment): void {

		$lessons = self::countLessons([$eDate['course']['id']])[$eDate['course']['id']] ?? 0;

		$eDate['course']['lessons'] = $lessons;

		foreach($cDateEnrollment as $eDateEnrollment) {
			$eDateEnrollment['date']['course']['lessons'] = $lessons;
		}

		$cDateEnrollmentMailed = $cDateEnrollment->find(fn(DateEnrollment $e) => $e->hasPresenceAttestation() and $e['attestationMailedAt'] !== NULL);

		$eDate['attestationRecipients'] = $cDateEnrollment->find(fn(DateEnrollment $e) => $e->isAttestationAwaited())->count();
		$eDate['attestationMailed'] = $cDateEnrollmentMailed->count();
		$eDate['attestationMailedAt'] = $cDateEnrollmentMailed->empty() ? NULL : max($cDateEnrollmentMailed->getColumn('attestationMailedAt'));

	}

	/**
	 * Les attestations de présence d'une date partent par e-mail (lot L8f), une fois par place, dans
	 * la forme d'`invite()` : la date d'envoi se pose dans la condition de l'écriture, l'e-mail ne part
	 * que si la ligne a été écrite, une transaction par place. Deux gestes simultanés n'envoient
	 * donc qu'une fois. Une place qui lève défait la sienne et arrête la boucle : les places d'avant
	 * restent envoyées, celles d'après partent au geste suivant. La condition reprend aussi la
	 * confirmation et le pointage, qu'un dépointage entre la lecture et l'écriture aurait retirés.
	 * Rend le nombre d'attestations parties.
	 */
	public static function sendAttestations(Date $eDate): int {

		$cDateEnrollment = self::getByDate($eDate);

		self::fillLessons($cDateEnrollment);

		$sent = 0;

		foreach($cDateEnrollment as $eDateEnrollment) {

			if($eDateEnrollment->isAttestationAwaited() === FALSE) {
				continue;
			}

			$eDateEnrollment['attestationMailedAt'] = new \Sql('NOW()');

			DateEnrollment::model()->beginTransaction();

				$affected = DateEnrollment::model()
					->select(['attestationMailedAt'])
					->whereAttestationMailedAt(NULL)
					->whereStatus(DateEnrollment::CONFIRMED)
					->where('attendedAt IS NOT NULL')
					->update($eDateEnrollment);

				if($affected === 0) {
					DateEnrollment::model()->commit();
					continue;
				}

				self::send(self::getMails($eDateEnrollment, 'attestationMailed'));

			DateEnrollment::model()->commit();

			$sent++;

		}

		return $sent;

	}

	/**
	 * Le jour de début de la date a changé : le rappel parti annonçait l'ancien, il repart pour le
	 * nouveau. Appelée sous la transaction de `DateLib::update()`.
	 */
	public static function resetRemindedByDate(Date $eDate): void {

		// Un tableau de valeurs et non un élément : un élément porteur d'un id réduirait l'écriture à
		// sa seule ligne (`Module::getUpdateCondition()`).
		DateEnrollment::model()
			->whereDate($eDate)
			->update(['remindedAt' => NULL]);

	}

	/**
	 * Les places à qui l'invitation à donner son avis part (lot L15c, Q2) : confirmées, pas encore
	 * invitées, d'une date planifiée terminée hier ou avant-hier. Deux jours et non un, comme le
	 * rappel : le passage d'une nuit manquée est rattrapé par celui de la nuit suivante.
	 *
	 * Balaie toute la base : seul le cron l'appelle, jamais un test ni une recette en dev, où une ligne
	 * à l'adresse d'un compte de `MailSetting::$devSendOnly` recevrait l'e-mail pour de vrai.
	 */
	public static function getReviewable(): \Collection {

		return self::filterReviewable(
			self::applyReviewable(DateEnrollment::model())->getCollection()
		);

	}

	/**
	 * La même condition, bornée aux lignes données : la forme que les tests appellent.
	 */
	public static function getReviewableAmong(\Collection $cDateEnrollment): \Collection {

		if($cDateEnrollment->empty()) {
			return new \Collection();
		}

		return self::filterReviewable(
			self::applyReviewable(DateEnrollment::model())
				->whereId('IN', $cDateEnrollment)
				->getCollection()
		);

	}

	/**
	 * Les dates se citent par l'index `startAt`, borné à trente jours, une date durant au plus
	 * quelques jours ; `endAt`, sans index, ne trie que ce reste. Les lignes se lisent par
	 * `[date, status, requestedAt]`.
	 */
	private static function applyReviewable(DateEnrollmentModel $mDateEnrollment): DateEnrollmentModel {

		return $mDateEnrollment
			->select(DateEnrollment::getSelection())
			->whereDate('IN', self::applyLearning(new DateModel())
				->select('id')
				->whereStatus(Date::PLANNED)
				->whereStartAt('>=', new \Sql('CURDATE() - INTERVAL 30 DAY'))
				->whereStartAt('<', new \Sql('CURDATE()'))
				->whereEndAt('>=', new \Sql('CURDATE() - INTERVAL 2 DAY'))
				->whereEndAt('<', new \Sql('CURDATE()'))
				->getSql())
			->whereStatus(DateEnrollment::CONFIRMED)
			->whereReviewMailedAt(NULL);

	}

	/**
	 * Les dates des formations ouvertes, pour les crons qui balaient toute la base : celles des groupes
	 * qui acceptent les formations par leur type et leur interrupteur
	 * (`CourseLib::applyCommunityLearning()`), et parmi elles, tant que les formations ne sont pas
	 * ouvertes à tous, celles des structures de `LearningSetting::STRUCTURE_BETA`. Les formations de
	 * l'équipe, sans structure, ne restent que dans le premier cas. La requête des dates étant
	 * elle-même citée sous `s`, les formations prennent le préfixe `t` et l'interrupteur `u`.
	 */
	private static function applyLearning(DateModel $mDate): DateModel {

		$mCourse = CourseLib::applyCommunityLearning(new CourseModel(), 't', 'u')
			->select('id');

		if(LearningSetting::$active === FALSE) {
			$mCourse->whereCommunity('IN', LearningSetting::STRUCTURE_BETA);
		}

		return $mDate->whereCourse('IN', $mCourse->getSql('t'));

	}

	/**
	 * Ce que la requête ne dit pas sans citer une troisième table : la formation au catalogue public,
	 * une adresse où écrire (un compte fermé n'en a plus), aucun avis déjà donné par la personne,
	 * depuis la fiche ou par une autre place, et un compte qui n'écrit pas la formation. Les deux
	 * derniers se lisent sur l'avis à écrire par le lien, que l'invitation ouvre : elle ne mène jamais
	 * à une page qui refuse.
	 */
	private static function filterReviewable(\Collection $cDateEnrollment): \Collection {

		return $cDateEnrollment->find(function(DateEnrollment $eDateEnrollment) {

			if(
				$eDateEnrollment['date']['course']->isInCatalog() === FALSE or
				$eDateEnrollment->getEmail() === NULL
			) {
				return FALSE;
			}

			$eReview = ReviewLib::getCreateElementByDateEnrollment($eDateEnrollment);

			return (
				$eReview['eReviewExisting']->empty() and
				$eReview->canCreateByLink()
			);

		});

	}

	/**
	 * L'invitation, une fois par ligne, dans la forme de `remind()` : la date d'envoi se pose dans la
	 * condition de l'écriture, l'e-mail ne part que si la ligne a été écrite, une ligne par
	 * transaction. Rend le nombre d'invitations parties.
	 */
	public static function invite(\Collection $cDateEnrollment): int {

		$invited = 0;

		foreach($cDateEnrollment as $eDateEnrollment) {

			$eDateEnrollment['reviewMailedAt'] = new \Sql('NOW()');

			DateEnrollment::model()->beginTransaction();

				$affected = DateEnrollment::model()
					->select(['reviewMailedAt'])
					->whereReviewMailedAt(NULL)
					->update($eDateEnrollment);

				if($affected === 0) {
					DateEnrollment::model()->commit();
					continue;
				}

				self::send(self::getMails($eDateEnrollment, 'reviewInvited'));

			DateEnrollment::model()->commit();

			$invited++;

		}

		return $invited;

	}

	/**
	 * L'e-mail d'ouverture du quiz, à chaque personne confirmée de la date au moment de l'ouverture.
	 * Une personne confirmée ensuite n'en reçoit pas : l'e-mail de sa confirmation la mène à la
	 * formation, où le quiz est ouvert. Appelée sous la transaction de `DateLib::openQuiz()`. Rend
	 * le nombre d'e-mails partis.
	 */
	public static function sendQuizOpened(Date $eDate): int {

		$eDate->expects(['eLessonQuiz' => ['questions', 'needed']]);

		$cDateEnrollment = DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereDate($eDate)
			->whereStatus(DateEnrollment::CONFIRMED)
			->getCollection();

		$sent = 0;

		foreach($cDateEnrollment as $eDateEnrollment) {

			$eDateEnrollment['date'] = $eDate;

			$mails = self::getMails($eDateEnrollment, 'quizOpened');

			self::send($mails);

			$sent += count($mails);

		}

		return $sent;

	}

	/**
	 * Le questionnaire de satisfaction, à chaque personne confirmée de la date au moment de l'envoi,
	 * qui n'en recevra pas d'autre : une personne confirmée ensuite n'en reçoit pas. Le lien porte le
	 * jeton de la ligne, tiré pour une ligne de compte qui n'en a pas, et la ligne garde le jour de
	 * l'envoi, seule une ligne qui l'a reçu pouvant répondre. Appelée sous la transaction de
	 * `DateLib::sendSurvey()`. Rend le nombre d'e-mails partis.
	 */
	public static function sendSurvey(Date $eDate): int {

		$eDate->expects(['surveyMailedAt', 'surveyQuestions']);

		$cDateEnrollment = DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereDate($eDate)
			->whereStatus(DateEnrollment::CONFIRMED)
			->getCollection();

		$sent = 0;

		foreach($cDateEnrollment as $eDateEnrollment) {

			$eDateEnrollment['date'] = $eDate;

			self::prepareToken($eDateEnrollment);

			$eDateEnrollment['surveyMailedAt'] = $eDate['surveyMailedAt'];

			DateEnrollment::model()
				->select(['surveyMailedAt'])
				->update($eDateEnrollment);

			$mails = self::getMails($eDateEnrollment, 'surveyMailed');

			self::send($mails);

			$sent += count($mails);

		}

		return $sent;

	}

	/**
	 * Les personnes confirmées, comme `sendSurvey()`, avant l'envoi : `surveyQuestions` est posé par
	 * la page.
	 */
	public static function getSurveyPreviewMail(Date $eDate): array {

		$cDateEnrollment = DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereDate($eDate)
			->whereStatus(DateEnrollment::CONFIRMED)
			->getCollection();

		foreach($cDateEnrollment as $eDateEnrollment) {
			$eDateEnrollment['date'] = $eDate;
		}

		return self::getPreviewMail($cDateEnrollment, 'surveyMailed');

	}

	/**
	 * Un compte existe-t-il à l'adresse de la ligne (`accountExists`) : celui de la ligne, ou pour une
	 * ligne sans compte celui qui la reprendra à sa connexion. L'e-mail et l'écran qui suit l'envoi
	 * ne proposent alors pas d'en créer un.
	 */
	public static function fillAccount(DateEnrollment $e): void {

		$e['accountExists'] = (
			$e['user']->notEmpty() or
			\user\UserLib::getByEmail($e['email'], ['id'])->notEmpty()
		);

	}

	/**
	 * Un compte fermé ne laisse aux réseaux ni son téléphone, ni sa date de naissance, ni son sexe, ni
	 * son adresse : la copie que chaque inscription en garde se vide avec lui, comme son adresse
	 * e-mail cesse d'être lue (`getEmail()`). Les réponses aux questions restent au réseau.
	 */
	public static function dropPersonalByUser(\user\User $eUser): void {

		$cDateEnrollment = DateEnrollment::model()
			->select('id')
			->whereUser($eUser)
			->getCollection();

		foreach($cDateEnrollment as $eDateEnrollment) {

			// Une liste à part : `getPropertiesPersonal()` entre dans le formulaire d'inscription, qui
			// rendrait alors un blocage postable par la personne.
			$propertiesVivea = ['viveaAlready', 'viveaChanged', 'viveaBlock', 'viveaAttestationMailedAt'];

			$eDateEnrollment->merge(array_fill_keys(self::getPropertiesPersonal(), NULL));
			$eDateEnrollment->merge(array_fill_keys($propertiesVivea, NULL));
			$eDateEnrollment['viveaCapped'] = FALSE;

			self::update($eDateEnrollment, array_merge(self::getPropertiesPersonal(), $propertiesVivea, ['viveaCapped']));

		}

	}

	/**
	 * Rattache au compte qui se connecte les lignes sans compte faites à son adresse sur la page
	 * publique (lot L10c, arbitrage 1 a : toute connexion, adresse vérifiée ou non, comme
	 * `selling\UserObserverLib::signUpCreate()` rattache les clients ; le retrait tient à l'appel dans
	 * `UserObserverLib`). La saisie reste sur la ligne, le compte se lit
	 * d'abord (`DateEnrollment::getName()`).
	 *
	 * Quand le compte a déjà sa ligne sur la date, une seule reste (arbitrage 4) : l'ouverte ; si les
	 * deux le sont, celle dont l'état vaut le plus (`CONFIRMED` > `REQUESTED` > `WAITING`), à
	 * égalité celle du compte, qui garde son rang d'attente ; si les deux sont annulées, celle du
	 * compte. L'autre est supprimée, sans e-mail : c'est la même personne.
	 *
	 * Les avis donnés par ces lignes prennent le compte, et suivent la ligne gardée (lot L15c,
	 * `ReviewLib::attachByUser()`).
	 */
	public static function attachByUser(\user\User $eUser): void {

		$eUser->expects(['id', 'email']);

		$properties = array_merge(['id', 'date', 'status', 'conditionsAcceptedAt', 'linkMailedAt', 'viveaBlock', 'viveaCapped', 'price', 'priceCustom', 'paidAt', 'paymentMailedAt'], self::getPropertiesPersonal());

		$cDateEnrollment = DateEnrollment::model()
			->select($properties)
			->whereEmail($eUser['email'])
			->whereUser(NULL)
			->getCollection();

		if($cDateEnrollment->empty()) {
			return;
		}

		$cDateEnrollmentAccount = DateEnrollment::model()
			->select($properties)
			->whereUser($eUser)
			->whereDate('IN', $cDateEnrollment->getColumnCollection('date'))
			->getCollection(index: 'date');

		DateEnrollment::model()->beginTransaction();

			ReviewLib::attachByUser($eUser, $cDateEnrollment);

			foreach($cDateEnrollment as $eDateEnrollment) {

				$date = $eDateEnrollment['date']['id'];

				if($cDateEnrollmentAccount->offsetExists($date)) {

					$eDateEnrollmentAccount = $cDateEnrollmentAccount[$date];

					// L'avis porté par la ligne écartée passe sur la ligne gardée avant qu'elle ne parte.
					if(self::getRank($eDateEnrollment) <= self::getRank($eDateEnrollmentAccount)) {
						self::moveDateEnrollment($eDateEnrollment, $eDateEnrollmentAccount);
						CommunityLib::moveEnrollment($eDateEnrollment, $eDateEnrollmentAccount);
						self::moveVisioLink($eDateEnrollment, $eDateEnrollmentAccount);
						parent::delete($eDateEnrollment);
						continue;
					}

					// La clé `[user, date]` n'admet pas deux lignes du compte : celle qu'on écarte part
					// avant que l'autre ne prenne le compte.
					self::moveDateEnrollment($eDateEnrollmentAccount, $eDateEnrollment);
					CommunityLib::moveEnrollment($eDateEnrollmentAccount, $eDateEnrollment);
					self::moveVisioLink($eDateEnrollmentAccount, $eDateEnrollment);
					parent::delete($eDateEnrollmentAccount);

				}

				$eDateEnrollment['user'] = $eUser;

				DateEnrollment::model()
					->select(['user'])
					->update($eDateEnrollment);

			}

		DateEnrollment::model()->commit();

	}

	/**
	 * Ce que la ligne écartée au rattachement laisse à la ligne gardée, avant de partir : son avis,
	 * ses réponses aux questions et ses niveaux que la gardée n'a pas (`EnrollmentAnswerLib::moveDateEnrollment()`,
	 * `ObjectiveAnswerLib::moveDateEnrollment()`),
	 * la date d'acceptation des conditions si la ligne écartée n'est pas annulée, car une acceptation annulée
	 * ne vaut pas pour une inscription ouverte, et les champs personnels que la gardée a vides, le téléphone,
	 * la date de naissance et le sexe un à un, l'adresse entière ou rien. La gardée garde tout ce qu'elle a.
	 */
	private static function moveDateEnrollment(DateEnrollment $eDateEnrollmentFrom, DateEnrollment $eDateEnrollmentTo): void {

		ReviewLib::moveDateEnrollment($eDateEnrollmentFrom, $eDateEnrollmentTo);
		EnrollmentAnswerLib::moveDateEnrollment($eDateEnrollmentFrom, $eDateEnrollmentTo);
		ObjectiveAnswerLib::moveDateEnrollment($eDateEnrollmentFrom, $eDateEnrollmentTo);

		$propertiesMoved = [];

		foreach(['phone', 'birthDate', 'sex'] as $property) {

			if(
				$eDateEnrollmentTo[$property] === NULL and
				$eDateEnrollmentFrom[$property] !== NULL
			) {
				$eDateEnrollmentTo[$property] = $eDateEnrollmentFrom[$property];
				$propertiesMoved[] = $property;
			}

		}

		// Se rattacher ne lève pas ce que VIVEA a refusé.
		if(
			$eDateEnrollmentTo['viveaBlock'] === NULL and
			$eDateEnrollmentFrom['viveaBlock'] !== NULL
		) {
			$eDateEnrollmentTo['viveaBlock'] = $eDateEnrollmentFrom['viveaBlock'];
			$propertiesMoved[] = 'viveaBlock';
		}

		if(
			$eDateEnrollmentTo['viveaCapped'] === FALSE and
			$eDateEnrollmentFrom['viveaCapped']
		) {
			$eDateEnrollmentTo['viveaCapped'] = TRUE;
			$propertiesMoved[] = 'viveaCapped';
		}

		if(
			$eDateEnrollmentTo['conditionsAcceptedAt'] === NULL and
			$eDateEnrollmentFrom['conditionsAcceptedAt'] !== NULL and
			$eDateEnrollmentFrom['status'] !== DateEnrollment::CANCELED
		) {
			$eDateEnrollmentTo['conditionsAcceptedAt'] = $eDateEnrollmentFrom['conditionsAcceptedAt'];
			$propertiesMoved[] = 'conditionsAcceptedAt';
		}

		if(
			$eDateEnrollmentTo['deliveryCity'] === NULL and
			$eDateEnrollmentFrom['deliveryCity'] !== NULL
		) {

			foreach(['deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity'] as $property) {
				$eDateEnrollmentTo[$property] = $eDateEnrollmentFrom[$property];
				$propertiesMoved[] = $property;
			}

		}

		if($propertiesMoved !== []) {
			parent::update($eDateEnrollmentTo, $propertiesMoved);
		}

	}

	/**
	 * Le lien personnel de la visio Zoom que la ligne écartée au rattachement a reçu reste celui de la
	 * personne, dans sa boîte : la ligne gardée qui n'en a pas le prend (`VisioLib::moveZoomRegistrant()`),
	 * avec la trace de son envoi quand elle est confirmée, seule place qui lit le lien. Sinon le lien de
	 * la ligne écartée part avec elle, refusé chez Zoom quand plus rien ne le porte.
	 */
	private static function moveVisioLink(DateEnrollment $eDateEnrollmentFrom, DateEnrollment $eDateEnrollmentTo): void {

		if(
			VisioLib::moveZoomRegistrant($eDateEnrollmentFrom, $eDateEnrollmentTo) and
			$eDateEnrollmentTo['status'] === DateEnrollment::CONFIRMED and
			$eDateEnrollmentTo['linkMailedAt'] === NULL and
			$eDateEnrollmentFrom['linkMailedAt'] !== NULL
		) {
			$eDateEnrollmentTo['linkMailedAt'] = $eDateEnrollmentFrom['linkMailedAt'];
			parent::update($eDateEnrollmentTo, ['linkMailedAt']);
		}

	}

	/**
	 * Ce que vaut une ligne au rattachement : une ligne qui n'a pas fini de payer moins que tout,
	 * une ligne annulée rien, une place confirmée le plus, et une place payée passe devant celles qui
	 * ne le sont pas, son règlement restant attaché à elle.
	 */
	private static function getRank(DateEnrollment $eDateEnrollment): int {

		$rank = match($eDateEnrollment['status']) {
			DateEnrollment::PAYING => -1,
			DateEnrollment::CANCELED => 0,
			DateEnrollment::WAITING => 1,
			DateEnrollment::REQUESTED => 2,
			DateEnrollment::CONFIRMED => 3,
		};

		if(
			$eDateEnrollment['status'] !== DateEnrollment::CANCELED and
			$eDateEnrollment->isPaid()
		) {
			$rank += 10;
		}

		return $rank;

	}

	/**
	 * Une ligne partie payer ne compte que si elle a été annulée avant de repartir payer : elle porte
	 * alors la trace de qui s'est inscrit (`DateLib::delete()`).
	 */
	public static function existsByDate(Date $eDate): bool {

		return DateEnrollment::model()
			->whereDate($eDate)
			->or(
				fn() => $this->whereStatus('!=', DateEnrollment::PAYING),
				fn() => $this->whereCanceledAt('!=', NULL)
			)
			->exists();

	}

	public static function existsPaidByDate(Date $eDate): bool {

		return DateEnrollment::model()
			->whereDate($eDate)
			->wherePaidAt('!=', NULL)
			->exists();

	}

	/**
	 * Une ligne de la date peut encore recevoir un paiement : partie payer depuis moins de
	 * `LearningSetting::PAYING_KEEP_DAYS`, ou déjà réglée par une vente que l'équipe a modifiée. La
	 * date ne s'efface pas autour d'elle, sans quoi l'argent arriverait sans ligne.
	 */
	public static function existsPayingByDate(Date $eDate): bool {

		$cDateEnrollment = DateEnrollment::model()
			->select(['id', 'requestedAt'])
			->whereDate($eDate)
			->whereStatus(DateEnrollment::PAYING)
			->getCollection();

		$keptAfter = date('Y-m-d H:i:s', \Clock::shift('NOW - '.LearningSetting::PAYING_KEEP_DAYS.' DAYS'));

		foreach($cDateEnrollment as $eDateEnrollment) {

			if(
				$eDateEnrollment['requestedAt'] > $keptAfter or
				CommunityLib::hasPaidSale($eDateEnrollment)
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Le verdict du paiement d'une ligne, rendu par la vente qui l'encaisse, sous son verrou et celui
	 * de la ligne. Une place payée est confirmée au paiement, quel que soit le réglage du réseau
	 * (`learningConfirm`), et au-delà des places si la date est pleine, jamais en attente :
	 * - une demande à confirmer tient déjà sa place, et elle est confirmée quelle que soit la date ;
	 * - sur une date à venir, une ligne partie payer, ou annulée par la personne elle-même, est
	 *   confirmée ; celle que l'équipe avait retirée et qui s'est réinscrite par la page publique
	 *   revient à confirmer, l'équipe décidant ;
	 * - sur une date annulée, une ligne partie payer est annulée avec sa date, sans e-mail
	 *   d'annulation à la personne, la seule `canceledBy` DATE qui n'était pas ouverte ; sur une date
	 *   passée, elle reste partie payer, et la vente prévient le réseau
	 *   (`DateEnrollmentSaleLib::synchronize()`) ;
	 * - une ligne en attente et toute autre ligne annulée restent telles quelles.
	 * `paidAt` est posé dans tous les cas, et le statut écrit l'est aussi sur la ligne reçue.
	 *
	 * Les e-mails suivent le passage d'un statut à l'autre : une ligne partie payer reçoit son accusé,
	 * seul porteur du jeton, avec le lien de la visio s'il est déjà parti ; une ligne qui tenait ou
	 * reprend sa place reçoit « Place réglée » (`getPaidMail()`), un paiement, un e-mail ; un paiement
	 * qu'aucune place ne prend se signale au réseau (`sendPaymentUnmatched()`). Le choix vient de
	 * `getPaidEvent()`, rendu à la vente, qui signale elle-même une ligne restée partie payer.
	 *
	 * La date ne se verrouille pas : le dépôt prend la formation, la date puis les lignes, le webhook
	 * tient la vente puis la ligne, et un interblocage déferait toute sa transaction. Deux fenêtres
	 * restent, qui existaient avant ce verdict : une date annulée au même instant ne voit pas la
	 * ligne partie payer (`cancelByDate()`), et un lien de visio envoyé au même instant ne la compte
	 * pas, un nouvel envoi la rattrapant (`getLinkRecipients()`).
	 *
	 * Sans paiement, après un remboursement total, seule la trace du paiement tombe, et rien n'est rendu.
	 */
	public static function synchronizePaid(DateEnrollment $e, bool $paid): ?string {

		$e->expects(['id', 'status', 'price', 'linkMailedAt', 'canceledBy', 'date']);

		if($paid === FALSE) {
			$e['paidAt'] = NULL;
			DateEnrollment::model()
				->select(['paidAt'])
				->update($e);
			return NULL;
		}

		$eDate = DateLib::getById($e['date']['id']);

		$statusOld = $e['status'];

		$e['paidAt'] = \Clock::datetime();
		$properties = ['paidAt'];

		$reopen = (
			$e->isPaying() or
			(
				$e['status'] === DateEnrollment::CANCELED and
				$e['canceledBy'] === DateEnrollment::USER
			)
		);

		if(
			$e['status'] === DateEnrollment::REQUESTED or
			(
				$reopen and
				$eDate->isUpcoming()
			)
		) {

			$e['status'] = ($e['canceledBy'] === DateEnrollment::COMMUNITY) ? DateEnrollment::REQUESTED : DateEnrollment::CONFIRMED;
			$e['confirmedAt'] = ($e['status'] === DateEnrollment::CONFIRMED) ? \Clock::datetime() : NULL;
			$e['canceledBy'] = NULL;
			$e['canceledAt'] = NULL;
			self::prepareLinkMailed($e, $eDate);

			$properties = array_merge($properties, ['status', 'confirmedAt', 'canceledBy', 'canceledAt', 'linkMailedAt']);

		} else if(
			$e->isPaying() and
			$eDate['status'] === Date::CANCELED
		) {

			// Écrit ici et non par `cancel()`, qui ne prend qu'une ligne ouverte
			$e['status'] = DateEnrollment::CANCELED;
			$e['canceledBy'] = DateEnrollment::DATE;
			$e['canceledAt'] = \Clock::datetime();

			$properties = array_merge($properties, ['status', 'canceledBy', 'canceledAt']);

		} else if(
			$e->isTaken() and
			$e['linkMailedAt'] === NULL
		) {

			// Une trace déjà posée reste : le lien est parti avant que l'équipe ne pose le prix
			// (`DateEnrollment::isLinkMailed()`), et `prepareLinkMailed()` l'effacerait.
			self::prepareLinkMailed($e, $eDate);

			if($e['linkMailedAt'] !== NULL) {
				$properties[] = 'linkMailedAt';
			}

		}

		DateEnrollment::model()
			->select($properties)
			->update($e);

		$eDateEnrollmentWritten = new DateEnrollmentModel()
			->select(DateEnrollment::getSelection())
			->whereId($e['id'])
			->get();

		$eDateEnrollmentWritten['date'] = $eDate;

		$event = self::getPaidEvent($statusOld, $eDateEnrollmentWritten);

		match($event) {
			'received' => self::sendReceived($eDateEnrollmentWritten),
			'paid' => self::send(self::getMails($eDateEnrollmentWritten, 'paid')),
			'unmatched' => self::sendPaymentUnmatched($eDateEnrollmentWritten),
			'payingUnmatched' => NULL,
		};

		// Le diagnostic part au réseau avec l'inscription, et une inscription payante ne lui parvient qu'ici,
		// quand elle quitte « partie payer » pour sa place : une fois, comme l'accusé.
		if(
			$event === 'received' and
			$eDateEnrollmentWritten['diagnostic']->notEmpty()
		) {
			DiagnosticLib::sendToCommunity(DiagnosticLib::getById($eDateEnrollmentWritten['diagnostic']), $eDateEnrollmentWritten);
		}

		return $event;

	}

	/**
	 * L'e-mail qu'appelle un paiement, du statut d'avant (`$statusOld`) à la ligne écrite par
	 * `synchronizePaid()` : l'accusé pour une ligne partie payer qui prend sa place (`received`),
	 * « Place réglée » pour une place qui tenait ou reprend la sienne (`paid`), « Paiement à
	 * vérifier » au réseau pour une ligne que le paiement laisse hors des places (`unmatched`). Une
	 * ligne restée partie payer ne paraît dans aucune liste : sa vente la signale
	 * (`payingUnmatched`, `\payment\DateEnrollmentSaleLib::synchronize()`).
	 */
	public static function getPaidEvent(string $statusOld, DateEnrollment $eDateEnrollmentWritten): string {

		if($eDateEnrollmentWritten->isTaken()) {
			return ($statusOld === DateEnrollment::PAYING) ? 'received' : 'paid';
		} else if($eDateEnrollmentWritten->isPaying()) {
			return 'payingUnmatched';
		} else {
			return 'unmatched';
		}

	}

	/**
	 * Au réseau, un paiement que la ligne ne prend pas : elle reste telle quelle (`getPaymentUnmatchedMail()`).
	 */
	public static function sendPaymentUnmatched(DateEnrollment $e): void {

		$eDate = DateLib::getById($e['date']['id']);
		$e['date'] = $eDate;

		$eStructureCommunity = \structure\StructureLib::getById($eDate['course']['community'], ['legalEmail']);

		self::send([['to' => $eStructureCommunity['legalEmail'], 'content' => new DateEnrollmentUi()->getPaymentUnmatchedMail($e)]]);

	}

	/**
	 * Après un paiement reçu, les places de la date prises, les lignes parties payer ne reçoivent plus
	 * de paiement par leur lien. Lu sur les places et non sur `isComplete()`, qui ne voit pas une date
	 * pleine tant qu'elle a une liste : une ligne partie payer n'entre jamais en attente. Hors de toute
	 * transaction, chaque retrait appelant Stripe ; un retrait refusé se signale sans arrêter les
	 * suivants, et un paiement qui arriverait encore par une session déjà ouverte fait entrer sa
	 * ligne (`synchronizePaid()`).
	 */
	public static function cancelPayingIfComplete(Date $eDate): void {

		$eDate = DateLib::getById($eDate['id']);

		self::fillCounts(new \Collection([$eDate]));

		if(
			$eDate['seats'] === NULL or
			$eDate['taken'] < $eDate['seats']
		) {
			return;
		}

		$cDateEnrollment = DateEnrollment::model()
			->select(['id', 'status', 'date'])
			->whereDate($eDate)
			->whereStatus(DateEnrollment::PAYING)
			->getCollection();

		foreach($cDateEnrollment as $eDateEnrollment) {

			try {
				CommunityLib::cancelPayment($eDateEnrollment);
			}
			catch(\Exception $exception) {
				trigger_error('Payment link of date enrollment #'.$eDateEnrollment['id'].' still active on a full date: '.$exception->getMessage(), E_USER_WARNING);
			}

		}

	}

	/**
	 * Les lignes parties payer depuis plus de `PAYING_KEEP_DAYS` sans paiement, toutes ou celles d'une
	 * date : leur lien se retire, leurs ventes partent avec le client créé pour elles, puis la ligne
	 * s'efface, ou redevient annulée si elle l'était avant de repartir payer. Une ligne dont une vente
	 * porte un paiement reste, jusqu'à ce que l'équipe décide. Rend le nombre de lignes traitées.
	 */
	public static function purgePaying(Date $eDate = new Date()): int {

		$keptAfter = date('Y-m-d H:i:s', \Clock::shift('NOW - '.LearningSetting::PAYING_KEEP_DAYS.' DAYS'));

		$cDateEnrollment = DateEnrollment::model()
			->select(['id', 'status', 'date'])
			->whereStatus(DateEnrollment::PAYING)
			->whereRequestedAt('<', $keptAfter)
			->whereDate($eDate, if: $eDate->notEmpty())
			->getCollection();

		$purged = 0;

		foreach($cDateEnrollment as $eDateEnrollment) {

			CommunityLib::cancelPayment($eDateEnrollment, delete: TRUE);

			DateEnrollment::model()->beginTransaction();

				$eDateEnrollmentLocked = new DateEnrollmentModel()
					->select(['id', 'status', 'canceledAt', 'requestedAt'])
					->whereId($eDateEnrollment)
					->getForUpdate();

				if(
					$eDateEnrollmentLocked->empty() or
					$eDateEnrollmentLocked->isPaying() === FALSE or
					$eDateEnrollmentLocked['requestedAt'] >= $keptAfter or
					CommunityLib::hasPaidSale($eDateEnrollmentLocked)
				) {
					DateEnrollment::model()->commit();
					continue;
				}

				if($eDateEnrollmentLocked['canceledAt'] !== NULL) {
					$eDateEnrollmentLocked['status'] = DateEnrollment::CANCELED;
					DateEnrollment::model()
						->select(['status'])
						->update($eDateEnrollmentLocked);
				} else {
					EnrollmentAnswerLib::deleteByDateEnrollment($eDateEnrollmentLocked);
					ObjectiveAnswerLib::deleteByDateEnrollment($eDateEnrollmentLocked);
					parent::delete($eDateEnrollmentLocked);
				}

				$purged++;

			DateEnrollment::model()->commit();

		}

		return $purged;

	}

	/**
	 * Les e-mails qu'un changement d'état envoie, destinataire et contenu : ce qui est envoyé est
	 * exactement ce que rend cette méthode, que les tests comptent.
	 *
	 * - `created` : l'inscription immédiate confirmée est annoncée ; une demande ou une attente reçoit
	 *   l'accusé de réception, sur tout réseau (décidé le 2026-11-06), qui dit si la place libérée
	 *   lui reviendra d'office (`learningAdvanceWaiting`). Une ligne de la page publique
	 *   reçoit un accusé de réception, qui porte son jeton : c'est par lui seul qu'elle se relit et
	 *   s'annule. `createPublic()` décide s'il part (`sendReceived()`). Il n'invite à créer un compte
	 *   que sur une formation qui a des leçons (`fillLessons()`), l'invitation les promettant, et
	 *   qu'à une adresse qui n'en a pas (`fillAccount()`) ;
	 * - `confirmed`, `seatGiven` : à la personne ;
	 * - `paid` : à la personne d'une ligne qui tenait déjà sa place ou l'avait annulée elle-même,
	 *   quand le paiement arrive (`synchronizePaid()`), avec le lien de la visio s'il est parti ;
	 * - `seatRequested` : à la personne en attente à qui une place libérée revient d'office, sur un
	 *   réseau qui le choisit, et dont la demande attend la confirmation du réseau (`advanceWaiting()`),
	 *   ou son paiement quand elle doit son prix ;
	 * - `canceled` : à la personne, quand le réseau annule sa ligne ou sa date ; une annulation par la
	 *   personne n'écrit à personne, le réseau la lit dans ses dernières inscriptions
	 *   (`getLastByCommunity()`, décidé le 2026-11-19). Une ligne annulée avec sa date le dit,
	 *   plutôt qu'une inscription annulée seule. Quand le compte
	 *   de la ligne perd l'accès aux leçons (`losesLessons`), l'e-mail le dit aussi ; quand il ne lit
	 *   plus la fiche (`readsCourse`), « Voir les autres dates » mène à la page publique du réseau ;
	 * - `linkMailed` : à la personne confirmée, quand le réseau envoie le lien de la visio
	 *   (`sendLinked()`) ;
	 * - `attestationAsked` : à la personne que VIVEA bloque, quand l'équipe demande son attestation
	 *   MSA (`mailAttestation()`) ;
	 * - `reminded` : à la personne confirmée, deux jours avant la date (`remind()`), avec la même
	 *   condition de leçons que l'accusé de réception pour l'invitation au compte ;
	 * - `quizOpened` : à la personne confirmée, quand le réseau ouvre le quiz (`sendQuizOpened()`).
	 *   Les deux ne proposent de créer un compte qu'à une adresse qui n'en a pas (`fillAccount()`) ;
	 * - `reviewInvited` : à la personne confirmée, le lendemain de la date (`invite()`) ;
	 * - `surveyMailed` : à la personne confirmée, quand le réseau envoie le questionnaire de
	 *   satisfaction (`sendSurvey()`), avec le lien à jeton de la ligne ;
	 * - `attestationMailed` : à la personne pointée d'une formation sans leçon, quand le réseau envoie
	 *   les attestations de présence (`sendAttestations()`), avec le lien de la sienne ;
	 * - `courseDeleted` : à la personne d'une ligne ouverte sur une date à venir, quand le réseau
	 *   supprime la formation (`getCourseDeletedMails()`). Rien ne survit à la suppression : le bouton
	 *   mène à la page publique du réseau, et l'e-mail ne porte pas le jeton de la ligne.
	 *
	 * L'accusé de réception, la place à confirmer, le lien de la visio, le rappel, l'ouverture du
	 * quiz et l'annulation par le réseau disent à qui écrire : l'encadrant contact de la formation
	 * (`SupervisorLib::getContactByCourse()`), ou à défaut le réseau. Les e-mails qui partent au réseau
	 * vont toujours à son adresse légale.
	 *
	 * @return array<array{to: string, content: array}>
	 */
	public static function getMails(DateEnrollment $e, string $event, bool $preview = FALSE): array {

		$e->expects(['user', 'email', 'token', 'date' => ['course' => ['type', 'community']]]);

		$ui = new DateEnrollmentUi();

		// Le lien personnel d'une réunion Zoom ne part qu'à la personne : l'aperçu que l'équipe lit
		// porte le lien de la date.
		if($preview) {
			$e['visioLink'] = $e['date']['link'];
		} else if(in_array($event, self::MAILS_LINKED, TRUE)) {
			VisioLib::fillVisioLink(new \Collection([$e]));
		}

		if($event === 'canceled') {
			if($e['canceledBy'] !== DateEnrollment::USER) {
				self::fillCanceled($e);
			}
		} else if(
			in_array($event, ['courseDeleted', 'created', 'seatGiven'], TRUE) or
			$e->isPublic()
		) {
			// Le lien à jeton se construit sur l'adresse du réseau, que la ligne ne porte pas, comme
			// le bouton de l'e-mail d'une formation supprimée. L'accusé d'une attente et la place
			// donnée disent si le réseau donne les places libérées automatiquement
			// (`learningAdvanceWaiting`).
			$e['eCommunity'] = \structure\CommunityLib::getByStructure($e['date']['course']['community']);
		}

		// L'accusé et le rappel d'une ligne publique mènent à la grille du niveau de départ tant qu'elle
		// l'attend, sous un bouton qui le dit ; la page de l'inscription est la même.
		if(in_array($event, ['created', 'reminded'], TRUE)) {
			$e['levelMissing'] = ($e->isPublic() and self::isLevelMissing($e));
		}

		// L'e-mail d'attente dit ce qui manque, que seuls les comptes savent sur une date VIVEA.
		if(
			$e['status'] === DateEnrollment::WAITING and
			$e['date']->hasViveaFunding()
		) {
			self::fillCounts(new \Collection([$e['date']]));
		}

		// Un compte fermé n'a plus d'adresse (`DateEnrollment::getEmail()`) : rien ne part à la personne.
		$toUser = fn(array $content): array => ($e->getEmail() === NULL) ? [] : [['to' => $e->getEmail(), 'content' => $content]];

		if($event === 'created') {

			if($e->isPublic() === FALSE) {

				if($e['status'] === DateEnrollment::CONFIRMED) {
					return $toUser($ui->getConfirmedMail($e, self::getLinkedTemplate($e)));
				}

			}

			self::fillLessons(new \Collection([$e]));
			self::fillAccount($e);

			return $toUser($ui->getReceivedMail($e, self::getStructureCommunity($e), SupervisorLib::getContactByCourse($e['date']['course'])));

		}

		if($event === 'reviewInvited') {
			return $toUser($ui->getReviewInvitedMail($e));
		}

		// Le titre et le texte que le réseau a écrits pour un e-mail que l'équipe fait partir.
		$getTemplate = fn(string $type): array => CommunityLib::getMailTemplate($e['date']['course']['community'], $type);

		// Le mail de clôture porte la page de la personne quand elle en a une (`eDateCertificate`), jamais
		// une autre : la pièce se lit ici, sur la page posée par l'envoi.
		if($event === 'closingMailed') {

			$e['withCertificate'] = $e['eDateCertificate']->notEmpty();

			$mails = $toUser($ui->getClosingMail($e, ...$getTemplate(DateEnrollment::CUSTOMIZE_CLOSING)));

			if(
				$e['withCertificate'] and
				$preview === FALSE
			) {

				$content = DateCertificateLib::getContent($e['eDateCertificate']['hash']);

				if($content === NULL) {
					throw new \Exception('Missing certificate file for page '.$e['eDateCertificate']['id']);
				}

				foreach($mails as $key => $mail) {
					$mails[$key]['attachments'] = [[$content, DateCertificateUi::getFilename($e), 'application/pdf']];
				}

			}

			return $mails;

		}

		if($event === 'attestationMailed') {
			return $toUser($ui->getAttestationMail($e, ...$getTemplate(DateEnrollment::CUSTOMIZE_ATTESTATION)));
		}

		// Le lien du questionnaire porte le jeton de la ligne, sur l'adresse du réseau.
		if($event === 'surveyMailed') {
			$e['eCommunity'] = \structure\CommunityLib::getByStructure($e['date']['course']['community']);
			return $toUser($ui->getSurveyMail($e, ...$getTemplate(DateEnrollment::CUSTOMIZE_SURVEY)));
		}

		if($event === 'linkMailed') {
			[$subject, $template] = CommunityLib::getMailTemplate($e['date']['course']['community'], DateEnrollment::CUSTOMIZE_LINKED);

			return $toUser($ui->getLinkedMail($e, self::getStructureCommunity($e), SupervisorLib::getContactByCourse($e['date']['course']), $subject, $template));
		}

		if($event === 'attestationAsked') {
			return $toUser($ui->getAttestationAskedMail($e, self::getStructureCommunity($e), SupervisorLib::getContactByCourse($e['date']['course'])));
		}

		if(in_array($event, ['reminded', 'quizOpened'], TRUE)) {

			self::fillAccount($e);

			if($event === 'reminded') {
				self::fillLessons(new \Collection([$e]));
			}

			$eStructureCommunity = self::getStructureCommunity($e);
			$eSupervisorContact = SupervisorLib::getContactByCourse($e['date']['course']);

			return match($event) {
				'reminded' => $toUser($ui->getRemindMail($e, $eStructureCommunity, $eSupervisorContact)),
				'quizOpened' => $toUser($ui->getQuizOpenedMail($e, $eStructureCommunity, $eSupervisorContact, ...$getTemplate(DateEnrollment::CUSTOMIZE_QUIZ_OPENED))),
			};

		}

		return match($event) {

			'confirmed' => $toUser($ui->getConfirmedMail($e, self::getLinkedTemplate($e))),
			'seatGiven' => $toUser($ui->getSeatGivenMail($e, self::getLinkedTemplate($e), self::isPaymentHeld($e))),
			'seatRequested' => $toUser($ui->getSeatRequestedMail($e, self::getStructureCommunity($e), SupervisorLib::getContactByCourse($e['date']['course']), self::isPaymentHeld($e))),
			'paymentMailed' => $toUser($ui->getPaymentMail($e, self::getStructureCommunity($e), SupervisorLib::getContactByCourse($e['date']['course']))),
			'paid' => $toUser($ui->getPaidMail($e, self::getStructureCommunity($e), SupervisorLib::getContactByCourse($e['date']['course']), self::getLinkedTemplate($e))),
			'courseDeleted' => $toUser($ui->getDateCanceledMail($e, TRUE, ...$getTemplate(DateEnrollment::CUSTOMIZE_COURSE_DELETED))),
			'added' => $toUser($ui->getAddedMail($e, self::getStructureCommunity($e), SupervisorLib::getContactByCourse($e['date']['course']), ...$getTemplate(DateEnrollment::CUSTOMIZE_ADDED), paymentHeld: self::isPaymentHeld($e))),
			'moved' => $toUser($ui->getMovedMail($e, self::getLinkedTemplate($e), ...$getTemplate(DateEnrollment::CUSTOMIZE_MOVED))),
			// L'annulation par le réseau donne à la personne l'adresse de l'encadrant contact, ou à
			// défaut celle du réseau, l'adresse d'envoi ne recevant pas de réponse.
			'canceled' => match($e['canceledBy']) {
				DateEnrollment::USER => [],
				DateEnrollment::COMMUNITY => $toUser($ui->getCanceledByCommunityMail($e, self::getStructureCommunity($e), SupervisorLib::getContactByCourse($e['date']['course']), ...$getTemplate(DateEnrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY))),
				DateEnrollment::DATE => $toUser($ui->getDateCanceledMail($e, FALSE, ...$getTemplate(DateEnrollment::CUSTOMIZE_DATE_CANCELED)))
			}

		};

	}

	/**
	 * Le réseau à qui la personne écrit pour en savoir plus (`DateEnrollmentUi::getContact()`), avec
	 * ses réglages lus à la demande plutôt que par `community()`, qui les garde en cache pour tout le
	 * processus : un réseau qui retire son adresse de contact ne la voit plus dans l'e-mail suivant.
	 */
	private static function getStructureCommunity(DateEnrollment $e): \structure\Structure {

		$eStructureCommunity = \structure\StructureLib::getById($e['date']['course']['community'], ['id', 'name', 'legalEmail']);
		$eStructureCommunity['community'] = \structure\CommunityLib::getByStructure($eStructureCommunity);

		return $eStructureCommunity;

	}

	/**
	 * Le texte du réseau pour une confirmation qui porte le lien de la visio, la personne confirmée
	 * après l'envoi le recevant là plutôt que par l'envoi (`prepareLinkMailed()`).
	 */
	private static function getLinkedTemplate(DateEnrollment $e): ?string {

		if($e->isLinkMailed() === FALSE) {
			return NULL;
		}

		return CommunityLib::getMailTemplate($e['date']['course']['community'], DateEnrollment::CUSTOMIZE_LINKED)[1];

	}

	/**
	 * Ce que lit l'e-mail d'une ligne que le réseau annule, seule ou avec sa date : il part à la
	 * personne, et « Voir les autres dates » mène là où elle les lit encore (`readsCourse`) : la
	 * fiche, ou la page publique du réseau, dont l'adresse (`eCommunity`) n'est lue que dans ce cas
	 * et pour une ligne de la page publique.
	 * Publique pour qu'un test rende un e-mail d'annulation par l'UI sur la même ligne que `getMails()`.
	 */
	public static function fillCanceled(DateEnrollment $e): void {

		$e->expects(['user', 'status', 'confirmedAt', 'token', 'date' => ['course' => ['type', 'community']]]);

		$eCourse = $e['date']['course'];

		$cDateEnrollment = new \Collection([$e]);

		self::fillReadsCourse($eCourse, $cDateEnrollment);
		self::fillLosesLessonsFromReading($eCourse, $cDateEnrollment);

		if(
			$e->isPublic() or
			$e['readsCourse'] === FALSE
		) {
			$e['eCommunity'] = \structure\CommunityLib::getByStructure($eCourse['community']);
		}

	}

	public static function send(array $mails): void {

		foreach($mails as $mail) {

			$libMail = \main\MailLib::getInstance()
				->setTo($mail['to'])
				->setContent(...$mail['content']);

			foreach($mail['attachments'] ?? [] as [$content, $name, $type]) {
				$libMail->addAttachment($content, $name, $type);
			}

			$libMail->send();

		}

	}

}
?>
