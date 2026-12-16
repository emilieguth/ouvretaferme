<?php
namespace selling;

/**
 * Le décor des routes que lit la caisse mobile sur un marché : la clé de dev, qui agit en administrateur, et le jeton
 * officiel d'une personne, qui nomme sa structure par l'en-tête `X-Structure` (`ApiData::authorizedOfficial()`,
 * main/Lime.s.php). Le membre de F1 sous SELLER n'encaisse pas tant qu'une méthode ne lui donne pas le rôle de vente,
 * posé dans la transaction (`getSeller()`) : c'est le refus du droit de caisse, puis son acceptation.
 */
abstract class MarketMobileFixtureTest extends MarketDeviceFixtureTest {

	const SELLER = 'decor.f1.planning@example.org';
	const ADMIN = 'decor.f1.admin@example.org';

	const SCOPES = ['commercialisation.market:read', 'commercialisation.market:write'];

	/** Tout ce que le client de la caisse mobile reçoit (`selling/configure/mobileClient`). */
	const SCOPES_OFFICIAL = [
		...self::SCOPES,
		'commercialisation.customers:read', 'commercialisation.customers:write',
		'commercialisation.sales:read', 'commercialisation.sales:write',
		'commercialisation.products:read', 'commercialisation.products:write',
		'production.library:read', 'production.library:write',
	];

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	public function setUp(): void {

		parent::setUp();

		\api\ApiSetting::$devScopes = self::SCOPES;

	}

	public function tearDown(): void {

		\api\ApiSetting::$devScopes = NULL;
		\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($this->eStructure['id']);

		unset($_SERVER['HTTP_X_STRUCTURE']);

		$this->setAdminOnline();

		parent::tearDown();

	}

	protected function getDecorUser(string $email): \user\User {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get();

		$this->assertDecorPresent($eUser->notEmpty(), 'le compte '.$email.' du décor (structure/configure/fixtureAi)');

		return $eUser;

	}

	/**
	 * Le membre de F1 sous `$email`, passé à un rôle qui ne tient que la gestion des ventes. Le décor ne porte aucun rôle
	 * de vente seule, et le rôle d'un membre du décor ne se retouche que dans la transaction. Deux vendeurs d'une même
	 * méthode partagent le rôle, dont le nom est unique dans la structure.
	 */
	protected function getSeller(string $email): \user\User {

		$eUser = $this->getDecorUser($email);

		$eRole = $this->once('roleSeller', function() {

			// Sans build() : le rôle n'a qu'un nom à vérifier, posé par le test, et ses droits sont le cas éprouvé
			$eRole = new \structure\Role([
				'name' => 'zzTest caisse',
				'fqn' => NULL,
				'structure' => $this->eStructure,
				'admin' => FALSE,
				'planning' => \structure\Role::DENIED,
				'selling' => TRUE,
			]);

			\structure\RoleLib::create($eRole);

			return $eRole;

		});

		$eMember = \structure\MemberLib::getByUserAndStructure($eUser, $this->eStructure);

		$this->assertDecorPresent($eMember->notEmpty(), 'le compte '.$email.' est membre de F1');

		$eMember['role'] = $eRole;

		\structure\MemberLib::update($eMember, ['role']);

		return $eUser;

	}

	/**
	 * Un appel du jeton officiel de `$eUser`, sous l'en-tête `X-Structure` de F1 ou de `$structure`. L'API connecte sa
	 * personne à chaque appel autorisé : l'administrateur du décor revient en ligne après.
	 */
	protected function callAs(\user\User $eUser, string $method, string $route, array $get = [], array $body = [], ?int $structure = NULL): array {

		\api\ApiSetting::$devAccessToken = fn() => $this->getDevOfficialAccessToken($eUser);

		$_SERVER['HTTP_X_STRUCTURE'] = (string)($structure ?? $this->eStructure['id']);

		try {
			return $this->callApi($method, $route, $body, $get);
		} finally {
			unset($_SERVER['HTTP_X_STRUCTURE']);
			\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($this->eStructure['id']);
			$this->setAdminOnline();
		}

	}

	protected function assertRefused(string $code, int $status, array $response, string $message): void {

		$this->assertEquals([$status, $code], [$response['status'], $response['body'][0]['code'] ?? NULL], $message);

	}

	/**
	 * Un marché ouvert de F2, que la clé de F1 ne trouve pas, avec un service pris : la route aurait de quoi rendre. Le
	 * marché s'écrit dans la transaction, sans article, les produits du décor étant ceux de F1.
	 */
	protected function createMarketForeign(\structure\Structure $eStructureForeign, string $key): Sale {

		$eSaleMarketForeign = $this->createMarket(['structure' => $eStructureForeign, 'preparationStatus' => Sale::SELLING]);

		$this->takeService($eSaleMarketForeign, $key);

		return $eSaleMarketForeign;

	}

}
?>
