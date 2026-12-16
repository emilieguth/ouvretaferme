<?php
namespace amap;

/**
 * La grille d'une commande par date dit le montant de chaque date et ferme sur une rangée « Total ».
 *
 * Ce qui s'y prouve :
 * 1. l'adhérent lit sa commande dans la grille, sans tuiles : chaque date à zéro au premier rendu,
 *    puis la réponse de chaque geste réécrit le montant de chaque date et la rangée « Total » ;
 * 2. le montant d'une date est la somme exacte de ses cases, et celui de la rangée « Total » le
 *    montant du contrat, jamais la somme des dates arrondies chacune pour elle-même ;
 * 3. la reconduction, qui recopie ses cases au premier rendu, chiffre déjà chaque date ;
 * 4. une section du formulaire de plusieurs contrats réécrit les chiffres de sa seule grille, sous
 *    l'identifiant de son contrat ;
 * 5. celui qui inscrit garde sa tuile du montant à côté de la grille chiffrée ;
 * 6. sur la fiche, une date retirée n'a pas de montant et ne compte ni au montant ni aux quantités de
 *    la rangée « Total » ;
 * 7. une case refusée remplace par un tiret le montant de sa date, la quantité de son produit et le
 *    montant de la rangée « Total », et les autres dates gardent le leur ;
 * 8. il en va de même pour chaque refus qu'un adhérent provoque sans forger d'envoi : une case hors des
 *    bornes de son produit, une consigne seule à une date, une date close dont l'écran a changé la case.
 *
 * Une case de 0,4 à 2,51 € vaut 1,004 € : deux dates valent 2,008 €, soit 2,01 €, quand la somme des
 * deux dates arrondies ferait 2,00 €.
 *
 * Décor : `SubscriptionFixtureTest`, le contrat de la scène passé en commande par date.
 *
 * Lancement : dev/test package=amap file=SubscriptionOrderAmount
 */
class SubscriptionOrderAmountTest extends SubscriptionFixtureTest {

	const PRICE = 2.51;

	public function testTheMemberReadsEachDateAndTheTotalInTheGrid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3, self::PRICE);
		[$eProductSecond] = $this->orderByDate($eStructureAmap, $eContract);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		$path = 'amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire';
		$form = $this->renderAdherentView($path, 'amap/subscription', '/amap/{id@int}/contrats/{contract@int}/souscrire');

		$this->assertEquals(array_fill_keys($cDistribution->getIds(), 0.0), $this->viewData($path)->eSubscription['amountsByDistribution'], 'le premier rendu ne chiffre pas chaque date de la grille à zéro');
		$this->assertFalse(str_contains($form, 'id="subscription-figures"'), 'l\'adhérent lit encore les tuiles de la commande au-dessus de sa grille');

		foreach($cDistribution as $eDistribution) {
			$this->assertTrue(str_contains($form, 'id="subscription-order-amount-'.$eDistribution['id'].'"'), 'une date de la grille n\'a pas de cellule « Montant »');
		}

		$this->assertTrue(str_contains($form, 'id="subscription-order-total"'), 'la grille ne ferme pas sur la rangée « Total »');

		[$eDistributionFirst, $eDistributionSecond, $eDistributionThird] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1), $this->nth($cDistribution, 2)];

		$input = $this->postGrid($eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '0.4',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '0.4'
		]);

		$eSubscription = $this->plannedData($input)->eSubscription;

		$this->assertEquals([
			$eDistributionFirst['id'] => 1.004,
			$eDistributionSecond['id'] => 1.004,
			$eDistributionThird['id'] => 0.0
		], $eSubscription['amountsByDistribution'], 'une date ne vaut pas la somme exacte de ses cases');
		$this->assertEquals([$eProduct['id'] => 0.8], $eSubscription['numbersByProduct'], 'la rangée « Total » ne compte pas la quantité de chaque produit');
		$this->assertEquals(2.01, $eSubscription['amountShown'], 'témoin : le montant du contrat n\'est plus 2,008 € arrondi');

		$response = $this->renderPlanned($input);

		$this->assertTrue(in_array(['#subscription-order-amount-'.$eDistributionFirst['id'], 'innerHtml', SubscriptionUi::getOrderAmount(1.004)], $response, TRUE), 'la réponse ne réécrit pas le montant d\'une date');
		$this->assertTrue(in_array(['#subscription-order-amount-'.$eDistributionThird['id'], 'innerHtml', SubscriptionUi::getOrderAmount(0.0)], $response, TRUE), 'la réponse ne remet pas à zéro une date qui ne commande rien');
		$this->assertTrue(in_array(['#subscription-order-total', 'outerHtml', new SubscriptionUi()->getOrderTotal($eSubscription['cContractProductOffered'], [$eProduct['id'] => 0.8], 2.01)], $response, TRUE), 'la rangée « Total » ne dit pas le montant du contrat');
		$this->assertFalse(in_array('#subscription-figure-amount', array_column($response, 0), TRUE), 'la réponse réécrit une tuile que l\'adhérent n\'a plus');
		$this->assertTrue($eSubscription['cContractProductOffered']->offsetExists($eProductSecond['id']), 'témoin : le second produit n\'est plus proposé, la rangée « Total » n\'a plus de colonne à zéro');

	}

	public function testARenewalPricesItsCopiedCasesAtFirstRender(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, , $cDistribution] = $this->scene(3, self::PRICE);
		[$eProductSecond] = $this->orderByDate($eStructureAmap, $eContract);

		[$eDistributionFirst, $eDistributionSecond, $eDistributionThird] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1), $this->nth($cDistribution, 2)];

		// Les cases que `SubscriptionLib::prepareContinuation()` recopie de la saison reprise, sans
		// passer par le geste qui chiffre la grille.
		$eSubscriptionFrom = $this->newSubscription($eStructureAmap, $eContract);

		SubscriptionDistributionProductLib::prepareBySubscription($eSubscriptionFrom, SubscriptionLib::getRemaining($eSubscriptionFrom), ['number' => [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '0.4',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '0.4',
			$eDistributionSecond['id'].'_'.$eProductSecond['id'] => '1'
		]]);

		$eSubscription = $this->newSubscription($eStructureAmap, $eContract);
		$eSubscription['cSubscriptionDistributionProduct'] = $eSubscriptionFrom['cSubscriptionDistributionProduct'];

		[, $cDistributionOrderable] = SubscriptionLib::getDistributionsNew($eSubscription);

		SubscriptionLib::prepareAmountsNew($eSubscription, SubscriptionLib::getKeptDefault($eContract, $cDistributionOrderable, SubscriptionLib::getAbsencesBefore($eSubscription)), FALSE);

		$this->assertEquals([
			$eDistributionFirst['id'] => 1.004,
			$eDistributionSecond['id'] => 6.004,
			$eDistributionThird['id'] => 0.0
		], $eSubscription['amountsByDistribution'], 'le premier rendu d\'une reconduction ne chiffre pas les dates qu\'il recopie');
		$this->assertEquals([$eProduct['id'] => 0.8, $eProductSecond['id'] => 1.0], $eSubscription['numbersByProduct'], 'le premier rendu d\'une reconduction ne compte pas ses quantités');
		$this->assertEquals(7.01, $eSubscription['amountShown'], 'témoin : le montant de la reconduction n\'est plus 7,008 € arrondi');

	}

	public function testASectionOfTheSelectionRewritesItsOwnGrid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3, self::PRICE);
		$this->orderByDate($eStructureAmap, $eContract);

		$this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		$contract = $eContract['id'];
		$eDistributionFirst = $this->nth($cDistribution, 0);

		$input = [
			'section' => $contract,
			'shopPoint' => [$contract => $ePoint['id']],
			'number' => [$contract => [$eDistributionFirst['id'].'_'.$eProduct['id'] => '0.4']]
		];

		$response = $this->renderPlanned($input, 'plannedSelection');

		$this->assertTrue(in_array([
			'#'.SubscriptionUi::getSelectionId($contract, 'order-amount-'.$eDistributionFirst['id']),
			'innerHtml',
			SubscriptionUi::getOrderAmount(1.004)
		], $response, TRUE), 'la section ne réécrit pas le montant d\'une date sous l\'identifiant de son contrat');
		$this->assertTrue(in_array('#'.SubscriptionUi::getSelectionId($contract, 'order-total'), array_column($response, 0), TRUE), 'la section ne réécrit pas la rangée « Total » de sa grille');
		$this->assertFalse(in_array('#subscription-order-total', array_column($response, 0), TRUE), 'la section réécrit la rangée « Total » du formulaire d\'un seul contrat');

	}

	public function testTheOneWhoEnrollsKeepsHisAmountTile(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3, self::PRICE);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eDistributionFirst = $this->nth($cDistribution, 0);

		$this->connect($this->userProducer);

		$response = $this->renderPlanned($this->postGrid($eContract, $eCustomer, $ePoint, [$eDistributionFirst['id'].'_'.$eProduct['id'] => '0.4']), 'plannedEnroll');

		$this->assertTrue(in_array(['#subscription-figure-amount', 'innerHtml', \util\TextUi::money(1.0)], $response, TRUE), 'celui qui inscrit perd la tuile du montant');
		$this->assertTrue(in_array(['#subscription-order-amount-'.$eDistributionFirst['id'], 'innerHtml', SubscriptionUi::getOrderAmount(1.004)], $response, TRUE), 'la grille de celui qui inscrit ne chiffre pas ses dates');

	}

	public function testTheRecordLeavesAWithdrawnDateWithoutAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3, self::PRICE);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		[$eDistributionFirst, $eDistributionSecond] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '0.4',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '2'
		]);

		$eSubscriptionBefore = SubscriptionLib::getById($eSubscription['id']);
		$this->subscriptionRecord($eSubscriptionBefore, TRUE);

		$this->assertEquals(5.02, $eSubscriptionBefore['amountsByDistribution'][$eDistributionSecond['id']], 'témoin : la fiche ne chiffre pas une date qui reste au contrat');

		// Le producteur annule sa livraison de la seconde date : la date reste au calendrier du contrat,
		// elle sort de celui de l'adhérent.
		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/index:doCancelDelivery', [
			'id' => $eContract['producer']['producer']['id'],
			'producer' => $eContract['producer']['id'],
			'distribution' => $eDistributionSecond['id'],
			'message' => ''
		]), 'témoin : le producteur n\'annule plus sa livraison');

		$this->connect(self::USER);

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);
		$html = $this->subscriptionRecord($eSubscriptionRead, TRUE);

		$this->assertFalse(isset($eSubscriptionRead['amountsByDistribution'][$eDistributionSecond['id']]), 'une date retirée a un montant');
		$this->assertEquals(1.004, $eSubscriptionRead['amountsByDistribution'][$eDistributionFirst['id']], 'la fiche ne chiffre plus la date qui reste à la somme exacte de ses cases');
		$this->assertFalse(str_contains($html, 'id="subscription-order-amount-'.$eDistributionSecond['id'].'"'), 'une date retirée a une cellule « Montant »');
		$this->assertTrue(str_contains($html, 'id="subscription-order-amount-'.$eDistributionFirst['id'].'"'), 'la fiche n\'a plus de cellule « Montant » pour la date qui reste');
		$this->assertEquals([$eProduct['id'] => 0.4], $eSubscriptionRead['numbersByProduct'], 'la rangée « Total » compte les cases d\'une date retirée');
		$this->assertEquals(1.0, $eSubscriptionRead['amountShown'], 'témoin : le montant de la fiche compte encore la date retirée');

	}

	public function testARefusedCaseDashesOnlyItsDateAndItsProduct(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3, self::PRICE);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$this->connect($this->userProducer);

		[$eDistributionFirst, $eDistributionSecond, $eDistributionThird] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1), $this->nth($cDistribution, 2)];

		// La première date porte la case refusée et une case juste d'un autre produit, la deuxième une
		// case juste du produit refusé.
		$input = $this->postGrid($eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '-2',
			$eDistributionFirst['id'].'_'.$eProductSecond['id'] => '1',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '1'
		]);

		$data = $this->plannedData($input, 'plannedEnroll');

		$this->assertTrue($data->fw instanceof \FailWatch, 'témoin : une quantité négative passe');
		$this->assertEquals([
			$eDistributionFirst['id'] => NULL,
			$eDistributionSecond['id'] => self::PRICE,
			$eDistributionThird['id'] => 0.0
		], $data->eSubscription['amountsByDistribution'], 'une case refusée ne vide que le montant de sa date');
		$numbers = $data->eSubscription['numbersByProduct'];
		ksort($numbers);

		$this->assertEquals([$eProduct['id'] => NULL, $eProductSecond['id'] => 1.0], $numbers, 'une case refusée ne vide que la quantité de son produit');
		$this->assertEquals(NULL, $data->eSubscription['amountShown'], 'témoin : le montant du contrat se chiffre sans la case refusée');

		$response = $this->renderPlanned($input, 'plannedEnroll');

		$this->assertTrue(in_array(['#subscription-order-amount-'.$eDistributionFirst['id'], 'innerHtml', SubscriptionUi::getOrderAmount(NULL)], $response, TRUE), 'la date de la case refusée garde un montant');
		$this->assertTrue(in_array(['#subscription-order-amount-'.$eDistributionSecond['id'], 'innerHtml', SubscriptionUi::getOrderAmount(self::PRICE)], $response, TRUE), 'la date juste à côté d\'une case refusée perd son montant');
		$this->assertTrue(in_array(['#subscription-order-total', 'outerHtml', new SubscriptionUi()->getOrderTotal($data->eSubscription['cContractProductOffered'], [$eProduct['id'] => NULL, $eProductSecond['id'] => 1.0], NULL)], $response, TRUE), 'la rangée « Total » ne met pas le tiret sous le seul produit refusé et sous le montant');

	}

	public function testACaseOutsideItsBoundsDashesOnlyItsDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3, self::PRICE);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eContractProduct = ContractProductLib::getByContract($eContract)->find(fn(ContractProduct $eContractProduct) => $eContractProduct['product']->is($eProduct), limit: 1);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doUpdateProduct', [
			'id' => $eContractProduct['id'],
			'orderMin' => '2',
			'orderMax' => '4'
		]), 'témoin : les bornes du produit ne s\'enregistrent pas');

		$this->connect($this->userProducer);

		[$eDistributionFirst, $eDistributionSecond, $eDistributionThird] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1), $this->nth($cDistribution, 2)];

		$data = $this->plannedData($this->postGrid($eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '1',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '3'
		]), 'plannedEnroll');

		$this->assertTrue($data->fw instanceof \FailWatch, 'témoin : une case sous le minimum passe');
		$this->assertEquals([
			$eDistributionFirst['id'] => NULL,
			$eDistributionSecond['id'] => round(3 * self::PRICE, 2),
			$eDistributionThird['id'] => 0.0
		], $data->eSubscription['amountsByDistribution'], 'une case hors des bornes ne vide pas le seul montant de sa date');
		$this->assertEquals([$eProduct['id'] => NULL], $data->eSubscription['numbersByProduct'], 'une case hors des bornes laisse la quantité de son produit dans la rangée « Total »');

	}

	public function testADepositAloneOnADateDashesOnlyThatDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3, self::PRICE);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eProductDeposit = $this->formula($eContract, -1.0);

		$this->connect($this->userProducer);

		[$eDistributionFirst, $eDistributionSecond, $eDistributionThird] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1), $this->nth($cDistribution, 2)];

		// La consigne rendue à la première date passe, son panier la couvre. Seule à la deuxième, elle
		// passerait le total de la date sous zéro.
		$data = $this->plannedData($this->postGrid($eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '2',
			$eDistributionFirst['id'].'_'.$eProductDeposit['id'] => '1',
			$eDistributionSecond['id'].'_'.$eProductDeposit['id'] => '1',
			$eDistributionThird['id'].'_'.$eProduct['id'] => '1'
		]), 'plannedEnroll');

		$this->assertTrue($data->fw instanceof \FailWatch, 'témoin : une consigne seule à une date passe');
		$this->assertEquals([
			$eDistributionFirst['id'] => round(2 * self::PRICE - 1.0, 2),
			$eDistributionSecond['id'] => NULL,
			$eDistributionThird['id'] => self::PRICE
		], $data->eSubscription['amountsByDistribution'], 'une consigne seule ne vide pas le seul montant de sa date');

		$numbers = $data->eSubscription['numbersByProduct'];
		ksort($numbers);

		$expected = [$eProduct['id'] => 3.0, $eProductDeposit['id'] => NULL];
		ksort($expected);

		$this->assertEquals($expected, $numbers, 'une consigne seule ne vide pas la seule quantité de la consigne dans la rangée « Total »');

	}

	public function testAClosedDateChangedByTheScreenDashesOnlyThatDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3, self::PRICE);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		[$eDistributionFirst, $eDistributionSecond, $eDistributionThird] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1), $this->nth($cDistribution, 2)];

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '2',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '1'
		]);

		// La vente de la deuxième date naît pendant que la fiche est ouverte : la fiche poste encore sa
		// case, changée.
		SaleLib::createByDistribution($this->producer($eContract), $eDistributionSecond);

		$data = $this->plannedData(['id' => $eSubscription['id'], 'number' => [
			$eDistributionFirst['id'].'_'.$eProduct['id'] => '2',
			$eDistributionSecond['id'].'_'.$eProduct['id'] => '5'
		]], 'plannedOrder');

		$this->assertTrue($data->fw instanceof \FailWatch, 'témoin : une date close accepte une case changée');
		$this->assertEquals([
			$eDistributionFirst['id'] => round(2 * self::PRICE, 2),
			$eDistributionSecond['id'] => NULL,
			$eDistributionThird['id'] => 0.0
		], $data->eSubscription['amountsByDistribution'], 'une date close changée ne vide pas le seul montant de sa date');
		$this->assertEquals([$eProduct['id'] => NULL], $data->eSubscription['numbersByProduct'], 'une date close changée laisse la quantité de son produit dans la rangée « Total »');

	}

	/** Une souscription neuve sur ce contrat, préparée comme la page de souscription la prépare. */
	private function newSubscription(\structure\Structure $eStructureAmap, Contract $eContract): Subscription {

		$eSubscription = SubscriptionLib::getNew($eContract);
		$eSubscription['customer'] = $this->customer($eStructureAmap, 'Élise');
		$eSubscription['forOther'] = FALSE;

		SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);

		return $eSubscription;

	}

}
?>
