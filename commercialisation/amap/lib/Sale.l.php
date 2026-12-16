<?php
namespace amap;

/**
 * Les ventes d'une distribution, vues du producteur : ce qu'il reste à créer sur une date, et le
 * geste qui le crée (lot A, morceau A1, R5 à R7).
 *
 * Un Lib sans module à lui, comme `shop\SaleLib` : la vente appartient à `selling`, l'AMAP ne fait
 * que dire qui doit en recevoir une et ce qu'elle porte. Toute écriture passe donc par
 * `\selling\SaleLib` et `\selling\ItemLib`, jamais par un `insert()` d'ici.
 */
class SaleLib {

	/**
	 * Les états d'une vente dont rien n'est encaissé : jamais réglée, réglée en attente d'encaissement,
	 * ou dont l'encaissement a échoué. Ce que l'accueil de l'adhérent demande, et ce que la relance et
	 * le bilan disent impayé.
	 */
	public const PAYMENT_DUE = [NULL, \selling\Sale::NOT_PAID, \selling\Sale::FAILED];

	/**
	 * Les états d'une vente qui reste à régler, en tout ou en partie : ce que la feuille de
	 * distribution fait pointer, pour son reste, comme l'onglet Règlements le compte.
	 */
	public const PAYMENT_OWED = [...self::PAYMENT_DUE, \selling\Sale::PARTIAL_PAID];

	/**
	 * Si l'adhérent doit encore de quoi régler cette vente ou cette facture : un état de `PAYMENT_OWED`,
	 * sur un document positif. Un avoir n'est jamais à régler : il ne s'encaisse pas, et son reste, lu
	 * dans le sens du document, est négatif. L'ajouter au reste dû le retrancherait de ce que l'adhérent
	 * donne, et « Réglé » l'enregistrerait comme un encaissement négatif.
	 */
	public static function isOwed(\selling\Sale|\selling\Invoice $ePayer): bool {

		$ePayer->expects(['paymentStatus', 'priceExcludingVat']);

		return (
			$ePayer->isCreditNote() === FALSE and
			in_array($ePayer['paymentStatus'], self::PAYMENT_OWED, TRUE)
		);

	}

	/**
	 * Si cette vente ou cette facture est à régler (`isOwed()`) sans que rien n'y soit encore encaissé
	 * (`PAYMENT_DUE`) : ce que la relance, le rappel et la prochaine distribution de l'onglet Règlements
	 * demandent en entier.
	 */
	public static function isDue(\selling\Sale|\selling\Invoice $ePayer): bool {

		return (
			self::isOwed($ePayer) and
			in_array($ePayer['paymentStatus'], self::PAYMENT_DUE, TRUE)
		);

	}

	/**
	 * Crée les ventes de cette date pour ce producteur, et complète celles qui existent déjà.
	 *
	 * Trois cas par adhérent, et un seul des trois écrit une vente neuve : sans vente valable sur la
	 * date, une vente neuve avec ses lignes ; avec une vente qui accepte une ligne de plus, la ligne
	 * s'y ajoute ; avec une vente qui refuse, rien n'est écrit pour lui et il est compté à part
	 * (`fillSales()`).
	 *
	 * ⚠️ Ce qui décide du troisième cas est `acceptCreateItems()` et rien d'autre : la liste des
	 * refus (vente de marché, vente facturée, statut hors liste, composition clôturée) vit dans
	 * `selling`, et
	 * `ItemLib::createCollection()` ne la consulte pas d'elle-même. Une seconde vente n'est pas
	 * possible pour ce couple : `getByDistribution()` borne sur les deux listes, donc toute vente que
	 * `acceptCreateItems()` accepterait tombe dans le second cas avant qu'on en construise une, et
	 * l'étape `shopDate` de `Sale` refuse les autres dès que la première est dans
	 * `\shop\SaleLib::getValidStatuses()`.
	 *
	 * ⚠️ Tout se construit avant la transaction, comme `MembershipLib::create()` : un refus de
	 * `build()` lève la `FailAction` avant la moindre écriture, et un `return` posé dans une
	 * transaction ouverte laisserait le compteur à 1 sans jamais envoyer le COMMIT.
	 *
	 * ⚠️ Chaque vente neuve consomme un numéro de document que rien ne rend
	 * (`\selling\SaleLib::create()` appelle `ConfigurationLib::getNextDocumentSales()` sans
	 * condition) : c'est pour cela que le geste passe derrière une confirmation côté écran.
	 *
	 * Une souscription dont le produit n'a pas de taux de TVA est sautée, et comptée dans `$skipped`,
	 * par identifiant de produit : sa ligne s'écrirait sans taux (`Product::acceptVatRate()`). L'écran
	 * dit combien de souscriptions sont sautées et accorde au nombre de produits le geste qui les
	 * lève. Sa ligne d'engagement ne reçoit pas de marque (`saleCreatedAt`), donc
	 * `SubscriptionDistributionLib::selectMissing()` la rend au passage qui suit le taux reparamétré.
	 * Une commande par date dont un seul des produits est sauté se marque avec ses autres produits :
	 * la ligne de vente née sur la date porte sa souscription, et l'anti-join de `selectMissing()`
	 * l'écartait déjà tant que la vente vivait.
	 * Quand tout est sauté, le refus est `salesVat` et non `salesNone`, qui dirait au producteur qu'il
	 * n'y a rien à faire.
	 *
	 * Les lignes d'engagement servies reçoivent leur marque dans la transaction des ventes
	 * (`SubscriptionDistributionLib::markSaleCreated()`), celles d'un adhérent dont la vente refuse
	 * une ligne de plus non : la passe des ventes ne les sert qu'une fois, et une vente que le
	 * producteur supprime ou annule ensuite ne revient pas.
	 *
	 * La naissance n'annonce pas la fin des commandes : le producteur la reçoit à la plus tardive de
	 * ses fermetures sur la date, au passage de la tâche qui suit (`announceEndedByProducers()`), ses
	 * paniers pouvant naitre quand un de ses contrats en commande par date prend encore des commandes.
	 *
	 * @param array<int, int> $skipped le nombre de souscriptions sautées, par identifiant de produit
	 */
	public static function createByDistribution(Producer $eProducer, Distribution $eDistribution, array &$skipped = []): \Collection {

		$eProducer->expects(['producer']);
		$eDistribution->expects(['shopDate' => ['points']]);

		$eStructure = $eProducer['producer'];

		// Le taux de TVA d'une ligne se lit sur la structure productrice, et `getVatRates()` y exige le
		// pays et le code postal légaux (`Structure::getVatZone()`). Le dire ici fait échouer l'appelant
		// sur le nom de la propriété qui lui manque, plutôt que six niveaux plus bas, dans le calcul d'un taux.
		$eStructure->expects(['legalCountry', 'legalPostcode']);

		$cCustomer = self::getPendingCustomers($eProducer, $eDistribution, Subscription::getSelection());
		self::fillCustomerSubscriptions($cCustomer);

		// La vente nait au lieu de la date (`buildSale()`).
		DistributionLib::fillPoints(new \Collection([$eDistribution['id'] => $eDistribution]));

		$cSaleExisting = self::getByDistribution($eStructure, $eDistribution);

		$cSaleCreate = new \Collection();
		$cSaleComplete = new \Collection();
		$productsSkipped = [];

		$cSubscriptionDistributionSold = new \Collection();

		foreach($cCustomer as $customerId => $eCustomer) {

			foreach($eCustomer['cSubscription']->find(fn(Subscription $eSubscription) => $eSubscription['eProduct']->acceptVatRate() === FALSE) as $eSubscription) {
				$productsSkipped[] = $eSubscription['eProduct']['id'];
			}

			$eCustomer['cSubscription'] = $eCustomer['cSubscription']->find(fn(Subscription $eSubscription) => $eSubscription['eProduct']->acceptVatRate());

			if($eCustomer['cSubscription']->empty()) {
				continue;
			}

			$eSale = $cSaleExisting->offsetExists($customerId) ? $cSaleExisting[$customerId] : new \selling\Sale();

			if($eSale->notEmpty()) {

				if($eSale->acceptCreateItems()) {
					$cSaleComplete[$customerId] = $eSale;
				} else {
					continue;
				}

			} else {

				$eSale = self::buildSale($eProducer, $eDistribution, $eCustomer);
				$cSaleCreate[$customerId] = $eSale;

			}

			$eSale['cItemCreate'] = self::prepareItems($eStructure, $eSale, $eCustomer);

			foreach($eCustomer['cSubscription'] as $eSubscription) {
				$cSubscriptionDistributionSold->appendCollection($eSubscription['cSubscriptionDistribution']);
			}

		}

		$skipped = array_count_values($productsSkipped);

		if($cSaleCreate->empty() and $cSaleComplete->empty()) {

			if($skipped === []) {
				Distribution::fail('salesNone');
			} else {
				Distribution::fail('salesVat', [$skipped]);
			}

			return new \Collection();

		}

		\selling\Sale::model()->beginTransaction();

			foreach($cSaleCreate as $eSale) {
				// `create()` crée lui-même les lignes posées sur `cItemCreate` : un second appel à
				// `createCollection()` les écrirait en double.
				\selling\SaleLib::create($eSale);
			}

			foreach($cSaleComplete as $eSale) {
				\selling\ItemLib::createCollection($eSale, $eSale['cItemCreate']);
			}

			SubscriptionDistributionLib::markSaleCreated($cSubscriptionDistributionSold);

		\selling\Sale::model()->commit();

		foreach($cSaleComplete as $customerId => $eSale) {
			$cSaleCreate[$customerId] = $eSale;
		}

		return $cSaleCreate;

	}

	/**
	 * Le cron des ventes (A2, `amap/cron/sale:create`), qui passe toutes les heures : les ventes dues
	 * sur toutes les AMAP.
	 *
	 * Ce qui est déjà servi se lit par `SubscriptionDistributionLib::selectMissing()`, que
	 * `createByDistribution()` emprunte : la marque des lignes servies une fois (`saleCreatedAt`), et
	 * l'anti-join sur les lignes de vente vivantes. Une date manquée par un passage sans cron se
	 * rattrape donc au suivant, tant qu'elle n'est pas passée, et une vente supprimée ou annulée par le
	 * producteur ne se recrée pas.
	 */
	public static function createDue(): void {

		self::createDueByDistributions(DistributionLib::getForSales());

	}

	/**
	 * Les ventes dues sur ces dates, chaque producteur à son moment (`getDueAt()`).
	 *
	 * Le même geste que celui du producteur, couple par couple, sans membre connecté : la vente naît
	 * sans auteur (cadrage A, § 3.3). La tâche passe toutes les heures (`page/cron/sale.p.php`) : une
	 * vente qui attend la fermeture des commandes naît dans l'heure qui la suit. Un producteur retiré
	 * de l'AMAP en reçoit encore tant qu'il doit des paniers (`ProducerLib::getDeliveringSql()`).
	 *
	 * ⚠️ Un couple refusé ne doit pas arrêter les suivants, d'où le `catch` autour de chacun. Deux
	 * refus y passent. `salesNone` est le cas ordinaire d'une date déjà servie, ou dont toutes les
	 * ventes refusent une ligne de plus : il se tait, sinon chaque passage tracerait chaque date servie.
	 * `salesVat` se tait aussi : le produit sans taux est déjà signalé au producteur sur son contrat, et
	 * le couple se rejoue au passage qui suit le taux reparamétré.
	 * Tout autre refus, celui d'un `build()` sur un adhérent, levé avant toute écriture, se trace par
	 * `trigger_error()`, que l'équipe lit dans les erreurs de dev comme celles des autres crons : rien
	 * ne le montre au producteur, et le couple se rejoue au passage suivant.
	 *
	 * Les ventes nées, la fin des commandes s'annonce à chaque producteur à sa fermeture
	 * (`announceEndedByProducers()`), puis à l'AMAP à la dernière (`announceEndedByDistributions()`).
	 * Les deux lisent le même ensemble de producteurs (`getEndAnnouncedByProducer()`) à la même heure :
	 * aucun n'est annoncé deux fois, et seul un producteur qui entre sur la date après l'annonce de
	 * l'AMAP est oublié (`announceEndedByProducers()`, « Limites connues »).
	 */
	public static function createDueByDistributions(\Collection $cDistribution): void {

		if($cDistribution->empty()) {
			return;
		}

		// Une seule heure pour les naissances et les deux annonces : un producteur dont l'instant
		// tomberait entre deux lectures serait annoncé sans que ses ventes soient nées, donc sans
		// e-mail, ou écarté de l'annonce de l'AMAP sans avoir reçu la sienne.
		$now = \Clock::datetime();

		$cProducer = Producer::model()
			->select(Producer::getSelection())
			->whereAmap('IN', $cDistribution->getColumnCollection('amap'))
			->where(ProducerLib::getDeliveringSql('m1'))
			->getCollection(NULL, NULL, 'id');

		$terms = SubscriptionDistributionLib::getSaleTerms($cProducer, $cDistribution);

		// Les couples dont la naissance est refusée à ce passage, que l'annonce du producteur retient.
		$refused = [];

		foreach($terms as $distributionId => $producers) {

			$eDistribution = $cDistribution[$distributionId];

			foreach($producers as $producerId => $term) {

				$dueAt = self::getDueAt($eDistribution['shopDate'], $term);

				if($now < $dueAt) {
					continue;
				}

				$fw = new \FailWatch();

				try {

					// Chaque couple sous sa ferme, ouverte en migrant comme `StructureLib::runAll()` : la vente s'y écrit.
					// La connexion revient ensuite à rien.
					\structure\StructureLib::keepConnection(function() use($cProducer, $producerId, $eDistribution) {

						$eProducer = $cProducer[$producerId];

						\structure\StructureLib::connectDatabase(\structure\StructureLib::getById($eProducer['producer']['id'], ['id', 'type', 'version']));

						self::createByDistribution($eProducer, $eDistribution);

					});

					$fw->validate();

				} catch(\FailAction) {

					if($fw->count() === 1 and $fw->has('Distribution::salesNone')) {
						continue;
					}

					$refused[$distributionId][$producerId] = TRUE;

					if($fw->count() === 1 and $fw->has('Distribution::salesVat')) {
						continue;
					}

					$fails = array_map(fn(array $fail) => $fail[0].'\\'.$fail[1], $fw->get());

					trigger_error('Ventes d\'AMAP non créées pour le rattachement #'.$producerId.' sur la distribution #'.$distributionId.', refusées par '.implode(', ', $fails));

				}

			}

		}

		// L'annonce n'écrit que sous l'AMAP de la date, qu'elle ouvre (`announceEndedByDistributions()`).
		self::announceEnded($cDistribution, $cProducer, $terms, $refused, $now);

	}

	/**
	 * La fin des commandes des dates du passage, annoncée à chaque producteur à sa fermeture, puis à l'AMAP à la
	 * dernière (`createDueByDistributions()`).
	 */
	private static function announceEnded(\Collection $cDistribution, \Collection $cProducer, array $terms, array $refused, string $now): void {

		$cShopDate = \shop\Date::model()
			->select(\shop\DateLib::getEndSelection())
			->whereId('IN', $cDistribution->getColumnCollection('shopDate'))
			->getCollection(index: 'id');

		// L'annonce lit l'option de la boutique en ligne de chaque AMAP (`getEndAnnouncedAt()`), d'une requête.
		ConfigurationLib::memorizeByStructures($cShopDate->getColumnCollection('structure'));

		$announced = self::getEndAnnouncedByProducer($cDistribution, $cProducer, $cShopDate, $terms);

		self::announceEndedByProducers($cDistribution, $cProducer, $cShopDate, $announced, $refused, $now);
		self::announceEndedByDistributions($cDistribution, $cProducer, $cShopDate, $terms, $announced, $now);

	}

	/**
	 * L'instant où l'AMAP apprend la fin des commandes d'une date : le plus tardif des instants où
	 * naissent les ventes de ses producteurs (`getDueAt()`, un terme par producteur engagé sur la
	 * date, `$terms`), et de la fermeture des contrats en commande par date qui couvrent la date
	 * (`ordersDeadline`, `ContractLib::fillOrdersDeadline()`) : un contrat où personne n'a encore
	 * commandé n'a pas de terme, et ses commandes restent ouvertes jusqu'à elle.
	 * Sans l'un ni l'autre, la fermeture de la date (`Distribution::getOrderEndAt()`). `NULL` quand rien
	 * ne la ferme : la date ne s'annonce pas, comme dans `shop\DateLib::end()`.
	 *
	 * Une AMAP sans boutique en ligne reçoit à la place le récapitulatif de la veille : au début du jour
	 * qui précède la livraison, ou plus tard quand une vente nait après ou qu'une commande par date, qui
	 * se prend par le contrat sans la boutique, ferme après.
	 *
	 * @param array<int, array> $terms les termes de la date, par identifiant de rattachement
	 */
	public static function getEndAnnouncedAt(Distribution $eDistribution, array $terms): ?string {

		$eDistribution->expects(['ordersDeadline']);

		$endAt = $eDistribution['ordersDeadline'];

		foreach($terms as $term) {

			$dueAt = self::getDueAt($eDistribution['shopDate'], $term);

			if($endAt === NULL or $dueAt > $endAt) {
				$endAt = $dueAt;
			}

		}

		if($eDistribution['amap']->conf(Configuration::class)->hasFeature('shop') === FALSE) {

			$eveAt = new \DateTimeImmutable($eDistribution['shopDate']['deliveryDate'])->modify('-1 day')->format('Y-m-d H:i:s');

			return ($endAt === NULL) ? $eveAt : max($endAt, $eveAt);

		}

		return ($endAt === NULL) ? $eDistribution->getOrderEndAt() : $endAt;

	}

	/**
	 * Les producteurs qui apprennent la fin des commandes d'une date à leur propre fermeture, et non
	 * avec l'AMAP, chacun avec cet instant : `[distribution][rattachement] => DistributionHolder`, la
	 * désignation portant sa marque (`orderEndEmailedAt`) et l'instant (`endAnnouncedAt`).
	 *
	 * Un producteur y entre quand il est désigné sur la date (`ACTIVE`), que sa structure est dans le
	 * partage de la boutique (`shop\DateLib::getStructuresByShare()`), et qu'il a un terme sur la date
	 * (`$terms`) ou un contrat en commande par date qui la couvre avec une fermeture (`cContractOrder`,
	 * `orderDeadline`). Une désignation `POSTPONED`, qui garde son contrat sur la date
	 * (`DistributionHolder::getInContractSql()`), n'y entre pas : le producteur n'y livre pas. Tout
	 * autre producteur du partage apprend la fin avec l'AMAP.
	 *
	 * L'instant est le plus tardif de son terme (`getDueAt()`) et des fermetures de ses contrats en
	 * commande par date, jamais plus tardif que celui de l'AMAP (`getEndAnnouncedAt()`), qui prend le
	 * maximum des mêmes valeurs. Les dates sont celles de la fenêtre de la tâche
	 * (`DistributionLib::getForSales()`), bornée par le plus long délai de vente : un contrat qui ferme
	 * avant l'entrée de la date dans la fenêtre est annoncé à cette entrée, comme l'AMAP.
	 *
	 * Seules les dates qui restent à annoncer sont lues, et reçoivent `ordersDeadline` et
	 * `cContractOrder` (`ContractLib::fillOrdersDeadline()`), que l'annonce de l'AMAP lit à son tour :
	 * celles dont l'AMAP attend son annonce, et celles où un producteur qui a un terme attend la
	 * sienne. L'instant de l'AMAP étant le plus tardif, un producteur qui attend encore après elle a
	 * une naissance refusée (`announceEndedByProducers()`), et seul un terme fait naitre des ventes.
	 * Un producteur annoncé avec l'AMAP, faute d'instant, ne reçoit jamais de marque : il ne rouvre
	 * pas la date. Une boutique supprimée n'annonce rien.
	 *
	 * @param array<int, array<int, array>> $terms les termes, par distribution puis par rattachement
	 */
	private static function getEndAnnouncedByProducer(\Collection $cDistribution, \Collection $cProducer, \Collection $cShopDate, array $terms): array {

		$cDistributionHolder = $cProducer->empty() ? new \Collection() : DistributionHolder::model()
			->select(['id', 'distribution', 'producer', 'orderEndEmailedAt'])
			->whereDistribution('IN', $cDistribution)
			->whereProducer('IN', $cProducer)
			->whereStatus(DistributionHolder::ACTIVE)
			->getCollection();

		$holders = [];
		$unmarked = [];

		foreach($cDistributionHolder as $eDistributionHolder) {

			$distributionId = $eDistributionHolder['distribution']['id'];

			$holders[$distributionId][$eDistributionHolder['producer']['id']] = $eDistributionHolder;

			if(
				$eDistributionHolder['orderEndEmailedAt'] === NULL and
				isset($terms[$distributionId][$eDistributionHolder['producer']['id']])
			) {
				$unmarked[$distributionId] = TRUE;
			}

		}

		$cDistributionOpen = $cDistribution->find(function(Distribution $eDistribution) use($cShopDate, $unmarked) {

			$eShopDate = $cShopDate[$eDistribution['shopDate']['id']];

			return (
				$eShopDate['shop']['status'] !== \shop\Shop::DELETED and
				($eShopDate['orderEndEmailedAt'] === NULL or isset($unmarked[$eDistribution['id']]))
			);

		}, clone: FALSE);

		if($cDistributionOpen->empty()) {
			return [];
		}

		// Les dates ouvertes restent celles du passage, non des copies : l'annonce de l'AMAP lit sur
		// elles ce que `fillOrdersDeadline()` y pose.
		ContractLib::fillOrdersDeadline($cDistributionOpen, $cProducer);

		$announced = [];
		$ccShare = [];

		foreach($cDistributionOpen as $distributionId => $eDistribution) {

			if(isset($holders[$distributionId]) === FALSE) {
				continue;
			}

			$eShopDate = $cShopDate[$eDistribution['shopDate']['id']];
			$eShop = $eShopDate['shop'];

			if(isset($ccShare[$eShop['id']]) === FALSE) {
				$ccShare[$eShop['id']] = $eShop['shared'] ? \shop\ShareLib::getByShop($eShop) : new \Collection();
			}

			$cStructure = \shop\DateLib::getStructuresByShare($eShopDate, $ccShare[$eShop['id']]);

			foreach($holders[$distributionId] as $producerId => $eDistributionHolder) {

				if($cStructure->offsetExists($cProducer[$producerId]['producer']['id']) === FALSE) {
					continue;
				}

				$endAt = isset($terms[$distributionId][$producerId]) ? self::getDueAt($eDistribution['shopDate'], $terms[$distributionId][$producerId]) : NULL;

				foreach($eDistribution['cContractOrder'] as $eContract) {

					if(
						$eContract['producer']->is($cProducer[$producerId]) and
						$eContract['orderDeadline'] !== NULL and
						($endAt === NULL or $eContract['orderDeadline'] > $endAt)
					) {
						$endAt = $eContract['orderDeadline'];
					}

				}

				if($endAt === NULL) {
					continue;
				}

				$eDistributionHolder['endAnnouncedAt'] = $endAt;

				$announced[$distributionId][$producerId] = $eDistributionHolder;

			}

		}

		return $announced;

	}

	/**
	 * La fin des commandes annoncée une fois à chaque producteur de `getEndAnnouncedByProducer()` dont
	 * l'instant est passé : la marque de sa désignation (`DistributionHolderLib::reserveOrderEndEmail()`)
	 * et l'événement de webhook ensemble, puis la notification, et l'e-mail de la boutique s'il a une
	 * vente que l'e-mail compte (`getStructuresSelling()`), borné à ses ventes.
	 *
	 * La tâche est seule à poser la marque : le geste « Créer les ventes » n'annonce rien, et
	 * l'annonce part au passage horaire qui suit l'instant. Un producteur dont la naissance est refusée
	 * à ce passage (`$refused`, un produit sans taux de TVA par exemple) attend tant qu'aucune de ses
	 * lignes n'est née sur la date (`saleCreatedAt`) : l'e-mail compterait des ventes qui n'existent pas.
	 * Un refus après une première naissance ne retient rien, la marque suffisant à n'annoncer qu'une fois.
	 *
	 * Limites connues : une désignation retirée puis recréée (`DistributionHolderLib::synchronizeByProducer()`)
	 * perd sa marque, et le producteur peut alors recevoir une seconde annonce. Un producteur sans
	 * terme qui entre sur la date après l'annonce de l'AMAP (désigné, ajouté au partage, ou dont un
	 * contrat ferme plus tard) n'est pas annoncé : seul un terme rouvre la date
	 * (`getEndAnnouncedByProducer()`).
	 *
	 * @param array<int, array<int, DistributionHolder>> $announced par distribution puis par rattachement
	 * @param array<int, array<int, bool>> $refused les naissances refusées, par distribution puis par rattachement
	 */
	private static function announceEndedByProducers(\Collection $cDistribution, \Collection $cProducer, \Collection $cShopDate, array $announced, array $refused, string $now): void {

		$due = [];
		$producersRefused = [];
		$distributionsRefused = [];

		foreach($announced as $distributionId => $holders) {

			foreach($holders as $producerId => $eDistributionHolder) {

				if($eDistributionHolder['orderEndEmailedAt'] !== NULL or $eDistributionHolder['endAnnouncedAt'] > $now) {
					continue;
				}

				$due[$distributionId][$producerId] = $eDistributionHolder;

				if(isset($refused[$distributionId][$producerId])) {
					$producersRefused[$producerId] = $cProducer[$producerId];
					$distributionsRefused[$distributionId] = $cDistribution[$distributionId];
				}

			}

		}

		$created = ($producersRefused === []) ? [] : SubscriptionDistributionLib::getSaleCreatedByProducersAndDistributions(new \Collection($producersRefused), new \Collection($distributionsRefused));

		foreach($due as $distributionId => $holders) {

			$eShopDate = $cShopDate[$cDistribution[$distributionId]['shopDate']['id']];

			foreach($holders as $producerId => $eDistributionHolder) {

				if(isset($refused[$distributionId][$producerId]) and isset($created[$distributionId][$producerId]) === FALSE) {
					continue;
				}

				$eStructure = $cProducer[$producerId]['producer'];
				$cStructure = new \Collection([$eStructure['id'] => $eStructure]);

				DistributionHolder::model()->beginTransaction();

					$reserved = DistributionHolderLib::reserveOrderEndEmail($eDistributionHolder);

					if($reserved) {
						\shop\DateLib::emitOrdersClosed($eShopDate, $cStructure);
					}

				DistributionHolder::model()->commit();

				if($reserved === FALSE) {
					continue;
				}

				\shop\NotificationLib::dateEnded($eShopDate, $cStructure);

				// Jamais une structure vide : l'e-mail compterait alors toutes les ventes de la date.
				if(
					$eShopDate['shop']['emailEndDate'] and
					self::getStructuresSelling($eShopDate, $cStructure)->notEmpty()
				) {
					\shop\DateLib::sendEndEmail($eShopDate, $eStructure, $eStructure['legalEmail']);
				}

			}

		}

	}

	/**
	 * La fin des commandes des dates dont toutes les ventes sont nées et tous les contrats fermés
	 * (`getEndAnnouncedAt()`), annoncée une fois à l'AMAP et aux producteurs du partage qui ne
	 * l'apprennent pas à leur propre fermeture : la marque et l'événement de webhook ensemble
	 * (`shop\DateLib::markEndEmailed()`), puis la notification, et l'e-mail de la boutique, qui compte
	 * toutes les ventes de la date. Un tel producteur qui a des ventes sur la date reçoit aussi le
	 * sien, qui compte les siennes (`getStructuresSelling()`), à cet instant et non à la fermeture de
	 * la date : une vente qu'il reçoit ensuite n'est comptée dans aucun e-mail.
	 *
	 * Un producteur de `getEndAnnouncedByProducer()` en est écarté, annoncé ou non : il reçoit la
	 * sienne à sa fermeture (`announceEndedByProducers()`). Personne ne reçoit plus « Pas de commande ».
	 *
	 * Les dates sont celles du passage, après la boucle des producteurs : les ventes nées dans ce
	 * passage précèdent l'annonce. `ordersDeadline` y est posé par `getEndAnnouncedByProducer()`.
	 *
	 * Une AMAP sans boutique en ligne n'a ni notification ni événement de webhook de fin des commandes :
	 * son bureau reçoit à la place le récapitulatif de la veille (`sendEve()`), au plus tard après la
	 * fermeture de ses commandes par date. Les producteurs du partage reçoivent la leur.
	 *
	 * @param array<int, array<int, array>> $terms les termes, par distribution puis par rattachement
	 * @param array<int, array<int, DistributionHolder>> $announced par distribution puis par rattachement
	 */
	private static function announceEndedByDistributions(\Collection $cDistribution, \Collection $cProducer, \Collection $cShopDate, array $terms, array $announced, string $now): void {

		foreach($cDistribution as $distributionId => $eDistribution) {

			$eShopDate = $cShopDate[$eDistribution['shopDate']['id']];

			if(
				$eShopDate['orderEndEmailedAt'] !== NULL or
				$eShopDate['shop']['status'] === \shop\Shop::DELETED
			) {
				continue;
			}

			$endAt = self::getEndAnnouncedAt($eDistribution, $terms[$distributionId] ?? []);

			if($endAt === NULL or $endAt > $now) {
				continue;
			}

			$producers = array_map(fn(int $producerId) => $cProducer[$producerId]['producer']['id'], array_keys($announced[$distributionId] ?? []));

			$cShare = $eShopDate['shop']['shared'] ? \shop\ShareLib::getByShop($eShopDate['shop']) : new \Collection();
			$cStructure = \shop\DateLib::getStructuresByShare($eShopDate, $cShare);

			$shop = $eShopDate['structure']->conf(Configuration::class)->hasFeature('shop');

			$cStructure = $cStructure->find(fn(\structure\Structure $eStructure) => (
				in_array($eStructure['id'], $producers, TRUE) === FALSE and
				($shop or $eStructure->is($eShopDate['structure']) === FALSE)
			));

			// La marque est une ligne de l'AMAP : elle s'ouvre, sans migrer, le temps de la poser.
			$marked = \structure\StructureLib::keepConnection(function() use($eShopDate, $cStructure) {

				\structure\StructureLib::connectDatabase(\structure\StructureLib::getById($eShopDate['structure']['id'], ['id', 'type', 'version']), migrate: FALSE);

				return \shop\DateLib::markEndEmailed($eShopDate, $cStructure);

			});

			if($marked === FALSE) {
				continue;
			}

			\shop\NotificationLib::dateEnded($eShopDate, $cStructure);

			if($eShopDate['shop']['emailEndDate']) {

				$to = $eShopDate['shop']['email'] ?? $eShopDate['structure']['legalEmail'];

				if($shop) {
					\shop\DateLib::sendEndEmail($eShopDate, new \structure\Structure(), $to);
				} else {
					self::sendEve($eDistribution, $eShopDate, $to);
				}

				foreach(self::getStructuresSelling($eShopDate, $cStructure) as $eStructure) {
					\shop\DateLib::sendEndEmail($eShopDate, $eStructure, $eStructure['legalEmail']);
				}

			}

		}

	}

	/**
	 * Le récapitulatif de la veille, au bureau d'une AMAP sans boutique en ligne : les ventes de la
	 * distribution et les produits à distribuer, comptés comme l'e-mail de fin des commandes
	 * (`shop\DateLib::getEndSummary()`). Une distribution sans vente n'envoie rien.
	 */
	private static function sendEve(Distribution $eDistribution, \shop\Date $eShopDate, string $to): void {

		[$sales, $cItem] = \shop\DateLib::getEndSummary($eShopDate, new \structure\Structure());

		if($sales['number'] === 0) {
			return;
		}

		new \mail\SendLib()
			->setTo($to)
			->setContent(...MailUi::getEveMail($eDistribution, $eShopDate, $sales, $cItem))
			->send();

	}

	/**
	 * Les structures de `$cStructure` qui ont à la date une vente que l'e-mail de fin des commandes
	 * compte (`shop\DateLib::sendEndEmail()`) : sans terme sur la date, aucune naissance n'écrit à ces
	 * producteurs, et un producteur qui n'a rien à livrer ne reçoit pas « Pas de commande ».
	 */
	private static function getStructuresSelling(\shop\Date $eShopDate, \Collection $cStructure): \Collection {

		$selling = \selling\Sale::model()
			->whereShopDate($eShopDate)
			->whereStructure('IN', $cStructure)
			->whereProfile(\selling\Sale::SALE)
			->wherePreparationStatus('IN', [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED, \selling\Sale::DELIVERED])
			->group('structure')
			->getColumn('structure')
			->getIds();

		return $cStructure->find(fn(\structure\Structure $eStructure) => in_array($eStructure['id'], $selling, TRUE));

	}

	/**
	 * Livre les ventes de toutes les distributions d'AMAP passées, sur tout le parc
	 * (`page/cron/sale.p.php`).
	 */
	public static function deliverDue(): void {
		self::deliverDueBy(new DistributionModel());
	}

	/** La même livraison, bornée aux distributions d'une AMAP : un décor qui fait passer le temps n'écrit que sur la sienne. */
	public static function deliverDueByAmap(\structure\Structure $eStructureAmap): void {

		$eStructureAmap->expects(['id']);

		self::deliverDueBy(new DistributionModel()->whereAmap($eStructureAmap));
	}

	/**
	 * Une vente d'AMAP passe livrée le lendemain de sa distribution, qu'elle soit confirmée ou préparée,
	 * que le panier ait été retiré ou non : un panier non retiré reste dû au contrat (arbitré
	 * le 16/10). Le passage est celui du bouton « Livrer » : `\selling\SaleLib::update()` signe la
	 * vente privée, ce qui ne se défait pas, et débite la cagnotte (`debitWalletByDelivery()`).
	 *
	 * La requête est une seule, toute dans la base commune : les ventes de toutes les dates de boutique
	 * qu'une distribution active porte. Rien ne marque le passage : une vente livrée sort de la
	 * lecture, celle qui reste confirmée y revient à l'heure suivante, ce qui rend la tâche idempotente
	 * et rattrape un passage manqué.
	 *
	 * Deux refus laissent la vente confirmée, que le producteur livre lui-même :
	 * - l'état de la vente, celui que le bouton et l'API lisent (`acceptStatusDelivered()`) : vente
	 *   clôturée, en lecture seule, partagée, de composition, de marché, ou dont le remboursement Stripe
	 *   est parti ;
	 * - une structure productrice qui doit des informations légales et ne les a pas données,
	 *   écartée avant l'appel parce que `updatePreparationStatusCollection()` refuserait le lot entier
	 *   sur la première vente qu'il lit.
	 *   Ses ventes n'ont pas d'âge limite (arbitré le 16/10) : le jour où elle remplit sa
	 *   fiche légale, le passage suivant livre d'un coup toutes celles des dates passées, signées et
	 *   débitées de la cagnotte, puisque ces paniers ont bien été livrés.
	 *
	 * ⚠️ Les ventes se passent par structure, jamais en un lot mêlé : `updatePreparationStatusCollection()`
	 * ne vérifie les informations légales que sur la structure de la première vente.
	 *
	 * Un refus se trace aux passages de minuit du lendemain et du surlendemain de la distribution, et
	 * pas aux autres : la tâche passe toutes les heures et le refus ne se lève pas tout seul, et le
	 * second passage absorbe un passage de minuit manqué.
	 *
	 * Une exception levée pendant le passage d'une structure arrête la tâche, et les structures
	 * suivantes attendent l'heure d'après (arbitré le 16/10) : c'est un bogue, à lire dans
	 * les erreurs, et aucun `catch` ne le masque.
	 */
	private static function deliverDueBy(DistributionModel $mDistribution): void {

		// Sur tout le parc, sans structure ouverte, puis chaque structure productrice s'ouvre, en migrant comme
		// `StructureLib::runAll()`, le temps de passer ses ventes livrées.
		$cSale = self::applyAmapDue(\selling\Sale::model(), $mDistribution, \Clock::date())
			->select(\selling\Sale::getSelection())
			->sort('id')
			->getCollection();

		$traceFrom = (\Clock::timeOfDay() < '01:00:00') ? date('Y-m-d', \Clock::shift('-2 days')) : NULL;

		$ccSale = [];
		$shopDatesTraced = [];
		$salesRefused = [];

		foreach($cSale as $eSale) {

			$structureId = $eSale['structure']['id'];
			$shopDateId = $eSale['shopDate']['id'];
			$traced = ($traceFrom !== NULL and $eSale['shopDate']['deliveryDate'] >= $traceFrom);

			if($eSale->acceptStatusDelivered() === FALSE) {

				if($traced) {
					$salesRefused[$shopDateId][] = $eSale['id'];
				}

				continue;

			}

			$ccSale[$structureId] ??= new \Collection();
			$ccSale[$structureId][$eSale['id']] = $eSale;

			if($traced) {
				$shopDatesTraced[$structureId][$shopDateId] = $shopDateId;
			}

		}

		foreach($salesRefused as $shopDateId => $sales) {
			trigger_error('Ventes d\'AMAP #'.implode(', #', $sales).' non livrées sur la date #'.$shopDateId.', refusées par leur état');
		}

		foreach($ccSale as $structureId => $cSaleStructure) {

			if($cSaleStructure->first()['structure']->isLegalInfo() === FALSE) {

				if(isset($shopDatesTraced[$structureId])) {
					trigger_error('Ventes d\'AMAP non livrées pour la structure #'.$structureId.' sur la date #'.implode(', #', $shopDatesTraced[$structureId]).', refusées par structure\\Structure::notLegal');
				}

				continue;

			}

			\structure\StructureLib::keepConnection(function() use($structureId, $cSaleStructure) {

				\structure\StructureLib::connectDatabase(\structure\StructureLib::getById($structureId, ['id', 'type', 'version']));

				\selling\SaleLib::updatePreparationStatusCollection($cSaleStructure, \selling\Sale::DELIVERED);

			});

		}

	}

	/**
	 * Les ventes que la tâche de nuit passe livrées, sur les distributions de `$mDistribution` : celles
	 * d'une date de boutique qu'une distribution active porte, encore confirmées ou préparées.
	 * `$before` borne le jour de la date, exclu ; `NULL` garde aussi les dates à venir, ce que
	 * l'accueil d'un producteur annonce (`DashboardLib::getLegal()`). La tâche et l'accueil lisent
	 * ainsi la même population, et l'accueil ne peut pas annoncer une vente que la tâche ne verrait pas.
	 *
	 * La vente mère d'une commande passée sur la boutique collective de l'AMAP n'en est pas : elle ne
	 * change jamais d'état, ce sont les ventes filles, une par producteur, qui se livrent.
	 *
	 * La distribution est citée en `t`, la date de boutique en `s` : une distribution qui cite à son
	 * tour une requête prend un troisième préfixe.
	 */
	public static function applyAmapDue(\selling\SaleModel $mSale, DistributionModel $mDistribution, ?string $before): \selling\SaleModel {

		$mDistribution
			->select('shopDate')
			->whereStatus(Distribution::ACTIVE);

		$mShopDate = new \shop\DateModel()
			->select('id')
			->whereId('IN', $mDistribution->getSql('t'))
			->whereDeliveryDate('<', $before, if: $before !== NULL);

		return $mSale
			->wherePreparationStatus('IN', [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED])
			->whereProfile('!=', \selling\Sale::SHARED)
			->whereShopDate('IN', $mShopDate->getSql());

	}

	const SERVED = 'served';
	const LOCKED = 'locked';
	const PENDING = 'pending';
	const UNSERVED = 'unserved';

	/**
	 * L'état des ventes d'une date, tel que l'onglet Distributions d'un contrat le dit
	 * (`fillSalesStates()`).
	 */
	const SALES_DELIVERED = 'delivered';
	const SALES_CREATED = 'created';
	const SALES_DUE = 'due';
	const SALES_SCHEDULED = 'scheduled';

	/**
	 * Ce que la fiche de la date et le panneau de ses ventes affichent, posé sur la distribution qui les
	 * porte : huit chiffres et les trois collections qui les détaillent.
	 *
	 * Les chiffres ne se recomptent pas sur les collections à l'affichage : une somme dans une UI est
	 * un calcul, et une `Collection` n'a qu'un curseur, donc la parcourir deux fois arrêterait la
	 * boucle de l'appelant. Les collections, elles, sont posées déjà regroupées et déjà triées dans
	 * l'ordre où l'écran les lit, pour que la vue n'ait ni à regrouper, ni à filtrer, ni à trier.
	 *
	 * Les deux chiffres des ventes lisent les lignes qu'une souscription a produites, et non les
	 * ventes de la date : une vente peut porter en plus des achats de boutique, et une vente de la
	 * date peut n'être que de la boutique. La bande dit ce que les contrats ont produit, donc elle
	 * compte les ventes qui portent au moins une de ces lignes et somme ces lignes seules (arbitrage
	 * du 30/09). Ce que le geste n'a pas fait naître se voit par le lien vers la date, pas par la
	 * bande.
	 *
	 * `pendingCustomers` compte des adhérents et non des ventes à naître, et l'écart est admis :
	 * l'adhérent dont la ligne rejoint une vente déjà ouverte y entre comme les autres, alors que le
	 * geste n'écrira pour lui qu'une ligne de plus, sans vente ni numéro de document.
	 *
	 * Les deux lectures se gardent toutes les deux, et aucune ne se déduit de l'autre en PHP : les
	 * engagements de la date donnent les rangs du tableau, l'anti-join de
	 * `SubscriptionDistributionLib::selectMissing()` donne ce qu'il reste à faire, et ce qu'une vente
	 * annulée fait de son engagement n'est pas le même des deux côtés.
	 *
	 * L'ordre des trois états n'est pas indifférent, et c'est ici qu'il se décide : servi d'abord,
	 * bloqué ensuite, à servir enfin. Un adhérent dont la vente s'est fermée après que sa ligne y a
	 * été écrite reste servi, le refus d'une ligne de plus ne retirant rien de ce qui est déjà
	 * livré ; l'ordre inverse l'afficherait bloqué sur un travail déjà fait.
	 *
	 * `eSale` ne désigne pas la même vente selon l'état du rang, et c'est voulu : le rang servi porte la
	 * vente qui tient ses lignes, le rang à servir celle que le geste compléterait, le rang bloqué celle
	 * qui refuse. Les trois répondent à la question que l'écran pose à cet endroit, « quelle vente
	 * ouvrir », et aucune ne répond pour les deux autres.
	 *
	 * Le motif du refus voyage avec le rang, et c'est `selling` qui le nomme
	 * (`\selling\Sale::getCreateItemsRefusal()`) : les quatre raisons de refuser une ligne de plus
	 * sont à lui, un compte n'en porte aucune, et l'UI ne les déduit pas. Il est posé sur le rang même
	 * quand l'état est « servi », parce qu'il ne dit pas l'état du rang mais celui de sa vente : une
	 * vente fermée après coup refuse bien une ligne de plus, et ce qui décide de ce que l'écran en
	 * montre est `state`, jamais `saleRefusal` seul.
	 *
	 * `cProduct` et `cProductPending` portent la même forme sur deux populations, tout ce qui est
	 * engagé et ce que le geste écrira. Deux agrégations et non une agrégation filtrée : pour un
	 * adhérent servi sur l'un de ses deux paniers, la quantité engagée sur la date et la quantité
	 * qu'il reste à lui servir ne sont pas la même, et le panneau de confirmation doit annoncer la
	 * seconde.
	 *
	 * ⚠️ Les montants n'arrondissent qu'une fois, à la pose, et c'est ce qui les rend comparables :
	 * `pendingAmount` additionne `unitPrice × number` par ligne d'engagement quand `salesAmount`
	 * l'additionne par ligne de vente, et une souscription à la fois engagée sur la date et receveuse
	 * d'un report donne deux lignes d'engagement pour une seule ligne de vente (R-29). Les deux
	 * sommes portent donc les mêmes produits regroupés autrement, et un `round()` posé dans l'une ou
	 * l'autre boucle arrondirait sur deux découpes différentes : `amapSubscription.unitPrice` est
	 * `decimal(10, 4)` (`amap.yml`), donc l'écart se voit au centime dès que le prix passe deux
	 * décimales, et la bande annoncerait un montant avant le geste et un autre après sur les mêmes
	 * données. Le total que le panneau affiche est pour cette raison `pendingAmount` et non la somme
	 * des rangs qu'il montre, chacun arrondi pour lui-même.
	 *
	 * ⚠️ Ce chiffre n'est un montant TTC que tant que la vente est `INCLUDING`,
	 * `Item::getUnitPriceIncludingVat()` rendant alors
	 * `unitPrice` tel quel (`selling/module/Item.e.php:46`) ; il serait hors taxe sur un adhérent dont
	 * la vente part en `EXCLUDING`, où la même méthode multiplie par le taux (`:45`). Trancher suppose
	 * de dire si le prix d'un contrat AMAP est un prix hors taxe, ce qui est une question de produit et
	 * non de calcul.
	 *
	 * Appelée sur les seules dates dont la fiche s'affiche : la prochaine à l'ouverture de l'écran, une
	 * suivante quand le producteur l'ouvre, et les dates des onglets de l'onglet Distributions d'un
	 * contrat, que `fillSalesRowsByDistributions()` lit ensemble : précharger toutes les dates ferait
	 * payer chacune à l'ouverture, pour une fiche que le producteur n'ouvre pas. Le coût suit les requêtes racines
	 * de cet arbre, et chacune de leurs sous-sélections déléguées part en requête de plus : c'est
	 * pourquoi les souscriptions se lisent ici avec ce que la fiche et le panneau affichent, l'adhérent,
	 * le produit, le prix et la quantité, et non avec `Subscription::getSelection()`, dont le contrat,
	 * les deux autres adhérents et le point de retrait coûtaient sept requêtes par passe. Seul le nom
	 * du point y est revenu, une requête par passe, parce que le rang le dit quand le producteur sert
	 * plusieurs points (G11-04), et le mode de règlement du contrat, une requête par passe, parce que
	 * le prix d'un panier en dépend (G11-03c, `aggregateCustomers()`).
	 *
	 * Les absents de la date et les reports qu'elle reçoit sont nommés sur les rangs
	 * (`groupAbsentByProduct()`, `fillPostponed()`) : ce que la fiche dit d'une date, c'est qui vient,
	 * qui ne vient pas, et qui vient à la place d'une autre date.
	 *
	 * `salesDueAt` est le jour où la tâche créera les ventes qui restent (`getDueAtAhead()`), celui que
	 * la bande d'une date pas encore ouverte annonce.
	 *
	 * Bornée à un contrat, chaque population ne garde que les souscriptions de ce contrat, et les
	 * ventes ne comptent que leurs lignes : c'est la fiche de l'onglet Distributions du contrat, qui
	 * dit ce que ce contrat a servi et ce qu'il reste à lui servir. Une même vente portant les lignes
	 * de tous les contrats de l'adhérent sur la date, elle compte dans chaque contrat qui y a une
	 * ligne. Le geste, lui, ne se borne pas : `createByDistribution()` lit la date entière, et
	 * `pendingCustomersDate` compte les adhérents qu'il servirait, pour le nommer.
	 */
	public static function fillSales(Producer $eProducer, Distribution $eDistribution, Contract $eContract = new Contract()): void {

		self::fillSalesRowsByDistributions($eProducer, new \Collection([$eDistribution['id'] => $eDistribution]), $eContract);

	}

	/**
	 * `fillSales()` sur plusieurs dates d'un même producteur, chaque lecture faite une fois pour toutes :
	 * l'onglet Distributions d'un contrat montre une fiche par onglet, et une fiche ne doit pas coûter
	 * ses lectures à chaque date.
	 *
	 * Les dates partagent alors les délégués qu'une lecture hydrate une seule fois pour toutes ses
	 * lignes, l'adhérent et le produit, et chaque date pose ses rangs sur les siens. C'est pourquoi
	 * `aggregateCustomers()` et `groupByProduct()` détachent l'adhérent et le produit à leur découverte :
	 * sans quoi la dernière date écrirait ses rangs sur la fiche des précédentes.
	 *
	 * ⚠️ `$cDistribution` doit être indexée par identifiant, chaque date étant une date du producteur :
	 * les lectures rangent leurs lignes par date, et c'est cet index qui les rend.
	 */
	public static function fillSalesRowsByDistributions(Producer $eProducer, \Collection $cDistribution, Contract $eContract = new Contract()): void {

		$eProducer->expects(['producer']);

		if($cDistribution->empty()) {
			return;
		}

		$propertiesSubscription = [
			'customerProducer' => ['firstName', 'lastName', 'name', 'status'],
			'product' => ['name', 'vignette', 'profile'],
			'shopPoint' => ['name'],
			'contract' => ['paymentMode', 'invoicing'],
			'unitPrice', 'number', 'paymentMode', 'invoicing'
		];

		$cProducer = new \Collection([$eProducer['id'] => $eProducer]);

		$ccSubscriptionDistributionPending = SubscriptionDistributionLib::getMissingByProducersAndDistributions($cProducer, $cDistribution, $propertiesSubscription);
		$ccSubscriptionDistributionEngaged = SubscriptionDistributionLib::getEngagedByProducersAndDistributions($cProducer, $cDistribution, $propertiesSubscription);
		$ccSubscriptionDistributionAbsent = SubscriptionDistributionLib::getAbsentByProducerAndDistributions($eProducer, $cDistribution, $propertiesSubscription);

		foreach($ccSubscriptionDistributionAbsent as $cSubscriptionDistributionAbsent) {
			DistributionLib::fillWithYear($cSubscriptionDistributionAbsent->getColumnCollection('postponedTo'));
		}

		$ccSale = self::getByDistributions($eProducer['producer'], $cDistribution);
		$ccItem = self::getSubscriptionItemsByShopDates($ccSale, $eContract);
		$ccItemDate = $eContract->notEmpty() ? self::getSubscriptionItemsByShopDates($ccSale) : new \Collection();

		ContractLib::fillOrdersDeadline($cDistribution, $cProducer);

		foreach($cDistribution as $distributionId => $eDistribution) {

			$eDistribution->expects(['shopDate']);

			$shopDateId = $eDistribution['shopDate']['id'];
			$cSale = $ccSale[$shopDateId] ?? new \Collection();

			$cSubscriptionDistributionPendingDate = $ccSubscriptionDistributionPending[$distributionId] ?? new \Collection();
			$cSubscriptionDistributionEngagedDate = $ccSubscriptionDistributionEngaged[$distributionId] ?? new \Collection();
			$cSubscriptionDistributionAbsent = self::filterByContract($ccSubscriptionDistributionAbsent[$distributionId] ?? new \Collection(), $eContract);

			// Le geste sert la date entière, donc il se nomme sur les adhérents de la date, comptés sur les
			// lectures de la date avant que le contrat ne les borne.
			if($eContract->notEmpty()) {
				$eDistributionDate = clone $eDistribution;
				self::fillSalesFigures($eDistributionDate, self::aggregateCustomers($cSubscriptionDistributionPendingDate), self::aggregateCustomers($cSubscriptionDistributionEngagedDate), $cSale, $ccItemDate[$shopDateId] ?? new \Collection());
				$eDistribution['pendingCustomersDate'] = $eDistributionDate['pendingCustomers'];
			}

			$cSubscriptionDistributionEngaged = self::filterByContract($cSubscriptionDistributionEngagedDate, $eContract);

			$cCustomerPending = self::aggregateCustomers(self::filterByContract($cSubscriptionDistributionPendingDate, $eContract))->sort('name', natural: TRUE);
			$cCustomerEngaged = self::aggregateCustomers($cSubscriptionDistributionEngaged)->sort('name', natural: TRUE);
			$cCustomerAbsent = self::aggregateCustomers($cSubscriptionDistributionAbsent)->sort('name', natural: TRUE);

			self::fillSalesFigures($eDistribution, $cCustomerPending, $cCustomerEngaged, $cSale, $ccItem[$shopDateId] ?? new \Collection());

			$cProduct = self::groupByProduct($cCustomerEngaged);

			self::fillPostponed($cProduct, $cSubscriptionDistributionEngaged, $eDistribution);

			$eDistribution['cCustomer'] = $cCustomerEngaged;
			$eDistribution['cProduct'] = self::groupAbsentByProduct($cProduct, $cCustomerAbsent, $cSubscriptionDistributionAbsent);
			$eDistribution['cProductPending'] = self::groupByProduct($cCustomerPending, self::PENDING);

			if($eContract->empty()) {
				$eDistribution['pendingCustomersDate'] = $eDistribution['pendingCustomers'];
			}

		}

		// Le délai se lit sans garde dès qu'un adhérent reste à servir : il porte un engagement, que la
		// lecture des délais range sous la date (`fillSalesStates()`). Il se lit après la boucle, une fois
		// pour les dates qui en ont besoin : la lecture parcourt `$cDistribution`, et un parcours imbriqué
		// d'une même collection arrêterait le premier.
		$cDistributionPending = $cDistribution->find(fn(Distribution $eDistribution) => $eDistribution['pendingCustomers'] > 0);
		$terms = $cDistributionPending->empty() ? [] : SubscriptionDistributionLib::getSaleTerms($cProducer, $cDistributionPending);

		foreach($cDistribution as $distributionId => $eDistribution) {
			$eDistribution['salesDueAt'] = ($eDistribution['pendingCustomers'] > 0) ? self::getDueAtAhead($eDistribution['shopDate'], $terms[$distributionId][$eProducer['id']]) : NULL;
		}

	}

	/**
	 * Les chiffres de la bande sur la prochaine date de chacune de ces AMAP, en un nombre de requêtes
	 * qui ne dépend pas du nombre d'AMAP : la liste des AMAP qu'une structure livre en montre une par
	 * carte (A1-cartes), et la forme d'une date à la fois y coûtait 315 requêtes pour onze cartes,
	 * contre 13 ici quel que soit le nombre d'AMAP (mesuré sur la 6521 le 01/10).
	 *
	 * Les quatre populations sont celles de `fillSales()`, lues une fois pour toutes les dates puis
	 * partagées en PHP, et la décision est la même méthode, `fillSalesFigures()` : deux écritures de
	 * l'ordre servi, bloqué, à servir divergeraient le jour où un statut s'ajoute, et la carte
	 * annoncerait alors des ventes que le panneau de la fiche refuse d'écrire. Le test qui tient les
	 * deux écrans d'accord est `SaleTest::testTheCardAndTheSheetAgreeOnTheFigures()`.
	 *
	 * Ce qui ne se lit pas ici, c'est ce que seule la fiche affiche ou que seul le geste écrit : les
	 * rangs du tableau, les produits à recharger pour `selling`, le contrôle de l'adhérent sur la
	 * ligne. La souscription se lit donc avec l'adhérent, le prix, la quantité et le mode de règlement,
	 * qui fixe le prix d'un panier, tout ce que la décision compte, et les ventes avec les colonnes que
	 * lit `\selling\Sale::getCreateItemsRefusal()`. La carte ne nomme pas l'adhérent bloqué, mais elle le
	 * compte quand même : sans le refus, il passerait pour une vente à créer.
	 *
	 * Bornée à un contrat, elle compte comme `fillSales()` borné : les engagements et les lignes de ce
	 * contrat seuls (`fillSalesStates()`).
	 *
	 * ⚠️ `$cDistribution` doit être indexée par identifiant, chaque date étant celle d'un des
	 * producteurs de `$cProducer` : la lecture des engagements range ses lignes par date, et c'est cet
	 * index qui les rend.
	 */
	public static function fillSalesByDistributions(\structure\Structure $eStructure, \Collection $cProducer, \Collection $cDistribution, Contract $eContract = new Contract()): void {

		if($cDistribution->empty()) {
			return;
		}

		$propertiesSubscription = ['customerProducer', 'contract' => ['paymentMode', 'invoicing'], 'unitPrice', 'number', 'paymentMode', 'invoicing'];

		$ccSubscriptionDistributionPending = SubscriptionDistributionLib::getMissingByProducersAndDistributions($cProducer, $cDistribution, $propertiesSubscription);
		$ccSubscriptionDistributionEngaged = SubscriptionDistributionLib::getEngagedByProducersAndDistributions($cProducer, $cDistribution, $propertiesSubscription);

		$ccSale = self::selectByStructure($eStructure, ['id', 'customer', 'shopDate', 'profile', 'invoice', 'preparationStatus', 'deliveredAt'])
			->whereShopDate('IN', $cDistribution->getColumnCollection('shopDate'))
			->getCollection(NULL, NULL, ['shopDate', 'customer']);

		$ccItem = self::getSubscriptionItemsByShopDates($ccSale, $eContract);

		foreach($cDistribution as $distributionId => $eDistribution) {

			$shopDateId = $eDistribution['shopDate']['id'];

			self::fillSalesFigures(
				$eDistribution,
				self::aggregateCustomers(self::filterByContract($ccSubscriptionDistributionPending[$distributionId] ?? new \Collection(), $eContract)),
				self::aggregateCustomers(self::filterByContract($ccSubscriptionDistributionEngaged[$distributionId] ?? new \Collection(), $eContract)),
				$ccSale[$shopDateId] ?? new \Collection(),
				$ccItem[$shopDateId] ?? new \Collection()
			);

		}

		ContractLib::fillOrdersDeadline($cDistribution, $cProducer);

	}

	/**
	 * Le premier instant où les ventes d'une date naissent, celui à partir duquel la tâche les crée
	 * (`createDueByDistributions()`). `$term` est celui que `SubscriptionDistributionLib::getSaleTerms()`
	 * donne au couple.
	 *
	 * C'est le plus tardif de deux instants. R8 : la livraison moins le délai du producteur, au début
	 * de ce jour-là, sans rien devoir à la fenêtre de commande de l'AMAP. Et la date limite de
	 * l'adhérent (`Contract::getDeadline()`), dépassée : une vente née plus tôt fermerait la ligne
	 * qu'il peut encore changer (`SubscriptionDistributionProductLib::getClosed()`). Une date sans date
	 * limite garde R8 seul.
	 */
	public static function getDueAt(\shop\Date $eShopDate, array $term): string {

		$dueAt = new \DateTimeImmutable($eShopDate['deliveryDate'])->modify('-'.$term['saleDelay'].' days')->format('Y-m-d H:i:s');

		if($term['deadline'] !== NULL) {
			$dueAt = max($dueAt, new \DateTimeImmutable($term['deadline'])->modify('+1 second')->format('Y-m-d H:i:s'));
		}

		return $dueAt;

	}

	/**
	 * Le jour où la tâche créera les ventes d'une date (`getDueAt()`) tant que l'instant est à venir,
	 * `NULL` une fois arrivé. La colonne Ventes de l'onglet Distributions du contrat et la branche
	 * Ventes de la fiche l'annoncent par les mêmes mots, donc par ce seul calcul.
	 */
	public static function getDueAtAhead(\shop\Date $eShopDate, array $term): ?string {

		$dueAt = self::getDueAt($eShopDate, $term);

		return ($dueAt > \Clock::datetime()) ? substr($dueAt, 0, 10) : NULL;

	}

	/**
	 * L'état des ventes de chaque date d'un contrat, pour la colonne Ventes de son onglet
	 * Distributions : `salesState`, l'une des constantes `SALES_*` ou `NULL` quand il n'y a rien à
	 * dire, et `salesDueAt`, le jour où la tâche les créera quand ce jour est encore à venir.
	 *
	 * Les chiffres sont ceux de la carte de l'AMAP et de la branche Ventes de la fiche
	 * (`fillSalesByDistributions()`), bornés au contrat comme la fiche de son onglet : la colonne et la
	 * fiche ouverte au clic sur la date disent alors le même état. Une même vente portant les lignes
	 * de tous les contrats de l'adhérent (R-29), elle fait l'état de chaque contrat qui y a une ligne.
	 *
	 * - une date passée dont toutes les ventes sont livrées est livrée, et créée tant qu'une reste à
	 *   livrer : la tâche les livre le lendemain (`deliverDue()`), et une vente qu'elle refuse attend le
	 *   producteur. Sans vente, elle ne dit rien, puisqu'une date passée ne se rattrape plus (R7,
	 *   `DistributionLib::getForSales()`) ;
	 * - une date à venir qui laisse des adhérents à servir est à créer, et le jour de la création
	 *   est celui de la tâche (`createDueByDistributions()`), que `getDueAt()` décide. Ce jour arrivé,
	 *   elles sont dues : la tâche les crée à son prochain passage, et le producteur peut les créer
	 *   lui-même depuis la fiche de la date ;
	 * - une date à venir servie entièrement porte des ventes créées.
	 *
	 * ⚠️ `$cDistribution` est indexée par identifiant, pour la même raison que
	 * `fillSalesByDistributions()`, et le délai se lit sans garde : une date qui laisse un adhérent à
	 * servir porte un engagement, que la lecture des délais range sous elle.
	 */
	public static function fillSalesStates(Producer $eProducer, \Collection $cDistribution, Contract $eContract): void {

		$eProducer->expects(['producer']);

		if($cDistribution->empty()) {
			return;
		}

		$cProducer = new \Collection([$eProducer['id'] => $eProducer]);

		self::fillSalesByDistributions($eProducer['producer'], $cProducer, $cDistribution, $eContract);

		$terms = SubscriptionDistributionLib::getSaleTerms($cProducer, $cDistribution);

		foreach($cDistribution as $distributionId => $eDistribution) {

			$eShopDate = $eDistribution['shopDate'];

			$eDistribution['salesDueAt'] = NULL;

			if($eShopDate->isPast()) {

				if($eDistribution['salesCount'] === 0) {
					$eDistribution['salesState'] = NULL;
				} else if($eDistribution['salesDelivered'] === $eDistribution['salesCount']) {
					$eDistribution['salesState'] = self::SALES_DELIVERED;
				} else {
					$eDistribution['salesState'] = self::SALES_CREATED;
				}

			} else if($eDistribution['pendingCustomers'] > 0) {

				$dueAt = self::getDueAtAhead($eShopDate, $terms[$distributionId][$eProducer['id']]);

				$eDistribution['salesState'] = ($dueAt === NULL) ? self::SALES_DUE : self::SALES_SCHEDULED;
				$eDistribution['salesDueAt'] = $dueAt;

			} else if($eDistribution['salesCount'] > 0) {

				$eDistribution['salesState'] = self::SALES_CREATED;

			} else {

				$eDistribution['salesState'] = NULL;

			}

		}

	}

	/**
	 * La décision, adhérent par adhérent, et les chiffres qu'elle donne, posés sur la distribution.
	 *
	 * Sortie de `fillSales()` pour être appelée aussi par `fillSalesByDistributions()`, et c'est sa
	 * seule raison d'être une méthode : les deux écrans qui parlent d'une même date doivent compter
	 * de la même façon, et une seule écriture est ce qui le garantit. Ce qu'elle reçoit est ce que
	 * `fillSales()` lit pour une date : les adhérents à servir et les adhérents engagés, regroupés par
	 * `aggregateCustomers()`, les ventes de la date indexées par adhérent, et les lignes que les
	 * souscriptions y ont produites.
	 *
	 * Elle pose aussi l'état, la vente et le refus sur chaque adhérent, que seule la fiche lit : les
	 * poser coûte une affectation, et les sauter pour la liste ferait de la décision deux chemins.
	 *
	 * `engagedNumber` et `engagedAmount` totalisent les rangs du panneau des ventes, servis et bloqués
	 * compris : ce sont les adhérents engagés, les absents venant d'une autre population, sans
	 * quantité ni montant à la date. Le montant est arrondi une fois, comme `pendingAmount`.
	 *
	 * L'adhérent dont aucune ligne n'est plus servie (`SubscriptionDistribution::getUnservedSql()`),
	 * parce que le producteur a annulé ou supprimé sa vente, n'est ni servi ni à servir : la vente ne
	 * se recrée pas. Il garde son rang pour le dire, sans compter parmi les engagés ni dans les
	 * totaux, comme un absent.
	 */
	protected static function fillSalesFigures(Distribution $eDistribution, \Collection $cCustomerPending, \Collection $cCustomerEngaged, \Collection $cSale, \Collection $cItem): void {

		$salesAmount = 0.0;
		$saleIds = [];
		$saleIdsDelivered = [];

		// La vente qui porte les lignes de chaque adhérent, qui n'est pas toujours celle que `$cSale`
		// garde pour lui : cette dernière est indexée par adhérent après un tri par identifiant, donc
		// à deux ventes du même adhérent sur la même date elle garde la plus récente. C'est ce qu'il
		// faut pour décider si une ligne de plus passe, et c'est faux pour dire laquelle ouvrir.
		$cSaleServing = new \Collection();

		foreach($cItem as $eItem) {

			$saleIds[$eItem['sale']['id']] = TRUE;

			if($eItem['sale']['preparationStatus'] === \selling\Sale::DELIVERED) {
				$saleIdsDelivered[$eItem['sale']['id']] = TRUE;
			}
			$cSaleServing[$eItem['sale']['customer']['id']] = $eItem['sale'];

			$salesAmount += $eItem['unitPrice'] * $eItem['number'];

		}

		$pendingCustomers = 0;
		$pendingNumber = 0.0;
		$pendingAmount = 0.0;
		$pendingSalesCreated = 0;
		$pendingSalesCompleted = 0;
		$lockedCustomers = 0;
		$engagedNumber = 0.0;
		$engagedAmount = 0.0;

		$engagedCustomers = 0;

		foreach($cCustomerEngaged as $customerId => $eCustomerEngaged) {

			// La vente que le geste viserait pour cet adhérent : `createByDistribution()` lit la même
			// collection, par le même accesseur, et la complète dès qu'elle accepte une ligne de plus. C'est
			// donc elle qui décide du refus, et elle que le rang nomme quand il reste à servir.
			$eSaleTarget = $cSale->offsetExists($customerId) ? $cSale[$customerId] : new \selling\Sale();
			$saleRefusal = $eSaleTarget->empty() ? NULL : $eSaleTarget->getCreateItemsRefusal();

			if($cCustomerPending->offsetExists($customerId) === FALSE and self::isUnserved($eCustomerEngaged)) {

				$state = self::UNSERVED;
				$eSale = new \selling\Sale();

			} else if($cCustomerPending->offsetExists($customerId) === FALSE) {

				$state = self::SERVED;

				// Le rang servi mène à la vente qui porte ses lignes, et non à la dernière vente de
				// l'adhérent sur cette date : un panier de boutique ouvert après coup prendrait sa place
				// dans `$cSale`, et l'écran enverrait vers une vente qui ne porte rien de cet engagement.
				$eSale = $cSaleServing->offsetExists($customerId) ? $cSaleServing[$customerId] : $eSaleTarget;

			} else if($saleRefusal !== NULL) {

				$state = self::LOCKED;
				$eSale = $eSaleTarget;

			} else {

				$state = self::PENDING;
				$eSale = $eSaleTarget;

			}

			$eCustomerEngaged['eSale'] = $eSale;
			$eCustomerEngaged['saleRefusal'] = $saleRefusal;
			$eCustomerEngaged['state'] = $state;

			if($state === self::UNSERVED) {
				continue;
			}

			$engagedCustomers++;
			$engagedNumber += $eCustomerEngaged['numberDistribution'];
			$engagedAmount += $eCustomerEngaged['amount'];

			if($state === self::SERVED) {
				continue;
			}

			// Le rang du panneau de création est un autre élément que celui du panneau des ventes, chargé
			// par une autre requête : l'état, la vente et le refus s'y posent aussi, et sa cellule `Vente`
			// nomme la vente que le geste complétera.
			$eCustomerPending = $cCustomerPending[$customerId];
			$eCustomerPending['state'] = $state;
			$eCustomerPending['eSale'] = $eSale;
			$eCustomerPending['saleRefusal'] = $saleRefusal;

			if($state === self::LOCKED) {
				$lockedCustomers++;
				continue;
			}

			$pendingCustomers++;
			$pendingNumber += $eCustomerPending['numberDistribution'];
			$pendingAmount += $eCustomerPending['amount'];

			// Les deux nombres que le panneau annonce, et qui ne se déduisent pas de `pendingCustomers` :
			// le geste crée une vente à qui n'en a pas et complète celle des autres.
			if($eSale->empty()) {
				$pendingSalesCreated++;
			} else {
				$pendingSalesCompleted++;
			}

		}

		$eDistribution['salesCount'] = count($saleIds);
		$eDistribution['salesDelivered'] = count($saleIdsDelivered);
		$eDistribution['salesAmount'] = round($salesAmount, 2);
		$eDistribution['engagedCustomers'] = $engagedCustomers;
		$eDistribution['engagedNumber'] = $engagedNumber;
		$eDistribution['engagedAmount'] = round($engagedAmount, 2);
		$eDistribution['pendingCustomers'] = $pendingCustomers;
		$eDistribution['pendingNumber'] = $pendingNumber;
		$eDistribution['pendingAmount'] = round($pendingAmount, 2);
		$eDistribution['pendingSalesCreated'] = $pendingSalesCreated;
		$eDistribution['pendingSalesCompleted'] = $pendingSalesCompleted;
		$eDistribution['lockedCustomers'] = $lockedCustomers;

	}

	/**
	 * Toutes les lignes d'engagement de l'adhérent sont non servies : aucune vente ne lui sert plus
	 * rien sur la date.
	 */
	private static function isUnserved(\selling\Customer $eCustomer): bool {

		foreach($eCustomer['cSubscription'] as $eSubscription) {
			foreach($eSubscription['cSubscriptionDistribution'] as $eSubscriptionDistribution) {
				if($eSubscriptionDistribution['unserved'] === FALSE) {
					return FALSE;
				}
			}
		}

		return TRUE;

	}

	/**
	 * Les rangs du tableau, un par produit et par adhérent, dans l'ordre où l'écran les affiche.
	 *
	 * Le rang est un adhérent **sous un produit** et non un adhérent : celui qui prend deux paniers
	 * différents paraît sous chacun, avec la quantité et le montant de ce panier-là. Deux
	 * souscriptions du même adhérent sur le même produit, elles, font un seul rang, deux contrats
	 * pouvant porter le même panier.
	 *
	 * Le produit porte la somme de ses rangs, ce que le producteur a à préparer (AmapJ J2) : posée
	 * ici, sur la population même des rangs, elle ne peut pas dire autre chose que la colonne
	 * « Produits », absences écartées et reports reçus compris comme dans `getTwoPasses()`. Le rang
	 * d'un adhérent non servi n'y compte pas : il n'y a rien à lui préparer.
	 *
	 * ⚠️ Le rang est un `clone` et non l'élément de l'adhérent : le même élément est partagé par
	 * référence entre les groupes, donc y poser la quantité d'un produit écraserait celle du
	 * précédent. `ArrayObject` recopie son tableau au `clone`, les objets qu'il porte restant
	 * partagés, ce qui est exactement ce qu'on veut ici.
	 */
	protected static function groupByProduct(\Collection $cCustomer, ?string $state = NULL): \Collection {

		$cProduct = new \Collection();

		foreach($cCustomer as $eCustomer) {

			if($state !== NULL and $eCustomer['state'] !== $state) {
				continue;
			}

			foreach($eCustomer['cSubscription'] as $eSubscription) {

				$productId = $eSubscription['product']['id'];

				if($cProduct->offsetExists($productId) === FALSE) {
					// Le produit est détaché à sa découverte, comme l'adhérent dans `aggregateCustomers()` :
					// une lecture hydrate une seule fois le délégué pour toutes ses lignes, dates comprises,
					// et le groupe de chaque date se pose sur le sien.
					$eProductNew = clone $eSubscription['product'];
					$eProductNew['cCustomer'] = new \Collection();
					$eProductNew['numberDistribution'] = 0.0;
					$cProduct[$productId] = $eProductNew;
				}

				if($eCustomer['state'] !== self::UNSERVED) {
					$cProduct[$productId]['numberDistribution'] += $eSubscription['numberDistribution'];
				}

				$cCustomerProduct = $cProduct[$productId]['cCustomer'];

				if($cCustomerProduct->offsetExists($eCustomer['id'])) {

					$cCustomerProduct[$eCustomer['id']]['numberDistribution'] += $eSubscription['numberDistribution'];
					$cCustomerProduct[$eCustomer['id']]['amount'] += $eSubscription['amount'];

				} else {

					$eCustomerProduct = clone $eCustomer;
					$eCustomerProduct['numberDistribution'] = $eSubscription['numberDistribution'];
					$eCustomerProduct['amount'] = $eSubscription['amount'];
					$eCustomerProduct['cSubscriptionLine'] = new \Collection();

					$cCustomerProduct[$eCustomer['id']] = $eCustomerProduct;

				}

				// Les souscriptions du rang, dont la fiche nomme le point quand la date en porte plusieurs
				// (`DistributionUi::getAdherentPoint()`) : deux souscriptions d'un même rang peuvent se
				// retirer à deux points.
				$cCustomerProduct[$eCustomer['id']]['cSubscriptionLine'][$eSubscription['id']] = $eSubscription;

			}

		}

		foreach($cProduct as $eProduct) {
			$eProduct['cCustomer']->sort('name', natural: TRUE);
		}

		return $cProduct->sort('name', natural: TRUE);

	}

	/**
	 * Les adhérents qu'il reste à servir sur cette date, chacun portant ses souscriptions et le
	 * montant qu'elles représentent.
	 *
	 * L'ordre est celui du tableau, et il est aussi celui dans lequel les ventes se créent : le geste
	 * boucle sur cette collection, donc les numéros de document se suivent dans l'ordre des noms.
	 *
	 * La sélection est celle du geste, qui a besoin de toute la souscription pour écrire ses lignes, et
	 * la recharge ensuite (`fillCustomerSubscriptions()`). La fiche lit la même population avec une
	 * sélection plus étroite, sans passer par ici (`fillSales()`) : elle la compte deux fois dans un
	 * contrat, sur la date entière et bornée au contrat, et une seule lecture sert les deux passes.
	 */
	protected static function getPendingCustomers(Producer $eProducer, Distribution $eDistribution, array $propertiesSubscription): \Collection {

		return self::aggregateCustomers(
			SubscriptionDistributionLib::getMissingByProducersAndDistributions(
				new \Collection([$eProducer['id'] => $eProducer]),
				new \Collection([$eDistribution['id'] => $eDistribution]),
				$propertiesSubscription
			)[$eDistribution['id']] ?? new \Collection()
		)->sort('name', natural: TRUE);

	}

	/**
	 * Les lignes d'engagement d'un seul contrat, ou toutes sans contrat. Le filtre se pose en PHP et
	 * non dans les trois lectures : elles servent aussi le geste et la carte, qui lisent la date
	 * entière, et la date ne porte que les souscriptions d'un producteur, qu'un contrat découpe.
	 */
	protected static function filterByContract(\Collection $cSubscriptionDistribution, Contract $eContract): \Collection {

		if($eContract->empty()) {
			return $cSubscriptionDistribution;
		}

		return $cSubscriptionDistribution->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['subscription']['contract']->is($eContract));

	}

	/**
	 * Les rangs qui reçoivent un report, marqués `postponed`, les autres à faux : la date d'accueil sert
	 * le panier d'une absence posée ailleurs, et le panneau des ventes le dit sur le rang.
	 *
	 * Une ligne reçue est celle de la seconde passe de `getTwoPasses()`, dont `postponedTo` désigne
	 * cette date. Le produit se lit comme `aggregateCustomers()` le lit, sur les cases d'une commande
	 * par date ou sur la souscription, et le rang existe toujours : la ligne reçue est un engagement,
	 * donc elle a fait le sien.
	 */
	protected static function fillPostponed(\Collection $cProduct, \Collection $cSubscriptionDistribution, Distribution $eDistribution): void {

		foreach($cProduct as $eProduct) {
			foreach($eProduct['cCustomer'] as $eCustomer) {
				$eCustomer['postponed'] = FALSE;
			}
		}

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			if($eSubscriptionDistribution['postponedTo']->is($eDistribution) === FALSE) {
				continue;
			}

			$eSubscription = $eSubscriptionDistribution['subscription'];

			$productIds = $eSubscriptionDistribution['cSubscriptionDistributionProduct']->empty()
				? [$eSubscription['product']['id']]
				: $eSubscriptionDistribution['cSubscriptionDistributionProduct']->getColumnCollection('product')->getIds();

			foreach($productIds as $productId) {
				$cProduct[$productId]['cCustomer'][$eSubscription['customerProducer']['id']]['postponed'] = TRUE;
			}

		}

	}

	/**
	 * Les absents de la date sous leur produit, rendus après ceux qui viennent : `cCustomerAbsent` sur
	 * chaque produit de la fiche, vide par défaut.
	 *
	 * Un produit dont tous les adhérents sont absents entre à la fiche avec zéro à préparer, ce qui est ce
	 * que le producteur a à savoir de lui. L'absent ne porte ni quantité ni montant qui compte : son
	 * panier n'est pas servi ici, et s'il est reporté, la date d'accueil le compte.
	 *
	 * Chaque rang d'absent porte la date où part son panier, `eDistributionPostponed`, vide pour une
	 * absence sans report, `deducted` quand cette date a été retirée ensuite, et `advanced` quand elle
	 * précède la date de l'absence. Le rang est une copie de l'adhérent par produit : deux
	 * souscriptions d'un même adhérent peuvent reporter vers deux dates différentes, et le même élément
	 * partagé entre deux produits ne porterait que la dernière.
	 */
	protected static function groupAbsentByProduct(\Collection $cProduct, \Collection $cCustomerAbsent, \Collection $cSubscriptionDistributionAbsent): \Collection {

		foreach($cProduct as $eProduct) {
			$eProduct['cCustomerAbsent'] = new \Collection();
		}

		$subscriptionDistributions = [];

		foreach($cSubscriptionDistributionAbsent as $eSubscriptionDistribution) {
			$subscriptionDistributions[$eSubscriptionDistribution['subscription']['id']] = $eSubscriptionDistribution;
		}

		foreach($cCustomerAbsent as $eCustomer) {

			foreach($eCustomer['cSubscription'] as $eSubscription) {

				$productId = $eSubscription['product']['id'];

				if($cProduct->offsetExists($productId) === FALSE) {
					$eProductNew = clone $eSubscription['product'];
					$eProductNew['cCustomer'] = new \Collection();
					$eProductNew['cCustomerAbsent'] = new \Collection();
					$eProductNew['numberDistribution'] = 0.0;
					$cProduct[$productId] = $eProductNew;
				}

				$eCustomerAbsent = clone $eCustomer;
				$eSubscriptionDistributionAbsent = $subscriptionDistributions[$eSubscription['id']];
				$eCustomerAbsent['eDistributionPostponed'] = $eSubscriptionDistributionAbsent['postponedTo'];
				$eCustomerAbsent['deducted'] = ($eSubscriptionDistributionAbsent['status'] === SubscriptionDistribution::DEDUCTED);
				$eCustomerAbsent['advanced'] = $eSubscriptionDistributionAbsent['advanced'];
				$eCustomerAbsent['cSubscriptionLine'] = new \Collection([$eSubscription['id'] => $eSubscription]);

				$cProduct[$productId]['cCustomerAbsent'][$eCustomer['id']] = $eCustomerAbsent;

			}

		}

		return $cProduct->sort('name', natural: TRUE);

	}

	/**
	 * Des lignes d'engagement aux adhérents : une entrée par adhérent, ses souscriptions dedans.
	 *
	 * Le regroupement se fait par souscription et non par ligne d'engagement : une souscription à la
	 * fois engagée sur la date et receveuse d'un report rend deux lignes, qui font une seule ligne de
	 * vente de quantité additionnée (R-29). La quantité d'une ligne l'emporte sur celle de la
	 * souscription quand elle est posée, `amapSubscriptionDistribution.number` étant nullable pour
	 * dire « la quantité habituelle ».
	 *
	 * Sous l'échéancier, chaque case d'une commande par date reste une entrée à elle, report compris :
	 * la cagnotte a été créditée de chaque case arrondie seule, au prix qu'elle fige
	 * (`SubscriptionDistributionProductLib::getAmountByPaymentMode()`), et la vente doit débiter les mêmes
	 * centimes. Réunies, deux cases à 1,004 € se vendraient 2,01 € pour 2,00 € crédités.
	 *
	 * Une seule écriture pour toutes les lectures, et c'est ce qui garantit que les rangs du tableau,
	 * ceux du panneau et l'export des livraisons du mois (`CsvLib::getExportDeliveries()`) comptent de
	 * la même façon : deux copies de ce calcul se répondraient juste jusqu'au premier report.
	 *
	 * Le tri par nom est aux lecteurs d'une date, `getPendingCustomers()` et `fillSales()`, qui
	 * affichent les rangs et créent les ventes dans cet ordre : la liste des AMAP ne fait que compter,
	 * et un tri par nom lui demanderait de charger les noms pour rien.
	 *
	 * Chaque entrée porte les lignes d'engagement qui la composent (`cSubscriptionDistribution`), pour
	 * que la création des ventes marque celles qu'elle vient de servir
	 * (`SubscriptionDistributionLib::markSaleCreated()`).
	 *
	 * ⚠️ `amount` s'accumule sans arrondir, sur l'adhérent comme sur la souscription : c'est
	 * `fillSales()` qui arrondit, une seule fois, et un `round()` ajouté ici découperait l'arrondi par
	 * ligne d'engagement quand l'autre côté le découpe par ligne de vente.
	 */
	public static function aggregateCustomers(\Collection $cSubscriptionDistribution): \Collection {

		$cCustomer = new \Collection();

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			$eSubscription = $eSubscriptionDistribution['subscription'];
			$eCustomer = $eSubscription['customerProducer'];

			// L'adhérent est détaché à sa découverte : une lecture sur plusieurs dates hydrate une seule
			// fois le délégué pour toutes ses lignes, et chaque date pose ses chiffres sur le sien
			// (`fillSalesRowsByDistributions()`).
			if($cCustomer->offsetExists($eCustomer['id']) === FALSE) {
				$eCustomer = clone $eCustomer;
				$eCustomer['cSubscription'] = new \Collection();
				$eCustomer['numberDistribution'] = 0.0;
				$eCustomer['amount'] = 0.0;
				$cCustomer[$eCustomer['id']] = $eCustomer;
			}

			$eCustomerAggregated = $cCustomer[$eCustomer['id']];
			$cSubscription = $eCustomerAggregated['cSubscription'];

			// Une commande par date porte ses produits dans ses cases, et non dans sa souscription,
			// qui n'a ni formule ni prix : chaque case devient une entrée, la souscription clonée avec le
			// produit et le prix figé de la case, sous la clé `<souscription>_<produit>`, suivie de la
			// case sous l'échéancier (plus haut). Les lecteurs
			// n'ont alors qu'une forme à lire : `groupByProduct()` range chaque produit sous le sien, et
			// `prepareItems()` en fait une ligne de vente par produit, chacune portant la souscription,
			// que l'anti-join de `SubscriptionDistributionLib::selectMissing()` lit comme avant. Le
			// `clone` ne touche pas la souscription partagée par les autres cases, `ArrayObject`
			// recopiant son tableau.
			$lines = [];

			$paymentMode = SubscriptionLib::getPaymentMode($eSubscription)[0];

			if($eSubscriptionDistribution['cSubscriptionDistributionProduct']->empty()) {

				// Le panier se vend au prix payé d'une date, que les reports reçus multiplient sans le
				// réarrondir (`SubscriptionPaymentLib::getUnitPricePaid()`). Le prix se pose sur un clone,
				// comme celui d'une case : la souscription est celle que les autres lignes d'engagement et
				// l'appelant lisent encore, au prix du contrat.
				$eSubscriptionBasket = clone $eSubscription;
				$eSubscriptionBasket['unitPrice'] = SubscriptionPaymentLib::getUnitPricePaid($paymentMode, $eSubscription['unitPrice'], $eSubscription['number']);

				$lines[$eSubscription['id']] = [
					$eSubscriptionBasket,
					($eSubscriptionDistribution['number'] === NULL) ? $eSubscription['number'] : $eSubscriptionDistribution['number']
				];

			} else {

				foreach($eSubscriptionDistribution['cSubscriptionDistributionProduct'] as $eSubscriptionDistributionProduct) {

					$eSubscriptionOrdered = clone $eSubscription;
					$eSubscriptionOrdered['product'] = $eSubscriptionDistributionProduct['product'];
					$eSubscriptionOrdered['unitPrice'] = $eSubscriptionDistributionProduct['unitPrice'];

					$key = $eSubscription['id'].'_'.$eSubscriptionDistributionProduct['product']['id'];

					if(Contract::isScheduleMode($paymentMode)) {
						$key .= '_'.$eSubscriptionDistributionProduct['id'];
					}

					$lines[$key] = [$eSubscriptionOrdered, $eSubscriptionDistributionProduct['number']];

				}

			}

			foreach($lines as $key => [$eSubscriptionLine, $number]) {

				$amount = $eSubscriptionLine['unitPrice'] * $number;

				if($cSubscription->offsetExists($key)) {
					$cSubscription[$key]['numberDistribution'] += $number;
					$cSubscription[$key]['amount'] += $amount;
				} else {
					$eSubscriptionLine['numberDistribution'] = $number;
					$eSubscriptionLine['amount'] = $amount;
					$eSubscriptionLine['cSubscriptionDistribution'] = new \Collection();
					$cSubscription[$key] = $eSubscriptionLine;
				}

				$cSubscription[$key]['cSubscriptionDistribution'][$eSubscriptionDistribution['id']] = $eSubscriptionDistribution;

				$eCustomerAggregated['numberDistribution'] += $number;
				$eCustomerAggregated['amount'] += $amount;

			}

		}

		return $cCustomer;

	}

	/**
	 * Ce que les souscriptions à servir ont besoin de porter avant qu'on en fasse des lignes de
	 * vente : le produit chargé pour `selling`, et le contrôle que l'adhérent garde sur la ligne.
	 *
	 * Le produit se recharge plutôt que de se reprendre de la souscription : `Subscription::getSelection()`
	 * n'en descend que le nom, le profil, la TVA, l'unité et la déclinaison, quand
	 * `ItemLib::prepareCreate()` attend en plus la référence, l'origine et la mention
	 * complémentaire. Un seul appel pour toute la date, avec la sélection du package propriétaire.
	 *
	 * Les entrées se lisent sous leurs clés d'agrégation et non par identifiant de souscription : une
	 * commande par date en porte une par produit, toutes au même identifiant
	 * (`aggregateCustomers()`), et un rangement par identifiant n'en garderait qu'une.
	 */
	protected static function fillCustomerSubscriptions(\Collection $cCustomer): void {

		$productIds = [];

		foreach($cCustomer as $eCustomer) {

			foreach($eCustomer['cSubscription'] as $eSubscription) {
				$productIds[$eSubscription['product']['id']] = $eSubscription['product']['id'];
			}

		}

		if($productIds === []) {
			return;
		}

		// Les produits sont ceux du producteur, pas de l'AMAP connectée : l'espèce se lit dans sa base
		$cProduct = \product\ProductLib::getByIds(
			array_values($productIds),
			\product\Product::getSelectionWithoutPlant(),
			NULL,
			'id'
		);

		\product\ProductLib::fillPlants($cProduct, \product\Product::PLANT_SELECTION);

		foreach($cCustomer as $eCustomer) {

			foreach($eCustomer['cSubscription'] as $eSubscription) {
				$eSubscription['eProduct'] = $cProduct[$eSubscription['product']['id']];
			}

		}

	}

	/**
	 * Les lignes de `getSubscriptionItemsBySales()` sur des ventes rangées par date de boutique, rangées
	 * de même : `[shopDate][ligne]`. Les lignes se rangent par vente et non par date :
	 * `getSubscriptionItemsBySales()` ne descend de la vente que ce que son lien lit, et la vente de
	 * chaque ligne est déjà en main, datée.
	 */
	protected static function getSubscriptionItemsByShopDates(\Collection $ccSale, Contract $eContract = new Contract()): \Collection {

		$cSaleAll = new \Collection();

		foreach($ccSale as $cSale) {
			foreach($cSale as $eSale) {
				$cSaleAll[$eSale['id']] = $eSale;
			}
		}

		$ccItem = new \Collection();

		foreach(self::getSubscriptionItemsBySales($cSaleAll, $eContract) as $eItem) {

			$shopDateId = $cSaleAll[$eItem['sale']['id']]['shopDate']['id'];

			if($ccItem->offsetExists($shopDateId) === FALSE) {
				$ccItem[$shopDateId] = new \Collection();
			}

			$ccItem[$shopDateId][$eItem['id']] = $eItem;

		}

		return $ccItem;

	}

	/**
	 * Les lignes qu'une souscription a produites, parmi ces ventes.
	 *
	 * Bornée par les ventes déjà lues, et non par la date : la borne de statut et celle de la
	 * structure sont alors celles de `getByDistribution()` mot pour mot, là où une seconde requête
	 * partant de la date devrait les réécrire et pourrait cesser de leur répondre. Les deux colonnes
	 * filtrées portent un index (`commercialisation/selling/selling.yml`, `sale` et `subscription`) ;
	 * lequel des deux sert est l'affaire de l'optimiseur et dépend du remplissage de `subscription`.
	 *
	 * Bornée à un contrat, elle ne garde que les lignes de ses souscriptions : la vente d'un adhérent
	 * sur une date porte celles de tous ses contrats, et c'est la ligne qui dit de quel contrat elle
	 * vient.
	 *
	 * Forme du dépôt pour lire des lignes à partir de ventes déjà en main : `\selling\ItemLib` en porte
	 * cinq, dont `getControlledBySales()`, qui filtre de même sur une propriété de la ligne.
	 *
	 * ⚠️ Les ingrédients d'un produit composé sont écartés, et ce n'est pas une précaution :
	 * `ItemLib::buildIngredients()` (`selling/lib/Item.l.php:850`) fabrique chaque ingrédient par `clone`
	 * de la ligne composée et ne remplace pas `subscription` dans son `merge()`, donc l'ingrédient hérite
	 * de la souscription de sa mère, et les ingrédients se partagent le prix de cette mère : les sommer
	 * avec elle compterait deux fois. Les deux accesseurs voisins posent la même borne
	 * (`ItemLib::getControlledBySales()`, `getBySales()`).
	 */
	protected static function getSubscriptionItemsBySales(\Collection $cSale, Contract $eContract = new Contract()): \Collection {

		if($cSale->empty()) {
			return new \Collection();
		}

		$mItem = \selling\Item::model()
			->select(['id', 'sale' => ['document', 'customer', 'preparationStatus'], 'unitPrice', 'number'])
			->whereSale('IN', $cSale)
			->whereSubscription('!=', NULL)
			->whereIngredientOf(NULL);

		if($eContract->notEmpty()) {
			$mItem->whereSubscription('IN', new SubscriptionModel()->select('id')->whereContract($eContract)->getSql());
		}

		return $mItem->getCollection();

	}

	/**
	 * Les ventes de cette structure sur cette date, une par adhérent.
	 *
	 * La borne de statut réunit les deux listes que le geste consulte, et il lui faut les deux
	 * entières. `\shop\SaleLib::getValidStatuses()` est celle sur laquelle l'étape `shopDate` de
	 * `Sale` refuse une seconde vente sur le même couple date et adhérent
	 * (l'étape `shopDate.type`, `selling/module/Sale.e.php:1509`) : sans elle, un adhérent dont la
	 * seule vente de la date est un panier de boutique paraîtrait sans vente, et `buildSale()` lèverait
	 * `Sale::shopDate.existing` pour tout le monde. `\selling\Sale::getCreateItemsStatuses()` porte
	 * l'autre, celle que consulte `acceptCreateItems()`, qui décide seule si une vente reçoit une
	 * ligne de plus. Elle se lit et ne se recopie pas : les deux lectures sont alors la même liste,
	 * et un statut ajouté à `acceptCreateItems()` depuis `selling` arrive ici sans que personne ait à
	 * y penser. Une vente qu'elle accepte et que cette lecture ne verrait pas sortirait son adhérent
	 * des six chiffres, ni servi, ni à servir, ni bloqué, la ligne déjà écrite suffisant par ailleurs
	 * à le retirer des engagements à servir (l'anti-join de `SubscriptionDistributionLib::selectMissing()`
	 * ne borne que sur `CANCELED`). Les trois statuts que la seconde liste ajoute sont `COMPOSITION`,
	 * `DRAFT` et `SELLING`, et `DRAFT` est atteignable sur une vente d'AMAP : `acceptStatusDraft()`
	 * l'accepte depuis `CONFIRMED` dès que la vente n'est pas facturée, et l'écran de la vente comme
	 * le geste de masse `selling/sale:doUpdateDraftCollection` l'offrent.
	 *
	 * ⚠️ Deux ventes du même adhérent sur la même date deviennent donc possibles dans cette lecture,
	 * l'étape `shopDate` n'en refusant une seconde que sur la première liste : c'est pour cela que la
	 * requête est triée, l'index par adhérent gardant la dernière ligne lue, donc la plus récente.
	 *
	 * ⚠️ La sélection est celle de `selling`, et non une liste écrite ici : ces ventes repartent dans
	 * `\selling\ItemLib::createCollection()`, donc c'est `selling` qui recalcule dessus, et ce qu'un
	 * recalcul lit appartient à celui qui recalcule, pas à celui qui l'appelle. Une liste tenue ici
	 * trancherait à sa place, et l'écart ne lèverait pas : `recalculate()` conditionne `paymentStatus`
	 * et le rappel de `sign()` à la valeur des propriétés qu'il lit (`selling/lib/Sale.l.php:2363`,
	 * `:2355`), qu'une propriété non chargée rend fausses toutes les deux.
	 */
	protected static function getByDistribution(\structure\Structure $eStructure, Distribution $eDistribution): \Collection {

		return self::getByDistributions($eStructure, new \Collection([$eDistribution['id'] => $eDistribution]))[$eDistribution['shopDate']['id']] ?? new \Collection();

	}

	/** `getByDistribution()` sur plusieurs dates en une lecture, rangée par date de boutique puis par adhérent. */
	protected static function getByDistributions(\structure\Structure $eStructure, \Collection $cDistribution): \Collection {

		return self::selectByStructure($eStructure, \selling\Sale::getSelection())
			->whereShopDate('IN', $cDistribution->getColumnCollection('shopDate'))
			->getCollection(NULL, NULL, ['shopDate', 'customer']);

	}

	/**
	 * Les dates de boutique où la vente de cet adhérent existe et n'accueille plus de ligne :
	 * `createByDistribution()` la saute, donc ce qu'on y commanderait ne serait jamais servi. La
	 * lecture est celle de `getByDistribution()`, et la dernière vente d'une date l'emporte comme
	 * dans son index par client.
	 *
	 * @return int[]
	 */
	public static function getShopDatesRefusingByCustomer(\structure\Structure $eStructure, \selling\Customer $eCustomer, \Collection $cShopDate): array {

		return self::getShopDatesRefusingByCustomers(new \Collection([$eStructure]), new \Collection([$eCustomer]), $cShopDate)[$eStructure['id']];

	}

	/**
	 * `getShopDatesRefusingByCustomer()` pour les fiches d'un même foyer chez plusieurs producteurs,
	 * en une lecture : l'adhérent qui reprend ses contrats en a une par producteur
	 * (`SubscriptionLib::getContinuations()`). Une date de boutique est une distribution du collectif,
	 * que tous ses producteurs servent : le refus se range donc par producteur, sans quoi la vente
	 * livrée de l'un écarterait la date chez l'autre, et la vente ouverte de l'autre lèverait le refus.
	 * Le foyer n'a qu'une fiche par producteur : chaque index par date reste celui d'un seul adhérent.
	 *
	 * @return array<int, int[]> Les dates refusées, indexées par producteur, chaque producteur passé
	 * ayant sa liste.
	 */
	public static function getShopDatesRefusingByCustomers(\Collection $cStructure, \Collection $cCustomer, \Collection $cShopDate): array {

		$refusing = array_fill_keys($cStructure->getIds(), []);

		if($cShopDate->empty() or $cCustomer->empty()) {
			return $refusing;
		}

		$cSale = self::selectByStructures($cStructure, \selling\Sale::getSelection())
			->whereCustomer('IN', $cCustomer)
			->whereShopDate('IN', $cShopDate)
			->getCollection();

		foreach($cSale as $eSale) {
			$refusing[$eSale['structure']['id']][$eSale['shopDate']['id']] = ($eSale->acceptCreateItems() === FALSE);
		}

		return array_map(fn(array $shopDates) => array_keys(array_filter($shopDates)), $refusing);

	}

	/**
	 * La borne de structure, de statut et le tri de `getByDistribution()`, écrits une fois pour ses
	 * deux lecteurs : la fiche, qui lit une date avec la sélection de `selling`, et la liste, qui en
	 * lit plusieurs avec les seules colonnes du refus (`fillSalesByDistributions()`). La date reste à
	 * l'appelant, puisque c'est elle qui change de l'un à l'autre.
	 */
	protected static function selectByStructure(\structure\Structure $eStructure, array $properties): \selling\SaleModel {

		return self::selectByStructures(new \Collection([$eStructure]), $properties);

	}

	/** `selectByStructure()` sur plusieurs structures, pour une lecture qui en couvre plusieurs à la fois. */
	protected static function selectByStructures(\Collection $cStructure, array $properties): \selling\SaleModel {

		return \selling\Sale::model()
			->select($properties)
			->whereStructure('IN', $cStructure)
			->wherePreparationStatus('IN', array_values(array_unique(array_merge(
				\shop\SaleLib::getValidStatuses(),
				\selling\Sale::getCreateItemsStatuses()
			))))
			->sort('id');

	}

	/**
	 * Les ventes que le bureau emporte en annulant ou en déplaçant ces dates (A3, R2 et R1), tous
	 * producteurs confondus, rangées par date de boutique puis par identifiant.
	 *
	 * Une vente annulée n'a plus rien à suivre, un panier expiré non plus : `acceptStatusCanceled()`
	 * refuse ce dernier, donc le laisser dans la lecture bloquerait le bureau sur une vente que
	 * personne ne peut plus toucher.
	 *
	 * La sélection est celle de `selling` : ces ventes repartent dans `\selling\SaleLib::update()`, qui
	 * exige `secured` et `closed`, et dans les deux `accept*` de R12, qui lisent la date de boutique,
	 * l'adhérent et la vente de marché parente.
	 *
	 * `$lock` lit sous verrou, pour qui écrit ces ventes dans sa transaction sur la foi de leur état.
	 */
	public static function getByShopDates(\Collection $cDate, bool $lock = FALSE): \Collection {

		$mSale = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereShopDate('IN', $cDate)
			->wherePreparationStatus('NOT IN', [\selling\Sale::CANCELED, \selling\Sale::EXPIRED])
			->sort('id');

		if($lock) {
			$mSale->option('for-update');
		}

		return $mSale->getCollection(NULL, NULL, ['shopDate', 'id']);

	}

	/**
	 * Les ventes d'une date suivent son lieu (décidé le 2026-11-21) : une vente née avant que le bureau
	 * change le point de la date ne garde pas un point où personne ne distribue. Le point est celui où
	 * le panier se retire, par la règle de la souscription (`Subscription::getPointAmong()`) : le sien
	 * quand la date le sert encore, sinon le premier de la date. Une date sans point actif ne déplace
	 * rien.
	 *
	 * Ne suivent que les ventes dont `selling` laisse changer le point (`acceptUpdateShopPoint()`, la
	 * garde du geste du producteur) : une vente livrée, facturée ou close garde celui de ses pièces,
	 * comme une vente de boutique garde sa date de livraison (`\shop\SaleLib::updateDeliveredAtByDate()`),
	 * et une vente que `selling` refuserait de changer à la main ne l'est pas par ce détour. La
	 * boutique déplace aussi une vente au panier (`BASKET`), que `selling` verrouille ici, et qu'une
	 * AMAP ne fait pas naitre (`buildSale()`). Une vente réglée et ouverte suit : un point de retrait
	 * n'entre ni dans son montant ni dans ses pièces, et une AMAP ne peut créer que des points de
	 * retrait (`\shop\Point::acceptCreate()`).
	 *
	 * L'appel vient de chaque enregistrement de la date par le bureau (`DistributionLib::updateShopDate()`),
	 * et non du seul changement de lieu : il réaligne aussi une vente restée sur un point que les
	 * chemins de la boutique (écrans et API) ont retiré de la date ou supprimé, et qui ne font rien
	 * suivre.
	 *
	 * R11, comme le jour d'une date déplacée : tous producteurs confondus, le droit est celui de la
	 * distribution.
	 */
	public static function updateShopPointByDistribution(Distribution $eDistribution): void {

		$eDistribution->expects(['shopDate' => ['points']]);

		DistributionLib::fillPoints(new \Collection([$eDistribution['id'] => $eDistribution]));

		if($eDistribution['cPoint']->empty()) {
			return;
		}

		$shopDateId = $eDistribution['shopDate']['id'];

		// Sous verrou : `acceptUpdateShopPoint()` garde l'écriture qui suit, et une vente livrée ou facturée
		// entre la lecture et l'écriture ne doit pas changer de point.
		$ccSale = self::getByShopDates(new \Collection([$shopDateId => $eDistribution['shopDate']]), lock: TRUE);
		$cSale = $ccSale->offsetExists($shopDateId) ? $ccSale[$shopDateId] : new \Collection();

		foreach($cSale as $eSale) {

			if($eSale->acceptUpdateShopPoint() === FALSE) {
				continue;
			}

			$ePoint = Duty::getPointAmongById($eSale['shopPoint']->empty() ? NULL : $eSale['shopPoint']['id'], $eDistribution['cPoint']);

			if($ePoint->is($eSale['shopPoint'])) {
				continue;
			}

			$eSale['shopPoint'] = $ePoint;

			\selling\SaleLib::update($eSale, ['shopPoint']);

		}

	}

	/**
	 * R12 (décidé le 30/09) : les ventes qui interdisent au bureau d'annuler, de déplacer ou de
	 * résilier. Une vente réglée ou facturée touche la comptabilité, que le geste du bureau ne réécrit
	 * jamais : le producteur régularise d'abord. Une vente clôturée de même.
	 *
	 * Une vente livrée bloque aussi : le panier a été remis, et l'annuler ou la déplacer réécrirait
	 * une remise qui a eu lieu. `selling` refuse déjà de déplacer la date d'une vente livrée
	 * (`Sale::acceptUpdateDeliveredAt()`).
	 *
	 * Les deux `accept*` de `selling` s'ajoutent (condition 1 du go, 02/10) : annuler,
	 * déplacer ou vider une vente changent sa préparation, et une vente que `selling` refuserait
	 * d'annuler à la main ne doit pas l'être par un détour. Ce sont eux qui écartent une composition,
	 * une vente partagée, une vente trop ancienne ou un brouillon.
	 *
	 * Une vente dont un règlement attend au TPE bloque pour la même raison (D7 du chantier sumup) :
	 * `selling` refuse de l'annuler tant que la carte peut encore la payer, et la vider ou changer
	 * ses quantités ferait payer à la carte un autre montant que celui de la vente. Le déplacement,
	 * qui ne change que la date, attend avec le reste : la règle reste une pour les cinq gestes.
	 */
	public static function getBlocking(\Collection $cSale): \Collection {

		$salesSent = \payment\TerminalLib::getSalesSent($cSale);

		return $cSale->find(fn(\selling\Sale $eSale) => (
			in_array($eSale['id'], $salesSent) or
			$eSale['closed'] or
			$eSale['invoice']->notEmpty() or
			$eSale->hasSuccessfulPayment() or
			$eSale['preparationStatus'] === \selling\Sale::DELIVERED or
			$eSale->acceptUpdatePreparationStatus() === FALSE or
			$eSale->acceptStatusCanceled() === FALSE
		));

	}

	/**
	 * D2 : la cagnotte de l'adhérent chez le producteur règle la vente de distribution qui vient de
	 * passer livrée (tranché le 04/10, débit à la livraison). `\selling\SaleLib::update()`
	 * l'appelle à chaque passage à l'état livré, et c'est la seule porte : une vente devient livrée
	 * depuis la liste des ventes, sa fiche, la préparation des commandes ou la page d'une livraison.
	 *
	 * Le chemin est celui de la boutique quand elle règle une commande par la cagnotte
	 * (`\shop\SaleLib::createWalletPayment()`) : un règlement payé par le moyen `wallet`, posé par
	 * `PaymentTransactionLib::addCollection()`, qui retire le règlement en attente et passe par
	 * `createForTransaction()`. `PaymentLib::create()` écrit alors le débit `out-sale` et clôt le
	 * règlement.
	 *
	 * Ce qui ne se débite pas, et reste à régler sans rien écrire :
	 * - une vente sans ligne de souscription, qui n'est pas une vente de distribution ;
	 * - une vente dont une seule souscription ne se règle pas par la cagnotte, libre ou par
	 *   l'échéancier (`Contract::settlesByWallet()`). Le mode se lit au moment du débit, par
	 *   `getPaymentMode()`, donc un changement de mode vaut pour toutes les ventes qui ne sont pas
	 *   encore débitées (§ 7). Une vente qui mêle deux contrats du même producteur, l'un par la
	 *   cagnotte et l'autre non, n'est pas découpée : elle reste à régler entière ;
	 * - une vente déjà réglée, même en partie, ou facturée. C'est aussi ce qui empêche un second débit
	 *   quand la vente repasse livrée sans avoir été défaite. Défaite, elle a été remboursée par
	 *   `refundWallet()`, son net réglé est revenu à zéro, et la livraison suivante la débite de
	 *   nouveau, une fois ;
	 * - une vente que le solde ne couvre pas entièrement. Ni solde négatif, ni débit partiel, même
	 *   quand la structure accepte le solde négatif en boutique (`walletShopNegative`).
	 *
	 * Le montant est celui de la vente au moment du débit : une modulation faite avant la livraison
	 * est donc déjà dedans. Rend vrai quand la vente est débitée, ce que le rattrapage retire de
	 * l'enveloppe de l'échéancier (`debitWalletByCustomer()`).
	 *
	 * ⚠️ Le solde se lit verrouillé (`getForUpdate()`), dans la transaction de `SaleLib::update()` :
	 * deux ventes du même adhérent livrées en même temps par deux écrans liraient sinon le même solde,
	 * et les deux passeraient là où une seule tenait.
	 */
	public static function debitWallet(\selling\Sale $eSale): bool {

		if(self::getSalesSettledByWallet([$eSale['id']]) === []) {
			return FALSE;
		}

		return \payment\WalletLib::debitSale($eSale);

	}

	/**
	 * Parmi ces ventes, celles que la cagnotte règle : au moins une ligne de souscription, et toutes
	 * leurs souscriptions réglées par la cagnotte, libre ou par l'échéancier, le mode se lisant au
	 * moment de la question (`SubscriptionLib::getPaymentMode()`). Une vente qui mêle un contrat
	 * réglé par la cagnotte et un autre n'en est pas, comme le dit `debitWallet()`.
	 *
	 * Chaque vente rendue porte la part de ses lignes que règlent les échéances notées de
	 * l'échéancier (`WalletLib::getEnvelopesByCustomers()`), au prix net de la ligne : le débit la
	 * juge sur l'enveloppe, et le reste de la vente sur le solde libre.
	 *
	 * @param int[] $sales
	 * @return array<int, float> la part de l'échéancier, par identifiant de vente
	 */
	private static function getSalesSettledByWallet(array $sales): array {

		$cItem = \selling\Item::model()
			->select([
				'sale', 'netPriceIncludingVat', 'ingredientOf',
				'subscription' => ['paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing']]
			])
			->whereSale('IN', $sales)
			->whereSubscription('!=', NULL)
			->getCollection();

		$scheduleParts = [];
		$salesOtherwise = [];

		foreach($cItem as $eItem) {

			$sale = $eItem['sale']['id'];
			$paymentMode = SubscriptionLib::getPaymentMode($eItem['subscription'])[0];

			$scheduleParts[$sale] ??= 0.0;

			if(Contract::settlesByWallet($paymentMode) === FALSE) {
				$salesOtherwise[] = $sale;
			} else if(Contract::isScheduleMode($paymentMode) and $eItem['ingredientOf']->empty()) {
				$scheduleParts[$sale] = round($scheduleParts[$sale] + $eItem['netPriceIncludingVat'], 2);
			}

		}

		return array_diff_key($scheduleParts, array_flip($salesOtherwise));

	}

	/**
	 * Les ventes de distribution livrées que la cagnotte de cette fiche doit encore régler, de la plus
	 * ancienne à la plus récente : celles que `debitWallet()` débiterait si le solde les couvrait.
	 * Ni réglées, même en partie, ni facturées, d'un montant positif, et réglées par la cagnotte
	 * (`getSalesSettledByWallet()`).
	 *
	 * Chaque vente porte `schedulePart`, ce qu'en règlent les échéances notées de l'échéancier, et
	 * `walletPart`, ce qu'en règle le solde libre : la façade de la cagnotte libre ne compte que la
	 * seconde, l'échéancier se réglant par ses échéances.
	 */
	public static function getWalletUnpaidByCustomer(\selling\Customer $eCustomer): \Collection {
		return self::getWalletUnpaidByCustomers(new \Collection([$eCustomer['id'] => $eCustomer]));
	}

	/**
	 * Les mêmes ventes pour plusieurs fiches en une lecture, chacune avec sa fiche (`customer`), pour
	 * un écran qui montre plusieurs cagnottes (`WalletLib::fillCoverageByCustomers()`).
	 */
	public static function getWalletUnpaidByCustomers(\Collection $cCustomer): \Collection {

		$cSale = \selling\Sale::model()
			->select(['id', 'customer', 'priceIncludingVat', 'deliveredAt'])
			->whereCustomer('IN', $cCustomer)
			->wherePreparationStatus(\selling\Sale::DELIVERED)
			->or(
				fn() => $this->wherePaymentStatus(NULL),
				fn() => $this->wherePaymentStatus(\selling\Sale::NOT_PAID)
			)
			->whereInvoice(NULL)
			->wherePriceIncludingVat('>', 0)
			->sort(['deliveredAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		if($cSale->empty()) {
			return $cSale;
		}

		$scheduleParts = self::getSalesSettledByWallet($cSale->getIds());

		$cSale = $cSale->find(fn(\selling\Sale $eSale) => array_key_exists($eSale['id'], $scheduleParts));

		foreach($cSale as $eSale) {
			$eSale['schedulePart'] = $scheduleParts[$eSale['id']];
			$eSale['walletPart'] = round($eSale['priceIncludingVat'] - $eSale['schedulePart'], 2);
		}

		return $cSale;

	}

	/**
	 * Ce que chacune de ces souscriptions laisse à régler sur les ventes livrées de sa cagnotte
	 * (`getWalletUnpaidByCustomers()`), par identifiant de souscription : la somme de ses seules
	 * lignes, et non le prix des ventes. Une vente réunit les contrats d'un même producteur à une date,
	 * et son prix compté sous chacun d'eux le compterait deux fois. Une souscription sans ligne à
	 * régler vaut 0.
	 *
	 * @return array<int, float>
	 */
	public static function getWalletUnpaidBySubscriptions(\Collection $cSubscription): array {

		$unpaid = array_fill_keys($cSubscription->getIds(), 0.0);

		if($cSubscription->empty()) {
			return $unpaid;
		}

		$cSale = self::getWalletUnpaidByCustomers($cSubscription->getColumnCollection('customerProducer'));

		if($cSale->empty()) {
			return $unpaid;
		}

		$cItem = \selling\Item::model()
			->select(['subscription', 'netPriceIncludingVat'])
			->whereSale('IN', $cSale)
			->whereSubscription('IN', $cSubscription)
			->whereIngredientOf(NULL)
			->getCollection();

		foreach($cItem as $eItem) {
			$unpaid[$eItem['subscription']['id']] = round($unpaid[$eItem['subscription']['id']] + $eItem['netPriceIncludingVat'], 2);
		}

		return $unpaid;

	}

	/**
	 * Les contrats de ce rattachement que règle chacune de ces ventes, par identifiant de vente : celles
	 * qui ne portent aucune ligne d'une souscription d'un de ses contrats n'y sont pas. L'historique des
	 * règlements d'un adhérent (`PaymentHistoryLib`) ne garde ainsi que les débits de sa cagnotte qui
	 * règlent une distribution de ce producteur dans cette AMAP, et nomme leurs contrats : la cagnotte
	 * est celle de sa fiche dans la boutique du producteur, qui règle aussi ses ventes hors de l'AMAP.
	 *
	 * @param int[] $sales
	 * @return array<int, string[]> les noms des contrats, rangés, par identifiant de vente
	 */
	public static function getContractNamesBySales(Producer $eProducer, array $sales): array {

		$eProducer->expects(['id']);

		if($sales === []) {
			return [];
		}

		$cItem = \selling\Item::model()
			->select([
				'sale',
				'subscription' => ['contract' => ['name']]
			])
			->whereSale('IN', $sales)
			->whereSubscription('IN', new SubscriptionModel()
				->select('id')
				->whereContract('IN', new ContractModel()->select('id')->whereProducer($eProducer)->getSql('t'))
				->getSql())
			->whereIngredientOf(NULL)
			->getCollection();

		$names = [];

		foreach($cItem as $eItem) {
			$names[$eItem['sale']['id']][] = $eItem['subscription']['contract']['name'];
		}

		$collator = \L::getCollator(TRUE);

		foreach($names as $sale => $contracts) {
			$contracts = array_values(array_unique($contracts));
			usort($contracts, fn(string $name1, string $name2) => $collator->compare($name1, $name2));
			$names[$sale] = $contracts;
		}

		return $names;

	}

	/**
	 * Les règlements reçus sur ces ventes et ces factures, du plus ancien au plus récent : les lignes
	 * « payé » de l'historique des règlements d'un adhérent (`PaymentHistoryLib`). Un règlement en
	 * attente (`NOT_PAID`, le TPE qui n'a pas répondu) ou en échec n'a rien réglé. Le règlement se lit
	 * sans son flux bancaire, qui vit dans la base de la structure.
	 *
	 * Un règlement par la cagnotte en est un comme un autre : la vente ou la facture qu'il règle se
	 * règle à la distribution ou sur facture, et le débit de la cagnotte qui lui répond est une autre
	 * ligne. Une vente d'un contrat réglé par la cagnotte n'est pas ici : elle n'a que ce débit.
	 */
	public static function getPaymentsByPayers(\structure\Structure $eStructure, \Collection $cSale, \Collection $cInvoice): \Collection {

		if($cSale->empty() and $cInvoice->empty()) {
			return new \Collection();
		}

		return \payment\Payment::model()
			->select([
				'id', 'sale', 'invoice', 'amountIncludingVat', 'methodName', 'paidAt'
			])
			->whereStructure($eStructure)
			->or(
				// Une liste vide ne désigne aucune ligne (`whereBuild()`) : sa branche ne prend rien.
				fn() => $this->whereSale('IN', $cSale),
				fn() => $this->whereInvoice('IN', $cInvoice)
			)
			->whereStatus(\payment\Payment::PAID)
			->sort(['paidAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Le rattrapage au crédit : les ventes livrées que la cagnotte n'avait pas pu régler se débitent,
	 * de la plus ancienne à la plus récente, chacune entière. Sans ce rattrapage, une vente livrée sur
	 * un solde insuffisant resterait à régler pour toujours, rien d'autre ne la débitant après sa
	 * livraison.
	 *
	 * Le solde se partage en deux (`WalletLib::getEnvelopesByCustomers()`) : l'enveloppe, ce que les
	 * échéances notées de l'échéancier ont versé et que ses ventes n'ont pas encore pris, et le solde
	 * libre, le reste, qui règle la cagnotte libre. Une échéance réglée l'est par l'argent versé, et
	 * aucune vente de la cagnotte libre ne le prend. Une vente se débite quand l'enveloppe couvre sa
	 * part de l'échéancier et le solde libre le reste :
	 * - une part de l'échéancier que l'enveloppe ne couvre pas écarte la vente, sans arrêter la file :
	 *   l'échéance suivante la réglera ;
	 * - une part de la cagnotte libre que le solde libre ne couvre pas arrête la file de la cagnotte
	 *   libre : une vente plus récente et moins chère ne passe pas devant elle. Les ventes de
	 *   l'échéancier seul continuent, leur argent étant ailleurs.
	 *
	 * La livraison emprunte le même parcours (`debitWalletByDelivery()`), pour la même règle : la
	 * couverture que l'écran annonce (`WalletLib::fillCoverage()`) retire l'impayé du solde libre
	 * avant toute date, donc une vente neuve ne se règle pas tant qu'une plus ancienne attend.
	 *
	 * Le solde se relit sous le verrou de la fiche avant chaque vente, comme `debitWallet()` le relit
	 * pour débiter. L'enveloppe se lit une fois, ce verrou pris : noter une échéance le prend aussi
	 * (`SubscriptionPaymentLib::pay()`), donc seul ce parcours la change ensuite, de la part de
	 * l'échéancier de chaque vente débitée. Rien ne lève : une vente que le solde ne couvre
	 * pas s'écarte sans écrire, et le crédit qui a déclenché le rattrapage, dans la même transaction,
	 * reste acquis.
	 */
	public static function debitWalletByCustomer(\selling\Customer $eCustomer): void {

		$cSale = self::getWalletUnpaidByCustomer($eCustomer);

		if($cSale->empty()) {
			return;
		}

		\selling\Sale::model()->beginTransaction();

			$walletStopped = FALSE;
			$envelope = NULL;

			foreach($cSale as $eSale) {

				if($walletStopped and $eSale['walletPart'] > 0.0) {
					continue;
				}

				$wallet = \selling\Customer::model()
					->select('wallet')
					->whereId($eCustomer)
					->getForUpdate()['wallet'];

				if($wallet === NULL) {
					break;
				}

				$envelope ??= WalletLib::getEnvelopesByCustomers(new \Collection([$eCustomer['id'] => $eCustomer]))[$eCustomer['id']];

				if($envelope < $eSale['schedulePart']) {
					continue;
				}

				if($eSale['walletPart'] > 0.0 and round($wallet - $envelope, 2) < $eSale['walletPart']) {
					$walletStopped = TRUE;
					continue;
				}

				if(self::debitWallet($eSale)) {
					$envelope = round($envelope - $eSale['schedulePart'], 2);
				}

			}

		\selling\Sale::model()->commit();

	}

	/**
	 * Le débit au passage à l'état livré, que `\selling\SaleLib::update()` appelle pour toute vente :
	 * la vente livrée prend son rang parmi les ventes livrées impayées de l'adhérent
	 * (`debitWalletByCustomer()`), et ne se règle que si le solde couvre aussi toutes celles qui la
	 * précèdent.
	 *
	 * Une vente que la cagnotte ne règle pas, celle d'une boutique ou d'un contrat réglé autrement,
	 * sort à la première question, sans lire les autres ventes du client : un client de boutique
	 * en porte des centaines.
	 */
	public static function debitWalletByDelivery(\selling\Sale $eSale): void {

		$eSale->expects(['id', 'customer']);

		if(self::getSalesSettledByWallet([$eSale['id']]) === []) {
			return;
		}

		self::debitWalletByCustomer($eSale['customer']);

	}

	/**
	 * Les souscriptions dont ces ventes portent un panier.
	 *
	 * Une date qu'aucune vente ne sert plus sort du montant du contrat
	 * (`SubscriptionDistribution::getUnservedSql()`, décidé le 2026-11-25), et y revient quand une
	 * vente la sert de nouveau. `\selling\SaleLib` lit donc ces souscriptions avant d'annuler, de
	 * rétablir ou de supprimer, puisqu'une suppression efface les lignes qui les nomment, et
	 * repartage leurs échéances après le geste, dans sa transaction
	 * (`SubscriptionPaymentLib::recalculateBySubscriptions()`). `\selling\ItemLib` lit la souscription
	 * sur la ligne qu'il retire.
	 *
	 * Une requête même pour une vente qui n'est pas d'AMAP, et non une sortie avant elle comme dans
	 * `\selling\ItemLib` : seule la ligne nomme la souscription, la vente ne porte aucune marque qui
	 * dirait qu'elle sert un panier.
	 */
	public static function getSubscriptionsBySales(\Collection $cSale): \Collection {

		return \selling\Item::model()
			->whereSale('IN', $cSale)
			->whereSubscription('!=', NULL)
			->getColumn('subscription');

	}

	/**
	 * D2 : une vente de distribution débitée par `debitWallet()` qui quitte l'état livré, qu'elle
	 * repasse confirmée ou soit annulée, rend à la cagnotte ce qu'elle lui a pris (arbitré
	 * le 04/10). `\selling\SaleLib::update()` l'appelle à chaque sortie de l'état livré.
	 *
	 * Rien n'est supprimé, comme pour le pointage annulé de D1 (cadrage § 4) : le règlement par la
	 * cagnotte est clos dès sa création (`PaymentLib::writeWallet()`), et `PaymentLib` refuse de
	 * modifier ou de supprimer un règlement clos. Le remboursement est donc un second règlement par la
	 * cagnotte, payé, pour l'opposé du net : `WalletLib::createFromPayment()` en fait une ligne
	 * `out-sale` positive, qui recrédite la cagnotte. Le net réglé de la vente revient à zéro, que
	 * `PaymentTransactionLib::recalculate()` lit comme non réglé, ce qui rouvre le débit à la
	 * livraison suivante.
	 *
	 * Le déclencheur est la présence d'un débit par la cagnotte non encore remboursé, pas le mode de
	 * règlement : un débit fait avant un changement de mode se rembourse quand même, et une vente
	 * facturée, que `debitWallet()` ne débite jamais, n'a rien à rembourser.
	 *
	 * ⚠️ Un règlement par la cagnotte saisi à la main sur une vente de distribution ne se distingue
	 * pas d'un débit de `debitWallet()` : il se rembourse de même à la sortie de l'état livré.
	 */
	public static function refundWallet(\selling\Sale $eSale): void {

		$hasSubscription = \selling\Item::model()
			->whereSale($eSale)
			->whereSubscription('!=', NULL)
			->exists();

		if($hasSubscription === FALSE) {
			return;
		}

		$eSaleRead = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($eSale)
			->get();

		$eMethodWallet = \payment\MethodLib::getByFqn($eSaleRead['structure'], \payment\MethodLib::WALLET);

		$net = round(\payment\Payment::model()
			->whereSale($eSaleRead)
			->whereMethod($eMethodWallet)
			->whereStatus(\payment\Payment::PAID)
			->getValue(new \Sql('SUM(amountIncludingVat)', 'float')) ?? 0.0, 2);

		if($net <= 0.0) {
			return;
		}

		\payment\PaymentTransactionLib::addCollection($eSaleRead, new \Collection([
			new \payment\Payment([
				'method' => $eMethodWallet,
				'amountIncludingVat' => -1 * $net,
				'status' => \payment\Payment::PAID,
				'paidAt' => \Clock::date()
			])
		]));

		// `\selling\SaleLib::update()` recalcule ensuite la vente qu'il tient, et `recalculatePayment()`
		// y réécrit le statut de règlement depuis son `paymentAmount` : le net recalculé doit donc
		// revenir sur cet élément, sinon le statut d'avant le remboursement est réécrit par-dessus.
		$eSale->merge($eSaleRead->extracts(['paymentStatus', 'paymentAmount', 'paidAt']));

	}

	/**
	 * R10 : les ventes qui portent une ligne de cette souscription sur une date postérieure à
	 * `$endAt`, chacune avec ces lignes en `cItemSubscription`.
	 *
	 * ⚠️ Seules les lignes mères se lisent (`ingredientOf IS NULL`) : `\selling\ItemLib::deleteCollection()`
	 * retire déjà les ingrédients d'une ligne composée, qui héritent de sa souscription par le `clone`
	 * de `ItemLib::buildIngredients()` (`selling/lib/Item.l.php:864`). Les lire aussi les ferait
	 * supprimer deux fois. La borne est celle de `getSubscriptionItemsBySales()`, pour une autre
	 * raison : là, ne pas compter deux fois.
	 *
	 * La date se lit sur la ligne, que R1 garde alignée sur sa vente, et la borne est celle de
	 * `SubscriptionDistributionLib::deleteAfterBySubscription()` : strictement après.
	 *
	 * La vente vient avec la sélection de `selling` et non avec celle de la ligne : elle repart dans
	 * `recalculate()` puis, vidée, dans `SaleLib::update()`, et elle passe par les `accept*` de R12.
	 */
	public static function getBySubscriptionAfter(Subscription $eSubscription, string $endAt): \Collection {

		$cItem = self::selectSubscriptionItems($eSubscription)
			->whereDeliveredAt('>', $endAt)
			->getCollection();

		return self::groupSubscriptionItems($cItem);

	}

	/**
	 * Les ventes du producteur sur la date de cette livraison : son annulation comme son report les
	 * annulent toutes, puisque rien n'est plus livré par lui ce jour-là (G9-21). Même lecture que la
	 * création des ventes, qui retrouve ainsi une vente annulée et ne la recrée pas.
	 */
	public static function getByHolder(DistributionHolder $e): \Collection {

		$e->expects(['distribution' => ['shopDate'], 'producer' => ['producer']]);

		return self::getByDistribution($e['producer']['producer'], $e['distribution']);

	}

	/**
	 * Les ventes de la date d'accueil qui reçoivent les paniers d'un report du producteur, la quantité
	 * déjà ajoutée (`prepareSubscriptionNumber()`), sur le modèle du report d'une absence
	 * (`SubscriptionDistributionLib::absent()`). Une souscription sans vente sur la date d'accueil n'a
	 * rien à reprendre : la création des ventes de la date servira le report par la seconde passe.
	 *
	 * Une vente par souscription et non par adhérent : deux souscriptions d'un même adhérent partagent
	 * la vente, mais chacune n'en porte que ses propres lignes, que `updateSubscriptionItems()` écrit
	 * une à une.
	 *
	 * Chaque panier dit s'il entre ainsi dans une vente (`soldHosted`), ce qui décide de sa marque
	 * (`SubscriptionDistributionLib::postponeHosted()`).
	 */
	public static function prepareHosted(\Collection $cSubscriptionDistribution, Distribution $eDistributionHost): \Collection {

		$eDistributionHost->expects(['shopDate']);

		$cSubscription = new \Collection();
		$numbers = [];

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			$eSubscription = $eSubscriptionDistribution['subscription'];

			if($cSubscription->offsetExists($eSubscription['id']) === FALSE) {
				$cSubscription[$eSubscription['id']] = $eSubscription;
				$numbers[$eSubscription['id']] = 0.0;
			}

			$numbers[$eSubscription['id']] += $eSubscriptionDistribution['number'] ?? $eSubscription['number'];

		}

		$cDistributionHost = new \Collection([$eDistributionHost['id'] => $eDistributionHost]);
		$cSaleHost = new \Collection();
		$sold = [];

		foreach($cSubscription as $subscriptionId => $eSubscription) {

			$cSale = self::getBySubscriptionAndDistributions($eSubscription, $cDistributionHost);

			self::prepareSubscriptionNumber($cSale, $numbers[$subscriptionId]);

			foreach($cSale as $eSale) {
				$cSaleHost[] = $eSale;
			}

			$sold[$subscriptionId] = $cSale->notEmpty();

		}

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$eSubscriptionDistribution['soldHosted'] = $sold[$eSubscriptionDistribution['subscription']['id']];
		}

		return $cSaleHost;

	}

	/**
	 * G3 : les ventes qui portent une ligne de cette souscription sur l'une de ces distributions, sur
	 * la forme de `getBySubscriptionAfter()`. Ce sont la date que l'adhérent quitte et celle qui
	 * accueille son report, qui ne tombent jamais sur la même vente, une vente n'ayant qu'une date.
	 *
	 * La date se lit sur la ligne par sa date de boutique, la colonne que l'anti-join de
	 * `SubscriptionDistributionLib::selectMissing()` lit pour ne pas servir deux fois.
	 */
	public static function getBySubscriptionAndDistributions(Subscription $eSubscription, \Collection $cDistribution): \Collection {

		$cItem = self::selectSubscriptionItems($eSubscription)
			->whereShopDate('IN', $cDistribution->getColumnCollection('shopDate'))
			->getCollection();

		return self::groupSubscriptionItems($cItem);

	}

	/**
	 * La vente de cette date que chacune de ces souscriptions doit encore, pour celles qui se règlent à
	 * chaque distribution, dérogation comprise : rien n'y est encaissé (`isDue()`). Une souscription
	 * sans vente due n'a pas de clé. La vente se trouve par ses lignes : c'est la ligne qui porte la
	 * souscription, et la date de boutique celle de la distribution. Deux souscriptions d'un même
	 * producteur partagent la même vente.
	 *
	 * @return array<int, \selling\Sale> par identifiant de souscription
	 */
	public static function getDueBySubscriptions(\Collection $cSubscription, \shop\Date $eShopDate): array {

		$cSubscriptionSale = $cSubscription->find(fn(Subscription $eSubscription) => SubscriptionLib::getPaymentMode($eSubscription)[0] === Contract::SALE);

		if($cSubscriptionSale->empty()) {
			return [];
		}

		$cItem = \selling\Item::model()
			->select(['subscription', 'sale' => ['priceExcludingVat', 'priceIncludingVat', 'paymentStatus']])
			->whereSubscription('IN', $cSubscriptionSale)
			->whereShopDate($eShopDate)
			->whereIngredientOf(NULL)
			->whereStatus('NOT IN', [\selling\Sale::CANCELED, \selling\Sale::EXPIRED])
			->getCollection();

		$salesBySubscription = [];

		foreach($cItem as $eItem) {

			if(self::isDue($eItem['sale'])) {
				$salesBySubscription[$eItem['subscription']['id']] = $eItem['sale'];
			}

		}

		return $salesBySubscription;

	}

	/**
	 * Ce que ces souscriptions doivent encore sur ces dates une fois livrées : réglées à chaque
	 * distribution, la vente livrée dont rien n'est encaissé ; sur facture, la facture émise qui porte
	 * la vente et dont rien n'est encaissé. Une vente sans facture émise n'a encore rien à régler sur
	 * facture. Lu par la relance des impayés, sur une date, pour les contrats réglés à la distribution
	 * (`RemindLib::getUnpaidRecipients()`). Ce qu'un contrat doit encore, une pièce réglée en partie
	 * comprise, se lit par `getOwedBySubscriptions()`.
	 *
	 * Une pièce se rend une fois avec les souscriptions qu'elle porte, une vente réunissant les
	 * contrats d'un même producteur à une date, et une facture plusieurs dates. `amount` est la
	 * somme de ses lignes de ces souscriptions, remise déduite : la pièce peut porter des achats faits
	 * hors de l'AMAP, que le bureau n'a pas à connaitre.
	 *
	 * @return array<string, array{payer: \selling\Sale|\selling\Invoice, cSubscription: \Collection, amount: float}> par pièce
	 */
	public static function getUnpaidBySubscriptions(\Collection $cSubscription, \Collection $cShopDate): array {

		$cSubscriptionPayer = $cSubscription->find(fn(Subscription $eSubscription) => in_array(SubscriptionLib::getPaymentMode($eSubscription)[0], [Contract::SALE, Contract::INVOICE], TRUE));

		if(
			$cSubscriptionPayer->empty() or
			$cShopDate->empty()
		) {
			return [];
		}

		$cItem = \selling\Item::model()
			->select([
				'subscription', 'netPriceIncludingVat',
				'sale' => [
					'priceExcludingVat', 'priceIncludingVat', 'paymentStatus', 'deliveredAt',
					'invoice' => ['number', 'date', 'priceExcludingVat', 'priceIncludingVat', 'status', 'paymentStatus']
				]
			])
			->whereSubscription('IN', $cSubscriptionPayer)
			->whereShopDate('IN', $cShopDate)
			->whereIngredientOf(NULL)
			->whereStatus(\selling\Sale::DELIVERED)
			->getCollection();

		$unpaid = [];

		foreach($cItem as $eItem) {

			$eSubscription = $cSubscriptionPayer[$eItem['subscription']['id']];
			$eInvoice = $eItem['sale']['invoice'];

			if(SubscriptionLib::getPaymentMode($eSubscription)[0] === Contract::SALE) {
				$ePayer = $eItem['sale'];
			} else if($eInvoice->notEmpty() and in_array($eInvoice['status'], [\selling\Invoice::CONFIRMED, \selling\Invoice::GENERATED], TRUE)) {
				$ePayer = $eInvoice;
			} else {
				continue;
			}

			if(self::isDue($ePayer) === FALSE) {
				continue;
			}

			$payer = $ePayer::class.'-'.$ePayer['id'];

			$unpaid[$payer] ??= ['payer' => $ePayer, 'cSubscription' => new \Collection(), 'amount' => 0.0];
			$unpaid[$payer]['cSubscription'][$eSubscription['id']] = $eSubscription;
			$unpaid[$payer]['amount'] = SubscriptionLib::getAmountSum($unpaid[$payer]['amount'], $eItem['netPriceIncludingVat']);

		}

		return $unpaid;

	}

	/**
	 * Ce que les lignes livrées de ces souscriptions doivent encore au producteur, pour celles qui se
	 * règlent à chaque distribution ou sur facture, dérogation comprise (`SubscriptionLib::getPaymentMode()`).
	 * L'onglet Règlements du producteur (`SubscriptionPaymentLib::getDueByProducer()`), le bilan d'un
	 * contrat archivé et le panneau de son archivage (`BalanceLib`) le lisent ici, pour dire la même somme ;
	 * le bilan et le panneau en retirent les distributions annulées (`BalanceLib::getOwedHeld()`).
	 *
	 * Rend les lignes livrées au plus tard aujourd'hui, indexées par identifiant, chacune avec :
	 * - `ePayer`, la pièce qui la règle : sa vente à la distribution, sa facture émise sur facture, et
	 *   une facture vide quand aucune facture émise ne la porte, un brouillon ne se réglant pas ;
	 * - `owed`, ce qu'elle doit encore : son montant quand rien n'est encaissé sur la pièce
	 *   (`PAYMENT_DUE`), sa part de ce qui en reste dû quand la pièce est réglée en partie
	 *   (`SubscriptionPaymentLib::getOwedByItems()`), et `NULL` quand la pièce n'est pas à régler
	 *   (`isOwed()`, un avoir compris) ou n'a pas encore à l'être.
	 */
	public static function getOwedBySubscriptions(\Collection $cSubscription): \Collection {

		$cSubscriptionPayer = $cSubscription->find(fn(Subscription $eSubscription) => in_array(SubscriptionLib::getPaymentMode($eSubscription)[0], [Contract::SALE, Contract::INVOICE], TRUE));

		if($cSubscriptionPayer->empty()) {
			return new \Collection();
		}

		$cItem = \selling\Item::model()
			->select([
				'id', 'subscription', 'netPriceIncludingVat', 'deliveredAt',
				'sale' => [
					'priceExcludingVat', 'priceIncludingVat', 'paymentStatus', 'paymentAmount', 'deliveredAt',
					// L'onglet Règlements ordonne les ventes dues par leur date de livraison : la lire ici coûte au
					// bilan et au panneau une requête en IN, une seule quelle que soit la taille du contrat.
					'shopDate' => ['deliveryDate'],
					// `paidAt` pour la pastille de paiement de la facture dans l'historique des règlements (`PaymentHistoryUi`).
					'invoice' => ['number', 'date', 'dueDate', 'status', 'priceExcludingVat', 'netPriceIncludingVat', 'paymentStatus', 'paymentAmount', 'paidAt']
				]
			])
			->whereSubscription('IN', $cSubscriptionPayer)
			->whereIngredientOf(NULL)
			->whereStatus(\selling\Sale::DELIVERED)
			->whereDeliveredAt('<=', \Clock::date())
			->getCollection(NULL, NULL, 'id');

		// Les lignes de chaque pièce réglée en partie, pour lui partager ce qui reste dû d'un seul tenant.
		$partial = [];

		foreach($cItem as $eItem) {

			$eInvoice = $eItem['sale']['invoice'];

			if(SubscriptionLib::getPaymentMode($cSubscriptionPayer[$eItem['subscription']['id']])[0] === Contract::SALE) {
				$eItem['ePayer'] = $eItem['sale'];
			} else if($eInvoice->notEmpty() and in_array($eInvoice['status'], [\selling\Invoice::CONFIRMED, \selling\Invoice::GENERATED], TRUE)) {
				$eItem['ePayer'] = $eInvoice;
			} else {
				$eItem['ePayer'] = new \selling\Invoice();
			}

			$eItem['owed'] = NULL;

			if(
				$eItem['ePayer']->empty() or
				self::isOwed($eItem['ePayer']) === FALSE
			) {
				continue;
			}

			if(in_array($eItem['ePayer']['paymentStatus'], self::PAYMENT_DUE, TRUE)) {
				$eItem['owed'] = $eItem['netPriceIncludingVat'];
			} else if($eItem['ePayer']['paymentStatus'] === $eItem['ePayer']::PARTIAL_PAID) {
				$payer = $eItem['ePayer']::class.'-'.$eItem['ePayer']['id'];
				$partial[$payer] ??= ['ePayer' => $eItem['ePayer'], 'cItem' => new \Collection()];
				$partial[$payer]['cItem'][$eItem['id']] = $eItem;
			}

		}

		foreach($partial as ['ePayer' => $ePayer, 'cItem' => $cItemPartial]) {

			foreach(SubscriptionPaymentLib::getOwedByItems($ePayer, $cItemPartial) as $item => $owed) {
				$cItem[$item]['owed'] = $owed;
			}

		}

		return $cItem;

	}

	/**
	 * Les ventes de la prochaine distribution de ces souscriptions, réglées à chaque distribution
	 * (`eDistributionNext`, `SubscriptionDistributionLib::fillSubscriptionsNextDistribution()`), pas
	 * encore livrées, ni annulées ni expirées, et qui restent à régler (`isDue()`) : ce que
	 * l'onglet Règlements replie sous la prochaine distribution. Une vente livrée aujourd'hui est déjà
	 * à régler (`getOwedBySubscriptions()`).
	 *
	 * Une ligne par vente, avec `eSale`, `cSubscription`, les souscriptions de ses lignes, et `amount`,
	 * leur montant remise déduite (`netPriceIncludingVat`), seules les lignes de ces souscriptions
	 * comptant : une vente réunit les contrats d'un même producteur à une date.
	 *
	 * @return list<array{eSale: \selling\Sale, cSubscription: \Collection, amount: float}>
	 */
	public static function getNextSalesBySubscriptions(\Collection $cSubscription): array {

		if($cSubscription->empty()) {
			return [];
		}

		$cItem = \selling\Item::model()
			->select([
				'id', 'subscription', 'shopDate', 'netPriceIncludingVat',
				'sale' => ['paymentStatus', 'priceExcludingVat']
			])
			->whereSubscription('IN', $cSubscription)
			->whereShopDate('IN', array_unique($cSubscription->makeArray(fn(Subscription $eSubscription) => $eSubscription['eDistributionNext']['shopDate']['id'])))
			->whereIngredientOf(NULL)
			->whereStatus('NOT IN', [\selling\Sale::DELIVERED, \selling\Sale::CANCELED, \selling\Sale::EXPIRED])
			->sort(['id' => SORT_ASC])
			->getCollection();

		$sales = [];

		foreach($cItem as $eItem) {

			$eSubscription = $cSubscription[$eItem['subscription']['id']];

			// La même date peut être la prochaine d'une souscription et une autre que la prochaine d'une seconde.
			if(
				$eItem['shopDate']->is($eSubscription['eDistributionNext']['shopDate']) === FALSE or
				self::isDue($eItem['sale']) === FALSE
			) {
				continue;
			}

			$sale = $eItem['sale']['id'];

			$sales[$sale] ??= ['eSale' => $eItem['sale'], 'cSubscription' => new \Collection(), 'amount' => 0.0];
			$sales[$sale]['cSubscription'][$eSubscription['id']] = $eSubscription;
			$sales[$sale]['amount'] = SubscriptionLib::getAmountSum($sales[$sale]['amount'], $eItem['netPriceIncludingVat']);

		}

		return array_values($sales);

	}

	/**
	 * Les factures émises entre ces deux jours (après `$dateAfter`, jusqu'à `$dateUntil` inclus) qui
	 * portent une vente livrée d'une de ces souscriptions sur facture (`$subscriptions`, une
	 * sous-requête, chacune lue avec `$propertiesSubscription`), et dont rien n'est encaissé :
	 * ce que la relance des impayés rattache à une distribution (`RemindLib::getUnpaidRecipients()`).
	 * `$dateAfter` à `NULL` n'a pas de borne basse. Même forme que `getUnpaidBySubscriptions()`.
	 *
	 * La date est celle de la facture (`Invoice::date`), que le producteur pose en l'émettant : une
	 * facture qu'il antidate avant la distribution déjà relancée n'est rappelée par aucune, et le
	 * bilan de la saison la montre.
	 *
	 * @return array<string, array{payer: \selling\Invoice, cSubscription: \Collection}> par facture
	 */
	public static function getUnpaidByInvoiceDate(\Sql $subscriptions, array $propertiesSubscription, ?string $dateAfter, string $dateUntil): array {

		$cItem = \selling\Item::model()
			->select([
				'subscription' => $propertiesSubscription,
				'sale' => [
					'invoice' => ['number', 'priceExcludingVat', 'priceIncludingVat', 'status', 'paymentStatus']
				]
			])
			->whereSubscription('IN', $subscriptions)
			->whereSale('IN', new \selling\SaleModel()
				->select('id')
				->whereInvoice('IN', new \selling\InvoiceModel()
					->select('id')
					->whereDate('>', $dateAfter, if: $dateAfter !== NULL)
					->whereDate('<=', $dateUntil)
					->whereStatus('IN', [\selling\Invoice::CONFIRMED, \selling\Invoice::GENERATED])
					->getSql('t'))
				->getSql())
			->whereIngredientOf(NULL)
			->whereStatus(\selling\Sale::DELIVERED)
			->getCollection();

		$unpaid = [];

		foreach($cItem as $eItem) {

			$eInvoice = $eItem['sale']['invoice'];

			$eSubscription = $eItem['subscription'];

			if(
				SubscriptionLib::getPaymentMode($eSubscription)[0] !== Contract::INVOICE or
				self::isDue($eInvoice) === FALSE
			) {
				continue;
			}

			$payer = $eInvoice::class.'-'.$eInvoice['id'];

			$unpaid[$payer] ??= ['payer' => $eInvoice, 'cSubscription' => new \Collection()];
			$unpaid[$payer]['cSubscription'][$eSubscription['id']] = $eSubscription;

		}

		return $unpaid;

	}

	/**
	 * Ce que le foyer règle à la distribution en tête de son accueil, posé sur chaque ligne
	 * (`eSaleDue`, vide quand rien n'est dû) : la vente du jour d'un contrat réglé à chaque
	 * distribution, tant que rien n'y est encaissé. Une vente réunit les contrats d'un même
	 * producteur, elle ne se dit donc qu'une fois, sur la première de leurs lignes. Une distribution
	 * passée ne demande plus rien ce jour-là, son reste éventuel n'étant pas une somme du jour.
	 *
	 * La vente due est celle de `getDueBySubscriptions()`, que le rappel de ce qui reste à régler
	 * lit aussi : l'accueil et l'e-mail de la veille annoncent la même somme.
	 */
	public static function fillHomeDue(Distribution $eDistribution): void {

		$eDistribution->expects(['shopDate' => ['deliveryDate'], 'cSubscriptionDistribution']);

		$cSubscriptionDistribution = $eDistribution['cSubscriptionDistribution'];

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$eSubscriptionDistribution['eSaleDue'] = new \selling\Sale();
		}

		if($eDistribution['shopDate']['deliveryDate'] < \Clock::date()) {
			return;
		}

		$salesBySubscription = self::getDueBySubscriptions($cSubscriptionDistribution->getColumnCollection('subscription'), $eDistribution['shopDate']);

		$salesSaid = [];

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			$eSale = $salesBySubscription[$eSubscriptionDistribution['subscription']['id']] ?? new \selling\Sale();

			if($eSale->notEmpty() and in_array($eSale['id'], $salesSaid, TRUE) === FALSE) {
				$eSubscriptionDistribution['eSaleDue'] = $eSale;
				$salesSaid[] = $eSale['id'];
			}

		}

	}

	/**
	 * Ce que la feuille de distribution dit du règlement de chaque souscription réglée à chaque
	 * distribution : la vente du jour (`eSale`), les ventes des distributions passées restées à régler
	 * (`cSaleForgotten`, l'oubli qui revient tant qu'il n'est pas réglé), et celles que « Réglé »
	 * pointe en une fois (`cSalePayable`, pour `amountPayable`), et si la vente du jour est réglée
	 * (`salePaid`). Chaque vente lue porte son reste (`owed`), que l'oubli affiche et que « Réglé »
	 * additionne, et si elle est à régler (`isOwed`) : un avoir ne l'est jamais, donc une vente du jour
	 * qui en est un se dit réglée. Ses règlements payés (`cPaymentPaid`) nomment les moyens d'une vente
	 * réglée : un règlement en attente ou en échec n'a rien encaissé. Rien ne retient un oubli : c'est
	 * une vente non réglée, qui sort de la feuille quand elle est réglée.
	 *
	 * Une vente expirée reste la vente du jour : la naissance des ventes ne passe qu'une fois sur une
	 * date (`saleCreatedAt`), donc aucune autre ne viendra, et la ligne sert encore le panier
	 * (`SubscriptionDistribution::getUnservedSql()` n'écarte que l'annulation). Elle attend que le
	 * producteur la confirme de nouveau (`acceptStatusConfirmed()`), ou que la fermeture de la date de
	 * boutique l'annule, en général. D'ici là elle ne revient pas en oubli, et « Encaisser » ne la
	 * pointe pas : une vente qui porte une souscription n'expire que si une tentative de paiement par
	 * carte est ouverte ou payée (`\shop\SaleLib::keepSubscriptionDue()`), qu'un second encaissement
	 * doublerait.
	 *
	 * Les oublis sont ceux de l'adhérent chez ce producteur, et non du seul rang : ils se lisent sur
	 * toutes les souscriptions de sa fiche réglées à la distribution, servies ce jour-là ou non, par la
	 * population de l'onglet Règlements (`SubscriptionLib::selectByProducer()`). La feuille que cet
	 * onglet désigne règle ainsi tout ce qu'il compte, un contrat fini avant cette date compris, et une
	 * vente réglée en partie pour son reste, comme l'onglet la compte : ce qui reste à régler est ce
	 * que `isOwed()` dit, et non le seul `PAYMENT_DUE`, qui ne voit pas un reste.
	 * Une ligne datée du jour n'est jamais un oubli : elle donne la vente du jour au rang de sa propre
	 * souscription, et rien aux autres.
	 *
	 * Les ventes se trouvent par leurs lignes, comme dans `fillHomeDue()`, et se lisent avec la
	 * sélection de `selling` : le pointage repart de ces ventes, et `acceptUpdatePayment()` lit leurs
	 * règlements. Une vente réunit les contrats d'un même producteur, donc deux souscriptions d'un même
	 * adhérent chez lui portent la même vente, et deux rangs d'une même fiche les mêmes oublis.
	 */
	public static function fillSheetSales(\Collection $cSubscription, Distribution $eDistribution, Producer $eProducer): void {

		$eDistribution->expects(['shopDate' => ['deliveryDate']]);
		$cSubscription->expects(['customerProducer']);

		foreach($cSubscription as $eSubscription) {
			$eSubscription['eSale'] = new \selling\Sale();
			$eSubscription['cSaleForgotten'] = new \Collection();
			$eSubscription['cSalePayable'] = new \Collection();
			$eSubscription['cSaleSent'] = new \Collection();
			$eSubscription['amountPayable'] = 0.0;
			$eSubscription['salePaid'] = FALSE;
		}

		if($cSubscription->empty()) {
			return;
		}

		$date = $eDistribution['shopDate']['deliveryDate'];

		$customers = array_unique($cSubscription->makeArray(fn(Subscription $eSubscription) => $eSubscription['customerProducer']['id']));

		$cSubscriptionCustomer = SubscriptionLib::selectByProducer($eProducer)
			->select(['id', 'customerProducer', 'paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing']])
			->whereCustomerProducer('IN', $customers)
			->getCollection(NULL, NULL, 'id')
			->find(fn(Subscription $eSubscription) => SubscriptionLib::getPaymentMode($eSubscription)[0] === Contract::SALE);

		$cItem = \selling\Item::model()
			->select(['subscription', 'sale', 'shopDate' => ['deliveryDate']])
			->whereSubscription('IN', $cSubscriptionCustomer)
			->whereIngredientOf(NULL)
			->whereStatus('!=', \selling\Sale::CANCELED)
			->getCollection()
			->find(fn(\selling\Item $eItem) => $eItem['shopDate']['deliveryDate'] <= $date);

		if($cItem->empty()) {
			return;
		}

		$cSale = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId('IN', $cItem->getColumnCollection('sale')->getIds())
			->getCollection(NULL, NULL, 'id');

		$salesSent = \payment\TerminalLib::getSalesSent($cSale);

		foreach($cSale as $eSale) {
			$eSale['owed'] = \payment\PaymentTransactionLib::getOwedByElement($eSale);
			$eSale['isOwed'] = self::isOwed($eSale);
			$eSale['cPaymentPaid'] = $eSale['cPayment']->find(fn(\payment\Payment $ePayment) => $ePayment['status'] === \payment\Payment::PAID);
			$eSale['isReaderSent'] = in_array($eSale['id'], $salesSent, TRUE);
		}

		// Les oublis de chaque fiche, que tous ses rangs reçoivent.
		$salesForgotten = array_fill_keys($customers, []);

		foreach($cItem as $eItem) {

			$eSale = $cSale[$eItem['sale']['id']];

			if($eItem['shopDate']->is($eDistribution['shopDate'])) {

				if($cSubscription->offsetExists($eItem['subscription']['id'])) {
					$cSubscription[$eItem['subscription']['id']]['eSale'] = $eSale;
				}

			} else if(
				$eSale['isOwed'] and
				$eSale['preparationStatus'] !== \selling\Sale::EXPIRED
			) {
				$customer = $cSubscriptionCustomer[$eItem['subscription']['id']]['customerProducer']['id'];
				$salesForgotten[$customer][$eSale['id']] = $eSale;
			}

		}

		foreach($cSubscription as $eSubscription) {

			$eSubscription['cSaleForgotten'] = new \Collection($salesForgotten[$eSubscription['customerProducer']['id']])->sort(['shopDate' => ['deliveryDate']]);

			$cSaleOwed = $eSubscription['eSale']->empty() ? new \Collection() : new \Collection([$eSubscription['eSale']['id'] => $eSubscription['eSale']]);

			foreach($eSubscription['cSaleForgotten'] as $saleId => $eSale) {
				$cSaleOwed[$saleId] = $eSale;
			}

			$eSubscription['cSalePayable'] = $cSaleOwed->find(fn(\selling\Sale $eSale) => (
				$eSale['isOwed'] and
				$eSale['preparationStatus'] !== \selling\Sale::EXPIRED and
				$eSale->acceptUpdatePayment()
			));

			// « Réglé » compte toute vente du rang : une seule qu'un envoi attend au TPE ferme le geste, et le
			// rang le dit à sa place (`SheetUi::getSales()`), comme `doPay` le refuse.
			$eSubscription['cSaleSent'] = $eSubscription['cSalePayable']->find(fn(\selling\Sale $eSale) => $eSale['isReaderSent']);
			$eSubscription['amountPayable'] = round($eSubscription['cSalePayable']->sum('owed'), 2);
			// Une vente qui ne sera pas payée n'est plus à régler, mais rien n'y est encaissé : elle ne se dit pas réglée.
			$eSubscription['salePaid'] = (
				$eSubscription['eSale']->notEmpty() and
				$eSubscription['eSale']['isOwed'] === FALSE and
				$eSubscription['eSale']['paymentStatus'] !== \selling\Sale::NEVER_PAID
			);

		}

	}

	/**
	 * Les moyens de règlement qu'accepte une vente de distribution, ceux que ses contrats acceptent
	 * (`ContractLib::getPaymentMethods()`), ou NULL pour une vente qui n'en borne aucun.
	 *
	 * Un contrat accepte les moyens qu'il nomme et que la structure productrice encaisse encore, selon
	 * le mode de règlement effectif de la souscription, dérogation comprise : sous la cagnotte et sous
	 * l'échéancier, la carte n'en est un que si le producteur encaisse la recharge par carte.
	 *
	 * Une vente qui réunit deux contrats d'un même producteur accepte l'union de leurs moyens (G9-40,
	 * H3 arbitrée) : c'est le producteur qui saisit son propre règlement, et l'intersection
	 * peut ne rien laisser. Un contrat qui ne nomme aucun moyen n'en ajoute pas, et une vente dont aucun
	 * contrat n'en nomme garde tous ceux de la structure plutôt que de ne plus pouvoir se régler. Un
	 * contrat qui en nomme sans qu'aucun soit encore accepté ferme le panneau de la vente (`[]`), pour
	 * que ses lignes ne s'y règlent pas par les moyens d'un autre contrat. La feuille de distribution,
	 * qui règle d'un geste toutes les ventes d'un rang, réunit leurs moyens : une vente fermée s'y règle
	 * par ceux d'une autre vente du rang, et le rang ne se ferme que si toutes ses ventes à régler le
	 * sont.
	 */
	public static function getPaymentMethodsAccepted(\selling\Sale $eSale): ?array {
		return self::getPaymentMethodsAcceptedBySales(new \Collection([$eSale['id'] => $eSale]))[$eSale['id']];
	}

	/**
	 * `getPaymentMethodsAccepted()` pour plusieurs ventes à la fois, indexé par vente, leurs articles
	 * lus en une requête : la feuille de distribution la pose sur tous ses rangs. Les moyens d'un
	 * contrat se calculent une fois par mode effectif, et non par ligne : la carte sous la cagnotte
	 * interroge la connexion de la structure à son prestataire de paiement
	 * (`ContractLib::acceptWalletOnline()`).
	 */
	public static function getPaymentMethodsAcceptedBySales(\Collection $cSale): array {

		$methods = array_fill_keys($cSale->getIds(), NULL);

		if($cSale->empty()) {
			return $methods;
		}

		$cItem = \selling\Item::model()
			->select([
				'sale',
				'subscription' => [
					'paymentMode', 'invoicing',
					'contract' => ['paymentMethods', 'paymentMode', 'invoicing', 'producer' => ['producer']]
				]
			])
			->whereSale('IN', $cSale)
			->whereSubscription('!=', NULL)
			->getCollection();

		$closed = [];
		$methodsByContract = [];

		foreach($cItem as $eItem) {

			$sale = $eItem['sale']['id'];
			$eContract = $eItem['subscription']['contract'];

			if($eContract['paymentMethods'] === []) {
				continue;
			}

			[$paymentMode] = SubscriptionLib::getPaymentMode($eItem['subscription']);

			$key = $eContract['id'].'-'.$paymentMode;

			$methodsByContract[$key] ??= ContractLib::getPaymentMethods(new Contract($eContract->getArrayCopy())->merge(['paymentMode' => $paymentMode]))->getIds();

			if($methodsByContract[$key] === []) {
				$closed[$sale] = TRUE;
			}

			$methods[$sale] = array_merge($methods[$sale] ?? [], $methodsByContract[$key]);

		}

		foreach($methods as $sale => $methodsSale) {

			if(isset($closed[$sale])) {
				$methods[$sale] = [];
			} else if($methodsSale !== NULL) {
				$methods[$sale] = array_values(array_unique($methodsSale));
			}

		}

		return $methods;

	}

	/**
	 * Le règlement pointé depuis la feuille de distribution : chaque vente réglée aujourd'hui par ce
	 * moyen, pour son reste dû. Le moyen est gardé par l'appelant, `doPay` (`page/sheet.p.php`), qui
	 * refuse un moyen qui ne se pointe pas à la main.
	 *
	 * Deux chemins, selon ce que la vente a déjà reçu :
	 * - rien d'encaissé (`PAYMENT_DUE`) : `updateNotPaidMethod()` remplace le règlement « non payé »
	 *   qu'elle porte par celui du moyen choisi, puis `updatePaid()` le dit payé, comme pour une
	 *   cotisation (`MembershipLib::pay()`) ;
	 * - réglée en partie : `updateNotPaidMethod()` ne touche pas à une telle vente, et `updatePaid()` ne
	 *   paierait que son règlement « non payé », au moyen de celui-ci, ou rien sans lui. Elle reçoit donc
	 *   un règlement payé du moyen choisi pour son reste, par `addCollection()`, qui retire le « non
	 *   payé » et recalcule la vente, le chemin de `debitWallet()`.
	 *
	 * ⚠️ Le chemin et le reste se décident sur la vente relue sous le verrou que pose
	 * `checkNotSentByElement()`, jamais sur ce que la feuille a lu hors de cette transaction : un
	 * encaissement passé entre les deux, par la cagnotte ou un autre écran, réglerait sinon deux fois.
	 * Une vente qui n'est plus à régler (`isOwed()`), réglée entre-temps ou devenue un avoir, n'est
	 * d'aucun des deux chemins : elle sort sans rien écrire, et le refus la nomme
	 * (`SubscriptionDistribution::pay.notOwed`), comme celui d'une vente qu'un envoi attend au TPE.
	 *
	 * Une transaction par vente, pour que ce verrou en soit la première lecture : les lectures simples
	 * qui suivent, celles du recalcul compris, voient alors tout ce qui a été commité avant lui. Dans
	 * une transaction commune, elles liraient l'instantané pris à la première vente de la boucle, et le
	 * statut recalculé d'une vente suivante ignorerait un règlement commité entre-temps.
	 */
	public static function pay(\Collection $cSale, \payment\Method $eMethod): void {

		$cSaleNotOwed = new \Collection();

		foreach($cSale as $eSale) {

			\selling\Sale::model()->beginTransaction();

				if(\payment\TerminalLib::checkNotSentByElement($eSale) === FALSE) {
					\selling\Sale::model()->commit();
					continue;
				}

				// Lecture verrouillante, comme celle de `checkNotSentByElement()` : seule elle est sûre de voir le
				// dernier état commité si un appelant a déjà ouvert une transaction autour de celle-ci.
				$eSale->merge(
					\selling\Sale::model()
						->select('paymentStatus', 'paymentAmount', 'priceIncludingVat', 'priceExcludingVat', 'deliveredAt')
						->whereId($eSale['id'])
						->getForUpdate()
				);

				if(self::isOwed($eSale) === FALSE) {
					\selling\Sale::model()->commit();
					$cSaleNotOwed[$eSale['id']] = $eSale;
					continue;
				}

				if(in_array($eSale['paymentStatus'], self::PAYMENT_DUE, TRUE)) {

					\payment\PaymentTransactionLib::updateNotPaidMethod($eSale, $eMethod);
					\payment\PaymentTransactionLib::updatePaid($eSale);

				} else if($eSale['paymentStatus'] === \selling\Sale::PARTIAL_PAID) {

					// Un avoir est écarté par `isOwed()`, et `recalculate()` ne pose `PARTIAL_PAID` sur une autre vente que sous son prix : le reste relu est positif.
					\payment\PaymentTransactionLib::addCollection($eSale, new \Collection([
						new \payment\Payment([
							'method' => $eMethod,
							'amountIncludingVat' => \payment\PaymentTransactionLib::getOwedByElement($eSale),
							'status' => \payment\Payment::PAID,
							'paidAt' => \Clock::date()
						])
					]));

				}

			\selling\Sale::model()->commit();

		}

		if($cSaleNotOwed->notEmpty()) {
			SubscriptionDistribution::fail('pay.notOwed', ['cSale' => $cSaleNotOwed]);
		}

	}

	/**
	 * Les ventes à proposer à la facturation pour ces souscriptions sur cette période : livrées entre
	 * les deux dates incluses, avec au moins une ligne de l'une d'elles et aucune ligne d'ailleurs.
	 *
	 * Une facture porte une vente entière, et une vente se fait par adhérent et par date : celle d'un
	 * adhérent engagé à deux contrats d'un même producteur porte les lignes des deux, comme la vente du
	 * jour d'accueil d'un report qui tombe dans la saison suivante, ou une vente qui porte une ligne sans
	 * souscription, commande de la boutique ou ligne ajoutée à la vente. La facture d'un contrat ne
	 * porte que les lignes de ce contrat (décidé le 2026-11-17) : une telle vente ne se propose pas
	 * ici, elle se facture depuis les ventes, et la fiche du contrat la compte à part
	 * (`countMixedForInvoice()`). Une ligne d'ailleurs est aussi celle d'un autre rythme du même
	 * contrat, qui se facture sur ses propres périodes.
	 *
	 * La date est celle de la vente et non de sa distribution : c'est elle que la facturation mensuelle
	 * lit, et une distribution déplacée la réécrit (`DistributionLib::updateShopDate()`). Un panier
	 * reporté après la fin du contrat est dans la vente de sa date d'accueil, qu'une période de son
	 * rythme contient (`ContractLib::getInvoicePeriods()`). Le reste des règles, livrée, non réglée,
	 * non facturée, est celui de `\selling\SaleLib::getForInvoiceBySales()`, qui ne les tient qu'à un
	 * endroit.
	 */
	public static function getIdsForInvoice(\structure\Structure $eStructure, \Collection $cSubscription, string $start, string $end): array {

		if($cSubscription->empty()) {
			return [];
		}

		return self::applyOnlyForInvoice(\selling\Sale::model(), $eStructure, $cSubscription, $start, $end)->getColumn('id');

	}

	/**
	 * Les périodes de ce contrat que le menu « Facturer » propose : celles dont l'écran de facturation a
	 * au moins une vente à facturer. Une période sans vente, toutes mêlées, déjà facturées ou réglées,
	 * n'ouvrirait qu'un écran vide (décidé le 2026-11-17). Les autres restent valables dans l'adresse de
	 * l'écran, qui relit `ContractLib::getInvoicePeriods()`.
	 *
	 * Chaque rythme se lit sur l'étendue de ses périodes, comme dans `countMixedForInvoice()`, puis ce
	 * qui reste à facturer par `\selling\SaleLib::getForInvoiceBySales()`, qui tient seul la règle, et
	 * chaque vente retenue garde la période qui contient sa date.
	 *
	 * @param array<string, \Collection> $invoiced les souscriptions facturées par rythme (`SubscriptionLib::getInvoicedByContract()`)
	 * @param array<string, array> $periods les périodes de `ContractLib::getInvoicePeriods()`
	 */
	public static function getInvoicePeriodsWithSales(\structure\Structure $eStructure, array $invoiced, array $periods): array {

		// Un rythme sans vente garde sa liste vide : ses périodes n'ont rien à facturer.
		$deliveredAtByInvoicing = array_fill_keys(array_column($periods, 'invoicing'), []);

		foreach($invoiced as $invoicing => $cSubscription) {

			$periodsInvoicing = array_filter($periods, fn(array $period) => $period['invoicing'] === $invoicing);

			if($periodsInvoicing === [] or $cSubscription->empty()) {
				continue;
			}

			$deliveredAtByInvoicing[$invoicing] = self::applyOnlyForInvoice(
				\selling\Sale::model()->select(['id', 'deliveredAt']),
				$eStructure,
				$cSubscription,
				min(array_column($periodsInvoicing, 'start')),
				max(array_column($periodsInvoicing, 'end'))
			)
				->getCollection()
				->getColumn('deliveredAt', 'id');

		}

		$salesToInvoice = self::getInvoiceableBySales($eStructure, array_merge(...array_map(array_keys(...), array_values($deliveredAtByInvoicing))));

		// Une vente se range dans les périodes de son propre rythme, jamais dans celles d'un autre rythme
		// dont les dates la contiendraient aussi.
		return array_filter($periods, function(array $period) use($deliveredAtByInvoicing, $salesToInvoice) {

			foreach(array_intersect_key($deliveredAtByInvoicing[$period['invoicing']], $salesToInvoice) as $deliveredAt) {

				if($deliveredAt >= $period['start'] and $deliveredAt <= $period['end']) {
					return TRUE;
				}

			}

			return FALSE;

		});

	}

	/**
	 * Celles de ces ventes que l'écran de facturation propose, en clé. La règle est celle de la
	 * facturation (`\selling\SaleLib::getForInvoiceBySales()`), qui la tient seule, et rend ses ventes par
	 * groupe de client, de mois et de régime de TVA.
	 *
	 * @param int[] $sales
	 * @return array<int, int> par identifiant de vente
	 */
	public static function getInvoiceableBySales(\structure\Structure $eStructure, array $sales): array {

		$salesToInvoice = [];

		foreach(\selling\SaleLib::getForInvoiceBySales($eStructure, $sales) as $eSaleGroup) {
			$salesToInvoice = array_merge($salesToInvoice, array_map(intval(...), explode(',', $eSaleGroup['list'])));
		}

		return array_flip($salesToInvoice);

	}

	/**
	 * Les ventes de ces souscriptions sur cette période que `getIdsForInvoice()` écarte parce qu'elles
	 * portent aussi une ligne d'ailleurs : les mêmes bornes, l'existence inverse.
	 */
	public static function getIdsMixedForInvoice(\structure\Structure $eStructure, \Collection $cSubscription, string $start, string $end): array {

		if($cSubscription->empty()) {
			return [];
		}

		return self::applyForInvoice(\selling\Sale::model(), $eStructure, $cSubscription, $start, $end)
			->where(self::selectItemsOutside($cSubscription)->existsSql())
			->getColumn('id');

	}

	/**
	 * Le nombre de ventes que les périodes de ce contrat écartent de sa facturation et qui restent à
	 * facturer depuis les ventes, que le menu « Facturer » de la fiche nomme à part.
	 *
	 * Chaque rythme se lit de la première borne de ses périodes à la dernière, en une requête : cette
	 * étendue vaut la réunion de ses périodes. Avant la fin du contrat, elles se suivent ; après elle,
	 * une ligne de ces souscriptions n'existe que sur la date d'accueil d'un report, et chacune ouvre la
	 * période qui la contient (`ContractLib::getInvoicePeriods()`).
	 *
	 * Ce qui reste à facturer se lit par `\selling\SaleLib::getForInvoiceBySales()`, qui tient seul la
	 * règle. Il rend des groupes par client, par mois et par régime de TVA : c'est leur `number` qui
	 * compte les ventes.
	 *
	 * @param array<string, \Collection> $invoiced les souscriptions facturées par rythme (`SubscriptionLib::getInvoicedByContract()`)
	 * @param array<string, array> $periods les périodes de `ContractLib::getInvoicePeriods()`
	 */
	public static function countMixedForInvoice(\structure\Structure $eStructure, array $invoiced, array $periods): int {

		$sales = [];

		foreach($invoiced as $invoicing => $cSubscription) {

			$periodsInvoicing = array_filter($periods, fn(array $period) => $period['invoicing'] === $invoicing);

			if($periodsInvoicing === []) {
				continue;
			}

			$sales = array_merge($sales, self::getIdsMixedForInvoice(
				$eStructure,
				$cSubscription,
				min(array_column($periodsInvoicing, 'start')),
				max(array_column($periodsInvoicing, 'end'))
			));

		}

		return \selling\SaleLib::getForInvoiceBySales($eStructure, array_values(array_unique($sales)))->sum('number');

	}

	/** Les ventes de cette structure livrées sur cette période qui portent au moins une ligne de ces souscriptions. */
	private static function applyForInvoice(\selling\SaleModel $mSale, \structure\Structure $eStructure, \Collection $cSubscription, string $start, string $end): \selling\SaleModel {

		return $mSale
			->whereStructure($eStructure)
			->whereDeliveredAt('BETWEEN', new \Sql($mSale->format($start).' AND '.$mSale->format($end)))
			->whereId('IN', new \selling\ItemModel()->select(['sale'])->whereSubscription('IN', $cSubscription)->getSql());

	}

	/** Les ventes de `applyForInvoice()` qui ne portent aucune ligne d'ailleurs, celles que l'écran du contrat propose. */
	private static function applyOnlyForInvoice(\selling\SaleModel $mSale, \structure\Structure $eStructure, \Collection $cSubscription, string $start, string $end): \selling\SaleModel {

		return self::applyForInvoice($mSale, $eStructure, $cSubscription, $start, $end)
			->where('NOT '.self::selectItemsOutside($cSubscription)->existsSql());

	}

	/**
	 * Les lignes de la vente de la requête extérieure qui ne sont d'aucune de ces souscriptions : sans
	 * souscription (commande de la boutique ou ligne ajoutée à la vente), ou d'une autre souscription.
	 * Seules les lignes mères comptent, les ingrédients d'une composition portant la souscription de
	 * leur mère.
	 */
	private static function selectItemsOutside(\Collection $cSubscription): \selling\ItemModel {

		return new \selling\ItemModel()
			->whereSale(new \Sql('m1.id'))
			->whereIngredientOf(NULL)
			->or(
				fn() => $this->whereSubscription(NULL),
				fn() => $this->whereSubscription('NOT IN', $cSubscription)
			);

	}

	/**
	 * Les souscriptions de ce rattachement réglées sur facture, par leur contrat ou par une
	 * dérogation (`SubscriptionLib::getPaymentMode()`). Les brouillons n'en sont pas, comme dans
	 * `SubscriptionLib::getInvoicedByContract()` : une souscription résiliée ou arrivée au terme
	 * garde ses ventes livrées, et elles restent à facturer.
	 *
	 * Leur existence fait paraître l'onglet Règlements, au même titre qu'un contrat réglé par la
	 * cagnotte (`hasSubscriptionsInvoiced()`, lu par `WalletLib::fillByProducer()`).
	 */
	private static function getSubscriptionsInvoiced(Producer $eProducer, array $properties): \Collection {

		$eProducer->expects(['id']);

		$cContract = Contract::model()
			->select(['id', 'name', 'paymentMode', 'invoicing'])
			->whereProducer($eProducer)
			->whereStatus('!=', Contract::DRAFT)
			->getCollection(NULL, NULL, 'id');

		if($cContract->empty()) {
			return new \Collection();
		}

		$cSubscription = Subscription::model()
			->select(array_merge(['id', 'contract', 'status', 'paymentMode', 'invoicing'], $properties))
			->whereContract('IN', $cContract)
			->whereStatus('!=', Subscription::DRAFT)
			->getCollection(NULL, NULL, 'id');

		foreach($cSubscription as $eSubscription) {
			$eSubscription['contract'] = $cContract[$eSubscription['contract']['id']];
			$eSubscription['contract']['producer'] = $eProducer;
		}

		return $cSubscription->find(fn(Subscription $eSubscription) => SubscriptionLib::getPaymentMode($eSubscription)[0] === Contract::INVOICE);

	}

	/**
	 * Si ce rattachement a une souscription réglée sur facture, au sens de
	 * `getSubscriptionsInvoiced()`, dont la condition se lit ici en SQL : la souscription porte le
	 * mode facture, ou n'en porte aucun et suit celui de son contrat (`SubscriptionLib::getPaymentMode()`).
	 * La barre d'onglets le demande sur chaque écran de l'AMAP côté producteur, d'où la seule
	 * question d'existence.
	 */
	public static function hasSubscriptionsInvoiced(Producer $eProducer): bool {

		$eProducer->expects(['id']);

		$invoice = Subscription::model()->format(Contract::INVOICE);

		return Subscription::model()
			->join(Contract::model(), 'm1.contract = m2.id AND m2.producer = '.$eProducer['id'].' AND m2.status != '.Contract::model()->format(Contract::DRAFT))
			->where('m1.status', '!=', Subscription::DRAFT)
			->where('(m1.paymentMode = '.$invoice.' OR (m1.paymentMode IS NULL AND m2.paymentMode = '.$invoice.'))')
			->exists();

	}

	/**
	 * Les livraisons sur facture de ce rattachement, une ligne par mois, par souscription et par
	 * facture, rangées par mois puis par nom : ce que le tableau « Sur facture » de l'onglet
	 * Règlements range (`SubscriptionPaymentLib::getModesByProducer()`).
	 *
	 * Une ligne porte le rythme de facturation de la souscription (`invoicing`), le nombre de paniers
	 * livrés dans le mois, qui est celui des ventes, leur montant, qui est celui des lignes de la
	 * souscription et non de la vente entière, une vente pouvant mêler deux contrats, et la facture,
	 * vide tant que les ventes ne sont pas facturées. Le montant est celui que la facture porte, toutes
	 * taxes comprises et remise déduite (`netPriceIncludingVat`) : le prix d'une ligne ne compte pas
	 * la remise de l'adhérent, et suit le mode de taxe de la vente. Une facture de fin de contrat couvre plusieurs
	 * mois et revient donc sur chacun.
	 *
	 * Le mois est celui de la livraison, que la facturation mensuelle lit aussi
	 * (`getIdsForInvoice()`).
	 */
	public static function getInvoicedByProducer(Producer $eProducer): array {

		$cSubscription = self::getSubscriptionsInvoiced($eProducer, [
			'customerProducer' => ['name']
		]);

		if($cSubscription->empty()) {
			return [];
		}

		$cItem = \selling\Item::model()
			->select([
				'subscription', 'netPriceIncludingVat', 'deliveredAt',
				'sale' => [
					// `dueDate` range la facture en retard, `invoicing` et `profile` disent si elle se marque payée
					// (`\selling\Invoice::acceptPayPayment()`), `paymentAmount` et `netPriceIncludingVat` chiffrent
					// son trop-perçu (`\selling\Invoice::getOverpaid()`), `priceExcludingVat` dit une facture d'avoir, qui
					// n'est pas à régler (`isOwed()`).
					'invoice' => ['number', 'status', 'paymentStatus', 'paymentAmount', 'priceExcludingVat', 'netPriceIncludingVat', 'paidAt', 'dueDate', 'invoicing', 'profile']
				]
			])
			->whereSubscription('IN', $cSubscription)
			->whereIngredientOf(NULL)
			->whereStatus(\selling\Sale::DELIVERED)
			->sort(['deliveredAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$rows = [];
		$salesCounted = [];

		foreach($cItem as $eItem) {

			$eSubscription = $cSubscription[$eItem['subscription']['id']];
			$eInvoice = $eItem['sale']['invoice'];
			$month = substr($eItem['deliveredAt'], 0, 7);

			$key = $month.'-'.$eSubscription['id'].'-'.($eInvoice->empty() ? 0 : $eInvoice['id']);

			if(array_key_exists($key, $rows) === FALSE) {

				$rows[$key] = [
					'month' => $month,
					'eSubscription' => $eSubscription,
					'invoicing' => SubscriptionLib::getPaymentMode($eSubscription)[1],
					'baskets' => 0,
					'amount' => 0.0,
					'eInvoice' => $eInvoice
				];

				$salesCounted[$key] = [];

			}

			// Une vente porte une ligne par produit de la souscription : elle ne compte qu'un panier.
			if(in_array($eItem['sale']['id'], $salesCounted[$key], TRUE) === FALSE) {
				$salesCounted[$key][] = $eItem['sale']['id'];
				$rows[$key]['baskets']++;
			}

			$rows[$key]['amount'] = round($rows[$key]['amount'] + $eItem['netPriceIncludingVat'], 2);

		}

		usort($rows, fn(array $row1, array $row2) => [$row1['month'], $row1['eSubscription']['customerProducer']->getName()] <=> [$row2['month'], $row2['eSubscription']['customerProducer']->getName()]);

		return $rows;

	}

	/**
	 * Les lignes mères d'une souscription qui ne sont ni annulées ni expirées, la vente chargée avec
	 * la sélection de `selling` : elle repart dans `recalculate()`, dans `SaleLib::update()` une fois
	 * vidée, et dans les `accept*` de `getBlocking()`.
	 */
	private static function selectSubscriptionItems(Subscription $eSubscription): \selling\ItemModel {

		$select = \selling\Item::getSelection();
		$select['sale'] = \selling\Sale::getSelection();

		return \selling\Item::model()
			->select($select)
			->whereSubscription($eSubscription)
			->whereIngredientOf(NULL)
			->whereStatus('NOT IN', [\selling\Sale::CANCELED, \selling\Sale::EXPIRED])
			->sort('id');

	}

	/** Les lignes rangées sous leur vente, en `cItemSubscription`, la vente indexée par son identifiant. */
	private static function groupSubscriptionItems(\Collection $cItem): \Collection {

		$cSale = new \Collection();

		foreach($cItem as $eItem) {

			$saleId = $eItem['sale']['id'];

			if($cSale->offsetExists($saleId) === FALSE) {
				$cSale[$saleId] = $eItem['sale'];
				$cSale[$saleId]['cItemSubscription'] = new \Collection();
			}

			$cSale[$saleId]['cItemSubscription'][$eItem['id']] = $eItem;

		}

		return $cSale;

	}

	/**
	 * R10, l'écriture : les lignes de `getBySubscriptionAfter()` sortent par
	 * `\selling\ItemLib::deleteCollection()`, qui recalcule la vente une fois et rend le disponible
	 * des offres, et une vente restée sans ligne est annulée, jamais supprimée (R2).
	 */
	public static function deleteSubscriptionItems(\Collection $cSale): void {

		foreach($cSale as $eSale) {

			\selling\ItemLib::deleteCollection($eSale, $eSale['cItemSubscription']);

			// `recalculate()` pose sur l'élément le compte des lignes qu'il vient de relire en base.
			if($eSale['items'] === 0) {
				\selling\SaleLib::updatePreparationStatus($eSale, \selling\Sale::CANCELED);
			}

		}

	}

	/**
	 * G3 : ce qu'une absence, ou son annulation, change à la ligne de vente d'une date, préparé avant
	 * la transaction pour la même raison que `createByDistribution()`.
	 *
	 * La ligne porte une seule quantité pour la souscription sur la date, la sienne et les reports
	 * qu'elle reçoit (R-29), donc l'absence se retire et le report s'ajoute **sur cette quantité**, et
	 * non en supprimant ou en écrivant une ligne. Une ligne qui tombe à zéro sort de la vente, et
	 * reste alors dans `cItemSubscription`, que `updateSubscriptionItems()` passe à
	 * `deleteSubscriptionItems()` ; les autres passent en `cItemSubscriptionUpdate`.
	 */
	public static function prepareSubscriptionNumber(\Collection $cSale, float $number): void {

		$fw = new \FailWatch();

		foreach($cSale as $eSale) {

			$cItemDelete = new \Collection();
			$cItemUpdate = new \Collection();

			foreach($eSale['cItemSubscription'] as $itemId => $eItem) {

				$numberNew = round($eItem['number'] + $number, 2);

				if($numberNew > 0.0) {
					$eItem->build(['number'], ['number' => $numberNew]);
					$cItemUpdate[$itemId] = $eItem;
				} else {
					$cItemDelete[$itemId] = $eItem;
				}

			}

			$eSale['cItemSubscription'] = $cItemDelete;
			$eSale['cItemSubscriptionUpdate'] = $cItemUpdate;

		}

		$fw->validate();

	}

	/**
	 * L'écriture de `prepareSubscriptionNumber()`, dans la transaction de l'appelant.
	 *
	 * `ItemLib::update()` sur `number` repasse par `preparePricing()`, qui ajoute `price` et fait
	 * recalculer la vente.
	 */
	public static function updateSubscriptionItems(\Collection $cSale): void {

		foreach($cSale as $eSale) {

			foreach($eSale['cItemSubscriptionUpdate'] as $eItem) {
				\selling\ItemLib::update($eItem, ['number']);
			}

		}

		self::deleteSubscriptionItems($cSale->find(fn(\selling\Sale $eSale) => $eSale['cItemSubscription']->notEmpty()));

	}

	/**
	 * Un changement de formule (`SubscriptionLib::update()`) refait les lignes des ventes que la
	 * souscription a déjà engendrées sur la formule choisie, sans quoi elles garderaient l'ancienne
	 * formule à l'ancien prix, que la souscription ne porte plus. Une vente qui ne se retouche plus
	 * (`getBlocking()`) refuse le changement en se nommant, comme l'absence et la résiliation.
	 *
	 * Appelée dans la transaction de l'appelant, sous le verrou de la souscription, avant toute
	 * écriture : le refus clôt la transaction par un `commit()` qui ne fait que rendre le verrou,
	 * comme `\selling\SaleLib::delete()`. Un `rollBack()` remettrait à zéro toute la pile de
	 * transactions (`framework/core/Module.php`), celle d'un appelant comprise.
	 *
	 * La ligne d'une date réunit sur une seule quantité le panier de la date et ceux qu'un report y
	 * amène (R-29). Chacun de ces paniers qui suit la quantité de la souscription, `number` vide sur
	 * sa ligne d'engagement, passe de l'ancienne quantité à la nouvelle, et c'est cet écart qui
	 * s'ajoute à la quantité de la ligne : un panier à la quantité ajustée la garde, comme à la
	 * création (`aggregateCustomers()`). Le prix est celui de la création, le prix payé d'une date
	 * (`SubscriptionPaymentLib::getUnitPricePaid()`).
	 *
	 * La ligne se refait au lieu de se modifier : le nom, l'unité, la TVA et la composition viennent
	 * du produit, et seule la création les pose (`\selling\ItemLib::prepareCreate()`). La vente
	 * reste, avec son numéro.
	 *
	 * `$eSubscriptionBefore` est la souscription en base avant le geste : une formule reposée à
	 * l'identique ne touche à aucune vente.
	 */
	public static function prepareSubscriptionFormula(Subscription $e, Subscription $eSubscriptionBefore): \Collection {

		$e->expects([
			'id', 'product', 'unitPrice', 'number', 'paymentMode', 'invoicing',
			'contract' => ['paymentMode', 'invoicing', 'producer' => ['producer']]
		]);
		$eSubscriptionBefore->expects(['product', 'unitPrice', 'number']);

		if(
			$e['product']->is($eSubscriptionBefore['product']) and
			$e['unitPrice'] === $eSubscriptionBefore['unitPrice'] and
			$e['number'] === $eSubscriptionBefore['number']
		) {
			return new \Collection();
		}

		$cSale = self::groupSubscriptionItems(self::selectSubscriptionItems($e)->getCollection());

		if($cSale->empty()) {
			return $cSale;
		}

		// Le produit est celui du producteur, pas de l'AMAP connectée : l'espèce se lit dans sa base
		$eProduct = \product\ProductLib::getById($e['product']['id'], \product\Product::getSelectionWithoutPlant());
		\product\ProductLib::fillPlants(new \Collection([$eProduct]), \product\Product::PLANT_SELECTION);

		$fw = new \FailWatch();

		$cSaleBlocking = self::getBlocking($cSale);

		if($cSaleBlocking->notEmpty()) {
			Subscription::fail('product.sales', ['cSale' => $cSaleBlocking]);
		}

		// Les lignes refaites prennent le taux du produit, et ce produit n'en a plus
		if($eProduct->acceptVatRate() === FALSE) {
			Subscription::fail('product.vat');
		}

		$fw->validate(onKo: fn(\FailWatch $fw) => Subscription::model()->commit());

		$baskets = [];

		foreach(SubscriptionDistributionLib::getBySubscription($e) as $eSubscriptionDistribution) {

			$eDistributionServed = $eSubscriptionDistribution->getDistributionServed();

			if($eDistributionServed->empty() or $eSubscriptionDistribution['number'] !== NULL) {
				continue;
			}

			$shopDateId = $eDistributionServed['shopDate']['id'];

			if(array_key_exists($shopDateId, $baskets) === FALSE) {
				$baskets[$shopDateId] = 0;
			}

			$baskets[$shopDateId]++;

		}

		$eStructure = $e['contract']['producer']['producer'];
		$unitPrice = SubscriptionPaymentLib::getUnitPricePaid(SubscriptionLib::getPaymentMode($e)[0], $e['unitPrice'], $e['number']);

		foreach($cSale as $eSale) {

			$shopDateId = $eSale['shopDate']['id'];
			$basketsSale = array_key_exists($shopDateId, $baskets) ? $baskets[$shopDateId] : 0;

			$number = round($eSale['cItemSubscription']->sum('number') + $basketsSale * ($e['number'] - $eSubscriptionBefore['number']), 2);

			$eSale['cItemCreate'] = new \Collection();

			if($number > 0.0) {
				$eSale['cItemCreate'][] = self::buildItem($eStructure, $eSale, $eSale['customer'], $e, $eProduct, $unitPrice, $number);
			}

		}

		return $cSale;

	}

	/**
	 * L'écriture de `prepareSubscriptionFormula()`, dans la même transaction. Une ligne
	 * tombée à zéro n'est pas refaite, et sa vente restée sans ligne s'annule comme à la résiliation
	 * (`deleteSubscriptionItems()`).
	 */
	public static function updateSubscriptionFormula(\Collection $cSale): void {

		$cSaleEmptied = new \Collection();

		foreach($cSale as $saleId => $eSale) {

			if($eSale['cItemCreate']->empty()) {
				$cSaleEmptied[$saleId] = $eSale;
				continue;
			}

			\selling\ItemLib::deleteCollection($eSale, $eSale['cItemSubscription']);
			\selling\ItemLib::createCollection($eSale, $eSale['cItemCreate']);

		}

		self::deleteSubscriptionItems($cSaleEmptied);

	}

	/**
	 * La vente neuve d'un adhérent sur cette date.
	 *
	 * ⚠️ `new \PropertyList('create')` en troisième argument : l'étape `customer` ne pose `type`,
	 * `taxes` et `discountPercent` que sous `if($l->for === 'create')`, et `\selling\SaleLib::create()`
	 * attend `type` et `taxes` dès son `expects()`. Sans cet argument le geste lève avant d'écrire.
	 *
	 * Le constructeur ne porte que ce qu'aucun champ posté ne fournit. Le reste est du ressort du
	 * `build()`, qui recharge l'adhérent, pose `type`, `taxes`, `discountPercent` et la TVA, puis
	 * `shop` et `shopShared` depuis la date de boutique.
	 *
	 * ⚠️ `sharedCustomer` se repose après le `build()` : l'étape `shopDate` ne connaît l'adhérent chez
	 * l'AMAP que par son compte (`selling/module/Sale.e.php`), et n'en pose aucun quand il n'en a pas.
	 * La souscription, elle, porte sa fiche chez l'AMAP, compte ou non.
	 *
	 * Le point est celui où l'adhérent se retire ce jour-là, le lieu de la date l'emportant sur celui
	 * de sa souscription (`Subscription::getPointAmong()`). Une vente née avant que le bureau change le
	 * lieu de la date le suit (`updateShopPointByDistribution()`).
	 */
	protected static function buildSale(Producer $eProducer, Distribution $eDistribution, \selling\Customer $eCustomer): \selling\Sale {

		$eSale = new \selling\Sale([
			'structure' => $eProducer['producer'],
			'profile' => \selling\Sale::SALE,
			'shopPoint' => $eCustomer['cSubscription']->first()->getPointAmong($eDistribution['cPoint'])
		]);

		$fw = new \FailWatch();

		$eSale->build(\selling\SaleLib::getPropertiesCreate()($eSale), [
			'customer' => $eCustomer['id'],
			'shopDate' => $eDistribution['shopDate']['id'],
			'deliveredAt' => $eDistribution['shopDate']['deliveryDate'],
			'preparationStatus' => \selling\Sale::CONFIRMED
		], new \PropertyList('create'));

		$fw->validate();

		$eSale['sharedCustomer'] = $eCustomer['cSubscription']->first()['customer'];

		return $eSale;

	}

	/**
	 * Les lignes de vente d'un adhérent, une par souscription, et pour une commande par date une par
	 * produit commandé sur la date, au prix figé de sa case, ou une par case sous l'échéancier
	 * (`aggregateCustomers()`).
	 *
	 * La ligne ne porte que ce qu'elle seule sait : `ItemLib::prepareCreate()` pose le profil, la
	 * livraison, la boutique, la date et le statut depuis la vente, et `fillFromProduct()` pose le
	 * nom, la nature, la référence, l'origine, la mention complémentaire, le bio, les qualités,
	 * l'escomptabilité et l'unité depuis le produit.
	 *
	 * ⚠️ `subscription` n'est pas décoratif : c'est la colonne que l'anti-join de
	 * `SubscriptionDistributionLib::selectMissing()` lit pour ne pas servir deux fois la même
	 * souscription sur la même date.
	 *
	 * ⚠️ `customerControl` est toujours `LOCKED`, quel que soit le réglage resté sur la ligne de
	 * contrat : une part due ne se retire ni ne se modifie par la boutique, qui la tient hors du
	 * panier (`shop\SaleLib::updateForShop()`). Le retrait d'une date est l'absence, que le contrat
	 * règle. Laissée au défaut `FREE` de `selling\Item`, la ligne sortirait de
	 * `ItemLib::getControlledBySales()`, qui filtre `customerControl != FREE`.
	 */
	protected static function prepareItems(\structure\Structure $eStructure, \selling\Sale $eSale, \selling\Customer $eCustomer): \Collection {

		$cItem = new \Collection();

		foreach($eCustomer['cSubscription'] as $eSubscription) {
			$cItem[] = self::buildItem($eStructure, $eSale, $eCustomer, $eSubscription, $eSubscription['eProduct'], $eSubscription['unitPrice'], $eSubscription['numberDistribution']);
		}

		return $cItem;

	}

	/** Une ligne de vente de cette souscription, sous la forme que `prepareItems()` décrit. */
	protected static function buildItem(\structure\Structure $eStructure, \selling\Sale $eSale, \selling\Customer $eCustomer, Subscription $eSubscription, \product\Product $eProduct, ?float $unitPrice, float $number): \selling\Item {

		return new \selling\Item([
			'sale' => $eSale,
			'structure' => $eStructure,
			'customer' => $eCustomer,
			'product' => $eProduct,
			'subscription' => $eSubscription,
			'unitPrice' => $unitPrice,
			'unitPriceInitial' => NULL,
			'number' => $number,
			'vatRate' => \product\ProductSetting::getVatRate($eStructure, $eProduct['vat']),
			'customerControl' => \selling\Item::LOCKED,
			'locked' => \selling\Item::PRICE,
			'packaging' => NULL
		]);

	}

}
?>
