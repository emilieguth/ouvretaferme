<?php
namespace amap;

/**
 * Souscrire en un envoi aux contrats qui repartent, cochés dans « Mes contrats »
 * (`subscription:doSubscribeSelection`), tout ou rien : chaque contrat se juge avant la moindre écriture, et le refus de l'un laisse les autres
 * sans souscription, son message rangé sous l'identifiant de son contrat.
 *
 * Ce qui s'y prouve, par les routes :
 * 1. deux contrats de deux producteurs se souscrivent d'un envoi, signés, et l'envoi mène au retour
 *    qui les nomme ;
 * 2. deux contrats d'un même producteur, chez qui l'adhérente n'a pas encore de fiche, en partagent
 *    une seule ;
 * 3. le second contrat complet refuse l'envoi entier, sous `customer[<second>]`, sans fiche créée chez
 *    le producteur du premier ni place prise dans sa liste d'attente ;
 * 4. une commande par date sans aucune case refuse l'envoi entier, sous `kept[<contrat>]` ;
 * 5. sans la cotisation que le collectif exige, chaque contrat porte son refus ;
 * 6. un contrat dont la souscription est close reste dans l'envoi et le refuse sous `contract[<id>]` ;
 * 7. un contrat se juge sous sa clé, quel que soit le contrat posté sous elle ;
 * 8. sur un collectif fermé, chaque contrat refuse l'envoi sous `contract[<id>]` (`acceptCreate()`) ;
 * 9. un contrat que le collectif ne publie pas n'a pas de section, et l'envoi est introuvable ;
 * 10. une sélection qui répète le même contrat n'en fait qu'un, et mène à son formulaire ;
 * 11. le formulaire pose l'engagement de chaque contrat, et l'adhésion trop courte se renouvelle une
 *    seule fois pour tout l'envoi ;
 * 12. l'accueil propose les autres contrats ouverts à l'adhérente qui en tient déjà un ;
 * 13. l'envoi sans la case des conditions est refusé sous `acceptConditions.selection`, le refus qui
 *    nomme chaque contrat, et rien ne s'écrit ;
 * 14. un contrat complet passe après ceux qui ont une place sur la liste des contrats ;
 * 15. le total de l'envoi est la somme des sections, et il n'y en a plus dès qu'une section n'a pas de
 *    montant ;
 * 16. avec plusieurs contrats ouverts, le sachet de chacun mène au formulaire de son seul contrat, et
 *    « Mes contrats » ne propose aucun geste pour en choisir plusieurs (décidé le
 *    2026-12-07) ;
 * 17. la case des conditions ne se demande que si un contrat de l'envoi en porte, et ne signe que les
 *    siennes ; sans conditions nulle part, l'envoi passe sans elle.
 *
 * Décor : `SubscriptionFixtureTest`, un second contrat ouvert sur la même saison, et Lison, adhérente
 * qui a son compte.
 *
 * Lancement : dev/test package=amap file=SubscriptionSelection
 */
class SubscriptionSelectionTest extends SubscriptionFixtureTest {

	public function testTwoContractsAreSubscribedInOneSending(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eContractSecond, $eProductSecond, $eCustomer] = $this->selectionScene();

		$input = $this->input($eStructureAmap, $ePoint, [
			[$eContract, $eProduct, $cDistribution->getIds()],
			[$eContractSecond, $eProductSecond, $cDistribution->getIds()]
		]);

		$this->assertEquals(
			SubscriptionUi::urlSubscribed($eStructureAmap, [$eContract['id'], $eContractSecond['id']]),
			$this->redirection('amap/subscription:doSubscribeSelection', $input),
			'l\'envoi de deux contrats ne mène pas au retour qui les nomme'
		);

		$this->assertEquals(Subscription::SIGNED, $this->subscriptionOf($eContract, $eCustomer)['status'], 'le premier contrat n\'est pas souscrit signé');
		$this->assertEquals(Subscription::SIGNED, $this->subscriptionOf($eContractSecond, $eCustomer)['status'], 'le second contrat n\'est pas souscrit signé');

		$this->forgetSeed();

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats', ['subscribed' => [$eContract['id'], $eContractSecond['id']]]);

		$this->assertEquals(2, $data->cSubscriptionSubscribed->count(), 'le retour ne nomme pas les deux souscriptions');
		$this->assertTrue($data->subscribedFrom !== NULL, 'le retour ne dit pas la première distribution');

	}

	public function testTwoContractsOfOneProducerShareTheCustomerTheyCreate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eContractSecond, $eProductSecond, $eCustomer] = $this->selectionScene(sameProducer: TRUE);

		$this->assertEquals(0, \selling\Customer::model()->whereUser($eCustomer['user'])->whereStructure($this->getStructure($this->structureFirst))->count(), 'témoin : Lison a déjà une fiche chez le producteur');

		$input = $this->input($eStructureAmap, $ePoint, [
			[$eContract, $eProduct, $cDistribution->getIds()],
			[$eContractSecond, $eProductSecond, $cDistribution->getIds()]
		]);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscription:doSubscribeSelection', $input), 'l\'envoi de deux contrats d\'un même producteur est refusé');

		$eCustomerProducer = $this->customerProducer($this->subscriptionOf($eContract, $eCustomer));

		$this->assertTrue($eCustomerProducer->notEmpty(), 'la première souscription n\'a pas de fiche chez le producteur');
		$this->assertEquals($eCustomerProducer['id'], $this->customerProducer($this->subscriptionOf($eContractSecond, $eCustomer))['id'], 'les deux souscriptions d\'un même producteur ne partagent pas la fiche');
		$this->assertEquals(1, \selling\Customer::model()->whereUser($eCustomer['user'])->whereStructure($this->getStructure($this->structureFirst))->count(), 'l\'envoi crée plus d\'une fiche chez le producteur');

	}

	public function testAFullSecondContractRefusesTheWholeSending(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eContractSecond, $eProductSecond, $eCustomer] = $this->selectionScene();

		$this->assertTrue($eContract['id'] < $eContractSecond['id'], 'témoin : le contrat complet n\'est pas le second de l\'envoi');

		$this->connect($this->userProducer);
		$this->tune($eContractSecond, ['places' => 1]);
		$this->engage($eStructureAmap, $eContractSecond, $this->customer($eStructureAmap, 'Odile'), $eProductSecond, $ePoint, $cDistribution);

		// Lison attend une place du premier contrat : l'envoi signé la lui ferait prendre
		// (`ContractWaitingLib::take()`).
		ContractWaitingLib::create(ContractWaitingLib::getNew($eContract, $eCustomer));

		$this->connect($this->userEmployee);

		$customersProducer = $this->customersProducer($eContract);

		$fails = $this->fails($this->input($eStructureAmap, $ePoint, [
			[$eContract, $eProduct, $cDistribution->getIds()],
			[$eContractSecond, $eProductSecond, $cDistribution->getIds()]
		]));

		$this->assertTrue(in_array(['Subscription::contract.full', 'customer['.$eContractSecond['id'].']'], $fails, TRUE), 'le contrat complet ne refuse pas l\'envoi sous sa section ('.json_encode($fails).')');
		$this->assertEquals([], array_filter($fails, fn(array $fail) => str_contains($fail[1], '['.$eContract['id'].']')), 'le premier contrat, qui a des places, porte un refus');

		$this->assertTrue($this->subscriptionOf($eContract, $eCustomer)->empty(), 'le premier contrat est souscrit alors que l\'envoi est refusé');
		$this->assertTrue($this->subscriptionOf($eContractSecond, $eCustomer)->empty(), 'le contrat complet est souscrit');

		$this->assertEquals($customersProducer, $this->customersProducer($eContract), 'l\'envoi refusé crée la fiche de Lison chez le producteur du premier contrat');
		$this->assertTrue(ContractWaitingLib::getActiveByContractAndCustomer($eContract, $eCustomer)->notEmpty(), 'l\'envoi refusé fait prendre à Lison sa place dans la liste d\'attente du premier contrat');

	}

	public function testAnOrderWithoutAnyCellRefusesTheWholeSending(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eContractSecond, , $eCustomer] = $this->selectionScene();

		$this->connect($this->userProducer);
		$this->tune($eContractSecond, ['profile' => Contract::ORDER_BY_DATE]);
		$this->connect($this->userEmployee);

		$input = $this->input($eStructureAmap, $ePoint, [
			[$eContract, $eProduct, $cDistribution->getIds()]
		]);

		// La grille vide : le contrat est posté avec son point, sans aucune case.
		$input['contract'][$eContractSecond['id']] = $eContractSecond['id'];
		$input['shopPoint'][$eContractSecond['id']] = $ePoint['id'];

		$fails = $this->fails($input);

		$this->assertTrue(in_array(['Subscription::dates.minimum', 'kept['.$eContractSecond['id'].']'], $fails, TRUE), 'la commande par date sans case ne refuse pas l\'envoi sous sa grille ('.json_encode($fails).')');

		$this->assertTrue($this->subscriptionOf($eContract, $eCustomer)->empty(), 'le panier de saison est souscrit alors que l\'envoi est refusé');
		$this->assertTrue($this->subscriptionOf($eContractSecond, $eCustomer)->empty(), 'la commande par date sans case est souscrite');

	}

	public function testWithoutMembershipEachContractCarriesItsRefusal(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eContractSecond, $eProductSecond, $eCustomer] = $this->selectionScene();

		$this->connect(self::USER);
		$this->configureMembership($eStructureAmap, ['membership'], 25.0);
		$this->connect($this->userEmployee);

		$fails = $this->fails($this->input($eStructureAmap, $ePoint, [
			[$eContract, $eProduct, $cDistribution->getIds()],
			[$eContractSecond, $eProductSecond, $cDistribution->getIds()]
		]));

		$this->assertTrue(in_array(['Subscription::customer.membership', 'customer['.$eContract['id'].']'], $fails, TRUE), 'le premier contrat ne porte pas le refus de la cotisation ('.json_encode($fails).')');
		$this->assertTrue(in_array(['Subscription::customer.membership', 'customer['.$eContractSecond['id'].']'], $fails, TRUE), 'le second contrat ne porte pas le refus de la cotisation ('.json_encode($fails).')');

		$this->assertTrue($this->subscriptionOf($eContract, $eCustomer)->empty(), 'un contrat est souscrit sans la cotisation');
		$this->assertTrue($this->subscriptionOf($eContractSecond, $eCustomer)->empty(), 'un contrat est souscrit sans la cotisation');

	}

	public function testAContractNoLongerSubscribableStaysInTheSendingAndRefusesIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eContractSecond, $eProductSecond, $eCustomer] = $this->selectionScene();

		// Commencé et fermé aux entrées en cours de saison : publié, il ne se souscrit plus
		// (`SubscriptionLib::isSubscribable()`).
		$this->connect($this->userProducer);
		$this->tune($eContractSecond, ['startAt' => $this->day(-1), 'subscriptionLate' => Contract::DENIED]);
		$this->connect($this->userEmployee);

		$fails = $this->fails($this->input($eStructureAmap, $ePoint, [
			[$eContract, $eProduct, $cDistribution->getIds()],
			[$eContractSecond, $eProductSecond, $cDistribution->getIds()]
		]));

		$this->assertTrue(in_array(['Subscription::contract.subscribable', 'contract['.$eContractSecond['id'].']'], $fails, TRUE), 'le contrat qui ne se souscrit plus ne refuse pas l\'envoi sous sa section ('.json_encode($fails).')');

		$this->assertTrue($this->subscriptionOf($eContract, $eCustomer)->empty(), 'le premier contrat est souscrit alors que l\'envoi est refusé');

	}

	public function testAContractIsJudgedUnderItsOwnKeyWhateverIsPosted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eContractSecond, $eProductSecond, $eCustomer] = $this->selectionScene();

		$this->connect($this->userProducer);
		$this->tune($eContractSecond, ['startAt' => $this->day(-1), 'subscriptionLate' => Contract::DENIED]);
		$this->connect($this->userEmployee);

		// Un envoi forgé nomme sous la clé du contrat fermé le contrat encore ouvert : c'est sur la clé
		// que la souscription s'écrirait, c'est donc elle qui se juge.
		$input = $this->input($eStructureAmap, $ePoint, [
			[$eContract, $eProduct, $cDistribution->getIds()],
			[$eContractSecond, $eProductSecond, $cDistribution->getIds()]
		]);

		$input['contract'][$eContractSecond['id']] = $eContract['id'];

		$fails = $this->fails($input);

		$this->assertTrue(in_array(['Subscription::contract.subscribable', 'contract['.$eContractSecond['id'].']'], $fails, TRUE), 'le contrat fermé n\'est pas jugé sous sa clé quand l\'envoi en nomme un autre ('.json_encode($fails).')');

		$this->assertTrue($this->subscriptionOf($eContractSecond, $eCustomer)->empty(), 'le contrat fermé est souscrit par un envoi forgé');
		$this->assertTrue($this->subscriptionOf($eContract, $eCustomer)->empty(), 'le premier contrat est souscrit alors que l\'envoi est refusé');

	}

	public function testOnAClosedCollectiveEachContractRefusesTheSending(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eContractSecond, $eProductSecond, $eCustomer] = $this->selectionScene();

		// La fermeture se lit sur le collectif (`Contract::acceptNewSubscription()`), donc les deux
		// contrats la partagent. En direct, comme `AmapCloseTest` : `StructureLib::close()` est le
		// geste d'un écran, et `build()` n'aurait rien à vérifier sur un statut que le test veut
		// exactement.
		\structure\Structure::model()->update($eStructureAmap, ['status' => \structure\Structure::CLOSED]);

		$fails = $this->fails($this->input($eStructureAmap, $ePoint, [
			[$eContract, $eProduct, $cDistribution->getIds()],
			[$eContractSecond, $eProductSecond, $cDistribution->getIds()]
		]));

		foreach([$eContract, $eContractSecond] as $eContractSelected) {
			$this->assertTrue(in_array(['Subscription::closed', 'contract['.$eContractSelected['id'].']'], $fails, TRUE), 'le collectif fermé ne refuse pas le contrat '.$eContractSelected['id'].' sous sa section ('.json_encode($fails).')');
			$this->assertTrue($this->subscriptionOf($eContractSelected, $eCustomer)->empty(), 'le contrat '.$eContractSelected['id'].' est souscrit sur un collectif fermé');
		}

	}

	public function testAContractTheCollectiveDoesNotPublishIsNotFound(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eContractSecond, $eProductSecond, $eCustomer] = $this->selectionScene();

		// Un brouillon du même producteur : aucun adhérent ne le lit.
		$this->connect(self::USER);

		$eContractDraft = $this->contract(
			$this->producer($eContract),
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$this->connect($this->userEmployee);

		$input = $this->input($eStructureAmap, $ePoint, [
			[$eContract, $eProduct, $cDistribution->getIds()],
			[$eContractDraft, $eProduct, $cDistribution->getIds()]
		]);

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/subscription:doSubscribeSelection', $input)[0], 'un contrat que le collectif ne publie pas reçoit une section');
		$this->assertTrue($this->subscriptionOf($eContract, $eCustomer)->empty(), 'le contrat publié est souscrit alors que l\'envoi est introuvable');

	}

	public function testARepeatedContractIsSelectedOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract] = $this->selectionScene();

		$this->forgetSeed();

		$this->assertEquals(
			SubscriptionUi::urlSubscribe($eStructureAmap, $eContract),
			$this->redirection('amap/'.$eStructureAmap['id'].'/contrats/souscrire', ['id' => $eStructureAmap['id'], 'selection' => [$eContract['id'], $eContract['id']]], 'GET'),
			'une sélection qui répète le même contrat ne mène pas à son formulaire'
		);

	}

	public function testTheFormCarriesEachEngagementAndRenewsTheMembershipOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eContractSecond, $eProductSecond, $eCustomer] = $this->selectionScene();

		$this->connect(self::USER);

		// Au plus 2 absences sur 8 : la section retient au moins 6 dates.
		$this->tune($eContract, ['absencesMax' => 2]);
		$this->configureMembership($eStructureAmap, ['membership'], 25.0);
		$this->membership($eStructureAmap, $eCustomer, $this->day(10));

		$this->connect($this->userEmployee);

		$this->forgetSeed();

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats/souscrire', ['id' => $eStructureAmap['id'], 'selection' => [$eContract['id'], $eContractSecond['id']]]);

		$this->assertEquals([$eContract['id'], $eContractSecond['id']], $data->cSubscription->getKeys(), 'le formulaire ne pose pas une section par contrat choisi');
		$this->assertEquals(6, $data->cSubscription[$eContract['id']]['minimum'], 'la section ne pose pas les dates que le maximum d\'absences du contrat laisse au moins');
		$this->assertEquals(NULL, $data->cSubscription[$eContractSecond['id']]['minimum'], 'la section pose un minimum de dates sur un contrat qui ne limite pas les absences');
		$this->assertTrue($data->eMembershipRenewal->notEmpty(), 'le formulaire ne propose pas de renouveler l\'adhésion qui ne couvre pas la saison');

		$input = $this->input($eStructureAmap, $ePoint, [
			[$eContract, $eProduct, $cDistribution->getIds()],
			[$eContractSecond, $eProductSecond, $cDistribution->getIds()]
		]) + $this->renewalChoice($data->eMembershipRenewal);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscription:doSubscribeSelection', $input), 'l\'envoi qui renouvelle l\'adhésion est refusé');

		$this->assertEquals(2, Membership::model()->whereCustomer($eCustomer)->whereStatus(Membership::VALID)->count(), 'l\'envoi de deux contrats ne renouvelle pas l\'adhésion une seule fois');

	}

	public function testTheHomeOffersTheOtherContractsToAMemberWhoHoldsOne(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eContractSecond, $eProductSecond] = $this->selectionScene();

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $this->customerOnline($eStructureAmap), $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent()), 'témoin : Lison ne souscrit pas le premier contrat');

		$this->forgetSeed();

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats');

		$this->assertFalse($data->cContractOpen->offsetExists($eContract['id']), 'l\'accueil propose le contrat que Lison tient');
		$this->assertTrue($data->cContractOpen->offsetExists($eContractSecond['id']), 'l\'accueil ne propose pas l\'autre contrat ouvert à Lison, qui en tient un');

	}

	public function testWithoutTheConditionsTheSendingIsRefusedForEachContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eContractSecond, $eProductSecond, $eCustomer] = $this->selectionScene();

		$this->tune($eContract, ['conditions' => '<main><p>Paniers retirés avant 19h30</p></main>']);
		$this->tune($eContractSecond, ['conditions' => '<main><p>Œufs consignés</p></main>']);

		$input = $this->input($eStructureAmap, $ePoint, [
			[$eContract, $eProduct, $cDistribution->getIds()],
			[$eContractSecond, $eProductSecond, $cDistribution->getIds()]
		]);

		unset($input['acceptConditions']);

		$fails = $this->fails($input);

		$this->assertEquals([['Subscription::acceptConditions.selection', 'acceptConditions']], array_values(array_filter($fails, fn(array $fail) => str_starts_with($fail[0], 'Subscription::acceptConditions'))), 'la case des conditions n\'est pas refusée une seule fois, pour chaque contrat ('.json_encode($fails).')');

		$this->assertTrue($this->subscriptionOf($eContract, $eCustomer)->empty(), 'le premier contrat est souscrit sans les conditions');
		$this->assertTrue($this->subscriptionOf($eContractSecond, $eCustomer)->empty(), 'le second contrat est souscrit sans les conditions');

	}

	/**
	 * La case des conditions ne se demande que si un contrat de l'envoi en porte, et ne signe que
	 * celles-là : sans conditions nulle part, l'envoi passe sans la case et le formulaire ne l'a pas.
	 */
	public function testTheConditionsBoxCoversOnlyTheContractsThatHaveSome(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eContractSecond, $eProductSecond, $eCustomer] = $this->selectionScene();

		$form = fn() => $this->renderView('amap/'.$eStructureAmap['id'].'/contrats/souscrire', 'amap/subscription', '/amap/{id@int}/contrats/souscrire', ['selection' => [$eContract['id'], $eContractSecond['id']]]);

		$this->assertFalse(str_contains($form(), 'name="acceptConditions"'), 'le formulaire demande d\'accepter des conditions qu\'aucun contrat ne porte');

		$this->tune($eContractSecond, ['conditions' => '<main><p>Œufs consignés</p></main>']);

		$this->assertTrue(str_contains($form(), 'name="acceptConditions"'), 'le formulaire ne demande pas d\'accepter les conditions du second contrat');

		$input = $this->input($eStructureAmap, $ePoint, [
			[$eContract, $eProduct, $cDistribution->getIds()],
			[$eContractSecond, $eProductSecond, $cDistribution->getIds()]
		]);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscription:doSubscribeSelection', $input), 'l\'envoi avec la case cochée est refusé');

		$accepted = fn(Contract $eContract) => (bool)Subscription::model()->select('acceptConditions')->whereContract($eContract)->whereCustomer($eCustomer)->get()['acceptConditions'];

		$this->assertFalse($accepted($eContract), 'la souscription du contrat sans conditions affirme leur acceptation');
		$this->assertTrue($accepted($eContractSecond), 'la souscription du contrat qui en porte n\'en garde pas l\'acceptation');

	}

	/**
	 * Le point ne se choisit pas dans l'envoi groupé (décidé le 2026-11-21) : sur une AMAP de deux
	 * points, chaque section pose en caché le point par défaut, ici le second, choisi par le bureau.
	 */
	public function testEachSectionPostsTheDefaultPoint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , , , $eContractSecond] = $this->selectionScene();

		$this->connect(self::USER);

		$ePointSecond = new \shop\Point([
			'structure' => $eStructureAmap,
			'type' => \shop\Point::PLACE,
			'mode' => NULL,
			'slotStart' => NULL,
			'slotEnd' => NULL
		]);

		$fw = new \FailWatch();

		// Le nom change à chaque lancement : la transaction défait la ligne, pas l'unique sur le nom. Il
		// vient après celui du premier point, les points servis se rangeant par nom : le premier servi
		// n'est pas le point par défaut.
		$ePointSecond->build(\shop\PointLib::getPropertiesCreate()($ePointSecond), [
			'name' => 'zzTest Verger '.uniqid(),
			'address' => 'Place du Marché',
			'place' => '69670 Vaugneray'
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('point refusé : '.json_encode($fw->get())));

		\shop\PointLib::create($ePointSecond);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/configuration:doUpdatePointDefault', ['amap' => $eStructureAmap['id'], 'pointDefault' => $ePointSecond['id']]), 'témoin : le second point ne devient pas le point par défaut');

		$this->connect($this->userEmployee);

		$form = $this->renderView('amap/'.$eStructureAmap['id'].'/contrats/souscrire', 'amap/subscription', '/amap/{id@int}/contrats/souscrire', ['selection' => [$eContract['id'], $eContractSecond['id']]]);

		foreach([$eContract, $eContractSecond] as $eContractSection) {

			// Le champ se cherche par ses attributs, dans n'importe quel ordre : `name` et `value` sont
			// ce que la section poste.
			preg_match_all('/<(?:input|select)\b[^>]*\bname="shopPoint\['.$eContractSection['id'].'\]"[^>]*>/', $form, $matches);

			$this->assertEquals(1, count($matches[0]), 'la section du contrat '.$eContractSection['id'].' ne porte pas un seul champ du point');
			$this->assertTrue(
				str_starts_with($matches[0][0] ?? '', '<input') and
				str_contains($matches[0][0], 'type="hidden"') and
				str_contains($matches[0][0], 'value="'.$ePointSecond['id'].'"'),
				'la section du contrat '.$eContractSection['id'].' propose de choisir le point, ou ne poste pas le point par défaut'
			);

		}

	}

	/** Sans conditions sur aucun contrat, l'envoi passe sans la case. */
	public function testWithoutAnyConditionsTheSendingNeedsNoBox(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eContractSecond, $eProductSecond, $eCustomer] = $this->selectionScene();

		$input = $this->input($eStructureAmap, $ePoint, [
			[$eContract, $eProduct, $cDistribution->getIds()],
			[$eContractSecond, $eProductSecond, $cDistribution->getIds()]
		]);

		unset($input['acceptConditions']);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscription:doSubscribeSelection', $input), 'l\'envoi demande des conditions qu\'aucun contrat ne porte');

		$this->assertTrue($this->subscriptionOf($eContract, $eCustomer)->notEmpty(), 'le premier contrat n\'est pas souscrit');
		$this->assertTrue($this->subscriptionOf($eContractSecond, $eCustomer)->notEmpty(), 'le second contrat n\'est pas souscrit');

	}

	public function testAFullContractComesAfterTheOthersOnTheList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eContractSecond] = $this->selectionScene();

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats');
		$contracts = array_values(array_intersect($data->cContractOpen->getKeys(), [$eContract['id'], $eContractSecond['id']]));

		$this->assertEquals([$eContract['id'], $eContractSecond['id']], $contracts, 'témoin : le premier contrat ne précède pas le second tant que les deux ont des places');

		$this->connect($this->userProducer);
		$this->tune($eContract, ['places' => 1]);
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Odile'), $eProduct, $ePoint, $cDistribution);
		$this->connect($this->userEmployee);

		$this->forgetSeed();

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats');
		$contracts = array_values(array_intersect($data->cContractOpen->getKeys(), [$eContract['id'], $eContractSecond['id']]));

		$this->assertEquals([$eContractSecond['id'], $eContract['id']], $contracts, 'le contrat complet ne passe pas après celui qui a une place');

	}

	public function testTheSendingTotalIsTheSumOfItsSections(): void {

		$this->assertEquals(37.5, SubscriptionLib::getSelectionAmount([12.5, 25.0]), 'le total n\'est pas la somme des sections');
		$this->assertEquals(0.3, SubscriptionLib::getSelectionAmount([0.1, 0.2]), 'le total n\'est pas arrondi au centime');
		$this->assertTrue(SubscriptionLib::getSelectionAmount([12.5, NULL]) === NULL, 'une section sans montant laisse un total partiel');

	}

	public function testEachOpenContractLeadsToItsOwnForm(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , , , $eContractSecond] = $this->selectionScene();

		$this->forgetSeed();

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats');

		$this->assertTrue($data->cContractOpen->offsetExists($eContract['id']) and $data->cContractOpen->offsetExists($eContractSecond['id']), 'témoin : les deux contrats du décor ne sont pas à rejoindre');

		$contracts = new SubscriptionUi()->getContractsOpen($data->eStructure, $data->cContractOpen, $data->membershipMissing, $data->eConfiguration, $data->cSubscriptionSubscribed);

		$this->assertEquals($data->cContractOpen->count(), substr_count($contracts, '>'.s("M'inscrire").'</a>'), 'un contrat ouvert ne porte pas son « M\'inscrire »');

		foreach([$eContract, $eContractSecond] as $eContractOpen) {
			$this->assertTrue(str_contains($contracts, 'href="'.SubscriptionUi::urlSubscribe($eStructureAmap, $eContractOpen).'"'), 'le sachet de '.$eContractOpen['name'].' ne mène pas au formulaire de son contrat');
		}

		$this->assertFalse(str_contains($contracts, '/contrats/souscrire'), 'un sachet mène au formulaire de plusieurs contrats');
		$this->assertFalse(str_contains($contracts, 'selection'), 'la liste garde un geste qui choisit des contrats');
		$this->assertFalse(str_contains($contracts, s("Ajouter")), 'un sachet garde le geste qui l\'ajoute au panier');
		$this->assertFalse(str_contains($contracts, s("Contrats choisis")), 'la liste garde le panier des contrats choisis');

	}

	/**
	 * La scène de la souscription, un second contrat ouvert sur la même saison, chez le second
	 * producteur du décor ou chez le premier, et Lison, adhérente qui a son compte, connectée.
	 */
	private function selectionScene(bool $sameProducer = FALSE): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(8, 12.5);

		$this->connect(self::USER);

		if($sameProducer) {
			$eStructureProducer = $this->getStructure($this->structureFirst);
			$eProducer = $this->producer($eContract);
		} else {
			$eStructureProducer = $this->getStructure($this->structureSecond);
			$eProducer = $this->link($this->structureSecond);
			$this->hold($eProducer, $cDistribution, ...array_values(iterator_to_array($cDistribution)));
		}

		$eContractSecond = $this->contract(
			$eProducer,
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$eCatalog = $this->ownCatalog($this->shop($eStructureAmap), $eStructureProducer);
		$eProductSecond = $this->product(4.0, $eStructureProducer);

		$this->offer($eCatalog, $eProductSecond, $eStructureProducer);
		$this->line($eContractSecond, $eProductSecond, $eCatalog);
		$this->open($eContractSecond);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		return [$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, ContractLib::getById($eContractSecond['id'], Contract::getSelection()), $eProductSecond, \selling\CustomerLib::getById($eCustomer['id'])];

	}

	/**
	 * Ce que le formulaire de plusieurs contrats poste : chaque champ d'une section rangé sous
	 * l'identifiant de son contrat, et l'engagement une seule fois. Pas de `customer` : la route
	 * engage la fiche de qui est connecté, quoi qu'on poste.
	 */
	private function input(\structure\Structure $eStructureAmap, \shop\Point $ePoint, array $sections): array {

		$input = [
			'id' => $eStructureAmap['id'],
			'contract' => [],
			'product' => [],
			'number' => [],
			'shopPoint' => [],
			'kept' => []
		] + $this->consent();

		foreach($sections as [$eContract, $eProduct, $kept]) {

			$contract = $eContract['id'];

			$input['contract'][$contract] = $contract;
			$input['product'][$contract] = $eProduct['id'];
			$input['number'][$contract] = 1;
			$input['shopPoint'][$contract] = $ePoint['id'];
			$input['kept'][$contract] = $kept;

		}

		return $input;

	}

	/** Les refus de l'envoi, chacun par son nom et le champ sous lequel il se pose. */
	private function fails(array $input): array {

		$action = $this->executePageAction('amap/subscription:doSubscribeSelection', $input);

		if(($action instanceof \FailAction) === FALSE) {
			throw new \Exception('l\'envoi n\'est pas refusé ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		}

		$fw = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);

		return array_map(fn(array $fail) => [$fail[0], $fail[2]], $fw->format());

	}

	/** La fiche de Lison au collectif, telle que la route la lit pour qui est connecté. */
	private function customerOnline(\structure\Structure $eStructureAmap): \selling\Customer {
		return \selling\CustomerLib::getByUserAndStructure(\user\ConnectionLib::getOnline(), $eStructureAmap);
	}

	/** La souscription de cette fiche à ce contrat, vide quand il n'y en a pas. */
	private function subscriptionOf(Contract $eContract, \selling\Customer $eCustomer): Subscription {

		return Subscription::model()
			->select(['id', 'status'])
			->whereContract($eContract)
			->whereCustomer($eCustomer)
			->get();

	}

	/** Les fiches du compte de Lison chez le producteur du contrat. */
	private function customersProducer(Contract $eContract): int {

		return \selling\Customer::model()
			->whereUser($this->getUser($this->userEmployee))
			->whereStructure($eContract['producer']['producer'])
			->count();

	}

	private function customerProducer(Subscription $eSubscription): \selling\Customer {

		return Subscription::model()
			->select(['customerProducer'])
			->whereId($eSubscription)
			->get()['customerProducer'];

	}

	/**
	 * Les fonctionnalités et le montant de la cotisation, comme `SubscriptionMembershipTest`. Sans
	 * `build()`, qui ne vérifierait que l'appartenance des fonctionnalités à leur liste et le signe du
	 * montant : le décor veut un état des réglages, pas le formulaire du bureau.
	 */
	private function configureMembership(\structure\Structure $eStructureAmap, array $features, ?float $amount): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = $features;

		ConfigurationLib::update($eConfiguration, ['features']);

		$this->setMembershipPrice($eStructureAmap, $amount);

		// `ConfigurationLib::getByStructure()` mémoïse la ligne par structure pour tout le processus.
		$this->forgetSeed();

	}

	/**
	 * Une adhésion valide d'aujourd'hui à `$endAt`, sans cotisation, comme `SubscriptionMembershipTest`.
	 * Sans `build()`, qui vérifierait la période et le montant d'un formulaire du bureau : le décor veut
	 * exactement cette fin, sans vente.
	 */
	private function membership(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer, string $endAt): void {

		$eMembership = MembershipLib::getNew($eStructureAmap, $eCustomer);
		$eMembership['amount'] = NULL;
		$eMembership['startAt'] = \Clock::date();
		$eMembership['endAt'] = $endAt;

		MembershipLib::create($eMembership);

	}

	/** Ce que la carte de l'adhésion poste quand l'adhérente garde ce qu'elle coche. */
	private function renewalChoice(Membership $eMembershipRenewal): array {

		return [
			'price' => (string)$eMembershipRenewal['eMembershipPriceChecked']['id'],
			'method' => $eMembershipRenewal['eMethodChecked']->empty() ? '' : (string)$eMembershipRenewal['eMethodChecked']['id']
		];

	}

}
?>
