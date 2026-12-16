<?php
namespace amap;

/**
 * Où mène la signature quand l'adresse qui l'a ouverte se ferme : la page entière et la souscription
 * qui n'est plus un brouillon.
 *
 * Ce qui s'y prouve :
 * 1. la page entière poste l'origine de l'écran qui a ouvert la signature, et `doSign` mène à la fiche
 *    qu'elle nomme avec le succès, au lieu de recharger une adresse que la signature vient de fermer ;
 * 2. une voix qui n'est pas adhérente du collectif, sur une adresse sans origine, finit sur une
 *    réponse sans erreur, la signature écrite ;
 * 3. un client posté que la souscription ne nomme pas mène à la fiche collective ;
 * 4. la lecture `sign` d'une souscription signée mène à sa fiche, sans message, délai passé compris,
 *    et ne pose l'origine dans le formulaire qu'en page entière ;
 * 5. `doSign` sur une signée rend la raison, délai passé compris, et n'écrit rien ;
 * 6. témoins : l'inscription mène à la même fiche qu'avant que la signature partage son choix
 *    d'adresse (`$getUrlByOrigin`, `page/subscription.p.php`).
 *
 * Les adresses attendues s'écrivent à la main, et non par les `SubscriptionUi::url*()` que la page
 * appelle : un test qui reprend la fonction qu'il juge reste vert quand elle change.
 *
 * Décor : `SubscriptionFixtureTest`. `self::USER` tient le bureau, `userProducer` la structure
 * productrice, `userEmployee` l'adhérente Lison.
 *
 * Lancement : dev/test package=amap file=SubscriptionSignClosed
 */
class SubscriptionSignClosedTest extends SubscriptionFixtureTest {

	public function testTheSignatureLandsOnTheRecordItsOriginNames(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomerLison] = $this->signScene();

		$eSubscriptionLison = $this->draft($eStructureAmap, $eContract, $eCustomerLison, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionContract = $this->draft($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Mona'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionCollective = $this->draft($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Nils'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionCustomer = $this->draft($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Oscar'), $eProduct, $ePoint, $cDistribution);

		$success = urlencode('amap\Subscription::signed');

		// Le cas qui a ouvert le lot : l'adhérente en page entière, qui n'a pas d'autre fiche que la sienne.
		$this->connect($this->userEmployee);

		$this->assertEquals(
			'/amap/'.$this->amap.'/souscriptions/'.$eSubscriptionLison['id'].'?success='.$success,
			$this->redirection('amap/subscription:doSign', ['id' => $eSubscriptionLison['id'], 'origin' => 'subscription'] + $this->consent()),
			'l\'adhérente qui signe en page entière n\'arrive pas sur sa fiche avec le succès'
		);

		$this->connect($this->userProducer);

		$this->assertEquals(
			'/ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/souscriptions/'.$eSubscriptionContract['id'].'?success='.$success,
			$this->redirection('amap/subscription:doSign', ['id' => $eSubscriptionContract['id'], 'origin' => 'contract'] + $this->consent()),
			'le producteur qui signe en page entière n\'arrive pas sur sa fiche avec le succès'
		);

		$this->connect(self::USER);

		$this->assertEquals(
			ProducerUi::urlSheet($eContract['producer']).'/souscriptions/'.$eSubscriptionCollective['id'].'?success='.$success,
			$this->redirection('amap/subscription:doSign', ['id' => $eSubscriptionCollective['id'], 'origin' => 'collective'] + $this->consent()),
			'le bureau qui signe en page entière n\'arrive pas sur la fiche collective avec le succès'
		);

		$this->assertEquals(
			ProducerUi::urlSheet($eContract['producer']).'/souscriptions/'.$eSubscriptionCustomer['id'].'?origin=customer&customer='.$eSubscriptionCustomer['customer']['id'].'&success='.$success,
			$this->redirection('amap/subscription:doSign', ['id' => $eSubscriptionCustomer['id'], 'origin' => 'customer', 'customer' => $eSubscriptionCustomer['customer']['id']] + $this->consent()),
			'le bureau parti de la fiche d\'un adhérent n\'y revient pas avec le succès'
		);

		$this->assertEquals(
			[Subscription::SIGNED, Subscription::SIGNED, Subscription::SIGNED, Subscription::SIGNED],
			[
				$this->status($eSubscriptionLison),
				$this->status($eSubscriptionContract),
				$this->status($eSubscriptionCollective),
				$this->status($eSubscriptionCustomer)
			],
			'une signature en page entière n\'est pas écrite'
		);

	}

	/**
	 * La faiblesse acceptée : une adresse sans origine mène à la fiche de l'adhérente, que la page entière
	 * de qui n'est pas adhérent renvoie à l'accueil du collectif. La signature est écrite, et chaque
	 * redirection est suivie jusqu'à une réponse qui n'en est pas une.
	 */
	public function testANonMemberWithoutOriginEndsOnAnAnswer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->signScene();

		$voices = [
			'le producteur' => $this->userProducer,
			'le bureau' => self::USER
		];

		foreach($voices as $voice => $user) {

			$this->assertTrue(\selling\CustomerLib::getByUserAndStructure($this->getUser($user), $eStructureAmap)->empty(), 'témoin : '.$voice.' est adhérent du collectif');

			$eSubscription = $this->draft($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Paule '.$user), $eProduct, $ePoint, $cDistribution);

			$this->connect($user);

			$url = $this->redirection('amap/subscription:doSign', ['id' => $eSubscription['id'], 'origin' => 'subscription'] + $this->consent());

			$this->assertEquals(
				'/amap/'.$this->amap.'/souscriptions/'.$eSubscription['id'].'?success='.urlencode('amap\Subscription::signed'),
				$url,
				$voice.' qui signe sur une adresse sans origine n\'arrive pas sur la fiche de l\'adhérente'
			);

			// Sans redirection, il n'y a pas d'adresse à suivre : l'assertion ci-dessus a déjà rougi.
			if(is_string($url)) {

				$url = $this->redirection(ltrim(parse_url($url, PHP_URL_PATH), '/'), [], 'GET');

				$this->assertEquals('/amap/'.$this->amap, $url, 'la fiche de l\'adhérente ne renvoie pas '.$voice.' à l\'accueil du collectif');

				$answer = is_string($url) ? $this->follow($url) : $url;

				$this->assertTrue(
					is_array($answer) and is_a($answer[0], \NotAction::class, TRUE) === FALSE,
					$voice.' finit sur une erreur après l\'accueil du collectif : '.json_encode($answer)
				);

			}

			$this->assertEquals([Subscription::SIGNED, TRUE, 1], $this->written($eSubscription), 'la signature de '.$voice.' n\'est pas écrite');

		}

	}

	/** La comparaison se fait sur la souscription lue : un adhérent d'une autre souscription ne nomme pas de fiche. */
	public function testAForeignCustomerLandsOnTheCollectiveRecord(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->signScene();

		$eSubscription = $this->draft($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Quentin'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionOther = $this->draft($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Rose'), $eProduct, $ePoint, $cDistribution);

		$this->connect(self::USER);

		$this->assertEquals(
			ProducerUi::urlSheet($eContract['producer']).'/souscriptions/'.$eSubscription['id'].'?success='.urlencode('amap\Subscription::signed'),
			$this->redirection('amap/subscription:doSign', ['id' => $eSubscription['id'], 'origin' => 'customer', 'customer' => $eSubscriptionOther['customer']['id']] + $this->consent()),
			'un client posté que la souscription ne nomme pas mène ailleurs que sur la fiche collective'
		);

		$this->assertEquals(Subscription::SIGNED, $this->status($eSubscription), 'la signature avec un client posté étranger n\'est pas écrite');

	}

	public function testASignedSubscriptionOpensItsRecord(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomerLison] = $this->signScene();

		$eSubscriptionLison = $this->draft($eStructureAmap, $eContract, $eCustomerLison, $eProduct, $ePoint, $cDistribution);
		$eSubscription = $this->draft($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Sacha'), $eProduct, $ePoint, $cDistribution);

		$urlLison = '/amap/'.$this->amap.'/souscriptions/'.$eSubscriptionLison['id'];
		$urlContract = '/ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/souscriptions/'.$eSubscription['id'];

		// L'origine ne se pose dans le formulaire qu'en page entière : le panneau rend l'écran dessous,
		// qui garde la sienne.
		$this->connect($this->userEmployee);

		$this->assertEquals('subscription', $this->signOrigin($eSubscriptionLison, []), 'la page entière de l\'adhérente ne nomme pas sa fiche');
		$this->assertEquals(NULL, $this->signOrigin($eSubscriptionLison, [], 'ajax'), 'le panneau de l\'adhérente poste une origine');

		$this->connect($this->userProducer);

		$this->assertEquals('contract', $this->signOrigin($eSubscription, ['origin' => 'contract']), 'la page entière du producteur ne garde pas l\'origine de son lien');
		$this->assertEquals(NULL, $this->signOrigin($eSubscription, ['origin' => 'contract'], 'ajax'), 'le panneau du producteur poste une origine');

		$this->connect($this->userEmployee);
		SubscriptionLib::sign($eSubscriptionLison, $this->consent());

		$this->connect($this->userProducer);
		SubscriptionLib::sign($eSubscription, $this->consent());

		$this->connect($this->userEmployee);
		$this->assertEquals($urlLison, $this->redirection('amap/subscription:sign', ['id' => $eSubscriptionLison['id']], 'GET'), 'la signature d\'une signée ne mène pas l\'adhérente à sa fiche');

		$this->connect($this->userProducer);
		$this->assertEquals($urlContract, $this->redirection('amap/subscription:sign', ['id' => $eSubscription['id'], 'origin' => 'contract'], 'GET'), 'la signature d\'une signée ne mène pas le producteur à sa fiche');

		// Délai passé, `canSign()` se ferme : la signée mène encore à sa fiche, et non à un refus.
		$this->closeSubscriptions($eContract);

		$this->connect($this->userEmployee);
		$this->assertEquals($urlLison, $this->redirection('amap/subscription:sign', ['id' => $eSubscriptionLison['id']], 'GET'), 'délai passé, la signature d\'une signée ne mène pas l\'adhérente à sa fiche');

		$this->connect($this->userProducer);
		$this->assertEquals($urlContract, $this->redirection('amap/subscription:sign', ['id' => $eSubscription['id'], 'origin' => 'contract'], 'GET'), 'délai passé, la signature d\'une signée ne mène pas le producteur à sa fiche');

	}

	public function testASecondSignatureIsRefusedWithItsReason(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomerLison] = $this->signScene();

		$eSubscription = $this->draft($eStructureAmap, $eContract, $eCustomerLison, $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userEmployee);
		SubscriptionLib::sign($eSubscription, $this->consent());

		$written = $this->written($eSubscription);
		$signedAt = Subscription::model()->whereId($eSubscription['id'])->getValue('signedAt');

		$this->assertEquals(
			[\FailAction::class, 'Subscription::status.signed'],
			$this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id'], 'origin' => 'subscription'] + $this->consent()),
			'une seconde signature ne dit pas que la souscription est déjà signée'
		);

		$this->closeSubscriptions($eContract);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::status.signed'],
			$this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']] + $this->consent()),
			'délai passé, une seconde signature ne dit pas que la souscription est déjà signée'
		);

		$this->assertEquals($written, $this->written($eSubscription), 'une seconde signature écrit en base');
		$this->assertEquals($signedAt, Subscription::model()->whereId($eSubscription['id'])->getValue('signedAt'), 'une seconde signature change la date de signature');

	}

	/**
	 * Témoins : verts avant et après que l'inscription partage son choix d'adresse avec la signature.
	 * Le côté collectif ouvert seul l'est déjà par `SubscriptionEnroll.t.php`, la fiche de l'adhérente
	 * par `SubscriptionPage.t.php`.
	 */
	public function testTheEnrollmentArrivalStaysTheSame(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->signScene();

		$success = urlencode('amap\Subscription::created');

		$eCustomerContract = $this->customer($eStructureAmap, 'Tom');

		$this->connect($this->userProducer);

		$url = $this->redirection('amap/subscription:doCreate', $this->post($eContract, $eCustomerContract, $eProduct, $ePoint, $cDistribution->getIds()) + ['origin' => 'contract']);

		$this->assertEquals(
			'/ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/souscriptions/'.$this->created($eContract, $eCustomerContract).'?success='.$success,
			$url,
			'l\'inscription depuis la fiche du contrat renvoie ailleurs que sur la fiche du producteur'
		);

		$eCustomerCustomer = $this->customer($eStructureAmap, 'Ugo');

		$this->connect(self::USER);

		$url = $this->redirection('amap/subscription:doCreate', $this->post($eContract, $eCustomerCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + ['origin' => 'customer']);

		$this->assertEquals(
			ProducerUi::urlSheet($eContract['producer']).'/souscriptions/'.$this->created($eContract, $eCustomerCustomer).'?origin=customer&customer='.$eCustomerCustomer['id'].'&success='.$success,
			$url,
			'l\'inscription depuis la fiche d\'un adhérent n\'y ramène pas'
		);

	}

	/** La scène du décor, et l'adhérente Lison, dont le compte est `userEmployee`. */
	private function signScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomerLison = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		return [$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomerLison];

	}

	/** Un brouillon posé au nom du producteur, sur toutes les dates. */
	private function draft(\structure\Structure $eStructureAmap, Contract $eContract, \selling\Customer $eCustomer, \product\Product $eProduct, \shop\Point $ePoint, \Collection $cDistribution): Subscription {

		$this->connect($this->userProducer);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		return SubscriptionLib::getById($eSubscription['id']);

	}

	/**
	 * Le lendemain de la clôture des souscriptions, délai de gestion retiré : `canSign()` se ferme
	 * pour chacun (`Subscription::canSubscribe()`).
	 */
	private function closeSubscriptions(Contract $eContract): void {

		$this->tune($eContract, ['subscriptionEndAt' => $this->day(0), 'subscriptionDelay' => NULL]);

		$this->setClock($this->day(1).' 10:00:00');

	}

	/**
	 * L'origine que la lecture `sign` pose pour le formulaire, le mode de requête posé comme le routeur
	 * le pose : `ajax` pour un panneau ouvert par-dessus un écran. Le mode se rend en `finally`, sans
	 * quoi la méthode suivante se croirait dans un panneau. Une lecture qui ne pose pas l'origine rend
	 * « aucune propriété », un échec nommé, et non une clé absente, dont l'exception interromprait le
	 * fichier.
	 */
	private function signOrigin(Subscription $eSubscription, array $get, ?string $requestedWith = NULL): ?string {

		$property = new \ReflectionProperty(\Route::class, 'requestedWith');
		$initial = $property->getValue();

		// Hors ligne de commande, `\main\PageLib::common()` relit dans la session ce que la connexion y
		// pose, comme `UserAvatarTest::executeAvatar()` le prépare.
		if($requestedWith !== NULL) {
			\session\SessionLib::set('userDeletedAt', NULL);
			$property->setValue(NULL, $requestedWith);
		}

		try {
			$action = $this->executePageAction('amap/subscription:sign', ['id' => $eSubscription['id']] + $get, 'GET');
		} finally {
			$property->setValue(NULL, $initial);
		}

		$this->assertTrue($action instanceof \ViewAction, 'la lecture sign d\'un brouillon ne s\'ouvre pas : '.($action === NULL ? 'aucune action' : $action::class));

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return $data->e->offsetExists('origin') ? $data->e['origin'] : 'aucune propriété';

	}

	/** Chaque redirection suivie en GET sur son chemin, jusqu'à une action qui n'en est pas une, cinq au plus. */
	private function follow(string $url): string|array {

		$answer = $url;
		$hops = 0;

		while(is_string($answer) and $hops < 5) {
			$answer = $this->redirection(ltrim(parse_url($answer, PHP_URL_PATH), '/'), [], 'GET');
			$hops++;
		}

		return $answer;

	}

	private function status(Subscription $eSubscription): string {
		return Subscription::model()->whereId($eSubscription['id'])->getValue('status');
	}

	/** Le statut, la présence d'une date de signature et le nombre d'échéances. */
	private function written(Subscription $eSubscription): array {

		$eSubscriptionRead = Subscription::model()
			->select(['status', 'signedAt'])
			->whereId($eSubscription['id'])
			->get();

		return [
			$eSubscriptionRead['status'],
			$eSubscriptionRead['signedAt'] !== NULL,
			SubscriptionPayment::model()->whereSubscription($eSubscription)->count()
		];

	}

	private function created(Contract $eContract, \selling\Customer $eCustomer): int {
		return Subscription::model()->whereContract($eContract)->whereCustomer($eCustomer)->getValue('id');
	}

}
?>
