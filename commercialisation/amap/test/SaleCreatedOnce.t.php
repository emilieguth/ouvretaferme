<?php
namespace amap;

/**
 * Une vente de distribution n'est créée qu'une fois (lot bugfix vente-amap-supprimee-recreee).
 *
 * Le producteur qui supprime ou annule, dans ses ventes, une vente que la passe des ventes a créée
 * pour une date ne la voit pas revenir au passage suivant : la vente lui appartient, il en fait ce
 * qu'il veut, et l'AMAP ne la recrée pas (décision du 2026-11-24 : « une vente n'est créée
 * qu'une seule fois, si elle est supprimée tant pis pour le producteur »).
 *
 * La trace est la marque de la ligne d'engagement (`SubscriptionDistribution::saleCreatedAt`), posée
 * quand son panier entre dans une vente de la date qui la sert. Ce qui s'y prouve :
 * 1. une vente supprimée par `\selling\SaleLib::delete()` ne revient pas au passage suivant ;
 * 2. une vente annulée par le producteur ne revient pas non plus, et la date ne porte que l'annulée ;
 * 3. une souscription neuve est servie sur une date déjà servie pour les autres ;
 * 4. un changement de formule laisse la date suivante servie une fois, à la nouvelle formule ;
 * 5. une absence reportée sur une date sans vente y est servie une fois, avec le panier de la date ;
 * 6. une absence reportée dans une vente qui existe marque la ligne, et la vente supprimée ne revient pas ;
 * 7. l'absence levée (`keep()`) rend la date retrouvée à la passe des ventes, faute d'y avoir une vente ;
 * 8. le report que l'annulation de sa date d'accueil fait suivre est servi sur la suivante sans
 *    vente, et marqué quand il entre dans une vente qui existe ;
 * 9. ni la souscription sautée pour sa TVA ni l'adhérent dont la vente refuse une ligne ne sont marqués,
 *    et une commande par date dont un seul produit est sauté est marquée avec les autres ;
 * 10. la date d'une commande par date dont la vente est annulée ou supprimée reste fermée à la grille,
 *     sans s'y dire en préparation (`CLOSED_UNSERVED`) ;
 *
 * La date rétablie par `DistributionLib::restoreCollection()` est éprouvée par
 * `SaleDueTest::testACanceledDateIsSkippedThenServedOnceRestored()`, le rattrapage d'une date manquée
 * par `SaleDueTest::testADateIsServedFromItsDelayUntilItsDelivery()`.
 *
 * Le cron se joue par `createDueByDistributions()` sur les dates candidates de la scène, comme dans
 * `SaleDue`, et pour la même raison : `createDue()` parcourt toutes les AMAP de la base de dev. Les
 * dates suivantes se servent par le geste du producteur (`SaleLib::createByDistribution()`), qui lit
 * les mêmes lignes à servir sans dépendre de l'horloge.
 *
 * La reprise qui marque les lignes servies d'avant la colonne (`amap/configure/saleCreatedInit`) s'éprouve
 * dans `SaleCreatedInit.t.php`, qui reste privé avec le script.
 *
 * Décor : `SaleCreatedFixtureTest`, contrat ouvert à 3 jours.
 *
 * Lancement : dev/test package=amap file=SaleCreatedOnce
 */
class SaleCreatedOnceTest extends SaleCreatedFixtureTest {

	public function testADeletedSaleIsNotCreatedAgain(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eDistribution, $cDistribution] = $this->served();

		$eSale = $this->sales($eProducer, $eDistribution)->first();

		$this->assertTrue($eSale !== NULL, 'témoin : la vente due n\'est pas née au premier passage');

		$this->inStructure($eProducer['producer'], fn() => \selling\SaleLib::delete($this->read($eSale)));

		$this->assertEquals(0, $this->sales($eProducer, $eDistribution)->count(), 'témoin : la vente n\'est pas supprimée');

		$this->run($cDistribution);

		$this->assertEquals(0, $this->sales($eProducer, $eDistribution)->count(), 'la vente supprimée par le producteur est recréée au passage suivant');

	}

	public function testACanceledSaleIsNotCreatedAgain(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eDistribution, $cDistribution] = $this->served();

		$eSale = $this->sales($eProducer, $eDistribution)->first();

		$this->assertTrue($eSale !== NULL, 'témoin : la vente due n\'est pas née au premier passage');

		$this->updatePreparationStatus($eSale, \selling\Sale::CANCELED);

		$this->run($cDistribution);

		$cSale = $this->sales($eProducer, $eDistribution);

		$this->assertEquals(
			[[$eSale['id'], \selling\Sale::CANCELED]],
			$cSale->makeArray(fn(\selling\Sale $eSaleRead) => [$eSaleRead['id'], $eSaleRead['preparationStatus']]),
			'la vente annulée par le producteur est recréée à côté au passage suivant'
		);

	}

	public function testANewSubscriptionIsServedOnAServedDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eDistribution, $cDistribution, , $eStructureAmap, $eContract, $eProduct, $ePoint] = $this->served();

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Lou'), $eProduct, $ePoint, $cDistribution);

		$this->run($cDistribution);

		$this->assertEquals(2, $this->sales($eProducer, $eDistribution)->count(), 'la souscription signée après le premier passage n\'est pas servie sur la date');

	}

	public function testAFormulaChangeServesTheNextDateOnceWithTheNewFormula(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eDistribution, $cDistribution, $eSubscription, , $eContract] = $this->served();

		$eDistributionNext = $this->nth($cDistribution, 1);
		$eProductOther = $this->formula($eContract, 7.2);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doUpdateProduct', [
			'id' => $eSubscription['id'],
			'product' => $eProductOther['id'],
			'number' => '2'
		]), 'témoin : le changement de formule est refusé');

		$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'le changement de formule recrée la vente de la date déjà servie');

		$this->serve($eProducer, $eDistributionNext);

		$this->assertEquals([[$eProductOther['id'], 2.0]], $this->itemsOn($eDistributionNext), 'la date suivante n\'est pas servie à la nouvelle formule');

	}

	public function testAnAbsenceIsServedOnceOnItsHostDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, , $cDistribution, $eSubscription] = $this->served();

		[$eDistributionLeft, $eDistributionHost] = [$this->nth($cDistribution, 1), $this->nth($cDistribution, 2)];

		$this->absent($eSubscription, $eDistributionLeft, $eDistributionHost);

		$this->assertEquals(NULL, $this->lineOn($eSubscription, $eDistributionLeft)['saleCreatedAt'], 'le report vers une date sans vente est marqué servi');

		$this->serve($eProducer, $eDistributionHost);

		$this->assertEquals(2.0, $this->numberOn($eDistributionHost), 'la date d\'accueil ne sert pas le panier de la date et le report');

		$this->inStructure($eProducer['producer'], fn() => \selling\SaleLib::delete($this->read($this->sales($eProducer, $eDistributionHost)->first())));

		$this->assertFalse($this->serve($eProducer, $eDistributionHost), 'la vente supprimée de la date d\'accueil est recréée');

	}

	public function testAnAbsenceIntoAnExistingSaleIsMarked(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, , $cDistribution, $eSubscription] = $this->served();

		[$eDistributionLeft, $eDistributionHost] = [$this->nth($cDistribution, 1), $this->nth($cDistribution, 2)];

		$this->serve($eProducer, $eDistributionHost);

		$this->absent($eSubscription, $eDistributionLeft, $eDistributionHost);

		$this->assertEquals(2.0, $this->numberOn($eDistributionHost), 'témoin : le report n\'entre pas dans la vente de la date d\'accueil');
		$this->assertTrue($this->lineOn($eSubscription, $eDistributionLeft)['saleCreatedAt'] !== NULL, 'le report entré dans une vente n\'est pas marqué servi');

		$this->inStructure($eProducer['producer'], fn() => \selling\SaleLib::delete($this->read($this->sales($eProducer, $eDistributionHost)->first())));

		$this->assertFalse($this->serve($eProducer, $eDistributionHost), 'la vente supprimée qui portait le report est recréée');

	}

	public function testAKeptBasketIsServedOnItsDateAgain(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, , $cDistribution, $eSubscription] = $this->served();

		[$eDistributionLeft, $eDistributionHost] = [$this->nth($cDistribution, 1), $this->nth($cDistribution, 2)];

		$this->absent($eSubscription, $eDistributionLeft, $eDistributionHost);
		$this->serve($eProducer, $eDistributionHost);

		$this->assertTrue($this->lineOn($eSubscription, $eDistributionLeft)['saleCreatedAt'] !== NULL, 'témoin : le report servi sur sa date d\'accueil n\'est pas marqué');

		SubscriptionDistributionLib::keep($this->lineOn($eSubscription, $eDistributionLeft));

		$this->assertEquals(1.0, $this->numberOn($eDistributionHost), 'témoin : l\'absence levée laisse le report dans la vente de la date d\'accueil');
		$this->assertEquals(NULL, $this->lineOn($eSubscription, $eDistributionLeft)['saleCreatedAt'], 'l\'absence levée garde la marque du report, sur une date qui n\'a pas de vente');

		$this->serve($eProducer, $eDistributionLeft);

		$this->assertEquals(1.0, $this->numberOn($eDistributionLeft), 'la date retrouvée n\'est pas servie');

	}

	public function testAPostponedBasketFollowsItsCanceledHostToADateWithoutSale(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, , $cDistribution, $eSubscription] = $this->served();

		[$eDistributionLeft, $eDistributionHost, $eDistributionNext] = [$this->nth($cDistribution, 1), $this->nth($cDistribution, 2), $this->nth($cDistribution, 3)];

		$this->absent($eSubscription, $eDistributionLeft, $eDistributionHost);
		$this->serve($eProducer, $eDistributionHost);

		$this->cancel($eDistributionHost);

		$eSubscriptionDistribution = $this->lineOn($eSubscription, $eDistributionLeft);

		$this->assertEquals($eDistributionNext['id'], $eSubscriptionDistribution['postponedTo']['id'], 'témoin : le report ne suit pas à la date suivante');
		$this->assertEquals(NULL, $eSubscriptionDistribution['saleCreatedAt'], 'le report parti vers une date sans vente garde sa marque');

		$this->serve($eProducer, $eDistributionNext);

		$this->assertEquals(2.0, $this->numberOn($eDistributionNext), 'la date suivante ne sert pas le report qui la rejoint');

	}

	public function testAPostponedBasketFollowsItsCanceledHostIntoAnExistingSale(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, , $cDistribution, $eSubscription] = $this->served();

		[$eDistributionLeft, $eDistributionHost, $eDistributionNext] = [$this->nth($cDistribution, 1), $this->nth($cDistribution, 2), $this->nth($cDistribution, 3)];

		$this->absent($eSubscription, $eDistributionLeft, $eDistributionHost);
		$this->serve($eProducer, $eDistributionNext);

		$this->assertEquals(NULL, $this->lineOn($eSubscription, $eDistributionLeft)['saleCreatedAt'], 'témoin : le report vers une date sans vente est marqué servi');

		$this->cancel($eDistributionHost);

		$this->assertEquals(2.0, $this->numberOn($eDistributionNext), 'témoin : le report n\'entre pas dans la vente de la date suivante');
		$this->assertTrue($this->lineOn($eSubscription, $eDistributionLeft)['saleCreatedAt'] !== NULL, 'le report entré dans la vente de la date suivante n\'est pas marqué servi');

		$this->inStructure($eProducer['producer'], fn() => \selling\SaleLib::delete($this->read($this->sales($eProducer, $eDistributionNext)->first())));

		$this->assertFalse($this->serve($eProducer, $eDistributionNext), 'la vente supprimée de la date suivante est recréée');

	}

	public function testASubscriptionSkippedForItsVatIsNotMarked(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);
		$eStructureProducer = \structure\StructureLib::getById($eProduct['structure']['id']);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		// Lou, sur une formule dont le taux est connu, fait naitre une vente sur la date : seule, la
		// souscription sautée arrêterait le geste avant la transaction, et sa marque ne serait jamais en jeu.
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Lou'), $this->formula($eContract, 2.0), $ePoint, $cDistribution);

		// Comme dans `SaleTest::testAnUnknownRateSkipsTheSubscriptionUntilItIsSet()` : `conf()` rend
		// l'instance partagée du processus, remise en place pour les cas suivants.
		$hasVat = $this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat']);
		$this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat'] = TRUE);

		try {

			$this->inStructure($eProduct['structure'], fn() => \product\Product::model()->update($eProduct, ['vat' => \product\ProductSetting::VAT_UNKNOWN]));

			$this->serve($eProducer, $eDistribution);

			$this->assertEquals(1.0, $this->numberOn($eDistribution), 'témoin : la vente de Lou n\'est pas créée seule');
			$this->assertEquals(NULL, $this->lineOn($eSubscription, $eDistribution)['saleCreatedAt'], 'la souscription sautée pour sa TVA est marquée servie');

			$this->inStructure($eProduct['structure'], fn() => \product\Product::model()->update($eProduct, ['vat' => array_search(0.0, \product\ProductSetting::getVatRates($eStructureProducer), TRUE)]));

			$this->serve($eProducer, $eDistribution);

			$this->assertEquals(2.0, $this->numberOn($eDistribution), 'le taux renseigné, la souscription n\'est pas servie');

		} finally {
			$this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat'] = $hasVat);
		}

	}

	public function testAnOrderWithOneProductSkippedForItsVatIsMarked(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);
		$eStructureProducer = \structure\StructureLib::getById($eProduct['structure']['id']);

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistribution['id'].'_'.$eProduct['id'] => '1',
			$eDistribution['id'].'_'.$eProductSecond['id'] => '1'
		]);

		// Comme dans `testASubscriptionSkippedForItsVatIsNotMarked()` : l'instance partagée du
		// processus, remise en place pour les cas suivants.
		$hasVat = $this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat']);
		$this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat'] = TRUE);

		try {

			$this->inStructure($eProductSecond['structure'], fn() => \product\Product::model()->update($eProductSecond, ['vat' => \product\ProductSetting::VAT_UNKNOWN]));

			$this->serve($eProducer, $eDistribution);

			$this->assertEquals([[$eProduct['id'], 1.0]], $this->itemsOn($eDistribution), 'témoin : la vente ne porte pas le seul produit qui a un taux');
			$this->assertTrue($this->lineOn($eSubscription, $eDistribution)['saleCreatedAt'] !== NULL, 'la commande servie sans son produit sauté n\'est pas marquée');

			$this->inStructure($eProducer['producer'], fn() => \selling\SaleLib::delete($this->read($this->sales($eProducer, $eDistribution)->first())));

			$this->serve($eProducer, $eDistribution);

			$this->assertEquals(0, $this->sales($eProducer, $eDistribution)->count(), 'la vente supprimée de la commande à un produit sauté est recréée');

		} finally {
			$this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat'] = $hasVat);
		}

	}

	public function testACustomerWhoseSaleRefusesALineIsNotMarked(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eDistribution, , $eSubscription, $eStructureAmap, $eContract, $eProduct, $ePoint] = $this->served();

		$cDistribution = new \Collection([$eDistribution['id'] => $eDistribution]);

		// Une seconde formule du même adhérent, puis sa vente fermée, dans l'ordre de
		// `SaleTest::testAnOpenSaleIsCompletedAndAClosedOneIsLeftAside()` : une souscription qui retient
		// une date dont la vente n'accueille plus de ligne est refusée.
		$eSubscriptionSecond = $this->engage($eStructureAmap, $eContract, $eSubscription['customer'], $this->formula($eContract, 2.0), $ePoint, $cDistribution);

		$this->updatePreparationStatus($this->sales($eProducer, $eDistribution)->first(), \selling\Sale::DELIVERED);

		// Lou reçoit une vente neuve au même passage : seul, le refus arrêterait le geste avant la
		// transaction, et la marque de la seconde formule ne serait jamais en jeu.
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Lou'), $eProduct, $ePoint, $cDistribution);

		$this->serve($eProducer, $eDistribution);

		$this->assertEquals(2, $this->sales($eProducer, $eDistribution)->count(), 'témoin : la vente de Lou n\'est pas créée à côté de la vente fermée');
		$this->assertEquals(NULL, $this->lineOn($eSubscriptionSecond, $eDistribution)['saleCreatedAt'], 'la souscription que la vente fermée refuse est marquée servie');

	}

	public function testAnOrderedDateWhoseSaleIsCanceledIsUnserved(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eDistributionFirst, $eSubscription] = $this->orderedAndServed();

		$this->assertEquals([$eDistributionFirst['id'] => SubscriptionDistributionProductLib::CLOSED_PREPARING], $this->closedOf($eSubscription), 'témoin : la date dont la vente vit n\'est pas en préparation');

		$this->updatePreparationStatus($this->sales($eProducer, $eDistributionFirst)->first(), \selling\Sale::CANCELED);

		$this->assertEquals(
			[$eDistributionFirst['id'] => SubscriptionDistributionProductLib::CLOSED_UNSERVED],
			$this->closedOf($eSubscription),
			'la date dont la vente est annulée se rouvre à la grille, ou s\'y dit encore en préparation'
		);

	}

	public function testAnOrderedDateWhoseSaleIsDeletedIsUnserved(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eDistributionFirst, $eSubscription] = $this->orderedAndServed();

		$this->inStructure($eProducer['producer'], fn() => \selling\SaleLib::delete($this->read($this->sales($eProducer, $eDistributionFirst)->first())));

		$this->assertEquals(0, $this->sales($eProducer, $eDistributionFirst)->count(), 'témoin : la vente n\'est pas supprimée');

		$this->assertEquals(
			[$eDistributionFirst['id'] => SubscriptionDistributionProductLib::CLOSED_UNSERVED],
			$this->closedOf($eSubscription),
			'la date dont la vente est supprimée se rouvre à la grille, ou s\'y dit encore en préparation'
		);

	}

}
?>
