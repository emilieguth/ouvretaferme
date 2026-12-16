<?php
namespace structure;

/**
 * Le décor des invitations à plusieurs adresses (`InviteCollectionTest`, `InviteCollectionRollBackTest`) :
 * l'AMAP A1 et le groupe G4 de `FixtureLib`, et deux comptes du décor, dont l'un est fait
 * administrateur de l'AMAP dans la transaction de la méthode, annulée en `tearDown()`.
 *
 * Abstraite, donc ignorée par `TestLib::run()`.
 */
abstract class InviteCollectionFixtureTest extends \dev\TransactionTest {

	/** Fait administrateur de l'AMAP le temps de la méthode : il n'appartient à aucune structure. */
	const EMAIL_ADMIN = 'decor.sans.structure@example.org';

	/** Membre de l'AMAP sans l'administrer. */
	const EMAIL_REFERENT = 'decor.a1.referent@example.org';

	const EXPIRES_AT = '2026-12-31';

	protected function getTransactionModel(): \ModuleModel {
		return Invite::model();
	}

	public function setUp(): void {
		parent::setUp();
		$this->forgetStatics();
	}

	public function tearDown(): void {
		parent::tearDown();
		$this->forgetStatics();
	}

	/** L'AMAP du décor, avec un administrateur connecté le temps de la méthode ; vide sans décor, la méthode ayant échoué. */
	protected function getAmap(): Structure {

		$eStructure = $this->getStructure(FixtureLib::A1);
		$eUser = $this->getUser(self::EMAIL_ADMIN);

		if($this->assertDecorPresent($eStructure->isAmap() and $eUser->notEmpty(), 'l\'AMAP A1 et le compte '.self::EMAIL_ADMIN) === FALSE) {
			return new Structure();
		}

		MemberLib::create(new Member([
			'user' => $eUser,
			'structure' => $eStructure,
			'role' => RoleLib::getOne($eStructure, 'admin'),
			'status' => Member::IN
		]));

		$this->forgetStatics();

		\user\ConnectionLib::setOnline($eUser);

		return $eStructure;

	}

	/** Les invitations des adresses du test, par adresse : rôle, limite et expiration. */
	protected function getInvites(Structure $eStructure): array {

		$invites = [];

		$cInvite = Invite::model()
			->select(['email', 'memberRole', 'limit', 'expiresAt'])
			->whereStructure($eStructure)
			->whereEmail('LIKE', 'zztest.ic.%')
			->getCollection();

		foreach($cInvite as $eInvite) {
			$invites[$eInvite['email']] = [$eInvite['memberRole']['id'], $eInvite['limit'], $eInvite['expiresAt']];
		}

		ksort($invites);

		return $invites;

	}

	/**
	 * La route jouée sous le compte en ligne, ou sous `$eUser` : sa classe d'action, puis les clés des
	 * refus d'un `FailAction`.
	 */
	protected function post(array $input, \user\User $eUser = new \user\User()): array {

		$eUserBefore = \user\ConnectionLib::getOnline();

		if($eUser->notEmpty()) {
			\user\ConnectionLib::setOnline($eUser);
			$this->forgetStatics();
		}

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input];

		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'structure/invite:doCreateCollection'), $data);
			return ['aucune action', NULL];
		} catch(\FailAction $action) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
			return [\FailAction::class, array_values(array_unique(array_column($fail->format(), 0)))];
		} catch(\Action $action) {
			return [get_class($action), NULL];
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$method->setValue(NULL, $methodBefore);
			\user\ConnectionLib::setOnline($eUserBefore);
			$this->forgetStatics();
		}

	}

	protected function getStructure(int $id): Structure {

		return Structure::model()
			->select(Structure::getSelection())
			->whereId($id)
			->get();

	}

	protected function getUser(string $email): \user\User {

		return \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get();

	}

	/** Le membre en ligne et les rôles sont mémoïsés par processus : sans cette purge, l'administrateur posé resterait invisible. */
	protected function forgetStatics(): void {

		foreach([Structure::class, MemberLib::class] as $class) {

			foreach(new \ReflectionClass($class)->getProperties(\ReflectionProperty::IS_STATIC) as $property) {

				if($property->getDeclaringClass()->getName() === $class and $property->hasDefaultValue()) {
					$property->setValue(NULL, $property->getDefaultValue());
				}

			}

		}

	}

}
?>