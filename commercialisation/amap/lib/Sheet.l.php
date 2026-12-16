<?php
namespace amap;

/**
 * La feuille de distribution : qui vient prendre quoi à une date, ce qu'il reste à recueillir de
 * chacun, et qui a déjà pris son panier.
 *
 * Un Lib sans module à lui, comme `SaleLib` : la feuille n'enregistre rien qui lui soit propre.
 * L'émargement s'écrit sur les lignes de souscription (`SubscriptionDistributionLib::collect()`), un
 * crédit sur la cagnotte de la fiche (`WalletLib::credit()`), et le règlement du jour sur les ventes du
 * producteur. La page web, ses réponses ciblées et le PDF lisent tous par `fill()`, et rendent donc le
 * même état.
 */
class SheetLib {

	/**
	 * Ce que les rangs lisent de chaque souscription : le nom de qui retire le panier, le titulaire ou
	 * son second adhérent selon le partage, ce qui compose son panier, son mode de règlement,
	 * dérogation comprise (`SubscriptionLib::getPaymentMode()`), et son point de retrait, qui la range
	 * sur une date d'avant le 2026-11-21 portant plusieurs points, et se nomme sur une date sans point
	 * actif (`Subscription::getPointAmong()`).
	 */
	private const PROPERTIES_SUBSCRIPTION = [
		'status', 'number', 'unitPrice', 'paymentMode', 'invoicing', 'secondPickup', 'secondFrom',
		'shopPoint' => ['name', 'address', 'place', 'slotStart', 'slotEnd'],
		'customer' => ['firstName', 'lastName', 'name', 'status'],
		'customerSecond' => ['firstName', 'lastName', 'name', 'status'],
		'customerProducer' => ['firstName', 'lastName', 'name', 'status'],
		'product' => ['name'],
		'contract' => ['name', 'profile', 'paymentMode', 'invoicing']
	];

	/**
	 * Les producteurs qui livrent cette date, tels que le bureau ouvre la feuille : actifs dans le
	 * collectif, rangés par nom. Une date annulée n'en a aucun.
	 */
	public static function getProducers(\structure\Structure $eStructureAmap, Distribution $eDistribution): \Collection {

		return DistributionHolderLib::getProducersByDistributions($eStructureAmap, new \Collection([$eDistribution['id'] => $eDistribution]), [DistributionHolder::ACTIVE]);

	}

	/**
	 * Toute la feuille, posée sur la distribution : ses points de retrait (`cPoint`), ses postes de
	 * permanence et qui les tient (`cDuty`), sur chaque producteur ses rangs (`fillProducer()`), et la
	 * feuille rangée par point (`cPointSheet`, `fillPointsSheet()`).
	 */
	public static function fill(Distribution $eDistribution, \Collection $cProducer): void {

		$cDistribution = new \Collection([$eDistribution['id'] => $eDistribution]);

		DistributionLib::fillWithYear($cDistribution);
		DistributionLib::fillPoints($cDistribution);

		DutyLib::fillStaffing($cDistribution);

		foreach($cProducer as $eProducer) {
			self::fillProducer($eDistribution, $eProducer);
		}

		self::fillPointsSheet($eDistribution, $cProducer);

		DistributionContentLib::fillSheet($eDistribution, $cProducer);

	}

	/**
	 * La feuille rangée par point de retrait (`cPointSheet`) : chaque point n'y liste que les
	 * souscriptions qui s'y retirent, puisque c'est à lui que se tient la feuille. Les postes et les
	 * producteurs restent ceux de la date.
	 *
	 * Le lieu de la date l'emporte (`Subscription::getPointAmong()`) : une souscription prise à un point
	 * que la date ne porte pas se range au premier de la date. Les sections sont donc les points de la
	 * date, dans leur ordre, et ceux des souscriptions sur une date sans point actif, où leur panier se
	 * remet encore quelque part. Une date sans point ni souscription garde une section, sans point,
	 * pour dire qu'elle est vide.
	 *
	 * Chaque section porte ses rangs par producteur (`ccSubscription`, indexée par producteur) et leur
	 * nombre (`subscriptions`), ses absents (`cSubscriptionDistributionAbsent`), le compte de ses
	 * paniers (`baskets`) et les postes de permanence qui s'y tiennent (`cDuty`, G11-11), un poste
	 * allant au point où il se tient (`Duty::getPointAmong()`), sinon à la première section.
	 */
	protected static function fillPointsSheet(Distribution $eDistribution, \Collection $cProducer): void {

		$cPointSheet = new \Collection();

		foreach($eDistribution['cPoint'] as $pointId => $ePoint) {
			$cPointSheet[$pointId] = $ePoint;
		}

		foreach($cProducer as $eProducer) {

			$cSubscriptionAll = $eProducer['cSubscription'];
			$cSubscriptionAbsent = $eProducer['cSubscriptionDistributionAbsent']->getColumnCollection('subscription');

			foreach([$cSubscriptionAll, $cSubscriptionAbsent] as $cSubscription) {

				foreach($cSubscription as $eSubscription) {

					$ePoint = $eSubscription->getPointAmong($eDistribution['cPoint']);

					if($cPointSheet->offsetExists($ePoint['id']) === FALSE) {
						$cPointSheet[$ePoint['id']] = $ePoint;
					}

				}

			}

		}

		if($cPointSheet->empty()) {
			$cPointSheet = new \Collection([new \shop\Point()]);
		}

		$collator = \L::getCollator(TRUE);

		foreach($cPointSheet as $ePoint) {

			$ePoint['ccSubscription'] = new \Collection();
			$ePoint['subscriptions'] = 0;
			$ePoint['cSubscriptionDistributionAbsent'] = new \Collection();

			foreach($cProducer as $producerId => $eProducer) {

				$ePoint['ccSubscription'][$producerId] = $eProducer['cSubscription']->find(fn(Subscription $eSubscription) => self::isAtPoint($eDistribution, $eSubscription, $ePoint));
				$ePoint['subscriptions'] += $ePoint['ccSubscription'][$producerId]->count();

				foreach($eProducer['cSubscriptionDistributionAbsent'] as $id => $eSubscriptionDistribution) {

					if(self::isAtPoint($eDistribution, $eSubscriptionDistribution['subscription'], $ePoint)) {
						$ePoint['cSubscriptionDistributionAbsent'][$id] = $eSubscriptionDistribution;
					}

				}

			}

			$ePoint['cSubscriptionDistributionAbsent']->sort(fn(SubscriptionDistribution $e1, SubscriptionDistribution $e2) => $collator->compare($e1['subscription']['cCustomerPickup']->first()->getName(), $e2['subscription']['cCustomerPickup']->first()->getName()));

			$ePoint['baskets'] = self::countBaskets($ePoint['ccSubscription']);
			$ePoint['cDuty'] = new \Collection();

		}

		foreach($eDistribution['cDuty'] as $eDuty) {

			$ePoint = $eDuty->getPointAmong($eDistribution['cPoint']);
			$ePointSheet = ($ePoint->notEmpty() and $cPointSheet->offsetExists($ePoint['id'])) ? $cPointSheet[$ePoint['id']] : $cPointSheet->first();

			$ePointSheet['cDuty'][$eDuty['id']] = $eDuty;

		}

		$eDistribution['cPointSheet'] = $cPointSheet;

	}

	/**
	 * La feuille d'émargement du bureau, jouée après `fill()` sur ce qu'il a lu, sans requête : sur
	 * chaque point, les rangs de tous les producteurs réunis par qui retire (`ccSubscriptionPickup`),
	 * un groupe par signature. La clé d'un groupe est ce que la case du nom écrit, qui retire puis le
	 * titulaire quand il n'en est pas : « A » et « A ou B » font deux groupes, comme « B » et « B,
	 * souscription de A », puisqu'une signature ne vaut que pour qui la pose. Un absent n'a pas de rang,
	 * donc pas de groupe.
	 *
	 * Les groupes se rangent comme les rangs d'un producteur, par le nom de qui retire. Dans un groupe,
	 * l'ordre est celui des producteurs de la feuille, puis du nom du contrat. Un contrat qui porte le
	 * nom d'un contrat d'un autre producteur de la date se nomme avec son producteur
	 * (`eProducerHomonym`, vide sinon).
	 */
	public static function fillPointsPickup(Distribution $eDistribution, \Collection $cProducer): void {

		$collator = \L::getCollator(TRUE);

		$producersByContractName = [];

		foreach($cProducer as $producerId => $eProducer) {
			foreach($eProducer['cSubscription'] as $eSubscription) {
				$producersByContractName[mb_strtolower($eSubscription['contract']['name'])][$producerId] = TRUE;
			}
		}

		foreach($eDistribution['cPointSheet'] as $ePoint) {

			$groups = [];
			$position = 0;

			foreach($cProducer as $producerId => $eProducer) {

				foreach($ePoint['ccSubscription'][$producerId] as $eSubscription) {

					$eSubscription['eProducerHomonym'] = (count($producersByContractName[mb_strtolower($eSubscription['contract']['name'])]) > 1) ? $eProducer : new Producer();

					$key = implode(',', $eSubscription['cCustomerPickup']->getIds()).':'.($eSubscription['eCustomerHolder']->empty() ? '' : $eSubscription['eCustomerHolder']['id']);

					$groups[$key][] = [$position, $eSubscription];

				}

				$position++;

			}

			uksort($groups, fn(string $key1, string $key2) => (
				$collator->compare($groups[$key1][0][1]['cCustomerPickup']->first()->getName(), $groups[$key2][0][1]['cCustomerPickup']->first()->getName()) ?:
				strcmp($key1, $key2)
			));

			$ePoint['ccSubscriptionPickup'] = new \Collection();

			foreach($groups as $key => $rows) {

				usort($rows, fn(array $row1, array $row2) => (
					($row1[0] <=> $row2[0]) ?:
					$collator->compare($row1[1]['contract']['name'], $row2[1]['contract']['name']) ?:
					($row1[1]['id'] <=> $row2[1]['id'])
				));

				$cSubscription = new \Collection();

				foreach($rows as [, $eSubscription]) {
					$cSubscription[$eSubscription['id']] = $eSubscription;
				}

				$ePoint['ccSubscriptionPickup'][$key] = $cSubscription;

			}

		}

	}

	/** La section sans point, celle d'une date qui n'en a aucun, ne reçoit personne. */
	private static function isAtPoint(Distribution $eDistribution, Subscription $eSubscription, \shop\Point $ePoint): bool {
		return ($ePoint->notEmpty() and $eSubscription->getPointAmong($eDistribution['cPoint'])->is($ePoint));
	}

	/**
	 * Le montant de la vente du jour tant qu'elle n'est pas créée, pour un panier de saison réglé à
	 * chaque distribution : la somme de ses lignes telle que la vente la fera (`cSubscriptionLine`,
	 * reports reçus compris), arrondie une fois comme `SaleLib::fillSales()`. `NULL` pour une
	 * commande par date, dont les cases peuvent encore changer, et pour tout autre mode, qui n'a pas
	 * de vente du jour sur la feuille.
	 */
	private static function getAmountExpected(Subscription $eSubscription): ?float {

		if(
			$eSubscription['contract']['profile'] !== Contract::SEASON_BASKET or
			$eSubscription['paymentMode'] !== Contract::SALE
		) {
			return NULL;
		}

		return round($eSubscription['cSubscriptionLine']->sum('amount'), 2);

	}

	/**
	 * Les rangs d'un producteur (`cSubscription`), un par souscription servie sur la date, rangés par
	 * adhérent, et ce que la tête de son bloc dit de leurs règlements (`paymentModes`, et les moyens
	 * du règlement du jour, `cMethod`). Ses rangs et ses absents (`cSubscriptionDistributionAbsent`)
	 * se rangent ensuite par point de retrait (`fillPointsSheet()`).
	 *
	 * Chaque souscription porte :
	 * - ses lignes servies ce jour-là (`cSubscriptionDistributionServed`), la retenue de la date et
	 *   celles qu'un report y amène, que l'émargement écrit ensemble ;
	 * - ce que son panier compose (`cSubscriptionLine`, une entrée par produit), lu comme les ventes
	 *   le lisent (`SaleLib::aggregateCustomers()`) ;
	 * - les dates manquées dont le panier arrive ce jour-là (`cDistributionPostponed`), chacune avec
	 *   le sens du déplacement (`advanced`, `SubscriptionDistribution::isAdvanced()`) ;
	 * - son émargement (`collected`, toutes ses lignes émargées), et s'il s'émarge maintenant
	 *   (`collectable`, `SubscriptionDistribution::acceptCollect()`) ;
	 * - son mode de règlement (`paymentMode`) et ce qu'il fait lire : le solde de la cagnotte et ce qui
	 *   lui manque pour cette date (`fillWallets()`), les ventes à régler pour un
	 *   règlement à chaque distribution (`SaleLib::fillSheetSales()`), et les moyens de « Réglé »
	 *   que leurs contrats acceptent (`fillPaymentMethods()`) ;
	 * - ce que la vente du jour vaudra avant d'être créée (`amountExpected`, `getAmountExpected()`).
	 */
	public static function fillProducer(Distribution $eDistribution, Producer $eProducer): void {

		$cSubscriptionDistribution = SubscriptionDistributionLib::getSheetByProducersAndDistribution(new \Collection([$eProducer['id'] => $eProducer]), $eDistribution, self::PROPERTIES_SUBSCRIPTION);

		$cSubscription = new \Collection();

		foreach($cSubscriptionDistribution as $id => $eSubscriptionDistribution) {

			$eSubscription = $eSubscriptionDistribution['subscription'];

			if($cSubscription->offsetExists($eSubscription['id']) === FALSE) {
				$eSubscription['cSubscriptionDistributionServed'] = new \Collection();
				$eSubscription['cDistributionPostponed'] = new \Collection();
				$cSubscription[$eSubscription['id']] = $eSubscription;
			}

			// La souscription est relue par chaque passe : la ligne garde celle du rang, qui porte ses
			// lignes servies, pour que `acceptCollect()` lise le même état que l'écran.
			$eSubscriptionDistribution['subscription'] = $cSubscription[$eSubscription['id']];

			$cSubscription[$eSubscription['id']]['cSubscriptionDistributionServed'][$id] = $eSubscriptionDistribution;

			// Une ligne servie ici et née sur une autre date y a été reportée, par l'adhérent absent ou par
			// le producteur qui ne livrait pas ce jour-là (G9-21, H2) : la feuille dit les deux pareil.
			if($eSubscriptionDistribution['distribution']->is($eDistribution) === FALSE) {
				// Le sens du panier venu de cette date jusqu'à la feuille, et non celui de la date : une
				// date déplacée se lit par `movedFrom`.
				$eSubscriptionDistribution['distribution']['advanced'] = $eSubscriptionDistribution->isAdvanced();
				$cSubscription[$eSubscription['id']]['cDistributionPostponed'][$eSubscriptionDistribution['distribution']['id']] = $eSubscriptionDistribution['distribution'];
			}

		}

		$paymentModes = [];
		$cDistributionPostponed = new \Collection();

		foreach($cSubscription as $eSubscription) {

			$cSubscriptionDistributionServed = $eSubscription['cSubscriptionDistributionServed'];

			$eSubscription['cSubscriptionLine'] = SaleLib::aggregateCustomers($cSubscriptionDistributionServed)->first()['cSubscription'];
			$eSubscription['collected'] = ($cSubscriptionDistributionServed->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['collectedAt'] === NULL)->empty());
			$eSubscription['collectable'] = ($cSubscriptionDistributionServed->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution->acceptCollect())->notEmpty());
			$eSubscription['paymentMode'] = SubscriptionLib::getPaymentMode($eSubscription)[0];
			$eSubscription['amountExpected'] = self::getAmountExpected($eSubscription);

			$eSubscription['cDistributionPostponed']->sort(['shopDate' => ['deliveryDate']]);

			// Une liste et non un index par date : chaque rang tient sa propre date d'origine, celle de sa
			// ligne servie, qui porte le sens de son panier (`advanced`). Deux paniers reportés depuis la
			// même date en font deux objets, et `fillWithYear()` doit les remplir tous les deux.
			foreach($eSubscription['cDistributionPostponed'] as $eDistributionPostponed) {
				$cDistributionPostponed[] = $eDistributionPostponed;
			}

			$paymentModes[$eSubscription['paymentMode']] = $eSubscription['paymentMode'];

		}

		DistributionLib::fillWithYear($cDistributionPostponed);

		self::fillPickup($eDistribution, $cSubscription);

		$collator = \L::getCollator(TRUE);

		$eProducer['cSubscription'] = $cSubscription->sort(fn(Subscription $e1, Subscription $e2) => (
			$collator->compare($e1['cCustomerPickup']->first()->getName(), $e2['cCustomerPickup']->first()->getName()) ?:
			($e1['id'] <=> $e2['id'])
		));

		$eProducer['paymentModes'] = array_values($paymentModes);

		// Sans clone : les deux lectures posent leurs valeurs sur les rangs eux-mêmes.
		self::fillWallets($eDistribution, $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription['paymentMode'] === Contract::WALLET, clone: FALSE));
		SaleLib::fillSheetSales($cSubscription->find(fn(Subscription $eSubscription) => $eSubscription['paymentMode'] === Contract::SALE, clone: FALSE), $eDistribution, $eProducer);

		// Sans le client : le moyen « cagnotte » ne paie pas une vente du jour, et le moyen se choisit
		// une fois pour tout le bloc. Ni l'effet de commerce, que l'AMAP n'accepte pas.
		$eProducer['cMethod'] = in_array(Contract::SALE, $paymentModes, TRUE)
			? \payment\MethodLib::getForManualPayment($eProducer['producer'], new \selling\Customer())->find(fn(\payment\Method $eMethod) => SubscriptionPaymentLib::isMethodAccepted($eMethod))
			: new \Collection();

		self::fillPaymentMethods($eProducer, $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription['paymentMode'] === Contract::SALE, clone: FALSE));

		$eProducer['cSubscriptionDistributionAbsent'] = SubscriptionDistributionLib::getAbsentByProducerAndDistribution($eProducer, $eDistribution, self::PROPERTIES_SUBSCRIPTION);
		DistributionLib::fillWithYear($eProducer['cSubscriptionDistributionAbsent']->getColumnCollection('postponedTo'));
		self::fillPickup($eDistribution, $eProducer['cSubscriptionDistributionAbsent']->getColumnCollection('subscription'));

		foreach($eProducer['cSubscriptionDistributionAbsent'] as $eSubscriptionDistribution) {
			$eSubscriptionDistribution['eProducer'] = $eProducer;
		}

	}

	/**
	 * Qui retire le panier de chaque souscription à cette date (`cCustomerPickup`), que la feuille nomme :
	 * le titulaire, son second adhérent quand c'est son jeudi, les deux pour « l'un ou l'autre »
	 * (`Subscription::getPickupCustomers()`), et le titulaire quand il n'en est pas (`eCustomerHolder`).
	 */
	private static function fillPickup(Distribution $eDistribution, \Collection $cSubscription): void {

		SubscriptionDistributionLib::fillPickupDates($cSubscription);

		foreach($cSubscription as $eSubscription) {
			$eSubscription['cCustomerPickup'] = $eSubscription->getPickupCustomers($eDistribution['shopDate']['deliveryDate']);
			$eSubscription['eCustomerHolder'] = SubscriptionDistributionLib::getCustomerHolder($eSubscription, $eSubscription['cCustomerPickup']);
		}

	}

	/**
	 * Les moyens de « Réglé » sur chaque rang réglé à la distribution (`cMethod`) : ceux du bloc,
	 * bornés aux moyens que les contrats de ses ventes à régler acceptent, par la même source que le
	 * panneau de règlement d'une vente (`SaleLib::getPaymentMethodsAcceptedBySales()`), en une requête
	 * pour toute la feuille. Les ventes d'un rang se règlent d'un seul geste, donc le rang accepte
	 * l'union de leurs moyens, comme une vente accepte l'union de ceux de ses contrats, et une seule
	 * vente qui n'en borne aucun laisse au rang tous les moyens du bloc.
	 */
	protected static function fillPaymentMethods(Producer $eProducer, \Collection $cSubscription): void {

		$cSale = new \Collection();

		foreach($cSubscription as $eSubscription) {
			foreach($eSubscription['cSalePayable'] as $eSale) {
				$cSale[$eSale['id']] = $eSale;
			}
		}

		$methodsBySale = SaleLib::getPaymentMethodsAcceptedBySales($cSale);

		foreach($cSubscription as $eSubscription) {

			$methods = [];

			foreach($eSubscription['cSalePayable'] as $eSale) {

				if($methodsBySale[$eSale['id']] === NULL) {
					$methods = NULL;
					break;
				}

				$methods = array_merge($methods, $methodsBySale[$eSale['id']]);

			}

			$eSubscription['cMethod'] = ($methods === NULL)
				? $eProducer['cMethod']
				: $eProducer['cMethod']->find(fn(\payment\Method $eMethod) => in_array($eMethod['id'], $methods, TRUE));

		}

	}

	/**
	 * La cagnotte de chaque souscription réglée par la cagnotte (`eCustomerWallet`), celle de sa fiche
	 * chez le producteur, avec ce qui lui manque pour régler le panier de cette date et tout ce qui le
	 * précède (`WalletLib::getByCustomersAt()`). Deux souscriptions d'une même fiche lisent la même
	 * cagnotte.
	 */
	protected static function fillWallets(Distribution $eDistribution, \Collection $cSubscription): void {

		$customerIds = array_values(array_unique($cSubscription->makeArray(fn(Subscription $eSubscription) => $eSubscription['customerProducer']['id'])));

		$cCustomer = WalletLib::getByCustomersAt($customerIds, $eDistribution['shopDate']['deliveryDate']);

		foreach($cSubscription as $eSubscription) {
			$eSubscription['eCustomerWallet'] = $cCustomer[$eSubscription['customerProducer']['id']];
		}

	}

	/**
	 * Les paniers d'un point de retrait, tous producteurs réunis, un compte par produit dans l'ordre où
	 * les blocs les présentent : ce que le permanencier vérifie en ouvrant les caisses.
	 *
	 * @param \Collection $ccSubscription les rangs du point, indexés par producteur
	 * @return array<int, array{name: string, number: float}>
	 */
	protected static function countBaskets(\Collection $ccSubscription): array {

		$baskets = [];

		foreach($ccSubscription as $cSubscription) {

			foreach($cSubscription as $eSubscription) {

				foreach($eSubscription['cSubscriptionLine'] as $eSubscriptionLine) {

					$productId = $eSubscriptionLine['product']['id'];

					$baskets[$productId] ??= ['name' => $eSubscriptionLine['product']['name'], 'number' => 0.0];
					$baskets[$productId]['number'] += $eSubscriptionLine['numberDistribution'];

				}

			}

		}

		return $baskets;

	}

	/**
	 * Le rang d'une souscription sur la feuille, tel que l'écran le montre : le bloc de son producteur
	 * se lit entier, par la même lecture que la page, et le rang en est tiré. Vide quand la souscription
	 * n'est pas servie sur la date chez ce producteur.
	 */
	public static function getRow(Distribution $eDistribution, Producer $eProducer, int $subscriptionId): Subscription {

		self::fillProducer($eDistribution, $eProducer);

		return $eProducer['cSubscription']->get($subscriptionId, new Subscription());

	}

	/**
	 * Les rangs qu'un geste a changés, relus après l'écriture pour la réponse ciblée, par la même lecture
	 * que la page : la réponse et un rechargement rendent le même HTML.
	 */
	public static function getRows(Distribution $eDistribution, Producer $eProducer, array $subscriptionIds): \Collection {

		self::fillProducer($eDistribution, $eProducer);

		return $eProducer['cSubscription']->find(fn(Subscription $eSubscription) => in_array($eSubscription['id'], $subscriptionIds, TRUE));

	}

}
?>
