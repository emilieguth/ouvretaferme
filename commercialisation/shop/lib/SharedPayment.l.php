<?php
namespace shop;

/**
 * Le paiement par carte d'une commande de boutique collective (chantier stripe, boutiques collectives, lot L3) : une
 * carte saisie une fois, puis une part par producteur, débitées toutes ou libérées toutes. Ce qui parle au
 * prestataire passe par SharedCardLib ; ce qui écrit les règlements et les ventes reste ici.
 *
 * La commande naît au panier, commune et ventes, sans règlement ni courriel. Chaque part s'écrit en règlement
 * `NOT_PAID` de la vente de son producteur, avant toute réservation : une tentative se retrouve par ses règlements
 * quoi qu'il arrive au processus. L'état d'une part ne s'écrit que sous le verrou de la commande commune et de ses
 * ventes (`lock()`), par `release()` ou par le prélèvement (`SharedCardLib::charge()`).
 *
 * Une erreur du prestataire arrive en `payment\PartnerException` : elle garde ce qui est écrit (`fail()`), et une
 * part qui ne se tranche pas garde son règlement ouvert.
 */
class SharedPaymentLib {

	use \Notifiable;

	// Une part plus ancienne appartient à une tentative abandonnée, libérée avant d'en ouvrir une autre
	const PART_DELAY = 3600;

	// Une réservation tient 7 jours chez le prestataire : une heure plus tard, une part qui ne se lit pas ne se débite plus,
	// et la tentative se défait sans elle (`expire()`)
	const UNREAD_DELAY = 7 * 86400 + 3600;

	// L'état de la dernière tentative d'une commande au panier (`getAttemptStatus()`)
	const ATTEMPT_OPEN = 'open';
	const ATTEMPT_FAILED = 'failed';

	/**
	 * La carte est proposée par la boutique : drapeau ouvert, carte activée, carte saisissable chez le prestataire
	 * (`SharedCardLib::isOffered()`), et chaque producteur relié en 1 clic. Tout se relit, `paymentCard` à oui ne
	 * prouvant pas que les producteurs le sont encore. Une boutique qui laisse commander au poids ne la propose pas : la
	 * carte débiterait un montant que la pesée changera, ce que refuse aussi une boutique personnelle
	 * (`Shop::isApproximate()`).
	 */
	public static function isCardOffered(Shop $eShop): bool {

		$eShop->expects(['id', 'shared', 'structure']);

		if(
			$eShop->acceptSharedCard() === FALSE or
			SharedCardLib::isOffered() === FALSE
		) {
			return FALSE;
		}

		$eShopRead = Shop::model()
			->select('paymentCard', 'approximate')
			->whereId($eShop)
			->get();

		if(
			$eShopRead->empty() or
			$eShopRead['paymentCard'] === FALSE or
			$eShopRead['approximate']
		) {
			return FALSE;
		}

		ShareLib::clearCache($eShop);

		return ShareLib::isCardLinked($eShop);

	}

	/**
	 * La carte paie cette commande : proposée par la boutique, et chaque vente peut recevoir sa part. Le prestataire
	 * refuse une part sous son minimum (`SharedCardLib::getCardMinimum()`), et le règlement d'une part porte le moyen Carte
	 * bancaire de son producteur, comme le webhook le lit. Un moyen désactivé ne refuse pas : relier son compte suffit.
	 */
	public static function isCardPayable(Shop $eShop, \Collection $cSale): bool {

		if(
			$cSale->empty() or
			self::isCardOffered($eShop) === FALSE
		) {
			return FALSE;
		}

		$minimum = SharedCardLib::getCardMinimum();

		foreach($cSale as $eSale) {

			if(
				$eSale['priceIncludingVat'] < $minimum or
				\payment\ConnectedAccountLib::isConnectedAccount($eSale['structure']) === FALSE or
				\payment\MethodLib::getByFqn($eSale['structure'], \payment\MethodLib::ONLINE_CARD)->empty()
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	/**
	 * Les règlements des parts d'une commande, ouverts ou débités. Une part en échec est close : libérée chez le
	 * prestataire, elle ne compte plus dans une tentative. Les ventes annulées par leur producteur sont lues aussi :
	 * une part déjà débitée sur l'une d'elles tranche la tentative, que `release()` ne peut alors plus libérer.
	 */
	public static function getParts(\selling\Sale $eSaleShared): \Collection {

		return \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereSale('IN', new \selling\SaleModel()
				->select('id')
				->whereSharedParent($eSaleShared)
				->getSql())
			->whereExternalId('LIKE', 'pi\_%')
			->whereOnlineCheckoutId(NULL)
			->whereStatus('IN', [\payment\Payment::NOT_PAID, \payment\Payment::PAID])
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * La dernière tentative de carte d'une commande, lue sans verrou pour la page de confirmation : `ATTEMPT_OPEN` tant
	 * qu'une part n'est ni débitée ni libérée, `ATTEMPT_FAILED` quand ses parts sont toutes libérées, NULL sans
	 * tentative. Une commande payée se lit sur son état de paiement.
	 */
	public static function getAttemptStatus(\selling\Sale $eSaleShared, \Collection $cSale): ?string {

		if(
			$cSale->empty() or
			$eSaleShared['paymentStatus'] === \selling\Sale::PAID
		) {
			return NULL;
		}

		$cPayment = \payment\Payment::model()
			->select('status')
			->whereSale('IN', $cSale)
			->whereExternalId('LIKE', 'pi\_%')
			->whereOnlineCheckoutId(NULL)
			->getCollection();

		if($cPayment->find(fn($ePayment) => $ePayment['status'] === \payment\Payment::NOT_PAID)->notEmpty()) {
			return self::ATTEMPT_OPEN;
		}

		if($cPayment->find(fn($ePayment) => $ePayment['status'] === \payment\Payment::FAILED)->notEmpty()) {
			return self::ATTEMPT_FAILED;
		}

		return NULL;

	}

	/**
	 * Verrouille la commande commune et ses ventes, dans l'ordre de leur identifiant : le même verrou dans chaque geste
	 * qui touche une tentative (prélèvement, modification, annulation, règlement en direct, expiration), pour que deux
	 * gestes ne s'interbloquent pas. À appeler en tête d'une transaction.
	 *
	 * @return array{0: \selling\Sale, 1: \Collection} La commande commune relue, et ses ventes en cours indexées par identifiant
	 */
	public static function lock(\selling\Sale $eSaleShared): array {

		$id = \selling\Sale::model()->format($eSaleShared['id']);

		$cSaleLocked = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->where('m1.id = '.$id.' OR m1.sharedParent = '.$id)
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection(index: 'id');

		$eSaleShared = $cSaleLocked[$eSaleShared['id']] ?? new \selling\Sale();

		$cSale = $cSaleLocked->find(fn(\selling\Sale $eSale) => (
			$eSale->isShared() === FALSE and
			in_array($eSale['preparationStatus'], SaleLib::getValidStatuses(), TRUE)
		));

		return [$eSaleShared, $cSale];

	}

	/**
	 * Ferme la tentative ouverte d'une commande qui n'appartient plus au client : elle change, s'annule, se règle en
	 * direct ou expire. Sous le verrou de `lock()`. `SharedCardLib::conclude()` libère chaque part, sauf si
	 * l'une est déjà débitée : alors tout se débite et la commande est payée (`settle()`).
	 *
	 * L'appelant ne poursuit son geste que sur `CANCELED`, les règlements des parts étant alors en échec. Sur une autre
	 * issue, il le refuse. Une `payment\PartnerException` traverse : rien n'est supprimé, et un nouvel appel reprend
	 * là où celui-ci s'est arrêté.
	 *
	 * Une commande que le verrou relit payée a déjà été réglée (`settle()`) : un geste qui a jugé la commande
	 * modifiable avant de prendre le verrou est refusé, sans que le règlement ni les courriels soient refaits.
	 *
	 * `$signal` à FALSE tait l'issue qui ne se tranche pas : `expire()` la signale lui-même, une seule fois, alors
	 * qu'il la relit chaque heure.
	 */
	public static function release(\selling\Sale $eSaleShared, \Collection $cSale, bool $signal = TRUE): string {

		if($eSaleShared['paymentStatus'] === \selling\Sale::PAID) {
			return SharedCardLib::CAPTURED;
		}

		$cPayment = self::getParts($eSaleShared);

		if($cPayment->empty()) {
			return SharedCardLib::CANCELED;
		}

		$outcome = SharedCardLib::conclude($cPayment, TRUE);

		switch($outcome) {

			case SharedCardLib::CANCELED :

				foreach($cPayment as $ePayment) {
					\payment\PaymentOnlineLib::failByPaymentIntentId(self::getPartSale($cSale, $ePayment), $ePayment['externalId']);
				}

				break;

			case SharedCardLib::CAPTURED :
				self::settle($eSaleShared, $cSale, $cPayment);

				// La boutique comme la lit sa page publique, avec la structure qui signe les courriels
				$eShop = ShopLib::getById($eSaleShared['shop']);
				$eShop['structure'] = \structure\StructureLib::getById($eShop['structure']);

				self::notifyPaid($eShop, DateLib::getById($eSaleShared['shopDate']), $eSaleShared, $cSale);
				break;

			default :
				if($signal) {
					trigger_error('Card attempt of shared sale #'.$eSaleShared['id'].' is '.$outcome, E_USER_WARNING);
				}
				break;

		}

		return $outcome;

	}

	/**
	 * La tentative ouverte d'une commande que le client modifie ou annule, fermée dans la transaction de l'appelant,
	 * qui a lu les connexions avant de l'ouvrir (`SharedCardLib::readConnections()`). Sur FALSE, l'appelant valide sa
	 * transaction et refuse son geste : la tentative a été débitée, ou ne s'est pas tranchée. Le prestataire marque
	 * alors sur sa connexion un refus du jeton d'un producteur, et la validation le garde. Sans prestataire déclaré, une
	 * tentative ouverte ne se tranche pas, et le geste est refusé.
	 */
	public static function closeAttempt(\selling\Sale $eSaleShared): bool {

		[$eSaleShared, $cSale] = self::lock($eSaleShared);

		try {
			return (self::release($eSaleShared, $cSale) === SharedCardLib::CANCELED);
		} catch(\payment\PartnerException $e) {
			trigger_error('Card attempt of shared sale #'.$eSaleShared['id'].' not released: '.$e->getMessage(), E_USER_WARNING);
			return FALSE;
		}

	}

	/**
	 * Toutes les parts sont débitées : chaque vente reçoit son règlement et est confirmée, et la commande commune est
	 * payée. Son montant réglé (`paymentAmount`) reste celui de ses ventes, qui portent les règlements. Les courriels
	 * partent de l'appelant (`notifyPaid()`), quel que soit le geste qui a fermé la tentative.
	 *
	 * Chaque règlement porte le montant que le prestataire a débité (`SharedCardLib::getAmountReceived()`), relu part
	 * par part, et non le prix de sa vente : c'est ce que le client a payé. Une part déjà payée n'est pas relue, ce qui
	 * rend un nouvel appel sans effet sur elle.
	 */
	public static function settle(\selling\Sale $eSaleShared, \Collection $cSale, \Collection $cPayment): void {

		foreach($cPayment as $ePayment) {

			if($ePayment['status'] === \payment\Payment::PAID) {
				continue;
			}

			$eSale = self::getPartSale($cSale, $ePayment);

			$amount = SharedCardLib::getAmountReceived($ePayment);

			if(\payment\PaymentOnlineLib::payByPaymentIntentId($eSale, $ePayment['externalId'], $amount)) {
				\selling\HistoryLib::createByElement($eSale, 'shop-payment-succeeded', 'Stripe payment intent #'.$ePayment['externalId']);
			}

		}

		foreach($cSale as $eSale) {

			if($eSale['preparationStatus'] === \selling\Sale::BASKET) {
				$eSale['preparationStatus'] = \selling\Sale::CONFIRMED;
				\selling\SaleLib::update($eSale, ['preparationStatus']);
			}

		}

		$eSaleShared['preparationStatus'] = \selling\Sale::CONFIRMED;
		\selling\SaleLib::update($eSaleShared, ['preparationStatus']);

		// Sans `SaleLib::update()` : une vente payée y est sécurisée puis recalculée sur ses articles, et la commande
		// commune, qui n'en porte aucun, y perdrait son montant
		$eSaleShared->merge([
			'paymentStatus' => \selling\Sale::PAID,
			'paidAt' => \Clock::date()
		]);

		\selling\Sale::model()
			->select('paymentStatus', 'paidAt')
			->update($eSaleShared);

	}

	/**
	 * Le client règle chaque producteur en direct : la tentative ouverte est fermée, puis chaque vente reçoit le
	 * règlement direct que la boutique lui aurait donné sans la carte (`SaleLib::autoCreatePayment()`), et la commande
	 * est confirmée, comme une commande passée sans carte.
	 *
	 * @return bool FALSE si la tentative n'a pas pu être fermée, ou si elle a été débitée entre-temps
	 */
	public static function confirmDirect(Shop $eShop, Date $eDate, \selling\Sale $eSaleShared, \Collection $cItem): bool {

		$connections = SharedCardLib::readConnections($eSaleShared);

		\selling\Sale::model()->beginTransaction();

		try {

			[$eSaleShared, $cSale] = self::lock($eSaleShared);

			if(
				$eSaleShared->empty() or
				$eSaleShared['preparationStatus'] !== \selling\Sale::BASKET
			) {
				\selling\Sale::model()->commit();
				return ($eSaleShared->notEmpty() and $eSaleShared['paymentStatus'] !== \selling\Sale::PAID);
			}

			if(self::release($eSaleShared, $cSale) !== SharedCardLib::CANCELED) {
				\selling\Sale::model()->commit();
				return FALSE;
			}

			$ccItem = $cItem->reindex(['sale']);

			foreach($cSale as $eSale) {

				\payment\PaymentTransactionLib::deleteAll($eSale);

				$eSale->merge([
					'shop' => $eShop,
					'shopDate' => $eDate,
					'cItem' => $ccItem[$eSale['id']] ?? new \Collection()
				]);

				SaleLib::autoCreatePayment($eSale['structure'], $eShop, $eSale);

			}

			$eSaleShared['preparationStatus'] = \selling\Sale::CONFIRMED;
			\selling\SaleLib::update($eSaleShared, ['preparationStatus']);

			$eSaleShared->merge([
				'shop' => $eShop,
				'shopDate' => $eDate,
				'shopPoint' => PointLib::getById($eSaleShared['shopPoint'])
			]);

			$group = TRUE;
			self::notify('saleConfirmed', $eSaleShared, $cItem, $group);

		} catch(\Throwable $e) {
			self::fail($e, $connections);
			throw $e;
		}

		\selling\Sale::model()->commit();

		return TRUE;

	}

	/**
	 * Avant la transaction de la fermeture d'une structure (`\structure\StructureLib::close()`) : chaque commande
	 * collective en cours de paiement où elle organise ou vend se dénoue tant que sa connexion au prestataire existe,
	 * que l'observateur `payment` de `closeStructure` supprime. Chaque dénouement valide sous son propre verrou
	 * (arbitrage 14 de L4-suites). Une erreur du prestataire, ou son absence, arrête la fermeture avant sa transaction :
	 * une seconde fermeture reprend.
	 */
	public static function expireByStructure(\structure\Structure $eStructure): void {

		// Comme `StructureObserverLib::closeStructure()` : une AMAP fermée garde sa boutique, sa connexion et ce qui court
		if($eStructure->isAmap()) {
			return;
		}

		try {

			foreach(self::getOpenByStructure($eStructure) as $eSaleShared) {
				self::expireNow($eSaleShared, $eStructure);
			}

		} catch(\payment\PartnerException $e) {

			// Une erreur du prestataire se journalise ; un prestataire retiré pendant la tentative n'en est pas une
			if($e->getPrevious() !== NULL) {
				\dev\ErrorPhpLib::handle($e);
			}

			throw new \FailAction('shop\Shop::closeSharedCard');
		}

	}

	/**
	 * L'expiration d'une commande collective restée au panier (`SaleLib::cancelExpired()`), traitée une fois pour la
	 * commande commune et ses ventes, sous le verrou de `lock()` puis relue. Une tentative ouverte est d'abord fermée
	 * (`release()`) : libérée, la commande expire comme une autre ; débitée, elle est payée et confirmée, et
	 * l'organisatrice apprend un débit arrivé après la livraison. Une autre erreur défait tout et traverse.
	 *
	 * Une tentative que tout ou rien ne peut plus tenir (une part débitée à côté d'une part refusée ou libérée) se
	 * défait au même passage (`unwind()`). Une part qui ne se lit pas, ou une erreur du prestataire, laisse la commande au
	 * panier et le prochain passage reprend, jusqu'à `UNREAD_DELAY` après la plus ancienne part ouverte : la tentative
	 * se défait alors sans les parts qui ne se lisent toujours pas.
	 *
	 * La commande expire avant la date de livraison, et s'annule après, comme celles que la fermeture du créneau
	 * annule (`DateLib::close()`).
	 */
	public static function expire(\selling\Sale $eSaleShared): void {
		self::expireAttempt($eSaleShared, FALSE, new \structure\Structure());
	}

	/**
	 * La commande d'une structure qui quitte Ouvretaferme (`expireByStructure()`), dénouée
	 * tout de suite, sans attendre son expiration (arbitrage 14 de L4-suites). La tentative est tranchée comme au
	 * dernier passage d'`expire()` : la connexion de cette structure disparaît avec la fermeture, plus rien ne lirait
	 * ses parts ensuite. Le client apprend que cette structure a quitté Ouvretaferme, et l'organisatrice aussi quand
	 * c'est un producteur qui s'en va.
	 *
	 * Seule une tentative encore ouverte se dénoue : une tentative déjà débitée en entier se règle et la commande reste
	 * confirmée et payée, comme à l'expiration (arbitrage 17). Une erreur que le dénouement n'a pas rattrapée traverse,
	 * après `fail()`, au lieu de laisser la commande au panier comme `expire()` : elle arrête la fermeture avant sa
	 * transaction, la structure garde sa connexion, et une seconde fermeture reprend.
	 */
	public static function expireNow(\selling\Sale $eSaleShared, \structure\Structure $eStructureLeaving): void {
		self::expireAttempt($eSaleShared, TRUE, $eStructureLeaving);
	}

	private static function expireAttempt(\selling\Sale $eSaleShared, bool $now, \structure\Structure $eStructureLeaving): void {

		$connections = SharedCardLib::readConnections($eSaleShared);

		\selling\Sale::model()->beginTransaction();

		try {

			[$eSaleShared, $cSale] = self::lock($eSaleShared);

			$cSaleExpired = \selling\Sale::model()
				->select(\selling\Sale::getSelection())
				->whereId('IN', [$eSaleShared['id'], ...$cSale->getIds()])
				->wherePreparationStatus(\selling\Sale::BASKET)
				->whereExpiresAt('<', new \Sql('NOW()'), if: $now === FALSE)
				->sort(['id' => SORT_ASC])
				->getCollection();

			if($cSaleExpired->empty()) {
				\selling\Sale::model()->commit();
				return;
			}

			$paid = ($eSaleShared['paymentStatus'] === \selling\Sale::PAID);

			$cPaymentOpen = self::getParts($eSaleShared)->find(fn(\payment\Payment $ePayment) => $ePayment['status'] === \payment\Payment::NOT_PAID);
			$age = $cPaymentOpen->empty() ? 0 : \Clock::timestamp() - min(array_map(strtotime(...), $cPaymentOpen->getColumn('createdAt')));

			// Le premier passage suit d'une heure la dernière réservation (`SharedCardLib::charge()`)
			$first = ($age < 2 * self::PART_DELAY);
			$final = ($now or $age >= self::UNREAD_DELAY);

			try {
				$outcome = self::release($eSaleShared, $cSale, $first);
			} catch(\payment\PartnerException $e) {

				if($final === FALSE) {

					if($first) {
						trigger_error('Card attempt of shared sale #'.$eSaleShared['id'].' not released: '.$e->getMessage(), E_USER_WARNING);
					}

					\selling\Sale::model()->commit();
					return;

				}

				$outcome = NULL;

			}

			switch($outcome) {

				case SharedCardLib::CANCELED :

					$closed = $cSaleExpired->find(fn(\selling\Sale $eSale) => $eSale->is($eSaleShared))->notEmpty();

					$cSaleKept = self::close($eSaleShared, $cSaleExpired);

					// Une tentative libérée en entier ne prévient personne, sauf quand une structure s'en va
					if($closed and $eStructureLeaving->notEmpty()) {
						self::notifyUnwound($eSaleShared, self::getLeavingEntries($cSale, $eStructureLeaving), $eStructureLeaving, $cSaleExpired, $cSaleKept);
					}

					break;

				case SharedCardLib::CAPTURED :

					if(
						$paid === FALSE and
						self::isDelivered($eSaleShared)
					) {
						self::notifyPaidLate($eSaleShared);
					}

					break;

				default :
					self::unwind($eSaleShared, $cSale, $cSaleExpired, $first, $final, $now, $eStructureLeaving);
					break;

			}

		} catch(\Throwable $e) {

			self::fail($e, $connections);

			// Le passage suivant ne reprend une erreur du prestataire que pour `expire()` : sous `$now`, la connexion part avec la fermeture
			if(
				$now or
				$e instanceof \payment\PartnerException === FALSE
			) {
				throw $e;
			}

			trigger_error('Card attempt of shared sale #'.$eSaleShared['id'].' not released: '.$e->getMessage(), E_USER_WARNING);
			return;

		}

		\selling\Sale::model()->commit();

	}

	/**
	 * Défait la tentative d'une commande qui expire (`SharedCardLib::unwind()`) : chaque part libérée ou
	 * remboursée passe en échec. Une part qui ne se lit pas, ou dont le remboursement a échoué, garde son règlement
	 * ouvert : rien ne dit que le client n'a pas été débité, et c'est son producteur qu'il contacte. La commande ne se
	 * clôt pas tant qu'une part ne se lit pas, sauf au bout de `UNREAD_DELAY` (`$final`).
	 *
	 * Le client et l'organisatrice reçoivent un mail quand la commande commune quitte le panier, ce qui n'arrive
	 * qu'une fois : un passage suivant la relit close et sort avant (`expire()`).
	 */
	private static function unwind(\selling\Sale $eSaleShared, \Collection $cSale, \Collection $cSaleExpired, bool $first, bool $final, bool $now, \structure\Structure $eStructureLeaving): void {

		$cPayment = self::getParts($eSaleShared);

		try {
			$outcomes = SharedCardLib::unwind($cPayment, $final);
		} catch(\payment\PartnerException $e) {

			// Sans passage suivant sous `$now` : l'erreur traverse `expireAttempt()` et arrête la fermeture
			if($now) {
				throw $e;
			}

			if($first) {
				trigger_error('Card attempt of shared sale #'.$eSaleShared['id'].' not unwound: '.$e->getMessage(), E_USER_WARNING);
			}

			return;

		}

		// Une part qui ne se lit pas encore : la tentative attend
		if($outcomes === NULL) {
			return;
		}

		$cEntry = new \Collection();
		$position = 0;

		foreach($cPayment as $ePayment) {

			$eSale = self::getPartSale($cSale, $ePayment);

			switch($outcomes[$position++]) {

				case SharedCardLib::PART_RELEASED :
				case SharedCardLib::PART_REFUNDED :

					// Un règlement que `settle()` a passé payé avant de s'interrompre repasse en échec : le client est remboursé
					if($ePayment['status'] === \payment\Payment::PAID) {

						if(\payment\PaymentOnlineLib::unpayByPaymentIntentId($eSale, $ePayment['externalId']) === FALSE) {
							trigger_error('Paid payment #'.$ePayment['id'].' of shared sale #'.$eSaleShared['id'].' unwound and left paid', E_USER_WARNING);
						}

						// La vente sécurisée se recalcule à son expiration (`close()`) sur ce qu'elle porte : elle doit porter le paiement défait
						foreach($cSaleExpired as $eSaleExpired) {
							if($eSaleExpired->is($eSale)) {
								$eSaleExpired->merge($eSale->extracts(['paymentStatus', 'paymentAmount', 'paidAt']));
							}
						}

					} else {
						\payment\PaymentOnlineLib::failByPaymentIntentId($eSale, $ePayment['externalId']);
					}

					$unwound = '';
					break;

				case SharedCardLib::PART_REFUND_FAILED :
					$unwound = 'refundFailed';
					break;

				default :
					\selling\HistoryLib::createByElement($eSale, 'shop-payment-unread', 'Stripe payment intent #'.$ePayment['externalId'], ePayment: $ePayment);
					$unwound = 'unread';
					break;

			}

			$eStructure = clone \structure\StructureLib::getById($ePayment['structure']);
			$eStructure->merge([
				'sharedUnwound' => $unwound,
				// Un règlement ouvert ne porte pas encore de montant : la part a été réservée au prix de la vente
				'sharedAmount' => $ePayment['amountIncludingVat'] ?? $eSale['priceIncludingVat'],
				'sharedUnlinked' => SharedCardLib::isUnlinked($eStructure),
				'sharedLeft' => $eStructure->is($eStructureLeaving)
			]);

			$cEntry[] = $eStructure;

		}

		if($cEntry->find(fn(\structure\Structure $eStructure) => $eStructure['sharedUnwound'] !== '')->notEmpty()) {
			trigger_error('Card attempt of shared sale #'.$eSaleShared['id'].' unwound with an open part', E_USER_WARNING);
		}

		$closed = $cSaleExpired->find(fn(\selling\Sale $eSale) => $eSale->is($eSaleShared))->notEmpty();

		$cSaleKept = self::close($eSaleShared, $cSaleExpired);

		if($closed) {
			self::notifyUnwound($eSaleShared, $cEntry, $eStructureLeaving, $cSaleExpired, $cSaleKept);
		}

	}

	/**
	 * Les ventes qui quittent le panier : expirées avant la livraison, annulées après, comme par `DateLib::close()`.
	 * Celle qui porte la part due d'une souscription d'AMAP reste confirmée, sans ses achats en plus.
	 *
	 * @return \Collection Les ventes gardées (`SaleLib::keepSubscriptionDue()`)
	 */
	private static function close(\selling\Sale $eSaleShared, \Collection $cSaleExpired): \Collection {

		[$cSaleExpired, $cSaleKept] = SaleLib::keepSubscriptionDue($cSaleExpired);

		if(self::isDelivered($eSaleShared)) {
			\selling\SaleLib::updatePreparationStatusCollection($cSaleExpired, \selling\Sale::CANCELED);
			return $cSaleKept;
		}

		foreach($cSaleExpired as $eSale) {

			$cItem = \selling\ItemLib::getBySale($eSale);

			\selling\SaleLib::updatePreparationStatus($eSale, \selling\Sale::EXPIRED);

			\catalog\OfferLib::addAvailable($cItem);

		}

		return $cSaleKept;

	}

	private static function isDelivered(\selling\Sale $eSaleShared): bool {

		$eDate = DateLib::getById($eSaleShared['shopDate']);

		return (
			$eDate['deliveryDate'] !== NULL and
			$eDate['deliveryDate'] < \Clock::date()
		);

	}

	/**
	 * Le client et l'organisatrice apprennent que la commande n'a pas été validée. `$cEntry` porte une entrée par
	 * part, dans l'ordre des parts : la structure qui l'encaisse, ce qui en reste ouvert (`sharedUnwound` : `unread`,
	 * `refundFailed`, ou vide), le montant de la part quand elle reste ouverte (`sharedAmount`), si son producteur a
	 * délié son compte (`sharedUnlinked`) et s'il quitte Ouvretaferme (`sharedLeft`). La structure de la boutique porte
	 * aussi `sharedLeft`, quand c'est l'organisatrice qui s'en va.
	 *
	 * Quand la part due d'une souscription d'AMAP reste à régler (`$cSaleKept`, parmi les ventes sorties du panier
	 * `$cSaleExpired`), le client apprend plutôt que ses achats en plus sont retirés, et lesquels : ceux des autres
	 * ventes sorties du panier, et ceux retirés des ventes gardées.
	 */
	private static function notifyUnwound(\selling\Sale $eSaleShared, \Collection $cEntry, \structure\Structure $eStructureLeaving, \Collection $cSaleExpired, \Collection $cSaleKept): void {

		$eShop = ShopLib::getById($eSaleShared['shop']);

		$eShop['structure'] = clone \structure\StructureLib::getById($eShop['structure']);
		$eShop['structure']['sharedLeft'] = $eShop['structure']->is($eStructureLeaving);

		$eSaleShared->merge([
			'shop' => $eShop,
			'shopDate' => DateLib::getById($eSaleShared['shopDate'])
		]);

		$cItemRemoved = new \Collection();

		if($cSaleKept->notEmpty()) {

			$cItemRemoved->mergeCollection(\selling\ItemLib::getBySales($cSaleExpired->find(fn(\selling\Sale $eSale) => $cSaleKept->find(fn(\selling\Sale $eSaleKept) => $eSaleKept->is($eSale))->empty())));

			$cSaleKept = self::getKept($cSaleKept);

			foreach($cSaleKept as $eSaleKept) {
				$cItemRemoved->mergeCollection($eSaleKept['cItemRemoved']);
			}

		}

		self::notify('sharedCardUnwound', $eSaleShared, $cEntry, $cSaleKept, $cItemRemoved);

	}

	/**
	 * Les ventes gardées telles que le courriel les lit : leur montant relu après les lignes retirées, leur producteur
	 * et le nom du contrat de chacun de leurs paniers.
	 */
	private static function getKept(\Collection $cSaleKept): \Collection {

		$cSale = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId('IN', $cSaleKept)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

		$cItemSubscription = \selling\Item::model()
			->select([
				'sale',
				'subscription' => ['contract' => ['name']]
			])
			->whereSale('IN', $cSale)
			->whereSubscription('!=', NULL)
			->getCollection();

		foreach($cSale as $eSale) {

			$eSale->merge([
				'structure' => \structure\StructureLib::getById($eSale['structure']['id']),
				'cItemRemoved' => $cSaleKept->find(fn(\selling\Sale $eSaleKept) => $eSaleKept->is($eSale))->first()['cItemRemoved'],
				'contracts' => array_values(array_unique($cItemSubscription
					->find(fn(\selling\Item $eItem) => $eItem['sale']->is($eSale))
					->makeArray(fn(\selling\Item $eItem) => $eItem['subscription']['contract']['name'])))
			]);

		}

		return $cSale;

	}

	// Une entrée par vente de la commande, pour une tentative libérée en entier : rien n'est resté ouvert
	private static function getLeavingEntries(\Collection $cSale, \structure\Structure $eStructureLeaving): \Collection {

		$cEntry = new \Collection();

		foreach($cSale as $eSale) {

			$eStructure = clone \structure\StructureLib::getById($eSale['structure']['id']);
			$eStructure->merge([
				'sharedUnwound' => '',
				'sharedAmount' => NULL,
				'sharedUnlinked' => FALSE,
				'sharedLeft' => $eStructure->is($eStructureLeaving)
			]);

			$cEntry[] = $eStructure;

		}

		return $cEntry;

	}

	private static function notifyPaidLate(\selling\Sale $eSaleShared): void {

		$eShop = ShopLib::getById($eSaleShared['shop']);
		$eShop['structure'] = \structure\StructureLib::getById($eShop['structure']);

		$eSaleShared->merge([
			'shop' => $eShop,
			'shopDate' => DateLib::getById($eSaleShared['shopDate'])
		]);

		self::notify('sharedCardPaidLate', $eSaleShared);

	}

	/**
	 * Les commandes collectives d'un créneau restées au panier avec une part ouverte, que la fermeture du créneau
	 * tranche d'abord (`DateLib::close()`).
	 */
	public static function getOpenByDate(Date $eDate): \Collection {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereShopDate($eDate)
			->whereProfile(\selling\Sale::SHARED)
			->wherePreparationStatus(\selling\Sale::BASKET)
			->where('m1.id IN ('.self::getOpenSql().')')
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les commandes collectives restées au panier avec une part ouverte, dont la structure organise la boutique ou porte
	 * une vente, que sa fermeture dénoue d'abord (`expireByStructure()`).
	 */
	public static function getOpenByStructure(\structure\Structure $eStructure): \Collection {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereProfile(\selling\Sale::SHARED)
			->wherePreparationStatus(\selling\Sale::BASKET)
			->where('m1.id IN ('.self::getOpenSql().')')
			->where('(m1.structure = '.$eStructure['id'].' OR m1.id IN ('.new \selling\SaleModel()
				->select('sharedParent')
				->whereStructure($eStructure)
				->whereSharedParent('!=', NULL)
				->getSql().'))')
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les ventes d'un créneau que sa fermeture n'annule pas : une commande collective restée au panier avec une part
	 * ouverte, ses ventes comprises, et une vente collective dont la tentative n'a pas encore expiré. Le passage de
	 * `SaleLib::cancelExpired()` les reprend.
	 *
	 * @return list<int>
	 */
	public static function getKeptByDate(Date $eDate): array {

		$open = self::getOpenSql();

		return \selling\Sale::model()
			->select('id')
			->whereShopDate($eDate)
			->wherePreparationStatus(\selling\Sale::BASKET)
			->where('
				(m1.profile = '.\selling\Sale::model()->format(\selling\Sale::SHARED).' AND m1.id IN ('.$open.')) OR
				m1.sharedParent IN ('.$open.') OR
				((m1.profile = '.\selling\Sale::model()->format(\selling\Sale::SHARED).' OR m1.sharedParent IS NOT NULL) AND m1.expiresAt > NOW())
			')
			->getColumn('id');

	}

	// Les commandes communes dont une vente garde une part ouverte
	private static function getOpenSql(): string {

		return new \selling\SaleModel()
			->select('sharedParent')
			->whereSharedParent('!=', NULL)
			->where('id IN ('.new \payment\PaymentModel()
				->select('sale')
				->whereExternalId('LIKE', 'pi\_%')
				->whereOnlineCheckoutId(NULL)
				->whereStatus(\payment\Payment::NOT_PAID)
				->getSql().')')
			->getSql();

	}

	public static function notifyPaid(Shop $eShop, Date $eDate, \selling\Sale $eSaleShared, \Collection $cSale): void {

		$ePoint = PointLib::getById($eSaleShared['shopPoint']);
		$cItemAll = new \Collection();

		foreach($cSale as $eSale) {

			$cItem = \selling\ItemLib::getBySale($eSale);
			$cItemAll->mergeCollection($cItem);

			$eSale->merge([
				'shop' => $eShop,
				'shopDate' => $eDate,
				'shopPoint' => $ePoint,
				'cPayment' => \payment\PaymentTransactionLib::getAll($eSale)
			]);

			$group = FALSE;
			self::notify('saleConfirmed', $eSale, $cItem, $group);

		}

		// Le mail du client nomme le montant que chaque producteur a reçu (`mail\CustomizeUi::getShopVariables()`)
		$eSaleShared->merge([
			'shop' => $eShop,
			'shopDate' => $eDate,
			'shopPoint' => $ePoint,
			'cSale' => $cSale
		]);

		$group = TRUE;
		self::notify('saleConfirmed', $eSaleShared, $cItemAll, $group);

	}

	/**
	 * Une transaction défaite par une erreur : une erreur du prestataire garde ce qui est écrit, les parts créées chez
	 * lui gardant ainsi leur règlement ; une autre erreur défait tout, et une connexion que le prestataire a refusée
	 * pendant la transaction se marque de nouveau perdue (`SharedCardLib::markLost()`), sur les connexions lues avant
	 * elle (`SharedCardLib::readConnections()`).
	 */
	public static function fail(\Throwable $e, \Collection $connections): void {

		if($e instanceof \payment\PartnerException) {
			\selling\Sale::model()->commit();
			return;
		}

		\selling\Sale::model()->rollBack();

		SharedCardLib::markLost($connections);

	}

	// La vente d'une part, que son producteur a pu annuler : elle n'est plus parmi les ventes en cours, et `lock()` l'a verrouillée avec elles
	public static function getPartSale(\Collection $cSale, \payment\Payment $ePayment): \selling\Sale {

		if($cSale->offsetExists($ePayment['sale']['id'])) {
			return $cSale[$ePayment['sale']['id']];
		}

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($ePayment['sale'])
			->get();

	}

	// Les ventes en cours de la commande, lues sans verrou
	public static function getSales(\selling\Sale $eSaleShared): \Collection {

		return \selling\Sale::model()
			->select(['id', 'structure', 'priceIncludingVat'])
			->whereSharedParent($eSaleShared)
			->wherePreparationStatus('IN', SaleLib::getValidStatuses())
			->getCollection(index: 'id');

	}

}
?>
