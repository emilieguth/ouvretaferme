<?php
namespace amap;

/**
 * La souscription, sur ses quatre écrans : souscrire, inscrire, la fiche vue du producteur, et
 * « Mes contrats » vu de l'adhérent.
 *
 * Les deux premiers sont **un seul formulaire** et non deux : l'adhérent et le producteur postent
 * les mêmes propriétés sur la même action, et ce qui les distingue est la fiche engagée — que
 * l'adhérent ne choisit pas et que le producteur cherche. Deux formulaires jumeaux divergeraient au
 * premier champ ajouté, et c'est l'étape `customer.owned`, sur une liste que le Lib réduit par
 * acteur, qui tient la différence côté écriture.
 */
class SubscriptionUi {

	/** Le nombre de blocs de mois à partir duquel le compteur des dates se colle au bas de la fenêtre. */
	const DATES_STICKED_FROM = 7;

	/** Le nombre de places restantes à partir duquel le sachet d'un contrat ouvert les annonce. */
	const PLACES_SCARCE = 3;

	/** L'ancre du titre « Ma commande », où arrive le lien « Commander » de l'e-mail de la distribution. */
	const ANCHOR_ORDER = 'subscription-order-title';

	public function __construct() {
		\Asset::css('amap', 'subscription.css');
		\Asset::js('amap', 'subscription.js');
	}

	/* ------------------------------------------------------------------ les adresses */

	public static function urlSubscribe(\structure\Structure $eStructureAmap, Contract $eContract): string {
		return '/amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire';
	}

	/** L'onglet Contrats de Mon espace (`HomeUi::urlSpace()`). */
	public static function urlContracts(\structure\Structure $eStructureAmap, string $success = ''): string {

		$url = HomeUi::url($eStructureAmap).'/contrats';

		return $url.($success !== '' ? '?success='.urlencode($success) : '');

	}

	public static function urlSubscribeSelection(\structure\Structure $eStructureAmap, array $selection): string {
		return self::addIds('/amap/'.$eStructureAmap['id'].'/contrats/souscrire', 'selection', $selection);
	}

	/** Le retour d'un envoi de plusieurs contrats, qui nomme ceux qu'il a souscrits. */
	public static function urlSubscribed(\structure\Structure $eStructureAmap, array $contracts): string {
		return self::addIds(self::urlContracts($eStructureAmap), 'subscribed', $contracts);
	}

	private static function addIds(string $url, string $name, array $ids): string {

		foreach($ids as $id) {
			$url .= (str_contains($url, '?') ? '&' : '?').$name.'[]='.(int)$id;
		}

		return $url;

	}

	public static function urlEnroll(\structure\Structure $eStructureProducer, Contract $eContract): string {
		return '/ferme/'.$eStructureProducer['id'].'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/inscrire';
	}

	public static function urlEnrollCollective(Contract $eContract): string {
		return ProducerUi::urlSheet($eContract['producer']).'/contrats/'.$eContract['id'].'/inscrire';
	}

	public static function urlSubscription(\structure\Structure $eStructureAmap, Subscription $eSubscription, string $success = ''): string {

		$url = '/amap/'.$eStructureAmap['id'].'/souscriptions/'.$eSubscription['id'];

		return $url.($success !== '' ? '?success='.urlencode($success) : '');

	}

	public static function url(\structure\Structure $eStructureProducer, Subscription $eSubscription, string $success = ''): string {

		$url = '/ferme/'.$eStructureProducer['id'].'/amap/'.$eSubscription['contract']['producer']['id'].'/souscriptions/'.$eSubscription['id'];

		return $url.($success !== '' ? '?success='.urlencode($success) : '');

	}

	public static function urlCollective(Subscription $eSubscription, string $success = ''): string {

		$url = ProducerUi::urlSheet($eSubscription['contract']['producer']).'/souscriptions/'.$eSubscription['id'];

		return $url.($success !== '' ? '?success='.urlencode($success) : '');

	}

	/** L'inscription lancée par le bureau depuis la fiche d'un adhérent, dont la flèche et le menu y ramènent. */
	public static function urlEnrollForCustomer(Contract $eContract, \selling\Customer $eCustomer): string {
		return self::urlEnrollCollective($eContract).'?customer='.$eCustomer['id'].'&origin=customer';
	}

	/** La souscription ouverte par le bureau depuis la fiche d'un adhérent, dont la flèche et le menu y ramènent. */
	public static function urlCollectiveForCustomer(Subscription $eSubscription, \selling\Customer $eCustomer, string $success = ''): string {

		$url = self::urlCollective($eSubscription).'?origin=customer&customer='.$eCustomer['id'];

		return $url.($success !== '' ? '&success='.urlencode($success) : '');

	}

	/**
	 * Les trois gestes que la roue ouvre des deux côtés portent le côté de la fiche d'où ils partent : le
	 * panneau le reposte, et c'est lui qui dit qui est prévenu (`SubscriptionLib::notifyByAmap()`).
	 */
	public static function urlUpdateProduct(Subscription $eSubscription, string $side = Subscription::PRODUCER): string {
		return '/amap/subscription:updateProduct?id='.$eSubscription['id'].'&origin='.$side;
	}

	public static function urlUpdateSecond(Subscription $eSubscription): string {
		return '/amap/subscription:updateSecond?id='.$eSubscription['id'];
	}

	public static function urlUpdatePayment(Subscription $eSubscription, string $side = Subscription::PRODUCER): string {
		return '/amap/subscription:updatePayment?id='.$eSubscription['id'].'&origin='.$side;
	}

	/**
	 * L'origine nomme la fiche d'où le lien part, comme le formulaire d'inscription la nomme
	 * (`getSubscribeForm()`) : rouverte en page entière, la signature y ramène. L'adhérente n'a qu'une
	 * fiche, et son lien n'en nomme aucune.
	 */
	public static function urlSign(Subscription $eSubscription, ?string $origin = NULL, \selling\Customer $eCustomerOrigin = new \selling\Customer()): string {

		$url = '/amap/subscription:sign?id='.$eSubscription['id'];

		if($origin !== NULL) {
			$url .= '&origin='.$origin;
		}

		if($eCustomerOrigin->notEmpty()) {
			$url .= '&customer='.$eCustomerOrigin['id'];
		}

		return $url;

	}

	public static function urlCancel(Subscription $eSubscription, string $side = Subscription::PRODUCER): string {
		return '/amap/subscription:cancel?id='.$eSubscription['id'].'&origin='.$side;
	}

	/* ------------------------------------------------------------------ souscrire et inscrire */

	/**
	 * Ce qu'affiche l'inscription d'un contrat qui n'a plus de place, à la place d'un formulaire dont
	 * l'envoi ne pourrait qu'échouer. La liste d'attente est l'endroit où une demande peut encore
	 * se poser.
	 */
	public function getEnrollFull(\structure\Structure $eStructure, Contract $eContract): string {

		$h = '<div class="util-block-info">';
			$h .= s("Ce contrat est complet, il n'a plus de place pour une nouvelle souscription.");
			$h .= ' <a href="'.ContractUi::urlContract($eStructure, $eContract, 'attente').'">'.s("Voir la liste d'attente").'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'en-tête de l'inscription d'un adhérent par la structure productrice. Le retour mène à la
	 * fiche du contrat, d'où part le geste.
	 *
	 * Sans marque d'état, contrairement aux deux fiches : l'élément sort de `getNew()`, aucune ligne
	 * n'existe encore, et « Brouillon, non signée » annoncerait l'état d'un objet absent. La marque
	 * apparaît à la première écriture, sur la fiche.
	 */
	public function getEnrollHeader(\structure\Structure $eStructure, Contract $eContract, int $remaining, string $distributionsStartAt, string $distributionsEndAt, \selling\Customer $eCustomerOrigin = new \selling\Customer(), int $level = 1, bool $help = FALSE): string {

		return \main\DesignUi::getPageHeader(
			s("Inscrire un adhérent").' · '.encode($eContract['name']),
			context: $this->getSubscribeContext($eContract, $remaining, $distributionsStartAt, $distributionsEndAt),
			back: self::getBack($eStructure, $eContract, $eCustomerOrigin),
			tools: HelpUi::getButton('enroll', $help),
			backLabel: ($eStructure->is($eContract['producer']['amap'])) ? self::getBackLabel($eContract, $eCustomerOrigin) : '',
			level: $level
		);

	}

	/** La flèche de l'inscription et de la souscription : la fiche d'adhérent d'où le bureau est parti, le contrat sinon. */
	protected static function getBack(\structure\Structure $eStructure, Contract $eContract, \selling\Customer $eCustomerOrigin): string {
		return $eCustomerOrigin->empty() ? ContractUi::urlContract($eStructure, $eContract) : CustomerUi::url($eCustomerOrigin);
	}

	/**
	 * Le nom de l'écran où mène `getBack()`, que la bande d'une AMAP pose en surtitre. La structure
	 * productrice garde le disque sans libellé de ses autres écrans.
	 */
	protected static function getBackLabel(Contract $eContract, \selling\Customer $eCustomerOrigin): string {
		return encode($eCustomerOrigin->empty() ? $eContract['name'] : $eCustomerOrigin->getName());
	}

	/**
	 * L'en-tête de la souscription par l'adhérent, sous le bandeau de l'AMAP.
	 */
	public function getSubscribeHeader(Contract $eContract, int $remaining, string $distributionsStartAt, string $distributionsEndAt): string {

		// Sans marque d'état, pour la raison écrite sur `getEnrollHeader()`.
		return \main\DesignUi::getPageHeader(
			s("M'inscrire").' · '.encode($eContract['name']),
			context: $this->getSubscribeContext($eContract, $remaining, $distributionsStartAt, $distributionsEndAt),
			back: self::urlContracts($eContract['producer']['amap']),
			backLabel: HomeUi::getSpaceLabel('contract')
		);

	}

	protected function getSubscribeContext(Contract $eContract, int $remaining, string $distributionsStartAt, string $distributionsEndAt): string {

		$h = encode($eContract['producer']['producer']['name']).' · '.encode($eContract['producer']['amap']['name']);
		$h .= ' · '.p("{value} distribution du", "{value} distributions du", $remaining);
		$h .= ' '.\util\DateUi::numeric($distributionsStartAt, \util\DateUi::DATE);
		$h .= ' '.s("au").' '.\util\DateUi::numeric($distributionsEndAt, \util\DateUi::DATE);

		if($eContract['subscriptionEndAt'] !== NULL) {
			$h .= ' · '.s("souscriptions ouvertes jusqu'au {value}", \util\DateUi::numeric($eContract['subscriptionEndAt'], \util\DateUi::DATE));
		}

		return $h;

	}

	/**
	 * Les deux chiffres d'une commande par date pour celui qui inscrit un adhérent (planche form-c) :
	 * les dates qui commandent quelque chose et la somme des cases. L'adhérent lit le montant sur la
	 * rangée « Total » de sa grille, sans tuiles. La grille naît vide, donc les deux partent de zéro ;
	 * `subscription.js` compte les dates à chaque saisie, et le montant revient du serveur
	 * (`subscription:plannedEnroll`). Pas de prix de la distribution : chaque produit porte le sien en tête
	 * de sa colonne.
	 */
	public function getOrderFigures(int $remaining, int $distributionsTotal): string {

		$h = '<ul class="util-summarize" id="subscription-figures">';

			$h .= '<li><div><h5>'.s("dates commandées").'</h5>';
				$h .= '<span id="subscription-figure-kept">0</span>';
				$h .= '<div class="util-summarize-muted">'.(($distributionsTotal === $remaining)
					? s("sur {value}", $remaining)
					: p("sur {value} restante", "sur les {value} restantes", $remaining)).'</div>';
			$h .= '</div></li>';

			$h .= '<li><div><h5>'.s("montant").'</h5>';
				$h .= '<span id="subscription-figure-amount">'.\util\TextUi::money(0).'</span>';
			$h .= '</div></li>';

		$h .= '</ul>';

		return $h;

	}

	/**
	 * Prévenir avant le formulaire (décidé le 2026-10-05) : sans adhésion valide, une adresse directe
	 * (lien partagé, retour arrière) ne montre que le bloc de l'adhésion manquante, sous le titre du
	 * contrat, sans champ. Le POST garde son refus par l'étape `customer.membership`.
	 */
	public function getSubscribeMembershipMissing(\structure\Structure $eStructureAmap, Configuration $eConfiguration): string {

		return '<div class="util-block-todo">'.self::getMembershipMissing($eStructureAmap, $eConfiguration).'</div>';

	}

	/**
	 * L'origine que postent l'inscription et la signature faites pour un adhérent. Le retour suit
	 * l'écran et non l'adresse qui l'a ouvert : celui qui inscrit ou signe repart sur la fiche du côté
	 * d'où il est venu, la page d'accueil du collectif lui étant fermée quand il n'y est pas adhérent.
	 * Le bureau parti de la fiche d'un adhérent garde ce chemin jusqu'à la souscription, dont la
	 * flèche y ramène.
	 */
	protected static function getOriginBySide(string $side, \selling\Customer $eCustomerOrigin): string {

		return match($side) {
			Contract::PRODUCER => 'contract',
			Contract::AMAP => $eCustomerOrigin->empty() ? 'collective' : 'customer'
		};

	}

	/**
	 * Le formulaire de souscription, celui de l'adhérent comme celui du producteur.
	 *
	 * `$forOther` à FALSE veut dire « l'adhérent souscrit pour lui-même » : le champ de fiche
	 * disparaît et la personne engagée est posée en caché, seule forme qui ne laisse aucune prise à
	 * un POST forgé. Il souscrit par marches, une par écran (planche 15, cadres 2 et 3) : son adhésion
	 * quand elle ne couvre pas le contrat et qu'il y a quelque chose à choisir, son produit, ses
	 * distributions, puis « Mon engagement », qui relit ses réponses, dit le règlement et la somme,
	 * et porte « Je m'engage », qui crée et signe (`doSubscribe`). `AmapSubscriptionSteps` les fait
	 * avancer sans rien envoyer. Une commande par date n'a qu'une marche, sans barre : sa grille dit
	 * les produits et les dates à la fois.
	 *
	 * `$forOther` à TRUE, c'est le producteur ou le bureau qui remplit, par marches (`getEnrollForm()`).
	 */
	public function getSubscribeForm(Contract $eContract, Subscription $eSubscription, \Collection $cDistributionRemaining, \Collection $cDistributionKept, \Collection $cDistributionWithdrawn, ?int $minimum, int $minimumKept, ?int $maximum, int $distributionsTotal, int $distributionsPast, bool $forOther, string $side = Contract::PRODUCER, \selling\Customer $eCustomerOrigin = new \selling\Customer()): string {

		if($forOther) {
			return $this->getEnrollForm($eContract, $eSubscription, $cDistributionRemaining, $cDistributionKept, $cDistributionWithdrawn, $minimum, $minimumKept, $maximum, $distributionsTotal, $distributionsPast, $side, $eCustomerOrigin);
		}

		\Asset::css('main', 'onboarding.css');

		$form = new \util\FormUi();

		$eMembership = $eSubscription['eMembershipRenewal'];
		$order = ($eContract['profile'] === Contract::ORDER_BY_DATE);

		if($order) {
			$h = '<div class="onboarding">';
		} else {

			// Les marches se chargent après `onboarding.js`, dont elles héritent.
			\Asset::js('main', 'onboarding.js');
			\Asset::js('amap', 'subscriptionSteps.js');

			$steps = self::getSubscribeSteps($eContract, $eSubscription);

			$h = '<div class="onboarding" data-step="1" onrender="AmapSubscriptionSteps.start(this)">';

		}

			// `data-planned` est la route qui chiffre chaque geste, par la porte de celui qui remplit
			// (`AmapSubscription.refreshPlanned()`).
			$h .= $form->openAjax('/amap/subscription:doSubscribe', [
				'id' => 'subscription-form',
				'data-planned' => '/amap/subscription:planned'
			]);

				// La période n'est pas postée, et il n'y a donc rien à cacher ici : `getNew()` la dérive du
				// contrat et du prorata côté serveur, et c'est elle qui borne les dates retenues.
				$h .= $form->hidden('contract', $eContract);
				$h .= $form->hidden('customer', $eSubscription['customer']);

				// Le second adhérent ne se désigne que par celui qui inscrit : l'adhérent l'invite depuis sa
				// souscription signée (`SubscriptionInvitationUi::getHolder()`), et `doSubscribe` ne
				// construit pas le champ (`SubscriptionLib::getPropertiesSubscribe()`).
				//
				// Le point ne se choisit pas : le lieu de chaque date l'emporte (`Subscription::getPointAmong()`).
				$h .= $form->hidden('shopPoint', $eSubscription['ePointDefault']);

				// Un tarif seul ne se choisit pas : il part avec l'adhésion que l'adhérent renouvelle en
				// s'engageant (`SubscriptionLib::subscribe()`), hors des marches. La commande par date le
				// reçoit de son bloc « Mon adhésion » (`MembershipUi::getRenewalChoice()`).
				if($order === FALSE and $eMembership->notEmpty() and $eMembership['eConfiguration']['cMembershipPrice']->count() === 1) {
					$h .= $form->hidden('price', $eMembership['eConfiguration']['cMembershipPrice']->first()['id']);
				}

				$h .= '<div class="onboarding-panel onboarding-panel-plain">';
					$h .= '<div class="onboarding-steps">';

						if($order) {
							$h .= '<section class="onboarding-step is-current">';
								$h .= $this->getSubscribeOrder($form, $eContract, $eSubscription, $cDistributionRemaining, $cDistributionWithdrawn, $minimum, $distributionsPast);
							$h .= '</section>';
						} else {
							$h .= $this->getSubscribeSeason($form, $eContract, $eSubscription, $steps, $cDistributionRemaining, $cDistributionKept, $cDistributionWithdrawn, $minimum, $minimumKept, $maximum, $distributionsTotal, $distributionsPast);
						}

					$h .= '</div>';
				$h .= '</div>';

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les marches du formulaire de l'adhérent, seule source de leurs rangs : le premier rendu, la
	 * relecture et chaque geste (`subscription:planned`) les lisent ici. `steps` nomme les marches
	 * tenues, indexées par leur rang, et `fixed` celles qui n'en ont pas : l'adhésion à un tarif seul,
	 * sans moyen à choisir, est répondue d'office et ne se rouvre pas (`ContractUi::getTunnelProgress()`).
	 * Une AMAP sans tarif n'a pas de marche d'adhésion : la relecture dit la période, rien ne se choisit.
	 *
	 * @return array{steps: array<int, string>, fixed: string[], membership: ?int, product: ?int, dates: int, sign: int}
	 */
	public static function getSubscribeSteps(Contract $eContract, Subscription $eSubscription): array {

		$eMembership = $eSubscription['eMembershipRenewal'];

		$names = [];
		$fixed = [];

		if($eMembership->notEmpty()) {

			$eConfiguration = $eMembership['eConfiguration'];
			$prices = $eConfiguration['cMembershipPrice']->count();

			if($prices > 1 or $eConfiguration->asksMembershipMethod()) {
				$names['membership'] = s("Mon adhésion");
			} else if($prices === 1) {
				$fixed[] = s("Mon adhésion");
			}

		}

		if($eContract['profile'] === Contract::SEASON_BASKET) {
			$names['product'] = s("Mon produit");
		}

		$names['dates'] = s("Mes distributions");
		$names['sign'] = s("Mon engagement");

		$ranks = ['membership' => NULL, 'product' => NULL];
		$steps = [];

		foreach(array_keys($names) as $position => $key) {
			$ranks[$key] = $position + 1;
			$steps[$position + 1] = $names[$key];
		}

		return ['steps' => $steps, 'fixed' => $fixed] + $ranks;

	}

	/**
	 * Les marches d'un panier de saison, ouvertes sur la première. La dernière porte le nom du
	 * contrat en titre, la relecture, le règlement et ses cartes d'échéances, la somme, puis
	 * l'engagement et « Je m'engage ».
	 */
	protected function getSubscribeSeason(\util\FormUi $form, Contract $eContract, Subscription $eSubscription, array $steps, \Collection $cDistributionRemaining, \Collection $cDistributionKept, \Collection $cDistributionWithdrawn, ?int $minimum, int $minimumKept, ?int $maximum, int $distributionsTotal, int $distributionsPast): string {

		$h = ContractUi::getTunnelProgress($steps['steps'], 1, scripted: TRUE, fixed: $steps['fixed']);

		if($steps['membership'] !== NULL) {
			$h .= $this->getEnrollStep($steps['membership'], $this->getSubscribeMembership($form, $eSubscription['eMembershipRenewal']));
		}

		// Le titre pose déjà la question : les cartes prennent toute la largeur, sans le libellé du
		// champ à leur gauche (planche 15, cadre 2).
		if($eSubscription['cContractProductOffered']->count() > 1) {
			$product = '<h2>'.s("Quel produit prenez-vous ?").'</h2>';
			$product .= '<div class="mb-1" data-wrapper="product">'.self::getProductChoices($form, $eSubscription).'</div>';
		} else {
			$product = $this->getProductField($form, $eSubscription);
		}

		$product .= $form->dynamicGroup($eSubscription, 'number');

		$h .= $this->getEnrollStep($steps['product'], $product);

		$dates = $this->getProrata($eContract, $eSubscription['placeFreeFrom'], $distributionsPast, $cDistributionRemaining->count(), $minimum, FALSE);
		$dates .= $this->getDatesField($form, $eContract, $eSubscription, $cDistributionRemaining, $cDistributionKept, $minimum, $minimumKept, $maximum, $distributionsTotal, FALSE);

		// L'adhérent lit le montant sous ses dates, à l'endroit où il les choisit : dans le compteur
		// quand le contrat pose un minimum ou un maximum, sur sa propre ligne sinon, le compteur n'étant
		// alors pas rendu (`getDatesField()`). Une seule ligne sous la grille dans les deux cas (G10-15,
		// piste A).
		if($minimum === NULL and $maximum === NULL) {
			$dates .= $this->getKeptAmount($cDistributionKept->count(), $eSubscription['amountShown']);
		}

		$dates .= $this->getWithdrawn($cDistributionWithdrawn);

		$h .= $this->getEnrollStep($steps['dates'], $dates);

		$sign = '<h2>'.encode($eContract['name']).'</h2>';
		$sign .= $this->getSubscribeReview($eSubscription, FALSE, $steps['dates'], $steps['product'], $steps['membership']);
		$sign .= $this->getSubscribeRule($eContract, $eSubscription, $this->getPaymentCountChoices($form, $eContract, $eSubscription), FALSE);
		$sign .= $this->getSubscribeShare($eSubscription);

		// Le bloc est le même, au mot près, que celui du panneau de signature : c'est le même texte
		// qu'on lit avant de choisir ses dates et avant de cocher qu'on l'accepte.
		$sign .= self::getConditions($eContract);
		$sign .= $this->getEngagementFields($form, $eContract, $eSubscription, FALSE);

		$h .= '<section class="onboarding-step" data-step="'.$steps['sign'].'">';
			$h .= $sign;
			$h .= ContractUi::getTunnelFooter($form->submit(s("Je m'engage")));
		$h .= '</section>';

		return $h;

	}

	/**
	 * La marche « Mon adhésion », quand il y a quelque chose à choisir : la question, la période qui
	 * s'ouvre et la cotisation d'un tarif seul, puis le tarif en cartes et le moyen de règlement,
	 * ceux de la dernière adhésion cochés (`MembershipUi::getRenewalFields()`).
	 */
	protected function getSubscribeMembership(\util\FormUi $form, Membership $eMembership): string {

		$cMembershipPrice = $eMembership['eConfiguration']['cMembershipPrice'];

		$h = '<h2>'.(($cMembershipPrice->count() > 1) ? s("Quel tarif d'adhésion prenez-vous ?") : s("Comment réglez-vous votre cotisation ?")).'</h2>';

		$items = \main\DesignUi::getRecordItem(s("Période"), mb_ucfirst(MembershipUi::getPeriod($eMembership)), class: 'util-record-item-wide');
		if($cMembershipPrice->count() === 1) {
			$items .= \main\DesignUi::getRecordItem(s("Cotisation"), MembershipPriceUi::getAmount($cMembershipPrice->first()['amount']), class: 'util-record-item-wide');
		}

		$h .= \main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', 'plain');

		$h .= MembershipUi::getRenewalFields($form, $eMembership);

		return $h;

	}

	/**
	 * La seule marche d'une commande par date, sans barre (planche 15, cadre 3) : la question, la
	 * grille, l'adhésion que la signature renouvelle, le règlement et ses cartes d'échéances,
	 * l'engagement et « Je m'engage ». La rangée « Total » de la grille dit le montant ; quand la
	 * signature renouvelle une adhésion, la somme au-dessus de l'engagement ajoute la cotisation à la
	 * commande, comme celle d'un panier de saison (`getSubscribeShare()`).
	 */
	protected function getSubscribeOrder(\util\FormUi $form, Contract $eContract, Subscription $eSubscription, \Collection $cDistributionRemaining, \Collection $cDistributionWithdrawn, ?int $minimum, int $distributionsPast): string {

		$h = '<h2>'.s("Que commandez-vous à chaque date ?").'</h2>';

		$h .= $this->getProrata($eContract, $eSubscription['placeFreeFrom'], $distributionsPast, $cDistributionRemaining->count(), $minimum, FALSE);
		$h .= $this->getOrderMinimum($minimum, FALSE);
		$h .= self::getOrderUntil($eSubscription);
		// Dans un bloc : la marche, en colonne flexible, étirerait sur toute la largeur le bouton qui
		// suit la grille.
		$h .= '<div>'.$this->getOrderGrid($form, $cDistributionRemaining, $eSubscription['cContractProductOffered'], $eSubscription['order'], $eSubscription['closed'], eSubscription: $eSubscription).'</div>';
		$h .= $this->getWithdrawn($cDistributionWithdrawn);

		if($eSubscription['eMembershipRenewal']->notEmpty()) {
			$h .= '<div>';
				$h .= '<h4>'.s("Mon adhésion").'</h4>';
				$h .= MembershipUi::getRenewalChoice($form, $eSubscription['eMembershipRenewal']);
			$h .= '</div>';
		}

		$h .= $this->getSubscribeRule($eContract, $eSubscription, $this->getPaymentCountChoices($form, $eContract, $eSubscription), FALSE);

		if($eSubscription['eMembershipRenewal']->notEmpty()) {
			$h .= $this->getSubscribeShare($eSubscription);
		}

		$h .= self::getConditions($eContract);
		$h .= $this->getEngagementFields($form, $eContract, $eSubscription, FALSE);

		$h .= ContractUi::getTunnelFooter($form->submit(s("Je m'engage")));

		return $h;

	}

	/**
	 * Les deux cases de l'engagement, chacune seulement quand son texte existe : les conditions
	 * particulières quand le producteur en a écrit, la charte quand le collectif en a rédigé une. Les
	 * mêmes que `SubscriptionLib::getPropertiesSubscribe()` et `getPropertiesSignCreate()` construisent.
	 *
	 * Sans `$grouped`, chaque case s'aligne à gauche sous ce qui la précède, sans la colonne vide du
	 * libellé : l'adhérent lit son formulaire en pleine largeur (planche 15, `commande-p`).
	 */
	protected function getEngagementFields(\util\FormUi $form, Contract $eContract, Subscription $eSubscription, bool $grouped = TRUE): string {

		$h = '';

		foreach([
			'acceptConditions' => $eContract->hasConditions(),
			'acceptCharter' => $eSubscription['hasCharter']
		] as $property => $asked) {

			if($asked === FALSE) {
				continue;
			}

			$h .= $grouped
				? $form->dynamicGroup($eSubscription, $property)
				: '<div data-wrapper="'.$property.'">'.$form->dynamicField($eSubscription, $property).'</div>';

		}

		return $h;

	}

	/**
	 * Les marches de l'inscription d'un adhérent par le producteur, le bureau ou un référent (planche
	 * 24, cadre 1), dans un seul formulaire que `AmapSubscriptionEnroll` fait avancer : l'adhérent, la
	 * formule, les distributions, puis « La signature », qui relit les réponses, le règlement et le
	 * montant, et demande qui signe. Une commande par date n'a pas de marche de formule : sa grille
	 * dit les produits et les dates à la fois.
	 *
	 * **Aucune phrase de cet écran ne s'adresse à celui qui inscrit comme si l'engagement était le
	 * sien** : on ne fait pas accepter des conditions à quelqu'un d'autre à la première personne, et
	 * « vous » désignerait celui qui inscrit, qui ne prend aucun panier et ne doit rien. La règle vaut
	 * pour tout ce que le formulaire écrit : le titre des distributions, le prorata, le paragraphe et
	 * le compteur de la grille, les cases. C'est pourquoi le drapeau `forOther` descend jusqu'à
	 * `getDatesCounter()`.
	 *
	 * Deux envois pour un formulaire, selon la tuile cochée de « Qui signe ? » : « Inscrire et signer »
	 * crée la souscription signée (`doSignCreate`), « Inscrire en brouillon » laisse le brouillon que
	 * l'adhérent signera (`doCreate`). Chaque bouton porte son adresse, et le navigateur ne fait que la
	 * recopier sur le formulaire.
	 */
	protected function getEnrollForm(Contract $eContract, Subscription $eSubscription, \Collection $cDistributionRemaining, \Collection $cDistributionKept, \Collection $cDistributionWithdrawn, ?int $minimum, int $minimumKept, ?int $maximum, int $distributionsTotal, int $distributionsPast, string $side, \selling\Customer $eCustomerOrigin): string {

		// Les marches se chargent après `onboarding.js`, dont elles héritent : elles vivent hors de
		// `subscription.js`, que chaque écran de souscription charge.
		\Asset::css('main', 'onboarding.css');
		\Asset::js('main', 'onboarding.js');
		\Asset::js('amap', 'subscriptionSteps.js');

		$form = new \util\FormUi();

		$steps = self::getEnrollSteps($eContract);
		$stepDates = self::getEnrollStepDates($eContract);
		$stepSign = array_key_last($steps);

		$h = '<div class="onboarding" data-step="1" onrender="AmapSubscriptionEnroll.start(this)">';

			// `data-planned` est la route qui chiffre chaque geste et refait la relecture
			// (`AmapSubscription.refreshPlanned()`). L'envoi part par défaut vers la tuile cochée d'office.
			$h .= $form->openAjax('/amap/subscription:doSignCreate', [
				'id' => 'subscription-form',
				'data-planned' => '/amap/subscription:plannedEnroll'
			]);

				$h .= $form->hidden('contract', $eContract);
				$h .= $form->hidden('origin', self::getOriginBySide($side, $eCustomerOrigin));

				// Le point ne se choisit pas : le lieu de chaque date l'emporte (`Subscription::getPointAmong()`).
				$h .= $form->hidden('shopPoint', $eSubscription['ePointDefault']);

				$h .= '<div class="onboarding-panel onboarding-panel-plain">';
					$h .= '<div class="onboarding-steps">';

						$h .= ContractUi::getTunnelProgress($steps, 1, scripted: TRUE);

						$h .= $this->getEnrollStep(1, $form->dynamicGroup($eSubscription, 'customer'));

						$prorata = $this->getProrata($eContract, $eSubscription['placeFreeFrom'], $distributionsPast, $cDistributionRemaining->count(), $minimum, TRUE);

						if($eContract['profile'] === Contract::ORDER_BY_DATE) {

							$order = $prorata;
							$order .= $this->getOrderMinimum($minimum, TRUE);
							$order .= self::getOrderUntil($eSubscription);
							$order .= $this->getOrderGrid($form, $cDistributionRemaining, $eSubscription['cContractProductOffered'], $eSubscription['order'], $eSubscription['closed'], eSubscription: $eSubscription);
							$order .= $this->getWithdrawn($cDistributionWithdrawn);
							$order .= $form->dynamicGroup($eSubscription, 'customerSecond');

							$h .= $this->getEnrollStep($stepDates, $order);

						} else {

							$formula = $this->getProductField($form, $eSubscription);
							$formula .= $form->dynamicGroup($eSubscription, 'number');
							$formula .= $form->dynamicGroup($eSubscription, 'customerSecond');

							$h .= $this->getEnrollStep(2, $formula);

							$dates = $prorata;
							$dates .= $this->getDatesField($form, $eContract, $eSubscription, $cDistributionRemaining, $cDistributionKept, $minimum, $minimumKept, $maximum, $distributionsTotal, TRUE);
							$dates .= $this->getWithdrawn($cDistributionWithdrawn);

							$h .= $this->getEnrollStep($stepDates, $dates);

						}

						$sign = $this->getSubscribeReview($eSubscription, TRUE, $stepDates);
						$sign .= $this->getSubscribeRule($eContract, $eSubscription, $this->getPaymentCountChoices($form, $eContract, $eSubscription));
						$sign .= $this->getSubscribeShare($eSubscription);
						$sign .= '<h2>'.s("Qui signe ?").'</h2>';
						$sign .= $this->getEnrollSigner($form, $eContract, $eSubscription);

						$footer = $form->submit(s("Inscrire et signer"), ['data-subscription-sign' => '1', 'data-subscription-url' => '/amap/subscription:doSignCreate']);
						$footer .= $form->submit(s("Inscrire en brouillon"), ['class' => 'btn btn-primary hide', 'data-subscription-sign' => '0', 'data-subscription-url' => '/amap/subscription:doCreate']);

						$h .= '<section class="onboarding-step" data-step="'.$stepSign.'">';
							$h .= $sign;
							$h .= ContractUi::getTunnelFooter($footer);
						$h .= '</section>';

					$h .= '</div>';
				$h .= '</div>';

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les noms des marches de l'inscription, indexés par leur rang. La formule n'est pas une marche
	 * d'une commande par date, dont la grille porte les produits.
	 */
	protected static function getEnrollSteps(Contract $eContract): array {

		$steps = match($eContract['profile']) {
			Contract::SEASON_BASKET => [s("L'adhérent"), s("Le produit"), s("Les distributions"), s("La signature")],
			Contract::ORDER_BY_DATE => [s("L'adhérent"), s("Les distributions"), s("La signature")]
		};

		return array_combine(range(1, count($steps)), $steps);

	}

	/** Le rang de la marche des distributions, où mène « Changer » sur les dates de la relecture. */
	public static function getEnrollStepDates(Contract $eContract): int {

		return match($eContract['profile']) {
			Contract::SEASON_BASKET => 3,
			Contract::ORDER_BY_DATE => 2
		};

	}

	/**
	 * Une marche avant la dernière : sans titre, la barre la nomme en gras, et « Continuer » mène à la
	 * suivante sans rien envoyer. On revient en arrière par les noms de la barre. La première est
	 * ouverte au premier rendu, avant que `MainOnboarding` ne démarre.
	 */
	protected function getEnrollStep(int $step, string $content): string {

		$h = '<section class="onboarding-step'.(($step === 1) ? ' is-current' : '').'" data-step="'.$step.'">';
			$h .= $content;
			$h .= ContractUi::getTunnelFooter('<a class="btn btn-primary" data-onboarding-next>'.s("Continuer").' '.\Asset::icon('arrow-right').'</a>');
		$h .= '</section>';

		return $h;

	}

	/**
	 * « Qui signe ? » : celui qui inscrit signe pour l'adhérent quand il a son contrat signé sur papier,
	 * et l'adhérent lit alors sous la tuile ce qu'il a accepté, ou il laisse l'adhérent signer depuis son
	 * espace. La tuile cochée d'office est la première, celle du geste le plus court.
	 */
	protected function getEnrollSigner(\util\FormUi $form, Contract $eContract, Subscription $eSubscription): string {

		$engagement = self::getConditions($eContract).$this->getEngagementFields($form, $eContract, $eSubscription);

		$h = '<div class="onboarding-tiles">';
			$h .= $form->radios('sign', ['1' => '1', '0' => '0'], '1', [
				'required' => TRUE,
				'callbackRadioContent' => fn(string $value) => match($value) {
					'1' => \main\DesignUi::getOnboardingTile('<span id="subscription-sign-title">'.self::getEnrollSignerTitle($eSubscription['customer']).'</span>', s("Vous avez son contrat signé sur papier."), ($engagement === '') ? NULL : $engagement),
					'0' => \main\DesignUi::getOnboardingTile(s("L'adhérent signera lui-même"), s("Prévenez-le, il signe depuis son espace."))
				}
			]);
		$h .= '</div>';

		return $h;

	}

	/** Le titre de la première tuile de « Qui signe ? », au nom de l'adhérent dès qu'il est choisi. */
	public static function getEnrollSignerTitle(\selling\Customer $eCustomer): string {

		return $eCustomer->empty()
			? s("Je signe pour l'adhérent")
			: s("Je signe pour {value}", encode($eCustomer->getName()));

	}

	/**
	 * La relecture de la marche « La signature » : les réponses des marches d'avant, en valeur seule, la
	 * barre y ramenant. Une réponse que le formulaire a prise d'office, les dates cochées par défaut, le
	 * dit et porte « Changer », et une réponse qui manque porte « Compléter » : l'envoi la refuserait.
	 * La vignette du produit précède son nom quand il en a une, le disque gris de `getVignette()` n'en
	 * disant rien.
	 *
	 * Le formulaire la redemande à chaque geste (`subscription:plannedEnroll`, `subscription:planned`),
	 * qui la rend entière. `$stepDates`, `$stepProduct` et `$stepMembership` sont les rangs des marches
	 * où mènent « Changer » et « Compléter » (`getSubscribeSteps()` pour l'adhérent).
	 *
	 * L'adhérent relit en tête l'adhésion qu'il renouvelle en s'engageant : sa période, le tarif posté
	 * quand il y en a plusieurs (`SubscriptionLib::prepareReviewMembership()`), « Par défaut » quand
	 * c'est celui que le formulaire coche d'office, et « Changer » quand sa marche existe. Un produit
	 * seul est pris par défaut, ses parts se changent sur sa marche.
	 */
	public function getSubscribeReview(Subscription $eSubscription, bool $forOther, int $stepDates, int $stepProduct = 2, ?int $stepMembership = NULL): string {

		$eSubscription->expects(['contract' => ['profile'], 'product', 'number', 'cContractProduct', 'amountDistributionShown', 'cDistributionKept', 'cDistributionSigned', 'cDistributionAbsent', 'postponedTo', 'keptDefault', 'distributionsTotal']);

		$item = function(string $label, string $value, ?int $step = NULL, bool $todo = FALSE): string {

			if($step === NULL) {
				$action = '';
			} else {
				$action = '<a class="btn btn-sm btn-outline-primary util-link-cover" data-subscription-step="'.$step.'"><span class="hide-sm-down">'.($todo ? s("Compléter") : s("Changer")).'</span>'.\Asset::icon('pencil-fill').'</a>';
			}

			return \main\DesignUi::getRecordItem($label, $value, $action, 'util-record-item-wide'.($todo ? ' util-record-item-todo' : ''));

		};

		$items = '';

		if($forOther === FALSE and $eSubscription['eMembershipRenewal']->notEmpty()) {
			$items .= self::getReviewMembership($eSubscription, $item, $stepMembership);
		}

		if($forOther) {

			$eCustomer = $eSubscription['customer'];

			$items .= $eCustomer->empty()
				? $item(s("Adhérent"), '<span class="util-empty">'.s("Aucun adhérent choisi").'</span>', 1, TRUE)
				: $item(s("Adhérent"), self::getReviewName($eCustomer));

			$items .= $item(s("Second adhérent"), $eSubscription['customerSecond']->empty() ? s("Aucun") : self::getReviewName($eSubscription['customerSecond']));

		}

		if($eSubscription['contract']['profile'] === Contract::SEASON_BASKET) {

			$formula = self::getReviewFormula($eSubscription);

			if($formula === NULL) {
				$items .= $item(s("Produit"), '<span class="util-empty">'.s("Aucun produit choisi").'</span>', $stepProduct, TRUE);
			} else if($eSubscription['number'] === NULL) {
				$items .= $item(s("Produit"), $formula, $stepProduct, TRUE);
			} else if($forOther === FALSE and $eSubscription['cContractProductOffered']->count() === 1) {
				$items .= $item(s("Produit"), '<span class="badge badge-primary">'.s("Par défaut").'</span> '.$formula, $stepProduct);
			} else {
				$items .= $item(s("Produit"), $formula);
			}

		}

		// Les absences de la signature sont des distributions de l'engagement, que le report facture
		// (`SubscriptionLib::prepareReviewKept()`), et leur ligne dit où chacune est reçue.
		$distributions = self::getReviewDistributions($eSubscription['cDistributionSigned'], $eSubscription['distributionsTotal']);

		if($eSubscription['cDistributionKept']->empty()) {
			$items .= $item(s("Distributions"), $distributions, $stepDates, TRUE);
		} else if($eSubscription['keptDefault']) {
			$items .= $item(s("Distributions"), '<span class="badge badge-primary">'.s("Par défaut").'</span> '.$distributions, $stepDates);
		} else {
			$items .= $item(s("Distributions"), $distributions);
		}

		if($eSubscription['cDistributionAbsent']->notEmpty()) {
			$items .= $item(s("Absences"), self::getReviewAbsences($eSubscription['cDistributionAbsent'], $eSubscription['postponedTo']));
		}

		return \main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', 'plain', attributes: ['id' => 'subscription-review']);

	}

	/**
	 * La ligne « Adhésion » de la relecture de l'adhérent : « Du 09/11/2027 au 08/11/2028 », suivie du
	 * tarif quand le collectif en a plusieurs. Un tarif seul et sans moyen à choisir n'a pas de marche
	 * (`$step` vaut `NULL`) : il se dit « Par défaut », sans « Changer ».
	 */
	protected static function getReviewMembership(Subscription $eSubscription, \Closure $item, ?int $step): string {

		$eSubscription->expects(['eMembershipRenewal', 'eMembershipPrice', 'membershipDefault']);

		$eMembership = $eSubscription['eMembershipRenewal'];
		$eMembershipPrice = $eSubscription['eMembershipPrice'];

		$value = mb_ucfirst(MembershipUi::getPeriod($eMembership));

		if($eMembership['eConfiguration']['cMembershipPrice']->count() > 1) {

			if($eMembershipPrice->empty()) {
				return $item(s("Adhésion"), $value.', <span class="util-empty">'.s("tarif à choisir").'</span>', $step, TRUE);
			}

			$value .= ', '.encode($eMembershipPrice['name']).', '.MembershipPriceUi::getAmount($eMembershipPrice['amount']);

		}

		if($eSubscription['membershipDefault']) {
			return $item(s("Adhésion"), '<span class="badge badge-primary">'.s("Par défaut").'</span> '.$value, $step);
		}

		return $item(s("Adhésion"), $value);

	}

	/** Le nom d'un adhérent relu, suivi du disque de Ouvretaferme quand il y a un compte. */
	protected static function getReviewName(\selling\Customer $eCustomer): string {

		$name = encode($eCustomer->getName());

		return $eCustomer['user']->empty() ? $name : \main\DesignUi::getOtfName($name);

	}

	/**
	 * « Panier moyen, 2 parts, 30,00 € par distribution », ou `NULL` tant qu'aucun produit n'est choisi.
	 * Les parts ne se disent que d'une formule qui porte sa quantité ; une formule qui la laisse à
	 * l'adhérent dit la quantité saisie. Un produit choisi dont les parts manquent, ou ont été refusées,
	 * garde son nom, et ce qui reste à indiquer le suit.
	 */
	protected static function getReviewFormula(Subscription $eSubscription): ?string {

		$eProduct = $eSubscription['product'];

		if(
			$eProduct->empty() or
			$eSubscription['cContractProduct']->offsetExists($eProduct['id']) === FALSE
		) {
			return NULL;
		}

		$eContractProduct = $eSubscription['cContractProduct'][$eProduct['id']];

		// Dans un `<span>` : une relecture dense met en ligne chaque `<div>` de sa valeur, et la vignette
		// en ligne n'aurait plus de taille.
		$h = ($eContractProduct['product']['vignette'] === NULL) ? '' : '<span>'.\product\ProductUi::getVignette($eContractProduct['product'], '1.5rem', public: TRUE).'</span> ';
		$h .= ContractProductUi::getName($eContractProduct);

		// Le mot suit la formule cochée, comme la réponse qui le remplace : des parts pour une formule
		// qui porte sa quantité, une quantité pour celle qui la laisse à l'adhérent.
		if($eSubscription['number'] === NULL) {
			$missing = ($eContractProduct['number'] === NULL) ? s("quantité à indiquer") : s("nombre de parts à indiquer");
			return $h.', <span class="util-empty">'.$missing.'</span>';
		}

		if($eContractProduct['number'] === NULL) {
			$h .= '&nbsp;×&nbsp;'.\util\TextUi::number($eSubscription['number'], NULL);
		} else {
			// « 1 part » compris, que la fiche tait : la relecture redit la réponse de la marche du
			// produit, et une part y est un choix comme un autre.
			$h .= ', '.p("{value} part", "{value} parts", $eSubscription['number'], ['value' => \util\TextUi::number($eSubscription['number'], NULL)]);
		}

		if($eSubscription['amountDistributionShown'] !== NULL) {
			$h .= ', '.s("{value} par distribution", \util\TextUi::money($eSubscription['amountDistributionShown']));
		}

		return $h;

	}

	/**
	 * Les absences de la signature, chacune barrée puis suivie de la distribution qui reçoit sa
	 * livraison, comme la fiche signée écrit un report (`isPostponedByHolder()`) : « 21/01 04/02,
	 * 04/03 18/03 ». Une absence sans accueil choisi le dit à sa place.
	 *
	 * @param Distribution[] $postponedTo
	 */
	protected static function getReviewAbsences(\Collection $cDistributionAbsent, array $postponedTo): string {

		$absences = [];

		foreach($cDistributionAbsent as $eDistribution) {

			$eDistributionHost = $postponedTo[$eDistribution['id']];

			$absences[] = '<span class="util-strikethrough">'.\util\DateUi::numeric($eDistribution['shopDate']['deliveryDate'], \util\DateUi::DAY_MONTH).'</span> '.($eDistributionHost->empty()
				? '<span class="util-empty">'.s("distribution à choisir").'</span>'
				: \util\DateUi::numeric($eDistributionHost['shopDate']['deliveryDate'], \util\DateUi::DAY_MONTH));

		}

		return implode(', ', $absences);

	}

	/** Les distributions retenues, leur nombre et leur période : « Les 46 distributions du contrat, du 03/12/2026 au 14/10/2027 ». */
	protected static function getReviewDistributions(\Collection $cDistributionKept, int $distributionsTotal): string {

		if($cDistributionKept->empty()) {
			return '<span class="util-empty">'.s("Aucune distribution").'</span>';
		}

		$dates = $cDistributionKept->makeArray(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate']);

		$count = count($dates);
		$start = \util\DateUi::numeric(min($dates), \util\DateUi::DATE);
		$end = \util\DateUi::numeric(max($dates), \util\DateUi::DATE);

		if($count === 1) {
			return s("Une distribution, le {value}", $start);
		} else if($count === $distributionsTotal) {
			return s("Les {value} distributions du contrat, du {start} au {end}", ['value' => $count, 'start' => $start, 'end' => $end]);
		} else {
			return s("{value} distributions, du {start} au {end}", ['value' => $count, 'start' => $start, 'end' => $end]);
		}

	}

	/**
	 * « Le règlement » de la marche « La signature », en fiche sous son titre : la phrase du règlement
	 * du contrat (`getSubscribeRulePayment()`), et les échéances qu'une souscription signée aujourd'hui
	 * recevrait (`SubscriptionPaymentLib::getPlanned()`), que chaque geste réécrit
	 * (`getSubscribeRuleDates()`).
	 *
	 * `$choices` porte les cartes du nombre de règlements de l'adhérent (`getPaymentCountChoices()`),
	 * entre le titre et la fiche. L'adhérent lit « Mon règlement », celui qui inscrit « Le règlement ».
	 * L'adhérent dont le producteur encaisse en ligne lit en plus qu'il peut régler par carte, ce que la
	 * fiche ne dit pas (`getPaymentModeForCustomer()`). Celui qui souscrit pour lui-même lit l'IBAN et le
	 * libellé quand le contrat accepte le virement (`Contract::hasPaymentTransfer()`), et le numéro
	 * Wero du producteur (`getWeroPhone()`) : celui qui inscrit un autre adhérent ne règle pas à sa
	 * place.
	 *
	 * `$contract` est la section du formulaire de plusieurs contrats, dont les échéances portent
	 * l'identifiant du contrat (`getSelectionId()`).
	 */
	public function getSubscribeRule(Contract $eContract, Subscription $eSubscription, string $choices = '', bool $forOther = TRUE, ?int $contract = NULL): string {

		$eSubscription->expects(['paymentsPlanned']);

		$id = ($contract === NULL) ? 'subscription-rule-dates' : self::getSelectionId($contract, 'dates');

		$h = '<div>';
			$h .= '<h4>'.($forOther ? s("Le règlement") : s("Mon règlement")).'</h4>';
			if($forOther === FALSE and $eContract['walletOnline'] and in_array($eContract['paymentMode'], [Contract::WALLET, Contract::SCHEDULE])) {
				$h .= '<p>'.self::getPaymentModeForCustomer($eContract['paymentMode'], $eContract['invoicing'], TRUE).'</p>';
			}
			$h .= $choices;
			$items = \main\DesignUi::getRecordItem(s("Règlement"), self::getSubscribeRulePayment($eContract, $eSubscription, ($choices !== ''), $forOther, $contract), class: 'util-record-item-wide');
			if($eSubscription['paymentsPlanned'] !== []) {
				$items .= \main\DesignUi::getRecordItem(ContractUi::getPaymentDatesLabel($eContract), '<span id="'.$id.'">'.self::getSubscribeRuleDates($eSubscription['paymentsPlanned']).'</span>', class: 'util-record-item-wide');
			}
			$phone = self::getWeroPhone($eContract);
			if($forOther === FALSE and $phone !== NULL) {
				$items .= \main\DesignUi::getRecordItem(s("Numéro Wero"), $phone, class: 'util-record-item-wide');
			}
			if($forOther === FALSE and $eContract->hasPaymentTransfer($eContract['paymentMode'])) {
				$items .= \main\DesignUi::getRecordItem(s("IBAN"), encode(MembershipUi::getIban($eContract['paymentIban'])), class: 'util-record-item-wide');
				$items .= \main\DesignUi::getRecordItem(s("Libellé du virement"), encode(MembershipUi::getTransferLabel($eContract['paymentTransferLabel'], $eSubscription['customer'])), class: 'util-record-item-wide');
			}
			$h .= \main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', 'plain');
		$h .= '</div>';

		return $h;

	}

	/**
	 * La phrase du règlement sous « Mon règlement » ou « Le règlement », aux mots de la fiche du
	 * contrat (`ContractUi::getRulePayment()`), que chaque geste de l'adhérent réécrit
	 * (`subscription.v.php`). Avec les cartes du choix (`$choices`), elle tait les nombres qu'elles
	 * disent, ou dit le nombre réel d'échéances quand le minimum par échéance n'en laisse qu'une
	 * (`SubscriptionPaymentLib::getPlannedByCount()`). Elle tait toujours le minimum, déjà appliqué aux
	 * cartes et aux échéances, qui se liraient sinon sous un minimum qu'elles ne tiennent pas (décidé le
	 * 2026-11-25, planche amap-b25-minimum). Seul celui qui inscrit lit qu'aucun moyen n'est accepté,
	 * l'adhérent n'ayant rien à y faire.
	 */
	public static function getSubscribeRulePayment(Contract $eContract, Subscription $eSubscription, bool $choices, bool $forOther, ?int $contract = NULL): string {

		$counts = NULL;

		if($choices) {

			$eSubscription->expects(['paymentsPlannedByCount']);

			$byCount = $eSubscription['paymentsPlannedByCount'];
			$counts = (count($byCount) === 1) ? [reset($byCount)['payments']] : [];

		}

		return '<span id="'.self::getRulePaymentId($contract).'">'.ContractUi::getRulePayment($eContract, counts: $counts, missing: $forOther, minimum: FALSE).'</span>';

	}

	/**
	 * Le numéro auquel l'adhérent règle par Wero, quand le contrat accepte le mode Wero du producteur et que ce mode en
	 * porte un (`cMethodAccepted`), prêt à afficher (`MethodUi::getPhone()`).
	 */
	protected static function getWeroPhone(Contract $eContract): ?string {

		foreach($eContract['cMethodAccepted'] as $eMethod) {

			$phone = \payment\MethodUi::getPhone($eMethod);

			if($phone !== NULL) {
				return $phone;
			}

		}

		return NULL;

	}

	/** L'identifiant de la phrase du règlement, celui de sa section dans le formulaire de plusieurs contrats. */
	public static function getRulePaymentId(?int $contract): string {
		return ($contract === NULL) ? 'subscription-rule-payment' : self::getSelectionId($contract, 'payment');
	}

	/** Une échéance par ligne, « 23/11/2026, 230,00 € », la date seule tant qu'aucun montant ne la chiffre. */
	public static function getSubscribeRuleDates(array $paymentsPlanned): string {

		$lines = [];

		foreach($paymentsPlanned as $dueAt => $amount) {
			$date = \util\DateUi::numeric($dueAt, \util\DateUi::DATE);
			$lines[] = ($amount === NULL) ? $date : s("{date}, {amount}", ['date' => $date, 'amount' => \util\TextUi::money($amount)]);
		}

		return implode('<br/>', $lines);

	}

	/**
	 * La somme que la signature engage, juste au-dessus de « Qui signe ? » : le montant du contrat et
	 * son calcul, puis, quand une adhésion se renouvelle en signant, la cotisation et le total. Les
	 * montants viennent de la page (`SubscriptionLib::getEngagementShare()`), au premier rendu comme à
	 * chaque geste.
	 *
	 * Le calcul ne se lit que s'il retombe sur le montant (`calculationShown`) : une multiplication
	 * fausse d'un centime se lirait comme une erreur du logiciel. Une commande par date n'a pas de prix
	 * de la distribution, chaque produit portant le sien.
	 */
	public function getSubscribeShare(Subscription $eSubscription): string {

		$eSubscription->expects(['contract' => ['profile'], 'share', 'billedDistributions', 'amountDistributionShown', 'calculationShown']);

		$billed = $eSubscription['billedDistributions'];

		if(
			$eSubscription['contract']['profile'] === Contract::SEASON_BASKET and
			$eSubscription['calculationShown'] and
			$eSubscription['amountDistributionShown'] !== NULL
		) {
			$detail = p("{value} distribution × {price}", "{value} distributions × {price}", $billed, ['price' => \util\TextUi::money($eSubscription['amountDistributionShown'])]);
		} else {
			$detail = p("{value} distribution", "{value} distributions", $billed);
		}

		return self::getShareRows('subscription-share', s("Montant du contrat"), $detail, $eSubscription['share']);

	}

	/**
	 * La somme de l'envoi de plusieurs contrats, sous « Engagement » : le montant des contrats, puis,
	 * quand l'adhésion se renouvelle en signant, la cotisation et le total, comme la somme d'un seul
	 * contrat (`getSubscribeShare()`). Les montants viennent de la page
	 * (`SubscriptionLib::getShareByPrice()`), au premier rendu comme à chaque geste.
	 */
	public static function getSubscribeSelectionShare(int $contracts, array $share): string {
		return self::getShareRows('subscription-selection-share', p("Montant du contrat", "Montant des {value} contrats", $contracts), '', $share);
	}

	/** Les rangées d'une somme (`util-share`) : le montant, puis la cotisation et le total quand une adhésion se renouvelle. */
	protected static function getShareRows(string $id, string $label, string $detail, array $share): string {

		$h = \main\DesignUi::getShareRow($label, self::getAmountPlanned($share['contract']), detail: $detail);

		if($share['membership'] !== NULL) {
			$h .= \main\DesignUi::getShareRow(s("Cotisation"), \util\TextUi::money($share['membership']), detail: s("à l'AMAP"));
			$h .= \main\DesignUi::getShareTotal(s("Total"), '= '.self::getAmountPlanned($share['total']));
		}

		return \main\DesignUi::getShare($h, attributes: ['id' => $id]);

	}

	/**
	 * Le nombre de règlements, en cartes (`util-choices-cards`), une par nombre réel d'échéances
	 * (`SubscriptionPaymentLib::getPlannedByCount()`) : « 3 fois », puis ce que chaque échéance
	 * vaudrait (`getPaymentCountAmount()`). La carte cochée est celle qui réunit le nombre de la
	 * souscription, et elle poste ce nombre : un geste qui ramène la souscription à moins d'échéances
	 * puis l'en ressort retrouve celui qu'elle avait choisi. Les autres postent le plus petit des
	 * nombres qu'elles réunissent. Une seule carte ne se choisit pas : son nombre part en champ
	 * caché, dans le même conteneur, que chaque geste remplace (`subscription.v.php`) et sous lequel
	 * le refus du champ se pose. `$contract` est la section du formulaire de plusieurs contrats, dont
	 * les champs portent le contrat (`SubscriptionLib::getInputByContract()`).
	 */
	public function getPaymentCountChoices(\util\FormUi $form, Contract $eContract, Subscription $eSubscription, ?int $contract = NULL): string {

		$eSubscription->expects(['paymentCount', 'paymentsPlannedByCount']);

		$byCount = $eSubscription['paymentsPlannedByCount'];

		if($byCount === []) {
			return '';
		}

		$name = ($contract === NULL) ? 'paymentCount' : 'paymentCount['.$contract.']';
		$id = self::getPaymentCountsId($contract);

		$values = [];
		$selected = NULL;

		foreach($byCount as $paymentCount => $planned) {

			if(in_array($eSubscription['paymentCount'], $planned['counts'], TRUE)) {
				$values[$paymentCount] = $eSubscription['paymentCount'];
				$selected = $eSubscription['paymentCount'];
			} else {
				$values[$paymentCount] = $paymentCount;
			}

		}

		if(count($byCount) === 1) {
			return '<div id="'.$id.'" data-wrapper="'.$name.'">'.$form->hidden($name, $values[array_key_first($byCount)]).'</div>';
		}

		$h = '<div class="mb-1" id="'.$id.'" data-wrapper="'.$name.'">';
			$h .= '<div class="util-choices util-choices-cards" data-field="'.$name.'">';

				foreach($byCount as $paymentCount => $planned) {

					$h .= '<label class="util-choice">';
						$h .= $form->inputRadio($name, $values[$paymentCount], NULL, $selected, ['required' => TRUE]);
						$h .= '<b>'.p("{value} fois", "{value} fois", $planned['payments']).'</b>';
						$h .= '<span>'.self::getPaymentCountAmount($planned).'</span>';
					$h .= '</label>';

				}

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/** L'identifiant du conteneur des cartes du nombre de règlements, celui de sa section dans le formulaire de plusieurs contrats. */
	public static function getPaymentCountsId(?int $contract): string {
		return ($contract === NULL) ? 'subscription-payment-counts' : self::getSelectionId($contract, 'counts');
	}

	/**
	 * « 31,00 € par échéance » quand toutes valent le même, « environ 93,00 € par échéance » quand la
	 * dernière ne porte que des centimes de plus, « 46,00 € par échéance, 48,00 € la dernière » sinon
	 * (`SubscriptionPaymentLib::getPlannedByCount()`), et le tiret tant qu'aucun montant ne se chiffre.
	 */
	public static function getPaymentCountAmount(array $range): string {

		if($range['min'] === NULL) {
			return self::getAmountPlanned(NULL);
		}

		$min = '<span class="util-unit">'.\util\TextUi::money($range['min']).'</span>';

		if($range['min'] === $range['max']) {
			return s("{value} par échéance", $min);
		}

		if($range['about']) {
			return s("environ {value} par échéance", $min);
		}

		return s("{value} par échéance, {last} la dernière", ['value' => $min, 'last' => '<span class="util-unit">'.\util\TextUi::money($range['max']).'</span>']);

	}

	/** Un montant annoncé avant la signature, ou le tiret tant qu'aucune formule ne le chiffre. */
	public static function getAmountPlanned(?float $amount): string {
		return ($amount === NULL) ? \util\TextUi::none() : \util\TextUi::money($amount);
	}

	/**
	 * Ce que l'adhérent retient, sous ses dates : leur nombre et le montant de la saison.
	 * `subscription.js` tient le nombre à chaque geste et rend visible la phrase au singulier ou au
	 * pluriel, le navigateur n'ayant pas `p()` pour accorder. Le montant, lui, revient du serveur
	 * avec l'échéancier (`subscription:planned`).
	 */
	protected function getKeptAmount(int $kept, ?float $amount): string {

		$amountShown = '<span class="amap-subscription-kept-amount">'.self::getAmountPlanned($amount).'</span>';

		$h = '<p class="amap-subscription-kept" id="subscription-kept">';
			$h .= '<span class="amap-subscription-kept-one'.(($kept === 1) ? '' : ' hide').'">'.p("{value} distribution retenue, soit {amount}", "{value} distributions retenues, soit {amount}", 1, ['amount' => $amountShown]).'</span>';
			$h .= '<span class="amap-subscription-kept-many'.(($kept === 1) ? ' hide' : '').'">'.p("{value} distribution retenue, soit {amount}", "{value} distributions retenues, soit {amount}", 2, ['value' => '<span class="amap-subscription-kept-value">'.$kept.'</span>', 'amount' => $amountShown]).'</span>';
		$h .= '</p>';

		return $h;

	}

	/**
	 * L'entrée en cours de saison (B-7).
	 *
	 * La maquette montre en plus les distributions passées, verrouillées, devant les restantes. La
	 * grille est un champ : des jetons qui ne postent rien ajouteraient du bruit à l'endroit exact
	 * où l'adhérent compte ce qu'il prend, et la phrase porte déjà leur nombre.
	 */
	protected function getProrata(Contract $eContract, ?string $placeFreeFrom, int $distributionsPast, int $remaining, ?int $minimum, bool $forOther): string {

		if($distributionsPast === 0) {
			return '';
		}

		$h = '<div class="util-block-info">';

			// Une place qu'une résiliée garde encore fait commencer la souscription plus tard
			// (`SubscriptionLib::prepareStart()`) : les distributions écartées ne sont alors pas toutes
			// passées, et c'est la date de la place qui les explique.
			if($placeFreeFrom === NULL) {
				$h .= '<b>'.($forOther ? s("L'adhérent entre en cours de contrat.") : s("Vous entrez en cours de contrat.")).'</b> ';
				$h .= p("{value} distribution est passée, ", "{value} distributions sont passées, ", $distributionsPast);
				$h .= p("{value} reste.", "{value} restent.", $remaining);
			} else {
				$h .= '<b>'.s("La place est libre à partir du {value}.", ContractWaitingUi::getDay($placeFreeFrom)).'</b> ';
				$h .= p("Il reste {value} distribution à partir de cette date.", "Il reste {value} distributions à partir de cette date.", $remaining);
			}

			// Le montant d'une commande par date est la somme de ses cases : il ne se calcule sur
			// aucune assiette de dates. Sur une saison de paniers, les distributions d'avant l'entrée
			// comptent dans le minimum d'absences (`SubscriptionLib::getDistributionsKeptMax()`).
			if($eContract['profile'] === Contract::SEASON_BASKET) {

				if($eContract['absencesMin'] === NULL) {
					$h .= ' '.s("Le montant porte sur celles qui restent.");
				} else {
					$h .= ' '.s("Le montant porte sur celles qui restent, et {past} comme une absence pour atteindre le minimum de {minimum}.", [
						'past' => ($placeFreeFrom === NULL)
							? p("la distribution passée compte", "chaque distribution passée compte", $distributionsPast)
							: p("la distribution d'avant cette date compte", "chaque distribution d'avant cette date compte", $distributionsPast),
						'minimum' => p("{value} absence", "{value} absences", $eContract['absencesMin'])
					]);
				}

			}

			// Le minimum n'est pas un prorata : il est ramené à ce qui reste (`SubscriptionLib::getDistributionsMin()`),
			// et ne change donc que quand il en reste moins que ce que le contrat demande.
			if($eContract['profile'] === Contract::ORDER_BY_DATE and $minimum !== NULL and $minimum < $eContract['distributionsMin']) {
				$h .= ' '.s("Le minimum tombe à {value}, le nombre de distributions qui restent.", $minimum);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que le calendrier a perdu : les distributions que le collectif a annulées sur la période du
	 * contrat, ou dont le producteur a annulé la livraison, et qu'aucune souscription ne prend plus.
	 * La phrase couvre les deux causes sans les nommer : l'adhérent qui souscrit n'a besoin que des
	 * dates qui manquent.
	 */
	protected function getWithdrawn(\Collection $cDistribution): string {

		if($cDistribution->empty()) {
			return '';
		}

		// Les dates en toutes lettres et non leur seul nombre : le compte explique l'arithmétique de la
		// grille, il ne permet pas à l'adhérent de vérifier **la** date qu'il attendait. La collection
		// est déjà triée par date de livraison.
		$dates = [];

		foreach($cDistribution as $eDistribution) {
			$dates[] = \util\DateUi::textual($eDistribution['shopDate']['deliveryDate'], \util\DateUi::DAY_MONTH);
		}

		return '<p class="util-annotation">'.p(
			"Une date est annulée sur cette période, le {dates}. Elle n'est pas au contrat.",
			"{value} dates sont annulées sur cette période, les {dates}. Elles ne sont pas au contrat.",
			$cDistribution->count(),
			['dates' => implode(', ', $dates)]
		).'</p>';

	}

	/** Le minimum du contrat, annoncé au-dessus de la grille ; le plancher d'une date se passe de phrase. */
	protected function getOrderMinimum(?int $minimum, bool $forOther): string {

		if($minimum === NULL) {
			return '';
		}

		return '<p class="util-annotation">'.($forOther
			? p("Le contrat demande à l'adhérent de commander à au moins {value} distribution.", "Le contrat demande à l'adhérent de commander à au moins {value} distributions.", $minimum)
			: p("Le contrat vous demande de commander à au moins {value} distribution.", "Le contrat vous demande de commander à au moins {value} distributions.", $minimum)).'</p>';

	}

	/**
	 * La grille d'une commande par date (planche form-c, cadrage K2 § 6) : une ligne par date, une
	 * colonne par produit, la colonne des dates gardée en vue quand les produits défilent.
	 *
	 * Une case se nomme `number[<distribution>_<product>]`, et c'est aussi son `data-wrapper` : le refus
	 * d'une case (`SubscriptionDistributionProductLib::buildGrid()`) se pose sous elle, dans la largeur de
	 * sa colonne. Le bloc qui contient la grille porte `data-wrapper="kept"`, où tombe le refus du
	 * minimum, qui juge le nombre de dates et non une case : il se lit sous la grille, sur toute sa largeur.
	 *
	 * Une date close (`$closed`, cadrage K2 § 3) et toute la grille quand elle ne s'écrit pas rendent
	 * leurs quantités en texte : une valeur figée ne se montre pas en champ verrouillé. Un produit sans
	 * prix ne se commande pas, sa colonne n'offre pas de champ.
	 *
	 * Le prix de chaque produit est rendu une fois, sous le nom du produit, et ne voyage pas sur les
	 * champs : le montant de la grille se chiffre par le serveur à chaque case (`data-planned`).
	 *
	 * Une date sortie de la souscription (`$cSubscriptionDistributionWithdrawn`, indexée par
	 * distribution) garde son rang, avec sa cause à la place de ses cases, comme la rangée d'une date
	 * perdue sur la saison du producteur (G10-12) : elle n'a plus rien à commander, et la retirer de la
	 * grille faisait baisser le montant sans dire où. Elle n'est barrée et chiffrée que si la
	 * souscription l'a perdue depuis sa signature (`lost`, `SubscriptionDistributionLib::fillWithdrawn()`).
	 *
	 * Chaque date dit son montant dans la dernière colonne, et la rangée « Total » ferme la grille
	 * (`getOrderTotal()`) : les chiffres viennent du Lib (`SubscriptionDistributionProductLib::fillGridFigures()`),
	 * et la réponse de chaque geste les réécrit par leur identifiant (`getOrderAmountId()`). Une date
	 * sortie de la souscription n'a pas de montant, elle ne compte pas à celui du contrat.
	 *
	 * `$cContractProduct` est indexé par produit, `$order` donne les quantités par distribution puis
	 * par produit.
	 */
	protected function getOrderGrid(\util\FormUi $form, \Collection $cDistribution, \Collection $cContractProduct, array $order, array $closed, bool $editable = TRUE, Subscription $eSubscription = new Subscription(), \Collection $cSubscriptionDistributionWithdrawn = new \Collection(), ?int $contract = NULL): string {

		$eSubscription->expects(['amountsByDistribution', 'numbersByProduct', 'amountShown']);

		// Le formulaire de plusieurs contrats range chaque grille sous l'identifiant de son contrat :
		// `kept[<contrat>]` et `number[<contrat>][<date>_<produit>]`.
		$prefix = ($contract === NULL) ? '' : '['.$contract.']';

		$h = '<div class="util-overflow mb-1" data-wrapper="kept'.$prefix.'">';
			$h .= '<div class="util-table util-table-sticky-column util-table-middle amap-subscription-grid" style="--amap-products: '.$cContractProduct->count().'">';

				$h .= '<div class="util-table-head">';
					$h .= '<div>'.s("Date").'</div>';
					foreach($cContractProduct as $eContractProduct) {
						$h .= '<div>';
							// Un produit sans image n'a pas de vignette : le disque gris de `getVignette()` n'en dit rien.
							$h .= ($eContractProduct['product']['vignette'] === NULL) ? '' : '<span>'.\product\ProductUi::getVignette($eContractProduct['product'], '1.5rem', public: TRUE).'</span> ';
							$h .= encode($eContractProduct['product']['name']);
							$h .= '<div class="util-annotation">'.(($eContractProduct['price'] === NULL) ? s("sans prix") : \util\TextUi::money($eContractProduct['price']).\product\UnitUi::getBy($eContractProduct['product']['unit'])).'</div>';
						$h .= '</div>';
					}
					$h .= '<div class="text-end">'.s("Montant (€)").'</div>';
				$h .= '</div>';

				foreach($cDistribution as $eDistribution) {

					if($cSubscriptionDistributionWithdrawn->offsetExists($eDistribution['id'])) {

						$eSubscriptionDistribution = $cSubscriptionDistributionWithdrawn[$eDistribution['id']];

						$h .= '<div class="util-table-row">';
							$h .= '<div>'.($eSubscriptionDistribution['lost'] ? '<span class="util-strikethrough">'.self::getMemberDate($eSubscriptionDistribution['distribution']).'</span>' : self::getMemberDate($eSubscriptionDistribution['distribution'])).'</div>';
							$h .= '<div class="amap-subscription-withdrawn">'.self::getMemberBasket($eSubscription, $eSubscriptionDistribution).'</div>';
						$h .= '</div>';

						continue;

					}

					$date = $eDistribution['shopDate']['deliveryDate'];
					$isClosed = array_key_exists($eDistribution['id'], $closed);
					$open = ($editable and $isClosed === FALSE);

					$h .= '<div class="util-table-row">';

						$h .= '<div>';
							$h .= \util\DateUi::getDayNameShort((int)date('N', strtotime($date))).' '.\util\DateUi::numeric($date, \util\DateUi::DAY_MONTH);
							// Une commande figée ferme toutes ses dates à venir d'un coup, ce que la phrase en tête
							// de la grille dit une fois (`getOrderFrozen()`) : la même mention sous chaque date
							// ne dirait rien de plus. Une date non servie (`CLOSED_UNSERVED`) est perdue pour la
							// souscription, et sa rangée est celle d'une date sortie, plus haut.
							if($isClosed and $closed[$eDistribution['id']] !== SubscriptionDistributionProductLib::CLOSED_SUBSCRIPTIONS) {
								$h .= '<div class="util-annotation">'.match($closed[$eDistribution['id']]) {
									SubscriptionDistributionProductLib::CLOSED_PAST => s("passée"),
									SubscriptionDistributionProductLib::CLOSED_POSTPONED => s("panier reporté"),
									SubscriptionDistributionProductLib::CLOSED_PREPARING => s("en préparation"),
									SubscriptionDistributionProductLib::CLOSED_ORDERS => s("commandes fermées")
								}.'</div>';
							}
						$h .= '</div>';

						foreach($cContractProduct as $productId => $eContractProduct) {

							$index = $eDistribution['id'].'_'.$productId;
							// La grille ne porte que les cases remplies : une case absente est une case vide.
							$number = $order[$eDistribution['id']][$productId] ?? NULL;

							if($open and $eContractProduct['price'] !== NULL) {
								$h .= '<div class="amap-subscription-quantity" data-wrapper="number'.$prefix.'['.$index.']">';
									$h .= $form->number('number'.$prefix.'['.$index.']', ($number === NULL) ? NULL : (float)$number, ['min' => 0, 'step' => 0.01]);
								$h .= '</div>';
							} else {
								$h .= '<div>'.(($number === NULL) ? '' : \util\TextUi::number($number, NULL)).'</div>';
							}

						}

						$h .= '<div class="text-end" id="'.self::getOrderAmountId($contract, $eDistribution['id']).'">'.self::getOrderAmount($eSubscription['amountsByDistribution'][$eDistribution['id']]).'</div>';

					$h .= '</div>';

				}

				$h .= $this->getOrderTotal($cContractProduct, $eSubscription['numbersByProduct'], $eSubscription['amountShown'], $contract);

			$h .= '</div>';
		$h .= '</div>';

		// Il faut une date à recopier et une autre pour la recevoir. Les rangs ouverts se comptent un à un :
		// une date non servie est à la fois retirée et close, et une soustraction la retirerait deux fois.
		$open = $cDistribution->find(fn(Distribution $eDistribution) => (
			$cSubscriptionDistributionWithdrawn->offsetExists($eDistribution['id']) === FALSE and
			array_key_exists($eDistribution['id'], $closed) === FALSE
		))->count();

		if($editable and $open >= 2) {
			$h .= $form->button(s("Recopier la première date partout"), ['class' => 'btn btn-outline-primary btn-sm mb-1 amap-subscription-grid-copy']);
		}

		return $h;

	}

	/**
	 * La rangée qui ferme la grille : la quantité de chaque produit sur les dates qui comptent, puis le
	 * montant du contrat tel que le Lib le chiffre, et non la somme des dates, chacune arrondie pour
	 * elle-même. Pendant une saisie refusée, le produit d'une case refusée (`NULL`) et le montant disent
	 * un tiret.
	 */
	public function getOrderTotal(\Collection $cContractProduct, array $numbersByProduct, ?float $amountShown, ?int $contract = NULL): string {

		$h = '<div class="util-table-row" id="'.self::getOrderTotalId($contract).'">';

			$h .= '<div><b>'.s("Total").'</b></div>';

			// Comme la grille, le compte ne porte que les produits commandés : un produit absent fait 0.
			// Un produit présent à NULL a une case refusée et s'écrit avec un tiret, ce qu'un `?? 0.0`
			// changerait en zéro.
			foreach($cContractProduct as $productId => $eContractProduct) {

				$number = array_key_exists($productId, $numbersByProduct) ? $numbersByProduct[$productId] : 0.0;

				$h .= '<div><b>'.(($number === NULL) ? \util\TextUi::none() : \util\TextUi::number($number, NULL)).'</b></div>';

			}

			$h .= '<div class="text-end"><b>'.self::getOrderAmount($amountShown).'</b></div>';

		$h .= '</div>';

		return $h;

	}

	/** Un montant de la grille, sans symbole : l'unité est dans l'en-tête de la colonne. */
	public static function getOrderAmount(?float $amount): string {
		return ($amount === NULL) ? \util\TextUi::none() : \util\TextUi::number($amount, 2);
	}

	/** La cellule du montant d'une date, sous le nom de son contrat dans le formulaire de plusieurs contrats. */
	public static function getOrderAmountId(?int $contract, int $distribution): string {
		return ($contract === NULL) ? 'subscription-order-amount-'.$distribution : self::getSelectionId($contract, 'order-amount-'.$distribution);
	}

	/** La rangée « Total » de la grille, sous le nom de son contrat dans le formulaire de plusieurs contrats. */
	public static function getOrderTotalId(?int $contract): string {
		return ($contract === NULL) ? 'subscription-order-total' : self::getSelectionId($contract, 'order-total');
	}

	/**
	 * Jusqu'à quand se modifie la prochaine date ouverte, en tête de la grille, à la première commande
	 * comme sur la grille rouverte (`SubscriptionDistributionProductLib::getOrderUntil()`).
	 */
	protected static function getOrderUntil(Subscription $eSubscription): string {

		$eSubscription->expects(['eDistributionOrderNext', 'orderUntil']);

		if($eSubscription['orderUntil'] === NULL) {
			return '';
		}

		return '<p>'.s("La commande du {date} reste modifiable jusqu'au {until} à {hour}.", [
			'date' => \util\DateUi::numeric($eSubscription['eDistributionOrderNext']['shopDate']['deliveryDate'], \util\DateUi::DAY_MONTH),
			'until' => \util\DateUi::numeric(substr($eSubscription['orderUntil'], 0, 10), \util\DateUi::DAY_MONTH),
			'hour' => substr($eSubscription['orderUntil'], 11, 5)
		]).'</p>';

	}

	/**
	 * La commande figée à la clôture des souscriptions (`orderFrozen`,
	 * `SubscriptionDistributionProductLib::prepareClosed()`), dite à chacun : à l'adhérent, qui ne la
	 * change plus, à qui s'adresser ; au producteur, qui la change seul, que l'adhérent ne la change
	 * plus ; au bureau, qui la lit, les deux.
	 */
	protected static function getOrderFrozen(Subscription $eSubscription, ?string $side): string {

		$eSubscription->expects(['orderFrozen', 'customer', 'contract' => ['subscriptionEndAt', 'producer' => ['producer' => ['name']]]]);

		if($eSubscription['orderFrozen'] === FALSE) {
			return '';
		}

		$values = [
			'date' => \util\DateUi::numeric($eSubscription['contract']['subscriptionEndAt'], \util\DateUi::DAY_MONTH),
			'customer' => encode($eSubscription['customer']->getName()),
			'producer' => encode($eSubscription['contract']['producer']['producer']['name'])
		];

		return '<p>'.match($side) {
			NULL => s("Votre commande est figée depuis la clôture des souscriptions, le {date}. Pour la changer, adressez-vous à {producer}.", $values),
			Contract::PRODUCER => s("La commande de {customer} est figée depuis la clôture des souscriptions, le {date}.", $values),
			Contract::AMAP => s("La commande de {customer} est figée depuis la clôture des souscriptions, le {date}. Pour la changer, l'adhérent s'adresse à {producer}.", $values)
		}.'</p>';

	}

	/**
	 * La commande d'une souscription déjà écrite : la grille de la souscription rouverte sur sa fiche,
	 * ses dates closes en texte (cadrage K2 § 3) et ses dates perdues à leur rang. Elle ne s'écrit que
	 * si la souscription l'accepte et que celui qui la lit en a le droit (`assertUpdateOrder()`), sinon
	 * elle se lit.
	 */
	protected function getOrder(\util\FormUi $form, Subscription $eSubscription, int $upcoming, ?string $side): string {

		$eSubscription->expects(['cDistributionGrid', 'cSubscriptionDistributionWithdrawn', 'cContractProductOrder', 'order', 'closed', 'eDistributionOrderNext', 'orderUntil']);

		$h = self::getOrderFrozen($eSubscription, $side).self::getOrderUntil($eSubscription);

		if(
			$eSubscription->assertUpdateOrder() === FALSE or
			$eSubscription['eDistributionOrderNext']->empty()
		) {
			return $h.$this->getOrderGrid($form, $eSubscription['cDistributionGrid'], $eSubscription['cContractProductOrder'], $eSubscription['order'], $eSubscription['closed'], FALSE, $eSubscription, $eSubscription['cSubscriptionDistributionWithdrawn']);
		}

		// Le montant se redemande au serveur à chaque case, par la porte de l'enregistrement (`data-planned`).
		$h .= $form->openAjax('/amap/subscription:doUpdateOrder', ['id' => 'subscription-order', 'data-planned' => '/amap/subscription:plannedOrder', 'data-upcoming' => $upcoming]);

			$h .= $form->hidden('id', $eSubscription);

			// Le côté revient avec la réponse, qui rend la fiche entière (`get()`) : sans lui, celle du
			// collectif perdrait ses premiers rangs à chaque enregistrement.
			if($side !== NULL) {
				$h .= $form->hidden('origin', $side);
			}

			$h .= $this->getOrderGrid($form, $eSubscription['cDistributionGrid'], $eSubscription['cContractProductOrder'], $eSubscription['order'], $eSubscription['closed'], TRUE, $eSubscription, $eSubscription['cSubscriptionDistributionWithdrawn']);

			$h .= '<div>'.$form->submit(s("Enregistrer la commande")).'</div>';

		$h .= $form->close();

		return $h;

	}

	/**
	 * La formule d'une souscription telle que le producteur l'a créée (« POMME × 2 »), suivie des parts
	 * quand l'adhérent en a pris plusieurs. La quantité de produit qu'elles donnent ne se dit qu'où l'on
	 * prépare et facture.
	 *
	 * Une formule qui laisse sa quantité à l'adhérent, ou une ligne retirée du contrat depuis le
	 * brouillon, n'a pas de quantité à elle : c'est alors celle que l'adhérent a saisie qui suit le nom.
	 */
	public static function getFormula(Subscription $eSubscription): string {

		$eSubscription->expects(['product' => ['name'], 'number', 'parts', 'eContractProduct']);

		$eContractProduct = $eSubscription['eContractProduct'];

		if($eContractProduct->empty() or $eContractProduct['number'] === NULL) {
			return encode($eSubscription['product']['name']).'&nbsp;×&nbsp;'.\util\TextUi::number($eSubscription['number'], NULL);
		}

		$h = encode($eSubscription['product']['name']);

		if((float)$eContractProduct['number'] !== 1.0) {
			$h .= '&nbsp;×&nbsp;'.\util\TextUi::number($eContractProduct['number'], NULL);
		}

		if($eSubscription['parts'] > 1) {
			$h .= ', '.s("{value} parts", \util\TextUi::number($eSubscription['parts'], NULL));
		}

		return $h;

	}

	/**
	 * Les produits proposés, en cartes (`util-choices-cards`) plutôt qu'en liste déroulante : c'est le
	 * choix qui porte le prix, et un `<select>` cacherait les autres produits derrière un geste. Les
	 * cartes se partagent la largeur qui les accueille, une par rangée au téléphone ou dans un panneau
	 * étroit. `$current` marque « Actuel » le produit que la souscription tient déjà, dans le panneau
	 * qui le change (`updateProduct()`).
	 */
	public static function getProductChoices(\util\FormUi $form, Subscription $eSubscription, string $name = 'product', bool $current = FALSE): string {

		$checked = $eSubscription['product']->notEmpty() ? $eSubscription['product']['id'] : NULL;

		$h = '<div class="util-choices util-choices-cards" data-field="'.$name.'">';

			foreach($eSubscription['cContractProductOffered'] as $eContractProduct) {
				$h .= self::getProductChoice($form, $name, $eContractProduct, $checked, $current and $eContractProduct['product']['id'] === $checked);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La carte d'un produit : son nom, son prix par distribution, puis l'exemple de panier et la
	 * description, dont la longueur varie d'un produit à l'autre et qui, placés avant, décaleraient les
	 * prix d'une carte à sa voisine. Le prix vient de la ligne du contrat, catalogue compris, que le Lib
	 * a déjà calculé.
	 */
	public static function getProductChoice(\util\FormUi $form, string $name, ContractProduct $eContractProduct, ?int $checked, bool $current = FALSE): string {

		$eProduct = $eContractProduct['product'];

		$h = '<label class="util-choice">';
			$h .= $form->inputRadio($name, $eProduct['id'], NULL, $checked, ['required' => TRUE]);
			$h .= '<b>'.ContractProductUi::getName($eContractProduct).'</b>';
			$h .= '<span>'.s("{value} par distribution", '<span class="util-unit">'.\util\TextUi::money($eContractProduct['pricePartShown']).'</span>').'</span>';
			$h .= ContractProductUi::getExample($eProduct);

			// La description est du XML d'éditeur, que seul `value()` traduit en HTML.
			if($eProduct['description'] !== NULL) {
				$h .= '<div class="color-muted">'.new \editor\EditorUi()->value($eProduct['description']).'</div>';
			}

			if($current) {
				$h .= '<span class="badge badge-success">'.s("Actuel").'</span>';
			}
		$h .= '</label>';

		return $h;

	}

	/**
	 * Un contrat à une seule ligne n'offre pas de choix : le champ devient la phrase de ce qu'on
	 * prend, et la valeur part en caché (CL-07).
	 */
	protected function getProductField(\util\FormUi $form, Subscription $eSubscription, ?int $contract = NULL): string {

		$cContractProduct = $eSubscription['cContractProductOffered'];
		$name = ($contract === NULL) ? 'product' : 'product['.$contract.']';

		if($cContractProduct->count() === 1) {

			$eContractProduct = $cContractProduct->first();

			$h = '<div class="util-block util-block-inside">';
				$h .= '<p><b>'.ContractProductUi::getName($eContractProduct).'</b>, ';
				$h .= s("{value} la distribution.", \util\TextUi::money($eContractProduct['pricePartShown']));
				$h .= '</p>';
				$h .= ContractProductUi::getExample($eContractProduct['product']);
			$h .= '</div>';

			return $h.$form->hidden($name, $eContractProduct['product']);

		}

		if($contract === NULL) {
			return $form->dynamicGroup($eSubscription, 'product');
		}

		// Le describer écrit le nom `product` dans ses cartes : le formulaire de plusieurs contrats
		// le remplace par celui de la section.
		return $form->dynamicGroup($eSubscription, $name, function(\PropertyDescriber $d) use ($name) {
			$d->field = fn(\util\FormUi $form, Subscription $e) => SubscriptionUi::getProductChoices($form, $e, $name);
		});

	}

	/**
	 * La phrase qui annonce le contrat au-dessus de la grille : ce qu'il compte de distributions, et
	 * ce qu'il demande d'en retenir.
	 */
	protected function getDatesAnnouncement(Contract $eContract, int $remaining, ?int $minimum, ?int $maximum, int $distributionsTotal, bool $forOther): string {

		// Les deux grandeurs ne divergent que sur une entrée en cours de saison. Tant qu'elles se
		// confondent, la phrase n'emploie ni « en tout » ni « restantes » : il n'y a qu'une échelle, et
		// deux mots qui en suggéreraient deux feraient chercher au lecteur une différence qui n'existe
		// pas.
		$both = ($distributionsTotal !== $remaining);

		$h = '<p class="util-annotation">';

			if($minimum === NULL and $maximum === NULL) {

				if($both) {

					$h .= $forOther
						? p("Le contrat compte {value} distribution en tout, dont {remaining} restantes, et laisse l'adhérent choisir combien il en prend, au moins une.", "Le contrat compte {value} distributions en tout, dont {remaining} restantes, et laisse l'adhérent choisir combien il en prend, au moins une.", $distributionsTotal, ['remaining' => $remaining])
						: p("Le contrat compte {value} distribution en tout, dont {remaining} restantes, et vous laisse choisir combien vous en prenez, au moins une.", "Le contrat compte {value} distributions en tout, dont {remaining} restantes, et vous laisse choisir combien vous en prenez, au moins une.", $distributionsTotal, ['remaining' => $remaining]);

				} else {

					$h .= $forOther
						? p("Le contrat compte {value} distribution et laisse l'adhérent choisir combien il en prend, au moins une.", "Le contrat compte {value} distributions et laisse l'adhérent choisir combien il en prend, au moins une.", $distributionsTotal)
						: p("Le contrat compte {value} distribution et vous laisse choisir combien vous en prenez, au moins une.", "Le contrat compte {value} distributions et vous laisse choisir combien vous en prenez, au moins une.", $distributionsTotal);

				}

			} else if($eContract['profile'] === Contract::SEASON_BASKET) {

				// L'engagement d'une saison se dit en absences, les mots du contrat
				// (`ContractUi::getAbsencesEngagement()`), et non en dates à retenir.
				$values = ['remaining' => $remaining, 'engagement' => ContractUi::getAbsencesEngagement($eContract['absencesMin'], $eContract['absencesMax'])];

				if($eContract['absencesMax'] === 0) {
					$h .= $both
						? p("Le contrat compte {value} distribution en tout, dont {remaining} restantes, sans absence possible.", "Le contrat compte {value} distributions en tout, dont {remaining} restantes, sans absence possible.", $distributionsTotal, $values)
						: p("Le contrat compte {value} distribution, sans absence possible.", "Le contrat compte {value} distributions, sans absence possible.", $distributionsTotal, $values);
				} else {
					$h .= $both
						? p("Le contrat compte {value} distribution en tout, dont {remaining} restantes, et permet {engagement}.", "Le contrat compte {value} distributions en tout, dont {remaining} restantes, et permet {engagement}.", $distributionsTotal, $values)
						: p("Le contrat compte {value} distribution et permet {engagement}.", "Le contrat compte {value} distributions et permet {engagement}.", $distributionsTotal, $values);
				}

			} else {

				// La règle est la phrase de l'engagement, la même que sur la fiche du contrat et sur la
				// carte (`ContractUi::getEngagement()`), comptée sur ce qui reste à prendre. Deux phrases
				// et non une : le compte du contrat se décline de son côté, et l'engagement porte déjà
				// son propre accord.
				$h .= $both
					? p("Le contrat compte {value} distribution en tout, dont {remaining} restantes.", "Le contrat compte {value} distributions en tout, dont {remaining} restantes.", $distributionsTotal, ['remaining' => $remaining])
					: p("Le contrat compte {value} distribution.", "Le contrat compte {value} distributions.", $distributionsTotal);

				$engagement = ContractUi::getEngagement($minimum, $maximum);

				$h .= ' '.($forOther
					? s("L'adhérent retient {value}.", $engagement)
					: s("Vous retenez {value}.", $engagement));

				// Une absence se pose sur une date retenue, au-dessus du minimum : la grille retient d'office
				// tout ce qui reste, ou le maximum quand il y en a un, et un nombre exact n'en laisse aucune.
				// La règle est celle du compteur (`getDatesCounter()`), qui la suit ensuite au geste.
				if($minimum !== NULL and $minimum !== $maximum) {

					$absences = ($maximum ?? $remaining) - $minimum;

					$h .= ' '.($forOther
						? p(
							"L'adhérent peut donc poser {value} absence.",
							"L'adhérent peut donc poser {value} absences.",
							$absences
						)
						: p(
							"Vous pouvez donc poser {value} absence.",
							"Vous pouvez donc poser {value} absences.",
							$absences
						));

				}

			}

		$h .= '</p>';

		return $h;

	}

	/**
	 * La grille des dates, un jeton par distribution du contrat, groupée par mois.
	 *
	 * Deux comptes, et ils ne disent pas la même chose. `$distributionsTotal` est ce que le contrat
	 * porte, et c'est lui que la phrase annonce, parce qu'elle parle du contrat ; le cardinal des
	 * restantes est ce que la grille propose, et c'est lui que le compteur, les absences et
	 * `data-total` suivent. Les deux ne se rejoignent qu'avant le début de la saison, et les
	 * confondre faisait annoncer par une souscription tardive un contrat plus court d'autant de
	 * distributions qu'il en avait déjà tenues.
	 *
	 * ⚠️ Deux `data-wrapper` sans `form-group`, parce que les refus qu'ils reçoivent jugent une liste
	 * et n'ont pas de champ à teinter. Le nom du fail les pose ici, sous le compteur, plutôt que dans
	 * le bandeau global, où ils auraient désigné un geste sans dire lequel. Le conteneur porte `dates`,
	 * le refus des dates que la vente de l'adhérent ne servira plus (`dates.preparing`). Le bloc du
	 * compteur porte `kept`, les deux refus du nombre de dates, le minimum
	 * (`SubscriptionLib::prepareKept()`) et le maximum (`kept.maximum`), et rien d'autre :
	 * `subscription.js` les retire dès que le nombre revient dans les bornes, alors que le refus des
	 * dates reste vrai tant que la date fautive est cochée.
	 *
	 * Un contrat qui pose un maximum laisse décochées des dates qui ne sont pas prises, et ce ne sont
	 * pas des absences : celles-ci se posent sur les dates retenues, au-dessus du minimum.
	 *
	 * L'adhérent ne lit la phrase que sur un contrat sans minimum ni maximum : dès qu'il y en a un, le
	 * compteur sous la grille dit le total, la règle et le montant, et la phrase redirait le même
	 * nombre au-dessus (G10-15, piste A). Celui qui inscrit la garde, ses tuiles ne disant pas la règle.
	 *
	 * Sur un contrat où une date décochée devient une absence (`Contract::hasAbsencesAtSignature()`),
	 * le jeton décoché porte l'icône d'une absence de la fiche signée (`getDateCanceled()`), et la
	 * distribution qui reçoit chaque livraison se choisit sous la grille (`getDatesHosts()`).
	 */
	protected function getDatesField(\util\FormUi $form, Contract $eContract, Subscription $eSubscription, \Collection $cDistributionRemaining, \Collection $cDistributionKept, ?int $minimum, int $minimumKept, ?int $maximum, int $distributionsTotal, bool $forOther): string {

		$remaining = $cDistributionRemaining->count();

		$postponed = $eContract->hasAbsencesAtSignature();

		$counted = ($minimum !== NULL or $maximum !== NULL);

		$h = ($forOther or $counted === FALSE)
			? $this->getDatesAnnouncement($eContract, $remaining, $minimum, $maximum, $distributionsTotal, $forOther)
			: '';

		$months = self::getMonths($cDistributionRemaining);

		// `data-kept-min` est le plancher que le POST refuse de franchir, et il vaut au moins 1 même sans
		// minimum de contrat : c'est lui qui teinte le manque. `data-maximum` vaut 0 sans maximum, et
		// gouverne sinon la queue des dates de trop ; le montant, lui, suit les dates cochées.
		$h .= '<div data-wrapper="dates" class="amap-subscription-dates" data-kept-min="'.$minimumKept.'" data-maximum="'.($maximum ?? 0).'" data-total="'.$remaining.'">';

			$h .= $this->getDatesGrid($form, $months, $cDistributionKept, $postponed);

			$h .= '<div data-wrapper="kept">';

				// Le compteur ne sort que sur un contrat qui pose un minimum ou un maximum. Sans l'un ni
				// l'autre il n'a ni seuil à teinter ni queue de phrase à montrer, et sa première moitié
				// redit mot pour mot la tuile des distributions retenues, qui est en haut de l'écran et
				// compte la même chose.
				if($counted) {
					$h .= $this->getDatesCounter($eContract, $eSubscription['datesCounter'], $distributionsTotal, count($months), $forOther, $eSubscription['amountShown']);
				}

				// Le refus au geste, que `subscription.js` montre quand la date décochée ferait passer sous
				// le plancher. La phrase est rendue ici pour la même raison que les queues de phrase du
				// compteur, et `form-error-message` est la classe que la chaîne d'erreur pose à cet endroit
				// même quand le refus vient du POST.
				//
				// Elle est rendue quel que soit le contrat : sans elle, la grille se laissait vider en
				// entier dès qu'aucun minimum n'était posé, et le POST écrivait un brouillon qui ne
				// retenait aucune date.
				$h .= '<div id="subscription-minimum-refused" class="form-error-message hide">'.$this->getDatesMinimumRefused($eContract, $remaining, $minimum, $minimumKept, $forOther).'</div>';

			$h .= '</div>';

		$h .= '</div>';

		if($postponed) {
			$h .= $this->getDatesHosts($form, $eSubscription, $forOther);
		}

		return $h;

	}

	/**
	 * Sous la grille, la distribution qui reçoit la livraison de chaque date décochée : le champ
	 * « Reporter la livraison sur » d'une absence posée après la signature (`SubscriptionDistributionUi`),
	 * une ligne par absence, la date quittée au libellé. Les dates proposées sont celles que la
	 * souscription retient, plus tôt ou plus tard, sans le délai de prévenance : la signature n'a encore
	 * créé aucune vente (`SubscriptionLib::prepareAbsent()`).
	 *
	 * Aucune date n'est choisie d'office, comme dans le panneau de l'absence : la première proposée
	 * peut précéder la date quittée. Le `select` ne porte donc pas `required`, que `FormUi::select()`
	 * rend sans « < Choisir > » : « Continuer » refuse une ligne sans choix par le message de l'envoi
	 * (`data-missing`, `AmapSubscriptionSteps.next()`), et l'envoi le refuse aussi
	 * (`Subscription::postponedTo.missing`).
	 *
	 * Le bloc revient du serveur à chaque geste (`subscription:planned`, `subscription:plannedEnroll`),
	 * avec les choix déjà faits, et reste vide tant qu'aucune date n'est décochée.
	 */
	public function getDatesHosts(\util\FormUi $form, Subscription $eSubscription, bool $forOther): string {

		$eSubscription->expects(['cDistributionKept', 'cDistributionAbsent', 'postponedTo']);

		$h = '<div id="subscription-hosts">';

			if($eSubscription['cDistributionAbsent']->notEmpty()) {

				$h .= '<h4>'.($forOther ? s("Où l'adhérent reçoit-il la livraison de chaque absence ?") : s("Où recevez-vous le panier de chaque absence ?")).'</h4>';

				$values = [];

				foreach($eSubscription['cDistributionKept'] as $eDistribution) {
					$values[$eDistribution['id']] = DistributionUi::getDayTitle($eDistribution['shopDate']['deliveryDate']);
				}

				foreach($eSubscription['cDistributionAbsent'] as $eDistribution) {

					$eDistributionHost = $eSubscription['postponedTo'][$eDistribution['id']];

					$h .= $form->group(
						DistributionUi::getDayTitle($eDistribution['shopDate']['deliveryDate']),
						$form->select('postponedTo['.$eDistribution['id'].']', $values, $eDistributionHost->empty() ? NULL : $eDistributionHost['id'], ['data-missing' => AlertUi::getError('Subscription::postponedTo.missing')])
					);

				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le refus au geste qui ferait passer sous le plancher. Sur une saison de paniers qui limite les
	 * absences, le plancher est ce que le maximum d'absences laisse, et la phrase compte les absences
	 * (`SubscriptionLib::getDistributionsKeptMin()`).
	 */
	protected function getDatesMinimumRefused(Contract $eContract, int $remaining, ?int $minimum, int $minimumKept, bool $forOther): string {

		if($minimum === NULL) {
			return s("Une souscription retient au moins une distribution. Pour libérer celle-ci, retenez-en une autre d'abord.");
		}

		if($eContract['profile'] === Contract::ORDER_BY_DATE) {
			return p(
				"Il reste {value} distribution retenue, le minimum du contrat. Pour libérer celle-ci, retenez-en une autre d'abord.",
				"Il reste {value} distributions retenues, le minimum du contrat. Pour libérer celle-ci, retenez-en une autre d'abord.",
				$minimum
			);
		}

		$absences = $remaining - $minimumKept;

		if($absences === 0) {
			return s("Le contrat ne permet aucune absence.");
		}

		return $forOther
			? p(
				"L'adhérent a déjà l'absence que permet le contrat. Pour laisser celle-ci, cochez-en d'abord une autre.",
				"L'adhérent a déjà les {value} absences que permet le contrat. Pour laisser celle-ci, cochez-en d'abord une autre.",
				$absences
			)
			: p(
				"Vous avez déjà l'absence que permet le contrat. Pour laisser celle-ci, cochez-en d'abord une autre.",
				"Vous avez déjà les {value} absences que permet le contrat. Pour laisser celle-ci, cochez-en d'abord une autre.",
				$absences
			);

	}

	/**
	 * Les distributions groupées par mois, dans l'ordre où la collection les rend.
	 *
	 * Le groupement remonte au-dessus de la grille parce que son cardinal sert aussi au compteur :
	 * le nombre de blocs de mois décide s'il se colle au bas de la fenêtre, et le recompter sur place
	 * ferait diverger les deux le jour où l'un des deux change de maille.
	 */
	protected static function getMonths(\Collection $cDistribution): array {

		$months = [];

		foreach($cDistribution as $eDistribution) {
			$months[substr($eDistribution['shopDate']['deliveryDate'], 0, 7)][] = $eDistribution;
		}

		return $months;

	}

	/**
	 * Les jetons eux-mêmes, dans le balisage du produit : `FormUi::checkbox()` avec `util-date` posé
	 * en attribut de champ, exactement comme la grille des distributions tenues.
	 */
	protected function getDatesGrid(\util\FormUi $form, array $months, \Collection $cDistributionKept, bool $postponed): string {

		if($months === []) {

			return \main\DesignUi::getBlockEmpty(s("Aucune distribution sur cette période"), s("Le producteur ne livre aucune distribution entre ces deux dates."));

		}

		$h = '<div class="util-dates">';

			foreach($months as $month => $distributions) {

				$h .= '<div class="util-dates-month">';
					$h .= '<div class="util-label mb-1">'.\util\DateUi::textual($month.'-01', \util\DateUi::MONTH_YEAR).'</div>';
					$h .= '<div class="util-dates-grid">';

						foreach($distributions as $eDistribution) {
							$h .= $postponed
								? $this->getDateTokenPostponed($form, $eDistribution, $cDistributionKept->offsetExists($eDistribution['id']))
								: $this->getDateToken($form, $eDistribution, $cDistributionKept->offsetExists($eDistribution['id']), FALSE);
						}

					$h .= '</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'adhérent dit son propre geste, le producteur et le référent posent l'absence d'un autre.
	 */
	protected static function getAbsentLabel(bool $forProducer): string {
		return $forProducer ? s("Poser une absence") : s("Je ne viendrai pas");
	}

	/**
	 * Le jeton d'une date qui ouvre un geste d'absence, la poser ou l'annuler : un lien vers le
	 * panneau, au même gabarit que la case qu'il remplace, et non une case qui se cocherait dans un
	 * formulaire qu'il n'y a pas.
	 */
	protected function getDateGesture(SubscriptionDistribution $eSubscriptionDistribution, ?string $side): string {

		$time = strtotime($eSubscriptionDistribution['distribution']['shopDate']['deliveryDate']);

		[$url, $icon, $state] = match($eSubscriptionDistribution['gesture']) {
			'absent', 'hosted' => [SubscriptionDistributionUi::urlAbsent($eSubscriptionDistribution, $side), NULL, ''],
			'keep' => [SubscriptionDistributionUi::urlKeep($eSubscriptionDistribution, $side), 'calendar-x', ' util-date-canceled']
		};

		return '<a href="'.$url.'" class="util-date'.$state.'">'.\main\DesignUi::getDateLabel((int)date('N', $time), (int)date('j', $time), $icon).'</a>';

	}

	/**
	 * Le jeton d'une date sans panier et sans geste : la date annulée du socle, qui ne s'ouvre pas.
	 */
	protected function getDateCanceled(Distribution $eDistribution): string {

		$time = strtotime($eDistribution['shopDate']['deliveryDate']);

		return '<span class="util-date util-date-canceled">'.\main\DesignUi::getDateLabel((int)date('N', $time), (int)date('j', $time), 'calendar-x').'</span>';

	}

	/**
	 * Le jeton d'une date sur un contrat où la décocher pose une absence : l'icône de l'absence de la
	 * fiche signée (`getDateCanceled()`) est rendue sur chaque jeton, et `subscription.js` ne la montre
	 * que décochée.
	 */
	protected function getDateTokenPostponed(\util\FormUi $form, Distribution $eDistribution, bool $checked): string {

		$time = strtotime($eDistribution['shopDate']['deliveryDate']);

		$label = \main\DesignUi::getDateLabel((int)date('N', $time), (int)date('j', $time)).\Asset::icon('calendar-x', ['class' => $checked ? 'hide' : '']);

		return $form->checkbox('kept[]', $eDistribution['id'], [
			'checked' => $checked,
			'callbackFieldAttributes' => ['class' => 'util-date'],
			'callbackLabel' => fn($input) => $input.$label
		]);

	}

	protected function getDateToken(\util\FormUi $form, Distribution $eDistribution, bool $checked, bool $disabled, ?string $icon = NULL): string {

		$date = $eDistribution['shopDate']['deliveryDate'];
		$time = strtotime($date);

		$label = \main\DesignUi::getDateLabel((int)date('N', $time), (int)date('j', $time), $icon);

		$attributes = [
			'checked' => $checked,
			// `FormUi::inputCheckbox()` normalise `checked` et retire la clé quand elle est fausse ;
			// il ne fait rien de `disabled`, et `attrs()` ne laisse tomber un attribut que lorsqu'il
			// vaut NULL. Un `FALSE` posé ici rendrait donc `disabled=""`, qui verrouille la case.
			'disabled' => $disabled ? 'disabled' : NULL,
			'callbackFieldAttributes' => ['class' => 'util-date'],
			'callbackLabel' => fn($input) => $input.$label
		];

		return $form->checkbox('kept[]', $eDistribution['id'], $attributes);

	}

	/**
	 * Le compteur sous la grille, en carte de chiffres comme la fiche d'un contrat signé
	 * (`getFigures()`) : les distributions retenues, les absences, le montant. Collé au bas de la
	 * fenêtre dès que la grille et lui ne se voient plus ensemble.
	 *
	 * Le seuil est un nombre de **blocs de mois** et non de dates : à 360 px `util-dates` se réduit à
	 * deux colonnes de mois, la grille s'allonge donc par paires de mois, et 36 dates réparties sur
	 * six mois tiennent là où 28 réparties sur sept ne tiennent plus. Mesuré à sept sur les trois
	 * hauteurs de 360 px dès qu'un mois porte quatre dates, c'est-à-dire le cas d'une AMAP
	 * hebdomadaire ; aux largeurs supérieures la bascule arrive bien plus tard, et le seuil se cale
	 * sur le cas le plus serré. Se tromper vers le collage ne coûte que la barre, se tromper dans
	 * l'autre sens fait perdre de vue le chiffre qu'on surveille en décochant.
	 *
	 * Seule une saison de paniers rend ce compteur (`getDatesField()`), et une date décochée y compte
	 * comme une absence : le plancher de dates est le maximum d'absences, le plafond de dates leur
	 * minimum.
	 *
	 * ⚠️ Les libellés et les queues sont rendus à leurs deux accords, et `subscription.js` n'en montre
	 * que ceux qui valent pour le nombre coché. C'est ce qui garde les libellés et leur pluriel dans `s()`
	 * et `p()`, du côté qui sait traduire : un compteur qui se réécrit dans le navigateur y ramènerait
	 * ses phrases, hors de portée des traductions.
	 */
	protected function getDatesCounter(Contract $eContract, array $counter, int $distributionsTotal, int $months, bool $forOther, ?float $amount): string {

		$keptLabel = self::getDatesCounterAgreed('kept-label', $counter['kept'], [
			p("distribution retenue", "distributions retenues", 1),
			p("distribution retenue", "distributions retenues", 2)
		]);

		$keptValue = '<span id="subscription-counter-kept">'.$counter['kept'].'</span> <small>'.(($distributionsTotal === $counter['total']) ? s("sur {value}", $counter['total']) : s("sur les {value} restantes", $counter['total'])).'</small>';

		// Le refus du nombre de dates se dit sous le chiffre en cause : trop peu de dates retenues sont
		// des absences de trop, trop de dates des absences qui manquent au minimum.
		$refusals = '<span id="subscription-counter-under"'.(($counter['under'] > 0) ? '' : ' class="hide"').'>';
			$refusals .= self::getDatesCounterAgreed('under', $counter['under'], [s("une absence de trop"), s("{value} absences de trop", '<span id="subscription-counter-under-value">'.$counter['under'].'</span>')]);
		$refusals .= '</span>';

		if($counter['over'] !== NULL) {

			$refusals .= '<span id="subscription-counter-over"'.(($counter['over'] > 0) ? '' : ' class="hide"').'>';
				$refusals .= self::getDatesCounterAgreed('over', $counter['over'], [s("il manque une absence"), s("il manque {value} absences", '<span id="subscription-counter-over-value">'.$counter['over'].'</span>')]);
			$refusals .= '</span>';

		}

		$refused = ($counter['refused'] !== NULL);

		$refusals = '<div id="subscription-counter-refusal" class="util-annotation color-danger'.($refused ? '' : ' hide').'">'.$refusals.'</div>';
		$tone = $refused ? 'danger' : '';

		$items = [];

		if($counter['absences']) {

			$items[] = \main\DesignUi::getFiguresLineItem($keptValue, $keptLabel);

			// Sous un maximum seul, le chiffre se rapporte à ce qu'il permet. Un minimum se dit sous
			// l'intitulé, en nombre demandé : la règle du contrat collée au chiffre y redisait
			// « absences » et se lisait comme une seconde valeur.
			$absentValue = '<span id="subscription-counter-absent-value">'.$counter['absent'].'</span>';
			$absentRule = '';

			if($eContract['absencesMin'] === NULL) {
				if($counter['allowed'] !== NULL) {
					$absentValue .= ' <small>'.p("sur {value} possible", "sur {value} possibles", $counter['allowed']).'</small>';
				}
			} else {
				$absentRule = '<div class="util-annotation">'.match($eContract['absencesMax']) {
					NULL => p("au moins {value} demandée", "au moins {value} demandées", $eContract['absencesMin']),
					$eContract['absencesMin'] => p("exactement {value} demandée", "exactement {value} demandées", $eContract['absencesMin']),
					default => p("entre {min} et {value} demandée", "entre {min} et {value} demandées", $eContract['absencesMax'], ['min' => $eContract['absencesMin']])
				}.'</div>';
			}

			// Le même libellé sur un contrat où une date décochée devient une absence reportée
			// (`Contract::hasAbsencesAtSignature()`) : le compteur compte des absences, et le sort du
			// panier se choisit sous la grille (`getDatesHosts()`). Le montant y compte déjà toutes les
			// distributions, celles des absences comprises.
			$absentLabel = self::getDatesCounterAgreed('absent', $counter['absent'], [p("absence posée", "absences posées", 1), p("absence posée", "absences posées", 2)]);

			$items[] = \main\DesignUi::getFiguresLineItem($absentValue, $absentLabel, tone: $tone, more: $absentRule.$refusals, attributes: ['id' => 'subscription-counter-refused']);

		} else {
			$items[] = \main\DesignUi::getFiguresLineItem($keptValue, $keptLabel, tone: $tone, more: $refusals, attributes: ['id' => 'subscription-counter-refused']);
		}

		// Le montant ferme la carte de l'adhérent, et revient du serveur à chaque geste avec
		// l'échéancier (`subscription:planned`). Celui qui inscrit le lit dans sa marche « La signature ».
		if($forOther === FALSE) {
			$items[] = \main\DesignUi::getFiguresLineItem('<span id="subscription-counter-amount">'.self::getAmountPlanned($amount).'</span>', s("montant du contrat"));
		}

		// La phrase des absences à poser plus tard : `subscription.js` la montre et la cache au geste,
		// par `data-allowed` et les bornes de la grille.
		if($counter['later']) {
			$later = s("Vous pourrez poser vos absences restantes plus tard.");
			$laterAttributes = [
				'id' => 'subscription-counter-later',
				'data-allowed' => (string)$counter['allowed'],
				'class' => $counter['laterShown'] ? NULL : 'hide'
			];
		} else {
			$later = '';
			$laterAttributes = [];
		}

		return \main\DesignUi::getFiguresLine($items, 'mt-2'.(($months >= self::DATES_STICKED_FROM) ? ' util-block-sticked' : ''), 'card', 'subscription-counter', $later, $laterAttributes);

	}

	/**
	 * Une queue du compteur au singulier et au pluriel, que `subscription.js` montre selon le nombre
	 * (`#subscription-counter-<nom>-one` et `-many`) : le nombre se réécrit sans autre geste.
	 */
	protected static function getDatesCounterAgreed(string $name, int $value, array $labels): string {

		[$one, $many] = $labels;

		$h = '<span id="subscription-counter-'.$name.'-one"'.(($value === 1) ? '' : ' class="hide"').'>'.$one.'</span>';
		$h .= '<span id="subscription-counter-'.$name.'-many"'.(($value === 1) ? ' class="hide"' : '').'>'.$many.'</span>';

		return $h;

	}

	/**
	 * Le contrat qu'on ne souscrit plus, et la raison.
	 *
	 * Quatre raisons, un seul bloc : ce qui change d'un refus à l'autre est la phrase, pas l'écran.
	 * Les contrats qu'un adhérent n'a jamais pu voir n'arrivent pas ici, la page leur gardant son 404.
	 */
	public function getRefused(\structure\Structure $eStructureAmap, Contract $eContract, string $refusal, string $closedAt, string $enrollUntilAt): string {

		$title = match($refusal) {
			SubscriptionLib::REFUSED_OVER => s("Ce contrat est terminé"),
			SubscriptionLib::REFUSED_COLLECTIVE_CLOSED => self::getCollectiveClosedTitle(),
			SubscriptionLib::REFUSED_SUBSCRIPTION_CLOSED => s("Les souscriptions sont closes depuis le {value}", \util\DateUi::numeric($closedAt, \util\DateUi::DATE)),
			SubscriptionLib::REFUSED_LATE_DENIED => s("Ce contrat n'accepte pas de souscription après son début")
		};

		// L'écran ne dit que des faits, et aucun geste qu'il ne porterait pas : rien dans le produit ne
		// mène d'un adhérent à son producteur, `Producer` n'a pas de contact et l'adresse d'une
		// structure est facultative. Une consigne d'écrire sans le moyen de le faire laisserait le
		// lecteur devant un écran qui demande ce qu'il ne propose pas.
		// Le délai de gestion est le droit du producteur d'inscrire après la clôture, et le contrat ne
		// l'accorde pas toujours : sans lui, les deux dates sont la même, et il n'y a plus rien à
		// ajouter au titre.
		$text = match($refusal) {
			SubscriptionLib::REFUSED_OVER => s("La dernière distribution de ce contrat a eu lieu le {value}.", \util\DateUi::numeric($eContract['endAt'], \util\DateUi::DATE)),
			SubscriptionLib::REFUSED_COLLECTIVE_CLOSED => self::getCollectiveClosedText(),
			SubscriptionLib::REFUSED_SUBSCRIPTION_CLOSED => ($enrollUntilAt > $closedAt)
				? s("Le producteur inscrit encore jusqu'au {value}.", \util\DateUi::numeric($enrollUntilAt, \util\DateUi::DATE))
				: '',
			SubscriptionLib::REFUSED_LATE_DENIED => s("Il a commencé le {value}.", \util\DateUi::numeric($eContract['startAt'], \util\DateUi::DATE))
		};

		return self::getRefusedBlock($eStructureAmap, $title, $text);

	}

	/** La tête du contrat qu'on ne souscrit plus, dont le retour mène à « Mes contrats ». */
	public function getRefusedHeader(\structure\Structure $eStructureAmap, Contract $eContract): string {

		return \main\DesignUi::getPageHeader(
			encode($eContract['name']),
			back: self::urlContracts($eStructureAmap),
			backLabel: HomeUi::getSpaceLabel('contract')
		);

	}

	/** Le bloc du refus, que la fiche d'un brouillon reprend quand le collectif fermé ne le laisse plus signer. */
	protected static function getRefusedBlock(\structure\Structure $eStructureAmap, string $title, string $text): string {

		// Le retour aux contrats est une sortie, pas le geste qu'appelle le refus : pas de cta
		return \main\DesignUi::getBlockEmpty($title, $text, '<a href="'.self::urlContracts($eStructureAmap).'" class="btn btn-primary">'.s("Retour à mes contrats").'</a>');

	}

	protected static function getCollectiveClosedTitle(): string {
		return s("Ce contrat ne prend plus de souscription");
	}

	protected static function getCollectiveClosedText(): string {
		return s("L'AMAP est fermée. Le producteur livre les souscriptions déjà signées jusqu'au terme de leur contrat.");
	}

	/* ------------------------------------------------------------------ la fiche du producteur */

	/**
	 * L'en-tête d'une souscription vue par la structure productrice ou par le collectif. Le titre est
	 * l'adhérent ; le retour mène à la fiche du contrat du même côté. Côté ferme, le contexte nomme le
	 * contrat avec l'AMAP ; côté collectif, le contrat et le producteur ouvrent la fiche, comme sur
	 * toute fiche d'un groupe (`getSigned()`) : le retour ne nomme le contrat que si l'on vient de sa
	 * liste (`getBackLabel()`). Ce qu'il a signé se lit sous la bande, et les gestes sont dans la
	 * roue, sauf la signature d'un brouillon, qui est la seule chose qu'il reste à faire sur lui.
	 *
	 * Le nom ne mène à la fiche de l'adhérent que côté producteur : c'est la fiche client de la
	 * structure productrice, que le collectif n'ouvre pas.
	 */
	public function getHeader(\structure\Structure $eStructure, Subscription $eSubscription, array $countsByDeliveryDate, string $side = Contract::PRODUCER, \selling\Customer $eCustomerOrigin = new \selling\Customer(), int $level = 1, SubscriptionRequest $eSubscriptionRequestRefusedCancel = new SubscriptionRequest()): string {

		$eContract = $eSubscription['contract'];

		$create = '';

		if($eSubscription->assertSign(NULL, $eSubscription['eSubscriptionRequestChange']) and $eSubscription->acceptSignPlaces()) {

			$create = \main\DesignUi::getActionButton(s("Signer pour l'adhérent"), 'pen', ['href' => self::urlSign($eSubscription, self::getOriginBySide($side, $eCustomerOrigin), $eCustomerOrigin)]);

		}

		[$title, $context] = match($side) {
			Contract::PRODUCER => [
				'<a href="'.\selling\CustomerUi::url($eSubscription['customerProducer']).'">'.encode($eSubscription['customer']->getName()).'</a>',
				encode($eContract['name']).' · '.encode($eContract['producer']['amap']['name'])
			],
			Contract::AMAP => [
				encode($eSubscription['customer']->getName()),
				''
			]
		};

		return \main\DesignUi::getPageHeader(
			$title,
			context: $context,
			state: $eSubscriptionRequestRefusedCancel->empty() ? self::getStatusBadge($eSubscription) : self::getCancelRefusedBadge(),
			back: self::getBack($eStructure, $eContract, $eCustomerOrigin),
			create: $create,
			settings: self::getGear($eSubscription, $countsByDeliveryDate, match($side) {
				Contract::PRODUCER => Subscription::PRODUCER,
				Contract::AMAP => Subscription::AMAP
			}),
			backLabel: ($side === Contract::AMAP) ? self::getBackLabel($eContract, $eCustomerOrigin) : '',
			level: $level
		);

	}

	/**
	 * La roue de la fiche : les gestes de `getGestures()`, sauf l'absence et la signature, que la
	 * fiche porte en boutons (au-dessus des distributions, dans la tête).
	 */
	protected static function getGear(Subscription $eSubscription, array $countsByDeliveryDate, string $side): string {

		$gestures = self::getGestures($eSubscription, $countsByDeliveryDate['delivered'], $side, FALSE);

		return ($gestures === []) ? '' : \main\DesignUi::getGear(self::getGearItems($gestures));

	}

	/**
	 * Les gestes d'une rangée de la liste des adhérents d'un contrat (`ContractUi::getPeriodGrid()`),
	 * que sa roue et son plateau rendent : tous ceux de `getGestures()`, la liste ne portant ni le
	 * bouton de l'absence ni celui de la signature. Les comptes des livrées et des retenues sont ceux
	 * que `SubscriptionDistributionLib::fillPeriod()` pose sur chaque souscription, en une lecture pour
	 * tout le contrat.
	 */
	public static function getLineGestures(Subscription $eSubscription, string $side): array {
		return self::getGestures($eSubscription, $eSubscription['delivered'], $side, TRUE);
	}

	/**
	 * La roue de la rangée, en btn-sm. Une rangée sans geste garde sa cellule, vide, pour que les roues
	 * des autres rangées restent alignées.
	 */
	public static function getLineGear(array $gestures): string {
		return ($gestures === []) ? '' : \main\DesignUi::getGear(self::getGearItems($gestures), class: 'btn-sm');
	}

	/**
	 * Le plateau du glissé de la même rangée, au téléphone, où la roue est cachée : trois gestes au plus,
	 * pour que leurs aplats tiennent dans la carte. Passent d'abord le changement de produit, la
	 * signature et le geste qui défait la souscription, puis l'absence, puis le changement de
	 * règlement ; les autres restent sur la fiche, à un toucher du nom. Ils gardent l'ordre de la roue :
	 * une signée livrée, qui n'offre plus le changement de produit, rend donc Règlement, Absence et
	 * Résilier, ou Règlement et Résilier là où l'absence n'est pas ouverte.
	 */
	public static function getLineSwipe(array $gestures): string {

		$kept = self::getLineSwipeGestures($gestures);

		$buttons = '';

		foreach($gestures as $gesture => [, $attributes]) {

			if(in_array($gesture, $kept, TRUE) === FALSE) {
				continue;
			}

			[$icon, $label, $tone] = match($gesture) {
				'product' => ['arrow-left-right', s("Produit"), 'secondary'],
				'payment' => ['credit-card', s("Règlement"), 'secondary'],
				'absence' => ['calendar-x', s("Absence"), 'secondary'],
				'sign' => ['pen', s("Signer"), 'success'],
				'cancel' => ['x-circle', s("Résilier"), 'danger'],
				'delete' => ['trash', s("Supprimer"), 'danger']
			};

			$buttons .= \main\DesignUi::getListSwipeAction($icon, $label, $tone, $attributes);

		}

		return \main\DesignUi::getListSwipe($buttons, 'div');

	}

	/**
	 * Les clés des gestes que le plateau garde, par leur priorité.
	 */
	public static function getLineSwipeGestures(array $gestures): array {

		$priorities = ['product', 'sign', 'cancel', 'delete', 'absence', 'payment'];

		return array_slice(array_values(array_intersect($priorities, array_keys($gestures))), 0, 3);

	}

	/**
	 * Les gestes d'une souscription, par clé, dans l'ordre de la roue : son libellé et les attributs de
	 * son lien. Une seule écriture pour la roue de la fiche, celle d'une rangée et son plateau, qui
	 * reprennent donc chacun la route et la garde du même geste. `$line` y ajoute l'absence et la
	 * signature, que la fiche porte hors de sa roue.
	 *
	 * L'ordre ouvre sur le changement de produit, tant que la souscription n'a aucune date livrée, puis
	 * sur le changement de règlement : passée la première livraison, la roue commence donc par le
	 * règlement et finit par la résiliation.
	 *
	 * Chaque geste est gardé par son `assert*` et par rien d'autre : une condition écrite ici perdrait
	 * `acceptWrite()`, et la roue offrirait sur une souscription résiliée un geste que la route refuse.
	 * Le compte des livrées est passé en argument plutôt que relu, l'écran l'ayant déjà payé.
	 *
	 * « Résilier » n'a pas de `data-confirm` parce que son panneau est la confirmation : il demande
	 * la dernière distribution prise et le motif avant d'écrire quoi que ce soit, et son bouton porte
	 * `btn-danger`. La suppression, elle, écrit au clic, donc elle le garde.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	protected static function getGestures(Subscription $eSubscription, int $delivered, string $side, bool $line): array {

		$gestures = [];

		if($eSubscription->assertUpdateProduct($delivered, $side)) {
			$gestures['product'] = [s("Changer de produit"), 'href="'.self::urlUpdateProduct($eSubscription, $side).'"'];
		}

		if($eSubscription->assertUpdatePayment($side)) {
			$gestures['payment'] = [s("Changer de règlement"), 'href="'.self::urlUpdatePayment($eSubscription, $side).'"'];
		}

		if($eSubscription->assertUpdateSecond()) {
			$gestures['second'] = [$eSubscription['customerSecond']->empty() ? s("Ajouter un second adhérent") : s("Changer de second adhérent"), 'href="'.self::urlUpdateSecond($eSubscription).'"'];
		}

		if($line) {

			if($eSubscription->assertAbsent()) {
				$gestures['absence'] = [self::getAbsentLabel(TRUE), 'href="'.SubscriptionDistributionUi::urlAbsentNew($eSubscription, $side).'"'];
			}

			// Les mêmes questions que le bouton de la tête de la fiche (`getHeader()`), le compte des
			// retenues compris : la page compte toutes les dates de la souscription, et la signature
			// celles qu'elle engage à partir du jour (`SubscriptionLib::getSignedFrom()`).
			if($eSubscription->assertSign() and $eSubscription->acceptSignPlaces()) {
				$origin = self::getOriginBySide(match($side) {
					Subscription::PRODUCER => Contract::PRODUCER,
					Subscription::AMAP => Contract::AMAP
				}, new \selling\Customer());
				$gestures['sign'] = [s("Signer pour l'adhérent"), 'href="'.self::urlSign($eSubscription, $origin).'"'];
			}

		}

		if($eSubscription->assertEngagement()) {
			$gestures['engagement'] = [\Asset::icon('file-pdf').' '.s("Engagement en PDF"), 'href="'.PdfUi::urlEngagement($eSubscription).'" data-ajax-download data-waiter'];
		}

		if($eSubscription->assertCancel($side)) {
			$gestures['cancel'] = [s("Résilier cette souscription"), 'href="'.self::urlCancel($eSubscription, $side).'"'];
		}

		if($eSubscription->assertDelete()) {
			$gestures['delete'] = [s("Supprimer cette souscription"), 'data-ajax="/amap/subscription:doDelete" post-id="'.$eSubscription['id'].'" data-confirm="'.s("Supprimer cette souscription en brouillon ?").'"'];
		}

		return $gestures;

	}

	/**
	 * Le menu de la roue : les gestes qu'on ne fait pas tous les jours, l'engagement en PDF sous un
	 * séparateur, puis ceux qui défont la souscription sous « Zone de danger », le séparateur que la
	 * roue d'un contrat pose déjà.
	 */
	protected static function getGearItems(array $gestures): string {

		$items = '';
		$danger = FALSE;

		foreach($gestures as $gesture => [$label, $attributes]) {

			if($gesture === 'engagement' and $items !== '') {
				$items .= '<div class="dropdown-divider"></div>';
			}

			if(in_array($gesture, ['cancel', 'delete'], TRUE) and $danger === FALSE) {
				$items .= '<div class="dropdown-subtitle">'.\Asset::icon('exclamation-circle').'  '.s("Zone de danger").'  '.\Asset::icon('exclamation-circle').'</div>';
				$danger = TRUE;
			}

			$items .= '<a class="dropdown-item" '.$attributes.'>'.$label.'</a>';

		}

		return $items;

	}

	/**
	 * La fiche : ce que la souscription porte, et l'état de chacune de ses dates.
	 *
	 * Un brouillon porte ses dates comme une signée, mais n'engage rien : aucune de ses dates n'est
	 * livrée, quelle que soit sa place dans le calendrier. Il porte donc d'autres chiffres, et la
	 * phrase qui dit ce qu'il n'est pas encore.
	 *
	 * `$side` est le côté de la fiche, `NULL` sur celle de l'adhérent : les panneaux de l'absence
	 * l'emportent dans leur adresse pour y ramener (`SubscriptionDistributionUi::urlAbsent()`).
	 *
	 * `$eSubscriptionInvitation` est l'invitation au partage que la fiche de l'adhérent prépare, vide
	 * de l'autre côté : son geste se pose à côté de la fiche signée (`getMemberRecord()`).
	 */
	public function get(Subscription $eSubscription, \Collection $cSubscriptionDistribution, array $counts, array $countsByDeliveryDate, ?int $absencesAllowed, \Collection $cSubscriptionPayment, bool $forProducer, ?string $side = NULL, SubscriptionInvitation $eSubscriptionInvitation = new SubscriptionInvitation()): string {

		$form = new \util\FormUi();

		$h = '<div id="subscription-body">';

		$eSubscriptionRequestChange = $eSubscription['eSubscriptionRequestChange'];

		// Le brouillon qui ne retient plus rien ne s'annonce pas comme les autres : la phrase courante
		// propose de le signer, or `acceptSign()` le refuse et l'en-tête n'en montre plus le bouton.
		// Celui d'un changement de formule accepté dit ce qu'il remplace, et ne compte pas parmi les
		// souscriptions du contrat, ni avant ni après sa signature : il y prend la place de l'ancienne.
		// Celui qui prend plus de places qu'il n'en reste dit pourquoi l'en-tête n'a pas de bouton, et
		// qui peut y remédier (`getSignPlacesText()`), comme celui dont toutes les dates retenues sont
		// passées (`getSignPassedText()`). Le contrat qui ne prend plus de souscription l'emporte sur les
		// dates : il n'y aurait rien à signer, même à venir (`getSignClosedText()`).
		if($eSubscription['status'] === Subscription::DRAFT) {
			$h .= '<div class="util-block-info">';
				if($eSubscriptionRequestChange->notEmpty()) {
					$h .= self::getChangeDraft($eSubscriptionRequestChange, $forProducer);
					if($eSubscription->acceptSignPlaces() === FALSE) {
						$h .= self::getSignPlacesText($eSubscription);
					}
				} else if($eSubscription['signClosed'] !== NULL) {
					$h .= self::getSignClosedText($eSubscription, $forProducer);
				} else if($counts[SubscriptionDistribution::KEPT] === 0) {
					$h .= $forProducer
						? s("Cette souscription n'est pas signée et ne compte plus aucune distribution, personne ne peut donc plus la signer.")
						: s("Votre souscription n'est pas signée et ne retient plus aucune distribution. Il n'y a plus rien à engager, vous ne pouvez plus la signer.");
				} else if($eSubscription['keptSigned'] === 0) {
					$h .= self::getSignPassedText($eSubscription, $forProducer);
				} else if($eSubscription->acceptSignPlaces() === FALSE) {
					$h .= self::getSignPlacesText($eSubscription);
				} else {
					$h .= $forProducer
						? s("Cette souscription n'est pas encore signée. Tant qu'elle ne l'est pas, elle ne crée aucune vente et ne prend aucune place sur le contrat.")
						: s("Votre souscription n'est pas signée. Tant qu'elle ne l'est pas, le producteur ne vous prépare aucun panier et elle ne compte pas dans les souscriptions du contrat.");
				}
			$h .= '</div>';
		}

		if($eSubscription['status'] === Subscription::CANCELED) {
			$h .= '<div class="util-block-info">';
				// Seul le bureau se nomme : résilier est d'ordinaire le geste du producteur, et ne nommer que
				// l'exception la fait voir à qui lit la fiche, producteur compris.
				// `NULL` : une résiliation d'avant la colonne, faite par le producteur.
				$h .= match($eSubscription['canceledBy']) {
					Subscription::AMAP => s("Résiliée le {date} par {amap}.", ['date' => \util\DateUi::numeric($eSubscription['canceledAt'], \util\DateUi::DATE), 'amap' => encode($eSubscription['contract']['producer']['amap']['name'])]),
					Subscription::PRODUCER, NULL => s("Résiliée le {value}.", \util\DateUi::numeric($eSubscription['canceledAt'], \util\DateUi::DATE))
				};
				if($eSubscription['canceledReason'] !== NULL) {
					$h .= ' '.encode($eSubscription['canceledReason']).'.';
				}
				// Pas de « Lecture seule. » à la suite : le bloc dit ce qu'est devenue la souscription,
				// et cette phrase-là décrivait l'écran qui l'affiche. Ce que l'écran ne permet plus, il
				// le montre en ne l'offrant pas, les gestes de l'en-tête étant gardés par `assert*`.
				// Une souscription résiliée avant son début, quand une nouvelle formule la remplace dès sa
				// première date (`SubscriptionRequestLib::sign()`), n'a gardé aucune distribution.
				if($cSubscriptionDistribution->empty()) {
					$h .= ' '.s("Aucune distribution n'est prise.");
				} else {
					$h .= ' '.s("Les distributions sont prises jusqu'au {value}, celles qui suivaient sont sorties.", \util\DateUi::numeric($eSubscription['endAt'], \util\DateUi::DATE));
				}
			$h .= '</div>';
		}

		if($forProducer) {

			$h .= $this->getSigned($eSubscription, $absencesAllowed, $side);

			// Les échéances du brouillon d'un accord ne sont pas celles que la signature posera : elle
			// reporte sur la nouvelle souscription ce que l'ancienne devait encore
			// (`SubscriptionPaymentLib::recalculateBySubscriptions()`).
			if(
				$eSubscriptionRequestChange->empty() and
				$eSubscription['listed'] and
				$cSubscriptionPayment->notEmpty()
			) {
				$h .= \main\DesignUi::getTitle('h3', s("Échéances"), class: 'mt-2');
				$h .= $this->getPaymentDues($cSubscriptionPayment, Contract::isScheduleMode($eSubscription['paymentModeEffective']));
			}

			// Ce que l'adhérent lit sous son règlement, sans la recharge, qui est la sienne.
			if($eSubscription['eCustomerWallet']->notEmpty()) {
				$h .= \main\DesignUi::getTitle(
					'h3',
					s("Cagnotte"),
					$eSubscription['contract']['producer']->assertCredit() ? '<a href="'.WalletUi::urlCredit($eSubscription['contract']['producer'], $eSubscription['eCustomerWallet']).'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Créditer").'</a>' : '',
					'mt-2'
				);
				$h .= new WalletUi()->getFigures($eSubscription['eCustomerWallet'], $eSubscription['contract']['profile'] === Contract::ORDER_BY_DATE, FALSE);
			}

			// Sous l'échéancier, « Créditer » noterait une échéance avec un argent que personne n'a noté :
			// le producteur note l'échéance réglée, qui crédite la cagnotte.
			if($eSubscription['eCustomerSchedule']->notEmpty()) {
				$h .= WalletUi::getBalanceList($eSubscription['eCustomerSchedule'], FALSE);
			}

		} else {

			$h .= $this->getMemberRecord($eSubscription, $eSubscriptionInvitation);
			$h .= $this->getShareLeft($eSubscription);
			$h .= $this->getShare($eSubscription);
			$h .= $this->getFigures($eSubscription, $countsByDeliveryDate, $absencesAllowed);

			$h .= $eSubscription['eCustomerPartner']->is($eSubscription['customer'])
				? $this->getPaymentBySecond($eSubscription)
				: $this->getPayment($eSubscription, $cSubscriptionPayment);

			$h .= $this->getAbsences($eSubscription, $absencesAllowed);

		}

		if($eSubscription['contract']['profile'] === Contract::ORDER_BY_DATE) {

			if($eSubscription['cDistributionGrid']->notEmpty()) {

				$h .= \main\DesignUi::getTitle('h3', $forProducer ? s("Commande") : s("Ma commande"), class: 'mt-2', attributes: ['id' => self::ANCHOR_ORDER]);

				$h .= $this->getOrder($form, $eSubscription, $countsByDeliveryDate['upcoming'], $side);

			}

		} else {

			$h .= $this->getDistributions($form, $eSubscription, $cSubscriptionDistribution, $counts, $forProducer, $side);

		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le départ du second adhérent, annoncé au titulaire sur sa fiche jusqu'à ce qu'il ferme
	 * l'annonce : aucun e-mail ne le lui dit (arbitrage sur G10-11).
	 */
	protected function getShareLeft(Subscription $eSubscription): string {

		if($eSubscription->assertDismissShareLeft() === FALSE) {
			return '';
		}

		$values = [
			'name' => encode($eSubscription['secondLeftName']),
			'date' => \util\DateUi::numeric($eSubscription['secondLeftAt'], \util\DateUi::DATE)
		];

		$h = '<div class="util-block-info mb-2">';
			$h .= \Asset::icon('person-dash', ['class' => 'util-block-icon']);
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-title">'.s("{name} a quitté le partage le {date}.", $values).'</div>';
				$h .= '<div class="util-block-info-help">'.s("Vous retirez seul les produits, à chaque distribution.").'</div>';
			$h .= '</div>';
			$h .= '<div class="util-block-info-actions">';
				$h .= '<a data-ajax="/amap/subscription:doDismissShareLeft" post-id="'.$eSubscription['id'].'" class="btn btn-outline-primary">'.s("Fermer").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le partage, dit à chacun des deux adhérents avec le nom de l'autre et la règle du retrait, qu'ils
	 * ont lue l'un en invitant, l'autre en acceptant.
	 */
	protected function getShare(Subscription $eSubscription): string {

		$eCustomerPartner = $eSubscription['eCustomerPartner'];

		if($eCustomerPartner->empty()) {
			return '';
		}

		$h = '<div class="util-block-info">';
			$h .= s("Vous partagez cette souscription avec {value}.", '<b>'.encode($eCustomerPartner->getName()).'</b>').' ';
			$h .= match($eSubscription['secondPickup']) {
				Subscription::ALTERNATE => s("Chacun retire les produits une distribution sur deux."),
				Subscription::EITHER => s("L'un ou l'autre retire les produits, à chaque distribution.")
			};
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le règlement chez le second adhérent, qui ne règle rien : seul le titulaire règle
	 * (`SubscriptionInvitationLib::getPropertiesCreate()`). Le second lit qui règle et comment, une
	 * phrase entière par mode et par rythme comme chez le titulaire (`getPaymentModeForCustomer()`),
	 * et non les échéances ni les moyens de paiement, qui sont ceux du titulaire. Le solde de la
	 * cagnotte reste, à la troisième personne et sans la recharge : elle règle aussi sa part.
	 */
	protected function getPaymentBySecond(Subscription $eSubscription): string {

		$holder = '<b>'.encode($eSubscription['customer']->getName()).'</b>';

		$h = \main\DesignUi::getTitle('h3', s("Le règlement"), class: 'mt-2');

		$h .= '<p class="mb-2">'.match($eSubscription['paymentModeEffective']) {
			Contract::SALE => s("{value} règle chaque distribution au producteur.", $holder),
			Contract::WALLET => s("{value} règle chaque distribution livrée sur sa cagnotte.", $holder),
			Contract::INVOICE => match($eSubscription['invoicingEffective']) {
				Contract::MONTHLY => s("{value} reçoit chaque mois la facture des distributions livrées.", $holder),
				Contract::BY_DELIVERY => s("{value} reçoit une facture pour chaque distribution livrée.", $holder)
			},
			Contract::SCHEDULE => s("{value} règle le contrat en échéances.", $holder)
		}.'</p>';

		if($eSubscription['eCustomerWallet']->notEmpty()) {
			$h .= new WalletUi()->getFigures($eSubscription['eCustomerWallet'], $eSubscription['contract']['profile'] === Contract::ORDER_BY_DATE, FALSE);
		}

		if($eSubscription['eCustomerSchedule']->notEmpty()) {
			$h .= WalletUi::getBalanceList($eSubscription['eCustomerSchedule'], FALSE);
		}

		return $h;

	}

	/**
	 * Les distributions d'un panier de saison, que la commande par date remplace par sa grille.
	 */
	protected function getDistributions(\util\FormUi $form, Subscription $eSubscription, \Collection $cSubscriptionDistribution, array $counts, bool $forProducer, ?string $side): string {

		if($forProducer === FALSE) {

			$h = \main\DesignUi::getTitle('h3', s("Mes distributions"), class: 'mt-2');

			$h .= $this->getMemberDistributions($eSubscription, $eSubscription['cSubscriptionDistributionMember']);

			if($eSubscription['status'] === Subscription::DRAFT and $cSubscriptionDistribution->notEmpty()) {
				$h .= $this->getCommittedCounter($counts);
			}

			return $h;

		}

		$h = \main\DesignUi::getTitle('h3', s("Distributions"), $eSubscription->assertAbsent() ? '<a href="'.SubscriptionDistributionUi::urlAbsentNew($eSubscription, $side).'" class="btn btn-outline-primary">'.\Asset::icon('calendar-x').' '.self::getAbsentLabel($forProducer).'</a>' : '', 'mt-2');

		$h .= $this->getCommittedGrid($form, $eSubscription, $cSubscriptionDistribution, $side);

		return $h;

	}

	/**
	 * Les distributions de l'adhérent, une ligne par date, sa pastille de calendrier et son jour en toutes lettres :
	 * ce qu'il y retire et le geste qu'elle ouvre.
	 * Le geste est un bouton de la ligne, et non un jeton qui se lit au survol, parce que l'adhérent
	 * vient le plus souvent d'un téléphone, où rien ne se survole.
	 */
	protected function getMemberDistributions(Subscription $eSubscription, \Collection $cSubscriptionDistribution): string {

		if($cSubscriptionDistribution->empty()) {

			return \main\DesignUi::getBlockEmpty(s("Aucune distribution sur cette période"), s("Le calendrier du contrat n'en propose aucune entre le début et la fin de cet engagement."));

		}

		$h = '<div class="util-table util-table-middle amap-subscription-distributions">';

			$h .= '<div class="util-table-head hide-xs-down">';
				$h .= '<div></div>';
				$h .= '<div>'.s("Date").'</div>';
				$h .= '<div>'.s("Panier").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

				$eDistribution = $eSubscriptionDistribution['distribution'];
				$withdrawn = $eSubscriptionDistribution['shownWithdrawn'];
				// Le barré et le jour quitté ne se montrent que pour un geste du bureau que la
				// signature n'a pas suivi (`SubscriptionDistributionLib::fillWithdrawn()`).
				$moved = $eSubscriptionDistribution['moved'];

				$h .= '<div class="util-table-row">';
					$h .= '<div class="amap-subscription-distribution-calendar">'.\util\DateUi::calendar($eDistribution['shopDate']['deliveryDate']).'</div>';
					$h .= '<div class="amap-subscription-distribution-date">';
						if(self::isPostponedByHolder($eSubscriptionDistribution)) {
							$h .= '<span class="util-strikethrough">'.DistributionUi::getDistributionTitle($eDistribution).'</span> '.lcfirst(DistributionUi::getDistributionTitle($eSubscriptionDistribution['postponedTo']));
						} else {
							$h .= $eSubscriptionDistribution['lost'] ? '<span class="util-strikethrough">'.DistributionUi::getDistributionTitle($eDistribution).'</span>' : DistributionUi::getDistributionTitle($eDistribution);
						}
						if($moved) {
							$h .= '<div class="util-annotation">'.s("au lieu du {value}", self::getMemberDateMoved($eDistribution)).'</div>';
						}
					$h .= '</div>';
					if($withdrawn or $eSubscriptionDistribution['replaced']) {
						$h .= '<div class="amap-subscription-withdrawn">'.self::getMemberBasket($eSubscription, $eSubscriptionDistribution).'</div>';
					} else {
						$h .= '<div'.(($eSubscriptionDistribution['holderStatus'] === DistributionHolder::ACTIVE and $eSubscriptionDistribution['status'] === SubscriptionDistribution::KEPT) ? '' : ' class="color-muted"').'>';
							$h .= self::getMemberBasket($eSubscription, $eSubscriptionDistribution);
							if($moved) {
								$h .= ' <span class="badge badge-info badge-dot">'.s("Déplacée").'</span>';
							}
						$h .= '</div>';
						$h .= '<div class="text-end">'.self::getMemberGesture($eSubscriptionDistribution).'</div>';
					}
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le panier retenu que le report d'une livraison, du producteur ou du bureau, sert à une autre
	 * distribution active (`DistributionHolderLib::postponeDelivery()`) : la ligne barre son jour et
	 * le fait suivre du jour d'accueil (planche « Reporter une livraison », cadre 4).
	 */
	protected static function isPostponedByHolder(SubscriptionDistribution $eSubscriptionDistribution): bool {

		return (
			$eSubscriptionDistribution['shownWithdrawn'] === FALSE and
			$eSubscriptionDistribution['status'] === SubscriptionDistribution::KEPT and
			$eSubscriptionDistribution['postponedTo']->notEmpty() and
			$eSubscriptionDistribution['distribution']['status'] !== Distribution::CANCELED and
			$eSubscriptionDistribution->isPostponedToProposed() === FALSE
		);

	}

	/**
	 * Une date de la liste en chiffres, l'année portée hors de l'année en cours (`withYear`), pour que les dates
	 * s'alignent en colonne sur un téléphone. `$dayClass` pose une classe sur le jour de la semaine et
	 * l'espace qui le suit, que la liste des adhérents retire sous 1200 px.
	 */
	public static function getMemberDate(Distribution $eDistribution, string $dayClass = ''): string {

		$day = lcfirst(\util\DateUi::getDayNameShort((int)date('N', strtotime($eDistribution['shopDate']['deliveryDate'])))).' ';

		return ($dayClass === '' ? $day : '<span class="'.$dayClass.'">'.$day.'</span>').self::getMemberDay($eDistribution);

	}

	/** Le jour qu'une distribution déplacée a quitté, écrit comme le sien dans la liste. */
	protected static function getMemberDateMoved(Distribution $eDistribution): string {

		return lcfirst(\util\DateUi::getDayNameShort((int)date('N', strtotime($eDistribution['movedFrom'])))).' '.\util\DateUi::numeric($eDistribution['movedFrom'], $eDistribution['withYear'] ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH);

	}

	/**
	 * Une date sortie du contrat (`SubscriptionDistribution::isWithdrawn()`) : celui qui l'a retirée en
	 * badge, et dessous ce qu'elle retire du montant (`SubscriptionDistributionLib::fillWithdrawn()`).
	 * Une ligne qui ne coûtait rien, absence déjà posée ou brouillon, ne porte que le badge.
	 */
	protected static function getMemberWithdrawn(Subscription $eSubscription, SubscriptionDistribution $eSubscriptionDistribution, string $label): string {

		$h = '<span class="badge badge-canceled badge-dot">'.$label.'</span>';

		if($eSubscriptionDistribution['amountWithdrawn'] > 0) {

			$amount = \util\TextUi::money($eSubscriptionDistribution['amountWithdrawn']);

			// Le badge dit ce qui est arrivé à la date, et la ligne ce que l'adhérent paie en moins, comme
			// sous un panier reporté puis déduit. Seule une saison de paniers a une formule précédente :
			// une commande par date n'a pas de formule à changer.
			$h .= '<div class="util-annotation">'.($eSubscriptionDistribution['replaced'] ? s("panier de la formule précédente, {value} de moins", $amount) : s("{value} de moins", $amount)).'</div>';

		}

		return $h;

	}

	protected static function getMemberBasket(Subscription $eSubscription, SubscriptionDistribution $eSubscriptionDistribution): string {

		// Une date que le bureau annule sans report sort du contrat, comme la livraison que le
		// producteur annule : l'absence qui y était posée est rendue, le panier qui y était retenu est
		// déduit. Le panier reporté puis déduit avant la signature se lit comme elle
		// (`SubscriptionDistributionLib::fillWithdrawn()`).
		if($eSubscriptionDistribution['shownWithdrawn']) {
			return self::getMemberWithdrawn($eSubscription, $eSubscriptionDistribution, SubscriptionDistributionUi::getWithdrawnBy($eSubscriptionDistribution));
		}

		// Un report sur une distribution annulée est celui du bureau (G9-19 T2), sur une distribution
		// active celui du producteur (G9-21). La date que le bureau propose au producteur ne se nomme
		// pas tant qu'il ne l'a pas acceptée : elle peut encore changer (G9-21 T2). Le panier déduit
		// garde la date qui devait l'accueillir, retirée à son tour.
		if($eSubscriptionDistribution['status'] === SubscriptionDistribution::DEDUCTED) {

			$day = self::getMemberDay($eSubscriptionDistribution['postponedTo']);
			$advanced = $eSubscriptionDistribution['advanced'];

			if($eSubscriptionDistribution['distribution']['status'] === Distribution::CANCELED) {
				$h = $advanced ? s("Distribution annulée, avancée au {value} puis déduite", $day) : s("Distribution annulée, reportée au {value} puis déduite", $day);
			} else if($eSubscriptionDistribution['holderStatus'] === DistributionHolder::POSTPONED) {
				$h = $advanced ? s("Panier avancé par le producteur au {value} puis déduit", $day) : s("Panier reporté par le producteur au {value} puis déduit", $day);
			} else {
				$h = $advanced ? s("Absence posée, panier avancé au {value} puis déduit", $day) : s("Absence posée, panier reporté au {value} puis déduit", $day);
			}

			// Le report gardait ce panier au montant : sa déduction se chiffre sur sa ligne, comme
			// celle d'une date annulée, pour que les lignes rendent compte de tout le montant barré.
			if($eSubscriptionDistribution['amountWithdrawn'] > 0) {
				$amount = \util\TextUi::money($eSubscriptionDistribution['amountWithdrawn']);

				$h .= '<div class="util-annotation">'.($eSubscriptionDistribution['replaced'] ? s("panier de la formule précédente, {value} de moins", $amount) : s("{value} de moins", $amount)).'</div>';
			}

			return $h;

		}

		if(
			$eSubscriptionDistribution['status'] === SubscriptionDistribution::KEPT and
			$eSubscriptionDistribution['postponedTo']->notEmpty()
		) {

			if($eSubscriptionDistribution->isPostponedToProposed()) {
				return s("Distribution annulée, report proposé");
			}

			$day = self::getMemberDay($eSubscriptionDistribution['postponedTo']);

			if($eSubscriptionDistribution['distribution']['status'] === Distribution::CANCELED) {
				return $eSubscriptionDistribution['advanced'] ? s("Distribution annulée, avancée au {value}", $day) : s("Distribution annulée, reportée au {value}", $day);
			} else {
				// Le jour d'accueil suit le jour barré, dans la colonne de la date (`isPostponedByHolder()`).
				return encode($eSubscription['product']['name']).'&nbsp;×&nbsp;'.\util\TextUi::number($eSubscription['number'], NULL).' <span class="badge badge-info badge-dot">'.($eSubscriptionDistribution['advanced'] ? s("Avancé") : s("Reporté")).'</span>';
			}

		}

		if($eSubscriptionDistribution['status'] === SubscriptionDistribution::ABSENT) {

			if($eSubscriptionDistribution['postponedTo']->empty()) {
				return s("Absence posée");
			}

			if($eSubscriptionDistribution->isPostponedToProposed()) {
				return s("Absence posée, report proposé");
			}

			$day = self::getMemberDay($eSubscriptionDistribution['postponedTo']);

			return $eSubscriptionDistribution['advanced'] ? s("Absence posée, panier avancé au {value}", $day) : s("Absence posée, panier reporté au {value}", $day);

		}

		$h = encode($eSubscription['product']['name']).'&nbsp;×&nbsp;'.\util\TextUi::number($eSubscriptionDistribution['quantity'], NULL);

		if($eSubscriptionDistribution['quantityHosted'] === 0) {
			return $h;
		}

		$eSubscriptionDistributionHosted = $eSubscriptionDistribution['eSubscriptionDistributionHosted'];
		$arguments = ['value' => \util\TextUi::number($eSubscriptionDistribution['quantityHosted'], NULL), 'date' => self::getMemberDay($eSubscriptionDistributionHosted['distribution'])];

		// Une date qui ne sert que le panier reporté le dit sans « dont », qui annoncerait une part.
		if($eSubscriptionDistribution['quantityHosted'] === $eSubscriptionDistribution['quantity']) {
			$h .= ', '.($eSubscriptionDistributionHosted['advanced']
				? p("avancé du {date}", "avancés du {date}", $eSubscriptionDistribution['quantityHosted'], $arguments)
				: p("reporté du {date}", "reportés du {date}", $eSubscriptionDistribution['quantityHosted'], $arguments)
			);
		} else {
			$h .= ', '.($eSubscriptionDistributionHosted['advanced']
				? p("dont {value} avancé du {date}", "dont {value} avancés du {date}", $eSubscriptionDistribution['quantityHosted'], $arguments)
				: p("dont {value} reporté du {date}", "dont {value} reportés du {date}", $eSubscriptionDistribution['quantityHosted'], $arguments)
			);
		}

		return $h;

	}

	protected static function getMemberDay(Distribution $eDistribution): string {
		return \util\DateUi::numeric($eDistribution['shopDate']['deliveryDate'], $eDistribution['withYear'] ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH);
	}

	/**
	 * Au téléphone comme au bureau, le geste reste un bouton au bout de la ligne, à rebours de la ligne
	 * d'objet sans bouton (décidé le 2026-11-09) : il ouvre déjà le panneau de l'absence, et une fiche
	 * intermédiaire ne ferait que retarder ce panneau.
	 *
	 * Une date passée se dit « Passée », le mot des « Distributions passées » de la carte (décidé le
	 * 2026-12-08) : `delivered` ne dit pas que le panier est retiré, seulement que la date est
	 * passée (`SubscriptionDistributionLib::fillGestures()`). Le producteur et le bureau lisent la
	 * même date à la coche de son jeton (`getCommittedGrid()`).
	 */
	protected static function getMemberGesture(SubscriptionDistribution $eSubscriptionDistribution): string {

		$button = fn(string $url, string $label) => '<a href="'.$url.'" class="btn btn-sm btn-outline-primary">'.$label.'</a>';

		return match($eSubscriptionDistribution['gesture']) {
			'absent', 'hosted' => $button(SubscriptionDistributionUi::urlAbsent($eSubscriptionDistribution), self::getAbsentLabel(FALSE)),
			'keep' => $button(SubscriptionDistributionUi::urlKeep($eSubscriptionDistribution), s("Annuler l'absence")),
			NULL => $eSubscriptionDistribution['delivered'] ? '<span class="color-muted">'.s("Passée").'</span>' : ''
		};

	}

	/**
	 * Le brouillon d'un changement de formule accepté : ce qu'il remplace, et d'où il partira s'il est
	 * signé ce jour (`SubscriptionRequestLib::prepareSignature()`). Plus de date ouverte ou une formule
	 * que le contrat ne propose plus, il ne se signe plus (`SubscriptionRequest::acceptSign()`), et la
	 * phrase le dit au lieu d'inviter à signer.
	 */
	protected static function getChangeDraft(SubscriptionRequest $eSubscriptionRequest, bool $forProducer): string {

		$eDistributionFirst = $eSubscriptionRequest['eDistributionFirst'];

		$values = [
			'product' => encode($eSubscriptionRequest['subscription']['product']['name'])
		];

		if($eDistributionFirst->empty()) {
			return $forProducer
				? s("Cette souscription devait remplacer le produit {product} de l'adhérent. La dernière distribution de celui-ci est passée, personne ne peut plus la signer.", $values)
				: s("Cette souscription devait remplacer votre produit {product}. Sa dernière distribution est passée, vous ne pouvez plus la signer.", $values);
		}

		if($eSubscriptionRequest['change'] === []) {
			return $forProducer
				? s("Cette souscription devait remplacer le produit {product} de l'adhérent. Le contrat ne propose plus le nouveau produit, personne ne peut plus la signer.", $values)
				: s("Cette souscription devait remplacer votre produit {product}. Le contrat ne propose plus le nouveau produit, vous ne pouvez plus la signer.", $values);
		}

		$values['date'] = SubscriptionRequestUi::getDistributionDate($eDistributionFirst);

		return $forProducer
			? s("Cette souscription remplace le produit {product} de l'adhérent à partir du {date}, après le changement accepté. Elle commence une fois signée.", $values)
			: s("Cette souscription remplace votre produit {product} à partir du {date}, après le changement accepté. Elle commence une fois signée.", $values);

	}

	/**
	 * Ce que le producteur lit de la souscription, en tête de sa fiche : ce que l'adhérent a signé.
	 * Le montant, ses absences et son règlement suivent la formule, parce que c'est d'elle qu'ils
	 * découlent. Le second adhérent n'a pas de ligne quand il n'y en a pas : la roue le désigne. Les
	 * absences n'en ont pas quand il n'y en a aucune et que le contrat n'en borne pas le nombre.
	 *
	 * Le montant d'un brouillon est celui qu'il vaudrait signé tel quel, et celui d'une résiliée
	 * celui qui reste dû, ses distributions à venir étant sorties : le libellé le dit.
	 */
	protected function getSigned(Subscription $eSubscription, ?int $absencesAllowed, ?string $side): string {

		$amount = self::getSignedAmount($eSubscription);

		if($eSubscription['contract']['profile'] === Contract::ORDER_BY_DATE) {
			$amount = '<span id="'.self::getSignedAmountId().'">'.$amount.'</span>';
		}

		$absent = $eSubscription['absentInContract'];

		$payment = self::getPaymentModeLabel($eSubscription['paymentModeEffective'], $eSubscription['invoicingEffective']);

		if($eSubscription['paymentMode'] === NULL) {
			$payment = s("comme le contrat, {value}", $payment);
		}

		$payment = mb_ucfirst($payment);

		$h = '<div class="util-block stick-xs">';
			$h .= '<dl class="util-presentation util-presentation-2">';

				if($side === Contract::AMAP) {
					$h .= '<dt>'.s("Contrat").'</dt>';
					$h .= '<dd>'.encode($eSubscription['contract']['name']).'</dd>';
					$h .= '<dt>'.s("Producteur").'</dt>';
					$h .= '<dd><a href="'.ProducerUi::urlSheet($eSubscription['contract']['producer']).'">'.encode($eSubscription['contract']['producer']['producer']['name']).'</a></dd>';
				}

				if($eSubscription['contract']['profile'] === Contract::ORDER_BY_DATE) {

					if($eSubscription['cSubscriptionDistributionProductSeason']->notEmpty()) {
						$h .= '<dt>'.s("Commande").'</dt>';
						$h .= '<dd><b>'.self::getOrderedProducts($eSubscription['cSubscriptionDistributionProductSeason']).'</b></dd>';
					}

				} else {

					// Une formule sans image n'a pas de vignette : le disque gris de `getVignette()` n'en dit rien.
					$h .= '<dt>'.s("Produit").'</dt>';
					$h .= '<dd>'.($eSubscription['product']['vignette'] === NULL ? '' : \product\ProductUi::getVignette($eSubscription['product'], '1.5rem', public: TRUE).' ').'<b>'.self::getFormula($eSubscription).'</b></dd>';

					$h .= '<dt>'.s("Prix").'</dt>';
					$h .= '<dd>'.s("{value} par distribution, figé à la signature", \util\TextUi::money($eSubscription['amountDistributionShown'])).'</dd>';

				}

				$h .= '<dt>'.s("Point de retrait").'</dt>';
				$h .= '<dd class="text-break">'.encode($eSubscription['shopPoint']['name']).'</dd>';

				if($eSubscription['customerSecond']->notEmpty()) {
					$h .= '<dt>'.s("Second adhérent").'</dt>';
					$h .= '<dd>'.($eSubscription['secondHousehold']
						? s("{value}, du même ménage", encode($eSubscription['customerSecond']->getName()))
						: encode($eSubscription['customerSecond']->getName())).'</dd>';
				}

				// Un brouillon qui ne retient plus aucune date à venir ne se signe plus : la tête de la fiche
				// dit pourquoi (`getSignPassedText()`), et aucun montant n'annonce une signature impossible.
				if($eSubscription['status'] !== Subscription::DRAFT or $eSubscription['keptSigned'] > 0) {
					$h .= '<dt>'.match($eSubscription['status']) {
						Subscription::DRAFT => s("Montant si elle est signée"),
						Subscription::SIGNED => s("Montant du contrat"),
						Subscription::CANCELED => s("Montant dû")
					}.'</dt>';
					$h .= '<dd>'.$amount.'</dd>';
				}

				if($absent > 0 or $absencesAllowed !== NULL) {
					$h .= '<dt>'.s("Absences").'</dt>';
					$h .= '<dd>'.match($absencesAllowed) {
						NULL => $absent,
						0 => mb_ucfirst(s("aucune absence possible")),
						default => self::getAbsencesOutOf($absent, $absencesAllowed)
					}.'</dd>';
				}

				$h .= '<dt>'.s("Règlement").'</dt>';
				$h .= '<dd>'.$payment.'</dd>';

			$h .= '</dl>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le mode en minuscules, et son rythme quand il est sur facture : les mots du réglage du contrat,
	 * que la fiche du producteur et le choix d'une dérogation reprennent en cours de phrase.
	 */
	public static function getPaymentModeLabel(string $paymentMode, ?string $invoicing): string {

		$label = ContractUi::p('paymentMode')->values[$paymentMode];

		if($paymentMode === Contract::INVOICE) {
			$label .= ', '.ContractUi::p('invoicing')->values[$invoicing];
		}

		return $label;

	}

	/**
	 * Le règlement chez l'adhérent : comment il règle, en une phrase, sans savoir si son mode vient du
	 * contrat ou d'une dérogation ; puis ses échéances quand la fiche les liste
	 * (`SubscriptionPaymentLib::isListed()`), une ligne par date sur la forme de l'historique
	 * d'adhésion (`MembershipUi::getHistory()`) ; puis, en contexte, les moyens acceptés et l'ordre
	 * du chèque (D3, arbitré le 04/10, option A). Les échéances d'un brouillon sont
	 * celles posées en base, que la signature reposera.
	 *
	 * Réglé par la cagnotte, il lit ce qu'elle contient et ce qu'elle règle d'avance
	 * (`WalletUi::getFigures()`), et la recharge en ligne s'ouvre à droite du titre quand le
	 * producteur l'encaisse et que la cagnotte est la sienne (`WalletLib::fillRefill()`). L'échéance
	 * arrivée qu'elle règle en premier (`WalletUi::getRefillDue()`) se lit sous les tuiles, avant ce
	 * qui manque. Sous les tuiles, seul l'ordre du chèque reste (`getPaymentMethods()`).
	 *
	 * Réglé par l'échéancier, la carte règle l'échéance que la recharge noterait, à droite du titre,
	 * aux mêmes conditions que la recharge, quand le contrat cite la carte
	 * (`WalletLib::getScheduleBySubscription()`). Sous les échéances, ce que la carte règle, puis le
	 * solde de la cagnotte que les échéances notées créditent, en libellé et valeur avec les moyens
	 * acceptés : un reste d'arrondi, qu'aucun geste n'attend.
	 * Une fiche sans cagnotte ouverte n'a pas de recharge : la phrase du mode ne lui annonce pas la
	 * carte.
	 */
	protected function getPayment(Subscription $eSubscription, \Collection $cSubscriptionPayment): string {

		$eCustomerWallet = $eSubscription['eCustomerWallet'];
		$eCustomerSchedule = $eSubscription['eCustomerSchedule'];
		$redirect = self::urlSubscription($eSubscription['contract']['producer']['amap'], $eSubscription);

		$h = \main\DesignUi::getTitle(
			'h3',
			s("Le règlement"),
			(($eCustomerWallet->notEmpty() and $eCustomerWallet['refill']) ? '<a href="'.WalletUi::urlRefill($eCustomerWallet, $redirect, \Lime::getHostUrl()).'" class="btn btn-outline-primary">'.\Asset::icon('credit-card').' '.s("Recharger").'</a>' : '').
				(($eCustomerSchedule->notEmpty() and $eCustomerSchedule['refillAmount'] !== NULL) ? WalletUi::getScheduleRefill($eCustomerSchedule, $redirect, \Lime::getHostUrl()) : ''),
			'mt-2'
		);

		$online = Contract::isScheduleMode($eSubscription['paymentModeEffective'])
			? ($eCustomerSchedule->notEmpty() and $eCustomerSchedule['refill'])
			: $eSubscription['contract']['walletOnline'];

		$h .= '<p class="mb-2">'.self::getPaymentModeForCustomer($eSubscription['paymentModeEffective'], $eSubscription['invoicingEffective'], $online).'</p>';

		if($eSubscription['listed'] and $cSubscriptionPayment->notEmpty()) {
			$h .= $this->getPaymentDues($cSubscriptionPayment, Contract::isScheduleMode($eSubscription['paymentModeEffective']));
		}

		if($eCustomerWallet->notEmpty()) {
			$refillDue = $eCustomerWallet['refill'] ? WalletUi::getRefillDue($eCustomerWallet) : '';
			$h .= new WalletUi()->getFigures($eCustomerWallet, $eSubscription['contract']['profile'] === Contract::ORDER_BY_DATE, $eSubscription['forOther'] === FALSE, $refillDue);
		}

		$balance = '';

		if($eCustomerSchedule->notEmpty()) {

			$h .= WalletUi::getRefillReturn($eCustomerSchedule);

			$sentences = WalletUi::getScheduleRefillSentences($eCustomerSchedule, $eSubscription);

			if($sentences !== []) {
				$h .= '<p class="color-muted">'.implode(' ', $sentences).'</p>';
			}

			$balance = WalletUi::getBalanceTerm($eCustomerSchedule, $eSubscription['forOther'] === FALSE);

		}

		$h .= $this->getPaymentMethods($eSubscription, $balance);

		return $h;

	}

	/**
	 * Une phrase entière par mode et par rythme, jamais assemblée : ce sont les mots que l'adhérent
	 * lit, et ceux de la facture reprennent le menu « Facturer » de C2 (`ContractLib::getInvoicePeriods()`).
	 *
	 * La cagnotte et l'échéancier ne proposent la carte en ligne que si le producteur encaisse la
	 * recharge en ligne (`$online`, `ContractLib::acceptWalletOnline()`) : sinon, la phrase n'aurait
	 * pas de geste derrière elle. Sous l'échéancier, la carte règle une échéance par une recharge
	 * (`SubscriptionPaymentLib::payByRefill()`). Les moyens se lisent sous la phrase
	 * (`getPaymentMethods()`).
	 */
	public static function getPaymentModeForCustomer(string $paymentMode, ?string $invoicing, bool $online): string {

		return match($paymentMode) {
			Contract::SALE => s("Vous réglez chaque distribution au producteur."),
			Contract::WALLET => $online
				? s("Vous réglez chaque distribution livrée sur votre cagnotte. Vous la rechargez en ligne par carte, ou auprès du producteur.")
				: s("Vous réglez chaque distribution livrée sur votre cagnotte. Vous la rechargez auprès du producteur."),
			Contract::INVOICE => match($invoicing) {
				Contract::MONTHLY => s("Vous recevez chaque mois une facture pour vos distributions livrées."),
				Contract::BY_DELIVERY => s("Vous recevez une facture pour chaque distribution livrée.")
			},
			Contract::SCHEDULE => $online
				? s("Vous réglez le contrat en échéances, en ligne par carte ou auprès du producteur.")
				: s("Vous réglez le contrat en échéances.")
		};

	}

	/**
	 * Les moyens acceptés, l'ordre du chèque, l'IBAN et le libellé du virement, en contexte sous
	 * l'échéancier : chaque libellé tient au-dessus ou à côté de sa valeur, sans tournure « libellé :
	 * valeur » dans une phrase. Sous la cagnotte, ce sont les moyens que le producteur accepte pour la
	 * recharger, qu'il coche sur le contrat comme sous les autres modes (planche 3, cadre 4). Sous
	 * l'échéancier, le solde de la cagnotte suit sur la même liste (`$balance`,
	 * `WalletUi::getBalanceTerm()`). L'IBAN et le libellé sont ceux de la cotisation, dans la même
	 * forme (`MembershipUi::getTransferRows()`), et le libellé se termine par le nom du titulaire.
	 */
	protected function getPaymentMethods(Subscription $eSubscription, string $balance = ''): string {

		$eContract = $eSubscription['contract'];
		$wallet = ($eSubscription['paymentModeEffective'] === Contract::WALLET);

		$methods = $eContract['cMethodAccepted']->notEmpty();
		$order = ($eContract['paymentCheckOrder'] !== NULL);
		$transfer = $eContract->hasPaymentTransfer($eSubscription['paymentModeEffective']);
		$phone = self::getWeroPhone($eContract);

		if($methods === FALSE and $order === FALSE and $transfer === FALSE and $balance === '') {
			return '';
		}

		$h = '<dl class="util-presentation util-presentation-1 util-presentation-max-content mb-2">';

			if($methods) {

				$h .= '<dt>'.($wallet ? s("Moyens de recharge acceptés") : s("Moyens acceptés")).'</dt>';
				$h .= '<dd>'.ContractUi::getPaymentMethods($eContract['cMethodAccepted']).'</dd>';

			}

			if($order) {
				$h .= '<dt>'.s("Chèque à l'ordre de").'</dt>';
				$h .= '<dd>'.encode($eContract['paymentCheckOrder']).'</dd>';
			}

			if($phone !== NULL) {
				$h .= '<dt>'.s("Numéro Wero").'</dt>';
				$h .= '<dd>'.$phone.'</dd>';
			}

			if($transfer) {
				$h .= MembershipUi::getTransferRows($eContract['paymentIban'], $eContract['paymentTransferLabel'], $eSubscription['customer']);
			}

			$h .= $balance;

		$h .= '</dl>';

		return $h;

	}

	/**
	 * L'échéancier, une ligne par date, que le producteur et l'adhérent lisent de la même façon. Une
	 * échéance qu'une date annulée a fait baisser garde, barré, le montant qu'elle annonçait
	 * (`SubscriptionPaymentLib::fillAmountsBefore()`). Ce qui l'a fait baisser vaut pour la saison
	 * et se dit une fois, sous son montant (`getFigures()`) : répété sous chaque échéance, il se lisait
	 * comme autant de paniers retirés de chacune (arbitrage du 14/10).
	 *
	 * Sous l'échéancier, chaque échéance dit si le producteur l'a notée réglée, en lecture : le
	 * geste est dans l'onglet Règlements (`SubscriptionPaymentUi::getScheduled()`). Sous les autres modes,
	 * c'est la vente ou la facture qui dit ce qui est réglé, et l'échéance n'en donne que la date.
	 */
	protected function getPaymentDues(\Collection $cSubscriptionPayment, bool $schedule): string {

		$h = '<div class="util-table util-table-middle amap-subscription-payments'.($schedule ? ' amap-subscription-payments-reception' : '').'">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Date").'</div>';
				$h .= '<div class="text-end">'.s("Montant").'</div>';
				if($schedule) {
					$h .= '<div>'.s("Réglée").'</div>';
				}
			$h .= '</div>';

			foreach($cSubscriptionPayment as $eSubscriptionPayment) {

				$paid = ($schedule and $eSubscriptionPayment['paidAt'] !== NULL);

				$h .= '<div class="util-table-row'.($paid ? ' util-table-row-state util-deck-accent-success' : '').'">';
					$h .= '<div>'.\util\DateUi::numeric($eSubscriptionPayment['dueAt'], \util\DateUi::DATE).'</div>';
					$h .= '<div class="text-end">';
						if($eSubscriptionPayment['amountBefore'] > $eSubscriptionPayment['amount']) {
							$h .= '<span class="util-strikethrough">'.\util\TextUi::money($eSubscriptionPayment['amountBefore']).'</span> '.\util\TextUi::money($eSubscriptionPayment['amount']);
						} else {
							$h .= \util\TextUi::money($eSubscriptionPayment['amount']);
						}
					$h .= '</div>';
					if($schedule) {
						$h .= '<div>';
							$h .= $paid
								? \Asset::icon('check-lg').' '.s("Réglée le {value}", '<span class="amap-subscription-payment-on">'.\util\DateUi::numeric($eSubscriptionPayment['paidAt'], \util\DateUi::DATE).'</span>')
								: s("À régler");
						$h .= '</div>';
					}
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le compteur sous la grille d'un brouillon, qui reprend celui du formulaire : c'est le chiffre
	 * qu'on surveille en décochant, et la fiche le redonne à qui revient sur son brouillon avant de
	 * le signer.
	 *
	 * Le dénominateur est le jeu de la souscription et non celui du contrat : la grille au-dessus
	 * montre exactement ces lignes-là, et un total plus large s'y lirait comme des dates manquantes.
	 * Une souscription signée n'en a pas besoin : plus rien ne s'y décoche. La fiche du producteur
	 * ne le rend pas : le montant de sa présentation compte déjà les distributions retenues.
	 */
	protected function getCommittedCounter(array $counts): string {

		$kept = $counts[SubscriptionDistribution::KEPT];

		$h = '<div class="util-block-info">';
			$h .= p("{value} distribution retenue sur {total}", "{value} distributions retenues sur {total}", $kept, [
				'value' => \main\DesignUi::getCounter($kept),
				'total' => $kept + $counts[SubscriptionDistribution::ABSENT] + $counts[SubscriptionDistribution::DEDUCTED]
			]);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les quatre chiffres de la fiche de l'adhérent. Celle du producteur les a remplacés par ce qu'il
	 * a signé (`getSigned()`), le nombre de livrées s'y lisant dans les jetons.
	 *
	 * Aucune tuile n'est un lien : une valeur figée est du texte.
	 */
	protected function getFigures(Subscription $eSubscription, array $countsByDeliveryDate, ?int $absencesAllowed): string {

		// Les tuiles comptent ce qui est encore dans le contrat, ce que le montant facture, et le reste
		// se nomme dessous comme dans la grille de la saison. Le dénominateur des absences garde le
		// total signé (`getAbsencesAllowed()`).
		$absent = $eSubscription['absentInContract'];
		$outside = self::getOutsideContract($eSubscription, forMember: TRUE);
		$outside = ($outside === []) ? NULL : implode('<br/>', $outside);

		// Le calcul descend sous la valeur plutôt que de s'écrire dans le libellé, où il faisait de la
		// tuile du montant la plus large des quatre et renvoyait la quatrième seule sur une deuxième
		// rangée à 360 px. Les deux facteurs viennent du Lib, qui décide déjà combien de paniers le
		// régime d'absence du contrat fait payer.
		//
		// Une commande par date n'a pas de prix de la distribution, donc pas de calcul à montrer : son
		// montant est la somme de ses cases. Un calcul qui ne retombe pas sur le montant au centime ne
		// se montre pas non plus (`SubscriptionLib::fillAmounts()`).
		$calculation = match($eSubscription['contract']['profile']) {
			Contract::SEASON_BASKET => $eSubscription['calculationShown'] ? p("{value} distribution", "{value} distributions", $eSubscription['billedDistributions']).'&nbsp;×&nbsp;'.\util\TextUi::money($eSubscription['amountDistributionShown']) : NULL,
			Contract::ORDER_BY_DATE => NULL
		};

		if($eSubscription['status'] === Subscription::DRAFT) {

			// Le montant d'un brouillon est celui qu'il vaudrait signé tel quel, et la page l'a posé
			// sur le jeu retenu : le prix d'une distribution se lit dans le calcul sous sa valeur, ou
			// dans la fiche quand ce calcul ne se montre pas (`getMemberRecord()`).
			//
			// Les absences sont à la même place que sur une signée, et non les livrées :
			// `countKeptByDeliveryDate()` ne compte de livrée que sur une souscription engagée
			// (`isEngaged()`), donc cette tuile-là ne pouvait afficher que zéro, et le facteur du
			// montant restait sans explication. Le régime du contrat dit dans quel sens : en report,
			// l'absence est facturée et le premier chiffre dépasse le deuxième ; en déduction, les deux
			// se rejoignent.
			$figures = [
				[self::getAmount($eSubscription), s("montant si elle est signée telle quelle"), $calculation],
				[(string)$eSubscription['keptInContract'], p("distribution retenue", "distributions retenues", $eSubscription['keptInContract']), $outside]
			];

			// Un brouillon qui ne retient plus aucune date à venir ne se signe plus, comme la tête de la
			// fiche le dit (`getSignPassedText()`) : aucun montant n'annonce cette signature impossible.
			if($eSubscription['keptSigned'] === 0) {
				array_shift($figures);
			}

		} else {

			// Une souscription résiliée garde ses livrées et perd ses distributions à venir : le montant
			// qu'elle porte est donc celui qui reste dû, et le mot le dit.
			$amountBefore = ($eSubscription['amountBefore'] > $eSubscription['amountShown']) ? '<span class="util-strikethrough">'.\util\TextUi::money($eSubscription['amountBefore']).'</span> ' : '';

			// Ce que les dates perdues ont retiré vaut pour la saison, et se dit une fois sous son
			// montant, dès que la tuile ou l'échéancier barre quelque chose : une formule qui en
			// remplace une autre ne barre que ses échéances (`SubscriptionPaymentLib::fillAmountsBefore()`).
			$amountMuted = $calculation;

			// Les dates à nommer sous le montant sont choisies par le Lib (`SubscriptionDistributionLib::fillWithdrawnNamed()`).
			if($eSubscription['withdrawnNamed']) {

				$withdrawn = [];

				// Une date annulée se dit annulée sur les deux formes de contrat, comme sur la fiche du
				// producteur et sur la carte de l'onglet Contrats (`getOutsideCanceled()`).
				if($eSubscription['distributionsNamed'] > 0) {
					$withdrawn[] = p("{value} date annulée", "{value} dates annulées", $eSubscription['distributionsNamed']);
				}

				// Une date qu'aucune vente ne sert plus prend le mot de la grille, et le nom de la date
				// n'est pas répété après celui des annulées (« 1 date annulée, 2 non servies »).
				if($eSubscription['distributionsNamedUnserved'] > 0) {

					if($withdrawn === []) {
						$withdrawn[] = match($eSubscription['contract']['profile']) {
							Contract::SEASON_BASKET => p("{value} distribution non servie", "{value} distributions non servies", $eSubscription['distributionsNamedUnserved']),
							Contract::ORDER_BY_DATE => p("{value} date non servie", "{value} dates non servies", $eSubscription['distributionsNamedUnserved'])
						};
					} else {
						$withdrawn[] = p("{value} non servie", "{value} non servies", $eSubscription['distributionsNamedUnserved']);
					}

				}

				// Un panier reporté puis déduit se dit à part des dates annulées, comme sur la carte de
				// l'onglet Contrats (`getOutsideNotCanceled()`) : « 1 date annulée, 1 distribution déduite ».
				if($eSubscription['distributionsNamedDeducted'] > 0) {
					$withdrawn[] = p("{value} distribution déduite", "{value} distributions déduites", $eSubscription['distributionsNamedDeducted']);
				}

				// Chaque compte et ses mots tiennent sur une ligne : à 360 px, le nombre restait seul en bout
				// de ligne, séparé de ce qu'il compte. Le calcul aussi.
				$withdrawn = implode(', ', array_map(fn(string $count) => '<span class="util-unit">'.$count.'</span>', $withdrawn));

				// Le calcul et les comptes vont chacun sur sa ligne, comme les dates sorties du contrat sous
				// la tuile d'un brouillon (`$outside`). Un seul élément les porte : le `<small>` d'une paire
				// est en `inline-flex` (`.util-figures-line-pair`), où un `<br/>` entre deux enfants ne passe
				// pas à la ligne et ôte l'espace qui les sépare.
				$amountMuted = '<span>'.(($amountMuted === NULL) ? '' : '<span class="util-unit">'.$amountMuted.'</span><br/>').$withdrawn.'</span>';

			}

			$figures = [
				[
					$amountBefore.self::getAmount($eSubscription),
					($eSubscription['status'] === Subscription::CANCELED) ? s("montant dû") : s("montant du contrat"),
					$amountMuted
				],
			];

			$upcomingOutside = [
				...self::getOutsideCanceled($eSubscription['distributionsUpcomingCanceled'], $eSubscription['distributionsUpcomingUnserved']),
				...self::getOutsideNotCanceled($eSubscription['distributionsOutside'], $eSubscription['distributionsUpcomingDeducted'], forMember: TRUE)
			];
			$upcomingOutside = ($upcomingOutside === []) ? NULL : implode('<br/>', $upcomingOutside);

			// Un panier de saison se compte en paniers, une date d'accueil d'un report en portant
			// plusieurs. Une commande par date garde ses dates, chacune portant sa propre commande.
			//
			// Les deux tuiles des paniers disent sur combien elles comptent, et ce total est celui que
			// la fiche du producteur et du bureau donne (`getSigned()`) : l'adhérent et le bureau lisent
			// le même nombre. En report, une absence dont la date d'accueil manque est facturée sans
			// porter de panier, et les deux tuiles ne font alors pas ce total à elles deux.
			if($eSubscription['contract']['profile'] === Contract::SEASON_BASKET) {
				$outOf = fn(int $baskets) => $baskets.' <small>'.s("sur {value}", $eSubscription['billedDistributions']).'</small>';
				$figures[] = [$outOf($countsByDeliveryDate['deliveredBaskets']), p("distribution passée", "distributions passées", $countsByDeliveryDate['deliveredBaskets']), NULL];
				$figures[] = [$outOf($countsByDeliveryDate['upcomingBaskets']), p("distribution à venir", "distributions à venir", $countsByDeliveryDate['upcomingBaskets']), $upcomingOutside];
			} else {
				$figures[] = [(string)$countsByDeliveryDate['delivered'], p("livrée", "livrées", $countsByDeliveryDate['delivered']), NULL];
				// Sans rien sous son chiffre, la tuile est la plus étroite, et à 360 px « à venir » s'y
				// coupait en deux lignes.
				$figures[] = [self::getUpcoming($countsByDeliveryDate['upcoming']), '<span class="util-unit">'.s("à venir").'</span>', $upcomingOutside];
			}

		}

		// Une commande par date ne connaît pas l'absence (`Subscription::acceptAbsent()`) : l'adhérent
		// met la date à zéro dans sa grille.
		if($eSubscription['contract']['profile'] === Contract::SEASON_BASKET) {

			if($absencesAllowed === NULL) {
				$figures[] = [(string)$absent, p("absence", "absences", $absent), s("sans limite")];
			} else if($absencesAllowed === 0) {
				$figures[] = [(string)$absent, p("absence", "absences", $absent), s("aucune absence possible")];
			} else {
				$figures[] = [self::getAbsencesOutOf($absent, $absencesAllowed), p("absence", "absences", $absencesAllowed), NULL];
			}

		}

		$item = fn(string $value, string $label, ?string $muted) => \main\DesignUi::getFiguresLineItem($value.(($muted === NULL) ? '' : ' <small>'.$muted.'</small>'), $label);

		// Quatre chiffres vont par paires, qui passent à la ligne d'un bloc : trois chiffres puis un
		// laisseraient le dernier seul sous les autres.
		$groups = (count($figures) === 4) ? array_chunk($figures, 2) : [$figures];

		$items = [];

		foreach($groups as $group) {

			$itemsGroup = implode('', array_map(fn(array $figure) => $item(...$figure), $group));
			$items[] = (count($figures) === 4) ? '<div class="util-figures-line-pair">'.$itemsGroup.'</div>' : $itemsGroup;

		}

		return \main\DesignUi::getFiguresLine($items, 'mb-2', 'card');

	}

	/**
	 * La règle des absences du contrat, dite à l'adhérent sous ses chiffres : jusqu'à quand il la pose, qui la pose
	 * après, ce que devient le panier. Les mêmes termes que la règle du contrat (`ContractUi::getRuleAbsences()`), en
	 * phrases qui lui parlent. Combien il en pose est dans la tuile des absences (`getFigures()`) et ne se redit pas
	 * ici : une même information ne se lit pas deux fois sur un écran (décidé le 2026-10-26). Une commande par date ne
	 * connaît pas l'absence (`Subscription::acceptAbsent()`), ni un engagement qui couvre toutes les distributions, que
	 * la tuile dit (« aucune absence possible ») : un délai s'y lirait pour un geste refusé. Une souscription annulée
	 * n'a plus de règle à dire, une souscription terminée garde celle sous laquelle ses absences ont été posées.
	 *
	 * Qui la pose suit le réglage du producteur (`Producer::absenceBy`, `SubscriptionDistribution::canAbsent()`) : un
	 * délai annoncé à l'adhérent que le producteur ne laisse pas poser lui promettrait un geste qu'il n'a pas. Après
	 * le délai, le producteur et le référent la posent, quel que soit le réglage.
	 */
	protected function getAbsences(Subscription $eSubscription, ?int $absencesAllowed): string {

		if(
			$eSubscription['contract']['profile'] !== Contract::SEASON_BASKET or
			$eSubscription['status'] === Subscription::CANCELED or
			$absencesAllowed === 0
		) {
			return '';
		}

		$eContract = $eSubscription['contract'];

		$delay = ($eContract['absenceDelay'] === 0)
			? s("Jusqu'au jour de la distribution")
			: p("Jusqu'à {value} jour avant la distribution", "Jusqu'à {value} jours avant la distribution", $eContract['absenceDelay']);

		$h = \main\DesignUi::getTitle('h3', s("Les absences"), class: 'mt-2');

		$byReferent = $eContract['producer']['absenceBy']->value(Producer::REFERENT);

		$h .= '<dl class="util-presentation util-presentation-1 util-presentation-max-content mb-2">';
			if($eContract['producer']['absenceBy']->value(Producer::CUSTOMER)) {
				$h .= '<dt>'.s("Jusqu'à quand").'</dt>';
				$h .= '<dd>'.$delay.'</dd>';
				$h .= '<dt>'.s("Après le délai").'</dt>';
				$h .= '<dd>'.s("Le producteur ou le référent peut encore la poser").'</dd>';
			} else {
				$h .= '<dt>'.s("Qui la pose").'</dt>';
				if($byReferent) {
					$h .= '<dd>'.s("Le producteur ou le référent, à qui vous la demandez").'</dd>';
				} else if($eContract['absenceDelay'] === 0) {
					$h .= '<dd>'.s("Le producteur, à qui vous la demandez, ou le référent une fois la distribution passée").'</dd>';
				} else {
					$h .= '<dd>'.p("Le producteur, à qui vous la demandez, ou le référent à moins de {value} jour de la distribution", "Le producteur, à qui vous la demandez, ou le référent à moins de {value} jours de la distribution", $eContract['absenceDelay']).'</dd>';
				}
			}
			// L'énumération du contrat s'accorde à « La livraison d'une absence », que lisent le producteur et le
			// bureau ; l'adhérent lit « Le panier d'une absence », au masculin, comme `getAbsenceRule()`.
			$h .= '<dt>'.s("Le panier d'une absence").'</dt>';
			$h .= '<dd>'.match($eContract['absence']) {
				Contract::POSTPONE => s("Reporté sur une autre distribution"),
				Contract::DEDUCT => s("Déduit du montant du contrat")
			}.'</dd>';
		$h .= '</dl>';

		return $h;

	}

	/** Les dates à venir d'une commande par date suivent la saisie de sa grille, comme son montant (`getAmount()`). */
	protected static function getUpcoming(int $upcoming): string {
		return '<span id="subscription-upcoming">'.$upcoming.'</span>';
	}

	/**
	 * Le montant du contrat en tête de la fiche du producteur (`getSigned()`), suivi de ses
	 * distributions et des dates qu'il ne porte plus. Pendant qu'une case de la grille est refusée
	 * (`plannedOrder`), il s'écrit avec le tiret seul, sans les distributions qu'aucun montant ne
	 * précède plus.
	 */
	public static function getSignedAmount(Subscription $eSubscription): string {

		if($eSubscription['amountShown'] === NULL) {
			return \util\TextUi::none();
		}

		$amount = '<b>'.\util\TextUi::money($eSubscription['amountShown']).'</b>, '.p("{value} distribution", "{value} distributions", $eSubscription['billedDistributions']);

		foreach(self::getOutsideContract($eSubscription, forMember: FALSE) as $outside) {
			$amount .= ' '.$outside;
		}

		return $amount;

	}

	/** La ligne du montant en tête de la fiche d'une commande par date, que la réponse à chaque case réécrit (`plannedOrder`). */
	public static function getSignedAmountId(): string {
		return 'subscription-signed-amount';
	}

	/** Le montant d'une commande par date suit la saisie de sa grille : la réponse du serveur à chaque case (`plannedOrder`) l'écrit par cet identifiant. */
	protected static function getAmount(Subscription $eSubscription): string {

		$amount = \util\TextUi::money($eSubscription['amountShown']);

		return ($eSubscription['contract']['profile'] === Contract::ORDER_BY_DATE) ? '<span id="subscription-amount">'.$amount.'</span>' : $amount;

	}

	/**
	 * Les dates facturées que le contrat ne porte plus, nommées par leur cause (annulée, non servie,
	 * hors période, livraison déduite) : la grille de la saison, la fiche et la carte disent le même
	 * reste avec les mêmes mots. Les comptes suivent le régime d'absence du contrat
	 * (`SubscriptionDistributionLib::fillInContract()`). Un panier déduit dont la date est annulée
	 * compte avec les dates annulées, sur les trois écrans
	 * (`SubscriptionDistributionLib::selectDeductedCanceled()`).
	 *
	 * `$forMember` dit qui lit : l'adhérent compte en distributions, le producteur et le bureau en
	 * livraisons (décidé le 2026-12-08).
	 */
	public static function getOutsideContract(Subscription $eSubscription, bool $forMember): array {

		$eSubscription->expects(['distributionsCanceled', 'distributionsUnserved', 'distributionsOutside', 'distributionsDeducted']);

		return [...self::getOutsideCanceled($eSubscription['distributionsCanceled'], $eSubscription['distributionsUnserved']), ...self::getOutsideNotCanceled($eSubscription['distributionsOutside'], $eSubscription['distributionsDeducted'], $forMember)];

	}

	/** Les dates annulées et les dates non servies de `getOutsideContract()`, sur une ligne. */
	protected static function getOutsideCanceled(int $canceled, int $unserved): array {

		$lines = [];

		if($canceled > 0 and $unserved > 0) {
			$lines[] = p("et {value} date annulée", "et {value} dates annulées", $canceled).', '.p("{value} non servie", "{value} non servies", $unserved);
		} else if($canceled > 0) {
			$lines[] = p("et {value} date annulée", "et {value} dates annulées", $canceled);
		} else if($unserved > 0) {
			$lines[] = p("et {value} date non servie", "et {value} dates non servies", $unserved);
		}

		return $lines;

	}

	/** Le reste de `getOutsideContract()` : les dates sorties de la période et les livraisons déduites. */
	protected static function getOutsideNotCanceled(int $outside, int $deducted, bool $forMember): array {

		$lines = [];

		if($outside > 0) {
			$lines[] = p("et {value} date hors période", "et {value} dates hors période", $outside);
		}

		if($deducted > 0) {
			$lines[] = $forMember
				? p("et {value} distribution déduite", "et {value} distributions déduites", $deducted)
				: p("et {value} livraison déduite", "et {value} livraisons déduites", $deducted);
		}

		return $lines;

	}

	/**
	 * Les produits d'une commande par date et leurs quantités, en une ligne et dans l'ordre reçu :
	 * ceux d'une date pour le document et l'accusé, ceux de la saison pour la fiche
	 * (`SubscriptionDistributionLib::fillInContract()`). La quantité s'écrit sans zéro inutile, comme
	 * dans la grille de la saison, et ne se sépare pas de son produit en fin de ligne.
	 */
	public static function getOrderedProducts(\Collection $cSubscriptionDistributionProduct): string {

		$products = [];

		foreach($cSubscriptionDistributionProduct as $eSubscriptionDistributionProduct) {
			$products[] = encode($eSubscriptionDistributionProduct['product']['name']).'&nbsp;×&nbsp;'.\util\TextUi::number($eSubscriptionDistributionProduct['number'], NULL);
		}

		return implode(', ', $products);

	}

	/**
	 * Ce que devient une absence dans le régime du contrat, le même que celui de la règle du contrat
	 * (`ContractUi::getRuleAbsences()`).
	 *
	 * Le compteur compte des absences et s'appelle « Absences » sur tous les écrans : un panier peut
	 * être reporté sans absence, quand le producteur annule une livraison, et un compteur titré
	 * « reportées » se lisait comme le total de ces paniers-là (glaçon E). Le régime reste ce que
	 * coûte une absence, et se lit donc une fois, sous le compteur de la carte. Il s'y accorde au
	 * titre « Absences » : la règle du contrat, « panier reporté », se lisait sous « 0 » comme un
	 * décompte de paniers (contre-recette de textes-2).
	 */
	protected static function getAbsenceRule(string $absence): string {

		return match($absence) {
			Contract::POSTPONE => s("reportées sur une autre distribution"),
			Contract::DEDUCT => s("déduites du montant")
		};

	}

	/**
	 * Un compte d'absences rapporté au nombre que le minimum du contrat autorise. Un contrat ne peut
	 * pas demander plus de distributions qu'une souscription n'en tient, donc un jeu plus court que
	 * le minimum n'ouvre aucune absence, et l'appelant dit « aucune possible » plutôt que « 0 sur 0 ».
	 */
	protected static function getAbsencesOutOf(int $absent, int $absencesAllowed): string {

		return p("{value} sur {total} possible", "{value} sur {total} possibles", $absencesAllowed, ['value' => $absent, 'total' => $absencesAllowed]);

	}

	/**
	 * Les dates engagées, en lecture. Tous les jetons sont bloqués : plein ce qui a un panier, la coche
	 * en plus quand il a été livré, gris la date annulée, dont l'adhérent s'est absenté ou qui n'a plus
	 * de panier. L'icône porte le pourquoi, le fond porte l'état.
	 *
	 * ⚠️ Le conteneur porte `amap-subscription-dates` sans être le champ du formulaire : le socle
	 * grise indistinctement tout jeton verrouillé, et le fond plein n'a pas d'autre frontière que cette
	 * classe pour passer devant lui sans déteindre sur les autres grilles de dates du produit.
	 */
	protected function getCommittedGrid(\util\FormUi $form, Subscription $eSubscription, \Collection $cSubscriptionDistribution, ?string $side): string {

		if($cSubscriptionDistribution->empty()) {

			return \main\DesignUi::getBlockEmpty(s("Aucune distribution sur cette période"), s("Le calendrier du contrat n'en propose aucune entre le début et la fin de cet engagement."));

		}

		// Un brouillon n'engendre aucune vente, donc aucune livraison, et ses dates passées ne portent
		// pas le jeton des livrées. La même règle rend zéro dans `countKeptByDeliveryDate()`, qui
		// alimente les tuiles au-dessus : les deux lectures diraient sinon le contraire l'une de
		// l'autre sur le même écran.
		$engaged = $eSubscription->isEngaged();

		$months = [];

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$months[substr($eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'], 0, 7)][] = $eSubscriptionDistribution;
		}

		$h = '<div class="util-dates amap-subscription-dates">';

			foreach($months as $month => $lines) {

				$h .= '<div class="util-dates-month">';
					$h .= '<div class="util-label mb-1">'.\util\DateUi::textual($month.'-01', \util\DateUi::MONTH_YEAR).'</div>';
					$h .= '<div class="util-dates-grid">';

						foreach($lines as $eSubscriptionDistribution) {

							if($eSubscriptionDistribution['gesture'] !== NULL) {
								$h .= $this->getDateGesture($eSubscriptionDistribution, $side);
								continue;
							}

							// Une date sans panier et sans geste est annulée : une absence de l'adhérent, un panier
							// déduit, qui n'a de panier ni ce jour-là ni à la date qui devait l'accueillir, une
							// livraison que le producteur a annulée ou reportée hors d'une absence de l'adhérent, une
							// date que le bureau annule sans report, une date qu'aucune vente ne sert plus
							// (`getUnservedSql()`), que le montant et `countKeptByDeliveryDate()` sortent aussi. Elle
							// n'a pas de case `kept[]`, champ d'une date gardée.
							if(
								$eSubscriptionDistribution['unserved'] or
								$eSubscriptionDistribution['status'] === SubscriptionDistribution::ABSENT or
								$eSubscriptionDistribution['status'] === SubscriptionDistribution::DEDUCTED or
								$eSubscriptionDistribution['holderStatus'] !== DistributionHolder::ACTIVE or
								(
									$eSubscriptionDistribution['distribution']['status'] === Distribution::CANCELED and
									$eSubscriptionDistribution['postponedTo']->empty()
								)
							) {
								$h .= $this->getDateCanceled($eSubscriptionDistribution['distribution']);
								continue;
							}

							$delivered = ($engaged and $eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'] < \Clock::date());

							$h .= $this->getDateToken($form, $eSubscriptionDistribution['distribution'], TRUE, TRUE, $delivered ? 'check2' : NULL);

						}

					$h .= '</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/* ------------------------------------------------------------------ les trois panneaux */

	/**
	 * Ce qu'un geste de la roue poste avec sa propriété : le côté de la fiche d'où il part, en caché
	 * (`side`, ou `canceledBy` pour la résiliation), et, quand c'est le bureau, qui en est prévenu. Le
	 * producteur l'est toujours, l'adhérent au choix du bureau, oui par défaut, comme à sa sortie de
	 * l'AMAP (`CustomerUi`). Un adhérent sans adresse ne se propose pas.
	 *
	 * `$told` dit au bureau de quoi le producteur est prévenu : le geste qui appelle le nomme, et la
	 * phrase va sous le choix de l'adhérent plutôt que dans son libellé, qui ne parle que de lui.
	 */
	protected static function getSideFields(\util\FormUi $form, Subscription $eSubscription, string $property, string $told): string {

		$h = $form->hidden($property, $eSubscription[$property]);

		if($eSubscription[$property] === Subscription::PRODUCER) {
			return $h;
		}

		$told = \util\FormUi::info($told);

		if($eSubscription['customer']['email'] === NULL) {
			$h .= $form->group(content: $told);
		} else {
			$h .= $form->group(
				s("Prévenir {value} par e-mail", encode($eSubscription['customer']->getName())),
				$form->yesNo('notify', TRUE).$told
			);
		}

		return $h;

	}

	public function updateProduct(Subscription $eSubscription): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/subscription:doUpdateProduct');

			$h .= $form->hidden('id', $eSubscription);

			$h .= $form->dynamicGroup($eSubscription, 'product', function($d) {
				$d->field = fn(\util\FormUi $form, Subscription $e) => SubscriptionUi::getProductChoices($form, $e, current: TRUE);
			});

			// Le champ se remplit des parts enregistrées et non de `number` : la quantité qu'elles
			// donnent se recalcule sur la formule choisie (`SubscriptionLib::update()`).
			$h .= $form->dynamicGroup($eSubscription, 'number', function($d) {
				$d->default = fn(Subscription $e) => $e['parts'];
			});

			$h .= self::getSideFields($form, $eSubscription, 'side', s("Un e-mail prévient {value} du changement de produit.", encode($eSubscription['contract']['producer']['producer']['name'])));

			$h .= $form->group(content: $form->submit(s("Changer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-subscription-product',
			title: s("Changer de produit"),
			subTitle: encode($eSubscription['customer']->getName()),
			body: $h
		);

	}

	public function updateSecond(Subscription $eSubscription): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/subscription:doUpdateSecond');

			$h .= $form->hidden('id', $eSubscription);

			// Sans bloc d'information redoublant la note du champ : le describer pose déjà « le montant
			// reste dû par le premier adhérent » sous `customerSecond`, et il la pose partout où le champ
			// est servi, ce qu'un bloc écrit dans ce panneau ne fait pas.
			$h .= $form->dynamicGroup($eSubscription, 'customerSecond');
			$h .= $form->dynamicGroup($eSubscription, 'secondPickup');

			$h .= $form->group(content: $form->submit(s("Désigner")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-subscription-second',
			title: s("Second adhérent"),
			subTitle: encode($eSubscription['customer']->getName()),
			body: $h
		);

	}

	public function updatePayment(Subscription $eSubscription): \Panel {

		\Asset::js('amap', 'contractPayment.js');

		$form = new \util\FormUi();

		// Le rythme de facturation s'ouvre avec « Sur facture », par le même script que les champs du
		// règlement d'un contrat (`contractPayment.js`), qui reconnaît le formulaire à sa classe.
		$h = $form->openAjax('/amap/subscription:doUpdatePayment', ['class' => 'amap-subscription-payment-form']);

			$h .= $form->hidden('id', $eSubscription);

			$h .= $form->dynamicGroups($eSubscription, ['paymentMode', 'invoicing']);

			if($eSubscription['countChanges'] !== []) {
				$h .= $this->getCountChanges($form, $eSubscription['countChanges']);
			}

			$h .= self::getSideFields($form, $eSubscription, 'side', s("Un e-mail prévient {value} du changement de règlement.", encode($eSubscription['contract']['producer']['producer']['name'])));

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-subscription-payment',
			title: s("Changer de règlement"),
			subTitle: encode($eSubscription['customer']->getName()),
			body: $h
		);

	}

	/**
	 * Le nombre d'échéances d'une souscription signée, sous le mode du panneau « Changer de règlement »
	 * (`SubscriptionPaymentLib::getCountChanges()`) : une carte par nombre que le contrat propose, comme
	 * le formulaire de l'adhérent (`getPaymentCountChoices()`), et le nombre d'aujourd'hui en carte
	 * repère sans case. Un nombre qui ne laisse aucune échéance au reste dû se grise, avec les
	 * échéances gardées qui l'en empêchent. Sous les cartes, ce que la souscription doit, puis
	 * l'échéancier de la carte cochée, celui d'aujourd'hui tant qu'aucune ne l'est
	 * (`contractPayment.js`). Les deux groupes se cachent sous un mode sans échéancier.
	 */
	protected function getCountChanges(\util\FormUi $form, array $countChanges): string {

		$cards = [];

		foreach($countChanges['counts'] as $paymentCount => $change) {

			if($paymentCount === $countChanges['current']) {
				$cards[$paymentCount] = $this->getCountChangeCurrent($paymentCount, $change);
				continue;
			}

			if($change['cSubscriptionPayment']->empty()) {

				$h = '<label class="util-choice">';
					$h .= $form->inputRadio('paymentCount', $paymentCount, NULL, NULL, ['disabled' => TRUE]);
					$h .= '<b>'.p("{value} fois", "{value} fois", $paymentCount).'</b>';
					$h .= '<span class="util-annotation">'.($change['keptPaid']
						? p("{value} déjà réglée", "{value} déjà réglées", $change['kept'])
						: p("{value} déjà passée ou réglée", "{value} déjà passées ou réglées", $change['kept'])
					).'</span>';
				$h .= '</label>';

				$cards[$paymentCount] = $h;
				continue;

			}

			$h = '<label class="util-choice">';
				$h .= $form->inputRadio('paymentCount', $paymentCount);
				$h .= '<b>'.p("{value} fois", "{value} fois", $paymentCount).'</b>';
				$h .= '<span>'.self::getCountChangeAmount($change).'</span>';
			$h .= '</label>';

			$cards[$paymentCount] = $h;

		}

		// Un nombre d'aujourd'hui que le contrat ne propose plus garde sa carte repère, à son rang.
		if(array_key_exists($countChanges['current'], $cards) === FALSE) {
			$cards[$countChanges['current']] = $this->getCountChangeCurrent($countChanges['current'], NULL);
			ksort($cards);
		}

		$h = $form->group(
			s("Échéances"),
			'<div class="util-choices util-choices-cards" data-field="paymentCount">'.implode('', $cards).'</div>',
			['data-wrapper' => 'paymentCount']
		);

		$schedules = '<div data-payment-count="">'.$this->getPaymentDues($countChanges['cSubscriptionPayment'], TRUE).'</div>';

		foreach($countChanges['counts'] as $paymentCount => $change) {

			if($change['cSubscriptionPayment']->notEmpty() and $paymentCount !== $countChanges['current']) {
				$schedules .= '<div class="hide" data-payment-count="'.$paymentCount.'">'.$this->getPaymentDues($change['cSubscriptionPayment'], TRUE).'</div>';
			}

		}

		$h .= $form->group(
			s("Échéancier"),
			\main\DesignUi::getFiguresLine([
				\main\DesignUi::getFiguresLineItem(\util\TextUi::money($countChanges['amount']), s("Montant du contrat")),
				\main\DesignUi::getFiguresLineItem(\util\TextUi::money($countChanges['paid']), s("Réglé")),
				\main\DesignUi::getFiguresLineItem(\util\TextUi::money($countChanges['remaining']), s("Reste dû"))
			], 'mb-1').$schedules,
			['data-wrapper' => 'paymentCountSchedule']
		);

		return $h;

	}

	/** La carte repère du nombre d'échéances d'aujourd'hui, avec ce que chacune demande quand le contrat propose ce nombre. */
	protected function getCountChangeCurrent(int $paymentCount, ?array $change): string {

		$h = '<div class="util-choice">';
			$h .= '<b>'.p("{value} fois", "{value} fois", $paymentCount).'</b>';
			if($change !== NULL and $change['cSubscriptionPayment']->notEmpty()) {
				$h .= '<span>'.self::getCountChangeAmount($change).'</span>';
			}
			$h .= '<span class="badge badge-success">'.s("Actuel").'</span>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que demande chaque échéance nouvelle : « 100,00 € par échéance » sans échéance gardée, comme
	 * le formulaire de l'adhérent (`getPaymentCountAmount()`), et « puis 4 × 125,00 € » après les
	 * gardées, ou « puis 9 × 2,00 €, 7,67 € la dernière ».
	 */
	public static function getCountChangeAmount(array $change): string {

		if($change['kept'] === 0) {
			return self::getPaymentCountAmount($change);
		}

		$min = '<span class="util-unit">'.\util\TextUi::money($change['min']).'</span>';
		$values = ['number' => $change['payments'], 'value' => $min];

		if($change['min'] === $change['max']) {
			return s("puis {number} × {value}", $values);
		}

		if($change['about']) {
			return s("puis {number} × environ {value}", $values);
		}

		// La dernière porte l'écart (`splitByEuro()`) : elle n'entre pas dans le nombre des autres.
		return s("puis {number} × {value}, {last} la dernière", ['number' => $change['payments'] - 1] + $values + ['last' => '<span class="util-unit">'.\util\TextUi::money($change['max']).'</span>']);

	}

	/**
	 * Les absences qu'un brouillon porte depuis la souscription, que le panneau de signature nomme à
	 * côté des distributions retenues : le montant les compte, et sans elles « 12 livraisons » puis
	 * « 10 distributions retenues » ne se rejoignaient pas. Chacune avec la distribution qui reçoit
	 * sa livraison, comme la relecture de la souscription (`getReviewAbsences()`).
	 */
	protected static function getSignAbsences(\Collection $cSubscriptionDistributionAbsent, bool $producer): string {

		$baskets = [];

		foreach($cSubscriptionDistributionAbsent as $eSubscriptionDistribution) {

			$date = \util\DateUi::numeric($eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'], \util\DateUi::DAY_MONTH);
			$first = ($baskets === []);

			if($eSubscriptionDistribution['postponedTo']->empty()) {
				$baskets[] = $first ? s("le panier du {value} sur une autre distribution", $date) : s("celui du {value} sur une autre distribution", $date);
			} else {
				$values = ['date' => $date, 'host' => \util\DateUi::numeric($eSubscriptionDistribution['postponedTo']['shopDate']['deliveryDate'], \util\DateUi::DAY_MONTH)];
				$baskets[] = $first ? s("le panier du {date} le {host}", $values) : s("celui du {date} le {host}", $values);
			}

		}

		$last = array_pop($baskets);
		$list = ($baskets === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $baskets), 'last' => $last]);

		return $producer
			? p(
				"Pour l'<b>absence</b>, vous livrerez {list}.",
				"Pour les <b>{value} absences</b>, vous livrerez {list}.",
				$cSubscriptionDistributionAbsent->count(),
				['list' => $list]
			)
			: p(
				"Pour l'<b>absence</b>, le producteur livrera {list}.",
				"Pour les <b>{value} absences</b>, le producteur livrera {list}.",
				$cSubscriptionDistributionAbsent->count(),
				['list' => $list]
			);

	}

	/**
	 * Signer : ce que l'engagement porte, et les deux cases qui l'actent.
	 *
	 * Le geste pèse avant de faire cocher. Signer engage un montant sur une saison, fait entrer les
	 * dates retenues dans les livraisons du contrat et la souscription dans ses ventes : trois
	 * conséquences qu'un `data-confirm` ne peut pas dire, et que deux cases posées seules faisaient
	 * accepter sans les montrer.
	 *
	 * Les conditions particulières du contrat suivent le bloc quand il y en a, dans le même bloc et
	 * au même mot que le formulaire de souscription, qui les donne déjà à lire avant de créer le
	 * brouillon : on ne fait pas accepter un texte qu'on n'a pas mis sous les yeux.
	 *
	 * Pas de titre dans le bloc pesé : l'en-tête du panneau porte déjà le geste et son objet, et le
	 * redire une ligne plus bas n'ajoute rien à lire.
	 *
	 * `$placeFreeFrom` est posé quand la signature sera refusée parce que le brouillon garde des
	 * distributions d'avant la place libre (`SubscriptionLib::getPlaceFreeFromRefused()`) : le panneau
	 * le dit et ne propose pas de signer.
	 *
	 * Un brouillon qui prend plus de places qu'il n'en reste ne se signe pas non plus
	 * (`Subscription::acceptSignPlaces()`) : le panneau dit combien il en reste, et ce qui le rendrait
	 * signable, à la place du formulaire. Sinon, il dit ce qui restera de places une fois celles du
	 * brouillon prises, et rien quand le contrat ne les limite pas.
	 */
	public function sign(Subscription $eSubscription, array $counts, ?string $placeFreeFrom = NULL, \Collection $cSubscriptionDistributionAbsent = new \Collection()): \Panel {

		$eContract = $eSubscription['contract'];
		$forOther = $eSubscription['forOther'];

		// Le producteur qui gère la ferme (`canUpdate()`) lit ce qu'il fera à la deuxième personne ; le bureau, le référent et l'adhérent lisent qui le fera.
		$producer = $eSubscription->canUpdate();

		$title = $forOther
			? s("Signer la souscription de {name}", ['name' => encode($eSubscription['customer']->getName())])
			: s("Signer ma souscription");
		$subTitle = encode($eContract['name']);

		if($eSubscription->acceptSignPlaces() === FALSE) {

			return new \Panel(
				id: 'panel-subscription-sign',
				title: $title,
				subTitle: $subTitle,
				body: '<div class="util-block-info">'.self::getSignPlacesText($eSubscription).'</div>'
			);

		}

		if($placeFreeFrom !== NULL) {

			return new \Panel(
				id: 'panel-subscription-sign',
				title: $title,
				subTitle: $subTitle,
				body: self::getSignFreeFrom($eSubscription, $placeFreeFrom)
			);

		}

		$form = new \util\FormUi();

		$kept = $counts[SubscriptionDistribution::KEPT];

		// Une absence reportée se paie et se livre à une autre distribution (`getSignAbsences()`) : le
		// panneau compte donc les livraisons payées, les retenues et les absences ensemble.
		$absent = $cSubscriptionDistributionAbsent->count();

		// Le calcul ne suit le montant que s'il retombe dessus au centime (`SubscriptionLib::fillAmounts()`).
		$calculated = ($eContract['profile'] === Contract::SEASON_BASKET and $eSubscription['calculationShown']);
		$amount = ['amount' => \util\TextUi::money($eSubscription['amountShown'])];

		if($calculated) {
			$amount['calculation'] = p("{value} livraison", "{value} livraisons", $eSubscription['billedDistributions']).'&nbsp;×&nbsp;'.\util\TextUi::money($eSubscription['amountDistributionShown']);
		}

		$eSubscriptionRequestChange = $eSubscription['eSubscriptionRequestChange'];

		$consequences = ($eSubscriptionRequestChange->notEmpty() and $eSubscriptionRequestChange['change'] !== [] and $eSubscriptionRequestChange['eDistributionFirst']->notEmpty()) ? self::getChangeConsequences($eSubscriptionRequestChange, $forOther) : [
			[
				'icon' => 'cash-coin',
				'text' => $calculated
					? ($forOther
						? s("L'adhérent paiera <b>{amount}</b>, soit {calculation}.", $amount)
						: s("Vous vous engagez à payer <b>{amount}</b>, soit {calculation}.", $amount))
					: ($forOther
						? s("L'adhérent paiera <b>{amount}</b>.", $amount)
						: s("Vous vous engagez à payer <b>{amount}</b>.", $amount))
			],
			[
				'icon' => 'calendar-check',
				'text' => ($absent === 0)
					? p("La distribution retenue comptera dans les livraisons du contrat.", "Les <b>{value} distributions retenues</b> compteront dans les livraisons du contrat.", $kept)
					: s("Les <b>{value} livraisons payées</b> compteront dans les livraisons du contrat, dont {other}.", [
						'value' => $kept + $absent,
						'other' => p("une livrée à une autre date", "{value} livrées à une autre date", $absent)
					])
			],
			...($cSubscriptionDistributionAbsent->empty() ? [] : [[
				'icon' => 'calendar-x',
				'text' => self::getSignAbsences($cSubscriptionDistributionAbsent, $producer)
			]]),
			[
				'icon' => 'cart-check',
				'text' => $producer
					? (($absent === 0)
						? s("Vous préparerez une livraison à chaque distribution retenue, et la souscription comptera dans les souscriptions du contrat.")
						: s("Vous préparerez les {value} livraisons, et la souscription comptera dans les souscriptions du contrat.", $kept + $absent))
					: (($absent === 0)
						? s("Le producteur préparera une livraison à chaque distribution retenue, et la souscription comptera dans les souscriptions du contrat.")
						: s("Le producteur préparera les {value} livraisons, et la souscription comptera dans les souscriptions du contrat.", $kept + $absent))
			],
			[
				'icon' => 'currency-euro',
				'text' => match($eContract['profile']) {
					Contract::SEASON_BASKET => s("Le prix de la distribution restera figé à <b>{value}</b>.", \util\TextUi::money($eSubscription['amountDistributionShown'])),
					Contract::ORDER_BY_DATE => s("Le prix de chaque produit restera figé.")
				}
			]
		];

		// Le brouillon d'une invitation à re-souscrire commence à la place libre
		// (`SubscriptionLib::getRenewalShift()`) : les distributions et le montant pesés plus haut sont
		// comptés à partir d'elle.
		if($eSubscription['placeFreeFrom'] !== NULL) {
			array_unshift($consequences, [
				'icon' => 'calendar-event',
				'text' => s("La place est libre à partir du <b>{value}</b>, et la souscription commencera à cette date.", ContractWaitingUi::getDay($eSubscription['placeFreeFrom']))
			]);
		}

		// Un brouillon ne réserve rien (CL-37) : la place se prend à la signature, et c'est le seul
		// chiffre du panneau que le geste change pour les autres adhérents du contrat. Celui d'un
		// changement de formule n'en dit rien quand la nouvelle n'en prend pas plus que l'ancienne.
		if($eSubscription['placesLeftForSign'] !== NULL and $eSubscription['placesForSign'] > 0) {

			$placesLeftAfter = $eSubscription['placesLeftForSign'] - $eSubscription['placesForSign'];

			if($placesLeftAfter === 0) {
				$text = s("Le contrat sera complet, sa dernière place étant prise.");
			} else {
				$text = p("Il restera <b>{value} place</b> sur le contrat.", "Il restera <b>{value} places</b> sur le contrat.", $placesLeftAfter);
			}

			$consequences[] = [
				'icon' => 'people',
				'text' => $text
			];

		}

		// Le référent signe pour l'adhérent sans pouvoir résilier (`canCancel()`) : la phrase nomme alors qui le peut.
		if($forOther === FALSE) {
			$cancel = s("Vous pourrez demander la résiliation au producteur ; elle sort les distributions à venir et laisse les livrées.");
		} else if($eSubscription->canCancel()) {
			$cancel = s("Vous pourrez résilier la souscription ; la résiliation sort les distributions à venir et laisse les livrées.");
		} else {
			$cancel = s("Le producteur ou le bureau de l'AMAP pourra résilier la souscription ; la résiliation sort les distributions à venir et laisse les livrées.");
		}

		// Le second adhérent reste au producteur (`assertUpdateSecond()`) : qui n'a pas le geste lit qui l'a.
		$rest = [
			$producer
				? s("Vous pourrez choisir le second adhérent après la signature.")
				: s("Le producteur pourra choisir le second adhérent après la signature."),
			// Ce qui reste ouvert après la signature suit le profil : une commande par date n'a pas de
			// formule, sa grille se rouvre date par date (`Subscription::acceptUpdateOrder()`). La
			// formule d'un panier de saison se change sur demande au producteur, dans le délai du
			// contrat (`SubscriptionRequest::acceptCreate()`), et un contrat sans délai ne promet rien.
			...match($eContract['profile']) {
				Contract::SEASON_BASKET => ($eContract['changeDelay'] === NULL) ? [] : [$forOther
					? ($producer
						? s("L'adhérent pourra vous demander de changer de produit jusqu'à {value}.", ContractUi::getChangeDistribution($eSubscription['changeRank']))
						: s("L'adhérent pourra demander au producteur de changer de produit jusqu'à {value}.", ContractUi::getChangeDistribution($eSubscription['changeRank'])))
					: s("Vous pourrez demander au producteur de changer de produit jusqu'à {value}.", ContractUi::getChangeDistribution($eSubscription['changeRank']))
				],
				Contract::ORDER_BY_DATE => [s("Les quantités de chaque distribution restent modifiables jusqu'à la fermeture de ses commandes.")]
			},
			$cancel
		];

		$h = $form->openAjax('/amap/subscription:doSign');

			$h .= $form->hidden('id', $eSubscription);

			// Le brouillon peut partir pendant que le panneau reste ouvert, et la demande retirée ne le
			// désigne plus : postée, elle fait dire le retrait au lieu du 404 (page `doSign`).
			if($eSubscriptionRequestChange->notEmpty()) {
				$h .= $form->hidden('request', $eSubscriptionRequestChange);
			}

			// Seule la page entière nomme la fiche où mener après la signature : le panneau ne poste rien,
			// et la réponse recharge l'écran dessous.
			if($eSubscription['origin'] !== NULL) {
				$h .= $form->hidden('origin', $eSubscription['origin']);
			}

			if($eSubscription['eCustomerOrigin']->notEmpty()) {
				$h .= $form->hidden('customer', $eSubscription['eCustomerOrigin']);
			}

			// Le début que le panneau annonce, que la signature d'un renouvellement compare à la place
			// libre (`Subscription::startAt.placeMoved`).
			if($eSubscription['renewedFrom']->notEmpty()) {
				$h .= $form->hidden('startAt', $eSubscription['startAt']);
			}

			$h .= \main\DesignUi::getWeigh('info', 'pen', NULL, NULL, $consequences, $rest, NULL);

			// L'adhérent lit comment sa cagnotte se règle ; qui signe pour lui le sait. Le brouillon d'un
			// accord dit à la place ce que le changement fait (`getChangeConsequences()`).
			if(
				$eSubscriptionRequestChange->empty() and
				$eSubscription['paymentModeEffective'] === Contract::WALLET and
				$forOther === FALSE
			) {
				$h .= '<p>'.self::getPaymentModeForCustomer(Contract::WALLET, NULL, $eContract['walletOnline']).'</p>';
			}

			if($eContract['conditions'] !== NULL) {
				$h .= '<div class="util-block util-block-inside mt-1">';
					$h .= '<p><b>'.s("Conditions particulières du contrat").'</b></p>';
					$h .= new \editor\EditorUi()->value($eContract['conditions']);
				$h .= '</div>';
			}

			if($eContract->hasConditions()) {
				$h .= $form->dynamicGroup($eSubscription, 'acceptConditions');
			}

			if($eSubscription['hasCharter']) {
				$h .= $form->dynamicGroup($eSubscription, 'acceptCharter');
			}

			if($forOther) {
				$submit = s("Signer pour l'adhérent");
			} else if($eSubscriptionRequestChange->notEmpty()) {
				$submit = s("Je m'engage");
			} else {
				$submit = s("Signer ma souscription");
			}

			// Le refus d'une place qui a bougé (`startAt.placeMoved`) se rattache au bouton, et y reste
			// jusqu'au geste suivant. Le rattachement entoure le bouton et non le groupe, dont la colonne
			// de libellé vide recevrait le message.
			$h .= $form->group(content: '<div data-wrapper="startAt">'.$form->submit($submit).'</div>');

		$h .= $form->close();

		return new \Panel(
			id: 'panel-subscription-sign',
			title: $title,
			subTitle: $subTitle,
			body: $h
		);

	}

	/**
	 * Le même refus en une ligne, sous le badge du brouillon dans la grille des adhérents du contrat.
	 * Le brouillon d'un changement de formule compte les places que la nouvelle ajoute.
	 */
	public static function getSignPlacesShort(Subscription $eSubscription): string {

		$eSubscription->expects(['placesLeftForSign', 'placesForSign', 'placesForSignAdded']);

		$placesLeft = $eSubscription['placesLeftForSign'];
		$places = $eSubscription['placesForSign'];

		if($placesLeft <= 0) {
			return s("Plus aucune place libre");
		}

		return $eSubscription['placesForSignAdded']
			? p("{places} places de plus pour {value} restante", "{places} places de plus pour {value} restantes", $placesLeft, ['places' => $places])
			: p("{places} places pour {value} restante", "{places} places pour {value} restantes", $placesLeft, ['places' => $places]);

	}

	/**
	 * Pourquoi le brouillon ne se signe pas quand il prend plus de places qu'il n'en reste
	 * (`Subscription::acceptSignPlaces()`), et qui peut y remédier : le producteur et le bureau
	 * ramènent la formule au nombre de places par « Changer de produit », que l'adhérent n'a pas. Un
	 * contrat sans place libre n'a rien à ramener, et le brouillon d'un changement de formule non
	 * plus : son produit est celui que le producteur a accepté.
	 *
	 * Le panneau, la page de l'invitation à re-souscrire et le corps de la fiche le disent pareil.
	 */
	protected static function getSignPlacesText(Subscription $eSubscription): string {

		$eSubscription->expects(['placesLeftForSign', 'placesForSign', 'placesForSignAdded']);

		$placesLeft = $eSubscription['placesLeftForSign'];
		$places = $eSubscription['placesForSign'];

		if($placesLeft <= 0) {
			return '<p>'.s("Ce contrat n'a plus de place libre, vous ne pouvez pas signer ce brouillon.").'</p>';
		}

		// Seul le brouillon d'un changement de formule compte des places en plus (`fillPlacesForSign()`).
		if($eSubscription['placesForSignAdded']) {
			return '<p>'.p("Il ne reste qu'une place sur ce contrat, et le nouveau produit en prend {places} de plus. Vous ne pourriez pas le signer.", "Il ne reste que {value} places sur ce contrat, et le nouveau produit en prend {places} de plus. Vous ne pourriez pas le signer.", $placesLeft, ['places' => $places]).'</p>';
		}

		$h = '<p>'.p("Il ne reste qu'une place sur ce contrat, et ce brouillon en prend {places}.", "Il ne reste que {value} places sur ce contrat, et ce brouillon en prend {places}.", $placesLeft, ['places' => $places]).'</p>';

		// « Changer de produit » pose l'état et le droit (`doUpdateProduct`), et un brouillon n'a aucune
		// livrée : le geste se nomme à qui l'a, sinon on dit qui l'a, et rien quand l'état le ferme à
		// tous (contrat archivé, producteur qui a quitté l'AMAP).
		if($eSubscription->acceptUpdateProduct(0)) {

			$h .= '<p>'.($eSubscription->canUpdateProduct()
				? p("Ramenez ce brouillon à une part pour pouvoir le signer.", "Ramenez ce brouillon à {value} parts pour pouvoir le signer.", $placesLeft)
				: p("Le producteur ou le bureau peut ramener ce brouillon à une part pour permettre sa signature.", "Le producteur ou le bureau peut ramener ce brouillon à {value} parts pour permettre sa signature.", $placesLeft)
			).'</p>';

		}

		return $h;

	}

	/**
	 * Pourquoi le brouillon ne se signe pas quand la place ne se libère qu'après sa première
	 * distribution, et le geste qui en repart : la suppression du brouillon que la roue de la fiche
	 * offre déjà, puis une nouvelle inscription, que `prepareStart()` fait commencer à la place libre.
	 * Celui qui peut supprimer le trouve ici ; aux autres, le panneau nomme qui le peut.
	 */
	protected static function getSignFreeFrom(Subscription $eSubscription, string $placeFreeFrom): string {
		return '<div class="util-block-info">'.self::getSignFreeFromText($eSubscription, $placeFreeFrom).'</div>';
	}

	/**
	 * Les phrases de `getSignFreeFrom()`, que la page de l'invitation à re-souscrire pose dans la carte
	 * de l'engagement : son brouillon se signe par la même action, refusée pour la même raison.
	 */
	protected static function getSignFreeFromText(Subscription $eSubscription, string $placeFreeFrom): string {

		$day = ContractWaitingUi::getDay($placeFreeFrom);

		$h = '<p>'.s("La place n'est libre qu'à partir du <b>{value}</b>, et ce brouillon garde des distributions d'avant. Vous ne pourriez pas le signer.", $day).'</p>';

		if($eSubscription['forOther'] and $eSubscription->assertDelete()) {
			$h .= '<p>'.s("Supprimez ce brouillon puis inscrivez de nouveau l'adhérent, son inscription commencera au {value}.", $day).'</p>';
			$h .= '<a data-ajax="/amap/subscription:doDelete" post-id="'.$eSubscription['id'].'" data-confirm="'.s("Supprimer cette souscription en brouillon ?").'" class="btn btn-outline-primary">'.s("Supprimer ce brouillon").'</a>';
		} else {
			$h .= '<p class="mb-0">'.s("Le producteur peut supprimer ce brouillon, pour une nouvelle inscription à partir de cette date.").'</p>';
		}

		return $h;

	}

	/**
	 * Pourquoi le brouillon ne se signe plus chez qui le lit, quelles que soient ses dates
	 * (`Subscription::getSignClosed()`) : le collectif fermé, ou les souscriptions closes. L'adhérent
	 * dont le producteur inscrit encore, dans son délai de gestion (`Subscription::isSubscriptionOpen()`),
	 * lit jusqu'à quand, comme sur le refus de souscrire (`getRefused()`). Sinon, plus personne ne signe,
	 * et la phrase s'arrête au contrat.
	 */
	protected static function getSignClosedText(Subscription $eSubscription, bool $forProducer): string {

		$eSubscription->expects(['signClosed', 'contract' => ['subscriptionDelay']]);

		$h = match($eSubscription['signClosed']) {
			SubscriptionLib::REFUSED_COLLECTIVE_CLOSED => $forProducer
				? s("Cette souscription n'est pas signée, et ce contrat ne prend plus de souscription depuis la fermeture de l'AMAP.")
				: s("Votre souscription n'est pas signée, et ce contrat ne prend plus de souscription depuis la fermeture de l'AMAP."),
			SubscriptionLib::REFUSED_SUBSCRIPTION_CLOSED => $forProducer
				? s("Cette souscription n'est pas signée, et ce contrat ne prend plus de souscription.")
				: s("Votre souscription n'est pas signée, et ce contrat ne prend plus de souscription.")
		};

		if(
			$eSubscription['signClosed'] === SubscriptionLib::REFUSED_SUBSCRIPTION_CLOSED and
			$eSubscription->isSubscriptionOpen(TRUE)
		) {
			$h .= ' '.s("Le producteur peut encore vous inscrire jusqu'au {value}.", \util\DateUi::numeric($eSubscription->getSubscriptionDeadline($eSubscription['contract']['subscriptionDelay']), \util\DateUi::DATE));
		}

		return $h;

	}

	/**
	 * Pourquoi le brouillon dont toutes les dates retenues sont passées ne se signe plus
	 * (`SubscriptionLib::getSignedFrom()`), sur un contrat qui prend encore la souscription de qui
	 * lit (`Subscription::getSignClosed()`, que la fiche dit avant). Une commande par date se reprend
	 * sur sa grille (`Subscription::assertUpdateOrder()`) : une case remplie sur une date à venir la
	 * retient, et la signature redevient possible ; la phrase « plus rien à signer » serait donc
	 * fausse. Un panier de saison repart d'une nouvelle inscription, après la suppression du brouillon,
	 * qui tient le contrat tant qu'il court (`SubscriptionLib::getHeldByContracts()`).
	 *
	 * Celui qui a le geste le trouve ici. Les autres, le bureau et le référent, lisent qui l'a, sur la
	 * fenêtre des souscriptions et non sur leur compte : le producteur et l'adhérent tant qu'elles sont
	 * ouvertes, le producteur seul pendant son délai de gestion (`Subscription::isSubscriptionOpen()`).
	 */
	protected static function getSignPassedText(Subscription $eSubscription, bool $forProducer): string {

		$eSubscription->expects(['forOther', 'contract' => ['profile']]);

		$member = $eSubscription->isSubscriptionOpen(FALSE);

		if($eSubscription['contract']['profile'] === Contract::ORDER_BY_DATE) {

			$h = '<p>'.($forProducer
				? s("Toutes les distributions que retient cette souscription sont passées.")
				: s("Toutes les distributions que retient votre souscription sont passées.")
			).'</p>';

			if($eSubscription->assertUpdateOrder()) {
				$h .= '<p class="mb-0">'.s("Ajoutez une commande sur une distribution à venir pour pouvoir la signer.").'</p>';
			} else {
				$h .= '<p class="mb-0">'.($member
					? s("Le producteur ou l'adhérent peut ajouter une commande sur une distribution à venir, et la signature redevient possible.")
					: s("Le producteur peut ajouter une commande sur une distribution à venir, et la signature redevient possible.")
				).'</p>';
			}

			return $h;

		}

		$h = '<p>'.($forProducer
			? s("Toutes les distributions que retient cette souscription sont passées, il n'y a plus rien à signer.")
			: s("Toutes les distributions que retient votre souscription sont passées, il n'y a plus rien à signer.")
		).'</p>';

		if($eSubscription->assertDelete()) {

			$h .= '<p>'.($eSubscription['forOther']
				? s("Supprimez ce brouillon puis inscrivez de nouveau l'adhérent sur les distributions à venir.")
				: s("Supprimez ce brouillon puis inscrivez-vous de nouveau sur les distributions à venir.")
			).'</p>';
			$h .= '<a data-ajax="/amap/subscription:doDelete" post-id="'.$eSubscription['id'].'" data-confirm="'.s("Supprimer cette souscription en brouillon ?").'" class="btn btn-outline-primary">'.s("Supprimer ce brouillon").'</a>';

		} else {
			$h .= '<p class="mb-0">'.($member
				? s("Le producteur ou l'adhérent peut supprimer ce brouillon, pour une nouvelle inscription sur les distributions à venir.")
				: s("Le producteur peut supprimer ce brouillon, pour une nouvelle inscription sur les distributions à venir.")
			).'</p>';
		}

		return $h;

	}

	/**
	 * Ce que pèse la signature d'un changement de formule accepté, à la place de l'engagement d'une
	 * souscription neuve : la formule qui remplace l'ancienne et d'où, puis la saison avant et après,
	 * comptée sur les dates déjà servies par l'ancienne et celles que la nouvelle servira.
	 */
	protected static function getChangeConsequences(SubscriptionRequest $eSubscriptionRequest, bool $forOther): array {

		$change = $eSubscriptionRequest['change'];

		$values = [
			'product' => encode($eSubscriptionRequest['product']['name']),
			'current' => encode($eSubscriptionRequest['subscription']['product']['name']),
			'date' => SubscriptionRequestUi::getDistributionDate($eSubscriptionRequest['eDistributionFirst']),
			'amount' => \util\TextUi::money($change['amountDistribution'])
		];

		return [
			[
				'icon' => 'arrow-left-right',
				'text' => s("La formule {product} remplacera {current} à partir du {date}, à <b>{amount}</b> la distribution.", $values)
			],
			[
				'icon' => 'cash-coin',
				'text' => s("Le montant du contrat passera de {before} à <b>{after}</b>.", ['before' => \util\TextUi::money($eSubscriptionRequest['amountSeasonCurrent']), 'after' => \util\TextUi::money($change['amountSeason'])])
			],
			[
				'icon' => 'cart-check',
				'text' => $forOther
					? s("L'ancienne souscription prendra fin la veille, et la nouvelle portera les livraisons suivantes à sa place.")
					: s("Votre ancienne souscription s'arrêtera la veille, et la nouvelle portera vos distributions suivantes à sa place.")
			]
		];

	}

	/**
	 * Résilier : la dernière distribution prise, et le motif.
	 *
	 * Le choix porte sur une date du contrat et non sur une date libre : la résiliation sort les
	 * dates qui la dépassent, donc une date hors calendrier n'en sortirait ni plus ni moins qu'une
	 * date du calendrier, mais laisserait la période de la souscription tomber entre deux
	 * distributions.
	 *
	 * « Aucune distribution » vient en tête tant que la souscription n'a rien livré : sa valeur est la
	 * veille du début (`Subscription::getEndAtEmpty()`), qui sort toutes les dates.
	 *
	 * Aucune date n'est cochée d'avance : la fin de la souscription, que le panneau proposerait à défaut,
	 * ne retire aucune distribution, donc la résiliation laisserait l'AMAP servir jusqu'à elle.
	 */
	public function cancel(Subscription $eSubscription, \Collection $cDistribution): \Panel {

		$form = new \util\FormUi();

		$values = [];

		if($eSubscription['hasDelivered'] === FALSE) {
			$values[$eSubscription->getEndAtEmpty()] = s("Aucune distribution");
		}

		foreach($cDistribution as $eDistribution) {
			$values[$eDistribution['shopDate']['deliveryDate']] = \util\DateUi::textual($eDistribution['shopDate']['deliveryDate'], \util\DateUi::DATE);
		}

		$h = $form->openAjax('/amap/subscription:doCancel');

			$h .= $form->hidden('id', $eSubscription);

			$h .= $form->group(s("Dernière distribution prise"), $form->select('endAt', $values, NULL), ['data-wrapper' => 'endAt']);

			$h .= $form->group(s("Motif"), $form->text('canceledReason', NULL, ['placeholder' => s("Facultatif")]), ['data-wrapper' => 'canceledReason']);

			$h .= self::getSideFields($form, $eSubscription, 'canceledBy', s("Un e-mail prévient {value} de la résiliation.", encode($eSubscription['contract']['producer']['producer']['name'])));

			if($eSubscription['eSubscriptionRequestChange']->notEmpty()) {
				$h .= '<div class="util-block-info">'.self::getCancelChange($eSubscription).'</div>';
			}

			$h .= $form->group(content: $form->submit(s("Résilier"), ['class' => 'btn btn-danger']));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-subscription-cancel',
			title: s("Résilier la souscription"),
			subTitle: encode($eSubscription['customer']->getName()),
			body: $h
		);

	}

	/**
	 * Le changement accepté que la résiliation retirera, nommé par le prénom de l'adhérent, ou par son
	 * nom de famille pour une fiche sans prénom, comme l'invitation d'un référent
	 * (`ReferentUi`), et par le produit demandé. L'accord n'est attribué à personne : le panneau sert
	 * le producteur comme le bureau.
	 */
	private static function getCancelChange(Subscription $eSubscription): string {

		$eCustomer = $eSubscription['customer'];

		return s("Le passage de {customer} à {product}, pas encore signé, disparait aussi.", [
			'customer' => encode($eCustomer['firstName'] ?? $eCustomer['lastName']),
			'product' => encode($eSubscription['eSubscriptionRequestChange']['product']['name'])
		]);

	}

	/**
	 * La page d'une invitation à re-souscrire, où mène l'e-mail : les cartes du formulaire de
	 * souscription (`getSubscribeForm()`), remplies de ce que le brouillon a repris de la saison
	 * précédente. L'adhésion n'a sa carte que lorsqu'elle ne couvre pas le contrat, et « Je m'engage »
	 * la renouvelle en signant (`SubscriptionLib::sign()`), par la même action que le panneau.
	 *
	 * La formule ne se change pas ici : changer le produit d'un brouillon refait le prix de chacune de
	 * ses distributions, geste qui reste au producteur.
	 *
	 * `$placeFreeFrom` est posé quand la signature sera refusée parce que le brouillon garde des
	 * distributions d'avant la place libre (`SubscriptionLib::getPlaceFreeFromRefused()`) : la carte
	 * de l'engagement le dit à la place des cases, comme le panneau de signature, et la page ne
	 * propose pas de s'engager. Un brouillon qui prend plus de places qu'il n'en reste ne s'engage pas
	 * non plus (`Subscription::acceptSignPlaces()`).
	 */
	public function getRenewal(Subscription $eSubscription, array $counts, ?string $placeFreeFrom = NULL): string {

		$eContract = $eSubscription['contract'];
		$eMembership = $eSubscription['eMembershipRenewal'];

		// Qui signe à la place de l'adhérent lit les cartes à la troisième personne, comme sur le
		// formulaire de souscription (`getSubscribeForm()`).
		$forOther = $eSubscription['forOther'];

		// Seul l'adhérent renouvelle son adhésion en signant (`SubscriptionLib::sign()`) : qui signe
		// pour lui n'a ni la case de l'engagement ni l'envoi.
		$membershipForOther = ($eMembership->notEmpty() and $forOther);

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/subscription:doSign', ['id' => 'subscription-renewal']);

			$h .= $form->hidden('id', $eSubscription);
			// Le début que la page annonce, que la signature compare à la place libre
			// (`Subscription::startAt.placeMoved`).
			$h .= $form->hidden('startAt', $eSubscription['startAt']);

			$sections = [];

			if($eMembership->notEmpty()) {
				$sections[] = [
					'title' => $forOther ? s("L'adhésion") : s("Mon adhésion"),
					'content' => $forOther
						? '<p>'.s("L'adhésion de cet adhérent ne couvre pas ce contrat. Il la renouvelle lui-même en signant, ou le bureau de {value} l'enregistre.", encode($eMembership['amap']['name'])).'</p>'
						: MembershipUi::getRenewalChoice($form, $eMembership)
				];
			}

			$sections[] = [
				'title' => match($eContract['profile']) {
					Contract::SEASON_BASKET => $forOther ? s("La formule") : s("Ma formule"),
					Contract::ORDER_BY_DATE => $forOther ? s("Les produits") : s("Mes produits")
				},
				'content' => '<p>'.match($eContract['profile']) {
					Contract::SEASON_BASKET => s("{formula}, {price} la distribution, comme l'an dernier.", [
						'formula' => self::getFormula($eSubscription),
						'price' => \util\TextUi::money($eSubscription['amountDistributionShown'])
					]),
					Contract::ORDER_BY_DATE => $forOther
						? s("La dernière commande de l'adhérent l'an dernier, reprise à chaque date.")
						: s("Votre dernière commande de l'an dernier, reprise à chaque date.")
				}.'</p>'
			];

			$payment = '';

			// Le brouillon commence à la place libre (`SubscriptionLib::getRenewalShift()`) : les
			// distributions et le montant qui suivent sont comptés à partir d'elle.
			if($eSubscription['placeFreeFrom'] !== NULL) {
				$payment .= '<p>'.($forOther
					? s("La place est libre à partir du {value}, et la souscription commencera à cette date.", ContractWaitingUi::getDay($eSubscription['placeFreeFrom']))
					: s("La place est libre à partir du {value}, et votre souscription commencera à cette date.", ContractWaitingUi::getDay($eSubscription['placeFreeFrom']))
				).'</p>';
			}

			$payment .= '<p>'.s("{distributions}, soit <b>{amount}</b>.", [
				'distributions' => p("{value} distribution", "{value} distributions", $counts[SubscriptionDistribution::KEPT]),
				'amount' => \util\TextUi::money($eSubscription['amountShown'])
			]).'</p>';

			// Le mode du contrat, qui signe pour l'adhérent le connaît, comme sur le formulaire de
			// souscription.
			if($forOther === FALSE) {
				$payment .= '<p>'.self::getPaymentModeForCustomer($eContract['paymentMode'], $eContract['invoicing'], $eContract['walletOnline']).'</p>';
			}

			$sections[] = [
				'title' => $forOther ? s("Les distributions et le règlement") : s("Mes distributions et mon règlement"),
				'content' => $payment
			];

			// Trop peu de places et une place libre trop tard pour ce brouillon ferment tous deux la
			// signature : ni case, ni bouton, et l'adhérent qui a décliné ne lit pas qu'il peut signer.
			$placesRefused = ($eSubscription->acceptSignPlaces() === FALSE);
			$signRefused = ($placesRefused or $placeFreeFrom !== NULL);

			if($placesRefused) {
				$engagement = self::getSignPlacesText($eSubscription);
			} else if($placeFreeFrom !== NULL) {
				$engagement = self::getSignFreeFromText($eSubscription, $placeFreeFrom);
			} else if($membershipForOther) {
				$engagement = '';
			} else {

				$engagement = self::getConditions($eContract);

				if($eContract->hasConditions()) {
					$engagement .= $form->dynamicGroup($eSubscription, 'acceptConditions');
				}

				if($eSubscription['hasCharter']) {
					$engagement .= $form->dynamicGroup($eSubscription, 'acceptCharter');
				}

			}

			if($eSubscription['declinedAt'] !== NULL) {

				$declinedAt = \util\DateUi::numeric($eSubscription['declinedAt'], \util\DateUi::DATE);

				if($forOther) {
					$declined = $signRefused
						? s("L'adhérent a répondu le {value} qu'il ne reprenait pas.", $declinedAt)
						: s("L'adhérent a répondu le {value} qu'il ne reprenait pas, et il peut encore signer.", $declinedAt);
				} else {
					$declined = $signRefused
						? s("Vous avez répondu le {value} que vous ne repreniez pas.", $declinedAt)
						: s("Vous avez répondu le {value} que vous ne repreniez pas, et vous pouvez encore signer.", $declinedAt);
				}

				$engagement .= '<p class="color-muted">'.$declined.'</p>';

			}

			if($engagement !== '') {
				$sections[] = [
					'title' => $forOther ? s("L'engagement") : s("Mon engagement"),
					'content' => $engagement
				];
			}

			// Numérotées ici et non en dur comme sur le formulaire de souscription : la carte de
			// l'adhésion n'est là que quand l'adhésion se renouvelle, et décale les suivantes.
			foreach($sections as $position => $section) {
				$sections[$position]['title'] = s("{position}. {title}", ['position' => $position + 1, 'title' => $section['title']]);
			}

			$h .= $form->cards($sections);

			if($signRefused or $membershipForOther) {
				$buttons = '';
			} else {
				$buttons = $form->submit($forOther ? s("Signer pour l'adhérent") : s("Je m'engage"));
			}

			if($eSubscription->acceptDeclineRenewal()) {
				$buttons .= '<a data-ajax="/amap/subscription:doDeclineRenewal" post-id="'.$eSubscription['id'].'" data-confirm="'.($forOther ? s("L'adhérent ne reprend pas ce contrat ?") : s("Vous ne reprenez pas ce contrat ?")).'" class="btn btn-outline-primary">'.($forOther ? s("L'adhérent ne reprend pas") : s("Je ne reprends pas")).'</a>';
			}

			// Le refus d'une place qui a bougé (`startAt.placeMoved`) se rattache aux boutons, et y reste
			// jusqu'au geste suivant.
			if($buttons !== '') {
				$h .= '<div data-wrapper="startAt"><div class="flex-buttons">'.$buttons.'</div></div>';
			}

		$h .= $form->close();

		return $h;

	}

	/**
	 * La fiche d'un brouillon que le collectif fermé ne laisse plus signer, où mène encore l'invitation
	 * à re-souscrire reçue avant la fermeture.
	 */
	public function getDraftClosed(\structure\Structure $eStructureAmap): string {
		return self::getRefusedBlock($eStructureAmap, self::getCollectiveClosedTitle(), self::getCollectiveClosedText());
	}

	/** Les conditions particulières, lues avant de cocher qu'on les accepte. */
	protected static function getConditions(Contract $eContract): string {

		if($eContract['conditions'] === NULL) {
			return '';
		}

		$h = '<div class="util-block util-block-inside">';
			$h .= '<p><b>'.s("Conditions particulières du contrat").'</b></p>';
			$h .= new \editor\EditorUi()->value($eContract['conditions']);
		$h .= '</div>';

		return $h;

	}

	/* ------------------------------------------------------------------ la souscription de l'adhérent */

	/**
	 * La tête de l'écran de l'adhérent : le contrat et son état. Ce qu'il a signé ouvre le corps
	 * (`getMemberRecord()`), comme sur toute fiche d'un groupe.
	 *
	 * Le corps est celui du producteur, `get()`, parce que c'est le même engagement lu par deux
	 * personnes ; seule la barre diffère. La signature y reste en vue, et les autres gestes se rangent
	 * dans la roue, comme sur la fiche du producteur (`getMemberGear()`), sauf l'invitation au partage,
	 * qui se lit avec le panier qu'elle partage (`getMemberRecord()`).
	 */
	public function getSubscriptionHeader(\structure\Structure $eStructureAmap, Subscription $eSubscription, SubscriptionRequest $eSubscriptionRequest, SubscriptionRequest $eSubscriptionRequestStop, bool $sign = TRUE): string {

		$eContract = $eSubscription['contract'];

		$create = '';

		// Le brouillon d'un changement accepté s'engage par les mots de sa carte et de son panneau.
		// La page d'une invitation à re-souscrire porte sa signature dans son corps (`getRenewal()`).
		if($sign and $eSubscription->assertSign(NULL, $eSubscription['eSubscriptionRequestChange']) and $eSubscription->acceptSignPlaces()) {
			$create = '<a href="'.self::urlSign($eSubscription).'" class="btn btn-secondary">'.\Asset::icon('pen').' '.($eSubscription['eSubscriptionRequestChange']->empty() ? s("Signer ma souscription") : s("Je m'engage")).'</a>';
		}

		return \main\DesignUi::getPageHeader(
			encode($eContract['name']),
			state: self::getStatusBadge($eSubscription),
			back: self::urlContracts($eStructureAmap),
			create: $create,
			settings: self::getMemberGear($eSubscription, $eSubscriptionRequest, $eSubscriptionRequestStop),
			backLabel: HomeUi::getSpaceLabel('contract')
		);

	}

	/**
	 * Ce que l'adhérent a signé, en tête de son écran et de celui qui renouvelle sa souscription :
	 * chez qui, quoi et où. Le montant et les distributions n'y sont pas, les tuiles qui suivent les
	 * portent (`getFigures()`), et le prix d'une distribution non plus quand le calcul sous le montant
	 * le dit (`calculationShown`). Une commande par date se nomme par son profil : ses produits
	 * changent d'une date à l'autre.
	 *
	 * L'invitation d'un second adhérent se pose à côté, et non dans la roue : partager, c'est partager
	 * ce panier-là. Sans elle, la fiche prend toute la largeur, `util-record-side` réservant sinon une
	 * colonne qui resterait vide.
	 */
	public function getMemberRecord(Subscription $eSubscription, SubscriptionInvitation $eSubscriptionInvitation = new SubscriptionInvitation()): string {

		$eContract = $eSubscription['contract'];

		$items = \main\DesignUi::getRecordItem(s("Producteur"), encode($eContract['producer']['producer']['name']));

		$items .= match($eContract['profile']) {
			Contract::SEASON_BASKET => \main\DesignUi::getRecordItem(s("Produit"), self::getFormula($eSubscription)),
			Contract::ORDER_BY_DATE => \main\DesignUi::getRecordItem(ContractUi::p('profile')->label, ContractUi::getProfiles()[Contract::ORDER_BY_DATE])
		};

		if(
			$eContract['profile'] === Contract::SEASON_BASKET and
			$eSubscription['calculationShown'] === FALSE
		) {
			$items .= \main\DesignUi::getRecordItem(s("Prix"), s("{value} par distribution", \util\TextUi::money($eSubscription['amountDistributionShown'])));
		}

		$items .= \main\DesignUi::getRecordItem(s("Point de retrait"), encode($eSubscription['shopPoint']['name']));

		$record = \main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>');

		if($eSubscriptionInvitation->empty() or $eSubscriptionInvitation->assertCreate() === FALSE) {
			return '<div class="mb-2">'.$record.'</div>';
		}

		$h = '<div class="util-record-side mb-2">';
			$h .= $record;
			$h .= '<div class="util-record-actions util-discs">';
				$h .= \main\DesignUi::getDiscLink(s("Inviter un second adhérent"), 'person-plus', ['href' => SubscriptionInvitationUi::urlCreate($eSubscription)]);
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La roue de l'adhérent, sur le modèle de celle du producteur (`getGear()`) : les demandes et le
	 * document, puis sous « Zone de danger » ce qui met fin à l'engagement, l'arrêt pour le titulaire
	 * et le départ du partage pour le second adhérent (arbitrage sur G10-11, piste B).
	 *
	 * Chaque entrée est gardée par la porte de son geste. Le changement de formule arrive vide pour
	 * une commande par date, qui n'a pas de formule. L'arrêt ouvre un panneau qui est sa
	 * confirmation ; le départ écrit au clic, donc il porte `data-confirm`.
	 */
	protected static function getMemberGear(Subscription $eSubscription, SubscriptionRequest $eSubscriptionRequest, SubscriptionRequest $eSubscriptionRequestStop): string {

		$items = '';

		if($eSubscriptionRequest->notEmpty() and $eSubscriptionRequest->assertCreate()) {
			$items .= '<a href="'.SubscriptionRequestUi::urlCreate($eSubscription).'" class="dropdown-item">'.s("Demander à changer de produit").'</a>';
		}

		if($eSubscription->assertEngagement()) {
			$items .= '<a href="'.PdfUi::urlEngagement($eSubscription).'" data-ajax-download data-waiter class="dropdown-item">'.\Asset::icon('file-pdf').' '.s("Mon engagement en PDF").'</a>';
		}

		$danger = '';

		if($eSubscriptionRequestStop->assertCreate()) {
			$danger .= '<a href="'.SubscriptionRequestUi::urlStop($eSubscription).'" class="dropdown-item">'.s("Demander à arrêter ma souscription").'</a>';
		}

		if($eSubscription->assertLeaveShare()) {
			$danger .= '<a data-ajax="/amap/subscription:doLeaveShare" post-id="'.$eSubscription['id'].'" data-confirm="'.s("Quitter le partage ? Vous ne retirerez plus rien sur ce contrat.").'" class="dropdown-item">'.s("Quitter le partage").'</a>';
		}

		if($items === '' and $danger === '') {
			return '';
		}

		if($danger !== '') {
			$items .= '<div class="dropdown-subtitle">'.\Asset::icon('exclamation-circle').'  '.s("Zone de danger").'  '.\Asset::icon('exclamation-circle').'</div>';
			$items .= $danger;
		}

		return \main\DesignUi::getGear($items);

	}

	/* ------------------------------------------------------------------ l'onglet Contrats */

	/**
	 * L'onglet Contrats de Mon espace : le retour d'un envoi en tête, puis ce que l'adhérent tient, ce qui
	 * repart, ce qu'il peut rejoindre et ce qui est terminé (`page/home.p.php`).
	 */
	public function getSpace(\structure\Structure $eStructureAmap, \Collection $cSubscriptionSubscribed, ?string $subscribedFrom, \Collection $cSubscriptionContinued, \Collection $cSubscriptionRunning, \Collection $cSubscriptionOver, \Collection $cContractWaiting, int $contractsRunning, \Collection $cContractOpen, bool $membershipMissing, Configuration $eConfiguration): string {

		$h = $this->getSubscribed($cSubscriptionSubscribed, $subscribedFrom);

		$h .= $this->getContractsNone($cSubscriptionRunning, $cSubscriptionOver, $cContractWaiting, $cContractOpen);
		$h .= $this->getContractsNext($eStructureAmap, $cSubscriptionContinued);
		$h .= $this->getContractsRunning($eStructureAmap, $cSubscriptionRunning, $cContractWaiting, $contractsRunning);

		// La porte « Rejoindre un contrat » de la carte de l'AMAP, au tableau de bord, mène ici.
		$contractsOpen = $this->getContractsOpen($eStructureAmap, $cContractOpen, $membershipMissing, $eConfiguration, $cSubscriptionSubscribed);

		if($contractsOpen !== '') {
			$h .= '<div id="'.self::getContractsOpenId().'">'.$contractsOpen.'</div>';
		}

		$h .= $this->getContractsOver($eStructureAmap, $cSubscriptionOver);

		return $h;

	}

	public static function getContractsOpenId(): string {
		return 'amap-home-contracts-open';
	}

	/**
	 * L'adhérent qui n'a aucun contrat, ni en cours, ni en attente, ni terminé, ni à rejoindre. C'est
	 * alors la première chose que l'onglet Contrats a à lui dire, d'où sa place en tête (`getSpace()`) :
	 * les contrats à rejoindre disent déjà ce qu'il y a à faire, et les terminés ce qui a été fait.
	 */
	public function getContractsNone(\Collection $cSubscriptionRunning, \Collection $cSubscriptionOver, \Collection $cContractWaiting, \Collection $cContractOpen): string {

		if(
			$cSubscriptionRunning->notEmpty() or $cContractWaiting->notEmpty() or
			$cContractOpen->notEmpty() or $cSubscriptionOver->notEmpty()
		) {
			return '';
		}

		return \main\DesignUi::getBlockEmpty(
			s("Vous n'avez souscrit à aucun contrat"),
			s("Vous retrouverez ici les contrats que les producteurs de l'AMAP ouvriront."),
			attributes: ['class' => 'mb-2']
		);

	}

	/**
	 * Les contrats que l'adhérent tient ou attend, sous « En cours » dans l'onglet Contrats (`getSpace()`).
	 *
	 * `util-deck` et non une carte maison, parce que c'est la réponse du produit à « un objet d'une
	 * liste, son état et ses chiffres ». La carte n'a qu'une destination, sa souscription : le bloc
	 * est donc lui-même le lien et porte le chevron, sans aucun bouton dedans, ce que le socle
	 * impose pour cette nature-là (`main/design/ui/Design.u.php`, « un objet qui n'a qu'une
	 * destination n'a pas de bouton »). Le précédent du package est `Home.u.php:42`, qui bascule
	 * entre le bloc cliquable et une bande de portes selon que la carte mène à un endroit ou à deux.
	 */
	public function getContractsRunning(\structure\Structure $eStructureAmap, \Collection $cSubscriptionRunning, \Collection $cContractWaiting, int $contractsRunning): string {

		if($cSubscriptionRunning->empty() and $cContractWaiting->empty()) {
			return '';
		}

		$h = '';

		$h .= \main\DesignUi::getTitle('h2', s("En cours").' '.\main\DesignUi::getCounter($contractsRunning));

		// Une place proposée passe en tête : c'est la seule carte qui a une échéance.
		$h .= '<div class="util-cards util-cards-2 mb-2">';

			foreach($cContractWaiting as $eContractWaiting) {
				if($eContractWaiting->isOfferRunning()) {
					$h .= $this->getContractOfferedCard($eContractWaiting);
				}
			}

			foreach($cSubscriptionRunning as $eSubscription) {
				$h .= $this->getContractCard($eStructureAmap, $eSubscription, FALSE);
			}

			foreach($cContractWaiting as $eContractWaiting) {
				if($eContractWaiting->isOfferRunning() === FALSE) {
					$h .= $this->getContractWaitingCard($eContractWaiting);
				}
			}

		$h .= '</div>';

		return $h;

	}

	/** Les contrats qui ne courent plus, sous « Terminés » dans l'onglet Contrats. */
	public function getContractsOver(\structure\Structure $eStructureAmap, \Collection $cSubscriptionOver): string {

		if($cSubscriptionOver->empty()) {
			return '';
		}

		$h = \main\DesignUi::getTitle('h2', s("Terminés").' '.\main\DesignUi::getCounter($cSubscriptionOver->count()));

		$h .= '<div class="util-cards util-cards-2 mb-2">';

			foreach($cSubscriptionOver as $eSubscription) {
				$h .= $this->getContractCard($eStructureAmap, $eSubscription, TRUE);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un contrat où l'adhérent attend une place, rangé avec ceux qui courent : c'est un contrat qu'il
	 * a choisi, et la carte ouverte du même contrat n'est plus rendue plus bas (`page/subscription.p.php`).
	 *
	 * Pas un lien comme la carte d'une souscription, puisqu'elle porte une porte. « complet » ne
	 * s'écrit que tant que le contrat l'est : une place libérée n'est pas pour autant proposée.
	 */
	protected function getContractWaitingCard(ContractWaiting $eContractWaiting): string {

		$eContract = $eContractWaiting['contract'];

		$h = '<div class="util-deck util-deck-open">';

			$text = encode($eContract['producer']['producer']['name']);
			if($eContract['placesLeft'] !== NULL and $eContract['placesLeft'] <= 0) {
				$text .= ' · '.s("complet");
			}

			$h .= \main\DesignUi::getDeckHead('hourglass-split', 'commercialisation', encode($eContract['name']), $text);

			$h .= '<div class="util-deck-fold">';
				$h .= '<div class="util-deck-row">';
					$h .= '<span class="util-deck-row-name">'.s("Liste d'attente").'</span>';
					$h .= '<span>'.s("{rank}, depuis le {date}", [
						'rank' => ContractWaitingUi::getRank($eContractWaiting),
						'date' => \util\DateUi::numeric($eContractWaiting['listedAt'], \util\DateUi::DATE)
					]).'</span>';
				$h .= '</div>';
			$h .= '</div>';

			$h .= '<div class="util-deck-band util-deck-band-doors util-deck-band-doors-1">';
				$h .= '<a data-ajax="/amap/contractWaiting:doLeave" post-id="'.$eContractWaiting['id'].'" data-confirm="'.s("Quitter la liste d'attente de {value} ? Une nouvelle inscription repartira en dernière position.", encode($eContract['name'])).'" class="btn btn-sm btn-amap-light">'.\Asset::icon('x-lg').' '.s("Quitter la liste").'</a>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La place proposée sur un contrat où l'adhérent attendait. La liste ne rend que les offres qui
	 * courent encore : une offre échue a fait sortir l'adhérent de la liste, et sa carte avec.
	 * `placeFreeFrom` dit, comme l'e-mail de l'offre, la date où la place se libère quand une
	 * résiliée la garde encore.
	 */
	protected function getContractOfferedCard(ContractWaiting $eContractWaiting): string {

		$eContract = $eContractWaiting['contract'];

		$h = '<div class="util-deck util-deck-accent-todo">';

			$h .= \main\DesignUi::getDeckHead('door-open', 'commercialisation', s("Une place est libre pour vous sur {value}", encode($eContract['name'])), [
				($eContractWaiting['placeFreeFrom'] === NULL) ? '' : s("La place est libre à partir du {value}, et votre souscription commencera à cette date.", ContractWaitingUi::getDay($eContractWaiting['placeFreeFrom'])),
				s("Jusqu'au {date}. Sans réponse d'ici là, vous sortez de la liste et la place redevient libre.", ['date' => ContractWaitingUi::getOfferedUntil($eContractWaiting)])
			]);

			$h .= '<div class="util-deck-band util-deck-band-doors util-deck-band-doors-2">';
				$h .= '<a href="'.self::urlSubscribe($eContract['producer']['amap'], $eContract).'" class="btn btn-sm btn-amap-light">'.\Asset::icon('pen').' '.s("M'inscrire").'</a>';
				$h .= '<a data-ajax="/amap/contractWaiting:doDecline" post-id="'.$eContractWaiting['id'].'" data-confirm="'.s("Ne pas prendre la place sur {value} ? Vous sortez de la liste d'attente.", encode($eContract['name'])).'" class="btn btn-sm btn-amap-light">'.\Asset::icon('x-lg').' '.s("Je ne la prends pas").'</a>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les contrats qui repartent, en tête de « Mes contrats » : une ligne par contrat que le producteur a
	 * dupliqué et que l'adhérent avait signé (`SubscriptionLib::getContinuations()`). C'est la sœur de
	 * la place proposée (`getContractOfferedCard()`), et elle en prend l'accent, l'icône ronde et les
	 * portes claires, en pleine largeur parce qu'elle tient plusieurs contrats.
	 *
	 * Une ligne à reprendre porte sa case, cochée d'office. Seule « M'inscrire » suit les cases et mène
	 * au formulaire rempli d'après la saison passée ; « Je ne reprends pas » répond pour toutes les
	 * lignes à reprendre, cochées ou non. Les autres lignes n'ont pas de case : une ligne écartée dit
	 * pourquoi, et une ligne déclinée mène au brouillon, qui se signe encore.
	 */
	public function getContractsNext(\structure\Structure $eStructureAmap, \Collection $cSubscriptionContinued): string {

		if($cSubscriptionContinued->empty()) {
			return '';
		}

		$cSubscriptionReady = $cSubscriptionContinued->find(fn(Subscription $eSubscriptionFrom) => $eSubscriptionFrom['continuation'] === SubscriptionLib::CONTINUATION_READY);
		$declinable = $cSubscriptionReady->find(fn(Subscription $eSubscriptionFrom) => $eSubscriptionFrom['eSubscriptionRenewed']->assertDeclineContinuation())->notEmpty();

		$form = new \util\FormUi();

		$h = $form->open('subscription-continuation');

		$h .= '<div class="util-deck util-deck-accent-todo util-deck-open mb-2">';

			$title = s("Vos contrats repartent");
			$heading = ($cSubscriptionReady->count() > 1)
				? $form->checkbox(NULL, attributes: ['checked' => TRUE, 'data-continuation-all' => TRUE, 'callbackLabel' => fn(string $input) => $input.' '.$title])
				: $title;

			$h .= \main\DesignUi::getDeckHead('arrow-repeat', 'commercialisation', $heading, s("Ces contrats repartent sur de nouvelles dates, et tout reste modifiable avant de signer."));

			$h .= '<div class="util-deck-fold">';

				foreach($cSubscriptionContinued as $contract => $eSubscriptionFrom) {
					$h .= $this->getContractNextRow($eStructureAmap, $form, $contract, $eSubscriptionFrom);
				}

			$h .= '</div>';

			if($cSubscriptionReady->notEmpty()) {

				$doors = $declinable ? 2 : 1;

				$h .= '<div class="util-deck-band util-deck-band-doors util-deck-band-doors-'.$doors.'">';
					$h .= '<a data-ajax-submit="'.self::urlSubscribeSelection($eStructureAmap, []).'" data-ajax-method="get" class="btn btn-sm btn-amap-light" data-continuation-door="1">';
						$h .= \Asset::icon('arrow-repeat').' <span data-continuation-count data-count-none="'.encode(s("M'inscrire")).'" data-count-one="'.encode(s("M'inscrire à {value} contrat", '{value}')).'" data-count-many="'.encode(s("M'inscrire à {value} contrats", '{value}')).'">'.p("M'inscrire à {value} contrat", "M'inscrire à {value} contrats", $cSubscriptionReady->count()).'</span>';
					$h .= '</a>';
					if($declinable) {
						// Toutes les lignes proposées, et jamais les seules cochées : la case ne sert qu'à
						// « M'inscrire », et celui qui décoche un contrat pour ne plus le prendre
						// déclinerait sinon ceux qu'il garde.
						$h .= '<a data-ajax="/amap/subscription:doDeclineContinuation" post-id="'.$eStructureAmap['id'].'" data-confirm="'.s("Ne reprendre aucun de ces contrats ? Vous pourrez encore les signer tant que leurs souscriptions sont ouvertes.").'" class="btn btn-sm btn-amap-light">'.\Asset::icon('x-lg').' '.s("Je ne reprends pas").'</a>';
					}
				$h .= '</div>';

			}

		$h .= '</div>';

		$h .= $form->close();

		return $h;

	}

	protected function getContractNextRow(\structure\Structure $eStructureAmap, \util\FormUi $form, int $contract, Subscription $eSubscriptionFrom): string {

		$eContract = $eSubscriptionFrom['eContractContinued'];
		$producer = encode($eContract['producer']['producer']['name']);

		// Seule une ligne à reprendre a sa case : une case éteinte se lirait comme une option. Les
		// autres gardent la place vide de la case, qui aligne leur nom sur celui des lignes cochables,
		// comme une cellule td-checkbox vide dans une table.
		$h = '<div class="util-deck-row">';

			if($eSubscriptionFrom['continuation'] === SubscriptionLib::CONTINUATION_READY) {

				$eSubscriptionRenewed = $eSubscriptionFrom['eSubscriptionRenewed'];

				$details = [$producer];

				if($eContract['profile'] === Contract::ORDER_BY_DATE) {

					$products = [];

					foreach($eSubscriptionFrom['cSubscriptionDistributionProductRenewed'] as $eSubscriptionDistributionProduct) {
						$products[] = s("{product}&nbsp;×&nbsp;{number}", ['product' => encode($eSubscriptionDistributionProduct['product']['name']), 'number' => \util\TextUi::number($eSubscriptionDistributionProduct['number'], NULL)]);
					}

					$details[] = s("{value} à chaque date", implode(', ', $products));

				} else {

					$formula = ($eSubscriptionRenewed['number'] > 1)
						? s("{product}, {value} parts", ['product' => encode($eSubscriptionFrom['eProductRenewed']['name']), 'value' => \util\TextUi::number($eSubscriptionRenewed['number'], NULL)])
						: encode($eSubscriptionFrom['eProductRenewed']['name']);

					$details[] = $formula.', '.s("{value} la distribution", \util\TextUi::money($eSubscriptionFrom['amountDistributionShownRenewed']));

				}

				$details[] = encode($eSubscriptionFrom['shopPoint']['name']);
				$details[] = p("{value} distribution", "{value} distributions", $eSubscriptionRenewed['cDistributionKept']->count()).' '.ContractUi::getPeriod($eContract);

				if($eSubscriptionFrom['eCustomerSecondRenewed']->notEmpty()) {
					$details[] = s("partagé avec {value}", encode($eSubscriptionFrom['eCustomerSecondRenewed']['name']));
				}

				$details[] = \util\TextUi::money($eSubscriptionFrom['amountShownRenewed']);

				$h .= \main\DesignUi::getCheckbox('label', $form->inputCheckbox('selection[]', $contract, ['checked' => TRUE]));
				$h .= '<div class="util-deck-row-name">'.encode($eContract['name']).'<p class="color-muted">'.implode(' · ', $details).'</p></div>';

			} else if($eSubscriptionFrom['continuation'] === SubscriptionLib::CONTINUATION_DECLINED) {

				$eSubscriptionDeclined = $eSubscriptionFrom['eSubscriptionDeclined'];

				$h .= \main\DesignUi::getCheckbox('div', '');
				$h .= '<div class="util-deck-row-name">'.encode($eContract['name']).'<p class="color-muted">'.s("Vous avez répondu le {value} que vous ne repreniez pas.", \util\DateUi::numeric($eSubscriptionDeclined['declinedAt'], \util\DateUi::DATE)).'</p></div>';
				$h .= '<a href="'.self::urlSubscription($eStructureAmap, $eSubscriptionDeclined).'" class="btn btn-sm btn-outline-primary">'.s("M'inscrire").'</a>';

			} else {

				$h .= \main\DesignUi::getCheckbox('div', '');
				$h .= '<div class="util-deck-row-name"><span class="color-muted">'.encode($eContract['name']).'</span><p class="color-muted">'.$this->getContractNextExcluded($eSubscriptionFrom, $producer).'</p></div>';

			}

		$h .= '</div>';

		return $h;

	}

	/** Pourquoi une ligne de la saison suivante ne se reprend pas telle quelle, dit à l'adhérent. */
	protected function getContractNextExcluded(Subscription $eSubscriptionFrom, string $producer): string {

		if($eSubscriptionFrom['continuation'] === SubscriptionLib::CONTINUATION_UNPUBLISHED) {
			return s("{value} n'a pas encore reconduit ce contrat.", $producer);
		}

		if($eSubscriptionFrom['renewRefusal'] !== NULL) {
			return match($eSubscriptionFrom['renewRefusal']) {
				SubscriptionLib::RENEW_FULL => s("Ce contrat est complet."),
				SubscriptionLib::RENEW_UNDATED => s("Ce contrat n'a plus de distribution à venir.")
			};
		}

		return match($eSubscriptionFrom['renewal']) {
			SubscriptionLib::RENEWAL_PRODUCT => s("Ce contrat ne propose plus {value}.", encode($eSubscriptionFrom['eProductMissing']['name'])),
			SubscriptionLib::RENEWAL_POINT => s("{value} n'est plus un lieu de distribution de ce contrat.", encode($eSubscriptionFrom['shopPoint']['name'])),
			SubscriptionLib::RENEWAL_PREPARING => s("Sa première distribution est déjà en préparation."),
			SubscriptionLib::RENEWAL_CUSTOMER, SubscriptionLib::RENEWAL_REFUSED => s("Vous ne pouvez pas reprendre ce contrat tel quel, souscrivez-y depuis la liste des contrats.")
		};

	}

	/**
	 * Les souscriptions qui courent encore chez un adhérent retiré, avec la carte de « Mes contrats »
	 * qui ne mène nulle part : la page d'une souscription ne s'ouvre plus à lui
	 * (`page/subscription.p.php`), et son état, l'annulation demandée comprise, est sur la carte.
	 */
	public function getContractsRetired(\structure\Structure $eStructureAmap, \Collection $cSubscription): string {

		$h = '<h3>'.s("Mes contrats en cours").'</h3>';

		$h .= '<div class="util-cards util-cards-2 mb-2">';

			foreach($cSubscription as $eSubscription) {
				$h .= $this->getContractCard($eStructureAmap, $eSubscription, FALSE, link: FALSE);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * `$over` est le seau où la page a rangé la carte (`SubscriptionLib::isRunning()`) : une
	 * souscription signée dont la date de fin est passée est finie sans que son statut le dise, et une
	 * résiliée court tant qu'il lui reste une date due.
	 */
	protected function getContractCard(\structure\Structure $eStructureAmap, Subscription $eSubscription, bool $over, bool $link = TRUE): string {

		$eContract = $eSubscription['contract'];

		// La carte qui annonce une prochaine date nomme son lieu, où le panier se retire ; sans date
		// annoncée, elle redit le point posé à la souscription, comme sa fiche.
		$ePoint = $eSubscription['eDistributionNext']->empty() ? $eSubscription['shopPoint'] : $eSubscription['ePointNext'];

		// L'accent se choisit sur les quatre états et non sur le seau des cartes : `cSubscriptionRunning`
		// range le brouillon avec la signée, et le vert de « réussi » tomberait sur le seul état qui
		// demande encore un geste. Une carte finie n'en a aucun, quel que soit son statut, ni une
		// résiliée qui court encore : l'engagement est rompu, le vert le dirait tenu. Le socle teinte la
		// bande d'état avec cet accent.
		$accent = $over ? '' : match($eSubscription['status']) {
			Subscription::DRAFT => ' util-deck-accent-todo',
			Subscription::SIGNED => ' util-deck-accent-success',
			Subscription::CANCELED => ''
		};

		$text = encode($eContract['producer']['producer']['name']);
		$text .= ' · '.encode($ePoint['name']);

		if($eContract['profile'] === Contract::ORDER_BY_DATE) {
			$text .= ' · '.ContractUi::getProfiles()[Contract::ORDER_BY_DATE];
		} else {
			$text .= ' · '.self::getFormula($eSubscription);
			$text .= ', '.s("{value} la distribution", \util\TextUi::money($eSubscription['amountDistributionShown']));
		}

		$figures = '';

		foreach($this->getCardFigures($eSubscription, $over) as [$key, $value, $muted]) {
			$figures .= \main\DesignUi::getDeckFigure($key, $value, $muted);
		}

		$h = $link
			? '<a href="'.self::urlSubscription($eStructureAmap, $eSubscription).'" class="util-deck'.$accent.'">'
			: '<div class="util-deck'.$accent.'">';

			$h .= \main\DesignUi::getDeckHead('file-earmark-text', 'commercialisation', encode($eContract['name']), $text, $link ? 'chevron-right' : '', more: '<div class="util-deck-figures">'.$figures.'</div>');

			$h .= '<div class="util-deck-band util-deck-band-state">'.self::getStatusText($eSubscription).'</div>';

		$h .= $link ? '</a>' : '</div>';

		return $h;

	}

	/**
	 * Les chiffres d'une carte, qui ne sont pas les mêmes aux trois âges d'une souscription.
	 *
	 * Les dates retenues et les absences se comptent sur les dates de la souscription encore dans le
	 * contrat, celles que le montant facture (décidé le 2026-10-03), et le reste se nomme dessous comme
	 * dans la grille de la saison (`getOutsideContract()`), suivi sur la carte en cours des paniers
	 * reportés (`getPostponed()`). Le dénominateur des absences garde le
	 * total signé : une date que le collectif retire ne retire aucune absence à l'adhérent.
	 *
	 * Aucune requête : `fillSubscriptions()` pose les compteurs, `fillDeliveredBySubscriptions()` les
	 * livrées des cartes finies et `getAbsencesAllowed()` dérive le second dénominateur. La prochaine
	 * date comme les deux bouts du jeu retenu sont remplis pour toute la liste en une fois. Chaque chiffre porte une liste de lignes atténuées, vide le plus
	 * souvent.
	 */
	protected function getCardFigures(Subscription $eSubscription, bool $over): array {

		$amount = \util\TextUi::money($eSubscription['amountShown']);

		// Un brouillon a bien ses dates et son montant, mais ce n'est pas ce qu'on vient chercher dans
		// la liste : rien n'est engagé tant qu'il n'est pas signé, et ce qui le fait agir est son
		// échéance.
		if($eSubscription['status'] === Subscription::DRAFT) {

			$figures = [];

			// La période est celle des dates retenues et non celle de la souscription, que `getNew()`
			// fait partir du jour de la saisie en entrée au prorata : la carte datait l'engagement d'un
			// jour où rien n'est livré. Sans date retenue, il n'y a pas de période à annoncer.
			//
			// L'année ne paraît qu'une fois, à la fin de la période : un brouillon se signe pour une
			// saison à venir, et deux dates sans année laissent le lecteur deviner laquelle.
			if($eSubscription['keptStartAt'] !== NULL) {

				// Une seule date retenue se nomme comme telle : une période qui commence et finit le même
				// jour se lit comme une erreur.
				if($eSubscription['keptStartAt'] === $eSubscription['keptEndAt']) {
					$figures[] = [s("Distribution"), \util\DateUi::numeric($eSubscription['keptStartAt'], \util\DateUi::DATE), []];
				} else {
					$figures[] = [s("Période"), s("du {start} au {end}", [
						'start' => \util\DateUi::numeric($eSubscription['keptStartAt'], \util\DateUi::DAY_MONTH),
						'end' => \util\DateUi::numeric($eSubscription['keptEndAt'], \util\DateUi::DATE)
					]), []];
				}

			}

			if($eSubscription['contract']->hasSubscriptionEndAhead()) {
				$figures[] = [s("À signer avant"), \util\DateUi::numeric($eSubscription['contract']['subscriptionEndAt'], \util\DateUi::DATE), []];
			}

			return $figures;

		}

		// Le montant d'une résiliée est ce qui reste dû, comme sur sa fiche et chez le producteur.
		$amountLabel = match($eSubscription['status']) {
			Subscription::SIGNED => s("Montant du contrat"),
			Subscription::CANCELED => s("Montant dû")
		};

		// Les livrées se comptent comme sur la fiche du producteur (`fillDeliveredBySubscriptions()`),
		// en paniers pour une saison et en dates pour une commande par date : une date retenue n'est pas
		// un panier remis, celui d'une absence reportée arrivant sur une autre date.
		if($over) {

			return [
				[
					match($eSubscription['contract']['profile']) {
						Contract::SEASON_BASKET => s("Distributions passées"),
						Contract::ORDER_BY_DATE => s("Dates passées")
					},
					$eSubscription['delivered'],
					self::getOutsideContract($eSubscription, forMember: TRUE)
				],
				[$amountLabel, $amount, []],
				[s("Terminé le"), \util\DateUi::numeric($eSubscription['endAt'], \util\DateUi::DATE), []]
			];

		}

		// Une commande par date ne connaît pas l'absence (`Subscription::acceptAbsent()`), et ses dates
		// retenues n'ont donc pas de total à comparer.
		$figures = match($eSubscription['contract']['profile']) {
			Contract::SEASON_BASKET => [
				// Une souscription dont le contrat a perdu toutes les dates n'a plus de total à rapporter :
				// « 0 sur 0 » s'y lisait comme une erreur, et les lignes du dessous disent où elles sont.
				[s("Distributions retenues"), ($eSubscription['datesInContract'] === 0) ? s("aucune") : s("{value} sur {total}", [
					'value' => $eSubscription['keptInContract'],
					'total' => $eSubscription['datesInContract']
				]), [...self::getOutsideContract($eSubscription, forMember: TRUE), ...self::getPostponed($eSubscription)]],
				[s("Absences"), self::getCardAbsences($eSubscription), ($eSubscription['absencesAllowed'] === 0) ? [] : [self::getAbsenceRule($eSubscription['contract']['absence'])]],
				[$amountLabel, $amount, []]
			],
			Contract::ORDER_BY_DATE => [
				[s("Distributions retenues"), (string)$eSubscription['keptInContract'], self::getOutsideContract($eSubscription, forMember: TRUE)],
				[$amountLabel, $amount, []]
			]
		};

		if($eSubscription['eDistributionNext']->notEmpty()) {
			$figures[] = [s("Prochaine"), \util\DateUi::numeric($eSubscription['eDistributionNext']['shopDate']['deliveryDate'], $eSubscription['eDistributionNext']['withYear'] ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH), []];
		}

		return $figures;

	}

	/**
	 * Sous un contrat qui reporte, une absence retire une date retenue sans retirer son panier : la
	 * carte le dit sous « Distributions retenues », pour que le total ne se lise pas comme un panier perdu.
	 */
	protected static function getPostponed(Subscription $eSubscription): array {

		if(
			$eSubscription['contract']['absence'] !== Contract::POSTPONE or
			$eSubscription['absentInContract'] === 0
		) {
			return [];
		}

		return [p("et {value} distribution reportée", "et {value} distributions reportées", $eSubscription['absentInContract'])];

	}

	protected static function getCardAbsences(Subscription $eSubscription): string {

		if($eSubscription['absencesAllowed'] === NULL) {
			return (string)$eSubscription['absentInContract'];
		}

		if($eSubscription['absencesAllowed'] === 0) {
			return s("aucune possible");
		}

		return self::getAbsencesOutOf($eSubscription['absentInContract'], $eSubscription['absencesAllowed']);

	}

	/** Des noms déjà échappés, en une suite que le dernier ferme par « et ». */
	protected static function getList(array $names): string {

		$last = array_pop($names);

		return ($names === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $names), 'last' => $last]);

	}

	/**
	 * Le retour d'un envoi de plusieurs contrats : ce qui vient d'être souscrit et la première
	 * distribution qui en sera servie, au-dessus des cartes où les souscriptions se lisent.
	 */
	public function getSubscribed(\Collection $cSubscription, ?string $from): string {

		if($cSubscription->empty()) {
			return '';
		}

		$names = [];

		foreach($cSubscription as $eSubscription) {
			$names[] = encode($eSubscription['contract']['name']);
		}

		$contracts = self::getList($names);

		$h = '<div class="util-block-success mb-2">';
			$h .= '<h4>'.p("Votre souscription est enregistrée", "Vos {value} souscriptions sont enregistrées", $cSubscription->count()).'</h4>';
			$h .= '<p>'.(($from === NULL) ? $contracts : s("{contracts}, à partir du {date}.", ['contracts' => $contracts, 'date' => \util\DateUi::textual($from, \util\DateUi::DAY_MONTH)])).'</p>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les contrats ouverts à la souscription, un sachet chacun, qui mène au formulaire de son seul
	 * contrat : on s'inscrit à un contrat à la fois, et à un autre en revenant à la liste (décidé le
	 * 2026-12-07, un clic pour un engagement).
	 *
	 * Sans adhésion valide quand le collectif l'exige, la phrase de la cotisation remplace les gestes,
	 * une fois au-dessus des sachets, puisque c'est la même pour tous les contrats. Les sachets restent
	 * affichés, atténués (`amap-subscription-seed-closed`).
	 */
	public function getContractsOpen(\structure\Structure $eStructureAmap, \Collection $cContractOpen, bool $membershipMissing, Configuration $eConfiguration, \Collection $cSubscriptionSubscribed): string {

		if($cContractOpen->empty()) {
			return '';
		}

		// Au retour d'une souscription, les contrats encore ouverts ne se redéroulent pas sous les
		// cartes qu'on vient de lire : un lien y mène.
		if($cSubscriptionSubscribed->notEmpty()) {

			$h = '<div class="util-mores mb-2">';
				$h .= '<a href="'.self::urlContracts($eStructureAmap).'" class="util-more">'.p("{value} autre contrat est encore ouvert", "{value} autres contrats sont encore ouverts", $cContractOpen->count()).'</a>';
			$h .= '</div>';

			return $h;

		}

		$h = \main\DesignUi::getTitle('h2', s("À rejoindre").' '.\main\DesignUi::getCounter($cContractOpen->count()));

		if($membershipMissing) {
			$h .= '<div class="util-block-todo mb-1">'.self::getMembershipMissing($eStructureAmap, $eConfiguration).'</div>';
		}

		// Trois sachets au plus par rangée à l'ordinateur (décidé le 2026-12-07), ici comme au tableau de bord.
		$h .= '<div class="util-seeds util-seeds-3 util-seeds-plain mb-2">';
			foreach($cContractOpen as $eContract) {
				$h .= $this->getSeed($eStructureAmap, $eContract, $membershipMissing);
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Un contrat ouvert : ce qu'on reçoit et de qui dans la tête, puis le prix d'une distribution, la
	 * période en mois, les formules et leur prix, et le geste. Les places ne se disent que lorsqu'elles
	 * manquent, à trois ou moins, et un contrat complet mène à sa liste d'attente.
	 */
	protected function getSeed(\structure\Structure $eStructureAmap, Contract $eContract, bool $membershipMissing): string {

		$full = ($eContract->hasPlaceLeft() === FALSE);

		if($full) {
			$badge = '<span class="badge badge-neutral">'.s("Complet").'</span>';
		} else if($eContract['placesLeft'] !== NULL and $eContract['placesLeft'] <= self::PLACES_SCARCE) {
			$badge = '<span class="badge badge-info">'.p("Dernière place", "{value} dernières places", $eContract['placesLeft']).'</span>';
		} else {
			$badge = '';
		}

		$h = '<div class="util-seed'.($membershipMissing ? ' amap-subscription-seed-closed' : '').'">';

			$h .= '<div class="util-seed-head">';
				$h .= '<div class="util-seed-name">'.encode($eContract['name']).'</div>';
				$h .= '<div class="util-seed-formula amap-subscription-seed-producer">'.self::getSeedProducer($eContract['producer']['producer']).'</div>';
				$h .= $badge;
			$h .= '</div>';

			$h .= '<div class="util-seed-body">';

				$h .= '<div class="util-seed-cost">';
					if($eContract['profile'] === Contract::ORDER_BY_DATE) {
						$h .= '<span class="util-seed-price">'.s("À la commande").'</span>';
					} else if($eContract['priceFrom'] !== NULL) {
						$price = \util\TextUi::money($eContract['priceFrom']);
						$h .= '<span class="util-seed-price">'.($eContract['priceSeveral'] ? s("dès {value}", $price) : $price).'</span> ';
						$h .= '<span class="util-seed-per">'.s("la distribution").'</span>';
					}
					// La date est celle de la première place qui se libère (`SubscriptionLib::fillPlaceFreeFrom()`).
					if($eContract['placeFreeFrom'] !== NULL) {
						$h .= '<div class="util-annotation">'.p("Place libre à partir du {date}", "Première place libre à partir du {date}", $eContract['placesLeft'], ['date' => ContractWaitingUi::getDay($eContract['placeFreeFrom'])]).'</div>';
					}
				$h .= '</div>';

				$h .= self::getSeedRhythm($eContract);

				// La description du producteur tient lieu de la liste des produits, que le formulaire
				// d'inscription donne en entier : un contrat à cinquante produits ferait cinquante rangées.
				$h .= '<ul class="util-seed-features">';
					if($eContract['description'] !== NULL) {
						$h .= '<li class="util-seed-features-row">';
							$h .= '<span class="util-seed-features-name">'.encode($eContract['description']).'</span>';
						$h .= '</li>';
					} else {
						foreach($eContract['cContractProduct'] as $eContractProduct) {
							$h .= '<li class="util-seed-features-row">';
								$h .= '<span class="util-seed-features-name">'.ContractProductUi::getName($eContractProduct).'</span>';
								$h .= '<span>'.(($eContractProduct['price'] === NULL) ? '' : self::getContractOpenPrice($eContract, $eContractProduct)).'</span>';
							$h .= '</li>';
						}
					}
				$h .= '</ul>';

				// Sans cotisation, aucun geste : la phrase au-dessus des sachets dit ce qui manque.
				if($membershipMissing === FALSE) {
					$h .= $this->getSeedGesture($eStructureAmap, $eContract, $full);
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le producteur dans la tête du sachet : sa vignette quand il a déposé un logo, son nom seul sinon.
	 * L'espace d'un adhérent ne montre jamais le dessin par défaut (`StructureUi::getLogo()`).
	 */
	protected static function getSeedProducer(\structure\Structure $eStructureProducer): string {

		if($eStructureProducer['logo'] === NULL) {
			return encode($eStructureProducer['name']);
		}

		return '<span class="util-vignettes flex-justify-center">'.ProducerUi::getVignette($eStructureProducer, strong: TRUE).'</span>';

	}

	protected function getSeedGesture(\structure\Structure $eStructureAmap, Contract $eContract, bool $full): string {

		if($full) {
			return '<a data-ajax="/amap/contractWaiting:doCreate" post-contract="'.$eContract['id'].'" class="btn btn-outline-primary">'.s("M'inscrire sur la liste d'attente").'</a>';
		}

		return '<a href="'.self::urlSubscribe($eStructureAmap, $eContract).'" class="btn btn-primary">'.s("M'inscrire").'</a>';

	}

	/**
	 * Le rythme du contrat, son nombre de distributions et leurs bornes, sur les dates qui restent à
	 * prendre (`ContractLib::fillDistributionsUpcoming()`), celles que le formulaire engagera. Un
	 * rythme que les dates ne tiennent pas ne se dit pas, et la phrase garde le compte.
	 */
	protected static function getSeedRhythm(Contract $eContract): string {

		if($eContract['distributionsUpcoming'] === 0) {
			return '';
		}

		// Le sachet est étroit et la phrase passe à la ligne : une date ne se coupe pas entre son jour,
		// son mois et son année.
		$day = fn(string $date) => \util\TextUi::nonBreaking(\util\DateUi::textual($date, \util\DateUi::DATE));

		if($eContract['distributionsUpcoming'] === 1) {
			return '<p class="mb-0">'.s("Une distribution le {date}", ['date' => $day($eContract['distributionsFirst'])]).'</p>';
		}

		$values = [
			'n' => $eContract['distributionsUpcoming'],
			'first' => $day($eContract['distributionsFirst']),
			'last' => $day($eContract['distributionsLast'])
		];

		$text = match($eContract['distributionsFrequency']) {
			Producer::W1 => s("Chaque semaine, {n} distributions du {first} au {last}", $values),
			Producer::W2 => s("Une semaine sur deux, {n} distributions du {first} au {last}", $values),
			Producer::M1 => s("Une fois par mois, {n} distributions du {first} au {last}", $values),
			NULL => s("{n} distributions du {first} au {last}", $values)
		};

		return '<p class="mb-0">'.$text.'</p>';

	}

	/** Le nœud d'une section du formulaire de plusieurs contrats que le geste réécrit (`subscription:plannedSelection`). */
	public static function getSelectionId(int $contract, string $part): string {
		return 'subscription-selection-'.$contract.'-'.$part;
	}

	/** La tête du formulaire de plusieurs contrats, qui ramène à « Mes contrats », où ils ont été cochés. */
	public function getSubscribeSelectionHeader(\structure\Structure $eStructureAmap, int $contracts): string {

		return \main\DesignUi::getPageHeader(
			s("M'inscrire à {value} contrats", $contracts),
			context: encode($eStructureAmap['name']),
			back: self::urlContracts($eStructureAmap),
			backLabel: HomeUi::getSpaceLabel('contract')
		);

	}

	/**
	 * Souscrire en un envoi aux contrats qui repartent, cochés dans « Mes contrats »
	 * (`getContractsNext()`) : une section par contrat, dépliée, avec ses conditions, puis un seul
	 * engagement pour tous. Chaque champ d'une section porte l'identifiant
	 * de son contrat (`product[<contrat>]`), et l'envoi est refusé en entier dès qu'une section l'est
	 * (`SubscriptionLib::subscribeSelection()`), son refus posé sous elle.
	 */
	public function getSubscribeSelectionForm(\structure\Structure $eStructureAmap, \Collection $cSubscription, Membership $eMembershipRenewal, array $share): string {

		$contracts = $cSubscription->getKeys();
		$eSubscriptionFirst = $cSubscription->first();

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/subscription:doSubscribeSelection', [
			'id' => 'subscription-selection-form',
			'data-planned' => '/amap/subscription:plannedSelection'
		]);

			$h .= $form->hidden('id', $eStructureAmap);

			$position = 0;

			foreach($cSubscription as $contract => $eSubscription) {
				$h .= $this->getSubscribeSelectionSection($form, $eStructureAmap, $eSubscription, ++$position, array_values(array_diff($contracts, [$contract])));
			}

			$h .= '<div class="util-block mb-2">';

				$h .= '<h3>'.s("Engagement").'</h3>';

				// L'adhésion qui ne couvre pas la saison se renouvelle une fois pour tous les contrats,
				// jusqu'à la date du plus tardif (`SubscriptionLib::getMembershipRenewalBySelection()`).
				if($eMembershipRenewal->notEmpty()) {
					$h .= MembershipUi::getRenewalChoice($form, $eMembershipRenewal);
				}

				$h .= self::getSubscribeSelectionShare($cSubscription->count(), $share);

				// Une case pour les contrats de l'envoi qui portent des conditions, la même que la
				// signature construit (`SubscriptionLib::subscribeSelection()`).
				if($cSubscription->find(fn(Subscription $eSubscription) => $eSubscription['contract']->hasConditions(), limit: 1)->notEmpty()) {

					$h .= $form->dynamicGroup($eSubscriptionFirst, 'acceptConditions', function(\PropertyDescriber $d) {
						$d->field = fn(\util\FormUi $form, Subscription $e) => $form->checkbox('acceptConditions', '1', [
							'checked' => (bool)$e['acceptConditions'],
							'callbackLabel' => fn($input) => $input.'<div>'.s("J'accepte les conditions particulières des contrats").'</div>'
						]);
					});

				}

				if($eSubscriptionFirst['hasCharter']) {
					$h .= $form->dynamicGroup($eSubscriptionFirst, 'acceptCharter');
				}

				$h .= $form->group(content: $form->submit(s("M'inscrire aux {value} contrats", count($contracts)), ['class' => 'btn btn-primary btn-lg']));

			$h .= '</div>';

		$h .= $form->close();

		return $h;

	}

	/**
	 * La section d'un contrat : ses conditions en chiffres dans la tête, puis la formule, les
	 * distributions, le règlement et les conditions particulières, tout déplié. Les dates d'un panier de
	 * saison sont celles que le formulaire d'un seul contrat coche d'office (`getKeptDefault()`), et
	 * qui veut en retirer passe par ce formulaire-là.
	 *
	 * Les refus qui ne tiennent à aucun champ affiché (le contrat complet, la place libre plus tard, la
	 * fiche de l'adhérent) se rattachent à l'ancre de la section, et non au bandeau de la page : c'est
	 * le contrat qui les porte.
	 */
	protected function getSubscribeSelectionSection(\util\FormUi $form, \structure\Structure $eStructureAmap, Subscription $eSubscription, int $position, array $contractsOther): string {

		$eContract = $eSubscription['contract'];
		$contract = $eContract['id'];

		$cDistributionKept = $eSubscription['cDistributionKept'];

		$anchors = ['contract['.$contract.']', 'customer['.$contract.']', 'startAt['.$contract.']', 'shopPoint['.$contract.']'];

		$figures = \main\DesignUi::getDeckFigure(s("Période"), s("du {start} au {end}", [
			'start' => \util\DateUi::numeric($eSubscription['distributionsStartAt'], \util\DateUi::DATE),
			'end' => \util\DateUi::numeric($eSubscription['distributionsEndAt'], \util\DateUi::DATE)
		]));
		$figures .= self::getContractOpenFigures($eContract);
		$figures .= \main\DesignUi::getDeckFigure(s("Montant"), self::getSelectionAmount($contract, $eSubscription['amountShown']));

		$h = '<div class="util-deck util-deck-open mb-2">';

			$h .= \main\DesignUi::getDeckHeadVisual(
				'',
				s("{position}. {title}", ['position' => $position, 'title' => encode($eContract['name'])]),
				encode($eContract['producer']['producer']['name']),
				more: '<div class="util-deck-figures">'.$figures.'</div>',
				after: '<div class="util-deck-doors"><a href="'.self::urlSubscribeSelection($eStructureAmap, $contractsOther).'" class="btn btn-sm btn-light">'.s("Retirer").'</a></div>'
			);

			$h .= '<div class="util-deck-fold">';
				$h .= '<div class="util-deck-content" data-selection-contract="'.$contract.'">';

					$h .= '<div data-wrapper="'.implode(' ', $anchors).'"></div>';
					$h .= $form->hidden('contract['.$contract.']', $eContract);

					$h .= $this->getProrata($eContract, $eSubscription['placeFreeFrom'], $eSubscription['distributionsPast'], $eSubscription['cDistributionRemaining']->count(), $eSubscription['minimum'], FALSE);

					$point = $form->hidden('shopPoint['.$contract.']', $eSubscription['ePointDefault']);

					if($eContract['profile'] === Contract::ORDER_BY_DATE) {

						$h .= '<h4 class="mt-2">'.s("Commandes").'</h4>';
						$h .= $this->getOrderMinimum($eSubscription['minimum'], FALSE);
						$h .= self::getOrderUntil($eSubscription);
						$h .= $this->getOrderGrid($form, $eSubscription['cDistributionRemaining'], $eSubscription['cContractProductOffered'], $eSubscription['order'], $eSubscription['closed'], eSubscription: $eSubscription, contract: $contract);
						$h .= $this->getWithdrawn($eSubscription['cDistributionWithdrawn']);
						$h .= $point;

					} else {

						$h .= $this->getProductField($form, $eSubscription, $contract);
						$h .= $form->dynamicGroup($eSubscription, 'number['.$contract.']');
						$h .= $point;

						// Les refus du nombre de dates et celui des dates que la vente de l'adhérent ne servira
						// plus se lisent au même endroit : ici, aucun geste ne retire l'un sans l'autre.
						$h .= '<h4 class="mt-2">'.s("Distributions").'</h4>';
						$h .= '<div data-wrapper="kept['.$contract.'] dates['.$contract.']">';

							foreach($cDistributionKept as $eDistribution) {
								$h .= $form->hidden('kept['.$contract.'][]', $eDistribution);
							}

							$h .= '<p>'.self::getSelectionKept($cDistributionKept).' <a href="'.self::urlSubscribe($eStructureAmap, $eContract).'">'.s("Choisir mes distributions").'</a></p>';

						$h .= '</div>';
						$h .= $this->getWithdrawn($eSubscription['cDistributionWithdrawn']);

					}

					$h .= '<div class="mt-2">'.$this->getSubscribeRule($eContract, $eSubscription, $this->getPaymentCountChoices($form, $eContract, $eSubscription, $contract), FALSE, $contract).'</div>';

					$h .= self::getConditions($eContract);

				$h .= '</div>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le montant d'une section. Sa valeur brute voyage avec lui pour que chaque geste rapporte au
	 * serveur ceux des autres sections, dont il fait le total de l'envoi (`plannedSelection`).
	 */
	public static function getSelectionAmount(int $contract, ?float $amount): string {
		return '<span id="'.self::getSelectionId($contract, 'amount').'" data-amount="'.($amount === NULL ? '' : $amount).'">'.self::getAmountPlanned($amount).'</span>';
	}

	/** Les distributions qu'un panier de saison retient d'office, de la première à la dernière. */
	protected static function getSelectionKept(\Collection $cDistributionKept): string {

		if($cDistributionKept->empty()) {
			return s("Aucune distribution ne reste à prendre.");
		}

		$dates = [];

		foreach($cDistributionKept as $eDistribution) {
			$dates[] = $eDistribution['shopDate']['deliveryDate'];
		}

		return p("{value} distribution, le {start}.", "{value} distributions, du {start} au {end}.", count($dates), [
			'start' => \util\DateUi::numeric(min($dates), \util\DateUi::DATE),
			'end' => \util\DateUi::numeric(max($dates), \util\DateUi::DATE)
		]);

	}

	/**
	 * Les conditions d'un contrat ouvert que la souscription engage : son minimum et son règlement. Le
	 * contrat porte ce que `SubscriptionLib::fillEngagement()` lui a posé.
	 */
	public static function getContractOpenFigures(Contract $eContract): string {

		$h = \main\DesignUi::getDeckFigure(s("Engagement"), self::getContractOpenEngagement($eContract));
		$h .= \main\DesignUi::getDeckFigure(s("Règlement"), self::getContractOpenPayment($eContract));

		return $h;

	}

	/**
	 * Ce que le contrat demande de retenir, sur les distributions qui restent à prendre : le compte
	 * que le formulaire annoncera à qui l'ouvre aujourd'hui (`SubscriptionLib::fillEngagement()`).
	 * La phrase est celle de la fiche et de la page de souscription (`ContractUi::getEngagement()`,
	 * `ContractUi::getAbsencesEngagement()` sur une saison de paniers), rapportée à ce qui reste. Un
	 * nombre exact qui prend tout ce qui reste ne se rapporte à rien.
	 */
	protected static function getContractOpenEngagement(Contract $eContract): string {

		$upcoming = $eContract['distributionsUpcoming'];

		if($eContract['profile'] === Contract::SEASON_BASKET) {

			$engagement = ContractUi::getAbsencesEngagement($eContract['absencesMin'], $eContract['absencesMax']);

			if($eContract['absencesMin'] === NULL and $eContract['absencesMax'] === NULL) {
				return $engagement;
			}

			return p("{engagement} sur {value} distribution", "{engagement} sur {value} distributions", $upcoming, ['engagement' => $engagement]);

		}

		$minimum = $eContract['distributionsEngaged'];

		$engagement = ContractUi::getEngagement($minimum, NULL);

		if($minimum === NULL) {
			return $engagement;
		}

		return s("{engagement} sur {total}", ['engagement' => $engagement, 'total' => $upcoming]);

	}

	/**
	 * Le règlement en quelques mots, pour une figure : les libellés du réglage sont des options
	 * entières (« par une cagnotte que l'adhérent recharge, débitée à chaque distribution »), trop
	 * longues pour une valeur de carte. Un contrat qui propose de régler en un nombre de fois choisi
	 * dit ces nombres aux mots de la ligne Règlement de sa fiche (`ContractUi::getRulePayment()`) : le
	 * compte de ses échéances serait celui du nombre proposé d'avance, et contredirait la carte que
	 * l'adhérent coche juste en dessous. Un autre contrat qui pose des échéances les compte, celles
	 * qu'une souscription signée aujourd'hui recevrait ; une facture sans échéance dit son rythme.
	 */
	protected static function getContractOpenPayment(Contract $eContract): string {

		$mode = match($eContract['paymentMode']) {
			Contract::SALE => s("à chaque distribution"),
			Contract::WALLET => s("par cagnotte"),
			Contract::INVOICE => s("sur facture"),
			Contract::SCHEDULE => s("avec un échéancier")
		};

		if($eContract->asksPaymentCounts() and $eContract['paymentCounts'] !== NULL) {
			return $mode.', '.ContractUi::getRulePaymentCounts($eContract['paymentCounts']);
		}

		if($eContract['dueDates'] !== []) {
			return p("{mode}, en {value} échéance", "{mode}, en {value} échéances", count($eContract['dueDates']), ['mode' => $mode]);
		}

		if($eContract['paymentMode'] === Contract::INVOICE) {
			return $mode.', '.ContractUi::p('invoicing')->values[$eContract['invoicing']];
		}

		return $mode;

	}

	protected static function getContractOpenPrice(Contract $eContract, ContractProduct $eContractProduct): string {

		return match($eContract['profile']) {
			Contract::SEASON_BASKET => s("{value} la distribution", \util\TextUi::money($eContractProduct['pricePartShown'])),
			Contract::ORDER_BY_DATE => \util\TextUi::money($eContractProduct['price']).\product\UnitUi::getBy($eContractProduct['product']['unit'])
		};

	}

	/**
	 * Le bloc qui remplace « Souscrire » quand l'adhésion manque : ce qui manque, à qui la demander et
	 * quand la cotisation se règle (`getMembershipPayment()`), puis le geste. Le formulaire d'adhésion,
	 * quand l'AMAP l'a ouvert (`membershipRequestOpen`, posé par la page) ; sinon un e-mail au bureau,
	 * dont l'objet nomme l'AMAP.
	 */
	public static function getMembershipMissing(\structure\Structure $eStructureAmap, Configuration $eConfiguration): string {

		$free = (
			$eConfiguration->hasMembershipPrice() and
			$eConfiguration['membershipPriceTo'] === 0.0
		);

		$payment = self::getMembershipPayment($eConfiguration);

		$h = '<div class="util-block-info-text">';
			$h .= '<div class="util-block-info-title">'.($free ? s("Votre adhésion, gratuite, n'est pas encore enregistrée.") : s("Votre adhésion n'est pas encore enregistrée.")).'</div>';
			$h .= '<div class="util-block-info-help">'.s("Demandez-la au bureau de {value} pour souscrire.", encode($eStructureAmap['name'])).($payment === '' ? '' : ' '.$payment).'</div>';
		$h .= '</div>';

		$h .= '<div class="util-block-info-actions">';
			if($eConfiguration['membershipRequestOpen']) {
				$h .= MembershipRequestUi::getRequestLink($eStructureAmap, 'btn');
			} else {
				$h .= '<a href="mailto:'.encode($eStructureAmap['legalEmail']).'?subject='.encode(rawurlencode(s("Adhésion à {value}", $eStructureAmap['name']))).'" class="btn">'.s("Écrire au bureau").'</a>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Quand la cotisation se règle (`membershipPaidOn`), et combien. Le règlement se fait auprès du
	 * bureau, aucun paiement en ligne n'est proposé. Chaque tarif se nomme avec son montant : le client
	 * qui n'a pas encore d'adhésion n'a pas de tarif, et une fourchette ne lui dit pas lequel est le
	 * sien. Une adhésion gratuite n'a rien à régler.
	 */
	public static function getMembershipPayment(Configuration $eConfiguration): string {

		if($eConfiguration->hasMembershipPrice() === FALSE) {

			return match($eConfiguration['membershipPaidOn']) {
				Configuration::DISTRIBUTION => s("Vous réglerez la cotisation à la première distribution."),
				Configuration::ACCEPTED => s("Vous réglerez la cotisation une fois votre demande acceptée.")
			};

		}

		if($eConfiguration['membershipPriceTo'] === 0.0) {
			return '';
		}

		$cMembershipPrice = $eConfiguration['cMembershipPrice'];

		if($cMembershipPrice->count() === 1) {

			$amount = MembershipPriceUi::getAmount($cMembershipPrice->first()['amount']);

			return match($eConfiguration['membershipPaidOn']) {
				Configuration::DISTRIBUTION => s("Vous réglerez la cotisation de {amount} à la première distribution.", ['amount' => $amount]),
				Configuration::ACCEPTED => s("Vous réglerez la cotisation de {amount} une fois votre demande acceptée.", ['amount' => $amount])
			};

		}

		$prices = ConfigurationUi::getMembershipPricesByName($cMembershipPrice);

		return match($eConfiguration['membershipPaidOn']) {
			Configuration::DISTRIBUTION => s("La cotisation dépend de votre tarif ({prices}). Vous la réglerez à la première distribution.", ['prices' => $prices]),
			Configuration::ACCEPTED => s("La cotisation dépend de votre tarif ({prices}). Vous la réglerez une fois votre demande acceptée.", ['prices' => $prices])
		};

	}

	/* ------------------------------------------------------------------ les états */

	/**
	 * `$withProducer` est faux là où l'écran nomme déjà le producteur sur la même carte : la précision
	 * ne garde alors que la date, depuis quand la demande attend.
	 */
	public static function getStatusBadge(Subscription $eSubscription, bool $withProducer = TRUE): string {

		// Une pastille ne passe pas à la ligne : elle porte l'état, et le producteur et la date, dont la
		// longueur ne se borne pas, vont dessous.
		if(self::isCancelWaiting($eSubscription)) {

			$eSubscriptionRequest = $eSubscription['eSubscriptionRequestCancelWaiting'];

			// L'orange est celui des alertes : l'annulation du bureau en est une pour qui la lit, l'arrêt
			// que l'adhérent a demandé lui-même n'en est pas une.
			$h = match($eSubscriptionRequest['type']) {
				SubscriptionRequest::CANCEL => '<span class="badge badge-warning badge-dot">'.s("Annulation demandée").'</span>',
				SubscriptionRequest::STOP => '<span class="badge badge-info badge-dot">'.s("Arrêt demandé").'</span>'
			};
			$values = self::getCancelWaitingValues($eSubscriptionRequest);

			$h .= '<div class="util-annotation">'.($withProducer ? s("à {producer} le {date}", $values) : s("le {date}", $values)).'</div>';

			return $h;

		}

		[$label, $tint] = self::getStatusTone($eSubscription['status']);

		return '<span class="badge '.$tint.' badge-dot">'.$label.'</span>';

	}

	/**
	 * Une souscription signée dont le producteur a refusé l'annulation que le bureau demandait
	 * (`SubscriptionRequestLib::getRefusedCancelBySubscription()`). Le refus clôt la demande, des deux
	 * côtés : un état clos, gris comme une AMAP fermée.
	 */
	public static function getCancelRefusedBadge(): string {
		return '<span class="badge badge-neutral badge-dot">'.s("Annulation refusée").'</span>';
	}

	public static function getStatusText(Subscription $eSubscription): string {

		if(self::isCancelWaiting($eSubscription)) {
			return self::getCancelWaiting($eSubscription['eSubscriptionRequestCancelWaiting']);
		}

		return match($eSubscription['status']) {
			Subscription::SIGNED => s("Signée le {value}", \util\DateUi::numeric($eSubscription['signedAt'], \util\DateUi::DATE)),
			Subscription::CANCELED => s("Résiliée le {value}", \util\DateUi::numeric($eSubscription['canceledAt'], \util\DateUi::DATE)),
			default => self::getStatusTone($eSubscription['status'])[0]
		};

	}

	/**
	 * Une souscription signée dont le retrait de l'adhérent, ou l'arrêt qu'il demande lui-même, attend
	 * la réponse du producteur : son état dit l'annulation ou l'arrêt demandé tant qu'il attend, puis redevient celui de la souscription, résiliée
	 * à l'accord, signée au refus (`SubscriptionRequestLib::fillCancelWaitingBySubscriptions()`).
	 */
	private static function isCancelWaiting(Subscription $eSubscription): bool {

		$eSubscription->expects(['eSubscriptionRequestCancelWaiting']);

		return (
			$eSubscription['status'] === Subscription::SIGNED and
			$eSubscription['eSubscriptionRequestCancelWaiting']->notEmpty()
		);

	}

	private static function getCancelWaiting(SubscriptionRequest $eSubscriptionRequest): string {
		return match($eSubscriptionRequest['type']) {
			SubscriptionRequest::CANCEL => s("Annulation demandée à {producer} le {date}", self::getCancelWaitingValues($eSubscriptionRequest)),
			SubscriptionRequest::STOP => s("Arrêt demandé à {producer} le {date}", self::getCancelWaitingValues($eSubscriptionRequest))
		};
	}

	private static function getCancelWaitingValues(SubscriptionRequest $eSubscriptionRequest): array {

		return [
			'producer' => encode($eSubscriptionRequest['subscription']['contract']['producer']['producer']['name']),
			'date' => \util\DateUi::numeric($eSubscriptionRequest['createdAt'], \util\DateUi::DATE)
		];

	}

	public static function getStatusTone(string $status): array {

		// La teinte est une classe `badge-*` et non un utilitaire `bg-*` : les `bg-*` posent le fond
		// en `!important` sans toucher la couleur du texte, que `.badge` garde à 66 % de la teinte sur
		// du noir, et le libellé devient illisible sur un aplat saturé. Mesuré sur « Signée », vert
		// foncé sur vert. `badge-dot` dit qu'il s'agit d'un état et non d'un classement, comme sur les
		// distributions du même package.
		return match($status) {
			Subscription::DRAFT => [s("Brouillon, non signée"), 'badge-draft'],
			Subscription::SIGNED => [s("Signée"), 'badge-confirmed'],
			Subscription::CANCELED => [s("Résiliée"), 'badge-canceled']
		};

	}


	/* ------------------------------------------------------------------ la complétion */

	/**
	 * Le jeton de la fiche déjà désignée, pour les deux champs de complétion.
	 *
	 * ⚠️ Un describer d'`autocomplete` doit la poser dès que sa propriété peut arriver remplie :
	 * `FormUi` l'appelle sans condition pour rendre ce jeton, et son absence est une fatale sur l'état
	 * même où le champ a un sens — un second adhérent qu'on vient changer, une fiche que la complétion
	 * vient de renvoyer au formulaire.
	 *
	 * Le jeton ne lit que `itemText` : sur un champ qui n'accepte qu'une valeur, `FormUi` en tire le
	 * texte du champ et l'identifiant du champ caché, jamais le balisage. C'est pourquoi l'adresse est
	 * ici hors sujet, alors que la vue `query` la pèse à chaque frappe.
	 */
	public static function getAutocompleteDefault(): \Closure {

		return fn(\selling\Customer $eCustomer) => SubscriptionUi::getAutocompleteCustomer($eCustomer, withEmail: FALSE);

	}

	/**
	 * L'adhésion à régler ne se marque qu'avec l'adresse, sur la liste de qui inscrit un tiers : c'est
	 * un renseignement du collectif, qu'un adhérent qui cherche le second du foyer n'a pas à lire. Le
	 * bureau, qui enregistre lui-même les adhésions (`$membershipManaged`), y lit le geste qui lui revient.
	 * Le contrat déjà tenu (`$contractHeld`) se marque de même, sans rien bloquer : R-18 laisse engager
	 * deux fois la même personne.
	 */
	public static function getAutocompleteCustomer(\selling\Customer $eCustomer, bool $withEmail, bool $membershipMissing = FALSE, bool $membershipManaged = FALSE, bool $contractHeld = FALSE): array {

		$h = '<div>'.encode($eCustomer->getName());

		if($withEmail) {

			if($membershipMissing) {
				$h .= ' <span class="color-muted">· '.($membershipManaged ? s("adhésion à enregistrer") : s("adhésion à régler")).'</span>';
			}

			$h .= $contractHeld ? '<div class="util-annotation">'.s("Tient déjà ce contrat").'</div>' : '<br/>';
			$h .= '<small class="color-muted">'.self::getCustomerDetail($eCustomer).'</small>';

		}

		$h .= '</div>';

		return [
			'value' => $eCustomer['id'],
			'itemHtml' => $h,
			'itemText' => $eCustomer->getName()
		];

	}

	protected static function getCustomerDetail(\selling\Customer $eCustomer): string {

		if($eCustomer['email'] !== NULL) {
			return encode($eCustomer['email']);
		}

		// Ce n'est pas un refus : le producteur inscrit très bien quelqu'un sans adresse, il lui
		// remettra le document d'engagement en main propre. La ligne dit ce qui manquera.
		return s("Sans adresse e-mail, ni accusé ni invitation");

	}

	/**
	 * Le libellé du nombre que l'adhérent prend, un seul mot pour tout le contrat : des parts quand
	 * chaque produit porte sa quantité, puisque la fiche dit alors « 3 parts », une quantité sinon. Un
	 * libellé qui changeait avec le produit coché faisait lire deux mots pour le même nombre (glaçon du
	 * 21/11).
	 */
	public static function getNumberLabel(\Collection $cContractProduct): string {

		$parts = (
			$cContractProduct->notEmpty() and
			$cContractProduct->find(fn(ContractProduct $eContractProduct) => $eContractProduct['number'] === NULL, limit: 1)->empty()
		);

		return $parts ? s("Parts") : s("Quantité");

	}

	/** « Garder la souscription jusqu'au 25/03/2027 », la dernière date que le contrat lui garde. */
	protected static function getLeaveKeepTitle(Subscription $eSubscription): string {

		$eDistributionLast = $eSubscription['eSubscriptionRequestCancel']['eDistributionLast'];

		if($eDistributionLast->empty()) {
			return s("Garder la souscription");
		}

		return s("Garder la souscription jusqu'au {value}", \util\DateUi::numeric($eDistributionLast['shopDate']['deliveryDate']));

	}

	/** Ce qui reste à livrer, que garder ne touche pas. */
	protected static function getLeaveKeepDetail(Subscription $eSubscription): string {

		$upcoming = match($eSubscription['contract']['profile']) {
			Contract::SEASON_BASKET => p("{value} livraison encore à faire", "{value} livraisons encore à faire", $eSubscription['upcoming']),
			Contract::ORDER_BY_DATE => p("{value} date encore livrée", "{value} dates encore livrées", $eSubscription['upcoming'])
		};

		return s("{upcoming}.", ['upcoming' => $upcoming]);

	}

	/* ------------------------------------------------------------------ le describer */

	public static function p(string $property): \PropertyDescriber {

		$d = Subscription::model()->describer($property, [
			'customer' => s("Adhérent"),
			'customerSecond' => s("Second adhérent, facultatif"),
			'secondPickup' => s("Qui retire les produits"),
			'product' => s("Produit"),
			'number' => s("Quantité"),
			'shopPoint' => s("Point de retrait"),
			'paymentMode' => s("Règlement"),
			'invoicing' => s("Rythme de facturation"),
			'startAt' => s("Première distribution"),
			'endAt' => s("Dernière distribution"),
			'leave' => s("Ce que devient la souscription")
		]);

		switch($property) {

			// Le choix du bureau qui retire l'adhérent de l'AMAP (`CustomerLib::retire()`). L'annulation
			// que la porte refuse reste à l'écran, grisée, avec ce qui la retient.
			case 'leave' :
				$d->field = 'radio';
				$d->required = TRUE;
				$d->values = fn(Subscription $e): array => [
					CustomerLib::LEAVE_KEEP => \util\FormUi::radioOption(self::getLeaveKeepTitle($e), self::getLeaveKeepDetail($e)),
					CustomerLib::LEAVE_CANCEL => \util\FormUi::radioOption(s("Annuler la souscription"), SubscriptionRequestUi::getCancelOutcome($e['eSubscriptionRequestCancel']))
				];
				$d->attributes = fn(\util\FormUi $form, Subscription $e): array => [
					'callbackRadioAttributes' => fn($option, $key): array => ($key === CustomerLib::LEAVE_CANCEL and $e['eSubscriptionRequestCancel']->acceptCancel() === FALSE) ? ['disabled' => 'disabled'] : []
				];
				break;

			// Les libellés sont ceux du contrat, dont la souscription reprend les deux colonnes : un
			// même mode ne s'appelle pas autrement sur la fiche d'un adhérent.
			case 'paymentMode' :
				$d->field = 'radio';
				$d->values = ContractUi::p('paymentMode')->values;
				$d->placeholder = function(Subscription $e): string {

					return s("comme le contrat, {value}", SubscriptionUi::getPaymentModeLabel($e['contract']['paymentMode'], $e['contract']['invoicing']));

				};
				break;

			case 'invoicing' :
				$d->field = 'radio';
				$d->required = TRUE;
				$d->values = ContractUi::p('invoicing')->values;
				$d->group = fn(Subscription $e) => ($e['paymentMode'] === Subscription::INVOICE) ? [] : ['class' => 'hide'];
				break;

			case 'customer' :

				$d->prepend = \Asset::icon('person-bounding-box');
				$d->field = 'autocomplete';
				$d->placeholder = s("Tapez un nom");
				$d->autocompleteUrl = '/amap/subscription:query';
				// Pas de ligne « créer » dans les propositions : seul le bureau ajoute un adhérent à
				// l'AMAP (`selling\Customer`, `canManage()` sur la création), et la phrase sous le champ
				// dit à qui inscrit quoi faire de celui qu'il ne trouve pas. Le bureau, qui l'ajoute
				// lui-même, ne la lit pas (`customerAddable`).
				$d->autocompleteBody = fn(\util\FormUi $form, Subscription $e) => ['contract' => $e['contract']['id']];
				$d->after = fn(\util\FormUi $form, Subscription $e) => $e['customerAddable'] ? '' : \util\FormUi::info(s("Si un adhérent manque à la liste, demandez au bureau de l'ajouter à l'AMAP."));
				$d->autocompleteResults = SubscriptionUi::getAutocompleteDefault();
				$d->wrapper = 'customer';

				break;

			case 'customerSecond' :

				$d->prepend = \Asset::icon('people');
				$d->field = 'autocomplete';
				$d->placeholder = s("Nom de l'adhérent qui partage la souscription");
				$d->autocompleteUrl = '/amap/subscription:query';
				$d->autocompleteBody = fn(\util\FormUi $form, Subscription $e) => ['contract' => $e['contract']['id']];
				$d->autocompleteResults = SubscriptionUi::getAutocompleteDefault();
				$d->wrapper = 'customerSecond';

				break;

			// Les mots de l'invitation, que le titulaire a lus en la préparant.
			case 'secondPickup' :
				$d->values = SubscriptionInvitationUi::p('pickup')->values;
				$d->required = TRUE;
				break;

			case 'product' :

				// Une carte par produit, et non une liste déroulante : c'est le choix qui porte le prix,
				// et il se compare. La ligne du contrat donne le prix, le produit donne le nom : les deux
				// descendent déjà posés sur l'élément, l'UI n'a rien à relire.
				// SubscriptionUi:: et non self:: : `$d->field` est appelé par `$field->call($d, …)`
				// (Form.u.php:525), qui rebinde la portée sur PropertyDescriber, où self ne désigne plus
				// cette classe.
				$d->field = fn(\util\FormUi $form, Subscription $e) => SubscriptionUi::getProductChoices($form, $e);

				break;

			case 'number' :

				$d->label = fn(Subscription $e) => SubscriptionUi::getNumberLabel($e['cContractProduct']);
				// Le pas suit toutes les formules et non la formule cochée : le choix change sans que le
				// champ se redessine. Une seule formule au poids garde le pas du schéma, et l'étape
				// `Subscription::number.integer` juge la formule retenue. Le navigateur compte le pas
				// depuis `min`, que le schéma pose à 0,01 : le minimum passe à 1 avec lui, sans quoi seuls
				// 0,01, 1,01, 2,01… seraient permis.
				$d->attributes = fn(\util\FormUi $form, Subscription $e): array => (
					$e['cContractProduct']->find(fn(ContractProduct $eContractProduct) => $eContractProduct['product']['unit']->isInteger() === FALSE, limit: 1)->empty()
						? ['min' => 1, 'step' => 1]
						: []
				);

				break;

			case 'acceptConditions' :

				// `groupLabel = FALSE` et non un libellé vide : sans lui, `dynamicGroup()` retombe sur le
				// nom de la propriété en italique (`Form.u.php`), et l'écran affichait « acceptConditions »
				// au-dessus de la case. Ce que la case demande est écrit dans la case.
				$d->groupLabel = FALSE;

				// L'adhérent parle pour lui, le producteur atteste pour quelqu'un d'autre : on ne fait pas
				// accepter des conditions à la première personne au nom d'un tiers.
				$d->field = fn(\util\FormUi $form, Subscription $e) => $form->checkbox('acceptConditions', '1', [
					'checked' => (bool)$e['acceptConditions'],
					'callbackLabel' => fn($input) => $input.'<div>'.($e['forOther']
						? s("L'adhérent accepte les conditions particulières du contrat")
						: s("J'accepte les conditions particulières du contrat")).'</div>'
				]);

				break;

			case 'acceptCharter' :

				$d->groupLabel = FALSE;

				$d->field = fn(\util\FormUi $form, Subscription $e) => $form->checkbox('acceptCharter', '1', [
					'checked' => (bool)$e['acceptCharter'],
					'callbackLabel' => fn($input) => $input.'<div>'.($e['forOther']
						? s("L'adhérent a lu la <link>charte de l'AMAP</link>", ['link' => ConfigurationUi::getCharterLink($e['contract']['producer']['amap'])])
						: s("J'ai lu la <link>charte de l'AMAP</link>", ['link' => ConfigurationUi::getCharterLink($e['contract']['producer']['amap'])])).'</div>'
				]);

				break;

		}

		return $d;

	}

}
?>
