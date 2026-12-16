<?php
namespace selling;

/**
 * La vente d'AMAP nommée dans la vente ordinaire (I1, morceau 3, planche P6) : la fiche vente du
 * producteur et la commande de l'adhérent portent une ligne « Distribution », et chaque ligne servie
 * au titre d'une souscription porte le nom de son contrat, qui ouvre la souscription.
 *
 * Ce qui s'y prouve, sur le rendu complet de la page et de sa vue :
 * - `/vente/{id}` dit le jour de la distribution, et le badge du contrat y mène à la souscription vue
 *   du producteur ;
 * - `/commande/{id}` dit le même jour, et le badge y mène à la souscription vue de l'adhérent, dans
 *   l'AMAP, le producteur n'ayant rien à lui montrer.
 *
 * Décor : `\amap\SubscriptionFixtureTest`, l'adhérent étant le compte `USER`, comme
 * `shop/test/BasketDue.t.php` le monte. La vente du producteur est créée par
 * `amap\SaleLib::createByDistribution()`, comme la tâche d'engendrement la crée.
 *
 * Lancement : dev/test package=selling file=SaleDistribution
 */
class SaleDistributionTest extends \amap\SubscriptionFixtureTest {

	public function init(): void {

		parent::init();

		\mail\MailSetting::$devSendOnly = [];

	}

	/** La fiche vente du producteur : la ligne Distribution, et le contrat sur la ligne servie. */
	public function testTheProducerSaleNamesItsDistributionAndContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->served();

		$this->connect($this->userProducer);

		$html = $this->renderView('vente/'.$scene['eSale']['id'], 'selling/sale', 'salePlain');

		$this->assertTrue(
			str_contains($html, \amap\DistributionUi::getDayTitle($scene['deliveryDate'])),
			'la fiche vente ne nomme pas la distribution'
		);

		$url = '/ferme/'.$this->structureFirst.'/amap/'.$scene['eContract']['producer']['id'].'/souscriptions/'.$scene['eSubscription']['id'];

		$this->assertTrue(
			str_contains($html, 'href="'.$url.'"'),
			'la ligne servie ne porte pas le contrat, ou son badge ne mène pas à la souscription vue du producteur'
		);

	}

	/** La commande de l'adhérent : la même ligne, et le contrat qui mène à sa souscription dans l'AMAP. */
	public function testTheCustomerOrderNamesItsDistributionAndContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->served();

		$this->connect(self::USER);

		$this->assertEquals(self::USER, CustomerLib::getById($scene['eSale']['customer']['id'])['user']['id'], 'témoin : la vente du producteur n\'est pas celle du compte de l\'adhérent');

		$html = $this->renderOrder('commande/'.$scene['eSale']['id']);

		$this->assertTrue(
			str_contains($html, \amap\DistributionUi::getDayTitle($scene['deliveryDate'])),
			'la commande ne nomme pas la distribution'
		);

		$url = '/amap/'.$scene['eStructureAmap']['id'].'/souscriptions/'.$scene['eSubscription']['id'];

		$this->assertTrue(
			str_contains($html, 'href="'.$url.'"'),
			'la ligne servie ne porte pas le contrat, ou son badge ne mène pas à la souscription vue de l\'adhérent'
		);

		$this->assertFalse(str_contains($html, '/ferme/'.$this->structureFirst.'/amap/'), 'la commande de l\'adhérent mène à un écran du producteur');

	}

	/**
	 * La page `/commande/{id}` et sa vue, rendues comme `renderView()` les rend. Sa vue s'écrit sur un
	 * `BaseTemplate`, qui n'a pas de `mainTitle` : `renderView()` le lirait et lèverait un avertissement.
	 */
	private function renderOrder(string $path): string {

		$action = $this->executePageAction($path, [], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		require_once \Package::getFileFromUri('selling/order', 'view');

		$view = \View::get('/commande/{id}', $action);
		$template = new \ReflectionMethod(\View::class, 'getTemplate')->invoke($view);
		$template->setData($data);

		ob_start();
		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);

		return ob_get_clean();

	}

	/** La vente qu'un producteur sert à l'adhérent pour la première distribution. */
	private function served(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eUser = $this->getUser(self::USER);

		$eCustomerAmap = CustomerLib::getByUserAndStructure($eUser, $eStructureAmap);

		if($eCustomerAmap->empty()) {
			$eCustomerAmap = $this->customer($eStructureAmap, 'Compte', $eUser);
		}

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomerAmap, $eProduct, $ePoint, $cDistribution);

		$eDistribution = $this->nth($cDistribution, 0);

		\amap\SaleLib::createByDistribution($this->producer($eContract), $eDistribution);

		$eSale = Sale::model()
			->select(Sale::getSelection())
			->whereStructure($this->structureFirst)
			->whereShopDate($eDistribution['shopDate'])
			->whereProfile(Sale::SALE)
			->get();

		$this->assertTrue($eSale->notEmpty(), 'témoin : la distribution n\'a pas servi de vente au producteur');

		return [
			'eStructureAmap' => $eStructureAmap,
			'eContract' => $eContract,
			'eSubscription' => $eSubscription,
			'eSale' => $eSale,
			'deliveryDate' => $this->getDeliveryDate($eDistribution)
		];

	}

}
?>
