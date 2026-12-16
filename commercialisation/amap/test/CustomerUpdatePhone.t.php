<?php
namespace amap;

/**
 * Le téléphone d'un adhérent écrit par le bureau sur sa fiche (`customer:doUpdatePhone`).
 *
 * Ce qui s'y prouve :
 * 1. la route n'écrit que le numéro : un prénom, une adresse ou un statut posté avec lui reste tel quel ;
 * 2. un numéro vidé est effacé ;
 * 3. un numéro que `selling` refuse (`Customer::phone.format`) n'est pas écrit ;
 * 4. la route garde `canManage` et `acceptAmap` : une fiche fusionnée, un membre qui n'administre pas
 *    l'AMAP, le compte d'une autre structure et le client d'une structure qui n'est pas une AMAP sont
 *    refusés, et rien n'est écrit.
 *
 * Décor : l'AMAP semée par `AmapFixtureTest`, dont le compte `self::USER` est l'administrateur. Les
 * adhérents sont posés dans la transaction de chaque méthode, en `example.org`.
 *
 * Lancement : dev/test package=amap file=CustomerUpdatePhone
 */
class CustomerUpdatePhoneTest extends AmapFixtureTest {

	public function setUp(): void {

		$this->forgetSeed();

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

	}

	public function tearDown(): void {

		parent::tearDown();

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

	}

	protected function getTransactionModel(): \ModuleModel {
		return \selling\Customer::model();
	}

	public function testWritesOnlyPhone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCustomer = $this->createCustomer($this->getStructure($this->amap), 'Rosa', 'Téléphone', 'zztest.e.telephone@example.org');

		$action = $this->executePageAction('amap/customer:doUpdatePhone', [
			'id' => $eCustomer['id'],
			'phone' => '+33 6 00 00 00 00',
			'firstName' => 'Détournée',
			'email' => 'zztest.e.detournee@example.org',
			'status' => \selling\Customer::INACTIVE
		]);

		$this->assertTrue($action instanceof \ViewAction, 'le numéro écrit sur la fiche est enregistré ('.$this->describe($action).')');

		$eCustomerAfter = $this->getCustomer($eCustomer['id']);

		$this->assertEquals(
			['+33 6 00 00 00 00', 'Rosa', 'zztest.e.telephone@example.org', \selling\Customer::ACTIVE],
			[$eCustomerAfter['phone'], $eCustomerAfter['firstName'], $eCustomerAfter['email'], $eCustomerAfter['status']],
			'seul le numéro est écrit, le prénom, l\'adresse et le statut postés avec lui ne le sont pas'
		);

		$action = $this->executePageAction('amap/customer:doUpdatePhone', ['id' => $eCustomer['id'], 'phone' => '']);

		$this->assertTrue($action instanceof \ViewAction, 'le numéro vidé est enregistré ('.$this->describe($action).')');
		$this->assertEquals(NULL, $this->getCustomer($eCustomer['id'])['phone'], 'le numéro est effacé');

	}

	public function testFormatRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCustomer = $this->createCustomer($this->getStructure($this->amap), 'Rosa', 'Format');

		$fw = new \FailWatch();

		$action = $this->executePageAction('amap/customer:doUpdatePhone', ['id' => $eCustomer['id'], 'phone' => '06 abc']);

		$this->assertTrue($fw->has('Customer::phone.format'), 'un numéro hors format est refusé ('.$this->describe($action).')');
		$this->assertEquals(NULL, $this->getCustomer($eCustomer['id'])['phone'], 'et n\'est pas écrit');

	}

	public function testRouteGuards(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$eCustomer = $this->createCustomer($eStructureAmap, 'Rosa', 'Gardée');
		$eCustomerMerged = $this->createCustomer($eStructureAmap, 'Rosa', 'Fusionnée');
		$eCustomerFarm = $this->createCustomer($this->getStructure($this->structureFirst), 'Rosa', 'Ferme');

		$eCustomerMerged['mergedTo'] = $eCustomer;
		\selling\CustomerLib::update($eCustomerMerged, ['mergedTo']);

		$post = fn(\selling\Customer $e) => $this->executePageAction('amap/customer:doUpdatePhone', ['id' => $e['id'], 'phone' => '06 00 00 00 00']);

		$this->assertTrue($this->isRefusedOn($post($eCustomerMerged), \NotExpectedAction::class, 'acceptUpdate'), 'une fiche fusionnée est refusée');

		$this->joinAmap($this->userEmployee, 'producer');
		$this->connect($this->userEmployee);

		// La fiche ne s'ouvre qu'au bureau et à l'adhérent lui-même : pour les autres, elle est introuvable.
		$this->assertTrue($this->isRefusedOn($post($eCustomer), \NotExistsAction::class), 'un membre qui n\'administre pas l\'AMAP est refusé');

		$this->connect($this->userProducer);

		$this->assertTrue($this->isRefusedOn($post($eCustomer), \NotExistsAction::class), 'le compte d\'une autre structure est refusé');
		$this->assertTrue($this->isRefusedOn($post($eCustomerFarm), \NotExistsAction::class), 'le client d\'une structure qui n\'est pas une AMAP est refusé, même à son administrateur');

		// La fiche de la ferme est une ligne de la ferme, qui la relit
		$this->assertEquals(
			[NULL, NULL, NULL],
			[$this->getCustomer($eCustomer['id'])['phone'], $this->getCustomer($eCustomerMerged['id'])['phone'], $this->inStructure($eCustomerFarm['structure'], fn() => $this->getCustomer($eCustomerFarm['id']))['phone']],
			'rien n\'est écrit'
		);

	}

	private function createCustomer(\structure\Structure $eStructure, string $firstName, string $lastName, ?string $email = NULL): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => $firstName,
			'lastName' => $lastName,
			'email' => $email ?? '',
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('client '.$firstName.' '.$lastName.' refusé : '.json_encode($fw->get())));

		// La fiche est une ligne de sa structure, qui l'écrit et la relit
		return $this->inStructure($eStructure, function() use($eCustomer) {

			\selling\CustomerLib::create($eCustomer);

			return $this->getCustomer($eCustomer['id']);

		});

	}

	private function getCustomer(int $id): \selling\Customer {

		return \selling\Customer::model()
			->select(\selling\Customer::getSelection())
			->whereId($id)
			->get();

	}

	private function joinAmap(int $user, string $role): void {

		$eStructureAmap = $this->getStructure($this->amap);

		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($user),
			'structure' => $eStructureAmap,
			'role' => \structure\RoleLib::getOne($eStructureAmap, $role),
			'status' => \structure\Member::IN
		]));

	}

	/** Les adhésions du connecté sont mémoïsées par processus : elles se relisent à chaque changement. */
	private function connect(int $user): void {

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->getUser($user));

	}

	private function isRefusedOn(?\Action $action, string $class, ?string $test = NULL): bool {

		if($action instanceof $class === FALSE) {
			return FALSE;
		}

		return ($test === NULL or str_contains((string)new \ReflectionProperty(\NotAction::class, 'wrong')->getValue($action), 'can not validate '.$test.')'));

	}

	private function describe(?\Action $action): string {

		if($action instanceof \NotAction) {
			preg_match('/can not validate [a-zA-Z]+/', (string)new \ReflectionProperty(\NotAction::class, 'wrong')->getValue($action), $match);
			return get_class($action).($match ? ' ('.$match[0].')' : '');
		}

		return ($action === NULL) ? 'aucune action' : get_class($action);

	}

}
?>
