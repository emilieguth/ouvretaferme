<?php
namespace shop;

/**
 * Ce que la vente en ligne apporte à l'accueil d'une structure : le bloc des prochaines livraisons, et
 * rien au poste du haut.
 *
 * La ligne de file de la fermeture qui vient a été retirée le 2026-09-29 : la file s'appelle
 * « À traiter », et recevoir des commandes n'est rien à traiter, c'est une échéance. Elle redisait
 * d'ailleurs mot pour mot ce que le bloc porte déjà sur sa première ligne.
 */
class DashboardLib {

	/**
	 * Les boutiques montrées, une par rang, les plus proches de leur livraison d'abord.
	 *
	 * Quatre et non six comme le planning : une structure du parc en tient 33 avec une livraison à venir
	 * (mesuré le 2026-10-19 en dev), et les suivantes se lisent sur l'écran des boutiques, où le
	 * bloc mène.
	 */
	const int MAX = 4;

	/**
	 * Où en est la prise de commandes d'une livraison, à l'instant où l'accueil se rend.
	 *
	 * Ces trois-là ne sont pas le `status` de la livraison, qui dit si elle est en ligne : une
	 * livraison `Date::ACTIVE` peut n'avoir pas encore ouvert ses commandes, les avoir ouvertes, ou les
	 * avoir déjà closes en attendant le jour dit. Mesuré le 2026-09-29 sur les 878 livraisons actives à
	 * venir du parc : 542 n'ont pas encore ouvert leurs commandes et 50 les ont déjà closes.
	 */
	const string ORDERS_SOON = 'soon';
	const string ORDERS_OPEN = 'open';
	const string ORDERS_ENDED = 'ended';

	public static function getBlocks(): array {

		return [
			'shop-dates' => [
				'section' => 'commercialisation',
				'feature' => 'hasShops',
				// Le droit de l'écran où le geste de pied mène (`shop/page/index.p.php:412`), et non
				// `canSelling()`, qui ouvre aussi aux fermes écoles : le bloc proposerait alors un
				// lien que la route refuse.
				'right' => 'canWriteSelling',
				// Éteint sur une AMAP, qui reste libre de l'allumer : ses livraisons sont ses distributions,
				// que le bloc `amap-distributions` nomme déjà, et la même date se lisait trois fois sur son
				// accueil (contre-recette L5 du 2026-10-05).
				'default' => fn(\structure\Structure $eStructure): bool => ($eStructure->isAmap() === FALSE),
				'max' => self::MAX
			]
		];

	}

	/**
	 * Un raccourci par boutique (L113), celles de l'écran des boutiques. Il suit `canSelling`, le droit de
	 * la page d'une boutique (`shop/page/index.p.php`). Aucun n'est dans la rangée tant que le membre ne
	 * l'a pas choisi (décidé le 2026-10-30) : le réglage les offre tous, éteints.
	 *
	 * Rien d'autre au poste du haut. Ce qu'il y aura à préparer une fois les commandes closes est déjà
	 * dans la file, sous la ligne de `selling-preparing`, qui compte les mêmes commandes sous leur jour
	 * de livraison.
	 */
	public static function getContributions(): array {

		return [
			'shop-shortcut' => [
				'slot' => 'shortcut',
				'icon' => 'shop',
				'section' => 'commercialisation',
				'feature' => 'hasShops',
				'right' => 'canSelling',
				'default' => FALSE,
				'position' => 60,
				'each' => fn(\structure\Structure $eStructure): array => self::getShortcuts($eStructure)
			]
		];

	}

	/**
	 * La boutique de chaque raccourci, par son identifiant, qui nomme aussi sa ligne de préférence, dans
	 * l'ordre de la liste des boutiques : celles où la structure vend, puis celles qu'elle administre.
	 * Une boutique des deux listes ne prend que sa première place.
	 */
	private static function getShortcuts(\structure\Structure $eStructure): array {

		$ccShop = ShopLib::getList($eStructure);
		$shortcuts = [];

		foreach(['selling', 'admin'] as $list) {

			$shortcuts += $ccShop[$list]->makeArray(fn(Shop $eShop) => [
				'id' => $eShop['id'],
				'name' => $eShop['name']
			], preserveKeys: TRUE);

		}

		return $shortcuts;

	}

	/** Aucun bloc de la vente en ligne ne se centre sur quoi que ce soit : `$focus` reste sans lecteur ici. */
	public static function load(string $name, \structure\Structure $eStructure, ?string $focus = NULL): ?array {

		return match($name) {
			'shop-dates' => self::getDates($eStructure)
		};

	}

	public static function getUrl(string $name, \structure\Structure $eStructure, ?array $data): string {

		return match($name) {
			'shop-dates' => \structure\StructureUi::urlSellingShop($eStructure),
			'shop-shortcut' => ShopUi::adminUrl($eStructure, new Shop(['id' => $data['id']]))
		};

	}

	/**
	 * Une ligne par boutique, avec la livraison qu'on suit et ce qu'elle a déjà pris de commandes (L70,
	 * piste B arbitrée le 2026-10-19). Ranger par date mêlait les boutiques et répétait
	 * leur nom, et le chiffre en grand ne comptait que le premier jour : chaque rang dit maintenant le
	 * sien, avec le montant de ces commandes (L74, demandé le 2026-10-20), livraison du
	 * jour comprise.
	 *
	 * Les lignes se rangent sous l'état de leurs commandes, ouvertes, puis bientôt ouvertes, puis
	 * fermées (L71, piste B arbitrée le 2026-10-19) : on vient chercher si l'on peut encore
	 * prendre des commandes, et l'état ne se lisait qu'au bout d'une phrase. Un état sans boutique
	 * n'a pas de groupe.
	 *
	 * Rien à venir rend `NULL`, et le bloc disparaît : « jamais de tuile à zéro » est une règle de
	 * l'écran.
	 */
	private static function getDates(\structure\Structure $eStructure): ?array {

		$followed = self::getFollowed($eStructure);

		if($followed === []) {
			return NULL;
		}

		$sales = self::getSales($eStructure, array_map(fn(Date $eDate) => $eDate['id'], $followed));

		$now = \Clock::datetime();

		$groups = array_fill_keys([self::ORDERS_OPEN, self::ORDERS_SOON, self::ORDERS_ENDED], []);

		foreach($followed as $eDate) {

			$state = self::getState($eDate, $now);

			$groups[$state][] = [
				'id' => $eDate['id'],
				'shop' => $eDate['shop']['id'],
				'shopName' => $eDate['shop']['name'],
				'deliveryDate' => $eDate['deliveryDate'],
				'orderEndAt' => $eDate['orderEndAt'],
				'closing' => self::getClosing($eDate['orderEndAt']),
				'state' => $state,
				'sales' => $sales[$eDate['id']]['countValid'],
				// Hors taxes, comme tout montant de l'accueil (L74, tranché le 2026-10-20),
				// quand l'écran de la livraison écrit le toutes taxes d'une boutique aux particuliers.
				'amount' => $sales[$eDate['id']]['amountValidExcludingVat']
			];

		}

		return [
			'groups' => array_filter($groups)
		];

	}

	/**
	 * Ce que la colonne de fermeture écrit : le jour de la semaine, et le numéro du jour quand la
	 * fermeture tombe à une semaine ou plus, où le seul nom du jour désignerait celui de la semaine qui
	 * vient (décidé le 2026-10-31). `NULL` pour une boutique qui ne ferme pas ses commandes avant la
	 * livraison.
	 *
	 * @return array{weekday: int, day: ?int, time: string}|null
	 */
	private static function getClosing(?string $orderEndAt): ?array {

		if($orderEndAt === NULL) {
			return NULL;
		}

		$timestamp = strtotime($orderEndAt);
		$distant = (date('Y-m-d', $timestamp) >= date('Y-m-d', \Clock::shift('+7 days')));

		return [
			'weekday' => (int)date('N', $timestamp),
			'day' => $distant ? (int)date('j', $timestamp) : NULL,
			'time' => $orderEndAt
		];

	}

	/**
	 * La livraison que l'accueil suit pour chaque boutique de la structure, au plus `MAX`, les plus
	 * proches d'abord : la première à venir, celle d'aujourd'hui comprise. Les commandes livrées dans la
	 * journée gardent le rang jusqu'au soir, la suivante le prend le lendemain (L74, tranché
	 * le 2026-10-20).
	 *
	 * Une seule lecture en range des livraisons actives à venir, sur l'index `(structure, deliveryDate)`,
	 * et le choix par boutique en PHP. La même règle écrite en SQL, un tuple `(shop, deliveryDate)`
	 * cité contre une sous-requête groupée par boutique, faisait rejouer la sous-requête à MySQL pour
	 * chaque livraison (`DEPENDENT SUBQUERY`) : 78,5 ms sur les 200 livraisons à venir d'une structure,
	 * contre une lecture qui ne rend jamais plus de lignes que celles-là.
	 *
	 * Deux livraisons d'une boutique le même jour : la première par le tri, d'identifiant le plus petit,
	 * tient le rang, `shopDate` ne l'interdisant pas.
	 *
	 * Le nom ne se lit que pour les boutiques gardées : une délégation dans la lecture les chargerait
	 * toutes, 33 sur une structure pour 4 rangs montrés.
	 *
	 * ⚠️ `deliveryDate` est nullable, et une livraison sans date est écartée par la comparaison
	 * elle-même : MySQL rend `NULL` pour `NULL >= '…'`, jamais vrai.
	 *
	 * @return Date[]
	 */
	private static function getFollowed(\structure\Structure $eStructure): array {

		$today = \Clock::date();

		$cDate = Date::model()
			->select([
				'id',
				'shop',
				'deliveryDate',
				'orderStartAt',
				'orderEndAt'
			])
			->whereStructure($eStructure)
			->whereStatus(Date::ACTIVE)
			->whereDeliveryDate('>=', $today)
			->sort(['deliveryDate' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$followed = [];

		foreach($cDate as $eDate) {

			$shopId = $eDate['shop']['id'];

			if(array_key_exists($shopId, $followed) === FALSE) {
				$followed[$shopId] = $eDate;
			}

		}

		// Chaque boutique garde sa première livraison dans l'ordre de la lecture : le tableau est déjà
		// rangé par date.
		$followed = array_slice(array_values($followed), 0, self::MAX);

		if($followed === []) {
			return [];
		}

		$cShop = Shop::model()
			->select(['id', 'name'])
			->whereId('IN', array_map(fn(Date $eDate) => $eDate['shop']['id'], $followed))
			->getCollection(index: 'id');

		foreach($followed as $eDate) {
			$eDate['shop'] = $cShop[$eDate['shop']['id']];
		}

		return $followed;

	}

	/**
	 * Les commandes déjà passées sur ces livraisons, et leur montant, par livraison.
	 *
	 * Les identifiants sont passés en clair et non en sous-requête : le plafond et le choix d'une
	 * livraison par boutique se font en PHP, dans `getFollowed()`, qu'aucune requête ne peut citer.
	 *
	 * `whereStructure()` double le filtre sur les identifiants, qui sortent pourtant déjà d'une lecture
	 * bornée à la structure : un identifiant lu dans un tour et employé dans un autre est exactement la
	 * façon dont une fuite entre structures s'écrit. Il borne aussi une boutique collective à la part de
	 * la structure connectée, quand l'écran de la livraison montre à son animateur les commandes de tous
	 * les producteurs (`Shop::getStructureBound()`) : là, les deux chiffres diffèrent.
	 *
	 * Les comptes sont ceux de l'écran de la livraison, `DateLib::countSales()` : son `countValid` ne
	 * retient que les commandes réelles, `CONFIRMED`, `PREPARED` ou `DELIVERED`, et laisse dehors un
	 * panier en cours comme une commande annulée.
	 */
	private static function getSales(\structure\Structure $eStructure, array $ids): array {

		$sales = array_fill_keys($ids, [
			'countValid' => 0,
			'amountValidExcludingVat' => 0.0
		]);

		$cSale = DateLib::countSales()
			->select(['shopDate'])
			->whereStructure($eStructure)
			->whereShopDate('IN', $ids)
			->whereProfile(\selling\Sale::SALE)
			->group('shopDate')
			->getCollection();

		foreach($cSale as $eSale) {
			$sales[$eSale['shopDate']['id']] = $eSale->extracts(['countValid', 'amountValidExcludingVat']);
		}

		return $sales;

	}

	private static function getState(Date $eDate, string $now): string {

		if($eDate['orderStartAt'] !== NULL and $eDate['orderStartAt'] > $now) {
			return self::ORDERS_SOON;
		}

		if($eDate['orderEndAt'] !== NULL and $eDate['orderEndAt'] < $now) {
			return self::ORDERS_ENDED;
		}

		return self::ORDERS_OPEN;

	}

}
?>
