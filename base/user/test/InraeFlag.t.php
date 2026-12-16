<?php
namespace user;

/**
 * Le drapeau des écrans du partenariat INRAE (`UserSetting::isInraeEnabled()`) :
 * 1. sa valeur par environnement : tout le monde en dev, la liste en production et en démo, personne
 *    dans le bac à sable ;
 * 2. sa règle : un booléen vaut pour tout le monde, une liste n'ouvre que ses comptes, et ni le
 *    visiteur sans compte ni le compte de l'API n'y sont en production ;
 * 3. côté fermé, la closure reposée à la valeur de production : la liste des propriétés du profil
 *    perd `profileVisibility`, qu'elle garde côté ouvert.
 *
 * Aucun identifiant réel : la règle se juge sur une liste synthétique, et la valeur de production se
 * lit sur `INRAE_USERS` elle-même, vide dans la copie publique du dépôt. Aucune écriture.
 *
 * Lancement : dev/test package=user file=InraeFlag
 */
class InraeFlagTest extends \Test {

	const USER_LISTED = 101;
	const USER_OTHER = 102;

	private \Closure $inraeEnabledInitial;
	private \Closure $forumOpenInitial;

	public function setUp(): void {
		$this->inraeEnabledInitial = UserSetting::$inraeEnabled;
		$this->forumOpenInitial = \main\MainSetting::$forumOpen;
	}

	public function tearDown(): void {
		UserSetting::$inraeEnabled = $this->inraeEnabledInitial;
		\main\MainSetting::$forumOpen = $this->forumOpenInitial;
	}

	public function testUsersByEnvironment(): void {

		$this->assertEquals(TRUE, UserSetting::getInraeUsers(ENV_DEV), 'en dev, tout le monde');
		$this->assertEquals(UserSetting::INRAE_USERS, UserSetting::getInraeUsers(ENV_PROD), 'en production, la liste');
		$this->assertEquals(UserSetting::INRAE_USERS, UserSetting::getInraeUsers(ENV_DEMO), 'la démo ouvre comme la production');
		$this->assertEquals([], UserSetting::getInraeUsers(ENV_SANDBOX), 'dans le bac à sable, personne');
		$this->assertEquals(UserSetting::INRAE_USERS, UserSetting::getInraeUsers(ENV_YESTERDAY), 'hier ouvre comme la production, dont il porte les comptes');

	}

	public function testRule(): void {

		$eUserListed = new User(['id' => self::USER_LISTED]);
		$eUserOther = new User(['id' => self::USER_OTHER]);
		$users = [self::USER_LISTED];

		$this->assertTrue(UserSetting::acceptsInrae($eUserOther, TRUE), 'TRUE ouvre un compte quelconque');
		$this->assertTrue(UserSetting::acceptsInrae(new User(), TRUE), 'TRUE ouvre aussi le visiteur sans compte, comme la dev le faisait');
		$this->assertFalse(UserSetting::acceptsInrae($eUserListed, FALSE), 'FALSE ferme même un compte de la liste');

		$this->assertTrue(UserSetting::acceptsInrae($eUserListed, $users), 'un compte de la liste');
		$this->assertFalse(UserSetting::acceptsInrae($eUserOther, $users), 'un compte hors de la liste');
		$this->assertFalse(UserSetting::acceptsInrae(new User(), $users), 'le visiteur sans compte');
		$this->assertFalse(UserSetting::acceptsInrae($eUserListed, []), 'une liste vide, celle du bac à sable et de la copie publique');

	}

	public function testClosedInProduction(): void {

		$this->assertFalse(UserSetting::acceptsInrae(new User(), UserSetting::getInraeUsers(ENV_PROD)), 'en production, le visiteur sans compte de la fiche publique');

		if(UserSetting::$apiUserId !== NULL) {
			$this->assertFalse(UserSetting::acceptsInrae(new User(['id' => UserSetting::$apiUserId]), UserSetting::getInraeUsers(ENV_PROD)), 'en production, le compte de l\'API');
		}

	}

	/**
	 * La liste des propriétés du profil ne garde `profileVisibility` que pour qui gère la ferme (base/structure,
	 * `ProfileTest::testProfileVisibilityReservedToWhoManages()`) : ici, le seul drapeau INRAE, communauté fermée,
	 * sur une ferme dont le compte est réputé gérer, sans base.
	 */
	public function testProfileVisibilityFollowsTheFlag(): void {

		$eUserOther = new User(['id' => self::USER_OTHER]);
		$eStructure = new class(['id' => 1]) extends \structure\Structure {
			public function canManageBy(User $eUser): bool {
				return TRUE;
			}
		};

		\main\MainSetting::$forumOpen = fn(User $eUser): bool => FALSE;

		UserSetting::$inraeEnabled = fn(User $eUser): bool => UserSetting::acceptsInrae($eUser, UserSetting::getInraeUsers(ENV_PROD));

		$this->assertFalse(in_array('profileVisibility', \structure\StructureLib::getPropertiesProfile($eStructure, $eUserOther), TRUE), 'en production, un compte hors de la liste ne règle pas la visibilité');
		$this->assertFalse(in_array('profileVisibility', \structure\StructureLib::getPropertiesProfile($eStructure, new User()), TRUE), 'en production, le visiteur sans compte non plus');

		UserSetting::$inraeEnabled = fn(User $eUser): bool => UserSetting::acceptsInrae($eUser, UserSetting::getInraeUsers(ENV_DEV));

		$this->assertTrue(in_array('profileVisibility', \structure\StructureLib::getPropertiesProfile($eStructure, $eUserOther), TRUE), 'en dev, tout compte la règle');

	}

}
?>
