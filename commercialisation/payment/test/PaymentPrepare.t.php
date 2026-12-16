<?php
namespace payment;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * `PaymentTransactionLib::prepare()` ne fait que lire et construire les règlements : elle n'ouvre
 * plus de transaction. Celle qu'elle ouvrait restait ouverte sur chacun de ses refus
 * (`Payment::future`, règlement en ligne posté à la main), qui rendent la main par un `return`, et
 * l'appelant repartait avec un étage de trop. Témoin : `selling/SaleApi`,
 * `testUpdatePaymentsRejectsFuturePaidAt()`, par la route `sale/{id}/payments`.
 *
 * Un règlement payé qui revient à 0, ou avec un montant qui n'est pas un nombre, se refuse sous son
 * montant au lieu de sauter et d'être effacé ; une ligne neuve à 0, et un règlement enregistré à 0 €
 * reposté tel quel, sautent comme avant.
 *
 * Une carte en ligne n'est posée que par l'encaissement Stripe : ni une ligne neuve ni un autre mode ne le
 * deviennent, et celle que Stripe n'atteste pas encore revient avec son statut, son montant et sa date.
 *
 * La vente est lue dans la base de dev, copie de production, et `prepare()` n'écrit rien : il rend une collection
 * que seul `replaceCollection()` enregistrerait. Les cas du règlement à 0 € et du règlement non payé sans montant
 * sèment leur client, leur vente et leur règlement dans F1, structure du décor, dans la transaction de la méthode.
 *
 * Lancement : dev/test package=payment file=PaymentPrepare
 */
class PaymentPrepareTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	protected function getTransactionModel(): \ModuleModel {
		return Payment::model();
	}

	private function getSale(): \selling\Sale {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereCustomer('!=', NULL)
			// Une vente d'abonnement borne ses règlements (`\selling\Sale::acceptPaidAmount()`) : le règlement de 5 € du
			// témoin y serait refusé pour une autre raison que celle que le test éprouve
			->wherePass(NULL)
			->sort(['id' => SORT_DESC])
			->get();

	}

	private function getInput(\selling\Sale $eSale, string $paidAt): array {

		$eMethod = MethodLib::getForManualPayment($eSale['structure'], $eSale['customer'])->first();

		return [
			'id' => $eSale['id'],
			'payment' => ['', ''],
			'method' => [$eMethod['id']],
			'status' => [Payment::PAID],
			'amountIncludingVat' => [5.0],
			'paidAt' => [$paidAt],
		];

	}

	public function testFutureRefusalLeavesTheCallerTransaction(): void {

		$eSale = $this->getSale();
		$states = \ModuleModel::getTransactionStates();

		$fw = new \FailWatch();

		$cPayment = PaymentTransactionLib::prepare($eSale, $this->getInput($eSale, date('Y-m-d', strtotime('+ 10 days'))));

		$this->assertTrue($fw->has('Payment::future'), 'un règlement daté dans le futur est refusé');
		$this->assertTrue($cPayment->empty(), 'et rien n\'est rendu à enregistrer');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'la transaction de l\'appelant est rendue telle qu\'elle était');

	}

	public function testAcceptedPaymentLeavesTheCallerTransaction(): void {

		$eSale = $this->getSale();
		$states = \ModuleModel::getTransactionStates();

		$fw = new \FailWatch();

		$cPayment = PaymentTransactionLib::prepare($eSale, $this->getInput($eSale, date('Y-m-d')));

		$this->assertTrue($fw->ok(), 'témoin : un règlement du jour passe');
		$this->assertEquals(1, $cPayment->count(), 'et se rend à enregistrer');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'la transaction de l\'appelant est rendue telle qu\'elle était');

	}

	/**
	 * Un règlement payé qui revient à 0, ou avec un montant qui n'est pas un nombre, se refuse sous
	 * son montant : la ligne sautait comme une ligne neuve sans montant, et le règlement enregistré
	 * était effacé sans un mot. Le formulaire comme l'API. Une case vidée se refusait déjà, par
	 * l'étape `empty` du montant.
	 */
	public function testAPaidPaymentThatLosesItsAmountIsRefused(): void {

		$ePayment = $this->getPaymentAlone();

		if($ePayment->empty()) {
			$this->assertFail('la base de dev n\'a aucune vente portant un seul règlement payé et modifiable');
			return;
		}

		$eSale = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($ePayment['sale']['id'])
			->get();

		$form = fn(mixed $amount) => [
			'id' => $eSale['id'],
			'payment' => [$ePayment['id'], ''],
			'method' => [$ePayment['method']['id']],
			'status' => [Payment::PAID],
			'amountIncludingVat' => [$amount],
			'paidAt' => [$ePayment['paidAt']]
		];

		$api = fn(mixed $amount) => ['payments' => [[
			'id' => $ePayment['id'],
			'method' => $ePayment['method']['id'],
			'status' => Payment::PAID,
			'amountIncludingVat' => $amount,
			'paidAt' => $ePayment['paidAt']
		]]];

		foreach([
			'formulaire, montant à zéro' => [$form('0'), NULL, 'Payment::amountIncludingVat.empty'],
			'formulaire, montant qui n\'est pas un nombre' => [$form('abc'), NULL, 'Payment::amountIncludingVat.check'],
			'API, montant à zéro' => [$api(0), 'api', 'Payment::amountIncludingVat.empty'],
			'API, montant en tableau' => [$api([12]), 'api', 'Payment::amountIncludingVat.check']
		] as $case => [$input, $origin, $failName]) {

			$fw = new \FailWatch();

			$cPayment = PaymentTransactionLib::prepare($eSale, $input, $origin);

			$this->assertEquals([[$failName, 'amountIncludingVat[0]']], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()), $case.' : le règlement enregistré perd son montant sans refus, ou le refus se pose ailleurs');
			$this->assertTrue($cPayment->empty(), $case.' : un règlement est rendu à enregistrer');

		}

		$fw = new \FailWatch();

		PaymentTransactionLib::prepare($eSale, $form((string)$ePayment['amountIncludingVat']));

		$this->assertTrue($fw->ok(), 'témoin : le règlement reposté tel quel est refusé');

	}

	/**
	 * Un règlement non payé sans montant, celui que la création d'une vente pose, reposté « Payé »
	 * à 0 se refuse sous son montant : il n'a pas été enregistré à 0 €, il n'a rien à reprendre, et
	 * sauter l'effacerait. Le cas sème sa vente et son règlement par un mode manuel : une carte en ligne
	 * que Stripe n'atteste pas se refuserait plus tôt, pour une autre raison (`Payment::method.online`).
	 */
	public function testANotPaidPaymentPostedPaidAtZeroIsRefused(): void {

		$ePayment = $this->createPaymentAlone(Payment::NOT_PAID, NULL);

		if($ePayment->empty()) {
			return;
		}

		$eSale = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($ePayment['sale']['id'])
			->get();

		$fw = new \FailWatch();

		$cPayment = PaymentTransactionLib::prepare($eSale, [
			'id' => $eSale['id'],
			'payment' => [$ePayment['id'], ''],
			'method' => [$ePayment['method']['id']],
			'status' => [Payment::PAID],
			'amountIncludingVat' => ['0'],
			'paidAt' => [\Clock::date()]
		]);

		$this->assertEquals([['Payment::amountIncludingVat.empty', 'amountIncludingVat[0]']], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()), 'le règlement non payé sans montant, reposté payé à 0, saute au lieu de se refuser');
		$this->assertTrue($cPayment->empty(), 'un règlement est rendu à enregistrer');

	}

	/**
	 * Une ligne neuve à 0 n'est pas un règlement et saute sans refus, et un règlement enregistré à
	 * 0 € (vente à 0 €) reposté tel quel saute comme avant.
	 */
	public function testANewEmptyLineAndAZeroPaymentStillSkip(): void {

		$eSale = $this->getSale();

		$input = $this->getInput($eSale, date('Y-m-d'));
		$input['amountIncludingVat'] = ['0'];

		$fw = new \FailWatch();

		$cPayment = PaymentTransactionLib::prepare($eSale, $input);

		$this->assertTrue($fw->ok(), 'une ligne neuve à 0 est refusée');
		$this->assertTrue($cPayment->empty(), 'une ligne neuve à 0 est rendue à enregistrer');

		$ePaymentZero = $this->createPaymentAlone(Payment::PAID, 0.0);

		if($ePaymentZero->empty()) {
			return;
		}

		$eSaleZero = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($ePaymentZero['sale']['id'])
			->get();

		$fw = new \FailWatch();

		PaymentTransactionLib::prepare($eSaleZero, [
			'id' => $eSaleZero['id'],
			'payment' => [$ePaymentZero['id'], ''],
			'method' => [$ePaymentZero['method']['id']],
			'status' => [Payment::PAID],
			'amountIncludingVat' => ['0'],
			'paidAt' => [$ePaymentZero['paidAt']]
		]);

		$this->assertTrue($fw->ok(), 'un règlement enregistré à 0 € et reposté tel quel est refusé');

	}

	/**
	 * Un règlement saisi à la main ne devient pas une carte en ligne, ni par le formulaire ni par l'API, et une ligne neuve
	 * non plus, à 0 € comprise, qui sautait avant d'être refusée.
	 */
	public function testAManualPaymentDoesNotBecomeOnline(): void {

		$ePayment = $this->getPaymentAlone();

		if($ePayment->empty()) {
			$this->assertFail('la base de dev n\'a aucune vente portant un seul règlement payé et modifiable');
			return;
		}

		$eSale = $this->getSaleOf($ePayment);
		$eMethodOnline = MethodLib::getByFqn($eSale['structure'], MethodLib::ONLINE_CARD);

		if($eMethodOnline->empty() or $ePayment['method']->is($eMethodOnline)) {
			$this->assertFail('le règlement témoin est déjà une carte en ligne, ou sa structure n\'en a pas');
			return;
		}

		$amount = (string)$ePayment['amountIncludingVat'];

		foreach([
			'formulaire, règlement existant' => [$this->getForm([$ePayment['id']], [$eMethodOnline['id']], [Payment::PAID], [$amount], [$ePayment['paidAt']]), NULL],
			'API, règlement existant' => [$this->getApi([$ePayment['id']], [$eMethodOnline['id']], [Payment::PAID], [$amount], [$ePayment['paidAt']]), 'api'],
			'formulaire, ligne neuve' => [$this->getForm([$ePayment['id'], ''], [$ePayment['method']['id'], $eMethodOnline['id']], [Payment::PAID, ''], [$amount, '3'], [$ePayment['paidAt'], date('Y-m-d')]), NULL],
			'formulaire, ligne neuve à 0 €' => [$this->getForm([$ePayment['id'], ''], [$ePayment['method']['id'], $eMethodOnline['id']], [Payment::PAID, ''], [$amount, '0'], [$ePayment['paidAt'], date('Y-m-d')]), NULL],
		] as $case => [$input, $origin]) {

			$position = count($input['payments'] ?? $input['method']) - 1;

			$this->assertPrepareRefused($eSale, $input, $origin, 'Payment::method.online', 'payment['.$position.']', $case);

		}

	}

	/**
	 * Une carte en ligne que Stripe n'atteste pas revient telle quelle : non payée, elle ne se passe pas payée, ni seule ni
	 * à côté d'une ligne neuve qui forcerait son statut ; payée, elle garde son montant et sa date. Elle change de mode.
	 */
	public function testAnUnattestedOnlinePaymentComesBackUnchanged(): void {

		$ePaymentWaiting = $this->getPaymentOnline(Payment::NOT_PAID);
		$ePaymentPaid = $this->getPaymentOnline(Payment::PAID);

		if($ePaymentWaiting->empty() or $ePaymentPaid->empty()) {
			$this->assertFail('la base de dev n\'a aucune vente portant une seule carte en ligne sans attestation de Stripe, non payée et payée');
			return;
		}

		$eSale = $this->getSaleOf($ePaymentWaiting);
		$eMethodOther = MethodLib::getForManualPayment($eSale['structure'], $eSale['customer'])->first();
		$online = $ePaymentWaiting['method']['id'];

		$fw = new \FailWatch();
		$cPayment = PaymentTransactionLib::prepare($eSale, $this->getForm([$ePaymentWaiting['id']], [$online], [Payment::NOT_PAID], [''], ['']));
		$this->assertTrue($fw->ok() and $cPayment->count() === 1, 'témoin : la carte en ligne non payée repostée telle quelle est refusée');

		$this->assertPrepareRefused($eSale, $this->getForm([$ePaymentWaiting['id']], [$online], [Payment::PAID], ['5'], [date('Y-m-d')]), NULL, 'Payment::method.online', 'payment[0]', 'non payée passée payée');
		$this->assertPrepareRefused($eSale, $this->getForm([$ePaymentWaiting['id'], ''], [$online, $eMethodOther['id']], ['', ''], ['5', '3'], [date('Y-m-d'), date('Y-m-d')]), NULL, 'Payment::method.onlineWaiting', 'payment[0]', 'non payée à côté d\'une ligne neuve');

		$fw = new \FailWatch();
		$cPayment = PaymentTransactionLib::prepare($eSale, $this->getForm([$ePaymentWaiting['id']], [$eMethodOther['id']], [Payment::NOT_PAID], [''], ['']));
		$this->assertTrue($fw->ok() and $cPayment->count() === 1, 'la carte en ligne non payée ne change pas de mode');

		// Aucune carte en ligne en échec n'est seule sur sa vente en dev : la non payée le devient, ce que seul le
		// prestataire fait (`PaymentLib::unpay()`), dans la transaction que le test défait
		Payment::model()->update($ePaymentWaiting, ['status' => Payment::FAILED]);

		$fw = new \FailWatch();
		PaymentTransactionLib::prepare($eSale, $this->getForm([$ePaymentWaiting['id']], [$online], [Payment::FAILED], [''], ['']));
		$this->assertTrue($fw->ok(), 'témoin : la carte en ligne en échec repostée telle quelle est refusée');

		$this->assertPrepareRefused($eSale, $this->getForm([$ePaymentWaiting['id'], ''], [$online, $eMethodOther['id']], ['', ''], ['5', '3'], [date('Y-m-d'), date('Y-m-d')]), NULL, 'Payment::method.onlineWaiting', 'payment[0]', 'en échec à côté d\'une ligne neuve');

		$eSalePaid = $this->getSaleOf($ePaymentPaid);
		$onlinePaid = $ePaymentPaid['method']['id'];
		$amount = (string)$ePaymentPaid['amountIncludingVat'];
		$amountOther = (string)($ePaymentPaid['amountIncludingVat'] + 1);
		$eMethodOtherPaid = MethodLib::getForManualPayment($eSalePaid['structure'], $eSalePaid['customer'])->first();

		$fw = new \FailWatch();
		PaymentTransactionLib::prepare($eSalePaid, $this->getForm([$ePaymentPaid['id']], [$onlinePaid], [Payment::PAID], [$amount], [$ePaymentPaid['paidAt']]));
		$this->assertTrue($fw->ok(), 'témoin : la carte en ligne payée repostée telle quelle est refusée');

		$fw = new \FailWatch();
		PaymentTransactionLib::prepare($eSalePaid, $this->getForm([$ePaymentPaid['id'], ''], [$onlinePaid, $eMethodOtherPaid['id']], ['', ''], [$amount, '3'], [$ePaymentPaid['paidAt'], date('Y-m-d')]));
		$this->assertTrue($fw->ok(), 'la carte en ligne payée, inchangée, refuse une ligne ajoutée à côté');

		foreach([
			'payée, montant changé' => [$this->getForm([$ePaymentPaid['id']], [$onlinePaid], [Payment::PAID], [$amountOther], [$ePaymentPaid['paidAt']]), NULL],
			'payée, montant changé à côté d\'une ligne neuve' => [$this->getForm([$ePaymentPaid['id'], ''], [$onlinePaid, $eMethodOtherPaid['id']], ['', ''], [$amountOther, '3'], [$ePaymentPaid['paidAt'], date('Y-m-d')]), NULL],
			'payée, date changée' => [$this->getForm([$ePaymentPaid['id']], [$onlinePaid], [Payment::PAID], [$amount], [date('Y-m-d', strtotime($ePaymentPaid['paidAt'].' - 1 day'))]), NULL],
			'payée, repostée par l\'API sans date' => [$this->getApi([$ePaymentPaid['id']], [$onlinePaid], [Payment::PAID], [$amount], [NULL]), 'api'],
			'payée, repassée non payée' => [$this->getForm([$ePaymentPaid['id']], [$onlinePaid], [Payment::NOT_PAID], [''], ['']), NULL],
		] as $case => [$input, $origin]) {
			$this->assertPrepareRefused($eSalePaid, $input, $origin, 'Payment::method.online', 'payment[0]', $case);
		}

		$fw = new \FailWatch();
		$cPayment = PaymentTransactionLib::prepare($eSalePaid, $this->getForm([$ePaymentPaid['id']], [$eMethodOtherPaid['id']], [Payment::PAID], [$amount], [$ePaymentPaid['paidAt']]));
		$this->assertTrue($fw->ok() and $cPayment->count() === 1, 'la carte en ligne payée ne passe pas en espèces');

	}

	/**
	 * Le geste groupé « Payé » ne passe pas payée une carte en ligne qui attend Stripe (`updatePaid()`).
	 */
	public function testTheGroupedPaidGestureLeavesAnOnlinePaymentWaiting(): void {

		$ePayment = $this->getPaymentOnline(Payment::NOT_PAID);

		if($ePayment->empty()) {
			$this->assertFail('la base de dev n\'a aucune vente portant une seule carte en ligne non payée');
			return;
		}

		$eSale = $this->getSaleOf($ePayment);

		$fw = new \FailWatch();
		PaymentTransactionLib::updatePaid($eSale, [], date('Y-m-d'));
		$this->assertTrue($fw->has('Payment::method.online'), 'la carte en ligne non payée est refusée');
		$this->assertEquals(Payment::NOT_PAID, Payment::model()->select('status')->whereId($ePayment)->get()['status']);

	}

	private function assertPrepareRefused(\selling\Sale $eSale, array $input, ?string $origin, string $failName, string $wrapper, string $case): void {

		$fw = new \FailWatch();

		$cPayment = PaymentTransactionLib::prepare($eSale, $input, $origin);

		$this->assertEquals([[$failName, $wrapper]], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()), $case.' : le refus manque, ou se pose ailleurs');
		$this->assertTrue($cPayment->empty(), $case.' : un règlement est rendu à enregistrer');

	}

	private function getForm(array $ids, array $methods, array $statuses, array $amounts, array $dates): array {

		return [
			'id' => '',
			'payment' => [...$ids, ''],
			'method' => $methods,
			'status' => $statuses,
			'amountIncludingVat' => $amounts,
			'paidAt' => $dates
		];

	}

	private function getApi(array $ids, array $methods, array $statuses, array $amounts, array $dates): array {

		$payments = [];

		foreach($ids as $position => $id) {
			$payments[] = [
				'id' => $id,
				'method' => $methods[$position],
				'status' => $statuses[$position],
				'amountIncludingVat' => $amounts[$position] === NULL ? NULL : (float)$amounts[$position],
				'paidAt' => $dates[$position]
			];
		}

		return ['payments' => $payments];

	}

	private function getSaleOf(Payment $ePayment): \selling\Sale {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($ePayment['sale']['id'])
			->get();

	}

	/**
	 * La dernière carte en ligne que Stripe n'atteste pas, seule sur sa vente : ni session d'encaissement ni identifiant
	 * de Stripe, saisie avant que le mode soit fermé à la main.
	 */
	private function getPaymentOnline(string $status): Payment {

		$cMethodOnline = Method::model()
			->select('id')
			->whereFqn(MethodLib::ONLINE_CARD)
			->getCollection();

		$cPayment = Payment::model()
			->select(['id', 'sale', 'method', 'status', 'amountIncludingVat', 'paidAt'])
			->whereSource(Payment::SALE)
			->whereStatus($status)
			->whereMethod('IN', $cMethodOnline)
			->whereUpdatable(TRUE)
			->whereLocked(FALSE)
			->whereClosed(FALSE)
			->whereExternalId(NULL)
			->whereOnlineCheckoutId(NULL)
			->where($status === Payment::PAID ? 'amountIncludingVat > 1' : 'amountIncludingVat IS NULL')
			->sort(['id' => SORT_DESC])
			->getCollection(0, 50);

		foreach($cPayment as $ePayment) {

			if(Payment::model()->whereSale($ePayment['sale'])->count() === 1) {
				return $ePayment;
			}

		}

		return new Payment();

	}

	/**
	 * Une vente à 0 € de F1, réglée d'un seul règlement par un mode manuel, dans la transaction de la méthode : payé à
	 * `$amount`, ou non payé sans montant ni date. Rend le règlement relu, vide quand le décor n'a pas de mode manuel,
	 * échec déjà posé.
	 */
	private function createPaymentAlone(string $status, ?float $amount): Payment {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		return $this->inStructure($eStructure, function() use($eStructure, $status, $amount) {

			$eCustomer = new \selling\Customer([
				'structure' => $eStructure,
				'type' => \selling\Customer::PRIVATE,
				'destination' => \selling\Customer::INDIVIDUAL,
				'user' => new \user\User(),
				'firstName' => 'Règlement',
				'lastName' => 'seul',
				'invoiceCountry' => \user\CountryLib::getByCode('FR'),
				'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			]);

			// Sans build() : il aurait vérifié les noms et les pays postés par le formulaire, que le décor fixe lui-même
			\selling\CustomerLib::create($eCustomer);

			$eSale = new \selling\Sale([
				'structure' => $eStructure,
				'profile' => \selling\Sale::SALE,
				'customer' => $eCustomer,
				'type' => $eCustomer['type'],
				'taxes' => \selling\Sale::INCLUDING,
				'preparationStatus' => \selling\Sale::DELIVERED,
				'deliveredAt' => \Clock::date(),
				'shop' => new \shop\Shop(),
				'shopDate' => new \shop\Date(),
				'shopPoint' => new \shop\Point(),
				'discountPercent' => 0,
				'discountValue' => 0,
			]);

			// Sans build(), comme le décor du catalogue (`\catalog\CatalogFixtureTest::createSale()`) : une vente livrée
			// du jour, sans article, donc à 0 €
			\selling\SaleLib::fillVat($eSale);
			\selling\SaleLib::create($eSale);

			$eMethod = MethodLib::getForManualPayment($eStructure, $eCustomer)->first();

			if($this->assertDecorPresent($eMethod !== NULL, 'un mode manuel de F1') === FALSE) {
				return new Payment();
			}

			// Sans `build()`, qui refuse un montant nul à la saisie (`Payment::amountIncludingVat.empty`) : le décor pose le
			// règlement à 0 € qu'une vente à 0 € garde en base, ou celui sans montant que la création d'une vente pose
			$ePayment = new Payment([
				'method' => $eMethod,
				'status' => $status,
				'amountIncludingVat' => $amount,
				'paidAt' => match($status) {
					Payment::PAID => \Clock::date(),
					Payment::NOT_PAID => NULL
				},
			]);

			PaymentTransactionLib::createForTransaction($eSale, $ePayment);

			return Payment::model()
				->select(['id', 'sale', 'method', 'amountIncludingVat', 'paidAt'])
				->whereId($ePayment['id'])
				->get();

		});

	}

	/**
	 * Le dernier règlement payé d'un montant positif, modifiable, saisi à la main, d'une vente qui n'en porte pas
	 * d'autre. Une carte en ligne que Stripe n'atteste pas se refuserait sur son mode (`Payment::method.online`), avant
	 * ce que le cas éprouve.
	 */
	private function getPaymentAlone(): Payment {

		$cMethodOnline = Method::model()
			->select('id')
			->whereFqn(MethodLib::ONLINE_CARD)
			->getCollection();

		$cPayment = Payment::model()
			->select(['id', 'sale', 'method', 'amountIncludingVat', 'paidAt'])
			->whereSource(Payment::SALE)
			->whereStatus(Payment::PAID)
			->where('amountIncludingVat > 0')
			->whereMethod('!=', NULL)
			->whereMethod('NOT IN', $cMethodOnline, if: $cMethodOnline->notEmpty())
			->whereUpdatable(TRUE)
			->whereLocked(FALSE)
			->whereClosed(FALSE)
			->whereExternalId(NULL)
			->whereOnlineCheckoutId(NULL)
			->sort(['id' => SORT_DESC])
			->getCollection(0, 50);

		foreach($cPayment as $ePayment) {

			if(Payment::model()->whereSale($ePayment['sale'])->count() === 1) {
				return $ePayment;
			}

		}

		return new Payment();

	}

}
?>
