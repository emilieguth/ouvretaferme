<?php
namespace amap;

/**
 * L'historique des règlements d'un adhérent chez un producteur (`PaymentHistoryLib`), par la route
 * `amap/subscriptionPayment:history` et son droit (`Producer::canReadPayments()`).
 *
 * Ce qui s'y prouve :
 * 1. par la cagnotte, ses crédits et ses débits de distribution du rattachement, avec leur solde et
 *    leur auteur, et pas le débit d'une vente de la boutique ; une distribution que la cagnotte n'a pas
 *    pu régler est une ligne sans solde ; le débit de la tâche qui livre les ventes ne dit que son
 *    jour, de chaque côté ;
 * 2. à la distribution, la vente livrée puis son règlement, avec son moyen ; un règlement en attente
 *    ou en échec n'est pas une ligne ; sans cagnotte, ni Solde ni Par ;
 * 3. sur facture, la facture émise et son règlement ;
 * 4. sous l'échéancier, l'échéance arrivée, puis son règlement noté par le producteur, qui
 *    nomme son auteur ; l'échéance à venir est dans « À venir » ;
 * 5. les lignes vont de la plus récente à la plus ancienne, coupées à vingt ; le débit que règle une
 *    recharge en ligne, sans auteur et au jour seul, reste au-dessus de la recharge écrite avant lui,
 *    même dans la même seconde ;
 * 6. au bureau, la cagnotte seule : ni vente, ni facture, ni échéance, ni crédit noté par le
 *    producteur, ni description, et un débit noté par l'équipe du producteur prend le nom du
 *    producteur ; un membre du bureau qui est aussi dans l'équipe du producteur y fait paraitre ses
 *    crédits, le point faible accepté du filtre par auteur ;
 * 7. la fiche est bornée aux contrats du rattachement : un adhérent d'un autre producteur de la même
 *    AMAP, une fiche sans souscription en cagnotte au bureau, ou aucune fiche rendent 404 ;
 * 8. le bureau et l'équipe du producteur lisent l'historique, pas le référent, qui lit pourtant le
 *    rattachement, ni qui n'est d'aucun des deux ;
 * 9. le moyen et la description d'une ligne s'écrivent échappés.
 *
 * Décor : `SubscriptionFixtureTest`, la saison de huit jeudis et sa formule à 3,50 €, le contrat passé
 * au mode que chaque cas éprouve.
 *
 * Lancement : dev/test package=amap file=PaymentHistory
 */
class PaymentHistoryTest extends SubscriptionFixtureTest {

	/** Même raison que `SheetTest::tearDown()` : les moyens se mémoïsent par processus. */
	public function tearDown(): void {

		parent::tearDown();

		\payment\MethodLib::deleteCache(new \structure\Structure(['id' => $this->structureFirst]));

	}

	public function testTheWalletLinesAreThoseOfTheContracts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::WALLET);

		$eCustomer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));
		$eProducer = $this->producer($eContract);

		$this->connect($this->userProducer);

		$this->credit($eCustomer, 5.0, 'zzTest chèque 1201');

		$eSaleFirst = $this->deliver($eProducer, $this->nth($cDistribution, 0));
		$eSaleSecond = $this->deliver($eProducer, $this->nth($cDistribution, 1));

		// Une vente de la boutique, sans ligne d'aucune souscription, que la cagnotte a réglée.
		$eSaleShop = $this->shopSale($eCustomer);

		if($this->assertDecorPresent(\payment\Wallet::model()->whereSale($eSaleShop)->whereSource(\payment\Wallet::OUT_SALE)->exists(), 'la cagnotte a réglé la vente de la boutique') === FALSE) {
			return;
		}

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 1)))->modify('+1 day')->format('Y-m-d').' 08:00:00');

		$history = $this->history($eProducer, $eCustomer, FALSE);

		$wallet = $this->linesOf($history, PaymentHistoryLib::WALLET);

		$this->assertEquals([-3.5, 5.0], array_column($wallet, 'amount'), 'la cagnotte ne porte pas le débit de la première distribution et le crédit, ou porte le débit de la boutique');
		$this->assertEquals($eSaleFirst['id'], $wallet[0]['eWallet']['sale']['id'], 'le débit n\'est pas celui de la première distribution');
		$this->assertEquals([1.5, 5.0], array_column($wallet, 'balance'), 'les lignes de la cagnotte ne portent pas leur solde');
		$this->assertEquals([[$eContract['name']], []], array_column($wallet, 'contracts'), 'le débit ne nomme pas son contrat, ou le crédit en nomme un');
		$this->assertEquals($this->userProducer, $wallet[1]['eElementAuthor']['id'], 'le crédit ne nomme pas qui l\'a noté');

		$unpaid = $this->linesOf($history, PaymentHistoryLib::WALLET_UNPAID);

		$this->assertEquals([$eSaleSecond['id']], array_map(fn(array $line) => $line['eSale']['id'], $unpaid), 'la distribution que la cagnotte n\'a pas pu régler n\'est pas une ligne');
		$this->assertEquals([-3.5, NULL], [$unpaid[0]['amount'], $unpaid[0]['balance']], 'la distribution non réglée n\'est pas au prix de la vente, ou porte un solde');

		$this->assertEquals([TRUE, TRUE], [$history['withBalance'], $history['withAuthor']], 'Solde ou Par manque à la cagnotte');
		// Le solde est celui de toute la cagnotte, vente de la boutique comprise : 5,00 € moins 3,50 € et 2,00 €.
		$this->assertEquals(-0.5, $history['balance'], 'le panneau ne dit pas le solde de la cagnotte');

	}

	public function testTheInitialBalanceOnlyWhenItIsNotZero(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::WALLET);

		$eCustomer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));
		$eProducer = $this->producer($eContract);

		$eWalletInitial = \payment\Wallet::model()
			->select('id')
			->whereCustomer($eCustomer)
			->whereSource(\payment\Wallet::INITIAL)
			->get();

		if($this->assertDecorPresent($eWalletInitial->notEmpty(), 'la souscription ouvre la cagnotte par un solde initial') === FALSE) {
			return;
		}

		$this->assertEquals([], $this->linesOf($this->history($eProducer, $eCustomer, FALSE), PaymentHistoryLib::WALLET), 'le solde initial nul, qui n\'a rien réglé, est une ligne');

		// Une dette reprise à l'ouverture, que `payment/wallet:doEnable` pose sur une cagnotte encore sans
		// ligne : celle-ci est déjà ouverte par la souscription, où `WalletLib::enable()` repart de zéro.
		// Écrite par le modèle, solde de la ligne compris.
		\payment\Wallet::model()->update($eWalletInitial, ['amount' => -2.0, 'balance' => -2.0]);

		$wallet = $this->linesOf($this->history($eProducer, $eCustomer, FALSE), PaymentHistoryLib::WALLET);

		$this->assertEquals([[\payment\Wallet::INITIAL, -2.0]], array_map(fn(array $line) => [$line['eWallet']['source'], $line['amount']], $wallet), 'la dette reprise à l\'ouverture n\'est pas une ligne');

	}

	public function testTheDebitOfTheDeliveryTaskSaysItsDayOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::WALLET);

		$eCustomer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));
		$eProducer = $this->producer($eContract);

		$this->connect($this->userProducer);

		$this->credit($eCustomer, 5.0, 'zzTest chèque 1201');

		$eDistribution = $this->nth($cDistribution, 0);
		SaleLib::createByDistribution($eProducer, DistributionLib::getById($eDistribution['id']));

		$dayAfter = new \DateTimeImmutable($this->getDeliveryDate($eDistribution))->modify('+1 day')->format('Y-m-d');

		// La tâche écarte une structure sans informations légales. Les trois colonnes que lit
		// `isLegalInfo()` s'écrivent en direct et non par `build()`, comme `SaleDeliverTest::legalize()` :
		// la fiche légale n'est pas ce que le cas éprouve, et la transaction de la méthode les défait.
		\structure\Structure::model()->update($eProducer['producer'], [
			'legalName' => 'zzTest historique',
			'legalCity' => 'Auch',
			'siret' => '00000000000000'
		]);

		// La tâche passe sans personne de connecté, comme le cron `amap/cron/sale:deliver`, bornée à l'AMAP
		// du décor : sur tout le parc, elle livrerait aussi les ventes de la dev.
		$this->setClock($dayAfter.' 00:00:00');
		\user\ConnectionLib::setOnline(new \user\User());
		SaleLib::deliverDueByAmap($eStructureAmap);

		$this->connect($this->userProducer);
		$this->setClock($dayAfter.' 09:15:00');
		$this->debit($eCustomer, 1.0);

		$dates = [];

		foreach($this->linesOf($this->history($eProducer, $eCustomer, FALSE), PaymentHistoryLib::WALLET) as $line) {
			$dates[$line['eWallet']['source']] = $line['date'];
		}

		if($this->assertDecorPresent(\payment\Wallet::model()->whereCustomer($eCustomer)->whereSource(\payment\Wallet::OUT_SALE)->whereCreatedBy(NULL)->exists(), 'la tâche a débité la cagnotte de la distribution, sans auteur') === FALSE) {
			return;
		}

		$this->assertEquals($dayAfter, $dates[\payment\Wallet::OUT_SALE], 'le débit de la tâche dit l\'heure de son passage');
		$this->assertEquals($dayAfter.' 09:15:00', $dates[\payment\Wallet::OUT_MANUAL], 'le débit noté à la main perd son heure');

		$this->connect(self::USER);

		$this->assertEquals([$dayAfter], array_column($this->history($eProducer, $eCustomer, TRUE)['lines'], 'date'), 'au bureau, le débit de la tâche dit l\'heure de son passage');

	}

	public function testTheDebitAfterAnOnlineRechargeStaysAboveIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::WALLET);

		$eCustomer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));
		$eProducer = $this->producer($eContract);

		$this->connect($this->userProducer);

		// 5,00 € règlent la première distribution (3,50 €), pas la seconde.
		$this->credit($eCustomer, 5.0, 'zzTest chèque 1202');
		$this->deliver($eProducer, $this->nth($cDistribution, 0));
		$eSaleUnpaid = $this->deliver($eProducer, $this->nth($cDistribution, 1));

		// La recharge en ligne comme `payment\LinkLib` l'écrit au retour du prestataire, sans personne de
		// connecté ni `createdAt` : la base date la recharge et le débit qu'elle déclenche
		// (`PaymentObserverLib::walletCreated()`), souvent à la même seconde.
		\user\ConnectionLib::setOnline(new \user\User());

		// La fiche, sa cagnotte et le moyen de règlement sont des lignes du producteur, qui les lit et les écrit
		$this->inStructure($eCustomer['structure'], function() use($eCustomer) {

			$eCustomer = \selling\CustomerLib::getById($eCustomer['id']);

			\payment\WalletLib::create(new \payment\Wallet([
				'customer' => $eCustomer,
				'structure' => $eCustomer['structure'],
				'source' => \payment\Wallet::IN_PAYMENT,
				'amount' => 5.0,
				'payment' => new \payment\Payment([
					'method' => \payment\MethodLib::getByFqn($eCustomer['structure'], \payment\MethodLib::ONLINE_CARD),
					'paidAt' => \Clock::date()
				])
			]));

		});

		$this->connect($this->userProducer);

		$eWalletDebit = \payment\Wallet::model()
			->select('id')
			->whereSale($eSaleUnpaid)
			->whereSource(\payment\Wallet::OUT_SALE)
			->whereCreatedBy(NULL)
			->get();

		if($this->assertDecorPresent($eWalletDebit->notEmpty(), 'la recharge en ligne a réglé la seconde distribution, sans auteur') === FALSE) {
			return;
		}

		$wallet = array_map(
			fn(array $line) => [$line['eWallet']['source'], $line['eWallet']['createdBy']->empty(), strlen($line['date'])],
			$this->linesOf($this->history($eProducer, $eCustomer, FALSE), PaymentHistoryLib::WALLET)
		);

		$this->assertEquals([
			[\payment\Wallet::OUT_SALE, TRUE, 10],
			[\payment\Wallet::IN_PAYMENT, TRUE, 19],
			[\payment\Wallet::OUT_SALE, FALSE, 19],
			[\payment\Wallet::IN_MANUAL, FALSE, 19]
		], $wallet, 'le débit que paie la recharge en ligne passe sous elle, ou garde son heure');

	}

	public function testAtTheDistributionTheSaleAndItsPayment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		$eCustomer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));
		$eProducer = $this->producer($eContract);

		$this->connect($this->userProducer);

		$eSale = $this->deliver($eProducer, $this->nth($cDistribution, 0));
		$deliveredAt = $this->getDeliveryDate($this->nth($cDistribution, 0));

		$this->paySale($eSale, \payment\MethodLib::CASH, \payment\Payment::NOT_PAID, $deliveredAt);
		$this->paySale($eSale, \payment\MethodLib::CARD, \payment\Payment::FAILED, $deliveredAt);

		$this->setClock(new \DateTimeImmutable($deliveredAt)->modify('+2 days')->format('Y-m-d').' 08:00:00');

		$history = $this->history($eProducer, $eCustomer, FALSE);

		$this->assertEquals([PaymentHistoryLib::SALE], array_column($history['lines'], 'kind'), 'un règlement en attente ou en échec est une ligne');

		$sale = $history['lines'][0];

		$this->assertEquals([$eSale['id'], -3.5, $deliveredAt, [$eContract['name']]], [$sale['eSale']['id'], $sale['amount'], $sale['date'], $sale['contracts']], 'la distribution livrée n\'est pas une ligne à son prix, à sa date et pour son contrat');
		$this->assertEquals([FALSE, FALSE], [$history['withBalance'], $history['withAuthor']], 'sans cagnotte ni auteur, Solde ou Par se montre');
		$this->assertEquals(3.5, $history['ask'], 'le panneau ne dit pas ce qui est à demander');

		$this->paySale($eSale, \payment\MethodLib::CHECK, \payment\Payment::PAID, \Clock::date());

		$history = $this->history($eProducer, $eCustomer, FALSE);

		$this->assertEquals([PaymentHistoryLib::SALE_PAID, PaymentHistoryLib::SALE], array_column($history['lines'], 'kind'), 'le règlement reçu n\'est pas une ligne, au-dessus de la distribution');

		$paid = $history['lines'][0];

		$this->assertEquals([3.5, \Clock::date(), [$eContract['name']]], [$paid['amount'], $paid['date'], $paid['contracts']], 'le règlement n\'est pas une ligne à son montant, à sa date et pour son contrat');
		$this->assertEquals([NULL, NULL], array_column($history['lines'], 'total'), 'une vente qui ne porte que l\'AMAP nomme un total à part');
		$this->assertEquals(\payment\MethodLib::getByFqn($this->getStructure($this->structureFirst), \payment\MethodLib::CHECK)['name'], $paid['ePayment']['methodName'], 'le règlement ne dit pas son moyen');
		$this->assertEquals(0.0, $history['ask'], 'la vente réglée reste à demander');

	}

	public function testAMixedSaleCountsItsAmapPart(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		$eCustomer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));
		$eProducer = $this->producer($eContract);

		$this->connect($this->userProducer);

		$eDistribution = $this->nth($cDistribution, 0);
		$deliveredAt = $this->getDeliveryDate($eDistribution);

		SaleLib::createByDistribution($eProducer, DistributionLib::getById($eDistribution['id']));

		$eSale = \selling\Sale::model()
			->select(['id'])
			->whereShopDate($eDistribution['shopDate'])
			->get();

		$product = \selling\Item::model()->select(['product'])->whereSale($eSale)->get()['product']['id'];

		// Le producteur ajoute à la vente de la distribution une ligne sans souscription, par le panneau
		// d'ajout de produits de la vente.
		$this->assertEquals(\ReloadAction::class, $this->executePage('selling/item:doCreateCollection', [
			'sale' => $eSale['id'],
			'product' => [$product => $product],
			'nature' => [$product => \selling\Item::GOOD],
			'organic' => [$product => \product\Product::NO],
			'unitPrice' => [$product => 2.0],
			'number' => [$product => 1],
			'locked' => [$product => \selling\Item::PRICE]
		])[0], 'témoin : la vente de la distribution refuse une ligne de plus');

		$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);

		// Cinq chèques, quatre de 1,00 € et un de 1,50 € : la part de l'AMAP de chacun, arrondie seule, ferait
		// 0,64 € quatre fois et 0,95 €, un centime de plus que la part de la vente.
		foreach([1.0, 1.0, 1.0, 1.0, 1.5] as $amount) {
			\payment\PaymentTransactionLib::createForTransaction(\selling\SaleLib::getById($eSale['id']), new \payment\Payment([
				'method' => \payment\MethodLib::getByFqn($this->getStructure($this->structureFirst), \payment\MethodLib::CHECK),
				'status' => \payment\Payment::PAID,
				'amountIncludingVat' => $amount,
				'paidAt' => $deliveredAt
			]));
		}

		$this->setClock(new \DateTimeImmutable($deliveredAt)->modify('+2 days')->format('Y-m-d').' 08:00:00');

		$history = $this->history($eProducer, $eCustomer, FALSE);

		$linesPaid = array_values(array_filter($history['lines'], fn(array $line) => $line['kind'] === PaymentHistoryLib::SALE_PAID));
		$linesSale = array_values(array_filter($history['lines'], fn(array $line) => $line['kind'] === PaymentHistoryLib::SALE));

		$this->assertEquals([5, 1], [count($linesPaid), count($linesSale)], 'la vente mêlée et ses cinq règlements ne sont pas six lignes');
		$this->assertEquals([-3.5, 5.5], [$linesSale[0]['amount'], $linesSale[0]['total']], 'la vente ne compte pas la part de l\'AMAP, ou ne nomme pas le total de la pièce');
		$this->assertEquals(3.5, round(array_sum(array_column($linesPaid, 'amount')), 2), 'les parts des règlements d\'une vente soldée ne font pas la part de la vente');
		$totals = array_column($linesPaid, 'total');
		sort($totals);

		$this->assertEquals([1.0, 1.0, 1.0, 1.0, 1.5], $totals, 'un règlement ne nomme pas son montant entier');
		$this->assertEquals(0.0, $history['ask'], 'la vente mêlée réglée reste à demander');

	}

	public function testOnInvoiceTheInvoiceAndItsPayment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::INVOICE);

		$eCustomer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));
		$eProducer = $this->producer($eContract);

		$eSale = $this->deliver($eProducer, $this->nth($cDistribution, 0));

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 1)))->modify('+1 day')->format('Y-m-d').' 08:00:00');

		$this->assertEquals([], $this->history($eProducer, $eCustomer, FALSE)['lines'], 'une livraison qu\'aucune facture ne porte a déjà demandé quelque chose');

		$this->invoice(new \Collection([$eSale['id'] => $eSale]), $eCustomer);

		$history = $this->history($eProducer, $eCustomer, FALSE);

		$this->assertEquals([PaymentHistoryLib::INVOICE], array_column($history['lines'], 'kind'), 'la facture émise n\'est pas une ligne');

		$eInvoice = $history['lines'][0]['eInvoice'];

		$this->assertEquals([-3.5, \Clock::date(), [$eContract['name']]], [$history['lines'][0]['amount'], $history['lines'][0]['date'], $history['lines'][0]['contracts']], 'la facture n\'est pas une ligne à son montant, à sa date et pour son contrat');

		$this->payInvoice($eInvoice, \Clock::date());

		$history = $this->history($eProducer, $eCustomer, FALSE);

		$this->assertEquals([PaymentHistoryLib::INVOICE_PAID, PaymentHistoryLib::INVOICE], array_column($history['lines'], 'kind'), 'le règlement de la facture n\'est pas une ligne, au-dessus de la facture');
		$this->assertTrue($history['lines'][0]['eInvoice']->is($eInvoice), 'le règlement ne vise pas la facture');
		$this->assertEquals(3.5, $history['lines'][0]['amount'], 'le règlement de la facture n\'est pas à son montant');

	}

	public function testOnInvoiceTheWalletDebitOfTheInvoice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::INVOICE);

		$eCustomerAmap = $this->customer($eStructureAmap, 'Agathe');
		$eCustomer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $eCustomerAmap, $eProduct, $ePoint, $cDistribution));
		$eProducer = $this->producer($eContract);

		// Un second contrat du producteur, par la cagnotte, qui la donne à l'adhérent sur le rattachement,
		// sans livrer aux deux premières distributions : la facture est celle du premier contrat seul.
		$eContractWallet = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$this->tune($eContractWallet, ['paymentMode' => Contract::WALLET, 'invoicing' => Contract::MONTHLY]);
		$this->engage($eStructureAmap, $eContractWallet, $eCustomerAmap, $eProduct, $ePoint, $cDistribution, array_slice($cDistribution->getIds(), 2));

		$this->connect($this->userProducer);

		$this->credit($eCustomer, 5.0, 'zzTest chèque 1201');

		$eSale = $this->deliver($eProducer, $this->nth($cDistribution, 0));

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 1)))->modify('+1 day')->format('Y-m-d').' 08:00:00');

		$this->invoice(new \Collection([$eSale['id'] => $eSale]), $eCustomer);

		$eInvoice = $this->history($eProducer, $eCustomer, FALSE)['lines'][0]['eInvoice'];

		$this->payInvoice($eInvoice, \Clock::date(), \payment\MethodLib::WALLET);

		$cWallet = new \Collection(array_column(array_filter($this->history($eProducer, $eCustomer, FALSE)['lines'], fn(array $line) => $line['kind'] === PaymentHistoryLib::WALLET), 'eWallet'));

		$this->assertEquals([\payment\Wallet::OUT_INVOICE, \payment\Wallet::IN_MANUAL], $cWallet->getColumn('source'), 'le débit de la cagnotte qui règle une facture de l\'adhérent n\'est pas une ligne');
		$this->assertTrue($cWallet->first()['invoice']->is($eInvoice), 'le débit de la cagnotte ne vise pas la facture');

	}

	public function testUnderTheScheduleTheArrivedPaymentAndItsSettlement(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SCHEDULE);

		$this->tune($eContract, ['paymentDates' => [$this->day(10), $this->day(40)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);
		$eCustomer = $this->customerProducer($eSubscription);
		$eProducer = $this->producer($eContract);

		$cSubscriptionPayment = SubscriptionPayment::model()
			->select(['id', 'dueAt', 'amount'])
			->whereSubscription($eSubscription)
			->sort(['dueAt' => SORT_ASC])
			->getCollection(index: 'id');

		if($this->assertDecorPresent($cSubscriptionPayment->count() === 2, 'la souscription a ses deux échéances') === FALSE) {
			return;
		}

		$eSubscriptionPaymentFirst = $cSubscriptionPayment->first();

		$this->setClock($this->day(12).' 08:00:00');

		$history = $this->history($eProducer, $eCustomer, FALSE);

		$this->assertEquals([PaymentHistoryLib::SCHEDULED], array_column($history['lines'], 'kind'), 'l\'échéance arrivée n\'est pas la seule ligne');
		$this->assertEquals([$eSubscriptionPaymentFirst['id'], -$eSubscriptionPaymentFirst['amount']], [$history['lines'][0]['eSubscriptionPayment']['id'], $history['lines'][0]['amount']], 'la ligne n\'est pas l\'échéance arrivée à son montant');
		$this->assertEquals([$eSubscription['id']], array_map(fn(array $upcoming) => $upcoming['eSubscription']['id'], $history['upcoming']), 'l\'échéance à venir n\'est pas dans « À venir »');

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doPay', ['method' => $this->methodCash(), 'id' => $eSubscriptionPaymentFirst['id']]), 'témoin : l\'échéance n\'est pas notée réglée');

		$history = $this->history($eProducer, $eCustomer, FALSE);

		$this->assertEquals([PaymentHistoryLib::SCHEDULED_PAID, PaymentHistoryLib::SCHEDULED], array_column($history['lines'], 'kind'), 'le règlement de l\'échéance n\'est pas une ligne, au-dessus de l\'échéance');
		$this->assertEquals([$eSubscriptionPaymentFirst['amount'], $this->userProducer], [$history['lines'][0]['amount'], $history['lines'][0]['eElementAuthor']['id']], 'le règlement n\'est pas à son montant, ou ne nomme pas qui l\'a noté');
		$this->assertTrue($history['lines'][0]['eSubscriptionPayment']->assertUnpay(), 'le producteur ne peut pas annuler le règlement de l\'historique');
		$this->assertEquals([FALSE, TRUE], [$history['withBalance'], $history['withAuthor']], 'Par manque au règlement noté, ou Solde se montre sans cagnotte');

	}

	/**
	 * La cagnotte rend déjà ses vingt dernières lignes : deux échéances arrivées d'un second contrat en
	 * font vingt-deux, et la coupe garde les plus récentes.
	 */
	public function testTheLinesGoFromTheLatestAndStopAtTwenty(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::WALLET);

		$eCustomerAmap = $this->customer($eStructureAmap, 'Agathe');
		$eCustomer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $eCustomerAmap, $eProduct, $ePoint, $cDistribution));

		$eContractSchedule = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$this->tune($eContractSchedule, ['paymentMode' => Contract::SCHEDULE, 'invoicing' => Contract::MONTHLY, 'paymentDates' => [$this->day(10), $this->day(40)]]);
		$this->engage($eStructureAmap, $eContractSchedule, $eCustomerAmap, $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userProducer);

		$day = $this->day(60);

		foreach(range(1, 20) as $rank) {
			$this->setClock($day.' '.sprintf('%02d', $rank).':00:00');
			$this->credit($eCustomer, (float)$rank, 'zzTest '.$rank);
		}

		$history = $this->history($this->producer($eContract), $eCustomer, FALSE);

		$this->assertEquals(range(20.0, 1.0), array_column($history['lines'], 'amount'), 'les lignes ne vont pas de la plus récente à la plus ancienne, ou ne s\'arrêtent pas à vingt');

		$this->setClock($day.' 23:00:00');

		$this->debit($eCustomer, 1.0);

		$history = $this->history($this->producer($eContract), $eCustomer, FALSE);

		$this->assertEquals(20, count($history['lines']), 'les lignes ne s\'arrêtent pas à vingt');
		$this->assertEquals(-1.0, $history['lines'][0]['amount'], 'la ligne la plus récente n\'est pas en tête');
		$this->assertFalse(array_any($history['lines'], fn(array $line) => $line['kind'] === PaymentHistoryLib::SCHEDULED), 'une échéance plus ancienne que vingt lignes reste');

	}

	public function testTheCollectiveReadsTheWalletOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::WALLET);

		$eCustomerAmap = $this->customer($eStructureAmap, 'Agathe');
		$eCustomer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $eCustomerAmap, $eProduct, $ePoint, $cDistribution));
		$eProducer = $this->producer($eContract);

		// Un second contrat du producteur, sous l'échéancier, dont l'échéance arrive avec la première
		// distribution, sans y livrer : la vente de cette date reste celle de la cagnotte seule.
		$eContractSchedule = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$this->tune($eContractSchedule, ['paymentMode' => Contract::SCHEDULE, 'invoicing' => Contract::MONTHLY, 'paymentDates' => [$this->getDeliveryDate($this->nth($cDistribution, 0))]]);
		$eSubscriptionSchedule = $this->engage($eStructureAmap, $eContractSchedule, $eCustomerAmap, $eProduct, $ePoint, $cDistribution, array_slice($cDistribution->getIds(), 1));

		// Le bureau, puis le producteur, notent chacun un chèque, et le producteur débite la cagnotte à la main.
		$this->connect(self::USER);
		$this->credit($eCustomer, 10.0, 'zzTest chèque du bureau');

		$this->connect($this->userProducer);
		$this->credit($eCustomer, 7.0, 'zzTest chèque de la boutique');
		$this->debit($eCustomer, 1.0);

		$this->deliver($eProducer, $this->nth($cDistribution, 0));

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 0)))->modify('+1 day')->format('Y-m-d').' 08:00:00');

		// L'échéance réglée, que le producteur seul lit.
		$eSubscriptionPaymentSchedule = SubscriptionPayment::model()->select('id', 'amount')->whereSubscription($eSubscriptionSchedule)->get();

		// La note crédite la cagnotte du montant de l'échéance (`SubscriptionPaymentLib::payCollection()`) : le producteur l'écrit, le bureau ne la lit pas.
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doPay', ['method' => $this->methodCash(), 'id' => $eSubscriptionPaymentSchedule['id']]), 'témoin : l\'échéance n\'est pas notée réglée');

		$this->connect(self::USER);

		$history = $this->history($eProducer, $eCustomer, TRUE);

		$this->assertEquals([-3.5, 10.0], array_column($history['lines'], 'amount'), 'le bureau ne lit pas le débit de la distribution et son chèque seuls');
		$this->assertTrue($history['lines'][0]['eElementAuthor'] instanceof \structure\Structure and $history['lines'][0]['eElementAuthor']->is($eProducer['producer']), 'le débit noté par l\'équipe du producteur ne prend pas le nom du producteur');
		$this->assertEquals(self::USER, $history['lines'][1]['eElementAuthor']['id'], 'le chèque du bureau ne nomme pas qui l\'a noté');
		$this->assertFalse(array_any($history['lines'], fn(array $line) => $line['withDescription']), 'le bureau lit la description du producteur');
		$this->assertFalse($history['withBalance'], 'le bureau lit le solde de chaque ligne, d\'où se déduisent les lignes qu\'il ne voit pas');

		$html = new PaymentHistoryUi()->getPanel($eProducer, $eCustomer, $history)->body;

		$this->assertFalse(str_contains($html, 'zzTest chèque du bureau'), 'le panneau du bureau écrit la description d\'une ligne');

		$historyProducer = $this->history($eProducer, $eCustomer, FALSE);

		$this->assertEquals([$eSubscriptionPaymentSchedule['amount'], -3.5, -1.0, 7.0, 10.0], array_column($this->linesOf($historyProducer, PaymentHistoryLib::WALLET), 'amount'), 'témoin : le producteur ne lit pas toute la cagnotte, crédit de la note compris');
		$this->assertEquals([1, 1], [count($this->linesOf($historyProducer, PaymentHistoryLib::SCHEDULED)), count($this->linesOf($historyProducer, PaymentHistoryLib::SCHEDULED_PAID))], 'témoin : le producteur ne lit pas l\'échéance arrivée et son règlement');

		// Le point faible accepté : le bureau ne voit que l'auteur, et un membre du bureau qui est aussi
		// dans l'équipe du producteur fait paraitre ses chèques, même reçus à la boutique.
		$this->joinBureau($this->userProducer);

		$this->assertEquals([$eSubscriptionPaymentSchedule['amount'], -3.5, 7.0, 10.0], array_column($this->history($eProducer, $eCustomer, TRUE)['lines'], 'amount'), 'le chèque noté par un membre du bureau aussi dans l\'équipe du producteur ne parait pas au bureau');

	}

	public function testTheCustomerIsBoundToTheContracts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::SALE);

		$eCustomer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));
		$eProducer = $this->producer($eContract);

		// Un autre producteur de la même AMAP, et un adhérent qui y souscrit.
		$eProducerSecond = $this->link($this->structureSecond);
		$eContractSecond = $this->contract($eProducerSecond, $eContract['startAt'], $eContract['endAt']);
		$this->tune($eContractSecond, ['paymentMode' => Contract::WALLET]);
		$this->open($eContractSecond);

		$eCustomerSecond = $this->customer($this->getStructure($this->structureSecond), 'Odile');

		// Posée par le modèle, sans `build()` ni signature, qui vérifieraient la grille, les dates et la
		// charte du contrat : le test ne veut qu'une souscription de l'autre producteur pour cette fiche.
		$eSubscriptionSecond = new Subscription([
			'contract' => $eContractSecond,
			'customer' => $this->customer($eStructureAmap, 'Odile'),
			'customerProducer' => $eCustomerSecond,
			'shopPoint' => $ePoint,
			'startAt' => $eContractSecond['startAt'],
			'endAt' => $eContractSecond['endAt'],
			'status' => Subscription::SIGNED,
			'signedAt' => \Clock::datetime()
		]);

		Subscription::model()->insert($eSubscriptionSecond);

		$this->assertTrue(PaymentHistoryLib::getCustomer($eProducerSecond, $eCustomerSecond['id'], FALSE)->notEmpty(), 'témoin : l\'autre producteur ne trouve pas son adhérent');
		$this->assertTrue(PaymentHistoryLib::getCustomer($eProducer, $eCustomerSecond['id'], FALSE)->empty(), 'l\'adhérent d\'un autre producteur de la même AMAP est trouvé');
		$this->assertTrue(PaymentHistoryLib::getCustomer($eProducer, $eCustomer['id'], FALSE)->notEmpty(), 'témoin : le producteur ne trouve pas son adhérent');
		$this->assertTrue(PaymentHistoryLib::getCustomer($eProducer, $eCustomer['id'], TRUE)->empty(), 'le bureau trouve un adhérent sans souscription en cagnotte');

		$this->connect(self::USER);

		foreach([$eCustomerSecond['id'], NULL] as $customer) {
			$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/subscriptionPayment:history', ['id' => $eProducer['id'], 'customer' => $customer], 'GET')[0], 'l\'historique s\'ouvre sur une fiche que le rattachement ne règle pas');
		}

	}

	public function testTheCollectiveAndTheTeamReadNotTheReferent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::WALLET);

		$eCustomer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));
		$eProducer = $this->producer($eContract);

		$input = ['id' => $eProducer['id'], 'customer' => $eCustomer['id']];

		foreach([self::USER, $this->userProducer] as $user) {
			$this->connect($user);
			$this->assertEquals(\ViewAction::class, $this->executePage('amap/subscriptionPayment:history', $input, 'GET')[0], 'l\'historique ne s\'ouvre pas au bureau ou à l\'équipe du producteur ('.$user.')');
		}

		$this->connect($this->userEmployee);
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/subscriptionPayment:history', $input, 'GET')[0], 'l\'historique s\'ouvre à qui n\'est ni du bureau ni du producteur');

		$eUserReferent = $this->seedUser('zztest.historique.referent@example.org', 'Référent');

		$this->connect(self::USER);
		$this->customer($eStructureAmap, 'zzReferent', $eUserReferent);
		$this->designate($eProducer, $eUserReferent);

		$this->forgetSeed();
		$this->connect($eUserReferent['id']);

		$eProducerReferent = ProducerLib::getById($eProducer['id']);

		$this->assertTrue($eProducerReferent->canRead(), 'témoin : le référent ne lit pas le rattachement');
		$this->assertFalse($eProducerReferent->canReadPayments(), 'le référent lit ce que les adhérents règlent au producteur');
		$this->assertEquals([\NotAllowedAction::class, 'canReadPayments'], $this->executePage('amap/subscriptionPayment:history', $input, 'GET'), 'l\'historique s\'ouvre au référent');

	}

	public function testTheMethodAndTheDescriptionAreEscaped(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->modeScene(Contract::WALLET);

		$eCustomer = $this->customerProducer($this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution));
		$eProducer = $this->producer($eContract);

		$this->connect($this->userProducer);

		$this->credit($eCustomer, 5.0, '<b>zzTest</b>', '<i>zzMoyen</i>');

		$history = $this->history($eProducer, $eCustomer, FALSE);

		if($this->assertDecorPresent(count($history['lines']) === 1 and $history['lines'][0]['eWallet']['payment']->notEmpty(), 'le crédit porte son règlement') === FALSE) {
			return;
		}

		$html = new PaymentHistoryUi()->getPanel($eProducer, $eCustomer, $history)->body;

		$this->assertTrue(str_contains($html, encode('<b>zzTest</b>')) and str_contains($html, encode('<i>zzMoyen</i>')), 'témoin : la description ou le moyen ne s\'écrit pas');
		$this->assertFalse(str_contains($html, '<b>zzTest') or str_contains($html, '<i>zzMoyen'), 'la description ou le moyen s\'écrit sans échappement');

	}

	/** Le contrat de la scène au mode voulu, comme `SubscriptionPaymentCustomersTest::modeScene()`. */
	private function modeScene(string $paymentMode): array {

		$this->connect(self::USER);

		$scene = $this->scene();

		// Sans `build()`, qui ne vérifierait que l'appartenance de la valeur à son enum : le décor veut
		// un état du contrat, que `PaymentModeTest` éprouve par la route des réglages.
		$this->tune($scene[1], ['paymentMode' => $paymentMode, 'invoicing' => Contract::MONTHLY]);

		return $scene;

	}

	/** L'historique comme sa route le prépare. */
	private function history(Producer $eProducer, \selling\Customer $eCustomer, bool $forCollective): array {

		WalletLib::fillByProducer($eProducer);

		$eCustomerHistory = PaymentHistoryLib::getCustomer($eProducer, $eCustomer['id'], $forCollective);

		$this->assertTrue($eCustomerHistory->notEmpty(), 'témoin : l\'historique ne trouve pas l\'adhérent');

		return PaymentHistoryLib::getByCustomer($eProducer, $eCustomerHistory, $forCollective);

	}

	private function linesOf(array $history, string $kind): array {
		return array_values(array_filter($history['lines'], fn(array $line) => $line['kind'] === $kind));
	}

	/** La fiche de l'adhérent chez le producteur, qui porte la cagnotte et les ventes. */
	private function customerProducer(Subscription $eSubscription): \selling\Customer {

		$customer = Subscription::model()
			->select(['customerProducer'])
			->whereId($eSubscription)
			->get()['customerProducer']['id'];

		// La fiche est une ligne du producteur, qui la lit
		return $this->inStructure($this->structureProducerOf($eSubscription), fn() => \selling\CustomerLib::getById($customer));

	}

	/** Les ventes de la distribution créées, puis celle de la scène livrée. */
	private function deliver(Producer $eProducer, Distribution $eDistribution): \selling\Sale {

		SaleLib::createByDistribution($eProducer, DistributionLib::getById($eDistribution['id']));

		$eSale = \selling\Sale::model()
			->select(['id'])
			->whereShopDate($eDistribution['shopDate'])
			->sort(['id' => SORT_ASC])
			->get();

		$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);

		return $eSale;

	}

	/**
	 * Un crédit de la cagnotte, au nom de qui est connecté, par chèque quand le chèque est renommé
	 * (`$methodName`). Sans le panneau du crédit ni `build()`, que `WalletCreditTest` éprouve : le cas ne
	 * veut que la ligne et son règlement.
	 */
	private function credit(\selling\Customer $eCustomer, float $amount, string $description, ?string $methodName = NULL): void {

		// La fiche, sa cagnotte et le moyen de règlement sont des lignes du producteur, qui les lit et les écrit
		$this->inStructure($eCustomer['structure'], fn() => $this->writeCredit($eCustomer, $amount, $description, $methodName));

	}

	private function writeCredit(\selling\Customer $eCustomer, float $amount, string $description, ?string $methodName): void {

		$eCustomer = \selling\CustomerLib::getById($eCustomer['id']);

		$eWallet = new \payment\Wallet([
			'customer' => $eCustomer,
			'structure' => $eCustomer['structure'],
			'source' => \payment\Wallet::IN_MANUAL,
			'amount' => $amount,
			'description' => $description,
			'createdAt' => \Clock::datetime()
		]);

		if($methodName !== NULL) {

			$eMethod = \payment\MethodLib::getByFqn($eCustomer['structure'], \payment\MethodLib::CHECK);

			// Le règlement recopie le nom que la structure a donné au moyen. Écrit par le modèle, sans
			// `build()`, qui ne vérifierait que sa longueur : le décor veut un nom que le panneau échappe.
			\payment\Method::model()->update($eMethod, ['name' => $methodName]);
			\payment\MethodLib::deleteCache($eCustomer['structure']);

			$eWallet['source'] = \payment\Wallet::IN_PAYMENT;
			$eWallet['payment'] = new \payment\Payment([
				'method' => \payment\MethodLib::getByFqn($eCustomer['structure'], \payment\MethodLib::CHECK),
				'paidAt' => \Clock::date()
			]);

		}

		\payment\WalletLib::create($eWallet);

	}

	/** Un débit de la cagnotte noté à la main, au nom de qui est connecté, par la même entrée. */
	private function debit(\selling\Customer $eCustomer, float $amount): void {

		// La fiche et sa cagnotte sont des lignes du producteur, qui les lit et les écrit
		$this->inStructure($eCustomer['structure'], function() use($eCustomer, $amount) {

			$eCustomer = \selling\CustomerLib::getById($eCustomer['id']);

			\payment\WalletLib::create(new \payment\Wallet([
				'customer' => $eCustomer,
				'structure' => $eCustomer['structure'],
				'source' => \payment\Wallet::OUT_MANUAL,
				'amount' => $amount,
				'createdAt' => \Clock::datetime()
			]));

		});

	}

	/**
	 * Une vente de la boutique du producteur, qu'aucune souscription ne porte, réglée par la cagnotte de
	 * l'adhérent par l'entrée du produit qui rattache un règlement à sa vente, comme `PayCollectionTest`.
	 */
	private function shopSale(\selling\Customer $eCustomer): \selling\Sale {

		$eStructure = $this->getStructure($this->structureFirst);

		// La vente, sa fiche et son règlement sont des lignes du producteur, qui les écrit et les lit
		return $this->inStructure($eStructure, function() use($eStructure, $eCustomer) {

			$eSale = new \selling\Sale([
				'structure' => $eStructure,
				'profile' => \selling\Sale::SALE,
				'customer' => \selling\CustomerLib::getById($eCustomer['id']),
				'type' => \selling\Customer::PRIVATE,
				'taxes' => \selling\Sale::INCLUDING,
				'hasVat' => TRUE,
				'vatApplication' => \selling\Sale::NORMAL,
				'preparationStatus' => \selling\Sale::DRAFT,
				'deliveredAt' => \Clock::date(),
				'shop' => new \shop\Shop(),
				'shopDate' => new \shop\Date()
			]);

			\selling\SaleLib::create($eSale);

			\payment\PaymentTransactionLib::createForTransaction(\selling\SaleLib::getById($eSale['id']), new \payment\Payment([
				'method' => \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::WALLET),
				'status' => \payment\Payment::PAID,
				'amountIncludingVat' => 2.0,
				'paidAt' => \Clock::date()
			]));

			return $eSale;

		});

	}

	/** Un règlement de la vente, par l'entrée du produit qui rattache un règlement à sa vente. */
	private function paySale(\selling\Sale $eSale, string $fqn, string $status, string $paidAt): void {

		// Le règlement est une ligne du producteur, qui l'écrit
		$this->inStructure($this->getStructure($this->structureFirst), fn() => \payment\PaymentTransactionLib::createForTransaction(\selling\SaleLib::getById($eSale['id']), new \payment\Payment([
			'method' => \payment\MethodLib::getByFqn($this->getStructure($this->structureFirst), $fqn),
			'status' => $status,
			'amountIncludingVat' => 3.5,
			'paidAt' => ($status === \payment\Payment::PAID) ? $paidAt : NULL
		])));

	}

	/** Un règlement de la facture, par la même entrée. */
	private function payInvoice(\selling\Invoice $eInvoice, string $paidAt, string $method = \payment\MethodLib::TRANSFER): void {

		// Le règlement est une ligne du producteur, qui l'écrit
		$this->inStructure($this->getStructure($this->structureFirst), fn() => \payment\PaymentTransactionLib::createForTransaction(\selling\InvoiceLib::getById($eInvoice['id']), new \payment\Payment([
			'method' => \payment\MethodLib::getByFqn($this->getStructure($this->structureFirst), $method),
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => 3.5,
			'paidAt' => $paidAt
		])));

	}

	/**
	 * La facture des ventes, émise par la route que le bouton de l'écran de facturation poste, comme
	 * `SubscriptionPaymentCustomersTest::invoice()`. La fiche légale est écrite en direct et non par
	 * `build()` : elle n'est pas ce que le test éprouve, et la facture ne veut que les trois colonnes que
	 * lit `isLegalInfo()`.
	 */
	private function invoice(\Collection $cSale, \selling\Customer $eCustomer): void {

		\structure\Structure::model()->update($this->getStructure($this->structureFirst), [
			'legalName' => 'zzTest Fournil du Chemin creux',
			'legalCity' => 'Auch',
			'siret' => '00000000000000'
		]);

		$this->connect($this->userProducer);

		$this->assertEquals(\RedirectAction::class, $this->executePage('selling/invoice:doCreateMonthly', [
			'structure' => $this->structureFirst,
			'sales' => [implode(',', $cSale->getIds())],
			'date' => \Clock::date(),
			'dueDate' => '',
			'paymentCondition' => '',
			'header' => '',
			'footer' => '',
			'status' => \selling\Invoice::CONFIRMED
		])[0], 'témoin : la facture des ventes est refusée');

	}

	/**
	 * Le compte entre au bureau de l'AMAP. Sans `build()`, qui ne vérifierait que l'appartenance du rôle
	 * à la structure, que `RoleLib::getOne()` garantit : le décor veut un membre qui gère, pas l'invitation.
	 */
	private function joinBureau(int $user): void {

		$eStructureAmap = $this->getStructure($this->amap);

		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($user),
			'structure' => $eStructureAmap,
			'role' => \structure\RoleLib::getOne($eStructureAmap, 'admin'),
			'status' => \structure\Member::IN
		]));

		$this->forgetSeed();

	}

	/** La désignation par le panneau du bureau, `build()` compris, comme `BalanceFixtureTest::designate()`. */
	private function designate(Producer $eProducer, \user\User $eUser): void {

		$eReferent = new Referent(['producer' => $eProducer]);

		ReferentLib::prepareCreate($eReferent);

		$fw = new \FailWatch();

		$eReferent->build(ReferentLib::getPropertiesCreate(), ['user' => $eUser['id']], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('désignation de '.$eUser['email'].' refusée : '.json_encode($fw->get())));

		ReferentLib::create($eReferent);

	}

}
?>
