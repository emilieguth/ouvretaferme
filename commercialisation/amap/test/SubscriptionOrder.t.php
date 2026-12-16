<?php
namespace amap;

/**
 * La commande par date ouverte de bout en bout : le contrat se crée, se publie, se souscrit
 * par sa grille, se rouvre après la signature et se reconduit, chaque geste par sa route.
 *
 * Ce qui s'y prouve :
 * 1. un contrat `ORDER_BY_DATE` passe par les écrans de la création à la reconduction, sur une AMAP
 *    qui n'a pas allumé sa boutique en ligne, et le brouillon reconduit reprend la dernière commande
 *    sur chaque date qui reste à la cible ;
 * 2. le formulaire de souscription pose une case `number[<distribution>_<product>]` par date et par
 *    produit, le bouton qui recopie la première date et les deux chiffres de la commande ;
 * 3. la grille rouverte réécrit les dates ouvertes, une date vidée perdant sa ligne et une date
 *    remplie en gagnant une, et refuse côté serveur une case qui change sur une date dont la vente
 *    est née, la case qui reprend la quantité écrite passant ; la fiche rend cette date en texte ;
 * 4. le changement de formule est fermé sur ce profil, la commande s'y modifie à la place, et
 *    le panneau de signature ne le promet pas ;
 * 5. une distribution déplacée après la suivante ne change pas l'ordre du calendrier : la fiche,
 *    le document et l'accusé le suivent ;
 * 6. les produits commandés par la grille comptent parmi les produits engagés du contrat ;
 * 7. le rapport de reconduction écarte l'adhérent dont un produit de la dernière commande n'a pas
 *    d'équivalent sur la cible, et le nomme ;
 * 8. une commande par date ne retient aucune quantité au contrat : ni l'ajout d'un produit, ni la
 *    marche 3, ni la roue n'en demandent ou n'en écrivent, même postée, la roue réglant les bornes ;
 * 9. une date se ferme aussi quand la vente de l'adhérent chez le producteur, née d'un autre
 *    contrat, n'accueille plus de ligne ;
 * 10. « Recopier la première date partout » ne s'offre qu'à partir de deux dates ouvertes ;
 * 11. une date figée se lit avec sa raison, passée ou en préparation, et la règle de la grille
 *     s'arrête à la fermeture des commandes de la prochaine date ;
 * 12. l'enregistrement de la fiche confirme par la pastille partie du bouton et remplace le corps de
 *     la fiche, du côté d'où part le geste, sans recharger la page, et celui de l'adhérent garde
 *     l'invitation au partage que la page lui offre ;
 * 13. une grille sans date ouverte se lit sans bouton, une souscription sans date n'a pas de commande ;
 * 14. le document d'engagement donne le prix figé et range les produits comme la grille.
 * 15. une minute après la fermeture des commandes d'une date, sa vente pas encore née, l'adhérent ne
 *     la modifie plus et le dit, et le producteur la corrige encore ;
 * 16. une souscription neuve posée par l'adhérent après cette fermeture, la vente de la date née ou
 *     non, ne commande pas la date et le cron ne la lui sert pas ; posée par le producteur, elle la
 *     commande ;
 * 17. le minimum d'une souscription neuve se compte sur les dates encore commandables, plafonné à
 *     leur nombre ;
 * 18. le contrat ferme les commandes d'une date à son délai, plus tôt ou plus tard que l'AMAP ;
 * 19. la roue d'un produit règle le minimum et le maximum par date, et la grille refuse chaque case
 *     hors des bornes sous son champ, une case vide restant admise ;
 * 20. la copie du contrat garde la fermeture des commandes et les bornes des produits ;
 * 21. la marche 3 pose sur la quantité et sur les bornes le pas de leur colonne, et refuse sous son
 *     champ une quantité qui porte une décimale de trop ;
 * 22. une ligne négative, consigne ou remise, se commande avec d'autres produits, et se refuse sous sa
 *     case quand le total de sa date passerait sous zéro ; sans aucune ligne positive, le refus dit
 *     que le contrat ne peut pas être souscrit.
 *
 * Décor : `SubscriptionFixtureTest`. Les contrats du premier test naissent par `doCreate` et se
 * publient par `doPublish` ; ailleurs, le contrat de la scène est passé en commande par date.
 *
 * Lancement : dev/test package=amap file=SubscriptionOrder
 */
class SubscriptionOrderTest extends SubscriptionFixtureTest {

	public function testAnOrderByDateGoesFromCreationToRenewalThroughTheScreens(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractScene, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eProducer = $this->producer($eContractScene);
		$eCatalog = ContractProductLib::getByContract($eContractScene)->first()['catalog'];

		// La commande par date se compose par le contrat : l'AMAP du décor n'a pas allumé sa boutique en ligne.
		$this->assertFalse(ConfigurationLib::readByStructure($eStructureAmap)->hasFeature('shop'), 'témoin : la boutique en ligne de l\'AMAP est allumée');

		$eContractFrom = $this->createByScreens($eProducer, $eCatalog, $eProduct, $this->nth($cDistribution, 0), $this->nth($cDistribution, 3));

		$this->assertEquals(Contract::OPEN, $eContractFrom['status'], 'la commande par date ne se publie pas');
		$this->assertTrue(SubscriptionLib::getSubscribableByAmap($eStructureAmap)->offsetExists($eContractFrom['id']), 'la commande par date publiée ne se souscrit pas');

		$eCustomer = $this->customer($eStructureAmap, 'Odile', email: 'zzrenew.odile@example.org');

		$number = [
			$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '1',
			$this->nth($cDistribution, 2)['id'].'_'.$eProduct['id'] => '3'
		];

		$this->assertEquals(\RedirectAction::class, $this->executePage('amap/subscription:doCreate', $this->postGrid($eContractFrom, $eCustomer, $ePoint, $number) + ['origin' => 'contract'])[0], 'la grille ne se souscrit pas par la route');

		$eSubscription = Subscription::model()
			->select(['id'])
			->whereContract($eContractFrom)
			->whereCustomer($eCustomer)
			->get();

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']] + $this->consent()), 'la commande par date ne se signe pas par la route');

		$this->assertEquals([
			$this->nth($cDistribution, 0)['id'] => [$eProduct['id'] => 1.0],
			$this->nth($cDistribution, 2)['id'] => [$eProduct['id'] => 3.0]
		], $this->cells($eSubscription), 'la souscription n\'a pas écrit les cases de sa grille');

		// La cible commence à la deuxième date : la dernière commande, trois parts, se pose sur les trois
		// dates qui lui restent.
		$eContractTo = $this->createByScreens($eProducer, $eCatalog, $eProduct, $this->nth($cDistribution, 1), $this->nth($cDistribution, 3));

		$action = $this->executePageAction('amap/contract:doRenew', [
			'id' => $eContractTo['id'],
			'from' => $eContractFrom['id'],
			'subscriptions' => [(string)$eSubscription['id']]
		]);

		$this->assertTrue($action instanceof \ReloadAction, 'la commande par date ne se reconduit pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');

		$eSubscriptionRenewed = Subscription::model()
			->select(['id', 'status', 'product'])
			->whereContract($eContractTo)
			->whereCustomer($eCustomer)
			->get();

		if($this->assertDecorPresent($eSubscriptionRenewed->notEmpty(), 'le brouillon reconduit') === FALSE) {
			return;
		}

		$this->assertEquals(Subscription::DRAFT, $eSubscriptionRenewed['status'], 'la reconduction n\'écrit pas un brouillon');
		$this->assertTrue($eSubscriptionRenewed['product']->empty(), 'la reconduction pose une formule sur une commande par date');

		$this->assertEquals([
			$this->nth($cDistribution, 1)['id'] => [$eProduct['id'] => 3.0],
			$this->nth($cDistribution, 2)['id'] => [$eProduct['id'] => 3.0],
			$this->nth($cDistribution, 3)['id'] => [$eProduct['id'] => 3.0]
		], $this->cells($eSubscriptionRenewed), 'le brouillon reconduit ne reprend pas la dernière commande sur chaque date de la cible');

	}

	public function testTheGridOffersOneFieldPerCellAndTheRecopy(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, , $cDistribution] = $this->scene(3);
		[$eProductSecond] = $this->orderByDate($eStructureAmap, $eContract);

		$html = $this->subscribeForm($eStructureAmap, $eContract, FALSE);

		$this->assertTrue(str_contains($html, 'amap-subscription-grid'), 'la grille n\'est pas celle que le navigateur chiffre');

		foreach($cDistribution as $eDistribution) {
			foreach([$eProduct, $eProductSecond] as $eProductCell) {
				$this->assertTrue(str_contains($html, 'name="number['.$eDistribution['id'].'_'.$eProductCell['id'].']"'), 'une case de la grille manque');
			}
		}

		$this->assertEquals(6, substr_count($html, 'name="number['), 'la grille ne pose pas exactement une case par date et par produit');
		$this->assertTrue(str_contains($html, 'amap-subscription-grid-copy'), 'la grille ne propose pas de recopier la première date');
		$this->assertFalse(str_contains($html, 'name="kept[]"'), 'la grille coche encore des dates');
		$this->assertFalse(str_contains($html, 'name="product"'), 'la grille propose une formule');

		$figures = new SubscriptionUi()->getOrderFigures(3, 3);

		$this->assertTrue(str_contains($figures, 'id="subscription-figure-kept"'), 'la commande ne compte pas ses dates commandées');
		$this->assertTrue(str_contains($figures, 'id="subscription-figure-amount"'), 'la commande n\'annonce pas son montant');

	}

	public function testTheReopenedGridRewritesOnlyTheOpenDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		[$eDistributionFirst, $eDistributionSecond, $eDistributionThird] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1), $this->nth($cDistribution, 2)];

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '2',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '1'
		]);

		// La vente de la première date naît : elle se ferme.
		SaleLib::createByDistribution($this->producer($eContract), $eDistributionFirst);

		$this->assertEquals([\FailAction::class, 'SubscriptionDistributionProduct::number.closed'], $this->executePage('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'number' => [
				$eDistributionFirst['id'].'_'.$eProduct['id'] => '5',
				$eDistributionSecond['id'].'_'.$eProduct['id'] => '1'
			]
		]), 'une case postée sur une date dont la vente est née n\'est pas refusée');

		$this->assertEquals([
			$eDistributionFirst['id'] => [$eProduct['id'] => 2.0],
			$eDistributionSecond['id'] => [$eProduct['id'] => 1.0]
		], $this->cells($eSubscription), 'le refus a écrit une case');

		// La deuxième date se vide, la troisième se remplit, la première n'est pas postée et ne bouge pas.
		$action = $this->executePageAction('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'number' => [
				$eDistributionSecond['id'].'_'.$eProduct['id'] => '',
				$eDistributionThird['id'].'_'.$eProduct['id'] => '1',
				$eDistributionThird['id'].'_'.$eProductSecond['id'] => '2.5'
			]
		]);

		$this->assertTrue($action instanceof \ViewAction, 'la grille rouverte ne s\'enregistre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');

		$this->assertEquals([
			$eDistributionFirst['id'] => [$eProduct['id'] => 2.0],
			$eDistributionThird['id'] => [$eProduct['id'] => 1.0, $eProductSecond['id'] => 2.5]
		], $this->cells($eSubscription), 'la grille rouverte n\'écrit pas exactement ce qu\'elle poste sur les dates ouvertes');

		// La date close compte au minimum : à deux, une grille vidée de ses dates ouvertes passe dessous.
		$this->tune($eContract, ['distributionsMin' => 2]);

		$this->assertEquals([\FailAction::class, 'Subscription::dates.minimum'], $this->executePage('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'number' => []
		]), 'la grille rouverte passe sous le minimum');

		$h = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), TRUE);

		$this->assertFalse(str_contains($h, 'name="number['.$eDistributionFirst['id'].'_'), 'la date dont la vente est née reste modifiable');
		$this->assertTrue(str_contains($h, 'name="number['.$eDistributionThird['id'].'_'.$eProductSecond['id'].']"'), 'la date ouverte ne se modifie pas');
		$this->assertTrue(str_contains($h, 'action="/amap/subscription:doUpdateOrder"') or str_contains($h, 'data-ajax-form="/amap/subscription:doUpdateOrder"'), 'la fiche ne poste pas la grille rouverte');

	}

	/**
	 * Un écran ouvert avant la clôture d'une date poste encore ses cases : celle qui reprend la
	 * quantité écrite passe, celle qui la change ou la vide est refusée.
	 */
	public function testAClosedDateRefusesOnlyTheCellThatChanges(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		[$eDistributionFirst, $eDistributionSecond] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '2',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '1'
		]);

		SaleLib::createByDistribution($this->producer($eContract), $eDistributionFirst);

		$action = $this->executePageAction('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'number' => [
				$eDistributionFirst['id'].'_'.$eProduct['id'] => '2.00',
				$eDistributionFirst['id'].'_'.$eProductSecond['id'] => '',
				$eDistributionSecond['id'].'_'.$eProduct['id'] => '3'
			]
		]);

		$this->assertTrue($action instanceof \ViewAction, 'les cases inchangées d\'une date close bloquent l\'enregistrement ('.($action === NULL ? 'aucune action' : get_class($action)).')');

		$this->assertEquals([
			$eDistributionFirst['id'] => [$eProduct['id'] => 2.0],
			$eDistributionSecond['id'] => [$eProduct['id'] => 3.0]
		], $this->cells($eSubscription), 'la date ouverte ne s\'écrit pas à côté des cases inchangées de la date close');

		foreach([
			'une case vidée' => ['', ''],
			'un produit ajouté' => ['2', '1']
		] as $case => [$numberFirst, $numberSecond]) {

			$this->assertEquals([\FailAction::class, 'SubscriptionDistributionProduct::number.closed'], $this->executePage('amap/subscription:doUpdateOrder', [
				'id' => $eSubscription['id'],
				'number' => [
					$eDistributionFirst['id'].'_'.$eProduct['id'] => $numberFirst,
					$eDistributionFirst['id'].'_'.$eProductSecond['id'] => $numberSecond,
					$eDistributionSecond['id'].'_'.$eProduct['id'] => '3'
				]
			]), $case.' sur une date close n\'est pas refusé');

		}

		$this->assertEquals([
			$eDistributionFirst['id'] => [$eProduct['id'] => 2.0],
			$eDistributionSecond['id'] => [$eProduct['id'] => 3.0]
		], $this->cells($eSubscription), 'le refus a écrit une case');

	}

	/**
	 * La page lit la souscription, une autre grille vide une date avant que la transaction s'ouvre :
	 * la synchronisation juge ce qu'elle relit sous le verrou, et non la lecture de la page.
	 */
	/**
	 * Une date close dit pourquoi elle refuse : passée, elle ne se modifie plus (`number.past`) ; sa
	 * vente née, le producteur n'accepte plus de changement (`number.closed`). Deux phrases, une par
	 * raison.
	 */
	public function testAClosedDateSaysItsOwnReason(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		[$eDistributionFirst, $eDistributionSecond, $eDistributionThird] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1), $this->nth($cDistribution, 2)];

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '2',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '1',
			$eDistributionThird['id'].'_'.$eProduct['id'] => '1'
		]);

		// La deuxième date voit naître sa vente, puis l'horloge passe la première sans qu'elle en ait.
		SaleLib::createByDistribution($this->producer($eContract), $eDistributionSecond);

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($eDistributionFirst))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$this->assertEquals([\FailAction::class, 'SubscriptionDistributionProduct::number.past'], $this->executePage('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'number' => [
				$eDistributionFirst['id'].'_'.$eProduct['id'] => '5',
				$eDistributionThird['id'].'_'.$eProduct['id'] => '1'
			]
		]), 'une date passée ne dit pas qu\'elle est passée');

		$this->assertEquals([\FailAction::class, 'SubscriptionDistributionProduct::number.closed'], $this->executePage('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'number' => [
				$eDistributionSecond['id'].'_'.$eProduct['id'] => '5',
				$eDistributionThird['id'].'_'.$eProduct['id'] => '1'
			]
		]), 'une date dont la vente est née ne dit pas que le producteur n\'accepte plus de changement');

	}

	public function testTheGridJudgesWhatItRereadsUnderTheLock(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		[$eDistributionFirst, $eDistributionSecond] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '1',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '1'
		]);

		// La lecture de la page.
		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);
		SubscriptionDistributionProductLib::prepareOrder($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));

		// L'autre grille, qui retire la première date entre cette lecture et la transaction.
		$eSubscriptionDistributionFirst = $eSubscriptionRead['cSubscriptionDistributionOrder'][$eDistributionFirst['id']];
		SubscriptionDistributionProductLib::deleteBySubscriptionDistributions(new \Collection([$eSubscriptionDistributionFirst]));
		SubscriptionDistributionLib::delete($eSubscriptionDistributionFirst);

		SubscriptionDistributionProductLib::synchronizeBySubscription($eSubscriptionRead, [
			'number' => [
				$eDistributionFirst['id'].'_'.$eProduct['id'] => '2',
				$eDistributionSecond['id'].'_'.$eProduct['id'] => '1'
			]
		]);

		$this->assertEquals([
			$eDistributionFirst['id'] => [$eProduct['id'] => 2.0],
			$eDistributionSecond['id'] => [$eProduct['id'] => 1.0]
		], $this->cells($eSubscription), 'la grille écrit sa case sous une ligne de date que la lecture de la page croyait encore là');

	}

	public function testADateClosesWhenTheCustomerSaleRefusesLines(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractSeason, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContractSeason);
		$eCustomer = $this->customer($eStructureAmap, 'Élise');

		[$eDistributionFirst, $eDistributionSecond] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		// Le panier de saison fait naître la vente de l'adhérente sur la première date.
		$this->engage($eStructureAmap, $eContractSeason, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eContract = $this->contract($eProducer, $this->getDeliveryDate($eDistributionFirst), $this->getDeliveryDate($this->nth($cDistribution, 2)));
		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);
		$this->line($eContract, $eProduct, ContractProductLib::getByContract($eContractSeason)->first()['catalog'], NULL);
		$this->open($eContract);

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '1'
		]);

		$cSale = SaleLib::createByDistribution($eProducer, $eDistributionFirst);

		if($this->assertDecorPresent($cSale->notEmpty(), 'la vente du panier de saison') === FALSE) {
			return;
		}

		$field = 'name="number['.$eDistributionFirst['id'].'_'.$eProduct['id'].']"';

		$this->assertTrue(str_contains($this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), TRUE), $field), 'témoin : une vente qui accueille encore des lignes ferme la date');

		$this->updatePreparationStatus($cSale->first(), \selling\Sale::DELIVERED);

		$this->assertFalse(str_contains($this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), TRUE), $field), 'la date dont la vente de l\'adhérente refuse toute ligne reste modifiable');

		$this->assertEquals([\FailAction::class, 'SubscriptionDistributionProduct::number.closed'], $this->executePage('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'number' => [
				$eDistributionFirst['id'].'_'.$eProduct['id'] => '1',
				$eDistributionSecond['id'].'_'.$eProduct['id'] => '1'
			]
		]), 'une case postée sur une date que la vente de l\'adhérente ne servira pas n\'est pas refusée');

		$this->assertEquals([
			$eDistributionSecond['id'] => [$eProduct['id'] => 1.0]
		], $this->cells($eSubscription), 'le refus a écrit une case');

	}

	/**
	 * Le producteur inscrit à la main une adhérente dont la vente de la première date, née de son
	 * panier de saison, n'accueille plus de ligne : la date commandée ne serait jamais servie, et
	 * l'inscription la refuse sous sa case sans rien écrire. La même inscription sans cette date
	 * passe, et son minimum ne compte que les dates restantes.
	 */
	public function testANewSubscriptionByTheProducerRefusesADateWhoseSaleRefusesLines(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer, $cSale] = $this->refusingScene(Contract::ORDER_BY_DATE);

		if($this->assertDecorPresent($cSale->notEmpty(), 'la vente du panier de saison') === FALSE) {
			return;
		}

		[$eDistributionFirst, $eDistributionSecond] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		$customersProducer = $this->countCustomersProducer($eContract);

		$this->assertEquals([\FailAction::class, 'SubscriptionDistributionProduct::number.closed'], $this->executePage('amap/subscription:doCreate', $this->postGrid($eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '1',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '1'
		]) + ['origin' => 'contract']), 'le producteur commande une date que la vente de l\'adhérente ne servira pas');

		$this->assertTrue($this->subscriptionOf($eContract, $eCustomer)->empty(), 'l\'inscription refusée a été écrite');
		$this->assertEquals($customersProducer, $this->countCustomersProducer($eContract), 'l\'inscription refusée a créé une fiche chez le producteur');

		$this->assertEquals(\RedirectAction::class, $this->executePage('amap/subscription:doCreate', $this->postGrid($eContract, $eCustomer, $ePoint, [
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '1'
		]) + ['origin' => 'contract'])[0], 'l\'inscription qui se passe de la date refusée ne passe pas');

		$eSubscription = $this->subscriptionOf($eContract, $eCustomer);

		$this->assertEquals([
			$eDistributionSecond['id'] => [$eProduct['id'] => 1.0]
		], $this->cells($eSubscription), 'l\'inscription n\'a pas écrit la seule date retenue');

		$this->assertEquals($customersProducer, $this->countCustomersProducer($eContract), 'l\'inscription n\'a pas retrouvé la fiche de l\'adhérente chez le producteur');

	}

	/**
	 * Le même refus sur une saison de paniers : la date cochée dont la vente n'accueille plus de
	 * ligne se refuse sous les dates, avec sa date.
	 */
	public function testANewSeasonBasketByTheProducerRefusesADateWhoseSaleRefusesLines(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer, $cSale] = $this->refusingScene(Contract::SEASON_BASKET);

		if($this->assertDecorPresent($cSale->notEmpty(), 'la vente du panier de saison') === FALSE) {
			return;
		}

		$this->assertEquals([\FailAction::class, 'Subscription::dates.preparing'], $this->executePage('amap/subscription:doCreate', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + ['origin' => 'contract']), 'le producteur retient une date que la vente de l\'adhérente ne servira pas');

		$this->assertTrue($this->subscriptionOf($eContract, $eCustomer)->empty(), 'l\'inscription refusée a été écrite');

		$this->assertEquals(\RedirectAction::class, $this->executePage('amap/subscription:doCreate', $this->post($eContract, $eCustomer, $eProduct, $ePoint, array_slice($cDistribution->getIds(), 1)) + ['origin' => 'contract'])[0], 'l\'inscription qui se passe de la date refusée ne passe pas');

	}

	/**
	 * Le même refus quand l'adhérente souscrit elle-même : elle lit sa propre commande, pas celle
	 * d'« un adhérent » que le producteur engage.
	 */
	public function testTheMemberWhoSubscribesReadsTheRefusalAboutHerOwnOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eUserMember = $this->createMember();

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomer, $cSale] = $this->refusingScene(Contract::SEASON_BASKET, $eUserMember);

		if($this->assertDecorPresent($cSale->notEmpty(), 'la vente du panier de saison') === FALSE) {
			return;
		}

		$this->connect($eUserMember['id']);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::dates.preparingOwn'],
			$this->executePage('amap/subscription:doSubscribe', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent()),
			'l\'adhérente qui souscrit elle-même lit le refus écrit pour le producteur'
		);

		$this->assertTrue($this->subscriptionOf($eContract, $eCustomer)->empty(), 'la souscription refusée a été écrite');

	}

	/**
	 * Une adhérente engagée sur le panier de saison de la scène, dont la vente de la première date
	 * est livrée et n'accueille donc plus de ligne, et un second contrat du même producteur sur les
	 * mêmes dates, du profil demandé, où elle n'a pas encore souscrit.
	 */
	private function refusingScene(string $profile, \user\User $eUserMember = new \user\User()): array {

		[$eStructureAmap, $eContractSeason, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContractSeason);
		$eCustomer = $this->customer($eStructureAmap, 'Élise', $eUserMember);

		$this->engage($eStructureAmap, $eContractSeason, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eContract = $this->contract($eProducer, $this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, 2)));
		$this->tune($eContract, ['profile' => $profile]);
		$this->line($eContract, $eProduct, ContractProductLib::getByContract($eContractSeason)->first()['catalog'], ($profile === Contract::ORDER_BY_DATE) ? NULL : 1.0);
		$this->open($eContract);

		$cSale = SaleLib::createByDistribution($eProducer, $this->nth($cDistribution, 0));

		if($cSale->notEmpty()) {
			$this->updatePreparationStatus($cSale->first(), \selling\Sale::DELIVERED);
		}

		return [$eStructureAmap, ContractLib::getById($eContract['id']), $eProduct, $ePoint, $cDistribution, $eCustomer, $cSale];

	}

	/** La souscription de cet adhérent à ce contrat, ou une souscription vide. */
	/** La souscription relue et préparée comme la fiche la prépare pour sa grille. */
	private function orderPrepared(Subscription $eSubscription): Subscription {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);
		$cSubscriptionDistributionRead = SubscriptionDistributionLib::getBySubscription($eSubscriptionRead);
		SubscriptionDistributionLib::fillInContract($eSubscriptionRead, $cSubscriptionDistributionRead);
		SubscriptionDistributionProductLib::prepareOrder($eSubscriptionRead, $cSubscriptionDistributionRead);

		return $eSubscriptionRead;

	}

	private function subscriptionOf(Contract $eContract, \selling\Customer $eCustomer): Subscription {

		return Subscription::model()
			->select(['id'])
			->whereContract($eContract)
			->whereCustomer($eCustomer)
			->get();

	}

	/** Les fiches de la structure productrice de ce contrat. */
	private function countCustomersProducer(Contract $eContract): int {

		return \selling\Customer::model()
			->whereStructure($this->producer($eContract)['producer'])
			->count();

	}

	public function testTheRecopyNeedsTwoOpenDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$number = [];

		foreach($cDistribution as $eDistribution) {
			$number[$eDistribution['id'].'_'.$eProduct['id']] = '1';
		}

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, $number);

		$this->assertTrue(str_contains($this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), TRUE), 'amap-subscription-grid-copy'), 'témoin : trois dates ouvertes n\'offrent plus la recopie');

		SaleLib::createByDistribution($this->producer($eContract), $this->nth($cDistribution, 0));
		SaleLib::createByDistribution($this->producer($eContract), $this->nth($cDistribution, 1));

		$this->assertFalse(str_contains($this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), TRUE), 'amap-subscription-grid-copy'), 'la recopie s\'offre sur une seule date ouverte, où elle ne fait rien');

	}

	public function testTheFormulaGestureIsClosedOnAnOrderByDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '1'
		]);

		$eSubscription = SubscriptionLib::getById($eSubscription['id']);

		$this->assertFalse($eSubscription->acceptUpdateProduct(), 'le changement de formule s\'ouvre sur une commande par date');
		$this->assertTrue($eSubscription->assertUpdateOrder(), 'la commande ne se modifie pas après la signature');

		$this->assertEquals('acceptUpdateProduct', $this->executePage('amap/subscription:updateProduct', ['id' => $eSubscription['id']], 'GET')[1], 'la route du changement de formule ne refuse pas la commande par date');

	}

	/**
	 * Une distribution déplacée après la suivante garde sa place dans l'ordre de création, que la
	 * base rend sans tri : la fiche, le document et l'accusé doivent pourtant suivre le calendrier.
	 */
	public function testAMovedDateKeepsTheCalendarOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		// `period()` part du jour. Figée en juin, la saison tient dans une année, et ses dates s'écrivent
		// sans l'année que les titres cherchés plus bas ne portent pas.
		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		[$eDistributionMoved, $eDistributionFirst, $eDistributionLast] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1), $this->nth($cDistribution, 2)];

		$this->redate($eDistributionMoved, new \DateTimeImmutable($this->getDeliveryDate($eDistributionFirst))->modify('+3 days')->format('Y-m-d'));

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionMoved['id'].'_'.$eProduct['id'] => '1',
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '2',
			$eDistributionLast['id'].'_'.$eProduct['id'] => '3'
		]);

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscriptionRead);

		$this->assertEquals([$eDistributionFirst['id'], $eDistributionMoved['id'], $eDistributionLast['id']], array_values($cSubscriptionDistribution->getColumnCollection('distribution')->getIds()), 'les lignes de date ne suivent pas le calendrier');

		$dayFirst = DistributionUi::getDayTitle($this->getDeliveryDate($eDistributionFirst));
		$dayMoved = DistributionUi::getDayTitle($this->getDeliveryDate($eDistributionMoved));

		$document = $this->engagement($eSubscription);

		$this->assertTrue($this->before($document, $dayFirst, $dayMoved), 'le document ne suit pas le calendrier');

		[, $text, $html] = MailUi::getSubscriptionSignedMail(SubscriptionLib::getForMail($eSubscription));

		$this->assertTrue($this->before($text, $dayFirst.' : ', $dayMoved.' : '), 'le corps texte de l\'accusé ne suit pas le calendrier');
		$this->assertTrue($this->before($html, $dayFirst, $dayMoved), 'l\'accusé ne suit pas le calendrier');

	}

	public function testTheEngagedProductsCountTheGrid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$this->assertEquals([], SubscriptionLib::getEngagedProductIdsByContract($eContract), 'un produit est engagé avant toute souscription');

		$this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$this->nth($cDistribution, 1)['id'].'_'.$eProductSecond['id'] => '1'
		]);

		$this->assertEquals([$eProductSecond['id']], SubscriptionLib::getEngagedProductIdsByContract($eContract), 'le produit commandé par la grille n\'est pas engagé');

	}

	public function testTheRenewalNamesTheMissingProduct(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene(4);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContractFrom);

		$eCustomerOther = $this->customer($eStructureAmap, 'Octave', email: 'zzrenew.octave@example.org');

		// Odile finit sur le second produit, que la cible ne porte pas ; Octave sur le premier.
		$this->engageGrid($eStructureAmap, $eContractFrom, $eCustomer, $ePoint, [
			$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '1',
			$this->nth($cDistribution, 1)['id'].'_'.$eProductSecond['id'] => '2'
		]);

		$this->engageGrid($eStructureAmap, $eContractFrom, $eCustomerOther, $ePoint, [
			$this->nth($cDistribution, 0)['id'].'_'.$eProductSecond['id'] => '1',
			$this->nth($cDistribution, 1)['id'].'_'.$eProduct['id'] => '2'
		]);

		$eProducer = $this->producer($eContractFrom);

		$eContractTo = $this->contract($eProducer, $this->getDeliveryDate($this->nth($cDistribution, 2)), $this->getDeliveryDate($this->nth($cDistribution, 3)));
		$this->tune($eContractTo, ['profile' => Contract::ORDER_BY_DATE]);
		$this->line($eContractTo, $eProduct, ContractProductLib::getByContract($eContractFrom)->first()['catalog'], NULL);
		$this->open($eContractTo);

		$eContractTo = ContractLib::getByProducerAndId($eProducer, $eContractTo['id']);
		$eContractFrom = ContractLib::getByProducerAndId($eProducer, $eContractFrom['id']);

		$cSubscriptionFrom = SubscriptionLib::getRenewal($eContractFrom, SubscriptionLib::getNewForRenewal($eContractTo));

		$renewal = [];

		foreach($cSubscriptionFrom as $eSubscriptionFrom) {
			$renewal[$eSubscriptionFrom['customer']['id']] = $eSubscriptionFrom;
		}

		$this->assertEquals(SubscriptionLib::RENEWAL_PRODUCT, $renewal[$eCustomer['id']]['renewal'], 'la dernière commande sans équivalent est reprise');
		$this->assertEquals($eProductSecond['id'], $renewal[$eCustomer['id']]['eProductMissing']['id'], 'le rapport ne nomme pas le produit qui manque');
		$this->assertEquals(SubscriptionLib::RENEWAL_READY, $renewal[$eCustomerOther['id']]['renewal'], 'la dernière commande qui a son équivalent n\'est pas reprise');

	}

	/**
	 * Une ligne négative, consigne ou remise, se commande avec d'autres produits à la même date, et le
	 * total de chaque date reste positif ou nul. Seule, elle passerait le total sous zéro : la case se
	 * refuse et rien n'est écrit.
	 */
	public function testANegativeLineIsRefusedWhenItsDateTotalFallsBelowZero(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , $ePoint, $cDistribution] = $this->scene(3);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eProductDeposit = $this->formula($eContract, -1.0);

		[$eDistributionFirst, $eDistributionSecond] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		$cell = $eDistributionSecond['id'].'_'.$eProductDeposit['id'];

		[, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProductSecond['id'] => '1',
			$eDistributionFirst['id'].'_'.$eProductDeposit['id'] => '1',
			$cell => '1'
		]));

		$this->assertEquals([['SubscriptionDistributionProduct::number.negative', 'number['.$cell.']']], array_map(fn(array $fail) => [$fail[0], $fail[2]], $fails), 'une consigne seule à une date passe la grille, ou se refuse ailleurs que sous sa case');
		$this->assertEquals(0, Subscription::model()->whereContract($eContract)->count(), 'le refus a laissé une souscription derrière lui');

		[$eSubscription, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProductSecond['id'] => '1',
			$eDistributionFirst['id'].'_'.$eProductDeposit['id'] => '1'
		]));

		$this->assertEquals([], $fails, 'une consigne commandée avec un produit plus cher est refusée');
		$this->assertTrue($eSubscription->notEmpty() and Subscription::model()->whereContract($eContract)->count() === 1, 'la commande avec sa consigne ne s\'écrit pas');

	}

	/**
	 * Quand toutes les lignes du contrat sont passées sous zéro, le total d'une date ne peut plus
	 * tenir : la case se refuse en disant que le contrat ne peut pas être souscrit, sans demander
	 * d'ajouter un produit que la grille n'offre pas.
	 */
	public function testAGridWithoutAPositiveLineSaysTheContractCannotBeSubscribed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eProductDeposit = $this->formula($eContract, -1.0);

		// Le prix d'une ligne est courant : les deux lignes positives passent sous zéro après coup.
		\catalog\Offer::model()
			->whereCatalog(ContractProductLib::getByContract($eContract)->first()['catalog'])
			->where('price > 0')
			->update(['price' => -2.0]);

		$cell = $this->nth($cDistribution, 0)['id'].'_'.$eProductDeposit['id'];

		[, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomer, $ePoint, [
			$cell => '1'
		]));

		$this->assertEquals([['SubscriptionDistributionProduct::number.unsubscribable', 'number['.$cell.']']], array_map(fn(array $fail) => [$fail[0], $fail[2]], $fails), 'la grille d\'un contrat sans ligne positive demande encore d\'ajouter un produit, ou se refuse ailleurs que sous la case');
		$this->assertDiffer(NULL, AlertUi::getError('SubscriptionDistributionProduct::number.unsubscribable'), 'le refus part sans un mot');
		$this->assertEquals(0, Subscription::model()->whereContract($eContract)->count(), 'le refus a laissé une souscription derrière lui');

	}

	public function testAnOrderByDateLineTakesNoQuantity(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContractScene, $eProduct, , $cDistribution] = $this->scene(3);

		$eProducer = $this->producer($eContractScene);
		$eCatalog = ContractProductLib::getByContract($eContractScene)->first()['catalog'];

		$eProductOther = $this->product(4.0);
		$this->offer($eCatalog, $eProductOther);

		$panel = fn(Contract $eContract) => new ContractProductUi()->create(
			$eContract,
			new ContractProduct(['contract' => $eContract, 'product' => new \product\Product(), 'catalog' => new \catalog\Catalog(), 'number' => NULL]),
			ContractProductLib::getPropertiesQuantity($eContract),
			ContractProductLib::getAddableProductsByContract($eContract, ContractProductLib::getSellableProductsByContract($eContract)),
			ContractProductLib::getOffersByContract($eContract),
			\product\UnitLib::getByStructure($eProducer['producer']),
			ContractProductLib::getNewProduct($eContract)
		)->body;

		$this->assertTrue(str_contains($panel(ContractLib::getByProducerAndId($eProducer, $eContractScene['id'])), 'name="number"'), 'témoin : le panier de saison ne demande plus sa quantité');

		$eContract = $this->createByScreens($eProducer, $eCatalog, $eProduct, $this->nth($cDistribution, 0), $this->nth($cDistribution, 2));

		$this->assertFalse(str_contains($panel($eContract), 'name="number"'), 'l\'ajout d\'un produit demande une quantité à une commande par date');

		// La route est celle du panneau, la quantité postée quand même, comme un formulaire forgé.
		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/contract:doCreateProduct', [
			'id' => $eContract['id'],
			'product' => $eProductOther['id'],
			'catalog' => $eCatalog['id'],
			'number' => '3'
		]), 'une ligne sans quantité est refusée sur une commande par date');

		$eContractProduct = ContractProduct::model()
			->select(['id', 'number'])
			->whereContract($eContract)
			->whereProduct($eProductOther)
			->get();

		if($this->assertDecorPresent($eContractProduct->notEmpty(), 'la ligne ajoutée') === FALSE) {
			return;
		}

		$this->assertEquals(NULL, $eContractProduct['number'], 'une commande par date retient une quantité au contrat');

		// Les deux tableaux de lignes, préparés comme la page les prépare.
		$tables = function(Contract $eContract) use ($eProducer): array {

			$eContract = ContractLib::getByProducerAndId($eProducer, $eContract['id']);

			ContractLib::prepareSettings($eContract);

			$cContractProduct = ContractProductLib::getByContract($eContract);
			ContractProductLib::applyPrices($cContractProduct);
			ContractProductLib::fillIngredients($cContractProduct->getColumnCollection('product'), \Clock::date(), onlyPublic: FALSE);

			$eContract['cContractProduct'] = $cContractProduct;
			ContractProductLib::fillEngaged($eContract);
			$eContract['productsRemovable'] = $eContract->acceptProductsLeft($cContractProduct->count() - 1);

			ContractProductLib::fillAmounts($eContract);

			$ccOffer = ContractProductLib::getOffersByContract($eContract);
			ContractProductLib::fillCandidates($eContract, $ccOffer);

			return [
				new ContractProductUi()->getLines($eContract),
				new ContractProductUi()->getTunnelLines($eProducer['producer'], $eContract, $ccOffer, ContractProductLib::getNewProduct($eContract))
			];

		};

		[, $tunnelSeason] = $tables($eContractScene);

		$this->assertTrue(str_contains($tunnelSeason, 'name="number['), 'témoin : la marche 3 du panier de saison ne demande plus la quantité');

		[, $tunnel] = $tables($eContract);

		$this->assertFalse(str_contains($tunnel, 'name="number['), 'la marche 3 d\'une commande par date demande une quantité par ligne');

		// La marche 3 et la roue, la quantité postée comme par un formulaire forgé.
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateProducts', [
			'id' => $eContract['id'],
			'product' => [0 => $eProduct['id'], 1 => $eProductOther['id']],
			'catalog' => [0 => $eCatalog['id'], 1 => $eCatalog['id']],
			'number' => [0 => '2', 1 => '3']
		]), 'la marche 3 refuse les lignes d\'une commande par date');

		$numbers = [];

		foreach(ContractProduct::model()->select(['number'])->whereContract($eContract)->getCollection() as $eContractProductPosted) {
			$numbers[] = $eContractProductPosted['number'];
		}

		$this->assertEquals([NULL, NULL], $numbers, 'la marche 3 écrit une quantité sur une commande par date');

		// La roue d'une commande par date règle les bornes par date, jamais la quantité au contrat.
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateProduct', [
			'id' => $eContractProduct['id'],
			'number' => '2',
			'orderMin' => '1',
			'orderMax' => '4'
		]), 'la roue refuse les bornes d\'une ligne de commande par date');

		$eContractProductRead = ContractProduct::model()->select(['number', 'orderMin', 'orderMax'])->whereId($eContractProduct['id'])->get();

		$this->assertEquals([NULL, 1.0, 4.0], [$eContractProductRead['number'], $eContractProductRead['orderMin'], $eContractProductRead['orderMax']], 'la roue écrit une quantité, ou n\'écrit pas les bornes, sur une commande par date');

	}

	/**
	 * Une date figée porte sa raison, et la règle au-dessus de la grille donne le
	 * dernier instant où la prochaine date ouverte se modifie : la fermeture de ses commandes, que la
	 * vente attend pour naître (`SaleLib::getDueAt()`), et non plus la veille de R8.
	 */
	public function testAFrozenDateSaysWhyAndTheRuleSaysUntilWhen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$this->tune($eContract, ['saleDelay' => 2]);

		[$eDistributionFirst, $eDistributionSecond] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		// Les commandes de la deuxième date ferment la veille à midi (`redate()`). Le délai de deux jours
		// avant leur ouverture, qui annonçait la veille de R8, n'avance plus rien : la commande se
		// modifie jusqu'à la fermeture.
		$deliveryDate = $this->getDeliveryDate($eDistributionSecond);
		$this->redate($eDistributionSecond, $deliveryDate);
		$until = new \DateTimeImmutable($deliveryDate)->modify('-1 day')->format('Y-m-d').' 12:00:00';

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '2',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '1'
		]);

		SaleLib::createByDistribution($this->producer($eContract), $eDistributionFirst);

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);
		$cSubscriptionDistributionRead = SubscriptionDistributionLib::getBySubscription($eSubscriptionRead);
		SubscriptionDistributionLib::fillInContract($eSubscriptionRead, $cSubscriptionDistributionRead);
		SubscriptionDistributionProductLib::prepareOrder($eSubscriptionRead, $cSubscriptionDistributionRead);

		$this->assertEquals([$eDistributionFirst['id'] => SubscriptionDistributionProductLib::CLOSED_PREPARING], $eSubscriptionRead['closed'], 'la date dont la vente est née ne se dit pas en préparation');
		$this->assertEquals($eDistributionSecond['id'], $eSubscriptionRead['eDistributionOrderNext']['id'], 'la prochaine date ouverte n\'est pas la deuxième');
		$this->assertEquals($until, $eSubscriptionRead['orderUntil'], 'la règle ne s\'arrête pas à la fermeture des commandes de la date');

		// Une minute après la fermeture, la règle se tait, et la première date, passée, se dit passée.
		$this->setClock(new \DateTimeImmutable($until)->modify('+1 minute')->format('Y-m-d H:i:s'));

		$eSubscriptionRead = $this->orderPrepared($eSubscription);

		$this->assertEquals(SubscriptionDistributionProductLib::CLOSED_PAST, $eSubscriptionRead['closed'][$eDistributionFirst['id']], 'la date passée ne se dit pas passée');
		$this->assertEquals(NULL, $eSubscriptionRead['orderUntil'], 'la règle annonce un jour déjà passé');

	}

	/**
	 * Une minute après la fermeture des commandes d'une date, sa vente pas encore née, l'adhérent ne
	 * la modifie plus : la date se dit fermée sur sa fiche, et sa case postée quand même est refusée
	 * avec sa phrase. La date suivante, encore ouverte, se modifie toujours.
	 */
	public function testAfterTheOrdersCloseTheMemberIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eSubscription, $eProduct, $eDistributionClosed, $eDistributionNext] = $this->closingOrders();

		$this->connect($this->userMember);

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);
		SubscriptionDistributionProductLib::prepareOrder($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));

		$this->assertEquals([$eDistributionClosed['id'] => SubscriptionDistributionProductLib::CLOSED_ORDERS], $eSubscriptionRead['closed'], 'la date aux commandes fermées reste ouverte à l\'adhérent');

		$this->assertEquals([\FailAction::class, 'SubscriptionDistributionProduct::number.ordersClosed'], $this->executePage('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'number' => [
				$eDistributionClosed['id'].'_'.$eProduct['id'] => '3',
				$eDistributionNext['id'].'_'.$eProduct['id'] => '1'
			]
		]), 'l\'adhérent modifie une date dont les commandes sont fermées');

		$this->assertEquals(2.0, $this->ordered($eSubscription, $eDistributionClosed, $eProduct), 'la case refusée a été écrite');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'number' => [
				$eDistributionClosed['id'].'_'.$eProduct['id'] => '2',
				$eDistributionNext['id'].'_'.$eProduct['id'] => '4'
			]
		]), 'l\'adhérent ne modifie plus la date suivante, encore ouverte');

		$this->assertEquals(4.0, $this->ordered($eSubscription, $eDistributionNext, $eProduct), 'la date suivante n\'a pas pris sa case');

	}

	/**
	 * Entre la fermeture des commandes et la naissance de la vente, le producteur garde la main sur
	 * la grille (décision du 10/10) : la même case, une minute après la fermeture, passe chez lui.
	 */
	public function testAfterTheOrdersCloseTheProducerKeepsTheHand(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eSubscription, $eProduct, $eDistributionClosed, $eDistributionNext] = $this->closingOrders();

		$this->connect($this->userProducer);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'origin' => Contract::PRODUCER,
			'number' => [
				$eDistributionClosed['id'].'_'.$eProduct['id'] => '3',
				$eDistributionNext['id'].'_'.$eProduct['id'] => '1'
			]
		]), 'le producteur ne corrige plus une date aux commandes fermées dont la vente n\'est pas née');

		$this->assertEquals(3.0, $this->ordered($eSubscription, $eDistributionClosed, $eProduct), 'la correction du producteur n\'est pas écrite');

	}

	/**
	 * La commande figée à la clôture des souscriptions (`Contract::isOrderFrozen()`), sur la commande
	 * par date de l'adhérente qui a signé : le jour de la clôture, sa grille reste ouverte ; le
	 * lendemain, toutes ses dates à venir se ferment à elle, sa case postée est refusée avec sa phrase
	 * et rien n'est écrit, alors que les commandes de ces dates sont encore ouvertes.
	 */
	public function testTheFrozenOrderClosesTheGridToTheMemberAfterTheClosure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eSubscription, $eProduct, $eDistributionFirst, $eDistributionNext] = $this->frozenOrders(TRUE);

		$this->connect($this->userMember);

		$this->assertEquals([], $this->closedFor($eSubscription), 'le jour de la clôture, la grille se ferme déjà');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'number' => [
				$eDistributionFirst['id'].'_'.$eProduct['id'] => '3',
				$eDistributionNext['id'].'_'.$eProduct['id'] => '1'
			]
		]), 'le jour de la clôture, l\'adhérente ne change plus sa commande');

		$this->setClock('2026-06-02 10:00:00');

		$this->assertEquals(
			array_fill_keys([$eDistributionFirst['id'], $eDistributionNext['id'], $this->eDistributionThird['id']], SubscriptionDistributionProductLib::CLOSED_SUBSCRIPTIONS),
			$this->closedFor($eSubscription),
			'le lendemain de la clôture, les dates à venir restent ouvertes à l\'adhérente'
		);

		$this->assertEquals([\FailAction::class, 'SubscriptionDistributionProduct::number.subscriptions'], $this->executePage('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'number' => [
				$eDistributionFirst['id'].'_'.$eProduct['id'] => '5',
				$eDistributionNext['id'].'_'.$eProduct['id'] => '1'
			]
		]), 'l\'adhérente change une commande figée');

		$this->assertEquals(3.0, $this->ordered($eSubscription, $eDistributionFirst, $eProduct), 'la case refusée a été écrite');

	}

	/**
	 * Le même contrat sans l'option : le lendemain de la clôture, la grille de l'adhérente reste
	 * ouverte, comme avant le lot.
	 */
	public function testWithoutTheOptionTheGridStaysOpenAfterTheClosure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eSubscription, $eProduct, $eDistributionFirst, $eDistributionNext] = $this->frozenOrders(FALSE);

		$this->setClock('2026-06-02 10:00:00');

		$this->connect($this->userMember);

		$this->assertEquals([], $this->closedFor($eSubscription), 'sans l\'option, la clôture ferme la grille');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'number' => [
				$eDistributionFirst['id'].'_'.$eProduct['id'] => '5',
				$eDistributionNext['id'].'_'.$eProduct['id'] => '1'
			]
		]), 'sans l\'option, l\'adhérente ne change plus sa commande après la clôture');

		$this->assertEquals(5.0, $this->ordered($eSubscription, $eDistributionFirst, $eProduct), 'sans l\'option, la case n\'est pas écrite');

	}

	/**
	 * Le producteur garde la main sur la commande figée (`Subscription::canUpdateOrderClosed()`) : le
	 * lendemain de la clôture, sa grille reste ouverte et sa case s'écrit, et sa fiche dit la commande
	 * figée comme celle de l'adhérente.
	 */
	public function testTheProducerStillWritesTheFrozenOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eSubscription, $eProduct, $eDistributionFirst, $eDistributionNext] = $this->frozenOrders(TRUE);

		$this->setClock('2026-06-02 10:00:00');

		$this->connect($this->userProducer);

		$this->assertEquals([], $this->closedFor($eSubscription), 'la commande figée se ferme au producteur');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'origin' => Contract::PRODUCER,
			'number' => [
				$eDistributionFirst['id'].'_'.$eProduct['id'] => '4',
				$eDistributionNext['id'].'_'.$eProduct['id'] => '1'
			]
		]), 'le producteur ne change plus la commande figée');

		$this->assertEquals(4.0, $this->ordered($eSubscription, $eDistributionFirst, $eProduct), 'la case du producteur n\'est pas écrite');

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);
		SubscriptionDistributionProductLib::prepareOrder($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));

		$this->assertTrue($eSubscriptionRead['orderFrozen'], 'la fiche du producteur ne dit pas la commande figée');

		// La date limite tue est celle de l'adhérente, que le décor laisse à venir sur la prochaine date.
		$this->assertTrue(SubscriptionDistributionProductLib::getOrderUntil($eSubscriptionRead['contract'], $eSubscriptionRead['eDistributionOrderNext']) !== NULL, 'le décor n\'a aucune date limite à taire');
		$this->assertEquals(NULL, $eSubscriptionRead['orderUntil'], 'la fiche du producteur annonce une date limite sur la commande figée');

	}

	/**
	 * Le brouillon n'est pas une commande enregistrée : le lendemain de la clôture, celui d'une
	 * adhérente reste ouvert à elle sur toutes ses dates, et ne se dit pas figé.
	 */
	public function testTheFrozenOrderLeavesTheDraftOpen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $eDistributionFirst, , $eCustomerMember] = $this->closingScene();

		$this->tune($eContract, ['subscriptionEndClosesOrder' => TRUE, 'subscriptionEndAt' => '2026-06-01']);

		[$eSubscription, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomerMember, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '2'
		]));

		$this->assertEquals([], $fails, 'le brouillon est refusé');
		$this->assertEquals(Subscription::DRAFT, SubscriptionLib::getById($eSubscription['id'])['status'], 'la souscription n\'est pas un brouillon');

		$this->setClock('2026-06-02 10:00:00');

		$this->connect($this->userMember);

		$this->assertEquals([], $this->closedFor($eSubscription), 'le brouillon se ferme à l\'adhérente après la clôture');

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);
		SubscriptionDistributionProductLib::prepareOrder($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));

		$this->assertFalse($eSubscriptionRead['orderFrozen'], 'le brouillon se dit figé');

	}

	/**
	 * L'accueil ne propose plus de commander une date de la commande figée : la troisième date, où
	 * l'adhérente n'a encore rien commandé, se proposait la veille de la clôture et ne se propose
	 * plus le lendemain, ses commandes encore ouvertes. C'est la même lecture que le rappel des
	 * commandes (`RemindLib`, `getHome()`), qui se tait donc avec elle.
	 */
	public function testTheHomeStopsOfferingTheFrozenOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eSubscription] = $this->frozenOrders(TRUE);

		$dateThird = $this->getDeliveryDate($this->eDistributionThird);

		// L'accueil de l'adhérente, à qui la commande figée se ferme : le producteur, qui la change
		// encore, n'en est pas le lecteur, et le rappel la relit sans session, où personne ne la change.
		$this->connect($this->userMember);

		$home = fn() => SubscriptionDistributionLib::getHome(SubscriptionLib::getRunningByAmapAndCustomer($this->eStructureFrozen, $eSubscription['customer']), $dateThird, $eSubscription['customer']);

		$this->assertEquals([$eSubscription['id']], $home()['cSubscriptionOrder']->getIds(), 'le jour de la clôture, la troisième date ne se propose pas à commander');

		$this->setClock('2026-06-02 10:00:00');

		$this->assertTrue($home()['cSubscriptionOrder']->empty(), 'le lendemain de la clôture, la commande figée se propose encore à passer');

	}

	/**
	 * Les refus du réglage, posté par le panneau des souscriptions (`doUpdateRule`) : l'option sans
	 * clôture, la clôture vidée sous l'option, et, une souscription signée, la clôture avancée et
	 * l'option changée. Éteindre l'option et vider la clôture dans le même envoi passe, et la clôture
	 * reculée aussi.
	 */
	public function testTheSettingRefusesWhatWouldFreezeEarlier(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $eDistributionFirst, , $eCustomerMember] = $this->closingScene();

		$this->connect($this->userProducer);

		$this->assertEquals([\FailAction::class, 'Contract::subscriptionEndAt.closesOrder'], $this->postRule($eContract, TRUE, NULL), 'l\'option passe sans clôture');

		$this->assertEquals([\ReloadAction::class, NULL], $this->postRule($eContract, TRUE, '2026-06-01'), 'l\'option est refusée avec une clôture');
		$this->assertTrue($this->readContract($eContract)['subscriptionEndClosesOrder'], 'l\'option n\'est pas écrite');

		$this->assertEquals([\FailAction::class, 'Contract::subscriptionEndAt.closesOrder'], $this->postRule($eContract, TRUE, NULL), 'la clôture se vide sous l\'option');

		$this->assertEquals([\ReloadAction::class, NULL], $this->postRule($eContract, FALSE, NULL), 'éteindre l\'option et vider la clôture d\'un même envoi est refusé');
		$this->assertEquals(['subscriptionEndClosesOrder' => FALSE, 'subscriptionEndAt' => NULL], $this->readContract($eContract)->extracts(['subscriptionEndClosesOrder', 'subscriptionEndAt']), 'l\'envoi n\'a pas tout écrit');

		$this->assertEquals([\ReloadAction::class, NULL], $this->postRule($eContract, TRUE, '2026-06-05'), 'l\'option est refusée avant toute signature');
		$this->assertEquals([\ReloadAction::class, NULL], $this->postRule($eContract, TRUE, '2026-06-01'), 'la clôture n\'avance pas avant toute signature');

		$this->connect(self::USER);

		$this->engageGrid($eStructureAmap, $this->readContract($eContract), $eCustomerMember, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '2'
		]);

		$this->connect($this->userProducer);

		$this->assertEquals([\FailAction::class, 'Contract::subscriptionEndAt.closesOrder'], $this->postRule($eContract, TRUE, '2026-05-31'), 'la clôture avance après une signature');
		$this->assertEquals([\FailAction::class, 'Contract::subscriptionEndClosesOrder.signed'], $this->postRule($eContract, FALSE, '2026-06-01'), 'l\'option s\'éteint après une signature');
		$this->assertEquals(['subscriptionEndClosesOrder' => TRUE, 'subscriptionEndAt' => '2026-06-01'], $this->readContract($eContract)->extracts(['subscriptionEndClosesOrder', 'subscriptionEndAt']), 'un envoi refusé a écrit');

		$this->assertEquals([\ReloadAction::class, NULL], $this->postRule($eContract, TRUE, '2026-06-10'), 'la clôture ne recule plus après une signature');
		$this->assertEquals('2026-06-10', $this->readContract($eContract)['subscriptionEndAt'], 'la clôture reculée n\'est pas écrite');

	}

	/**
	 * L'option n'existe qu'en commande par date et part avec les réglages du contrat : l'onglet
	 * Paramètres l'écrit (`doUpdateSettings`), le panier de saison ne la porte pas, et la copie d'un
	 * contrat la garde (`ContractLib::duplicate()`).
	 */
	public function testTheOptionFollowsTheSettingsAndTheCopy(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->closingScene();

		$this->connect($this->userProducer);

		$eContractRead = $this->readContract($eContract);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateSettings', [
			'id' => $eContract['id'],
			'places' => '',
			'subscriptionEndClosesOrder' => '1',
			'subscriptionEndAt' => '2026-06-01',
			'subscriptionDelay' => '',
			'subscriptionLate' => $eContractRead['subscriptionLate'],
			'distributionsMin' => '',
			'orderDelay' => '',
			'paymentMode' => Contract::SALE,
			'paymentMethods' => [\payment\MethodLib::getByFqn($eContractRead['producer']['producer'], \payment\MethodLib::CASH)['id']],
			'invoicing' => Contract::MONTHLY,
			'paymentIban' => '',
			'paymentTransferLabel' => '',
			'paymentCheckOrder' => '',
			'conditions' => ''
		]), 'les réglages sont refusés');

		$this->assertTrue($this->readContract($eContract)['subscriptionEndClosesOrder'], 'les réglages n\'écrivent pas l\'option');

		$eContractOriginal = $this->readContract($eContract);

		// Le compte que `doDuplicate` pose avant de construire la copie (`Contract::startAt.heldDates`).
		$eContractOriginal['producer']['holds'] = DistributionHolderLib::countUpcomingByProducer($eContractOriginal['producer']);

		$eContractCopy = ContractLib::duplicate($eContractOriginal, NULL, ['startAt' => $eContractRead['startAt'], 'endAt' => $eContractRead['endAt']]);

		$this->assertTrue($this->readContract($eContractCopy)['subscriptionEndClosesOrder'], 'la copie perd l\'option');

		$this->assertEquals([], ContractLib::getPropertiesClosesOrder(new Contract(['profile' => Contract::SEASON_BASKET])), 'le panier de saison porte l\'option');

	}

	/**
	 * Un contrat neuf n'a pas de clôture enregistrée : l'étape `closesOrder`, qui la compare à la
	 * clôture postée, le construit comme le tunnel et les décors (`ContractLib::getNew()`, puis
	 * `getPropertiesCreate()`), sans option comme avec celle que la copie reporte.
	 */
	public function testANewContractBuildsBeforeItHasAClosure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->closingScene();

		$eContractRead = $this->readContract($eContract);

		// Le compte que la page pose avant de construire (`Contract::startAt.heldDates`).
		$eProducer = clone $eContractRead['producer'];
		$eProducer['holds'] = DistributionHolderLib::countUpcomingByProducer($eProducer);

		$build = function(bool $closesOrder, string $subscriptionEndAt) use ($eProducer, $eContractRead): \FailWatch {

			$eContractNew = ContractLib::getNew($eProducer);
			$eContractNew['subscriptionEndClosesOrder'] = $closesOrder;

			$fw = new \FailWatch();

			$eContractNew->build(ContractLib::getPropertiesCreate(), [
				'name' => 'zzTest neuf '.uniqid(),
				'profile' => Contract::ORDER_BY_DATE,
				'startAt' => $eContractRead['startAt'],
				'endAt' => $eContractRead['endAt'],
				'subscriptionEndAt' => $subscriptionEndAt,
				'places' => ''
			], new \PropertyList('create'));

			return $fw;

		};

		$fw = $build(FALSE, '');
		$this->assertTrue($fw->ok(), 'le contrat neuf sans clôture est refusé : '.json_encode($fw->get()));

		$fw = $build(FALSE, '2026-06-01');
		$this->assertTrue($fw->ok(), 'le contrat neuf avec une clôture est refusé : '.json_encode($fw->get()));

		$fw = $build(TRUE, '2026-06-01');
		$this->assertTrue($fw->ok(), 'le contrat neuf qui reporte l\'option est refusé : '.json_encode($fw->get()));

		$this->assertTrue($build(TRUE, '')->has('Contract::subscriptionEndAt.closesOrder'), 'le contrat neuf prend l\'option sans clôture');

	}

	/**
	 * La borne de la commande figée est celle de `hasSubscriptionEndAhead()` : le jour de la clôture
	 * reste ouvert, le lendemain fige, et une clôture vide, que les listes refusent avec l'option mais
	 * qu'une ligne écrite hors d'elles porterait, ne fige rien.
	 */
	public function testTheFrozenOrderReadsTheClosureBound(): void {

		$this->setClock('2026-06-01 10:00:00');

		$frozen = fn(bool $closesOrder, ?string $subscriptionEndAt): bool => new Contract([
			'subscriptionEndClosesOrder' => $closesOrder,
			'subscriptionEndAt' => $subscriptionEndAt
		])->isOrderFrozen();

		$this->assertFalse($frozen(TRUE, '2026-06-01'), 'le jour de la clôture fige la commande');
		$this->assertTrue($frozen(TRUE, '2026-05-31'), 'le lendemain de la clôture laisse la commande ouverte');
		$this->assertFalse($frozen(FALSE, '2026-05-31'), 'la commande est figée sans l\'option');
		$this->assertFalse($frozen(TRUE, NULL), 'une clôture vide fige la commande');

	}

	/**
	 * La scène de la commande figée : la commande par date de `closingScene()` sur trois dates, sa
	 * clôture le jour de l'horloge, l'option posée ou non, et l'adhérente qui a son compte, signée
	 * sur les deux premières dates. La troisième n'a aucune ligne.
	 */
	private function frozenOrders(bool $closesOrder): array {

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $eDistributionFirst, $eDistributionNext, $eCustomerMember, , $cDistribution] = $this->closingScene();

		// Écrit comme `tune()` le fait des réglages qu'aucune création ne poste : le test des réglages
		// éprouve ce que `build()` en refuse, celui-ci la grille d'un contrat déjà réglé.
		$this->tune($eContract, ['subscriptionEndClosesOrder' => $closesOrder, 'subscriptionEndAt' => '2026-06-01']);

		$this->eStructureFrozen = $eStructureAmap;
		$this->eDistributionThird = $this->nth($cDistribution, 2);

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomerMember, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '2',
			$eDistributionNext['id'].'_'.$eProduct['id'] => '1'
		]);

		return [$eSubscription, $eProduct, $eDistributionFirst, $eDistributionNext];

	}

	/** L'AMAP et la troisième date de `frozenOrders()`. */
	private \structure\Structure $eStructureFrozen;
	private Distribution $eDistributionThird;

	/** Les dates closes de la grille, pour le compte connecté, comme la fiche les lit. */
	private function closedFor(Subscription $eSubscription): array {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);
		SubscriptionDistributionProductLib::prepareOrder($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));

		return $eSubscriptionRead['closed'];

	}

	/** Le panneau des souscriptions posté sur l'option et la clôture, les autres réglages vides. */
	private function postRule(Contract $eContract, bool $closesOrder, ?string $subscriptionEndAt): array {

		return $this->executePage('amap/contract:doUpdateRule', [
			'id' => $eContract['id'],
			'rule' => ContractLib::RULE_SUBSCRIPTIONS,
			'places' => '',
			'subscriptionEndClosesOrder' => $closesOrder ? '1' : '',
			'subscriptionEndAt' => $subscriptionEndAt ?? '',
			'subscriptionDelay' => '',
			'subscriptionLate' => $this->readContract($eContract)['subscriptionLate'],
		]);

	}

	private function readContract(Contract $eContract): Contract {
		return ContractLib::getByProducerAndId($eContract['producer'], $eContract['id']);
	}

	/**
	 * Une souscription neuve, posée par l'adhérente une minute après la fermeture des commandes d'une
	 * date, ne la commande pas : la case postée est refusée avec sa phrase, et la souscription qui
	 * s'en passe ne porte aucune ligne pour cette date, que le cron ne lui ajoute pas ensuite.
	 */
	public function testANewSubscriptionAfterTheOrdersCloseDoesNotOrderTheClosedDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $eDistributionClosed, $eDistributionNext, $eCustomerMember, $orderEndAt] = $this->closingScene();

		$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('+1 minute')->format('Y-m-d H:i:s'));

		$this->connect($this->userMember);

		$this->assertNewSubscriptionRefusesTheClosedDate($eStructureAmap, $eContract, $eProduct, $ePoint, $eDistributionClosed, $eDistributionNext, $eCustomerMember);

	}

	/**
	 * La même souscription neuve, posée une fois la vente de la date née chez les autres adhérents :
	 * la date reste fermée, et le passage suivant du cron ne lui ajoute rien.
	 */
	public function testANewSubscriptionDoesNotOrderADateWhoseSalesExist(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $eDistributionClosed, $eDistributionNext, $eCustomerMember, $orderEndAt] = $this->closingScene();

		$eSubscriptionOther = $this->engageGrid($eStructureAmap, $eContract, $this->eCustomerOther, $ePoint, [
			$eDistributionClosed['id'].'_'.$eProduct['id'] => '1'
		]);

		$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('+1 minute')->format('Y-m-d H:i:s'));

		$this->serve($eDistributionClosed, $this->userMember);

		$this->assertEquals(1, $this->served($eSubscriptionOther, $eDistributionClosed), 'la vente de la date n\'est pas née chez l\'adhérent qui commandait');

		$this->assertNewSubscriptionRefusesTheClosedDate($eStructureAmap, $eContract, $eProduct, $ePoint, $eDistributionClosed, $eDistributionNext, $eCustomerMember);

	}

	/**
	 * Le producteur qui inscrit l'adhérente une minute après la fermeture garde la main, comme sur la
	 * grille (`Subscription::canUpdateOrderClosed()`) : la date se commande, et le cron la sert.
	 */
	public function testANewSubscriptionByTheProducerStillOrdersTheClosedDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $eDistributionClosed, $eDistributionNext, $eCustomerMember, $orderEndAt] = $this->closingScene();

		$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('+1 minute')->format('Y-m-d H:i:s'));

		$this->connect($this->userProducer);

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomerMember, $ePoint, [
			$eDistributionClosed['id'].'_'.$eProduct['id'] => '2',
			$eDistributionNext['id'].'_'.$eProduct['id'] => '1'
		]);

		$this->assertEquals(2.0, $this->ordered($eSubscription, $eDistributionClosed, $eProduct), 'le producteur ne commande plus une date aux commandes fermées');

		$this->serve($eDistributionClosed, $this->userProducer);

		$this->assertEquals(1, $this->served($eSubscription, $eDistributionClosed), 'le cron ne sert pas la date que le producteur a commandée');

	}

	/**
	 * Le formulaire de souscription, rendu par sa route une minute après la fermeture : l'adhérent n'a
	 * pas de champ sur la date fermée. Le producteur qui inscrit garde le champ, comme sur la grille.
	 */
	public function testTheNewSubscriptionFormShowsTheClosedDateClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, , $eDistributionClosed, $eDistributionNext, , $orderEndAt] = $this->closingScene();

		$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('+1 minute')->format('Y-m-d H:i:s'));

		$indexClosed = $eDistributionClosed['id'].'_'.$eProduct['id'];
		$indexNext = $eDistributionNext['id'].'_'.$eProduct['id'];

		$this->connect($this->userMember);

		$html = $this->renderView('amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire', 'amap/subscription', '/amap/{id@int}/contrats/{contract@int}/souscrire');

		$this->assertFalse(str_contains($html, 'name="number['.$indexClosed.']"'), 'l\'adhérent se voit proposer un champ sur la date aux commandes fermées');
		$this->assertTrue(str_contains($html, 'name="number['.$indexNext.']"'), 'la date suivante perd son champ');

		$eContract = Contract::model()->select(['id', 'producer' => ['producer']])->whereId($eContract['id'])->get();

		$this->connect($this->userProducer);

		$html = $this->renderView('ferme/'.$eContract['producer']['producer']['id'].'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/inscrire', 'amap/subscription', '/ferme/{id}/amap/{amap}/contrats/{contract@int}/inscrire');

		$this->assertTrue(str_contains($html, 'name="number['.$indexClosed.']"'), 'le producteur qui inscrit perd le champ de la date aux commandes fermées');

	}

	/**
	 * L'enregistrement de la fiche ne la recharge pas : la confirmation part du bouton, puis le corps
	 * de la fiche se remplace, du côté d'où le geste est parti.
	 */
	public function testTheRecordReplacesItsBodyAndConfirmsFromTheButton(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '1'
		]);

		$h = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), TRUE);

		$this->assertTrue(str_contains($h, '<div id="subscription-body">'), 'la fiche n\'a pas de corps à remplacer');
		$this->assertEquals(1, preg_match('/<input[^>]+name="origin"[^>]+value="'.Contract::PRODUCER.'"/', $h), 'la fiche du producteur ne dit pas d\'où part le geste');
		$this->assertTrue(str_contains($h, 'data-planned="/amap/subscription:plannedOrder"'), 'la grille ne porte pas la route qui chiffre son montant à chaque case');
		$this->assertFalse(str_contains($h, 'data-amount="') or str_contains($h, 'data-price="'), 'la grille porte un montant ou un prix que le navigateur additionnerait');
		$this->assertTrue(str_contains($h, 'id="'.SubscriptionUi::getSignedAmountId().'"'), 'le montant de la fiche n\'a pas d\'identifiant où la saisie l\'écrit');
		$this->assertTrue(str_contains($h, 'data-upcoming="1"'), 'la grille ne porte pas les dates à venir enregistrées dont part la tuile tenue à la saisie');
		$this->assertTrue(str_contains($this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE), '<span id="subscription-upcoming">1</span>'), 'la tuile « à venir » de l\'adhérent n\'a pas d\'identifiant où la saisie l\'écrit');

		$post = [
			'id' => $eSubscription['id'],
			'origin' => Contract::AMAP,
			'number' => [
				$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '2'
			]
		];

		// La fiche du collectif ne montre sa grille qu'à un compte qui gère aussi le producteur
		// (`assertUpdateOrder()`) : le côté posté se juge sur le compte, pas sur la fiche qui l'a envoyé.
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('amap/subscription:doUpdateOrder', $post)[0], 'le producteur enregistre depuis la fiche du collectif');

		$this->connect(self::USER);
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('amap/subscription:doUpdateOrder', $post)[0], 'le bureau seul enregistre la commande d\'un adhérent');

		// Le producteur entre au bureau du collectif : il gère les deux bouts, et la fiche du
		// collectif lui ouvre la grille. Sans `build()` : son étape `status.can` n'admet un statut posé
		// à la main que pour un fantôme, l'équipe se rejoignant par invitation. Le test pèse ce que
		// l'enregistrement ouvre à un membre déjà au bureau, pas le chemin qui l'y fait entrer.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($this->userProducer),
			'structure' => $eStructureAmap,
			'role' => \structure\RoleLib::getOne($eStructureAmap, 'admin'),
			'status' => \structure\Member::IN
		]));

		$this->connect($this->userProducer);

		foreach([Contract::PRODUCER, Contract::AMAP, ''] as $origin) {

			$json = $this->renderAjax('amap/subscription:doUpdateOrder', 'amap/subscription', 'doUpdateOrder', [
				'id' => $eSubscription['id'],
				'origin' => $origin,
				'number' => [
					$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '2'
				]
			]);

			$this->assertTrue(str_contains($json, '"success"'), 'l\'enregistrement ne confirme pas la commande');
			$this->assertTrue(str_contains($json, '#subscription-body'), 'l\'enregistrement ne remplace pas le corps de la fiche');
			$this->assertEquals($origin !== '', preg_match('/name=\\\\"origin\\\\" type=\\\\"hidden\\\\" value=\\\\"'.$origin.'\\\\"/', $json) === 1, 'la grille rendue ne reposte pas le côté d\'où part le geste');
			$this->assertFalse(str_contains($json, 'ajaxReload'), 'l\'enregistrement recharge toute la page');

		}

	}

	/**
	 * Le corps que l'enregistrement de l'adhérent remplace porte l'invitation au partage, comme celui de
	 * la page : la réponse la prépare aussi.
	 */
	public function testTheRecordOfTheMemberKeepsTheShareInvitation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		$this->orderByDate($eStructureAmap, $eContract);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee));

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '1'
		]);

		$this->connect($this->userEmployee);

		$this->assertTrue($this->memberInviteOffered($eSubscription), 'témoin : la fiche de l\'adhérente ne lui offre pas d\'inviter un second adhérent');

		$action = $this->executePageAction('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'number' => [
				$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '2'
			]
		]);

		$this->assertTrue($action instanceof \ViewAction, 'l\'enregistrement de l\'adhérente est refusé ('.($action === NULL ? 'aucune action' : get_class($action)).')');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertTrue($data->eSubscriptionInvitation->notEmpty() and $data->eSubscriptionInvitation->assertCreate(), 'le corps rendu après l\'enregistrement perd l\'invitation que la page offre');

	}

	/**
	 * Sans date dans la période, la fiche n'a pas de commande ; sans date ouverte, la grille se lit et
	 * rien ne s'enregistre.
	 */
	public function testNothingToRecordOffersNoButton(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(2);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '1',
			$this->nth($cDistribution, 1)['id'].'_'.$eProduct['id'] => '1'
		]);

		$h = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE);

		$this->assertTrue(str_contains($h, 'subscription:doUpdateOrder'), 'témoin : deux dates ouvertes ne s\'enregistrent plus');
		$this->assertTrue($this->orderPrepared($eSubscription)['cSubscriptionDistributionProductSeason']->notEmpty(), 'témoin : la fiche du producteur ne dit plus ce que la saison commande');

		foreach($cDistribution as $eDistribution) {
			SaleLib::createByDistribution($this->producer($eContract), $eDistribution);
		}

		$h = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE);

		$this->assertTrue(str_contains($h, 'amap-subscription-grid'), 'la grille sans date ouverte ne se lit plus');
		$this->assertFalse(str_contains($h, 'subscription:doUpdateOrder'), 'une grille sans date ouverte offre un enregistrement qui n\'a rien à écrire');

		// Écrit sans `build()` : le formulaire borne la période dans celle du contrat, le test la pose
		// après sa dernière date pour qu'aucune ne reste dans la souscription.
		Subscription::model()
			->select(['startAt'])
			->update($eSubscription, ['startAt' => new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 1)))->modify('+1 day')->format('Y-m-d')]);

		$this->assertTrue($this->orderPrepared($eSubscription)['cDistributionGrid']->empty(), 'une souscription sans date dans sa période annonce une commande');
		$this->assertFalse(str_contains($this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE), 'subscription:doUpdateOrder'), 'une souscription sans date dans sa période offre un enregistrement');

		// Le collectif annule les deux dates : la saison ne commande plus rien, et la fiche n'a rien à
		// dire sous « Commande ».
		DistributionLib::updateStatusCollection($cDistribution, Distribution::CANCELED);

		$this->assertTrue($this->orderPrepared($eSubscription)['cSubscriptionDistributionProductSeason']->empty(), 'une souscription qui ne commande rien affiche un libellé « Commande » vide chez le producteur');

	}

	/**
	 * Le document d'engagement donne le prix figé de chaque produit, et les produits d'une date dans
	 * l'ordre des colonnes de la grille, chaque quantité accolée à son produit.
	 */
	public function testTheEngagementFollowsTheGrid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(2);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eDistributionFirst = $this->nth($cDistribution, 0);

		// Le second produit seul d'abord, le premier ajouté ensuite : l'ordre d'écriture n'est pas celui
		// de la grille.
		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProductSecond['id'] => '3'
		]);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'number' => [
				$eDistributionFirst['id'].'_'.$eProduct['id'] => '1',
				$eDistributionFirst['id'].'_'.$eProductSecond['id'] => '3'
			]
		]), 'témoin : la grille ne s\'enregistre plus');

		$h = $this->engagement(SubscriptionLib::getById($eSubscription['id']));

		$first = encode($eProduct['name']).'&nbsp;×&nbsp;1';
		$second = encode($eProductSecond['name']).'&nbsp;×&nbsp;3';

		$this->assertTrue(str_contains($h, $first.', '.$second), 'les produits d\'une date ne suivent pas l\'ordre de la grille, ou leur quantité se sépare d\'eux');
		$this->assertTrue(str_contains($h, s("{product} à {price}", ['product' => encode($eProductSecond['name']), 'price' => \util\TextUi::money(5.0)])), 'le document ne donne pas le prix figé du produit');

	}

	/**
	 * Un contrat qui demande trois distributions sur trois dates, une minute après la fermeture des
	 * commandes de la première : l'adhérente souscrit sur les deux dates qui restent commandables. Le
	 * minimum se compte sur elles, plafonné à leur nombre, et son formulaire l'annonce ainsi.
	 */
	public function testTheMinimumIsCappedByTheOrderableDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, , , $eCustomerMember, $orderEndAt, $cDistribution] = $this->closingScene();

		$this->tune($eContract, ['distributionsMin' => 3]);

		$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('+1 minute')->format('Y-m-d H:i:s'));

		$this->connect($this->userMember);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire');

		$this->assertEquals(2, $data->minimum, 'le formulaire n\'annonce pas le minimum plafonné aux deux dates commandables');

		[$eSubscription, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomerMember, $ePoint, [
			$this->nth($cDistribution, 1)['id'].'_'.$eProduct['id'] => '1',
			$this->nth($cDistribution, 2)['id'].'_'.$eProduct['id'] => '1'
		]));

		$this->assertEquals([], array_map(fn(array $fail) => $fail[0], $fails), 'les deux dates encore commandables ne suffisent pas au minimum');
		$this->assertTrue($eSubscription->exists(), 'la souscription sur les deux dates commandables n\'est pas écrite');

	}

	/**
	 * Le même contrat sur quatre dates : trois restent commandables, le minimum de trois tient entier.
	 * Deux dates sont refusées, trois passent.
	 */
	public function testTheMinimumStillHoldsWhenEnoughDatesRemainOrderable(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, , , $eCustomerMember, $orderEndAt, $cDistribution] = $this->closingScene(4);

		$this->tune($eContract, ['distributionsMin' => 3]);

		$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('+1 minute')->format('Y-m-d H:i:s'));

		$this->connect($this->userMember);

		$number = [
			$this->nth($cDistribution, 1)['id'].'_'.$eProduct['id'] => '1',
			$this->nth($cDistribution, 2)['id'].'_'.$eProduct['id'] => '1'
		];

		[$eSubscriptionRefused, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomerMember, $ePoint, $number));

		$this->assertEquals(['Subscription::dates.minimum'], array_map(fn(array $fail) => $fail[0], $fails), 'deux dates sur trois commandables passent sous le minimum');
		$this->assertFalse($eSubscriptionRefused->exists(), 'la souscription refusée a été écrite');

		$number[$this->nth($cDistribution, 3)['id'].'_'.$eProduct['id']] = '1';

		[$eSubscription, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomerMember, $ePoint, $number));

		$this->assertEquals([], array_map(fn(array $fail) => $fail[0], $fails), 'les trois dates commandables ne suffisent pas au minimum');
		$this->assertTrue($eSubscription->exists(), 'la souscription sur les trois dates commandables n\'est pas écrite');

	}

	/**
	 * Un contrat ferme les commandes de ses dates à son délai, `orderDelay` jours avant la distribution
	 * à l'heure où l'AMAP ferme les siennes, plus tôt ou plus tard qu'elle. Le début de la distribution
	 * borne le tout, et un délai de 0 sur une date sans créneau garde la fermeture de l'AMAP, qui ne
	 * tombe pas après la distribution. Une minute après la fermeture du contrat, alors que l'AMAP
	 * accepte encore les commandes, l'adhérente ne modifie plus la date.
	 */
	public function testTheContractClosesItsOrdersAtItsOwnDelay(): void {

		$eShopDate = new \shop\Date(['deliveryDate' => '2026-06-11', 'orderEndAt' => '2026-06-10 12:00:00']);
		$eShopDateEarly = new \shop\Date(['deliveryDate' => '2026-06-11', 'orderEndAt' => '2026-06-08 12:00:00']);
		$eShopDateOpen = new \shop\Date(['deliveryDate' => '2026-06-11', 'orderEndAt' => NULL]);

		// Aucun point sur la date : le seul créneau est celui que la distribution pose, aucun par défaut.
		$deadline = function(?int $orderDelay, \shop\Date $eShopDate, ?string $slotStart = NULL): ?string {

			$eShopDate['cPoint'] = new \Collection();

			return new Contract(['profile' => Contract::ORDER_BY_DATE, 'absenceDelay' => 0, 'orderDelay' => $orderDelay])->getDeadline(new Distribution(['slotStart' => $slotStart, 'shopDate' => $eShopDate]));

		};

		$this->assertEquals('2026-06-10 12:00:00', $deadline(NULL, $eShopDate), 'sans délai, le contrat ne ferme pas avec l\'AMAP');
		$this->assertEquals('2026-06-08 12:00:00', $deadline(3, $eShopDate), 'un délai plus long que celui de l\'AMAP ne ferme pas plus tôt, à son heure');
		$this->assertEquals('2026-06-10 12:00:00', $deadline(1, $eShopDateEarly), 'un délai plus court que celui de l\'AMAP ne ferme pas plus tard, à son heure');
		$this->assertEquals('2026-06-10 12:00:00', $deadline(0, $eShopDate), 'un délai de 0 sans créneau ne garde pas la fermeture de l\'AMAP');
		$this->assertEquals('2026-06-11 09:30:00', $deadline(0, $eShopDate, '09:30'), 'un délai de 0 ne ferme pas au début de la distribution');
		$this->assertEquals('2026-06-11 12:00:00', $deadline(0, $eShopDate, '18:00'), 'un délai de 0 ne ferme pas le jour même à l\'heure de l\'AMAP, avant le créneau');
		$this->assertEquals('2026-06-08 23:59:59', $deadline(3, $eShopDateOpen), 'sans fermeture côté AMAP, le délai du contrat ne ferme pas en fin de jour');
		$this->assertEquals(NULL, $deadline(NULL, $eShopDateOpen), 'rien ne ferme et une date limite est rendue');

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $eDistributionClosed, $eDistributionNext, $eCustomerMember, $orderEndAt] = $this->closingScene();

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomerMember, $ePoint, [
			$eDistributionClosed['id'].'_'.$eProduct['id'] => '2',
			$eDistributionNext['id'].'_'.$eProduct['id'] => '1'
		]);

		// Deux jours avant la fermeture de l'AMAP, qui tombe la veille : trois jours avant la distribution.
		$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('-2 days +1 minute')->format('Y-m-d H:i:s'));

		$this->connect($this->userMember);

		$closed = function() use ($eSubscription): array {

			$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);
			SubscriptionDistributionProductLib::prepareOrder($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));

			return $eSubscriptionRead['closed'];

		};

		$this->assertEquals([], $closed(), 'témoin : la date se ferme avant la fermeture de l\'AMAP sans délai au contrat');

		$this->tune($eContract, ['orderDelay' => 3]);

		$this->assertEquals([$eDistributionClosed['id'] => SubscriptionDistributionProductLib::CLOSED_ORDERS], $closed(), 'la date reste ouverte après la fermeture des commandes du contrat');

		$this->assertEquals([\FailAction::class, 'SubscriptionDistributionProduct::number.ordersClosed'], $this->executePage('amap/subscription:doUpdateOrder', [
			'id' => $eSubscription['id'],
			'number' => [
				$eDistributionClosed['id'].'_'.$eProduct['id'] => '3',
				$eDistributionNext['id'].'_'.$eProduct['id'] => '1'
			]
		]), 'l\'adhérente modifie une date dont le contrat a fermé les commandes');

		$this->assertEquals(2.0, $this->ordered($eSubscription, $eDistributionClosed, $eProduct), 'la case refusée a été écrite');

	}

	/**
	 * Un produit borne la quantité commandée à chaque date : la roue règle le minimum et le maximum,
	 * un maximum sous le minimum est refusé, et la grille refuse chaque case hors des bornes sous son
	 * propre champ. Une case vide reste admise, le minimum ne valant que pour qui prend le produit.
	 */
	public function testTheOrderBoundsRefuseEachCellOutside(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eContractProduct = ContractProductLib::getByContract($eContract)->find(fn(ContractProduct $eContractProduct) => $eContractProduct['product']->is($eProduct), limit: 1);

		$this->assertEquals([\FailAction::class, 'ContractProduct::orderMax.belowMinimum'], $this->executePage('amap/contract:doUpdateProduct', [
			'id' => $eContractProduct['id'],
			'orderMin' => '4',
			'orderMax' => '2'
		]), 'un maximum sous le minimum n\'est pas refusé');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateProduct', [
			'id' => $eContractProduct['id'],
			'orderMin' => '2',
			'orderMax' => '4'
		]), 'les bornes d\'un produit ne s\'enregistrent pas');

		[$indexFirst, $indexSecond, $indexThird] = [
			$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'],
			$this->nth($cDistribution, 1)['id'].'_'.$eProduct['id'],
			$this->nth($cDistribution, 2)['id'].'_'.$eProduct['id']
		];

		[$eSubscriptionRefused, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomer, $ePoint, [
			$indexFirst => '1',
			$indexSecond => '5',
			$indexThird => '3'
		]));

		$this->assertEquals([
			['SubscriptionDistributionProduct::number.min', 'number['.$indexFirst.']'],
			['SubscriptionDistributionProduct::number.max', 'number['.$indexSecond.']']
		], array_map(fn(array $fail) => [$fail[0], $fail[2]], $fails), 'les cases hors des bornes ne sont pas refusées chacune sous son champ');

		$this->assertFalse($eSubscriptionRefused->exists(), 'la souscription refusée a été écrite');

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$indexFirst => '2',
			$indexSecond => '4',
			$indexThird => ''
		]);

		$this->assertEquals([
			$this->nth($cDistribution, 0)['id'] => [$eProduct['id'] => 2.0],
			$this->nth($cDistribution, 1)['id'] => [$eProduct['id'] => 4.0]
		], $this->cells($eSubscription), 'les bornes atteintes et la case vide ne s\'écrivent pas');

	}

	/**
	 * La copie d'un contrat de commande par date garde la fermeture de ses commandes et les bornes de
	 * chaque produit.
	 */
	public function testTheCopyKeepsTheOrderWindowAndBounds(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct] = $this->scene(3);
		$this->orderByDate($eStructureAmap, $eContract);

		$this->tune($eContract, ['orderDelay' => 3]);

		$eContractProduct = ContractProductLib::getByContract($eContract)->find(fn(ContractProduct $eContractProduct) => $eContractProduct['product']->is($eProduct), limit: 1);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateProduct', [
			'id' => $eContractProduct['id'],
			'orderMin' => '',
			'orderMax' => '6'
		]), 'le maximum seul ne s\'enregistre pas');

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/contract:doDuplicate', ['id' => $eContract['id'], 'name' => 'zzTest copie '.uniqid(), 'startAt' => $eContract['startAt'], 'endAt' => $eContract['endAt']]), 'la commande par date ne se duplique pas');

		$eContractCopy = Contract::model()
			->select(['id', 'orderDelay'])
			->whereProducer($eContract['producer'])
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertTrue($eContractCopy->is($eContract) === FALSE, 'la duplication n\'a rien créé');
		$this->assertEquals(3, $eContractCopy['orderDelay'], 'la copie ne garde pas la fermeture des commandes');

		$bounds = [];

		foreach(ContractProduct::model()->select(['product', 'orderMin', 'orderMax'])->whereContract($eContractCopy)->getCollection() as $eContractProductCopy) {
			$bounds[$eContractProductCopy['product']['id']] = [$eContractProductCopy['orderMin'], $eContractProductCopy['orderMax']];
		}

		$this->assertEquals([NULL, 6.0], $bounds[$eProduct['id']] ?? NULL, 'la copie ne garde pas les bornes du produit');

	}

	/**
	 * La marche 3 pose sur chaque quantité le pas de sa colonne, que le navigateur fait respecter
	 * avant l'envoi, et le serveur refuse sous son champ une quantité qui porte une décimale de trop.
	 */
	public function testTheTunnelQuantitiesTakeTheStepOfTheirColumn(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct] = $this->scene(3);

		$eContractProduct = ContractProductLib::getByContract($eContract)->find(fn(ContractProduct $eContractProduct) => $eContractProduct['product']->is($eProduct), limit: 1);

		$post = fn(string $property) => [
			'id' => $eContract['id'],
			'product' => [0 => $eProduct['id']],
			'catalog' => [0 => $eContractProduct['catalog']['id']],
			$property => [0 => '1,255']
		];

		// Le panier de saison demande la quantité, la commande par date ses deux bornes.
		foreach(['number', 'orderMin', 'orderMax'] as $property) {

			if($property === 'orderMin') {
				$this->orderByDate($eStructureAmap, $eContract);
			}

			$this->assertEquals((string)(1 / 10 ** ContractProduct::model()->getPropertyDecimal($property)), $this->tunnelStep($eContract, $property), 'la marche 3 ne pose pas sur '.$property.' le pas de sa colonne');

			$this->assertEquals([\FailAction::class, 'ContractProduct::'.$property.'.check'], $this->executePage('amap/contract:doUpdateProducts', $post($property)), 'la marche 3 ne refuse pas une décimale de trop sur '.$property);

		}

		$eContractProductRead = ContractProduct::model()->select(['number', 'orderMin', 'orderMax'])->whereId($eContractProduct['id'])->get();

		$this->assertEquals(
			[$eContractProduct['number'], $eContractProduct['orderMin'], $eContractProduct['orderMax']],
			[$eContractProductRead['number'], $eContractProductRead['orderMin'], $eContractProductRead['orderMax']],
			'une quantité refusée a été écrite'
		);

	}

	/**
	 * Le pas du champ `<property>[<rang>]` de la marche 3, rendue sur les lignes du contrat avec leurs
	 * prix et leurs montants. Le calendrier du contrat n'y entre pas, il ne touche pas aux champs.
	 */
	private function tunnelStep(Contract $eContract, string $property): ?string {

		$eProducer = $this->producer($eContract);
		$eContract = ContractLib::getByProducerAndId($eProducer, $eContract['id']);

		ContractLib::prepareSettings($eContract);

		$cContractProduct = ContractProductLib::getByContract($eContract);
		ContractProductLib::applyPrices($cContractProduct);
		ContractProductLib::fillIngredients($cContractProduct->getColumnCollection('product'), \Clock::date(), onlyPublic: FALSE);

		$eContract['cContractProduct'] = $cContractProduct;
		ContractProductLib::fillAmounts($eContract);

		$ccOffer = ContractProductLib::getOffersByContract($eContract);
		ContractProductLib::fillCandidates($eContract, $ccOffer);

		$html = new ContractProductUi()->getTunnelLines($eProducer['producer'], $eContract, $ccOffer, ContractProductLib::getNewProduct($eContract));

		if(preg_match('/<input[^>]*name="'.$property.'\[[^"]*\]"[^>]*>/', $html, $input) === 0) {
			return NULL;
		}

		return preg_match('/\sstep="([^"]*)"/', $input[0], $step) ? $step[1] : NULL;

	}

	/**
	 * L'adhérente souscrit sur les deux dates, puis sur la seconde seule : la première, fermée, est
	 * refusée sans rien écrire, et la souscription qui s'en passe n'y a ni ligne, ni vente au passage
	 * suivant du cron.
	 */
	private function assertNewSubscriptionRefusesTheClosedDate(\structure\Structure $eStructureAmap, Contract $eContract, \product\Product $eProduct, \shop\Point $ePoint, Distribution $eDistributionClosed, Distribution $eDistributionNext, \selling\Customer $eCustomerMember): void {

		$indexClosed = $eDistributionClosed['id'].'_'.$eProduct['id'];
		$indexNext = $eDistributionNext['id'].'_'.$eProduct['id'];

		[$eSubscriptionRefused, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomerMember, $ePoint, [
			$indexClosed => '2',
			$indexNext => '1'
		]));

		$this->assertEquals([['SubscriptionDistributionProduct::number.ordersClosed', 'number['.$indexClosed.']']], array_map(fn(array $fail) => [$fail[0], $fail[2]], $fails), 'la souscription neuve commande une date aux commandes fermées');
		$this->assertFalse($eSubscriptionRefused->exists(), 'la souscription refusée a été écrite');

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomerMember, $ePoint, [
			$indexClosed => '',
			$indexNext => '1'
		]);

		$this->assertEquals(NULL, $this->ordered($eSubscription, $eDistributionClosed, $eProduct), 'la souscription neuve porte une ligne sur la date fermée');
		$this->assertEquals(1.0, $this->ordered($eSubscription, $eDistributionNext, $eProduct), 'la souscription neuve n\'a pas pris la date encore ouverte');

		$this->serve($eDistributionClosed, $this->userMember);

		$this->assertEquals(0, $this->served($eSubscription, $eDistributionClosed), 'le cron ajoute la date fermée à la souscription neuve');

	}

	/** L'adhérent qui commande par son propre compte, dans `closingScene()`. */
	private int $userMember;

	/**
	 * Une commande par date sur deux dates, passée par le compte de l'adhérent, et l'horloge une
	 * minute après la fermeture des commandes de la première (`closingScene()`). Aucune vente n'est
	 * née.
	 */
	private function closingOrders(): array {

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $eDistributionClosed, $eDistributionNext, $eCustomerMember, $orderEndAt] = $this->closingScene();

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomerMember, $ePoint, [
			$eDistributionClosed['id'].'_'.$eProduct['id'] => '2',
			$eDistributionNext['id'].'_'.$eProduct['id'] => '1'
		]);

		$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('+1 minute')->format('Y-m-d H:i:s'));

		return [$eSubscription, $eProduct, $eDistributionClosed, $eDistributionNext];

	}

	/**
	 * Une commande par date sur trois dates ou `$weeks`, un adhérent qui commande déjà, et une
	 * adhérente qui a son propre compte et rien encore. Les commandes de la première date ferment la
	 * veille de sa livraison à midi (`redate()`), l'horloge est avant.
	 */
	private function closingScene(int $weeks = 3): array {

		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene($weeks);
		[, $eCustomerOther] = $this->orderByDate($eStructureAmap, $eContract);

		[$eDistributionClosed, $eDistributionNext] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		$deliveryDate = $this->getDeliveryDate($eDistributionClosed);
		$this->redate($eDistributionClosed, $deliveryDate);

		$eUserMember = $this->createMember();
		$this->userMember = $eUserMember['id'];

		$this->eCustomerOther = $eCustomerOther;

		$orderEndAt = \shop\Date::model()
			->select('orderEndAt')
			->whereId($eDistributionClosed['shopDate'])
			->get()['orderEndAt'];

		return [$eStructureAmap, $eContract, $eProduct, $ePoint, $eDistributionClosed, $eDistributionNext, $this->customer($eStructureAmap, 'Maëlle', $eUserMember), $orderEndAt, $cDistribution];

	}

	/** L'adhérent qui commande déjà, dans `closingScene()`. */
	private \selling\Customer $eCustomerOther;

	/**
	 * Le passage du cron sur une date, sans membre connecté comme le cron. Le cron part d'un
	 * processus neuf, donc d'un cache de `ShareLib::match()` vide, que le lanceur garde d'une méthode
	 * à l'autre (`SaleDueTest::run()`).
	 */
	private function serve(Distribution $eDistribution, int $user): void {

		\shop\ShareLib::clearCache(\shop\ShopLib::getByAmap($eDistribution['amap']));

		\user\ConnectionLib::setOnline(new \user\User());

		try {
			SaleLib::createDueByDistributions(DistributionLib::getForSales()->find(fn(Distribution $eDistributionDue) => $eDistributionDue->is($eDistribution)));
		} finally {
			$this->connect($user);
		}

	}

	/** Les lignes de vente d'une souscription à cette date. */
	private function served(Subscription $eSubscription, Distribution $eDistribution): int {

		return \selling\Item::model()
			->whereSubscription($eSubscription)
			->whereShopDate($eDistribution['shopDate'])
			->count();

	}

	private function createMember(): \user\User {

		// Construit à la main comme dans `ContractAmapSideTest::createUser()` : l'inscription construit
		// le compte avec son mot de passe et sa confirmation, que ce compte de décor n'a pas, et il ne
		// se connecte autrement que par `connect()`.
		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Adhérente',
			'email' => 'zztest.commande.adherente@example.org',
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

	/** La quantité écrite sur une date et un produit de la souscription. */
	private function ordered(Subscription $eSubscription, Distribution $eDistribution, \product\Product $eProduct): ?float {

		$eSubscriptionDistributionProduct = SubscriptionDistributionProduct::model()
			->select('number')
			->join(SubscriptionDistribution::model(), 'm1.subscriptionDistribution = m2.id')
			->where('m2.subscription', $eSubscription['id'])
			->where('m2.distribution', $eDistribution['id'])
			->where('m1.product', $eProduct['id'])
			->get();

		return $eSubscriptionDistributionProduct->empty() ? NULL : (float)$eSubscriptionDistributionProduct['number'];

	}

	/**
	 * Un contrat commande par date né de la route de création, sa ligne de produit posée comme sur sa
	 * fiche, puis publié par sa route.
	 */
	private function createByScreens(Producer $eProducer, \catalog\Catalog $eCatalog, \product\Product $eProduct, Distribution $eDistributionStart, Distribution $eDistributionEnd): Contract {

		$this->connect($this->userProducer);

		$name = 'zzTest K2c '.uniqid();

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/contract:doCreate', [
			'producer' => $eProducer['id'],
			'name' => $name,
			'profile' => Contract::ORDER_BY_DATE,
			'startAt' => $this->getDeliveryDate($eDistributionStart),
			'endAt' => $this->getDeliveryDate($eDistributionEnd),
			'subscriptionEndAt' => '',
			'places' => ''
		]), 'la commande par date ne se crée pas par la route');

		$eContract = Contract::model()
			->select(['id'])
			->whereProducer($eProducer)
			->whereName($name)
			->get();

		$this->line($eContract, $eProduct, $eCatalog, NULL);

		// Le moyen que la marche Règlement fait cocher, sans lequel la publication est refusée.
		$this->tune($eContract, ['paymentMethods' => [\payment\MethodLib::getByFqn($eProducer['producer'], \payment\MethodLib::CASH)['id']]]);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doPublish', ['id' => $eContract['id']]), 'la commande par date ne se publie pas par la route');

		return ContractLib::getByProducerAndId($eProducer, $eContract['id']);

	}

	/** Ce qu'une action postée rend par sa vue JSON : les instructions, encodées. */
	private function renderAjax(string $path, string $request, string $name, array $input): string {

		$action = $this->executePageAction($path, $input);

		if(($action instanceof \ViewAction) === FALSE) {
			return ($action === NULL) ? 'aucune action' : get_class($action);
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$view = $this->getView($request, $name);
		$template = new \ReflectionMethod(\View::class, 'getTemplate')->invoke($view);
		$template->setData($data);

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);

		return json_encode($template->pushInstructions()->getOutput(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

	}

	/** @return array<int, array<int, float>> les quantités de la souscription, par distribution puis par produit */
	private function cells(Subscription $eSubscription): array {

		$cSubscriptionDistributionProduct = SubscriptionDistributionProduct::model()
			->select([
				'subscriptionDistribution' => ['distribution'],
				'product', 'number'
			])
			->whereSubscriptionDistribution('IN', SubscriptionDistribution::model()
				->select(['id'])
				->whereSubscription($eSubscription)
				->getCollection())
			->getCollection();

		$cells = [];

		foreach($cSubscriptionDistributionProduct as $eSubscriptionDistributionProduct) {
			$cells[$eSubscriptionDistributionProduct['subscriptionDistribution']['distribution']['id']][$eSubscriptionDistributionProduct['product']['id']] = (float)$eSubscriptionDistributionProduct['number'];
		}

		ksort($cells);

		foreach($cells as &$products) {
			ksort($products);
		}

		return $cells;

	}

	private function before(string $haystack, string $first, string $second): bool {

		$positionFirst = strpos($haystack, $first);
		$positionSecond = strpos($haystack, $second);

		return ($positionFirst !== FALSE and $positionSecond !== FALSE and $positionFirst < $positionSecond);

	}

}
?>
