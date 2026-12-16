<?php
namespace pass;

/**
 * Un abonnement se souscrit en particulier, et un client ne devient pas professionnel tant qu'un de ses abonnements a
 * des livraisons à faire (`selling\Customer::properties()`, étape `category.pass`), ni par « Modifier le client », ni
 * par l'API, ni par une fusion dans une fiche pro (`merge.pass`). Le retour au particulier reste ouvert. Passé pro
 * après un abonnement terminé, il ne le rouvre pas : « Remettre à livrer » est refusé (`Delivery::acceptUndo()`), et le
 * renouvellement (`Pass::acceptRenew()`) comme une souscription neuve (`Pass::customer.private`) le sont aussi.
 *
 * L'offre : 30 € pour six livraisons à la demande, faites le jour du geste.
 *
 * Lancement : dev/test package=pass file=CustomerType
 */
class CustomerTypeTest extends PassFixtureTest {

	public function testWebRefused(): void {

		$eCustomer = $this->createCustomer();
		$this->subscribe($this->createCountOffer(), ['startAt' => NULL], $eCustomer);

		$action = $this->runPage('selling/customer', 'doUpdate', 'POST', $this->getInputPro($eCustomer));

		$this->assertTrue($action instanceof \FailAction, get_class($action));
		$this->assertTrue($action->getFailWatch()->has('Customer::category.pass'), json_encode($action->getFailWatch()->get()));
		$this->assertEquals(\selling\Customer::PRIVATE, $this->getType($eCustomer), 'le type en base n\'a pas changé');

	}

	public function testApiRefused(): void {

		$eCustomer = $this->createCustomer();
		$this->subscribe($this->createCountOffer(), ['startAt' => NULL], $eCustomer);

		$response = $this->callApi('PUT', 'customer/{id}', body: $this->getBodyPro(), get: ['id' => $eCustomer['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals(['Customer::category.pass'], array_column($response['body'], 'code'));
		$this->assertEquals(\selling\Customer::PRIVATE, $this->getType($eCustomer), 'le type en base n\'a pas changé');

	}

	/**
	 * Résilié après la 4e, deux livraisons faites : l'abonnement garde les 3e et 4e à faire, et le client reste
	 * particulier jusqu'à la dernière. Elle faite, il devient pro.
	 */
	public function testCanceledWithDeliveriesLeft(): void {

		$eCustomer = $this->createCustomer();
		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()), $eCustomer);
		$this->doneDeliveries($ePass, 2);

		$cDelivery = DeliveryLib::getByPass($ePass);
		$cancelEnd = $cDelivery->find(fn(Delivery $e) => $e['rank'] === 4)->first()['id'];

		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => $cancelEnd])), 'témoin : résilié après la 4e');
		$this->assertTrue(PassLib::getById($ePass['id'])['canceledAt'] !== NULL, 'témoin : la résiliation est notée');

		$response = $this->callApi('PUT', 'customer/{id}', body: $this->getBodyPro(), get: ['id' => $eCustomer['id']]);

		$this->assertEquals(['Customer::category.pass'], array_column($response['body'], 'code'), 'résilié, l\'abonnement a encore deux livraisons à faire');

		$this->doneDeliveries($ePass, 4);

		$this->assertEquals(Pass::CANCELED, PassLib::getById($ePass['id'])['status'], 'témoin : la dernière faite, l\'abonnement est résilié');

		$response = $this->callApi('PUT', 'customer/{id}', body: $this->getBodyPro(), get: ['id' => $eCustomer['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals(\selling\Customer::PRO, $this->getType($eCustomer));

	}

	/**
	 * Terminé, l'abonnement n'a plus de livraison à faire et le client devient pro. « Remettre à livrer » le rouvrirait
	 * (`PassLib::updateStatus()`), et la vente d'une livraison faite ensuite prendrait le type pro : refusé, par la liste
	 * des ventes comme par la livraison, jusqu'au retour de la fiche au particulier.
	 */
	public function testUndoRefusedWhenPro(): void {

		$eCustomer = $this->createCustomer();
		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()), $eCustomer);
		$this->doneDeliveries($ePass, 6);

		$this->assertEquals(Pass::CLOSED, PassLib::getById($ePass['id'])['status'], 'témoin : les six faites, l\'abonnement est terminé');

		$response = $this->callApi('PUT', 'customer/{id}', body: $this->getBodyPro(), get: ['id' => $eCustomer['id']]);
		$this->assertEquals(200, $response['status'], 'témoin : terminé, le client devient pro');

		$eDeliveryLast = $this->getDeliveries($ePass)->last();

		$this->setAdminOnline();

		$action = $this->runOpen(fn() => $this->runPage('pass/delivery', 'undoSale', 'GET', ['sale' => $eDeliveryLast['sale']['id']]));
		$this->assertTrue($action instanceof \FailAction, get_class($action));
		$this->assertTrue($action->getFailWatch()->has('Delivery::pro'), json_encode($action->getFailWatch()->get()));

		$this->assertFalse(DeliveryLib::undo($eDeliveryLast), 'la livraison refuse le geste');
		$this->assertEquals(Pass::CLOSED, PassLib::getById($ePass['id'])['status'], 'l\'abonnement reste terminé');

		$response = $this->callApi('PUT', 'customer/{id}', body: [
			'properties' => ['category', 'firstName', 'lastName'],
			'category' => \selling\Customer::PRIVATE,
			'firstName' => 'Mathis',
			'lastName' => 'Lac',
		], get: ['id' => $eCustomer['id']]);
		$this->assertEquals(200, $response['status'], json_encode($response['body']));

		$this->assertTrue(DeliveryLib::undo($eDeliveryLast), 'de retour au particulier, la livraison se remet à livrer');
		$this->assertEquals(Pass::ACTIVE, PassLib::getById($ePass['id'])['status']);

	}

	// Le renouvellement d'un abonnement terminé n'est plus offert au client pro (`Pass::acceptRenew()`), et la souscription
	// qu'il emprunte le refuse (`Pass::customer.private`)
	public function testRenewRefusedWhenPro(): void {

		$eCustomer = $this->createCustomer();
		$eOffer = $this->createCountOffer();
		$ePass = $this->subscribe($eOffer, ['startAt' => NULL] + $this->getPaid(\Clock::date()), $eCustomer);
		$this->doneDeliveries($ePass, 6);

		$response = $this->callApi('PUT', 'customer/{id}', body: $this->getBodyPro(), get: ['id' => $eCustomer['id']]);
		$this->assertEquals(200, $response['status'], 'témoin : terminé, le client devient pro');

		$ePassFrom = PassLib::getById($ePass['id'], Pass::getSelection());
		PassLib::fillRenew($ePassFrom);

		$this->assertFalse($ePassFrom->acceptRenew(), 'la fiche n\'offre plus « Renouveler »');

		$ePassNew = new Pass([
			'structure' => $this->eStructure,
			'offer' => $eOffer,
			'from' => $ePassFrom,
		]);

		$fw = new \FailWatch();

		$ePassNew->build(['customer'], ['customer' => $eCustomer['id']], new \PropertyList('create'));

		$this->assertTrue($fw->has('Pass::customer.private'), json_encode($fw->get()));

	}

	// Sans abonnement, « Modifier le client » change toujours le type
	public function testWithoutPass(): void {

		$this->setAdminOnline();

		$eCustomer = $this->createCustomer();

		$action = $this->runPage('selling/customer', 'doUpdate', 'POST', $this->getInputPro($eCustomer));

		$this->assertTrue($action instanceof \ReloadAction, get_class($action).($action instanceof \FailAction ? ' '.json_encode($action->getFailWatch()->get()) : ''));
		$this->assertEquals(\selling\Customer::PRO, $this->getType($eCustomer));

	}

	// Une fiche déjà pro, abonnée avant la règle, revient au particulier
	public function testBackToPrivate(): void {

		$eCustomer = $this->createCustomer();
		$this->subscribe($this->createCountOffer(), ['startAt' => NULL], $eCustomer);

		// Sans `build()`, qui le refuserait (`category.pass`) : c'est l'état d'une fiche passée pro avant la règle
		\selling\Customer::model()->update($eCustomer, ['type' => \selling\Customer::PRO, 'destination' => NULL, 'commercialName' => 'Maraîchers du Lac']);

		$response = $this->callApi('PUT', 'customer/{id}', body: [
			'properties' => ['category', 'firstName', 'lastName'],
			'category' => \selling\Customer::PRIVATE,
			'firstName' => 'Mathis',
			'lastName' => 'Lac',
		], get: ['id' => $eCustomer['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals(\selling\Customer::PRIVATE, $this->getType($eCustomer));

	}

	public function testMergeRefused(): void {

		$eCustomer = $this->createCustomer();
		$this->subscribe($this->createCountOffer(), ['startAt' => NULL], $eCustomer);

		$eCustomerPro = $this->getCustomerPro();

		$this->setAdminOnline();

		// L'écran de fusion le dit sur la fiche candidate
		$data = $this->getViewData($this->runPage('selling/customer', 'merge', 'GET', ['id' => $eCustomer['id'], 'kept' => $eCustomerPro['id']]));
		$this->assertTrue($data->e['passActive'], 'la page lit l\'abonnement de la fiche absorbée');
		$this->assertFalse($data->cCustomer->first()->acceptMergePass($data->e), 'la fiche pro est refusée');

		$fw = new \FailWatch();

		\selling\CustomerMergeLib::merge($this->reload($eCustomerPro), $this->reload($eCustomer));

		$this->assertTrue($fw->has('Customer::merge.pass'), json_encode($fw->get()));
		$this->assertTrue($this->reload($eCustomer)['mergedTo']->empty(), 'la fiche n\'est pas absorbée');

	}

	// Dans une fiche particulier, l'abonnement suit la fusion
	public function testMergeIntoPrivate(): void {

		$eCustomer = $this->createCustomer();
		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL], $eCustomer);

		$eCustomerKept = $this->createCustomer();

		$fw = new \FailWatch();

		\selling\CustomerMergeLib::merge($this->reload($eCustomerKept), $this->reload($eCustomer));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue(PassLib::getById($ePass['id'])['customer']->is($eCustomerKept), 'l\'abonnement suit la fiche conservée');

	}

	private function createCountOffer(): Offer {
		return $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]);
	}

	private function createCustomer(): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'firstName' => 'Mathis',
			'lastName' => 'Lac',
			'email' => 'pass-customer-type-ai-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	private function reload(\selling\Customer $e): \selling\Customer {

		return \selling\Customer::model()
			->select(\selling\CustomerMergeLib::getSelection())
			->whereId($e['id'])
			->get();

	}

	private function getType(\selling\Customer $e): string {

		return \selling\Customer::model()
			->select(['type'])
			->whereId($e['id'])
			->get()['type'];

	}

	private function doneDeliveries(Pass $ePass, int $number): void {

		foreach($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] <= $number and $e['status'] === Delivery::PLANNED) as $eDelivery) {
			$this->assertTrue(DeliveryLib::done($eDelivery));
		}

	}

	// Le passage à pro par l'API, seulement ce que la catégorie demande
	private function getBodyPro(): array {

		return [
			'properties' => ['category', 'commercialName'],
			'category' => \selling\Customer::PRO,
			'commercialName' => 'Maraîchers du Lac',
		];

	}

	// Le formulaire « Modifier le client » tel qu'il part une fois « Client professionnel » coché
	private function getInputPro(\selling\Customer $eCustomer): array {

		$country = (string)$eCustomer['invoiceCountry']['id'];

		return [
			'id' => (string)$eCustomer['id'],
			'category' => \selling\Customer::PRO,
			'commercialName' => 'Maraîchers du Lac',
			'legalName' => '',
			'contactName' => '',
			'email' => $eCustomer['email'],
			'phone' => '',
			'invoiceStreet1' => '', 'invoiceStreet2' => '', 'invoicePostcode' => '', 'invoiceCity' => '',
			'invoiceCountry' => $country,
			'deliveryStreet1' => '', 'deliveryStreet2' => '', 'deliveryPostcode' => '', 'deliveryCity' => '',
			'deliveryCountry' => $country,
			'siret' => '',
			'vatNumber' => '',
			'vatApplication' => \selling\Customer::NORMAL,
			'electronicAddress' => '',
			'defaultPaymentMethod' => '',
			'discount' => '0',
			'orderFormEmail' => '', 'deliveryNoteEmail' => '', 'invoiceEmail' => '',
			'color' => '',
		];

	}

}
?>
