<?php
namespace asset;

/**
 * Un bien mis en service pendant l'exercice d'import ne se reprend pas.
 *
 * L'import posait la date de reprise sur toutes les lignes du fichier, y compris sur un bien acheté
 * le mois dernier, qui n'a rien à reprendre : sa fiche disait « reprise au 1er janvier » avec un
 * cumul nul, et un cumul saisi par erreur entrait comme un amortissement déjà passé. La date de
 * reprise se décide désormais par ligne, sur le départ de chacun de ses deux plans, et un montant
 * déjà amorti sans reprise est refusé, à l'import comme à l'écran et par l'API.
 *
 * Lancement : dev/test package=asset file=CsvImportAcquired
 */
class CsvImportAcquiredTest extends \account\AccountingTest {

	private const HEAD = 'account,description,value,economic_mode,economic_duration,economic_amortization,fiscal_mode,fiscal_duration,acquisition_date,start_date,residual_value,excess_amortization';

	private \financialYear\FinancialYear $eFinancialYear;

	private \account\Account $eAccount;

	public function setUp(): void {

		parent::setUp();

		$this->eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		// Asset::build() lit le régime de l'exercice sélectionné sur la structure connectée, et
		// l'écriture d'une fiche horodate au nom de l'utilisateur connecté : en CLI il n'y a ni
		// l'un ni l'autre.
		$this->eStructure['eFinancialYear'] = $this->eFinancialYear;
		\structure\Structure::getConnected()['eFinancialYear'] = $this->eFinancialYear;
		\user\ConnectionLib::setOnline(
			\user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get()
		);

	}

	/** Le dépôt d'un envoi HTTP, lu aussitôt sous l'exercice ouvert, puis retiré du cache. */
	private function preview(array $lines): array {

		$file = tempnam(sys_get_temp_dir(), 'csv-');
		file_put_contents($file, implode("\n", array_merge([self::HEAD], $lines)));

		\Upload::simulate('csv', file_get_contents($file), 'test.csv');

		CsvLib::uploadAssets($this->eStructure);

		unset($_FILES['csv']);
		unlink($file);

		$data = CsvLib::getAssets($this->eStructure, $this->eFinancialYear);

		CsvLib::reset($this->eStructure);

		return $data;

	}

	/**
	 * Ce que le test emprunte au décor sans le poser : un exercice ouvert qui contient le jour,
	 * commencé depuis assez longtemps pour qu'un bien mis en service quarante jours après son début
	 * ne soit pas à venir, et un compte de matériel à son plan. Chaque cas s'arrête là s'il manque.
	 */
	private function requireDecor(): bool {

		if($this->assertTrue($this->eFinancialYear->notEmpty() and $this->day(40) <= \Clock::date(), 'la structure '.static::STRUCTURE.' porte un exercice ouvert qui contient le jour et a commencé depuis au moins quarante jours') === FALSE) {
			return FALSE;
		}

		$this->eAccount = \account\Account::model()
			->select(['id', 'class'])
			->whereClass('LIKE', '215%')
			->whereFinancialYear($this->eFinancialYear)
			->sort(['id' => SORT_ASC])
			->get();

		return $this->assertTrue($this->eAccount->notEmpty(), 'le plan de cet exercice porte un compte 215');

	}

	/** Une ligne telle que le dépôt la range : linéaire sur cinq ans des deux côtés, sans rien d'amorti. */
	private function line(array $values): array {

		return $values + [
			'accountId' => $this->eAccount['id'],
			'account' => $this->eAccount['class'],
			'description' => 'TEST acquis '.uniqid(),
			'value' => 9000.0,
			'residualValue' => 0.0,
			'economicMode' => Asset::LINEAR,
			'economicDuration' => 60,
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => 60,
			'economicAmortization' => 0.0,
			'excessAmortization' => 0.0,
		];

	}

	private function import(array $line): Asset {

		CsvLib::importAssets($this->eFinancialYear, [$line]);

		return Asset::model()
			->select(Asset::getSelection())
			->whereDescription($line['description'])
			->get();

	}

	/** Le jour qui suit le début de l'exercice de tant de jours, négatif pour le précéder. */
	private function day(int $days): string {
		return date('Y-m-d', strtotime($this->eFinancialYear['startDate'].' '.sprintf('%+d', $days).' DAY'));
	}

	/** (a) Dans un même fichier, seule la ligne antérieure à l'exercice porte une date de reprise. */
	public function testOnlyFormerAssetIsResumed(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAssetAcquired = $this->import($this->line(['acquisitionDate' => $this->day(40), 'startDate' => $this->day(40)]));
		$eAssetFormer = $this->import($this->line(['acquisitionDate' => '2024-06-01', 'startDate' => '2024-06-01', 'economicAmortization' => 2850.0]));

		$this->assertTrue($eAssetAcquired->notEmpty() and $eAssetFormer->notEmpty(), 'les deux fiches sont écrites');
		$this->assertEquals(NULL, $eAssetAcquired['resumeDate'], 'le bien mis en service pendant l\'exercice n\'a pas de date de reprise');
		$this->assertEquals($this->eFinancialYear['startDate'], $eAssetFormer['resumeDate'], 'le bien antérieur est repris au début de l\'exercice');
		$this->assertEquals(2850.0, round((float)$eAssetFormer['economicAmortization'], 2), 'avec le cumul du fichier');

	}

	/**
	 * (b) La date de reprise se décide sur le départ de chaque plan : la mise en service en
	 * linéaire, l'acquisition en dégressif (son plan part le premier jour du mois de l'achat, et un
	 * exercice commence un premier du mois), au livre des recettes et pour un bien sans plan.
	 */
	public function testResumeDateFollowsPlanStart(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$resumeDate = $this->eFinancialYear['startDate'];

		$get = fn(array $values, \financialYear\FinancialYear $eFinancialYear) => CsvLib::getResumeDate($this->line($values), $eFinancialYear);

		$this->assertEquals($resumeDate, $get(['acquisitionDate' => $this->day(-1), 'startDate' => $this->day(-1)], $this->eFinancialYear), 'linéaire mis en service la veille de l\'exercice : repris');
		$this->assertEquals(NULL, $get(['acquisitionDate' => $this->day(0), 'startDate' => $this->day(0)], $this->eFinancialYear), 'linéaire mis en service le premier jour de l\'exercice : pas de reprise');

		// Acheté le dernier jour du mois précédent, mis en service dans l'exercice : la seule paire
		// de dates sur laquelle les deux modes ne répondent pas pareil.
		$dates = ['acquisitionDate' => $this->day(-1), 'startDate' => $this->day(31)];

		$this->assertEquals($resumeDate, $get($dates + ['economicMode' => Asset::DEGRESSIVE, 'fiscalMode' => Asset::DEGRESSIVE], $this->eFinancialYear), 'dégressif acheté avant l\'exercice : repris, son plan part le mois de l\'achat');
		$this->assertEquals(NULL, $get($dates, $this->eFinancialYear), 'linéaire acheté avant et mis en service pendant : pas de reprise');
		$this->assertEquals($resumeDate, $get($dates + ['fiscalMode' => Asset::DEGRESSIVE], $this->eFinancialYear), 'le plan fiscal dégressif suffit à la reprise');

		// Un mode « sans » n'a pas de départ : seul compte le plan qui existe.
		$this->assertEquals(NULL, $get($dates + ['fiscalMode' => Asset::WITHOUT], $this->eFinancialYear), 'linéaire économique et sans plan fiscal : pas de reprise, le seul plan part dans l\'exercice');
		$this->assertEquals(NULL, $get($dates + ['economicMode' => Asset::WITHOUT], $this->eFinancialYear), 'sans plan économique et linéaire fiscal : pas de reprise non plus');
		$this->assertEquals($resumeDate, $get($dates + ['economicMode' => Asset::WITHOUT, 'fiscalMode' => Asset::DEGRESSIVE], $this->eFinancialYear), 'sans plan économique et dégressif fiscal : repris par le plan fiscal');

		// Un exercice tenu en mémoire, rien n'est écrit : isCashReceipts() ne répond que sur un
		// élément qui porte un id.
		$eFinancialYearCash = new \financialYear\FinancialYear([
			'id' => $this->eFinancialYear['id'],
			'startDate' => $resumeDate,
			'accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS,
		]);

		$this->assertEquals(NULL, $get($dates, $eFinancialYearCash), 'la même ligne linéaire au livre des recettes : pas de reprise, le réputé y part de la mise en service (BOI-BIC-AMT-20-10 § 120)');
		$this->assertEquals($resumeDate, $get(['acquisitionDate' => $this->day(-1), 'startDate' => NULL], $eFinancialYearCash), 'au livre, sans mise en service, l\'acquisition en tient lieu : reprise');

		$without = ['economicMode' => Asset::WITHOUT, 'fiscalMode' => Asset::WITHOUT];

		$this->assertEquals($resumeDate, $get(['acquisitionDate' => $this->day(-1), 'startDate' => $this->day(-1)] + $without, $this->eFinancialYear), 'sans plan, acheté et mis en service avant : repris');
		$this->assertEquals(NULL, $get($dates + $without, $this->eFinancialYear), 'sans plan, acheté avant et mis en service pendant : pas de reprise, Asset::isResumeObsolete() la dit sans objet');
		$this->assertEquals(NULL, $get(['acquisitionDate' => $this->day(0), 'startDate' => $this->day(31)] + $without, $this->eFinancialYear), 'sans plan, acheté dans l\'exercice : pas de reprise');

		$this->assertEquals($resumeDate, $get(['acquisitionDate' => $this->day(-1), 'startDate' => NULL], $this->eFinancialYear), 'linéaire sans mise en service, acheté avant : repris');
		$this->assertEquals(NULL, $get(['acquisitionDate' => $this->day(0), 'startDate' => NULL], $this->eFinancialYear), 'linéaire sans mise en service, acheté dans l\'exercice : pas de reprise');
		$this->assertEquals($resumeDate, $get(['acquisitionDate' => NULL, 'startDate' => NULL], $this->eFinancialYear), 'sans aucune date lisible : la reprise reste, rien ne dit que le bien est de l\'exercice');

	}

	/** (c) Un montant déjà amorti sur une ligne sans reprise est refusé dès la prévisualisation. */
	public function testAmortizationWithoutResumeIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$data = $this->preview(['2151,TEST acquis '.uniqid().',9000.00,L,60,300.00,L,60,'.$this->day(40).','.$this->day(40).',0,0']);

		$errors = $data['import'][0]['errors'];

		$this->assertEquals(NULL, $data['import'][0]['resumeDate'], 'la ligne n\'a pas de date de reprise');
		$this->assertEquals(['asset\\Asset::economicAmortization.unresumed'], array_values($errors), 'le cumul est refusé, et seul : '.implode(', ', $errors));
		$this->assertEquals(1, $data['errorsCount'], 'une erreur est comptée');

	}

	/** (d) Un dégressif acheté avant l'exercice et mis en service pendant est repris, cumul compris. */
	public function testDegressiveBoughtBeforeIsResumed(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$description = 'TEST acquis '.uniqid();

		$data = $this->preview(['2151,'.$description.',9000.00,D,60,300.00,D,60,'.$this->day(-17).','.$this->day(31).',0,0']);

		$errors = $data['import'][0]['errors'];

		$this->assertEquals([], array_values($errors), 'la ligne est acceptée : '.implode(', ', $errors));
		$this->assertEquals($this->eFinancialYear['startDate'], $data['import'][0]['resumeDate'], 'et reprise au début de l\'exercice');

		if($errors !== []) {
			return;
		}

		$eAsset = $this->import($data['import'][0]);

		$this->assertEquals($this->eFinancialYear['startDate'], $eAsset['resumeDate'], 'la fiche écrite porte la date de reprise');
		$this->assertEquals(300.0, round((float)$eAsset['economicAmortization'], 2), 'et garde son cumul');

	}

	/** (d bis) Un dérogatoire passé sur une ligne que seul son plan fiscal fait reprendre est accepté. */
	public function testFiscalPlanAloneCarriesExcess(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$data = $this->preview(['2151,TEST acquis '.uniqid().',9000.00,L,60,0,D,60,'.$this->day(-17).','.$this->day(31).',0,300.00']);

		$errors = $data['import'][0]['errors'];

		$this->assertEquals([], array_values($errors), 'la ligne est acceptée : '.implode(', ', $errors));
		$this->assertEquals($this->eFinancialYear['startDate'], $data['import'][0]['resumeDate'], 'reprise par son plan fiscal');

	}

	/** (d ter) Sur la même ligne, le cumul économique se juge sur son propre plan, parti dans l'exercice. */
	public function testEconomicAmortizationIsJudgedOnItsOwnPlan(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$data = $this->preview(['2151,TEST acquis '.uniqid().',9000.00,L,60,300.00,D,60,'.$this->day(-17).','.$this->day(31).',0,0']);

		$errors = $data['import'][0]['errors'];

		$this->assertEquals($this->eFinancialYear['startDate'], $data['import'][0]['resumeDate'], 'la ligne est reprise par son plan fiscal');
		$this->assertEquals(['economicAmortizationUnstarted'], array_values($errors), 'le cumul économique est refusé, et seul : '.implode(', ', $errors));
		$this->assertEquals(1, $data['errorsCount'], 'une erreur est comptée');

		// Sans plan économique, le cumul a déjà son refus (economicAmortization.notAllowed) : celui du
		// plan qui n'a pas commencé ne s'y ajoute pas, même quand le plan fiscal donne une reprise.
		// Les dates sont à l'envers exprès, mise en service avant l'acquisition : c'est la seule ligne
		// où un plan économique « sans » rencontre une reprise. L'acquisition tombe le jour de la
		// reprise, le seul de l'exercice qui ne la rende pas sans objet (Asset::isResumeObsolete()).
		$data = $this->preview(['2151,TEST acquis '.uniqid().',9000.00,S,0,300.00,L,60,'.$this->day(0).','.$this->day(-17).',0,0']);

		$errors = $data['import'][0]['errors'];

		$this->assertEquals($this->eFinancialYear['startDate'], $data['import'][0]['resumeDate'], 'sans plan économique, la ligne est reprise par son plan fiscal');
		$this->assertTrue(in_array('asset\\Asset::economicAmortization.notAllowed', $errors), 'le cumul est refusé parce que le plan économique n\'existe pas : '.implode(', ', $errors));
		$this->assertTrue(in_array('economicAmortizationUnstarted', $errors) === FALSE, 'sans le refus du plan qui n\'a pas commencé : '.implode(', ', $errors));

		// Aux dates dans l'ordre, la ligne n'a pas de reprise : build() s'arrête au premier refus du
		// cumul, celui du plan absent, et celui de la reprise manquante ne s'y ajoute pas.
		$data = $this->preview(['2151,TEST acquis '.uniqid().',9000.00,S,0,300.00,L,60,'.$this->day(-17).','.$this->day(31).',0,0']);

		$errors = $data['import'][0]['errors'];

		$this->assertEquals(NULL, $data['import'][0]['resumeDate'], 'sans plan économique et linéaire fiscal mis en service pendant l\'exercice : pas de reprise');
		$this->assertEquals(['asset\\Asset::economicAmortization.notAllowed'], array_values($errors), 'le cumul garde un seul refus : '.implode(', ', $errors));

	}

	/**
	 * (d quater) Un bien sans plan acheté avant l'exercice et mis en service pendant passe la
	 * prévisualisation sans reprise : une reprise posée par l'import serait refusée par `build()`
	 * (resumeDate.inconsistent) sur une date que l'utilisateur ne peut pas corriger.
	 */
	public function testWithoutPlanStartedDuringIsNotResumed(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$data = $this->preview(['2151,TEST acquis '.uniqid().',9000.00,S,0,0,S,0,'.$this->day(-17).','.$this->day(31).',0,0']);

		$errors = $data['import'][0]['errors'];

		$this->assertEquals([], array_values($errors), 'la ligne est acceptée : '.implode(', ', $errors));
		$this->assertEquals(NULL, $data['import'][0]['resumeDate'], 'et n\'est pas reprise');

	}

	/** (e) L'en-tête de la prévisualisation compte les lignes reprises, pas les lignes du fichier. */
	public function testResumedCount(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$acquired = '2151,TEST acquis '.uniqid().',9000.00,L,60,0,L,60,'.$this->day(40).','.$this->day(40).',0,0';
		$former = '2151,TEST acquis '.uniqid().',9000.00,L,96,2850.00,L,96,2024-06-01,2024-06-01,0,0';

		$dataMixed = $this->preview([$acquired, $former, $acquired]);
		$dataAcquired = $this->preview([$acquired, $acquired]);

		$this->assertEquals(0, $dataMixed['errorsCount'], 'le fichier mêlé est accepté : '.json_encode(array_column($dataMixed['import'], 'errors')));
		$this->assertEquals(1, $dataMixed['resumedCount'], 'une ligne reprise sur les trois');
		$this->assertEquals(0, $dataAcquired['resumedCount'], 'aucune dans un fichier sans bien antérieur');

	}

	/**
	 * (f) La date de reprise est jugée à l'écriture : elle doit ouvrir un exercice ouvert. Sous un
	 * exercice clos, le bien antérieur est refusé, alors que la règle ne jouait pas tant que la date
	 * était construite avant celles qu'elle compare.
	 */
	public function testClosedFinancialYearRefusesResume(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYearClosed = \financialYear\FinancialYearLib::getAll()->find(fn($eFinancialYear) => $eFinancialYear['status'] === \financialYear\FinancialYear::CLOSE)->first();

		if($this->assertTrue($eFinancialYearClosed !== NULL, 'la structure '.static::STRUCTURE.' porte un exercice clos') === FALSE) {
			return;
		}

		$line = $this->line(['acquisitionDate' => '2021-03-01', 'startDate' => '2021-03-01', 'economicAmortization' => 1000.0]);

		$fw = new \FailWatch();
		$caught = NULL;

		try {
			CsvLib::importAssets($eFinancialYearClosed, [$line]);
		} catch(\FailAction $e) {
			$caught = $e;
		}

		$fails = array_column($fw->get(), 1);

		$this->assertTrue($caught !== NULL, 'l\'import est refusé');
		$this->assertEquals(['Asset::resumeDate.notOpen'], $fails, 'par la date de reprise, et elle seule : '.implode(', ', $fails));
		$this->assertEquals(0, Asset::model()->whereDescription($line['description'])->count(), 'rien n\'est écrit');

	}

	/** (g) Un dérogatoire passé sur une ligne sans reprise est refusé dès la prévisualisation. */
	public function testExcessWithoutResumeIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$data = $this->preview(['2151,TEST acquis '.uniqid().',9000.00,L,60,0,L,60,'.$this->day(40).','.$this->day(40).',0,300.00']);

		$errors = $data['import'][0]['errors'];

		$this->assertEquals(['asset\\Asset::excessAmortization.unresumed'], array_values($errors), 'le dérogatoire est refusé, et seul : '.implode(', ', $errors));
		$this->assertEquals(1, $data['errorsCount'], 'une erreur est comptée');

	}

	/**
	 * (h) À la modification, la liste construite ne porte pas la date de reprise : l'étape juge
	 * celle de la fiche lue. Le build() est rejoué avec la liste de propriétés et la PropertyList
	 * que pose chacune des deux routes ; ni la page ni l'API ne sont appelées.
	 */
	public function testUpdateJudgesStoredResumeDate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAssetAcquired = $this->import($this->line(['acquisitionDate' => $this->day(40), 'startDate' => $this->day(40)]));
		$eAssetFormer = $this->import($this->line(['acquisitionDate' => '2024-06-01', 'startDate' => '2024-06-01', 'economicAmortization' => 2850.0]));

		foreach([NULL, 'api'] as $origin) {

			$label = match($origin) {
				NULL => 'liste de l\'écran',
				'api' => 'liste de l\'API',
			};

			$errorsAcquired = $this->update($eAssetAcquired, $origin);
			$errorsFormer = $this->update($eAssetFormer, $origin);

			$this->assertTrue(in_array('asset\\Asset::economicAmortization.unresumed', $errorsAcquired), $label.', fiche sans reprise : un cumul est refusé ('.implode(', ', $errorsAcquired).')');
			$this->assertEquals([], $errorsFormer, $label.', fiche reprise : un cumul est accepté ('.implode(', ', $errorsFormer).')');

		}

	}

	/** Le formulaire de modification rejoué sur une fiche relue, avec un cumul de 300. */
	private function update(Asset $eAsset, ?string $origin): array {

		$eAssetRead = Asset::model()
			->select(Asset::getSelection())
			->whereId($eAsset['id'])
			->get();

		// La liste que pose chacune des deux routes (Module.php pour l'écran, Api.php pour l'API).
		$l = new \PropertyList('update', $origin);

		$eAssetRead->build(AssetLib::getPropertiesUpdate($origin), [
			'acquisitionDate' => $eAssetRead['acquisitionDate'],
			'acquisitionVat' => '',
			'accountNumber' => $eAssetRead['accountNumber'],
			'accountLabel' => $eAssetRead['accountLabel'],
			'value' => $eAssetRead['value'],
			'residualValue' => $eAssetRead['residualValue'],
			'economicMode' => $eAssetRead['economicMode'],
			'fiscalMode' => $eAssetRead['fiscalMode'],
			'startDate' => $eAssetRead['startDate'],
			'description' => $eAssetRead['description'],
			'economicDuration' => $eAssetRead['economicDuration'],
			'economicDurationScale' => 'month',
			'fiscalDuration' => $eAssetRead['fiscalDuration'],
			'fiscalDurationScale' => 'month',
			'isExcess' => '0',
			'economicAmortization' => '300',
			'excessAmortization' => '0',
		], $l);

		return array_values(array_filter($l->getInvalidMessages()));

	}

	/**
	 * (h, témoin) Une date de reprise refusée à la création n'est pas posée sur l'élément : l'étape
	 * ne la lit pas, le cumul n'ajoute aucun refus et rien ne lève.
	 */
	public function testRefusedResumeDateIsNotRead(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$line = $this->line(['acquisitionDate' => '2024-06-01', 'startDate' => '2024-06-01']);

		$l = new \PropertyList();
		$caught = NULL;

		try {

			new Asset()->build(['acquisitionDate', 'startDate', 'resumeDate', 'economicAmortization', 'excessAmortization'], [
				'acquisitionDate' => $line['acquisitionDate'],
				'startDate' => $line['startDate'],
				// Le lendemain du début de l'exercice : aucun exercice ne commence ce jour-là.
				'resumeDate' => $this->day(1),
				'economicAmortization' => '300',
				'excessAmortization' => '300',
			], $l);

		} catch(\Throwable $e) {
			$caught = $e;
		}

		$errors = array_values(array_filter($l->getInvalidMessages()));

		$this->assertEquals(NULL, $caught === NULL ? NULL : $caught->getMessage(), 'le build ne lève pas');
		$this->assertEquals(['asset\\Asset::resumeDate.notOpen'], $errors, 'la date de reprise est le seul refus : '.implode(', ', $errors));

	}

}
?>
