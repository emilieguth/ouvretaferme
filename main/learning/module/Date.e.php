<?php
namespace learning;

/**
 * Une date d'une formation de réseau : une ou plusieurs séances (`DateSequence`), chacune en
 * présentiel ou en visio, planifiée puis tenue, ou annulée. `startAt` et `endAt` bornent la première
 * et la dernière séance, et servent aux tris et aux échéances ; le reste se lit sur les séances
 * (`cDateSequence`). Elle se lit sur la fiche et sur la carte, et s'écrit depuis l'éditeur.
 */
class Date extends DateElement {

	const CONNECTION_MINUTES = 15;

	// Le questionnaire de satisfaction ferme ce nombre de jours après son envoi, sans relance.
	const SURVEY_DAYS = 14;

	// En dessous de ce nombre de réponses, l'écran ne montre pas celles d'une date : on rapproche
	// trop facilement une ou deux réponses des personnes qui les ont écrites.
	const SURVEY_RESULTS_MIN = 3;

	// Les repères que le réseau écrit dans l'introduction du questionnaire, remplacés à l'envoi
	// par le nom de la formation et le jour de la date (`DateLib::getSurveyIntro()`).
	const SURVEY_INTRO_COURSE = 'NOM_DE_LA_FORMATION';
	const SURVEY_INTRO_DAY = 'XX/XX/XXXX';

	public static function getSelection(): array {

		return self::getSelectionWithoutCourse() + [
			// La formation en ligne qu'elle désigne se lit sur la page publique de la date et dans
			// les e-mails d'inscription, qui chargent la date par cette sélection.
			'course' => Course::getSelectionWithCommunity() + [
				'courseOnline' => ['name', 'type', 'status'],
				// Les objectifs, que l'attestation de présence cite et dont elle dépend (`acceptAttestations()`).
				'cObjective' => Course::getSelectionObjectives(),
			],
		];

	}

	/**
	 * Sans la formation, que l'appelant qui la tient déjà accroche à chaque ligne.
	 */
	public static function getSelectionWithoutCourse(): array {

		return parent::getSelection() + [
			// Avec ce que demande `canSupervise()` : toute page qui charge une date juge si le compte
			// l'anime, sans recharger la fiche de formateur.
			'supervisor' => ['name', 'user', 'status', 'community'],
			// `new DateSequenceModel()` : une date se lit aussi sous une sélection imbriquée
			// (`DateEnrollment::getSelection()`), qu'une requête sur le singleton interromprait.
			'cDateSequence' => new DateSequenceModel()
				->select(['id', 'startAt', 'endAt', 'mode', 'place'])
				->sort(['startAt' => SORT_ASC, 'id' => SORT_ASC])
				->delegateCollection('date'),
		];

	}

	public function canRead(): bool {

		$this->expects(['course']);

		return $this['course']->canRead();

	}

	public function canWrite(): bool {

		$this->expects(['course']);

		return $this['course']->canWrite();

	}

	/**
	 * Encadrer la date, ses inscrits, son pointage et son lien de visio : le droit tient à la
	 * formation (`Course::canRunDates()`).
	 */
	public function canRun(): bool {

		$this->expects(['course']);

		return $this['course']->canRunDates();

	}

	public function acceptRead(): bool {

		$this->expects(['course']);

		return $this['course']->acceptRead();

	}

	/**
	 * Seul un réseau donne des dates à ses formations, et seulement en présentiel ou en visio :
	 * l'équipe, un groupe de formation et une formation en ligne n'en ont pas, et la section
	 * n'apparaît pas chez eux.
	 */
	public function acceptWrite(): bool {

		$this->expects(['course']);

		return (
			$this['course']->acceptWrite() and
			$this['course']->isDated()
		);

	}

	/**
	 * Une date annulée ou passée ne se modifie plus et ne s'annule plus : elle reste lisible telle
	 * qu'elle a été tenue ou retirée. Elle se supprime encore, par `acceptDelete()` qui retombe sur
	 * `acceptWrite()` : c'est le Lib qui refuse la dernière date planifiée d'une formation publiée
	 * sans leçon, une règle qui demande une requête.
	 */
	public function acceptUpdate(): bool {
		return $this->acceptCancel();
	}

	public function acceptCancel(): bool {

		$this->expects(['status']);

		return (
			$this->acceptWrite() and
			$this['status'] === Date::PLANNED and
			$this->isPast() === FALSE
		);

	}

	/**
	 * Les nouvelles inscriptions de la date sont en pause, par la sienne ou par celle de sa formation,
	 * qui l'emporte : les deux colonnes ne s'écrivent jamais l'une l'autre, et la date retrouve son
	 * propre réglage quand la formation reprend.
	 */
	public function isEnrollmentPaused(): bool {

		$this->expects(['enrollmentPaused', 'course' => ['enrollmentPaused']]);

		return (
			$this['course']->isEnrollmentPaused() or
			$this['enrollmentPaused']
		);

	}

	/**
	 * Le dernier jour où la date prend une nouvelle inscription : son premier jour, moins le délai de
	 * sa formation, compté en jours pleins sans lire l'heure du début (décidé le 2026-11-18). « La
	 * veille » laisse s'inscrire jusqu'à la fin de la veille, « le jour de la formation » jusqu'à la
	 * fin de la date le jour même (`isPast()`). Une date sur plusieurs jours se compte depuis le
	 * premier. Le seul calcul de la règle, que `isEnrollmentEnded()` lit et que l'e-mail de la liste
	 * d'attente écrit. Un délai passé en argument remplace celui de la formation : le panneau qui le
	 * règle dit ce que chaque valeur de sa liste fermerait.
	 */
	public function getEnrollmentLastDay(?int $days = NULL): string {

		$this->expects(['startAt', 'course' => ['enrollmentEndDays']]);

		$days ??= $this['course']['enrollmentEndDays'];

		return date('Y-m-d', strtotime(substr($this['startAt'], 0, 10).' - '.$days.' days'));

	}

	/**
	 * Le dernier instant où la date prend une nouvelle inscription, au jour de `getEnrollmentLastDay()` :
	 * la fin de la date quand elle finit ce jour-là, puisqu'une date passée n'en prend plus
	 * (`isPast()`), sinon la dernière seconde du jour, que `isEnrollmentEnded()` compare en jours.
	 * Une date sur plusieurs jours ferme donc à la fin de son premier jour sur « le jour de la
	 * formation ».
	 */
	public function getEnrollmentLastInstant(?int $days = NULL): string {

		$this->expects(['endAt']);

		$lastDay = $this->getEnrollmentLastDay($days);

		if(substr($this['endAt'], 0, 10) === $lastDay) {
			return $this['endAt'];
		}

		return $lastDay.' 23:59:59';

	}

	/**
	 * Les nouvelles inscriptions de la date sont closes par le délai de sa formation, pour de bon,
	 * quand la pause dit « pour le moment » : les deux se lisent côte à côte, la clôture d'abord.
	 * Sans effet sur une formation inscrite sur le site de l'organisme, qui tient ses inscriptions
	 * et leurs délais chez lui. Un délai passé en argument remplace celui de la formation, comme pour
	 * `getEnrollmentLastDay()`.
	 */
	public function isEnrollmentEnded(?int $days = NULL): bool {

		return (
			$this['course']->isExternal() === FALSE and
			\Clock::date() > $this->getEnrollmentLastDay($days)
		);

	}

	/**
	 * La pause d'une date se règle tant qu'elle prend des inscriptions : planifiée, à venir, d'une
	 * formation publiée dont les inscriptions ne sont pas déjà en pause. Celle de la formation
	 * gouverne alors toutes ses dates, et l'interrupteur de la date se cache.
	 */
	public function acceptUpdateEnrollmentPaused(): bool {

		$this->expects(['course' => ['status', 'enrollmentPaused']]);

		return (
			$this->acceptUpdate() and
			$this['course']['status'] === Course::PUBLISHED and
			$this['course']->isEnrollmentPaused() === FALSE
		);

	}

	public function assertUpdateEnrollmentPaused(): bool {

		return (
			$this->acceptUpdateEnrollmentPaused() and
			$this->canUpdate()
		);

	}

	/**
	 * La page de la date se lit sur l'adresse publique du réseau de l'adresse : une formation publiée
	 * et datée de ce réseau. Annulée ou passée, elle se lit encore, pour le dire à qui suit un lien
	 * déjà partagé et le mener aux autres dates (décidé le 2026-11-06). Une date demandée par son id
	 * sous l'adresse d'un autre réseau n'y paraît pas. Jugée sur l'élément chargé, sans requête.
	 */
	public function acceptPublicRead(\structure\Structure $eStructureCommunity): bool {

		$this->expects(['course' => ['status', 'type', 'community']]);

		return (
			$this['course']->acceptRead() and
			$this['course']->isDated() and
			$this['course']['community']['id'] === $eStructureCommunity['id']
		);

	}

	/**
	 * La date paraît dans la liste de la page publique et s'y inscrit : celle qui se lit, planifiée et
	 * à venir.
	 */
	public function acceptPublicEnroll(\structure\Structure $eStructureCommunity): bool {

		return (
			$this->acceptPublicRead($eStructureCommunity) and
			$this->isUpcoming()
		);

	}

	/**
	 * L'offre d'une date se change tant qu'elle se modifie. Aucune inscription ne la fige : aucune
	 * n'est payée tant que les offres payantes restent fermées (`Course::acceptPaidOffer()`), qui ne
	 * s'ouvrent pas avant que le paiement en ligne pose ce verrou (lot L15b). Inscription fermée (lot
	 * annuaire), l'offre ne se montre ni ne se saisit, et reste en base pour la réouverture.
	 */
	public function acceptUpdateOffer(): bool {

		return (
			$this->acceptUpdate() and
			$this['course']->isExternal() === FALSE
		);

	}

	/**
	 * Le paiement se choisit dès qu'il y a un choix : le catalogue ouvre le paiement en direct, et une
	 * date d'un réseau de `LearningSetting::STRUCTURE_BETA` ouvre le paiement en ligne avant lui.
	 */
	public function hasOfferChoice(): bool {

		return (
			$this['course']->acceptCatalog() or
			$this->acceptPaidOffer()
		);

	}

	/**
	 * Le réseau ouvre le quiz de la formation aux personnes confirmées de cette date, une fois et
	 * sans retour, à partir du premier jour : le formateur l'ouvre en salle. `confirmed` (le nombre
	 * de confirmées, `DateEnrollmentLib::fillCounts()`) et `eLessonQuiz` (la dernière leçon quiz du
	 * programme, `LessonLib::getLastQuiz()`) sont posés par la page, pour juger sans requête. Une
	 * date finie s'ouvre encore : le réseau qui a oublié le geste en salle le fait le lendemain.
	 */
	public function acceptOpenQuiz(): bool {

		$this->expects(['status', 'startAt', 'quizOpenedAt', 'confirmed', 'eLessonQuiz']);

		return (
			$this['status'] === Date::PLANNED and
			$this->isStarted() and
			$this['quizOpenedAt'] === NULL and
			$this['eLessonQuiz']->notEmpty() and
			$this['confirmed'] > 0
		);

	}

	/**
	 * L'administrateur du réseau qui donne la formation, ou un encadrant de la formation, membre du
	 * réseau quel que soit son rôle, envoie le questionnaire de satisfaction de chacune de ses dates
	 * (décidé le 2026-12-10) : la date ne donne plus de droit à son formateur, qui a ceux des autres
	 * encadrants. Le conseiller, qui écrit la formation sans l'encadrer, n'envoie pas : le droit lit
	 * la ligne de l'encadrant, et non `canRun()`, que l'écriture ouvre.
	 */
	public function canSendSurvey(): bool {

		$this->expects(['course' => ['community']]);

		if($this['course']['community']->empty()) {
			return FALSE;
		}

		return (
			$this['course']['community']->canManage() or
			$this['course']->isStaffUser()
		);

	}

	/**
	 * Le questionnaire de satisfaction part aux personnes confirmées, une fois, sans relance, à
	 * partir du premier jour de la date et ensuite, comme le quiz (`acceptOpenQuiz()`). Seule une
	 * formation de réseau en a un, et il doit avoir au moins une question : `confirmed`
	 * (`DateEnrollmentLib::fillCounts()`) et `surveyQuestions` (le nombre de questions à poser,
	 * `EnrollmentQuestionLib::getSurveyByCourse()`) sont posés par la page, pour juger sans requête.
	 */
	public function acceptSendSurvey(): bool {

		$this->expects(['status', 'startAt', 'surveyMailedAt', 'confirmed', 'surveyQuestions', 'course' => ['community']]);

		return (
			$this['status'] === Date::PLANNED and
			$this->isStarted() and
			$this['surveyMailedAt'] === NULL and
			$this['confirmed'] > 0 and
			$this['surveyQuestions'] > 0 and
			$this['course']->acceptLearning() and
			$this['course']->acceptSurvey() and
			$this['course']['community']->notEmpty() and
			$this['course']['community']->isNetwork()
		);

	}

	/**
	 * Le bouton d'envoi de la liste des inscrits : le droit et l'état ensemble.
	 */
	public function assertSendSurvey(): bool {

		return (
			$this->acceptSendSurvey() and
			$this->canSendSurvey()
		);

	}

	/**
	 * Les réponses au questionnaire d'une date, leur export, la ligne de l'envoi et la colonne des
	 * réponses de la liste des inscrits se lisent par qui écrit la formation, conseiller compris, par
	 * l'administrateur du réseau, et par la personne qui anime la date (décidé le 2026-12-10) : un
	 * encadrant de la formation envoie le questionnaire de chaque date, et ne lit les réponses libres
	 * que de celles qu'il anime.
	 */
	public function canReadSurvey(): bool {

		$this->expects(['course' => ['community']]);

		return (
			$this['course']->canWrite() or
			(
				$this['course']['community']->notEmpty() and
				$this['course']['community']->canManage()
			) or
			$this->canSupervise()
		);

	}

	public function isSurveyMailed(): bool {

		$this->expects(['surveyMailedAt']);

		return ($this['surveyMailedAt'] !== NULL);

	}

	/**
	 * Le jour où le questionnaire ferme, `SURVEY_DAYS` jours après l'envoi, ou après aujourd'hui
	 * quand il n'est pas encore parti, pour l'e-mail que montre le panneau d'envoi.
	 */
	public function getSurveyClosedAt(): string {

		$this->expects(['surveyMailedAt']);

		$mailedAt = $this['surveyMailedAt'] ?? \Clock::datetime();

		return date('Y-m-d H:i:s', strtotime($mailedAt.' + '.self::SURVEY_DAYS.' DAY'));

	}

	public function isSurveyOpen(): bool {

		return (
			$this->isSurveyMailed() and
			\Clock::datetime() < $this->getSurveyClosedAt()
		);

	}

	/**
	 * Qui a répondu se lit nommément dans la liste des inscrits à la clôture du questionnaire, jamais
	 * avant : tant qu'il reçoit des réponses, une coche de plus entre deux lectures de ses réponses
	 * désignerait la personne qui vient de répondre (décidé le 2026-12-03). Le compte des réponses,
	 * lui, se lit tout du long.
	 */
	public function acceptReadSurveyAnswered(): bool {

		return (
			$this->isSurveyMailed() and
			$this->isSurveyOpen() === FALSE
		);

	}

	/**
	 * Les réponses de la date se montrent à partir de `SURVEY_RESULTS_MIN`, partout : sous ce
	 * nombre, la date n'entre ni dans « Toutes les dates » ni dans le tableau du réseau, où sa réponse
	 * se retrouverait par différence. `surveyResponses` est posé par `SurveyResponseLib::fillCounts()`.
	 */
	public function hasSurveyResults(): bool {

		$this->expects(['surveyResponses']);

		return ($this['surveyResponses'] >= self::SURVEY_RESULTS_MIN);

	}

	/**
	 * La feuille d'émargement d'une date qui a une séance en présentiel, planifiée, qui a au moins une
	 * personne confirmée (lot L8e) : `confirmed` est posé par `DateEnrollmentLib::fillCounts()`. Une
	 * date passée se réédite, le réseau qui a égaré la feuille la réimprime pour la faire signer après
	 * coup. Ses colonnes sont celles des seules séances en présentiel (`DateLib::getHalfDays()`).
	 */
	public function acceptSheet(): bool {

		$this->expects(['status', 'confirmed']);

		return (
			$this->hasMode(DateSequence::ONSITE) and
			$this['status'] === Date::PLANNED and
			$this['confirmed'] > 0
		);

	}

	/**
	 * L'équipe pointe les présences et corrige la durée d'une date planifiée une fois qu'elle est
	 * finie (lot L8e) : avant, personne n'est encore venu. Une formation de plusieurs jours ne se
	 * pointe donc qu'à la fin. Hors de `acceptUpdate()`, qui refuse une date passée.
	 */
	public function acceptAttendance(): bool {

		$this->expects(['status', 'endAt']);

		return (
			$this->acceptWrite() and
			$this['status'] === Date::PLANNED and
			$this->isPast()
		);

	}

	/**
	 * La feuille signée d'une date qui a une séance en présentiel se dépose après la date, dix
	 * fichiers au plus : `sheets` est posé par la page (`DateSheetLib::countByDate()`), et le Lib
	 * recompte sous le verrou de la date. Une date tout en visio n'a pas de feuille à signer.
	 */
	public function acceptSheetUpload(): bool {

		$this->expects(['sheets']);

		return (
			$this->acceptAttendance() and
			$this->hasMode(DateSequence::ONSITE) and
			$this['sheets'] < DateSheet::MAX_BY_DATE
		);

	}

	/**
	 * La durée de formation, pauses exclues : celle que l'équipe a saisie, sinon celle des séances,
	 * additionnées.
	 */
	public function getMinutes(): int {

		$this->expects(['minutes']);

		if($this['minutes'] !== NULL) {
			return $this['minutes'];
		}

		return $this->getScheduleMinutes();

	}

	/**
	 * La durée des séances, additionnées, que le formulaire propose quand aucune durée n'est saisie.
	 * La séance qu'une date neuve propose n'a pas de jour (`Course::getDefaultSequence()`) : elle ne
	 * compte rien, comme dans le navigateur tant que le jour manque.
	 */
	public function getScheduleMinutes(): int {

		$this->expects(['cDateSequence']);

		return (int)$this['cDateSequence']->sum(fn(DateSequence $eDateSequence) => ($eDateSequence['startAt'] === NULL) ? 0 : $eDateSequence->getMinutes());

	}

	/**
	 * La durée des séances que le formulaire propose en indication, ou rien quand elle est nulle :
	 * une date sans séance, ou dont aucune séance ne finit après son début, ce que l'envoi refuse.
	 */
	public function getScheduleMinutesProposed(): ?int {

		$minutes = $this->getScheduleMinutes();

		return ($minutes === 0) ? NULL : $minutes;

	}

	/**
	 * Une séance de la date se tient-elle dans ce mode ? C'est ce qui décide du lien de la visio
	 * (`REMOTE`) et de la feuille d'émargement (`ONSITE`).
	 */
	public function hasMode(string $mode): bool {

		$this->expects(['cDateSequence']);

		return $this['cDateSequence']->contains(fn(DateSequence $eDateSequence) => $eDateSequence['mode'] === $mode);

	}

	/**
	 * Les modes des séances de la date, sans doublon, dans l'ordre de `DateSequence::mode`.
	 *
	 * @return string[]
	 */
	public function getModes(): array {

		$this->expects(['cDateSequence']);

		return array_values(array_filter(
			[DateSequence::ONSITE, DateSequence::REMOTE],
			fn(string $mode) => $this->hasMode($mode)
		));

	}

	/**
	 * Le lieu commun à toutes les séances en présentiel, NULL quand elles en ont plusieurs ou
	 * qu'aucune n'en porte : les listes et la page publique n'affichent un lieu que s'il est seul.
	 */
	public function getPlace(): ?string {

		$this->expects(['cDateSequence']);

		$places = [];

		foreach($this['cDateSequence'] as $eDateSequence) {
			if($eDateSequence['mode'] === DateSequence::ONSITE) {
				$places[$eDateSequence['place'] ?? ''] = TRUE;
			}
		}

		return (count($places) === 1 and array_key_first($places) !== '') ? (string)array_key_first($places) : NULL;

	}

	/**
	 * L'adresse où s'inscrire sur le site de l'organisme (lot annuaire) : celle de la date, sinon
	 * celle de la formation. Une date à venir en a toujours une des deux (`externalUrl.uncovered`) ;
	 * une date annulée ou passée peut n'en avoir aucune.
	 */
	public function getExternalUrl(): ?string {

		$this->expects(['externalUrl', 'course' => ['externalUrl']]);

		return $this['externalUrl'] ?? $this['course']['externalUrl'];

	}

	/**
	 * Les montants, les financeurs et les conditions d'une date : ceux de sa formation tant qu'elle la
	 * suit, les siens seuls une fois personnalisée (`priceCustom`), vides compris. Une date
	 * personnalisée peut donc retirer un financeur ou les conditions de sa formation (décidé le
	 * 2026-11-17) ; un montant à 0 dit « Gratuit ».
	 */
	public function getPriceFunded(): ?float {

		$this->expects(['priceCustom', 'priceFunded', 'course' => ['priceFunded']]);

		return $this['priceCustom'] ? $this['priceFunded'] : $this['course']['priceFunded'];

	}

	public function getPrice(): ?float {

		$this->expects(['priceCustom', 'price', 'course' => ['price']]);

		return $this['priceCustom'] ? $this['price'] : $this['course']['price'];

	}

	public function isFree(): bool {

		return (
			$this->getPriceFunded() === 0.0 and
			$this->getPrice() === 0.0
		);

	}

	/**
	 * Le prix d'une structure abonnée, celui de la formation : une date personnalisée le suit, mais il
	 * ne dépasse pas son « Autre public », que paie toute structure. NULL quand la formation n'en a
	 * pas. Sans « Autre public », sur une date payée hors ligne, il se dit tel quel.
	 */
	public function getPriceSubscribed(): ?float {

		$this->expects(['course' => ['priceSubscribed']]);

		$priceSubscribed = $this['course']['priceSubscribed'];
		$price = $this->getPrice();

		if($priceSubscribed === NULL or $price === NULL) {
			return $priceSubscribed;
		}

		return min($priceSubscribed, $price);

	}

	/**
	 * Le prix abonné est plus bas que le prix « Autre public » : c'est alors que la fiche et le
	 * formulaire disent les deux prix. Sans « Autre public », une date payée hors ligne n'a pas de
	 * prix ordinaire face auquel l'abonnement serait reconnu.
	 */
	public function hasPriceSubscribed(): bool {

		$priceSubscribed = $this->getPriceSubscribed();
		$price = $this->getPrice();

		return (
			$priceSubscribed !== NULL and
			$price !== NULL and
			$priceSubscribed < $price
		);

	}

	/**
	 * La formation est soumise à abonnement et personne n'y paie : l'abonnement la comprend. Même
	 * accesseur sur `Course`.
	 */
	public function isSubscriptionIncluded(): bool {

		return (
			$this['course']->hasSubscriptionCheck() and
			$this->isFree()
		);

	}

	/**
	 * VIVEA finance la date et le public financé n'y paie rien, tant qu'il reste une place financée.
	 * Lit `takenVivea` comme `isViveaFull()`, donc demande les comptes de
	 * `DateEnrollmentLib::fillCounts()`.
	 */
	public function isViveaFree(): bool {

		return (
			$this->hasViveaFunding() and
			$this->getPriceFunded() === 0.0 and
			$this->isViveaFull() === FALSE
		);

	}

	public function getFunding(): ?\Set {

		$this->expects(['priceCustom', 'funding', 'course' => ['funding']]);

		return $this['priceCustom'] ? $this['funding'] : $this['course']['funding'];

	}

	public function getFundingNote(): ?string {

		$this->expects(['priceCustom', 'fundingNote', 'course' => ['fundingNote']]);

		return $this['priceCustom'] ? $this['fundingNote'] : $this['course']['fundingNote'];

	}

	/**
	 * Le paiement du stagiaire s'ouvre avec les offres payantes (`Course::acceptPaidOffer()`), et
	 * dès maintenant pour les réseaux de `LearningSetting::STRUCTURE_BETA`.
	 */
	public function acceptPaidOffer(): bool {

		$this->expects(['course' => ['community']]);

		return (
			$this['course']->acceptPaidOffer() or
			in_array($this['course']['community']['id'], LearningSetting::STRUCTURE_BETA)
		);

	}

	/**
	 * Le paiement en ligne encaisse le montant « Autre public » que la date affiche, le sien ou celui
	 * de sa formation, et seulement s'il n'est pas nul.
	 */
	public function acceptTraineeOffer(): bool {

		$price = $this->getPrice();

		return (
			$price !== NULL and
			$price > 0
		);

	}

	/**
	 * La date doit porter sa page sur le site de l'organisme quand sa formation y envoie ses
	 * inscriptions sans page à elle (lot annuaire) : le visiteur de la date n'aurait sinon nulle part
	 * où aller. Le formulaire marque le champ obligatoire, l'étape `externalUrl.uncovered` refuse.
	 */
	public function requiresExternalUrl(): bool {

		$this->expects(['course' => ['type', 'externalOnly', 'externalUrl']]);

		return (
			$this['course']->isExternal() and
			$this['course']['externalUrl'] === NULL
		);

	}

	/**
	 * Une date planifiée à venir du réseau des tutoriels attend qui l'animera : la pile de l'éditeur
	 * le dit et mène au choix. Ailleurs, le choix reste dans la roue de la date, sans rien réclamer :
	 * les réseaux n'ont jamais eu à le faire.
	 */
	public function isSupervisorMissing(): bool {

		$this->expects(['status', 'supervisor', 'course']);

		return (
			$this['status'] === Date::PLANNED and
			$this->isPast() === FALSE and
			$this['supervisor']->empty() and
			$this['course']->isInTutorialNetwork()
		);

	}

	/**
	 * Une date planifiée à venir qui a une séance en visio attend encore son lien : l'éditeur le signale au réseau, qui a un
	 * lien à poser. Une date passée ou annulée n'attend plus rien.
	 */
	public function isLinkMissing(): bool {

		$this->expects(['status', 'endAt', 'link']);

		return (
			$this->hasMode(DateSequence::REMOTE) and
			$this['link'] === NULL and
			$this['status'] === Date::PLANNED and
			$this->isPast() === FALSE
		);

	}

	/**
	 * Une date planifiée à venir qui a une séance en visio porte son lien, envoyé ou non : l'éditeur le montre à l'équipe du
	 * réseau dans la carte de la date. Une date passée ou annulée ne mène plus nulle part.
	 */
	public function isLinkPosed(): bool {

		$this->expects(['status', 'endAt', 'link']);

		return (
			$this->hasMode(DateSequence::REMOTE) and
			$this['link'] !== NULL and
			$this['status'] === Date::PLANNED and
			$this->isPast() === FALSE
		);

	}

	/**
	 * Le réseau a envoyé le lien de la visio au moins une fois (`DateLib::sendLink()`), le dernier
	 * envoi faisant foi. Ce que lit une personne se juge sur sa ligne
	 * (`DateEnrollment::isLinkMailed()`), jamais ici. La trace ne vit pas sans lien,
	 * `DateLib::update()` la remet à vide dès que le lien change ou s'efface.
	 */
	public function isLinkMailed(): bool {

		$this->expects(['linkMailedAt']);

		return ($this['linkMailedAt'] !== NULL);

	}

	/**
	 * Le lien de la visio qu'une personne inscrite lit à l'écran, une fois qu'il lui est parti. Une date
	 * qui a une réunion Zoom n'en rend aucun : chacun y entre par le lien personnel que son e-mail lui
	 * donne, et l'adresse commune ferait entrer sous le nom d'une autre personne (décidé le 2026-11-30).
	 * `zoomJoinUrl` est posé par `VisioLib::fillZoomMeeting()`.
	 */
	public function getTraineeLink(): ?string {

		$this->expects(['link', 'zoomJoinUrl']);

		return ($this['zoomJoinUrl'] === NULL) ? $this['link'] : NULL;

	}

	/**
	 * Une date planifiée à venir qui a une séance en visio : son lien sert encore, à poser ou à
	 * envoyer. Chaque inscription dit ensuite si elle l'a reçu (`DateEnrollment::isLinkAwaited()`).
	 */
	public function isLinkOpen(): bool {

		$this->expects(['status', 'endAt']);

		return (
			$this->hasMode(DateSequence::REMOTE) and
			$this['status'] === Date::PLANNED and
			$this->isPast() === FALSE
		);

	}

	/**
	 * VIVEA est parmi les financeurs de la date, ceux de sa formation tant qu'elle la suit
	 * (`getFunding()`) : c'est ce qui retient le lien jusqu'à ce que l'équipe coche chaque personne à
	 * l'envoi.
	 */
	public function hasViveaFunding(): bool {

		$funding = $this->getFunding();

		return (
			$funding !== NULL and
			$funding->value(Course::VIVEA)
		);

	}

	/**
	 * Les places que VIVEA finance sont prises (`takenVivea`, posé par
	 * `DateEnrollmentLib::fillCounts()`). Une limite baissée sous ce compte reste prise.
	 */
	public function isViveaFull(): bool {

		$this->expects(['seatsVivea']);

		return (
			$this['seatsVivea'] !== NULL and
			$this->hasViveaFunding() and
			$this['takenVivea'] >= $this['seatsVivea']
		);

	}

	/**
	 * Une date que VIVEA finance a une liste d'attente si l'équipe le dit ; les autres en ont
	 * toujours une.
	 */
	public function hasWaitingList(): bool {

		$this->expects(['waitingList']);

		return (
			$this->hasViveaFunding() === FALSE or
			$this['waitingList']
		);

	}

	/**
	 * Toutes les places sont prises. Lu sur `taken` et non sur `remaining`, que
	 * `DateEnrollmentLib::setCounts()` met à 0 dès qu'une ligne attend : décocher la liste laisserait
	 * ces lignes, et la date se dirait pleine avec des places libres.
	 */
	public function isFull(): bool {

		$this->expects(['seats', 'taken']);

		return (
			$this['seats'] !== NULL and
			$this['taken'] >= $this['seats']
		);

	}

	/**
	 * Plus de places prises que la date n'en compte : une place payée confirmée sur une date pleine
	 * (`DateEnrollmentLib::synchronizePaid()`).
	 */
	public function isOverbooked(): bool {

		$this->expects(['seats', 'taken']);

		return (
			$this['seats'] !== NULL and
			$this['taken'] > $this['seats']
		);

	}

	/**
	 * Ce qui fermerait la date à une inscription de la personne, et que l'équipe passe outre en y
	 * ajoutant quelqu'un, en l'y déplaçant ou en lui donnant une place, à charge pour elle : `ended`,
	 * le délai de la formation passé, `paused`, la date ou sa formation en pause, `noSeat`, toutes ses
	 * places prises, liste d'attente ou non. Toutes celles qui valent, l'une ne dispensant pas de lire
	 * l'autre. Lit les comptes de `DateEnrollmentLib::fillCounts()`.
	 */
	public function getEnrollAlerts(): array {

		$alerts = [];

		if($this->isEnrollmentEnded()) {
			$alerts[] = 'ended';
		}

		if($this->isEnrollmentPaused()) {
			$alerts[] = 'paused';
		}

		if($this->isFull()) {
			$alerts[] = 'noSeat';
		}

		return $alerts;

	}

	/**
	 * La date est-elle retenue par l'état d'un chiffre de l'équipe (`DateLib::STATES`) ? Lit les
	 * comptes de `DateEnrollmentLib::fillCounts()`. Une date inscrite chez l'organisme n'a pas de
	 * compte (`Course::isExternal()`) : aucun état ne la retient.
	 */
	public function isInState(string $state): bool {

		$this->expects(['course', 'requested', 'waiting']);

		if($this['course']->isExternal()) {
			return FALSE;
		}

		return match($state) {
			DateLib::STATE_REQUESTED => ($this['requested'] > 0),
			DateLib::STATE_WAITING => ($this['waiting'] > 0),
			DateLib::STATE_FULL => $this->isFull(),
		};

	}

	/**
	 * Plus aucune inscription, même en attente.
	 */
	public function isComplete(): bool {

		return (
			$this->isFull() and
			$this->hasWaitingList() === FALSE
		);

	}

	/**
	 * Les places finançables sont prises, il reste des places et pas de liste : la personne suivante
	 * s'inscrit en non finançable.
	 */
	public function isViveaForcedPublic(): bool {

		return (
			$this->isViveaFull() and
			$this->hasWaitingList() === FALSE and
			$this->isComplete() === FALSE
		);

	}

	/**
	 * La personne suivante irait sur la liste. Sur une date que VIVEA finance, `remaining` ne suffit
	 * pas : sans limite totale il reste NULL, et une ligne en attente doit passer avant la suivante
	 * dès qu'une finançable annule.
	 */
	public function isWaitingForNew(): bool {

		$this->expects(['remaining', 'waiting']);

		if($this->hasWaitingList() === FALSE) {
			return FALSE;
		}

		return (
			$this['remaining'] === 0 or
			(
				$this->hasViveaFunding() and
				(
					$this->isViveaFull() or
					$this['waiting'] > 0
				)
			)
		);

	}

	/**
	 * L'état des inscriptions de la date, la seule règle que lisent sa page et ses écrans publics,
	 * dans cet ordre : `canceled`, `past`, `draft` pour une formation en brouillon, puis ce que trouve
	 * une nouvelle inscription (`getNewEnrollmentState()`). Un état et jamais un texte : chaque écran
	 * le dit avec ses mots. Lit les comptes de `DateEnrollmentLib::fillCounts()`.
	 */
	public function getEnrollmentState(): string {

		$this->expects(['status', 'course' => ['status']]);

		if($this['status'] === Date::CANCELED) {
			return 'canceled';
		}

		if($this->isPast()) {
			return 'past';
		}

		if($this['course']['status'] === Course::DRAFT) {
			return 'draft';
		}

		return $this->getNewEnrollmentState();

	}

	/**
	 * Ce que trouve une nouvelle inscription, dans cet ordre : `ended`, le délai passé, puis `paused`,
	 * la date ou sa formation en pause, qui se règle aussi sur une formation inscrite chez l'organisme
	 * et passe donc avant `external`. Viennent ensuite les places : `complete`, sans liste d'attente,
	 * `completeWaiting` et `waiting`, la suivante part en liste, pleine ou non, sinon `open`.
	 */
	public function getNewEnrollmentState(): string {

		if($this->isEnrollmentEnded()) {
			return 'ended';
		}

		if($this->isEnrollmentPaused()) {
			return 'paused';
		}

		if($this['course']->isExternal()) {
			return 'external';
		}

		if($this->isComplete()) {
			return 'complete';
		}

		if($this->isWaitingForNew()) {
			return ($this['remaining'] === 0) ? 'completeWaiting' : 'waiting';
		}

		return 'open';

	}

	/**
	 * Le lien de la visio et le dossier partagé se changent seuls tant que la date se modifie, et
	 * seulement si une séance est en visio : sans elle, `DateLib::update()` les efface.
	 */
	public function acceptUpdateLink(): bool {

		return (
			$this->acceptUpdate() and
			$this->hasMode(DateSequence::REMOTE)
		);

	}

	public function assertUpdateLink(): bool {

		return (
			$this->acceptUpdateLink() and
			$this->canRun()
		);

	}

	/**
	 * La réunion Zoom se crée une fois par date, pour une date dont le lien se change encore
	 * (`acceptUpdateLink()` : planifiée, à venir, une séance en visio), tenue sur un seul jour, et
	 * seulement dans le réseau de `LearningSetting::$structureZoom`. Une réunion Zoom couvre une
	 * séance d'un jour : une date sur plusieurs jours n'en a pas. Une date dont la réunion existe
	 * mais dont le lien n'est pas l'adresse de la réunion garde le geste, qui repose cette adresse
	 * sans rien recréer. `zoomJoinUrl` est posé par `VisioLib::fillZoomMeeting()`, lu seulement dans
	 * ce réseau.
	 */
	public function acceptCreateZoomMeeting(): bool {

		$this->expects(['course']);

		if($this['course']->isZoomNetwork() === FALSE) {
			return FALSE;
		}

		$this->expects(['startAt', 'endAt', 'link', 'zoomJoinUrl']);

		return (
			$this->acceptUpdateLink() and
			substr($this['startAt'], 0, 10) === substr($this['endAt'], 0, 10) and
			($this['zoomJoinUrl'] === NULL or $this['link'] !== $this['zoomJoinUrl'])
		);

	}

	/**
	 * La réunion Zoom de la date est créée par un administrateur du réseau seulement, et non par
	 * quiconque écrit la formation : un rôle du réseau en `learning` FULL qui n'est pas administrateur pose
	 * le lien à la main (`acceptUpdateLink()`), décidé le 2026-12-01.
	 */
	public function canCreateZoomMeeting(): bool {

		$this->expects(['course' => ['community']]);

		return $this['course']['community']->canManage();

	}

	public function assertCreateZoomMeeting(): bool {

		return (
			$this->acceptCreateZoomMeeting() and
			$this->canCreateZoomMeeting()
		);

	}

	/**
	 * Le lien de la visio peut partir : il est posé, la date est planifiée et pas finie, et au moins
	 * une personne le recevrait (`linkRecipients`, posé par `DateEnrollmentLib::fillLinkRecipients()`) :
	 * ni une confirmée déjà servie ou bloquée dans VIVEA, ni une confirmée dont le compte est fermé.
	 * Un invité de la formation qui attend son lien Zoom (`linkGuests`) suffit aussi, sans personne
	 * confirmée. Le geste reste donc tant qu'il reste quelqu'un à servir. Une date commencée
	 * l'accepte encore : le réseau qui a oublié le fait à l'heure de la séance.
	 */
	public function acceptSendLink(): bool {

		$this->expects(['link', 'linkRecipients', 'linkGuests']);

		return (
			$this->isLinkOpen() and
			$this['link'] !== NULL and
			($this['linkRecipients'] > 0 or $this['linkGuests'] > 0)
		);

	}

	/**
	 * La date relève des attestations de présence (lot L8f) : elle se pointe, et sa formation n'a pas
	 * de leçon (`course.lessons`, posé par `DateEnrollmentLib::fillAttestationRecipients()`). La
	 * liste de ses inscrits en dit l'état, que les objectifs soient écrits ou non.
	 */
	public function hasPresenceAttestations(): bool {

		$this->expects(['course' => ['lessons']]);

		return (
			$this->acceptAttendance() and
			$this['course']['lessons'] === 0
		);

	}

	/**
	 * La date délivre ses attestations de présence : elle en relève, et sa formation a ses objectifs,
	 * que l'attestation cite (`DateEnrollment::acceptPresenceAttestation()`). C'est ce que juge
	 * l'envoi : qu'il ne reste personne à qui écrire se dit par un message, le panneau ayant pu être
	 * ouvert avant un envoi parti d'un autre onglet.
	 */
	public function acceptAttestations(): bool {

		$this->expects(['course' => ['objectives', 'objectivesListedAt', 'cObjective']]);

		return (
			$this->hasPresenceAttestations() and
			$this['course']->hasObjectives()
		);

	}

	/**
	 * Les attestations de présence peuvent partir : la date en délivre, et une place au moins attend
	 * la sienne (`attestationRecipients`). Le geste se refait pour une personne pointée après un
	 * premier envoi.
	 */
	public function acceptSendAttestations(): bool {

		$this->expects(['attestationRecipients']);

		return (
			$this->acceptAttestations() and
			$this['attestationRecipients'] > 0
		);

	}

	/**
	 * L'envoi groupé des documents de fin de formation attend le PDF de VIVEA au premier envoi. Après
	 * lui, le dépôt effacé, un replay saisi plus tard part encore seul aux places sans page (décidé le
	 * 10/12).
	 */
	public function acceptClosingSend(): bool {

		$this->expects(['cDateCertificate', 'closingMailed']);

		return (
			$this['cDateCertificate']->notEmpty() or
			$this['closingMailed'] > 0
		);

	}

	/**
	 * Les documents de fin de formation d'une date que VIVEA finance (lot G194) : son certificat de
	 * réalisation et le replay quand il y en a un, envoyés à chaque présent une fois la date pointée. Le
	 * geste reste ouvert après un premier envoi, un second PDF de VIVEA servant les présents qui n'ont pas
	 * encore reçu de certificat.
	 */
	public function acceptClosing(): bool {

		return (
			$this->acceptAttendance() and
			$this->hasViveaFunding()
		);

	}

	public function isQuizOpened(): bool {

		$this->expects(['quizOpenedAt']);

		return ($this['quizOpenedAt'] !== NULL);

	}

	/**
	 * Le premier jour de la date est atteint, dès 00:00 et non à l'heure de début : c'est à partir de
	 * ce jour que le quiz peut s'ouvrir.
	 */
	public function isStarted(): bool {

		$this->expects(['startAt']);

		return (substr($this['startAt'], 0, 10) <= \Clock::date());

	}

	public function isPast(): bool {

		$this->expects(['endAt']);

		return ($this['endAt'] < \Clock::datetime());

	}

	/**
	 * La date se tient encore : ni annulée, ni passée. Une date à venir annulée reste dans les listes
	 * de l'éditeur, où elle garde son bandeau.
	 */
	public function isUpcoming(): bool {

		$this->expects(['status', 'endAt']);

		return (
			$this['status'] === Date::PLANNED and
			$this->isPast() === FALSE
		);

	}

	/**
	 * La date s'inscrit sur la page publique de son réseau, et non sur le site de l'organisme : elle a
	 * une adresse d'inscription à donner.
	 */
	public function hasPublicEnrollment(): bool {

		$this->expects(['course' => ['community', 'externalOnly']]);

		return (
			$this->acceptPublicEnroll($this['course']['community']) and
			$this['course']->isExternal() === FALSE
		);

	}

	/**
	 * Les jours où la date tient une séance, sans doublon : deux séances le même jour en font un, et
	 * un jour sans séance entre deux autres ne compte pas.
	 */
	public function countDays(): int {

		return count($this->getDays());

	}

	/**
	 * @return string[] les jours des séances, `AAAA-MM-JJ`, dans l'ordre
	 */
	public function getDays(): array {

		$this->expects(['cDateSequence']);

		$days = [];

		foreach($this['cDateSequence'] as $eDateSequence) {
			$days[$eDateSequence->getDay()] = TRUE;
		}

		return array_keys($days);

	}

	public function assertRead(): bool {

		$this->expects(['course']);

		return $this['course']->assertRead();

	}

	/**
	 * Le compte connecté anime la date, au sein du réseau qui la donne : sa fiche de formateur, active,
	 * est de ce réseau, et il en est membre, quel que soit son rôle. Le réseau et la fiche se testent
	 * d'abord : `is()` tient deux éléments vides pour égaux, une fiche de l'équipe Ouvretaferme, sans
	 * réseau, n'ouvre jamais la liste des inscrits, et une fiche vide ne porte pas les colonnes lues
	 * ensuite. Jugé sur l'élément chargé, sans autre requête que les adhésions du compte, lues une fois
	 * par processus.
	 */
	public function canSupervise(): bool {

		$this->expects([
			'supervisor',
			'course' => ['community']
		]);

		$eStructureCommunity = $this['course']['community'];

		if(
			$eStructureCommunity->empty() or
			$this['supervisor']->empty()
		) {
			return FALSE;
		}

		$this->expects([
			'supervisor' => ['user', 'status', 'community']
		]);

		return (
			$this['supervisor']['user']->isOnline() and
			$this['supervisor']['status'] === Supervisor::ACTIVE and
			$this['supervisor']['community']->is($eStructureCommunity) and
			$eStructureCommunity->getMember()->notEmpty()
		);

	}

	/**
	 * Une date s'anime tant qu'elle se tient, d'une formation que son réseau tient encore ouverte aux
	 * formations, publiée ou non : une formation dépubliée garde ses personnes confirmées.
	 */
	public function acceptSupervise(): bool {

		$this->expects(['course']);

		return (
			$this['course']->acceptLearning() and
			$this->isUpcoming()
		);

	}

	public function assertSupervise(): bool {

		return (
			$this->acceptSupervise() and
			$this->canSupervise()
		);

	}

	/**
	 * Le compte connecté peut se proposer pour animer la date, au sein du réseau qui la donne : sa
	 * fiche de formateur encadre la formation (`eSupervisorOnline`, que `DateLib::fillSupervisorOnline()`
	 * pose et que rien d'autre ne fabrique), elle est active et de ce réseau, et il en est membre,
	 * quel que soit son rôle. Le réseau et la fiche se testent d'abord, pour la raison de
	 * `canSupervise()`.
	 */
	public function canAnimate(): bool {

		$this->expects([
			'eSupervisorOnline',
			'course' => ['community']
		]);

		$eStructureCommunity = $this['course']['community'];
		$eSupervisor = $this['eSupervisorOnline'];

		if(
			$eStructureCommunity->empty() or
			$eSupervisor->empty()
		) {
			return FALSE;
		}

		return (
			$eSupervisor['user']->isOnline() and
			$eSupervisor['status'] === Supervisor::ACTIVE and
			$eSupervisor['community']->is($eStructureCommunity) and
			$eStructureCommunity->getMember()->notEmpty()
		);

	}

	/**
	 * Une date se prend tant qu'elle se tient, d'une formation datée que son réseau tient ouverte aux
	 * formations, publiée ou non, comme elle s'anime (`acceptSupervise()`). Le formateur déjà posé ne
	 * se juge pas ici mais sous verrou, par `DateLib::animate()` : une date prise il y a une heure et
	 * une date prise à la même seconde reçoivent ainsi la même réponse, qui dit qu'un autre l'anime.
	 */
	public function acceptAnimate(): bool {

		$this->expects(['course']);

		return (
			$this['course']->acceptLearning() and
			$this['course']->isDated() and
			$this->isUpcoming()
		);

	}

	public function assertAnimate(): bool {

		return (
			$this->acceptAnimate() and
			$this->canAnimate()
		);

	}

	/**
	 * Des heures saisies (« 7,5 » ou « 7.5 ») en minutes, pour `minutes` d'une date et
	 * `attendedMinutes` d'une inscription. Une chaîne vide passe telle quelle, pour que le cast en
	 * fasse NULL. Tout autre texte qui n'est pas un nombre est refusé ici : laissé au cast `int`,
	 * « 45 min » deviendrait 45 minutes sans que personne l'ait voulu.
	 */
	public static function castHours(mixed &$value): bool {

		if(is_string($value) === FALSE or trim($value) === '') {
			return TRUE;
		}

		$hours = str_replace(',', '.', trim($value));

		if(is_numeric($hours) === FALSE) {
			return FALSE;
		}

		$value = (int)round((float)$hours * 60);

		return TRUE;

	}

	/**
	 * L'heure à partir de laquelle se connecter à la visio, pour vérifier le son et l'image avant le début.
	 */
	public function getConnectionAt(): string {

		$this->expects(['startAt']);

		return date('Y-m-d H:i:s', strtotime($this['startAt'].' - '.self::CONNECTION_MINUTES.' MINUTE'));

	}

	public static function properties(\PropertyList $l): void {

		/**
		 * Les séances, postées toutes ensemble : `sequences[]` porte l'index de chaque ligne du
		 * formulaire, et les champs de la ligne sont `startAt[i]`, `endAt[i]`, `mode[i]` et
		 * `place[i]`. Chaque ligne se construit comme une séance (`DateSequence::properties()`), ses
		 * refus nommés sur son propre champ (`startAt[i]`), et toutes les lignes sont construites
		 * avant de conclure, pour que l'écran montre chaque refus d'un coup. Une ligne refusée
		 * arrête la propriété sans refus de plus (`PropertySkip`) : les contrôles d'ensemble, qui
		 * suivent, ne jugent que des lignes construites. La date reçoit ses séances et ses bornes,
		 * le début de la première et la fin de la dernière ; `DateLib` les écrit.
		 */
		$l->property('sequences')
			// Avant toute construction : une entrée de mille lignes ne construit rien.
			->addBeforeCast('tooMany', fn(mixed $sequences): bool => (
				is_array($sequences) === FALSE or
				count($sequences) <= DateSequence::MAX_BY_DATE
			))
			->replaceCheck(function(mixed &$sequences, \PropertyList $l): bool {

				if(is_array($sequences) === FALSE) {
					$sequences = new \Collection();
					return TRUE;
				}

				// array_unique() compare en chaîne : un index posté en tableau (`sequences[][x]`) doit
				// être refusé avant, sinon PHP lève au lieu de rendre le refus du schéma.
				foreach($sequences as $index) {
					if(is_string($index) === FALSE and is_int($index) === FALSE) {
						return FALSE;
					}
				}

				$built = [];

				$refused = FALSE;

				foreach(array_unique($sequences) as $index) {

					$eDateSequence = new DateSequence();

					$lDateSequence = new \PropertyList('create');
					$eDateSequence->buildIndex(DateSequenceLib::getPropertiesCreate(), $l->input, $index, $lDateSequence);

					if($lDateSequence->isBuilt(DateSequenceLib::getPropertiesCreate()) === FALSE) {
						$refused = TRUE;
						continue;
					}

					$built[] = $eDateSequence;

				}

				if($refused) {
					throw new \PropertySkip();
				}

				usort($built, fn(DateSequence $eDateSequence1, DateSequence $eDateSequence2) => strcmp($eDateSequence1['startAt'], $eDateSequence2['startAt']));

				$sequences = new \Collection($built);

				return TRUE;

			})
			->addAfterCheck('none', fn(\Collection $cDateSequence): bool => $cDateSequence->notEmpty())
			// Triées par leur début, deux séances se chevauchent quand l'une commence avant la fin de
			// la précédente : une séance ne passant pas minuit, seules celles d'un même jour le peuvent.
			->addAfterCheck('overlap', function(\Collection $cDateSequence): bool {

				$endAt = NULL;

				foreach($cDateSequence as $eDateSequence) {

					if($endAt !== NULL and $eDateSequence['startAt'] < $endAt) {
						return FALSE;
					}

					$endAt = $eDateSequence['endAt'];

				}

				return TRUE;

			})
			->replaceSet(function(\Collection $cDateSequence): void {

				$this['cDateSequence'] = $cDateSequence;
				$this['startAt'] = $cDateSequence->first()['startAt'];
				$this['endAt'] = $cDateSequence->last()['endAt'];

			});

		// Les mêmes règles que l'offre d'une formation en ligne, dont `Course::properties()` donne les
		// raisons : le paiement en direct s'écrit selon la place de la formation au catalogue.
		$l->property('offer')
			->addAfterCast('circuit', function(?string &$offer): bool {
				if(in_array($offer, [Date::NETWORK, Date::NONE], TRUE)) {
					$offer = $this['course']->getOfferDirect();
				}
				return TRUE;
			})
			->addAfterCheck('paid', fn(string $offer): bool => (
				$offer !== Date::TRAINEE or
				$this->acceptPaidOffer()
			))
			// Le stagiaire paie par la connexion Stripe du réseau : sans elle, aucun lien de paiement
			// ne se crée. Une offre déjà posée se garde, la connexion pouvant revenir.
			->addAfterCheck('account', fn(string $offer): bool => (
				$offer !== Date::TRAINEE or
				$offer === $this['offer'] or
				CommunityLib::acceptOnlinePayment($this['course']['community'])
			))
			// Un prix écrit sur une inscription est dû au réseau : changer l'offre le rendrait faux.
			->addAfterCheck('enrolled', fn(string $offer): bool => (
				$offer === $this['offer'] or
				$this->exists() === FALSE or
				DateEnrollmentLib::existsPricedByDate($this) === FALSE
			))
			->addAfterCheck('priced', fn(string $offer): bool => (
				$offer !== Date::TRAINEE or
				$this->acceptTraineeOffer()
			));

		// L'écran saisit des heures au pas de 0,5 et la colonne compte en minutes, comme les leçons
		// (`CourseUi::getDuration()`) : la conversion précède le cast.
		$l->property('minutes')
			->addBeforeCast('hours', fn(mixed &$value): bool => Date::castHours($value))
			// Une durée vidée retombe sur celle des horaires, qui ne doit pas plus passer sous les
			// heures déjà saisies d'une personne. Le refus nomme la personne : il passe par une
			// exception, seule voie qui porte des arguments jusqu'au message.
			->addAfterCheck('attended', function(?int $minutes): bool {

				if($this->exists() === FALSE) {
					return TRUE;
				}

				$eDateEnrollment = DateEnrollmentLib::getLongestAttendanceByDate($this);

				if(
					$eDateEnrollment->notEmpty() and
					($minutes ?? $this->getScheduleMinutes()) < $eDateEnrollment['attendedMinutes']
				) {
					throw new \FailException('learning\Date::minutes.attended', ['eDateEnrollment' => $eDateEnrollment]);
				}

				return TRUE;

			});

		// La copie d'une date ne reprend pas l'adresse de la réunion Zoom de la date copiée (décidé le 2026-11-30) :
		// ses inscrits entreraient dans la séance d'une autre date. Elle part sans lien, et le geste de l'écran lui
		// crée sa réunion. `zoomJoinUrl` est posé sur la date copiée par `VisioLib::fillZoomMeeting()`.
		$l->property('link')
			->addAfterCheck('zoomCopied', function(?string $link): bool {

				// Seul l'ajout d'une date depuis le panneau dit d'où il copie (`date.p.php`) : un script de recette qui
				// construit une date ne copie rien.
				if(
					$this->exists() or
					$this->offsetExists('eDateSource') === FALSE
				) {
					return TRUE;
				}

				return (
					$link === NULL or
					$this['eDateSource']->empty() or
					$link !== $this['eDateSource']['zoomJoinUrl']
				);

			});

		// Le pendant de `Course::externalUrl.uncovered` : une date ajoutée ou modifiée après coup sur une
		// formation sans page redemande la sienne (décision du 01/10/2026).
		$l->property('externalUrl')
			->addAfterCheck('uncovered', fn(?string $externalUrl): bool => (
				$externalUrl !== NULL or
				$this->requiresExternalUrl() === FALSE
			));

		/**
		 * Une date suit sa formation ou porte ses propres prix et financements. Sur non, les quatre
		 * valeurs s'écrivent NULL quoi que postent les champs masqués par `field-toggle`, comme sous
		 * le `paid` de `Course::properties()` : la date relit celles de sa formation (`getPrice()`).
		 * `priceCustom` se construit avant elles (`DateLib::getPropertiesCreate()`).
		 *
		 * Le montant « Autre public » d'une date payée par le stagiaire est celui qu'encaisse le
		 * paiement en ligne, le pendant de `Course::price.trainee` : il n'est ni vide ni à 0. Revenir
		 * à la formation se refuse donc quand elle n'en a pas, sur le oui / non, seul champ visible
		 * sur non ; personnalisée, la date le juge sur son propre montant. À la création, `offer`
		 * n'est ni posté ni posé : `DateLib::create()` le décide après le build, d'après le montant
		 * que la date lit.
		 *
		 * Le panneau de la date poste le paiement avec les prix, et `offer` se construit après eux
		 * (`date.p.php`) : son étape `priced` juge alors le montant posté contre le paiement posté, et
		 * ces deux étapes, qui ne connaissent que le paiement d'avant, se taisent.
		 */
		$l->property('priceCustom')
			->addAfterCheck('trainee', fn(bool $priceCustom, \PropertyList $l): bool => (
				$priceCustom or
				$this->exists() === FALSE or
				$l->hasProperty('offer') or
				$this['offer'] !== Date::TRAINEE or
				(
					$this['course']['price'] !== NULL and
					$this['course']['price'] > 0
				)
			));

		foreach(['priceFunded', 'price', 'funding', 'fundingNote'] as $property) {

			$l->property($property)
				->addBeforeCast('inherit', function(mixed &$value, \PropertyList $l): bool {

					if($l->isInvalid('priceCustom')) {
						throw new \PropertySkip();
					}

					if(
						$l->isBuilt('priceCustom') and
						$this['priceCustom'] === FALSE
					) {
						$value = NULL;
					}

					return TRUE;

				});

		}

		$l->property('price')
			->addAfterCheck('trainee', fn(?float $price, \PropertyList $l): bool => (
				$this->exists() === FALSE or
				$l->hasProperty('offer') or
				$this['offer'] !== Date::TRAINEE or
				$this['priceCustom'] === FALSE or
				(
					$price !== NULL and
					$price > 0
				)
			));

		// Qui anime la date est une personne de sa formation, que la page pose (`cStaff`) : une
		// personne désactivée n'y est plus proposée, sauf à la date qu'elle anime déjà. La valeur
		// construite, qui ne porte qu'un identifiant, devient la personne chargée. Une personne
		// retirée de la formation pendant le choix est refusée sous verrou par `DateLib::update()`.
		$l->property('supervisor')
			->addAfterCheck('owned', function(Supervisor &$eSupervisor): bool {

				if($eSupervisor->empty()) {
					return TRUE;
				}

				$this->expects(['cStaff', 'supervisor']);

				$eStaff = $this['cStaff']->find(fn(Staff $eStaff) => $eStaff['supervisor']['id'] === $eSupervisor['id'])->first();

				if($eStaff === NULL) {
					return FALSE;
				}

				if(
					$eStaff['supervisor']['status'] !== Supervisor::ACTIVE and
					($this['supervisor']->empty() or $this['supervisor']['id'] !== $eSupervisor['id'])
				) {
					return FALSE;
				}

				$eSupervisor = $eStaff['supervisor'];

				return TRUE;

			});

		// La raison est celle de `Course::funding.none`.
		$l->property('funding')
			->addAfterCast('none', function(?\Set &$funding): bool {
				if($funding !== NULL and $funding->get() === 0) {
					$funding = NULL;
				}
				return TRUE;
			});

		// `seats` se construit avant elle (`DateLib::getPropertiesCreate()`), et refusé, il dit déjà
		// l'erreur : il n'y a rien à quoi comparer.
		$l->property('seatsVivea')
			->addAfterCheck('aboveSeats', fn(?int $seatsVivea, \PropertyList $l): bool => (
				$seatsVivea === NULL or
				$l->isBuilt('seats') === FALSE or
				$this['seats'] === NULL or
				$seatsVivea <= $this['seats']
			));

	}

}
?>
