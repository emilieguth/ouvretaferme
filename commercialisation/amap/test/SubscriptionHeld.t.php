<?php
namespace amap;

/**
 * Une adhérente ne se souscrit pas deux fois au même contrat (glaçon « souscription-double » du
 * chantier amap-oeil-neuf : l'adresse de sélection rouverte, le retour arrière et deux envois
 * rapprochés lui avaient fait payer deux paniers). R-18 reste entier pour qui inscrit les autres.
 *
 * Ce qui s'y prouve :
 * 1. un second « Je m'engage » sur un contrat qu'elle tient se refuse, et n'écrit rien ;
 * 2. un second brouillon qu'elle se crée se refuse, et elle n'en signe donc qu'un ;
 * 3. le contrat dont elle est le second adhérent se refuse aussi ;
 * 4. le refus se relit sous le verrou du contrat : une souscription écrite entre le `build()` et
 *    l'écriture fait tomber la seconde ;
 * 5. le producteur l'inscrit toujours deux fois au même contrat ;
 * 6. le formulaire d'un contrat tenu mène à « Mes contrats », et la sélection l'écarte ;
 * 7. la fiche de l'adhérent compte un contrat une fois, et ne propose pas de l'y inscrire ;
 * 8. le panneau de résiliation, rechargé sur une souscription résiliée, mène à sa fiche ;
 * 9. un produit neuf du nom d'un produit du contrat se refuse : le panneau envoyé deux fois
 *    n'écrit qu'une ligne ;
 * 10. le doublon qui n'a rien livré se résilie sans aucune distribution, et ses dates et ses
 *     échéances sortent toutes ;
 * 11. une fois une distribution livrée, la résiliation sans distribution se refuse et le panneau ne
 *     la propose plus ;
 * 12. la liste des adhérents de « Inscrire un adhérent » marque qui tient déjà le contrat, sans
 *     l'écarter, et la marque ne descend pas à l'adhérent qui cherche le second du foyer.
 *
 * Décor : `SubscriptionFixtureTest`, et Lison, adhérente qui a son compte, connectée.
 *
 * Lancement : dev/test package=amap file=SubscriptionHeld
 */
class SubscriptionHeldTest extends SubscriptionFixtureTest {

	public function testASecondEngagementIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->heldScene();

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent();

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscription:doSubscribe', $input), 'témoin : Lison ne souscrit pas');

		$this->assertEquals(
			[\FailAction::class, 'Subscription::contract.held'],
			$this->executePage('amap/subscription:doSubscribe', $input),
			'le second « Je m\'engage » de Lison sur le même contrat passe'
		);

		$this->assertEquals(1, $this->countHeld($eContract, $eCustomer), 'le second envoi a écrit une souscription');

	}

	public function testASecondDraftIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->heldScene();

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscription:doCreate', $input), 'témoin : Lison ne se crée pas de brouillon');

		$this->assertEquals(
			[\FailAction::class, 'Subscription::contract.held'],
			$this->executePage('amap/subscription:doCreate', $input),
			'Lison se crée un second brouillon sur le même contrat'
		);

		$eSubscription = Subscription::model()
			->select(['id'])
			->whereContract($eContract)
			->whereCustomer($eCustomer)
			->get();

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']] + $this->consent()), 'témoin : Lison ne signe pas son brouillon');
		$this->assertEquals(1, $this->countHeld($eContract, $eCustomer), 'Lison tient le contrat par plus d\'une souscription');

	}

	public function testTheSecondMemberHoldsTheContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->heldScene();

		$this->connect($this->userProducer);

		$eSubscriptionAnatole = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Anatole'), $eProduct, $ePoint, $cDistribution);

		// Par le Lib et sans `build()` : l'étape du second adhérent pèse l'invitation et le foyer, que
		// le cas ne demande pas. Seule compte la ligne qui le désigne.
		$eSubscriptionAnatole['customerSecond'] = $eCustomer;
		SubscriptionLib::update($eSubscriptionAnatole, ['customerSecond']);

		$this->connect($this->userEmployee);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::contract.held'],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent()),
			'Lison souscrit un contrat dont elle est déjà le second adhérent'
		);

	}

	public function testTheLockRereadsTheHeldContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->heldScene();

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

		// Le premier envoi jugé, pas encore écrit : `build()` ne voit aucune souscription de Lison.
		$eSubscription = SubscriptionLib::getNew($eContract);

		$fw = new \FailWatch();

		SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);
		SubscriptionLib::prepareStart($eSubscription, $eCustomer);
		SubscriptionLib::prepareKept($eSubscription, $input);

		$eSubscription->build(SubscriptionLib::getPropertiesCreate(), $input);

		$this->assertTrue($fw->ok(), 'témoin : le premier envoi de Lison est refusé : '.json_encode($fw->get()));

		// Le second envoi passe entre les deux.
		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscription:doCreate', $input), 'témoin : le second envoi de Lison est refusé');

		SubscriptionLib::create($eSubscription);

		$this->assertEquals(['Subscription::contract.held'], array_column($fw->format(), 0), 'le premier envoi s\'écrit sur un contrat que Lison tient déjà');
		$this->assertEquals(1, $this->countHeld($eContract, $eCustomer), 'le refus sous le verrou a écrit une souscription');

	}

	public function testTheProducerStillEnrollsTwice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->heldScene();

		$this->connect($this->userProducer);

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + ['origin' => 'contract'];

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscription:doCreate', $input), 'le producteur n\'inscrit pas Lison');
		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscription:doCreate', $input), 'le producteur n\'inscrit plus Lison une seconde fois (R-18)');

		$this->assertEquals(2, $this->countHeld($eContract, $eCustomer), 'les deux inscriptions du producteur ne sont pas écrites');

	}

	public function testTheEnrollListMarksWhoHoldsTheContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->heldScene();

		$this->connect(self::USER);

		$eCustomerFree = $this->customer($eStructureAmap, 'Basile');

		$this->connect($this->userProducer);

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$action = $this->executePageAction('amap/subscription:query', ['contract' => $eContract['id'], 'query' => 'zzTest G2']);
		$this->assertEquals(\ViewAction::class, get_class($action), 'la complétion ne rend pas sa vue');

		$held = [];

		foreach(new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->cCustomer as $eCustomerProposed) {
			$held[$eCustomerProposed['id']] = $eCustomerProposed['contractHeld'];
		}

		$this->assertEquals(TRUE, $held[$eCustomer['id']] ?? NULL, 'Lison, qui tient le contrat, n\'est pas marquée dans la liste de qui inscrit');
		$this->assertEquals(FALSE, $held[$eCustomerFree['id']] ?? NULL, 'Basile, sans souscription, est marqué ou écarté de la liste');

		// La liste de l'adhérent qui cherche le second du foyer ne dit rien des contrats de ses voisins.
		$this->assertEquals(
			SubscriptionUi::getAutocompleteCustomer($eCustomer, FALSE)['itemHtml'],
			SubscriptionUi::getAutocompleteCustomer($eCustomer, FALSE, contractHeld: TRUE)['itemHtml'],
			'la marque du contrat tenu descend à l\'adhérent'
		);

	}

	public function testTheFormAndTheSelectionLeaveAHeldContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->heldScene();

		$this->connect(self::USER);

		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);

		$this->connect($this->userEmployee);

		$pathForm = 'amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire';
		$pathSelection = 'amap/'.$eStructureAmap['id'].'/contrats/souscrire';
		$selection = ['selection' => [$eContract['id'], $eContractOther['id']]];

		$this->assertEquals([\AmapAction::class, NULL], $this->executePage($pathForm, [], 'GET'), 'témoin : le formulaire du contrat ne s\'ouvre pas');
		$this->assertEquals([\AmapAction::class, NULL], $this->executePage($pathSelection, $selection, 'GET'), 'témoin : la sélection des deux contrats ne s\'ouvre pas');

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent()), 'témoin : Lison ne souscrit pas');

		$this->assertEquals(SubscriptionUi::urlContracts($eStructureAmap), $this->redirection($pathForm, [], 'GET'), 'le formulaire d\'un contrat que Lison tient ne mène pas à l\'onglet Contrats');

		$this->assertEquals(
			SubscriptionUi::urlSubscribe($eStructureAmap, $eContractOther),
			$this->redirection($pathSelection, $selection, 'GET'),
			'la sélection garde le contrat que Lison tient'
		);

		// Le contrat ne se souscrit plus quand le collectif ferme : son formulaire rendrait le refus,
		// et Lison, qui le tient, est menée à l'onglet Contrats comme sur le collectif ouvert. Statut
		// posé en direct, comme `SubscriptionAmapClosedTest::setStatus()` : `StructureLib::close()` est
		// le geste d'un écran, et `build()` n'aurait rien à vérifier sur un statut que le test veut exactement.
		\structure\Structure::model()->update($eStructureAmap, ['status' => \structure\Structure::CLOSED]);

		$this->assertEquals(SubscriptionUi::urlContracts($eStructureAmap), $this->redirection($pathForm, [], 'GET'), 'le formulaire d\'un contrat que Lison tient et qui ne se souscrit plus ne mène pas à l\'onglet Contrats');

	}

	public function testTheSheetCountsAContractOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->heldScene();

		$this->connect(self::USER);

		$data = $this->sheetData($eCustomer);

		$this->assertTrue($data->e['cContractEnroll']->offsetExists($eContract['id']), 'témoin : la fiche ne propose pas d\'inscrire Lison au contrat');

		$this->connect($this->userProducer);

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->connect(self::USER);

		$data = $this->sheetData($eCustomer);

		$this->assertEquals(1, $data->e['running'], 'deux souscriptions au même contrat comptent pour deux contrats en cours');
		$this->assertFalse($data->e['cContractEnroll']->offsetExists($eContract['id']), 'la fiche propose d\'inscrire Lison à un contrat qu\'elle tient');

	}

	public function testTheCancelPanelOfACanceledSubscriptionLeadsToItsSheet(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->heldScene();

		$this->connect($this->userProducer);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$input = ['id' => $eSubscription['id']];

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/subscription:cancel', $input, 'GET'), 'témoin : le panneau de résiliation ne s\'ouvre pas');

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		SubscriptionLib::cancel($eSubscriptionRead, [
			'endAt' => $eSubscriptionRead['startAt'],
			'canceledReason' => 'zzTest résiliation'
		]);

		$this->assertEquals(
			SubscriptionUi::url($this->getStructure($this->structureFirst), $eSubscriptionRead),
			$this->redirection('amap/subscription:cancel', $input, 'GET'),
			'le panneau rechargé sur une souscription résiliée ne mène pas à sa fiche'
		);

		$this->assertEquals([\NotExpectedAction::class, 'acceptCancel'], $this->executePage('amap/subscription:doCancel', $input + ['endAt' => $eSubscriptionRead['startAt']]), 'une souscription résiliée se résilie de nouveau');

	}

	public function testADuplicateIsCanceledWithoutDistribution(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->heldScene();

		$this->connect($this->userProducer);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->assertFalse($this->cancelData($eSubscription)->e['hasDelivered'], 'le panneau tient pour livrée une souscription qui n\'a encore rien livré');

		$this->assertDiffer(0, SubscriptionDistribution::model()->whereSubscription($eSubscription)->count(), 'témoin : la souscription ne prend aucune date');
		$this->assertDiffer(0, $this->countUnpaid($eSubscription), 'témoin : la souscription n\'a aucune échéance à régler');

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doCancel', ['id' => $eSubscription['id'], 'endAt' => $eSubscriptionRead->getEndAtEmpty(), 'canceledReason' => 'zzTest doublon']),
			'la résiliation sans aucune distribution se refuse'
		);

		$eSubscriptionCanceled = SubscriptionLib::getById($eSubscription['id'], ['status', 'endAt']);

		$this->assertEquals(Subscription::CANCELED, $eSubscriptionCanceled['status'], 'la souscription n\'est pas résiliée');
		$this->assertEquals($eSubscriptionRead->getEndAtEmpty(), $eSubscriptionCanceled['endAt'], 'la fin n\'est pas la veille du début');
		$this->assertEquals(0, SubscriptionDistribution::model()->whereSubscription($eSubscription)->count(), 'une date reste à la souscription résiliée sans distribution');
		$this->assertEquals(0, $this->countUnpaid($eSubscription), 'une échéance reste à régler sur la souscription résiliée sans distribution');

	}

	public function testACancelWithoutDistributionIsRefusedOnceDelivered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->heldScene();

		$this->connect($this->userProducer);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 0)))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$this->assertTrue($this->cancelData($eSubscription)->e['hasDelivered'], 'le panneau propose « Aucune distribution » après une distribution livrée');

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		$this->assertEquals(
			[\FailAction::class, 'Subscription::endAt.delivered'],
			$this->executePage('amap/subscription:doCancel', ['id' => $eSubscription['id'], 'endAt' => $eSubscriptionRead->getEndAtEmpty(), 'canceledReason' => '']),
			'une souscription qui a livré se résilie sans aucune distribution'
		);

		$this->assertEquals(Subscription::SIGNED, SubscriptionLib::getById($eSubscription['id'], ['status'])['status'], 'le refus a écrit la résiliation');

	}

	public function testANewProductNamedLikeALineIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract] = $this->heldScene();

		$this->connect($this->userProducer);

		$input = [
			'id' => $eContract['id'],
			'name' => 'zzTest lot de crottins '.uniqid(),
			'profile' => \product\Product::FOOD,
			'unit' => '',
			'privatePrice' => '4.2',
			'number' => '1'
		];

		$lines = ContractProduct::model()->whereContract($eContract)->count();

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/contract:doCreateNewProduct', $input), 'témoin : le produit neuf n\'est pas créé');

		$this->assertEquals(
			[\FailAction::class, 'ContractProduct::product.homonym'],
			$this->executePage('amap/contract:doCreateNewProduct', $input),
			'le panneau envoyé deux fois crée deux produits du même nom'
		);

		$this->assertEquals($lines + 1, ContractProduct::model()->whereContract($eContract)->count(), 'le second envoi a écrit une ligne');

	}

	/**
	 * La scène de la souscription, et Lison, adhérente qui a son compte, connectée.
	 *
	 * @return array la scène et la fiche de Lison
	 */
	private function heldScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(8, 12.5);

		$this->connect(self::USER);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		return [$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, \selling\CustomerLib::getById($eCustomer['id'])];

	}

	/** Les souscriptions brouillon ou signées de cette fiche à ce contrat. */
	private function countHeld(Contract $eContract, \selling\Customer $eCustomer): int {

		return Subscription::model()
			->whereContract($eContract)
			->whereCustomer($eCustomer)
			->whereStatus('IN', [Subscription::DRAFT, Subscription::SIGNED])
			->count();

	}

	/** Les échéances de la souscription qui restent à régler. */
	private function countUnpaid(Subscription $eSubscription): int {

		return SubscriptionPayment::model()
			->whereSubscription($eSubscription)
			->wherePaidAt(NULL)
			->count();

	}

	/** Le panneau de résiliation tel que le producteur l'ouvre. */
	private function cancelData(Subscription $eSubscription): \stdClass {

		$action = $this->executePageAction('amap/subscription:cancel', ['id' => $eSubscription['id']], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('le panneau de résiliation ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** La fiche de l'adhérent telle que le bureau l'ouvre. */
	private function sheetData(\selling\Customer $eCustomer): \stdClass {

		$action = $this->executePageAction('adherent/'.$eCustomer['id'], [], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('la fiche de l\'adhérent ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

}
?>
