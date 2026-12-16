<?php
namespace amap;

/**
 * « Créditer » une cagnotte d'adhérent d'un chèque reçu (CAG-04, architecture 2.3), le même geste pour
 * le bureau et pour le producteur, par les routes `amap/wallet:credit` et `amap/wallet:doCredit`.
 *
 * Ce qui s'y prouve :
 * 1. le bureau crédite : une ligne de cagnotte par chèque, au montant, au jour de réception et avec
 *    la banque et les numéros postés, dont l'auteur est le membre du bureau ; un moyen posté à la main
 *    n'y change rien ;
 * 2. le producteur crédite la même cagnotte, et la ligne le nomme ;
 * 3. un montant nul, négatif ou qui s'arrondit à zéro est refusé, et rien ne s'écrit ;
 * 4. un crédit qui porterait le solde au-delà de sa colonne est refusé, le solde déjà crédité compté ;
 * 5. chez un producteur qui n'accepte plus les chèques, « Créditer » ne se montre plus, et le panneau
 *    comme le geste sont refusés ;
 * 6. une fiche que le rattachement ne règle pas par la cagnotte rend 404, au panneau comme au geste,
 *    celle que le même producteur règle dans une autre AMAP comprise ;
 * 7. qui n'est ni du bureau ni du producteur ne lit ni n'écrit ;
 * 8. le panneau lit le solde et la distribution qu'il ne couvre pas, et poste la cagnotte sans moyen ;
 * 9. « Créditer des cagnottes », par `amap/wallet:creditCollection` et `amap/wallet:doCreditCollection` :
 *    une ligne par rang rempli, au jour de réception du lot, un rang vide n'écrivant rien ; un rang
 *    faux refuse tout le lot sans rien écrire et le bandeau le nomme ; une date future est refusée
 *    une fois ; une fiche en double, une fiche d'une autre AMAP et un lot vide sont refusés sans rien
 *    écrire ; qui n'est ni du bureau ni du producteur ne lit ni n'écrit ; le panneau poste chaque
 *    cagnotte à son rang, sans moyen.
 *
 * Décor : `SubscriptionFixtureTest`, un contrat de huit jeudis réglé par la cagnotte, et Agathe qui y
 * souscrit, sa cagnotte ouverte à zéro par sa signature, puis Basile pour le crédit groupé. L'AMAP sans adhérent (`seedAmapBlank()`)
 * porte un second rattachement du même producteur.
 *
 * Lancement : dev/test package=amap file=WalletCredit
 */
class WalletCreditTest extends SubscriptionFixtureTest {

	public function init(): void {

		parent::init();

		$this->seedAmapBlank();

	}

	/**
	 * Les moyens se mémoïsent par processus : sans vidage, la classe suivante lirait encore le chèque
	 * désactivé par un cas d'ici, que le reseed de la base a pourtant remis.
	 */
	public function tearDown(): void {

		parent::tearDown();

		\payment\MethodLib::deleteCache(new \structure\Structure(['id' => $this->structureFirst]));

	}

	public function testTheCollectiveCreditsAWallet(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eCustomer] = $this->creditScene();

		$this->connect(self::USER);

		$eMethodTransfer = \payment\MethodLib::getByFqn($this->getStructure($this->structureFirst), \payment\MethodLib::TRANSFER);

		$result = $this->executePage('amap/wallet:doCredit', $this->creditInput($eProducer, $eCustomer, '30.00') + [
			// Posté à la main : le moyen ne se lit pas.
			'method' => $eMethodTransfer['id']
		]);

		$this->assertEquals([\ReloadAction::class, NULL], $result, 'le crédit du bureau est refusé');
		$this->assertTrue(new AlertUi()->getSuccess('Producer::credited') !== NULL, 'le crédit n\'a pas de message de succès');

		$eWallet = $this->lastLine($eCustomer);

		$this->assertEquals(\payment\Wallet::IN_PAYMENT, $eWallet['source'], 'le crédit n\'est pas un règlement');
		$this->assertEquals(30.0, $eWallet['amount'], 'le crédit n\'est pas du montant posté');
		$this->assertEquals('zzTest Crédit Agricole, 4401', $eWallet['description'], 'le crédit ne garde pas la banque et les numéros');
		$this->assertEquals(self::USER, $eWallet['createdBy']['id'], 'le crédit ne nomme pas le membre du bureau');
		$this->assertEquals(\payment\MethodLib::CHECK, $eWallet['payment']['method']['fqn'], 'le crédit n\'est pas noté par chèque');
		$this->assertEquals($this->day(-1), $eWallet['payment']['paidAt'], 'le crédit ne garde pas le jour de réception');
		$this->assertEquals(30.0, $this->balance($eCustomer), 'le solde n\'est pas crédité');

	}

	public function testTheProducerCreditsAWallet(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eCustomer] = $this->creditScene();

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/wallet:doCredit', $this->creditInput($eProducer, $eCustomer, '12.50')), 'le crédit du producteur est refusé');

		$this->assertEquals($this->userProducer, $this->lastLine($eCustomer)['createdBy']['id'], 'le crédit ne nomme pas le producteur');
		$this->assertEquals(12.5, $this->balance($eCustomer), 'le solde n\'est pas crédité');

	}

	public function testTheAmountIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eCustomer] = $this->creditScene();

		$this->connect(self::USER);

		// 0,001 € passerait un seuil à zéro et s'écrirait à 0,00 € sur la ligne, à deux décimales.
		foreach(['0', '-5', '0.001'] as $amount) {

			[$class, $fail] = $this->executePage('amap/wallet:doCredit', $this->creditInput($eProducer, $eCustomer, $amount));

			$this->assertEquals(\FailAction::class, $class, 'un crédit de '.$amount.' € passe');
			$this->assertTrue(str_starts_with($fail ?? '', 'Wallet::amount.'), 'un crédit de '.$amount.' € est refusé pour une autre raison que son montant');

			foreach(explode(', ', $fail) as $name) {
				$this->assertTrue(\payment\AlertUi::getError($name) !== NULL, 'le refus '.$name.' n\'a pas de message');
			}

		}

		$this->assertTrue($this->lastLine($eCustomer)->empty(), 'un crédit refusé a écrit une ligne');
		$this->assertEquals(0.0, $this->balance($eCustomer), 'un crédit refusé a changé le solde');

	}

	public function testTheBalanceStaysWithinItsColumn(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eCustomer] = $this->creditScene();

		$this->connect(self::USER);

		$this->assertEquals([\FailAction::class, 'Wallet::amount.bounds'], $this->executePage('amap/wallet:doCredit', $this->creditInput($eProducer, $eCustomer, '1000000')), 'un crédit qui dépasse ce que le solde peut contenir passe');
		$this->assertTrue(\payment\AlertUi::getError('Wallet::amount.bounds') !== NULL, 'le refus n\'a pas de message');
		$this->assertTrue($this->lastLine($eCustomer)->empty(), 'un crédit refusé a écrit une ligne');

		[, $max] = \selling\Customer::model()->getPropertyRange('wallet');

		// Témoin : le plafond se compte avec le solde, et le solde peut l'atteindre.
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/wallet:doCredit', $this->creditInput($eProducer, $eCustomer, (string)($max - 1.0))), 'un crédit sous le plafond est refusé');
		$this->assertEquals([\FailAction::class, 'Wallet::amount.bounds'], $this->executePage('amap/wallet:doCredit', $this->creditInput($eProducer, $eCustomer, '1.01')), 'le plafond ne compte pas le solde déjà crédité');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/wallet:doCredit', $this->creditInput($eProducer, $eCustomer, '1.00')), 'un solde qui atteint le plafond est refusé');
		$this->assertEquals($max, $this->balance($eCustomer), 'le solde n\'est pas au plafond');

	}

	public function testRefusedWhenTheProducerNoLongerTakesChecks(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eCustomer] = $this->creditScene();

		$this->connect(self::USER);

		// Témoin : le bureau voit « Créditer » tant que le producteur prend les chèques.
		$this->assertTrue(str_contains($this->dueHtml($eProducer), WalletUi::urlCredit($eProducer, $eCustomer)), 'témoin : le bureau ne voit pas « Créditer »');

		$eStructureProducer = new \structure\Structure(['id' => $this->structureFirst]);

		// Le moyen est une ligne du producteur, qui le lit et l'écrit
		$this->inStructure($eStructureProducer, function() use($eStructureProducer) {

			$eMethodCheck = \payment\MethodLib::getByFqn($eStructureProducer, \payment\MethodLib::CHECK);
			$eMethodCheck['status'] = \payment\Method::INACTIVE;

			// Sans `build()`, qui ne vérifierait que l'appartenance du statut à son enum : le décor veut
			// un producteur qui a désactivé le chèque, que `SettingsTest` éprouve par sa route.
			\payment\MethodLib::update($eMethodCheck, ['status']);
			\payment\MethodLib::deleteCache($eStructureProducer);

		});

		$this->assertFalse($eProducer->assertCredit(), 'le geste se montre chez un producteur qui n\'accepte plus les chèques');
		$this->assertFalse(str_contains($this->dueHtml($eProducer), WalletUi::urlCredit($eProducer, $eCustomer)), 'le bureau voit « Créditer » chez un producteur qui n\'accepte plus les chèques');

		$this->assertEquals([\NotExpectedAction::class, 'acceptCredit'], $this->executePage('amap/wallet:credit', ['id' => $eProducer['id'], 'customer' => $eCustomer['id']], 'GET'), 'le panneau s\'ouvre chez un producteur qui n\'accepte plus les chèques');
		$this->assertEquals([\NotExpectedAction::class, 'acceptCredit'], $this->executePage('amap/wallet:doCredit', $this->creditInput($eProducer, $eCustomer, '30.00')), 'le crédit passe chez un producteur qui n\'accepte plus les chèques');
		$this->assertTrue($this->lastLine($eCustomer)->empty(), 'un crédit refusé a écrit une ligne');

	}

	/**
	 * Le même producteur livre une autre AMAP, où la même fiche règle un contrat par la cagnotte. Le
	 * rattachement du décor ne la crédite pas, celui de l'autre AMAP oui : le geste ne voit que ses
	 * propres contrats.
	 */
	public function testAWalletOfAnotherAmapIsNotFound(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, , , $eContract, $ePoint] = $this->creditScene();

		[$eProducerBlank, $eCustomerProducer] = $this->otherAmapScene($eContract, $ePoint);

		$this->connect($this->userProducer);

		$this->assertEquals(\ViewAction::class, $this->executePage('amap/wallet:credit', ['id' => $eProducerBlank['id'], 'customer' => $eCustomerProducer['id']], 'GET')[0], 'témoin : le rattachement de l\'autre AMAP ne crédite pas sa cagnotte');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/wallet:credit', ['id' => $eProducer['id'], 'customer' => $eCustomerProducer['id']], 'GET')[0], 'le panneau s\'ouvre sur une cagnotte d\'une autre AMAP');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/wallet:doCredit', $this->creditInput($eProducer, $eCustomerProducer, '30.00'))[0], 'le geste crédite une cagnotte d\'une autre AMAP');
		$this->assertTrue($this->lastLine($eCustomerProducer)->empty(), 'un crédit refusé a écrit une ligne');

	}

	/**
	 * Le même producteur livre l'AMAP sans adhérent, où Odile règle par la cagnotte un contrat aux
	 * mêmes dates. Rend ce second rattachement et la fiche d'Odile chez le producteur.
	 */
	private function otherAmapScene(Contract $eContract, \shop\Point $ePoint): array {

		$eStructureAmapBlank = $this->getStructure($this->amapBlank);

		$eProducerBlank = new Producer([
			'amap' => $eStructureAmapBlank,
			'producer' => $this->getStructure($this->structureFirst),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducerBlank, $this->getUser($this->userProducer));

		$eProducerBlank = Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducerBlank['id'])
			->get();

		$eContractBlank = $this->contract($eProducerBlank, $eContract['startAt'], $eContract['endAt']);
		$this->tune($eContractBlank, ['paymentMode' => Contract::WALLET]);
		$this->open($eContractBlank);

		$eCustomerProducer = $this->customer($this->getStructure($this->structureFirst), 'Odile');

		// Posée par le modèle, sans `build()` ni signature, qui vérifieraient la grille, les dates et la
		// charte du contrat : le test ne veut qu'une souscription de l'autre AMAP réglée par cette fiche.
		$eSubscriptionBlank = new Subscription([
			'contract' => $eContractBlank,
			'customer' => $this->customer($eStructureAmapBlank, 'Odile'),
			'customerProducer' => $eCustomerProducer,
			'shopPoint' => $ePoint,
			'startAt' => $eContractBlank['startAt'],
			'endAt' => $eContractBlank['endAt'],
			'status' => Subscription::SIGNED,
			'signedAt' => \Clock::datetime()
		]);

		Subscription::model()->insert($eSubscriptionBlank);

		return [$eProducerBlank, $eCustomerProducer];

	}

	public function testAnotherCustomerIsNotFound(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, , $eCustomerMember] = $this->creditScene();

		$this->connect(self::USER);

		// La fiche d'adhérent de l'AMAP n'est pas une fiche chez le producteur : aucune cagnotte de ce
		// rattachement ne lui appartient.
		foreach([$eCustomerMember['id'], NULL] as $customer) {

			$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/wallet:credit', ['id' => $eProducer['id'], 'customer' => $customer], 'GET')[0], 'le panneau s\'ouvre sur une fiche que le rattachement ne règle pas');
			$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/wallet:doCredit', $this->creditInput($eProducer, new \selling\Customer(['id' => $customer]), '30.00'))[0], 'le geste crédite une fiche que le rattachement ne règle pas');

		}

	}

	public function testAnOutsiderNeitherReadsNorCredits(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eCustomer] = $this->creditScene();

		$this->connect($this->userEmployee);

		// Sans droit sur l'une ou l'autre structure, rien ne s'ouvre et le rattachement est introuvable.
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/wallet:credit', ['id' => $eProducer['id'], 'customer' => $eCustomer['id']], 'GET')[0], 'le panneau s\'ouvre à qui n\'est ni du bureau ni du producteur');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/wallet:doCredit', $this->creditInput($eProducer, $eCustomer, '30.00'))[0], 'le geste passe pour qui n\'est ni du bureau ni du producteur');

		$this->assertTrue($this->lastLine($eCustomer)->empty(), 'un crédit refusé a écrit une ligne');

	}

	public function testThePanelSaysTheBalanceAndWhatIsMissing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eCustomer] = $this->creditScene();

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/wallet:credit', ['id' => $eProducer['id'], 'customer' => $eCustomer['id']], 'GET');

		$this->assertEquals(\ViewAction::class, get_class($action), 'le panneau ne s\'ouvre pas au bureau');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals($eCustomer['id'], $data->eCustomer['id'], 'le panneau ne vise pas la cagnotte demandée');
		$this->assertEquals(0.0, $data->eCustomer['balance'], 'le panneau ne lit pas le solde');
		$this->assertTrue($data->eCustomer['due'], 'une cagnotte vide règle la prochaine distribution');
		$this->assertEquals(\Clock::date(), $data->eWallet['payment']['paidAt'], 'le jour de réception n\'est pas aujourd\'hui par défaut');

		$html = new WalletUi()->credit($data->e, $data->eCustomer, $data->eWallet)->body;

		$this->assertEquals(1, preg_match('/<input[^>]* name="customer"[^>]* value="'.$eCustomer['id'].'"/', $html), 'le panneau ne poste pas la cagnotte');
		$this->assertFalse(str_contains($html, 'name="method"'), 'le panneau propose un moyen');

	}

	public function testTheCollectiveCreditsSeveralWallets(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eCustomerAgathe, $eCustomerBasile] = $this->creditCollectionScene();

		$this->connect(self::USER);

		$eMethodTransfer = \payment\MethodLib::getByFqn($this->getStructure($this->structureFirst), \payment\MethodLib::TRANSFER);

		$input = $this->collectionInput($eProducer, [
			[$eCustomerAgathe, '30.00', 'zzTest Crédit Agricole, 4401'],
			[$eCustomerBasile, '12.50', '']
		]) + [
			// Posé à la main : le moyen ne se lit pas.
			'method' => [$eMethodTransfer['id'], $eMethodTransfer['id']]
		];

		$action = $this->executePageAction('amap/wallet:doCreditCollection', $input);

		$this->assertEquals([\ReloadAction::class, 'Producer::creditedCollection'], [get_class($action), new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action)], 'le crédit groupé du bureau est refusé');
		$this->assertEquals(['count' => 2], new \ReflectionProperty(\ReloadAction::class, 'options')->getValue($action), 'le crédit groupé ne compte pas les cagnottes créditées');

		foreach([[$eCustomerAgathe, 30.0, 'zzTest Crédit Agricole, 4401'], [$eCustomerBasile, 12.5, NULL]] as [$eCustomer, $amount, $description]) {

			$eWallet = $this->lastLine($eCustomer);

			$this->assertEquals($amount, $eWallet['amount'], 'la ligne n\'est pas du montant posté sur son rang');
			$this->assertEquals($description, $eWallet['description'], 'la ligne ne garde pas la banque et les numéros de son rang');
			$this->assertEquals(self::USER, $eWallet['createdBy']['id'], 'la ligne ne nomme pas le membre du bureau');
			$this->assertEquals(\payment\MethodLib::CHECK, $eWallet['payment']['method']['fqn'], 'la ligne n\'est pas notée par chèque');
			$this->assertEquals($this->day(-1), $eWallet['payment']['paidAt'], 'la ligne ne garde pas le jour de réception du lot');
			$this->assertEquals($amount, $this->balance($eCustomer), 'le solde n\'est pas crédité');

		}

	}

	public function testTheProducerCreditsAndAnEmptyRowWritesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eCustomerAgathe, $eCustomerBasile] = $this->creditCollectionScene();

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, 'Producer::creditedCollection', NULL], $this->actionOutcome('amap/wallet:doCreditCollection', $this->collectionInput($eProducer, [
			[$eCustomerAgathe, '', ' '],
			[$eCustomerBasile, '19', 'zzTest La Banque Postale, 1201']
		])), 'le crédit groupé du producteur est refusé');

		$this->assertTrue($this->lastLine($eCustomerAgathe)->empty(), 'un rang vide a écrit une ligne');
		$this->assertEquals($this->userProducer, $this->lastLine($eCustomerBasile)['createdBy']['id'], 'la ligne ne nomme pas le producteur');
		$this->assertEquals(19.0, $this->balance($eCustomerBasile), 'le solde n\'est pas crédité');

	}

	/**
	 * Le rang de Basile est faux, celui d'Agathe juste : rien ne s'écrit, et un second envoi corrigé ne
	 * crédite Agathe qu'une fois.
	 */
	public function testOneWrongRowRefusesTheWholeLot(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eCustomerAgathe, $eCustomerBasile] = $this->creditCollectionScene();

		$this->connect(self::USER);

		foreach(['-19', '0', 'zzTest', ''] as $amount) {

			[$class, $fail] = $this->executePage('amap/wallet:doCreditCollection', $this->collectionInput($eProducer, [
				[$eCustomerAgathe, '30.00', 'zzTest Crédit Agricole, 4401'],
				[$eCustomerBasile, $amount, 'zzTest Banque Populaire, 0093311']
			]));

			$this->assertEquals(\FailAction::class, $class, 'un lot dont un rang porte '.$amount.' passe');

			$fails = explode(', ', $fail ?? '');

			$this->assertTrue(in_array('Producer::creditCollection', $fails), 'le bandeau ne nomme pas le rang refusé de '.$amount);
			$this->assertEquals(1, count(array_filter($fails, fn(string $name) => str_starts_with($name, 'Wallet::amount.'))), 'le rang de '.$amount.' n\'est pas refusé pour son seul montant');

			$this->assertTrue(\payment\AlertUi::getError($fails[0]) !== NULL, 'le refus '.$fails[0].' n\'a pas de message');
			$this->assertTrue(AlertUi::getError('Producer::creditCollection') !== NULL, 'le bandeau n\'a pas de message');

			$this->assertTrue($this->lastLine($eCustomerAgathe)->empty(), 'un lot refusé a écrit la ligne juste');
			$this->assertTrue($this->lastLine($eCustomerBasile)->empty(), 'un lot refusé a écrit la ligne fausse');

		}

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/wallet:doCreditCollection', $this->collectionInput($eProducer, [
			[$eCustomerAgathe, '30.00', 'zzTest Crédit Agricole, 4401'],
			[$eCustomerBasile, '19', 'zzTest Banque Populaire, 0093311']
		])), 'le lot corrigé est refusé');

		$this->assertEquals(30.0, $this->balance($eCustomerAgathe), 'le lot corrigé crédite deux fois la ligne juste');
		$this->assertEquals(19.0, $this->balance($eCustomerBasile), 'le lot corrigé ne crédite pas la ligne corrigée');

	}

	/** Le plafond de la cagnotte refuse le rang comme il refuse « Créditer », et tout le lot avec lui. */
	public function testARowBeyondTheBalanceColumnRefusesTheLot(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eCustomerAgathe, $eCustomerBasile] = $this->creditCollectionScene();

		$this->connect(self::USER);

		$this->assertEquals([\FailAction::class, 'Wallet::amount.bounds, Producer::creditCollection'], $this->executePage('amap/wallet:doCreditCollection', $this->collectionInput($eProducer, [
			[$eCustomerAgathe, '30.00', ''],
			[$eCustomerBasile, '1000000', '']
		])), 'un rang qui dépasse ce que le solde peut contenir passe');

		$this->assertTrue($this->lastLine($eCustomerAgathe)->empty(), 'un lot refusé a écrit la ligne juste');

	}

	public function testAFutureDateIsRefusedOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eCustomerAgathe, $eCustomerBasile] = $this->creditCollectionScene();

		$this->connect(self::USER);

		$this->assertEquals([\FailAction::class, 'Payment::paidAt.future'], $this->executePage('amap/wallet:doCreditCollection', $this->collectionInput($eProducer, [
			[$eCustomerAgathe, '30.00', ''],
			[$eCustomerBasile, '12.00', '']
		], $this->day(1))), 'une date future n\'est pas refusée une seule fois, sous son champ');

		$this->assertTrue($this->lastLine($eCustomerAgathe)->empty(), 'un lot refusé a écrit une ligne');
		$this->assertTrue($this->lastLine($eCustomerBasile)->empty(), 'un lot refusé a écrit une ligne');

	}

	public function testAnEmptyLotIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eCustomerAgathe, $eCustomerBasile] = $this->creditCollectionScene();

		$this->connect(self::USER);

		$this->assertEquals([\FailAction::class, 'Producer::creditCollectionEmpty'], $this->executePage('amap/wallet:doCreditCollection', $this->collectionInput($eProducer, [
			[$eCustomerAgathe, '', ''],
			[$eCustomerBasile, '', '']
		])), 'un lot sans montant passe');

		$this->assertEquals([\FailAction::class, 'Producer::creditCollectionEmpty'], $this->executePage('amap/wallet:doCreditCollection', $this->collectionInput($eProducer, [])), 'un lot sans rang passe');
		$this->assertTrue(AlertUi::getError('Producer::creditCollectionEmpty') !== NULL, 'le refus n\'a pas de message');

	}

	/** Le formulaire ne porte qu'un rang par fiche : une fiche postée deux fois la créditerait deux fois. */
	public function testACustomerPostedTwiceRefusesTheLot(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eCustomerAgathe] = $this->creditCollectionScene();

		$this->connect(self::USER);

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('amap/wallet:doCreditCollection', $this->collectionInput($eProducer, [
			[$eCustomerAgathe, '30.00', ''],
			[$eCustomerAgathe, '30.00', '']
		]))[0], 'une fiche postée deux fois passe');

		$this->assertTrue($this->lastLine($eCustomerAgathe)->empty(), 'un lot refusé a écrit une ligne');

	}

	/**
	 * Une fiche que le rattachement ne règle pas par la cagnotte rend 404 et rien ne s'écrit, la fiche
	 * juste du même lot comprise : celle d'une autre AMAP du même producteur, celle d'adhérente de
	 * l'AMAP, et un identifiant qui n'en est pas un.
	 */
	public function testAWalletOutsideTheProducerRefusesTheLot(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eCustomerAgathe, , $eContract, $ePoint, $eCustomerMember] = $this->creditCollectionScene();

		[$eProducerBlank, $eCustomerOdile] = $this->otherAmapScene($eContract, $ePoint);

		$this->connect($this->userProducer);

		// Témoin : le rattachement de l'autre AMAP crédite la cagnotte d'Odile.
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/wallet:doCreditCollection', $this->collectionInput($eProducerBlank, [
			[$eCustomerOdile, '5.00', '']
		])), 'témoin : le rattachement de l\'autre AMAP ne crédite pas sa cagnotte');

		foreach([$eCustomerOdile, $eCustomerMember] as $eCustomerOutside) {

			$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/wallet:doCreditCollection', $this->collectionInput($eProducer, [
				[$eCustomerAgathe, '30.00', ''],
				[$eCustomerOutside, '30.00', '']
			]))[0], 'le lot crédite une fiche que le rattachement ne règle pas');

		}

		$input = $this->collectionInput($eProducer, [[$eCustomerAgathe, '30.00', '']]);
		$input['customer'][1] = $eCustomerAgathe['id'].' ';
		$input['amount'][1] = '30.00';

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/wallet:doCreditCollection', $input)[0], 'le lot lit une fiche qui n\'est pas un identifiant');

		$this->assertTrue($this->lastLine($eCustomerAgathe)->empty(), 'un lot refusé a écrit la ligne juste');
		$this->assertEquals(5.0, $this->balance($eCustomerOdile), 'un lot refusé a crédité la cagnotte d\'une autre AMAP');

	}

	public function testAnOutsiderNeitherReadsNorCreditsALot(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eCustomerAgathe] = $this->creditCollectionScene();

		$this->connect($this->userEmployee);

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/wallet:creditCollection', ['id' => $eProducer['id']], 'GET')[0], 'le panneau s\'ouvre à qui n\'est ni du bureau ni du producteur');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/wallet:doCreditCollection', $this->collectionInput($eProducer, [[$eCustomerAgathe, '30.00', '']]))[0], 'le lot passe pour qui n\'est ni du bureau ni du producteur');

		$this->assertTrue($this->lastLine($eCustomerAgathe)->empty(), 'un lot refusé a écrit une ligne');

	}

	public function testALotIsRefusedWhenTheProducerNoLongerTakesChecks(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eCustomerAgathe] = $this->creditCollectionScene();

		$this->connect(self::USER);

		// Témoin : le bureau voit « Créditer des cagnottes » tant que le producteur prend les chèques.
		$this->assertTrue(str_contains(new WalletUi()->getCreditCollection($eProducer), WalletUi::urlCreditCollection($eProducer)), 'témoin : le bureau ne voit pas « Créditer des cagnottes »');

		$eStructureProducer = new \structure\Structure(['id' => $this->structureFirst]);

		// Le moyen est une ligne du producteur, qui le lit et l'écrit
		$this->inStructure($eStructureProducer, function() use($eStructureProducer) {

			$eMethodCheck = \payment\MethodLib::getByFqn($eStructureProducer, \payment\MethodLib::CHECK);
			$eMethodCheck['status'] = \payment\Method::INACTIVE;

			// Sans `build()`, comme `testRefusedWhenTheProducerNoLongerTakesChecks()`.
			\payment\MethodLib::update($eMethodCheck, ['status']);
			\payment\MethodLib::deleteCache($eStructureProducer);

		});

		$this->assertEquals('', new WalletUi()->getCreditCollection($eProducer), 'le geste se montre chez un producteur qui n\'accepte plus les chèques');
		$this->assertEquals([\NotExpectedAction::class, 'acceptCredit'], $this->executePage('amap/wallet:creditCollection', ['id' => $eProducer['id']], 'GET'), 'le panneau s\'ouvre chez un producteur qui n\'accepte plus les chèques');
		$this->assertEquals([\NotExpectedAction::class, 'acceptCredit'], $this->executePage('amap/wallet:doCreditCollection', $this->collectionInput($eProducer, [[$eCustomerAgathe, '30.00', '']])), 'le lot passe chez un producteur qui n\'accepte plus les chèques');
		$this->assertTrue($this->lastLine($eCustomerAgathe)->empty(), 'un lot refusé a écrit une ligne');

	}

	public function testThePanelPostsEachWalletAtItsRow(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eCustomerAgathe, $eCustomerBasile] = $this->creditCollectionScene();

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/wallet:creditCollection', ['id' => $eProducer['id']], 'GET');

		$this->assertEquals(\ViewAction::class, get_class($action), 'le panneau ne s\'ouvre pas au bureau');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals([$eCustomerAgathe['id'], $eCustomerBasile['id']], $data->cCustomer->getIds(), 'le panneau ne liste pas les cagnottes du rattachement, rangées par nom');
		$this->assertEquals(\Clock::date(), $data->eWallet['payment']['paidAt'], 'le jour de réception n\'est pas aujourd\'hui par défaut');

		$panel = new WalletUi()->creditCollection($data->e, $data->cCustomer, $data->eWallet);
		$html = $panel->body.$panel->footer;

		foreach([$eCustomerAgathe, $eCustomerBasile] as $index => $eCustomer) {
			$this->assertEquals(1, preg_match('/<input[^>]* name="customer\['.$index.'\]"[^>]* value="'.$eCustomer['id'].'"/', $html), 'le panneau ne poste pas la cagnotte à son rang');
			$this->assertEquals(1, preg_match('/data-wrapper="amount\['.$index.'\]"/', $html), 'le refus du montant n\'a pas de rang où se poser');

			$max = round(\selling\Customer::model()->getPropertyRange('wallet')[1] - $data->cCustomer[$eCustomer['id']]['balance'], 2);
			$this->assertEquals($max, WalletUi::getCreditCollectionMax($data->cCustomer[$eCustomer['id']]), 'le plafond du rang n\'est pas ce qui reste sous celui de sa cagnotte');
			$this->assertEquals(1, preg_match('/<input(?=[^>]* name="amount\['.$index.'\]")(?=[^>]* max="'.preg_quote((string)$max, '/').'")/', $html), 'le montant du rang n\'est pas borné à ce qui reste sous le plafond de sa cagnotte');
		}

		$this->assertFalse(str_contains($html, 'name="method'), 'le panneau propose un moyen');
		$this->assertEquals(1, preg_match('/<button[^>]* disabled="1"[^>]* type="submit"/', $html), 'le bouton n\'est pas grisé avant toute saisie');

	}

	/**
	 * Le décor du crédit, et Basile qui souscrit au même contrat, sa cagnotte ouverte à zéro par sa
	 * signature. Rend le rattachement, les fiches d'Agathe et de Basile chez le producteur, le contrat,
	 * son lieu, et la fiche d'adhérente d'Agathe.
	 */
	private function creditCollectionScene(): array {

		[$eProducer, $eCustomerAgathe, $eCustomerMember, $eContract, $ePoint, $eStructureAmap, $eProduct, $cDistribution] = $this->creditScene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Basile'), $eProduct, $ePoint, $cDistribution);

		// La fiche est une ligne du producteur, qui la lit
		$eCustomerBasile = $this->inStructure($this->structureProducerOf($eSubscription), fn() => Subscription::model()
			->select(['customerProducer' => \selling\Customer::getSelection()])
			->whereId($eSubscription)
			->get()['customerProducer']);

		return [$eProducer, $eCustomerAgathe, $eCustomerBasile, $eContract, $ePoint, $eCustomerMember];

	}

	/**
	 * Le contrat réglé par la cagnotte, et la souscription signée d'Agathe. Rend le rattachement, la
	 * fiche d'Agathe chez le producteur, qui porte la cagnotte, sa fiche d'adhérente de l'AMAP, le
	 * contrat et son lieu, puis l'AMAP, le produit et les distributions, que Basile engage aussi.
	 */
	private function creditScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContract['paymentMode'] = Contract::WALLET;

		// Sans `build()`, qui ne vérifierait ici que l'appartenance de la valeur à son enum : le décor
		// veut un contrat réglé par la cagnotte, que `PaymentModeTest` éprouve par sa route.
		ContractLib::update($eContract, ['paymentMode']);

		$eCustomerMember = $this->customer($eStructureAmap, 'Agathe');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomerMember, $eProduct, $ePoint, $cDistribution);

		$eCustomer = Subscription::model()
			->select(['customerProducer'])
			->whereId($eSubscription)
			->get()['customerProducer'];

		return [$this->producer($eContract), $eCustomer, $eCustomerMember, $eContract, $ePoint, $eStructureAmap, $eProduct, $cDistribution];

	}

	/** Le tableau Cagnotte tel que la page Cagnottes du bureau le rend. */
	private function dueHtml(Producer $eProducer): string {

		WalletLib::fillByProducer($eProducer);

		return new WalletUi()->getModeTable($eProducer, SubscriptionPaymentLib::getModesByProducer($eProducer, TRUE)['wallet']['groups'], TRUE);

	}

	/** Ce que poste le panneau, un chèque reçu hier. */
	private function creditInput(Producer $eProducer, \selling\Customer $eCustomer, string $amount): array {

		return [
			'id' => $eProducer['id'],
			'customer' => $eCustomer['id'],
			'amount' => $amount,
			'description' => 'zzTest Crédit Agricole, 4401',
			'paidAt' => $this->day(-1)
		];

	}

	/**
	 * Ce que poste « Créditer des cagnottes », un rang par fiche dans l'ordre donné, chacun
	 * `[fiche, montant, banque]`, et un chèque reçu hier sauf autre date.
	 */
	private function collectionInput(Producer $eProducer, array $rows, ?string $paidAt = NULL): array {

		$input = [
			'id' => $eProducer['id'],
			'paidAt' => $paidAt ?? $this->day(-1),
			'customer' => [],
			'amount' => [],
			'description' => []
		];

		foreach(array_values($rows) as $index => [$eCustomer, $amount, $description]) {
			$input['customer'][$index] = (string)$eCustomer['id'];
			$input['amount'][$index] = $amount;
			$input['description'][$index] = $description;
		}

		return $input;

	}

	/** La dernière ligne de crédit de la cagnotte, vide quand rien ne l'a créditée. */
	private function lastLine(\selling\Customer $eCustomer): \payment\Wallet {

		return \payment\Wallet::model()
			->select([
				'source', 'amount', 'description', 'createdBy',
				'payment' => ['paidAt', 'method' => ['fqn']]
			])
			->whereCustomer($eCustomer)
			->whereSource(\payment\Wallet::IN_PAYMENT)
			->sort(['id' => SORT_DESC])
			->get();

	}

	/** Le solde d'une fiche de cagnotte du producteur `structureFirst`, lu sous ce producteur. */
	private function balance(\selling\Customer $eCustomer): float {
		return round($this->inStructure($this->getStructure($this->structureFirst), fn() => \selling\CustomerLib::getById($eCustomer['id']))['wallet'] ?? 0.0, 2);
	}

}
?>
