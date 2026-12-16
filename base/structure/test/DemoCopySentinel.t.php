<?php
namespace structure;

/**
 * Le rechargement nocturne de la démonstration passera-t-il encore ?
 *
 * Ce qui borne l'`INSERT ... SELECT` d'une table de la base commune, c'est sa colonne `structure` :
 * sans elle, `getCopyCondition()` rend `1`, et la table part entière, avec les lignes de tout le
 * parc, dans une démonstration publique.
 *
 * Rien dans le code ne rappelle `Demo.l.php` à qui ajoute une table de service dans un autre
 * package, des mois plus tard : d'où cette sentinelle, qui ne vérifie aucun comportement mais un
 * inventaire, et échoue en nommant l'écart. Elle compare dans les deux sens, le module apparu qui
 * n'est pas déclaré et la déclaration devenue fausse parce que la colonne ou le module a disparu.
 *
 * Le contrôle complet reste l'exécution : `structure/cron/demo` en dev. La sentinelle attrape ce
 * qui se dérive du code, y compris sur une table encore vide, que l'exécution laisse passer.
 *
 * Lancement : dev/test package=structure file=DemoCopySentinel
 */
class DemoCopySentinelTest extends \Test {

	/**
	 * Les modules que la copie écarte pour la seule raison qu'un de leurs secrets est non nullable,
	 * et pourquoi ils peuvent manquer à la démonstration.
	 */
	const SECRET_REQUIRED_MODULES = [];

	/**
	 * Les modules nommés `History` que la copie garde, parce que le produit les lit pour calculer.
	 */
	const HISTORY_COPIED = [
		'structure\ConfigurationHistory' => 'la configuration datée (assujettissement à la TVA, exigibilité) que la comptabilité relit période par période',
	];

	private function getCopiedModules(): array {

		$modules = [];

		foreach(DemoLib::getModules() as $module => $m) {

			if(DemoLib::canCopyModule($m)) {
				$modules[$module] = $m;
			}

		}

		return $modules;

	}

	/**
	 * La propriété serait-elle mise à NULL par la copie parce qu'elle pointe vers un module qui ne
	 * part pas ? La question est celle de `copy()` : `DemoLib::canCopyModule()` posée au module visé.
	 */
	private function isNulled(\ModuleModel $m, string $property, array $modulesCopied): bool {

		$module = $m->getPropertyToModule($property);

		if($module === NULL) {
			return FALSE;
		}

		return (isset($modulesCopied[$module]) === FALSE);

	}

	/**
	 * La copie prend-elle la table entière ? Seules la table des structures et les tables qui ont une
	 * colonne `structure` sont bornées à la structure copiée (`DemoLib::getCopyCondition()`). La
	 * condition qu'un package y ajoute ne compte pas : rien ne dit qu'elle borne la structure.
	 */
	private function isCopiedWhole(\ModuleModel $m): bool {
		return (
			$m->getModule() !== 'structure\\Structure' and
			$m->hasProperty('structure') === FALSE
		);
	}

	/**
	 * Chaque table copiée entière est-elle déclarée ?
	 *
	 * Une table de la base commune sans colonne `structure` part avec les lignes de toutes les
	 * structures. Tant qu'elle est vide, personne ne le voit ; ses premières lignes partent dans la
	 * démonstration publique de la nuit suivante.
	 */
	public function testTableCopiedWholeIsDeclared(): void {

		foreach($this->getCopiedModules() as $module => $m) {

			if(
				in_array($m->getPackage(), StructureSetting::getPackages()) or
				$this->isCopiedWhole($m) === FALSE
			) {
				continue;
			}

			$this->assertTrue(
				in_array($module, DemoLib::getModulesWhole()),
				$module." n'a pas de colonne structure : la table ".$m->getTable()." part entière dans la démonstration, à déclarer dans COPY_MODULE_WHOLE si c'est voulu, sinon dans COPY_MODULE_EXCLUDE"
			);

		}

	}

	/**
	 * Un historique part-il dans la démonstration ?
	 *
	 * Un historique trace ce que des personnes ont fait, envoyé ou reçu : des adresses, des identifiants
	 * de comptes, des fichiers entiers. La copie est publique, et rien ne rappelle `Demo.l.php` à qui en
	 * crée un dans un autre package.
	 */
	public function testHistoryIsNotCopied(): void {

		$modules = $this->getCopiedModules();

		foreach($modules as $module => $m) {

			if(str_ends_with($module, 'History') === FALSE) {
				continue;
			}

			$this->assertTrue(
				isset(self::HISTORY_COPIED[$module]),
				$module." est un historique que la copie emporte : à déclarer dans COPY_MODULE_EXCLUDE (ou dans getDemoModulesExclude() de son package), ou dans HISTORY_COPIED si le produit le lit pour calculer"
			);

		}

		foreach(self::HISTORY_COPIED as $module => $reason) {
			$this->assertTrue(isset($modules[$module]), $module." n'est plus copié : l'exception se retire");
		}

	}

	/**
	 * Un historique s'écarte-t-il par une liste de la copie ?
	 *
	 * Le vidage de l'anonymisation l'écarte aussi, mais le journal d'un package fermé y entre par
	 * `getAnonymizeTruncate()`, que `main/package.c.php` liste tel qu'il a été déployé : un fichier
	 * poussé sans ses observateurs neufs laisserait partir le journal en clair, et le dev, qui régénère
	 * ce fichier, ne le verrait pas. `getDemoModulesExclude()` passe aussi par un observateur, mais celui
	 * du package qui porte le module, déployé avec lui.
	 */
	public function testHistoryIsExcludedByName(): void {

		foreach(DemoLib::getModules() as $module => $m) {

			if(
				str_ends_with($module, 'History') === FALSE or
				isset(self::HISTORY_COPIED[$module])
			) {
				continue;
			}

			$this->assertTrue(
				in_array($m->getPackage(), DemoLib::COPY_PACKAGE_EXCLUDE) or in_array($module, DemoLib::getModulesExclude()),
				$module." n'est écarté de la copie que par l'anonymisation : à déclarer dans COPY_PACKAGE_EXCLUDE ou COPY_MODULE_EXCLUDE (ou dans getDemoModulesExclude() de son package)"
			);

		}

	}

	/**
	 * Un module que l'export ne publie pas s'écarte-t-il de la copie ?
	 *
	 * Un module privé dans `MainSetting::EXPORT_PRIVATE_PATHS` alors que son package est publié est propre
	 * à l'exploitant, et cette marque est la seule qui le distingue des modules que la démonstration
	 * emporte quand il n'est pas un historique. Un package privé en entier n'en dit rien : la marque se
	 * lit module par module, dans un package publié. La copie publique ne porte pas ces modules, et le cas
	 * n'y relève rien.
	 */
	public function testClosedModuleIsExcludedByName(): void {

		foreach(DemoLib::getModules() as $module => $m) {

			[$package, $name] = explode('\\', $module, 2);
			$path = \Package::getApp($package).'/'.$package.'/';

			if(
				\main\MainSetting::isExportPrivate($path) or
				\main\MainSetting::isExportPrivate($path.'module/'.$name.'.m.php') === FALSE
			) {
				continue;
			}

			$this->assertTrue(
				in_array($package, DemoLib::COPY_PACKAGE_EXCLUDE) or in_array($module, DemoLib::getModulesExclude()),
				$module." est un module que l'export ne publie pas et que la copie emporte : à déclarer dans COPY_PACKAGE_EXCLUDE ou COPY_MODULE_EXCLUDE"
			);

		}

	}

	/**
	 * Le remplacement par `id` de `COPY_PROPERTY_ID` a-t-il encore lieu d'être ?
	 */
	public function testDeclaredExceptionIsStillOne(): void {

		$modules = $this->getCopiedModules();

		foreach(DemoLib::COPY_PROPERTY_ID as $module => $properties) {

			if($this->assertTrue(isset($modules[$module]), $module." est encore copié") === FALSE) {
				continue;
			}

			foreach($properties as $property) {

				if($this->assertTrue($modules[$module]->hasProperty($property), $module.".".$property." existe encore") === FALSE) {
					continue;
				}

				$this->assertFalse(
					$modules[$module]->isPropertyNull($property),
					$module.".".$property." est devenue nullable : le remplacement par `id` dans copy() se retire"
				);

			}

		}

	}

	/**
	 * Une colonne mise à NULL par la copie accepte-t-elle NULL ?
	 *
	 * Une référence vers un module écarté arrête l'insertion si le schéma refuse NULL. Une propriété
	 * écartée ou anonymisée reçoit la valeur vide de son type, que tient `DemoAnonymizeSentinel.t.php`.
	 */
	public function testNulledPropertyAcceptsNull(): void {

		$modulesCopied = $this->getCopiedModules();

		foreach($modulesCopied as $module => $m) {

			foreach($m->getProperties() as $property) {

				if(
					in_array($property, DemoLib::COPY_PROPERTY_ID[$module] ?? []) or
					in_array($property, DemoLib::COPY_PROPERTY_EMPTY[$module] ?? [])
				) {
					continue;
				}

				if($this->isNulled($m, $property, $modulesCopied) === FALSE) {
					continue;
				}

				$this->assertTrue(
					$m->isPropertyNull($property),
					$module.".".$property." est mise à NULL par la copie mais le schéma la refuse"
				);

			}

		}

	}

	/**
	 * Chaque déclaration de `Demo.l.php` désigne-t-elle encore quelque chose ?
	 *
	 * Une entrée qui ne désigne plus rien ne fait pas tomber la copie, elle ment : une colonne
	 * renommée reste dans la liste d'anonymisation sous son ancien nom, et part en clair dans une
	 * démonstration publique sans que personne ne s'en aperçoive.
	 */
	public function testDeclarationStillPointsSomewhere(): void {

		$modules = DemoLib::getModules();
		$modulesExclude = DemoLib::getModulesExclude();
		$packages = array_keys(\Package::getList());

		foreach(DemoLib::COPY_PACKAGE_EXCLUDE as $package) {

			// La copie publiée retire des packages entiers (`admin`, `training`) : leur exclusion se juge dans le dépôt de l'équipe
			if(\dev\SentinelLib::isExport() and in_array($package, $packages) === FALSE) {
				continue;
			}

			$this->assertTrue(in_array($package, $packages), "COPY_PACKAGE_EXCLUDE : le package ".$package." n'existe plus");

		}

		foreach($modulesExclude as $module) {
			$this->assertTrue(isset($modules[$module]), "COPY_MODULE_EXCLUDE : le module ".$module." n'existe plus");
		}

		foreach(DemoLib::getModulesWhole() as $module) {

			if($this->assertTrue(isset($modules[$module]), "COPY_MODULE_WHOLE : le module ".$module." n'existe plus") === FALSE) {
				continue;
			}

			if($this->assertFalse(in_array($module, $modulesExclude), "COPY_MODULE_WHOLE : ".$module." est déjà écarté par COPY_MODULE_EXCLUDE, il n'est jamais copié") === FALSE) {
				continue;
			}

			$this->assertTrue(
				$this->isCopiedWhole($modules[$module]),
				"COPY_MODULE_WHOLE : ".$module." porte désormais une colonne structure, la condition le borne et l'entrée se retire"
			);

		}

		foreach(DemoLib::getPropertiesExclude() as $module => $properties) {

			if($this->assertTrue(isset($modules[$module]), "COPY_PROPERTY_EXCLUDE : le module ".$module." n'existe plus") === FALSE) {
				continue;
			}

			foreach($properties as $property) {
				$this->assertTrue(
					$modules[$module]->hasProperty($property),
					"COPY_PROPERTY_EXCLUDE : ".$module.".".$property." n'existe plus, la colonne qui l'a remplacée part en clair dans la démonstration"
				);
			}

		}

		foreach(DemoLib::COPY_PROPERTY_EMPTY as $module => $properties) {

			if($this->assertTrue(isset($modules[$module]), "COPY_PROPERTY_EMPTY : le module ".$module." n'existe plus") === FALSE) {
				continue;
			}

			foreach($properties as $property) {

				if($this->assertTrue($modules[$module]->hasProperty($property), "COPY_PROPERTY_EMPTY : ".$module.".".$property." n'existe plus, la colonne qui l'a remplacée part en clair dans la démonstration") === FALSE) {
					continue;
				}

				$this->assertEquals(
					[],
					$modules[$module]->getDefaultValue($property),
					"COPY_PROPERTY_EMPTY : le défaut de ".$module.".".$property." est bien le tableau vide, que la copie y écrit"
				);

			}

		}

	}

	/**
	 * Un module écarté pour un secret non nullable est-il déclaré ?
	 */
	public function testSecretRequiredModuleIsDeclared(): void {

		$modulesSecretRequired = [];

		foreach(DemoLib::getModules() as $module => $m) {

			// Seuls comptent ceux que rien d'autre n'écarte
			if(
				DemoLib::getPropertiesSecretRequired($m) !== [] and
				in_array($m->getPackage(), DemoLib::COPY_PACKAGE_EXCLUDE) === FALSE and
				in_array($module, DemoLib::getModulesExclude()) === FALSE and
				array_key_exists($module, \data\AnonymizeLib::getModulesTruncate()) === FALSE
			) {

				$modulesSecretRequired[] = $module;

				$this->assertTrue(
					array_key_exists($module, self::SECRET_REQUIRED_MODULES),
					$module." porte un secret non nullable (".implode(', ', DemoLib::getPropertiesSecretRequired($m)).") : la copie l'écarte et il se vide en démonstration. Le déclarer dans SECRET_REQUIRED_MODULES avec sa raison s'il peut y manquer, sinon rendre sa colonne nullable"
				);

			}

		}

		foreach(array_keys(self::SECRET_REQUIRED_MODULES) as $module) {

			$this->assertTrue(
				in_array($module, $modulesSecretRequired),
				"SECRET_REQUIRED_MODULES : ".$module." n'est plus écarté pour un secret non nullable, l'entrée se retire"
			);

		}

	}

}
?>
