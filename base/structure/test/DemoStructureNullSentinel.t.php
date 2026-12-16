<?php
namespace structure;

/**
 * Une table part-elle dans la démonstration avec les lignes sans structure de tout le parc ?
 *
 * La démonstration copie `structure = <structure copiée> OR structure IS NULL`
 * (`DemoLib::getCopyCondition()`). Sur un référentiel commun, c'est voulu. Sur une table où NULL veut
 * dire autre chose (une ligne créée avant son rattachement, un envoi reçu d'un inconnu), ce sont les
 * lignes de toutes les structures qui partent dans une copie publique, et rien ne rappelle la copie
 * à qui rend une colonne `structure` nullable dans un autre package.
 *
 * Les bases de structure n'y sont pas : la copie y lit la seule base de la structure copiée.
 *
 * Lancement : dev/test package=structure file=DemoStructureNullSentinel
 */
class DemoStructureNullSentinelTest extends \Test {

	/**
	 * Les modules copiés de la base commune dont `structure` accepte NULL, et ce que sont leurs lignes
	 * sans structure.
	 */
	const STRUCTURE_NULL_COPIED = [
		'payment\Method' => 'les moyens de paiement communs à toutes les structures (`MethodLib`, `whereStructure(NULL)`), sans lesquels aucune vente de la démonstration ne se règle',
		'product\Unit' => 'les unités communes à toutes les structures (`UnitLib`, `whereStructure(NULL)`), que les produits de la démonstration désignent',
		'product\Category' => 'aucune ligne sans structure n\'est écrite ni lue par le produit (0 sur 2 666 en dev le 2026-11-14) : une ligne orpheline partirait, la colonne est à rendre non nullable',
		'selling\CustomerGroup' => 'aucune ligne sans structure n\'est écrite ni lue par le produit (0 sur 783 en dev le 2026-11-14) : une ligne orpheline partirait, la colonne est à rendre non nullable',
	];

	public function testStructureNullIsDeclared(): void {

		$modules = [];

		foreach(DemoLib::getModules() as $module => $m) {

			if(
				DemoLib::canCopyModule($m) and
				in_array($m->getPackage(), StructureSetting::getPackages()) === FALSE and
				$m->getPropertyToModule('structure') === 'structure\Structure' and
				$m->isPropertyNull('structure')
			) {
				$modules[] = $module;
			}

		}

		$found = array_diff($modules, array_keys(self::STRUCTURE_NULL_COPIED));
		$this->assertEquals([], $found, "module copié dont `structure` accepte NULL, ses lignes sans structure partent de tout le parc : l'écarter dans COPY_MODULE_EXCLUDE (ou dans getDemoModulesExclude() de son package), ou dire dans STRUCTURE_NULL_COPIED ce que sont ces lignes : ".implode(', ', $found));

		$stale = array_diff(array_keys(self::STRUCTURE_NULL_COPIED), $modules);
		$this->assertEquals([], $stale, "module de STRUCTURE_NULL_COPIED qui n'est plus copié ou dont `structure` n'accepte plus NULL, retirer sa ligne : ".implode(', ', $stale));

	}

}
?>
