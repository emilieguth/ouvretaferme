<?php
namespace selling;

/**
 * Qui active et désactive un client, et ce que l'écran lui offre.
 *
 * Activer ou désactiver une fiche est un geste de gérant : la route unitaire `doUpdateStatus` le
 * demande (`page/customer.p.php`). La route du lot, `doUpdateStatusCollection`, ne le demandait pas,
 * et un vendeur sans la gestion désactivait en lot ce que l'interrupteur lui refusait à l'unité. Ce
 * test tient les deux routes face aux deux rôles, puis l'écran face aux routes : l'interrupteur, le
 * lot, le plateau de la liste au téléphone et les actions complémentaires de la liste n'offrent au vendeur que ce que
 * ses routes acceptent.
 *
 * Le vendeur est le rôle « Salarié » que `RoleLib::createForStructure()` pose sur une ferme : la
 * vente sans l'administration. Le membre connecté est posé dans le cache de `MemberLib` par
 * réflexion, comme dans `AnalyzeRightsTest`, sans compte ni rôle en base. Le client est monté dans
 * la transaction de la méthode.
 *
 * Lancement : dev/test package=selling file=CustomerStatusRights
 */
class CustomerStatusRightsTest extends \catalog\CatalogFixtureTest {

	/** Un identifiant d'utilisateur par connexion : `MemberLib::$cMemberOnline` est indexé par utilisateur. */
	private int $userId = 910800;

	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;

	protected function getTransactionModel(): \ModuleModel {
		return new CustomerModel();
	}

	public function init(): void {

		parent::init();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();

	}

	/**
	 * Le membre connecté est une propriété de processus : un utilisateur fictif laissé connecté
	 * suivrait les tests suivants du package.
	 */
	public function tearDown(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	private static function getMemberCache(): \ReflectionProperty {
		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
	}

	private function connectAs(bool $admin): void {

		$eUser = new \user\User(['id' => $this->userId++]);
		\user\ConnectionLib::setOnline($eUser);

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			// Venu aujourd'hui : la page jouée ne date pas sa visite sur un membre qui n'est pas en base
			'visitedAt' => \Clock::datetime(),
			'viewSellingCustomers' => \structure\Member::CUSTOMER,
			// Lue par l'écran des clients après le geste du gérant
			'viewQuotation' => new \structure\MemberModel()->getDefaultValue('viewQuotation'),
			'role' => new \structure\Role([
				'admin' => $admin,
				'accounting' => \structure\Role::DENIED,
				'accountingAnalyze' => FALSE,
				'selling' => TRUE,
				'planning' => \structure\Role::FULL,
				'productionAnalyze' => FALSE,
				'productionObserve' => TRUE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$property = self::getMemberCache();
		$property->setValue(NULL, [$eUser['id'] => new \Collection([$this->eStructure['id'] => $eMember])] + $property->getValue());

	}

	/**
	 * Poste une route pour le membre connecté, comme le navigateur. Rend la classe de l'action qui la
	 * conclut ; une exception qui n'en est pas une est rendue par sa classe et son message, pour faire
	 * échouer l'assertion au lieu d'interrompre le fichier.
	 */
	private function post(string $path, array $input): string {

		// HttpRoute pose LIME_URL, pas le lanceur de tests
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input];

		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), $data);
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	private function getStatus(Customer $eCustomer): string {
		return Customer::model()->whereId($eCustomer)->getValue('status');
	}

	private function postBatch(Customer $eCustomer, string $status): string {

		return $this->post('selling/customer:doUpdateStatusCollection', [
			'ids' => [(string)$eCustomer['id']],
			'status' => $status,
		]);

	}

	public function testSellerIsRefusedTheBatchStatus(): void {

		$eCustomer = $this->getCustomerOther();

		$this->connectAs(admin: FALSE);

		$this->assertTrue($eCustomer->canWrite(), 'témoin : le vendeur écrit la fiche');
		$this->assertFalse($eCustomer->canManage(), 'témoin : il ne gère pas la structure');

		$this->assertEquals('NotAllowedAction', $this->postBatch($eCustomer, Customer::INACTIVE), 'le lot désactive un client pour qui la route unitaire le refuse');
		$this->assertEquals(Customer::ACTIVE, $this->getStatus($eCustomer), 'la fiche reste active après le refus');

	}

	public function testSellerIsRefusedTheStatus(): void {

		$eCustomer = $this->getCustomerOther();

		$this->connectAs(admin: FALSE);

		$action = $this->post('selling/customer:doUpdateStatus', [
			'id' => (string)$eCustomer['id'],
			'status' => Customer::INACTIVE,
		]);

		$this->assertEquals('NotAllowedAction', $action, 'l\'interrupteur désactive un client pour un vendeur');
		$this->assertEquals(Customer::ACTIVE, $this->getStatus($eCustomer), 'la fiche reste active après le refus');

	}

	public function testManagerUpdatesTheStatus(): void {

		$eCustomer = $this->getCustomerOther();

		$this->connectAs(admin: TRUE);

		$this->assertEquals('ReloadAction', $this->postBatch($eCustomer, Customer::INACTIVE), 'le gérant désactive en lot');
		$this->assertEquals(Customer::INACTIVE, $this->getStatus($eCustomer), 'le lot a désactivé la fiche');

		$action = $this->post('selling/customer:doUpdateStatus', [
			'id' => (string)$eCustomer['id'],
			'status' => Customer::ACTIVE,
		]);

		$this->assertEquals('ViewAction', $action, 'le gérant réactive à l\'unité');
		$this->assertEquals(Customer::ACTIVE, $this->getStatus($eCustomer), 'l\'interrupteur a réactivé la fiche');

	}

	/**
	 * L'écran du vendeur : l'interrupteur inerte, ni Activer ni Désactiver dans le lot ni sur le plateau, ni
	 * « Nouveau groupe » ni pages Groupes et Cagnottes, dont les routes demandent la gestion.
	 */
	public function testSellerScreenOffersNoStatusNorGroup(): void {

		$eCustomer = CustomerLib::getById($this->getCustomerOther()['id']);

		$this->connectAs(admin: FALSE);

		$toggle = new CustomerUi()->toggle($eCustomer);

		$this->assertFalse(str_contains($toggle, 'doUpdateStatus'), 'l\'interrupteur poste pour un vendeur : '.$toggle);

		$swipe = new CustomerUi()->getSwipe($eCustomer);

		$this->assertFalse(str_contains($swipe, 'doUpdateStatus'), 'le plateau de la liste offre Activer ou Désactiver à un vendeur : '.$swipe);

		$batch = new CustomerUi()->getBatch($this->eStructure, new \Collection([$this->getCustomerGroup()]));

		$this->assertFalse(str_contains($batch, 'doUpdateStatusCollection'), 'le lot offre Activer ou Désactiver à un vendeur');
		$this->assertTrue(str_contains($batch, 'doUpdateGroupAssociateCollection'), 'témoin : le vendeur garde les groupes du lot, que sa route accepte');

		$header = $this->getCustomersHeader(walletInMenu: FALSE);

		$this->assertFalse(str_contains($header, 'customerGroup:manage'), 'les actions complémentaires offrent les groupes à un vendeur : '.$header);
		$this->assertFalse(str_contains($header, \structure\StructureUi::urlSellingCustomersWallet($this->eStructure)), 'les actions complémentaires offrent les cagnottes à un vendeur');
		$this->assertTrue(str_contains($header, 'customer:create'), 'témoin : le vendeur garde « Nouveau client »');

	}

	public function testManagerScreenOffersStatusAndGroup(): void {

		$eCustomer = CustomerLib::getById($this->getCustomerOther()['id']);

		$this->connectAs(admin: TRUE);

		$this->assertTrue(str_contains(new CustomerUi()->toggle($eCustomer), 'doUpdateStatus'), 'l\'interrupteur du gérant poste');
		$this->assertTrue(str_contains(new CustomerUi()->getSwipe($eCustomer), 'doUpdateStatus'), 'le plateau de la liste offre Désactiver au gérant');
		$this->assertTrue(str_contains(new CustomerUi()->getBatch($this->eStructure, new \Collection()), 'doUpdateStatusCollection'), 'le lot offre Activer et Désactiver au gérant');

		$this->assertTrue(str_contains(HeaderUi::getCustomers($this->eStructure, \structure\Member::GROUP), 'customerGroup:create'), 'le gérant voit « Nouveau groupe »');
		$this->assertTrue(str_contains(HeaderUi::getCustomers($this->eStructure, \structure\Member::CUSTOMER), 'customerGroup:manage'), 'les actions complémentaires de la liste offrent les groupes au gérant');

		$urlWallet = \structure\StructureUi::urlSellingCustomersWallet($this->eStructure);

		$this->assertTrue(str_contains($this->getCustomersHeader(walletInMenu: FALSE), $urlWallet), 'les actions complémentaires de la liste offrent les cagnottes au gérant');
		$this->assertFalse(str_contains($this->getCustomersHeader(walletInMenu: FALSE), 'dropdown-list-unstyled'), 'le titre de la liste porte un menu de pages');
		$this->assertFalse(str_contains($this->getCustomersHeader(walletInMenu: TRUE), $urlWallet), 'les cagnottes au menu Commercialisation ne sont pas offertes une seconde fois');

	}

	/**
	 * La tête de la liste des clients, les cagnottes au menu Commercialisation ou non. La fonctionnalité est posée sur
	 * la ligne gardée en mémoire, puis oubliée : rien n'est écrit en base.
	 */
	private function getCustomersHeader(bool $walletInMenu): string {

		\structure\FeatureLib::forget($this->eStructure);
		$this->eStructure->conf(\structure\Feature::class)['wallet'] = $walletInMenu;

		try {
			return HeaderUi::getCustomers($this->eStructure, \structure\Member::CUSTOMER);
		} finally {
			\structure\FeatureLib::forget($this->eStructure);
		}

	}

}
?>
