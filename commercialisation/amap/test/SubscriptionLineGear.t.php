<?php
namespace amap;

/**
 * Les gestes de chaque rangée de la liste des adhérents d'un contrat : sa roue au bureau, son plateau
 * du glissé au téléphone.
 *
 * Ce qui s'y prouve, sur ce que la page du contrat prépare, côté producteur puis côté bureau :
 * 1. un brouillon propose le changement de produit, la signature et, au producteur seul, la
 *    suppression ;
 * 2. une signée propose le changement de produit tant qu'aucune de ses dates n'est livrée, et plus
 *    après : la roue commence alors par le changement de règlement, comme celle de la fiche ;
 * 3. le compte des livrées que la page pose sur chaque rangée est celui de la fiche ;
 * 4. une résiliée ne propose plus aucun geste qui l'écrit ;
 * 5. le plateau garde trois gestes au plus, choisis par leur priorité et rendus dans l'ordre de la roue ;
 * 6. sur une signée livrée, la roue et le plateau commencent par le règlement et finissent par la
 *    résiliation, l'absence entre les deux là où elle est ouverte (au producteur du décor, pas à son
 *    bureau) ; avant la première livraison, le produit reste en tête.
 *
 * Décor : `SubscriptionFixtureTest`, une saison de quatre semaines tenue par le producteur et le
 * contrat ouvert qui la couvre. Le bureau est `USER`, propriétaire de l'AMAP du décor, qui ne gère
 * pas la structure productrice.
 *
 * Lancement : dev/test package=amap file=SubscriptionLineGear
 */
class SubscriptionLineGearTest extends SubscriptionFixtureTest {

	public function testADraftOffersProductSignatureAndDeletionToTheProducerOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution->getIds()));

		$this->connect($this->userProducer);

		$this->assertEquals(
			['product', 'payment', 'second', 'sign', 'delete'],
			array_keys($this->gestures($eContract, $eSubscription, Subscription::PRODUCER)),
			'les gestes d\'un brouillon chez le producteur ne sont plus ceux de la fiche'
		);

		$this->connect(self::USER);

		$this->assertEquals(
			['product', 'payment', 'sign'],
			array_keys($this->gestures($eContract, $eSubscription, Subscription::AMAP)),
			'le bureau ne reçoit plus les gestes d\'un brouillon que ses droits lui ouvrent, ou reçoit la suppression du producteur'
		);

	}

	public function testTheProductChangeStopsAtTheFirstDelivery(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bérénice'), $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userProducer);

		$this->assertEquals(
			['product', 'payment', 'second', 'absence', 'engagement', 'cancel'],
			array_keys($this->gestures($eContract, $eSubscription, Subscription::PRODUCER)),
			'une signée sans date livrée ne propose plus le changement de produit, ou propose un geste de brouillon'
		);

		$this->connect(self::USER);

		$this->backdate($this->nth($cDistribution, 0), 7);

		$this->connect($this->userProducer);

		$eSubscriptionRead = $this->readContract($eContract)['cSubscription'][$eSubscription['id']];

		$this->assertEquals(
			[1, 1],
			[$eSubscriptionRead['delivered'], $this->recordDelivered($eContract, $eSubscription)],
			'la liste ne compte plus une livrée, ou plus comme la fiche'
		);

		$this->assertEquals(
			['payment', 'second', 'absence', 'engagement', 'cancel'],
			array_keys(SubscriptionUi::getLineGestures($eSubscriptionRead, Subscription::PRODUCER)),
			'une signée déjà livrée propose encore le changement de produit'
		);

		$this->connect(self::USER);

		$this->assertEquals(
			['payment', 'engagement', 'cancel'],
			array_keys($this->gestures($eContract, $eSubscription, Subscription::AMAP)),
			'le bureau ne reçoit plus les gestes d\'une signée livrée que ses droits lui ouvrent'
		);

	}

	public function testACanceledSubscriptionOffersNoWritingGesture(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Clémence'), $eProduct, $ePoint, $cDistribution);

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()), [
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, 1)),
			'canceledReason' => 'zzTest déménagement'
		]);

		$this->connect($this->userProducer);

		$this->assertEquals(
			['engagement'],
			array_keys($this->gestures($eContract, $eSubscription, Subscription::PRODUCER)),
			'une résiliée propose un geste qui l\'écrit'
		);

	}

	/**
	 * Un membre du bureau qui partage lui-même un panier du contrat lit sa rangée, chez un producteur
	 * qui laisse les adhérents poser leurs absences : la roue pèse l'absence par ses jeudis à venir,
	 * donc par le mode de retrait du partage, que la page doit lire.
	 */
	public function testABureauMemberSharingABasketReadsHisOwnRow(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Delphine'), $eProduct, $ePoint, $cDistribution);
		$eCustomerSecond = $this->customer($eStructureAmap, 'zzBureau', $this->getUser(self::USER));

		Producer::model()->update($this->producer($eContract), ['absenceBy' => new \Set(Producer::CUSTOMER)]);

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscription['id'], 'customerSecond' => $eCustomerSecond['id'], 'secondPickup' => Subscription::EITHER]),
			'témoin : le producteur ne désigne pas le second adhérent'
		);

		$this->connect(self::USER);

		$this->assertEquals(
			['product', 'payment', 'absence', 'engagement', 'cancel'],
			array_keys($this->gestures($eContract, $eSubscription, Subscription::AMAP)),
			'le bureau qui partage le panier ne lit plus l\'absence sur sa rangée'
		);

	}

	public function testTheSwipeKeepsThreeGesturesInTheGearOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$gesture = ['', 'href="/zz"'];

		// Producteur, brouillon : la signature et la suppression passent devant le règlement.
		$this->assertEquals(
			['product', 'sign', 'delete'],
			$this->swipe(['product' => $gesture, 'payment' => $gesture, 'second' => $gesture, 'sign' => $gesture, 'delete' => $gesture]),
			'le plateau d\'un brouillon ne garde plus le produit, la signature et la suppression'
		);

		// Producteur, signée livrée : le règlement en tête, puis l'absence et la résiliation.
		$this->assertEquals(
			['payment', 'absence', 'cancel'],
			$this->swipe(['payment' => $gesture, 'second' => $gesture, 'absence' => $gesture, 'engagement' => $gesture, 'cancel' => $gesture]),
			'le plateau d\'une signée livrée ne commence plus par le règlement, suivi de l\'absence et de la résiliation'
		);

		// Bureau, signée livrée : sans absence, le règlement et la résiliation.
		$this->assertEquals(
			['payment', 'cancel'],
			$this->swipe(['payment' => $gesture, 'engagement' => $gesture, 'cancel' => $gesture]),
			'le plateau d\'une signée livrée sans absence ne garde plus le règlement et la résiliation'
		);

		// Signée sans livraison : trois au plus, dans l'ordre de la roue.
		$this->assertEquals(
			['product', 'absence', 'cancel'],
			$this->swipe(['product' => $gesture, 'payment' => $gesture, 'second' => $gesture, 'absence' => $gesture, 'engagement' => $gesture, 'cancel' => $gesture]),
			'le plateau dépasse trois gestes ou quitte l\'ordre de la roue'
		);

	}

	public function testADeliveredSubscriptionStartsWithThePayment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Eugénie'), $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userProducer);

		$gestures = $this->gestures($eContract, $eSubscription, Subscription::PRODUCER);

		$this->assertEquals(
			[['product', 'payment', 'second', 'absence', 'engagement', 'cancel'], ['product', 'absence', 'cancel']],
			[array_keys($gestures), $this->swipe($gestures)],
			'avant la première livraison, le producteur ne lit plus le produit en tête, puis l\'absence et la résiliation'
		);

		$this->connect(self::USER);

		$gestures = $this->gestures($eContract, $eSubscription, Subscription::AMAP);

		$this->assertEquals(
			[['product', 'payment', 'engagement', 'cancel'], ['product', 'payment', 'cancel']],
			[array_keys($gestures), $this->swipe($gestures)],
			'avant la première livraison, le bureau ne lit plus le produit en tête de la roue et du plateau'
		);

		$this->backdate($this->nth($cDistribution, 0), 7);

		$this->connect($this->userProducer);

		$gestures = $this->gestures($eContract, $eSubscription, Subscription::PRODUCER);

		$this->assertEquals(
			[['payment', 'second', 'absence', 'engagement', 'cancel'], ['payment', 'absence', 'cancel']],
			[array_keys($gestures), $this->swipe($gestures)],
			'après la première livraison, le producteur ne lit plus le règlement en tête, puis l\'absence et la résiliation'
		);

		$this->connect(self::USER);

		$gestures = $this->gestures($eContract, $eSubscription, Subscription::AMAP);

		$this->assertEquals(
			[['payment', 'engagement', 'cancel'], ['payment', 'cancel']],
			[array_keys($gestures), $this->swipe($gestures)],
			'après la première livraison, le bureau ne lit plus le règlement en tête, puis la résiliation'
		);

	}

	/** Les gestes que le plateau garde, dans l'ordre de la roue où il les rend. */
	private function swipe(array $gestures): array {
		return array_values(array_intersect(array_keys($gestures), SubscriptionUi::getLineSwipeGestures($gestures)));
	}

	/** Les gestes de la rangée de la souscription, sur la page du contrat du côté passé. */
	private function gestures(Contract $eContract, Subscription $eSubscription, string $side): array {

		$eContractRead = $this->readContract($eContract, $side);

		$this->assertTrue($eContractRead['cSubscription']->offsetExists($eSubscription['id']), 'témoin : la page ne liste pas la souscription');

		return SubscriptionUi::getLineGestures($eContractRead['cSubscription'][$eSubscription['id']], $side);

	}

	/** Le contrat que la page prépare pour son onglet d'entrée, chez le producteur ou chez le bureau. */
	private function readContract(Contract $eContract, string $side = Subscription::PRODUCER): Contract {

		$path = match($side) {
			Subscription::PRODUCER => 'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'],
			Subscription::AMAP => 'ferme/'.$this->amap.'/producteurs/'.$eContract['producer']['id'].'/contrats/'.$eContract['id']
		};

		return $this->viewData($path)->eContract;

	}

	/** Le compte des livrées que la fiche du producteur lit pour la même souscription. */
	private function recordDelivered(Contract $eContract, Subscription $eSubscription): int {

		$action = $this->executePageAction('ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/souscriptions/'.$eSubscription['id'], [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->countsByDeliveryDate['delivered'];

	}

}
?>
