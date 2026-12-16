<?php
namespace learning;

/**
 * L'inscription à une date : le panneau et la marque d'état de la personne sur la fiche, la liste
 * des inscrits du réseau et son export, les réglages du réseau, et les e-mails de chaque changement
 * d'état.
 */
class DateEnrollmentUi {

	public function __construct() {
		\Asset::css('learning', 'learning.css');
		\Asset::js('learning', 'learning.js');
	}

	/**
	 * La page d'une date, où se suivent ses inscrits, qui garde l'origine de l'éditeur d'où l'on vient
	 * (`CourseUi::ORIGINS`) pour que son retour la lui rende.
	 */
	public static function urlList(Date $eDate, string $origin = ''): string {
		return '/formation/date/'.$eDate['id'].($origin === '' ? '' : '?origin='.$origin);
	}

	public static function urlExport(Date $eDate): string {
		return '/learning/dateEnrollment:export?id='.$eDate['id'];
	}

	public static function urlPresence(DateEnrollment $eDateEnrollment): string {
		return '/formation/date/inscription/'.$eDateEnrollment['id'].'/attestation';
	}

	public static function urlSheet(Date $eDate): string {
		return '/formation/date/'.$eDate['id'].'/emargement';
	}

	/**
	 * Ce que la pile d'une date porte à droite sur la fiche : la marque de la ligne ouverte de la
	 * personne, qui s'ouvre sur le seul geste qu'elle a, ou le bouton qui l'inscrit. Rien sur une
	 * date annulée, ni pour qui ne peut pas s'y inscrire. Une formation qui inscrit sur le site de
	 * l'organisme y mène, sauf la ligne déjà ouverte, qui reste gérée ici (lot annuaire). Inscriptions
	 * closes ou en pause, aucun geste ne s'offre, pas même le site de l'organisme : la fiche le dit
	 * dans ses chiffres, et la ligne déjà ouverte reste montrée.
	 *
	 * Un visiteur sans compte n'a pas le panneau, qui demande d'être connecté : le même bouton le
	 * mène à la page publique de la date (L10c), où l'inscription se fait sans compte sous la même
	 * garde d'état. Une place que la personne paie y mène aussi le compte connecté, seul parcours qui
	 * mène au paiement ; une autre date garde le panneau, même si la page publique sert aussi un
	 * compte, sous son identité et au nom d'une de ses structures. `eCommunity`, le réseau de
	 * l'adresse, est posé par la page. Son
	 * libellé est celui de la page publique, « S'inscrire à cette date » : la barre du visiteur
	 * propose déjà « S'inscrire » pour créer un compte.
	 */
	public function getFicheAction(Date $eDate): string {

		$eDateEnrollment = $eDate['eDateEnrollment'];

		if($eDateEnrollment->isOpen()) {
			return $this->getMine($eDateEnrollment);
		}

		if(
			$eDate->isEnrollmentEnded() or
			$eDate->isEnrollmentPaused()
		) {
			return '';
		}

		if($eDate['course']->isExternal()) {
			return CourseUi::getExternalLink($eDate->getExternalUrl());
		}

		if($eDateEnrollment->assertCreate()) {

			// Aucune structure de la personne ne remplit les critères que lit la base commune : la fiche
			// dit pourquoi sous « Dates » (`DateUi::getFicheSection()`).
			if(
				$eDate['course']->hasChecks() and
				$eDate['course']['cStructureEligible']->empty()
			) {
				return '';
			}

			// Une place que la personne paie passe par le parcours public de la date, seul à mener au
			// paiement : le panneau du membre la refuse (`dateEnrollment.p.php`).
			if($eDate['offer'] === Date::TRAINEE) {
				$url = DatePublicUi::urlQuery(DatePublicUi::urlDate($eDate['eCommunity'], $eDate), ['step' => 2], FALSE);
			} else {
				$url = '/learning/dateEnrollment:create?date='.$eDate['id'];
			}

			$label = s("S'inscrire");
		} else if(
			$eDateEnrollment['user']->empty() and
			$eDateEnrollment->acceptCreate()
		) {
			// Le formulaire, comme depuis la liste publique : la fiche vient de dire la formation.
			$url = DatePublicUi::urlQuery(DatePublicUi::urlDate($eDate['eCommunity'], $eDate), ['step' => 2], FALSE);
			$label = s("S'inscrire à cette date");
		} else {
			return '';
		}

		if($eDate->isComplete()) {
			return '';
		}

		if($eDate->isWaitingForNew()) {
			return '<a href="'.$url.'" class="btn btn-outline-primary">'.\Asset::icon('hourglass-split').' '.s("Liste d'attente").'</a>';
		}

		return '<a href="'.$url.'" class="btn btn-outline-primary">'.\Asset::icon('person-plus').' '.$label.'</a>';

	}

	/**
	 * Le rappel de Mes formations, un bloc par questionnaire de satisfaction encore ouvert, qui mène à
	 * la page de l'e-mail, par le jeton de la ligne.
	 */
	public function getMineSurveys(\Collection $cDateEnrollment): string {

		$h = '';

		foreach($cDateEnrollment as $eDateEnrollment) {

			$h .= '<div class="util-block-todo mt-1">';
				$h .= '<div class="util-block-info-text">'.s("Votre avis sur la formation {course} {day} est attendu.", ['course' => '<b>'.encode($eDateEnrollment['date']['course']['name']).'</b>', 'day' => self::getDayOf($eDateEnrollment)]).'</div>';
				$h .= '<div class="util-block-info-actions"><a href="'.DatePublicUi::urlSurvey($eDateEnrollment['eCommunity'], $eDateEnrollment['token']).'" class="btn">'.s("Donner mon avis").'</a></div>';
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * L'adresse où une personne retrouve une de ses inscriptions : la fiche de la formation publiée une
	 * fois sa place confirmée, la page de l'inscription sinon, la fiche ne s'ouvrant ni à une demande ni
	 * à une attente (`Course::assertTraineeRead()`). Sans jeton, l'inscription vient du panneau du
	 * membre et n'a pas sa page : celle de la date la montre à son compte. Le réseau des tutoriels n'a
	 * pas de page publique : la fiche y est la seule adresse. NULL pour une ligne annulée sans jeton :
	 * il n'y a plus rien à y faire, et la page de la date rouvrirait le formulaire d'inscription.
	 */
	public static function urlMine(DateEnrollment $eDateEnrollment): ?string {

		$eDateEnrollment->expects(['status', 'eCommunity']);

		if(
			$eDateEnrollment['status'] === DateEnrollment::CANCELED and
			$eDateEnrollment->isPublic() === FALSE
		) {
			return NULL;
		}

		$eDate = $eDateEnrollment['date'];
		$eCourse = $eDate['course'];

		if(
			$eCourse->isInTutorialNetwork() or
			(
				$eDateEnrollment['status'] === DateEnrollment::CONFIRMED and
				$eCourse['status'] === Course::PUBLISHED
			)
		) {
			return CourseUi::url($eCourse);
		}

		return $eDateEnrollment->isPublic()
			? DatePublicUi::urlEnrollment($eDateEnrollment['eCommunity'], $eDateEnrollment['token'])
			: DatePublicUi::urlDate($eDateEnrollment['eCommunity'], $eDate);

	}

	/**
	 * La section « Mes inscriptions » de Mes formations : une date par bloc, la formation, ses
	 * horaires et la structure au nom de laquelle la personne s'est inscrite, et dans le coin
	 * l'état, qui s'annule au clic. Une ligne annulée garde sa place dans l'ordre des dates jusqu'à la
	 * fin de la sienne, et dit par qui et quand (`DateEnrollmentLib::getUpcomingByUser()`). Rien quand la
	 * personne n'a aucune inscription à venir.
	 */
	public function getMineList(\Collection $cDateEnrollment): string {

		if($cDateEnrollment->empty()) {
			return '';
		}

		$h = '<div id="learning-mine-enrollments">';

			$h .= \main\DesignUi::getTitle('h2', s("Mes inscriptions").' '.\main\DesignUi::getCounter($cDateEnrollment->count()), class: 'mt-2');

			foreach($cDateEnrollment as $eDateEnrollment) {

				$eDate = $eDateEnrollment['date'];

				$h .= '<div class="util-deck mb-1">';
					$more = $eDateEnrollment['structure']->notEmpty() ? '<p class="util-annotation">'.s("Au nom de {value}", encode($eDateEnrollment['structure']['name'])).'</p>' : '';

					if($eDateEnrollment->isOpen()) {
						$more .= self::getWaitingEnded($eDateEnrollment, $eDateEnrollment['eCommunity']);
						$line = DateUi::getLine($eDate, $eDateEnrollment);
						$aside = $this->getMineListStatus($eDateEnrollment);
					} else {
						// Le lien de la visio et son attente ne concernent plus une ligne annulée
						$more .= '<p class="util-annotation">'.self::getCanceledText($eDateEnrollment, encode($eDate['course']['community']['name'])).'</p>';
						$line = DateUi::getLine($eDate);
						$aside = '<span class="badge badge-canceled badge-dot">'.s("Annulée").'</span>';
					}

					$url = self::urlMine($eDateEnrollment);

					$h .= \main\DesignUi::getDeckHeadVisual(
						\util\DateUi::calendar($eDate['startAt']),
						($url === NULL) ? encode($eDate['course']['name']) : '<a href="'.$url.'">'.encode($eDate['course']['name']).'</a>',
						DateUi::getDays($eDate).' · '.$line,
						aside: $aside,
						more: $more
					);
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'état d'une inscription dans Mes formations, comme celui d'une vente
	 * (`SaleUi::getPreparationStatusForUpdate()`) : le badge s'ouvre sur le seul état où la personne
	 * peut l'amener, annulée, avec la confirmation de la fiche (`getMineTexts()`).
	 */
	protected function getMineListStatus(DateEnrollment $eDateEnrollment): string {

		[$label, $class, , $confirm] = self::getMineTexts($eDateEnrollment['status'], $eDateEnrollment['losesLessons']);

		if($eDateEnrollment->acceptCancelMine() === FALSE) {
			return '<span class="badge '.$class.'">'.$label.'</span>';
		}

		$h = '<a class="btn btn-badge btn-sm badge '.$class.' dropdown-toggle" data-dropdown="bottom-end">'.$label.'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<a data-ajax="/learning/dateEnrollment:doCancel" post-id="'.$eDateEnrollment['id'].'" post-origin="mine" class="dropdown-item" data-confirm="'.$confirm.'" data-waiter>'.\Asset::icon('arrow-right').'  <span class="badge badge-canceled">'.s("Annuler").'</span></a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * « Demande envoyée » côté personne dit l'état que le réseau lit « À confirmer » : le même
	 * état vu de chaque côté. Sous l'état, le niveau de départ tant qu'il se donne
	 * (`DateEnrollment::acceptLevel()`).
	 */
	protected function getMine(DateEnrollment $eDateEnrollment): string {

		[$label, $class, $action, $confirm] = self::getMineTexts($eDateEnrollment['status'], $eDateEnrollment['losesLessons']);

		if($eDateEnrollment->acceptCancelMine() === FALSE) {
			return '<span class="btn btn-badge badge '.$class.'">'.$label.'</span>'.self::getWaitingEnded($eDateEnrollment, $eDateEnrollment['eCommunity']).self::getLevelLink($eDateEnrollment);
		}

		$h = '<a class="btn btn-badge badge '.$class.' dropdown-toggle" data-dropdown="bottom-end">'.$label.'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">'.DateUi::getDays($eDateEnrollment['date']).'</div>';
			$h .= '<a data-ajax="/learning/dateEnrollment:doCancel" post-id="'.$eDateEnrollment['id'].'" class="dropdown-item" data-confirm="'.$confirm.'" data-waiter>'.$action.'</a>';
		$h .= '</div>';
		$h .= self::getWaitingEnded($eDateEnrollment, $eDateEnrollment['eCommunity']);
		$h .= self::getLevelLink($eDateEnrollment);

		return $h;

	}

	/**
	 * Le panneau du niveau de départ, que le membre l'ait donné ou non : une porte de plus à côté de
	 * l'état, que le téléphone range en colonnes égales (`util-deck-doors`), d'où un libellé court.
	 */
	protected static function getLevelLink(DateEnrollment $eDateEnrollment): string {

		$eDateEnrollment->expects(['cObjectiveAnswerBefore']);

		if($eDateEnrollment->acceptLevel() === FALSE) {
			return '';
		}

		return '<a href="/learning/dateEnrollment:updateLevel?id='.$eDateEnrollment['id'].'" class="btn btn-sm btn-outline-primary">'.($eDateEnrollment['cObjectiveAnswerBefore']->empty() ? s("Indiquer mon niveau") : s("Modifier mon niveau")).'</a>';

	}

	/**
	 * Sous le badge d'une attente dont la date a clos ses inscriptions sur la fiche, et sous la ligne
	 * de la date dans Mes formations et sur la page publique de la ligne
	 * (`DatePublicUi::getEnrollmentDeck()`), où le badge est à droite ou dans le titre. Une place qui
	 * se libère ne va plus d'office à la liste d'attente (décidé le 2026-11-18), et l'équipe peut
	 * encore en donner une : le texte ne dit pas qu'aucune place ne viendra. `$eCommunity` est le
	 * réseau de la formation, posé par `DateEnrollmentLib::fillWaitingEnded()`,
	 * `DateEnrollmentLib::getUpcomingByUser()` ou la page publique.
	 */
	public static function getWaitingEnded(DateEnrollment $eDateEnrollment, \structure\Community $eCommunity): string {

		$eDate = $eDateEnrollment['date'];

		if(
			$eDateEnrollment['status'] !== DateEnrollment::WAITING or
			$eDate->isEnrollmentEnded() === FALSE
		) {
			return '';
		}

		$text = $eCommunity['learningAdvanceWaiting']
			? s("Les inscriptions à cette date sont closes. Une place qui se libère ne revient plus à la liste d'attente.")
			: s("Les inscriptions à cette date sont closes.");

		return '<div class="util-annotation mt-1">'.$text.'</div>';

	}

	/**
	 * L'état d'une ligne ouverte vu par la personne, et son geste d'annulation : le badge, sa classe,
	 * le libellé du geste et sa confirmation. Les mêmes sur la fiche et sur la page ouverte par le lien
	 * de l'e-mail (`DatePublicUi`), pour qu'on y reconnaisse le même écran. `$losesLessons`, posé par
	 * la page (`DateEnrollmentLib::losesLessons()`), ajoute à la confirmation que l'accès aux leçons
	 * s'arrête ; il n'est vrai que sur une ligne confirmée.
	 *
	 * @return array{string, string, string, string}
	 */
	public static function getMineTexts(string $status, bool $losesLessons = FALSE): array {

		return match($status) {
			DateEnrollment::REQUESTED => [s("Demande envoyée"), 'badge-info', s("Annuler ma demande"), s("Annuler votre demande d'inscription à cette date ?")],
			DateEnrollment::CONFIRMED => [s("Confirmée"), 'badge-confirmed', s("Annuler mon inscription"), $losesLessons
				? s("Annuler votre inscription à cette date ? Votre place pourra revenir à une autre personne et vous n'aurez plus accès aux leçons de la formation. Votre progression vous sera rendue si votre inscription est de nouveau confirmée.")
				: s("Annuler votre inscription à cette date ? Votre place pourra revenir à une autre personne.")],
			DateEnrollment::WAITING => [s("En attente"), 'badge-info badge-outline', s("Quitter la liste d'attente"), s("Quitter la liste d'attente de cette date ?")],
		};

	}

	/**
	 * La lecture de la formation sur la fiche publique d'une date, dans l'ordre de la fiche de la
	 * formation, résumé compris : sur cette page, rien d'autre ne le montre, et le résumé de côté
	 * porte la date. La description suit le résumé sans intertitre : elle porte ses propres titres,
	 * et un intertitre de plus au-dessus d'eux les écrasait (décidé le 2026-12-13).
	 */
	public function getReading(Date $eDate, \Collection $cChapter, \Collection $cStaff): string {

		$eCourse = $eDate['course'];

		$h = '';

		if($eCourse['summary'] !== NULL) {
			$h .= '<p class="mt-2">'.encode($eCourse['summary']).'</p>';
		}

		if($eCourse['description'] !== NULL) {
			$h .= '<div class="mt-2">'.new \editor\EditorUi()->value($eCourse['description']).'</div>';
		}

		$objectives = CourseUi::getObjectives($eCourse);

		if($objectives !== NULL) {
			$h .= '<h3 class="mt-2">'.s("Ce que vous saurez faire").'</h3>';
			$h .= $objectives;
		}

		$h .= '<h3 class="mt-2">'.s("Pour qui").'</h3>';
		$h .= new CourseUi()->getAudience($eCourse, $cStaff);

		if($cChapter->notEmpty()) {
			$h .= '<h3 class="mt-2">'.s("Programme").'</h3>';
			$h .= new CourseUi()->getProgramHeads($eCourse, $cChapter);
		}

		return $h;

	}

	/**
	 * Les engagements, sous le reste du formulaire et juste avant son envoi, dans le panneau du membre
	 * comme sur la page publique, et sur la page d'une inscription ajoutée par l'équipe. Les cases
	 * forment un seul bloc, la présence, l'annulation au plus tôt, puis les conditions du réseau
	 * quand il en a écrit, pour se cocher l'une après l'autre sans qu'un texte les sépare (décidé le
	 * 2026-11-11) : le texte des conditions se lit donc au-dessus du bloc. Le bloc porte les noms de
	 * refus de ses cases, qui s'affichent donc sur lui, à la place que le cadriciel donne au refus
	 * d'un champ. Rien n'est coché d'avance, et rien ne se refuse côté client : `build()` juge les
	 * cases avec le reste.
	 *
	 * L'annulation au plus tôt ne se demande qu'avec le statut VIVEA (`$withVivea`), qui la juge
	 * (étape `cancel` de `vivea`) et dont la réponse la montre ou la cache
	 * (`LearningDate.changeVivea()`). La page d'une inscription ajoutée par l'équipe ne la porte
	 * donc pas : le statut y est déjà posé et son envoi ne construit pas `vivea`.
	 */
	public function getCommitmentFields(\util\FormUi $form, DateEnrollment $eDateEnrollment, bool $withVivea = FALSE): string {

		$eDate = $eDateEnrollment['date'];

		$h = '<h3 class="mt-2">'.s("Les engagements").'</h3>';

		$values = [
			[
				'value' => 'presence',
				'label' => self::getCommitmentLabel(self::getPresence($eDate), DateUi::getCommitmentLine($eDate))
			],
		];

		$wrapper = 'committedAt';

		if(
			$withVivea and
			self::hasViveaStatus($eDateEnrollment)
		) {

			$reason = $eDate->hasWaitingList() ? s("Ma place revient alors à une personne en attente.") : s("Ma place se libère alors.");

			$values[] = [
				'value' => 'cancel',
				'label' => self::getCommitmentLabel(s("Si je ne peux plus venir, j'annule mon inscription au plus tôt"), $reason)
			];

			$wrapper .= ' cancel';

		}

		if($eDateEnrollment->hasConditions()) {

			$h .= '<div class="mb-1">'.new \editor\EditorUi()->value($eDateEnrollment['eStructureCommunity']->getCommunity('learningConditions')).'</div>';

			$values[] = [
				'value' => 'conditions',
				'label' => s("J'accepte les conditions de {value}", encode($eDateEnrollment['eStructureCommunity']['name']))
			];

			$wrapper .= ' conditions';

		}

		$h .= $form->group(
			content: $form->checkboxes('commitment[]', $values, [], attributes: ['all' => FALSE]),
			attributes: ['data-wrapper' => $wrapper]
		);

		return $h;

	}

	/**
	 * Le rappel de ce que la personne paie à l'envoi, sous les engagements et juste au-dessus du
	 * bouton, sur le formulaire public seul (`DateEnrollmentLib::fillPaymentDue()`) : le prix toutes
	 * taxes comprises et son détail, le montant seul sur un réseau hors TVA ou sans taux. Sur une date
	 * où le statut VIVEA ou « Au nom de » décide du prix, il naît caché (`isPaymentDueHidden()`) et
	 * suit les réponses (`LearningDate.changePaymentDue()`), qui montre aussi, au nom d'une structure
	 * abonnée, le rappel du prix abonné, toujours né caché.
	 */
	public static function getPaymentDueNotice(DateEnrollment $eDateEnrollment): string {

		if($eDateEnrollment['paymentDue'] === NULL) {
			return '';
		}

		$h = self::getPaymentDueBlock($eDateEnrollment['paymentDue'], 'public', self::isPaymentDueHidden($eDateEnrollment));

		if($eDateEnrollment['paymentDueSubscribed'] !== NULL) {
			$h .= self::getPaymentDueBlock($eDateEnrollment['paymentDueSubscribed'], 'subscribed', TRUE);
		}

		return $h;

	}

	/**
	 * Le rappel du prix d'une place réglée directement au réseau, à la place de celui du paiement en
	 * ligne et sous les mêmes règles d'affichage (`DateEnrollmentLib::fillPaymentOffline()`,
	 * `LearningDate.changePaymentDue()`) : il ne se lit que si le statut choisi a un prix à régler.
	 */
	public static function getPaymentOfflineNotice(DateEnrollment $eDateEnrollment): string {

		$community = encode($eDateEnrollment['eStructureCommunity']['name']);

		$h = '';

		if($eDateEnrollment['paymentOffline'] !== NULL) {
			$h .= self::getPaymentOfflineBlock($eDateEnrollment['paymentOffline'], $community, 'public', self::isPaymentDueHidden($eDateEnrollment));
		}

		if($eDateEnrollment['paymentOfflineSubscribed'] !== NULL) {
			$h .= self::getPaymentOfflineBlock($eDateEnrollment['paymentOfflineSubscribed'], $community, 'subscribed', TRUE);
		}

		return $h;

	}

	private static function getPaymentOfflineBlock(float $price, string $community, string $type, bool $hidden): string {

		$amount = s("Votre place coûte {value}.", '<b>'.\util\TextUi::money($price).'</b>');

		return '<div class="util-block-info mb-1'.($hidden ? ' hide' : '').'" data-payment-due="'.$type.'" onrender="LearningDate.changePaymentDue(this)">'.$amount.' '.s("Vous la réglerez directement à {value}.", $community).'</div>';

	}

	/**
	 * @param array{amountIncludingVat: float, amountExcludingVat: float, vat: float, vatRate: float} $paymentDue
	 */
	private static function getPaymentDueBlock(array $paymentDue, string $type, bool $hidden): string {

		$amountIncludingVat = '<b>'.\util\TextUi::money($paymentDue['amountIncludingVat']).'</b>';

		$amount = ($paymentDue['vatRate'] > 0.0)
			? s("Votre place coûte {amountIncludingVat} TTC, soit {amountExcludingVat} HT et {vat} de TVA à {vatRate}.", [
				'amountIncludingVat' => $amountIncludingVat,
				'amountExcludingVat' => \util\TextUi::money($paymentDue['amountExcludingVat']),
				'vat' => \util\TextUi::money($paymentDue['vat']),
				'vatRate' => \util\TextUi::pc($paymentDue['vatRate'], 1),
			])
			: s("Votre place coûte {value}.", $amountIncludingVat);

		return '<div class="util-block-info mb-1'.($hidden ? ' hide' : '').'" data-payment-due="'.$type.'" onrender="LearningDate.changePaymentDue(this)">'.$amount.' '.s("Vous payez par carte bancaire à l'étape suivante, et votre place est réservée dès le paiement reçu.").'</div>';

	}

	/**
	 * Le prix suit les réponses du formulaire, le statut VIVEA ou « Au nom de » : ce qui dépend de la
	 * place payée naît caché, et `LearningDate.changePaymentDue()` le montre.
	 */
	public static function isPaymentDueHidden(DateEnrollment $eDateEnrollment): bool {
		return (self::hasViveaStatus($eDateEnrollment) or $eDateEnrollment['date']->hasPriceSubscribed());
	}

	/**
	 * « Au nom de », le même champ sur le panneau du membre et sur la page publique d'un compte
	 * connecté (`DatePublicUi::getIdentityFields()`), sur `cStructure`, `cStructureRefused` et
	 * `isPersonal` que pose `DateEnrollmentLib::fillStructures()`. Les règles sont celles de
	 * `create()`.
	 *
	 * Une formation de `Course::hasChecks()` sans structure admise n'arrive pas ici : ses deux
	 * chemins rendent le refus à la place des champs, `create()` et `DatePublicUi::getSteps()`
	 * avant `getIdentityFields()`, puisqu'il n'y a rien à envoyer. Sous critères, `cStructure`
	 * porte donc au moins une structure.
	 */
	public static function getStructureField(\util\FormUi $form, DateEnrollment $eDateEnrollment): string {

		$eCourse = $eDateEnrollment['date']['course'];
		$withChecks = $eCourse->hasChecks();

		$h = '';

		if($eDateEnrollment['cStructure']->count() > 1) {
			$h .= $form->dynamicGroup($eDateEnrollment, 'structure');
		} else if($withChecks) {
			$eStructure = $eDateEnrollment['cStructure']->first();
			$h .= $form->group(self::p('structure')->label, '<b>'.encode($eStructure['name']).'</b>'.$form->hidden('structure', $eStructure));
		} else {
			$h .= $form->hidden('structure', $eDateEnrollment['cStructure']->empty() ? '' : $eDateEnrollment['cStructure']->first());
		}

		if($eDateEnrollment['cStructureRefused']->notEmpty()) {
			$h .= \util\FormUi::info(CourseUi::getChecksRefusalPartial($eCourse));
		}

		return $h;

	}

	/**
	 * Le panneau d'inscription du membre, ouvert directement sur le formulaire : la fiche d'où il
	 * vient a déjà dit la formation (décidé le 2026-11-11). Les champs personnels, « Au nom de », le
	 * statut, les questions du réseau, puis les engagements juste avant l'envoi, que `doCreate` juge
	 * avec le reste. L'état que prendra l'inscription (`$status`, le même calcul que l'écriture,
	 * `DateEnrollmentLib::getStatusForNew()`) choisit le titre, la note et le bouton d'envoi.
	 *
	 * « Au nom de » ne se demande qu'à un compte qui a plusieurs structures, la règle du bouton qui
	 * commence une formation en ligne (`EnrollmentUi::getStart()`) : la seule structure du compte, ou
	 * aucune, part en champ caché et passe par le même `build()`.
	 *
	 * Une formation de `Course::hasChecks()` ne s'ouvre pas à titre personnel : `cStructure` n'y
	 * porte que les structures qui remplissent ses critères, la seule s'écrit sous « Au nom de », et
	 * une phrase dit les critères de la formation dès qu'une structure est refusée
	 * (`cStructureRefused`). Sans structure admise, il n'y a rien à envoyer. `$origin`, posé par la page
	 * entière seule, voyage par l'envoi.
	 */
	public function create(DateEnrollment $eDateEnrollment, string $status, string $origin = ''): \Panel {

		$eDate = $eDateEnrollment['date'];

		// Le palier du formulaire public (`DatePublicUi::getSteps()`), qui porte les mêmes champs.
		$form = new \util\FormUi([
			'columnBreak' => 'sm'
		]);

		$h = self::getViveaForcedNotice($eDate);

		$h .= $form->hidden('date', $eDate);

		if($origin !== '') {
			$h .= $form->hidden('origin', $origin);
		}

		if(
			$eDate['course']->hasChecks() and
			$eDateEnrollment['cStructure']->empty()
		) {
			$h .= \util\FormUi::info(CourseUi::getChecksRefusal($eDate['course']));
		} else {

			[$note, $submit] = self::getSendTexts($eDateEnrollment, $status);

			$h .= self::getPersonalFields($form, $eDateEnrollment);

			$h .= self::getStructureField($form, $eDateEnrollment);
			$h .= self::getSubscriptionPriceField($form, $eDateEnrollment, online: TRUE, afterVivea: FALSE);

			$h .= self::getViveaFields($form, $eDateEnrollment);
			$h .= self::getSubscriptionPriceField($form, $eDateEnrollment, online: TRUE, afterVivea: TRUE);

			$h .= self::getTraineeField($form, $eDateEnrollment);
			$h .= self::getPersonalDetailFields($form, $eDateEnrollment);

			$h .= new EnrollmentAnswerUi()->getFields($form, $eDateEnrollment['cEnrollmentQuestion']);
			$h .= new ObjectiveAnswerUi()->getBeforeGroup($form, $eDateEnrollment['cObjective'], $eDateEnrollment['cObjectiveAnswer']);

			$h .= $this->getCommitmentFields($form, $eDateEnrollment, withVivea: TRUE);

			if($note !== NULL) {
				$h .= \util\FormUi::info($note);
			}

			$h .= $form->group(
				content: $form->submit($submit, ['data-waiter' => s("Envoi en cours...")])
			);

		}

		return new \Panel(
			id: 'panel-learning-date-enrollment',
			title: match($status) {
				DateEnrollment::REQUESTED, DateEnrollment::CONFIRMED => s("S'inscrire"),
				DateEnrollment::WAITING => s("Liste d'attente"),
			},
			subTitle: CourseUi::getTypeBadge($eDate['course']).encode($eDate['course']['name']),
			dialogOpen: $form->openAjax('/learning/dateEnrollment:doCreate', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h
		);

	}

	/**
	 * Le téléphone, en tête des champs personnels d'une inscription à une formation de réseau, sur
	 * une date, dans le panneau du membre comme sur la page publique, et sur une formation en ligne
	 * (`EnrollmentUi::create()`). Les autres suivent les réponses qui disent ce qui se demande
	 * (`getPersonalDetailFields()`). Avec un compte, ils arrivent préremplis par le compte, qui reçoit
	 * ce que la personne écrit (`DateEnrollmentLib::updateUser()`), et une phrase le dit, que la page
	 * publique tient déjà à la suite du nom du compte (`$notice` à FALSE).
	 *
	 * Le champ porte ce que l'écran ne lit dans aucune réponse, pour `LearningDate.changePersonal()`,
	 * qui montre, cache et marque d'un astérisque les champs comme `getPersonalAsked()` les demande :
	 * une place qui se paie, l'ajout par l'équipe, une formation en ligne.
	 */
	public static function getPersonalFields(\util\FormUi $form, DateEnrollment|Enrollment $e, bool $notice = TRUE): string {

		$h = '';

		// Une formation en ligne gratuite sans question VIVEA ne montre aucun champ personnel
		// (`LearningDate.changePersonal()`) : la phrase n'y aurait rien à dire.
		if(
			$notice and
			$e['eUserPersonal']->notEmpty() and
			(
				$e instanceof DateEnrollment or
				$e->isPriced() or
				$e->hasViveaQuestion()
			)
		) {
			$h .= '<p>'.self::getAccountNotice($e['eUserPersonal']).'</p>';
		}

		$h .= $form->dynamicGroup($e, 'phone*', function(\PropertyDescriber $d) use($e) {
			$d->attributes = [
				'data-personal-paid' => $e->isPriced() ? '1' : '0',
				'data-personal-community' => ($e instanceof DateEnrollment and $e['byCommunity']) ? '1' : '0',
				'data-personal-online' => ($e instanceof Enrollment) ? '1' : '0',
				'onrender' => 'LearningDate.changePersonal(this)'
			];
		});

		return $h;

	}

	/**
	 * La date de naissance, le sexe et l'adresse, après le statut VIVEA et le statut professionnel
	 * qui disent s'ils se demandent. L'adresse que le formulaire a prise au siège de la structure
	 * cochée le dit sous le champ (`DateEnrollmentLib::prepareStructureAddress()`), et suit « Au nom
	 * de » tant que la personne ne l'a pas modifiée (`LearningDate.changeStructureAddress()`).
	 */
	public static function getPersonalDetailFields(\util\FormUi $form, DateEnrollment|Enrollment $e): string {

		$e->expects(['eStructureAddress', 'structureAddressFollows']);

		$h = $form->dynamicGroups($e, ['birthDate*', 'sex*']);

		$label = s("Adresse postale").\util\FormUi::asterisk();

		if($e['structureAddressFollows']) {

			$eStructure = $e['eStructureAddress'];

			$label .= '<div class="form-info'.($eStructure->empty() ? ' hide' : '').'" data-structure-address="'.encode(json_encode(self::getStructureAddress($eStructure))).'">';
				$label .= s("C'est l'adresse de {value}. Modifiez-la si besoin.", '<span data-structure-address-name>'.($eStructure->empty() ? '' : encode($eStructure['name'])).'</span>');
			$label .= '</div>';

		}

		$h .= $form->addressGroup($label, 'delivery', $e, ['country' => FALSE]);

		return $h;

	}

	/**
	 * L'adresse du siège qu'une structure de « Au nom de » prête au formulaire, vide sans structure ou
	 * sans adresse.
	 */
	public static function getStructureAddress(\structure\Structure $eStructure): array {

		if(
			$eStructure->empty() or
			$eStructure->hasLegalAddress() === FALSE
		) {
			return ['', '', '', ''];
		}

		return [$eStructure['legalStreet1'], $eStructure['legalStreet2'] ?? '', $eStructure['legalPostcode'], $eStructure['legalCity']];

	}

	/**
	 * Les choix de « Au nom de ». Quand l'adresse suit la structure cochée, chacun porte l'adresse du
	 * siège qu'il prête au formulaire, vide pour « à titre personnel ».
	 */
	public static function getStructureValues(DateEnrollment|Enrollment $e, bool $personal, bool $personalChecked): array {

		$e->expects(['cStructure', 'structureAddressFollows']);

		$attributes = fn(\structure\Structure $eStructure): array => $e['structureAddressFollows'] ?
			['data-address' => json_encode(self::getStructureAddress($eStructure))] :
			[];

		$values = [];

		foreach($e['cStructure'] as $eStructure) {
			$values[] = ['value' => $eStructure['id'], 'label' => encode($eStructure['name']), 'attributes' => $attributes($eStructure)];
		}

		// `FormUi::inputRadio()` compare la valeur à (string) NULL, soit '', et cocherait ce choix dès
		// qu'aucune structure ne l'est : un élément vide ne distingue pas « rien de choisi » de « Aucune ».
		if($personal) {
			$values[] = ['value' => '', 'label' => s("Aucune, à titre personnel"), 'attributes' => ['checked' => $personalChecked] + $attributes(new \structure\Structure())];
		}

		return $values;

	}

	/**
	 * Le statut professionnel. « Non précisé » le laisse vide là où il ne s'exige pas, et se coche
	 * d'office quand rien ne l'est ; « Aucun de ces statuts » répond à une place qui se paie. Les deux
	 * postent une chaîne vide, que `DateEnrollment::properties()` distingue d'un statut non choisi, et
	 * aucun ne se coche à la lecture d'un statut vide : il ne dit pas lequel des deux.
	 * `LearningDate.changePersonal()` montre celui que la réponse VIVEA admet.
	 */
	public static function getTraineeField(\util\FormUi $form, DateEnrollment $e): string {

		return $form->dynamicGroup($e, 'trainee*', function(\PropertyDescriber $d) use($e) {

			$d->values = array_merge(
				[['value' => '', 'label' => s("Non précisé"), 'attributes' => ['id' => 'trainee-none', 'data-trainee' => 'none', 'checked' => ($e['trainee'] === NULL)]]],
				array_map(fn(string $value, string $label) => ['value' => $value, 'label' => $label], array_keys($d->values), $d->values),
				[['value' => '', 'label' => s("Aucun de ces statuts"), 'attributes' => ['id' => 'trainee-other', 'data-trainee' => 'other', 'checked' => FALSE]]]
			);

			$d->attributes = [
				'oninput' => 'LearningDate.changePersonal(this)'
			];

		});

	}

	// Le compte d'un administrateur garde son téléphone (`DateEnrollmentLib::updateUser()`)
	public static function getAccountNotice(\user\User $eUser): string {

		if($eUser->isSuperAccount()) {
			return s("Votre compte garde les coordonnées que vous saisissez ici pour vos prochaines inscriptions, sauf le téléphone.");
		}

		return s("Votre compte garde les coordonnées que vous saisissez ici pour vos prochaines inscriptions.");

	}

	/**
	 * Les questions VIVEA du formulaire d'inscription. Les places finançables prises sans liste, la question n'a plus
	 * qu'une réponse : elle part en champ caché et le serveur refuse l'autre sous le verrou, car un
	 * compte lu ici n'est plus sûr à l'envoi.
	 *
	 * Pour l'équipe qui ajoute une personne (`$byCommunity`), les places finançables prises suffisent,
	 * liste d'attente ou non : `DateEnrollmentLib::createByCommunity()` refuse alors une finançable au
	 * lieu de la mettre en attente. Le formulaire n'a pas d'engagements : les questions se basculent
	 * sans la case d'annulation au plus tôt (`LearningDate.changeViveaByCommunity()`), et le prix suit
	 * le statut.
	 */
	public static function getViveaFields(\util\FormUi $form, DateEnrollment $eDateEnrollment, bool $byCommunity = FALSE): string {

		if($eDateEnrollment->hasViveaQuestion() === FALSE) {
			return '';
		}

		if($byCommunity) {

			$eDate = $eDateEnrollment['date'];

			if($eDate->isViveaFull()) {
				return $form->hidden('vivea', DateEnrollment::PUBLIC).'<div class="util-block-info mb-1">'.s("Les places financées par VIVEA sont prises, la personne s'inscrit en non finançable.").'</div>';
			}

			$h = $form->dynamicGroup($eDateEnrollment, 'vivea*', function(\PropertyDescriber $d) use($eDate) {

				$d->attributes = ['oninput' => 'LearningDate.changeViveaByCommunity(this)', 'onrender' => 'LearningDate.changeViveaByCommunity(this)'];

				if($eDate['seatsVivea'] !== NULL) {
					$d->after = \util\FormUi::info(p("En non finançable, l'inscription ne compte plus dans la place finançable.", "En non finançable, l'inscription ne compte plus dans les {value} places finançables.", $eDate['seatsVivea']));
				}

			});

			$h .= $form->dynamicGroup($eDateEnrollment, 'viveaAlready*', function(\PropertyDescriber $d) {
				$d->attributes = ['oninput' => 'LearningDate.changeViveaByCommunity(this)'];
			});

			$h .= $form->dynamicGroup($eDateEnrollment, 'viveaChanged*');

			return $h;

		}

		// La même règle que la case d'annulation au plus tôt, que `LearningDate.changeVivea()` bascule
		// avec ces radios : sans elle, le script lèverait au rendu.
		if(self::hasViveaStatus($eDateEnrollment) === FALSE) {
			return $form->hidden('vivea', DateEnrollment::PUBLIC);
		}

		// « Je ne sais pas » ne se propose qu'à la personne qui s'inscrit : l'équipe pose un statut.
		$h = $form->dynamicGroup($eDateEnrollment, 'vivea*', function(\PropertyDescriber $d) {
			$d->values[DateEnrollment::VIVEA_UNSURE] = s("Je ne sais pas");
		});

		$h .= $form->dynamicGroups($eDateEnrollment, ['viveaAlready*', 'viveaChanged*']);

		return $h;

	}

	/**
	 * Le prix d'une formation qui a un prix abonné (`Date::hasPriceSubscribed()`), dans le formulaire
	 * d'inscription. Il dépend de « Au nom de » et, sur une date que VIVEA finance, du statut VIVEA :
	 * le groupe porte chacune de ses valeurs, et `LearningDate.changeSubscriptionPrice()` montre celle
	 * des réponses données. Il suit la dernière réponse qui le décide, le statut VIVEA quand la
	 * personne le choisit (`$afterVivea`), sinon « Au nom de ». Sans compte, la ferme tapée n'a pas
	 * d'abonnement à lire : le prix est celui de tous, avec le prix abonné. Sur une date que VIVEA
	 * finance, une personne finançable lit le prix financé, comme le veut la planche (`viveaform`) :
	 * la place finançable reste comptée. La raison d'un prix à payer dit comment il est réglé, sauf
	 * quand le rappel du prix au-dessus du bouton le dit (`getPaymentDueNotice()`).
	 */
	public static function getSubscriptionPriceField(\util\FormUi $form, DateEnrollment $eDateEnrollment, bool $online, bool $afterVivea): string {

		$eDate = $eDateEnrollment['date'];

		if(
			$eDate->hasPriceSubscribed() === FALSE or
			self::hasViveaStatus($eDateEnrollment) !== $afterVivea
		) {
			return '';
		}

		$price = CourseUi::getAmount($eDate->getPrice());
		$priceSubscribed = CourseUi::getAmount($eDate->getPriceSubscribed());

		// Sur le formulaire public d'une place payée à l'envoi ou réglée au réseau, le rappel du prix
		// au-dessus du bouton dit déjà comment elle est réglée (`getPaymentDueNotice()`,
		// `getPaymentOfflineNotice()`)
		if(
			($eDateEnrollment['paymentDue'] ?? NULL) !== NULL or
			($eDateEnrollment['paymentOffline'] ?? NULL) !== NULL
		) {
			$payment = '';
		} else {
			$payment = ' '.(CourseUi::isPaidOnline($eDate['course'], $eDate)
				? s("Réglé en ligne à l'inscription.")
				: s("Réglé directement à {value}.", encode($eDateEnrollment['eStructureCommunity']['name'])));
		}

		// [valeur, raison, structure abonnée]
		$values = [];

		if($online) {

			// Un prix abonné à 0 n'a rien à régler, et ne dit pas comment
			$paymentSubscribed = ($eDate->getPriceSubscribed() > 0.0) ? $payment : '';

			foreach($eDateEnrollment['cStructure'] as $eStructure) {
				$values['structure-'.$eStructure['id']] = $eStructure['subscribed']
					? [$priceSubscribed, s("{value} a un abonnement.", encode($eStructure['name'])).$paymentSubscribed, TRUE]
					: [$price, s("{value} n'a pas d'abonnement.", encode($eStructure['name'])).$payment, FALSE];
			}

			$values['personal'] = [$price, s("{value} au nom d'une structure qui a un abonnement.", $priceSubscribed).$payment, FALSE];
			$values['choose'] = [s("{priceSubscribed} ou {price}", ['priceSubscribed' => $priceSubscribed, 'price' => $price]), s("Selon la structure choisie"), FALSE];

		} else {
			$values['personal'] = [$price, s("{value} avec un compte, au nom d'une structure qui a un abonnement.", $priceSubscribed).$payment, FALSE];
		}

		if($afterVivea) {

			$priceFunded = $eDate->getPriceFunded() ?? 0.0;

			$values['farmer'] = ($priceFunded === 0.0)
				? [s("Gratuit"), s("Pris en charge par VIVEA."), FALSE]
				: [CourseUi::getAmount($priceFunded), '', FALSE];
			$values['vivea'] = [s("{funded} ou {price}", ['funded' => CourseUi::getAmount($priceFunded), 'price' => $price]), s("Selon votre statut VIVEA"), FALSE];

		}

		$h = '';

		foreach($values as $key => [$value, $reason, $subscribed]) {
			$h .= '<div class="hide" data-subscription-price="'.$key.'" data-subscribed="'.($subscribed ? '1' : '0').'">';
				$h .= '<div>'.$value.'</div>';
				if($reason !== '') {
					$h .= '<div class="util-annotation">'.$reason.'</div>';
				}
			$h .= '</div>';
		}

		return $form->group(s("Prix"), $h, ['data-wrapper' => 'subscriptionPrice', 'for' => FALSE, 'onrender' => 'LearningDate.changeSubscriptionPrice(this)']);

	}

	/**
	 * La personne choisit son statut VIVEA, et peut donc se dire finançable : c'est à elle seule que
	 * l'engagement d'annuler au plus tôt se demande (`getCommitmentFields()`).
	 */
	public static function hasViveaStatus(DateEnrollment $eDateEnrollment): bool {

		return (
			$eDateEnrollment->hasViveaQuestion() and
			$eDateEnrollment['date']->isViveaForcedPublic() === FALSE
		);

	}

	/**
	 * La phrase qui ouvre le formulaire d'inscription quand les places finançables sont prises. Le tarif seulement s'il
	 * y en a un à payer, et sauf `$withPrice` à FALSE : sur le formulaire public, le rappel du paiement en ligne
	 * (`getPaymentDueNotice()`) ou du règlement au réseau (`getPaymentOfflineNotice()`) le dit déjà au-dessus du bouton.
	 */
	public static function getViveaForcedNotice(Date $eDate, bool $withPrice = TRUE): string {

		if($eDate->isViveaForcedPublic() === FALSE) {
			return '';
		}

		$h = '<div class="util-block-info mb-1">';
			$h .= s("Les places financées par VIVEA sont prises.");

			if(
				$withPrice and
				$eDate->isFree() === FALSE and
				$eDate->getPrice() !== NULL
			) {
				$h .= ' '.s("Vous vous inscrivez au tarif de {value}.", CourseUi::getAmount($eDate->getPrice()));
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La phrase qui dit à la personne ce qu'elle réglera avec l'organisme, à la suite du texte qui
	 * confirme sa place, sur l'écran qui suit l'envoi comme dans les e-mails. Vide quand il n'y a rien
	 * à régler hors de Ouvretaferme (`DateEnrollment::getPriceOffline()`).
	 *
	 * `$community` : le nom du réseau, déjà encodé.
	 */
	public static function getPaymentOffline(DateEnrollment $eDateEnrollment, string $community): string {

		$text = self::getPaymentOfflineText($eDateEnrollment, $community);

		return ($text === NULL) ? '' : ' '.$text;

	}

	/**
	 * La même phrase seule, sous la date sur la page de l'inscription (`DatePublicUi::getEnrollmentDeck()`).
	 */
	public static function getPaymentOfflineText(DateEnrollment $eDateEnrollment, string $community): ?string {

		$price = $eDateEnrollment->getPriceOffline();

		if($price === NULL) {
			return NULL;
		}

		return s("Vous réglerez {price} directement à {community}.", ['price' => \util\TextUi::money($price), 'community' => $community]);

	}

	/**
	 * Par qui et quand une ligne a été annulée, sur la page de l'inscription et dans Mes formations.
	 *
	 * `$community` : le nom du réseau, déjà encodé.
	 */
	public static function getCanceledText(DateEnrollment $eDateEnrollment, string $community): string {

		$day = \util\DateUi::numeric($eDateEnrollment['canceledAt'], \util\DateUi::DATE);

		$isRequest = $eDateEnrollment->isRequest();
		$values = ['community' => $community, 'day' => $day];

		return match($eDateEnrollment['canceledBy']) {
			DateEnrollment::USER => $isRequest
				? s("Vous avez annulé votre demande le {value}.", $day)
				: s("Vous avez annulé votre inscription le {value}.", $day),
			DateEnrollment::COMMUNITY => $isRequest
				? s("{community} a annulé votre demande le {day}.", $values)
				: s("{community} a annulé votre inscription le {day}.", $values),
			DateEnrollment::DATE => s("{community} a annulé cette date le {day}.", $values)
		};

	}

	/**
	 * La phrase qui annonce le rappel d'avant la date, sur l'écran de retour du paiement, quand il
	 * partira (`DateEnrollmentLib::isRemindAhead()`).
	 */
	public static function getRemindAhead(): string {
		return s("Vous recevrez avant la formation les informations vous permettant d'y participer.");
	}

	/**
	 * Pourquoi la personne attend, en une phrase. Sur une date que VIVEA finance, il peut rester des
	 * places : « complète » y serait faux.
	 */
	public static function getWaitingReason(Date $eDate): string {

		if(self::isWaitingForASeat($eDate)) {
			return s("La date est complète.");
		}

		return $eDate->isViveaFull()
			? s("Les places financées par VIVEA sont prises.")
			: s("D'autres personnes attendent déjà une place.");

	}

	/**
	 * La liste d'attente de la date avance d'office : le réseau donne les places libérées
	 * automatiquement, jusqu'au dernier jour des inscriptions (décidé le 2026-11-18). Après, seule
	 * l'équipe donne une place, comme sur un réseau qui les donne à la main.
	 */
	public static function hasWaitingAdvance(\structure\Community $eCommunity, Date $eDate): bool {

		return (
			$eCommunity['learningAdvanceWaiting'] and
			$eDate->isEnrollmentEnded() === FALSE
		);

	}

	/**
	 * Ce qu'attend une personne de la liste quand elle avance d'office (`hasWaitingAdvance()`) : le
	 * dernier jour où une inscription passe encore (`Date::getEnrollmentLastDay()`), pas celui de la
	 * clôture.
	 */
	public static function getWaitingAdvance(Date $eDate): string {

		$day = $eDate->getEnrollmentLastDay();

		return s("Si une place se libère jusqu'au {day}, dernier jour des inscriptions, elle revient à la première personne de la liste, et un e-mail vous préviendra.", [
			'day' => mb_strtolower(DateUi::getDayName($day)).' '.\util\DateUi::textual($day, \util\DateUi::DATE)
		]);

	}

	private static function getWaitingMailReason(DateEnrollment $eDateEnrollment, array $values): string {

		$eDate = $eDateEnrollment['date'];

		if(self::isWaitingForASeat($eDate)) {
			return s("La date {day} de la formation « {course} » est complète.", $values);
		}

		return $eDate->isViveaFull()
			? s("Sur la date {day} de la formation « {course} », les places financées par VIVEA sont prises.", $values)
			: s("Sur la date {day} de la formation « {course} », d'autres personnes attendent déjà une place.", $values);

	}

	private static function isWaitingForASeat(Date $eDate): bool {

		return (
			$eDate->hasViveaFunding() === FALSE or
			$eDate->isFull()
		);

	}

	/**
	 * La note avant l'envoi et le bouton qui envoie, selon l'état que prendra l'inscription : dans
	 * le panneau du membre comme sur la page publique.
	 *
	 * @return array{0: ?string, 1: string}
	 */
	public static function getSendTexts(DateEnrollment $eDateEnrollment, string $status): array {

		$community = encode($eDateEnrollment['eStructureCommunity']['name']);

		return match($status) {
			DateEnrollment::REQUESTED => [
				s("{value} confirme chaque inscription. Un e-mail vous le dira.", $community),
				s("Envoyer la demande")
			],
			DateEnrollment::WAITING => [
				self::getWaitingReason($eDateEnrollment['date']).' '.s("Si une place se libère, {value} peut vous la donner, et un e-mail vous le dira.", $community),
				s("Rejoindre la liste d'attente")
			],
			DateEnrollment::CONFIRMED => [
				NULL,
				s("S'inscrire")
			],
		};

	}

	/**
	 * La présence que la date demande : en entier pour une visio ou une seule journée, chaque
	 * journée quand la date en couvre plusieurs aux mêmes heures et au même endroit, chaque séance
	 * sinon, que la phrase de `DateUi::getCommitmentLine()` énumère.
	 */
	protected static function getPresence(Date $eDate): string {

		$sequences = count(DateUi::getDistinctSequences($eDate));

		if($sequences > 1) {
			return match($sequences) {
				2 => s("Je participerai aux deux séances"),
				default => s("Je participerai aux {value} séances", $sequences),
			};
		}

		if($eDate->getModes() === [DateSequence::REMOTE]) {
			return s("Je suivrai la visio en entier");
		}

		$days = $eDate->countDays();

		return match($days) {
			1 => s("Je participerai à la formation en entier"),
			2 => s("Je participerai aux deux journées"),
			default => s("Je participerai aux {value} journées", $days),
		};

	}

	protected static function getCommitmentLabel(string $label, string $reason): string {
		return \util\FormUi::radioOption($label, $reason);
	}

	/**
	 * La tête de la liste, dans la bande de l'écran : la formation en titre et le retour à son
	 * éditeur en surtitre, avec l'origine qui l'y avait amené (`CourseUi::ORIGINS`). Ce que la date
	 * regardée est ouvre le contenu (`getListRecord()`).
	 */
	public function getListTitle(Date $eDate, string $origin = ''): string {

		$eDate->expects(['canWrite']);

		// L'encadrement de la date n'ouvre pas l'éditeur : il revient aux prochaines dates du réseau,
		// d'où il est venu.
		if($eDate['canWrite'] === FALSE) {

			return \main\DesignUi::getPageHeader(
				encode($eDate['course']['name']),
				back: DateUpcomingUi::url($eDate['course']['community']),
				backLabel: s("Dates")
			);

		}

		return \main\DesignUi::getPageHeader(
			encode($eDate['course']['name']),
			back: CourseUi::urlEdition($eDate['course']).($origin === '' ? '' : '?origin='.$origin),
			backLabel: s("Formation")
		);

	}

	/**
	 * La fiche qui ouvre la liste : le jour, les horaires et le lieu de la date regardée, puis ses
	 * places. Quand la formation a plusieurs dates, le jour est dans le filtre au-dessus
	 * (`getDateFilter()`), et la fiche ne le redit pas ; sans filtre, elle l'ouvre, avec la roue de
	 * la date (`$gear`) au bout de son rang. L'état des inscriptions suit le jour, ou ouvre la fiche
	 * quand le jour est dans le filtre (`getDateState()`).
	 *
	 * Le lieu n'a son rang que si toutes les séances le partagent, en présentiel au même endroit ou
	 * toutes en visio : sinon chaque ligne d'horaires garde le sien, comme `DateUi::getLines()`.
	 *
	 * Suivent les rangées du suivi (`getFollowItems()`), et à côté de la fiche les gestes de la liste
	 * en disques (`getRecordActions()`).
	 */
	public function getListRecord(Date $eDate, \Collection $cDate, \Collection $cDateEnrollment, string $gear = ''): string {

		$modes = $eDate->getModes();
		$where = DateUi::getWhere($eDate);

		$items = '';

		if(self::hasDateChoice($cDate) === FALSE) {
			$items .= \main\DesignUi::getRecordItem(s("Date"), DateUi::getDays($eDate), $gear);
		}

		$items .= \main\DesignUi::getRecordItem(s("État"), self::getDateState($eDate));

		if(
			count($modes) === 1 and
			$where !== NULL
		) {

			$items .= \main\DesignUi::getRecordItem(s("Horaires"), $this->getListHours($eDate));
			$items .= \main\DesignUi::getRecordItem(match($modes[0]) {
				DateSequence::ONSITE => s("Lieu"),
				DateSequence::REMOTE => s("Format"),
			}, $where);

		} else {
			$items .= \main\DesignUi::getRecordItem(s("Horaires"), DateUi::getLine($eDate));
		}

		$items .= $this->getListPlaces($eDate);
		$items .= $this->getFollowItems($eDate, $cDateEnrollment);

		$record = \main\DesignUi::getRecord('<ul class="util-record-list" id="learning-date-record-list">'.$items.'</ul>');
		$actions = $this->getRecordActions($eDate, $cDateEnrollment);

		// Sans geste, la fiche prend toute la largeur : util-record-side réserve sinon la colonne des
		// gestes, qui resterait vide.
		if($actions === '') {
			return '<div class="mb-2">'.$record.'</div>';
		}

		$h = '<div class="util-record-side mb-2">';
			$h .= $record;
			$h .= '<div class="util-record-actions util-discs">'.$actions.'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le suivi d'une date, en rangées de sa fiche : la durée et la présence d'une date finie, le quiz
	 * ouvert, le questionnaire envoyé, puis l'état des attestations et des documents de fin de
	 * formation, qui ne paraissent qu'avec une personne pointée. Ces deux dernières ferment la liste :
	 * le pointage les retire et les remet à sa fin (vue `attendance`).
	 */
	protected function getFollowItems(Date $eDate, \Collection $cDateEnrollment): string {

		$h = '';

		if($this->hasAttendance($eDate)) {
			$h .= $this->getDurationItem($eDate);
			$h .= $this->getPresenceItem($eDate);
		}

		if($eDate->isQuizOpened()) {
			$h .= $this->getQuizItem($eDate);
		}

		if($this->hasSurveyColumn($eDate)) {
			$h .= $this->getSurveyItem($eDate, $cDateEnrollment);
		}

		$h .= implode('', $this->getSendItems($eDate));

		return $h;

	}

	/**
	 * La durée de formation d'une date finie, qui s'édite sur place (`getDuration()`).
	 */
	protected function getDurationItem(Date $eDate): string {
		return \main\DesignUi::getRecordItem(s("Durée"), $this->getDuration($eDate));
	}

	/**
	 * Le champ rapide de la durée, enfant direct de sa valeur, où le DS cale sa ligne de base : la
	 * réponse au changement le redessine seul, par sa propriété.
	 */
	public function getDuration(Date $eDate): string {
		return $eDate->quick('minutes', CourseUi::getDuration($eDate->getMinutes()), validate: ['canWrite', 'acceptAttendance']);
	}

	protected function getPresenceItem(Date $eDate): string {
		return \main\DesignUi::getRecordItem(s("Présence"), $this->getPresenceValue($eDate));
	}

	/**
	 * Les personnes pointées sur les confirmées, que le pointage redessine (`learning-date-presence`).
	 * Avant tout pointage, « 0 sur 7 » se lirait comme sept absences. `attended` est posé par la page
	 * (`DateEnrollmentLib::fillAttendedByDate()`).
	 */
	public function getPresenceValue(Date $eDate): string {

		$eDate->expects(['attended', 'confirmed']);

		$value = ($eDate['attended'] === 0)
			? '<span class="util-empty">'.s("Aucune personne pointée").'</span>'
			: s("{value} sur {total}", ['value' => $eDate['attended'], 'total' => $eDate['confirmed']]);

		return '<span id="learning-date-presence">'.$value.'</span>';

	}

	/**
	 * Les réussites au quiz sur les personnes confirmées aujourd'hui, et le jour de l'ouverture.
	 */
	protected function getQuizItem(Date $eDate): string {

		$eDate->expects(['quizOpenedAt', 'quizPassed', 'confirmed']);

		$value = ($eDate['quizPassed'] === 0)
			? '<span class="util-empty">'.s("Aucune réussite").'</span>'
			: s("{value} sur {total}", ['value' => $eDate['quizPassed'], 'total' => $eDate['confirmed']]);

		$value .= ' <span class="util-annotation">'.s("Ouvert le {value}", \util\DateUi::textual($eDate['quizOpenedAt'], \util\DateUi::DAY_MONTH)).'</span>';

		return \main\DesignUi::getRecordItem(s("Quiz"), $value);

	}

	/**
	 * Les réponses au questionnaire sur les personnes qui l'ont reçu, annulées depuis comprises, ses
	 * jours d'ouverture et le lien vers les réponses.
	 */
	protected function getSurveyItem(Date $eDate, \Collection $cDateEnrollment): string {

		$cDateEnrollmentMailed = $cDateEnrollment->find(fn(DateEnrollment $e) => $e['surveyMailedAt'] !== NULL);
		$answered = $cDateEnrollmentMailed->find(fn(DateEnrollment $e) => $e['surveyAnswered'])->count();

		$value = ($answered === 0)
			? '<span class="util-empty">'.s("Aucune réponse").'</span>'
			: s("{value} sur {total}", ['value' => $answered, 'total' => $cDateEnrollmentMailed->count()]);

		$period = $this->getSurveyPeriod($eDate['surveyMailedAt'], $eDate->getSurveyClosedAt());

		$value .= ' <span class="util-annotation">'.($eDate->isSurveyOpen() ? s("Ouvert {value}", $period) : s("Clos, ouvert {value}", $period)).'</span>';

		$action = '<a href="'.SurveyResponseUi::url($eDate['course'], $eDate).'" class="btn btn-sm btn-outline-primary">'.s("Voir les réponses").'</a>';

		return \main\DesignUi::getRecordItem(s("Questionnaire"), $value, $action);

	}

	/**
	 * « du 7 au 21 décembre », le mois une seule fois quand les deux jours le partagent.
	 */
	protected function getSurveyPeriod(string $from, string $to): string {

		$sameMonth = (substr($from, 0, 7) === substr($to, 0, 7));

		return s("du {from} au {to}", [
			'from' => $sameMonth ? (int)substr($from, 8, 2) : \util\DateUi::textual($from, \util\DateUi::DAY_MONTH),
			'to' => \util\DateUi::textual($to, \util\DateUi::DAY_MONTH)
		]);

	}

	/**
	 * L'état des attestations de présence et celui des documents de fin de formation, chacun sous sa
	 * condition et dès qu'une personne est pointée : ce que le pointage redessine à la fin de la fiche.
	 * Une ligne par élément, parce que la réponse du pointage les insère une à une et que
	 * `insertAdjacentHtml()` n'accepte qu'un seul nœud racine.
	 *
	 * @return string[]
	 */
	public function getSendItems(Date $eDate): array {

		if($this->hasAttendance($eDate) === FALSE) {
			return [];
		}

		$eDate->expects(['attended']);

		if($eDate['attended'] === 0) {
			return [];
		}

		$items = [];

		if($this->hasAttestation($eDate)) {
			$items[] = $this->getAttestationItem($eDate);
		}

		if($this->hasClosing($eDate)) {
			$items[] = $this->getClosingItem($eDate);
		}

		return $items;

	}

	/**
	 * Les attestations de présence : pastille neutre seule avant tout envoi, la raison d'un envoi
	 * impossible étant sous son disque ; le compte et le reste à envoyer après un premier envoi ; la
	 * pastille de succès quand tout est parti.
	 */
	protected function getAttestationItem(Date $eDate): string {

		$eDate->expects(['attestationRecipients', 'attestationMailed', 'attestationMailedAt']);

		if($eDate['attestationMailed'] === 0) {
			$value = self::getSentBadge(s("Pas encore envoyées"), FALSE);
		} else {

			$day = \util\DateUi::textual($eDate['attestationMailedAt'], \util\DateUi::DAY_MONTH);

			if($eDate['attestationRecipients'] > 0) {
				$value = s("{value} sur {total}", ['value' => $eDate['attestationMailed'], 'total' => $eDate['attestationMailed'] + $eDate['attestationRecipients']]);
				$value .= ' <span class="util-annotation">'.p("Envoyées le {date}, {value} à envoyer", "Envoyées le {date}, {value} à envoyer", $eDate['attestationRecipients'], ['date' => $day]).'</span>';
			} else {
				$value = self::getSentBadge(s("Envoyées"), TRUE).' <span class="util-annotation">'.s("Le {value}", $day).'</span>';
			}

		}

		return $this->getFollowItem('learning-date-attestation-row', s("Attestations"), $value);

	}

	/**
	 * Les documents de fin de formation, comptés sur les places que l'envoi peut atteindre
	 * (`closingRecipients`) : une place pointée sans adresse ne recevra jamais rien, et la laisser au
	 * dénominateur garderait la rangée en attente pour toujours. Elle se dit à part, comme une place
	 * dont la page manque au PDF déposé (`closingPagesMissing`), dans la teinte d'avertissement de sa
	 * pastille. Le numérateur compte les places servies parmi elles (`closingRecipientsMailed`) : une
	 * place servie puis dépointée ne compte plus.
	 */
	protected function getClosingItem(Date $eDate): string {

		$eDate->expects(['closingMailed', 'closingMailedAt', 'closingRecipients', 'closingRecipientsMailed', 'closingWithoutEmail', 'closingPagesMissing']);

		if($eDate['closingMailed'] === 0) {
			$value = self::getSentBadge(s("Pas encore envoyés"), FALSE);
		} else {

			$day = \util\DateUi::textual($eDate['closingMailedAt'], \util\DateUi::DAY_MONTH);

			if($eDate['closingRecipientsMailed'] < $eDate['closingRecipients']) {
				$value = s("{value} sur {total}", ['value' => $eDate['closingRecipientsMailed'], 'total' => $eDate['closingRecipients']]);
				$value .= ' <span class="util-annotation">'.p("Envoyés le {date}, {value} à envoyer", "Envoyés le {date}, {value} à envoyer", $eDate['closingRecipients'] - $eDate['closingRecipientsMailed'], ['date' => $day]).'</span>';
			} else {
				$value = self::getSentBadge(s("Envoyés"), TRUE).' <span class="util-annotation">'.s("Le {value}", $day).'</span>';
			}

		}

		if($eDate['closingWithoutEmail'] > 0) {
			$value .= ' <span class="util-annotation">'.p("{value} sans adresse e-mail", "{value} sans adresse e-mail", $eDate['closingWithoutEmail']).'</span>';
		}

		// La teinte de la pastille « Page manquante » de la colonne : un geste attend, redéposer le PDF complet.
		if($eDate['closingPagesMissing'] > 0) {
			$value .= ' <span class="util-annotation color-warning-on-light">'.p("{value} page manquante", "{value} pages manquantes", $eDate['closingPagesMissing']).'</span>';
		}

		return $this->getFollowItem('learning-date-closing-row', s("Fin de formation"), $value);

	}

	/**
	 * Un envoi fait ou à faire, sur le modèle de la facture : le succès quand il ne reste rien à faire,
	 * le neutre sinon, qu'un contour ferait lire comme un second bouton à côté du disque qui envoie.
	 */
	protected static function getSentBadge(string $text, bool $done): string {
		return '<span class="badge '.($done ? 'badge-success' : 'badge-neutral').' badge-dot">'.$text.'</span>';
	}

	/**
	 * L'état des inscriptions de la date (`Date::getEnrollmentState()`), en pastille. La pause se dit
	 * « fermées » en rouge, comme dans l'éditeur (`DateUi`), décidé le 2026-11-05 : une pause oubliée
	 * fait perdre des inscrits. Une formation en brouillon ou inscrite chez l'organisme est à venir.
	 */
	public static function getDateState(Date $eDate): string {

		[$class, $text] = match($eDate->getEnrollmentState()) {
			'open' => ['badge-success', s("Inscriptions ouvertes")],
			'waiting' => ['badge-success', s("Liste d'attente ouverte")],
			'completeWaiting' => ['badge-success', s("Complet, liste d'attente ouverte")],
			'complete' => ['badge-success', s("Complet")],
			'paused' => ['badge-danger', s("Inscriptions fermées")],
			'ended' => ['badge-neutral', s("Inscriptions closes")],
			'draft', 'external' => ['badge-neutral', s("À venir")],
			'past' => ['badge-neutral', s("Passée")],
			'canceled' => ['badge-canceled', s("Annulée")],
		};

		return '<span class="badge '.$class.' badge-dot">'.$text.'</span>';

	}

	/**
	 * L'état d'une ligne (`DateEnrollment::getState()`), en pastille, sous les mots des titres de la
	 * liste. Un règlement qui ne correspond pas au prix se reprend sur la vente : la teinte
	 * d'avertissement.
	 */
	public static function getState(DateEnrollment $eDateEnrollment): string {

		[$class, $text] = match($eDateEnrollment->getState()) {
			'unmatched' => ['badge-warning', s("Paiement à vérifier")],
			'due' => ['badge-info', s("À payer")],
			DateEnrollment::REQUESTED => ['badge-info', s("À confirmer")],
			DateEnrollment::CONFIRMED => ['badge-success', s("Confirmée")],
			DateEnrollment::WAITING => ['badge-neutral', s("En liste d'attente")],
			DateEnrollment::CANCELED => ['badge-canceled', s("Annulée")],
		};

		return '<span class="badge '.$class.' badge-dot">'.$text.'</span>';

	}

	/**
	 * Une rangée du suivi dont une réponse redessine la valeur, par l'identifiant qu'elle porte.
	 */
	protected function getFollowItem(string $id, string $label, string $value): string {
		return \main\DesignUi::getRecordItem($label, '<span id="'.$id.'">'.$value.'</span>');
	}

	/**
	 * Les heures des séances, une ligne par jour, sans leur lieu, que la fiche porte sur son propre
	 * rang ; le jour les précède quand la date en couvre plusieurs, comme dans `DateUi::getLines()`.
	 */
	private function getListHours(Date $eDate): string {

		$groups = DateUi::getSequenceGroups($eDate);

		$withDay = (
			count($groups) > 1 and
			$eDate->countDays() > 1
		);

		$lines = [];

		foreach($groups as $sequences) {
			$lines[] = ($withDay ? DateUi::getShortDay($sequences[0]->getDay()).' · ' : '').DateUi::getHoursList($sequences);
		}

		return implode('<br/>', $lines);

	}

	/**
	 * Les places de la date, en rangs de sa fiche, sous « Places » : la section des inscrits porte
	 * déjà le titre « Places prises ». Les places prises comptent les demandes à
	 * confirmer (règle 1 de `DateEnrollmentLib`) : le dernier rang le dit, pour que « 3 sur 3 » ne
	 * se lise pas comme trois personnes confirmées. Une date annulée n'a plus de places à compter,
	 * l'état de la fiche dit l'annulation.
	 */
	private function getListPlaces(Date $eDate): string {

		if($eDate['status'] === Date::CANCELED) {
			return '';
		}

		// Sans plafond ni place prise, chaque rang ne compterait que des zéros.
		if(
			$eDate['seats'] === NULL and
			$eDate['seatsVivea'] === NULL and
			$eDate['taken'] === 0
		) {
			return '';
		}

		$h = \main\DesignUi::getRecordItem(s("Places"), ($eDate['seats'] === NULL) ? $eDate['taken'] : s("{value} sur {seats}", ['value' => $eDate['taken'], 'seats' => $eDate['seats']]));

		if(
			$eDate->hasViveaFunding() and
			$eDate->isUpcoming()
		) {
			$h .= \main\DesignUi::getRecordItem(s("Finançables"), ($eDate['seatsVivea'] === NULL) ? $eDate['takenVivea'] : s("{value} sur {seats}", ['value' => $eDate['takenVivea'], 'seats' => $eDate['seatsVivea']]));
			$h .= \main\DesignUi::getRecordItem(s("Non finançables"), $eDate['takenPublic']);
		}

		if($eDate['requested'] > 0) {
			$h .= \main\DesignUi::getRecordItem(s("À confirmer"), $eDate['requested']);
		}

		return $h;

	}

	/**
	 * La liste d'une date : les places prises et leur tableau, puis la liste d'attente et les
	 * annulées, chacune dans son tableau sous son propre titre, absent quand il n'a pas de ligne. Sur
	 * une date annulée, toutes les lignes sont annulées, sous le seul titre « Annulées », et l'état de
	 * la fiche dit l'annulation de la date.
	 * Sans place prise, le geste qui remplit la liste : `$publicUrl`, l'adresse d'inscription de la date,
	 * vide quand elle ne répond pas (formation non publiée, date annulée ou passée).
	 *
	 * Une date finie se pointe (lot L8e) : les colonnes Présence et Heures dans le tableau des places,
	 * la durée et le compte des présentes dans la fiche (`getListRecord()`), et pour une date sur place
	 * la feuille signée à la fin, que la date ait des inscrits ou non.
	 */
	public function getList(Date $eDate, \Collection $cDateEnrollment, \Collection $cDateSheet, string $publicUrl): string {

		$h = $this->getListHead($eDate, $cDateEnrollment);

		$cDateEnrollmentCanceled = $cDateEnrollment->find(fn(DateEnrollment $e) => $e['status'] === DateEnrollment::CANCELED);
		$cDateEnrollmentWaiting = $cDateEnrollment->find(fn(DateEnrollment $e) => $e['status'] === DateEnrollment::WAITING);

		// Sous le titre des places, rien d'autre ne dirait qu'aucune place n'est prise : l'attente et
		// les annulées vont dans leur propre section, sauf sur une date annulée, que leur tableau suit.
		if(
			$cDateEnrollment->find(fn(DateEnrollment $e) => in_array($e['status'], [DateEnrollment::REQUESTED, DateEnrollment::CONFIRMED], TRUE))->empty() and
			(
				$eDate['status'] === Date::PLANNED or
				$cDateEnrollment->empty()
			)
		) {

			$buttons = '';
			if($publicUrl !== '') {
				// L'adresse cachée vit dans le libellé, que doCopy() lit par son id : le bloc vide ne reçoit que des boutons
				$id = 'learning-date-address-'.$eDate['id'];
				$buttons = \util\TextUi::copy('#'.$id, s("Adresse copiée"), s("Copier l'adresse d'inscription").'<span class="hide" id="'.$id.'">'.encode($publicUrl).'</span>', 'btn btn-primary');
			}
			$empty = $cDateEnrollmentWaiting->empty() ?
				s("Aucun inscrit") :
				p("Aucun inscrit, {value} personne en attente", "Aucun inscrit, {value} personnes en attente", $cDateEnrollmentWaiting->count());

			$h .= \main\DesignUi::getBlockEmpty($empty, buttons: $buttons);

		}

		$h .= $this->getPlaces($eDate, $cDateEnrollment);

		$h .= $this->getSection($eDate, s("Liste d'attente"), $cDateEnrollmentWaiting);

		$h .= $this->getSection($eDate, s("Annulées"), $cDateEnrollmentCanceled);

		$h .= $this->getSheets($eDate, $cDateSheet);

		return $h;

	}

	/**
	 * Le tableau des places, celles qui restent à payer, les demandes à confirmer puis les
	 * confirmées, seul à porter la présence d'une date finie : c'est lui que redessine une durée
	 * changée. Un bloc vide garde l'identifiant, pour qu'une réponse ait toujours où se poser.
	 */
	public function getPlaces(Date $eDate, \Collection $cDateEnrollment): string {

		$cDateEnrollmentTaken = $cDateEnrollment->find(fn(DateEnrollment $e) => in_array($e['status'], [DateEnrollment::REQUESTED, DateEnrollment::CONFIRMED], TRUE));

		$h = '<div id="learning-date-places">';

			if($cDateEnrollmentTaken->notEmpty()) {
				$h .= $this->getTable($eDate, self::getGroups($cDateEnrollmentTaken), $this->hasAttendance($eDate));
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les places prises sous leur titre de groupe, rangées par leur état (`DateEnrollment::getState()`),
	 * celui que dit leur fiche : d'abord celles dont le règlement reçu ne correspond pas au prix, qui
	 * se reprennent sur la vente, puis celles qui doivent encore leur prix, enfin les demandes à
	 * confirmer et les confirmées. Une place remboursée n'est plus à payer.
	 *
	 * @return array<string, \Collection>
	 */
	protected static function getGroups(\Collection $cDateEnrollment): array {

		return [
			s("Paiement à vérifier") => $cDateEnrollment->find(fn(DateEnrollment $e) => $e->getState() === 'unmatched'),
			s("À payer") => $cDateEnrollment->find(fn(DateEnrollment $e) => $e->getState() === 'due'),
			s("À confirmer") => $cDateEnrollment->find(fn(DateEnrollment $e) => $e->getState() === DateEnrollment::REQUESTED),
			s("Confirmées") => $cDateEnrollment->find(fn(DateEnrollment $e) => $e->getState() === DateEnrollment::CONFIRMED),
		];

	}

	/**
	 * La présence se pointe sur une date finie qui a eu au moins une personne confirmée : sans elle,
	 * il n'y a personne à pointer, ni d'heures à compter. `confirmed` est posé par la page
	 * (`DateEnrollmentLib::fillCounts()`).
	 */
	public function hasAttendance(Date $eDate): bool {

		$eDate->expects(['confirmed']);

		return (
			$eDate->acceptAttendance() and
			$eDate['confirmed'] > 0
		);

	}

	/**
	 * Une date finie d'une formation sans leçon délivre une attestation de présence à chaque place
	 * pointée (lot L8f) : la liste gagne l'envoi, l'état des envois et la roue des places pointées.
	 * `course.lessons` est posé par la page
	 * (`DateEnrollmentLib::fillAttestationRecipients()`).
	 */
	public function hasAttestation(Date $eDate): bool {

		return (
			$this->hasAttendance($eDate) and
			$eDate->hasPresenceAttestations()
		);

	}

	/**
	 * « Envoyer les attestations », absent tant qu'aucune place n'attend la sienne : le pointage le
	 * redessine seul (`learning-date-attestation-send`), et une personne pointée le fait paraître. À sa
	 * place vide reste l'identifiant, pour que la réponse ait où se poser. Une formation sans objectifs
	 * ne délivre pas d'attestation (`Date::acceptAttestations()`) : le disque reste à sa place, éteint,
	 * et dit ce qui manque.
	 */
	public function getAttestationDisc(Date $eDate): string {

		$eDate->expects(['attestationRecipients']);

		if($eDate['attestationRecipients'] === 0) {
			// Un span vide plutôt que le disque caché : getDiscLink() refuse une classe sur le disque.
			return '<span class="hide" id="learning-date-attestation-send"></span>';
		}

		if($eDate->acceptAttestations() === FALSE) {
			return \main\DesignUi::getDiscLink(s("Envoyer les attestations").'<span class="util-annotation">'.s("Les objectifs de la formation manquent").'</span>', 'award', ['id' => 'learning-date-attestation-send'], disabled: TRUE);
		}

		return \main\DesignUi::getDiscLink(s("Envoyer les attestations"), 'award', ['href' => '/learning/date:sendAttestations?id='.$eDate['id'], 'id' => 'learning-date-attestation-send']);

	}

	/**
	 * Le mail de clôture d'une date que VIVEA finance (lot G194), sous le même droit que l'envoi des
	 * attestations.
	 */
	public function hasClosing(Date $eDate): bool {

		$eDate->expects(['canWrite']);

		return (
			$this->hasAttendance($eDate) and
			$eDate['canWrite'] and
			$eDate->acceptClosing()
		);

	}

	/**
	 * « Envoyer les documents de fin de formation », absent tant qu'aucune personne n'est pointée, et
	 * redessiné par le pointage (`learning-date-closing-send`), comme celui des attestations. Il reste
	 * après un envoi, pour un second PDF.
	 */
	public function getClosingDisc(Date $eDate): string {

		$eDate->expects(['attended']);

		if($eDate['attended'] === 0) {
			// Un span vide plutôt que le disque caché : getDiscLink() refuse une classe sur le disque.
			return '<span class="hide" id="learning-date-closing-send"></span>';
		}

		return \main\DesignUi::getDiscLink(s("Envoyer les documents de fin de formation"), 'envelope', ['href' => DateCertificateUi::urlPanel($eDate), 'id' => 'learning-date-closing-send']);

	}

	/**
	 * La feuille signée d'une date finie dont une séance au moins était en présentiel, que la visio
	 * n'a pas.
	 */
	protected function getSheets(Date $eDate, \Collection $cDateSheet): string {

		$eDate->expects(['canWrite']);

		// La feuille signée se dépose avec le pointage arrêté, qui reste à qui écrit la formation.
		if(
			$eDate['canWrite'] === FALSE or
			$eDate->acceptAttendance() === FALSE or
			$eDate->hasMode(DateSequence::ONSITE) === FALSE
		) {
			return '';
		}

		return new DateSheetUi()->getSection($eDate, $cDateSheet);

	}

	/**
	 * Un tableau à part sous son titre et son compteur, pour la liste d'attente puis les annulées :
	 * ni l'une ni les autres ne tiennent de place, et le titre dit leur état à la place des groupes du
	 * tableau des places. Rien quand la section est vide.
	 */
	protected function getSection(Date $eDate, string $title, \Collection $cDateEnrollment): string {

		if($cDateEnrollment->empty()) {
			return '';
		}

		$h = \main\DesignUi::getTitle('h3', $title.' '.\main\DesignUi::getCounter($cDateEnrollment->count()), class: 'mt-2');

		$h .= $this->getTable($eDate, ['' => $cDateEnrollment]);

		return $h;

	}

	/**
	 * Un tableau d'inscrits, aux colonnes de la date (`getColumns()`) quel que soit l'état de ses
	 * lignes, pour qu'une ligne se lise pareil d'un tableau à l'autre. `$groups` range les lignes
	 * sous leur titre de groupe, qui dit l'état sans colonne ni couleur ; un groupe vide est sauté,
	 * un titre vide n'est pas écrit.
	 *
	 * Les tableaux d'une même page (places, attente, annulées) sont empilés sous des en-têtes
	 * identiques : ils prennent tous les colonnes de la date, pointage compris, pour que leurs pistes
	 * tombent les unes sous les autres. Seul celui qui pointe (`$attendance`) nomme la présence et les
	 * heures ; ailleurs les cellules restent vides, puisque seule une place confirmée se pointe.
	 */
	protected function getTable(Date $eDate, array $groups, bool $attendance = FALSE): string {

		$attendanceDate = $this->hasAttendance($eDate);
		$columns = $this->getColumns($eDate, $attendanceDate);

		// Une classe par colonne facultative, qui ouvre sa piste dans la grille (learning.css).
		$class = 'util-table util-table-even learning-table-enrolled learning-table-enrolled-date util-table-stack util-table-stack-line util-list-cards';

		foreach($columns as $column) {
			$class .= match($column) {
				'vivea' => ' learning-table-enrolled-vivea',
				'quiz' => ' learning-table-enrolled-quiz',
				'survey' => ' learning-table-enrolled-survey',
				'closing' => ' learning-table-enrolled-closing',
				'before' => ' learning-table-enrolled-before',
				'diagnostic' => ' learning-table-enrolled-diagnostic',
				'presence' => ' learning-table-enrolled-attendance',
				'answer' => ' learning-table-enrolled-answer',
				'actions', 'attestation' => ' learning-table-enrolled-gear',
				'birthDate' => ' learning-table-enrolled-birth',
				'postcode' => ' learning-table-enrolled-postcode',
				'lastName', 'firstName', 'requestedAt', 'hours' => ''
			};
		}

		$h = '<div class="'.$class.'">';

			$h .= '<div class="util-table-head">';
				foreach($columns as $column) {
					$h .= ($attendance or in_array($column, ['presence', 'hours'], TRUE) === FALSE) ? $this->getHead($column, $groups) : '<div></div>';
				}
			$h .= '</div>';

			foreach($groups as $title => $cDateEnrollmentGroup) {

				if($cDateEnrollmentGroup->empty()) {
					continue;
				}

				if($title !== '') {
					$h .= '<div class="util-table-title">'.$title.' '.\main\DesignUi::getCounter($cDateEnrollmentGroup->count()).'</div>';
				}

				foreach($cDateEnrollmentGroup as $eDateEnrollment) {
					$h .= $this->getRow($eDate, $eDateEnrollment, $attendanceDate);
				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les colonnes des tableaux d'inscrits de la page d'une date, dans l'ordre : ce que le réseau
	 * recopie dans l'extranet VIVEA, puis le suivi, le quiz, le pointage d'une date finie, la réponse
	 * à l'état d'une ligne et la roue.
	 *
	 * @return string[]
	 */
	protected function getColumns(Date $eDate, bool $attendance = FALSE): array {

		$eDate->expects(['withBirthDate', 'withPostcode']);

		$columns = array_merge(
			['lastName', 'firstName'],
			$eDate['withBirthDate'] ? ['birthDate'] : [],
			$eDate['withPostcode'] ? ['postcode'] : []
		);

		if($this->hasViveaColumn($eDate)) {
			$columns[] = 'vivea';
		}

		$columns[] = 'requestedAt';

		if($this->hasClosingColumn($eDate, $attendance)) {
			$columns[] = 'closing';
		}

		// Nommé dès l'ouverture des inscriptions : le niveau de départ se donne avant la date.
		$eDate->expects(['cObjective']);

		if($eDate['cObjective']->notEmpty()) {
			$columns[] = 'before';
		}

		// Une date d'une formation que le diagnostic de positionnement recommande : son résultat, qui part
		// avec l'inscription faite connecté.
		if($eDate['course']['diagnostic'] !== NULL) {
			$columns[] = 'diagnostic';
		}

		if($eDate->isQuizOpened()) {
			$columns[] = 'quiz';
		}

		if(
			$this->hasSurveyColumn($eDate) and
			$eDate->acceptReadSurveyAnswered()
		) {
			$columns[] = 'survey';
		}

		if($attendance) {
			array_push($columns, 'presence', 'hours');
		}

		// L'encadrement de la date lit et pointe : répondre à une demande, la roue d'une ligne et
		// l'attestation écrivent l'inscription, à qui écrit la formation.
		$eDate->expects(['canWrite']);

		if($eDate['canWrite'] === FALSE) {
			return $columns;
		}

		// Aucune ligne d'une date passée n'a de geste (`DateEnrollment::acceptCancel()`) : la colonne
		// de la roue sort de ses tableaux, sauf pour l'attestation d'une place pointée.
		if($eDate->isPast() === FALSE) {
			array_push($columns, 'answer', 'actions');
		} else if(
			$attendance and
			(
				$this->hasAttestation($eDate) or
				$this->hasClosingColumn($eDate, $attendance)
			)
		) {
			$columns[] = 'attestation';
		}

		return $columns;

	}

	/**
	 * Le mail de clôture d'une date que VIVEA finance (lot G194) se lit dans la liste dès un premier envoi :
	 * la colonne du certificat, et la roue d'une place servie qui le télécharge ou le renvoie.
	 * `closingMailed` est posé par la page (`DateCertificateLib::fillMailed()`).
	 */
	protected function hasClosingColumn(Date $eDate, bool $attendance): bool {

		if(
			$attendance === FALSE or
			$this->hasClosing($eDate) === FALSE
		) {
			return FALSE;
		}

		$eDate->expects(['closingMailed']);

		return ($eDate['closingMailed'] > 0);

	}

	/**
	 * L'en-tête d'une colonne de `getColumns()`. Entre 768 et 991 px, le jour de la demande sort du
	 * tableau, qui ne tiendrait plus ses colonnes ; le téléphone le garde, où la carte le met en
	 * phrase (learning.css). Le niveau de départ compte sous son titre les lignes du tableau
	 * (`$groups`) qui l'ont donné.
	 */
	protected function getHead(string $column, array $groups): string {

		return match($column) {
			'lastName' => '<div>'.s("Nom").'</div>',
			'firstName' => '<div>'.s("Prénom").'</div>',
			'birthDate' => '<div>'.s("Naissance").'</div>',
			'postcode' => '<div>'.s("Code postal").'</div>',
			'vivea' => '<div>'.s("VIVEA").'</div>',
			'requestedAt' => '<div class="learning-table-enrolled-date-track">'.s("Reçue le").'</div>',
			'closing' => '<div>'.s("Certificat").'</div>',
			'before' => '<div class="text-center">'.s("Niveau de départ").'<div class="util-annotation">'.$this->getBeforeCount($groups).'</div></div>',
			'diagnostic' => '<div class="text-center">'.s("Diagnostic").'<div class="util-annotation">'.$this->getDiagnosticCount($groups).'</div></div>',
			'quiz' => '<div>'.s("Quiz").'</div>',
			'survey' => '<div class="text-center">'.s("Questionnaire").'</div>',
			'presence' => '<div class="text-center">'.s("Présence").'</div>',
			'hours' => '<div class="text-end">'.s("Heures").'</div>',
			'answer' => '<div class="learning-enrolled-answer"></div>',
			'actions', 'attestation' => '<div></div>',
		};

	}

	/**
	 * La cellule d'une colonne de `getColumns()`. Sous 768 px, la ligne se lit en bloc
	 * (util-table-stack-line), où chaque valeur rejoint la phrase derrière le nom de sa colonne.
	 */
	protected function getCell(Date $eDate, DateEnrollment $eDateEnrollment, string $column): string {

		$value = fn(string $label, string $content): string => '<div class="util-table-stack-line-value" data-label="'.$label.'">'.$content.'</div>';
		$none = fn(?string $content): string => ($content === NULL) ? \util\TextUi::none() : $content;

		return match($column) {
			'lastName' => $this->getRowName($eDate, $eDateEnrollment),
			'firstName' => $value(s("Prénom"), $none(($eDateEnrollment->getFirstName() === NULL) ? NULL : encode($eDateEnrollment->getFirstName()))),
			'birthDate' => ($eDateEnrollment->getBirthDate() === NULL) ?
				$this->getPersonalCellEmpty($eDateEnrollment) :
				$value(s("Naissance"), \util\DateUi::numeric($eDateEnrollment->getBirthDate(), \util\DateUi::DATE)),
			'postcode' => ($eDateEnrollment['deliveryPostcode'] === NULL) ?
				$this->getPersonalCellEmpty($eDateEnrollment) :
				$value(s("Code postal"), encode($eDateEnrollment['deliveryPostcode'])),
			// Sur la page, ce que doit une place se lit sous le nom (`getRowName()`), avec le jour de la demande :
			// la cellule ne garde que le paiement, et une ligne sortie des places ne doit plus rien.
			// Une ligne à compléter prend sa rangée au téléphone, comme une pastille de certificat.
			'vivea' => '<div class="'.($this->isPersonalTodo($eDateEnrollment) ? 'util-table-stack-line-block' : 'util-table-stack-line-value').'" data-label="'.s("VIVEA").'">'.$this->getEntryVivea($eDateEnrollment).$this->getAnnotation($eDateEnrollment->isPaid() ? self::getPayment($eDateEnrollment) : '').'</div>',
			'requestedAt' => '<div class="util-table-stack-line-value learning-table-enrolled-date-track" data-label="'.s("Reçue le").'">'.\util\DateUi::numeric($eDateEnrollment['requestedAt'], \util\DateUi::DAY_MONTH).'</div>',
			// Une pastille prend sa rangée au téléphone, derrière le nom de sa colonne, plutôt que de finir la phrase.
			'closing' => $this->getClosing($eDate, $eDateEnrollment),
			'quiz' => $this->getQuiz($eDateEnrollment),
			'before' => '<div class="text-center util-table-stack-line-block">'.$this->getBeforeAnswered($eDateEnrollment).'</div>',
			'diagnostic' => '<div class="text-center util-table-stack-line-block">'.($eDateEnrollment['diagnostic']->empty() ? '<span class="util-table-stack-table-only">'.\util\TextUi::none().'</span>' : DiagnosticUi::getBadge($eDateEnrollment['diagnostic'], $eDate)).'</div>',
			'survey' => '<div class="text-center util-table-stack-line-block">'.$this->getSurveyAnswered($eDateEnrollment).'</div>',
			'presence' => $this->getAttended($eDateEnrollment),
			'hours' => $this->getAttendedHours($eDateEnrollment),
			'answer' => $this->getAnswer($eDate, $eDateEnrollment),
			'actions' => '<div class="text-end hide-sm-down">'.$this->getActions($eDate, $eDateEnrollment).'</div>',
			'attestation' => '<div class="text-end hide-sm-down">'.$this->getAttestationActions($eDateEnrollment).'</div>',
		};

	}

	/**
	 * Ce que le mail de clôture a porté à la place, ou ce qui l'en sépare, en pastille
	 * (`DateEnrollment::getClosingStatus()`, la règle de la fiche et du panneau). Une page manquante
	 * demande un geste, redéposer le PDF complet de VIVEA : elle prend la teinte d'avertissement. Une
	 * place sans adresse ne recevra rien, et la fiche de la place n'a pas de geste pour en ajouter une.
	 * Le certificat se télécharge par la roue de la place (`getClosingActions()`). Une place que le mail
	 * ne concerne pas, non confirmée ou absente, laisse sa cellule vide.
	 */
	protected function getClosing(Date $eDate, DateEnrollment $eDateEnrollment): string {

		$status = $eDateEnrollment->getClosingStatus($eDate);

		if($status === NULL) {
			return '<div></div>';
		}

		return '<div class="util-table-stack-line-block" data-label="'.s("Certificat").'">'.match($status) {
			'sent' => self::getSentBadge(s("Envoyé"), TRUE),
			'pageMissing' => '<span class="badge badge-warning badge-dot">'.s("Page manquante").'</span>',
			'awaited' => self::getSentBadge(s("Pas envoyé"), FALSE),
			'replay' => self::getSentBadge(s("Replay seul"), TRUE),
			'withoutCertificate' => self::getSentBadge(s("Sans certificat"), FALSE),
			'withoutEmail' => self::getSentBadge(s("Sans adresse"), FALSE)
		}.'</div>';

	}

	protected function getAnnotation(string $text): string {
		return ($text === '') ? '' : '<div class="util-annotation">'.$text.'</div>';
	}

	/**
	 * Le nom de la personne sur la page de la date, et dessous, une ligne chacun : sa structure et
	 * son abonnement, son statut, ce qu'elle doit, et sur une annulée qui l'a annulée et quand. La
	 * somme due se pose ici plutôt que sous le jour de la demande, que la page retire entre 768 et
	 * 991 px.
	 */
	protected function getRowName(Date $eDate, DateEnrollment $eDateEnrollment): string {

		$name = encode($eDateEnrollment->getLastName());

		$h = '<div>';
			$h .= '<b>'.($eDate['canWrite'] ? '<a href="'.self::urlGet($eDateEnrollment).'">'.$name.'</a>' : $name).'</b>';
			$h .= $this->getAnnotation(self::getStructure($eDateEnrollment).self::getSubscribedBadge($eDateEnrollment));
			if($eDateEnrollment['trainee'] !== NULL) {
				$h .= $this->getAnnotation(self::p('trainee')->values[$eDateEnrollment['trainee']]);
			}
			if(
				$eDateEnrollment->isRefunded() or
				$eDateEnrollment->isRefundedInPart()
			) {
				$h .= $this->getAnnotation(self::getRefunded($eDateEnrollment));
			} else if($eDateEnrollment->isPaymentUnmatched()) {
				$h .= $this->getPaymentUnmatched($eDateEnrollment);
			} else if($eDateEnrollment->isOwing()) {
				$h .= $this->getAnnotation(self::getDue($eDateEnrollment));
			}
			if($eDateEnrollment['status'] === DateEnrollment::CANCELED) {
				$h .= $this->getAnnotation($this->getCanceled($eDate, $eDateEnrollment));
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le mot court que le réseau recopie dans l'extranet, quand le describer porte la phrase du formulaire
	 * d'inscription. La place porte un statut VIVEA.
	 */
	public static function getViveaWord(DateEnrollment $eDateEnrollment): string {

		return match($eDateEnrollment['vivea']) {
			DateEnrollment::FARMER => $eDateEnrollment['viveaUnsure'] ? s("Finançable, à vérifier") : s("Finançable"),
			DateEnrollment::PUBLIC => s("Non finançable"),
		};

	}

	/**
	 * Le statut à recopier, en pastille (décidé le 2026-12-10) : finançable en vert, non finançable en
	 * gris. Dessous, une seule ligne : ce qui retient, en pastille rouge pour un blocage et orange pour
	 * le plafond, ou à défaut ce qui aide à vérifier, le reste vivant sur le suivi de la personne. Les
	 * raisons ne suivent qu'une personne finançable : sur l'autre, elles redoublent le statut.
	 */
	protected function getEntryVivea(DateEnrollment $eDateEnrollment): string {

		if($eDateEnrollment['vivea'] === NULL) {
			return \util\TextUi::none();
		}

		$h = '<span class="badge '.match($eDateEnrollment['vivea']) {
			DateEnrollment::FARMER => 'badge-success',
			DateEnrollment::PUBLIC => 'badge-neutral',
		}.' badge-dot">'.self::getViveaWord($eDateEnrollment).'</span>';

		if($eDateEnrollment['viveaBlock'] !== NULL) {

			$h .= '<div>'.self::getViveaBlockBadge().' <span class="util-annotation hide-xs-down">'.self::p('viveaBlock')->values[$eDateEnrollment['viveaBlock']].'</span></div>';

		} else if($eDateEnrollment['viveaCapped']) {

			// Libellé court : la colonne VIVEA de la liste n'a pas la largeur de celui du suivi (`getViveaBadges()`)
			$h .= '<div><span class="badge badge-warning badge-dot">'.s("Plafond atteint").'</span></div>';

		} else if($this->isPersonalTodo($eDateEnrollment)) {

			$h .= '<div><span class="badge badge-info badge-dot">'.s("À compléter").'</span></div>';

		} else if($eDateEnrollment['vivea'] === DateEnrollment::FARMER) {

			$reason = self::getViveaReason($eDateEnrollment);

			if($reason !== '') {
				$h .= '<div class="util-annotation">'.$reason.'</div>';
			}

		}

		return $h;

	}

	/**
	 * La rangée du questionnaire dans la fiche et la colonne des réponses : après l'envoi, à qui lit le questionnaire de
	 * la date (`canReadSurvey`, posé par la page comme `canWrite`). La colonne attend en plus la
	 * clôture (`Date::acceptReadSurveyAnswered()`).
	 */
	protected function hasSurveyColumn(Date $eDate): bool {

		$eDate->expects(['canReadSurvey']);

		return (
			$eDate->isSurveyMailed() and
			$eDate['canReadSurvey']
		);

	}

	/**
	 * La règle qui répartit le jour entre le titre et le filtre de l'écran : une formation d'une
	 * seule date n'a rien à choisir, son jour passe dans la ligne du titre.
	 */
	protected static function hasDateChoice(\Collection $cDate): bool {
		return ($cDate->count() > 1);
	}

	/**
	 * La date regardée, en filtre de l'écran (`MastheadTemplate::$mainFilter`), comme la saison de
	 * Maraîchage : le jour sur le jeton, et dessous les autres dates de la formation. Les dates
	 * annulées ou passées sont les portées closes, sous un filet. Le jeton ne dit que les jours, le
	 * lieu étant sous le titre ; les entrées du menu gardent le leur, qui les distingue. Une
	 * formation d'une seule date n'a rien à choisir : le jour passe alors dans la ligne du titre.
	 * La roue de la date regardée (`$gear`, `DateUi::getEnrolledGear()`) se pose au bout de la rangée.
	 */
	public function getDateFilter(Date $eDate, \Collection $cDate, string $gear = '', string $origin = ''): string {

		if(self::hasDateChoice($cDate) === FALSE) {
			return '';
		}

		$cDateOpen = $cDate->find(fn(Date $e) => $e['status'] === Date::PLANNED and $e->isPast() === FALSE);
		$cDateClosed = $cDate->find(fn(Date $e) => ($e['status'] === Date::PLANNED and $e->isPast() === FALSE) === FALSE);

		$options = [];

		foreach($cDateOpen as $eDateItem) {
			$options[] = $this->getDateOption($eDateItem, $eDate, closed: FALSE, origin: $origin);
		}

		if($cDateOpen->notEmpty() and $cDateClosed->notEmpty()) {
			$options[] = NULL;
		}

		foreach($cDateClosed as $eDateItem) {
			$options[] = $this->getDateOption($eDateItem, $eDate, closed: TRUE, origin: $origin);
		}

		$h = '<div>'.\main\DesignUi::getChipDropdown(DateUi::getDays($eDate), $options, TRUE).'</div>';

		if($gear !== '') {
			$h .= '<div class="learning-date-gear">'.$gear.'</div>';
		}

		return \main\DesignUi::getFilter(s("Date"), $h, inline: TRUE);

	}

	/**
	 * Une date du jeton, en valeur de `\main\DesignUi::getChipDropdown()` : son jour, et son lieu dessous.
	 */
	protected function getDateOption(Date $eDateItem, Date $eDate, bool $closed, string $origin): array {

		$label = '<div>';
			$label .= '<div>'.DateUi::getDays($eDateItem).'</div>';
			$where = $this->getDateWhere($eDateItem);
			if($where !== NULL) {
				$label .= '<div class="dropdown-info">'.$where.'</div>';
			}
		$label .= '</div>';

		return [self::urlList($eDateItem, $origin), $label, $eDateItem->is($eDate), NULL, ['class' => 'util-scope-line-item'.($closed ? ' util-scope-line-item-closed' : '')]];

	}

	/**
	 * Le lieu d'une date, sous son jour dans le menu : son adresse, « En visio » ou « Présentiel et
	 * visio ». Rien quand ses séances en présentiel ont plusieurs lieux, pour que l'entrée n'ait pas
	 * de seconde ligne vide.
	 */
	protected function getDateWhere(Date $eDate): ?string {

		return DateUi::getWhere($eDate);

	}

	/**
	 * Les gestes de la liste, en disques à côté de la fiche qui l'ouvre : ajouter une personne, puis,
	 * dès une ligne, la feuille d'émargement, le lien de la visio, le quiz, le questionnaire, les
	 * attestations, les documents de fin de formation et l'export.
	 */
	protected function getRecordActions(Date $eDate, \Collection $cDateEnrollment): string {

		$h = '';

		if(new DateEnrollment(['date' => $eDate])->assertCreateByCommunity()) {
			$h .= \main\DesignUi::getDiscLink(s("Ajouter un inscrit"), 'plus-circle', ['href' => self::urlCreateByCommunity($eDate)]);
		}

		if($cDateEnrollment->empty()) {
			return $h;
		}

		if($eDate->acceptSheet()) {
			$h .= \main\DesignUi::getDiscLink(s("Feuille d'émargement"), 'file-pdf', ['href' => self::urlSheet($eDate), 'data-ajax-download' => '', 'data-waiter' => '']);
		}

		if($eDate->acceptSendLink()) {
			$h .= \main\DesignUi::getDiscLink(s("Envoyer le lien de la visio"), 'camera-video', ['href' => '/learning/date:sendLink?id='.$eDate['id']]);
		}

		if($eDate->acceptOpenQuiz() and $eDate['canWrite']) {
			$h .= \main\DesignUi::getDiscLink(s("Ouvrir le quiz"), 'unlock', ['href' => '/learning/date:openQuiz?id='.$eDate['id']]);
		}

		if($eDate->assertSendSurvey()) {
			$h .= \main\DesignUi::getDiscLink(s("Envoyer le questionnaire"), 'ui-checks', ['href' => '/learning/date:sendSurvey?id='.$eDate['id']]);
		}

		if($this->hasAttestation($eDate) and $eDate['canWrite']) {
			$h .= $this->getAttestationDisc($eDate);
		}

		if($this->hasClosing($eDate)) {
			$h .= $this->getClosingDisc($eDate);
		}

		if($eDate['canWrite']) {
			$h .= \main\DesignUi::getDiscLink(s("Exporter en CSV"), 'filetype-csv', ['href' => self::urlExport($eDate), 'data-ajax-download' => '', 'data-waiter' => '']);
		}

		return $h;

	}

	/**
	 * Le titre du tableau des places, dont les gestes sont à côté de la fiche (`getRecordActions()`).
	 * Une date à venir sans inscrit n'en a pas : l'appel à remplir la liste le suit. Une date annulée
	 * n'a plus de places : ses lignes ont le titre « Annulées », qui se tait sans ligne.
	 */
	protected function getListHead(Date $eDate, \Collection $cDateEnrollment): string {

		if(
			$eDate['status'] === Date::CANCELED or
			$cDateEnrollment->empty()
		) {
			return '';
		}

		$h = \main\DesignUi::getTitle('h3', s("Places prises"));

		return $h;

	}

	/**
	 * Le panneau où l'équipe ajoute une personne à la date.
	 */
	public static function urlCreateByCommunity(Date $eDate): string {
		return '/learning/dateEnrollment:createByCommunity?date='.$eDate['id'];
	}

	public static function urlGet(DateEnrollment $eDateEnrollment): string {
		return '/learning/dateEnrollment:get?id='.$eDateEnrollment['id'];
	}

	public static function urlUpdatePersonal(DateEnrollment $eDateEnrollment): string {
		return '/learning/dateEnrollment:updatePersonal?id='.$eDateEnrollment['id'];
	}

	public static function urlUpdateVivea(DateEnrollment $eDateEnrollment): string {
		return '/learning/dateEnrollment:updateVivea?id='.$eDateEnrollment['id'];
	}

	public static function urlUpdatePrice(DateEnrollment $eDateEnrollment): string {
		return '/learning/dateEnrollment:updatePrice?id='.$eDateEnrollment['id'];
	}

	/**
	 * Le panneau où l'équipe change le règlement de la vente qui solde une place à vérifier.
	 */
	public static function urlSettle(DateEnrollment $eDateEnrollment): string {
		return '/selling/sale:updatePayment?id='.$eDateEnrollment['eSaleSettle']['id'];
	}

	public static function urlMove(DateEnrollment $eDateEnrollment): string {
		return '/learning/dateEnrollment:move?id='.$eDateEnrollment['id'];
	}

	/**
	 * La fiche d'une inscription, depuis la liste des inscrits : ce que la personne a donné en
	 * s'inscrivant, lu sur la ligne (`DateEnrollment::getPhone()`), puis ses réponses aux questions du
	 * réseau, sous le libellé du jour où elle les a données. Une inscription d'avant ces champs les
	 * dit non renseignés. L'état de la ligne l'ouvre, sous les mots de la liste (`getState()`).
	 *
	 * Les gestes de la roue d'une ligne s'y font aussi, chacun sur la rangée qu'il change : le statut
	 * VIVEA et le prix s'ouvrent depuis la leur, le lien de paiement et l'attestation de présence ont
	 * leurs boutons. Ceux qui changent la ligne entière sont en disques à côté des rangées : confirmer
	 * une demande, comme sur le rang de la liste, la déplacer et l'annuler. Au téléphone, la roue part
	 * et la fiche est leur seule place. `eCommunity` est posé sur la date par la page, pour l'adresse
	 * du lien de paiement, et `losesLessons` sur la ligne, pour la confirmation de l'annulation.
	 *
	 * Ce que l'inscription n'a pas encore (`DateEnrollment::getPersonalMissing()`) se complète par le
	 * panneau de l'équipe : une alerte en tête quand VIVEA ou la facture l'attend, sinon « Compléter »
	 * à droite du titre « Inscription », et « Modifier » quand rien ne manque. Chez une personne que
	 * VIVEA ne finance pas, une rangée vide ne s'affiche pas, sauf le téléphone.
	 */
	public function get(DateEnrollment $eDateEnrollment): \Panel {

		$eDateEnrollment->expects(['cEnrollmentAnswer', 'losesLessons', 'date' => ['eCommunity']]);

		$empty = '<span class="util-empty">'.s("Non renseigné").'</span>';
		$value = fn(?string $text): string => ($text === NULL) ? $empty : $text;

		$email = $eDateEnrollment->getEmail();
		$phone = $eDateEnrollment->getPhone();
		$birthDate = $eDateEnrollment->getBirthDate();
		$sex = $eDateEnrollment->getSex();
		$address = $eDateEnrollment->getAddress();

		$state = self::getState($eDateEnrollment);

		if($eDateEnrollment['status'] === DateEnrollment::CANCELED) {
			$state .= ' <span class="util-annotation">'.$this->getCanceled($eDateEnrollment['date'], $eDateEnrollment, afterState: TRUE).'</span>';
		}

		$record = \main\DesignUi::getRecordItem(s("État"), $state);
		$record .= \main\DesignUi::getRecordItem(s("Adresse e-mail"), $value($email === NULL ? NULL : encode($email)));
		$record .= \main\DesignUi::getRecordItem(self::p('phone')->label, $value($phone === NULL ? NULL : encode($phone)));

		$financed = $eDateEnrollment->isViveaFarmer();

		if($financed or $birthDate !== NULL) {
			$record .= \main\DesignUi::getRecordItem(self::p('birthDate')->label, $value($birthDate === NULL ? NULL : \util\DateUi::numeric($birthDate, \util\DateUi::DATE)));
		}

		if($financed or $sex !== NULL) {
			$record .= \main\DesignUi::getRecordItem(self::p('sex')->label, $value($sex === NULL ? NULL : self::p('sex')->values[$sex]));
		}

		if($financed or $address !== NULL) {
			$record .= \main\DesignUi::getRecordItem(s("Adresse postale"), $value($address === NULL ? NULL : \util\TextUi::multiline($address)));
		}

		$trainee = ($eDateEnrollment['trainee'] === NULL) ? NULL : self::p('trainee')->values[$eDateEnrollment['trainee']];

		if($eDateEnrollment->acceptUpdateVivea()) {
			$record .= \main\DesignUi::getRecordItem(
				self::p('vivea')->label,
				($eDateEnrollment['vivea'] === NULL) ? $empty : self::getViveaStatus($eDateEnrollment),
				'<a href="'.self::urlUpdateVivea($eDateEnrollment).'">'.\Asset::icon('pencil').'</a>',
				'util-record-item-open'
			);
		} else if($eDateEnrollment['vivea'] !== NULL) {
			$record .= \main\DesignUi::getRecordItem(self::p('vivea')->label, self::getViveaStatus($eDateEnrollment));
		}

		if($financed or $trainee !== NULL) {
			$record .= \main\DesignUi::getRecordItem(self::p('trainee')->label, $value($trainee));
		}

		if($eDateEnrollment['viveaAlready'] !== NULL) {
			$record .= \main\DesignUi::getRecordItem(self::p('viveaAlready')->label, $eDateEnrollment['viveaAlready'] ? s("Oui") : s("Non"));
		}

		if($eDateEnrollment['viveaChanged'] !== NULL) {
			$record .= \main\DesignUi::getRecordItem(self::p('viveaChanged')->label, $eDateEnrollment['viveaChanged'] ? s("Oui") : s("Non"));
		}

		if($eDateEnrollment['viveaBlock'] !== NULL) {
			$record .= \main\DesignUi::getRecordItem(s("Blocage VIVEA"), self::p('viveaBlock')->values[$eDateEnrollment['viveaBlock']]);
		}

		if($eDateEnrollment['viveaCapped']) {
			$record .= \main\DesignUi::getRecordItem(s("Plafond VIVEA"), s("Atteint"));
		}

		$record .= \main\DesignUi::getRecordItem(s("Reçue le"), \util\DateUi::textual($eDateEnrollment['requestedAt'], \util\DateUi::DAY_MONTH));

		if($eDateEnrollment['conditionsAcceptedAt'] !== NULL) {
			$record .= \main\DesignUi::getRecordItem(s("Conditions acceptées"), s("le {value}", \util\DateUi::textual($eDateEnrollment['conditionsAcceptedAt'], \util\DateUi::DATE_HOUR_MINUTE)));
		}

		if($eDateEnrollment['subscribedAt'] !== NULL) {
			$record .= \main\DesignUi::getRecordItem(s("Abonnement"), s("Reconnu à l'inscription, le {value}", \util\DateUi::textual($eDateEnrollment['subscribedAt'], \util\DateUi::DAY_MONTH)));
		}

		$record .= $this->getLinkItem($eDateEnrollment);
		$record .= $this->getPaymentItems($eDateEnrollment, $empty);
		$record .= $this->getAttestationItems($eDateEnrollment);

		[$todo, $button] = $this->getPersonalTodo($eDateEnrollment);

		$h = $todo;

		$h .= \main\DesignUi::getTitle('h3', s("Inscription"), ($button !== '') ? '<div>'.$button.'</div>' : '');

		$actions = $this->getFicheActions($eDateEnrollment);

		if($actions === '') {
			$h .= CourseUi::getFicheRecord($record);
		} else {
			$h .= '<div class="util-record-side">';
				$h .= CourseUi::getFicheRecord($record);
				$h .= '<div class="util-record-actions util-discs">'.$actions.'</div>';
			$h .= '</div>';
		}

		if($eDateEnrollment['cEnrollmentAnswer']->notEmpty()) {

			$h .= \main\DesignUi::getTitle('h3', s("Réponses"), class: 'mt-2');

			// Deux questions peuvent porter le même libellé, une du réseau et une de la formation : les
			// lignes ne se rangent pas sous leur libellé, que `getFicheTable()` prend pour clé.
			$h .= CourseUi::getFicheRecord(implode('', $eDateEnrollment['cEnrollmentAnswer']->makeArray(fn(EnrollmentAnswer $eEnrollmentAnswer) => \main\DesignUi::getRecordItem(encode($eEnrollmentAnswer['label']), EnrollmentAnswerUi::getValue($eEnrollmentAnswer), class: ($eEnrollmentAnswer['question']['type'] === EnrollmentQuestion::TEXT) ? 'util-record-item-wide' : ''))));

		}

		if($eDateEnrollment['diagnostic']->notEmpty()) {
			$h .= DiagnosticUi::getEnrollmentSection($eDateEnrollment['diagnostic']);
		}

		return new \Panel(
			id: 'panel-learning-date-enrollment',
			title: $eDateEnrollment->getName(),
			subTitle: self::getStructure($eDateEnrollment),
			body: $h
		);

	}

	/**
	 * L'alerte et le bouton du panneau de l'équipe sur la fiche, jamais les deux boutons : l'alerte
	 * porte « Compléter » quand VIVEA ou la facture attend une information, sinon « Compléter » se
	 * pose à droite du titre tant qu'il manque quelque chose, et « Modifier » ensuite. Une inscription
	 * que l'équipe ne complète plus n'a ni l'un ni l'autre (`acceptUpdatePersonal()`).
	 *
	 * @return string[] [alerte, bouton du titre]
	 */
	protected function getPersonalTodo(DateEnrollment $eDateEnrollment): array {

		if($eDateEnrollment->acceptUpdatePersonal() === FALSE) {
			return ['', ''];
		}

		$url = self::urlUpdatePersonal($eDateEnrollment);
		$missing = count($eDateEnrollment->getPersonalMissing());

		if($eDateEnrollment->isViveaFarmer() and $missing > 0) {
			$text = p("Il manque {value} information pour VIVEA.", "Il manque {value} informations pour VIVEA.", $missing);
		} else if($eDateEnrollment->isAddressMissingForInvoice()) {
			$text = s("Il manque l'adresse pour la facture.");
		} else if($missing > 0) {
			return ['', '<a href="'.$url.'" class="btn btn-outline-primary">'.s("Compléter").'</a>'];
		} else {
			return ['', '<a href="'.$url.'" class="btn btn-outline-primary">'.\Asset::icon('pencil').' '.s("Modifier").'</a>'];
		}

		$todo = \main\DesignUi::getCallout('todo', '<div class="mb-1">'.$text.'</div><a href="'.$url.'" class="btn btn-sm btn-outline-primary">'.s("Compléter").'</a>');

		return [$todo, ''];

	}

	/**
	 * Le panneau où l'équipe complète et corrige ce que la personne a donné en s'inscrivant
	 * (`dateEnrollment:doUpdatePersonal`), champs remplis compris, sans astérisque : il s'enregistre
	 * incomplet. « Non précisé » laisse vide un statut que rien n'exige encore, et le sexe d'une
	 * personne que VIVEA ne finance pas. L'empreinte de ce qu'il montre part avec l'envoi
	 * (`DateEnrollment::getPersonalFingerprint()`).
	 */
	public function updatePersonal(DateEnrollment $eDateEnrollment): \Panel {

		$financed = $eDateEnrollment->isViveaFarmer();
		$missing = $eDateEnrollment->getPersonalMissing();

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/dateEnrollment:doUpdatePersonal');

			$h .= $form->hidden('id', $eDateEnrollment);
			$h .= $form->hidden('fingerprint', $eDateEnrollment->getPersonalFingerprint());

			foreach($eDateEnrollment->getPropertiesPersonalByCommunity() as $property) {

				$h .= match($property) {
					// L'équipe enregistre ce qu'elle sait, un champ vide le reste et la fiche le signale. Les
					// radios du statut et du sexe ne portent pas de `required` en HTML (`FormUi::radios()`).
					'phone', 'birthDate' => $form->dynamicGroup($eDateEnrollment, $property, function(\PropertyDescriber $d) {
						$d->required = FALSE;
					}),
					'trainee' => $form->dynamicGroup($eDateEnrollment, 'trainee', function(\PropertyDescriber $d) use($eDateEnrollment, $financed) {
						if($financed === FALSE or $eDateEnrollment['trainee'] === NULL) {
							$d->values = array_merge(
								[['value' => '', 'label' => s("Non précisé"), 'attributes' => ['id' => 'trainee-none', 'checked' => ($eDateEnrollment['trainee'] === NULL)]]],
								array_map(fn(string $value, string $label) => ['value' => $value, 'label' => $label], array_keys($d->values), $d->values)
							);
						}
					}),
					'sex' => $form->dynamicGroup($eDateEnrollment, 'sex', function(\PropertyDescriber $d) use($eDateEnrollment, $financed) {
						if($financed === FALSE) {
							$d->values = array_merge(
								array_map(fn(string $value, string $label) => ['value' => $value, 'label' => $label], array_keys($d->values), $d->values),
								[['value' => '', 'label' => s("Non précisé"), 'attributes' => ['id' => 'sex-none', 'checked' => ($eDateEnrollment['sex'] === NULL)]]]
							);
						}
					}),
					'deliveryAddress' => $form->addressGroup(s("Adresse postale"), 'delivery', $eDateEnrollment, ['country' => FALSE]),
					'deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity' => ''
				};

			}

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-date-enrollment-personal',
			title: ($missing === []) ? s("Modifier l'inscription") : s("Compléter l'inscription"),
			subTitle: $eDateEnrollment->getName(),
			body: $h
		);

	}

	/**
	 * Les gestes qui changent la ligne entière, en disques à côté des rangées de la fiche : confirmer
	 * une demande, par la même route que le rang de la liste et avec le même e-mail, puis la déplacer
	 * et l'annuler. Une ligne annulée, ou d'une date passée, n'en a aucun (`acceptCancel()`).
	 */
	protected function getFicheActions(DateEnrollment $eDateEnrollment): string {

		if($eDateEnrollment->acceptCancel() === FALSE) {
			return '';
		}

		$h = '';

		if($eDateEnrollment->acceptConfirm()) {
			$h .= \main\DesignUi::getDiscLink(s("Confirmer l'inscription"), 'person-check', ['data-ajax' => '/learning/dateEnrollment:doConfirm', 'post-id' => $eDateEnrollment['id'], 'data-waiter' => '']);
		}

		$h .= $this->getMoveAction($eDateEnrollment, FALSE);
		$h .= \main\DesignUi::getDiscLink(s("Annuler l'inscription"), 'calendar-x', ['href' => self::urlCancelByCommunity($eDateEnrollment)]);

		return $h;

	}

	/**
	 * Le jour où le lien de la visio est parti à une place confirmée d'une date en visio à venir. La
	 * liste ne le porte pas (décidé le 2026-12-10), et l'adresse personnelle d'une réunion Zoom ne se
	 * montre qu'à la personne.
	 */
	protected function getLinkItem(DateEnrollment $eDateEnrollment): string {

		if(
			$eDateEnrollment['status'] !== DateEnrollment::CONFIRMED or
			$eDateEnrollment['date']->isLinkOpen() === FALSE
		) {
			return '';
		}

		$value = ($eDateEnrollment['linkMailedAt'] === NULL)
			? s("Pas encore envoyé")
			: s("Envoyé le {value}", \util\DateUi::numeric($eDateEnrollment['linkMailedAt'], \util\DateUi::DAY_MONTH));

		return \main\DesignUi::getRecordItem(s("Lien de la visio"), $value);

	}

	/**
	 * Les rangées du paiement d'une place, dans la fiche : son prix, qui s'ouvre sur une date sans VIVEA
	 * (sur une date VIVEA il se pose dans le suivi), et son lien de paiement, à envoyer, à renvoyer ou à
	 * copier. Mêmes conditions que la roue (`getPaymentActions()`). Une place qui doit encore son prix
	 * sans qu'il s'ouvre le lit sur sa propre rangée : la fiche dit ce que la place doit, à toutes les
	 * largeurs. Une place à vérifier dit à la place du lien ce qu'elle a reçu, avec le geste qui change
	 * le règlement de sa vente quand il la solde (`eSaleSettle`), puis ce qui reste ou le trop-perçu.
	 * Payée par plusieurs ventes, elle les liste, chacune avec ce qu'elle a reçu, sans reste calculé
	 * sur leur somme. La rangée « Place » dit ce que Stripe a rendu ou perdu de son règlement. Les
	 * boutons d'une rangée passent sous sa valeur (`util-record-item-action-below`).
	 */
	protected function getPaymentItems(DateEnrollment $eDateEnrollment, string $empty): string {

		$items = '';

		if(
			$eDateEnrollment->acceptUpdatePrice() and
			$eDateEnrollment->hasViveaQuestion() === FALSE
		) {
			$items .= \main\DesignUi::getRecordItem(
				self::p('price')->label,
				($eDateEnrollment['price'] === NULL) ? $empty : \util\TextUi::money($eDateEnrollment['price']),
				'<a href="'.self::urlUpdatePrice($eDateEnrollment).'">'.\Asset::icon('pencil').'</a>',
				'util-record-item-open'
			);
		} else if($eDateEnrollment->isPaymentUnmatched()) {
			$items .= \main\DesignUi::getRecordItem(self::p('price')->label, \util\TextUi::money($eDateEnrollment['price']));
		} else if(
			$eDateEnrollment->isOwing() and
			$eDateEnrollment->isRefunded() === FALSE
		) {
			$items .= \main\DesignUi::getRecordItem(s("Montant dû"), \util\TextUi::money($eDateEnrollment['price']));
		}

		if($eDateEnrollment->isRefunded()) {
			$items .= \main\DesignUi::getRecordItem(s("Place"), self::getRefunded($eDateEnrollment));
		} else if($eDateEnrollment->isRefundedInPart()) {
			$items .= \main\DesignUi::getRecordItem(s("Place"), self::getRefundedInPart($eDateEnrollment));
		}

		if(
			$eDateEnrollment->isPaymentUnmatched() and
			$eDateEnrollment->isPaidBySeveralSales()
		) {

			$value = '';

			foreach($eDateEnrollment['cSalePaid'] as $eSale) {

				$value .= '<div>';
					$value .= $eSale->canWrite() ? \selling\SaleUi::link($eSale) : s("n°{value}", encode($eSale['document']));
					if($eSale['paymentAmount'] !== NULL) {
						$value .= ' '.s("{value} reçus", \util\TextUi::money($eSale['paymentAmount']));
					}
				$value .= '</div>';

			}

			$items .= \main\DesignUi::getRecordItem(s("Ventes"), '<div>'.$value.'</div>');

		} else if($eDateEnrollment->isPaymentUnmatched()) {

			$action = $eDateEnrollment['eSaleSettle']->notEmpty()
				? '<a href="'.self::urlSettle($eDateEnrollment).'" class="btn btn-sm btn-outline-primary">'.s("Changer le règlement").'</a>'
				: '';

			$items .= \main\DesignUi::getRecordItem(s("Reçu"), \util\TextUi::money($eDateEnrollment['paymentReceived']), $action, 'util-record-item-action-below');

			$remaining = $eDateEnrollment->getPaymentRemaining();

			$items .= ($remaining < 0.0)
				? \main\DesignUi::getRecordItem(s("Trop-perçu"), '<b class="color-warning">'.\util\TextUi::money(-$remaining).'</b>')
				: \main\DesignUi::getRecordItem(s("Reste à payer"), '<b>'.\util\TextUi::money($remaining).'</b>');

		}

		if(self::hasPaymentLink($eDateEnrollment)) {

			$value = ($eDateEnrollment['paymentMailedAt'] === NULL)
				? s("Pas encore envoyé")
				: s("Envoyé le {value}", \util\DateUi::numeric($eDateEnrollment['paymentMailedAt'], \util\DateUi::DAY_MONTH));

			$action = '<div class="flex-buttons">';
				$action .= '<a data-ajax="/learning/dateEnrollment:doMailPayment" post-id="'.$eDateEnrollment['id'].'" class="btn btn-sm btn-outline-primary" data-waiter>'.(($eDateEnrollment['paymentMailedAt'] === NULL) ? s("Envoyer") : s("Renvoyer")).'</a>';
				if($eDateEnrollment['token'] !== NULL) {
					$action .= $this->getCopyPayment($eDateEnrollment, $eDateEnrollment['date']['eCommunity'], 'btn btn-sm btn-outline-primary', s("Copier le lien"), 'learning-payment-record-'.$eDateEnrollment['id']);
				}
			$action .= '</div>';

			$items .= \main\DesignUi::getRecordItem(s("Lien de paiement"), $value, $action, 'util-record-item-action-below');

		}

		return $items;

	}

	/**
	 * L'attestation de présence d'une place pointée d'une date finie sans leçon, dans la fiche : à
	 * télécharger, avec le jour où l'e-mail l'a portée, ou ce qui manque tant que la formation n'a pas
	 * ses objectifs. Mêmes conditions que la roue (`getAttestationActions()`). Le bouton passe sous son
	 * texte, comme ceux des rangées du paiement (`getPaymentItems()`).
	 */
	protected function getAttestationItems(DateEnrollment $eDateEnrollment): string {

		if($eDateEnrollment->hasPresenceAttestation() === FALSE) {
			return '';
		}

		if($eDateEnrollment->acceptPresenceAttestation()) {

			$value = ($eDateEnrollment['attestationMailedAt'] === NULL)
				? s("Pas encore envoyée")
				: s("Envoyée le {value}", \util\DateUi::textual($eDateEnrollment['attestationMailedAt'], \util\DateUi::DAY_MONTH));

			$action = '<a href="'.self::urlPresence($eDateEnrollment).'" class="btn btn-sm btn-outline-primary" data-ajax-download data-waiter>'.\Asset::icon('download').' '.s("Télécharger").'</a>';

		} else {
			$value = s("Les objectifs de la formation manquent");
			$action = '';
		}

		return \main\DesignUi::getRecordItem(s("Attestation de présence"), $value, $action, 'util-record-item-action-below');

	}

	/**
	 * Une ligne d'inscrit, que le pointage redessine seule (`learning-date-enrollment-<id>`). Avec
	 * `$attendance`, la case et les heures d'une confirmée ; une demande restée à confirmer garde
	 * les deux cellules vides. Sous 768 px, la ligne se lit en bloc (util-table-stack-line) : le nom,
	 * puis le reste des colonnes en une phrase, et le rang entier ouvre la fiche de la personne.
	 * Ce qui répond à l'état de la ligne, la confirmer, lui donner une place ou la pointer, se fait
	 * sur le rang à toutes les largeurs (util-table-stack-answer) ; le reste des gestes est dans la roue
	 * du bureau, et au téléphone dans la fiche.
	 */
	public function getRow(Date $eDate, DateEnrollment $eDateEnrollment, bool $attendance = FALSE): string {

		$cells = array_map(fn(string $column) => $this->getCell($eDate, $eDateEnrollment, $column), $this->getColumns($eDate, $attendance));

		// La fiche de la personne est à qui écrit la formation : pour l'encadrement, le rang ne s'ouvre pas.
		if($eDate['canWrite'] === FALSE) {
			return '<div class="util-table-row" id="learning-date-enrollment-'.$eDateEnrollment['id'].'">'.implode('', $cells).'</div>';
		}

		// Le chevron est le geste propre au téléphone, sans jumeau : au bureau, le nom mène à la même fiche, et
		// le CSS ne tire pas d'un lien de cellule celui qui couvre le rang (`util-table-row-open`). Il précède la
		// dernière cellule, où `util-table` pose son retrait, qu'il prendrait sinon à la colonne de bureau en s'effaçant.
		array_splice($cells, count($cells) - 1, 0, '<div class="hide-md-up util-table-stack-action"><a href="'.self::urlGet($eDateEnrollment).'">'.\Asset::icon('chevron-right').'</a></div>');

		$todo = $this->isPersonalTodo($eDateEnrollment) ? ' util-table-row-state util-deck-accent-todo' : '';

		return '<div class="util-table-row util-table-row-open'.$todo.'" id="learning-date-enrollment-'.$eDateEnrollment['id'].'">'.implode('', $cells).'</div>';

	}

	/**
	 * Ce qu'attend une demande ou une place en attente : la confirmer, ou lui donner une place, fermée
	 * avec sa raison quand il ne reste pas de place finançable, avec ses alertes sur une date pleine
	 * ou en pause. Une cellule vide sur les autres lignes, pour que la colonne reste la même d'une
	 * ligne à l'autre.
	 */
	protected function getAnswer(Date $eDate, DateEnrollment $eDateEnrollment): string {

		if($eDateEnrollment->acceptCancel() === FALSE) {
			return '<div class="learning-enrolled-answer"></div>';
		}

		$h = '';

		if($eDateEnrollment->acceptConfirm()) {
			$h .= '<a data-ajax="/learning/dateEnrollment:doConfirm" post-id="'.$eDateEnrollment['id'].'" class="btn btn-outline-primary btn-sm" data-waiter>'.s("Confirmer l'inscription").'</a>';
		}

		if($eDateEnrollment->acceptGiveSeat()) {

			if(
				$eDateEnrollment['vivea'] === DateEnrollment::FARMER and
				$eDate->isViveaFull()
			) {
				$h .= '<span class="btn btn-sm btn-outline-primary disabled">'.s("Donner une place").'</span>';
				$h .= '<span class="util-annotation">'.s("Aucune place finançable libre, {taken} sur {seats}", ['taken' => $eDate['takenVivea'], 'seats' => $eDate['seatsVivea']]).'</span>';
			} else {

				$h .= '<a data-ajax="/learning/dateEnrollment:doGiveSeat" post-id="'.$eDateEnrollment['id'].'" class="btn btn-outline-primary btn-sm" data-waiter>'.s("Donner une place").'</a>';

				// La date pleine ou en pause reçoit la personne, à la charge de l'équipe (`DateEnrollmentLib::giveSeat()`).
				if($eDate->getEnrollAlerts() !== []) {
					$h .= '<div class="util-block-warning">'.self::getEnrollAlerts($eDate).'</div>';
				}

			}

		}

		if($h === '') {
			return '<div class="learning-enrolled-answer"></div>';
		}

		return '<div class="util-table-stack-line-block util-table-stack-answer util-table-stack-answer-end learning-enrolled-answer">'.$h.'</div>';

	}

	/**
	 * Ce que doit une place, et le jour où son lien de paiement est parti : « 30,00 €, demandé le 03/11 ».
	 */
	protected static function getDue(DateEnrollment $eDateEnrollment): string {

		$price = \util\TextUi::money($eDateEnrollment['price']);

		if($eDateEnrollment['paymentMailedAt'] === NULL) {
			return $price;
		}

		return s("{price}, demandé le {day}", ['price' => $price, 'day' => \util\DateUi::numeric($eDateEnrollment['paymentMailedAt'], \util\DateUi::DAY_MONTH)]);

	}

	/**
	 * Sous le nom d'une place à vérifier, à la place de ce qu'elle doit : ce qu'elle a reçu sur son
	 * prix, puis ce qui reste, en gras comme sur la fiche, ou le trop-perçu, en orange. Payée par
	 * plusieurs ventes, elle n'en dit que le nombre, ses ventes se vérifiant chacune sur sa fiche.
	 */
	protected function getPaymentUnmatched(DateEnrollment $eDateEnrollment): string {

		if($eDateEnrollment->isPaidBySeveralSales()) {
			return '<div class="util-annotation"><b>'.s("{value} ventes ont reçu un paiement", $eDateEnrollment['cSalePaid']->count()).'</b></div>';
		}

		$remaining = $eDateEnrollment->getPaymentRemaining();

		$h = $this->getAnnotation(s("{received} reçus sur {price}", [
			'received' => \util\TextUi::money($eDateEnrollment['paymentReceived']),
			'price' => \util\TextUi::money($eDateEnrollment['price'])
		]));

		$h .= ($remaining < 0.0)
			? '<div class="util-annotation color-warning"><b>'.s("{value} de trop-perçu", \util\TextUi::money(-$remaining)).'</b></div>'
			: '<div class="util-annotation"><b>'.s("{value} restants", \util\TextUi::money($remaining)).'</b></div>';

		return $h;

	}

	/**
	 * Ce que Stripe a rendu ou perdu du règlement d'une place, et le jour : « Remboursée le 03/11 »
	 * à la place de ce qu'elle doit, « Remboursée en partie le 03/11 » sur une place qui reste payée,
	 * « Contestation perdue le 03/11 » quand la banque de la personne a repris le paiement.
	 */
	protected static function getRefunded(DateEnrollment $eDateEnrollment): string {

		$day = \util\DateUi::numeric($eDateEnrollment['refundedAt'], \util\DateUi::DAY_MONTH);

		if($eDateEnrollment['disputeLost']) {
			return s("Contestation perdue le {value}", $day);
		}

		return $eDateEnrollment->isRefundedInPart()
			? s("Remboursée en partie le {value}", $day)
			: s("Remboursée le {value}", $day);

	}

	/**
	 * Dans la fiche, une place remboursée en partie dit aussi le montant rendu, sur son prix :
	 * « Remboursée en partie le 03/11, 50,00 € sur 150,00 € ».
	 */
	protected static function getRefundedInPart(DateEnrollment $eDateEnrollment): string {

		$values = [
			'day' => \util\DateUi::numeric($eDateEnrollment['refundedAt'], \util\DateUi::DAY_MONTH),
			'amount' => \util\TextUi::money($eDateEnrollment['refunded']),
			'price' => \util\TextUi::money($eDateEnrollment['price']),
		];

		return $eDateEnrollment['disputeLost']
			? s("Contestation perdue le {day}, {amount} sur {price}", $values)
			: s("Remboursée en partie le {day}, {amount} sur {price}", $values);

	}

	/**
	 * Le lien de paiement s'envoie et se copie, dans la fiche comme dans la roue, à une place que la
	 * personne peut payer et qui n'a pas été remboursée (`DateEnrollmentLib::mailPayment()` refuse
	 * aussi celle-ci).
	 */
	protected static function hasPaymentLink(DateEnrollment $eDateEnrollment): bool {

		return (
			$eDateEnrollment->acceptMailPayment() and
			$eDateEnrollment->isRefunded() === FALSE and
			$eDateEnrollment->isPaymentUnmatched() === FALSE
		);

	}

	/**
	 * Sous le statut VIVEA, où le prix vit dans le suivi : le jour du paiement, ou celui où son lien
	 * est parti.
	 */
	protected static function getPayment(DateEnrollment $eDateEnrollment): string {

		if($eDateEnrollment->isPaid()) {
			return s("Payé le {value}", \util\DateUi::numeric($eDateEnrollment['paidAt'], \util\DateUi::DAY_MONTH));
		}

		if($eDateEnrollment->isRefunded()) {
			return self::getRefunded($eDateEnrollment);
		}

		if(
			$eDateEnrollment->isDue() and
			$eDateEnrollment['paymentMailedAt'] !== NULL
		) {
			return s("Demandé le {value}", \util\DateUi::numeric($eDateEnrollment['paymentMailedAt'], \util\DateUi::DAY_MONTH));
		}

		return '';

	}

	/**
	 * Une ligne financée ouverte à qui il manque une information que VIVEA demande : la liste la
	 * signale, la fiche dit laquelle (`getPersonalTodo()`).
	 */
	protected function isPersonalTodo(DateEnrollment $eDateEnrollment): bool {

		return (
			$eDateEnrollment->isViveaFarmer() and
			$eDateEnrollment->getPersonalMissing() !== []
		);

	}

	/**
	 * Naissance ou code postal absents. VIVEA les attend d'une personne qu'il finance : le tiret dit la
	 * valeur manquante, et la pastille « À compléter » le dit déjà sur le téléphone. Sans objet pour les
	 * autres, la cellule reste vide.
	 */
	protected function getPersonalCellEmpty(DateEnrollment $eDateEnrollment): string {

		if($eDateEnrollment->isViveaFarmer()) {
			return '<div class="util-table-stack-line-value hide-sm-down">'.\util\TextUi::none().'</div>';
		} else {
			return '<div class="hide-sm-down"></div>';
		}

	}

	/**
	 * Le suivi VIVEA se tient avant la date : passée ou annulée, il n'y a plus rien à y faire, et la
	 * colonne ne porterait que des tirets. Elle reste après la date tant qu'une inscription financée
	 * ouverte attend une information que VIVEA demande (`personalMissing`).
	 */
	protected function hasViveaColumn(Date $eDate): bool {

		$eDate->expects(['personalMissing']);

		return (
			$eDate->hasViveaFunding() and
			($eDate->isUpcoming() or $eDate['personalMissing'])
		);

	}

	public static function getViveaBlock(DateEnrollment $eDateEnrollment): string {
		return self::getViveaBlockBadge().' '.self::p('viveaBlock')->values[$eDateEnrollment['viveaBlock']];
	}

	protected static function getViveaBlockBadge(): string {
		return '<span class="badge badge-danger badge-dot">'.s("Bloquée").'</span>';
	}

	public static function getViveaBadges(DateEnrollment $eDateEnrollment): string {
		return $eDateEnrollment['viveaCapped'] ? '<span class="badge badge-warning badge-dot">'.s("Plafond de 2 000 € atteint").'</span>' : '';
	}

	/**
	 * Ce qui aide l'équipe à vérifier la personne dans l'extranet VIVEA.
	 */
	public static function getViveaReason(DateEnrollment $eDateEnrollment): string {

		$reasons = [];

		if($eDateEnrollment['vivea'] === DateEnrollment::PUBLIC) {
			$reasons[] = s("Non finançable par VIVEA");
		}

		if($eDateEnrollment['viveaAlready'] === FALSE) {
			$reasons[] = s("Première formation VIVEA");
		}

		if($eDateEnrollment['viveaChanged'] === TRUE) {
			$reasons[] = s("Nom ou statut changé");
		}

		return implode(' · ', $reasons);

	}

	/**
	 * Le suivi VIVEA d'une personne : l'équipe y note ce que l'extranet lui dit, statut compris. Le
	 * statut y est seul de ses trois questions : sans ce que `LearningDate.changeVivea()` attend, ses
	 * attributs lèveraient au rendu et feraient tomber les `onrender` suivants de la page. Il commande
	 * ici le blocage et le plafond (`LearningDate.changeViveaTracking()`). La demande
	 * d'attestation reste hors du formulaire : elle part tout de suite, sans rien enregistrer.
	 * `$origin`, posé par la page entière seule, voyage par l'enregistrement et par la demande.
	 */
	public function updateVivea(DateEnrollment $eDateEnrollment, string $origin = ''): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/dateEnrollment:doUpdateVivea');

			$h .= $form->hidden('id', $eDateEnrollment);

			if($origin !== '') {
				$h .= $form->hidden('origin', $origin);
			}

			if($eDateEnrollment->hasViveaQuestion()) {

				$h .= $form->dynamicGroup($eDateEnrollment, 'vivea*', function(\PropertyDescriber $d) use($eDateEnrollment) {

					$d->attributes = ['oninput' => 'LearningDate.changeViveaTracking(this); LearningDate.changeViveaPrice(this)', 'onrender' => 'LearningDate.changeViveaTracking(this)'];

					if($eDateEnrollment['date']['seatsVivea'] !== NULL) {
						$d->after = \util\FormUi::info(p("En non finançable, l'inscription ne compte plus dans la place finançable.", "En non finançable, l'inscription ne compte plus dans les {value} places finançables.", $eDateEnrollment['date']['seatsVivea']));
					}

				});

			}

			if($eDateEnrollment->acceptUpdatePrice()) {

				$h .= $form->dynamicGroup($eDateEnrollment, 'price*', function(\PropertyDescriber $d) use($eDateEnrollment) {
					$d->attributes['data-price-public'] = $eDateEnrollment['pricePublic'];
					// Le prix posé par l'équipe ne suit plus le statut (`LearningDate.changeViveaPrice()`).
					$d->attributes['data-edited'] = $eDateEnrollment['priceCustom'] ? '1' : '0';
					$d->attributes['oninput'] = 'this.dataset.edited = 1; LearningDate.changePrice(this)';
					$d->attributes['onrender'] = 'LearningDate.changePrice(this)';
				});

				// Une place en attente reçoit son lien avec la place qu'on lui donne, une place remboursée
				// ou à vérifier n'en reçoit plus (`DateEnrollment::acceptPay()`, `DateEnrollmentLib::getMailPaymentRefusal()`).
				if(
					$eDateEnrollment->isTaken() and
					$eDateEnrollment->isRefunded() === FALSE and
					$eDateEnrollment->isPaymentUnmatched() === FALSE
				) {
					$h .= $form->group(s("Lui envoyer le lien de paiement"), $form->yesNo('sendPayment', FALSE), ['data-wrapper' => 'sendPayment']);
				}

			} else if($eDateEnrollment['paidAt'] !== NULL) {
				$h .= $form->group(s("Prix"), '<div>'.\util\TextUi::money($eDateEnrollment['price']).'</div><div class="util-annotation">'.s("Payé le {value}", \util\DateUi::numeric($eDateEnrollment['paidAt'], \util\DateUi::DAY_MONTH)).'</div>');
			}

			$h .= $form->dynamicGroups($eDateEnrollment, ['viveaBlock', 'viveaCapped']);
			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		if($eDateEnrollment['viveaBlock'] === DateEnrollment::ATTESTATION) {

			$h .= '<div class="mt-2">';

				if($eDateEnrollment->acceptMailAttestation()) {
					$h .= '<a data-ajax="/learning/dateEnrollment:doMailAttestation" post-id="'.$eDateEnrollment['id'].'"'.($origin === '' ? '' : ' post-origin="'.$origin.'"').' class="btn btn-outline-primary" data-waiter>'.\Asset::icon('envelope').' '.s("Demander l'attestation").'</a>';
				}

				if($eDateEnrollment['viveaAttestationMailedAt'] !== NULL) {
					$h .= '<div class="util-annotation mt-1">'.s("Dernière demande le {value}", \util\DateUi::textual($eDateEnrollment['viveaAttestationMailedAt'], \util\DateUi::DATE_HOUR_MINUTE)).'</div>';
				}

			$h .= '</div>';

		}

		return new \Panel(
			id: 'panel-learning-date-enrollment-vivea',
			title: s("Suivi VIVEA"),
			subTitle: $eDateEnrollment->getName(),
			body: $h
		);

	}

	/**
	 * L'interrupteur qui pointe la personne, et ses heures, celles de la date tant qu'elles ne sont pas
	 * corrigées, qui s'éditent sur place ; le tiret pour une confirmée qui n'est pas venue.
	 * L'interrupteur poste l'intention, pointer ou dépointer. Pointer répond à ce qu'attend une date
	 * finie : l'interrupteur et les heures passent au-dessus du lien qui couvre le rang
	 * (util-table-stack-answer), chacun sur sa rangée au téléphone, derrière le nom de sa colonne. Une
	 * ligne qui ne se pointe pas garde ses deux cellules, vides, et une absence n'a pas d'heures.
	 */
	protected function getAttended(DateEnrollment $eDateEnrollment): string {

		if($eDateEnrollment->acceptAttend() === FALSE) {
			return '<div></div>';
		}

		$h = '<div class="util-table-stack-line-block util-table-stack-answer util-table-stack-answer-center learning-enrolled-presence" data-label="'.s("Présence").'">';
			$h .= \util\TextUi::switch([
				'data-ajax' => $eDateEnrollment->isAttended() ? '/learning/dateEnrollment:doUnattend' : '/learning/dateEnrollment:doAttend',
				'post-id' => $eDateEnrollment['id']
			], $eDateEnrollment->isAttended(), s("Oui"), s("Non"));
		$h .= '</div>';

		return $h;

	}

	protected function getAttendedHours(DateEnrollment $eDateEnrollment): string {

		if($eDateEnrollment->acceptAttend() === FALSE or $eDateEnrollment->isAttended() === FALSE) {
			return '<div></div>';
		}

		$h = '<div class="util-table-stack-line-block util-table-stack-answer util-table-stack-answer-end learning-enrolled-hours" data-label="'.s("Heures").'">';
			$h .= $eDateEnrollment->quick('attendedMinutes', CourseUi::getDuration($eDateEnrollment->getAttendedMinutes()), validate: ['canAttend', 'acceptAttendedMinutes']);
		$h .= '</div>';

		return $h;

	}

	/**
	 * La case Quiz : vide pour une ligne qui ne peut pas passer le quiz, sinon la cellule du suivi de la
	 * leçon quiz (`ProgressUi::getTrackCell()`), qui pose le tiret de `none()` pour une confirmée qui ne l'a
	 * pas encore passé ni fait constater.
	 */
	protected function getQuiz(DateEnrollment $eDateEnrollment): string {

		if(self::hasQuiz($eDateEnrollment) === FALSE) {
			return '<div></div>';
		}

		return '<div class="util-table-stack-line-block" data-label="'.s("Quiz").'">'.new ProgressUi()->getTrackCell($eDateEnrollment['quizTrack']).'</div>';

	}

	/**
	 * Un repère vert pour la personne qui a répondu au questionnaire, son nom au survol au bureau et
	 * écrit dans la carte du téléphone ; rien sinon. Les réponses elles-mêmes ne se rattachent à
	 * personne.
	 */
	protected function getSurveyAnswered(DateEnrollment $eDateEnrollment): string {

		if($eDateEnrollment['surveyAnswered'] === FALSE) {
			return '';
		}

		return '<span class="util-tooltip color-success" data-tooltip="'.s("A répondu").'">'.\Asset::icon('check-lg').'<span class="util-table-stack-card-only"> '.s("A répondu au questionnaire").'</span></span>';

	}

	/**
	 * « 3 sur 5 » : les lignes du tableau dont l'inscription porte un diagnostic, sur toutes ses lignes.
	 */
	protected function getDiagnosticCount(array $groups): string {

		$total = 0;
		$answered = 0;

		foreach($groups as $cDateEnrollmentGroup) {
			$total += $cDateEnrollmentGroup->count();
			$answered += $cDateEnrollmentGroup->find(fn(DateEnrollment $e) => $e['diagnostic']->notEmpty())->count();
		}

		return s("{value} sur {total}", ['value' => $answered, 'total' => $total]);

	}

	/**
	 * « 3 sur 5 » : les lignes du tableau qui ont donné leur niveau de départ, sur toutes ses lignes.
	 */
	protected function getBeforeCount(array $groups): string {

		$total = 0;
		$answered = 0;

		foreach($groups as $cDateEnrollmentGroup) {
			$total += $cDateEnrollmentGroup->count();
			$answered += $cDateEnrollmentGroup->find(fn(DateEnrollment $e) => $e['cObjectiveAnswerBefore']->notEmpty())->count();
		}

		return s("{value} sur {total}", ['value' => $answered, 'total' => $total]);

	}

	/**
	 * Un repère vert pour la personne qui a donné son niveau de départ, sur un objectif au moins, et le
	 * tiret sinon dans la table. Au téléphone, la carte l'écrit en toutes lettres quand il est donné,
	 * et rien sinon : l'absence de la ligne suffit. Le niveau lui-même se lit dans l'export.
	 */
	protected function getBeforeAnswered(DateEnrollment $eDateEnrollment): string {

		$eDateEnrollment->expects(['cObjectiveAnswerBefore']);

		if($eDateEnrollment['cObjectiveAnswerBefore']->empty()) {
			return '<span class="util-table-stack-table-only">'.\util\TextUi::none().'</span>';
		}

		return '<span class="color-success">'.\Asset::icon('check-lg').'<span class="util-table-stack-card-only"> '.s("Niveau de départ indiqué").'</span></span>';

	}

	/**
	 * La ligne peut-elle passer le quiz : confirmée, et portée par un compte, le quiz ne se passant
	 * qu'avec un compte. La liste laisse vide la case des autres et garde le tiret à la confirmée qui ne
	 * l'a pas encore passé. L'export a ses propres valeurs, « - » pour les autres et le vide pour elle.
	 */
	protected static function hasQuiz(DateEnrollment $eDateEnrollment): bool {

		return (
			$eDateEnrollment['status'] === DateEnrollment::CONFIRMED and
			$eDateEnrollment['user']->notEmpty()
		);

	}

	/**
	 * Qui a annulé la ligne, et quand : la personne, le réseau, ou l'annulation de la date. Avec
	 * `$afterState`, la phrase suit la pastille « Annulée » de la fiche, qui dit déjà l'annulation.
	 */
	protected function getCanceled(Date $eDate, DateEnrollment $eDateEnrollment, bool $afterState = FALSE): string {

		$day = \util\DateUi::numeric($eDateEnrollment['canceledAt'], \util\DateUi::DAY_MONTH);
		$community = encode($eDate['course']['community']['name']);

		return match($eDateEnrollment['canceledBy']) {
			DateEnrollment::USER => $afterState ? s("À sa demande le {value}", $day) : s("Annulée à sa demande le {value}", $day),
			DateEnrollment::COMMUNITY => $afterState ? s("Par {community} le {day}", ['community' => $community, 'day' => $day]) : s("Annulée par {community} le {day}", ['community' => $community, 'day' => $day]),
			DateEnrollment::DATE => s("Date annulée le {value}", $day)
		};

	}

	/**
	 * La marque d'une inscription faite au nom d'une structure qui avait un abonnement
	 * ce jour-là : l'équipe sait qui ne pas facturer quand la formation se règle directement au réseau.
	 */
	public static function getSubscribedBadge(DateEnrollment $eDateEnrollment): string {

		if($eDateEnrollment['subscribedAt'] === NULL) {
			return '';
		}

		return ' <span class="badge badge-neutral">'.s("Abonnement").'</span>';

	}

	/**
	 * La structure choisie par un membre, sinon la ferme saisie sur la page publique.
	 */
	public static function getStructure(DateEnrollment $eDateEnrollment): string {

		if($eDateEnrollment['structure']->notEmpty()) {
			return encode($eDateEnrollment['structure']['name']);
		}

		if($eDateEnrollment['structureName'] !== NULL) {
			return encode($eDateEnrollment['structureName']);
		}

		return s("À titre personnel");

	}

	/**
	 * La roue d'une place pointée d'une date finie sans leçon (lot L8f) : son attestation de présence
	 * à télécharger, et le jour où l'e-mail la lui a portée, quand la formation a ses objectifs : sans
	 * eux, l'attestation ne se délivre pas, et le disque éteint de la fiche de la date dit ce qui manque.
	 * S'y ajoute, sur une date que VIVEA finance, le mail de clôture qu'a reçu la place. Les autres
	 * lignes n'en ont pas, la date passée n'ayant plus d'autre geste.
	 */
	protected function getAttestationActions(DateEnrollment $eDateEnrollment): string {

		$items = '';

		if($eDateEnrollment->acceptPresenceAttestation()) {

			$items .= '<a href="'.self::urlPresence($eDateEnrollment).'" class="dropdown-item" data-ajax-download data-waiter>';
				$items .= '<div class="util-item-label">'.s("Attestation de présence").'</div>';
				if($eDateEnrollment['attestationMailedAt'] !== NULL) {
					$items .= '<div class="util-item-more">'.s("Envoyée le {value}", \util\DateUi::textual($eDateEnrollment['attestationMailedAt'], \util\DateUi::DAY_MONTH)).'</div>';
				}
			$items .= '</a>';

		}

		$items .= $this->getClosingActions($eDateEnrollment, $items !== '');

		if($items === '') {
			return '';
		}

		return \main\DesignUi::getGear($items, $eDateEnrollment->getName(), 'btn-sm');

	}

	/**
	 * Le certificat qu'a reçu la place et le renvoi du mail de clôture, à la main : rien ne repart seul.
	 */
	protected function getClosingActions(DateEnrollment $eDateEnrollment, bool $divider): string {

		if($eDateEnrollment['closingMailedAt'] === NULL) {
			return '';
		}

		$eDateEnrollment->expects(['eDateCertificate']);

		$h = $divider ? '<div class="dropdown-divider"></div>' : '';

		$eDateCertificate = $eDateEnrollment['eDateCertificate'];

		if($eDateCertificate->notEmpty()) {
			$h .= '<a href="'.DateCertificateUi::url($eDateCertificate).'" class="dropdown-item" data-ajax-download data-waiter>';
				$h .= '<div class="util-item-label">'.s("Certificat VIVEA").'</div>';
				$h .= '<div class="util-item-more">'.s("Envoyé le {value}", \util\DateUi::textual($eDateCertificate['mailedAt'], \util\DateUi::DAY_MONTH)).'</div>';
			$h .= '</a>';
		}

		// Une place servie sans page a reçu le replay : elle le garde dans sa roue quand la date n'a plus de lien à renvoyer.
		if(
			$eDateCertificate->empty() and
			$eDateEnrollment->acceptResendClosing() === FALSE
		) {
			$h .= '<a class="dropdown-item disabled">';
				$h .= '<div class="util-item-label">'.s("Replay").'</div>';
				$h .= '<div class="util-item-more">'.s("Envoyé le {value}", \util\DateUi::textual($eDateEnrollment['closingMailedAt'], \util\DateUi::DAY_MONTH)).'</div>';
			$h .= '</a>';
		}

		if($eDateEnrollment->acceptResendClosing()) {

			if($eDateCertificate->notEmpty()) {
				$h .= '<div class="dropdown-divider"></div>';
			}

			$h .= '<a data-ajax="/learning/dateEnrollment:doResendClosing" post-id="'.$eDateEnrollment['id'].'" class="dropdown-item" data-confirm="'.s("Renvoyer l'e-mail à {value} ?", encode($eDateEnrollment->getName())).'" data-waiter>';
				if($eDateEnrollment['date']['replayUrl'] === NULL) {
					$h .= s("Renvoyer le certificat");
				} else if($eDateCertificate->empty()) {
					$h .= '<div class="util-item-label">'.s("Renvoyer le replay").'</div>';
					$h .= '<div class="util-item-more">'.s("Envoyé le {value}", \util\DateUi::textual($eDateEnrollment['closingMailedAt'], \util\DateUi::DAY_MONTH)).'</div>';
				} else {
					$h .= s("Renvoyer le certificat et le replay");
				}
			$h .= '</a>';

		}

		return $h;

	}

	/**
	 * La roue d'une ligne ouverte, qui s'ouvre sur les gestes du réseau, hors ce qui répond à l'état de
	 * la ligne, posé sur le rang (`getAnswer()`). Une ligne annulée, ou d'une date passée, n'en a pas.
	 */
	protected function getActions(Date $eDate, DateEnrollment $eDateEnrollment): string {

		if($eDateEnrollment->acceptCancel() === FALSE) {
			return '';
		}

		$items = '';

		if($eDateEnrollment->acceptUpdateVivea()) {
			$items .= '<a href="'.self::urlUpdateVivea($eDateEnrollment).'" class="dropdown-item">'.s("Suivi VIVEA").'</a>';
		}

		$items .= $this->getPaymentActions($eDate, $eDateEnrollment);
		$items .= $this->getMoveAction($eDateEnrollment, TRUE);

		if($items !== '') {
			$items .= '<div class="dropdown-divider"></div>';
		}

		$items .= $this->getCancelByCommunity($eDateEnrollment);

		return \main\DesignUi::getGear($items, $eDateEnrollment->getName(), 'btn-sm');

	}

	/**
	 * Le déplacement vers une autre date, dans la roue d'une ligne (`$gear`) et en disque à côté des
	 * rangées de la fiche. Une place réglée ne se déplace pas, en ligne comme en espèces : le geste reste à sa
	 * place, grisé, avec la raison. L'annulation ne rembourse rien, la vente reste à la ligne annulée
	 * (`DateEnrollmentSaleLib::cancelPayment()`). Une place remboursée, que `acceptMove()` ne
	 * distingue pas, ne se déplace pas non plus : elle emporterait sa vente remboursée
	 * (`DateEnrollmentLib::getPaymentState()`). Une vente réglée en tout ou en partie, sans règlement
	 * posé sur la ligne, la retient de même (`paidSale`, posé par la page avec `refundedAt`).
	 */
	protected function getMoveAction(DateEnrollment $eDateEnrollment, bool $gear): string {

		$label = s("Déplacer vers une autre date");

		if($eDateEnrollment->acceptMove()) {

			if($eDateEnrollment->isRefunded()) {
				$reason = s("Remboursée, à annuler avant d'inscrire la personne à une autre date");
			} else if($eDateEnrollment['paidSale']) {
				$reason = s("Réglée en tout ou en partie, à annuler avant d'inscrire la personne à une autre date");
			} else {
				return $gear
					? '<a href="'.self::urlMove($eDateEnrollment).'" class="dropdown-item">'.$label.'</a>'
					: \main\DesignUi::getDiscLink($label, 'arrow-left-right', ['href' => self::urlMove($eDateEnrollment)]);
			}

		} else if($eDateEnrollment->isPaid()) {
			$reason = s("Payée, à annuler avant d'inscrire la personne à une autre date");
		} else {
			return '';
		}

		return $gear
			? '<a class="dropdown-item disabled"><div class="util-item-label">'.$label.'</div><div class="util-item-more">'.$reason.'</div></a>'
			: \main\DesignUi::getDiscLink($label.'<span class="util-annotation">'.$reason.'</span>', 'arrow-left-right', [], disabled: TRUE);

	}

	/**
	 * Le panneau du déplacement : les autres dates à venir de la formation, chacune avec ses places ou
	 * ce qui la ferme (`DateEnrollmentLib::getMoveDates()`), puis, la date choisie, ce que le geste
	 * fera et l'e-mail que la personne recevra (`getMoveDetail()`), que le choix redessine sans rien
	 * écrire (`LearningDate.changeMoveDate()`).
	 */
	public function move(DateEnrollment $eDateEnrollment, \Collection $cDate): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/dateEnrollment:doMove', ['id' => 'learning-date-enrollment-move']);

			$h .= $form->hidden('id', $eDateEnrollment);

			if($cDate->empty()) {
				$h .= '<div class="util-empty">'.s("La formation n'a aucune autre date à venir.").'</div>';
			} else {

				if($eDateEnrollment['moveOpen'] === FALSE) {
					$h .= '<div class="util-empty">'.s("Aucune autre date ne peut accueillir cette personne.").'</div>';
				}

				$values = [];

				foreach($cDate as $eDate) {
					$values[$eDate['id']] = \util\FormUi::radioOption(DateUi::getDays($eDate), self::getMoveReason($eDate));
				}

				$h .= $form->group(s("Nouvelle date"), $form->radios('date', $values, NULL, [
					'required' => TRUE,
					'callbackRadioAttributes' => fn($option, $id) => ($cDate[$id]['moveRefusal'] === NULL)
						? ['oninput' => 'LearningDate.changeMoveDate(this)']
						: ['disabled' => 'disabled']
				]));

				if($eDateEnrollment['moveOpen'] === TRUE) {
					$h .= $this->getMoveDetail($form, new DateEnrollment(['date' => new Date()]), []);
				}

			}

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-date-enrollment-move',
			title: s("Déplacer vers une autre date"),
			subTitle: $eDateEnrollment->getName().' · '.DateUi::getDays($eDateEnrollment['date']),
			body: $h
		);

	}

	/**
	 * Sous chaque date du panneau : ce qui la ferme au déplacement, ce dont l'équipe est avertie, ou
	 * ses places.
	 */
	protected static function getMoveReason(Date $eDate): string {

		if($eDate['moveRefusal'] !== NULL) {
			return match($eDate['moveRefusal']) {
				'closed' => s("N'est plus ouverte aux inscriptions"),
				'move.enrolled' => s("Déjà inscrit à cette date"),
				'move.structure' => s("Une autre personne de sa structure y est inscrite"),
				'move.emailEnrolled' => s("Son adresse e-mail figure sur l'inscription annulée d'un autre compte"),
				'move.replacedPaid' => s("Son inscription annulée de cette date a reçu un règlement"),
				'move.replacedRefunded' => s("Son inscription annulée de cette date a été remboursée")
			};
		}

		if($eDate->getEnrollAlerts() !== []) {
			return self::getEnrollAlerts($eDate);
		}

		return ($eDate['seats'] === NULL)
			? p("{value} place prise", "{value} places prises", $eDate['taken'])
			: p("{value} place prise sur {seats}", "{value} places prises sur {seats}", $eDate['taken'], ['seats' => $eDate['seats']]);

	}

	/**
	 * Ce dont l'équipe est avertie quand elle inscrit quelqu'un sur la date, au déplacement, à l'ajout
	 * comme en donnant une place (`Date::getEnrollAlerts()`), chaque raison dite.
	 */
	protected static function getEnrollAlerts(Date $eDate): string {

		$alerts = array_map(fn(string $alert) => match($alert) {
			'ended' => s("Inscriptions closes"),
			'paused' => s("Inscriptions en pause"),
			'noSeat' => s("Aucune place libre, {taken} sur {seats}", ['taken' => $eDate['taken'], 'seats' => $eDate['seats']])
		}, $eDate->getEnrollAlerts());

		return implode('. ', $alerts);

	}

	/**
	 * Ce qui suit le choix de la date, dans un seul bloc que `doMovePreview` redessine : le statut
	 * VIVEA et le prix quand l'arrivée les demande, ce que le geste fera, le bouton, puis l'e-mail
	 * (`$mail`). Avant le choix, le bouton seul. Un changement du statut ou du prix redessine le bloc
	 * (`LearningDate.changeMoveDetail()`) : l'e-mail montré est celui qui partira.
	 */
	public function getMoveDetail(\util\FormUi $form, DateEnrollment $eDateEnrollment, array $mail): string {

		$eDate = $eDateEnrollment['date'];

		$h = '<div id="learning-date-enrollment-move-detail" onchange="LearningDate.changeMoveDetail(this)">';

		if($eDate->empty()) {
			$h .= $form->group(content: $form->submit(s("Déplacer")));
			$h .= '</div>';
			return $h;
		}

		[$customize, $test] = DateUi::getSendButtons($eDate, DateEnrollment::CUSTOMIZE_MOVED, $mail);

		$h .= self::getViveaFields($form, $eDateEnrollment, byCommunity: TRUE);

		if($eDate['offer'] === Date::TRAINEE) {

			$h .= $form->dynamicGroup($eDateEnrollment, 'price*', function(\PropertyDescriber $d) use($eDateEnrollment) {

				$d->after = \util\FormUi::info(s("0 pour la gratuité."));
				$d->attributes['data-price-public'] = $eDateEnrollment['pricePublic'];
				$d->attributes['oninput'] = 'this.dataset.edited = 1';

				// Un prix écrit par l'équipe ne suit plus le statut VIVEA quand le bloc se redessine.
				if($eDateEnrollment['priceCustom']) {
					$d->attributes['data-edited'] = 1;
				}

			});

		}

		$name = $eDateEnrollment->getName();
		$dayFrom = mb_strtolower(DateUi::getDays($eDateEnrollment['eDateFrom']));

		$lines = [
			['icon' => 'calendar-check', 'text' => s("<b>{name}</b> passe {date}, inscription confirmée.", ['name' => $name, 'date' => self::getDayOn($eDateEnrollment)])]
		];

		if($eDate['cDateEnrollmentPerson']->notEmpty()) {
			$lines[] = ['icon' => 'calendar-x', 'text' => s("Son inscription annulée de cette date est remplacée.")];
		}

		if($eDateEnrollment['advancesWaiting']) {
			$lines[] = ['icon' => 'people', 'text' => $eDateEnrollment['eDateFrom']->hasViveaFunding()
				? s("Sa place {date} revient à une personne en liste d'attente.", ['date' => $dayFrom])
				: s("Sa place {date} revient à la première personne en liste d'attente.", ['date' => $dayFrom])];
		} else {
			$lines[] = ['icon' => 'people', 'text' => s("Sa place {date} se libère.", ['date' => $dayFrom])];
		}

		$lines[] = ($mail === [])
			? ['icon' => 'envelope-slash', 'text' => s("<b>Aucun e-mail</b> ne partira, cette personne n'a plus de compte.")]
			: ['icon' => 'envelope', 'text' => s("Un e-mail lui donne sa nouvelle date.")];

		$action = '<div class="flex-buttons">'.$form->submit(s("Déplacer")).(MailTemplateUi::hasPreview($mail) ? '' : $test).'</div>';

		if($eDate->getEnrollAlerts() !== []) {
			$h .= $form->group(content: '<div class="util-block-warning">'.self::getEnrollAlerts($eDate).'</div>');
		}

		$h .= $form->group(content: \main\DesignUi::getWeigh('info', 'arrow-left-right', s("Déplacer {value}", $name), NULL, $lines, [], NULL, $action));

		$h .= MailTemplateUi::getSend($customize, $test, $mail);

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'annulation par l'équipe, dans la roue d'une ligne.
	 */
	protected function getCancelByCommunity(DateEnrollment $eDateEnrollment): string {
		return '<a href="'.self::urlCancelByCommunity($eDateEnrollment).'" class="dropdown-item">'.s("Annuler l'inscription").'</a>';
	}

	public static function urlCancelByCommunity(DateEnrollment $eDateEnrollment): string {
		return '/learning/dateEnrollment:cancelByCommunity?id='.$eDateEnrollment['id'];
	}

	/**
	 * L'annulation d'une place par l'équipe, frère d'« Annuler la date » (`DateUi::cancel()`) : ce que
	 * le geste change, puis l'e-mail que la personne recevra (`$mail`, vide pour un compte fermé).
	 * La page pose `losesLessons` et `advancesWaiting`, vrai quand l'annulation donnera la place à une
	 * personne en attente (`DateEnrollmentLib::cancel()`), et `seatStaysFree`, vrai quand la clôture des
	 * inscriptions la lui retient. Sur une date que VIVEA finance, la place peut aller à une autre que
	 * la première de la liste : la ligne ne la désigne pas. `$origin`, posé par la page entière seule,
	 * voyage par le geste.
	 */
	public function cancelByCommunity(DateEnrollment $eDateEnrollment, array $mail, string $origin = ''): \Panel {

		$eDateEnrollment->expects(['losesLessons', 'advancesWaiting', 'seatStaysFree']);

		$eDate = $eDateEnrollment['date'];

		$lines = [
			($mail === [])
				? ['icon' => 'envelope-slash', 'text' => s("<b>Aucun e-mail</b> ne partira, cette personne n'a plus de compte.")]
				: ['icon' => 'envelope', 'text' => s("<b>{value}</b> recevra un e-mail qui annonce l'annulation.", $eDateEnrollment->getName())],
			['icon' => 'x-circle', 'text' => s("Son inscription passera à « Annulée ».")]
		];

		// Le lien d'une place à vérifier ne part plus : seul le paiement déjà reçu reste à dire.
		if($eDateEnrollment->isPaymentUnmatched()) {
			$lines[] = ['icon' => 'credit-card', 'text' => s("Le paiement déjà reçu ne sera pas remboursé.")];
		} else if(
			$eDateEnrollment->isDue() and
			$eDateEnrollment->isRefunded() === FALSE
		) {
			$lines[] = ['icon' => 'credit-card', 'text' => s("Son lien de paiement ne marchera plus.")];
		}

		if($eDateEnrollment['losesLessons']) {
			$lines[] = ['icon' => 'journal-x', 'text' => s("Cette personne n'aura plus accès aux leçons de la formation. Sa progression lui sera rendue si son inscription est de nouveau confirmée.")];
		}

		if($eDateEnrollment['advancesWaiting']) {
			$lines[] = ['icon' => 'person-check', 'text' => $eDate->hasViveaFunding()
				? s("<b>Une personne en liste d'attente</b> recevra la place, et un e-mail le lui dira.")
				: s("<b>La première personne en liste d'attente</b> recevra la place, et un e-mail le lui dira.")];
		} else if($eDateEnrollment['seatStaysFree']) {
			$lines[] = ['icon' => 'people', 'text' => s("Les inscriptions sont closes, personne de la liste d'attente ne prend sa place.")];
		}

		[$customize, $test] = DateUi::getSendButtons($eDate, DateEnrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY, $mail);

		$body = \main\DesignUi::getWeigh('info', 'x-circle', DateUi::getDays($eDate), NULL, $lines, [], FALSE);

		$body .= '<div class="flex-buttons">';
			$body .= '<a data-ajax="/learning/dateEnrollment:doCancelByCommunity" post-id="'.$eDateEnrollment['id'].'"'.($origin === '' ? '' : ' post-origin="'.$origin.'"').' class="btn btn-primary" data-waiter>'.s("Annuler l'inscription").'</a>';
			$body .= '<a onclick="Lime.Panel.closeLast()" class="btn btn-outline-primary">'.s("Garder l'inscription").'</a>';
			$body .= MailTemplateUi::hasPreview($mail) ? '' : $test;
		$body .= '</div>';

		$body .= MailTemplateUi::getSend($customize, $test, $mail);

		return new \Panel(
			id: 'panel-learning-date-enrollment-cancel',
			title: s("Annuler l'inscription ?"),
			subTitle: encode($eDate['course']['name']),
			body: $body
		);

	}

	/**
	 * La copie du lien de paiement, dans la roue d'une ligne et dans la fiche. L'écran n'affiche pas le lien :
	 * `doCopy()` le lit dans un nœud caché d'identifiant `$id`, propre à chacune des deux places, et posé dans le
	 * libellé, pour que la liste de la roue ne porte que ses entrées, comme `DateUi::getCopyPublic()`.
	 */
	protected function getCopyPayment(DateEnrollment $eDateEnrollment, \structure\Community $eCommunity, string $class, string $label, string $id): string {

		return \util\TextUi::copy('#'.$id, s("Lien copié"), $label.'<span class="hide" id="'.$id.'">'.encode(DatePublicUi::urlEnrollment($eCommunity, $eDateEnrollment['token'])).'</span>', $class, FALSE);

	}

	/**
	 * Les gestes d'une place due : son lien de paiement à envoyer ou à copier, celui de la page de
	 * l'inscription, et son prix, qui sur une date VIVEA se pose dans le suivi. `eCommunity` est posé
	 * sur la date par la page, pour l'adresse du lien.
	 */
	protected function getPaymentActions(Date $eDate, DateEnrollment $eDateEnrollment): string {

		$items = '';

		if(
			$eDateEnrollment->isPaymentUnmatched() and
			$eDateEnrollment['eSaleSettle']->notEmpty()
		) {
			$items .= '<a href="'.self::urlSettle($eDateEnrollment).'" class="dropdown-item">'.s("Changer le règlement").'</a>';
		}

		if(self::hasPaymentLink($eDateEnrollment)) {

			$label = ($eDateEnrollment['paymentMailedAt'] === NULL) ? s("Envoyer le lien de paiement") : s("Renvoyer le lien de paiement");

			$items .= '<a data-ajax="/learning/dateEnrollment:doMailPayment" post-id="'.$eDateEnrollment['id'].'" class="dropdown-item" data-waiter>'.$label.'</a>';

			if($eDateEnrollment['token'] !== NULL) {
				$items .= $this->getCopyPayment($eDateEnrollment, $eDate['eCommunity'], 'dropdown-item', s("Copier le lien de paiement"), 'learning-payment-gear-'.$eDateEnrollment['id']);
			}

		}

		if(
			$eDateEnrollment->acceptUpdatePrice() and
			$eDateEnrollment->hasViveaQuestion() === FALSE
		) {
			$items .= '<a href="'.self::urlUpdatePrice($eDateEnrollment).'" class="dropdown-item">'.s("Modifier le prix").'</a>';
		}

		return $items;

	}

	/**
	 * Le niveau de départ du membre, depuis la fiche : la grille du formulaire d'inscription,
	 * préremplie de celui qu'il a déjà donné.
	 */
	public function updateLevel(DateEnrollment $eDateEnrollment): \Panel {

		$form = new \util\FormUi(['columns' => 1]);

		$h = $form->openAjax('/learning/dateEnrollment:doLevel');

			$h .= $form->hidden('id', $eDateEnrollment);
			$h .= new ObjectiveAnswerUi()->getBeforeFields($form, $eDateEnrollment['cObjective'], $eDateEnrollment['cObjectiveAnswer']);

			if($eDateEnrollment['cObjectiveAnswer']->notEmpty()) {
				$h .= '<p class="util-annotation">'.s("Indiqué le {value}", \util\DateUi::textual($eDateEnrollment['cObjectiveAnswer']->first()['createdAt'], \util\DateUi::DATE)).'</p>';
			}

			$h .= $form->group(content: $form->submit(s("Enregistrer mon niveau")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-date-enrollment-level',
			title: s("Votre niveau de départ"),
			subTitle: encode($eDateEnrollment['date']['course']['name']).' · '.DateUi::getDays($eDateEnrollment['date']),
			body: $h
		);

	}

	/**
	 * Le prix d'une place, sur une date sans VIVEA, où il n'a pas de suivi pour le porter.
	 */
	public function updatePrice(DateEnrollment $eDateEnrollment): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/dateEnrollment:doUpdatePrice');

			$h .= $form->hidden('id', $eDateEnrollment);
			$h .= $form->dynamicGroup($eDateEnrollment, 'price*');
			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-date-enrollment-price',
			title: s("Modifier le prix"),
			subTitle: $eDateEnrollment->getName(),
			body: $h
		);

	}

	/**
	 * L'équipe ajoute une personne à la date : les champs de la page publique sans compte, dans son
	 * ordre (`DatePublicUi::getIdentityFields()`), sans les engagements, que la personne prend depuis
	 * la page de son inscription, et le prix d'une date que la personne paie, que le statut VIVEA
	 * préremplit tant que l'équipe ne l'a pas écrit (`LearningDate.changeViveaPrice()`). Une date en
	 * pause ou pleine reçoit l'ajout, ses alertes en tête du panneau.
	 *
	 * L'e-mail de l'ajout suit le formulaire (`$mail`, rendu sur la personne d'exemple : rien n'est
	 * encore saisi). Une place due reçoit le lien de paiement à sa place, ce qu'une ligne dit sous le
	 * titre, et l'aide du prix ne le répète pas.
	 *
	 * Sur une date passée, rien ne part et la place n'a pas de prix
	 * (`DateEnrollmentLib::createByCommunity()`) : ni l'e-mail, ni son essai, ni le prix. Ses alertes
	 * non plus, la date tenue n'ayant plus de pause ni de places à remplir.
	 */
	public function createByCommunity(DateEnrollment $eDateEnrollment, array $mail): \Panel {

		$eDate = $eDateEnrollment['date'];
		$past = $eDate->isPast();
		$withSend = MailTemplateUi::hasPreview($mail);

		[$customize, $test] = DateUi::getSendButtons($eDate, DateEnrollment::CUSTOMIZE_ADDED, $mail);

		// Le palier du formulaire public (`DatePublicUi::getSteps()`), qui porte les mêmes champs.
		$form = new \util\FormUi([
			'columnBreak' => 'sm'
		]);

		$h = $form->openAjax('/learning/dateEnrollment:doCreateByCommunity');

			$h .= $form->hidden('date', $eDate);

			if(
				$past === FALSE and
				$eDate->getEnrollAlerts() !== []
			) {
				$h .= '<div class="util-block-warning">'.self::getEnrollAlerts($eDate).'</div>';
			}

			$identity = $form->dynamicGroups($eDateEnrollment, ['firstName*', 'lastName*', 'email*']);

			$structure = $form->dynamicGroup($eDateEnrollment, 'structureName', function(\PropertyDescriber $d) {
				$d->after = \util\FormUi::info(s("Laissez vide si la personne vient à titre personnel."));
			});

			if($eDateEnrollment['memberPick']) {
				$h .= $this->getMemberTabs($form, $eDate, $identity.$structure);
				$h .= self::getPersonalFields($form, $eDateEnrollment, notice: FALSE);
			} else {
				$h .= $identity;
				$h .= self::getPersonalFields($form, $eDateEnrollment, notice: FALSE);
				$h .= $structure;
			}

			$h .= self::getViveaFields($form, $eDateEnrollment, byCommunity: TRUE);

			$h .= self::getTraineeField($form, $eDateEnrollment);
			$h .= self::getPersonalDetailFields($form, $eDateEnrollment);

			$h .= new EnrollmentAnswerUi()->getFields($form, $eDateEnrollment['cEnrollmentQuestion']);

			if(
				$eDate['offer'] === Date::TRAINEE and
				$past === FALSE
			) {

				$h .= $form->dynamicGroup($eDateEnrollment, 'price*', function(\PropertyDescriber $d) use($eDateEnrollment, $withSend) {

					$d->after = \util\FormUi::info($withSend ? s("0 pour la gratuité.") : s("0 pour la gratuité. Au-dessus de 0, la personne reçoit par e-mail un lien pour payer ce prix."));
					$d->attributes['data-price-public'] = $eDateEnrollment['pricePublic'];
					$d->attributes['oninput'] = 'this.dataset.edited = 1';
					$d->attributes['onrender'] = 'LearningDate.changePrice(this)';

				});

			}

			$h .= $form->group(content: '<div class="flex-buttons">'.$form->submit(s("Ajouter")).(($withSend or $past) ? '' : $test).'</div>');

		$h .= $form->close();

		if($past === FALSE) {

			$note = ($eDate['offer'] === Date::TRAINEE)
				? '<p class="util-annotation">'.s("Si le prix saisi dépasse 0, c'est l'e-mail du lien de paiement qui part, à la place de celui-ci.").'</p>'
				: '';

			$h .= MailTemplateUi::getSend($customize, $test, $mail, $note);

		}

		return new \Panel(
			id: 'panel-learning-date-enrollment-create',
			title: s("Ajouter un inscrit"),
			subTitle: DateUi::getDays($eDate),
			body: $h
		);

	}

	/**
	 * L'identité de la personne ajoutée, en deux onglets, comme « Ajouter un encadrant »
	 * (`StaffUi::create()`) : un membre du réseau, cherché par son nom, ou une autre personne, saisie
	 * à la main. L'onglet du membre ne poste que son identifiant, dont le serveur tire l'identité
	 * (`DateEnrollmentLib::getMemberInput()`) ; l'onglet fermé ne poste rien (`tabs-exclusive`).
	 */
	protected function getMemberTabs(\util\FormUi $form, Date $eDate, string $identity): string {

		[
			'query' => $query,
			'results' => $results,
		] = $form->autocomplete('member', '/learning/dateEnrollment:queryMember', ['date' => $eDate['id']], NULL, [], FALSE, FALSE, [
			'id' => 'learning-date-enrollment-member',
			'placeholder' => s("Tapez le nom d'un membre"),
		]);

		$h = '<div class="tabs tabs-h tabs-exclusive">';
			$h .= '<div class="tabs-item tabs-form">';
				$h .= \main\DesignUi::getTabItem('member', s("Un membre du réseau"), TRUE);
				$h .= \main\DesignUi::getTabItem('other', s("Une autre personne"));
			$h .= '</div>';
			$h .= '<div class="tab-panel selected" data-tab="member">';
				$h .= '<fieldset>';
					$h .= $form->hidden('source', 'member');
					$h .= $form->group(s("Membre").\util\FormUi::asterisk(), $form->inputGroup($form->addon(\Asset::icon('person')).$query).$results, ['data-wrapper' => 'member']);
				$h .= '</fieldset>';
			$h .= '</div>';
			$h .= '<div class="tab-panel" data-tab="other">';
				$h .= '<fieldset disabled>';
					$h .= $form->hidden('source', 'other');
					$h .= $identity;
				$h .= '</fieldset>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Un membre dans la recherche de l'onglet « Un membre du réseau » : son nom et sa structure,
	 * jamais son adresse. Un membre dont le compte ou l'adresse a déjà une ligne ouverte sur la date se
	 * lit sans se choisir.
	 */
	public static function getMemberAutocomplete(DateEnrollment $eDateEnrollment): array {

		$item = '<div><b>'.$eDateEnrollment->getName().'</b>';
		$item .= '<div class="util-annotation">'.($eDateEnrollment['structureName'] === NULL ? s("À titre personnel") : encode($eDateEnrollment['structureName'])).'</div>';

		if($eDateEnrollment['enrolled']) {
			$item .= '<div class="util-annotation">'.s("Déjà inscrit").'</div>';
		}

		$item .= '</div>';

		return [
			'value' => $eDateEnrollment['member'],
			'itemHtml' => $item,
			'itemText' => $eDateEnrollment['firstName'].' '.$eDateEnrollment['lastName'],
		] + ($eDateEnrollment['enrolled'] ? ['type' => 'disabled'] : []);

	}

	/**
	 * L'export : nom, prénom, e-mail, ce que la personne a donné en s'inscrivant, structure et son
	 * mode de production, statut du stagiaire, statut VIVEA quand il se demande, date de demande et
	 * état, dans l'ordre des demandes, passé par `DateEnrollmentLib::fillExport()`. Une ligne sans
	 * compte y porte sa saisie, et sa ferme en texte libre. Les réponses aux questions ferment la
	 * ligne, une colonne par question.
	 * Dès l'ouverture du quiz, son résultat, ou les valeurs propres à l'export (`hasQuiz()`).
	 * Quand la liste pointe les présences (`hasAttendance()`), la présence et les heures d'une
	 * confirmée, en heures et virgule comme le champ qui les corrige ; vides ailleurs (lot L8e-3).
	 */
	public function getExport(Date $eDate, \Collection $cDateEnrollment): array {

		$attendance = $this->hasAttendance($eDate);

		$eDate->expects(['cEnrollmentQuestion', 'cObjective', 'withVivea', 'withSubscription']);

		$head = [
			s("Nom"),
			s("Prénom"),
			s("E-mail"),
			...self::getExportPersonalHeader(),
			s("Structure"),
			s("Agriculture biologique"),
			s("Statut"),
		];

		if($eDate['withVivea']) {
			$head[] = self::p('vivea')->label;
		}

		// L'abonnement constaté à l'inscription, pas ce qui est dû : une personne finançable par
		// VIVEA sans abonnement ne doit rien non plus.
		if($eDate['withSubscription']) {
			$head[] = s("Abonnement");
		}

		array_push($head, s("Date de demande"), s("État"));

		if($eDate->isQuizOpened()) {
			$head[] = s("Quiz");
		}

		if($attendance) {
			$head[] = s("Présence");
			$head[] = s("Heures");
		}

		array_push($head, ...EnrollmentAnswerUi::getExportHeader($eDate['cEnrollmentQuestion']));
		array_push($head, ...ObjectiveAnswerUi::getExportHeader($eDate['cObjective']));

		$lines = [$head];

		$states = self::p('status')->values;
		$trainees = self::p('trainee')->values;
		$progressUi = new ProgressUi();

		foreach($cDateEnrollment as $eDateEnrollment) {

			$line = [
				$eDateEnrollment->getLastName(),
				$eDateEnrollment->getFirstName() ?? '',
				$eDateEnrollment->getEmail() ?? '',
				...self::getExportPersonal($eDateEnrollment),
				$eDateEnrollment['structure']->empty() ? ($eDateEnrollment['structureName'] ?? '') : $eDateEnrollment['structure']['name'],
				self::getExportOrganic($eDateEnrollment['structure']),
				($eDateEnrollment['trainee'] === NULL) ? '' : $trainees[$eDateEnrollment['trainee']],
			];

			if($eDate['withVivea']) {
				$line[] = ($eDateEnrollment['vivea'] === NULL) ? '' : self::getViveaStatus($eDateEnrollment);
			}

			if($eDate['withSubscription']) {
				$line[] = ($eDateEnrollment['subscribedAt'] !== NULL) ? s("Oui") : s("Non");
			}

			array_push($line, \util\DateUi::numeric($eDateEnrollment['requestedAt'], \util\DateUi::DATE), $states[$eDateEnrollment['status']]);

			if($eDate->isQuizOpened()) {
				$line[] = self::hasQuiz($eDateEnrollment) ? $progressUi->getTrackExport($eDateEnrollment['quizTrack']) : '-';
			}

			if($attendance) {

				if($eDateEnrollment['status'] !== DateEnrollment::CONFIRMED) {
					array_push($line, '', '');
				} else if($eDateEnrollment->isAttended()) {
					array_push($line, s("Présente"), DateUi::getHoursPlaceholder($eDateEnrollment->getAttendedMinutes()));
				} else {
					array_push($line, s("Absente"), '');
				}

			}

			array_push($line, ...EnrollmentAnswerUi::getExportAnswers($eDate['cEnrollmentQuestion'], $eDateEnrollment['cEnrollmentAnswer']));
			array_push($line, ...ObjectiveAnswerUi::getExportAnswers($eDate['cObjective'], $eDateEnrollment['cObjectiveAnswerBefore']));

			$lines[] = $line;

		}

		return $lines;

	}

	/**
	 * Les colonnes de ce que la personne a donné en s'inscrivant, à une date comme à une formation en
	 * ligne (`ProgressUi::getExport()`), lues sur la ligne. Vides sur une inscription d'avant ces
	 * champs.
	 */
	public static function getExportPersonalHeader(): array {

		return [
			s("Téléphone"),
			self::p('birthDate')->label,
			self::p('sex')->label,
			self::p('deliveryStreet1')->label,
			self::p('deliveryStreet2')->label,
			self::p('deliveryPostcode')->label,
			self::p('deliveryCity')->label,
		];

	}

	public static function getExportPersonal(DateEnrollment|Enrollment $e): array {

		$birthDate = $e->getBirthDate();
		$sex = $e->getSex();

		return [
			$e->getPhone() ?? '',
			($birthDate === NULL) ? '' : \util\DateUi::numeric($birthDate, \util\DateUi::DATE),
			($sex === NULL) ? '' : self::p('sex')->values[$sex],
			$e['deliveryStreet1'] ?? '',
			$e['deliveryStreet2'] ?? '',
			$e['deliveryPostcode'] ?? '',
			$e['deliveryCity'] ?? '',
		];

	}

	/**
	 * Ce que la structure de la personne dit de l'agriculture biologique, vide sans structure ou si
	 * elle ne l'a pas dit.
	 */
	public static function getExportOrganic(\structure\Structure $eStructure): string {

		if(
			$eStructure->empty() or
			$eStructure['organic'] === NULL
		) {
			return '';
		}

		return \structure\StructureUi::getOrganic()[$eStructure['organic']];

	}

	public static function getExportVivea(?string $vivea): string {
		return ($vivea === NULL) ? '' : self::p('vivea')->values[$vivea];
	}

	/**
	 * Le statut VIVEA d'une place, en toutes lettres, pour la fiche et l'export. Une personne qui a répondu
	 * « Je ne sais pas » compte comme finançable jusqu'à ce que l'équipe pose son statut.
	 */
	public static function getViveaStatus(DateEnrollment $eDateEnrollment): string {

		if($eDateEnrollment['viveaUnsure']) {
			return s("Finançable, à vérifier");
		}

		return self::p('vivea')->values[$eDateEnrollment['vivea']];

	}

	/**
	 * Le panneau des réglages du réseau, ouvert par le menu de la roue à droite du titre de l'onglet
	 * « Formations » : le régime des inscriptions à une date, le sort d'une place qui s'y libère et
	 * l'adresse de contact dans les e-mails aux inscrits,
	 * le régime des inscriptions à une formation en ligne, les conditions que chaque personne accepte
	 * en s'inscrivant, puis, pour un réseau redevable de la TVA, le taux de ses places payées en ligne. La page publique se diffuse depuis sa propre page (`getIntegration()`).
	 */
	public function updateSettings(\structure\Structure $eStructure, \structure\Community $eCommunity): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/community:doUpdateEnrollment');

			$h .= $form->hidden('id', $eStructure);

			$values = [
				0 => \util\FormUi::radioOption(s("Acquise tout de suite"), s("La personne est inscrite dès l'envoi du formulaire, dans la limite des places.")),
				1 => \util\FormUi::radioOption(s("Demande à confirmer"), s("Le réseau doit confirmer une inscription gratuite ou financée depuis la liste des inscrits. Une place payée est confirmée dès le paiement reçu.")),
			];

			$h .= $form->group(
				s("Inscription à une date"),
				$form->radios('learningConfirm', $values, (int)$eCommunity['learningConfirm'], ['required' => TRUE]),
				['data-wrapper' => 'learningConfirm']
			);

			$values = [
				0 => \util\FormUi::radioOption(s("Avec ou sans compte"), s("La personne remplit le formulaire d'inscription, qu'elle ait un compte ou non.")),
				1 => \util\FormUi::radioOption(s("Avec un compte"), s("La personne se connecte ou crée son compte avant de remplir le formulaire, et son compte garde l'inscription.")),
			];

			$h .= $form->group(
				s("Compte pour s'inscrire"),
				$form->radios('learningAccount', $values, (int)$eCommunity['learningAccount'], ['required' => TRUE]),
				['data-wrapper' => 'learningAccount']
			);

			$h .= $form->dynamicGroup($eCommunity, 'learningAdvanceWaiting');

			$h .= $form->dynamicGroup($eCommunity, 'learningMailContact');

			$h .= $form->dynamicGroup($eCommunity, 'learningOnlineConfirm');

			$h .= $form->dynamicGroup($eCommunity, 'learningConditions');

			if($eStructure->hasVat()) {

				$h .= $form->dynamicGroup($eCommunity, 'learningVat', function(\PropertyDescriber $d) use($eStructure) {
					$d->values = array_filter(
						\product\ProductUi::getVat(\structure\Community::getLearningStructure($eStructure)),
						fn(int $vat): bool => \structure\Community::isLearningVat($eStructure, $vat),
						ARRAY_FILTER_USE_KEY
					);
				});

			}

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-enrollment-settings',
			title: s("Réglages des inscriptions"),
			subTitle: encode($eStructure['name']),
			body: $h
		);

	}

	public static function urlIntegration(\structure\Structure $eStructure): string {
		return '/groupe/'.$eStructure['id'].'/formations/integrer';
	}

	public function getIntegrationTitle(\structure\Structure $eStructure): string {

		return \main\DesignUi::getPageHeader(
			s("Intégrer sur votre site"),
			back: '/groupe/'.$eStructure['id'].'/formations',
			backLabel: s("Formations")
		);

	}

	/**
	 * La page « Intégrer sur votre site » d'un réseau : l'adresse de sa page publique et le code qui
	 * l'embarque, à copier, puis l'aperçu, qui exécute ce même code. Sans formation en ligne publiée
	 * ni formation publiée datée à venir, l'adresse et le code restent à copier pour préparer le
	 * site, et l'aperçu, qui n'aurait rien à afficher, laisse place à une phrase (`$withPublic`).
	 */
	public function getIntegration(\structure\Structure $eStructure, \structure\Community $eCommunity, bool $withPublic): string {

		\Asset::css('util', 'form.css');

		$h = \main\DesignUi::getTitle('h3', s("Page publique"));
		$h .= self::getCopyBox('learning-public-url', DatePublicUi::urlList($eCommunity), s("Adresse copiée"), code: FALSE);

		$h .= \main\DesignUi::getTitle('h3', s("Code à coller sur votre site"), class: 'mt-2');
		$h .= self::getCopyBox('learning-public-code', DatePublicUi::getEmbedScript($eStructure), s("Code copié"), code: TRUE);

		$h .= \main\DesignUi::getTitle('h3', s("Aperçu"), class: 'mt-2');

		if($withPublic) {
			$h .= '<div>'.DatePublicUi::getEmbedScript($eStructure).'</div>';
		} else {
			$h .= \main\DesignUi::getBlockEmpty(s("Aucune formation publiée n'a de date à venir"));
		}

		return $h;

	}

	/**
	 * Un texte à copier dans son champ, le bouton à côté : le balisage de
	 * `structure\CommunityStart::getLinkBox()`, protégée dans son package. Le panneau du lien d'un
	 * module la reprend (`ChapterUi::link()`).
	 */
	public static function getCopyBox(string $id, string $text, string $message, bool $code, ?string $label = NULL): string {

		$h = '<div class="input-group">';
			$h .= '<div class="form-control util-copy-value'.($code ? ' mono' : '').'" id="'.$id.'">'.encode($text).'</div>';
			$h .= \util\TextUi::copy('#'.$id, $message, $label ?? s("Copier"), 'btn btn-outline-primary');
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les faits d'une date dans les e-mails : le jour, l'horaire, le lieu, au nom de qui la
	 * personne s'est inscrite quand l'e-mail confirme une place, et le lien de la visio à qui vient
	 * d'obtenir la sienne : la fiche ne le montre qu'à une inscription confirmée. Tant que le réseau
	 * ne l'a pas envoyé à la personne (`DateEnrollment::isLinkMailed()`), la ligne dit qu'il suivra, même posé : c'est
	 * `DateLib::sendLink()` qui le fait sortir. La durée ne se dit que dans l'e-mail du lien, qui
	 * rappelle la séance.
	 *
	 * Le prix se dit dans les e-mails qui accompagnent une place, demandée, confirmée ou libérée
	 * (`$withPrice`) : le montant du statut que la personne a choisi (`DateEnrollment::getPriceChosen()`),
	 * sinon les montants saisis avec leur libellé, quand rien ne dit lequel vaut pour elle. Jamais les financeurs, qui s'y liraient comme un
	 * financement accordé. Sur une place réglée (`$withPricePaid`), le même fait dit ce qui a été payé,
	 * le prix de la ligne, que la vente a réglé à ce montant (`DateEnrollmentSaleLib::synchronize()`) et
	 * qui ne change plus ensuite : le montant du statut se relit sur la date, qui a pu changer depuis.
	 *
	 * La formation en ligne qui prolonge la formation se dit dans les e-mails qui donnent une place :
	 * réservée sur la page publique, confirmée, libérée ou prise par le réseau (`$withCourseOnline`),
	 * pas dans celui du lien de la visio (décidé le 2026-11-06).
	 */
	protected function getFacts(DateEnrollment $eDateEnrollment, bool $withStructure, bool $withLink, bool $withDuration = FALSE, bool $withPrice = FALSE, bool $withCourseOnline = FALSE, bool $withPricePaid = FALSE): array {

		$eDate = $eDateEnrollment['date'];

		$facts = [
			s("Date") => DateUi::getDays($eDate),
		];

		$sequences = DateUi::getDistinctSequences($eDate);

		if(count($sequences) === 1) {

			$facts[s("Horaire")] = DateUi::getHours($sequences[0]);

			$where = DateUi::getWhere($eDate);

			if($where !== NULL) {
				$facts[s("Lieu")] = $where;
			}

		} else {

			// Une séance par fait, le jour en libellé : l'horaire et le lieu se lisent ensemble. Un jour
			// qui porte plusieurs séances met l'horaire dans le libellé, qui est la clé du fait.
			$byDay = array_count_values(array_map(fn(DateSequence $eDateSequence) => $eDateSequence->getDay(), $sequences));

			foreach($sequences as $eDateSequence) {

				$day = DateUi::getDayName($eDateSequence->getDay()).' '.\util\DateUi::textual($eDateSequence->getDay(), \util\DateUi::DAY_MONTH);

				if($byDay[$eDateSequence->getDay()] > 1) {
					$facts[$day.', '.DateUi::getHours($eDateSequence)] = DateUi::getSequenceWhere($eDateSequence);
				} else {
					$where = DateUi::getCommitmentWhere($eDateSequence);
					$facts[$day] = DateUi::getHours($eDateSequence).(($where === NULL) ? '' : ', '.$where);
				}

			}

		}

		if($withDuration) {
			$facts[s("Durée")] = CourseUi::getDuration($eDate->getMinutes());
		}

		if(
			$withLink and
			$eDate->hasMode(DateSequence::REMOTE) and
			$eDateEnrollment->isLinkMailed()
		) {

			// Sans lien à donner, comme une date qui n'a pas le lien personnel de la ligne, le fait se tait.
			if($eDateEnrollment->getVisioLink() !== NULL) {
				$facts[s("Lien de la visio")] = \main\MailSoftwareUi::linkTag($eDateEnrollment->getVisioLink()).encode($eDateEnrollment->getVisioLink()).'</a>';
			}

		} else if(
			$withLink and
			$eDateEnrollment->isLinkAwaited()
		) {
			$facts[s("Lien de la visio")] = ($eDateEnrollment['vivea'] === DateEnrollment::FARMER)
				? s("Il vous sera envoyé par e-mail une fois votre inscription validée dans VIVEA.")
				: s("Il vous sera envoyé par e-mail avant la séance.");
		}

		if($withPricePaid) {

			$facts[s("Montant réglé")] = \util\TextUi::money($eDateEnrollment['price']);

		} else if($withPrice) {

			$priceChosen = $eDateEnrollment->getPriceChosen();

			if($priceChosen !== NULL) {
				$price = CourseUi::getChosenAmount($eDate, $priceChosen);
			} else {
				$price = CourseUi::getPriceAmounts($eDate);
			}

			if($price !== '') {
				$facts[s("Prix")] = $price;
			}

		}

		if($withCourseOnline) {

			$eCourseOnline = $eDate['course']->getCourseOnline();

			if($eCourseOnline->notEmpty()) {
				$facts[CourseUi::p('courseOnline')->label] = \main\MailSoftwareUi::linkTag(\Lime::getUrl().CourseUi::url($eCourseOnline)).encode($eCourseOnline['name']).'</a>';
			}

		}

		if($withStructure) {
			$facts[s("Au nom de")] = self::getStructure($eDateEnrollment);
		}

		return $facts;

	}

	protected static function getCourseUrl(DateEnrollment $eDateEnrollment): string {
		return \Lime::getUrl().CourseUi::url($eDateEnrollment['date']['course']);
	}

	/**
	 * Le bouton d'un e-mail : la fiche de la formation pour un membre, la page de l'inscription par
	 * son jeton pour une ligne de la page publique, qui peut ne pas lire la fiche.
	 * `DateEnrollmentLib::getMails()` pose le groupe du réseau (`eCommunity`) sur une ligne publique.
	 *
	 * @return array{0: string, 1: string}
	 */
	protected static function getButton(DateEnrollment $eDateEnrollment): array {

		if($eDateEnrollment->isPublic()) {
			return [
				s("Voir mon inscription"),
				DatePublicUi::urlEnrollment($eDateEnrollment['eCommunity'], $eDateEnrollment['token']),
			];
		}

		return [
			s("Voir la formation"),
			self::getCourseUrl($eDateEnrollment),
		];

	}

	/**
	 * Le bouton de l'accusé et du rappel d'une ligne publique qui n'a pas donné son niveau de départ
	 * (`levelMissing`, posé par `DateEnrollmentLib::getMails()`) : il mène à la même page de
	 * l'inscription, où la grille l'attend.
	 */
	protected static function getLevelButton(): string {
		return s("Indiquer mon niveau de départ");
	}

	/**
	 * Le bouton d'un e-mail (`getButton()`) et sa note, qui dit où annuler.
	 *
	 * @return array{0: string, 1: string, 2: string}
	 */
	protected static function getCancelButton(DateEnrollment $eDateEnrollment, string $noteCourse, string $notePublic): array {
		return [...self::getButton($eDateEnrollment), $eDateEnrollment->isPublic() ? $notePublic : $noteCourse];
	}

	/**
	 * Les autres dates de la formation : sur sa fiche pour qui la lit encore après l'annulation, sur
	 * la page publique du réseau pour une ligne qui en vient ou un compte que l'annulation prive de la
	 * fiche (`readsCourse`, posé par `DateEnrollmentLib::fillCanceled()` avec `eCommunity`) : la
	 * fiche le refuserait.
	 *
	 * @return array{0: string, 1: string}
	 */
	protected static function getOtherDates(DateEnrollment $eDateEnrollment): array {

		$eDateEnrollment->expects(['readsCourse']);

		if(
			$eDateEnrollment->isPublic() or
			$eDateEnrollment['readsCourse'] === FALSE
		) {

			$eDateEnrollment->expects(['eCommunity']);

			return [
				s("Les autres dates restent ouvertes sur la page des formations de {value}.", encode($eDateEnrollment['date']['course']['community']['name'])),
				DatePublicUi::urlList($eDateEnrollment['eCommunity'])
			];

		}

		return [
			s("Les autres dates de la formation restent ouvertes sur sa fiche."),
			self::getCourseUrl($eDateEnrollment)
		];

	}

	/**
	 * L'accusé de réception d'une inscription faite sur la page publique, selon l'état qu'elle a
	 * pris : demande à confirmer, place réservée ou liste d'attente, et celui d'une demande ou d'une
	 * attente d'un membre, dont le bouton mène à la fiche. La liste d'attente d'un réseau qui donne
	 * les places libérées automatiquement (`learningAdvanceWaiting`) avance seule
	 * (`DateEnrollmentLib::cancel()`) jusqu'au dernier jour des inscriptions, l'e-mail le dit. Celui de
	 * la page publique porte toujours le lien de la page de l'inscription, seul moyen d'y revenir
	 * sans compte. Tous finissent par le contact (`getContact()`), l'adresse d'envoi ne recevant pas
	 * de réponse, et pour une adresse sans compte (`accountExists`) l'invitation à en
	 * créer un, comme l'écran qui suit l'envoi (planche E1, « Créer mon compte »), seulement si la
	 * formation a des leçons (`course.lessons`) : elle les promet.
	 *
	 * Sans le pied du gabarit pour une ligne sans compte (`hasFooter()`).
	 *
	 * L'accusé d'une place réglée en s'inscrivant dit le montant réglé, et aucune note sous le bouton :
	 * la page ne retire plus une place payée (`DateEnrollment::acceptCancelMine()`).
	 */
	public function getReceivedMail(DateEnrollment $eDateEnrollment, \structure\Structure $eStructureCommunity, Supervisor $eSupervisorContact): array {

		$eDateEnrollment->expects(['accountExists', 'levelMissing', 'date' => ['course' => ['lessons']]]);

		$eCourse = $eDateEnrollment['date']['course'];
		$withWaitingList = $eDateEnrollment['date']->hasWaitingList();

		$values = [
			'community' => encode($eCourse['community']['name']),
			'course' => encode($eCourse['name']),
			'day' => self::getDayOf($eDateEnrollment),
		];

		[$title, $heroTitle, $heroText] = match($eDateEnrollment['status']) {
			DateEnrollment::REQUESTED => [
				s("Demande d'inscription reçue pour la date {value}", self::getDayOf($eDateEnrollment)),
				s("Demande reçue"),
				s("Votre demande d'inscription à la formation « {course} » a bien été reçue. Un e-mail vous dira quand elle sera confirmée.", $values)
			],
			DateEnrollment::CONFIRMED => [
				s("Votre place est réservée {value}", self::getDayOn($eDateEnrollment)),
				s("Place réservée"),
				s("Votre inscription à la formation « {course} » de {community} est confirmée.", $values).self::getPaymentOffline($eDateEnrollment, $values['community'])
			],
			DateEnrollment::WAITING => [
				s("Vous êtes sur la liste d'attente {value}", self::getDayOf($eDateEnrollment)),
				s("Liste d'attente"),
				self::getWaitingMailReason($eDateEnrollment, $values).' '.(self::hasWaitingAdvance($eDateEnrollment['eCommunity'], $eDateEnrollment['date'])
					? self::getWaitingAdvance($eDateEnrollment['date'])
					: s("Si une place se libère, {community} peut vous la donner, et un e-mail vous le dira.", $values))
			],
		};

		// Un membre ne reçoit cet e-mail que pour une demande ou une attente.
		[$buttonLabel, $buttonUrl, $note] = $eDateEnrollment->isPublic()
			? [
				$eDateEnrollment['levelMissing'] ? self::getLevelButton() : match($eDateEnrollment['status']) {
					DateEnrollment::REQUESTED => s("Voir ma demande"),
					DateEnrollment::CONFIRMED, DateEnrollment::WAITING => s("Voir mon inscription"),
				},
				DatePublicUi::urlEnrollment($eDateEnrollment['eCommunity'], $eDateEnrollment['token']),
				match($eDateEnrollment['status']) {
					DateEnrollment::REQUESTED => ($withWaitingList ? s("Un empêchement ? Annulez votre demande depuis cette page, la place pourra revenir à une personne en attente.") : s("Un empêchement ? Annulez votre demande depuis cette page.")),
					DateEnrollment::CONFIRMED => ($withWaitingList ? s("Un empêchement ? Annulez votre inscription depuis cette page, la place pourra revenir à une personne en attente.") : s("Un empêchement ? Annulez votre inscription depuis cette page.")),
					DateEnrollment::WAITING => s("Vous ne souhaitez plus attendre ? Quittez la liste d'attente depuis cette page."),
				}
			]
			: [
				s("Voir la formation"),
				self::getCourseUrl($eDateEnrollment),
				match($eDateEnrollment['status']) {
					DateEnrollment::REQUESTED => ($withWaitingList ? s("Un empêchement ? Annulez votre demande depuis la fiche de la formation, la place pourra revenir à une personne en attente.") : s("Un empêchement ? Annulez votre demande depuis la fiche de la formation.")),
					DateEnrollment::WAITING => s("Vous ne souhaitez plus attendre ? Quittez la liste d'attente depuis la fiche de la formation."),
				}
			];

		[$asideTitle, $asideText] = ($eDateEnrollment['accountExists'] === FALSE and $eCourse['lessons'] > 0)
			? [
				s("Les leçons se suivent avec un compte"),
				s("Créez votre compte avec l'adresse {value}. Il reprendra cette inscription, et les leçons de la formation s'ouvriront dès que votre place sera confirmée.", encode($eDateEnrollment->getEmail())).' '.\main\MailSoftwareUi::linkTag(\Lime::getUrl().'/inscription').s("Créer mon compte").'</a>'
			]
			: [NULL, NULL];

		return \main\MailSoftwareUi::format(
			$title,
			heroTitle: $heroTitle,
			heroText: $heroText,
			facts: $this->getFacts($eDateEnrollment, withStructure: TRUE, withLink: $eDateEnrollment['status'] === DateEnrollment::CONFIRMED, withPrice: TRUE, withCourseOnline: $eDateEnrollment['status'] === DateEnrollment::CONFIRMED, withPricePaid: $eDateEnrollment->isPaid()),
			buttonLabel: $buttonLabel,
			buttonUrl: $buttonUrl,
			buttonNote: $eDateEnrollment->isPaid() ? NULL : $note,
			contentAfter: self::getContactParagraph($eStructureCommunity, $eSupervisorContact),
			asideTitle: $asideTitle,
			asideText: $asideText,
			footer: self::hasFooter($eDateEnrollment)
		);

	}

	/**
	 * Le rappel, parti la veille ou l'avant-veille à chaque personne confirmée (`DateEnrollmentLib::remind()`).
	 * Il redit ce que la confirmation disait, avec le moyen d'annuler : un membre annule depuis la
	 * fiche, une ligne de la page publique depuis la page de son inscription, avec le contact
	 * (`getContact()`). Une place payée n'a pas ce moyen : la page ne retire plus une place payée
	 * (`DateEnrollment::acceptCancelMine()`), et le bouton reste sans note. Une ligne sans compte, et
	 * sans compte à son adresse, reçoit en plus l'invitation à en créer un quand la formation a des
	 * leçons : elles ne s'ouvrent qu'avec lui (`accountExists` et `course.lessons`, posés par
	 * `DateEnrollmentLib::getMails()`).
	 */
	public function getRemindMail(DateEnrollment $eDateEnrollment, \structure\Structure $eStructureCommunity, Supervisor $eSupervisorContact): array {

		$eDateEnrollment->expects(['accountExists', 'levelMissing', 'date' => ['course' => ['lessons']]]);

		$eCourse = $eDateEnrollment['date']['course'];
		$withWaitingList = $eDateEnrollment['date']->hasWaitingList();

		[$buttonLabel, $buttonUrl, $buttonNote] = self::getCancelButton(
			$eDateEnrollment,
			($withWaitingList ? s("Un empêchement ? Annulez votre inscription depuis la fiche de la formation, la place pourra revenir à une personne en attente.") : s("Un empêchement ? Annulez votre inscription depuis la fiche de la formation.")),
			($withWaitingList ? s("Un empêchement ? Annulez votre inscription depuis cette page, la place pourra revenir à une personne en attente.") : s("Un empêchement ? Annulez votre inscription depuis cette page."))
		);

		if($eDateEnrollment['levelMissing']) {
			$buttonLabel = self::getLevelButton();
		}

		[$asideTitle, $asideText] = ($eDateEnrollment['accountExists'] === FALSE and $eCourse['lessons'] > 0)
			? [
				s("Les leçons se suivent avec un compte"),
				s("Créez votre compte avec l'adresse {value}. Il reprendra votre inscription, et les leçons de la formation s'ouvriront avec lui.", encode($eDateEnrollment->getEmail())).' '.\main\MailSoftwareUi::linkTag(\Lime::getUrl().'/inscription').s("Créer mon compte").'</a>'
			]
			: [NULL, NULL];

		return \main\MailSoftwareUi::format(
			s("Votre formation {value}", self::getDayOf($eDateEnrollment)),
			heroTitle: s("Votre formation approche"),
			heroText: s("Votre place est confirmée pour la formation « {course} » de {community}.", ['community' => encode($eCourse['community']['name']), 'course' => encode($eCourse['name'])]),
			facts: $this->getFacts($eDateEnrollment, withStructure: TRUE, withLink: TRUE),
			buttonLabel: $buttonLabel,
			buttonUrl: $buttonUrl,
			buttonNote: $eDateEnrollment->isPaid() ? NULL : $buttonNote,
			contentAfter: $eDateEnrollment->isPublic() ? self::getContactParagraph($eStructureCommunity, $eSupervisorContact) : NULL,
			asideTitle: $asideTitle,
			asideText: $asideText,
			footer: self::hasFooter($eDateEnrollment)
		);

	}

	/**
	 * À chaque personne confirmée, quand le réseau ouvre le quiz de la date (`DateLib::openQuiz()`).
	 * Le quiz se passe avec un compte, d'où trois variantes : une ligne portée par un compte va au
	 * quiz ; une ligne sans compte dont l'adresse en a un y va aussi, la connexion rattachant la
	 * ligne au compte (L10c) ; une ligne sans compte à son adresse est invitée à en créer un.
	 *
	 * « du {day} » (`getDayOf()`) et non « que vous avez suivie le {day} » : le quiz s'ouvre dès le
	 * premier jour, avant que la formation ait été suivie.
	 */
	public function getQuizOpenedMail(DateEnrollment $eDateEnrollment, \structure\Structure $eStructureCommunity, Supervisor $eSupervisorContact, ?string $subject = NULL, ?string $template = NULL): array {

		$eDateEnrollment->expects(['accountExists', 'date' => ['eLessonQuiz' => ['questions', 'needed']]]);

		$eDate = $eDateEnrollment['date'];
		$eCourse = $eDate['course'];
		$eLessonQuiz = $eDate['eLessonQuiz'];

		$heroText = s("{community} ouvre le quiz de la formation « {course} » {day}.", ['community' => encode($eCourse['community']['name']), 'course' => encode($eCourse['name']), 'day' => self::getDayOf($eDateEnrollment)]);

		$facts = [
			s("Quiz") => p("{value} question", "{value} questions", $eLessonQuiz['questions']),
			s("Pour valider") => p("{value} bonne réponse", "{value} bonnes réponses", $eLessonQuiz['needed']),
		];

		$quizUrl = \Lime::getUrl().QuizUi::url($eLessonQuiz);

		[$title, $content] = self::applyTemplate(DateEnrollment::CUSTOMIZE_QUIZ_OPENED, $eDateEnrollment, $subject, $template, s("Le quiz de la formation « {value} » est ouvert", $eCourse['name']), '');

		if($eDateEnrollment['user']->notEmpty()) {

			return \main\MailSoftwareUi::format(
				$title,
				$content,
				heroTitle: s("Le quiz est ouvert"),
				heroText: $heroText,
				facts: $facts,
				buttonLabel: s("Passer le quiz"),
				buttonUrl: $quizUrl
			);

		}

		$email = encode($eDateEnrollment->getEmail());

		if($eDateEnrollment['accountExists']) {

			return \main\MailSoftwareUi::format(
				$title,
				$content,
				heroTitle: s("Le quiz est ouvert"),
				heroText: $heroText,
				facts: $facts,
				buttonLabel: s("Passer le quiz"),
				buttonUrl: $quizUrl,
				buttonNote: s("Connectez-vous avec l'adresse {value}, votre inscription sera reprise dans votre compte.", $email),
				contentAfter: self::getContactParagraph($eStructureCommunity, $eSupervisorContact),
				footer: FALSE
			);

		}

		return \main\MailSoftwareUi::format(
			$title,
			$content,
			heroTitle: s("Le quiz est ouvert"),
			heroText: $heroText.' '.s("Le quiz se passe avec un compte Ouvretaferme."),
			facts: $facts,
			buttonLabel: s("Créer mon compte"),
			buttonUrl: \Lime::getUrl().'/inscription',
			buttonNote: s("Avec l'adresse {value}, le compte reprend votre inscription et vous mène au quiz.", $email),
			contentAfter: self::getContactParagraph($eStructureCommunity, $eSupervisorContact),
			footer: FALSE
		);

	}

	/**
	 * Le lendemain de la date, à la personne confirmée d'une formation au catalogue public (lot L15c,
	 * `DateEnrollmentLib::invite()`) : le bouton mène au formulaire de l'avis, par le jeton pour une
	 * ligne de la page publique, sur la fiche sinon. Le nom sous lequel l'avis paraîtra est dit avant
	 * qu'il soit écrit.
	 */
	public function getReviewInvitedMail(DateEnrollment $eDateEnrollment): array {

		$eCourse = $eDateEnrollment['date']['course'];

		$author = new Review([
			'user' => $eDateEnrollment['user'],
			'dateEnrollment' => $eDateEnrollment
		])->getAuthorName();

		$firstName = $eDateEnrollment->getFirstName();

		$buttonUrl = $eDateEnrollment->isPublic()
			? ReviewUi::urlPublic($eDateEnrollment['eCommunity'], $eDateEnrollment['token'])
			: \Lime::getUrl().ReviewUi::urlCourse($eCourse);

		return \main\MailSoftwareUi::format(
			s("Votre avis sur la formation {value}", $eCourse['name']),
			heroTitle: s("Votre avis sur la formation"),
			heroText: s("{hello}, vous avez suivi la formation « {course} » {day} avec {community}. Vous pouvez la noter sur cinq étoiles et écrire un avis. Il paraît sur sa fiche sous « {author} », avec sa date.", [
				'hello' => ($firstName === NULL) ? s("Bonjour") : s("Bonjour {value}", encode($firstName)),
				'course' => encode($eCourse['name']),
				'day' => self::getDayOn($eDateEnrollment),
				'community' => encode($eCourse['community']['name']),
				'author' => encode($author)
			]),
			buttonLabel: s("Donner mon avis"),
			buttonUrl: $buttonUrl,
			footer: self::hasFooter($eDateEnrollment)
		);

	}

	/**
	 * À chaque personne confirmée, quand le réseau envoie le questionnaire de satisfaction de la date
	 * (`DateLib::sendSurvey()`). Le bouton mène au questionnaire par le jeton de la ligne, que la
	 * personne ait un compte ou non : les réponses ne se rattachent à aucun compte. L'e-mail ne porte
	 * pas de contact : il demande un avis, il n'ouvre pas d'échange.
	 */
	public function getSurveyMail(DateEnrollment $eDateEnrollment, ?string $subject = NULL, ?string $template = NULL): array {

		$eDateEnrollment->expects(['eCommunity', 'token', 'date' => ['surveyMailedAt', 'surveyQuestions']]);

		$eDate = $eDateEnrollment['date'];
		$eCourse = $eDate['course'];

		$firstName = $eDateEnrollment->getFirstName();

		[$title, $content] = self::applyTemplate(DateEnrollment::CUSTOMIZE_SURVEY, $eDateEnrollment, $subject, $template, s("Questionnaire de satisfaction de la formation {value}", $eCourse['name']), '');

		return \main\MailSoftwareUi::format(
			$title,
			$content,
			heroTitle: s("Questionnaire de satisfaction"),
			heroText: s("{hello}, merci d'avoir participé à la formation « {course} » {day}.<br/>Pourriez-vous prendre quelques minutes pour répondre à un questionnaire anonyme de {questions}&nbsp;? Il restera ouvert <b>jusqu'au {closedAt}</b>.<br/>Merci,", [
				'hello' => ($firstName === NULL) ? s("Bonjour") : s("Bonjour {value}", encode($firstName)),
				'course' => encode($eCourse['name']),
				'day' => self::getDayOn($eDateEnrollment),
				'questions' => p("{value} question", "{value} questions", $eDate['surveyQuestions']),
				'closedAt' => \util\DateUi::textual($eDate->getSurveyClosedAt(), \util\DateUi::DATE)
			]),
			buttonLabel: s("Répondre au questionnaire"),
			buttonUrl: DatePublicUi::urlSurvey($eDateEnrollment['eCommunity'], $eDateEnrollment['token']),
			footer: self::hasFooter($eDateEnrollment)
		);

	}

	/**
	 * L'attestation de présence d'une formation sans leçon (lot L8f) : un lien et jamais une pièce
	 * jointe, vers la page de l'inscription par son jeton pour une ligne de la page publique, vers la
	 * fiche sinon, où l'attestation se télécharge. Les heures sont celles du pointage, rapportées à la
	 * durée de la date quand la présence est partielle.
	 */
	public function getAttestationMail(DateEnrollment $eDateEnrollment, ?string $subject = NULL, ?string $template = NULL): array {

		$eCourse = $eDateEnrollment['date']['course'];
		$firstName = $eDateEnrollment->getFirstName();

		$attended = $eDateEnrollment->getAttendedMinutes();
		$minutes = $eDateEnrollment['date']->getMinutes();

		$facts = $this->getFacts($eDateEnrollment, withStructure: FALSE, withLink: FALSE);
		$facts[s("Présence")] = ($attended < $minutes)
			? s("{attended} sur {minutes}", ['attended' => CourseUi::getDuration($attended), 'minutes' => CourseUi::getDuration($minutes)])
			: CourseUi::getDuration($attended);

		$buttonUrl = $eDateEnrollment->isPublic()
			? DatePublicUi::urlEnrollment($eDateEnrollment['eCommunity'], $eDateEnrollment['token'])
			: self::getCourseUrl($eDateEnrollment);

		[$title, $content] = self::applyTemplate(DateEnrollment::CUSTOMIZE_ATTESTATION, $eDateEnrollment, $subject, $template, s("Votre attestation de présence à la formation {value}", $eCourse['name']), '');

		return \main\MailSoftwareUi::format(
			$title,
			$content,
			heroTitle: s("Attestation de présence"),
			heroText: s("{hello}, {community} a constaté votre présence à la formation « {course} » {day}. Votre attestation est prête, au format PDF.", [
				'hello' => ($firstName === NULL) ? s("Bonjour") : s("Bonjour {value}", encode($firstName)),
				'community' => encode($eCourse['community']['name']),
				'course' => encode($eCourse['name']),
				'day' => self::getDayOn($eDateEnrollment),
			]),
			facts: $facts,
			buttonLabel: s("Télécharger mon attestation"),
			buttonUrl: $buttonUrl,
			buttonNote: s("L'attestation se télécharge depuis cette page autant de fois que nécessaire."),
			footer: self::hasFooter($eDateEnrollment)
		);

	}

	/**
	 * Le mail de clôture d'une date que VIVEA finance (lot G194) : le certificat de réalisation de la
	 * personne en pièce jointe (`withCertificate`), et le replay derrière le bouton quand la date en a
	 * un. Le haut et les faits sont ceux de l'attestation de présence. Une personne sans page reçoit le
	 * même e-mail sans la pièce, et son titre ne promet pas de certificat : le titre que le réseau écrit
	 * ne vaut que pour l'e-mail avec certificat, son texte pour les deux. Sans replay, l'e-mail ne part
	 * qu'avec un certificat (`DateCertificateLib::send()`), et il ne parle pas de replay.
	 */
	public function getClosingMail(DateEnrollment $eDateEnrollment, ?string $subject = NULL, ?string $template = NULL): array {

		$eDateEnrollment->expects(['withCertificate', 'date' => ['replayUrl']]);

		$eCourse = $eDateEnrollment['date']['course'];
		$firstName = $eDateEnrollment->getFirstName();
		$withCertificate = $eDateEnrollment['withCertificate'];
		$replayUrl = $eDateEnrollment['date']['replayUrl'];

		$attended = $eDateEnrollment->getAttendedMinutes();
		$minutes = $eDateEnrollment['date']->getMinutes();

		$facts = $this->getFacts($eDateEnrollment, withStructure: FALSE, withLink: FALSE);
		$facts[s("Présence")] = ($attended < $minutes)
			? s("{attended} sur {minutes}", ['attended' => CourseUi::getDuration($attended), 'minutes' => CourseUi::getDuration($minutes)])
			: CourseUi::getDuration($attended);

		$values = [
			'hello' => ($firstName === NULL) ? s("Bonjour") : s("Bonjour {value}", encode($firstName)),
			'course' => encode($eCourse['name']),
			'day' => self::getDayOf($eDateEnrollment),
		];

		if($replayUrl === NULL) {
			$titleCode = s("Votre certificat de réalisation de la formation {value}", $eCourse['name']);
			$heroTitle = s("Votre certificat de réalisation");
			$heroText = s("{hello}, merci d'avoir participé à la formation « {course} » {day}. Cet e-mail porte votre certificat de réalisation VIVEA en pièce jointe.", $values);
		} else if($withCertificate) {
			$titleCode = s("Votre certificat et le replay de la formation {value}", $eCourse['name']);
			$heroTitle = s("Votre certificat et le replay");
			$heroText = s("{hello}, merci d'avoir participé à la formation « {course} » {day}. Cet e-mail porte votre certificat de réalisation VIVEA en pièce jointe, et le bouton ci-dessous ouvre le replay de la séance.", $values);
		} else {
			$titleCode = s("Le replay de la formation {value}", $eCourse['name']);
			$heroTitle = s("Le replay de la formation");
			$heroText = s("{hello}, merci d'avoir participé à la formation « {course} » {day}. Le bouton ci-dessous ouvre le replay de la séance.", $values);
		}

		[$title, $content] = self::applyTemplate(DateEnrollment::CUSTOMIZE_CLOSING, $eDateEnrollment, $withCertificate ? $subject : NULL, $template, $titleCode, '');

		return \main\MailSoftwareUi::format(
			$title,
			$content,
			heroTitle: $heroTitle,
			heroText: $heroText,
			facts: $facts,
			buttonLabel: ($replayUrl === NULL) ? NULL : s("Voir le replay"),
			buttonUrl: $replayUrl,
			attachment: $withCertificate ? s("Certificat de réalisation VIVEA au format PDF") : NULL,
			footer: self::hasFooter($eDateEnrollment)
		);

	}

	/**
	 * La phrase qui dit à la personne à qui écrire pour en savoir plus, l'adresse d'envoi ne recevant
	 * pas de réponse (`getContactValues()`), ou NULL pour un réseau qui ne la veut pas dans ses
	 * e-mails (`Community::learningMailContact`).
	 */
	public static function getContact(\structure\Structure $eStructureCommunity, Supervisor $eSupervisorContact): ?string {

		if($eStructureCommunity->community()['learningMailContact'] === FALSE) {
			return NULL;
		}

		[$name, $email] = self::getContactValues($eStructureCommunity, $eSupervisorContact);

		return s("Pour en savoir plus, écrivez à {name} à l'adresse <link>{email}</link>.", ['name' => encode($name), 'email' => encode($email), 'link' => \main\MailSoftwareUi::linkTag('mailto:'.$email)]);

	}

	/**
	 * La phrase de contact en paragraphe, sous le bouton d'un e-mail (`getContact()`).
	 */
	protected static function getContactParagraph(\structure\Structure $eStructureCommunity, Supervisor $eSupervisorContact): ?string {

		$contact = self::getContact($eStructureCommunity, $eSupervisorContact);

		return ($contact === NULL) ? NULL : '<p>'.$contact.'</p>';

	}

	/**
	 * Le nom et l'adresse de qui répond à la personne : l'encadrant contact de la formation, ou à
	 * défaut le réseau à son adresse légale. La même règle que la ligne Contact de l'éditeur
	 * (`StaffUi::getContact()`), que la phrase de contact des e-mails (`getContact()`) et le refus d'une
	 * inscription annulée qui a reçu un règlement (`AlertUi`, `DateEnrollment::email.canceledPaid`)
	 * écrivent chacun à sa façon.
	 *
	 * @return array{0: string, 1: string}
	 */
	public static function getContactValues(\structure\Structure $eStructureCommunity, Supervisor $eSupervisorContact): array {

		return $eSupervisorContact->empty()
			? [$eStructureCommunity['name'], $eStructureCommunity['legalEmail']]
			: [$eSupervisorContact['name'], $eSupervisorContact['email']];

	}

	/**
	 * Le pied du gabarit renvoie à la documentation et à la foire aux questions de Ouvretaferme, qui
	 * s'adressent à ses utilisateurs (`SoftwareAiUi`) : une personne inscrite sans compte n'en a pas
	 * l'usage. Une ligne de la page publique rattachée depuis à un compte le retrouve.
	 */
	protected static function hasFooter(DateEnrollment $eDateEnrollment): bool {
		return $eDateEnrollment['user']->notEmpty();
	}

	protected static function getDay(DateEnrollment $eDateEnrollment): string {
		return mb_strtolower(DateUi::getDays($eDateEnrollment['date']));
	}

	/**
	 * « du mardi 29 septembre 2026 », ou « du samedi 26 au lundi 28 septembre 2026 » : sur plusieurs
	 * jours, `DateUi::getDays()` porte déjà son « du », qu'une phrase en « du {day} » doublerait. Les
	 * phrases qui disent le jour s'écrivent donc sans leur préposition, qui vient d'ici ou de
	 * `getDayOn()`.
	 */
	protected static function getDayOf(DateEnrollment $eDateEnrollment): string {

		if($eDateEnrollment['date']->countDays() === 1) {
			return s("du {value}", self::getDay($eDateEnrollment));
		}

		return self::getDay($eDateEnrollment);

	}

	/**
	 * « le mardi 29 septembre 2026 », ou « du samedi 26 au lundi 28 septembre 2026 » : la forme en
	 * « le » de `getDayOf()`, pour une phrase qui situe dans le temps.
	 */
	public static function getDayOn(DateEnrollment $eDateEnrollment): string {

		if($eDateEnrollment['date']->countDays() === 1) {
			return s("le {value}", self::getDay($eDateEnrollment));
		}

		return self::getDay($eDateEnrollment);

	}

	/**
	 * À la confirmation par le réseau, et à l'inscription immédiate : la personne annule depuis la
	 * fiche, qui rend sa place à qui attend.
	 */
	public function getConfirmedMail(DateEnrollment $eDateEnrollment, ?string $template = NULL): array {

		$eCourse = $eDateEnrollment['date']['course'];
		$withWaitingList = $eDateEnrollment['date']->hasWaitingList();

		[$buttonLabel, $buttonUrl, $buttonNote] = self::getCancelButton(
			$eDateEnrollment,
			($withWaitingList ? s("Un empêchement ? Annulez votre inscription depuis la fiche de la formation, la place pourra revenir à une personne en attente.") : s("Un empêchement ? Annulez votre inscription depuis la fiche de la formation.")),
			($withWaitingList ? s("Un empêchement ? Annulez votre inscription depuis cette page, la place pourra revenir à une personne en attente.") : s("Un empêchement ? Annulez votre inscription depuis cette page."))
		);

		return \main\MailSoftwareUi::format(
			s("Votre inscription {value} est confirmée", self::getDayOf($eDateEnrollment)),
			heroTitle: s("Inscription confirmée"),
			heroText: s("{community} confirme votre inscription à la formation « {course} ».", ['community' => encode($eCourse['community']['name']), 'course' => encode($eCourse['name'])]).self::getPaymentOffline($eDateEnrollment, encode($eCourse['community']['name'])),
			facts: $this->getFacts($eDateEnrollment, withStructure: TRUE, withLink: TRUE, withPrice: TRUE, withCourseOnline: TRUE),
			buttonLabel: $buttonLabel,
			buttonUrl: $buttonUrl,
			buttonNote: $buttonNote,
			contentAfter: self::joinLinkedParagraphs(self::getLinkedParagraphs($eDateEnrollment, $template)),
			footer: self::hasFooter($eDateEnrollment)
		);

	}

	/**
	 * Une place due dont le lien est retenu (`$paymentHeld`, `DateEnrollmentLib::isPaymentHeld()`)
	 * reçoit la confirmation sans demande de règlement, ni texte ni bouton : son règlement se reprend
	 * avec le réseau. Le prix reste dans les faits, comme pour toute place.
	 * Le texte dit qui donne la place d'après le réglage du réseau (`learningAdvanceWaiting`), que
	 * `DateEnrollmentLib::getMails()` pose avec `eCommunity`.
	 */
	public function getSeatGivenMail(DateEnrollment $eDateEnrollment, ?string $template = NULL, bool $paymentHeld = FALSE): array {

		$eDateEnrollment->expects(['eCommunity' => ['learningAdvanceWaiting']]);

		$eCourse = $eDateEnrollment['date']['course'];
		$withWaitingList = $eDateEnrollment['date']->hasWaitingList();

		[$buttonLabel, $buttonUrl, $buttonNote] = self::getCancelButton(
			$eDateEnrollment,
			($withWaitingList ? s("Un empêchement ? Annulez votre inscription depuis la fiche de la formation, la place pourra revenir à une autre personne en attente.") : s("Un empêchement ? Annulez votre inscription depuis la fiche de la formation.")),
			($withWaitingList ? s("Un empêchement ? Annulez votre inscription depuis cette page, la place pourra revenir à une autre personne en attente.") : s("Un empêchement ? Annulez votre inscription depuis cette page."))
		);

		$heroText = $eDateEnrollment['eCommunity']['learningAdvanceWaiting']
			? s("Vous étiez en liste d'attente pour la formation « {course} ». Une place s'est libérée et vous revient. Votre inscription est confirmée.", ['course' => encode($eCourse['name'])])
			: s("Vous étiez en liste d'attente pour la formation « {course} ». {community} vous donne une place qui s'est libérée. Votre inscription est confirmée.", ['community' => encode($eCourse['community']['name']), 'course' => encode($eCourse['name'])]);

		$heroText .= self::getPaymentOffline($eDateEnrollment, encode($eCourse['community']['name']));

		if(
			$eDateEnrollment->isDue() and
			$paymentHeld === FALSE
		) {
			[$heroText, $buttonLabel, $buttonNote] = self::getDueTexts($eDateEnrollment, $heroText);
		}

		return \main\MailSoftwareUi::format(
			s("Une place s'est libérée pour la date {value}", self::getDayOf($eDateEnrollment)),
			heroTitle: s("Une place pour vous"),
			heroText: $heroText,
			facts: $this->getFacts($eDateEnrollment, withStructure: TRUE, withLink: TRUE, withPrice: TRUE, withCourseOnline: TRUE),
			buttonLabel: $buttonLabel,
			buttonUrl: $buttonUrl,
			buttonNote: $buttonNote,
			contentAfter: self::joinLinkedParagraphs(self::getLinkedParagraphs($eDateEnrollment, $template)),
			footer: self::hasFooter($eDateEnrollment)
		);

	}

	/**
	 * Une place donnée qui doit encore son prix : l'e-mail le dit, et son bouton mène à la page de
	 * l'inscription, où elle se paie. La ligne porte toujours un jeton à ce moment
	 * (`DateEnrollmentLib::preparePaymentMailed()`).
	 *
	 * @return array{0: string, 1: string, 2: string}
	 */
	protected static function getDueTexts(DateEnrollment $eDateEnrollment, string $heroText): array {

		return [
			$heroText.' '.s("Il vous reste à régler votre place, {value}.", \util\TextUi::money($eDateEnrollment['price'])),
			s("Voir et régler ma place"),
			s("La place se règle par carte, sur cette page."),
		];

	}

	/**
	 * Le lien de paiement d'une place que l'équipe a donnée ou ajoutée, au départ puis à chaque
	 * renvoi (`DateEnrollmentLib::mailPayment()`).
	 */
	public function getPaymentMail(DateEnrollment $eDateEnrollment, \structure\Structure $eStructureCommunity, Supervisor $eSupervisorContact): array {

		$eCourse = $eDateEnrollment['date']['course'];

		$facts = $this->getFacts($eDateEnrollment, withStructure: FALSE, withLink: FALSE);
		$facts[s("Montant")] = \util\TextUi::money($eDateEnrollment['price']);
		$facts[s("Vendue par")] = encode($eStructureCommunity['name']);

		return \main\MailSoftwareUi::format(
			s("Votre place {value} reste à régler", self::getDayOf($eDateEnrollment)),
			heroTitle: s("Votre place reste à régler"),
			heroText: s("{community} vous a inscrit à la formation « {course} ». La place coûte {price}.", ['community' => encode($eStructureCommunity['name']), 'course' => encode($eCourse['name']), 'price' => \util\TextUi::money($eDateEnrollment['price'])]),
			facts: $facts,
			buttonLabel: s("Voir et régler ma place"),
			buttonUrl: DatePublicUi::urlEnrollment($eDateEnrollment['eCommunity'], $eDateEnrollment['token']),
			contentAfter: self::getContactParagraph($eStructureCommunity, $eSupervisorContact),
			footer: self::hasFooter($eDateEnrollment)
		);

	}

	/**
	 * À la personne dont la place ouverte, ou annulée par elle-même, vient d'être réglée : par le lien
	 * que l'équipe lui a envoyé (`getPaymentMail()`), ou par un paiement que l'équipe marque à la main
	 * (`DateEnrollmentLib::synchronizePaid()`), qui confirme toujours la place qu'il écrit. La
	 * personne inscrite n'est pas toujours celle qui paie, d'où « le paiement de votre place ». Sur
	 * une visio dont le lien est déjà parti, l'e-mail le porte dans ses faits, avec le texte du réseau
	 * (`$linkedTemplate`), et le paiement n'en fait partir aucun autre. Le bouton n'a pas de note :
	 * la page ne retire plus une place payée (`DateEnrollment::acceptCancelMine()`).
	 */
	public function getPaidMail(DateEnrollment $eDateEnrollment, \structure\Structure $eStructureCommunity, Supervisor $eSupervisorContact, ?string $linkedTemplate = NULL): array {

		$values = [
			'community' => encode($eStructureCommunity['name']),
			'course' => encode($eDateEnrollment['date']['course']['name']),
		];

		[$buttonLabel, $buttonUrl] = self::getButton($eDateEnrollment);

		return \main\MailSoftwareUi::format(
			s("Votre place {value} est réglée", self::getDayOf($eDateEnrollment)),
			heroTitle: s("Place réglée"),
			heroText: s("{community} a reçu le paiement de votre place à la formation « {course} ». Votre inscription est confirmée.", $values),
			facts: $this->getFacts($eDateEnrollment, withStructure: TRUE, withLink: TRUE, withCourseOnline: TRUE, withPricePaid: TRUE),
			buttonLabel: $buttonLabel,
			buttonUrl: $buttonUrl,
			contentAfter: self::joinLinkedParagraphs(array_filter([...self::getLinkedParagraphs($eDateEnrollment, $linkedTemplate), self::getContact($eStructureCommunity, $eSupervisorContact)])),
			footer: self::hasFooter($eDateEnrollment)
		);

	}

	/**
	 * À la personne que l'équipe ajoute à une place gratuite : sa place est prise, et elle accepte
	 * les engagements et les conditions sur la page de son inscription (`acceptCommit()`). Une place
	 * due dont le lien est retenu (`$paymentHeld`, `DateEnrollmentLib::isPaymentHeld()`) reçoit aussi
	 * cet e-mail, sans lien de paiement : elle ne peut rien confirmer tant qu'elle doit son prix, et
	 * l'e-mail dit que le réseau reprend le règlement avec elle.
	 */
	public function getAddedMail(DateEnrollment $eDateEnrollment, \structure\Structure $eStructureCommunity, Supervisor $eSupervisorContact, ?string $subject = NULL, ?string $template = NULL, bool $paymentHeld = FALSE): array {

		$eCourse = $eDateEnrollment['date']['course'];

		[$title, $content] = self::applyTemplate(DateEnrollment::CUSTOMIZE_ADDED, $eDateEnrollment, $subject, $template, s("Votre inscription {value}", self::getDayOf($eDateEnrollment)), '');

		$heroText = $paymentHeld
			? s("{community} vous a inscrit à la formation « {course} » et reprendra avec vous le règlement de la place.", ['community' => encode($eStructureCommunity['name']), 'course' => encode($eCourse['name'])])
			: s("{community} vous a inscrit à la formation « {course} ». Confirmez votre venue sur la page de votre inscription.", ['community' => encode($eStructureCommunity['name']), 'course' => encode($eCourse['name'])]);

		return \main\MailSoftwareUi::format(
			$title,
			$content,
			heroTitle: s("Votre place est prise"),
			heroText: $heroText,
			facts: $this->getFacts($eDateEnrollment, withStructure: FALSE, withLink: TRUE, withPrice: TRUE, withCourseOnline: TRUE),
			buttonLabel: s("Voir mon inscription"),
			buttonUrl: DatePublicUi::urlEnrollment($eDateEnrollment['eCommunity'], $eDateEnrollment['token']),
			contentAfter: self::getContactParagraph($eStructureCommunity, $eSupervisorContact),
			footer: self::hasFooter($eDateEnrollment)
		);

	}

	/**
	 * À la personne que l'équipe déplace vers une autre date de la même formation : sa place y est
	 * confirmée, la date quittée se lit barrée au-dessus de la nouvelle. Le reste suit la
	 * confirmation (`getConfirmedMail()`), le lien de la visio et le texte du réseau sous le bouton
	 * compris (`$linkedTemplate`), et une place due le dit comme une place donnée (`getDueTexts()`).
	 */
	public function getMovedMail(DateEnrollment $eDateEnrollment, ?string $linkedTemplate = NULL, ?string $subject = NULL, ?string $template = NULL): array {

		$eCourse = $eDateEnrollment['date']['course'];
		$withWaitingList = $eDateEnrollment['date']->hasWaitingList();

		[$buttonLabel, $buttonUrl, $buttonNote] = self::getCancelButton(
			$eDateEnrollment,
			($withWaitingList ? s("Un empêchement ? Annulez votre inscription depuis la fiche de la formation, la place pourra revenir à une personne en attente.") : s("Un empêchement ? Annulez votre inscription depuis la fiche de la formation.")),
			($withWaitingList ? s("Un empêchement ? Annulez votre inscription depuis cette page, la place pourra revenir à une personne en attente.") : s("Un empêchement ? Annulez votre inscription depuis cette page."))
		);

		$heroText = s("{community} a déplacé votre inscription à la formation « {course} », qui a lieu désormais {date}. Votre place est confirmée.", ['community' => encode($eCourse['community']['name']), 'course' => encode($eCourse['name']), 'date' => self::getDayOn($eDateEnrollment)]);
		$heroText .= self::getPaymentOffline($eDateEnrollment, encode($eCourse['community']['name']));

		if($eDateEnrollment->isDue()) {
			[$heroText, $buttonLabel, $buttonNote] = self::getDueTexts($eDateEnrollment, $heroText);
		}

		$facts = $this->getFacts($eDateEnrollment, withStructure: TRUE, withLink: TRUE, withPrice: TRUE, withCourseOnline: TRUE);
		$facts[s("Date")] = '<s>'.DateUi::getDays($eDateEnrollment['eDateFrom']).'</s><br/>'.$facts[s("Date")];

		[$title, $content] = self::applyTemplate(DateEnrollment::CUSTOMIZE_MOVED, $eDateEnrollment, $subject, $template, s("Votre inscription change de date"), '');

		return \main\MailSoftwareUi::format(
			$title,
			$content,
			heroTitle: s("Nouvelle date"),
			heroText: $heroText,
			facts: $facts,
			buttonLabel: $buttonLabel,
			buttonUrl: $buttonUrl,
			buttonNote: $buttonNote,
			contentAfter: self::joinLinkedParagraphs(self::getLinkedParagraphs($eDateEnrollment, $linkedTemplate)),
			footer: self::hasFooter($eDateEnrollment)
		);

	}

	/**
	 * Sur un réseau qui donne les places libérées d'office, à la personne en attente à qui une place
	 * revient quand le réseau confirme les inscriptions (`DateEnrollmentLib::advanceWaiting()`) : sa
	 * demande tient la place et attend la confirmation, qui partira avec le lien de la visio s'il est envoyé.
	 * Une place due est confirmée au contraire par son paiement, sur la page de l'inscription. Il finit par le contact (`getContact()`), comme l'accusé de réception de la demande.
	 * Une place due dont le lien est retenu (`$paymentHeld`) attend la confirmation comme une place
	 * gratuite.
	 */
	public function getSeatRequestedMail(DateEnrollment $eDateEnrollment, \structure\Structure $eStructureCommunity, Supervisor $eSupervisorContact, bool $paymentHeld = FALSE): array {

		$eCourse = $eDateEnrollment['date']['course'];
		$withWaitingList = $eDateEnrollment['date']->hasWaitingList();

		[$buttonLabel, $buttonUrl, $buttonNote] = self::getCancelButton(
			$eDateEnrollment,
			($withWaitingList ? s("Un empêchement ? Annulez votre demande depuis la fiche de la formation, la place pourra revenir à une autre personne en attente.") : s("Un empêchement ? Annulez votre demande depuis la fiche de la formation.")),
			($withWaitingList ? s("Un empêchement ? Annulez votre demande depuis cette page, la place pourra revenir à une autre personne en attente.") : s("Un empêchement ? Annulez votre demande depuis cette page."))
		);

		$heroText = s("Vous étiez en liste d'attente pour la formation « {course} ». Une place s'est libérée et vous revient.", ['course' => encode($eCourse['name'])]);

		// Une place due est confirmée au paiement (`DateEnrollmentLib::synchronizePaid()`) : l'e-mail
		// ne lui annonce pas la confirmation du réseau.
		if(
			$eDateEnrollment->isDue() and
			$paymentHeld === FALSE
		) {
			$heroText .= ' '.s("Réglez-la, {value}, et votre inscription est confirmée.", \util\TextUi::money($eDateEnrollment['price']));
			$buttonLabel = s("Voir et régler ma place");
			$buttonNote = s("Vous la réglez par carte, sur cette page.");
		} else {
			$heroText .= ' '.s("Votre demande d'inscription doit maintenant être confirmée, et un e-mail vous préviendra.");
		}

		return \main\MailSoftwareUi::format(
			s("Une place s'est libérée pour la date {value}", self::getDayOf($eDateEnrollment)),
			heroTitle: s("Une place s'est libérée"),
			heroText: $heroText,
			facts: $this->getFacts($eDateEnrollment, withStructure: TRUE, withLink: FALSE, withPrice: TRUE),
			buttonLabel: $buttonLabel,
			buttonUrl: $buttonUrl,
			buttonNote: $buttonNote,
			contentAfter: self::getContactParagraph($eStructureCommunity, $eSupervisorContact),
			footer: self::hasFooter($eDateEnrollment)
		);

	}

	/**
	 * À chaque personne confirmée à qui le réseau envoie le lien de la visio : celles qu'il coche sur
	 * une date que VIVEA finance, toutes celles qui l'attendent ailleurs (`DateLib::sendLink()`,
	 * `DateEnrollmentLib::sendLinked()`). L'e-mail rappelle la séance et rien d'autre. Le bouton
	 * principal rejoint la visio, et le lien est aussi dans les faits, lisible pour qui le copie dans
	 * son application. L'annulation, que portait le bouton des autres e-mails, passe dans le texte,
	 * avec le contact (`getContact()`) : la fiche pour un membre, la page de son inscription pour
	 * une ligne de la page publique.
	 *
	 * Quand l'inscription porte une structure, les faits disent aussi au nom de laquelle (décidé le
	 * 2026-11-02 pour les tutoriels, étendu à tous les réseaux le 2026-11-06). Une inscription à
	 * titre personnel n'a rien à rappeler.
	 *
	 * Le gabarit ne dit pas « nouveau lien » : un lien changé remet à vide la trace de chaque inscrit
	 * (`DateEnrollmentLib::clearLinkMailed()`) et repart par le même geste, dont un seul envoi peut
	 * servir qui a reçu l'ancien lien et qui n'en a jamais reçu.
	 */
	public function getLinkedMail(DateEnrollment $eDateEnrollment, \structure\Structure $eStructureCommunity, Supervisor $eSupervisorContact, ?string $subject = NULL, ?string $template = NULL): array {

		$eDate = $eDateEnrollment['date'];
		$eCourse = $eDate['course'];
		$withWaitingList = $eDate->hasWaitingList();

		$values = ['link' => \main\MailSoftwareUi::linkTag($eDateEnrollment->isPublic() ? DatePublicUi::urlEnrollment($eDateEnrollment['eCommunity'], $eDateEnrollment['token']) : self::getCourseUrl($eDateEnrollment))];

		$cancel = $eDateEnrollment->isPublic()
			? ($withWaitingList ? s("Un empêchement ? Annulez votre inscription depuis <link>la page de votre inscription</link>, la place pourra revenir à une personne en attente.", $values) : s("Un empêchement ? Annulez votre inscription depuis <link>la page de votre inscription</link>.", $values))
			: ($withWaitingList ? s("Un empêchement ? Annulez votre inscription depuis <link>la fiche de la formation</link>, la place pourra revenir à une personne en attente.", $values) : s("Un empêchement ? Annulez votre inscription depuis <link>la fiche de la formation</link>.", $values));

		$after = array_filter([...self::getLinkedParagraphs($eDateEnrollment, $template), $cancel, self::getContact($eStructureCommunity, $eSupervisorContact)]);

		// Deux visios peuvent tomber le même jour : l'objet nomme la formation
		$title = s("Le lien de la visio « {course} » {day}", ['course' => $eCourse['name'], 'day' => self::getDayOf($eDateEnrollment)]);

		if($template !== NULL and $subject !== NULL) {
			$title = MailTemplateUi::getSubject($subject, self::getCustomizeValues(DateEnrollment::CUSTOMIZE_LINKED, $eDateEnrollment), $title);
		}

		$firstName = $eDateEnrollment->getFirstName();

		return \main\MailSoftwareUi::format(
			$title,
			heroTitle: ($firstName === NULL) ? s("Bonjour,") : s("Bonjour {value},", encode($firstName)),
			heroText: s("Votre inscription à la formation « {course} » est confirmée. Voici le lien de la visio de la formation.", ['course' => encode($eCourse['name'])]),
			facts: $this->getFacts($eDateEnrollment, withStructure: ($eDateEnrollment['structure']->notEmpty() or $eDateEnrollment['structureName'] !== NULL), withLink: TRUE, withDuration: TRUE),
			buttonLabel: s("Rejoindre la visio"),
			buttonUrl: $eDateEnrollment->getVisioLink(),
			contentAfter: self::joinLinkedParagraphs($after),
			footer: self::hasFooter($eDateEnrollment)
		);

	}

	public static function getCustomizeTitle(string $type): string {

		return match($type) {
			DateEnrollment::CUSTOMIZE_LINKED => s("E-mail du lien de la visio"),
			DateEnrollment::CUSTOMIZE_QUIZ_OPENED => s("E-mail de l'ouverture du quiz"),
			DateEnrollment::CUSTOMIZE_ATTESTATION => s("E-mail de l'attestation de présence"),
			DateEnrollment::CUSTOMIZE_DATE_CANCELED => s("E-mail d'une date annulée"),
			DateEnrollment::CUSTOMIZE_COURSE_DELETED => s("E-mail d'une formation supprimée"),
			DateEnrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY => s("E-mail d'une inscription annulée par l'équipe"),
			DateEnrollment::CUSTOMIZE_ADDED => s("E-mail d'une personne ajoutée par l'équipe"),
			DateEnrollment::CUSTOMIZE_MOVED => s("E-mail d'une inscription déplacée vers une autre date"),
			DateEnrollment::CUSTOMIZE_SURVEY => s("E-mail du questionnaire de satisfaction"),
			DateEnrollment::CUSTOMIZE_CLOSING => s("E-mail des documents de fin de formation")
		};

	}

	public static function getCustomizeLabel(string $type): string {

		return match($type) {
			DateEnrollment::CUSTOMIZE_LINKED => s("Texte sous le bouton"),
			DateEnrollment::CUSTOMIZE_QUIZ_OPENED,
			DateEnrollment::CUSTOMIZE_ATTESTATION,
			DateEnrollment::CUSTOMIZE_DATE_CANCELED,
			DateEnrollment::CUSTOMIZE_COURSE_DELETED,
			DateEnrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY,
			DateEnrollment::CUSTOMIZE_ADDED,
			DateEnrollment::CUSTOMIZE_MOVED,
			DateEnrollment::CUSTOMIZE_CLOSING => s("Texte d'accompagnement, avant les informations de la date"),
			DateEnrollment::CUSTOMIZE_SURVEY => s("Texte d'accompagnement, avant le bouton")
		};

	}

	public static function getCustomizeVariables(string $type): array {

		return match($type) {
			DateEnrollment::CUSTOMIZE_LINKED => [
				'formation' => s("Nom de la formation"),
				'date' => s("Date"),
				'dudate' => s("Date, précédée de « du »"),
				'debut' => s("Heure de début"),
				'fin' => s("Heure de fin"),
				'connexion' => s("{value} minutes avant le début", Date::CONNECTION_MINUTES),
				'visio' => s("Lien de la visio, sur la date"),
				'dossier' => s("Dossier partagé, sur la date"),
				'preparation' => s("À préparer, sur la formation")
			],
			DateEnrollment::CUSTOMIZE_QUIZ_OPENED,
			DateEnrollment::CUSTOMIZE_ATTESTATION,
			DateEnrollment::CUSTOMIZE_DATE_CANCELED,
			DateEnrollment::CUSTOMIZE_COURSE_DELETED,
			DateEnrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY,
			DateEnrollment::CUSTOMIZE_ADDED,
			DateEnrollment::CUSTOMIZE_SURVEY => [
				'formation' => s("Nom de la formation"),
				'reseau' => s("Nom du réseau"),
				'date' => s("Date"),
				'dudate' => s("Date, précédée de « du »")
			],
			DateEnrollment::CUSTOMIZE_MOVED => [
				'formation' => s("Nom de la formation"),
				'reseau' => s("Nom du réseau"),
				'date' => s("Nouvelle date"),
				'dudate' => s("Nouvelle date, précédée de « du »"),
				'ancienne' => s("Date quittée")
			],
			DateEnrollment::CUSTOMIZE_CLOSING => [
				'formation' => s("Nom de la formation"),
				'reseau' => s("Nom du réseau"),
				'date' => s("Date"),
				'dudate' => s("Date, précédée de « du »"),
				'replay' => s("Lien du replay, sur la date")
			]
		};

	}

	/**
	 * Les valeurs, encodées pour le HTML, vides quand la donnée manque : un paragraphe qui en cite une
	 * vide ne part pas (`MailTemplateUi::getParagraphs()`).
	 */
	public static function getCustomizeValues(string $type, DateEnrollment $eDateEnrollment): array {

		$eDate = $eDateEnrollment['date'];
		$eCourse = $eDate['course'];

		return match($type) {
			DateEnrollment::CUSTOMIZE_QUIZ_OPENED,
			DateEnrollment::CUSTOMIZE_ATTESTATION,
			DateEnrollment::CUSTOMIZE_DATE_CANCELED,
			DateEnrollment::CUSTOMIZE_COURSE_DELETED,
			DateEnrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY,
			DateEnrollment::CUSTOMIZE_ADDED,
			DateEnrollment::CUSTOMIZE_SURVEY => [
				'formation' => encode($eCourse['name']),
				'reseau' => encode($eCourse['community']['name']),
				'date' => self::getDay($eDateEnrollment),
				'dudate' => self::getDayOf($eDateEnrollment)
			],
			DateEnrollment::CUSTOMIZE_MOVED => [
				'formation' => encode($eCourse['name']),
				'reseau' => encode($eCourse['community']['name']),
				'date' => self::getDay($eDateEnrollment),
				'dudate' => self::getDayOf($eDateEnrollment),
				'ancienne' => mb_strtolower(DateUi::getDays($eDateEnrollment['eDateFrom']))
			],
			DateEnrollment::CUSTOMIZE_CLOSING => [
				'formation' => encode($eCourse['name']),
				'reseau' => encode($eCourse['community']['name']),
				'date' => self::getDay($eDateEnrollment),
				'dudate' => self::getDayOf($eDateEnrollment),
				'replay' => ($eDate['replayUrl'] === NULL) ? '' : \main\MailSoftwareUi::linkTag($eDate['replayUrl']).s("Le replay de la séance").'</a>'
			],
			DateEnrollment::CUSTOMIZE_LINKED => [
				'formation' => encode($eCourse['name']),
				'date' => self::getDay($eDateEnrollment),
				'dudate' => self::getDayOf($eDateEnrollment),
				'debut' => \util\DateUi::textual($eDate['startAt'], \util\DateUi::TIME_HOUR_MINUTE),
				'fin' => \util\DateUi::textual($eDate['endAt'], \util\DateUi::TIME_HOUR_MINUTE),
				'connexion' => \util\DateUi::textual($eDate->getConnectionAt(), \util\DateUi::TIME_HOUR_MINUTE),
				'visio' => self::getVisioTag($eDateEnrollment),
				'dossier' => ($eDate['sharedFolderUrl'] === NULL) ? '' : \main\MailSoftwareUi::linkTag($eDate['sharedFolderUrl']).s("Le dossier partagé de cette date").'</a>',
				'preparation' => ($eCourse['preparation'] === NULL) ? '' : preg_replace('/\R/u', '<br/>', MailTemplateUi::convertVariables(encode($eCourse['preparation']), [])[0])
			]
		};

	}

	/**
	 * La variable `visio` d'un texte du réseau, qui ne part qu'avec le lien de la personne
	 * (`DateEnrollment::getVisioLink()`) : vide tant que le lien ne lui est pas parti.
	 */
	protected static function getVisioTag(DateEnrollment $eDateEnrollment): string {

		if(
			$eDateEnrollment->isLinkMailed() === FALSE or
			$eDateEnrollment->getVisioLink() === NULL
		) {
			return '';
		}

		return \main\MailSoftwareUi::linkTag($eDateEnrollment->getVisioLink()).encode($eDateEnrollment->getVisioLink()).'</a>';

	}

	public static function getCustomizeBlocks(string $type, DateEnrollment $eDateEnrollment): array {

		return match($type) {
			DateEnrollment::CUSTOMIZE_LINKED,
			DateEnrollment::CUSTOMIZE_QUIZ_OPENED,
			DateEnrollment::CUSTOMIZE_ATTESTATION,
			DateEnrollment::CUSTOMIZE_DATE_CANCELED,
			DateEnrollment::CUSTOMIZE_COURSE_DELETED,
			DateEnrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY,
			DateEnrollment::CUSTOMIZE_ADDED,
			DateEnrollment::CUSTOMIZE_MOVED,
			DateEnrollment::CUSTOMIZE_SURVEY,
			DateEnrollment::CUSTOMIZE_CLOSING => []
		};

	}

	public static function getCustomizeDefault(string $type): array {

		return match($type) {
			DateEnrollment::CUSTOMIZE_LINKED => [
				s("Le lien de la visio « @formation » @dudate"),
				s("Connectez-vous à partir de @connexion pour vérifier la connexion, le son et l'image.

Avant la formation
@preparation

À remplir avant le jour J
Le formulaire d'autoévaluation.

Vos documents
@dossier porte le programme, les CGV et le règlement intérieur.

Si vous ne pouvez plus venir, prévenez-nous dès que possible.")
			],
			// Le titre du code, et aucun texte : un e-mail qui n'est pas personnalisé reste celui du code.
			DateEnrollment::CUSTOMIZE_QUIZ_OPENED => [s("Le quiz de la formation « @formation » est ouvert"), ''],
			DateEnrollment::CUSTOMIZE_ATTESTATION => [s("Votre attestation de présence à la formation @formation"), ''],
			DateEnrollment::CUSTOMIZE_DATE_CANCELED => [s("La date @dudate est annulée"), ''],
			DateEnrollment::CUSTOMIZE_COURSE_DELETED => [s("La formation @formation n'aura pas lieu"), ''],
			DateEnrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY => [s("Votre inscription @dudate est annulée"), ''],
			DateEnrollment::CUSTOMIZE_ADDED => [s("Votre inscription @dudate"), ''],
			DateEnrollment::CUSTOMIZE_MOVED => [s("Votre inscription change de date"), ''],
			DateEnrollment::CUSTOMIZE_SURVEY => [s("Questionnaire de satisfaction de la formation @formation"), ''],
			DateEnrollment::CUSTOMIZE_CLOSING => [s("Votre certificat de réalisation de la formation @formation"), '']
		};

	}

	/**
	 * Le titre et le texte du réseau posés sur l'e-mail du code (`MailTemplateUi::applyTemplate()`),
	 * sur les valeurs de ce type. Sans texte enregistré, l'e-mail reste celui du code.
	 *
	 * @return array{0: string, 1: string} le titre et le contenu
	 */
	protected static function applyTemplate(string $type, DateEnrollment $eDateEnrollment, ?string $subject, ?string $template, string $title, string $content): array {

		if($template === NULL) {
			return [$title, $content];
		}

		return MailTemplateUi::applyTemplate(self::getCustomizeValues($type, $eDateEnrollment), $subject, $template, $title, $content);

	}

	/**
	 * Le texte que le réseau écrit sous le bouton, dans tout e-mail qui porte le lien de la visio : celui
	 * de l'envoi, et la confirmation d'une personne confirmée après lui (`getConfirmedMail()`).
	 */
	protected static function getLinkedParagraphs(DateEnrollment $eDateEnrollment, ?string $template): array {
		return MailTemplateUi::getParagraphs($template, self::getCustomizeValues(DateEnrollment::CUSTOMIZE_LINKED, $eDateEnrollment));
	}

	// Un courriel ne lit aucune feuille : l'écart entre deux paragraphes est une ligne vide.
	protected static function joinLinkedParagraphs(array $paragraphs): ?string {
		return ($paragraphs === []) ? NULL : implode('<br/><br/>', $paragraphs);
	}

	/**
	 * L'aperçu du panneau de personnalisation. Tant que le réseau n'a aucune date à lien, il tourne sur
	 * une formation fabriquée (`DateEnrollmentLib::getLinkedExample()`), dont les textes s'écrivent ici.
	 */
	public function getLinkedPreview(DateEnrollment $eDateEnrollment, ?string $subject, ?string $template): array {

		$eCourse = $eDateEnrollment['date']['course'];

		if($eCourse->exists() === FALSE) {
			$eCourse['name'] = s("Nom de la formation");
			$eCourse['preparation'] = s("Ce que chaque personne prépare avant la formation.");
		}

		return $this->getLinkedMail($eDateEnrollment, $eDateEnrollment['eStructureCommunity'], $eDateEnrollment['eSupervisorContact'], $subject, $template);

	}

	/**
	 * L'aperçu du panneau de personnalisation des e-mails d'une date que l'équipe déclenche, sur la
	 * personne d'exemple (`DateEnrollmentLib::getCustomizeExample()`).
	 */
	public function getCustomizePreview(string $type, DateEnrollment $eDateEnrollment, ?string $subject, ?string $template): array {

		$eCourse = $eDateEnrollment['date']['course'];

		if($eCourse->exists() === FALSE) {
			$eCourse['name'] = s("Nom de la formation");
		}

		$eStructureCommunity = $eDateEnrollment['eStructureCommunity'];
		$eSupervisorContact = $eDateEnrollment['eSupervisorContact'];

		return match($type) {
			DateEnrollment::CUSTOMIZE_QUIZ_OPENED => $this->getQuizOpenedMail($eDateEnrollment, $eStructureCommunity, $eSupervisorContact, $subject, $template),
			DateEnrollment::CUSTOMIZE_ATTESTATION => $this->getAttestationMail($eDateEnrollment, $subject, $template),
			DateEnrollment::CUSTOMIZE_DATE_CANCELED => $this->getDateCanceledMail($eDateEnrollment, FALSE, $subject, $template),
			DateEnrollment::CUSTOMIZE_COURSE_DELETED => $this->getDateCanceledMail($eDateEnrollment, TRUE, $subject, $template),
			DateEnrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY => $this->getCanceledByCommunityMail($eDateEnrollment, $eStructureCommunity, $eSupervisorContact, $subject, $template),
			DateEnrollment::CUSTOMIZE_ADDED => $this->getAddedMail($eDateEnrollment, $eStructureCommunity, $eSupervisorContact, $subject, $template),
			DateEnrollment::CUSTOMIZE_MOVED => $this->getMovedMail($eDateEnrollment, NULL, $subject, $template),
			DateEnrollment::CUSTOMIZE_SURVEY => $this->getSurveyMail($eDateEnrollment, $subject, $template),
			DateEnrollment::CUSTOMIZE_CLOSING => $this->getClosingMail($eDateEnrollment, $subject, $template)
		};

	}

	/**
	 * À la personne que VIVEA bloque faute d'attestation MSA, à la demande de l'équipe. L'adresse
	 * d'envoi ne reçoit aucune réponse : le texte mène au contact de la formation.
	 */
	public function getAttestationAskedMail(DateEnrollment $eDateEnrollment, \structure\Structure $eStructureCommunity, Supervisor $eSupervisorContact): array {

		$eCourse = $eDateEnrollment['date']['course'];

		// Sans adresse au contact, le réseau : la personne doit savoir où envoyer son attestation.
		[$name, $email] = ($eSupervisorContact->empty() or $eSupervisorContact['email'] === NULL)
			? [$eStructureCommunity['name'], $eStructureCommunity['legalEmail']]
			: [$eSupervisorContact['name'], $eSupervisorContact['email']];

		return \main\MailSoftwareUi::format(
			s("Attestation MSA demandée pour votre formation"),
			heroTitle: s("Attestation MSA demandée"),
			heroText: s("VIVEA demande votre attestation MSA pour financer votre place à la formation « {course} ».", ['course' => encode($eCourse['name'])]),
			facts: $this->getFacts($eDateEnrollment, withStructure: FALSE, withLink: FALSE),
			contentAfter: s("Cette attestation se demande auprès de votre MSA. Envoyez-la à {name} à l'adresse <link>{email}</link>.", ['name' => encode($name), 'email' => encode($email), 'link' => \main\MailSoftwareUi::linkTag('mailto:'.$email)]).' '.s("Le lien de la visio partira quand VIVEA aura validé votre inscription."),
			footer: self::hasFooter($eDateEnrollment)
		);

	}

	/**
	 * Au réseau, un paiement reçu que l'inscription ne prend pas tel quel : sur une ligne annulée, à un
	 * autre montant que son prix, ou en partie. La ligne reste telle quelle, l'équipe décide.
	 */
	public function getPaymentUnmatchedMail(DateEnrollment $eDateEnrollment): array {

		$eDate = $eDateEnrollment['date'];
		$eCourse = $eDate['course'];

		return \main\MailSoftwareUi::format(
			s("Paiement à vérifier pour « {value} »", encode($eCourse['name'])),
			heroTitle: s("Paiement à vérifier"),
			heroText: s("Un paiement est arrivé pour l'inscription de {name} à la formation « {course} », et l'inscription n'a pas changé. Vérifiez la vente et l'inscription dans la liste des inscrits.", [
				'name' => $eDateEnrollment->getName(),
				'course' => encode($eCourse['name'])
			]),
			facts: [
				s("Date") => DateUi::getDays($eDate),
			],
			buttonLabel: s("Voir les inscrits"),
			buttonUrl: \Lime::getUrl().self::urlList($eDate)
		);

	}

	/**
	 * À la personne d'une ligne ouverte, quand le réseau annule sa date ou supprime la formation
	 * (`courseDeleted`). Une attente se dit à part : elle garde `confirmedAt` vide, comme une demande,
	 * et seul son état la distingue, que `DateEnrollmentLib` lit avant de l'écrire. Une formation
	 * supprimée n'a plus de dates ni de fiche : l'e-mail mène à la page publique du réseau.
	 */
	public function getDateCanceledMail(DateEnrollment $eDateEnrollment, bool $courseDeleted = FALSE, ?string $subject = NULL, ?string $template = NULL): array {

		$eCourse = $eDateEnrollment['date']['course'];

		$values = ['community' => encode($eCourse['community']['name']), 'day' => self::getDayOf($eDateEnrollment), 'course' => encode($eCourse['name'])];

		if($courseDeleted) {

			$eDateEnrollment->expects(['eCommunity']);

			if($eDateEnrollment['status'] === DateEnrollment::WAITING) {
				$line = s("Votre place en liste d'attente pour la date {day} est retirée.", $values);
			} else if($eDateEnrollment->isRequest()) {
				$line = s("Votre demande pour la date {day} est annulée.", $values);
			} else {
				$line = s("Votre inscription à la date {day} est annulée.", $values);
			}

			[$title, $content] = self::applyTemplate(DateEnrollment::CUSTOMIZE_COURSE_DELETED, $eDateEnrollment, $subject, $template, s("La formation {value} n'aura pas lieu", $eCourse['name']), '<p>'.s("Les autres formations de {value} restent ouvertes sur sa page.", encode($eCourse['community']['name'])).'</p>');

			return \main\MailSoftwareUi::format(
				$title,
				$content,
				heroTitle: s("Formation retirée"),
				heroText: s("{community} retire la formation « {course} ».", $values).' '.$line,
				facts: $this->getFacts($eDateEnrollment, withStructure: FALSE, withLink: FALSE),
				buttonLabel: s("Voir les formations de {value}", encode($eCourse['community']['name'])),
				buttonUrl: DatePublicUi::urlList($eDateEnrollment['eCommunity']),
				footer: self::hasFooter($eDateEnrollment)
			);

		}

		[$otherDates, $otherDatesUrl] = self::getOtherDates($eDateEnrollment);

		$lessons = $eDateEnrollment['losesLessons']
			? s("Vous n'avez plus accès aux leçons de la formation. Votre progression vous sera rendue dès que votre inscription à une autre date sera confirmée.").' '
			: '';

		if($eDateEnrollment['status'] === DateEnrollment::WAITING) {
			$line = s("Votre place en liste d'attente pour cette date est retirée.");
		} else if($eDateEnrollment->isRequest()) {
			$line = s("Votre demande pour cette date est annulée.");
		} else {
			$line = s("Votre inscription à cette date est annulée.");
		}

		[$title, $content] = self::applyTemplate(DateEnrollment::CUSTOMIZE_DATE_CANCELED, $eDateEnrollment, $subject, $template, s("La date {value} est annulée", self::getDayOf($eDateEnrollment)), '<p>'.$lessons.$otherDates.'</p>');

		return \main\MailSoftwareUi::format(
			$title,
			$content,
			heroTitle: s("Date annulée"),
			heroText: s("{community} annule la date {day} de la formation « {course} ».", $values).' '.$line,
			facts: $this->getFacts($eDateEnrollment, withStructure: FALSE, withLink: FALSE),
			buttonLabel: s("Voir les autres dates"),
			buttonUrl: $otherDatesUrl,
			footer: self::hasFooter($eDateEnrollment)
		);

	}

	/**
	 * À la personne, quand le réseau annule. L'adresse d'envoi ne reçoit pas de réponse : c'est
	 * le contact (`getContact()`) qui permet d'en savoir plus.
	 */
	public function getCanceledByCommunityMail(DateEnrollment $eDateEnrollment, \structure\Structure $eStructureCommunity, Supervisor $eSupervisorContact, ?string $subject = NULL, ?string $template = NULL): array {

		$eCourse = $eDateEnrollment['date']['course'];

		[$otherDates, $otherDatesUrl] = self::getOtherDates($eDateEnrollment);

		$values = ['community' => encode($eStructureCommunity['name']), 'day' => self::getDayOf($eDateEnrollment), 'course' => encode($eCourse['name'])];

		// Une attente garde `confirmedAt` vide comme une demande : seul l'état les distingue.
		if($eDateEnrollment['status'] === DateEnrollment::WAITING) {
			$title = s("Votre place en liste d'attente {value} est retirée", self::getDayOf($eDateEnrollment));
			$heroTitle = s("Place en liste d'attente retirée");
			$heroText = s("{community} vous retire de la liste d'attente de la date {day} de la formation « {course} ».", $values);
		} else if($eDateEnrollment->isRequest()) {
			$title = s("Votre demande {value} est annulée", self::getDayOf($eDateEnrollment));
			$heroTitle = s("Demande annulée");
			$heroText = s("{community} annule votre demande pour la date {day} de la formation « {course} ».", $values);
		} else {
			$title = s("Votre inscription {value} est annulée", self::getDayOf($eDateEnrollment));
			$heroTitle = s("Inscription annulée");
			$heroText = s("{community} annule votre inscription à la date {day} de la formation « {course} ».", $values);
		}

		$lessons = $eDateEnrollment['losesLessons']
			? s("Vous n'avez plus accès aux leçons de la formation. Votre progression vous sera rendue si votre inscription est de nouveau confirmée.").' '
			: '';

		[$title, $content] = self::applyTemplate(DateEnrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY, $eDateEnrollment, $subject, $template, $title, '<p>'.$lessons.implode(' ', array_filter([self::getContact($eStructureCommunity, $eSupervisorContact), $otherDates])).'</p>');

		return \main\MailSoftwareUi::format(
			$title,
			$content,
			heroTitle: $heroTitle,
			heroText: $heroText,
			facts: $this->getFacts($eDateEnrollment, withStructure: FALSE, withLink: FALSE),
			buttonLabel: s("Voir les autres dates"),
			buttonUrl: $otherDatesUrl,
			footer: self::hasFooter($eDateEnrollment)
		);

	}

	/**
	 * Les libellés des champs personnels et du statut VIVEA, les mêmes sur une date et sur une
	 * formation en ligne (`EnrollmentUi::p()`).
	 */
	public static function describePersonal(string $property, \PropertyDescriber $d): void {

		switch($property) {

			case 'phone' :
				$d->label = s("Numéro de téléphone");
				$d->prepend = \Asset::icon('telephone');
				$d->required = TRUE;
				break;

			case 'birthDate' :
				$d->label = s("Date de naissance");
				$d->required = TRUE;
				break;

			case 'sex' :
				$d->label = s("Sexe");
				$d->field = 'radio';
				$d->values = [
					DateEnrollment::FEMALE => s("Femme"),
					DateEnrollment::MALE => s("Homme"),
				];
				$d->attributes = [
					'columns' => 2,
				];
				$d->required = TRUE;
				break;

			case 'deliveryStreet1' :
				$d->label = s("Adresse");
				break;

			case 'deliveryStreet2' :
				$d->label = s("Complément d'adresse");
				break;

			case 'deliveryPostcode' :
				$d->label = s("Code postal");
				break;

			case 'deliveryCity' :
				$d->label = s("Ville");
				break;

			case 'vivea' :
				$d->label = s("Statut VIVEA");
				$d->field = 'radio';
				$d->values = [
					DateEnrollment::FARMER => s("Agriculteur·trice finançable VIVEA"),
					DateEnrollment::PUBLIC => s("Non finançable VIVEA"),
				];
				$d->required = TRUE;
				break;

			// Ces deux champs se montrent selon la réponse d'avant, sur une date seulement (`p()`).
			case 'viveaAlready' :
				$d->label = s("Avez-vous déjà suivi une formation financée par VIVEA&nbsp;?");
				$d->field = 'yesNo';
				break;

			case 'viveaChanged' :
				$d->label = s("Votre nom ou votre statut ont-ils changé depuis votre dernière formation VIVEA&nbsp;?");
				$d->field = 'yesNo';
				break;

			case 'viveaBlock' :
				$d->label = s("Blocage");
				$d->field = 'radio';
				$d->values = [
					DateEnrollment::ATTESTATION => s("Attestation MSA à recevoir"),
					DateEnrollment::IDENTITY => s("Nom ou statut à corriger dans VIVEA"),
				];
				$d->attributes = ['placeholder' => s("Aucun blocage")];
				break;

			case 'viveaCapped' :
				$d->label = s("Plafond de 2 000 € atteint");
				$d->field = 'yesNo';
				break;

		}

	}

	public static function p(string $property): \PropertyDescriber {

		$d = DateEnrollment::model()->describer($property, [
			'structure' => s("Au nom de"),
			'structureName' => s("Ferme"),
			'firstName' => s("Prénom"),
			'lastName' => s("Nom"),
			'email' => s("Adresse e-mail"),
			'trainee' => s("Statut professionnel"),
			'status' => s("État"),
			'attendedMinutes' => s("Heures de présence"),
		]);

		switch($property) {

			case 'firstName' :
			case 'lastName' :
				$d->required = TRUE;
				break;

			case 'email' :
				$d->field = 'email';
				$d->required = TRUE;
				break;

			// La ferme de la personne, en texte libre : sans compte, aucune structure à choisir.
			case 'structureName' :
				$d->after = \util\FormUi::info(s("Laissez vide si vous venez à titre personnel."));
				break;

			case 'structure' :
				$d->field = 'radio';
				$d->values = function(DateEnrollment $e) {

					$e->expects(['isPersonal']);

					// `isPersonal` dit si « Aucune » est coché. Une formation de `Course::hasChecks()` ne
					// s'ouvre qu'au nom d'une structure.
					return self::getStructureValues($e, $e['date']['course']->hasChecks() === FALSE, $e['isPersonal']);

				};
				$d->attributes = ['oninput' => 'LearningDate.changeSubscriptionPrice(this); LearningDate.changeStructureAddress(this)'];
				$d->required = TRUE;
				break;

			case 'price' :
				$d->label = s("Prix");
				$d->unit = s("€");
				$d->after = \util\FormUi::info(s("0 pour la gratuité."));
				break;

			case 'trainee' :
				$d->field = 'radio';
				$d->values = [
					DateEnrollment::FARMER => s("Chef d'exploitation"),
					DateEnrollment::SOLIDARITY => s("Cotisant solidaire"),
					DateEnrollment::EMPLOYEE => s("Salarié"),
					DateEnrollment::PROJECT => s("Porteur de projet"),
				];
				$d->required = TRUE;
				break;

			// En heures au pas de 0,5, que `DateEnrollment::properties()` convertit en minutes. Vide, la
			// personne compte la durée de la date, que le champ montre en indication.
			case 'attendedMinutes' :
				$d->field = fn(\util\FormUi $form, DateEnrollment $e) => DateUi::getHoursField($form, DateEnrollment::model(), 'attendedMinutes', $e['attendedMinutes'], $e['date']->getMinutes());
				break;

			case 'status' :
				$d->values = [
					DateEnrollment::REQUESTED => s("À confirmer"),
					DateEnrollment::CONFIRMED => s("Confirmée"),
					DateEnrollment::WAITING => s("En attente"),
					DateEnrollment::CANCELED => s("Annulée"),
				];
				break;

			// La bascule montre les deux questions VIVEA suivantes et la case d'annulation au plus tôt,
			// qui ne se posent que sur une date : elle reste donc hors de `describePersonal()`, que le
			// statut d'une formation en ligne emprunte aussi (`EnrollmentUi::p()`).
			case 'vivea' :
				self::describePersonal($property, $d);
				$d->attributes = ['oninput' => 'LearningDate.changeVivea(this)', 'onrender' => 'LearningDate.changeVivea(this)'];
				break;

			case 'viveaAlready' :
				self::describePersonal($property, $d);
				$d->attributes = ['oninput' => 'LearningDate.changeVivea(this)'];
				break;

			default :
				self::describePersonal($property, $d);
				break;

		}

		return $d;

	}

}
?>
