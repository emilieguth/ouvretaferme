<?php
namespace amap;

/**
 * Les inscriptions aux postes de permanence, côté adhérent : « Mes permanences » (planche du lot 5,
 * écran 5.1), et le panneau par lequel le bureau inscrit quelqu'un (4.2).
 *
 * Côté bureau, la liste des inscrits d'un poste vit dans le panneau du poste (`DutyUi::update()`) :
 * une inscription n'a pas d'écran à elle, elle se lit sous ce qu'elle tient.
 */
class VolunteerUi {

	/**
	 * Combien d'adhérents le panneau du bureau déplie avant de compter les suivants. Le tri met le
	 * moins servi en tête (H-8), donc la tête de liste est ce que le bureau vient chercher ; au delà,
	 * c'est un nom précis qu'il cherche, et le champ le trouve.
	 */
	protected const PANEL_CUSTOMERS = 10;

	public static function url(\structure\Structure $eStructure): string {
		return '/amap/'.$eStructure['id'].'/permanences';
	}

	public static function urlAbsolute(\structure\Structure $eStructure): string {
		return \Lime::getUrl().self::url($eStructure);
	}

	/**
	 * `origin` dit d'où part le geste, et donc ce que sa réponse doit remplacer : la ligne de la date sur
	 * l'écran du bureau (`duty`, depuis la case du poste comme depuis son panneau), ou l'écran de
	 * l'adhérent (`volunteer`). Elle voyage du lien jusqu'au POST, le formulaire la
	 * réémettant en champ caché. Elle ne se déduit jamais de l'acteur, qui peut être le même des deux
	 * côtés. Toute autre origine, comme le bloc des permanences de l'accueil (`dashboard`), retombe sur
	 * le rechargement de la page. Le filtre de la page Permanences voyage avec elle
	 * (`DutyUi::getFilterParameter()`).
	 */
	public static function urlCreate(Duty $eDuty, string $origin, ?string $filter = NULL): string {
		return '/amap/volunteer:create?duty='.$eDuty['id'].'&origin='.$origin.DutyUi::getFilterParameter($filter);
	}

	/**
	 * Le nom d'un adhérent sur les écrans des permanences, en texte brut : prénom puis nom, tels qu'il
	 * les a saisis. Le nom de la fiche (`Customer.name`) écrit le nom en capitales pour toute la vente
	 * (`selling\CustomerLib::fillName()`), ce qui, dans une liste de permanenciers, crie un nom sur deux.
	 * Une fiche qui n'a pas les deux garde son nom de fiche.
	 */
	public static function getCustomerName(\selling\Customer $eCustomer): string {

		return ($eCustomer['firstName'] !== NULL and $eCustomer['lastName'] !== NULL)
			? $eCustomer['firstName'].' '.$eCustomer['lastName']
			: $eCustomer->getName();

	}

	/** Le nom d'un inscrit, et ce que le collectif doit savoir de lui : une fiche retirée reste inscrite. */
	public static function getName(Volunteer $eVolunteer): string {

		$eCustomer = $eVolunteer['customer'];

		$h = encode(self::getCustomerName($eCustomer));

		if($eCustomer['status'] !== \selling\Customer::ACTIVE) {
			$h .= ' <span class="badge badge-neutral">'.s("ancien adhérent").'</span>';
		}

		return $h;

	}

	/**
	 * L'écran de l'adhérent, dans l'ordre de la planche 5.1 : la prochaine permanence en carte, la
	 * période comptée sous elle (`VolunteerLib::getPeriodByCustomer()`), ce qu'il tient après elle, puis
	 * ce qui reste à prendre.
	 *
	 * La carte et les tableaux ne se ressemblent pas, et c'est voulu : ce que l'adhérent tient et ce
	 * qu'il pourrait prendre ne demandent pas la même attention.
	 */
	public function get(\structure\Structure $eStructure, Configuration $eConfiguration, \selling\Customer $eCustomer, Volunteer $eVolunteerNext, \Collection $cVolunteer, \Collection $cVolunteerAfter, array $counts, ?int $dutiesRequired, array $period, \Collection $cDutyOpen, \Collection $cDistributionOpen, \Collection $cPointOpen, int $distributionsLater): string {

		\Asset::css('amap', 'volunteer.css');
		\Asset::css('amap', 'duty.css');

		$h = $this->getMine($eStructure, $eConfiguration, $eVolunteerNext, $cVolunteer, $cVolunteerAfter, $counts, $dutiesRequired, $period, $cDutyOpen);
		$h .= $this->getOpen($eCustomer, $cDistributionOpen, $cPointOpen, $distributionsLater);

		return $h;

	}

	/**
	 * Ce que l'adhérent tient : la carte de tête, la période et ce qui vient après elle, chacune sous son
	 * identifiant.
	 *
	 * Une inscription n'y fait qu'arriver des lignes, et le bloc revient entier. Une désinscription en
	 * retire une, dont la copie s'efface à sa place dans la période : la table doit rester dans la page
	 * pour la porter, donc la réponse remplace la carte, le titre avec son bilan et les lignes un à un
	 * (`view/volunteer.v.php`). Ce qui vient après la période revient entier.
	 */
	public function getMine(\structure\Structure $eStructure, Configuration $eConfiguration, Volunteer $eVolunteerNext, \Collection $cVolunteer, \Collection $cVolunteerAfter, array $counts, ?int $dutiesRequired, array $period, \Collection $cDutyOpen): string {

		$h = '<div id="amap-volunteer-mine">';
			$h .= $this->getHead($eStructure, $eConfiguration, $eVolunteerNext, $cVolunteer, $dutiesRequired, $period, $cDutyOpen, $counts['exempt']);
			$h .= '<div id="amap-volunteer-period">'.$this->getPeriodInside($eStructure, $eConfiguration, $eVolunteerNext, $cVolunteer, $counts, $dutiesRequired, $period).'</div>';
			$h .= '<div id="amap-volunteer-after">'.$this->getAfterInside($eVolunteerNext, $cVolunteerAfter, $period).'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Quand la période n'a aucune ligne, la tête dit ce que la charte demande et, l'adhésion échue, qu'elle
	 * a pris fin et comment la renouveler : sans tableau ni titre de période en dessous, c'est le seul bloc
	 * où ces phrases se lisent. Avec des lignes, c'est le titre de la période qui les porte
	 * (`getPeriodTitle()`), et jamais les deux à la fois.
	 *
	 * La phrase n'a pas la même forme selon le bloc. Sans carte, elle ouvre le texte du bloc vide, qui dit
	 * déjà qu'il n'y a rien : elle n'a qu'à donner la part. Sous une carte, la permanence montrée vient
	 * après la fin de l'adhésion, et la phrase doit dire que l'adhésion n'en compte aucune.
	 *
	 * Un adhérent que le bureau dispense (`$exempt`) et qui n'a aucune ligne sur la période n'a pas de titre
	 * de période pour porter sa pastille : le bloc vide lui dit la dispense à la place de la charte.
	 */
	public function getHead(\structure\Structure $eStructure, Configuration $eConfiguration, Volunteer $eVolunteerNext, \Collection $cVolunteer, ?int $dutiesRequired, array $period, \Collection $cDutyOpen, bool $exempt): string {

		$empty = $cVolunteer->empty();

		$h = '<div id="amap-volunteer-next">';

			$h .= $eVolunteerNext->empty()
				? $this->getNothing($eStructure, $eConfiguration, $period, $cDutyOpen, $empty ? $dutiesRequired : NULL, $empty, $exempt)
				: $this->getNext($eStructure, $eConfiguration, $eVolunteerNext, $period, $empty ? $dutiesRequired : NULL, $empty);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Rien devant. Chaque texte dit une chose différente : l'adhésion a pris fin, ou le bureau compose les
	 * permanences, ou tout est pourvu, ou des postes restent et le tableau du dessous porte le geste.
	 *
	 * Quand la période n'a aucune ligne (`$empty`) et que la charte fixe une part (`$dutiesRequired`), sa
	 * phrase précède le texte : ce que la charte demande se lit avant ce qui reste à prendre. Une adhésion
	 * échue dit d'abord qu'elle l'est, la phrase passant alors au passé, puis comment la renouveler
	 * (`getRenewAction()`) ; quand la période a des lignes, c'est son titre qui porte la fin et le
	 * renouvellement, dits une seule fois sur la page, et le bloc ne garde que son titre.
	 *
	 * Hors inscription libre, la page ne cherche même pas les places ouvertes, l'adhérent ne pouvant
	 * rien en faire : la collection vide ne dit alors rien de ce qui reste à pourvoir.
	 *
	 * Ce bloc ne parle que de l'à-venir : les permanences déjà tenues restent dans le bloc de la
	 * période, qui se rend à côté de lui. Dire les permanences assurées à l'adhérent dont l'adhésion a
	 * pris fin le promettrait à celui qui n'a pas tenu son engagement (O10).
	 */
	protected function getNothing(\structure\Structure $eStructure, Configuration $eConfiguration, array $period, \Collection $cDutyOpen, ?int $dutiesRequired, bool $empty, bool $exempt): string {

		$texts = [];
		$actions = '';

		if($period['over']) {

			// Une période qui a des lignes dit déjà sa fin et son renouvellement dans son titre
			// (`getPeriodTitle()`) : le bloc se tait alors, pour qu'ils ne se lisent qu'une fois.
			if($empty) {

				$texts[] = s("Votre adhésion a pris fin le {date}.", ['date' => self::getDate($period['end'], $period['endWithYear'])]);

				if($dutiesRequired !== NULL) {
					$texts[] = p("La charte demandait une permanence par an.", "La charte demandait {value} permanences par an.", $dutiesRequired);
				}

				$texts[] = self::getRenewText($eConfiguration);
				$actions = self::getRenewAction($eStructure, $eConfiguration, 'btn btn-primary');

			}

		} else {

			// Le dispensé n'a pas de part : `$dutiesRequired` est NULL, et la dispense prend la place de la charte.
			if($exempt and $empty) {
				$texts[] = s("Le bureau vous dispense des permanences.");
			} else if($dutiesRequired !== NULL) {
				$texts[] = p("La charte demande une permanence par an.", "La charte demande {value} permanences par an.", $dutiesRequired);
			}

			if($eConfiguration['dutyMode'] !== Configuration::FREE) {
				$texts[] = s("Le bureau compose les permanences des distributions à venir.");
			} else if($cDutyOpen->empty()) {
				$texts[] = s("Toutes les permanences des distributions à venir sont assurées.");
			} else {
				$texts[] = p("Il reste {value} poste à pourvoir sur les distributions à venir.", "Il reste {value} postes à pourvoir sur les distributions à venir.", $cDutyOpen->count());
			}

		}

		return \main\DesignUi::getBlockEmpty(s("Aucune permanence à venir"), implode(' ', array_filter($texts)), $actions);

	}

	/**
	 * La prochaine permanence, seule en tête de l'écran : c'est la seule que l'adhérent ait à retenir,
	 * et le grand deck à la pastille de calendrier l'oppose aux listes qui la suivent, comme la distribution
	 * en tête de l'accueil (planche circuitscourts-connecte-7, `permanences.html`).
	 *
	 * Passé le terme, la carte porte la règle du collectif à la place du bouton : le geste reste au
	 * bureau, et un bouton absent sans un mot laisserait chercher. L'envoi du message part avec F3,
	 * donc le bloc n'a pas encore de geste.
	 *
	 * Le titre dit ce qu'est la carte, comme les deux sections qui la suivent : la date seule se lisait
	 * comme une distribution parmi d'autres.
	 *
	 * L'année de la date et du terme suit le drapeau de la carte (`withYear`, `VolunteerLib::getNext()`),
	 * celui de sa distribution.
	 *
	 * Une carte prise après la fin de l'adhésion peut coiffer une période sans ligne (`$empty`) : ce que
	 * la charte demande, et pour une adhésion échue sa fin et son renouvellement, se posent alors sous le
	 * titre, comme dans le bloc vide (`getNothing()`).
	 */
	protected function getNext(\structure\Structure $eStructure, Configuration $eConfiguration, Volunteer $eVolunteer, array $period, ?int $dutiesRequired, bool $empty): string {

		$texts = [];
		$actions = '';

		if($empty and $period['over']) {

			$texts[] = s("Votre adhésion a pris fin le {date}.", ['date' => self::getDate($period['end'], $period['endWithYear'])]);

			if($dutiesRequired !== NULL) {
				$texts[] = p("La charte demandait une permanence par an.", "La charte demandait {value} permanences par an.", $dutiesRequired);
			}

			$texts[] = self::getRenewText($eConfiguration);
			$actions = self::getRenewAction($eStructure, $eConfiguration, 'btn btn-outline-primary');

		} else if($dutiesRequired !== NULL and $period['membership']) {
			$texts[] = p("Aucune permanence jusqu'au {date}, la charte en demande une par an.", "Aucune permanence jusqu'au {date}, la charte en demande {value} par an.", $dutiesRequired, ['date' => self::getDate($period['end'], $period['endWithYear'])]);
		} else if($dutiesRequired !== NULL) {
			$texts[] = p("Aucune permanence, la charte en demande une par an.", "Aucune permanence, la charte en demande {value} par an.", $dutiesRequired);
		}

		if($texts === []) {
			$h = \main\DesignUi::getTitle('h2', s("Ma prochaine permanence"));
		} else {
			$h = \main\DesignUi::getTitle(NULL, '<div><h2 class="mb-0">'.s("Ma prochaine permanence").'</h2><div class="util-annotation">'.implode(' ', array_filter($texts)).'</div></div>', $actions);
		}

		$eDistribution = $eVolunteer['duty']['distribution'];

		$h .= '<div class="util-deck util-deck-lg mb-2">';

			$h .= \main\DesignUi::getDeckHeadVisual(
				\util\DateUi::calendar($eDistribution['shopDate']['deliveryDate']),
				DistributionUi::getDayTitle($eDistribution['shopDate']['deliveryDate'], $eVolunteer['withYear']).' · '.encode($eVolunteer['duty']['name']),
				[
					$eVolunteer['duty']['ePoint']->empty() ? '' : DutyUi::getPointSlot($eDistribution, $eVolunteer['duty']['ePoint'], withAddress: TRUE),
					self::getWhen($eVolunteer['days']).' '.self::getWith($eVolunteer['cVolunteerOther'])
				]
			);

			if($eVolunteer->assertDelete()) {

				$h .= '<div class="util-deck-band util-deck-band-doors util-deck-band-doors-1">';
					$h .= self::getDelete($eVolunteer, 'btn btn-sm btn-commercialisation-light', self::getDeadline($eConfiguration['dutyMode'], $eVolunteer));
				$h .= '</div>';

			} else {
				$h .= '<div class="util-deck-band">'.self::getWithoutDelete($eConfiguration['dutyMode'], $eVolunteer, $eVolunteer['withYear']).'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le renouvellement d'une adhésion échue (arbitrage A9 du 21/11) : le geste que l'espace adhérent offre
	 * déjà quand l'adhésion manque, le formulaire d'adhésion (`MembershipRequestUi::getRequestLink()`),
	 * quand il s'ouvre (`membershipRequestOpen`, posé par la page) ; sinon une phrase qui renvoie au bureau.
	 * Aucun paiement en ligne de la cotisation n'existe.
	 */
	protected static function getRenewText(Configuration $eConfiguration): string {
		return $eConfiguration['membershipRequestOpen'] ? '' : s("Pour renouveler votre adhésion, adressez-vous au bureau.");
	}

	protected static function getRenewAction(\structure\Structure $eStructure, Configuration $eConfiguration, string $class): string {
		return $eConfiguration['membershipRequestOpen'] ? MembershipRequestUi::getRequestLink($eStructure, $class) : '';
	}

	/** Une borne de la période, avec son année quand ce n'est pas l'année en cours (`VolunteerLib::getPeriodByMembership()`). */
	protected static function getDate(string $date, bool $withYear): string {
		return \util\DateUi::textual($date, $withYear ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH);
	}

	/**
	 * Le geste de se désinscrire, sur la carte de tête et dans une ligne de la liste. L'appelant en choisit la
	 * forme, parce qu'elle suit l'endroit et non le geste : le geste d'un bloc prend la teinte claire du domaine,
	 * comme « Je ne viendrai pas » sur l'accueil, et le geste d'une rangée le contour de « Je m'inscris », parce
	 * qu'une page n'a qu'une forme pour un geste de rangée. L'adhérent sort lui-même et ne retire personne, d'où
	 * jamais le rouge que le design system réserve à ce qui retire ou déconnecte.
	 */
	protected static function getDelete(Volunteer $eVolunteer, string $class, string $deadline = ''): string {
		return '<a data-ajax="/amap/volunteer:doDelete" post-id="'.$eVolunteer['id'].'" post-origin="volunteer" data-confirm="'.s("Vous ne tiendrez plus ce poste. Confirmez-vous ?").'" class="'.$class.'" data-waiter>'.\Asset::icon('calendar-x').' '.s("Me désinscrire").$deadline.'</a>';
	}

	/**
	 * Le terme, en second plan dans le bouton : c'est une précision sur le geste, pas le geste.
	 *
	 * Il ne se rend donc que là où il commande. Hors inscription libre, ou le terme franchi, le bouton
	 * ne survit que par `canManage()`, un droit qui ne doit rien au délai : la date annoncée serait
	 * fausse deux fois, passée et sans effet sur ce qu'elle prétend autoriser. Sans délai réglé, il
	 * tombe le jour de la distribution, que le titre de la carte porte déjà.
	 */
	protected static function getDeadline(string $dutyMode, Volunteer $eVolunteer): string {

		if($dutyMode !== Configuration::FREE or $eVolunteer['signupOpen'] === FALSE) {
			return '';
		}

		if($eVolunteer['signupDeadline'] === $eVolunteer['duty']['distribution']['shopDate']['deliveryDate']) {
			return '';
		}

		return ' <span class="color-muted">'.s("jusqu'au {date}", ['date' => \util\DateUi::textual($eVolunteer['signupDeadline'], $eVolunteer['withYear'] ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH)]).'</span>';

	}

	/**
	 * Ce qui remplace le bouton quand il ne se rend pas. Chaque branche ne dit que la règle du collectif
	 * qui est la sienne : hors inscription libre, le bureau tient la liste et le terme n'y est pour
	 * rien ; passé le terme, c'est lui qui ferme. Le refus qui ne vient d'aucun des deux n'a que le
	 * geste à donner, l'absence de bouton disant déjà qu'il n'y en a pas.
	 *
	 * Passé le terme, le bouton portait le délai et le bloc le reprend. Sans délai réglé il tombe le
	 * jour de la distribution, que le titre de la carte porte déjà, et le nommer le redirait deux fois.
	 *
	 * Le panneau qui pose une absence un jour de permanence la reprend telle quelle
	 * (`SubscriptionDistributionUi::getDuties()`) : la règle du collectif ne change pas d'un écran à l'autre.
	 * L'année du terme suit celle que l'écran pose sur la date qu'il précède (`$withYear`).
	 */
	public static function getWithoutDelete(string $dutyMode, Volunteer $eVolunteer, bool $withYear): string {

		$geste = s("Prévenez le bureau, il informera les adhérents pour trouver quelqu'un.");

		if($dutyMode !== Configuration::FREE) {
			return s("Le bureau tient la liste des inscrits. Prévenez-le, il informera les adhérents pour trouver quelqu'un.");
		}

		if($eVolunteer['signupOpen']) {
			return $geste;
		}

		if($eVolunteer['signupDeadline'] === $eVolunteer['duty']['distribution']['shopDate']['deliveryDate']) {
			return s("Le délai de désinscription est passé.").' '.$geste;
		}

		return s("Vous pouviez vous désinscrire jusqu'au {date}.", ['date' => \util\DateUi::textual($eVolunteer['signupDeadline'], $withYear ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH)]).' '.$geste;

	}

	protected static function getWhen(int $days): string {

		if($days === 0) {
			return s("C'est aujourd'hui.");
		}

		if($days === 1) {
			return s("C'est demain.");
		}

		return p("C'est dans {value} jour.", "C'est dans {value} jours.", $days);

	}

	/** Qui d'autre tient le poste : ce que le bureau voyait déjà sur son planning, et l'adhérent non. */
	protected static function getWith(\Collection $cVolunteer): string {

		if($cVolunteer->empty()) {
			return s("Personne d'autre n'est inscrit sur ce poste.");
		}

		$names = [];

		foreach($cVolunteer as $eVolunteer) {
			$names[] = self::getName($eVolunteer);
		}

		return s("Avec {value}.", implode(', ', $names));

	}

	/**
	 * La période de l'adhérent : ce qu'il a tenu, et ce qu'il tient encore, la carte de tête comprise
	 * quand elle en est.
	 *
	 * Les deux vont dans le même tableau plutôt que dans deux listes : ce sont les mêmes lignes et la
	 * même question (quand, quel poste, avec qui), et c'est l'état de la dernière colonne qui les
	 * sépare. Le tableau porte aussi la permanence de la carte, parce que le bilan de sa tête la
	 * compte : le tableau et le bilan comptent les mêmes lignes (O20). Une carte prise après la fin de
	 * l'adhésion a sa ligne dans le bloc qui suit (`getAfterInside()`).
	 *
	 * Une période sans ligne ne rend rien : ce que la charte demande, la carte de tête le dit
	 * (`getHead()`).
	 */
	public function getPeriodInside(\structure\Structure $eStructure, Configuration $eConfiguration, Volunteer $eVolunteerNext, \Collection $cVolunteer, array $counts, ?int $dutiesRequired, array $period): string {

		if($cVolunteer->empty()) {
			return '';
		}

		$h = $this->getPeriodTitle($eStructure, $eConfiguration, $counts, $dutiesRequired, $period);
		$h .= '<div id="amap-volunteer-period-list" class="util-table util-table-even util-table-middle util-table-stack util-table-stack-compact util-list-cards amap-volunteer-period">'.$this->getPeriodList($eVolunteerNext, $cVolunteer).'</div>';

		return $h;

	}

	/**
	 * Le bilan se pose sous le titre, dans la tête de la section, parce qu'il compte les lignes du tableau
	 * qu'elle coiffe. Le titre perd sa marge, que `util-title` ne retire qu'à ses enfants directs, pour
	 * que le bilan se lise avec lui et non avec le tableau.
	 *
	 * Le titre nomme la période par ses permanences : l'année de l'adhésion qui court ou vient, ce qui
	 * précède la fin de celle qui a pris fin, ou sans adhésion les douze derniers mois et ce qui vient,
	 * dits par leur premier jour. Il ne porte pas de compteur : le bilan dit déjà le nombre, et le
	 * nombre demandé quand la charte en fixe un. Une adhésion échue dit sous le bilan comment la
	 * renouveler, ou porte le geste à côté du titre (`getRenewAction()`).
	 *
	 * Un adhérent que le bureau dispense lit la dispense en pastille à côté du titre, comme sur sa fiche
	 * au bureau, et pas de bilan : rien ne se compte contre lui.
	 */
	public function getPeriodTitle(\structure\Structure $eStructure, Configuration $eConfiguration, array $counts, ?int $dutiesRequired, array $period): string {

		$annotation = $counts['exempt'] ? '' : self::getRecordPeriod($counts, $dutiesRequired, $period);

		if($period['over']) {
			$annotation = implode(' ', array_filter([$annotation, self::getRenewText($eConfiguration)]));
		}

		$h = \main\DesignUi::getTitle(
			NULL,
			'<div>'.
				'<h2 class="mb-0">'.self::getPeriodName($period).($counts['exempt'] ? ' '.self::getExemptBadge() : '').'</h2>'.
				($annotation !== '' ? '<div class="util-annotation">'.$annotation.'</div>' : '').
			'</div>',
			$period['over'] ? self::getRenewAction($eStructure, $eConfiguration, 'btn btn-outline-primary') : '',
			'mt-2',
			['id' => 'amap-volunteer-period-title']
		);

		return $h;

	}

	/** La pastille d'un adhérent que le bureau dispense des permanences, la même sur sa fiche et dans son espace. */
	public static function getExemptBadge(): string {
		return '<span class="badge badge-success">'.s("Dispense").'</span>';
	}

	protected static function getPeriodName(array $period): string {

		if($period['over']) {
			return s("Mes permanences jusqu'au {date}", ['date' => self::getDate($period['end'], $period['endWithYear'])]);
		}

		if($period['membership']) {
			return s("Mes permanences de l'année");
		}

		return s("Mes permanences depuis le {date}", ['date' => self::getDate($period['start'], $period['startWithYear'])]);

	}

	public function getPeriodList(Volunteer $eVolunteerNext, \Collection $cVolunteer): string {

		$h = '<div class="util-table-head">';
			$h .= '<div></div>';
			$h .= '<div>'.s("Date et poste").'</div>';
			$h .= '<div>'.s("Avec").'</div>';
			$h .= '<div></div>';
			$h .= '<div></div>';
		$h .= '</div>';

		foreach($cVolunteer as $eVolunteer) {
			$h .= $this->getPeriodRow($eVolunteer, $eVolunteer->is($eVolunteerNext));
		}

		return $h;

	}

	/**
	 * Ce que l'adhérent tient après la fin de son adhésion, avec les lignes de la période. Ni bilan ni
	 * phrase de charte : la charte se lit sur l'adhésion, et ces dates se compteront sur la suivante.
	 * Rien quand l'adhérent n'en tient aucune, pas même un titre.
	 */
	public function getAfterInside(Volunteer $eVolunteerNext, \Collection $cVolunteerAfter, array $period): string {

		if($cVolunteerAfter->empty()) {
			return '';
		}

		$h = \main\DesignUi::getTitle('h2', s("Après le {date}", ['date' => self::getDate($period['end'], $period['endWithYear'])]).' '.\main\DesignUi::getCounter($cVolunteerAfter->count()), class: 'mt-2');
		$h .= '<div class="util-table util-table-even util-table-middle util-table-stack util-table-stack-compact util-list-cards amap-volunteer-period">'.$this->getPeriodList($eVolunteerNext, $cVolunteerAfter).'</div>';

		return $h;

	}

	/**
	 * Ce que l'adhérent a tenu et ce qui lui reste, et jusqu'à quand court l'adhésion qui le compte. La
	 * part attendue ne s'écrit que si le collectif a fixé le nombre de permanences que demande sa charte
	 * (`dutiesRequired`) : sans lui, « la charte en demande 2 » annoncerait un objectif que personne n'a
	 * fixé (décidé le 2026-09-21). Faites et prévues comptent ensemble contre l'engagement, comme sur la
	 * planche (glacon-9 thème 14), et la phrase dit les deux nombres, l'écart comme le surplus se lisant
	 * de l'un à l'autre.
	 *
	 * Une adhésion échue n'a plus rien de prévu : la phrase passe au passé (O10), sa fin étant dans le
	 * titre (`getPeriodName()`).
	 */
	public static function getRecordPeriod(array $counts, ?int $dutiesRequired, array $period): string {

		$until = ($period['membership'] and $period['over'] === FALSE)
			? self::getDate($period['end'], $period['endWithYear'])
			: NULL;

		if($dutiesRequired !== NULL) {

			if($period['over']) {
				return p("{value} faite, la charte en demandait {required}.", "{value} faites, la charte en demandait {required}.", $counts['kept'], ['required' => $dutiesRequired]);
			}

			if($until !== NULL) {
				return p("{value} faite ou prévue, la charte en demande {required} jusqu'au {date}.", "{value} faites ou prévues, la charte en demande {required} jusqu'au {date}.", $counts['kept'], ['required' => $dutiesRequired, 'date' => $until]);
			}

			return p("{value} faite ou prévue, la charte en demande {required} par an.", "{value} faites ou prévues, la charte en demande {required} par an.", $counts['kept'], ['required' => $dutiesRequired]);

		}

		$record = p("{value} permanence assurée", "{value} permanences assurées", $counts['past']);

		if($counts['upcoming'] > 0) {
			$record .= ', '.p("{value} à venir", "{value} à venir", $counts['upcoming']);
		}

		if($until !== NULL) {
			$record .= ', '.s("sur l'année qui court jusqu'au {date}", ['date' => $until]);
		}

		return $record.'.';

	}

	/**
	 * Le geste de se désinscrire a sa cellule à lui, la dernière, et non celle de l'état : au téléphone, il
	 * reste sur la première rangée à côté de la date, l'état passant sur la seconde. Sans lui, l'adhérent ne
	 * pourrait sortir que de la permanence de tête, et la ligne de la carte de tête ne redit pas le geste que
	 * la carte porte. Le terme du retrait ne se dit que sur la carte de tête : répété sur chaque ligne, il
	 * élargirait la colonne du geste.
	 *
	 * « Avec » ne s'annonce que s'il nomme quelqu'un : « Personne d'autre » se lit sans libellé.
	 */
	protected function getPeriodRow(Volunteer $eVolunteer, bool $next): string {

		$h = '<div id="amap-volunteer-period-'.$eVolunteer['id'].'" class="util-table-row">';
			$h .= '<div class="util-table-stack-lead-cell">'.\util\DateUi::calendar($eVolunteer['duty']['distribution']['shopDate']['deliveryDate']).'</div>';
			$h .= '<div>';
				$h .= '<b>'.DistributionUi::getDistributionTitle($eVolunteer['duty']['distribution']).'</b>';
				$h .= '<div class="font-sm">'.encode($eVolunteer['duty']['name']).'</div>';
				if($eVolunteer['duty']['ePoint']->notEmpty()) {
					$h .= '<div class="font-sm">'.encode($eVolunteer['duty']['ePoint']['name']).'</div>';
				}
			$h .= '</div>';
			if($eVolunteer['cVolunteerOther']->empty()) {
				$h .= '<div>'.self::getWithNames($eVolunteer['cVolunteerOther']).'</div>';
			} else {
				$h .= '<div data-label="'.s("Avec").'">'.self::getWithNames($eVolunteer['cVolunteerOther']).'</div>';
			}
			$h .= '<div>'.self::getPeriodState($eVolunteer).'</div>';
			$h .= '<div class="util-table-stack-action">';
				if($eVolunteer['past'] === FALSE and $next === FALSE and $eVolunteer->assertDelete()) {
					$h .= self::getDelete($eVolunteer, 'btn btn-sm btn-outline-primary');
				}
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	protected static function getWithNames(\Collection $cVolunteer): string {

		if($cVolunteer->empty()) {
			return '<span class="color-muted">'.s("Personne d'autre").'</span>';
		}

		$names = [];

		foreach($cVolunteer as $eVolunteer) {
			$names[] = self::getName($eVolunteer);
		}

		return implode(', ', $names);

	}

	/**
	 * Un état qu'on lit sans y répondre. `badge-dot` garde au bureau la pastille à point de l'agenda, et
	 * `badge-text-sm-down` l'écrit en texte au téléphone, sur la seconde rangée : une carte ne garde en
	 * pastille que ce qui attend une réponse.
	 */
	protected static function getPeriodState(Volunteer $eVolunteer): string {

		if($eVolunteer['past']) {
			return '<span class="badge badge-success badge-dot badge-text-sm-down">'.s("assurée").'</span>';
		}

		return '<span class="badge badge-info badge-dot badge-text-sm-down">'.s("à venir").'</span>';

	}

	/**
	 * « Où il manque du monde » : les postes à venir que l'adhérent peut encore prendre, un tableau à
	 * plat, une ligne par poste.
	 *
	 * Le conteneur reste dans la page même vide, et c'est lui qui porte l'état « tout voir » : la
	 * réponse d'un geste ne remplace que son contenu, donc la liste que l'adhérent avait étendue le
	 * reste après son inscription.
	 */
	protected function getOpen(\selling\Customer $eCustomer, \Collection $cDistributionOpen, \Collection $cPointOpen, int $distributionsLater): string {

		return '<div id="amap-volunteer-open" class="mb-4">'.$this->getOpenInside($eCustomer, $cDistributionOpen, $cPointOpen, $distributionsLater).'</div>';

	}

	/**
	 * Le titre et le tableau, sans leur conteneur, ce que renvoie la réponse d'une désinscription, qui y
	 * fait revenir un poste.
	 *
	 * Vide quand il n'y a rien à prendre : le bloc ne dit alors « rien » nulle part, l'écran au-dessus
	 * disant déjà ce que l'adhérent tient.
	 *
	 * Les dates au-delà des `VolunteerLib::OPEN_DISTRIBUTIONS` premières sont rendues et cachées, pas
	 * laissées au serveur : le bouton qui les montre n'a ainsi rien à demander, et l'empreinte de
	 * l'écran reste la même après un geste et après un rechargement.
	 *
	 * Une AMAP de plusieurs points range les postes sous un intertitre par point (`$cPointOpen`,
	 * `VolunteerLib::groupOpenByPoints()`), celui de l'adhérent d'abord, tous visibles sans clic. Les
	 * absences passent en tête : elles tiennent à la date et non à un point.
	 */
	public function getOpenInside(\selling\Customer $eCustomer, \Collection $cDistributionOpen, \Collection $cPointOpen, int $distributionsLater): string {

		if($cDistributionOpen->empty()) {
			return '';
		}

		$h = \main\DesignUi::getTitle('h2', s("Où il manque du monde"), class: 'mt-2', attributes: ['id' => 'amap-volunteer-open-title']);

		$h .= '<div id="amap-volunteer-open-list" class="util-table util-table-even util-table-middle util-table-stack util-table-stack-compact util-list-cards amap-volunteer-open-list">'.$this->getOpenList($eCustomer, $cDistributionOpen, $cPointOpen).'</div>';
		$h .= '<div id="amap-volunteer-open-more">'.$this->getOpenMore($distributionsLater).'</div>';

		return $h;

	}

	/**
	 * Les lignes, sans leur table : une inscription en retire une, dont la copie s'efface dans la table restée en
	 * place, et le contenu revient entier, comme un rechargement le rendrait.
	 *
	 * Sans en-tête : chaque ligne porte sa date en pastille et en toutes lettres, son poste et son geste, et un
	 * titre de colonne n'y nommerait que ce qui se lit déjà.
	 */
	public function getOpenList(\selling\Customer $eCustomer, \Collection $cDistributionOpen, \Collection $cPointOpen): string {

		$h = '';

		if($cPointOpen->empty()) {

			foreach($cDistributionOpen as $eDistribution) {
				$h .= $this->getOpenRows($eCustomer, $eDistribution);
			}

		} else {

			foreach($cDistributionOpen as $eDistribution) {

				if($eDistribution['absent']) {
					$h .= $this->getOpenRows($eCustomer, $eDistribution);
				}

			}

			foreach($cPointOpen as $ePointOpen) {
				$h .= $this->getOpenPoint($eCustomer, $ePointOpen);
			}

		}

		return $h;

	}

	public function getOpenMore(int $distributionsLater): string {

		if($distributionsLater === 0) {
			return '';
		}

		$h = '<p class="amap-volunteer-open-more mt-1">';
			$h .= '<a onclick="this.closest(\'#amap-volunteer-open\').classList.add(\'amap-volunteer-open-all\')" class="btn btn-sm btn-outline-primary">'.p("Voir la distribution suivante", "Voir les {value} distributions suivantes", $distributionsLater).'</a>';
		$h .= '</p>';

		return $h;

	}

	/**
	 * Les lignes d'une date, chacune avec la date en tête : rien ne regroupe les postes d'un même jour,
	 * ce qui laisse le tableau alterner ligne à ligne.
	 *
	 * Un jour où le foyer a posé une absence ne propose aucun poste : il ne serait pas là pour le tenir.
	 * La ligne le dit plutôt que de faire disparaître la date, qui sinon semblerait pourvue.
	 */
	protected function getOpenRows(\selling\Customer $eCustomer, Distribution $eDistribution): string {

		$class = $eDistribution['later'] ? ' amap-volunteer-open-later' : '';
		$title = '<b>'.DistributionUi::getDistributionTitle($eDistribution).'</b>';

		if($eDistribution['absent']) {

			$h = '<div class="util-table-row'.$class.'">';
				$h .= '<div class="util-table-stack-lead-cell">'.\util\DateUi::calendar($eDistribution['shopDate']['deliveryDate']).'</div>';
				$h .= '<div>'.$title.'<div class="util-annotation">'.s("Absence posée ce jour").'</div></div>';
				$h .= '<div class="util-table-stack-action"></div>';
			$h .= '</div>';

			return $h;

		}

		$h = '';

		foreach($eDistribution['cDutyOpen'] as $eDuty) {
			$h .= $this->getOpenRow($eCustomer, $eDistribution, $eDuty, $title, $class);
		}

		return $h;

	}

	/**
	 * Les postes ouverts d'un point sous son intertitre, le nom du point et ses heures à la première
	 * date ouverte. Chaque ligne garde sa date en tête, comme dans la liste par date, suivie de ses
	 * heures quand elles diffèrent de celles de l'intertitre (`slotRepeated`).
	 */
	protected function getOpenPoint(\selling\Customer $eCustomer, \shop\Point $ePointOpen): string {

		$eDistributionFirst = $ePointOpen['cDutyOpen']->first()['distribution'];

		$h = '<div class="util-table-title'.($ePointOpen['later'] ? ' amap-volunteer-open-later' : '').'">'.DutyUi::getPointSlot($eDistributionFirst, $ePointOpen).'</div>';

		foreach($ePointOpen['cDutyOpen'] as $eDuty) {

			$eDistribution = $eDuty['distribution'];

			$title = '<b>'.DistributionUi::getDistributionTitle($eDistribution).'</b>';

			if($eDuty['slotRepeated']) {
				$title .= ' <span class="amap-duty-slot">· '.DistributionUi::getPointSlotValue($eDistribution, $ePointOpen).'</span>';
			}

			$h .= $this->getOpenRow(
				$eCustomer,
				$eDistribution,
				$eDuty,
				$title,
				$eDistribution['later'] ? ' amap-volunteer-open-later' : ''
			);

		}

		return $h;

	}

	/**
	 * Un poste libre et le geste qui le prend, derrière la pastille de sa date. Les places se comptent libres, ce
	 * que l'adhérent cherche, et non sur l'effectif du poste.
	 *
	 * Le geste poste la fiche comme le panneau du bureau poste la sienne : `build()` est le même des
	 * deux côtés, et il refuse une inscription sans personne. Ce que le lien annonce ne décide de rien,
	 * `VolunteerLib::prepareCreate()` ayant réduit les fiches inscriptibles à celle du connecté.
	 *
	 * `origin` dit d'où part le geste, et donc ce que sa réponse doit remplacer : sans elle, la réponse
	 * retombe sur un rechargement complet.
	 *
	 * Au téléphone, le bouton reste au bout de la ligne au lieu de passer en troisième rangée comme une
	 * réponse attendue (décidé le 2026-11-09) : s'inscrire est un choix parmi les postes de la liste, qui
	 * se compare mieux quand chaque bouton tombe à la même place.
	 */
	protected function getOpenRow(\selling\Customer $eCustomer, Distribution $eDistribution, Duty $eDuty, string $title, string $class): string {

		$h = '<div id="amap-volunteer-open-duty-'.$eDuty['id'].'" class="util-table-row'.$class.'">';

			$h .= '<div class="util-table-stack-lead-cell">'.\util\DateUi::calendar($eDistribution['shopDate']['deliveryDate']).'</div>';

			$h .= '<div>';
				$h .= $title;
				$h .= '<div class="font-sm">'.encode($eDuty['name']).' · '.p("{value} place", "{value} places", $eDuty['free']).'</div>';
			$h .= '</div>';

			$h .= '<div class="text-end util-table-stack-action">';

				if($eDuty['signupOpen']) {
					$h .= '<a data-ajax="/amap/volunteer:doCreate" post-duty="'.$eDuty['id'].'" post-customer="'.$eCustomer['id'].'" post-origin="volunteer" class="btn btn-outline-primary btn-sm" data-waiter>'.s("Je m'inscris").'</a>';
				} else {
					$h .= '<span class="util-annotation">'.s("Inscriptions closes").'</span>';
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le panneau du bureau : qui n'a pas encore tenu de poste, et le champ pour aller chercher un nom
	 * précis.
	 *
	 * La liste se voit **sans rien taper** (planche 4.2) : le bureau qui ouvre ce panneau ne cherche
	 * pas un nom, il cherche qui n'a rien fait, et c'est H-8 qui le lui dit. Le champ sert le cas
	 * inverse, et la complétion rend les mêmes lignes.
	 */
	public function create(Volunteer $eVolunteer, \Collection $cCustomer, ?int $dutiesRequired, ?string $filter): \Panel {

		$eDuty = $eVolunteer['duty'];

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/volunteer:doCreate');

			$h .= $form->hidden('duty', $eDuty);
			$h .= $form->hidden('origin', GET('origin'));
			$h .= $form->hidden('filter', $filter);
			$h .= $form->dynamicGroup($eVolunteer, 'customer*');

			$h .= $form->group(
				content: $form->submit(s("Inscrire"))
			);

		$h .= $form->close();

		$h .= $this->getRegistrables($eDuty, $cCustomer, $dutiesRequired, $filter);

		return new \Panel(
			id: 'panel-amap-volunteer-create',
			title: s("Inscrire quelqu'un"),
			subTitle: DistributionUi::getDistributionTitle($eDuty['distribution']).' · '.encode($eDuty['name']).' · '.p("{value} personne attendue", "{value} personnes attendues", $eDuty['places']),
			body: $h
		);

	}

	protected function getRegistrables(Duty $eDuty, \Collection $cCustomer, ?int $dutiesRequired, ?string $filter): string {

		if($cCustomer->empty()) {
			return '<p class="color-muted">'.s("Tous les adhérents tiennent déjà ce poste.").'</p>';
		}

		$h = \main\DesignUi::getTitle('h3', s("Le moins servi en tête"), class: 'mt-2');

		$h .= '<div class="util-deck mb-1">';

			$shown = 0;

			foreach($cCustomer as $eCustomer) {

				$shown++;

				if($shown > self::PANEL_CUSTOMERS) {
					break;
				}

				$h .= '<div class="util-deck-row">';
					$h .= '<div class="util-deck-row-name">'.encode(self::getCustomerName($eCustomer)).'<div class="util-annotation">'.self::getRecord($eCustomer, $dutiesRequired).'</div></div>';

					// Le raccourci s'éteint quand la personne tient déjà un poste ce jour-là, sans que le produit
					// le refuse : le champ de recherche reste la voie pour l'inscrire quand même.
					if($eCustomer['volunteerSameDay'] === '') {
						$h .= '<a data-ajax="/amap/volunteer:doCreate" post-duty="'.$eDuty['id'].'" post-customer="'.$eCustomer['id'].'" post-origin="'.encode(GET('origin')).'"'.DutyUi::getFilterPost($filter).' class="btn btn-outline-primary btn-sm" data-waiter>'.s("Inscrire").'</a>';
					} else {
						$h .= '<span class="btn btn-outline-primary btn-sm disabled">'.s("Inscrire").'</span>';
					}
				$h .= '</div>';

			}

		$h .= '</div>';

		if($cCustomer->count() > self::PANEL_CUSTOMERS) {
			$h .= '<p class="util-annotation">'.p("{value} autre adhérent suit dans le même ordre.", "{value} autres adhérents suivent dans le même ordre.", $cCustomer->count() - self::PANEL_CUSTOMERS).'</p>';
		}

		return $h;

	}

	/** Une ligne de complétion : le nom, et ce que la personne a déjà tenu sur sa période. */
	public static function getAutocompleteCustomer(\selling\Customer $eCustomer, ?int $dutiesRequired): array {

		return [
			'value' => $eCustomer['id'],
			'itemHtml' => '<div>'.encode(self::getCustomerName($eCustomer)).'<br/><small class="color-muted">'.self::getRecord($eCustomer, $dutiesRequired).'</small></div>',
			'itemText' => self::getCustomerName($eCustomer)
		];

	}

	/**
	 * Ce que le bureau lit sous chaque nom pour choisir qui inscrire, compté sur la période de chacun
	 * (`VolunteerLib::getRegistrablesByDuty()`). Quand la charte fixe un nombre, le compte se lit contre
	 * lui (`getDutiesShare()`), une adhésion échue le disant (`volunteerOver`), sans quoi il dit ce qui
	 * est tenu et ce qui vient.
	 */
	protected static function getRecord(\selling\Customer $eCustomer, ?int $dutiesRequired): string {

		$record = [];

		if($eCustomer['volunteerSameDay'] !== '') {
			$record[] = '<b>'.s("tient déjà « {duty} » ce jour-là", ['duty' => encode($eCustomer['volunteerSameDay'])]).'</b>';
		}

		if($dutiesRequired !== NULL) {

			$record[] = implode(' ', self::getDutiesShare($eCustomer['volunteerPast'] + $eCustomer['volunteerUpcoming'], $dutiesRequired, $eCustomer['volunteerUpcoming'], $eCustomer['volunteerOver']));

		} else {

			if($eCustomer['volunteerPast'] > 0) {
				$record[] = p("{value} permanence tenue", "{value} permanences tenues", $eCustomer['volunteerPast']);
			}

			if($eCustomer['volunteerUpcoming'] > 0) {
				$record[] = p("{value} à venir", "{value} à venir", $eCustomer['volunteerUpcoming']);
			}

		}

		if($record === []) {
			return s("Aucune permanence");
		}

		return implode(' · ', $record);

	}

	/**
	 * La part de la charte qu'un adhérent tient sur sa période, partagée par la tête de la fiche du
	 * bureau et le panneau d'inscription : le chiffre, puis son libellé, lu comme « 2 sur 3 ». Une
	 * permanence prévue compte sans valoir tenue, d'où « dont 1 à venir », et le surplus se garde
	 * (« 3 sur 2 »). Une adhésion échue n'a plus rien à venir, et le dit à la place, sans rien marquer :
	 * il n'y a plus rien à faire.
	 */
	public static function getDutiesShare(int $kept, int $dutiesRequired, int $upcoming, bool $over): array {

		$label = p("permanence de la charte", "permanences de la charte", $dutiesRequired);

		if($over) {
			$label .= ', '.s("adhésion terminée");
		} else if($upcoming > 0) {
			$label .= ', '.p("dont {value} à venir", "dont {value} à venir", $upcoming);
		}

		return [
			s("{value} sur {required}", ['value' => $kept, 'required' => $dutiesRequired]),
			$label
		];

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Volunteer::model()->describer($property, [
			'customer' => s("Adhérent")
		]);

		switch($property) {

			case 'customer' :

				$d->prepend = \Asset::icon('person-bounding-box');
				$d->field = 'autocomplete';
				$d->placeholder = s("Tapez un nom");

				$d->autocompleteUrl = '/amap/volunteer:query';
				$d->autocompleteBody = fn(\util\FormUi $form, Volunteer $e) => ['duty' => $e['duty']['id']];
				$d->wrapper = 'customer';

				break;

		}

		return $d;

	}

}
?>
