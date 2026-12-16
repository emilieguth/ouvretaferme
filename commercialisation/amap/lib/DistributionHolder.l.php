<?php
namespace amap;

/**
 * Qui tient la distribution : le ou les producteurs que le bureau désigne pour recevoir le collectif
 * sur une date (R-35).
 *
 * Une ligne `amapDistributionHolder` n'a pas de `structure` : elle porte le couple (distribution,
 * producteur) et ce que le producteur fait de cette livraison (`status`, G9-21). **La borne
 * multi-tenant passe donc par `amapProducer.amap`**, comme pour `amapReferent`, et toutes les
 * lectures d'ici joignent le rattachement pour l'appliquer.
 *
 * Chaque lecture dit les états qu'elle lit, parce que deux questions se posent sur une date : qui la
 * livre, seule une ligne `ACTIVE`, et ce qu'elle pèse dans le contrat, `ACTIVE` et `POSTPONED`
 * (`DistributionHolder::getStatusesInContract()`). Les lectures de l'écran du producteur
 * (`getUpcomingByProducer()` et ses voisines) parlent de ce qu'il livre, et ne lisent donc que
 * `ACTIVE`.
 *
 * La clé pointe le **rattachement** et non la structure productrice, et c'est ce qui règle le retrait
 * de l'AMAP : un producteur passé en `ARCHIVED` (R-06) ne tient plus que les dates où il a encore un
 * panier à livrer (`getDeliveringSql()`), sans second nettoyage. Rien n'est effacé pour autant, et
 * une réactivation retrouve ses désignations telles quelles, même régime que la désignation d'un
 * référent (`ProducerLib::archive()`).
 */
class DistributionHolderLib extends DistributionHolderCrud {

	/**
	 * La condition qui fait tenir une date à un rattachement, sur la jointure qui le lit sous l'alias
	 * `$producer` : actif, ou retiré qui sert encore une souscription ce jour-là (`getServedSql()`),
	 * un panier reporté ne comptant que si la feuille le sert.
	 */
	public static function getDeliveringSql(string $producer, string $distribution): string {

		return '('.$producer.'.status = '.Producer::model()->format(Producer::ACTIVE).' OR '.self::getServedSql($producer.'.id', $distribution, inContract: TRUE).')';

	}

	/**
	 * Vrai quand le rattachement `$producer` a un panier le jour `$distribution`, deux colonnes de la
	 * requête qui cite : une souscription engagée de l'un de ses contrats porte cette date, ou y a un
	 * panier reporté d'une autre. Les dates passées comprises, puisque la feuille sert aussi à
	 * rattraper un émargement.
	 *
	 * Le panier reporté se lit par sa date d'accueil (`postponedTo`), où il se remet, sauf déduit : un
	 * panier déduit n'est plus reporté nulle part et ne garde cette date que pour la trace
	 * (`SubscriptionDistributionLib::selectHosted()`).
	 *
	 * `$inContract` dit si ce panier reporté ne compte qu'avec sa ligne au contrat, la condition de la
	 * seconde passe de la feuille (`SubscriptionDistributionLib::getInContractExistsSql()`) : ce que le
	 * producteur livre, oui ; ce qu'on ne peut plus lui retirer, non, puisqu'une date d'origine
	 * rétablie rend le panier dû à sa date d'accueil (`getSubscribedSql()`). La borne ne vise que le
	 * report : la ligne de la date elle-même garde sa date, au contrat ou non.
	 */
	public static function getServedSql(string $producer, string $distribution, bool $inContract): \Sql {

		$postponed = 's1.postponedTo = '.$distribution.' AND s1.status != '.SubscriptionDistribution::model()->format(SubscriptionDistribution::DEDUCTED);

		if($inContract) {
			$postponed .= ' AND '.SubscriptionDistributionLib::getInContractExistsSql(nested: TRUE);
		}

		return new SubscriptionDistributionModel()
			->where(new \Sql('(s1.distribution = '.$distribution.' OR ('.$postponed.'))'))
			->whereSubscription('IN', new SubscriptionModel()
				->select('id')
				->whereContract('IN', new ContractModel()
					->select('id')
					->whereProducer(new \Sql($producer))
					->getSql('u'))
				->whereStatus('!=', Subscription::DRAFT)
				->getSql('t'))
			->existsSql();

	}

	/**
	 * Vrai quand le rattachement `$producer` ne peut plus se voir retirer le jour `$distribution` :
	 * un adhérent y a un panier (`getServedSql()`), ou une livraison du producteur y est reportée
	 * (`getPostponedToSql()`). La règle de `DistributionHolder::acceptDelete()`, que le panneau montre
	 * et que le retrait applique.
	 *
	 * Une ligne absente ou déduite garde aussi sa date : elle est la trace de l'absence ou de la
	 * déduction de ce jour, que le retrait de la désignation effacerait (décidé le 2026-11-12).
	 *
	 * Un panier reporté retient sa date d'accueil même quand sa ligne d'origine est sortie du
	 * contrat : le rétablissement de la date d'origine (`DistributionLib::restoreCollection()`) le
	 * rend dû sur elle, et une désignation retirée ne reviendrait pas avec lui (décidé le 2026-11-13).
	 */
	public static function getSubscribedSql(string $producer, string $distribution): \Sql {

		return new \Sql('('.self::getServedSql($producer, $distribution, inContract: FALSE).' OR '.self::getPostponedToSql($producer, $distribution).')');

	}

	/**
	 * Vrai quand une livraison du rattachement `$producer` est reportée vers le jour `$distribution`,
	 * par le producteur (`cancelDelivery()`) ou par le bureau qui annule la distribution en reportant
	 * (`DistributionLib::cancelCollection()`) : le report l'a annoncé aux adhérents comme date
	 * d'accueil, quelle que soit la souscription du panier, brouillon compris (décidé le 2026-11-12).
	 * La date d'accueil ne vit que sur les lignes (`fillPostponedTo()`), d'où leur lecture, bornée aux
	 * livraisons reportées : un panier qu'un adhérent absent envoie ailleurs ne vient pas d'elles.
	 */
	public static function getPostponedToSql(string $producer, string $distribution): \Sql {

		return new SubscriptionDistributionModel()
			->wherePostponedTo(new \Sql($distribution))
			->whereStatus('!=', SubscriptionDistribution::DEDUCTED)
			->whereSubscription('IN', new SubscriptionModel()
				->select('id')
				->whereContract('IN', new ContractModel()
					->select('id')
					->whereProducer(new \Sql($producer))
					->getSql('u'))
				->getSql('t'))
			->where(new DistributionHolderModel()
				->whereProducer(new \Sql($producer))
				->whereDistribution(new \Sql('s1.distribution'))
				->whereStatus(DistributionHolder::POSTPONED)
				->existsSql('v'))
			->existsSql();

	}

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['distribution'];
	}

	/**
	 * Une désignation n'a rien à modifier : elle est le couple lui-même, et le panneau la pose ou la
	 * retire.
	 */
	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return [];
	}

	/**
	 * Pose sur chaque date ses porteurs (`cDistributionHolder`), ceux qui la livrent, et à part ceux
	 * qui ont annulé ou reporté leur livraison (`cDistributionHolderOff`), que la ligne de la date dit
	 * sans les compter parmi ses porteurs : les habitués, la date à pourvoir et la rangée de l'accueil
	 * ne parlent que de qui livre. En une lecture pour tout l'écran. La jointure borne la lecture à
	 * l'AMAP même si la collection venait d'ailleurs, et écarte les producteurs retirés du collectif.
	 *
	 * Les dates qui reçoivent les paniers reportés de la date (`cDistributionPostponedTo`) se lisent
	 * à part : une distribution que le bureau a annulée en reportant ne nomme plus ses producteurs,
	 * seulement où sont partis ses paniers (G9-19 T2). Une date d'accueil proposée au producteur se
	 * dit autrement, les paniers n'y étant pas : celle qui peut encore recevoir sa réponse
	 * (`cDistributionAwaitedTo`, `DistributionHolder::acceptAnswer()`) est la seule que le bureau
	 * attend. Celle qui ne le peut plus (`cDistributionUnansweredTo`) et celle qu'il a refusée
	 * (`cDistributionRefusedTo`) ne se disent que sur la ligne de la date, aucun geste ne les réglant
	 * depuis le retrait du report (décidé le 2026-11-22). Les deux premières s'excluent pour un
	 * producteur, pas pour la date : une date d'accueil proposée à deux producteurs, dont un seul peut
	 * encore répondre, est dans les deux.
	 */
	public static function fillDistributions(\structure\Structure $eStructureAmap, \Collection $cDistribution): void {

		if($cDistribution->empty()) {
			return;
		}

		$ccDistributionHolder = self::getByDistributions($eStructureAmap, $cDistribution);

		foreach($cDistribution as $eDistribution) {

			$cDistributionHolder = $ccDistributionHolder[$eDistribution['id']];

			$eDistribution['cDistributionHolder'] = $cDistributionHolder->find(fn(DistributionHolder $eDistributionHolder) => ($eDistributionHolder['status'] === DistributionHolder::ACTIVE));
			$eDistribution['cDistributionHolderOff'] = $cDistributionHolder->find(fn(DistributionHolder $eDistributionHolder) => ($eDistributionHolder['status'] !== DistributionHolder::ACTIVE));

			$cDistributionPostponedTo = new \Collection();
			$cDistributionAwaitedTo = new \Collection();
			$cDistributionUnansweredTo = new \Collection();
			$cDistributionRefusedTo = new \Collection();

			foreach($eDistribution['cDistributionHolderOff'] as $eDistributionHolder) {

				if(
					$eDistributionHolder['status'] !== DistributionHolder::POSTPONED or
					$eDistributionHolder['postponedTo']->empty()
				) {
					continue;
				}

				$eDistributionHost = $eDistributionHolder['postponedTo'];

				$cDistributionTo = match($eDistributionHolder['postponedToStatus']) {
					DistributionHolder::PROPOSED => $eDistributionHolder['postponedToAwaited'] ? $cDistributionAwaitedTo : $cDistributionUnansweredTo,
					DistributionHolder::REFUSED => $cDistributionRefusedTo,
					// La date d'accueil est livrée, ou l'a été : le producteur a pu y annuler ou reporter sa
					// livraison depuis, ou n'y être plus désigné, et les paniers y sont partis quand même.
					DistributionHolder::ACTIVE, DistributionHolder::POSTPONED, DistributionHolder::CANCELED, NULL => $cDistributionPostponedTo
				};

				$cDistributionTo[$eDistributionHost['id']] = $eDistributionHost;

			}

			$eDistribution['cDistributionPostponedTo'] = $cDistributionPostponedTo;
			$eDistribution['cDistributionAwaitedTo'] = $cDistributionAwaitedTo;
			$eDistribution['cDistributionUnansweredTo'] = $cDistributionUnansweredTo;
			$eDistribution['cDistributionRefusedTo'] = $cDistributionRefusedTo;

		}

	}

	/**
	 * La date de la pile dont les ventes se créent depuis l'écran du producteur : la première, et elle
	 * seule. `createSales` et `doCreateSales` s'y bornent, et la fiche n'offre le geste que sur elle
	 * (`fillSalesOpen()`) : un geste sur une autre date mènerait à un panneau qui la refuse.
	 */
	public static function getSalesOpen(\Collection $cDistribution): Distribution {
		return $cDistribution->first() ?? new Distribution();
	}

	/**
	 * Ce que `Distribution::acceptCreateSales()` lit, sur chaque date de la pile : `salesOpen`, vrai
	 * sur celle de `getSalesOpen()`, et la date limite des adhérents de ce producteur,
	 * `salesDeadline` avec `salesDeadlineProfile`, le profil du contrat qui la porte, dont le refus
	 * dit les mots (`SubscriptionDistributionLib::getSaleTerms()`). Une date où personne n'est engagé
	 * n'a pas de date limite.
	 *
	 * ⚠️ La date ouverte se lit avant la boucle : une `Collection` n'a qu'un curseur, et un `first()`
	 * posé au milieu d'un `foreach` sur la même collection la ferait tourner sans fin. La pile est
	 * réindexée par identifiant pour la lecture des engagements, que `getUpcomingByProducer()` rend
	 * dans l'ordre des dates.
	 *
	 * `$saleTerms` porte les termes de vente déjà lus (`SubscriptionDistributionLib::getSaleTerms()`)
	 * pour un appelant qui en pose sur les dates de plusieurs producteurs, comme la liste des AMAP
	 * (`ProducerLib::fillDistributionNext()`) : une lecture pour toutes les cartes. `NULL`, ils se
	 * lisent ici.
	 */
	public static function fillSalesOpen(Producer $eProducer, \Collection $cDistribution, ?array $saleTerms = NULL): void {

		$eDistributionOpen = self::getSalesOpen($cDistribution);

		$cDistributionById = new \Collection();

		foreach($cDistribution as $eDistribution) {
			$cDistributionById[$eDistribution['id']] = $eDistribution;
		}

		$terms = $saleTerms ?? ($cDistributionById->empty() ? [] : SubscriptionDistributionLib::getSaleTerms(new \Collection([$eProducer['id'] => $eProducer]), $cDistributionById));

		foreach($cDistributionById as $distributionId => $eDistribution) {

			$term = $terms[$distributionId][$eProducer['id']] ?? ['deadline' => NULL, 'deadlineProfile' => NULL];

			$eDistribution['salesOpen'] = $eDistribution->is($eDistributionOpen);
			$eDistribution['salesDeadline'] = $term['deadline'];
			$eDistribution['salesDeadlineProfile'] = $term['deadlineProfile'];

		}

	}

	/**
	 * Les porteurs de ces dates, rangés par date : une entrée par distribution, les vides comprises,
	 * pour que l'appelant n'ait pas à se demander si la clé existe.
	 *
	 * Tous ceux que le bureau a désignés, livraison annulée ou reportée comprise, chacun avec son état :
	 * l'écran de la distribution dit aussi qui ne livre pas. Un report porte la date qui accueille ses
	 * paniers (`postponedTo`, `fillPostponedTo()`), et le jour de la date quittée, qui dit avec elle si
	 * la livraison est avancée.
	 */
	public static function getByDistributions(\structure\Structure $eStructureAmap, \Collection $cDistribution): \Collection {

		$ccDistributionHolder = DistributionHolder::model()
			->select([
				'id',
				'distribution' => ['shopDate' => ['deliveryDate']],
				'status',
				'producer' => ['producer' => ['name', 'logo', 'defaultLogo']]
			])
			->join(Producer::model(), 'm1.producer = m2.id AND m2.amap = '.$eStructureAmap['id'].' AND '.self::getDeliveringSql('m2', 'm1.distribution'))
			->where('m1.distribution', 'IN', $cDistribution)
			->where('m1.status', 'IN', DistributionHolder::getStatusesDesignated())
			// Un départ défini avant le tri par nom : `uasort` est stable, il rend donc telles quelles
			// les lignes que le nom ne sépare pas, et sans `ORDER BY` celles-là sortiraient dans
			// l'ordre que le moteur choisit, qui peut changer d'un plan à l'autre.
			->sort(new \Sql('m1.id ASC'))
			->getCollection(index: ['distribution', 'id']);

		foreach($cDistribution as $eDistribution) {

			$ccDistributionHolder[$eDistribution['id']] = $ccDistributionHolder->offsetExists($eDistribution['id'])
				? $ccDistributionHolder[$eDistribution['id']]->sort(self::sortByProducerName())
				: new \Collection();

		}

		$cDistributionHolderPostponed = new \Collection();

		foreach($ccDistributionHolder as $cDistributionHolder) {
			foreach($cDistributionHolder as $eDistributionHolder) {
				if($eDistributionHolder['status'] === DistributionHolder::POSTPONED) {
					$cDistributionHolderPostponed[] = $eDistributionHolder;
				}
			}
		}

		self::fillPostponedTo($cDistributionHolderPostponed);

		return $ccDistributionHolder;

	}

	/**
	 * Pose sur chaque livraison reportée la date qui accueille ses paniers (`postponedTo`), vide quand
	 * aucun panier n'était à reporter, l'état de la ligne du producteur sur cette date
	 * (`postponedToStatus`), `NULL` quand il n'y en a pas, si cette ligne peut encore recevoir sa
	 * réponse (`postponedToAwaited`, `DistributionHolder::acceptAnswer()`), et si cette date précède la
	 * sienne (`advanced`, `DistributionHolder::isAdvanced()`). La date ne vit pas sur la désignation mais
	 * sur les lignes des souscriptions (`SubscriptionDistributionLib::postpone()`), seules à dire où
	 * chaque panier va : une colonne de plus la redirait, et pourrait la contredire.
	 */
	public static function fillPostponedTo(\Collection $cDistributionHolder): void {

		if($cDistributionHolder->empty()) {
			return;
		}

		$hosts = SubscriptionDistributionLib::getPostponedToByHolders($cDistributionHolder);

		$distributionsHost = [];

		foreach($hosts as $hostsByProducer) {
			foreach($hostsByProducer as $eDistributionHost) {
				$distributionsHost[] = $eDistributionHost['id'];
			}
		}

		// Ce que chaque producteur fait de la date d'accueil : une date que le bureau lui propose
		// n'accueille rien tant qu'il ne l'a pas acceptée (G9-21 T2).
		$statuses = [];
		$awaited = [];

		if($distributionsHost !== []) {

			$cDistributionHolderHost = DistributionHolder::model()
				->select(['distribution' => ['status', 'shopDate' => ['deliveryDate']], 'producer' => ['status'], 'status'])
				->whereDistribution('IN', array_unique($distributionsHost))
				->whereProducer('IN', $cDistributionHolder->getColumnCollection('producer')->getIds())
				->getCollection();

			foreach($cDistributionHolderHost as $eDistributionHolderHost) {
				$statuses[$eDistributionHolderHost['distribution']['id']][$eDistributionHolderHost['producer']['id']] = $eDistributionHolderHost['status'];
				$awaited[$eDistributionHolderHost['distribution']['id']][$eDistributionHolderHost['producer']['id']] = $eDistributionHolderHost->acceptAnswer();
			}

		}

		foreach($cDistributionHolder as $eDistributionHolder) {

			$eDistributionHolder['postponedTo'] = $hosts[$eDistributionHolder['distribution']['id']][$eDistributionHolder['producer']['id']] ?? new Distribution();
			$eDistributionHolder['postponedToStatus'] = $eDistributionHolder['postponedTo']->empty() ? NULL : ($statuses[$eDistributionHolder['postponedTo']['id']][$eDistributionHolder['producer']['id']] ?? NULL);
			$eDistributionHolder['postponedToAwaited'] = ($eDistributionHolder['postponedToStatus'] !== NULL and $awaited[$eDistributionHolder['postponedTo']['id']][$eDistributionHolder['producer']['id']]);
			$eDistributionHolder['advanced'] = $eDistributionHolder->isAdvanced();

		}

	}

	/**
	 * Les porteurs d'une date se rangent par nom de structure.
	 *
	 * ⚠️ Une fermeture et non un chemin de propriétés : `Collection::sort()` ne descend que de deux
	 * niveaux (`framework/core/Data.php`), et réduit `['producer' => ['producer' => ['name']]]` à
	 * `['producer', 0, 'name']`. Tous les noms valent alors `NULL`, le comparateur rend 0 partout, et
	 * `uasort` laisse l'ordre des lignes SQL : un tri qui ne trie rien, sans erreur ni avertissement.
	 *
	 * Collator naturel : deux structures qui ne diffèrent que par un nombre (« Verger 2 », « Verger 10 »)
	 * se rangent dans l'ordre qu'on lit, pas dans celui des codes de caractères.
	 */
	private static function sortByProducerName(): \Closure {

		return fn(DistributionHolder $e1, DistributionHolder $e2) => \L::getCollator(TRUE)->compare(
			$e1['producer']['producer']['name'],
			$e2['producer']['producer']['name']
		);

	}

	/**
	 * Les producteurs qui livrent ces distributions, actives seulement, rangés par nom. Chacun porte les
	 * jours qu'il y tient (`datesHeld`), le nombre de distributions actives (`datesTotal`) et s'il les
	 * tient toutes (`holdsAll`) : c'est ce que la saison
	 * suivante reconduit, et ce que le message de la saison posée nomme.
	 *
	 * Une date annulée ne compte ni dans ce que le producteur tient ni dans ce qu'il aurait à tenir :
	 * personne ne la livre, et un producteur présent à chaque distribution maintenue les tient toutes.
	 *
	 * `$statuses` dit quelles désignations comptent : celles qui livrent pour la feuille de la date,
	 * toutes celles que le bureau a posées pour la saison qui se reconduit, où une livraison annulée
	 * reste une date que le producteur tenait.
	 */
	public static function getProducersByDistributions(\structure\Structure $eStructureAmap, \Collection $cDistribution, array $statuses): \Collection {

		$cDistributionActive = $cDistribution->find(fn(Distribution $eDistribution) => ($eDistribution['status'] === Distribution::ACTIVE), clone: FALSE);

		if($cDistributionActive->empty()) {
			return new \Collection();
		}

		$dates = [];

		foreach($cDistributionActive as $eDistribution) {
			$dates[$eDistribution['id']] = $eDistribution['shopDate']['deliveryDate'];
		}

		$cDistributionHolder = DistributionHolder::model()
			->select([
				'distribution',
				'producer' => Producer::getSelection()
			])
			->join(Producer::model(), 'm1.producer = m2.id AND m2.amap = '.$eStructureAmap['id'].' AND '.self::getDeliveringSql('m2', 'm1.distribution'))
			->where('m1.distribution', 'IN', array_keys($dates))
			->where('m1.status', 'IN', $statuses)
			->sort(new \Sql('m1.id ASC'))
			->getCollection();

		$cProducer = new \Collection();
		$held = [];

		foreach($cDistributionHolder as $eDistributionHolder) {

			$eProducer = $eDistributionHolder['producer'];

			if($cProducer->offsetExists($eProducer['id']) === FALSE) {
				$cProducer[$eProducer['id']] = $eProducer;
			}

			$held[$eProducer['id']][] = $dates[$eDistributionHolder['distribution']['id']];

		}

		foreach($cProducer as $eProducer) {

			$datesHeld = $held[$eProducer['id']];
			sort($datesHeld);

			$eProducer['datesHeld'] = $datesHeld;
			$eProducer['datesTotal'] = count($dates);
			$eProducer['holdsAll'] = (count($datesHeld) === count($dates));

		}

		return $cProducer->sort(fn(Producer $e1, Producer $e2) => \L::getCollator(TRUE)->compare($e1['producer']['name'], $e2['producer']['name']));

	}

	/**
	 * Les dates tenues par ce producteur, dans les états que l'appelant lit : les cases que le panneau
	 * de sa fiche coche, les dates qu'un contrat couvrira, celles dont il ouvre la feuille.
	 *
	 * `producer` pointe le rattachement, déjà propre à une seule AMAP, et borne donc la lecture sans
	 * qu'aucune autre AMAP ne puisse s'y mêler. La jointure ne sert qu'au retrait : un retiré ne tient
	 * plus que les dates où il sert encore une souscription.
	 */
	public static function getDistributionIdsByProducer(Producer $eProducer, array $statuses): array {

		return DistributionHolder::model()
			->select(['distribution'])
			->join(Producer::model(), 'm1.producer = m2.id AND '.self::getDeliveringSql('m2', 'm1.distribution'))
			->where('m1.producer', $eProducer)
			->where('m1.status', 'IN', $statuses)
			->getCollection()
			->getColumnCollection('distribution')
			->getIds();

	}

	/**
	 * Les distributions actives de son AMAP que ce producteur tient au contrat
	 * (`DistributionHolder::getStatusesInContract()`), passées comprises, triées par jour : celles d'un
	 * contrat et de sa copie, que `ContractLib::getDatesMoved()` lit pour caler les échéances de l'une
	 * sur l'autre. Même bornes que `getUpcomingByProducer()`, sans celle du jour.
	 */
	public static function getInContractByProducer(Producer $eProducer): \Collection {

		$eProducer->expects(['id', 'amap']);

		return DistributionHolder::model()
			->select([
				'id',
				'distribution' => Distribution::getSelection()
			])
			->where('m1.status', 'IN', DistributionHolder::getStatusesInContract())
			->join(Distribution::model(), 'm1.distribution = m2.id AND m2.amap = '.$eProducer['amap']['id'].' AND m2.status = '.Distribution::model()->format(Distribution::ACTIVE))
			->join(\shop\Date::model(), 'm2.shopDate = m3.id')
			->join(Producer::model(), 'm1.producer = m4.id AND '.self::getDeliveringSql('m4', 'm1.distribution'))
			->where('m1.producer', $eProducer)
			->sort(new \Sql('m3.deliveryDate ASC, m2.id ASC'))
			->getCollection()
			->getColumnCollection('distribution');

	}

	/**
	 * Les dates qu'un producteur tient et que le bureau ne peut pas lui retirer, chacune avec ce qui
	 * la retient : il a annulé ou reporté sa livraison, ou un adhérent y a un panier, signé ou reporté
	 * vers elle, ou une de ses livraisons y est reportée (`getSubscribedSql()`), la règle de
	 * `DistributionHolder::acceptDelete()`. Même borne que
	 * `getDistributionIdsByProducer()`.
	 *
	 * @return array<int, string> l'identifiant de la distribution, et `DistributionHolder::CANCELED`,
	 * `POSTPONED` ou `ACTIVE`
	 */
	public static function getLockedByProducer(Producer $eProducer): array {

		$locked = [];

		$cDistributionHolder = DistributionHolder::model()
			->select(['distribution', 'status'])
			->join(Producer::model(), 'm1.producer = m2.id AND '.self::getDeliveringSql('m2', 'm1.distribution'))
			->where('m1.producer', $eProducer)
			->where(new \Sql('(m1.status IN ('.DistributionHolder::model()->format(DistributionHolder::CANCELED).', '.DistributionHolder::model()->format(DistributionHolder::POSTPONED).') OR (m1.status = '.DistributionHolder::model()->format(DistributionHolder::ACTIVE).' AND '.self::getSubscribedSql('m1.producer', 'm1.distribution').'))'))
			->getCollection();

		foreach($cDistributionHolder as $eDistributionHolder) {
			$locked[$eDistributionHolder['distribution']['id']] = $eDistributionHolder['status'];
		}

		return $locked;

	}

	/**
	 * Les jours du rythme `$frequency`, de `$startAt` à `$endAt`, parmi `$dates`, les jours de
	 * distribution de l'AMAP, annulées et passées comprises (`DistributionLib::getDeliveryDatesByAmap()`).
	 *
	 * Le rythme se compte sur le calendrier depuis `$startAt`, et non sur la liste des distributions :
	 * une date que l'AMAP annule ne décale donc pas les suivantes. Les semaines se comptent d'un lundi à
	 * l'autre et non au jour près, pour qu'une distribution avancée dans sa semaine garde le rang du
	 * jour qu'elle remplace. « Chaque mois » découpe la période en mois qui partent du jour de
	 * `$startAt`, du 26 novembre au 26 décembre exclu, puis du 26 décembre au 26 janvier exclu, et prend
	 * la première distribution de chacun : un mois sépare donc deux dates du rythme, à la semaine près.
	 * Elle est prise annulée ou non, et une première annulée laisse son mois sans date du rythme plutôt
	 * que de céder sa place à la suivante.
	 *
	 * ⚠️ Ce n'est pas le `M1` de la boutique, qui garde d'un mois à l'autre le rang du jour dans le mois
	 * (`shop\DateLib::getCalendarByShop()`) : une boutique choisit ses jours, une AMAP distribue à jour
	 * fixe, et « une fois par mois » s'y dit de la première distribution de chaque mois de la période.
	 */
	public static function getRhythmDates(string $frequency, string $startAt, string $endAt, array $dates): array {

		$monday = self::getWeekStart($startAt);

		$rhythm = [];
		$monthPrevious = NULL;

		foreach($dates as $date) {

			if($date < $startAt or $date > $endAt) {
				continue;
			}

			if($frequency === Producer::M1) {

				$month = self::getRhythmMonth($startAt, $date);

				if($month !== $monthPrevious) {
					$rhythm[] = $date;
				}

				$monthPrevious = $month;

				continue;

			}

			$weeks = match($frequency) {
				Producer::W1 => 1,
				Producer::W2 => 2,
				Producer::W3 => 3,
				Producer::W4 => 4
			};

			if(intdiv($monday->diff(new \DateTimeImmutable($date)->modify('monday this week'))->days, 7) % $weeks === 0) {
				$rhythm[] = $date;
			}

		}

		return $rhythm;

	}

	/**
	 * Le rang du mois de la période où tombe `$date`, à partir de 0 : le mois n va de `$startAt` plus
	 * n mois, compris, à `$startAt` plus n + 1 mois, exclu. Chaque borne se compte depuis `$startAt` et
	 * ne déborde pas sur le mois suivant : un 31 janvier plus un mois est le 28 février, et non le 3 mars
	 * que rend `modify('+1 month')`, et plus deux mois le 31 mars.
	 */
	private static function getRhythmMonth(string $startAt, string $date): int {

		$rank = ((int)substr($date, 0, 4) - (int)substr($startAt, 0, 4)) * 12 + (int)substr($date, 5, 2) - (int)substr($startAt, 5, 2);

		$month = new \DateTimeImmutable(substr($startAt, 0, 8).'01')->modify('+'.$rank.' months');
		$bound = $month->format('Y-m-').sprintf('%02d', min((int)substr($startAt, 8, 2), (int)$month->format('t')));

		return ($date < $bound) ? $rank - 1 : $rank;

	}

	/**
	 * Le calendrier du panneau « Choisir les dates » à son ouverture : le rythme et la période retenus
	 * pour ce producteur, et ses dates telles qu'elles sont tenues. Une date du rythme qu'il ne tient
	 * pas est une exception décochée, une date tenue hors du rythme une date en plus.
	 *
	 * Sans rythme, ou quand la période retenue est passée, la période proposée va de la première date
	 * désignable à la dernière, sans dépasser les deux ans que la période admet
	 * (`shop\DateLib::getPeriodEndMax()`, lue par `Producer::properties()`).
	 *
	 * `$from` est la première des dates que l'AMAP a ajoutées après sa dernière ligne
	 * (`DistributionLib::getAdded()`, la route n'en reçoit pas d'autre) : la période doit les montrer
	 * jusqu'à la dernière désignable, deux ans après `$from` au plus, sans déplacer ce qui est déjà
	 * choisi (décidé le 2026-11-21).
	 * - Sans rythme, elle part de `$from`.
	 * - Avec un rythme, passé ou non, la période garde sa cadence. Son départ reste `datesStartAt`
	 *   quand il précède `$from` et que la durée qu'il admet couvre la fin visée ; sinon il se déplace
	 *   sur la cadence (`getRhythmStart()`). Quand il précède `$from`, il va, en avant le plus souvent,
	 *   au premier départ dont la durée couvre la fin visée, jamais après celui qui précède `$from` ;
	 *   quand il le suit, aucune date de l'ancienne période n'est à garder avant `$from`, et il va au
	 *   départ qui précède `$from`. Une date tenue à venir avant ce départ passe alors en « date en
	 *   plus ». La fin garde `datesEndAt` quand il dépasse la fin visée, dans la durée qu'admet le
	 *   départ : au-delà, la période, qui doit montrer `$from`, ne peut pas l'atteindre et s'arrête deux
	 *   ans après son départ.
	 * Aucune date à partir de `$from` n'a encore été choisie : celles du rythme s'ouvrent cochées, sans
	 * être des exceptions. Avant `$from`, une date du rythme qu'il ne tient pas s'ouvre décochée, même
	 * gagnée hors de l'ancienne période : il l'a laissée, et elle devient une exception de sa fiche.
	 */
	public static function getHolderCalendarByProducer(Producer $eProducer, \Collection $cDistributionDesignable, ?string $from = NULL): array {

		$eProducer->expects(['amap', 'datesFrequency', 'datesStartAt', 'datesEndAt']);

		if($from === NULL) {

			if(
				$eProducer['datesFrequency'] !== NULL and
				$eProducer['datesEndAt'] >= \Clock::date()
			) {
				$periodStart = $eProducer['datesStartAt'];
				$periodEnd = $eProducer['datesEndAt'];
			} else {
				$periodStart = $cDistributionDesignable->first()['shopDate']['deliveryDate'];
				$periodEnd = self::getPeriodEnd($periodStart, $cDistributionDesignable->last()['shopDate']['deliveryDate']);
			}

		} else {

			$target = self::getPeriodEnd($from, $cDistributionDesignable->last()['shopDate']['deliveryDate']);

			if($eProducer['datesFrequency'] === NULL) {

				$periodStart = $from;
				$periodEnd = $target;

			} else {

				if(
					$eProducer['datesStartAt'] <= $from and
					self::getPeriodEnd($eProducer['datesStartAt'], $target) === $target
				) {
					$periodStart = $eProducer['datesStartAt'];
				} else if($eProducer['datesStartAt'] > $from) {
					$periodStart = self::getRhythmStart($eProducer['datesFrequency'], $eProducer['datesStartAt'], $from, after: FALSE);
				} else {
					$periodStart = min(
						self::getRhythmStart($eProducer['datesFrequency'], $eProducer['datesStartAt'], new \DateTimeImmutable($target)->modify('-'.\shop\DateLib::PERIOD_YEARS.' years +1 day')->format('Y-m-d'), after: TRUE),
						self::getRhythmStart($eProducer['datesFrequency'], $eProducer['datesStartAt'], $from, after: FALSE)
					);
				}

				$periodEnd = self::getPeriodEnd($periodStart, max($eProducer['datesEndAt'], $target));

			}

		}

		$dates = DistributionLib::getDeliveryDatesByAmap($eProducer['amap']);
		$held = self::getDistributionIdsByProducer($eProducer, DistributionHolder::getStatusesDesignated());

		$rhythm = ($eProducer['datesFrequency'] === NULL) ? [] : self::getRhythmDates($eProducer['datesFrequency'], $periodStart, $periodEnd, $dates);

		$distributionsUnchecked = [];
		$distributionsExtra = [];

		foreach($cDistributionDesignable as $eDistribution) {

			$isRhythm = in_array($eDistribution['shopDate']['deliveryDate'], $rhythm, TRUE);
			$isHeld = in_array($eDistribution['id'], $held, TRUE);

			if($isRhythm and $isHeld === FALSE and ($from === NULL or $eDistribution['shopDate']['deliveryDate'] < $from)) {
				$distributionsUnchecked[] = $eDistribution['id'];
			} else if($isRhythm === FALSE and $isHeld) {
				$distributionsExtra[] = $eDistribution['id'];
			}

		}

		return self::calculateHolderCalendar($cDistributionDesignable, $dates, self::getLockedByProducer($eProducer), $eProducer['datesFrequency'], $periodStart, $periodEnd, $distributionsUnchecked, $distributionsExtra);

	}

	/**
	 * Le lundi de la semaine de `$date`, d'où se comptent les semaines d'un rythme : `getRhythmDates()`
	 * et `getRhythmStart()` partent du même, sans quoi un départ déplacé sur la cadence n'en garderait
	 * pas les dates.
	 */
	private static function getWeekStart(string $date): \DateTimeImmutable {
		return new \DateTimeImmutable($date)->modify('monday this week');
	}

	/** `$date`, sans dépasser la fin qu'admet une période qui part de `$periodStart`. */
	private static function getPeriodEnd(string $periodStart, string $date): string {
		return min($date, \shop\DateLib::getPeriodEndMax($periodStart));
	}

	/**
	 * Un départ de période qui garde la cadence d'un rythme posé depuis `$startAt` : le dernier avant
	 * `$date`, ou le premier après avec `$after`, `$date` comprise. La cadence se compte en semaines
	 * depuis le lundi de `$startAt`, comme `getRhythmDates()` ; « chaque mois » part d'un 1er, pour que
	 * la première date du mois reste celle du rythme.
	 */
	public static function getRhythmStart(string $frequency, string $startAt, string $date, bool $after): string {

		if($frequency === Producer::M1) {

			$month = new \DateTimeImmutable(substr($date, 0, 7).'-01');

			if($after and $month->format('Y-m-d') < $date) {
				$month = $month->modify('+1 month');
			}

			return $month->format('Y-m-d');

		}

		$weeks = match($frequency) {
			Producer::W1 => 1,
			Producer::W2 => 2,
			Producer::W3 => 3,
			Producer::W4 => 4
		};

		$monday = self::getWeekStart($startAt);
		$days = (int)$monday->diff(new \DateTimeImmutable($date))->format('%r%a');

		$start = $monday->modify(((int)floor($days / (7 * $weeks)) * $weeks).' weeks');

		if($after and $start->format('Y-m-d') < $date) {
			$start = $start->modify('+'.$weeks.' weeks');
		}

		return $start->format('Y-m-d');

	}

	/**
	 * Le calendrier que le panneau redemande quand le rythme ou la période changent : les cases que le
	 * bureau a touchées à la main gardent son geste, une date du rythme décochée
	 * (`$distributionsUnchecked`) comme une date en plus (`$distributionsExtra`). Ne lit que l'AMAP du
	 * producteur, et n'écrit rien. La période arrive validée par `Producer::properties()`.
	 */
	public static function getHolderCalendar(Producer $eProducer, \Collection $cDistributionDesignable, ?string $frequency, string $periodStart, string $periodEnd, array $distributionsUnchecked, array $distributionsExtra): array {

		$eProducer->expects(['amap']);

		return self::calculateHolderCalendar($cDistributionDesignable, DistributionLib::getDeliveryDatesByAmap($eProducer['amap']), self::getLockedByProducer($eProducer), $frequency, $periodStart, $periodEnd, $distributionsUnchecked, $distributionsExtra);

	}

	/**
	 * Les dates désignables de la période, rangées par mois, chacune cochée ou non :
	 * - une date que le bureau ne peut pas retirer (`$locked`), parce que le producteur en a annulé ou
	 *   reporté la livraison ou qu'un adhérent y a un panier, reste cochée et verrouillée, la
	 *   synchronisation la garde (`synchronizeByProducer()`), et porte sa cause dans `lock`
	 *   (`DistributionHolder::CANCELED`, `POSTPONED` ou `ACTIVE`, NULL pour une date libre) ;
	 * - une date du rythme est cochée, sauf décochée à la main ;
	 * - une autre date n'est cochée qu'en plus.
	 *
	 * `open` compte les dates que le bureau peut cocher ou décocher, celles que « Tout cocher » touche.
	 *
	 * La marche « La période » d'un contrat rend ses dates tenues dans la même forme
	 * (`ContractLib::getHeldCalendar()`).
	 *
	 * Les identifiants postés se comparent sans type : ils arrivent en chaînes de l'adresse.
	 */
	public static function calculateHolderCalendar(\Collection $cDistributionDesignable, array $dates, array $locked, ?string $frequency, string $periodStart, string $periodEnd, array $distributionsUnchecked, array $distributionsExtra): array {

		$calendar = [
			'frequency' => $frequency,
			'periodStart' => $periodStart,
			'periodEnd' => $periodEnd,
			'last' => $cDistributionDesignable->last()['shopDate']['deliveryDate'],
			'months' => [],
			'total' => 0,
			'checked' => 0,
			'open' => 0
		];

		$rhythm = ($frequency === NULL) ? [] : self::getRhythmDates($frequency, $periodStart, $periodEnd, $dates);

		foreach($cDistributionDesignable as $eDistribution) {

			$date = $eDistribution['shopDate']['deliveryDate'];

			if($date < $periodStart or $date > $periodEnd) {
				continue;
			}

			$isRhythm = in_array($date, $rhythm, TRUE);
			$isLocked = array_key_exists($eDistribution['id'], $locked);

			$isChecked = (
				$isLocked or
				($isRhythm and in_array($eDistribution['id'], $distributionsUnchecked) === FALSE) or
				($isRhythm === FALSE and in_array($eDistribution['id'], $distributionsExtra))
			);

			$day = new \DateTimeImmutable($date);

			$calendar['months'][$day->format('Y-m')][$eDistribution['id']] = [
				'weekday' => (int)$day->format('N'),
				'day' => (int)$day->format('j'),
				'isRhythm' => $isRhythm,
				'isLocked' => $isLocked,
				'lock' => $locked[$eDistribution['id']] ?? NULL,
				'isChecked' => $isChecked
			];

			$calendar['total']++;

			if($isChecked) {
				$calendar['checked']++;
			}

			if($isLocked === FALSE) {
				$calendar['open']++;
			}

		}

		return $calendar;

	}

	/**
	 * Pose sur chaque distribution les producteurs actifs dont c'est une date du rythme et qui ne la
	 * tiennent pas (`cProducerOffRhythm`), que la ligne de la date montre jusqu'à son jour. Un
	 * producteur qui a annulé ou reporté sa livraison la tient encore, et sa ligne le dit autrement
	 * (`DistributionUi::getHolderOff()`). Une date annulée par l'AMAP ne se livre pas, et une date
	 * passée n'appelle plus de geste.
	 *
	 * Lit les porteurs que `fillDistributions()` a posés, et le calendrier de toute l'AMAP dans
	 * `$cDistribution`, où « chaque mois » trouve sa première date (`getRhythmDates()`). Aucune requête.
	 */
	public static function fillOffRhythm(\Collection $cProducer, \Collection $cDistribution): void {

		$dates = [];

		foreach($cDistribution as $eDistribution) {
			$dates[] = $eDistribution['shopDate']['deliveryDate'];
		}

		$dates = array_values(array_unique($dates));
		sort($dates);

		$rhythms = [];

		foreach($cProducer as $eProducer) {

			if($eProducer['datesFrequency'] !== NULL) {
				$rhythms[] = [$eProducer, self::getRhythmDates($eProducer['datesFrequency'], $eProducer['datesStartAt'], $eProducer['datesEndAt'], $dates)];
			}

		}

		foreach($cDistribution as $eDistribution) {

			$cProducerOffRhythm = new \Collection();

			if(
				$rhythms !== [] and
				$eDistribution['status'] === Distribution::ACTIVE and
				$eDistribution['shopDate']->isPast() === FALSE
			) {

				$producers = [];

				foreach([$eDistribution['cDistributionHolder'], $eDistribution['cDistributionHolderOff']] as $cDistributionHolder) {
					foreach($cDistributionHolder as $eDistributionHolder) {
						$producers[] = $eDistributionHolder['producer']['id'];
					}
				}

				foreach($rhythms as [$eProducer, $rhythm]) {

					if(
						in_array($eDistribution['shopDate']['deliveryDate'], $rhythm, TRUE) and
						in_array($eProducer['id'], $producers, TRUE) === FALSE
					) {
						$cProducerOffRhythm[$eProducer['id']] = $eProducer;
					}

				}

			}

			$eDistribution['cProducerOffRhythm'] = $cProducerOffRhythm;

		}

	}

	/**
	 * Les dates postées, une fois pour toute la sélection : le panneau de la fiche pose une seule
	 * liste, et N appels à `build()` lèveraient N fois le même refus, `Fail::log()` ne dédoublonnant
	 * pas (même raison que `DutyLib::prepareTemplate()`).
	 *
	 * Un refus laisse la liste incomplète, et c'est le `FailWatch` de l'appelant qui arrête avant
	 * toute écriture. Une liste vide est un choix légitime : ce producteur ne tient plus rien.
	 */
	public static function prepareDistributions(\Collection $cDistributionDesignable, array $distributions): \Collection {

		$cDistribution = new \Collection();

		foreach($distributions as $distribution) {

			// Un POST forgé peut imbriquer un cran de plus (`distributions[0][0]`), et le cast élément
			// rendrait alors la chaîne « Array », après un `Warning` qui se glisse dans le corps de la
			// réponse et casse le `JSON.parse` du client.
			if(is_scalar($distribution) === FALSE) {
				DistributionHolder::fail('distribution.check', wrapper: 'distributions');
				continue;
			}

			$l = new \PropertyList('create');

			// Les cases partagent un seul champ : un refus se pose sur le groupe, seul nœud que l'écran
			// porte (`[data-wrapper~="distributions"]`).
			$l->setWrapper(fn(string $property): string => 'distributions');

			$eDistributionHolder = new DistributionHolder(['cDistributionDesignable' => $cDistributionDesignable]);
			$eDistributionHolder->build(self::getPropertiesCreate(), ['distribution' => $distribution], $l);

			if($l->getInvalid() !== []) {
				continue;
			}

			$cDistribution[$eDistributionHolder['distribution']['id']] = $eDistributionHolder['distribution'];

		}

		return $cDistribution;

	}

	/**
	 * Aligne les dates tenues par ce producteur sur la liste posée : ajout et retrait, dans une seule
	 * transaction, bornés à ce que le panneau a proposé.
	 *
	 * ⚠️ La lecture ne porte que sur `$cDistributionDesignable`, jamais sur toutes les désignations du
	 * producteur : une date passée ou annulée n'est pas dans la liste que le panneau montre, et ne
	 * doit donc jamais être touchée par ce qu'il poste.
	 *
	 * ⚠️ Une date ne se retire que si `DistributionHolder::acceptDelete()` l'admet. Une livraison que
	 * le producteur a annulée ou reportée garde la trace de ce qui est arrivé à ses paniers, une date
	 * où un adhérent a un panier, signé ou reporté vers elle, lui est due : seul le producteur peut
	 * l'annuler ou la reporter, et une date vers laquelle une livraison est reportée, par le producteur
	 * ou par le bureau, a été annoncée aux adhérents, brouillons compris (`getSubscribedSql()`). Le panneau les montre
	 * cochées sans les laisser décocher (`DistributionUi::getHolderCalendar()`), et une ligne qui
	 * manquerait au POST est gardée.
	 *
	 * Un brouillon ne retient pas la date : il en perd la ligne et la grille
	 * (`SubscriptionDistributionLib::deleteDraftByDistributions()`), et devient ce qu'il serait s'il
	 * était créé après le retrait. Il peut ainsi tomber sous le minimum de dates du contrat et se
	 * signer tel quel, parce que ce minimum juge le choix de l'adhérent et non le retrait du
	 * producteur, comme pour une souscription signée qui perd une date annulée (décidé le 2026-11-12).
	 *
	 * Les verrous se prennent dans l'ordre de tout le paquet (`DistributionLib::lockAmap()`), contrats
	 * puis souscriptions puis lignes :
	 * 1. les contrats du producteur (`SubscriptionLib::lockContractsByProducer()`), ce qui sérialise
	 *    une signature ou une souscription concurrente, qui rendent une date souscrite par sa ligne ;
	 * 2. ses désignations, relues sous verrou avec `subscribed` (`getSubscribedSql()`). Un `FOR UPDATE` ne
	 *    verrouille pas les lignes de sa sous-requête, qui lit l'instantané : celui-ci se fige à cette
	 *    lecture, la première de la transaction qui n'est pas verrouillante, donc après le verrou des
	 *    contrats ;
	 * 3. les brouillons et leurs lignes, retirés des dates qui partent ;
	 * 4. les désignations retirées puis créées, les dates neuves écartées des contrats qui portent une
	 *    sélection (`ContractExclusionLib::excludeHeldLater()`), et les montants recalculés après
	 *    toutes ces écritures, ceux des brouillons par leurs souscriptions,
	 *    `recalculateByDistributions()` ne retrouvant plus une souscription dont la ligne est partie.
	 *
	 * Une absence qui reporte un panier vers la date pendant le retrait ne prend que le verrou de sa
	 * souscription, mais `SubscriptionDistribution::acceptHost()` exige que la souscription garde déjà
	 * la date, qui est alors souscrite. Le report d'une livraison par le producteur
	 * (`cancelDelivery()`) prend, après celui de l'AMAP et dans le même ordre, le verrou des contrats,
	 * et relit sa date d'accueil dessous : il part après un retrait qui l'a précédé, et se refuse si sa date est partie, ou
	 * passe avant, et le retrait lit alors la date d'accueil qu'il a écrite. ⚠️ Le report par le
	 * bureau (`DistributionLib::cancelCollection()`) lit sa date d'accueil avant sa transaction et ne
	 * prend pas le verrou des contrats : un retrait de cette date au même instant n'est pas exclu, et
	 * le fermer demanderait le verrou des contrats de chaque producteur reporté.
	 */
	public static function synchronizeByProducer(Producer $eProducer, \Collection $cDistributionDesignable, \Collection $cDistribution): void {

		DistributionHolder::model()->beginTransaction();

			SubscriptionLib::lockContractsByProducer($eProducer);

			$cDistributionHolder = DistributionHolder::model()
				->select(DistributionHolder::getSelection() + [
					'subscribed' => new \Sql(self::getSubscribedSql('m1.producer', 'm1.distribution'), 'bool')
				])
				->whereProducer($eProducer)
				->where('m1.distribution', 'IN', $cDistributionDesignable)
				->option('for-update')
				->getCollection();

			$distributions = [];
			$cDistributionHolderWithdrawn = new \Collection();
			$cDistributionChanged = new \Collection();

			foreach($cDistributionHolder as $eDistributionHolder) {

				$distributions[] = $eDistributionHolder['distribution']['id'];

				if(
					$eDistributionHolder['status'] === DistributionHolder::ACTIVE and
					$cDistribution->offsetExists($eDistributionHolder['distribution']['id']) === FALSE and
					$eDistributionHolder->acceptDelete()
				) {
					$cDistributionHolderWithdrawn[] = $eDistributionHolder;
				}

			}

			$cDistributionWithdrawn = $cDistributionHolderWithdrawn->getColumnCollection('distribution');

			$cSubscriptionDraft = SubscriptionDistributionLib::deleteDraftByDistributions($eProducer, $cDistributionWithdrawn);

			foreach($cDistributionHolderWithdrawn as $eDistributionHolder) {
				self::delete($eDistributionHolder);
				$cDistributionChanged[] = $eDistributionHolder['distribution'];
			}

			$cDistributionCreated = new \Collection();

			foreach($cDistribution as $eDistribution) {

				if(in_array($eDistribution['id'], $distributions, TRUE) === FALSE) {

					self::create(new DistributionHolder([
						'distribution' => $eDistribution,
						'producer' => $eProducer
					]));

					$cDistributionCreated[] = $eDistribution;
					$cDistributionChanged[] = $eDistribution;

				}

			}

			ContractExclusionLib::excludeHeldLater($eProducer, $cDistributionCreated);

			// Une date que le producteur tient ou ne tient plus entre dans ses contrats ou en sort, et le
			// montant des souscriptions qui la portent avec elle.
			SubscriptionPaymentLib::recalculateByDistributions($cDistributionChanged);
			SubscriptionPaymentLib::recalculateBySubscriptions($cSubscriptionDraft);

		DistributionHolder::model()->commit();

	}

	/**
	 * Les producteurs actifs de l'AMAP, pour le panneau « Choisir des producteurs » d'une date
	 * (`DistributionUi::updateHolders()`), chacun tel que le panneau des dates de sa fiche montrerait
	 * cette date : cochée quand il y est désigné (`isHeld`, `DistributionHolder::getStatusesDesignated()`),
	 * figée quand l'enregistrement n'y changerait rien (`isLocked`), avec sa désignation, d'où le
	 * panneau tire la raison (`eDistributionHolder`). `synchronizeByProducer()` ne crée
	 * pas de désignation là où le producteur a déjà une ligne, quel qu'en soit l'état, et ne retire
	 * qu'une date tenue que `DistributionHolder::acceptDelete()` admet.
	 *
	 * `producer` pointe un rattachement de cette AMAP : la lecture est bornée par la liste.
	 */
	public static function getChoicesByDistribution(Distribution $eDistribution): \Collection {

		$eDistribution->expects(['amap']);

		// Indexée par producteur, dans l'ordre des noms : `prepareProducers()` y reconnaît les cases postées.
		$cProducer = new \Collection();

		foreach(ProducerLib::getByAmap($eDistribution['amap']) as $eProducer) {
			$cProducer[$eProducer['id']] = $eProducer;
		}

		if($cProducer->empty()) {
			return $cProducer;
		}

		// Les deux termes de `getSubscribedSql()` lus à part : la ligne figée dit lequel la retient.
		$cDistributionHolder = DistributionHolder::model()
			->select([
				'producer', 'status',
				'distribution' => ['shopDate' => ['deliveryDate']],
				'served' => new \Sql(self::getServedSql('m1.producer', 'm1.distribution', inContract: FALSE), 'bool'),
				'hosting' => new \Sql(self::getPostponedToSql('m1.producer', 'm1.distribution'), 'bool')
			])
			->whereDistribution($eDistribution)
			->whereProducer('IN', $cProducer)
			->getCollection(NULL, NULL, 'producer');

		self::fillPostponedTo($cDistributionHolder->find(fn(DistributionHolder $eDistributionHolder) => ($eDistributionHolder['status'] === DistributionHolder::POSTPONED), clone: FALSE));
		self::fillLockServed($eDistribution, $cDistributionHolder);

		foreach($cProducer as $eProducer) {

			$eDistributionHolder = $cDistributionHolder->offsetExists($eProducer['id']) ? $cDistributionHolder[$eProducer['id']] : new DistributionHolder();

			$eProducer['eDistributionHolder'] = $eDistributionHolder;
			$eProducer['isHeld'] = ($eDistributionHolder->notEmpty() and in_array($eDistributionHolder['status'], DistributionHolder::getStatusesDesignated(), TRUE));
			$eProducer['isLocked'] = ($eDistributionHolder->notEmpty() and ($eDistributionHolder['status'] !== DistributionHolder::ACTIVE or $eDistributionHolder['served'] or $eDistributionHolder['hosting']));

		}

		return $cProducer;

	}

	/**
	 * Ce que `served` retient sur une date tenue, pour que la ligne figée le dise : `basket` quand un
	 * adhérent y a un panier à préparer, lu par la feuille de la date
	 * (`SubscriptionDistributionLib::getSheetByProducersAndDistribution()`), qui écarte une date
	 * qu'aucune vente ne sert plus (`SubscriptionDistribution::getUnservedSql()`), et `absence` quand
	 * un adhérent y a posé une absence (`getAbsentByProducerAndDistribution()`), lue seulement là où
	 * ni un panier ni une livraison reportée (`hosting`) ne la retiennent déjà, l'ordre où la ligne
	 * les dit. Une date tenue sans aucun des trois ne garde que des paniers qui n'y sont plus servis.
	 */
	private static function fillLockServed(Distribution $eDistribution, \Collection $cDistributionHolder): void {

		$cDistributionHolderServed = $cDistributionHolder->find(fn(DistributionHolder $eDistributionHolder) => ($eDistributionHolder['status'] === DistributionHolder::ACTIVE and $eDistributionHolder['served']), clone: FALSE);

		$producers = [];

		if($cDistributionHolderServed->notEmpty()) {

			$cProducerServed = $cDistributionHolderServed->getColumnCollection('producer');

			foreach(SubscriptionDistributionLib::getSheetByProducersAndDistribution($cProducerServed, $eDistribution, ['contract' => ['producer']]) as $eSubscriptionDistribution) {
				$producers[$eSubscriptionDistribution['subscription']['contract']['producer']['id']] = TRUE;
			}

		}

		foreach($cDistributionHolder as $eDistributionHolder) {

			$eDistributionHolder['basket'] = isset($producers[$eDistributionHolder['producer']['id']]);
			$eDistributionHolder['absence'] = (
				$eDistributionHolder['basket'] === FALSE and
				$eDistributionHolder['hosting'] === FALSE and
				$cDistributionHolderServed->offsetExists($eDistributionHolder['producer']['id']) and
				SubscriptionDistributionLib::getAbsentByProducerAndDistribution($eDistributionHolder['producer'], $eDistribution, ['status'])->notEmpty()
			);

		}

	}

	/**
	 * Les producteurs cochés, une fois pour toute la liste, sur le modèle de `prepareDistributions()` :
	 * un identifiant qui n'est pas celui d'un producteur proposé par le panneau se refuse
	 * (`DistributionHolder::properties()`, étape `designable`), et c'est le `FailWatch` de l'appelant qui
	 * arrête avant toute écriture. Aucune case cochée est un choix légitime.
	 */
	public static function prepareProducers(\Collection $cProducerDesignable, array $producers): \Collection {

		$cProducerChecked = new \Collection();

		foreach($producers as $producer) {

			// Même garde que `prepareDistributions()` : un cran d'imbrication de plus rendrait la chaîne
			// « Array » au cast élément.
			if(is_scalar($producer) === FALSE) {
				DistributionHolder::fail('producer.check', wrapper: 'producers');
				continue;
			}

			$l = new \PropertyList('create');

			// Les cases partagent un seul champ : un refus se pose sur le groupe.
			$l->setWrapper(fn(string $property): string => 'producers');

			$eDistributionHolder = new DistributionHolder(['cProducerDesignable' => $cProducerDesignable]);
			$eDistributionHolder->build(['producer'], ['producer' => $producer], $l);

			if($l->getInvalid() !== []) {
				continue;
			}

			$cProducerChecked[$eDistributionHolder['producer']['id']] = $cProducerDesignable[$eDistributionHolder['producer']['id']];

		}

		return $cProducerChecked;

	}

	/**
	 * « Choisir des producteurs » d'une date : chaque producteur dont la case change voit la date
	 * cochée ou décochée comme dans le panneau des dates de sa fiche (`synchronizeByProducer()`),
	 * borné à cette seule date. Ni son rythme ni sa période ne changent : le calendrier de sa fiche
	 * garde la date cochée hors de son rythme comme une date en plus et la date du rythme décochée
	 * comme une exception (`getHolderCalendarByProducer()`), et la ligne de la date montre la seconde
	 * (`fillOffRhythm()`). Un producteur figé (`isLocked`) n'est pas touché.
	 *
	 * ⚠️ Le calendrier de sa fiche s'arrête à sa période (`getHolderCalendarByProducer()`) : une date
	 * cochée ici hors de cette période ne s'y montre pas, et le producteur ne la retire de son côté
	 * qu'après avoir élargi sa période. Ici, elle se décoche comme les autres.
	 *
	 * Une transaction par producteur, celle de `synchronizeByProducer()`, et non une pour tous : chacune
	 * prend les contrats de son producteur avant ses désignations, dans l'ordre du paquet
	 * (`DistributionLib::lockAmap()`), qu'une transaction commune romprait en prenant les contrats d'un
	 * producteur après les désignations du précédent. Le bureau qui coche trois producteurs fait ce
	 * qu'il ferait en enregistrant le panneau de chacun.
	 */
	public static function synchronizeByDistribution(Distribution $eDistribution, \Collection $cProducer, \Collection $cProducerChecked): void {

		$cDistribution = new \Collection([$eDistribution['id'] => $eDistribution]);

		foreach($cProducer as $eProducer) {

			$checked = $cProducerChecked->offsetExists($eProducer['id']);

			if($eProducer['isLocked'] or $checked === $eProducer['isHeld']) {
				continue;
			}

			self::synchronizeByProducer($eProducer, $cDistribution, $checked ? $cDistribution : new \Collection());

		}

	}

	/**
	 * Pose sur chaque producteur le nombre de dates **à venir** qu'il tient (`holds`), en une lecture
	 * pour toute la liste.
	 *
	 * À venir et non depuis toujours : la colonne s'intitule « Livre », le panneau de retrait annonce
	 * ce que le producteur ne tiendra plus, et ni l'un ni l'autre ne parle des dates déjà distribuées.
	 */
	public static function fillProducers(\structure\Structure $eStructureAmap, \Collection $cProducer): void {

		if($cProducer->empty()) {
			return;
		}

		$cDistributionHolder = DistributionHolder::model()
			->select([
				'producer',
				'holds' => new \Sql('COUNT(*)', 'int')
			])
			->where('m1.status', DistributionHolder::ACTIVE)
			->join(Distribution::model(), 'm1.distribution = m2.id AND m2.amap = '.$eStructureAmap['id'].' AND m2.status = '.Distribution::model()->format(Distribution::ACTIVE))
			->join(\shop\Date::model(), 'm2.shopDate = m3.id AND m3.deliveryDate >= CURRENT_DATE')
			->where('m1.producer', 'IN', $cProducer)
			->group('m1.producer')
			->getCollection();

		$holds = [];

		foreach($cDistributionHolder as $eDistributionHolder) {
			$holds[$eDistributionHolder['producer']['id']] = $eDistributionHolder['holds'];
		}

		foreach($cProducer as $eProducer) {
			$eProducer['holds'] = $holds[$eProducer['id']] ?? 0;
		}

	}

	/**
	 * Combien de dates à venir ce producteur tient. Le jour vient de l'horloge et non du serveur SQL :
	 * ce compte décide si un contrat peut s'ouvrir (`Contract::startAt.heldDates`), et un décor bâti
	 * sous une horloge figée doit pouvoir en ouvrir un.
	 */
	public static function countUpcomingByProducer(Producer $eProducer): int {

		$eProducer->expects(['id', 'amap']);

		return DistributionHolder::model()
			->where('m1.status', DistributionHolder::ACTIVE)
			->join(Distribution::model(), 'm1.distribution = m2.id AND m2.amap = '.$eProducer['amap']['id'].' AND m2.status = '.Distribution::model()->format(Distribution::ACTIVE))
			->join(\shop\Date::model(), 'm2.shopDate = m3.id AND m3.deliveryDate >= '.\shop\Date::model()->format(\Clock::date()))
			->whereProducer($eProducer)
			->count();

	}

	/**
	 * Combien de dates à venir ce producteur ne tiendra plus une fois retiré de l'AMAP : celles où il
	 * ne sert aucune souscription, les autres restant les siennes (`getDeliveringSql()`).
	 */
	public static function countUpcomingUnservedByProducer(Producer $eProducer): int {
		return self::whereUpcomingUnserved($eProducer)->count();
	}

	/**
	 * La première de ces dates, qui date la perte dans les panneaux de retrait et de départ.
	 */
	public static function getFirstUpcomingUnservedByProducer(Producer $eProducer): ?string {
		return self::whereUpcomingUnserved($eProducer)->getValue(new \Sql('MIN(m3.deliveryDate)'));
	}

	private static function whereUpcomingUnserved(Producer $eProducer): DistributionHolderModel {

		$eProducer->expects(['id', 'amap']);

		return DistributionHolder::model()
			->where('m1.status', DistributionHolder::ACTIVE)
			->join(Distribution::model(), 'm1.distribution = m2.id AND m2.amap = '.$eProducer['amap']['id'].' AND m2.status = '.Distribution::model()->format(Distribution::ACTIVE))
			->join(\shop\Date::model(), 'm2.shopDate = m3.id AND m3.deliveryDate >= '.\shop\Date::model()->format(\Clock::date()))
			->whereProducer($eProducer)
			->where('NOT '.self::getServedSql('m1.producer', 'm1.distribution', inContract: TRUE));

	}

	/**
	 * Les dates à venir que tient ce producteur, pour l'écran de sa propre structure. Le jour vient de
	 * l'horloge, comme pour `countUpcomingByProducer()` : le tunnel qui les lit et la création qui les
	 * compte jugent le même jour, horloge figée comprise.
	 *
	 * ⚠️ La jointure n'est pas un doublon de la sous-sélection : une propriété déléguée part en requête
	 * séparée, sans alias dans celle-ci, donc ni le tri par jour ni le filtre ne pourraient s'y
	 * appuyer (même contrainte que `DistributionLib::getByAmap()`).
	 */
	public static function getUpcomingByProducer(Producer $eProducer): \Collection {

		$eProducer->expects(['id', 'amap']);

		return DistributionHolder::model()
			->select([
				'id',
				'distribution' => Distribution::getSelection()
			])
			->where('m1.status', DistributionHolder::ACTIVE)
			->join(Distribution::model(), 'm1.distribution = m2.id AND m2.amap = '.$eProducer['amap']['id'].' AND m2.status = '.Distribution::model()->format(Distribution::ACTIVE))
			->join(\shop\Date::model(), 'm2.shopDate = m3.id AND m3.deliveryDate >= '.\shop\Date::model()->format(\Clock::date()))
			->join(Producer::model(), 'm1.producer = m4.id AND '.self::getDeliveringSql('m4', 'm1.distribution'))
			->where('m1.producer', $eProducer)
			->sort(new \Sql('m3.deliveryDate ASC, m2.id ASC'))
			->getCollection()
			->getColumnCollection('distribution');

	}

	/**
	 * La fiche d'une date à venir que tient ce producteur (`DistributionUi::getHeldDeck()`), lue comme
	 * sur l'écran de l'AMAP : porteurs, date ouverte à la création des ventes, produits, rangs et
	 * points. Une date qu'il ne tient pas, ou plus, rend une distribution vide.
	 *
	 * Bornée à un contrat, c'est la fiche de l'onglet Distributions du contrat : produits, rangs,
	 * compteurs et montants des ventes ne portent que sur les souscriptions de ce contrat
	 * (`SaleLib::fillSales()`). Le geste « Créer les ventes » garde son effet sur toute la date, une
	 * date servant tous les contrats du producteur par la même vente (R-29), et son libellé compte les
	 * adhérents de la date (`pendingCustomersDate`).
	 *
	 * La date ouverte à la création des ventes se décide sur toutes les dates tenues
	 * (`fillSalesOpen()`), d'où leur lecture entière pour n'en garder qu'une.
	 */
	public static function getHeldDeck(Producer $eProducer, ?int $distributionId, Contract $eContract = new Contract()): Distribution {

		return self::getHeldDecks($eProducer, ($distributionId === NULL) ? [] : [$distributionId], $eContract)->first() ?? new Distribution();

	}

	/**
	 * Les fiches de plusieurs dates à venir de ce producteur, chaque lecture faite une fois pour toutes
	 * (`SaleLib::fillSalesRowsByDistributions()`) : l'onglet Distributions d'un contrat en montre une par
	 * onglet. Rangées par jour et indexées par identifiant ; une date qu'il ne tient pas n'y est pas.
	 *
	 * @param int[] $distributionIds
	 */
	public static function getHeldDecks(Producer $eProducer, array $distributionIds, Contract $eContract = new Contract()): \Collection {

		if($distributionIds === []) {
			return new \Collection();
		}

		// L'année comme sur l'écran de l'AMAP, dont la fiche doit être la même octet pour octet.
		$cDistribution = self::getUpcomingByProducer($eProducer);
		DistributionLib::fillWithYear($cDistribution);

		self::fillSalesOpen($eProducer, $cDistribution);

		$cDistributionDeck = new \Collection();

		foreach($cDistribution as $eDistribution) {
			if(in_array($eDistribution['id'], $distributionIds, TRUE)) {
				$cDistributionDeck[$eDistribution['id']] = $eDistribution;
			}
		}

		if($cDistributionDeck->empty()) {
			return $cDistributionDeck;
		}

		self::fillDistributions($eProducer['amap'], $cDistributionDeck);
		DistributionContentLib::fillByProducer($eProducer, $cDistributionDeck);
		SaleLib::fillSalesRowsByDistributions($eProducer, $cDistributionDeck, $eContract);
		DistributionLib::fillPoints($cDistributionDeck);

		return $cDistributionDeck;

	}

	/**
	 * Les dates à venir que le bureau a annulées et que ce producteur devait livrer (G11-05) : il les
	 * lit à leur place parmi ses dates, au lieu qu'elles disparaissent. La livraison reste `ACTIVE`
	 * quand l'annulation déduit les paniers (`DistributionLib::cancelCollection()`), et une livraison
	 * `POSTPONED` vient d'un report d'avant son retrait ; celle que le producteur a lui-même annulée
	 * n'en fait pas partie, la distribution restant active (`getSkippedUpcomingByProducer()`).
	 */
	public static function getCanceledUpcomingByProducer(Producer $eProducer): \Collection {

		$eProducer->expects(['id', 'amap']);

		return DistributionHolder::model()
			->select([
				'distribution' => Distribution::getSelection()
			])
			->where('m1.status', 'IN', [DistributionHolder::ACTIVE, DistributionHolder::POSTPONED])
			->join(Distribution::model(), 'm1.distribution = m2.id AND m2.amap = '.$eProducer['amap']['id'].' AND m2.status = '.Distribution::model()->format(Distribution::CANCELED))
			->join(\shop\Date::model(), 'm2.shopDate = m3.id AND m3.deliveryDate >= '.\shop\Date::model()->format(\Clock::date()))
			->where('m1.producer', $eProducer)
			->sort(new \Sql('m3.deliveryDate ASC, m2.id ASC'))
			->getCollection()
			->getColumnCollection('distribution');

	}

	/**
	 * Les dates à venir où ce producteur a annulé sa livraison (« Annuler ma livraison »), alors que
	 * l'AMAP distribue : la livraison passe à `CANCELED`, la distribution reste active, et la date
	 * reste à son calendrier au lieu de le quitter. Une livraison annulée ne se rétablit pas, comme
	 * l'annonce au producteur le panneau d'annulation (`DistributionHolderUi`).
	 *
	 * Elle lit le même producteur que les dates qu'il tient (`getUpcomingByProducer()`) : retiré, il
	 * ne garde au calendrier que les dates qu'une de ses souscriptions porte encore
	 * (`getDeliveringSql()`).
	 */
	public static function getSkippedUpcomingByProducer(Producer $eProducer): \Collection {

		$eProducer->expects(['id', 'amap']);

		return DistributionHolder::model()
			->select([
				'distribution' => Distribution::getSelection()
			])
			->where('m1.status', DistributionHolder::CANCELED)
			->join(Distribution::model(), 'm1.distribution = m2.id AND m2.amap = '.$eProducer['amap']['id'].' AND m2.status = '.Distribution::model()->format(Distribution::ACTIVE))
			->join(\shop\Date::model(), 'm2.shopDate = m3.id AND m3.deliveryDate >= '.\shop\Date::model()->format(\Clock::date()))
			->join(Producer::model(), 'm1.producer = m4.id AND '.self::getDeliveringSql('m4', 'm1.distribution'))
			->where('m1.producer', $eProducer)
			->sort(new \Sql('m3.deliveryDate ASC, m2.id ASC'))
			->getCollection()
			->getColumnCollection('distribution');

	}

	/**
	 * Les dates à venir que tiennent ces producteurs, toutes en une requête, pour la liste des AMAP
	 * qu'une structure livre (A1-cartes) : une carte par AMAP, qui ne peut pas payer une lecture
	 * chacune.
	 *
	 * La même lecture que `getUpcomingByProducer()`, jointures et tri compris, avec deux différences.
	 * La borne de l'AMAP passe par le rattachement (`m4`) au lieu d'une valeur écrite dans la
	 * jointure, chaque ligne gardant ainsi la sienne. Et le tri commence par le producteur, pour que
	 * la première ligne de chacun soit sa prochaine date : l'appelant la garde et laisse les autres.
	 *
	 * Rend les lignes de permanence et non les dates : c'est la ligne qui dit de quel producteur la
	 * date est la prochaine.
	 */
	public static function getUpcomingByProducers(\Collection $cProducer): \Collection {

		if($cProducer->empty()) {
			return new \Collection();
		}

		return DistributionHolder::model()
			->select([
				'id',
				'producer',
				'distribution' => Distribution::getSelection()
			])
			->where('m1.status', DistributionHolder::ACTIVE)
			->join(Distribution::model(), 'm1.distribution = m2.id AND m2.status = '.Distribution::model()->format(Distribution::ACTIVE))
			->join(\shop\Date::model(), 'm2.shopDate = m3.id AND m3.deliveryDate >= CURRENT_DATE')
			->join(Producer::model(), 'm1.producer = m4.id AND m4.amap = m2.amap AND '.self::getDeliveringSql('m4', 'm1.distribution'))
			->where('m1.producer', 'IN', $cProducer)
			->sort(new \Sql('m1.producer ASC, m3.deliveryDate ASC, m2.id ASC'))
			->getCollection();

	}

	/**
	 * La livraison de ce producteur sur cette date, celle que ses panneaux annulent, reportent ou
	 * règlent, vide quand il ne la tient pas : la page répond alors 404. Le rattachement est celui que
	 * la page a validé, posé tel quel sur la ligne.
	 */
	public static function getByProducerAndDistribution(Producer $eProducer, ?int $distributionId): DistributionHolder {

		if($distributionId === NULL) {
			return new DistributionHolder();
		}

		$eDistributionHolder = DistributionHolder::model()
			->select(DistributionHolder::getSelection())
			->whereProducer($eProducer)
			->whereDistribution($distributionId)
			->get();

		if($eDistributionHolder->notEmpty()) {
			$eDistributionHolder['producer'] = $eProducer;
		}

		return $eDistributionHolder;

	}

	/**
	 * Le geste du panneau du contenu d'une date : les adhérents lisent ou non les quantités des
	 * compositions de ce producteur à cette date seule, la suivante gardant son propre choix.
	 */
	public static function updateContentQuantities(DistributionHolder $e, array $input): void {

		$fw = new \FailWatch();

		$e->build(['contentQuantities'], $input);

		$fw->validate();

		self::update($e, ['contentQuantities']);

	}

	/**
	 * Les producteurs qui cachent les quantités de leurs compositions à cette date, que la carte des
	 * adhérents et l'e-mail de la distribution taisent pour leurs formules.
	 */
	public static function getHiddenQuantitiesProducers(Distribution $eDistribution): array {

		return DistributionHolder::model()
			->select('producer')
			->whereDistribution($eDistribution)
			->whereContentQuantities(FALSE)
			->getColumn('producer')
			->getIds();

	}

	/**
	 * Pose sur chaque ligne composée d'une vente qui garde ses ingrédients (`compositionQuantities`,
	 * posé vrai par `\selling\ItemLib::fillIngredients()`) le choix du producteur de la vente à la
	 * date de la vente dans une AMAP : faux, l'adhérent lit le détail de sa commande sans les
	 * quantités, comme sa carte. Une vente sans date ou sans ligne composée ne coûte aucune requête ;
	 * celle d'une boutique a une date, et la requête n'y trouve aucune distribution.
	 */
	public static function fillCompositionQuantitiesBySale(\selling\Sale $eSale, \Collection $cItem): void {

		$eSale->expects(['structure', 'shopDate']);

		$cItemComposed = $cItem->find(fn(\selling\Item $eItem) => $eItem['compositionQuantities'], clone: FALSE);

		if($eSale['shopDate']->empty() or $cItemComposed->empty()) {
			return;
		}

		$hidden = DistributionHolder::model()
			->join(Distribution::model(), 'm1.distribution = m2.id')
			->join(Producer::model(), 'm1.producer = m3.id AND m3.amap = m2.amap')
			->where('m2.shopDate', $eSale['shopDate'])
			->where('m3.producer', $eSale['structure'])
			->where('m1.contentQuantities', FALSE)
			->exists();

		if($hidden) {
			foreach($cItemComposed as $eItem) {
				$eItem['compositionQuantities'] = FALSE;
			}
		}

	}

	/**
	 * Ce que le panneau d'annulation montre et que le geste relit : les paniers que l'annulation retire
	 * ou fait suivre (`cSubscriptionDistributionEngaged`), leurs adhérents prévenus, par la règle du
	 * bureau (`cCustomerNotified`, `DistributionLib::fillNotified()`), et ceux qu'aucun e-mail n'atteint faute d'adresse (`cCustomerUnreachable`), ce que la déduction retirerait à chaque souscription
	 * (`cSubscriptionDistributionDeducted`), leur total (`amountDeducted`), le sous-titre et les rangs
	 * comme au bureau (`contracts`, `customers` et `withContract`, `DistributionLib::fillCancelContracts()`),
	 * si les prévenus sont ceux de ce tableau (`notifiedAreDeducted`, `isNotifiedAsDeducted()`) et les
	 * livraisons reportées sur la date qu'elle ferait suivre (`cSubscriptionDistributionFollowing`).
	 */
	public static function fillCancel(DistributionHolder $e): void {

		$e->expects(['distribution' => ['amap', 'shopDate' => ['deliveryDate']], 'producer']);

		$eDistribution = $e['distribution'];
		$eProducer = $e['producer'];

		DistributionLib::fillNotified($e, new \Collection([$eDistribution['id'] => $eDistribution]));

		$e['cSubscriptionDistributionFollowing'] = SubscriptionDistributionLib::getHostedFollowing(new \Collection([$eDistribution['id'] => $eDistribution]), $eProducer);
		$e['cSubscriptionDistributionDeducted'] = SubscriptionDistributionLib::prepareDeductedByDistributions(new \Collection([$eDistribution['id'] => $eDistribution]), $eProducer, $e['cSubscriptionDistributionFollowing']);
		$e['amountDeducted'] = SubscriptionDistributionLib::getAmountDeductedByCollection($e['cSubscriptionDistributionDeducted']);
		$e['notifiedAreDeducted'] = self::isNotifiedAsDeducted($e['cSubscriptionDistributionDeducted'], $e['cCustomerNotified'], $e['cCustomerUnreachable']);

		DistributionLib::fillCancelContracts($e, $e['cSubscriptionDistributionDeducted'], $e['cSubscriptionDistributionFollowing']);

		DistributionLib::fillWithYear(new \Collection([$eDistribution['id'] => $eDistribution]));

	}

	/**
	 * La dernière date, passée ou à venir, où l'un de ces producteurs d'une même AMAP a une ligne, quel
	 * qu'en soit l'état. Une date annulée ou reportée compte comme une date tenue : ce n'est pas une
	 * date ajoutée qu'il aurait encore à choisir. NULL quand aucun n'a jamais tenu de date.
	 */
	public static function getLastDateByProducers(\Collection $cProducer): ?string {

		$cProducer->expects(['id', 'amap']);

		return DistributionHolder::model()
			->select(['deliveryDate' => new \Sql('MAX(m3.deliveryDate)')])
			->join(Distribution::model(), 'm1.distribution = m2.id AND m2.amap = '.$cProducer->first()['amap']['id'])
			->join(\shop\Date::model(), 'm2.shopDate = m3.id')
			->where('m1.producer', 'IN', $cProducer)
			->get()['deliveryDate'];

	}

	/**
	 * Le producteur annule sa livraison (G9-21, planche glacon-9 thème 7). Le geste ne touche que sa
	 * ligne de désignation : la distribution du collectif et les autres producteurs restent.
	 *
	 * La déduction est celle de l'annulation du collectif, bornée à ses souscriptions
	 * (`DistributionLib::deductCollection()`) : les ventes de la date sont annulées, la désignation
	 * passe `CANCELED` avec le mot aux adhérents, qui passe par `build()`, et les montants se
	 * recalculent. Les paniers que d'autres dates avaient reportés sur celle-ci restent dus (G11-05).
	 * Une vente qui ne change plus refuse le geste en se nommant.
	 *
	 * La désignation se verrouille en première lecture de la transaction, et son état se relit sous
	 * le verrou : de deux gestes simultanés, le second attend le premier, trouve la livraison déjà
	 * annulée, et se refuse sans rien écrire, là où il déduirait une seconde fois les mêmes paniers
	 * (H8). Les e-mails partent après la validation de la transaction.
	 *
	 * Rend le nombre d'e-mails remis à `SendLib`.
	 */
	public static function cancelDelivery(DistributionHolder $e, array $input): int {

		$e->expects(['id', 'cSubscriptionDistributionEngaged', 'distribution' => ['amap', 'shopDate'], 'producer' => ['producer']]);

		$fw = new \FailWatch();

		$e->build(['message'], $input);

		$fw->validate();

		$cSale = SaleLib::getByHolder($e);

		$cSaleBlocking = SaleLib::getBlocking($cSale);

		if($cSaleBlocking->notEmpty()) {
			DistributionHolder::fail('cancel.sales', ['cSale' => $cSaleBlocking]);
		}

		$fw->validate();

		$e['status'] = DistributionHolder::CANCELED;
		$e['canceledAt'] = \Clock::datetime();

		DistributionHolder::model()->beginTransaction();

			$eDistributionHolderLocked = self::lockForCancel($e);

			if($eDistributionHolderLocked->acceptCancel() === FALSE) {

				DistributionHolder::model()->commit();
				DistributionHolder::fail($eDistributionHolderLocked->getCancelRefusal('status.changed'));

				$fw->validate();

			}

			$cSubscriptionDistributionMoved = DistributionLib::deductCollection(
				new \Collection([$e['distribution']['id'] => $e['distribution']]),
				$e['producer'],
				$e,
				function() use($e, $cSale): bool {

					if(\selling\SaleLib::updatePreparationStatusCollection($cSale, \selling\Sale::CANCELED) === FALSE) {
						return FALSE;
					}

					self::update($e, ['status', 'canceledAt', 'message']);

					return TRUE;

				}
			);

			if($cSubscriptionDistributionMoved === NULL) {
				DistributionHolder::model()->commit();
				$fw->validate();
			}

		DistributionHolder::model()->commit();

		return self::notifyCancel($e, $cSubscriptionDistributionMoved);

	}

	/**
	 * Si les adhérents que le geste prévient, avec ceux qu'il n'atteint pas, sont exactement ceux du
	 * tableau des déductions. Les deux listes ne viennent pas de la même population : l'une suit les
	 * adhérents que le geste prévient, l'autre les paniers que la déduction retire, et rien ne les
	 * tient égales. Quand elles coïncident, le panneau compte les prévenus, que
	 * le tableau nomme déjà ; sinon il les nomme, seul moyen de dire lequel manque.
	 */
	public static function isNotifiedAsDeducted(\Collection $cSubscriptionDistributionDeducted, \Collection $cCustomerNotified, \Collection $cCustomerUnreachable): bool {

		$customersDeducted = [];

		foreach($cSubscriptionDistributionDeducted as $eSubscriptionDistribution) {
			$customersDeducted[] = $eSubscriptionDistribution['subscription']['customer']['id'];
		}

		$customersDeducted = array_unique($customersDeducted);
		$customersNotified = array_merge($cCustomerNotified->getIds(), $cCustomerUnreachable->getIds());

		sort($customersDeducted);
		sort($customersNotified);

		return ($customersDeducted === $customersNotified);

	}

	/**
	 * La livraison relue sous verrou, avec ce que `acceptCancel()` juge : deux
	 * gestes partis de la même lecture s'attendent ici, et le second lit l'état que le premier a
	 * écrit. Appelée dans la transaction du geste, qui tient le verrou jusqu'à sa fin.
	 *
	 * L'AMAP se verrouille d'abord (`DistributionLib::lockAmap()`) : l'annulation d'une autre date,
	 * par le bureau ou par un producteur, peut recompter au même moment les échéances des mêmes
	 * souscriptions, ou annuler la date vers laquelle celle-ci fait passer des paniers reportés, et
	 * chacune doit lire ce que l'autre a écrit. La distribution ensuite, la
	 * livraison enfin : c'est l'ordre de `DistributionLib::lockForCancelCollection()`, et de
	 * `restoreCollection()` qui ne verrouille que la distribution. Le geste du producteur et celui du
	 * bureau s'attendent ainsi sur la même ligne, et le second lit la distribution que le premier a
	 * annulée, au lieu de déduire une seconde fois les mêmes paniers.
	 */
	public static function lockForCancel(DistributionHolder $e): DistributionHolder {

		$e->expects(['id', 'distribution' => ['amap']]);

		DistributionLib::lockAmap($e['distribution']['amap']);

		Distribution::model()
			->select('id')
			->whereId($e['distribution'])
			->getForUpdate();

		return DistributionHolder::model()
			->select(['status', 'distribution' => ['status', 'shopDate' => ['deliveryDate']], 'producer' => ['status']])
			->whereId($e['id'])
			->getForUpdate();

	}

	/**
	 * Les producteurs dont le bureau peut reporter la livraison sur cette distribution : ceux de l'AMAP
	 * qui y ont une désignation active, par leur nom, retirés compris, puisqu'un retiré livre encore les
	 * dates de ses contrats en cours. Le choix posté se lit dans cette liste et nulle part ailleurs.
	 */
	public static function getProducersPostponable(Distribution $eDistribution): \Collection {

		$eDistribution->expects(['amap']);

		$producers = DistributionHolder::model()
			->select(['producer'])
			->whereDistribution($eDistribution)
			->whereStatus(DistributionHolder::ACTIVE)
			->getCollection()
			->getColumnCollection('producer')
			->getIds();

		if($producers === []) {
			return new \Collection();
		}

		return Producer::model()
			->select(Producer::getSelection())
			->whereAmap($eDistribution['amap'])
			->whereId('IN', $producers)
			->getCollection(index: 'id')
			->sort(['producer' => ['name']], natural: TRUE);

	}

	/**
	 * Ce que le panneau du report montre et que le geste relit : les adhérents prévenus, par la règle
	 * d'une date déplacée (`DistributionLib::fillNotified()`, paniers servis et adhérents actifs), si
	 * la livraison sert une commande par date (`ordered`), les dates qui peuvent l'accueillir
	 * (`cDistributionHost`), celle qui est choisie (`eDistributionHost`), les ventes déjà créées
	 * (`sales`) et, pour la date choisie, ce que chaque adhérent y reçoit (`received`).
	 *
	 * Une commande par date ne se reporte pas : ses produits sont ceux du jour, et la désignation est
	 * celle du producteur, pas d'un contrat. C'est la règle des paniers qui suivent une date annulée
	 * (`SubscriptionDistributionLib::getHostedNext()`).
	 */
	public static function fillPostpone(DistributionHolder $e, ?int $postponedTo): void {

		$e->expects(['distribution' => ['amap', 'shopDate' => ['deliveryDate']], 'producer' => ['status']]);

		DistributionLib::fillNotified($e);

		$e['notifiedAreDeducted'] = self::isNotifiedAsDeducted($e['cSubscriptionDistributionEngaged'], $e['cCustomerNotified'], $e['cCustomerUnreachable']);
		$e['ordered'] = self::isOrdered(SubscriptionDistributionLib::getServedByHolder($e));
		$e['cDistributionHost'] = self::getPostponeHosts($e);
		$e['eDistributionHost'] = ($postponedTo !== NULL and $e['cDistributionHost']->offsetExists($postponedTo)) ? $e['cDistributionHost'][$postponedTo] : new Distribution();
		$e['sales'] = SaleLib::getByHolder($e)->find(fn(\selling\Sale $eSale) => $eSale['preparationStatus'] !== \selling\Sale::CANCELED)->count();
		$e['received'] = $e['eDistributionHost']->empty() ? [] : self::getReceived($e, $e['eDistributionHost']);

		DistributionLib::fillCancelContracts($e, $e['cSubscriptionDistributionEngaged'], new \Collection());
		DistributionLib::fillWithYear(new \Collection([$e['distribution']['id'] => $e['distribution']]));

	}

	private static function isOrdered(\Collection $cSubscriptionDistribution): bool {
		return $cSubscriptionDistribution->contains(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['subscription']['contract']['profile'] === Contract::ORDER_BY_DATE);
	}

	/**
	 * Les distributions qui peuvent accueillir le report : actives, de la même AMAP, d'un jour
	 * strictement après le jour quitté, et jamais une distribution du même jour. Celles que le
	 * producteur tient viennent en tête (`held`), puis celles où il n'a aucune désignation. Une date où
	 * sa désignation est annulée, reportée, proposée ou refusée n'en fait pas partie : elle a déjà une
	 * histoire que le report effacerait.
	 *
	 * Un producteur que l'AMAP a retiré ne reporte que sur une date qu'il tient : une désignation neuve
	 * ouvrirait une date à ses contrats, ce que rien ne permet plus à un retiré
	 * (`Contract::acceptCreate()`).
	 */
	private static function getPostponeHosts(DistributionHolder $e): \Collection {

		$eDistribution = $e['distribution'];

		$cDistribution = DistributionLib::getUpcomingByAmap($eDistribution['amap'])
			->find(fn(Distribution $eDistributionUpcoming) => $eDistributionUpcoming['shopDate']['deliveryDate'] > $eDistribution['shopDate']['deliveryDate']);

		if($cDistribution->empty()) {
			return $cDistribution;
		}

		$statuses = [];

		$cDistributionHolder = DistributionHolder::model()
			->select(['distribution', 'status'])
			->whereProducer($e['producer'])
			->whereDistribution('IN', $cDistribution)
			->getCollection();

		foreach($cDistributionHolder as $eDistributionHolder) {
			$statuses[$eDistributionHolder['distribution']['id']] = $eDistributionHolder['status'];
		}

		$cDistributionHeld = new \Collection();
		$cDistributionOther = new \Collection();

		foreach($cDistribution as $distributionId => $eDistributionHost) {

			$status = $statuses[$distributionId] ?? NULL;

			if($status === DistributionHolder::ACTIVE) {
				$eDistributionHost['held'] = TRUE;
				$cDistributionHeld[$distributionId] = $eDistributionHost;
			} else if($status === NULL and $e['producer']['status'] === Producer::ACTIVE) {
				$eDistributionHost['held'] = FALSE;
				$cDistributionOther[$distributionId] = $eDistributionHost;
			}

		}

		$cDistributionHost = $cDistributionHeld->appendCollection($cDistributionOther);

		DistributionLib::fillWithYear($cDistributionHost);

		return $cDistributionHost;

	}

	/**
	 * Ce que chaque adhérent prévenu reçoit le jour choisi : ses paniers de la date quittée et ceux que
	 * le producteur lui livre déjà ce jour-là, par souscription, comme les additionne la vente du jour
	 * (R-29, `SaleLib::prepareHosted()`). Les brouillons n'y sont pas, qui n'engagent personne. Un
	 * adhérent servi le jour d'accueil sans l'être le jour quitté n'y figure pas : rien ne change pour lui.
	 *
	 * @return array<int, array{subscription: Subscription, number: float}>
	 */
	private static function getReceived(DistributionHolder $e, Distribution $eDistributionHost): array {

		$received = [];

		$cSubscriptionDistributionHost = $eDistributionHost['held']
			? SubscriptionDistributionLib::getServedByHolder(new DistributionHolder(['distribution' => $eDistributionHost, 'producer' => $e['producer']]))
			: new \Collection();

		foreach($e['cSubscriptionDistributionEngaged'] as $eSubscriptionDistribution) {

			$eSubscription = $eSubscriptionDistribution['subscription'];

			$received[$eSubscription['id']] ??= ['subscription' => $eSubscription, 'number' => 0.0];
			$received[$eSubscription['id']]['number'] += $eSubscriptionDistribution['number'] ?? $eSubscription['number'];

		}

		foreach($cSubscriptionDistributionHost as $eSubscriptionDistribution) {

			$eSubscription = $eSubscriptionDistribution['subscription'];

			if(array_key_exists($eSubscription['id'], $received) and $eSubscriptionDistribution['engaged']) {
				$received[$eSubscription['id']]['number'] += $eSubscriptionDistribution['number'] ?? $eSubscription['number'];
			}

		}

		// Dans l'ordre des adhérents prévenus (`DistributionLib::fillNotified()`).
		uasort($received, fn(array $first, array $second) => strnatcasecmp($first['subscription']['customer']->getName(), $second['subscription']['customer']->getName()));

		return $received;

	}

	/**
	 * Le report d'une livraison sur une autre distribution de l'AMAP, par le producteur
	 * (`$by = 'producer'`) ou par le bureau (`$by = 'amap'`), le même geste des deux côtés. La
	 * désignation passe `POSTPONED` avec le mot facultatif : la date reste au contrat
	 * (`DistributionHolder::getInContractSql()`), et rien ne change à ce qui est dû. Chaque panier
	 * qu'elle servait part à la date d'accueil (`SubscriptionDistributionLib::postponeByHolder()`).
	 *
	 * Les ventes suivent la règle du joker et de R-29 : celles du jour quitté sont annulées, et chaque
	 * panier entre dans la vente que l'adhérent a déjà le jour d'accueil, ou, faute de vente, dans celle
	 * que la passe des ventes créera. Une vente ne change jamais de date (R1,
	 * `DistributionLib::updateShopDate()`), et un adhérent n'a qu'une vente par date. Une vente qui ne
	 * change plus, d'un jour comme de l'autre, refuse le geste en se nommant.
	 *
	 * Sous les verrous, dans l'ordre de l'annulation (AMAP, contrats du producteur, distribution et
	 * désignation du jour quitté), la distribution et la désignation d'accueil se relisent : le bureau
	 * a pu annuler la distribution ou retirer le producteur depuis le panneau. Les lignes servies et les
	 * ventes d'accueil se relisent aussi, une absence posée entre-temps changeant leurs paniers. Une
	 * date que le producteur ne tient pas reçoit sa désignation, que le bureau ne peut plus lui retirer
	 * (`getPostponedToSql()`).
	 *
	 * Les e-mails partent après la transaction (`notifyPostpone()`). Rend leur nombre.
	 */
	public static function postponeDelivery(DistributionHolder $e, array $input, string $by): int {

		$e->expects(['id', 'cDistributionHost', 'ordered', 'cCustomerNotified', 'distribution' => ['amap', 'shopDate' => ['deliveryDate']], 'producer' => ['producer', 'status']]);

		$fw = new \FailWatch();

		$e->build(['message'], $input);

		$postponedTo = (int)($input['postponedTo'] ?? 0);

		if($e['ordered']) {
			DistributionHolder::fail('postponedTo.order');
		} else if($postponedTo === 0) {
			DistributionHolder::fail('postponedTo.missing');
		} else if($e['cDistributionHost']->offsetExists($postponedTo) === FALSE) {
			DistributionHolder::fail('postponedTo.check');
		}

		$fw->validate();

		$eDistributionHost = $e['cDistributionHost'][$postponedTo];

		$cSale = SaleLib::getByHolder($e);
		$cSaleBlocking = SaleLib::getBlocking($cSale);

		if($cSaleBlocking->notEmpty()) {
			DistributionHolder::fail('postpone.sales', ['cSale' => $cSaleBlocking]);
		}

		$fw->validate();

		$e['status'] = DistributionHolder::POSTPONED;
		$e['canceledAt'] = NULL;

		DistributionHolder::model()->beginTransaction();

			DistributionLib::lockAmap($e['distribution']['amap']);
			SubscriptionLib::lockContractsByProducer($e['producer']);

			$eDistributionHolderLocked = self::lockForCancel($e);

			if($eDistributionHolderLocked->acceptCancel() === FALSE) {

				DistributionHolder::model()->commit();
				DistributionHolder::fail($eDistributionHolderLocked->getCancelRefusal('postpone.changed'));

				$fw->validate();

			}

			// L'AMAP verrouillée, la distribution d'accueil ne change plus d'état, et les contrats
			// verrouillés, la désignation du producteur sur elle non plus : les relire suffit.
			if(self::acceptHostLocked($e, $eDistributionHost, $eDistributionHolderLocked['producer']['status']) === FALSE) {
				DistributionHolder::model()->commit();
				DistributionHolder::fail('postponedTo.check');
				$fw->validate();
			}

			$cSubscriptionDistribution = SubscriptionDistributionLib::getServedByHolder($e);

			if(self::isOrdered($cSubscriptionDistribution)) {
				DistributionHolder::model()->commit();
				DistributionHolder::fail('postponedTo.order');
				$fw->validate();
			}

			$cSaleHost = SaleLib::prepareHosted($cSubscriptionDistribution, $eDistributionHost);
			$cSaleBlocking = SaleLib::getBlocking($cSaleHost);

			if($cSaleBlocking->notEmpty()) {
				DistributionHolder::model()->commit();
				DistributionHolder::fail('postpone.sales', ['cSale' => $cSaleBlocking]);
				$fw->validate();
			}

			// Un refus d'annulation porte déjà son propre message (`Sale::market.cancelAlone`).
			if(\selling\SaleLib::updatePreparationStatusCollection($cSale, \selling\Sale::CANCELED) === FALSE) {
				DistributionHolder::model()->commit();
				$fw->validate();
			}

			// `create()` tait un doublon : la désignation d'accueil se relit, et le panier ne part que
			// vers une désignation active, la seule que la passe des ventes et la feuille servent. Elle se
			// crée après le dernier refus qui valide la transaction : une désignation restée sans report
			// ouvrirait la date aux contrats du producteur. Sous les verrous, aucune autre ne peut naître
			// entre la relecture et `create()` ; si cela arrivait, rien de ce geste ne reste.
			if($eDistributionHost['held'] === FALSE) {

				self::create(new DistributionHolder([
					'distribution' => $eDistributionHost,
					'producer' => $e['producer']
				]));

				$eDistributionHolderHost = DistributionHolder::model()
					->select(['status'])
					->whereProducer($e['producer'])
					->whereDistribution($eDistributionHost)
					->get();

				if($eDistributionHolderHost->empty() or $eDistributionHolderHost['status'] !== DistributionHolder::ACTIVE) {
					DistributionHolder::fail('postponedTo.check');
					$fw->validate(onKo: fn(\FailWatch $fw) => DistributionHolder::model()->rollBack());
				}

				// La date d'accueil devient tenue : elle entre écartée dans les contrats qui portent une
				// sélection, comme une date cochée par le producteur. Les paniers reportés y viennent
				// quand même, leur ligne gardant sa date d'origine au contrat.
				ContractExclusionLib::excludeHeldLater($e['producer'], new \Collection([$eDistributionHost]));

			}

			self::update($e, ['status', 'canceledAt', 'message']);

			SubscriptionDistributionLib::postponeByHolder($cSubscriptionDistribution, $eDistributionHost);

			SaleLib::updateSubscriptionItems($cSaleHost);

		DistributionHolder::model()->commit();

		return self::notifyPostpone($e, $eDistributionHost, $by);

	}

	/**
	 * La distribution d'accueil relue sous les verrous du report : active, de la même AMAP, d'un jour
	 * strictement après le jour quitté et pas encore passé, et la désignation du producteur sur elle
	 * telle que le panneau l'a lue, tenue (`held`) ou absente. Un producteur retiré ne reçoit pas de
	 * désignation neuve (`getPostponeHosts()`) : `$producerStatus` est son état relu par
	 * `lockForCancel()`, un retrait pouvant passer entre le panneau et le geste.
	 */
	private static function acceptHostLocked(DistributionHolder $e, Distribution $eDistributionHost, string $producerStatus): bool {

		$eDistributionLocked = Distribution::model()
			->select(['status', 'shopDate' => ['deliveryDate']])
			->whereId($eDistributionHost)
			->whereAmap($e['distribution']['amap'])
			->get();

		if(
			$eDistributionLocked->empty() or
			$eDistributionLocked['status'] !== Distribution::ACTIVE or
			$eDistributionLocked['shopDate']['deliveryDate'] <= $e['distribution']['shopDate']['deliveryDate'] or
			$eDistributionLocked['shopDate']['deliveryDate'] < \Clock::date()
		) {
			return FALSE;
		}

		$eDistributionHolderHost = DistributionHolder::model()
			->select(['status'])
			->whereProducer($e['producer'])
			->whereDistribution($eDistributionHost)
			->get();

		if($eDistributionHost['held']) {
			return ($eDistributionHolderHost->notEmpty() and $eDistributionHolderHost['status'] === DistributionHolder::ACTIVE);
		} else {
			return ($eDistributionHolderHost->empty() and $producerStatus === Producer::ACTIVE);
		}

	}

	/**
	 * Les e-mails du report, que le geste vienne du producteur ou du bureau : un à chaque adhérent
	 * prévenu, au nom du collectif comme le contenu du panier, et un à l'autre partie, le bureau quand
	 * le producteur reporte, le producteur quand le bureau reporte. Un report change le jour où l'on
	 * vient chercher son panier : il prévient toujours (décidé le 25/11).
	 *
	 * Ce qui est remis à `SendLib` reste sur la livraison, sous `mailsNotified`, pour la raison écrite
	 * sur `DistributionLib::notifyCancel()`.
	 */
	private static function notifyPostpone(DistributionHolder $e, Distribution $eDistributionHost, string $by): int {

		$eStructureAmap = \structure\StructureLib::getById($e['distribution']['amap']);
		$eStructureProducer = \structure\StructureLib::getById($e['producer']['producer']);

		DistributionLib::fillWithYear(new \Collection([$e['distribution']['id'] => $e['distribution'], $eDistributionHost['id'] => $eDistributionHost]));

		$mails = [];

		foreach($e['cCustomerNotified'] as $eCustomer) {

			$content = MailUi::getDeliveryPostponedMail($eStructureAmap, $eStructureProducer, $e, $eDistributionHost, $by, $eCustomer);

			new \mail\SendLib()
				->setStructure($eStructureAmap)
				->setCustomer($eCustomer)
				->setFromName($eStructureAmap['name'])
				->setTo($eCustomer['email'])
				->setReplyTo($eStructureAmap['legalEmail'])
				->setContent(...$content)
				->send();

			$mails[] = [$eCustomer['email'], $content];

		}

		if($by === 'producer') {
			$content = MailUi::getDeliveryPostponedMail($eStructureAmap, $eStructureProducer, $e, $eDistributionHost, $by);
			$to = $eStructureAmap['legalEmail'];
		} else {
			$content = MailUi::getDeliveryPostponedProducerMail($eStructureAmap, $e, $eDistributionHost);
			$to = $eStructureProducer['legalEmail'];
		}

		new \mail\SendLib()
			->setStructure($eStructureAmap)
			->setFromName($eStructureAmap['name'])
			->setTo($to)
			->setReplyTo($eStructureAmap['legalEmail'])
			->setContent(...$content)
			->send();

		$mails[] = [$to, $content];

		$e['mailsNotified'] = $mails;

		return count($mails);

	}

	/**
	 * Les e-mails de l'annulation : un à chaque adhérent prévenu, au nom du collectif
	 * comme le contenu du panier, et une copie au bureau (H9).
	 *
	 * Les paniers reportés sur la date qui partent à la suivante de leur contrat (G11-05,
	 * `$cSubscriptionDistributionMoved`, rangés par `cancelDelivery()` avant l'écriture) se disent à
	 * leur adhérent avec leur nouvelle date, et au bureau à part de ceux qui sont déduits.
	 * L'adhérent dont ce sont les seuls paniers du jour ne lit pas de déduction.
	 *
	 * Ce qui est remis à `SendLib` reste sur la livraison, sous `mailsNotified`, une paire adresse et
	 * contenu par e-mail, pour la raison écrite sur `DistributionLib::notifyCancel()`.
	 */
	private static function notifyCancel(DistributionHolder $e, \Collection $cSubscriptionDistributionMoved): int {

		$e->expects(['cCustomerNotified', 'cSubscriptionDistributionEngaged', 'distribution' => ['amap'], 'producer' => ['producer']]);

		$eStructureAmap = \structure\StructureLib::getById($e['distribution']['amap']);
		$eStructureProducer = \structure\StructureLib::getById($e['producer']['producer']);

		$cDistributionNamed = new \Collection();

		foreach($cSubscriptionDistributionMoved as $eSubscriptionDistribution) {
			$cDistributionNamed[] = $eSubscriptionDistribution['distribution'];
			$cDistributionNamed[] = $eSubscriptionDistribution['eDistributionNext'];
		}

		DistributionLib::fillWithYear($cDistributionNamed);

		$moved = $cSubscriptionDistributionMoved->getIds();

		$cSubscriptionDistributionDeducted = $e['cSubscriptionDistributionEngaged']->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => in_array($eSubscriptionDistribution['id'], $moved, TRUE) === FALSE);

		$customersDeducted = [];

		foreach($cSubscriptionDistributionDeducted as $eSubscriptionDistribution) {
			$customersDeducted[] = $eSubscriptionDistribution['subscription']['customer']['id'];
		}

		$mails = [];

		foreach($e['cCustomerNotified'] as $eCustomer) {

			$cSubscriptionDistributionCustomer = $cSubscriptionDistributionMoved->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['subscription']['customer']->is($eCustomer));

			$content = MailUi::getDeliveryCanceledMail($eStructureAmap, $eStructureProducer, $e, in_array($eCustomer['id'], $customersDeducted, TRUE), $cSubscriptionDistributionCustomer, $eCustomer);

			new \mail\SendLib()
				->setStructure($eStructureAmap)
				->setCustomer($eCustomer)
				->setFromName($eStructureAmap['name'])
				->setTo($eCustomer['email'])
				->setReplyTo($eStructureAmap['legalEmail'])
				->setContent(...$content)
				->send();

			$mails[] = [$eCustomer['email'], $content];

		}

		$content = MailUi::getDeliveryCanceledMail($eStructureAmap, $eStructureProducer, $e, $cSubscriptionDistributionDeducted->notEmpty(), $cSubscriptionDistributionMoved);

		new \mail\SendLib()
			->setStructure($eStructureAmap)
			->setFromName($eStructureAmap['name'])
			->setTo($eStructureAmap['legalEmail'])
			->setReplyTo($eStructureAmap['legalEmail'])
			->setContent(...$content)
			->send();

		$mails[] = [$eStructureAmap['legalEmail'], $content];

		$e['mailsNotified'] = $mails;

		return count($mails);

	}

	/**
	 * Un doublon n'est pas une erreur : deux gestes simultanés qui désignent le producteur sur la même
	 * date veulent le même état, et `UNIQUE(distribution, producer)` dit qu'il est déjà atteint.
	 */
	public static function create(DistributionHolder $e): void {

		$e->expects(['distribution', 'producer']);

		try {
			parent::create($e);
		} catch(\DuplicateException) {
		}

	}

	/**
	 * Réserve l'annonce au producteur de la fin des commandes de cette date
	 * (`SaleLib::announceEndedByProducers()`), et dit si c'est cette passe qui l'a réservée, sur le
	 * modèle de `DistributionLib::reserveDistributionEmail()` : deux passes qui se chevauchent
	 * n'annoncent qu'une fois.
	 */
	public static function reserveOrderEndEmail(DistributionHolder $e): bool {

		$e->expects(['id']);

		$e['orderEndEmailedAt'] = \Clock::datetime();

		return (DistributionHolder::model()
			->select(['orderEndEmailedAt'])
			->whereOrderEndEmailedAt(NULL)
			->update($e) === 1);

	}

}
?>
