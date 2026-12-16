<?php
namespace amap;

/**
 * Le second adhérent quitte le partage d'une souscription par la roue de sa fiche, et le titulaire
 * l'apprend à l'écran, sur la sienne (arbitrage sur G10-11, piste B).
 *
 * Ce qui s'y prouve :
 * 1. la roue du second adhérent lui offre de quitter le partage, avec une confirmation, et ne lui
 *    offre ni l'arrêt ni l'invitation, qui sont au titulaire ;
 * 2. le départ rend la souscription au seul titulaire, garde le nom de celui qui part et le jour, et
 *    le renvoie à ses contrats, où le succès se dit ; il ne lit plus la souscription ;
 * 3. ni le titulaire, ni le bureau, ni le producteur ne quittent le partage à sa place ;
 * 4. la fiche du titulaire annonce le départ avec le nom et le jour, le titulaire ferme l'annonce,
 *    qui ne revient pas, et personne d'autre ne la ferme ;
 * 5. un nouveau second adhérent efface l'annonce du départ du précédent ;
 * 6. une souscription qui ne s'écrit plus, contrat archivé, garde son partage : le départ y est refusé ;
 * 7. l'annonce ne s'adresse qu'au titulaire, y compris sur la fiche de l'adhérent que celui qui est
 *    parti ouvre encore comme producteur.
 *
 * Décor : `SubscriptionFixtureTest`, la souscription d'Agathe, reliée au compte salarié du décor, que
 * Bruno partage, relié au compte du producteur.
 *
 * Lancement : dev/test package=amap file=SubscriptionShareLeave
 */
class SubscriptionShareLeaveTest extends SubscriptionFixtureTest {

	public function testTheSecondMemberLeavesByTheGear(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription, $eCustomerSecond] = $this->shareScene();

		$this->connect($this->userProducer);

		$header = $this->memberPageHeader($eSubscription);

		$this->assertTrue(str_contains($header, '<a data-ajax="/amap/subscription:doLeaveShare" post-id="'.$eSubscription['id'].'" data-confirm="'), 'la roue du second adhérent ne lui offre pas de quitter le partage, ou sans confirmation');
		$this->assertFalse(str_contains($header, SubscriptionRequestUi::urlStop($eSubscription)), 'la roue du second adhérent offre l\'arrêt');
		$this->assertFalse($this->memberInviteOffered($eSubscription), 'la fiche du second adhérent offre d\'inviter');

		$this->setClock($this->day(3).' 10:00:00');

		$action = $this->executePageAction('amap/subscription:doLeaveShare', ['id' => $eSubscription['id']]);

		$this->assertEquals(\RedirectAction::class, get_class($action), 'le départ du second adhérent est refusé');
		$this->assertEquals(
			SubscriptionUi::urlContracts($eStructureAmap, 'amap\\Subscription::shareLeft'),
			new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action),
			'le départ ne renvoie pas le second adhérent à ses contrats, avec son succès'
		);

		$eSubscriptionRead = $this->read($eSubscription);

		$this->assertEquals(
			[TRUE, NULL, NULL, NULL, $eCustomerSecond->getName(), \Clock::date()],
			[$eSubscriptionRead['customerSecond']->empty(), $eSubscriptionRead['secondPickup'], $eSubscriptionRead['secondPayment'], $eSubscriptionRead['secondFrom'], $eSubscriptionRead['secondLeftName'], $eSubscriptionRead['secondLeftAt']],
			'le départ ne rend pas la souscription au seul titulaire, ou ne garde pas le nom et le jour'
		);
		$this->assertEquals(Subscription::SIGNED, $eSubscriptionRead['status'], 'le départ du second adhérent touche à l\'état de la souscription');

		// Bruno est aussi le producteur du contrat : il la lit encore à ce titre, plus comme adhérent.
		$this->assertFalse($eSubscriptionRead['customer']->canPublic(), 'témoin : le second adhérent est le titulaire');
		$this->assertEquals([\NotAllowedAction::class, 'canLeaveShare'], $this->executePage('amap/subscription:doLeaveShare', ['id' => $eSubscription['id']]), 'le départ se rejoue');

	}

	public function testOnlyTheSecondMemberLeaves(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription, $eCustomerSecond] = $this->shareScene();

		foreach([$this->userEmployee => 'le titulaire', self::USER => 'le bureau'] as $user => $who) {

			$this->connect($user);

			$this->assertEquals([\NotAllowedAction::class, 'canLeaveShare'], $this->executePage('amap/subscription:doLeaveShare', ['id' => $eSubscription['id']]), $who.' quitte le partage à la place du second adhérent');

		}

		$this->connect($this->userEmployee);

		$this->assertFalse(str_contains($this->memberPageHeader($eSubscription), 'doLeaveShare'), 'la roue du titulaire lui offre de quitter son partage');
		$this->assertEquals($eCustomerSecond['id'], $this->read($eSubscription)['customerSecond']['id'], 'un départ refusé a retiré le second adhérent');

		// Sans second adhérent, il n'y a pas de partage à quitter, ni d'annonce à fermer.
		$this->connect($this->userProducer);
		$this->executePage('amap/subscription:doLeaveShare', ['id' => $eSubscription['id']]);

		$this->connect($this->userEmployee);
		$this->executePage('amap/subscription:doDismissShareLeft', ['id' => $eSubscription['id']]);

		$this->assertEquals([\NotExpectedAction::class, 'acceptDismissShareLeft'], $this->executePage('amap/subscription:doDismissShareLeft', ['id' => $eSubscription['id']]), 'une annonce fermée se ferme deux fois');

	}

	public function testAClosedSubscriptionKeepsItsShare(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription, $eCustomerSecond] = $this->shareScene();

		$this->tune($eSubscription['contract'], ['status' => Contract::ARCHIVED]);

		$this->connect($this->userProducer);

		$this->assertTrue($this->read($eSubscription)->canLeaveShare(), 'témoin : le second adhérent n\'a plus le droit de partir');
		$this->assertEquals([\NotExpectedAction::class, 'acceptLeaveShare'], $this->executePage('amap/subscription:doLeaveShare', ['id' => $eSubscription['id']]), 'le second adhérent quitte le partage d\'un contrat archivé');
		$this->assertEquals($eCustomerSecond['id'], $this->read($eSubscription)['customerSecond']['id'], 'un départ refusé a retiré le second adhérent');
		$this->assertFalse(str_contains($this->memberPageHeader($eSubscription), 'doLeaveShare'), 'la roue offre de quitter le partage d\'un contrat archivé');

	}

	public function testTheHolderReadsTheLeaveThenClosesIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->shareScene();

		$this->connect($this->userEmployee);

		$body = $this->body($eSubscription);

		$this->assertFalse(str_contains($body, 'doDismissShareLeft'), 'la fiche annonce un départ qui n\'a pas eu lieu');

		$this->connect($this->userProducer);
		$this->executePage('amap/subscription:doLeaveShare', ['id' => $eSubscription['id']]);

		// Le producteur lit la fiche de son côté, où l'annonce ne s'adresse pas à lui.
		$this->assertEquals([\NotAllowedAction::class, 'canDismissShareLeft'], $this->executePage('amap/subscription:doDismissShareLeft', ['id' => $eSubscription['id']]), 'celui qui est parti ferme l\'annonce faite au titulaire');
		$this->assertFalse(str_contains($this->subscriptionRecord($this->read($eSubscription), TRUE), 'doDismissShareLeft'), 'la fiche du producteur porte l\'annonce faite au titulaire');

		// La fiche de l'adhérent s'ouvre encore à celui qui est parti, producteur du contrat : l'annonce
		// s'y tait pour lui comme le geste qui la ferme.
		$bodyLeft = $this->body($eSubscription);

		$this->assertFalse(str_contains($bodyLeft, 'doDismissShareLeft'), 'la fiche de l\'adhérent annonce le départ à un autre que le titulaire');

		$this->connect($this->userEmployee);

		$body = $this->body($eSubscription);

		$this->assertTrue(str_contains($body, '<a data-ajax="/amap/subscription:doDismissShareLeft" post-id="'.$eSubscription['id'].'"'), 'l\'annonce ne se ferme pas');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doDismissShareLeft', ['id' => $eSubscription['id']]), 'le titulaire ne ferme pas l\'annonce');

		$eSubscriptionRead = $this->read($eSubscription);

		$this->assertEquals([NULL, NULL], [$eSubscriptionRead['secondLeftName'], $eSubscriptionRead['secondLeftAt']], 'l\'annonce fermée garde le nom ou le jour');
		$this->assertFalse(str_contains($this->body($eSubscription), 'doDismissShareLeft'), 'l\'annonce fermée revient');

	}

	public function testANewSecondMemberErasesTheLeave(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->shareScene();

		$this->connect($this->userProducer);
		$this->executePage('amap/subscription:doLeaveShare', ['id' => $eSubscription['id']]);

		$this->assertTrue($this->read($eSubscription)['secondLeftName'] !== NULL, 'témoin : le départ ne garde pas le nom');

		$this->connect(self::USER);

		$eCustomerNext = $this->customer($eStructureAmap, 'Clémence');

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscription['id'], 'customerSecond' => $eCustomerNext['id'], 'secondPickup' => Subscription::ALTERNATE]), 'témoin : le producteur ne désigne pas le nouveau second adhérent');

		$eSubscriptionRead = $this->read($eSubscription);

		$this->assertEquals(
			[$eCustomerNext['id'], NULL, NULL],
			[$eSubscriptionRead['customerSecond']['id'], $eSubscriptionRead['secondLeftName'], $eSubscriptionRead['secondLeftAt']],
			'l\'annonce du départ survit à l\'arrivée d\'un nouveau second adhérent'
		);

		$this->connect($this->userEmployee);

		$this->assertFalse(str_contains($this->body($eSubscription), 'doDismissShareLeft'), 'la fiche du titulaire annonce un départ à côté du nouveau partage');

	}

	/**
	 * La souscription d'Agathe, que Bruno partage : il est aussi le producteur du contrat, seul autre
	 * compte du décor qui ne soit pas du bureau.
	 */
	private function shareScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee));
		$eCustomerSecond = $this->customer($eStructureAmap, 'Bruno', $this->getUser($this->userProducer));

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscription['id'], 'customerSecond' => $eCustomerSecond['id'], 'secondPickup' => Subscription::ALTERNATE]), 'témoin : le producteur ne désigne pas le second adhérent');

		return [
			$eStructureAmap,
			$this->read($eSubscription),
			\selling\CustomerLib::getById($eCustomerSecond['id'])
		];

	}

	/** Le corps de la fiche de l'adhérent connecté, préparé par sa route et rendu comme sa vue le rend. */
	private function body(Subscription $eSubscription): string {

		$data = $this->viewData('amap/'.$this->amap.'/souscriptions/'.$eSubscription['id']);

		return new SubscriptionUi()->get($data->eSubscription, $data->cSubscriptionDistribution, $data->counts, $data->countsInContractByDeliveryDate, $data->absencesAllowed, $data->cSubscriptionPayment, $data->forProducer);

	}

	private function read(Subscription $eSubscription): Subscription {
		return SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
	}

}
?>
