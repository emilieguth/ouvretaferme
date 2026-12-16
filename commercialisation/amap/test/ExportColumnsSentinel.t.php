<?php
namespace amap;

/**
 * La documentation de l'export d'adhérents décrit-elle encore chaque colonne que l'export livre, et
 * l'en-tête du fichier a-t-il un libellé pour chacune ?
 *
 * Les colonnes vivent dans `CsvLib::getExportCustomersColumns()`, leur libellé dans
 * `CsvUi::getExportCustomersLabels()` et leur description dans `CsvUi::getExportCustomersDefinitions()`.
 * Celui qui ajoutera une colonne à l'export travaillera dans le Lib, sans raison d'ouvrir l'UI :
 * l'export et la page publique lèveraient alors un `Undefined array key` sur la nouvelle colonne.
 *
 * Elle compare dans les deux sens : la colonne apparue sans libellé ou sans description, et l'entrée
 * restée pour une colonne disparue. Le Lib fait foi : c'est l'UI qui se corrige.
 *
 * Lancement : dev/test package=amap file=ExportColumnsSentinel
 */
class ExportColumnsSentinelTest extends \Test {

	public function testEveryExportedColumnIsDefined(): void {

		// L'en-tête le plus large : la cotisation et tous les champs du formulaire allumés.
		$exported = CsvLib::getExportCustomersColumns(TRUE, MembershipRequest::FIELDS);

		$sources = [
			'CsvUi::getExportCustomersLabels()' => array_keys(CsvUi::getExportCustomersLabels()),
			'CsvUi::getExportCustomersDefinitions()' => array_keys(CsvUi::getExportCustomersDefinitions())
		];

		foreach($sources as $source => $defined) {

			$missing = array_diff($exported, $defined);
			$stale = array_diff($defined, $exported);

			$this->assertEquals([], array_values($missing), 'colonnes de CsvLib::getExportCustomersColumns() absentes de '.$source.', à y ajouter : '.implode(', ', $missing));
			$this->assertEquals([], array_values($stale), 'entrées de '.$source.' pour des colonnes que l\'export ne livre plus, à retirer : '.implode(', ', $stale));

		}

	}

	/**
	 * La page promet qu'un fichier exporté se réimporte dans une autre AMAP : il faut que l'export
	 * porte au moins le nom de famille, la seule colonne que l'import d'adhérents exige.
	 */
	public function testExportCanBeImported(): void {

		$exported = CsvLib::getExportCustomersColumns(FALSE, []);

		$this->assertTrue(in_array('private_last_name', $exported, TRUE), 'l\'export ne porte plus private_last_name, l\'aide de l\'export des adhérents ne peut plus promettre qu\'il se réimporte');

	}

}
?>
