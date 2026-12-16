<?php
namespace amap;

/**
 * La reconduction par l'adhérent : quand le producteur publie la copie d'un contrat
 * (`ContractLib::duplicate()`), l'adhérent qui avait signé l'original la reprend lui-même depuis
 * « Mes contrats », ou répond qu'il ne la reprend pas.
 *
 * Ce qui s'y prouve :
 * 1. la copie désigne son original, et perd ce lien quand l'original est supprimé ;
 * 2. le bloc de la saison classe chaque copie : à reprendre, pas encore publiée, écartée avec sa
 *    raison, déjà reprise, déclinée ; une fiche sans saison précédente n'a pas de bloc ;
 * 3. le formulaire de la copie s'ouvre rempli d'après la saison passée, formule comprise, et la
 *    formule reste à choisir parmi celles de la copie (Q3) ; la commande par date reprend la
 *    dernière commande sur chaque date (Q2) ; le règlement particulier suit l'adhérent (Q4) ;
 * 4. un brouillon décliné ne compte nulle part : ni dans la grille du contrat, ni dans ses
 *    souscriptions à signer, ni dans les contrats en cours de l'adhérent, ni sur la feuille ;
 * 5. un identifiant forgé ne répond pour rien et n'écrit rien, et un `renewedFrom` posté est
 *    remplacé par la valeur que le serveur dérive ;
 * 6. deux réponses qui se croisent, refus contre refus ou refus contre invitation du producteur,
 *    dans les deux ordres, n'écrivent qu'une ligne, le refus qui n'écrit rien le dit, et le refus
 *    attend le verrou du contrat ;
 * 7. l'e-mail de la saison ne part qu'une fois, et la copie ne se note annoncée qu'avec au moins un
 *    destinataire ; il ne part qu'à une copie ouverte, à sa publication ou au geste qui la rouvre, et
 *    une copie fermée puis rouverte ne l'envoie pas deux fois ;
 * 8. deux souscriptions signées sur l'original : la plus récente est reprise ;
 * 9. l'envoi groupé (`doSubscribeSelection`) reprend chaque copie sur la souscription de l'adhérent,
 *    quel que soit le `renewedFrom` posté ;
 * 10. un refus après la souscription de la copie n'écrit rien, et le dit (`continuation.answered`) ;
 * 11. la vente d'un producteur qui n'accueille plus de ligne écarte la copie de ce producteur, et
 *     d'aucun autre, la fiche sans compte retrouvant la sienne chez lui ;
 * 12. la ligne à reprendre annonce le prix et le montant que la carte « En cours », ou le formulaire
 *     d'une commande par date, porteront.
 *
 * Aucun e-mail n'atteint personne : les fiches du décor sont en example.org, et `SendLib::send()`
 * rend la main en dev pour une adresse hors de `MailSetting::$devSendOnly`.
 *
 * Décor : celui de `SubscriptionFixtureTest`. L'original est le contrat de la scène, signé par
 * Alice, dont la fiche est reliée au compte que les écrans de l'adhérent connectent. La copie reprend
 * sa période, sur les mêmes distributions. La course de verrou joue sur le décor semé pour elle
 * (`seedRace()`).
 *
 * Lancement : dev/test package=amap file=ContractContinuation
 */
class ContractContinuationTest extends SubscriptionFixtureTest {

	public function init(): void {

		parent::init();

		$this->seedRace();

	}

	public function testTheCopyKnowsItsOriginalUntilItIsDeleted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , , , , , $eContractCopy] = $this->continuationScene();

		$this->assertEquals($eContract['id'], $eContractCopy['duplicatedFrom']['id'], 'la copie ne désigne pas son original');

		// Une copie de la copie, toutes deux en brouillon : la première se supprime.
		$eContractSecond = $this->copy($eContract, open: FALSE);
		$eContractThird = $this->copy($eContractSecond, open: FALSE);

		$this->assertEquals($eContractSecond['id'], $eContractThird['duplicatedFrom']['id'], 'la copie d\'une copie ne désigne pas la sienne');

		ContractLib::delete($eContractSecond);

		$this->assertTrue($this->read($eContractThird)['duplicatedFrom']->empty(), 'la copie garde le lien vers un original supprimé');

	}

	public function testTheBlockSaysWhatEachContractBecomes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomerAlice, $eSubscriptionAlice, $eContractCopy] = $this->continuationScene(open: FALSE);

		// Une fiche sans saison précédente n'a pas de bloc.
		$eCustomerBruno = $this->customer($eStructureAmap, 'Bruno', email: 'zzcontinuation.bruno@example.org');

		$this->assertTrue($this->continued($eCustomerBruno)->empty(), 'une fiche sans saison précédente a des contrats à reprendre');

		// La copie en brouillon accompagne le bloc sans l'ouvrir.
		$cSubscriptionContinued = $this->continued($eCustomerAlice);

		$this->assertEquals([$eContractCopy['id'] => SubscriptionLib::CONTINUATION_UNPUBLISHED], $this->continuations($cSubscriptionContinued), 'la copie en brouillon n\'est pas dite à venir');
		$this->assertFalse(SubscriptionLib::hasContinuationsAnswerable($cSubscriptionContinued), 'une copie en brouillon ouvre le bloc');

		$this->open($eContractCopy);

		// Un second contrat de la saison, complet sur sa copie : la ligne reste, écartée avec sa raison.
		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$this->engage($eStructureAmap, $eContractOther, $eCustomerAlice, $eProduct, $ePoint, $cDistribution);

		$eContractOtherCopy = $this->copy($eContractOther);
		$this->tune($eContractOtherCopy, ['places' => 1]);
		$this->engage($eStructureAmap, $eContractOtherCopy, $eCustomerBruno, $eProduct, $ePoint, $cDistribution);

		$cSubscriptionContinued = $this->continued($eCustomerAlice);

		$this->assertEquals([
			$eContractCopy['id'] => SubscriptionLib::CONTINUATION_READY,
			$eContractOtherCopy['id'] => SubscriptionLib::CONTINUATION_EXCLUDED
		], $this->continuations($cSubscriptionContinued), 'le bloc ne classe pas la copie ouverte et la copie complète');

		$this->assertEquals(SubscriptionLib::RENEW_FULL, $cSubscriptionContinued[$eContractOtherCopy['id']]['renewRefusal'], 'la copie complète ne dit pas pourquoi elle est écartée');
		$this->assertTrue(SubscriptionLib::hasContinuationsAnswerable($cSubscriptionContinued), 'une copie à reprendre n\'ouvre pas le bloc');
		$this->assertEquals($eSubscriptionAlice['id'], $cSubscriptionContinued[$eContractCopy['id']]['id'], 'la ligne ne reprend pas la souscription d\'Alice');

		// L'accueil de l'adhérent porte le bloc et retire la copie de « À rejoindre ».
		$this->connect($this->userEmployee);

		$data = $this->viewData('amap/'.$eStructureAmap['id'], ['id' => $eStructureAmap['id']]);

		$this->assertTrue($data->cSubscriptionContinued->offsetExists($eContractCopy['id']), 'l\'accueil n\'a pas la ligne à reprendre');
		$this->assertFalse($data->cContractOpen->offsetExists($eContractCopy['id']), 'la copie à reprendre est aussi proposée dans « À rejoindre »');

		// Reprise, la copie quitte le bloc.
		$this->assertEquals([\RedirectAction::class, NULL], $this->subscribeCopy($eStructureAmap, $eContractCopy, $eCustomerAlice, $eProduct, $ePoint, $cDistribution), 'Alice ne reprend pas la copie');

		$this->assertEquals([
			$eContractOtherCopy['id'] => SubscriptionLib::CONTINUATION_EXCLUDED
		], $this->continuations($this->continued($eCustomerAlice)), 'la copie reprise reste dans le bloc');

	}

	public function testTheFormStartsFromLastSeasonAndTheFormulaStaysToChoose(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, , $eProduct, $ePoint, $cDistribution, $eCustomerAlice, $eSubscriptionAlice, $eContractCopy] = $this->continuationScene();

		// Q4 : une dérogation que le producteur a accordée à Alice. Écrite sans `build()` : le mode de
		// règlement d'une souscription ne se poste pas, il se règle sur la fiche par le producteur, et
		// c'est cette valeur reprise que le test veut.
		$eSubscriptionAlice['paymentMode'] = Subscription::SCHEDULE;
		Subscription::model()->select(['paymentMode'])->update($eSubscriptionAlice);

		// Q3 : la copie propose une seconde formule.
		$eProductSecond = $this->formula($eContractCopy, 5.0);

		$this->connect($this->userEmployee);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats/'.$eContractCopy['id'].'/souscrire', ['id' => $eStructureAmap['id'], 'contract' => $eContractCopy['id']]);

		$this->assertEquals($eProduct['id'], $data->eSubscription['product']['id'], 'le formulaire ne reprend pas la formule de la saison passée');
		$this->assertEquals($ePoint['id'], $data->eSubscription['shopPoint']['id'], 'le formulaire ne reprend pas le point de la saison passée');

		$this->assertEquals([\RedirectAction::class, NULL], $this->subscribeCopy($eStructureAmap, $eContractCopy, $eCustomerAlice, $eProductSecond, $ePoint, $cDistribution), 'la seconde formule de la copie se refuse');

		$eSubscriptionCopy = $this->held($eContractCopy, $eCustomerAlice);

		$this->assertEquals(
			[$eProductSecond['id'], $eSubscriptionAlice['id'], Subscription::SIGNED, Subscription::SCHEDULE],
			[$eSubscriptionCopy['product']['id'], $eSubscriptionCopy['renewedFrom']['id'], $eSubscriptionCopy['status'], $eSubscriptionCopy['paymentMode']],
			'la reprise n\'écrit pas la formule choisie, la souscription reprise ou le règlement particulier'
		);

	}

	public function testAnOrderByDateStartsFromTheLastOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		[$eProductSecond] = $this->orderByDate($eStructureAmap, $eContract);

		$eCustomerAlice = $this->customer($eStructureAmap, 'Alice', $this->getUser($this->userEmployee), 'zzcontinuation.alice@example.org');

		$number = [];

		foreach($cDistribution as $eDistribution) {
			$number[$eDistribution['id'].'_'.$eProduct['id']] = 2;
			$number[$eDistribution['id'].'_'.$eProductSecond['id']] = 1;
		}

		$this->engageGrid($eStructureAmap, $this->read($eContract), $eCustomerAlice, $ePoint, $number);

		$eContractCopy = $this->copy($eContract);

		$this->connect($this->userEmployee);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats/'.$eContractCopy['id'].'/souscrire', ['id' => $eStructureAmap['id'], 'contract' => $eContractCopy['id']]);

		$expected = [];

		foreach($cDistribution as $eDistribution) {
			$expected[$eDistribution['id']] = [$eProduct['id'] => 2.0, $eProductSecond['id'] => 1.0];
		}

		$this->assertEquals($this->sorted($expected), $this->sorted($data->eSubscription['order']), 'la commande par date ne reprend pas la dernière commande sur chaque date');

	}

	public function testADeclinedDraftCountsNowhere(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , , $cDistribution, $eCustomerAlice, $eSubscriptionAlice, $eContractCopy] = $this->continuationScene();

		$this->connect($this->userEmployee);

		$this->assertEquals([\ReloadAction::class, NULL], $this->decline($eStructureAmap, [$eContractCopy['id']]), 'Alice ne peut pas répondre qu\'elle ne reprend pas');
		$this->assertEquals([\FailAction::class, 'Subscription::continuation.answered'], $this->decline($eStructureAmap, [$eContractCopy['id']]), 'une copie déjà déclinée se décline de nouveau');

		$cSubscriptionDeclined = $this->onContract($eContractCopy);

		$this->assertEquals(1, $cSubscriptionDeclined->count(), 'le refus n\'écrit pas un seul brouillon');

		$eSubscriptionDeclined = $cSubscriptionDeclined->first();

		$this->assertEquals(
			[Subscription::DRAFT, $eSubscriptionAlice['id'], TRUE, NULL],
			[$eSubscriptionDeclined['status'], $eSubscriptionDeclined['renewedFrom']['id'], $eSubscriptionDeclined['declinedAt'] !== NULL, $eSubscriptionDeclined['invitedAt']],
			'le refus n\'écrit pas un brouillon décliné qui reprend la souscription d\'Alice'
		);

		// Nulle part : la grille et l'onglet du contrat, ses souscriptions à signer, ses adhérents à
		// reconduire, les contrats en cours d'Alice, la feuille de la première date.
		$this->assertFalse(SubscriptionLib::getByContract($eContractCopy)->offsetExists($eSubscriptionDeclined['id']), 'le brouillon décliné est dans la grille du contrat');
		$this->assertEquals(0, SubscriptionLib::countByContract($eContractCopy), 'l\'onglet compte le brouillon décliné');
		$this->assertTrue(SubscriptionLib::getContinuationsAwaitedByContract($this->read($eContractCopy))->empty(), 'Alice, qui a répondu, est encore à reconduire');
		$this->assertFalse(SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomerAlice)->offsetExists($eSubscriptionDeclined['id']), 'le brouillon décliné est un contrat en cours d\'Alice');
		$this->assertFalse($this->engaged($this->producer($eContract), $this->nth($cDistribution, 0))->offsetExists($eSubscriptionDeclined['id']), 'le brouillon décliné est sur la feuille');

		$eProducer = $this->producer($eContractCopy);
		$eProducer['walletsDueByContract'] = [];
		$eProducer['holds'] = 0;

		$eContractAwaited = $this->read($eContractCopy);
		ContractLib::fillAwaited($eProducer, new \Collection([$eContractAwaited['id'] => $eContractAwaited]), new \Collection());

		$this->assertEquals(0, $eContractAwaited['subscriptionsToSign'], 'le brouillon décliné attend une signature chez le producteur');

		// Le bloc garde la ligne, qui mène au brouillon.
		$cSubscriptionContinued = $this->continued($eCustomerAlice);

		$this->assertEquals([$eContractCopy['id'] => SubscriptionLib::CONTINUATION_DECLINED], $this->continuations($cSubscriptionContinued), 'le bloc ne dit pas qu\'Alice a décliné');
		$this->assertEquals($eSubscriptionDeclined['id'], $cSubscriptionContinued[$eContractCopy['id']]['eSubscriptionDeclined']['id'], 'la ligne déclinée ne mène pas au brouillon');

		// Ni dans « À rejoindre » de l'accueil, dont la route de souscription renverrait à l'accueil.
		$data = $this->viewData('amap/'.$eStructureAmap['id'], ['id' => $eStructureAmap['id']]);

		$this->assertTrue($data->cSubscriptionContinued->offsetExists($eContractCopy['id']), 'l\'accueil n\'a pas la ligne déclinée');
		$this->assertFalse($data->cContractOpen->offsetExists($eContractCopy['id']), 'la copie déclinée est aussi proposée dans « À rejoindre »');

	}

	public function testTheDeclineTakesEveryContractTheBlockOffers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomerAlice, $eSubscriptionAlice, $eContractCopy] = $this->continuationScene();

		// Alice a signé un second contrat de la saison, Bruno un troisième qu'Alice n'a pas pris.
		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$eSubscriptionAliceOther = $this->engage($eStructureAmap, $eContractOther, $eCustomerAlice, $eProduct, $ePoint, $cDistribution);

		$eCustomerBruno = $this->customer($eStructureAmap, 'Bruno', email: 'zzcontinuation.bruno@example.org');

		$eContractBruno = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$this->engage($eStructureAmap, $eContractBruno, $eCustomerBruno, $eProduct, $ePoint, $cDistribution);

		$eContractOtherCopy = $this->copy($eContractOther);
		$eContractBrunoCopy = $this->copy($eContractBruno);

		$this->connect($this->userEmployee);

		// Le second contrat décoché, et la copie de Bruno glissée dans l'envoi : le refus vaut pour les
		// deux lignes du bloc d'Alice, et pour elles seules.
		$this->assertEquals([\ReloadAction::class, NULL], $this->decline($eStructureAmap, [$eContractCopy['id'], $eContractBrunoCopy['id']]), 'Alice ne peut pas répondre qu\'elle ne reprend pas');

		$this->assertEquals(
			[$eContractCopy['id'] => $eSubscriptionAlice['id'], $eContractOtherCopy['id'] => $eSubscriptionAliceOther['id']],
			[
				$eContractCopy['id'] => $this->held($eContractCopy, $eCustomerAlice)['renewedFrom']['id'],
				$eContractOtherCopy['id'] => $this->held($eContractOtherCopy, $eCustomerAlice)['renewedFrom']['id']
			],
			'le refus ne reprend pas chaque souscription d\'Alice sur sa copie'
		);
		$this->assertEquals(
			[Subscription::DRAFT, TRUE, Subscription::DRAFT, TRUE],
			[
				$this->held($eContractCopy, $eCustomerAlice)['status'], $this->held($eContractCopy, $eCustomerAlice)['declinedAt'] !== NULL,
				$this->held($eContractOtherCopy, $eCustomerAlice)['status'], $this->held($eContractOtherCopy, $eCustomerAlice)['declinedAt'] !== NULL
			],
			'le contrat décoché n\'est pas décliné avec l\'autre'
		);
		$this->assertTrue($this->onContract($eContractBrunoCopy)->empty(), 'la copie de Bruno postée par Alice reçoit une ligne');

		$this->assertEquals([
			$eContractCopy['id'] => SubscriptionLib::CONTINUATION_DECLINED,
			$eContractOtherCopy['id'] => SubscriptionLib::CONTINUATION_DECLINED
		], $this->continuations($this->continued($eCustomerAlice)), 'le bloc ne dit pas qu\'Alice a décliné ses deux contrats');

		// Plus rien à décliner : le second envoi le dit et n'écrit rien.
		$this->assertEquals([\FailAction::class, 'Subscription::continuation.answered'], $this->decline($eStructureAmap), 'un bloc sans ligne à reprendre se décline encore');
		$this->assertEquals([1, 1], [$this->onContract($eContractCopy)->count(), $this->onContract($eContractOtherCopy)->count()], 'le second refus écrit un brouillon');

	}

	public function testTheRowsToAnswerComeFirst(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomerAlice, , $eContractCopy] = $this->continuationScene();

		// Un second contrat, complet sur sa copie, dont le nom vient avant celui de la copie ouverte.
		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$this->engage($eStructureAmap, $eContractOther, $eCustomerAlice, $eProduct, $ePoint, $cDistribution);

		$eContractOtherCopy = $this->copy($eContractOther);
		$this->tune($eContractOtherCopy, ['places' => 1, 'name' => 'zzTest A '.uniqid()]);
		$this->tune($eContractCopy, ['name' => 'zzTest Z '.uniqid()]);

		$eCustomerBruno = $this->customer($eStructureAmap, 'Bruno', email: 'zzcontinuation.bruno@example.org');
		$this->engage($eStructureAmap, $eContractOtherCopy, $eCustomerBruno, $eProduct, $ePoint, $cDistribution);

		// Le tableau compare l'ordre des clés : la ligne à reprendre passe devant la ligne écartée.
		$this->assertEquals([
			$eContractCopy['id'] => SubscriptionLib::CONTINUATION_READY,
			$eContractOtherCopy['id'] => SubscriptionLib::CONTINUATION_EXCLUDED
		], $this->continuations($this->continued($eCustomerAlice)), 'la ligne écartée passe devant la ligne à reprendre');

	}

	public function testForgedIdsWriteNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomerAlice, $eSubscriptionAlice, $eContractCopy] = $this->continuationScene();

		// Bruno a signé un second contrat de la saison, qu'Alice n'a pas pris.
		$eCustomerBruno = $this->customer($eStructureAmap, 'Bruno', email: 'zzcontinuation.bruno@example.org');

		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$eSubscriptionBruno = $this->engage($eStructureAmap, $eContractOther, $eCustomerBruno, $eProduct, $ePoint, $cDistribution);

		$eContractOtherCopy = $this->copy($eContractOther);

		$this->connect($this->userEmployee);

		// Un `renewedFrom` posté n'est jamais lu : celui de Bruno sur la copie d'Alice laisse la
		// souscription qu'elle reprend, et sur une copie sans saison pour elle, aucune.
		$this->assertEquals([\RedirectAction::class, NULL], $this->subscribeCopy($eStructureAmap, $eContractCopy, $eCustomerAlice, $eProduct, $ePoint, $cDistribution, ['renewedFrom' => $eSubscriptionBruno['id']]), 'Alice ne reprend pas sa copie');
		$this->assertEquals([\RedirectAction::class, NULL], $this->subscribeCopy($eStructureAmap, $eContractOtherCopy, $eCustomerAlice, $eProduct, $ePoint, $cDistribution, ['renewedFrom' => $eSubscriptionBruno['id']]), 'Alice ne souscrit pas la copie de Bruno');

		$this->assertEquals($eSubscriptionAlice['id'], $this->held($eContractCopy, $eCustomerAlice)['renewedFrom']['id'], 'le renewedFrom posté remplace celui que le serveur dérive');
		$this->assertTrue($this->held($eContractOtherCopy, $eCustomerAlice)['renewedFrom']->empty(), 'le renewedFrom posté est écrit');

	}

	public function testTheSelectionTakesEachCopyFromItsOwnSeason(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomerAlice, $eSubscriptionAlice, $eContractCopy] = $this->continuationScene();

		// Bruno a signé un second contrat de la saison, qu'Alice n'a pas pris.
		$eCustomerBruno = $this->customer($eStructureAmap, 'Bruno', email: 'zzcontinuation.bruno@example.org');

		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$eSubscriptionBruno = $this->engage($eStructureAmap, $eContractOther, $eCustomerBruno, $eProduct, $ePoint, $cDistribution);

		$eContractOtherCopy = $this->copy($eContractOther);

		$this->connect($this->userEmployee);

		// Les deux copies d'un envoi, chacune avec la souscription de Bruno postée en `renewedFrom`.
		$input = [
			'id' => $eStructureAmap['id'],
			'contract' => [],
			'product' => [],
			'number' => [],
			'shopPoint' => [],
			'kept' => [],
			'renewedFrom' => []
		] + $this->consent();

		foreach([$eContractCopy, $eContractOtherCopy] as $eContractSelected) {

			$contract = $eContractSelected['id'];

			$input['contract'][$contract] = $contract;
			$input['product'][$contract] = $eProduct['id'];
			$input['number'][$contract] = 1;
			$input['shopPoint'][$contract] = $ePoint['id'];
			$input['kept'][$contract] = $cDistribution->getIds();
			$input['renewedFrom'][$contract] = $eSubscriptionBruno['id'];

		}

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscription:doSubscribeSelection', $input), 'Alice ne souscrit pas les deux copies d\'un envoi');

		$this->assertEquals(
			[Subscription::SIGNED, $eSubscriptionAlice['id']],
			[$this->held($eContractCopy, $eCustomerAlice)['status'], $this->held($eContractCopy, $eCustomerAlice)['renewedFrom']['id']],
			'l\'envoi groupé ne reprend pas la souscription d\'Alice sur sa copie'
		);
		$this->assertTrue($this->held($eContractOtherCopy, $eCustomerAlice)['renewedFrom']->empty(), 'le renewedFrom posté dans l\'envoi groupé est écrit');

	}

	public function testADeclineAfterSubscribingWritesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, , $eProduct, $ePoint, $cDistribution, $eCustomerAlice, $eSubscriptionAlice, $eContractCopy] = $this->continuationScene();

		$this->connect($this->userEmployee);

		// Le bloc lu avant la souscription, comme une seconde page restée ouverte.
		$cSubscriptionStale = $this->ready($eCustomerAlice);

		$this->assertEquals([\RedirectAction::class, NULL], $this->subscribeCopy($eStructureAmap, $eContractCopy, $eCustomerAlice, $eProduct, $ePoint, $cDistribution), 'Alice ne souscrit pas sa copie');

		$this->assertEquals([\FailAction::class, 'Subscription::continuation.answered'], $this->decline($eStructureAmap, [$eContractCopy['id']]), 'la copie souscrite se décline encore');

		$fw = new \FailWatch();

		$this->assertEquals(0, SubscriptionLib::declineContinuation($cSubscriptionStale), 'le refus lu avant la souscription écrit un brouillon');
		$this->assertTrue($fw->has('Subscription::continuation.answered'), 'le refus qui n\'écrit rien ne le dit pas');

		$this->assertEquals(
			[1, Subscription::SIGNED, $eSubscriptionAlice['id']],
			[$this->onContract($eContractCopy)->count(), $this->held($eContractCopy, $eCustomerAlice)['status'], $this->held($eContractCopy, $eCustomerAlice)['renewedFrom']['id']],
			'la souscription d\'Alice ne reste pas seule et signée sur la copie'
		);

	}

	public function testTwoAnswersWriteOneLineInBothOrders(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , , , $eCustomerAlice, $eSubscriptionAlice, $eContractCopy] = $this->continuationScene();

		// Refus contre refus : deux lectures du bloc, deux envois.
		$cSubscriptionFirst = $this->ready($eCustomerAlice);
		$cSubscriptionSecond = $this->ready($eCustomerAlice);

		$this->assertEquals(1, SubscriptionLib::declineContinuation($cSubscriptionFirst), 'le premier refus n\'écrit pas');

		$fw = new \FailWatch();

		$this->assertEquals(0, SubscriptionLib::declineContinuation($cSubscriptionSecond), 'le second refus écrit un second brouillon');
		$this->assertTrue($fw->has('Subscription::continuation.answered'), 'le second refus, qui n\'écrit rien, ne le dit pas');
		$this->assertEquals(1, $this->onContract($eContractCopy)->count(), 'deux refus laissent deux lignes');

		// L'invitation du producteur d'abord, le refus ensuite, sur une seconde copie.
		$eContractSecond = $this->copy($eContract);

		$cSubscriptionStale = $this->ready($eCustomerAlice);
		$cSubscriptionReport = SubscriptionLib::getRenewal($eContract, SubscriptionLib::getNewForRenewal($eContractSecond));

		$this->assertEquals(1, SubscriptionLib::renew($cSubscriptionReport, [$eSubscriptionAlice['id']]), 'le producteur n\'invite pas Alice');
		$this->assertEquals(0, SubscriptionLib::declineContinuation($cSubscriptionStale->find(fn(Subscription $eSubscriptionFrom) => $eSubscriptionFrom['eContractContinued']->is($eContractSecond))), 'le refus passe après l\'invitation');
		$this->assertEquals(1, $this->onContract($eContractSecond)->count(), 'l\'invitation et le refus laissent deux lignes');

		// Le refus d'abord, l'invitation ensuite, sur une troisième.
		$eContractThird = $this->copy($eContract);

		$cSubscriptionReport = SubscriptionLib::getRenewal($eContract, SubscriptionLib::getNewForRenewal($eContractThird));

		$this->assertEquals(1, SubscriptionLib::declineContinuation($this->ready($eCustomerAlice)->find(fn(Subscription $eSubscriptionFrom) => $eSubscriptionFrom['eContractContinued']->is($eContractThird))), 'le refus n\'écrit pas');
		$this->assertEquals(0, SubscriptionLib::renew($cSubscriptionReport, [$eSubscriptionAlice['id']]), 'l\'invitation passe après le refus');
		$this->assertEquals(1, $this->onContract($eContractThird)->count(), 'le refus et l\'invitation laissent deux lignes');

	}

	public function testTheDeclineWaitsForTheContract(): void {

		if($this->assertRace() === FALSE) {
			return;
		}

		$processA = $this->spawn($this->holdContract($this->raceContract));

		sleep(1);

		// Une ligne sans souscription reprise : le refus se pose après le verrou, et rien ne s'écrit.
		$processB = $this->spawn(
			'\\amap\\Subscription::model()->beginTransaction();'
			.'$c = new \\Collection([new \\amap\\Subscription(["id" => 0, "eContractContinued" => new \\amap\\Contract(["id" => '.$this->raceContract.']), "eSubscriptionRenewed" => new \\amap\\Subscription(["customer" => new \\selling\\Customer(["id" => 0])])])]);'
			.'$t = microtime(TRUE);'
			.'try { \\amap\\SubscriptionLib::declineContinuation($c); } catch(\\Throwable $e) {}'
			.'echo "WAIT:", microtime(TRUE) - $t;'
			.'\\amap\\Subscription::model()->rollBack();'
		);

		$outputB = $this->finish($processB);
		$outputA = $this->finish($processA);

		$this->assertTrue(str_contains($outputA, 'LOCKED'), 'le premier processus ne verrouille pas : '.$outputA);
		$this->assertTrue(preg_match('/WAIT:([0-9.]+)/', $outputB, $match) === 1 and (float)$match[1] > 1.0, 'le refus n\'attend pas le verrou du contrat : '.$outputB);

	}

	public function testTheSeasonMailLeavesOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , , , , , , $eContractCopy] = $this->continuationScene();

		$this->assertEquals(1, ContractLib::notifyContinuation($eContractCopy), 'l\'e-mail de la saison ne part pas vers Alice');
		$this->assertEquals(0, ContractLib::notifyContinuation($this->read($eContractCopy)), 'l\'e-mail de la saison part deux fois');
		$this->assertTrue($this->read($eContractCopy)['continuationEmailedAt'] !== NULL, 'l\'envoi n\'est pas noté sur la copie');

	}

	public function testNoRecipientLeavesTheSeasonUnmarked(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		// Bruno a signé l'original sans compte : l'accueil n'est pas sa porte, il n'est pas prévenu.
		$eCustomerBruno = $this->customer($eStructureAmap, 'Bruno', email: 'zzcontinuation.bruno@example.org');
		$this->engage($eStructureAmap, $eContract, $eCustomerBruno, $eProduct, $ePoint, $cDistribution);

		$eContractCopy = $this->copy($eContract);

		$this->assertEquals(0, ContractLib::notifyContinuation($eContractCopy), 'l\'e-mail de la saison part vers une fiche sans compte');
		$this->assertEquals(NULL, $this->read($eContractCopy)['continuationEmailedAt'], 'la copie se dit annoncée alors que personne n\'a été prévenu');

	}

	/**
	 * L'e-mail dit à Alice qu'elle peut souscrire : une copie publiée fermée ne l'envoie pas, le geste
	 * qui la rouvre l'envoie, et la fermer puis la rouvrir ne l'envoie pas une seconde fois.
	 */
	public function testTheSeasonMailWaitsForTheSubscriptionsToOpen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , , , , , $eContractOpen] = $this->continuationScene(open: FALSE);

		$eContractClosed = $this->copy($eContract, open: FALSE);

		$this->assertEquals([\ReloadAction::class, NULL], $this->closeSubscriptions($eContractClosed, $this->day(-1)), 'la clôture du brouillon ne s\'écrit pas');

		ContractLib::publish($this->read($eContractOpen));
		ContractLib::publish($this->read($eContractClosed));

		$this->assertTrue($this->read($eContractOpen)['continuationEmailedAt'] !== NULL, 'la copie publiée ouverte ne prévient pas Alice');
		$this->assertEquals(NULL, $this->read($eContractClosed)['continuationEmailedAt'], 'la copie publiée fermée prévient Alice');

		$this->assertEquals([\ReloadAction::class, NULL], $this->closeSubscriptions($eContractClosed, $this->day(1)), 'la clôture reportée ne s\'écrit pas');

		$emailedAt = $this->read($eContractClosed)['continuationEmailedAt'];

		$this->assertTrue($emailedAt !== NULL, 'la copie rouverte ne prévient pas Alice');

		// Une minute plus tard, pour qu'un second envoi se voie à son heure.
		$this->setClock(date('Y-m-d H:i:s', \Clock::shift('+1 minute')));

		$this->closeSubscriptions($eContractClosed, $this->day(-1));
		$this->closeSubscriptions($eContractClosed, $this->day(1));

		$this->assertEquals($emailedAt, $this->read($eContractClosed)['continuationEmailedAt'], 'la copie fermée puis rouverte prévient Alice une seconde fois');
		$this->assertEquals(0, ContractLib::notifyContinuation($this->read($eContractClosed)), 'l\'e-mail de la saison part deux fois');

	}

	public function testTheLatestSignedSubscriptionIsTaken(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomerAlice, $eSubscriptionAlice] = $this->continuationScene(open: FALSE);

		// R-18 : le producteur engage Alice une seconde fois sur l'original.
		$this->setClock(date('Y-m-d H:i:s', \Clock::shift('+1 minute')));
		$eSubscriptionLatest = $this->engage($eStructureAmap, $eContract, $eCustomerAlice, $eProduct, $ePoint, $cDistribution);

		$this->assertTrue($eSubscriptionLatest->is($eSubscriptionAlice) === FALSE, 'témoin : la seconde souscription est la première');

		$eContractCopy = $this->copy($eContract);

		$cSubscriptionContinued = $this->continued($eCustomerAlice);

		$this->assertEquals(SubscriptionLib::CONTINUATION_READY, $cSubscriptionContinued[$eContractCopy['id']]['continuation'], 'la copie n\'est pas à reprendre');
		$this->assertEquals($eSubscriptionLatest['id'], $cSubscriptionContinued[$eContractCopy['id']]['id'], 'la reprise ne part pas de la souscription la plus récente');

	}

	/**
	 * La ligne à reprendre annonce le prix de la distribution et le montant de la saison, et ce sont
	 * ceux que la carte « En cours » porte une fois la copie reprise.
	 */
	public function testTheRowAnnouncesThePriceTheCardWillShow(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, , $eProduct, $ePoint, $cDistribution, $eCustomerAlice, , $eContractCopy] = $this->continuationScene();

		$eSubscriptionFrom = $this->continued($eCustomerAlice)[$eContractCopy['id']];
		$kept = $eSubscriptionFrom['eSubscriptionRenewed']['cDistributionKept']->count();

		$this->assertEquals(SubscriptionLib::CONTINUATION_READY, $eSubscriptionFrom['continuation'], 'témoin : la copie n\'est pas à reprendre');
		$this->assertEquals(3.5, $eSubscriptionFrom['amountDistributionShownRenewed'], 'la ligne n\'annonce pas le prix de la formule de la copie');
		$this->assertEquals(round($kept * 3.5, 2), $eSubscriptionFrom['amountShownRenewed'], 'la ligne n\'annonce pas le montant des dates qu\'elle retient');

		// Le chiffrage de l'écran ne se pose pas sur la souscription que « Je ne reprends pas » écrit.
		$this->assertFalse($eSubscriptionFrom['eSubscriptionRenewed']->offsetExists('served'), 'le chiffrage de la ligne a posé ses dates servies sur la souscription construite');
		$this->assertFalse($eSubscriptionFrom['eSubscriptionRenewed']->offsetExists('paymentsPlanned'), 'le chiffrage de la ligne a posé son échéancier sur la souscription construite');

		$this->connect($this->userEmployee);

		$this->assertEquals([\RedirectAction::class, NULL], $this->subscribeCopy($eStructureAmap, $eContractCopy, $eCustomerAlice, $eProduct, $ePoint, $cDistribution), 'Alice ne reprend pas la copie');

		$data = $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'));

		$eSubscriptionCard = $data->cSubscriptionRunning->find(fn(Subscription $eSubscription) => $eSubscription['contract']->is($eContractCopy))->first();

		$this->assertTrue($eSubscriptionCard->notEmpty(), 'témoin : la copie reprise n\'a pas de carte « En cours »');
		$this->assertEquals($eSubscriptionCard['amountDistributionShown'], $eSubscriptionFrom['amountDistributionShownRenewed'], 'la ligne annonce un autre prix que la carte');
		$this->assertEquals($eSubscriptionCard['amountShown'], $eSubscriptionFrom['amountShownRenewed'], 'la ligne annonce un autre montant que la carte');

	}

	/**
	 * Une commande par date n'a pas de prix de distribution : sa ligne annonce le montant de la saison,
	 * le même que le formulaire de la copie rempli d'après la dernière commande.
	 */
	public function testAnOrderByDateRowAnnouncesTheFormAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		[$eProductSecond] = $this->orderByDate($eStructureAmap, $eContract);

		$eCustomerAlice = $this->customer($eStructureAmap, 'Alice', $this->getUser($this->userEmployee), 'zzcontinuation.alice@example.org');

		$number = [];

		foreach($cDistribution as $eDistribution) {
			$number[$eDistribution['id'].'_'.$eProduct['id']] = 2;
			$number[$eDistribution['id'].'_'.$eProductSecond['id']] = 1;
		}

		$this->engageGrid($eStructureAmap, $this->read($eContract), $eCustomerAlice, $ePoint, $number);

		$eContractCopy = $this->copy($eContract);

		$eSubscriptionFrom = $this->continued($eCustomerAlice)[$eContractCopy['id']];

		$this->connect($this->userEmployee);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats/'.$eContractCopy['id'].'/souscrire', ['id' => $eStructureAmap['id'], 'contract' => $eContractCopy['id']]);

		$this->assertEquals(NULL, $eSubscriptionFrom['amountDistributionShownRenewed'], 'une commande par date annonce un prix de distribution');
		$this->assertTrue($eSubscriptionFrom['amountShownRenewed'] > 0, 'témoin : la ligne n\'annonce aucun montant');
		$this->assertEquals($data->eSubscription['amountShown'], $eSubscriptionFrom['amountShownRenewed'], 'la ligne annonce un autre montant que le formulaire');

	}

	/**
	 * La vente d'Alice chez le producteur sur la première date, livrée, n'accueille plus de ligne :
	 * la copie qui retiendrait cette date est écartée, et la ligne nomme la date refusée.
	 */
	public function testASaleThatRefusesLinesExcludesTheCopy(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , , $cDistribution, $eCustomerAlice, , $eContractCopy] = $this->continuationScene();

		$eDistributionFirst = $this->nth($cDistribution, 0);

		$cSale = SaleLib::createByDistribution($this->producer($eContract), $eDistributionFirst);

		if($this->assertDecorPresent($cSale->notEmpty(), 'la vente d\'Alice sur la première date') === FALSE) {
			return;
		}

		$this->assertEquals([$eContractCopy['id'] => SubscriptionLib::CONTINUATION_READY], $this->continuations($this->continued($eCustomerAlice)), 'témoin : une vente qui accueille encore des lignes écarte la copie');

		$this->updatePreparationStatus($cSale->first(), \selling\Sale::DELIVERED);

		$cSubscriptionContinued = $this->continued($eCustomerAlice);

		$this->assertEquals([$eContractCopy['id'] => SubscriptionLib::CONTINUATION_EXCLUDED], $this->continuations($cSubscriptionContinued), 'la copie qui retient une date refusée par la vente reste à reprendre');
		$this->assertEquals(SubscriptionLib::RENEWAL_PREPARING, $cSubscriptionContinued[$eContractCopy['id']]['renewal'], 'la copie écartée ne dit pas que la vente refuse une date');
		$this->assertEquals([$eDistributionFirst['id']], $cSubscriptionContinued[$eContractCopy['id']]['cDistributionPreparing']->getIds(), 'la ligne écartée ne nomme pas la seule date refusée');

	}

	/**
	 * Bruno a signé l'original sans compte, et la fiche chez le producteur se retrouve par les deux
	 * autres voies de `getCustomerProducer()`. Aucune route ne passe une telle fiche à
	 * `getContinuations()` : chacune la lit par le compte connecté. La branche se prend donc par le
	 * Lib, qui la garde pour tout appelant futur.
	 */
	public function testAFileWithoutAccountFindsItsProducerFile(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomerBruno = $this->customer($eStructureAmap, 'Bruno', email: 'zzcontinuation.bruno@example.org');
		$eSubscriptionBruno = $this->engage($eStructureAmap, $eContract, $eCustomerBruno, $eProduct, $ePoint, $cDistribution);

		$eContractCopy = $this->copy($eContract);

		$eCustomerProducer = SubscriptionLib::getById($eSubscriptionBruno['id'])['customerProducer'];

		$this->assertTrue($eCustomerProducer->notEmpty(), 'témoin : la signature de Bruno n\'a pas posé de fiche chez le producteur');

		$cSubscriptionContinued = $this->continued($eCustomerBruno);

		$this->assertEquals([$eContractCopy['id'] => SubscriptionLib::CONTINUATION_READY], $this->continuations($cSubscriptionContinued), 'la copie de Bruno n\'est pas à reprendre');
		$this->assertEquals($eCustomerProducer['id'], $cSubscriptionContinued[$eContractCopy['id']]['eSubscriptionRenewed']['customerProducer']['id'], 'la reprise de Bruno ne retrouve pas sa fiche chez le producteur');

		// La fiche retrouvée est bien celle dont on lit les ventes.
		$cSale = SaleLib::createByDistribution($this->producer($eContract), $this->nth($cDistribution, 0));

		if($this->assertDecorPresent($cSale->notEmpty(), 'la vente de Bruno sur la première date') === FALSE) {
			return;
		}

		$this->updatePreparationStatus($cSale->first(), \selling\Sale::DELIVERED);

		$this->assertEquals(SubscriptionLib::RENEWAL_PREPARING, $this->continued($eCustomerBruno)[$eContractCopy['id']]['renewal'], 'la vente de Bruno qui refuse une date n\'écarte pas sa copie');

	}

	/**
	 * Chloé a un compte, et sa fiche chez le producteur n'en porte aucun : le bureau l'a ajoutée depuis
	 * les clients du producteur, qui l'y relie (`CustomerLinkLib`). La reprise la retrouve par ce lien,
	 * comme la signature, au lieu d'en créer une seconde.
	 */
	public function testAnAccountFindsItsLinkedProducerFile(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eUser = $this->getUser($this->userEmployee);
		$eStructureProducer = $this->getStructure($this->structureFirst);

		if($this->assertDecorPresent(\selling\CustomerLib::getByUserAndStructures($eUser, new \Collection([$eStructureProducer['id'] => $eStructureProducer]))->empty(), 'aucune fiche du producteur au compte de Chloé') === FALSE) {
			return;
		}

		$eCustomerChloe = $this->customer($eStructureAmap, 'Chloé', $eUser);
		$eCustomerOrigin = $this->customer($eStructureProducer, 'Chloé');

		CustomerLinkLib::create(new CustomerLink([
			'customer' => $eCustomerChloe,
			'producer' => $eStructureProducer,
			'customerProducer' => $eCustomerOrigin
		]));

		$eSubscriptionChloe = $this->engage($eStructureAmap, $eContract, $eCustomerChloe, $eProduct, $ePoint, $cDistribution);

		$this->assertEquals($eCustomerOrigin['id'], SubscriptionLib::getById($eSubscriptionChloe['id'])['customerProducer']['id'], 'témoin : la signature de Chloé ne prend pas sa fiche d\'origine');

		$eContractCopy = $this->copy($eContract);

		$this->assertEquals($eCustomerOrigin['id'], $this->continued($eCustomerChloe)[$eContractCopy['id']]['eSubscriptionRenewed']['customerProducer']['id'], 'la reprise de Chloé ne retrouve pas sa fiche d\'origine');

	}

	/**
	 * Alice tient un contrat chez deux producteurs, sur les mêmes distributions du collectif. Seule la
	 * vente du premier refuse la première date : sa copie est écartée, celle du second reste à reprendre.
	 */
	public function testARefusingSaleExcludesOnlyItsProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , $ePoint, $cDistribution, $eCustomerAlice, , $eContractCopy] = $this->continuationScene();

		$this->connect(self::USER);

		$eStructureSecond = $this->getStructure($this->structureSecond);
		$eProducerSecond = $this->link($this->structureSecond);

		$distributions = [];

		foreach($cDistribution as $eDistribution) {
			$distributions[] = $eDistribution;
		}

		$this->hold($eProducerSecond, $cDistribution, ...$distributions);

		$eContractSecond = $this->contract(
			$eProducerSecond,
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$eCatalogSecond = $this->ownCatalog($this->shop($eStructureAmap), $eStructureSecond);
		$eProductSecond = $this->product(4.5, $eStructureSecond);

		$this->offer($eCatalogSecond, $eProductSecond, $eStructureSecond);
		$this->line($eContractSecond, $eProductSecond, $eCatalogSecond);
		$this->open($eContractSecond);

		$this->connect($this->userProducer);

		$this->engage($eStructureAmap, $eContractSecond, $eCustomerAlice, $eProductSecond, $ePoint, $cDistribution);

		$eContractSecondCopy = $this->copy($eContractSecond);

		$eDistributionFirst = $this->nth($cDistribution, 0);

		$cSale = SaleLib::createByDistribution($this->producer($eContract), $eDistributionFirst);

		if($this->assertDecorPresent($cSale->notEmpty(), 'la vente d\'Alice chez le premier producteur') === FALSE) {
			return;
		}

		$this->updatePreparationStatus($cSale->first(), \selling\Sale::DELIVERED);

		$cSubscriptionContinued = $this->continued($eCustomerAlice);

		$this->assertEquals([
			$eContractSecondCopy['id'] => SubscriptionLib::CONTINUATION_READY,
			$eContractCopy['id'] => SubscriptionLib::CONTINUATION_EXCLUDED
		], $this->continuations($cSubscriptionContinued), 'la vente d\'un producteur écarte la copie de l\'autre, ou épargne la sienne');

		$this->assertEquals([$eDistributionFirst['id']], $cSubscriptionContinued[$eContractCopy['id']]['cDistributionPreparing']->getIds(), 'la copie du premier producteur ne nomme pas la date refusée');

		// La vente du second producteur sur la même date, qui accueille encore des lignes, ne lève pas le
		// refus du premier.
		$cSaleSecond = SaleLib::createByDistribution($this->producer($eContractSecond), $eDistributionFirst);

		if($this->assertDecorPresent($cSaleSecond->notEmpty(), 'la vente d\'Alice chez le second producteur') === FALSE) {
			return;
		}

		$this->assertEquals([
			$eContractSecondCopy['id'] => SubscriptionLib::CONTINUATION_READY,
			$eContractCopy['id'] => SubscriptionLib::CONTINUATION_EXCLUDED
		], $this->continuations($this->continued($eCustomerAlice)), 'la vente ouverte du second producteur lève le refus du premier');

	}

	/**
	 * L'original signé par Alice, et sa copie sur la même période, ouverte ou non.
	 *
	 * @return array{0: \structure\Structure, 1: Contract, 2: \product\Product, 3: \shop\Point, 4: \Collection, 5: \selling\Customer, 6: Subscription, 7: Contract}
	 */
	private function continuationScene(bool $open = TRUE): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomerAlice = $this->customer($eStructureAmap, 'Alice', $this->getUser($this->userEmployee), 'zzcontinuation.alice@example.org');
		$eSubscriptionAlice = $this->engage($eStructureAmap, $eContract, $eCustomerAlice, $eProduct, $ePoint, $cDistribution);

		$eContractCopy = $this->copy($eContract, $open);

		return [$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomerAlice, $eSubscriptionAlice, $eContractCopy];

	}

	/** La copie de ce contrat sur sa propre période, par le geste du producteur. */
	private function copy(Contract $eContract, bool $open = TRUE): Contract {

		$eContractRead = $this->read($eContract);

		// Le compte que `doDuplicate` pose avant de construire la copie (`Contract::startAt.heldDates`).
		$eContractRead['producer']['holds'] = DistributionHolderLib::countUpcomingByProducer($eContractRead['producer']);

		$eContractCopy = ContractLib::duplicate($eContractRead, NULL, ['startAt' => $eContractRead['startAt'], 'endAt' => $eContractRead['endAt']]);

		if($open) {
			$this->open($eContractCopy);
		}

		return $this->read($eContractCopy);

	}

	private function read(Contract $eContract): Contract {
		return ContractLib::getByProducerAndId($this->producer($eContract), $eContract['id']);
	}

	/** La clôture changée par le panneau « Les souscriptions » du producteur, le reste de la règle tel quel. */
	private function closeSubscriptions(Contract $eContract, string $subscriptionEndAt): array {

		return $this->executePage('amap/contract:doUpdateRule', [
			'id' => $eContract['id'],
			'rule' => ContractLib::RULE_SUBSCRIPTIONS,
			'places' => '',
			'subscriptionEndAt' => $subscriptionEndAt,
			'subscriptionDelay' => '',
			'subscriptionLate' => Contract::DENIED,
		]);

	}

	/** La grille `[distribution][produit] => quantité`, triée et en nombres, pour se comparer à une autre. */
	private function sorted(array $order): array {

		ksort($order);

		foreach($order as $distribution => $products) {
			ksort($products);
			$order[$distribution] = array_map(floatval(...), $products);
		}

		return $order;

	}

	/** @return array<int, string> L'état de chaque ligne du bloc, indexé par la copie. */
	private function continuations(\Collection $cSubscriptionContinued): array {

		$continuations = [];

		foreach($cSubscriptionContinued as $contract => $eSubscriptionFrom) {
			$continuations[$contract] = $eSubscriptionFrom['continuation'];
		}

		return $continuations;

	}

	/** Le bloc de la saison d'une fiche, sur les contrats que son collectif ouvre, comme l'accueil le lit. */
	private function continued(\selling\Customer $eCustomer): \Collection {
		return SubscriptionLib::getContinuations($eCustomer, SubscriptionLib::getSubscribableByAmap($eCustomer['structure']));
	}

	/** Les lignes à reprendre du bloc d'Alice, comme `doDeclineContinuation` les passe. */
	private function ready(\selling\Customer $eCustomer): \Collection {
		return $this->continued($eCustomer)->find(fn(Subscription $eSubscriptionFrom) => $eSubscriptionFrom['continuation'] === SubscriptionLib::CONTINUATION_READY);
	}

	/** « Je ne reprends pas », avec les cases que la page aurait postées : la route n'en lit aucune. */
	private function decline(\structure\Structure $eStructureAmap, array $contracts = []): array {
		return $this->executePage('amap/subscription:doDeclineContinuation', ['id' => $eStructureAmap['id'], 'selection' => array_map(strval(...), $contracts)]);
	}

	/** « Je m'engage » sur la copie, comme le formulaire le poste, et ce que `$extra` y ajoute. */
	private function subscribeCopy(\structure\Structure $eStructureAmap, Contract $eContractCopy, \selling\Customer $eCustomer, \product\Product $eProduct, \shop\Point $ePoint, \Collection $cDistribution, array $extra = []): array {
		return $this->executePage('amap/subscription:doSubscribe', $this->post($eContractCopy, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent() + $extra);
	}

	/** Toutes les lignes écrites sur ce contrat, brouillons déclinés compris. */
	private function onContract(Contract $eContract): \Collection {

		return Subscription::model()
			->select(Subscription::getSelection())
			->whereContract($eContract)
			->getCollection(NULL, NULL, 'id');

	}

	private function held(Contract $eContract, \selling\Customer $eCustomer): Subscription {
		return $this->onContract($eContract)->find(fn(Subscription $eSubscription) => $eSubscription['customer']->is($eCustomer))->first();
	}

	private function holdContract(int $contract): string {

		return '\\amap\\Contract::model()->beginTransaction();'
			.'\\amap\\Contract::model()->whereId('.$contract.')->getForUpdate();'
			.'echo "LOCKED";'
			.'sleep(5);'
			.'\\amap\\Contract::model()->rollBack();';

	}

	/**
	 * Un processus PHP lancé à part, sur le modèle de `ContractRenewInvitationTest::spawn()` : le code
	 * passe par l'environnement, la commande n'est faite que de littéraux, ce que
	 * `ShellCommandSentinel` exige de tout `proc_open()`.
	 */
	private function spawn(string $code): array {

		$process = proc_open(
			['php', 'framework/lime.php', '-e', 'dev', '-r', 'eval(getenv(\'CONTINUATION_RACE\'));'],
			[1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
			$pipes,
			LIME_DIRECTORY,
			['CONTINUATION_RACE' => $code] + getenv()
		);

		return [$process, $pipes];

	}

	private function finish(array $spawned): string {

		[$process, $pipes] = $spawned;

		$output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);

		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($process);

		return $output;

	}

}
?>
