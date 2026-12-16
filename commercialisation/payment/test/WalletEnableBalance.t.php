<?php
namespace payment;

/**
 * Le solde initial posté à l'activation d'une cagnotte (`payment/wallet:doEnable`) passe-t-il les bornes de la cagnotte ?
 *
 * La page le lisait par `POST('balance', 'float')` et l'écrivait par `WalletLib::write()`, dont le contrôle des bornes
 * ne s'active que sur demande et que rien ne demande depuis le 2026-03-27 (6f0db99897). Le solde s'écrit pourtant dans
 * `sellingCustomer.wallet`, plus étroite que la ligne de la cagnotte : 5 000 000 € y levaient une erreur SQL au lieu du
 * message de la cagnotte. Un solde négatif reste permis : il reporte la dette d'un client (décidé le 2026-12-06).
 *
 * Lancement : dev/test package=payment file=WalletEnableBalance
 */
class WalletEnableBalanceTest extends \dev\TransactionTest {

	private const STRUCTURE = \structure\FixtureLib::F1;

	protected function getTransactionModel(): \ModuleModel {
		return new \selling\CustomerModel();
	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

	}

	/** Un client neuf, sans cagnotte, et un administrateur de la structure connecté. */
	private function getCustomer(): \selling\Customer {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		// Le formulaire « Ajouter un client », construit comme son doCreate (forme de WalletBuild).
		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => 'Cagnotte',
			'lastName' => 'zzTest '.uniqid(),
			'email' => '',
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('client refusé : '.json_encode($fw->get())));

		\selling\CustomerLib::create($eCustomer);

		$eMember = \structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
			->where('m1.structure', self::STRUCTURE)
			->where('m1.status', \structure\Member::IN)
			->sort(['m1.id' => SORT_ASC])
			->get();

		\user\ConnectionLib::setOnline($eMember['user']);

		return $eCustomer;

	}

	/** La page exécutée pour de vrai, avec le POST du panneau « Activer la cagnotte » (forme de pass/PassFixture). */
	private function enable(\selling\Customer $eCustomer, array $post): \Throwable {

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		$_POST = ['id' => (string)$eCustomer['id']] + $post;
		$_REQUEST = $_POST;

		try {
			\Page::execute([['payment/wallet', 'doEnable', [], NULL]], (object)['isLogged' => \user\ConnectionLib::isLogged()]);
		} catch(\Throwable $e) {
			return $e;
		} finally {
			$_POST = [];
			$_REQUEST = [];
			$requestMethod->setValue(NULL, $methodBefore);
		}

		return new \LogicException('payment/wallet:doEnable n\'a rien levé');

	}

	private function getBalance(\selling\Customer $eCustomer): ?float {

		return \selling\Customer::model()
			->whereId($eCustomer)
			->getValue('wallet');

	}

	/** Plus que la fiche du client ne contient, moins que la ligne de la cagnotte : le message de la cagnotte, et rien d'écrit. */
	public function testBalanceAboveCustomerIsRefused(): void {

		$eCustomer = $this->getCustomer();

		$action = $this->enable($eCustomer, ['balance' => '5000000']);

		$this->assertEquals(\FailAction::class, get_class($action), 'refus de la cagnotte, levé : '.get_class($action).' '.$action->getMessage());

		if($action instanceof \FailAction) {
			$this->assertTrue($action->getFailWatch()->has('Wallet::balance.bounds'), 'le refus nomme les bornes de la cagnotte');
		}

		$this->assertEquals(NULL, $this->getBalance($eCustomer), 'la cagnotte reste fermée');

	}

	/** Plus que la ligne de la cagnotte ne contient : refusé aussi, et rien d'écrit. */
	public function testBalanceAboveLineIsRefused(): void {

		$eCustomer = $this->getCustomer();

		$action = $this->enable($eCustomer, ['balance' => '1000000000']);

		$this->assertEquals(\FailAction::class, get_class($action), 'refus de la cagnotte, levé : '.get_class($action).' '.$action->getMessage());

		if($action instanceof \FailAction) {
			$this->assertTrue($action->getFailWatch()->has('Wallet::balance.check'), 'le refus est celui du schéma de la ligne');
		}

		$this->assertEquals(NULL, $this->getBalance($eCustomer), 'la cagnotte reste fermée');

	}

	/** Un client qui a déjà un historique n'a pas de champ de solde : sa cagnotte se rouvre à zéro, sans refus. */
	public function testBalanceNotPostedOpensAtZero(): void {

		$eCustomer = $this->getCustomer();

		$action = $this->enable($eCustomer, []);

		$this->assertEquals(\ReloadAction::class, get_class($action), 'ouverture, levé : '.get_class($action).' '.$action->getMessage());
		$this->assertEquals(0.0, $this->getBalance($eCustomer), 'la cagnotte s\'ouvre à zéro');

	}

	/** Une dette reportée à l'ouverture, dans les bornes de la fiche : la cagnotte s'ouvre débitrice. */
	public function testNegativeBalanceOpens(): void {

		$eCustomer = $this->getCustomer();

		$action = $this->enable($eCustomer, ['balance' => '-48.00']);

		$this->assertEquals(\ReloadAction::class, get_class($action), 'ouverture, levé : '.get_class($action).' '.$action->getMessage());
		$this->assertEquals(-48.0, $this->getBalance($eCustomer), 'la cagnotte s\'ouvre débitrice');

	}

	/** Une dette plus grande que la fiche ne contient : le message de la cagnotte, et rien d'écrit. */
	public function testNegativeBalanceBelowCustomerIsRefused(): void {

		$eCustomer = $this->getCustomer();

		$action = $this->enable($eCustomer, ['balance' => '-5000000']);

		$this->assertEquals(\FailAction::class, get_class($action), 'refus de la cagnotte, levé : '.get_class($action).' '.$action->getMessage());

		if($action instanceof \FailAction) {
			$this->assertTrue($action->getFailWatch()->has('Wallet::balance.bounds'), 'le refus nomme les bornes de la cagnotte');
		}

		$this->assertEquals(NULL, $this->getBalance($eCustomer), 'la cagnotte reste fermée');

	}

	/** Témoin : un solde ordinaire s'ouvre tel quel. */
	public function testOrdinaryBalanceOpens(): void {

		$eCustomer = $this->getCustomer();

		$action = $this->enable($eCustomer, ['balance' => '12.50']);

		$this->assertEquals(\ReloadAction::class, get_class($action), 'ouverture, levé : '.get_class($action).' '.$action->getMessage());
		$this->assertEquals(12.5, $this->getBalance($eCustomer), 'la cagnotte s\'ouvre au solde posté');

	}

	/** Depuis la caisse, un solde posté ne compte pas, même hors bornes. */
	public function testMarketDeviceIgnoresBalance(): void {

		$eCustomer = $this->getCustomer();

		$action = $this->enable($eCustomer, ['balance' => '5000000', 'origin' => 'marketDevice']);

		$this->assertEquals(\ReloadAction::class, get_class($action), 'ouverture, levé : '.get_class($action).' '.$action->getMessage());
		$this->assertEquals(0.0, $this->getBalance($eCustomer), 'la cagnotte s\'ouvre à zéro');

	}

	/**
	 * Le mode « Cagnotte » désactivé avant la première cagnotte (Discord, 2026-12-07) : la cagnotte du client s'ouvrait
	 * sans lui, et le règlement de ses ventes ne la proposait pas. L'ouverture le réactive.
	 */
	public function testEnableActivatesInactiveMethod(): void {

		$eCustomer = $this->getCustomer();

		$eMethod = MethodLib::getByFqn($eCustomer['structure'], MethodLib::WALLET);
		$this->assertTrue($eMethod->notEmpty(), 'la structure porte le mode Cagnotte');

		Method::model()->update($eMethod, ['status' => Method::INACTIVE]);
		MethodLib::deleteCache($eCustomer['structure']);

		$this->assertEquals(
			Method::INACTIVE,
			Method::model()->whereId($eMethod)->getValue('status'),
			'avant l\'ouverture, le mode Cagnotte est désactivé'
		);

		$action = $this->enable($eCustomer, ['balance' => '200']);

		$this->assertEquals(\ReloadAction::class, get_class($action), 'ouverture, levé : '.get_class($action).' '.$action->getMessage());

		$eCustomerRead = \selling\CustomerLib::getById($eCustomer['id']);

		$this->assertTrue(
			MethodLib::getForManualPayment($eCustomerRead['structure'], $eCustomerRead)->contains(fn(Method $e) => $e['fqn'] === MethodLib::WALLET),
			'après l\'ouverture, le règlement d\'une vente du client propose la cagnotte'
		);

	}

}
?>
