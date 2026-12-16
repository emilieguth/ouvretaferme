<?php
namespace payment;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Un mode de règlement se réserve aux particuliers, aux professionnels, ou se propose aux deux (chantier caisse, lot
 * R20). Une vente sans client compte pour un particulier, et la caisse vend toujours comme à un particulier. Effet de
 * commerce est réservé aux professionnels dans toutes les structures et sur la ligne modèle, et la cagnotte aux particuliers,
 * sans qu'une structure puisse le modifier.
 *
 * Le refus ne joue que sur un mode qui change : des règlements par effet de commerce ont été enregistrés pour des
 * particuliers avant la réserve, et ils restent modifiables.
 *
 * Les clients, les ventes et le règlement hérité se sèment dans F1, structure du décor, dans la transaction de chaque
 * méthode, comme le réglage de la caisse que pose testMarketDefaultIgnoresAProMethod(). Aucun règlement d'un cas
 * n'est écrit : `prepare()` rend une collection que seul `replaceCollection()` enregistrerait.
 *
 * Lancement : dev/test package=payment file=MethodCustomerType
 */
class MethodCustomerTypeTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	protected function getTransactionModel(): \ModuleModel {
		return Payment::model();
	}

	public function testAcceptCustomerType(): void {

		$eCustomerPrivate = new \selling\Customer(['id' => 1, 'type' => \selling\Customer::PRIVATE]);
		$eCustomerPro = new \selling\Customer(['id' => 2, 'type' => \selling\Customer::PRO]);
		$eCustomerNone = new \selling\Customer();

		$cases = [
			Method::ALL => [TRUE, TRUE, TRUE],
			Method::PRIVATE => [TRUE, FALSE, TRUE],
			Method::PRO => [FALSE, TRUE, FALSE],
		];

		foreach($cases as $customerType => [$private, $pro, $none]) {

			$eMethod = new Method(['customerType' => $customerType]);

			$this->assertEquals($private, $eMethod->acceptCustomerType($eCustomerPrivate), $customerType.' pour un particulier');
			$this->assertEquals($pro, $eMethod->acceptCustomerType($eCustomerPro), $customerType.' pour un professionnel');
			$this->assertEquals($none, $eMethod->acceptCustomerType($eCustomerNone), $customerType.' sans client, compté pour un particulier');

		}

	}

	/**
	 * La migration du 2026-10-30 a réservé Effet de commerce aux professionnels, ligne modèle comprise. Une structure
	 * peut ensuite l'ouvrir aux particuliers (`Method::acceptCustomerTypeUpdate()` ne fige que la cagnotte) : seule la
	 * ligne modèle reste garantie.
	 */
	public function testBillExchangeTemplateIsPro(): void {

		$eMethodTemplate = MethodLib::getTemplates()->find(fn(Method $e) => $e['fqn'] === MethodLib::BILL_EXCHANGE, limit: 1, default: new Method());

		if($this->assertDecorPresent($eMethodTemplate->notEmpty(), 'la ligne modèle de l\'effet de commerce') === FALSE) {
			return;
		}

		$this->assertEquals(Method::PRO, $eMethodTemplate['customerType'], 'une structure neuve le copie réservé aux professionnels');

	}

	/** La migration du 2026-10-31 a réservé la cagnotte aux particuliers partout, ligne modèle comprise. */
	public function testWalletIsPrivateEverywhere(): void {

		$this->assertEquals(0, Method::model()
			->whereFqn(MethodLib::WALLET)
			->whereCustomerType('!=', Method::PRIVATE)
			->count(), 'aucune cagnotte ouverte aux professionnels');

		$eMethodTemplate = MethodLib::getTemplates()->find(fn(Method $e) => $e['fqn'] === MethodLib::WALLET, limit: 1, default: new Method());

		if($this->assertDecorPresent($eMethodTemplate->notEmpty(), 'la ligne modèle de la cagnotte') === FALSE) {
			return;
		}

		$this->assertEquals(Method::PRIVATE, $eMethodTemplate['customerType'], 'une structure neuve la copie réservée aux particuliers');

	}

	/** Le type de client de la cagnotte ne se modifie pas, celui des autres modes si. */
	public function testWalletCustomerTypeIsNotUpdatable(): void {

		$getProperties = MethodLib::getPropertiesUpdate();

		// La structure et le prestataire, que lisent la garde de l'état (`Method::acceptStatusUpdate()`) et le nom d'une carte
		$this->assertFalse(in_array('customerType', $getProperties(new Method(['fqn' => MethodLib::WALLET, 'structure' => new \structure\Structure(), 'cardProvider' => NULL]))), 'la cagnotte');
		$this->assertTrue(in_array('customerType', $getProperties(new Method(['fqn' => MethodLib::CASH, 'structure' => new \structure\Structure(), 'cardProvider' => NULL]))), 'les espèces');

	}

	/** La caisse ne propose jamais un mode réservé aux professionnels, même à un client nommé. */
	public function testMarketNeverOffersAProMethod(): void {

		$eSale = $this->getSale(\selling\Customer::PRO);

		$eMethod = MethodLib::getByFqn($eSale['structure'], MethodLib::BILL_EXCHANGE);

		if($this->assertDecorPresent($eMethod->notEmpty(), 'l\'effet de commerce de la structure') === FALSE) {
			return;
		}

		$this->assertFalse(MethodLib::getForMarket($eSale['structure'], new \selling\Customer())->offsetExists($eMethod['id']), 'sans client');
		$this->assertFalse(MethodLib::getForMarket($eSale['structure'], $eSale['customer'])->offsetExists($eMethod['id']), 'avec un client professionnel');

	}

	/** Un mode par défaut de la caisse posé sur l'effet de commerce avant la réserve se lit comme vide. */
	public function testMarketDefaultIgnoresAProMethod(): void {

		$eSale = $this->getSale(\selling\Customer::PRO);

		$eStructure = $eSale['structure'];

		$eMethodBill = MethodLib::getByFqn($eStructure, MethodLib::BILL_EXCHANGE);
		$eMethodCash = MethodLib::getByFqn($eStructure, MethodLib::CASH);

		if($this->assertDecorPresent($eMethodBill->notEmpty() and $eMethodCash->notEmpty(), 'l\'effet de commerce et les espèces de la structure') === FALSE) {
			return;
		}

		// Le réglage se pose comme avant la réserve, ce que `build()` refuserait désormais : c'est l'état hérité qu'on éprouve
		\selling\ConfigurationLib::updateProperty($eStructure, 'marketSalePaymentMethod', new Method(['id' => $eMethodBill['id']]));

		$this->assertTrue(MethodLib::getMarketDefault($eStructure)->empty(), 'l\'effet de commerce reste le mode par défaut de la caisse');

		\selling\ConfigurationLib::updateProperty($eStructure, 'marketSalePaymentMethod', new Method(['id' => $eMethodCash['id']]));

		$this->assertTrue(MethodLib::getMarketDefault($eStructure)->is($eMethodCash), 'témoin : les espèces ne sont plus le mode par défaut');

	}

	/** Ailleurs, un mode n'est proposé qu'au type de client à qui il est réservé. */
	public function testManualPaymentFollowsTheCustomerType(): void {

		foreach([\selling\Customer::PRIVATE => FALSE, \selling\Customer::PRO => TRUE] as $type => $offered) {

			$eSale = $this->getSale($type);

			$eMethod = MethodLib::getByFqn($eSale['structure'], MethodLib::BILL_EXCHANGE);

			if(
				$this->assertDecorPresent($eMethod->notEmpty(), 'l\'effet de commerce de la structure') === FALSE or
				$eMethod['status'] !== Method::ACTIVE
			) {
				continue;
			}

			$this->assertEquals($offered, MethodLib::getForManualPayment($eSale['structure'], $eSale['customer'])->offsetExists($eMethod['id']), 'effet de commerce pour un client '.$type);

		}

	}

	/** Un nouveau règlement par effet de commerce est refusé à un particulier, et passe pour un professionnel. */
	public function testNewPaymentIsRefusedForTheWrongCustomer(): void {

		foreach([\selling\Customer::PRIVATE => TRUE, \selling\Customer::PRO => FALSE] as $type => $refused) {

			$eSale = $this->getSale($type);

			$eMethod = MethodLib::getByFqn($eSale['structure'], MethodLib::BILL_EXCHANGE);

			if($this->assertDecorPresent($eMethod->notEmpty(), 'l\'effet de commerce de la structure') === FALSE) {
				return;
			}

			$fw = new \FailWatch();

			// prepare() conclut le build() de chaque règlement par `$fw->validate()`, qui lève sur un refus
			try {
				PaymentTransactionLib::prepare($eSale, $this->getInput($eSale, ['', ''], [$eMethod['id']]));
			} catch(\FailAction) {
			}

			$this->assertEquals($refused, $fw->has('Payment::method.customerType'), 'client '.$type);

		}

	}

	/** Un règlement enregistré avant la réserve garde son mode quand on modifie la vente. */
	public function testExistingPaymentKeepsItsMethod(): void {

		$eSale = $this->getSale(\selling\Customer::PRIVATE);
		$eMethod = MethodLib::getByFqn($eSale['structure'], MethodLib::BILL_EXCHANGE);

		if($this->assertDecorPresent($eMethod->notEmpty(), 'l\'effet de commerce de la structure') === FALSE) {
			return;
		}

		// Sans `build()`, qui refuse désormais l'effet de commerce à un particulier (`Payment::method.customerType`) :
		// c'est le règlement enregistré avant la réserve qu'on éprouve
		$this->inStructure($eSale['structure'], fn() => PaymentTransactionLib::createForTransaction($eSale, new Payment([
			'method' => $eMethod,
			'status' => Payment::NOT_PAID,
			'amountIncludingVat' => 1.0,
		])));

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$cPayment = PaymentTransactionLib::getAll($eSale, index: 'id');

		$fw = new \FailWatch();

		try {
			PaymentTransactionLib::prepare($eSale, $this->getInput(
				$eSale,
				array_merge(array_map(strval(...), $cPayment->getIds()), ['']),
				array_values($cPayment->makeArray(fn(Payment $e) => $e['method']['id']))
			));
		} catch(\FailAction) {
		}

		$this->assertFalse($fw->has('Payment::method.customerType'), 'le mode déjà posé passe : '.json_encode($fw->get()));

	}

	/**
	 * Une vente ouverte de F1 à un client neuf du type `$type`, dans la transaction de la méthode.
	 */
	private function getSale(string $type): \selling\Sale {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		return $this->inStructure($eStructure, function() use($eStructure, $type) {

			$identity = match($type) {
				\selling\Customer::PRIVATE => [
					'destination' => \selling\Customer::INDIVIDUAL,
					'firstName' => 'Réserve',
					'lastName' => 'Particulier',
					'name' => NULL,
					'commercialName' => NULL,
					'legalName' => NULL,
				],
				\selling\Customer::PRO => [
					'destination' => NULL,
					'firstName' => NULL,
					'lastName' => NULL,
					'name' => 'Réserve professionnel',
					'commercialName' => 'Réserve professionnel',
					'legalName' => 'Réserve professionnel',
				],
			};

			$eCustomer = new \selling\Customer([
				'structure' => $eStructure,
				'type' => $type,
				'user' => new \user\User(),
				'invoiceCountry' => \user\CountryLib::getByCode('FR'),
				'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			] + $identity);

			// Sans build() : il aurait vérifié les noms et les pays postés par le formulaire, que le décor fixe lui-même
			\selling\CustomerLib::create($eCustomer);

			$eSale = new \selling\Sale([
				'structure' => $eStructure,
				'profile' => \selling\Sale::SALE,
				'customer' => $eCustomer,
				'type' => $eCustomer['type'],
				'taxes' => \selling\Sale::INCLUDING,
				'preparationStatus' => \selling\Sale::CONFIRMED,
				'deliveredAt' => \Clock::date(),
				'shop' => new \shop\Shop(),
				'shopDate' => new \shop\Date(),
				'shopPoint' => new \shop\Point(),
				'discountPercent' => 0,
				'discountValue' => 0,
			]);

			// Sans build(), comme `PaymentPrepareTest::createPaymentZero()` : une vente du jour, sans article
			\selling\SaleLib::fillVat($eSale);
			\selling\SaleLib::create($eSale);

			return \selling\Sale::model()
				->select(\selling\Sale::getSelection())
				->whereId($eSale)
				->get();

		});

	}

	/** Le formulaire des règlements tel que le panneau le poste : un règlement par position, plus la ligne vide du gabarit. */
	private function getInput(\selling\Sale $eSale, array $ids, array $methods): array {

		$count = count($methods);

		return [
			'id' => $eSale['id'],
			'payment' => $ids,
			'method' => $methods,
			'status' => array_fill(0, $count, Payment::NOT_PAID),
			'amountIncludingVat' => array_fill(0, $count, 1.0),
			'paidAt' => array_fill(0, $count, ''),
		];

	}

}
?>
