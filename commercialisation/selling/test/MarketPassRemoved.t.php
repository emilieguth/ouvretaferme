<?php
namespace selling;

/**
 * Les abonnements sont sortis des deux caisses du marché (décidé le 2026-12-08) : la route grid de la caisse de
 * l'appareil ne rend plus que la grille, le nom, l'e-mail et le solde de la cagnotte du client choisi, et « Marquer
 * livrée » n'a plus de route sur aucune des deux caisses. Une livraison se marque depuis la fiche de l'abonnement ou la
 * liste d'une date (`\pass\DeliveryLib::doneOnce()`).
 *
 * Le package des abonnements est ouvert à la structure du décor le temps de la méthode : fermé, il ne dirait rien.
 *
 * Lancement : dev/test package=selling file=MarketPassRemoved
 */
class MarketPassRemovedTest extends MarketDeviceFixtureTest {

	// Ce que les deux caisses ne lisent plus, et le fichier de la caisse de l'appareil qui le lisait
	const REMOVED = [
		'SellingMarketDevicePass', 'marketDevicePass.js', 'data-market-device-passes', 'customerPasses',
		'customerWalletShares', 'doDoneDelivery', 'fillMarketCustomer', 'getActiveByCustomer', 'getWalletShares',
		'getMarketRow', 'doneMarket', 'passDenied', 'getSalePasses', 'data-market-device-shares-label'
	];

	private array $structures;

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	public function setUp(): void {

		parent::setUp();

		$this->structures = \pass\PassSetting::$structures;
		\pass\PassSetting::$structures = [$this->eStructure['id']];

	}

	public function tearDown(): void {

		\pass\PassSetting::$structures = $this->structures;

		parent::tearDown();

	}

	public function testGridKeys(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$eCustomer = $this->createCustomerIndividual();

		$action = $this->executePage('grid', ['market' => $eSaleMarket['id'], 'customer' => $eCustomer['id']], $this->getAdmin(), 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'la route rend sa vue : '.get_class($action));

		$answer = json_decode(json_encode($this->renderAct('grid', $action)), TRUE);

		$this->assertEquals(['grid', 'customerName', 'customerEmail', 'customerWallet'], array_keys($answer), 'la grille, le nom, l\'e-mail et le solde, rien des abonnements');

	}

	public function testDoneDeliveryRemoved(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$eCustomer = $this->createCustomerIndividual();

		$this->assertTrue($this->executePage('grid', ['market' => $eSaleMarket['id'], 'customer' => $eCustomer['id']], $this->getAdmin(), 'GET') instanceof \ViewAction, 'témoin : la route grid se joue');

		foreach([
			'caisse de l\'appareil' => ['selling/marketDevice', ['market' => $eSaleMarket['id'], 'customer' => $eCustomer['id'], 'delivery' => 1]],
			'ancienne caisse' => ['selling/market', ['id' => $eSaleMarket['id'], 'delivery' => 1]],
		] as $label => [$page, $input]) {

			$action = $this->executePage('doDoneDelivery', $input, $this->getAdmin(), 'POST', $page);

			$this->assertEquals(['error', '404'], [\Page::getRequest(), \Page::getName()], $label.' : la route n\'existe plus, le routeur rend la page introuvable ('.get_class($action).')');

		}

	}

	public function testSourcesForgetPasses(): void {

		$this->assertFalse(is_file(LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDevicePass.js'), 'le fichier de la caisse de l\'appareil est retiré');

		$found = [];

		foreach(['commercialisation/selling', 'commercialisation/pass'] as $directory) {

			$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(LIME_DIRECTORY.'/'.$directory, \FilesystemIterator::SKIP_DOTS));

			foreach($files as $file) {

				if(
					in_array($file->getExtension(), ['php', 'js'], TRUE) === FALSE or
					$file->getRealPath() === __FILE__
				) {
					continue;
				}

				$content = file_get_contents($file->getPathname());

				foreach(self::REMOVED as $name) {
					if(str_contains($content, $name)) {
						$found[] = substr($file->getPathname(), strlen(LIME_DIRECTORY) + 1).' : '.$name;
					}
				}

			}

		}

		$this->assertEquals([], $found, 'plus rien ne lit les abonnements à la caisse');

	}

}
?>
