<?php
namespace amap;

/**
 * La grille d'une commande par date : les cases date × produit d'une souscription
 * `Contract::ORDER_BY_DATE`, écrites sous les `SubscriptionDistribution` de ses dates.
 *
 * Deux écrivains. `SubscriptionLib::create()` sème la grille dans sa transaction : une souscription
 * sans ses cases n'est pas une commande, comme une souscription sans ses dates n'est pas une
 * souscription. `synchronizeBySubscription()` la réécrit ensuite, date ouverte par date ouverte.
 */
class SubscriptionDistributionProductLib extends SubscriptionDistributionProductCrud {

	/**
	 * Pourquoi une date ne se modifie plus (`getClosed()`) : elle est passée, sa livraison est
	 * reportée, le producteur en prépare la commande, aucune vente ne la servira plus, les
	 * souscriptions sont closes sur un contrat qui fige la commande à leur clôture, ou ses commandes
	 * sont fermées.
	 */
	const CLOSED_PAST = 'past';
	const CLOSED_POSTPONED = 'postponed';
	const CLOSED_PREPARING = 'preparing';
	const CLOSED_UNSERVED = 'unserved';
	const CLOSED_SUBSCRIPTIONS = 'subscriptions';
	const CLOSED_ORDERS = 'orders';

	/**
	 * La date et le produit d'une case ne se postent pas comme des propriétés : ils sont l'index du
	 * champ, `number[<distribution>_<product>]`, et `prepareBySubscription()` les légitime.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['number'];
	}

	/**
	 * Les cases que la grille a postées, construites et légitimées, posées sur la souscription en
	 * `cSubscriptionDistributionProduct`, indexées par distribution puis par produit. Rend les dates
	 * qui commandent au moins un produit : ce sont celles que la souscription retient, et
	 * `SubscriptionLib::prepareKept()` les pèse contre le minimum comme les dates cochées d'une saison
	 * de paniers.
	 *
	 * Le prix se fige depuis `cContractProduct`, que `SubscriptionLib::prepareCreate()` a déjà tarifé
	 * par `ContractProductLib::applyPrices()` : c'est la source de `SubscriptionLib::prepareFormula()`,
	 * lue sans seconde requête.
	 */
	public static function prepareBySubscription(Subscription $eSubscription, \Collection $cDistributionRemaining, array $input): \Collection {

		$eSubscription->expects(['cContractProduct']);

		SubscriptionDistributionLib::fillSlotPoints($cDistributionRemaining);

		// Les dates closes comme la grille rouverte les ferme : une souscription posée après la
		// fermeture des commandes d'une date ne la commande pas plus qu'une souscription signée.
		$closed = self::getClosed($eSubscription, $cDistributionRemaining);

		// Le minimum se pèse ensuite sur les dates que ce jugement laisse ouvertes (`SubscriptionLib::getOrderable()`).
		$eSubscription['closed'] = $closed;

		$cSubscriptionDistributionProduct = self::buildGrid($cDistributionRemaining, $closed, [], $eSubscription['cContractProduct'], $input, $refused);

		$eSubscription['cSubscriptionDistributionProduct'] = $cSubscriptionDistributionProduct;
		$eSubscription['gridRefused'] = $refused;

		self::fillGridFigures($eSubscription, $cDistributionRemaining, $cSubscriptionDistributionProduct);

		// Les dates retenues dans l'ordre du calendrier et non dans celui du POST : un formulaire qui
		// poste colonne par colonne ferait sinon naître les lignes de date dans le désordre.
		return $cDistributionRemaining->find(fn(Distribution $eDistribution) => $cSubscriptionDistributionProduct->offsetExists($eDistribution['id']));

	}

	/**
	 * La somme des cases d'une grille, chacune au prix qu'elle fige : le montant d'une commande par
	 * date qui n'est pas encore écrite. `$cSubscriptionDistributionProduct` est indexée par
	 * distribution puis par produit, comme `prepareBySubscription()` la pose.
	 *
	 * La somme est exacte, en entiers, aux deux échelles que le schéma donne à la quantité et au
	 * prix : c'est ce que la base rend des mêmes cases écrites (`SUM(number * unitPrice)` sur deux
	 * colonnes décimales, `SubscriptionDistributionLib::fillServedBySubscriptions()`), et ce que le
	 * partage des échéances arrondit. Sommée en flottants, trois
	 * fois 1,025 € valait 3,0749… et s'annonçait 3,07 € pour une souscription signée à 3,08 €.
	 *
	 * Chaque quantité est déjà à l'échelle de sa colonne : `build()` l'y arrondit
	 * (`SubscriptionDistributionProduct::properties()`), comme la colonne arrondira ce qui s'écrit.
	 */
	public static function getAmount(\Collection $cSubscriptionDistributionProduct): float {

		$mSubscriptionDistributionProduct = SubscriptionDistributionProduct::model();

		$scaleNumber = 10 ** $mSubscriptionDistributionProduct->getPropertyDecimal('number');
		$scaleUnitPrice = 10 ** $mSubscriptionDistributionProduct->getPropertyDecimal('unitPrice');

		$units = 0;

		foreach($cSubscriptionDistributionProduct as $cSubscriptionDistributionProductDate) {

			foreach($cSubscriptionDistributionProductDate as $eSubscriptionDistributionProduct) {
				$units += (int)round($eSubscriptionDistributionProduct['number'] * $scaleNumber) * (int)round($eSubscriptionDistributionProduct['unitPrice'] * $scaleUnitPrice);
			}

		}

		return $units / ($scaleNumber * $scaleUnitPrice);

	}

	/**
	 * Le montant de ces cases tel que le mode de règlement effectif le fait payer : celui d'une
	 * commande par date (`orderedInContract`, `SubscriptionLib::fillAmounts()`) et de chacune de ses
	 * dates. Les cases sont indexées comme pour `getAmount()`, par date puis par case.
	 *
	 * Sous l'échéancier, chaque case se vend en une ligne à elle (`SaleLib::aggregateCustomers()`), et
	 * ce que les échéances créditent à la cagnotte doit être ce que ces ventes en débiteront. Une case
	 * vaut donc ce que sa ligne de vente calcule, `\selling\Item::calcPrice()` sur sa quantité et son
	 * prix figé : 3 × 1,025 € y valent 3,07 €, quand la somme exacte, 3,075 €, s'arrondit à 3,08 €.
	 * Les centimes s'additionnent en entiers, pour la raison écrite sur `getAmount()`.
	 *
	 * Sous les autres modes, une vente réunit les cases d'un produit reçues sur une même date, et le
	 * montant reste la somme exacte.
	 */
	public static function getAmountByPaymentMode(string $paymentMode, \Collection $cSubscriptionDistributionProduct): float {

		if(Contract::isScheduleMode($paymentMode) === FALSE) {
			return self::getAmount($cSubscriptionDistributionProduct);
		}

		$cents = 0;

		foreach($cSubscriptionDistributionProduct as $cSubscriptionDistributionProductDate) {

			foreach($cSubscriptionDistributionProductDate as $eSubscriptionDistributionProduct) {

				$eItem = new \selling\Item([
					'unitPrice' => $eSubscriptionDistributionProduct['unitPrice'],
					'number' => $eSubscriptionDistributionProduct['number'],
					'packaging' => NULL
				]);

				$cents += (int)round($eItem->calcPrice() * 100);

			}

		}

		return $cents / 100;

	}

	/**
	 * Les cases de ces lignes de date, indexées par ligne puis par case, la forme que `getAmountByPaymentMode()`
	 * lit. Le montant d'une date ou d'un contrat ne se somme pas en SQL : sous l'échéancier, chaque
	 * case s'arrondit seule, par l'arrondi de PHP que la ligne de vente applique.
	 */
	public static function getBySubscriptionDistributions(\Collection $cSubscriptionDistribution): \Collection {

		if($cSubscriptionDistribution->empty()) {
			return new \Collection();
		}

		return SubscriptionDistributionProduct::model()
			->select(['id', 'subscriptionDistribution', 'unitPrice', 'number'])
			->whereSubscriptionDistribution('IN', $cSubscriptionDistribution)
			->getCollection(NULL, NULL, ['subscriptionDistribution', 'id']);

	}

	/**
	 * Les cases postées, indexées par distribution puis par produit.
	 *
	 * Ce que `build()` ne peut pas savoir est jugé ici, sur l'index et avant lui : la date doit être
	 * une date ouverte de la souscription, le produit une ligne du contrat. Le POST est contournable,
	 * le refus se pose donc sous le champ même si la grille n'offre pas la case : `number.past` pour
	 * une date passée, `number.postponed` pour une date dont la livraison est reportée, `number.closed`
	 * pour une date dont la vente est née ou qu'aucune vente ne servira plus, `number.selectable`
	 * pour tout le reste.
	 *
	 * Une case vide ou à zéro n'est pas une quantité refusée mais « rien à cette date » : elle est
	 * écartée avant `buildIndex()`, qui refuserait le zéro par la borne du schéma, et avant les bornes
	 * du produit (`ContractProduct::getOrderBoundExceeded()`), `number.min` et `number.max`, dont le
	 * minimum ne vaut que pour qui en prend.
	 *
	 * Sur une date close, seule une case qui change est refusée. Un écran ouvert avant la clôture
	 * poste encore les cases de la date, et celle qui reprend la quantité écrite ne demande rien :
	 * la refuser bloquerait l'enregistrement des autres dates pour une case que l'adhérent n'a pas
	 * touchée. `$order` porte les quantités écrites, par distribution puis par produit.
	 *
	 * Une fois les cases construites, `number.negative` refuse une date dont le total passerait sous
	 * zéro par une ligne à prix négatif, consigne ou remise : la ligne seule est admise tant que le
	 * total de la date reste positif ou nul. Quand aucune ligne commandable n'a de prix positif ou nul,
	 * le même refus se lit `number.unsubscribable`.
	 *
	 * `$cContractProduct` est indexé par produit et porte le prix que la case fige.
	 *
	 * `$refused` reçoit chaque case refusée, indexée par distribution puis par produit, pour que
	 * l'aperçu d'une saisie refusée n'ôte leur chiffre qu'à sa date et à son produit
	 * (`fillGridFiguresUnknown()`). Une grille qui ne se lit pas les refuse toutes.
	 */
	private static function buildGrid(\Collection $cDistributionOpen, array $closed, array $order, \Collection $cContractProduct, array $input, ?array &$refused = NULL): \Collection {

		$cSubscriptionDistributionProduct = new \Collection();
		$refused = [];

		$values = $input['number'] ?? [];

		// Une grille poste toujours un tableau de cases. Lue comme vide, une valeur seule viderait
		// les dates ouvertes à l'enregistrement et chiffrerait 0,00 € à l'aperçu : aucune case ne se lit.
		if(is_array($values) === FALSE) {

			SubscriptionDistributionProduct::fail('number.check');

			foreach($cDistributionOpen as $distributionId => $eDistribution) {
				$refused[$distributionId] = array_fill_keys($cContractProduct->getKeys(), TRUE);
			}

			return $cSubscriptionDistributionProduct;

		}

		foreach($values as $index => $value) {

			$empty = (
				$value === '' or
				(is_numeric($value) and (float)$value === 0.0)
			);

			if(preg_match('/^([0-9]+)_([0-9]+)$/', (string)$index, $match) === 0) {

				if($empty === FALSE) {
					SubscriptionDistributionProduct::fail('number.selectable', wrapper: 'number['.$index.']');
				}

				continue;

			}

			$distributionId = (int)$match[1];
			$productId = (int)$match[2];

			if(array_key_exists($distributionId, $closed)) {

				// Une case absente de la commande écrite est une case vide.
				$numberWritten = $order[$distributionId][$productId] ?? NULL;

				if($numberWritten === NULL) {
					$unchanged = $empty;
				} else {
					$unchanged = ($empty === FALSE and is_numeric($value) and (float)$value === (float)$numberWritten);
				}

				if($unchanged === FALSE) {
					SubscriptionDistributionProduct::fail(match($closed[$distributionId]) {
						self::CLOSED_PAST => 'number.past',
						self::CLOSED_POSTPONED => 'number.postponed',
						self::CLOSED_PREPARING, self::CLOSED_UNSERVED => 'number.closed',
						self::CLOSED_SUBSCRIPTIONS => 'number.subscriptions',
						self::CLOSED_ORDERS => 'number.ordersClosed'
					}, wrapper: 'number['.$index.']');
					$refused[$distributionId][$productId] = TRUE;
				}

				continue;

			}

			if($empty) {
				continue;
			}

			if(
				$cDistributionOpen->offsetExists($distributionId) === FALSE or
				$cContractProduct->offsetExists($productId) === FALSE
			) {
				SubscriptionDistributionProduct::fail('number.selectable', wrapper: 'number['.$index.']');
				$refused[$distributionId][$productId] = TRUE;
				continue;
			}

			$eContractProduct = $cContractProduct[$productId];

			if($eContractProduct['price'] === NULL) {
				SubscriptionDistributionProduct::fail('number.priced', wrapper: 'number['.$index.']');
				$refused[$distributionId][$productId] = TRUE;
				continue;
			}

			// La case deviendrait une ligne de vente sans taux, que la génération des ventes saute
			if($eContractProduct['product']->acceptVatRate() === FALSE) {
				SubscriptionDistributionProduct::fail('number.vat', wrapper: 'number['.$index.']');
				$refused[$distributionId][$productId] = TRUE;
				continue;
			}

			$eSubscriptionDistributionProduct = new SubscriptionDistributionProduct([
				'product' => $eContractProduct['product'],
				'unitPrice' => $eContractProduct['price']
			]);

			$eSubscriptionDistributionProduct->buildIndex(self::getPropertiesCreate(), $input, $index);

			// Une quantité refusée ne pose pas la propriété : la case ne s'écrit pas, et le fail posé
			// par `buildIndex()` arrête l'écriture au `FailWatch` de l'appelant.
			if($eSubscriptionDistributionProduct->offsetExists('number') === FALSE) {
				$refused[$distributionId][$productId] = TRUE;
				continue;
			}

			$number = $eSubscriptionDistributionProduct['number'];
			$numberWritten = $order[$distributionId][$productId] ?? NULL;
			$bound = $eContractProduct->getOrderBoundExceeded($number);

			// Comme sur une date close, une case qui reprend la quantité écrite ne demande rien : des
			// bornes posées après la commande ne bloquent pas l'enregistrement des autres dates.
			if($bound !== NULL and ($numberWritten === NULL or (float)$numberWritten !== $number)) {

				SubscriptionDistributionProduct::fail(match($bound) {
					'orderMin' => 'number.min',
					'orderMax' => 'number.max'
				}, [
					'product' => $eContractProduct['product']['name'],
					'bound' => $eContractProduct[$bound]
				], wrapper: 'number['.$index.']');

				$refused[$distributionId][$productId] = TRUE;

				continue;

			}

			if($cSubscriptionDistributionProduct->offsetExists($distributionId) === FALSE) {
				$cSubscriptionDistributionProduct[$distributionId] = new \Collection();
			}

			$cSubscriptionDistributionProduct[$distributionId][$productId] = $eSubscriptionDistributionProduct;

		}

		// Une ligne négative, consigne ou remise, se commande avec d'autres : c'est le total de la date
		// qui ne passe pas sous zéro, et celui de la saison, somme de ces totaux, n'y passe pas non
		// plus. Le refus se pose sous la première case négative, celle qui fait tomber le total.
		// Sans aucune ligne à prix positif ou nul que l'adhérent puisse commander, ajouter un produit
		// ne le lèverait pas : la phrase dit alors que le contrat ne se souscrit pas.
		$fail = $cContractProduct->find(fn(ContractProduct $eContractProduct) => ($eContractProduct->isPriceZeroOrMore() and $eContractProduct['product']->acceptVatRate()), limit: 1)->empty()
			? 'number.unsubscribable'
			: 'number.negative';

		foreach($cSubscriptionDistributionProduct as $distributionId => $cSubscriptionDistributionProductDate) {

			if(self::getAmount(new \Collection([$distributionId => $cSubscriptionDistributionProductDate])) >= 0) {
				continue;
			}

			$eSubscriptionDistributionProductNegative = $cSubscriptionDistributionProductDate->find(fn(SubscriptionDistributionProduct $e) => $e['unitPrice'] < 0, limit: 1);

			SubscriptionDistributionProduct::fail($fail, [
				'product' => $eSubscriptionDistributionProductNegative['product']['name']
			], wrapper: 'number['.$distributionId.'_'.$eSubscriptionDistributionProductNegative['product']['id'].']');

			$refused[$distributionId][$eSubscriptionDistributionProductNegative['product']['id']] = TRUE;

		}

		return $cSubscriptionDistributionProduct;

	}

	/**
	 * Ce que la grille rouverte lit et écrit, posé sur la souscription :
	 * - `cDistributionOrder`, les dates de la grille, celles que la période de la souscription garde
	 *   au contrat ;
	 * - `cDistributionGrid`, les rangs de la grille dans l'ordre des dates : ces dates-là, et celles
	 *   que la souscription a perdues (`SubscriptionDistribution::isWithdrawn()`), que le contrat ne
	 *   porte plus et qui gardent leur rang, avec `cSubscriptionDistributionWithdrawn`, leurs lignes
	 *   indexées par distribution (G10-12) ;
	 * - `cSubscriptionDistributionOrder`, ses lignes de date, indexées par distribution ;
	 * - `cContractProductOrder`, les produits du contrat indexés par produit, au prix figé par la
	 *   souscription quand elle en a déjà commandé, sinon au prix courant ;
	 * - `order`, les quantités par distribution puis par produit ;
	 * - `closed`, les distributions qui ne se modifient plus, avec leur raison (`getClosed()`) ;
	 * - `orderUntil`, le dernier instant où la prochaine date ouverte se modifie, et `eDistributionOrderNext`
	 *   cette date (`getOrderUntil()`).
	 *
	 * Le prix figé l'emporte sur le prix courant : une même souscription ne paie pas le même produit à
	 * deux prix, ce que `SaleLib::aggregateCustomers()` suppose quand il fusionne deux cases d'un
	 * produit sous une même ligne de vente, hors échéancier.
	 *
	 * `$cSubscriptionDistribution` est la lecture de `SubscriptionDistributionLib::getBySubscription()`,
	 * que la fiche a déjà payée pour ses chiffres.
	 */
	public static function prepareOrder(Subscription $eSubscription, \Collection $cSubscriptionDistribution): void {

		$eSubscription->expects(['id', 'startAt', 'endAt', 'contract']);

		$eSubscription['cDistributionContract'] = ContractLib::getDistributionsByContract($eSubscription['contract']);
		$eSubscription['cDistributionOrder'] = SubscriptionLib::getRemaining($eSubscription);

		$cSubscriptionDistributionOrder = new \Collection();
		$cSubscriptionDistributionWithdrawn = new \Collection();
		$cDistributionGrid = new \Collection();
		$order = [];
		$prices = [];

		foreach($eSubscription['cDistributionOrder'] as $eDistribution) {
			$cDistributionGrid[$eDistribution['id']] = $eDistribution;
		}

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			$distributionId = $eSubscriptionDistribution['distribution']['id'];

			$cSubscriptionDistributionOrder[$distributionId] = $eSubscriptionDistribution;

			if($eSubscriptionDistribution->isWithdrawn()) {
				$cSubscriptionDistributionWithdrawn[$distributionId] = $eSubscriptionDistribution;
				$cDistributionGrid[$distributionId] = $eSubscriptionDistribution['distribution'];
			}

			foreach($eSubscriptionDistribution['cSubscriptionDistributionProduct'] as $eSubscriptionDistributionProduct) {
				$productId = $eSubscriptionDistributionProduct['product']['id'];
				$order[$distributionId][$productId] = $eSubscriptionDistributionProduct['number'];
				$prices[$productId] = $eSubscriptionDistributionProduct['unitPrice'];
			}

		}

		$cContractProduct = SubscriptionLib::getProductsByContract($eSubscription['contract']);
		SubscriptionLib::fillProductStructure($eSubscription['contract'], $cContractProduct);

		foreach($cContractProduct as $productId => $eContractProduct) {
			if(array_key_exists($productId, $prices)) {
				$eContractProduct['price'] = $prices[$productId];
			}
		}

		$sort = self::getSortByGrid($cContractProduct->getKeys());

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$eSubscriptionDistribution['cSubscriptionDistributionProduct']->sort($sort);
		}

		$cDistributionGrid->sort(fn(Distribution $eDistributionFirst, Distribution $eDistributionSecond) => $eDistributionFirst['shopDate']['deliveryDate'] <=> $eDistributionSecond['shopDate']['deliveryDate']);

		$eSubscription['cDistributionGrid'] = $cDistributionGrid;
		$eSubscription['cSubscriptionDistributionWithdrawn'] = $cSubscriptionDistributionWithdrawn;
		$eSubscription['cSubscriptionDistributionOrder'] = $cSubscriptionDistributionOrder;
		$eSubscription['cContractProductOrder'] = $cContractProduct;
		$eSubscription['order'] = $order;
		self::prepareClosed($eSubscription, $eSubscription['cDistributionOrder']);

		// Les chiffres de la grille sur les dates que la souscription garde au contrat. Une date retirée
		// n'en est pas (`ContractLib::getDistributionsByContract()`, `DistributionHolder::getInContractSql()`) :
		// elle ne compte pas au montant, et n'a ni montant ni place dans la rangée « Total ». Une date
		// qu'aucune vente ne sert plus reste au calendrier du contrat, mais elle est perdue pour cette
		// souscription comme une date retirée.
		$cSubscriptionDistributionProductInContract = new \Collection();

		foreach($eSubscription['cDistributionOrder'] as $eDistribution) {
			if(
				$cSubscriptionDistributionOrder->offsetExists($eDistribution['id']) and
				$cSubscriptionDistributionWithdrawn->offsetExists($eDistribution['id']) === FALSE
			) {
				$cSubscriptionDistributionProductInContract[$eDistribution['id']] = $cSubscriptionDistributionOrder[$eDistribution['id']]['cSubscriptionDistributionProduct'];
			}
		}

		self::fillGridFigures($eSubscription, $eSubscription['cDistributionOrder'], $cSubscriptionDistributionProductInContract);

	}

	/**
	 * Les dates closes de `$cDistribution` (`closed`, `getClosed()`), la première qui reste ouverte
	 * (`eDistributionOrderNext`) et sa date limite (`orderUntil`, `getOrderUntil()`). La grille rouverte
	 * et la souscription neuve passent toutes deux par ici, pour annoncer la même phrase.
	 *
	 * `orderFrozen` dit la commande figée à la clôture des souscriptions tant qu'une de ces dates se
	 * change encore chez quelqu'un, l'adhérent en étant seul écarté : le même constat, que la fiche
	 * rend à chacun dans ses mots, et qu'une commande dont toutes les dates sont passées ne fait plus.
	 */
	public static function prepareClosed(Subscription $eSubscription, \Collection $cDistribution): void {

		SubscriptionDistributionLib::fillSlotPoints($cDistribution);

		$closed = self::getClosed($eSubscription, $cDistribution);

		$eSubscription['closed'] = $closed;
		$eSubscription['eDistributionOrderNext'] = $cDistribution->find(fn(Distribution $eDistribution) => array_key_exists($eDistribution['id'], $closed) === FALSE, limit: 1, default: new Distribution());
		$eSubscription['orderFrozen'] = (
			$eSubscription->isOrderClosedBySubscriptionEnd() and
			$cDistribution->find(fn(Distribution $eDistribution) => (
				array_key_exists($eDistribution['id'], $closed) === FALSE or
				$closed[$eDistribution['id']] === self::CLOSED_SUBSCRIPTIONS
			), limit: 1, default: new Distribution())->notEmpty()
		);
		// La date limite est celle de l'adhérent (`getOrderUntil()`), qu'une commande figée ne lui laisse
		// plus. Le producteur, qui garde la grille, la change jusqu'à la naissance de la vente, dont
		// l'heure n'est pas connue d'avance : il n'y a plus de limite à annoncer, à personne. De même
		// sur le brouillon dont l'adhérent n'écrit plus la grille (`Subscription::isDraftOrderClosed()`).
		$eSubscription['orderUntil'] = ($eSubscription['orderFrozen'] or $eSubscription->isDraftOrderClosed())
			? NULL
			: self::getOrderUntil($eSubscription['contract'], $eSubscription['eDistributionOrderNext']);

	}

	/**
	 * L'ordre des colonnes de la grille, celui des lignes du contrat, pour ranger les cases d'une date
	 * ou d'une saison. `$productIds` donne les produits du contrat dans cet ordre. Un produit retiré du
	 * contrat après coup reste sur les dates qui le portaient : il passe en fin.
	 */
	public static function getSortByGrid(array $productIds): \Closure {

		$positions = array_flip($productIds);
		$last = count($positions);

		return fn(SubscriptionDistributionProduct $eSubscriptionDistributionProductFirst, SubscriptionDistributionProduct $eSubscriptionDistributionProductSecond) => (
			($positions[$eSubscriptionDistributionProductFirst['product']['id']] ?? $last) <=> ($positions[$eSubscriptionDistributionProductSecond['product']['id']] ?? $last)
		);

	}

	/**
	 * Les chiffres de la grille, posés sur la souscription pour sa colonne « Montant » et sa rangée
	 * « Total » (`SubscriptionUi::getOrderGrid()`) : `amountsByDistribution`, le montant de chaque
	 * date de `$cDistribution` (`getAmountsByDistribution()`), et `numbersByProduct`, la quantité de
	 * chaque produit sur ces dates (`getNumbersByProduct()`).
	 *
	 * `$cSubscriptionDistributionProduct` est indexée par distribution puis par produit, et porte les
	 * cases qui font le montant de la souscription : la rangée « Total » additionne ce que le montant
	 * compte, et son montant est celui du Lib (`amountShown`), jamais la somme des dates arrondies.
	 * Une case refusée ôte son chiffre à sa date et à son produit (`fillGridFiguresUnknown()`).
	 */
	public static function fillGridFigures(Subscription $eSubscription, \Collection $cDistribution, \Collection $cSubscriptionDistributionProduct): void {

		$eSubscription['amountsByDistribution'] = self::getAmountsByDistribution($cDistribution, $cSubscriptionDistributionProduct);
		$eSubscription['numbersByProduct'] = self::getNumbersByProduct($cSubscriptionDistributionProduct);

	}

	/**
	 * Les chiffres d'une grille dont la saisie est refusée, au formulaire de souscription
	 * (`SubscriptionLib::prepareAmountsUnknown()`) comme sur la fiche (`subscription:plannedOrder`).
	 * Seul ce qui dépend d'une case refusée perd son chiffre : le montant de sa date et la quantité
	 * de son produit dans la rangée « Total », que la réponse remplace par un tiret. Les autres dates
	 * gardent le leur, exact sans cette case. Le montant de la rangée « Total » est `amountShown`,
	 * que l'appelant vide.
	 *
	 * `gridRefused` vient de `buildGrid()`, indexé par distribution puis par produit. Un refus qui
	 * ne tient à aucune case, le nombre de règlements par exemple, laisse la grille chiffrée.
	 */
	public static function fillGridFiguresUnknown(Subscription $eSubscription): void {

		$eSubscription->expects(['amountsByDistribution', 'numbersByProduct', 'gridRefused']);

		$amounts = $eSubscription['amountsByDistribution'];
		$numbers = $eSubscription['numbersByProduct'];

		foreach($eSubscription['gridRefused'] as $distributionId => $refusedByProduct) {

			// Un index forgé peut nommer une date hors de la grille (`number.selectable`) : la réponse
			// écrit le montant de chaque date de `amountsByDistribution`, et celle-ci n'a pas de case.
			if(array_key_exists($distributionId, $amounts)) {
				$amounts[$distributionId] = NULL;
			}

			// Un produit hors contrat n'a pas de colonne, et `SubscriptionUi::getOrderTotal()` ne lit
			// que les produits du contrat : sa quantité à NULL ne s'écrit nulle part.
			foreach($refusedByProduct as $productId => $refused) {
				$numbers[$productId] = NULL;
			}

		}

		$eSubscription['amountsByDistribution'] = $amounts;
		$eSubscription['numbersByProduct'] = $numbers;

	}

	/**
	 * Le montant de chaque date de `$cDistribution`, indexé par distribution : la somme exacte de ses
	 * cases (`getAmount()`), 0 pour une date qui ne commande rien. Chaque date est rendue, pour que la
	 * réponse d'un geste remette à zéro une date qu'on vient de vider.
	 *
	 * @return array<int, float>
	 */
	public static function getAmountsByDistribution(\Collection $cDistribution, \Collection $cSubscriptionDistributionProduct): array {

		$amounts = [];

		foreach($cDistribution as $eDistribution) {

			$distributionId = $eDistribution['id'];

			$amounts[$distributionId] = $cSubscriptionDistributionProduct->offsetExists($distributionId)
				? self::getAmount(new \Collection([$distributionId => $cSubscriptionDistributionProduct[$distributionId]]))
				: 0.0;

		}

		return $amounts;

	}

	/**
	 * La quantité de chaque produit sur toutes les dates de la grille, indexée par produit. Additionnée
	 * en entiers à l'échelle de la colonne, pour la raison écrite sur `getAmount()`.
	 *
	 * @return array<int, float>
	 */
	public static function getNumbersByProduct(\Collection $cSubscriptionDistributionProduct): array {

		$scaleNumber = 10 ** SubscriptionDistributionProduct::model()->getPropertyDecimal('number');

		$units = [];

		foreach($cSubscriptionDistributionProduct as $cSubscriptionDistributionProductDate) {

			foreach($cSubscriptionDistributionProductDate as $eSubscriptionDistributionProduct) {

				$productId = $eSubscriptionDistributionProduct['product']['id'];

				$units[$productId] = ($units[$productId] ?? 0) + (int)round($eSubscriptionDistributionProduct['number'] * $scaleNumber);

			}

		}

		return array_map(fn(int $unit): float => $unit / $scaleNumber, $units);

	}

	/**
	 * Le dernier instant où une date ouverte se modifie, ou `NULL` quand il ne se dit pas.
	 *
	 * C'est la date limite de l'adhérent (`Contract::getDeadline()`), la fermeture des commandes de la
	 * date, au plus tard le début de sa distribution : la vente n'y naît pas avant
	 * (`SaleLib::getDueAt()`), et la grille se ferme à l'adhérent après (`getClosed()`). Une date sans
	 * fermeture ni créneau ne dit rien, et une limite déjà passée non plus : seul le producteur, qui
	 * garde la main, y modifie encore la commande.
	 */
	public static function getOrderUntil(Contract $eContract, Distribution $eDistribution): ?string {

		if($eDistribution->empty()) {
			return NULL;
		}

		$deadline = $eContract->getDeadline($eDistribution);

		return ($deadline !== NULL and \Clock::datetime() <= $deadline) ? $deadline : NULL;

	}

	/**
	 * Les dates d'une souscription qui ne se modifient plus, indexées par distribution avec leur
	 * raison : `CLOSED_PAST`, `CLOSED_POSTPONED` quand la livraison est reportée,
	 * `CLOSED_PREPARING` quand la vente est née, `CLOSED_UNSERVED` quand aucune vente ne la
	 * servira plus, `CLOSED_SUBSCRIPTIONS` sur une commande figée à la
	 * clôture des souscriptions, ou `CLOSED_ORDERS` une fois
	 * la date limite de l'adhérent passée (`Contract::getDeadline()`). Après
	 * l'engendrement, la vente fait foi (ses lignes se verrouillent avec la préparation), et la grille
	 * qui changerait encore la case laisserait deux quantités pour une même livraison.
	 *
	 * Une vente née se reconnaît comme `SubscriptionDistributionLib::selectMissing()` la reconnaît :
	 * une ligne de vente de la souscription au jour de boutique de la date, hors vente annulée, ou la
	 * marque de la ligne sur la date (`saleCreatedAt`). Une date dont le producteur a supprimé ou annulé
	 * la vente, ou retiré la ligne, reste donc fermée, puisque la vente ne se recrée pas. Elle n'est pas
	 * pour autant en préparation : sans ligne vivante ni vente qui refuse, c'est une date non servie
	 * (`SubscriptionDistribution::getUnservedSql()`), dite `CLOSED_UNSERVED`. La grille la montre
	 * perdue, et la raison ne garde que l'écriture.
	 *
	 * Une date se ferme aussi quand la vente de l'adhérent chez le producteur y existe déjà, née
	 * d'un autre contrat, et n'accueille plus de ligne : la commande ne serait jamais servie.
	 *
	 * Une livraison reportée ferme la date à tous, producteur compris : rien n'y est livré, et une
	 * case commandée ce jour-là n'aurait ni vente ni date d'accueil.
	 *
	 * Les commandes fermées ne ferment la date qu'à l'adhérent : entre la fermeture et la vente, le
	 * producteur la corrige encore (`Subscription::canUpdateOrderClosed()`). La vente naît au passage
	 * suivant du cron, et reprend ce qu'il a corrigé.
	 *
	 * Les souscriptions closes ferment de même à l'adhérent seul toutes les dates à venir d'une
	 * commande figée (`Subscription::isOrderClosedBySubscriptionEnd()`). Elles passent avant les
	 * commandes fermées : la commande entière se change alors chez le producteur, quelle que soit la
	 * fermeture de chaque date, et le refus le dit.
	 *
	 * Une souscription qui naît (`prepareBySubscription()`) n'a encore aucune ligne de vente, et sa
	 * fiche chez le producteur se cherche d'après l'adhérent que `build()` construit, après ce
	 * jugement : la date passée et les commandes fermées la jugent ici, et la vente de l'adhérent
	 * qui n'accueille plus de ligne se juge à sa création (`SubscriptionLib::checkKeptPreparing()`).
	 */
	public static function getClosed(Subscription $eSubscription, \Collection $cDistribution): array {

		$eSubscription->expects(['contract' => ['producer' => ['producer'], 'profile', 'absenceDelay', 'orderDelay']]);

		$ordersClosed = ($eSubscription->canUpdateOrderClosed() === FALSE);
		$subscriptionsClosed = ($ordersClosed and $eSubscription->isOrderClosedBySubscriptionEnd());
		$now = \Clock::datetime();

		if($eSubscription->exists()) {

			$eSubscription->expects(['customerProducer']);

			$shopDatesSold = \selling\Item::model()
				->select('shopDate')
				->whereSubscription($eSubscription)
				->whereStatus('!=', \selling\Sale::CANCELED)
				->getColumn('shopDate')
				->getIds();

			$distributionsUnserved = SubscriptionDistribution::model()
				->select('distribution')
				->whereSubscription($eSubscription)
				->where(SubscriptionDistribution::getUnservedSql(0))
				->getColumn('distribution')
				->getIds();

			$shopDatesRefusing = SaleLib::getShopDatesRefusingByCustomer(
				$eSubscription['contract']['producer']['producer'],
				$eSubscription['customerProducer'],
				$cDistribution->getColumnCollection('shopDate')
			);

		} else {
			$shopDatesSold = [];
			$distributionsUnserved = [];
			$shopDatesRefusing = [];
		}

		$today = \Clock::date();
		$closed = [];

		$cDistribution->expects(['holderStatus']);

		foreach($cDistribution as $eDistribution) {

			if($eDistribution['shopDate']['deliveryDate'] < $today) {
				$closed[$eDistribution['id']] = self::CLOSED_PAST;
			} else if($eDistribution['holderStatus'] === DistributionHolder::POSTPONED) {
				$closed[$eDistribution['id']] = self::CLOSED_POSTPONED;
			} else if(
				in_array($eDistribution['shopDate']['id'], $shopDatesSold, TRUE) or
				in_array($eDistribution['shopDate']['id'], $shopDatesRefusing, TRUE)
			) {
				$closed[$eDistribution['id']] = self::CLOSED_PREPARING;
			} else if(in_array($eDistribution['id'], $distributionsUnserved, TRUE)) {
				$closed[$eDistribution['id']] = self::CLOSED_UNSERVED;
			} else if($subscriptionsClosed) {
				$closed[$eDistribution['id']] = self::CLOSED_SUBSCRIPTIONS;
			} else if($ordersClosed) {

				$deadline = $eSubscription['contract']->getDeadline($eDistribution);

				if($deadline !== NULL and $now > $deadline) {
					$closed[$eDistribution['id']] = self::CLOSED_ORDERS;
				}

			}

		}

		return $closed;

	}

	/**
	 * Le montant que la grille rouverte vaudrait enregistrée telle qu'elle est postée, posé sur la
	 * souscription sans rien écrire : `amountShown`, au centime, comme la fiche l'affiche
	 * (`SubscriptionLib::fillAmounts()`). C'est l'aperçu de `synchronizeBySubscription()`, comme
	 * `SubscriptionLib::prepareAmountsByInput()` est celui de la création.
	 *
	 * Les cases se jugent par `buildGrid()`, sur les dates que l'écriture laisserait ouvertes, et les
	 * dates closes gardent celles qu'elles portent : le montant est celui des cases que la souscription
	 * porterait sur ses dates encore dans le contrat, selon son mode de règlement (`getAmountByPaymentMode()`).
	 * Il ne se refait pas en retranchant l'ancienne case et en ajoutant la nouvelle, une différence de
	 * flottants pouvant tomber juste sous un demi-centime et l'arrondir de l'autre côté.
	 *
	 * Une case refusée pose son refus pour le `FailWatch` de l'appelant. Le minimum ne se pèse pas,
	 * l'enregistrement le refuse.
	 */
	public static function prepareAmountsByOrder(Subscription $eSubscription, array $input): void {

		$eSubscription->expects(['id', 'startAt', 'endAt', 'contract']);

		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscription);

		self::prepareOrder($eSubscription, $cSubscriptionDistribution);
		SubscriptionDistributionLib::fillInContract($eSubscription, $cSubscriptionDistribution);

		$closed = $eSubscription['closed'];

		$cDistributionOpen = $eSubscription['cDistributionOrder']->find(fn(Distribution $eDistribution) => array_key_exists($eDistribution['id'], $closed) === FALSE);

		$cSubscriptionDistributionProduct = self::buildGrid($cDistributionOpen, $closed, $eSubscription['order'], $eSubscription['cContractProductOrder'], $input, $refused);

		$eSubscription['gridRefused'] = $refused;

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

			$distributionId = $eSubscriptionDistribution['distribution']['id'];

			if(
				$eSubscriptionDistribution['inContract'] and
				$cDistributionOpen->offsetExists($distributionId) === FALSE
			) {
				$cSubscriptionDistributionProduct[$distributionId] = $eSubscriptionDistribution['cSubscriptionDistributionProduct'];
			}

		}

		$eSubscription['orderedInContract'] = self::getAmountByPaymentMode(SubscriptionLib::getPaymentMode($eSubscription)[0], $cSubscriptionDistributionProduct);

		SubscriptionLib::fillAmounts($eSubscription, $eSubscription['keptInContract'], $eSubscription['absentInContract']);

		// La colonne « Montant » et la rangée « Total » sur les cases qui font ce montant.
		self::fillGridFigures($eSubscription, $eSubscription['cDistributionOrder'], $cSubscriptionDistributionProduct);

	}

	/**
	 * La grille rouverte, l'écrivain unique des dates ouvertes d'une souscription déjà écrite. Chaque
	 * date ouverte prend exactement ce que la grille poste : une date vidée perd sa ligne, une date
	 * remplie pour la première fois en gagne une, une date dont les cases changent les voit
	 * remplacées. Les dates closes ne bougent pas, et une case qui y change est refusée.
	 *
	 * Le minimum se pèse sur ce que la souscription retiendra après l'écriture, dates closes comprises,
	 * avec le plancher de la création (`SubscriptionLib::getDistributionsKeptMin()`) et le même refus
	 * `dates.minimum`.
	 *
	 * Les échéances gardent leurs dates, et leur montant se refait sur celui que les cases portent
	 * (`SubscriptionPaymentLib::recalculateBySubscriptions()`).
	 *
	 * Tout ce qu'elle juge, dates closes, lignes de date, cases et prix figés, se relit par
	 * `prepareOrder()` sous le verrou de la souscription : ce que la page a lu avant ne sert pas.
	 */
	public static function synchronizeBySubscription(Subscription $eSubscription, array $input): void {

		$eSubscription->expects(['id', 'startAt', 'endAt', 'contract']);

		$fw = new \FailWatch();

		SubscriptionDistribution::model()->beginTransaction();

			// Deux grilles postées ensemble passent l'une après l'autre, et la seconde juge ce que la
			// première a écrit. `SaleLib::createByDistribution()` ne prend pas ce verrou, la vente
			// lisant ses cases avant sa propre transaction : la fenêtre qui reste entre les deux est un
			// risque accepté.
			Subscription::model()
				->select(['id'])
				->whereId($eSubscription['id'])
				->getForUpdate();

			self::prepareOrder($eSubscription, SubscriptionDistributionLib::getBySubscription($eSubscription));

			$closed = $eSubscription['closed'];

			$cDistributionOpen = $eSubscription['cDistributionOrder']->find(fn(Distribution $eDistribution) => array_key_exists($eDistribution['id'], $closed) === FALSE);

			$cSubscriptionDistributionProduct = self::buildGrid($cDistributionOpen, $closed, $eSubscription['order'], $eSubscription['cContractProductOrder'], $input);

			$keptClosed = $eSubscription['cSubscriptionDistributionOrder']->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => (
				$eSubscriptionDistribution['status'] === SubscriptionDistribution::KEPT and
				array_key_exists($eSubscriptionDistribution['distribution']['id'], $closed)
			))->count();

			$minimum = SubscriptionLib::getDistributionsKeptMin($eSubscription['contract'], $eSubscription['cDistributionOrder']);

			if($keptClosed + $cSubscriptionDistributionProduct->count() < $minimum) {
				Subscription::fail('dates.minimum', [$minimum], wrapper: 'kept');
			}

			// Un refus sous une transaction ouverte la referme d'abord, sans quoi le compteur resterait
			// à 1 et le COMMIT ne partirait jamais. `commit()` et non `rollBack()` : rien n'est encore
			// écrit, et `rollBack()` remet à zéro toute la pile de la connexion, appelant compris.
			$fw->validate(onKo: fn() => SubscriptionDistribution::model()->commit());

			foreach($cDistributionOpen as $distributionId => $eDistribution) {

				$eSubscriptionDistribution = $eSubscription['cSubscriptionDistributionOrder']->get($distributionId, new SubscriptionDistribution());
				$cSubscriptionDistributionProductPosted = $cSubscriptionDistributionProduct->get($distributionId, new \Collection());

				if($cSubscriptionDistributionProductPosted->empty()) {

					if($eSubscriptionDistribution->notEmpty()) {
						self::deleteBySubscriptionDistributions(new \Collection([$eSubscriptionDistribution]));
						SubscriptionDistributionLib::delete($eSubscriptionDistribution);
					}

					continue;

				}

				if($eSubscriptionDistribution->empty()) {
					$eSubscriptionDistribution = SubscriptionDistributionLib::createBySubscription($eSubscription, new \Collection([$distributionId => $eDistribution]))[$distributionId];
				} else if(self::isSame($eSubscriptionDistribution['cSubscriptionDistributionProduct'], $cSubscriptionDistributionProductPosted)) {
					continue;
				} else {
					self::deleteBySubscriptionDistributions(new \Collection([$eSubscriptionDistribution]));
				}

				foreach($cSubscriptionDistributionProductPosted as $eSubscriptionDistributionProduct) {
					$eSubscriptionDistributionProduct['subscriptionDistribution'] = $eSubscriptionDistribution;
					self::create($eSubscriptionDistributionProduct);
				}

			}

			SubscriptionPaymentLib::recalculateBySubscriptions(new \Collection([$eSubscription]));

		SubscriptionDistribution::model()->commit();

	}

	/** Deux jeux de cases d'une date qui commandent les mêmes produits aux mêmes quantités et aux mêmes prix. */
	private static function isSame(\Collection $cSubscriptionDistributionProductBefore, \Collection $cSubscriptionDistributionProductAfter): bool {

		$read = function(\Collection $cSubscriptionDistributionProduct): array {

			$cells = [];

			foreach($cSubscriptionDistributionProduct as $eSubscriptionDistributionProduct) {
				$cells[$eSubscriptionDistributionProduct['product']['id']] = [(float)$eSubscriptionDistributionProduct['number'], (float)$eSubscriptionDistributionProduct['unitPrice']];
			}

			ksort($cells);

			return $cells;

		};

		return ($read($cSubscriptionDistributionProductBefore) === $read($cSubscriptionDistributionProductAfter));

	}

	/**
	 * Les cases d'une ligne de date, en collection fille : ce que lisent la vente, la préparation, les
	 * montants, la fiche et le document. Le produit descend avec ce que la ligne de vente et le
	 * tableau de préparation en affichent, comme `Subscription::getSelection()` pour la formule.
	 */
	public static function delegateBySubscriptionDistribution(): SubscriptionDistributionProductModel {

		return SubscriptionDistributionProduct::model()
			->select([
				'id',
				'product' => ['name', 'vignette', 'profile', 'vat', 'unit', 'variantOf'],
				'unitPrice', 'number'
			])
			->sort('id')
			->delegateCollection('subscriptionDistribution', 'id');

	}

	/**
	 * Le semis de la création : les cases de chaque date, sous la ligne que
	 * `SubscriptionDistributionLib::createBySubscription()` vient d'écrire pour elle.
	 *
	 * ⚠️ Une boucle sur `self::create()` et non un `insert()` de collection : c'est dans le Lib que
	 * vivent les règles du module, pour un lot comme pour une ligne.
	 */
	public static function createBySubscription(Subscription $eSubscription, \Collection $cSubscriptionDistribution): void {

		$eSubscription->expects(['cSubscriptionDistributionProduct']);

		foreach($cSubscriptionDistribution as $distributionId => $eSubscriptionDistribution) {

			foreach($eSubscription['cSubscriptionDistributionProduct'][$distributionId] as $eSubscriptionDistributionProduct) {

				$eSubscriptionDistributionProduct['subscriptionDistribution'] = $eSubscriptionDistribution;

				self::create($eSubscriptionDistributionProduct);

			}

		}

	}

	/**
	 * Les cases des dates qui partent, une par une et par ce Lib : les suppressions de
	 * `SubscriptionDistributionLib` l'appellent avant d'effacer leurs lignes, sans quoi une case
	 * resterait rattachée à une date qui n'existe plus.
	 *
	 * Une requête pour toute la liste et non une par date : la suppression d'une souscription passe
	 * ici avec toute sa saison.
	 */
	public static function deleteBySubscriptionDistributions(\Collection $cSubscriptionDistribution): void {

		if($cSubscriptionDistribution->empty()) {
			return;
		}

		$cSubscriptionDistributionProduct = SubscriptionDistributionProduct::model()
			->select(['id'])
			->whereSubscriptionDistribution('IN', $cSubscriptionDistribution)
			->getCollection();

		foreach($cSubscriptionDistributionProduct as $eSubscriptionDistributionProduct) {
			self::delete($eSubscriptionDistributionProduct);
		}

	}

}
?>
