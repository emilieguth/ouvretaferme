<?php
namespace structure;

/**
 * La copie d'un rôle ramenée aux scopes d'un jeton de l'API (`RoleLib::restrictByScopes()`) : ce qu'un administrateur
 * y garde et ce qu'il y perd. La table elle-même est tenue par `RoleScopeSentinel`, les droits sous un appel par
 * `main/main/test/ApiTokenBound.t.php`.
 *
 * Lancement : dev/test package=structure file=RoleRestrictByScopes
 */
class RoleRestrictByScopesTest extends \Test {

	/**
	 * Sans scope, le rôle d'un administrateur ferme toutes ses colonnes, même lues par `admin` (`Member::isRole()`), et
	 * sous tous les scopes la copie reste bornée, ce qui ferme l'administration (`Structure::canAdminister()`).
	 */
	public function testRestrictedRoleNeverAdministers(): void {

		$eRole = new Role();

		foreach(Role::model()->getProperties() as $property) {
			$eRole[$property] = match(Role::model()->getPropertyType($property)) {
				'bool' => TRUE,
				'enum' => Role::model()->getPropertyEnum($property)[0],
				default => NULL,
			};
		}

		$eRole['fqn'] = 'admin';

		$eRoleNone = RoleLib::restrictByScopes($eRole, []);

		foreach(RoleLib::ROLE_SCOPES as $property => $rule) {
			if(is_array($rule) and array_key_exists('usages', $rule)) {
				$this->assertTrue(in_array($eRoleNone[$property], [FALSE, Role::DENIED], TRUE), 'Sans scope, Role::'.$property.' est fermé');
			}
		}

		$this->assertTrue(RoleLib::opensAnyRight($eRoleNone), 'Sans scope, l\'administrateur reste membre : la gestion n\'a pas de colonne');
		$this->assertFalse(new Member(['role' => $eRoleNone])->isRole('planning', Role::FULL), 'Sans scope, admin n\'ouvre pas une colonne fermée');
		$this->assertFalse($eRole->isBounded(), 'Un rôle lu en base n\'est pas borné');

		$eRoleAll = RoleLib::restrictByScopes($eRole, [...\api\ApiSetting::OAUTH_SCOPE_NAMES, ...\api\ApiSetting::PERSONAL_SCOPE_NAMES]);

		$this->assertTrue($eRoleAll->isBounded(), 'Sous tous les scopes, la copie reste bornée et n\'administre pas');
		$this->assertEquals(NULL, $eRoleAll['fqn'], 'Sous tous les scopes, la copie n\'est pas un rôle de l\'équipe d\'un réseau');
		$this->assertEquals(Role::OWN, $eRoleAll['sections']);

	}

	/** `Role::grants()` ne lit pas `admin` sur une copie bornée, dont les colonnes portent déjà ce qu'il garde. */
	public function testGrantsReadsTheBoundedColumns(): void {

		$eRole = new Role();

		foreach(Role::model()->getProperties() as $property) {
			$eRole[$property] = match(Role::model()->getPropertyType($property)) {
				'bool' => TRUE,
				'enum' => Role::model()->getPropertyEnum($property)[0],
				default => NULL,
			};
		}

		$eRole['admin'] = TRUE;

		$this->assertTrue($eRole->grants('planning'), 'Un administrateur lu en base a tous les droits');
		$this->assertFalse(RoleLib::restrictByScopes($eRole, ['commercialisation:write'])->grants('planning'), 'Borné à la vente, il ne planifie pas');
		$this->assertTrue(RoleLib::restrictByScopes($eRole, ['commercialisation:write'])->grants('selling'), 'Borné à la vente, il vend');

	}

}
?>
