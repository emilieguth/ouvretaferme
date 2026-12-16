<?php
namespace amap;

/**
 * Où mène le refus d'une demande de l'adhérent quand l'adresse qui l'a ouvert se ferme : la page
 * entière et la demande déjà refusée.
 *
 * Ce qui s'y prouve :
 * 1. la page entière poste l'origine de l'écran du producteur qui a ouvert le refus, sa fiche de la
 *    souscription ou son accueil AMAP, et `doRefuse` y mène avec le succès, en 302 ; une origine
 *    inconnue mène à la fiche de la souscription ; le panneau se recharge comme avant ;
 * 2. la lecture `refuse` d'une demande refusée mène à l'écran d'origine, sans message ;
 * 3. une demande acceptée garde son refus, le refus n'écrivant que le refus.
 *
 * Les adresses attendues s'écrivent à la main : un test qui reprend la fonction qu'il juge reste vert
 * quand elle change.
 *
 * Décor : `SubscriptionFixtureTest`, une saison réglée par la cagnotte, une autre formule, et la
 * souscription d'une adhérente dont le compte est `userEmployee`, qui demande à en changer.
 *
 * Lancement : dev/test package=amap file=SubscriptionRequestRefuseClosed
 */
class SubscriptionRequestRefuseClosedTest extends SubscriptionFixtureTest {

	const FOUND = 'HTTP/1.1 302 Found';

	public function testTheRefusalLandsOnTheScreenItsOriginNames(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription, $eProductOther] = $this->changeScene();

		$success = urlencode('amap\SubscriptionRequest::refused');

		$eSubscriptionRequest = $this->requested($eSubscription, $eProductOther);

		$this->connect($this->userProducer);

		$this->assertEquals('subscription', $this->origin($eSubscriptionRequest, [], 'http'), 'la page entière ne nomme pas la fiche de la souscription par défaut');
		$this->assertEquals('amap', $this->origin($eSubscriptionRequest, ['origin' => 'amap'], 'http'), 'la page entière ne garde pas l\'origine de son lien');
		$this->assertEquals('subscription', $this->origin($eSubscriptionRequest, ['origin' => 'zz'], 'http'), 'la page entière garde une origine inconnue');
		$this->assertEquals(NULL, $this->origin($eSubscriptionRequest, ['origin' => 'amap'], 'ajax'), 'le panneau poste une origine');

		$this->assertEquals(
			[\RedirectAction::class, $this->urlSubscription($eSubscription).'?success='.$success, self::FOUND],
			$this->actionOutcome('amap/subscriptionRequest:doRefuse', ['id' => $eSubscriptionRequest['id'], 'refusedReason' => 'Plus de petits paniers', 'origin' => 'subscription']),
			'le refus en page entière depuis la fiche de la souscription n\'y mène pas avec le succès'
		);

		$this->assertEquals(SubscriptionRequest::REFUSED, $this->status($eSubscriptionRequest), 'le refus en page entière n\'est pas écrit');

		$eSubscriptionRequest = $this->requested($eSubscription, $eProductOther);

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\RedirectAction::class, $this->urlAmap($eSubscription).'?success='.$success, self::FOUND],
			$this->actionOutcome('amap/subscriptionRequest:doRefuse', ['id' => $eSubscriptionRequest['id'], 'refusedReason' => 'Plus de petits paniers', 'origin' => 'amap']),
			'le refus en page entière depuis l\'accueil AMAP du producteur n\'y mène pas avec le succès'
		);

		$eSubscriptionRequest = $this->requested($eSubscription, $eProductOther);

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\RedirectAction::class, $this->urlSubscription($eSubscription).'?success='.$success, self::FOUND],
			$this->actionOutcome('amap/subscriptionRequest:doRefuse', ['id' => $eSubscriptionRequest['id'], 'refusedReason' => 'Plus de petits paniers', 'origin' => 'zz']),
			'une origine inconnue ne mène pas à la fiche de la souscription'
		);

		$eSubscriptionRequest = $this->requested($eSubscription, $eProductOther);

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, 'SubscriptionRequest::refused', NULL],
			$this->actionOutcome('amap/subscriptionRequest:doRefuse', ['id' => $eSubscriptionRequest['id'], 'refusedReason' => 'Plus de petits paniers']),
			'le refus en panneau ne se recharge plus avec son succès'
		);

		$this->assertEquals(SubscriptionRequest::REFUSED, $this->status($eSubscriptionRequest), 'le refus en panneau n\'est pas écrit');

	}

	public function testTheReopenedRefusalLandsOnTheScreenItsOriginNames(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription, $eProductOther] = $this->changeScene();

		$eSubscriptionRequest = $this->requested($eSubscription, $eProductOther);

		$this->connect($this->userProducer);
		$this->executePage('amap/subscriptionRequest:doRefuse', ['id' => $eSubscriptionRequest['id'], 'refusedReason' => 'Plus de petits paniers']);

		$this->assertEquals(
			[\RedirectAction::class, $this->urlSubscription($eSubscription), self::FOUND],
			$this->actionOutcome('amap/subscriptionRequest:refuse', ['id' => $eSubscriptionRequest['id']], 'GET'),
			'la lecture d\'une demande refusée ne mène pas à la fiche de la souscription'
		);

		$this->assertEquals(
			[\RedirectAction::class, $this->urlAmap($eSubscription), self::FOUND],
			$this->actionOutcome('amap/subscriptionRequest:refuse', ['id' => $eSubscriptionRequest['id'], 'origin' => 'amap'], 'GET'),
			'la lecture d\'une demande refusée depuis l\'accueil AMAP n\'y mène pas'
		);

	}

	public function testAnAcceptedRequestKeepsItsRefusal(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription, $eProductOther] = $this->changeScene();

		$eSubscriptionRequest = $this->requested($eSubscription, $eProductOther);

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'témoin : la demande ne s\'accepte pas');

		// Le clic sur « Refuser » d'une page restée ouverte : l'alerte du refus posté, et non une erreur.
		$this->assertEquals(
			[\FailAction::class, 'amap\\SubscriptionRequest::answered', NULL],
			$this->actionOutcome('amap/subscriptionRequest:refuse', ['id' => $eSubscriptionRequest['id'], 'origin' => 'amap'], 'GET'),
			'la lecture d\'une demande acceptée ne dit pas qu\'elle a reçu une réponse'
		);

	}

	/** La saison réglée par la cagnotte, une autre formule à 10 €, et la souscription de l'adhérente. */
	private function changeScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 20, privatePrice: 12.5);

		// Sans `build()`, qui ne vérifierait ici que l'appartenance de la valeur à son enum : le décor
		// veut un état du contrat, pas le formulaire des réglages, comme `SubscriptionRequestTest`.
		$eContract['paymentMode'] = Contract::WALLET;
		ContractLib::update($eContract, ['paymentMode']);

		$eProductOther = $this->formula($eContract, 10.0);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee));

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		return [
			SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()),
			$this->inStructure($eProductOther['structure'], fn() => \product\ProductLib::getById($eProductOther['id']))
		];

	}

	/** La demande que l'adhérente pose depuis sa fiche, sur l'autre formule. */
	private function requested(Subscription $eSubscription, \product\Product $eProduct): SubscriptionRequest {

		$this->connect($this->userEmployee);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionRequest:doCreate', ['subscription' => $eSubscription['id'], 'product' => $eProduct['id']]), 'témoin : la demande de l\'adhérente est refusée');

		return SubscriptionRequestLib::getWaitingBySubscription($eSubscription);

	}

	private function origin(SubscriptionRequest $eSubscriptionRequest, array $get, string $requestedWith): ?string {
		return $this->readOrigin('amap/subscriptionRequest:refuse', ['id' => $eSubscriptionRequest['id']] + $get, $requestedWith, fn(\stdClass $data) => $data->e->offsetExists('origin') ? $data->e['origin'] : 'aucune propriété');
	}

	private function urlAmap(Subscription $eSubscription): string {
		return '/ferme/'.$this->structureFirst.'/amap/'.$eSubscription['contract']['producer']['id'];
	}

	private function urlSubscription(Subscription $eSubscription): string {
		return $this->urlAmap($eSubscription).'/souscriptions/'.$eSubscription['id'];
	}

	private function status(SubscriptionRequest $eSubscriptionRequest): string {
		return SubscriptionRequest::model()->whereId($eSubscriptionRequest['id'])->getValue('status');
	}

}
?>
