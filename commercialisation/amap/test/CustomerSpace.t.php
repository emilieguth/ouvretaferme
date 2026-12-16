<?php
namespace amap;

/**
 * L'espace client d'un adhérent ne lui propose la boutique collective de son AMAP que lorsque l'AMAP
 * l'a allumée (`Shop::acceptAmapShop()`) : éteinte, la boutique le refuserait, et ses commandes par
 * date se passent par le contrat.
 *
 * Ce qui s'y prouve :
 * 1. la boutique de l'AMAP éteinte n'est pas dans « Les boutiques de mes producteurs », même sous un
 *    contrat de commande par date ouvert, et allumée elle y est, même sans commande par date ;
 * 2. la cagnotte que la signature d'un contrat en cagnotte ouvre chez le producteur paraît dans
 *    « Mes cagnottes », à zéro, quand le producteur montre les cagnottes à ses clients.
 *
 * Décor : `SubscriptionFixtureTest`.
 *
 * Lancement : dev/test package=amap file=CustomerSpace
 */
class CustomerSpaceTest extends SubscriptionFixtureTest {

	public function testTheAmapShopFollowsTheOption(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$eUser = $this->getUser($this->userEmployee);
		$eCustomer = $this->customer($eStructureAmap, 'Lou', $eUser);

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userProducer);

		SaleLib::createByDistribution($this->producer($eContract), DistributionLib::getById($this->nth($cDistribution, 0)['id']));

		$shopIds = function() use ($eUser): array {

			$data = new \stdClass();
			$data->eUserOnline = $eUser;

			\main\CustomerSpaceLib::load($data);

			return $data->customerSpace['cShop']->getIds();

		};

		$eShop = $this->shop($eStructureAmap);

		$this->assertFalse(in_array($eShop['id'], $shopIds(), TRUE), 'la boutique éteinte de l\'AMAP est proposée sous un panier de saison');

		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		$this->assertFalse(in_array($eShop['id'], $shopIds(), TRUE), 'la boutique éteinte de l\'AMAP est proposée sous une commande par date ouverte');

		$this->enableShop($eStructureAmap);

		$this->assertTrue(in_array($eShop['id'], $shopIds(), TRUE), 'la boutique allumée de l\'AMAP manque sous une commande par date ouverte');

		$this->tune($eContract, ['profile' => Contract::SEASON_BASKET]);

		$this->assertTrue(in_array($eShop['id'], $shopIds(), TRUE), 'la boutique allumée de l\'AMAP manque sans commande par date');

	}


	public function testTheWalletOpenedAtSignatureReachesMyWallets(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$this->tune($eContract, ['paymentMode' => Contract::WALLET, 'invoicing' => Contract::MONTHLY]);

		$eUser = $this->createUser('zztest.cagnotte.espace@example.org', 'Cagnotte espace');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Hélène', $eUser), $eProduct, $ePoint, $cDistribution);

		$customerProducer = Subscription::model()->select('customerProducer')->whereId($eSubscription)->get()['customerProducer']['id'];

		$data = new \stdClass();
		$data->eUserOnline = $eUser;

		\main\CustomerSpaceLib::load($data);

		$this->assertTrue($data->customerSpace['cCustomerPrivate']->offsetExists($customerProducer), 'l\'espace client ne lit pas la fiche de l\'adhérent chez le producteur');

		$eCustomer = $data->customerSpace['cCustomerPrivate'][$customerProducer];

		$this->assertEquals(0.0, $eCustomer['wallet'], 'la cagnotte ouverte à la signature ne paraît pas dans l\'espace client');

		// Le réglage que `acceptPublicWallet()` lit, posé en base puis rendu : le décor ne passe pas par
		// le formulaire des cagnottes, qui poste tous les réglages ensemble. La valeur d'origine se
		// réécrit après, la transaction du test n'effaçant pas la mémoïsation de la configuration.
		$walletPublic = $eCustomer['structure']->conf(\selling\Configuration::class)['walletPublic'];

		\selling\ConfigurationLib::updateProperty($eCustomer['structure'], 'walletPublic', TRUE);

		$this->assertTrue(str_contains(new \payment\WalletUi()->getPublic($data->customerSpace['cCustomerPrivate']), '<h2>'.\util\TextUi::money(0.0).'</h2>'), '« Mes cagnottes » ne montre pas la cagnotte ouverte à la signature');

		\selling\ConfigurationLib::updateProperty($eCustomer['structure'], 'walletPublic', $walletPublic);

	}

	/**
	 * Un compte de décor, construit à la main comme `HomeDistributionTest::createUser()` : il ne se
	 * connecte que par `connect()`, et la transaction de la méthode l'efface.
	 */
	private function createUser(string $email, string $lastName): \user\User {

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => $lastName,
			'email' => $email,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		\user\UserLib::create($eUser);

		return $this->getUser($eUser['id']);

	}

}
?>
