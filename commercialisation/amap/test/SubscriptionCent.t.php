<?php
namespace amap;

/**
 * G10-15b : un montant s'affiche au centime partout où une souscription se lit.
 *
 * Ce qui s'y prouve :
 * 1. le prix d'une distribution tiré d'un prix au millième se dit au centime, sur la fiche d'un
 *    brouillon, dans le panneau de signature, en tête de la fiche signée et sur sa carte ;
 * 2. un calcul « paniers × prix » qui ne retombe pas sur le montant au centime ne s'affiche pas,
 *    sur la fiche, dans le panneau, sur le document d'engagement et dans le retrait du bureau ; un
 *    calcul juste reste ;
 * 3. le document d'engagement, le courriel de signature et la fiche de l'adhérent côté bureau
 *    disent le montant que la facture portera ;
 * 4. la fiche d'une commande déjà écrite redemande son montant au serveur à chaque case, qui le
 *    chiffre comme l'enregistrement l'écrira, sans rien écrire, par la porte de l'enregistrement.
 *
 * Sept dates à 3,335 € valent 23,345 €, que la facture arrondit à 23,35 € ; 7 × 3,34 € en font
 * 23,38.
 *
 * Lancement : dev/test package=amap file=SubscriptionCent
 */
class SubscriptionCentTest extends SubscriptionFixtureTest {

	const PRICE_THOUSANDTH = 3.335;
	const PRICE_CENT = 3.5;

	/**
	 * Réglée sur facture, la saison se chiffre d'un bloc et s'arrondit une fois, ce que les preuves de
	 * ce test lisent. Réglée à la distribution, par la cagnotte ou par l'échéancier, elle sommerait
	 * des dates au centime (G11-03b, `SubscriptionSeasonByDate`).
	 */
	protected function scene(int $weeks = 8, float $privatePrice = 3.5): array {

		$scene = parent::scene($weeks, $privatePrice);

		$this->tune($scene[1], ['paymentMode' => Contract::INVOICE, 'invoicing' => Contract::MONTHLY]);

		return $scene;

	}

	public function testTheDraftAndItsSignatureSayThePriceAtTheCent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(7, self::PRICE_THOUSANDTH);

		$eCustomer = $this->customer($eStructureAmap, 'Noé');

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		$this->assertEquals(self::PRICE_THOUSANDTH, SubscriptionLib::getById($eSubscription['id'], ['unitPrice'])['unitPrice'], 'témoin : le prix figé n\'est plus au millième, ce test ne prouve donc rien');

		$recordProducer = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), TRUE);

		$this->assertTrue(str_contains($recordProducer, \util\TextUi::money(3.34)), 'la fiche du brouillon côté producteur ne dit pas le prix de la distribution au centime');
		$this->assertTrue(str_contains($recordProducer, \util\TextUi::money(23.35)), 'la fiche du brouillon côté producteur ne dit pas le montant au centime');

		$recordMember = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE);

		$this->assertTrue(str_contains($recordMember, \util\TextUi::money(23.35)), 'la tuile du brouillon ne dit pas le montant au centime');
		$this->assertEquals(0, preg_match('/×(?: |&nbsp;)'.preg_quote(\util\TextUi::money(3.34), '/').'/', $recordMember), 'la tuile du brouillon garde un calcul qui ne retombe pas sur son montant');

		foreach([$recordProducer, $recordMember] as $record) {
			$this->assertFalse(str_contains($record, '3,335') or str_contains($record, '23,345'), 'la fiche du brouillon montre un millième');
		}

		$panel = $this->signPanel($eSubscription);

		$this->assertTrue(str_contains($panel, '<b>'.\util\TextUi::money(3.34).'</b>'), 'le panneau de signature ne dit pas le prix au centime');
		$this->assertFalse(str_contains($panel, '3,335') or str_contains($panel, '23,345'), 'le panneau de signature montre un millième');

	}

	public function testACalculationThatFallsRightStays(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(7, self::PRICE_CENT);

		$eCustomer = $this->customer($eStructureAmap, 'Noé');

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		$calculation = '&nbsp;×&nbsp;'.\util\TextUi::money(self::PRICE_CENT);

		$this->assertTrue(str_contains($this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE), $calculation), 'la tuile du brouillon perd un calcul juste');
		$this->assertTrue(str_contains($this->signPanel($eSubscription), $calculation), 'le panneau de signature perd un calcul juste');

		SubscriptionLib::sign($eSubscription, $this->consent());

		$this->assertTrue(str_contains($this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE), $calculation), 'la tuile de la souscription signée perd un calcul juste');
		$this->assertTrue(str_contains($this->engagement($eSubscription), '7&nbsp;×&nbsp;'.\util\TextUi::money(self::PRICE_CENT).' = <b>'.\util\TextUi::money(24.5).'</b>'), 'le document d\'engagement perd un calcul juste');

	}

	/** La fiche signée, sa carte, son document, son courriel, puis la fiche de l'adhérent au bureau. */
	public function testTheSignedSubscriptionReadsTheCentEverywhere(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(7, self::PRICE_THOUSANDTH);

		$eCustomer = $this->customer($eStructureAmap, 'Noé', $this->getUser($this->userEmployee));

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userEmployee);

		$record = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE);

		// Le calcul ne retombe pas sur le montant : le prix se lit dans la fiche qui ouvre l'écran.
		$this->assertTrue(str_contains($record, \util\TextUi::money(3.34)), 'la fiche ne dit pas le prix au centime');
		$this->assertFalse(str_contains($record, '3,335'), 'la fiche montre un millième');

		$this->assertTrue(str_contains($record, \util\TextUi::money(23.35)), 'la tuile de la souscription signée ne dit pas le montant au centime');
		$this->assertEquals(0, preg_match('/×(?: |&nbsp;)'.preg_quote(\util\TextUi::money(3.34), '/').'/', $record), 'la tuile de la souscription signée garde un calcul qui ne retombe pas sur son montant');

		$cards = $this->contractCards($eStructureAmap, $eCustomer);

		$this->assertTrue(str_contains($cards, \util\TextUi::money(3.34)), 'la carte ne dit pas le prix au centime');
		$this->assertFalse(str_contains($cards, '3,335'), 'la carte montre un millième');

		$engagement = $this->engagement($eSubscription);

		$this->assertTrue(str_contains($engagement, \util\TextUi::money(3.34)), 'le document d\'engagement ne dit pas le prix au centime');
		$this->assertTrue(str_contains($engagement, '<b>'.\util\TextUi::money(23.35).'</b>'), 'le document d\'engagement ne dit pas le montant au centime');
		// L'aiguille s'ancre sur le prix qui suit le signe : la formule du document écrit aussi un « × »
		// derrière le nom du produit, qui peut finir par un chiffre.
		$this->assertEquals(0, preg_match('/×(?: |&nbsp;)'.preg_quote(\util\TextUi::money(3.34), '/').'/', $engagement), 'le document d\'engagement garde un calcul qui ne retombe pas sur son montant');
		$this->assertFalse(str_contains($engagement, '3,335') or str_contains($engagement, '23,345'), 'le document d\'engagement montre un millième');

		[, $text, $html] = MailUi::getSubscriptionSignedMail(SubscriptionLib::getForMail($eSubscription));

		foreach(['texte' => $text, 'HTML' => $html] as $format => $mail) {
			$this->assertTrue(str_contains($mail, \util\TextUi::money(3.34)) and str_contains($mail, \util\TextUi::money(23.35)), 'le courriel de signature en '.$format.' ne dit pas le prix et le montant au centime');
			$this->assertFalse(str_contains($mail, '3,335') or str_contains($mail, '23,345'), 'le courriel de signature en '.$format.' montre un millième');
		}

		$this->connect(self::USER);

		$data = $this->viewData('adherent/'.$eCustomer['id']);
		$tabs = new CustomerUi()->getOneTabs($data->e, $data->duties);

		$this->assertTrue(str_contains($tabs, ' · '.\util\TextUi::money(23.35)), 'la fiche de l\'adhérent au bureau ne dit pas le montant au centime');
		$this->assertFalse(str_contains($tabs, '23,345'), 'la fiche de l\'adhérent au bureau montre un millième');

	}

	/** Deux paniers livrés à 3,335 € valent 6,67 €, et 2 × 3,34 € en font 6,68 : le retrait ne dit que le compte. */
	public function testTheRetirementSaysTheDeliveredCalculationOnlyWhenItFallsRight(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		foreach([[self::PRICE_THOUSANDTH, NULL], [self::PRICE_CENT, '2&nbsp;×&nbsp;'.\util\TextUi::money(self::PRICE_CENT)]] as [$price, $calculation]) {

			$this->connect(self::USER);

			[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(7, $price);

			$eCustomer = $this->customer($eStructureAmap, 'Noé');

			$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

			$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 2)).' 08:00:00');

			$this->connect(self::USER);

			$data = $this->viewData('amap/customer:retire', ['id' => $eCustomer['id']]);

			$this->assertEquals(2, $data->e['cSubscriptionRunning']->first()['delivered'], 'témoin : deux paniers ne sont pas livrés, ce test ne prouve donc rien');

			$panel = new CustomerUi()->retire($eStructureAmap, $data->e)->body;

			if($calculation === NULL) {
				// Ancrée sur le prix pour la même raison que celle du document d'engagement : le retrait
				// nomme aussi la formule, dont le « × » suit le nom du produit.
				$this->assertEquals(0, preg_match('/×(?: |&nbsp;)'.preg_quote(\util\TextUi::money(3.34), '/').'/', $panel), 'le retrait garde un calcul qui ne retombe pas sur le montant livré');
				$this->assertTrue(str_contains($panel, \util\TextUi::money(6.67)), 'le retrait ne dit pas le montant livré');
				$this->assertFalse(str_contains($panel, '3,335'), 'le retrait montre un millième');
			} else {
				$this->assertTrue(str_contains($panel, $calculation), 'le retrait perd un calcul juste');
			}

			$this->tearDown();
			$this->setUp();

		}

	}

	/**
	 * La fiche d'une commande déjà écrite : « 1.005 » kg à 2,80 € s'écrit 1,01 kg, donc 2,828 €. Le
	 * navigateur ajoutait 2,814 € au montant enregistré.
	 */
	public function testTheOrderRecordAsksTheServerForItsAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3, 2.8);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$indexFirst = $this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'];
		$indexSecond = $this->nth($cDistribution, 1)['id'].'_'.$eProduct['id'];

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [$indexFirst => '1']);

		$input = ['id' => $eSubscription['id'], 'number' => [$indexFirst => '1', $indexSecond => '1.005']];

		$data = $this->plannedOrder($input);

		$this->assertEquals(NULL, $data->fw, 'une case juste est refusée');
		$this->assertEquals(5.63, $data->eSubscription['amountShown'], 'la fiche ne chiffre pas la commande comme l\'enregistrement l\'écrira');
		// Chaque date dit sa somme exacte, et la rangée « Total » le montant du Lib, pas la somme des
		// dates arrondies : 2,80 + 2,83 = 5,63, mais c'est 5,628 qui s'arrondit.
		$this->assertEquals([
			$this->nth($cDistribution, 0)['id'] => 2.8,
			$this->nth($cDistribution, 1)['id'] => 2.828,
			$this->nth($cDistribution, 2)['id'] => 0.0
		], $data->eSubscription['amountsByDistribution'], 'une date de la fiche ne vaut pas la somme exacte de ses cases');
		$this->assertEquals([
			['#'.SubscriptionUi::getSignedAmountId(), 'innerHtml', SubscriptionUi::getSignedAmount($data->eSubscription)],
			['#subscription-amount', 'innerHtml', \util\TextUi::money(5.63)],
			['#subscription-order-amount-'.$this->nth($cDistribution, 0)['id'], 'innerHtml', SubscriptionUi::getOrderAmount(2.8)],
			['#subscription-order-amount-'.$this->nth($cDistribution, 1)['id'], 'innerHtml', SubscriptionUi::getOrderAmount(2.828)],
			['#subscription-order-amount-'.$this->nth($cDistribution, 2)['id'], 'innerHtml', SubscriptionUi::getOrderAmount(0.0)],
			['#subscription-order-total', 'outerHtml', new SubscriptionUi()->getOrderTotal($data->eSubscription['cContractProductOrder'], [$eProduct['id'] => 2.01], 5.63)]
		], $this->renderOrder($input), 'la réponse ne réécrit pas le montant de la fiche et les chiffres de sa grille');
		$this->assertEquals([$eProduct['id'] => 2.01], $data->eSubscription['numbersByProduct'], 'la rangée « Total » ne compte pas la quantité arrondie de chaque case');
		$this->assertEquals(2.8, $this->amountWritten($eSubscription), 'chiffrer la fiche a écrit la commande');

		$data = $this->plannedOrder(['number' => [$indexFirst => '1', $indexSecond => 'abc']] + $input);

		$this->assertTrue($data->fw instanceof \FailWatch, 'une case refusée passe sans message');
		$this->assertEquals(NULL, $data->eSubscription['amountShown'], 'une case refusée laisse un montant à l\'écran');
		// Seules la date et le produit de la case refusée perdent leur chiffre : la première date,
		// exacte sans elle, garde le sien.
		$this->assertEquals([
			$this->nth($cDistribution, 0)['id'] => 2.8,
			$this->nth($cDistribution, 1)['id'] => NULL,
			$this->nth($cDistribution, 2)['id'] => 0.0
		], $data->eSubscription['amountsByDistribution'], 'une case refusée ne vide pas le seul montant de sa date');
		$this->assertEquals([$eProduct['id'] => NULL], $data->eSubscription['numbersByProduct'], 'une case refusée laisse la quantité de son produit dans la rangée « Total »');
		$this->assertTrue(in_array(['#'.SubscriptionUi::getSignedAmountId(), 'innerHtml', SubscriptionUi::getSignedAmount(new Subscription(['amountShown' => NULL]))], $this->renderOrder(['number' => [$indexFirst => '1', $indexSecond => 'abc']] + $input), TRUE), 'l\'en-tête de la fiche garde ses distributions derrière un montant inconnu');

		// Le lendemain de la première date, close : sa case garde ce qu'elle porte, la fiche ne la poste plus.
		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 0)))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$this->assertEquals(8.4, $this->plannedOrder(['id' => $eSubscription['id'], 'number' => [$indexSecond => '2']])->eSubscription['amountShown'], 'une date close perd sa case dans le montant de la fiche');

	}

	public function testTheOrderRecordKeepsTheDoorOfItsRecord(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3, 2.8);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$index = $this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'];

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [$index => '1']);

		$input = ['id' => $eSubscription['id'], 'number' => [$index => '2']];

		$this->assertEquals(\ViewAction::class, $this->executePage('amap/subscription:plannedOrder', $input)[0], 'la sonde ne passe pas la porte avec le producteur : elle vise à côté');

		$this->connect($this->userEmployee);

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/subscription:plannedOrder', $input)[0], 'un tiers chiffre la commande d\'un adhérent');

	}

	public function testASeasonOfBasketsHasNoOrderToPrice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3, self::PRICE_CENT);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdateOrder'], $this->executePage('amap/subscription:plannedOrder', ['id' => $eSubscription['id']]), 'une saison de paniers se chiffre comme une commande par date');

	}

	public function testAScalarNumberIsRefusedLikeAWrongCase(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3, 2.8);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '1']);

		$data = $this->plannedOrder(['id' => $eSubscription['id'], 'number' => 'abc']);

		$this->assertTrue($data->fw instanceof \FailWatch, 'une quantité seule passe pour une grille vide');
		$this->assertEquals(NULL, $data->eSubscription['amountShown'], 'une quantité seule chiffre une grille vide à 0,00 €');

	}

	/**
	 * Huit paniers à 4,125 € valent 33,00 €, sept en valent 28,88 : une absence déduite retire 4,12 €,
	 * alors que le prix de la distribution s'arrondit à 4,13 €.
	 */
	public function testTheAbsencePanelSaysWhatTheSeasonLoses(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(8, 4.125);

		$this->tune($eContract, ['absence' => Contract::DEDUCT]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals(33.0, $this->amountWritten($eSubscription), 'témoin : huit paniers à 4,125 € ne valent pas 33,00 €, ce test ne prouve donc rien');

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($this->nth($cDistribution, 1))
			->get();

		$action = $this->executePageAction('amap/subscriptionDistribution:absent', ['id' => $eSubscriptionDistribution['id']], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$panel = new SubscriptionDistributionUi()->absent($data->e, $data->absencesAllowed, $data->absencesLeft, $data->amountDeducted, $data->forOther, $data->dutyMode)->body;

		$this->assertTrue(str_contains($panel, \util\TextUi::money(4.12)), 'le panneau d\'absence ne dit pas ce que la souscription perd');

		SubscriptionDistributionLib::absent($eSubscriptionDistribution, ['postponedTo' => '']);

		$this->assertEquals(28.88, $this->amountWritten($eSubscription), 'l\'absence ne retire pas au montant ce que le panneau annonçait');

	}

	/**
	 * Deux distributions annulées ensemble sur huit paniers à 4,125 € : la saison passe de 33,00 € à
	 * 28,88 € puis à 24,75 €, donc 4,12 € puis 4,13 € déduits, et non deux fois le prix arrondi.
	 */
	public function testTheCancelPanelDeductsWhatTheSeasonLoses(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(8, 4.125);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Lou'), $eProduct, $ePoint, $cDistribution);

		$cDistributionCanceled = Distribution::model()
			->select(['id', 'shopDate' => ['deliveryDate']])
			->whereId('IN', [$this->nth($cDistribution, 1)['id'], $this->nth($cDistribution, 2)['id']])
			->getCollection(NULL, NULL, 'id');

		$deducted = [];

		foreach(SubscriptionDistributionLib::prepareDeductedByDistributions($cDistributionCanceled) as $eSubscriptionDistribution) {
			if($eSubscriptionDistribution['subscription']->is($eSubscription)) {
				$deducted[] = $eSubscriptionDistribution['amountDeducted'];
			}
		}

		sort($deducted);

		$this->assertEquals([4.12, 4.13], $deducted, 'les deux dates annulées ne déduisent pas ce que la saison perd');

	}

	/** La carte d'une formule à 3,335 €, dans le formulaire et sur « Mes contrats », puis à côté d'une seconde. */
	public function testTheFormulaCardsSayThePriceAtTheCent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene(7, self::PRICE_THOUSANDTH);

		$form = $this->subscribeForm($eStructureAmap, $eContract, FALSE);

		$this->assertTrue(str_contains($form, \util\TextUi::money(3.34)), 'la formule seule du formulaire ne dit pas son prix au centime');

		$cContract = new \Collection([$eContract['id'] => $eContract]);

		SubscriptionLib::fillPlacesLeft($cContract);
		SubscriptionLib::fillPlaceFreeFrom($cContract);
		ContractProductLib::fillContracts($cContract);
		SubscriptionLib::fillEngagement($cContract);
		SubscriptionLib::fillSeeds($cContract);

		$card = new SubscriptionUi()->getContractsOpen($eStructureAmap, $cContract, FALSE, new Configuration(), new \Collection());

		$this->assertTrue(str_contains($card, \util\TextUi::money(3.34)), 'la carte du contrat ouvert ne dit pas le prix de la formule au centime');

		$this->formula($eContract, 4.125);

		$formFormulas = $this->subscribeForm($eStructureAmap, $eContract, FALSE);

		$this->assertTrue(str_contains($formFormulas, \util\TextUi::money(3.34)) and str_contains($formFormulas, \util\TextUi::money(4.13)), 'les formules du formulaire ne disent pas leur prix au centime');

		foreach([$form, $card, $formFormulas] as $html) {
			$this->assertEquals(0, preg_match('/[0-9],[0-9]{3,4}\x{a0}€/u', $html), 'une carte de formule montre un millième');
		}

	}

	/**
	 * Les conditions du contrat, sa fourchette, le tableau du mois et la fiche de la prochaine date de
	 * l'onglet Distributions, chez le producteur. À 3,331 €, un mois de une à neuf dates tombe au
	 * millième, quel que soit celui que l'onglet choisit.
	 */
	public function testTheContractSaysItsAmountsAtTheCent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(7, 3.331);

		$this->formula($eContract, 4.125);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		$eContractRead = ContractLib::getById($eContract['id']);
		$eContractRead['cDistribution'] = ContractLib::getDistributionsByContract($eContractRead);
		$eContractRead['cContractProduct'] = ContractProductLib::getByContract($eContractRead);
		ContractProductLib::applyPrices($eContractRead['cContractProduct']);
		ContractProductLib::fillAmounts($eContractRead);

		$amounts = array_values($eContractRead['cContractProduct']->getColumn('amountByDistributionShown'));
		sort($amounts);

		$this->assertEquals([3.33, 4.13], $amounts, 'le montant de chaque formule par distribution n\'est pas au centime');

		$path = 'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'];

		$subscriptions = $this->renderView($path, 'amap/contract', '/ferme/{id}/amap/{amap}/contrats/{contract@int}');

		$this->assertTrue((str_contains($subscriptions, \util\TextUi::money(3.33)) and str_contains($subscriptions, '<b>'.\util\TextUi::money(23.32).'</b>')), 'les conditions du contrat ne disent pas la formule au centime');

		$distributions = $this->renderView($path.'/distributions', 'amap/contract', '/ferme/{id}/amap/{amap}/contrats/{contract@int}/distributions');

		// Le montant de chaque adhérent se lit dans le panneau des ventes que la fiche de l'onglet ouvre,
		// préparé par sa route et borné au même contrat.
		$eDistributionHeld = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction($path.'/distributions', [], 'GET'))->eContract['eDistributionHeld'];

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/index:heldSales', [
			'id' => $this->structureFirst,
			'producer' => $eContract['producer']['id'],
			'distribution' => $eDistributionHeld['id'],
			'contract' => $eContract['id']
		], 'GET'));

		$sales = new DistributionUi()->getHeldSales($data->eProducer, $data->eDistribution)->body;

		$this->assertTrue(str_contains($sales, '>'.\util\TextUi::money(3.33).'<'), 'le montant d\'un adhérent du panneau des ventes n\'est pas au centime');
		$this->assertEquals(0, preg_match('/[0-9],[0-9]{3,4}\x{a0}€/u', $sales), 'le panneau des ventes montre un millième');

		foreach(['onglet Adhérents' => $subscriptions, 'onglet Distributions' => $distributions] as $tab => $html) {
			$this->assertEquals(0, preg_match('/[0-9],[0-9]{3,4}\x{a0}€/u', $html), 'l\''.$tab.' montre un millième');
		}

	}

	/** Le panneau de signature, préparé par sa route et rendu comme sa vue le rend. */
	private function signPanel(Subscription $eSubscription): string {

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/subscription:sign', ['id' => $eSubscription['id']], 'GET'));

		return new SubscriptionUi()->sign($data->e, $data->counts, $data->placeFreeFrom)->body;

	}

	/** Ce que la route d'une case de la fiche passe à sa vue, refus compris (`fw`). */
	private function plannedOrder(array $input): \stdClass {

		$action = $this->executePageAction('amap/subscription:plannedOrder', $input);

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('la case ne rend pas sa vue ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Les instructions de la réponse à une case, `[cible, méthode, html]`, celles du client mises à part. */
	private function renderOrder(array $input): array {

		$view = $this->getView('amap/subscription', 'plannedOrder');
		$template = new \AjaxTemplate();
		$template->setData($this->plannedOrder($input));

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $template->getData(), $template);

		$instructions = array_filter($template->formatInstructions(), fn(array $instruction) => $instruction[0] !== 'js');

		return array_values(array_map(fn(array $instruction) => [$instruction[1], $instruction[2][0][0], $instruction[2][0][1][0] ?? NULL], $instructions));

	}

	/** Le montant que la base porte pour cette commande, lu comme la fiche le lit. */
	private function amountWritten(Subscription $eSubscription): float {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

		SubscriptionDistributionLib::fillInContract($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));
		SubscriptionLib::fillAmounts($eSubscriptionRead, $eSubscriptionRead['keptInContract'], $eSubscriptionRead['absentInContract']);

		return $eSubscriptionRead['amountShown'];

	}

}
?>
