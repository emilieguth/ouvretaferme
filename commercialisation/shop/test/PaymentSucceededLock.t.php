<?php
namespace shop;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Deux traitements simultanés du même événement Stripe sur la même vente (`SaleLib::paymentSucceeded()`) : la vente
 * se verrouille en tête de la transaction, la seconde livraison attend la première, et sa lecture du règlement le voit
 * alors payé. Sans ce verrou, elle l'aurait lu impayé avant d'attendre l'écriture de la première, et tout se serait
 * rejoué : la vente reconfirmée, une seconde ligne d'historique, et les observateurs de `salePaid` rappelés
 * (abonnement, adhésion, confirmation au client).
 *
 * Rien de cela ne se voit dans un seul processus : le cas tient le premier traitement dans sa transaction, lance le
 * second dans un autre processus, guette dans `information_schema.PROCESSLIST` qu'il attende un verrou, puis valide.
 * Le décor est validé pour de bon, le second processus ne voyant rien d'une transaction de test, et retiré dans un
 * `finally`, comme `selling\MarketDeviceChargeLockTest`.
 *
 * Le type de paiement de l'événement ne réveille aucun observateur : ni e-mail, ni notification, ni abonnement. La
 * ligne d'historique, écrite dans la même branche que l'appel des observateurs, compte les traitements aboutis.
 *
 * Lancement : dev/test package=shop file=PaymentSucceededLock
 */
class PaymentSucceededLockTest extends \Test {

	use \structure\StructureConnectionFixture;

	// Le nom du client et le début de l'identifiant Stripe du décor, qui reconnaissent ce qu'une passe interrompue a laissé
	const CUSTOMER = 'Décor PaymentSucceededLock';
	const PAYMENT_INTENT = 'pi_payment_succeeded_lock_';

	// Un type que ni la boutique, ni l'adhésion, ni l'abonnement n'écoutent (`ShopObserverLib::salePaid()`)
	const PAYMENT_TYPE = 'payment-succeeded-lock';

	// Le temps que le second processus a pour se mettre à attendre, et la durée d'attente qui le dit bloqué
	const WAIT = 15;
	const BLOCKED = 1;

	private \structure\Structure $eStructure;

	public function init(): void {

		$this->eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

	}

	// Un processus tué avant son finally laisse son décor en base : il se retire avant de commencer, sous la structure
	// du décor
	public function setUp(): void {

		$this->openStructure($this->eStructure);

		$this->clean();

	}

	public function testSecondDeliveryWaitsAndDoesNothing(): void {

		// Les compteurs de documents que la création du client et de la vente avancent, remis après le retrait du décor
		$eConfiguration = \selling\Configuration::model()
			->select(['documentSales', 'documentCustomers'])
			->whereStructure($this->eStructure)
			->get();

		$process = NULL;

		try {

			$eSale = $this->createDecor();

			$event = [
				'id' => 'evt_payment_succeeded_lock',
				'data' => ['object' => [
					'id' => self::PAYMENT_INTENT.$eSale['id'],
					'amount_received' => (int)round($eSale['priceIncludingVat'] * 100),
					'metadata' => ['type' => self::PAYMENT_TYPE],
				]],
			];

			// Le premier traitement, tenu ouvert : son commit est celui de cette transaction
			\selling\Sale::model()->beginTransaction();

			SaleLib::paymentSucceeded($eSale, $event);

			$code = '\user\ConnectionLib::setOnline(\user\UserLib::getById('.(int)\user\UserSetting::$apiUserId.'));
				fwrite(STDOUT, \selling\Sale::model()->pdo()->query("SELECT CONNECTION_ID()")->fetchColumn()."\n");
				\shop\SaleLib::paymentSucceeded(\selling\SaleLib::getById('.(int)$eSale['id'].'), '.var_export($event, TRUE).');';

			$process = proc_open([PHP_BINARY, LIME_DIRECTORY.'/framework/lime.php', '-e', LIME_ENV, '-r', $code], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

			$connection = (int)fgets($pipes[1]);

			$this->assertTrue($connection > 0, 'le second processus démarre');

			$query = $this->waitBlocked($connection);

			$this->assertEquals(1, preg_match('/`sellingSale` AS `m1` WHERE \(\(`id` = '.(int)$eSale['id'].'\)\) LIMIT 1 FOR\sUPDATE$/', (string)$query), 'le second traitement attend la vente que le premier tient : '.var_export($query, TRUE));

			\selling\Sale::model()->commit();

			$errors = stream_get_contents($pipes[2]);

			fclose($pipes[1]);
			fclose($pipes[2]);

			$this->assertEquals(0, proc_close($process), 'le second traitement va au bout : '.$errors);

			$process = NULL;

			$histories = \selling\History::model()
				->join(\selling\Event::model(), 'm1.event = m2.id')
				->where('m1.sale', $eSale['id'])
				->where('m2.fqn', 'shop-payment-succeeded')
				->count();

			$this->assertEquals(1, $histories, 'le paiement n\'est traité qu\'une fois');

		} finally {

			if(\selling\Sale::model()->inTransaction()) {
				\selling\Sale::model()->rollBack();
			}

			// Le second processus attendu d'abord, qu'il n'écrive pas derrière le retrait du décor
			if($process !== NULL) {
				proc_close($process);
			}

			$this->clean();

			// Sans le Lib : un compteur de documents n'a pas d'écriture qui le ramène en arrière, et build() n'aurait rien
			// à vérifier sur la valeur qu'il avait avant le cas
			\selling\Configuration::model()
				->whereStructure($this->eStructure)
				->update($eConfiguration->extracts(['documentSales', 'documentCustomers']));

		}

		$this->assertEquals(['ventes' => 0, 'règlements' => 0, 'clients' => 0], $this->countLeft(), 'le décor validé par le cas est retiré en entier');

	}

	/**
	 * Une vente de F1 à 12 € et son règlement par carte en attente, tels que la page de paiement les laisse.
	 */
	private function createDecor(): \selling\Sale {

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'firstName' => 'Client',
			'lastName' => self::CUSTOMER,
			'invoiceCountry' => new \user\Country(['id' => 75]),
			'deliveryCountry' => new \user\Country(['id' => 75])
		]);

		\selling\CustomerLib::create($eCustomer);

		$eSale = new \selling\Sale([
			'structure' => $this->eStructure,
			'profile' => \selling\Sale::SALE,
			'customer' => $eCustomer,
			'type' => \selling\Customer::PRIVATE,
			'taxes' => \selling\Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => \selling\Sale::NORMAL,
			'preparationStatus' => \selling\Sale::BASKET,
			'deliveredAt' => \Clock::date(),
			'priceIncludingVat' => 12.0,
			'priceExcludingVat' => 10.0
		]);

		\selling\SaleLib::create($eSale);

		$eSale = \selling\SaleLib::getById($eSale['id']);

		\payment\PaymentTransactionLib::replaceCollection($eSale, new \Collection([
			new \payment\Payment([
				'sale' => $eSale,
				'amountIncludingVat' => $eSale['priceIncludingVat'],
				'method' => \payment\MethodLib::getByFqn($eSale['structure'], \payment\MethodLib::ONLINE_CARD),
				'status' => \payment\Payment::NOT_PAID,
				'externalId' => self::PAYMENT_INTENT.$eSale['id'],
			]),
		]));

		return \selling\SaleLib::getById($eSale['id']);

	}

	/**
	 * La requête que le second processus attend depuis au moins `self::BLOCKED` seconde. L'attente se lit dans
	 * `information_schema.PROCESSLIST`, que la connexion de dev lit pour toutes les sessions de son compte.
	 */
	private function waitBlocked(int $connection): ?string {

		$deadline = microtime(TRUE) + self::WAIT;

		while(microtime(TRUE) < $deadline) {

			usleep(50000);

			$row = \selling\Sale::model()->pdo()->query('SELECT TIME, INFO FROM information_schema.PROCESSLIST WHERE ID = '.$connection)->fetch(\PDO::FETCH_ASSOC);

			if(
				$row !== FALSE and
				$row['INFO'] !== NULL and
				(int)$row['TIME'] >= self::BLOCKED
			) {
				return $row['INFO'];
			}

		}

		return NULL;

	}

	/**
	 * Retirés par le modèle : ni une vente confirmée, ni son historique, ni un règlement payé n'ont de suppression par
	 * leur Lib.
	 */
	private function clean(): void {

		$customers = \selling\Customer::model()
			->whereStructure($this->eStructure)
			->whereLastName(self::CUSTOMER)
			->getColumn('id');

		$sales = \payment\Payment::model()
			->whereExternalId('LIKE', self::PAYMENT_INTENT.'%')
			->getColumn('sale')
			->getIds();

		if($customers !== []) {
			$sales = array_merge($sales, \selling\Sale::model()->whereCustomer('IN', $customers)->getColumn('id'));
		}

		$sales = array_values(array_unique($sales));

		\payment\Payment::model()
			->whereExternalId('LIKE', self::PAYMENT_INTENT.'%')
			->delete();

		if($sales !== []) {
			\selling\History::model()->whereSale('IN', $sales)->delete();
			\payment\Payment::model()->whereSale('IN', $sales)->delete();
			\selling\Item::model()->whereSale('IN', $sales)->delete();
			\selling\Sale::model()->whereId('IN', $sales)->delete();
		}

		if($customers !== []) {
			\selling\Customer::model()->whereId('IN', $customers)->delete();
		}

	}

	private function countLeft(): array {

		$customers = \selling\Customer::model()
			->whereStructure($this->eStructure)
			->whereLastName(self::CUSTOMER)
			->getColumn('id');

		return [
			'ventes' => ($customers === []) ? 0 : \selling\Sale::model()->whereCustomer('IN', $customers)->count(),
			'règlements' => \payment\Payment::model()->whereExternalId('LIKE', self::PAYMENT_INTENT.'%')->count(),
			'clients' => count($customers),
		];

	}

}
?>
