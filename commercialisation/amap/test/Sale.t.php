<?php
namespace amap;

/**
 * Les ventes qu'une distribution fait naître, et le geste du producteur qui les crée (lot A,
 * morceau A1, R5 à R7).
 *
 * Ce qui s'y prouve :
 * 1. une date sert un adhérent une fois : deux souscriptions du même adhérent font **une** vente à
 *    deux lignes, jamais deux ventes, et la seconde exécution du geste ne crée rien de plus ;
 * 2. la borne du producteur passe par le contrat, seule table qui le porte : un producteur voisin de
 *    la même AMAP n'est pas servi par le geste de son voisin ;
 * 3. un brouillon n'engage personne et une date déclarée absente ne se sert pas, mais la date vers
 *    laquelle elle a été reportée, si ;
 * 4. une vente qui accepte encore une ligne la reçoit, une vente qui la refuse laisse son adhérent
 *    de côté et le fait compter à part. Ce qui décide est `acceptCreateItems()` et rien d'autre ;
 * 5. une part due naît `LOCKED`, quel que soit le contrôle que porte encore sa ligne de contrat : la
 *    boutique ne la laisse ni retirer ni modifier, et c'est le seul contrôle qu'elle applique ;
 * 6. les deux chiffres des ventes de la bande ne lisent que les lignes nées d'une souscription : un
 *    achat de boutique n'y entre pas, même logé dans une vente que le geste complète.
 * 7. la carte de la liste et la fiche de la date disent les mêmes neuf chiffres, parce qu'une même
 *    méthode décide pour les deux (`fillSalesFigures()`), et les mêmes termes de vente, lus par
 *    `SubscriptionDistributionLib::getSaleTerms()` ;
 * 8. une date engagée que le producteur ne tient pas laisse sa carte sans « Prochaine » ;
 * 9. chaque vente porte en `sharedCustomer` la fiche de son adhérent chez l'AMAP, compte ou non.
 * 10. une date dont les ventes sont créées mène à la feuille de la date, où se comptent les paniers
 *    par produit ;
 * 11. la liste range ses cartes par prochaine date et heure de créneau, les AMAP sans date en
 *    dernier, et la bande nomme l'état que son accent colore.
 *
 * Décor : `SubscriptionFixtureTest`, qui pose la saison tenue, le contrat ouvert qui la couvre et sa
 * formule dans la transaction de chaque méthode.
 *
 * Lancement : dev/test package=amap file=Sale
 */
class SaleTest extends SubscriptionFixtureTest {

	public function testOneCustomerGetsOneSaleWithOneLinePerSubscription(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$eProductSecond = $this->formula($eContract, 2.0);

		$eCustomer = $this->customer($eStructureAmap, 'Noé');

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProductSecond, $ePoint, $cDistribution);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$cSale = $this->sales($eProducer, $eDistribution);

		$this->assertEquals(1, $cSale->count(), 'deux souscriptions du même adhérent ont fait deux ventes au lieu d\'une');
		$this->assertEquals(2, $this->items($eDistribution)->count(), 'la vente ne porte pas une ligne par souscription');

	}

	public function testASecondRunCreatesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$sales = $this->sales($eProducer, $eDistribution)->count();
		$items = $this->items($eDistribution)->count();

		// Le refus du second passage n'est pas une exception : il se dit par un fail, que la page
		// remonte, et la collection rendue est vide.
		$fw = new \FailWatch();

		$cSaleSecond = SaleLib::createByDistribution($eProducer, $eDistribution);

		$this->assertTrue($cSaleSecond->empty(), 'le second passage rend une vente alors qu\'il n\'avait rien à faire');
		$this->assertTrue($fw->has('Distribution::salesNone'), 'le second passage ne dit pas qu\'il n\'y avait rien à créer');

		$this->assertEquals($sales, $this->sales($eProducer, $eDistribution)->count(), 'la seconde exécution a créé une vente de plus');
		$this->assertEquals($items, $this->items($eDistribution)->count(), 'la seconde exécution a doublé les lignes');

	}

	/**
	 * Un produit passé au taux inconnu ferait une ligne sans taux chez un producteur assujetti : sa
	 * souscription est sautée et comptée, puis servie au passage suivant, une fois le taux renseigné.
	 */
	public function testAnUnknownRateSkipsTheSubscriptionUntilItIsSet(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eStructureProducer = \structure\StructureLib::getById($eProduct['structure']['id']);

		// `conf()` rend l'instance partagée du processus : elle se remet en place pour les cas suivants
		$hasVat = $eStructureProducer->conf()['hasVat'];
		$eStructureProducer->conf()['hasVat'] = TRUE;

		try {
			$this->skipUnknownRate($eStructureProducer, $eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution);
		} finally {
			$eStructureProducer->conf()['hasVat'] = $hasVat;
		}

	}

	private function skipUnknownRate(\structure\Structure $eStructureProducer, \structure\Structure $eStructureAmap, Contract $eContract, \product\Product $eProduct, \shop\Point $ePoint, \Collection $cDistribution): void {

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		// Le taux se pose sans `build()` : le formulaire du produit l'accepte, c'est la vente qui le refuse
		\product\Product::model()->update($eProduct, ['vat' => \product\ProductSetting::VAT_UNKNOWN]);

		$skipped = [];
		$fw = new \FailWatch();
		SaleLib::createByDistribution($eProducer, $eDistribution, $skipped);

		$this->assertEquals([$eProduct['id'] => 1], $skipped, 'la souscription au taux inconnu est comptée comme sautée, sous son produit');
		$this->assertTrue($fw->has('Distribution::salesVat'), 'tout sauté, le refus nomme la TVA');
		$this->assertFalse($fw->has('Distribution::salesNone'), 'tout sauté, le refus ne dit pas qu\'il n\'y avait rien à créer');
		$this->assertTrue(AlertUi::getError('Distribution::salesVat', [$skipped]) !== NULL, 'le refus a son message, sans quoi il ne s\'affiche pas');
		$this->assertEquals(0, $this->items($eDistribution)->count(), 'aucune ligne sans taux n\'est écrite');

		\product\Product::model()->update($eProduct, ['vat' => array_search(0.0, \product\ProductSetting::getVatRates($eStructureProducer), TRUE)]);

		$skipped = [];
		SaleLib::createByDistribution($eProducer, $eDistribution, $skipped);

		$this->assertEquals([], $skipped);
		$this->assertEquals(1, $this->items($eDistribution)->count(), 'le taux renseigné, la souscription est servie');

	}

	public function testADraftSubscriptionIsNotServed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		// Souscrite sans être signée : la ligne d'engagement existe dès la création, et c'est bien
		// l'état de la souscription qui doit l'écarter.
		$this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution->getIds()));

		$this->assertEquals(
			0,
			$this->missing($eProducer, $eDistribution)->count(),
			'un brouillon entre dans les engagements à servir'
		);

		// Le zéro ci-dessus ne dit rien tant que l'accesseur n'a pas montré qu'il sait trouver : une
		// souscription signée sur la même date, le même contrat et le même producteur le fait passer à
		// un. Sans elle, un accesseur qui ne rendrait jamais rien passerait ce test.
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Anaïs'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals(
			1,
			$this->missing($eProducer, $eDistribution)->count(),
			'le signé n\'est pas servi, ou le brouillon l\'est aussi'
		);

	}

	public function testAnAbsentDateIsNotServedAndItsPostponementIs(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		if($cDistribution->count() < 2) {
			$this->assertFail('la saison n\'a pas assez de distributions pour éprouver un report');
			return;
		}

		$eProducer = $this->producer($eContract);

		// Un prix à quatre décimales, que `amapSubscription.unitPrice` porte (`decimal(10, 4)`) : les
		// deux montants de la bande somment les mêmes produits regroupés autrement, l'un par ligne
		// d'engagement et l'autre par ligne de vente, donc seul un prix qui ne tombe pas sur le centime
		// distingue un arrondi par ligne d'un arrondi unique. À 3,5, les deux découpes s'accordent et
		// l'assertion du bas ne garderait rien. Sur facture, où la ligne garde ce prix : réglée date
		// par date, elle se vend au prix payé d'une date, déjà au centime (`SalePostponedCentTest`).
		$this->tune($eContract, ['paymentMode' => Contract::INVOICE, 'invoicing' => Contract::MONTHLY]);

		$eProductOdd = $this->formula($eContract, 3.335);

		$eDistributionAbsent = $this->nth($cDistribution, 0);
		$eDistributionHost = $this->nth($cDistribution, 1);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProductOdd, $ePoint, $cDistribution);

		// Écriture directe de l'absence : sur un contrat qui reporte, le geste exige une date
		// d'accueil (`postponedTo.host`), alors que ce décor a besoin d'une absence sans report pour
		// éprouver ce que les lecteurs en font. Une date décochée à la souscription n'a pas de ligne
		// (R26), d'où l'absence posée après la signature.
		$eSubscriptionDistributionLeft = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistributionAbsent)
			->get();

		$eSubscriptionDistributionLeft['status'] = SubscriptionDistribution::ABSENT;

		SubscriptionDistributionLib::update($eSubscriptionDistributionLeft, ['status']);

		$this->assertEquals(
			0,
			$this->missing($eProducer, $eDistributionAbsent)->count(),
			'une date déclarée absente est servie'
		);

		$eSubscriptionDistributionAbsent = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistributionAbsent)
			->get();

		// Écriture directe : aucun écran du produit ne pose encore une destination de report, la seule
		// écriture du dépôt sur cette colonne la remet à NULL. `build()` aurait vérifié que la date
		// choisie appartient au contrat, ce qui est le cas ici par construction du décor.
		$eSubscriptionDistributionAbsent['postponedTo'] = $eDistributionHost;

		SubscriptionDistributionLib::update($eSubscriptionDistributionAbsent, ['postponedTo']);

		$this->assertEquals(
			2,
			$this->missing($eProducer, $eDistributionHost)->count(),
			'la date d\'accueil ne reçoit pas la ligne reportée en plus de la sienne'
		);

		SaleLib::fillSales($eProducer, $eDistributionHost);

		$pendingAmount = $eDistributionHost['pendingAmount'];

		SaleLib::createByDistribution($eProducer, $eDistributionHost);

		$this->assertEquals(1, $this->items($eDistributionHost)->count(), 'les deux engagements de la même souscription ont fait deux lignes au lieu d\'une');

		SaleLib::fillSales($eProducer, $eDistributionHost);

		$this->assertEquals($pendingAmount, $eDistributionHost['salesAmount'], 'les deux montants de la bande divergent sur un prix à quatre décimales');

		// Témoin de l'assertion ci-dessus, qui la prouve capable d'échouer : deux engagements arrondis
		// chacun rendent 6,68, l'arrondi unique rend 6,67. Sans lui, l'égalité passerait aussi le jour
		// où les deux côtés se tromperaient de la même façon.
		$this->assertEquals(6.67, $eDistributionHost['salesAmount'], 'le montant est arrondi par ligne d\'engagement et non une seule fois');

	}

	public function testAShareIsLockedWhateverItsContractLineSays(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		// Écrit sans `build()` : aucun écran ne pose plus `customerControl`, et c'est l'état que gardent
		// les lignes réglées « au choix » avant Au-choix, qu'aucune reprise n'a remises à `LOCKED`.
		ContractProduct::model()
			->whereContract($eContract)
			->update(['customerControl' => ContractProduct::FREE]);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$eItem = $this->items($eDistribution)->first();

		$this->assertEquals(\selling\Item::LOCKED, $eItem['customerControl'], 'la part due d\'une ligne réglée « au choix » naît retirable');
		$this->assertEquals($eProduct['id'], $eItem['product']['id'], 'la ligne ne porte pas le produit de la souscription');
		$this->assertTrue($eItem['subscription']->notEmpty(), 'la ligne ne porte pas sa souscription, donc rien ne la rendra idempotente');

	}

	public function testAnOpenSaleIsCompletedAndAClosedOneIsLeftAside(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$eCustomerOpen = $this->customer($eStructureAmap, 'Noé');
		$eCustomerClosed = $this->customer($eStructureAmap, 'Olga');

		$this->engage($eStructureAmap, $eContract, $eCustomerOpen, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionClosed = $this->engage($eStructureAmap, $eContract, $eCustomerClosed, $eProduct, $ePoint, $cDistribution);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$cSale = $this->sales($eProducer, $eDistribution);

		$this->assertEquals(2, $cSale->count(), 'les deux adhérents n\'ont pas reçu leur vente');

		// `DELIVERED` est dans les statuts que `selling` tient pour valables, donc la vente se relit,
		// et hors de la liste qu'`acceptCreateItems()` accepte, donc elle refuse une ligne de plus.
		// Écriture directe : `build()` aurait vérifié la transition d'état, dont ce contrôle n'éprouve
		// rien, et le décor veut exactement cette valeur.
		$eSaleClosed = $this->saleOf($cSale, $eSubscriptionClosed);

		if($eSaleClosed->empty()) {
			$this->assertFail('la vente du second adhérent est introuvable');
			return;
		}

		// Une seconde formule sur le même contrat : les deux adhérents redeviennent à servir, celui
		// dont la vente reste ouverte et celui dont elle ne l'est plus.
		$eProductSecond = $this->formula($eContract, 2.0);

		$this->engage($eStructureAmap, $eContract, $eCustomerOpen, $eProductSecond, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $eCustomerClosed, $eProductSecond, $ePoint, $cDistribution);

		// La vente se ferme après la seconde souscription et non avant : une souscription qui retient une
		// date dont la vente n'accueille plus de ligne est refusée (`SubscriptionLib::create()`), et
		// l'adhérent bloqué est celui dont la vente s'est fermée une fois engagé.
		$this->updatePreparationStatus($eSaleClosed, \selling\Sale::DELIVERED);

		SaleLib::fillSales($eProducer, $eDistribution);

		$this->assertEquals(2, $eDistribution['salesCount'], 'les ventes déjà là ne sont pas comptées');
		$this->assertEquals(1, $eDistribution['pendingCustomers'], 'l\'adhérent à servir n\'est pas compté seul');
		$this->assertEquals(1, $eDistribution['lockedCustomers'], 'l\'adhérent que sa vente empêche de servir n\'est pas compté à part');

		// La route de la fiche pose l'adhérent non servi à part parmi ses adhérents, et la date garde le
		// geste dans la tête : les ventes existent et attendent seulement la seconde formule, et les
		// compléter n'en fait naître aucune.
		$data = $this->heldAction('amap/index:heldDeck', $eProducer, $eDistribution);
		$cCustomerLocked = $data->eDistribution['cCustomer']->find(fn(\selling\Customer $e) => $e['state'] === SaleLib::LOCKED);

		$this->assertEquals([$eCustomerClosed->getName()], array_values($cCustomerLocked->makeArray(fn(\selling\Customer $e) => $e->getName())), 'la route de la fiche ne tient pas à part l\'adhérent que sa vente empêche de servir');
		$this->assertEquals([1, 0], [$data->eDistribution['pendingSalesCompleted'], $data->eDistribution['pendingSalesCreated']], 'la route de la fiche ne compte pas une vente à compléter et aucune à créer');
		$this->assertFalse(new \ReflectionMethod(DistributionUi::class, 'isHeldDeckSalesDue')->invoke(NULL, $data->eDistribution), 'la date dont les ventes attendent seulement d\'être complétées prend le geste de la tête');

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$this->assertEquals(2, $this->sales($eProducer, $eDistribution)->count(), 'une troisième vente est née alors que les deux adhérents en avaient déjà une');
		$this->assertEquals(3, $this->items($eDistribution)->count(), 'la vente ouverte n\'a pas reçu sa seconde ligne, ou la vente close en a reçu une');

	}

	public function testANeighbourProducerIsNotServed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$eProducerNeighbour = $this->link($this->structureSecond);

		// Le même engagement, lu des deux côtés : un chez celui qui porte le contrat, zéro chez son
		// voisin. Le zéro seul ne distinguerait pas la borne du producteur d'un accesseur muet.
		$this->assertEquals(
			1,
			$this->missing($eProducer, $eDistribution)->count(),
			'le producteur qui porte le contrat ne voit pas son propre engagement'
		);

		$this->assertEquals(
			0,
			$this->missing($eProducerNeighbour, $eDistribution)->count(),
			'le voisin de la même AMAP reçoit les engagements pris chez l\'autre producteur'
		);

	}

	public function testAShopSaleDoesNotEnterTheBand(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		SaleLib::fillSales($eProducer, $eDistribution);

		// Le chiffre annoncé avant le geste est celui que la bande doit porter après lui.
		$this->assertEquals(3.5, $eDistribution['pendingAmount'], 'le prix du décor n\'est pas celui du contrat');

		SaleLib::createByDistribution($eProducer, $eDistribution);
		SaleLib::fillSales($eProducer, $eDistribution);

		$this->assertEquals(1, $eDistribution['salesCount'], 'la vente du contrat n\'est pas comptée');
		$this->assertEquals(3.5, $eDistribution['salesAmount'], 'le montant rendu n\'est pas celui qui était annoncé');

		$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'la date porte déjà autre chose que la vente du contrat');

		$this->shopSale($eProducer, $eDistribution, $this->customer($eProducer['producer'], 'Yvonne'), $eProduct, $ePoint, 3.2);

		SaleLib::fillSales($eProducer, $eDistribution);

		// Témoin, et il s'étalonne lui-même : le compte passe de 1 à 2, donc la vente de boutique est
		// bien dans la structure et sur la date que la bande lit, et la seule chose qui l'en écarte est
		// la borne sur `subscription`. Sans cette paire, les deux chiffres inchangés ci-dessous
		// passeraient aussi si elle avait été écrite ailleurs.
		$this->assertEquals(2, $this->sales($eProducer, $eDistribution)->count(), 'la vente de boutique n\'est pas sur la date que la bande lit');

		$this->assertEquals(1, $eDistribution['salesCount'], 'la vente de boutique est comptée dans la bande');
		$this->assertEquals(3.5, $eDistribution['salesAmount'], 'le montant de la bande porte l\'achat de boutique');

	}

	public function testACompletedSaleCountsOnlyItsSubscriptionLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$eSaleShop = $this->shopSale($eProducer, $eDistribution, $this->customerProducer($eSubscription), $eProduct, $ePoint, 3.2);

		SaleLib::createByDistribution($eProducer, $eDistribution);
		SaleLib::fillSales($eProducer, $eDistribution);

		$this->assertEquals(1, $eDistribution['salesCount'], 'la vente complétée n\'est pas comptée une fois');
		$this->assertEquals(3.5, $eDistribution['salesAmount'], 'le montant de la bande porte l\'achat de boutique de la même vente');

		// Témoin : la vente porte bien les deux lignes et son propre total n'est pas le montant de la
		// bande. Sans lui, les 3,50 € ci-dessus passeraient aussi si la ligne du contrat n'avait jamais
		// été écrite. Le total n'est pas comparé à un chiffre, ce qui y figerait une application de TVA
		// dont ce contrôle n'éprouve rien.
		$this->assertEquals(2, $this->items($eDistribution)->count(), 'la vente de boutique n\'a pas reçu la ligne du contrat');
		$this->assertDiffer(3.5, \selling\Sale::model()->select(['priceIncludingVat'])->whereId($eSaleShop)->get()['priceIncludingVat'], 'le total de la vente ne porte pas son achat de boutique');

	}

	/**
	 * L'adhérent, vu de la structure productrice.
	 *
	 * `amapSubscription` porte les deux fiches, celle de l'AMAP et celle du producteur, et c'est la
	 * seconde que la vente du producteur désigne.
	 */
	/**
	 * Le montant d'un rang s'imprime au centime, là où la valeur en porte quatre décimales.
	 *
	 * `amapSubscription.unitPrice` est un `decimal(10, 4)` et `fillSales()` n'arrondit qu'une fois, sur
	 * les totaux : le rang porte donc la valeur exacte, que `TextUi::money()` rendrait à quatre
	 * décimales puisque son défaut est `dynamic: 4`. L'écran afficherait alors deux arrondis à la fois,
	 * « 3,335 € » sur le rang et « 3,34 € » dans le total qui le compte.
	 *
	 * Le rendu est éprouvé et non le seul calcul : le défaut ne vit que dans l'appel au helper, et un
	 * test du montant posé sur l'élément passerait au vert sans rien garantir de ce qui s'affiche.
	 */
	public function testARowAmountIsPrintedToTheCent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$eProductOdd = $this->formula($eContract, 3.335);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProductOdd, $ePoint, $cDistribution);

		// Le panneau rendu sur ce que sa route prépare, pour éprouver l'écran que le produit sert.
		$action = $this->executePageAction('amap/index:heldSales', [
			'id' => $eProducer['producer']['id'],
			'producer' => $eProducer['id'],
			'distribution' => $eDistribution['id']
		], 'GET');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$h = new DistributionUi()->getHeldSales($data->eProducer, $data->eDistribution)->body;

		$this->assertTrue(str_contains($h, '3,34'), 'le panneau des ventes n\'imprime pas le montant du rang au centime');
		$this->assertFalse(str_contains($h, '3,335'), 'le panneau des ventes imprime la valeur brute à quatre décimales au lieu du centime');

	}

	/**
	 * Les ventes créées, la carte de la date ne propose plus le geste mais la feuille de distribution,
	 * réduite aux rangs de ce producteur.
	 */
	public function testHeldDeckDoorOpensTheSheet(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		SaleLib::createByDistribution($eProducer, $eDistribution);
		SaleLib::fillSales($eProducer, $eDistribution);

		// Témoin : sans vente créée, la carte porterait le geste à côté du lien éprouvé ici.
		$this->assertEquals(0, $eDistribution['pendingCustomers'], 'l\'adhérent attend encore sa vente');
		$this->assertEquals(1, $eDistribution['salesCount'], 'la vente créée n\'est pas comptée');

		// La même préparation que `page/index.p.php`, comme au test du montant au centime.
		$cDistributionDeck = new \Collection([$eDistribution['id'] => $eDistribution]);

		DistributionHolderLib::fillDistributions($eProducer['amap'], $cDistributionDeck);
		DistributionHolderLib::fillSalesOpen($eProducer, $cDistributionDeck);
		DistributionContentLib::fillByProducer($eProducer, $cDistributionDeck);
		DistributionLib::fillWithYear($cDistributionDeck);

		DistributionLib::fillPoints(new \Collection([$eDistribution]));

		$h = new DistributionUi()->getHeldDeck($eProducer, $eDistribution);

		$this->assertTrue(str_contains($h, 'href="'.SheetUi::url($eDistribution, $eProducer).'"'), 'la carte ne mène pas à la feuille de la date');

		$this->assertTrue(str_contains($h, 'href="'.DistributionUi::urlHeldSales($eProducer, $eDistribution).'"'), 'la fiche des ventes créées ne mène pas à leur panneau');

	}

	/**
	 * Les routes de la fiche d'une date et de son panneau des ventes posent sur chaque produit sa
	 * vignette, et NULL pour un produit sans image, sur un contrat de saison comme sur une commande par
	 * date, dont les produits arrivent par les cases de la date. « À préparer » et les titres du
	 * panneau n'affichent que celle qu'ils reçoivent (`getProductName()`).
	 */
	public function testHeldRoutesCarryTheProductVignette(): void {
		$this->assertVignette(Contract::SEASON_BASKET);
	}

	public function testHeldRoutesCarryTheVignetteOfAProductOrderedByDate(): void {
		$this->assertVignette(Contract::ORDER_BY_DATE);
	}

	/** Deux produits sur la première date de la scène, le premier seul avec une image. */
	private function assertVignette(string $profile): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(2);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		if($profile === Contract::SEASON_BASKET) {
			$eProductOther = $this->formula($eContract, 2.0);
			$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);
			$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Léa'), $eProductOther, $ePoint, $cDistribution);
		} else {
			[$eProductOther, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);
			$this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
				$eDistribution['id'].'_'.$eProduct['id'] => '1',
				$eDistribution['id'].'_'.$eProductOther['id'] => '2'
			]);
		}

		// Écriture directe : l'image passe par le traitement des médias, dont ce contrôle n'éprouve
		// rien, et la fiche ne lit que l'empreinte, dont la vingtième lettre dit le format (`j`, jpg).
		$vignette = str_repeat('a', 19).'j'.str_repeat('a', 10);

		\product\Product::model()
			->whereId($eProduct['id'])
			->update(['vignette' => $vignette]);

		// Les produits viennent par nom (`SaleLib::groupAbsentByProduct()`, tri naturel), et la scène les
		// nomme au hasard : la comparaison se fait produit par produit.
		$expected = [$eProduct['id'] => $vignette, $eProductOther['id'] => NULL];
		ksort($expected);

		foreach(['amap/index:heldDeck', 'amap/index:heldSales'] as $route) {

			$eDistributionHeld = $this->heldAction($route, $eProducer, $eDistribution)->eDistribution;

			$vignettes = $eDistributionHeld['cProduct']->makeArray(fn(\product\Product $e) => $e['vignette'], preserveKeys: TRUE);
			ksort($vignettes);

			$this->assertEquals($expected, $vignettes, 'la route '.$route.' ne pose pas la vignette des produits à préparer ('.$profile.')');

			// Les titres de « Créer les ventes » lisent les produits qui restent à servir, une autre
			// agrégation que celle des produits à préparer.
			$vignettes = $eDistributionHeld['cProductPending']->makeArray(fn(\product\Product $e) => $e['vignette'], preserveKeys: TRUE);
			ksort($vignettes);

			$this->assertEquals($expected, $vignettes, 'la route '.$route.' ne pose pas la vignette des produits à servir ('.$profile.')');

		}

	}

	protected function customerProducer(Subscription $eSubscription): \selling\Customer {
		return Subscription::model()->select(['id', 'customerProducer'])->whereId($eSubscription)->get()['customerProducer'];
	}

	/**
	 * Une vente de boutique sur la date de cette distribution, qui ne sert aucune souscription.
	 *
	 * Elle emprunte le même Lib que le geste, `\selling\SaleLib::create()` écrivant lui-même les
	 * lignes posées sur `cItemCreate` : la ligne obtenue vit dans la même structure et la même date
	 * que celles du contrat, et n'en diffère que par `subscription`, qui est ce que la bande lit.
	 */
	protected function shopSale(Producer $eProducer, Distribution $eDistribution, \selling\Customer $eCustomer, \product\Product $eProduct, \shop\Point $ePoint, float $unitPrice): \selling\Sale {

		$eStructure = $eProducer['producer'];

		$eSale = new \selling\Sale([
			'structure' => $eStructure,
			'profile' => \selling\Sale::SALE,
			'shopPoint' => $ePoint
		]);

		$fw = new \FailWatch();

		$eSale->build(\selling\SaleLib::getPropertiesCreate()($eSale), [
			'customer' => $eCustomer['id'],
			'shopDate' => $eDistribution['shopDate']['id'],
			'deliveredAt' => $eDistribution['shopDate']['deliveryDate'],
			'preparationStatus' => \selling\Sale::CONFIRMED
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('vente de boutique refusée : '.json_encode($fw->get())));

		$eSale['cItemCreate'] = new \Collection([
			new \selling\Item([
				'sale' => $eSale,
				'structure' => $eStructure,
				'customer' => $eCustomer,
				'product' => $eProduct,
				'unitPrice' => $unitPrice,
				'unitPriceInitial' => NULL,
				'number' => 1,
				'vatRate' => \product\ProductSetting::getVatRate($eStructure, $eProduct['vat']),
				'locked' => \selling\Item::PRICE,
				'packaging' => NULL
			])
		]);

		\selling\SaleLib::create($eSale);

		return $eSale;

	}

	/**
	 * Les trois états des rangs du tableau, et leur accord avec les chiffres de la bande.
	 *
	 * Trois adhérents, un par état : la première servie et qui n'a plus rien à recevoir, la seconde
	 * servie puis livrée et réengagée, donc à servir mais sur une vente qui refuse, la troisième
	 * jamais servie.
	 */
	public function testTheRowsCarryTheThreeStates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$eSubscriptionServed = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);
		$eCustomerLocked = $this->customer($eStructureAmap, 'Blandine');
		$eSubscriptionLocked = $this->engage($eStructureAmap, $eContract, $eCustomerLocked, $eProduct, $ePoint, $cDistribution);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		// `DELIVERED` est dans les statuts que `selling` tient pour valables, donc la vente se relit, et
		// hors de la liste qu'`acceptCreateItems()` accepte, donc elle refuse une ligne de plus.
		// Écriture directe : `build()` aurait vérifié la transition d'état, dont ce contrôle n'éprouve
		// rien, et le décor veut exactement cette valeur.
		$eSaleLocked = $this->saleOf($this->sales($eProducer, $eDistribution), $eSubscriptionLocked);

		if($eSaleLocked->empty()) {
			$this->assertFail('la vente de l\'adhérent à bloquer est introuvable');
			return;
		}

		// Une seconde formule remet l'adhérente à servir, sur une vente qui ne l'accueille plus.
		$eProductSecond = $this->formula($eContract, 2.0);

		$this->engage($eStructureAmap, $eContract, $eCustomerLocked, $eProductSecond, $ePoint, $cDistribution);

		// La vente se ferme après la seconde souscription et non avant : une souscription qui retient une
		// date dont la vente n'accueille plus de ligne est refusée (`SubscriptionLib::create()`), et
		// l'adhérent bloqué est celui dont la vente s'est fermée une fois engagé.
		$this->updatePreparationStatus($eSaleLocked, \selling\Sale::DELIVERED);

		$eSubscriptionPending = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Camille'), $eProduct, $ePoint, $cDistribution);

		SaleLib::fillSales($eProducer, $eDistribution);

		$this->assertEquals(3, $eDistribution['cCustomer']->count(), 'les trois adhérents engagés ne font pas trois rangs');

		$eCustomerServed = $this->customerOf($eDistribution, $eSubscriptionServed);
		$eCustomerLocked = $this->customerOf($eDistribution, $eSubscriptionLocked);
		$eCustomerPending = $this->customerOf($eDistribution, $eSubscriptionPending);

		$this->assertEquals(SaleLib::SERVED, $eCustomerServed['state'], 'l\'adhérente dont tout est vendu n\'est pas servie');
		$this->assertEquals(SaleLib::LOCKED, $eCustomerLocked['state'], 'l\'adhérente dont la vente refuse une ligne n\'est pas bloquée');
		$this->assertEquals(SaleLib::PENDING, $eCustomerPending['state'], 'l\'adhérente jamais servie n\'est pas à servir');

		$this->assertTrue($eCustomerServed['eSale']->notEmpty(), 'le rang servi ne porte pas sa vente, donc rien ne la lie à l\'écran');
		$this->assertEquals(\selling\Sale::CREATE_ITEMS_REFUSED_STATUS, $eCustomerLocked['saleRefusal'], 'le rang bloqué ne porte pas le motif du refus');
		$this->assertTrue($eCustomerPending['eSale']->empty(), 'le rang à servir porte une vente alors qu\'il n\'en a pas');
		$this->assertEquals(NULL, $eCustomerServed['saleRefusal'], 'le rang servi porte un motif de refus alors que sa vente accueille encore une ligne');

		// 2.0 et non 2 : `amapSubscriptionDistribution.number` est un `decimal(8, 2)` (`amap.yml:227`),
		// une AMAP vendant des demi-paniers, et `assertEquals()` compare les types.
		$this->assertEquals(2.0, $eCustomerLocked['numberDistribution'], 'le rang ne somme pas les paniers des deux souscriptions de l\'adhérente');
		$this->assertEquals(round($eProduct['privatePrice'] + 2.0, 2), round($eCustomerLocked['amount'], 2), 'le montant du rang ne somme pas ses deux souscriptions');

		$this->assertEquals(3, $eDistribution['engagedCustomers'], 'le compte des engagés ne s\'accorde pas avec les rangs');
		$this->assertEquals(1, $eDistribution['pendingCustomers'], 'le compte des adhérents à servir ne s\'accorde pas avec les rangs');
		$this->assertEquals(1, $eDistribution['lockedCustomers'], 'le compte des adhérents bloqués ne s\'accorde pas avec les rangs');
		$this->assertEquals(2, $eDistribution['salesCount'], 'les deux ventes déjà créées ne sont pas comptées');

		// Le panneau ne montre que ce qui va s'écrire : la seule adhérente à servir, et son panier.
		$this->assertEquals(1, $eDistribution['cProductPending']->count(), 'le panneau annonce plus d\'un produit alors qu\'un seul reste à servir');
		$this->assertEquals(1.0, $eDistribution['pendingNumber'], 'le total des paniers du panneau ne s\'accorde pas avec le rang à servir');

	}

	/**
	 * La ligne « Total » du panneau des ventes compte chaque rang qu'il montre, servi, bloqué ou à
	 * servir, et pas l'absent, qui n'a ni quantité ni montant. Les chiffres sont ceux que la route du
	 * panneau prépare, comparés aux rangs de la même réponse.
	 */
	public function testTheSalesPanelTotalCountsEveryRowButTheAbsent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);
		$eCustomerLocked = $this->customer($eStructureAmap, 'Blandine');
		$eSubscriptionLocked = $this->engage($eStructureAmap, $eContract, $eCustomerLocked, $eProduct, $ePoint, $cDistribution);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$eSaleLocked = $this->saleOf($this->sales($eProducer, $eDistribution), $eSubscriptionLocked);

		if($this->assertDecorPresent($eSaleLocked->notEmpty(), 'la vente de l\'adhérente à bloquer existe') === FALSE) {
			return;
		}

		// Comme dans `testTheRowsCarryTheThreeStates()` : une seconde formule remet l'adhérente à
		// servir, puis sa vente se ferme, et une troisième adhérente n'a jamais été servie.
		$this->engage($eStructureAmap, $eContract, $eCustomerLocked, $this->formula($eContract, 2.5), $ePoint, $cDistribution);
		$this->updatePreparationStatus($eSaleLocked, \selling\Sale::DELIVERED);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Camille'), $this->formula($eContract, 3.335), $ePoint, $cDistribution);
		$eSubscriptionAbsent = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Denis'), $eProduct, $ePoint, $cDistribution);

		// Écriture directe de l'absence, comme dans `testAnAbsentDateIsNotServedAndItsPostponementIs()` :
		// le geste exigerait une date d'accueil sur un contrat qui reporte, et ce décor veut une absence
		// sans report.
		$eSubscriptionDistributionAbsent = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscriptionAbsent)
			->whereDistribution($eDistribution)
			->get();

		$eSubscriptionDistributionAbsent['status'] = SubscriptionDistribution::ABSENT;

		SubscriptionDistributionLib::update($eSubscriptionDistributionAbsent, ['status']);

		$eDistributionPanel = $this->heldAction('amap/index:heldSales', $eProducer, $eDistribution)->eDistribution;

		$number = 0.0;
		$amount = 0.0;
		$absents = 0;

		foreach($eDistributionPanel['cProduct'] as $eProductPanel) {

			foreach($eProductPanel['cCustomer'] as $eCustomer) {
				$number += $eCustomer['numberDistribution'];
				$amount += $eCustomer['amount'];
			}

			$absents += $eProductPanel['cCustomerAbsent']->count();

		}

		// Témoins du décor : sans eux, un total juste sur un décor sans absent ni rang servi ou bloqué ne
		// prouverait rien.
		$this->assertEquals(1, $absents, 'le décor n\'a pas son absent');
		$this->assertEquals(1, $eDistributionPanel['lockedCustomers'], 'le décor n\'a pas son adhérente bloquée');
		$this->assertEquals(1, $eDistributionPanel['pendingCustomers'], 'le décor n\'a pas son adhérente à servir');
		$this->assertEquals(3, $eDistributionPanel['engagedCustomers'], 'le décor n\'a pas ses trois adhérentes engagées');

		$this->assertEquals($number, $eDistributionPanel['engagedNumber'], 'le total des quantités ne s\'accorde pas avec les rangs du panneau');
		$this->assertEquals(round($amount, 2), $eDistributionPanel['engagedAmount'], 'le total des montants ne s\'accorde pas avec les rangs du panneau');

		// Le servi et le bloqué comptent : le total dépasse ce qui reste à servir de tout leur montant.
		$this->assertTrue($eDistributionPanel['engagedAmount'] > $eDistributionPanel['pendingAmount'], 'le total ne compte que les rangs à servir');

	}

	/**
	 * Un adhérent à servir qui porte déjà une vente ouverte nomme cette vente, et reste à servir.
	 *
	 * Le cas arrive dès qu'un adhérent prend une formule de plus après que la date a été servie : sa
	 * vente existe, elle accepte encore une ligne, et c'est elle que `createByDistribution()`
	 * compléterait. Les deux sens sont épinglés, parce que la borne « vente ouverte existante » et la
	 * borne « vente à nommer » ne sont pas la même et qu'un lien vers un élément vide lèverait au milieu
	 * du pli : l'adhérente qui en a une la porte, celle qui n'en a jamais eu reste sans.
	 */
	public function testAPendingCustomerCarriesTheSaleTheGestureWouldComplete(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$eCustomerOpen = $this->customer($eStructureAmap, 'Adèle');
		$eSubscriptionOpen = $this->engage($eStructureAmap, $eContract, $eCustomerOpen, $eProduct, $ePoint, $cDistribution);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$eSaleOpen = $this->saleOf($this->sales($eProducer, $eDistribution), $eSubscriptionOpen);

		if($eSaleOpen->empty()) {
			$this->assertFail('la vente de l\'adhérente servie est introuvable');
			return;
		}

		// La vente n'est pas touchée : elle accepte encore une ligne, et une seconde formule remet son
		// adhérente à servir dessus. C'est le décor du cas, et le seul chemin par lequel il arrive.
		$eProductSecond = $this->formula($eContract, 2.0);

		$this->engage($eStructureAmap, $eContract, $eCustomerOpen, $eProductSecond, $ePoint, $cDistribution);

		$eSubscriptionNone = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Blandine'), $eProduct, $ePoint, $cDistribution);

		SaleLib::fillSales($eProducer, $eDistribution);

		$eCustomerWithSale = $this->customerOf($eDistribution, $eSubscriptionOpen);
		$eCustomerWithoutSale = $this->customerOf($eDistribution, $eSubscriptionNone);

		$this->assertEquals(SaleLib::PENDING, $eCustomerWithSale['state'], 'l\'adhérente qui reprend une formule sur une vente ouverte n\'est plus à servir');
		$this->assertEquals(SaleLib::PENDING, $eCustomerWithoutSale['state'], 'l\'adhérente sans vente n\'est pas à servir');

		// L'élément vide est écarté avant la lecture de sa colonne : un rang qui ne nommerait aucune vente
		// ferait échouer l'assertion suivante sur une notice plutôt que sur son message.
		$this->assertTrue($eCustomerWithSale['eSale']->notEmpty(), 'le rang à servir ne nomme aucune vente alors qu\'une vente ouverte existe');
		$this->assertEquals($eSaleOpen['id'], $eCustomerWithSale['eSale']['id'], 'le rang à servir ne nomme pas la vente que le geste compléterait');
		$this->assertTrue($eCustomerWithoutSale['eSale']->empty(), 'le rang d\'une adhérente sans vente en porte une');

		$this->assertEquals(2, $eDistribution['pendingCustomers'], 'les deux adhérentes à servir ne sont pas comptées, ou celle qui porte une vente est comptée servie');

		// Les deux nombres que la bande et le panneau annoncent tous les deux, sur le seul décor qui les
		// sépare : une vente naît, une se complète. Les deux écrans lisent ces clés et rien d'autre, donc
		// une bande qui dirait autre chose que le panneau ne pourrait venir que de leur rendu.
		$this->assertEquals(1, $eDistribution['pendingSalesCreated'], 'la bande et le panneau annonceraient un autre nombre de ventes à créer');
		$this->assertEquals(1, $eDistribution['pendingSalesCompleted'], 'la bande et le panneau annonceraient un autre nombre de ventes à compléter');
		$this->assertEquals($eDistribution['pendingCustomers'], $eDistribution['pendingSalesCreated'] + $eDistribution['pendingSalesCompleted'], 'les deux nombres du panneau ne couvrent pas les adhérents à servir');

		// Le rang du panneau est un autre élément que celui du pli : il porte la même vente, sans quoi la
		// cellule `Vente` du panneau resterait vide devant une vente qui existe.
		$eCustomerPanel = $this->panelCustomerOf($eDistribution, $eCustomerWithSale['id']);

		$this->assertTrue($eCustomerPanel->notEmpty(), 'l\'adhérente à servir qui porte une vente est absente du panneau');
		$this->assertTrue($eCustomerPanel['eSale']->notEmpty(), 'le rang du panneau ne nomme aucune vente alors que celui du pli en nomme une');
		$this->assertEquals($eSaleOpen['id'], $eCustomerPanel['eSale']['id'], 'le rang du panneau ne nomme pas la vente que le geste compléterait');

		// Le témoin des deux assertions ci-dessus : le geste complète bien cette vente au lieu d'en
		// ouvrir une seconde. Sans lui, le rang pourrait nommer une vente que le geste n'utilise pas.
		SaleLib::createByDistribution($eProducer, $eDistribution);

		// Deux ventes et non trois : celle d'Adèle complétée, celle de Blandine créée. Le compte est le
		// témoin, et l'identifiant ci-dessous n'est sans ambiguïté que parce qu'il tient.
		$cSaleAfter = $this->sales($eProducer, $eDistribution);

		$this->assertEquals(2, $cSaleAfter->count(), 'le geste a ouvert une vente de plus au lieu de compléter celle que le rang nommait');
		$this->assertEquals($eSaleOpen['id'], $this->saleOf($cSaleAfter, $eSubscriptionOpen)['id'], 'la vente que le rang nommait n\'est pas celle que le geste a complétée');

		// Et la ligne a bien atterri sur cette vente, ce que le compte des ventes ne dit pas : deux
		// lignes sur la vente d'Adèle, une par formule.
		$cItemOpen = $this->items($eDistribution)->find(fn(\selling\Item $eItem) => $eItem['sale']->is($eSaleOpen));

		$this->assertEquals(2, $cItemOpen->count(), 'la vente que le rang nommait ne porte pas la ligne de la seconde formule');

	}

	/**
	 * Un adhérent servi dont la vente s'est fermée ensuite reste servi.
	 *
	 * C'est ce que l'ordre des trois états garantit, et il n'y a que ce cas pour l'éprouver : le refus
	 * d'une ligne de plus ne retire rien de ce qui est déjà vendu, donc lire le refus avant de lire
	 * l'absence d'engagement l'afficherait bloqué sur un travail déjà fait.
	 */
	public function testAServedCustomerWhoseSaleClosedStaysServed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$eSale = $this->saleOf($this->sales($eProducer, $eDistribution), $eSubscription);

		if($eSale->empty()) {
			$this->assertFail('la vente de l\'adhérente est introuvable');
			return;
		}

		$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);

		SaleLib::fillSales($eProducer, $eDistribution);

		$this->assertEquals(SaleLib::SERVED, $this->customerOf($eDistribution, $eSubscription)['state'], 'une adhérente servie passe à « bloquée » quand sa vente se ferme');
		$this->assertEquals(0, $eDistribution['lockedCustomers'], 'une adhérente servie est comptée comme bloquée');
		$this->assertEquals(0, $eDistribution['pendingCustomers'], 'une adhérente servie reste à servir');

		// Le rang garde le motif de sa vente fermée : il dit l'état de la vente et non celui du rang, et
		// c'est `state` qui décide de ce que l'écran en montre. Sans cette assertion, le jour où le motif
		// serait effacé sur un rang servi, rien ne dirait que l'écran s'appuie sur l'autre propriété.
		$this->assertEquals(
			\selling\Sale::CREATE_ITEMS_REFUSED_STATUS,
			$this->customerOf($eDistribution, $eSubscription)['saleRefusal'],
			'le rang servi perd le motif de sa vente fermée'
		);

	}

	/**
	 * Deux fiches homonymes font deux rangs.
	 *
	 * Les rangs sont indexés par identifiant d'adhérent et non par nom : deux fiches qui portent le
	 * même nom sont deux personnes pour le produit, chacune avec sa vente.
	 */
	public function testTwoHomonymousCustomersMakeTwoRows(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$eSubscriptionFirst = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Partagée'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionSecond = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Partagée'), $eProduct, $ePoint, $cDistribution);

		SaleLib::fillSales($eProducer, $eDistribution);

		$this->assertEquals(2, $eDistribution['cCustomer']->count(), 'deux fiches homonymes ont fondu en un seul rang');
		$this->assertEquals(2, $eDistribution['pendingCustomers'], 'deux fiches homonymes ne comptent que pour une à servir');

		$eCustomerFirst = $this->customerOf($eDistribution, $eSubscriptionFirst);
		$eCustomerSecond = $this->customerOf($eDistribution, $eSubscriptionSecond);

		$this->assertTrue($eCustomerFirst->notEmpty(), 'la première des deux fiches homonymes n\'a pas de rang');
		$this->assertTrue($eCustomerSecond->notEmpty(), 'la seconde des deux fiches homonymes n\'a pas de rang');
		$this->assertDiffer($eCustomerFirst['id'], $eCustomerSecond['id'], 'les deux rangs sont la même fiche');

		// Un seul produit, donc un seul groupe, qui porte les deux rangs.
		$this->assertEquals(1, $eDistribution['cProduct']->count(), 'le tableau groupe un seul produit sur plus d\'un rang de titre');
		$this->assertEquals(2, $eDistribution['cProduct']->first()['cCustomer']->count(), 'le groupe du produit ne porte pas les deux adhérentes');

	}

	/**
	 * Chaque vente porte en `sharedCustomer` la fiche de son adhérent chez l'AMAP, même sans compte :
	 * l'étape `shopDate` de la vente cherche cette fiche par le compte, et deux adhérents sans compte
	 * y retombaient sur le même client sans compte du collectif.
	 */
	public function testEachSaleCarriesItsOwnMemberAsSharedCustomer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$eCustomerFirst = $this->customer($eStructureAmap, 'Sans compte un');
		$eCustomerSecond = $this->customer($eStructureAmap, 'Sans compte deux');

		$this->assertTrue($eCustomerFirst['user']->empty() and $eCustomerSecond['user']->empty(), 'témoin : les deux adhérents n\'ont pas de compte');

		$eSubscriptionFirst = $this->engage($eStructureAmap, $eContract, $eCustomerFirst, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionSecond = $this->engage($eStructureAmap, $eContract, $eCustomerSecond, $eProduct, $ePoint, $cDistribution);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$cSale = \selling\Sale::model()
			->select(['id', 'customer', 'shopShared', 'sharedCustomer'])
			->whereStructure($eProducer['producer'])
			->whereShopDate($eDistribution['shopDate'])
			->getCollection();

		$eSaleFirst = $this->saleOf($cSale, $eSubscriptionFirst);
		$eSaleSecond = $this->saleOf($cSale, $eSubscriptionSecond);

		$this->assertTrue($eSaleFirst->notEmpty() and $eSaleSecond->notEmpty(), 'chaque adhérent a sa vente');
		$this->assertTrue($eSaleFirst['shopShared'], 'témoin : la vente est faite sur la boutique partagée de l\'AMAP');
		$this->assertEquals($eCustomerFirst['id'], $eSaleFirst['sharedCustomer']['id'], 'la première vente porte la fiche de son adhérent chez l\'AMAP');
		$this->assertEquals($eCustomerSecond['id'], $eSaleSecond['sharedCustomer']['id'], 'la seconde vente porte la fiche de son adhérent chez l\'AMAP');

	}

	/** Le rang du panneau de confirmation pour cet adhérent, vide s'il n'y est pas. */
	protected function panelCustomerOf(Distribution $eDistribution, int $customerId): \selling\Customer {

		foreach($eDistribution['cProductPending'] as $eProduct) {

			foreach($eProduct['cCustomer'] as $eCustomer) {

				if($eCustomer['id'] === $customerId) {
					return $eCustomer;
				}

			}

		}

		return new \selling\Customer();

	}

	/**
	 * La carte de la liste et la fiche de la date disent les mêmes chiffres, sur une date à moitié
	 * servie qui porte un adhérent bloqué.
	 *
	 * Les deux écrans ne lisent pas pareil : la fiche lit une date (`fillSales()`), la carte lit
	 * toutes les prochaines dates de la structure d'un coup (`ProducerLib::fillDistributionNext()`), et
	 * c'est `fillSalesFigures()` qui décide pour les deux. Ce contrôle tient l'accord sur les dix
	 * chiffres, pas seulement les six que la bande affiche : un chiffre qui diverge sans être affiché
	 * aujourd'hui le sera le jour où la bande change.
	 *
	 * Elles s'accordent aussi sur ce qui décide du geste « Créer les ventes » et du jour où la tâche
	 * les crée : la date ouverte, la date limite des adhérents et son profil, `salesDueAt`, et
	 * `acceptCreateSales()` qui les lit. La fiche se lit alors comme la page la lit
	 * (`DistributionHolderLib::getHeldDeck()`), sur la pile entière de ses dates.
	 *
	 * Quatre adhérents couvrent les quatre décisions : Adèle reste servie, Blandine est bloquée sur une
	 * vente livrée, Camille n'a jamais été servie, Denis a pris une seconde formule sur une vente encore
	 * ouverte, donc il est à compléter.
	 */
	public function testTheCardAndTheSheetAgreeOnTheFigures(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		// Un délai d'absence donne à la date une date limite des adhérents : sans elle, la carte
		// et la fiche s'accorderaient sur `NULL` sans que la carte ait lu les termes.
		$this->tune($eContract, ['absenceDelay' => 2]);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);
		$eCustomerLocked = $this->customer($eStructureAmap, 'Blandine');
		$eSubscriptionLocked = $this->engage($eStructureAmap, $eContract, $eCustomerLocked, $eProduct, $ePoint, $cDistribution);
		$eCustomerCompleted = $this->customer($eStructureAmap, 'Denis');
		$this->engage($eStructureAmap, $eContract, $eCustomerCompleted, $eProduct, $ePoint, $cDistribution);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		// Même écriture directe que dans `testTheRowsCarryTheThreeStates()`, pour la même raison.
		$eSaleLocked = $this->saleOf($this->sales($eProducer, $eDistribution), $eSubscriptionLocked);

		if($eSaleLocked->empty()) {
			$this->assertFail('la vente de l\'adhérent à bloquer est introuvable');
			return;
		}

		$eProductSecond = $this->formula($eContract, 2.0);

		$this->engage($eStructureAmap, $eContract, $eCustomerLocked, $eProductSecond, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $eCustomerCompleted, $eProductSecond, $ePoint, $cDistribution);

		// La vente se ferme après la seconde souscription, pour la raison de `testTheRowsCarryTheThreeStates()`.
		$this->updatePreparationStatus($eSaleLocked, \selling\Sale::DELIVERED);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Camille'), $eProduct, $ePoint, $cDistribution);

		SaleLib::fillSales($eProducer, $eDistribution);

		// Le décor est éprouvé avant l'accord : deux chemins qui rendraient zéro partout seraient
		// d'accord sans rien prouver.
		$this->assertEquals(1, $eDistribution['lockedCustomers'], 'le décor ne porte pas d\'adhérent bloqué');
		$this->assertEquals(2, $eDistribution['pendingCustomers'], 'le décor ne porte pas deux adhérents à servir');
		$this->assertEquals(1, $eDistribution['pendingSalesCreated'], 'le décor ne porte pas une vente à créer');
		$this->assertEquals(1, $eDistribution['pendingSalesCompleted'], 'le décor ne porte pas une vente à compléter');

		// `getByProducer()` et non `getMemorizedByProducer()` : la seconde mémoïse par structure pour toute la
		// durée du processus, donc elle rendrait la liste d'une méthode de test précédente.
		$eStructureProducer = $this->getStructure($this->structureFirst);
		$cProducer = ProducerLib::getByProducer($eStructureProducer);

		ProducerLib::fillDistributionNext($eStructureProducer, $cProducer);

		$eDistributionCard = $cProducer[$eProducer['id']]['eDistributionNext'];

		$this->assertEquals($eDistribution['id'], $eDistributionCard['id'], 'la carte ne retient pas la prochaine date tenue');

		$figures = ['salesCount', 'salesAmount', 'engagedCustomers', 'pendingCustomers', 'pendingNumber', 'pendingAmount', 'pendingSalesCreated', 'pendingSalesCompleted', 'lockedCustomers'];

		$figuresDiverging = [];

		foreach($figures as $figure) {

			if($eDistribution[$figure] !== $eDistributionCard[$figure]) {
				$figuresDiverging[] = $figure.' (fiche '.var_export($eDistribution[$figure], TRUE).', carte '.var_export($eDistributionCard[$figure], TRUE).')';
			}

		}

		$this->assertEquals([], $figuresDiverging, 'la carte et la fiche divergent sur : '.implode(', ', $figuresDiverging));

		// La fiche telle que la page la lit, pile entière comprise : c'est sur la pile que se décide la
		// date ouverte à la création des ventes.
		$eDistributionSheet = DistributionHolderLib::getHeldDeck($eProducer, $eDistribution['id']);

		$this->assertTrue($eDistributionSheet['salesOpen'], 'le décor ne porte pas la date ouverte à la création des ventes');
		$this->assertTrue($eDistributionSheet['salesDeadline'] !== NULL, 'le décor ne porte pas de date limite des adhérents');
		$this->assertTrue($eDistributionSheet['salesDueAt'] !== NULL, 'le décor ne porte pas de jour de création à venir');

		$termsDiverging = [];

		foreach(['salesOpen', 'salesDeadline', 'salesDeadlineProfile', 'salesDueAt'] as $property) {

			if($eDistributionCard->offsetExists($property) === FALSE) {
				$termsDiverging[] = $property.' (absent de la carte)';
			} else if($eDistributionSheet[$property] !== $eDistributionCard[$property]) {
				$termsDiverging[] = $property.' (fiche '.var_export($eDistributionSheet[$property], TRUE).', carte '.var_export($eDistributionCard[$property], TRUE).')';
			}

		}

		$this->assertEquals([], $termsDiverging, 'la carte et la fiche divergent sur : '.implode(', ', $termsDiverging));
		$this->assertEquals($eDistributionSheet->acceptCreateSales(), $eDistributionCard->acceptCreateSales(), 'la carte et la fiche ne disent pas la même chose du geste « Créer les ventes »');

	}

	/**
	 * Une date dont le producteur a annulé la livraison n'est pas « Prochaine » sur sa carte, même
	 * quand des adhérents y gardent une ligne sur son contrat.
	 *
	 * La carte lit les dates qu'il livre, comme la fiche, et dit « Vous ne livrez aucune des
	 * distributions à venir » dans sa bande. Les lectures des ventes ne servent pas non plus ces lignes : seule une date que le
	 * producteur livre se livre (G9-21, H1).
	 *
	 * Décor propre : la saison tenue de `scene()`, dont le producteur annule ensuite chaque livraison
	 * par son panneau. Le bureau ne peut plus lui retirer une date où un adhérent a un panier
	 * (`DistributionHolder::acceptDelete()`).
	 */
	public function testADateTheProducerCanceledLeavesTheCardEmpty(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 2);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userProducer);

		foreach($cDistribution as $eDistributionCanceled) {
			$this->cancelDelivery($eProducer, $eDistributionCanceled);
		}

		// La ligne reste sur la date annulée, mais aucune lecture des ventes ne la sert : une date que
		// le producteur ne livre pas n'est pas livrée (G9-21, H1).
		$this->assertEquals(1, SubscriptionDistribution::model()->whereDistribution($eDistribution)->count(), 'le décor ne porte pas d\'engagement sur la date annulée');
		$this->assertEquals(0, $this->engaged($eProducer, $eDistribution)->count(), 'une date que le producteur ne livre plus sert encore ses paniers');

		$eStructureProducer = $this->getStructure($this->structureFirst);
		$cProducer = ProducerLib::getByProducer($eStructureProducer);

		ProducerLib::fillDistributionNext($eStructureProducer, $cProducer);
		SubscriptionRequestLib::fillWaitingByProducers($cProducer);

		$this->assertTrue($cProducer[$eProducer['id']]['eDistributionNext']->empty(), 'la carte retient une date que le producteur ne livre pas');

	}

	/** L'annulation d'une livraison, telle que le panneau du producteur la lit puis la poste. */
	private function cancelDelivery(Producer $eProducer, Distribution $eDistribution): void {

		$action = $this->executePageAction('amap/index:cancelDelivery', [
			'id' => $eProducer['producer']['id'],
			'producer' => $eProducer['id'],
			'distribution' => $eDistribution['id']
		], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('le panneau d\'annulation ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		}

		DistributionHolderLib::cancelDelivery(new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eDistributionHolder, ['message' => '']);

	}

	/**
	 * Les cartes de la liste se rangent par prochaine date, puis par heure de créneau, puis par nom, et
	 * les AMAP sans date viennent en dernier. Le créneau d'une distribution prime sur celui de son
	 * point, et une date sans créneau ouvre sa journée.
	 *
	 * Les éléments se construisent à la main : le tri ne lit que ce que `fillDistributionNext()` pose,
	 * et le décor de la base ne sait pas placer deux AMAP sur le même jour à deux heures différentes.
	 */
	public function testTheListSortsCardsByNextDistribution(): void {

		$distribution = fn(string $date, ?string $slotStart, ?string $pointSlotStart) => new Distribution([
			'shopDate' => new \shop\Date(['deliveryDate' => $date]),
			'slotStart' => $slotStart,
			'slotEnd' => ($slotStart === NULL) ? NULL : '20:00:00',
			'cPoint' => ($pointSlotStart === NULL) ? new \Collection() : new \Collection([1 => new \shop\Point(['id' => 1, 'slotStart' => $pointSlotStart, 'slotEnd' => '20:00:00'])])
		]);

		$cProducer = new \Collection();

		foreach([
			1 => ['Aulne', new Distribution()],
			2 => ['Bergerie', $distribution('2026-10-09', '18:00:00', '08:00:00')],
			3 => ['Abeille', $distribution('2026-10-09', NULL, '08:00:00')],
			4 => ['Cerisier', $distribution('2026-10-08', NULL, NULL)],
			5 => ['Avoine', new Distribution()],
			6 => ['Alouette', $distribution('2026-10-09', NULL, '08:00:00')]
		] as $id => [$name, $eDistribution]) {

			$cProducer[$id] = new Producer([
				'id' => $id,
				'amap' => new \structure\Structure(['name' => $name]),
				'eDistributionNext' => $eDistribution
			]);

		}

		ProducerLib::sortByDistributionNext($cProducer);

		$this->assertEquals([4, 3, 6, 2, 1, 5], array_keys($cProducer->getArrayCopy()), 'les cartes ne suivent pas la prochaine date, son heure puis le nom');

	}

	/**
	 * Une date tenue n'a de fin des commandes chez un producteur (`ordersDeadline`) que si un de ses
	 * contrats publiés en commande par date la couvre, à la fermeture de ce contrat : un contrat de
	 * paniers fixes ne prend pas de commande, et avant le début du contrat, en dehors de tout contrat
	 * ou sous un brouillon, il n'y a rien à commander chez lui, pas plus que sur une date de la période
	 * qu'il ne livre plus. Les deux lectures, la fiche et la carte, la posent pareil.
	 */
	public function testOnlyAnOrderByDateContractClosesTheOrders(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene(4);

		$eProducer = $this->producer($eContract);

		$eDistributionBefore = $this->nth($cDistribution, 0);
		$eDistributionIn = $this->nth($cDistribution, 2);

		$this->tune($eContract, ['startAt' => $this->getDeliveryDate($eDistributionIn)]);

		SaleLib::fillSales($eProducer, $eDistributionIn);

		$this->assertEquals(NULL, $eDistributionIn['ordersDeadline'], 'un contrat de paniers fixes ferme des commandes');
		$this->assertTrue($eDistributionIn['cContractOrder']->empty(), 'le panneau nomme un contrat de paniers fixes');

		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		SaleLib::fillSales($eProducer, $eDistributionBefore);
		SaleLib::fillSales($eProducer, $eDistributionIn);

		$this->assertEquals(NULL, $eDistributionBefore['ordersDeadline'], 'une date d\'avant le début du contrat a une fin des commandes');
		$this->assertEquals($eDistributionIn['shopDate']['orderEndAt'], $eDistributionIn['ordersDeadline'], 'un contrat sans délai ne ferme pas avec l\'AMAP');
		$this->assertEquals([$eContract['id']], $eDistributionIn['cContractOrder']->getIds(), 'la fenêtre de la date ne nomme pas le contrat qui la couvre');

		// Le décor ferme les commandes de l'AMAP la veille à 12:00 (`configure()`) : un délai de 2 jours
		// ferme un jour plus tôt, à la même heure.
		$this->tune($eContract, ['orderDelay' => 2]);

		$cDistributionCard = Distribution::model()
			->select(Distribution::getSelection())
			->whereId('IN', [$eDistributionBefore['id'], $eDistributionIn['id']])
			->getCollection(NULL, NULL, 'id');

		SaleLib::fillSalesByDistributions($eProducer['producer'], new \Collection([$eProducer['id'] => $eProducer]), $cDistributionCard);

		$deadline = new \DateTimeImmutable($this->getDeliveryDate($eDistributionIn))->modify('-2 days')->format('Y-m-d').' 12:00:00';

		$this->assertEquals(NULL, $cDistributionCard[$eDistributionBefore['id']]['ordersDeadline'], 'la carte donne une fin des commandes à une date d\'avant le début du contrat');
		$this->assertEquals($deadline, $cDistributionCard[$eDistributionIn['id']]['ordersDeadline'], 'la carte ne ferme pas les commandes au délai du contrat');

		// Écriture directe, sans `DistributionHolderLib::cancelDelivery()` : le cas éprouvé est la date de
		// la période que le producteur ne livre plus, pas ce que l'annulation fait suivre aux paniers.
		DistributionHolder::model()
			->whereDistribution($eDistributionIn)
			->whereProducer($eProducer)
			->update(['status' => DistributionHolder::CANCELED]);

		SaleLib::fillSales($eProducer, $eDistributionIn);

		$this->assertEquals(NULL, $eDistributionIn['ordersDeadline'], 'une date que le producteur ne livre plus ferme des commandes');
		$this->assertTrue($eDistributionIn['cContractOrder']->empty(), 'le panneau nomme le contrat d\'un producteur qui ne livre pas la date');

		DistributionHolder::model()
			->whereDistribution($eDistributionIn)
			->whereProducer($eProducer)
			->update(['status' => DistributionHolder::ACTIVE]);

		$this->tune($eContract, ['status' => Contract::DRAFT]);

		SaleLib::fillSales($eProducer, $eDistributionIn);

		$this->assertEquals(NULL, $eDistributionIn['ordersDeadline'], 'un brouillon ferme les commandes comme un contrat publié');

	}

	/**
	 * La carte de la liste prend l'état de la fiche (`getHeldDeckState()`), que son accent colore : une
	 * date servie est faite, un adhérent qu'une vente close empêche de servir est à faire, même
	 * commandes ouvertes, une autre date ouverte à la commande se commande, des ventes qui attendent le
	 * producteur sont à faire, et une date dont Ouvretaferme créera les ventes n'a pas d'état, le
	 * producteur n'ayant rien à faire. L'accent d'un adhérent non servi laisse la fiche et la carte dire
	 * les commandes ouvertes (`isHeldDeckOrderShown()`), et une date dont un adhérent n'est pas servi a
	 * une bande, qui n'est pas celle d'une date faite. Une date sans rien à dire n'a pas de bande.
	 */
	public function testTheCardTakesTheStateOfTheDeck(): void {

		$distribution = fn(array $figures, string $orderEndAt, bool $contracted = TRUE) => new Distribution($figures + [
			'amap' => new \structure\Structure(),
			'slotStart' => NULL,
			'shopDate' => new \shop\Date(['status' => \shop\Date::ACTIVE, 'deliveryDate' => '2026-10-08', 'orderStartAt' => NULL, 'orderEndAt' => $orderEndAt, 'cPoint' => new \Collection()]),
			'ordersDeadline' => $contracted ? $orderEndAt : NULL,
			'lockedCustomers' => 0,
			'salesOpen' => TRUE,
			'salesDeadline' => NULL,
			'salesDueAt' => NULL
		]);
		$state = fn(array $figures, string $orderEndAt) => new \ReflectionMethod(DistributionUi::class, 'getHeldDeckState')->invoke(NULL, $distribution($figures, $orderEndAt));

		$this->setClock('2026-10-05 12:00:00');

		$figuresNone = ['salesCount' => 0, 'salesAmount' => 0.0, 'pendingCustomers' => 0, 'pendingAmount' => 0.0, 'pendingSalesCreated' => 0, 'pendingSalesCompleted' => 0];
		$figuresServed = ['salesCount' => 3, 'salesAmount' => 40.84] + $figuresNone;
		$figuresTodo = ['salesCount' => 7, 'salesAmount' => 100.0, 'pendingCustomers' => 2, 'pendingAmount' => 15.84, 'pendingSalesCreated' => 1, 'pendingSalesCompleted' => 1];
		$figuresLater = ['pendingCustomers' => 2, 'pendingAmount' => 15.84, 'pendingSalesCreated' => 2, 'salesOpen' => FALSE, 'salesDueAt' => '2026-10-06 00:00:00'] + $figuresNone;

		$this->assertEquals('success', $state($figuresServed, '2026-10-01 00:00:00'), 'une date servie ne se lit pas comme faite');
		$this->assertEquals('todo', $state(['lockedCustomers' => 1] + $figuresServed, '2026-10-01 00:00:00'), 'une date dont un adhérent n\'est pas servi se lit comme faite, alors que la fiche le tient à faire');
		$this->assertEquals('order', $state($figuresNone, '2026-10-07 00:00:00'), 'une date ouverte à la commande ne se lit pas comme telle');
		$this->assertEquals('todo', $state(['lockedCustomers' => 1] + $figuresServed, '2026-10-07 00:00:00'), 'un adhérent non servi attend la fin des commandes pour se lire comme à faire');

		$orderShown = fn(array $figures, string $orderEndAt) => new \ReflectionMethod(DistributionUi::class, 'isHeldDeckOrderShown')->invoke(NULL, $distribution($figures, $orderEndAt));

		$this->assertTrue($orderShown(['lockedCustomers' => 1] + $figuresServed, '2026-10-07 00:00:00'), 'un adhérent non servi retire de la fiche et de la carte les commandes ouvertes');
		$this->assertTrue($orderShown($figuresTodo, '2026-10-07 00:00:00'), 'une date ouverte à la commande dont les ventes attendent le producteur ne dit pas les commandes ouvertes');
		$this->assertFalse($orderShown($figuresServed, '2026-10-07 00:00:00'), 'une date servie dit les commandes ouvertes');
		$this->assertFalse($orderShown(['lockedCustomers' => 1] + $figuresServed, '2026-10-01 00:00:00'), 'une date close à la commande dit les commandes ouvertes');
		$this->assertEquals('todo', $state($figuresTodo, '2026-10-01 00:00:00'), 'une date dont les ventes attendent le producteur ne se lit pas comme à faire');
		$this->assertEquals(NULL, $state($figuresLater, '2026-10-01 00:00:00'), 'une date dont Ouvretaferme créera les ventes prend un état, alors que le producteur n\'a rien à faire');

		$this->assertTrue(DistributionUi::getSalesBand($distribution($figuresServed, '2026-10-01 00:00:00')) !== DistributionUi::getSalesBand($distribution(['lockedCustomers' => 1] + $figuresServed, '2026-10-01 00:00:00')), 'la bande d\'une date à faire pour un adhérent non servi dit les mots d\'une date faite');
		$this->assertTrue(DistributionUi::getSalesBand($distribution(['lockedCustomers' => 2] + $figuresNone, '2026-10-01 00:00:00')) !== '', 'une date sans vente qui porte une ligne d\'abonnement, dont deux adhérents ne sont pas servis, n\'a pas de bande pour montrer son accent');

		$this->assertEquals('', DistributionUi::getSalesBand($distribution($figuresNone, '2026-10-07 00:00:00', FALSE)), 'la bande d\'une date qu\'aucun contrat ouvert ne couvre annonce des commandes ouvertes');
		$this->assertEquals('', DistributionUi::getSalesBand($distribution($figuresNone, '2026-10-01 00:00:00')), 'une date sans rien à dire rend une bande');

	}

	/** Ce que la route prépare pour la fiche d'une date ou son panneau des ventes. */
	private function heldAction(string $route, Producer $eProducer, Distribution $eDistribution): \stdClass {

		$action = $this->executePageAction($route, [
			'id' => $eProducer['producer']['id'],
			'producer' => $eProducer['id'],
			'distribution' => $eDistribution['id']
		], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/**
	 * Le rang de la collection posée qui porte cet adhérent.
	 *
	 * L'adhérent se prend sur la souscription et non sur la fiche du collectif, pour la même raison que
	 * `saleOf()` : les rangs sont indexés par la fiche que la structure productrice porte.
	 */
	protected function customerOf(Distribution $eDistribution, Subscription $eSubscription): \selling\Customer {

		$eSubscriptionRead = Subscription::model()
			->select(['id', 'customerProducer'])
			->whereId($eSubscription['id'])
			->get();

		$customerId = $eSubscriptionRead['customerProducer']['id'];
		$cCustomer = $eDistribution['cCustomer'];

		return $cCustomer->offsetExists($customerId) ? $cCustomer[$customerId] : new \selling\Customer();

	}

	/** Les ventes de cette date chez ce producteur. */
	protected function sales(Producer $eProducer, Distribution $eDistribution): \Collection {

		return \selling\Sale::model()
			->select(['id', 'customer', 'preparationStatus', 'priceIncludingVat'])
			->whereStructure($eProducer['producer'])
			->whereShopDate($eDistribution['shopDate'])
			->getCollection();

	}

	/** Les lignes de vente de cette date. */
	protected function items(Distribution $eDistribution): \Collection {

		return \selling\Item::model()
			->select(['id', 'sale', 'product', 'subscription', 'number', 'unitPrice', 'customerControl'])
			->whereShopDate($eDistribution['shopDate'])
			->getCollection();

	}

	/**
	 * La vente qui sert cette souscription.
	 *
	 * L'adhérent se prend sur la souscription et non sur la fiche du collectif : une vente est faite à
	 * la fiche que la structure productrice porte (`customerProducer`), que `prepareCreate()` crée ou
	 * retrouve, et les deux fiches ont des identifiants sans rapport.
	 */
	protected function saleOf(\Collection $cSale, Subscription $eSubscription): \selling\Sale {

		$eSubscriptionRead = Subscription::model()
			->select(['id', 'customerProducer'])
			->whereId($eSubscription['id'])
			->get();

		foreach($cSale as $eSale) {

			if($eSale['customer']->is($eSubscriptionRead['customerProducer'])) {
				return $eSale;
			}

		}

		return new \selling\Sale();

	}

}
?>
