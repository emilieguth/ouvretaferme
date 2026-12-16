<?php
namespace structure;

/**
 * L'API des rôles sur le réseau de `LearningSetting::$structureSubscription`, quand il a les
 * formations : elle construit les mêmes droits que l'écran, le nom et celui des formations, à la
 * création comme à la modification.
 *
 * Lancement : dev/test package=structure file=RoleApiNetwork
 */
class RoleApiNetworkTest extends \dev\ApiTest {

	const STRUCTURE = FixtureLib::G7;

	protected function getTransactionModel(): \ModuleModel {
		return new RoleModel();
	}

	private ?int $structureSubscriptionInitial;

	/**
	 * G7 tient le temps du test la place du réseau dont les rôles règlent les formations
	 * (`Structure::acceptLearningRoles()`) : en dev, ce réseau n'est pas celui du décor.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->structureSubscriptionInitial = \learning\LearningSetting::$structureSubscription;
		\learning\LearningSetting::$structureSubscription = self::STRUCTURE;

	}

	public function tearDown(): void {

		\learning\LearningSetting::$structureSubscription = $this->structureSubscriptionInitial;

		parent::tearDown();

		// Le cache des rôles vit dans redis, hors de la transaction.
		RoleLib::deleteCache($this->eStructure);

	}

	public function testCreateAndUpdate(): void {

		if($this->assertDecorPresent($this->eStructure->isNetwork() and $this->eStructure->acceptLearning(), 'le réseau G7 du décor, avec les formations') === FALSE) {
			return;
		}

		$create = $this->callApi('POST', 'role', ['name' => 'zzTest API réseau', 'learning' => Role::LIMITED]);

		$this->assertEquals(201, $create['status'], 'le nom et le droit suffisent à créer un rôle de réseau');
		$this->assertEquals(Role::LIMITED, $create['body']['learning'] ?? NULL);
		$this->assertEquals(TRUE, $create['body']['productionObserve'] ?? NULL, 'il voit les fermes comme un producteur');

		$id = $create['body']['id'] ?? NULL;

		if($this->assertDecorPresent($id !== NULL, 'le rôle créé') === FALSE) {
			return;
		}

		$update = $this->callApi('PUT', 'role/{id}', ['name' => 'zzTest API réseau', 'learning' => Role::FULL], get: ['id' => $id]);

		$this->assertEquals(200, $update['status'], 'la modification ne demande pas les droits d\'une ferme');
		$this->assertEquals(Role::FULL, $update['body']['learning'] ?? NULL, 'le droit des formations s\'écrit');

		$update = $this->callApi('PUT', 'role/{id}', ['name' => 'zzTest API réseau', 'learning' => Role::FULL, 'planning' => Role::FULL], get: ['id' => $id]);

		$this->assertEquals([400, 'property_not_written'], [$update['status'], $update['body'][0]['code'] ?? NULL], 'un droit de ferme envoyé sur un rôle de réseau est refusé');
		$this->assertEquals(Role::DENIED, Role::model()->select(['planning'])->whereId($id)->get()['planning'], 'un droit de ferme ne s\'écrit pas sur un rôle de réseau');

	}

	/**
	 * Sur un autre réseau que celui de `LearningSetting::$structureSubscription`, l'API ne crée pas de
	 * rôle (`Role::acceptCreate()`), et la modification d'un rôle ne construit que son nom : le droit
	 * des formations posté est ignoré, comme un droit de ferme sur un rôle de réseau.
	 */
	public function testOtherNetworkIgnoresLearning(): void {

		\learning\LearningSetting::$structureSubscription = FixtureLib::G3;

		if($this->assertDecorPresent($this->eStructure->isNetwork() and $this->eStructure->acceptLearning(), 'le réseau G7 du décor, avec les formations') === FALSE) {
			return;
		}

		$create = $this->callApi('POST', 'role', ['name' => 'zzTest Autre', 'learning' => Role::LIMITED]);

		$this->assertEquals(412, $create['status'], 'un autre réseau ne crée pas de rôle');

		$eRole = RoleLib::getCreateElement($this->eStructure);
		$eRole['name'] = 'zzTest Autre';
		$eRole['learning'] = Role::LIMITED;

		// Hors build(), qui aurait vérifié la longueur du nom et la valeur de `learning` : le rôle tient la
		// place d'un rôle créé avant que ce réseau perde son écran des rôles, que build() ne construit plus.
		RoleLib::create($eRole);

		// Un autre droit que celui relu est refusé depuis le 05/12, au lieu d'être ignoré derrière un 200
		$refused = $this->callApi('PUT', 'role/{id}', ['name' => 'zzTest Autre bis', 'learning' => Role::FULL], get: ['id' => $eRole['id']]);

		$this->assertEquals([400, 'property_not_written'], [$refused['status'], $refused['body'][0]['code'] ?? NULL], 'un autre droit des formations est refusé');

		$update = $this->callApi('PUT', 'role/{id}', ['name' => 'zzTest Autre bis', 'learning' => Role::LIMITED], get: ['id' => $eRole['id']]);

		$eRoleSaved = Role::model()->select(['name', 'learning'])->whereId($eRole['id'])->get();

		$this->assertEquals(200, $update['status'], 'la modification passe');
		$this->assertEquals('zzTest Autre bis', $eRoleSaved['name'], 'le nom s\'écrit');
		$this->assertEquals(Role::LIMITED, $eRoleSaved['learning'], 'le droit des formations ne s\'écrit pas');

	}

}
?>
