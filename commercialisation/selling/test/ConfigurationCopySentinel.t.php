<?php
namespace selling;

/**
 * Toute colonne de `sellingConfiguration` est-elle rangée devant la copie d'une ferme ?
 *
 * La ferme école et la duplication alignent une partie de la configuration commerciale sur la source
 * (`ConfigurationLib::PROPERTIES_ALIGN`) et laissent le reste au défaut (`PROPERTIES_KEEP`). Rien dans
 * le schéma ne distingue un taux de TVA d'un préfixe de facture : une colonne ajoutée sans être rangée
 * retomberait en silence au défaut, ou partirait avec une mention qui nomme la ferme réelle. Le même
 * contrôle tient les listes de `structure\SchoolLib` (`DuplicateSentinel::testConfiguration()`).
 *
 * Le modèle fait foi : une colonne trouvée se range dans l'une des deux listes, une colonne rangée
 * absente du modèle en sort.
 *
 * Lancement : dev/test package=selling file=ConfigurationCopySentinel
 */
class ConfigurationCopySentinelTest extends \Test {

	public function testEveryColumnIsSorted(): void {

		$found = Configuration::model()->getProperties();
		$declared = [...ConfigurationLib::PROPERTIES_ALIGN, ...ConfigurationLib::PROPERTIES_KEEP];

		$this->assertEquals([], array_values(array_diff($found, $declared)), 'colonne de configuration commerciale non rangée dans PROPERTIES_ALIGN ou PROPERTIES_KEEP : '.implode(', ', array_diff($found, $declared)));
		$this->assertEquals([], array_values(array_diff($declared, $found)), 'colonne rangée absente du modèle, à retirer de sa liste : '.implode(', ', array_diff($declared, $found)));

		$duplicates = array_diff_assoc($declared, array_unique($declared));

		$this->assertEquals([], array_values($duplicates), 'colonne rangée deux fois : '.implode(', ', $duplicates));

	}

}
?>
