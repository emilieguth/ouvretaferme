<?php
namespace amap;

/**
 * G11-03b : réglée date par date, à la distribution, par la cagnotte ou par l'échéancier, une
 * souscription paie chaque date au centime, et le montant de sa saison est la somme de ces dates
 * (arbitrage). 47 distributions à 3,335 € valent 47 × 3,34 € = 156,98 €, ce que les ventes
 * facturent, et non 156,75 €, l'arrondi de 47 × 3,335 €. Réglée sur facture, elle garde 156,75 €.
 *
 * Ce qui s'y prouve, par mode :
 * 1. la fiche, la carte de « Mes contrats », le formulaire de souscription, les conditions du
 *    contrat et les échéances écrites disent le même montant ; par la cagnotte et sur facture, aucune
 *    échéance n'est écrite ;
 * 2. l'annonce d'un changement de formule chiffre la saison comme la nouvelle souscription la
 *    réglera ;
 * 3. une échéance restée à l'ancien montant se retrouve, se recalcule, et ne se retrouve plus
 *    ensuite (la reprise de `migration/2026-10-14-amap-montant-saison-par-date.md`) ;
 * 4. réglée à la distribution, l'aperçu, le brouillon, la signature et les échéances disent le même
 *    centime, quantité au millième comprise, et une date retirée, absente ou annulée, retire son
 *    prix au centime. `SubscriptionCent`, `SubscriptionAmountExact` et `DistributionMoved` prouvent
 *    les mêmes écrans réglés d'un bloc, sur facture.
 *
 * Lancement : dev/test package=amap file=SubscriptionSeasonByDate
 */
class SubscriptionSeasonByDateTest extends SubscriptionFixtureTest {

	const PRICE = 3.335;
	const DISTRIBUTIONS = 47;

	public function testTheSeasonPaidAtTheDistributionIsTheSumOfItsDates(): void {
		$this->assertSeason(Contract::SALE, 156.98);
	}

	public function testTheSeasonPaidByTheWalletIsTheSumOfItsDates(): void {
		$this->assertSeason(Contract::WALLET, 156.98);
	}

	public function testTheSeasonPaidOnInvoiceIsRoundedOnce(): void {
		$this->assertSeason(Contract::INVOICE, 156.75);
	}

	public function testTheSeasonPaidByTheScheduleIsTheSumOfItsDates(): void {
		$this->assertSeason(Contract::SCHEDULE, 156.98);
	}

	/**
	 * Un changement de formule vers 3,335 € la distribution, réglé à la distribution : chaque date
	 * d'après le changement vaut 3,34 €.
	 */
	public function testTheFormulaChangeSaysTheSeasonAsTheDatesArePaid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(6, 12.5);

		$eProductOther = $this->formula($eContract, self::PRICE);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee));

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userEmployee);

		$eSubscriptionRequest = SubscriptionRequestLib::getNewChange(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()));

		if($this->assertDecorPresent($eSubscriptionRequest['eDistributionFirst']->notEmpty() and isset($eSubscriptionRequest['changes'][$eProductOther['id']]), 'une demande de changement ouverte vers la formule à 3,335 €') === FALSE) {
			return;
		}

		$dateFirst = $eSubscriptionRequest['eDistributionFirst']['shopDate']['deliveryDate'];

		$before = $cDistribution->find(fn(Distribution $eDistribution) => $this->getDeliveryDate($eDistribution) < $dateFirst)->count();
		$after = $cDistribution->count() - $before;

		$this->assertTrue($after >= 2, 'témoin : moins de deux paniers changent de formule, l\'arrondi du prix ne s\'y verrait pas');

		// En centimes, pour que l'attendu ne passe pas par le calcul qu'il éprouve.
		$expected = (1250 * $before + 334 * $after) / 100;

		$this->assertEquals($expected, $eSubscriptionRequest['changes'][$eProductOther['id']]['amountSeason'], 'la saison annoncée n\'est pas celle que les ventes de la nouvelle formule factureront');

	}

	/**
	 * Une échéance écrite avant le lot porte 156,75 € : la reprise la retrouve, l'écrit à 156,98 €,
	 * puis ne retrouve plus rien.
	 */
	public function testAnInstalmentLeftAtTheOldAmountIsRecalculatedOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(self::DISTRIBUTIONS, self::PRICE);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Gaëlle'), $eProduct, $ePoint, $cDistribution);

		$eSubscriptionPayment = SubscriptionPayment::model()
			->select(['id', 'amount'])
			->whereSubscription($eSubscription)
			->get();

		if($this->assertDecorPresent($eSubscriptionPayment->notEmpty(), 'une échéance posée à la signature d\'une souscription réglée à la distribution') === FALSE) {
			return;
		}

		// Sans le Lib, qui repartagerait le montant d'aujourd'hui : le décor veut l'échéance telle que
		// la signature l'écrivait avant le lot, ce que le produit ne sait plus fabriquer.
		$eSubscriptionPayment['amount'] = 156.75;
		SubscriptionPayment::model()->select(['amount'])->update($eSubscriptionPayment);

		$cSubscription = new \Collection([$eSubscription['id'] => $eSubscription]);

		$changed = [];

		foreach(SubscriptionPaymentLib::getChangedBySubscriptions($cSubscription) as $eSubscriptionPaymentChanged) {
			$changed[$eSubscriptionPaymentChanged['id']] = [$eSubscriptionPaymentChanged['amountWritten'], $eSubscriptionPaymentChanged['amount']];
		}

		$this->assertEquals([$eSubscriptionPayment['id'] => [156.75, 156.98]], $changed, 'la reprise ne retrouve pas l\'échéance restée à 156,75 €');

		SubscriptionPaymentLib::recalculateBySubscriptions($cSubscription);

		$this->assertEquals(156.98, SubscriptionPayment::model()->select(['amount'])->whereId($eSubscriptionPayment['id'])->get()['amount'], 'la reprise n\'écrit pas 156,98 €');
		$this->assertTrue(SubscriptionPaymentLib::getChangedBySubscriptions($cSubscription)->empty(), 'la reprise retrouve encore une échéance une fois jouée');

	}

	/**
	 * Sept dates à 3,335 €, réglées à la distribution : 7 × 3,34 € = 23,38 €, du formulaire aux
	 * échéances, et la multiplication s'affiche puisqu'elle retombe sur le montant.
	 */
	public function testTheSaleSaysTheSameCentFromTheFormToTheInstalments(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(7, self::PRICE);

		$money = \util\TextUi::money(23.38);
		$calculation = '&nbsp;×&nbsp;'.\util\TextUi::money(3.34);

		$this->assertTrue(str_contains($this->subscribeFormAsPage($eStructureAmap, $eContract, FALSE), '<span class="amap-subscription-kept-amount">'.$money.'</span>'), 'la ligne du montant ne s\'ouvre pas sur la somme des dates');

		// Aucune absence : les 7 dates sont retenues, et le compteur sort.
		$this->tune($eContract, ['absencesMax' => 0]);

		$form = $this->subscribeFormAsPage($eStructureAmap, $eContract, FALSE);

		$this->assertTrue(str_contains($form, '<span id="subscription-counter-amount">'.$money.'</span>'), 'le compteur ne s\'ouvre pas sur la somme des dates');
		$this->assertFalse(str_contains($form, '23,345') or str_contains($form, \util\TextUi::money(23.35)), 'le formulaire montre la saison arrondie d\'un bloc');

		$eCustomer = $this->customer($eStructureAmap, 'Noé', $this->getUser($this->userEmployee));
		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

		$this->connect($this->userEmployee);

		$eSubscriptionPlanned = $this->planned($input);

		$this->assertEquals(23.38, $eSubscriptionPlanned['amountShown'], 'l\'aperçu n\'annonce pas la somme des dates');

		$this->connect($this->userProducer);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);

		$recordProducer = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), TRUE);

		$this->assertTrue(str_contains($recordProducer, \util\TextUi::money(3.34)) and str_contains($recordProducer, $money), 'la fiche du brouillon côté producteur ne dit pas 3,34 € et 23,38 €');
		$this->assertTrue(str_contains($this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE), $calculation), 'la tuile du brouillon perd une multiplication qui retombe sur son montant');
		$panel = $this->signPanel($eSubscription);

		$this->assertTrue(str_contains($panel, '<b>'.$money.'</b>') and str_contains($panel, $calculation), 'le panneau de signature ne dit pas 7 paniers à 3,34 €, soit 23,38 €');

		SubscriptionLib::sign($eSubscription, $this->consent());

		$this->assertTrue(str_contains($this->engagement($eSubscription), '7&nbsp;×&nbsp;'.\util\TextUi::money(3.34).' = <b>'.$money.'</b>'), 'le document d\'engagement ne dit pas 7 × 3,34 € = 23,38 €');

		[, $text, $html] = MailUi::getSubscriptionSignedMail(SubscriptionLib::getForMail($eSubscription));

		foreach(['texte' => $text, 'HTML' => $html] as $format => $mail) {
			$this->assertTrue(str_contains($mail, $money), 'le courriel de signature en '.$format.' ne dit pas 23,38 €');
		}

		$this->connect(self::USER);

		$data = $this->viewData('adherent/'.$eCustomer['id']);

		$this->assertTrue(str_contains(new CustomerUi()->getOneTabs($data->e, $data->duties), $money), 'la fiche de l\'adhérent au bureau ne dit pas 23,38 €');

		$this->assertEquals(23.38, round(array_sum(SubscriptionPayment::model()->whereSubscription($eSubscription)->getColumn('amount')), 2), 'la signature n\'écrit pas les échéances que l\'aperçu annonçait');

	}

	/**
	 * Une formule à 2,80 € le kilo, 1,33 kg la distribution, soit 3,724 € : six dates réglées à la
	 * distribution valent 6 × 3,72 € = 22,32 €, et non 22,34 €, l'arrondi de 22,344 €.
	 */
	public function testAThousandthQuantityIsPaidDateByDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , $ePoint, $cDistribution] = $this->scene(6, 3.5);

		$eProductQuantity = $this->formulaOf($eContract, 2.8, 1.33);

		$eCustomer = $this->customer($eStructureAmap, 'Lou', $this->getUser($this->userEmployee));
		$input = $this->post($eContract, $eCustomer, $eProductQuantity, $ePoint, $cDistribution->getIds());

		$this->connect($this->userEmployee);

		$this->assertEquals(22.32, $this->planned($input)['amountShown'], 'l\'aperçu n\'annonce pas six dates à 3,72 €');

		$this->connect($this->userProducer);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);
		SubscriptionLib::sign($eSubscription, $this->consent());

		$this->assertEquals(1.33, SubscriptionLib::getById($eSubscription['id'], ['number'])['number'], 'témoin : la quantité figée n\'est pas 1,33 kg, ce test ne prouve donc rien');
		$this->assertTrue(str_contains($this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), TRUE), '<b>'.\util\TextUi::money(22.32).'</b>'), 'la fiche ne dit pas 22,32 €');
		$this->assertEquals(22.32, round(array_sum(SubscriptionPayment::model()->whereSubscription($eSubscription)->getColumn('amount')), 2), 'les échéances écrites ne valent pas six dates à 3,72 €');

	}

	/**
	 * Le premier rendu de celui qui inscrit : quatre dates à 5,0025 € réglées à la distribution valent
	 * 4 × 5,00 € = 20,00 €, et le calcul reste sous le montant du contrat puisqu'il retombe sur lui.
	 */
	public function testTheFiguresOfTheOneWhoEnrollsSumTheDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene(4, 5.0025);

		$this->connect($this->userProducer);

		$eSubscription = $this->subscribeFigures($eStructureAmap, $eContract, TRUE);

		$this->assertEquals(5.00, $eSubscription['amountDistributionShown'], 'le prix de la distribution ne vaut pas 5,00 €');
		$this->assertEquals(20.00, $eSubscription['share']['contract'], 'le montant du contrat ne vaut pas 4 × 5,00 €');
		$this->assertTrue($eSubscription['calculationShown'], 'le calcul se cache alors qu\'il retombe sur le montant');

	}

	/**
	 * Huit dates à 4,125 € réglées à la distribution valent 8 × 4,13 € = 33,04 € : une absence déduite,
	 * deux dates annulées, deux paniers livrés au retrait de l'adhérent comptent chacun 4,13 €.
	 */
	public function testADateTakenOutTakesItsCent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(8, 4.125);

		$this->tune($eContract, ['absence' => Contract::DEDUCT]);

		$eCustomer = $this->customer($eStructureAmap, 'Noé');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionOther = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Lou'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals(33.04, $this->amountShown($eSubscription), 'témoin : huit dates à 4,125 € ne valent pas 33,04 €, ce test ne prouve donc rien');

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($this->nth($cDistribution, 1))
			->get();

		$action = $this->executePageAction('amap/subscriptionDistribution:absent', ['id' => $eSubscriptionDistribution['id']], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$panel = new SubscriptionDistributionUi()->absent($data->e, $data->absencesAllowed, $data->absencesLeft, $data->amountDeducted, $data->forOther, $data->dutyMode)->body;

		$this->assertTrue(str_contains($panel, \util\TextUi::money(4.13)), 'le panneau d\'absence ne dit pas que la souscription perd 4,13 €');

		SubscriptionDistributionLib::absent($eSubscriptionDistribution, ['postponedTo' => '']);

		$this->assertEquals(28.91, $this->amountShown($eSubscription), 'l\'absence ne retire pas 4,13 € à la saison');

		$cDistributionCanceled = Distribution::model()
			->select(['id', 'shopDate' => ['deliveryDate']])
			->whereId('IN', [$this->nth($cDistribution, 2)['id'], $this->nth($cDistribution, 3)['id']])
			->getCollection(NULL, NULL, 'id');

		$deducted = [];

		foreach(SubscriptionDistributionLib::prepareDeductedByDistributions($cDistributionCanceled) as $eSubscriptionDistributionCanceled) {
			if($eSubscriptionDistributionCanceled['subscription']->is($eSubscriptionOther)) {
				$deducted[] = $eSubscriptionDistributionCanceled['amountDeducted'];
			}
		}

		$this->assertEquals([4.13, 4.13], $deducted, 'deux dates annulées ne retirent pas chacune 4,13 €');

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 2)).' 08:00:00');

		$this->connect(self::USER);

		$data = $this->viewData('amap/customer:retire', ['id' => $eCustomer['id']]);

		$this->assertEquals(1, $data->e['cSubscriptionRunning']->first()['delivered'], 'témoin : un panier n\'est pas livré, l\'autre étant absent, ce test ne prouve donc rien');
		$this->assertTrue(str_contains(new CustomerUi()->retire($eStructureAmap, $data->e)->body, '1&nbsp;×&nbsp;'.\util\TextUi::money(4.13)), 'le retrait ne dit pas le panier livré à 4,13 €');

	}

	/**
	 * Le contrat réglé à la distribution, avec une formule à 3,331 € : ses conditions disent
	 * 7 × 3,33 € = 23,31 €, et sa grille compte chaque date de l'adhérent 3,33 €.
	 */
	public function testTheContractSaysTheSumOfItsDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(7, 3.331);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$eContractRead = ContractLib::getByProducerAndId($this->producer($eContract), $eContract['id']);
		ContractLib::prepareSettings($eContractRead);
		$eContractRead['cSubscription'] = SubscriptionLib::getByContract($eContractRead);
		SubscriptionDistributionLib::fillPeriod($eContractRead);

		$amounts = $eContractRead['cSubscription'][$eSubscription['id']]['cSubscriptionDistribution']->getColumn('amount');

		$this->assertEquals(array_fill(0, 7, 3.33), array_values($amounts), 'la grille du contrat ne compte pas chaque date 3,33 €');

		$path = 'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'];

		$subscriptions = $this->renderView($path, 'amap/contract', '/ferme/{id}/amap/{amap}/contrats/{contract@int}');

		$this->assertTrue(str_contains($subscriptions, \util\TextUi::money(3.33)) and str_contains($subscriptions, '<b>'.\util\TextUi::money(23.31).'</b>'), 'les conditions du contrat ne disent pas 7 × 3,33 €');

	}

	private function assertSeason(string $paymentMode, float $expected): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(self::DISTRIBUTIONS, self::PRICE);

		$this->assertEquals(self::DISTRIBUTIONS, $cDistribution->count(), 'témoin : la saison n\'a pas 47 distributions');

		// Sans `build()`, qui ne vérifierait ici que l'appartenance des valeurs à leur enum : le décor
		// veut un mode de règlement du contrat, pas le formulaire des réglages.
		$values = match($paymentMode) {
			Contract::SALE, Contract::WALLET => ['paymentMode' => $paymentMode],
			Contract::INVOICE => ['paymentMode' => $paymentMode, 'invoicing' => Contract::MONTHLY],
			Contract::SCHEDULE => ['paymentMode' => $paymentMode, 'paymentDates' => [$this->day(10), $this->day(20), $this->day(30)]]
		};

		$this->tune($eContract, $values);

		$eCustomer = $this->customer($eStructureAmap, 'Gaëlle');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->assertEquals(self::PRICE, SubscriptionLib::getById($eSubscription['id'], ['unitPrice'])['unitPrice'], 'témoin : le prix figé n\'est pas 3,335 €, ce test ne prouve donc rien');

		$money = \util\TextUi::money($expected);
		$moneyOther = \util\TextUi::money(($expected === 156.98) ? 156.75 : 156.98);

		$record = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), TRUE);

		$this->assertTrue(str_contains($record, $money), 'en '.$paymentMode.', la fiche ne dit pas '.$money);
		$this->assertFalse(str_contains($record, $moneyOther), 'en '.$paymentMode.', la fiche dit '.$moneyOther);

		$cards = $this->contractCards($eStructureAmap, $eCustomer);

		$this->assertTrue(
			str_contains($cards, $money),
			'en '.$paymentMode.', la carte de « Mes contrats » ne dit pas '.$money
		);

		$this->assertEquals($expected, $this->subscribeFigures($eStructureAmap, $eContract, FALSE)['amountShown'], 'en '.$paymentMode.', le formulaire de souscription n\'annonce pas '.$money);

		$eContractRead = ContractLib::getById($eContract['id']);
		$eContractRead['cDistribution'] = ContractLib::getDistributionsByContract($eContractRead);
		$eContractRead['cContractProduct'] = ContractProductLib::getByContract($eContractRead);
		ContractProductLib::applyPrices($eContractRead['cContractProduct']);
		ContractProductLib::fillAmounts($eContractRead);

		$this->assertEquals($expected, $eContractRead['cContractProduct']->first()['amountByPeriodShown'], 'en '.$paymentMode.', les conditions du contrat ne disent pas '.$money.' pour la saison');

		$payments = SubscriptionPayment::model()
			->whereSubscription($eSubscription)
			->getColumn('amount');

		if(in_array($paymentMode, [Contract::WALLET, Contract::INVOICE], TRUE)) {
			$this->assertEquals([], $payments, 'en '.$paymentMode.', la souscription reçoit des échéances');
		} else {
			$this->assertEquals($expected, round(array_sum($payments), 2), 'en '.$paymentMode.', les échéances écrites ne se partagent pas '.$money);
		}

	}

	/** Le montant de la saison, lu comme la fiche le lit. */
	private function amountShown(Subscription $eSubscription): float {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

		SubscriptionDistributionLib::fillInContract($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));
		SubscriptionLib::fillAmounts($eSubscriptionRead, $eSubscriptionRead['keptInContract'], $eSubscriptionRead['absentInContract']);

		return $eSubscriptionRead['amountShown'];

	}

	/** La souscription que la route d'un geste du formulaire chiffre, sans l'écrire. */
	private function planned(array $input): Subscription {

		$action = $this->executePageAction('amap/subscription:planned', $input);

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('le geste ne rend pas sa vue ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eSubscription;

	}

	/** Le panneau de signature, préparé par sa route et rendu comme sa vue le rend. */
	private function signPanel(Subscription $eSubscription): string {

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/subscription:sign', ['id' => $eSubscription['id']], 'GET'));

		return new SubscriptionUi()->sign($data->e, $data->counts, $data->placeFreeFrom)->body;

	}

	/** Une formule de ce contrat, au prix et à la quantité donnés, dans le catalogue que le décor emploie. */
	private function formulaOf(Contract $eContract, float $price, float $number): \product\Product {

		$eCatalog = ContractProductLib::getByContract($eContract)->first()['catalog'];

		$eProduct = $this->product($price);

		$this->offer($eCatalog, $eProduct);
		$this->line($eContract, $eProduct, $eCatalog, $number);

		return $eProduct;

	}

}
?>
