<?php
namespace structure;

/**
 * La table qui ramène un rôle aux scopes d'un jeton de l'API (`RoleLib::ROLE_SCOPES`) couvre-t-elle encore le modèle ?
 *
 * Elle est l'inventaire des colonnes de `Role`, et c'est le modèle qui fait foi : une colonne de droit ajoutée au
 * `.yml` sans entrée ne serait pas posée sur le rôle borné, et chaque lecture de ce droit sous un jeton lèverait
 * « Property is not set » au lieu de rendre un droit fermé.
 * Aucun droit sans correspondance de scope : une colonne se recopie seulement si elle ne donne aucun droit, et cette
 * sentinelle en tient la liste, avec la raison de chacune.
 *
 * Les comportements de la borne sont dans `main/main/test/ApiTokenBound.t.php`.
 *
 * Lancement : dev/test package=structure file=RoleScopeSentinel
 */
class RoleScopeSentinelTest extends \Test {

	/** Les colonnes que la copie bornée recopie, aucune ne donnant de droit. */
	const COPIED = [
		'id' => 'identifie le rôle',
		'name' => 'son nom, affiché',
		'structure' => 'la structure du rôle, que la borne des structures juge par ailleurs',
		'visibility' => 'dit si le rôle se propose dans l\'équipe, n\'ouvre rien à qui le porte',
		'locked' => 'dit si le rôle se modifie à l\'écran, n\'ouvre rien à qui le porte',
		'createdAt' => 'une date',
	];

	/** Toute propriété du modèle a son entrée, et toute entrée nomme une propriété du modèle. */
	public function testEveryPropertyIsDeclared(): void {

		$properties = Role::model()->getProperties();

		foreach($properties as $property) {
			$this->assertTrue(
				array_key_exists($property, RoleLib::ROLE_SCOPES),
				'La colonne Role::'.$property.' n\'a pas d\'entrée dans RoleLib::ROLE_SCOPES : y dire ce qu\'elle devient sous un jeton de l\'API (le modèle fait foi)'
			);
		}

		foreach(array_keys(RoleLib::ROLE_SCOPES) as $property) {
			$this->assertTrue(
				in_array($property, $properties, TRUE),
				'RoleLib::ROLE_SCOPES déclare '.$property.', qui n\'est plus une colonne de Role : retirer l\'entrée'
			);
		}

	}

	/** Une colonne recopiée est l'une de celles qui ne donnent aucun droit, et chacune de celles-là l'est. */
	public function testOnlyRightlessColumnsAreCopied(): void {

		foreach(RoleLib::ROLE_SCOPES as $property => $rule) {

			if($rule === RoleLib::ROLE_COPIED) {
				$this->assertTrue(
					array_key_exists($property, self::COPIED),
					'Role::'.$property.' est recopié sous un jeton : une colonne de droit se borne par des usages (\'usages\') ou une valeur fixe (\'value\'), seule une colonne sans droit se déclare dans RoleScopeSentinelTest::COPIED'
				);
			}

		}

		foreach(array_keys(self::COPIED) as $property) {
			$this->assertTrue(
				(RoleLib::ROLE_SCOPES[$property] ?? NULL) === RoleLib::ROLE_COPIED,
				'RoleScopeSentinelTest::COPIED cite '.$property.', que RoleLib::ROLE_SCOPES ne recopie pas : retirer la ligne de COPIED'
			);
		}

	}

	/**
	 * Chaque valeur de la table appartient à l'ensemble déclaré : une valeur fixe que la colonne accepte, des usages
	 * qui sont des scopes de l'API, une règle de lecture que la colonne sait porter.
	 */
	public function testEveryRuleIsWellFormed(): void {

		$model = Role::model();
		$usagesKnown = array_unique(array_map(
			fn(string $scope) => strtok($scope, ':'),
			[...\api\ApiSetting::OAUTH_SCOPE_NAMES, ...\api\ApiSetting::PERSONAL_SCOPE_NAMES]
		));

		foreach(RoleLib::ROLE_SCOPES as $property => $rule) {

			if($rule === RoleLib::ROLE_COPIED) {
				continue;
			}

			if($rule === RoleLib::ROLE_MANAGE) {
				$this->assertEquals('admin', $property, 'RoleLib::ROLE_MANAGE ne vaut que pour Role::admin, que Structure::canAdminister() referme sous un jeton');
				continue;
			}

			$this->assertTrue(is_array($rule), 'La règle de Role::'.$property.' est RoleLib::ROLE_COPIED ou un tableau');

			$type = $model->getPropertyType($property);

			if(array_key_exists('value', $rule)) {

				$this->assertEquals(['value'], array_keys($rule), 'La règle fixe de Role::'.$property.' ne porte que \'value\'');

				$value = $rule['value'];

				$accepted = match($type) {
					'bool' => is_bool($value),
					'enum' => in_array($value, $model->getPropertyEnum($property), TRUE),
					default => ($value === NULL),
				};

				$this->assertTrue($accepted, 'La valeur fixe de Role::'.$property.' est une valeur de sa colonne');
				continue;

			}

			$this->assertEquals(['usages', 'read'], array_keys($rule), 'La règle bornée de Role::'.$property.' porte \'usages\' puis \'read\'');
			$this->assertTrue(in_array($type, ['bool', 'enum'], TRUE), 'Role::'.$property.' bornée par des usages est un booléen ou un niveau');
			$this->assertTrue($rule['usages'] !== [], 'Role::'.$property.' nomme au moins un usage');

			foreach($rule['usages'] as $usage) {
				$this->assertTrue(in_array($usage, $usagesKnown, TRUE), 'L\'usage '.$usage.' de Role::'.$property.' est un scope de l\'API (ApiSetting)');
			}

			if($type === 'bool') {
				$this->assertTrue(is_bool($rule['read']), 'La lecture de Role::'.$property.' (booléen) vaut TRUE ou FALSE');
			} else {

				$this->assertEquals(Role::LIMITED, $rule['read'], 'La lecture de Role::'.$property.' (niveau) plafonne à Role::LIMITED');

				foreach([Role::FULL, Role::LIMITED, Role::DENIED] as $level) {
					$this->assertTrue(in_array($level, $model->getPropertyEnum($property), TRUE), 'Role::'.$property.' porte le niveau '.$level);
				}

			}

		}

	}

}
?>
