<?php
namespace thirdParty;

/**
 * Le membre de la structure relié à un tiers (ThirdParty::user, décidé le 2026-10-31) : seul un
 * membre actif de l'équipe se relie, et un membre ne se relie qu'à un tiers. Le tiers d'un associé
 * ne se reconnaît que s'il porte un compte courant et un seul (ThirdPartyLib::getAssociateByUser()).
 *
 * Lancement : dev/test package=thirdParty file=ThirdPartyUser
 */
class ThirdPartyUserTest extends \account\AccountingTest {

	const CLASS_FIRST = \account\AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS.'901';
	const CLASS_SECOND = \account\AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS.'902';

	public function testAMemberIsLinked(): void {

		$eUser = $this->getMember();

		$fw = new \FailWatch();
		$eThirdParty = $this->createThirdParty('TEST membre relié', $eUser);

		$this->assertTrue($fw->ok(), 'un membre de l\'équipe se relie au tiers');
		$this->assertEquals($eUser['id'], ThirdPartyLib::getById($eThirdParty['id'], ['user'])['user']['id'], 'le tiers porte le membre');

	}

	public function testAnOutsiderIsRefused(): void {

		$fw = new \FailWatch();
		$this->build(['user' => $this->getOutsider()['id']]);

		$this->assertTrue($fw->has('ThirdParty::user.member'), 'une personne hors de l\'équipe est refusée');

	}

	public function testAMemberLinksOneThirdPartyOnly(): void {

		$eUser = $this->getMember();

		$eThirdPartyFirst = $this->createThirdParty('TEST membre relié A', $eUser);

		$fw = new \FailWatch();
		$this->build(['user' => $eUser['id']]);
		$this->assertTrue($fw->has('ThirdParty::user.duplicate'), 'le membre d\'un autre tiers est refusé');

		$fw = new \FailWatch();
		$this->build(['user' => $eUser['id']], $eThirdPartyFirst);
		$this->assertTrue($fw->ok(), 'le tiers qui le porte peut le reposer sur lui-même');

	}

	public function testAnEmptyFieldUnlinks(): void {

		$fw = new \FailWatch();
		$eThirdParty = $this->build(['user' => '']);

		$this->assertTrue($fw->ok(), 'un champ vide ne lève rien');
		$this->assertTrue($eThirdParty['user']->empty(), 'et ne relie personne');

	}

	public function testTheAssociateHasOneCurrentAccount(): void {

		$eUser = $this->getMember();

		$this->assertTrue(ThirdPartyLib::getAssociateByUser($eUser)->empty(), 'un membre relié à aucun tiers n\'est pas un associé');

		$eThirdParty = $this->createThirdParty('TEST associé', $eUser);

		$this->assertTrue(ThirdPartyLib::getAssociateByUser($eUser)->empty(), 'relié à un tiers sans compte courant, non plus');

		$eFinancialYear2025 = $this->findFinancialYearByYear('2025');
		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		$this->createAccount(self::CLASS_FIRST, $eFinancialYear2026, $eThirdParty);

		$this->assertEquals($eThirdParty['id'], ThirdPartyLib::getAssociateByUser($eUser)['id'], 'un compte courant le désigne');

		$this->createAccount(self::CLASS_FIRST, $eFinancialYear2025, $eThirdParty);

		$this->assertEquals($eThirdParty['id'], ThirdPartyLib::getAssociateByUser($eUser)['id'], 'le même compte sur deux exercices reste un seul compte');

		$this->createAccount(self::CLASS_SECOND, $eFinancialYear2026, $eThirdParty);

		$this->assertTrue(ThirdPartyLib::getAssociateByUser($eUser)->empty(), 'deux comptes courants laissent la question ouverte');

	}

	public function testTheAccruedInterestAccountIsNotACurrentAccount(): void {

		$eUser = $this->getMember();
		$eThirdParty = $this->createThirdParty('TEST associé intérêts', $eUser);

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		$this->createAccount(self::CLASS_FIRST, $eFinancialYear, $eThirdParty);
		$this->createAccount('45580001', $eFinancialYear, $eThirdParty);

		$this->assertEquals($eThirdParty['id'], ThirdPartyLib::getAssociateByUser($eUser)['id'], 'un compte d\'intérêts courus (4558) ne compte pas comme un second compte courant');

	}

	public function testADeactivatedAccountIsNotACurrentAccount(): void {

		$eUser = $this->getMember();
		$eThirdParty = $this->createThirdParty('TEST associé compte désactivé', $eUser);

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		$this->createAccount(self::CLASS_FIRST, $eFinancialYear, $eThirdParty);
		$this->createAccount(self::CLASS_SECOND, $eFinancialYear, $eThirdParty, \account\Account::INACTIVE);

		$this->assertEquals($eThirdParty['id'], ThirdPartyLib::getAssociateByUser($eUser)['id'], 'un compte courant désactivé ne compte pas comme un second compte courant');

	}

	public function testAClosedAccountIsNotProposed(): void {

		$eUser = $this->getMember();

		// Le décor veut un compte fermé resté dans l'équipe, ce que la fermeture d'un compte laisse (DropLib)
		\user\User::model()->update($eUser, ['status' => \user\User::CLOSED]);

		$eThirdParty = new ThirdParty();
		ThirdPartyLib::loadUsers($eThirdParty);

		$this->assertFalse($eThirdParty['cUser']->offsetExists($eUser['id']), 'un compte fermé n\'est pas proposé');

		$fw = new \FailWatch();
		$this->build(['user' => $eUser['id']]);
		$this->assertTrue($fw->has('ThirdParty::user.member'), 'et ne se relie pas');

	}

	private function getMember(): \user\User {

		$cUser = \structure\MemberLib::getUsersActiveByStructure(\structure\Structure::getConnected());

		$this->assertTrue($cUser->notEmpty(), 'contrôle du décor : la structure a une équipe');

		return $cUser->first();

	}

	private function getOutsider(): \user\User {

		$cUser = \structure\MemberLib::getUsersActiveByStructure(\structure\Structure::getConnected());

		return \user\User::model()
			->select(['id'])
			->whereId('NOT IN', $cUser->getIds())
			->sort(['id' => SORT_ASC])
			->get();

	}

	private function build(array $input, ThirdParty $eThirdParty = new ThirdParty()): ThirdParty {

		$eThirdParty->build(array_keys($input), $input, new \PropertyList($eThirdParty->exists() ? 'update' : 'create'));

		return $eThirdParty;

	}

	private function createThirdParty(string $name, \user\User $eUser): ThirdParty {

		$eThirdParty = new ThirdParty();
		$eThirdParty->build(['name', 'user'], ['name' => $name, 'user' => $eUser['id']]);

		ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	// Sans build() : le compte posé ici éprouve le compte de getAssociateByUser(), pas la saisie d'un compte du plan.
	private function createAccount(string $class, \financialYear\FinancialYear $eFinancialYear, ThirdParty $eThirdParty, string $status = \account\Account::ACTIVE): void {

		$eAccount = new \account\Account([
			'financialYear' => $eFinancialYear,
			'class' => $class,
			'thirdParty' => $eThirdParty,
			'description' => 'TEST compte '.$class,
			'custom' => TRUE,
			'visible' => TRUE,
			'status' => $status,
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		\account\Account::model()->insert($eAccount);

	}

}
?>
