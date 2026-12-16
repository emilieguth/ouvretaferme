<?php
namespace learning;

/**
 * Les dates d'une formation de réseau : la section de l'éditeur, celle de la fiche, la bande des
 * cartes et les panneaux qui les écrivent.
 */
class DateUi {

	use \Notifiable;

	public function __construct() {
		\Asset::css('learning', 'learning.css');
		\Asset::js('learning', 'learning.js');
	}

	public static function urlUpdate(Date $eDate): string {
		return '/learning/date:update?id='.$eDate['id'];
	}

	/**
	 * L'onglet Dates de l'éditeur. Le compteur compte ce que la section liste, les dates à venir
	 * annulées comprises, là où la bande des cartes et « N dates à venir » ne comptent que les
	 * planifiées (`DateLib::applyUpcoming()`) : les deux nombres diffèrent à dessein, ne pas les
	 * aligner. Il ne paraît pas à zéro, l'état vide le dit déjà, et porte alors seul « Ajouter une
	 * date » (05/11). Les dates passées suivent, sous leur titre.
	 *
	 * Dans le réseau de Zoom, le connecteur ajoute à côté le bouton des invités des réunions de la
	 * formation, par l'événement `getEditionDatesButtons` : ce package ne nomme pas le connecteur, et
	 * sans lui l'onglet reste le même. Le nombre des invités est posé par la page
	 * (`VisioLib::fillZoomGuestCount()`).
	 */
	public function getEditionSection(Course $eCourse, \Collection $cDate, string $origin = ''): string {

		$cDateUpcoming = $cDate->find(fn(Date $eDate) => $eDate->isPast() === FALSE, clone: FALSE);
		$cDatePast = $cDate->find(fn(Date $eDate) => $eDate->isPast(), clone: FALSE);

		$urlCreate = '/learning/date:create?course='.$eCourse['id'];

		$buttonsZoom = $eCourse->isZoomNetwork() ? implode('', self::notify('getEditionDatesButtons', $eCourse)) : '';

		$end = '';
		if($cDateUpcoming->notEmpty() or $buttonsZoom !== '') {
			$end .= '<div>';
				$end .= $buttonsZoom;
				if($cDateUpcoming->notEmpty()) {
					$end .= '<a href="'.$urlCreate.'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter une date").'</a>';
				}
			$end .= '</div>';
		}

		// Elle ouvre l'onglet Dates, sans marge haute (`CourseUi::getEditionTabs()`).
		$h = \main\DesignUi::getTitle('h3', s("Dates à venir").($cDateUpcoming->empty() ? '' : ' '.\main\DesignUi::getCounter($cDateUpcoming->count())), $end);

		if($cDateUpcoming->empty()) {

			$h .= \main\DesignUi::getBlockEmpty(s("Aucune date à venir"), buttons: '<a href="'.$urlCreate.'" class="btn btn-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter une date").'</a>');

		} else {

			foreach($cDateUpcoming as $eDate) {
				$h .= $this->getDeck($eDate, withGear: TRUE, origin: $origin);
			}

		}

		if($cDatePast->notEmpty()) {

			$h .= '<h4 class="mt-2">'.s("Dates passées").'</h4>';

			foreach($cDatePast as $eDate) {
				$h .= $this->getDeck($eDate, withGear: TRUE, origin: $origin);
			}

		}

		return $h;

	}

	/**
	 * Les dates à venir sur la fiche, annulées comprises : un lecteur qui comptait sur l'une d'elles
	 * voit qu'elle ne se tient plus. Rien sans date, la fiche n'annonce pas une section vide.
	 */
	public function getFicheSection(\Collection $cDate, bool $withRun = FALSE): string {

		if($cDate->empty()) {
			return '';
		}

		$h = \main\DesignUi::getTitle('h2', s("Dates"), class: 'mt-2');

		$h .= $this->getFicheRefusal($cDate->first());

		foreach($cDate as $eDate) {
			$h .= $this->getDeck($eDate, withGear: FALSE, withRun: $withRun);
		}

		return $h;

	}

	/**
	 * Pourquoi aucune date d'une formation de `Course::hasChecks()` ne propose « S'inscrire » à la
	 * personne connectée : elle l'a déjà suivie, ou aucune de ses structures ne remplit les critères
	 * que lit la base commune, et la formation dit tous ses critères. Une date déjà prise garde son badge,
	 * qui le dit seul. Les refus sont les mêmes sur toutes les dates : ceux de la formation et de la
	 * personne (`DateEnrollmentLib::fillForCourse()`).
	 */
	protected function getFicheRefusal(Date $eDate): string {

		$eCourse = $eDate['course'];
		$eDateEnrollment = $eDate['eDateEnrollment'];

		if(
			$eCourse->hasChecks() === FALSE or
			$eDateEnrollment['user']->empty()
		) {
			return '';
		}

		if($eDateEnrollment['userRefusal'] === 'followed') {
			return '<div class="util-block-info">'.s("Vous avez déjà suivi cette formation.").'</div>';
		}

		if(
			$eDateEnrollment['userRefusal'] !== NULL or
			$eCourse['cStructureEligible']->notEmpty() or
			$eCourse['cStructureRefused']->empty()
		) {
			return '';
		}

		return '<div class="util-block-info">'.CourseUi::getChecksRefusal($eCourse).'</div>';

	}

	/**
	 * Une date sous forme de pile. Sur la fiche, la pile porte les places qui restent et, à droite,
	 * l'inscription de la personne (`DateEnrollmentUi::getFicheAction()`), en porte : sous 576 px
	 * elle passe sous la date, qu'un badge long écrasait à côté d'elle ; dans l'éditeur, les
	 * inscrits par état, la roue, et la porte vers la liste des inscrits dès qu'il y en a un, annulé
	 * compris. Les comptes sont posés par `DateEnrollmentLib::fillCounts()`. Une date annulée ne
	 * compte plus rien : elle garde son bandeau et sa roue.
	 *
	 * Dans l'éditeur, une visio à venir dont le réseau a un geste à faire avant la séance prend la
	 * teinte de ce qui est à faire, une bande d'état qui nomme le geste et la porte qui y mène : le lien à poser
	 * (`Date::isLinkMissing()`), puis le lien à envoyer aux personnes confirmées
	 * (`Date::acceptSendLink()`). Les deux s'excluent. Dès qu'un lien est posé (`Date::isLinkPosed()`),
	 * une bande le montre à l'équipe, en lien vers la visio, sous la teinte de ce qui est à venir
	 * (retour du 02/10). La teinte se pose sur la pile ; quand la pile porte déjà la teinte
	 * du lien à envoyer, elle se pose sur la bande même, comme sur une `util-deck-row-state`. Un lien
	 * envoyé dit son jour dans la ligne de la date (`getLinkState()`).
	 *
	 * Dans l'éditeur, la pile entière mène à la page de la date, où se suivent ses inscrits
	 * (`util-deck-line`) : la roue, les boutons des bandes et le lien de la visio passent au-dessus et
	 * gardent leur geste. Sous 768 px, la roue se retire, et la page de la date porte la même
	 * (`getEnrolledGear()`).
	 */
	protected function getDeck(Date $eDate, bool $withGear, string $origin = '', bool $withRun = FALSE): string {

		// Le lien de la visio ne se montre qu'à qui a une place confirmée : avant, la personne n'a
		// accepté ni les engagements ni les conditions du réseau.
		$eDateEnrollmentLink = (
			$withGear === FALSE and
			$eDate['eDateEnrollment']['status'] === DateEnrollment::CONFIRMED
		) ? $eDate['eDateEnrollment'] : new DateEnrollment();

		$linkMissing = (
			$withGear and
			$eDate->isLinkMissing()
		);

		// Sur la fiche, l'encadrant de la formation (`$withRun`) lit ce que l'éditeur dit à l'équipe des
		// inscrits de chaque date et du lien à leur envoyer, et ouvre leur liste.
		$linkToSend = (
			($withGear or $withRun) and
			$eDate->acceptSendLink()
		);

		$linkPosed = (
			$withGear and
			$eDate->isLinkPosed()
		);

		$supervisorMissing = (
			$withGear and
			$eDate->isSupervisorMissing()
		);

		if($linkMissing or $linkToSend or $supervisorMissing) {
			$accent = ' util-deck-accent-todo';
		} else if($linkPosed) {
			$accent = ' util-deck-accent-info';
		} else {
			$accent = '';
		}

		$h = '<div class="util-deck'.$accent.($withGear ? ' util-deck-line' : '').' mb-1" id="learning-date-deck-'.$eDate['id'].'" data-date="'.$eDate['id'].'">';

			// Sur la fiche, la pause de la formation se lit dans sa tête (`CourseUi::getFicheAccess()`) :
			// une date ne dit que la sienne, et pas à qui y a déjà sa ligne. La clôture passe avant : elle
			// est propre à chaque date, et définitive.
			$withEnded = (
				$withGear === FALSE and
				$eDate->isEnrollmentEnded() and
				$eDate['eDateEnrollment']->isOpen() === FALSE
			);

			$withPause = (
				$withGear === FALSE and
				$withEnded === FALSE and
				$eDate['enrollmentPaused'] and
				$eDate['course']->isEnrollmentPaused() === FALSE and
				$eDate['eDateEnrollment']->isOpen() === FALSE
			);

			// La roue arrive dans son propre util-deck-aside, celui que date.v.php repeint en entier par son
			// id après la pause ou la reprise des inscriptions : un aside posé par le helper l'envelopperait
			// une seconde fois.
			if($withGear) {
				$after = $this->getGear($eDate, $origin);
			} else if($eDate['status'] === Date::PLANNED) {
				$action = new DateEnrollmentUi()->getFicheAction($eDate);
				if($withRun) {
					$action .= '<a href="'.DateEnrollmentUi::urlList($eDate).'" class="btn btn-outline-primary">'.\Asset::icon('people').' '.s("Inscrits").'</a>';
				}
				$after = ($action === '') ? '' : '<div class="util-deck-doors">'.$action.'</div>';
			} else {
				$after = '';
			}

			$h .= $this->getDeckHead($eDate, $withGear, $eDateEnrollmentLink, withExternal: ($withGear === FALSE), withEnded: $withEnded, withPause: $withPause, withViveaFull: ($withGear or $eDate['eDateEnrollment']->isOpenFarmer() === FALSE), withSupervisor: TRUE, after: $after, arrowUrl: $withGear ? DateEnrollmentUi::urlList($eDate, $origin) : NULL, withRun: $withRun);

			if($eDate['status'] === Date::CANCELED) {
				$h .= '<div class="util-deck-band util-deck-band-state">'.s("Annulée").'</div>';
			}

			// Une chose à faire porte son geste sur sa ligne, à droite (`learning-date-band-action`).
			if($linkMissing) {

				$buttons = '<a href="'.self::urlUpdate($eDate).'" class="btn btn-sm btn-light">'.\Asset::icon('link-45deg').' '.s("Poser maintenant").'</a>';

				if($eDate->assertCreateZoomMeeting()) {
					$buttons = \main\DesignUi::getActionBar($buttons, self::getZoomButton($eDate, 'btn btn-sm btn-light', \Asset::icon('camera-video').' '));
				}

				$h .= self::getBandAction(s("Lien de la visio à poser"), $buttons);

			}

			if($linkToSend) {
				$h .= self::getBandAction(s("Lien de la visio à envoyer"), '<a href="/learning/date:sendLink?id='.$eDate['id'].'" class="btn btn-sm btn-light">'.\Asset::icon('envelope').' '.s("Envoyer le lien de la visio").'</a>');
			}

			if($supervisorMissing) {
				$h .= self::getBandAction(s("Formateur à choisir"), '<a href="/learning/date:updateSupervisor?id='.$eDate['id'].'" class="btn btn-sm btn-light">'.\Asset::icon('person-plus').' '.s("Choisir le formateur").'</a>');
			}

			// L'adresse est une information : sous l'accent « à faire » d'un lien à envoyer ou d'un
			// formateur à choisir, elle reprend celui d'un lien posé, comme sur une date sans rien à faire.
			// Sa bande passe au-dessus du lien de la pile (`learning-date-link-band`) : l'adresse se
			// sélectionne pour être copiée, ce qu'une glissade sur le lien de la pile ne ferait pas.
			if($linkPosed) {
				$h .= '<div class="util-deck-band util-deck-band-state learning-date-link-band'.(($linkToSend or $supervisorMissing) ? ' util-deck-accent-info' : '').'">';
					$h .= '<a href="'.encode($eDate['link']).'" target="_blank" class="learning-date-link">'.encode($eDate['link']).'</a>';
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le calendrier, le jour, l'horaire et le lieu, et les comptes de la date quand elle se tient, et
	 * alors, dans l'éditeur, ses financeurs et son paiement en ligne à la suite de l'horaire
	 * (`getFundedBy()`) : une date
	 * annulée ne garde que son bandeau. Sur la fiche, l'adresse de l'organisme en dernière ligne
	 * (`getExternalLine()`), et la clôture (`$withEnded`) ou la pause (`$withPause`) des inscriptions
	 * là où rien d'autre ne la dit.
	 * Les places finançables prises ne se disent pas à qui en tient une (`$withViveaFull`).
	 * Qui anime la date suit le lieu sur la fiche et dans l'éditeur (`$withSupervisor`), pas dans le
	 * panneau d'inscription, qui reprend la date d'une inscription.
	 */
	protected function getDeckHead(Date $eDate, bool $withGear, DateEnrollment $eDateEnrollmentLink = new DateEnrollment(), bool $withExternal = FALSE, bool $withEnded = FALSE, bool $withPause = FALSE, bool $withViveaFull = TRUE, bool $withSupervisor = FALSE, string $after = '', ?string $arrowUrl = NULL, bool $withRun = FALSE): string {

		$line = self::getLine($eDate, $eDateEnrollmentLink);

		if(
			$withSupervisor and
			$eDate['supervisor']->notEmpty()
		) {
			$line .= ' · '.s("Animée par {value}", encode($eDate['supervisor']['name']));
		}

		if($withGear) {

			$fundedBy = ($eDate['status'] === Date::PLANNED) ? self::getFundedBy($eDate) : NULL;

			// Insécable : sur mobile, la mention passe entière à la ligne plutôt que de se couper.
			if($fundedBy !== NULL) {
				$line .= ' · <span class="util-unit">'.$fundedBy.'</span>';
			}

			// Le paiement en direct est le cas courant et ne se dit pas. Inscription sur le site de
			// l'organisme, l'offre reste en base pour la réouverture mais ne vaut plus.
			if(
				$eDate['status'] === Date::PLANNED and
				$eDate['offer'] === Date::TRAINEE and
				$eDate['course']->isExternal() === FALSE
			) {
				$line .= ' · <span class="util-unit">'.s("Paiement en ligne").'</span>';
			}

			$linkState = self::getLinkState($eDate);

			if($linkState !== NULL) {
				$line .= ' · '.$linkState;
			}

		}

		$more = '';

		if($eDate['status'] === Date::PLANNED) {

			$more .= $withGear ? $this->getEditionFigures($eDate) : $this->getFicheFigures($eDate, $withEnded, $withPause, $withViveaFull, $withRun);

			if($withExternal) {
				$more .= self::getExternalLine($eDate);
			}

		}

		return \main\DesignUi::getDeckHeadVisual(
			\util\DateUi::calendar($eDate['startAt']),
			$withGear ? $this->getEditionTitle($eDate) : self::getDays($eDate),
			$line,
			($arrowUrl === NULL) ? '' : 'chevron-right',
			more: $more,
			after: $after,
			arrowUrl: $arrowUrl,
			titleAttributes: $withGear ? ['id' => 'learning-date-title-'.$eDate['id']] : [],
			arrowAttributes: ['class' => 'util-deck-line-open']
		);

	}

	/**
	 * Inscription ouverte, l'adresse de l'organisme se lit quand même, en lien discret sous la date
	 * (lot annuaire) : la personne y trouve ce que la fiche ne dit pas. Fermée, le lien sortant prend
	 * la place de « S'inscrire », et la ligne ferait doublon.
	 */
	public static function getExternalLine(Date $eDate): string {

		$url = $eDate->getExternalUrl();

		if(
			$url === NULL or
			$eDate['course']->isExternal()
		) {
			return '';
		}

		return '<p><a href="'.encode($url).'" target="_blank">'.s("Voir sur le site de l'organisme").'</a></p>';

	}

	/**
	 * L'encadrant (`$withRun`) lit en plus les places confirmées, que `DateEnrollmentLib::fillCounts()`
	 * pose, sur les places de la date quand elle en a.
	 */
	protected function getFicheFigures(Date $eDate, bool $withEnded, bool $withPause, bool $withViveaFull, bool $withRun = FALSE): string {

		$figureAfter = '';

		if($withRun) {
			$eDate->expects(['confirmed']);
			$figureAfter = \main\DesignUi::getDeckFigure(s("Confirmés"), ($eDate['seats'] === NULL) ? (string)$eDate['confirmed'] : $eDate['confirmed'].' / '.$eDate['seats']);
		}

		return self::getPublicFigures($eDate, withConditions: TRUE, withEnded: $withEnded, withPause: $withPause, withPayment: TRUE, withViveaFull: $withViveaFull, figureAfter: $figureAfter);

	}

	/**
	 * Ce que le stagiaire lit d'une date, sur la fiche de la formation et sur la page publique du
	 * réseau : une date complète, les montants et les financeurs, ceux de la date ou à
	 * défaut de sa formation (`Date::getPrice()`). Les conditions de financement ne se lisent que sur
	 * la fiche, sous les chiffres (`$withConditions`). Le nombre de places, total ou restant, ne se
	 * montre pas au stagiaire (décidé le 2026-11-06) ; l'équipe le lit dans `getEditionFigures()`.
	 *
	 * Inscription sur le site de l'organisme (lot annuaire), pas d'état des places : l'organisme les
	 * tient chez lui. Le prix reste, c'est ce que le visiteur compare avant de partir chez l'organisme.
	 *
	 * Inscriptions closes (`$withEnded`) ou en pause (`$withPause`), un dernier chiffre le dit à la
	 * place du geste, que la date n'a plus. L'appelant le demande là où rien d'autre ne le dit, jamais
	 * à qui a déjà sa ligne. Une date close ne se dit pas complète ni sans financement : elle n'inscrit
	 * plus personne.
	 *
	 * Sur la fiche (`$withPayment`), le paiement en dernier chiffre, comme dans la tête
	 * (`CourseUi::getPaymentFigure()`) : la tête se tait quand les dates ne disent pas toutes le même
	 * prix, et chaque carte dit alors le sien (décidé le 2026-11-20). Rien quand l'inscription se fait
	 * sur le site de l'organisme, dont le geste de la carte le dit. La clôture et la pause de la date
	 * prennent sa place, comme la pause dans la tête, sauf pour qui a déjà sa ligne à la date, à qui la
	 * tête le montre aussi. La pause de la formation, que la tête dit seule, le tait de même, avec la
	 * même exception (`$eDate['eDateEnrollment']`).
	 * La confirmation d'une inscription ne le demande pas, le prix y est celui que la personne a choisi.
	 *
	 * Les places finançables prises ne se disent qu'à la personne suivante (`$withViveaFull`), pas à
	 * celle dont la ligne ouverte est finançable : son prix reste celui du public financé.
	 *
	 * L'inscription faite (`$eDateEnrollment`), le prix n'est plus que celui du statut qu'elle a
	 * choisi (`DateEnrollment::getPriceChosen()`), quand il se connaît.
	 *
	 * La réservation aux abonnés Pilotage est une condition de la fiche, dite juste sous les chiffres :
	 * la confirmation d'une inscription publique, l'autre appelant, suit une inscription déjà faite.
	 */
	public static function getPublicFigures(Date $eDate, bool $withConditions = FALSE, bool $withEnded = FALSE, bool $withPause = FALSE, bool $withPayment = FALSE, bool $withViveaFull = TRUE, DateEnrollment $eDateEnrollment = new DateEnrollment(), string $figureAfter = ''): string {

		$figures = '';

		if(
			$eDate['course']->isExternal() === FALSE and
			$eDate['seats'] !== NULL and
			$eDate->isEnrollmentEnded() === FALSE and
			$eDate->isEnrollmentPaused() === FALSE and
			$eDate->isComplete()
		) {
			$figures .= \main\DesignUi::getDeckFigure(s("Inscription"), s("Complète"));
		}

		// Les places finançables prises, le prix du public financé et les financeurs ne concernent plus
		// la personne suivante, qu'elle passe en non finançable ou sur la liste.
		$withViveaFull = (
			$withViveaFull and
			$eDate['course']->isExternal() === FALSE and
			$eDate->isEnrollmentEnded() === FALSE and
			$eDate->isEnrollmentPaused() === FALSE and
			$eDate->isViveaFull()
		);

		// La personne suivante s'inscrit sans financement : la note qui le conditionne ne la concerne plus.
		$withoutFunding = (
			$withViveaFull and
			$eDate->isComplete() === FALSE
		);

		$priceChosen = $eDateEnrollment->empty() ? NULL : $eDateEnrollment->getPriceChosen();

		if($priceChosen !== NULL) {
			$figures .= \main\DesignUi::getDeckFigure(s("Prix"), CourseUi::getChosenAmount($eDate, $priceChosen));
		} else if(
			$withoutFunding and
			$eDate->isFree() === FALSE
		) {

			if($eDate->getPrice() !== NULL) {
				$figures .= \main\DesignUi::getDeckFigure(s("Autre public"), CourseUi::getAmount($eDate->getPrice()));
			}

		} else {
			$figures .= CourseUi::getPriceFigures($eDate);
		}

		if($withEnded) {
			$figures .= CourseUi::getEndedFigure();
		} else if(
			$withPause and
			$eDate->isEnrollmentPaused()
		) {
			$figures .= CourseUi::getPausedFigure();
		} else if(
			$withPayment and
			$eDate['course']->isExternal() === FALSE and (
				$eDate['course']->isEnrollmentPaused() === FALSE or
				$eDate['eDateEnrollment']->isOpen()
			)
		) {
			$figures .= CourseUi::getPaymentFigure($eDate['course'], $eDate);
		}

		$figures .= $figureAfter;

		$h = ($figures === '') ? '' : '<div class="util-deck-figures">'.$figures.'</div>';

		if(
			$withConditions and
			$eDate['course']->hasSubscriptionCheck()
		) {
			$h .= '<p class="util-annotation">'.CourseUi::getReservedText($eDate['course']).'</p>';
		}

		// Les places VIVEA prises, la personne suivante s'inscrit encore au prix de l'autre public, sauf
		// quand la porte est la liste d'attente.
		if($withoutFunding) {

			$price = $eDate->getPrice();

			if($eDate->isWaitingForNew()) {
				$text = s("Les places financées par VIVEA sont prises.");
			} else if($price > 0.0) {
				$text = s("Les places financées par VIVEA sont prises, mais vous pouvez toujours vous inscrire en réglant {value}.", CourseUi::getAmount($price));
			} else {
				$text = s("Les places financées par VIVEA sont prises, mais vous pouvez toujours vous inscrire.");
			}

			$h .= '<div class="mt-1">'.$text.'</div>';

		}

		if(
			$withConditions and
			$withoutFunding === FALSE and
			$eDate->getFundingNote() !== NULL
		) {
			$h .= '<p class="util-annotation">'.encode($eDate->getFundingNote()).'</p>';
		}

		return $h;

	}

	/**
	 * Le remplissage, de la même forme sur toutes les dates, à venir comme passées, pour qu'elles se
	 * comparent d'un coup d'œil : les inscrits sur les places, demandes à confirmer comprises, et sur
	 * une date que VIVEA finance, d'abord leur partage entre finançables et non finançables. Les
	 * demandes à confirmer et l'attente suivent seulement quand il y en a : ce sont les deux états
	 * qui appellent un geste du réseau. Les annulées ne se comptent que sur une date qui n'a rien
	 * d'autre, où « 0 » inscrit tairait qu'elle a eu des lignes. Le prix se lit dans « Modifier la
	 * date », les financeurs sous l'horaire (`getFundedBy()`).
	 */
	public function getEditionFigures(Date $eDate): string {

		$h = '<div class="util-deck-figures" id="learning-date-figures-'.$eDate['id'].'">';

			// Sous 768 px, le partage des places entre financements se lit sur la page des inscrits, où mène le rang.
			if($eDate->hasViveaFunding()) {
				$h .= '<div class="hide-sm-down learning-date-figures-vivea">';
					$h .= \main\DesignUi::getDeckFigure(s("Finançables"), ($eDate['seatsVivea'] === NULL) ? (string)$eDate['takenVivea'] : $eDate['takenVivea'].' / '.$eDate['seatsVivea']);
					$h .= \main\DesignUi::getDeckFigure(s("Non finançables"), (string)$eDate['takenPublic']);
				$h .= '</div>';
			}

			$h .= \main\DesignUi::getDeckFigure(s("Inscrits"), ($eDate['seats'] === NULL) ? (string)$eDate['taken'] : $eDate['taken'].' / '.$eDate['seats']);

			if($eDate['requested'] > 0) {
				$h .= \main\DesignUi::getDeckFigure(s("À confirmer"), (string)$eDate['requested']);
			}

			if($eDate['waiting'] > 0) {
				$h .= \main\DesignUi::getDeckFigure(s("En attente"), (string)$eDate['waiting']);
			}

			if(
				$eDate['taken'] === 0 and
				$eDate['waiting'] === 0 and
				$eDate['canceled'] > 0
			) {
				$h .= \main\DesignUi::getDeckFigure(s("Annulées"), (string)$eDate['canceled']);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La section « Dates à animer » de Mes formations, au-dessus de « Mes inscriptions » : les dates
	 * à venir que le compte anime, une carte par date dans l'ordre du calendrier, tous réseaux mêlés,
	 * chacune nommant le sien. Rien quand le compte n'anime aucune date.
	 */
	public function getSuperviseList(\Collection $cDate): string {

		if($cDate->empty()) {
			return '';
		}

		$h = '<div id="learning-mine-supervise">';

			$h .= \main\DesignUi::getTitle('h2', s("Mes dates à animer").' '.\main\DesignUi::getCounter($cDate->count()), class: 'mt-2');

			foreach($cDate as $eDate) {
				$h .= $this->getSuperviseDeck($eDate);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une date à animer : la formation, les horaires avec le lien de la visio (`getLine()`), le réseau,
	 * les personnes confirmées sur les places, puis leur liste, toujours dépliée, puisque c'est ce que
	 * le formateur vient lire. Ni les demandes ni l'attente : il n'agit pas sur elles. Le titre ne
	 * mène à la fiche que si elle s'ouvre au formateur (`isReadable`, posé par la page), et une
	 * formation dépubliée le dit par son badge.
	 */
	protected function getSuperviseDeck(Date $eDate): string {

		$eCourse = $eDate['course'];
		$cDateEnrollment = $eDate['cDateEnrollmentConfirmed'];

		$confirmed = $cDateEnrollment->count();
		$name = encode($eCourse['name']);

		$h = '<div id="learning-mine-supervise-'.$eDate['id'].'" class="util-deck util-deck-aside-below-xs-down'.($cDateEnrollment->empty() ? '' : ' util-deck-open').' mb-1">';

			$h .= \main\DesignUi::getDeckHeadVisual(
				\util\DateUi::calendar($eDate['startAt']),
				$eCourse['isReadable'] ? '<a href="'.CourseUi::url($eCourse).'">'.$name.'</a>' : $name,
				self::getDays($eDate).' · '.self::getLine($eDate, withLink: TRUE),
				aside: ($eCourse['status'] === Course::DRAFT) ? CourseUi::getStatus($eCourse) : NULL,
				more: '<p class="util-annotation">'.encode($eCourse['community']['name']).'</p><div class="util-deck-figures">'.\main\DesignUi::getDeckFigure(s("Confirmés"), ($eDate['seats'] === NULL) ? (string)$confirmed : $confirmed.' / '.$eDate['seats']).'</div>'
			);

			if($cDateEnrollment->notEmpty()) {

				$h .= '<div class="util-deck-fold">';

					foreach($cDateEnrollment as $eDateEnrollment) {
						$h .= '<div class="util-deck-row">';
							$h .= '<span class="util-deck-row-name">'.$eDateEnrollment->getName().' <span class="util-annotation ml-1">'.DateEnrollmentUi::getStructure($eDateEnrollment).'</span></span>';
						$h .= '</div>';
					}

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La section « Dates sans formateur » de Mes formations, sous « Mes dates à animer » : les dates à
	 * venir sans formateur des formations que le compte encadre, une carte par date dans l'ordre du
	 * calendrier, tous réseaux mêlés, chacune avec « Je l'anime ». Rien quand il n'y en a aucune.
	 */
	public function getAnimateList(\Collection $cDate): string {

		if($cDate->empty()) {
			return '';
		}

		$h = '<div id="learning-mine-animate">';

			$h .= \main\DesignUi::getTitle('h2', s("Dates sans formateur").' '.\main\DesignUi::getCounter($cDate->count()), class: 'mt-2');

			foreach($cDate as $eDate) {
				$h .= $this->getAnimateDeck($eDate);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une date sans formateur : la tête de la carte d'une date à animer (`getSuperviseDeck()`), sans le
	 * lien de la visio ni les personnes confirmées, qui ne regardent que celui qui l'anime, et la porte
	 * « Je l'anime ».
	 */
	protected function getAnimateDeck(Date $eDate): string {

		$eCourse = $eDate['course'];
		$name = encode($eCourse['name']);

		$h = '<div class="util-deck util-deck-aside-below-xs-down mb-1">';

			$h .= \main\DesignUi::getDeckHeadVisual(
				\util\DateUi::calendar($eDate['startAt']),
				$eCourse['isReadable'] ? '<a href="'.CourseUi::url($eCourse).'">'.$name.'</a>' : $name,
				self::getDays($eDate).' · '.self::getLine($eDate),
				aside: ($eCourse['status'] === Course::DRAFT) ? CourseUi::getStatus($eCourse) : NULL,
				more: '<p class="util-annotation">'.encode($eCourse['community']['name']).'</p>',
				after: '<div class="util-deck-doors"><a data-ajax="/learning/date:doAnimate" post-id="'.$eDate['id'].'" class="btn btn-outline-primary" data-waiter>'.\Asset::icon('calendar-check').' '.s("Je l'anime").'</a></div>'
			);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le jour d'une date de l'éditeur, et « Fermées » en badge quand ses inscriptions sont en pause,
	 * la sienne ou celle de la formation (décidé le 2026-11-05) : repliée, la date n'a que sa tête
	 * pour le dire. La pause de la date le redessine (`date.v.php`), celle de la formation redessine
	 * la date entière. Une date close et pas encore finie le dit à la place de la pause, qui ne la
	 * rouvrirait pas, et plus discrètement : la clôture vient seule, au jour réglé, l'équipe n'a rien à
	 * y reprendre.
	 */
	public function getEditionTitle(Date $eDate): string {

		$h = self::getDays($eDate);

		if($eDate['status'] === Date::PLANNED) {

			if(
				$eDate->isPast() === FALSE and
				$eDate->isEnrollmentEnded()
			) {
				$h .= ' <span class="badge badge-neutral">'.s("Inscriptions closes").'</span>';
			} else if($eDate->isEnrollmentPaused()) {
				$h .= ' <span class="badge badge-danger">'.s("Fermées").'</span>';
			}

		}

		return $h;

	}

	/**
	 * Les financeurs d'une date de l'éditeur, ceux de la date ou à défaut de sa formation, à la suite
	 * de son horaire : « Finançable par OCAPIAT ». Rien quand VIVEA est seul, les places finançables le
	 * disent déjà dans la tête.
	 */
	protected static function getFundedBy(Date $eDate): ?string {

		$funding = $eDate->getFunding();

		if(
			$funding === NULL or
			$funding->get() === Course::VIVEA
		) {
			return NULL;
		}

		return s("Finançable par {value}", implode(', ', CourseUi::getFundingLabels($funding)));

	}

	/** Toutes les lignes de la date, annulées comprises : ce qui interdit de la supprimer. */
	protected static function countEnrolled(Date $eDate): int {
		return $eDate['requested'] + $eDate['confirmed'] + $eDate['waiting'] + $eDate['canceled'];
	}

	/** Les lignes encore ouvertes, que l'annulation de la date annule et prévient. */
	protected static function countOpen(Date $eDate): int {
		return $eDate['requested'] + $eDate['confirmed'] + $eDate['waiting'];
	}

	/**
	 * Une date de l'éditeur sous forme de pile, que la bascule de sa formation redessine entière :
	 * le geste de pause de sa roue y paraît ou s'en retire. La bascule ne poste pas l'origine de
	 * l'éditeur (`CourseUi::ORIGINS`) : les liens de la pile redessinée vers les inscrits n'en ont
	 * pas, et le retour de leur page mène à l'éditeur sans elle.
	 */
	public function getEditionDeck(Date $eDate): string {
		return $this->getDeck($eDate, withGear: TRUE);
	}

	/**
	 * Le geste qui crée la réunion Zoom de la date (`Date::acceptCreateZoomMeeting()`), en bouton de
	 * bande ou en ligne de roue, ou qui repose le lien d'une réunion déjà créée. Un lien déjà posé à
	 * la main est remplacé par celui de la réunion : le geste le demande avant de partir.
	 */
	protected static function getZoomButton(Date $eDate, string $class, string $icon = ''): string {

		if($eDate['link'] === NULL) {
			$confirm = '';
		} else if($eDate->isLinkMailed()) {
			$confirm = ' data-confirm="'.s("Le lien de la visio déjà envoyé sera remplacé par celui de la réunion Zoom, à envoyer de nouveau aux personnes confirmées. Continuer ?").'"';
		} else {
			$confirm = ' data-confirm="'.s("Le lien de la visio posé sur la date sera remplacé par celui de la réunion Zoom. Continuer ?").'"';
		}

		$label = ($eDate['zoomJoinUrl'] === NULL) ? s("Créer la réunion Zoom") : s("Poser le lien de la réunion Zoom");

		return '<a data-ajax="/learning/date:doCreateZoomMeeting" post-id="'.$eDate['id'].'" class="'.$class.'"'.$confirm.' data-waiter>'.$icon.$label.'</a>';

	}

	protected static function getBandAction(string $text, string $button): string {
		return '<div class="util-deck-band util-deck-band-state learning-date-band-action"><span>'.$text.'</span>'.$button.'</div>';
	}

	/**
	 * Les gestes sur une date, dans la colonne de droite de sa tête, que la pause de la date redessine
	 * (`date.v.php`). Une date annulée ou passée garde sa roue : modifier et annuler y restent,
	 * refusés avec leur raison. La pause se règle d'ici, date repliée comprise, et la tête la dit
	 * (`getEditionTitle()`) ; hors des dates d'inscription, ou quand la formation entière
	 * est en pause, le geste se retire. Supprimer reste possible tant que la date n'a eu aucun
	 * inscrit.
	 * Changer de formateur et modifier le paiement y restent aussi, refusés de même sur une date
	 * annulée ou passée. Le paiement n'existe que là où le catalogue s'ouvre (`Course::acceptCatalog()`) ;
	 * quand l'inscription se fait sur le site de l'organisme, il reste refusé avec sa raison
	 * (`Date::acceptUpdateOffer()`), celle d'une date annulée ou passée l'emportant.
	 *
	 * La roue s'ouvre sur ce que la page de la date sert le plus, pour l'atteindre sans elle : ses
	 * inscrits, leur export dès une ligne, comme le disque de la page (`DateEnrollmentUi::getRecordActions()`),
	 * et le lien public à copier tant que la date en a un (`publicUrl`, posé par la page).
	 *
	 * Sous 768 px, la pile mène à la page de la date, qui porte la même roue (`getEnrolledGear()`) :
	 * celle de la pile se retire.
	 */
	public function getGear(Date $eDate, string $origin = ''): string {

		$eDate->expects(['publicUrl']);

		$items = '<a href="'.DateEnrollmentUi::urlList($eDate, $origin).'" class="dropdown-item">'.s("Voir les inscrits").'</a>';

		if(self::countEnrolled($eDate) > 0) {
			$items .= '<a href="'.DateEnrollmentUi::urlExport($eDate).'" class="dropdown-item" data-ajax-download data-waiter>'.s("Exporter en CSV").'</a>';
		}

		$items .= $this->getCopyPublic($eDate['publicUrl'], 'learning-date-public-'.$eDate['id']);

		if($eDate->assertCreateZoomMeeting()) {
			$items .= self::getZoomButton($eDate, 'dropdown-item');
		}

		$items .= '<div class="dropdown-divider"></div>';
		$items .= $this->getGearItems($eDate, '');

		return '<div class="util-deck-aside hide-sm-down" id="learning-date-gear-'.$eDate['id'].'">'.\main\DesignUi::getGear($items, self::getDays($eDate)).'</div>';

	}

	/**
	 * La roue de la date au bout de sa rangée sur la page de ses inscrits, à toutes les largeurs. Elle
	 * s'ouvre sur le lien public de la date à copier, comme celle de la pile (`getGear()`), que le
	 * téléphone n'ouvre pas. La pause et la suppression y voyagent avec leur origine
	 * (`date.p.php`) : la page n'a pas la pile que la pause redessine, et une date supprimée
	 * ramène à l'onglet des dates.
	 *
	 * Le lien de la visio s'y change seul, avec le dossier partagé : c'est le seul geste de la roue
	 * ouvert à l'encadrement de la date, et le reste ne paraît qu'à qui écrit la formation
	 * (`canWrite`, posé par la page).
	 */
	public function getEnrolledGear(Date $eDate, string $publicUrl): string {

		$eDate->expects(['canWrite']);

		$items = $this->getCopyPublic($publicUrl, 'learning-date-enrolled-public-'.$eDate['id']);

		if($eDate->assertUpdateLink()) {
			$items .= '<a href="/learning/date:updateLink?id='.$eDate['id'].'" class="dropdown-item">'.s("Modifier le lien de la visio").'</a>';
		}

		if($eDate->assertCreateZoomMeeting()) {
			$items .= self::getZoomButton($eDate, 'dropdown-item');
		}

		if($eDate['canWrite']) {
			$items .= $this->getGearItems($eDate, 'inscrits');
		}

		if($items === '') {
			return '';
		}

		return \main\DesignUi::getGear($items, self::getDays($eDate));

	}

	/**
	 * Le lien public de la date à copier, tant qu'elle en a un (`DateEnrollmentLib::fillPublicUrl()`). L'écran ne
	 * l'affiche pas : `doCopy()` le lit dans un nœud caché d'identifiant `$id`, posé dans le libellé et non à côté,
	 * pour que la liste du menu ne porte que ses entrées.
	 */
	protected function getCopyPublic(string $publicUrl, string $id): string {

		if($publicUrl === '') {
			return '';
		}

		return \util\TextUi::copy('#'.$id, s("Lien copié"), s("Copier le lien public").'<span class="hide" id="'.$id.'">'.encode($publicUrl).'</span>', 'dropdown-item', FALSE);

	}

	protected function getGearItems(Date $eDate, string $origin): string {

		$postOrigin = ($origin === '') ? '' : ' post-origin="'.$origin.'"';

		if($eDate->assertUpdate()) {

			$update = '<a href="'.self::urlUpdate($eDate).'" class="dropdown-item">'.s("Modifier la date").'</a>';
			$cancel = '<a href="/learning/date:cancel?id='.$eDate['id'].'" class="dropdown-item">'.s("Annuler la date").'</a>';
			$supervisor = '<a href="/learning/date:updateSupervisor?id='.$eDate['id'].'" class="dropdown-item">'.($eDate['supervisor']->empty() ? s("Choisir le formateur") : s("Changer de formateur")).'</a>';

		} else {

			$reason = match($eDate['status']) {
				Date::CANCELED => s("La date est annulée"),
				Date::PLANNED => s("La date est passée")
			};

			$update = '<a class="dropdown-item disabled">';
				$update .= '<div class="util-item-label">'.s("Modifier la date").'</div>';
				$update .= '<div class="util-item-more">'.$reason.'</div>';
			$update .= '</a>';
			$cancel = '<a class="dropdown-item disabled">';
				$cancel .= '<div class="util-item-label">'.s("Annuler la date").'</div>';
				$cancel .= '<div class="util-item-more">'.$reason.'</div>';
			$cancel .= '</a>';
			$supervisor = '<a class="dropdown-item disabled">';
				$supervisor .= '<div class="util-item-label">'.($eDate['supervisor']->empty() ? s("Choisir le formateur") : s("Changer de formateur")).'</div>';
				$supervisor .= '<div class="util-item-more">'.$reason.'</div>';
			$supervisor .= '</a>';

		}

		$items = $update;

		// Une date passée ou annulée se duplique aussi : refaire une session tenue est le cas courant.
		if($eDate->assertWrite()) {
			$items .= '<a href="/learning/date:create?course='.$eDate['course']['id'].'&from='.$eDate['id'].($origin === '' ? '' : '&origin='.$origin).'" class="dropdown-item">'.s("Dupliquer la date").'</a>';
		}

		$items .= $supervisor;

		if($eDate->assertUpdateEnrollmentPaused()) {

			$paused = $eDate->isEnrollmentPaused();

			$items .= '<a data-ajax="/learning/date:doUpdateEnrollmentPaused" post-id="'.$eDate['id'].'" post-enrollment-paused="'.($paused ? 0 : 1).'"'.$postOrigin.' class="dropdown-item" data-waiter>'.($paused ? s("Rouvrir les inscriptions") : s("Mettre les inscriptions en pause")).'</a>';

		}

		$items .= '<div class="dropdown-divider"></div>';
		$items .= '<div class="dropdown-subtitle">'.\Asset::icon('exclamation-circle').'  '.s("Zone de danger").'  '.\Asset::icon('exclamation-circle').'</div>';
		$items .= $cancel;

		// La même règle que `DateLib::delete()`, qui refuse une date qui a eu des inscrits.
		$enrolled = self::countEnrolled($eDate);

		if($enrolled > 0) {

			$items .= '<a class="dropdown-item disabled">';
				$items .= '<div class="util-item-label">'.s("Supprimer la date").'</div>';
				$items .= '<div class="util-item-more">'.($eDate['canceled'] > 0
					? p("{value} inscription, annulées comprises", "{value} inscriptions, annulées comprises", $enrolled)
					: p("{value} inscription sur cette date", "{value} inscriptions sur cette date", $enrolled)
				).'</div>';
			$items .= '</a>';

		} else {
			$items .= '<a data-ajax="/learning/date:doDelete" post-id="'.$eDate['id'].'"'.$postOrigin.' class="dropdown-item" data-confirm="'.s("Supprimer cette date de la formation ?").'" data-waiter>'.s("Supprimer la date").'</a>';
		}

		return $items;

	}

	/**
	 * La première date de `$cDate` quand toutes disent la même chose sous `$say`, une date vide dès
	 * que l'une en dit une autre, et sur une liste vide. C'est la règle du prix d'une formation à
	 * plusieurs dates, là où il se dit une fois pour toutes : la carte de la liste publique du réseau
	 * (décidé le 2026-11-18), la tête de la fiche et la carte du catalogue (décidé le 2026-11-20). Une
	 * date à un autre prix personnalisé ou à un autre paiement en dit d'autres : le lieu n'en
	 * montre alors aucun plutôt qu'un prix faux pour l'une des dates, et chaque date dit le sien sur sa
	 * carte.
	 *
	 * `$say` rend ce que le lieu affiche d'une date, et c'est cela qui se compare, non les montants :
	 * deux dates aux montants différents peuvent dire le même prix, et l'inverse. Chaque lieu compare
	 * donc ce qu'il montre, et ils peuvent diverger. Connu et laissé : une date dont les places VIVEA
	 * sont prises retire le prix de la liste du réseau (`DatePublicUi::getSummaryPrices()`), pas de la
	 * tête de la fiche ni de la carte, qui ne disent pas les places et ne les comptent pas.
	 */
	public static function getUniform(\Collection $cDate, \Closure $say): Date {

		if($cDate->empty()) {
			return new Date();
		}

		$eDateFirst = $cDate->first();
		$said = $say($eDateFirst);

		foreach($cDate as $eDate) {

			if($say($eDate) !== $said) {
				return new Date();
			}

		}

		return $eDateFirst;

	}

	/**
	 * La prochaine date planifiée sous le titre de la carte d'une formation de réseau, que la
	 * pastille de tête annonce, et le compte des suivantes à la suite. `dates` et `dateNext` sont
	 * posées par `DateLib::fillUpcoming()`, `dateNext` vide quand aucune date n'est à venir.
	 */
	public static function getCardWhen(Course $eCourse): string {

		if($eCourse['dateNext'] === NULL) {
			return '';
		}

		$h = '<p class="learning-card-when">';
			$h .= self::getDayTime($eCourse['dateNext']);

			if($eCourse['dates'] > 1) {
				$h .= ' <span class="learning-card-more">'.p("et {value} autre date", "et {value} autres dates", $eCourse['dates'] - 1).'</span>';
			}

		$h .= '</p>';

		return $h;

	}

	/**
	 * « Jeudi 15 octobre 2026 », ou « Du mardi 17 au mercredi 18 novembre 2026 » sur deux jours.
	 * Sans l'année (`$withYear`) dans l'agenda du catalogue, dont le titre du mois la porte, sauf
	 * pour une date à cheval sur deux années, que ce titre ne dirait qu'à moitié.
	 */
	public static function getDays(Date $eDate, bool $withYear = TRUE): string {

		$start = substr($eDate['startAt'], 0, 10);
		$end = substr($eDate['endAt'], 0, 10);

		$sameMonth = (substr($start, 0, 7) === substr($end, 0, 7));
		$sameYear = (substr($start, 0, 4) === substr($end, 0, 4));

		$format = ($withYear or $sameYear === FALSE) ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH;

		if($start === $end) {
			return self::getDayName($start).' '.\util\DateUi::textual($start, $format);
		}

		if($sameMonth) {
			$from = (int)substr($start, 8, 2);
		} else if($sameYear) {
			$from = \util\DateUi::textual($start, \util\DateUi::DAY_MONTH);
		} else {
			$from = \util\DateUi::textual($start, \util\DateUi::DATE);
		}

		$from = mb_strtolower(self::getDayName($start)).' '.$from;

		return s("Du {from} au {to}", [
			'from' => $from,
			'to' => mb_strtolower(self::getDayName($end)).' '.\util\DateUi::textual($end, $format)
		]);

	}

	/**
	 * Où se tient la date, d'un mot, pour les listes qui n'ont qu'une ligne à lui donner : son lieu
	 * quand toutes ses séances sont en présentiel au même endroit, « En visio », ou « Présentiel et
	 * visio ». `NULL` pour des séances en présentiel en plusieurs lieux, que seule la pile détaille.
	 */
	public static function getWhere(Date $eDate): ?string {

		$modes = $eDate->getModes();

		if($modes === [DateSequence::REMOTE]) {
			return s("En visio");
		}

		if(count($modes) > 1) {
			return s("Présentiel et visio");
		}

		$place = $eDate->getPlace();

		return ($place === NULL) ? NULL : encode($place);

	}

	/**
	 * Où se tient une séance : son lieu, ou « En visio ». `NULL` pour une séance en présentiel
	 * sans lieu, que la reprise tire d'une date écrite avant que le lieu soit exigé : la ligne
	 * garde alors ses seules heures, comme la date le faisait.
	 */
	public static function getSequenceWhere(DateSequence $eDateSequence): ?string {

		return match($eDateSequence['mode']) {
			DateSequence::ONSITE => ($eDateSequence['place'] === NULL) ? NULL : encode($eDateSequence['place']),
			DateSequence::REMOTE => s("En visio"),
		};

	}

	/**
	 * Les séances d'une date, sauf quand toutes se tiennent aux mêmes heures et au même endroit :
	 * la première suffit alors à les dire toutes, les jours étant portés par le titre.
	 *
	 * @return DateSequence[]
	 */
	public static function getDistinctSequences(Date $eDate): array {

		$eDate->expects(['cDateSequence']);

		$sequences = $eDate['cDateSequence']->makeArray(fn(DateSequence $eDateSequence) => $eDateSequence);

		$keys = [];

		foreach($sequences as $eDateSequence) {
			$keys[substr($eDateSequence['startAt'], 11).substr($eDateSequence['endAt'], 11).$eDateSequence['mode'].$eDateSequence['place']] = TRUE;
		}

		return (count($keys) === 1) ? [reset($sequences)] : $sequences;

	}

	/**
	 * « 14:00 à 16:30 · En visio », ou le lieu, une ligne par jour (`getSequenceGroups()`), le jour
	 * devant quand la date en couvre plusieurs ; des séances identiques n'en font qu'une. Une séance en
	 * visio à venir porte son lien quand la personne l'a reçu (`DateEnrollment::isLinkMailed()`), ou
	 * dit, une seule fois, qu'il lui sera envoyé tant qu'elle l'attend ; une visio annulée ne mène
	 * nulle part. Sur une date qui a une réunion Zoom, la ligne dit une seule fois que son lien
	 * personnel lui est parti par e-mail, sans montrer le lien de la date (`Date::getTraineeLink()`).
	 *
	 * Le formateur qui anime la date (`$withLink`) lit le lien dès que le réseau l'a posé, envoyé ou
	 * non aux personnes confirmées : il anime, il n'a pas à l'attendre. Tant qu'il manque, la ligne
	 * le dit, une seule fois.
	 */
	public static function getLine(Date $eDate, DateEnrollment $eDateEnrollment = new DateEnrollment(), bool $withLink = FALSE): string {
		return implode('<br/>', self::getLines($eDate, $eDateEnrollment, $withLink));
	}

	/**
	 * Les séances de `getDistinctSequences()`, réunies par jour quand elles s'y tiennent toutes au
	 * même endroit, pour que le lieu ne se répète pas d'une séance à l'autre. Un jour dont les séances
	 * changent de lieu ou de mode les garde chacune à part, pour dire où se tient chacune.
	 *
	 * @return DateSequence[][]
	 */
	public static function getSequenceGroups(Date $eDate): array {

		$days = [];

		foreach(self::getDistinctSequences($eDate) as $eDateSequence) {
			$days[$eDateSequence->getDay()][] = $eDateSequence;
		}

		$groups = [];

		foreach($days as $sequences) {

			$places = array_unique(array_map(fn(DateSequence $eDateSequence) => $eDateSequence['mode'].$eDateSequence['place'], $sequences));

			if(count($places) === 1) {
				$groups[] = $sequences;
			} else {
				foreach($sequences as $eDateSequence) {
					$groups[] = [$eDateSequence];
				}
			}

		}

		return $groups;

	}

	/**
	 * Les lignes de `getLine()`, une par groupe de séances (`getSequenceGroups()`), pour qui les pose
	 * chacune dans sa rangée. Le lien de la visio appartient à la date et non à la séance : un groupe
	 * en visio le porte comme une séance seule.
	 *
	 * @return string[]
	 */
	public static function getLines(Date $eDate, DateEnrollment $eDateEnrollment = new DateEnrollment(), bool $withLink = FALSE): array {

		$groups = self::getSequenceGroups($eDate);

		$withDay = (
			count($groups) > 1 and
			$eDate->countDays() > 1
		);

		$linkMailed = (
			$eDateEnrollment->notEmpty() and
			$eDateEnrollment->isLinkMailed() and
			$eDate['status'] === Date::PLANNED
		);

		$linkPosed = (
			$withLink and
			$eDate->isLinkPosed()
		);

		$linkMissing = (
			$withLink and
			$eDate->isLinkMissing()
		);

		$linkAwaited = (
			$eDateEnrollment->notEmpty() and
			$eDateEnrollment->isLinkAwaited()
		);

		$awaited = ($linkAwaited and $eDateEnrollment['vivea'] === DateEnrollment::FARMER)
			? s("En visio, le lien vous sera envoyé par e-mail une fois votre inscription validée dans VIVEA")
			: s("En visio, le lien vous sera envoyé par e-mail avant la séance");

		$lines = [];

		foreach($groups as $sequences) {

			$eDateSequence = $sequences[0];

			$where = self::getSequenceWhere($eDateSequence);

			if($eDateSequence['mode'] === DateSequence::REMOTE) {

				if($linkPosed) {
					$where = '<a href="'.encode($eDate['link']).'" target="_blank">'.$where.' '.\Asset::icon('box-arrow-up-right').'</a>';
				} else if($linkMailed) {

					if($eDate->getTraineeLink() !== NULL) {
						$where = '<a href="'.encode($eDate->getTraineeLink()).'" target="_blank">'.$where.' '.\Asset::icon('box-arrow-up-right').'</a>';
					} else {
						$where = s("En visio, votre lien personnel vous a été envoyé par e-mail");
						$linkMailed = FALSE;
					}

				} else if($linkAwaited) {
					$where = $awaited;
					$linkAwaited = FALSE;
				} else if($linkMissing) {
					$where = s("En visio, le réseau n'a pas encore posé le lien");
					$linkMissing = FALSE;
				}

			}

			$hours = self::getHoursList($sequences);

			$line = ($where === NULL) ? $hours : $hours.' · '.$where;

			if($withDay) {
				$line = self::getShortDay($eDateSequence->getDay()).' · '.$line;
			}

			$lines[] = $line;

		}

		return $lines;

	}

	/**
	 * Quand le lien d'une visio planifiée à venir est parti, pour le réseau, à la suite de la ligne de
	 * la date dans l'éditeur : « Lien envoyé le 14 octobre ». Rien tant qu'il n'est pas envoyé, la
	 * pile le disant par ses bandes (à poser, à envoyer, le lien lui-même), ni sur une date finie ou
	 * annulée, qui n'attend plus rien.
	 */
	public static function getLinkState(Date $eDate): ?string {

		if(
			$eDate->hasMode(DateSequence::REMOTE) === FALSE or
			$eDate['status'] !== Date::PLANNED or
			$eDate->isPast()
		) {
			return NULL;
		}

		if($eDate->isLinkMailed()) {

			$day = \util\DateUi::textual($eDate['linkMailedAt'], \util\DateUi::DAY_MONTH);

			return ($eDate['linkRecipients'] > 0)
				? s("Lien envoyé à une partie des inscrits le {value}", $day)
				: s("Lien envoyé le {value}", $day);

		}

		return NULL;

	}

	/**
	 * La phrase sous l'engagement de présence, qui dit ce à quoi la personne s'engage :
	 * « Samedi 7 et dimanche 8 novembre, de 09:30 à 17:00, Salle des fêtes, Crest. », sans le lieu
	 * en visio, que la case nomme déjà. Sans l'année, que la personne vient de lire : sur l'écran
	 * d'où elle vient (carte de la liste, fiche de la date ou fiche de la formation), ou sur la date
	 * au-dessus de la page d'une inscription par son jeton. Des séances qui diffèrent par leurs
	 * heures ou leur lieu se disent une phrase chacune, la visio nommée.
	 */
	public static function getCommitmentLine(Date $eDate): string {

		$sequences = self::getDistinctSequences($eDate);

		if(count($sequences) > 1) {

			$lines = [];

			foreach($sequences as $eDateSequence) {

				$where = self::getCommitmentWhere($eDateSequence);

				$lines[] = self::getDayName($eDateSequence->getDay()).' '.\util\DateUi::textual($eDateSequence->getDay(), \util\DateUi::DAY_MONTH).', '.self::getCommitmentHours($eDateSequence).(($where === NULL) ? '' : ', '.$where).'.';

			}

			return implode('<br/>', $lines);

		}

		$eDateSequence = $sequences[0];

		$days = $eDate->getDays();

		$start = $days[0];
		$end = $days[count($days) - 1];

		$startDay = self::getDayName($start).' '.\util\DateUi::textual($start, \util\DateUi::DAY_MONTH);

		if($start === $end) {
			$days = $startDay;
		} else {

			// Le mois ne se dit qu'une fois quand les deux jours le partagent : « Samedi 7 et dimanche 8 novembre ».
			$startNumber = (int)substr($start, 8, 2);
			$from = (substr($start, 0, 7) === substr($end, 0, 7))
				? self::getDayName($start).' '.(($startNumber === 1) ? s("1er") : $startNumber)
				: $startDay;
			$to = mb_strtolower(self::getDayName($end)).' '.\util\DateUi::textual($end, \util\DateUi::DAY_MONTH);

			$days = match(count($days)) {
				2 => s("{from} et {to}", ['from' => $from, 'to' => $to]),
				default => s("Du {from} au {to}", ['from' => mb_strtolower($from), 'to' => $to]),
			};

		}

		$hours = self::getCommitmentHours($eDateSequence);

		// Une date qui se tient tout entière en visio ne le redit pas : la phrase s'arrête aux heures.
		$where = ($eDateSequence['mode'] === DateSequence::ONSITE) ? self::getCommitmentWhere($eDateSequence) : NULL;

		return $days.', '.$hours.(($where === NULL) ? '' : ', '.$where).'.';

	}

	/**
	 * Où se tient une séance, dans le cours d'une phrase : son lieu, ou « en visio ». `NULL` pour une
	 * séance en présentiel sans lieu (cf. `getSequenceWhere()`), dont la phrase s'arrête aux heures.
	 */
	public static function getCommitmentWhere(DateSequence $eDateSequence): ?string {

		return match($eDateSequence['mode']) {
			DateSequence::ONSITE => ($eDateSequence['place'] === NULL) ? NULL : encode($eDateSequence['place']),
			DateSequence::REMOTE => s("en visio"),
		};

	}

	/** « de 09:30 à 17:00 » */
	protected static function getCommitmentHours(DateSequence $eDateSequence): string {

		return s("de {start} à {end}", [
			'start' => \util\DateUi::textual($eDateSequence['startAt'], \util\DateUi::TIME_HOUR_MINUTE),
			'end' => \util\DateUi::textual($eDateSequence['endAt'], \util\DateUi::TIME_HOUR_MINUTE)
		]);

	}

	/** « Jeudi 15 octobre à 14:00 », sous le titre des cartes. */
	protected static function getDayTime(string $datetime): string {

		return s("{day} à {time}", [
			'day' => self::getDayName($datetime).' '.\util\DateUi::textual($datetime, \util\DateUi::DAY_MONTH),
			'time' => \util\DateUi::textual($datetime, \util\DateUi::TIME_HOUR_MINUTE)
		]);

	}

	/**
	 * « Lundi 9 », le jour d'une séance devant sa ligne, le mois étant dans le titre de la date.
	 */
	public static function getShortDay(string $date): string {

		$number = (int)substr($date, 8, 2);

		return self::getDayName($date).' '.(($number === 1) ? s("1er") : $number);

	}

	/**
	 * « 09:30 à 17:00 »
	 */
	public static function getHours(DateSequence $eDateSequence): string {

		return s("{start} à {end}", [
			'start' => \util\DateUi::textual($eDateSequence['startAt'], \util\DateUi::TIME_HOUR_MINUTE),
			'end' => \util\DateUi::textual($eDateSequence['endAt'], \util\DateUi::TIME_HOUR_MINUTE)
		]);

	}

	/**
	 * « 08:30 à 12:00 et 13:00 à 16:30 », les heures des séances d'un même jour.
	 *
	 * @param DateSequence[] $sequences
	 */
	public static function getHoursList(array $sequences): string {

		$hours = array_map(fn(DateSequence $eDateSequence) => self::getHours($eDateSequence), $sequences);

		$last = array_pop($hours);

		return ($hours === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $hours), 'last' => $last]);

	}

	public static function getDayName(string $date): string {
		return \util\DateUi::getDayName((int)date('N', strtotime($date)));
	}

	public function create(Date $eDate): \Panel {
		return $this->getPanel($eDate, '/learning/date:doCreate', s("Ajouter une date"), s("Ajouter la date"));
	}

	/**
	 * L'ajout prérempli d'après une autre date de la formation (`DateLib::prepareDuplicate()`), que le
	 * sous-titre désigne par ses jours.
	 */
	public function duplicate(Date $eDate): \Panel {
		return $this->getPanel($eDate, '/learning/date:doCreate', s("Dupliquer la date"), s("Ajouter la date"), ' · '.self::getDays($eDate['eDateSource']));
	}

	/**
	 * `$origin`, posé par la page entière seule, voyage par l'enregistrement.
	 */
	public function update(Date $eDate, string $origin = ''): \Panel {
		return $this->getPanel($eDate, '/learning/date:doUpdate', s("Modifier la date"), s("Enregistrer"), origin: $origin);
	}

	protected function getPanel(Date $eDate, string $action, string $title, string $submit, string $subTitleMore = '', string $origin = ''): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax($action);

			if($eDate->exists()) {

				$h .= $form->hidden('id', $eDate);

				if($origin !== '') {
					$h .= $form->hidden('origin', $origin);
				}

				$eDateSource = new Date();

			} else {
				$h .= $form->hidden('course', $eDate['course']);
				$eDateSource = $eDate['eDateSource'];
			}

			if($eDateSource->notEmpty()) {
				$h .= $form->hidden('from', $eDateSource);
				$h .= $form->hidden('origin', GET('origin'));
			}

			// Les sections reprennent celles de la modification d'un produit (`ProductUi::getFieldDescription()`).
			// Le lien de la visio et le dossier partagé restent avec les séances, dont ils suivent le mode
			// (`LearningDate.updateLink()`) : ailleurs, une date en présentiel montrerait un titre sans champ.
			$h .= '<h3>'.s("Déroulement").'</h3>';
			$h .= '<div class="util-block">';
				$h .= $this->getFieldsSequences($form, $eDate, $eDateSource->empty() ? '' : $this->getDuplicateLinks($form, $eDateSource));
				if($eDateSource->notEmpty()) {
					// Le formateur de la date copiée, s'il est encore proposé à une date neuve.
					if($eDate['supervisor']->notEmpty()) {
						$h .= $form->dynamicGroup($eDate, 'supervisor');
					}
				}
			$h .= '</div>';

			// Les places finançables et la liste d'attente suivent le financement que la date lit, celui de
			// la formation sur non : elles restent hors du bloc que masque le oui / non, où la liste
			// d'attente, oui / non elle aussi, le fermerait sur son propre non.
			$h .= '<br/>';
			$h .= '<h3>'.s("Inscriptions").'</h3>';
			$h .= '<div class="util-block">';
				$h .= $form->dynamicGroups($eDate, ['seats', 'seatsVivea', 'waitingList']);
				// Seulement dans le panneau : le parcours de création ne connaît pas encore le réglage de
				// l'inscription, qui se pose depuis l'onglet Organisation (lot annuaire).
				$h .= $form->dynamicGroup($eDate, $eDate->requiresExternalUrl() ? 'externalUrl*' : 'externalUrl');
			$h .= '</div>';

			$h .= '<br/>';
			$h .= '<h3>'.s("Prix et financements").'</h3>';
			$h .= '<div class="util-block field-toggle-wrapper">';
				$h .= $form->dynamicGroup($eDate, 'priceCustom');
				$h .= $this->getPriceRubrics($form, $eDate);
			$h .= '</div>';

			$h .= $form->group(
				content: $form->submit($submit)
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-date',
			title: $title,
			subTitle: CourseUi::getTypeBadge($eDate['course'], picto: TRUE).encode($eDate['course']['name']).$subTitleMore,
			body: $h
		);

	}

	/**
	 * Un cadre par stagiaire, nommé par qui paie (décidé le 2026-12-03) : le prix du stagiaire qui paie
	 * lui-même avec la façon dont il le paie, puis le prix et les financements du stagiaire financé.
	 * Les champs s'ouvrent sur oui (`field-toggle`) ; sur non, les valeurs de la formation que la date
	 * suit se lisent à leur place (`LearningDate.changePriceCustom()`). Le paiement ne dépend pas du
	 * oui / non et reste ouvert dans les deux états. À la création, il ne se choisit pas :
	 * `DateLib::create()` le décide d'après le prix que la date lit.
	 *
	 * Chaque cadre range ses champs dans un bloc : la légende flotte, et form.css ne la dégage que
	 * devant l'élément qui la suit, quand le premier champ d'ici est toujours masqué dans un des deux
	 * états.
	 */
	protected function getPriceRubrics(\util\FormUi $form, Date $eDate): string {

		$eCourse = $eDate['course'];

		$toggle = function(\PropertyDescriber $d) {
			$d->group = ['class' => 'field-toggle'];
		};

		$toggleAsPrice = function(\PropertyDescriber $d) use($toggle) {
			$toggle($d);
			$d->label = s("Prix");
		};

		$inherited = fn(string $label, string $value): string => $form->group($label, $value, [
			'data-price-custom' => '0',
			'class' => $eDate['priceCustom'] ? 'hide' : ''
		]);

		$price = fn(?float $value): string => ($value === NULL)
			? '<span class="util-empty">'.s("Non renseigné").'</span>'
			: '<b>'.(($value === 0.0) ? CourseUi::getFreeLabel($eCourse) : \util\TextUi::money($value)).'</b>';

		$trainee = $form->dynamicGroup($eDate, 'price', $toggleAsPrice);
		$trainee .= $inherited(s("Prix"), $price($eCourse['price']));

		if(
			$eDate->exists() and
			$eDate->hasOfferChoice()
		) {
			$trainee .= $form->dynamicGroup($eDate, $eDate->acceptUpdateOffer() ? 'offer*' : 'offer', function(\PropertyDescriber $d) {
				$d->label = s("Paiement");
			});
		}

		$funded = $form->dynamicGroup($eDate, 'priceFunded', $toggleAsPrice);
		$funded .= $form->dynamicGroups($eDate, ['funding', 'fundingNote'], ['funding' => $toggle, 'fundingNote' => $toggle]);
		$funded .= $inherited(s("Prix"), $price($eCourse['priceFunded']));

		if($eCourse['funding'] !== NULL) {
			$funded .= $inherited(s("Financements possibles"), implode(', ', CourseUi::getFundingLabels($eCourse['funding'])));
		}

		if($eCourse['fundingNote'] !== NULL) {
			$funded .= $inherited(s("Conditions"), encode($eCourse['fundingNote']));
		}

		$h = $form->rubricFieldset(s("Stagiaire qui paie lui-même"), '<div>'.$trainee.'</div>');
		$h .= $form->rubricFieldset(s("Stagiaire financé"), '<div>'.$funded.'</div>');

		return $h;

	}

	/**
	 * Les prix, les financeurs et les conditions de la formation, une ligne chacun. Les prix se nomment
	 * comme les cadres du panneau, par qui paie, quand les e-mails parlent encore de public
	 * (`CourseUi::getPriceAmounts()`).
	 */
	protected static function getCourseValues(Course $eCourse): string {

		$lines = [];

		if($eCourse->isFree()) {
			$lines[] = CourseUi::getFreeLabel($eCourse);
		} else {

			$amounts = [];

			if($eCourse['priceFunded'] !== NULL) {
				$amounts[] = s("{value} pour le stagiaire financé", CourseUi::getAmount($eCourse['priceFunded']));
			}

			if($eCourse['price'] !== NULL) {
				$amounts[] = s("{value} pour le stagiaire qui paie lui-même", CourseUi::getAmount($eCourse['price']));
			}

			if($amounts !== []) {
				$lines[] = implode(' · ', $amounts);
			}

		}

		if($eCourse['funding'] !== NULL) {
			$lines[] = s("Finançable par {value}", implode(', ', CourseUi::getFundingLabels($eCourse['funding'])));
		}

		if($eCourse['fundingNote'] !== NULL) {
			$lines[] = encode($eCourse['fundingNote']);
		}

		return ($lines === []) ? s("La formation n'a encore ni prix ni financeur.") : implode('<br/>', $lines);

	}

	/**
	 * La case qui reprend les liens de la date copiée, juste au-dessus d'eux, absente quand elle n'en a
	 * aucun : ils désignent la session copiée, et ne se reprennent que sur demande. Elle ne fait que
	 * remplir ou vider les champs (`LearningDate.copyLinks()`) : ce qui s'écrit est ce qu'ils postent.
	 * L'adresse de la réunion Zoom de la date copiée ne se reprend pas (`Date::link.zoomCopied`).
	 */
	protected function getDuplicateLinks(\util\FormUi $form, Date $eDateSource): string {

		$eDateSource->expects(['zoomJoinUrl']);

		// Un champ dont la date copiée n'a pas de valeur reste à la main : la case ne le vide pas.
		$links = array_filter([
			'data-link' => ($eDateSource['link'] === $eDateSource['zoomJoinUrl']) ? NULL : $eDateSource['link'],
			'data-shared-folder-url' => $eDateSource['sharedFolderUrl'],
			'data-external-url' => $eDateSource['externalUrl'],
		], fn($value) => $value !== NULL);

		if($links === []) {
			return '';
		}

		$attributes = $links + [
			'onchange' => 'LearningDate.copyLinks(this)',
			'callbackLabel' => fn($input) => $input.' '.s("Reprendre les liens de la date copiée"),
		];

		$info = ($eDateSource['zoomJoinUrl'] !== NULL and $eDateSource['link'] === $eDateSource['zoomJoinUrl'])
			? s("Dossier partagé et site de l'organisme. Le lien de la réunion Zoom reste à la date copiée, et cette date aura la sienne.")
			: s("Lien de la visio, dossier partagé et site de l'organisme.");

		return $form->group(
			content: $form->checkbox('links', '1', $attributes).\util\FormUi::info($info)
		);

	}

	/**
	 * Les champs d'une date, que le panneau et l'étape « La première date » du parcours de création
	 * (`CourseStartUi`) partagent : les séances, chacune avec son lieu en présentiel, puis un seul lien
	 * pour toutes les séances en visio, qui peut attendre que la réunion soit créée.
	 */
	public function getFields(\util\FormUi $form, Date $eDate): string {

		return $this->getFieldsSequences($form, $eDate).$form->dynamicGroup($eDate, 'seats');

	}

	protected function getFieldsSequences(\util\FormUi $form, Date $eDate, string $links = ''): string {

		return $form->dynamicGroup($eDate, 'sequences*').$this->getSequencesPast($form).$links.$form->dynamicGroups($eDate, ['link', 'sharedFolderUrl', 'minutes']);

	}

	/**
	 * Sous les séances, l'avertissement qu'un jour passé appelle, sans refus : saisir une date déjà
	 * tenue sert à la pointer et à la clôturer, mais une fois ajoutée elle ne se modifie ni ne
	 * s'annule plus (`Date::acceptUpdate()`). `LearningDate.updatePast()` le montre ou le cache au
	 * rendu puis à chaque saisie d'un jour, contre le jour du serveur (`data-sequences-past`),
	 * l'horloge du poste pouvant différer de la sienne.
	 */
	protected function getSequencesPast(\util\FormUi $form): string {

		return $form->group(
			content: \main\DesignUi::getCallout('warning', s("Vous ne pourrez plus modifier ni annuler une date passée une fois ajoutée."), attributes: ['data-sequences-past' => \Clock::date(), 'onrender' => 'LearningDate.updatePast(this)']),
			attributes: ['data-wrapper' => 'sequences-past', 'class' => 'hide']
		);

	}

	/**
	 * Choisir qui anime la date parmi les encadrants de sa formation, ou n'en garder aucun.
	 */
	public function updateSupervisor(Date $eDate): \Panel {

		// Le formateur d'une date se choisit parmi les encadrants de la formation : sans eux, le panneau
		// mène à leur ajout.
		if($eDate['cStaffChoice']->empty()) {

			$h = \main\DesignUi::getBlockEmpty(
				s("Aucun encadrant"),
				buttons: '<a href="/learning/staff:create?course='.$eDate['course']['id'].'" class="btn btn-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter un encadrant").'</a>'
			);

		} else {

			$form = new \util\FormUi();

			$h = $form->openAjax('/learning/date:doUpdateSupervisor');

				$h .= $form->hidden('id', $eDate);
				$h .= $form->dynamicGroup($eDate, 'supervisor');
				$h .= $form->group(content: $form->submit(s("Enregistrer")));

			$h .= $form->close();

		}

		return new \Panel(
			id: 'panel-learning-date-supervisor',
			title: $eDate['supervisor']->empty() ? s("Choisir le formateur") : s("Changer de formateur"),
			subTitle: CourseUi::getTypeBadge($eDate['course'], picto: TRUE).encode($eDate['course']['name']).' · '.self::getDays($eDate),
			body: $h
		);

	}

	/**
	 * Le lien de la visio et le dossier partagé seuls, pour l'encadrement de la date, que le reste du
	 * formulaire de la date ne regarde pas.
	 */
	public function updateLink(Date $eDate): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/date:doUpdateLink');

			$h .= $form->hidden('id', $eDate);

			$h .= $form->dynamicGroups($eDate, ['link', 'sharedFolderUrl']);

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-date-link-update',
			title: s("Lien de la visio"),
			subTitle: self::getDays($eDate).' · '.encode($eDate['course']['name']),
			body: $h
		);

	}

	/**
	 * Annuler garde la date écrite, marquée annulée, là où supprimer l'efface : le panneau dit ce
	 * qui change pour les fermes du réseau, et que le geste ne se défait pas. Les deux premières
	 * lignes ne paraissent que si des inscriptions sont encore ouvertes (`fillCounts()` posé par la
	 * page), la troisième que si l'une d'elles perd l'accès aux leçons (`losesLessons`, posé par la
	 * page par `DateEnrollmentLib::fillLosesLessonsByDate()`). L'e-mail qui partira suit les boutons
	 * (`$mail`, `getSend()`).
	 */
	public function cancel(Date $eDate, array $mail, string $origin = ''): \Panel {

		$lines = [];

		$open = self::countOpen($eDate);

		if($open > 0) {
			$lines[] = ['icon' => 'envelope', 'text' => p("La personne qui a demandé une place reçoit un e-mail qui annonce l'annulation.", "Les {value} personnes qui ont demandé une place reçoivent un e-mail qui annonce l'annulation.", $open)];
			$lines[] = ['icon' => 'x-circle', 'text' => p("L'inscription encore ouverte à cette date passe à « Annulée ». La liste reste lisible et s'exporte encore.", "Les {value} inscriptions encore ouvertes à cette date passent à « Annulée ». Leur liste reste lisible et s'exporte encore.", $open)];
		}

		if($eDate['losesLessons']) {
			$lines[] = ['icon' => 'journal-x', 'text' => s("Les stagiaires qui n'ont pas d'autre accès à la formation ne voient plus ses leçons.")];
		}

		$lines[] = ['icon' => 'eye', 'text' => s("La date reste sur la fiche de la formation, marquée annulée.")];
		$lines[] = ['icon' => 'calendar-x', 'text' => s("Elle ne compte plus parmi les dates à venir, et la carte de la formation ne l'annonce plus.")];
		$lines[] = ['icon' => 'lock', 'text' => s("Elle ne se modifie plus.")];

		$body = \main\DesignUi::getWeigh(
			'info',
			'calendar-x',
			self::getDays($eDate),
			self::getLine($eDate),
			$lines,
			[
				s("Les autres dates de la formation et leurs inscrits ne changent pas."),
				s("La progression des stagiaires est conservée."),
			],
			FALSE
		);

		[$customize, $test] = self::getSendButtons($eDate, DateEnrollment::CUSTOMIZE_DATE_CANCELED, $mail);

		$body .= '<div class="flex-buttons">';
			$body .= '<a data-ajax="/learning/date:doCancel" post-id="'.$eDate['id'].'"'.($origin === '' ? '' : ' post-origin="'.$origin.'"').' class="btn btn-primary" data-waiter>'.s("Annuler la date").'</a>';
			$body .= '<a onclick="Lime.Panel.closeLast()" class="btn btn-outline-primary">'.s("Garder la date").'</a>';
			$body .= MailTemplateUi::hasPreview($mail) ? '' : $test;
		$body .= '</div>';

		$body .= MailTemplateUi::getSend($customize, $test, $mail);

		return new \Panel(
			id: 'panel-learning-date-cancel',
			title: s("Annuler la date ?"),
			subTitle: encode($eDate['course']['name']),
			body: $body
		);

	}

	/**
	 * La confirmation de l'envoi du lien de la visio, depuis la carte de la date : le geste envoie
	 * un e-mail à chaque personne confirmée qui a une adresse (`linkRecipients`, posé par la page),
	 * que le panneau chiffre, et dit ce qui arrive ensuite au lien. Le nombre n'est pas celui des
	 * confirmées, un compte fermé gardant sa place sans rien recevoir : la phrase ne dit donc pas
	 * « les ». Sur une date que VIVEA finance, le panneau devient une liste à cocher. Les invités de
	 * la formation qui attendent leur lien Zoom (`linkGuests`) le reçoivent au même geste, et la
	 * phrase les compte à part. L'e-mail qui partira suit les boutons (`$mail`, `getSend()`).
	 */
	public function sendLink(Date $eDate, array $mail, string $origin = ''): \Panel {

		$eDate->expects(['linkRecipients', 'linkGuests', 'zoomJoinUrl']);

		[$customize, $test] = self::getSendButtons($eDate, DateEnrollment::CUSTOMIZE_LINKED, $mail);

		if($eDate->hasViveaFunding()) {
			return $this->sendLinkVivea($eDate, $mail, $customize, $test, $origin);
		}

		// Sur une date qui a une réunion Zoom, chaque lien personnel se crée chez Zoom à l'envoi, et une
		// confirmation ne le porte pas (`DateEnrollmentLib::prepareLinkMailed()`). Une phrase par
		// ligne, pour que chaque public se lise avec son nombre.
		if($eDate['zoomJoinUrl'] !== NULL) {
			$text = implode('<br/>', array_filter([
				($eDate['linkRecipients'] > 0) ? p(
					"<b>Une personne confirmée</b> reçoit un e-mail avec son lien personnel de la réunion Zoom.",
					"<b>{value} personnes confirmées</b> reçoivent un e-mail avec leur lien personnel de la réunion Zoom.",
					$eDate['linkRecipients']
				) : '',
				self::getLinkGuests($eDate),
				s("Les personnes confirmées plus tard reçoivent le leur au prochain envoi.")
			]));
		} else {
			$text = p(
				"Une personne confirmée reçoit un e-mail avec le lien de la visio, qui s'affiche ensuite sur la fiche de la formation.",
				"{value} personnes confirmées reçoivent un e-mail avec le lien de la visio, qui s'affiche ensuite sur la fiche de la formation.",
				$eDate['linkRecipients']
			).' '.s("Les personnes confirmées plus tard le reçoivent avec leur confirmation.");
		}

		$panel = \main\DesignUi::getConfirmPanel(
			'panel-learning-date-link',
			s("Envoyer le lien de la visio"),
			self::getDays($eDate).' · '.encode($eDate['course']['name']),
			$text,
			'<a data-ajax="/learning/date:doSendLink" post-id="'.$eDate['id'].'"'.($origin === '' ? '' : ' post-origin="'.$origin.'"').' class="btn btn-primary" data-waiter>'.\Asset::icon('envelope').' '.s("Envoyer le lien de la visio").'</a>'.(MailTemplateUi::hasPreview($mail) ? '' : $test)
		);

		$panel->body .= MailTemplateUi::getSend($customize, $test, $mail);

		return $panel;

	}

	/**
	 * La phrase qui compte les invités de la formation à qui l'envoi donne leur lien Zoom, vide sans
	 * invité qui l'attend. Sur une date VIVEA, les personnes cochées peuvent manquer : la phrase dit
	 * « aussi » dès qu'une personne confirmée attend le lien.
	 */
	private static function getLinkGuests(Date $eDate): string {

		if($eDate['linkGuests'] === 0) {
			return '';
		}

		if($eDate['linkRecipients'] > 0) {
			return p(
				"<b>Un invité</b> de la formation reçoit aussi un e-mail avec son lien personnel.",
				"<b>{value} invités</b> de la formation reçoivent aussi un e-mail avec leur lien personnel.",
				$eDate['linkGuests']
			);
		}

		return p(
			"<b>Un invité</b> de la formation reçoit un e-mail avec son lien personnel de la réunion Zoom.",
			"<b>{value} invités</b> de la formation reçoivent un e-mail avec leur lien personnel de la réunion Zoom.",
			$eDate['linkGuests']
		);

	}

	/**
	 * « Personnaliser l'e-mail » et « Envoyer un e-mail de test » d'un panneau de la date qui écrit
	 * aux inscrits. Sans personne à qui écrire, ni l'un ni l'autre : le geste n'envoie rien.
	 *
	 * @return array{0: string, 1: string}
	 */
	public static function getSendButtons(Date $eDate, string $type, array $mail): array {

		if($mail === []) {
			return ['', ''];
		}

		return [
			MailTemplateUi::getCustomizeButton($eDate['course']['community'], $type, $eDate['id']),
			MailTemplateUi::getTestButton('/learning/date:doTestMail', ['id' => $eDate['id'], 'type' => $type])
		];

	}

	/**
	 * Le pointage à l'envoi : toutes les personnes sont cochées, l'équipe décoche celles que VIVEA n'a
	 * pas validées. Les personnes bloquées se lisent dessous, sans case : le blocage se lève depuis
	 * leur suivi VIVEA, jamais à l'envoi. L'e-mail suit la liste, le bouton reste au pied.
	 */
	protected function sendLinkVivea(Date $eDate, array $mail, string $customize, string $test, string $origin): \Panel {

		$eDate->expects(['cDateEnrollmentRecipient', 'cDateEnrollmentBlocked']);

		$form = new \util\FormUi(['columns' => 1]);

		$values = [];

		foreach($eDate['cDateEnrollmentRecipient'] as $eDateEnrollment) {
			$values[$eDateEnrollment['id']] = \util\FormUi::radioOption(
				$eDateEnrollment->getName(),
				implode(' ', array_filter([DateEnrollmentUi::getViveaBadges($eDateEnrollment), DateEnrollmentUi::getViveaReason($eDateEnrollment)], fn(string $fact) => $fact !== ''))
			);
		}

		$h = $form->openAjax('/learning/date:doSendLink', ['id' => 'learning-date-link']);

			$h .= $form->hidden('id', $eDate);

			if($origin !== '') {
				$h .= $form->hidden('origin', $origin);
			}

			if($values !== []) {
				$h .= $form->group(content: $form->checkboxes('dateEnrollments[]', $values, array_keys($values), attributes: ['all' => FALSE]));
			}

			if($eDate['linkGuests'] > 0) {
				$h .= '<p>'.self::getLinkGuests($eDate).'</p>';
			}

			if($eDate['cDateEnrollmentBlocked']->notEmpty()) {

				$h .= \main\DesignUi::getTitle('h4', s("Bloquées dans VIVEA").' '.\main\DesignUi::getCounter($eDate['cDateEnrollmentBlocked']->count()), class: 'mt-2');

				// Le suivi VIVEA s'écrit par qui écrit la formation : l'encadrement de la date lit le blocage.
				$eDate->expects(['canWrite']);

				foreach($eDate['cDateEnrollmentBlocked'] as $eDateEnrollment) {
					$name = $eDate['canWrite'] ? '<a href="'.DateEnrollmentUi::urlUpdateVivea($eDateEnrollment).'">'.$eDateEnrollment->getName().'</a>' : $eDateEnrollment->getName();
					$h .= '<div class="mb-1">'.$name.' <span class="util-annotation">'.DateEnrollmentUi::getViveaBlock($eDateEnrollment).'</span></div>';
				}

			}

		$h .= $form->close();

		$h .= MailTemplateUi::getSend($customize, $test, $mail);

		return new \Panel(
			id: 'panel-learning-date-link',
			title: s("Envoyer le lien de la visio"),
			subTitle: self::getDays($eDate).' · '.encode($eDate['course']['name']),
			body: $h,
			footer: '<div class="flex-buttons">'.$form->submit(\Asset::icon('envelope').' '.s("Envoyer le lien de la visio"), ['class' => 'btn btn-primary', 'form' => 'learning-date-link', 'data-waiter' => '']).(MailTemplateUi::hasPreview($mail) ? '' : $test).'</div>'
		);

	}

	/**
	 * La confirmation de l'envoi des attestations de présence (lot L8f), depuis la liste des inscrits.
	 * Au premier envoi, le panneau dit que les personnes pointées plus tard la recevront au suivant ;
	 * ensuite, il compte les seules nouvelles et dit que les attestations déjà parties ne repartent
	 * pas (`attestationMailed`, à la date du dernier envoi). Posé par
	 * `DateEnrollmentLib::fillAttestationRecipients()`. L'e-mail qui partira suit les boutons
	 * (`$mail`, `getSend()`).
	 */
	public function sendAttestations(Date $eDate, array $mail, string $origin = ''): \Panel {

		$eDate->expects(['attestationRecipients', 'attestationMailed', 'attestationMailedAt']);

		$recipients = $eDate['attestationRecipients'];

		if($eDate['attestationMailed'] === 0) {

			$title = p("Envoyer l'attestation ?", "Envoyer les attestations ?", $recipients);
			$text = p(
				"Une personne pointée présente reçoit un e-mail avec le lien de son attestation de présence.",
				"{value} personnes pointées présentes reçoivent un e-mail avec le lien de leur attestation de présence.",
				$recipients
			).' '.s("Une personne pointée plus tard la reçoit au prochain envoi.");

		} else {

			$title = p("Envoyer {value} attestation ?", "Envoyer {value} attestations ?", $recipients);
			$text = p(
				"{value} personne pointée depuis le dernier envoi reçoit un e-mail avec le lien de son attestation.",
				"{value} personnes pointées depuis le dernier envoi reçoivent un e-mail avec le lien de leur attestation.",
				$recipients
			).' '.p(
				"L'attestation du {date} ne repart pas.",
				"Les {value} attestations du {date} ne repartent pas.",
				$eDate['attestationMailed'],
				['date' => \util\DateUi::textual($eDate['attestationMailedAt'], \util\DateUi::DAY_MONTH)]
			);

		}

		[$customize, $test] = self::getSendButtons($eDate, DateEnrollment::CUSTOMIZE_ATTESTATION, $mail);

		$panel = \main\DesignUi::getConfirmPanel(
			'panel-learning-date-attestation',
			$title,
			self::getDays($eDate).' · '.encode($eDate['course']['name']),
			$text,
			'<a data-ajax="/learning/date:doSendAttestations" post-id="'.$eDate['id'].'"'.($origin === '' ? '' : ' post-origin="'.$origin.'"').' class="btn btn-primary" data-waiter>'.\Asset::icon('envelope').' '.p("Envoyer l'attestation", "Envoyer les attestations", $recipients).'</a>'.(MailTemplateUi::hasPreview($mail) ? '' : $test)
		);

		$panel->body .= MailTemplateUi::getSend($customize, $test, $mail);

		return $panel;

	}

	/**
	 * La confirmation de l'ouverture du quiz, depuis la liste des inscrits : le geste ne se défait
	 * pas et envoie un e-mail à chaque personne confirmée (`confirmed`, posé par la page), qui suit
	 * les boutons (`$mail`, `getSend()`).
	 */
	public function openQuiz(Date $eDate, array $mail, string $origin = ''): \Panel {

		$eDate->expects(['confirmed']);

		$text = p(
			"La personne confirmée pourra passer le quiz, et un e-mail la prévient.",
			"Les {value} personnes confirmées pourront passer le quiz, et un e-mail les prévient.",
			$eDate['confirmed']
		).' '.s("Le quiz reste ouvert ensuite.");

		[$customize, $test] = self::getSendButtons($eDate, DateEnrollment::CUSTOMIZE_QUIZ_OPENED, $mail);

		$panel = \main\DesignUi::getConfirmPanel(
			'panel-learning-date-quiz',
			s("Ouvrir le quiz ?"),
			self::getDays($eDate).' · '.encode($eDate['course']['name']),
			$text,
			'<a data-ajax="/learning/date:doOpenQuiz" post-id="'.$eDate['id'].'"'.($origin === '' ? '' : ' post-origin="'.$origin.'"').' class="btn btn-primary" data-waiter>'.\Asset::icon('unlock').' '.s("Ouvrir le quiz").'</a>'.(MailTemplateUi::hasPreview($mail) ? '' : $test)
		);

		$panel->body .= MailTemplateUi::getSend($customize, $test, $mail);

		return $panel;

	}

	/**
	 * La confirmation de l'envoi du questionnaire de satisfaction, depuis la liste des inscrits, dans
	 * la forme de l'ouverture du quiz : un e-mail à chaque personne confirmée (`confirmed`, posé par la
	 * page), une seule fois.
	 */
	public function sendSurvey(Date $eDate, array $mail, string $origin = ''): \Panel {

		$eDate->expects(['confirmed']);

		$text = p(
			"La personne confirmée reçoit un e-mail avec le lien du questionnaire, qui reste ouvert pendant {days} jours.",
			"Les {value} personnes confirmées reçoivent un e-mail avec le lien du questionnaire, qui reste ouvert pendant {days} jours.",
			$eDate['confirmed'],
			['days' => Date::SURVEY_DAYS]
		).' '.s("Aucune relance ne sera envoyée.");

		[$customize, $test] = self::getSendButtons($eDate, DateEnrollment::CUSTOMIZE_SURVEY, $mail);

		$panel = \main\DesignUi::getConfirmPanel(
			'panel-learning-date-survey',
			s("Envoyer le questionnaire ?"),
			self::getDays($eDate).' · '.encode($eDate['course']['name']),
			$text,
			'<a data-ajax="/learning/date:doSendSurvey" post-id="'.$eDate['id'].'"'.($origin === '' ? '' : ' post-origin="'.$origin.'"').' class="btn btn-primary" data-waiter>'.\Asset::icon('envelope').' '.s("Envoyer le questionnaire").'</a>'.(MailTemplateUi::hasPreview($mail) ? '' : $test)
		);

		$panel->body .= MailTemplateUi::getSend($customize, $test, $mail);

		return $panel;

	}

	/**
	 * Un champ d'heures au pas de 0,5, pour une colonne qui compte en minutes : la durée d'une date et
	 * les heures d'une personne pointée. Vide, la valeur suit une autre durée, que l'indication
	 * montre sans la poster.
	 */
	public static function getHoursField(\util\FormUi $form, \ModuleModel $model, string $property, ?int $minutes, ?int $minutesDefault, array $attributes = []): string {

		$hours = fn(int $minutes) => (string)($minutes / 60);

		[$minutesMin] = $model->getPropertyRange($property);

		return $form->inputGroup(
			$form->number($property, $minutes === NULL ? NULL : $hours($minutes), [
				'step' => 0.5,
				'min' => $hours($minutesMin),
				'placeholder' => $minutesDefault === NULL ? NULL : self::getHoursPlaceholder($minutesDefault)
			] + $attributes).
			$form->unit(s("h"))
		);

	}

	/**
	 * L'indication d'un champ d'heures, au centième et écrite comme un texte : 500 minutes se lisent
	 * « 8,33 » et non « 8.3333333333333 », 480 minutes « 8 ». Sans précision demandée,
	 * `TextUi::number()` ne complète pas par des zéros. `LearningDate.getScheduleHours()` rend la
	 * même chaine côté navigateur, quand les horaires changent sous les yeux (`test/DateForm.t.php`).
	 */
	public static function getHoursPlaceholder(int $minutes): string {
		return \util\TextUi::number(round($minutes / 60, 2), NULL);
	}

	public static function p(string $property): \PropertyDescriber {

		$d = Date::model()->describer($property, [
			'sequences' => s("Séances"),
			'startAt' => s("Début"),
			'endAt' => s("Fin"),
			'place' => s("Lieu"),
			'link' => s("Lien de la visio"),
			'sharedFolderUrl' => s("Dossier partagé"),
			'replayUrl' => s("Lien du replay"),
			'seats' => s("Places"),
			'seatsVivea' => s("Places finançables par VIVEA"),
			'waitingList' => s("Liste d'attente"),
			'offer' => s("Paiement du stagiaire"),
			'priceCustom' => s("Personnaliser pour cette date"),
			'priceFunded' => s("Public financé"),
			'price' => s("Autre public"),
			'funding' => s("Financements possibles"),
			'fundingNote' => s("Conditions"),
			'externalUrl' => s("Site de l'organisme"),
			'minutes' => s("Durée de formation"),
			'supervisor' => s("Formateur"),
		]);

		switch($property) {

			// Les encadrants de la formation que la page propose (`cStaffChoice`), chacun avec son rôle,
			// et l'absence de formateur en tête, qui retire celui de la date.
			case 'supervisor' :
				$d->field = function(\util\FormUi $form, Date $e): string {

					$values = [];

					foreach($e['cStaffChoice'] as $eStaff) {
						$role = StaffUi::getRoleShown($eStaff['role']);
						$state = SupervisorUi::getState($eStaff['supervisor']);
						$values[$eStaff['supervisor']['id']] = \util\FormUi::radioOption(encode($eStaff['supervisor']['name']).($state === '' ? '' : ' '.$state), ($role === NULL) ? '' : encode($role));
					}

					// « Aucun formateur » sert à retirer celui de la date : sans formateur, il n'y a rien à retirer.
					if($e['supervisor']->empty()) {
						return $form->radios('supervisor', $values, NULL, ['required' => TRUE]);
					} else {
						return $form->radios('supervisor', $values, $e['supervisor']['id'], ['placeholder' => s("Aucun formateur")]);
					}

				};
				break;

			// Aucun `for` : le libellé ne désigne pas un champ, mais la liste des lignes. Le refus
			// d'ensemble (aucune séance, chevauchement) se rattache au groupe, celui d'une ligne à son
			// champ (`DateSequenceUi::getRow()`).
			case 'sequences' :
				$d->field = fn(\util\FormUi $form, Date $e) => new DateSequenceUi()->getField($form, $e);
				$d->group = ['for' => FALSE];
				$d->wrapper = 'sequences';
				break;

			// Masqué tant qu'aucune séance n'est en visio, et montré par `LearningDate.changeMode()` dès
			// qu'une ligne le devient : le Lib ne l'écrit pas sans séance en visio.
			case 'link' :
				$d->group = fn(Date $e) => $e->hasMode(DateSequence::REMOTE) ? [] : ['class' => 'hide'];
				$d->placeholder = 'https://';
				$d->after = \util\FormUi::info(s("Les inscrits le reçoivent quand vous cliquez sur « Envoyer le lien de la visio », sur la date."));
				break;

			// Il suit le lien de la visio : masqué et effacé avec lui (`DateLib::clearOtherFormat()`).
			case 'sharedFolderUrl' :
				$d->group = fn(Date $e) => $e->hasMode(DateSequence::REMOTE) ? [] : ['class' => 'hide'];
				$d->placeholder = 'https://';
				break;

			case 'replayUrl' :
				$d->placeholder = 'https://';
				break;

			// Laissée vide, la durée reste celle des séances, additionnées, qui suit un horaire changé
			// ensuite : l'indication la montre sans la poster, et tient lieu de consigne (retour
			// du 01/10, point 17). Elle suit chaque saisie d'un horaire, chaque ligne ajoutée ou
			// retirée, par `LearningDate.updateSchedule()`, qui la retrouve à `data-schedule`.
			case 'minutes' :
				$d->field = function(\util\FormUi $form, Date $e): string {

					return DateUi::getHoursField($form, Date::model(), 'minutes', $e['minutes'], $e->getScheduleMinutesProposed(), ['data-schedule']);

				};
				$d->after = \util\FormUi::info(s("Pauses exclues."));
				break;

			case 'seats' :
				$d->after = \util\FormUi::info(s("Vide, sans limite."));
				break;

			// Ces deux champs ne se lisent que sur une date que VIVEA finance, et suivent les cases des
			// financeurs (`LearningDate.changeFunding()`).
			case 'seatsVivea' :
				$d->group = fn(Date $e) => $e->hasViveaFunding() ? [] : ['class' => 'hide'];
				$d->after = \util\FormUi::info(s("Vide, toutes les places."));
				break;

			case 'waitingList' :
				$d->field = 'yesNo';
				$d->group = fn(Date $e) => $e->hasViveaFunding() ? [] : ['class' => 'hide'];
				$d->after = \util\FormUi::info(s("Sans liste, une fois les places finançables prises, les suivants s'inscrivent sans financement."));
				break;

			case 'externalUrl' :
				$d->placeholder = 'https://';
				$d->after = fn(\util\FormUi $form, Date $e) => ($e['course']['externalUrl'] === NULL)
					? ''
					: \util\FormUi::info(s("Sans adresse, la date renvoie à la page de la formation.<br/>{value}", encode($e['course']['externalUrl'])));
				break;

			// La date partage le choix de la formation en ligne : son paiement en direct suit la place de
			// sa formation au catalogue (étape `Date::offer.circuit`), qu'elle n'a pas à elle. Une
			// formation qui inscrit sur le site de l'organisme le montre sans le laisser changer.
			case 'offer' :
				$d->values = CourseUi::getOfferValues();
				$d->field = fn(\util\FormUi $form, Date $e) => CourseUi::getOfferField($form, $e['course'], $e, $e->acceptUpdateOffer() ? NULL : s("Les inscriptions se font sur le site de l'organisme."));
				break;

			// Les valeurs de la formation se lisent sous le oui / non dans les deux états : sur non, ce
			// sont celles de la date, sur oui celles dont la personnalisation part.
			case 'priceCustom' :
				$d->field = 'yesNo';
				$d->attributes = [
					'callbackRadioAttributes' => fn() => ['onchange' => 'LearningDate.changePriceCustom(this)']
				];
				$d->after = fn(\util\FormUi $form, Date $e) => \util\FormUi::info(s("Prix et financements de la formation").'<br/>'.self::getCourseValues($e['course']));
				break;

			// Ouverts, les champs partent des valeurs que la date lit : celles de la formation tant qu'elle
			// la suit, de quoi n'avoir à retoucher que l'écart.
			case 'priceFunded' :
			case 'price' :
				$d->unit = s("€");
				$d->default = fn(Date $e) => match($property) {
					'priceFunded' => $e->getPriceFunded(),
					'price' => $e->getPrice()
				};
				break;

			case 'funding' :
				$d->values = CourseUi::getFundingValues();
				$d->field = fn(\util\FormUi $form, Date $e) => '<div oninput="LearningDate.changeFunding(this)" onrender="LearningDate.changeFunding(this)" data-vivea="'.Course::VIVEA.'" data-vivea-course="'.(($e['course']['funding'] !== NULL and $e['course']['funding']->value(Course::VIVEA)) ? '1' : '0').'">'.$form->checkboxes('funding[]', $d->values, $e->getFunding() ?? [], ['all' => FALSE, 'columns' => 2]).'</div>';
				break;

			case 'fundingNote' :
				$d->default = fn(Date $e) => $e->getFundingNote();
				break;

		}

		return $d;

	}

}
?>
