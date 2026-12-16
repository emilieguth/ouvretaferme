<?php
namespace asset;

/**
 * L'import CSV accepte-t-il une immobilisation financière non amortissable ?
 *
 * La question s'est posée sur une structure dont trois parts sociales bancaires (compte 2715,
 * 52 € au total) manquaient au registre alors que sa comptabilité les portait. Elles ont été
 * créées par script ; restait à savoir si l'import les aurait prises.
 *
 * Lancement : dev/test package=asset file=CsvImportShares
 */
class CsvImportSharesTest extends \account\AccountingTest {

	private const HEAD = 'account,description,value,economic_mode,economic_duration,economic_amortization,fiscal_mode,fiscal_duration,acquisition_date,start_date,residual_value';

	private function upload(array $lines): array {

		$file = tempnam(sys_get_temp_dir(), 'csv-').'.csv';
		file_put_contents($file, implode("\n", array_merge([self::HEAD], $lines)));

		\Upload::simulate('csv', file_get_contents($file), 'test.csv');

		CsvLib::uploadAssets($this->eStructure);

		unset($_FILES['csv']);
		unlink($file);

		$data = CsvLib::getAssets($this->eStructure, $this->eStructure['eFinancialYear']);

		CsvLib::reset($this->eStructure);

		return $data ?? [];

	}

	public function setUp(): void {

		parent::setUp();

		$this->eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();
		\structure\Structure::getConnected()['eFinancialYear'] = $this->eStructure['eFinancialYear'];

	}

	/** Une part sociale : compte 2715, mode « sans », aucune durée, aucun cumul. */
	public function testFinancialAssetIsAccepted(): void {

		$data = $this->upload(['2715,Parts sociales banques,50.00,S,0,0,S,0,2021-06-15,2021-06-15,0']);

		$assets = $data['import'] ?? [];

		$this->assertEquals(1, count($assets), 'la ligne est retenue');

		$asset = reset($assets);

		$this->assertEquals(0, count($asset['errors'] ?? []), 'et sans erreur : '.implode(', ', $asset['errors'] ?? []));
		$this->assertEquals(Asset::WITHOUT, $asset['economicMode'], 'le mode « sans » est reconnu');
		$this->assertEquals(TRUE, ($asset['accountId'] ?? NULL) !== NULL, 'le compte 2715 est rattaché au plan');

	}

	/** Le témoin : un compte hors classe 2 et 13 n'a rien à faire au registre. */
	public function testAccountOutsideAssetClassesIsRejected(): void {

		$data = $this->upload(['6061,Fournitures,50.00,S,0,0,S,0,2021-06-15,2021-06-15,0']);

		$assets = $data['import'] ?? [];
		$asset = reset($assets);

		$this->assertEquals(TRUE, ($asset['accountId'] ?? NULL) === NULL, 'aucun compte d\'immobilisation ne correspond');
		$this->assertEquals(TRUE, in_array('accountId', $asset['errors'] ?? []), 'et la ligne est signalée en erreur');

	}

}
?>
