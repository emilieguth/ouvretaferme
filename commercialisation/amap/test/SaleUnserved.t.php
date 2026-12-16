<?php
namespace amap;

/**
 * Une date qu'aucune vente ne sert plus se lit, pour l'adhérent, comme une date annulée (lot
 * date-non-servie-partout, décision du 2026-11-25).
 *
 * La date est marquée servie une fois (`SubscriptionDistribution::saleCreatedAt`), et la vente que la
 * passe des ventes a créée pour elle a été annulée ou supprimée par le producteur, ou a perdu la ligne
 * du panier : la vente ne se recrée pas (`SaleCreatedOnceTest`). Ce qui s'y prouve :
 * 1. la vente annulée sort la date du montant du contrat, les échéances suivent dans le même geste,
 *    les chiffres du contrat la rangent avec les dates annulées, la ligne ne s'écrit plus ni
 *    n'accueille le report d'une absence, et la vente rétablie rend la date et le montant ;
 * 2. la vente supprimée et la ligne retirée, seule ou avec d'autres, font de même, et la grille d'une
 *    commande par date n'a plus de montant à la date ; une résiliation, qui retire aussi les lignes de
 *    vente des dates qu'elle sort, ne laisse aucune date non servie ;
 * 3. le panneau des ventes dit non servi l'adhérent sans le compter parmi les engagés ni dans la
 *    quantité à préparer, la feuille et le compte des paniers servis l'écartent, et l'adhérent servi
 *    à côté reste compté ;
 * 4. la date que le bureau annule, dont la vente est annulée avec elle, se dit annulée et non « non
 *    servie », et ne sort qu'une fois du montant ;
 * 5. les chiffres du contrat, sa grille, l'en-tête de la fiche du producteur et la tuile du montant
 *    comptent les dates non servies à part des dates annulées, une date annulée après ses ventes
 *    restant annulée ;
 * 6. la fiche nomme chaque date annulée ou non servie une fois : sous le montant quand il est barré,
 *    une date annulée avant la signature comprise, à côté de « à venir » sinon, comme sur une
 *    souscription résiliée ;
 * 7. une date passée que l'adhérent n'a pas reçue, non servie ou annulée par le bureau, ne compte pas
 *    comme livrée sur toutes les lignes de la souscription, celles que lit la garde du changement de
 *    produit (`Subscription::acceptUpdateProduct()`), qui reste ouverte tant que rien n'est livré.
 *
 * Les montants se lisent comme `SubscriptionPaymentTest::figures()` les lit, et la même comparaison
 * y tient : un geste qui fait bouger le montant sans refaire les échéances échoue.
 *
 * Décor : `SubscriptionFixtureTest`, saison de huit jeudis à 3,50 €, réglée par
 * l'échéancier sur deux échéances à venir.
 *
 * Lancement : dev/test package=amap file=SaleUnserved
 */
class SaleUnservedTest extends SubscriptionFixtureTest {

	public function testACanceledSaleTakesTheDateOutOfTheContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eDistribution, $eSubscription] = $this->served();

		$amountBefore = $this->figures($eSubscription);

		$this->assertFalse($this->lineOn($eSubscription, $eDistribution)['unserved'], 'témoin : la date servie se dit non servie');

		$eSale = $this->sales($eProducer, $eDistribution)->first();

		\selling\SaleLib::updatePreparationStatusCollection(new \Collection([$this->read($eSale)]), \selling\Sale::CANCELED);

		$eSubscriptionDistribution = $this->lineOn($eSubscription, $eDistribution);

		$this->assertTrue($eSubscriptionDistribution['unserved'], 'la date dont la vente est annulée se dit encore servie');
		$this->assertTrue($eSubscriptionDistribution->isWithdrawn(), 'la date dont la vente est annulée reste dans le contrat');
		$this->assertFalse($eSubscriptionDistribution->isCanceled(), 'la date dont seule la vente est annulée se dit annulée par le bureau');
		$this->assertTrue($eSubscriptionDistribution->getDistributionServed()->empty(), 'la date dont la vente est annulée se dit encore servie à l\'échéancier');
		$this->assertFalse($eSubscriptionDistribution->acceptWrite(), 'la date qu\'aucune vente ne sert accepte encore une absence');
		// Le mot passe dans le document de l'adhérent (`PdfUi`), un texte remis : c'est lui qui s'éprouve.
		$this->assertEquals('Non servie', SubscriptionDistributionUi::getWithdrawnBy($eSubscriptionDistribution), 'le document ne dit pas la date non servie');

		SubscriptionDistributionLib::prepareHosting($eSubscriptionDistribution);

		$this->assertFalse(in_array($eDistribution['id'], $eSubscriptionDistribution['distributionsKept'], TRUE), 'la date qu\'aucune vente ne sert accueille encore le report d\'une absence');

		$this->assertEquals(round($amountBefore - 3.5, 2), $this->figures($eSubscription), 'la date dont la vente est annulée reste au montant du contrat');

		$cSubscription = new \Collection([$eSubscription['id'] => SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection())]);
		SubscriptionDistributionLib::fillSubscriptions($cSubscription);

		$this->assertEquals([0, 1], [$cSubscription->first()['distributionsCanceled'], $cSubscription->first()['distributionsUnserved']], 'les chiffres du contrat ne comptent pas la date non servie à part des dates annulées');

		$eContractRead = ContractLib::getByProducerAndId($eProducer, $eSubscription['contract']['id']);
		ContractLib::prepareSettings($eContractRead);
		$eContractRead['cSubscription'] = SubscriptionLib::getByContract($eContractRead);
		SubscriptionDistributionLib::fillPeriod($eContractRead);

		$this->assertEquals([0, 1], [$eContractRead['cSubscription'][$eSubscription['id']]['distributionsCanceled'], $eContractRead['cSubscription'][$eSubscription['id']]['distributionsUnserved']], 'la grille du contrat ne compte pas la date non servie à part des dates annulées');
		$this->assertEquals(0.0, (float)$eContractRead['baskets'][$eDistribution['id']], 'la grille du contrat compte le panier non servi à sa date');

		\selling\SaleLib::updatePreparationStatusCollection(new \Collection([$this->read($eSale)]), \selling\Sale::CONFIRMED);

		$this->assertFalse($this->lineOn($eSubscription, $eDistribution)['unserved'], 'la date dont la vente est rétablie reste non servie');
		$this->assertEquals($amountBefore, $this->figures($eSubscription), 'la vente rétablie ne rend pas la date au montant du contrat');

	}

	public function testADeletedSaleTakesTheDateOutOfTheContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eDistribution, $eSubscription] = $this->served();

		$amountBefore = $this->figures($eSubscription);

		\selling\SaleLib::delete($this->read($this->sales($eProducer, $eDistribution)->first()));

		$this->assertEquals(0, $this->sales($eProducer, $eDistribution)->count(), 'témoin : la vente n\'est pas supprimée');
		$this->assertTrue($this->lineOn($eSubscription, $eDistribution)['unserved'], 'la date dont la vente est supprimée se dit encore servie');
		$this->assertEquals(round($amountBefore - 3.5, 2), $this->figures($eSubscription), 'la date dont la vente est supprimée reste au montant du contrat');

	}

	public function testARemovedLineTakesTheDateOutOfTheContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eDistribution, $eSubscription] = $this->served();

		$amountBefore = $this->figures($eSubscription);

		$eItem = \selling\Item::model()
			->select(\selling\Item::getSelection())
			->whereSubscription($eSubscription)
			->whereShopDate($eDistribution['shopDate'])
			->get();

		\selling\ItemLib::delete($eItem);

		$this->assertEquals(1, $this->sales($eProducer, $eDistribution)->count(), 'témoin : la vente sans sa ligne a disparu');
		$this->assertTrue($this->lineOn($eSubscription, $eDistribution)['unserved'], 'la date dont la ligne est retirée se dit encore servie');
		$this->assertEquals(round($amountBefore - 3.5, 2), $this->figures($eSubscription), 'la date dont la ligne est retirée reste au montant du contrat');

	}

	public function testRemovedLinesTakeTheDateOutOfTheContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eDistribution, $eSubscription] = $this->served();

		$amountBefore = $this->figures($eSubscription);

		$eSale = $this->read($this->saleOf($eSubscription, $eDistribution));

		$cItem = \selling\Item::model()
			->select(\selling\Item::getSelection())
			->whereSubscription($eSubscription)
			->whereShopDate($eDistribution['shopDate'])
			->getCollection();

		\selling\ItemLib::deleteCollection($eSale, $cItem);

		$this->assertTrue($this->lineOn($eSubscription, $eDistribution)['unserved'], 'la date dont les lignes sont retirées se dit encore servie');
		$this->assertEquals(round($amountBefore - 3.5, 2), $this->figures($eSubscription), 'la date dont les lignes sont retirées reste au montant du contrat');

	}

	public function testAResignationAfterTheSalesLeavesNoUnservedDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eDistribution, $eSubscription, , $cDistribution] = $this->served();

		$this->connect(self::USER);

		SaleLib::createByDistribution($eProducer, $this->nth($cDistribution, 1));

		$this->connect($this->userProducer);

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()), [
			'endAt' => $this->getDeliveryDate($eDistribution),
			'canceledReason' => 'zzTest déménagement'
		]);

		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription(SubscriptionLib::getById($eSubscription['id']));

		$this->assertEquals([$eDistribution['id']], array_values($cSubscriptionDistribution->getColumnCollection('distribution')->getIds()), 'la résiliation garde une ligne après sa borne');
		$this->assertFalse($cSubscriptionDistribution->first()['unserved'], 'la résiliation rend non servie la date qu\'elle garde');
		$this->assertEquals(3.5, $this->figures($eSubscription), 'la résiliation ne laisse pas au contrat la seule date gardée');

	}

	public function testTheOrderGridLosesTheUnservedDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eProducer = $this->producer($eContract);
		[$eDistributionFirst, $eDistributionSecond] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '2',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '1'
		]);

		SaleLib::createByDistribution($eProducer, $eDistributionFirst);

		$this->connect($this->userProducer);

		$this->assertTrue(($this->grid($eSubscription)[$eDistributionFirst['id']] ?? 0.0) > 0.0, 'témoin : la date servie n\'a pas de montant à la grille');

		\selling\SaleLib::updatePreparationStatusCollection(new \Collection([$this->read($this->saleOf($eSubscription, $eDistributionFirst))]), \selling\Sale::CANCELED);

		$this->assertEquals(0.0, (float)($this->grid($eSubscription)[$eDistributionFirst['id']] ?? 0.0), 'la grille garde un montant à la date qu\'aucune vente ne sert');

	}

	public function testTheSalesPanelSaysUnservedAndTheSheetLeavesItOut(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eDistribution, $eSubscription, $eSubscriptionOther] = $this->served(TRUE);

		$eSale = $this->saleOf($eSubscription, $eDistribution);
		$eSaleOther = $this->saleOf($eSubscriptionOther, $eDistribution);

		\selling\SaleLib::updatePreparationStatusCollection(new \Collection([$this->read($eSale)]), \selling\Sale::CANCELED);

		$eDistributionRead = Distribution::model()
			->select(Distribution::getSelection())
			->whereId($eDistribution)
			->get();

		SaleLib::fillSales($eProducer, $eDistributionRead);

		$states = [];

		foreach($eDistributionRead['cCustomer'] as $eCustomer) {
			$states[$eCustomer['id']] = $eCustomer['state'];
		}

		$this->assertEquals(SaleLib::UNSERVED, $states[$eSale['customer']['id']] ?? NULL, 'le panneau des ventes ne dit pas non servi l\'adhérent dont la vente est annulée');
		$this->assertEquals(SaleLib::SERVED, $states[$eSaleOther['customer']['id']] ?? NULL, 'témoin : l\'adhérent servi à côté ne se dit plus servi');
		$this->assertEquals(1, $eDistributionRead['engagedCustomers'], 'le panneau compte l\'adhérent non servi parmi les engagés');
		$this->assertEquals(1.0, (float)$eDistributionRead['engagedNumber'], 'le panneau compte le panier non servi');
		$this->assertEquals([1.0], array_map(floatval(...), $eDistributionRead['cProduct']->getColumn('numberDistribution')), 'le produit compte à préparer le panier non servi');

		$cSubscriptionDistributionSheet = SubscriptionDistributionLib::getSheetByProducersAndDistribution(new \Collection([$eProducer['id'] => $eProducer]), $eDistribution, Subscription::getSelection());

		$this->assertEquals(
			[$eSubscriptionOther['id']],
			array_values(array_unique($cSubscriptionDistributionSheet->makeArray(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['subscription']['id']))),
			'la feuille porte l\'adhérent qu\'aucune vente ne sert'
		);

		SubscriptionDistributionLib::fillBasketsServedByDistributions(new \Collection([$eDistributionRead['id'] => $eDistributionRead]));

		$this->assertEquals(1, $eDistributionRead['basketsServed'], 'le compte des paniers servis compte le panier non servi');

	}

	public function testACanceledDistributionIsSaidCanceledAndLeavesOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDistribution, $eSubscription] = $this->served();

		$amountBefore = $this->figures($eSubscription);

		$cDistributionCanceled = new \Collection([$eDistribution['id'] => DistributionLib::getById($eDistribution['id'])]);

		$fw = new \FailWatch();

		DistributionLib::prepareCancelCollection($cDistributionCanceled);
		DistributionLib::cancelCollection($cDistributionCanceled);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('annulation refusée : '.json_encode($fw->get())));

		$eSubscriptionDistribution = $this->lineOn($eSubscription, $eDistribution);

		$this->assertTrue($eSubscriptionDistribution->isCanceled(), 'témoin : la date annulée par le bureau ne se dit pas annulée');
		$this->assertTrue($eSubscriptionDistribution['unserved'], 'témoin : la vente annulée avec la date sert encore son panier');
		$this->assertTrue(SubscriptionDistributionUi::getWithdrawnBy($eSubscriptionDistribution) !== 'Non servie', 'le document dit non servie la date annulée par le bureau');
		$this->assertEquals(round($amountBefore - 3.5, 2), $this->figures($eSubscription), 'la date annulée par le bureau ne sort pas une seule fois du montant');

	}

	public function testUnservedDatesAreCountedApartFromCanceledOnes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eDistribution, $eSubscription, , $cDistribution] = $this->served();

		[$eDistributionSecond, $eDistributionThird] = [$this->nth($cDistribution, 1), $this->nth($cDistribution, 2)];

		$this->connect(self::USER);

		SaleLib::createByDistribution($eProducer, $eDistributionSecond);
		SaleLib::createByDistribution($eProducer, $eDistributionThird);

		$this->connect($this->userProducer);

		\selling\SaleLib::updatePreparationStatusCollection(new \Collection([
			$this->read($this->saleOf($eSubscription, $eDistribution)),
			$this->read($this->saleOf($eSubscription, $eDistributionSecond))
		]), \selling\Sale::CANCELED);

		$cDistributionCanceled = new \Collection([$eDistributionThird['id'] => DistributionLib::getById($eDistributionThird['id'])]);

		$fw = new \FailWatch();

		DistributionLib::prepareCancelCollection($cDistributionCanceled);
		DistributionLib::cancelCollection($cDistributionCanceled);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('annulation refusée : '.json_encode($fw->get())));

		$this->assertTrue($this->lineOn($eSubscription, $eDistributionThird)['unserved'], 'témoin : la date annulée après ses ventes sert encore son panier');

		$cSubscription = new \Collection([$eSubscription['id'] => SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection())]);
		SubscriptionDistributionLib::fillSubscriptions($cSubscription);

		$eSubscriptionCard = $cSubscription->first();

		$this->assertEquals([1, 2, 0], [$eSubscriptionCard['distributionsCanceled'], $eSubscriptionCard['distributionsUnserved'], $eSubscriptionCard['distributionsOutside']], 'les chiffres du contrat ne comptent pas une date annulée et deux non servies');

		$eContractRead = ContractLib::getByProducerAndId($eProducer, $eSubscription['contract']['id']);
		ContractLib::prepareSettings($eContractRead);
		$eContractRead['cSubscription'] = SubscriptionLib::getByContract($eContractRead);
		SubscriptionDistributionLib::fillPeriod($eContractRead);

		$eSubscriptionGrid = $eContractRead['cSubscription'][$eSubscription['id']];

		$this->assertEquals([1, 2, 0], [$eSubscriptionGrid['distributionsCanceled'], $eSubscriptionGrid['distributionsUnserved'], $eSubscriptionGrid['distributionsOutside']], 'la grille du contrat ne compte pas une date annulée et deux non servies');

		$eSubscriptionRecord = $this->record($eSubscription);

		$this->assertEquals([1, 2, 0], [$eSubscriptionRecord['distributionsCanceled'], $eSubscriptionRecord['distributionsUnserved'], $eSubscriptionRecord['distributionsOutside']], 'l\'en-tête de la fiche du producteur ne compte pas une date annulée et deux non servies');
		$this->assertEquals([1, 2], [$eSubscriptionRecord['distributionsWithdrawn'], $eSubscriptionRecord['distributionsWithdrawnUnserved']], 'la tuile du montant ne compte pas une date annulée et deux non servies');
		$this->assertEquals([TRUE, 1, 2], [$eSubscriptionRecord['withdrawnNamed'], $eSubscriptionRecord['distributionsNamed'], $eSubscriptionRecord['distributionsNamedUnserved']], 'la tuile du montant ne nomme pas une date annulée et deux non servies');
		$this->assertEquals([0, 0], [$eSubscriptionRecord['distributionsUpcomingCanceled'], $eSubscriptionRecord['distributionsUpcomingUnserved']], 'la tuile « à venir » répète les dates que le montant nomme');

	}

	/**
	 * Une date annulée avant la signature ne retire rien au montant. Quand le montant nomme une date
	 * non servie, il la nomme avec elle, et « à venir » ne la dit pas une seconde fois.
	 */
	public function testACanceledDateBeforeSigningIsNamedWithTheUnservedOnes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDistribution, $eSubscription, , $cDistribution] = $this->served();

		$eDistributionThird = $this->nth($cDistribution, 2);
		$cDistributionCanceled = new \Collection([$eDistributionThird['id'] => DistributionLib::getById($eDistributionThird['id'])]);

		$fw = new \FailWatch();

		DistributionLib::prepareCancelCollection($cDistributionCanceled);
		DistributionLib::cancelCollection($cDistributionCanceled);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('annulation refusée : '.json_encode($fw->get())));

		// Écrit par le modèle : la signature postérieure à l'annulation, que le décor ne sait pas
		// poser autrement, la souscription étant signée avant que la date existe.
		$canceledAt = DistributionLib::getById($eDistributionThird['id'])['canceledAt'];

		Subscription::model()
			->whereId($eSubscription)
			->update(['signedAt' => date('Y-m-d H:i:s', strtotime($canceledAt.' +1 second'))]);

		\selling\SaleLib::updatePreparationStatusCollection(new \Collection([
			$this->read($this->saleOf($eSubscription, $eDistribution))
		]), \selling\Sale::CANCELED);

		$eSubscriptionRecord = $this->record($eSubscription);

		$this->assertEquals([1, 1], [$eSubscriptionRecord['distributionsCanceled'], $eSubscriptionRecord['distributionsUnserved']], 'témoin : le contrat ne compte pas une date annulée et une non servie');
		$this->assertEquals([0, 1], [$eSubscriptionRecord['distributionsWithdrawn'], $eSubscriptionRecord['distributionsWithdrawnUnserved']], 'témoin : la date annulée avant la signature retire quelque chose au montant');
		$this->assertEquals([TRUE, 1, 1], [$eSubscriptionRecord['withdrawnNamed'], $eSubscriptionRecord['distributionsNamed'], $eSubscriptionRecord['distributionsNamedUnserved']], 'la tuile du montant ne nomme pas la date annulée avant la signature avec la date non servie');
		$this->assertEquals([0, 0], [$eSubscriptionRecord['distributionsUpcomingCanceled'], $eSubscriptionRecord['distributionsUpcomingUnserved']], 'la tuile « à venir » répète une date que le montant nomme');

	}

	/** Une souscription résiliée ne barre pas son montant : « à venir » garde ses dates annulées et non servies. */
	public function testAResignedSubscriptionKeepsItsDatesUnderUpcoming(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eDistribution, $eSubscription] = $this->served();

		\selling\SaleLib::updatePreparationStatusCollection(new \Collection([
			$this->read($this->saleOf($eSubscription, $eDistribution))
		]), \selling\Sale::CANCELED);

		// Écrit par le modèle : seul l'état compte ici, la résiliation et ses suites ont leurs tests.
		Subscription::model()
			->whereId($eSubscription)
			->update(['status' => Subscription::CANCELED]);

		$eSubscriptionRecord = $this->record($eSubscription);

		$this->assertEquals([FALSE, 0, 0], [$eSubscriptionRecord['withdrawnNamed'], $eSubscriptionRecord['distributionsNamed'], $eSubscriptionRecord['distributionsNamedUnserved']], 'la tuile du montant d\'une souscription résiliée nomme des dates');
		$this->assertEquals([0, 1], [$eSubscriptionRecord['distributionsUpcomingCanceled'], $eSubscriptionRecord['distributionsUpcomingUnserved']], 'la tuile « à venir » d\'une souscription résiliée perd sa date non servie');

	}

	public function testAPastUnservedDateIsNotDelivered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $eDistribution, $eSubscription] = $this->served();

		$this->setClock(date('Y-m-d', strtotime($this->getDeliveryDate($eDistribution).' +1 day')).' 10:00:00');

		$this->assertEquals([1, 7, FALSE], $this->delivered($eSubscription), 'témoin : la date servie et passée ne compte pas comme livrée');

		\selling\SaleLib::updatePreparationStatusCollection(new \Collection([$this->read($this->sales($eProducer, $eDistribution)->first())]), \selling\Sale::CANCELED);

		$this->assertTrue($this->lineOn($eSubscription, $eDistribution)['unserved'], 'témoin : la date dont la vente est annulée se dit servie');
		$this->assertEquals([0, 7, TRUE], $this->delivered($eSubscription), 'la date passée qu\'aucune vente ne sert compte comme livrée, et ferme le changement de produit');

	}

	public function testAPastCanceledDistributionIsNotDelivered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $eSubscription, , $cDistribution] = $this->served();

		$eDistributionSecond = $this->nth($cDistribution, 1);
		$cDistributionCanceled = new \Collection([$eDistributionSecond['id'] => DistributionLib::getById($eDistributionSecond['id'])]);

		$fw = new \FailWatch();

		DistributionLib::prepareCancelCollection($cDistributionCanceled);
		DistributionLib::cancelCollection($cDistributionCanceled);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('annulation refusée : '.json_encode($fw->get())));

		$eSubscriptionDistribution = $this->lineOn($eSubscription, $eDistributionSecond);

		$this->assertEquals([SubscriptionDistribution::KEPT, FALSE, TRUE], [$eSubscriptionDistribution['status'], $eSubscriptionDistribution['unserved'], $eSubscriptionDistribution->isCanceled()], 'témoin : la date annulée par le bureau avant ses ventes n\'est pas une date retenue, annulée, sans vente');

		$this->setClock(date('Y-m-d', strtotime($this->getDeliveryDate($eDistributionSecond).' +1 day')).' 10:00:00');

		[$delivered, $upcoming] = $this->delivered($eSubscription);

		// La première date, servie, est passée elle aussi : seule elle compte, et la date annulée ne
		// compte ni d'un côté ni de l'autre.
		$this->assertEquals([1, 6], [$delivered, $upcoming], 'la date passée que le bureau a annulée compte comme livrée ou à venir');

	}

	// ---- Décor

	/**
	 * Ce que la garde du changement de produit lit, sur toutes les lignes de la souscription comme la
	 * page les lui passe (`$prepareFigures`, `page/subscription.p.php`) : les dates livrées, celles à
	 * venir, et la réponse de la garde.
	 */
	private function delivered(Subscription $eSubscription): array {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
		$counts = SubscriptionDistributionLib::countKeptByDeliveryDate($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));

		return [$counts['delivered'], $counts['upcoming'], $eSubscriptionRead->acceptUpdateProduct()];

	}

	/**
	 * Noé engagé sur toute la saison, et Anaïs avec lui quand `$other` le demande, servis sur la
	 * première date par le geste du producteur.
	 */
	private function served(bool $other = FALSE): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10), $this->day(50)]]);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$eSubscriptionOther = $other ?
			$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Anaïs'), $eProduct, $ePoint, $cDistribution) :
			new Subscription();

		$fw = new \FailWatch();

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('ventes refusées : '.json_encode($fw->get())));

		$this->connect($this->userProducer);

		return [$eProducer, $eDistribution, SubscriptionLib::getById($eSubscription['id']), $other ? SubscriptionLib::getById($eSubscriptionOther['id']) : $eSubscriptionOther, $cDistribution];

	}

	/**
	 * Le montant de la souscription, lu comme la fiche le lit, après avoir vérifié que les échéances
	 * écrites valent le partage de ce montant.
	 */
	private function figures(Subscription $eSubscription): float {

		$eSubscription = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		SubscriptionDistributionLib::fillInContract($eSubscription, SubscriptionDistributionLib::getBySubscription($eSubscription));
		SubscriptionLib::fillAmounts($eSubscription, $eSubscription['keptInContract'], $eSubscription['absentInContract']);
		SubscriptionDistributionLib::fillServedBySubscriptions(new \Collection([$eSubscription]));

		$cSubscriptionPayment = SubscriptionPaymentLib::getBySubscription($eSubscription);
		$cSubscriptionPaymentShared = $cSubscriptionPayment->find();

		$this->assertTrue($cSubscriptionPayment->notEmpty(), 'témoin : la souscription n\'a aucune échéance');

		SubscriptionPaymentLib::fillAmounts($eSubscription, $cSubscriptionPaymentShared);

		$this->assertEquals(
			array_map(fn(float $amount) => round($amount, 2), $cSubscriptionPaymentShared->getColumn('amount', 'id')),
			$cSubscriptionPayment->getColumn('amount', 'id'),
			'le montant écrit des échéances ne vaut pas le partage du reste dû'
		);

		$this->assertEquals(round($eSubscription['amount'], 2), round(array_sum($cSubscriptionPayment->getColumn('amount')), 2), 'la somme des échéances ne vaut pas le montant');

		return round($eSubscription['amount'], 2);

	}

	/** Le montant de chaque date de la grille d'une commande par date, comme la page la prépare. */
	private function grid(Subscription $eSubscription): array {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);
		$cSubscriptionDistributionRead = SubscriptionDistributionLib::getBySubscription($eSubscriptionRead);
		SubscriptionDistributionLib::fillInContract($eSubscriptionRead, $cSubscriptionDistributionRead);
		SubscriptionDistributionProductLib::prepareOrder($eSubscriptionRead, $cSubscriptionDistributionRead);

		return $eSubscriptionRead['amountsByDistribution'];

	}

	/** La souscription lue comme la fiche la prépare (`$prepareFigures`, `page/subscription.p.php`), jusqu'à ce qu'elle nomme sous le montant et sous « à venir ». */
	private function record(Subscription $eSubscription): Subscription {

		$eSubscriptionRecord = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscriptionRecord);

		SubscriptionDistributionLib::fillInContract($eSubscriptionRecord, $cSubscriptionDistribution);
		SubscriptionLib::fillAmounts($eSubscriptionRecord, $eSubscriptionRecord['keptInContract'], $eSubscriptionRecord['absentInContract']);
		SubscriptionDistributionLib::fillWithdrawn($eSubscriptionRecord, $cSubscriptionDistribution);
		SubscriptionDistributionLib::fillWithdrawnReplaced($eSubscriptionRecord);
		SubscriptionDistributionLib::fillWithdrawnNamed($eSubscriptionRecord);

		return $eSubscriptionRecord;

	}

	private function lineOn(Subscription $eSubscription, Distribution $eDistribution): SubscriptionDistribution {

		return SubscriptionDistribution::model()
			->select([
				'subscription' => Subscription::getSelection(),
				'distribution' => ['status'],
				'holderStatus' => SubscriptionDistribution::getHolderStatusSql()
			] + SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

	}

	/** La vente qui porte le panier de cette souscription sur cette date. */
	private function saleOf(Subscription $eSubscription, Distribution $eDistribution): \selling\Sale {

		return \selling\Item::model()
			->select(['sale' => ['customer']])
			->whereSubscription($eSubscription)
			->whereShopDate($eDistribution['shopDate'])
			->get()['sale'];

	}

	private function read(\selling\Sale $eSale): \selling\Sale {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($eSale)
			->get();

	}

	/** Les ventes de cette date chez ce producteur, annulées comprises. */
	private function sales(Producer $eProducer, Distribution $eDistribution): \Collection {

		return \selling\Sale::model()
			->select(['id', 'customer', 'preparationStatus'])
			->whereStructure($eProducer['producer'])
			->whereShopDate($eDistribution['shopDate'])
			->sort('id')
			->getCollection();

	}

}
?>
