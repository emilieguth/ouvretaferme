<?php
namespace amap;

/**
 * Souscrire en un passage (G9-18, majeur 4 du tri) : l'adhérent qui souscrit lui-même crée et signe
 * d'un seul bouton. Une souscription réglée par la cagnotte n'a pas d'échéance : la cagnotte se
 * débite à chaque distribution livrée.
 *
 * Ce qui s'y prouve, par les routes :
 * 1. « Je m'engage » (`doSubscribe`) écrit une souscription signée, sans échéance, et ouvre à zéro
 *    la cagnotte de l'adhérente chez le producteur ;
 * 2. rien n'est écrit sans l'engagement ;
 * 3. les refus que `doSubscribe` partage avec la création n'écrivent rien ;
 * 4. l'écran de souscription porte « Je m'engage » ;
 * 5. l'adhérente qu'un producteur a inscrite signe au panneau, et la signature ne pose aucune
 *    échéance ;
 * 6. une cagnotte déjà ouverte garde son solde et sa seule ligne d'ouverture ; un brouillon, ou un
 *    contrat réglé à la distribution, n'ouvre rien, jusqu'à ce qu'une dérogation fasse régler la
 *    souscription signée par la cagnotte (CAG-01) ;
 * 7. un contrat sans conditions particulières ne demande pas de les accepter, ni à l'écran ni à
 *    l'envoi, et sans charte non plus, l'écran n'a pas de carte d'engagement ; le champ des parts
 *    d'une formule à la pièce part de 1 et compte de 1 en 1 ;
 * 8. une formule à prix négatif ne se souscrit pas seule, et quand le contrat n'offre aucun produit
 *    à prix positif, le refus dit qu'il ne peut pas être souscrit.
 *
 * Décor : `SubscriptionFixtureTest`, l'horloge posée au 01/06/2026 pour une saison de 26 jeudis qui
 * commence en juillet, et une adhérente qui a son compte.
 *
 * Lancement : dev/test package=amap file=SubscriptionSubscribe
 */
class SubscriptionSubscribeTest extends SubscriptionFixtureTest {

	public function testJeMEngageCreatesASignedSubscriptionWithoutInstalments(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->walletScene();

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent()),
			'« Je m\'engage » ne mène pas à la souscription'
		);

		$eSubscription = Subscription::model()
			->select(['id', 'status', 'signedAt'])
			->whereContract($eContract)
			->get();

		$this->assertEquals(Subscription::SIGNED, $eSubscription['status'], 'la souscription en un passage reste un brouillon');
		$this->assertTrue($eSubscription['signedAt'] !== NULL, 'la souscription en un passage n\'a pas de jour de signature');
		$this->assertEquals(0, SubscriptionPaymentLib::getBySubscription($eSubscription)->count(), 'la souscription en cagnotte pose des échéances');

		$this->assertEquals(0.0, $this->wallet($eSubscription), '« Je m\'engage » n\'ouvre pas la cagnotte à zéro');
		$this->assertEquals(1, $this->countOpenings($eSubscription), '« Je m\'engage » n\'écrit pas une ligne d\'ouverture de la cagnotte, et une seule');

	}

	public function testNothingIsWrittenWithoutTheEngagement(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->walletScene();

		$this->tune($eContract, ['conditions' => '<main><p>Paniers retirés avant 19h30</p></main>']);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::acceptConditions.check'],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + ['acceptCharter' => '1']),
			'« Je m\'engage » passe sans les conditions du contrat'
		);

		$this->assertEquals(0, Subscription::model()->whereContract($eContract)->count(), 'un refus a laissé une souscription derrière lui');

	}

	/** Les refus que `doSubscribe` partage avec la création, éprouvés par la route : aucun n'écrit rien. */
	public function testJeMEngageRefusesTheMinimumAFullContractAndAMissingMembership(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->walletScene();

		$this->connect($this->userProducer);
		// Aucune absence : toutes les dates sont dues.
		$this->tune($eContract, ['absencesMax' => 0]);
		$this->connect($this->userMember);

		$kept = $cDistribution->getIds();
		array_pop($kept);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::kept.absencesMax'],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $kept) + $this->consent()),
			'« Je m\'engage » passe sous le minimum du contrat'
		);

		$this->connect($this->userProducer);
		$this->tune($eContract, ['absencesMax' => NULL, 'places' => 1]);
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Odile'), $eProduct, $ePoint, $cDistribution);
		$this->connect($this->userMember);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::contract.full'],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent()),
			'« Je m\'engage » passe sur un contrat complet'
		);

		$this->connect($this->userProducer);
		$this->tune($eContract, ['places' => NULL]);

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = ['membership'];
		ConfigurationLib::update($eConfiguration, ['features']);
		$this->forgetSeed();

		$this->connect($this->userMember);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::customer.membership'],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent()),
			'« Je m\'engage » passe sans l\'adhésion que le collectif exige, ou ajoute au refus de l\'adhésion un refus du contrat, qui a pourtant des places'
		);

		$this->assertEquals(0, Subscription::model()->whereContract($eContract)->whereCustomer($eCustomer)->count(), 'un refus a laissé une souscription derrière lui');

	}

	public function testTheScreenOffersTheEngagement(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract] = $this->walletScene();

		$html = $this->renderView('amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire', 'amap/subscription', '/amap/{id@int}/contrats/{contract@int}/souscrire');

		$this->assertTrue(str_contains($html, 'data-ajax-form="/amap/subscription:doSubscribe"'), 'l\'écran de l\'adhérent ne poste pas l\'engagement');

	}

	public function testTheEnrolledMemberSignsWithoutInstalments(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->walletScene();

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/subscription:doCreate', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + ['origin' => 'contract']),
			'le producteur n\'inscrit pas l\'adhérente'
		);

		$eSubscription = Subscription::model()
			->select(['id', 'status'])
			->whereContract($eContract)
			->get();

		$this->assertEquals(Subscription::DRAFT, $eSubscription['status'], 'l\'inscription par le producteur ne laisse pas un brouillon');
		$this->assertTrue($this->customerProducer($eSubscription)->notEmpty(), 'le brouillon n\'a pas de fiche chez le producteur, sa cagnotte ne se lit pas');
		$this->assertEquals(NULL, $this->wallet($eSubscription), 'un brouillon ouvre la cagnotte');

		$this->connect($this->userMember);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']] + $this->consent()),
			'l\'adhérente ne signe pas'
		);

		$this->assertEquals(0, SubscriptionPaymentLib::getBySubscription($eSubscription)->count(), 'la signature pose des échéances');
		$this->assertEquals(0.0, $this->wallet($eSubscription), 'la signature n\'ouvre pas la cagnotte à zéro');
		$this->assertEquals(1, $this->countOpenings($eSubscription), 'la signature n\'écrit pas une ligne d\'ouverture de la cagnotte, et une seule');

	}

	public function testTheSignatureKeepsAnOpenWallet(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->walletScene();

		$this->connect($this->userProducer);

		$this->executePage('amap/subscription:doCreate', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + ['origin' => 'contract']);

		$eSubscription = Subscription::model()
			->select(['id'])
			->whereContract($eContract)
			->get();

		$customer = $this->customerProducer($eSubscription)['id'];

		// La fiche et sa cagnotte sont des lignes du producteur, qui les lit et les écrit
		$this->inStructure($this->structureProducerOf($eSubscription), function() use($customer) {

			$eCustomerProducer = \selling\CustomerLib::getById($customer);

			// Sans `build()`, qui vérifierait le montant positif et le libellé du formulaire de crédit : le
			// décor veut une cagnotte déjà ouverte et créditée, et le crédit n'est pas ce que ce test éprouve.
			\payment\WalletLib::create(new \payment\Wallet([
				'customer' => $eCustomerProducer,
				'structure' => $eCustomerProducer['structure'],
				'source' => \payment\Wallet::IN_MANUAL,
				'amount' => 40.0,
				'description' => 'zzTest CAG-01',
				'createdAt' => \Clock::datetime()
			]));

		});

		$openings = $this->countOpenings($eSubscription);

		$this->connect($this->userMember);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']] + $this->consent()),
			'l\'adhérente ne signe pas'
		);

		$this->assertEquals(40.0, $this->wallet($eSubscription), 'la signature rouvre une cagnotte déjà créditée');
		$this->assertEquals($openings, $this->countOpenings($eSubscription), 'la signature écrit une seconde ligne d\'ouverture sur une cagnotte déjà ouverte');

	}

	public function testASaleContractOpensNoWalletUntilAWalletDerogation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->walletScene();

		$eContract['paymentMode'] = Contract::SALE;

		// Sans `build()`, qui ne vérifierait que l'appartenance de la valeur à son enum : le décor veut
		// un contrat réglé à la distribution, comme `walletScene()` en veut un réglé par la cagnotte.
		ContractLib::update($eContract, ['paymentMode']);

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent()),
			'« Je m\'engage » ne mène pas à la souscription'
		);

		$eSubscription = Subscription::model()
			->select(['id'])
			->whereContract($eContract)
			->get();

		$this->assertEquals(NULL, $this->wallet($eSubscription), 'un contrat réglé à la distribution ouvre la cagnotte');

		// La dérogation du producteur sur la souscription signée, par sa route.
		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => Contract::WALLET, 'invoicing' => Contract::MONTHLY]),
			'la dérogation en cagnotte est refusée'
		);

		$this->assertEquals(0.0, $this->wallet($eSubscription), 'la dérogation en cagnotte d\'une souscription signée n\'ouvre pas la cagnotte à zéro');
		$this->assertEquals(1, $this->countOpenings($eSubscription), 'la dérogation n\'écrit pas une ligne d\'ouverture de la cagnotte, et une seule');

	}

	/**
	 * Un contrat sans conditions particulières ne demande pas de les accepter : l'écran n'a pas la
	 * case, « Je m'engage » passe sans elle, et la souscription n'affirme pas l'acceptation d'un texte
	 * qui n'existe pas. Avec des conditions, la case revient. Sans conditions ni charte, la carte de
	 * l'engagement ne se rend pas, faute de rien à accepter.
	 */
	public function testWithoutConditionsNoBoxIsAsked(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer] = $this->walletScene();

		$screen = fn() => $this->renderView('amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire', 'amap/subscription', '/amap/{id@int}/contrats/{contract@int}/souscrire');

		$this->assertFalse(str_contains($screen(), 'name="acceptConditions"'), 'l\'écran demande d\'accepter des conditions que le contrat ne porte pas');

		// La formule du décor est à la pièce : le navigateur compte le pas depuis le minimum, qui
		// doit être entier pour que 1 et 2 parts passent.
		preg_match('/<input[^>]*name="number"[^>]*>/', $screen(), $number);

		$this->assertTrue(isset($number[0]) and str_contains($number[0], 'min="1"') and str_contains($number[0], 'step="1"'), 'le champ des parts d\'une formule à la pièce ne permet pas les parts entières');

		$this->tune($eContract, ['conditions' => '<main><p>Paniers retirés avant 19h30</p></main>']);

		$this->assertTrue(str_contains($screen(), 'name="acceptConditions"'), 'l\'écran ne demande pas d\'accepter les conditions du contrat');

		$this->tune($eContract, ['conditions' => NULL]);

		$this->assertTrue(str_contains($screen(), 'name="acceptCharter"'), 'témoin : avec la charte, l\'écran ne demande pas de l\'accepter');

		Configuration::model()
			->whereAmap($eStructureAmap)
			->update(['charter' => NULL, 'charterFile' => NULL]);

		// La marche « Mon engagement » relit la souscription et dit le règlement : elle se rend sans
		// conditions ni charte, mais rien n'y est à accepter.
		$this->assertFalse(str_contains($screen(), 'name="acceptCharter"') or str_contains($screen(), 'name="acceptConditions"'), 'sans conditions ni charte, l\'écran demande encore d\'accepter quelque chose');

		$this->writeCharter($eStructureAmap);

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + ['acceptCharter' => '1']),
			'« Je m\'engage » demande des conditions que le contrat ne porte pas'
		);

		$this->assertFalse((bool)Subscription::model()->select('acceptConditions')->whereContract($eContract)->get()['acceptConditions'], 'la souscription affirme l\'acceptation de conditions que le contrat ne porte pas');

	}

	/**
	 * Une formule à prix négatif, consigne ou remise, ne se souscrit pas seule : la saison et chaque
	 * distribution passeraient sous zéro.
	 */
	public function testANegativeFormulaAloneIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , $ePoint, $cDistribution, $eCustomer] = $this->walletScene();

		$this->connect(self::USER);
		$eProductDeposit = $this->formula($eContract, -1.0);
		$this->connect($this->userMember);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::product.negative'],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomer, $eProductDeposit, $ePoint, $cDistribution->getIds()) + $this->consent()),
			'une formule à prix négatif se souscrit seule'
		);

		$this->assertEquals(0, Subscription::model()->whereContract($eContract)->count(), 'le refus a laissé une souscription derrière lui');

		// La formule du décor passe elle aussi sous zéro, le prix d'une ligne étant courant : le
		// contrat n'offre plus aucun produit, et le refus ne renvoie plus vers un autre.
		\catalog\Offer::model()
			->whereCatalog(ContractProductLib::getByContract($eContract)->first()['catalog'])
			->where('price > 0')
			->update(['price' => -3.0]);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::product.unsubscribable'],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomer, $eProductDeposit, $ePoint, $cDistribution->getIds()) + $this->consent()),
			'le refus d\'un contrat sans aucun produit à prix positif demande encore de choisir un autre produit'
		);

		$this->assertDiffer(NULL, AlertUi::getError('Subscription::product.unsubscribable'), 'le refus d\'un contrat qui ne se souscrit pas part sans un mot');
		$this->assertEquals(0, Subscription::model()->whereContract($eContract)->count(), 'le refus a laissé une souscription derrière lui');

	}

	/** L'adhérente qui a son compte, connectée, dans `walletScene()`. */
	private int $userMember;

	/**
	 * Un contrat réglé par la cagnotte sur une saison de 26 jeudis ; l'adhérente qui souscrit,
	 * connectée.
	 *
	 * @return array la scène et l'adhérente
	 */
	private function walletScene(): array {

		$this->setClock('2026-06-01 10:00:00');

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 26, privatePrice: 12.5);

		$eContract['paymentMode'] = Contract::WALLET;

		// Sans `build()`, qui ne vérifierait ici que l'appartenance de la valeur à son enum : la
		// constante y est, et le décor veut un état du contrat, pas le formulaire des réglages.
		ContractLib::update($eContract, ['paymentMode']);

		$this->tune($eContract, ['subscriptionLate' => Contract::PRORATA]);

		$eUserMember = $this->createMember();
		$this->userMember = $eUserMember['id'];

		$eCustomer = $this->customer($eStructureAmap, 'Nathalie', $eUserMember);

		$this->connect($this->userMember);

		return [$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer];

	}

	/**
	 * Le solde de la cagnotte de l'adhérente chez le producteur, `NULL` tant qu'elle n'est pas ouverte.
	 * La cagnotte est celle de la fiche chez le producteur (`customerProducer`), pas celle de la fiche
	 * au collectif que la souscription désigne.
	 */
	private function wallet(Subscription $eSubscription): ?float {

		return \selling\Customer::model()
			->select('wallet')
			->whereId($this->customerProducer($eSubscription))
			->get()['wallet'];

	}

	private function countOpenings(Subscription $eSubscription): int {

		return \payment\Wallet::model()
			->whereCustomer($this->customerProducer($eSubscription))
			->whereSource(\payment\Wallet::INITIAL)
			->count();

	}

	private function customerProducer(Subscription $eSubscription): \selling\Customer {

		return Subscription::model()
			->select(['customerProducer'])
			->whereId($eSubscription)
			->get()['customerProducer'];

	}

	private function createMember(): \user\User {

		// Construit à la main comme dans `SubscriptionOrderTest::createMember()` : l'inscription
		// construit le compte avec son mot de passe et sa confirmation, que ce compte de décor n'a pas,
		// et il ne se connecte autrement que par `connect()`.
		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Souscriptrice',
			'email' => 'zztest.souscription.adherente@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		\user\UserLib::create($eUser);

		$this->assertTrue($fw->ok(), 'création du compte de l\'adhérente : '.json_encode($fw->get()));

		return $this->getUser($eUser['id']);

	}

}
?>
