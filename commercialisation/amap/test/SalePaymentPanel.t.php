<?php
namespace amap;

/**
 * Le panneau de règlement d'une vente de distribution (G9-40, partie A), que le producteur ouvre
 * depuis la vente (`selling/sale:updatePayment`).
 *
 * Ce qui s'y prouve :
 * 1. le panneau ne propose que les moyens du contrat, et une vente qui réunit deux contrats du même
 *    producteur propose l'union de leurs moyens (H3) ;
 * 2. un contrat qui ne nomme aucun moyen laisse tous ceux de la structure, et une vente sans ligne de
 *    souscription n'est pas bornée ;
 * 3. un moyen hors contrat posté est refusé, un moyen du contrat passe, et un règlement déjà enregistré
 *    garde son moyen même hors contrat ;
 * 4. un règlement en attente d'une vente livrée plus tard se préremplit du jour, et se marque payé sans
 *    refus ; témoin, celui d'une vente déjà livrée reste vide, entre « Aujourd'hui » et « Le jour de la
 *    vente » (`PaymentUi`, champ `paidAt`) ;
 * 5. une ligne de souscription modifiée par l'édition rapide de la vente (`selling/item:doUpdateMerchant`),
 *    qui remplace la ligne, reste une ligne de souscription, et le panneau reste borné.
 *
 * Décor : `SubscriptionFixtureTest`, un contrat réglé à la distribution et les ventes de ses deux
 * premières distributions.
 *
 * Lancement : dev/test package=amap file=SalePaymentPanel
 */
class SalePaymentPanelTest extends SubscriptionFixtureTest {

	public function testThePanelOffersOnlyTheContractMethods(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSale] = $this->saleScene([\payment\MethodLib::CHECK, \payment\MethodLib::CASH]);

		$this->assertEquals([\payment\MethodLib::CASH, \payment\MethodLib::CHECK], $this->methodsOffered($eSale), 'le panneau propose d\'autres moyens que ceux du contrat');

		$this->tune($eContract, ['paymentMethods' => []]);

		$this->assertEquals($this->methodsManual($eSale), $this->methodsOffered($eSale), 'un contrat qui ne nomme aucun moyen retire des moyens à la structure');

	}

	public function testASaleOfTwoContractsOffersTheUnion(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSale, $eSubscription] = $this->saleScene([\payment\MethodLib::CHECK], [\payment\MethodLib::TRANSFER]);

		$this->assertEquals([\payment\MethodLib::CHECK, \payment\MethodLib::TRANSFER], $this->methodsOffered($eSale), 'la vente de deux contrats ne propose pas l\'union de leurs moyens');

	}

	public function testASaleWithoutSubscriptionIsNotBounded(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSale] = $this->saleScene([\payment\MethodLib::CHECK]);

		// Sans `build()`, qui ne vérifierait que le formulaire de création : le témoin veut une vente
		// ordinaire du même client chez le même producteur, que seule l'absence de souscription distingue.
		$eSaleOrdinary = new \selling\Sale([
			'structure' => $eSale['structure'],
			'profile' => \selling\Sale::SALE,
			'customer' => $eSale['customer'],
			'type' => $eSale['type'],
			'taxes' => \selling\Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => \selling\Sale::NORMAL,
			'preparationStatus' => \selling\Sale::CONFIRMED,
			'deliveredAt' => \Clock::date(),
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date()
		]);

		\selling\SaleLib::create($eSaleOrdinary);

		$this->assertEquals($this->methodsManual($eSale), $this->methodsOffered(\selling\SaleLib::getById($eSaleOrdinary['id'])), 'une vente sans souscription ne propose pas tous les moyens de la structure');

	}

	public function testAMethodOutsideTheContractIsRefusedWhenPosted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSale] = $this->saleScene([\payment\MethodLib::CHECK]);

		$eMethodTransfer = \payment\MethodLib::getByFqn($eSale['structure'], \payment\MethodLib::TRANSFER);
		$eMethodCheck = \payment\MethodLib::getByFqn($eSale['structure'], \payment\MethodLib::CHECK);

		$this->assertEquals(
			[\FailAction::class, 'Payment::method.contract'],
			$this->executePage('selling/sale:doUpdatePaymentCollection', $this->posted($eSale, $eMethodTransfer, \Clock::date())),
			'un virement est accepté sur une vente dont le contrat n\'accepte que le chèque'
		);

		$this->assertEquals([], $this->methodsPaid($eSale), 'le refus a écrit un règlement');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('selling/sale:doUpdatePaymentCollection', $this->posted($eSale, $eMethodCheck, \Clock::date())),
			'témoin : le chèque du contrat est refusé'
		);

		$this->assertEquals([\payment\MethodLib::CHECK], $this->methodsPaid($eSale), 'le chèque n\'est pas enregistré');

	}

	public function testARecordedPaymentKeepsItsMethod(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSale] = $this->saleScene([\payment\MethodLib::TRANSFER]);

		$eMethodTransfer = \payment\MethodLib::getByFqn($eSale['structure'], \payment\MethodLib::TRANSFER);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('selling/sale:doUpdatePaymentCollection', $this->posted($eSale, $eMethodTransfer, \Clock::date())),
			'le virement du contrat est refusé'
		);

		// Le contrat change de moyens après coup : le virement déjà saisi reste modifiable tel quel.
		$this->tune($eContract, ['paymentMethods' => [\payment\MethodLib::getByFqn($eSale['structure'], \payment\MethodLib::CHECK)['id']]]);

		$ePayment = \payment\Payment::model()
			->select(['id'])
			->whereSale($eSale)
			->get();

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('selling/sale:doUpdatePaymentCollection', $this->posted($eSale, $eMethodTransfer, \Clock::date(), $ePayment['id'])),
			'un règlement déjà enregistré perd son moyen quand le contrat ne l\'accepte plus'
		);

	}

	public function testASaleDeliveredLaterIsPrefilledWithToday(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSale] = $this->saleScene([\payment\MethodLib::CHECK]);

		$this->waiting($eSale);

		$this->assertTrue($eSale['deliveredAt'] > \Clock::date(), 'le décor ne livre pas la vente plus tard');
		$this->assertEquals(\Clock::date(), $this->paidAtPrefilled($eSale), 'le règlement en attente se préremplit d\'une date que le formulaire refuse');

		$eMethodCheck = \payment\MethodLib::getByFqn($eSale['structure'], \payment\MethodLib::CHECK);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('selling/sale:doUpdatePaymentCollection', $this->posted($eSale, $eMethodCheck, $this->paidAtPrefilled($eSale))),
			'la date préremplie est refusée'
		);

	}

	public function testASaleAlreadyDeliveredLeavesTheChoice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSale] = $this->saleScene([\payment\MethodLib::CHECK]);

		$this->waiting($eSale);

		$this->setClock(new \DateTimeImmutable($eSale['deliveredAt'])->modify('+3 days')->format('Y-m-d').' 10:00:00');


		$this->assertEquals(NULL, $this->paidAtPrefilled($eSale), 'témoin : une vente déjà livrée se préremplit au lieu de laisser choisir');
		$this->assertTrue(str_contains($this->panelHtml($eSale), 'Payment.setPaidAt(this, &quot;'.$eSale['deliveredAt'].'&quot;)'), 'témoin : le jour de la vente n\'est plus proposé');

	}

	public function testAnEditedLineKeepsItsSubscription(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSale, $eSubscription] = $this->saleScene([\payment\MethodLib::CHECK]);

		$eItem = \selling\Item::model()
			->select(['id', 'unitPrice', 'locked'])
			->whereSale($eSale)
			->whereSubscription($eSubscription)
			->get();

		if($this->assertDecorPresent($eItem->notEmpty(), 'la ligne de souscription de la vente') === FALSE) {
			return;
		}

		$this->assertEquals(
			[\ReloadLayerAction::class, NULL],
			$this->executePage('selling/item:doUpdateMerchant', [
				'id' => $eSale['id'],
				'type' => [$eItem['id'] => 'standalone'],
				'locked' => [$eItem['id'] => $eItem['locked']],
				'number' => [$eItem['id'] => 2],
				'unitPrice' => [$eItem['id'] => $eItem['unitPrice']],
				'price' => [$eItem['id'] => round($eItem['unitPrice'] * 2, 2)]
			]),
			'l\'édition rapide de la ligne est refusée'
		);

		$cItem = \selling\Item::model()
			->select(['number', 'subscription'])
			->whereSale($eSale)
			->getCollection();

		$this->assertEquals([2.0], array_values(array_map(floatval(...), $cItem->getColumn('number'))), 'la quantité éditée n\'est pas écrite');
		$this->assertEquals([$eSubscription['id']], $cItem->getColumnCollection('subscription')->getIds(), 'la ligne éditée perd sa souscription');
		$this->assertEquals([\payment\MethodLib::CHECK], $this->methodsOffered($eSale), 'la vente éditée n\'est plus bornée aux moyens du contrat');

	}

	/**
	 * Un contrat réglé à la distribution, qui accepte ces moyens, une souscription signée, et la vente de
	 * la première distribution. Un second jeu de moyens ajoute un second contrat du même producteur,
	 * souscrit par le même adhérent : sa vente réunit alors les deux.
	 */
	private function saleScene(array $methods, ?array $methodsSecond = NULL): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eStructureProducer = $this->getStructure($this->structureFirst);

		$this->tune($eContract, ['paymentMethods' => $this->methodIds($eStructureProducer, $methods)]);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe');
		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eProducer = $this->producer($eContract);

		if($methodsSecond !== NULL) {

			$eContractSecond = $this->contract(
				$eProducer,
				$this->getDeliveryDate($this->nth($cDistribution, 0)),
				$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
			);

			$eProductSecond = $this->product();

			$this->offer($this->ownCatalog($this->shop($eStructureAmap)), $eProductSecond);
			$this->line($eContractSecond, $eProductSecond, $this->ownCatalog($this->shop($eStructureAmap)));
			$this->open($eContractSecond);
			$this->tune($eContractSecond, ['paymentMethods' => $this->methodIds($eStructureProducer, $methodsSecond)]);

			$this->connect($this->userProducer);
			$this->engage($eStructureAmap, $eContractSecond, $eCustomer, $eProductSecond, $ePoint, $cDistribution);

		}

		$eDistribution = DistributionLib::getById($this->nth($cDistribution, 0)['id']);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$eCustomerProducer = Subscription::model()
			->select(['customerProducer'])
			->whereId($eSubscription)
			->get()['customerProducer'];

		$eSale = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereShopDate($eDistribution['shopDate'])
			->whereCustomer($eCustomerProducer)
			->get();

		$this->connect($this->userProducer);

		return [$eContract, $eSale, $eSubscription];

	}

	private function methodIds(\structure\Structure $eStructure, array $methods): array {
		return array_map(fn(string $fqn) => \payment\MethodLib::getByFqn($eStructure, $fqn)['id'], $methods);
	}

	/**
	 * Un règlement en attente sans montant ni date, celui que porte la vente 580728 et que le panneau
	 * préremplit. Une vente sans règlement se préremplit du jour par un autre chemin.
	 */
	private function waiting(\selling\Sale $eSale): void {
		\payment\PaymentTransactionLib::updateNotPaidMethod($eSale, \payment\MethodLib::getByFqn($eSale['structure'], \payment\MethodLib::CHECK));
	}

	/** Les moyens du panneau, par leur fqn triés, tels que la route les pose. */
	private function methodsOffered(\selling\Sale $eSale): array {

		$methods = $this->panelData($eSale)->e['cPaymentMethod']->getColumn('fqn');
		sort($methods);

		return $methods;

	}

	/** Tous les moyens que la structure saisit à la main pour ce client. */
	private function methodsManual(\selling\Sale $eSale): array {

		$methods = \payment\MethodLib::getForManualPayment($eSale['structure'], $eSale['customer'])->getColumn('fqn');
		sort($methods);

		return $methods;

	}

	/** La date du règlement en attente, lue dans le champ que le panneau rend. */
	private function paidAtPrefilled(\selling\Sale $eSale): ?string {

		$html = $this->panelHtml($eSale);

		return preg_match('/name="paidAt\[0\]"[^>]*value="([0-9-]+)"|value="([0-9-]+)"[^>]*name="paidAt\[0\]"/', $html, $match) ? ($match[1] ?: $match[2]) : NULL;

	}

	private function panelHtml(\selling\Sale $eSale): string {

		$data = $this->panelData($eSale);

		return new \payment\PaymentTransactionUi()->update($data->e, $data->e['cPayment'], $data->e['cPaymentMethod']);

	}

	private function panelData(\selling\Sale $eSale): \stdClass {
		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('selling/sale:updatePayment', ['id' => $eSale['id']], 'GET'));
	}

	/** Un règlement payé du montant de la vente, posté comme le panneau le poste, gabarit compris. */
	private function posted(\selling\Sale $eSale, \payment\Method $eMethod, string $paidAt, int|string $payment = ''): array {

		return [
			'id' => $eSale['id'],
			'payment' => [$payment, ''],
			'method' => [$eMethod['id']],
			'status' => [\payment\Payment::PAID],
			'amountIncludingVat' => [$eSale['priceIncludingVat']],
			'paidAt' => [$paidAt]
		];

	}

	/** Les moyens des règlements payés de la vente. */
	private function methodsPaid(\selling\Sale $eSale): array {

		return \payment\Payment::model()
			->select(['method' => ['fqn']])
			->whereSale($eSale)
			->whereStatus(\payment\Payment::PAID)
			->getCollection()
			->getColumnCollection('method')
			->getColumn('fqn');

	}

}
?>
