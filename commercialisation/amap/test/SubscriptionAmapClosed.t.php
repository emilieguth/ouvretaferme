<?php
namespace amap;

/**
 * G10-17 : un collectif fermé ne prend plus de souscription, ni d'aperçu
 * (`Contract::acceptNewSubscription()`).
 *
 * Ce qui s'y prouve, par les routes :
 * 1. sur un collectif ouvert, les trois gestes passent : l'aperçu de l'adhérent (`planned`), celui
 *    de qui inscrit (`plannedEnroll`), et « Je m'engage » (`doSubscribe`), qui écrit ;
 * 2. sur un collectif fermé, chacun est refusé par `Subscription::acceptCreate()`, avec son message,
 *    sans aucune écriture en base ;
 * 3. le bouton « Inscrire un adhérent » quitte le contrat d'un collectif fermé, et l'écran
 *    d'inscription refuse de s'ouvrir ;
 * 4. un compte sans fiche dans le collectif reçoit le même refus, ouvert ou fermé ;
 * 5. un brouillon posé avant la fermeture ne se signe plus, ni par l'adhérente ni par le producteur,
 *    et l'en-tête du producteur n'offre plus « Signer pour l'adhérent » ;
 * 6. la reconduction vers un contrat du collectif fermé ne crée rien et n'invite personne ;
 * 7. un changement de formule qui attendait ne s'accepte plus, et sa carte n'offre plus « Accepter » ;
 *    accepté avant la fermeture, il ne se signe plus, et sa carte n'offre plus « Je m'engage » ;
 * 8. une commande en cours se modifie encore, et une formule en cours change encore : ce qui est
 *    signé se sert jusqu'au bout de sa saison ;
 * 9. une invitation à re-souscrire ne se relance plus, ne se réinvite plus et ne se décline plus,
 *    seule ou en groupe, et le suivi n'en offre plus le geste ;
 * 10. une place libérée ne se propose plus à qui attend sur la liste, et l'onglet n'en offre plus le
 *     geste.
 *
 * Puis la porte des écrans de l'adhérent (G10-17c, `CustomerLib::acceptSpace()`) :
 * 11. sur un collectif fermé, les écrans de l'adhérent ne s'ouvrent plus à qui n'y tient aucune
 *     souscription qui court, et restent ouverts, à l'identique, à qui en tient une ;
 * 12. le contrat d'un collectif fermé quitte la liste des contrats ouverts, et son adresse de
 *     souscription dit pourquoi ;
 * 13. l'invitation à re-souscrire reçue avant la fermeture s'ouvre encore, dit que le contrat ne
 *     prend plus de souscription, et n'offre plus ni « Je m'engage » ni « Je ne reprends pas » ;
 * 14. un brouillon seul suffit à passer la porte, et sa fiche ne porte que le refus, sans aucun geste ;
 * 15. une souscription résiliée sans aucune date ne passe pas la porte, ni des souscriptions toutes
 *     finies ou résiliées, sans brouillon ;
 * 16. « Mes contrats » s'ouvre à une souscription signée qui court, sans proposer de souscrire ;
 * 17. on n'invite plus de second adhérent sur un collectif fermé, et l'invitation reçue avant ne
 *     s'accepte plus, sans rien écrire ;
 * 18. l'invité qui n'a aucune souscription à lui suit encore le lien de son e-mail, qui dit que le
 *     collectif est fermé, et ses trois réponses lèvent cette raison sans rien écrire ; une invitation
 *     échue d'un collectif ouvert garde son refus.
 *
 * Puis G11-01 : qui ne passe pas la porte est mené à la page du collectif fermé, et une adhérente
 * engagée ne demande plus de changement de formule.
 *
 * « Aucune écriture » se lit sur les compteurs d'écriture de la session MySQL (`Com_insert`,
 * `Com_update`, `Com_delete`, `Com_replace` et leurs formes multiples), et non sur les seules
 * lignes de la souscription : un refus tombé après une écriture annexe laisserait la table des
 * souscriptions vide et la base touchée.
 *
 * Lancement : dev/test package=amap file=SubscriptionAmapClosed
 */
class SubscriptionAmapClosedTest extends SubscriptionFixtureTest {


	public function testAnOpenCollectiveTakesTheThreeGestures(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , , , $input] = $this->closedScene();

		$this->connect($this->userEmployee);
		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/subscription:planned', $input), 'l\'aperçu de l\'adhérent ne répond pas sur un collectif ouvert');

		$this->connect($this->userProducer);
		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/subscription:plannedEnroll', $input), 'l\'aperçu de qui inscrit ne répond pas sur un collectif ouvert');

		$this->connect($this->userEmployee);

		$writes = $this->writes();

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscription:doSubscribe', $input + $this->consent()), '« Je m\'engage » est refusé sur un collectif ouvert');
		$this->assertEquals(1, Subscription::model()->whereContract($eContract)->count(), '« Je m\'engage » n\'écrit pas la souscription sur un collectif ouvert');
		$this->assertTrue($this->writes() > $writes, 'témoin : les compteurs de la session ne voient pas l\'écriture de « Je m\'engage »');

	}

	public function testAClosedCollectiveRefusesTheThreeGesturesWithoutWriting(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , , , $input] = $this->closedScene();

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		$gestures = [
			'l\'aperçu de l\'adhérent' => [$this->userEmployee, 'amap/subscription:planned', $input],
			'l\'aperçu de qui inscrit' => [$this->userProducer, 'amap/subscription:plannedEnroll', $input],
			'« Je m\'engage »' => [$this->userEmployee, 'amap/subscription:doSubscribe', $input + $this->consent()]
		];

		foreach($gestures as $gesture => [$user, $path, $post]) {

			$this->connect($user);

			$writes = $this->writes();

			$this->assertEquals([\FailAction::class, 'amap\\Subscription::closed'], $this->executePage($path, $post), $gesture.' répond sur un collectif fermé');
			$this->assertEquals($writes, $this->writes(), $gesture.' écrit en base sur un collectif fermé');

		}

		$this->assertEquals(0, Subscription::model()->whereContract($eContract)->count(), 'un refus a laissé une souscription derrière lui');
		$this->assertTrue(AlertUi::getError('Subscription::closed') !== NULL, 'le refus n\'a pas de message');

	}

	public function testTheEnrollButtonLeavesAClosedCollective(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract] = $this->closedScene();

		$this->connect($this->userProducer);

		$urlContract = 'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'];
		$urlEnroll = $urlContract.'/inscrire';

		$this->assertTrue(str_contains($this->renderSubscriptions($urlContract), 'href="/'.$urlEnroll.'"'), 'témoin : le producteur n\'a pas de bouton d\'inscription sur un collectif ouvert');
		$this->assertEquals([\DynamicAction::class, NULL], $this->executePage($urlEnroll, [], 'GET'), 'témoin : l\'écran d\'inscription ne s\'ouvre pas sur un collectif ouvert');

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		$this->assertFalse(str_contains($this->renderSubscriptions($urlContract), '/inscrire'), 'le bouton d\'inscription reste sur le contrat d\'un collectif fermé');
		$this->assertEquals(\NotAllowedAction::class, $this->executePage($urlEnroll, [], 'GET')[0], 'l\'écran d\'inscription s\'ouvre sur un collectif fermé');

	}

	public function testAStrangerToTheCollectiveDoesNotLearnItIsClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , , , $input] = $this->closedScene();

		// Le producteur n'a pas de fiche d'adhérent dans le collectif : il inscrit, il ne souscrit pas.
		$this->assertTrue(\selling\CustomerLib::getByUserAndStructure($this->getUser($this->userProducer), $eStructureAmap)->empty(), 'témoin : le producteur a une fiche d\'adhérent dans le collectif');

		$this->connect($this->userProducer);

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/subscription:doSubscribe', $input + $this->consent())[0], 'un compte sans fiche passe la porte de « Je m\'engage » sur un collectif ouvert');

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		[$action, $writes] = $this->writing(fn() => $this->executePage('amap/subscription:doSubscribe', $input + $this->consent())[0]);

		$this->assertEquals(\NotExistsAction::class, $action, 'un compte sans fiche apprend par « Je m\'engage » que le collectif est fermé');
		$this->assertEquals(0, $writes, 'un compte sans fiche écrit en base sur un collectif fermé');
		$this->assertEquals(0, Subscription::model()->whereContract($eContract)->count(), 'un compte sans fiche a laissé une souscription');

	}

	public function testADraftFromBeforeTheClosureNoLongerSigns(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , , , $input] = $this->closedScene();

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);

		// Le brouillon que signe le producteur est un autre : signé d'abord par l'adhérente, le sien
		// tomberait sur son statut et non sur la règle, si elle venait à céder.
		$eSubscriptionForOther = $this->subscribe($eStructureAmap, $eContract, ['customer' => $this->customer($eStructureAmap, 'Mona')['id']] + $input);

		$this->connect($this->userEmployee);
		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/subscription:sign', ['id' => $eSubscription['id']], 'GET'), 'témoin : l\'adhérente n\'ouvre pas la signature de son brouillon sur un collectif ouvert');

		$this->connect($this->userProducer);
		$this->assertTrue($this->reread($eSubscriptionForOther)->assertSign(), 'témoin : l\'en-tête du producteur n\'offre pas « Signer pour l\'adhérent » sur un collectif ouvert');

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		// Le bouton « Signer pour l'adhérent » de la fiche du producteur (`SubscriptionUi::getHeader()`)
		// se pèse par `assertSign()`.
		$this->assertFalse($this->reread($eSubscriptionForOther)->assertSign(), 'l\'en-tête du producteur offre « Signer pour l\'adhérent » sur un collectif fermé');

		// Le panneau passe l'état par une closure, qui reçoit ce qu'il vient de lire : le refus s'y
		// nomme `closure` et non `acceptSign`.
		$gestures = [
			'la signature du producteur pour l\'adhérente' => [$this->userProducer, $eSubscriptionForOther, 'amap/subscription:doSign', 'POST', 'acceptSign'],
			'le panneau de signature de l\'adhérente' => [$this->userEmployee, $eSubscription, 'amap/subscription:sign', 'GET', 'closure'],
			'la signature de l\'adhérente' => [$this->userEmployee, $eSubscription, 'amap/subscription:doSign', 'POST', 'acceptSign']
		];

		foreach($gestures as $gesture => [$user, $eSubscriptionTried, $path, $method, $refusal]) {

			$this->connect($user);

			[$action, $writes] = $this->writing(fn() => $this->executePage($path, ['id' => $eSubscriptionTried['id']] + $this->consent(), $method)[0]);

			$this->assertEquals([\NotExpectedAction::class, 0], [$action, $writes], $gesture.' passe ou écrit en base sur un collectif fermé');
			$this->assertEquals([\NotExpectedAction::class, $refusal], $this->executePage($path, ['id' => $eSubscriptionTried['id']] + $this->consent(), $method), $gesture.' n\'est pas refusé par l\'état du brouillon');

		}

		$this->assertEquals([Subscription::DRAFT, Subscription::DRAFT], [
			Subscription::model()->select('status')->whereId($eSubscription['id'])->get()['status'],
			Subscription::model()->select('status')->whereId($eSubscriptionForOther['id'])->get()['status']
		], 'un brouillon d\'avant la fermeture est passé signé');

	}

	/**
	 * Le courriel d'invitation ne s'observe pas en dev : `SendLib::send()` rend la main avant d'écrire
	 * dans `mail\Email` pour une adresse hors de `MailSetting::$devSendOnly`. Ce qui s'observe est ce
	 * que fait l'envoi juste avant : pour une fiche sans compte, `notifyRenewal()` crée l'invitation à
	 * rejoindre le collectif que le courriel porte (`ContractRenewInvitationTest`). Pas d'invitation,
	 * pas d'envoi.
	 */
	public function testRenewingIntoAClosedCollectiveInvitesNobody(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContractTo = $this->renewalTarget($eContractFrom, $eProduct, $cDistribution);

		$eCustomer = $this->customer($eStructureAmap, 'Bruno', email: 'zzg1017.bruno@example.org');
		$eSubscriptionFrom = $this->engage($eStructureAmap, $eContractFrom, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->assertEquals(NULL, SubscriptionLib::getRenewRefusal(SubscriptionLib::getNewForRenewal($eContractTo)), 'témoin : la cible refuse la reconduction sur un collectif ouvert');

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		$this->assertEquals(SubscriptionLib::RENEW_COLLECTIVE_CLOSED, SubscriptionLib::getRenewRefusal(SubscriptionLib::getNewForRenewal(ContractLib::getById($eContractTo['id']))), 'la reconduction ne dit pas que le collectif est fermé');

		$panel = $this->renewPanel($eContractTo);

		$this->assertFalse(str_contains($panel, 'contract:doRenew'), 'le panneau de reconduction offre encore l\'envoi sur un collectif fermé');

		$writes = $this->writes();

		$this->assertEquals([\FailAction::class, 'Contract::renew.refused'], $this->executePage('amap/contract:doRenew', [
			'id' => $eContractTo['id'],
			'from' => $eContractFrom['id'],
			'subscriptions' => [(string)$eSubscriptionFrom['id']]
		]), 'la reconduction passe sur un collectif fermé');

		$this->assertEquals($writes, $this->writes(), 'la reconduction écrit en base sur un collectif fermé');
		$this->assertEquals(0, Subscription::model()->whereContract($eContractTo)->count(), 'la reconduction a créé un brouillon sur un collectif fermé');

		$this->assertTrue(\structure\Invite::model()
			->select('id')
			->whereStructure($eStructureAmap)
			->whereId('IN', \selling\CustomerInvite::model()->select('invite')->whereCustomer($eCustomer)->getSql())
			->get()
			->empty(), 'la reconduction a préparé le courriel d\'invitation sur un collectif fermé');

	}

	public function testAChangeOfFormulaIsNoLongerAcceptedInAClosedCollective(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , , , $input] = $this->closedScene();

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);
		SubscriptionLib::sign($eSubscription, $this->consent());

		$eProductOther = $this->formula($eContract, 10.0);

		$this->connect($this->userEmployee);
		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionRequest:doCreate', ['subscription' => $eSubscription['id'], 'product' => $eProductOther['id']]), 'témoin : la demande de changement est refusée');

		$eSubscriptionRequest = SubscriptionRequestLib::getWaitingBySubscription($eSubscription);

		$this->assertTrue($this->request($eSubscriptionRequest)->acceptAccept(), 'témoin : le changement ne s\'accepte pas sur un collectif ouvert');

		$this->connect($this->userProducer);
		$this->assertTrue(str_contains($this->requestCards($eContract), 'subscriptionRequest:doAccept'), 'témoin : la carte de la demande n\'offre pas « Accepter » sur un collectif ouvert');

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		$this->assertFalse($this->request($eSubscriptionRequest)->acceptAccept(), 'le changement s\'accepte sur un collectif fermé');

		$cards = $this->requestCards($eContract);

		$this->assertFalse(str_contains($cards, 'subscriptionRequest:doAccept'), 'la carte de la demande offre « Accepter » sur un collectif fermé');
		$this->assertTrue(str_contains($cards, SubscriptionRequestUi::urlRefuse($eSubscriptionRequest, 'subscription')), 'la carte de la demande n\'offre plus « Refuser » sur un collectif fermé');

		[$action, $writes] = $this->writing(fn() => $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']])[0]);

		$this->assertEquals([\NotExpectedAction::class, 0], [$action, $writes], 'le producteur accepte le changement ou écrit en base sur un collectif fermé');
		$this->assertEquals([\NotExpectedAction::class, 'acceptAccept'], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'l\'accord n\'est pas refusé par l\'état de la demande');
		$this->assertEquals(SubscriptionRequest::WAITING, $this->request($eSubscriptionRequest)['status'], 'le changement refusé à l\'accord n\'attend plus');
		$this->assertEquals(1, Subscription::model()->whereContract($eContract)->count(), 'l\'accord a créé une souscription sur un collectif fermé');

	}

	/**
	 * G11-01 : sur un collectif fermé, l'adhérente ne demande plus de changement de formule, que
	 * l'accord refuserait ensuite : la demande est refusée sans rien écrire.
	 */
	public function testAChangeOfFormulaIsNoLongerAskedInAClosedCollective(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , , , $input] = $this->closedScene();

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);
		SubscriptionLib::sign($eSubscription, $this->consent());

		$eProductOther = $this->formula($eContract, 10.0);
		$post = ['subscription' => $eSubscription['id'], 'product' => $eProductOther['id']];

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);
		$this->connect($this->userEmployee);

		[$action, $writes] = $this->writing(fn() => $this->executePage('amap/subscriptionRequest:doCreate', $post)[0]);

		$this->assertEquals([\NotExpectedAction::class, 0], [$action, $writes], 'l\'adhérente demande un changement ou écrit en base sur un collectif fermé');
		$this->assertTrue(SubscriptionRequestLib::getWaitingBySubscription($eSubscription)->empty(), 'une demande de changement attend sur un collectif fermé');

		$this->setStatus($eStructureAmap, \structure\Structure::ACTIVE);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionRequest:doCreate', $post), 'témoin : la demande de changement est refusée sur un collectif ouvert');

	}

	/**
	 * Un changement accepté avant la fermeture attend sa signature dans un brouillon : la carte de
	 * l'adhérente n'offre plus « Je m'engage » une fois le collectif fermé, et sa signature est refusée.
	 */
	public function testAnAcceptedChangeNoLongerSignsInAClosedCollective(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , , , $input] = $this->closedScene();

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);
		SubscriptionLib::sign($eSubscription, $this->consent());

		$eProductOther = $this->formula($eContract, 10.0);

		$this->connect($this->userEmployee);
		$this->executePage('amap/subscriptionRequest:doCreate', ['subscription' => $eSubscription['id'], 'product' => $eProductOther['id']]);

		$eSubscriptionRequest = SubscriptionRequestLib::getWaitingBySubscription($eSubscription);

		$this->connect($this->userProducer);
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'témoin : le producteur n\'accepte pas le changement sur un collectif ouvert');

		$eSubscriptionNew = $this->request($eSubscriptionRequest)['subscriptionNew'];

		$this->connect($this->userEmployee);
		$this->assertTrue(str_contains($this->memberRequest($eSubscription), SubscriptionUi::urlSign($eSubscriptionNew)), 'témoin : la carte de l\'accord n\'offre pas « Je m\'engage » sur un collectif ouvert');

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		$this->assertFalse(str_contains($this->memberRequest($eSubscription), SubscriptionUi::urlSign($eSubscriptionNew)), 'la carte de l\'accord offre « Je m\'engage » sur un collectif fermé');

		[$action, $writes] = $this->writing(fn() => $this->executePage('amap/subscription:doSign', ['id' => $eSubscriptionNew['id']] + $this->consent())[0]);

		$this->assertEquals([\NotExpectedAction::class, 0], [$action, $writes], 'l\'adhérente signe le changement accepté ou écrit en base sur un collectif fermé');
		$this->assertEquals(Subscription::DRAFT, Subscription::model()->select('status')->whereId($eSubscriptionNew['id'])->get()['status'], 'le changement accepté est passé signé sur un collectif fermé');

	}

	/**
	 * Une place libérée sur un contrat complet, Lison en tête de la liste d'attente : la proposer
	 * l'inviterait à souscrire, ce que le collectif fermé refuse. Le geste ne part pas, n'écrit rien,
	 * et le bouton quitte l'onglet. Ce qui prouve qu'aucun courriel ne part est que la ligne reste
	 * inscrite sans échéance : `ContractWaitingLib::offer()` l'écrit avant d'envoyer.
	 */
	public function testAFreePlaceIsNoLongerOfferedInAClosedCollective(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->closedScene();

		$this->connect($this->userProducer);
		$this->tune($eContract, ['places' => 1]);
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Odile'), $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userEmployee);

		if($this->executePage('amap/contractWaiting:doCreate', ['contract' => $eContract['id']]) !== [\ReloadAction::class, NULL]) {
			throw new \Exception('inscription du décor sur la liste d\'attente refusée');
		}

		$this->connect($this->userProducer);
		$this->tune($eContract, ['places' => 2]);

		$eContractWaiting = ContractWaiting::model()
			->select(ContractWaiting::getSelection())
			->whereContract($eContract)
			->get();

		$this->assertTrue(str_contains($this->waitingTab($eContract), 'contractWaiting:doOffer'), 'témoin : l\'onglet n\'offre pas « Proposer la place » sur un collectif ouvert');

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		$this->assertFalse(str_contains($this->waitingTab($eContract), 'contractWaiting:doOffer'), 'l\'onglet offre « Proposer la place » sur un collectif fermé');

		[$action, $writes] = $this->writing(fn() => $this->executePage('amap/contractWaiting:doOffer', ['id' => $eContractWaiting['id']])[0]);

		$this->assertEquals([\NotExpectedAction::class, 0], [$action, $writes], 'la place se propose ou le geste écrit en base sur un collectif fermé');
		$this->assertEquals([\NotExpectedAction::class, 'acceptOffer'], $this->executePage('amap/contractWaiting:doOffer', ['id' => $eContractWaiting['id']]), 'la proposition n\'est pas refusée par l\'état de la ligne');

		$eContractWaitingAfter = ContractWaitingLib::getById($eContractWaiting['id']);

		$this->assertEquals([ContractWaiting::LISTED, NULL], [$eContractWaitingAfter['status'], $eContractWaitingAfter['offeredUntil']], 'la place a été proposée sur un collectif fermé');

	}

	public function testARunningOrderStillChangesInAClosedCollective(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		[$eDistributionFirst, $eDistributionSecond] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '2',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '1'
		]);

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		$action = $this->executePageAction('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'number' => [
				$eDistributionFirst['id'].'_'.$eProduct['id'] => '3',
				$eDistributionSecond['id'].'_'.$eProduct['id'] => '1'
			]
		]);

		$this->assertTrue($action instanceof \ViewAction, 'la commande en cours ne se modifie plus sur un collectif fermé ('.($action === NULL ? 'aucune action' : get_class($action)).')');

		$this->assertEquals(3.0, (float)SubscriptionDistributionProduct::model()
			->select('number')
			->whereSubscriptionDistribution('IN', SubscriptionDistribution::model()
				->select('id')
				->whereSubscription($eSubscription)
				->whereDistribution($eDistributionFirst)
				->getCollection())
			->whereProduct($eProduct)
			->get()['number'], 'la modification de la commande n\'est pas écrite sur un collectif fermé');

	}

	public function testARunningFormulaStillChangesInAClosedCollective(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , , , $input] = $this->closedScene();

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);
		SubscriptionLib::sign($eSubscription, $this->consent());

		// Une autre formule à un autre prix : la même rendrait le changement invisible.
		$eProductOther = $this->formula($eContract, 7.2);

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doUpdateProduct', ['id' => $eSubscription['id'], 'product' => $eProductOther['id'], 'number' => '1']), 'la formule d\'une souscription en cours ne change plus sur un collectif fermé');

		$eSubscriptionUpdated = Subscription::model()->select('product', 'unitPrice')->whereId($eSubscription['id'])->get();

		$this->assertEquals([$eProductOther['id'], 7.2], [$eSubscriptionUpdated['product']['id'], (float)$eSubscriptionUpdated['unitPrice']], 'le changement de formule n\'est pas écrit sur un collectif fermé');

	}

	/**
	 * Les relances d'une invitation à re-souscrire : Bruno et Dora attendent leur réponse depuis
	 * hier, Carla a décliné. Sur un collectif ouvert, le suivi du producteur offre les trois gestes
	 * (témoins) ; fermé, aucun ne part, aucun n'écrit, et le suivi n'en offre plus aucun. Décliner
	 * pour Dora est refusé de même : l'invitation n'attend plus de réponse (arbitrage).
	 *
	 * Ce qui prouve qu'aucun courriel ne part est ce que l'envoi écrit juste avant lui : la date
	 * d'invitation du brouillon (`invitedAt`) et, pour ces fiches sans compte, l'invitation à
	 * rejoindre le collectif (voir `testRenewingIntoAClosedCollectiveInvitesNobody()`).
	 */
	public function testTheRenewalRemindersNoLongerLeaveAClosedCollective(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContractTo = $this->renewalTarget($eContractFrom, $eProduct, $cDistribution);

		$customers = [];
		$sources = [];

		foreach(['Bruno', 'Carla', 'Dora'] as $name) {
			$customers[$name] = $this->customer($eStructureAmap, $name, email: 'zzg1017.'.strtolower($name).'@example.org');
			$sources[] = $this->engage($eStructureAmap, $eContractFrom, $customers[$name], $eProduct, $ePoint, $cDistribution)['id'];
		}

		if(SubscriptionLib::renew(SubscriptionLib::getRenewal($eContractFrom, SubscriptionLib::getNewForRenewal($eContractTo)), $sources) !== 3) {
			throw new \Exception('invitations du décor refusées');
		}

		$drafts = [];

		foreach($customers as $name => $eCustomer) {

			$eSubscription = Subscription::model()
				->select(['id', 'invitedAt', 'declinedAt'])
				->whereContract($eContractTo)
				->whereCustomer($eCustomer)
				->get();

			// Sans Lib : `invitedAt` et `declinedAt` ne se postent pas, et le décor veut une invitation
			// d'hier, ou déclinée, que seul le temps ou le geste testé ailleurs produisent.
			$eSubscription['invitedAt'] = date('Y-m-d H:i:s', \Clock::shift('-1 day'));
			$eSubscription['declinedAt'] = ($name === 'Carla') ? \Clock::datetime() : NULL;

			Subscription::model()
				->select(['invitedAt', 'declinedAt'])
				->update($eSubscription);

			$drafts[$name] = $eSubscription['id'];

		}

		$tab = $this->renewalTab($eContractTo);

		$this->assertTrue(str_contains($tab, 'doRemindRenewals'), 'témoin : le suivi n\'offre pas la relance groupée sur un collectif ouvert');
		$this->assertTrue(str_contains($tab, 'doRemindRenewal"'), 'témoin : le suivi n\'offre pas la relance d\'une invitation sur un collectif ouvert');
		$this->assertTrue(str_contains($tab, 'doReinviteRenewal'), 'témoin : le suivi n\'offre pas de réinviter qui a décliné sur un collectif ouvert');

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		$tab = $this->renewalTab($eContractTo);

		$this->assertEquals([FALSE, FALSE, FALSE], [str_contains($tab, 'doRemindRenewals'), str_contains($tab, 'doRemindRenewal"'), str_contains($tab, 'doReinviteRenewal')], 'le suivi offre encore une relance sur un collectif fermé');

		$before = $this->renewalTraces($eStructureAmap, $drafts, $customers);

		$gestures = [
			'la relance d\'une invitation' => ['amap/subscription:doRemindRenewal', $drafts['Bruno'], [\FailAction::class, 'Subscription::closed']],
			'la réinvitation de qui a décliné' => ['amap/subscription:doReinviteRenewal', $drafts['Carla'], [\FailAction::class, 'Subscription::closed']],
			'le refus de l\'invitation pour l\'adhérent' => ['amap/subscription:doDeclineRenewal', $drafts['Dora'], [\FailAction::class, 'Subscription::closed']],
			'la relance groupée' => ['amap/contract:doRemindRenewals', $eContractTo['id'], [\FailAction::class, 'Contract::renew.refused']]
		];

		foreach($gestures as $gesture => [$path, $id, $expected]) {

			[$action, $writes] = $this->writing(fn() => $this->executePage($path, ['id' => $id])[0]);

			$this->assertEquals([$expected[0], 0], [$action, $writes], $gesture.' passe ou écrit en base sur un collectif fermé');
			$states = \ModuleModel::getTransactionStates();

			$this->assertEquals($expected, $this->executePage($path, ['id' => $id]), $gesture.' n\'est pas refusée par la règle attendue');
			$this->assertEquals($states, \ModuleModel::getTransactionStates(), $gesture.' laisse une transaction ouverte sur un collectif fermé');

		}

		$this->assertEquals($before, $this->renewalTraces($eStructureAmap, $drafts, $customers), 'une relance a laissé une trace d\'envoi sur un collectif fermé');

	}

	/**
	 * Les huit portes des écrans de l'adhérent, chacune visitée par une route qui la passe. Sans
	 * souscription, Lison entre sur le collectif ouvert (témoin) et nulle part une fois fermé ; avec
	 * une souscription signée avant la fermeture, chaque route lui répond, fermé, ce qu'elle répondait
	 * ouvert. Une route que sa fonctionnalité éteint répond par son propre refus, après la porte : la
	 * comparaison au collectif ouvert la compte quand même.
	 */
	public function testTheMemberSpaceStaysOpenOnlyToARunningSubscriptionInAClosedCollective(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , , , $input] = $this->closedScene();

		$this->connect($this->userEmployee);

		$routes = $this->spaceRoutes($eStructureAmap, $eContract, 'clé inconnue');

		foreach($this->visit($routes) as $route => $result) {
			$this->assertTrue($result !== $this->spaceRefused($eStructureAmap), 'témoin : '.$route.' refuse l\'adhérente d\'un collectif ouvert');
		}

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		foreach($this->visit($routes) as $route => $result) {
			$this->assertEquals($this->spaceRefused($eStructureAmap), $result, $route.' s\'ouvre sur un collectif fermé à qui n\'y tient aucune souscription');
		}

		$this->setStatus($eStructureAmap, \structure\Structure::ACTIVE);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);
		SubscriptionLib::sign($eSubscription, $this->consent());

		$eCustomer = \selling\CustomerLib::getByUserAndStructure($this->getUser($this->userEmployee), $eStructureAmap);

		$routes = $this->spaceRoutes($eStructureAmap, $eContract, RemindLib::getUnsubscribeKey($eSubscription, $eCustomer, 'remindPayment')) + [
			'la fiche de la souscription' => ['amap/'.$eStructureAmap['id'].'/souscriptions/'.$eSubscription['id'], []]
		];

		$open = $this->visit($routes);

		foreach($open as $route => $result) {
			$this->assertTrue($result !== $this->spaceRefused($eStructureAmap), 'témoin : '.$route.' refuse l\'adhérente engagée d\'un collectif ouvert');
		}

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		foreach($this->visit($routes) as $route => $result) {
			$this->assertEquals($open[$route], $result, $route.' ne répond plus comme sur le collectif ouvert à qui y tient une souscription signée');
		}

	}

	public function testAClosedCollectiveSaysWhyItsContractsNoLongerSubscribe(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, , $cDistribution, $input] = $this->closedScene();

		$eContractOther = $this->renewalTarget($eContract, $eProduct, $cDistribution);

		// Une souscription signée pour passer la porte une fois le collectif fermé.
		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);
		SubscriptionLib::sign($eSubscription, $this->consent());

		$this->connect($this->userEmployee);

		$pathContracts = 'amap/'.$eStructureAmap['id'];
		$pathSubscribe = 'amap/'.$eStructureAmap['id'].'/contrats/'.$eContractOther['id'].'/souscrire';

		$this->assertTrue($this->viewData($pathContracts)->cContractOpen->offsetExists($eContractOther['id']), 'témoin : le contrat ne figure pas parmi les contrats ouverts d\'un collectif ouvert');
		$this->assertEquals(NULL, $this->viewData($pathSubscribe)->refusal, 'témoin : le contrat d\'un collectif ouvert ne se souscrit pas');

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		$this->assertFalse($this->viewData($pathContracts)->cContractOpen->offsetExists($eContractOther['id']), 'le contrat d\'un collectif fermé figure encore parmi les contrats ouverts');
		$this->assertEquals(SubscriptionLib::REFUSED_COLLECTIVE_CLOSED, $this->viewData($pathSubscribe)->refusal, 'l\'adresse de souscription d\'un collectif fermé ne dit pas qu\'il est fermé');

	}

	/**
	 * L'invitation à re-souscrire de Lison, envoyée sur le collectif ouvert : sa fiche offre
	 * « Je m'engage » et « Je ne reprends pas » (témoins). Ouverte après la fermeture, elle répond
	 * encore, sans erreur ni page introuvable, dit que le contrat ne prend plus de souscription et
	 * n'offre plus aucun des deux gestes.
	 */
	public function testARenewalInvitationOpenedAfterTheClosureSaysTheContractTakesNoMoreSubscription(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContractTo = $this->renewalTarget($eContractFrom, $eProduct, $cDistribution);

		// Lison de `closedScene()`, avec une adresse : l'invitation est un e-mail, et une fiche sans
		// adresse n'est pas reconduite (`SubscriptionLib::buildRenewal()`).
		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee), email: 'zzg1017c.lison@example.org');
		$eSubscriptionFrom = $this->engage($eStructureAmap, $eContractFrom, $eCustomer, $eProduct, $ePoint, $cDistribution);

		if(SubscriptionLib::renew(SubscriptionLib::getRenewal($eContractFrom, SubscriptionLib::getNewForRenewal($eContractTo)), [$eSubscriptionFrom['id']]) !== 1) {
			throw new \Exception('invitation du décor refusée');
		}

		$eSubscriptionDraft = Subscription::model()
			->select('id')
			->whereContract($eContractTo)
			->get();

		$this->connect($this->userEmployee);

		$path = 'amap/'.$eStructureAmap['id'].'/souscriptions/'.$eSubscriptionDraft['id'];
		$name = '/amap/{id@int}/souscriptions/{subscription@int}';

		$page = $this->renderView($path, 'amap/subscription', $name);

		$this->assertEquals([TRUE, TRUE, FALSE], [
			str_contains($page, 'subscription:doSign'),
			str_contains($page, 'subscription:doDeclineRenewal'),
			$this->viewData($path)->draftClosed
		], 'témoin : l\'invitation d\'un collectif ouvert n\'offre pas ses deux gestes, ou se dit fermée');

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		$this->assertEquals([\AmapAction::class, NULL], $this->executePage($path, [], 'GET'), 'l\'invitation ouverte après la fermeture ne s\'affiche pas');

		$page = $this->renderView($path, 'amap/subscription', $name);

		$this->assertTrue($this->viewData($path)->draftClosed, 'l\'invitation ouverte après la fermeture ne dit pas que le contrat ne prend plus de souscription');
		$this->assertFalse(str_contains($page, 'subscription:doSign'), 'l\'invitation ouverte après la fermeture offre encore « Je m\'engage »');
		$this->assertFalse(str_contains($page, 'subscription:doDeclineRenewal'), 'l\'invitation ouverte après la fermeture offre encore « Je ne reprends pas »');

	}

	/**
	 * Lison ne tient plus que le brouillon de son invitation à re-souscrire : la souscription qu'elle
	 * reconduisait est résiliée sur son début, sans aucune date gardée. Le brouillon suffit à passer la
	 * porte du collectif fermé, et sa fiche ne porte que la phrase et le retour à ses contrats : aucun
	 * formulaire, aucun envoi ajax, donc rien qui engage, écrit ou paie.
	 */
	public function testADraftAloneStillOpensItsSheetWithoutAnyGesture(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContractTo = $this->renewalTarget($eContractFrom, $eProduct, $cDistribution);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee), email: 'zzg1017c.lison@example.org');

		// Sans la première date, pour que la résiliation sur le début n'en garde aucune.
		$kept = array_values(array_diff($cDistribution->getIds(), [$this->nth($cDistribution, 0)['id']]));
		$eSubscriptionFrom = $this->engage($eStructureAmap, $eContractFrom, $eCustomer, $eProduct, $ePoint, $cDistribution, $kept);

		if(SubscriptionLib::renew(SubscriptionLib::getRenewal($eContractFrom, SubscriptionLib::getNewForRenewal($eContractTo)), [$eSubscriptionFrom['id']]) !== 1) {
			throw new \Exception('invitation du décor refusée');
		}

		$eSubscriptionFromRead = SubscriptionLib::getById($eSubscriptionFrom['id'], Subscription::getSelection());

		SubscriptionLib::cancel($eSubscriptionFromRead, [
			'endAt' => $eSubscriptionFromRead['startAt'],
			'canceledReason' => 'zzTest déménagement'
		]);

		$cSubscription = SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer)
			->find(fn(Subscription $eSubscription) => SubscriptionLib::isRunning($eSubscription));

		if($this->assertDecorPresent($cSubscription->count() === 1 and $cSubscription->first()['status'] === Subscription::DRAFT, 'une adhérente dont le seul lien qui court est un brouillon') === FALSE) {
			return;
		}

		$this->connect($this->userEmployee);

		$path = 'amap/'.$eStructureAmap['id'].'/souscriptions/'.$cSubscription->first()['id'];

		$gestures = fn(string $page) => [substr_count($page, '<form'), substr_count($page, 'data-ajax'), substr_count($page, ':do')];

		$name = '/amap/{id@int}/souscriptions/{subscription@int}';

		$this->assertTrue(array_sum($gestures($this->renderView($path, 'amap/subscription', $name, header: TRUE))) > 0, 'témoin : la fiche du brouillon d\'un collectif ouvert n\'offre aucun geste');

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		$this->assertEquals([\AmapAction::class, NULL], $this->executePage($path, [], 'GET'), 'le brouillon seul ne fait plus passer la porte du collectif fermé');

		$page = $this->renderView($path, 'amap/subscription', $name, header: TRUE);

		$this->assertTrue($this->viewData($path)->draftClosed, 'la fiche du brouillon seul ne dit pas que le contrat ne prend plus de souscription');
		$this->assertEquals([0, 0, 0], $gestures($page), 'la fiche du brouillon seul offre encore un geste qui engage, écrit ou paie');

		// Le corps n'est que le bloc du refus : ni le détail du brouillon, ni ses demandes, ni le
		// partage, que la fiche d'un brouillon signable porte sous lui.
		$this->assertEquals(new SubscriptionUi()->getDraftClosed($eStructureAmap), $this->renderView($path, 'amap/subscription', $name, title: FALSE), 'la fiche du brouillon seul porte encore autre chose que le refus');

	}

	/**
	 * Lison a tenu deux souscriptions : l'une résiliée sur son début sans aucune date, l'autre signée
	 * puis finie, l'horloge passant le lendemain de sa dernière date. La résiliée, seule, ne passe
	 * aucune porte du collectif fermé, bien que sa fin soit à venir. Sans brouillon, rien ne court :
	 * chaque porte du collectif fermé la refuse, alors que la souscription signée la faisait passer
	 * avant sa fin (témoin).
	 */
	public function testEverySubscriptionOverClosesTheMemberSpace(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->closedScene();

		$eCustomer = \selling\CustomerLib::getByUserAndStructure($this->getUser($this->userEmployee), $eStructureAmap);

		$kept = array_values(array_diff($cDistribution->getIds(), [$this->nth($cDistribution, 0)['id']]));
		$eSubscriptionCanceled = SubscriptionLib::getById($this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution, $kept)['id'], Subscription::getSelection());

		SubscriptionLib::cancel($eSubscriptionCanceled, [
			'endAt' => $eSubscriptionCanceled['startAt'],
			'canceledReason' => 'zzTest déménagement'
		]);

		// Seule, la résiliée sans date : sa fin est à venir, et seul `isRunning()` la dit finie.
		$this->assertTrue($eSubscriptionCanceled['startAt'] >= \Clock::date(), 'témoin : la résiliation sur le début ne tombe pas dans l\'avenir');

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);
		$this->connect($this->userEmployee);

		foreach($this->visit($this->spaceRoutes($eStructureAmap, $eContract, RemindLib::getUnsubscribeKey($eSubscriptionCanceled, $eCustomer, 'remindPayment'))) as $route => $result) {
			$this->assertEquals($this->spaceRefused($eStructureAmap), $result, $route.' s\'ouvre sur un collectif fermé à qui n\'y tient qu\'une souscription résiliée sans aucune date');
		}

		$this->setStatus($eStructureAmap, \structure\Structure::ACTIVE);
		$this->connect($this->userProducer);

		$eSubscriptionSigned = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		$this->connect($this->userEmployee);

		$routes = $this->spaceRoutes($eStructureAmap, $eContract, RemindLib::getUnsubscribeKey($eSubscriptionSigned, $eCustomer, 'remindPayment'));

		foreach($this->visit($routes) as $route => $result) {
			$this->assertTrue($result !== $this->spaceRefused($eStructureAmap), 'témoin : '.$route.' refuse l\'adhérente dont la souscription signée court encore');
		}

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1)))->modify('+1 day')->format('Y-m-d').' 08:00:00');

		foreach($this->visit($routes) as $route => $result) {
			$this->assertEquals($this->spaceRefused($eStructureAmap), $result, $route.' s\'ouvre sur un collectif fermé à qui n\'y tient que des souscriptions finies ou résiliées');
		}

	}

	/**
	 * Lison suit une souscription signée sur le collectif fermé : « Mes contrats » s'ouvre encore à elle,
	 * et ne lui propose plus de souscrire au second contrat, qu'il lui proposait sur le collectif ouvert
	 * (témoin). L'absence et la commande, qui ne passent pas par cette porte, sont tenues par
	 * `testARunningOrderStillChangesInAClosedCollective()` et par les `accept*` de G10-17.
	 */
	public function testARunningSubscriptionNoLongerOffersToSubscribe(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, , $cDistribution, $input] = $this->closedScene();

		$eContractOther = $this->renewalTarget($eContract, $eProduct, $cDistribution);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);
		SubscriptionLib::sign($eSubscription, $this->consent());

		$this->connect($this->userEmployee);

		$pathContracts = 'amap/'.$eStructureAmap['id'].'/contrats';
		$nameContracts = '/amap/{id@int}/contrats';

		$this->assertTrue(str_contains($this->renderView($pathContracts, 'amap/home', $nameContracts), SubscriptionUi::urlSubscribe($eStructureAmap, $eContractOther)), 'témoin : « Mes contrats » d\'un collectif ouvert ne propose pas de souscrire au second contrat');

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		$this->assertFalse(str_contains($this->renderView($pathContracts, 'amap/home', $nameContracts), '/souscrire"'), '« Mes contrats » d\'un collectif fermé propose encore de souscrire');

	}

	/**
	 * Lison invite Basile à partager sa souscription, Basile suivant la sienne : tous deux passent donc
	 * la porte du collectif fermé. Ouvert, sa fiche offre « Inviter un second adhérent »
	 * (témoin). Fermé, elle ne l'offre plus, et Basile n'accepte pas l'invitation reçue avant : rien ne
	 * s'écrit, et il reste hors de la souscription de Lison. Rouvert, la même invitation s'accepte
	 * (témoin).
	 */
	public function testAClosedCollectiveTakesNoNewSecondAdherent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $input] = $this->closedScene();

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);
		SubscriptionLib::sign($eSubscription, $this->consent());

		$this->connect(self::USER);
		$eCustomerInvited = $this->customer($eStructureAmap, 'Basile', $this->getUser($this->userProducer));
		$this->connect($this->userProducer);
		$this->engage($eStructureAmap, $eContract, $eCustomerInvited, $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userEmployee);

		$this->assertTrue($this->memberInviteOffered($eSubscription), 'témoin : la fiche d\'un collectif ouvert n\'offre pas d\'inviter un second adhérent');

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		$this->assertFalse($this->memberInviteOffered($eSubscription), 'la fiche d\'un collectif fermé offre encore d\'inviter un second adhérent');

		$this->setStatus($eStructureAmap, \structure\Structure::ACTIVE);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionInvitation:doCreate', [
			'subscription' => $eSubscription['id'],
			'email' => self::EMAIL_PRODUCER,
			'pickup' => SubscriptionInvitation::ALTERNATE
		]), 'témoin : l\'invitation de Lison est refusée sur un collectif ouvert');

		$token = SubscriptionInvitationLib::getRunningBySubscription($eSubscription)['token'];

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		$this->connect($this->userProducer);

		[$action, $writes] = $this->writing(fn() => $this->executePage('amap/'.$eStructureAmap['id'].'/partager/:doAccept', ['token' => $token])[0]);

		$this->assertEquals([\FailAction::class, 0], [$action, $writes], 'l\'invité accepte ou le geste écrit en base sur un collectif fermé');
		$this->assertTrue(SubscriptionLib::getById($eSubscription['id'], ['customerSecond'])['customerSecond']->empty(), 'l\'invité est devenu second adhérent sur un collectif fermé');

		$this->setStatus($eStructureAmap, \structure\Structure::ACTIVE);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/'.$eStructureAmap['id'].'/partager/:doAccept', ['token' => $token]), 'témoin : l\'invité n\'accepte pas sur un collectif ouvert');
		$this->assertEquals($eCustomerInvited['id'], SubscriptionLib::getById($eSubscription['id'], ['customerSecond'])['customerSecond']['id'], 'témoin : l\'invité n\'est pas devenu second adhérent sur un collectif ouvert');

	}

	/**
	 * L'invité de Lison n'a aucune souscription à lui, le cas courant : sur un collectif fermé, le lien
	 * de son e-mail ne bute pas sur la porte des écrans de l'adhérent, il mène à la page qui dit que le
	 * collectif est fermé. Ouvert, la même page lui propose de répondre (témoin). Une invitation échue
	 * d'un collectif ouvert garde son refus, qui ne parle pas du collectif.
	 */
	public function testTheShareLinkOfAClosedCollectiveSaysItIsClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscriptionInvitation] = $this->inviteeScene();

		if($eSubscriptionInvitation->empty()) {
			return;
		}

		$path = 'amap/'.$eStructureAmap['id'].'/partager';
		$name = '/amap/{id@int}/partager';
		$input = ['token' => $eSubscriptionInvitation['token']];

		$data = $this->viewData($path, $input);

		$this->assertEquals([TRUE, NULL], [$data->answerable, $data->eSubscriptionInvitationRefused['shareRefusal'] ?? NULL], 'témoin : le lien d\'un collectif ouvert ne propose pas de répondre');

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		$this->assertEquals([\AmapAction::class, NULL], $this->executePage($path, $input, 'GET'), 'le lien de l\'invité sans souscription ne s\'ouvre pas sur un collectif fermé');

		[, $writes] = $this->writing(fn() => $this->renderView($path, 'amap/subscriptionInvitation', $name, $input));

		$this->assertEquals(0, $writes, 'le lien d\'un collectif fermé écrit en base');

		$data = $this->viewData($path, $input);

		$this->assertEquals([FALSE, 'status.closed'], [$data->answerable, $data->eSubscriptionInvitationRefused['shareRefusal'] ?? NULL], 'le lien d\'un collectif fermé ne dit pas que le collectif est fermé');

		$this->setStatus($eStructureAmap, \structure\Structure::ACTIVE);
		$this->setClock(new \DateTimeImmutable($eSubscriptionInvitation['expiresAt'])->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$data = $this->viewData($path, $input);

		$this->assertEquals([TRUE, NULL], [$data->e->empty(), $data->eSubscriptionInvitationRefused['shareRefusal'] ?? NULL], 'le lien échu d\'un collectif ouvert ne dit plus qu\'il a expiré, ou dit que le collectif est fermé');

	}

	/**
	 * La fiche du titulaire ne dit plus qu'une invitation attend sa réponse quand le collectif fermé
	 * refuse cette réponse : elle dit que l'invitation ne peut plus être acceptée.
	 */
	public function testTheHolderReadsThatHisInvitationCanNoLongerBeAccepted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscriptionInvitation] = $this->inviteeScene();

		if($eSubscriptionInvitation->empty()) {
			return;
		}

		$this->connect($this->userEmployee);

		// Ce que la fiche du titulaire lit de l'invitation qui court : la raison qui empêche l'invité de répondre.
		$refusal = function() use ($eSubscriptionInvitation): ?string {

			$eSubscription = SubscriptionLib::getById($eSubscriptionInvitation['subscription']['id'], Subscription::getSelection());

			return SubscriptionInvitationLib::getNew($eSubscription)['eSubscriptionInvitationRunning']['shareRefusal'];

		};

		$this->assertEquals(NULL, $refusal(), 'témoin : sur un collectif ouvert, la fiche ne dit pas que l\'invitation attend sa réponse');

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		$this->assertEquals('status.closed', $refusal(), 'sur un collectif fermé, la fiche ne dit pas que l\'invitation ne peut plus être acceptée');

	}

	/**
	 * Sur un collectif fermé, l'acceptation et la demande d'adhésion sont refusées par la clé du
	 * collectif fermé, et rien ne s'écrit : l'invité ne devient pas second
	 * adhérent. Le refus de l'invité aboutit, lui : il ne prend aucun engagement. Une invitation échue
	 * d'un collectif ouvert garde son refus.
	 */
	public function testAnAcceptanceOnAClosedCollectiveSaysItIsClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscriptionInvitation] = $this->inviteeScene();

		if($eSubscriptionInvitation->empty()) {
			return;
		}

		$path = 'amap/'.$eStructureAmap['id'].'/partager';
		$input = ['token' => $eSubscriptionInvitation['token']];

		$this->setStatus($eStructureAmap, \structure\Structure::CLOSED);

		foreach([':doAccept', ':doAsk'] as $answer) {

			[$result, $writes] = $this->writing(fn() => $this->executePage($path.'/'.$answer, $input));

			$this->assertEquals([[\FailAction::class, 'SubscriptionInvitation::status.closed'], 0], [$result, $writes], $answer.' ne lève pas le refus du collectif fermé, ou écrit en base');

		}

		$this->assertTrue(SubscriptionLib::getById($eSubscriptionInvitation['subscription']['id'], ['customerSecond'])['customerSecond']->empty(), 'l\'invité sans souscription est devenu second adhérent sur un collectif fermé');
		$this->assertEquals(SubscriptionInvitation::SENT, SubscriptionInvitationLib::getById($eSubscriptionInvitation['id'], ['status'])['status'], 'l\'invitation a changé d\'état sur un collectif fermé');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage($path.'/:doDecline', $input), 'l\'invité ne peut plus refuser sur un collectif fermé');
		$this->assertEquals(SubscriptionInvitation::DECLINED, SubscriptionInvitationLib::getById($eSubscriptionInvitation['id'], ['status'])['status'], 'l\'invitation refusée sur un collectif fermé n\'est pas refusée');

		$this->setStatus($eStructureAmap, \structure\Structure::ACTIVE);
		$this->setClock(new \DateTimeImmutable($eSubscriptionInvitation['expiresAt'])->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$this->assertEquals([\FailAction::class, 'SubscriptionInvitation::status.answered'], $this->executePage($path.'/:doAccept', $input), 'l\'acceptation d\'une invitation échue d\'un collectif ouvert ne lève plus son refus');

	}

	/**
	 * Lison signe sa souscription puis invite une adresse dont le compte n'est pas client du collectif,
	 * et l'invité se connecte. Rend le collectif et l'invitation, vide quand le décor manque.
	 */
	private function inviteeScene(): array {

		[$eStructureAmap, $eContract, , , , $input] = $this->closedScene();

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);
		SubscriptionLib::sign($eSubscription, $this->consent());

		$this->connect($this->userEmployee);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionInvitation:doCreate', [
			'subscription' => $eSubscription['id'],
			'email' => self::EMAIL_PRODUCER,
			'pickup' => SubscriptionInvitation::ALTERNATE
		]), 'l\'invitation du décor est refusée');

		$eSubscriptionInvitation = SubscriptionInvitationLib::getRunningBySubscription($eSubscription);

		$this->connect($this->userProducer);

		if($this->assertDecorPresent(\selling\CustomerLib::getByUserAndStructure($this->getUser($this->userProducer), $eStructureAmap)->empty(), 'un invité qui n\'est pas client du collectif') === FALSE) {
			return [$eStructureAmap, new SubscriptionInvitation()];
		}

		return [$eStructureAmap, $eSubscriptionInvitation];

	}

	/**
	 * Une route par porte des écrans de l'adhérent, chacune en lecture : l'accueil et sa bande, « Mes
	 * contrats », la souscription d'un contrat, les permanences, la charte, l'entrée et le pied d'un
	 * rappel. L'adhésion n'en est plus : un collectif fermé la refuse à tous
	 * (`MembershipRequest::acceptCreate()`, éprouvé par `MembershipRequestTest`). Le partage non plus :
	 * l'invitation se ferme avec le collectif (`SubscriptionInvitation::acceptAnswer()`), et son lien
	 * en dit la raison à l'invité, qui n'a souvent rien à suivre
	 * (`testTheShareLinkOfAClosedCollectiveSaysItIsClosed()`).
	 */
	private function spaceRoutes(\structure\Structure $eStructureAmap, Contract $eContract, string $key): array {

		$amap = 'amap/'.$eStructureAmap['id'];

		return [
			'l\'accueil' => [$amap, []],
			'la bande des distributions' => [$amap.'/distribution', []],
			'la souscription du contrat' => [$amap.'/contrats/'.$eContract['id'].'/souscrire', []],
			'les permanences' => [$amap.'/permanences', []],
			'la charte' => [$amap.'/charte', []],
			'l\'entrée' => [$amap.'/entrer', []],
			'le pied d\'un rappel' => [$amap.'/rappels/arreter', ['key' => $key]]
		];

	}

	/** Ce que répond une porte des écrans de l'adhérent qui refuse (`CustomerLib::validateSpace()`). */
	private function spaceRefused(\structure\Structure $eStructureAmap): array {
		return [\RedirectAction::class, HomeUi::urlClosed($eStructureAmap)];
	}

	/**
	 * Ce que répond chaque route, par son nom, et l'adresse où elle mène quand elle redirige. Un refus qui ne vient pas d'une porte nommée porte sa
	 * trace d'appel, dont les numéros de ligne changent d'une visite à l'autre : seul son message se
	 * compare.
	 */
	private function visit(array $routes): array {

		$results = [];

		foreach($routes as $route => [$path, $get]) {

			$result = $this->redirection($path, $get, 'GET');

			if(is_string($result)) {
				$results[$route] = [\RedirectAction::class, $result];
				continue;
			}

			[$action, $reason] = $result;

			if($reason !== NULL and preg_match('/\[01m(.+?)\[00m/', $reason, $match)) {
				$reason = $match[1];
			}

			$results[$route] = [$action, $reason];

		}

		return $results;

	}

	/**
	 * La scène de la souscription, l'adhérente du collectif liée au compte `userEmployee`, et ce que
	 * son formulaire poste.
	 */
	private function closedScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		return [$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds())];

	}

	/** La cible d'une reconduction, posée comme `ContractRenewTest` la pose : de la deuxième à la dernière date de la source. */
	private function renewalTarget(Contract $eContractFrom, \product\Product $eProduct, \Collection $cDistribution): Contract {

		$eProducer = $this->producer($eContractFrom);

		$eContractTo = $this->contract(
			$eProducer,
			$this->getDeliveryDate($this->nth($cDistribution, 1)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$this->line($eContractTo, $eProduct, ContractProductLib::getByContract($eContractFrom)->first()['catalog']);
		$this->open($eContractTo);

		return ContractLib::getByProducerAndId($eProducer, $eContractTo['id']);

	}

	private function reread(Subscription $eSubscription): Subscription {
		return SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
	}

	/** Le corps du panneau de reconduction, tel que la page l'a préparé. */
	private function renewPanel(Contract $eContract): string {

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/contract:renew', ['id' => $eContract['id']], 'GET'));

		return new ContractUi()->renew($data->e, $data->cContractSource, $data->eContractSource, $data->cSubscriptionSource, $data->refusal, $data->placesLeft)->body;

	}

	/** La page du contrat chez le producteur, où le suivi des invitations offre les relances. */
	private function renewalTab(Contract $eContract): string {

		$this->connect($this->userProducer);

		return $this->renderView(
			'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'],
			'amap/contract',
			'/ferme/{id}/amap/{amap}/contrats/{contract@int}'
		);

	}

	/**
	 * Ce qu'un envoi d'invitation écrit avant de partir : la date d'invitation et la réponse de chaque
	 * brouillon, et les invitations à rejoindre le collectif de chaque fiche.
	 */
	private function renewalTraces(\structure\Structure $eStructureAmap, array $drafts, array $customers): array {

		$traces = [];

		foreach($drafts as $name => $id) {

			$eSubscription = Subscription::model()
				->select(['invitedAt', 'declinedAt'])
				->whereId($id)
				->get();

			$cInvite = \structure\Invite::model()
				->select(['id', 'status', 'expiresAt'])
				->whereStructure($eStructureAmap)
				->whereId('IN', \selling\CustomerInvite::model()->select('invite')->whereCustomer($customers[$name])->getSql())
				->sort(['id' => SORT_ASC])
				->getCollection();

			$invites = [];

			foreach($cInvite as $eInvite) {
				$invites[] = [$eInvite['id'], $eInvite['status'], $eInvite['expiresAt']];
			}

			$traces[$name] = [$eSubscription['invitedAt'], $eSubscription['declinedAt'], $invites];

		}

		return $traces;

	}

	/** Les cartes des demandes qui attendent le producteur du contrat, comme son accueil les rend. */
	private function requestCards(Contract $eContract): string {
		return new SubscriptionRequestUi()->getProducer(SubscriptionRequestLib::getWaitingByProducer(ProducerLib::getById($eContract['producer']['id'], Producer::getSelection())));
	}

	/** L'onglet Liste d'attente du contrat, que le producteur connecté ouvre. */
	private function waitingTab(Contract $eContract): string {

		return $this->renderView(
			'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/attente',
			'amap/contract',
			'/ferme/{id}/amap/{amap}/contrats/{contract@int}/attente'
		);

	}

	private function request(SubscriptionRequest $eSubscriptionRequest): SubscriptionRequest {
		return SubscriptionRequestLib::getById($eSubscriptionRequest['id'], SubscriptionRequest::getSelection());
	}

	private function setStatus(\structure\Structure $eStructureAmap, string $status): void {

		// En direct, comme `SubscriptionInvitationHomeTest` : `StructureLib::close()` est le geste d'un
		// écran qui ne se joue pas dans la transaction d'un test, et `build()` n'aurait rien à vérifier
		// sur un statut que le test veut exactement.
		\structure\Structure::model()->update($eStructureAmap, ['status' => $status]);

	}

	/**
	 * Ce que rend le geste, et ce qu'il a écrit en base. Un refus `NotAction` écrit sa trace dans le
	 * journal de dev (`ErrorPhpLib::handleProduction()`, trois insertions), que les compteurs de la
	 * session ne distinguent pas d'une écriture du produit : le journal se tait le temps du geste.
	 * Il ne nomme alors plus la porte qui refuse, d'où le seul nom de la classe de l'action rendu ici.
	 */
	private function writing(\Closure $gesture): array {

		\dev\ErrorPhpLib::doNothingFromError(TRUE);

		try {

			$writes = $this->writes();
			$result = $gesture();

			return [$result, $this->writes() - $writes];

		} finally {
			\dev\ErrorPhpLib::doNothingFromError(FALSE);
		}

	}

	/** Les écritures de la session MySQL depuis son ouverture, toutes tables confondues. */
	private function writes(): int {

		$writes = 0;

		foreach(Subscription::model()->pdo()->query('SHOW SESSION STATUS WHERE Variable_name IN ("Com_insert", "Com_insert_select", "Com_update", "Com_update_multi", "Com_delete", "Com_delete_multi", "Com_replace")') as $row) {
			$writes += (int)$row['Value'];
		}

		return $writes;

	}

	/**
	 * Le bloc des adhérents du contrat, rendu comme la vue l'appelle sur ce que la page a préparé :
	 * même raison que `SubscriptionEnrollTest::renderSubscriptions()`, deux fichiers de vues déclarent
	 * `updateProduct`.
	 */
	private function renderSubscriptions(string $url): string {

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction($url, [], 'GET'));

		return new ContractUi()->getSubscriptions($data->eStructure, $data->eContract, $data->side);

	}

}
?>
