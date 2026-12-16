<?php
namespace payment;

class WalletLib extends WalletCrud {

	use \Notifiable;

	const NUMBER = 20;

	public static function getPropertiesCreate(?string $origin = NULL): array|\Closure {

		return function(Wallet $e) {

			$properties = ['amount', 'description'];

			if($e->requireAccount()) {
				$properties[] = 'accountNumber';
			}

			if($e->requirePayment()) {
				$properties[] = 'payment';
			}

			return $properties;

		};

	}

	public static function getPropertiesUpdate(?string $origin = NULL): array|\Closure {

		return function(Wallet $e) {

			$properties = ['description'];

			if($e->requireAccount()) {
				$properties[] = 'accountNumber';
			}

			return $properties;

		};

	}

	public static function existsByCustomer(\selling\Customer $eCustomer): bool {

		return Wallet::model()
			->whereCustomer($eCustomer)
			->exists();

	}

	/**
	 * Le solde s'écrit dans `sellingCustomer.wallet`, plus étroite que le montant d'une ligne : un crédit qui la
	 * dépasse passerait le schéma de la ligne et ne tomberait qu'à l'écriture, en erreur SQL. Une cagnotte que la
	 * ligne ouvre vaut zéro (`write()`).
	 */
	public static function acceptCredit(\selling\Customer $eCustomer, float $amount): bool {

		[, $max] = \selling\Customer::model()->getPropertyRange('wallet');

		$balance = \selling\Customer::model()
			->whereId($eCustomer)
			->getValue('wallet') ?? 0.0;

		return (round($balance + $amount, 2) <= $max);

	}

	/**
	 * Les lignes de la cagnotte du client, des plus récentes aux plus anciennes, par pages de `NUMBER`.
	 * La collection compte toutes les lignes (`getFound()`), pour la pagination de l'historique.
	 */
	public static function getByCustomer(\selling\Customer $eCustomer, int $page = 0): \Collection {

		if($eCustomer->hasWalletHistory() === FALSE) {
			return new \Collection();
		}

		$properties = Wallet::getSelection() + [
			'createdBy' => [
				'firstName', 'lastName', 'vignette'
			],
		];

		return Wallet::model()
			->select($properties)
			->option('count')
			->whereCustomer($eCustomer)
			->sort([
				'id' => SORT_DESC
			])
			->getCollection($page * self::NUMBER, self::NUMBER);

	}

	public static function getCustomersByStructure(\structure\Structure $eStructure, \Search $search = new \Search()): \Collection {

		$search->validateSort(['name', 'wallet', 'walletLastCreditAt', 'walletLastDebitAt']);

		if($search->get('customerName')) {
			$cCustomer = \selling\CustomerLib::getFromQuery($search->get('customerName'), $eStructure);
			\selling\Customer::model()->whereId('IN', $cCustomer);
		}

		return \selling\Customer::model()
			->select(\selling\Customer::getSelection())
			->select([
				'walletLastCredit' => Wallet::getSelection(),
				'walletLastDebit' => Wallet::getSelection(),
				'last' => Wallet::model()
					->select([
						'minus' => new \Sql('MAX(IF(amount < 0, DATE(createdAt), null))'),
						'plus' => new \Sql('MAX(IF(amount > 0, DATE(createdAt), null))')
					])
					->group('customer')
					->delegateElement('customer')
			])
			->whereStructure($eStructure)
			->whereWallet('!=', NULL)
			->sort($search->buildSort())
			->getCollection();

	}

	/**
	 * Retire des mouvements de porte-monnaie de la structure les numéros de compte que `$classesKept` ne
	 * contient pas, à la réinitialisation de la comptabilité (`ResetLib::reset()`) : le plan qui les
	 * portait est effacé. Écriture de masse en tableau : le geste retire une valeur, sans rien changer
	 * d'autre au mouvement ni au solde.
	 *
	 * Les mouvements se lisent d'abord, puis s'écrivent par leur id : un `UPDATE` verrouille jusqu'au
	 * commit chaque ligne qu'il parcourt, quand un `SELECT` n'en verrouille aucune. Écrire par id borne le
	 * verrou aux mouvements retirés, et la table porte les mouvements de toutes les structures.
	 */
	public static function removeAccountNumbers(\structure\Structure $eStructure, array $classesKept): void {

		$ids = Wallet::model()
			->whereStructure($eStructure)
			->whereAccountNumber('NOT IN', $classesKept)
			->getColumn('id');

		Wallet::model()
			->whereId('IN', $ids)
			->update(['accountNumber' => NULL]);

	}

	/**
	 * Le crédit ou le débit saisi depuis la fiche du client, que l'opération bancaire rattache après coup : la
	 * précomptabilité l'écrit alors au compte de la banque (`\preaccounting\WalletLib::filterForAccounting()`).
	 */
	public static function updateCashflow(Wallet $e, \bank\Cashflow $eCashflow): void {

		$e['cashflow'] = $eCashflow;

		Wallet::model()
			->select('cashflow')
			->update($e);

	}

	public static function create(Wallet $e): void {

		$e->expects([
			'source', 'amount', 'structure'
		]);

		$e->add([
			'cashflow' => new \bank\Cashflow()
		]);

		Wallet::model()->beginTransaction();

			switch($e['source']) {

				case Wallet::IN_MANUAL :
				case Wallet::IN_GIFT_VOUCHER :
					self::write($e);
					break;

				case Wallet::IN_PAYMENT :
				case Wallet::OUT_PAYMENT :

					$e->expects([
						'payment' => ['method', 'paidAt']
					]);

					if($e['source'] === Wallet::OUT_PAYMENT) {
						$e['amount'] *= -1;
					}

					self::write($e);

					$ePayment = $e['payment']->merge([
						'source' => Payment::WALLET,
						'wallet' => $e,
						'structure' => $e['structure'],
						'customer' => $e['customer'],
						'cashflow' => $e['cashflow'],
						'status' => Payment::PAID,
						'amountIncludingVat' => $e['amount'],
					]);

					PaymentLib::create($ePayment);

					PaymentLib::close($ePayment);

					$e['payment'] = $ePayment;

					Wallet::model()
						->select('payment')
						->update($e);

					break;

				case Wallet::OUT_MANUAL :
					$e['amount'] *= -1;
					self::write($e);
					break;

				// Le trop-perçu d'une vente ou d'une facture versé dans la cagnotte, puis repris quand le choix change
				// (`OverpaidLib`) : l'argent est déjà entré par le règlement du document, aucun règlement ne s'écrit ici.
				// La reprise passe même sous zéro, le client ayant pu dépenser le versement entre-temps
				case Wallet::IN_OVERPAID :
				case Wallet::OUT_OVERPAID :

					$e->expects(['sale', 'invoice']);

					if($e['source'] === Wallet::OUT_OVERPAID) {
						$e['amount'] *= -1;
					}

					self::write($e);
					break;

				default :
					Wallet::model()->rollBack();
					throw new \UnsupportedException();

			}

			self::notify('walletCreated', $e);

		Wallet::model()->commit();

	}

	public static function createFromPayment(Payment $ePayment): Wallet {

		// La cagnotte ne règle ni elle-même ni une facture électronique : la seconde n'a pas de source de cagnotte. Le refus
		// lève avant la transaction, qu'il laisserait ouverte
		$source = match($ePayment['source']) {
			Payment::SALE => Wallet::OUT_SALE,
			Payment::INVOICE => Wallet::OUT_INVOICE,
			Payment::WALLET, Payment::INVOICING => throw new \UnsupportedException(),
		};

		Wallet::model()->beginTransaction();

			$eWallet = new Wallet([
				'customer' => $ePayment['customer'],
				'source' => $source,
				'sale' => $ePayment['sale'],
				'invoice' => $ePayment['invoice'],
				'amount' => -1 * $ePayment['amountIncludingVat']
			]);

			self::write($eWallet);

		Wallet::model()->commit();

		return $eWallet;

	}

	/**
	 * Débite de la cagnotte du client une vente qu'elle règle, par un règlement « Cagnotte » payé du jour
	 * (`PaymentTransactionLib::addCollection()`), dont l'écriture de cagnotte suit (`createFromPayment()`). Rend vrai
	 * quand la vente est débitée, faux sans rien écrire sinon.
	 *
	 * Sans montant, la vente se débite entière, au prix relu sous verrou : une modulation écrite juste avant est débitée
	 * à son montant final. La vente n'a alors aucun règlement (vente de distribution de l'AMAP). Avec un montant, la vente
	 * peut être réglée en partie (part d'abonnement, `\pass\PassLib::debitWallet()`), et le montant se borne à ce qui
	 * reste dû. La garde de la souscription (`PaymentTransactionLib::acceptAmountAdded()`) se lit avant l'écriture, pour
	 * rendre faux au lieu de lever.
	 *
	 * Ni solde négatif, ni débit partiel du montant. Avec `$reserved`, le solde libre se compte net de ce que les autres
	 * usages de la cagnotte y retiennent (`getReserved()`).
	 *
	 * La fiche se verrouille d'abord, puis la vente : l'ordre du crédit (`write()`, puis `walletCreated`). Deux débits
	 * simultanés de la même fiche se jugent ainsi chacun sur le solde de l'autre.
	 */
	public static function debitSale(\selling\Sale $eSale, ?float $amount = NULL, bool $reserved = FALSE): bool {

		$eSale->expects(['customer']);

		if($amount !== NULL and round($amount, 2) <= 0.0) {
			return FALSE;
		}

		Wallet::model()->beginTransaction();

			$eCustomer = \selling\Customer::model()
				->select(['id', 'wallet'])
				->whereId($eSale['customer'])
				->getForUpdate();

			$eSaleRead = \selling\Sale::model()
				->select(\selling\Sale::getSelection())
				->whereId($eSale)
				->getForUpdate();

			$debited = self::debitSaleLocked($eSaleRead, $eCustomer, $amount, $reserved);

		Wallet::model()->commit();

		return $debited;

	}

	private static function debitSaleLocked(\selling\Sale $eSale, \selling\Customer $eCustomer, ?float $amount, bool $reserved): bool {

		if(
			$eSale->empty() or
			$eCustomer->empty() or
			// La fiche verrouillée est celle que l'appelant désigne : elle ne débite que la vente de ce même client
			$eSale['customer']->is($eCustomer) === FALSE or
			$eCustomer['wallet'] === NULL or
			$eSale['invoice']->notEmpty() or
			$eSale['priceIncludingVat'] <= 0.0
		) {
			return FALSE;
		}

		if($amount === NULL) {

			if(in_array($eSale['paymentStatus'], [NULL, \selling\Sale::NOT_PAID], TRUE) === FALSE) {
				return FALSE;
			}

			$amount = $eSale['priceIncludingVat'];

		} else {

			if(in_array($eSale['paymentStatus'], [NULL, \selling\Sale::NOT_PAID, \selling\Sale::PARTIAL_PAID], TRUE) === FALSE) {
				return FALSE;
			}

			// Lu en lecture verrouillante : une lecture simple rendrait l'instantané de la transaction, d'avant un règlement validé
			$paid = Payment::model()
				->select(['id', 'amountIncludingVat'])
				->whereSale($eSale)
				->whereStatus(Payment::PAID)
				->option('for-update')
				->getCollection()
				->sum('amountIncludingVat');

			if(round($amount, 2) > round($eSale['priceIncludingVat'] - $paid, 2)) {
				return FALSE;
			}

			if(PaymentTransactionLib::acceptAmountAdded($eSale, $amount, MethodLib::getByFqn($eSale['structure'], MethodLib::WALLET)) === FALSE) {
				return FALSE;
			}

		}

		$available = $eCustomer['wallet'] - ($reserved ? self::getReserved($eCustomer) : 0.0);

		if(round($available, 2) < round($amount, 2)) {
			return FALSE;
		}

		// Le refus de la souscription est lu plus haut sous les mêmes verrous : celui que `addCollection()` lèverait encore
		// n'a rien écrit, et se rattrape ici, où chaque niveau de transaction ouvert se referme
		try {

			PaymentTransactionLib::addCollection($eSale, new \Collection([
				new Payment([
					'method' => MethodLib::getByFqn($eSale['structure'], MethodLib::WALLET),
					'amountIncludingVat' => round($amount, 2),
					'status' => Payment::PAID,
					'paidAt' => \Clock::date()
				])
			]));

		}
		catch(\FailAction) {
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * Ce que les autres usages de la cagnotte du client y retiennent, que le débit d'une part d'abonnement laisse
	 * (`debitSale()`, `$reserved`) : l'enveloppe des échéances de l'AMAP notées réglées. Chaque package répond par
	 * l'événement `getWalletReserved`, une réponse négative compte pour zéro, et sans réponse rien n'est retenu.
	 *
	 * Relu à chaque appel, sous le verrou de la fiche que le débit a pris : la réserve dépend de la fiche.
	 */
	public static function getReserved(\selling\Customer $eCustomer): float {

		$reserved = 0.0;

		foreach(self::notify('getWalletReserved', $eCustomer) as $value) {
			$reserved += max(0.0, (float)$value);
		}

		return round($reserved, 2);

	}

	protected static function write(Wallet $eWallet, bool $checkNegative = FALSE, bool $checkBounds = FALSE): Wallet {

		$eWallet->expects([
			'source', 'amount',
			'customer'
		]);

		$eCustomer = $eWallet['customer'];

		// Le solde se lit sous le verrou de la fiche jusqu'à sa réécriture : deux écritures simultanées partiraient
		// sinon du même solde, et la seconde effacerait la première
		Wallet::model()->beginTransaction();

			\selling\Customer::model()
				->select(\selling\Customer::getSelection())
				->option('for-update')
				->get($eCustomer);

			if($eCustomer['wallet'] === NULL) {

				if($eWallet['source'] === Wallet::INITIAL) {
					$eCustomer['wallet'] = 0.0;
				} else {
					self::enable($eCustomer, 0.0);
				}
			}

			$newWallet = $eCustomer['wallet'] + $eWallet['amount'];

			if(
				$checkBounds and
				Wallet::model()->check('balance', $newWallet) === FALSE
			) {
				Wallet::model()->commit();
				Wallet::fail('balance.bounds');
				return new Wallet();
			}

			if(
				$checkNegative and
				$newWallet < 0
			) {
				Wallet::model()->commit();
				Wallet::fail('balance.negative');
				return new Wallet();
			}

			$eWallet->merge([
				'structure' => $eWallet['customer']['structure'],
				'balance' => $newWallet,
			]);

			Wallet::model()->insert($eWallet);

			if(in_array($eWallet['source'], PaymentSetting::WALLET_CREDIT)) {
				$lastProperty = 'walletLastCredit';
			} else if(in_array($eWallet['source'], PaymentSetting::WALLET_DEBIT)) {
				$lastProperty = 'walletLastDebit';
			} else {
				throw new \UnsupportedException();
			}

			\selling\Customer::model()->update($eWallet['customer'], [
				$lastProperty => $eWallet,
				$lastProperty.'At' => new \Sql('NOW()'),
				'wallet' => $newWallet,
				'usedWallet' => TRUE
			]);

		Wallet::model()->commit();

		return $eWallet;

	}

	/**
	 * La cagnotte du client est-elle ouverte, lue sous le verrou de sa fiche, que l'écriture qui suit dans la même
	 * transaction reprend (write()). Le débit d'une vente de caisse et le recrédit d'un avoir s'y jugent : write()
	 * ouvre une cagnotte à zéro sur une fiche qui n'en a pas, et rouvrirait une cagnotte que la structure a fermée.
	 */
	public static function isEnabledForUpdate(\selling\Customer $eCustomer): bool {

		return \selling\Customer::model()
			->select('wallet')
			->whereId($eCustomer)
			->getForUpdate()
			->acceptWallet();

	}

	public static function enable(\selling\Customer $eCustomer, float $balance) {

		$eCustomer->expects(['structure']);

		// S'il y a déjà un historique pour ce client, on repart forcément de zéro
		if(self::existsByCustomer($eCustomer)) {
			$balance = 0;
		}

		self::write(
			new Wallet([
				'customer' => $eCustomer,
				'source' => Wallet::INITIAL,
				'amount' => $balance
			])
		);

		// La première cagnotte de la structure allume aussi la fonctionnalité, que la page Fonctionnalités éteint.
		if($eCustomer['structure']->conf(\structure\Feature::class)['hasWallet'] === FALSE) {
			\structure\FeatureLib::updateFeature($eCustomer['structure'], 'wallet', TRUE);
		}

		\structure\FeatureLib::updateFeature($eCustomer['structure'], 'hasWallet', TRUE);

		// Un mode désactivé avant la première cagnotte ne se proposerait au règlement d'aucune vente du client, et le
		// mode refuse ensuite de se désactiver tant qu'une cagnotte est ouverte (`Method::status.wallet`)
		$eMethod = MethodLib::getByFqn($eCustomer['structure'], MethodLib::WALLET);

		if($eMethod->notEmpty() and $eMethod['status'] === Method::INACTIVE) {

			$eMethod['status'] = Method::ACTIVE;
			MethodLib::update($eMethod, ['status']);

		}

	}

	public static function disable(\selling\Customer $eCustomer) {

		\selling\Customer::model()->beginTransaction();

			\selling\Customer::model()
				->select('wallet')
				->option('for-update')
				->get($eCustomer);

			// Un refus n'a encore rien écrit : la transaction se referme sans défaire celle d'un appelant
			if($eCustomer['wallet'] !== 0.0) {
				\selling\Customer::model()->commit();
				Wallet::fail('balance.notNull');
				return;
			}

			// Lu après le verrou de la fiche, que la souscription prend aussi avant d'écrire son abonnement
			$eCustomer['passWalletHeld'] = \pass\PassLib::isWalletHeldByCustomer($eCustomer);

			if($eCustomer->acceptDisableWalletPass() === FALSE) {
				\selling\Customer::model()->commit();
				Wallet::fail('disable.pass');
				return;
			}

			\selling\Customer::model()->update($eCustomer, [
				'wallet' => NULL
			]);

			if(
				\selling\Customer::model()
					->whereStructure($eCustomer['structure'])
					->whereWallet('!=', NULL)
					->exists() === FALSE
			) {

				\structure\FeatureLib::updateFeature($eCustomer['structure'], 'hasWallet', FALSE);

			}

		\selling\Customer::model()->commit();

	}

}
?>
