<?php
namespace learning;

/**
 * La page publique des formations d'un réseau, sur son adresse `reseau.<domaine>/{fqn}` : la liste
 * des dates à venir, la fiche d'une date et son formulaire d'inscription, l'écran qui suit l'envoi,
 * et la page d'une inscription ouverte par le lien de l'e-mail.
 *
 * Le même écran s'embarque sur le site du réseau (`?embed`) : ni navigation ni bandeau, et chaque
 * lien, chaque formulaire et chaque redirection garde le paramètre, faute de quoi le parcours
 * sortirait de l'iframe au premier clic. Ce qui sort volontairement de l'iframe (se connecter, créer
 * un compte) s'ouvre dans un nouvel onglet : une connexion dans une iframe tierce n'a pas de cookie.
 *
 * Planche du lot L10c du chantier e-learning (R1, L1, P1, E1).
 */
class DatePublicUi {

	/**
	 * Les autres dates d'une formation montrées d'abord sous l'encart (`getOthers()`) : une formation
	 * hebdomadaire allongerait la colonne d'une ligne par semaine.
	 */
	const OTHERS_VISIBLE = 5;

	public function __construct(
		protected \structure\Structure $eStructureCommunity,
		protected \structure\Community $eCommunity,
		protected bool $embed
	) {
		\Asset::css('main', 'template-community.css');
		\Asset::css('main', 'onboarding.css');
		\Asset::css('learning', 'learning.css');
		\Asset::js('learning', 'public.js');
	}

	public static function urlList(\structure\Community $eCommunity): string {
		return \structure\CommunityUi::url($eCommunity).'/formations';
	}

	public static function urlFaq(\structure\Community $eCommunity): string {
		return \structure\CommunityUi::url($eCommunity).'/faq';
	}

	public static function urlDate(\structure\Community $eCommunity, Date $eDate): string {
		return self::urlList($eCommunity).'/'.$eDate['id'];
	}

	public static function urlEnrollment(\structure\Community $eCommunity, string $token): string {
		return \structure\CommunityUi::url($eCommunity).'/inscription/'.$token;
	}

	public static function urlSurvey(\structure\Community $eCommunity, string $token): string {
		return self::urlEnrollment($eCommunity, $token).'/questionnaire';
	}

	/**
	 * Le code que le réseau colle sur son site : un script qui pose l'iframe de la liste dans le bloc
	 * qui le suit, modèle de la boutique (`ShopUi::getEmbedScript()`).
	 */
	public static function getEmbedScript(\structure\Structure $eStructureCommunity): string {

		$target = 'otf-learning-'.$eStructureCommunity['id'];

		return '<script type="text/javascript">(function() { const element = document.createElement("script"); element.src = "'.\structure\CommunityUi::domain().'/embed-learning.js?id='.$eStructureCommunity['id'].'&target='.$target.'"; document.getElementsByTagName("head")[0].appendChild(element); })()</script><div id="'.$target.'"></div>';

	}

	/**
	 * L'adresse `$url` avec `$query`, et `embed` quand la page est embarquée : un lien ou une
	 * redirection qui le perdrait sortirait le parcours de l'iframe. La page s'en sert pour ses
	 * redirections, l'écran par `url()`.
	 */
	public static function urlQuery(string $url, array $query, bool $embed): string {

		if($embed) {
			$query['embed'] = 1;
		}

		return ($query === []) ? $url : $url.'?'.http_build_query($query);

	}

	public function url(string $url, array $query = []): string {
		return self::urlQuery($url, $query, $this->embed);
	}

	/**
	 * Un écran des formations dans le conteneur des pages publiques du réseau (`getPublic()`), bandeau
	 * compris hors intégration. Un écran qui s'ouvre sur sa bande d'accueil (`$band`), comme la FAQ,
	 * la pose collée au bandeau, sur toute la largeur : il porte ses propres conteneurs. La page d'une
	 * date, celle d'une inscription par son jeton et celle de son avis s'en passent (`$withBanner`) :
	 * la tête de la formation y tient le haut de l'écran, et le bandeau reculait d'autant le bouton
	 * qui inscrit, confirme la venue ou envoie l'avis (décidé le 2026-11-11).
	 */
	public function getPage(string $content, bool $band = FALSE, bool $withBanner = TRUE): string {

		$h = '';

		if(
			$this->embed === FALSE and
			$withBanner
		) {
			$h .= $this->getBanner(self::getBannerSubtitle(FALSE));
		}

		if($band) {
			$h .= $content;
		} else {
			$h .= '<div class="container mt-2">';
				$h .= $content;
			$h .= '</div>';
		}

		return self::getPublic($h);

	}

	/**
	 * Le conteneur d'une page publique du réseau, de ses étapes et de ses leçons, aux couleurs de
	 * Ouvretaferme : un réseau ne personnalise pas l'apparence de ses pages (décidé le 2026-11-13).
	 * La page qui le pose ajoute `learning-public` à son gabarit, pour que le conteneur descende
	 * jusqu'au pied (`util-main-grow`, `component.css`).
	 *
	 * Une leçon d'une phase colorée prend la couleur de son univers (`data-learning-phase`,
	 * `learning.css`), que `util-brand-scope` reporte sur le filet, l'encre des titres et la bande
	 * d'accueil posée dedans (`.util-brand-scope .util-page-hero`, `reboot.css`) : sans lui, ils
	 * garderaient la couleur de Ouvretaferme résolue sur `:root`.
	 */
	public static function getPublic(string $content, Phase $ePhase = new Phase()): string {

		\Asset::css('learning', 'learning.css');

		$h = '<div class="learning-public util-brand-scope util-main-grow"';
			if($ePhase->notEmpty() and $ePhase['color'] !== NULL) {
				$h .= ' data-learning-phase="'.encode($ePhase['color']).'"';
			}
		$h .= '>'.$content.'</div>';

		return $h;

	}

	/**
	 * Le bandeau du réseau, celui de la page publique des relevés (`ResponseUi::getBanner()`), avec
	 * ce que la page propose sous le nom. Sans logo, le nom reprend le bord. La photo du bandeau de
	 * l'espace membres s'y pose comme là-bas (`main/view/Community.php`) : sous elle, le bandeau
	 * garde ses jetons par défaut, l'encre de la couleur se perdant dans le dégradé de l'image.
	 */
	public function getBanner(string $subtitle): string {

		$hasBanner = (
			$this->eStructureCommunity->acceptBanner() and
			$this->eStructureCommunity['banner'] !== NULL
		);

		$style = $hasBanner ? '' : \structure\StructureUi::getCommunityColorStyle($this->eStructureCommunity);

		$h = '<div class="community-header is-public"'.$style.'>';

			if($hasBanner) {
				$h .= '<div class="community-header-media" style="background-image: url('.new \media\StructureBannerUi()->getUrlByElement($this->eStructureCommunity, 'l').')"></div>';
			}

			$h .= '<div class="container">';

				$title = '<div>';
					// Le nom du réseau ramène à la liste de ses formations, depuis une étape du diagnostic comme
					// depuis la liste elle-même.
					$title .= '<h1><a href="'.self::urlList($this->eCommunity).'" class="community-header-switch">'.encode($this->eStructureCommunity['name']).'</a></h1>';
					$title .= '<div>'.$subtitle.'</div>';
				$title .= '</div>';

				if($this->eStructureCommunity['logo'] === NULL) {
					$h .= $title;
				} else {
					$h .= \main\DesignUi::getVignette('div', \structure\StructureUi::getRealLogo($this->eStructureCommunity, '4rem'), $title);
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public static function getBannerSubtitle(bool $withQuotation): string {
		return $withQuotation ? s("Formations et relevés de prix des fermes du réseau") : s("Formations");
	}

	/**
	 * « Prochaines formations » : une carte par formation datée (`$cCourseDated`,
	 * `CourseLib::getDatedByCommunity()`), celle du catalogue de /presentation/formations
	 * (`DateUpcomingUi::getHighlightCourse()`), avec toutes ses dates à venir (piste A, retenue le
	 * 12/11/2026).
	 *
	 * « Formations en ligne » vient dessous, en cartes (planche personnes, 1 A) : la carte mène à la
	 * fiche, où l'on s'inscrit. Un réseau qui n'a que des formations en ligne n'a pas de dates à
	 * annoncer : la première section ne parait pas, plutôt que de dire « Aucune formation à venir »
	 * au-dessus de formations qui se suivent dès aujourd'hui.
	 */
	public function getList(\Collection $cCourseDated, \Collection $cCourseOnline = new \Collection(), bool $diagnostic = FALSE, Diagnostic $eDiagnostic = new Diagnostic()): string {

		$h = '';

		// Le diagnostic de positionnement du réseau, au-dessus des formations, et ce qu'il a recommandé au
		// compte qui l'a déjà fait (décidé le 2026-12-14).
		if(
			$diagnostic and
			$cCourseDated->notEmpty()
		) {
			$h .= DiagnosticUi::getListCard($this->eCommunity, $eDiagnostic, $this->getBlank());
		}

		if(
			$cCourseDated->notEmpty() or
			$cCourseOnline->empty()
		) {
			$h .= \main\DesignUi::getTitle('h2', s("Prochaines formations"));
		}

		if(
			$cCourseDated->empty() and
			$cCourseOnline->empty()
		) {
			$h .= \main\DesignUi::getBlockEmpty(s("Aucune formation à venir"));
			return $h;
		}

		if($cCourseDated->notEmpty()) {

			$ui = new DateUpcomingUi();
			$dateAction = fn(Date $eDate) => $this->getListAction($eDate);
			$dateUrl = fn(Date $eDate): string => $this->url(self::urlDate($this->eCommunity, $eDate));

			$h .= '<div class="util-cards util-cards-3">';
				foreach($cCourseDated as $eCourse) {
					$h .= $ui->getHighlightCourse($this->eCommunity, $eCourse, DateUpcomingUi::FOR_NETWORK, $dateAction, self::getListSummary($eCourse), $dateUrl, withVivea: self::isListPricesVivea($eCourse) === FALSE);
				}
			$h .= '</div>';

		}

		if($cCourseOnline->notEmpty()) {
			$h .= $this->getListOnline($cCourseOnline, $cCourseDated->notEmpty());
		}

		return $h;

	}

	/**
	 * Le prix d'une formation sur sa carte, sous son titre : les lignes de la fiche de ses dates
	 * (`getSummaryPrices()`), avec ses mots, seulement quand toutes les dates de la carte disent les
	 * mêmes (`DateUi::getUniform()`, qui porte la règle). Une date à un autre prix personnalisé, ou
	 * dont les places VIVEA sont prises, en dit d'autres. L'inscription soumise à abonnement est
	 * celle de la formation : elle se dit dans tous les cas.
	 */
	protected static function getListSummary(Course $eCourse): string {

		$h = self::getSummaryPriceRows(self::getListPrices($eCourse));
		$h .= self::getSummaryReserved($eCourse);

		return ($h === '') ? '' : '<div>'.$h.'</div>';

	}

	/**
	 * Les lignes du prix que toutes les dates de la carte disent, aucune dès que l'une en dit d'autres.
	 *
	 * @return array<string, string|array{string, string}>
	 */
	protected static function getListPrices(Course $eCourse): array {

		$eDate = DateUi::getUniform($eCourse['cDate'], self::getSummaryPrices(...));

		return $eDate->empty() ? [] : self::getSummaryPrices($eDate);

	}

	/**
	 * Les lignes du prix de la carte nomment VIVEA au-dessus du prix qu'il finance
	 * (`getSummaryPrices()`, `getSubscriptionPrices()`) : la mention de VIVEA sous le titre le dirait
	 * une seconde fois. Une formation dont VIVEA finance les places sans prix financé ne dit que son
	 * prix, et garde la mention, seule à nommer VIVEA.
	 */
	protected static function isListPricesVivea(Course $eCourse): bool {

		$eDate = DateUi::getUniform($eCourse['cDate'], self::getSummaryPrices(...));

		return (
			$eDate->notEmpty() and
			$eDate->hasViveaFunding() and
			$eDate->getPriceFunded() !== NULL and
			self::isWithoutFunding($eDate) === FALSE and
			(
				$eDate->hasPriceSubscribed() or
				$eDate->isFree() === FALSE
			)
		);

	}

	/**
	 * Le geste d'une date sur sa carte. Une ligne ouverte du compte connecté mène à la page de cette
	 * ligne, sous son état, par l'adresse nue de la date, qui la rend au lieu de la fiche
	 * (`public.p.php`) ; proposer de s'inscrire mènerait à une ligne que `acceptPublicCreate()` refuse.
	 * Une date close, en pause ou complète garde sa ligne, en gris à la place du bouton, sous les mots
	 * de sa page (décidé le 2026-11-12). Le geste d'inscription ouvre le formulaire : la carte vient de dire
	 * la formation, que la fiche redirait (décidé le 2026-11-05). Une formation externe s'inscrit chez
	 * l'organisme.
	 */
	protected function getListAction(Date $eDate): string {

		$eDateEnrollment = $eDate['eDateEnrollment'];

		if($eDateEnrollment->isOpen()) {
			return '<a href="'.$this->url(self::urlDate($this->eCommunity, $eDate)).'" class="btn btn-sm btn-outline-primary">'.self::getMineLink($eDateEnrollment['status']).'</a>';
		}

		$enroll = fn(string $label): string => '<a href="'.$this->url(self::urlDate($this->eCommunity, $eDate), ['step' => 2]).'" class="btn btn-sm btn-outline-primary">'.$label.'</a>';

		return match($eDate->getNewEnrollmentState()) {
			'ended' => '<span class="color-muted">'.s("Inscriptions closes").'</span>',
			'paused' => '<span class="color-muted">'.s("Fermé pour le moment").'</span>',
			'external' => \main\TrainingUi::getEnroll($this->eCommunity, $eDate, 'btn btn-sm btn-outline-primary'),
			'complete' => '<span class="color-muted">'.s("Complet").'</span>',
			'completeWaiting', 'waiting' => $enroll(s("Liste d'attente")),
			'open' => $enroll(s("S'inscrire"))
		};

	}

	/**
	 * L'accès aux questions fréquentes du réseau, sous ses formations et sur sa racine, à côté des
	 * relevés de prix et sous la même forme (`ResponseUi::getCommunityAccess()`). Rien sans question
	 * publiée.
	 */
	public function getFaqAccess(int $faqs): string {

		if($faqs === 0) {
			return '';
		}

		$h = \main\DesignUi::getTitle('h2', s("Questions fréquentes"), class: 'mt-2');

		$h .= '<div class="util-cards util-cards-2">';
			$h .= '<a href="'.self::urlFaq($this->eCommunity).'" class="util-deck">';
				$h .= \main\DesignUi::getDeckHeadVisual('', s("Lire les réponses du réseau"), p("{value} question", "{value} questions", $faqs), 'chevron-right');
			$h .= '</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La carte est celle du catalogue lue par un visiteur, sans bande de progression. Son lien sort du
	 * domaine du réseau, où la fiche n'existe pas, et de l'iframe quand la page est intégrée.
	 */
	protected function getListOnline(\Collection $cCourse, bool $afterDates): string {

		$h = \main\DesignUi::getTitle('h2', s("Formations en ligne"), class: $afterDates ? 'mt-2' : '');

		$h .= '<div class="util-cards util-cards-3">';

			$courseUi = new CourseUi();
			$position = 0;

			foreach($cCourse as $eCourse) {
				$h .= $courseUi->getCard($eCourse, FALSE, FALSE, position: $position++, host: \Lime::getUrl(), blank: $this->embed, withAuthor: FALSE);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le lien vers la page d'une ligne ouverte, sous le libellé du bouton de l'accusé de réception
	 * (`DateEnrollmentUi::getReceivedMail()`), pour qu'un même geste porte un seul nom.
	 */
	protected static function getMineLink(string $status): string {

		return match($status) {
			DateEnrollment::REQUESTED => s("Voir ma demande"),
			DateEnrollment::CONFIRMED, DateEnrollment::WAITING => s("Voir mon inscription"),
		};

	}

	protected static function getFigures(Date $eDate, bool $withViveaFull = TRUE, DateEnrollment $eDateEnrollment = new DateEnrollment()): string {
		return DateUi::getPublicFigures($eDate, withViveaFull: $withViveaFull, eDateEnrollment: $eDateEnrollment);
	}

	/**
	 * La fiche d'une date (`$step` 1) ou son formulaire d'inscription (`$step` 2), dans le composant
	 * `onboarding` de la mise en route d'un groupe, leurs corps étant ceux du panneau du membre
	 * (`DateEnrollmentUi`). Le formulaire porte les engagements juste avant son bouton, là où l'on
	 * s'engage, et `doCreate` les juge avec le reste (décidé le 2026-11-11).
	 *
	 * `$online` : un compte connecté qui ne lit pas la formation, dont l'identité ne se redemande pas.
	 *
	 * La fiche garde la date sous les yeux pendant qu'on lit la formation : un résumé à côté
	 * (`getSummary()`), dont le bouton mène au formulaire. Sous 992 px, les deux colonnes se fondent
	 * (`util-layout-aside-merge-md-down`) et le résumé passe sous le titre, avant le contenu
	 * (`learning.css`). Les autres dates de la formation (`$cDateOther`) suivent l'encart
	 * (`getSide()`).
	 *
	 * Une date annulée ou passée n'a que la fiche, qui dit son état en tête du panneau, au-dessus du
	 * contenu à toutes les largeurs, et mène aux autres dates ; sans geste.
	 */
	public function getSteps(DateEnrollment $eDateEnrollment, int $step, string $status, \Collection $cChapter, \Collection $cStaff, bool $online, \Collection $cDateOther = new \Collection()): string {

		$eDate = $eDateEnrollment['date'];
		$urlDate = self::urlDate($this->eCommunity, $eDate);

		// Une colonne dès 767 px, et non 575 : en deux colonnes dans la carte du formulaire, les
		// libellés des cases passeraient sur deux lignes à 610 px.
		$form = new \util\FormUi([
			'columnBreak' => 'sm'
		]);

		$content = '';

		switch($step) {

			case 1 :
				$content .= new DateEnrollmentUi()->getReading($eDate, $cChapter, $cStaff);
				$footer = '';
				break;

			case 2 :
				if(
					$online === FALSE and
					$eDate['course']->hasChecks()
				) {
					$content .= $this->getChecksAccount($eDate, online: FALSE);
					$footer = '';
				} else if(
					$online === FALSE and
					$this->eCommunity['learningAccount']
				) {
					$content .= $this->getAccountFormRequired($eDate);
					$footer = '';
				} else if(
					$eDate['course']->hasChecks() and
					$eDateEnrollment['cStructure']->empty()
				) {
					// Aucune structure du compte ne remplit les critères : rien à envoyer, le refus prend la
					// place des champs, sous le compte qu'il juge (décidé le 2026-11-18).
					$content .= '<p>'.self::getAccountLine($eDateEnrollment).'</p>';
					$content .= $this->getChecksAccount($eDate, online: TRUE);
					$footer = '';
				} else {
					[$note, $submit] = DateEnrollmentUi::getSendTexts($eDateEnrollment, $status);
					$content .= DateEnrollmentUi::getViveaForcedNotice($eDate, withPrice: ($eDateEnrollment['paymentDue'] === NULL and $eDateEnrollment['paymentOffline'] === NULL));
					$content .= $this->getIdentityFields($form, $eDateEnrollment, $online);
					$content .= new DateEnrollmentUi()->getCommitmentFields($form, $eDateEnrollment, withVivea: TRUE);
					$content .= DateEnrollmentUi::getPaymentDueNotice($eDateEnrollment);
					$content .= DateEnrollmentUi::getPaymentOfflineNotice($eDateEnrollment);

					$attributes = ['class' => 'btn btn-primary btn-xl', 'data-waiter' => s("Envoi en cours...")];

					// Une place payée est confirmée au paiement (`DateEnrollmentLib::synchronizePaid()`) : sur un
					// réseau qui confirme chaque inscription, la note et le bouton d'une demande ne valent que
					// pour une place gratuite ou financée, et suivent le prix (`LearningDate.changePaymentDue()`).
					if(
						$eDateEnrollment['paymentDue'] !== NULL and
						$status === DateEnrollment::REQUESTED
					) {

						[, $submitDue] = DateEnrollmentUi::getSendTexts($eDateEnrollment, DateEnrollment::CONFIRMED);
						$hidden = DateEnrollmentUi::isPaymentDueHidden($eDateEnrollment);

						$content .= '<div'.($hidden ? '' : ' class="hide"').' data-payment-free>'.\util\FormUi::info($note).'</div>';

						$attributes['data-label-due'] = $submitDue;
						$attributes['data-label-free'] = $submit;
						$submit = $hidden ? $submit : $submitDue;

					} else if($note !== NULL) {
						$content .= \util\FormUi::info($note);
					}

					$footer = $form->submit($submit, $attributes);
				}
				break;

		}

		$h = '<div class="util-card onboarding-panel onboarding-panel-plain'.($step === 1 ? ' onboarding-panel-merge-md-down' : '').'">';

			$body = '<div class="onboarding-steps">';

				// Le disque du formulaire revient à la fiche de la date, qu'on vient de quitter ;
				// celui de la fiche, à la liste. La photo de la formation est sur la fiche
				// seulement : le formulaire n'a rien à illustrer. Sans photo, rien : l'aplat d'une
				// thématique ne dirait que son nom.
				$body .= $this->getCourseTitle(
					$eDate['course'],
					($step === 2) ? $eDate : new Date(),
					withCover: ($step === 1 and $eDate['course']['vignette'] !== NULL),
					withContext: ($step === 1)
				);

				if($step === 1) {
					$body .= $this->getState($eDate, $cDateOther->notEmpty());
				}

				$body .= '<section class="onboarding-step is-current"><div>'.$content.'</div></section>';

				if($footer !== '') {
					$body .= '<div class="onboarding-footer"><div class="onboarding-footer-main">'.$footer.'</div></div>';
				}

			$body .= '</div>';

			// Le formulaire enveloppe la colonne pour que le bouton du pied en soit.
			if($step === 1) {
				$h .= $body;
			} else {
				$h .= $form->openAjax($urlDate.'/:doCreate');
					if($this->embed) {
						$h .= $form->hidden('embed', 1);
					}
					$h .= $body;
				$h .= $form->close();
			}

		$h .= '</div>';

		$steps = ['id' => 'learning-public-steps', 'class' => 'onboarding learning-public-steps'];

		if($step === 1) {
			return \main\DesignUi::getLayoutAside($h, $this->getSide($eDate, $cDateOther, $online), 'md', sideAttributes: ['id' => 'learning-public-side'], contentAttributes: $steps);
		}

		return '<div '.attrs($steps).'>'.$h.'</div>';

	}

	/**
	 * Ce que la fiche dit de la date entre le titre et le contenu : son état quand elle est annulée ou
	 * passée. Une autre date choisie dans la colonne de droite le remplace avec elle (`:side`), d'où
	 * l'enveloppe même vide. La pause, le site de l'organisme et la date complète se disent dans le
	 * résumé, qui garde ou remplace le bouton d'inscription.
	 */
	public function getState(Date $eDate, bool $withOthers): string {

		$h = '<div id="learning-public-state">';

			if($eDate->isUpcoming() === FALSE) {
				$h .= '<div class="util-block-info mt-1">'.self::getClosed($eDate, $withOthers).'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que porte la colonne de droite de la fiche, #learning-public-side : l'encart de la date, la formation en ligne
	 * qui prolonge la formation, puis les autres dates de la formation.
	 */
	public function getSide(Date $eDate, \Collection $cDateOther, bool $online): string {

		$h = '<div id="learning-public-summary" class="util-block">'.$this->getSummary($eDate, $this->urlEnroll($eDate), $online).'</div>';
		$h .= $this->getCourseOnline($eDate['course']);
		$h .= $this->getOthers($eDate, $cDateOther);

		return $h;

	}

	/**
	 * La formation en ligne publiée que la formation désigne, sur le site de Ouvretaferme, où elle se lit
	 * comme toute formation en ligne publique d'un réseau (`Course::acceptPublic()`).
	 */
	protected function getCourseOnline(Course $eCourse): string {

		$eCourseOnline = $eCourse->getCourseOnline();

		if($eCourseOnline->empty()) {
			return '';
		}

		$h = '<div class="learning-public-online">';
			$h .= '<div class="util-label">'.CourseUi::p('courseOnline')->label.'</div>';
			$h .= '<a href="'.\Lime::getUrl().CourseUi::url($eCourseOnline).'"'.$this->getBlank().' class="learning-public-other"><b>'.encode($eCourseOnline['name']).'</b></a>';
		$h .= '</div>';

		return $h;

	}

	protected function urlEnroll(Date $eDate): string {
		return $this->url(self::urlDate($this->eCommunity, $eDate), ['step' => 2]);
	}

	/**
	 * Les autres dates à venir de la formation, sous l'encart : le jour, l'horaire et le lieu, sans les
	 * chiffres, que l'encart de chacune dit une fois choisie. Une date complète ou en pause reste, en
	 * grisé, et son encart dit pourquoi. Les `OTHERS_VISIBLE` premières se montrent, les suivantes,
	 * déjà rendues, se déplient sur place, et la liste s'ouvre dépliée quand la date affichée en vient.
	 */
	protected function getOthers(Date $eDate, \Collection $cDateOther): string {

		if($cDateOther->empty()) {
			return '';
		}

		$items = [];

		foreach($cDateOther as $eDateOther) {
			$items[] = $this->getOther($eDate, $eDateOther);
		}

		$more = array_slice($items, self::OTHERS_VISIBLE);

		$h = '<div class="learning-public-others">';

			$h .= '<div class="util-label">'.s("Autres dates").'</div>';
			$h .= implode('', array_slice($items, 0, self::OTHERS_VISIBLE));

			if($more !== []) {
				$open = (
					$eDate['publicRank'] !== NULL and
					$eDate['publicRank'] >= self::OTHERS_VISIBLE
				);

				// Dépliée, la colonne cesse de coller (`learning.css`) et remonte à sa place : le bouton
				// revient sous les yeux.
				$h .= \main\DesignUi::getFold(\main\DesignUi::getFoldHead(p("Voir {value} autre date", "Voir les {value} autres dates", count($more)), 'this.closest(".util-fold").classList.toggle("util-fold-open"); this.scrollIntoView({block: "nearest"})'), implode('', $more), $open);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une autre date, dont le choix remplace la colonne de droite et ce que la colonne principale dit
	 * de la date, puis pousse son adresse (`:side`) : la formation reste, le lecteur garde sa place.
	 * La page se recharge en deux cas, qui changent la colonne principale. Depuis une date annulée ou
	 * passée, qui l'a remplacée par son état. Vers une date où le compte a sa ligne ouverte, qui se lit
	 * à la place de la fiche (`public.p.php`).
	 */
	protected function getOther(Date $eDate, Date $eDateOther): string {

		$urlDate = self::urlDate($this->eCommunity, $eDateOther);

		$ajax = (
			$eDate->isUpcoming() and
			$eDateOther['eDateEnrollment']->isOpen() === FALSE
		);

		$off = (
			$eDateOther->isEnrollmentEnded() or
			$eDateOther->isEnrollmentPaused() or
			(
				$eDateOther['course']->isExternal() === FALSE and
				$eDateOther->isComplete()
			)
		);

		$h = '<a href="'.encode($this->url($urlDate)).'"'.($ajax ? ' data-ajax="'.encode($this->url($urlDate.'/:side')).'" data-ajax-method="get"' : '').' class="learning-public-other'.($off ? ' learning-public-other-off' : '').'">';
			$h .= '<b>'.DateUi::getDays($eDateOther).'</b>';
			$h .= '<div class="util-annotation">'.DateUi::getLine($eDateOther).'</div>';
		$h .= '</a>';

		return $h;

	}

	/**
	 * Le résumé de la fiche, comme le panier de la page d'abonnement : le jour, une ligne par séance,
	 * le prix sous ses libellés, comment il se règle, l'état des places, puis le geste. Un visiteur
	 * sans compte lit sous le prix d'une formation qui a un prix abonné comment en profiter : seul un
	 * compte s'inscrit au nom de sa structure, dont l'abonnement se lit. Une formation soumise à
	 * abonnement le dit sous le prix à tout lecteur, et au visiteur comment s'y inscrire.
	 */
	protected function getSummary(Date $eDate, string $urlEnroll, bool $online): string {

		$h = \main\DesignUi::getBasketHead(DateUi::getDays($eDate).self::getModeBadge($eDate).self::getClosedBadge($eDate), \Asset::icon('calendar-event'));

		foreach(DateUi::getLines($eDate) as $line) {
			$h .= \main\DesignUi::getBasketRow($line, icon: \Asset::icon('clock'));
		}

		// Une date fermée n'a plus ni prix à payer ni place à prendre.
		if($eDate->isUpcoming() === FALSE) {
			return $h;
		}

		$h .= self::getSummaryPriceRows(self::getSummaryPrices($eDate));
		$h .= self::getSummaryReserved($eDate['course']);

		$subscriptionCheck = $eDate['course']->hasSubscriptionCheck();

		if(
			$online === FALSE and
			$this->eCommunity['learningAccount']
		) {
			$h .= \main\DesignUi::getBasketRow(s("<link>Connectez-vous</link> ou <signUp>créez votre compte</signUp> pour vous inscrire.", [
				'link' => '<a href="'.self::urlLogin($this->eCommunity, $eDate).'"'.$this->getBlank().'>',
				'signUp' => '<a href="'.self::urlSignUp($this->eCommunity, $eDate).'"'.$this->getBlank().'>',
			]), annotation: TRUE);
		} else if(
			$online === FALSE and (
				$eDate->hasPriceSubscribed() or
				$subscriptionCheck
			)
		) {
			$h .= \main\DesignUi::getBasketRow(s("<link>Connectez-vous</link> pour vous inscrire au nom de votre structure.", ['link' => '<a href="'.self::urlLogin($this->eCommunity, $eDate).'"'.$this->getBlank().'>']), annotation: TRUE);
		}

		$payment = $this->getSummaryPayment($eDate);

		if($payment !== NULL) {
			$h .= \main\DesignUi::getBasketRow($payment, annotation: TRUE);
		}

		$seats = self::getSummarySeats($eDate);

		if($seats !== NULL) {
			$h .= \main\DesignUi::getBasketRow('<b>'.$seats.'</b>', icon: \Asset::icon('people'));
		}

		// Juste avant le geste qui inscrit : le diagnostic conseille le niveau, l'inscription ne l'exige pas
		// (décidé le 2026-12-13).
		if(
			$eDate['course']['diagnostic'] !== NULL and
			$eDate['cCourseDiagnostic']->notEmpty()
		) {
			$h .= DiagnosticUi::getDateRow($this->eCommunity, $eDate, $eDate['eDiagnostic'], $eDate['cCourseDiagnostic'], $this->getBlank());
		}

		$button = $this->getSummaryButton($eDate, $urlEnroll, $online);

		if($button !== '') {
			$h .= '<div class="mt-1">'.$button.'</div>';
		}

		return $h;

	}

	/**
	 * L'état d'une date annulée ou passée, en tête du panneau, puis où aller quand une autre date
	 * suit. Une date fermée encore planifiée est passée ; annulée, elle le reste, même son jour passé.
	 */
	protected static function getClosed(Date $eDate, bool $withOthers): string {

		$h = match($eDate['status']) {
			Date::CANCELED => s("Cette date est annulée."),
			Date::PLANNED => s("Cette date est passée.")
		};

		// La liste suit l'encart, à droite, puis dessous sous 992 px : le CSS choisit la phrase sur un
		// seul élément (`learning.css`), une page n'ayant qu'un balisage aux trois largeurs.
		if($withOthers) {
			$h .= ' <span class="learning-public-where" data-wide="'.encode(s("Choisissez une autre date à droite.")).'" data-narrow="'.encode(s("Choisissez une autre date ci-dessous.")).'"></span>';
		}

		return $h;

	}

	/**
	 * Où se tient la date, à côté de ses jours : une séance en présentiel ne s'écrit que par son
	 * adresse, que rien ne distingue d'un simple lieu, et la marque de la formation en tête de page
	 * dit seulement que ses dates se tiennent dans l'un ou l'autre mode. Même marque que le type
	 * d'une formation, et comme elle réservée aux réseaux, seuls à tenir des dates en présentiel.
	 */
	protected static function getModeBadge(Date $eDate): string {

		if($eDate['course']->isNetwork() === FALSE) {
			return '';
		}

		$type = Course::getTypeByModes($eDate->getModes());

		return ($type === NULL) ? '' : ' '.CourseUi::getTypeMark($type);

	}

	/**
	 * Le badge d'une date fermée, à côté de son jour dans le résumé.
	 */
	protected static function getClosedBadge(Date $eDate): string {

		if($eDate->isUpcoming()) {
			return '';
		}

		$label = match($eDate['status']) {
			Date::CANCELED => s("Annulée"),
			Date::PLANNED => s("Passée")
		};

		return ' <span class="badge badge-off">'.$label.'</span>';

	}

	/**
	 * « S'inscrire à cette date » et non « S'inscrire » : la navigation publique du socle propose déjà
	 * « S'inscrire » pour créer un compte (porte de planche). Sur la liste, la carte garde « S'inscrire »
	 * à côté de sa date, comme au catalogue (décidé le 2026-11-12). Les places
	 * VIVEA prises, le prix de l'autre public est connu dès ici et le bouton le dit. Rien quand la date
	 * ne prend plus d'inscription : les places le disent.
	 */
	protected function getSummaryButton(Date $eDate, string $urlEnroll, bool $online): string {

		if(
			$eDate->isEnrollmentEnded() or
			$eDate->isEnrollmentPaused()
		) {
			return '';
		}

		if($eDate['course']->isExternal()) {
			return CourseUi::getExternalLink($eDate->getExternalUrl(), 'btn btn-primary btn-lg');
		}

		if($eDate->isComplete()) {
			return '';
		}

		// Le formulaire refuserait un compte dont aucune structure ne remplit les critères de la
		// formation : son refus prend la place du geste qui y mène, dans la forme de la fiche du membre
		// (`DateUi::getFicheRefusal()`). Le visiteur garde le bouton : le formulaire lui demande de se
		// connecter (décidé le 2026-11-18).
		if(
			$online and
			$eDate['course']->hasChecks() and
			$eDate['course']['cStructureEligible']->empty()
		) {
			return '<div class="util-block-info">'.CourseUi::getChecksRefusal($eDate['course']).'</div>';
		}

		if($eDate->isWaitingForNew()) {
			$label = s("Rejoindre la liste d'attente");
		} else if(
			$eDate->isViveaForcedPublic() and
			$eDate->getPrice() > 0.0
		) {
			$label = s("S'inscrire pour {value}", CourseUi::getAmount($eDate->getPrice()));
		} else {
			$label = s("S'inscrire à cette date");
		}

		// Le réseau demande un compte : le geste mène à la connexion, qui revient sur la date.
		if(
			$online === FALSE and
			$this->eCommunity['learningAccount']
		) {
			return '<a href="'.self::urlLogin($this->eCommunity, $eDate).'" class="btn btn-primary btn-lg"'.$this->getBlank().'>'.$label.'</a>';
		}

		return '<a href="'.$urlEnroll.'" class="btn btn-primary btn-lg">'.$label.'</a>';

	}

	/**
	 * Les lignes du prix, l'icône sur la première, sur la fiche et sur la carte de la liste. Une
	 * réserve sur un montant (`getFundedAmount()`) se lit en annotation juste sous sa ligne.
	 *
	 * @param array<string, string|array{string, string}> $prices
	 */
	protected static function getSummaryPriceRows(array $prices): string {

		$h = '';
		$position = 0;

		foreach($prices as $label => $value) {

			[$amount, $reserve] = is_array($value) ? $value : [$value, ''];

			$h .= \main\DesignUi::getBasketRow($label, $amount, icon: ($position++ === 0) ? \Asset::icon('tag') : '');

			if($reserve !== '') {
				$h .= \main\DesignUi::getBasketRow($reserve, annotation: TRUE);
			}

		}

		return $h;

	}

	protected static function getSummaryReserved(Course $eCourse): string {

		if($eCourse->hasSubscriptionCheck() === FALSE) {
			return '';
		}

		return \main\DesignUi::getBasketRow(CourseUi::getReservedText($eCourse), annotation: TRUE);

	}

	/**
	 * Les lignes du prix, sous des libellés qui disent à qui il s'applique : « Avec VIVEA » et « Sans
	 * VIVEA » quand la date a ses financeurs, sinon ceux de `CourseUi::getPriceRows()`. Les places
	 * VIVEA prises, seul reste le prix que la personne suivante paiera (`isWithoutFunding()`).
	 * Le prix abonné ne remplace que le prix sans financement (`getSubscriptionPrices()`).
	 *
	 * @return array<string, string|array{string, string}>
	 */
	protected static function getSummaryPrices(Date $eDate): array {

		if($eDate->hasPriceSubscribed()) {
			return self::getSubscriptionPrices($eDate);
		}

		$priceFunded = $eDate->getPriceFunded();
		$price = $eDate->getPrice();

		if(
			self::isWithoutFunding($eDate) and
			$price !== NULL
		) {
			return [s("Prix") => CourseUi::getAmount($price)];
		}

		if($eDate->isFree()) {
			return [s("Prix") => CourseUi::getFreeLabel($eDate)];
		}

		$funding = ($eDate->getFunding() === NULL) ? [] : CourseUi::getFundingLabels($eDate->getFunding());

		$rows = [];

		if($priceFunded !== NULL) {
			$label = ($funding === []) ? s("Public financé") : s("Avec {value}", implode(s(" ou "), $funding));
			$rows[$label] = self::getFundedAmount($priceFunded, $funding);
		}

		if($price !== NULL) {

			if($priceFunded === NULL) {
				$label = s("Prix");
			} else {
				$label = ($funding === []) ? s("Autre public") : s("Sans {value}", implode(s(" ni "), $funding));
			}

			$rows[$label] = CourseUi::getAmount($price);

		}

		return $rows;

	}

	/**
	 * Les lignes du prix d'une formation qui a un prix abonné (`Date::hasPriceSubscribed()`).
	 * « Abonnement » partout : une structure qui a l'offre pendant la période de gratuité n'en tient
	 * pas et paie le prix sans abonnement. Il n'y a jamais quatre prix, l'abonnement ne remplaçant que
	 * le prix sans financement : au même montant avec le financement et avec l'abonnement, les deux se
	 * disent sur une ligne, sinon chacun a la sienne.
	 *
	 * @return array<string, string|array{string, string}>
	 */
	protected static function getSubscriptionPrices(Date $eDate): array {

		$priceFunded = $eDate->getPriceFunded();
		$price = CourseUi::getAmount($eDate->getPrice());
		$priceSubscribed = CourseUi::getAmount($eDate->getPriceSubscribed());

		if(
			$priceFunded === NULL or
			self::isWithoutFunding($eDate)
		) {
			return [
				s("Avec un abonnement") => $priceSubscribed,
				s("Sans abonnement") => $price
			];
		}

		$funding = ($eDate->getFunding() === NULL) ? [] : CourseUi::getFundingLabels($eDate->getFunding());

		if($funding === []) {
			return [
				s("Public financé") => CourseUi::getAmount($priceFunded),
				s("Avec un abonnement") => $priceSubscribed,
				s("Autre public") => $price
			];
		}

		if($priceFunded === $eDate->getPriceSubscribed()) {
			return [
				s("Avec {value} ou un abonnement", implode(s(" ou "), $funding)) => $priceSubscribed,
				s("Sans {value} ni abonnement", implode(s(" ni "), $funding)) => $price
			];
		}

		return [
			s("Avec {value}", implode(s(" ou "), $funding)) => self::getFundedAmount($priceFunded, $funding),
			s("Avec un abonnement") => $priceSubscribed,
			s("Sans {value} ni abonnement", implode(s(" ni "), $funding)) => $price
		];

	}

	/**
	 * Le prix financé sur la ligne de ses financeurs. À 0 €, « Gratuit » se lirait comme gratuit pour
	 * tous, alors que la prise en charge dépend de l'éligibilité de la personne : la ligne dit
	 * « Financé », et la réserve suit en annotation, la valeur d'une ligne de prix ne passant pas à la
	 * ligne (décidé le 2026-12-13).
	 *
	 * @param string[] $funding
	 * @return string|array{string, string} le montant, ou le montant et sa réserve
	 */
	protected static function getFundedAmount(float $priceFunded, array $funding): string|array {

		if(
			$priceFunded === 0.0 and
			$funding !== []
		) {
			return [s("Financé"), s("Sous réserve d'éligibilité")];
		}

		return CourseUi::getAmount($priceFunded);

	}

	/**
	 * La personne suivante s'inscrit sans financement, qu'elle passe en non finançable ou sur la
	 * liste : le prix financé et les financeurs ne la concernent plus, comme dans
	 * `DateUi::getPublicFigures()`. Une date complète, close ou en pause n'inscrit personne.
	 */
	protected static function isWithoutFunding(Date $eDate): bool {

		return (
			$eDate['course']->isExternal() === FALSE and
			$eDate->isEnrollmentEnded() === FALSE and
			$eDate->isEnrollmentPaused() === FALSE and
			$eDate->isViveaFull() and
			$eDate->isComplete() === FALSE
		);

	}

	/**
	 * Comment le prix se règle, sous ses lignes : rien quand tout est gratuit, ni sur le site de
	 * l'organisme, dont le bouton le dit. Le paiement en ligne n'encaisse que le prix sans financement
	 * (`CourseUi::getPaymentFigure()`), ce qui ne se précise qu'à côté d'un prix financé payant.
	 */
	protected function getSummaryPayment(Date $eDate): ?string {

		$amounts = array_filter([$eDate->getPriceFunded(), $eDate->getPrice()], fn(?float $amount) => $amount !== NULL);

		if(
			$eDate['course']->isExternal() or
			array_filter($amounts, fn(float $amount) => $amount !== 0.0) === []
		) {
			return NULL;
		}

		if(self::isWithoutFunding($eDate)) {
			return s("Les places financées par VIVEA sont prises");
		}

		if(CourseUi::isPaidOnline($eDate['course'], $eDate)) {

			return ($eDate->getPriceFunded() === NULL or $eDate->getPriceFunded() === 0.0)
				? s("Réglé en ligne à l'inscription")
				: s("Sans financement, réglé en ligne à l'inscription");

		}

		return s("Réglé directement à {value}", encode($this->eStructureCommunity['name']));

	}

	/**
	 * L'état des places en une donnée, quand il empêche ou détourne l'inscription. Le nombre de places
	 * ne se montre pas au visiteur, décidé le 2026-11-06 : une date ouverte n'a pas de ligne. Rien non
	 * plus sur le site de l'organisme, qui les tient chez lui.
	 */
	protected static function getSummarySeats(Date $eDate): ?string {

		if($eDate['course']->isExternal()) {
			return NULL;
		}

		return match($eDate->getNewEnrollmentState()) {
			'ended' => s("Inscriptions closes"),
			'paused' => s("Fermé pour le moment"),
			'complete' => s("Complet"),
			'completeWaiting' => s("Complet, liste d'attente ouverte"),
			'waiting' => s("Liste d'attente ouverte"),
			'open' => NULL
		};

	}

	/**
	 * Le formulaire d'inscription jusqu'aux engagements : l'encart du compte, l'identité, les champs
	 * personnels, la structure en texte libre ou, pour un compte, l'une de ses structures comme sur
	 * le panneau du membre (`DateEnrollmentUi::getStructureField()`), le statut, le statut VIVEA,
	 * les questions du réseau et le niveau de départ. Un compte connecté
	 * garde son identité, que la ligne lit (`DateEnrollment::getName()`) : une phrase la nomme avec
	 * son adresse, là où la personne s'engage, sans lien ni bouton (mineur 8 de l'ui,
	 * tranché), puisque rien d'autre ne dirait sous quel compte la ligne part.
	 */
	protected function getIdentityFields(\util\FormUi $form, DateEnrollment $eDateEnrollment, bool $online): string {

		$h = '';

		if($online) {
			$h .= '<p>'.self::getAccountLine($eDateEnrollment).' '.DateEnrollmentUi::getAccountNotice($eDateEnrollment['eUserPersonal']).'</p>';
		} else {
			$h .= $this->getAccountNotice($eDateEnrollment['date']);
			$h .= $form->dynamicGroups($eDateEnrollment, ['firstName', 'lastName', 'email']);
		}

		$h .= DateEnrollmentUi::getPersonalFields($form, $eDateEnrollment, notice: FALSE);

		if($online) {
			$h .= DateEnrollmentUi::getStructureField($form, $eDateEnrollment);
		} else {
			$h .= $form->dynamicGroup($eDateEnrollment, 'structureName');
		}

		$h .= DateEnrollmentUi::getSubscriptionPriceField($form, $eDateEnrollment, $online, afterVivea: FALSE);

		$h .= DateEnrollmentUi::getViveaFields($form, $eDateEnrollment);
		$h .= DateEnrollmentUi::getSubscriptionPriceField($form, $eDateEnrollment, $online, afterVivea: TRUE);

		$h .= DateEnrollmentUi::getTraineeField($form, $eDateEnrollment);
		$h .= DateEnrollmentUi::getPersonalDetailFields($form, $eDateEnrollment);

		$h .= new EnrollmentAnswerUi()->getFields($form, $eDateEnrollment['cEnrollmentQuestion']);
		$h .= new ObjectiveAnswerUi()->getBeforeGroup($form, $eDateEnrollment['cObjective'], $eDateEnrollment['cObjectiveAnswer']);

		return $h;

	}

	protected static function getAccountLine(DateEnrollment $eDateEnrollment): string {
		return s("Vous vous inscrivez avec votre compte, {name}, {email}.", ['name' => $eDateEnrollment->getName(), 'email' => encode($eDateEnrollment->getEmail())]);
	}

	/**
	 * « Se connecter » revient sur cette date, où le compte s'inscrit sous son identité.
	 * `btn-outline-muted`, comme sur les relevés : il ne lit pas `--primary`.
	 */
	protected function getAccountNotice(Date $eDate): string {

		$text = '<b>'.s("Vous avez déjà un compte ?").'</b> '.s("Connectez-vous pour vous inscrire sans avoir à resaisir toutes les informations demandées.");

		if($eDate->hasPriceSubscribed()) {
			$text .= ' '.(($eDate->getPriceSubscribed() === 0.0)
				? s("La formation est gratuite au nom d'une structure qui a un abonnement.")
				: s("La formation coûte {value} au nom d'une structure qui a un abonnement.", \util\TextUi::money($eDate->getPriceSubscribed())));
		}

		$h = '<p>'.$text.'</p>';
		$h .= '<a href="'.self::urlLogin($this->eCommunity, $eDate).'" class="btn btn-outline-muted"'.$this->getBlank().'>'.s("Se connecter").'</a>';

		return \main\DesignUi::getAccentCard('info', NULL, s("{network} gère l'inscription à ses formations avec Ouvretaferme", ['network' => encode($this->eStructureCommunity['name'])]), $h);

	}

	/**
	 * La connexion, qui revient à cette date, où le compte s'inscrit sous son identité et voit son
	 * inscription.
	 */
	public static function urlLogin(\structure\Community $eCommunity, Date $eDate): string {
		return \Lime::getUrl().'/user/log:form?redirect='.urlencode(self::urlDate($eCommunity, $eDate));
	}

	public static function urlSignUp(\structure\Community $eCommunity, Date $eDate): string {
		return \Lime::getUrl().'/inscription?redirect='.urlencode(self::urlDate($eCommunity, $eDate));
	}

	/**
	 * Le formulaire d'une formation de `Course::hasChecks()` quand il n'a rien à envoyer, qui n'inscrit
	 * qu'au nom d'une structure remplissant ses critères. Au visiteur, la connexion revient au
	 * formulaire, où le compte s'inscrit au nom de l'une de ses structures ; la page de connexion propose
	 * aussi de créer un compte. Au compte dont aucune structure ne les remplit, le refus, sans geste :
	 * un refus, une forme (décidé le 2026-11-18).
	 */
	protected function getChecksAccount(Date $eDate, bool $online): string {

		if($online) {
			$h = '<p>'.CourseUi::getChecksRefusal($eDate['course']).'</p>';
		} else {

			$redirect = self::urlQuery(self::urlDate($this->eCommunity, $eDate), ['step' => 2], FALSE);

			$h = '<p>'.s("Cette formation est réservée aux structures qui ont rempli ces critères : {value}. Connectez-vous pour vous inscrire au nom de l'une de vos structures.", CourseUi::getChecksConditions($eDate['course']['checks'])).'</p>';
			$h .= '<a href="'.\Lime::getUrl().'/user/log:form?redirect='.urlencode($redirect).'" class="btn btn-primary"'.$this->getBlank().'>'.s("Se connecter ou créer un compte").'</a>';

		}

		return \main\DesignUi::getAccentCard('info', NULL, s("Inscription avec un compte"), $h, margin: '');

	}

	/**
	 * Le formulaire d'un réseau qui demande un compte (`Community::learningAccount`), ouvert sans
	 * compte : la connexion ou la création du compte revient au formulaire.
	 */
	protected function getAccountFormRequired(Date $eDate): string {

		$h = '<p>'.s("{network} demande un compte pour s'inscrire à ses formations. Votre compte garde votre inscription.", ['network' => encode($this->eStructureCommunity['name'])]).'</p>';
		$h .= '<div class="util-buttons">';
			$h .= '<a href="'.self::urlLogin($this->eCommunity, $eDate).'" class="btn btn-primary"'.$this->getBlank().'>'.s("Se connecter").'</a> ';
			$h .= '<a href="'.self::urlSignUp($this->eCommunity, $eDate).'" class="btn btn-outline-primary"'.$this->getBlank().'>'.s("Créer un compte").'</a>';
		$h .= '</div>';

		return \main\DesignUi::getAccentCard('info', NULL, s("Inscription avec un compte"), $h, margin: '');

	}

	protected function getBlank(): string {
		return $this->embed ? ' target="_blank"' : '';
	}

	/**
	 * La formation en titre, le retour vers la liste ou vers la fiche de `$eDateBack`, et la marque du
	 * type dessous : dans le titre, le badge prendrait sa taille. Le surtitre « Formation » dit ce
	 * qu'est la page, que le bandeau du réseau ne dit pas sur les pages qui s'en passent
	 * (`getPage()`, `$withBanner`, décidé le 2026-11-11) ; il prend le composant des surtitres du
	 * produit (`util-scope-line-title-sm`), à l'écart `util-stack-xs` du titre. `$withCover` pose la photo de la formation à côté du titre, comme sur la fiche d'une
	 * formation en ligne (`CourseUi`, `learning-fiche-head`), au-dessus quand la largeur ne laisse
	 * pas la place aux deux. Elle ne porte aucun texte : le type est déjà sous le titre.
	 * `$withContext` pose sous la marque la ligne qui situe la formation sur sa fiche
	 * (`CourseUi::getFicheContext()`), sur la page de la date seulement : le formulaire
	 * d'inscription et les écrans qui le suivent gardent leur tête courte.
	 */
	public function getCourseTitle(Course $eCourse, Date $eDateBack = new Date(), bool $withCover = FALSE, bool $withContext = FALSE): string {

		$urlBack = $eDateBack->empty() ? self::urlList($this->eCommunity) : self::urlDate($this->eCommunity, $eDateBack);

		$title = '<div class="util-stack util-stack-xs">';
			$title .= '<div class="util-scope-line-title util-scope-line-title-sm">'.s("Formation").'</div>';
			$title .= '<h2 class="mb-0"><a href="'.$this->url($urlBack).'" class="h-back">'.\Asset::icon('arrow-left').'</a>'.encode($eCourse['name']).'</h2>';
		$title .= '</div>';
		$title .= '<p class="mt-1 mb-0">'.CourseUi::getTypeMark($eCourse['type']).'</p>';

		if($withContext) {
			$title .= CourseUi::getFicheContext($eCourse, 'mt-1 mb-0');
		}

		if($withCover) {
			return '<div class="learning-fiche-head mb-0">'.CourseUi::getCover($eCourse, 'learning-cover-lg').'<div>'.$title.'</div></div>';
		}

		return '<div>'.$title.'</div>';

	}

	/**
	 * L'écran qui suit l'envoi, à la place du formulaire : ce qu'est devenue la demande, la pile de la
	 * date avec ses places, et la carte du compte. Ni jeton ni geste d'annulation : ils ne partent
	 * que dans l'e-mail. L'état dit est celui que `createPublic()` a posé, le même pour une adresse
	 * déjà inscrite que pour une neuve. Un compte connecté, qui a écrit la ligne sous son compte
	 * (`getPublicCreateElement()`), la retrouve par l'adresse nue de la date, comme depuis sa carte
	 * (`getListAction()`).
	 */
	public function getSent(DateEnrollment $eDateEnrollment): string {

		$eDateEnrollment->expects(['date' => ['course' => ['lessons']]]);

		$eDate = $eDateEnrollment['date'];

		$community = encode($this->eStructureCommunity['name']);
		$email = encode($eDateEnrollment->getEmail());
		$firstName = encode($eDateEnrollment->getFirstName() ?? $eDateEnrollment->getLastName());

		[$title, $text] = match($eDateEnrollment['status']) {
			DateEnrollment::REQUESTED => [
				s("Demande envoyée, merci {value}", $firstName),
				s("{community} confirme chaque inscription. Un e-mail vous le dira à {email}, avec le lien pour annuler si vous ne pouvez plus venir.", ['community' => $community, 'email' => $email])
			],
			DateEnrollment::CONFIRMED => [
				s("Votre place est réservée, merci {value}", $firstName),
				s("Un e-mail vient de partir à {email}, avec le lien pour annuler si vous ne pouvez plus venir.", ['email' => $email]).DateEnrollmentUi::getPaymentOffline($eDateEnrollment, $community)
			],
			DateEnrollment::WAITING => [
				s("Vous êtes sur la liste d'attente, merci {value}", $firstName),
				DateEnrollmentUi::getWaitingReason($eDate).' '.(DateEnrollmentUi::hasWaitingAdvance($this->eCommunity, $eDate)
					? DateEnrollmentUi::getWaitingAdvance($eDate)
					: s("Si une place se libère, {community} peut vous la donner, et un e-mail vous le dira à {email}.", ['community' => $community, 'email' => $email]))
			],
		};

		$h = '<div id="learning-public-steps">';

			$h .= $this->getCourseTitle($eDate['course']);

			$h .= '<div class="util-block-success mt-2 mb-2">';
				$h .= '<h3>'.$title.'</h3>';
				$h .= '<p>'.$text.'</p>';
			$h .= '</div>';

			$h .= '<div class="util-deck mb-1">';
				$h .= \main\DesignUi::getDeckHeadVisual(\util\DateUi::calendar($eDate['startAt']), DateUi::getDays($eDate), DateUi::getLine($eDate), more: self::getFigures($eDate, withViveaFull: $eDateEnrollment->isOpenFarmer() === FALSE, eDateEnrollment: $eDateEnrollment));
			$h .= '</div>';

			if($eDateEnrollment['user']->notEmpty()) {
				$h .= '<a href="'.$this->url(self::urlDate($this->eCommunity, $eDate)).'" class="btn btn-outline-primary">'.self::getMineLink($eDateEnrollment['status']).'</a>';
			} else if($eDate['course']['lessons'] > 0) {
				$h .= $this->getAccountCard($eDateEnrollment);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La page d'une inscription ouverte par le lien de l'e-mail : l'état de la ligne en badge sur la
	 * pile de la date, comme sur la fiche du membre, et « Annuler » tant que la ligne l'accepte (un
	 * lien d'e-mail n'écrit rien, c'est ce bouton qui poste). Une ligne annulée dit par qui et quand,
	 * et rend le chemin vers les autres formations.
	 *
	 * Le compte connecté hors du réseau y arrive aussi depuis la date où il a une ligne ouverte, que
	 * cette ligne ait un jeton ou non, venue de la fiche du temps où il était du réseau : sans jeton,
	 * il l'annule par la date, sous son compte (`public.p.php`), et la page se repeint sous son `id`.
	 */
	public function getEnrollment(DateEnrollment $eDateEnrollment): string {

		$eDate = $eDateEnrollment['date'];

		$h = '<div id="learning-public-enrollment">';

			$h .= $this->getCourseTitle($eDate['course']);

			$h .= '<div class="mt-2">';

				if($eDateEnrollment['status'] === DateEnrollment::CANCELED) {
					$h .= '<div class="util-block mb-2">'.$this->getCanceled($eDateEnrollment).'</div>';
				}

				$h .= $this->getEnrollmentDeck($eDateEnrollment);

				$level = (
					$eDateEnrollment['token'] !== NULL and
					$eDateEnrollment->acceptLevel()
				);

				if(
					$eDateEnrollment['token'] !== NULL and
					$eDateEnrollment->acceptCommit()
				) {
					$h .= $this->getCommit($eDateEnrollment, $level);
				} else if($level) {
					$h .= $this->getLevel($eDateEnrollment);
				}

				if($eDateEnrollment['status'] === DateEnrollment::CANCELED) {
					$h .= '<a href="'.$this->url(self::urlList($this->eCommunity)).'" class="btn btn-outline-primary mt-1">'.s("Voir les prochaines formations").'</a>';
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le lien d'une ligne sans compte, à l'adresse d'un compte, suivi sans session ou avec un autre
	 * compte (page `public`, `$getByToken`). Ni l'adresse ni le fait qu'elle ait un compte ne
	 * s'affichent : un lien transmis ou intercepté n'en apprendrait rien (décidé le 2026-12-05). Les
	 * deux boutons finissent sur la page de la date (`urlLogin()`), jamais sur le jeton, que la
	 * connexion peut supprimer en fondant la ligne dans celle du compte
	 * (`DateEnrollmentLib::attachByUser()`). Connecté à un autre compte, la personne se déconnecte par
	 * le formulaire du menu du compte, qui passe ensuite à la connexion.
	 */
	public function getAccountRequired(DateEnrollment $eDateEnrollment, bool $logged): string {

		$h = '<div id="learning-public-enrollment">';

			$h .= $this->getCourseTitle($eDateEnrollment['date']['course']);

			$h .= '<div class="util-block-info mt-2">';

				$urlLogin = self::urlLogin($this->eCommunity, $eDateEnrollment['date']);

				if($logged) {

					$h .= '<p>'.s("Ce lien correspond à un autre compte que celui avec lequel vous êtes connecté. Changez de compte pour voir votre inscription.").'</p>';

					$form = new \util\FormUi();

					$h .= $form->openUrl(\Lime::getUrl().'/user/log:out', $this->embed ? ['target' => '_blank'] : []);
						$h .= $form->hidden('redirect', $urlLogin);
						$h .= '<button type="submit" class="btn btn-primary">'.s("Changer de compte").'</button>';
					$h .= $form->close();

				} else {
					$h .= '<p>'.s("Connectez-vous avec le compte de l'adresse e-mail qui a reçu ce lien pour voir votre inscription.").'</p>';
					$h .= '<a href="'.$urlLogin.'" class="btn btn-primary"'.$this->getBlank().'>'.s("Me connecter").'</a>';
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La personne que l'équipe a ajoutée à une place gratuite coche ici les engagements et les
	 * conditions que le tunnel lui aurait fait cocher, sauf l'annulation au plus tôt, qui tient au
	 * statut VIVEA (`DateEnrollmentUi::getCommitmentFields()`). Le niveau de départ, facultatif, part
	 * avec eux tant que la grille est ouverte (`$level`).
	 */
	protected function getCommit(DateEnrollment $eDateEnrollment, bool $level): string {

		$form = new \util\FormUi(['columns' => 1]);

		$h = $form->openAjax(self::urlEnrollment($this->eCommunity, $eDateEnrollment['token']).'/:doCommit');

			if($this->embed) {
				$h .= $form->hidden('embed', 1);
			}

			if($level) {
				$h .= $this->getLevelFields($form, $eDateEnrollment);
			}

			$h .= new DateEnrollmentUi()->getCommitmentFields($form, $eDateEnrollment);
			$h .= $form->group(content: $form->submit(s("Confirmer ma venue")));

		$h .= $form->close();

		return $h;

	}

	/**
	 * Le niveau de départ seul, pour qui s'est inscrit sans le donner ou veut le reprendre, jusqu'au
	 * début de la date (`DateEnrollment::acceptLevel()`). Un niveau déjà donné se relit avec son jour.
	 */
	protected function getLevel(DateEnrollment $eDateEnrollment): string {

		$form = new \util\FormUi(['columns' => 1]);

		$h = $form->openAjax(self::urlEnrollment($this->eCommunity, $eDateEnrollment['token']).'/:doLevel');

			if($this->embed) {
				$h .= $form->hidden('embed', 1);
			}

			$h .= $this->getLevelFields($form, $eDateEnrollment);

			if($eDateEnrollment['cObjectiveAnswer']->notEmpty()) {
				$h .= '<p class="util-annotation">'.s("Indiqué le {value}", \util\DateUi::textual($eDateEnrollment['cObjectiveAnswer']->first()['createdAt'], \util\DateUi::DATE)).'</p>';
			}

			$h .= $form->group(content: $form->submit(s("Enregistrer mon niveau")));

		$h .= $form->close();

		return $h;

	}

	/**
	 * Sur la page de l'inscription, la forme de la confirmation de venue voisine : un titre, puis la
	 * grille seule.
	 */
	protected function getLevelFields(\util\FormUi $form, DateEnrollment $eDateEnrollment): string {

		$h = '<h3 class="mt-2">'.s("Votre niveau de départ").'</h3>';
		$h .= new ObjectiveAnswerUi()->getBeforeFields($form, $eDateEnrollment['cObjective'], $eDateEnrollment['cObjectiveAnswer']);

		return $h;

	}

	/**
	 * L'avis par le lien d'une inscription (lot L15c), pour une personne sans compte ou non connectée :
	 * le formulaire quand la ligne ouvre l'avis, sinon la raison, jamais une erreur, le lien venant
	 * d'un e-mail. Un avis déjà donné s'y modifie et s'y retire.
	 */
	public function getReview(DateEnrollment $eDateEnrollment, Review $eReview): string {

		$eDate = $eDateEnrollment['date'];
		$url = ReviewUi::urlPublic($this->eCommunity, $eDateEnrollment['token']);

		$h = '<div id="learning-public-review">';

			$h .= $this->getCourseTitle($eDate['course']);

			$refusal = ReviewUi::getRefusal($eDateEnrollment, $eReview);

			if($refusal !== NULL) {

				$h .= '<div class="util-block-info mt-2">';
					$h .= \Asset::icon('info-circle', ['class' => 'util-block-icon']);
					$h .= '<div class="util-block-info-text">'.$refusal.'</div>';
				$h .= '</div>';

			} else {

				// Le lieu, seulement quand toutes les séances s'y sont tenues.
				$place = ($eDate->getModes() === [DateSequence::ONSITE]) ? DateUi::getWhere($eDate) : NULL;
				$day = mb_strtolower(DateUi::getDays($eDate));

				// Hors catalogue public, l'avis n'est lu que par le réseau (lot glacons-parcours, choix 4 bis B).
				$catalog = $eDate['course']->isInCatalog();

				$form = new \util\FormUi();

				$h .= '<div class="util-block mt-2">';

					$h .= '<p class="mb-1">'.(($place === NULL)
						? s("Vous avez suivi la formation {day}.", ['day' => $day])
						: s("Vous avez suivi la formation {day} à {place}.", ['day' => $day, 'place' => $place])
					).'</p>';

					if($eReview->exists()) {
						$h .= '<p class="util-annotation">'.($catalog
							? s("Publié le {value}.", \util\DateUi::textual($eReview['createdAt'], \util\DateUi::DATE))
							: s("Donné le {date}, lu par {network}.", ['date' => \util\DateUi::textual($eReview['createdAt'], \util\DateUi::DATE), 'network' => encode($this->eStructureCommunity['name'])])
						).'</p>';
					}

					$h .= $form->openAjax($url.'/:doReview', ['class' => 'form-columns form-columns-33 form-columns-xs']);

						if($this->embed) {
							$h .= $form->hidden('embed', 1);
						}

						$h .= new ReviewUi()->getFields($form, $eReview);

						$h .= $form->group(
							content: $form->submit($eReview->exists() ? s("Enregistrer") : ($catalog ? s("Publier l'avis") : s("Envoyer l'avis")))
						);

					$h .= $form->close();

				$h .= '</div>';

				if($eReview->exists()) {
					$h .= '<a data-ajax="'.$url.'/:doDelete" '.($this->embed ? 'post-embed="1" ' : '').'class="btn btn-sm btn-outline-primary mt-1" data-confirm="'.($catalog ? s("Retirer votre avis ? Votre note et votre commentaire seront supprimés de la fiche de la formation.") : s("Retirer votre avis ? Votre note et votre commentaire seront supprimés.")).'" data-waiter>'.s("Retirer mon avis").'</a>';
				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce qui suit l'envoi ou le retrait, à la place du formulaire : le lien reste valable, il se
	 * rouvre pour modifier ou pour donner un nouvel avis.
	 */
	public function getReviewSent(DateEnrollment $eDateEnrollment, Review $eReview, bool $deleted): string {

		$firstName = $eDateEnrollment->getFirstName();
		$catalog = $eDateEnrollment['date']['course']->isInCatalog();

		$h = '<div id="learning-public-review">';

			$h .= $this->getCourseTitle($eDateEnrollment['date']['course']);

			$h .= '<div class="util-block-success mt-2 mb-2">';

				if($deleted) {
					$h .= '<h3>'.s("Votre avis est retiré").'</h3>';
					$h .= '<p class="mb-0">'.($catalog
						? s("Il ne paraît plus sur la fiche de la formation. Ce lien reste valable pour en donner un nouveau.")
						: s("Ce lien reste valable pour en donner un nouveau.")
					).'</p>';
				} else if($catalog) {
					$h .= '<h3>'.(($firstName === NULL) ? s("Merci, votre avis est publié") : s("Merci {value}, votre avis est publié", encode($firstName))).'</h3>';
					$h .= '<p class="mb-0">'.s("Il paraît sur la fiche de la formation, sous « {value} ». Ce lien reste valable pour le modifier.", encode($eReview->getAuthorName())).'</p>';
				} else {
					$h .= '<h3>'.(($firstName === NULL) ? s("Merci, votre avis est enregistré") : s("Merci {value}, votre avis est enregistré", encode($firstName))).'</h3>';
					$h .= '<p class="mb-0">'.s("{network} le lit. Ce lien reste valable pour le modifier.", ['network' => encode($this->eStructureCommunity['name'])]).'</p>';
				}

			$h .= '</div>';

			$h .= '<a href="'.$this->url(ReviewUi::urlPublic($this->eCommunity, $eDateEnrollment['token'])).'" class="btn btn-outline-primary">'.($deleted ? s("Donner un avis") : s("Modifier mon avis")).'</a>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le questionnaire de satisfaction par le lien de son e-mail : ses questions, copiées sur la date à
	 * l'envoi, tant qu'il est ouvert ; sinon ce qui le ferme, jamais une erreur. Les réponses ne se
	 * modifient pas : la restitution d'une date peut déjà avoir été lue.
	 */
	public function getSurvey(DateEnrollment $eDateEnrollment, \Collection $cSurveyQuestion): string {

		$eDate = $eDateEnrollment['date'];

		$h = '<div id="learning-public-survey">';

			if($eDateEnrollment['surveyAnswered']) {

				$h .= $this->getSurveyTitle($eDate['course']);
				$h .= $this->getSurveyDone(s("Vous avez déjà répondu"), s("Vos réponses sont enregistrées. Vous ne pouvez plus les modifier."));

			} else if($eDateEnrollment->acceptAnswerSurvey() === FALSE) {

				$h .= $this->getSurveyTitle($eDate['course']);

				$h .= '<div class="util-block-info mt-2">';
					$h .= \Asset::icon('info-circle', ['class' => 'util-block-icon']);
					$h .= '<div class="util-block-info-text">'.s("Ce questionnaire est clos depuis le {value}, il ne reçoit plus de réponses.", \util\DateUi::textual($eDate->getSurveyClosedAt(), \util\DateUi::DATE)).'</div>';
				$h .= '</div>';

			} else {

				$h .= $this->getSurveyTitle($eDate['course'], s("Vous avez participé à {course} {day}, donnez votre avis", [
					'course' => encode($eDate['course']['name']),
					'day' => DateEnrollmentUi::getDayOn($eDateEnrollment)
				]));

				$form = new \util\FormUi();

				$h .= '<div class="util-block mt-2">';

					$h .= '<h3>'.p("Votre avis en {value} question", "Votre avis en {value} questions", $cSurveyQuestion->count()).'</h3>';
					$h .= '<p class="util-annotation">'.s("Vous pouvez répondre jusqu'au {value}.", \util\DateUi::textual($eDate->getSurveyClosedAt(), \util\DateUi::DATE)).'</p>';

					if($eDate['surveyIntro'] !== NULL) {
						$h .= '<div class="mb-2">'.new \editor\EditorUi()->value($eDate['surveyIntro']).'</div>';
					}

					$h .= $form->openAjax(self::urlSurvey($this->eCommunity, $eDateEnrollment['token']).'/:doSurvey', ['class' => 'form-columns form-columns-33 form-columns-xs', 'onrender' => 'LearningPublic.watchSurvey(this)']);

						if($cSurveyQuestion->find(fn(SurveyQuestion $eSurveyQuestion) => $eSurveyQuestion['required'])->notEmpty()) {
							$h .= $form->asteriskInfo();
						}

						if($this->embed) {
							$h .= $form->hidden('embed', 1);
						}

						foreach($cSurveyQuestion as $eSurveyQuestion) {
							$h .= $this->getSurveyField($form, $eSurveyQuestion);
						}

						$h .= $form->group(content: $form->submit(s("Envoyer mes réponses"), [
							'class' => 'btn btn-primary btn-lg',
							'data-confirm-unanswered' => s("Vous n'avez pas répondu à toutes les questions. Vous ne pourrez plus modifier vos réponses après l'envoi. Envoyer quand même ?")
						]));

					$h .= $form->close();

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce qui suit l'envoi des réponses, à la place du formulaire.
	 */
	public function getSurveySent(DateEnrollment $eDateEnrollment): string {

		$h = '<div id="learning-public-survey">';
			$h .= $this->getSurveyTitle($eDateEnrollment['date']['course']);
			$h .= $this->getSurveyDone(s("Merci pour vos réponses"), s("Le réseau {value} les a reçues.", encode($this->eStructureCommunity['name'])));
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le titre du questionnaire tient la place du nom de la formation, qu'il contient : la formation
	 * n'est nommée qu'une fois sur la page.
	 */
	protected function getSurveyTitle(Course $eCourse, ?string $title = NULL): string {

		$h = '<div>';
			$h .= '<div class="util-stack util-stack-xs">';
				if($title === NULL) {
					$h .= '<div class="util-scope-line-title util-scope-line-title-sm">'.s("Formation").'</div>';
				}
				$h .= '<h2 class="mb-0">'.($title ?? encode($eCourse['name'])).'</h2>';
			$h .= '</div>';
			$h .= '<p class="mt-1 mb-0">'.CourseUi::getTypeMark($eCourse['type']).'</p>';
		$h .= '</div>';

		return $h;

	}

	protected function getSurveyDone(string $title, string $text): string {

		$h = '<div class="util-block-success mt-2">';
			$h .= '<h4>'.$title.'</h4>';
			$h .= '<p class="mb-0">'.$text.'</p>';
		$h .= '</div>';

		$h .= '<p><a href="'.$this->url(self::urlList($this->eCommunity)).'" class="btn btn-outline-primary">'.s("Voir les formations du réseau").'</a></p>';

		return $h;

	}

	/**
	 * Le champ d'une question, nommé `survey[<question>]` pour que la page le retire du journal des
	 * erreurs, son groupe nommé d'après les propriétés de la réponse, où `buildIndex()` range ses
	 * refus (`SurveyAnswerLib::buildByQuestions()`). Un choix se poste par son rang.
	 */
	protected function getSurveyField(\util\FormUi $form, SurveyQuestion $eSurveyQuestion): string {

		$id = $eSurveyQuestion['id'];
		$name = 'survey['.$id.']';

		$label = encode($eSurveyQuestion['label']);

		if($eSurveyQuestion['required']) {
			$label .= ' '.\util\FormUi::asterisk();
		}

		$field = match($eSurveyQuestion['type']) {
			SurveyQuestion::SCALE => $form->segments($name, array_combine(range(1, 5), range(1, 5)), attributes: ['class' => 'util-segments-scale']).
				'<div class="util-segments-scale-ends util-annotation"><span>'.encode($eSurveyQuestion['scaleLow']).'</span><span>'.encode($eSurveyQuestion['scaleHigh']).'</span></div>',
			SurveyQuestion::SINGLE => $form->choices($name, $this->getSurveyChoices($eSurveyQuestion), attributes: ['class' => 'util-choices-cards util-choices-solid']).
				($eSurveyQuestion['other'] ? $form->text('surveyOther['.$id.']', attributes: ['class' => 'mt-1', 'placeholder' => s("À préciser")]) : ''),
			SurveyQuestion::MULTIPLE => $form->choices($name, $this->getSurveyChoices($eSurveyQuestion), attributes: ['class' => 'util-choices-cards util-choices-solid', 'multiple' => TRUE]),
			SurveyQuestion::TEXT => $form->text($name),
			SurveyQuestion::LONG => $form->textarea($name),
		};

		$attributes = ['data-wrapper' => 'value['.$id.'] other['.$id.']'];

		// `LearningPublic.watchSurvey()` laisse au serveur le refus d'une question obligatoire restée vide.
		if($eSurveyQuestion['required']) {
			$attributes['data-survey-required'] = '1';
		}

		return $form->group($label, $field, $attributes);

	}

	/**
	 * Les cartes d'un choix, chacune sous son rang, et « Autre » quand un choix unique l'accepte, comme
	 * SurveyAnswer le lit : son champ « À préciser » va sous les cartes, pour qu'elles gardent toutes la même
	 * hauteur. Une carte n'a pas d'image, FormUi::choices() attend la clé.
	 */
	protected function getSurveyChoices(SurveyQuestion $eSurveyQuestion): array {

		$choices = [];

		foreach($eSurveyQuestion['choices'] as $rank => $choice) {
			$choices[$rank] = ['label' => encode($choice), 'image' => ''];
		}

		if($eSurveyQuestion['type'] === SurveyQuestion::SINGLE and $eSurveyQuestion['other']) {
			$choices[SurveyAnswer::OTHER] = ['label' => s("Autre"), 'image' => ''];
		}

		return $choices;

	}

	protected function getCanceled(DateEnrollment $eDateEnrollment): string {
		return DateEnrollmentUi::getCanceledText($eDateEnrollment, encode($this->eStructureCommunity['name']));
	}

	/**
	 * La pile de la date, l'état d'une ligne ouverte en badge près du titre, et le geste
	 * d'annulation : par le jeton quand la ligne en a un, par la date sinon, ce qui n'arrive qu'au
	 * compte connecté qui la tient, seul à qui la page la montre. Le lien d'une visio ne se montre
	 * qu'à une place confirmée, comme sur la fiche.
	 */
	protected function getEnrollmentDeck(DateEnrollment $eDateEnrollment): string {

		$eDate = $eDateEnrollment['date'];

		$title = DateUi::getDays($eDate);

		if($eDateEnrollment->isOpen()) {
			[$label, $class] = DateEnrollmentUi::getMineTexts($eDateEnrollment['status']);
			$title .= ' <span class="badge '.$class.'">'.$label.'</span>';
		}

		$more = DateEnrollmentUi::getWaitingEnded($eDateEnrollment, $this->eCommunity);

		// Le prix d'une place demandée ou confirmée, que la personne réglera au réseau : la liste d'attente
		// ne promet aucune place, donc aucun prix
		if(in_array($eDateEnrollment['status'], [DateEnrollment::REQUESTED, DateEnrollment::CONFIRMED], TRUE)) {

			$offline = DateEnrollmentUi::getPaymentOfflineText($eDateEnrollment, encode($this->eStructureCommunity['name']));

			if($offline !== NULL) {
				$more .= '<div class="util-annotation mt-1">'.$offline.'</div>';
			}

		}

		// Plusieurs ventes ne disent pas si leur somme paie la place : la phrase ne juge pas le montant.
		if($eDateEnrollment->isPaymentUnmatched()) {
			$more .= '<div class="util-annotation mt-1">'.($eDateEnrollment->isPaidBySeveralSales()
				? s("Plusieurs règlements ont été reçus pour cette place, {value} va les reprendre avec vous.", encode($this->eStructureCommunity['name']))
				: s("Le règlement reçu ne correspond pas au prix de la place, {value} va le reprendre avec vous.", encode($this->eStructureCommunity['name']))
			).'</div>';
		}

		$doors = '';

		// Une place ajoutée par l'équipe qui doit encore son prix se paie par son jeton, sauf
		// remboursée ou à vérifier (`CommunityLib::fillRefunded()`, `fillPaidSale()`, posés par la page)
		if(
			$eDateEnrollment['token'] !== NULL and
			$eDateEnrollment->acceptPay() and
			$eDateEnrollment->isRefunded() === FALSE and
			$eDateEnrollment->isPaymentUnmatched() === FALSE
		) {

			$doors .= '<div class="util-deck-doors">';
				$doors .= '<a data-ajax="'.self::urlEnrollment($this->eCommunity, $eDateEnrollment['token']).'/:doPay" '.($this->embed ? 'post-embed="1" ' : '').'class="btn btn-primary" data-waiter>'.s("Payer {value}", \util\TextUi::money($eDateEnrollment['price'])).'</a>';
			$doors .= '</div>';

		}

		if($eDateEnrollment->acceptCancelMine()) {

			[, , $action, $confirm] = DateEnrollmentUi::getMineTexts($eDateEnrollment['status'], $eDateEnrollment['losesLessons']);

			$urlCancel = ($eDateEnrollment['token'] === NULL)
				? self::urlDate($this->eCommunity, $eDate).'/:doCancel'
				: self::urlEnrollment($this->eCommunity, $eDateEnrollment['token']).'/:doCancel';

			$doors .= '<div class="util-deck-doors util-deck-doors-start-xs-down">';
				$doors .= '<a data-ajax="'.$urlCancel.'" '.($this->embed ? 'post-embed="1" ' : '').'class="btn btn-outline-primary" data-confirm="'.$confirm.'" data-waiter>'.$action.'</a>';
			$doors .= '</div>';

		}

		// L'attestation de présence d'une formation sans leçon (lot L8f) se télécharge par le jeton
		// de la place, son seul accès sans compte. Une date pointée est finie : la place ne
		// s'annule plus, les deux portes ne se croisent pas.
		if(
			$eDateEnrollment['token'] !== NULL and
			$eDateEnrollment->acceptPresenceAttestation()
		) {

			$doors .= '<div class="util-deck-doors">';
				$doors .= '<a href="'.self::urlEnrollment($this->eCommunity, $eDateEnrollment['token']).'/attestation" class="btn btn-light" data-ajax-download data-waiter>'.\Asset::icon('download').' '.s("Attestation de présence").'</a>';
			$doors .= '</div>';

		}

		$h = '<div class="util-deck mb-1">';
			$h .= \main\DesignUi::getDeckHeadVisual(\util\DateUi::calendar($eDate['startAt']), $title, DateUi::getLine($eDate, $eDateEnrollment), more: $more, after: $doors);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les leçons se suivent avec un compte : créé à la même adresse, il reprend l'inscription à la
	 * première connexion (`UserObserverLib::logIn()`, arbitrage 1 a), et une place confirmée ouvre
	 * la formation (`Course::canRead()`, arbitrage 3 a). La carte tient à ces deux arbitrages et se
	 * retirerait avec eux. Elle ne paraît que sur une formation qui a des leçons (`course.lessons`,
	 * posé par `DateEnrollmentLib::fillLessons()`) : un présentiel sans leçon se suit sans compte.
	 */
	/**
	 * Une adresse qui a déjà un compte est invitée à se connecter, jamais à en créer un second
	 * (`accountExists`, posé par la page comme pour l'e-mail).
	 */
	protected function getAccountCard(DateEnrollment $eDateEnrollment): string {

		$eDateEnrollment->expects(['accountExists']);

		if($eDateEnrollment['accountExists']) {

			$h = '<p>'.s("Connectez-vous avec l'adresse {value}. Votre compte reprendra cette inscription, et les leçons de la formation s'ouvriront dès que votre place sera confirmée.", encode($eDateEnrollment->getEmail())).'</p>';
			$h .= '<a href="'.self::urlLogin($this->eCommunity, $eDateEnrollment['date']).'" class="btn btn-outline-primary"'.$this->getBlank().'>'.s("Se connecter").'</a>';

			return \main\DesignUi::getAccentCard('info', NULL, s("Vous avez déjà un compte"), $h, margin: 'mt-2');

		}

		$h = '<p>'.s("Créez votre compte avec l'adresse {value}. Il reprendra cette inscription, et les leçons de la formation s'ouvriront dès que votre place sera confirmée.", encode($eDateEnrollment->getEmail())).'</p>';
		$h .= '<a href="'.\Lime::getUrl().'/inscription" class="btn btn-outline-primary"'.$this->getBlank().'>'.s("Créer mon compte").'</a>';

		return \main\DesignUi::getAccentCard('info', NULL, s("Les leçons se suivent avec un compte"), $h, margin: 'mt-2');

	}

}
?>
