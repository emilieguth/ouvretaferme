<?php
namespace asset;

/**
 * Deux immobilisations identiques dans un même fichier d'import.
 *
 * Le cas n'a rien de théorique : une structure du parc a acheté deux serres identiques le même jour
 * et deux grenadiers identiques le même jour. Sur sa plaquette comptable, ce sont quatre lignes ;
 * dans Ouvretaferme, deux fiches seulement.
 *
 * uploadAssets() indexe les lignes par un hash de leurs valeurs (`$import['assets'][$hash] ??= …`),
 * ce qui écarte silencieusement toute ligne dont chaque colonne répète une ligne déjà lue.
 *
 * Lancement : dev/test package=asset file=CsvImportDuplicate
 */
class CsvImportDuplicateTest extends \account\AccountingTest {

	private const HEAD = 'account,description,value,economic_mode,economic_duration,economic_amortization,fiscal_mode,fiscal_duration,acquisition_date,start_date,residual_value';

	/** Pose le fichier comme le ferait un envoi HTTP, puis rend les lignes retenues. */
	private function upload(array $lines): array {

		$file = tempnam(sys_get_temp_dir(), 'csv-').'.csv';
		file_put_contents($file, implode("\n", array_merge([self::HEAD], $lines)));

		\Upload::simulate('csv', file_get_contents($file), 'test.csv');

		CsvLib::uploadAssets($this->eStructure);

		unset($_FILES['csv']);
		unlink($file);

		$data = CsvLib::getAssets($this->eStructure, $this->eStructure['eFinancialYear']);

		CsvLib::reset($this->eStructure);

		return $data['import'] ?? [];

	}

	public function setUp(): void {

		parent::setUp();

		$this->eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();
		\structure\Structure::getConnected()['eFinancialYear'] = $this->eStructure['eFinancialYear'];

	}

	/** Le cas réel : deux serres strictement identiques. */
	public function testTwoIdenticalLinesAreBothKept(): void {

		$line = '2151,Serre,500.00,L,60,375.00,L,60,2021-04-01,2021-04-01,0';

		$assets = $this->upload([$line, $line]);

		$this->assertEquals(2, count($assets), 'deux lignes identiques donnent deux immobilisations');

	}

	/** Le témoin : deux lignes qui diffèrent d'une seule colonne passaient déjà. */
	public function testTwoDistinctLinesAreKept(): void {

		$assets = $this->upload([
			'2151,Serre,500.00,L,60,375.00,L,60,2021-04-01,2021-04-01,0',
			'2151,Serre,600.00,L,60,375.00,L,60,2021-04-01,2021-04-01,0',
		]);

		$this->assertEquals(2, count($assets), 'deux lignes distinctes donnent deux immobilisations');

	}

	/** Trois exemplaires du même bien restent trois. */
	public function testThreeIdenticalLinesAreAllKept(): void {

		$line = '2460,Grenadier,150.00,L,240,35.18,D,240,2021-04-01,2021-04-01,0';

		$assets = $this->upload([$line, $line, $line]);

		$this->assertEquals(3, count($assets), 'trois lignes identiques donnent trois immobilisations');

	}

}
?>
