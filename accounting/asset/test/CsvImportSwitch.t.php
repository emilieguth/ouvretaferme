<?php
namespace asset;

/**
 * La prévisualisation d'un import suit l'exercice qu'on lui passe, pas celui du dépôt.
 *
 * Le fichier déposé reste en cache sans durée de vie, et l'adresse de l'import ne porte pas
 * l'exercice : entre le dépôt et l'affichage, l'utilisateur peut avoir changé d'exercice. Tout ce
 * qui dépend de l'exercice (la date de reprise, le compte du plan, le compte qui ne s'amortit pas)
 * se calcule donc à la lecture, et le cache ne garde que ce que le fichier dit.
 *
 * Lancement : dev/test package=asset file=CsvImportSwitch
 */
class CsvImportSwitchTest extends \account\AccountingTest {

	private const HEAD = 'account,description,value,economic_mode,economic_duration,economic_amortization,fiscal_mode,fiscal_duration,acquisition_date,start_date,residual_value';

	public function setUp(): void {

		parent::setUp();

		// Asset::build() lit le régime de l'exercice sélectionné sur la structure connectée
		// (economicMode.forced, Asset.e.php) : sans lui, toute lecture du dépôt lève.
		$this->eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();
		\structure\Structure::getConnected()['eFinancialYear'] = $this->eStructure['eFinancialYear'];

	}

	/** Dépose le fichier comme le ferait un envoi HTTP, et le laisse en cache : la lecture est le sujet du test. */
	private function upload(array $lines): void {

		$file = tempnam(sys_get_temp_dir(), 'csv-').'.csv';
		file_put_contents($file, implode("\n", array_merge([self::HEAD], $lines)));

		\Upload::simulate('csv', file_get_contents($file), 'test.csv');

		CsvLib::uploadAssets($this->eStructure);

		unset($_FILES['csv']);
		unlink($file);

	}

	/**
	 * Les deux exercices les plus récents de la structure, lus et non supposés : le test ne dit
	 * rien si leurs débuts se confondent, et le dit en premier.
	 */
	private function getFinancialYears(): array {

		$cFinancialYear = \financialYear\FinancialYearLib::getAll();

		if($this->assertTrue($cFinancialYear->count() >= 2, 'la structure '.static::STRUCTURE.' porte au moins deux exercices') === FALSE) {
			return [];
		}

		[$financialYearFirst, $financialYearSecond] = $cFinancialYear->getIds();

		$eFinancialYearFirst = $cFinancialYear[$financialYearFirst];
		$eFinancialYearSecond = $cFinancialYear[$financialYearSecond];

		if($this->assertDiffer($eFinancialYearFirst['startDate'], $eFinancialYearSecond['startDate'], 'les deux exercices ne commencent pas le même jour') === FALSE) {
			return [];
		}

		return [$eFinancialYearFirst, $eFinancialYearSecond];

	}

	private function getAccountFinancialYear(?int $account): ?int {

		// Lecture par un modèle neuf : le plan comptable de l'exercice est lu par le singleton dans
		// getAssets(), et le test ne doit rien laisser sur lui.
		$eAccount = new \account\AccountModel()
			->select(['id', 'financialYear'])
			->whereId($account)
			->get();

		return $eAccount->empty() ? NULL : $eAccount['financialYear']['id'];

	}

	/** Un seul dépôt, lu sous deux exercices : la date de reprise et le compte sont ceux de l'exercice lu. */
	public function testPreviewFollowsFinancialYear(): void {

		$financialYears = $this->getFinancialYears();

		if($financialYears === []) {
			return;
		}

		[$eFinancialYearFirst, $eFinancialYearSecond] = $financialYears;

		$this->upload(['2151,TEST bascule '.uniqid().',900.00,L,60,330.00,L,60,2021-03-01,2021-03-01,0']);

		$dataFirst = CsvLib::getAssets($this->eStructure, $eFinancialYearFirst);
		$dataSecond = CsvLib::getAssets($this->eStructure, $eFinancialYearSecond);

		CsvLib::reset($this->eStructure);

		$this->assertEquals($eFinancialYearFirst['startDate'], $dataFirst['resumeDate'], 'la reprise annoncée est le début de l\'exercice lu');
		$this->assertEquals($eFinancialYearSecond['startDate'], $dataSecond['resumeDate'], 'et suit l\'exercice à la seconde lecture du même dépôt');
		$this->assertDiffer($dataFirst['resumeDate'], $dataSecond['resumeDate'], 'les deux lectures n\'annoncent pas la même date');

		$accountFirst = $dataFirst['import'][0]['accountId'];
		$accountSecond = $dataSecond['import'][0]['accountId'];

		$this->assertDiffer($accountFirst, $accountSecond, 'le compte d\'une même ligne n\'est pas le même d\'un exercice à l\'autre');
		$this->assertEquals($eFinancialYearFirst['id'], $this->getAccountFinancialYear($accountFirst), 'le compte appartient au plan de l\'exercice lu');
		$this->assertEquals($eFinancialYearSecond['id'], $this->getAccountFinancialYear($accountSecond), 'à la seconde lecture aussi');

	}

	/**
	 * Un dépôt antérieur à ce calcul à la lecture porte encore la date et le compte de l'exercice
	 * du dépôt : il reste en cache sans durée de vie, donc il sera relu, et aucune de ses clés
	 * figées ne doit l'emporter sur l'exercice lu.
	 */
	public function testFormerCacheIsNotTrusted(): void {

		$financialYears = $this->getFinancialYears();

		if($financialYears === []) {
			return;
		}

		[$eFinancialYearFirst, $eFinancialYearSecond] = $financialYears;

		$this->upload(['2151,TEST ancien cache '.uniqid().',900.00,L,60,330.00,L,60,2021-03-01,2021-03-01,0']);

		$accountFirst = CsvLib::getAssets($this->eStructure, $eFinancialYearFirst)['import'][0]['accountId'];

		$key = 'import-assets-'.$this->eStructure['id'];

		$import = \Cache::redis()->get($key);
		$import['resumeDate'] = $eFinancialYearFirst['startDate'];
		$import['assets'][0]['accountId'] = $accountFirst;
		$import['assets'][0]['nonAmortizableAccount'] = NULL;

		// Écrit dans le cache sans passer par uploadAssets() : c'est la forme qu'il ne produit plus.
		\Cache::redis()->set($key, $import);

		$dataSecond = CsvLib::getAssets($this->eStructure, $eFinancialYearSecond);

		CsvLib::reset($this->eStructure);

		$this->assertEquals($eFinancialYearSecond['startDate'], $dataSecond['resumeDate'], 'la date rangée par l\'ancien dépôt n\'est pas lue');
		$this->assertDiffer($accountFirst, $dataSecond['import'][0]['accountId'], 'le compte rangé par l\'ancien dépôt non plus');
		$this->assertEquals($eFinancialYearSecond['id'], $this->getAccountFinancialYear($dataSecond['import'][0]['accountId']), 'le compte rendu appartient au plan de l\'exercice lu');

	}

	/**
	 * Le compte qui ne s'amortit pas se juge sur le compte trouvé dans le plan de l'exercice lu :
	 * le cache garde le mode et la durée du fichier, la lecture rend la fiche sans plan.
	 */
	public function testNonAmortizableAccountIsRewrittenAtReading(): void {

		$eFinancialYear = $this->eStructure['eFinancialYear'];

		$this->upload(['2125,TEST parking '.uniqid().',1857.91,L,120,0,L,120,2024-03-17,2024-03-17,0']);

		$import = \Cache::redis()->get('import-assets-'.$this->eStructure['id']);
		$cached = $import['assets'][0];

		$asset = CsvLib::getAssets($this->eStructure, $eFinancialYear)['import'][0];

		CsvLib::reset($this->eStructure);

		$this->assertEquals(Asset::LINEAR, $cached['economicMode'], 'le cache garde le mode du fichier');
		$this->assertEquals(Asset::LINEAR, $cached['fiscalMode'], 'des deux côtés');
		$this->assertEquals(120, $cached['economicDuration'], 'et sa durée');
		$this->assertEquals(120, $cached['fiscalDuration'], 'des deux côtés aussi');
		$this->assertEquals([FALSE, FALSE, FALSE], [array_key_exists('accountId', $cached), array_key_exists('nonAmortizableAccount', $cached), array_key_exists('resumeDate', $import)], 'le dépôt ne range ni compte, ni mention, ni date : '.implode(', ', array_keys($cached)));

		$this->assertEquals(Asset::WITHOUT, $asset['economicMode'], 'la lecture rend la fiche sans plan');
		$this->assertEquals(Asset::WITHOUT, $asset['fiscalMode'], 'des deux côtés');
		$this->assertEquals(0, $asset['economicDuration'], 'la durée du fichier est ignorée');
		$this->assertEquals(0, $asset['fiscalDuration'], 'des deux côtés aussi');
		$this->assertEquals('2125', $asset['nonAmortizableAccount'], 'et le compte est nommé, pour que l\'écran le dise');

	}

	/**
	 * La validation d'une ligne suit le régime de l'exercice que porte la structure connectée, pas
	 * celui qu'on passe à getAssets() : Asset::build() le lit là (economicMode.forced,
	 * Asset.e.php). Au livre des recettes, la fiche n'a pas de plan économique et un cumul
	 * d'amortissements y est refusé ; à l'engagement, il est repris. La page pose donc l'exercice de
	 * travail sur la structure avant de lire le dépôt, et ce cas dit pourquoi.
	 *
	 * L'exercice au livre des recettes est créé ici : le cas pose lui-même les deux régimes qu'il
	 * oppose, sans dépendre de ce que porte le décor.
	 */
	public function testValidationFollowsConnectedFinancialYear(): void {

		$eFinancialYearAccrual = $this->eStructure['eFinancialYear'];

		if($this->assertFalse($eFinancialYearAccrual->isCashReceipts(), 'l\'exercice sélectionné de la structure '.static::STRUCTURE.' est à l\'engagement') === FALSE) {
			return;
		}

		$eFinancialYearLast = \financialYear\FinancialYearLib::getLastFinancialYear();

		$startDate = date('Y-m-d', strtotime($eFinancialYearLast['endDate'].' + 1 DAY'));

		$eFinancialYearCash = new \financialYear\FinancialYear(
			[
				'startDate' => $startDate,
				'endDate' => date('Y-m-d', strtotime($startDate.' + 1 YEAR - 1 DAY')),
				'status' => \financialYear\FinancialYear::OPEN,
				'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
				'accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS,
				'accountingType' => \financialYear\FinancialYear::CASH,
			]
			+ $eFinancialYearLast->extracts(['plan', 'legalCategory'])
			+ ['createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get()]
		);

		// Hors Lib et hors build() : FinancialYearLib::create() dupliquerait le plan comptable et écrirait au journal de sécurité, que la validation d'une ligne ne lit pas. build() refuserait un chevauchement, un début hors du 1er du mois, une fin hors d'une fin de mois, une durée hors de 1 à 24 mois, et ramènerait à l'engagement un livre des recettes tenu hors micro : l'exercice commence le lendemain du dernier, dure un an, et porte le micro-BA et la trésorerie que le livre des recettes suppose.
		\financialYear\FinancialYear::model()->insert($eFinancialYearCash);

		// La liste des exercices est mémoïsée par structure : sans la vider, l'exercice inséré
		// resterait invisible aux lectures suivantes du même processus.
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->upload(['2151,TEST régime '.uniqid().',900.00,L,60,330.00,L,60,2024-03-01,2024-02-01,0']);

		$errorsSelected = CsvLib::getAssets($this->eStructure, $eFinancialYearCash)['import'][0]['errors'];

		$this->eStructure['eFinancialYear'] = $eFinancialYearCash;
		\structure\Structure::getConnected()['eFinancialYear'] = $eFinancialYearCash;

		$errorsWorking = CsvLib::getAssets($this->eStructure, $eFinancialYearCash)['import'][0]['errors'];

		CsvLib::reset($this->eStructure);

		// Le livre n'a pas de plan économique (`Asset::economicMode.forced`) : seul lui refuse le cumul d'amortissements de la ligne
		$this->assertFalse(in_array('asset\\Asset::economicAmortization.notAllowed', $errorsSelected), 'tant que la structure porte l\'exercice à l\'engagement, la ligne est jugée à l\'engagement : '.implode(', ', $errorsSelected));
		$this->assertTrue(in_array('asset\\Asset::economicAmortization.notAllowed', $errorsWorking), 'une fois l\'exercice de travail posé sur la structure, elle est jugée au livre des recettes : '.implode(', ', $errorsWorking));

	}

}
