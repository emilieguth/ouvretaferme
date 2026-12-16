<?php
namespace amap;

/**
 * Une souscription : l'engagement daté d'un adhérent sur un contrat.
 *
 * Trois états, et l'arrivée au terme n'en est pas un : `endAt` la dit déjà (`SubscriptionLib::isRunning()`).
 * `DRAFT` se supprime et ne s'annule pas ; `SIGNED` pose `signedAt` ; `CANCELED` seule pose
 * `canceledAt` et `canceledReason`.
 *
 * L'idempotence de la signature ne coûte aucune colonne : `whereStatus(DRAFT)->update(…SIGNED…)`
 * touche zéro ligne au second clic.
 */
class Subscription extends SubscriptionElement {

	/** Où en est l'invitation à re-souscrire, au suivi du contrat (`getRenewedState()`). */
	const RENEWED_SIGNED = 'signed';
	const RENEWED_DECLINED = 'declined';
	const RENEWED_UNSIGNED = 'unsigned';

	/**
	 * Le contrat voyage entier : les trois portes le lisent, l'état courant s'y dérive de la période
	 * et les bornes de la souscription (clôture, délai, places, minimum) y vivent toutes. Un
	 * délégué nu ferait lever `expects()` dans la porte, pas ici.
	 *
	 * Les trois fiches descendent avec leur `user`, que `Customer::canPublic()` compare au compte
	 * connecté, et avec de quoi se nommer à l'écran.
	 */
	public static function getSelection(): array {

		return parent::getSelection() + [
			'contract' => Contract::getSelection(),
			'customer' => ['user', 'firstName', 'lastName', 'name', 'email', 'status'],
			'customerProducer' => ['firstName', 'lastName', 'name', 'status'],
			'customerSecond' => ['user', 'firstName', 'lastName', 'name', 'email', 'status'],
			'product' => ['name', 'vignette', 'profile', 'vat', 'unit', 'variantOf'],
			'shopPoint' => ['name', 'type']
		];

	}

	/**
	 * Quatre lecteurs : le collectif et le producteur, que le contrat porte tous les deux, l'adhérent
	 * sur sa ligne et le second adhérent sur la sienne.
	 */
	public function canRead(): bool {

		$this->expects(['contract', 'customer', 'customerSecond']);

		return (
			$this['contract']->canRead() or
			$this['customer']->canPublic() or
			($this['customerSecond']->notEmpty() and $this['customerSecond']->canPublic())
		);

	}

	/**
	 * Qui suit cette souscription : son titulaire, son second adhérent, et ceux qui lisent le
	 * rattachement de son contrat (`Producer::canRead()`), donc le bureau de l'AMAP, le producteur et
	 * le référent que ce producteur a désigné.
	 *
	 * ⚠️ C'est la différence avec `canRead()`, et elle est le sujet même de la méthode :
	 * `Contract::canRead()` y fait entrer tout référent du collectif, qui regarde les contrats des
	 * autres producteurs (R-62). Un contrat ne nomme personne ; une souscription nomme un adhérent, ce
	 * qu'il doit et avec qui il partage son panier, et le référent d'un autre producteur n'a aucune
	 * charge sur elle. La fiche de l'adhérent et le document d'engagement s'ouvrent par ce droit-ci,
	 * `canRead()` restant celui auquel les modules fils délèguent.
	 */
	public function canFollow(): bool {

		$this->expects(['contract' => ['producer' => ['amap', 'producer']], 'customer', 'customerSecond']);

		return (
			$this['contract']['producer']->canRead() or
			$this['customer']->canPublic() or
			($this['customerSecond']->notEmpty() and $this['customerSecond']->canPublic())
		);

	}

	/**
	 * ⚠️ Épinglé et non hérité : `canWrite()` retombe sur `canRead()`, qui s'ouvre au collectif. Le
	 * bureau et le référent lisent les souscriptions et n'en modifient aucune, et
	 * `canAmapCollective()` les ferait entrer tous les deux d'un seul terme. Le référent désigné crée
	 * et signe par `canCreate()` et `canSign()`, jamais par ce droit-ci.
	 *
	 * Deux acteurs écrivent : l'adhérent sur sa propre ligne, et le producteur, par sa structure
	 * productrice et non par le collectif. Le bureau n'entre que par les trois gestes de sa roue,
	 * chacun gardé par son droit (`canActAs()`).
	 */
	public function canWrite(): bool {

		$this->expects(['contract' => ['producer' => ['producer']], 'customer']);

		return (
			$this['contract']['producer']['producer']->canManage() or
			$this['customer']->canPublic()
		);

	}

	/**
	 * ⚠️ Épinglé et non hérité : `canUpdate()` retombe sur `canWrite()`, qui s'ouvre à l'adhérent. Ce
	 * que modifient les routes de mise à jour (formule, parts, second adhérent) engage le producteur :
	 * l'adhérent le demande (`SubscriptionRequest`, `SubscriptionInvitation`), le producteur l'accorde.
	 * La grille d'une commande par date, que l'adhérent écrit lui-même, se garde par `canUpdateOrder()`.
	 */
	public function canUpdate(): bool {

		$this->expects(['contract' => ['producer' => ['producer']]]);

		return $this['contract']['producer']['producer']->canManage();

	}

	/**
	 * ⚠️ Épinglé et non hérité : `canCreate()` retombe sur `canWrite()`, qui pèse la personne
	 * engagée, et une souscription neuve ne la porte pas encore — le POST ne l'apporte qu'à
	 * `build()`. Qui peut être engagé est donc tranché par l'étape `customer.owned` de
	 * `properties()`, sur la liste que `SubscriptionLib::prepareCreate()` a réduite à ce que l'acteur
	 * a le droit d'engager : tous les adhérents du collectif pour celui qui inscrit, sa seule fiche
	 * pour l'adhérent.
	 */
	public function canCreate(): bool {

		return $this->canSubscribe();

	}

	/**
	 * Le droit de poser ou de signer un engagement sur ce contrat, la personne mise à part.
	 *
	 * La paire est celle de `Volunteer::canSignup()` : la clôture des souscriptions est l'état du
	 * contrat et vaut pour tout le monde, le délai de gestion est le droit de **celui qui inscrit**
	 * et n'ouvre qu'à lui. Rangé dans un `accept*`, ce délai deviendrait vrai pour l'adhérent aussi,
	 * et invisible depuis une API, qui n'appelle que les `accept*`.
	 *
	 * « Celui qui inscrit » est `Contract::canEnroll()`, donc le producteur, le bureau du collectif et
	 * le référent que le producteur a désigné, et non le producteur seul : R-62 donne l'inscription au
	 * référent, et le bureau inscrit l'adhérent dont il tient le contrat papier.
	 */
	public function canSubscribe(): bool {

		$this->expects(['contract' => ['producer' => ['amap', 'producer'], 'subscriptionEndAt', 'subscriptionDelay']]);

		return $this->isSubscriptionOpen($this['contract']->canEnroll());

	}

	/**
	 * Les souscriptions sont-elles ouvertes ce jour, à l'adhérent ou, avec `$enroller`, à celui qui
	 * inscrit, délai de gestion compris. C'est la règle de `canSubscribe()` sans le compte connecté :
	 * la fiche d'un brouillon nomme ainsi qui garde le geste quand ce n'est pas celui qui la lit
	 * (`SubscriptionUi::getSignPassedText()`).
	 */
	public function isSubscriptionOpen(bool $enroller): bool {

		$this->expects(['contract' => ['subscriptionDelay']]);

		return (\Clock::date() <= $this->getSubscriptionDeadline($enroller ? $this['contract']['subscriptionDelay'] : NULL));

	}

	/**
	 * Pourquoi ce brouillon ne se signe pas chez le compte connecté, ses dates mises à part :
	 * `SubscriptionLib::REFUSED_COLLECTIVE_CLOSED` quand le collectif ne prend plus de souscription
	 * (`acceptSign()`), `SubscriptionLib::REFUSED_SUBSCRIPTION_CLOSED` quand les souscriptions lui sont
	 * closes (`canSign()`), `NULL` sinon. La fiche dit cette cause avant les dates passées, qui ne
	 * l'empêcheraient pas seules.
	 */
	public function getSignClosed(): ?string {

		if($this['contract']->acceptNewSubscription() === FALSE) {
			return SubscriptionLib::REFUSED_COLLECTIVE_CLOSED;
		}

		if($this->canSubscribe() === FALSE) {
			return SubscriptionLib::REFUSED_SUBSCRIPTION_CLOSED;
		}

		return NULL;

	}

	/**
	 * Le dernier jour où l'on souscrit encore, le délai de gestion posé ou non. Une clôture vide vaut
	 * « pas de clôture » et non « close aujourd'hui » : c'est l'absence de la règle, et la date de fin
	 * du contrat borne alors seule.
	 */
	public function getSubscriptionDeadline(?int $delay): string {

		$this->expects(['contract' => ['subscriptionEndAt', 'endAt']]);

		if($this['contract']['subscriptionEndAt'] === NULL) {
			return $this['contract']['endAt'];
		}

		if($delay === NULL) {
			return $this['contract']['subscriptionEndAt'];
		}

		return new \DateTimeImmutable($this['contract']['subscriptionEndAt'])->modify('+'.$delay.' days')->format('Y-m-d');

	}

	/**
	 * Signer est l'acte de l'engagement : l'adhérent signe la sienne, et celui qui inscrit signe pour
	 * l'adhérent. Le référent désigné signe donc tout brouillon du contrat de son producteur, comme le
	 * producteur, parce qu'il agit pour lui (R-62), et le bureau de même, qui inscrit sur le contrat
	 * papier de l'adhérent ; ni l'un ni l'autre n'en écrit plus, `canWrite()` leur restant fermé. Le
	 * délai de gestion s'ajoute à celui qui inscrit seul, comme à la création.
	 *
	 * Le délai ne ferme pas le brouillon qu'un changement de formule accepté a ouvert : le changement
	 * suit son propre délai, déjà passé quand l'adhérent l'a demandé (`SubscriptionRequest::acceptCreate()`),
	 * et l'accord l'attend tant qu'une distribution peut encore servir la nouvelle formule
	 * (`SubscriptionRequestLib::sign()`). La demande ne se cherche que délai passé, le cas courant
	 * n'en payant pas la lecture.
	 */
	public function canSign(): bool {

		return (
			($this->canWrite() or $this['contract']->canEnroll()) and
			(
				$this->canSubscribe() or
				($this['status'] === Subscription::DRAFT and SubscriptionRequestLib::getAcceptedByNew($this)->notEmpty())
			)
		);

	}

	/**
	 * Qui agit de ce côté : `PRODUCER` est la structure productrice, `AMAP` le bureau du collectif qui
	 * accueille le contrat. Un compte qui gère les deux agit du côté de l'écran ouvert, et c'est ce
	 * côté, posté puis jugé ici, qui décide de qui est prévenu et de ce que la fiche écrit.
	 */
	public function canActAs(string $side): bool {

		$this->expects(['contract' => ['producer' => ['amap', 'producer']]]);

		return match($side) {
			Subscription::PRODUCER => $this['contract']['producer']['producer']->canManage(),
			Subscription::AMAP => $this['contract']['producer']['amap']->canManage()
		};

	}

	/**
	 * Résilier appartient au producteur et au bureau de l'AMAP : un adhérent qui se retire écrit à son
	 * producteur, et la résiliation sort des ventes à venir et laisse les livrées. Le bureau la fait
	 * avec les mêmes gardes, chez un producteur retiré qui a gardé ses contrats comme chez un actif,
	 * et le producteur en est prévenu (`SubscriptionLib::cancel()`).
	 */
	public function canCancel(): bool {
		return ($this->canActAs(Subscription::PRODUCER) or $this->canActAs(Subscription::AMAP));
	}

	/**
	 * Changer de formule appartient au producteur et au bureau de l'AMAP, et à eux seuls parmi les
	 * gestes de `canUpdate()` : le second adhérent reste au producteur.
	 */
	public function canUpdateProduct(): bool {
		return ($this->canActAs(Subscription::PRODUCER) or $this->canActAs(Subscription::AMAP));
	}

	/**
	 * Le droit de changer une commande par date dont les commandes sont fermées, tant que sa vente
	 * n'est pas née (`SubscriptionDistributionProductLib::getClosed()`) : le producteur garde la main,
	 * l'adhérent ne l'a plus (décision du 10/10). Le jour où le producteur la perd aussi, cette méthode
	 * rend `FALSE`, et rien d'autre ne change.
	 */
	public function canUpdateOrderClosed(): bool {

		$this->expects(['contract' => ['producer' => ['producer']]]);

		return $this['contract']['producer']['producer']->canManage();

	}

	/**
	 * La commande de cette souscription est figée par la clôture des souscriptions
	 * (`Contract::isOrderFrozen()`) : signée ou résiliée, elle ne change plus que chez qui garde la
	 * main (`canUpdateOrderClosed()`). Le brouillon, celui d'un renouvellement comme celui d'un inscrit
	 * après la clôture, n'est pas une commande enregistrée : il reste ouvert tant qu'il se signe
	 * (`assertUpdateOrder()`).
	 * `exists()` d'abord, une souscription pouvant naître signée
	 * (`SubscriptionDistributionProductLib::prepareBySubscription()`).
	 */
	public function isOrderClosedBySubscriptionEnd(): bool {

		return (
			$this['contract']->isOrderFrozen() and
			$this->exists() and
			$this->isEngaged()
		);

	}

	/**
	 * Le mode de règlement d'un adhérent est une décision du vendeur ou du bureau de l'AMAP : l'adhérent
	 * règle comme on le lui demande, il ne choisit pas.
	 */
	public function canUpdatePayment(): bool {
		return ($this->canActAs(Subscription::PRODUCER) or $this->canActAs(Subscription::AMAP));
	}

	/**
	 * Le droit de poser une absence sur cette souscription, délai de prévenance mis à part : les
	 * acteurs de `SubscriptionDistribution::canAbsent()`, qui pèse ensuite chaque date contre son
	 * délai. Le bouton de la fiche s'ouvre à ceux-là, et son panneau dit pourquoi aucune date ne
	 * passe quand le délai les a toutes fermées.
	 *
	 * Le référent y entre sans condition : après le délai, R-28 lui laisse toujours le geste.
	 *
	 * Sur une souscription partagée, chacun des deux adhérents n'y entre que s'il lui reste un jeudi à
	 * retirer (`hasPickupAhead()`) : sans lui, le panneau n'aurait aucune date à proposer, celles de
	 * l'autre lui étant fermées. Le titulaire seul retire tous les jeudis et n'a pas cette condition.
	 */
	public function canAbsent(): bool {

		$this->expects(['contract' => ['producer' => ['absenceBy', 'amap', 'producer']], 'customer', 'customerSecond']);

		$eProducer = $this['contract']['producer'];

		return (
			$eProducer['producer']->canManage() or
			in_array($eProducer['id'], ReferentLib::getMemorizedProducerIdsByAmap($eProducer['amap']), TRUE) or
			(
				$eProducer['absenceBy']->value(Producer::CUSTOMER) and
				(
					(
						$this['customer']->canPublic() and
						($this['customerSecond']->empty() or $this->hasPickupAhead($this['customer']))
					) or
					(
						$this['customerSecond']->notEmpty() and
						$this['customerSecond']->canPublic() and
						$this->hasPickupAhead($this['customerSecond'])
					)
				)
			)
		);

	}

	/** Cet adhérent retire le panier de l'un des jeudis à venir du contrat, aujourd'hui compris. */
	public function hasPickupAhead(\selling\Customer $eCustomer): bool {

		$this->expects(['pickupDates']);

		foreach($this['pickupDates'] as $date) {

			if(
				$date >= \Clock::date() and
				$this->getPickupCustomers($date)->offsetExists($eCustomer['id'])
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Un brouillon ne porte aucun engagement : ses dates existent pour lui seul, pour sa fiche et
	 * pour la signature qui les reprendra telles quelles. Toute lecture qui interroge une **date**
	 * (qui vient à cette distribution, quelle est la prochaine, ce qui a été livré) l'ignore, comme
	 * le compteur de l'onglet du contrat l'ignore déjà.
	 *
	 * La règle s'écrit ici en PHP et dans `SubscriptionLib::getEngagedIdsSql()` en SQL : les trois
	 * lectures qui l'appliquent ne la posent pas au même endroit, mais elles disent la même chose.
	 */
	public function isEngaged(): bool {

		$this->expects(['status']);

		return ($this['status'] !== Subscription::DRAFT);

	}

	/**
	 * La fin d'une souscription résiliée sans aucune distribution : la veille de son début, soit une
	 * période vide. Toute date de la souscription la dépasse et sort avec la résiliation, et la place
	 * qu'elle tenait se compte libre dès son début (`SubscriptionLib::getPlaceFreeFrom()`), ce
	 * qu'une fin posée sur le début lui-même retarderait d'une date.
	 */
	public function getEndAtEmpty(): string {

		$this->expects(['startAt']);

		return new \DateTimeImmutable($this['startAt'])->modify('-1 day')->format('Y-m-d');

	}

	/**
	 * Qui retire le panier à cette date : le titulaire seul sans second adhérent, les deux pour « l'un
	 * ou l'autre », et pour « chacun un jeudi sur deux » le titulaire le premier jeudi du partage, puis
	 * l'un après l'autre (H6). Avant le partage, le titulaire seul.
	 *
	 * L'alternance se compte sur les jeudis du contrat depuis le premier jeudi du partage
	 * (`pickupDates`, `SubscriptionDistributionLib::fillPickupDates()`), annulés compris : un jeudi
	 * annulé ne fait pas changer les deux personnes de semaine.
	 */
	public function getPickupCustomers(string $date): \Collection {

		$this->expects(['customer', 'customerSecond', 'secondPickup', 'secondFrom']);

		$eCustomer = $this['customer'];
		$eCustomerSecond = $this['customerSecond'];

		if(
			$eCustomerSecond->empty() or
			$date < $this['secondFrom']
		) {
			return new \Collection([$eCustomer['id'] => $eCustomer]);
		}

		return match($this['secondPickup']) {
			Subscription::EITHER => new \Collection([$eCustomer['id'] => $eCustomer, $eCustomerSecond['id'] => $eCustomerSecond]),
			Subscription::ALTERNATE => $this->getPickupAlternate($date)
		};

	}

	private function getPickupAlternate(string $date): \Collection {

		$this->expects(['pickupDates']);

		$rank = count(array_filter($this['pickupDates'], fn(string $pickupDate) => $pickupDate < $date));

		$eCustomerPickup = ($rank % 2 === 0) ? $this['customer'] : $this['customerSecond'];

		return new \Collection([$eCustomerPickup['id'] => $eCustomerPickup]);

	}

	/**
	 * Le point où le panier se retire, parmi ceux d'une date (`cPoint`) : le lieu de la date l'emporte
	 * (décidé le 2026-11-21). C'est la règle des postes de permanence (`Duty::getPointAmongById()`) : le
	 * point de la souscription quand la date le porte, ce qui n'arrive plus qu'aux dates posées avant le
	 * 2026-11-21 avec plusieurs points, sinon le premier de la date.
	 *
	 * La règle se tient à la lecture et non en réécrivant `shopPoint` : la souscription couvre toutes
	 * les dates de son contrat, et changer le lieu d'une seule ne la déplace pas aux autres.
	 *
	 * Une date sans point actif rend celui de la souscription, que la feuille nomme alors à part : un
	 * panier se remet toujours quelque part.
	 */
	public function getPointAmong(\Collection $cPoint): \shop\Point {

		$this->expects(['shopPoint']);

		$ePoint = Duty::getPointAmongById($this['shopPoint']['id'], $cPoint);

		return $ePoint->empty() ? $this['shopPoint'] : $ePoint;

	}

	/**
	 * L'état, et rien que lui : une souscription résiliée ou arrivée au terme ne se modifie plus, et
	 * un contrat archivé n'en reçoit plus aucune écriture.
	 */
	public function acceptWrite(): bool {

		$this->expects(['status', 'contract']);

		return (
			in_array($this['status'], [Subscription::DRAFT, Subscription::SIGNED], TRUE) and
			$this['contract']->acceptWrite()
		);

	}

	/**
	 * Coupe l'héritage d'`acceptWrite()` : une souscription qui naît n'a pas encore de `status`, et
	 * lire la propriété ici casserait la création sans erreur visible ailleurs.
	 *
	 * Ce qu'elle porte en revanche, c'est son contrat, que `getCreateElement()` pose avant tout
	 * `build()`. Qu'il soit encore ouvert à la souscription est l'affaire de l'étape
	 * `contract.subscribable`, qui le juge sur la liste réduite et sait le dire à l'écran.
	 *
	 * Un collectif fermé ne prend plus aucune souscription, ni de l'adhérent ni de qui l'inscrit
	 * (`Contract::acceptNewSubscription()`).
	 */
	public function acceptCreate(): bool {

		$this->expects(['contract']);

		return (
			$this['contract']->acceptWrite() and
			$this['contract']->acceptNewSubscription()
		);

	}

	/**
	 * Changer de formule remplace le prix figé sur toute la souscription : c'est pourquoi le geste
	 * s'arrête à la première livraison.
	 *
	 * Tant qu'aucune distribution n'est livrée, remplacer partout et dater le changement sont la même
	 * chose, et il n'y a donc ni date à saisir ni colonne à tenir. Dès qu'un panier est reçu, les deux
	 * divergent, et remplacer rétroactivement changerait ce qu'un adhérent doit pour ce qu'il a déjà
	 * eu. Le changement daté, avec le solde qu'il engendre, est un développement à lui seul.
	 *
	 * État et non droit, donc `accept*` : la question est celle de l'élément, et le membre connecté
	 * n'y entre pas.
	 *
	 * Chez un producteur retiré de l'AMAP, la formule ne change plus : il livre jusqu'à leur fin, ou
	 * jusqu'à leur résiliation par le bureau, les souscriptions que le bureau a gardées, telles
	 * qu'elles ont été gardées, comme le refuse aussi la
	 * demande de changement (`SubscriptionRequest::acceptCreate()`, arbitrage sur G10-02).
	 *
	 * ⚠️ Ce rangement ne protège **pas** l'API, contrairement à ce qu'on pourrait en attendre :
	 * `ModuleApi` n'appelle pas « les `accept*` », il appelle trois noms fixes, `acceptCreate()`,
	 * `acceptUpdate()` et `acceptDelete()` (`framework/core/Api.php`). Or `product` est dans
	 * `SubscriptionLib::getPropertiesUpdate()` et `acceptUpdate()` retombe ici sur `acceptWrite()`,
	 * qui ne porte pas la règle des livrées.
	 *
	 * Le jour où ce module s'expose (aucun `*.a.php` dans `amap/` à ce jour), la règle va dans le
	 * `getPropertiesUpdate($data)` de ce fichier d'API, qui accepte une closure appelée sur l'élément
	 * et peut donc retirer `product` seul de la liste modifiable. Et **pas** dans une surcharge
	 * d'`acceptUpdate()` : `Api::update()` l'appelle avant de lire les propriétés postées, un refus
	 * y rejetterait donc aussi `number`, `shopPoint` et `customerSecond`, que rien n'interdit après
	 * une livraison.
	 *
	 * Le compte des livrées s'accepte en argument parce que l'écran l'a déjà payé pour l'afficher
	 * (`ui/Subscription.u.php`, `page/subscription.p.php`) ; sans lui, la méthode le relit. C'est la
	 * seule écriture de la règle, et c'est ce qui interdit à l'écran et à l'action d'en juger
	 * autrement l'un que l'autre. `NULL` y dit « je ne te le donne pas », et non « aucune livrée » :
	 * un entier n'a pas d'équivalent de l'élément vide.
	 */
	public function acceptUpdateProduct(?int $delivered = NULL): bool {

		if($this->acceptWrite() === FALSE) {
			return FALSE;
		}

		// Une commande par date n'a pas de formule : ses produits se changent dans sa grille
		// (`acceptUpdateOrder()`).
		$this->expects(['contract' => ['profile', 'producer' => ['status']]]);

		if($this['contract']['profile'] === Contract::ORDER_BY_DATE) {
			return FALSE;
		}

		if($this->acceptKeptRunning() === FALSE) {
			return FALSE;
		}

		// Le compte se dérive des lignes plutôt que d'une requête à lui : « livrée » est une règle du
		// module, pas une expression SQL, et l'écran la rend déjà par ce même compteur. Il rend zéro
		// sur un brouillon, dont les dates n'engendrent aucune vente et donc aucune livraison, ce qui
		// laisse la formule libre tant que la souscription n'est pas signée.
		//
		// ⚠️ `expects(['status'])` : le compteur lit l'engagement par `isEngaged()`, et cette branche
		// est la seule des deux où l'appelant ne l'a pas déjà payé.
		if($delivered === NULL) {

			$this->expects(['status']);

			$delivered = SubscriptionDistributionLib::countKeptByDeliveryDate($this, SubscriptionDistributionLib::getBySubscription($this))['delivered'];

		}

		return ($delivered === 0);

	}

	public function assertUpdateProduct(?int $delivered = NULL, string $side = Subscription::PRODUCER): bool {
		return ($this->acceptUpdateProduct($delivered) and $this->canActAs($side));
	}

	/**
	 * La grille d'une commande par date se rouvre après la signature (cadrage K2, § 3) : chaque date
	 * se modifie tant que sa vente n'est pas née et qu'elle n'est pas passée. Ce qui borne date par
	 * date est jugé à l'écriture (`SubscriptionDistributionProductLib::synchronizeBySubscription()`),
	 * la porte ne pèse que l'état de la souscription et son profil.
	 *
	 * Le brouillon prépare une signature, et sa grille se ferme avec elle : un collectif fermé ne
	 * prend plus de souscription (`acceptSign()`), et la clôture des souscriptions est pesée par
	 * `canUpdateOrder()`, comme par `canSign()`. Sans cela, une commande enregistrée redonnait une date
	 * au brouillon d'un contrat clos, qui ne se signait pas plus.
	 */
	public function acceptUpdateOrder(): bool {

		$this->expects(['status', 'contract' => ['profile']]);

		return (
			$this->acceptWrite() and
			$this['contract']['profile'] === Contract::ORDER_BY_DATE and
			(
				$this['status'] !== Subscription::DRAFT or
				$this['contract']->acceptNewSubscription()
			)
		);

	}

	/**
	 * L'adhérent écrit lui-même sa commande par date (`canWrite()`, et non `canUpdate()`). Sur un
	 * brouillon, il faut encore pouvoir souscrire (`canSubscribe()`), la paire de `canSign()` : le
	 * producteur garde la grille pendant son délai de gestion, l'adhérent la perd à la clôture.
	 */
	public function canUpdateOrder(): bool {

		$this->expects(['status']);

		return (
			$this->canWrite() and
			(
				$this['status'] !== Subscription::DRAFT or
				$this->canSubscribe()
			)
		);

	}

	public function assertUpdateOrder(): bool {
		return ($this->acceptUpdateOrder() and $this->canUpdateOrder());
	}

	/**
	 * Le brouillon dont l'adhérent n'écrit plus la grille, quel que soit le compte connecté : le
	 * collectif ne prend plus de souscription, ou les souscriptions lui sont closes, délai de gestion
	 * du producteur ouvert ou non. Sa fiche n'annonce plus jusqu'à quand une date se modifie
	 * (`SubscriptionDistributionProductLib::prepareClosed()`) : cette date limite est celle de
	 * l'adhérent, et le producteur qui garde la grille n'y est pas tenu (`canUpdateOrderClosed()`).
	 * `exists()` d'abord, la souscription neuve passant par la même lecture.
	 */
	public function isDraftOrderClosed(): bool {

		return (
			$this->exists() and
			$this['status'] === Subscription::DRAFT and
			(
				$this['contract']->acceptNewSubscription() === FALSE or
				$this->isSubscriptionOpen(FALSE) === FALSE
			)
		);

	}

	/**
	 * Signer demande un brouillon, et quelque chose à engager.
	 *
	 * Un brouillon dont plus aucune date n'est retenue n'a rien à signer : son montant est nul, il
	 * n'engendrerait aucune vente, et le panneau qui pèse l'engagement n'aurait que des zéros à
	 * montrer. Le cas n'est pas théorique, le calendrier du contrat ayant pu défiler sous un
	 * brouillon laissé de côté, ou le producteur en avoir retiré les distributions qu'il gardait.
	 *
	 * Le brouillon d'un changement de formule accepté ne se signe plus quand la formule ne peut plus
	 * commencer ou que le contrat ne la propose plus (`SubscriptionRequest::acceptSign()`) : la carte,
	 * la fiche et la route disent alors la même chose.
	 *
	 * Rangé dans un `accept*` et non dans `canSign()` : c'est l'état de la souscription et non un
	 * droit, donc l'API doit le voir aussi. Le compte s'accepte en argument comme celui des livrées
	 * d'`acceptUpdateProduct()`, `NULL` disant « je ne te le donne pas » et non « aucune retenue ».
	 * La demande aussi, pour la carte et la fiche qui l'ont déjà lue ; une demande vide se relit, ce
	 * qui ne change rien quand il n'y en a pas.
	 *
	 * Signer un brouillon fait naître une souscription (`Contract::acceptNewSubscription()`) : un
	 * brouillon posé avant la fermeture du collectif ne se signe pas après. Ce qui est déjà signé se
	 * sert jusqu'au bout de sa saison, d'où l'absence de la règle dans `acceptWrite()`.
	 */
	public function acceptSign(?int $kept = NULL, SubscriptionRequest $eSubscriptionRequestChange = new SubscriptionRequest()): bool {

		$this->expects(['id', 'status', 'startAt', 'contract']);

		if($this['status'] !== Subscription::DRAFT) {
			return FALSE;
		}

		if($this['contract']->acceptNewSubscription() === FALSE) {
			return FALSE;
		}

		// Les dates passées ne se signent pas (`SubscriptionLib::getSignedFrom()`) : un brouillon qui
		// ne retient qu'elles n'a plus rien à engager.
		if($kept === NULL) {
			$kept = SubscriptionDistributionLib::countKeptFrom($this, SubscriptionLib::getSignedFrom($this['startAt']));
		}

		if($kept === 0) {
			return FALSE;
		}

		if($eSubscriptionRequestChange->empty()) {
			$eSubscriptionRequestChange = SubscriptionRequestLib::getAcceptedForSignature($this);
		}

		return ($eSubscriptionRequestChange->empty() or $eSubscriptionRequestChange->acceptSign());

	}

	/**
	 * Un brouillon ne se signe que s'il reste assez de places pour lui : la signature le refuserait
	 * (`contract.signFull`, `contract.signPlaces` de `SubscriptionLib::sign()`, `product.full` de
	 * `SubscriptionRequestLib::sign()`), et le bouton qui y mène ne s'offre donc pas.
	 *
	 * À part d'`acceptSign()`, qui ouvre la route du panneau : le refus se dit dans le panneau, à la
	 * place du formulaire (`SubscriptionUi::sign()`), et le panneau doit donc s'ouvrir sur un brouillon
	 * qui ne se signe pas. Les deux comptes sont ceux de `SubscriptionLib::fillPlacesForSign()`.
	 */
	public function acceptSignPlaces(): bool {

		$this->expects(['placesLeftForSign', 'placesForSign']);

		return (
			$this['placesLeftForSign'] === NULL or
			$this['placesForSign'] <= 0 or
			$this['placesLeftForSign'] >= $this['placesForSign']
		);

	}

	/**
	 * Un producteur retiré qui a gardé ses contrats livre ses souscriptions telles qu'elles étaient : la
	 * formule et le règlement s'y ferment, et seule une demande qu'il accepte les change. Le bureau
	 * peut encore les résilier (décidé le 2026-11-23), le producteur en étant prévenu, pour qu'une
	 * AMAP qui veut fermer n'attende pas la fin d'une souscription qu'aucun de ses producteurs actifs
	 * ne livre.
	 */
	public function acceptKeptRunning(): bool {

		$this->expects(['contract' => ['producer' => ['status']]]);

		return ($this['contract']['producer']['status'] === Producer::ACTIVE);

	}

	/**
	 * Le règlement se ferme comme la formule chez un producteur retiré qui a gardé ses contrats
	 * (décision du 19/10). Pas dans une surcharge d'`acceptUpdate()`, pour la raison que donne
	 * `acceptUpdateProduct()`.
	 */
	public function acceptUpdatePayment(): bool {
		return ($this->acceptUpdate() and $this->acceptKeptRunning());
	}

	/**
	 * Le nombre d'échéances d'une souscription signée se change sous l'échéancier du contrat, quand le
	 * contrat propose des nombres de règlements et que la souscription le suit, par son mode ou par une
	 * dérogation au même mode (`Contract::offersPaymentCount()`). Un brouillon choisit encore le sien en
	 * signant.
	 */
	public function acceptUpdatePaymentCount(): bool {

		$this->expects(['status', 'paymentMode', 'contract' => ['paymentMode', 'paymentDates', 'paymentCounts']]);

		return (
			$this['status'] === Subscription::SIGNED and
			$this['contract']->hasPaymentSchedule() and
			$this['contract']->asksPaymentCounts() and
			$this['contract']['paymentCounts'] !== NULL and
			($this['paymentMode'] === NULL or $this['paymentMode'] === $this['contract']['paymentMode'])
		);

	}

	/**
	 * Le second adhérent se désigne sur une souscription signée, ou sur un brouillon que quelqu'un peut
	 * encore signer : son état le permet (`acceptSign()`) et les souscriptions restent ouvertes, au
	 * moins à celui qui inscrit, ou un changement de formule accepté l'attend, les deux termes de
	 * `canSign()` pris sur l'état. Sur un brouillon qui ne se signera plus, le geste ne mènerait à rien.
	 * Pas dans une surcharge d'`acceptUpdate()`, pour la raison que donne `acceptUpdateProduct()`.
	 */
	public function acceptUpdateSecond(): bool {

		$this->expects(['status']);

		if($this->acceptUpdate() === FALSE) {
			return FALSE;
		}

		if($this['status'] !== Subscription::DRAFT) {
			return TRUE;
		}

		return (
			$this->acceptSign() and
			(
				$this->isSubscriptionOpen(TRUE) or
				SubscriptionRequestLib::getAcceptedByNew($this)->notEmpty()
			)
		);

	}

	public function assertUpdateSecond(): bool {
		return ($this->acceptUpdateSecond() and $this->canUpdate());
	}

	/**
	 * Seule une souscription signée se résilie, des deux côtés et chez un producteur retiré comme chez
	 * un actif : le côté est un droit, que `assertCancel()` pose.
	 */
	public function acceptCancel(): bool {

		$this->expects(['status']);

		return ($this['status'] === Subscription::SIGNED);

	}

	/**
	 * Le document d'engagement date une signature : un brouillon n'engage encore personne, et une
	 * souscription résiliée garde le document de ce qu'elle a engagé jusqu'à sa résiliation.
	 */
	public function acceptEngagement(): bool {

		$this->expects(['signedAt']);

		return ($this['signedAt'] !== NULL);

	}

	public function assertEngagement(): bool {
		return ($this->acceptEngagement() and $this->canFollow());
	}

	/**
	 * Le brouillon d'une invitation à re-souscrire, sur un contrat qui reçoit encore des invitations
	 * (`acceptRenew()`) et où l'adhérent peut encore signer : la clôture lue sans délai de gestion est
	 * la sienne (`canSubscribe()`). Hors de là, un e-mail l'inviterait à signer ce que `canSign()` lui
	 * refuse, et une réponse ne changerait plus rien.
	 *
	 * Le contrat qui ne prend plus de souscription en est aussi, pour la même raison : `acceptSign()`
	 * y refuse le brouillon, et relancer ou réinviter enverrait un e-mail qui mène à ce refus.
	 */
	public function isRenewalOpen(): bool {

		$this->expects(['status', 'renewedFrom', 'contract' => ['status', 'startAt', 'subscriptionEndAt', 'endAt']]);

		return (
			$this['status'] === Subscription::DRAFT and
			$this['renewedFrom']->notEmpty() and
			$this['contract']->acceptRenew() and
			$this['contract']->acceptNewSubscription() and
			\Clock::date() <= $this->getSubscriptionDeadline(NULL)
		);

	}

	/**
	 * Une invitation se relance tant qu'elle attend sa réponse, vers une fiche qui a une adresse :
	 * sans elle, aucun e-mail ne part (`SubscriptionLib::notifyRenewal()`), et la relance n'écrirait
	 * que sa date.
	 */
	public function acceptRemindRenewal(): bool {

		$this->expects(['declinedAt', 'customer' => ['email']]);

		return (
			$this->isRenewalOpen() and
			$this['declinedAt'] === NULL and
			$this['customer']['email'] !== NULL
		);

	}

	/**
	 * « Je ne reprends pas » répond à une invitation qui attend sa réponse. L'adresse n'y entre pas :
	 * la réponse vient de l'adhérent, sans e-mail.
	 */
	public function acceptDeclineRenewal(): bool {

		$this->expects(['declinedAt']);

		return ($this->isRenewalOpen() and $this['declinedAt'] === NULL);

	}

	/**
	 * « Je ne reprends pas » depuis le bloc de la saison, sur la souscription construite pour la copie
	 * (`SubscriptionLib::getContinuations()`) : une copie ouverte qui prend encore des souscriptions, et
	 * une seule réponse par souscription reprise, tant que l'adhérent ne tient pas déjà la copie.
	 * `continuationTaken` se relit sous le verrou de la copie (`SubscriptionLib::declineContinuation()`).
	 */
	public function acceptDeclineContinuation(): bool {

		$this->expects(['renewedFrom', 'continuationTaken', 'contract' => ['status']]);

		return (
			$this['renewedFrom']->notEmpty() and
			$this['continuationTaken'] === FALSE and
			$this['contract']['status'] === Contract::OPEN and
			$this['contract']->acceptNewSubscription()
		);

	}

	/**
	 * Les deux questions du refus, posées par le bouton du bloc comme par l'action : l'état de la
	 * copie, puis la clôture des souscriptions que pèse `canCreate()`, qui ferme la réponse comme elle
	 * ferme la signature.
	 */
	public function assertDeclineContinuation(): bool {
		return ($this->acceptDeclineContinuation() and $this->canCreate());
	}

	/** Une invitation déclinée se renvoie, et attend de nouveau sa réponse, vers une fiche qui a une adresse, comme la relance. */
	public function acceptReinviteRenewal(): bool {

		$this->expects(['declinedAt', 'customer' => ['email']]);

		return (
			$this->isRenewalOpen() and
			$this['declinedAt'] !== NULL and
			$this['customer']['email'] !== NULL
		);

	}

	/**
	 * Celui qui a invité, et lui seul : l'invitation part de la reconduction, que
	 * `Contract::assertRenew()` réserve au producteur.
	 */
	public function canRemindRenewal(): bool {

		$this->expects(['contract' => ['producer' => ['producer']]]);

		return $this['contract']->canWrite();

	}

	public function assertRemindRenewal(): bool {
		return ($this->acceptRemindRenewal() and $this->canRemindRenewal());
	}

	public function assertReinviteRenewal(): bool {
		return ($this->acceptReinviteRenewal() and $this->canRemindRenewal());
	}

	/**
	 * Le brouillon naît de l'invitation, pas d'un geste de l'adhérent : tant qu'il n'est ni signé ni
	 * décliné, il attend sa signature, et c'est ce que le suivi en dit à côté de la grille des
	 * adhérents, qui le montre en brouillon. Une souscription résiliée n'est pas au suivi
	 * (`SubscriptionLib::getRenewedByContract()`).
	 */
	public function getRenewedState(): string {

		$this->expects(['status', 'declinedAt']);

		if($this['status'] === Subscription::SIGNED) {
			return Subscription::RENEWED_SIGNED;
		}

		return ($this['declinedAt'] !== NULL) ? Subscription::RENEWED_DECLINED : Subscription::RENEWED_UNSIGNED;

	}

	/**
	 * Une invitation se relance une fois par jour au plus (`SubscriptionLib::remindRenewal()`).
	 */
	public function isInvitedToday(): bool {

		$this->expects(['invitedAt']);

		return ($this['invitedAt'] !== NULL and substr($this['invitedAt'], 0, 10) === \Clock::date());

	}

	/**
	 * Les chèques à remettre se relancent une fois par jour au plus (`SubscriptionPaymentLib::remindChecks()`).
	 */
	public function isChecksRemindedToday(): bool {

		$this->expects(['checksRemindedAt']);

		return ($this['checksRemindedAt'] !== NULL and substr($this['checksRemindedAt'], 0, 10) === \Clock::date());

	}

	/**
	 * R-50 : l'adhésion est exigée à l'engagement quand le collectif la demande, et une souscription
	 * déjà en cours n'est pas touchée quand elle expire. Deux questions et non une :
	 * - l'adhérent est-il adhérent aujourd'hui (`acceptMembershipRunning()`) : c'est ce que disent les
	 *   écrans qui remplacent « Souscrire » par la cotisation à régler, et l'adhésion en cours est ce
	 *   que l'adhérent renouvelle lui-même en souscrivant ;
	 * - son adhésion couvre-t-elle la saison qu'il souscrit (`acceptMembershipCovering()`), jusqu'à
	 *   sa première distribution (`getMembershipDate()`) : c'est ce que l'étape `customer.membership`
	 *   exige de celui qu'on inscrit.
	 */
	public function acceptMembershipRunning(\selling\Customer $eCustomer): bool {

		$this->expects(['membershipRequired', 'cCustomerMembershipValid']);

		return (
			$this['membershipRequired'] === FALSE or
			$this['cCustomerMembershipValid']->offsetExists($eCustomer['id'])
		);

	}

	public function acceptMembershipCovering(\selling\Customer $eCustomer, string $date): bool {

		$this->expects(['membershipRequired', 'cCustomerMembershipValid']);

		return (
			$this['membershipRequired'] === FALSE or
			(
				$this['cCustomerMembershipValid']->offsetExists($eCustomer['id']) and
				$this['cCustomerMembershipValid'][$eCustomer['id']]['endAt'] >= $date
			)
		);

	}

	/**
	 * La date que l'adhésion doit couvrir pour souscrire : la première distribution que la souscription
	 * peut prendre (`SubscriptionLib::getMembershipDate()`), à partir de son début, place libre comprise
	 * (`SubscriptionLib::prepareStart()`).
	 */
	public function getMembershipDate(): string {

		$this->expects(['cDistributionContract', 'startAt']);

		return SubscriptionLib::getMembershipDate($this['cDistributionContract'], $this['startAt']);

	}

	/** Une souscription signée ne se supprime plus, elle se résilie. */
	public function acceptDelete(): bool {

		$this->expects(['status']);

		return ($this['status'] === Subscription::DRAFT);

	}

	/**
	 * Une absence se pose sur une souscription signée, comme sur chacune de ses dates
	 * (`SubscriptionDistribution::acceptAbsent()`, qui repose cette règle-ci).
	 *
	 * Jamais sur une commande par date : l'adhérent y met la date à zéro. Un report déplacerait les
	 * cases de chaque produit d'une date à l'autre, ce que `postponedTo` ne sait pas porter.
	 */
	public function acceptAbsent(): bool {

		$this->expects(['status', 'contract' => ['profile']]);

		return (
			$this->acceptWrite() and
			$this['status'] === Subscription::SIGNED and
			$this['contract']['profile'] !== Contract::ORDER_BY_DATE
		);

	}

	public function assertAbsent(): bool {
		return ($this->acceptAbsent() and $this->canAbsent());
	}

	/**
	 * Le compte des absences laisse encore une place (`absencesLeft`, `NULL` sans minimum au contrat).
	 * Sans place, un geste « Je ne viendrai pas » ne mènerait qu'au refus `absent.exhausted`, donc
	 * les jetons et l'accueil ne l'ouvrent pas. La règle reste hors d'`acceptAbsent()` : le panneau
	 * ouvert par son adresse et la pose envoyée quand même doivent dire ce refus, pas un accès refusé.
	 */
	public function hasAbsencesLeft(): bool {

		$this->expects(['absencesLeft']);

		return ($this['absencesLeft'] !== 0);

	}

	public function assertSign(?int $kept = NULL, SubscriptionRequest $eSubscriptionRequestChange = new SubscriptionRequest()): bool {
		return ($this->acceptSign($kept, $eSubscriptionRequestChange) and $this->canSign());
	}

	public function assertCancel(string $side = Subscription::PRODUCER): bool {
		return ($this->acceptCancel() and $this->canActAs($side));
	}

	/**
	 * Le second adhérent quitte le partage seul, sans demande au producteur ni accord du titulaire
	 * (arbitrage sur G10-11) : il ne règle rien, et la souscription revient entière au
	 * titulaire. Ni le titulaire ni le producteur ne passent par ce droit, qui retirent le second
	 * adhérent par la fiche du producteur.
	 */
	public function canLeaveShare(): bool {

		$this->expects(['customerSecond']);

		return ($this['customerSecond']->notEmpty() and $this['customerSecond']->canPublic());

	}

	public function acceptLeaveShare(): bool {

		$this->expects(['customerSecond']);

		return ($this->acceptWrite() and $this['customerSecond']->notEmpty());

	}

	public function assertLeaveShare(): bool {
		return ($this->acceptLeaveShare() and $this->canLeaveShare());
	}

	/**
	 * L'annonce du départ du second adhérent se ferme par le titulaire, à qui elle s'adresse : le
	 * producteur et le collectif ne la lisent pas.
	 */
	public function canDismissShareLeft(): bool {

		$this->expects(['customer']);

		return $this['customer']->canPublic();

	}

	public function acceptDismissShareLeft(): bool {

		$this->expects(['secondLeftName']);

		return ($this['secondLeftName'] !== NULL);

	}

	public function assertDismissShareLeft(): bool {
		return ($this->acceptDismissShareLeft() and $this->canDismissShareLeft());
	}

	public function assertDelete(): bool {
		return ($this->acceptDelete() and $this->canWrite());
	}

	public function assertUpdatePayment(string $side = Subscription::PRODUCER): bool {
		return ($this->acceptUpdatePayment() and $this->canActAs($side));
	}

	public static function properties(\PropertyList $l): void {

		// Le nombre de règlements se juge sur le contrat de la liste réduite, plein, et non sur
		// `$this['contract']`, qui arrive nu du POST : le cast d'une propriété déléguée ne retient que
		// l'identifiant posté (`framework/core/Module.php`). Un contrat refusé par `subscribable` ne se
		// lit pas : le refus est déjà dit sur son champ. Le mode effectif est celui
		// du contrat, sauf la dérogation qu'un changement de formule reprend avant `build()`
		// (`SubscriptionLib::getNewForChange()`).
		$l->property('paymentCount')
			->addAfterCheck('offered', function(?int $paymentCount, \PropertyList $l): bool {

				if($paymentCount === NULL) {
					return TRUE;
				}

				// Le changement de règlement d'une souscription signée lit le contrat de l'élément, chargé
				// en entier et que le POST ne porte pas. Les cartes restent postées sous un autre mode,
				// qui ne lit pas le nombre (`SubscriptionLib::update()`).
				if($l->for === 'update') {

					$l->skipIfInvalid(['paymentMode']);
					$l->expectsBuilt('paymentMode');

					return (
						($this['paymentMode'] !== NULL and Contract::isScheduleMode($this['paymentMode']) === FALSE) or
						$this['contract']->offersPaymentCount($paymentCount, $this['paymentMode'])
					);

				}

				// L'aperçu d'un geste ne construit pas le contrat, qu'il a déjà passé par sa porte et posé
				// seul dans la liste (`SubscriptionLib::preparePlanned()`).
				$l->skipIfInvalid(['contract']);

				$this->expects(['cContractSubscribable', 'paymentMode']);

				$eContract = $this['cContractSubscribable'][$this['contract']['id']];

				return $eContract->offersPaymentCount($paymentCount, $this['paymentMode']);

			});

		// La borne inter-collectif porte sur quatre propriétés à la fois, et c'est la raison d'être de
		// ces étapes : `Customer::canPublic()` ne pèse que l'utilisateur connecté et non la structure
		// qui porte la fiche, donc rien dans `canWrite()` n'empêche de poster le contrat, la fiche ou
		// le point de retrait de l'AMAP B sur une souscription de l'AMAP A. Chaque liste est réduite
		// par le Lib avant `build()` : un droit pèse l'acteur, jamais la légitimité de ce qui est posté.
		//
		// `full` et `held` lisent la personne engagée : `skipIfInvalid()` y passe avant
		// `expectsBuilt()`, parce qu'une fiche refusée n'est pas construite et que `expectsBuilt()`
		// ajouterait alors au refus de la fiche un faux refus du contrat.
		$l->property('contract')
			->addAfterCheck('subscribable', function(Contract $eContract): bool {

				$this->expects(['cContractSubscribable']);

				return $this['cContractSubscribable']->offsetExists($eContract['id']);

			})
			// La personne engagée se lit avant le contrat (`getPropertiesCreate()`) : c'est elle qui dit
			// si la place proposée à la personne connectée compte comme libre (`prepareCreate()`).
			->addAfterCheck('full', function(Contract $eContract, \PropertyList $l): bool {

				$l->skipIfInvalid(['customer']);
				$l->expectsBuilt('customer');

				$this->expects(['customer', 'cCustomerOnline', 'placesLeft', 'placesLeftOther']);

				$placesLeft = $this['cCustomerOnline']->offsetExists($this['customer']['id'])
					? $this['placesLeft']
					: $this['placesLeftOther'];

				// Le refus dépend de la personne engagée, pour qui la place qu'on lui propose reste libre :
				// il se rattache à son champ, et non au contrat, qu'elle ne choisit pas dans le formulaire.
				if($placesLeft !== NULL and $placesLeft <= 0) {
					throw new \FailException('amap\Subscription::contract.full', wrapper: 'customer');
				}

				return TRUE;

			})
			// R-18 laisse l'inscripteur engager plusieurs fois la même personne, pas la personne se
			// souscrire une seconde fois : l'adresse de sélection rouverte, le retour arrière ou deux
			// envois rapprochés lui feraient payer deux paniers sans qu'elle l'ait choisi. La liste ne
			// porte que les fiches de la personne connectée, et `SubscriptionLib::create()` la relit
			// sous le verrou du contrat.
			->addAfterCheck('held', function(Contract $eContract, \PropertyList $l): bool {

				$l->skipIfInvalid(['customer']);
				$l->expectsBuilt('customer');

				$this->expects(['cCustomerHeld', 'customer']);

				return ($this['cCustomerHeld']->offsetExists($this['customer']['id']) === FALSE);

			});

		$l->property('customer')
			->addAfterCheck('owned', function(\selling\Customer $eCustomer): bool {

				$this->expects(['cCustomerSubscriber']);

				return $this['cCustomerSubscriber']->offsetExists($eCustomer['id']);

			})
			// R-50 sur la personne engagée, quel que soit le contrat : le collectif exige l'adhésion
			// pour tous ses contrats à la fois. Sur le champ et non sur le contrat, pour que le refus
			// se lise sous l'adhérent que le producteur vient de choisir.
			//
			// L'adhésion doit couvrir la saison souscrite. Une adhésion en cours qui ne la couvre pas
			// suffit à l'adhérent qui souscrit pour lui-même en un passage, et à lui seul : il la
			// renouvelle en s'engageant (`SubscriptionLib::subscribe()`, `membershipRenewable`). Il se
			// lit dans `cCustomerOnline`, et non par `canPublic()` : après le cast, la fiche n'est que
			// l'identifiant posté, sans `user`.
			->addAfterCheck('membership', function(\selling\Customer $eCustomer): bool {

				$this->expects(['membershipRequired', 'cCustomerMembershipValid', 'cCustomerOnline', 'membershipRenewable', 'contract' => ['producer' => ['amap']]]);

				if(
					$this->acceptMembershipCovering($eCustomer, $this->getMembershipDate()) or
					(
						$this['membershipRenewable'] and
						$this->acceptMembershipRunning($eCustomer) and
						$this['cCustomerOnline']->offsetExists($eCustomer['id'])
					)
				) {
					return TRUE;
				}

				// Le message nomme le bureau à qui s'adresser, ou mène le bureau lui-même à l'adhésion de
				// cet adhérent. Le collectif voyage par l'exception : une étape qui rend FALSE ne passe au
				// message que l'élément, dont `build()` remplace ensuite le contrat par celui, nu, que le
				// cast fabrique de l'identifiant posté.
				throw new \FailException('amap\Subscription::customer.membership', ['eStructureAmap' => $this['contract']['producer']['amap'], 'eCustomer' => $eCustomer]);

			});

		$l->property('customerSecond')
			->addAfterCheck('owned', function(\selling\Customer $eCustomerSecond): bool {

				if($eCustomerSecond->empty()) {
					return TRUE;
				}

				$this->expects(['cCustomerAmap']);

				return $this['cCustomerAmap']->offsetExists($eCustomerSecond['id']);

			})
			// R-23 : le second adhérent est quelqu'un d'autre. Deux fois la même personne ne partage
			// rien et fait porter deux fois la même ligne à l'espace client.
			->addAfterCheck('duplicate', function(\selling\Customer $eCustomerSecond, \PropertyList $l): bool {

				if($eCustomerSecond->empty()) {
					return TRUE;
				}

				// Le premier adhérent refusé n'est pas posé : la comparaison ne se fait pas, et son refus
				// reste le seul sous le formulaire.
				$l->skipIfInvalid(['customer']);

				$this->expects(['customer']);

				return ($eCustomerSecond->is($this['customer']) === FALSE);

			});

		// La formule dépend du profil, que le schéma ne connaît pas : la colonne est nullable pour la
		// commande par date, dont chaque case de la grille porte son produit, et une saison de paniers
		// l'exige toujours. Une étape par profil, chacune nommée d'après ce qu'elle refuse.
		//
		// Le profil est celui que `SubscriptionLib::prepareCreate()` ou `prepareUpdate()` a posé : le
		// contrat construit à la création n'est que l'identifiant posté, sans réglage à lire.
		//
		// La souscription pointe le produit et non la ligne du contrat : rien au schéma n'empêche de
		// poster un produit que le contrat ne retient pas, et aucune clé étrangère ne pourra jamais le
		// faire. La liste réduite est la seule règle, et elle ne juge qu'une formule posée.
		$l->property('product')
			->addAfterCheck('missing', function(\product\Product $eProduct): bool {

				$this->expects(['profile']);

				return ($this['profile'] === Contract::ORDER_BY_DATE or $eProduct->notEmpty());

			})
			->addAfterCheck('unexpected', function(\product\Product $eProduct): bool {

				$this->expects(['profile']);

				return ($this['profile'] !== Contract::ORDER_BY_DATE or $eProduct->empty());

			})
			->addAfterCheck('selectable', function(\product\Product $eProduct): bool {

				$this->expects(['cContractProduct']);

				return ($eProduct->empty() or $this['cContractProduct']->offsetExists($eProduct['id']));

			})
			->addAfterCheck('priced', function(\product\Product $eProduct): bool {

				$this->expects(['cContractProduct']);

				return (
					$eProduct->empty() or
					$this['cContractProduct']->offsetExists($eProduct['id']) === FALSE or
					$this['cContractProduct'][$eProduct['id']]['price'] !== NULL
				);

			})
			// Une ligne négative, consigne ou remise, est une ligne permise du contrat, mais une
			// souscription de paniers de saison ne porte qu'un produit : son total par distribution est
			// ce prix multiplié par les parts, et celui de la saison ce même total à chaque date. C'est
			// ce total sous zéro qui se refuse (D2). Quand aucune formule offerte n'a de prix positif
			// ou nul, choisir un autre produit ne lèverait pas le refus : `unsubscribable` le dit
			// avant `negative`, qui ne parle que de ce produit.
			->addAfterCheck('unsubscribable', function(\product\Product $eProduct): bool {

				$this->expects(['cContractProduct', 'cContractProductOffered']);

				return (
					$eProduct->empty() or
					$this['cContractProduct']->offsetExists($eProduct['id']) === FALSE or
					$this['cContractProduct'][$eProduct['id']]->isPriceNegative() === FALSE or
					$this['cContractProductOffered']->find(fn(ContractProduct $eContractProduct) => $eContractProduct->isPriceZeroOrMore(), limit: 1)->notEmpty()
				);

			})
			->addAfterCheck('negative', function(\product\Product $eProduct): bool {

				$this->expects(['cContractProduct']);

				return (
					$eProduct->empty() or
					$this['cContractProduct']->offsetExists($eProduct['id']) === FALSE or
					$this['cContractProduct'][$eProduct['id']]->isPriceNegative() === FALSE
				);

			})
			// Chaque panier de la souscription deviendrait une ligne de vente sans taux
			->addAfterCheck('vat', function(\product\Product $eProduct): bool {

				$this->expects(['cContractProduct']);

				return (
					$eProduct->empty() or
					$this['cContractProduct']->offsetExists($eProduct['id']) === FALSE or
					$this['cContractProduct'][$eProduct['id']]['product']->acceptVatRate()
				);

			});

		// Une souscription prend une place par part quand sa formule porte sa quantité
		// (`SubscriptionLib::getPlacesFor()`), et `contract.full` ne dit que le contrat déjà plein :
		// l'étape pèse les places qu'elle ajoute, toutes pour une souscription neuve, la différence
		// avec celles qu'elle tient pour une signée qui change de formule ou de parts. Une baisse
		// passe toujours, même sur un contrat au-delà de ses places.
		//
		// Seuls les deux formulaires la jugent, la création et le changement de formule
		// (`PropertyList` `create` et `update`). La reconduction et la souscription née d'un
		// changement accepté construisent sans liste : un brouillon reconduit ne prend aucune place,
		// et la différence d'un changement se pèse à la signature (`SubscriptionRequestLib::sign()`).
		// L'aperçu construit en `create` sans la personne engagée ni le contrat, et n'a rien à peser.
		// Une formule à la pièce se souscrit en parts entières : une demi-part y serait une demi-pièce
		// par distribution, que le producteur ne peut pas servir. La reconduction rebâtit `number` sur
		// les parts d'avant et passe par la même étape.
		$l->property('number')
			->addAfterCheck('integer', function(float $number, \PropertyList $l): bool {

				if($l->isBuilt(['product']) === FALSE) {
					return TRUE;
				}

				$l->skipIfInvalid(['product']);

				$this->expects(['product', 'cContractProduct']);

				if(
					$this['product']->empty() or
					$this['cContractProduct']->offsetExists($this['product']['id']) === FALSE
				) {
					return TRUE;
				}

				return (
					$this['cContractProduct'][$this['product']['id']]['product']['unit']->isInteger() === FALSE or
					floor($number) === $number
				);

			})
			->addAfterCheck('full', function(float $number, \PropertyList $l): bool {

				if($l->for === 'create') {

					if($l->isBuilt(['customer', 'contract']) === FALSE) {
						return TRUE;
					}

					// Un contrat déjà plein se dit par `contract.full`, une fois.
					$l->skipIfInvalid(['customer', 'contract', 'product']);

					$this->expects(['customer', 'cCustomerOnline', 'placesLeft', 'placesLeftOther', 'cContractProduct']);

					$placesLeft = $this['cCustomerOnline']->offsetExists($this['customer']['id'])
						? $this['placesLeft']
						: $this['placesLeftOther'];
					$placesHeld = 0;

				} else if($l->for === 'update') {

					$l->skipIfInvalid(['product']);

					$this->expects(['placesLeft', 'placesHeld', 'cContractProduct']);

					$placesLeft = $this['placesLeft'];
					$placesHeld = $this['placesHeld'];

				} else {
					return TRUE;
				}

				if($placesLeft === NULL) {
					return TRUE;
				}

				$placesAdded = SubscriptionLib::getPlacesByFormula($this['cContractProduct'], $this['product'], $number) - $placesHeld;

				if($placesAdded > 0 and $placesLeft < $placesAdded) {
					throw new \FailException('amap\Subscription::number.full', ['placesLeft' => $placesLeft]);
				}

				return TRUE;

			});

		$l->property('shopPoint')
			->addAfterCheck('served', function(\shop\Point $eShopPoint): bool {

				$this->expects(['cShopPointServed']);

				return $this['cShopPointServed']->offsetExists($eShopPoint['id']);

			});

		// Les dates cochées, qu'aucune colonne ne porte : la seule étape est le maximum, et elle pèse
		// la liste que `SubscriptionLib::prepareKept()` a bornée au jeu du contrat, pas les
		// identifiants postés, dont un étranger au contrat ne compterait pour rien. Le minimum d'absences
		// du contrat borne à ce nombre les paniers et le montant de la saison
		// (`SubscriptionLib::getDistributionsKeptMax()`), et une date de plus ferait payer à l'adhérent
		// un panier que le producteur n'a pas prévu.
		$l->property('kept')
			->addAfterCheck('maximum', function(): bool {

				$this->expects(['cDistributionKept', 'keptMax']);

				return ($this['keptMax'] === NULL or $this['cDistributionKept']->count() <= $this['keptMax']);

			});

		// L'engagement lui-même, et c'est la seule propriété du lot dont le refus n'est pas une
		// question de légitimité : un `bool` accueille ses deux valeurs, donc rien au schéma ne
		// distingue une case cochée d'une case laissée vide. `replaceCheck` et non `addAfterCheck` :
		// la règle couvre ce que le schéma vérifie, une case non postée arrivant ici à `FALSE`, que
		// le contrôle refuse comme il refuse une case décochée.
		//
		// ⚠️ Les deux sortent des listes du Lib sans que ces étapes deviennent mortes : `sign()` les
		// construit hors liste, et c'est le seul geste qui les demande.
		$l->property('acceptCharter')->replaceCheck(fn(?bool $value): bool => ($value === TRUE));

		// Une case signe d'un coup les contrats d'un envoi qui en porte plusieurs (`subscribeSelection()`,
		// qui la construit sous la liste `selection`) : son refus les nomme tous, sous l'étape
		// `selection`, et le contrôle s'efface devant elle pour que le refus ne se dise pas deux fois.
		$l->property('acceptConditions')
			->replaceCheck(fn(?bool $value, \PropertyList $l): bool => ($value === TRUE or $l->for === 'selection'))
			->addAfterCheck('selection', fn(?bool $value, \PropertyList $l): bool => ($value === TRUE or $l->for !== 'selection'));

		// Les deux bornes de la souscription tardive (R-19) : la fin ne tombe pas avant la veille du
		// début, et la période tient dans celle du contrat. La veille est la période vide d'une
		// souscription résiliée sans aucune distribution (`getEndAtEmpty()`), que seule une souscription
		// qui n'a encore rien livré peut prendre : une distribution livrée reste due. La lecture de la
		// voisine se fait sur l'élément, qui porte ses deux dates avant tout `build()` : `expectsBuilt()`
		// y lèverait dès qu'une route ne poste que l'une des deux. Et comme `startAt` n'est dans aucune
		// liste construite, aucune des étapes n'a de `skipIfInvalid()` à poser : `skipIfInvalid()` ne
		// saute que sur une propriété **construite et refusée** (`framework/core/Data.php`), donc il n'y
		// aurait ici rien à sauter.
		$l->property('endAt')
			->addAfterCheck('consistency', function(string $endAt): bool {

				return ($endAt >= $this->getEndAtEmpty());

			})
			->addAfterCheck('delivered', function(string $endAt): bool {

				// Une fin sur une date de la souscription garde au moins cette date, donc tout ce qui a été
				// livré avant elle : seule la période vide demande ce que la souscription a livré, que
				// `SubscriptionLib::cancel()` lit avant de construire.
				if($endAt >= $this['startAt']) {
					return TRUE;
				}

				$this->expects(['hasDelivered']);

				return ($this['hasDelivered'] === FALSE);

			})
			->addAfterCheck('within', function(string $endAt): bool {

				$this->expects(['startAt', 'contract' => ['startAt', 'endAt']]);

				return (
					$this['startAt'] >= $this['contract']['startAt'] and
					$endAt <= $this['contract']['endAt']
				);

			});

		// Le début qu'a lu la page d'un renouvellement que la place libre recale, que `sign()` construit
		// hors liste et compare, sous le verrou du contrat, au début qu'il s'apprête à écrire
		// (`startAtSigned`). Une place qui a bougé entre la lecture et l'envoi ferait signer d'autres
		// dates et un autre montant que ceux que la page annonçait.
		$l->property('startAt')
			->addAfterCheck('placeMoved', function(string $startAt): bool {

				$this->expects(['startAtSigned']);

				return ($startAt === $this['startAtSigned']);

			});

		// Une souscription n'entre dans l'échéancier ni n'en sort avec une échéance notée réglée
		// (`SubscriptionPaymentLib::hasPaidByModeChange()`), le mode effectif jugé, rejugé sous verrou à
		// l'écriture (`SubscriptionLib::update()`).
		$l->property('paymentMode')
			->addAfterCheck('paid', fn(?string $paymentMode): bool => (
				$this->exists() === FALSE or
				SubscriptionPaymentLib::hasPaidByModeChange(new SubscriptionModel()->whereId($this), fn(Subscription $eSubscription) => $paymentMode ?? $eSubscription['contract']['paymentMode'], FALSE) === FALSE
			));

		// Une souscription suit son contrat pour le mode et le rythme ensemble, ou pour aucun des deux.
		// Un rythme posé hors du mode facture n'aurait pas de sens et masquerait celui du contrat le
		// jour où le producteur rendrait la souscription au contrat, donc il retombe à vide ; en mode
		// facture, il est exigé, la souscription ne suivant plus le contrat.
		$l->property('invoicing')
			->addAfterCast('mode', function(?string &$invoicing, \PropertyList $l): bool {

				$l->skipIfInvalid(['paymentMode']);
				$l->expectsBuilt('paymentMode');

				if($this['paymentMode'] !== Subscription::INVOICE) {
					$invoicing = NULL;
				}

				return TRUE;

			})
			->addAfterCheck('missing', fn(?string $invoicing): bool => ($this['paymentMode'] !== Subscription::INVOICE or $invoicing !== NULL));

		// Ce que devient la souscription quand le bureau retire de l'AMAP son adhérent ou son producteur.
		// Pas de colonne : garder ne change rien, et annuler s'écrit en demande au producteur
		// (`CustomerLib::retire()`, `ProducerLib::retire()`), qui ne se pose que si la porte de
		// l'annulation l'accepte, relue à l'envoi.
		$l->property('leave')
			->replaceCast(function(mixed &$leave): bool {

				if(is_string($leave) === FALSE) {
					$leave = NULL;
				}

				return TRUE;

			})
			->replaceCheck(fn(?string $leave): bool => in_array($leave, [CustomerLib::LEAVE_KEEP, CustomerLib::LEAVE_CANCEL], TRUE))
			->addAfterCheck('cancel', function(string $leave): bool {

				$this->expects(['eSubscriptionRequestCancel']);

				return ($leave === CustomerLib::LEAVE_KEEP or $this['eSubscriptionRequestCancel']->acceptCancel());

			})
			->replaceSet(function(string $leave): void {
				$this['leave'] = $leave;
			});

		// Le côté qui fait un changement de formule ou de règlement, posté par le panneau d'après
		// l'adresse de la fiche (`origin`). Pas de colonne : il décide seulement de qui est prévenu
		// (`SubscriptionLib::update()`, qui le retire de la liste écrite). Jugé ici, avant toute écriture,
		// parce qu'un côté posté sans droit enverrait au nom de l'AMAP un e-mail qu'elle n'a pas voulu.
		//
		// Un geste posté sans côté est celui du producteur, comme partout où le côté se passe par défaut
		// (`assertUpdatePayment()`, `urlUpdatePayment()`) : seul le bureau a besoin de se nommer, et un
		// membre du bureau qui ne le fait pas est refusé par `act` sans rien écrire.
		$l->property('side')
			->replaceCast(function(mixed &$side): bool {

				$side ??= Subscription::PRODUCER;

				return is_string($side);

			})
			->replaceCheck(fn(string $side): bool => in_array($side, [Subscription::PRODUCER, Subscription::AMAP], TRUE))
			->addAfterCheck('act', fn(string $side): bool => $this->canActAs($side))
			->replaceSet(function(string $side): void {
				$this['side'] = $side;
			});

		// Prévenir l'adhérent, le oui ou non du panneau du bureau. Le panneau du producteur ne le pose pas,
		// et un champ absent vaut non : le producteur ne prévient personne de ses gestes.
		$l->property('notify')
			->replaceCast(function(mixed &$notify): bool {

				$notify = ($notify === '1');

				return TRUE;

			})
			->replaceSet(function(bool $notify): void {
				$this['notify'] = $notify;
			});

		// Le côté qui résilie, seule source de qui est prévenu et de ce que la fiche écrit. Vide n'est
		// admis qu'en base, pour les résiliations d'avant la colonne. Une résiliation postée sans côté
		// est celle du producteur, comme pour `side`.
		$l->property('canceledBy')
			->replaceCast(function(mixed &$canceledBy): bool {

				$canceledBy ??= Subscription::PRODUCER;

				return TRUE;

			})
			// Vide à l'envoi, la colonne nullable l'accepte : seul le geste le refuse.
			// Le statut reste à l'écriture conditionnelle de `SubscriptionLib::cancel()` : le second geste
			// d'une double résiliation y arrive et n'écrit rien, au lieu d'un refus sur un geste réussi.
			->addAfterCheck('side', fn(?string $canceledBy): bool => ($canceledBy !== NULL and $this->canActAs($canceledBy)));

	}

}
?>
