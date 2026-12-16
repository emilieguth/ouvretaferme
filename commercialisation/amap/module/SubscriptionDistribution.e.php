<?php
namespace amap;

/**
 * Une date engagée par une souscription : l'instantané signé du calendrier, et non sa projection.
 *
 * Le contrat, lui, ne retient que les dates qu'il écarte : ses distributions se dérivent de son
 * producteur et de sa période (`ContractLib::getDistributionsByContract()`), et ce jeu continue de
 * bouger après la signature. La souscription écrit parce qu'elle engage : une absence, une quantité
 * ajustée et un report sont des faits propres à une ligne, qu'aucune requête sur le calendrier ne
 * peut rendre.
 *
 * `number` vide dit « la quantité de la souscription », une valeur dit « ajustée » : c'est l'endroit
 * où R-29 additionne, le `UNIQUE(subscription, distribution)` garantissant qu'il n'y a jamais deux
 * lignes pour la même date. Une ligne `ABSENT` ne s'efface donc pas, sans quoi un report ne
 * s'annulerait plus.
 */
class SubscriptionDistribution extends SubscriptionDistributionElement {

	/**
	 * La souscription voyage entière, comme le poste sur `Volunteer` : les deux portes et l'état la
	 * lisent, et aucun appelant ne peut deviner cette liste. La date d'accueil d'un report ne descend
	 * qu'avec le jour qu'elle porte, seul à s'afficher.
	 */
	public static function getSelection(): array {

		return parent::getSelection() + [
			'subscription' => Subscription::getSelection(),
			'distribution' => Distribution::getSelection(),
			'postponedTo' => ['status', 'shopDate' => ['deliveryDate']],
			'holderStatus' => self::getHolderStatusSql(),
			'holderCanceledAt' => self::getHolderCanceledAtSql(),
			'postponedToHolderStatus' => self::getHolderStatusSql('m1.postponedTo'),
			'unserved' => self::getUnservedSql(0)
		];

	}

	/**
	 * La date que la naissance des ventes a marquée (`saleCreatedAt`) et qu'aucune ligne de vente
	 * vivante ne sert plus : le producteur a annulé ou supprimé la vente de l'adhérent, ou en a retiré
	 * la ligne de la souscription. Pour cet adhérent, c'est une date annulée, passée comme à venir
	 * (décision du 25/11) : elle sort du montant et des paniers servis comme une date que le
	 * producteur a annulée.
	 *
	 * La date lue est celle qui sert le panier (`getDistributionServed()`) : la date d'accueil d'un
	 * report, sinon la sienne quand elle est retenue. Une absence et un panier déduit ne sont servis
	 * nulle part, donc jamais non servis. Une ligne de vente non annulée suffit, quel que soit son
	 * état : une vente expirée sert encore son panier.
	 *
	 * La profondeur est celle de `SubscriptionDistributionLib::getInContractAlias()` : la ligne prend
	 * le préfixe de la requête qui la lit, et les lignes de vente un préfixe qu'aucune requête
	 * englobante ne prend. Les deux se décident ici et non chez l'appelant, qui composerait sinon le
	 * SQL de ce qu'il passe.
	 */
	public static function getUnservedSql(int $depth): \Sql {

		[$line, $item] = match($depth) {
			0 => ['m', 's'],
			1 => ['s', 'x'],
			2 => ['w', 'x']
		};

		$mItem = new \selling\ItemModel()
			->join(new DistributionModel(), $item.'2.id = COALESCE('.$line.'1.postponedTo, '.$line.'1.distribution)')
			->where($item.'1.subscription', new \Sql($line.'1.subscription'))
			->where($item.'1.shopDate', new \Sql($item.'2.shopDate'))
			->where($item.'1.status', '!=', \selling\Sale::CANCELED);

		return new \Sql(
			'('.$line.'1.saleCreatedAt IS NOT NULL'.
			' AND '.$line.'1.status != '.self::model()->format(self::DEDUCTED).
			' AND ('.$line.'1.postponedTo IS NOT NULL OR '.$line.'1.status = '.self::model()->format(self::KEPT).')'.
			' AND NOT '.$mItem->existsSql($item).')',
			'bool'
		);

	}

	/**
	 * Ce que le producteur du contrat fait de la date de la ligne (`DistributionHolder::status`), lu
	 * dans la même requête que la ligne : chaque porte d'une ligne en a besoin, une livraison annulée
	 * ne laissant plus poser d'absence ni émarger, et c'est la seule façon de ne pas le demander à
	 * chaque appelant. `NULL` quand le producteur ne tient pas la date.
	 *
	 * Sur `m1.postponedTo`, c'est ce que le producteur fait de la date d'accueil d'un report : une date
	 * que le bureau lui propose n'accueille le panier qu'une fois acceptée (G9-21 T2).
	 *
	 * Les tables citées partent de `new XxxModel()` : la citation se rend dans la requête de la
	 * ligne, et un modèle singleton y effacerait la condition posée (`getSql()`).
	 *
	 * ⚠️ La colonne se nomme par son alias et non par son nom : une requête jointe préfixe sa
	 * sélection par `m` quel que soit le préfixe de la citation (`buildSelectionJoin()`,
	 * `framework/core/Module.php`), et `status` se lirait alors sur la ligne de la requête qui cite.
	 */
	public static function getHolderStatusSql(string $distribution = 'm1.distribution'): \Sql {
		return self::getHolderSql('status', $distribution);
	}

	/**
	 * L'instant où le producteur du contrat a annulé sa livraison de cette date, lu sur la même ligne
	 * et par la même citation que son état (`getHolderStatusSql()`).
	 */
	public static function getHolderCanceledAtSql(): \Sql {
		return self::getHolderSql('canceledAt', 'm1.distribution');
	}

	private static function getHolderSql(string $property, string $distribution): \Sql {

		return new DistributionHolderModel()
			->select([$property => new \Sql('s1.'.$property)])
			->join(new SubscriptionModel(), 's2.id = m1.subscription')
			->join(new ContractModel(), 's3.id = s2.contract AND s3.producer = s1.producer')
			->where('s1.distribution', new \Sql($distribution))
			->getSql();

	}

	/**
	 * Une date engagée se lit partout où se lit l'engagement qui la porte. La déléguer plutôt que la
	 * recopier laisse une seule règle à un seul endroit ; une recopie dériverait sans que rien ne le
	 * voie.
	 */
	public function canRead(): bool {

		$this->expects(['subscription']);

		return $this['subscription']->canRead();

	}

	public function canWrite(): bool {

		$this->expects(['subscription']);

		return $this['subscription']->canWrite();

	}

	/**
	 * Le droit de poser une absence sur cette date, ou de l'annuler (G3, R-28 et R-63 ter).
	 *
	 * Trois acteurs, et pas jusqu'au même jour. Le producteur pose toujours : ce sont ses ventes, et
	 * c'est lui qu'on prévient à la table ou au téléphone. Le référent qu'il a désigné pose avant le
	 * délai si `absenceBy` le coche, et toujours après, où R-28 et R-63 ter ne laissent que ces deux-là.
	 * L'adhérent, et le second adhérent qui partage le panier (R-23), posent jusqu'au délai si
	 * `absenceBy` les coche, chacun sur ses jeudis quand ils alternent (G9-32 T3). Le bureau ne pose
	 * jamais (R-63 ter) : `Subscription::canRead()` lui ouvre la fiche, rien ici ne lui ouvre le geste.
	 *
	 * ⚠️ `absenceBy` ne règle donc que l'adhérent et le référent, jamais le producteur : R-28 lui
	 * garantit le geste, et un adhérent sans compte (CL-06) n'aurait sinon personne pour le poser à
	 * sa place (règle 2 du cadrage G3, option A). Un ensemble vide est une réponse et non un oubli,
	 * le producteur seul avant le délai, le référent avec lui après (G3-case, tranché le
	 * 05/10).
	 *
	 * Le délai est ici et non dans `acceptAbsent()`, pour la raison écrite sur `acceptWrite()`.
	 */
	public function canAbsent(): bool {

		$this->expects([
			'subscription' => ['contract' => ['absenceDelay', 'producer' => ['absenceBy', 'amap', 'producer']], 'customer', 'customerSecond', 'secondPickup', 'secondFrom'],
			'distribution' => ['shopDate' => ['deliveryDate']]
		]);

		$eSubscription = $this['subscription'];
		$eProducer = $eSubscription['contract']['producer'];

		if($eProducer['producer']->canManage()) {
			return TRUE;
		}

		$open = (\Clock::date() <= $this->getAbsenceDeadline());

		if(in_array($eProducer['id'], ReferentLib::getMemorizedProducerIdsByAmap($eProducer['amap']), TRUE)) {

			if($open === FALSE or $eProducer['absenceBy']->value(Producer::REFERENT)) {
				return TRUE;
			}

		}

		return (
			$open and
			$eProducer['absenceBy']->value(Producer::CUSTOMER) and
			$eSubscription->getPickupCustomers($this['distribution']['shopDate']['deliveryDate'])->find(fn(\selling\Customer $eCustomer) => $eCustomer->canPublic())->notEmpty()
		);

	}

	/**
	 * Le dernier jour où l'adhérent pose encore une absence sur cette date. Un délai à zéro la laisse
	 * ouverte jusqu'au jour même, comme le réglage l'annonce.
	 */
	public function getAbsenceDeadline(): string {

		$this->expects([
			'subscription' => ['contract' => ['absenceDelay']],
			'distribution' => ['shopDate' => ['deliveryDate']]
		]);

		return $this->getDeadline($this['distribution']['shopDate']['deliveryDate']);

	}

	protected function getDeadline(string $deliveryDate): string {
		return $this['subscription']['contract']->getAbsenceDeadline($deliveryDate);
	}

	/**
	 * Une date retenue d'une souscription signée, encore à venir et pas encore émargée, accepte une
	 * absence.
	 *
	 * Un panier émargé est pris : l'absence posée le jour même le reporterait, émargé, sur le rang de
	 * la date d'accueil, à côté d'un panier qui ne l'est pas, et la feuille ne saurait plus ni
	 * émarger ce rang ni l'annuler (`acceptCollect()`, `acceptCollectCancel()`).
	 *
	 * Signée et non brouillon : les dates d'un brouillon se retiennent et s'écartent dans son
	 * formulaire, et il n'engendre aucune vente à reprendre. C'est la règle de la souscription
	 * (`Subscription::acceptAbsent()`), qui écarte aussi la commande par date, et elle se délègue
	 * plutôt que de se recopier.
	 */
	public function acceptAbsent(): bool {

		$this->expects(['status', 'collectedAt', 'subscription', 'distribution' => ['shopDate' => ['deliveryDate']]]);

		return (
			$this->acceptWrite() and
			$this['subscription']->acceptAbsent() and
			$this['status'] === SubscriptionDistribution::KEPT and
			$this['collectedAt'] === NULL and
			$this['distribution']['shopDate']['deliveryDate'] >= \Clock::date()
		);

	}

	/**
	 * Une absence s'annule tant que sa date est à venir, et tant que celle qui accueille le report
	 * l'est aussi : un panier reporté déjà remis ne se reprend pas (CL-56). La vente livrée de la date
	 * d'accueil, elle, se refuse au geste, où `SaleLib::getBlocking()` la nomme.
	 *
	 * Une date décochée à la souscription n'a pas de ligne, elle n'est pas prise (R26,
	 * `SubscriptionDistributionLib::createBySubscription()`) et ne se reprend donc pas ici.
	 */
	public function acceptKeep(): bool {

		$this->expects([
			'status', 'subscription' => ['status'],
			'distribution' => ['shopDate' => ['deliveryDate']],
			'postponedTo'
		]);

		return (
			$this->acceptWrite() and
			$this['subscription']['status'] === Subscription::SIGNED and
			$this['status'] === SubscriptionDistribution::ABSENT and
			$this['distribution']['shopDate']['deliveryDate'] >= \Clock::date() and
			(
				$this['postponedTo']->empty() or
				$this['postponedTo']['shopDate']['deliveryDate'] >= \Clock::date()
			)
		);

	}

	/**
	 * Une date accueille le report de celle-ci (§ 9 du cadrage G3) : une date du contrat,
	 * donc active, dans la période de la souscription, autre que la date quittée, antérieure comprise,
	 * encore dans son propre délai de prévenance, et que la souscription retient en `KEPT`. Une date où
	 * l'adhérent est absent ne reçoit jamais de panier (D1 de la contre-recette, le 03/10) :
	 * le panier y attendrait quelqu'un qui ne vient pas. Une date sans ligne non plus : décochée à la
	 * souscription, elle n'est pas prise (R26), et une date que le producteur tient après la
	 * signature n'en a pas davantage, seule la création semant les lignes. Le panneau propose les
	 * dates que cette règle accepte (`SubscriptionDistributionLib::getHosts()`), et l'étape
	 * `postponedTo.host` la repose sur ce qui est posté.
	 */
	public function acceptHost(Distribution $eDistribution): bool {

		$this->expects([
			'distribution', 'distributionsKept',
			'subscription' => ['startAt', 'endAt', 'contract' => ['absenceDelay']]
		]);

		$deliveryDate = $eDistribution['shopDate']['deliveryDate'];

		return (
			$eDistribution->is($this['distribution']) === FALSE and
			in_array($eDistribution['id'], $this['distributionsKept'], TRUE) and
			$this->getDeadline($deliveryDate) >= \Clock::date() and
			$deliveryDate >= $this['subscription']['startAt'] and
			$deliveryDate <= $this['subscription']['endAt']
		);

	}

	/**
	 * Une date laisse partir son panier quand elle n'accueille pas celui d'une autre date de la
	 * souscription (D2 de la contre-recette, le 03/10). Tant que l'absence d'origine tient,
	 * une absence ici perdrait le panier reporté ou le reporterait une seconde fois : la règle la plus
	 * simple est de faire annuler d'abord l'absence d'origine.
	 *
	 * Rangée à part d'`acceptAbsent()` parce que le panneau du jeton s'ouvre quand même sur cette date
	 * pour dire la raison, et que la paire de la page le refuserait. La pose la repèse
	 * (`SubscriptionDistributionLib::absent()`, refus `absent.hosted`).
	 */
	public function acceptRelease(): bool {

		$this->expects(['eSubscriptionDistributionHosted']);

		return $this['eSubscriptionDistributionHosted']->empty();

	}

	/**
	 * La distribution où cette ligne est servie : celle qui accueille son report quand l'adhérent s'est
	 * absenté ou que le producteur a reporté sa livraison, sinon la sienne quand elle est retenue,
	 * aucune pour une absence déduite ni pour un panier déduit, qui garde sa date d'accueil pour la
	 * trace.
	 *
	 * Un report ne sert son panier que si sa ligne est encore au contrat, la règle du montant : une
	 * ligne dont la date est sortie du contrat (`isWithdrawn()`) n'est plus payée, et la date d'accueil
	 * ne la sert pas. Rien ne s'écrit sur la ligne, qui garde sa date d'accueil : rétablie, sa date
	 * rend ensemble le panier et le montant.
	 *
	 * Une ligne retenue ne lit que `unserved`, et non `isWithdrawn()` : retenue sur une distribution
	 * que le collectif a annulée avant la naissance des ventes, elle garde sa distribution, que les
	 * comptes de l'annulation lisent. Annulée après, la distribution emporte ses ventes, et la ligne
	 * non servie ne sert plus rien.
	 */
	public function getDistributionServed(): Distribution {

		$this->expects(['status', 'distribution', 'postponedTo', 'unserved']);

		if($this['status'] === SubscriptionDistribution::DEDUCTED) {
			return new Distribution();
		}

		if($this['postponedTo']->notEmpty()) {
			return $this->isWithdrawn() ? new Distribution() : $this['postponedTo'];
		}

		return ($this['status'] === SubscriptionDistribution::KEPT and $this['unserved'] === FALSE) ? $this['distribution'] : new Distribution();

	}

	/**
	 * La date est sortie du contrat : le producteur a annulé sa livraison, ou le collectif a annulé la
	 * distribution sans en reporter les paniers. C'est la ligne que la fiche de l'adhérent barre et
	 * nomme par sa cause (G10-12). La condition est celle de `DistributionHolder::getWithdrawnSql()`,
	 * qui chiffre le montant : l'écran dit ce que le montant compte. Elle lit donc la livraison et non
	 * la date d'accueil de la ligne, qu'une absence ou un panier déduit garde après l'annulation de sa
	 * propre date.
	 *
	 * Une date qu'aucune vente ne sert plus (`getUnservedSql()`) est sortie du contrat pour cet
	 * adhérent, de la même façon.
	 */
	public function isWithdrawn(): bool {

		$this->expects(['unserved']);

		return ($this['unserved'] or $this->isCanceled());

	}

	/**
	 * La date est sortie du contrat par une annulation, du producteur ou du collectif, et non par la
	 * seule perte de sa vente. Une date annulée après la naissance de ses ventes est aussi non servie,
	 * et c'est l'annulation qui en est la cause : le badge de la ligne la nomme d'abord
	 * (`SubscriptionDistributionUi::getWithdrawnBy()`).
	 */
	public function isCanceled(): bool {

		$this->expects(['holderStatus', 'distribution' => ['status']]);

		return (
			$this['holderStatus'] === DistributionHolder::CANCELED or (
				$this['distribution']['status'] === Distribution::CANCELED and
				$this['holderStatus'] !== DistributionHolder::POSTPONED
			)
		);

	}

	/**
	 * Le panier part sur une date qui précède la sienne : il est avancé, et non reporté. Un report peut
	 * aller vers une date antérieure (`acceptHost()`), et le mot qui le dit suit son sens.
	 */
	public function isAdvanced(): bool {

		$this->expects(['postponedTo']);

		if($this['postponedTo']->empty()) {
			return FALSE;
		}

		// Attendues en second : `expects()` refuse un délégué vide, et une ligne sans report n'a pas
		// de date d'accueil à lire.
		$this->expects(['postponedTo' => ['shopDate' => ['deliveryDate']], 'distribution' => ['shopDate' => ['deliveryDate']]]);

		return ($this['postponedTo']['shopDate']['deliveryDate'] < $this['distribution']['shopDate']['deliveryDate']);

	}

	/**
	 * La date d'accueil du report est une date que le bureau propose au producteur, en attente de sa
	 * réponse ou refusée par lui (G9-21 T2) : elle ne se nomme pas à l'adhérent, elle peut encore
	 * changer. Une date que le producteur a tenue puis annulée ou reportée a été la sienne, et se
	 * nomme comme une autre.
	 */
	public function isPostponedToProposed(): bool {

		$this->expects(['postponedToHolderStatus']);

		return in_array($this['postponedToHolderStatus'], [DistributionHolder::PROPOSED, DistributionHolder::REFUSED], TRUE);

	}

	/**
	 * Un panier s'émarge à partir du jour où il est servi, et après pour rattraper un oubli, jamais
	 * avant : émarger la veille dirait pris un panier qui n'a pas encore été préparé. Une distribution
	 * annulée ne sert rien, et un brouillon n'engage personne.
	 */
	public function acceptCollect(): bool {

		$this->expects(['collectedAt', 'subscription' => ['status']]);

		$eDistributionServed = $this->getDistributionServed();

		return (
			$this['collectedAt'] === NULL and
			$this['subscription']['status'] !== Subscription::DRAFT and
			$eDistributionServed->notEmpty() and
			$eDistributionServed['status'] === Distribution::ACTIVE and
			$eDistributionServed['shopDate']['deliveryDate'] <= \Clock::date()
		);

	}

	/** Un émargement se retire à toute date : une case cochée par erreur se décoche. */
	public function acceptCollectCancel(): bool {

		$this->expects(['collectedAt']);

		return ($this['collectedAt'] !== NULL);

	}

	public function assertAbsent(): bool {
		return ($this->acceptAbsent() and $this->canAbsent());
	}

	public function assertKeep(): bool {
		return ($this->acceptKeep() and $this->canAbsent());
	}

	/**
	 * L'état de l'engagement, plus celui de la date elle-même : une distribution annulée par le
	 * bureau, ou qu'aucun porteur ne tient plus, n'a plus de ligne vivante — R-30 les annule au lieu
	 * de les laisser inertes. Une livraison que le producteur a annulée ou reportée non plus : ses
	 * paniers sont déjà déduits ou servis ailleurs (G9-21).
	 *
	 * ⚠️ Le délai de prévenance de R-28 (`Contract.absenceDelay`, « passé ce délai, seul le
	 * producteur peut encore poser l'absence ») n'est **pas** ici, et c'est une contrainte du
	 * cadriciel qui le décide : `ModulePage` valide la paire (`acceptUpdate` **et** `canUpdate`), donc
	 * un délai rangé dans l'`accept*` refuserait aussi l'acteur qu'il est censé excepter. Il est dans
	 * `canAbsent()`, sur la forme de `Volunteer::canSignup()`.
	 */
	public function acceptWrite(): bool {

		$this->expects(['subscription', 'distribution' => ['status'], 'holderStatus', 'unserved']);

		return (
			$this['subscription']->acceptWrite() and
			$this['distribution']['status'] === Distribution::ACTIVE and
			$this['holderStatus'] === DistributionHolder::ACTIVE and
			$this['unserved'] === FALSE
		);

	}

	/**
	 * Coupe l'héritage d'`acceptWrite()`, qui irait demander à la souscription si elle accepte
	 * d'être écrite. La recevabilité d'une ligne ne peut pas dépendre de l'état de sa souscription :
	 * cet état change sous elle, du brouillon à la signature puis à la résiliation, sans qu'elle
	 * bouge, et une même ligne serait donc recevable ou non selon un instant qui ne lui appartient
	 * pas. Une ligne ne se crée d'ailleurs jamais seule, mais dans l'écriture de sa souscription, que
	 * la règle du parent a déjà autorisée : la lui reposer ici, c'est poser deux fois la même
	 * question et accepter que les deux réponses divergent.
	 *
	 * Ce qu'elle juge est donc ce qui est sien : la distribution visée doit être active.
	 */
	public function acceptCreate(): bool {

		$this->expects(['distribution' => ['status']]);

		return ($this['distribution']['status'] === Distribution::ACTIVE);

	}

	/**
	 * ⚠️ Les deux étapes `selectable` lisent `cDistributionContract`, que `build()` ne pose pas :
	 * `SubscriptionDistributionLib::createBySubscription()` écrit les lignes depuis le jeu déjà borné,
	 * sans `build()`, et la pose d'une absence (`SubscriptionDistributionLib::absent()`) pose la liste
	 * elle-même, `ContractLib::getDistributionsByContract($eSubscription['contract'])`, avant de
	 * construire `postponedTo`. `distribution` ne se construit qu'à la pose d'une absence depuis le
	 * bouton de la fiche (`SubscriptionDistributionLib::absentNew()`), dont l'élément porte les deux
	 * listes que lisent ses étapes.
	 */
	public static function properties(\PropertyList $l): void {

		// Un adhérent parfaitement légitime, sur son propre contrat, peut poster l'identifiant d'une
		// distribution que ce contrat n'offre pas, ou celle d'un autre collectif : `distribution`
		// pointe le calendrier de tout le parc, et depuis que le contrat ne retient plus de dates,
		// aucune contrainte de schéma ne pourra jamais l'arrêter. Cette étape est le seul endroit où
		// la règle existe.
		//
		// La liste est celle du contrat de la souscription : déjà bornée au producteur, à la période et
		// aux dates actives par G1, elle n'a rien à reposer.
		$l->property('distribution')
			->addAfterCheck('selectable', function(Distribution $eDistribution): bool {

				$this->expects(['cDistributionContract']);

				return $this['cDistributionContract']->offsetExists($eDistribution['id']);

			})
			// La date manquée que choisit le panneau du bouton « Poser une absence », où la ligne
			// n'est pas encore désignée : la liste est celle des dates que le panneau propose
			// (`SubscriptionDistributionLib::getNewAbsent()`), donc le même droit et le même délai que
			// le panneau d'un jeton, repesés sur ce qui est posté.
			->addAfterCheck('absentable', function(Distribution $eDistribution): bool {

				$this->expects(['cSubscriptionDistributionAbsentable']);

				return $this['cSubscriptionDistributionAbsentable']->offsetExists($eDistribution['id']);

			});

		// Même liste pour la date d'accueil d'un report : elle désigne une date du même contrat, et
		// rien au schéma ne l'y oblige.
		//
		// Le régime du contrat décide ensuite si elle se désigne (R-26 et R-27) : un report l'exige, une
		// déduction la refuse, le panier n'allant nulle part. Les deux étapes lisent le régime sur la
		// souscription, et non sur l'appelant, pour qu'aucune construction ne puisse poser un report
		// sur un contrat qui déduit.
		$l->property('postponedTo')
			->addAfterCheck('selectable', function(Distribution $eDistributionPostponedTo): bool {

				if($eDistributionPostponedTo->empty()) {
					return TRUE;
				}

				$this->expects(['cDistributionContract']);

				return $this['cDistributionContract']->offsetExists($eDistributionPostponedTo['id']);

			})
			->addAfterCheck('missing', function(Distribution $eDistributionPostponedTo): bool {

				$this->expects(['subscription' => ['contract' => ['absence']]]);

				return (
					$this['subscription']['contract']['absence'] !== Contract::POSTPONE or
					$eDistributionPostponedTo->notEmpty()
				);

			})
			->addAfterCheck('deducted', function(Distribution $eDistributionPostponedTo): bool {

				return (
					$this['subscription']['contract']['absence'] !== Contract::DEDUCT or
					$eDistributionPostponedTo->empty()
				);

			})
			// `selectable` a déjà vérifié qu'elle est dans la liste, qui porte sa date : c'est cette
			// date pleine que la règle juge.
			->addAfterCheck('host', function(Distribution $eDistributionPostponedTo): bool {

				if($eDistributionPostponedTo->empty()) {
					return TRUE;
				}

				return $this->acceptHost($this['cDistributionContract'][$eDistributionPostponedTo['id']]);

			});

	}

}
?>
