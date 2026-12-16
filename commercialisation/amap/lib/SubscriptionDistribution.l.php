<?php
namespace amap;

/**
 * Les dates qu'une souscription engage : l'instantané du calendrier du contrat qu'elle emporte à sa
 * création, brouillon compris, et que la signature fige sans le refaire.
 *
 * Le jeu des dates vient de G1 et de lui seul, `ContractLib::getDistributionsByContract()`, déjà
 * borné au producteur, à la période et aux distributions actives. Ce Lib ne s'en fabrique pas une
 * seconde lecture et ne repose aucun filtre de statut par-dessus : le jour où G1 change sa requête,
 * les deux divergeraient.
 */
class SubscriptionDistributionLib extends SubscriptionDistributionCrud {

	/**
	 * L'état d'un mois dans la frise de l'onglet Adhérents, celui du cahier de caisse : passé et fait,
	 * en cours avec une date devant soi, ou à venir. Un mois sans date n'a pas d'état : il vaut `NULL`
	 * dans `periodMonths`.
	 */
	const MONTH_DONE = 'done';
	const MONTH_TODO = 'todo';
	const MONTH_FUTURE = 'future';

	/**
	 * ⚠️ `distribution` est dans la première liste et pas dans la seconde, `postponedTo` dans la
	 * seconde : le jeu vivant garde **ce qui crée** une ligne ou une date, la ligne garde **ce qui la
	 * modifie**. Une ligne signée ne change jamais de date ; ce qui bouge sur elle, c'est son état,
	 * sa quantité et la date qui a reçu son report. Et l'absence se valide contre la ligne, qui est
	 * un fait de la souscription : on ne redemande pas au calendrier du contrat la permission de
	 * toucher à un engagement déjà pris.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['distribution', 'status', 'number'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['status', 'number', 'postponedTo'];
	}

	/**
	 * Rangées par date de livraison : sans tri, MySQL les rend en pratique dans l'ordre de l'unique
	 * `(subscription, distribution)`, celui de création des distributions, où une distribution déplacée
	 * dans le calendrier ne change pas de place. La fiche, le document et l'accusé
	 * déroulent le calendrier.
	 */
	public static function getBySubscription(Subscription $eSubscription): \Collection {

		$eSubscription->expects(['id']);

		return self::getBySubscriptions(new \Collection([$eSubscription['id'] => $eSubscription]))[$eSubscription['id']];

	}

	/**
	 * Les lignes de chacune de ces souscriptions, telles que `getBySubscription()` les rend, en une
	 * lecture pour toutes : le retrait d'un producteur prépare chacune de ses souscriptions
	 * (`SubscriptionLib::prepareLeave()`), et une lecture par souscription ferait croître le panneau
	 * avec elles. Le tri précède la répartition, qui garde l'ordre de chaque souscription.
	 *
	 * Chaque ligne dit si son panier part sur une date antérieure (`advanced`), qu'il y soit accueilli
	 * ou déduit : la fiche, le document et la formule que la souscription remplace le nomment tous.
	 *
	 * @return array<int, \Collection> par identifiant de souscription, vide pour celle qui n'a aucune ligne
	 */
	public static function getBySubscriptions(\Collection $cSubscription): array {

		$ccSubscriptionDistribution = [];

		foreach($cSubscription as $eSubscription) {
			$ccSubscriptionDistribution[$eSubscription['id']] = new \Collection();
		}

		if($cSubscription->empty()) {
			return $ccSubscriptionDistribution;
		}

		$cSubscriptionDistribution = SubscriptionDistribution::model()
			->select([
				'id', 'subscription', 'distribution' => Distribution::getSelection(),
				'postponedTo' => ['status', 'movedFrom', 'movedAt', 'shopDate' => ['deliveryDate']],
				'status', 'deductedAt', 'number', 'collectedAt',
				'holderStatus' => SubscriptionDistribution::getHolderStatusSql(),
				'holderCanceledAt' => SubscriptionDistribution::getHolderCanceledAtSql(),
				'postponedToHolderStatus' => SubscriptionDistribution::getHolderStatusSql('m1.postponedTo'),
				'unserved' => SubscriptionDistribution::getUnservedSql(0),
				'cSubscriptionDistributionProduct' => SubscriptionDistributionProductLib::delegateBySubscriptionDistribution()
			])
			->whereSubscription('IN', $cSubscription)
			->getCollection(NULL, NULL, 'id')
			->sort(['distribution' => ['shopDate' => ['deliveryDate']]]);

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$eSubscriptionDistribution['advanced'] = $eSubscriptionDistribution->isAdvanced();
			$ccSubscriptionDistribution[$eSubscriptionDistribution['subscription']['id']][$eSubscriptionDistribution['id']] = $eSubscriptionDistribution;
		}

		return $ccSubscriptionDistribution;

	}

	/**
	 * Qui vient à cette date, ce que la tâche du lot I1 lira pour engendrer les ventes.
	 *
	 * Les brouillons en sont exclus : ils portent leurs lignes depuis leur création, mais un
	 * brouillon n'engage personne (`Subscription::isEngaged()`) et l'écran promet qu'il n'engendre
	 * aucune vente. La borne est ici, au point où la date se lit, et non chez les lecteurs à venir.
	 */
	public static function getByDistribution(Distribution $eDistribution): \Collection {

		return SubscriptionDistribution::model()
			->select([
				'id', 'subscription' => Subscription::getSelection(),
				'status', 'number'
			])
			->whereDistribution($eDistribution)
			->whereSubscription('IN', SubscriptionLib::getEngagedIdsSql())
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Ce qui a été reporté sur cette date : le lecteur qui justifie `INDEX(postponedTo)`.
	 *
	 * Bornée aux engagements pour la même raison que `getByDistribution()`.
	 */
	public static function getPostponedTo(Distribution $eDistribution): \Collection {

		return SubscriptionDistribution::model()
			->select([
				'id', 'subscription' => Subscription::getSelection(),
				'distribution' => Distribution::getSelection(),
				'status', 'number'
			])
			->wherePostponedTo($eDistribution)
			->whereSubscription('IN', SubscriptionLib::getEngagedIdsSql())
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * La date qui accueille les paniers de chaque livraison reportée, par date puis par producteur.
	 *
	 * Elle se lit sur les lignes retenues que le report a envoyées ailleurs, et non sur la désignation :
	 * c'est là que `postponedTo` vit, une seconde copie pourrait la contredire. Toutes les lignes d'un
	 * report vont à la même date, `MIN()` ne départage donc rien ; il rend une seule ligne par livraison
	 * sans qu'une date différente, si elle apparaissait, en fasse naître deux.
	 *
	 * @return array<int, array<int, Distribution>> date d'accueil, par distribution puis par producteur
	 */
	public static function getPostponedToByHolders(\Collection $cDistributionHolder): array {

		$cDistributionHolder->expects(['distribution', 'producer']);

		$cSubscriptionDistribution = SubscriptionDistribution::model()
			->select([
				'distribution',
				'producer' => new \Sql('m3.producer', 'int'),
				'host' => new \Sql('MIN(m1.postponedTo)', 'int')
			])
			->join(Subscription::model(), 'm1.subscription = m2.id')
			->join(Contract::model(), 'm2.contract = m3.id')
			->where('m1.status', SubscriptionDistribution::KEPT)
			->where('m1.postponedTo IS NOT NULL')
			->where('m1.distribution', 'IN', $cDistributionHolder->getColumnCollection('distribution')->getIds())
			->where('m3.producer', 'IN', $cDistributionHolder->getColumnCollection('producer')->getIds())
			->group(new \Sql('m1.distribution, m3.producer'))
			->getCollection();

		if($cSubscriptionDistribution->empty()) {
			return [];
		}

		$cDistributionHost = Distribution::model()
			->select(['id', 'status', 'shopDate' => ['deliveryDate']])
			->whereId('IN', array_unique($cSubscriptionDistribution->getColumn('host')))
			->getCollection(NULL, NULL, 'id');

		DistributionLib::fillWithYear($cDistributionHost);

		$hosts = [];

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$hosts[$eSubscriptionDistribution['distribution']['id']][$eSubscriptionDistribution['producer']] = $cDistributionHost[$eSubscriptionDistribution['host']];
		}

		return $hosts;

	}

	/**
	 * Les lignes dont la livraison du producteur sur cette date sert le panier : les dates retenues de
	 * ses souscriptions, et les paniers reportés sur elle (`selectHosted()`), d'une absence comme d'une
	 * livraison reportée. Ce sont celles que son report déplace (G9-21, H2), ou celui du bureau, et dont
	 * son annulation prévient les adhérents.
	 *
	 * Les brouillons sont lus avec les autres : un brouillon signé après le report serait sinon servi
	 * sur une date que le producteur ne livre plus. `engaged` dit ceux dont l'adhérent est prévenu, un
	 * brouillon n'engageant encore personne.
	 *
	 * Deux requêtes, pour la raison écrite sur `getEngagedInContractByDistribution()`, réunies dans
	 * l'ordre des lignes.
	 */
	public static function getServedByHolder(DistributionHolder $e): \Collection {

		$e->expects(['distribution', 'producer']);

		$properties = [
			'id', 'status', 'number', 'postponedTo',
			'distribution' => ['shopDate'],
			'subscription' => [
				'status', 'number',
				'customer' => ['firstName', 'lastName', 'name', 'email', 'status'],
				'product' => ['name'],
				'contract' => ['name', 'profile', 'startAt', 'endAt']
			]
		];

		$cSubscriptionDistribution = SubscriptionDistribution::model()
			->select($properties)
			->join(Subscription::model(), 'm1.subscription = m2.id')
			->join(Contract::model(), 'm2.contract = m3.id')
			->where('m3.producer', $e['producer'])
			->where('m1.distribution', $e['distribution'])
			->where('m1.status', SubscriptionDistribution::KEPT)
			->where('m1.postponedTo IS NULL')
			->getCollection(NULL, NULL, 'id')
			->appendCollection(self::selectHosted($properties, new \Collection([$e['distribution']['id'] => $e['distribution']]), $e['producer'])->getCollection(NULL, NULL, 'id'))
			->sort('id');

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$eSubscriptionDistribution['engaged'] = $eSubscriptionDistribution['subscription']->isEngaged();
		}

		return $cSubscriptionDistribution;

	}

	/**
	 * Les absences posées sur cette date chez ce producteur, reportées ou non, et les paniers déduits
	 * dont elle est la date d'origine : le pli de la date les nomme sous les engagements. L'adhérent
	 * d'un panier déduit ne vient pas plus que celui d'une absence, son panier n'étant servi nulle part.
	 *
	 * Une seule passe, sur la date d'origine : une absence porte `ABSENT` là où elle est posée, et ce
	 * que son report envoie ailleurs est un engagement de la date d'accueil, que `getTwoPasses()` lit
	 * déjà. La sélection de la souscription est à l'appelant, comme pour les deux autres lectures. La
	 * date d'accueil vient avec son jour, que le pli nomme sur le rang de l'absent, et chaque ligne dit
	 * si son panier part sur une date antérieure (`advanced`).
	 */
	public static function getAbsentByProducerAndDistribution(Producer $eProducer, Distribution $eDistribution, array $propertiesSubscription): \Collection {

		return self::getAbsentByProducerAndDistributions($eProducer, new \Collection([$eDistribution['id'] => $eDistribution]), $propertiesSubscription)[$eDistribution['id']] ?? new \Collection();

	}

	/** `getAbsentByProducerAndDistribution()` sur plusieurs dates en une lecture, rangée par date. */
	public static function getAbsentByProducerAndDistributions(Producer $eProducer, \Collection $cDistribution, array $propertiesSubscription): \Collection {

		$ccSubscriptionDistribution = self::selectEngaged(new \Collection([$eProducer['id'] => $eProducer]), $propertiesSubscription)
			->select([
				'status',
				'distribution' => ['shopDate' => ['deliveryDate']],
				'postponedTo' => ['shopDate' => ['deliveryDate']]
			])
			->where('m1.distribution', 'IN', $cDistribution)
			->where('m1.status', 'IN', [SubscriptionDistribution::ABSENT, SubscriptionDistribution::DEDUCTED])
			->getCollection(NULL, NULL, ['distribution', 'id']);

		foreach($ccSubscriptionDistribution as $cSubscriptionDistribution) {
			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
				$eSubscriptionDistribution['advanced'] = $eSubscriptionDistribution->isAdvanced();
			}
		}

		return $ccSubscriptionDistribution;

	}

	/**
	 * Les mêmes engagements à servir, sur plusieurs dates de plusieurs producteurs en deux requêtes,
	 * rangés par date : la liste des AMAP qu'une structure livre (A1-cartes) en montre une par carte
	 * et ne peut pas payer une lecture chacune.
	 *
	 * Le rangement par date suffit à rendre à chaque producteur ce qui est à lui, sans filtre de
	 * plus : une date appartient à une seule AMAP, et une structure n'a qu'un rattachement par AMAP
	 * (`UNIQUE(amap, producer)` de `amapProducer`), donc une date de la liste n'est tenue que par un
	 * des producteurs de la liste.
	 *
	 * La sélection de la souscription est à l'appelant : celui qui crée les ventes a besoin du
	 * contrat, du produit et des adhérents, celui qui compte n'a besoin que de l'adhérent, du prix et
	 * de la quantité, et chaque délégué de `Subscription::getSelection()` coûte une requête par passe.
	 *
	 * Deux passes de la même forme : les engagements posés sur la date, puis ceux qu'un report y a
	 * envoyés. La date d'origine d'un report n'est pas servie, la date d'accueil l'est (arbitrage du
	 * 30/09). Les deux collections se réunissent par identifiant de ligne, donc une même souscription
	 * peut en rendre deux ; `SaleLib::createByDistribution()` les additionne en une seule ligne de
	 * vente, la règle étant une ligne par souscription et par date (R-29).
	 *
	 * ⚠️ La borne `KEPT` de la première passe ne voyage pas jusqu'à la seconde : une absence reportée
	 * porte `ABSENT` sur sa date d'origine, et la seconde passe la perdrait. Celle-ci n'écarte que le
	 * panier déduit (`DEDUCTED`), qui garde sa date d'accueil pour la trace sans y être servi, même
	 * quand la date annulée est rétablie, et le report d'une ligne sortie du contrat, que sa date
	 * rétablie rend à la date d'accueil.
	 *
	 * ⚠️ Les colonnes de `m1` sont qualifiées à la main : `whereDistribution()` écrit le nom nu,
	 * et l'anti-join amène `sellingItem.distribution` (`selling/selling.yml:201`, l'enum d'origine du
	 * produit), que MySQL refuse alors comme ambigu. L'échec est à l'exécution, pas à l'écriture.
	 */
	public static function getMissingByProducersAndDistributions(\Collection $cProducer, \Collection $cDistribution, array $propertiesSubscription): \Collection {

		return self::getTwoPasses($cDistribution, fn(string $column) => self::selectMissing($cProducer, $propertiesSubscription, $column));

	}

	/**
	 * Le pendant de `getMissingByProducersAndDistributions()` sans son anti-join : c'est la seule
	 * lecture qui voit un adhérent **déjà servi**, que l'autre écarte par construction. Les deux se
	 * gardent, et l'une ne se déduit pas de l'autre en PHP : leurs bornes de statut diffèrent.
	 */
	public static function getEngagedByProducersAndDistributions(\Collection $cProducer, \Collection $cDistribution, array $propertiesSubscription): \Collection {

		return self::getTwoPasses($cDistribution, fn(string $column) => self::selectEngaged($cProducer, $propertiesSubscription));

	}

	/**
	 * Les couples dont une ligne engagée est déjà entrée dans une vente sur la date qui la sert
	 * (`saleCreatedAt`), lus par les deux passes des engagements :
	 * `[distribution][rattachement] => TRUE`. L'annonce de la fin des commandes au producteur
	 * (`SaleLib::announceEndedByProducers()`) attend qu'une ligne soit née.
	 */
	public static function getSaleCreatedByProducersAndDistributions(\Collection $cProducer, \Collection $cDistribution): array {

		$ccSubscriptionDistribution = self::getTwoPasses($cDistribution, fn(string $column) => self::applyEngaged(SubscriptionDistribution::model())
			->select([
				'id', 'distribution', 'postponedTo',
				'contractProducer' => new \Sql('m3.producer', 'int')
			])
			->where('m3.producer', 'IN', $cProducer)
			->where('m1.saleCreatedAt IS NOT NULL'));

		$created = [];

		foreach($ccSubscriptionDistribution as $distributionId => $cSubscriptionDistribution) {

			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
				$created[$distributionId][$eSubscriptionDistribution['contractProducer']] = TRUE;
			}

		}

		return $created;

	}

	/**
	 * Les lignes servies sur cette date chez ces producteurs, pour la feuille de distribution : les
	 * deux passes des engagements, report compris, chacune avec son émargement, le jour de la date
	 * d'origine, que le rang d'un panier reporté nomme, et l'état des deux dates, que
	 * `SubscriptionDistribution::acceptCollect()` lit sur celle où la ligne est servie.
	 *
	 * Une date qu'aucune vente ne sert plus à l'adhérent (`SubscriptionDistribution::getUnservedSql()`)
	 * n'a pas de panier à préparer : la feuille l'écarte sur ses deux passes, là où le panneau des
	 * ventes, qui lit les mêmes passes, la garde pour la dire non servie.
	 */
	public static function getSheetByProducersAndDistribution(\Collection $cProducer, Distribution $eDistribution, array $propertiesSubscription): \Collection {

		$cDistribution = new \Collection([$eDistribution['id'] => $eDistribution]);

		return self::getTwoPasses($cDistribution, fn(string $column) => self::selectEngaged($cProducer, $propertiesSubscription)
			->select([
				'holderStatus' => SubscriptionDistribution::getHolderStatusSql(),
				'distribution' => ['status', 'shopDate' => ['deliveryDate']],
				'postponedTo' => ['status', 'shopDate' => ['deliveryDate']],
				'collectedAt',
				'collectedBy' => ['firstName', 'lastName']
			])
			->where('NOT '.SubscriptionDistribution::getUnservedSql(0))
		)->get($eDistribution['id'], new \Collection());

	}

	/**
	 * Les paniers non retirés de ces souscriptions, comptés par souscription : servis à une
	 * distribution active déjà passée, sans émargement, chez un producteur qui a émargé au moins un
	 * panier ce jour-là. Un producteur qui n'a rien émargé n'a pas tenu la feuille, et son silence ne
	 * dit pas que personne n'est venu. Avec `$cDistribution`, seules ces distributions comptent.
	 * La feuille se juge sur tous ses paniers, pas sur ceux des souscriptions demandées : la fiche d'un
	 * adhérent n'en lit qu'un par contrat, et son panier seul ne dirait jamais que la feuille a été tenue.
	 *
	 * Une souscription sans panier non retiré n'a pas de clé.
	 *
	 * @return array<int, int> par identifiant de souscription
	 */
	public static function countNotCollectedBySubscriptions(\Collection $cSubscription, \Collection $cDistribution = new \Collection()): array {

		if($cSubscription->empty()) {
			return [];
		}

		$cSubscriptionDistribution = SubscriptionDistribution::model()
			->select([
				'subscription' => ['contract' => ['producer']],
				'status', 'collectedAt',
				'holderStatus' => SubscriptionDistribution::getHolderStatusSql(),
				'unserved' => SubscriptionDistribution::getUnservedSql(0),
				'distribution' => ['status', 'shopDate' => ['deliveryDate']],
				'postponedTo' => ['status', 'shopDate' => ['deliveryDate']]
			])
			->whereSubscription('IN', $cSubscription)
			->whereStatus('!=', SubscriptionDistribution::DEDUCTED)
			->getCollection();

		$today = \Clock::date();

		$served = [];
		$distributions = [];

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			$eDistributionServed = $eSubscriptionDistribution->getDistributionServed();

			if(
				$eSubscriptionDistribution['collectedAt'] !== NULL or
				$eDistributionServed->empty() or
				$eDistributionServed['status'] !== Distribution::ACTIVE or
				$eDistributionServed['shopDate']['deliveryDate'] >= $today or
				($cDistribution->notEmpty() and $cDistribution->offsetExists($eDistributionServed['id']) === FALSE)
			) {
				continue;
			}

			$served[] = [$eSubscriptionDistribution['subscription']['contract']['producer']['id'].'-'.$eDistributionServed['id'], $eSubscriptionDistribution['subscription']['id']];
			$distributions[$eDistributionServed['id']] = $eDistributionServed['id'];

		}

		if($served === []) {
			return [];
		}

		// Une ligne par feuille et par forme de service suffit à dire qu'elle a été tenue, d'où le
		// regroupement : lire chaque panier émargé ferait remonter toute la distribution. La livraison
		// d'origine se corrèle sur les colonnes groupées, et non sur la souscription comme
		// `SubscriptionDistribution::getHolderStatusSql()`, qu'un regroupement ne garde pas. Un panier
		// émargé dit que la feuille a été tenue, que sa vente ait été annulée depuis ou non : il n'est
		// jamais lu comme non servi.
		$cSubscriptionDistributionCollected = SubscriptionDistribution::model()
			->select([
				'status', 'distribution' => ['status'], 'postponedTo',
				'holderStatus' => new DistributionHolderModel()
					->select(['status' => new \Sql('s1.status')])
					->where('s1.distribution', new \Sql('m1.distribution'))
					->where('s1.producer', new \Sql('m3.producer'))
					->getSql(),
				'unserved' => new \Sql('FALSE', 'bool'),
				'producer' => new \Sql('m3.producer', 'int')
			])
			->join(Subscription::model(), 'm1.subscription = m2.id')
			->join(Contract::model(), 'm2.contract = m3.id')
			->where('m1.collectedAt IS NOT NULL')
			->or(
				fn() => $this->where('m1.distribution', 'IN', array_values($distributions)),
				fn() => $this->where('m1.postponedTo', 'IN', array_values($distributions))
			)
			->group([new \Sql('m3.producer'), new \Sql('m1.status'), new \Sql('m1.distribution'), new \Sql('m1.postponedTo')])
			->getCollection();

		$collected = [];

		foreach($cSubscriptionDistributionCollected as $eSubscriptionDistribution) {

			$eDistributionServed = $eSubscriptionDistribution->getDistributionServed();

			if($eDistributionServed->notEmpty()) {
				$collected[$eSubscriptionDistribution['producer'].'-'.$eDistributionServed['id']] = TRUE;
			}

		}

		$counts = [];

		foreach($served as [$sheet, $subscription]) {

			if(isset($collected[$sheet])) {
				$counts[$subscription] = ($counts[$subscription] ?? 0) + 1;
			}

		}

		return $counts;

	}

	/**
	 * Le panier pris, noté sur toutes les lignes servies ce jour-là, à l'heure du geste et au nom de
	 * celui qui le note. Avant le jour de la distribution, la feuille se lit et s'imprime mais ne
	 * s'émarge pas, et le refus le dit.
	 *
	 * L'`UPDATE` est gardé par `collectedAt IS NULL` : deux émargements simultanés, du producteur et du
	 * bureau, passent tous deux la lecture, et le premier garde son heure et son nom.
	 */
	public static function collect(\Collection $cSubscriptionDistribution): void {

		$fw = new \FailWatch();

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			if($eSubscriptionDistribution->acceptCollect()) {
				continue;
			}

			$eDistributionServed = $eSubscriptionDistribution->getDistributionServed();

			if(
				$eDistributionServed->notEmpty() and
				$eDistributionServed['shopDate']['deliveryDate'] > \Clock::date()
			) {
				SubscriptionDistribution::fail('collect.early');
			} else {
				SubscriptionDistribution::fail('collect.refused');
			}

			break;

		}

		$fw->validate();

		SubscriptionDistribution::model()->beginTransaction();

			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

				$eSubscriptionDistribution['collectedAt'] = \Clock::datetime();
				$eSubscriptionDistribution['collectedBy'] = \user\ConnectionLib::getOnline();

				SubscriptionDistribution::model()
					->select(['collectedAt', 'collectedBy'])
					->whereCollectedAt(NULL)
					->update($eSubscriptionDistribution);

			}

		SubscriptionDistribution::model()->commit();

	}

	/**
	 * L'émargement retiré, sur toutes les lignes servies ce jour-là : une case cochée par erreur se
	 * décoche, à toute date.
	 */
	public static function collectCancel(\Collection $cSubscriptionDistribution): void {

		$fw = new \FailWatch();

		if($cSubscriptionDistribution->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution->acceptCollectCancel())->empty()) {
			SubscriptionDistribution::fail('collectCancel.refused');
		}

		$fw->validate();

		SubscriptionDistribution::model()->beginTransaction();

			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

				$eSubscriptionDistribution['collectedAt'] = NULL;
				$eSubscriptionDistribution['collectedBy'] = new \user\User();

				self::update($eSubscriptionDistribution, ['collectedAt', 'collectedBy']);

			}

		SubscriptionDistribution::model()->commit();

	}

	/**
	 * Ce qui décide du moment où naissent les ventes de chaque date pour chaque producteur
	 * (`SaleLib::getDueAt()`) : `[distribution][rattachement] => ['saleDelay' => int,
	 * 'deadline' => ?string, 'deadlineProfile' => ?string]`.
	 *
	 * R8 (décision du 02/10) : le délai d'une date est le plus long des contrats qui y ont une ligne
	 * engagée, et rien d'autre. Ni le statut du contrat, qu'un producteur archive à tout moment
	 * (`Contract::acceptArchive()`) sans retirer les engagements que `selectEngaged()` lit encore, ni
	 * les contrats du producteur qui n'engagent personne sur cette date : un contrat à 10 jours qui ne
	 * couvre pas la date ne doit pas avancer la vente des contrats à 3 jours qui la couvrent.
	 *
	 * La date limite est la plus tardive de ces mêmes contrats (`Contract::getDeadline()`), avec le
	 * profil du contrat qui la porte, que le refus du geste nomme : la vente servant tous les contrats
	 * de la date à la fois (R-29), elle attend le dernier adhérent qui peut encore changer sa ligne.
	 *
	 * Les engagements se lisent par les deux passes, report compris : une souscription qui a reporté sa
	 * quantité sur cette date y est servie, donc son contrat compte.
	 */
	public static function getSaleTerms(\Collection $cProducer, \Collection $cDistribution): array {

		$ccSubscriptionDistribution = self::getEngagedByProducersAndDistributions($cProducer, $cDistribution, [
			'contract' => ['producer', 'profile', 'absenceDelay', 'saleDelay', 'orderDelay']
		]);

		self::fillSlotPoints($cDistribution);

		$terms = [];

		foreach($ccSubscriptionDistribution as $distributionId => $cSubscriptionDistribution) {

			$eDistribution = $cDistribution[$distributionId];

			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

				$eContract = $eSubscriptionDistribution['subscription']['contract'];
				$producerId = $eContract['producer']['id'];

				$term = $terms[$distributionId][$producerId] ?? ['saleDelay' => 0, 'deadline' => NULL, 'deadlineProfile' => NULL];

				$term['saleDelay'] = max($term['saleDelay'], $eContract['saleDelay']);

				$deadline = $eContract->getDeadline($eDistribution);

				if($deadline !== NULL and ($term['deadline'] === NULL or $deadline > $term['deadline'])) {
					$term['deadline'] = $deadline;
					$term['deadlineProfile'] = $eContract['profile'];
				}

				$terms[$distributionId][$producerId] = $term;

			}

		}

		return $terms;

	}

	/**
	 * Pose sur la date de boutique de chaque distribution tous ses points de retrait (`cPoint`), que
	 * lit la borne du début de la distribution (`Distribution::getSlotDeadline()`) : une requête pour
	 * toute la collection, et `cPoint` de la distribution n'est pas touché.
	 *
	 * Les dates partent en liste et non rangées par identifiant : deux distributions lues par deux
	 * chemins portent chacune leur objet pour la même date de boutique, et chacun reçoit ses points.
	 */
	public static function fillSlotPoints(\Collection $cDistribution): void {

		$cShopDate = new \Collection();

		foreach($cDistribution as $eDistribution) {
			$cShopDate[] = $eDistribution['shopDate'];
		}

		\shop\PointLib::applyToDates($cShopDate);

	}

	/**
	 * Les deux passes que ses deux lecteurs partagent, chacun posant la sienne par `$select`, rangées
	 * par date : une collection par identifiant de distribution, ses lignes indexées par identifiant.
	 *
	 * Une seule écriture pour les deux : la règle du report est la même quelle que soit la
	 * population lue, et deux copies dériveraient le jour où elle change.
	 *
	 * Chaque passe range ses lignes sous la colonne qui l'a choisie, `distribution` pour la première
	 * et `postponedTo` pour la seconde, et la réunion se fait ensuite date par date : c'est ce qui
	 * rend à chaque date exactement ce qu'une lecture faite pour elle seule lui rendrait.
	 *
	 * ⚠️ `$select` est rappelée à chaque passe et ne se garde pas en variable : `getCollection()`
	 * consomme la requête, le modèle est un singleton, donc la seconde passe doit repartir d'une
	 * requête neuve. Elle reçoit la colonne qui désigne la date de la passe, dont l'anti-join a
	 * besoin pour retrouver la date de boutique.
	 *
	 * ⚠️ Les colonnes de `m1` restent qualifiées ici, y compris pour la lecture sans anti-join :
	 * elles sont ambiguës dès que l'appelant en amène une, et une qualification de trop ne coûte
	 * rien quand une qualification manquante échoue à l'exécution.
	 */
	protected static function getTwoPasses(\Collection $cDistribution, \Closure $select): \Collection {

		$ccSubscriptionDistribution = new \Collection();

		if($cDistribution->empty()) {
			return $ccSubscriptionDistribution;
		}

		// Chaque `$select` joint le contrat en `m3`, dont les conditions de la passe lisent le producteur.
		$passes = [];

		foreach(['distribution', 'postponedTo'] as $property) {
			$passes[$property] = self::applyPass($select('m1.'.$property), $property, $cDistribution)->getCollection(NULL, NULL, 'id');
		}

		foreach($passes as $property => $cSubscriptionDistribution) {

			foreach($cSubscriptionDistribution as $id => $eSubscriptionDistribution) {

				$distributionId = $eSubscriptionDistribution[$property]['id'];

				if($ccSubscriptionDistribution->offsetExists($distributionId) === FALSE) {
					$ccSubscriptionDistribution[$distributionId] = new \Collection();
				}

				$ccSubscriptionDistribution[$distributionId][$id] = $eSubscriptionDistribution;

			}

		}

		return $ccSubscriptionDistribution;

	}

	/**
	 * Les conditions d'une des deux passes de `getTwoPasses()`, `distribution` ou `postponedTo`, sur une
	 * requête qui joint le contrat en `m3` : les lignes que cette passe sert sur ces dates. Le compte
	 * des paniers (`fillBasketsServedByDistributions()`) les pose sur sa propre requête, pour servir
	 * les mêmes lignes que la feuille.
	 *
	 * Une date n'est servie que par le producteur qui la livre : une livraison annulée ne sert rien,
	 * une livraison reportée sert ses paniers sur la date d'accueil, que la seconde passe lit à son
	 * tour sous la même condition.
	 *
	 * Un report ne sert son panier que si sa ligne est au contrat, comme le montant le compte
	 * (`SubscriptionDistribution::getDistributionServed()`) : la date d'origine annulée sans report
	 * garde la date d'accueil sur la ligne, sans plus la payer.
	 *
	 * Un report déduit n'est jamais servi, même quand sa date d'accueil et son porteur sont de nouveau
	 * actifs : rétablir une distribution annulée (`DistributionLib::restoreCollection()`) ne rend pas
	 * le panier qu'elle a déduit.
	 */
	private static function applyPass(SubscriptionDistributionModel $mSubscriptionDistribution, string $property, \Collection $cDistribution): SubscriptionDistributionModel {

		$mSubscriptionDistribution
			->where('m1.'.$property, 'IN', $cDistribution)
			->where(new DistributionHolderModel()
				->whereStatus(DistributionHolder::ACTIVE)
				->where('s1.distribution', new \Sql(SubscriptionDistribution::model()->field('m1.'.$property)))
				->where('s1.producer', new \Sql('m3.producer'))
				->existsSql());

		return match($property) {
			'distribution' => $mSubscriptionDistribution
				->where('m1.status', SubscriptionDistribution::KEPT),
			'postponedTo' => $mSubscriptionDistribution
				->where('m1.status', '!=', SubscriptionDistribution::DEDUCTED)
				->where(self::getInContractExistsSql())
		};

	}

	/**
	 * Les paniers que la feuille sert à chaque date, tous producteurs réunis, posés sur la date
	 * (`basketsServed`) : les lignes des deux passes de `getTwoPasses()`, chacune pesant les places de
	 * sa souscription (`SubscriptionLib::getPlacesSql()`), si bien qu'une souscription qui reçoit un
	 * report sur une date où elle a déjà son panier y compte les deux. Une requête groupée par passe.
	 *
	 * Une date annulée compte 0 sans être lue : ses lignes restent retenues et ses porteurs actifs hors
	 * report, alors que la feuille n'y sert personne (`DistributionHolderLib::getProducersByDistributions()`).
	 *
	 * Aucun filtre de producteur : la date borne l'AMAP, et le porteur actif qu'exige chaque passe est
	 * celui qui livre, retiré ou non, comme sur la feuille (`DistributionHolderLib::getDeliveringSql()`).
	 * Une date qu'aucune vente ne sert plus en est écartée, comme de la feuille.
	 */
	public static function fillBasketsServedByDistributions(\Collection $cDistribution): void {

		$counts = array_fill_keys($cDistribution->getIds(), 0);

		$cDistributionActive = $cDistribution->find(fn(Distribution $eDistribution) => ($eDistribution['status'] === Distribution::ACTIVE), clone: FALSE);

		if($cDistributionActive->notEmpty()) {

			foreach(['distribution', 'postponedTo'] as $property) {

				$cSubscriptionDistribution = self::applyPass(
					self::applyEngaged(SubscriptionDistribution::model())->select([
						$property,
						'basketsServed' => new \Sql('SUM('.SubscriptionLib::getPlacesSql('m2').')', 'int')
					]),
					$property,
					$cDistributionActive
				)
					->where('NOT '.SubscriptionDistribution::getUnservedSql(0))
					->group(new \Sql('m1.'.$property))
					->getCollection();

				foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
					$counts[$eSubscriptionDistribution[$property]['id']] += $eSubscriptionDistribution['basketsServed'];
				}

			}

		}

		foreach($cDistribution as $eDistribution) {
			$eDistribution['basketsServed'] = $counts[$eDistribution['id']];
		}

	}

	/**
	 * Les commandes que la feuille a servies à ces dates actives, par les deux passes de
	 * `fillBasketsServedByDistributions()`, que le bilan de l'année lit (`ReviewLib::get()`) :
	 * - `orders`, par date puis par producteur, le nombre de lignes servies : une ligne est une commande,
	 *   quelles que soient les places de sa souscription ;
	 * - `subscriptions`, chaque souscription servie au moins une fois, avec son contrat, son adhérent, son
	 *   second adhérent et le producteur du contrat.
	 *
	 * Deux requêtes groupées par passe. Une souscription servie par les deux passes ne se lit qu'une fois.
	 *
	 * @return array{orders: array<int, array<int, int>>, subscriptions: array<int, array{contract: int, customer: int, customerSecond: ?int, producer: int}>}
	 */
	public static function getServedByDistributions(\Collection $cDistribution): array {

		$orders = [];
		$subscriptions = [];

		if($cDistribution->empty()) {
			return ['orders' => $orders, 'subscriptions' => $subscriptions];
		}

		foreach(['distribution', 'postponedTo'] as $property) {

			$cSubscriptionDistribution = self::applyPass(
				self::applyEngaged(SubscriptionDistribution::model())->select([
					$property,
					'producer' => new \Sql('m3.producer', 'int'),
					'orders' => new \Sql('COUNT(*)', 'int')
				]),
				$property,
				$cDistribution
			)
				->where('NOT '.SubscriptionDistribution::getUnservedSql(0))
				->group([new \Sql('m1.'.$property), new \Sql('m3.producer')])
				->getCollection();

			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
				$distributionId = $eSubscriptionDistribution[$property]['id'];
				$orders[$distributionId][$eSubscriptionDistribution['producer']] = ($orders[$distributionId][$eSubscriptionDistribution['producer']] ?? 0) + $eSubscriptionDistribution['orders'];
			}

			// Groupées sur l'identifiant de la souscription, dont les autres colonnes dépendent.
			$cSubscriptionDistribution = self::applyPass(
				self::applyEngaged(SubscriptionDistribution::model())->select([
					'subscriptionId' => new \Sql('m2.id', 'int'),
					'contract' => new \Sql('m2.contract', 'int'),
					'customer' => new \Sql('m2.customer', 'int'),
					'customerSecond' => new \Sql('m2.customerSecond', '?int'),
					'producer' => new \Sql('m3.producer', 'int')
				]),
				$property,
				$cDistribution
			)
				->where('NOT '.SubscriptionDistribution::getUnservedSql(0))
				->group(new \Sql('m2.id'))
				->getCollection();

			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
				$subscriptions[$eSubscriptionDistribution['subscriptionId']] = $eSubscriptionDistribution->extracts(['contract', 'customer', 'customerSecond', 'producer']);
			}

		}

		return ['orders' => $orders, 'subscriptions' => $subscriptions];

	}

	/**
	 * Les lignes de souscription dont la date est encore dans le contrat, pour les comptes que le
	 * montant lit (`SubscriptionLib::fillAmounts()`).
	 *
	 * « Dans le contrat » est la définition de `ContractLib::getDistributionsByContract()`, réécrite
	 * en jointures parce que la période et le producteur changent d'une souscription à l'autre dans
	 * une même lecture : sa date de livraison tombe dans la période du contrat, et le producteur du
	 * contrat la livre sur une distribution active, ou ses paniers sont reportés ailleurs
	 * (`DistributionHolder::getInContractSql()`). `fillPeriod()`, qui a déjà le calendrier du
	 * contrat, en teste l'appartenance, et le test des trois écrans tient les deux d'accord. Les dates
	 * que le contrat écarte n'ont pas à s'y retirer : aucune ligne n'en porte (`ContractExclusionLib`).
	 *
	 * Une date qu'aucune vente ne sert plus (`SubscriptionDistribution::getUnservedSql()`) n'y est pas :
	 * le montant la perd comme une date annulée. Une ligne gardée n'est donc jamais non servie, et les
	 * lectures qui passent ses lignes aux portes de `SubscriptionDistribution` posent `unserved` à
	 * faux sans le recalculer.
	 *
	 * Un filtre et non une colonne : les comptes de toutes les lignes, que les compteurs de dates
	 * lisent, restent une lecture à part, sans aucune de ces jointures. La jointure sur
	 * `DistributionHolder` ne répète aucune ligne, `(distribution, producer)` étant unique. Les
	 * colonnes groupées se qualifient en `m1.` : `status` existe aussi sur la distribution et la
	 * souscription.
	 */
	protected static function selectInContract(array $properties): SubscriptionDistributionModel {
		return self::applyInContract(SubscriptionDistribution::model()->select($properties), 0);
	}

	/**
	 * Les jointures de `selectInContract()`, écrites une fois pour la requête et pour ses citations,
	 * au préfixe d'alias que la requête prend au rendu à la profondeur `$depth` (`getInContractAlias()`),
	 * puisque les jointures l'écrivent en clair. Les modèles joints sont neufs : `join()` clone le
	 * modèle qu'il reçoit, conditions en cours comprises, puis vide sa sélection, et une citation se
	 * rend pendant que la requête qui la cite se construit, peut-être sur l'un de ces modules.
	 */
	private static function applyInContract(SubscriptionDistributionModel $mSubscriptionDistribution, int $depth): SubscriptionDistributionModel {

		$alias = self::getInContractAlias($depth);

		return $mSubscriptionDistribution
			->join(new DistributionModel(), $alias.'1.distribution = '.$alias.'2.id')
			->join(new SubscriptionModel(), $alias.'1.subscription = '.$alias.'3.id')
			->join(new ContractModel(), $alias.'3.contract = '.$alias.'4.id')
			->join(new \shop\DateModel(), $alias.'2.shopDate = '.$alias.'5.id AND '.$alias.'5.deliveryDate BETWEEN '.$alias.'4.startAt AND '.$alias.'4.endAt')
			->join(new DistributionHolderModel(), $alias.'6.distribution = '.$alias.'1.distribution AND '.$alias.'6.producer = '.$alias.'4.producer')
			->where(DistributionHolder::getInContractSql($alias.'2', $alias.'6'))
			->where('NOT '.SubscriptionDistribution::getUnservedSql($depth));

	}

	/**
	 * Le préfixe d'alias de `selectInContract()` à chaque profondeur : `m` pour la requête, `s` pour
	 * sa citation, `w` pour une citation dans une requête elle-même citée, qui ne prend aucun des
	 * préfixes de celle-ci (`DistributionHolderLib::getServedSql()` prend `s` à `u`). Il se décide ici
	 * et non chez l'appelant : un préfixe reçu en chaîne composerait le SQL de ce qu'on lui passe.
	 */
	private static function getInContractAlias(int $depth): string {

		return match($depth) {
			0 => 'm',
			1 => 's',
			2 => 'w'
		};

	}

	/**
	 * La condition qui garde, dans une requête sur les lignes, celles qui sont au contrat
	 * (`selectInContract()`) : un report ne sert son panier que si sa ligne est payée
	 * (`SubscriptionDistribution::getDistributionServed()`). Une citation corrélée sur la seule ligne
	 * de la requête qui la cite, qui part de `new SubscriptionDistributionModel()` puisque cette
	 * requête lit le même module. `$nested` quand cette requête est elle-même citée
	 * (`DistributionHolderLib::getServedSql()`).
	 */
	public static function getInContractExistsSql(bool $nested = FALSE): \Sql {

		$depth = $nested ? 2 : 1;
		$alias = self::getInContractAlias($depth);

		return self::applyInContract(new SubscriptionDistributionModel(), $depth)
			->where($alias.'1.id', new \Sql(self::getInContractAlias($depth - 1).'1.id'))
			->existsSql($alias);

	}

	/**
	 * Les lignes de souscription dont la date est annulée pour elles : la distribution que le collectif
	 * a annulée sans en reporter les paniers, ou la livraison que le producteur du contrat a annulée
	 * (G9-21), ou la date qu'aucune vente ne sert plus à l'adhérent
	 * (`SubscriptionDistribution::getUnservedSql()`). C'est le pendant de `selectInContract()`, et les
	 * comptes le lisent pour nommer une date sortie du contrat par sa cause.
	 *
	 * La désignation se joint à gauche : une distribution annulée par le collectif compte même si le
	 * producteur n'y est plus désigné.
	 */
	protected static function selectCanceled(array $properties): SubscriptionDistributionModel {

		return SubscriptionDistribution::model()
			->select($properties)
			->join(Distribution::model(), 'm1.distribution = m2.id')
			->join(Subscription::model(), 'm1.subscription = m3.id')
			->join(Contract::model(), 'm3.contract = m4.id')
			->join(DistributionHolder::model(), 'm5.distribution = m1.distribution AND m5.producer = m4.producer', 'LEFT')
			->where('('.DistributionHolder::getWithdrawnSql('m2', 'm5').' OR '.SubscriptionDistribution::getUnservedSql(0).')');

	}

	/**
	 * La cause d'une ligne de `selectCanceled()`, à lire dans la même requête : vrai pour une date que
	 * le collectif ou le producteur a annulée, faux pour une date qu'aucune vente ne sert plus. Une date
	 * annulée après la naissance de ses ventes est aussi non servie, et c'est l'annulation qui la nomme,
	 * comme sur le badge de sa ligne (`SubscriptionDistribution::isCanceled()`). Le compte des dates
	 * reste le même, seul le mot qui les dit change.
	 */
	private static function getCancellationSql(): \Sql {
		return new \Sql(DistributionHolder::getWithdrawnSql('m2', 'm5'), 'bool');
	}

	/**
	 * Les paniers déduits (`DEDUCTED`) d'une distribution que le bureau a annulée : reportés, puis
	 * déduits quand leur date d'accueil est tombée à son tour. Leur date est annulée : la grille de
	 * la saison, la carte et la fiche les comptent avec les dates annulées (`distributionsCanceled`)
	 * et non avec les paniers déduits, que la souscription ait été signée avant ou après (arbitrage
	 * du 14/10). Le panier d'une livraison que le producteur a reportée, ou celui d'une
	 * absence, reste un panier déduit : sa distribution n'a pas été annulée.
	 *
	 * `selectCanceled()` ne les désigne pas : la livraison d'une date annulée avec report est
	 * reportée, et non annulée (`DistributionHolder::getWithdrawnSql()`).
	 */
	protected static function selectDeductedCanceled(array $properties): SubscriptionDistributionModel {

		return SubscriptionDistribution::model()
			->select($properties)
			->join(Distribution::model(), 'm1.distribution = m2.id')
			->where('m1.status', SubscriptionDistribution::DEDUCTED)
			->where('m2.status', Distribution::CANCELED);

	}

	/**
	 * Les jeudis partagés de chaque souscription qui a un second adhérent (`pickupDates`) : les jeudis
	 * du contrat depuis le premier jeudi du partage (`secondFrom`). L'alternance s'y compte
	 * (`Subscription::getPickupCustomers()`), et le second adhérent y cherche un jeudi à venir qui
	 * soit le sien (`Subscription::hasPickupAhead()`).
	 *
	 * Les jeudis du contrat et non les lignes de la souscription (H6) : une date que le collectif ou
	 * le producteur annule, ou dont les paniers sont reportés, reste un jeudi du contrat, et ne fait
	 * donc pas changer les deux personnes de semaine. Une date proposée que le producteur n'a pas
	 * acceptée, ou qu'il a refusée, n'en est pas un.
	 *
	 * Le premier jeudi du partage est celui que `SubscriptionLib::prepareSecond()` a posé, le premier
	 * encore livré après la désignation : un jeudi déjà annulé à ce moment-là précède le partage et ne
	 * compte pas.
	 *
	 * Une date que le contrat écarte n'est pas un de ses jeudis : le producteur la tient pour un autre
	 * contrat, et la compter donnerait le panier à l'autre adhérent. Les désignations se lisent par
	 * producteur, sur l'enveloppe des périodes, et les dates écartées se retirent contrat par contrat.
	 *
	 * Trois requêtes pour toute la collection, les autres souscriptions recevant une liste vide.
	 */
	public static function fillPickupDates(\Collection $cSubscription): void {

		$cSubscriptionSecond = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription['customerSecond']->notEmpty());

		$dates = [];

		if($cSubscriptionSecond->notEmpty()) {

			$cSubscriptionShared = Subscription::model()
				->select([
					'id', 'secondFrom',
					'contract' => ['producer', 'startAt', 'endAt']
				])
				->whereId('IN', $cSubscriptionSecond)
				->getCollection(NULL, NULL, 'id');

			$cContract = $cSubscriptionShared->getColumnCollection('contract');

			$cDistributionHolder = DistributionHolder::model()
				->select([
					'id', 'producer', 'distribution',
					'deliveryDate' => new \Sql('m3.deliveryDate')
				])
				->join(Distribution::model(), 'm1.distribution = m2.id')
				->join(\shop\Date::model(), 'm2.shopDate = m3.id')
				->where('m1.producer', 'IN', $cContract->getColumnCollection('producer'))
				->where('m1.status', 'IN', DistributionHolder::getStatusesDesignated())
				->where('m3.deliveryDate', 'BETWEEN', new \Sql(DistributionHolder::model()->format(min($cContract->getColumn('startAt'))).' AND '.DistributionHolder::model()->format(max($cContract->getColumn('endAt')))))
				->sort(new \Sql('m3.deliveryDate'))
				->getCollection();

			$distributionsExcluded = ContractExclusionLib::getByContracts($cContract);

			$datesByProducer = [];

			foreach($cDistributionHolder as $eDistributionHolder) {
				$datesByProducer[$eDistributionHolder['producer']['id']][$eDistributionHolder['distribution']['id']] = $eDistributionHolder['deliveryDate'];
			}

			foreach($cSubscriptionShared as $eSubscriptionShared) {

				$eContract = $eSubscriptionShared['contract'];
				$from = max($eContract['startAt'], $eSubscriptionShared['secondFrom']);

				$dates[$eSubscriptionShared['id']] = array_values(array_filter(
					$datesByProducer[$eContract['producer']['id']] ?? [],
					fn(string $date, int $distribution) => (
						$date >= $from and
						$date <= $eContract['endAt'] and
						in_array($distribution, $distributionsExcluded[$eContract['id']], TRUE) === FALSE
					),
					ARRAY_FILTER_USE_BOTH
				));

			}

		}

		foreach($cSubscription as $eSubscription) {
			$eSubscription['pickupDates'] = $dates[$eSubscription['id']] ?? [];
		}

	}

	/**
	 * Le premier jeudi du contrat que la souscription a encore devant elle à partir de `$date`, absence
	 * comprise, `NULL` s'il n'en reste aucun : le jour où commence le partage avec un second adhérent
	 * arrivé en cours de saison. L'alternance se compte sur les jeudis du contrat et non sur les paniers
	 * retirés, d'où le statut qui ne filtre rien.
	 */
	public static function getFirstDateFrom(Subscription $eSubscription, string $date): ?string {

		$eSubscriptionDistribution = self::selectInContract([
				'first' => new \Sql('MIN(m5.deliveryDate)')
			])
			->where('m1.subscription', $eSubscription)
			->where('m5.deliveryDate', '>=', $date)
			->get();

		return $eSubscriptionDistribution['first'];

	}

	/**
	 * Les paniers que l'annulation de cette distribution retire aux souscriptions engagées, signées ou
	 * résiliées qui courent encore (`Subscription::isEngaged()`), sur les lignes encore dans le contrat
	 * (`selectInContract()`) : ce qu'elle déduit (`prepareDeductedByDistributions()`). Ce sont les
	 * lignes de la date que le contrat facture (`selectBilled()`), un panier qu'une livraison reportée a
	 * envoyé ailleurs y étant servi, et les paniers reportés sur la date (`selectHosted()`), qu'une
	 * annulation traite comme les siens. Une ligne déjà déduite ne l'est pas une seconde fois. `ordered`
	 * porte la somme des cases d'une commande par date sur la ligne, et vaut zéro pour une saison de
	 * paniers (`fillOrdered()`).
	 *
	 * Deux requêtes et non une condition alternative : le panier reporté se lit par la date qui
	 * l'accueille, et sa ligne n'a pas de livraison sur celle-ci à joindre.
	 *
	 * `$cDistributionCanceled` porte toutes les dates de l'annulation, la distribution comprise
	 * (`selectHosted()`).
	 *
	 * Chaque ligne dit si elle est un panier reporté sur la date (`hosted`), et s'il y est avancé
	 * (`advanced`) : le panneau nomme la date d'où il vient, pour que deux paniers de la même souscription
	 * ne se confondent pas. Le panier accueilli vient avec sa date d'origine, son jour et son année.
	 */
	public static function getEngagedInContractByDistribution(Distribution $eDistribution, Producer $eProducer = new Producer(), \Collection $cDistributionCanceled = new \Collection()): \Collection {

		$properties = [
			'id', 'status',
			'subscription' => Subscription::getSelection()
		];

		$cSubscriptionDistribution = self::selectBilled([...$properties, 'distribution'], new \Collection([$eDistribution['id'] => $eDistribution]))
			->where('m4.producer', $eProducer, if: $eProducer->notEmpty())
			->getCollection(NULL, NULL, 'id');

		foreach($cSubscriptionDistribution as $eSubscriptionDistributionOwn) {
			$eSubscriptionDistributionOwn['hosted'] = FALSE;
			$eSubscriptionDistributionOwn['advanced'] = FALSE;
		}

		$cSubscriptionDistributionHosted = self::selectHosted([
				...$properties,
				'distribution' => ['shopDate' => ['deliveryDate']],
				'postponedTo' => ['shopDate' => ['deliveryDate']]
			], new \Collection([$eDistribution['id'] => $eDistribution]), $eProducer, $cDistributionCanceled)
			->where('m3.status', '!=', Subscription::DRAFT)
			->getCollection(NULL, NULL, 'id');

		foreach($cSubscriptionDistributionHosted as $eSubscriptionDistributionHosted) {
			$eSubscriptionDistributionHosted['hosted'] = TRUE;
			$eSubscriptionDistributionHosted['advanced'] = $eSubscriptionDistributionHosted->isAdvanced();
		}

		DistributionLib::fillWithYear($cSubscriptionDistributionHosted->getColumnCollection('distribution'));

		$cSubscriptionDistribution->appendCollection($cSubscriptionDistributionHosted);

		self::fillOrdered($cSubscriptionDistribution);

		return $cSubscriptionDistribution;

	}

	/**
	 * Les paniers que l'annulation de ces souscriptions leur retire, chacune à partir de sa date
	 * (`$fromDates`, par identifiant de souscription), sur les lignes encore dans le contrat
	 * (`selectInContract()`). Ni le statut de la ligne ni le régime d'absence ne filtrent la lecture :
	 * c'est `getDeducted()` qui dit ce que chaque ligne retire, rien pour un panier déjà déduit ni pour
	 * l'absence qu'un contrat en déduction ne facture plus (`prepareDeductedBySubscriptions()`). Les
	 * lignes sont rangées par date, l'ordre dans lequel le calcul les retire.
	 *
	 * Une requête depuis la date la plus tôt, puis une répartition qui écarte, pour chacune, les lignes
	 * d'avant sa date.
	 *
	 * @return array<int, \Collection> par identifiant de souscription
	 */
	public static function getInContractBySubscriptionsFrom(\Collection $cSubscription, array $fromDates): array {

		$ccSubscriptionDistribution = [];

		foreach($cSubscription as $eSubscription) {
			$ccSubscriptionDistribution[$eSubscription['id']] = new \Collection();
		}

		if($cSubscription->empty()) {
			return $ccSubscriptionDistribution;
		}

		$cSubscriptionDistribution = self::selectInContract([
				'id', 'status',
				'subscription' => ['paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing']],
				'distribution' => ['shopDate' => ['deliveryDate']]
			])
			->where('m1.subscription', 'IN', $cSubscription)
			->where('m5.deliveryDate', '>=', min($fromDates))
			->sort(new \Sql('m5.deliveryDate ASC, m1.id ASC'))
			->getCollection(NULL, NULL, 'id');

		self::fillOrdered($cSubscriptionDistribution);

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			$subscriptionId = $eSubscriptionDistribution['subscription']['id'];

			if($eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'] >= $fromDates[$subscriptionId]) {
				$ccSubscriptionDistribution[$subscriptionId][$eSubscriptionDistribution['id']] = $eSubscriptionDistribution;
			}

		}

		return $ccSubscriptionDistribution;

	}

	/**
	 * Les paniers que l'annulation de ces distributions déduirait des souscriptions engagées, chacun
	 * avec `amountDeducted`, ce que la date retire du montant de sa souscription, sans rien écrire.
	 * Le panneau d'« Annuler » le montre avant que l'annulation ne déduise. Chacun porte aussi la date
	 * de l'annulation qui le retire (`eDistributionCanceled`), qui n'est pas la sienne pour un panier
	 * reporté sur elle (`hosted`).
	 *
	 * Les dates se traitent dans leur ordre, et chaque souscription garde d'une date à l'autre ce que
	 * les précédentes ont retiré : deux dates annulées ensemble ne déduisent pas deux fois la même part.
	 *
	 * Avec un producteur, seules ses souscriptions se lisent : c'est sa livraison qu'il annule, et non
	 * la distribution du collectif (G9-21, H3).
	 *
	 * Les paniers reportés sur ces dates que l'annulation fait suivre à la distribution suivante de
	 * leur contrat (`$cSubscriptionDistributionFollowing`, lus par `getHostedFollowing()`) ne perdent
	 * rien et ne se comptent pas (G11-05). Le panneau qui les montre les passe, pour ne les lire qu'une
	 * fois.
	 */
	public static function prepareDeductedByDistributions(\Collection $cDistribution, Producer $eProducer = new Producer(), \Collection $cSubscriptionDistributionFollowing = new \Collection()): \Collection {

		$cDistribution->expects(['shopDate' => ['deliveryDate']]);

		// Une copie : `sort()` range en place, et l'appelant garde l'ordre de sa collection.
		$cDistributionSorted = clone $cDistribution;
		$cDistributionSorted->sort(fn(Distribution $e1, Distribution $e2) => [$e1['shopDate']['deliveryDate'], $e1['id']] <=> [$e2['shopDate']['deliveryDate'], $e2['id']]);

		$cSubscriptionDistributionDeducted = new \Collection();

		// Ce que chaque souscription doit, lu à la première date qui la touche puis tenu à jour d'une
		// date à l'autre.
		$cSubscriptionRead = new \Collection();

		$following = $cSubscriptionDistributionFollowing->getIds();

		foreach($cDistributionSorted as $eDistribution) {

			$cSubscriptionDistribution = self::getEngagedInContractByDistribution($eDistribution, $eProducer, $cDistribution)
				->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => in_array($eSubscriptionDistribution['id'], $following, TRUE) === FALSE);

			$cSubscriptionNew = new \Collection();

			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

				$eSubscription = $eSubscriptionDistribution['subscription'];

				if($cSubscriptionRead->offsetExists($eSubscription['id']) === FALSE) {
					$cSubscriptionNew[$eSubscription['id']] = $eSubscription;
				}

			}

			if($cSubscriptionNew->notEmpty()) {

				self::fillAmountsBySubscriptions($cSubscriptionNew);

				foreach($cSubscriptionNew as $id => $eSubscription) {
					$cSubscriptionRead[$id] = $eSubscription;
				}

			}

			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

				$eSubscriptionDistribution['amountDeducted'] = self::getDeducted($cSubscriptionRead[$eSubscriptionDistribution['subscription']['id']], $eSubscriptionDistribution);
				$eSubscriptionDistribution['eDistributionCanceled'] = $eDistribution;

				$cSubscriptionDistributionDeducted[$eSubscriptionDistribution['id']] = $eSubscriptionDistribution;

			}

		}

		// L'ordre du panneau : par date, puis par adhérent, comme le panneau des ventes.
		$collator = \L::getCollator(TRUE);

		$cSubscriptionDistributionDeducted->sort(fn(SubscriptionDistribution $e1, SubscriptionDistribution $e2) => (
			[$e1['eDistributionCanceled']['shopDate']['deliveryDate'], $e1['eDistributionCanceled']['id']] <=> [$e2['eDistributionCanceled']['shopDate']['deliveryDate'], $e2['eDistributionCanceled']['id']] ?:
			$collator->compare($e1['subscription']['customer']->getName(), $e2['subscription']['customer']->getName()) ?:
			($e1['id'] <=> $e2['id'])
		));

		return $cSubscriptionDistributionDeducted;

	}

	/**
	 * Le total de ce que ces paniers déduisent (`prepareDeductedByDistributions()`), au centime, sans
	 * relire la base : la ligne « Total » du panneau qui annule.
	 */
	public static function getAmountDeductedByCollection(\Collection $cSubscriptionDistribution): float {

		return SubscriptionLib::getAmountSum(...array_values($cSubscriptionDistribution->getColumn('amountDeducted')));

	}

	/**
	 * Ce que l'annulation de ces souscriptions leur déduirait, chacune à partir de sa distribution
	 * (`$cDistributionFrom`, par identifiant de souscription), par le calcul de
	 * `prepareDeductedByDistributions()` pris par la souscription : chacune des dates qui sortent
	 * retire ce que `getDeducted()` en compte, dans leur ordre, comme deux dates annulées ensemble.
	 * Rien n'est écrit, et la carte du producteur dit les mêmes chiffres que son accord écrira.
	 *
	 * En un nombre de requêtes qui ne dépend pas du nombre de souscriptions : le retrait d'un
	 * producteur prépare l'annulation de chacune (`SubscriptionRequestLib::getNewCancelBySubscriptions()`).
	 *
	 * @return array<int, array{deducted: float, due: float}> par identifiant de souscription, `due`
	 * étant ce que la souscription doit encore une fois les dates sorties
	 */
	public static function prepareDeductedBySubscriptions(\Collection $cSubscription, \Collection $cDistributionFrom): array {

		if($cSubscription->empty()) {
			return [];
		}

		// Des copies : `getDeducted()` tient les comptes de chaque souscription à jour d'une date à
		// l'autre, et les souscriptions de l'appelant gardent les leurs.
		$cSubscriptionRead = new \Collection();
		$fromDates = [];

		foreach($cSubscription as $eSubscription) {

			$cDistributionFrom[$eSubscription['id']]->expects(['shopDate' => ['deliveryDate']]);

			$cSubscriptionRead[$eSubscription['id']] = clone $eSubscription;
			$fromDates[$eSubscription['id']] = $cDistributionFrom[$eSubscription['id']]['shopDate']['deliveryDate'];

		}

		self::fillAmountsBySubscriptions($cSubscriptionRead);

		$ccSubscriptionDistributionOut = self::getInContractBySubscriptionsFrom($cSubscriptionRead, $fromDates);

		$amounts = [];

		foreach($cSubscriptionRead as $subscriptionId => $eSubscriptionRead) {

			$deducted = 0.0;

			foreach($ccSubscriptionDistributionOut[$subscriptionId] as $eSubscriptionDistribution) {
				$deducted = SubscriptionLib::getAmountSum($deducted, self::getDeducted($eSubscriptionRead, $eSubscriptionDistribution));
			}

			$amounts[$subscriptionId] = [
				'deducted' => $deducted,
				'due' => round(SubscriptionLib::getAmountSum($eSubscriptionRead['amount'], -$deducted), 2)
			];

		}

		return $amounts;

	}

	/**
	 * Ce que la date annulée retire du montant de la souscription, compté comme
	 * `SubscriptionLib::fillAmounts()` le compte : une commande par date perd ses cases de ce
	 * jour-là, une saison de paniers perd une distribution facturée selon le régime d'absence du
	 * contrat. Un panier absent qu'un contrat en déduction ne facture déjà plus ne retire rien.
	 * Rien n'est écrit : le montant sert à la carte du producteur et au panneau de l'arrêt.
	 *
	 * Les comptes de la souscription suivent la date retirée, pour qu'une seconde date annulée avec
	 * elle se compte depuis ce qu'il en reste.
	 */
	private static function getDeducted(Subscription $eSubscription, SubscriptionDistribution $eSubscriptionDistribution): float {

		// Un panier déjà déduit ne se facture plus, sur aucun des deux profils : il ne retire rien, et
		// les comptes ne bougent pas.
		if($eSubscriptionDistribution['status'] === SubscriptionDistribution::DEDUCTED) {
			return 0.0;
		}

		// L'écart entre deux montants arrondis, avant et après la date, comme `getAmountDeducted()` et
		// `fillWithdrawn()` : ce qu'une date pèse au millième, arrondi, ne retombe pas sur ce que la
		// souscription perd, et deux dates retirées l'une après l'autre totalisent ainsi l'écart des deux
		// montants extrêmes. Les comptes suivent exactement, sans arrondi à chaque pas.
		if($eSubscription['contract']['profile'] === Contract::ORDER_BY_DATE) {

			$amountBefore = SubscriptionPaymentLib::getAmountPlanned($eSubscription['orderedInContract']);

			$eSubscription['orderedInContract'] = SubscriptionLib::getAmountSum($eSubscription['orderedInContract'], -$eSubscriptionDistribution['ordered']);

			$amountAfter = SubscriptionPaymentLib::getAmountPlanned($eSubscription['orderedInContract']);

		} else {

			$billedBefore = SubscriptionLib::getBilledDistributions($eSubscription['contract'], $eSubscription['keptInContract'], $eSubscription['absentInContract']);

			match($eSubscriptionDistribution['status']) {
				SubscriptionDistribution::KEPT => $eSubscription['keptInContract']--,
				SubscriptionDistribution::ABSENT => $eSubscription['absentInContract']--
			};

			$billedAfter = SubscriptionLib::getBilledDistributions($eSubscription['contract'], $eSubscription['keptInContract'], $eSubscription['absentInContract']);

			$amountBefore = SubscriptionPaymentLib::getAmountPlanned(SubscriptionLib::getAmountByDistributions($eSubscription['amountDistribution'], $billedBefore));
			$amountAfter = SubscriptionPaymentLib::getAmountPlanned(SubscriptionLib::getAmountByDistributions($eSubscription['amountDistribution'], $billedAfter));

		}

		return SubscriptionLib::getAmountSum($amountBefore, -$amountAfter);

	}

	/**
	 * `ordered`, le montant des cases d'une commande par date sur chaque ligne, selon le mode de
	 * règlement de sa souscription (`SubscriptionDistributionProductLib::getAmountByPaymentMode()`), zéro pour
	 * un contrat `SEASON_BASKET`. Une requête à part, pour la raison écrite sur
	 * `fillAmountsBySubscriptions()` : jointes à la lecture des lignes, les cases en multiplieraient
	 * les rangs.
	 */
	private static function fillOrdered(\Collection $cSubscriptionDistribution): void {

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$eSubscriptionDistribution['ordered'] = 0.0;
		}

		$ccSubscriptionDistributionProduct = SubscriptionDistributionProductLib::getBySubscriptionDistributions($cSubscriptionDistribution);

		foreach($ccSubscriptionDistributionProduct as $subscriptionDistributionId => $cSubscriptionDistributionProduct) {

			$eSubscriptionDistribution = $cSubscriptionDistribution[$subscriptionDistributionId];
			$eSubscriptionDistribution['ordered'] = SubscriptionDistributionProductLib::getAmountByPaymentMode(SubscriptionLib::getPaymentMode($eSubscriptionDistribution['subscription'])[0], new \Collection([$cSubscriptionDistributionProduct]));

		}

	}

	/**
	 * Les lignes de ces dates que leur contrat facture, sur les souscriptions engagées, quand le
	 * producteur y livre : celles qu'une annulation de la date retire, que
	 * `getEngagedInContractByDistribution()` chiffre et que `fillEngagedByDistributions()` compte. Les
	 * paniers reportés sur ces dates se lisent à part (`selectHosted()`) et sans le régime d'absence du
	 * contrat, un panier reporté étant servi par sa date d'accueil quel que soit le régime (seconde
	 * passe de `getTwoPasses()`). Le producteur est à l'appelant.
	 */
	protected static function selectBilled(array $properties, \Collection $cDistribution): SubscriptionDistributionModel {

		return self::selectInContract($properties)
			->where('m1.distribution', 'IN', $cDistribution)
			->where('m1.status', 'IN', [SubscriptionDistribution::KEPT, SubscriptionDistribution::ABSENT])
			// L'absence qu'un contrat en déduction ne facture pas n'a plus de panier à retirer : le miroir
			// de `SubscriptionLib::getBilledDistributions()`.
			->where('NOT (m1.status = '.SubscriptionDistribution::model()->format(SubscriptionDistribution::ABSENT).' AND m4.absence = '.Contract::model()->format(Contract::DEDUCT).')')
			->where('m3.status', '!=', Subscription::DRAFT)
			->where('m6.status', DistributionHolder::ACTIVE);

	}

	/**
	 * Les paniers reportés sur ces dates, chez ce producteur ou chez tous, encore dans le contrat par
	 * leur date d'origine : ceux d'une absence et ceux d'une livraison reportée, par le producteur ou
	 * par le bureau. Une annulation les traite comme les siens, qu'elle les déduise
	 * (`getEngagedInContractByDistribution()`), les fasse suivre à la date suivante de leur contrat
	 * (`getHostedNext()`) ou les reporte encore (`getServedByHolder()`) : c'est la seule définition des
	 * trois.
	 *
	 * Un panier déjà déduit n'est plus reporté nulle part, il garde sa date d'accueil pour la trace. Le
	 * statut de la souscription est à l'appelant.
	 *
	 * `$cDistributionCanceled` porte les dates qu'une même annulation retire. Un panier reporté de
	 * l'une sur l'autre alors que sa livraison d'origine reste tenue, celui d'une absence, est retiré
	 * par sa date d'origine comme une ligne de celle-ci, et ne se retire pas une seconde fois par sa
	 * date d'accueil. Celui d'une livraison reportée n'est plus servi par sa date d'origine : sa date
	 * d'accueil le retire.
	 */
	protected static function selectHosted(array $properties, \Collection $cDistribution, Producer $eProducer = new Producer(), \Collection $cDistributionCanceled = new \Collection()): SubscriptionDistributionModel {

		return self::selectInContract($properties)
			->where('m1.postponedTo', 'IN', $cDistribution)
			->where('m1.status', 'IN', [SubscriptionDistribution::KEPT, SubscriptionDistribution::ABSENT])
			->or(
				fn() => $this->where('m1.distribution', 'NOT IN', $cDistributionCanceled),
				fn() => $this->where('m6.status', '!=', DistributionHolder::ACTIVE),
				if: $cDistributionCanceled->notEmpty()
			)
			->where('m4.producer', $eProducer, if: $eProducer->notEmpty());

	}

	/**
	 * Les paniers reportés sur ces distributions, quand le bureau les annule sans en reporter les
	 * paniers, ou que ce producteur y annule sa livraison (G11-05) : un panier reporté reste dû, et
	 * chacun porte en `eDistributionNext` la distribution suivante de son contrat, où il part. C'est la
	 * première date à venir après sa date d'accueil où sa souscription retire son propre panier et que
	 * son producteur livre, hors des dates que la même annulation retire. Vide quand il n'y en a plus,
	 * et pour une commande par date, dont les produits sont ceux du jour : le panier est alors déduit,
	 * comme celui de la date.
	 *
	 * Les paniers sont ceux de `selectHosted()`, brouillons compris : un brouillon signé ensuite
	 * facturerait sinon un panier que personne ne sert. Le panneau et l'annulation lisent ici la même
	 * suite, pour que le premier dise ce que la seconde écrit.
	 */
	public static function getHostedNext(\Collection $cDistribution, Producer $eProducer = new Producer()): \Collection {

		$cSubscriptionDistribution = self::selectHosted([
				'id', 'status', 'number',
				'distribution' => ['shopDate' => ['deliveryDate']],
				'postponedTo' => ['shopDate' => ['deliveryDate']],
				'subscription' => Subscription::getSelection()
			], $cDistribution, $eProducer, $cDistribution)
			->sort(new \Sql('m1.id ASC'))
			->getCollection(NULL, NULL, 'id');

		if($cSubscriptionDistribution->empty()) {
			return $cSubscriptionDistribution;
		}

		$cSubscription = $cSubscriptionDistribution->getColumnCollection('subscription');

		$cSubscriptionDistributionKept = self::selectInContract([
				'subscription',
				'distribution' => Distribution::getSelection()
			])
			->where('m1.subscription', 'IN', $cSubscription)
			->where('m1.status', SubscriptionDistribution::KEPT)
			->where('m1.postponedTo IS NULL')
			->where('m6.status', DistributionHolder::ACTIVE)
			->where('m5.deliveryDate', '>=', \Clock::date())
			->where('m1.distribution', 'NOT IN', $cDistribution)
			->sort(new \Sql('m5.deliveryDate ASC, m1.id ASC'))
			->getCollection();

		$distributionsKept = array_fill_keys($cSubscription->getIds(), []);

		foreach($cSubscriptionDistributionKept as $eSubscriptionDistributionKept) {
			$distributionsKept[$eSubscriptionDistributionKept['subscription']['id']][] = $eSubscriptionDistributionKept['distribution'];
		}

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			$eSubscription = $eSubscriptionDistribution['subscription'];
			$hostedAt = $eSubscriptionDistribution['postponedTo']['shopDate']['deliveryDate'];

			$eSubscriptionDistribution['advanced'] = $eSubscriptionDistribution->isAdvanced();
			$eSubscriptionDistribution['eDistributionNext'] = new Distribution();

			if($eSubscription['contract']['profile'] === Contract::ORDER_BY_DATE) {
				continue;
			}

			foreach($distributionsKept[$eSubscription['id']] as $eDistributionKept) {

				if($eDistributionKept['shopDate']['deliveryDate'] > $hostedAt) {
					$eSubscriptionDistribution['eDistributionNext'] = $eDistributionKept;
					break;
				}

			}

		}

		return $cSubscriptionDistribution;

	}

	/**
	 * Les paniers reportés sur ces distributions que leur annulation, par le bureau ou par ce
	 * producteur, fait suivre à une autre date (`getHostedNext()`), pour le panneau qui le dit avant le
	 * geste : celui qui n'a plus de suite est déduit, et se lit avec les autres paniers déduits
	 * (`prepareDeductedByDistributions()`). Le panneau nomme la date d'où vient chacun, et celle où il
	 * passe.
	 */
	public static function getHostedFollowing(\Collection $cDistribution, Producer $eProducer = new Producer()): \Collection {

		$cSubscriptionDistribution = self::getHostedNext($cDistribution, $eProducer)->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['eDistributionNext']->notEmpty());

		$cDistributionNamed = new \Collection();

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$cDistributionNamed[] = $eSubscriptionDistribution['distribution'];
			$cDistributionNamed[] = $eSubscriptionDistribution['eDistributionNext'];
		}

		DistributionLib::fillWithYear($cDistributionNamed);

		return $cSubscriptionDistribution;

	}

	/**
	 * Ce que l'annulation, du bureau ou du producteur, fait des paniers reportés sur ses dates
	 * (`getHostedNext()`) : chacun part à la distribution suivante de son contrat, et garde son état,
	 * une absence restant une absence ; celui qui n'en a plus passe déduit (`DEDUCTED`), avec l'instant
	 * de sa déduction (`deductedAt`) et sa date d'accueil, qui reste sur la ligne comme la trace de ce
	 * qui lui est arrivé. L'appelant tient la transaction, et les ventes de la date qui reçoit.
	 *
	 * Le panier qui part est marqué servi s'il entre dans une vente de sa nouvelle date
	 * (`soldHosted`, `SaleLib::prepareHosted()`), et à servir sinon : la tâche des ventes le servira
	 * sur cette date (`markSaleCreated()`).
	 */
	public static function postponeHosted(\Collection $cSubscriptionDistribution): void {

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			if($eSubscriptionDistribution['eDistributionNext']->notEmpty()) {

				$eSubscriptionDistribution['postponedTo'] = $eSubscriptionDistribution['eDistributionNext'];
				$eSubscriptionDistribution['saleCreatedAt'] = self::getSaleCreatedAt($eSubscriptionDistribution['soldHosted']);

				self::update($eSubscriptionDistribution, ['postponedTo', 'saleCreatedAt']);

			} else {

				$eSubscriptionDistribution['status'] = SubscriptionDistribution::DEDUCTED;
				$eSubscriptionDistribution['deductedAt'] = \Clock::datetime();

				self::update($eSubscriptionDistribution, ['status', 'deductedAt']);

			}

		}

	}

	/**
	 * Le report d'une livraison, du producteur ou du bureau (`DistributionHolderLib::postponeDelivery()`) :
	 * chaque ligne que la livraison sert part vers la date d'accueil et garde son état, une date retenue
	 * restant `KEPT`, une absence reportée sur elle suivant les autres paniers. L'appelant tient la
	 * transaction, et les ventes de la date d'accueil.
	 *
	 * `postponedTo` s'écrit sans `build()` : l'étape `postponedTo.host` juge le choix d'un adhérent,
	 * dans son délai de prévenance, et non une date que le geste a déjà relue sous verrou. La marque est
	 * celle de `postponeHosted()`, posée si le panier entre dans une vente de la date d'accueil
	 * (`soldHosted`, `SaleLib::prepareHosted()`), vide sinon pour que la passe des ventes le serve.
	 */
	public static function postponeByHolder(\Collection $cSubscriptionDistribution, Distribution $eDistributionHost): void {

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			$eSubscriptionDistribution['postponedTo'] = $eDistributionHost;
			$eSubscriptionDistribution['saleCreatedAt'] = self::getSaleCreatedAt($eSubscriptionDistribution['soldHosted']);

			self::update($eSubscriptionDistribution, ['postponedTo', 'saleCreatedAt']);

		}

	}

	/**
	 * Pose `subscriptionsEngaged` sur chacune de ces distributions : le nombre de souscriptions engagées,
	 * signées ou résiliées qui courent encore, dont le producteur y livre un panier, le leur que le
	 * contrat facture ou un panier reporté sur elle, ceux que l'annulation déduit ou reporte, comme
	 * `getEngagedInContractByDistribution()`. Une distribution qui en porte s'annule par le panneau qui
	 * les nomme (`DistributionUi::cancel()`), les autres par la confirmation seule.
	 *
	 * Une souscription qui y a sa ligne et un panier reporté compte une fois : les deux lectures se
	 * réunissent par souscription avant d'être comptées.
	 */
	public static function fillEngagedByDistributions(\Collection $cDistribution): void {

		if($cDistribution->empty()) {
			return;
		}

		$cSubscriptionDistribution = self::selectBilled(['distribution', 'subscription'], $cDistribution)
			->getCollection();

		$subscriptions = array_fill_keys($cDistribution->getIds(), []);

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$subscriptions[$eSubscriptionDistribution['distribution']['id']][$eSubscriptionDistribution['subscription']['id']] = TRUE;
		}

		$cSubscriptionDistributionHosted = self::selectHosted(['subscription', 'postponedTo'], $cDistribution)
			->where('m3.status', '!=', Subscription::DRAFT)
			->getCollection();

		foreach($cSubscriptionDistributionHosted as $eSubscriptionDistribution) {
			$subscriptions[$eSubscriptionDistribution['postponedTo']['id']][$eSubscriptionDistribution['subscription']['id']] = TRUE;
		}

		foreach($cDistribution as $eDistribution) {
			$eDistribution['subscriptionsEngaged'] = count($subscriptions[$eDistribution['id']]);
		}

	}

	/**
	 * Les engagements de ces producteurs, quelle que soit la suite qui leur a été donnée : le
	 * producteur borné par le contrat et les brouillons écartés.
	 *
	 * Deux jointures et non deux sous-sélections : une propriété déléguée part en requête séparée,
	 * sans alias dans celle-ci, donc aucun filtre ne pourrait s'y appuyer (même contrainte que
	 * `DistributionHolderLib::getUpcomingByProducer()`). La jointure sur la souscription remplace le
	 * `whereSubscription('IN', SubscriptionLib::getEngagedIdsSql())` de `getByDistribution()` sans
	 * second SELECT, et c'est elle qui exclut les brouillons.
	 *
	 * Les cases d'une commande par date voyagent avec leur ligne, pour tous les lecteurs : c'est d'elles
	 * que `SaleLib::aggregateCustomers()` fait une ligne de vente par produit. `unserved` aussi : le
	 * panneau des ventes dit non servi l'adhérent que plus aucune vente ne sert, et la feuille l'écarte.
	 */
	protected static function selectEngaged(\Collection $cProducer, array $propertiesSubscription): SubscriptionDistributionModel {

		return self::applyEngaged(SubscriptionDistribution::model())
			->select([
				'id',
				'subscription' => $propertiesSubscription,
				'distribution', 'postponedTo', 'status', 'number',
				'unserved' => SubscriptionDistribution::getUnservedSql(0),
				'cSubscriptionDistributionProduct' => SubscriptionDistributionProductLib::delegateBySubscriptionDistribution()
			])
			->where('m3.producer', 'IN', $cProducer);

	}

	/**
	 * Les jointures des engagements, que la feuille et le compte des paniers partagent : la
	 * souscription non brouillon en `m2`, son contrat en `m3`.
	 */
	private static function applyEngaged(SubscriptionDistributionModel $mSubscriptionDistribution): SubscriptionDistributionModel {

		return $mSubscriptionDistribution
			->join(Subscription::model(), 'm1.subscription = m2.id AND m2.status != '.Subscription::model()->format(Subscription::DRAFT))
			->join(Contract::model(), 'm2.contract = m3.id');

	}

	/**
	 * Les mêmes engagements, moins ce qui est déjà vendu ou l'a été une fois.
	 *
	 * Deux conditions qui ne disent pas la même chose, et aucune ne se déduit de l'autre :
	 * - `saleCreatedAt` dit que le panier est entré une fois dans une vente sur la date qui le sert
	 *   (`markSaleCreated()`). Une vente que le producteur supprime ou annule ensuite ne se recrée pas :
	 *   elle lui appartient, et la passe des ventes n'en crée qu'une (décidé le 2026-11-24) ;
	 * - l'anti-join dit que le panier est vendu maintenant, par une ligne vivante, marque posée ou non.
	 *   Il couvre une ligne qu'aucune marque ne décrit encore, celles d'avant la colonne jusqu'à leur
	 *   reprise (`page/configure/saleCreatedInit.p.php`).
	 *
	 * L'anti-join porte sur la souscription et sur la date de boutique, qui sont les deux colonnes de
	 * `sellingItem` que la ligne créée renseigne. La date de boutique se lit sur la distribution que la
	 * passe désigne par `$column`, et non sur une date passée en argument, parce qu'une même requête
	 * couvre plusieurs dates. La condition sur la table de droite est dans le `ON` et non dans le
	 * `WHERE`, sans quoi le `LEFT` se comporterait en `INNER`.
	 *
	 * ⚠️ `\selling\Item` n'a pas de constante `CANCELED` : `sellingItem.status` emprunte l'enum de
	 * `Sale::preparationStatus`. La constante se lit donc sur `Sale` et se formate par le modèle de
	 * `Item`, jamais en littéral, la valeur en base se dérivant du nom de la constante.
	 */
	protected static function selectMissing(\Collection $cProducer, array $propertiesSubscription, string $column): SubscriptionDistributionModel {

		return self::selectEngaged($cProducer, $propertiesSubscription)
			->join(Distribution::model(), $column.' = m4.id')
			->join(\selling\Item::model(), 'm1.subscription = m5.subscription AND m5.shopDate = m4.shopDate AND m5.status != '.\selling\Item::model()->format(\selling\Sale::CANCELED), 'LEFT')
			->where('m1.saleCreatedAt IS NULL')
			->where('m5.id IS NULL');

	}

	/**
	 * Le panier de ces lignes vient d'entrer dans une vente, sur la date qui le sert : la passe des
	 * ventes ne le sert plus sur cette date (`selectMissing()`).
	 *
	 * La marque décrit la date qui sert la ligne aujourd'hui, sa `distribution` si elle est retenue,
	 * son `postponedTo` si elle est reportée. Chaque geste de l'AMAP qui change cette date la
	 * recalcule (`getSaleCreatedAt()`) : `absent()`, `keep()`, `postponeHosted()`, `postponeByHolder()`,
	 * et `resetSaleCreatedByDistributions()` pour une date rétablie.
	 *
	 * Une écriture de masse, sur un tableau de valeurs : la même valeur pour toutes les lignes d'un
	 * passage, qui n'en portent aucune autre à écrire.
	 */
	public static function markSaleCreated(\Collection $cSubscriptionDistribution): void {

		if($cSubscriptionDistribution->empty()) {
			return;
		}

		SubscriptionDistribution::model()
			->whereId('IN', $cSubscriptionDistribution)
			->update([
				'saleCreatedAt' => \Clock::datetime()
			]);

	}

	/**
	 * La marque d'une ligne dont un geste change la date qui la sert (`markSaleCreated()`) : l'instant
	 * si la quantité vient d'entrer dans une ligne de vente vivante de la date d'arrivée, vide sinon,
	 * pour que la passe des ventes la serve.
	 */
	private static function getSaleCreatedAt(bool $sold): ?string {
		return $sold ? \Clock::datetime() : NULL;
	}

	/**
	 * Les dates rétablies se servent de nouveau (`DistributionLib::restoreCollection()`) : leurs
	 * ventes ont été annulées avec elles (`DistributionLib::cancelCollection()`), et c'est la passe
	 * des ventes qui les recrée.
	 *
	 * Seules les lignes retenues sur ces dates : une ligne partie d'elles en report est servie par sa
	 * date d'accueil, que l'annulation n'a pas touchée, et un report qu'elles recevaient a quitté la
	 * date à son annulation (`postponeHosted()`). L'appelant tient la transaction.
	 *
	 * Une écriture de masse, sur un tableau de valeurs : la même valeur pour toutes les lignes des
	 * dates, que le geste désigne par leur date et non une à une.
	 */
	public static function resetSaleCreatedByDistributions(\Collection $cDistribution): void {

		SubscriptionDistribution::model()
			->whereDistribution('IN', $cDistribution)
			->whereStatus(SubscriptionDistribution::KEPT)
			->update([
				'saleCreatedAt' => NULL
			]);

	}

	/**
	 * Le semis de la création : une ligne `KEPT` par date retenue.
	 *
	 * Choisir ses dates à la souscription, c'est choisir ce qu'on achète (R26, piste B) : une date
	 * décochée n'est pas prise, elle n'est ni payée ni comptée comme absence, et l'absence de ligne
	 * le dit à tous les lecteurs, montant, échéances, compteur, ventes et minimum. Seul un contrat en
	 * report qui limite les absences fait d'une date décochée une absence
	 * (`createAbsentBySubscription()`).
	 *
	 * ⚠️ Une boucle sur `self::create()` et non un `insert()` de collection : c'est dans le Lib que
	 * vivent les règles du module, pour un lot comme pour une ligne.
	 *
	 * Rend les lignes écrites, indexées par distribution : une commande par date y accroche sa grille
	 * (`SubscriptionDistributionProductLib::createBySubscription()`).
	 */
	public static function createBySubscription(Subscription $eSubscription, \Collection $cDistributionKept): \Collection {

		$eSubscription->expects(['id']);

		$cSubscriptionDistribution = new \Collection();

		foreach($cDistributionKept as $eDistribution) {

			$eSubscriptionDistribution = new SubscriptionDistribution([
				'subscription' => $eSubscription,
				'distribution' => $eDistribution,
				'status' => SubscriptionDistribution::KEPT,
				'number' => NULL
			]);

			self::create($eSubscriptionDistribution);

			$cSubscriptionDistribution[$eDistribution['id']] = $eSubscriptionDistribution;

		}

		return $cSubscriptionDistribution;

	}

	/**
	 * Les absences d'une souscription qui naît sur un contrat où une date décochée en devient une
	 * (`Contract::hasAbsencesAtSignature()`) : une ligne `ABSENT` par date décochée, reportée sur la
	 * date cochée que l'adhérent a choisie (`SubscriptionLib::prepareAbsent()`).
	 *
	 * La ligne naît comme une absence posée après la signature, sans le chemin d'`absent()` : aucune
	 * vente n'existe encore à déplacer, et la passe des ventes servira la livraison sur sa date
	 * d'accueil avec les autres paniers (`getTwoPasses()`). Elle se facture en report
	 * (`SubscriptionLib::getBilledDistributions()`) et compte contre le maximum
	 * (`SubscriptionLib::getAbsencesLeft()`).
	 *
	 * @param Distribution[] $postponedTo l'accueil de chaque absence, indexé par la date quittée
	 */
	public static function createAbsentBySubscription(Subscription $eSubscription, \Collection $cDistributionAbsent, array $postponedTo): void {

		$eSubscription->expects(['id']);

		foreach($cDistributionAbsent as $eDistribution) {

			$eSubscriptionDistribution = new SubscriptionDistribution([
				'subscription' => $eSubscription,
				'distribution' => $eDistribution,
				'status' => SubscriptionDistribution::ABSENT,
				'number' => NULL,
				'postponedTo' => $postponedTo[$eDistribution['id']]
			]);

			self::create($eSubscriptionDistribution);

		}

	}

	/**
	 * Les absences de l'ancienne souscription reposées sur les dates de la nouvelle, quand un
	 * changement de formule accepté ouvre celle-ci en brouillon (`SubscriptionRequestLib::accept()`) :
	 * les absences à venir suivent l'adhérent, report compris (planche glacon-9, thème 9). La signature
	 * rejoue l'alignement (`SubscriptionRequestLib::sign()`) : l'adhérent a pu se déclarer absent, ou
	 * revenir, sur l'ancienne pendant que le brouillon attendait. Chaque date commune prend donc l'état
	 * de l'ancienne, quel qu'il soit.
	 *
	 * La ligne neuve change d'état sans le chemin d'`absent()`, qui déplace la quantité entre les ventes
	 * et compte les absences permises : un brouillon n'engendre aucune vente, et l'absence a déjà été
	 * comptée et permise sur l'ancienne, à laquelle la nouvelle reprend ses dates.
	 *
	 * Un panier déduit garde l'instant de sa déduction (`deductedAt`), celui de l'ancienne et non
	 * celui de la recopie : la signature rejoue l'alignement au même instant que `signedAt`, et une
	 * déduction datée de la recopie compterait pour postérieure à la signature
	 * (`isAfterSignature()`), qui barrerait sur la nouvelle un panier qu'elle n'a jamais engagé.
	 */
	public static function synchronizeAbsent(Subscription $eSubscriptionNew, \Collection $cSubscriptionDistributionFrom): void {

		$eSubscriptionNew->expects(['id']);

		$cSubscriptionDistributionNew = SubscriptionDistribution::model()
			->select(['id', 'distribution', 'status', 'postponedTo'])
			->whereSubscription($eSubscriptionNew)
			->getCollection(index: 'distribution');

		foreach($cSubscriptionDistributionFrom as $eSubscriptionDistributionFrom) {

			$distributionId = $eSubscriptionDistributionFrom['distribution']['id'];

			if($cSubscriptionDistributionNew->offsetExists($distributionId) === FALSE) {
				continue;
			}

			$eSubscriptionDistributionNew = $cSubscriptionDistributionNew[$distributionId];

			if(
				$eSubscriptionDistributionNew['status'] === $eSubscriptionDistributionFrom['status'] and
				$eSubscriptionDistributionNew['postponedTo']->is($eSubscriptionDistributionFrom['postponedTo'])
			) {
				continue;
			}

			$eSubscriptionDistributionNew['status'] = $eSubscriptionDistributionFrom['status'];
			$eSubscriptionDistributionNew['postponedTo'] = $eSubscriptionDistributionFrom['postponedTo'];
			$eSubscriptionDistributionNew['deductedAt'] = $eSubscriptionDistributionFrom['deductedAt'];

			self::update($eSubscriptionDistributionNew, ['status', 'postponedTo', 'deductedAt']);

		}

	}

	/**
	 * R-30 : une distribution qui sort du contrat après signature annule les engagements qui la
	 * portent, et leur montant est rendu.
	 *
	 * **Un seul mécanisme pour les deux déclencheurs**, l'annulation par le bureau et le retrait d'un
	 * porteur par le producteur : le second a exactement l'effet du premier.
	 *
	 * Les deux colonnes de date sont traitées, sans quoi un report resterait pointé sur une date qui
	 * n'existe plus : la ligne engagée sur cette date disparaît, et la ligne qui y avait reporté sa
	 * quantité retrouve son absence sans destination.
	 */
	public static function deleteByDistribution(Distribution $eDistribution): void {

		// ⚠️ Une écriture de masse garde un **tableau** de valeurs : `select(…)->update($e)` ajoute
		// `AND id = <id>` dès que l'argument porte un id, ce qui réduirait la portée à une seule ligne,
		// alors qu'une date retirée peut porter les reports de toutes les souscriptions du contrat.
		SubscriptionDistribution::model()
			->wherePostponedTo($eDistribution)
			->update(['postponedTo' => NULL]);

		$cSubscriptionDistribution = SubscriptionDistribution::model()
			->select(['id', 'subscription'])
			->whereDistribution($eDistribution)
			->getCollection();

		$cSubscription = $cSubscriptionDistribution->getColumnCollection('subscription');

		SubscriptionDistributionProductLib::deleteBySubscriptionDistributions($cSubscriptionDistribution);

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			self::delete($eSubscriptionDistribution);
		}

		SubscriptionPaymentLib::recalculateBySubscriptions($cSubscription);

	}

	/**
	 * Prend le verrou de la souscription, puis relit dessous ce que la page a jugé sur la ligne : son
	 * état, son report, son émargement et sa quantité, avec la quantité de la souscription.
	 *
	 * Deux gestes postés ensemble sur la même date, deux onglets ou un double clic, passent tous deux
	 * la porte de la page sur la ligne lue avant eux : sans ce verrou, chacun retirerait la quantité de
	 * la vente et compterait son absence. C'est le verrou que prend `SubscriptionLib::update()`, qui
	 * change la quantité de la souscription et ses ventes, et il est la première lecture de la
	 * transaction, pour que les lectures suivantes voient ce qu'un geste concurrent a validé avant lui
	 * (`getForUpdate()`, `framework/core/Module.php`).
	 */
	private static function lockForAbsence(SubscriptionDistribution $e): void {

		$eSubscriptionLocked = Subscription::model()
			->select(['status', 'number', 'absencesSigned'])
			->whereId($e['subscription']['id'])
			->getForUpdate();

		$e['subscription']['status'] = $eSubscriptionLocked['status'];
		$e['subscription']['number'] = $eSubscriptionLocked['number'];
		$e['subscription']['absencesSigned'] = $eSubscriptionLocked['absencesSigned'];

		$eSubscriptionDistributionLocked = SubscriptionDistribution::model()
			->select([
				'status', 'collectedAt', 'number',
				'postponedTo' => ['status', 'shopDate' => ['deliveryDate']]
			])
			->whereId($e['id'])
			->get();

		foreach(['status', 'collectedAt', 'number', 'postponedTo'] as $property) {
			$e[$property] = $eSubscriptionDistributionLocked[$property];
		}

	}

	/**
	 * Poser une absence sur une date retenue (G3, R-25 à R-29).
	 *
	 * Le compte suit R4 (décidé le 03/10) : les absences posées contre celles que le maximum du
	 * contrat laisse après les dates non retenues à la signature (`SubscriptionLib::getAbsencesAllowed()`),
	 * et non les dates retenues encore actives, qui refuseraient une absence à qui a perdu une date
	 * par le collectif.
	 *
	 * La vente suit dans la même transaction (règle 3 du cadrage G3) : la quantité sort de la ligne de
	 * la date quittée et, en report, s'ajoute à celle de la date d'accueil quand elle existe déjà.
	 * L'ajout est écrit ici et non laissé à la tâche des ventes, dont l'anti-join
	 * (`selectMissing()`) écarte toute souscription qui a déjà une ligne sur la date : une date
	 * d'accueil déjà servie ne recevrait jamais le panier reporté. Sans ligne sur l'une ou l'autre
	 * date, il n'y a rien à reprendre, et la tâche des ventes servira la date d'accueil avec le report.
	 *
	 * La marque de la ligne (`markSaleCreated()`) suit la date qui la sert désormais : posée quand le
	 * panier entre dans une vente de la date d'accueil, vide sinon, pour que la tâche des ventes le
	 * serve. Une absence sans report n'est servie nulle part et reste sans marque.
	 * Une vente qui ne change plus (`SaleLib::getBlocking()`) refuse le geste en se nommant.
	 */
	public static function absent(SubscriptionDistribution $e, array $input): void {

		$e->expects(['number', 'subscription' => ['contract', 'number'], 'distribution' => ['shopDate']]);

		$eSubscription = $e['subscription'];
		$eContract = $eSubscription['contract'];

		$fw = new \FailWatch();

		// Tout ce qui décide se lit sous le verrou de `lockForAbsence()`, refus compris : un refus
		// referme la transaction par `commit()` et non `rollBack()`, rien n'étant encore écrit, et
		// `rollBack()` remettant à zéro toute la pile de la connexion, appelant compris.
		$commit = fn() => SubscriptionDistribution::model()->commit();

		SubscriptionDistribution::model()->beginTransaction();

			self::lockForAbsence($e);

			if($e->acceptAbsent() === FALSE) {
				SubscriptionDistribution::fail('absent.refused');
			}

			$fw->validate(onKo: $commit);

			self::prepareHosting($e);

			$e['cDistributionContract'] = ContractLib::getDistributionsByContract($eContract);
			$e->build(['postponedTo'], $input);

			$fw->validate(onKo: $commit);

			if($e->acceptRelease() === FALSE) {
				self::fillWithYear(new \Collection([$e['eSubscriptionDistributionHosted']]));
				SubscriptionDistribution::fail('absent.hosted', [$e['eSubscriptionDistributionHosted']]);
			}

			$fw->validate(onKo: $commit);

			$counts = self::countBySubscription($eSubscription);
			$absencesAllowed = SubscriptionLib::getAbsencesAllowed($eContract, $eSubscription['absencesSigned'], $counts[SubscriptionDistribution::KEPT] + $counts[SubscriptionDistribution::ABSENT] + $counts[SubscriptionDistribution::DEDUCTED]);

			if($absencesAllowed !== NULL and $counts[SubscriptionDistribution::ABSENT] >= $absencesAllowed) {
				SubscriptionDistribution::fail('absent.exhausted', [$eContract, $absencesAllowed]);
			}

			$fw->validate(onKo: $commit);

			$eDistributionHost = $e['postponedTo']->empty() ? new Distribution() : $e['cDistributionContract'][$e['postponedTo']['id']];

			[$cSale, $cSaleOrigin, $cSaleHost] = self::getSales($e, $eDistributionHost);

			$cSaleBlocking = SaleLib::getBlocking($cSale);

			if($cSaleBlocking->notEmpty()) {
				SubscriptionDistribution::fail('absent.sales', ['cSale' => $cSaleBlocking]);
			}

			$fw->validate(onKo: $commit);

			$number = $e['number'] ?? $eSubscription['number'];

			SaleLib::prepareSubscriptionNumber($cSaleOrigin, -$number);
			SaleLib::prepareSubscriptionNumber($cSaleHost, $number);

			$e['status'] = SubscriptionDistribution::ABSENT;
			$e['saleCreatedAt'] = self::getSaleCreatedAt($cSaleHost->notEmpty());

			self::update($e, ['status', 'postponedTo', 'saleCreatedAt']);

			SaleLib::updateSubscriptionItems($cSale);

			SubscriptionPaymentLib::recalculateBySubscriptions(new \Collection([$eSubscription]));

		SubscriptionDistribution::model()->commit();

	}

	/**
	 * Annuler une absence (CL-55) : la date est de nouveau retenue, et un report revient de la date
	 * d'accueil, dont la ligne de vente perd la quantité qu'elle avait reçue. Le geste inverse
	 * d'`absent()`, avec le même refus des ventes qui ne changent plus : une date d'accueil livrée
	 * garde son panier (CL-56).
	 *
	 * Le compte des absences n'a rien à refuser, une absence de moins ne passant jamais sous le
	 * minimum.
	 *
	 * La marque de la ligne (`markSaleCreated()`) suit sa date retrouvée : posée quand le panier rentre
	 * dans une vente de cette date, vide sinon, pour que la tâche des ventes le serve.
	 */
	public static function keep(SubscriptionDistribution $e): void {

		$e->expects(['number', 'postponedTo', 'subscription' => ['number'], 'distribution' => ['shopDate']]);

		$fw = new \FailWatch();

		// Même verrou et même fermeture des refus que dans `absent()`, pour la même raison.
		$commit = fn() => SubscriptionDistribution::model()->commit();

		SubscriptionDistribution::model()->beginTransaction();

			self::lockForAbsence($e);

			if($e->acceptKeep() === FALSE) {
				SubscriptionDistribution::fail('keep.refused');
			}

			$fw->validate(onKo: $commit);

			[$cSale, $cSaleOrigin, $cSaleHost] = self::getSales($e, $e['postponedTo']);

			$cSaleBlocking = SaleLib::getBlocking($cSale);

			if($cSaleBlocking->notEmpty()) {
				SubscriptionDistribution::fail('keep.sales', ['cSale' => $cSaleBlocking]);
			}

			$fw->validate(onKo: $commit);

			$number = $e['number'] ?? $e['subscription']['number'];

			SaleLib::prepareSubscriptionNumber($cSaleOrigin, $number);
			SaleLib::prepareSubscriptionNumber($cSaleHost, -$number);

			$e['status'] = SubscriptionDistribution::KEPT;
			$e['postponedTo'] = new Distribution();
			$e['saleCreatedAt'] = self::getSaleCreatedAt($cSaleOrigin->notEmpty());

			self::update($e, ['status', 'postponedTo', 'saleCreatedAt']);

			SaleLib::updateSubscriptionItems($cSale);

			SubscriptionPaymentLib::recalculateBySubscriptions(new \Collection([$e['subscription']]));

		SubscriptionDistribution::model()->commit();

	}

	/**
	 * Le geste que chaque jeton de la fiche ouvre, s'il en ouvre un (`gesture`) : poser l'absence sur
	 * une date retenue, l'annuler sur une date d'absence, rien sinon. La souscription déjà lue se pose
	 * sur chaque ligne, les deux questions la lisant entière.
	 *
	 * Une souscription dont le compte des absences est épuisé, ou n'en a jamais ouvert, ne propose
	 * aucune pose (`Subscription::hasAbsencesLeft()`, d'où `absencesLeft` attendu sur la souscription,
	 * posé par `fillAbsencesLeft()` ou par la page) : l'annulation d'une absence posée reste, c'est elle
	 * qui rend une place.
	 *
	 * Chaque ligne porte aussi les paniers qu'elle remet (`quantity`), dont ceux reportés d'une autre
	 * date (`quantityHosted`), et si elle est déjà livrée (`delivered`). Un brouillon n'engendre aucune
	 * vente, donc aucune livraison : ses dates passées ne sont pas livrées.
	 */
	public static function fillGestures(Subscription $eSubscription, \Collection $cSubscriptionDistribution): void {

		self::fillHosting($cSubscriptionDistribution);
		self::fillPickupDates(new \Collection([$eSubscription['id'] => $eSubscription]));

		$engaged = $eSubscription->isEngaged();
		$absencesLeft = $eSubscription->hasAbsencesLeft();

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			$eSubscriptionDistribution['subscription'] = $eSubscription;

			// Une ligne retenue dont la livraison est reportée garde sa date mais pas son panier : il part
			// sur la date d'accueil (`getDistributionServed()`).
			$served = $eSubscriptionDistribution->getDistributionServed()->is($eSubscriptionDistribution['distribution']);

			$eSubscriptionDistribution['quantityHosted'] = $eSubscriptionDistribution['eSubscriptionDistributionHosted']->empty() ? 0 : $eSubscription['number'];
			$eSubscriptionDistribution['quantity'] = ($served ? $eSubscription['number'] : 0) + $eSubscriptionDistribution['quantityHosted'];
			$eSubscriptionDistribution['delivered'] = (
				$engaged and
				$served and
				$eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'] < \Clock::date()
			);

			if($absencesLeft and $eSubscriptionDistribution->assertAbsent()) {
				$eSubscriptionDistribution['gesture'] = $eSubscriptionDistribution->acceptRelease() ? 'absent' : 'hosted';
			} else if($eSubscriptionDistribution->assertKeep()) {
				$eSubscriptionDistribution['gesture'] = 'keep';
			} else {
				$eSubscriptionDistribution['gesture'] = NULL;
			}

		}

	}

	/**
	 * Ce que `acceptHost()` et `acceptRelease()` lisent de toute la souscription, posé sur chaque ligne
	 * d'un jeu complet : les distributions que la souscription retient, et la ligne dont le panier est
	 * reporté sur celle-ci, vide si elle n'en accueille aucun.
	 *
	 * Une date retenue n'accueille un report que si son producteur la livre : une livraison annulée ou
	 * reportée n'a plus de panier à donner (`holderStatus`). Une date qu'aucune vente ne sert plus
	 * (`SubscriptionDistribution::getUnservedSql()`) n'en accueille pas non plus : la tâche des ventes
	 * y recréerait une vente pour le seul panier reporté, et la date reviendrait au montant sans le
	 * sien. Le report d'une livraison, comme celui d'une absence, est un panier accueilli.
	 */
	public static function fillHosting(\Collection $cSubscriptionDistribution): void {

		$distributionsKept = [];
		$hosted = [];

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			// Un panier déduit n'est accueilli nulle part, et sa date n'en a plus à donner.
			if($eSubscriptionDistribution['status'] === SubscriptionDistribution::DEDUCTED) {
				continue;
			}

			if($eSubscriptionDistribution['postponedTo']->notEmpty()) {

				// Un report dont la ligne est sortie du contrat n'est accueilli nulle part
				// (`SubscriptionDistribution::getDistributionServed()`).
				if($eSubscriptionDistribution->getDistributionServed()->notEmpty()) {
					$hosted[$eSubscriptionDistribution['postponedTo']['id']] = $eSubscriptionDistribution;
				}

			} else if(
				$eSubscriptionDistribution['status'] === SubscriptionDistribution::KEPT and
				$eSubscriptionDistribution['holderStatus'] === DistributionHolder::ACTIVE and
				$eSubscriptionDistribution['unserved'] === FALSE
			) {
				$distributionsKept[] = $eSubscriptionDistribution['distribution']['id'];
			}

		}

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$eSubscriptionDistribution['distributionsKept'] = $distributionsKept;
			$eSubscriptionDistribution['eSubscriptionDistributionHosted'] = $hosted[$eSubscriptionDistribution['distribution']['id']] ?? new SubscriptionDistribution();
		}

	}

	/**
	 * Ce qu'une date annulée ou une livraison annulée a retiré du montant d'une souscription engagée
	 * (G10-12), au centime, comme l'adhérent le règle : `amountShown` sur la souscription, le montant
	 * de la tuile, `amountBefore`, celui qu'elle portait avant ces retraits et que la tuile barre à
	 * côté, `amountWithdrawn` sur chaque ligne, que la fiche écrit sous la date, et
	 * `distributionsWithdrawn`, `distributionsWithdrawnUnserved` et `distributionsWithdrawnDeducted`,
	 * le nombre de lignes qui ont retiré quelque chose (`getWithdrawnProperty()`), et
	 * `distributionsCanceledLeft`, `distributionsUnservedLeft` et `distributionsDeductedLeft`, les dates
	 * annulées, les dates non servies et les livraisons déduites du contrat qui n'ont rien retiré,
	 * perdues avant la signature ou valant 0 € : la fiche les écrit une fois, sous le montant de la
	 * saison (`fillWithdrawnNamed()`).
	 *
	 * Chaque ligne dit aussi ce que la fiche montre du geste du bureau : `lost`, la date sortie du
	 * contrat que la fiche barre, et `moved`, la date déplacée dont elle rappelle le jour quitté. L'un
	 * et l'autre, comme les montants, ne valent que pour un geste que la signature n'a pas suivi
	 * (`isAfterSignature()`) : une souscription signée après lui a engagé ce qu'elle lit, et sa fiche
	 * montre l'état sans avant. Le barré et la phrase suivent ainsi la même règle.
	 *
	 * Le panier que le bureau a reporté puis déduit avant la signature (`deductedCanceled`,
	 * `selectDeductedCanceled()`) n'a pas d'avant non plus : la souscription a été signée sur une date
	 * annulée, et sa fiche la dit comme toute date annulée avant elle, par son badge, sans report ni
	 * déduction à raconter (arbitrage du 14/10). `shownWithdrawn` dit ainsi, sur chaque ligne,
	 * qu'elle se montre comme une date sortie du contrat.
	 *
	 * Une ligne ne retire que ce que le régime d'absence du contrat lui faisait payer
	 * (`SubscriptionLib::getBilledDistributions()`) : une absence déduite ne coûtait déjà rien. Un
	 * panier reporté puis déduit (`DEDUCTED`) était toujours dû, le report gardant le panier au
	 * montant. Une commande par date retire la somme de ses cases.
	 *
	 * Lit ce que `fillInContract()` a marqué (`canceled`, `deductedCanceled`) et ce que `SubscriptionLib::fillAmounts()` a
	 * posé (`amount`, `amountDistribution`, `billedDistributions`). Un brouillon n'a rien perdu : son
	 * montant est celui qu'il vaudrait signé aujourd'hui. Une date hors de la période du contrat non
	 * plus.
	 *
	 * Ce qu'une formule remplacée a perdu se lit à part (`fillWithdrawnReplaced()`), et part ici de
	 * rien : `cSubscriptionDistributionReplaced`, `amountWithdrawnReplaced`, et `replaced` sur chaque
	 * ligne.
	 */
	public static function fillWithdrawn(Subscription $eSubscription, \Collection $cSubscriptionDistribution): void {

		$eSubscription->expects(['status', 'signedAt', 'amount', 'amountDistribution', 'billedDistributions', 'distributionsCanceled', 'distributionsUnserved', 'distributionsDeducted', 'contract' => ['profile', 'absence', 'startAt', 'endAt']]);

		$engaged = $eSubscription->isEngaged();
		$withdrawals = [];

		$eSubscription['distributionsWithdrawn'] = 0;
		$eSubscription['distributionsWithdrawnUnserved'] = 0;
		$eSubscription['distributionsWithdrawnDeducted'] = 0;

		// Ce que les lignes qui ont retiré quelque chose pèsent dans `distributionsCanceled`,
		// `distributionsUnserved` et `distributionsDeducted`, au poids que `fillInContract()` leur donne.
		$canceledWithdrawn = 0;
		$unservedWithdrawn = 0;
		$deductedWithdrawn = 0;

		// Les cases dont le montant d'une commande par date est la somme : celles des dates encore au
		// contrat, auxquelles la remontée ajoute celles de chaque date perdue.
		$cSubscriptionDistributionProductRestored = new \Collection();

		foreach($cSubscriptionDistribution as $key => $eSubscriptionDistribution) {

			if($eSubscriptionDistribution['inContract']) {
				$cSubscriptionDistributionProductRestored[] = $eSubscriptionDistribution['cSubscriptionDistributionProduct'];
			}

			$eDistribution = $eSubscriptionDistribution['distribution'];
			$withdrawn = $eSubscriptionDistribution->isWithdrawn();
			$said = self::isAfterSignature($eSubscription, self::getWithdrawnAt($eSubscriptionDistribution));

			$eSubscriptionDistribution['amountWithdrawn'] = 0.0;
			$eSubscriptionDistribution['replaced'] = FALSE;
			$eSubscriptionDistribution['lost'] = ($withdrawn and $said);
			// Une date qui n'a plus lieu ne dit plus d'où elle venait : annulée, avec ou sans report, sa
			// ligne dit l'annulation et ce que le panier devient.
			$eSubscriptionDistribution['moved'] = (
				$withdrawn === FALSE and
				$eDistribution['status'] === Distribution::ACTIVE and
				$eDistribution['movedFrom'] !== NULL and
				self::isAfterSignature($eSubscription, $eDistribution['movedAt'])
			);
			$eSubscriptionDistribution['shownWithdrawn'] = (
				$withdrawn or
				($eSubscriptionDistribution['deductedCanceled'] and $said === FALSE)
			);

			if(
				$engaged === FALSE or
				$said === FALSE or (
					$eSubscriptionDistribution['canceled'] === FALSE and
					$eSubscriptionDistribution['status'] !== SubscriptionDistribution::DEDUCTED
				)
			) {
				continue;
			}

			// Une date que la période du contrat a laissée dehors ne pesait plus dans le montant quand
			// elle a été annulée : `canceled` nomme une cause et ne connaît pas la période.
			$deliveryDate = $eDistribution['shopDate']['deliveryDate'];

			if($deliveryDate < $eSubscription['contract']['startAt'] or $deliveryDate > $eSubscription['contract']['endAt']) {
				continue;
			}

			$billed = match($eSubscriptionDistribution['status']) {
				SubscriptionDistribution::KEPT, SubscriptionDistribution::DEDUCTED => 1,
				SubscriptionDistribution::ABSENT => SubscriptionLib::getBilledDistributions($eSubscription['contract'], 0, 1)
			};

			$amountWithdrawn = self::getAmountKept($eSubscription, $eSubscriptionDistribution) * $billed;

			if($amountWithdrawn > 0) {

				$withdrawals[$key] = $billed;

				$property = self::getWithdrawnProperty($eSubscriptionDistribution);
				$eSubscription[$property]++;

				match($property) {
					'distributionsWithdrawn' => $canceledWithdrawn += $billed,
					'distributionsWithdrawnUnserved' => $unservedWithdrawn += $billed,
					'distributionsWithdrawnDeducted' => $deductedWithdrawn += $billed
				};

			}

		}

		$eSubscription['distributionsCanceledLeft'] = $eSubscription['distributionsCanceled'] - $canceledWithdrawn;
		$eSubscription['distributionsUnservedLeft'] = $eSubscription['distributionsUnserved'] - $unservedWithdrawn;
		$eSubscription['distributionsDeductedLeft'] = $eSubscription['distributionsDeducted'] - $deductedWithdrawn;

		// Un prix au millième donne un montant au millième, que les échéances arrondissent au centime
		// (`SubscriptionPaymentLib::getAmountDue()`) : c'est ce centime-là que l'adhérent règle, donc
		// celui que la fiche écrit. Le montant d'avant se recalcule comme la signature l'avait
		// calculé, sur les distributions d'alors (`getAmountRestored()`), et ne se remonte pas par
		// additions depuis celui d'aujourd'hui : 11 paniers à 2,675 € valent 29,42 € à la signature, et
		// 26,75 € plus 2,675 € en donnent 29,43, un centime que personne n'a jamais dû. Chaque ligne
		// retire l'écart entre deux de ces montants arrondis, et non son propre poids arrondi : les
		// retraits des lignes valent ainsi, au centime, le montant barré moins le montant affiché, au
		// premier retrait comme au suivant (11 paniers à 3,335 € réglés d'un bloc : 36,69 €, puis
		// 33,35 €, puis 30,02 €, soit 3,34 € et 3,33 € de moins, et non deux fois 3,34 €).
		$eSubscription['amountShown'] = round($eSubscription['amount'], 2);

		$amountLeft = $eSubscription['amountShown'];
		$distributions = 0;

		foreach(array_reverse($withdrawals, TRUE) as $key => $billed) {

			$distributions += $billed;
			$cSubscriptionDistributionProductRestored[] = $cSubscriptionDistribution[$key]['cSubscriptionDistributionProduct'];

			$amountRestored = round(self::getAmountRestored($eSubscription, $distributions, $cSubscriptionDistributionProductRestored), 2);

			$cSubscriptionDistribution[$key]['amountWithdrawn'] = round($amountRestored - $amountLeft, 2);
			$amountLeft = $amountRestored;

		}

		$eSubscription['cSubscriptionDistributionReplaced'] = new \Collection();
		$eSubscription['amountWithdrawnReplaced'] = 0.0;

		// Le barré marque ce que quelqu'un d'autre a changé à ce que l'adhérent a signé. Une
		// résiliation est son geste, que son badge et sa phrase disent déjà, et ce qu'elle laisse dû
		// n'a jamais été une saison : ni la tuile ni l'échéancier n'y montrent d'avant.
		$eSubscription['amountBefore'] = match($eSubscription['status']) {
			Subscription::CANCELED => $eSubscription['amountShown'],
			Subscription::DRAFT, Subscription::SIGNED => $amountLeft
		};

	}

	/**
	 * Le geste du bureau sur une date, à l'instant `$at`, compte-t-il pour cette souscription (G10-12,
	 * arbitrage du 14/10) : oui tant que la signature ne l'a pas suivi. Une souscription signée
	 * après un déplacement ou une annulation a engagé le calendrier qu'elle lisait ce jour-là, et sa
	 * fiche n'a ni jour quitté à rappeler ni montant perdu à barrer.
	 *
	 * Sans instant, le geste compte : une distribution déplacée ou annulée, ou une livraison annulée,
	 * avant que la colonne n'existe garde sa marque. Un brouillon n'a pas de signature, et lit le
	 * geste comme il le lisait. Un geste fait à l'instant même de la signature compte aussi : l'écran
	 * que l'adhérent a signé précédait le geste.
	 */
	public static function isAfterSignature(Subscription $eSubscription, ?string $at): bool {

		$eSubscription->expects(['signedAt']);

		return (
			$at === NULL or
			$eSubscription['signedAt'] === NULL or
			$at >= $eSubscription['signedAt']
		);

	}

	/**
	 * L'instant où cette ligne est sortie du contrat, `NULL` quand rien ne le date : celui où le
	 * producteur a annulé sa livraison (`DistributionHolder.canceledAt`), sinon celui où le bureau a
	 * annulé la date (`Distribution.canceledAt`).
	 *
	 * La livraison passe d'abord : le producteur n'annule plus une livraison dont le bureau a annulé
	 * la date (`DistributionHolder::acceptCancel()`), donc quand les deux le sont, c'est son geste qui
	 * a retiré le panier, plus tardif que l'annulation de la date, ou la déduction de paniers que le
	 * bureau avait reportés avant que le report soit retiré.
	 *
	 * Un panier reporté puis déduit (`DEDUCTED`) porte lui-même l'instant de sa déduction
	 * (`deductedAt`, posé par `postponeHosted()`) : le report gardait le panier au montant, et c'est la
	 * déduction qui l'a retiré (arbitrage du 14/10). Sa date d'origine et sa date d'accueil ne
	 * le datent pas, elles s'annulent et se rétablissent sans lui.
	 */
	private static function getWithdrawnAt(SubscriptionDistribution $eSubscriptionDistribution): ?string {

		$eSubscriptionDistribution->expects(['status', 'deductedAt', 'holderStatus', 'holderCanceledAt', 'distribution' => ['status', 'canceledAt']]);

		if($eSubscriptionDistribution['status'] === SubscriptionDistribution::DEDUCTED) {
			return $eSubscriptionDistribution['deductedAt'];
		}

		if($eSubscriptionDistribution['holderStatus'] === DistributionHolder::CANCELED) {
			return $eSubscriptionDistribution['holderCanceledAt'];
		}

		return match($eSubscriptionDistribution['distribution']['status']) {
			Distribution::CANCELED => $eSubscriptionDistribution['distribution']['canceledAt'],
			Distribution::ACTIVE => NULL
		};

	}

	/**
	 * Le montant d'une souscription à qui l'on rend des distributions perdues, par l'expression de
	 * `SubscriptionLib::fillAmounts()` : `$distributions` de plus parmi celles que l'engagement
	 * facture pour une saison de paniers, la somme des cases des dates au contrat et des dates
	 * rendues pour une commande par date (`SubscriptionDistributionProductLib::getAmountByPaymentMode()`, que
	 * l'aperçu et l'échéancier partagent). Ajouter au montant d'aujourd'hui ce que chaque date pesait
	 * donnait, à 3 et 11 fois 2,675 €, « 8,03 € de moins » pour des échéances baissées de 8,02 €.
	 */
	private static function getAmountRestored(Subscription $eSubscription, int $distributions, \Collection $cSubscriptionDistributionProduct): float {

		return match($eSubscription['contract']['profile']) {
			Contract::SEASON_BASKET => SubscriptionLib::getAmountByDistributions($eSubscription['amountDistribution'], $eSubscription['billedDistributions'] + $distributions),
			Contract::ORDER_BY_DATE => SubscriptionDistributionProductLib::getAmountByPaymentMode(SubscriptionLib::getPaymentMode($eSubscription)[0], $cSubscriptionDistributionProduct)
		};

	}

	/**
	 * Ce que les dates perdues de la formule précédente retirent aux échéances d'une souscription née
	 * d'un changement de formule (G10-12, arbitrage du 14/10) : le reste dû de l'ancienne se
	 * reporte sur la nouvelle (`SubscriptionPaymentLib::getForAmounts()`), donc une date annulée dans
	 * la période de l'ancienne fait baisser les échéances de la nouvelle, dont le montant ne bouge
	 * pas. La baisse est juste, une date annulée ne se paie pas, et la fiche de la nouvelle la dit
	 * comme une annulation sur ses propres dates :
	 * - `cSubscriptionDistributionReplaced`, les lignes perdues des formules remplacées, de proche en
	 *   proche, marquées `replaced`, que la fiche range parmi ses dates (`getForMember()`) ;
	 * - `amountWithdrawnReplaced`, ce qu'elles retirent, que l'échéancier rend au montant d'avant
	 *   (`SubscriptionPaymentLib::fillAmountsBefore()`) ;
	 * - `distributionsWithdrawn`, `distributionsWithdrawnUnserved` et `distributionsWithdrawnDeducted`,
	 *   qui les comptent avec celles de la souscription.
	 *
	 * Ne comptent que les dates perdues depuis que la nouvelle a été signée (`isAfterSignature()`) :
	 * ses échéances sont nées sans celles qui l'étaient déjà, et n'ont jamais annoncé leur montant.
	 * Une annulation que rien ne date se juge au jour de la distribution : une date passée ne s'annule
	 * plus (`Distribution::acceptWrite()`), donc celle qui l'était déjà à la signature avait été
	 * perdue avant.
	 *
	 * Après `fillWithdrawn()`, qui pose les valeurs de départ.
	 */
	public static function fillWithdrawnReplaced(Subscription $eSubscription): void {

		$eSubscription->expects(['id', 'signedAt', 'distributionsWithdrawn', 'distributionsWithdrawnUnserved', 'distributionsWithdrawnDeducted']);

		if($eSubscription->isEngaged() === FALSE) {
			return;
		}

		$replacedBy = [];

		foreach(SubscriptionRequestLib::getSignedBySubscriptions(new \Collection([$eSubscription['id'] => $eSubscription])) as $eSubscriptionRequest) {
			$replacedBy[$eSubscriptionRequest['subscriptionNew']['id']] = $eSubscriptionRequest['subscription']['id'];
		}

		$ids = [];
		$id = $eSubscription['id'];

		while(array_key_exists($id, $replacedBy)) {
			$id = $replacedBy[$id];
			$ids[] = $id;
		}

		if($ids === []) {
			return;
		}

		$cSubscriptionReplaced = Subscription::model()
			->select(Subscription::getSelection())
			->whereId('IN', $ids)
			->getCollection(NULL, NULL, 'id');

		$ccSubscriptionDistribution = self::getWithdrawnBySubscriptions($cSubscriptionReplaced);

		$signedOn = substr($eSubscription['signedAt'], 0, 10);

		foreach($cSubscriptionReplaced as $eSubscriptionReplaced) {

			$cSubscriptionDistribution = $ccSubscriptionDistribution[$eSubscriptionReplaced['id']];

			self::fillWithYear($cSubscriptionDistribution);

			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

				if($eSubscriptionDistribution['amountWithdrawn'] <= 0) {
					continue;
				}

				$withdrawnAt = self::getWithdrawnAt($eSubscriptionDistribution);

				$said = ($withdrawnAt === NULL)
					? ($eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'] >= $signedOn)
					: self::isAfterSignature($eSubscription, $withdrawnAt);

				if($said === FALSE) {
					continue;
				}

				$eSubscriptionDistribution['replaced'] = TRUE;

				$eSubscription['cSubscriptionDistributionReplaced'][] = $eSubscriptionDistribution;
				$eSubscription['amountWithdrawnReplaced'] += $eSubscriptionDistribution['amountWithdrawn'];
				$eSubscription[self::getWithdrawnProperty($eSubscriptionDistribution)]++;

			}

		}

		$eSubscription['amountWithdrawnReplaced'] = round($eSubscription['amountWithdrawnReplaced'], 2);

	}

	/**
	 * Ce que la fiche nomme sous le montant de la saison, et ce qu'elle laisse à côté de « à venir »,
	 * pour que chaque date annulée ou non servie et chaque livraison déduite se dise une fois :
	 * - `withdrawnNamed`, vrai quand la tuile barre son montant (`amountBefore`, ou une formule
	 *   remplacée qui a perdu des dates) et qu'une ligne a retiré quelque chose ;
	 * - `distributionsNamed`, `distributionsNamedUnserved` et `distributionsNamedDeducted`, les dates
	 *   annulées, les dates non servies et les livraisons déduites écrites sous le montant : celles qui
	 *   ont retiré quelque chose, et avec elles celles du contrat qui n'ont rien retiré, qu'aucune autre
	 *   tuile ne nommerait plus ;
	 * - `distributionsUpcomingCanceled`, `distributionsUpcomingUnserved` et
	 *   `distributionsUpcomingDeducted`, celles que « à venir » nomme
	 *   encore : toutes quand le montant n'en dit rien, ce qui est le cas d'une souscription résiliée
	 *   (`fillWithdrawn()` ne la barre pas), aucune sinon, où elles se liraient comme des dates de
	 *   plus à venir.
	 *
	 * Après `fillWithdrawnReplaced()`.
	 */
	public static function fillWithdrawnNamed(Subscription $eSubscription): void {

		$eSubscription->expects(['amountBefore', 'amountShown', 'amountWithdrawnReplaced', 'distributionsCanceled', 'distributionsUnserved', 'distributionsDeducted', 'distributionsWithdrawn', 'distributionsWithdrawnUnserved', 'distributionsWithdrawnDeducted', 'distributionsCanceledLeft', 'distributionsUnservedLeft', 'distributionsDeductedLeft']);

		$eSubscription['withdrawnNamed'] = (
			($eSubscription['amountBefore'] > $eSubscription['amountShown'] or $eSubscription['amountWithdrawnReplaced'] > 0) and
			($eSubscription['distributionsWithdrawn'] + $eSubscription['distributionsWithdrawnUnserved'] + $eSubscription['distributionsWithdrawnDeducted']) > 0
		);

		if($eSubscription['withdrawnNamed']) {
			$eSubscription['distributionsNamed'] = $eSubscription['distributionsWithdrawn'] + $eSubscription['distributionsCanceledLeft'];
			$eSubscription['distributionsNamedUnserved'] = $eSubscription['distributionsWithdrawnUnserved'] + $eSubscription['distributionsUnservedLeft'];
			$eSubscription['distributionsNamedDeducted'] = $eSubscription['distributionsWithdrawnDeducted'] + $eSubscription['distributionsDeductedLeft'];
			$eSubscription['distributionsUpcomingCanceled'] = 0;
			$eSubscription['distributionsUpcomingUnserved'] = 0;
			$eSubscription['distributionsUpcomingDeducted'] = 0;
		} else {
			$eSubscription['distributionsNamed'] = 0;
			$eSubscription['distributionsNamedUnserved'] = 0;
			$eSubscription['distributionsNamedDeducted'] = 0;
			$eSubscription['distributionsUpcomingCanceled'] = $eSubscription['distributionsCanceled'];
			$eSubscription['distributionsUpcomingUnserved'] = $eSubscription['distributionsUnserved'];
			$eSubscription['distributionsUpcomingDeducted'] = $eSubscription['distributionsDeducted'];
		}

	}

	/**
	 * Le compte où se range une ligne qui a retiré quelque chose du montant, celui de `fillInContract()`
	 * qui la compte : une date qu'aucune vente ne sert plus se dit à part des dates annulées, comme
	 * dans les comptes de la grille (`getCancellationSql()`), et une date annulée après la naissance de
	 * ses ventes reste annulée. Un panier reporté puis déduit se dit à part lui aussi, comme
	 * `fillInContract()` le compte dans `distributionsDeducted` : la déduction est un sort du panier, pas
	 * de la date, et tient quand la date d'accueil est rétablie. Seul celui dont la propre date est
	 * annulée (`deductedCanceled`) se compte avec les dates annulées.
	 */
	private static function getWithdrawnProperty(SubscriptionDistribution $eSubscriptionDistribution): string {

		if($eSubscriptionDistribution['status'] === SubscriptionDistribution::DEDUCTED) {
			return $eSubscriptionDistribution['deductedCanceled'] ? 'distributionsWithdrawn' : 'distributionsWithdrawnDeducted';
		} else if($eSubscriptionDistribution['unserved'] and $eSubscriptionDistribution->isCanceled() === FALSE) {
			return 'distributionsWithdrawnUnserved';
		} else {
			return 'distributionsWithdrawn';
		}

	}

	/**
	 * Les lignes de chacune de ces souscriptions avec ce qu'elles ont perdu, par le calcul de la fiche
	 * (`fillInContract()`, `SubscriptionLib::fillAmounts()`, `fillWithdrawn()`), pour qui doit le dire
	 * ailleurs : la fiche d'une formule qui en remplace une autre, et la carte d'accueil, qui écrit
	 * ainsi le même « de moins » que la fiche. Les souscriptions portent `Subscription::getSelection()`.
	 *
	 * @return array<int, \Collection> par identifiant de souscription
	 */
	private static function getWithdrawnBySubscriptions(\Collection $cSubscription): array {

		$ccSubscriptionDistribution = self::getBySubscriptions($cSubscription);

		self::fillInContractBySubscriptions($cSubscription, $ccSubscriptionDistribution);

		foreach($cSubscription as $eSubscription) {

			SubscriptionLib::fillAmounts($eSubscription, $eSubscription['keptInContract'], $eSubscription['absentInContract']);
			self::fillWithdrawn($eSubscription, $ccSubscriptionDistribution[$eSubscription['id']]);

		}

		return $ccSubscriptionDistribution;

	}

	/**
	 * Ce qu'une date retenue pèse dans le montant d'une souscription : le prix d'une distribution
	 * pour un panier de saison, la somme de ses cases pour une commande par date. Seul son signe
	 * compte : une date à zéro ne pèse rien, quel que soit le mode de règlement qui arrondit le prix
	 * (`SubscriptionPaymentLib::getAmountDistributionPaid()`).
	 */
	private static function getAmountKept(Subscription $eSubscription, SubscriptionDistribution $eSubscriptionDistribution): float {

		$eSubscription->expects(['unitPrice', 'number', 'contract' => ['profile']]);

		if($eSubscription['contract']['profile'] === Contract::SEASON_BASKET) {
			return SubscriptionLib::getAmountDistribution($eSubscription['unitPrice'], $eSubscription['number']);
		}

		return SubscriptionDistributionProductLib::getAmount(new \Collection([$eSubscriptionDistribution['cSubscriptionDistributionProduct']]));

	}

	/**
	 * Ce qu'une absence déduite retirerait au montant d'une saison de paniers, au centime : l'écart
	 * entre le montant d'aujourd'hui et celui d'une distribution facturée de moins, l'un et l'autre
	 * arrondis comme les échéances les arrondissent, ce que `fillWithdrawn()` fait pour une date déjà
	 * perdue. Le prix de la distribution arrondi ne retombe pas sur cet écart : à 4,125 € et 8
	 * paniers, la saison passe de 33,00 € à 28,88 €, soit 4,12 € de moins et non 4,13.
	 *
	 * Pose sur la souscription les montants de `SubscriptionLib::fillAmounts()`.
	 */
	public static function getAmountDeducted(Subscription $eSubscription): float {

		self::fillInContract($eSubscription, self::getBySubscription($eSubscription));
		SubscriptionLib::fillAmounts($eSubscription, $eSubscription['keptInContract'], $eSubscription['absentInContract']);

		$amountShownDeducted = SubscriptionPaymentLib::getAmountPlanned(SubscriptionLib::getAmountByDistributions($eSubscription['amountDistribution'], $eSubscription['billedDistributions'] - 1));

		return SubscriptionLib::getAmountSum($eSubscription['amountShown'], -$amountShownDeducted);

	}

	/**
	 * Les distributions de la fiche de l'adhérent : ses lignes, et chaque date active qui accueille un
	 * de ses paniers sans en porter de ligne, comme l'accueil la montre (`getHome()`). C'est une date du
	 * collectif après la saison, où le producteur a reporté sa livraison, ou une date que l'adhérent
	 * n'a pas retenue. Ces dates naissent sans identifiant et n'ouvrent aucun geste : aucune ligne à
	 * quitter, donc aucune absence à poser. Lit ce que `fillGestures()` a posé.
	 *
	 * S'y rangent aussi, à leur date, les dates perdues de la formule que la souscription remplace
	 * (`fillWithdrawnReplaced()`) : ses échéances ont baissé avec elles.
	 */
	public static function getForMember(Subscription $eSubscription, \Collection $cSubscriptionDistribution): \Collection {

		$distributions = $cSubscriptionDistribution->getColumnCollection('distribution')->getIds();
		$engaged = $eSubscription->isEngaged();

		$cSubscriptionDistributionMember = new \Collection();
		$cSubscriptionDistributionHosted = new \Collection();

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			$cSubscriptionDistributionMember[$eSubscriptionDistribution['id']] = $eSubscriptionDistribution;

			$eDistributionHost = $eSubscriptionDistribution['postponedTo'];

			// Une date que le bureau propose au producteur n'accueille le panier qu'une fois acceptée, et
			// un panier déduit garde sa date d'accueil pour la trace, sans y être servi, comme la ligne
			// sortie du contrat (`SubscriptionDistribution::getDistributionServed()`).
			if(
				$eDistributionHost->empty() or
				$eSubscriptionDistribution->getDistributionServed()->empty() or
				$eDistributionHost['status'] !== Distribution::ACTIVE or
				$eSubscriptionDistribution['postponedToHolderStatus'] !== DistributionHolder::ACTIVE or
				in_array($eDistributionHost['id'], $distributions, TRUE)
			) {
				continue;
			}

			$cSubscriptionDistributionHosted[] = new SubscriptionDistribution([
				'subscription' => $eSubscription,
				'distribution' => $eDistributionHost,
				'status' => SubscriptionDistribution::KEPT,
				'holderStatus' => DistributionHolder::ACTIVE,
				'unserved' => FALSE,
				'postponedTo' => new Distribution(),
				'eSubscriptionDistributionHosted' => $eSubscriptionDistribution,
				'quantityHosted' => $eSubscription['number'],
				'quantity' => $eSubscription['number'],
				'delivered' => ($engaged and $eDistributionHost['shopDate']['deliveryDate'] < \Clock::date()),
				'gesture' => NULL,
				'amountWithdrawn' => 0.0,
				'replaced' => FALSE,
				'lost' => FALSE,
				'shownWithdrawn' => FALSE,
				'moved' => ($eDistributionHost['movedFrom'] !== NULL and self::isAfterSignature($eSubscription, $eDistributionHost['movedAt']))
			]);

		}

		// Ajoutées une fois toutes les lignes posées : une date sans identifiant prend la clé qui suit la
		// plus haute, que la ligne suivante, d'identifiant consécutif, écraserait.
		foreach($cSubscriptionDistributionHosted as $eSubscriptionDistributionHosted) {
			$cSubscriptionDistributionMember[] = $eSubscriptionDistributionHosted;
		}

		foreach($eSubscription['cSubscriptionDistributionReplaced'] as $eSubscriptionDistributionReplaced) {
			$cSubscriptionDistributionMember[] = $eSubscriptionDistributionReplaced;
		}

		return $cSubscriptionDistributionMember->sort(['distribution' => ['shopDate' => ['deliveryDate']]]);

	}

	/**
	 * Pose `absent` sur chaque date : le foyer de ces souscriptions n'y vient pas. Il faut qu'il y ait au
	 * moins une ligne ce jour-là et qu'elles soient toutes des absences, et qu'aucun panier reporté n'y
	 * soit accueilli, puisque le foyer viendrait le chercher. Une date sans ligne n'est pas une absence :
	 * l'adhérent n'y a rien demandé, il peut tenir une permanence.
	 *
	 * Mêmes deux lectures que `getHome()` : les lignes de la date encore dans le contrat, et les
	 * paniers reportés sur la date dont la ligne y est encore.
	 */
	public static function fillAbsent(\Collection $cDistribution, \Collection $cSubscription): void {

		foreach($cDistribution as $eDistribution) {
			$eDistribution['absent'] = FALSE;
		}

		// ⚠️ `find()` et non `filter()`, qui muterait la collection de l'appelant.
		$cSubscriptionEngaged = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription->isEngaged());

		if($cDistribution->empty() or $cSubscriptionEngaged->empty()) {
			return;
		}

		// Une ligne retenue dont la livraison est reportée n'apporte rien à sa date : le foyer y est
		// comme sans ligne, et son panier se compte sur la date d'accueil par la seconde lecture.
		$cSubscriptionDistribution = self::selectInContract(['status', 'distribution'])
			->where('m1.subscription', 'IN', $cSubscriptionEngaged)
			->where('m1.distribution', 'IN', $cDistribution)
			->where('m6.status', DistributionHolder::ACTIVE)
			->getCollection();

		$cSubscriptionDistributionHosted = SubscriptionDistribution::model()
			->select(['postponedTo'])
			->whereSubscription('IN', $cSubscriptionEngaged)
			->wherePostponedTo('IN', $cDistribution)
			->whereStatus('!=', SubscriptionDistribution::DEDUCTED)
			->where(self::getInContractExistsSql())
			->getCollection();

		$statuses = [];

		// Le foyer d'un panier déduit ne vient pas à sa date, comme celui d'une absence, et la date
		// d'accueil ne l'attend plus : la seconde lecture l'écarte.
		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$statuses[$eSubscriptionDistribution['distribution']['id']][] = match($eSubscriptionDistribution['status']) {
				SubscriptionDistribution::KEPT => SubscriptionDistribution::KEPT,
				SubscriptionDistribution::ABSENT, SubscriptionDistribution::DEDUCTED => SubscriptionDistribution::ABSENT
			};
		}

		foreach($cSubscriptionDistributionHosted as $eSubscriptionDistribution) {
			$statuses[$eSubscriptionDistribution['postponedTo']['id']][] = SubscriptionDistribution::KEPT;
		}

		foreach($cDistribution as $eDistribution) {

			$distributionStatuses = $statuses[$eDistribution['id']] ?? [];

			$eDistribution['absent'] = (
				$distributionStatuses !== [] and
				array_unique($distributionStatuses) === [SubscriptionDistribution::ABSENT]
			);

		}

	}

	/**
	 * L'année sur les dates d'une souscription, celle qu'elle retient et celle où son panier est reporté,
	 * hors de l'année en cours (`DistributionLib::fillWithYear()`). La ligne dont le panier est accueilli
	 * partage sa distribution avec le jeu, elle est donc couverte avec lui. Une ligne vide, celle qu'aucun
	 * report n'accueille, n'a pas de date.
	 */
	public static function fillWithYear(\Collection $cSubscriptionDistribution): void {

		$cDistribution = new \Collection();

		foreach($cSubscriptionDistribution->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution->notEmpty(), clone: FALSE) as $eSubscriptionDistribution) {
			$cDistribution[] = $eSubscriptionDistribution['distribution'];
			$cDistribution[] = $eSubscriptionDistribution['postponedTo'];
		}

		DistributionLib::fillWithYear($cDistribution);

	}

	/** `fillHosting()` pour une seule ligne, lue avec tout le jeu de sa souscription. */
	public static function prepareHosting(SubscriptionDistribution $e): void {

		$e->expects(['id', 'subscription']);

		$cSubscriptionDistribution = self::getBySubscription($e['subscription']);

		self::fillHosting($cSubscriptionDistribution);

		$e['distributionsKept'] = $cSubscriptionDistribution[$e['id']]['distributionsKept'];
		$e['eSubscriptionDistributionHosted'] = $cSubscriptionDistribution[$e['id']]['eSubscriptionDistributionHosted'];

	}

	/**
	 * Les dates que le panneau propose pour accueillir un report, celles qu'accepte `acceptHost()`.
	 * `prepareHosting()` a posé les dates que la souscription retient.
	 */
	public static function getHosts(SubscriptionDistribution $e): \Collection {

		$e->expects(['subscription' => ['contract'], 'distributionsKept']);

		return ContractLib::getDistributionsByContract($e['subscription']['contract'])->find(fn(Distribution $eDistribution) => $e->acceptHost($eDistribution));

	}

	/**
	 * L'absence que le bouton « Poser une absence » de la fiche s'apprête à poser, avant que la date
	 * manquée soit choisie : la souscription, les dates que le panneau propose, indexées par
	 * distribution, et celles qui accueillent un report.
	 *
	 * Une date est proposée quand son jeton porte le geste (`fillGestures()`), donc avec le droit, le
	 * délai et l'état du panneau d'un jeton, et, pour un report, quand une autre date peut accueillir
	 * son panier. Les dates d'accueil sont celles d'au moins une date proposée : l'étape
	 * `postponedTo.host` refuse ensuite celle qui ne convient pas à la date choisie, la date quittée
	 * elle-même comprise.
	 *
	 * La souscription arrive avec son compte des absences (`fillAbsencesLeft()`), que l'appelant lit
	 * aussi pour ses phrases : le compter ici le ferait deux fois dans la même requête.
	 */
	public static function getNewAbsent(Subscription $eSubscription): SubscriptionDistribution {

		$cSubscriptionDistribution = self::getBySubscription($eSubscription);

		self::fillGestures($eSubscription, $cSubscriptionDistribution);

		$cDistributionContract = ContractLib::getDistributionsByContract($eSubscription['contract']);
		$postpone = ($eSubscription['contract']['absence'] === Contract::POSTPONE);

		$cSubscriptionDistributionAbsentable = new \Collection();
		$hosts = [];

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			if($eSubscriptionDistribution['gesture'] !== 'absent') {
				continue;
			}

			if($postpone) {

				$cDistributionHost = $cDistributionContract->find(fn(Distribution $eDistribution) => $eSubscriptionDistribution->acceptHost($eDistribution));

				if($cDistributionHost->empty()) {
					continue;
				}

				$hosts = array_merge($hosts, $cDistributionHost->getIds());

			}

			$cSubscriptionDistributionAbsentable[$eSubscriptionDistribution['distribution']['id']] = $eSubscriptionDistribution;

		}

		return new SubscriptionDistribution([
			'subscription' => $eSubscription,
			'distribution' => new Distribution(),
			'postponedTo' => new Distribution(),
			'cSubscriptionDistribution' => $cSubscriptionDistribution,
			'cSubscriptionDistributionAbsentable' => $cSubscriptionDistributionAbsentable,
			'cDistributionContract' => $cDistributionContract,
			'cDistributionHost' => $cDistributionContract->find(fn(Distribution $eDistribution) => in_array($eDistribution['id'], $hosts, TRUE))
		]);

	}

	/**
	 * Ce qui ferme le panneau du bouton quand il n'a aucune date à proposer, du plus général au plus
	 * précis : les absences toutes posées, aucune date à venir encore retenue, des dates qui
	 * accueillent toutes un report, le délai de prévenance qui les a toutes passées, aucune date pour
	 * accueillir un report. `NULL` quand le
	 * panneau propose au moins une date.
	 *
	 * `$absencesLeft` vaut `NULL` quand le contrat ne pose pas de minimum.
	 */
	public static function getNewAbsentRefusal(SubscriptionDistribution $e, ?int $absencesLeft): ?string {

		$e->expects(['cSubscriptionDistribution', 'cSubscriptionDistributionAbsentable']);

		if($absencesLeft === 0) {
			return 'exhausted';
		}

		if($e['cSubscriptionDistributionAbsentable']->notEmpty()) {
			return NULL;
		}

		$cSubscriptionDistributionUpcoming = $e['cSubscriptionDistribution']->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution->acceptAbsent());

		if($cSubscriptionDistributionUpcoming->empty()) {
			return 'none';
		}

		if($cSubscriptionDistributionUpcoming->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['gesture'] === 'hosted')->notEmpty()) {
			return 'hosted';
		}

		if($cSubscriptionDistributionUpcoming->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['gesture'] === 'absent')->empty()) {
			return 'delay';
		}

		return 'host';

	}

	/**
	 * Poser l'absence choisie dans le panneau du bouton : la date postée se juge par `build()` contre
	 * celles que le panneau propose, puis la ligne qu'elle désigne suit le geste d'un jeton, report et
	 * compte des absences compris.
	 *
	 * La page ne juge que le droit : une souscription que `Subscription::acceptAbsent()` refuse depuis
	 * l'ouverture du panneau, annulée par exemple, est refusée ici, sans transaction, et `absent()`
	 * rejuge la ligne sous son propre verrou.
	 */
	public static function absentNew(SubscriptionDistribution $e, array $input): void {

		$fw = new \FailWatch();

		if($e['subscription']->acceptAbsent() === FALSE) {
			SubscriptionDistribution::fail('absent.refused');
		}

		$fw->validate();

		// Un compte épuisé ne propose aucune date (`fillGestures()`) : sans ce refus, `build()`
		// répondrait par la date postée, alors que c'est le compte qui ferme la pose.
		if($e['subscription']->hasAbsencesLeft() === FALSE) {
			SubscriptionDistribution::fail('absent.exhausted', [$e['subscription']['contract'], $e['subscription']['absencesAllowed']]);
		}

		$fw->validate();

		$e->build(['distribution'], $input);

		$fw->validate();

		self::absent($e['cSubscriptionDistributionAbsentable'][$e['distribution']['id']], $input);

	}

	/**
	 * Les ventes de la souscription sur la date de la ligne et sur la date d'accueil de son report,
	 * toutes ensemble pour le refus, puis séparées par date pour le sens de la quantité.
	 *
	 * ⚠️ Les deux parts sont des `find(clone: FALSE)` de la même collection, et non des `find()`, qui
	 * clone chaque élément (`framework/core/Data.php`) : ce que `SaleLib::prepareSubscriptionNumber()`
	 * pose sur l'une doit se lire sur la collection entière, que `SaleLib::updateSubscriptionItems()`
	 * écrit.
	 */
	private static function getSales(SubscriptionDistribution $e, Distribution $eDistributionHost): array {

		$cDistribution = new \Collection([$e['distribution']['id'] => $e['distribution']]);

		if($eDistributionHost->notEmpty()) {
			$cDistribution[$eDistributionHost['id']] = $eDistributionHost;
		}

		$cSale = SaleLib::getBySubscriptionAndDistributions($e['subscription'], $cDistribution);

		$cSaleOrigin = $cSale->find(fn(\selling\Sale $eSale) => $eSale['shopDate']->is($e['distribution']['shopDate']), clone: FALSE);
		$cSaleHost = $cSale->find(fn(\selling\Sale $eSale) => $eSale['shopDate']->is($e['distribution']['shopDate']) === FALSE, clone: FALSE);

		return [$cSale, $cSaleOrigin, $cSaleHost];

	}

	/**
	 * Les dates d'une souscription qui part : lues puis supprimées une par une par leur Lib, comme
	 * `deleteByDistribution()`, et pour la même raison.
	 *
	 * `SubscriptionLib::delete()` l'appelle dans sa transaction.
	 */
	public static function deleteBySubscription(Subscription $eSubscription): void {

		$eSubscription->expects(['id']);

		$cSubscriptionDistribution = SubscriptionDistribution::model()
			->select(['id'])
			->whereSubscription($eSubscription)
			->getCollection();

		SubscriptionDistributionProductLib::deleteBySubscriptionDistributions($cSubscriptionDistribution);

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			self::delete($eSubscriptionDistribution);
		}

	}

	/**
	 * Les dates que le producteur ne tient plus, retirées des brouillons de ses contrats, avec leur
	 * grille : le brouillon devient ce qu'il serait s'il était créé après le retrait. Lues puis
	 * supprimées une par une par leur Lib, comme `deleteBySubscription()`. Rend les brouillons touchés,
	 * dont l'appelant recalcule le montant une fois ses propres écritures faites.
	 *
	 * ⚠️ Les brouillons se verrouillent par identifiant croissant avant la lecture de leurs lignes : la
	 * grille d'un brouillon s'écrit sous le verrou de sa souscription
	 * (`SubscriptionDistributionProductLib::synchronizeBySubscription()`), et une grille postée entre
	 * la suppression des cases et celle de la ligne laisserait des cases sans ligne. L'ordre est celui
	 * de tout le paquet (`DistributionLib::lockAmap()`), contrats puis souscriptions puis lignes, et
	 * l'appelant tient déjà les contrats (`SubscriptionLib::lockContractsByProducer()`).
	 */
	public static function deleteDraftByDistributions(Producer $eProducer, \Collection $cDistribution): \Collection {

		if($cDistribution->empty()) {
			return new \Collection();
		}

		$cSubscription = Subscription::model()
			->select('id')
			->whereContract('IN', new ContractModel()->select('id')->whereProducer($eProducer)->getSql())
			->whereStatus(Subscription::DRAFT)
			->where(new SubscriptionDistributionModel()->whereSubscription(new \Sql('m1.id'))->whereDistribution('IN', $cDistribution)->existsSql())
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection();

		if($cSubscription->empty()) {
			return $cSubscription;
		}

		$cSubscriptionDistribution = SubscriptionDistribution::model()
			->select('id')
			->whereSubscription('IN', $cSubscription)
			->whereDistribution('IN', $cDistribution)
			->option('for-update')
			->getCollection();

		SubscriptionDistributionProductLib::deleteBySubscriptionDistributions($cSubscriptionDistribution);

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			self::delete($eSubscriptionDistribution);
		}

		return $cSubscription;

	}

	/**
	 * La résiliation (R-22) : les dates qui dépassent la dernière distribution prise sortent, les
	 * livrées restent.
	 *
	 * ⚠️ La date se lit sur la boutique et non sur la distribution, qui n'en porte pas : la borne
	 * s'applique donc sur la collection lue, et non dans un `where`. C'est aussi ce qui évite de
	 * joindre deux tables pour une liste qui ne dépasse jamais la saison d'un contrat.
	 */
	public static function deleteAfterBySubscription(Subscription $eSubscription, string $untilAt): void {

		self::deleteBySubscriptionWhen($eSubscription, fn(string $date) => $date > $untilAt);

	}

	/**
	 * Les dates d'avant la première distribution d'une nouvelle formule, qu'elle ne sert pas : celles
	 * qui ont fermé pendant que son brouillon attendait la signature (`SubscriptionRequestLib::sign()`).
	 */
	public static function deleteBeforeBySubscription(Subscription $eSubscription, string $fromAt): void {

		self::deleteBySubscriptionWhen($eSubscription, fn(string $date) => $date < $fromAt);

	}

	/**
	 * ⚠️ La date se lit sur la boutique, voir `deleteAfterBySubscription()`.
	 */
	private static function deleteBySubscriptionWhen(Subscription $eSubscription, \Closure $isOut): void {

		$eSubscription->expects(['id']);

		$cSubscriptionDistribution = SubscriptionDistribution::model()
			->select(['id', 'distribution' => ['shopDate' => ['deliveryDate']]])
			->whereSubscription($eSubscription)
			->getCollection()
			->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $isOut($eSubscriptionDistribution['distribution']['shopDate']['deliveryDate']));

		SubscriptionDistributionProductLib::deleteBySubscriptionDistributions($cSubscriptionDistribution);

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			self::delete($eSubscriptionDistribution);
		}

	}

	/**
	 * Le montant de chaque souscription d'une liste (`SubscriptionLib::fillAmounts()`), sur les dates
	 * encore dans le contrat (`selectInContract()`), en une requête pour toute la liste. C'est le
	 * montant que `fillPeriod()` pose aussi, sans le calendrier ni la grille.
	 *
	 * Une seconde lecture compose le montant des cases des commandes par date sur les mêmes dates
	 * (`orderedInContract`, `getOrderedBySubscriptions()`) : jointes à la première, elles en
	 * multiplieraient les lignes, donc les comptes. Un contrat `SEASON_BASKET` ne la fait pas.
	 */
	public static function fillAmountsBySubscriptions(\Collection $cSubscription): void {

		foreach($cSubscription as $eSubscription) {
			$eSubscription['keptInContract'] = 0;
			$eSubscription['absentInContract'] = 0;
			$eSubscription['orderedInContract'] = 0.0;
		}

		if($cSubscription->notEmpty()) {

			$cSubscriptionDistributionInContract = self::selectInContract([
					'subscription', 'status',
					'total' => new \Sql('COUNT(*)', 'int')
				])
				->whereSubscription('IN', $cSubscription)
				->group([new \Sql('m1.subscription'), new \Sql('m1.status')])
				->getCollection();

			foreach($cSubscriptionDistributionInContract as $eSubscriptionDistribution) {

				$eSubscription = $cSubscription[$eSubscriptionDistribution['subscription']['id']];

				// `match` sans `default` : le statut choisit une clé de propriété, et un état ajouté à
				// l'enum irait grossir l'une des deux sans que rien ne le dise. Un panier déduit reste au
				// contrat par sa date, mais aucun régime ne le facture.
				$property = match($eSubscriptionDistribution['status']) {
					SubscriptionDistribution::KEPT => 'keptInContract',
					SubscriptionDistribution::ABSENT => 'absentInContract',
					SubscriptionDistribution::DEDUCTED => NULL
				};

				if($property !== NULL) {
					$eSubscription[$property] = $eSubscriptionDistribution['total'];
				}

			}

			$cSubscriptionOrderByDate = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription['contract']['profile'] === Contract::ORDER_BY_DATE, clone: FALSE);

			if($cSubscriptionOrderByDate->notEmpty()) {

				$cSubscriptionDistributionOrdered = self::selectInContract(['id', 'subscription'])
					->whereSubscription('IN', $cSubscriptionOrderByDate)
					->where('m1.status', '!=', SubscriptionDistribution::DEDUCTED)
					->getCollection(NULL, NULL, 'id');

				foreach(self::getOrderedBySubscriptions($cSubscriptionOrderByDate, $cSubscriptionDistributionOrdered) as $subscriptionId => $ordered) {
					$cSubscription[$subscriptionId]['orderedInContract'] = $ordered;
				}

			}

		}

		foreach($cSubscription as $eSubscription) {
			SubscriptionLib::fillAmounts($eSubscription, $eSubscription['keptInContract'], $eSubscription['absentInContract']);
		}

	}

	/**
	 * Les dates où chaque souscription d'une liste est servie, posées en `served`, avec ce que chacune
	 * pèse : `[date de livraison => poids]`, rangé par date. C'est sur elles que se calent les échéances
	 * (`SubscriptionPaymentLib::getDueDates()`) et que se forment les périodes de facture
	 * (`ContractLib::getInvoicePeriods()`) : une par date servie à chaque livraison, et au mois, jusqu'à
	 * un panier reporté après la fin du contrat.
	 *
	 * Une ligne est servie là où `getDistributionServed()` la sert : un panier reporté à sa date
	 * d'accueil, un panier retenu à la sienne, une absence sans accueil et un panier déduit nulle part.
	 * Les dates sont celles encore dans le contrat (`selectInContract()`), comme le montant que les
	 * poids partagent.
	 *
	 * Un panier de saison pèse un, une date d'une commande par date pèse la somme de ses cases : ses
	 * dates n'ont pas le même prix. Les cases se somment dans une seconde requête, pour la raison écrite
	 * sur `fillAmountsBySubscriptions()`. La somme y reste exacte sous tous les modes : le poids ne dit
	 * que la part d'une date, et le montant partagé est celui de `SubscriptionLib::fillAmounts()`.
	 */
	public static function fillServedBySubscriptions(\Collection $cSubscription): void {

		$served = [];

		foreach($cSubscription as $eSubscription) {
			$served[$eSubscription['id']] = [];
		}

		if($cSubscription->notEmpty()) {

			$cSubscriptionDistribution = self::selectInContract([
					'id', 'subscription', 'status',
					'holderStatus' => new \Sql('m6.status'),
					'unserved' => new \Sql('FALSE', 'bool'),
					'profile' => new \Sql('m4.profile'),
					'distribution' => ['status', 'shopDate' => ['deliveryDate']],
					'postponedTo' => ['shopDate' => ['deliveryDate']]
				])
				->whereSubscription('IN', $cSubscription)
				->where('m1.status', '!=', SubscriptionDistribution::DEDUCTED)
				->getCollection(NULL, NULL, 'id');

			$ordered = self::selectInContract([
					'id',
					'total' => new \Sql('SUM(m7.number * m7.unitPrice)', 'float')
				])
				->join(SubscriptionDistributionProduct::model(), 'm7.subscriptionDistribution = m1.id')
				->whereSubscription('IN', $cSubscription)
				->where('m1.status', '!=', SubscriptionDistribution::DEDUCTED)
				->group(new \Sql('m1.id'))
				->getCollection()
				->getColumn('total', 'id');

			foreach($cSubscriptionDistribution as $id => $eSubscriptionDistribution) {

				$eDistributionServed = $eSubscriptionDistribution->getDistributionServed();

				if($eDistributionServed->empty()) {
					continue;
				}

				// Une date retenue d'une commande par date peut n'avoir aucune case : la somme groupée ne la
				// rend pas, et elle ne pèse rien.
				$weight = match($eSubscriptionDistribution['profile']) {
					Contract::SEASON_BASKET => 1,
					Contract::ORDER_BY_DATE => array_key_exists($id, $ordered) ? $ordered[$id] : 0.0
				};

				$subscriptionId = $eSubscriptionDistribution['subscription']['id'];
				$date = $eDistributionServed['shopDate']['deliveryDate'];

				// Une date d'accueil reçoit le panier qu'elle sert et ceux qu'on lui reporte.
				if(array_key_exists($date, $served[$subscriptionId]) === FALSE) {
					$served[$subscriptionId][$date] = 0;
				}

				$served[$subscriptionId][$date] += $weight;

			}

		}

		foreach($cSubscription as $eSubscription) {
			ksort($served[$eSubscription['id']]);
			$eSubscription['served'] = $served[$eSubscription['id']];
		}

	}

	/**
	 * Ce que chaque souscription d'une liste a livré, pour la fiche d'un adhérent qui les montre
	 * toutes : `delivered`, en paniers pour une saison et en dates pour une commande par date, et
	 * `deliveredAmount`.
	 *
	 * Le compte est celui des tuiles de la fiche d'une souscription, `countKeptByDeliveryDate()` sur
	 * les dates encore dans le contrat, lu pour toute la liste en une requête et non une par ligne.
	 * Le montant d'un panier de saison est son prix d'une distribution fois les paniers livrés, et
	 * demande donc `fillAmountsBySubscriptions()` avant. Celui d'une commande par date est le montant
	 * de ses cases livrées (`getOrderedBySubscriptions()`), qu'une seconde lecture compose : jointes à
	 * la première, les cases en multiplieraient les lignes, donc les comptes.
	 *
	 * `deliveredCalculationShown` dit si « paniers × prix au centime » retombe sur `deliveredAmount`,
	 * pour la raison écrite sur `SubscriptionLib::fillAmounts()` : 7 × 4,13 € font 28,91 € quand sept
	 * paniers à 4,125 € en valent 28,88.
	 *
	 * Un brouillon n'a rien livré (`countKeptByDeliveryDate()`), et ne se lit pas.
	 */
	public static function fillDeliveredBySubscriptions(\Collection $cSubscription): void {

		foreach($cSubscription as $eSubscription) {
			$eSubscription['delivered'] = 0;
			$eSubscription['deliveredAmount'] = 0.0;
			$eSubscription['deliveredCalculationShown'] = TRUE;
		}

		// Sans clone : les comptes se posent sur les souscriptions de la liste.
		$cSubscriptionEngaged = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription->isEngaged(), clone: FALSE);

		if($cSubscriptionEngaged->empty()) {
			return;
		}

		$cSubscriptionDistribution = self::selectInContract([
				'subscription', 'status',
				'holderStatus' => new \Sql('m6.status'),
				'unserved' => new \Sql('FALSE', 'bool'),
				'distribution' => ['status', 'shopDate' => ['deliveryDate']],
				'postponedTo' => ['status', 'shopDate' => ['deliveryDate']]
			])
			->where('m1.subscription', 'IN', $cSubscriptionEngaged)
			->getCollection();

		// Une souscription engagée peut n'avoir plus aucune date dans le contrat : elle a sa liste, vide.
		$cSubscriptionDistributionBySubscription = [];

		foreach($cSubscriptionEngaged as $eSubscription) {
			$cSubscriptionDistributionBySubscription[$eSubscription['id']] = new \Collection();
		}

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$cSubscriptionDistributionBySubscription[$eSubscriptionDistribution['subscription']['id']][] = $eSubscriptionDistribution;
		}

		foreach($cSubscriptionEngaged as $eSubscription) {

			$counts = self::countKeptByDeliveryDate($eSubscription, $cSubscriptionDistributionBySubscription[$eSubscription['id']]);

			if($eSubscription['contract']['profile'] === Contract::SEASON_BASKET) {
				$eSubscription['delivered'] = $counts['deliveredBaskets'];
				$eSubscription['deliveredAmount'] = round(SubscriptionLib::getAmountByDistributions($eSubscription['amountDistribution'], $counts['deliveredBaskets']), 2);
				$eSubscription['deliveredCalculationShown'] = (round(SubscriptionLib::getAmountByDistributions($eSubscription['amountDistributionShown'], $counts['deliveredBaskets']), 2) === $eSubscription['deliveredAmount']);
			} else {
				$eSubscription['delivered'] = $counts['delivered'];
			}

		}

		$cSubscriptionOrderByDate = $cSubscriptionEngaged->find(fn(Subscription $eSubscription) => $eSubscription['contract']['profile'] === Contract::ORDER_BY_DATE, clone: FALSE);

		if($cSubscriptionOrderByDate->empty()) {
			return;
		}

		$cSubscriptionDistributionDelivered = self::selectInContract(['id', 'subscription'])
			->where('m1.subscription', 'IN', $cSubscriptionOrderByDate)
			->where('m1.status', SubscriptionDistribution::KEPT)
			->where('m5.deliveryDate < '.SubscriptionDistribution::model()->format(\Clock::date()))
			->getCollection(NULL, NULL, 'id');

		foreach(self::getOrderedBySubscriptions($cSubscriptionOrderByDate, $cSubscriptionDistributionDelivered) as $subscriptionId => $ordered) {
			$cSubscription[$subscriptionId]['deliveredAmount'] = round($ordered, 2);
		}

	}

	/**
	 * Le montant des cases de ces lignes, par identifiant de souscription, selon le mode de règlement
	 * de chacune (`SubscriptionDistributionProductLib::getAmountByPaymentMode()`). Une souscription sans case
	 * sur ces lignes n'y figure pas.
	 *
	 * Les cases se lisent et se somment en PHP, et non par `SUM()` sur une jointure : sous
	 * l'échéancier, chaque case s'arrondit seule, comme la ligne de vente qu'elle devient.
	 *
	 * @return array<int, float>
	 */
	private static function getOrderedBySubscriptions(\Collection $cSubscription, \Collection $cSubscriptionDistribution): array {

		$ccSubscriptionDistributionProduct = SubscriptionDistributionProductLib::getBySubscriptionDistributions($cSubscriptionDistribution);

		$ccSubscriptionDistributionProductBySubscription = [];

		foreach($ccSubscriptionDistributionProduct as $subscriptionDistributionId => $cSubscriptionDistributionProduct) {

			$subscriptionId = $cSubscriptionDistribution[$subscriptionDistributionId]['subscription']['id'];

			$ccSubscriptionDistributionProductBySubscription[$subscriptionId] ??= new \Collection();
			$ccSubscriptionDistributionProductBySubscription[$subscriptionId][$subscriptionDistributionId] = $cSubscriptionDistributionProduct;

		}

		$ordered = [];

		foreach($ccSubscriptionDistributionProductBySubscription as $subscriptionId => $ccSubscriptionDistributionProductOfSubscription) {
			$ordered[$subscriptionId] = SubscriptionDistributionProductLib::getAmountByPaymentMode(SubscriptionLib::getPaymentMode($cSubscription[$subscriptionId])[0], $ccSubscriptionDistributionProductOfSubscription);
		}

		return $ordered;

	}

	/**
	 * Une souscription a-t-elle déjà livré quelque chose, au sens des tuiles de sa fiche
	 * (`countKeptByDeliveryDate()`) : en paniers pour une saison, une livraison reportée comprise, et
	 * en dates pour une commande par date. Le compte est celui de `fillDeliveredBySubscriptions()`,
	 * sans le montant, qu'une résiliation n'a pas à chiffrer pour savoir si elle peut tout sortir.
	 */
	public static function hasDeliveredBySubscription(Subscription $eSubscription): bool {

		$eSubscription->expects(['id', 'status', 'contract' => ['profile']]);

		$cSubscriptionDistribution = self::selectInContract([
				'status',
				'holderStatus' => new \Sql('m6.status'),
				'unserved' => new \Sql('FALSE', 'bool'),
				'distribution' => ['status', 'shopDate' => ['deliveryDate']],
				'postponedTo' => ['status', 'shopDate' => ['deliveryDate']]
			])
			->where('m1.subscription', $eSubscription['id'])
			->getCollection();

		$counts = self::countKeptByDeliveryDate($eSubscription, $cSubscriptionDistribution);

		return match($eSubscription['contract']['profile']) {
			Contract::SEASON_BASKET => ($counts['deliveredBaskets'] > 0),
			Contract::ORDER_BY_DATE => ($counts['delivered'] > 0)
		};

	}

	/**
	 * Les dates retenues, les absences et les montants de chaque souscription d'une liste, pour les
	 * chiffres que les cartes et le tableau portent.
	 *
	 * Des requêtes groupées et non une par ligne : un contrat porte autant de souscriptions qu'il a
	 * d'adhérents, et l'écran les affiche toutes. Trois et non une, parce que les dates retenues se
	 * comptent toutes, que le montant ne compte que celles encore dans le contrat
	 * (`selectInContract()`), dont le filtre écarterait les autres du premier compte, et que le reste
	 * se nomme par sa cause, comme dans la grille (`fillPeriod()`) : `distributionsCanceled` pour les
	 * dates annulées, par le collectif ou par le producteur (`selectCanceled()`), `distributionsUnserved`
	 * pour celles qu'aucune vente ne sert plus, `distributionsOutside` pour les autres. Une date annulée
	 * n'est jamais dans le contrat, donc la troisième requête n'a qu'à compter les annulées, rangées par
	 * leur cause (`getCancellationSql()`). Une quatrième compte les paniers déduits dont la date est annulée
	 * (`selectDeductedCanceled()`), que la grille et la fiche comptent avec les dates annulées.
	 */
	public static function fillSubscriptions(\Collection $cSubscription): void {

		foreach($cSubscription as $eSubscription) {
			$eSubscription['kept'] = 0;
			$eSubscription['absent'] = 0;
			$eSubscription['deducted'] = 0;
			$eSubscription['keptCanceled'] = 0;
			$eSubscription['absentCanceled'] = 0;
			$eSubscription['keptUnserved'] = 0;
			$eSubscription['absentUnserved'] = 0;
			$eSubscription['deductedCanceled'] = 0;
		}

		if($cSubscription->notEmpty()) {

			$cSubscriptionDistribution = SubscriptionDistribution::model()
				->select([
					'subscription', 'status',
					'total' => new \Sql('COUNT(*)', 'int')
				])
				->whereSubscription('IN', $cSubscription)
				->group(['subscription', 'status'])
				->getCollection();

			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

				$eSubscription = $cSubscription[$eSubscriptionDistribution['subscription']['id']];

				// `match` sans `default` et non un ternaire : le statut choisit ici une **clé de
				// propriété**, donc un troisième état ajouté à l'enum irait grossir « absent » sans
				// que rien ne le dise.
				$property = match($eSubscriptionDistribution['status']) {
					SubscriptionDistribution::KEPT => 'kept',
					SubscriptionDistribution::ABSENT => 'absent',
					SubscriptionDistribution::DEDUCTED => 'deducted'
				};

				$eSubscription[$property] = $eSubscriptionDistribution['total'];

			}

			self::fillAmountsBySubscriptions($cSubscription);

			$cSubscriptionDistributionCanceled = self::selectCanceled([
					'subscription', 'status',
					'cancellation' => self::getCancellationSql(),
					'total' => new \Sql('COUNT(*)', 'int')
				])
				->where('m1.subscription', 'IN', $cSubscription)
				->group([new \Sql('m1.subscription'), new \Sql('m1.status'), self::getCancellationSql()])
				->getCollection();

			foreach($cSubscriptionDistributionCanceled as $eSubscriptionDistribution) {

				$eSubscription = $cSubscription[$eSubscriptionDistribution['subscription']['id']];

				// Même `match` sans `default` qu'au-dessus, pour la même raison. Un panier déduit se
				// compte par la requête suivante, qui seule sait si sa date est annulée.
				$prefix = match($eSubscriptionDistribution['status']) {
					SubscriptionDistribution::KEPT => 'kept',
					SubscriptionDistribution::ABSENT => 'absent',
					SubscriptionDistribution::DEDUCTED => NULL
				};

				if($prefix !== NULL) {
					$eSubscription[$prefix.($eSubscriptionDistribution['cancellation'] ? 'Canceled' : 'Unserved')] = $eSubscriptionDistribution['total'];
				}

			}

			$cSubscriptionDistributionDeductedCanceled = self::selectDeductedCanceled([
					'subscription',
					'total' => new \Sql('COUNT(*)', 'int')
				])
				->where('m1.subscription', 'IN', $cSubscription)
				->group([new \Sql('m1.subscription')])
				->getCollection();

			foreach($cSubscriptionDistributionDeductedCanceled as $eSubscriptionDistribution) {
				$cSubscription[$eSubscriptionDistribution['subscription']['id']]['deductedCanceled'] = $eSubscriptionDistribution['total'];
			}

		}

		foreach($cSubscription as $eSubscription) {

			$eSubscription['distributionsCanceled'] = SubscriptionLib::getBilledDistributions($eSubscription['contract'], $eSubscription['keptCanceled'], $eSubscription['absentCanceled']) + $eSubscription['deductedCanceled'];
			$eSubscription['distributionsUnserved'] = SubscriptionLib::getBilledDistributions($eSubscription['contract'], $eSubscription['keptUnserved'], $eSubscription['absentUnserved']);
			$eSubscription['distributionsOutside'] = SubscriptionLib::getBilledDistributions(
				$eSubscription['contract'],
				$eSubscription['kept'] - $eSubscription['keptInContract'] - $eSubscription['keptCanceled'] - $eSubscription['keptUnserved'],
				$eSubscription['absent'] - $eSubscription['absentInContract'] - $eSubscription['absentCanceled'] - $eSubscription['absentUnserved']
			);
			$eSubscription['distributionsDeducted'] = $eSubscription['deducted'] - $eSubscription['deductedCanceled'];

		}

	}

	/**
	 * La saison d'un contrat en grille : pour chaque souscription, sa ligne à chaque date, ce qu'elle y
	 * reçoit par report, et son compte de distributions ; pour le contrat, les paniers et le montant de
	 * chaque date.
	 *
	 * Une lecture de toutes les lignes et non le `COUNT` groupé de `fillSubscriptions()` : la grille
	 * montre chaque date, donc chaque ligne. Les chiffres que `fillSubscriptions()` pose se dérivent
	 * des mêmes lignes, sans seconde requête, et `fillAmounts()` reste le seul calcul du montant.
	 *
	 * `distributionsInContract` compte les dates facturées qui sont encore dans le contrat, selon le
	 * même régime d'absence que `billedDistributions`, qui ne compte plus qu'elles : une date que le
	 * collectif a retirée sort du montant, et la grille n'a plus de colonne pour elle. Ces dates sans
	 * colonne se nomment à part, selon leur cause : `distributionsCanceled` pour une date que le
	 * collectif a annulée, `distributionsUnserved` pour une date qu'aucune vente ne sert plus,
	 * `distributionsOutside` pour une date sortie de la période du contrat.
	 *
	 * Les paniers et le montant d'une date sont ceux que la création des ventes servira : la règle des
	 * deux passes (`getTwoPasses()`), soit la ligne retenue à cette date plus l'absence reportée sur
	 * elle, pour toute souscription que `isEngaged()` retient, le même critère que `selectEngaged()`.
	 * Les brouillons en sortent. Une souscription résiliée ou arrivée au terme reste comptée sur
	 * chaque date qu'elle garde : la résiliation retire les lignes postérieures à sa dernière
	 * distribution (`SubscriptionLib::cancel()`), et c'est l'absence de ligne qui l'arrête, non son
	 * statut. Une résiliation au 16/10 posée le 10/10 laisse ainsi un panier dû le 16/10.
	 *
	 * Chaque souscription engagée porte sa part de ces montants (`amountsServed`, par date servie) :
	 * la couverture d'une cagnotte (`WalletLib::fillCoverageByCustomers()`) additionne celles de ses
	 * souscriptions, quand un contrat en réunit de plusieurs cagnottes.
	 *
	 * Sur une commande par date, une ligne ne porte ni quantité ni prix : les paniers d'une date sont
	 * la somme des quantités de ses cases, son montant celui de ses cases selon le mode de règlement
	 * (`SubscriptionDistributionProductLib::getAmountByPaymentMode()`), et
	 * `orderedInContract` reprend ce montant sur les dates encore dans le contrat, pour que
	 * `SubscriptionLib::fillAmounts()` rende la saison que la fiche et la liste rendent.
	 *
	 * Ils se comptent sur les lignes déjà lues plutôt que par une seconde lecture, la grille ayant
	 * besoin de toutes, et le test qui tient la grille les compare à
	 * `getEngagedByProducersAndDistributions()`.
	 *
	 * Chaque souscription porte aussi ses dates livrées (`delivered`), que la roue de sa rangée pèse
	 * pour offrir le changement de produit (`Subscription::acceptUpdateProduct()`) : le compte de la
	 * fiche (`countKeptByDeliveryDate()`), sur les mêmes lignes, toutes celles de la souscription.
	 *
	 * L'onglet Distributions lit encore deux comptes par date, sur la même population : `absents`,
	 * les adhérents absents de la date, et `postponed`, ceux dont le panier y arrive en report, que
	 * l'onglet dit sur ses dates à venir (`fillPeriodCalendar()`). Ce sont des adhérents et non des
	 * paniers : l'onglet dit qui manque et qui s'ajoute. Une absence reportée compte des deux côtés,
	 * absente à sa date et reçue à l'autre.
	 */
	public static function fillPeriod(Contract $eContract): void {

		$eContract->expects(['cSubscription', 'cDistribution', 'absence']);

		$cSubscription = $eContract['cSubscription'];

		$distributionIds = $eContract['cDistribution']->getIds();

		$eContract['baskets'] = array_fill_keys($distributionIds, 0.0);
		$eContract['amounts'] = $eContract['baskets'];
		$eContract['absents'] = array_fill_keys($distributionIds, 0);
		$eContract['postponed'] = $eContract['absents'];

		foreach($cSubscription as $eSubscription) {
			$eSubscription['kept'] = 0;
			$eSubscription['absent'] = 0;
			$eSubscription['deducted'] = 0;
			$eSubscription['keptInContract'] = 0;
			$eSubscription['absentInContract'] = 0;
			$eSubscription['keptCanceled'] = 0;
			$eSubscription['absentCanceled'] = 0;
			$eSubscription['keptUnserved'] = 0;
			$eSubscription['absentUnserved'] = 0;
			$eSubscription['deductedCanceled'] = 0;
			$eSubscription['keptOutside'] = 0;
			$eSubscription['absentOutside'] = 0;
			$eSubscription['cSubscriptionDistribution'] = new \Collection();
			$eSubscription['received'] = array_fill_keys($distributionIds, 0.0);
			$eSubscription['amountsServed'] = array_fill_keys($distributionIds, 0.0);
			$eSubscription['orderedInContract'] = 0.0;
		}

		if($cSubscription->notEmpty()) {

			$cSubscriptionDistribution = SubscriptionDistribution::model()
				->select([
					'id', 'subscription', 'status', 'number',
					'holderStatus' => SubscriptionDistribution::getHolderStatusSql(),
					'unserved' => SubscriptionDistribution::getUnservedSql(0),
					'distribution' => ['status', 'shopDate' => ['deliveryDate']],
					'postponedTo' => ['status', 'shopDate' => ['deliveryDate']],
					'cSubscriptionDistributionProduct' => SubscriptionDistributionProductLib::delegateBySubscriptionDistribution()
				])
				->whereSubscription('IN', $cSubscription)
				->getCollection();

			$cSubscriptionDistributionCanceled = self::selectCanceled(['id', 'cancellation' => self::getCancellationSql()])
				->where('m1.subscription', 'IN', $cSubscription)
				->getCollection(NULL, NULL, 'id');

			$cSubscriptionDistributionDeductedCanceled = self::selectDeductedCanceled(['id'])
				->where('m1.subscription', 'IN', $cSubscription)
				->getCollection(NULL, NULL, 'id');

			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

				$eSubscription = $cSubscription[$eSubscriptionDistribution['subscription']['id']];

				$distributionId = $eSubscriptionDistribution['distribution']['id'];

				// Une date qu'aucune vente ne sert plus garde sa colonne, mais se compte comme une date
				// annulée, ainsi que `selectCanceled()` la désigne.
				$inContract = (
					array_key_exists($distributionId, $eContract['baskets']) and
					$eSubscriptionDistribution['unserved'] === FALSE
				);

				// Une commande par date porte ses quantités et ses prix dans ses cases, une saison de
				// paniers dans sa ligne et dans sa souscription.
				if($eSubscriptionDistribution['cSubscriptionDistributionProduct']->notEmpty()) {

					$eSubscriptionDistribution['quantity'] = 0.0;

					foreach($eSubscriptionDistribution['cSubscriptionDistributionProduct'] as $eSubscriptionDistributionProduct) {
						$eSubscriptionDistribution['quantity'] += $eSubscriptionDistributionProduct['number'];
					}

					$eSubscriptionDistribution['amount'] = SubscriptionDistributionProductLib::getAmountByPaymentMode(SubscriptionLib::getPaymentMode($eSubscription)[0], new \Collection([$eSubscriptionDistribution['cSubscriptionDistributionProduct']]));

				} else {

					$eSubscriptionDistribution['quantity'] = $eSubscriptionDistribution['number'] ?? $eSubscription['number'];

					// Une date sans case d'une commande par date n'a rien commandé, et la souscription n'a
					// pas de prix de la distribution à lui appliquer. Une date d'une saison de paniers vaut ce
					// que le mode de règlement lui fait payer, comme le montant de la saison.
					$eSubscriptionDistribution['amount'] = match($eSubscription['contract']['profile']) {
						Contract::SEASON_BASKET => SubscriptionPaymentLib::getAmountDistributionPaid(SubscriptionLib::getPaymentMode($eSubscription)[0], $eSubscription['unitPrice'], $eSubscriptionDistribution['quantity']),
						Contract::ORDER_BY_DATE => 0.0
					};

				}

				$eSubscription['cSubscriptionDistribution'][$distributionId] = $eSubscriptionDistribution;

				// `match` sans `default` : le statut choisit une clé de propriété, et un état ajouté à
				// l'enum ne doit pas grossir l'un des comptes sans le dire.
				$property = match($eSubscriptionDistribution['status']) {
					SubscriptionDistribution::KEPT => 'kept',
					SubscriptionDistribution::ABSENT => 'absent',
					SubscriptionDistribution::DEDUCTED => 'deducted'
				};

				$eSubscription[$property]++;

				// Un panier déduit n'est facturé par aucun régime ni servi nulle part : il ne compte que
				// pour lui, avec les dates annulées quand la sienne l'est, et sa case de la grille reste
				// celle d'une date sans panier.
				if($property === 'deducted') {

					if($cSubscriptionDistributionDeductedCanceled->offsetExists($eSubscriptionDistribution['id'])) {
						$eSubscription['deductedCanceled']++;
					}

					continue;

				}

				// Une date facturée sans colonne dans la grille l'est parce qu'elle est annulée, par le
				// collectif ou par le producteur, ou parce qu'elle est sortie de la période : la grille dit
				// laquelle des deux.
				if($inContract) {

					$eSubscription[$property.'InContract']++;

					if($eSubscriptionDistribution['cSubscriptionDistributionProduct']->notEmpty()) {
						$eSubscription['orderedInContract'] = SubscriptionLib::getAmountSum($eSubscription['orderedInContract'], $eSubscriptionDistribution['amount']);
					}

					if($property === 'absent' and $eSubscription->isEngaged()) {
						$eContract['absents'][$distributionId]++;
					}

				} else if($cSubscriptionDistributionCanceled->offsetExists($eSubscriptionDistribution['id'])) {
					$eSubscription[$property.($cSubscriptionDistributionCanceled[$eSubscriptionDistribution['id']]['cancellation'] ? 'Canceled' : 'Unserved')]++;
				} else {
					$eSubscription[$property.'Outside']++;
				}

				// Le report d'une absence, comme celui de la livraison du producteur, sert le panier sur
				// la date d'accueil : la ligne retenue d'une livraison reportée garde sa date au contrat,
				// mais pas son panier. Le report d'une ligne sortie du contrat ne sert rien.
				$eDistributionServed = $eSubscriptionDistribution->getDistributionServed();

				// Un panier servi hors de la période n'a pas de colonne où se compter.
				if(
					$eDistributionServed->empty() or
					array_key_exists($eDistributionServed['id'], $eContract['baskets']) === FALSE
				) {
					continue;
				}

				$distributionIdServed = $eDistributionServed['id'];

				if($distributionIdServed !== $distributionId) {
					$eSubscription['received'][$distributionIdServed] += $eSubscriptionDistribution['quantity'];
				}

				if($eSubscription->isEngaged()) {

					if($distributionIdServed !== $distributionId) {
						$eContract['postponed'][$distributionIdServed]++;
					}

					$eContract['baskets'][$distributionIdServed] += $eSubscriptionDistribution['quantity'];
					$eContract['amounts'][$distributionIdServed] = SubscriptionLib::getAmountSum($eContract['amounts'][$distributionIdServed], $eSubscriptionDistribution['amount']);
					$eSubscription['amountsServed'][$distributionIdServed] = SubscriptionLib::getAmountSum($eSubscription['amountsServed'][$distributionIdServed], $eSubscriptionDistribution['amount']);

				}

			}

		}

		foreach($cSubscription as $eSubscription) {

			SubscriptionLib::fillAmounts($eSubscription, $eSubscription['keptInContract'], $eSubscription['absentInContract']);

			$eSubscription['distributionsInContract'] = SubscriptionLib::getBilledDistributions($eContract, $eSubscription['keptInContract'], $eSubscription['absentInContract']);
			$eSubscription['distributionsCanceled'] = SubscriptionLib::getBilledDistributions($eContract, $eSubscription['keptCanceled'], $eSubscription['absentCanceled']) + $eSubscription['deductedCanceled'];
			$eSubscription['distributionsUnserved'] = SubscriptionLib::getBilledDistributions($eContract, $eSubscription['keptUnserved'], $eSubscription['absentUnserved']);
			$eSubscription['distributionsOutside'] = SubscriptionLib::getBilledDistributions($eContract, $eSubscription['keptOutside'], $eSubscription['absentOutside']);
			$eSubscription['distributionsDeducted'] = $eSubscription['deducted'] - $eSubscription['deductedCanceled'];

			$eSubscription['delivered'] = self::countKeptByDeliveryDate($eSubscription, $eSubscription['cSubscriptionDistribution'])['delivered'];

		}

	}

	/**
	 * Les deux onglets Adhérents et Distributions lisent la période mois par mois : la frise, puis le
	 * mois choisi. Tout se dérive de ce que `fillPeriod()` vient de poser, l'année des dates comprise,
	 * qui se dit hors de l'année en cours (`DistributionLib::fillWithYear()`, sans requête).
	 *
	 * Sur le contrat :
	 * - `periodMonths` : chaque mois de la période, `NULL` quand il n'a aucune date, sinon ses paniers
	 *   (la somme des `baskets` de ses dates), son montant (celle des `amounts`) et son état.
	 *   Une commande par date lit le montant : ses paniers additionneraient des produits différents.
	 *   La liste s'arrête au mois de la fin : un mois d'après le contrat ne s'y ajoute pas pour remplir
	 *   les douze colonnes de `util-timeline`, il se lirait comme un mois du contrat sans date ;
	 * - `seasonMonth` : le mois choisi, `NULL` quand le contrat n'a aucune date ;
	 * - `cDistributionMonth` : ses dates ;
	 * - `eDistributionNext` : la prochaine date du contrat, que le mois ne marque que si elle y tombe,
	 *   pour qu'un mois à venir ne présente pas sa première date comme la prochaine ;
	 * - `withYear` : si une date du contrat tombe hors de l'année en cours, ce que suivent les dates
	 *   écrites à côté d'elles (l'arrivée d'un adhérent, le jour où les ventes se créent).
	 *
	 * Le mois demandé n'est retenu que s'il a des dates : la frise ne fait pas un lien d'un mois
	 * vide. Sinon le mois courant ; avant la saison, son premier mois ; après, son dernier.
	 */
	public static function fillPeriodMonth(Contract $eContract, ?string $month): void {

		$eContract->expects(['startAt', 'endAt', 'cDistribution', 'baskets', 'amounts']);

		$today = \Clock::date();
		$current = substr($today, 0, 7);

		$months = [];

		// Un brouillon ouvert sans période n'a ni mois ni date (`Contract::hasPeriod()`) : la frise reste
		// vide, et aucun mois n'est choisi.
		if($eContract->hasPeriod()) {

			for($time = strtotime(substr($eContract['startAt'], 0, 7).'-01'); date('Y-m', $time) <= substr($eContract['endAt'], 0, 7); $time = strtotime('+1 month', $time)) {
				$months[date('Y-m', $time)] = NULL;
			}

		}

		$upcoming = [];

		foreach($eContract['cDistribution'] as $eDistribution) {

			$date = $eDistribution['shopDate']['deliveryDate'];
			$distributionMonth = substr($date, 0, 7);

			if($months[$distributionMonth] === NULL) {
				$months[$distributionMonth] = ['baskets' => 0.0, 'amount' => 0.0];
				$upcoming[$distributionMonth] = 0;
			}

			$months[$distributionMonth]['baskets'] += $eContract['baskets'][$eDistribution['id']];
			$months[$distributionMonth]['amount'] += $eContract['amounts'][$eDistribution['id']];

			if($date >= $today) {
				$upcoming[$distributionMonth]++;
			}

		}

		foreach($months as $monthKey => $monthData) {

			if($monthData === NULL) {
				continue;
			}

			if($monthKey < $current) {
				$state = self::MONTH_DONE;
			} else if($monthKey === $current) {
				$state = ($upcoming[$monthKey] > 0) ? self::MONTH_TODO : self::MONTH_DONE;
			} else {
				$state = self::MONTH_FUTURE;
			}

			$months[$monthKey]['state'] = $state;

		}

		$monthsDated = array_keys(array_filter($months, fn(?array $monthData) => $monthData !== NULL));

		if($monthsDated === []) {
			$selected = NULL;
		} else if($month !== NULL and in_array($month, $monthsDated, TRUE)) {
			$selected = $month;
		} else if($current < $monthsDated[0]) {
			$selected = $monthsDated[0];
		} else if($current > end($monthsDated)) {
			$selected = end($monthsDated);
		} else {
			$selected = $current;
		}

		$eContract['periodMonths'] = $months;
		$eContract['seasonMonth'] = $selected;

		// Avant les deux `find()`, qui clonent chaque date qu'ils retiennent : l'année posée après
		// n'atteindrait pas les copies.
		DistributionLib::fillWithYear($eContract['cDistribution']);

		// De même pour `withdrawn`, que l'onglet Distributions lit sur chaque date : les dates du
		// calendrier sont au contrat, et seul `fillPeriodWithdrawn()` y remet celles qu'il a perdues.
		foreach($eContract['cDistribution'] as $eDistribution) {
			$eDistribution['withdrawn'] = FALSE;
		}

		$eContract['cDistributionMonth'] = $eContract['cDistribution']->find(fn(Distribution $eDistribution) => substr($eDistribution['shopDate']['deliveryDate'], 0, 7) === $selected);
		$eContract['eDistributionNext'] = $eContract['cDistribution']->find(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'] >= $today, limit: 1, default: new Distribution());

		$eContract['withYear'] = $eContract['cDistribution']->find(fn(Distribution $eDistribution) => $eDistribution['withYear'], limit: 1, default: new Distribution())->notEmpty();

	}

	/**
	 * Remet dans la saison de l'onglet Distributions les dates que le contrat a perdues
	 * (`ContractLib::getDistributionsWithdrawnByContract()`), à leur place dans l'ordre des jours :
	 * une date annulée qui disparaît du calendrier laisse le producteur chercher où sont passés ses
	 * paniers (G10-12). Pose `cDistributionSeason`, dont chaque date porte `withdrawn`, et une date
	 * perdue `basketsWithdrawn`, ce qu'elle a retiré aux souscriptions engagées : leurs paniers
	 * retenus pour une saison de paniers, leurs commandes pour une commande par date, dont les
	 * produits ne s'additionnent pas.
	 *
	 * Après `fillPeriodMonth()`, qui pose `withdrawn` sur les dates du contrat, et après
	 * `SaleLib::fillSalesStates()` : une date perdue n'attend aucune vente, et ses adhérents n'ont plus
	 * de conditions de vente à y lire.
	 */
	public static function fillPeriodWithdrawn(Contract $eContract): void {

		$eContract->expects(['profile', 'cDistribution', 'cSubscription']);

		$cDistributionWithdrawn = ContractLib::getDistributionsWithdrawnByContract($eContract);
		DistributionLib::fillWithYear($cDistributionWithdrawn);

		$cSubscriptionEngaged = $eContract['cSubscription']->find(fn(Subscription $eSubscription) => $eSubscription->isEngaged());

		$cSubscriptionDistribution = ($cDistributionWithdrawn->empty() or $cSubscriptionEngaged->empty()) ? new \Collection() : self::selectCanceled(['id', 'subscription', 'distribution', 'number'])
			->where('m1.subscription', 'IN', $cSubscriptionEngaged)
			->where('m1.distribution', 'IN', $cDistributionWithdrawn)
			->where('m1.status', SubscriptionDistribution::KEPT)
			->getCollection();

		$basketsWithdrawn = array_fill_keys($cDistributionWithdrawn->getIds(), 0.0);

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			$basketsWithdrawn[$eSubscriptionDistribution['distribution']['id']] += match($eContract['profile']) {
				Contract::SEASON_BASKET => $eSubscriptionDistribution['number'] ?? $cSubscriptionEngaged[$eSubscriptionDistribution['subscription']['id']]['number'],
				Contract::ORDER_BY_DATE => 1
			};

		}

		$cDistributionSeason = new \Collection();
		$cDistributionSeason->appendCollection($eContract['cDistribution']);

		foreach($cDistributionWithdrawn as $eDistribution) {
			$eDistribution['withdrawn'] = TRUE;
			$eDistribution['basketsWithdrawn'] = $basketsWithdrawn[$eDistribution['id']];
			$cDistributionSeason[$eDistribution['id']] = $eDistribution;
		}

		$eContract['cDistributionSeason'] = $cDistributionSeason->sort(['shopDate' => ['deliveryDate']]);

	}

	/**
	 * Ce que l'onglet Distributions range autour du calendrier de la saison, sur le modèle de l'écran
	 * des distributions du producteur (`DistributionUi::getHeld()`), après `fillPeriodMonth()` qui pose
	 * la prochaine date :
	 * - `eDistributionHeld`, la fiche bornée au contrat : la date choisie (`$date`, que l'adresse porte
	 *   après un clic au calendrier) quand son jour s'ouvre, sinon la prochaine, chez le producteur et
	 *   hors brouillon : un brouillon n'a encore personne à servir ;
	 * - `selected` sur chaque date, vrai pour celle de la fiche, que son jour marque au calendrier ;
	 * - `cDistributionComing`, les `DistributionLib::COMING` dates qui suivent celle de la fiche, ou sans
	 *   fiche les `COMING` prochaines, que les onglets sous le calendrier montrent après elle, perdues
	 *   comprises : rien d'autre ne les nomme au calendrier. Elles se calculent contre la date de la
	 *   fiche : un clic au calendrier rouvre la page sur sa date, qui part de ce jour ;
	 * - `cDistributionDeck`, les fiches des onglets qui s'ouvrent, celle de la date ouverte comprise,
	 *   lues ensemble (`DistributionHolderLib::getHeldDecks()`) ;
	 * - `cDistributionFollowing`, les dates à venir hors la prochaine quand elle a sa fiche, que la liste
	 *   du téléphone montre sous la fiche. Elle se calcule contre la prochaine et non contre la date
	 *   choisie, pour qu'un clic ne déplace pas la liste. `nextHeld` dit si la prochaine en est retirée ;
	 * - `eDistributionSales`, la première d'entre elles encore livrée, dont l'état des ventes se dit une
	 *   fois au-dessus de la liste du téléphone ;
	 * - `heldDeck` sur chaque date, qui dit si son jour ouvre sa fiche. Seule s'ouvre une date que le
	 *   producteur tient encore (`DistributionHolderLib::getHeldDeck()` refuserait les autres), et sur un
	 *   brouillon celle qui a déjà des ventes, les seules qui y aient quelque chose à montrer.
	 */
	public static function fillPeriodCalendar(Contract $eContract, Producer $eProducer, string $side, ?int $date = NULL): void {

		$eContract->expects(['status', 'cDistributionSeason', 'eDistributionNext', 'absents', 'postponed']);

		$today = \Clock::date();
		$producer = ($side === Contract::PRODUCER);
		$draft = ($eContract['status'] === Contract::DRAFT);

		$held = self::fillHeldDeck($eContract, $eProducer, $side);

		// `getHeldDeck()` ne rend une fiche que pour une date de `$held` : savoir si la prochaine en a
		// une se lit donc ici, sans construire une fiche qu'une date choisie remplacerait.
		$nextHeld = (
			$producer and
			$draft === FALSE and
			$eContract['eDistributionNext']->notEmpty() and
			in_array($eContract['eDistributionNext']['id'], $held)
		);

		// La date de l'adresse ne s'ouvre qu'aux conditions de son jour au calendrier, qui y mène : une
		// date périmée ou étrangère au contrat rend la prochaine.
		$dateOpened = (
			$date !== NULL and
			$eContract['cDistributionSeason']->offsetExists($date) and
			$eContract['cDistributionSeason'][$date]['heldDeck']
		);

		if($dateOpened) {
			$openedId = $date;
		} else if($nextHeld) {
			$openedId = $eContract['eDistributionNext']['id'];
		} else {
			$openedId = NULL;
		}

		$eContract['nextHeld'] = $nextHeld;

		foreach($eContract['cDistributionSeason'] as $eDistribution) {
			$eDistribution['selected'] = ($eDistribution['id'] === $openedId);
		}

		$eContract['cDistributionFollowing'] = $eContract['cDistributionSeason']->find(fn(Distribution $eDistribution) => (
			$eDistribution['shopDate']['deliveryDate'] >= $today and
			($nextHeld === FALSE or $eDistribution->is($eContract['eDistributionNext']) === FALSE)
		));

		if($openedId === NULL) {
			$eContract['cDistributionComing'] = $eContract['cDistributionFollowing']->slice(0, min(DistributionLib::COMING, $eContract['cDistributionFollowing']->count()), preserveKeys: TRUE);
		} else {
			// La date ouverte est à venir, donc celles qui la suivent aussi.
			$eContract['cDistributionComing'] = DistributionLib::getComing($eContract['cDistributionSeason'], $eContract['cDistributionSeason'][$openedId]);
		}

		// Les fiches de la date ouverte et des onglets qui s'ouvrent, en une lecture : une fiche par
		// onglet ne doit pas coûter ses lectures à chaque date.
		$deckIds = [];

		if($openedId !== NULL) {
			$deckIds[] = $openedId;
		}

		foreach($eContract['cDistributionComing'] as $eDistribution) {
			if($eDistribution['heldDeck']) {
				$deckIds[] = $eDistribution['id'];
			}
		}

		$eContract['cDistributionDeck'] = DistributionHolderLib::getHeldDecks($eProducer, $deckIds, $eContract);
		$eContract['eDistributionHeld'] = ($openedId === NULL) ? new Distribution() : $eContract['cDistributionDeck'][$openedId];

		$eContract['eDistributionSales'] = $producer
			? $eContract['cDistributionFollowing']->find(fn(Distribution $eDistribution) => $eDistribution['withdrawn'] === FALSE, limit: 1, default: new Distribution())
			: new Distribution();

		$eContract['calendar'] = DistributionLib::getCalendar($eContract['cDistributionSeason']);

	}

	/**
	 * Les dates de la saison sur l'onglet Adhérents d'un contrat qui n'a aucune rangée à montrer, sous
	 * son bloc vide : le calendrier et la liste du téléphone de l'onglet Distributions (`fillPeriodCalendar()`),
	 * sans les fiches qu'aucune date n'y ouvre. La prochaine date est marquée, comme dans la grille, et la
	 * liste part d'elle. Après `fillPeriodMonth()`, qui la pose.
	 */
	public static function fillPeriodDates(Contract $eContract, Producer $eProducer, string $side): void {

		$eContract->expects(['status', 'cDistributionSeason', 'eDistributionNext']);

		$today = \Clock::date();

		self::fillHeldDeck($eContract, $eProducer, $side);

		foreach($eContract['cDistributionSeason'] as $eDistribution) {
			$eDistribution['selected'] = $eDistribution->is($eContract['eDistributionNext']);
		}

		$eContract['cDistributionFollowing'] = $eContract['cDistributionSeason']->find(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'] >= $today);
		$eContract['calendar'] = DistributionLib::getCalendar($eContract['cDistributionSeason']);

	}

	/**
	 * `heldDeck` sur chaque date de la saison, qui dit si son jour ouvre sa fiche, et les dates que le
	 * producteur tient, qu'il rend. Seule s'ouvre une date que le producteur tient encore
	 * (`DistributionHolderLib::getHeldDeck()` refuserait les autres), et sur un brouillon celle qui a
	 * déjà des ventes, les seules qui y aient quelque chose à montrer.
	 *
	 * `getHeldDecks()` relit ces dates pour les fiches, trois requêtes : `getHeldDeck()` l'appelle
	 * seule depuis l'écran de l'AMAP (`index:heldDeck`), qui n'a pas cette lecture à lui passer.
	 */
	private static function fillHeldDeck(Contract $eContract, Producer $eProducer, string $side): array {

		$producer = ($side === Contract::PRODUCER);
		$draft = ($eContract['status'] === Contract::DRAFT);

		$held = $producer ? DistributionHolderLib::getUpcomingByProducer($eProducer)->getIds() : [];

		foreach($eContract['cDistributionSeason'] as $eDistribution) {
			$eDistribution['heldDeck'] = (
				$producer and
				$eDistribution['withdrawn'] === FALSE and
				in_array($eDistribution['id'], $held) and
				($draft === FALSE or $eDistribution['salesCount'] > 0)
			);
		}

		return $held;

	}

	/**
	 * La grille du mois de l'onglet Adhérents, sur le mois que `fillPeriodMonth()` a choisi.
	 *
	 * Les souscriptions se rangent par nom d'adhérent, au collateur, comme l'onglet Règlements
	 * (`WalletLib::getByContracts()`) : la grille se parcourt pour trouver quelqu'un, et l'ordre
	 * d'inscription ne dit rien à qui la lit.
	 *
	 * Sur chaque souscription, `amountMonth` : ce que le mois facture, selon la règle du montant de
	 * la saison (`SubscriptionLib::getBilledDistributions()`) appliquée aux seules dates du mois, de
	 * sorte que les mois d'une souscription s'additionnent en son `amount`. Sur une commande par date,
	 * la somme quantité × prix figé des cases des dates du mois. `NULL` pour un brouillon,
	 * qui n'engage rien, et `amountMonthShown` au centime pour l'écran. Et `joinedAt`, le début d'une
	 * souscription prise en cours de saison.
	 */
	public static function fillSubscriptionsMonth(Contract $eContract): void {

		$eContract->expects(['startAt', 'profile', 'cSubscription', 'cDistributionMonth']);

		$collator = \L::getCollator(TRUE);

		$eContract['cSubscription']->sort(fn(Subscription $e1, Subscription $e2) => (
			$collator->compare($e1['customer']->getName(), $e2['customer']->getName()) ?:
			($e1['id'] <=> $e2['id'])
		));

		foreach($eContract['cSubscription'] as $eSubscription) {

			$eSubscription['joinedAt'] = ($eSubscription['startAt'] > $eContract['startAt']) ? $eSubscription['startAt'] : NULL;

			if($eSubscription->isEngaged() === FALSE) {
				$eSubscription['amountMonth'] = NULL;
				$eSubscription['amountMonthShown'] = NULL;
				continue;
			}

			$counts = [
				SubscriptionDistribution::KEPT => 0,
				SubscriptionDistribution::ABSENT => 0
			];
			$ordered = 0.0;

			foreach($eContract['cDistributionMonth'] as $eDistribution) {

				$eSubscriptionDistribution = $eSubscription['cSubscriptionDistribution']->get($eDistribution['id'], new SubscriptionDistribution());

				if($eSubscriptionDistribution->empty()) {
					continue;
				}

				// Même `match` sans `default` que dans `fillPeriod()` : un état ajouté ne grossit pas
				// l'un des deux comptes sans le dire. Un panier déduit ne se facture pas.
				$status = match($eSubscriptionDistribution['status']) {
					SubscriptionDistribution::KEPT => SubscriptionDistribution::KEPT,
					SubscriptionDistribution::ABSENT => SubscriptionDistribution::ABSENT,
					SubscriptionDistribution::DEDUCTED => NULL
				};

				if($status === NULL) {
					continue;
				}

				$counts[$status]++;
				$ordered = SubscriptionLib::getAmountSum($ordered, $eSubscriptionDistribution['amount']);

			}

			// Une commande par date n'a pas de prix de la distribution : son mois est la somme des
			// cases de ses dates, que `fillPeriod()` a posée sur chaque ligne, comme sa saison est
			// la somme de toutes (`orderedInContract`).
			$eSubscription['amountMonth'] = match($eContract['profile']) {
				Contract::SEASON_BASKET => SubscriptionLib::getAmountByDistributions($eSubscription['amountDistribution'], SubscriptionLib::getBilledDistributions($eContract, $counts[SubscriptionDistribution::KEPT], $counts[SubscriptionDistribution::ABSENT])),
				Contract::ORDER_BY_DATE => $ordered
			};
			$eSubscription['amountMonthShown'] = SubscriptionPaymentLib::getAmountPlanned($eSubscription['amountMonth']);

		}

	}

	/**
	 * La prochaine date retenue de chaque souscription d'une liste, posée sur elle en élément.
	 *
	 * Une requête pour toute la liste et non une par carte, comme `fillSubscriptions()`, dont elle
	 * est la sœur : l'espace client rend autant de cartes que l'adhérent a d'engagements, et le
	 * compte de développement en tient trois là où une saison en tient des dizaines.
	 *
	 * Les dates retenues encore dans le contrat seulement (`selectInContract()`), comme le montant et
	 * les tuiles de la carte : une date annulée ou sortie de la période reste gardée sur la ligne de
	 * l'adhérent, et la carte annonçait sinon pour prochaine une distribution qui n'aura pas lieu. Une
	 * date reportée, qui reste au contrat, n'est pas annoncée non plus : son panier arrive ailleurs.
	 * La jointure sur la boutique, que le filtre pose de toute façon, porte aussi la borne du jour.
	 * Le minimum se prend sur la collection lue, qui ne dépasse jamais les dates d'un adhérent.
	 *
	 * Chaque souscription porte aussi `ePointNext`, le point où se retire le panier de cette prochaine
	 * date, par la règle de la souscription (`Subscription::getPointAmong()`) : la carte qui annonce la
	 * date nomme son lieu, que le bureau a pu changer (décidé le 2026-11-21). Vide sans prochaine date.
	 */
	public static function fillSubscriptionsNextDistribution(\Collection $cSubscription): void {

		foreach($cSubscription as $eSubscription) {
			$eSubscription['eDistributionNext'] = new Distribution();
			$eSubscription['ePointNext'] = new \shop\Point();
		}

		// Un brouillon garde l'élément vide qu'on vient de lui poser : ses dates n'engagent personne,
		// et l'accueil du collectif annoncerait sinon une prochaine distribution à qui n'a rien signé.
		//
		// ⚠️ `find()` et non `filter()`, qui muterait la collection que l'appelant relit ensuite, et
		// hors de la boucle ci-dessus, une `Collection` n'ayant qu'un curseur.
		$cSubscriptionEngaged = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription->isEngaged());

		if($cSubscriptionEngaged->empty()) {
			return;
		}

		$cSubscriptionDistribution = self::selectInContract(['subscription', 'distribution' => ['shopDate' => ['deliveryDate', 'points']]])
			->whereSubscription('IN', $cSubscriptionEngaged)
			->where('m1.status', SubscriptionDistribution::KEPT)
			->where('m6.status', DistributionHolder::ACTIVE)
			->where('m5.deliveryDate', '>=', \Clock::date())
			->getCollection();

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			$eDistribution = $eSubscriptionDistribution['distribution'];

			$eSubscription = $cSubscription[$eSubscriptionDistribution['subscription']['id']];
			$eDistributionNext = $eSubscription['eDistributionNext'];

			if(
				$eDistributionNext->empty() or
				$eDistribution['shopDate']['deliveryDate'] < $eDistributionNext['shopDate']['deliveryDate']
			) {
				$eSubscription['eDistributionNext'] = $eDistribution;
			}

		}

		DistributionLib::fillWithYear($cSubscriptionDistribution->getColumnCollection('distribution'));

		// Sans clone : la règle pose le point sur les souscriptions de l'appelant.
		$cSubscriptionNext = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription['eDistributionNext']->notEmpty(), clone: FALSE);

		DistributionLib::fillPoints($cSubscriptionNext->getColumnCollection('eDistributionNext'));

		foreach($cSubscriptionNext as $eSubscription) {
			$eSubscription['ePointNext'] = $eSubscription->getPointAmong($eSubscription['eDistributionNext']['cPoint']);
		}

	}

	/**
	 * Les deux bouts du jeu retenu de chaque brouillon d'une liste, pour la période que sa carte
	 * annonce.
	 *
	 * La période d'une souscription n'est pas celle de ses dates : `getNew()` fait partir une entrée
	 * en cours de saison du jour de la saisie (R-19, `PRORATA`), et la carte datait alors
	 * l'engagement d'un jour où rien n'est livré. C'est la règle du sous-titre du formulaire, un
	 * écran plus tôt, appliquée là où le lecteur relit ce qu'il a posé.
	 *
	 * Les brouillons seuls, et une requête pour toute la liste, comme ses deux sœurs : une carte
	 * signée montre ce qu'elle a livré et ce qui vient, pas une période.
	 */
	public static function fillSubscriptionsKeptPeriod(\Collection $cSubscription): void {

		foreach($cSubscription as $eSubscription) {
			$eSubscription['keptStartAt'] = NULL;
			$eSubscription['keptEndAt'] = NULL;
		}

		// ⚠️ `find()` et non `filter()`, qui muterait la collection que l'appelant relit ensuite, et
		// hors de la boucle ci-dessus, une `Collection` n'ayant qu'un curseur.
		$cSubscriptionDraft = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription->isEngaged() === FALSE);

		if($cSubscriptionDraft->empty()) {
			return;
		}

		$cSubscriptionDistribution = SubscriptionDistribution::model()
			->select(['subscription', 'distribution' => ['shopDate' => ['deliveryDate']]])
			->whereSubscription('IN', $cSubscriptionDraft)
			->whereStatus(SubscriptionDistribution::KEPT)
			->getCollection();

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			$deliveryDate = $eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'];

			$eSubscription = $cSubscription[$eSubscriptionDistribution['subscription']['id']];

			if($eSubscription['keptStartAt'] === NULL or $deliveryDate < $eSubscription['keptStartAt']) {
				$eSubscription['keptStartAt'] = $deliveryDate;
			}

			if($eSubscription['keptEndAt'] === NULL or $deliveryDate > $eSubscription['keptEndAt']) {
				$eSubscription['keptEndAt'] = $deliveryDate;
			}

		}

	}

	/**
	 * La distribution en tête de la page de l'AMAP de l'adhérent : la date demandée quand le
	 * foyer y a quelque chose, sinon la première à venir, avec ce que chaque souscription y apporte,
	 * la précédente et la suivante. Un élément vide quand rien n'est devant.
	 *
	 * Le jeu des dates vient de deux lectures, celles des ventes (`getTwoPasses()`) : les lignes de la
	 * date encore dans le contrat (`selectInContract()`), retenues ou absentes, et les paniers reportés
	 * sur une date active. Une souscription sans ligne sur une date n'y apporte rien, ce qui est le cas
	 * d'une commande par date que l'adhérent n'a pas remplie ce jour-là. Une absence reste dans la
	 * liste : c'est ce que l'adhérent vient vérifier.
	 *
	 * Le panier reporté s'additionne à la ligne retenue de la même souscription, comme la vente de la
	 * date d'accueil les additionne (R-29) : le foyer lit ce qu'il emporte, une ligne par produit. La
	 * ligne garde les paniers qu'elle accueille (`cSubscriptionDistributionHosted`), qui disent
	 * d'où ils viennent. Les lignes lues à cette date et les paniers qu'elles accueillent disent si le
	 * panier part sur une date antérieure (`advanced`).
	 *
	 * La date se demande par son jour (`?date=AAAA-MM-JJ`) et non par l'identifiant de la
	 * distribution : c'est l'adresse que le foyer lit, partage et retrouve dans son historique.
	 *
	 * La carte est celle de `$eCustomer` : d'une souscription partagée un jeudi sur deux, il ne lit que
	 * les jeudis où il retire le panier (`Subscription::getPickupCustomers()`), avec leurs absences et
	 * leurs reports. Sans adhérent, toutes les dates. Chaque souscription dont il n'est que le second
	 * adhérent porte son titulaire (`eCustomerHolder`).
	 */
	/**
	 * Le titulaire, quand l'écran nomme d'autres adhérents que lui (`$cCustomerNamed`) : la carte
	 * nomme celui qui la lit, la feuille du jeudi ceux qui retirent le panier. Chèques et règlements
	 * portent son nom, que l'écran dit alors. Vide quand il est nommé.
	 */
	public static function getCustomerHolder(Subscription $eSubscription, \Collection $cCustomerNamed): \selling\Customer {

		$eSubscription->expects(['customer']);

		return $cCustomerNamed->offsetExists($eSubscription['customer']['id']) ? new \selling\Customer() : $eSubscription['customer'];

	}

	/**
	 * La carte porte aussi les commandes par date qui se passent encore pour ce jour, à part des
	 * lignes (`cSubscriptionOrder`, sur la distribution et sur chaque point de `cPointHome`), chacune
	 * avec la fermeture de ses commandes (`orderUntil`). Une date où le foyer n'a que cela ne s'ouvre
	 * que demandée : l'accueil et les dates voisines restent ceux des lignes, une date où il n'y a
	 * rien à retirer ne s'annonçant pas d'elle-même (G9-21).
	 *
	 * `$following` demande aussi les dates du foyer qui suivent celle de la carte (`cDistributionFollowing`),
	 * chacune avec ses paniers (`cSubscriptionDistribution`), sans porte.
	 */
	public static function getHome(\Collection $cSubscription, ?string $date, \selling\Customer $eCustomer = new \selling\Customer(), int $following = 0): Distribution {

		// ⚠️ `find()` et non `filter()`, qui muterait la collection que la page relit ensuite.
		$cSubscriptionEngaged = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription->isEngaged());

		if($cSubscriptionEngaged->empty()) {
			return new Distribution();
		}

		// La sélection entière de la souscription : la porte d'absence de chaque ligne pose ses deux
		// questions (`SubscriptionDistribution::assertAbsent()`), qui lisent le contrat, ses règles de
		// retrait et les deux adhérents, et la somme du jour lit le mode de règlement.
		$selection = Subscription::getSelection();
		$selection['product'][] = 'vignette';
		$selection['shopPoint'] = ['name', 'slotStart', 'slotEnd'];

		$cSubscriptionHome = Subscription::model()
			->select($selection)
			->whereId('IN', $cSubscriptionEngaged)
			->getCollection(NULL, NULL, 'id');

		self::fillPickupDates($cSubscriptionHome);
		self::fillAbsencesLeft($cSubscriptionHome);

		foreach($cSubscriptionHome as $eSubscription) {
			$eSubscription['eCustomerHolder'] = $eCustomer->empty() ? new \selling\Customer() : self::getCustomerHolder($eSubscription, new \Collection([$eCustomer['id'] => $eCustomer]));
		}

		$picks = fn(SubscriptionDistribution $eSubscriptionDistribution, Distribution $eDistributionPicked) => (
			$eCustomer->empty() or
			$cSubscriptionHome[$eSubscriptionDistribution['subscription']['id']]->getPickupCustomers($eDistributionPicked['shopDate']['deliveryDate'])->offsetExists($eCustomer['id'])
		);

		$cSubscriptionDistributionDate = self::selectInContract([
				'id', 'subscription', 'status', 'number', 'collectedAt',
				'holderStatus' => new \Sql('m6.status'),
				'unserved' => new \Sql('FALSE', 'bool'),
				'postponedToHolderStatus' => SubscriptionDistribution::getHolderStatusSql('m1.postponedTo'),
				'distribution' => ['status', 'shopDate' => ['deliveryDate']],
				'postponedTo' => ['shopDate' => ['deliveryDate']]
			])
			->where('m1.subscription', 'IN', $cSubscriptionEngaged)
			->getCollection(NULL, NULL, 'id')
			->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $picks($eSubscriptionDistribution, $eSubscriptionDistribution['distribution']), clone: FALSE);

		$cSubscriptionDistributionPostponed = SubscriptionDistribution::model()
			->select([
				'id', 'subscription', 'number',
				'distribution' => ['shopDate' => ['deliveryDate']],
				'postponedTo' => ['shopDate' => ['deliveryDate']]
			])
			->join(Distribution::model(), 'm1.postponedTo = m2.id AND m2.status = '.Distribution::model()->format(Distribution::ACTIVE))
			// La date d'accueil ne sert que si le producteur du contrat la livre, comme la seconde passe
			// des ventes (`getTwoPasses()`).
			->join(Subscription::model(), 'm1.subscription = m3.id')
			->join(Contract::model(), 'm3.contract = m4.id')
			->join(DistributionHolder::model(), 'm5.distribution = m1.postponedTo AND m5.producer = m4.producer AND m5.status = '.DistributionHolder::model()->format(DistributionHolder::ACTIVE))
			->where('m1.subscription', 'IN', $cSubscriptionEngaged)
			// Un panier déduit garde sa date d'accueil pour la trace, sans y être servi, comme celui dont
			// la ligne est sortie du contrat.
			->where('m1.status', '!=', SubscriptionDistribution::DEDUCTED)
			->where(self::getInContractExistsSql())
			->getCollection(NULL, NULL, 'id')
			->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $picks($eSubscriptionDistribution, $eSubscriptionDistribution['postponedTo']), clone: FALSE);

		// Le panier qu'une date annulée a sorti du contrat reste sur la carte jusqu'au jour de cette
		// date : c'est là que le foyer cherche sa prochaine distribution, et il y lit qu'elle n'a pas
		// lieu et ce qu'elle retire de son montant. Passé ce jour, la carte ne remonte plus à elle, ni
		// par ses voisines : la fiche du contrat en garde la trace.
		//
		// La distribution annulée seulement : celle que le producteur ne livre pas a toujours lieu pour
		// les autres contrats du foyer, et l'accueil n'annonce pas une date où il n'a rien à retirer
		// (G9-21, `DistributionHolderCancelTest`).
		$today = \Clock::date();

		$cSubscriptionDistributionCanceled = self::selectCanceled([
				'id', 'subscription',
				'distribution' => ['status', 'shopDate' => ['deliveryDate']]
			])
			->where('m1.subscription', 'IN', $cSubscriptionEngaged)
			->where('m1.status', SubscriptionDistribution::KEPT)
			->where('m2.status', Distribution::CANCELED)
			->getCollection(NULL, NULL, 'id')
			->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => (
				$eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'] >= $today and
				$picks($eSubscriptionDistribution, $eSubscriptionDistribution['distribution'])
			), clone: FALSE);

		// Ce que chacune retire se lit sur la fiche de sa souscription, et non sur le poids de la
		// ligne : la fiche partage le centime entre ses retraits, et ne dit rien d'une date annulée
		// avant la signature (`fillWithdrawn()`), que la carte n'annonce donc pas non plus. `find()`
		// clone les souscriptions, la carte gardant les siennes sans les montants de la fiche.
		$subscriptionsCanceled = $cSubscriptionDistributionCanceled->getColumnCollection('subscription')->getIds();

		$ccSubscriptionDistributionRecord = self::getWithdrawnBySubscriptions(
			$cSubscriptionHome->find(fn(Subscription $eSubscription) => in_array($eSubscription['id'], $subscriptionsCanceled, TRUE))
		);

		$cSubscriptionDistributionWithdrawn = new \Collection();

		foreach($cSubscriptionDistributionCanceled as $eSubscriptionDistribution) {

			$eSubscriptionDistributionRecord = $ccSubscriptionDistributionRecord[$eSubscriptionDistribution['subscription']['id']][$eSubscriptionDistribution['id']];

			if($eSubscriptionDistributionRecord['lost'] === FALSE) {
				continue;
			}

			$eSubscriptionDistribution['amountWithdrawn'] = $eSubscriptionDistributionRecord['amountWithdrawn'];

			$cSubscriptionDistributionWithdrawn[$eSubscriptionDistribution['id']] = $eSubscriptionDistribution;

		}

		$dates = [];

		foreach($cSubscriptionDistributionDate as $eSubscriptionDistribution) {
			$dates[$eSubscriptionDistribution['distribution']['id']] = $eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'];
		}

		foreach($cSubscriptionDistributionWithdrawn as $eSubscriptionDistribution) {
			$dates[$eSubscriptionDistribution['distribution']['id']] = $eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'];
		}

		foreach($cSubscriptionDistributionPostponed as $eSubscriptionDistribution) {
			$dates[$eSubscriptionDistribution['postponedTo']['id']] = $eSubscriptionDistribution['postponedTo']['shopDate']['deliveryDate'];
		}

		// Les dates de chaque commande par date encore modifiable, lues une fois pour tous les contrats :
		// la date demandée et la date rendue s'y cherchent ensuite sans requête.
		$cSubscriptionOrderable = $cSubscriptionHome->find(fn(Subscription $eSubscription) => $eSubscription->acceptUpdateOrder(), clone: FALSE);

		$cContractOrderable = new \Collection();

		foreach($cSubscriptionOrderable as $eSubscription) {
			$cContractOrderable[$eSubscription['contract']['id']] = $eSubscription['contract'];
		}

		$distributionsByContract = ContractLib::getDistributionsByContracts($cContractOrderable);

		foreach($cSubscriptionOrderable as $eSubscription) {
			$eSubscription['cDistributionContract'] = $distributionsByContract[$eSubscription['contract']['id']];
		}

		// Une seule pose pour toutes les dates de ces contrats : `getHomeOrders()` et les fermetures
		// qu'il lit ne font ensuite que lire.
		$cDistributionOrderable = new \Collection();

		foreach($distributionsByContract as $cDistributionContract) {
			foreach($cDistributionContract as $eDistributionContract) {
				$cDistributionOrderable[] = $eDistributionContract;
			}
		}

		self::fillSlotPoints($cDistributionOrderable);

		if($date !== NULL and in_array($date, $dates, TRUE) === FALSE) {

			[$eDistributionOrder] = self::getHomeOrders($cSubscriptionOrderable, $date, $eCustomer);

			if($eDistributionOrder->notEmpty()) {
				$dates[$eDistributionOrder['id']] = $date;
			}

		}

		asort($dates);

		$current = self::getHomeCurrent($dates, $date);

		if($current === NULL) {
			return new Distribution();
		}

		$distributionIds = array_keys($dates);
		$position = array_search($current, $distributionIds, TRUE);

		$eDistribution = Distribution::model()
			->select(['id', 'status', 'slotStart', 'slotEnd', 'shopDate' => ['deliveryDate', 'points']])
			->whereId($current)
			->get();

		// Les paniers se rangent au lieu de la date (`groupHomeByPoint()`), que la carte et le rappel disent.
		DistributionLib::fillPoints(new \Collection([$eDistribution['id'] => $eDistribution]));

		$neighbour = fn(int $position) => isset($distributionIds[$position]) ? new Distribution([
			'id' => $distributionIds[$position],
			'shopDate' => new \shop\Date(['deliveryDate' => $dates[$distributionIds[$position]]])
		]) : new Distribution();

		$eDistribution['eDistributionPrevious'] = $neighbour($position - 1);
		$eDistribution['eDistributionNext'] = $neighbour($position + 1);

		$cSubscriptionDistribution = self::getHomeLines($current, $cSubscriptionHome, $cSubscriptionDistributionDate, $cSubscriptionDistributionPostponed, $cSubscriptionDistributionWithdrawn, doors: TRUE);

		// Les dates qui suivent celle de la carte, que le tableau de bord nomme à côté d'elle (`$following`),
		// lues dans les mêmes lignes que la carte : une absence, un report ou une date annulée s'y disent
		// comme sur la carte de leur jour.
		$eDistribution['cDistributionFollowing'] = new \Collection();

		// Les produits d'une commande par date se lisent en une fois pour la carte et ses suivantes.
		$cSubscriptionDistributionProducts = new \Collection();

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$cSubscriptionDistributionProducts[] = $eSubscriptionDistribution;
		}

		foreach(array_slice($distributionIds, $position + 1, $following) as $distributionFollowing) {

			$cSubscriptionDistributionFollowing = self::getHomeLines($distributionFollowing, $cSubscriptionHome, $cSubscriptionDistributionDate, $cSubscriptionDistributionPostponed, $cSubscriptionDistributionWithdrawn, doors: FALSE);

			foreach($cSubscriptionDistributionFollowing as $eSubscriptionDistribution) {
				$cSubscriptionDistributionProducts[] = $eSubscriptionDistribution;
			}

			// Une date annulée n'a plus que les paniers qu'elle a sortis du contrat.
			$canceled = $cSubscriptionDistributionFollowing->contains(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['withdrawn']);

			$eDistribution['cDistributionFollowing'][$distributionFollowing] = new Distribution([
				'id' => $distributionFollowing,
				'status' => $canceled ? Distribution::CANCELED : Distribution::ACTIVE,
				'shopDate' => new \shop\Date(['deliveryDate' => $dates[$distributionFollowing]]),
				'cSubscriptionDistribution' => $cSubscriptionDistributionFollowing
			]);

		}

		self::fillHomeProducts($cSubscriptionDistributionProducts);

		// Une souscription qui porte déjà une ligne ce jour-là la dit par cette ligne.
		[, $cSubscriptionOrder] = self::getHomeOrders(
			$cSubscriptionOrderable->find(fn(Subscription $eSubscription) => $cSubscriptionDistribution->offsetExists($eSubscription['id']) === FALSE, clone: FALSE),
			$dates[$current],
			$eCustomer
		);

		$cSubscriptionOrder->sort(fn(Subscription $eSubscriptionFirst, Subscription $eSubscriptionSecond) => [
			$eSubscriptionFirst['contract']['producer']['producer']['name'],
			$eSubscriptionFirst['contract']['name']
		] <=> [
			$eSubscriptionSecond['contract']['producer']['producer']['name'],
			$eSubscriptionSecond['contract']['name']
		]);

		$eDistribution['cPointHome'] = self::groupHomeByPoint($eDistribution, $cSubscriptionDistribution, $cSubscriptionOrder);

		// Les portes « Je ne viendrai pas » se lisent sous les bandes de la carte : elles en reprennent
		// l'ordre, point par point.
		$eDistribution['cSubscriptionDistribution'] = new \Collection();
		$eDistribution['cSubscriptionOrder'] = new \Collection();

		foreach($eDistribution['cPointHome'] as $ePoint) {

			foreach($ePoint['cSubscriptionDistribution'] as $eSubscriptionDistribution) {
				$eDistribution['cSubscriptionDistribution'][$eSubscriptionDistribution['subscription']['id']] = $eSubscriptionDistribution;
			}

			foreach($ePoint['cSubscriptionOrder'] as $eSubscription) {
				$eDistribution['cSubscriptionOrder'][$eSubscription['id']] = $eSubscription;
			}

		}

		// Deux contrats d'un même producteur livrent souvent un panier du même nom : ce jour-là, la ligne
		// grise des rangs et chaque porte nomment le contrat, faute de quoi rien ne les distingue.
		$contracts = [];

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$contracts[$eSubscriptionDistribution['subscription']['contract']['id']] = TRUE;
		}

		$eDistribution['severalContracts'] = (count($contracts) > 1);

		self::fillHomeDoors($cSubscriptionDistribution);

		SaleLib::fillHomeDue($eDistribution);
		DistributionContentLib::fillHome($eDistribution);

		$cDistributionDated = $cSubscriptionDistribution->getColumnCollection('postponedTo');
		$cDistributionDated[] = $eDistribution;
		$cDistributionDated[] = $eDistribution['eDistributionPrevious'];
		$cDistributionDated[] = $eDistribution['eDistributionNext'];

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			foreach($eSubscriptionDistribution['cSubscriptionDistributionHosted'] as $eSubscriptionDistributionHosted) {
				$cDistributionDated[] = $eSubscriptionDistributionHosted['distribution'];
			}
		}

		foreach($eDistribution['cDistributionFollowing'] as $eDistributionFollowing) {

			$cDistributionDated[] = $eDistributionFollowing;

			foreach($eDistributionFollowing['cSubscriptionDistribution'] as $eSubscriptionDistribution) {
				$cDistributionDated[] = $eSubscriptionDistribution['postponedTo'];
			}

		}

		DistributionLib::fillWithYear($cDistributionDated);

		return $eDistribution;

	}

	/**
	 * Les paniers du foyer à une date de sa carte, une ligne par souscription, rangés par producteur puis par
	 * panier : la ligne de la date, à laquelle s'ajoute ce qu'un report y fait arriver (`cSubscriptionDistributionHosted`),
	 * ou la ligne qu'une date annulée a sortie du contrat (`withdrawn`). `$doors` pose la porte d'absence de
	 * chaque ligne, que seule la carte ouvre.
	 */
	private static function getHomeLines(int $distribution, \Collection $cSubscriptionHome, \Collection $cSubscriptionDistributionDate, \Collection $cSubscriptionDistributionPostponed, \Collection $cSubscriptionDistributionWithdrawn, bool $doors): \Collection {

		$cSubscriptionDistribution = new \Collection();

		foreach($cSubscriptionDistributionDate as $eSubscriptionDistribution) {

			if($eSubscriptionDistribution['distribution']['id'] !== $distribution) {
				continue;
			}

			$eSubscription = $cSubscriptionHome[$eSubscriptionDistribution['subscription']['id']];

			$eSubscriptionDistribution['subscription'] = $eSubscription;
			// Une livraison reportée garde sa ligne à sa date, que l'accueil dit reportée, et son panier
			// arrive sur la date d'accueil par la seconde lecture.
			$eSubscriptionDistribution['quantity'] = match($eSubscriptionDistribution['status']) {
				SubscriptionDistribution::KEPT => $eSubscriptionDistribution['postponedTo']->empty() ? ($eSubscriptionDistribution['number'] ?? $eSubscription['number']) : 0.0,
				SubscriptionDistribution::ABSENT, SubscriptionDistribution::DEDUCTED => 0.0
			};
			$eSubscriptionDistribution['advanced'] = $eSubscriptionDistribution->isAdvanced();
			$eSubscriptionDistribution['cSubscriptionDistributionHosted'] = new \Collection();
			$eSubscriptionDistribution['withdrawn'] = FALSE;
			// Même règle que les jetons de la fiche (`fillGestures()`) : sans place au compte des absences,
			// la porte ne mènerait qu'au refus.
			$eSubscriptionDistribution['absentDoor'] = ($doors and $eSubscription->hasAbsencesLeft() and $eSubscriptionDistribution->assertAbsent());

			$cSubscriptionDistribution[$eSubscription['id']] = $eSubscriptionDistribution;

		}

		foreach($cSubscriptionDistributionPostponed as $eSubscriptionDistributionPostponed) {

			if($eSubscriptionDistributionPostponed['postponedTo']['id'] !== $distribution) {
				continue;
			}

			$eSubscription = $cSubscriptionHome[$eSubscriptionDistributionPostponed['subscription']['id']];
			$number = $eSubscriptionDistributionPostponed['number'] ?? $eSubscription['number'];

			$eSubscriptionDistributionPostponed['quantity'] = $number;
			$eSubscriptionDistributionPostponed['advanced'] = $eSubscriptionDistributionPostponed->isAdvanced();

			if($cSubscriptionDistribution->offsetExists($eSubscription['id'])) {
				$cSubscriptionDistribution[$eSubscription['id']]['quantity'] += $number;
			} else {
				$cSubscriptionDistribution[$eSubscription['id']] = new SubscriptionDistribution([
					'subscription' => $eSubscription,
					'status' => SubscriptionDistribution::KEPT,
					'postponedTo' => new Distribution(),
					'quantity' => $number,
					'cSubscriptionDistributionHosted' => new \Collection(),
					'withdrawn' => FALSE,
					// Un panier reporté sur une date que la souscription ne retient pas : aucune ligne
					// à quitter, donc aucune absence à poser.
					'absentDoor' => FALSE
				]);
			}

			$cSubscriptionDistribution[$eSubscription['id']]['cSubscriptionDistributionHosted'][] = $eSubscriptionDistributionPostponed;

		}

		// Une ligne retirée ne partage sa souscription avec aucune des deux lectures : elle n'est plus
		// dans le contrat, et aucun panier ne se reporte sur une date ou une livraison annulée.
		foreach($cSubscriptionDistributionWithdrawn as $eSubscriptionDistribution) {

			if($eSubscriptionDistribution['distribution']['id'] !== $distribution) {
				continue;
			}

			$eSubscription = $cSubscriptionHome[$eSubscriptionDistribution['subscription']['id']];

			$eSubscriptionDistribution['subscription'] = $eSubscription;
			$eSubscriptionDistribution['status'] = SubscriptionDistribution::KEPT;
			$eSubscriptionDistribution['postponedTo'] = new Distribution();
			$eSubscriptionDistribution['quantity'] = 0.0;
			$eSubscriptionDistribution['cSubscriptionDistributionHosted'] = new \Collection();
			$eSubscriptionDistribution['withdrawn'] = TRUE;
			$eSubscriptionDistribution['absentDoor'] = FALSE;

			$cSubscriptionDistribution[$eSubscription['id']] = $eSubscriptionDistribution;

		}

		// Une commande par date n'a pas de formule : elle se range au nom de son contrat.
		$name = fn(Subscription $eSubscription) => match($eSubscription['contract']['profile']) {
			Contract::SEASON_BASKET => $eSubscription['product']['name'],
			Contract::ORDER_BY_DATE => $eSubscription['contract']['name']
		};

		$cSubscriptionDistribution->sort(fn(SubscriptionDistribution $eSubscriptionDistributionFirst, SubscriptionDistribution $eSubscriptionDistributionSecond) => [
			$eSubscriptionDistributionFirst['subscription']['contract']['producer']['producer']['name'],
			$name($eSubscriptionDistributionFirst['subscription'])
		] <=> [
			$eSubscriptionDistributionSecond['subscription']['contract']['producer']['producer']['name'],
			$name($eSubscriptionDistributionSecond['subscription'])
		]);

		return $cSubscriptionDistribution;

	}

	/**
	 * Le panneau d'absence nomme la formule quittée quand l'adhérent reçoit ce jour-là une autre
	 * formule du même contrat, que le producteur peut lui avoir souscrite (R-18) : le contrat ne dit
	 * plus alors laquelle. `formulaShared` le dit sur la ligne.
	 */
	public static function fillFormulaShared(SubscriptionDistribution $eSubscriptionDistribution): void {

		$eSubscription = $eSubscriptionDistribution['subscription'];

		// Un brouillon, celui d'un changement de formule en attente de signature, porte déjà ses lignes
		// mais ne livre rien ; une souscription annulée livre encore jusqu'à sa fin.
		$mSubscription = new SubscriptionModel()
			->select('id')
			->whereContract($eSubscription['contract'])
			->whereCustomer($eSubscription['customer'])
			->whereStatus('!=', Subscription::DRAFT)
			->whereId('!=', $eSubscription);

		$eSubscriptionDistribution['formulaShared'] = SubscriptionDistribution::model()
			->whereDistribution($eSubscriptionDistribution['distribution'])
			->whereSubscription('IN', $mSubscription->getSql())
			->exists();

	}

	/**
	 * Les portes « Je ne viendrai pas » se distinguent par leur contrat, et deux souscriptions d'un même
	 * contrat, que le producteur peut inscrire chacune sur sa formule, par leur produit en plus :
	 * `absentDoorShared` le dit sur chaque ligne.
	 */
	public static function fillHomeDoors(\Collection $cSubscriptionDistribution): void {

		$contractsWithDoor = [];

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			if($eSubscriptionDistribution['absentDoor']) {
				$contractsWithDoor[] = $eSubscriptionDistribution['subscription']['contract']['id'];
			}
		}

		$doorsByContract = array_count_values($contractsWithDoor);

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$eSubscriptionDistribution['absentDoorShared'] = (
				$eSubscriptionDistribution['absentDoor'] and
				$doorsByContract[$eSubscriptionDistribution['subscription']['contract']['id']] > 1
			);
		}

	}

	/**
	 * Les points de retrait de la carte d'accueil, triés par nom, chacun portant en
	 * `cSubscriptionDistribution` les paniers des souscriptions qui y sont retirées, dans l'ordre de la
	 * carte, et en `cSubscriptionOrder` les commandes qui s'y passent encore. Chaque panier se range au
	 * lieu de la date (`Subscription::getPointAmong()`), et un foyer qui retire deux contrats à deux
	 * points, sur une date d'avant le 2026-11-21 qui les porte tous deux, lit chaque panier sous le sien.
	 */
	private static function groupHomeByPoint(Distribution $eDistribution, \Collection $cSubscriptionDistribution, \Collection $cSubscriptionOrder): \Collection {

		$cPoint = new \Collection();

		// Un point neuf plutôt que celui de la souscription, que ses paniers porteraient alors en boucle.
		$point = function(\shop\Point $ePoint) use ($cPoint): \shop\Point {

			if($cPoint->offsetExists($ePoint['id']) === FALSE) {
				$cPoint[$ePoint['id']] = new \shop\Point($ePoint->extracts(['id', 'name', 'slotStart', 'slotEnd']) + [
					'cSubscriptionDistribution' => new \Collection(),
					'cSubscriptionOrder' => new \Collection()
				]);
			}

			return $cPoint[$ePoint['id']];

		};

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$point($eSubscriptionDistribution['subscription']->getPointAmong($eDistribution['cPoint']))['cSubscriptionDistribution'][] = $eSubscriptionDistribution;
		}

		foreach($cSubscriptionOrder as $eSubscription) {
			$point($eSubscription->getPointAmong($eDistribution['cPoint']))['cSubscriptionOrder'][] = $eSubscription;
		}

		$collator = \L::getCollator(TRUE);

		$cPoint->sort(fn(\shop\Point $ePointFirst, \shop\Point $ePointSecond) => (
			$collator->compare($ePointFirst['name'], $ePointSecond['name']) ?:
			($ePointFirst['id'] <=> $ePointSecond['id'])
		));

		return $cPoint;

	}

	/**
	 * La distribution de `$date` où l'une de ces commandes par date se passe encore, et celles qui s'y
	 * passent, chacune avec la fermeture de ses commandes (`orderUntil`). Une date s'ouvre à une
	 * souscription comme sa grille la lui ouvre (`SubscriptionDistributionProductLib::prepareOrder()`) :
	 * au contrat et dans sa période, ni passée, ni en préparation, ni fermée
	 * (`SubscriptionDistributionProductLib::getClosed()`), avec une fermeture à annoncer, et quand son
	 * producteur la livre.
	 *
	 * Seul le titulaire écrit la grille (`Subscription::canWrite()`) : la commande d'une souscription
	 * partagée ne se propose qu'à lui, quel que soit celui des deux qui retire ce jour-là (décidé le
	 * 2026-11-12). La règle se lit sur `$eCustomer` et non sur le compte connecté, un envoi sans session
	 * devant la relire.
	 *
	 * La date ne se cherche que parmi celles du contrat de chaque souscription
	 * (`cDistributionContract`) : celle d'une autre AMAP, ou d'un contrat que le foyer n'a pas, ne
	 * désigne rien.
	 *
	 * @return array{0: Distribution, 1: \Collection}
	 */
	private static function getHomeOrders(\Collection $cSubscriptionOrderable, string $date, \selling\Customer $eCustomer): array {

		$eDistributionOrder = new Distribution();
		$cSubscriptionOrder = new \Collection();

		foreach($cSubscriptionOrderable as $eSubscription) {

			$eDistribution = SubscriptionLib::getRemaining($eSubscription)->find(fn(Distribution $eDistribution) => (
				$eDistribution['shopDate']['deliveryDate'] === $date and
				$eDistribution['holderStatus'] === DistributionHolder::ACTIVE
			), limit: 1, default: new Distribution());

			if(
				$eDistribution->empty() or
				($eCustomer->notEmpty() and $eSubscription['customer']->is($eCustomer) === FALSE) or
				SubscriptionDistributionProductLib::getClosed($eSubscription, new \Collection([$eDistribution])) !== []
			) {
				continue;
			}

			$orderUntil = SubscriptionDistributionProductLib::getOrderUntil($eSubscription['contract'], $eDistribution);

			if($orderUntil === NULL) {
				continue;
			}

			$eSubscription['orderUntil'] = $orderUntil;

			$eDistributionOrder = $eDistribution;
			$cSubscriptionOrder[$eSubscription['id']] = $eSubscription;

		}

		return [$eDistributionOrder, $cSubscriptionOrder];

	}

	/**
	 * Les produits qu'une commande par date apporte à la date d'accueil, une ligne par case, en
	 * `cSubscriptionDistributionProduct` sur chaque ligne : vide pour une saison de paniers, que sa
	 * formule décrit. Une requête pour toutes les lignes de la date, la vignette descendant avec le
	 * produit comme pour la formule.
	 */
	private static function fillHomeProducts(\Collection $cSubscriptionDistribution): void {

		$cSubscriptionDistributionOrder = $cSubscriptionDistribution->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['subscription']['contract']['profile'] === Contract::ORDER_BY_DATE);

		$cSubscriptionDistributionProduct = $cSubscriptionDistributionOrder->empty() ? new \Collection() : SubscriptionDistributionProduct::model()
			->select([
				'subscriptionDistribution',
				'product' => ['name', 'vignette', 'profile'],
				'number'
			])
			->whereSubscriptionDistribution('IN', $cSubscriptionDistributionOrder)
			->sort('id')
			->getCollection();

		// Le panier reporté, qui naît sans identifiant, n'existe que sur une saison de paniers : chaque
		// ligne d'une commande par date a donc le sien.
		$cellsBySubscriptionDistribution = array_fill_keys($cSubscriptionDistributionOrder->getIds(), []);

		foreach($cSubscriptionDistributionProduct as $eSubscriptionDistributionProduct) {
			$cellsBySubscriptionDistribution[$eSubscriptionDistributionProduct['subscriptionDistribution']['id']][] = $eSubscriptionDistributionProduct;
		}

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$eSubscriptionDistribution['cSubscriptionDistributionProduct'] = match($eSubscriptionDistribution['subscription']['contract']['profile']) {
				Contract::SEASON_BASKET => new \Collection(),
				Contract::ORDER_BY_DATE => new \Collection($cellsBySubscriptionDistribution[$eSubscriptionDistribution['id']])
			};
		}

	}

	/**
	 * La date à afficher parmi celles du foyer, triées : la demandée si elle en est, sinon la première
	 * à venir. Une date demandée hors du foyer ne se refuse pas, c'est une adresse restée ouverte
	 * pendant qu'une date sortait du contrat.
	 */
	private static function getHomeCurrent(array $dates, ?string $date): ?int {

		// Une AMAP n'a qu'une boutique, et une date de boutique qu'une distribution : la date de
		// l'adresse en désigne donc une seule parmi celles du foyer.
		$distribution = ($date === NULL) ? FALSE : array_search($date, $dates, TRUE);

		if($distribution !== FALSE) {
			return $distribution;
		}

		foreach($dates as $distributionId => $date) {

			if($date >= \Clock::date()) {
				return $distributionId;
			}

		}

		return NULL;

	}

	/**
	 * Les dates retenues d'une souscription, de part et d'autre d'aujourd'hui : ce qui a été livré et
	 * ce qui reste à venir.
	 *
	 * Le compte se fait sur les lignes que l'écran a déjà lues et non dans une requête à lui : elles
	 * portent leur état et leur date de livraison, et deux `COUNT` ne rendraient rien de plus. Ce qui
	 * justifie sa place ici, c'est que la règle est du module : une date passée compte comme livrée,
	 * une absence ne compte ni d'un côté ni de l'autre.
	 *
	 * ⚠️ Un brouillon n'a rien de livré, quelle que soit la date de ses lignes : il n'engendre aucune
	 * vente, donc aucune livraison. La règle est posée ici, où le compte se calcule, et non chez ses
	 * deux appelants, dont l'un décide si la formule peut encore changer
	 * (`Subscription::acceptUpdateProduct()`) et l'autre ce que la fiche affiche.
	 *
	 * Les paniers se comptent à part des dates : une absence reportée retire un panier à la date
	 * quittée et l'ajoute à sa date d'accueil, qui en porte alors plusieurs.
	 * Une annulation se rétablit, elle garde donc le report pointé sur sa date : un report ne porte de
	 * panier que vers une date active.
	 */
	public static function countKeptByDeliveryDate(Subscription $eSubscription, \Collection $cSubscriptionDistribution): array {

		$counts = [
			'delivered' => 0,
			'upcoming' => 0,
			'deliveredBaskets' => 0,
			'upcomingBaskets' => 0
		];

		$engaged = $eSubscription->isEngaged();
		$today = \Clock::date();

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			// Une date sortie du contrat n'est ni livrée ni à venir, quelle qu'en soit la cause : le
			// producteur a annulé sa livraison, le collectif la distribution, ou aucune vente ne la sert
			// plus. C'est la règle du montant (`isWithdrawn()`), et la garde de la formule, qui passe
			// toutes les lignes de la souscription, ne doit pas tenir pour livrée une date qui n'a rien
			// servi.
			if($eSubscriptionDistribution->isWithdrawn()) {
				continue;
			}

			// Un panier déduit n'est ni livré ni à venir, même quand la date qui devait l'accueillir est
			// rétablie : il garde sa date d'accueil pour la trace.
			if($eSubscriptionDistribution['status'] === SubscriptionDistribution::DEDUCTED) {
				continue;
			}

			if($eSubscriptionDistribution['status'] === SubscriptionDistribution::KEPT) {

				$deliveryDate = $eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'];

				$counts[($engaged and $deliveryDate < $today) ? 'delivered' : 'upcoming']++;

			}

			// La date retenue d'une livraison reportée reste comptée, son panier part sur la date
			// d'accueil, comme celui d'une absence reportée.
			if($eSubscriptionDistribution['postponedTo']->notEmpty()) {

				if($eSubscriptionDistribution['postponedTo']['status'] !== Distribution::ACTIVE) {
					continue;
				}

				$deliveryDate = $eSubscriptionDistribution['postponedTo']['shopDate']['deliveryDate'];

			} else if($eSubscriptionDistribution['status'] === SubscriptionDistribution::ABSENT) {
				continue;
			}

			$counts[($engaged and $deliveryDate < $today) ? 'deliveredBaskets' : 'upcomingBaskets']++;

		}

		return $counts;

	}

	/** Les dates engagées d'une souscription, comptées par état, pour les chiffres de l'écran. */
	public static function countBySubscription(Subscription $eSubscription): array {
		return self::countBySubscriptions(new \Collection([$eSubscription['id'] => $eSubscription]))[$eSubscription['id']];
	}

	/**
	 * Les dates retenues d'une souscription à partir de ce jour, celles qu'un brouillon engage en se
	 * signant (`SubscriptionLib::getSignedFrom()`).
	 */
	public static function countKeptFrom(Subscription $eSubscription, string $date): int {

		return SubscriptionDistribution::model()
			->join(new DistributionModel(), 'm1.distribution = m2.id')
			->join(new \shop\DateModel(), 'm2.shopDate = m3.id')
			->where('m1.subscription', $eSubscription)
			->where('m1.status', SubscriptionDistribution::KEPT)
			->where('m3.deliveryDate', '>=', $date)
			->count();

	}

	/**
	 * Les dates engagées de chaque souscription d'une liste, comptées par état, en une requête et
	 * indexées par souscription. Une souscription sans date a ses trois comptes à zéro.
	 */
	public static function countBySubscriptions(\Collection $cSubscription): array {

		$counts = [];

		foreach($cSubscription as $eSubscription) {
			$counts[$eSubscription['id']] = [
				SubscriptionDistribution::KEPT => 0,
				SubscriptionDistribution::ABSENT => 0,
				SubscriptionDistribution::DEDUCTED => 0
			];
		}

		if($cSubscription->empty()) {
			return $counts;
		}

		$cSubscriptionDistribution = SubscriptionDistribution::model()
			->select([
				'subscription', 'status',
				'total' => new \Sql('COUNT(*)', 'int')
			])
			->whereSubscription('IN', $cSubscription)
			->group(['subscription', 'status'])
			->getCollection();

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			// Le `match` ne traduit rien, il refuse : le statut sert ici de **clé de tableau**, et une
			// écriture directe ferait entrer un troisième état de l'enum dans le résultat sans que rien
			// ne le signale, l'écran affichant alors des chiffres qui ne s'additionnent plus. Même
			// raison qu'au `match` de `fillSubscriptions()`, qui choisit une clé de propriété.
			$status = match($eSubscriptionDistribution['status']) {
				SubscriptionDistribution::KEPT => SubscriptionDistribution::KEPT,
				SubscriptionDistribution::ABSENT => SubscriptionDistribution::ABSENT,
				SubscriptionDistribution::DEDUCTED => SubscriptionDistribution::DEDUCTED
			};

			$counts[$eSubscriptionDistribution['subscription']['id']][$status] = $eSubscriptionDistribution['total'];

		}

		return $counts;

	}

	/**
	 * Le compte des absences de chaque souscription d'une liste, sur le total signé
	 * (`absencesAllowed`) et ce qu'il en reste à poser (`absencesLeft`), lu comme la fiche le lit
	 * (`SubscriptionLib::getAbsencesLeft()`), en une requête pour toute la liste.
	 */
	public static function fillAbsencesLeft(\Collection $cSubscription): void {

		$counts = self::countBySubscriptions($cSubscription);

		foreach($cSubscription as $eSubscription) {

			$countsSubscription = $counts[$eSubscription['id']];

			$eSubscription['absencesAllowed'] = SubscriptionLib::getAbsencesAllowed($eSubscription['contract'], $eSubscription['absencesSigned'], $countsSubscription[SubscriptionDistribution::KEPT] + $countsSubscription[SubscriptionDistribution::ABSENT] + $countsSubscription[SubscriptionDistribution::DEDUCTED]);
			$eSubscription['absencesLeft'] = SubscriptionLib::getAbsencesLeft($eSubscription, $countsSubscription);

		}

	}

	/**
	 * Les jours, à partir de `$from`, où l'adhérent vient prendre le panier de cette souscription : les
	 * dates encore au contrat que son producteur livre lui-même, où l'adhérent n'est pas absent et dont
	 * le panier n'est pas reporté ailleurs. Rangés dans l'ordre.
	 *
	 * @return string[]
	 */
	public static function getKeptDaysBySubscription(Subscription $eSubscription, string $from): array {

		return self::selectInContract(['day' => new \Sql('m5.deliveryDate')])
			->where('m1.subscription', $eSubscription)
			->where('m1.status', SubscriptionDistribution::KEPT)
			->where('m1.postponedTo IS NULL')
			->where('m2.status', Distribution::ACTIVE)
			->where('m6.status', DistributionHolder::ACTIVE)
			->where('m5.deliveryDate', '>=', $from)
			->sort(new \Sql('m5.deliveryDate ASC'))
			->getCollection()
			->getColumn('day');

	}

	/**
	 * Vrai quand une souscription signée ou résiliée de ce contrat, la résiliation sur demande comprise,
	 * porte une absence, ce qui fige le régime d'absence du contrat (`Contract::absence.locked`). Un
	 * contrat n'a qu'un régime, que suit le montant de chacune de ses souscriptions, closes comprises
	 * (`SubscriptionPaymentLib::recalculateByContract()`) : en changer facturerait ou déduirait après
	 * coup une absence posée sous l'autre règle. Une souscription close ne choisit plus ses dates, son
	 * absence ne s'annule donc plus, et le régime reste figé jusqu'à la fin du contrat. Une ligne déduite
	 * ne compte pas : aucun régime ne la facture.
	 */
	public static function hasAbsenceByContract(Contract $eContract): bool {

		return SubscriptionDistribution::model()
			->join(Subscription::model(), 'm1.subscription = m2.id')
			->where('m2.contract', $eContract)
			->where('m2.status', '!=', Subscription::DRAFT)
			->where('m1.status', SubscriptionDistribution::ABSENT)
			->exists();

	}

	/**
	 * Les dates d'une souscription encore dans le contrat (`selectInContract()`), marquées sur les
	 * lignes que l'écran a déjà lues, et les autres comptées sur la souscription par leur cause, comme
	 * la grille de la saison les compte (`fillPeriod()`).
	 *
	 * `keptInContract` et `absentInContract` sont ce que le montant facture
	 * (`SubscriptionLib::fillAmounts()`) et ce que les tuiles de la fiche affichent.
	 * `distributionsCanceled`, `distributionsUnserved` et `distributionsOutside` suivent le régime
	 * d'absence du contrat, comme dans la grille : la fiche et la grille nomment ainsi le même reste.
	 * Chaque ligne y gagne
	 * `deductedCanceled` (`selectDeductedCanceled()`), que la fiche lit à son tour (`fillWithdrawn()`).
	 *
	 * Une seule requête, sur les identifiants, et non un second décompte : l'appartenance au contrat
	 * passe par la période et le porteur de la distribution, que les lignes lues ne portent pas, et
	 * tout le reste se compte sur elles.
	 *
	 * Les cases d'une commande par date se comptent sur les mêmes dates : `orderedInContract`, leur
	 * montant selon le mode de règlement (`SubscriptionDistributionProductLib::getAmountByPaymentMode()`), est
	 * le montant du contrat (`SubscriptionLib::fillAmounts()`), et
	 * `cSubscriptionDistributionProductSeason` en est le détail par produit, dans l'ordre de la grille,
	 * que la fiche affiche à la place d'une formule. Les deux restent vides sur une saison de paniers, qui n'a pas de case.
	 */
	public static function fillInContract(Subscription $eSubscription, \Collection $cSubscriptionDistribution): void {

		$eSubscription->expects(['id']);

		self::fillInContractBySubscriptions(new \Collection([$eSubscription['id'] => $eSubscription]), [$eSubscription['id'] => $cSubscriptionDistribution]);

	}

	/**
	 * `fillInContract()` sur plusieurs souscriptions, les lignes déjà lues passées par identifiant de
	 * souscription (`getBySubscriptions()`), en un nombre de requêtes qui ne dépend pas de leur
	 * nombre : le retrait d'un producteur les prépare toutes (`SubscriptionLib::prepareLeave()`).
	 *
	 * @param array<int, \Collection> $ccSubscriptionDistribution
	 */
	public static function fillInContractBySubscriptions(\Collection $cSubscription, array $ccSubscriptionDistribution): void {

		if($cSubscription->empty()) {
			return;
		}

		$cSubscriptionDistributionInContract = self::selectInContract(['id'])
			->where('m1.subscription', 'IN', $cSubscription)
			->getCollection(NULL, NULL, 'id');

		$cSubscriptionDistributionCanceled = self::selectCanceled(['id', 'cancellation' => self::getCancellationSql()])
			->where('m1.subscription', 'IN', $cSubscription)
			->getCollection(NULL, NULL, 'id');

		$cSubscriptionDistributionDeductedCanceled = self::selectDeductedCanceled(['id'])
			->where('m1.subscription', 'IN', $cSubscription)
			->getCollection(NULL, NULL, 'id');

		$cContractSorted = new \Collection();

		foreach($cSubscription as $eSubscription) {

			$eSubscription->expects(['id', 'paymentMode', 'invoicing', 'contract' => ['absence', 'paymentMode', 'invoicing']]);

			$counts = array_fill_keys(['keptInContract', 'absentInContract', 'keptCanceled', 'absentCanceled', 'keptUnserved', 'absentUnserved', 'keptOutside', 'absentOutside', 'deducted', 'deductedCanceled'], 0);

			$cSubscriptionDistributionProductInContract = new \Collection();
			$cSubscriptionDistributionProductSeason = new \Collection();

			foreach($ccSubscriptionDistribution[$eSubscription['id']] as $eSubscriptionDistribution) {

				$eSubscriptionDistribution['inContract'] = $cSubscriptionDistributionInContract->offsetExists($eSubscriptionDistribution['id']);
				$eSubscriptionDistribution['canceled'] = $cSubscriptionDistributionCanceled->offsetExists($eSubscriptionDistribution['id']);
				$eSubscriptionDistribution['deductedCanceled'] = $cSubscriptionDistributionDeductedCanceled->offsetExists($eSubscriptionDistribution['id']);

				if($eSubscriptionDistribution['inContract']) {

					$cSubscriptionDistributionProductInContract[] = $eSubscriptionDistribution['cSubscriptionDistributionProduct'];

					foreach($eSubscriptionDistribution['cSubscriptionDistributionProduct'] as $eSubscriptionDistributionProduct) {

						$productId = $eSubscriptionDistributionProduct['product']['id'];

						if($cSubscriptionDistributionProductSeason->offsetExists($productId)) {
							$cSubscriptionDistributionProductSeason[$productId]['number'] += $eSubscriptionDistributionProduct['number'];
						} else {
							$cSubscriptionDistributionProductSeason[$productId] = clone $eSubscriptionDistributionProduct;
						}

					}

				}

				// Le `match` refuse un état inconnu, pour la raison écrite sur `countBySubscription()`. Un
				// panier déduit ne se facture pas : il se compte à part, avec les dates annulées quand la
				// sienne l'est.
				$prefix = match($eSubscriptionDistribution['status']) {
					SubscriptionDistribution::KEPT => 'kept',
					SubscriptionDistribution::ABSENT => 'absent',
					SubscriptionDistribution::DEDUCTED => NULL
				};

				if($prefix === NULL) {
					$counts[$eSubscriptionDistribution['deductedCanceled'] ? 'deductedCanceled' : 'deducted']++;
					continue;
				}

				// Même ordre que dans la grille : une date annulée se nomme annulée, qu'elle soit ou non
				// sortie de la période.
				if($eSubscriptionDistribution['inContract']) {
					$counts[$prefix.'InContract']++;
				} else if($cSubscriptionDistributionCanceled->offsetExists($eSubscriptionDistribution['id'])) {
					$counts[$prefix.($cSubscriptionDistributionCanceled[$eSubscriptionDistribution['id']]['cancellation'] ? 'Canceled' : 'Unserved')]++;
				} else {
					$counts[$prefix.'Outside']++;
				}

			}

			if($cSubscriptionDistributionProductSeason->notEmpty()) {
				$cContractSorted[$eSubscription['contract']['id']] = $eSubscription['contract'];
			}

			$eSubscription['keptInContract'] = $counts['keptInContract'];
			$eSubscription['absentInContract'] = $counts['absentInContract'];
			// Par l'expression que l'aperçu et l'échéancier partagent, et non par une somme de flottants :
			// 11 × 2,675 € y valait 29,4249…, donc 29,42 € sur la fiche pour 29,43 € d'échéances.
			$eSubscription['orderedInContract'] = SubscriptionDistributionProductLib::getAmountByPaymentMode(SubscriptionLib::getPaymentMode($eSubscription)[0], $cSubscriptionDistributionProductInContract);
			$eSubscription['cSubscriptionDistributionProductSeason'] = $cSubscriptionDistributionProductSeason;
			$eSubscription['distributionsCanceled'] = SubscriptionLib::getBilledDistributions($eSubscription['contract'], $counts['keptCanceled'], $counts['absentCanceled']) + $counts['deductedCanceled'];
			$eSubscription['distributionsUnserved'] = SubscriptionLib::getBilledDistributions($eSubscription['contract'], $counts['keptUnserved'], $counts['absentUnserved']);
			$eSubscription['distributionsOutside'] = SubscriptionLib::getBilledDistributions($eSubscription['contract'], $counts['keptOutside'], $counts['absentOutside']);
			$eSubscription['distributionsDeducted'] = $counts['deducted'];

		}

		if($cContractSorted->empty()) {
			return;
		}

		// La saison se range dans l'ordre des colonnes de la grille, que la fiche affiche juste dessous.
		$productIds = array_fill_keys($cContractSorted->getIds(), []);

		$cContractProduct = ContractProduct::model()
			->select(['contract', 'product'])
			->whereContract('IN', $cContractSorted)
			->sort(['id' => SORT_ASC])
			->getCollection();

		foreach($cContractProduct as $eContractProduct) {
			$productIds[$eContractProduct['contract']['id']][] = $eContractProduct['product']['id'];
		}

		foreach($cSubscription as $eSubscription) {

			if($eSubscription['cSubscriptionDistributionProductSeason']->notEmpty()) {
				$eSubscription['cSubscriptionDistributionProductSeason']->sort(SubscriptionDistributionProductLib::getSortByGrid($productIds[$eSubscription['contract']['id']]));
			}

		}

	}

	/**
	 * Les dates à venir où chaque adhérent de la liste du bureau sera absent, une seule fois chacune
	 * même quand il s'absente de plusieurs contrats le même jour, la plus proche en tête.
	 *
	 * Les souscriptions sont celles que la liste a déjà lues (`SubscriptionLib::getRunningByAmapAndCustomers()`),
	 * qui bornent la lecture au collectif. Un brouillon n'engage aucune date (`Subscription::isEngaged()`),
	 * et la date doit être encore dans le contrat, comme partout où une absence se compte. Le panier
	 * déduit d'une absence dit aussi que l'adhérent ne vient pas à sa date.
	 */
	public static function fillAbsentForCustomers(\Collection $cCustomer, \Collection $cSubscription): void {

		$customers = [];

		foreach($cCustomer as $eCustomer) {
			$eCustomer['cDistributionAbsent'] = new \Collection();
			$customers[$eCustomer['id']] = $eCustomer;
		}

		$cSubscriptionEngaged = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription->isEngaged());

		if($cSubscriptionEngaged->empty()) {
			return;
		}

		$cSubscriptionDistribution = self::selectInContract([
				'subscription',
				'distribution' => ['shopDate' => ['deliveryDate']]
			])
			->where('m1.subscription', 'IN', $cSubscriptionEngaged)
			->or(
				fn() => $this->where('m1.status', SubscriptionDistribution::ABSENT),
				// Le panier déduit d'une absence reportée, dont la livraison d'origine reste tenue : celui
				// d'une livraison reportée n'a jamais été une absence.
				fn() => $this
					->where('m1.status', SubscriptionDistribution::DEDUCTED)
					->where('m6.status', DistributionHolder::ACTIVE)
			)
			->where('m5.deliveryDate', '>=', \Clock::date())
			->sort(new \Sql('m5.deliveryDate ASC'))
			->getCollection();

		DistributionLib::fillWithYear($cSubscriptionDistribution->getColumnCollection('distribution'));

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			$eSubscription = $cSubscriptionEngaged[$eSubscriptionDistribution['subscription']['id']];
			$eDistribution = $eSubscriptionDistribution['distribution'];

			// Le second adhérent d'une souscription n'est pas toujours sur la même page que son porteur.
			foreach([$eSubscription['customer'], $eSubscription['customerSecond']] as $eCustomerSubscription) {

				if(
					$eCustomerSubscription->notEmpty() and
					array_key_exists($eCustomerSubscription['id'], $customers)
				) {
					$customers[$eCustomerSubscription['id']]['cDistributionAbsent'][$eDistribution['id']] = $eDistribution;
				}

			}

		}

	}

	/**
	 * Les absences d'un adhérent sur sa fiche, vue du bureau, une ligne par date et par contrat : celles
	 * à venir d'abord, la plus proche en tête, puis les passées, la plus récente en tête, dans l'ordre
	 * des permanences de la même fiche (`VolunteerLib::getByAmapAndCustomer()`).
	 *
	 * Chaque ligne reprend sa souscription parmi celles que la fiche a déjà lues, contrat compris. Le
	 * panier déduit d'une absence y figure comme l'absence qu'il était, la fiche disant qu'il est déduit.
	 * Chaque ligne dit si son panier part sur une date antérieure (`advanced`).
	 */
	public static function getAbsentBySubscriptions(\Collection $cSubscription): \Collection {

		$cSubscriptionEngaged = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription->isEngaged());

		if($cSubscriptionEngaged->empty()) {
			return new \Collection();
		}

		$cSubscriptionDistribution = self::selectInContract([
				'id', 'status',
				'subscription',
				'distribution' => ['shopDate' => ['deliveryDate']],
				'postponedTo' => ['shopDate' => ['deliveryDate']]
			])
			->where('m1.subscription', 'IN', $cSubscriptionEngaged)
			->or(
				fn() => $this->where('m1.status', SubscriptionDistribution::ABSENT),
				// Le panier déduit d'une absence reportée, dont la livraison d'origine reste tenue : celui
				// d'une livraison reportée n'a jamais été une absence.
				fn() => $this
					->where('m1.status', SubscriptionDistribution::DEDUCTED)
					->where('m6.status', DistributionHolder::ACTIVE)
			)
			->sort(new \Sql('m5.deliveryDate ASC, m1.id ASC'))
			->getCollection(NULL, NULL, 'id');

		self::fillWithYear($cSubscriptionDistribution);

		$today = \Clock::date();

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$eSubscriptionDistribution['subscription'] = $cSubscriptionEngaged[$eSubscriptionDistribution['subscription']['id']];
			$eSubscriptionDistribution['past'] = ($eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'] < $today);
			$eSubscriptionDistribution['advanced'] = $eSubscriptionDistribution->isAdvanced();
		}

		return $cSubscriptionDistribution
			->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['past'] === FALSE)
			->appendCollection($cSubscriptionDistribution->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['past'])->reverse(preserveKeys: TRUE));

	}

}
?>
