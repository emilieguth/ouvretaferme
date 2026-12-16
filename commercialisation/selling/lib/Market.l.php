<?php
namespace selling;

class MarketLib {

	// Codes MySQL d'une attente de verrou dépassée et d'un interblocage. Une écriture les reçoit traduits par
	// `Database::handleFailure()`, en QueryDatabaseException et DeadLockException ; une lecture verrouillante, qui
	// passe par `query()`, les reçoit en PDOException brute.
	const LOCK_WAIT_TIMEOUT = 1205;
	const DEADLOCK = 1213;

	// Les deux chemins d'une demande de ticket par e-mail rejouable : doTicketEmail d'un poste de caisse, et la route
	// marketSale/{id}/ticket de l'API
	const TICKET_DEVICE = 'device';
	const TICKET_API = 'api';

	public static function load(Sale $eSale): void {

		$eStructure = $eSale['structure'];

		switch($eStructure->conf(Configuration::class)['marketSaleGroup']) {

			case Configuration::CATEGORY :
				$eSale['cCategory'] = \product\CategoryLib::getByStructure($eStructure, index: 'id');
				break;

		}

	}

	/**
	 * La caisse de l'appareil engagée sur un marché dont l'appelant tient le verrou, dans sa transaction. Le poste en
	 * service se lit en lecture verrouillante, qui rend la dernière version validée : une lecture simple rendrait
	 * l'instantané d'avant l'attente du verrou, donc sans le poste pris pendant cette attente. Les ventes d'appareil
	 * se lisent sans verrou : `close()` verrouille les ventes avant le marché, et les verrouiller ici croiserait
	 * les siens ; une vente d'appareil née pendant l'attente vient d'un poste, que la première lecture voit. Un envoi
	 * d'appareil verrouille son poste avant le marché, à l'inverse d'ici : les deux ne se croisent que sur un marché à
	 * poste ouvert, où la vente en ligne est refusée dans les deux issues, par cette garde ou en victime de l'interblocage.
	 */
	private static function isDeviceEngagedLocked(Sale $eSaleMarket): bool {

		return (
			MarketDevice::model()
				->whereMarket($eSaleMarket)
				->whereStatus(MarketDevice::OPEN)
				->option('for-update')
				->exists() or
			new SaleModel()
				->whereMarketParent($eSaleMarket)
				->whereMarketDevice('!=', NULL)
				->exists()
		);

	}

	/** Un marché clôturé dans la structure, à partir duquel la liste des caisses présente la caisse sans réseau. */
	public static function existsClosedByStructure(\structure\Structure $eStructure): bool {

		return Sale::model()
			->whereStructure($eStructure)
			->whereProfile(Sale::MARKET)
			->wherePreparationStatus(Sale::DELIVERED)
			->exists();

	}

	/**
	 * Les marchés ouverts à la vente de ces structures, rangés par structure : ceux où la caisse mobile encaisse,
	 * ceux que la page de la caisse (`/ferme/{id}/caisse`) montre en vente, le plus ancien en tête.
	 */
	public static function getSellingByStructures(\Collection $cStructure): \Collection {

		if($cStructure->empty()) {
			return new \Collection();
		}

		return Sale::model()
			->select(Sale::getSelection())
			->whereStructure('IN', $cStructure)
			->whereProfile(Sale::MARKET)
			->wherePreparationStatus(Sale::SELLING)
			->sort(['deliveredAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: ['structure', 'id']);

	}

	/**
	 * Les gestes de la caisse ouverts à cette personne dans la structure, chacun lu par la méthode que la page du web
	 * appelle pour lui : la caisse mobile ne propose que ce que le serveur acceptera. Un geste dont le web juge
	 * l'élément se juge ici sur un élément de la structure, qui n'a de la règle que le droit.
	 */
	public static function getRightsBy(\structure\Structure $eStructure, \user\User $eUser): array {

		$eSale = new Sale(['structure' => $eStructure]);

		// Le service d'un autre : un poste sans preneur n'est celui de personne
		$eMarketDevice = new MarketDevice(['structure' => $eStructure, 'user' => new \user\User()]);

		return [
			'settings' => new Configuration(['structure' => $eStructure])->canReadBy($eUser),
			'close' => $eSale->canWriteBy($eUser),
			'draftRecord' => $eSale->canManageBy($eUser),
			'deviceReturnOthers' => $eMarketDevice->canReturnBy($eUser),
			'deviceDeclareLost' => $eMarketDevice->canDeclareLostBy($eUser),
			'setAside' => new MarketDeviceSetAside(['structure' => $eStructure])->canReadBy($eUser),
			// Le terminal de paiement n'a pas de méthode à lui : la page lit ces deux-là (`market.p.php`, `canConnect`)
			'paymentTerminal' => ($eStructure->canManageBy($eUser) and $eStructure->acceptPaymentSettings()),
		];

	}

	/**
	 * La caisse d'un marché se choisit par le premier geste, sans réglage : un poste de caisse en service ou une vente
	 * d'appareil l'engagent sur la caisse de l'appareil, une vente créée en ligne sans cela le garde sur la caisse en
	 * ligne, et un poste pris puis rendu sans vente rend le choix (décidé le 2026-11-16). Les faits se posent ici pour
	 * `Sale::acceptMarketDeviceSession()` et `Sale::acceptCreateMarketSaleOnline()`, qui refusent de répondre sans eux ;
	 * `marketDeviceSold` dit à l'écran si rendre le poste suffit à rendre le choix, et `marketOnlineOpened` nait faux :
	 * seule une requête venue de l'adresse de la caisse en ligne le lève (`applyOnlineOpened()`).
	 */
	public static function applyDeviceChoice(\Collection $cSale): void {

		// Toute vente reçoit les faits, sans lire son profil, que tous les appelants ne chargent pas : une vente qui
		// n'est pas un marché n'a ni vente fille ni poste
		$cSaleMarket = $cSale->find(fn(Sale $eSale) => $eSale->notEmpty(), clone: FALSE);

		$salesOnline = [];
		$salesDeviceOpen = [];
		$salesDeviceSold = [];

		if($cSaleMarket->notEmpty()) {

			// Une lecture des ventes filles dit les deux faits : vendue en ligne, vendue par un appareil
			$cSaleChild = Sale::model()
				->select([
					'marketParent',
					'soldOnline' => new \Sql('SUM(marketDevice IS NULL) > 0', 'bool'),
					'soldDevice' => new \Sql('SUM(marketDevice IS NOT NULL) > 0', 'bool')
				])
				->whereMarketParent('IN', $cSaleMarket)
				->group('marketParent')
				->getCollection();

			foreach($cSaleChild as $eSaleChild) {

				if($eSaleChild['soldOnline']) {
					$salesOnline[] = $eSaleChild['marketParent']['id'];
				}

				if($eSaleChild['soldDevice']) {
					$salesDeviceSold[] = $eSaleChild['marketParent']['id'];
				}

			}

			// La caisse de l'appareil est engagée par un poste en service ou par une vente d'appareil : un poste pris puis
			// rendu sans vente était un essai, qui rend le choix
			$salesDeviceOpen = MarketDevice::model()
				->select('market')
				->whereMarket('IN', $cSaleMarket)
				->whereStatus(MarketDevice::OPEN)
				->group('market')
				->getCollection()
				->getColumnCollection('market')
				->getIds();

		}

		foreach($cSale as $eSale) {

			if($eSale->empty()) {
				continue;
			}

			$eSale['marketSaleOnline'] = in_array($eSale['id'], $salesOnline, TRUE);
			$eSale['marketDeviceSold'] = in_array($eSale['id'], $salesDeviceSold, TRUE);
			$eSale['marketDeviceEngaged'] = ($eSale['marketDeviceSold'] or in_array($eSale['id'], $salesDeviceOpen, TRUE));
			$eSale['marketOnlineOpened'] = FALSE;

		}

	}

	/**
	 * Un marché que rien n'a encore fixé s'ouvre aux deux adresses, et la requête venue de l'adresse de la caisse en
	 * ligne rend cette caisse et y ramène : `Sale::acceptMarketDeviceSession()` y répond non le temps de la requête, sans qu'aucune
	 * vente en ligne ne soit prétendue. Rien ne s'écrit, le choix reste à la première vente ou au premier poste.
	 */
	public static function applyOnlineOpened(Sale $eSale): void {

		$eSale['marketOnlineOpened'] = TRUE;

	}

	/**
	 * Les ventes en cours et payées d'un marché, rangées par `SaleLib::getByParent()`, qui rend une collection vide
	 * quand le marché n'a aucune vente.
	 */
	public static function countListed(\Collection $ccSale): int {

		if($ccSale->empty()) {
			return 0;
		}

		return $ccSale[Sale::DRAFT]->count() + $ccSale[Sale::DELIVERED]->count();

	}

	/**
	 * Ce qui change quand une vente du marché arrive, disparait ou change de statut, de quelque poste ou écran que ce
	 * soit : la caisse le compare à celui de sa liste (`data-market-device-sales`) à chaque partage, et se relit quand il
	 * diffère. Un avoir d'un autre poste ou une vente qu'il vient d'envoyer ne touche pas les ventes en cours partagées.
	 */
	public static function getSalesSignature(Sale $eSaleMarket): string {

		$eSaleMarket->expects(['structure']);

		$eSale = Sale::model()
			->select([
				'number' => new \Sql('COUNT(*)', 'int'),
				'last' => new \Sql('MAX(id)', 'int'),
				'changed' => new \Sql('MAX(statusAt)')
			])
			->whereStructure($eSaleMarket['structure'])
			->whereMarketParent($eSaleMarket)
			->get();

		return $eSale['number'].'-'.($eSale['last'] ?? 0).'-'.($eSale['changed'] ?? '');

	}

	/**
	 * Les marchés du même client qui encadrent `$eSale`, deux après et quatre en tout, avec le choix de leur caisse :
	 * chacun mène à la sienne (`SaleUi::urlMarketPage()`).
	 */
	public static function getLast(Sale $eSale): array {

		$eSale->expects(['structure', 'customer']);

		$query = fn($comparator, $sort, $number): \Collection => Sale::model()
			->select([
				'id', 'profile',
				'priceIncludingVat',
				'marketSales',
				'hasVat', 'taxes',
				'deliveredAt'
			])
			->whereProfile(Sale::MARKET)
			->wherePriceIncludingVat('!=', NULL)
			->wherePreparationStatus('IN', [Sale::DELIVERED, Sale::SELLING])
			->whereDeliveredAt($comparator, $eSale['deliveredAt'])
			->whereStructure($eSale['structure'])
			->whereCustomer($eSale['customer'])
			->sort(['deliveredAt' => $sort])
			->getCollection(0, $number);

		$cSaleAfter = $query('>', SORT_ASC, 2);
		$cSaleBefore = $query('<', SORT_DESC, 4 - $cSaleAfter->count());

		self::applyDeviceChoice(new \Collection()->mergeCollection($cSaleAfter)->mergeCollection($cSaleBefore));

		return [
			$cSaleAfter->reverse(),
			$cSaleBefore,
		];

	}

	/**
	 * Ce que rapporte en moyenne une vente payée du marché. Un avoir rend une vente, il n'en est pas une : il ne compte ni
	 * dans le montant ni dans le nombre, comme pour une boutique, dont les avoirs perdent la date (SaleLib::getClone()).
	 * NULL sous deux ventes, où la moyenne ne dirait rien de plus que la vente.
	 */
	public static function getAverageBasket(\Collection $cSaleDelivered): ?float {

		$cSale = $cSaleDelivered->find(fn(Sale $eSale) => $eSale->isCreditNote() === FALSE);

		if($cSale->count() < 2) {
			return NULL;
		}

		return round($cSale->sum(fn(Sale $eSale) => $eSale['priceIncludingVat']) / $cSale->count(), 2);

	}

	/**
	 * « Nouvelle vente » sur la caisse en ligne. La vente vide, sans article ni client, que ce navigateur vient d'ouvrir
	 * sur ce marché se retrouve au lieu d'en ouvrir une autre : un appui rejoué après une réponse perdue laissait sinon
	 * une vente vide de plus, que l'écran ne montrait qu'au rechargement. La reprise suit la session et non le compte :
	 * deux téléphones tenus sous le même compte tombaient sur la même vente, et le second se voyait refuser les
	 * articles du premier. Les refus sont ceux de createFromMarket().
	 */
	public static function createOnline(Sale $eSaleMarket, array $input, \user\User $eUser): Sale {

		$sessionKey = 'sellingMarketSaleCreated';
		$saleCreated = \session\SessionLib::exists($sessionKey) ? (int)\session\SessionLib::get($sessionKey) : 0;

		if(
			$saleCreated > 0 and
			$eSaleMarket->isMarketSelling()
		) {

			$eSaleEmpty = Sale::model()
				->select(Sale::getSelection())
				->whereId($saleCreated)
				->whereMarketParent($eSaleMarket)
				->wherePreparationStatus(Sale::DRAFT)
				->whereCreatedBy($eUser)
				->whereCustomer(NULL)
				->whereItems(0)
				->get();

			if($eSaleEmpty->notEmpty()) {
				return $eSaleEmpty;
			}

		}

		$eSale = self::createFromMarket($eSaleMarket, $input);

		if($eSale->notEmpty()) {
			\session\SessionLib::set($sessionKey, $eSale['id']);
		}

		return $eSale;

	}

	public static function getItemStats(\Collection $cSale): \Collection {

		return Item::model()
			->select([
				'product',
				'sales' => new \Sql('COUNT(DISTINCT sale)', 'int'),
				'last' => new \Sql('MAX(createdAt)')
			])
			->whereSale('IN', $cSale)
			->whereIngredientOf(NULL)
			->group('product')
			->getCollection(index: 'product');

	}

	public static function getByHour(Sale $eSale): array {

		$eSale->expects(['structure', 'customer']);

		$cSale = Sale::model()
			->select([
				'hour' => new \Sql('SUBSTRING(createdAt, 1, 13)'),
				'sales' => new \Sql('COUNT(*)', 'int'),
				'turnover' => new \Sql('SUM(priceIncludingVat)', 'float')
			])
			->whereMarketParent($eSale)
			->wherePreparationStatus(Sale::DELIVERED)
			->group('hour')
			->sort(['hour' => SORT_ASC])
			->getCollection(index: 'hour');

		if($cSale->empty()) {
			return [];
		}

		$firstHour = $cSale->first()['hour'];
		$lastHour = $cSale->last()['hour'];

		$values = [];

		for($hour = $firstHour; $hour <= $lastHour; $hour = date('Y-m-d H', strtotime($hour.':00:00 + 1 HOUR'))) {

			$hourDigit = substr($hour, 11, 2);

			$values[$hour] = $cSale->offsetExists($hour) ? [
				'hour' => $hourDigit,
				'sales' => $cSale[$hour]['sales'],
				'turnover' => $cSale[$hour]['turnover']
			] : [
				'hour' => $hourDigit,
				'sales' => 0,
				'turnover' => 0
			];

		}

		return $values;

	}

	public static function checkNewPrices(Sale $eSale, array $post): \Collection {

		if($eSale->isMarket() === FALSE) {
			throw new \NotExpectedAction('Not a market');
		}

		$cItemMarket = ItemLib::getBySale($eSale, index: 'id');
		$cItem = new \Collection();

		foreach($post as $id => $newPrice) {

			if($newPrice === '') {
				continue;
			}

			if($cItemMarket->offsetExists($id) === FALSE) {
				throw new \NotExpectedAction('Unknown item');
			}

			$eItem = $cItemMarket[$id];

			$eItem->buildIndex(
				['locked', 'unitPrice'],
				[
					'locked' => [$id => $eItem['locked']],
					'unitPrice' => $post
				],
				$id
			);

			$cItem[] = $eItem;

		}

		return $cItem;

	}

	public static function updateMarketPrices(Sale $eSale, \Collection $cItem): void {

		Item::model()->beginTransaction();

		foreach($cItem as $eItem) {

			// On modifie le prix unitaire sans se soucier de la consistance avec les quantités et le montant total
			// En effet les prix de vente peuvent ne pas être homogènes entre les clients
			Item::model()
				->select('unitPrice')
				->whereSale($eSale)
				->update($eItem);

		}


		Item::model()->commit();

	}

	/**
	 * Recalcule le total, le nombre de ventes et les articles d'un marché sur ses ventes livrées.
	 *
	 * ⚠️ Les sommes se lisent par des lectures simples, que sert l'instantané de la transaction, figé à sa première
	 * lecture simple. Elles ne voient toutes les ventes validées que si le verrou du marché précède toute lecture
	 * simple de la transaction, celle d'un appelant comprise : appelé dans la transaction d'un encaissement ou d'un
	 * envoi, le calcul peut manquer la vente qu'un autre a validée pendant l'attente du verrou, et c'est le dernier
	 * calcul qui reste en base. Après une écriture, c'est donc synchronizeSaleMarket() qui remet le marché juste, une
	 * fois la transaction de l'écrivain validée.
	 *
	 * Un article inchangé garde ses ingrédients, sauf avec `$rebuildIngredients` : la composition d'un panier peut
	 * changer pendant le marché sans qu'aucun article ne change, et la clôture ne signe que des ingrédients refaits.
	 */
	public static function updateSaleMarket(Sale $eSaleMarket, bool $rebuildIngredients = FALSE): void {

		Item::model()->beginTransaction();

		// Le marché se verrouille avant ses articles, dans l'ordre que suit l'envoi d'un appareil
		// (createFromMarket()) : un encaissement qui prendrait les articles d'abord croiserait ses verrous
		$eSaleMarket->merge(Sale::model()
			->select(Sale::getSelection())
			->whereId($eSaleMarket['id'])
			->getForUpdate());

		// Un marché clos porte des totaux signés, et les articles d'un marché qui prépare portent les quantités
		// prévues, que les sommes des ventes remettraient à zéro. Un marché terminé sans être clos se recalcule
		// encore : sa clôture reste à venir, et elle signe ce que ce calcul rend
		if(
			$eSaleMarket['closed'] or
			$eSaleMarket->isMarketPreparing()
		) {
			Item::model()->commit();
			return;
		}

		$cItemMarket = ItemLib::getBySale($eSaleMarket);

		$cItemSold = Item::model()
			->select([
				'parent',
				'totalNumber' => new \Sql('SUM(number)', 'float'),
				'totalPrice' => new \Sql('SUM(price)', 'float'),
				'totalNetPriceIncludingVat' => new \Sql('SUM(netPriceIncludingVat)', 'float'),
				'totalNetPriceExcludingVat' => new \Sql('SUM(netPriceExcludingVat)', 'float'),
			])
			->whereParent('IN', $cItemMarket)
			->whereStatus(Sale::DELIVERED)
			->group('parent')
			->getCollection(NULL, NULL, 'parent');

		foreach($cItemMarket as $eItemMarket) {

			// Arrondies comme leurs colonnes, les valeurs se comparent à celles qu'on vient de lire : un encaissement ne
			// change en général qu'un à trois articles, et le marché se recalcule à chaque vente
			if($cItemSold->offsetExists($eItemMarket['id'])) {

				$eItemSold = $cItemSold[$eItemMarket['id']];

				$values = [
					'number' => round($eItemSold['totalNumber'], 4),
					'price' => round($eItemSold['totalPrice'], 2),
					'netPriceIncludingVat' => round($eItemSold['totalNetPriceIncludingVat'], 4),
					'netPriceExcludingVat' => round($eItemSold['totalNetPriceExcludingVat'], 4)
				];

			} else {
				$values = [
					'number' => 0.0,
					'price' => 0.0,
					'netPriceIncludingVat' => 0.0,
					'netPriceExcludingVat' => 0.0
				];
			}

			$changed = ($eItemMarket->extracts(array_keys($values)) !== $values);

			if($changed) {

				$eItemMarket->merge($values);

				Item::model()
					->select('number', 'price', 'netPriceIncludingVat', 'netPriceExcludingVat')
					->update($eItemMarket);

			}

			if(
				($changed or $rebuildIngredients) and
				$eItemMarket['composition']->notEmpty()
			) {
				ItemLib::updateIngredients($eItemMarket);
			}

		}

		$properties = Sale::model()
			->select([
				'priceIncludingVat' => new \Sql('SUM(priceIncludingVat)', 'float'),
				'priceExcludingVat' => new \Sql('SUM(priceExcludingVat)', 'float'),
				'vat' => new \Sql('SUM(vat)', 'float'),
				'marketSales' => new \Sql('COUNT(*)', 'int')
			])
			->whereMarketParent($eSaleMarket)
			->wherePreparationStatus(Sale::DELIVERED)
			->get()
			->getArrayCopy();

		// La TVA par taux se lit sur les articles du marché, que la boucle vient de mettre à la somme de leurs ventes :
		// c'est le calcul que la clôture refait sur les mêmes articles (SaleLib::recalculate()) avant de le signer
		$vatByRate = SaleLib::getVatByRate($cItemMarket, $eSaleMarket['taxes']);

		if($properties['marketSales'] > 0) {
			Sale::model()->update($eSaleMarket, $properties + [
				'vatByRate' => $vatByRate
			]);
		} else {
			Sale::model()->update($eSaleMarket, [
				'priceIncludingVat' => 0.0,
				'priceExcludingVat' => 0.0,
				'vat' => 0.0,
				'vatByRate' => $vatByRate,
				'marketSales' => 0
			]);
		}

		Item::model()->commit();

	}

	/**
	 * Remet juste le marché d'une vente qu'on vient d'encaisser, d'annuler ou de supprimer, dans une transaction à
	 * soi dont le verrou du marché est la première lecture (updateSaleMarket()). L'écrivain l'appelle après le
	 * `commit()` de la transaction la plus extérieure, et seulement s'il l'a ouverte : dans la transaction d'un
	 * autre, la vue serait celle de cet autre, d'où l'exception.
	 *
	 * Un marché qui n'est plus en vente n'est pas touché : sa clôture l'a recalculé juste avant de le signer, et un
	 * recalcul tardif ne réécrit jamais des valeurs signées.
	 *
	 * La vente est validée quand on arrive ici. Un interblocage ou un dépassement d'attente ne la fait donc pas
	 * passer pour refusée, ni sur l'écran, ni pour l'appareil, qui la renverrait : il se trace par
	 * `trigger_error()`, et le marché se remet au geste suivant ou à sa clôture.
	 */
	public static function synchronizeSaleMarket(Sale $eSaleMarket): void {

		if(Sale::model()->inTransaction()) {
			throw new \Exception('Market #'.$eSaleMarket['id'].' synchronized inside a transaction');
		}

		Sale::model()->beginTransaction();

		try {

			$eSaleMarketLocked = Sale::model()
				->select(['profile', 'preparationStatus'])
				->whereId($eSaleMarket['id'])
				->getForUpdate();

			if($eSaleMarketLocked->isMarketSelling()) {
				self::updateSaleMarket(new Sale(['id' => $eSaleMarket['id']]));
			}

			Sale::model()->commit();

		} catch(\DeadLockException | \QueryDatabaseException | \PDOException $exception) {

			// La transaction d'ici est la seule ouverte : rollBack() ne défait rien d'un appelant
			Sale::model()->rollBack();

			if(self::isLockFailure($exception) === FALSE) {
				throw $exception;
			}

			trigger_error('Marché #'.$eSaleMarket['id'].' non recalculé après une vente, sur une erreur '.get_class($exception).' : '.$exception->getMessage());

		}

	}

	private static function isLockFailure(\DeadLockException|\QueryDatabaseException|\PDOException $exception): bool {

		if($exception instanceof \DeadLockException) {
			return TRUE;
		}

		if($exception instanceof \QueryDatabaseException) {
			return ($exception->getCode() === self::LOCK_WAIT_TIMEOUT);
		}

		return (
			$exception->errorInfo !== NULL and
			in_array($exception->errorInfo[1], [self::LOCK_WAIT_TIMEOUT, self::DEADLOCK], TRUE)
		);

	}

	/**
	 * Reçoit la vente qu'un appareil envoie entière par la session (chantier caisse, lot L3c), décodée d'un champ json.
	 * Cette porte n'ouvre jamais de vente en ligne : sans clé, createFromMarket() prendrait la branche de
	 * l'encaissement en ligne, et un envoi illisible, que POST(…, 'json') rend en tableau vide, y créerait une vente
	 * vide. Un corps qui n'est pas un tableau ferait de plus tomber createFromMarket() sur son type.
	 *
	 * Le service de la clé, relu après l'envoi, se pose sur `$eMarketDevice` : l'appareil y lit la séquence que le
	 * serveur a reçue. `$returning` dit que l'appareil envoie sa file pour fermer le poste
	 * (`\payment\TerminalLib::settleCards()`).
	 */
	public static function sendFromMarketDevice(Sale $eSaleMarket, mixed $input, \user\User $eUser, MarketDevice $eMarketDevice, bool $returning = FALSE): Sale {

		if(self::acceptMarketDeviceInput($input) === FALSE) {
			return new Sale();
		}

		$eSale = self::createFromMarket($eSaleMarket, $input, $eUser, acceptCheckout: TRUE, acceptCanceled: TRUE, acceptCorrects: TRUE, acceptWallet: TRUE, returning: $returning);

		$eMarketDevice->merge(MarketDeviceLib::getByKey($eSaleMarket, $input['key'], $eUser));

		return $eSale;

	}

	/**
	 * Met de côté, à la demande de son vendeur, une vente que le serveur a refusée et que l'appareil garde (chantier caisse,
	 * lot L4) : le même corps que l'envoi refusé, sceau compris, est mis de côté sous REFUSED, et le gérant la reprend
	 * ou l'écarte comme les autres. Ce geste ne crée jamais de vente, même sur un marché qui vend de nouveau : il
	 * dit « mettre de côté », et la reprise du gérant rejoue tout ce que l'envoi aurait jugé (resumeFromMarket()).
	 *
	 * L'envoi passe d'abord ce que l'envoi d'une vente exige (checkFromMarketDevice()). Ce qui y est refusé reste
	 * sur l'appareil, sans service ni forme scellée à garder ; un sceau faux reste SEAL_INVALID, que rien ne reprend ;
	 * une vente déjà reçue sous ce numéro est rendue, que l'appareil marque reçue. La réponse porte les mêmes
	 * verdicts que l'envoi (MarketDeviceLib::getSendVerdict()), et le service de la clé, relu après coup, se pose sur
	 * `$eMarketDevice` comme pour l'envoi.
	 */
	public static function setAsideRefusedFromMarketDevice(Sale $eSaleMarket, mixed $input, \user\User $eUser, MarketDevice $eMarketDevice): Sale {

		if(self::acceptMarketDeviceInput($input) === FALSE) {
			return new Sale();
		}

		$e = self::prepareFromMarket($eSaleMarket);

		if($e->empty()) {
			$eSale = new Sale();
		} else {
			$eSale = self::checkFromMarketDevice($eSaleMarket, $e, $input, $eUser, TRUE, TRUE, TRUE, fn(MarketDevice $eMarketDeviceService, array $content) => self::setAsideRefusedFromMarket($eMarketDeviceService, $e, $content, $eUser));
		}

		$eMarketDevice->merge(MarketDeviceLib::getByKey($eSaleMarket, $input['key'], $eUser));

		return $eSale;

	}

	/**
	 * Le ticket qu'un appareil a imprimé pour la vente qu'il vient d'envoyer, joint au corps de l'envoi sous
	 * `ticketSeal`, hors de la forme scellée (chantier caisse, lot L5a). L'acte s'applique à ce que l'envoi vient de
	 * produire, d'après son verdict (MarketDeviceLib::getSendVerdict()) : la vente reçue ou rejouée, ou la mise de
	 * côté créée ou rendue. Il ne cherche rien par numéro, donc sous SEQUENCE_REUSED il va à la seconde vente mise de
	 * côté, celle de cet envoi.
	 *
	 * Le sceau se vérifie sur le numéro de ce qui a été produit, celui du corps dont le sceau de vente vient d'être
	 * vérifié, et sous la clé du service authentifié (`$eMarketDevice`, relu pour son preneur), jamais sur une valeur
	 * postée à côté. Rien n'est posé en fail : le verdict de la vente est déjà rendu et l'acte ne doit pas le changer.
	 * Un acte absent ou faux rend FALSE, et l'appareil le renverra par doTicket. Sur une vente que son avoir annule, il
	 * rend FALSE aussi, `received` reste, et c'est doTicket qui répond `refused` à l'appareil.
	 *
	 * Une exception pendant l'acte, un interblocage compris, rend aussi FALSE, signalée sans interrompre la réponse :
	 * une erreur levée à chaque renvoi rendrait la vente reçue inenvoyable, gardée en tête de file devant les
	 * suivantes, alors que l'acte peut toujours repartir seul par doTicket.
	 */
	public static function ticketFromMarketDeviceSent(Sale $eSale, string $verdict, MarketDevice $eMarketDevice, mixed $input): bool {

		// Sans acte, rien ne se lit : le secret du service se lirait sinon à chaque envoi de chaque appareil
		$seal = is_array($input) ? ($input['ticketSeal'] ?? NULL) : NULL;

		if(
			$seal === NULL or
			in_array($verdict, ['received', 'setAside'], TRUE) === FALSE or
			$eMarketDevice->empty()
		) {
			return FALSE;
		}

		[$eMarketDeviceSent, $sequence] = match($verdict) {
			'received' => [$eSale['marketDevice'], $eSale['marketSequence']],
			'setAside' => [$eSale['eMarketDeviceSetAside']['marketDevice'], $eSale['eMarketDeviceSetAside']['sequence']],
		};

		if(
			$eMarketDeviceSent->is($eMarketDevice) === FALSE or
			self::acceptTicketSeal($eMarketDevice, $sequence, $seal) === FALSE
		) {
			return FALSE;
		}

		$inTransaction = Sale::model()->inTransaction();

		try {

			if($verdict === 'received') {

				if(self::ticketFromMarket($eSale, $sequence) === FALSE) {
					return FALSE;
				}

			} else {
				self::ticketFromMarketDeviceSetAside($eSale['eMarketDeviceSetAside']);
			}

		} catch(\Throwable $exception) {

			// Un acte qui défait sa transaction avant de lever vide toute la pile de rollBack() : l'appelant qui en tenait une
			// l'a perdue, et seule l'exception le lui apprend
			if($inTransaction and Sale::model()->inTransaction() === FALSE) {
				throw $exception;
			}

			trigger_error('Acte de ticket non appliqué au poste #'.$eMarketDevice['id'].', vente '.$sequence.' : '.$exception->getMessage(), E_USER_WARNING);

			return FALSE;

		}

		return TRUE;

	}

	/**
	 * Le ticket qu'un appareil demande par e-mail pour une vente qu'il a envoyée, par doTicketEmail (chantier caisse,
	 * lot ticket-differe) : la demande a pu se faire sans réseau, et part une fois la vente reçue. Le corps porte la clé
	 * du service, le numéro de la vente, l'instant de la demande sur l'appareil (`requestedAt`, en millisecondes), et
	 * l'adresse tapée (`email`) ou `customer`, qui envoie à l'adresse que la fiche du client de la vente porte à
	 * l'envoi : l'appareil ne la reçoit jamais.
	 *
	 * L'envoi est celui de la caisse en ligne (sendTicket()), qui ferme la vente. L'appareil renvoie la demande tant
	 * qu'il n'a pas lu de réponse : une demande déjà envoyée se reconnait à son instant (sendTicketOnce()), et rend
	 * TRUE sans second e-mail. Un refus est posé en fail et rend FALSE.
	 */
	public static function ticketEmailFromMarketDevice(Sale $eSaleMarket, array $input, \user\User $eUser): bool {

		$eSale = self::getTicketEmailSale($eSaleMarket, $input, $eUser);

		if($eSale->empty()) {
			return FALSE;
		}

		$email = self::getTicketEmail($eSale, $input);

		if($email === NULL) {
			return FALSE;
		}

		$requestedAt = $input['requestedAt'] ?? NULL;

		if(self::checkTicketRequestedAt($requestedAt) === FALSE) {
			MarketDevice::fail('ticketEmailRequest');
			return FALSE;
		}

		return self::sendTicketOnce($eSale, $email, self::TICKET_DEVICE, $requestedAt, $eUser);

	}

	/** L'instant `requestedAt` d'une demande de ticket, en millisecondes sur l'appareil qui la fait. */
	public static function checkTicketRequestedAt(mixed $requestedAt): bool {

		return (
			is_string($requestedAt) and
			ctype_digit($requestedAt) and
			strlen($requestedAt) <= 16
		);

	}

	/**
	 * Le ticket de la vente `$eSale` envoyé à `$email` (sendTicket()), une seule fois pour la demande que `$origin`
	 * (TICKET_DEVICE ou TICKET_API) a faite à l'instant `$requestedAt` : le client qui n'a pas lu la réponse renvoie la
	 * même demande, qui rend TRUE sans second e-mail. Une demande se reconnait deux jours. Un autre instant est une
	 * autre demande, qui part en duplicata.
	 *
	 * La clé se compte par vente, et `$origin` y entre : chaque chemin lit l'instant sur une horloge à lui, et deux
	 * demandes venues des deux chemins à la même milliseconde sont deux demandes, aucune ne pouvant passer par l'autre.
	 *
	 * L'appelant a jugé la demande avant : la clé ne se pose qu'après ses gardes, et un refus de sendTicket() la retire.
	 * `$eUser` signe la fermeture de la vente et l'envoi à la place du compte connecté, quand il n'est pas vide.
	 */
	public static function sendTicketOnce(Sale $eSale, string $email, string $origin, string $requestedAt, \user\User $eUser = new \user\User()): bool {

		$sentKey = 'selling-market-ticket-email-'.$eSale['id'].'-'.$origin.'-'.$requestedAt;

		// La clé se pose avant l'envoi, en une seule opération : une demande renvoyée pendant que la première rend encore
		// son PDF la trouve déjà prise, et se tient pour envoyée, même si la première échoue ensuite : la clé écarte le
		// double e-mail au prix de ce cas, qui demande un renvoi croisé avec l'envoi puis l'échec de celui-ci. La clé
		// part si l'envoi n'a pas lieu, pour que la demande puisse être rejouée
		if(\Cache::redis()->add($sentKey, 1, 86400 * 2) === FALSE) {
			return TRUE;
		}

		try {
			$sent = self::sendTicket($eSale, $email, $eUser);
		} catch(\Throwable $e) {
			\Cache::redis()->delete($sentKey);
			throw $e;
		}

		if($sent === FALSE) {
			\Cache::redis()->delete($sentKey);
		}

		return $sent;

	}

	/**
	 * La vente reçue que la demande d'e-mail `$input` désigne sur le marché `$eSaleMarket`, au nom de `$eUser`, ou une
	 * vente vide après avoir posé le refus. Une vente mise de côté n'est dans aucun marché, et ne se trouve pas.
	 */
	public static function getTicketEmailSale(Sale $eSaleMarket, array $input, \user\User $eUser): Sale {

		$eMarketDeviceSent = new MarketDevice();
		$eSaleSent = new Sale();

		$lMarketDevice = new \PropertyList('ticket');
		$eMarketDeviceSent->build(['key'], $input, $lMarketDevice);

		$lSale = new \PropertyList('ticket');
		$eSaleSent->build(['marketSequence'], ['marketSequence' => $input['sequence'] ?? NULL], $lSale);

		if(
			$lMarketDevice->getInvalid() !== [] or
			$lSale->getInvalid() !== []
		) {
			return new Sale();
		}

		$eMarketDevice = MarketDeviceLib::getByKey($eSaleMarket, $eMarketDeviceSent['key']);

		if($eMarketDevice->empty()) {
			MarketDevice::fail('service.required');
			return new Sale();
		}

		if($eMarketDevice['user']->is($eUser) === FALSE) {
			MarketDevice::fail('owner');
			return new Sale();
		}

		$eSale = self::getByMarketSequence($eMarketDevice, $eSaleSent['marketSequence']);

		if($eSale->empty()) {
			MarketDevice::fail('ticketUnknown');
			return new Sale();
		}

		if($eSale->acceptSendTicket() === FALSE) {
			MarketDevice::fail('ticketEmailRefused');
			return new Sale();
		}

		return $eSale;

	}

	/**
	 * L'adresse où part le ticket de la vente `$eSale` : celle que l'appareil a postée, ou celle de la fiche du client
	 * de la vente sous `customer`. Null après avoir posé le refus, qui est le même dans les deux cas : l'appareil
	 * propose alors de taper une adresse.
	 */
	public static function getTicketEmail(Sale $eSale, array $input): ?string {

		if(($input['customer'] ?? NULL) === '1') {
			$email = $eSale['customer']->empty() ? NULL : $eSale['customer']['email'];
		} else {
			$email = $input['email'] ?? NULL;
		}

		if(
			is_string($email) === FALSE or
			\Filter::check('email', $email) === FALSE
		) {
			Sale::fail('ticket.email');
			return NULL;
		}

		return $email;

	}

	/**
	 * Le ticket qu'un appareil a imprimé pour une vente déjà envoyée, reçue ou mise de côté, par doTicket (chantier
	 * caisse, lot L5a). Le corps porte la clé du service, le numéro de la vente et le sceau de l'acte. Un marché clos
	 * ou un service rendu l'acceptent : l'acte ne touche aucun total, il ne fait que fermer.
	 *
	 * Le sceau se vérifie avant toute recherche par numéro : sans le secret, rien ne dit si un numéro existe. L'acte
	 * s'applique alors à tout ce que l'appareil a envoyé sous ce numéro, la vente reçue comme les mises de côté : sous
	 * SEQUENCE_REUSED, le même acte joint à l'envoi aurait visé la mise de côté, et il ne fait que fermer. Un refus
	 * est posé en fail et rend FALSE.
	 */
	public static function ticketFromMarketDevice(Sale $eSaleMarket, array $input, \user\User $eUser): bool {

		$eMarketDeviceSent = new MarketDevice();
		$eSaleSent = new Sale();

		$lMarketDevice = new \PropertyList('ticket');
		$eMarketDeviceSent->build(['key'], $input, $lMarketDevice);

		// L'appareil poste le numéro sous `sequence`, que la vente porte sous `marketSequence` avec ses bornes
		$lSale = new \PropertyList('ticket');
		$eSaleSent->build(['marketSequence'], ['marketSequence' => $input['sequence'] ?? NULL], $lSale);

		if(
			$lMarketDevice->getInvalid() !== [] or
			$lSale->getInvalid() !== []
		) {
			return FALSE;
		}

		$eMarketDevice = MarketDeviceLib::getByKey($eSaleMarket, $eMarketDeviceSent['key']);

		if($eMarketDevice->empty()) {
			MarketDevice::fail('service.required');
			return FALSE;
		}

		if($eMarketDevice['user']->is($eUser) === FALSE) {
			MarketDevice::fail('owner');
			return FALSE;
		}

		$sequence = $eSaleSent['marketSequence'];

		if(self::acceptTicketSeal($eMarketDevice, $sequence, $input['ticketSeal'] ?? NULL) === FALSE) {
			MarketDevice::fail('ticketSeal');
			return FALSE;
		}

		$eSale = self::getByMarketSequence($eMarketDevice, $sequence);
		$cMarketDeviceSetAside = MarketDeviceSetAsideLib::getAllBySequence($eMarketDevice, $sequence);

		if(
			$eSale->empty() and
			$cMarketDeviceSetAside->empty()
		) {
			MarketDevice::fail('ticketUnknown');
			return FALSE;
		}

		$isTaken = (
			$eSale->empty() or
			self::ticketFromMarket($eSale, $sequence)
		);

		foreach($cMarketDeviceSetAside as $eMarketDeviceSetAside) {
			self::ticketFromMarketDeviceSetAside($eMarketDeviceSetAside);
		}

		if($isTaken === FALSE) {
			Sale::fail('marketCorrected');
		}

		return $isTaken;

	}

	/**
	 * L'acte vient-il de l'appareil qui a pris ce service : son sceau, sous le secret du service, porte sa clé et le
	 * numéro de la vente. Un service pris avant le scellement n'a pas de secret, et aucun acte ne vient de lui.
	 */
	private static function acceptTicketSeal(MarketDevice $eMarketDevice, int $sequence, mixed $seal): bool {

		if(is_string($seal) === FALSE) {
			return FALSE;
		}

		$secret = MarketDeviceLib::getSecret($eMarketDevice);

		return (
			$secret !== NULL and
			hash_equals(MarketDeviceLib::sealTicket($secret, $eMarketDevice, $sequence), $seal)
		);

	}

	/**
	 * Ce que « Vente payée » laissera sur la cagnotte du client de la vente en cours de la caisse en ligne
	 * (`walletLeft`), négatif quand elle devient débitrice, ce que la caisse permet, comme la caisse sur appareil
	 * (SellingMarketDeviceWallet.getLeft()). NULL quand la vente ne règle rien par la cagnotte, ou une fois payée, le
	 * solde portant alors le règlement.
	 */
	public static function applyWallet(Sale $eSale): void {

		$eSale->expects(['cPayment', 'customer']);

		$cPaymentWallet = $eSale['cPayment']->find(fn(\payment\Payment $ePayment) => (
			$ePayment['method']['fqn'] === \payment\MethodLib::WALLET and
			$ePayment['status'] === \payment\Payment::NOT_PAID
		));

		if(
			$cPaymentWallet->empty() or
			$eSale['customer']->empty() or
			$eSale['customer']['wallet'] === NULL
		) {
			$eSale['walletLeft'] = NULL;
		} else {
			$eSale['walletLeft'] = round($eSale['customer']['wallet'] - $cPaymentWallet->sum('amountIncludingVat'), 2);
		}

	}

	/**
	 * Ce que l'écran d'une vente de caisse montre du remplacement des modes de règlement (lots R19 et R19b) : la vente
	 * payée qui en change encore (`marketReplace`), sur l'adresse de la caisse sur appareil (`$device`), seule à porter
	 * un poste de caisse, chaque règlement qui le permet, une carte passée au TPE ne le permettant pas, et le dernier
	 * remplacement de chaque règlement (`cHistoryReplaced`, par id de règlement). Il porte aussi le dernier envoi de son
	 * ticket par e-mail (`eHistoryTicketSent`), que la ligne sous les règlements dit.
	 *
	 * La carte par SumUp entre dans le remplacement quand aucun TPE de la structure ne la tient
	 * (`\payment\TerminalLib::isMethodReplaceable()`, `marketReplaceTerminal`) : elle se propose aux règlements que
	 * rien n'a encore emportés (`\payment\Payment::acceptMethodSwitch()`), et son propre règlement se remplace tant que
	 * le pointage ne l'a pas identifié. La cagnotte s'y propose pour un client qui en a une (`marketReplaceWallet`), et
	 * ne se pose qu'en ligne, sur le solde du client (`\payment\PaymentMarketLib::replaceMethod()`, lot G2i).
	 */
	public static function applyReplace(Sale $eSale, bool $device): void {

		$eSale->expects(['cPayment']);

		self::applyCorrect($eSale, $device);

		$eSale['marketReplace'] = (
			$device and
			$eSale['marketCreditNote'] === FALSE and
			$eSale->isMarketDeviceCorrection() === FALSE and
			$eSale->acceptMarketReplacePayment()
		);

		$eSale['marketReplaceTerminal'] = (
			$eSale['marketReplace'] and
			\payment\TerminalLib::isMethodReplaceable($eSale['structure'])
		);

		// Une vente qui porte déjà la cagnotte n'en reçoit pas une seconde (`method.replaceExists`)
		$eSale['marketReplaceWallet'] = (
			$eSale['marketReplace'] and
			$eSale['customer']->acceptWallet() and
			$eSale['cPayment']->contains(fn(\payment\Payment $ePayment) => $ePayment['method']['fqn'] === \payment\MethodLib::WALLET) === FALSE
		);

		foreach($eSale['cPayment'] as $ePayment) {

			$ePayment['marketReplace'] = (
				$eSale['marketReplace'] and
				$ePayment->acceptMarketReplaceMethod($eSale['marketReplaceTerminal'])
			);

			// La case SumUp reste sur le règlement déjà en carte par SumUp, où elle dit le mode actuel
			$ePayment['marketReplaceTerminal'] = (
				$eSale['marketReplaceTerminal'] and
				(
					$ePayment->acceptMethodSwitch() or
					$ePayment['method']['fqn'] === \payment\MethodLib::SUMUP_CARD
				)
			);

		}

		$eSale['cHistoryReplaced'] = HistoryLib::getPaymentMethodReplacedBySales(new \Collection([$eSale['id'] => $eSale]));
		$eSale['eHistoryTicketSent'] = HistoryLib::getTicketSentBySale($eSale);

	}

	/**
	 * Ce que l'écran d'une vente payée montre de ses avoirs : `marketCreditNote` s'il en a un, qui ferme son ticket et le
	 * remplacement de ses modes, `marketCorrected` si c'est celui qu'un poste de caisse a envoyé pour l'annuler, et pour
	 * un écran qui tient un poste, `marketCorrect`, ce que la vente a scellé tel que l'appareil en scelle l'avoir, ou
	 * NULL quand le serveur la refuserait. L'écran grise alors « Corriger la vente », que `marketCorrectShown` ne propose
	 * que sur une vente et jamais sur un avoir. Tout poste ouvert du marché la corrige, celui qui l'a encaissée ou un
	 * autre (lot G2i), et `poste` dit lequel l'a encaissée : un autre ne la corrige qu'en ligne.
	 */
	private static function applyCorrect(Sale $eSale, bool $device): void {

		$cSaleCreditNote = SaleLib::whereCreditNote(new SaleModel()->whereDuplicateOf($eSale), 'm')
			->select('marketDevice', 'duplicateOf')
			->getCollection();

		$eSale['marketCreditNote'] = $cSaleCreditNote->notEmpty();
		$eSale['marketCorrected'] = $cSaleCreditNote->find(fn(Sale $eSaleCreditNote) => $eSaleCreditNote->isMarketDeviceCorrection())->notEmpty();
		$eSale['marketCorrectShown'] = ($device and $eSale['priceIncludingVat'] > 0.0);
		$eSale['marketCorrect'] = NULL;

		if(
			$eSale['marketCorrectShown'] === FALSE or
			$eSale['marketCreditNote'] or
			$eSale->acceptMarketCorrect() === FALSE
		) {
			return;
		}

		$payments = [];

		foreach(\payment\PaymentTransactionLib::getAll($eSale) as $ePayment) {

			if($ePayment->acceptMarketCorrect() === FALSE) {
				return;
			}

			$payments[] = ['method' => $ePayment['method']['id'], 'amount' => (int)round($ePayment['amountIncludingVat'] * 100)];

		}

		$eSale['marketCorrect'] = [
			'poste' => $eSale['marketDevice']['id'],
			'sequence' => $eSale['marketSequence'],
			'seal' => $eSale['marketSeal'],
			'createdAt' => $eSale['createdAt'],
			'customer' => $eSale['customer']->empty() ? NULL : $eSale['customer']['id'],
			'customerName' => $eSale['customer']->empty() ? NULL : $eSale['customer']->getName(),
			'discountPercent' => (int)$eSale['discountPercent'],
			'discountValue' => 0,
			'round' => FALSE,
			'items' => self::getMarketCorrectItems($eSale)->makeArray(fn(Item $eItem): array => MarketDeviceLib::getContentItem($eItem)),
			'payments' => $payments,
		];

	}

	/**
	 * Marque `marketCorrectPair` les ventes du marché qu'un poste de caisse a annulées par un avoir, et ces avoirs : les
	 * listes du marché les barrent ensemble. Un avoir de poste n'est une vente du marché qu'une fois reçu, refusé ou mis
	 * de côté il n'y est pas, et l'avoir vise toujours une vente du même marché, celui de son poste.
	 */
	public static function applyCorrectPair(\Collection $cSale): void {

		$corrected = [];

		foreach($cSale as $eSale) {

			$eSale['marketCorrectPair'] = (
				$eSale->isMarketDeviceCorrection() and
				$eSale['preparationStatus'] !== Sale::CANCELED
			);

			if($eSale['marketCorrectPair']) {
				$corrected[] = $eSale['duplicateOf']['id'];
			}

		}

		foreach($cSale as $eSale) {

			if(in_array($eSale['id'], $corrected, TRUE)) {
				$eSale['marketCorrectPair'] = TRUE;
			}

		}

	}

	/** Les lignes d'une vente de poste de caisse, dans l'ordre de son contenu scellé, sans ses compositions. */
	private static function getMarketCorrectItems(Sale $eSale): \Collection {

		return Item::model()
			->select(['parent', 'locked', 'number', 'unitPrice', 'unitPriceInitial', 'price', 'packaging'])
			->whereSale($eSale)
			->whereIngredientOf(NULL)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Le mode d'un règlement qu'un poste de caisse a remplacé sur une vente déjà envoyée, par doReplacePayment (chantier
	 * caisse, lots R19 et R19b). Le corps porte la clé du service, la vente, le mode d'avant `from`, celui d'après `to`,
	 * l'heure du geste `replacedAt` et le sceau de l'acte, sous le secret du service qui le poste. Le règlement se
	 * désigne par son mode, l'appareil ne connaissant pas l'id que la vente lui a donné à la réception.
	 *
	 * La vente se désigne de deux façons. Par `sequence`, le numéro qu'un poste a donné à une vente qu'il garde en
	 * mémoire, l'acte part de sa file et ne vaut que pour ses propres ventes. Par `sale`, l'id d'une vente payée du
	 * marché que le poste montre sans l'avoir en mémoire, encaissée par lui ou par un autre, l'acte part sur le moment
	 * et demande un service ouvert. Un refus est posé en fail et rend FALSE.
	 *
	 * `$eSale` reçoit la vente retrouvée, sceau vérifié, qu'elle soit remplacée ou non : sur un refus, l'appareil apprend
	 * d'elle le mode que porte vraiment le règlement (lot R19c, MarketDeviceLib::getReplacePayments()).
	 */
	public static function replaceFromMarketDevice(Sale $eSaleMarket, array $input, \user\User $eUser, Sale &$eSale): bool {

		$eMarketDeviceSent = new MarketDevice();

		$lMarketDevice = new \PropertyList('replace');
		$eMarketDeviceSent->build(['key'], $input, $lMarketDevice);

		if($lMarketDevice->getInvalid() !== []) {
			return FALSE;
		}

		$saleId = var_filter($input['sale'] ?? NULL, '?int');
		$sequence = NULL;

		if($saleId === NULL) {

			$eSaleSent = new Sale();

			$lSale = new \PropertyList('replace');
			$eSaleSent->build(['marketSequence'], ['marketSequence' => $input['sequence'] ?? NULL], $lSale);

			if($lSale->getInvalid() !== []) {
				return FALSE;
			}

			$sequence = $eSaleSent['marketSequence'];

		}

		$from = var_filter($input['from'] ?? NULL, '?int');
		$to = var_filter($input['to'] ?? NULL, '?int');
		$replacedAt = var_filter($input['replacedAt'] ?? NULL, '?string');

		if(
			$from === NULL or
			$to === NULL or
			$replacedAt === NULL or
			Sale::isDeviceTime($replacedAt) === FALSE
		) {
			MarketDevice::fail('replaceInput');
			return FALSE;
		}

		$eMarketDevice = MarketDeviceLib::getByKey($eSaleMarket, $eMarketDeviceSent['key']);

		if($eMarketDevice->empty()) {
			MarketDevice::fail('service.required');
			return FALSE;
		}

		if($eMarketDevice['user']->is($eUser) === FALSE) {
			MarketDevice::fail('owner');
			return FALSE;
		}

		if($saleId === NULL) {

			if(self::acceptReplaceSeal($eMarketDevice, $sequence, NULL, $from, $to, $replacedAt, $input['replaceSeal'] ?? NULL) === FALSE) {
				MarketDevice::fail('replaceSeal');
				return FALSE;
			}

			$eSaleFound = self::getByMarketSequence($eMarketDevice, $sequence);

			if($eSaleFound->empty()) {
				MarketDevice::fail('ticketUnknown');
				return FALSE;
			}

		} else {

			// Un service rendu ne parle plus pour personne : son secret signe encore, mais aucun vendeur ne tient plus
			// la caisse sur cet appareil
			if($eMarketDevice->isOpen() === FALSE) {
				MarketDevice::fail('replaceService');
				return FALSE;
			}

			if(self::acceptReplaceSeal($eMarketDevice, NULL, $saleId, $from, $to, $replacedAt, $input['replaceSeal'] ?? NULL) === FALSE) {
				MarketDevice::fail('replaceSeal');
				return FALSE;
			}

			// Bornée à la structure du marché : une vente d'une autre structure se refuse comme une vente absente
			$eSaleFound = Sale::model()
				->select(Sale::getSelection())
				->whereId($saleId)
				->whereStructure($eSaleMarket['structure'])
				->get();

			if(
				$eSaleFound->empty() or
				$eSaleFound->isMarketSale() === FALSE or
				$eSaleFound['marketParent']->is($eSaleMarket) === FALSE
			) {
				MarketDevice::fail('replaceSale');
				return FALSE;
			}

		}

		$eSale = $eSaleFound;

		$eMethodFrom = new \payment\Method(['id' => $from]);

		$cPayment = \payment\PaymentTransactionLib::getAll($eSale);
		$ePayment = \payment\PaymentMarketLib::getByMethod($cPayment, $eMethodFrom);

		if($ePayment->empty()) {

			if(self::isReplaceDone($eSale, $cPayment, $from, $to)) {
				return TRUE;
			}

			\payment\Payment::fail('method.replaceUnknown');
			return FALSE;

		}

		// L'horloge de l'appareil peut avancer sur celle du serveur, et l'historique ne date rien dans le futur
		$replacedAt = min($replacedAt, \Clock::datetime());

		// L'acte qui désigne la vente par son id part sur le moment et n'entre dans aucune file (SellingMarketDeviceSale.replaceSalePayment()
		// et replaceWallet()) : lui seul est un geste fait en ligne, qui peut poser la cagnotte
		return \payment\PaymentMarketLib::replaceMethod($eSale, $ePayment, $eMethodFrom, new \payment\Method(['id' => $to]), $replacedAt, $eUser, $eMarketDevice, online: ($saleId !== NULL));

	}

	/**
	 * L'appareil rejoue un acte dont il n'a pas reçu la réponse : le remplacement est fait quand le règlement en `$to`
	 * a pour dernier remplacement celui qui l'a fait venir du mode `$from`. Le mode d'avant se reconnait au nom que la
	 * trace a gardé, le seul que le règlement remplacé ait porté.
	 */
	private static function isReplaceDone(Sale $eSale, \Collection $cPayment, int $from, int $to): bool {

		$ePaymentTo = \payment\PaymentMarketLib::getByMethod($cPayment, new \payment\Method(['id' => $to]));

		if($ePaymentTo->empty()) {
			return FALSE;
		}

		$cHistory = HistoryLib::getPaymentMethodReplacedBySales(new \Collection([$eSale['id'] => $eSale]));

		if($cHistory->offsetExists($ePaymentTo['id']) === FALSE) {
			return FALSE;
		}

		$eMethodFrom = \payment\MethodLib::getById($from, ['name']);

		return (
			$eMethodFrom->notEmpty() and
			$cHistory[$ePaymentTo['id']]['comment'] === $eMethodFrom['name']
		);

	}

	/**
	 * L'acte de remplacement vient-il de l'appareil qui a pris ce service, comme celui d'un ticket (acceptTicketSeal()),
	 * sous le sceau d'une vente du poste quand `$sequence` la désigne, d'une vente du marché sinon.
	 */
	private static function acceptReplaceSeal(MarketDevice $eMarketDevice, ?int $sequence, ?int $saleId, int $from, int $to, string $replacedAt, mixed $seal): bool {

		if(is_string($seal) === FALSE) {
			return FALSE;
		}

		$secret = MarketDeviceLib::getSecret($eMarketDevice);

		if($secret === NULL) {
			return FALSE;
		}

		$sealExpected = ($sequence !== NULL) ?
			MarketDeviceLib::sealReplace($secret, $eMarketDevice, $sequence, $from, $to, $replacedAt) :
			MarketDeviceLib::sealReplaceSale($secret, $eMarketDevice, $saleId, $from, $to, $replacedAt);

		return hash_equals($sealExpected, $seal);

	}

	/**
	 * Le ticket est sorti : la vente se ferme, comme après la première impression en ligne (doCloseTicket), donc elle
	 * ne s'annule plus et toute impression suivante est un duplicata. L'acte est à sens unique, close() n'écrit que sur
	 * une vente ouverte. Une vente qui n'a plus de ticket, annulée en ligne entre-temps, reste telle quelle : l'acte
	 * est reçu, et l'appareil ne le renvoie plus.
	 *
	 * La vente se relit ici : acceptSendTicket() se juge sur la vente telle qu'elle est au moment de l'acte, qui peut
	 * avoir été annulée en ligne depuis que l'appelant l'a lue. L'acte sur une vente annulée d'un poste de caisse
	 * lève une alerte sous le numéro `$sequence` de l'envoi (MarketDeviceLib::alertTicketCanceled()). Rend FALSE sur
	 * une vente que son avoir annule, que l'acte ne ferme pas.
	 */
	private static function ticketFromMarket(Sale $eSale, int $sequence): bool {

		$eSaleTicket = SaleLib::getById($eSale['id']);

		if($eSaleTicket->acceptSendTicket() === FALSE) {

			if(
				$eSaleTicket['preparationStatus'] === Sale::CANCELED and
				$eSaleTicket['marketDevice']->notEmpty()
			) {
				MarketDeviceLib::alertTicketCanceled($eSaleTicket, $sequence);
			}

			return TRUE;

		}

		return self::closeTicketUnlessCorrected($eSaleTicket);

	}

	/**
	 * La vente se ferme parce que son ticket sort, sauf si un avoir l'annule déjà : le ticket d'une vente annulée ne sort
	 * plus. L'inverse passe, une vente fermée par son ticket se corrigeant encore (`Sale::acceptMarketCorrect()`). Un
	 * refus est posé en fail et rend FALSE. `$eUser` signe la fermeture à la place du compte connecté, quand il n'est
	 * pas vide.
	 */
	public static function closeTicket(Sale $eSale, \user\User $eUser = new \user\User()): bool {

		if(self::closeTicketUnlessCorrected($eSale, $eUser) === FALSE) {
			Sale::fail('marketCorrected');
			return FALSE;
		}

		return TRUE;

	}

	private static function closeTicketUnlessCorrected(Sale $eSale, \user\User $eUser = new \user\User()): bool {

		// SaleLib::close() ne défait pas sa transaction quand il lève, et une transaction laissée ouverte n'en laisserait
		// valider aucune autre dans la requête
		Sale::model()->beginTransaction();

		try {

			Sale::model()
				->select('id')
				->whereId($eSale['id'])
				->getForUpdate();

			if(SaleLib::hasCreditNote($eSale)) {
				Sale::model()->commit();
				return FALSE;
			}

			$eSaleLocked = SaleLib::getById($eSale['id']);

			if($eSaleLocked['closed'] === FALSE) {
				SaleLib::close($eSaleLocked, $eUser);
			}

			Sale::model()->commit();

		} catch(\Throwable $exception) {
			Sale::model()->rollBack();
			throw $exception;
		}

		return TRUE;

	}

	/**
	 * Le ticket d'une vente mise de côté est sorti : la mise de côté le garde, et la vente que le gérant en reprendra
	 * naitra fermée (resumeFromMarket()). Déjà reprise, c'est la vente reprise qui se ferme.
	 */
	private static function ticketFromMarketDeviceSetAside(MarketDeviceSetAside $eMarketDeviceSetAside): void {

		$eSaleResumed = MarketDeviceSetAsideLib::ticket($eMarketDeviceSetAside);

		if($eSaleResumed->notEmpty()) {
			self::ticketFromMarket($eSaleResumed, $eMarketDeviceSetAside['sequence']);
		}

	}

	/**
	 * Un corps reçu par la session porte la clé de son service, que l'envoi d'une vente et sa mise de côté exigent :
	 * sans elle, createFromMarket() prendrait la branche de l'encaissement en ligne.
	 */
	private static function acceptMarketDeviceInput(mixed $input): bool {

		if(
			is_array($input) === FALSE or
			is_string($input['key'] ?? NULL) === FALSE
		) {
			MarketDevice::fail('key.required');
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * Ouvre une vente de caisse sur un marché, pour le web comme pour l'API.
	 *
	 * Envoyée par un appareil, c'est-à-dire avec une clé dans `$input`, la vente arrive finie et entière : ses
	 * lignes, ses règlements, sa remise et son arrondi, scellés sous le secret du service
	 * (MarketDeviceLib::buildContent(), MarketDeviceLib::seal()). Elle s'écrit livrée et réglée, au nom de
	 * `$eUser`, le porteur qui a pris le service, et seul à pouvoir envoyer sous lui. Elle est idempotente : le même
	 * appareil, le même numéro et le même sceau rendent la vente déjà créée, sans en créer une seconde. Un autre
	 * sceau sous le même numéro lève une alerte (MarketDeviceLib::replay()) et se met de côté.
	 *
	 * Un appareil n'envoie que sous un service pris sur ce marché (MarketDeviceLib::create()). L'envoi qui ne peut
	 * pas devenir une vente, parce que son sceau est faux, que le service est rendu, que le marché ne vend plus, ou
	 * que ses articles, ses moyens de règlement ou son calcul ne sont pas ceux du serveur, est gardé entier
	 * (MarketDeviceSetAsideLib::create()), sans consommer de numéro de document.
	 *
	 * Rien ne s'écrit avant que l'appareil, la vente, ses lignes et ses règlements soient construits. Le service, la
	 * vente déjà reçue, les articles et les moyens se lisent hors transaction, puis la vente, ses lignes, ses
	 * règlements, son passage à livrée et l'avancée de l'appareil s'écrivent dans une seule. Sur un doublon
	 * concurrent, SaleLib::create() annule toute la pile de transactions, celle-ci comprise, et la vente de l'autre
	 * envoi se relit en dehors.
	 *
	 * Un refus est posé en fail et rend une vente vide, que l'appelant conclut par $fw->validate(). La vente
	 * rendue porte `replayed`, vrai quand l'envoi l'avait déjà créée : l'API répond alors 200 et non 201. Un
	 * envoi mis de côté rend une vente sans id qui porte `eMarketDeviceSetAside`.
	 *
	 * Seule la session de l'appareil passe une carte au TPE avant d'envoyer sa vente (`$acceptCheckout`) : l'API
	 * n'a aucun envoi de poste à désigner, et une vente qu'elle enverrait avec une carte est refusée. De même, seule
	 * la session annule une vente réglée sur le poste de caisse (`$acceptCanceled`) ou la corrige (`$acceptCorrects`) :
	 * l'API n'envoie que des ventes encaissées. Seule la session débite une cagnotte (`$acceptWallet`), le vendeur y
	 * ayant vu le solde : une vente de l'API réglée par la cagnotte se met de côté. `$returning` ne vaut que pour la
	 * session de l'appareil, qui envoie sa file pour fermer le poste (sendFromMarketDevice()).
	 *
	 * Seule l'API reçoit `unsealedKey` (`$acceptDeclared`), la clé sous laquelle le téléphone avait déclaré la vente
	 * faute de pouvoir la sceller (declareFromMarket()), jugée par le contrôle de la clé d'une déclaration : la vente
	 * reçue reprend alors sa déclaration (getDeclaredFromMarket()).
	 */
	public static function createFromMarket(Sale $eSaleMarket, array $input = [], \user\User $eUser = new \user\User(), bool $acceptCheckout = FALSE, bool $acceptCanceled = FALSE, bool $acceptCorrects = FALSE, bool $acceptWallet = FALSE, bool $returning = FALSE, bool $acceptDeviceEngaged = FALSE, bool $acceptDeclared = FALSE): Sale {

		$e = self::prepareFromMarket($eSaleMarket);

		if($e->empty()) {
			return new Sale();
		}

		// Sans clé d'appareil, c'est l'encaissement en ligne, sur un marché ouvert seulement
		if(($input['key'] ?? NULL) === NULL) {

			// Un envoi d'appareil amputé de sa clé ouvrirait ici une vente neuve à chaque renvoi, sans séquence pour
			// les rapprocher : il est refusé, l'appareil garde sa vente en file
			foreach(MarketDeviceLib::SEND_PROPERTIES as $property) {

				if(($input[$property] ?? NULL) !== NULL) {
					MarketDevice::fail('key.required');
					return new Sale();
				}

			}

			if($eSaleMarket->isMarketSelling() === FALSE) {
				Sale::fail('canNotSell');
				return new Sale();
			}

			// La vente et son règlement par défaut tiennent ensemble, et la vente ne reste que si le marché vend encore
			// quand elle est validée
			Sale::model()->beginTransaction();

			// La personne qui ouvre la vente la signe, quand elle n'est pas le compte connecté : sous une clé d'API, la
			// session est le compte d'API, et la personne celle du jeton
			if($eUser->notEmpty()) {
				$e['createdBy'] = $eUser;
			}

			try {

				SaleLib::create($e, $eUser);

				// L'insertion a échoué sans rien dire, sur un numéro de document déjà pris par exemple : le rollBack()
				// de SaleLib::create() a déjà vidé la pile, cette transaction comprise
				if($e->exists() === FALSE) {
					Sale::fail('market.createOnline');
					return new Sale();
				}

				self::createMarketPaymentDefault($e);

				// L'état du marché se juge sur la ligne que rend la lecture verrouillante, la seule qui date d'après
				// l'attente : create() a déjà lu dans cette transaction, et toute lecture simple rendrait le marché
				// d'avant. Le verrou vient en dernier, après l'insertion, comme pour l'envoi d'un appareil :
				// MarketLib::close() verrouille les ventes du marché avant d'écrire le marché, l'une attend toujours
				// l'autre sans se croiser, et la ligne du marché, que chaque encaissement écrit, est tenue le moins
				// longtemps possible
				$eSaleMarketLocked = Sale::model()
					->select(['profile', 'preparationStatus'])
					->whereId($eSaleMarket['id'])
					->getForUpdate();

				// Deux refus sous le verrou du marché, rendus en fail, que la page et l'API savent afficher, d'où un
				// rollBack() sans exception derrière. Le marché a été clôturé entre l'affichage et l'insertion : la
				// vente n'y resterait ni payée ni annulée, donc elle ne survit pas au refus. Ou le choix de la caisse,
				// rejugé sous ce verrou que la prise d'un poste tient aussi (MarketDeviceLib::create()), est allé à
				// l'appareil : de deux premiers gestes concurrents, un seul reste
				if($eSaleMarketLocked->isMarketSelling() === FALSE) {
					$refusal = 'canNotSell';
				} else if(
					$acceptDeviceEngaged === FALSE and
					self::isDeviceEngagedLocked($eSaleMarket)
				) {
					$refusal = 'market.online';
				} else {
					$refusal = NULL;
				}

				if($refusal !== NULL) {
					Sale::model()->rollBack();
					Sale::fail($refusal);
					return new Sale();
				}

				Sale::model()->commit();

			} catch(\Throwable $exception) {

				Sale::model()->rollBack();

				throw $exception;

			}

			$e['replayed'] = FALSE;

			return $e;

		}

		$unsealedKey = $acceptDeclared ? ($input['unsealedKey'] ?? NULL) : NULL;

		if($unsealedKey !== NULL) {

			$eMarketDeviceSetAsideKey = new MarketDeviceSetAside();

			$lKey = new \PropertyList('create');
			$eMarketDeviceSetAsideKey->build(['key'], ['key' => $unsealedKey], $lKey);

			if($lKey->getInvalid() !== []) {
				return new Sale();
			}

			$unsealedKey = $eMarketDeviceSetAsideKey['key'];

		}

		return self::checkFromMarketDevice($eSaleMarket, $e, $input, $eUser, $acceptCheckout, $acceptCanceled, $acceptCorrects, fn(MarketDevice $eMarketDevice, array $content, ?int $draft) => self::createFromMarketDevice($eSaleMarket, $eMarketDevice, $e, $content, $draft, $eUser, $acceptWallet, $returning, $unsealedKey));

	}

	/**
	 * Met de côté la vente qu'un téléphone a encaissée sans pouvoir la sceller, parce qu'il ne reconnait plus son poste
	 * de caisse (SECRET_MISSING) ou que l'ouverture du poste n'a jamais été reçue (SERVICE_UNANSWERED), et qu'il
	 * déclare au nom de `$eUser` (décidé le 2026-11-25). Rien ne prouve cette vente : elle est gardée telle que le
	 * téléphone l'envoie (MarketDeviceLib::buildDeclaredContent()), hors des totaux, et le gérant l'ajoute au marché ou
	 * l'en laisse hors, comme toute mise de côté (MarketDeviceSetAsideLib::createDeclared()). Un marché clôturé ou
	 * qui n'a pas encore ouvert la reçoit aussi, la mise de côté attendant qu'il vende : un refus laisserait sur le
	 * téléphone une vente faite, sans autre issue.
	 *
	 * Pour la même raison, elle ne se refuse que sur un article, un moyen ou un client d'une autre structure
	 * (acceptDeclaredReferences()). Ce qu'une vente scellée met de côté sans la refuser, un article retiré du marché,
	 * un moyen supprimé depuis, un client désactivé, se garde ici aussi : la reprise le rejuge, et le gérant laisse la
	 * vente hors du marché quand elle ne peut plus y entrer. Un total différent des règlements n'est pas refusé non
	 * plus : la vente se garde, et le gérant la voit sans pouvoir l'ajouter au marché
	 * (MarketDeviceSetAside::isDeclaredTotalMismatch()), là où une vente scellée part de côté.
	 *
	 * Le poste que le téléphone nomme n'est gardé que s'il est un poste de ce marché pris par `$eUser`, et ignoré sinon :
	 * la vente n'en dépend pas. Rend la mise de côté, qui porte `replayed`, ou une mise de côté vide sur un refus posé
	 * en fail.
	 */
	public static function declareFromMarket(Sale $eSaleMarket, array $input, \user\User $eUser): MarketDeviceSetAside {

		$e = self::prepareFromMarket($eSaleMarket);

		if($e->empty()) {
			return new MarketDeviceSetAside();
		}

		$eMarketDeviceSetAside = new MarketDeviceSetAside([
			'structure' => $eSaleMarket['structure'],
			'market' => $eSaleMarket,
			'marketDevice' => self::getDeclaredMarketDevice($eSaleMarket, $input['marketDevice'] ?? NULL, $eUser),
			'user' => $eUser,
		]);

		$lMarketDeviceSetAside = new \PropertyList('create');
		$eMarketDeviceSetAside->build(['key', 'reason'], $input, $lMarketDeviceSetAside);

		// L'heure de vente se juge comme celle d'une vente scellée, et se garde telle que le téléphone l'envoie
		$input['marketSoldAt'] = $input['soldAt'] ?? NULL;
		$e['marketReceivedAt'] = \Clock::datetime();

		$lSale = new \PropertyList('create');
		$e->build(['marketSoldAt', 'soldAt', 'createdAt'], $input, $lSale);

		if(
			$lMarketDeviceSetAside->getInvalid() !== [] or
			$lSale->getInvalid() !== []
		) {
			return new MarketDeviceSetAside();
		}

		$eMarketDeviceSetAside['content'] = MarketDeviceLib::buildDeclaredContent($e, $eMarketDeviceSetAside['key'], $input);

		if(
			$eMarketDeviceSetAside['content'] === [] or
			self::acceptDeclaredReferences($eSaleMarket, $eMarketDeviceSetAside['content']) === FALSE
		) {
			return new MarketDeviceSetAside();
		}

		MarketDeviceSetAsideLib::createDeclared($eMarketDeviceSetAside);

		if($eMarketDeviceSetAside->exists() === FALSE) {
			return new MarketDeviceSetAside();
		}

		return $eMarketDeviceSetAside;

	}

	/**
	 * Aucun article, moyen ni client de la vente déclarée n'est celui d'une autre structure. Un refus est posé en fail.
	 *
	 * Seul ce cas se refuse : ce qui n'existe plus ou n'appartient pas à ce marché a pu exister quand le téléphone a
	 * vendu, et la reprise le rejuge (resumeFromMarket()). Un moyen sans structure est un moyen commun à toutes.
	 */
	private static function acceptDeclaredReferences(Sale $eSaleMarket, array $content): bool {

		if(
			Item::model()
				->whereId('IN', array_column($content['items'], 'parent'))
				->whereStructure('!=', $eSaleMarket['structure'])
				->exists()
		) {
			MarketDeviceSetAside::fail('parent');
			return FALSE;
		}

		if(
			\payment\Method::model()
				->whereId('IN', array_column($content['payments'], 'method'))
				->whereStructure('!=', $eSaleMarket['structure'])
				->exists()
		) {
			MarketDeviceSetAside::fail('method');
			return FALSE;
		}

		if(
			array_key_exists('customer', $content) and
			Customer::model()
				->whereId($content['customer'])
				->whereStructure('!=', $eSaleMarket['structure'])
				->exists()
		) {
			MarketDeviceSetAside::fail('customer');
			return FALSE;
		}

		return TRUE;

	}

	/** Le poste de `$eSaleMarket` pris par `$eUser` sous l'id `$marketDevice`, ou un poste vide. */
	private static function getDeclaredMarketDevice(Sale $eSaleMarket, mixed $marketDevice, \user\User $eUser): MarketDevice {

		if($marketDevice === NULL) {
			return new MarketDevice();
		}

		return MarketDevice::model()
			->select('id')
			->whereStructure($eSaleMarket['structure'])
			->whereMarket($eSaleMarket)
			->whereUser($eUser)
			->whereId($marketDevice)
			->get();

	}

	/**
	 * La déclaration que la vente reçue sous un poste reprend (`unsealedKey`), celle que le même téléphone a faite sur le
	 * même marché et au nom de la même personne, ou une mise de côté vide. Une clé d'un autre marché ou d'une autre
	 * personne n'empêche pas la vente d'être reçue, et se trace : rien ne dit d'où elle vient. Une clé inconnue de la
	 * structure ne reprend rien, la vente seule est reçue.
	 */
	private static function getDeclaredFromMarket(Sale $eSaleMarket, ?string $unsealedKey, \user\User $eUser): MarketDeviceSetAside {

		if($unsealedKey === NULL) {
			return new MarketDeviceSetAside();
		}

		$eMarketDeviceSetAside = MarketDeviceSetAsideLib::getDeclaredByKey($eSaleMarket['structure'], $unsealedKey);

		if($eMarketDeviceSetAside->empty()) {
			return $eMarketDeviceSetAside;
		}

		if(
			$eMarketDeviceSetAside['market']->is($eSaleMarket) === FALSE or
			$eMarketDeviceSetAside['user']->is($eUser) === FALSE
		) {
			trigger_error('Vente déclarée #'.$eMarketDeviceSetAside['id'].' citée par une vente du marché #'.$eSaleMarket['id'].' au nom de l\'utilisateur #'.$eUser['id'].', ignorée', E_USER_NOTICE);
			return new MarketDeviceSetAside();
		}

		return $eMarketDeviceSetAside;

	}

	/**
	 * La vente de caisse que createFromMarket() et la mise de côté d'une vente refusée (setAsideRefusedFromMarketDevice())
	 * construisent sur le marché, après le refus d'un id qui n'est pas un marché et d'une ferme école, posés en fail.
	 * Rend une vente vide sur un refus.
	 */
	private static function prepareFromMarket(Sale $eSaleMarket): Sale {

		$eSaleMarket->expects(['id', 'structure', 'profile', 'deliveredAt', 'preparationStatus', 'closed', 'invoice']);

		// Un fail et non une exception : la page du web ne valide plus le profil avant d'appeler, et l'id d'une vente
		// ordinaire posté à la main doit être refusé, pas lever une erreur 500
		if($eSaleMarket->isMarket() === FALSE) {
			Sale::fail('canNotSell');
			return new Sale();
		}

		// La ferme école n'encaisse rien, quel que soit le chemin : web, API ou envoi d'un appareil
		if($eSaleMarket->acceptWrite() === FALSE) {
			Sale::fail('market.write');
			return new Sale();
		}

		$e = new Sale([
			'customer' => new Customer(),
			'structure' => $eSaleMarket['structure'],
			'profile' => Sale::SALE_MARKET,
			'type' => Customer::PRIVATE,
			'deliveredAt' => $eSaleMarket['deliveredAt'],
			'marketParent' => $eSaleMarket,
			'marketDevice' => new MarketDevice(),
			'customerSealed' => NULL,
			'eCustomerKept' => new Customer(),
			'customerReason' => NULL,
			'duplicateOf' => new Sale(),
			'eMarketDeviceSetAsideDeclared' => new MarketDeviceSetAside(),
		]);

		$e['taxes'] = $e->getTaxesFromType();

		SaleLib::fillVat($e);

		return $e;

	}

	/**
	 * Ce qu'un envoi d'appareil doit passer avant que le serveur en fasse quoi que ce soit, dans cet ordre : l'appareil
	 * et la vente construits par build(), la forme scellée, le service de la clé, son secret, son preneur, le sceau,
	 * puis la vente déjà reçue sous ce numéro, rendue telle quelle. L'envoi d'une vente et la mise de côté d'une
	 * vente refusée le partagent pour ne juger qu'une fois ce que l'un et l'autre exigent : le vendeur ne met de côté ni la
	 * vente d'un autre preneur, ni un envoi dont rien ne prouve l'origine sous une raison reprenable, ni une vente
	 * qui est déjà dans les totaux.
	 *
	 * La suite `$next` reçoit le service, la forme scellée et la vente en cours d'où sort la vente (`draft`). Un refus
	 * est posé en fail et rend une vente vide, un sceau faux rend la mise de côté SEAL_INVALID.
	 */
	private static function checkFromMarketDevice(Sale $eSaleMarket, Sale $e, array $input, \user\User $eUser, bool $acceptCheckout, bool $acceptCanceled, bool $acceptCorrects, \Closure $next): Sale {

		$eMarketDeviceSent = new MarketDevice([
			'structure' => $eSaleMarket['structure'],
			'market' => $eSaleMarket,
		]);

		$lMarketDevice = new \PropertyList('create');
		$eMarketDeviceSent->build(MarketDeviceLib::getPropertiesSend(), $input, $lMarketDevice);

		// La vente en cours d'où sort la vente, hors de la forme scellée comme `createdAt` : sa copie partagée s'efface
		// à la réception (MarketDeviceLib::receive()). L'avoir d'une correction et un appareil d'avant le lot
		// brouillon-recu n'en désignent aucune
		$eMarketDeviceDraftSent = new MarketDeviceDraft(['draft' => NULL]);

		$lMarketDeviceDraft = new \PropertyList('create');
		$eMarketDeviceDraftSent->build(['draft'], $input, $lMarketDeviceDraft);

		// L'appareil n'envoie qu'une heure, `soldAt`, qui nourrit deux propriétés : `soldAt`, que le serveur borne,
		// et `marketSoldAt`, gardée telle quelle. Une valeur postée sous ce second nom est écrasée ici
		$input['marketSoldAt'] = $input['soldAt'] ?? NULL;
		$e['marketReceivedAt'] = \Clock::datetime();

		$lSale = new \PropertyList('create');
		$e->build(SaleLib::getPropertiesCreate('market')($e), $input, $lSale);

		if(
			$lMarketDevice->getInvalid() !== [] or
			$lMarketDeviceDraft->getInvalid() !== [] or
			$lSale->getInvalid() !== []
		) {
			return new Sale();
		}

		$content = MarketDeviceLib::buildContent($eMarketDeviceSent, $e, $input, $acceptCheckout, $acceptCanceled, $acceptCorrects);

		if($content === []) {
			return new Sale();
		}

		// Un envoi n'a de sens que sous un service pris sur ce marché : sans lui, rien n'est gardé
		$eMarketDevice = MarketDeviceLib::getByKey($eSaleMarket, $eMarketDeviceSent['key']);

		if($eMarketDevice->empty()) {
			MarketDevice::fail('service.required');
			return new Sale();
		}

		$eMarketDevice['market'] = $eSaleMarket;
		$eMarketDevice['pending'] = $eMarketDeviceSent['pending'];

		$e['marketDevice'] = $eMarketDevice;

		// Un service pris avant le scellement n'a pas de secret, donc aucun envoi ne peut prouver qu'il vient de lui
		$secret = MarketDeviceLib::getSecret($eMarketDevice);

		if($secret === NULL) {
			MarketDevice::fail('unsealed');
			return new Sale();
		}

		// Seul celui qui a pris le service envoie sa file : un autre porteur de la structure, même sans le secret,
		// ne doit rien pouvoir mettre de côté en son nom
		if($eMarketDevice['user']->is($eUser) === FALSE) {
			MarketDevice::fail('owner');
			return new Sale();
		}

		// Le sceau se vérifie avant toute comparaison avec une vente déjà reçue : un envoi qui ne vient pas de
		// l'appareil ne doit ni obtenir la vente d'un autre, ni lever d'alerte en son nom
		if(hash_equals(MarketDeviceLib::seal($secret, $content), $e['marketSeal']) === FALSE) {
			return self::setAsideFromMarket($eMarketDevice, $e, $content, $eUser, MarketDeviceSetAside::SEAL_INVALID);
		}

		// Lue hors transaction, pour voir toute vente déjà validée par un autre envoi. Le renvoi d'une vente reçue
		// la rend avant que l'état du service ou du marché soit jugé : elle a été reçue quand il le permettait
		$eSaleSent = self::getByMarketSequence($eMarketDevice, $e['marketSequence']);

		if($eSaleSent->notEmpty()) {
			return self::replayFromMarket($eMarketDevice, $eSaleSent, $e, $content, $eUser);
		}

		return $next($eMarketDevice, $content, $eMarketDeviceDraftSent['draft']);

	}

	/**
	 * La vente d'un envoi qui a passé checkFromMarketDevice(), créée, mise de côté ou refusée (createFromMarket()).
	 */
	private static function createFromMarketDevice(Sale $eSaleMarket, MarketDevice $eMarketDevice, Sale $e, array $content, ?int $draft, \user\User $eUser, bool $acceptWallet, bool $returning, ?string $unsealedKey = NULL): Sale {

		// La vente que le téléphone avait déclarée sans sceau ne compte qu'une fois : déjà ajoutée ou laissée hors du marché,
		// sa déclaration fait mettre de côté la vente reçue. En attente, elle suit la vente, reçue ou mise de côté, et se
		// rejuge sous son verrou (MarketDeviceSetAsideLib::create(), MarketDeviceSetAsideLib::resumeDeclared())
		$eMarketDeviceSetAsideDeclared = self::getDeclaredFromMarket($eSaleMarket, $unsealedKey, $eUser);

		if($eMarketDeviceSetAsideDeclared->notEmpty()) {

			if($eMarketDeviceSetAsideDeclared->isWaiting() === FALSE) {
				return self::setAsideFromMarket($eMarketDevice, $e, $content, $eUser, MarketDeviceSetAside::UNSEALED_DONE);
			}

			$e['eMarketDeviceSetAsideDeclared'] = $eMarketDeviceSetAsideDeclared;

		}

		// Avant toute autre mise de côté : une vente de l'API réglée par la cagnotte ne doit jamais devenir reprenable
		if(
			$acceptWallet === FALSE and
			self::hasMarketDeviceWallet($content, self::getMethodsForMarketDevice($eSaleMarket, $content))
		) {
			return self::setAsideFromMarket($eMarketDevice, $e, $content, $eUser, MarketDeviceSetAside::WALLET_REFUSED);
		}

		// Lus avant la transaction, le service rendu et le marché fini se rejugent sous verrou, dans
		// MarketDeviceSetAsideLib::create() comme ci-dessous
		if(
			$eMarketDevice->isOpen() === FALSE or
			$eMarketDevice->acceptSetAside()
		) {
			return self::setAsideFromMarket($eMarketDevice, $e, $content, $eUser);
		}

		if($eMarketDevice->acceptSend() === FALSE) {
			Sale::fail('canNotSell');
			return new Sale();
		}

		// Un numéro déjà mis de côté ne devient pas une vente sur le marché qui vend de nouveau : l'encaissement
		// serait à la fois hors des totaux et dedans
		$eSaleSetAside = self::replaySetAsideFromMarket($eMarketDevice, $e);

		if($eSaleSetAside->notEmpty()) {
			return $eSaleSetAside;
		}

		// Tout ce qui se juge sans verrou se juge ici, avant la transaction : create() prend la ligne de configuration
		// de la structure dès son entrée et la garde jusqu'à la validation, que chaque vente et chaque facture attendent
		$cItemParent = self::getItemsForMarketDevice($eSaleMarket, $content);

		if($cItemParent->count() !== count($content['items'])) {
			return self::setAsideFromMarket($eMarketDevice, $e, $content, $eUser, MarketDeviceSetAside::ITEM_UNKNOWN);
		}

		$cMethod = self::getMethodsForMarketDevice($eSaleMarket, $content);

		if($cMethod->count() !== count(array_unique(array_column($content['payments'], 'method')))) {
			return self::setAsideFromMarket($eMarketDevice, $e, $content, $eUser, MarketDeviceSetAside::METHOD_DELETED);
		}

		if(self::buildMarketDeviceCustomer($e, $content) === FALSE) {
			return new Sale();
		}

		$cItem = self::buildFromMarketDevice($e, $content, $cItemParent);
		$cPayment = self::buildPaymentsFromMarketDevice($e, $content, $cMethod);

		if(
			$cItem->empty() or
			$cPayment->empty()
		) {
			return new Sale();
		}

		// Le calcul du serveur se compare à celui de l'appareil dès qu'il se fait sans écrire : la valeur que chaque
		// ligne déduit, un arrondi que la structure n'a pas activé, et les signes que porte la vente
		if(
			(
				self::acceptMarketDeviceSigns($content) === FALSE and
				self::acceptMarketDeviceChargedExcess($content, $cMethod) === FALSE
			) or
			self::acceptMarketDeviceItems($cItem, $content) === FALSE or
			($content['round'] and $e['structure']->conf(Configuration::class)->acceptRound() === FALSE)
		) {
			return self::setAsideFromMarket($eMarketDevice, $e, $content, $eUser, MarketDeviceSetAside::MISMATCH);
		}

		// La vente en cours d'où sort la vente a été enregistrée depuis le panneau de clôture : elle est déjà dans les
		// totaux, et sa carte avec elle, que SumUp n'a pas à rejuger. La transaction le relit sous le verrou du poste
		if(
			$draft !== NULL and
			MarketDeviceDraftLib::isRecorded($eMarketDevice, $draft)
		) {
			Sale::fail('market.draftRecorded');
			return new Sale();
		}

		// La vente en cours d'où sort la vente est partie sur un autre appareil, qui la termine : reçue ici, elle serait
		// encaissée deux fois. La transaction le relit sous le verrou du poste
		if(
			$draft !== NULL and
			MarketDeviceDraftLib::isTaken($eMarketDevice, $draft)
		) {
			Sale::fail('market.draftTaken');
			return new Sale();
		}

		// Une vente recréée par une correction n'entre qu'après son avoir, que la file a envoyé avant elle : sans lui, le
		// marché compterait la vente corrigée et sa remplaçante
		if(
			MarketDeviceLib::isReplacement($content) and
			self::hasMarketDeviceCreditNote($eMarketDevice, $content) === FALSE
		) {
			return self::setAsideFromMarket($eMarketDevice, $e, $content, $eUser, MarketDeviceSetAside::CORRECTION_REFUSED);
		}

		// La cagnotte se juge sans verrou avant les cartes qui appellent SumUp, puis de nouveau sous le verrou de la fiche
		// dans la transaction (payFromMarketDevice())
		if(self::acceptMarketDeviceWallet($e, $content, $cMethod) === FALSE) {
			return self::setAsideFromMarket($eMarketDevice, $e, $content, $eUser, MarketDeviceSetAside::WALLET_REFUSED);
		}

		// Les cartes passées au TPE se jugent en dernier avant la transaction : c'est le seul jugement qui appelle SumUp,
		// et une vente que le serveur refuse déjà ne doit rien lui demander
		$settled = self::settleMarketDeviceCheckouts($eMarketDevice, $content, $cMethod, $returning);

		if($settled === NULL) {
			Sale::fail('market.checkout');
			return new Sale();
		}

		[$verdict, $cards] = $settled;

		// `successful` n'a pas de branche : les cartes sont passées et libres, la vente continue vers la transaction
		switch($verdict) {

			case 'foreign' :
				return self::setAsideFromMarket($eMarketDevice, $e, $content, $eUser, MarketDeviceSetAside::MISMATCH);

			case 'unpaid' :
				return self::setAsideFromMarket($eMarketDevice, $e, $content, $eUser, MarketDeviceSetAside::CARD_UNPAID);

			// La vente ne retient plus le poste, et le gérant l'ajoute au marché quand SumUp rend la carte
			case 'unreadable' :
				return self::setAsideFromMarket($eMarketDevice, $e, $content, $eUser, MarketDeviceSetAside::CARD_UNREADABLE);

			case 'waiting' :
				MarketDevice::fail('chargeWaiting');
				return new Sale();

			case 'taken' :
				Sale::fail('market.checkoutTaken');
				return new Sale();

		}

		// Le jour de la vente, et non celui de l'envoi : une vente du jour du marché arrivée le lendemain se règle
		// encore le jour du marché, une vente de nuit le jour où elle a eu lieu. `soldAt` n'est pas l'heure crue de
		// l'appareil : antérieure au jour du marché ou postérieure à l'arrivée, elle y est remplacée par l'heure
		// d'arrivée, et le règlement est alors daté du jour d'arrivée
		$paidAt = substr($e['soldAt'], 0, 10);

		$e['createdBy'] = $eUser;

		$saleOrigin = MarketDeviceLib::isCorrection($content) ? self::getMarketDeviceCorrectionOrigin($eMarketDevice, $content) : NULL;

		// La vente, ses lignes, ses règlements, son passage à livrée et l'avancée de l'appareil tiennent ensemble ou
		// pas du tout : une vente créée sans que l'appareil avance fausserait la séquence attendue des suivantes, et
		// une vente sans ses lignes n'est pas celle que l'appareil a scellée
		Sale::model()->beginTransaction();

		$reasonSetAside = NULL;
		$checkoutTaken = FALSE;
		$draftRecorded = FALSE;
		$draftTaken = FALSE;
		$eMarketDeviceLocked = new MarketDevice();
		$eSaleMarketLocked = new Sale();

		try {

			// Rien n'est écrit, il n'y a que le verrou de l'origine à rendre, et le refus se garde hors de cette
			// transaction : commit() la referme sans défaire celle d'un appelant, ce que rollBack() ferait
			if(
				MarketDeviceLib::isCorrection($content) and
				self::prepareMarketDeviceCorrection($e, $content, $saleOrigin) === FALSE
			) {

				Sale::model()->commit();

				return self::setAsideFromMarket($eMarketDevice, $e, $content, $eUser, MarketDeviceSetAside::CORRECTION_REFUSED);

			}

			SaleLib::create($e, $eUser);

			if($e->exists()) {

				self::traceMarketDeviceCustomer($e, $eUser);

				// Les lignes s'écrivent avant les verrous : un encaissement en ligne écrit les siennes avant de prendre
				// le marché, et un envoi qui tiendrait le marché en écrivant les siennes croiserait ses verrous. Une
				// vente ne se sécurise qu'à son paiement, aucune signature ne se pose donc ici
				ItemLib::createCollection($e, $cItem);

				// L'arrondi reprend la remise et rend l'écart, qui se règle par les montants que l'appareil a posés
				if($content['round']) {
					SaleLib::round($e, fillMethod: FALSE);
				}

				// Les lignes et le total sont écrits : la vente se compare à celle que l'appareil a scellée avant de
				// prendre le moindre verrou, et une vente refusée ne laisse aucune signature à défaire
				if(self::acceptMarketDeviceSale($e, $content['items'], self::getMarketDeviceTotal($content)) === FALSE) {
					$reasonSetAside = MarketDeviceSetAside::MISMATCH;
				} else {

					// Le service et le marché se jugent sur les lignes que rendent les lectures verrouillantes, les seules
					// qui datent d'après l'attente : un rendu ou une clôture a pu être validé depuis la lecture d'avant la
					// transaction. Les verrous viennent après l'insertion, l'appareil puis le marché :
					// MarketLib::close() verrouille les ventes du marché avant d'écrire le marché, et l'un attend toujours
					// l'autre sans se croiser. Ils précèdent la première signature, que pose le paiement : un encaissement
					// en ligne tient le marché quand il signe (MarketLib::updateSaleMarket()), et un envoi qui signerait
					// avant de prendre le marché croiserait ses verrous
					$eMarketDeviceLocked = MarketDeviceLib::lock($eMarketDevice);

					$eSaleMarketLocked = Sale::model()
						->select(['profile', 'preparationStatus', 'closed', 'invoice'])
						->whereId($eSaleMarket['id'])
						->getForUpdate();

					// La vente en cours d'où sort la vente a été enregistrée depuis le panneau de clôture pendant que le
					// poste se taisait : elle est déjà dans les totaux, quel que soit le moyen par lequel la tablette
					// l'a ensuite encaissée. Lue sous le verrou du poste, que l'enregistrement prend aussi
					// (MarketDeviceDraftLib::lockForRecording())
					if(
						$draft !== NULL and
						MarketDeviceDraftLib::isRecorded($eMarketDevice, $draft)
					) {
						$draftRecorded = TRUE;
					} else if(
						// Partie sur un autre appareil pendant que le poste se taisait : le transfert prend aussi le verrou
						// du poste qui donne (MarketDeviceDraftLib::lockMarketDevices())
						$draft !== NULL and
						MarketDeviceDraftLib::isTaken($eMarketDevice, $draft)
					) {
						$draftTaken = TRUE;
					} else if(
						$eMarketDeviceLocked->isOpen() and
						$eSaleMarketLocked->isMarketSelling()
					) {

						if(MarketDeviceLib::isCanceled($content)) {

							self::cancelFromMarketDevice($e, $cPayment, $eUser);

							MarketDeviceLib::receive($eMarketDevice, $e, $draft);

						} else {

							$verdictCheckout = self::payFromMarketDevice($e, $eMarketDevice, $content, $cPayment, $cards, $paidAt);

							if($verdictCheckout === NULL) {

								$e['preparationStatus'] = Sale::DELIVERED;
								SaleLib::update($e, ['preparationStatus'], $eUser);

								MarketDeviceLib::receive($eMarketDevice, $e, $draft);

							} else if($verdictCheckout === 'taken') {
								$checkoutTaken = TRUE;
							} else {
								// Une carte qui ne paie pas sous verrou rend l'écart de la vente scellée : seuls la cagnotte
								// et le recrédit d'un avoir ont un motif à eux
								$reasonSetAside = match($verdictCheckout) {
									'wallet' => MarketDeviceSetAside::WALLET_REFUSED,
									'correction' => MarketDeviceSetAside::CORRECTION_REFUSED,
									default => MarketDeviceSetAside::MISMATCH,
								};
							}

						}

						// La vente est reçue : sa déclaration la suit, ou, ajoutée ou laissée hors du marché pendant l'envoi,
						// fait mettre la vente de côté
						if(
							$reasonSetAside === NULL and
							$checkoutTaken === FALSE and
							$eMarketDeviceSetAsideDeclared->notEmpty() and
							MarketDeviceSetAsideLib::resumeDeclared($eMarketDeviceSetAsideDeclared, $e, $eUser) === FALSE
						) {
							$reasonSetAside = MarketDeviceSetAside::UNSEALED_DONE;
						}

					}

				}

				// Calcul du serveur qui ne rend pas celui de l'appareil, carte déjà comptée, vente en cours enregistrée ou
				// partie ailleurs, ou rendu ou clôture validés
				// pendant l'envoi : la vente ne survit pas, son numéro de document non plus, et l'appareil n'a pas été
				// touché. Le refus se rend après la transaction, en mise de côté ou en fail, d'où un rollBack() sans
				// exception derrière. Le motif se lit en premier : une vente refusée avant les verrous n'a ni service ni
				// marché à juger
				if(
					$reasonSetAside !== NULL or
					$checkoutTaken or
					$draftRecorded or
					$draftTaken or
					$eMarketDeviceLocked->isOpen() === FALSE or
					$eSaleMarketLocked->isMarketSelling() === FALSE
				) {
					Sale::model()->rollBack();
				}

			}

			// Sans effet après un doublon ou un refus : le rollBack() a déjà vidé la pile, cette transaction comprise
			Sale::model()->commit();

		} catch(\Throwable $exception) {

			Sale::model()->rollBack();

			throw $exception;

		}

		if($reasonSetAside !== NULL) {
			return self::setAsideFromMarket($eMarketDevice, $e, $content, $eUser, $reasonSetAside);
		}

		if($checkoutTaken) {
			Sale::fail('market.checkoutTaken');
			return new Sale();
		}

		if($draftRecorded) {
			Sale::fail('market.draftRecorded');
			return new Sale();
		}

		if($draftTaken) {
			Sale::fail('market.draftTaken');
			return new Sale();
		}

		if($eSaleMarketLocked->notEmpty()) {

			if(
				$eMarketDeviceLocked->isOpen() and
				$eSaleMarketLocked->isMarketSelling()
			) {

				// Dans la transaction d'un appelant, le recalcul lirait sa vue : c'est à lui de synchroniser après la sienne
				if(Sale::model()->inTransaction() === FALSE) {
					self::synchronizeSaleMarket($eSaleMarket);
				}

				$e['replayed'] = FALSE;
				return $e;

			}

			if(
				$eMarketDeviceLocked->isOpen() === FALSE or
				$eSaleMarketLocked->isMarketOver()
			) {
				return self::setAsideFromMarket($eMarketDevice, $e, $content, $eUser);
			}

			Sale::fail('canNotSell');
			return new Sale();

		}

		// L'autre envoi a gagné entre la lecture et l'insertion, et la pile vidée par create() laisse cette relecture
		// hors transaction, où elle voit la vente validée du gagnant. Rien à relire veut dire que l'insertion a échoué
		// pour une autre raison : le refus le dit, sans quoi l'appareil prendrait sa vente pour reçue et la retirerait
		// de sa file
		$eSaleSent = self::getByMarketSequence($eMarketDevice, $e['marketSequence']);

		if($eSaleSent->empty()) {
			Sale::fail('market.create');
			return new Sale();
		}

		return self::replayFromMarket($eMarketDevice, $eSaleSent, $e, $content, $eUser);

	}

	/**
	 * Met en paiement différé une vente que l'appareil n'a pas encaissée, envoyée sur le moment par le vendeur, hors
	 * de sa file : la vente naît sur le marché, puis en sort comme le fait le geste en ligne (dissociateMarketSale()),
	 * livrée, sans règlement, au nom de son client. Elle ne porte ni service, ni numéro, ni sceau : elle n'est pas
	 * une vente de la file de l'appareil, et une signature ne doit pas lui prêter une séquence qu'elle n'a pas.
	 *
	 * Rien n'est mis de côté : un envoi refusé reste sur l'appareil, où le vendeur l'encaisse autrement ou le
	 * renvoie. Le client se juge sans tolérance, au contraire d'une vente encaissée : un client que la structure ne
	 * reconnait pas, inactif, absorbé, collectif ou d'une autre structure, est refusé sous le même message. La vente
	 * reste en particulier, taxes incluses, et son total écrit doit rendre celui que le vendeur a vu.
	 *
	 * L'envoi porte une clé facultative (`notPaidKey`, MarketDeviceNotPaidLib), tirée par l'appareil : le même envoi
	 * renvoyé sous la même clé rend la vente du premier, marquée `replayed`, sans rien écrire, même si le service a
	 * été rendu, le marché clôturé ou le client désactivé depuis ; la même clé sous un autre contenu, une autre
	 * personne ou une autre structure est refusée (`keyConflict`). Sans clé, le même envoi renvoyé crée une seconde
	 * vente. Un refus est posé en fail et rend une vente vide.
	 */
	public static function createNotPaidFromMarketDevice(Sale $eSaleMarket, mixed $input, \user\User $eUser): Sale {

		$eSaleMarket->expects(['id', 'structure', 'profile', 'deliveredAt', 'preparationStatus', 'closed', 'invoice']);

		// Comme l'envoi encaissé (sendFromMarketDevice()) : un corps qui n'est pas un objet json n'a pas de clé
		if(is_array($input) === FALSE) {
			MarketDevice::fail('key.required');
			return new Sale();
		}

		if($eSaleMarket->isMarket() === FALSE) {
			Sale::fail('canNotSell');
			return new Sale();
		}

		if($eSaleMarket->acceptWrite() === FALSE) {
			Sale::fail('market.write');
			return new Sale();
		}

		$eMarketDeviceSent = new MarketDevice([
			'structure' => $eSaleMarket['structure'],
			'market' => $eSaleMarket,
		]);

		$lMarketDevice = new \PropertyList('create');
		$eMarketDeviceSent->build(['key'], $input, $lMarketDevice);

		if($lMarketDevice->getInvalid() !== []) {
			return new Sale();
		}

		$content = MarketDeviceLib::buildNotPaidContent($eMarketDeviceSent, $input);

		if($content === []) {
			return new Sale();
		}

		$eMarketDeviceNotPaid = new MarketDeviceNotPaid();

		// Une clé posée à null est refusée et non lue comme absente : l'appareil qui l'envoie croit son renvoi protégé
		if(array_key_exists('notPaidKey', $input)) {

			$eMarketDeviceNotPaid->merge([
				'structure' => $eSaleMarket['structure'],
				'sha256' => MarketDeviceNotPaidLib::getSha256($eSaleMarket, $content),
				'user' => $eUser,
			]);

			$lKey = new \PropertyList('create');
			$eMarketDeviceNotPaid->build(['key'], ['key' => $input['notPaidKey']], $lKey);

			if($lKey->getInvalid() !== []) {
				return new Sale();
			}

		}

		// Sortie du marché, la vente passe à livrée et se signe : sign() se connecte sous la transaction, où la base
		// de la structure ne se migre pas
		\structure\StructureLib::connectDatabase($eSaleMarket['structure']);

		// La vente, ses lignes et sa sortie du marché tiennent ensemble : une vente restée sur le marché sans
		// règlement fausserait sa clôture
		Sale::model()->beginTransaction();

		$refusal = NULL;
		$dissociated = FALSE;
		$duplicate = FALSE;

		try {

			// En première instruction, la ligne de configuration de la structure, que la création de toute vente met à
			// jour pour son numéro de document (ConfigurationLib::getNextDocumentSales()) : un renvoi attend ici la fin
			// d'un premier envoi en cours. Ce verrou fige l'instantané de la transaction, d'où la lecture verrouillante
			// de la clé qui suit, qui voit la vente du premier une fois validée. Le service, le marché et le client se
			// jugent ensuite, sous ce verrou : un refus prouve qu'aucun envoi de la même clé arrivé avant n'a écrit
			try {
				Configuration::model()
					->select('id')
					->whereStructure($eSaleMarket['structure'])
					->getForUpdate();
			} catch(\DeadLockException | \QueryDatabaseException | \PDOException $exception) {

				// Un interblocage a fait défaire la transaction par MySQL et remonte à writeOrRetry(), qui le rend en
				// 409 ; une attente dépassée ne défait que l'instruction, et la transaction vide reste à valider
				if(
					self::isLockFailure($exception) === FALSE or
					$exception instanceof \DeadLockException or
					($exception instanceof \PDOException and $exception->errorInfo[1] === self::DEADLOCK)
				) {
					throw $exception;
				}

				Sale::model()->commit();
				Sale::fail('market.createOnline');
				return new Sale();

			}

			// Rien n'est écrit avant l'insertion de la vente : chaque sortie qui précède valide la transaction vide, ce
			// qui rend le verrou sans défaire la transaction d'un appelant, qu'un rollBack() viderait avec elle
			if($eMarketDeviceNotPaid->notEmpty()) {

				$eMarketDeviceNotPaidSent = MarketDeviceNotPaidLib::getByKeyForUpdate($eMarketDeviceNotPaid['key']);

				if($eMarketDeviceNotPaidSent->notEmpty()) {
					Sale::model()->commit();
					return self::replayNotPaidFromMarketDevice($eMarketDeviceNotPaidSent, $eMarketDeviceNotPaid);
				}

			}

			$cItem = new \Collection();
			$eMarketDevice = new MarketDevice();

			$e = self::buildNotPaidFromMarketDevice($eSaleMarket, $content, $eUser, $eMarketDevice, $cItem);

			if($e->empty()) {
				Sale::model()->commit();
				return new Sale();
			}

			SaleLib::create($e, $eUser);

			if($e->exists()) {

				// Une vente reçue d'un appareil porte le total que l'appareil a calculé, arrondi ou non selon ce qu'il
				// envoie (`round`), que le serveur compare sans le retoucher
				ItemLib::createCollection($e, $cItem, round: FALSE);

				if($content['round']) {
					SaleLib::round($e, fillMethod: FALSE);
				}

				if(self::acceptMarketDeviceSale($e, $content['items'], $content['total']) === FALSE) {
					$refusal = 'Sale::market.notPaidMismatch';
				} else {

					// Dans l'ordre de la réception d'une vente (createFromMarket()), après l'insertion : l'appareil
					// puis le marché, rejugés sur les lignes que rendent les lectures verrouillantes
					$eMarketDeviceLocked = MarketDeviceLib::lock($eMarketDevice);

					$eSaleMarketLocked = Sale::model()
						->select(['profile', 'preparationStatus', 'closed', 'invoice'])
						->whereId($eSaleMarket['id'])
						->getForUpdate();

					if($eMarketDeviceLocked->isOpen() === FALSE) {
						$refusal = 'MarketDevice::key.returned';
					} else if($eSaleMarketLocked->isMarketSelling() === FALSE) {
						$refusal = 'Sale::canNotSell';
					} else {

						// La clé se pose avant la sortie du marché, qui signe la vente : un doublon tombe avant toute
						// signature. L'insertion est la vérification, l'index unique jugeant sur la dernière version
						// validée, là qu'une relecture simple rendrait l'instantané de la transaction
						if($eMarketDeviceNotPaid->notEmpty()) {

							$eMarketDeviceNotPaid['sale'] = $e;

							try {
								MarketDeviceNotPaidLib::create($eMarketDeviceNotPaid);
							} catch(\DuplicateException) {
								$duplicate = TRUE;
							}

						}

						if($duplicate === FALSE) {
							$dissociated = self::dissociateMarketSale(SaleLib::getById($e['id']), $eUser);
						}

					}

				}

				// La vente refusée, ou restée sur le marché, ne survit pas, son numéro de document non plus. Le refus
				// se rend en fail après la transaction, d'où un rollBack() sans exception derrière ; celui de
				// dissociateMarketSale() est posé par elle
				if($dissociated === FALSE) {
					Sale::model()->rollBack();
				}

			} else {
				$refusal = 'Sale::market.createOnline';
			}

			// Sans effet après un refus : le rollBack() a déjà vidé la pile, cette transaction comprise
			Sale::model()->commit();

		} catch(\Throwable $exception) {

			Sale::model()->rollBack();

			throw $exception;

		}

		if($refusal !== NULL) {
			\Fail::log('selling\\'.$refusal);
			return new Sale();
		}

		// Un envoi de la même clé a été validé entre la lecture de la clé et l'insertion, ce que le verrou de la
		// configuration ne range pas quand il vient d'une autre structure. La pile vidée laisse cette relecture hors
		// transaction, où elle voit la ligne validée. Rien à relire veut dire que l'insertion a échoué pour une
		// autre raison, et l'envoi se renvoie tel quel
		if($duplicate) {

			$eMarketDeviceNotPaidSent = MarketDeviceNotPaidLib::getByKey($eMarketDeviceNotPaid['key']);

			if($eMarketDeviceNotPaidSent->empty()) {
				Sale::fail('market.createOnline');
				return new Sale();
			}

			return self::replayNotPaidFromMarketDevice($eMarketDeviceNotPaidSent, $eMarketDeviceNotPaid);

		}

		if($dissociated === FALSE) {
			return new Sale();
		}

		$eSale = SaleLib::getById($e['id']);
		$eSale['replayed'] = FALSE;
		$eSale['notPaidKey'] = $eMarketDeviceNotPaid->empty() ? NULL : $eMarketDeviceNotPaid['key'];

		return $eSale;

	}

	/**
	 * La vente d'un envoi déjà reçu sous la même clé, rendue sans rien écrire, ou le refus d'une clé déjà posée par
	 * un autre envoi. Une vente différée ne se supprime pas, elle s'annule : la vente est rendue telle qu'elle est,
	 * annulée comprise, par sa seule référence, que le premier envoi a rendue aussi.
	 */
	private static function replayNotPaidFromMarketDevice(MarketDeviceNotPaid $eMarketDeviceNotPaidSent, MarketDeviceNotPaid $eMarketDeviceNotPaid): Sale {

		if(MarketDeviceNotPaidLib::isReplay($eMarketDeviceNotPaidSent, $eMarketDeviceNotPaid['structure'], $eMarketDeviceNotPaid['user'], $eMarketDeviceNotPaid['sha256']) === FALSE) {
			MarketDeviceNotPaid::fail('keyConflict');
			return new Sale();
		}

		$eSale = new Sale(['id' => $eMarketDeviceNotPaidSent['sale']['id']]);
		$eSale['replayed'] = TRUE;
		$eSale['notPaidKey'] = $eMarketDeviceNotPaidSent['key'];

		return $eSale;

	}

	/**
	 * La vente différée d'un envoi, son service et ses lignes, jugés sous le verrou que prend
	 * createNotPaidFromMarketDevice() : le service du vendeur, ouvert, sur ce marché, le client et les lignes. Un
	 * refus est posé en fail et rend une vente vide.
	 */
	private static function buildNotPaidFromMarketDevice(Sale $eSaleMarket, array $content, \user\User $eUser, MarketDevice &$eMarketDevice, \Collection &$cItem): Sale {

		// Un poste rendu ne crée plus de vente, même différée
		$eMarketDevice = MarketDeviceLib::getByKey($eSaleMarket, $content['key'], $eUser);

		if($eMarketDevice->empty()) {
			MarketDevice::fail('service.required');
			return new Sale();
		}

		$eMarketDevice['market'] = $eSaleMarket;

		if($eMarketDevice->isOpen() === FALSE) {
			MarketDevice::fail('key.returned');
			return new Sale();
		}

		if($eMarketDevice->acceptSend() === FALSE) {
			Sale::fail('canNotSell');
			return new Sale();
		}

		$e = new Sale([
			'customer' => new Customer(),
			'structure' => $eSaleMarket['structure'],
			'profile' => Sale::SALE_MARKET,
			'type' => Customer::PRIVATE,
			'deliveredAt' => $eSaleMarket['deliveredAt'],
			'marketParent' => $eSaleMarket,
			'marketDevice' => new MarketDevice(),
		]);

		$e['taxes'] = $e->getTaxesFromType();

		SaleLib::fillVat($e);

		// L'heure où la vente a été commencée la nomme, bornée à son arrivée faute de paiement qui la borne
		$e['marketReceivedAt'] = \Clock::datetime();

		// Sans service sur la vente, l'étape `required` ne tolère rien : un client absent ou inutilisable est refusé
		$lSale = new \PropertyList('create');
		$e->build(['customer', 'createdAt'], ['customer' => $content['customer'], 'createdAt' => $content['createdAt']], $lSale);

		if($lSale->getInvalid() !== []) {
			return new Sale();
		}

		$cItemParent = self::getItemsForMarketDevice($eSaleMarket, $content);

		if($cItemParent->count() !== count($content['items'])) {
			Sale::fail('market.notPaidMismatch');
			return new Sale();
		}

		$cItem = self::buildFromMarketDevice($e, $content, $cItemParent);

		if($cItem->empty()) {
			return new Sale();
		}

		if(
			self::acceptMarketDeviceItems($cItem, $content) === FALSE or
			($content['round'] and $e['structure']->conf(Configuration::class)->acceptRound() === FALSE)
		) {
			Sale::fail('market.notPaidMismatch');
			return new Sale();
		}

		$e['createdBy'] = $eUser;

		return $e;

	}

	/**
	 * Le client d'une vente d'appareil, jugé par build() comme sur les autres chemins, et que l'étape `required` retire
	 * au lieu de le refuser (Sale::properties()). Il se juge après le sceau, donc jamais sur un corps forgé sans le
	 * secret, et avant les lignes, qui recopient le client de la vente. Sans client, rien ne se construit : l'étape
	 * refuserait le client vide d'une vente qui n'est pas une composition. Un refus est posé en fail.
	 */
	private static function buildMarketDeviceCustomer(Sale $e, array $content): bool {

		if(array_key_exists('customer', $content) === FALSE) {
			return TRUE;
		}

		$lSale = new \PropertyList('create');
		$e->build(['customer'], ['customer' => $content['customer']], $lSale);

		return ($lSale->getInvalid() === []);

	}

	/**
	 * La trace d'un client que la réception a retiré ou remplacé, écrite dans la transaction de la vente pour
	 * disparaître avec elle. Le commentaire ne porte que des ids et un code, jamais un nom : l'id reçu peut désigner
	 * le client d'une autre structure, qui n'est jamais lu.
	 */
	private static function traceMarketDeviceCustomer(Sale $e, \user\User $eUser): void {

		$e->expects(['customerSealed', 'eCustomerKept', 'customerReason']);

		if($e['customerReason'] === NULL) {
			return;
		}

		$comment = 'Customer #'.$e['customerSealed'];

		if($e['eCustomerKept']->notEmpty()) {
			$comment .= ' merged #'.$e['eCustomerKept']['id'];
		}

		// Le saut d'une fusion est déjà écrit : seul un retrait ajoute sa raison
		if($e['customerReason'] !== 'merged') {
			$comment .= ' '.$e['customerReason'];
		}

		$fqn = match($e['customerReason']) {
			'merged' => 'sale-customer-changed',
			'inactive', 'pro', 'collective', 'unknown' => 'sale-customer-dropped',
		};

		HistoryLib::createByElement($e, $fqn, $comment, eUser: $eUser);

	}

	/**
	 * Les articles du marché que désigne le contenu d'une vente d'appareil, par id. Bornés à la structure et au
	 * marché `$eSaleMarket`, celui de l'envoi ou celui que porte la mise de côté reprise, jamais un autre : un
	 * `parent` qui désigne l'article d'un autre marché manque à la collection rendue, que l'appelant compare au
	 * contenu.
	 */
	private static function getItemsForMarketDevice(Sale $eSaleMarket, array $content): \Collection {

		return Item::model()
			->select(Item::getSelection())
			->whereStructure($eSaleMarket['structure'])
			->whereProfile(Item::MARKET)
			->whereSale($eSaleMarket)
			->whereId('IN', array_column($content['items'], 'parent'))
			->getCollection(index: 'id');

	}

	/**
	 * Les moyens de règlement que désigne le contenu d'une vente d'appareil, par id, parmi ceux de la caisse de la
	 * structure du marché (MethodLib::getForMarketDevice()). Un moyen supprimé ou d'une autre structure manque à la
	 * collection rendue.
	 */
	private static function getMethodsForMarketDevice(Sale $eSaleMarket, array $content): \Collection {

		$methods = array_column($content['payments'], 'method');

		return \payment\MethodLib::getForMarketDevice($eSaleMarket['structure'])->find(fn(\payment\Method $eMethod) => in_array($eMethod['id'], $methods, TRUE));

	}

	/**
	 * Les lignes d'une vente envoyée entière, construites comme la route des articles d'une vente de caisse les
	 * construit : l'article du marché donne le nom, la nature et la TVA, la saisie de caisse passe par build(). Les
	 * entiers de la forme scellée reviennent ici aux décimales de leurs colonnes. Une saisie refusée est posée en
	 * fail et rend une collection vide.
	 */
	private static function buildFromMarketDevice(Sale $e, array $content, \Collection $cItemParent): \Collection {

		// Une vente de caisse n'a ni boutique ni créneau, que chaque ligne reprend de sa vente
		$e['shop'] = new \shop\Shop();
		$e['shopDate'] = new \shop\Date();

		// La remise se construit sur une vente neuve, dont les valeurs d'avant sont celles d'une vente sans remise
		$e['discountPercent'] = 0;
		$e['discountValue'] = 0.0;
		$e['priceInitial'] = NULL;

		$lSale = new \PropertyList('create', 'api');

		$e->build(['discountPercent', 'discountValue'], [
			'discountPercent' => $content['discountPercent'],
			'discountValue' => $content['discountValue'] / 100,
		], $lSale);

		$cItem = new \Collection();
		$valid = ($lSale->getInvalid() === []);

		foreach($content['items'] as $item) {

			$eItem = new Item([
				'sale' => $e,
			]);

			$eItem->fillFromSale();
			$eItem->fillFromItem($cItemParent[$item['parent']]);

			$lItem = new \PropertyList('create', 'api');

			$eItem->build(['parent', ...ItemLib::getPropertiesCreateMarketSale('api')], [
				'parent' => $item['parent'],
				'locked' => $item['locked'],
				'number' => $item['number'] / 10000,
				'unitPrice' => $item['unitPrice'] / 10000,
				'unitPriceInitial' => ($item['unitPriceInitial'] === NULL) ? NULL : $item['unitPriceInitial'] / 10000,
				'price' => $item['price'] / 100,
				'packaging' => ($item['packaging'] === NULL) ? NULL : $item['packaging'] / 10000,
			], $lItem);

			$valid = ($valid and $lItem->getInvalid() === []);

			$cItem[] = $eItem;

		}

		return $valid ? $cItem : new \Collection();

	}

	/** Les règlements d'une vente envoyée entière, sur des moyens déjà relus dans ceux de la caisse. */
	private static function buildPaymentsFromMarketDevice(Sale $e, array $content, \Collection $cMethod): \Collection {

		$cPayment = new \Collection();
		$valid = TRUE;

		foreach($content['payments'] as $payment) {

			$ePayment = new \payment\Payment([
				'method' => $cMethod[$payment['method']],
				'status' => \payment\Payment::NOT_PAID,
			]);

			$lPayment = new \PropertyList('create', 'api');

			$ePayment->build(['amountIncludingVat'], [
				'amountIncludingVat' => $payment['amount'] / 100,
			], $lPayment);

			$valid = ($valid and $lPayment->getInvalid() === []);

			$cPayment[] = $ePayment;

		}

		return $valid ? $cPayment : new \Collection();

	}

	/**
	 * Une carte passée au TPE ne paie qu'un règlement par carte SumUp, le moyen que le TPE encaisse. Le moyen se lit
	 * en base : la forme scellée n'en porte que l'id.
	 */
	private static function acceptMarketDeviceCheckout(array $content, int $positionCheckout, \Collection $cMethod): bool {

		return ($cMethod[$content['payments'][$positionCheckout]['method']]['fqn'] === \payment\MethodLib::SUMUP_CARD);

	}

	/**
	 * Juge, avant la transaction qui reçoit ou reprend une vente de poste de caisse, chacune des cartes qu'elle porte.
	 * Rend NULL quand une carte n'est pas sur le moyen du TPE, et sinon le verdict le plus grave
	 * (`\payment\TerminalLib::CARD_VERDICTS`) avec, par id d'envoi, l'entrée que le prestataire rejuge sous verrou
	 * (`\payment\TerminalLib::settleCards()`). C'est le seul jugement qui appelle le prestataire. `$returning` vaut
	 * pour la vente que l'appareil envoie en fermant le poste.
	 */
	private static function settleMarketDeviceCheckouts(MarketDevice $eMarketDevice, array $content, \Collection $cMethod, bool $returning = FALSE): ?array {

		$positions = MarketDeviceLib::getCheckoutPositions($content);
		$cards = [];

		foreach($positions as $position) {

			if(self::acceptMarketDeviceCheckout($content, $position, $cMethod) === FALSE) {
				return NULL;
			}

			$cards[] = [
				'checkout' => $content['payments'][$position]['checkout'],
				'amount' => $content['payments'][$position]['amount'] / 100,
			];

		}

		return \payment\TerminalLib::settleCards($eMarketDevice, $cards, $returning);

	}

	/**
	 * La vente qui porte un règlement en cagnotte garde-t-elle le client scellé, et sa cagnotte est-elle ouverte. La
	 * réception retire sans refus un client devenu inutilisable (`buildMarketDeviceCustomer()`), mais une vente payée
	 * par la cagnotte d'un client ne devient jamais anonyme. Une fiche qui a servi une cagnotte n'est pas absorbable :
	 * aucune fusion ne remplace ce client. La cagnotte se lit ici sans verrou, pour ne rien demander à SumUp sur une
	 * vente refusée d'avance, et se relit sous le verrou de la fiche dans la transaction (payFromMarketDevice()). Une
	 * vente annulée ne débite rien, mais son règlement en cagnotte s'écrit comme les autres et demande la même fiche.
	 * Un avoir recrédite la cagnotte de la vente qu'il corrige, que la transaction juge à part. Une autre vente ne la
	 * recrédite jamais, même à total négatif : une consigne reprise seule se règle en rendant l'argent.
	 */
	private static function acceptMarketDeviceWallet(Sale $e, array $content, \Collection $cMethod): bool {

		if(
			MarketDeviceLib::isCorrection($content) or
			self::hasMarketDeviceWallet($content, $cMethod) === FALSE
		) {
			return TRUE;
		}

		foreach($content['payments'] as $payment) {
			if(
				$cMethod[$payment['method']]['fqn'] === \payment\MethodLib::WALLET and
				$payment['amount'] < 0
			) {
				return FALSE;
			}
		}

		return (
			array_key_exists('customer', $content) and
			$e['customer']->notEmpty() and
			$e['customer']['id'] === $content['customer'] and
			Customer::model()
				->select('wallet')
				->whereId($e['customer'])
				->get()
				->acceptWallet()
		);

	}

	/** La vente d'appareil porte-t-elle un règlement en cagnotte. Publique pour MarketDeviceSetAside::isDeclaredWithWallet(). */
	public static function hasMarketDeviceWallet(array $content, \Collection $cMethod): bool {

		// Un moyen supprimé manque à `$cMethod`, que createFromMarketDevice() lit avant d'en juger
		foreach($content['payments'] as $payment) {
			if(
				$cMethod->offsetExists($payment['method']) and
				$cMethod[$payment['method']]['fqn'] === \payment\MethodLib::WALLET
			) {
				return TRUE;
			}
		}

		return FALSE;

	}

	/**
	 * Le poste `$eMarketDevice` ne peut plus envoyer la vente qu'un envoi libre attend encore, et que la reprise lui
	 * prendrait : elle serait mise de côté à son arrivée, sa carte déjà comptée. Sa file est vide (`pending`), aucune
	 * vente en cours n'est partagée, et un poste encore ouvert n'a rien reçu depuis la mise de côté (`$sequence`) :
	 * celui qui vend encore porte un état que le serveur ne lit pas, la reprise attend qu'il soit rendu (décidé le
	 * 2026-11-07). `$eMarketDevice` porte `structure`, `status`, `sequence` et `pending`. La page des postes s'en sert
	 * pour faire attendre le rattachement, la reprise le juge avant sa transaction puis le rejuge sous le verrou du
	 * poste.
	 */
	public static function isMarketDeviceQueueEmpty(MarketDevice $eMarketDevice, int $sequence): bool {

		return (
			$eMarketDevice['pending'] === 0 and
			($eMarketDevice['status'] === MarketDevice::RETURNED or $eMarketDevice['sequence'] === $sequence) and
			MarketDeviceDraftLib::getOpenByMarketDevice($eMarketDevice)->empty()
		);

	}

	/**
	 * La forme scellée `$content` où chaque carte scellée, clé de `$checkouts`, est remplacée par l'envoi qui lui
	 * correspond, ou NULL quand le remplacement ne désigne pas exactement des cartes du contenu : une carte scellée
	 * absente ou portée deux fois, un envoi de remplacement déjà scellé ou désigné deux fois.
	 */
	private static function substituteMarketDeviceCheckouts(array $content, array $checkouts): ?array {

		$checkoutsSealed = MarketDeviceLib::getCheckouts($content);
		$checkoutsSubstitute = array_values($checkouts);

		if(
			array_filter(array_merge(array_keys($checkouts), $checkoutsSubstitute), fn(mixed $checkout): bool => is_int($checkout) === FALSE) !== [] or
			count(array_unique($checkoutsSubstitute)) !== count($checkoutsSubstitute) or
			array_intersect($checkoutsSubstitute, $checkoutsSealed) !== []
		) {
			return NULL;
		}

		foreach(array_keys($checkouts) as $checkoutSealed) {

			if(count(array_keys($checkoutsSealed, $checkoutSealed, TRUE)) !== 1) {
				return NULL;
			}

		}

		foreach(MarketDeviceLib::getCheckoutPositions($content) as $position) {

			$checkout = $content['payments'][$position]['checkout'];

			if(array_key_exists($checkout, $checkouts)) {
				$content['payments'][$position]['checkout'] = $checkouts[$checkout];
			}

		}

		return $content;

	}

	/**
	 * La fenêtre où l'envoi qui remplace une carte scellée de la mise de côté a pu payer sa vente : après la prise du
	 * service, et avant la première carte que la vente a scellée, un envoi postérieur ayant été passé alors que la
	 * vente se payait déjà par sa carte scellée. Aucune vente voisine ne borne le début : une vente reste ouverte sur
	 * l'appareil pendant qu'il en encaisse d'autres, et le contenu, figé par sa signature à l'envoi, ne peut recevoir
	 * après coup l'heure où elle a commencé (décidé le 2026-11-07). Une vente précédente qui aurait laissé libre sa
	 * propre carte, au même montant, reste donc possible : c'est le gérant qui choisit l'envoi qu'il rattache.
	 *
	 * `$eMarketDevice` porte `structure` et `createdAt`. Rend le début et la fin, en heures du serveur, ou NULL quand la
	 * vente ne scelle aucune carte, ou une carte qui n'est pas un envoi du poste.
	 */
	public static function getMarketDeviceCheckoutWindow(MarketDevice $eMarketDevice, MarketDeviceSetAside $eMarketDeviceSetAside): ?array {

		$eMarketDevice->expects(['structure', 'createdAt']);
		$eMarketDeviceSetAside->expects(['content']);

		$createdBefore = NULL;

		foreach(MarketDeviceLib::getCheckouts($eMarketDeviceSetAside['content']) as $checkout) {

			$card = \payment\TerminalLib::getCard($eMarketDevice, $checkout);

			if($card === NULL) {
				return NULL;
			}

			$createdBefore = min($createdBefore ?? $card['createdAt'], $card['createdAt']);

		}

		if($createdBefore === NULL) {
			return NULL;
		}

		return [$eMarketDevice['createdAt'], $createdBefore];

	}

	/**
	 * Une des cartes `$checkouts` du poste n'est pas identifiée chez le prestataire, qui ne dira jamais ce qu'elle est
	 * devenue. La reprise d'une vente sans réponse de SumUp s'y refuse, et la page des postes ne la propose pas
	 * (MarketDeviceSetAsideLib::applyCheckoutLost()). `$eMarketDevice` porte `structure`.
	 */
	public static function hasCheckoutWithoutTransaction(MarketDevice $eMarketDevice, array $checkouts): bool {

		foreach($checkouts as $checkout) {

			$card = \payment\TerminalLib::getCard($eMarketDevice, $checkout);

			if(
				$card !== NULL and
				$card['identified'] === FALSE
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * La vente qui compte déjà une des cartes `$checkouts` du poste, la première dans l'ordre des règlements, avec son
	 * heure, que le refus de la reprise nomme. Vide quand aucune n'est rattachée à une vente, dont une carte prise par
	 * un règlement sans vente.
	 */
	private static function getSaleByCheckouts(MarketDevice $eMarketDevice, array $checkouts): Sale {

		foreach($checkouts as $checkout) {

			$card = \payment\TerminalLib::getCard($eMarketDevice, $checkout);

			if(
				$card !== NULL and
				$card['sale']->notEmpty()
			) {

				return Sale::model()
					->select(['id', 'soldAt'])
					->whereId($card['sale'])
					->whereStructure($eMarketDevice['structure'])
					->get();

			}

		}

		return new Sale();

	}

	/**
	 * Écrit et paie les règlements d'une vente d'appareil reçue ou reprise, sous les verrous que l'appelant tient déjà,
	 * le poste ou la mise de côté, puis le marché. Les cartes passées au TPE se rejugent d'abord ensemble, sous le
	 * verrou de leurs envois (`\payment\TerminalLib::lockCards()`), avec ce que la réception a jugé avant (`$cards`,
	 * settleMarketDeviceCheckouts()). Le règlement de chacune naît payé par sa transaction, puis son envoi se rattache
	 * à la vente. Rend NULL quand tout est écrit, et sinon le verdict le plus grave qui
	 * refuse une carte, `foreign` ou `taken`, sans rien avoir écrit.
	 *
	 * La cagnotte se rejuge ensuite sous le verrou de la fiche du client, après le poste ou la mise de côté puis le
	 * marché, que l'écriture du solde reprend (`\payment\WalletLib::write()`). Son règlement est payé comme les autres,
	 * ce qui débite la cagnotte, sous zéro quand le vendeur l'a choisi. Une cagnotte désactivée depuis rend `wallet`, et
	 * le recrédit d'un avoir sur une cagnotte désactivée depuis rend `correction`, toujours sans rien avoir écrit.
	 */
	private static function payFromMarketDevice(Sale $e, MarketDevice $eMarketDevice, array $content, \Collection $cPayment, array $cards, string $paidAt): ?string {

		$payments = [];

		foreach(MarketDeviceLib::getCheckoutPositions($content) as $position) {
			$payments[$content['payments'][$position]['checkout']] = $cPayment[$position];
		}

		if($payments !== []) {

			$verdict = \payment\TerminalLib::lockCards($eMarketDevice, $cards, $payments, $paidAt);

			if($verdict !== 'successful') {
				return $verdict;
			}

		}

		// L'écriture du solde rouvrirait une cagnotte que la structure a fermée depuis le choix du vendeur, ou depuis la
		// vente que l'avoir corrige
		if(
			$cPayment->find(fn(\payment\Payment $ePayment) => $ePayment['method']['fqn'] === \payment\MethodLib::WALLET)->notEmpty() and
			\payment\WalletLib::isEnabledForUpdate($e['customer']) === FALSE
		) {
			return MarketDeviceLib::isCorrection($content) ? 'correction' : 'wallet';
		}

		foreach($cPayment as $ePayment) {
			\payment\PaymentTransactionLib::createForTransaction($e, $ePayment);
		}

		// Payés avant le passage à livrée : la signature de ce passage porte alors les règlements avec leur date
		\payment\PaymentMarketLib::pay($e, $paidAt);

		if($payments !== []) {
			\payment\TerminalLib::attachCards($eMarketDevice, $e, $payments, $cards);
		}

		return NULL;

	}

	/**
	 * Écrit les règlements d'une vente annulée sur le poste de caisse, reçue ou reprise, sous les verrous que
	 * l'appelant tient déjà, puis la passe annulée. Les règlements restent à payer : une vente annulée n'entre ni
	 * dans les totaux du marché ni dans le pointage, et son ticket ne se ferme jamais. Elle passe annulée après sa
	 * création, comme une vente annulée en ligne, pour que la mise à jour en joue les suites (SaleLib::update()).
	 */
	private static function cancelFromMarketDevice(Sale $e, \Collection $cPayment, \user\User $eUser): void {

		foreach($cPayment as $ePayment) {
			\payment\PaymentTransactionLib::createForTransaction($e, $ePayment);
		}

		$e['preparationStatus'] = Sale::CANCELED;
		SaleLib::update($e, ['preparationStatus'], $eUser);

	}

	/**
	 * Le total en centimes auquel se compare la vente écrite : celui que soldent ses règlements, ou NULL pour une
	 * vente annulée, que rien ne solde. Publique pour MarketDeviceSetAside::isDeclaredTotalMismatch().
	 */
	public static function getMarketDeviceTotal(array $content): ?int {

		if(MarketDeviceLib::isCanceled($content)) {
			return NULL;
		}

		return array_sum(array_column($content['payments'], 'amount'));

	}

	/**
	 * Les signes séparent les deux sortes de vente scellée sans rien lire d'autre que le contenu : un avoir rend ce que
	 * la vente a pris, ses quantités et ses règlements sont négatifs pour un total négatif. Une autre vente n'a jamais de
	 * quantité négative, et ses règlements prennent tous le signe de leur total : une consigne reprise seule fait une
	 * vente à total négatif, que l'appareil règle en rendant l'argent. Le prix unitaire n'y entre pas : il est négatif
	 * sur un article qui rend de l'argent, et l'avoir le recopie tel quel. Le montant d'une ligne non plus, dont le
	 * signe suit la quantité et le prix unitaire, chaque appelant recalculant la ligne (acceptMarketDeviceItems()). Le 0
	 * n'est d'aucun côté : le poste admet une ligne offerte, et refuser son miroir laisserait l'origine comptée, argent
	 * rendu. Publique pour MarketDeviceSetAside::isNegativeUnitPriceMismatch(), qui reconnait les ventes qu'une règle
	 * plus ancienne mettait de côté et que celle-ci accepte.
	 */
	public static function acceptMarketDeviceSigns(array $content): bool {

		$numbers = array_column($content['items'], 'number');
		$amounts = array_column($content['payments'], 'amount');

		if(MarketDeviceLib::isCorrection($content)) {

			return (
				array_sum($amounts) < 0 and
				array_filter([...$numbers, ...$amounts], fn(int $value): bool => $value > 0) === []
			);

		}

		if(array_sum($amounts) < 0) {
			$amounts = array_map(fn(int $value): int => -$value, $amounts);
		}

		return (array_filter([...$numbers, ...$amounts], fn(int $value): bool => $value < 0) === []);

	}

	/**
	 * La seule vente scellée dont un règlement va contre le total hors d'un avoir (décidé le 2026-11-19) : ses cartes
	 * payées au TPE ont réglé plus que le total, et les espèces rendent ce trop-payé, sans aller plus loin, comme en
	 * ligne (`\payment\PaymentMarketLib::acceptChargedExcess()`). Les autres moyens n'y sont jamais négatifs, la
	 * cagnotte n'y entre pas, et les quantités restent positives (acceptMarketDeviceSigns()). Le total est la somme des
	 * règlements, que la vente écrite doit rendre (acceptMarketDeviceSale()). Les moyens sont ceux que le contenu
	 * désigne, tous relus avant (getMethodsForMarketDevice()).
	 */
	private static function acceptMarketDeviceChargedExcess(array $content, \Collection $cMethod): bool {

		if(MarketDeviceLib::isCorrection($content)) {
			return FALSE;
		}

		$charged = 0;
		$cash = 0;
		$total = 0;

		foreach($content['payments'] as $payment) {

			$fqn = $cMethod[$payment['method']]['fqn'];

			$total += $payment['amount'];

			if($fqn === \payment\MethodLib::WALLET) {
				return FALSE;
			} else if(array_key_exists('checkout', $payment)) {
				$charged += $payment['amount'];
			} else if($fqn === \payment\MethodLib::CASH) {
				$cash += $payment['amount'];
			} else if($payment['amount'] < 0) {
				return FALSE;
			}

		}

		$excess = $charged - $total;

		return (
			$charged > 0 and
			$excess > 0 and
			$cash >= -$excess and
			array_filter(array_column($content['items'], 'number'), fn(int $value): bool => $value < 0) === []
		);

	}

	/**
	 * La vente qu'un avoir du poste `$eMarketDevice` corrige, par son id, ou NULL : une vente du marché du poste,
	 * encaissée par lui ou par un autre poste, ouvert ou rendu (lot G2i), que son sceau désigne sous le numéro qu'elle a
	 * dans sa propre file. Elle se cherche sans verrou par l'index du marché, qu'un `for-update` verrouillerait en entier,
	 * et avant la transaction de l'avoir : une lecture simple y fixerait la vue de la transaction avant le verrou de
	 * l'origine, et l'avoir ne verrait plus celui qu'un autre poste vient d'écrire pour elle.
	 */
	private static function getMarketDeviceCorrectionOrigin(MarketDevice $eMarketDevice, array $content): ?int {

		$eMarketDevice->expects(['structure', 'market']);

		return Sale::model()
			->whereStructure($eMarketDevice['structure'])
			->whereMarketParent($eMarketDevice['market'])
			->whereMarketSequence($content['corrects']['sequence'])
			->whereMarketSeal($content['corrects']['seal'])
			->getValue('id');

	}

	/**
	 * L'avoir qu'une vente recréée désigne est-il entré dans le marché : une vente du poste `$eMarketDevice` sous ce
	 * numéro et ce sceau, ou l'avoir mis de côté sous ce numéro et ce sceau que le gérant a repris, la reprise
	 * n'écrivant ni numéro ni sceau sur la vente. Un avoir mis de côté qui attend, écarté, ou refusé n'y est pas.
	 */
	private static function hasMarketDeviceCreditNote(MarketDevice $eMarketDevice, array $content): bool {

		$eMarketDevice->expects(['structure', 'market']);

		$received = Sale::model()
			->whereStructure($eMarketDevice['structure'])
			->whereMarketParent($eMarketDevice['market'])
			->whereMarketDevice($eMarketDevice)
			->whereMarketSequence($content['creditNote']['sequence'])
			->whereMarketSeal($content['creditNote']['seal'])
			->exists();

		if($received) {
			return TRUE;
		}

		$secret = MarketDeviceLib::getSecret($eMarketDevice);

		if($secret === NULL) {
			return FALSE;
		}

		$cMarketDeviceSetAside = MarketDeviceSetAside::model()
			->select(['content'])
			->whereMarketDevice($eMarketDevice)
			->whereSequence($content['creditNote']['sequence'])
			->whereStatus(MarketDeviceSetAside::RESUMED)
			->getCollection();

		// Un numéro réutilisé (SEQUENCE_REUSED se reprend) peut porter plusieurs mises de côté : seul le sceau
		// recalculé sur le contenu gardé désigne l'avoir de la vente recréée
		return $cMarketDeviceSetAside->contains(fn(MarketDeviceSetAside $e) => (
			MarketDeviceLib::isCorrection($e['content']) and
			hash_equals(MarketDeviceLib::seal($secret, $e['content']), $content['creditNote']['seal'])
		));

	}

	/**
	 * Tient l'origine `$saleOrigin` d'un avoir sous verrou (getMarketDeviceCorrectionOrigin()), juge l'avoir, et le
	 * rattache à elle s'il est accepté. C'est la première lecture de la transaction, avant que SaleLib::create() prenne
	 * la configuration : la clôture verrouille les ventes du marché, l'origine comprise, avant d'écrire le marché
	 * (lockDraftsForClosing()), et un avoir qui tiendrait le marché avant l'origine croiserait ses verrous.
	 */
	private static function prepareMarketDeviceCorrection(Sale $e, array $content, ?int $saleOrigin): bool {

		$eSaleOrigin = ($saleOrigin === NULL) ? new Sale() : Sale::model()
			->select(Sale::getSelection())
			->whereId($saleOrigin)
			->getForUpdate();

		if(self::acceptMarketDeviceCorrection($e, $eSaleOrigin, $content) === FALSE) {
			return FALSE;
		}

		$e['duplicateOf'] = $eSaleOrigin;

		return TRUE;

	}

	/**
	 * L'avoir est-il l'exact opposé de ce que porte l'origine. La comparaison se fait sur le contenu scellé, jamais sur
	 * la ligne que l'avoir écrirait : une remise en euros ou un arrondi ne se mirent pas, et ils se refusent avant que
	 * le calcul du serveur les fasse tomber sous un autre motif.
	 *
	 * Les avoirs, les lignes et les règlements se lisent sans verrou : tout écrivain d'avoir tient l'origine, et un
	 * `for-update` sur `duplicateOf` poserait un verrou d'intervalle sur l'index, qui interbloquerait des structures sans
	 * rapport.
	 */
	private static function acceptMarketDeviceCorrection(Sale $e, Sale $eSaleOrigin, array $content): bool {

		if(
			$eSaleOrigin->empty() or
			$eSaleOrigin['marketSeal'] !== $content['corrects']['seal'] or
			$eSaleOrigin->acceptMarketCorrect() === FALSE or
			$content['soldAt'] < $eSaleOrigin['marketSoldAt'] or
			$content['discountValue'] !== 0 or
			$content['round'] or
			(float)$content['discountPercent'] !== (float)$eSaleOrigin['discountPercent'] or
			$e['customer']->is($eSaleOrigin['customer']) === FALSE
		) {
			return FALSE;
		}

		// Un échange de la caisse en ligne rend des articles sans être un avoir pour `hasCreditNote()` dès que son total
		// n'est pas négatif
		if(
			SaleLib::hasCreditNote($eSaleOrigin) or
			SaleLib::hasCreditNoteItems($eSaleOrigin)
		) {
			return FALSE;
		}

		$items = [];

		foreach(self::getMarketCorrectItems($eSaleOrigin) as $eItem) {

			$item = MarketDeviceLib::getContentItem($eItem);
			$item['number'] *= -1;
			$item['price'] *= -1;

			$items[] = $item;

		}

		if($items !== $content['items']) {
			return FALSE;
		}

		$payments = [];

		foreach(\payment\PaymentTransactionLib::getAll($eSaleOrigin) as $ePayment) {

			if($ePayment->acceptMarketCorrect() === FALSE) {
				return FALSE;
			}

			$payments[] = [$ePayment['method']['id'], (int)round($ePayment['amountIncludingVat'] * -100)];

		}

		$paymentsSent = array_map(fn(array $payment): array => [$payment['method'], $payment['amount']], $content['payments']);

		sort($payments);
		sort($paymentsSent);

		return ($payments === $paymentsSent);

	}

	/**
	 * La valeur que chaque ligne déduit selon `locked` se recalcule comme à l'écriture (ItemLib::preparePricing())
	 * et doit rendre celle de l'appareil. Une valeur hors des bornes de sa colonne ne la rend pas.
	 */
	private static function acceptMarketDeviceItems(\Collection $cItem, array $content): bool {

		foreach($cItem as $position => $eItem) {

			try {
				ItemLib::preparePricing($eItem);
			} catch(\FailAction) {
				return FALSE;
			}

			if(MarketDeviceLib::getContentItem($eItem) !== $content['items'][$position]) {
				return FALSE;
			}

		}

		return TRUE;

	}

	/**
	 * La vente écrite, relue en base dans la transaction qui l'a écrite, est-elle celle que l'appareil a construite :
	 * les mêmes lignes aux mêmes valeurs, et le total `$total` en centimes, celui que soldent les règlements d'une
	 * vente reçue ou celui que le vendeur a vu sur un paiement différé. Une vente annulée n'a pas de total à
	 * comparer (`NULL`), et seules ses lignes prouvent qu'elle est celle que l'appareil a scellée.
	 */
	private static function acceptMarketDeviceSale(Sale $e, array $items, ?int $total): bool {

		$cItem = Item::model()
			->select(['parent', 'locked', 'number', 'unitPrice', 'unitPriceInitial', 'price', 'packaging'])
			->whereSale($e)
			->whereIngredientOf(NULL)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$itemsWritten = [];

		foreach($cItem as $eItem) {
			$itemsWritten[] = MarketDeviceLib::getContentItem($eItem);
		}

		$priceIncludingVat = Sale::model()
			->whereId($e)
			->getValue('priceIncludingVat');

		return (
			$itemsWritten === $items and
			(
				$total === NULL or
				(int)round($priceIncludingVat * 100) === $total
			)
		);

	}

	/**
	 * Un numéro déjà reçu renvoyé sous le même sceau rend la vente reçue. Sous un autre sceau, vérifié, c'est une
	 * seconde vente sous le même numéro : elle est mise de côté entière, et jamais rendue pour la première.
	 */
	private static function replayFromMarket(MarketDevice $eMarketDevice, Sale $eSaleSent, Sale $e, array $content, \user\User $eUser): Sale {

		if(MarketDeviceLib::replay($eMarketDevice, $eSaleSent, $e['marketSeal'])) {

			$eSaleSent['replayed'] = TRUE;

			return $eSaleSent;

		}

		return self::setAsideFromMarket($eMarketDevice, $e, $content, $eUser, MarketDeviceSetAside::SEQUENCE_REUSED);

	}

	/**
	 * La mise de côté déjà gardée sous le numéro de l'envoi, rendue comme un renvoi (`replayed`) dans une vente qui la
	 * porte, ou une vente vide.
	 */
	private static function replaySetAsideFromMarket(MarketDevice $eMarketDevice, Sale $e): Sale {

		$eMarketDeviceSetAsideSent = MarketDeviceSetAsideLib::getBySequence($eMarketDevice, $e['marketSequence']);

		if($eMarketDeviceSetAsideSent->empty()) {
			return new Sale();
		}

		$eMarketDeviceSetAsideSent['replayed'] = TRUE;

		return new Sale([
			'eMarketDeviceSetAside' => $eMarketDeviceSetAsideSent,
		]);

	}

	/**
	 * La mise de côté d'une vente refusée, une fois passé checkFromMarketDevice() : la mise de côté déjà gardée sous ce
	 * numéro est rendue, sinon la vente se met de côté sous REFUSED.
	 */
	private static function setAsideRefusedFromMarket(MarketDevice $eMarketDevice, Sale $e, array $content, \user\User $eUser): Sale {

		$eSaleSetAside = self::replaySetAsideFromMarket($eMarketDevice, $e);

		if($eSaleSetAside->notEmpty()) {
			return $eSaleSetAside;
		}

		return self::setAsideFromMarket($eMarketDevice, $e, $content, $eUser, MarketDeviceSetAside::REFUSED);

	}

	/**
	 * Met de côté l'envoi d'un appareil qui ne peut pas devenir une vente, sous sa forme scellée, et rend une vente
	 * vide qui porte la ligne gardée, `eMarketDeviceSetAside`. Sans motif, il se fixe sous le verrou de l'appareil
	 * (MarketDeviceSetAsideLib::create()). Au plafond, le refus est posé en fail et la vente rendue est vide.
	 */
	private static function setAsideFromMarket(MarketDevice $eMarketDevice, Sale $e, array $content, \user\User $eUser, ?string $reason = NULL): Sale {

		$eMarketDeviceSetAside = new MarketDeviceSetAside([
			'structure' => $e['structure'],
			'market' => $e['marketParent'],
			'marketDevice' => $eMarketDevice,
			'sequence' => $e['marketSequence'],
			'content' => $content,
			'reason' => $reason,
			'user' => $eUser,
		]);

		MarketDeviceSetAsideLib::create($eMarketDeviceSetAside, $e['eMarketDeviceSetAsideDeclared']);

		if($eMarketDeviceSetAside->exists() === FALSE) {
			return new Sale();
		}

		return new Sale([
			'eMarketDeviceSetAside' => $eMarketDeviceSetAside,
		]);

	}

	/**
	 * Le gérant reprend une vente mise de côté : elle devient une vente du marché qui vend, construite par le chemin
	 * de l'envoi (articles et moyens bornés au marché que porte la mise de côté, lignes construites par build(),
	 * calcul comparé à celui de l'appareil), sans ressaisie. Rend la vente créée, ou une vente vide sur un refus
	 * posé en fail.
	 *
	 * La vente porte le service et l'heure de l'appareil, et pour auteur celui qui a pris le service. Elle ne porte
	 * ni numéro ni sceau : le numéro peut être déjà pris par une vente reçue (SEQUENCE_REUSED), et c'est la mise de
	 * côté, signée, qui garde la preuve de l'envoi. Le service n'avance pas, il a déjà vu ce numéro. Le gérant qui
	 * reprend (`$eUserManager`) est signé dans l'issue de la mise de côté.
	 *
	 * Verrous : la configuration (SaleLib::create()), la vente, ses lignes, le marché, la mise de côté, les articles
	 * du marché (le passage à livrée le recalcule), puis la chaîne. L'état du marché et celui de la mise de côté se
	 * rejugent sous leur verrou, une clôture, une autre reprise ou un écartement ayant pu être validés pendant
	 * l'attente. Une reprise qui remplace une carte (resumeFromMarketWithCheckouts()) verrouille ensuite le poste,
	 * puis les envois par id croissant : la réception verrouille le poste avant le marché, mais les deux chemins
	 * prennent d'abord la configuration dans SaleLib::create(), qui les range l'un derrière l'autre.
	 */
	public static function resumeFromMarket(MarketDeviceSetAside $eMarketDeviceSetAside, \user\User $eUserManager): Sale {

		return self::resume($eMarketDeviceSetAside, [], $eUserManager);

	}

	/**
	 * Reprend une vente mise de côté parce que la carte qu'elle a scellée n'a pas été encaissée (CARD_UNPAID ou
	 * MISMATCH), ou parce que SumUp n'en disait rien (CARD_UNREADABLE), alors que le TPE du même poste a encaissé son
	 * montant sur un autre envoi, que rien ne compte (décidé le 2026-11-07, carte 160 du chantier caisse). `$checkouts`
	 * associe à chaque carte scellée l'envoi qui la remplace. Le remplacement se fait dans une copie en mémoire de la forme scellée : le contenu de la mise de
	 * côté, son empreinte et sa signature ne changent pas, et la vente suit ensuite le chemin de la reprise
	 * (resume()), qui rejuge l'envoi de remplacement comme toute carte reçue.
	 *
	 * Avant la transaction, deux lectures chez SumUp, sans envoi ni annulation. La carte scellée se relit et doit être
	 * dite échouée ou annulée (`\payment\TerminalLib::readSealed()`) : réussie, l'envoi de remplacement
	 * est un second débit à rembourser, une lecture en erreur ne tranche rien, et une carte que SumUp ne retrouve pas se
	 * juge à l'historique du compte. L'envoi de remplacement se
	 * relit comme toute carte reçue (settleMarketDeviceCheckouts()) et ne doit avoir été ni remboursé ni contesté
	 * (acceptTransactionUnrefunded()). Sous verrou, la carte scellée n'a toujours ni vente ni règlement, l'envoi de
	 * remplacement, créé entre la prise du service et la première carte de la vente
	 * (getMarketDeviceCheckoutWindow()), n'a ni vente, ni règlement, ni vérification, et le poste ne peut plus envoyer
	 * la vente que cet envoi attendrait encore (isMarketDeviceQueueEmpty()). La vente reprise porte au journal la mise
	 * de côté et les deux envois. La carte scellée n'est pas touchée : la clôture la relit, ou le gérant la vérifie.
	 */
	public static function resumeFromMarketWithCheckouts(MarketDeviceSetAside $eMarketDeviceSetAside, array $checkouts, \user\User $eUserManager): Sale {

		if($checkouts === []) {
			MarketDeviceSetAside::fail('resume');
			return new Sale();
		}

		return self::resume($eMarketDeviceSetAside, $checkouts, $eUserManager);

	}

	/**
	 * Le gérant rattache la vente mise de côté à l'envoi libre `$checkout` de son poste, qu'il a choisi parmi ceux que
	 * la page des postes lui propose (lot carte-libre, MarketDeviceSetAsideLib::applySubstitutes()). La carte
	 * remplacée se lit dans le contenu scellé, jamais dans ce que la route reçoit, et seule une vente qui ne scelle
	 * qu'une carte se rattache ainsi.
	 */
	public static function resumeFromMarketWithCheckout(MarketDeviceSetAside $eMarketDeviceSetAside, int $checkout, \user\User $eUserManager): Sale {

		$eMarketDeviceSetAside->expects(['id']);

		$eMarketDeviceSetAsideSealed = MarketDeviceSetAside::model()
			->select(['content'])
			->whereId($eMarketDeviceSetAside)
			->get();

		$checkoutsSealed = MarketDeviceLib::getCheckouts($eMarketDeviceSetAsideSealed['content']);

		if(count($checkoutsSealed) !== 1) {
			MarketDeviceSetAside::fail('resume');
			return new Sale();
		}

		return self::resumeFromMarketWithCheckouts($eMarketDeviceSetAside, [$checkoutsSealed[0] => $checkout], $eUserManager);

	}

	/**
	 * Le chemin commun de la reprise, avec ou sans carte remplacée (`$checkouts`, vide pour la reprise du gérant).
	 */
	private static function resume(MarketDeviceSetAside $eMarketDeviceSetAside, array $checkouts, \user\User $eUserManager): Sale {

		$eMarketDeviceSetAside->expects(['id']);

		// La mise de côté, son marché et son service se relisent ici, jamais sur ce que la route a chargé
		$eMarketDeviceSetAside = MarketDeviceSetAside::model()
			->select(MarketDeviceSetAside::getSelection())
			->whereId($eMarketDeviceSetAside)
			->get();

		$eSaleMarket = SaleLib::getById($eMarketDeviceSetAside['market']['id']);

		$eMarketDeviceSetAside['market'] = $eSaleMarket;

		// Une vente déclarée sans poste n'a pas de poste à porter : elle ne compte dans aucun, au nom de qui l'a déclarée
		if($eMarketDeviceSetAside['marketDevice']->empty()) {

			$eMarketDevice = new MarketDevice();
			$eUser = $eMarketDeviceSetAside['user'];

		} else {

			$eMarketDevice = MarketDevice::model()
				->select(MarketDevice::getSelection())
				->whereId($eMarketDeviceSetAside['marketDevice'])
				->get();

			$eMarketDevice['market'] = $eSaleMarket;
			$eUser = $eMarketDevice['user'];

		}

		if($eMarketDeviceSetAside->isWaiting() === FALSE) {
			MarketDeviceSetAside::fail('handled');
			return new Sale();
		}

		if($checkouts === []) {
			$accepted = $eMarketDeviceSetAside->acceptResume();
		} else {
			$accepted = $eMarketDeviceSetAside->acceptResumeWithCheckouts();
		}

		// Une mise de côté d'avant le lot L2b ne garde que l'en-tête de la vente, sans rien à reprendre. Un contenu qui
		// ne rend plus son empreinte a été retouché hors du Lib : ce n'est plus la vente que l'appareil a envoyée
		if(
			$accepted === FALSE or
			MarketDeviceSetAsideLib::isHeaderOnly($eMarketDeviceSetAside['content']) or
			MarketDeviceLib::isCanonical($eMarketDeviceSetAside['content']) === FALSE or
			MarketDeviceSetAsideLib::getSha256($eMarketDeviceSetAside['content']) !== $eMarketDeviceSetAside['sha256']
		) {
			MarketDeviceSetAside::fail('resume');
			return new Sale();
		}

		if($eSaleMarket->acceptWrite() === FALSE) {
			Sale::fail('market.write');
			return new Sale();
		}

		// MySQL rend les clés d'un json dans son ordre à lui, et la vente se compare ligne à ligne, clés comprises, au
		// contenu dans l'ordre où l'appareil l'a scellé (acceptMarketDeviceItems())
		$content = json_decode(MarketDeviceLib::getCanonical($eMarketDeviceSetAside['content']), TRUE);

		if($checkouts !== []) {

			$content = self::substituteMarketDeviceCheckouts($content, $checkouts);

			if($content === NULL) {
				MarketDeviceSetAside::fail('resume');
				return new Sale();
			}

		}

		$e = new Sale([
			'customer' => new Customer(),
			'structure' => $eSaleMarket['structure'],
			'profile' => Sale::SALE_MARKET,
			'type' => Customer::PRIVATE,
			'deliveredAt' => $eSaleMarket['deliveredAt'],
			'marketParent' => $eSaleMarket,
			'marketDevice' => $eMarketDevice,
			'customerSealed' => NULL,
			'eCustomerKept' => new Customer(),
			'customerReason' => NULL,
			'duplicateOf' => new Sale(),
		]);

		$e['taxes'] = $e->getTaxesFromType();

		SaleLib::fillVat($e);

		// L'heure de l'appareil, bornée comme à l'envoi, par l'arrivée de la vente et non par la reprise : un appareil en
		// avance ne fait pas dater sa vente d'un instant qui n'avait pas eu lieu quand elle est arrivée
		$e['marketReceivedAt'] = $eMarketDeviceSetAside['createdAt'];

		$lSale = new \PropertyList('create');
		$e->build(['marketSoldAt', 'soldAt', 'createdAt'], [
			'marketSoldAt' => $content['soldAt'],
			'soldAt' => $content['soldAt'],
		], $lSale);

		if($lSale->getInvalid() !== []) {
			return new Sale();
		}

		// Un article retiré du marché ou un moyen supprimé depuis l'envoi refusent la reprise comme ils auraient
		// refusé l'envoi
		$cItemParent = self::getItemsForMarketDevice($eSaleMarket, $content);
		$cMethod = self::getMethodsForMarketDevice($eSaleMarket, $content);

		if(
			$cItemParent->count() !== count($content['items']) or
			$cMethod->count() !== count(array_unique(array_column($content['payments'], 'method')))
		) {
			MarketDeviceSetAside::fail('resume');
			return new Sale();
		}

		if(self::buildMarketDeviceCustomer($e, $content) === FALSE) {
			return new Sale();
		}

		$cItem = self::buildFromMarketDevice($e, $content, $cItemParent);
		$cPayment = self::buildPaymentsFromMarketDevice($e, $content, $cMethod);

		if(
			$cItem->empty() or
			$cPayment->empty()
		) {
			return new Sale();
		}

		if(
			(
				self::acceptMarketDeviceSigns($content) === FALSE and
				self::acceptMarketDeviceChargedExcess($content, $cMethod) === FALSE
			) or
			self::acceptMarketDeviceItems($cItem, $content) === FALSE or
			($content['round'] and $e['structure']->conf(Configuration::class)->acceptRound() === FALSE)
		) {
			MarketDeviceSetAside::fail('resume');
			return new Sale();
		}

		if(
			$checkouts !== [] and
			self::isMarketDeviceQueueEmpty($eMarketDevice, $eMarketDeviceSetAside['sequence']) === FALSE
		) {
			MarketDeviceSetAside::fail('resumeCheckoutQueue');
			return new Sale();
		}

		if($checkouts !== []) {

			$window = self::getMarketDeviceCheckoutWindow($eMarketDevice, $eMarketDeviceSetAside);

			if($window === NULL) {
				MarketDeviceSetAside::fail('resume');
				return new Sale();
			}

			foreach(array_keys($checkouts) as $checkoutSealed) {

				$sealed = \payment\TerminalLib::readSealed($eMarketDevice, $checkoutSealed, $eMarketDeviceSetAside['createdAt']);

				if($sealed !== 'unpaid') {

					MarketDeviceSetAside::fail(match($sealed) {
						'paid' => 'resumeCheckoutSealedPaid',
						'unreadable' => 'resumeCheckoutSealedUnreadable',
					});

					return new Sale();

				}

			}

		}

		if(
			MarketDeviceLib::isReplacement($content) and
			self::hasMarketDeviceCreditNote($eMarketDevice, $content) === FALSE
		) {
			MarketDeviceSetAside::fail('resumeCreditNote');
			return new Sale();
		}

		// La cagnotte se rejuge comme à l'envoi, puis sous le verrou de la fiche dans la transaction
		if(self::acceptMarketDeviceWallet($e, $content, $cMethod) === FALSE) {
			MarketDeviceSetAside::fail('resumeWallet');
			return new Sale();
		}

		// Toute vente qui désigne des cartes passées au TPE les fait rejuger, quel que soit son motif : une carte
		// étrangère, refusée à l'envoi puis mise de côté par son vendeur, se refuse ici de même
		$settled = self::settleMarketDeviceCheckouts($eMarketDevice, $content, $cMethod);

		if($settled === NULL) {
			MarketDeviceSetAside::fail('resume');
			return new Sale();
		}

		[$verdict, $cards] = $settled;

		// Une vente que SumUp avait laissée sans réponse et qu'il dit maintenant impayée se rattache à une carte encaissée
		// ou reste hors du marché : le message dit lequel des deux gestes reste au gérant
		if(
			$verdict === 'unpaid' and
			$eMarketDeviceSetAside['reason'] === MarketDeviceSetAside::CARD_UNREADABLE
		) {
			MarketDeviceSetAside::fail('resumeCheckoutUnreadableUnpaid', [MarketDeviceSetAsideLib::hasSubstitutes($eMarketDeviceSetAside)]);
			return new Sale();
		}

		// Un envoi incertain sans identifiant n'a pas de transaction que SumUp puisse rendre : réessayer ne changerait rien
		if(
			$verdict === 'unreadable' and
			self::hasCheckoutWithoutTransaction($eMarketDevice, MarketDeviceLib::getCheckouts($content))
		) {
			MarketDeviceSetAside::fail('resumeCheckoutUnreadableLost');
			return new Sale();
		}

		if($verdict !== 'successful') {

			MarketDeviceSetAside::fail(match($verdict) {
				'taken' => 'resumeCheckoutTaken',
				'unpaid' => 'resumeCheckoutUnpaid',
				'unreadable' => 'resumeCheckoutUnreadable',
				'waiting' => 'resumeCheckoutWaiting',
				'foreign' => 'resume',
			}, [self::getSaleByCheckouts($eMarketDevice, MarketDeviceLib::getCheckouts($content))]);

			return new Sale();

		}

		// L'envoi de remplacement a été relu par settleMarketDeviceCheckouts() : un remboursement fait depuis
		// l'application SumUp le retire, la vente le compterait encaissé
		foreach($checkouts as $checkoutSubstitute) {

			if(\payment\TerminalLib::acceptCardUnrefunded($cards[$checkoutSubstitute]) === FALSE) {
				MarketDeviceSetAside::fail('resumeCheckoutRefunded');
				return new Sale();
			}

		}

		$paidAt = substr($e['soldAt'], 0, 10);

		$e['createdBy'] = $eUser;

		// sign() se connecte sous la transaction, où la base de la structure ne se migre pas
		\structure\StructureLib::connectDatabase($eSaleMarket['structure']);

		$saleOrigin = MarketDeviceLib::isCorrection($content) ? self::getMarketDeviceCorrectionOrigin($eMarketDevice, $content) : NULL;

		Sale::model()->beginTransaction();

		$refusal = NULL;

		try {

			// Quel que soit son motif, un avoir repris se rejuge sous le verrou de son origine, comme à l'envoi
			if(
				MarketDeviceLib::isCorrection($content) and
				self::prepareMarketDeviceCorrection($e, $content, $saleOrigin) === FALSE
			) {

				Sale::model()->commit();

				MarketDeviceSetAside::fail('resume');

				return new Sale();

			}

			SaleLib::create($e, $eUser);

			if($e->exists()) {

				self::traceMarketDeviceCustomer($e, $eUser);

				ItemLib::createCollection($e, $cItem);

				if($content['round']) {
					SaleLib::round($e, fillMethod: FALSE);
				}

				if(self::acceptMarketDeviceSale($e, $content['items'], self::getMarketDeviceTotal($content)) === FALSE) {
					$refusal = 'MarketDeviceSetAside::resume';
				} else {

					$eSaleMarketLocked = Sale::model()
						->select(['profile', 'preparationStatus', 'closed', 'invoice'])
						->whereId($eSaleMarket['id'])
						->getForUpdate();

					$eMarketDeviceSetAsideLocked = MarketDeviceSetAsideLib::lock($eMarketDeviceSetAside);

					if($eMarketDeviceSetAsideLocked->isWaiting() === FALSE) {
						$refusal = 'MarketDeviceSetAside::handled';
					} else if($eSaleMarketLocked->isMarketSelling() === FALSE) {
						$refusal = 'MarketDeviceSetAside::resume';
					} else if(MarketDeviceLib::isCanceled($content)) {

						self::cancelFromMarketDevice($e, $cPayment, $eUser);

						MarketDeviceSetAsideLib::handle($eMarketDeviceSetAsideLocked, MarketDeviceSetAside::RESUMED, $e, $eUserManager);

						// Une vente annulée ne nait pas fermée : le ticket qu'en a gardé la mise de côté est refusé
						if($eMarketDeviceSetAsideLocked['ticket']) {
							MarketDeviceLib::alertTicketCanceled($e, $eMarketDeviceSetAside['sequence']);
						}

					} else if(
						$checkouts !== [] and
						self::isMarketDeviceQueueEmpty(MarketDevice::model()->select(['structure', 'status', 'sequence', 'pending'])->whereId($eMarketDevice)->getForUpdate(), $eMarketDeviceSetAsideLocked['sequence']) === FALSE
					) {
						$refusal = 'MarketDeviceSetAside::resumeCheckoutQueue';
					} else if(
						$checkouts !== [] and
						\payment\TerminalLib::lockSubstitutes($eMarketDevice, $checkouts, ...$window) === FALSE
					) {
						$refusal = 'MarketDeviceSetAside::resumeCheckoutSubstitute';
					} else {

						$verdictCheckout = self::payFromMarketDevice($e, $eMarketDevice, $content, $cPayment, $cards, $paidAt);

						if($verdictCheckout === NULL) {

							$e['preparationStatus'] = Sale::DELIVERED;
							SaleLib::update($e, ['preparationStatus'], $eUser);

							MarketDeviceSetAsideLib::handle($eMarketDeviceSetAsideLocked, MarketDeviceSetAside::RESUMED, $e, $eUserManager);

							foreach($checkouts as $checkoutSealed => $checkoutSubstitute) {
								HistoryLib::createByElement($e, 'market-checkout-substituted', 'Set aside #'.$eMarketDeviceSetAside['id'].' resumed with checkout #'.$checkoutSubstitute.' instead of #'.$checkoutSealed, eUser: $eUserManager, eMarketDevice: $eMarketDevice);
							}

							// Le ticket est déjà sorti sur l'appareil : la vente reprise nait fermée. Le drapeau se lit sur
							// la ligne verrouillée, que l'acte écrit sous le même verrou (MarketDeviceSetAsideLib::ticket())
							if($eMarketDeviceSetAsideLocked['ticket']) {
								SaleLib::close($e);
							}

						} else if($verdictCheckout === 'taken') {
							$refusal = 'MarketDeviceSetAside::resumeCheckoutTaken';
						} else if($verdictCheckout === 'wallet') {
							$refusal = 'MarketDeviceSetAside::resumeWallet';
						} else {
							$refusal = 'MarketDeviceSetAside::resume';
						}

					}

				}

				// La vente refusée ne survit pas, son numéro de document non plus. Le refus se rend en fail après la
				// transaction, d'où un rollBack() sans exception derrière
				if($refusal !== NULL) {
					Sale::model()->rollBack();
				}

			} else {
				$refusal = 'Sale::market.create';
			}

			// Sans effet après un refus : le rollBack() a déjà vidé la pile, cette transaction comprise
			Sale::model()->commit();

		} catch(\Throwable $exception) {

			Sale::model()->rollBack();

			throw $exception;

		}

		if($refusal === 'MarketDeviceSetAside::resumeCheckoutTaken') {
			MarketDeviceSetAside::fail('resumeCheckoutTaken', [self::getSaleByCheckouts($eMarketDevice, MarketDeviceLib::getCheckouts($content))]);
			return new Sale();
		} else if($refusal !== NULL) {
			\Fail::log('selling\\'.$refusal);
			return new Sale();
		}

		// Dans la transaction d'un appelant, le recalcul lirait sa vue : c'est à lui de synchroniser après la sienne
		if(Sale::model()->inTransaction() === FALSE) {
			self::synchronizeSaleMarket($eSaleMarket);
		}

		return $e;

	}

	/**
	 * Le gérant enregistre depuis le panneau de clôture la vente restée en cours sur un poste de caisse qui se tait,
	 * payée par une carte que le TPE de ce poste a encaissée (décision du 2026-11-07) : elle devient une vente du
	 * marché qui vend, construite par le chemin de la reprise (articles et moyens bornés au marché, lignes construites
	 * par build(), calcul comparé à celui de la copie), avec le règlement de chaque carte rapprochée
	 * (MarketDeviceDraftLib::applyCheckouts()). Rend la vente créée, ou une vente vide sur un refus posé en fail.
	 *
	 * La vente porte le poste et, pour auteur, celui qui l'a pris, comme une vente envoyée par la tablette : elle
	 * compte dans ce poste. Elle ne porte ni numéro ni sceau, que seule la tablette produit. Le gérant est signé dans
	 * l'historique de la vente. La copie n'étant pas signée, seul le gérant enregistre.
	 *
	 * Un seul maître pour la vente : le poste et la ligne de la copie se verrouillent et se rejugent dans la
	 * transaction (MarketDeviceDraftLib::lockForRecording()), le rapprochement s'y rejoue, puis la copie laisse sa
	 * pierre tombale (MarketDeviceDraftLib::closeRecorded()), qui fait effacer la vente à la tablette quand elle
	 * revient. Verrous dans l'ordre de la réception : la configuration (SaleLib::create()), la vente, ses lignes,
	 * le poste, la copie et l'envoi qui attend encore le TPE, le marché, puis les envois et le compte SumUp
	 * (payFromMarketDevice()).
	 */
	public static function recordFromMarketDeviceDraft(Sale $eSaleMarket, MarketDeviceDraft $eMarketDeviceDraft, \user\User $eUserManager): Sale {

		$eMarketDeviceDraft->expects(['id', 'revision']);

		if($eSaleMarket->canManage() === FALSE) {
			MarketDeviceDraft::fail('record');
			return new Sale();
		}

		$cMarketDeviceDraft = MarketDeviceDraftLib::getSilentByMarket($eSaleMarket);
		MarketDeviceDraftLib::applyCheckouts($eSaleMarket, $cMarketDeviceDraft);

		$eMarketDeviceDraftRead = $cMarketDeviceDraft[$eMarketDeviceDraft['id']] ?? new MarketDeviceDraft();

		if(
			$eMarketDeviceDraftRead->empty() or
			$eMarketDeviceDraftRead['paid'] === FALSE or
			$eMarketDeviceDraftRead['revision'] !== $eMarketDeviceDraft['revision']
		) {
			MarketDeviceDraft::fail('record');
			return new Sale();
		}

		$eMarketDevice = MarketDevice::model()
			->select(MarketDevice::getSelection())
			->whereId($eMarketDeviceDraftRead['marketDevice'])
			->get();

		$eMarketDevice['market'] = $eSaleMarket;

		$content = self::getContentFromMarketDeviceDraft($eMarketDeviceDraftRead);
		$eUser = $eMarketDevice['user'];

		$e = new Sale([
			'customer' => new Customer(),
			'structure' => $eSaleMarket['structure'],
			'profile' => Sale::SALE_MARKET,
			'type' => Customer::PRIVATE,
			'deliveredAt' => $eSaleMarket['deliveredAt'],
			'marketParent' => $eSaleMarket,
			'marketDevice' => $eMarketDevice,
			'customerSealed' => NULL,
			'eCustomerKept' => new Customer(),
			'customerReason' => NULL,
			'duplicateOf' => new Sale(),
		]);

		$e['taxes'] = $e->getTaxesFromType();

		SaleLib::fillVat($e);

		// La vente n'arrive d'aucun appareil : l'enregistrement en tient lieu, et borne l'heure du paiement, celle de la
		// dernière carte, et l'heure où la vente a été commencée sur la tablette
		$e['marketReceivedAt'] = \Clock::datetime();

		$lSale = new \PropertyList('create');
		$e->build(['marketSoldAt', 'soldAt', 'createdAt'], [
			'marketSoldAt' => $eMarketDeviceDraftRead['paidAt'],
			'soldAt' => $eMarketDeviceDraftRead['paidAt'],
			'createdAt' => $eMarketDeviceDraftRead['startedAt'],
		], $lSale);

		if($lSale->getInvalid() !== []) {
			return new Sale();
		}

		$cItemParent = self::getItemsForMarketDevice($eSaleMarket, $content);
		$cMethod = self::getMethodsForMarketDevice($eSaleMarket, $content);

		if(
			$cItemParent->count() !== count($content['items']) or
			$cMethod->count() !== count(array_unique(array_column($content['payments'], 'method')))
		) {
			MarketDeviceDraft::fail('record');
			return new Sale();
		}

		if(self::buildMarketDeviceCustomer($e, $content) === FALSE) {
			return new Sale();
		}

		$cItem = self::buildFromMarketDevice($e, $content, $cItemParent);
		$cPayment = self::buildPaymentsFromMarketDevice($e, $content, $cMethod);

		if(
			$cItem->empty() or
			$cPayment->empty()
		) {
			return new Sale();
		}

		if(
			(
				self::acceptMarketDeviceSigns($content) === FALSE and
				self::acceptMarketDeviceChargedExcess($content, $cMethod) === FALSE
			) or
			self::acceptMarketDeviceItems($cItem, $content) === FALSE or
			($content['round'] and $e['structure']->conf(Configuration::class)->acceptRound() === FALSE)
		) {
			MarketDeviceDraft::fail('record');
			return new Sale();
		}

		// Le seul jugement qui appelle SumUp, avant la transaction comme à la réception
		$settled = self::settleMarketDeviceCheckouts($eMarketDevice, $content, $cMethod);

		if(
			$settled === NULL or
			$settled[0] !== 'successful'
		) {
			MarketDeviceDraft::fail('record');
			return new Sale();
		}

		// Seule une vente en cours réglée tout entière par les cartes du poste s'enregistre
		// (MarketDeviceDraftLib::applyCheckouts()), et payFromMarketDevice() rejugerait sa cagnotte comme à la réception
		$cards = $settled[1];
		$paidAt = substr($e['soldAt'], 0, 10);

		$e['createdBy'] = $eUser;

		// sign() se connecte sous la transaction, où la base de la structure ne se migre pas
		\structure\StructureLib::connectDatabase($eSaleMarket['structure']);

		Sale::model()->beginTransaction();

		$refusal = NULL;

		try {

			SaleLib::create($e, $eUser);

			if($e->exists()) {

				self::traceMarketDeviceCustomer($e, $eUser);

				ItemLib::createCollection($e, $cItem);

				if($content['round']) {
					SaleLib::round($e, fillMethod: FALSE);
				}

				if(self::acceptMarketDeviceSale($e, $content['items'], self::getMarketDeviceTotal($content)) === FALSE) {
					$refusal = 'MarketDeviceDraft::record';
				} else {

					$eMarketDeviceDraftLocked = new MarketDeviceDraft([
						'id' => $eMarketDeviceDraft['id'],
						'revision' => $eMarketDeviceDraft['revision'],
					]);

					$refusal = MarketDeviceDraftLib::lockForRecording($eMarketDevice, $eMarketDeviceDraftLocked);

					if($refusal === NULL) {

						$eSaleMarketLocked = Sale::model()
							->select(['profile', 'preparationStatus', 'closed', 'invoice'])
							->whereId($eSaleMarket['id'])
							->getForUpdate();

						// Une carte rattachée depuis la lecture d'avant la transaction, ou une autre vente du poste qui
						// la pourrait payer, change le rapprochement : rien ne s'enregistre sur un doute
						$cMarketDeviceDraftOpen = MarketDeviceDraftLib::getOpenByMarketDevice($eMarketDevice);
						MarketDeviceDraftLib::applyCheckouts($eSaleMarket, $cMarketDeviceDraftOpen);

						if(
							$eSaleMarketLocked->isMarketSelling() === FALSE or
							$cMarketDeviceDraftOpen->offsetExists($eMarketDeviceDraft['id']) === FALSE or
							$cMarketDeviceDraftOpen[$eMarketDeviceDraft['id']]['checkouts'] !== $eMarketDeviceDraftRead['checkouts']
						) {
							$refusal = 'MarketDeviceDraft::record';
						} else if(self::payFromMarketDevice($e, $eMarketDevice, $content, $cPayment, $cards, $paidAt) !== NULL) {
							$refusal = 'MarketDeviceDraft::record';
						} else {

							$e['preparationStatus'] = Sale::DELIVERED;
							SaleLib::update($e, ['preparationStatus'], $eUser);

							HistoryLib::createByElement($e, 'sale-recorded-at-close', eUser: $eUserManager, eMarketDevice: $eMarketDevice);

							MarketDeviceDraftLib::closeRecorded($eMarketDevice, $eMarketDeviceDraftLocked);

						}

					}

				}

				// La vente refusée ne survit pas, son numéro de document non plus. Le refus se rend en fail après la
				// transaction, d'où un rollBack() sans exception derrière
				if($refusal !== NULL) {
					Sale::model()->rollBack();
				}

			} else {
				$refusal = 'Sale::market.create';
			}

			// Sans effet après un refus : le rollBack() a déjà vidé la pile, cette transaction comprise
			Sale::model()->commit();

		} catch(\Throwable $exception) {

			Sale::model()->rollBack();

			throw $exception;

		}

		if($refusal !== NULL) {
			\Fail::log('selling\\'.$refusal);
			return new Sale();
		}

		if(Sale::model()->inTransaction() === FALSE) {
			self::synchronizeSaleMarket($eSaleMarket);
		}

		return $e;

	}

	/**
	 * La forme scellée d'une vente en cours enregistrée depuis le panneau de clôture, telle que la tablette l'aurait
	 * envoyée : ses lignes, sa remise, son arrondi, son client, et chaque règlement avec la carte rapprochée
	 * (`checkouts`). Ni heure, ni numéro, ni sceau : la vente ne vient pas de la tablette.
	 */
	private static function getContentFromMarketDeviceDraft(MarketDeviceDraft $e): array {

		$e->expects(['content', 'customer', 'checkouts']);

		$payments = [];

		foreach($e['content']['payments'] as $position => $payment) {
			$payments[] = [
				'method' => $payment['method'],
				'amount' => $payment['amount'],
				'checkout' => $e['checkouts'][$position],
			];
		}

		// Les lignes reprennent l'ordre des clés de la forme scellée (MarketDeviceLib::getContentItem()), à laquelle
		// acceptMarketDeviceItems() les compare : la colonne json de la copie ne garde pas l'ordre que l'appareil a posé
		$items = [];

		foreach($e['content']['items'] as $item) {
			$items[] = [
				'parent' => $item['parent'],
				'locked' => $item['locked'],
				'number' => $item['number'],
				'unitPrice' => $item['unitPrice'],
				'unitPriceInitial' => $item['unitPriceInitial'],
				'price' => $item['price'],
				'packaging' => $item['packaging'],
			];
		}

		$content = [
			'discountPercent' => $e['content']['discountPercent'],
			'discountValue' => $e['content']['discountValue'],
			'round' => $e['content']['round'],
			'items' => $items,
			'payments' => $payments,
		];

		if($e['customer']->notEmpty()) {
			$content['customer'] = $e['customer']['id'];
		}

		return $content;

	}

	public static function getByMarketSequence(MarketDevice $eMarketDevice, int $sequence): Sale {

		$eMarketDevice->expects(['structure']);

		return Sale::model()
			->select(Sale::getSelection())
			->whereStructure($eMarketDevice['structure'])
			->whereMarketDevice($eMarketDevice)
			->whereMarketSequence($sequence)
			->get();

	}

	private static function createMarketPaymentDefault(Sale $e): void {

		$eMethod = \payment\MethodLib::getMarketDefault($e['structure']);

		if($eMethod->notEmpty()) {

			$ePayment = new \payment\Payment([
				'method' => $eMethod,
				'status' => \payment\Payment::NOT_PAID,
				'amountIncludingVat' => 0.0
			]);

			\payment\PaymentTransactionLib::createForTransaction($e, $ePayment);

		}

	}

	/**
	 * La clôture demandée par un utilisateur, à l'écran ou par l'API : elle est refusée tant qu'une vente en
	 * cours compte (`Sale::isMarketSaleUnfinished()`), que quelqu'un peut encore indiquer payée ou annuler, et tant
	 * qu'une vente livrée a un règlement différent de son total, que quelqu'un peut encore remettre en cours
	 * (`getSalesInconsistent()`). Elle est refusée aussi tant qu'un poste de caisse retient une vente en cours
	 * (`MarketDeviceDraftLib::getHeldByMarket()`), que quelqu'un peut encore terminer sur son poste ou transférer.
	 *
	 * `$marketDevices` porte les ids des services ouverts que l'utilisateur avait sous les yeux, et ne désigne
	 * rien : il se compare aux services ouverts relus sous verrou. Un service ouvert qu'il ne liste pas, pris
	 * pendant que l'écran était affiché, refuse la clôture ; un id qui n'est pas celui d'un service ouvert du marché
	 * est ignoré. Le constat s'écrit sur les services relus, jamais sur la liste.
	 */
	public static function close(Sale $eSale, array $marketDevices = []): void {

		self::doClose($eSale, TRUE, $marketDevices, \user\ConnectionLib::getOnline());

	}

	/**
	 * La clôture automatique d'un marché dont l'appelant a jugé l'échéance (`SaleLib::autoClosing()`) : plus
	 * personne n'est là pour terminer les ventes en cours, elle les annule toutes, et constate sans auteur les
	 * services restés ouverts. Les ventes en cours que leurs postes de caisse retenaient s'effacent avec eux
	 * (`MarketDeviceLib::close()`).
	 */
	public static function closeExpired(Sale $eSale): void {

		self::doClose($eSale, FALSE, [], new \user\User());

	}

	/**
	 * La clôture de nuit, marché par marché. Personne ne lit l'écran : un marché que la clôture refuse (montant
	 * parti au TPE, règlement encaissé sur une vente en cours, règlement d'une vente livrée différent de son total)
	 * ou qui lève resterait ouvert sans que rien le dise.
	 * Chacun se trace par `trigger_error()`, que l'équipe lit dans les erreurs de dev comme celles des autres crons,
	 * et se rejoue la nuit suivante.
	 *
	 * ⚠️ Un marché qui lève ne doit pas arrêter les suivants, ni les tâches que le cron enchaine après celle-ci.
	 * `rollBack()` vient d'abord : le marché suivant écrirait sinon dans la transaction restée ouverte, que plus
	 * rien ne validerait.
	 */
	public static function closeExpiredCollection(\Collection $cSale): void {

		foreach($cSale as $eSale) {

			$fw = new \FailWatch();

			try {

				self::closeExpired($eSale);
				$fw->validate();

			} catch(\FailAction) {

				$fails = array_map(fn(array $fail) => $fail[0].'\\'.$fail[1], $fw->get());

				trigger_error('Marché #'.$eSale['id'].' échu non clôturé, refusé par '.implode(', ', $fails));

			} catch(\Throwable $exception) {

				Sale::model()->rollBack();

				trigger_error('Marché #'.$eSale['id'].' échu non clôturé, sur une erreur '.get_class($exception).' en '.$exception->getFile().':'.$exception->getLine().' : '.$exception->getMessage());

			}

		}

	}

	/**
	 * `$attended` dit qu'une personne clôture : elle peut encore terminer une vente en cours, transférer celle qu'un
	 * poste de caisse retient ou voir un service qu'elle n'attendait pas, et la clôture le lui refuse. Sans personne,
	 * la clôture annule, efface et constate.
	 * `$eUser` est l'auteur signé du constat des services ouverts, vide pour la clôture de nuit.
	 *
	 * Verrous, dans cet ordre : les ventes du marché, le marché, ses services ouverts, les ventes en cours que ses
	 * postes retiennent, puis la chaîne, que prend la première signature (SaleLib::update()). La chaîne sérialise toutes les signatures de la structure jusqu'à
	 * la fin de la transaction : un rendu ou une mise de côté qui tient son appareil et attend la chaîne croiserait
	 * une clôture qui aurait signé avant de prendre les services.
	 */
	private static function doClose(Sale $eSale, bool $attended, array $marketDevices, \user\User $eUser): void {

		$eSale->expects([
			'structure' => ['legalCountry']
		]);

		if($eSale['preparationStatus'] !== Sale::SELLING) {
			return;
		}

		\payment\TerminalLib::synchronizeByMarket($eSale);

		Sale::model()->beginTransaction();

			$cSaleMarketDraft = self::lockDraftsForClosing($eSale);

			// Le marché avant ses services, comme la prise d'un service (MarketDeviceLib::create()) : aucun ne naît
			// pendant la clôture, et ceux qui sont ouverts ici sont tous ceux qu'elle constate. Son état se relit sous ce
			// verrou : une seconde clôture partie pendant la première, celle qu'un écran rejoue quand la réponse s'est
			// perdue, l'a attendue ici et ne clôture pas deux fois
			$eSaleLocked = Sale::model()
				->select('preparationStatus')
				->whereId($eSale['id'])
				->getForUpdate();

			if($eSaleLocked['preparationStatus'] !== Sale::SELLING) {
				Sale::model()->commit();
				return;
			}

			$cMarketDeviceOpen = MarketDeviceLib::lockOpenByMarket($eSale);

			// Rien n'est encore écrit : `commit()` ferme la transaction, là où `rollBack()` défairait aussi celle d'un appelant
			if(self::checkForClosing($eSale, $cSaleMarketDraft, $attended) === FALSE) {
				Sale::model()->commit();
				return;
			}

			// Une vente en cours qu'un poste de caisse retient se termine sur son poste ou se transfère avant la
			// clôture, qui l'effacerait (MarketDeviceLib::close()). Lue après les postes, que le partage et le transfert
			// verrouillent avant leurs lignes : aucune ne nait ni ne change de poste d'ici la fin. Sous la coupure de la caisse
			// sur l'appareil, plus aucun poste ne la termine ni ne la transfère : la clôture l'efface, comme celle de la nuit
			// (décidé le 2026-12-08)
			if(
				$attended and
				SellingSetting::isMarketDeviceActive() and
				MarketDeviceDraftLib::getHeldByMarket($eSale, lock: TRUE)->notEmpty()
			) {
				Sale::model()->commit();
				\Fail::log('selling\Market::draftsHeld');
				return;
			}

			// De jour comme de nuit : une fois le marché clos, plus aucun geste ne corrige une telle vente
			$cSaleInconsistent = self::getSalesInconsistent($eSale);

			// Remise en cours, une vente garderait son règlement `closed` ou `locked` tel quel (`PaymentLib::update()`), et ne se
			// corrigerait pas. `Payment::acceptUpdate()` dirait trop : il refuse aussi un règlement pointé, que la réouverture dissocie
			$cSaleCorrectable = $cSaleInconsistent->find(fn(Sale $eSaleMarket) => (
				$eSaleMarket['hasPaymentCollected'] === FALSE and
				$eSaleMarket->acceptStatusDraft() and
				$eSaleMarket['cPayment']->contains(fn(\payment\Payment $ePayment) => $ePayment['closed'] or $ePayment['locked']) === FALSE
			));

			if($cSaleCorrectable->notEmpty()) {
				Sale::model()->commit();
				\Fail::log('selling\Market::inconsistencyTotalClose', [$cSaleCorrectable]);
				return;
			}

			$cMarketDeviceUnseen = $cMarketDeviceOpen->find(fn(MarketDevice $eMarketDevice) => in_array($eMarketDevice['id'], $marketDevices, TRUE) === FALSE);

			if(
				$attended and
				$cMarketDeviceUnseen->notEmpty()
			) {
				Sale::model()->commit();
				\Fail::log('selling\Market::deviceOpen', [$cMarketDeviceUnseen->count()]);
				return;
			}

			// Avant la signature que pose SaleLib::close() : un écart laissé par un recalcul d'encaissement ne se signe
			// pas. La vue est sûre parce que la lecture verrouillante des ventes en cours a attendu tout encaissement
			// ou envoi en vol (lockDraftsForClosing())
			self::updateSaleMarket(new Sale(['id' => $eSale['id']]), rebuildIngredients: TRUE);

			$eSale['preparationStatus'] = Sale::DELIVERED;

			SaleLib::update($eSale, ['preparationStatus']);

			SaleLib::close($eSale);

			if($cSaleMarketDraft->notEmpty()) {

				// Transfert des propriétés
				$cSaleMarketDraft->setColumn('structure', $eSale['structure']);

				\selling\SaleLib::updatePreparationStatusCollection($cSaleMarketDraft, \selling\Sale::CANCELED);

			}

			SaleLib::closeMarket($eSale);

			MarketDeviceLib::close($cMarketDeviceOpen, $eUser);

		Sale::model()->commit();

		// Ces ventes-là n'ont aucun geste qui les corrige : les attendre retiendrait le marché pour toujours
		if($cSaleInconsistent->notEmpty()) {
			trigger_error('Marché #'.$eSale['id'].' clôturé avec un règlement différent du total sur les ventes #'.implode(', #', $cSaleInconsistent->getIds()));
		}

		// Le marché qui ne vend plus fait entrer aux cartes à vérifier celles des postes restés ouverts, et celles que
		// gardaient ses ventes mises de côté, qui ne se reprennent plus
		MarketDeviceLib::notifyCards($eSale);

	}

	/**
	 * L'annulation d'un marché qui vend, permise tant qu'aucune vente n'y est encaissée (Sale::acceptStatusCanceled()).
	 * Elle se juge comme la clôture, sous les mêmes verrous dans le même ordre (doClose()) : les ventes en cours sans
	 * montant s'annulent avec le marché, et un montant parti au TPE, un règlement encaissé, une vente en cours qui
	 * compte, une vente encaissée pendant l'attente ou un service d'appareil ouvert la refusent. Un service ouvert
	 * se rend d'abord : aucune vente ne serait reçue d'un marché annulé, toutes seraient mises de côté.
	 *
	 * Rend FALSE sur un refus, levé en fail.
	 */
	public static function cancel(Sale $eSale): bool {

		Sale::model()->beginTransaction();

			$cSaleMarketDraft = self::lockDraftsForClosing($eSale);

			// Rien n'est encore écrit : `commit()` ferme la transaction, là où `rollBack()` défairait aussi celle d'un appelant
			$eSaleLocked = Sale::model()
				->select(['profile', 'preparationStatus'])
				->whereId($eSale['id'])
				->getForUpdate();

			if($eSaleLocked->isMarketSelling() === FALSE) {
				Sale::model()->commit();
				Sale::fail('canNotSell');
				return FALSE;
			}

			// Sous le verrou des ventes du marché, que tout encaissement attend : aucune ne devient livrée d'ici la fin
			if(
				Sale::model()
					->whereStructure($eSale['structure'])
					->whereMarketParent($eSale)
					->wherePreparationStatus(Sale::DELIVERED)
					->exists()
			) {
				Sale::model()->commit();
				\Fail::log('selling\Market::saleSold');
				return FALSE;
			}

			$cMarketDeviceOpen = MarketDeviceLib::lockOpenByMarket($eSale);

			if(self::checkForClosing($eSale, $cSaleMarketDraft, TRUE) === FALSE) {
				Sale::model()->commit();
				return FALSE;
			}

			if($cMarketDeviceOpen->notEmpty()) {
				Sale::model()->commit();
				\Fail::log('selling\Market::deviceOpenCancel', [$cMarketDeviceOpen->count(), MarketDeviceLib::getSellersNamed($cMarketDeviceOpen)]);
				return FALSE;
			}

			if($cSaleMarketDraft->notEmpty()) {

				$cSaleMarketDraft->setColumn('structure', $eSale['structure']);

				SaleLib::updatePreparationStatusCollection($cSaleMarketDraft, Sale::CANCELED);

			}

			$eSale['preparationStatus'] = Sale::CANCELED;

			SaleLib::update($eSale, ['preparationStatus']);

		Sale::model()->commit();

		return TRUE;

	}

	/**
	 * Dit si la clôture ou l'annulation peut abandonner ce qui reste du marché, et lève le refus sinon. Se juge sous
	 * les verrous de l'appelant, après le marché et ses postes.
	 *
	 * Un montant parti au TPE refuse d'abord, qu'il encaisse une vente de la caisse en ligne ou un poste. Les envois
	 * se lisent sous verrou, une seule fois, ici : le prestataire n'envoie la carte d'un poste qu'en tenant le marché
	 * puis le poste, et cet envoi n'a pas de vente que la lecture des ventes en
	 * cours aurait déjà attendue. Viennent ensuite les ventes en cours, lues au début de la transaction : un règlement
	 * encaissé ne s'abandonne pas avec sa vente, et une personne qui clôture (`$attended`) termine d'abord celles
	 * qui portent un montant. Une vente dont le montant est parti au TPE est aussi une vente à terminer, et le refus
	 * qui la nomme est celui du TPE.
	 */
	private static function checkForClosing(Sale $eSale, \Collection $cSaleMarketDraft, bool $attended): bool {

		if(\payment\TerminalLib::isSentByMarket($eSale, forUpdate: TRUE)) {
			\Fail::log('selling\Market::readerCheckoutSent');
			return FALSE;
		}

		if($cSaleMarketDraft->contains(fn(Sale $eSaleMarket) => $eSaleMarket['hasPaymentCollected'])) {
			\Fail::log('selling\Market::paymentCollected');
			return FALSE;
		}

		if(
			$attended and
			$cSaleMarketDraft->contains(fn(Sale $eSaleMarket) => $eSaleMarket->isMarketSaleUnfinished())
		) {
			\Fail::log('selling\Market::saleUnfinished');
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * Les ventes livrées du marché dont les règlements payés diffèrent du total, chargées pour dire si elles se remettent
	 * encore en cours (`hasPaymentCollected`, `Sale::acceptStatusDraft()`). Une vente sans encaissement réussi n'y est
	 * jamais : livrée sans règlement ou à règlement non payé, c'est un paiement différé, légitime.
	 *
	 * Se lit sous le verrou de `lockDraftsForClosing()`, qui tient toutes les ventes du marché : les lectures sont
	 * simples et ne prennent aucun verrou de plus, l'ordre de `doClose()` ne change pas. Le total et les règlements
	 * d'abord, sur toutes les ventes livrées, la vente entière seulement pour celles qui s'écartent.
	 */
	private static function getSalesInconsistent(Sale $eSale): \Collection {

		$salesInconsistent = Sale::model()
			->select([
				'id', 'priceIncludingVat', 'paymentStatus',
				'cPayment' => \payment\Payment::model()
					->select(['id', 'amountIncludingVat'])
					->whereStatus(\payment\Payment::PAID)
					->delegateCollection('sale')
			])
			->whereStructure($eSale['structure'])
			->whereMarketParent($eSale)
			->wherePreparationStatus(Sale::DELIVERED)
			->getCollection()
			->find(fn(Sale $eSaleMarket) => (
				$eSaleMarket->hasSuccessfulPayment() and
				self::hasPaymentConsistency($eSaleMarket) === FALSE
			))
			->getIds();

		if($salesInconsistent === []) {
			return new \Collection();
		}

		$cSale = SaleLib::getByIds($salesInconsistent, sort: ['createdAt' => SORT_ASC]);

		SaleLib::applyHasPaymentCollected($cSale);

		return $cSale;

	}

	/**
	 * Verrouille les ventes en cours d'un marché qu'on clôture ou qu'on annule, et dit pour chacune si un règlement
	 * y est encaissé. Première lecture de la transaction de l'appelant, que `checkForClosing()` juge ensuite.
	 *
	 * La lecture passe par l'index `marketParent` : elle verrouille toutes les ventes du marché, livrées comprises,
	 * et l'intervalle, donc elle attend tout encaissement ou envoi en vol. Un index qui porterait aussi
	 * `preparationStatus` ne verrouillerait plus que les ventes en cours, et défairait cette garantie sans bruit.
	 */
	private static function lockDraftsForClosing(Sale $eSale): \Collection {

		$cSaleMarketDraft = Sale::model()
			->select(SaleElement::getSelection())
			->whereStructure($eSale['structure'])
			->whereMarketParent($eSale)
			->wherePreparationStatus(Sale::DRAFT)
			->option('for-update')
			->getCollection();

		SaleLib::applyHasPaymentCollected($cSaleMarketDraft);

		return $cSaleMarketDraft;

	}

	/**
	 * Verrouille une vente de caisse jusqu'à la fin de la transaction ouverte par l'appelant, et dit si elle se
	 * modifie encore. La réponse se lit sur la ligne que rend la lecture verrouillante, la seule qui date d'après
	 * l'attente : un autre vendeur, ou la clôture du marché, a pu encaisser, annuler, clore ou supprimer la vente
	 * pendant que celui-ci attendait le verrou, et l'élément de l'appelant date d'avant.
	 *
	 * Le marché n'est pas relu : sa clôture verrouille ses ventes en cours et les annule ou les clôt, l'état de la
	 * vente porte donc celui de son marché, sans verrou de marché à chaque geste.
	 *
	 * Le refus se rend par un fail et un `FALSE`, jamais par une exception : l'appelant ferme lui-même sa
	 * transaction, et c'est son `FailWatch` qui porte le refus jusqu'à l'écran ou jusqu'à la réponse de l'API.
	 * Un appelant qui n'en ouvre pas n'apprend le refus que par ce qu'il n'a pas écrit.
	 */
	public static function lockSale(Sale $eSale): bool {

		$eSaleLocked = Sale::model()
			->select(['profile', 'closed', 'preparationStatus'])
			->whereId($eSale['id'])
			->getForUpdate();

		if(
			$eSaleLocked->empty() or
			$eSaleLocked->acceptMarketSaleUpdate() === FALSE
		) {
			Sale::fail('market.status');
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * Remplace les articles d'une vente de caisse en cours par ceux que le vendeur vient de saisir, et ajuste le
	 * règlement resté seul sur la vente.
	 *
	 * Deux gestes rapprochés sur la même vente (deux « +1 ») suppriment puis recréent les mêmes lignes, et leurs
	 * verrous se croisaient en deadlock. Le verrou de la vente les fait passer l'un après l'autre ; il est la
	 * première lecture de la transaction, pour que le second voie les lignes que le premier a validées.
	 *
	 * `$totalSeen` est le total en centimes que l'écran montrait au geste, NULL pour un appelant sans écran. La
	 * quantité saisie est absolue : posée sur une vente qu'un autre écran a changée depuis, elle effacerait son geste
	 * sans que personne le voie, donc elle ne s'écrit qu'à ce total, comme « Vente payée » (doPaidMarketSale()).
	 */
	public static function updateSaleItems(Sale $eSale, array $input, ?int $totalSeen = NULL): void {

		Sale::model()->beginTransaction();

			SaleLib::lockCreditNoteOrigin($eSale);

			// Rien n'est encore écrit : `commit()` ferme la transaction, là où `rollBack()` déferait aussi celle d'un appelant
			if(self::lockSale($eSale) === FALSE) {
				Sale::model()->commit();
				return;
			}

			// Lu sous le verrou, que le « +1 » d'un autre écran prend aussi pour écrire le total
			if($totalSeen !== NULL) {

				$eSaleLocked = Sale::model()
					->select(['priceIncludingVat'])
					->whereId($eSale['id'])
					->getForUpdate();

				if((int)round(($eSaleLocked['priceIncludingVat'] ?? 0.0) * 100) !== $totalSeen) {
					Sale::model()->commit();
					\Fail::log('selling\Market::saleChangedItems');
					return;
				}

			}

			$fw = new \FailWatch();

			$cItemSale = ItemLib::checkNewItems($eSale, $input);

			if(
				$fw->ok() and
				SaleLib::acceptCreditNoteItems($eSale, $cItemSale)
			) {

				ItemLib::updateSaleCollection($eSale, $cItemSale);

				\payment\PaymentMarketLib::fillMethod($eSale);

			}

		Sale::model()->commit();

	}

	/**
	 * Le « +1 » ou le « -1 » (`$step`) d'une tuile de la caisse en ligne, sur l'article `$itemMarket` du marché. La
	 * quantité part de la ligne relue sous le verrou de la vente et non de celle que l'écran montrait : deux écrans
	 * ouverts sur la même vente ajoutent chacun le leur, là où une quantité visée effaçait celle de l'autre. Le prix se
	 * calcule comme la tuile le calculait (grille du client, barème de la nouvelle quantité), et une quantité qui
	 * tombe à zéro retire la ligne.
	 */
	public static function stepSaleItem(Sale $eSale, int $itemMarket, int $step): void {

		Sale::model()->beginTransaction();

			// Rien n'est encore écrit : `commit()` ferme la transaction, là où `rollBack()` déferait aussi celle d'un appelant
			if(self::lockSale($eSale) === FALSE) {
				Sale::model()->commit();
				return;
			}

			$cItemMarket = ItemLib::getBySaleForMarketDisplay($eSale['marketParent']);
			$cItemSale = ItemLib::getBySale($eSale, withIngredients: TRUE, index: 'product');

			// Les prix que la grille du client et le barème donnent, comme l'écran les montre (sellingMarketSaleUpdated())
			GridLib::applyMarketItemsByCustomer($cItemMarket, $eSale['customer'], $eSale['type']);
			GridLib::applyPriceStepsByCustomer($cItemSale, $eSale['customer'], $eSale['type']);

			$eItemMarket = $cItemMarket->find(fn(Item $eItem) => $eItem['id'] === $itemMarket, limit: 1, default: new Item());

			if(
				$eItemMarket->empty() or
				$eItemMarket['locked'] === Item::NUMBER or
				$eItemMarket['unit']->empty() or
				$eItemMarket['unit']['approximate']
			) {
				Sale::model()->commit();
				throw new \NotExpectedAction('Item not steppable');
			}

			$eItemSale = $eItemMarket->getSoldIn($cItemSale);

			// Le pas s'ajoute à la quantité de la ligne, sur un avoir comme sur une vente : une ligne rendue y rend une unité
			// de moins, et un article que l'avoir ne porte pas s'y vend en échange, comme par son panneau
			$number = round(($eItemSale->empty() ? 0.0 : $eItemSale['number']) + $step, 4);

			if(
				$number === 0.0 or
				($step < 0 and $number < 0.0)
			) {

				if($eItemSale->notEmpty()) {
					$eItemSale['sale'] = $eSale;
					ItemLib::delete($eItemSale);
				}

			} else {

				$eItem = $eItemSale->empty() ? $eItemMarket : $eItemSale;

				$base = $eItem['unitPriceInitial'] ?? $eItem['unitPrice'];
				$unitPrice = $eItem->getPriceStepsUnitPrice($number);

				$input = [
					'type' => [$eItem['id'] => $eItemSale->empty() ? 'parent' : 'standalone'],
					'locked' => [$eItem['id'] => $eItem['locked']],
					'number' => [$eItem['id'] => $number],
					'unitPrice' => [$eItem['id'] => $base],
					'unitPriceDiscount' => [$eItem['id'] => ($unitPrice < $base) ? $unitPrice : ''],
					'price' => [$eItem['id'] => $eItem['price']]
				];

				$fw = new \FailWatch();

				$cItemNew = ItemLib::checkNewItems($eSale, $input);

				if($fw->ok()) {
					ItemLib::updateSaleCollection($eSale, $cItemNew);
					\payment\PaymentMarketLib::fillMethod($eSale);
				}

			}

		Sale::model()->commit();

	}

	/**
	 * `$totalSeen` est le total en centimes que l'écran montrait au geste, NULL pour un appelant qui n'a pas d'écran
	 * (l'API, le retour du TPE). La vente ne se paie qu'à ce total : un geste d'un autre écran a pu la changer depuis,
	 * et le règlement resté seul suit le total (`PaymentMarketLib::fillMethod()`), donc rien d'autre ne le verrait.
	 */
	public static function doPaidMarketSale(Sale $eSale, ?int $totalSeen = NULL): void {

		Sale::model()->beginTransaction();

			SaleLib::lockCreditNoteOrigin($eSale);

			// Sous le verrou de la vente, que le prestataire du TPE prend avant de réserver un envoi : aucun
			// ne naît entre cette lecture et l'écriture. Rien n'est encore écrit, et `commit()` ferme la transaction là
			// où `rollBack()` défairait aussi celle d'un appelant
			if(self::lockSale($eSale) === FALSE) {
				Sale::model()->commit();
				return;
			}

			// Le total et les règlements se comparent tels qu'ils se lisent sous le verrou : un « +1 » passe par le
			// même verrou et écrit l'un et l'autre, la vente de l'appelant date d'avant l'attente. Ces deux lectures
			// sont simples, donc servies par l'instantané de la transaction, qui se fige à sa première lecture
			// simple : elles ne voient l'état d'après l'attente que si le verrou précède toute lecture simple de
			// la transaction, celle d'un appelant comprise. La vente que corrige un avoir se lit avec le total, le
			// recrédit d'un avoir se rejugeant contre l'une et l'autre
			$eSaleLocked = Sale::model()
				->select(['priceIncludingVat', 'duplicateOf'])
				->whereId($eSale['id'])
				->get();

			$eSale['priceIncludingVat'] = $eSaleLocked['priceIncludingVat'];
			$eSale['duplicateOf'] = $eSaleLocked['duplicateOf'];

			if(
				$totalSeen !== NULL and
				(int)round(($eSale['priceIncludingVat'] ?? 0.0) * 100) !== $totalSeen
			) {
				Sale::model()->commit();
				\Fail::log('selling\Market::saleChanged');
				return;
			}

			$eSale['cPayment'] = \payment\PaymentTransactionLib::getAll($eSale);

			if($eSale['cPayment']->empty()) {
				Sale::model()->commit();
				\Fail::log('selling\Market::emptyPayment');
				return;
			}

			if(self::hasPaymentConsistency($eSale) === FALSE) {

				Sale::model()->commit();

				// Une vente à total nul ou négatif ne demande rien au client, et ses règlements ne dépassent rien : tout écart
				// s'y corrige sur les règlements, y compris sur une vente que la cagnotte a payée avant que son total passe
				// sous zéro
				if($eSale['priceIncludingVat'] <= 0.0) {
					\Fail::log('selling\Market::inconsistencyTotalMismatch');
				} else if(self::getPaymentTotal($eSale) > $eSale['priceIncludingVat']) {
					\Fail::log('selling\Market::inconsistencyTotalExcess');
				} else {
					\Fail::log('selling\Market::inconsistencyTotal');
				}

				return;

			}

			if(\payment\TerminalLib::isSentBySale($eSale)) {
				Sale::model()->commit();
				\Fail::log('selling\Market::readerCheckoutSent');
				return;
			}

			// L'écriture du solde rouvrirait une cagnotte que la structure a fermée depuis la vente
			$cPaymentWallet = $eSale['cPayment']->find(fn(\payment\Payment $ePayment) => (
				$ePayment['method']['fqn'] === \payment\MethodLib::WALLET and
				$ePayment['status'] === \payment\Payment::NOT_PAID
			));

			if(
				$cPaymentWallet->notEmpty() and
				\payment\WalletLib::isEnabledForUpdate($cPaymentWallet->first()['customer']) === FALSE
			) {
				Sale::model()->commit();
				\Fail::log('selling\Market::walletDisabled');
				return;
			}

			// Le recrédit d'un avoir se borne à sa création, mais ses lignes changent tant qu'il est en cours : il se
			// rejuge ici, sur le total lu sous le verrou, avant que le paiement l'écrive au solde
			if($cPaymentWallet->notEmpty()) {

				$credit = -1 * $cPaymentWallet->sum('amountIncludingVat');

				if(round($credit, 2) > round(\payment\PaymentMarketLib::getWalletCredit($eSale, $cPaymentWallet->first()['customer']), 2)) {
					Sale::model()->commit();
					\Fail::log('selling\Market::walletCredit');
					return;
				}

			}

			// Les lignes d'un avoir se jugent à chaque écriture, et de nouveau ici avec le total, que changent aussi une remise
			// ou un arrondi : aucun avoir ne se paie au-delà de sa vente
			if(
				SaleLib::acceptCreditNoteItems($eSale) === FALSE or
				SaleLib::acceptCreditNoteTotal($eSale) === FALSE
			) {
				Sale::model()->commit();
				return;
			}

			// Aucun règlement ne va contre le total, que la caisse ne complète pas ainsi (`PaymentMarketLib::boundFill()`) mais
			// que le crayon et l'API réécrivent : sur une vente à payer, un règlement négatif rendrait par un mode ce qu'un
			// autre a payé en trop, et sur une vente qui rembourse, un règlement positif ferait payer le client. Les refus de
			// la cagnotte passent avant, qui nomment le règlement à retirer. Seule exception, une carte payée au TPE au-delà
			// d'un total qui a baissé depuis, que les espèces rendent (`PaymentMarketLib::acceptChargedExcess()`)
			$refund = ($eSale['priceIncludingVat'] < 0.0);

			if(
				$eSale['cPayment']->contains(fn(\payment\Payment $ePayment) => $refund ? ($ePayment['amountIncludingVat'] > 0.0) : ($ePayment['amountIncludingVat'] < 0.0)) and
				\payment\PaymentMarketLib::acceptChargedExcess($eSale, $eSale['cPayment']) === FALSE
			) {
				Sale::model()->commit();
				\Fail::log($refund ? 'selling\Market::paymentPositive' : 'selling\Market::paymentNegative');
				return;
			}

			$eSale['preparationStatus'] = Sale::DELIVERED;
			SaleLib::update($eSale, ['preparationStatus']);

			if(SaleLib::getAffected()) {

				// Supprime les modes de règlement vide / à 0€
				\payment\PaymentMarketLib::clean($eSale);
				\payment\PaymentMarketLib::pay($eSale);

			}

		Sale::model()->commit();

		// Appelé par le retour du TPE dans sa propre transaction, c'est lui qui synchronise après la sienne
		if(Sale::model()->inTransaction() === FALSE) {
			self::synchronizeSaleMarket($eSale['marketParent']);
		}

	}

	/**
	 * `$eUser` signe le passage à livrée (`statusBy` et l'historique) quand la personne n'est pas celle de la
	 * session : sous une clé d'API, la session est le compte d'API, et la personne celle du jeton.
	 */
	public static function dissociateMarketSale(Sale $eSale, \user\User $eUser = new \user\User()): bool {

		$eSale['cPayment'] = \payment\PaymentTransactionLib::getAll($eSale);

		if(
			$eSale['cPayment']->notEmpty() and
			self::hasPaymentConsistency($eSale) === FALSE
		) {
			\Fail::log('selling\Market::inconsistencyTotalDissociate');
			return FALSE;
		}

		Sale::model()->beginTransaction();

			// La sortie de caisse supprime les règlements, et `Payment::acceptDelete()` n'épargne pas un règlement
			// encaissé au TPE. Le verrou de la vente est celui que le prestataire du TPE prend avant de
			// réserver un envoi : aucun ne naît entre cette lecture et la suppression
			if(self::lockSale($eSale) === FALSE) {
				Sale::model()->commit();
				return FALSE;
			}

			if(\payment\TerminalLib::isSentBySale($eSale)) {
				Sale::model()->commit();
				\Fail::log('selling\Market::readerCheckoutSent');
				return FALSE;
			}

			SaleLib::applyHasPaymentCollected(new \Collection([$eSale['id'] => $eSale]));

			if($eSale['hasPaymentCollected']) {
				Sale::model()->commit();
				\Fail::log('selling\Market::paymentCollectedDeferred');
				return FALSE;
			}

			\payment\PaymentTransactionLib::deleteAll($eSale);

			// On sort la vente de la caisse
			$eSale['profile'] = Sale::SALE;
			$eSale['marketParent'] = new Sale();
			$eSale['preparationStatus'] = Sale::DELIVERED;

			SaleLib::update($eSale, ['profile', 'marketParent', 'preparationStatus'], $eUser);

			Item::model()
				->whereSale($eSale)
				->update([
					'parent' => new Item(),
					'profile' => $eSale['profile'],
				]);

		Sale::model()->commit();

		return TRUE;

	}

	public static function hasPaymentConsistency(Sale $eSale): bool {
		return (self::getPaymentTotal($eSale) === $eSale['priceIncludingVat']);
	}

	private static function getPaymentTotal(Sale $eSale): float {
		return round($eSale['cPayment']->reduce(fn($e, $v) => $v + $e['amountIncludingVat'], 0), 2);
	}


	/**
	 * Rend FALSE sans rien envoyer après avoir posé le refus : la structure n'est pas installée, ou la vente porte un avoir.
	 * `$eUser` signe la fermeture et l'envoi à la place du compte connecté, quand il n'est pas vide.
	 */
	public static function sendTicket(Sale $eSale, string $email, \user\User $eUser = new \user\User()): bool {

		$eStructure = $eSale['structure'];

		if(\structure\StructureLib::checkInstalled($eStructure) === FALSE) {
			return FALSE;
		}

		// Le PDF se rend d'abord, sous l'état `closed` de la vente que l'envoi va fermer, et hors du verrou : sa génération
		// relit la vente depuis une autre connexion
		$content = self::generateTicket($eSale, $eSale['closed']);

		return self::sendTicketContent($eSale, $email, $content, $eUser);

	}

	/**
	 * L'envoi du ticket une fois son PDF `$content` rendu, NULL quand il ne s'est pas rendu : la vente se ferme, puis
	 * l'e-mail part et se trace dans l'historique de la vente. Rend FALSE sans rien envoyer quand la vente porte un avoir.
	 */
	public static function sendTicketContent(Sale $eSale, string $email, ?string $content, \user\User $eUser = new \user\User()): bool {

		$eStructure = $eSale['structure'];

		if(self::closeTicket($eSale, $eUser) === FALSE) {
			return FALSE;
		}

		// L'appareil oublie la demande une fois la vente reçue et l'envoi pris : l'écran de la vente le relit ici. La trace
		// s'écrit avant l'envoi, parce qu'une exception après lui ferait rejouer la demande, donc partir un second e-mail
		// (sendTicketOnce())
		HistoryLib::createByElement($eSale, 'sale-ticket-sent', eUser: $eUser);

		$libSend = new \mail\SendLib()
			->setStructure($eStructure)
			->setReplyTo($eStructure['legalEmail'])
			->setFromName($eStructure['name'])
			->setTo($email)
			->setContent(...\shop\MailUi::getSaleMarketTicket($eSale));

		if($content !== NULL) {
			$libSend->addAttachment($content, new MarketUi()->ticketFilename($eSale).'.pdf', 'application/pdf');
		}

		$libSend->send();

		return TRUE;

	}

	// Le résultat tient compte des marges d'impression
	public static function getTicketWidth(string $size): int {

		return match($size) {
			Configuration::SIZE_57 => 48,
			Configuration::SIZE_80 => 72,
		};

	}

	public static function generateTicket(Sale $eSale, bool $isDuplicate): ?string {

		$size = $eSale['structure']->conf(Configuration::class)['marketReceiptRollSize'];

		return PdfLib::build('/selling/market:pdf?structure='.$eSale['structure']['id'].'&id='.$eSale['id'].'&size='.$size.'&isDuplicate='.($isDuplicate ? '1' : '0'), new MarketUi()->ticketFilename($eSale), self::getTicketWidth($size).'mm');

	}

}
?>
