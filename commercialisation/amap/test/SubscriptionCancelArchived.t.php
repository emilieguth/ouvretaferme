<?php
namespace amap;

/**
 * La résiliation d'une souscription par le producteur d'un rattachement retiré, depuis l'espace de sa
 * structure (`/ferme/<producteur>/amap/<rattachement>/souscriptions/<id>`).
 *
 * Ce qui s'y prouve :
 * 1. une fois la souscription résiliée, un rattachement retiré qui ne doit plus rien sort de l'espace
 *    du producteur (`ProducerLib::getByProducer()`) : le geste ne recharge pas la fiche, qui rendrait
 *    404, il mène à la liste des AMAP du producteur ;
 * 2. un rattachement actif recharge toujours la fiche ;
 * 3. un panneau périmé suit la même règle ;
 * 4. le panneau de résiliation ne propose aucune date d'avance : choisir « Aucune distribution »
 *    libère l'AMAP, laisser la fin de la souscription ne retire rien, et un envoi sans date est refusé.
 *
 * Décor : `BalanceFixtureTest`.
 *
 * Lancement : dev/test package=amap file=SubscriptionCancelArchived
 */
class SubscriptionCancelArchivedTest extends BalanceFixtureTest {

	public function testCancelOfARetiredProducerLeavesTheSubscriptionPage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->closeScene('Camille');

		ProducerLib::archive($this->producer($eContract));

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		$this->connect($this->userProducer);

		$eStructureProducer = $eSubscriptionRead['contract']['producer']['producer'];

		$outcome = $this->redirection('amap/subscription:doCancel', [
			'id' => $eSubscription['id'],
			'endAt' => $eSubscriptionRead->getEndAtEmpty(),
			'canceledReason' => 'zzTest retiré',
			'canceledBy' => Subscription::PRODUCER
		]);

		$this->assertEquals(Subscription::CANCELED, SubscriptionLib::getById($eSubscription['id'], ['status'])['status'], 'témoin : la souscription n\'est pas résiliée');
		$this->assertFalse(ProducerLib::getByProducer($eStructureProducer)->offsetExists($eContract['producer']['id']), 'témoin : le rattachement retiré reste dans l\'espace du producteur');
		$this->assertEquals(ListUi::url($eStructureProducer).'?success='.urlencode('amap\Subscription::canceled'), $outcome, 'la résiliation recharge une fiche que le producteur ne lit plus');

	}

	public function testCancelOfAnActiveProducerReloadsTheSubscriptionPage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->closeScene('Camille');

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doCancel', [
				'id' => $eSubscription['id'],
				'endAt' => $eSubscriptionRead->getEndAtEmpty(),
				'canceledReason' => 'zzTest actif',
				'canceledBy' => Subscription::PRODUCER
			]),
			'la résiliation d\'un rattachement actif ne recharge pas la fiche'
		);

	}

	public function testAStalePanelOfARetiredProducerLeavesTheSubscriptionPage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->closeScene('Camille');

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		$this->connect($this->userProducer);

		SubscriptionLib::cancel($eSubscriptionRead, ['endAt' => $eSubscriptionRead->getEndAtEmpty(), 'canceledReason' => 'zzTest double', 'canceledBy' => Subscription::PRODUCER]);

		ProducerLib::archive($this->producer($eContract));

		$this->assertEquals(
			ListUi::url($eSubscriptionRead['contract']['producer']['producer']),
			$this->redirection('amap/subscription:cancel', ['id' => $eSubscription['id']], 'GET'),
			'le panneau d\'une souscription déjà résiliée mène à une fiche que le producteur ne lit plus'
		);

	}

	public function testACancelWithoutADateIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->closeScene('Camille');

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::endAt.check'],
			$this->executePage('amap/subscription:doCancel', ['id' => $eSubscription['id'], 'endAt' => '', 'canceledReason' => 'zzTest sans date', 'canceledBy' => Subscription::PRODUCER]),
			'une résiliation sans date est acceptée'
		);

		$this->assertEquals(Subscription::SIGNED, SubscriptionLib::getById($eSubscription['id'], ['status'])['status'], 'une résiliation sans date écrit');

	}

	public function testThePanelProposesNoDateInAdvance(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->closeScene('Camille');

		$this->connect($this->userProducer);

		$action = $this->executePageAction('amap/subscription:cancel', ['id' => $eSubscription['id']], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('la résiliation ne se prépare pas : '.($action === NULL ? 'aucune action' : get_class($action)));
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertTrue($data->cDistribution->notEmpty(), 'témoin : le sélecteur ne propose aucune date');

		// Le contrat que l'œil ne lit pas d'un coup : l'unique option cochée est le choix vide.
		$body = new SubscriptionUi()->cancel($data->e, $data->cDistribution)->body;

		preg_match_all('/<option value="([^"]*)"[^>]*selected/', $body, $matches);

		$this->assertEquals([''], $matches[1], 'le panneau de résiliation coche une date avant le choix du producteur');

	}

}
?>
