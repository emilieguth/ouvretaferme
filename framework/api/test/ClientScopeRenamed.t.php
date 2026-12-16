<?php
namespace api;

/**
 * Un ancien nom de scope (`ApiSetting::SCOPE_NAMES_RENAMED`) reste dans la table des scopes pour que les jetons
 * anciens se renouvellent. L'écran d'admin des applications ne l'offre qu'à l'application qui le porte, et
 * `Client::build()` refuse de même un envoi forgé qui le rattacherait à une autre.
 *
 * Chaque écriture suit ce que font les pages `api/admin/:doCreate` et `:doUpdate`, privées : `build()` sur les
 * propriétés de `ClientLib`, puis `create()` ou `update()`. La transaction du test efface les applications créées.
 *
 * Lancement : dev/test package=api file=ClientScopeRenamed
 */
class ClientScopeRenamedTest extends \dev\TransactionTest {

	const NAME = 'Essai ancien nom de scope';
	const REDIRECT_URI = 'https://exemple.org/retour';
	const WRITTEN = 'écrit';

	private array $adminInitial;

	protected function getTransactionModel(): \ModuleModel {
		return new ClientModel();
	}

	public function setUp(): void {

		parent::setUp();

		$this->adminInitial = \user\UserSetting::$admin;

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->sort(['id' => SORT_ASC])
			->get();

		\user\UserSetting::$admin[] = $eUser['id'];
		\user\ConnectionLib::setOnline($eUser);

		$this->assertEquals(
			array_keys(ApiSetting::SCOPE_NAMES_RENAMED),
			ScopeLib::getByNames(array_keys(ApiSetting::SCOPE_NAMES_RENAMED))->getColumn('name'),
			'les anciens noms sont dans la table des scopes de cette base'
		);

	}

	public function tearDown(): void {

		\user\UserSetting::$admin = $this->adminInitial;
		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

	}

	public function testCreateRefusesRenamed(): void {

		$this->assertEquals(
			\FailAction::class.' api\\Client::cScope.renamed',
			$this->write('doCreate', ['cScope' => ['proof:read']]),
			'un ancien nom forgé à la création est refusé'
		);

		$this->assertTrue($this->getByName()->empty(), 'aucune application n\'est créée');

	}

	public function testCurrentNamePasses(): void {

		$eClient = $this->createCurrent();

		$this->assertEquals(['accounting.proof:read'], $this->getScopeNames($eClient), 'la création garde le nom courant');

		$this->assertEquals(
			self::WRITTEN,
			$this->write('doUpdate', ['id' => $eClient['id'], 'cScope' => ['accounting.proof:write']]),
			'la modification accepte un nom courant'
		);

		$this->assertEquals(['accounting.proof:read', 'accounting.proof:write'], $this->getScopeNames($eClient), 'l\'écriture ajoute la lecture');

	}

	public function testUpdateRefusesRenamedNotCarried(): void {

		$eClient = $this->createCurrent();

		$this->assertEquals(
			\FailAction::class.' api\\Client::cScope.renamed',
			$this->write('doUpdate', ['id' => $eClient['id'], 'cScope' => ['accounting.proof:read', 'proof:read']]),
			'un ancien nom forgé sur une application qui ne le porte pas est refusé'
		);

		$this->assertEquals(['accounting.proof:read'], $this->getScopeNames($eClient), 'rien n\'est rattaché');

	}

	public function testUpdateKeepsRenamedCarried(): void {

		$eClient = $this->createCarrying();

		$this->assertEquals(
			self::WRITTEN,
			$this->write('doUpdate', ['id' => $eClient['id'], 'cScope' => ['proof:read', 'accounting.proof:write']]),
			'l\'application qui porte l\'ancien nom le garde à la modification'
		);

		$this->assertEquals(['accounting.proof:read', 'accounting.proof:write', 'proof:read'], $this->getScopeNames($eClient), 'elle garde l\'ancien nom et prend le nouveau droit');

		$this->assertEquals(
			\FailAction::class.' api\\Client::cScope.renamed',
			$this->write('doUpdate', ['id' => $eClient['id'], 'cScope' => ['proof:read', 'proof:write']]),
			'un ancien nom qu\'elle ne porte pas lui est refusé'
		);

		$this->assertEquals(['accounting.proof:read', 'accounting.proof:write', 'proof:read'], $this->getScopeNames($eClient), 'rien n\'est rattaché');

		$this->assertEquals(
			self::WRITTEN,
			$this->write('doUpdate', ['id' => $eClient['id'], 'cScope' => ['accounting.proof:read']]),
			'l\'ancien nom se retire'
		);

		$this->assertEquals(['accounting.proof:read'], $this->getScopeNames($eClient), 'l\'ancien nom est retiré');

	}

	/** L'application créée comme la page la crée, avec un nom courant. */
	private function createCurrent(): Client {

		$this->assertEquals(self::WRITTEN, $this->write('doCreate', ['cScope' => ['accounting.proof:read']]), 'la création accepte un nom courant');

		$eClient = $this->getByName();

		$this->assertTrue($eClient->notEmpty(), 'l\'application est créée');

		return $eClient;

	}

	/**
	 * L'application créée avant le renommage, qui porte encore l'ancien nom. Sans `build()`, qui le refuserait à
	 * une application neuve : le décor est l'état d'avant le renommage, qu'aucune écriture ne sait plus produire.
	 */
	private function createCarrying(): Client {

		$eClient = new Client([
			'name' => self::NAME,
			'redirectUris' => [self::REDIRECT_URI],
			'cScope' => ScopeLib::getByNames(['accounting.proof:read', 'proof:read']),
		]);

		ClientLib::create($eClient);

		return $eClient;

	}

	private function getByName(): Client {

		return Client::model()
			->select('id')
			->whereName(self::NAME)
			->get();

	}

	private function getScopeNames(Client $eClient): array {

		$names = ClientScope::model()
			->select(['scope' => ['name']])
			->whereClient($eClient)
			->getCollection()
			->getColumnCollection('scope')
			->getColumn('name');

		sort($names);

		return $names;

	}

	/**
	 * L'écriture de la page `api/admin/:<action>`, sans la page : l'échec que lève `build()`, ou `WRITTEN`.
	 */
	private function write(string $action, array $input): string {

		$input += [
			'name' => self::NAME,
			'redirectUris' => self::REDIRECT_URI,
		];

		$fw = new \FailWatch();

		if($action === 'doCreate') {

			$eClient = new Client();
			$eClient->build(ClientLib::getPropertiesCreate(), $input);

		} else {

			// Les accès enregistrés, que `Client::cScope.renamed` lit avant de les remplacer
			$properties = Client::getSelection();
			$properties['cScope'] = ClientScopeLib::delegateByClient();

			$eClient = ClientLib::getById($input['id'], $properties);
			$eClient->build(ClientLib::getPropertiesUpdate(), $input);

		}

		if($fw->ko()) {
			return \FailAction::class.' '.$fw->getLast();
		}

		if($action === 'doCreate') {
			ClientLib::create($eClient);
		} else {
			ClientLib::update($eClient, ClientLib::getPropertiesUpdate());
		}

		return self::WRITTEN;

	}

}
?>
