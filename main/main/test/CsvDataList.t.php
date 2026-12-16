<?php
namespace main;

/**
 * Les listes de colonnes CSV que la documentation présente, et que d'autres écrans reprendront, ont
 * toutes la forme que `main\CsvUi::getDataList()` lit : une rangée de quatre cellules, ou un titre.
 *
 * Elles vivent dans le `CsvUi` de sept packages.
 *
 * Lancement : dev/test package=main file=CsvDataList
 */
class CsvDataListTest extends \Test {

	public function testEveryListHasRowsOfFourCellsOrTitles(): void {

		foreach($this->getLists() as $name => $list) {

			$this->assertTrue($list !== [], $name.' ne rend aucune colonne');

			$malformed = array_keys(array_filter($list, fn($row) => (
				is_string($row) === FALSE and
				(is_array($row) === FALSE or array_keys($row) !== [0, 1, 2, 3] or is_string($row[1]) === FALSE or $row[1] === '')
			)));

			$this->assertEquals([], $malformed, $name.' rend des rangées qui ne sont ni un titre ni quatre cellules avec un nom d\'en-tête, aux positions '.implode(', ', $malformed));

		}

	}

	/**
	 * `main\CsvUi::getDataList()` affiche la première cellule sous « Type de donnée » et la deuxième
	 * sous « Nom de l'entête » : deux cellules permutées ne se voient à aucun autre contrôle, puisque
	 * les deux sont des chaînes.
	 *
	 * Un nom d'entête d'import s'écrit en minuscules séparées par `_`, un nom d'entête du FEC est celui
	 * de l'article A47 A-1 du livre des procédures fiscales, en mots accolés à majuscule. Le libellé
	 * qui les précède doit sortir du motif de sa liste : un libellé d'un mot (« Ville », « Compte »)
	 * entre dans le motif du FEC, d'où un motif par famille et non un seul pour toutes les listes.
	 *
	 * L'export des adhérents d'une AMAP fait exception : ses en-têtes sont des libellés en français,
	 * parfois identiques au type de donnée. Sa deuxième cellule se compare donc à l'en-tête que
	 * l'export écrit vraiment.
	 */
	public function testEveryListPutsTheHeaderNameSecond(): void {

		foreach($this->getLists() as $name => $list) {

			if($name === 'amap\CsvUi::getExportCustomersDataList') {
				continue;
			}

			$pattern = match($name) {
				'preaccounting\CsvUi::getExportFecDataList' => '/^[A-Z][a-z]+([A-Z][a-z]*)*$/',
				default => '/^[a-z][a-z0-9]*(_[a-z0-9]+)*$/'
			};

			$swapped = array_keys(array_filter($list, fn($row) => (
				is_array($row) and
				(preg_match($pattern, $row[1]) !== 1 or preg_match($pattern, strip_tags($row[0])) === 1)
			)));

			$this->assertEquals([], $swapped, $name.' ne rend pas le libellé puis le nom d\'en-tête, aux positions '.implode(', ', $swapped));

		}

		$columns = \amap\CsvLib::getExportCustomersColumns(TRUE, \amap\MembershipRequest::FIELDS);
		$labels = \amap\CsvUi::getExportCustomersLabels();

		$this->assertEquals(
			array_map(fn($column) => $labels[$column], $columns),
			array_column(\amap\CsvUi::getExportCustomersDataList($columns), 1),
			'amap\CsvUi::getExportCustomersDataList ne rend pas en deuxième cellule l\'en-tête que l\'export écrit'
		);

	}

	private function getLists(): array {

		$eStructureEmpty = new \structure\Structure();
		$eStructureProducer = new \structure\Structure(['id' => \structure\FixtureLib::F1, 'type' => \structure\Structure::PRODUCER]);

		return [
			'product\CsvUi::getImportProductsDataList(vide)' => \product\CsvUi::getImportProductsDataList($eStructureEmpty, \product\CsvLib::getProductProfiles()),
			'product\CsvUi::getImportProductsDataList(structure)' => \product\CsvUi::getImportProductsDataList($eStructureProducer, \product\CsvLib::getProductProfiles()),
			'product\CsvUi::getImportProductsOtherDataList(vide)' => \product\CsvUi::getImportProductsOtherDataList($eStructureEmpty),
			'product\CsvUi::getImportProductsOtherDataList(structure)' => \product\CsvUi::getImportProductsOtherDataList($eStructureProducer),
			'series\CsvUi::getImportSeriesDataList(vide)' => \series\CsvUi::getImportSeriesDataList($eStructureEmpty),
			'series\CsvUi::getImportSeriesDataList(structure)' => \series\CsvUi::getImportSeriesDataList($eStructureProducer),
			'selling\CsvUi::getImportCustomersDataList' => \selling\CsvUi::getImportCustomersDataList(),
			'selling\CsvUi::getImportPricesDataList' => \selling\CsvUi::getImportPricesDataList(),
			'amap\CsvUi::getImportCustomersDataList' => \amap\CsvUi::getImportCustomersDataList(\selling\CsvLib::IMPORT_CUSTOMER_COLUMNS_AMAP),
			'amap\CsvUi::getExportCustomersDataList' => \amap\CsvUi::getExportCustomersDataList(\amap\CsvLib::getExportCustomersColumns(TRUE, \amap\MembershipRequest::FIELDS)),
			'thirdParty\CsvUi::getImportThirdPartiesDataList' => \thirdParty\CsvUi::getImportThirdPartiesDataList(),
			'asset\CsvUi::getImportAssetsDataList' => \asset\CsvUi::getImportAssetsDataList(),
			'preaccounting\CsvUi::getExportFecDataList' => \preaccounting\CsvUi::getExportFecDataList(),
		];

	}

}
?>
