<?php
namespace amap;

/**
 * La boutique en ligne est une option indépendante de la commande par date : un contrat en commande
 * par date se crée, se duplique, s'ouvre et prend ses commandes que l'AMAP l'ait allumée ou non, et
 * l'option ne règle que la boutique publique.
 *
 * Ce qui s'y prouve :
 * 1. la reprise `commercialisation/amap/migration/2026-11-27-amap-boutique-en-option.php` se dit
 *    jouée et n'allume plus la boutique d'une AMAP qui prend des commandes par date ;
 * 2. la boutique s'éteint sous une commande par date ouverte, et l'interrupteur de Paramètres fait
 *    confirmer l'extinction ;
 * 3. éteinte, une commande par date se duplique, et un brouillon passe en commande par date par sa
 *    marche du type ;
 * 4. l'ouverture des commandes de l'AMAP ne retient pas les commandes d'une date, boutique éteinte
 *    ou allumée (`Distribution::isOrderOpen()`), la grille d'un contrat les prenant dès que la date
 *    existe ;
 * 5. le panneau d'une date dit ses commandes boutique éteinte quand une commande par date la couvre,
 *    sur une date qui sait que la boutique est éteinte (`hasShop`), dont l'ouverture n'ouvre rien ;
 * 6. ce panneau garde une ligne par contrat, rangée par fermeture, et marque `severalContracts` les
 *    contrats d'un producteur qui en a plusieurs sur la date, chacun à son délai, jamais celui d'un
 *    producteur seul.
 *
 * La reprise se joue dans la transaction du cas, sur toutes les configurations que la dev porte :
 * l'annulation les remet.
 *
 * Lancement : dev/test package=amap file=AmapShopOption
 */
class AmapShopOptionTest extends SubscriptionFixtureTest {

	const SCRIPT = LIME_DIRECTORY.'/commercialisation/amap/migration/2026-11-27-amap-boutique-en-option.php';

	public function testTheScriptLightsNoShop(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$script = require self::SCRIPT;

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene();

		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		$this->assertTrue($script->check(), 'la reprise neutralisée se dit à jouer');

		$script->run();

		$this->assertFalse($this->hasShop($eStructureAmap), 'la reprise allume la boutique d\'une AMAP qui prend des commandes par date');

	}

	public function testTheShopTurnsOffUnderAnOrderByDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene();

		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);
		$this->enableShop($eStructureAmap);

		$this->assertTrue(str_contains($this->renderShopSwitch($eStructureAmap), 'data-confirm='), 'l\'interrupteur ne fait pas confirmer l\'extinction');
		$this->assertEquals([], $this->turnOff($eStructureAmap), 'la boutique ne s\'éteint pas sous une commande par date ouverte');

	}

	public function testWithoutShopAnOrderByDateIsDuplicatedAndChosen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene();

		$eProducer = $this->producer($eContract);

		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		$this->assertFalse($this->hasShop($eStructureAmap), 'témoin : la boutique en ligne de l\'AMAP est allumée');
		$this->assertTrue(ContractLib::getByProducerAndId($eProducer, $eContract['id'])->acceptDuplicate(), 'sans boutique en ligne, la commande par date ne se duplique pas');

		$this->tune($eContract, ['profile' => Contract::SEASON_BASKET, 'status' => Contract::DRAFT]);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/contract:doUpdateProfile', [
			'id' => $eContract['id'],
			'profile' => Contract::ORDER_BY_DATE
		]), 'sans boutique en ligne, le brouillon ne passe pas en commande par date');
		$this->assertEquals(Contract::ORDER_BY_DATE, Contract::model()->select('profile')->whereId($eContract['id'])->get()['profile'], 'sans boutique en ligne, le type n\'est pas écrit');

	}

	/**
	 * Une date dont l'ouverture tombe demain, sous un contrat qui ferme dans deux jours : ses commandes
	 * sont ouvertes, boutique éteinte comme allumée.
	 */
	public function testTheOpeningHoldsNoOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap] = $this->scene();

		$this->setClock('2026-11-28 10:00:00');

		$eDistribution = new Distribution([
			'amap' => $eStructureAmap,
			'ordersDeadline' => '2026-11-30 12:00:00',
			'shopDate' => new \shop\Date([
				'status' => \shop\Date::ACTIVE,
				'orderStartAt' => '2026-11-29 08:00:00'
			])
		]);

		$this->assertTrue($eDistribution->isOrderOpen(), 'sans boutique en ligne, l\'ouverture de l\'AMAP retient les commandes');

		$this->enableShop($eStructureAmap);

		$this->assertTrue($eDistribution->isOrderOpen(), 'boutique en ligne allumée, l\'ouverture de l\'AMAP retient les commandes, que la grille prend déjà');

	}

	public function testTheDatePanelTellsTheOrdersByDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene();

		$this->connect(self::USER);

		$id = $this->nth($cDistribution, 2)['id'];
		$group = 'data-wrapper="orderStartAt orderEndAt"';

		[$eDistribution, $panel] = $this->renderDatePanel($id);

		$this->assertFalse(str_contains($panel, $group), 'boutique éteinte sous des paniers de saison, le panneau dit des commandes');

		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		[$eDistribution, $panel] = $this->renderDatePanel($id);

		$this->assertTrue(str_contains($panel, $group), 'boutique éteinte, le panneau tait les commandes par date de la date');
		$this->assertTrue($eDistribution['cContractOrder']->notEmpty() and $eDistribution['hasShop'] === FALSE, 'boutique éteinte, la date dit l\'ouverture de la boutique, qui n\'ouvre rien');

		$this->enableShop($eStructureAmap);

		[$eDistribution] = $this->renderDatePanel($id);

		$this->assertTrue($eDistribution['hasShop'], 'boutique allumée, la date tait l\'ouverture de la boutique');

	}

	public function testTheDatePanelNamesTheContractsOfAProducerWithSeveral(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, , $cDistribution] = $this->scene();

		$this->connect(self::USER);

		$eDistribution = $this->nth($cDistribution, 2);

		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$this->tune($eContractOther, ['profile' => Contract::ORDER_BY_DATE, 'orderDelay' => 2]);

		$eProducerAlone = $this->link($this->structureSecond);
		$this->hold($eProducerAlone, $cDistribution, ...iterator_to_array($cDistribution, FALSE));

		$eContractAlone = $this->contract(
			$eProducerAlone,
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);
		$this->tune($eContractAlone, ['profile' => Contract::ORDER_BY_DATE]);
		$this->open($eContractAlone);

		[$eDistributionRead] = $this->renderDatePanel($eDistribution['id']);

		// `cContractOrder` garde les rangs de la lecture des contrats : il se relit par identifiant.
		$cContractOrder = $eDistributionRead['cContractOrder']->find(indexByKey: 'id');

		$contracts = $cContractOrder->getIds();
		sort($contracts);

		$this->assertEquals([$eContract['id'], $eContractOther['id'], $eContractAlone['id']], $contracts, 'le panneau ne fait pas une ligne par contrat');
		$this->assertEquals($eContractOther['id'], $cContractOrder->first()['id'], 'le panneau ne range plus ses lignes par fermeture');

		$this->assertEquals(
			[TRUE, TRUE, FALSE],
			[$cContractOrder[$eContract['id']]['severalContracts'], $cContractOrder[$eContractOther['id']]['severalContracts'], $cContractOrder[$eContractAlone['id']]['severalContracts']],
			'le panneau ne dit pas quels producteurs ont plusieurs contrats sur la date'
		);

		// Le décor ferme les commandes de l'AMAP la veille à 12:00 (`configure()`) : le contrat sans délai
		// ferme avec elle, celui à 2 jours un jour plus tôt, à la même heure.
		$this->assertEquals(
			[
				$eDistributionRead['shopDate']['orderEndAt'],
				new \DateTimeImmutable($this->getDeliveryDate($eDistribution))->modify('-2 days')->format('Y-m-d').' 12:00:00'
			],
			[$cContractOrder[$eContract['id']]['orderDeadline'], $cContractOrder[$eContractOther['id']]['orderDeadline']],
			'les deux contrats du producteur ne ferment pas chacun à son délai'
		);

	}

	/** La date que la page du panneau prépare au bureau, et le panneau rendu dessus. */
	private function renderDatePanel(int $id): array {

		$this->forgetSeed();

		$action = $this->executePageAction('amap/distribution:update', ['id' => $id], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return [$data->e, new DistributionUi()->update($data->e)->body];

	}

	/** Les refus de l'interrupteur qui éteint la boutique, construit comme l'action le construit. */
	private function turnOff(\structure\Structure $eStructureAmap): array {

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);

		$fw = new \FailWatch();

		$eConfiguration->build(['features'], ['feature' => 'shop', 'value' => '0']);

		return array_map(fn(array $fail) => $fail[1], $fw->get());

	}

	/** L'interrupteur de la boutique, rendu sur ce que Paramètres prépare au bureau, que la scène laisse au producteur. */
	private function renderShopSwitch(\structure\Structure $eStructureAmap): string {

		$this->connect(self::USER);

		$action = $this->executePageAction('ferme/'.$eStructureAmap['id'].'/configuration/fonctionnalites', [], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return ConfigurationUi::getFeatureSwitch($data->eConfiguration, 'shop');

	}

	private function hasShop(\structure\Structure $eStructureAmap): bool {
		return ConfigurationLib::readByStructure($eStructureAmap)->hasFeature('shop');
	}

}
?>
