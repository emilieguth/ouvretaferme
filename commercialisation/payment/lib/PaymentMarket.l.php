<?php
namespace payment;

class PaymentMarketLib {

	const HANDLED_CASH = 'cash';
	const HANDLED_BANK = 'bank';
	const HANDLED_IGNORED = 'ignored';
	const HANDLED_ACCOUNTING = 'accounting';

	/**
	 * Règle la vente au jour `$paidAt`, aujourd'hui par défaut. Une vente envoyée entière par un appareil se règle
	 * le jour où elle a été vendue, qui peut précéder celui où elle arrive.
	 */
	public static function pay(\selling\Sale $eSale, ?string $paidAt = NULL): void {

		if($eSale->isMarketSale() === FALSE) {
			throw new \UnsupportedException();
		}

		\selling\Sale::model()->beginTransaction();

			$paidAt ??= \Clock::date();

			$cPayment = PaymentTransactionLib::getAll($eSale);

			PaymentTransactionLib::withRecalculate(FALSE);

				foreach($cPayment as $ePayment) {

					if($ePayment['status'] === Payment::NOT_PAID) {

						$ePayment['status'] = Payment::PAID;
						$ePayment['paidAt'] = $paidAt;

						PaymentLib::update($ePayment, ['status', 'paidAt']);

					}

				}

			PaymentTransactionLib::withRecalculate(TRUE);

			PaymentTransactionLib::recalculate($eSale, $cPayment);

		\selling\Sale::model()->commit();

	}

	public static function unpay(\selling\Sale $eSale): void {

		if($eSale->isMarketSale() === FALSE) {
			throw new \UnsupportedException();
		}

		\selling\Sale::model()->beginTransaction();

			$paidAt = \Clock::date();

			$cPayment = PaymentTransactionLib::getAll($eSale);

			PaymentTransactionLib::withRecalculate(FALSE);

				foreach($cPayment as $ePayment) {

					// `SaleLib::updatePreparationStatus()` refuse déjà la vente (`applyHasPaymentCollected()`) : la garde tient
					// pour un appelant qui ne l'aurait pas interrogée. Un règlement seulement pointé passe, et perd son pointage
					if(
						$ePayment['updatable'] === FALSE or
						$ePayment->isAttested()
					) {
						throw new \UnsupportedException();
					}

					if($ePayment['status'] === Payment::PAID) {

						$ePayment['status'] = Payment::NOT_PAID;
						$ePayment['paidAt'] = NULL;

						PaymentLib::update($ePayment, ['status', 'paidAt']);

						if($ePayment['externalId'] !== NULL) {
							PaymentLib::dissociateExternalId($ePayment);
						}

					}

				}

			PaymentTransactionLib::withRecalculate(TRUE);

			PaymentTransactionLib::recalculate($eSale, $cPayment);

		\selling\Sale::model()->commit();

	}

	public static function clean(\selling\Sale $eSale): void {

		if($eSale->isMarketSale() === FALSE) {
			throw new \UnsupportedException();
		}

		Payment::model()
			->whereSale($eSale)
			->where('amountIncludingVat IS NULL OR amountIncludingVat = 0')
			->delete();

	}

	/**
	 * Change un mode de règlement pour un autre s'il n'est pas présent par ailleurs
	 */
	public static function updateMethod(\selling\Sale $eSale, Payment $ePayment, \payment\Method $eMethod): void {

		if($eSale->isMarketSale() === FALSE) {
			throw new \UnsupportedException();
		}

		// La caisse vend comme à un particulier (`MethodLib::getForMarket()`)
		if(
			$eMethod->isOnline() or
			$eMethod->acceptCustomerType(new \selling\Customer()) === FALSE
		) {
			throw new \UnsupportedException();
		}

		$ePayment->expects(['id', 'sale', 'method', 'amountIncludingVat']);
		$ePayment->validateProperty('sale', $eSale);

		// Le recrédit de la cagnotte ne change pas de mode : un autre mode rendrait de l'argent que l'avoir doit à la
		// cagnotte. Les autres règlements d'une vente en cours changent de mode librement, la cagnotte comprise, que
		// « Vente payée » débite (`PaymentLib::writeWallet()`) ou recrédite dans la borne de l'avoir
		// (`\selling\MarketLib::doPaidMarketSale()`)
		if($ePayment->isWalletCredit()) {
			Payment::fail('method.replaceWallet');
			return;
		}

		if($ePayment->acceptMarketUpdate() === FALSE) {
			Payment::fail($ePayment->acceptUpdate() ? 'sentToReader' : 'notUpdatable');
			return;
		}

		Payment::model()->beginTransaction();

			// La vente porte déjà ce mode : rien ne s'écrit, et la transaction se ferme quand même, sans quoi
			// celle de l'appelant ne se validerait jamais
			if(Payment::model()
				->whereSale($eSale)
				->whereMethod($eMethod)
				->exists()) {
				Payment::model()->commit();
				return;
			}

			$ePayment['method'] = $eMethod;
			$ePayment['sale'] = $eSale;

			PaymentLib::update($ePayment, ['method']);

		Payment::model()->commit();

	}

	/**
	 * Remplace le mode d'un règlement d'une vente de caisse déjà payée, jusqu'au ticket ou à la clôture du marché
	 * (`Sale::acceptMarketReplacePayment()`). Le mode remplacé reste dans l'historique de la vente, à l'heure où le
	 * vendeur l'a changé (`$replacedAt`), avec le poste de caisse `$eMarketDevice` qui a fait le geste, et la vente se
	 * signe de nouveau puisque sa signature porte le nom du mode et ses remplacements.
	 *
	 * Le mode visé doit être un de ceux que la caisse propose, la carte du TPE seulement quand aucun TPE ne la tient
	 * (`TerminalLib::isMethodReplaceable()`), et sur un règlement que rien n'a encore emporté, comme la bascule du
	 * panneau de clôture (`Payment::acceptMethodSwitch()`). Le règlement remplacé suit `Payment::acceptMarketReplaceMethod()`.
	 * Une vente qui a déjà un règlement dans ce mode refuse, plutôt que de fondre deux lignes que le vendeur a saisies
	 * à part. Un refus est posé en fail et rend FALSE.
	 *
	 * Le règlement doit porter encore le mode `$eMethodFrom` que le vendeur a vu : deux postes de caisse peuvent
	 * remplacer le même règlement, et le second geste ne s'applique pas sur le mode que le premier a posé.
	 *
	 * La cagnotte débite le client aussitôt (`PaymentLib::writeWallet()`), sur un solde qui couvre le règlement, lu
	 * sous le verrou de la fiche que le débit reprend : c'est ce solde qui protège le débit. Elle ne se pose de plus que
	 * sur un acte que l'appareil dit fait en ligne (`$online`), la forme qu'il scelle pour un geste parti sur le moment,
	 * et qu'il ne garde jamais dans sa file, d'où un rejeu viendrait débiter un client parti depuis.
	 */
	public static function replaceMethod(\selling\Sale $eSale, Payment $ePayment, Method $eMethodFrom, Method $eMethod, string $replacedAt, \user\User $eUser, \selling\MarketDevice $eMarketDevice, bool $online = FALSE): bool {

		if($eSale->isMarketSale() === FALSE) {
			throw new \UnsupportedException();
		}

		$ePayment->expects(['id']);

		$cMethod = MethodLib::getForMarket($eSale['structure'], $eSale['customer']);
		$methodReplaceable = TerminalLib::isMethodReplaceable($eSale['structure']);

		if(
			$cMethod->offsetExists($eMethod['id']) === FALSE or
			(
				$cMethod[$eMethod['id']]['fqn'] === MethodLib::SUMUP_CARD and
				$methodReplaceable === FALSE
			)
		) {
			Payment::fail('method.replaceTarget');
			return FALSE;
		}

		$wallet = ($cMethod[$eMethod['id']]['fqn'] === MethodLib::WALLET);

		if($wallet and $online === FALSE) {
			Payment::fail('method.replaceWallet');
			return FALSE;
		}

		$eMethod = $cMethod[$eMethod['id']];

		Payment::model()->beginTransaction();

			// Sous le verrou de la vente, comme `deleteMethod()` : ni le ticket, ni la clôture, ni un envoi au TPE ne
			// passent entre la question et l'écriture. Un refus ferme la transaction par `commit()`, `rollBack()`
			// défaisant aussi celle d'un appelant
			\selling\Sale::model()
				->select('id')
				->whereId($eSale['id'])
				->getForUpdate();

			$eSaleLocked = \selling\SaleLib::getById($eSale['id']);

			// Un mode remplacé sur l'origine ou sur son avoir, l'avoir ne serait plus l'opposé de son origine
			if(
				$eSaleLocked->acceptMarketReplacePayment() === FALSE or
				$eSaleLocked->isMarketDeviceCorrection() or
				\selling\SaleLib::hasCreditNote($eSaleLocked)
			) {
				Payment::model()->commit();
				Payment::fail('method.replaceClosed');
				return FALSE;
			}

			$ePayment = PaymentLib::getById($ePayment['id']);

			if(
				$ePayment->empty() or
				$ePayment['sale']->is($eSaleLocked) === FALSE or
				$ePayment['method']->is($eMethodFrom) === FALSE
			) {
				Payment::model()->commit();
				Payment::fail('method.replaceUnknown');
				return FALSE;
			}

			if($ePayment->acceptMarketReplaceMethod($methodReplaceable) === FALSE) {
				Payment::model()->commit();
				Payment::fail($ePayment->acceptMarketUpdate() ? 'method.replaceCard' : 'notUpdatable');
				return FALSE;
			}

			if(
				$eMethod['fqn'] === MethodLib::SUMUP_CARD and
				$ePayment->acceptMethodSwitch() === FALSE
			) {
				Payment::model()->commit();
				Payment::fail('method.replaceSumup');
				return FALSE;
			}

			if(Payment::model()
				->whereSale($eSaleLocked)
				->whereMethod($eMethod)
				->exists()) {
				Payment::model()->commit();
				Payment::fail('method.replaceExists');
				return FALSE;
			}

			if($wallet) {

				$eCustomer = $eSaleLocked['customer']->empty() ? new \selling\Customer() : \selling\Customer::model()
					->select('wallet')
					->whereId($eSaleLocked['customer'])
					->getForUpdate();

				// Un règlement négatif recréditerait la cagnotte, ce que seul l'avoir d'une vente fait
				if(
					$eCustomer->empty() or
					$eCustomer->acceptWallet() === FALSE or
					$ePayment['amountIncludingVat'] <= 0.0
				) {
					Payment::model()->commit();
					Payment::fail('method.replaceWallet');
					return FALSE;
				}

				if(round($eCustomer['wallet'], 2) < round($ePayment['amountIncludingVat'], 2)) {
					Payment::model()->commit();
					Payment::fail('method.replaceWalletBalance', [$eCustomer['wallet']]);
					return FALSE;
				}

			}

			$methodNameReplaced = $ePayment['methodName'];

			self::updateMethod($eSaleLocked, $ePayment, $eMethod);

			\selling\HistoryLib::createByElement($eSaleLocked, 'payment-method-replaced', $methodNameReplaced, $ePayment, $eUser, $replacedAt, $eMarketDevice);

			if($eSaleLocked['secured']) {
				\selling\SaleLib::sign(\selling\SaleLib::getById($eSaleLocked['id']));
			}

		Payment::model()->commit();

		return TRUE;

	}

	/**
	 * Passe en mode SumUp des règlements par carte déjà encaissés, tous ou aucun
	 */
	public static function updateSumupMethodCollection(\Collection $cPayment, Method $eMethodSumup): void {

		$eMethodSumup->expects(['fqn', 'status']);

		if($eMethodSumup['fqn'] !== MethodLib::SUMUP_CARD or $eMethodSumup['status'] !== Method::ACTIVE) {
			throw new \UnsupportedException();
		}

		// Tout se vérifie avant d'ouvrir la transaction : Module::rollBack() remet la pile à zéro et défait
		// aussi la transaction d'un appelant, il ne peut pas servir à refuser un seul règlement
		$sales = [];

		foreach($cPayment as $ePayment) {

			if(
				$ePayment->acceptSumupMethod() === FALSE or
				in_array($ePayment['sale']['id'], $sales, TRUE) or
				Payment::model()
					->whereSale($ePayment['sale'])
					->whereMethod($eMethodSumup)
					->exists()
			) {
				throw new \UnsupportedException('Payment #'.$ePayment['id'].' cannot switch to SumUp');
			}

			$sales[] = $ePayment['sale']['id'];

		}

		Payment::model()->beginTransaction();

			foreach($cPayment as $ePayment) {

				$ePayment['method'] = $eMethodSumup;

				PaymentLib::update($ePayment, ['method']);

			}

			// Le mode d'un règlement entre dans le sceau d'une vente scellée, comme dans `replaceMethod()`
			$cSale = \selling\SaleLib::getByIds($sales);

			foreach($cSale as $eSale) {

				if($eSale['secured']) {
					\selling\SaleLib::sign($eSale);
				}

			}

		Payment::model()->commit();

	}

	/**
	 * Le règlement d'un mode que la caisse retouche. Un mode n'y tient qu'une ligne, sauf SumUp : une vente payée en
	 * partie au TPE porte la ligne payée, qui ne change plus, et celle du reste. La ligne payée ne se rend qu'à
	 * défaut d'une autre, pour que l'appelant dise pourquoi il n'y touche pas.
	 */
	public static function getByMethod(\Collection $cPayment, Method $eMethod): Payment {

		$ePaymentFound = new Payment();

		foreach($cPayment as $ePayment) {

			if($ePayment['method']->is($eMethod)) {

				$ePaymentFound = $ePayment;

				if($ePayment->acceptUpdate()) {
					break;
				}

			}

		}

		return $ePaymentFound;

	}

	/**
	 * Retire un règlement de la vente
	 */
	public static function deleteMethod(\selling\Sale $eSale, Payment $ePayment): void {

		if($eSale->isMarketSale() === FALSE) {
			throw new \UnsupportedException();
		}

		if($ePayment->empty()) {
			return;
		}

		$ePayment->validateProperty('sale', $eSale);

		Payment::model()->beginTransaction();

			// Sous le verrou de la vente, que `\sumup\ReaderCheckoutLib::create()` prend avant de réserver un envoi : aucun
			// ne part sur ce règlement entre la question et la suppression, et la ligne se relit pour qu'un encaissement
			// constaté depuis l'affichage compte. `commit()` ferme la transaction là où `rollBack()` défairait aussi
			// celle d'un appelant
			\selling\Sale::model()
				->select('id')
				->whereId($eSale['id'])
				->getForUpdate();

			$ePayment = PaymentLib::getById($ePayment['id']);

			// Un retrait concurrent a pu passer pendant l'attente du verrou, et le règlement n'est alors plus à retirer
			if($ePayment->empty()) {
				Payment::model()->commit();
				return;
			}

			if($ePayment->acceptMarketUpdate() === FALSE) {
				Payment::model()->commit();
				Payment::fail($ePayment->acceptUpdate() ? 'sentToReader' : 'notUpdatable');
				return;
			}

			PaymentLib::delete($ePayment);

		Payment::model()->commit();

	}

	/**
	 * L'avoir `$eSaleCredit` d'une vente de caisse rend à la cagnotte ce qu'elle a payé de la vente d'origine, jamais
	 * plus que l'avoir lui-même : un règlement en cagnotte négatif, payé avec l'avoir, que son paiement recrédite
	 * (`WalletLib::createFromPayment()`). Le client est celui des règlements d'origine, que l'avoir garde
	 * (`\selling\Sale::acceptUpdateCustomer()`). Une cagnotte fermée depuis la vente ne se rouvre pas : l'avoir se
	 * règle alors autrement.
	 */
	public static function creditWallet(\selling\Sale $eSaleCredit): void {

		$eSaleCredit->expects(['duplicateOf', 'customer', 'priceIncludingVat']);

		$cPaymentWallet = self::getWalletPaid($eSaleCredit['duplicateOf'], $eSaleCredit['customer']);

		$amount = self::getWalletCredit($eSaleCredit, $eSaleCredit['customer']);

		if($amount <= 0.0) {
			return;
		}

		// Sous le verrou de la fiche, que l'écriture du solde reprendra : le règlement se crée sur la cagnotte telle
		// qu'elle est à cet instant (`PaymentLib::create()` la juge)
		\selling\Customer::model()
			->select('wallet')
			->option('for-update')
			->get($eSaleCredit['customer']);

		if($eSaleCredit['customer']->acceptWallet() === FALSE) {
			return;
		}

		PaymentTransactionLib::createForTransaction($eSaleCredit, new Payment([
			'method' => $cPaymentWallet->first()['method'],
			'amountIncludingVat' => -1 * $amount,
			'status' => Payment::NOT_PAID
		]));

	}

	/**
	 * Ce que l'avoir `$eSaleCredit` peut rendre à la cagnotte du client `$eCustomer` : ce qu'elle a payé de la vente
	 * d'origine, moins ce qu'un autre avoir de la même vente lui a déjà rendu, jamais plus que l'avoir lui-même. L'avoir
	 * se crée sur ce montant (creditWallet()), et « Vente payée » le rejuge (`\selling\MarketLib::doPaidMarketSale()`),
	 * les lignes de l'avoir pouvant changer entre les deux. L'unicité de l'avoir ne se juge qu'à sa création, et un avoir
	 * en cours dont le total remonte laisse en créer un second : chacun ne rend donc que ce que l'autre n'a pas rendu.
	 * Une vente qui ne corrige aucune vente ne rend rien.
	 */
	public static function getWalletCredit(\selling\Sale $eSaleCredit, \selling\Customer $eCustomer): float {

		$eSaleCredit->expects(['id', 'duplicateOf', 'priceIncludingVat']);

		if($eSaleCredit['duplicateOf']->empty()) {
			return 0.0;
		}

		$paid = self::getWalletPaid($eSaleCredit['duplicateOf'], $eCustomer)->sum('amountIncludingVat');

		$cSaleOther = \selling\Sale::model()
			->select('id')
			->whereDuplicateOf($eSaleCredit['duplicateOf'])
			->whereId('!=', $eSaleCredit['id'])
			->getCollection();

		foreach($cSaleOther as $eSaleOther) {
			$paid += self::getWalletPaid($eSaleOther, $eCustomer)->sum('amountIncludingVat');
		}

		return min($paid, -1 * $eSaleCredit['priceIncludingVat']);

	}

	/** Les règlements en cagnotte payés de la vente `$eSale` par le client `$eCustomer`. */
	private static function getWalletPaid(\selling\Sale $eSale, \selling\Customer $eCustomer): \Collection {

		return PaymentTransactionLib::getAll($eSale)->find(fn(Payment $ePayment) => (
			$ePayment['method']['fqn'] === MethodLib::WALLET and
			$ePayment['status'] === Payment::PAID and
			$ePayment['customer']->is($eCustomer)
		));

	}

	/**
	 * Remplit la vente avec le mode de règlement renseigné pour que le total des paiements corresponde au total de la vente
	 * Le règlement en cagnotte garde son montant quand aucun mode n'est renseigné, le recrédit de la cagnotte toujours, et le reste se règle par les autres règlements
	 * Si aucun mode de règlement n'est renseigné, on utilise le mode de règlement actuel de la vente si il est renseigné et qu'il n'y en a qu'un
	 * S'il n'y en a aucun, on utilise le mode de règlement par défaut
	 * S'il y en a plusieurs, on ne touche à rien : la répartition est celle du caissier, et le bouton « Compléter automatiquement » la réaligne
	 */
	public static function fillMethod(\selling\Sale $eSale, \payment\Method $eMethod = new \payment\Method()): void {

		if($eSale->isMarketSale() === FALSE) {
			throw new \UnsupportedException();
		}

		if(
			$eMethod->notEmpty() and (
				$eMethod->isOnline() or
				$eMethod->acceptCustomerType(new \selling\Customer()) === FALSE
			)
		) {
			throw new \UnsupportedException();
		}

		Payment::model()->beginTransaction();

			$cPayment = PaymentTransactionLib::getAll($eSale);

			if($eMethod->empty()) {

				$eMethodDefault = MethodLib::getMarketDefault($eSale['structure']);

				// Un total qui change ne se reporte pas sur la cagnotte sans qu'on la choisisse : la vente se complète par
				// l'autre règlement
				$cPaymentOther = $cPayment->find(fn(Payment $ePayment) => $ePayment['method']['fqn'] !== MethodLib::WALLET);
				$remaining = round($eSale['priceIncludingVat'] - $cPayment->sum('amountIncludingVat'), 2);

				if($cPaymentOther->count() === 1) {

					$eMethod = $cPaymentOther->first()['method'];

				} else if(
					$cPaymentOther->empty() and
					$eMethodDefault->notEmpty() and (
						$cPayment->empty() or
						// Le mode par défaut ne règle que ce que la cagnotte laisse du total. Une cagnotte qui le couvre déjà,
						// ou au-delà après une baisse, ne reçoit ni règlement à zéro ni règlement de sens contraire, qui
						// rendrait en espèces ce qu'elle a payé : « Vente payée » refuse l'excédent, et le vendeur corrige
						// le montant de la cagnotte
						self::boundFill($eSale, $cPayment, $eMethodDefault, $remaining) !== 0.0
					)
				) {

					$eMethod = $eMethodDefault;

				} else {

					Payment::model()->commit();
					return;

				}

			}

			$currentAmount = $cPayment->sum('amountIncludingVat');
			$ePaymentWithMethod = self::getByMethod($cPayment, $eMethod);

			// Une ligne encaissée ne change plus, le montant parti au TPE est celui que la carte paiera, et le recrédit de
			// la cagnotte garde le sien (`\payment\Payment::isWalletCredit()`) : la vente se complète par un autre mode
			if(
				$ePaymentWithMethod->notEmpty() and (
					$ePaymentWithMethod->acceptMarketUpdate() === FALSE or
					$ePaymentWithMethod->isWalletCredit()
				)
			) {

				Payment::model()->commit();
				return;

			}

			if($ePaymentWithMethod->notEmpty()) {

				$fillAmount = self::boundFill($eSale, $cPayment, $eMethod, $eSale['priceIncludingVat'] - $currentAmount + $ePaymentWithMethod['amountIncludingVat']);

				$ePaymentWithMethod['amountIncludingVat'] = $fillAmount;

				Payment::model()->update($ePaymentWithMethod, $ePaymentWithMethod->extracts(['amountIncludingVat']));

				PaymentTransactionLib::recalculate($eSale, $cPayment);

			} else {

				$fillAmount = self::boundFill($eSale, $cPayment, $eMethod, $eSale['priceIncludingVat'] - $currentAmount);

				$ePaymentCreate = new Payment([
					'method' => $eMethod,
					'amountIncludingVat' => $fillAmount,
					'status' => \selling\Sale::NOT_PAID
				]);

				PaymentTransactionLib::createForTransaction($eSale, $ePaymentCreate);

			}

		Payment::model()->commit();

	}

	/**
	 * Le montant `$amount` que `fillMethod()` donne à un règlement de la vente `$eSale` par le mode `$eMethod`. Sur une
	 * vente qui porte la cagnotte, aucun règlement, elle comprise, ne passe de l'autre côté de zéro par rapport à elle :
	 * un autre mode rendrait ce qu'elle a payé, et elle-même deviendrait un recrédit, même quand le total change de
	 * signe. Une cagnotte à zéro ne rend de l'argent que sur un avoir, où c'est le recrédit, que « Vente payée » borne à
	 * ce que l'origine a payé. Sans la cagnotte, aucun règlement ne passe de l'autre côté de zéro par rapport au total :
	 * une carte négative rendrait sur une vente ce qu'un autre mode a payé en trop (`\selling\MarketLib::doPaidMarketSale()`
	 * refuse de même). L'excédent reste, « Vente payée » le refuse, et le vendeur corrige. Une carte payée au TPE
	 * au-delà du total ne se corrige pas : les espèces rendent ce trop-payé, jusqu'à lui et pas plus loin
	 * (`getChargedExcess()`), et les autres modes s'arrêtent à zéro.
	 */
	private static function boundFill(\selling\Sale $eSale, \Collection $cPayment, Method $eMethod, float $amount): float {

		$wallet = round($cPayment
			->find(fn(Payment $ePayment) => $ePayment['method']['fqn'] === MethodLib::WALLET)
			->sum('amountIncludingVat'), 2);

		$excess = self::getChargedExcess($eSale, $cPayment);

		if($excess > 0.0) {
			return ($eMethod['fqn'] === MethodLib::CASH) ? max($amount, -$excess) : max($amount, 0.0);
		}

		if($wallet !== 0.0) {
			$direction = $wallet;
		} else if($eMethod['fqn'] === MethodLib::WALLET) {

			$eSale->expects(['duplicateOf', 'priceIncludingVat']);

			if($eSale['duplicateOf']->notEmpty() and $eSale['priceIncludingVat'] < 0.0) {
				$direction = -1.0;
			} else {
				$direction = 1.0;
			}

		} else {

			$eSale->expects(['priceIncludingVat']);

			$direction = ($eSale['priceIncludingVat'] < 0.0) ? -1.0 : 1.0;

		}

		if($direction > 0.0) {
			return max($amount, 0.0);
		} else {
			return min($amount, 0.0);
		}

	}

	/**
	 * Ce que les cartes payées au TPE de la vente `$eSale` ont réglé au-delà de son total, quand le total a baissé
	 * après elles (décidé le 2026-11-19) : elles ne se modifient ni ne se retirent plus (`Payment::acceptMarketUpdate()`),
	 * et le vendeur rend la différence en espèces. Zéro sans trop-payé, et sur une vente qui porte la cagnotte, dont les
	 * règlements gardent leur règle (`boundFill()`).
	 */
	private static function getChargedExcess(\selling\Sale $eSale, \Collection $cPayment): float {

		$eSale->expects(['priceIncludingVat']);

		if($cPayment->contains(fn(Payment $ePayment) => $ePayment['method']['fqn'] === MethodLib::WALLET)) {
			return 0.0;
		}

		$charged = round($cPayment
			->find(fn(Payment $ePayment) => self::isCharged($ePayment))
			->sum('amountIncludingVat'), 2);

		// Sans carte payée, une vente à total négatif n'a rien de trop : elle rend ce que le total dit
		if($charged <= 0.0) {
			return 0.0;
		}

		return max(round($charged - $eSale['priceIncludingVat'], 2), 0.0);

	}

	/**
	 * Les règlements de la vente `$eSale` rendent en espèces ce que ses cartes payées au TPE ont réglé au-delà du total
	 * (`getChargedExcess()`), sans aller plus loin : seules les espèces y sont négatives, et pas en deçà de ce trop-payé.
	 * `\selling\MarketLib::doPaidMarketSale()` admet alors des règlements qui vont contre le total, après avoir vérifié
	 * que leur somme tombe juste : les espèces valent le total moins les cartes, les autres modes zéro.
	 */
	public static function acceptChargedExcess(\selling\Sale $eSale, \Collection $cPayment): bool {

		$excess = self::getChargedExcess($eSale, $cPayment);

		if($excess === 0.0) {
			return FALSE;
		}

		$cPaymentOther = $cPayment->find(fn(Payment $ePayment) => self::isCharged($ePayment) === FALSE);

		$cash = round($cPaymentOther
			->find(fn(Payment $ePayment) => $ePayment['method']['fqn'] === MethodLib::CASH)
			->sum('amountIncludingVat'), 2);

		return (
			$cash >= -$excess and
			$cPaymentOther->contains(fn(Payment $ePayment) => $ePayment['amountIncludingVat'] < 0.0 and $ePayment['method']['fqn'] !== MethodLib::CASH) === FALSE
		);

	}

	/**
	 * Le règlement d'une vente en cours payé au TPE, que la caisse ne retouche plus. Le critère est celui qui bloque le
	 * vendeur, `acceptMarketUpdate()`, et non `Payment::isAttested()` : un règlement pointé depuis le cahier SumUp ne
	 * se modifie ni ne se retire davantage, et seules les espèces le rendraient. `isPaid()` écarte une carte encore
	 * en attente au TPE, figée elle aussi, qui ne paiera peut-être rien.
	 */
	private static function isCharged(Payment $ePayment): bool {
		return ($ePayment->isPaid() and $ePayment->acceptMarketUpdate() === FALSE);
	}

	/**
	 * Mets à jour les données agrégées des ventes dans la caisse
	 */
	public static function updateAggregation(\selling\Sale $eSale): void {

		if($eSale->isMarket() === FALSE) {
			throw new \UnsupportedException();
		}

		Payment::model()->beginTransaction();

			// Le total et les ventes se lisent dans le même instantané de la transaction : lus à deux
			// moments, un encaissement concurrent les sépare sans qu'aucune donnée soit fausse.
			$priceIncludingVat = \selling\Sale::model()
				->select('priceIncludingVat')
				->whereId($eSale['id'])
				->getValue('priceIncludingVat');

			$ccSale = \selling\SaleLib::getByParent($eSale);

			$aggregate = [];
			$cPaymentAggregate = self::calculateAggregation($eSale, $ccSale, $aggregate);

			if(
				$priceIncludingVat !== NULL and
				round($priceIncludingVat, 2) !== round($aggregate['priceIncludingVat'], 2)
			) {
				trigger_integrity("Incohérence de prix à l'agrégation d'un MARKET", [
					'sale' => $priceIncludingVat,
					'aggregate' => $aggregate['priceIncludingVat']
				]);
			}

			PaymentTransactionLib::replaceCollection($eSale, $cPaymentAggregate);

			$aggregate['vat'] = round($aggregate['priceIncludingVat'] - $aggregate['priceExcludingVat'], 2);

			\selling\Sale::model()->update($eSale, $aggregate);

		Payment::model()->commit();

	}
	
	public static function calculateAggregation(\selling\Sale $eSale, \Collection $ccSale, array &$aggregate = []): \Collection {

		$cPaymentAggregate = new \Collection();

		$aggregate += [
			'priceIncludingVat' => 0.0,
			'priceExcludingVat' => 0.0,
			'vatByRate' => []
		];

		if($ccSale->notEmpty()) {

			$ccSale[\selling\Sale::DELIVERED]
				->map(function($eSaleMarket) use($eSale, $cPaymentAggregate, &$aggregate) {

					$aggregate['priceIncludingVat'] += $eSaleMarket['priceIncludingVat'];
					$aggregate['priceExcludingVat'] += $eSaleMarket['priceExcludingVat'];

					foreach($eSaleMarket['cPayment'] as $ePayment) {

						$eMethod = $ePayment['method'];

						$ePaymentAggregate = new Payment([
							'method' => $eMethod,
							'status' => Payment::PAID,
							'paidAt' => $eSale['deliveredAt'],
							'amountIncludingVat' => 0.0
						]);
						$ePaymentAggregate->setVirtual(TRUE);

						$cPaymentAggregate[$eMethod['id']] ??= $ePaymentAggregate;

						$cPaymentAggregate[$eMethod['id']]['amountIncludingVat'] += $ePayment['amountIncludingVat'];
						$cPaymentAggregate[$eMethod['id']]['amountIncludingVat'] = round($cPaymentAggregate[$eMethod['id']]['amountIncludingVat'], 2);

					}

					if($eSaleMarket['vatByRate'] === NULL) {
						throw new \IntegrityException('Sale without vatByRate', [
							'sale' => $eSaleMarket['id'],
							'market' => $eSale['id']
						]);
					}

					foreach($eSaleMarket['vatByRate'] as $rate) {

						$key = (string)$rate['vatRate'];

						$aggregate['vatByRate'][$key] ??= [
							'vatRate' => $rate['vatRate'],
							'vat' => 0.0,
							'amount' => 0.0,
							'amountIncludingVat' => 0.0,
							'amountExcludingVat' => 0.0,
						];

						$aggregate['vatByRate'][$key]['vat'] += $rate['vat'];
						$aggregate['vatByRate'][$key]['vat'] = round($aggregate['vatByRate'][$key]['vat'], 2);

						$aggregate['vatByRate'][$key]['amount'] += $rate['amount'];
						$aggregate['vatByRate'][$key]['amount'] = round($aggregate['vatByRate'][$key]['amount'], 2);

						$aggregate['vatByRate'][$key]['amountIncludingVat'] += $rate['amountIncludingVat'];
						$aggregate['vatByRate'][$key]['amountIncludingVat'] = round($aggregate['vatByRate'][$key]['amountIncludingVat'], 2);

						$aggregate['vatByRate'][$key]['amountExcludingVat'] += $rate['amountExcludingVat'];
						$aggregate['vatByRate'][$key]['amountExcludingVat'] = round($aggregate['vatByRate'][$key]['amountExcludingVat'], 2);

					}

				});

		}

		$cPaymentAggregate->filter(fn($ePayment) => $ePayment['amountIncludingVat'] !== 0.0);

		$aggregate['vatByRate'] = array_values($aggregate['vatByRate']);

		return $cPaymentAggregate;

	}

	/**
	 * Les règlements d'un marché, un par mode, que la page des ventes de la caisse montre : calculés sur ses ventes payées
	 * tant qu'il n'est pas clos, ceux que sa clôture a enregistrés ensuite (updateAggregation()).
	 */
	public static function getAggregation(\selling\Sale $eSaleMarket, \Collection $ccSaleMarket): \Collection {

		$eSaleMarket->expects(['closed', 'cPayment']);

		return $eSaleMarket['closed'] ? $eSaleMarket['cPayment'] : self::calculateAggregation($eSaleMarket, $ccSaleMarket);

	}

	/**
	 * Pose sur chaque règlement d'un marché (`sales`) le nombre de règlements de son mode que portent les ventes payées
	 * du marché, c'est-à-dire ses ventes de ce mode : une vente réglée en deux modes compte dans chacun. Un mode
	 * qu'aucune vente payée ne porte plus compte zéro.
	 */
	public static function applySales(\Collection $cPayment, \Collection $ccSaleMarket): void {

		$sales = [];

		$cSaleDelivered = $ccSaleMarket->notEmpty() ? $ccSaleMarket[\selling\Sale::DELIVERED] : new \Collection();

		foreach($cSaleDelivered as $eSale) {

			foreach($eSale['cPayment'] as $ePayment) {
				$sales[$ePayment['method']['id']] ??= 0;
				$sales[$ePayment['method']['id']]++;
			}

		}

		foreach($cPayment as $ePayment) {
			$ePayment['sales'] = $sales[$ePayment['method']['id']] ?? 0;
		}

	}

	public static function getRatios(\selling\Sale $eSale, Payment $ePayment): array {

		$cSale = \selling\Sale::model()
			->select(\selling\Sale::getSelection() + [
				'cPayment' => \payment\PaymentTransactionLib::delegateBySale(),
				'cItem' => \selling\Item::model()
					->select(['id', 'structure', 'price', 'netPriceExcludingVat', 'vatRate', 'accountNumber', 'type', 'deliveredAt', 'product' => ['id', 'proAccountNumber', 'privateAccountNumber', 'profile', 'structure', 'variantOf' => ['proAccountNumber', 'privateAccountNumber']]])
					->whereIngredientOf(NULL)
					->delegateCollection('sale'),
			])
			->whereStructure($eSale['structure'])
			->whereMarketParent($eSale['id'])
			->wherePreparationStatus(\selling\Sale::DELIVERED)
			->getCollection()
			->filter(fn($eSaleMarket) => in_array($ePayment['method']['id'], $eSaleMarket['cPayment']->getColumnCollection('method')->getIds()));

		if($eSale['structure']->conf(\structure\Feature::class)['hasFinancialYears']) {
			$eFinancialYear = \financialYear\FinancialYearLib::getLastFinancialYear();
			$cAccount = \account\AccountLib::deferred($eSale['structure'], $eFinancialYear);
		} else {
			$eFinancialYear = new \financialYear\FinancialYear();
			$cAccount = \company\GenericAccountLib::askAll(\company\CompanySetting::DEFAULT_PLAN);
		}

		$amounts = [];
		$overpaymentByVat = [];

		foreach($cSale as $eSaleMarket) {

			$ratios = new \preaccounting\RatioTransactionLib(
				$eSaleMarket,
				$cAccount,
				($eFinancialYear->notEmpty() and $eFinancialYear->isCashReceipts()),
				cPayment: $eSaleMarket['cPayment'],
			)->filter(new \payment\Payment(), $ePayment['method']);

			$overpaymentBySale = $ratios->getOverpayment();

			foreach($ratios->getByVat() as $vatRate => $ratio) {

				foreach($ratio['splitByPayments'] as $paymentId => $ratioByPayment) {

					$amounts[$vatRate] ??= [
						'amountExcludingVat' => 0.0,
						'vat' => 0.0
					];

					$amounts[$vatRate]['amountExcludingVat'] += $ratioByPayment['amountExcludingVat'];
					$amounts[$vatRate]['vat'] += $ratioByPayment['vat'];

					// Part du trop-perçu de cette vente fille imputable à ce taux. Le trop-perçu
					// est indexé par les règlements des ventes filles, jamais par le règlement
					// agrégé du marché reçu en paramètre
					$overpaymentByVat[$vatRate] = ($overpaymentByVat[$vatRate] ?? 0.0)
						+ ($overpaymentBySale['splitByPayments'][$paymentId] ?? 0.0)
						* ($eSaleMarket['priceIncludingVat'] > 0 ? $ratio['amountIncludingVat'] / $eSaleMarket['priceIncludingVat'] : 0.0);

				}

			}
		}

		foreach($amounts as $vatRate => $amount) {

			$overpayment = round($overpaymentByVat[$vatRate] ?? 0.0, 2);

			$amounts[$vatRate]['amountExcludingVat'] = round($amount['amountExcludingVat'], 2);
			$amounts[$vatRate]['hasVat'] = $eSale['hasVat'];
			$amounts[$vatRate]['vat'] = round($amount['vat'], 2);
			$amounts[$vatRate]['vatRate'] = (float)$vatRate;
			$amounts[$vatRate]['amountIncludingVat'] = round($amount['amountExcludingVat'] + $amount['vat'], 2);
			$amounts[$vatRate]['overpayment'] = ($overpayment !== 0.0) ? $overpayment : NULL;

		}

		return $amounts;
	}

	/**
	 * Où en est chaque mode d'un marché clos, depuis les règlements déjà chargés de ses ventes de caisse
	 * (`SaleLib::getByParent()`), indexé par le règlement groupé, un par mode.
	 *
	 * Le groupé lui-même peut être pris en entier : `handled` le dit, `handledBy` par quoi, et les
	 * compteurs ne parlent alors que des ventes de caisse. Le cahier passe avant la comptabilité : un
	 * groupé importé puis exporté par son cahier porte les deux marques (973 groupés du parc au
	 * 23/09/2026), et c'est « Importé » que la structure lit depuis toujours.
	 *
	 * `split` dit ce que `getSplit()` et `isMarketSplit()` disent éclaté, depuis ce qui est déjà chargé : un
	 * mode dont une vente est au cahier ou rapprochée, et d'office un mode de `MethodLib::BANK` tant que
	 * son groupé n'est pas traité.
	 *
	 * `eRegister` est le cahier qui a reçu le groupé ou, sinon, la première vente de caisse importée, tel que
	 * le règlement le porte (`payment.register`, posé et retiré avec `payment.cash`) : un élément réduit à
	 * son identifiant, la page le remplace par le cahier lu dans la base de la structure. `reconciledRegister`
	 * est posé à 0 : seule la page, qui sait si le cahier du mode est relié à un partenaire, peut compter
	 * les ventes que ce cahier a rapprochées.
	 *
	 * Les ventes « en attente » suivent les conditions de `cash\SuggestionLib::getWaiting()` : vente livrée,
	 * sans facture, de prix non nul, règlement payé et encore en attente ; ce que la pile du cahier ne montre
	 * pas n'est pas annoncé.
	 *
	 * @return array<int, array{ePaymentGroup: Payment, isBank: bool, handled: bool, handledBy: ?string, split: bool, imported: int, importedAmount: float, reconciled: int, reconciledAmount: float, accounted: int, accountedAmount: float, ignored: int, waiting: int, waitingAmount: float, payments: int[], eRegister: \cash\Register, reconciledRegister: int}>
	 */
	public static function getMethodSummary(\selling\Sale $eSaleMarket, \Collection $ccSaleMarket): array {

		$summaries = [];

		foreach($eSaleMarket['cPayment'] as $ePaymentGroup) {

			$handledBy = NULL;

			if($ePaymentGroup['cash']->notEmpty()) {
				$handledBy = self::HANDLED_CASH;
			} else if($ePaymentGroup['cashflow']->notEmpty()) {
				$handledBy = self::HANDLED_BANK;
			} else if($ePaymentGroup['cashStatus'] === Payment::IGNORED) {
				$handledBy = self::HANDLED_IGNORED;
			} else if($ePaymentGroup['accountingHash'] !== NULL) {
				$handledBy = self::HANDLED_ACCOUNTING;
			}

			$summaries[$ePaymentGroup['id']] = [
				'ePaymentGroup' => $ePaymentGroup,
				'isBank' => ($ePaymentGroup['method']->notEmpty() and in_array($ePaymentGroup['method']['fqn'], MethodLib::BANK, TRUE)),
				'handled' => ($handledBy !== NULL),
				'handledBy' => $handledBy,
				'split' => FALSE,
				'imported' => 0,
				'importedAmount' => 0.0,
				'reconciled' => 0,
				'reconciledAmount' => 0.0,
				'accounted' => 0,
				'accountedAmount' => 0.0,
				'ignored' => 0,
				'waiting' => 0,
				'waitingAmount' => 0.0,
				'payments' => [],
				'eRegister' => $ePaymentGroup['register'],
				'reconciledRegister' => 0,
				'refresh' => FALSE,
			];

		}

		$cSaleDelivered = $ccSaleMarket->notEmpty() ? $ccSaleMarket[\selling\Sale::DELIVERED] : new \Collection();

		foreach($cSaleDelivered as $eSale) {

			foreach($eSale['cPayment'] as $ePayment) {

				$ePaymentGroup = $eSaleMarket['cPayment']->find(fn($ePaymentGroup) => $ePaymentGroup['method']->is($ePayment['method']), limit: 1, default: new Payment());

				if($ePaymentGroup->empty()) {
					continue;
				}

				$summary = &$summaries[$ePaymentGroup['id']];

				$summary['payments'][] = $ePayment['id'];

				if($ePayment['cash']->notEmpty()) {
					$summary['imported']++;
					$summary['importedAmount'] += $ePayment['amountIncludingVat'];
					if($summary['eRegister']->empty()) {
						$summary['eRegister'] = $ePayment['register'];
					}
				} else if($ePayment['cashflow']->notEmpty()) {
					$summary['reconciled']++;
					$summary['reconciledAmount'] += $ePayment['amountIncludingVat'];
				} else if($ePayment['cashStatus'] === Payment::IGNORED) {
					$summary['ignored']++;
				} else if($ePayment['accountingHash'] !== NULL) {
					$summary['accounted']++;
					$summary['accountedAmount'] += $ePayment['amountIncludingVat'];
				} else if(
					$summary['handled'] === FALSE and
					$ePayment['cashStatus'] === Payment::WAITING and
					$ePayment['status'] === Payment::PAID and
					$eSale['invoice']->empty() and
					$eSale['priceIncludingVat'] !== NULL and
					$eSale['priceIncludingVat'] !== 0.0
				) {
					$summary['waiting']++;
					$summary['waitingAmount'] += $ePayment['amountIncludingVat'];
				}

				unset($summary);

			}

		}

		foreach($summaries as &$summary) {
			$summary['split'] = ($summary['imported'] + $summary['reconciled'] > 0 or ($summary['isBank'] and $summary['handled'] === FALSE));
			$summary['importedAmount'] = round($summary['importedAmount'], 2);
			$summary['reconciledAmount'] = round($summary['reconciledAmount'], 2);
			$summary['accountedAmount'] = round($summary['accountedAmount'], 2);
			$summary['waitingAmount'] = round($summary['waitingAmount'], 2);
		}

		return $summaries;

	}

	/**
	 * Écarte d'une lecture de règlements (`m1`, vente jointe en `m2`) les ventes de caisse dont le groupé
	 * du même mode est déjà traité : au cahier en entier, ignoré, rapproché en banque, ou parti en
	 * compta par l'export des ventes. Prend les alias `m3` (marché parent, laissé à l'appelant) et `m4` (second `payment`) : tout
	 * filtre posé ensuite doit qualifier ses colonnes, un `whereMethod()` nu devenant ambigu. Même base, jointures par clé indexée
	 * (`sellingSale.id`, `payment.sale`) ; modèles neufs, le singleton joint sur lui-même cassant
	 * l'hydratation.
	 */
	public static function joinMarketHandled(\ModuleModel $mPayment): \ModuleModel {

		return $mPayment
			->join(new \selling\SaleModel(), 'm2.marketParent = m3.id', 'LEFT')
			->join(new PaymentModel(), 'm4.sale = m2.marketParent AND m4.method = m1.method AND '.self::getHandledCondition('m4'), 'LEFT')
			->where('m4.id IS NULL');

	}

	/**
	 * Le partage d'un marché entre son règlement groupé et ses ventes de caisse, pour les marchés livrés
	 * entre deux dates.
	 *
	 * Un groupé est éclaté quand une vente de caisse de son mode est déjà prise ailleurs, au cahier de
	 * caisse ou par un rapprochement bancaire, et d'office quand son mode est de `MethodLib::BANK` : un
	 * virement, un prélèvement ou une traite se rapproche vente par vente, sans attendre la première. Il
	 * ne s'écrit ni ne s'exporte plus en tant que tel, et les règlements de ce mode des ventes de caisse
	 * se traitent un à un. Tout se lit, rien ne se marque : délier ou relier un cahier, défaire un
	 * rapprochement, ne demande aucune reprise.
	 *
	 * Un groupé bancaire déjà traité, rapproché, ignoré ou parti en compta, reste un groupé : ce qui est
	 * déjà en compta ne bouge pas, et son encaissement sortirait deux fois.
	 *
	 * Borné par la date de livraison du marché, celle du groupé, et jamais par la date de règlement des
	 * ventes de caisse : un marché du 31 réglé le 1er sortirait éclaté un mois et entier l'autre.
	 *
	 * @return array{groups: int[], remaining: int[]}
	 */
	public static function getSplit(\structure\Structure $eStructure, string $from, string $to): array {

		$pairs = [];

		foreach(self::getSplitModel($eStructure)
			->where('m3.deliveredAt BETWEEN '.Payment::model()->format($from).' AND '.Payment::model()->format($to))
			->getCollection() as $ePayment) {
			$pairs[] = $ePayment['market'].'-'.$ePayment['method'];
		}

		if($pairs === []) {
			return ['groups' => [], 'remaining' => []];
		}

		$markets = array_values(array_unique(array_map(fn($pair) => (int)explode('-', $pair)[0], $pairs)));
		$isSplit = fn(int $market, int $method) => in_array($market.'-'.$method, $pairs, TRUE);

		$groups = [];

		foreach(new PaymentModel()
			->select(['id', 'sale', 'method'])
			->whereStructure($eStructure)
			->whereSale('IN', $markets)
			->getCollection() as $ePayment) {

			if($ePayment['method']->notEmpty() and $isSplit($ePayment['sale']['id'], $ePayment['method']['id'])) {
				$groups[] = $ePayment['id'];
			}

		}

		$remaining = [];

		foreach(new PaymentModel()
			->select([
				'id', 'method',
				'market' => new \Sql('m2.marketParent', 'int'),
			])
			->join(new \selling\SaleModel(), 'm1.sale = m2.id')
			->where('m1.structure', $eStructure)
			->where('m1.status', Payment::PAID)
			->where('m1.cash IS NULL')
			->where('m2.preparationStatus', \selling\Sale::DELIVERED)
			->where('m2.marketParent', 'IN', $markets)
			->getCollection() as $ePayment) {

			if($ePayment['method']->notEmpty() and $isSplit($ePayment['market'], $ePayment['method']['id'])) {
				$remaining[] = $ePayment['id'];
			}

		}

		return ['groups' => $groups, 'remaining' => $remaining];

	}

	/**
	 * Sur une lecture des règlements d'un seul mode (`m1`, vente jointe en `m2`) : le groupé des marchés restés
	 * entiers, et les ventes de caisse des marchés éclatés.
	 *
	 * Les marchés éclatés sont lus à part : MySQL ne change pas en semi-jointure une sous-requête posée dans un
	 * `OR`, il la rejoue ligne par ligne.
	 */
	public static function getSplitCondition(\structure\Structure $eStructure, Method $eMethod): string {

		$markets = self::getSplitModel($eStructure)
			->where('m1.method', $eMethod)
			->getCollection()
			->getColumn('market');

		$market = 'm2.profile = '.\selling\Sale::model()->format(\selling\Sale::MARKET);

		if($markets === []) {
			return $market;
		}

		$list = implode(', ', $markets);

		return '('.$market.' AND m2.id NOT IN ('.$list.')) OR (m2.profile = '.\selling\Sale::model()->format(\selling\Sale::SALE_MARKET).' AND m2.marketParent IN ('.$list.'))';

	}

	/**
	 * Les couples (marché, mode) éclatés : `m1` règlement d'une vente de caisse, `m2` sa vente, `m3` le
	 * marché, `m4` le groupé du couple tant qu'il n'est pas traité, `m5` le mode. Le mode se lit en SQL et
	 * non sur un élément de l'appelant, qui n'a pas toujours chargé son `fqn`.
	 */
	private static function getSplitModel(\structure\Structure $eStructure): PaymentModel {

		return new PaymentModel()
			->select([
				'market' => new \Sql('m2.marketParent', 'int'),
				'method' => new \Sql('m1.method', 'int'),
			])
			->join(new \selling\SaleModel(), 'm1.sale = m2.id')
			->join(new \selling\SaleModel(), 'm2.marketParent = m3.id')
			->join(new PaymentModel(), 'm4.sale = m2.marketParent AND m4.method = m1.method AND NOT '.self::getHandledCondition('m4'), 'LEFT')
			->join(new MethodModel(), 'm1.method = m5.id')
			->where('m1.structure', $eStructure)
			->where('m2.profile', \selling\Sale::SALE_MARKET)
			->where('('.self::getTakenCondition('m1').' OR '.self::getBankSplitCondition('m5', 'm4').')')
			->group([new \Sql('m2.marketParent'), new \Sql('m1.method')]);

	}

	/**
	 * Un marché et un mode se traitent d'un seul côté : par le règlement groupé, ou par les règlements
	 * de ses ventes de caisse. Les deux à la fois compteraient l'encaissement en double, le groupé
	 * partant à l'export pendant qu'une vente de caisse est reliée à un mouvement bancaire.
	 *
	 * `isMarketSplit()` répond « une vente de caisse de ce mode est déjà prise, ou le mode est bancaire
	 * et son groupé n'est pas traité », `isGroupHandled()` « le groupé de ce mode est déjà traité » : ce
	 * sont les lectures de `getSplitModel()` et de `joinMarketHandled()`, ramenées à un seul marché pour
	 * garder la question devant celui qui va écrire. Modèles neufs, le singleton se joignant ici à
	 * lui-même.
	 */
	public static function isMarketSplit(\selling\Sale $eSaleMarket, Method $eMethod): bool {

		return new PaymentModel()
			->join(new \selling\SaleModel(), 'm1.sale = m2.id')
			->join(new PaymentModel(), 'm3.sale = m2.marketParent AND m3.method = m1.method AND NOT '.self::getHandledCondition('m3'), 'LEFT')
			->join(new MethodModel(), 'm1.method = m4.id')
			->where('m2.marketParent', $eSaleMarket)
			->where('m1.method', $eMethod)
			->where('('.self::getTakenCondition('m1').' OR '.self::getBankSplitCondition('m4', 'm3').')')
			->exists();

	}

	public static function isGroupHandled(\selling\Sale $eSaleMarket, Method $eMethod): bool {

		return new PaymentModel()
			->whereSale($eSaleMarket)
			->whereMethod($eMethod)
			->where(self::getHandledCondition('m1'))
			->exists();

	}

	/**
	 * Sur le règlement groupé d'un marché (`m1`), ce que les ventes de caisse du même mode portent déjà
	 * et ce qui leur reste : un marché éclaté se rapproche par ses ventes de caisse, et son groupé ne
	 * porte alors ni rapprochement ni écriture. Sur le règlement d'une vente qui n'est pas un marché,
	 * aucune vente de caisse ne répond et les trois sommes valent NULL.
	 *
	 * @return array{marketSalesBank: \Sql, marketSalesHandled: \Sql, marketSalesLeft: \Sql}
	 */
	public static function selectSales(): array {

		return [
			'marketSalesBank' => self::sumSales('s1.cashflow IS NOT NULL'),
			'marketSalesHandled' => self::sumSales(self::getHandledCondition('s1')),
			'marketSalesLeft' => self::sumSales('NOT '.self::getHandledCondition('s1')),
		];

	}

	/** Modèle neuf : la requête citée se lit pendant que le singleton porte la requête qui la cite. */
	private static function sumSales(string $condition): \Sql {

		$sql = new PaymentModel()
			->select(['amount' => new \Sql('SUM(s1.amountIncludingVat)', 'float')])
			->join(new \selling\SaleModel(), 's1.sale = s2.id')
			->where('s2.marketParent = m1.sale')
			->where('s1.method = m1.method')
			->where('s1.status', Payment::PAID)
			->where($condition)
			->getSql();

		return new \Sql((string)$sql, 'float');

	}

	/** Un règlement de vente pris : au cahier de caisse, ou rapproché en banque. */
	public static function getTakenCondition(string $alias): string {

		return '('.$alias.'.cash IS NOT NULL OR '.$alias.'.cashflow IS NOT NULL)';

	}

	/** Un groupé traité : pris, ignoré au cahier, ou parti en compta par l'export des ventes. */
	public static function getHandledCondition(string $alias): string {

		return '('.$alias.'.cash IS NOT NULL OR '.$alias.'.cashflow IS NOT NULL OR '.$alias.'.cashStatus != '.Payment::model()->format(Payment::WAITING).' OR '.$alias.'.accountingHash IS NOT NULL)';

	}

	/**
	 * Un mode de `MethodLib::BANK` dont le groupé n'est pas traité : `$groupAlias` est le groupé joint en
	 * LEFT avec `NOT` traité dans son `ON`, si bien qu'un groupé bancaire déjà traité ne joint pas et
	 * n'éclate rien.
	 */
	public static function getBankSplitCondition(string $methodAlias, string $groupAlias): string {

		$fqns = implode(', ', array_map(fn($fqn) => Method::model()->format($fqn), MethodLib::BANK));

		return '('.$methodAlias.'.fqn IN ('.$fqns.') AND '.$groupAlias.'.id IS NOT NULL)';

	}
}
?>
