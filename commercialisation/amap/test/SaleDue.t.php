<?php
namespace amap;

/**
 * Le cron qui crée les ventes des souscriptions (lot A, morceau A2, R7 à R9), et la date limite des
 * adhérents qu'il attend, comme la porte du producteur (hotfix « Créer les ventes », glaçon 9).
 *
 * Ce qui s'y prouve :
 * 1. deux passages sur la même date ne créent ni vente ni ligne de plus, et le second ne lève rien ;
 * 2. une date naît au jour du délai et pas la veille, se rattrape aux passages suivants, et ne se sert
 *    plus une fois livrée ; le délai se compte depuis la livraison, une ouverture des commandes
 *    déplacée ne déplace pas la naissance ;
 * 3. R7 : une date annulée ne se sert pas, et rétablie, elle sert de nouveau l'adhérent dont la vente
 *    avait été annulée à la main ;
 * 4. R8 : le délai d'une date est le plus long des contrats qui y ont une ligne engagée, archivés
 *    compris, et un contrat qui n'engage personne sur la date ne l'avance pas ;
 * 5. un couple (producteur, date) refusé n'arrête pas les suivants ;
 * 6. sans membre connecté, la vente naît confirmée (R6) et sans auteur ;
 * 7. un producteur retiré du partage de la boutique, encore actif dans l'AMAP, ne reçoit rien, et le
 *    refus se trace sans arrêter le cron (lot selling-droit) ;
 * 8. un producteur parti de l'AMAP reçoit encore les ventes des paniers qu'il doit, et une date
 *    sans aucun producteur qui livre ne fait pas lever le cron.
 * 9. une vente attend la date limite de ses adhérents : la fermeture des commandes d'une commande
 *    par date, le dernier jour d'absence d'un panier dont le délai d'absence n'est pas nul ; un
 *    délai nul garde le délai du producteur, et l'absence posée après la vente reprend la ligne ;
 * 10. la porte du producteur reste éteinte jusqu'à cette date limite et dit pourquoi, le geste posté
 *    quand même la refuse, comme il refuse une autre date que celle que le pli ouvre, celle-ci pour
 *    ce qu'elle est même avant sa propre date limite ;
 * 11. la fin des commandes s'annonce au producteur à la plus tardive de ses fermetures, ses ventes
 *    nées, puis à l'AMAP et au producteur sans adhérent sur la date à la dernière fermeture, une fois
 *    chacun, par la notification et l'e-mail, et la date se marque ; le producteur sans adhérent ne
 *    reçoit pas d'e-mail ; une vente ajoutée après les premières ne l'annonce pas de nouveau ; un
 *    producteur sans terme ni contrat qui a une vente sur la date reçoit son e-mail avec l'AMAP ;
 * 12. l'AMAP n'apprend la fin des commandes qu'à la fermeture du dernier contrat en commande par date
 *    qui couvre la date, même quand personne n'y a commandé ;
 * 13. un producteur dont les ventes sont refusées faute de taux de TVA n'apprend pas la fin des
 *    commandes avec l'AMAP, mais au passage où ses ventes naissent, une fois le taux posé ; un refus
 *    après une première naissance ne retient rien ;
 * 14. le producteur qui livre des paniers et a un contrat en commande par date encore vide, ou deux
 *    contrats qui ferment à des jours différents, apprend la fin à la dernière fermeture, et non à
 *    la naissance de ses ventes ; son e-mail ne compte que ses ventes ;
 * 15. un producteur sans terme dont un contrat couvre la date l'apprend à la fermeture de ce contrat,
 *    par sa propre annonce ; retiré du partage, il ne reçoit rien ; une désignation reportée n'est
 *    pas annoncée par sa marque, que deux réservations ne posent qu'une fois.
 *
 * Les annonces de fin des commandes, 11 à 15, se jouent boutique en ligne allumée : une AMAP éteinte
 * reçoit à la place le récapitulatif de la veille (`testAnAmapWithoutShopReceivesTheEveSummary()`).
 *
 * Le cron se joue par `createDueByDistributions()` sur les dates candidates de `getForSales()` que la
 * scène a posées, et non par `createDue()` : celui-ci parcourt toutes les AMAP de la base de dev, et
 * chaque vente neuve y consommerait un numéro de document. La fenêtre de `getForSales()` reste donc
 * exercée, seul le reste du parc est écarté.
 *
 * L'horloge se règle par rapport à l'ouverture des commandes de la première date, lue en base, trois
 * jours avant sa livraison : la scène ouvre la saison à trente jours et un délai de 6 ou 10 jours ne
 * l'atteint jamais sans elle. Elle se règle une fois le décor posé, aucune de ses étapes n'ayant à
 * vivre à une autre date qu'aujourd'hui.
 *
 * Décor : `SubscriptionFixtureTest`, contrat ouvert, ses ventes nées 6 jours avant la livraison
 * (`saleDelay` par défaut du schéma), trois jours avant l'ouverture des commandes.
 *
 * Lancement : dev/test package=amap file=SaleDue
 */
class SaleDueTest extends SubscriptionFixtureTest {

	public function testTwoRunsOnTheSameDateCreateNoDuplicate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$this->at($this->opening($eDistribution, -3));

		$this->run($cDistribution);

		$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'le premier passage ne crée pas la vente due');
		$this->assertEquals(1, $this->items($eDistribution)->count(), 'le premier passage ne crée pas la ligne due');

		// Le second passage n'a rien à faire : `createByDistribution()` le dit par un fail, que le cron
		// rattrape au lieu de s'arrêter.
		$this->assertEquals(NULL, $this->throws(fn() => $this->run($cDistribution)), 'le second passage lève au lieu de passer');

		$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'le second passage a créé une vente de plus');
		$this->assertEquals(1, $this->items($eDistribution)->count(), 'le second passage a doublé la ligne');

	}

	public function testADateIsServedFromItsDelayUntilItsDelivery(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$this->at($this->opening($eDistributionFirst, -4));
		$this->run($cDistribution);

		$this->assertEquals(0, $this->sales($eProducer, $eDistributionFirst)->count(), 'la vente naît la veille du délai de 6 jours');

		$this->at($this->opening($eDistributionFirst, -3));
		$this->run($cDistribution);

		$this->assertEquals(1, $this->sales($eProducer, $eDistributionFirst)->count(), 'la vente ne naît pas au jour du délai');

		// Une date livrée sort de la fenêtre, même si un cron manqué l'a laissée sans vente. La
		// suivante, dont les commandes ouvrent quatre jours après la livraison de la première, y entre
		// le même jour : la fenêtre a donc bien tourné, et le zéro de la première n'est pas celui d'un
		// cron qui ne fait plus rien.
		$this->at($this->shift($this->getDeliveryDate($eDistributionFirst), 1));

		$this->assertTrue(
			DistributionLib::getForSales()->offsetExists($eDistributionFirst['id']) === FALSE,
			'une date livrée reste candidate'
		);

		$this->run($cDistribution);

		$this->assertEquals(1, $this->sales($eProducer, $eDistributionSecond)->count(), 'la date suivante, due ce jour-là, n\'est pas servie');

	}

	public function testSalesAreBornFromTheDeliveryWhateverTheOpening(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);
		$deliveryDate = $this->getDeliveryDate($eDistribution);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$this->tune($eContract, ['saleDelay' => 4]);

		// L'ouverture déplacée à la main, dix jours avant la livraison au lieu de trois : la naissance ne
		// la suit plus. Le panneau de la date la poserait par `DateLib::update()`, dont la règle de
		// fenêtre n'a rien à juger ici.
		\shop\Date::model()->update($eDistribution['shopDate'], ['orderStartAt' => $this->shift($deliveryDate, -10).' 08:00:00']);

		$this->at($this->shift($deliveryDate, -5));

		$this->run($cDistribution);

		$this->assertEquals(0, $this->sales($eProducer, $eDistribution)->count(), 'la vente naît avant le délai compté depuis la livraison');

		$this->at($this->shift($deliveryDate, -4));

		$this->assertTrue(DistributionLib::getForSales()->offsetExists($eDistribution['id']), 'la date n\'est pas candidate au jour du délai');

		$this->run($cDistribution);

		$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'la vente ne naît pas au jour du délai compté depuis la livraison');

	}

	public function testACanceledDateIsSkippedThenServedOnceRestored(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$this->at($this->opening($eDistribution, -3));
		$this->run($cDistribution);

		$eSale = $this->sales($eProducer, $eDistribution)->first();

		$this->assertTrue($eSale !== NULL, 'la vente due n\'est pas née avant l\'annulation');

		// Les gestes du bureau, par la page des distributions : l'annulation annule la vente avec la
		// date, et le rétablissement rend la date à la tâche des ventes. Le cron ne touche à aucune
		// vente existante.
		$cDistributionRead = DistributionLib::getByIds([$eDistribution['id']]);

		$fw = new \FailWatch();
		DistributionLib::prepareCancelCollection($cDistributionRead);
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('annulation refusée : '.json_encode($fw->get())));

		DistributionLib::cancelCollection($cDistributionRead);

		$this->run($cDistribution);

		$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'une date annulée a reçu une vente');

		DistributionLib::restoreCollection(DistributionLib::getByIds([$eDistribution['id']]));

		$this->run($cDistribution);

		$cSale = $this->sales($eProducer, $eDistribution);

		$this->assertEquals(2, $cSale->count(), 'la date rétablie ne sert pas l\'adhérent dont la vente avait été annulée');
		$this->assertEquals(
			1,
			$cSale->find(fn(\selling\Sale $eSale) => $eSale['preparationStatus'] === \selling\Sale::CONFIRMED)->count(),
			'la date rétablie n\'a pas une vente confirmée à côté de la vente annulée'
		);

	}

	public function testAnArchivedContractEngagedOnTheDateKeepsItsDelay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		// Archivé après l'engagement, comme `acceptArchive()` le permet : les lignes de la date restent.
		$this->tune($eContract, ['status' => Contract::ARCHIVED, 'saleDelay' => 10]);

		$this->at($this->shift($this->getDeliveryDate($eDistribution), -11));
		$this->run($cDistribution);

		$this->assertEquals(0, $this->sales($eProducer, $eDistribution)->count(), 'la vente naît avant le délai de 10 jours');

		$this->at($this->shift($this->getDeliveryDate($eDistribution), -10));
		$this->run($cDistribution);

		$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'un contrat archivé engagé sur la date perd son délai de 10 jours');

	}

	public function testAContractWithoutALineOnTheDateDoesNotAdvanceIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		$eCustomer = $this->customer($eStructureAmap, 'Noé');

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution, [$eDistributionFirst['id']]);

		// Un second contrat du même producteur, qui commence à la deuxième date : il engage quelqu'un,
		// mais pas sur la première. Il s'ouvre le temps de la souscription, puis s'archive à 13 jours.
		$eContractOther = $this->contract(
			$eProducer,
			$this->getDeliveryDate($eDistributionSecond),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$this->line($eContractOther, $eProduct, ContractProductLib::getByContract($eContract)->first()['catalog']);
		$this->open($eContractOther);

		$this->engage($eStructureAmap, $eContractOther, $eCustomer, $eProduct, $ePoint, $cDistribution, [$eDistributionSecond['id']]);

		$this->tune($eContractOther, ['status' => Contract::ARCHIVED, 'saleDelay' => 13]);

		$this->at($this->shift($this->getDeliveryDate($eDistributionFirst), -13));
		$this->run($cDistribution);

		$this->assertEquals(0, $this->sales($eProducer, $eDistributionFirst)->count(), 'un contrat sans ligne sur la date l\'a avancée à son délai de 13 jours');

		$this->at($this->shift($this->getDeliveryDate($eDistributionFirst), -7));
		$this->run($cDistribution);

		$this->assertEquals(0, $this->sales($eProducer, $eDistributionFirst)->count(), 'la vente naît avant le délai de 6 jours du contrat engagé');

		$this->at($this->shift($this->getDeliveryDate($eDistributionFirst), -6));
		$this->run($cDistribution);

		$this->assertEquals(1, $this->sales($eProducer, $eDistributionFirst)->count(), 'la vente ne naît pas au délai de 6 jours du contrat engagé');

		// Ce jour-là est aussi le treizième avant la livraison de la deuxième date, une semaine après la
		// première : le contrat archivé y est engagé, il y garde son délai.
		$this->assertEquals(1, $this->sales($eProducer, $eDistributionSecond)->count(), 'le contrat archivé ne sert pas à 13 jours la date où il est engagé');

	}

	public function testTwoContractsEngagedOnTheDateTakeTheLongestDelay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$eCustomer = $this->customer($eStructureAmap, 'Noé');

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution, [$eDistribution['id']]);

		// Deux contrats du même producteur engagés sur la même date, à 6 et à 10 jours : la date prend le
		// plus long, sinon la vente du contrat à 10 jours naîtrait trop tard pour lui.
		$eContractOther = $this->contract(
			$eProducer,
			$this->getDeliveryDate($eDistribution),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$this->line($eContractOther, $eProduct, ContractProductLib::getByContract($eContract)->first()['catalog']);
		$this->open($eContractOther);

		$this->engage($eStructureAmap, $eContractOther, $eCustomer, $eProduct, $ePoint, $cDistribution, [$eDistribution['id']]);

		$this->tune($eContractOther, ['saleDelay' => 10]);

		$this->at($this->shift($this->getDeliveryDate($eDistribution), -11));
		$this->run($cDistribution);

		$this->assertEquals(0, $this->sales($eProducer, $eDistribution)->count(), 'la vente naît avant le plus long des deux délais');

		$this->at($this->shift($this->getDeliveryDate($eDistribution), -10));
		$this->run($cDistribution);

		$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'la date ne prend pas le plus long des délais des contrats qui y sont engagés');

	}

	public function testEachDateOfAProducerKeepsItsOwnDelay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		$eCustomer = $this->customer($eStructureAmap, 'Noé');

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution, [$eDistributionFirst['id']]);

		// Un délai de 20 jours sur la deuxième date seulement : il élargit la fenêtre de `getForSales()`
		// jusqu'à elle treize jours avant la première, et les deux dates du même producteur y sont alors
		// candidates ensemble. Chacune garde le délai de ses propres engagements.
		$eContractOther = $this->contract(
			$eProducer,
			$this->getDeliveryDate($eDistributionSecond),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$this->line($eContractOther, $eProduct, ContractProductLib::getByContract($eContract)->first()['catalog']);
		$this->open($eContractOther);

		$this->engage($eStructureAmap, $eContractOther, $eCustomer, $eProduct, $ePoint, $cDistribution, [$eDistributionSecond['id']]);

		$this->tune($eContractOther, ['saleDelay' => 20]);

		$this->at($this->shift($this->getDeliveryDate($eDistributionSecond), -20));
		$this->run($cDistribution);

		$this->assertEquals(1, $this->sales($eProducer, $eDistributionSecond)->count(), 'la deuxième date ne naît pas à son délai de 20 jours');
		$this->assertEquals(0, $this->sales($eProducer, $eDistributionFirst)->count(), 'la première date a pris le délai de 20 jours de la deuxième');

		$this->at($this->shift($this->getDeliveryDate($eDistributionFirst), -6));
		$this->run($cDistribution);

		$this->assertEquals(1, $this->sales($eProducer, $eDistributionFirst)->count(), 'la première date ne naît pas à son délai de 6 jours');

	}

	public function testARefusedPairDoesNotStopTheNextOnes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		// À 10 jours, les deux premières dates sont dues le même jour : la première, déjà servie par le
		// geste du producteur, refuse le passage (`Distribution::salesNone`), la seconde doit naître.
		$this->tune($eContract, ['saleDelay' => 10]);

		SaleLib::createByDistribution($eProducer, $eDistributionFirst);

		$this->at($this->opening($eDistributionFirst, 0));

		// Le test ne prouve rien si le couple refusé passe après l'autre.
		$terms = SubscriptionDistributionLib::getSaleTerms(new \Collection([$eProducer['id'] => $eProducer]), $cDistribution);

		$this->assertEquals($eDistributionFirst['id'], array_key_first($terms), 'le couple refusé ne passe pas en premier');

		$this->assertEquals(NULL, $this->throws(fn() => $this->run($cDistribution)), 'le couple refusé arrête le cron');

		$this->assertEquals(1, $this->sales($eProducer, $eDistributionFirst)->count(), 'la date déjà servie a reçu une vente de plus');
		$this->assertEquals(1, $this->sales($eProducer, $eDistributionSecond)->count(), 'la date qui suit le couple refusé n\'est pas servie');

	}

	public function testAProducerRemovedFromTheShareGetsNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);
		$eShop = $this->shop($eStructureAmap);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		// Le partage est lu une première fois, ce qui le met dans le cache de `ShareLib::match()` : le
		// retrait doit l'en sortir, sinon le cron lirait encore « dans le partage » et le test
		// échouerait pour une raison qui n'est pas la sienne.
		$this->assertTrue(\shop\ShareLib::match($eShop, $eProducer['producer']), 'le producteur de la scène n\'est pas dans le partage');

		// Retiré de la boutique du collectif sans quitter l'AMAP : son rattachement reste actif, donc le
		// cron le trouve, et seul l'état de la date (`\shop\Date::acceptSaleBy()`) peut le refuser.
		\shop\ShopLib::leaveShared($eShop, $eProducer['producer']);

		$this->assertFalse(\shop\ShareLib::match($eShop, $eProducer['producer']), 'le retrait du partage laisse le cache de match() à vrai');

		$this->at($this->opening($eDistribution, -3));

		// Le refus n'arrête pas le cron, il se trace. Le message est passé parce que `assertError()`
		// n'affirme rien sans lui (`framework/core/Test.php:209`) : sans message ni code, il ne rend pas.
		$this->assertError(fn() => $this->run($cDistribution), FALSE, 'Ventes d\'AMAP non créées pour le rattachement #'.$eProducer['id'].' sur la distribution #'.$eDistribution['id'].', refusées par selling\\Sale::shopDate.type');

		$this->assertEquals(0, $this->sales($eProducer, $eDistribution)->count(), 'un producteur retiré du partage reçoit une vente du cron');

	}

	public function testALeftProducerStillGetsTheSalesItOwes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		// Le seul producteur de l'AMAP la quitte en gardant la souscription de Noé : il la livre
		// jusqu'à sa fin (G10-02), donc le cron lui doit encore ses ventes.
		ProducerLib::archive($eProducer);

		$this->at($this->opening($eDistribution, -3));

		$this->assertEquals(NULL, $this->throws(fn() => $this->run($cDistribution)), 'le cron lève sur la date d\'un producteur parti');
		$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'un producteur parti ne reçoit pas la vente d\'un panier qu\'il doit encore');

	}

	public function testADateWithoutAnyDeliveringProducerIsSkipped(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, , , $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		// Contre-épreuve : parti sans aucun panier dû, le producteur ne livre plus rien, et le cron lit
		// ses dates sans aucun producteur.
		ProducerLib::archive($eProducer);

		$this->at($this->opening($eDistribution, -3));

		$this->assertEquals(NULL, $this->throws(fn() => $this->run($cDistribution)), 'le cron lève sur une date sans producteur qui livre');
		$this->assertEquals(0, $this->sales($eProducer, $eDistribution)->count(), 'un producteur parti sans panier dû reçoit une vente du cron');

	}

	public function testWithoutAMemberTheSaleIsConfirmedAndHasNoAuthor(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$this->at($this->opening($eDistribution, -3));
		$this->run($cDistribution);

		$eSale = \selling\Sale::model()
			->select(['preparationStatus', 'createdBy'])
			->whereStructure($eProducer['producer'])
			->whereShopDate($eDistribution['shopDate'])
			->get();

		$this->assertTrue($eSale->notEmpty(), 'la vente due n\'est pas née sans membre connecté');
		$this->assertEquals(\selling\Sale::CONFIRMED, $eSale['preparationStatus'], 'la vente du cron ne naît pas confirmée');
		$this->assertTrue($eSale['createdBy']->empty(), 'la vente du cron porte un auteur');

	}

	/**
	 * Une commande par date ne naît qu'une fois ses commandes fermées : l'adhérent modifie sa grille
	 * jusqu'à `orderEndAt` (`SubscriptionDistributionProductLib::getOrderUntil()`), et une vente née
	 * plus tôt la figerait. Le délai du producteur, passé depuis longtemps, ne l'avance pas.
	 */
	public function testAnOrderByDateIsServedOnceItsOrdersClose(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistribution['id'].'_'.$eProduct['id'] => '2'
		]);

		$orderEndAt = $this->orderEndAt($eDistribution);

		$this->at($this->opening($eDistribution, -3));
		$this->run($cDistribution);

		$this->assertEquals(0, $this->sales($eProducer, $eDistribution)->count(), 'la commande par date naît au délai du producteur, commandes encore ouvertes');

		$this->setClock($orderEndAt);
		$this->run($cDistribution);

		$this->assertEquals(0, $this->sales($eProducer, $eDistribution)->count(), 'la commande par date naît à la seconde où ses commandes ferment, encore modifiables');

		$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('+1 minute')->format('Y-m-d H:i:s'));
		$this->run($cDistribution);

		$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'la commande par date ne naît pas une fois ses commandes fermées');

	}

	/**
	 * Un panier de saison dont le contrat pose un délai d'absence attend le dernier jour où l'adhérent
	 * peut encore se déclarer absent, inclus : la vente naît le lendemain, et non au délai du
	 * producteur, qui tombe avant.
	 */
	public function testABasketWaitsForItsLastAbsenceDay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['absenceDelay' => 2]);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$lastAbsenceDay = $this->shift($this->getDeliveryDate($eDistribution), -2);

		// Témoin : sans un délai du producteur antérieur au dernier jour d'absence, le zéro qui suit
		// ne dirait rien de la date limite.
		$this->assertTrue($this->opening($eDistribution, -3) < $lastAbsenceDay, 'témoin : le délai du producteur ne tombe pas avant le dernier jour d\'absence');

		$this->at($this->opening($eDistribution, -3));
		$this->run($cDistribution);

		$this->assertEquals(0, $this->sales($eProducer, $eDistribution)->count(), 'le panier naît au délai du producteur, absences encore ouvertes');

		$this->setClock($lastAbsenceDay.' 23:00:00');
		$this->run($cDistribution);

		$this->assertEquals(0, $this->sales($eProducer, $eDistribution)->count(), 'le panier naît le dernier jour d\'absence');

		$this->at($this->shift($lastAbsenceDay, 1));
		$this->run($cDistribution);

		$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'le panier ne naît pas le lendemain du dernier jour d\'absence');

	}

	/**
	 * Un délai d'absence nul ne pose pas de date limite : l'adhérent se déclare absent jusqu'au jour
	 * de la distribution, et le panier garde le délai du producteur. L'absence posée après la vente
	 * reprend alors la ligne, comme `SubscriptionDistributionLib::absent()` le fait sur toute date
	 * servie.
	 */
	public function testWithoutAnAbsenceDelayTheBasketKeepsItsDelayAndAnAbsenceStillRemovesTheLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['absence' => Contract::DEDUCT, 'absenceDelay' => 0]);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$this->at($this->opening($eDistribution, -3));
		$this->run($cDistribution);

		$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'un délai d\'absence nul retarde le panier au-delà du délai du producteur');
		$this->assertEquals(1, $this->items($eDistribution)->count(), 'la ligne du panier n\'est pas créée');

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

		SubscriptionDistributionLib::absent($eSubscriptionDistribution, ['postponedTo' => '']);

		$this->assertEquals(0, $this->items($eDistribution)->count(), 'l\'absence posée après la vente laisse la ligne du panier');

	}

	/**
	 * Sur l'écran du producteur, la porte « Créer les ventes » reste éteinte jusqu'à la fermeture des
	 * commandes et dit pourquoi, et le geste posté quand même refuse avec les mêmes mots. Une fois
	 * les commandes fermées, la porte s'allume.
	 */
	public function testTheDoorWaitsForTheOrdersToClose(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistribution['id'].'_'.$eProduct['id'] => '2'
		]);

		$orderEndAt = $this->orderEndAt($eDistribution);

		$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('-1 hour')->format('Y-m-d H:i:s'));

		$h = $this->deck($eProducer, $eDistribution);

		$reason = DistributionUi::getSalesDeadlineReason($eDistribution);

		$this->assertTrue(str_contains($reason, substr($orderEndAt, 11, 5)), 'la raison ne dit pas l\'heure de fermeture des commandes');
		$this->assertFalse(str_contains($h, DistributionUi::urlCreateSales($eProducer, $eDistribution)), 'la porte éteinte mène encore au panneau');

		$this->assertEquals(
			[\FailAction::class, 'Distribution::salesDeadline'],
			$this->executePage('amap/index:doCreateSales', $this->salesInput($eProducer, $eDistribution)),
			'le geste posté avant la fermeture des commandes n\'est pas refusé'
		);

		$this->assertEquals(0, $this->sales($eProducer, $eDistribution)->count(), 'le geste refusé a créé une vente');

		$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('+1 minute')->format('Y-m-d H:i:s'));

		$h = $this->deck($eProducer, $eDistribution);

		$this->assertTrue(str_contains($h, DistributionUi::urlCreateSales($eProducer, $eDistribution)), 'la porte ne s\'allume pas une fois les commandes fermées');

	}

	/**
	 * Le geste ne vaut que sur la date que le pli lui ouvre : une autre date à venir, postée depuis un
	 * écran forgé, est refusée en disant pourquoi, et une date que le producteur ne tient pas
	 * n'existe pas pour lui.
	 */
	public function testTheGestureRefusesAnotherDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals(
			[\FailAction::class, 'Distribution::salesNext'],
			$this->executePage('amap/index:doCreateSales', $this->salesInput($eProducer, $eDistributionSecond)),
			'le geste posté sur la date suivante n\'est pas refusé'
		);

		$this->assertEquals(0, $this->sales($eProducer, $eDistributionSecond)->count(), 'le geste refusé a créé une vente sur la date suivante');

		$this->assertTrue(
			$this->executePageAction('amap/index:doCreateSales', ['distribution' => 0] + $this->salesInput($eProducer, $eDistributionSecond)) instanceof \NotExistsAction,
			'une date que le producteur ne tient pas n\'est pas introuvable'
		);

	}

	/**
	 * Une autre date que celle du pli, dont les commandes ferment plus tard, est refusée pour ce
	 * qu'elle n'est pas : la date limite à venir ne l'ouvrirait pas une fois passée.
	 */
	public function testAnotherDateIsRefusedAsAnotherDateBeforeItsDeadline(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eProducer = $this->producer($eContract);
		[$eDistributionFirst, $eDistributionSecond] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		$this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '2',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '1'
		]);

		$this->assertTrue(\Clock::datetime() <= $this->orderEndAt($eDistributionSecond), 'les commandes de la date suivante sont déjà fermées, le cas ne se pose pas');

		$this->assertEquals(
			[\FailAction::class, 'Distribution::salesNext'],
			$this->executePage('amap/index:doCreateSales', $this->salesInput($eProducer, $eDistributionSecond)),
			'la date suivante est refusée pour sa date limite et non parce qu\'elle n\'est pas celle du pli'
		);

	}

	public function testTheEndOfOrdersIsAnnouncedToTheProducerThenToTheAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();
		$this->enableShop($eStructureAmap);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eProducer = $this->producer($eContract);
		$eProducerIdle = $this->link($this->structureSecond);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistribution['id'].'_'.$eProduct['id'] => '2'
		]);

		// Une vente annulée ne lui donne rien à livrer : elle ne lui vaut pas « Pas de commande »
		$this->updatePreparationStatus($this->shopSale(\structure\StructureLib::getById($eProducerIdle['producer']['id']), $eStructureAmap, $eDistribution), \selling\Sale::CANCELED);

		$orderEndAt = $this->orderEndAt($eDistribution);
		$emailLast = $this->emailLast();

		$this->notified([$eStructureAmap, $eProducer['producer'], $eProducerIdle['producer']], function() use($cDistribution, $eDistribution, $eStructureAmap, $eContract, $eProduct, $ePoint, $eProducer, $eProducerIdle, $orderEndAt, $emailLast) {

			$this->setClock($orderEndAt);
			$this->run($cDistribution);

			$this->assertEquals([0, 0, 0], $this->ended($eDistribution, $eProducer['producer'], $eStructureAmap, $eProducerIdle['producer']), 'la fin des commandes s\'annonce avant de fermer');

			$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('+1 minute')->format('Y-m-d H:i:s'));
			$this->run($cDistribution);

			$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'témoin : la vente de la date n\'est pas née');
			$this->assertEquals([1, 1, 1], $this->ended($eDistribution, $eProducer['producer'], $eStructureAmap, $eProducerIdle['producer']), 'le producteur, l\'AMAP et le producteur sans adhérent n\'apprennent pas chacun la fin des commandes');
			$this->assertEquals(\Clock::date(), $this->endEmailedAt($eDistribution), 'la date n\'est pas marquée annoncée');

			$emails = $this->emailsTo($emailLast);

			$this->assertEquals(1, $emails[$this->emailOf($eProducer['producer'])] ?? 0, 'le producteur ne reçoit pas un e-mail de fin des commandes');
			$this->assertEquals(1, $emails[$this->emailOf($eStructureAmap)] ?? 0, 'l\'AMAP ne reçoit pas un e-mail de fin des commandes');
			$this->assertEquals(0, $emails[$this->emailOf($eProducerIdle['producer'])] ?? 0, 'le producteur sans adhérent reçoit un e-mail de fin des commandes');

			// Chacun arrive sur la boutique sous son propre id : le producteur n'est pas membre de l'AMAP, dont l'écran lui
			// est refusé (`amap/DistributionPage`).
			$eDate = \shop\DateLib::getById($eDistribution['shopDate']);
			$links = $this->dateLinksTo($emailLast);

			$this->assertEquals([\Lime::getUrl().\shop\ShopUi::adminDateUrl($eProducer['producer'], $eDate)], $links[$this->emailOf($eProducer['producer'])] ?? [], 'l\'e-mail du producteur ne mène pas à la boutique sous son id');
			$this->assertEquals([\Lime::getUrl().\shop\ShopUi::adminDateUrl($eStructureAmap, $eDate)], $links[$this->emailOf($eStructureAmap)] ?? [], 'l\'e-mail de l\'AMAP ne mène pas à la boutique sous son id');

			$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('+2 hours')->format('Y-m-d H:i:s'));
			$this->run($cDistribution);

			$this->assertEquals($emails, $this->emailsTo($emailLast), 'le passage suivant écrit de nouveau');

			// Une commande posée avant la fermeture et servie après les premières ventes ajoute une vente
			// à la date : la fin des commandes, déjà annoncée, ne repart pas.
			$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('-1 hour')->format('Y-m-d H:i:s'));
			$this->engageGrid($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bastien'), $ePoint, [
				$eDistribution['id'].'_'.$eProduct['id'] => '1'
			]);

			$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('+3 hours')->format('Y-m-d H:i:s'));
			$this->run($cDistribution);

			$this->assertEquals(2, $this->sales($eProducer, $eDistribution)->count(), 'témoin : la vente de la commande servie après les premières n\'est pas née');
			$this->assertEquals($emails, $this->emailsTo($emailLast), 'une vente ajoutée après les premières annonce de nouveau la fin des commandes');

		});

	}

	/**
	 * Un producteur du partage sans terme sur la date, qui y a pourtant une vente, reçoit l'e-mail de
	 * fin des commandes avec l'AMAP, comme `shop\DateLib::end()` le lui envoyait : aucune naissance ne
	 * lui écrit, et l'annonce à l'AMAP était la seule voie qui lui restait.
	 */
	public function testAProducerWithoutTermKeepsItsEmailForItsSales(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();
		$this->enableShop($eStructureAmap);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eProducer = $this->producer($eContract);
		$eProducerIdle = $this->link($this->structureSecond);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistribution['id'].'_'.$eProduct['id'] => '2'
		]);

		$eStructureIdle = \structure\StructureLib::getById($eProducerIdle['producer']['id']);
		$this->updatePreparationStatus($this->shopSale($eStructureIdle, $eStructureAmap, $eDistribution), \selling\Sale::CONFIRMED);

		$orderEndAt = $this->orderEndAt($eDistribution);
		$emailLast = $this->emailLast();

		$this->notified([$eStructureAmap, $eProducer['producer'], $eProducerIdle['producer']], function() use($cDistribution, $eDistribution, $eStructureAmap, $eProducer, $eProducerIdle, $orderEndAt, $emailLast) {

			$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('+1 minute')->format('Y-m-d H:i:s'));
			$this->run($cDistribution);

			$this->assertEquals([1, 1, 1], $this->ended($eDistribution, $eProducer['producer'], $eStructureAmap, $eProducerIdle['producer']), 'le producteur, l\'AMAP et le producteur sans terme n\'apprennent pas chacun la fin des commandes');

			$emails = $this->emailsTo($emailLast);

			$this->assertEquals(1, $emails[$this->emailOf($eProducerIdle['producer'])] ?? 0, 'le producteur sans terme qui a une vente sur la date ne reçoit pas un e-mail de fin des commandes');
			$this->assertEquals(1, $emails[$this->emailOf($eProducer['producer'])] ?? 0, 'le producteur engagé ne reçoit pas un seul e-mail de fin des commandes');
			$this->assertEquals(1, $emails[$this->emailOf($eStructureAmap)] ?? 0, 'l\'AMAP ne reçoit pas un seul e-mail de fin des commandes');

			// Chaque producteur a une vente et l'AMAP en compte deux : l'objet de l'e-mail, qui porte le
			// nombre de ventes, est le même chez les deux producteurs et diffère de celui de l'AMAP.
			$subjects = $this->subjectsTo($emailLast);

			$this->assertEquals($subjects[$this->emailOf($eProducer['producer'])], $subjects[$this->emailOf($eProducerIdle['producer'])], 'l\'e-mail du producteur sans terme ne compte pas ses seules ventes');
			$this->assertDiffer($subjects[$this->emailOf($eStructureAmap)], $subjects[$this->emailOf($eProducerIdle['producer'])], 'l\'e-mail du producteur sans terme compte toutes les ventes de la date');

		});

	}

	/**
	 * Au début de la veille, le bureau d'une AMAP sans boutique en ligne reçoit le récapitulatif des
	 * ventes de la distribution à la place de l'e-mail de fin des commandes, une fois, sans
	 * notification ni lien vers la boutique. Le producteur engagé apprend la fin à la naissance de sa
	 * vente, comme avec la boutique.
	 */
	public function testAnAmapWithoutShopReceivesTheEveSummary(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->assertFalse($eStructureAmap->conf(Configuration::class)->hasFeature('shop'), 'témoin : le décor allume la boutique en ligne');

		// Une vente née trois jours avant la livraison, avant la veille : l'annonce attend la veille.
		$this->tune($eContract, ['saleDelay' => 3]);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$eveAt = new \DateTimeImmutable($this->getDeliveryDate($eDistribution))->modify('-1 day')->format('Y-m-d H:i:s');
		$emailLast = $this->emailLast();

		$this->notified([$eStructureAmap, $eProducer['producer']], function() use($cDistribution, $eDistribution, $eStructureAmap, $eProducer, $eveAt, $emailLast) {

			$this->setClock(new \DateTimeImmutable($eveAt)->modify('-1 minute')->format('Y-m-d H:i:s'));
			$this->run($cDistribution);

			$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'témoin : la vente de la date n\'est pas née');
			$this->assertEquals(NULL, $this->endEmailedAt($eDistribution), 'la date s\'annonce avant la veille');
			$this->assertEquals(0, $this->emailsTo($emailLast)[$this->emailOf($eStructureAmap)] ?? 0, 'le bureau reçoit un e-mail avant la veille');

			$this->setClock(new \DateTimeImmutable($eveAt)->modify('+1 minute')->format('Y-m-d H:i:s'));
			$this->run($cDistribution);

			$this->assertEquals(\Clock::date(), $this->endEmailedAt($eDistribution), 'la date n\'est pas marquée annoncée la veille');
			$this->assertEquals([1, 0], $this->ended($eDistribution, $eProducer['producer'], $eStructureAmap), 'le producteur n\'apprend pas la fin, ou l\'AMAP l\'apprend sans boutique');

			$emails = $this->emailsTo($emailLast);

			$this->assertEquals(1, $emails[$this->emailOf($eStructureAmap)] ?? 0, 'le bureau ne reçoit pas un seul récapitulatif');
			$this->assertEquals([], $this->dateLinksTo($emailLast)[$this->emailOf($eStructureAmap)] ?? [], 'le récapitulatif mène à la boutique');

			$this->setClock(new \DateTimeImmutable($eveAt)->modify('+2 hours')->format('Y-m-d H:i:s'));
			$this->run($cDistribution);

			$this->assertEquals($emails, $this->emailsTo($emailLast), 'le passage suivant écrit de nouveau');

		});

	}

	/**
	 * Une vente qui nait après le début de la veille retarde le récapitulatif jusqu'à sa naissance :
	 * envoyé la veille, il ne la compterait pas.
	 */
	public function testAnAmapWithoutShopWaitsForTheLastSale(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		// Une vente née le jour même de la livraison, après le début de la veille.
		$this->tune($eContract, ['saleDelay' => 0]);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$deliveryAt = $this->getDeliveryDate($eDistribution).' 00:00:00';
		$emailLast = $this->emailLast();

		$this->notified([$eStructureAmap, $eProducer['producer']], function() use($cDistribution, $eDistribution, $eStructureAmap, $eProducer, $deliveryAt, $emailLast) {

			$this->setClock(new \DateTimeImmutable($deliveryAt)->modify('-1 day +1 minute')->format('Y-m-d H:i:s'));
			$this->run($cDistribution);

			$this->assertEquals(NULL, $this->endEmailedAt($eDistribution), 'la date s\'annonce la veille, avant la naissance de sa vente');

			$this->setClock(new \DateTimeImmutable($deliveryAt)->modify('+1 minute')->format('Y-m-d H:i:s'));
			$this->run($cDistribution);

			$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'témoin : la vente de la date n\'est pas née');
			$this->assertEquals(\Clock::date(), $this->endEmailedAt($eDistribution), 'la date n\'est pas annoncée à la naissance de sa vente');
			$this->assertEquals(1, $this->emailsTo($emailLast)[$this->emailOf($eStructureAmap)] ?? 0, 'le bureau ne reçoit pas un seul récapitulatif');

		});

	}

	/** Une distribution sans vente n'envoie pas de récapitulatif au bureau d'une AMAP sans boutique en ligne. */
	public function testAnAmapWithoutShopReceivesNoEveSummaryWithoutSale(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, , , , $cDistribution] = $this->scene();

		$eDistribution = $this->nth($cDistribution, 0);

		$eveAt = new \DateTimeImmutable($this->getDeliveryDate($eDistribution))->modify('-1 day')->format('Y-m-d H:i:s');
		$emailLast = $this->emailLast();

		$this->notified([$eStructureAmap], function() use($cDistribution, $eDistribution, $eStructureAmap, $eveAt, $emailLast) {

			$this->setClock(new \DateTimeImmutable($eveAt)->modify('+1 minute')->format('Y-m-d H:i:s'));
			$this->run($cDistribution);

			$this->assertEquals(\Clock::date(), $this->endEmailedAt($eDistribution), 'témoin : la date n\'est pas marquée annoncée la veille');
			$this->assertEquals(0, $this->emailsTo($emailLast)[$this->emailOf($eStructureAmap)] ?? 0, 'le bureau reçoit un récapitulatif sans vente');

		});

	}

	/**
	 * Une vente de la boutique de l'AMAP, à la date de la distribution, qu'aucune souscription ne porte :
	 * celle d'un producteur du partage qui vend sur la date sans contrat qui l'y engage.
	 */
	private function shopSale(\structure\Structure $eStructure, \structure\Structure $eStructureAmap, Distribution $eDistribution): \selling\Sale {

		$eSale = new \selling\Sale([
			'structure' => $eStructure,
			'profile' => \selling\Sale::SALE,
			'customer' => $this->customer($eStructure, 'Camille'),
			'type' => \selling\Customer::PRIVATE,
			'taxes' => \selling\Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => \selling\Sale::NORMAL,
			'preparationStatus' => \selling\Sale::DRAFT,
			'deliveredAt' => $this->getDeliveryDate($eDistribution),
			'shop' => $this->shop($eStructureAmap),
			'shopDate' => $eDistribution['shopDate'],
			'shopShared' => TRUE
		]);

		$this->inStructure($eStructure, fn() => \selling\SaleLib::create($eSale));

		return $eSale;

	}

	/**
	 * Un contrat en commande par date qui ferme après l'AMAP retient l'annonce à l'AMAP jusqu'à sa
	 * fermeture, même sans aucune commande : sans terme sur la date, la fin des commandes partirait à la
	 * fermeture de l'AMAP alors que ses adhérents commandent encore.
	 */
	public function testAContractWithoutOrdersHoldsTheAnnouncementUntilItCloses(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene();
		$this->enableShop($eStructureAmap);
		$this->orderByDate($eStructureAmap, $eContract);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);
		$deliveryDate = $this->getDeliveryDate($eDistribution);

		// Écriture directe de la fermeture de la date, que le calendrier de l'AMAP poserait sur toutes
		// ses dates : seule celle-ci doit fermer trois jours avant, pour qu'un délai de 1 jour ferme après.
		\shop\Date::model()->update($eDistribution['shopDate'], ['orderEndAt' => $this->shift($deliveryDate, -3).' 12:00:00']);
		$this->tune($eContract, ['orderDelay' => 1]);

		$this->notified([$eStructureAmap, $eProducer['producer']], function() use($cDistribution, $eDistribution, $eStructureAmap, $deliveryDate) {

			$this->setClock($this->shift($deliveryDate, -3).' 12:01:00');
			$this->run($cDistribution);

			$this->assertEquals([0], $this->ended($eDistribution, $eStructureAmap), 'l\'AMAP apprend la fin des commandes avant la fermeture du contrat');
			$this->assertEquals(NULL, $this->endEmailedAt($eDistribution), 'la date est marquée annoncée avant la fermeture du contrat');

			$this->setClock($this->shift($deliveryDate, -1).' 12:01:00');
			$this->run($cDistribution);

			$this->assertEquals([1], $this->ended($eDistribution, $eStructureAmap), 'l\'AMAP n\'apprend pas la fin des commandes à la fermeture du contrat');

		});

	}

	public function testAProducerRefusedForItsRateLearnsTheEndAtItsSales(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();
		$this->enableShop($eStructureAmap);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);
		$eStructureProducer = \structure\StructureLib::getById($eProducer['producer']['id']);

		$this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistribution['id'].'_'.$eProduct['id'] => '2'
		]);

		$orderEndAt = $this->orderEndAt($eDistribution);
		$emailLast = $this->emailLast();

		// `conf()` rend l'instance partagée du processus : elle se remet en place pour les cas suivants
		$hasVat = $this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat']);
		$this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat'] = TRUE);

		try {

			$this->notified([$eStructureAmap, $eProducer['producer']], function() use($cDistribution, $eDistribution, $eStructureAmap, $eStructureProducer, $eProducer, $eProduct, $orderEndAt, $emailLast) {

				// Le taux se pose sans `build()` : le formulaire du produit l'accepte, c'est la vente qui le refuse
				$this->inStructure($eProduct['structure'], fn() => \product\Product::model()->update($eProduct, ['vat' => \product\ProductSetting::VAT_UNKNOWN]));

				$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('+1 minute')->format('Y-m-d H:i:s'));
				$this->run($cDistribution);

				$this->assertEquals(0, $this->sales($eProducer, $eDistribution)->count(), 'témoin : la vente sans taux est née');
				$this->assertEquals([0, 1], $this->ended($eDistribution, $eProducer['producer'], $eStructureAmap), 'le producteur refusé apprend la fin des commandes avec l\'AMAP, ou l\'AMAP ne l\'apprend pas');

				$this->inStructure($eProduct['structure'], fn() => \product\Product::model()->update($eProduct, ['vat' => array_search(0.0, \product\ProductSetting::getVatRates($eStructureProducer), TRUE)]));

				$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('+1 hour')->format('Y-m-d H:i:s'));
				$this->run($cDistribution);

				$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'témoin : la vente au taux posé n\'est pas née');
				$this->assertEquals([1, 1], $this->ended($eDistribution, $eProducer['producer'], $eStructureAmap), 'le producteur n\'apprend pas la fin des commandes à la naissance de ses ventes');
				$this->assertEquals(1, $this->emailsTo($emailLast)[$this->emailOf($eProducer['producer'])] ?? 0, 'le producteur ne reçoit pas un seul e-mail de fin des commandes');

			});

		} finally {
			$this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat'] = $hasVat);
		}

	}

	/**
	 * Le producteur qui livre des paniers sur la date et y a un contrat en commande par date encore vide
	 * apprend la fin des commandes à la fermeture de ce contrat, pas à la naissance de ses paniers : la
	 * notification, l'événement de webhook et l'e-mail partent une fois, et l'e-mail ne compte que ses
	 * ventes. L'AMAP apprend la sienne au même passage, la dernière fermeture de la date.
	 */
	public function testAMixedProducerLearnsTheEndAtItsLastClosing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();
		$this->enableShop($eStructureAmap);

		$eProducer = $this->producer($eContract);
		$eProducerIdle = $this->link($this->structureSecond);
		$eDistribution = $this->nth($cDistribution, 0);
		$deliveryDate = $this->getDeliveryDate($eDistribution);

		$this->tune($eContract, ['absenceDelay' => 0]);
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$this->closeAt($eDistribution, $this->orderOther($eStructureAmap, $eContract, $cDistribution, $eProduct), 1);

		// Une vente d'un autre producteur sur la date : l'e-mail de l'AMAP en compte deux, celui du
		// producteur une seule.
		$eStructureIdle = \structure\StructureLib::getById($eProducerIdle['producer']['id']);
		$this->updatePreparationStatus($this->shopSale($eStructureIdle, $eStructureAmap, $eDistribution), \selling\Sale::CONFIRMED);

		if($this->subscribeWebhook($eProducer['producer']) === FALSE) {
			return;
		}

		$emailLast = $this->emailLast();

		$this->notified([$eStructureAmap, $eProducer['producer'], $eProducerIdle['producer']], function() use($cDistribution, $eDistribution, $eStructureAmap, $eProducer, $deliveryDate, $emailLast) {

			$this->at($this->shift($deliveryDate, -6));
			$this->run($cDistribution);

			$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'témoin : le panier n\'est pas né à son délai');
			$this->assertEquals([0, 0], $this->ended($eDistribution, $eProducer['producer'], $eStructureAmap), 'la fin des commandes s\'annonce à la naissance des paniers, contrat en commande par date encore ouvert');
			$this->assertEquals(0, $this->ordersClosedEvents($eDistribution, $eProducer['producer']), 'l\'événement de webhook part à la naissance des paniers');
			$this->assertEquals([], $this->emailsTo($emailLast), 'un e-mail de fin des commandes part à la naissance des paniers');
			$this->assertEquals(NULL, $this->holderEmailedAt($eProducer, $eDistribution), 'la désignation est marquée annoncée à la naissance des paniers');

			$this->setClock($this->shift($deliveryDate, -1).' 12:01:00');
			$this->run($cDistribution);

			$this->assertEquals([1, 1], $this->ended($eDistribution, $eProducer['producer'], $eStructureAmap), 'le producteur et l\'AMAP n\'apprennent pas la fin des commandes à la fermeture du contrat');
			$this->assertEquals(1, $this->ordersClosedEvents($eDistribution, $eProducer['producer']), 'l\'événement de webhook ne part pas une fois à la fermeture du contrat');
			$this->assertEquals(\Clock::datetime(), $this->holderEmailedAt($eProducer, $eDistribution), 'la désignation n\'est pas marquée à la fermeture du contrat');

			$emails = $this->emailsTo($emailLast);

			$this->assertEquals(1, $emails[$this->emailOf($eProducer['producer'])] ?? 0, 'le producteur ne reçoit pas un seul e-mail de fin des commandes');
			$this->assertEquals(1, $emails[$this->emailOf($eStructureAmap)] ?? 0, 'l\'AMAP ne reçoit pas un seul e-mail de fin des commandes');

			// L'objet porte le nombre de ventes : une structure vide passée à l'envoi ferait compter au
			// producteur les deux ventes de la date, comme à l'AMAP.
			$subjects = $this->subjectsTo($emailLast);

			$this->assertDiffer($subjects[$this->emailOf($eStructureAmap)], $subjects[$this->emailOf($eProducer['producer'])], 'l\'e-mail du producteur compte toutes les ventes de la date');

			$this->setClock($this->shift($deliveryDate, -1).' 14:00:00');
			$this->run($cDistribution);

			$this->assertEquals($emails, $this->emailsTo($emailLast), 'le passage suivant annonce de nouveau la fin des commandes');

		});

	}

	/**
	 * Deux contrats en commande par date du même producteur : celui où l'adhérent a commandé ferme à
	 * J-3 et fait naitre la vente, l'autre, vide, ferme à J-1. L'annonce attend le second.
	 */
	public function testTwoOrderContractsAnnounceAtTheLastOne(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();
		$this->enableShop($eStructureAmap);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);
		$deliveryDate = $this->getDeliveryDate($eDistribution);

		$this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistribution['id'].'_'.$eProduct['id'] => '2'
		]);

		$this->closeAt($eDistribution, $eContract, 3);
		$this->closeAt($eDistribution, $this->orderOther($eStructureAmap, $eContract, $cDistribution, $eProduct), 1);

		$emailLast = $this->emailLast();

		$this->notified([$eStructureAmap, $eProducer['producer']], function() use($cDistribution, $eDistribution, $eStructureAmap, $eProducer, $deliveryDate, $emailLast) {

			$this->setClock($this->shift($deliveryDate, -3).' 12:01:00');
			$this->run($cDistribution);

			$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'témoin : la vente du contrat fermé n\'est pas née');
			$this->assertEquals([0, 0], $this->ended($eDistribution, $eProducer['producer'], $eStructureAmap), 'la fin des commandes s\'annonce à la fermeture du premier contrat');

			$this->setClock($this->shift($deliveryDate, -1).' 12:01:00');
			$this->run($cDistribution);

			$this->assertEquals([1, 1], $this->ended($eDistribution, $eProducer['producer'], $eStructureAmap), 'la fin des commandes ne s\'annonce pas à la fermeture du dernier contrat');

			$emails = $this->emailsTo($emailLast);

			$this->assertEquals(1, $emails[$this->emailOf($eProducer['producer'])] ?? 0, 'le producteur ne reçoit pas un seul e-mail de fin des commandes');
			$this->assertEquals(1, $emails[$this->emailOf($eStructureAmap)] ?? 0, 'l\'AMAP ne reçoit pas un seul e-mail de fin des commandes');

		});

	}

	/**
	 * Un producteur sans terme sur la date, dont un contrat en commande par date la couvre, apprend la
	 * fin des commandes à la fermeture de ce contrat, par sa propre annonce et non par celle de l'AMAP :
	 * sa vente de boutique lui vaut un seul e-mail, qui ne compte qu'elle. Retiré du partage, il ne
	 * reçoit rien.
	 */
	public function testAProducerWithoutTermLearnsTheEndAtItsClosing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene();
		$this->enableShop($eStructureAmap);
		$this->orderByDate($eStructureAmap, $eContract);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);
		$deliveryDate = $this->getDeliveryDate($eDistribution);

		$this->closeAt($eDistribution, $eContract, 1);

		$eStructureProducer = \structure\StructureLib::getById($eProducer['producer']['id']);
		$this->updatePreparationStatus($this->shopSale($eStructureProducer, $eStructureAmap, $eDistribution), \selling\Sale::CONFIRMED);

		$emailLast = $this->emailLast();

		$this->notified([$eStructureAmap, $eProducer['producer']], function() use($cDistribution, $eDistribution, $eStructureAmap, $eProducer, $deliveryDate, $emailLast) {

			$this->setClock($this->shift($deliveryDate, -3).' 12:01:00');
			$this->run($cDistribution);

			$this->assertEquals([0], $this->ended($eDistribution, $eProducer['producer']), 'le producteur sans terme apprend la fin des commandes avant la fermeture de son contrat');

			$this->setClock($this->shift($deliveryDate, -1).' 12:01:00');
			$this->run($cDistribution);

			$this->assertEquals([1, 1], $this->ended($eDistribution, $eProducer['producer'], $eStructureAmap), 'le producteur sans terme et l\'AMAP n\'apprennent pas la fin des commandes à la fermeture du contrat');
			$this->assertEquals(\Clock::datetime(), $this->holderEmailedAt($eProducer, $eDistribution), 'le producteur sans terme apprend la fin des commandes par l\'annonce de l\'AMAP');

			$emails = $this->emailsTo($emailLast);

			$this->assertEquals(1, $emails[$this->emailOf($eProducer['producer'])] ?? 0, 'le producteur sans terme ne reçoit pas un seul e-mail de fin des commandes');

		});

	}

	/**
	 * Un producteur retiré du partage de la boutique n'apprend rien à la fermeture de son contrat, et
	 * sa désignation reste sans marque : seule l'AMAP l'apprend.
	 */
	public function testAProducerRemovedFromTheShareLearnsNothingAtItsClosing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene();
		$this->enableShop($eStructureAmap);
		$this->orderByDate($eStructureAmap, $eContract);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);
		$deliveryDate = $this->getDeliveryDate($eDistribution);

		$this->closeAt($eDistribution, $eContract, 1);

		\shop\ShopLib::leaveShared($this->shop($eStructureAmap), $eProducer['producer']);

		$this->notified([$eStructureAmap, $eProducer['producer']], function() use($cDistribution, $eDistribution, $eStructureAmap, $eProducer, $deliveryDate) {

			$this->setClock($this->shift($deliveryDate, -1).' 12:01:00');
			$this->run($cDistribution);

			$this->assertEquals([0, 1], $this->ended($eDistribution, $eProducer['producer'], $eStructureAmap), 'le producteur retiré du partage apprend la fin des commandes, ou l\'AMAP ne l\'apprend pas');
			$this->assertEquals(NULL, $this->holderEmailedAt($eProducer, $eDistribution), 'la désignation du producteur retiré du partage est marquée');

		});

	}

	/**
	 * Un produit sans taux est sauté quand l'autre nait : la naissance de la date est faite, et le tour
	 * refusé au passage de la fermeture, sur le seul produit sauté, ne retient pas l'annonce.
	 */
	public function testARefusalAfterABirthDoesNotHoldTheAnnouncement(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);
		$deliveryDate = $this->getDeliveryDate($eDistribution);
		$eStructureProducer = \structure\StructureLib::getById($eProducer['producer']['id']);

		$eProductSecond = $this->formula($eContract, 5.0);

		$this->tune($eContract, ['absenceDelay' => 0]);
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bastien'), $eProductSecond, $ePoint, $cDistribution);

		$this->closeAt($eDistribution, $this->orderOther($eStructureAmap, $eContract, $cDistribution, $eProduct), 1);

		$hasVat = $this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat']);
		$this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat'] = TRUE);

		try {

			$this->notified([$eStructureAmap, $eProducer['producer']], function() use($cDistribution, $eDistribution, $eStructureProducer, $eProducer, $eProductSecond, $deliveryDate) {

				// Le taux se pose sans `build()` : le formulaire du produit l'accepte, c'est la vente qui le refuse
				$this->inStructure($eProductSecond['structure'], fn() => \product\Product::model()->update($eProductSecond, ['vat' => \product\ProductSetting::VAT_UNKNOWN]));

				$this->at($this->shift($deliveryDate, -6));
				$this->run($cDistribution);

				$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'témoin : seul le panier au taux connu nait');

				// Le régime de TVA posé sur la configuration ne survit pas au passage précédent (mesuré : sans
				// lui, le produit sans taux nait à J-1) : il est reposé pour que la naissance soit refusée.
				$this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat'] = TRUE);

				$this->setClock($this->shift($deliveryDate, -1).' 12:01:00');
				$this->run($cDistribution);

				$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'témoin : le panier sans taux nait à la fermeture');
				$this->assertEquals([1], $this->ended($eDistribution, $eProducer['producer']), 'un refus après la naissance retient la fin des commandes');

			});

		} finally {
			$this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat'] = $hasVat);
		}

	}

	/**
	 * Une désignation reportée garde son contrat sur la date (`DistributionHolder::getInContractSql()`)
	 * sans y livrer : son producteur apprend la fin avec l'AMAP, pas par la marque de sa désignation.
	 */
	public function testAPostponedHolderIsNotAnnouncedByItsMark(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene();
		$this->enableShop($eStructureAmap);
		$this->orderByDate($eStructureAmap, $eContract);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);
		$deliveryDate = $this->getDeliveryDate($eDistribution);

		$this->closeAt($eDistribution, $eContract, 1);

		// Le report s'écrit sans `postpone()`, qui demande une date d'accueil et des adhérents à
		// prévenir : seul l'état de la désignation compte ici.
		DistributionHolder::model()
			->whereDistribution($eDistribution)
			->whereProducer($eProducer)
			->update(['status' => DistributionHolder::POSTPONED]);

		$this->notified([$eStructureAmap, $eProducer['producer']], function() use($cDistribution, $eDistribution, $eStructureAmap, $eProducer, $deliveryDate) {

			$this->setClock($this->shift($deliveryDate, -1).' 12:01:00');
			$this->run($cDistribution);

			$this->assertEquals([1, 1], $this->ended($eDistribution, $eProducer['producer'], $eStructureAmap), 'le producteur reporté ou l\'AMAP n\'apprennent pas la fin des commandes');
			$this->assertEquals(NULL, $this->holderEmailedAt($eProducer, $eDistribution), 'la désignation reportée est marquée annoncée');

		});

	}

	public function testTheOrderEndEmailIsReservedOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, , , $cDistribution] = $this->scene();

		$eDistributionHolder = DistributionHolder::model()
			->select(['id'])
			->whereDistribution($this->nth($cDistribution, 0))
			->whereProducer($this->producer($eContract))
			->get();

		$this->setClock($this->day(1).' 12:00:00');
		$first = DistributionHolderLib::reserveOrderEndEmail(clone $eDistributionHolder);

		// Une seconde plus tard : à la même seconde, MySQL ne compterait pas la ligne réécrite à
		// l'identique, et la seconde réservation rendrait faux même sans lire la marque.
		$this->setClock($this->day(1).' 12:00:01');
		$second = DistributionHolderLib::reserveOrderEndEmail(clone $eDistributionHolder);

		$this->assertEquals([TRUE, FALSE], [$first, $second], 'deux réservations de la même annonce ne rendent pas un seul vrai');

	}

	/** Un second contrat du producteur, en commande par date et sans commande. */
	private function orderOther(\structure\Structure $eStructureAmap, Contract $eContract, \Collection $cDistribution, \product\Product $eProduct): Contract {

		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);

		$this->tune($eContractOther, ['profile' => Contract::ORDER_BY_DATE]);

		return $eContractOther;

	}

	/**
	 * La date fermée à J-3 midi, et le contrat `$days` jours avant la livraison, à la même heure.
	 * Écriture directe de la fermeture de la date, que le calendrier de l'AMAP poserait sur toutes ses
	 * dates : seule celle-ci doit fermer trois jours avant, pour qu'un délai de 1 jour ferme après.
	 */
	private function closeAt(Distribution $eDistribution, Contract $eContract, int $days): void {

		\shop\Date::model()->update($eDistribution['shopDate'], ['orderEndAt' => $this->shift($this->getDeliveryDate($eDistribution), -3).' 12:00:00']);
		$this->tune($eContract, ['orderDelay' => $days]);

	}

	private function holderEmailedAt(Producer $eProducer, Distribution $eDistribution): ?string {

		return DistributionHolder::model()
			->select('orderEndEmailedAt')
			->whereDistribution($eDistribution)
			->whereProducer($eProducer)
			->get()['orderEndEmailedAt'];

	}

	/**
	 * Un abonnement actif à tous les types de la boutique pour cette structure, porté par une clé
	 * personnelle. Insertions directes, comme dans `shop/DateWebhook` : `WebhookLib::issue()` ferait
	 * partir un défi, et rien de ce que le cas mesure n'en dépend.
	 */
	private function subscribeWebhook(\structure\Structure $eStructure): bool {

		$eClient = \api\ClientLib::getPersonalClient();

		if($this->assertDecorPresent($eClient->notEmpty(), 'le client des clés personnelles existe') === FALSE) {
			return FALSE;
		}

		$eUser = \user\UserLib::getById($this->userProducer, \user\User::getSelection());

		$eAccessToken = new \api\AccessToken([
			'tokenId' => str_pad(bin2hex(random_bytes(16)), 128, '0'),
			'name' => 'zzTest clé',
			'client' => $eClient,
			'user' => $eUser,
			'reference' => $eStructure['id'],
			'scopes' => \api\ApiSetting::PERSONAL_SCOPE_NAMES,
			'expiryDateTime' => '2036-01-01 00:00:00',
			'revoked' => FALSE,
		]);

		\api\AccessToken::model()->insert($eAccessToken);

		$eWebhook = new \api\Webhook([
			'reference' => $eStructure['id'],
			'token' => $eAccessToken,
			'url' => 'https://93.184.215.14/hook',
			'version' => \api\ApiSetting::getVersionLatest(),
			'types' => array_keys(\shop\ApiObserverLib::getWebhookTypes()),
			'secret' => 'chiffre-de-test',
			'status' => \api\Webhook::ACTIVE,
			'statusAt' => \Clock::datetime(),
			'createdBy' => $eUser,
		]);

		\api\Webhook::model()->insert($eWebhook);

		return TRUE;

	}

	/** Les événements de webhook de fin des commandes de la date pour cette structure. */
	private function ordersClosedEvents(Distribution $eDistribution, \structure\Structure $eStructure): int {

		return \api\WebhookEvent::model()
			->whereReference($eStructure['id'])
			->whereType(\shop\ApiObserverLib::WEBHOOK_DATE_ORDERS_CLOSED)
			->whereElement($eDistribution['shopDate']['id'])
			->count();

	}

	/**
	 * Le cas joué avec les notifications ouvertes à toute structure, la production ne les servant
	 * qu'aux structures abonnées, que le décor n'a pas.
	 *
	 * En dev, un e-mail ne s'enregistre que si son adresse est dans `MailSetting::$devSendOnly`, puis il
	 * part chez le fournisseur. Les adresses des structures du cas y sont mises, et les requêtes HTTP
	 * sont fermées (`CurlLib::setLocked()`), comme dans `selling/CustomerDocumentEmail` : l'e-mail
	 * s'enregistre, le fournisseur n'est jamais appelé, et le refus que l'envoi signale alors est tu, quand celui de
	 * la tâche échoue.
	 */
	private function notified(array $structures, \Closure $case): void {

		$enabled = \notification\NotificationSetting::$enabled;
		$pilotage = \notification\NotificationSetting::$pilotage;
		$devSendOnly = \mail\MailSetting::$devSendOnly;

		\notification\NotificationSetting::$enabled = fn(\structure\Structure $eStructure): bool => TRUE;
		\notification\NotificationSetting::$pilotage = fn(\structure\Structure $eStructure): bool => TRUE;
		\mail\MailSetting::$devSendOnly = array_map(fn(\structure\Structure $eStructure) => $this->emailOf($eStructure), $structures);
		\util\CurlLib::setLocked(TRUE);

		$errors = [];

		set_error_handler(function(int $code, string $message) use(&$errors): bool {
			$errors[] = $message;
			return TRUE;
		});

		try {
			$case();
			$this->assertEquals([], array_values(array_filter($errors, fn(string $error) => str_starts_with($error, 'Ventes d\'AMAP'))), 'la tâche refuse une vente du cas');
		} finally {
			restore_error_handler();
			\util\CurlLib::setLocked(FALSE);
			\notification\NotificationSetting::$enabled = $enabled;
			\notification\NotificationSetting::$pilotage = $pilotage;
			\mail\MailSetting::$devSendOnly = $devSendOnly;
		}

	}

	/**
	 * Les notifications de fin des commandes de la date mises en file pour chaque structure passée, dans
	 * leur ordre. La file n'en garde qu'une par structure et par date (`QueueLib::push()`) : les
	 * envois en double se comptent par les e-mails.
	 */
	private function ended(Distribution $eDistribution, \structure\Structure ...$structures): array {

		return array_map(fn(\structure\Structure $eStructure) => \queue\Task::model()
			->whereReference($eStructure['id'])
			->whereAction(\notification\NotificationLib::getAction(\shop\NotificationLib::DATE_END))
			->whereElement($eDistribution['shopDate']['id'])
			->count(), $structures);

	}

	private function endEmailedAt(Distribution $eDistribution): ?string {

		return \shop\Date::model()
			->select('orderEndEmailedAt')
			->whereId($eDistribution['shopDate'])
			->get()['orderEndEmailedAt'];

	}

	private function emailLast(): int {
		return (int)\mail\Email::model()->select(['id' => new \Sql('MAX(id)', 'int')])->get()['id'];
	}

	/**
	 * L'objet des e-mails enregistrés depuis `$emailLast`, par adresse.
	 *
	 * @return array<string, string>
	 */
	private function subjectsTo(int $emailLast): array {

		return \mail\Email::model()
			->select(['to', 'subject'])
			->where('id', '>', $emailLast)
			->getCollection()
			->getColumn('subject', 'to');

	}

	/**
	 * Les liens vers l'écran d'une date de boutique que portent les e-mails enregistrés depuis `$emailLast`, par
	 * adresse. Le lien est le contrat de l'e-mail : il décide de l'écran où arrive le destinataire.
	 *
	 * @return array<string, string[]>
	 */
	private function dateLinksTo(int $emailLast): array {

		$links = [];

		$cEmail = \mail\Email::model()
			->select(['to', 'html'])
			->where('id', '>', $emailLast)
			->getCollection();

		foreach($cEmail as $eEmail) {
			preg_match_all('#https?://[^"\s]+/ferme/[0-9]+/boutique/[0-9]+\?date=[0-9]+#', $eEmail['html'], $matches);
			$links[$eEmail['to']] = array_values(array_unique($matches[0]));
		}

		return $links;

	}

	/**
	 * Les e-mails enregistrés depuis `$emailLast`, comptés par adresse.
	 *
	 * @return array<string, int>
	 */
	private function emailsTo(int $emailLast): array {

		return array_count_values(\mail\Email::model()
			->select('to')
			->where('id', '>', $emailLast)
			->getColumn('to'));

	}

	/**
	 * L'adresse où une structure reçoit l'e-mail de fin des commandes, celle de `shop\DateLib::end()` :
	 * celle de sa boutique pour l'AMAP, son adresse légale pour un producteur, écrite en minuscules
	 * comme l'envoi l'enregistre.
	 */
	private function emailOf(\structure\Structure $eStructure): string {

		$eStructure = \structure\StructureLib::getById($eStructure['id']);

		$email = $eStructure->isAmap() ? ($this->shop($eStructure)['email'] ?? $eStructure['legalEmail']) : $eStructure['legalEmail'];

		return mb_strtolower($email);

	}

	/**
	 * Le cron sur les dates de la scène : les candidates de `getForSales()` qu'elle a posées, servies
	 * sans membre connecté comme le cron. Le producteur se reconnecte ensuite, les gestes du décor qui
	 * suivent étant les siens.
	 */
	protected function run(\Collection $cDistribution): void {

		$cDistributionDue = DistributionLib::getForSales()->find(fn(Distribution $eDistribution) => $cDistribution->offsetExists($eDistribution['id']));

		// Le cron part d'un processus neuf, donc d'un cache de `ShareLib::match()` vide. Le
		// lanceur, lui, garde ce cache statique d'une méthode à l'autre alors qu'il annule leurs
		// transactions : un retrait du partage annulé y resterait lu « hors du partage ».
		\shop\ShareLib::clearCache(\shop\ShopLib::getByAmap($cDistribution->first()['amap']));

		\user\ConnectionLib::setOnline(new \user\User());

		try {
			SaleLib::createDueByDistributions($cDistributionDue);
		} finally {
			$this->connect($this->userProducer);
		}

	}

	/** L'horloge posée à 1 h ce jour-là, un des passages du cron. */
	protected function at(string $date): void {
		$this->setClock($date.' 01:00:00');
	}

	/** Le jour d'ouverture des commandes d'une date, décalé de `$days` jours. */
	protected function opening(Distribution $eDistribution, int $days): string {

		$orderStartAt = \shop\Date::model()
			->select('orderStartAt')
			->whereId($eDistribution['shopDate'])
			->get()['orderStartAt'];

		return $this->shift(substr($orderStartAt, 0, 10), $days);

	}

	protected function shift(string $date, int $days): string {
		return new \DateTimeImmutable($date)->modify(($days >= 0 ? '+' : '').$days.' days')->format('Y-m-d');
	}

	/** La fermeture des commandes d'une date, lue en base. */
	protected function orderEndAt(Distribution $eDistribution): string {

		return \shop\Date::model()
			->select('orderEndAt')
			->whereId($eDistribution['shopDate'])
			->get()['orderEndAt'];

	}

	/** Le pli préparé comme `page/index.p.php` le prépare, à l'heure de l'horloge. */
	protected function deck(Producer $eProducer, Distribution $eDistribution): string {

		$cDistributionDeck = new \Collection([$eDistribution['id'] => $eDistribution]);

		SaleLib::fillSales($eProducer, $eDistribution);

		DistributionHolderLib::fillDistributions($eProducer['amap'], $cDistributionDeck);
		DistributionHolderLib::fillSalesOpen($eProducer, $cDistributionDeck);
		DistributionContentLib::fillByProducer($eProducer, $cDistributionDeck);
		DistributionLib::fillWithYear($cDistributionDeck);

		DistributionLib::fillPoints(new \Collection([$eDistribution]));

		return new DistributionUi()->getHeldDeck($eProducer, $eDistribution);

	}

	/** Ce que le panneau de création des ventes poste. */
	protected function salesInput(Producer $eProducer, Distribution $eDistribution): array {

		return [
			'id' => $eProducer['producer']['id'],
			'producer' => $eProducer['id'],
			'distribution' => $eDistribution['id']
		];

	}

	/** Les ventes de cette date chez ce producteur, annulées comprises. */
	protected function sales(Producer $eProducer, Distribution $eDistribution): \Collection {

		return \selling\Sale::model()
			->select(['id', 'customer', 'preparationStatus'])
			->whereStructure($eProducer['producer'])
			->whereShopDate($eDistribution['shopDate'])
			->getCollection();

	}

	/** Les lignes de vente de cette date. */
	protected function items(Distribution $eDistribution): \Collection {

		return \selling\Item::model()
			->select(['id', 'sale', 'subscription'])
			->whereShopDate($eDistribution['shopDate'])
			->getCollection();

	}

}
?>
