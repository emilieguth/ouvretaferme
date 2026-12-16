<?php
namespace amap;

/**
 * La première adhésion enregistrée en lot (lots F4 et F19) : le jeton « Sans adhésion » de la liste
 * des adhérents, sa recherche, et son geste « Enregistrer l'adhésion » par le panneau du lot.
 *
 * Ce qui s'y prouve :
 *
 * 1. le jeton garde les adhérents actifs sans adhésion qui couvre le jour ni commence après : jamais
 *    adhéré et adhésion expirée y sont, adhésion qui court, adhésion à venir et adhérent retiré n'y
 *    sont pas, et son compteur les compte ;
 * 3. le panneau du lot propose la période du jour à la fin de la période, et le lot enregistre pour
 *    chaque adhérent l'adhésion de la période et du tarif postés, au montant du tarif, cotisation à
 *    régler ; le montant et l'adhérent postés sont ignorés ;
 * 4. un tarif forgé ou absent refuse le lot ; les adhérents qui ont une adhésion sur la période,
 *    expirée comprise, refusent le lot entier en se nommant, sans rien écrire ;
 * 4 bis. « Réglée » marque payée la cotisation de chaque adhésion du lot, et se refuse sans moyen ;
 *    une AMAP qui n'a coché aucun moyen pour la cotisation choisit parmi ceux qu'elle peut accepter ;
 *    le panneau refuse le producteur hors du bureau et une sélection vide ;
 * 4 ter. la recherche par nom réduit la liste sous le jeton, dont le compteur garde le total de l'AMAP ;
 * 5. sans tarif, l'adhésion s'enregistre sans montant ni vente ;
 * 6. le producteur hors du bureau et l'AMAP sans cotisation sont refusés ;
 * 7. le bloc de l'adhérent mène au formulaire d'adhésion quand il est ouvert, à un e-mail au bureau sinon.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(), sur l'AMAP semée par
 * `AmapFixtureTest`. Les comptes du jeton se lisent par différence, l'AMAP partagée portant les
 * fiches d'autres lancements.
 *
 * Lancement : dev/test package=amap file=MembershipCreateCollection
 */
class MembershipCreateCollectionTest extends AmapFixtureTest {

	const LAST_NAME = 'zzTest F4';

	public function init(): void {

		parent::init();

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

	}

	public function setUp(): void {

		$this->forgetSeed();

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

	}

	public function tearDown(): void {

		parent::tearDown();

		$this->forgetSeed();

	}

	protected function getTransactionModel(): \ModuleModel {
		return Membership::model();
	}

	public function testListAndFigure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare([25.0]);

		$missingBefore = CustomerLib::countWithout($eStructure)['withoutMembership'];

		[$eCustomerNever, $eCustomerExpired, $eCustomerRunning, $eCustomerUpcoming, $eCustomerRetired] = $this->createCustomers($eStructure);

		$data = $this->getMissingData($eStructure);

		$this->assertEquals(
			[TRUE, TRUE, FALSE, FALSE, FALSE],
			array_map(fn(\selling\Customer $eCustomer) => $this->findCustomer($data->cCustomer, $eCustomer)->notEmpty(), [$eCustomerNever, $eCustomerExpired, $eCustomerRunning, $eCustomerUpcoming, $eCustomerRetired]),
			'le jeton ne garde pas les seuls adhérents actifs sans adhésion en cours ni à venir'
		);

		$this->assertEquals($missingBefore + 2, $data->without['withoutMembership'], 'le compteur du jeton ne compte pas les adhérents sans adhésion');
		$this->assertTrue(in_array('membership', $data->columns, TRUE), 'l\'adhésion expirée ne pose pas la colonne Adhésion');
		$this->assertEquals(
			[Membership::EXPIRED, TRUE],
			[$this->findCustomer($data->cCustomer, $eCustomerExpired)['eMembership']['status'], $this->findCustomer($data->cCustomer, $eCustomerNever)['eMembership']->empty()],
			'la colonne ne lit pas l\'adhésion expirée, ou en invente une'
		);
		$this->assertTrue(in_array('accept-create', CustomerUi::getBatchAccepted($this->findCustomer($data->cCustomer, $eCustomerNever), $data->membershipCreate, TRUE, TRUE), TRUE), 'la barre ne propose pas « Enregistrer l\'adhésion »');

		$panel = $this->getPanelData($eStructure, [$eCustomerNever['id'], $eCustomerExpired['id']]);

		$this->assertEquals(
			[\Clock::date(), date('Y-m-d', strtotime(\Clock::date().' + 1 year - 1 day')), [$eCustomerNever['id'], $eCustomerExpired['id']]],
			[$panel->e['startAt'], $panel->e['endAt'], $panel->c->getIds()],
			'le panneau du lot ne propose pas la période de l\'adhésion du jour, ou perd la sélection'
		);

		$this->assertEquals([\payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK)['id']], $panel->cMethod->getIds(), 'le panneau ne propose pas les moyens de la cotisation');

	}

	public function testCreateCollection(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare([25.0, 10.0]);
		$cMembershipPrice = MembershipPriceLib::getByAmap($eStructure);
		$eMembershipPriceSecond = $cMembershipPrice->find(fn(MembershipPrice $eMembershipPrice) => $eMembershipPrice['amount'] === 10.0)->first();

		[$eCustomerNever, $eCustomerExpired, $eCustomerRunning] = $this->createCustomers($eStructure);
		$ids = [$eCustomerNever['id'], $eCustomerExpired['id']];

		$this->assertRefused('Membership::priceName', $this->executePage('amap/customer:doCreateMembershipCollection', ['ids' => $ids] + $this->getPeriod()));
		$this->assertRefused('Membership::priceName', $this->executePage('amap/customer:doCreateMembershipCollection', ['ids' => $ids, 'price' => '999999999'] + $this->getPeriod()));
		$this->assertRefused('Membership::priceName', $this->executePage('amap/customer:doCreateMembershipCollection', ['ids' => $ids, 'price' => ['1']] + $this->getPeriod()));

		$this->assertEquals(
			[['Membership::endAt.overlap', [$eCustomerRunning['id']], 'endAt']],
			$this->getFails('amap/customer:doCreateMembershipCollection', ['ids' => [$eCustomerNever['id'], $eCustomerRunning['id']], 'price' => (string)$eMembershipPriceSecond['id']] + $this->getPeriod()),
			'un adhérent couvert entre dans le lot, ou le refus ne le nomme pas'
		);
		$this->assertTrue($this->getLastMembership($eCustomerNever)->empty(), 'le lot refusé a écrit une adhésion');

		// L'adhésion expirée de Basile court jusqu'à avant-hier : une période qui la touche refuse le lot.
		$this->assertRefused('Membership::endAt.overlap', $this->executePage('amap/customer:doCreateMembershipCollection', [
			'ids' => $ids,
			'price' => (string)$eMembershipPriceSecond['id'],
			'startAt' => date('Y-m-d', strtotime(\Clock::date().' - 3 days')),
			'endAt' => date('Y-m-d', strtotime(\Clock::date().' + 1 year'))
		]));
		$this->assertTrue($this->getLastMembership($eCustomerNever)->empty(), 'le lot refusé sur une adhésion expirée a écrit une adhésion');

		// Le montant et l'adhérent postés ne viennent pas du formulaire : le serveur les pose.
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/customer:doCreateMembershipCollection', [
			'ids' => $ids,
			'price' => (string)$eMembershipPriceSecond['id'],
			'amount' => '1',
			'customer' => (string)$eCustomerRunning['id']
		] + $this->getPeriod()));

		foreach([$eCustomerNever, $eCustomerExpired] as $eCustomer) {

			$eMembership = $this->getLastMembership($eCustomer);

			$this->assertEquals(
				[\Clock::date(), date('Y-m-d', strtotime(\Clock::date().' + 1 year - 1 day')), Membership::VALID, Membership::OFFICE, 10.0, $eMembershipPriceSecond['name'], TRUE],
				[$eMembership['startAt'], $eMembership['endAt'], $eMembership['status'], $eMembership['source'], $eMembership['amount'], $eMembership['priceName'], $eMembership['method']->empty()],
				'l\'adhésion de '.$eCustomer['firstName'].' n\'est pas celle du jour, au tarif choisi, sans moyen'
			);

			$this->assertEquals(10.0, \selling\Sale::model()->whereId($eMembership['sale']['id'])->getValue('priceIncludingVat'), 'la vente de '.$eCustomer['firstName'].' ne porte pas le montant du tarif');
			$this->assertTrue(MembershipLib::getDueByCustomer($eStructure, $eCustomer)->is($eMembership), 'la cotisation de '.$eCustomer['firstName'].' n\'est pas à encaisser');

		}

		$this->assertEquals(1, Membership::model()->whereCustomer($eCustomerRunning)->count(), 'l\'adhérent posté dans `customer` a reçu une adhésion');

		$cCustomerMissing = $this->getMissingData($eStructure)->cCustomer;

		$this->assertTrue($this->findCustomer($cCustomerMissing, $eCustomerNever)->empty() and $this->findCustomer($cCustomerMissing, $eCustomerExpired)->empty(), 'les adhérents enregistrés restent sous le jeton');

		$fails = $this->getFails('amap/customer:doCreateMembershipCollection', ['ids' => $ids, 'price' => (string)$eMembershipPriceSecond['id']] + $this->getPeriod());

		sort($fails[0][1]);

		$this->assertEquals(
			[['Membership::endAt.overlap', [min($ids), max($ids)], 'endAt']],
			$fails,
			'une adhésion enregistrée s\'enregistre de nouveau, ou le refus ne nomme pas les deux adhérents'
		);

	}

	public function testCreateCollectionPaid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare([25.0]);
		$price = (string)MembershipPriceLib::getByAmap($eStructure)->first()['id'];
		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);

		$eCustomerFirst = $this->createCustomer($eStructure, 'Agathe');
		$eCustomerSecond = $this->createCustomer($eStructure, 'Basile');
		$ids = [$eCustomerFirst['id'], $eCustomerSecond['id']];

		$this->assertRefused('Membership::method.paid', $this->executePage('amap/customer:doCreateMembershipCollection', ['ids' => $ids, 'price' => $price, 'paid' => '1'] + $this->getPeriod()));
		$this->assertTrue($this->getLastMembership($eCustomerFirst)->empty(), 'le lot refusé a écrit une adhésion');

		$action = $this->executePageAction('amap/customer:doCreateMembershipCollection', ['ids' => $ids, 'price' => $price, 'method' => (string)$eMethodCheck['id'], 'paid' => '1'] + $this->getPeriod());

		$this->assertEquals(
			['Customer::membershipCreatedCollection', ['count' => 2, 'due' => TRUE, 'paid' => TRUE]],
			[new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action), new \ReflectionProperty(\ReloadAction::class, 'options')->getValue($action)],
			'le lot ne dit pas les cotisations payées'
		);

		foreach([$eCustomerFirst, $eCustomerSecond] as $eCustomer) {

			$eMembership = $this->getLastMembership($eCustomer);

			$cPayment = \payment\Payment::model()
				->select(['status', 'method'])
				->whereSale($eMembership['sale'])
				->getCollection();

			$this->assertEquals(
				[\selling\Sale::PAID, $eMethodCheck['id'], [[\payment\Payment::PAID, $eMethodCheck['id']]]],
				[\selling\Sale::model()->whereId($eMembership['sale']['id'])->getValue('paymentStatus'), $eMembership['method']['id'], $cPayment->makeArray(fn($ePayment) => [$ePayment['status'], $ePayment['method']['id']])],
				'la cotisation de '.$eCustomer['firstName'].' n\'est pas payée au chèque, une fois'
			);

		}

	}

	/**
	 * Le panneau du lot suit la règle du panneau unitaire : une AMAP qui n'a coché aucun moyen pour la
	 * cotisation propose ceux que la cotisation peut accepter, et « Réglée » marque payée chaque
	 * cotisation du lot sous le moyen choisi.
	 */
	public function testCreateCollectionPaidWithoutAcceptedMethod(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare([25.0], hasMethods: FALSE);
		$price = (string)MembershipPriceLib::getByAmap($eStructure)->first()['id'];

		$eMethodCash = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CASH);
		$eMethodBillExchange = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::BILL_EXCHANGE);
		$eMethodElsewhere = \payment\MethodLib::getByFqn($this->getStructure($this->structureFirst), \payment\MethodLib::CHECK);

		if($this->assertDecorPresent($eMethodCash->notEmpty() and $eMethodBillExchange->notEmpty() and $eMethodElsewhere->notEmpty(), 'les espèces et l\'effet de commerce de l\'AMAP, et le chèque d\'une autre structure') === FALSE) {
			return;
		}

		$eCustomerFirst = $this->createCustomer($eStructure, 'Agathe');
		$eCustomerSecond = $this->createCustomer($eStructure, 'Basile');
		$ids = [$eCustomerFirst['id'], $eCustomerSecond['id']];

		$this->assertEquals(ConfigurationLib::getMembershipMethodsAvailable($eStructure)->getIds(), $this->getPanelData($eStructure, $ids)->cMethod->getIds(), 'le panneau du lot ne propose pas les moyens que la cotisation peut accepter');

		$input = ['ids' => $ids, 'price' => $price] + $this->getPeriod();

		$this->assertRefused('Membership::method.paid', $this->executePage('amap/customer:doCreateMembershipCollection', ['paid' => '1'] + $input));
		$this->assertRefused('Membership::method.accepted', $this->executePage('amap/customer:doCreateMembershipCollection', ['method' => (string)$eMethodBillExchange['id'], 'paid' => '1'] + $input));
		$this->assertRefused('Membership::method.accepted', $this->executePage('amap/customer:doCreateMembershipCollection', ['method' => (string)$eMethodElsewhere['id'], 'paid' => '1'] + $input));
		$this->assertTrue($this->getLastMembership($eCustomerFirst)->empty() and $this->getLastMembership($eCustomerSecond)->empty(), 'le lot refusé a écrit une adhésion');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/customer:doCreateMembershipCollection', ['method' => (string)$eMethodCash['id'], 'paid' => '1'] + $input));

		foreach([$eCustomerFirst, $eCustomerSecond] as $eCustomer) {

			$eMembership = $this->getLastMembership($eCustomer);

			$cPayment = \payment\Payment::model()
				->select(['status', 'method'])
				->whereSale($eMembership['sale'])
				->getCollection();

			$this->assertEquals(
				[\selling\Sale::PAID, $eMethodCash['id'], [[\payment\Payment::PAID, $eMethodCash['id']]]],
				[\selling\Sale::model()->whereId($eMembership['sale']['id'])->getValue('paymentStatus'), $eMembership['method']['id'], $cPayment->makeArray(fn($ePayment) => [$ePayment['status'], $ePayment['method']['id']])],
				'la cotisation de '.$eCustomer['firstName'].' n\'est pas payée en espèces, une fois'
			);

		}

	}

	/** Le lot « À encaisser » d'une AMAP sans moyen accepté laisse à chaque vente son règlement attendu. */
	public function testCreateCollectionDueWithoutAcceptedMethod(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare([25.0], hasMethods: FALSE);
		$price = (string)MembershipPriceLib::getByAmap($eStructure)->first()['id'];
		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);

		$eCustomer = $this->createCustomer($eStructure, 'Agathe');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/customer:doCreateMembershipCollection', ['ids' => [$eCustomer['id']], 'price' => $price, 'method' => (string)$eMethodCheck['id'], 'paid' => '0'] + $this->getPeriod()));

		$eMembership = $this->getLastMembership($eCustomer);

		$this->assertEquals(
			[\selling\Sale::NOT_PAID, [[\payment\Payment::NOT_PAID, $eMethodCheck['id']]]],
			[\selling\Sale::model()->whereId($eMembership['sale']['id'])->getValue('paymentStatus'), \payment\Payment::model()->select(['status', 'method'])->whereSale($eMembership['sale'])->getCollection()->makeArray(fn($ePayment) => [$ePayment['status'], $ePayment['method']['id']])],
			'la cotisation à encaisser n\'attend pas le chèque'
		);

	}

	/** Sans tarif, le lot n'écrit ni vente ni moyen, même sur un « Réglée » posté. */
	public function testCreateCollectionWithoutPriceIgnoresPaid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare([], hasMethods: FALSE);
		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);
		$eCustomer = $this->createCustomer($eStructure, 'Agathe');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/customer:doCreateMembershipCollection', ['ids' => [$eCustomer['id']], 'method' => (string)$eMethodCheck['id'], 'paid' => '1'] + $this->getPeriod()));

		$eMembership = $this->getLastMembership($eCustomer);

		$this->assertEquals([NULL, TRUE, TRUE], [$eMembership['amount'], $eMembership['sale']->empty(), $eMembership['method']->empty()], 'sans tarif, l\'adhésion du lot porte un montant, une vente ou un moyen');

	}

	public function testPanelRefusals(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare([25.0]);
		$eCustomer = $this->createCustomer($eStructure, 'Agathe');

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/customer:createMembershipCollection', ['ids' => []], 'GET')[0], 'une sélection vide ouvre le panneau');

		\user\ConnectionLib::setOnline($this->getUser($this->userProducer));

		$this->assertEquals(\NotAllowedAction::class, $this->executePage('amap/customer:createMembershipCollection', ['ids' => [$eCustomer['id']]], 'GET')[0], 'un producteur hors du bureau ouvre le panneau');

	}

	public function testSearch(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare([25.0]);

		$eCustomerAgathe = $this->createCustomer($eStructure, 'Agathe');
		$eCustomerBasile = $this->createCustomer($eStructure, 'Basile');

		$data = $this->getListData($eStructure, ['withoutMembership' => '1', 'name' => 'Agathe']);

		$this->assertEquals([TRUE, FALSE], [$this->findCustomer($data->cCustomer, $eCustomerAgathe)->notEmpty(), $this->findCustomer($data->cCustomer, $eCustomerBasile)->notEmpty()], 'la recherche par nom ne réduit pas la liste sous le jeton');
		$this->assertEquals(CustomerLib::countWithout($eStructure)['withoutMembership'], $data->without['withoutMembership'], 'le compteur du jeton ne garde pas le total de l\'AMAP');

		$data = $this->getListData($eStructure, ['withoutMembership' => '1', 'name' => 'zzTest aucun adhérent']);

		$this->assertTrue($data->search->get('withoutMembership') and $data->cCustomer->empty(), 'une recherche sans résultat quitte le jeton');

	}

	public function testCreateCollectionWithoutPrice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare([]);

		$eCustomer = $this->createCustomer($eStructure, 'Agathe');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/customer:doCreateMembershipCollection', ['ids' => [$eCustomer['id']]] + $this->getPeriod()));

		$eMembership = $this->getLastMembership($eCustomer);

		$this->assertEquals([NULL, NULL, TRUE], [$eMembership['amount'], $eMembership['priceName'], $eMembership['sale']->empty()], 'sans tarif, l\'adhésion porte un montant ou une vente');

	}

	public function testRefusals(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare([25.0]);
		$price = (string)MembershipPriceLib::getByAmap($eStructure)->first()['id'];

		$eCustomer = $this->createCustomer($eStructure, 'Agathe');

		\user\ConnectionLib::setOnline($this->getUser($this->userProducer));

		$this->assertEquals(\NotAllowedAction::class, $this->executePage('amap/customer:doCreateMembershipCollection', ['ids' => [$eCustomer['id']], 'price' => $price] + $this->getPeriod())[0], 'un producteur hors du bureau enregistre une adhésion');

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$this->prepare([25.0], features: []);

		$this->assertRefused('acceptCreate', $this->executePage('amap/customer:doCreateMembershipCollection', ['ids' => [$eCustomer['id']], 'price' => $price] + $this->getPeriod()));
		$this->assertTrue($this->getLastMembership($eCustomer)->empty(), 'un lot refusé a écrit une adhésion');

	}

	/** Le geste du bloc, dont dépend où mène le bouton : `href` est le contrat, pas le libellé. */
	public function testMissingBlockLeadsToFormOrBureau(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare([25.0]);
		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$eConfiguration['membershipRequestOpen'] = TRUE;

		$this->assertTrue(str_contains(SubscriptionUi::getMembershipMissing($eStructure, $eConfiguration), 'href="'.MembershipRequestUi::urlPublic($eStructure).'"'), 'formulaire ouvert, le bloc ne mène pas au formulaire');

		$eConfiguration['membershipRequestOpen'] = FALSE;

		$this->assertTrue(str_contains(SubscriptionUi::getMembershipMissing($eStructure, $eConfiguration), 'href="mailto:'.encode($eStructure['legalEmail']).'?subject='.rawurlencode(s("Adhésion à {value}", $eStructure['name'])).'"'), 'formulaire fermé, le bloc n\'écrit pas au bureau sous l\'objet attendu');

	}

	/**
	 * Cinq adhérents, chacun dans un cas de la vue : jamais adhéré, adhésion expirée, adhésion qui
	 * court, adhésion à venir, retiré sans adhésion.
	 *
	 * @return array<\selling\Customer>
	 */
	private function createCustomers(\structure\Structure $eStructure): array {

		$today = \Clock::date();

		$eCustomerNever = $this->createCustomer($eStructure, 'Agathe');

		$eCustomerExpired = $this->createCustomer($eStructure, 'Basile');
		$this->createMembership($eStructure, $eCustomerExpired, date('Y-m-d', strtotime($today.' - 1 year - 1 day')), date('Y-m-d', strtotime($today.' - 2 days')));

		$eCustomerRunning = $this->createCustomer($eStructure, 'Céleste');
		$this->createMembership($eStructure, $eCustomerRunning, date('Y-m-d', strtotime($today.' - 1 year + 10 days')), date('Y-m-d', strtotime($today.' + 9 days')));

		$eCustomerUpcoming = $this->createCustomer($eStructure, 'Denis');
		$this->createMembership($eStructure, $eCustomerUpcoming, date('Y-m-d', strtotime($today.' + 30 days')), date('Y-m-d', strtotime($today.' + 1 year + 29 days')));

		$eCustomerRetired = $this->createCustomer($eStructure, 'Émile');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/customer:doRetire', ['id' => $eCustomerRetired['id'], 'notify' => 0]));

		return [$eCustomerNever, $eCustomerExpired, $eCustomerRunning, $eCustomerUpcoming, $eCustomerRetired];

	}

	private function prepare(array $amounts, array $features = ['membership'], bool $hasMethods = TRUE): \structure\Structure {

		$eStructure = $this->getStructure($this->amap);

		// La vente de la cotisation ne se crée que pour une structure légale, ce que le décor commun
		// d'AMAP ne pose pas. Écrit en direct : `build()` vérifierait le formulaire de l'identité légale,
		// que ce test n'éprouve pas, et la transaction de la méthode défait l'écriture.
		\structure\Structure::model()->update($eStructure, ['isLegal' => TRUE]);

		// Sans TVA, la vente porte le montant du tarif tel quel. Écrit en direct : `build()` vérifierait
		// les réglages de facturation de la structure, hors de ce que le test éprouve.
		\structure\Configuration::model()
			->whereStructure($eStructure)
			->update(['hasVat' => FALSE]);

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		if($eConfiguration['membershipProduct']->empty()) {
			$eConfiguration['membershipProduct'] = ConfigurationLib::createMembershipProduct($eStructure, $eStructure->conf(\selling\Configuration::class)['defaultVat']);
		}

		$eConfiguration['features'] = $features;
		$eConfiguration['membershipRenewAt'] = Configuration::ANNIVERSARY;
		$eConfiguration['membershipRenewDate'] = NULL;
		$eConfiguration['membershipMethods'] = $hasMethods ? [\payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK)['id']] : [];

		// Écrit en direct : `build()` refuserait une liste de fonctionnalités posée d'un bloc, alors que
		// le test veut exactement celle qu'il passe, y compris sans `membership` pour éprouver le refus.
		Configuration::model()
			->select(['features', 'membershipRenewAt', 'membershipRenewDate', 'membershipProduct', 'membershipMethods'])
			->update($eConfiguration);

		// Sans `buildIndex()` : le décor pose les montants que le test choisit, sous des noms distincts
		// dans les bornes de `MembershipPrice.name`.
		$cMembershipPrice = new \Collection();

		foreach($amounts as $position => $amount) {
			$cMembershipPrice->append(new MembershipPrice([
				'amap' => $eStructure,
				'name' => 'zzTest tarif '.($position + 1),
				'amount' => $amount
			]));
		}

		MembershipPriceLib::synchronize($eStructure, $cMembershipPrice);

		$this->forgetSeed();

		return $this->getStructure($this->amap);

	}

	private function createCustomer(\structure\Structure $eStructure, string $firstName): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => $firstName,
			'lastName' => self::LAST_NAME,
			'email' => '',
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('client '.$firstName.' refusé : '.json_encode($fw->get())));

		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	/** Une adhésion sans montant, posée par le produit : une fin passée la rend expirée (`MembershipLib::create()`). */
	private function createMembership(\structure\Structure $eStructure, \selling\Customer $eCustomer, string $startAt, string $endAt): void {

		$eMembership = MembershipLib::getNew($eStructure, $eCustomer);
		$eMembership['amount'] = NULL;
		$eMembership['startAt'] = $startAt;
		$eMembership['endAt'] = $endAt;

		MembershipLib::create($eMembership);

	}

	private function findCustomer(\Collection $cCustomer, \selling\Customer $eCustomer): \selling\Customer {
		return $cCustomer->find(fn(\selling\Customer $eCustomerListed) => $eCustomerListed->is($eCustomer))->first() ?? new \selling\Customer();
	}

	/** La liste des adhérents sous le jeton « Sans adhésion », réduite aux fiches du décor par leur nom. */
	private function getMissingData(\structure\Structure $eStructure): \stdClass {
		return $this->getListData($eStructure, ['withoutMembership' => '1', 'name' => self::LAST_NAME]);
	}

	private function getListData(\structure\Structure $eStructure, array $input): \stdClass {

		$this->forgetSeed();

		$action = $this->executePageAction('ferme/'.$eStructure['id'].'/adherents', $input, 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** La période que le panneau du lot propose : du jour à la fin de la période. */
	private function getPeriod(): array {

		return [
			'startAt' => \Clock::date(),
			'endAt' => date('Y-m-d', strtotime(\Clock::date().' + 1 year - 1 day'))
		];

	}

	private function getPanelData(\structure\Structure $eStructure, array $ids): \stdClass {

		$action = $this->executePageAction('amap/customer:createMembershipCollection', ['ids' => $ids], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Les refus d'un formulaire : leur clé, les adhérents qu'ils nomment et le champ sous lequel ils s'affichent. */
	private function getFails(string $path, array $input): array {

		$action = $this->executePageAction($path, $input);

		if(($action instanceof \FailAction) === FALSE) {
			return [get_class($action)];
		}

		return array_map(
			fn(array $fail) => [$fail[1], isset($fail[2]['cCustomer']) ? $fail[2]['cCustomer']->getIds() : [], $fail[3]],
			new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->get()
		);

	}

	private function getLastMembership(\selling\Customer $eCustomer): Membership {

		return Membership::model()
			->select(Membership::getSelection())
			->whereCustomer($eCustomer)
			->sort(['id' => SORT_DESC])
			->get();

	}

	private function assertRefused(string $expected, array $result): void {

		[$class, $reason] = $result;

		$this->assertTrue(
			in_array($class, [\FailAction::class, \NotAction::class, \NotExpectedAction::class], TRUE) and
			str_contains((string)$reason, $expected),
			'refus attendu sur '.$expected.', obtenu '.$class.' ('.var_export($reason, TRUE).')'
		);

	}

}
?>
