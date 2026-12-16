<?php
namespace asset;

/**
 * L'archivage du fichier d'import.
 *
 * Le fichier passait par le cache le temps de la prévisualisation puis disparaissait : impossible
 * de savoir après coup ce qui avait été déposé, ni de rejouer un import qui a mal tourné. Le cas
 * s'est présenté — deux immobilisations perdues par une déduplication silencieuse — et il a fallu
 * le dossier du cabinet pour reconstituer.
 *
 * Lancement : dev/test package=asset file=CsvImportArchive
 */
class CsvImportArchiveTest extends \account\AccountingTest {

	private const HEAD = 'account,description,value,economic_mode,economic_duration,economic_amortization,fiscal_mode,fiscal_duration,acquisition_date,start_date,residual_value';

	public function setUp(): void {

		parent::setUp();

		$this->eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();
		\structure\Structure::getConnected()['eFinancialYear'] = $this->eStructure['eFinancialYear'];
		\user\ConnectionLib::setOnline(\user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get());

	}

	/** Dépose le fichier comme le ferait un envoi HTTP, puis rend ce que la prévisualisation en tire. */
	private function upload(array $lines, string $name = 'mes-immos.csv'): array {

		$file = tempnam(sys_get_temp_dir(), 'csv-').'.csv';
		file_put_contents($file, implode("\n", array_merge([self::HEAD], $lines)));

		\Upload::simulate('csv', file_get_contents($file), $name);

		CsvLib::uploadAssets($this->eStructure);

		unset($_FILES['csv']);
		unlink($file);

		$data = CsvLib::getAssets($this->eStructure, $this->eStructure['eFinancialYear']);

		CsvLib::reset($this->eStructure);

		return $data ?? [];

	}

	private function line(string $description): string {

		return '2151,'.$description.',900.00,L,60,0,L,60,2026-01-05,2026-01-05,0';

	}

	/** Le fichier survit à l'import, sous son nom d'origine et avec son contenu exact. */
	public function testFileIsArchived(): void {

		$before = ImportLib::getByFinancialYear($this->eStructure['eFinancialYear'])->count();

		$data = $this->upload([$this->line('TEST archive '.uniqid())]);

		CsvLib::importAssets($this->eStructure['eFinancialYear'], $data['import'], $data['fileName'], $data['fileContent']);

		$cImport = ImportLib::getByFinancialYear($this->eStructure['eFinancialYear']);

		$this->assertEquals($before + 1, $cImport->count(), 'l\'import est archivé');

		// Sans cette sortie, l'échec de l'assertion ci-dessus se transforme en exception sur une
		// collection vide, et le message qui dit ce qui ne va pas est perdu.
		if($cImport->empty()) {
			return;
		}

		$eImport = $cImport->first();

		$this->assertEquals('mes-immos.csv', $eImport['name'], 'sous son nom d\'origine');
		$this->assertEquals(1, $eImport['assets'], 'avec le nombre de fiches créées');
		$this->assertEquals(TRUE, str_contains(ImportLib::getContent($eImport), 'TEST archive'), 'et son contenu relisible');

	}

	/** Le contenu ne voyage pas dans la sélection : il pèse trop pour un écran qui liste des noms. */
	public function testContentIsOutsideSelection(): void {

		$this->assertEquals(FALSE, in_array('content', ImportLib::getSelection()), 'content hors de getSelection()');

	}

	/** Une prévisualisation abandonnée n'archive rien : rien n'a été produit. */
	public function testPreviewAloneArchivesNothing(): void {

		$before = ImportLib::getByFinancialYear($this->eStructure['eFinancialYear'])->count();

		$this->upload([$this->line('TEST abandon '.uniqid())]);

		$this->assertEquals($before, ImportLib::getByFinancialYear($this->eStructure['eFinancialYear'])->count(), 'aucune archive sans import');

	}

	/** Plusieurs imports par exercice : une structure peut reprendre son parc en plusieurs fois. */
	public function testSeveralImportsPerFinancialYear(): void {

		$before = ImportLib::getByFinancialYear($this->eStructure['eFinancialYear'])->count();

		foreach (['un', 'deux'] as $n) {
			$data = $this->upload([$this->line('TEST lot '.$n.' '.uniqid())], 'lot-'.$n.'.csv');
			CsvLib::importAssets($this->eStructure['eFinancialYear'], $data['import'], $data['fileName'], $data['fileContent']);
		}

		$this->assertEquals($before + 2, ImportLib::getByFinancialYear($this->eStructure['eFinancialYear'])->count(), 'deux imports, deux archives');

	}

	/**
	 * L'exercice de l'écran fait foi, pas le dernier ouvert : la prévisualisation calcule sur lui,
	 * et un import qui écrivait sur un autre rangeait l'archive, datait la reprise et jugeait une
	 * fiche « terminée » d'après un exercice que l'utilisateur ne regardait pas.
	 *
	 * Le test pose lui-même l'écart entre les deux : lu dans le décor, il dépendrait du jour du
	 * lancement et de ce que le décor porte d'exercices ouverts, et passerait à vide dès qu'ils se
	 * confondent.
	 */
	public function testSelectedFinancialYearRulesOverLastOpen(): void {

		$eFinancialYearSelected = \financialYear\FinancialYearLib::getLastOpen();

		if($this->assertTrue($eFinancialYearSelected->notEmpty(), 'la structure '.static::STRUCTURE.' porte un exercice ouvert') === FALSE) {
			return;
		}

		$eFinancialYearLast = \financialYear\FinancialYearLib::getLastFinancialYear();

		$startDate = date('Y-m-d', strtotime($eFinancialYearLast['endDate'].' + 1 DAY'));

		$eFinancialYearNext = new \financialYear\FinancialYear(
			[
				'startDate' => $startDate,
				'endDate' => date('Y-m-d', strtotime($startDate.' + 1 YEAR - 1 DAY')),
				'status' => \financialYear\FinancialYear::OPEN,
			]
			+ $eFinancialYearLast->extracts(['accountingType', 'accountingMode', 'taxSystem', 'plan', 'legalCategory'])
			+ ['createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get()]
		);

		// Hors Lib et hors build() : FinancialYearLib::create() dupliquerait le plan comptable et écrirait au journal de sécurité, que l'import d'un fichier ne lit pas. build() refuserait un chevauchement, un début hors du 1er du mois, une fin hors d'une fin de mois et une durée hors de 1 à 24 mois : l'exercice commence le lendemain du dernier et dure un an, et son régime est recopié d'un exercice qui a déjà passé build().
		\financialYear\FinancialYear::model()->insert($eFinancialYearNext);

		// La liste des exercices ouverts est mémoïsée par structure : sans la vider, getLastOpen()
		// rendrait encore l'ancien et la prémisse ci-dessous échouerait sans rapport avec le code.
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->eStructure['eFinancialYear'] = $eFinancialYearSelected;
		\structure\Structure::getConnected()['eFinancialYear'] = $eFinancialYearSelected;

		if($this->assertEquals($eFinancialYearNext['id'], \financialYear\FinancialYearLib::getLastOpen()['id'], 'l\'exercice sélectionné n\'est pas le dernier ouvert') === FALSE) {
			return;
		}

		$eAccount = \account\Account::model()
			->select(['id', 'class'])
			->whereClass('LIKE', '215%')
			->whereFinancialYear($eFinancialYearSelected)
			->sort(['id' => SORT_ASC])
			->get();

		// Un plan de cinq ans qui s'achève trois mois après le début de l'exercice sélectionné :
		// encore en cours pour lui, déjà terminé pour un exercice qui commence plus tard.
		$assetStartDate = date('Y-m-d', strtotime($eFinancialYearSelected['startDate'].' - 5 YEAR + 3 MONTH'));

		$description = 'TEST exercice sélectionné '.uniqid();
		$before = ImportLib::getByFinancialYear($eFinancialYearSelected)->count();

		CsvLib::importAssets($eFinancialYearSelected, [
			[
				'accountId' => $eAccount['id'],
				'account' => $eAccount['class'],
				'description' => $description,
				'value' => 6000.0,
				'residualValue' => 0.0,
				'economicMode' => Asset::LINEAR,
				'economicDuration' => 60,
				'fiscalMode' => Asset::LINEAR,
				'fiscalDuration' => 60,
				'economicAmortization' => 5700.0,
				'acquisitionDate' => $assetStartDate,
				'startDate' => $assetStartDate,
			],
		], 'reprise.csv', self::HEAD);

		$this->assertEquals($before + 1, ImportLib::getByFinancialYear($eFinancialYearSelected)->count(), 'l\'archive est rangée sous l\'exercice sélectionné');
		$this->assertEquals(0, ImportLib::getByFinancialYear($eFinancialYearNext)->count(), 'et pas sous le dernier ouvert');

		$eAsset = Asset::model()
			->select(Asset::getSelection())
			->whereDescription($description)
			->get();

		if($this->assertTrue($eAsset->notEmpty(), 'la fiche est créée') === FALSE) {
			return;
		}

		$this->assertEquals($eFinancialYearSelected['startDate'], $eAsset['resumeDate'], 'la reprise est datée du début de l\'exercice sélectionné');
		$this->assertEquals(Asset::ONGOING, $eAsset['status'], 'une fiche qui finit dans l\'exercice sélectionné est encore en cours');

	}

}
?>
