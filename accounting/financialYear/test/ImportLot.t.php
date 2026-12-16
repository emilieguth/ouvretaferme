<?php
namespace financialYear;

/**
 * Le parcours d'import des FEC, du dépôt au lancement du lot (planche M1 du 30/09/2026) :
 * ImportLib::read() rend ses problèmes au lieu de lever, FinancialYearLib::getMissingDates() dit
 * les exercices qu'un fichier fera créer, getLotContext() rend les réponses que le bloc du haut pèse,
 * buildLot() refuse sur le champ de chaque question laissée sans réponse, et importLot() écrit le
 * lot d'un seul tenant.
 *
 * Le fichier du décor porte un exercice 2023, que la structure de référence n'a pas (elle part de 2024),
 * un journal inconnu et un compte dont aucune racine à trois chiffres n'est au plan (679) : il pose
 * donc les trois questions du parcours, et l'exercice se crée en arrière de 2024. Tout est écrit
 * dans la transaction du harnais, par ImportLib::create() comme au dépôt.
 *
 * Lancement : dev/test package=financialYear file=ImportLot
 */
class ImportLotTest extends \account\AccountingTest {

	/** L'exercice de la structure de référence dont l'exercice 2023 du fichier se duplique. */
	const NEIGHBOUR_START = '2024-01-01';

	const HEADER = 'JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit|EcritureLet|DateLet|ValidDate|Montantdevise|Idevise';

	/** Les à-nouveaux que le cabinet porte au premier jour de l'exercice 2023 (journal AN). */
	const LINES_OPENING = [
		'AN|A NOUVEAUX|0|20230101|51200000|BANQUE|||AN|20230101|zzImportLotAi report|300,00|0,00||||||',
		'AN|A NOUVEAUX|0|20230101|10100000|CAPITAL|||AN|20230101|zzImportLotAi report|0,00|300,00||||||',
	];

	const LINES = [
		'ZQ|ZZ LOT AI|1|20230105|60100000|ACHATS|||F1|20230105|zzImportLotAi achat|100,00|0,00||||||',
		'ZQ|ZZ LOT AI|1|20230105|40100000|FOURNISSEURS|||F1|20230105|zzImportLotAi achat|0,00|100,00||||||',
		'ZQ|ZZ LOT AI|2|20231231|67900002|AUTRES CHARGES EXCEPT|||F2|20231231|zzImportLotAi charge|50,00|0,00||||||',
		'ZQ|ZZ LOT AI|2|20231231|51200000|BANQUE|||F2|20231231|zzImportLotAi charge|0,00|50,00||||||',
	];

	/**
	 * Les lignes du décor, l'écriture 2 portant dix centimes de plus au débit qu'au crédit, et l'écriture 3
	 * les dix centimes au crédit seul : le fichier s'équilibre en total, que le dépôt exige.
	 */
	const LINES_UNBALANCED = [
		'ZQ|ZZ LOT AI|1|20230105|60100000|ACHATS|||F1|20230105|zzImportLotAi achat|100,00|0,00||||||',
		'ZQ|ZZ LOT AI|1|20230105|40100000|FOURNISSEURS|||F1|20230105|zzImportLotAi achat|0,00|100,00||||||',
		'ZQ|ZZ LOT AI|2|20231231|67900002|AUTRES CHARGES EXCEPT|||F5|20231231|zzImportLotAi charge|50,10|0,00||||||',
		'ZQ|ZZ LOT AI|2|20231231|51200000|BANQUE|||F5|20231231|zzImportLotAi charge|0,00|50,00||||||',
		'ZQ|ZZ LOT AI|3|20231231|51200000|BANQUE|||F6|20231231|zzImportLotAi ecart|0,00|0,10||||||',
	];

	/** Un nom de fichier qui commence par un SIREN, autre que le SIREN fictif de la structure de référence. */
	const FILENAME_SIREN = '987654321FEC20231231.txt';

	public function setUp(): void {

		parent::setUp();

		// Le lot est l'ensemble des imports en attente de réponse : un import laissé par un essai dans
		// le produit y entrerait et poserait ses propres questions.
		$nImport = Import::model()->whereStatus(Import::FEEDBACK_REQUESTED)->count();

		if($nImport > 0) {
			throw new \Exception($nImport.' import(s) en attente de réponse sur la structure '.self::STRUCTURE.' : le lot du test ne serait pas le seul');
		}

		// buildLot() compare le SIREN du nom de chaque fichier à celui de la structure, que la sélection
		// du harnais ne porte pas.
		$this->eStructure = $this->getStructure();

	}

	public function testReadAcceptsAndAsks(): void {

		$eImport = $this->deposit();

		$this->assertEquals(Import::FEEDBACK_REQUESTED, $eImport['status'], 'un fichier lisible attend ses réponses');
		$this->assertTrue($eImport['financialYear']->empty(), 'l\'exercice 2023 n\'existe pas encore, il se créera au lancement');
		$this->assertEquals(['2023-01-05', '2023-12-31'], [$eImport['startDate'], $eImport['endDate']], 'la période que le fichier couvre');
		$this->assertTrue($eImport['rules']['journaux']['ZQ']['journalCode']->empty(), 'le journal ZQ n\'est rattaché à rien');
		$this->assertEquals(NULL, $eImport['rules']['comptes']['67900002']['account'], 'aucune racine à trois chiffres de 67900002 n\'est au plan');
		$this->assertEquals('601', $eImport['rules']['comptes']['60100000']['account'], '60100000 se rattache seul à 601');

	}

	public function testReadRefuses(): void {

		$lines = self::LINES;
		$lines[1] = str_replace('20230105|40100000', '2023-01-05|40100000', $lines[1]);
		$lines[3] = str_replace('0,00|50,00', '0,00|50.00', $lines[3]);

		$problems = ImportLib::read($this->eStructure, new Import(), 'zzImportLotAi.txt', self::HEADER."\n".implode("\n", $lines));

		$this->assertEquals([
			'content.date' => ['count' => 1, 'items' => [[3, 'EcritureDate', '2023-01-05']]],
			'content.amount' => ['count' => 1, 'items' => [[5, 'Credit', '50.00']]],
		], $problems, 'chaque problème rend sa ligne, sa colonne et sa valeur : '.json_encode($problems, JSON_UNESCAPED_UNICODE));

	}

	public function testReadLimitsItems(): void {

		$lines = [];

		for($line = 1; $line <= ImportLib::PROBLEMS_LIMIT + 2; $line++) {
			$lines[] = 'ZQ|ZZ LOT AI|'.$line.'|2023-01-05|60100000|ACHATS|||F1|20230105|zzImportLotAi|1,00|0,00||||||';
		}

		$problems = ImportLib::read($this->eStructure, new Import(), 'zzImportLotAi.txt', self::HEADER."\n".implode("\n", $lines));

		$this->assertEquals(ImportLib::PROBLEMS_LIMIT + 2, $problems['content.date']['count'], 'toutes les occurrences sont comptées');
		$this->assertEquals(ImportLib::PROBLEMS_LIMIT, count($problems['content.date']['items']), 'seules les premières sont détaillées');

	}

	public function testReadRefusesClosed(): void {

		$eFinancialYearNeighbour = $this->getNeighbour();

		if($eFinancialYearNeighbour->isClosed() === FALSE) {
			throw new \Exception('L\'exercice '.self::NEIGHBOUR_START.' de la structure '.self::STRUCTURE.' n\'est plus clôturé : le refus n\'est plus éprouvé');
		}

		$year = substr($eFinancialYearNeighbour['startDate'], 0, 4);
		$lines = str_replace(['|20230105|', '|20231231|'], ['|'.$year.'0105|', '|'.$year.'0106|'], self::LINES);

		$problems = ImportLib::read($this->eStructure, new Import(), 'zzImportLotAi.txt', self::HEADER."\n".implode("\n", $lines));

		$this->assertEquals(['content.closed'], array_keys($problems), 'un fichier d\'un exercice clôturé est refusé : '.json_encode(array_keys($problems)));

	}

	public function testJournalCodeCreated(): void {

		$this->assertEquals('J1', ImportLib::getJournalCodeCreated('1', []), 'un code trop court est préfixé');
		$this->assertEquals('J0', ImportLib::getJournalCodeCreated('', []), 'un code vide est complété');
		$this->assertEquals('BANQ', ImportLib::getJournalCodeCreated('BANQUE', []), 'un code trop long est coupé');
		$this->assertEquals('BAN1', ImportLib::getJournalCodeCreated('BANQUE', ['BANQ']), 'un code coupé déjà pris reçoit un chiffre');
		$this->assertEquals('zq1', ImportLib::getJournalCodeCreated('zq', ['ZQ']), 'un code déjà pris, à la casse près, reçoit un chiffre');
		$this->assertEquals('ZQ', ImportLib::getJournalCodeCreated('ZQ', ['ZZ']), 'un code valide et libre reste tel quel');

	}

	public function testMissingDates(): void {

		$this->assertEquals([
			['startDate' => '2021-01-01', 'endDate' => '2021-12-31'],
			['startDate' => '2022-01-01', 'endDate' => '2022-12-31'],
			['startDate' => '2023-01-01', 'endDate' => '2023-12-31'],
		], FinancialYearLib::getMissingDates('2021-06-01'), 'en arrière, du plus ancien au plus récent');

		// L'année qui suit le dernier exercice se lit dans le décor, qui avance quand on lui en ajoute un.
		$next = (int)substr(FinancialYearLib::getLastFinancialYear()['endDate'], 0, 4) + 1;

		$this->assertEquals([
			['startDate' => $next.'-01-01', 'endDate' => $next.'-12-31'],
		], FinancialYearLib::getMissingDates($next.'-03-01'), 'en avant');

		$this->assertEquals([], FinancialYearLib::getMissingDates('2025-06-01'), 'une date d\'un exercice existant');

	}

	public function testLotAnswers(): void {

		$eImport = $this->deposit();

		$lot = ImportLib::getLotContext($this->getStructure(), []);

		$journalKey = ImportLib::getRuleKey('ZQ', 'ZZ LOT AI');
		$accountKey = ImportLib::getRuleKey('67900002', 'AUTRES CHARGES EXCEPT');

		$this->assertEquals([$eImport['id']], $lot['cImport']->getIds(), 'le lot est l\'import déposé');
		$this->assertFalse($lot['cImport']->first()['isFinancialYearShared'], 'un seul fichier sur son exercice');
		$this->assertEquals([$journalKey], array_keys($lot['journals']), 'une question de journal');
		$this->assertEquals([$accountKey], array_keys($lot['accounts']), 'une question de compte');
		$this->assertEquals('', $lot['answers']['journals'][$journalKey], 'le journal n\'a pas de réponse proposée');
		$this->assertFalse($lot['answers']['journalsChosen'], 'un journal sans réponse reste à choisir');
		$this->assertEquals('67', $lot['answers']['accounts'][$accountKey], 'le compte propose sa racine à deux chiffres');
		$this->assertEquals(['2023-01-01' => Import::CLOSED], $lot['answers']['financialYearStatus'], 'un fichier complet et équilibré, suivi de 2024, propose la clôture');

		$lot = ImportLib::getLotContext($this->getStructure(), [
			'journaux' => [$journalKey => 'create'],
			'comptes' => [$accountKey => ''],
			'financialYearStatus' => ['2023-01-01' => 'bogus'],
		]);

		$this->assertEquals([$journalKey], $lot['answers']['journalsCreated'], 'un journal à créer est pesé comme tel');
		$this->assertTrue($lot['answers']['journalsChosen'], 'un journal à créer est choisi');
		$this->assertFalse($lot['answers']['accountsChosen'], 'un compte vidé n\'est plus choisi');
		$this->assertEquals(['2023-01-01' => NULL], $lot['answers']['financialYearStatus'], 'une valeur hors de l\'enum n\'est pas pesée');

	}

	public function testBuildLotRefuses(): void {

		$this->deposit();

		$journalKey = ImportLib::getRuleKey('ZQ', 'ZZ LOT AI');
		$accountKey = ImportLib::getRuleKey('67900002', 'AUTRES CHARGES EXCEPT');

		$fw = new \FailWatch();
		ImportLib::buildLot($this->eStructure, ImportLib::getLot(), []);

		$this->assertTrue($fw->has('Import::journal.check'), 'un journal sans réponse : '.json_encode($fw->get()));
		$this->assertTrue($fw->has('Import::account.check'), 'un compte sans réponse');

		$fw = new \FailWatch();
		ImportLib::buildLot($this->eStructure, ImportLib::getLot(), [
			'journaux' => [$journalKey => 'create'],
			'comptes' => [$accountKey => '601'],
			'financialYearStatus' => [],
		]);

		$this->assertTrue($fw->has('Import::accountNotCorresponding'), 'un compte d\'une autre racine : '.json_encode($fw->get()));
		$this->assertFalse($fw->has('Import::journal.check'), 'le journal a sa réponse');

	}

	/**
	 * « Continuer » vérifie son étape seule (fec:checkStep) : l'étape des journaux ne refuse pas un compte
	 * laissé vide, qui se signale à l'étape suivante.
	 */
	public function testBuildLotStep(): void {

		$this->deposit();

		$cImport = ImportLib::getLot();
		$journalKey = ImportLib::getRuleKey('ZQ', 'ZZ LOT AI');
		$accountKey = ImportLib::getRuleKey('67900002', 'AUTRES CHARGES EXCEPT');

		$fw = new \FailWatch();
		ImportLib::buildLotJournals(ImportLib::getLotJournals($cImport), []);

		$this->assertTrue($fw->has('Import::journal.check'), 'un journal sans réponse est refusé à son étape');
		$this->assertFalse($fw->has('Import::account.check'), 'l\'étape des journaux ne juge pas les comptes');

		$fw = new \FailWatch();
		[$cJournalCodeCreated, $journalChoices] = ImportLib::buildLotJournals(ImportLib::getLotJournals($cImport), ['journaux' => [$journalKey => 'create']]);

		$this->assertTrue($fw->ok(), 'un journal à créer passe son étape : '.json_encode($fw->get()));
		$this->assertEquals([$journalKey], array_keys($journalChoices), 'le journal à créer est choisi');

		$fw = new \FailWatch();
		ImportLib::buildLotAccounts(ImportLib::getLotAccounts($this->eStructure, $cImport), ['comptes' => [$accountKey => '']]);

		$this->assertTrue($fw->has('Import::account.check'), 'un compte vidé est refusé à son étape');
		$this->assertFalse($fw->has('Import::journal.check'), 'l\'étape des comptes ne juge pas les journaux');

	}

	/**
	 * L'exercice 2024 de la structure de référence est celui d'un GAEC qui porte son nombre
	 * d'associés sans sa forme, comme 14 exercices de la copie de prod du 30/09/2026 : dupliqué, il
	 * ne passe pas la règle GAEC, et le lot qui doit créer 2023 est refusé.
	 */
	public function testBuildLotGaecIncomplete(): void {

		$this->getNeighbourIncomplete();

		$this->deposit();

		$fw = new \FailWatch();
		ImportLib::buildLot($this->eStructure, ImportLib::getLot(), $this->getAnswers());

		$this->assertTrue($fw->has('FinancialYear::gaecFormat.gaec'), 'l\'exercice créé reprend l\'information GAEC incomplète du voisin : '.json_encode($fw->get()));
		$this->assertEquals(['gaecFormat[2023-01-01]'], $this->getWrappers($fw, 'FinancialYear::gaecFormat.gaec'), 'le refus s\'affiche sous la question de l\'exercice 2023');

		$fw = new \FailWatch();
		$built = ImportLib::buildLot($this->eStructure, ImportLib::getLot(), $this->getAnswers() + [
			'gaecFormat' => ['2023-01-01' => FinancialYear::PARTIAL],
		]);

		$this->assertTrue($fw->ok(), 'la forme du GAEC est donnée : '.json_encode($fw->get()));
		$this->assertEquals(FinancialYear::PARTIAL, $built['cFinancialYear']['2023-01-01']['gaecFormat'], 'l\'exercice créé porte la réponse');
		$this->assertEquals(2, $built['cFinancialYear']['2023-01-01']['associates'], 'et les associés du voisin');
		$this->assertEquals(NULL, $this->getNeighbour()['gaecFormat'], 'le voisin reste tel qu\'il est');

	}

	public function testLotGaec(): void {

		$this->getNeighbourIncomplete();

		$this->deposit();

		$lot = ImportLib::getLotContext($this->getStructure(), ['gaecFormat' => ['2023-01-01' => FinancialYear::TOTAL]]);

		$this->assertEquals(['2023-01-01'], array_keys($lot['gaec']), 'la question se pose pour l\'exercice créé');
		$this->assertEquals(['gaecFormat'], $lot['gaec']['2023-01-01']['missing'], 'seule la forme manque');
		$this->assertEquals(FinancialYear::TOTAL, $lot['gaec']['2023-01-01']['gaecFormat'], 'la réponse postée est reprise à l\'écran');
		$this->assertEquals(\structure\StructureSetting::CATEGORIE_GAEC, $lot['gaec']['2023-01-01']['legalCategory'], 'l\'élément d\'écran porte la forme juridique, que le describer lit pour montrer le groupe');

		$this->setNeighbourGaec(FinancialYear::TOTAL, NULL);

		$lot = ImportLib::getLotContext($this->getStructure(), []);

		$this->assertEquals(['associates'], $lot['gaec']['2023-01-01']['missing'], 'seuls les associés manquent');

		$this->setNeighbourGaec(FinancialYear::TOTAL, 2);

		$this->assertEquals([], ImportLib::getLotContext($this->getStructure(), [])['gaec'], 'un voisin complet ne pose pas de question');

		// Les deux vides : l'exercice vient du démarrage, qui ne pose pas la question (10 exercices de
		// la copie de prod du 30/09/2026), et l'import ne la pose pas davantage.
		$this->setNeighbourGaec(NULL, NULL);

		$this->assertEquals([], ImportLib::getLotContext($this->getStructure(), [])['gaec'], 'un voisin du démarrage ne pose pas de question');

	}

	/**
	 * Un fichier de 2022 fait créer 2022 et 2023, l'année sans fichier : elle a sa question.
	 */
	public function testLotGaecIntermediateYear(): void {

		$this->getNeighbourIncomplete();

		$this->deposit(lines: str_replace('2023', '2022', self::LINES));

		$gaec = ImportLib::getLotContext($this->getStructure(), [])['gaec'];
		ksort($gaec);

		$this->assertEquals(['2022-01-01', '2023-01-01'], array_keys($gaec), 'la question se pose aussi pour l\'année sans fichier');

		$fw = new \FailWatch();
		ImportLib::buildLot($this->eStructure, ImportLib::getLot(), $this->getAnswers() + [
			'gaecFormat' => ['2022-01-01' => FinancialYear::TOTAL],
		]);

		$this->assertEquals(['gaecFormat[2023-01-01]'], $this->getWrappers($fw, 'FinancialYear::gaecFormat.gaec'), 'l\'année sans fichier est refusée sans réponse, sous sa propre question');

	}

	/**
	 * Supprimer un exercice retire les imports en attente qui n'ont pas encore d'exercice (décidé
	 * le 01/10/2026) : leur lot a été pesé contre l'exercice supprimé. Un import rattaché à un
	 * autre exercice reste.
	 */
	public function testDeleteFinancialYearRemovesPendingImports(): void {

		$this->completeNeighbour();

		$eImportWithout = $this->deposit();

		$eFinancialYear2023 = FinancialYearLib::buildFromNeighbour($this->eStructure, $this->getNeighbour(), ['startDate' => '2023-01-01', 'endDate' => '2023-12-31']);
		FinancialYearLib::create($eFinancialYear2023);

		$eFinancialYear2022 = FinancialYearLib::buildFromNeighbour($this->eStructure, FinancialYearLib::getById($eFinancialYear2023['id']), ['startDate' => '2022-01-01', 'endDate' => '2022-12-31']);
		FinancialYearLib::create($eFinancialYear2022);

		$eImportWith = $this->deposit(lines: str_replace('2023', '2022', self::LINES));

		$this->assertEquals($eFinancialYear2022['id'], $this->getImportFinancialYear($eImportWith)['id'], 'le second fichier est rattaché à 2022');
		$this->assertTrue($this->getImportFinancialYear($eImportWithout)->empty(), 'le premier fichier, déposé avant 2023, n\'a pas d\'exercice');

		FinancialYearLib::delete(FinancialYearLib::getById($eFinancialYear2023['id']));

		$this->assertTrue(ImportLib::getById($eImportWithout['id'])->empty(), 'l\'import sans exercice est retiré');
		$this->assertTrue(ImportLib::getById($eImportWith['id'])->notEmpty(), 'l\'import rattaché à 2022 reste');

	}

	public function testLastDone(): void {

		$this->completeNeighbour();

		$eImport = $this->deposit();

		$this->assertEquals([], ImportLib::getLastDone()->getIds(), 'un dépôt plus récent que tout import terminé n\'a rien à montrer');

		$this->launch(ImportLib::getLot(), $this->getAnswers(), []);

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		$this->assertTrue(ImportLib::treatImport($eStructure, ImportLib::getById($eImport['id'])), 'l\'import est traité');

		// Sans ImportLib : les deux horodatages ne s'écrivent qu'au dépôt et au traitement. Le test pose
		// un import traité dans la seconde de son dépôt, qu'aucune horloge ne garantit, et le recule
		// d'une minute pour que le dépôt suivant tombe après lui.
		Import::model()->update($eImport, [
			'createdAt' => new \Sql('createdAt - INTERVAL 1 MINUTE'),
			'updatedAt' => new \Sql('createdAt'),
		]);

		$cFinancialYear = ImportLib::getLastDone();
		$eFinancialYear = $this->getImportFinancialYear($eImport);

		$this->assertEquals([$eFinancialYear['id']], $cFinancialYear->getIds(), 'l\'exercice de l\'import traité dans la seconde de son dépôt');
		$this->assertEquals(1, $cFinancialYear[$eFinancialYear['id']]['files'], 'un fichier');
		$this->assertEquals(4, $cFinancialYear[$eFinancialYear['id']]['linesWritten'], 'les quatre lignes du fichier');
		$this->assertEquals(1, $cFinancialYear[$eFinancialYear['id']]['journals'], 'un journal');

		// Sans ImportLib, pour la même raison : le test pose un dépôt traité il y a 8 jours, resté le
		// dernier dépôt de la structure.
		Import::model()->update($eImport, [
			'createdAt' => new \Sql('NOW() - INTERVAL '.(ImportLib::DONE_DAYS + 1).' DAY'),
			'updatedAt' => new \Sql('createdAt'),
		]);

		$this->assertEquals([], ImportLib::getLastDone()->getIds(), 'un import traité il y a plus de '.ImportLib::DONE_DAYS.' jours n\'a plus de carte');

		Import::model()->update($eImport, ['updatedAt' => new \Sql('createdAt')]);

		$this->deposit(lines: str_replace('2023', '2022', self::LINES));

		$this->assertEquals([], ImportLib::getLastDone()->getIds(), 'un nouveau dépôt efface la carte');

	}

	public function testImportLot(): void {

		$this->completeNeighbour();

		$eImport = $this->deposit();

		$journalKey = ImportLib::getRuleKey('ZQ', 'ZZ LOT AI');
		$accountKey = ImportLib::getRuleKey('67900002', 'AUTRES CHARGES EXCEPT');

		$cImport = ImportLib::getLot();

		$fw = new \FailWatch();
		$built = ImportLib::buildLot($this->eStructure, $cImport, $this->getAnswers() + [
			'financialYearStatus' => ['2023-01-01' => Import::CLOSED],
		]);

		$this->assertTrue($fw->ok(), 'toutes les réponses sont données : '.json_encode($fw->get()));
		$this->assertEquals(['2023-01-01'], array_keys($built['cFinancialYear']->getArrayCopy()), 'l\'exercice 2023 est à créer');

		// Le lot pose les trois questions : la clôture de l'exercice créé, le journal ZQ et le compte 67900002
		$this->assertEquals(['exercises', 'journals', 'accounts'], $built['steps'], 'les étapes que le lot a eues');

		ImportLib::importLot($cImport, $built['cJournalCode'], $built['cFinancialYear'], steps: $built['steps']);

		$eImportAfter = Import::model()
			->select(['status', 'financialYearStatus', 'rules', 'financialYear' => ['startDate']])
			->whereId($eImport['id'])
			->get();

		$this->assertEquals(['exercises', 'journals', 'accounts'], $eImportAfter['rules']['lancement']['etapes'], 'l\'avancement relit les étapes du lot');
		$this->assertEquals([$eImport['id']], $eImportAfter['rules']['lancement']['lot'], 'l\'avancement relit les imports du lot');
		$this->assertEquals(count(self::LINES), $eImportAfter['rules']['lancement']['lignes'], 'l\'avancement relit le nombre de lignes sans charger le fichier');

		$eJournalCode = \journal\JournalCode::model()
			->select(['id', 'name'])
			->whereCode('ZQ')
			->get();

		$this->assertEquals(Import::WAITING, $eImportAfter['status'], 'l\'import rejoint la file');
		$this->assertEquals(Import::CLOSED, $eImportAfter['financialYearStatus'], 'la réponse « Après l\'import »');
		$this->assertEquals('2023-01-01', $eImportAfter['financialYear']['startDate'], 'l\'import est rattaché à l\'exercice créé');
		$this->assertEquals('ZZ LOT AI', $eJournalCode['name'], 'le journal du cabinet est créé');
		$this->assertEquals(['id' => $eJournalCode['id']], $eImportAfter['rules']['journaux']['ZQ']['journalCode'], 'la règle du journal désigne le journal créé');
		$this->assertEquals('67', $eImportAfter['rules']['comptes']['67900002']['account'], 'la règle du compte porte la réponse');

	}

	/**
	 * La colonne `delimiter` se relit vide pour une tabulation, la base la porte mais le cast texte de
	 * l'hydratation la retire par son trim() : le lot
	 * relit donc le séparateur dans le contenu, et un FEC tabulé traverse les mêmes étapes que le
	 * FEC à barres, jusqu'au contrôle d'équilibre de la réponse « Après l'import ».
	 */
	public function testImportLotTabulated(): void {

		$this->completeNeighbour();

		$eImport = $this->deposit("\t");

		$cImport = ImportLib::getLot();

		$this->assertEquals('2023-01-01', $cImport[$eImport['id']]['eFinancialYearTarget']['startDate'], 'la première date du FEC tabulé désigne l\'exercice 2023');
		$this->assertTrue($cImport[$eImport['id']]['isBalanced'], 'le FEC tabulé est équilibré');

		$fw = new \FailWatch();
		$built = ImportLib::buildLot($this->eStructure, $cImport, $this->getAnswers() + [
			'financialYearStatus' => ['2023-01-01' => Import::CLOSED],
		]);

		$this->assertTrue($fw->ok(), 'un FEC tabulé se construit comme un FEC à barres : '.json_encode($fw->get()));
		$this->assertEquals(['2023-01-01'], array_keys($built['cFinancialYear']->getArrayCopy()), 'la date du FEC tabulé est lue');

	}

	public function testIsBalanced(): void {

		$content = self::HEADER."\n".implode("\n", self::LINES);

		$this->assertTrue(ImportLib::isBalanced(new Import(['content' => $content])), 'débit et crédit, équilibré');
		$this->assertTrue(ImportLib::isBalanced(new Import(['content' => str_replace('|', "\t", $content)])), 'tabulé, équilibré');
		$this->assertFalse(ImportLib::isBalanced(new Import(['content' => str_replace('|50,00|0,00|', '|50,01|0,00|', $content)])), 'un centime d\'écart au débit');

		// Les colonnes de queue vides disparaissent quand le contenu passe par un trim().
		$this->assertTrue(ImportLib::isBalanced(new Import(['content' => rtrim(str_replace('||||||', '', $content), '|')])), 'lignes sans colonnes de queue');

		$sens = str_replace('|Debit|Credit|', '|Montant|Sens|', self::HEADER)."\n".implode("\n", [
			'ZQ|ZZ LOT AI|1|20230105|60100000|ACHATS|||F1|20230105|zzImportLotAi achat|100,00|D||||||',
			'ZQ|ZZ LOT AI|1|20230105|40100000|FOURNISSEURS|||F1|20230105|zzImportLotAi achat|100,00|C||||||',
			'ZQ|ZZ LOT AI|2|20231231|67900002|AUTRES CHARGES EXCEPT|||F2|20231231|zzImportLotAi charge|50,00|+1||||||',
			'ZQ|ZZ LOT AI|2|20231231|51200000|BANQUE|||F2|20231231|zzImportLotAi charge|50,00|-1||||||',
		]);

		$this->assertTrue(ImportLib::isBalanced(new Import(['content' => $sens])), 'montant et sens, équilibré');
		$this->assertFalse(ImportLib::isBalanced(new Import(['content' => str_replace('|50,00|-1|', '|50,00|+1|', $sens)])), 'montant et sens, une ligne au mauvais sens');

	}

	/**
	 * L'exercice visé existe au moment du clic, créé par un autre membre ou un autre onglet depuis
	 * l'affichage : l'import s'y rattache au lieu de partir sans exercice.
	 */
	public function testImportLotFinancialYearExisting(): void {

		$this->completeNeighbour();

		$eImport = $this->deposit();

		$eFinancialYear = FinancialYearLib::buildFromNeighbour($this->eStructure, $this->getNeighbour(), ['startDate' => '2023-01-01', 'endDate' => '2023-12-31']);
		FinancialYearLib::create($eFinancialYear);

		$cImport = ImportLib::getLot();

		$fw = new \FailWatch();
		$built = ImportLib::buildLot($this->eStructure, $cImport, $this->getAnswers() + [
			'financialYearStatus' => ['2023-01-01' => Import::OPEN],
		]);

		$this->assertTrue($fw->ok(), 'toutes les réponses sont données : '.json_encode($fw->get()));
		$this->assertEquals(0, $built['cFinancialYear']->count(), 'aucun exercice à créer');

		ImportLib::importLot($cImport, $built['cJournalCode'], $built['cFinancialYear']);

		$this->assertEquals($eFinancialYear['id'], $this->getImportFinancialYear($eImport)['id'], 'l\'import est rattaché à l\'exercice existant');

	}

	/**
	 * Deux fichiers du même exercice absent : un seul exercice est créé, et les deux s'y rattachent.
	 * L'exercice n'a qu'une réponse « Après l'import » (recette du bout 1, 30/09/2026), que le dernier
	 * fichier traité applique, dans quelque ordre que la file les serve : clôturé par le premier,
	 * l'exercice recevrait les écritures du second.
	 */
	public function testImportLotSameFinancialYear(): void {

		$this->completeNeighbour();

		$eImport1 = $this->deposit();
		$eImport2 = $this->deposit(lines: str_replace('|F2|', '|F3|', self::LINES));

		$cImport = ImportLib::getLot();

		$this->assertEquals([TRUE, TRUE], array_values($cImport->getColumn('isFinancialYearShared')), 'les deux fichiers visent le même exercice, l\'écran les distingue par leur nom');

		$lot = ImportLib::getLotContext($this->getStructure(), []);

		$this->assertEquals(['2023-01-01'], array_keys($lot['answers']['financialYearStatus']), 'une seule question pour les deux fichiers');
		$this->assertEquals(1, $lot['answers']['cImportClosed']->count(), 'la pesée nomme l\'exercice une fois');

		$fw = new \FailWatch();
		$built = ImportLib::buildLot($this->eStructure, $cImport, $this->getAnswers() + [
			'financialYearStatus' => ['2023-01-01' => Import::CLOSED],
		]);

		$this->assertTrue($fw->ok(), 'toutes les réponses sont données : '.json_encode($fw->get()));
		$this->assertEquals(['2023-01-01'], array_keys($built['cFinancialYear']->getArrayCopy()), 'un seul exercice à créer');

		ImportLib::importLot($cImport, $built['cJournalCode'], $built['cFinancialYear']);

		$eFinancialYear1 = $this->getImportFinancialYear($eImport1);

		$this->assertTrue($eFinancialYear1->notEmpty(), 'le premier import est rattaché');
		$this->assertEquals($eFinancialYear1['id'], $this->getImportFinancialYear($eImport2)['id'], 'le second import est rattaché au même exercice');

		foreach([$eImport1, $eImport2] as $eImport) {
			$this->assertEquals(Import::CLOSED, ImportLib::getById($eImport['id'])['financialYearStatus'], 'chaque fichier porte la réponse de l\'exercice');
		}

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		ImportLib::treatImport($eStructure, ImportLib::getById($eImport2['id']));

		$this->assertEquals(Import::DONE, ImportLib::getById($eImport2['id'])['status'], 'le second fichier, servi le premier, est écrit');
		$this->assertEquals(FinancialYear::OPEN, FinancialYearLib::getById($eFinancialYear1['id'])['status'], 'l\'exercice attend le fichier restant');

		ImportLib::treatImport($eStructure, ImportLib::getById($eImport1['id']));

		$this->assertEquals(Import::DONE, ImportLib::getById($eImport1['id'])['status'], 'le premier fichier est écrit');
		$this->assertEquals(FinancialYear::CLOSE, FinancialYearLib::getById($eFinancialYear1['id'])['status'], 'le dernier fichier traité clôture l\'exercice');

	}

	/**
	 * buildLot() reporte la réponse de chaque groupe de l'étape Tiers sur chaque libellé de chaque fichier
	 * du lot, NULL pour un groupe sans tiers : la file ne lit que ces règles.
	 */
	public function testBuildLotThirdParties(): void {

		$this->completeNeighbour();

		$eImport1 = $this->deposit(lines: str_replace('40100000|FOURNISSEURS', '40100012|zzImportLotAi Agribio', self::LINES));
		$eImport2 = $this->deposit(lines: array_merge(
			str_replace(['|F2|', '40100000|FOURNISSEURS'], ['|F3|', '40100012|ZZIMPORTLOTAI AGRIBIO'], self::LINES),
			[
				'ZQ|ZZ LOT AI|3|20230106|60100000|ACHATS|||F4|20230106|zzImportLotAi achat 2|20,00|0,00||||||',
				'ZQ|ZZ LOT AI|3|20230106|40100013|zzImportLotAi Garage|||F4|20230106|zzImportLotAi achat 2|0,00|20,00||||||',
			]
		));

		$cImport = ImportLib::getLot();

		$groups = ImportLib::getLotThirdParties($cImport)['groups'];

		$keyAgribio = (string)array_find_key($groups, fn($group) => $group['name'] === 'ZZIMPORTLOTAI AGRIBIO' or $group['name'] === 'zzImportLotAi Agribio');
		$keyGarage = (string)array_find_key($groups, fn($group) => $group['name'] === 'zzImportLotAi Garage');

		$this->assertEquals(2, count($groups), 'les deux fichiers posent deux groupes');

		$fw = new \FailWatch();
		ImportLib::buildLot($this->eStructure, $cImport, $this->getAnswers() + [
			'financialYearStatus' => ['2023-01-01' => Import::CLOSED],
			'tiers' => [$keyAgribio => 'create', $keyGarage => 'none'],
		]);

		$this->assertTrue($fw->ok(), 'toutes les réponses sont données : '.json_encode($fw->get()));

		$answer = ['nom' => $groups[$keyAgribio]['name'], 'id' => NULL];

		$this->assertEquals(['zzImportLotAi Agribio' => $answer], array_map(fn($rule) => $rule['tiers'], $cImport[$eImport1['id']]['rules']['libellesTiers']), 'le premier fichier reçoit la réponse de son groupe');
		$this->assertEquals($this->sortKeys(['ZZIMPORTLOTAI AGRIBIO' => $answer, 'zzImportLotAi Garage' => NULL]), $this->sortKeys(array_map(fn($rule) => $rule['tiers'], $cImport[$eImport2['id']]['rules']['libellesTiers'])), 'le second aussi, et un groupe sans tiers garde sa clé');

	}

	/**
	 * Le fichier restant d'un exercice est annulé après que son frère a été écrit : la réponse
	 * « Après l'import » ne trouve plus de dernier fichier traité pour l'appliquer, et l'annulation
	 * l'applique à sa place (demandé avant la mise en production, le 01/10/2026). Le geste est
	 * celui du bouton « Annuler » (fec.p.php, doCancel), qui passe par ImportLib::update().
	 */
	public function testImportLotSameFinancialYearCancelled(): void {

		[$eImport1, $eImport2, $eFinancialYear] = $this->launchSameFinancialYear(Import::CLOSED);

		ImportLib::treatImport(\structure\StructureLib::getById($this->eStructure['id']), ImportLib::getById($eImport2['id']));

		$this->assertEquals(FinancialYear::OPEN, FinancialYearLib::getById($eFinancialYear['id'])['status'], 'l\'exercice attend le fichier restant');

		$this->cancel($eImport1);

		$this->assertEquals(FinancialYear::CLOSE, FinancialYearLib::getById($eFinancialYear['id'])['status'], 'l\'annulation du fichier restant clôture l\'exercice');

	}

	/**
	 * Avec « Laisser ouvert », l'annulation du fichier restant ouvre l'exercice que le lot a créé :
	 * sans date d'ouverture, il resterait en attente d'ouverture et proposerait de réaliser un bilan
	 * d'ouverture que le fichier écrit porte déjà. Un exercice déjà ouvert garde sa date.
	 */
	public function testImportLotSameFinancialYearCancelledOpen(): void {

		[$eImport1, $eImport2, $eFinancialYear] = $this->launchSameFinancialYear(Import::OPEN);

		$this->assertEquals(NULL, FinancialYearLib::getById($eFinancialYear['id'])['openDate'], 'l\'exercice créé par le lot attend son ouverture');

		ImportLib::treatImport(\structure\StructureLib::getById($this->eStructure['id']), ImportLib::getById($eImport2['id']));

		$this->cancel($eImport1);

		$eFinancialYearAfter = FinancialYearLib::getById($eFinancialYear['id']);

		$this->assertEquals(FinancialYear::OPEN, $eFinancialYearAfter['status'], 'l\'exercice reste ouvert');
		$this->assertDiffer(NULL, $eFinancialYearAfter['openDate'], 'l\'annulation du fichier restant ouvre l\'exercice');

	}

	/**
	 * Un fichier lancé que le traitement renvoie à l'utilisateur (une règle devenue inapplicable,
	 * treatImport()) reste à écrire dans l'exercice : son frère, traité entre-temps, ne clôture pas,
	 * sinon le fichier renvoyé ne pourrait plus y être écrit. La clôture vient avec lui, ou avec son
	 * annulation.
	 */
	public function testImportLotSameFinancialYearSentBack(): void {

		[$eImport1, $eImport2, $eFinancialYear] = $this->launchSameFinancialYear(Import::CLOSED);

		// Décor : l'état que treatImport() pose sur un fichier dont une règle n'est plus importable.
		// Le provoquer demanderait de retirer un compte entre le lancement et le traitement, et ce que
		// le test éprouve est le frère, pas ce renvoi.
		Import::model()->update($eImport1, ['status' => Import::FEEDBACK_REQUESTED]);

		ImportLib::treatImport(\structure\StructureLib::getById($this->eStructure['id']), ImportLib::getById($eImport2['id']));

		$this->assertEquals(Import::DONE, ImportLib::getById($eImport2['id'])['status'], 'le frère est écrit');
		$this->assertEquals(FinancialYear::OPEN, FinancialYearLib::getById($eFinancialYear['id'])['status'], 'l\'exercice attend le fichier renvoyé');

		$this->cancel($eImport1);

		$this->assertEquals(FinancialYear::CLOSE, FinancialYearLib::getById($eFinancialYear['id'])['status'], 'l\'annulation du fichier renvoyé clôture l\'exercice');

	}

	/**
	 * Un dépôt ne porte aucune réponse « Après l'import » tant qu'il n'est pas lancé : la question
	 * se pose à l'étape Importer, pour tout le lot. Un dépôt du même exercice laissé en attente ne
	 * retient donc pas la clôture de son frère lancé, et son annulation ne rejoue rien.
	 */
	public function testImportLotSameFinancialYearDepositOnly(): void {

		$this->completeNeighbour();

		$eImport = $this->deposit();

		$this->assertEquals(NULL, ImportLib::getById($eImport['id'])['financialYearStatus'], 'le dépôt ne porte pas de réponse');

		$cImport = ImportLib::getLot();

		$fw = new \FailWatch();
		$built = ImportLib::buildLot($this->eStructure, $cImport, $this->getAnswers() + [
			'financialYearStatus' => ['2023-01-01' => Import::CLOSED],
		]);

		$this->assertTrue($fw->ok(), 'toutes les réponses sont données : '.json_encode($fw->get()));

		ImportLib::importLot($cImport, $built['cJournalCode'], $built['cFinancialYear']);

		$eFinancialYear = $this->getImportFinancialYear($eImport);

		$eImportDeposit = $this->deposit(lines: str_replace('|F2|', '|F3|', self::LINES));

		ImportLib::treatImport(\structure\StructureLib::getById($this->eStructure['id']), ImportLib::getById($eImport['id']));

		$this->assertEquals(FinancialYear::CLOSE, FinancialYearLib::getById($eFinancialYear['id'])['status'], 'le dépôt en attente ne retient pas la clôture');

		// Décor : l'exercice rouvert, sans quoi l'annulation n'aurait rien à clôturer et le test ne
		// prouverait rien. Aucune réouverture du produit ne le fait sans contrôles que ce cas n'éprouve pas.
		FinancialYear::model()->update($eFinancialYear, ['status' => FinancialYear::OPEN]);

		$this->cancel($eImportDeposit);

		$this->assertEquals(FinancialYear::OPEN, FinancialYearLib::getById($eFinancialYear['id'])['status'], 'l\'annulation d\'un dépôt ne rejoue aucune réponse');

	}

	/**
	 * L'abandon après ImportLib::ABANDON_DAYS jours sans geste annule le fichier comme le bouton
	 * « Annuler », mais par une écriture conditionnée à l'état lu (treatByTask()), qui ne passe pas par
	 * ImportLib::update() : la réponse s'y applique de la même façon.
	 */
	public function testImportLotSameFinancialYearAbandoned(): void {

		[$eImport1, $eImport2, $eFinancialYear] = $this->launchSameFinancialYear(Import::CLOSED);

		// Décor : le renvoi de treatImport(), comme dans testImportLotSameFinancialYearSentBack().
		Import::model()->update($eImport1, ['status' => Import::FEEDBACK_REQUESTED]);

		ImportLib::treatImport(\structure\StructureLib::getById($this->eStructure['id']), ImportLib::getById($eImport2['id']));

		$this->setClock(date('Y-m-d H:i:s', \Clock::timestamp() + (ImportLib::ABANDON_DAYS + 1) * 86400));

		ImportLib::treatByTask(new \queue\Task(['reference' => $this->eStructure['id'], 'element' => $eImport1['id']]));

		$this->assertEquals(Import::CANCELLED, ImportLib::getById($eImport1['id'])['status'], 'le fichier renvoyé est abandonné');
		$this->assertEquals(FinancialYear::CLOSE, FinancialYearLib::getById($eFinancialYear['id'])['status'], 'l\'abandon du fichier restant clôture l\'exercice');

	}

	/**
	 * Le processus de la file vit une heure et garde en mémoire les exercices et les journaux d'une
	 * structure lus pour une tâche (FinancialYearLib::getAll(), JournalCodeLib::deferred()). Le lancement
	 * d'un lot crée les siens dans un autre processus, la requête de l'utilisateur : la tâche les relit
	 * (treatByTask()), sans quoi OperationLib::createCollection() refuse chaque écriture d'un exercice
	 * qu'elle ne connaît pas, et une ligne d'un journal qu'elle ne connaît pas est écrite sans journal.
	 *
	 * Le test n'a qu'un processus, et FinancialYearLib::create() comme JournalCodeLib::create() vident le
	 * mémo de celui qui crée : ce que la file avait lu avant le lancement y est donc remis après lui.
	 */
	public function testTaskReadsFinancialYearAndJournalCreatedAtLaunch(): void {

		$this->completeNeighbour();

		$eImport = $this->deposit();

		$cImport = ImportLib::getLot();

		$fw = new \FailWatch();
		$built = ImportLib::buildLot($this->eStructure, $cImport, $this->getAnswers() + [
			'financialYearStatus' => ['2023-01-01' => Import::OPEN],
		]);

		$this->assertTrue($fw->ok(), 'toutes les réponses sont données : '.json_encode($fw->get()));

		$cFinancialYearRead = FinancialYearLib::getAll();
		$cJournalCodeRead = \journal\JournalCodeLib::deferred();

		ImportLib::importLot($cImport, $built['cJournalCode'], $built['cFinancialYear'], steps: $built['steps']);

		$eFinancialYear = $this->getImportFinancialYear($eImport);

		$this->assertFalse($cFinancialYearRead->offsetExists($eFinancialYear['id']), 'la file a lu les exercices avant que le lancement ne crée celui du fichier');
		$this->assertTrue($cJournalCodeRead->find(fn($eJournalCode) => $eJournalCode['code'] === 'ZQ')->empty(), 'et les journaux avant qu\'il ne crée celui du fichier');

		new \ReflectionProperty(FinancialYearLib::class, 'cAllByStructure')->setValue(NULL, [$this->eStructure['id'] => $cFinancialYearRead]);
		new \ReflectionProperty(\journal\JournalCodeLib::class, 'cJournalCodeByStructure')->setValue(NULL, [$this->eStructure['id'] => $cJournalCodeRead]);

		$isRefused = FALSE;

		try {
			ImportLib::treatByTask(new \queue\Task(['reference' => $this->eStructure['id'], 'element' => $eImport['id']]));
		} catch(\NotExpectedAction) {
			$isRefused = TRUE;
		}

		// treatByTask() annule la transaction avant de relancer l'exception, celle du test et son décor
		// avec : après un refus, il ne reste rien à relire.
		if($this->assertFalse($isRefused, 'la tâche écrit dans l\'exercice créé au lancement, sans le refus de OperationLib') === FALSE) {
			return;
		}

		$this->assertEquals(Import::DONE, ImportLib::getById($eImport['id'])['status'], 'le fichier est écrit');
		$this->assertEquals(count(self::LINES), \journal\Operation::model()->whereImport($eImport)->whereFinancialYear($eFinancialYear)->count(), 'ses lignes sont dans l\'exercice créé');
		$this->assertEquals(0, \journal\Operation::model()->whereImport($eImport)->whereJournalCode(NULL)->count(), 'et aucune n\'est écrite sans le journal créé');

	}

	/**
	 * Le retrait d'un fichier déjà écrit (script de reprise importFec, DONE vers CANCELLED) n'est
	 * pas l'annulation d'un fichier restant : sa réponse a déjà été appliquée, et la rejouer
	 * clôturerait l'exercice dont on vient de retirer des écritures.
	 */
	public function testImportLotWithdrawnDoesNotReplay(): void {

		[$eImport1, $eImport2, $eFinancialYear] = $this->launchSameFinancialYear(Import::CLOSED);

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		ImportLib::treatImport($eStructure, ImportLib::getById($eImport1['id']));
		ImportLib::treatImport($eStructure, ImportLib::getById($eImport2['id']));

		$this->assertEquals(FinancialYear::CLOSE, FinancialYearLib::getById($eFinancialYear['id'])['status'], 'les deux fichiers écrits clôturent l\'exercice');

		// Décor : l'exercice rouvert, sans quoi rien ne distinguerait une réponse rejouée d'une réponse
		// ignorée. La réouverture du produit porte des contrôles que ce cas n'éprouve pas.
		FinancialYear::model()->update($eFinancialYear, ['status' => FinancialYear::OPEN]);

		$this->cancel($eImport1);

		$this->assertEquals(FinancialYear::OPEN, FinancialYearLib::getById($eFinancialYear['id'])['status'], 'le retrait d\'un fichier écrit ne rejoue pas la réponse');

	}

	/**
	 * Le bouton « Annuler » poste le statut (fec.p.php, doCancel) : seule l'annulation passe, un
	 * statut forgé (« terminé », « en attente ») ferait passer un dépôt pour écrit ou pour lancé.
	 */
	public function testCancelRefusesOtherStatus(): void {

		$eImport = $this->deposit();

		foreach([Import::DONE, Import::WAITING] as $status) {

			$fw = new \FailWatch();
			ImportLib::getById($eImport['id'])->build(['status'], ['status' => $status]);

			$this->assertTrue($fw->has('Import::status.check'), $status.' est refusé : '.json_encode($fw->get()));

		}

		$fw = new \FailWatch();
		ImportLib::getById($eImport['id'])->build(['status'], ['status' => Import::CANCELLED]);

		$this->assertTrue($fw->ok(), 'l\'annulation passe : '.json_encode($fw->get()));

	}

	/**
	 * L'annulation n'applique la réponse que sur un exercice qu'un fichier a écrit : sans écriture
	 * importée, l'exercice créé par le lot reste ouvert, comme avant tout import.
	 */
	public function testImportLotSameFinancialYearAllCancelled(): void {

		[$eImport1, $eImport2, $eFinancialYear] = $this->launchSameFinancialYear(Import::CLOSED);

		$this->cancel($eImport1);
		$this->cancel($eImport2);

		$this->assertEquals(FinancialYear::OPEN, FinancialYearLib::getById($eFinancialYear['id'])['status'], 'aucun fichier écrit, l\'exercice reste ouvert');

	}

	/**
	 * L'historique de la TVA commence en 2024 : rien ne dit si la structure était redevable en 2023,
	 * et l'étape Importer pose la question pour l'exercice que le lot crée (planche M1, section 6,
	 * validée le 30/09/2026). La réponse s'écrit à l'ouverture de 2023 sans toucher à 2024.
	 */
	public function testImportLotHasVat(): void {

		$this->completeNeighbour();
		$eStructure = $this->startHasVatHistory();

		$eImport = $this->deposit();

		$lot = ImportLib::getLotContext($eStructure, []);

		$this->assertEquals(['2023-01-01'], array_keys($lot['hasVat']), 'l\'exercice 2023, créé par le lot, n\'est couvert par aucune réponse');
		$this->assertEquals(['2023-01-01' => NULL], $lot['answers']['hasVat'], 'aucune réponse n\'est proposée d\'avance');

		$lot = ImportLib::getLotContext($eStructure, ['hasVat' => ['2023-01-01' => '0']]);

		$this->assertEquals(['2023-01-01' => FALSE], $lot['answers']['hasVat'], 'un « non » est pesé');

		$cImport = ImportLib::getLot();
		$answers = $this->getAnswers() + [
			'financialYearStatus' => ['2023-01-01' => Import::CLOSED],
		];

		$fw = new \FailWatch();
		ImportLib::buildLot($eStructure, $cImport, $answers);

		$this->assertTrue($fw->has('Configuration::hasVat.required'), 'la question sans réponse est refusée sur son champ : '.json_encode($fw->get()));
		$this->assertFalse($fw->has('FinancialYear::hasVatMissing'), 'le refus de la porte ne double pas celui du champ');

		// « Continuer » à l'étape Exercices (fec:checkStep) refuse le même oubli, sur le même champ
		$fw = new \FailWatch();
		ImportLib::buildLotExercises($eStructure, $cImport, ImportLib::getLotHasVat($eStructure, $cImport), $answers);

		$this->assertEquals(['hasVat[2023-01-01]'], $this->getWrappers($fw, 'Configuration::hasVat.required'), 'l\'étape Exercices refuse la TVA oubliée sur son champ : '.json_encode($fw->get()));
		$this->assertFalse($fw->has('Import::journal.check'), 'l\'étape Exercices ne juge pas les journaux');

		$fw = new \FailWatch();
		ImportLib::buildLotExercises($eStructure, $cImport, ImportLib::getLotHasVat($eStructure, $cImport), $answers + [
			'hasVat' => ['2023-01-01' => '0'],
		]);

		$this->assertTrue($fw->ok(), 'l\'étape Exercices passe avec sa réponse : '.json_encode($fw->get()));

		$fw = new \FailWatch();
		$built = ImportLib::buildLot($eStructure, $cImport, $answers + [
			'hasVat' => ['2023-01-01' => '1'],
		]);

		$this->assertTrue($fw->ok(), 'toutes les réponses sont données : '.json_encode($fw->get()));
		$this->assertEquals(['2023-01-01'], array_keys($built['cConfiguration']->getArrayCopy()), 'une réponse de TVA à écrire');

		ImportLib::importLot($cImport, $built['cJournalCode'], $built['cFinancialYear'], $built['cConfiguration']);

		$this->assertTrue(\structure\ConfigurationLib::getConfigurationForDate($this->eStructure, 'hasVat', '2023-01-01'), 'la réponse vaut à l\'ouverture de 2023');
		$this->assertTrue(\structure\ConfigurationLib::getConfigurationForDate($this->eStructure, 'hasVat', '2023-12-31'), 'et jusqu\'à la fin de l\'exercice');
		$this->assertFalse(\structure\ConfigurationLib::getConfigurationForDate($this->eStructure, 'hasVat', '2024-01-01'), 'l\'historique de 2024 est inchangé');
		$this->assertEquals('2023-01-01', $this->getImportFinancialYear($eImport)['startDate'], 'l\'import part sur l\'exercice créé');

		\user\ConnectionLib::setOnline(new \user\User());

	}

	/**
	 * Un fichier de 2022 fait créer 2022 et 2023, l'année sans fichier : la question de TVA se pose
	 * pour chacun, et le bloc annonce les deux créations (planche M1, section 6, validée le 30/09/2026).
	 */
	public function testImportLotHasVatIntermediateYear(): void {

		$this->completeNeighbour();
		$eStructure = $this->startHasVatHistory();

		$this->deposit(lines: str_replace('2023', '2022', self::LINES));

		$lot = ImportLib::getLotContext($eStructure, []);

		$this->assertEquals(['2022-01-01', '2023-01-01'], array_keys($lot['created']), 'le lot crée 2022 et l\'année sans fichier');
		$this->assertEquals(['2022-01-01', '2023-01-01'], array_keys($lot['hasVat']), 'la question de TVA se pose aussi pour l\'année sans fichier');

		$cImport = ImportLib::getLot();
		$answers = $this->getAnswers() + [
			'financialYearStatus' => ['2022-01-01' => Import::CLOSED],
		];

		$fw = new \FailWatch();
		ImportLib::buildLot($eStructure, $cImport, $answers + [
			'hasVat' => ['2022-01-01' => '0'],
		]);

		$this->assertEquals(['hasVat[2023-01-01]'], $this->getWrappers($fw, 'Configuration::hasVat.required'), 'l\'année sans fichier est refusée sans réponse, sous sa propre question');

		$fw = new \FailWatch();
		$built = ImportLib::buildLot($eStructure, $cImport, $answers + [
			'hasVat' => ['2022-01-01' => '0', '2023-01-01' => '1'],
		]);

		$this->assertTrue($fw->ok(), 'toutes les réponses sont données : '.json_encode($fw->get()));

		ImportLib::importLot($cImport, $built['cJournalCode'], $built['cFinancialYear'], $built['cConfiguration']);

		$this->assertFalse(\structure\ConfigurationLib::getConfigurationForDate($this->eStructure, 'hasVat', '2022-06-01'), 'la réponse de 2022 est écrite');
		$this->assertTrue(\structure\ConfigurationLib::getConfigurationForDate($this->eStructure, 'hasVat', '2023-06-01'), 'celle de l\'année sans fichier aussi');
		$this->assertFalse(\structure\ConfigurationLib::getConfigurationForDate($this->eStructure, 'hasVat', '2024-01-01'), 'l\'historique de 2024 est inchangé');

		\user\ConnectionLib::setOnline(new \user\User());

	}

	/**
	 * Un fichier de l'année N+2 fait créer N+1 et N+2 après le dernier exercice N, et l'historique de la
	 * TVA ne commence qu'en N+2 : l'année sans fichier précède la première réponse, celle du fichier non.
	 * N se lit dans le décor, qui avance quand on lui ajoute un exercice.
	 * Un membre qui ne peut pas répondre à la question, et qui poste le lot sans passer par l'écran,
	 * est refusé sur l'année sans fichier comme il le serait sur une année à fichier.
	 */
	public function testImportLotHasVatIntermediateYearWithoutRight(): void {

		$yearEmpty = (int)substr(FinancialYearLib::getLastFinancialYear()['endDate'], 0, 4) + 1;
		$yearFile = $yearEmpty + 1;

		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', FALSE, $yearFile.'-01-01');

		if(
			FinancialYearLib::isHasVatMissing($this->eStructure, new FinancialYear(['startDate' => $yearEmpty.'-01-01'])) === FALSE or
			FinancialYearLib::isHasVatMissing($this->eStructure, new FinancialYear(['startDate' => $yearFile.'-01-01']))
		) {
			throw new \Exception('L\'historique de la TVA de la structure '.self::STRUCTURE.' ne commence plus en '.$yearFile.' : le cas n\'est plus éprouvé');
		}

		$this->deposit(lines: str_replace('2023', (string)$yearFile, self::LINES));

		$cImport = ImportLib::getLot();

		$this->assertEquals([$yearEmpty.'-01-01', $yearFile.'-01-01'], array_keys(ImportLib::getLotCreated($cImport)), 'le lot crée l\'année sans fichier et celle du fichier');

		\user\ConnectionLib::setOnline(new \user\User());

		$eStructure = $this->getStructure();
		$eStructure->conf()['structure'] = $eStructure;

		if(HasVatLib::isWritable($eStructure)) {
			throw new \Exception('Un utilisateur hors ligne peut répondre à la question de la TVA : le cas n\'est plus éprouvé');
		}

		$fw = new \FailWatch();
		$built = ImportLib::buildLot($eStructure, $cImport, $this->getAnswers());

		$this->assertTrue($fw->has('FinancialYear::hasVatMissing'), 'l\'année sans fichier, sans réponse de TVA, est refusée : '.json_encode($fw->get()));
		$this->assertEquals([], $built['cConfiguration']->getArrayCopy(), 'aucune réponse de TVA ne s\'écrit');

	}

	/**
	 * E9, à-nouveaux en double (planche M1, validée le 30/09/2026) : l'exercice 2023 a été ouvert
	 * par Ouvretaferme, le fichier du cabinet apporte les siens. « Remplacer » est proposé et choisi
	 * par défaut ; au traitement, les écritures en `n` disparaissent, celles du fichier les
	 * remplacent, la date d'ouverture reste (l'exercice est tenu) et les deux documents d'ouverture
	 * sont remis en attente de génération sur les nouveaux à-nouveaux.
	 */
	public function testOpeningReplace(): void {

		$eFinancialYear = $this->createWithCalculatedOpening();

		$eImport = $this->deposit(lines: array_merge(self::LINES_OPENING, self::LINES));

		$cImport = ImportLib::getLot();

		$this->assertTrue($cImport[$eImport['id']]['warningOpening'], 'le fichier porte des à-nouveaux sur un exercice qui a les siens');
		$this->assertTrue($cImport[$eImport['id']]['hasOpeningQuestion'], 'les à-nouveaux en place sont calculés par Ouvretaferme, la question se pose');

		$lot = ImportLib::getLotContext($this->getStructure(), []);

		$this->assertEquals(['2023-01-01' => Import::REPLACE], $lot['answers']['openingAction'], '« Remplacer » est proposé');

		$this->launch($cImport, ['openingAction' => ['2023-01-01' => Import::REPLACE]]);

		$this->assertEquals(Import::REPLACE, ImportLib::getById($eImport['id'])['openingAction'], 'la réponse est portée par l\'import');

		$this->assertTrue(ImportLib::treatImport(\structure\StructureLib::getById($this->eStructure['id']), ImportLib::getById($eImport['id'])), 'l\'import est traité');

		$eFinancialYearAfter = FinancialYearLib::getById($eFinancialYear['id']);

		$this->assertEquals(0, \journal\OperationLib::countOpeningCalculated($eFinancialYear), 'les à-nouveaux calculés sont retirés');
		$this->assertEquals(2, \journal\Operation::model()->whereFinancialYear($eFinancialYear)->whereIsOpening(TRUE)->count(), 'les deux lignes d\'à-nouveaux du fichier les remplacent');
		$this->assertEquals(6, \journal\Operation::model()->whereFinancialYear($eFinancialYear)->count(), 'toutes les lignes du fichier sont écrites');
		$this->assertTrue($eFinancialYearAfter['hasOpeningBalance'], 'l\'exercice garde son bilan d\'ouverture');
		$this->assertDiffer(NULL, $eFinancialYearAfter['openDate'], 'l\'exercice reste tenu : sa date d\'ouverture n\'est pas effacée');

		$cDocument = Document::model()
			->select(['type', 'generation'])
			->whereFinancialYear($eFinancialYear)
			->whereType('IN', [DocumentLib::OPENING, DocumentLib::OPENING_DETAILED])
			->sort('type')
			->getCollection();

		$this->assertEquals(
			[DocumentLib::OPENING => Document::WAITING, DocumentLib::OPENING_DETAILED => Document::WAITING],
			array_combine($cDocument->getColumn('type'), $cDocument->getColumn('generation')),
			'les documents d\'ouverture se régénèrent sur les nouveaux à-nouveaux'
		);

	}

	/**
	 * Un premier exercice ouvert dans Ouvretaferme n'a rien à reprendre : son ouverture pose
	 * hasOpeningBalance sans écrire une ligne. Le fichier du cabinet qui y arrive apporte alors les
	 * seuls à-nouveaux de l'exercice, et ils s'écrivent sans question (relevé le 26/10/2026 : emprunt,
	 * apport et banque écartés face à une ouverture vide).
	 */
	public function testOpeningFlagWithoutOperations(): void {

		$this->completeNeighbour();

		$eFinancialYear = FinancialYearLib::buildFromNeighbour($this->eStructure, $this->getNeighbour(), ['startDate' => '2023-01-01', 'endDate' => '2023-12-31']);
		FinancialYearLib::create($eFinancialYear);

		FinancialYearLib::saveHasOpeningBalance($eFinancialYear);
		FinancialYearLib::deleteCache($this->eStructure);

		$eImport = $this->deposit(lines: array_merge(self::LINES_OPENING, self::LINES));

		$cImport = ImportLib::getLot();

		$this->assertFalse($cImport[$eImport['id']]['warningOpening'], 'aucun à-nouveau en place : rien ne s\'oppose à ceux du fichier');
		$this->assertEquals(NULL, $cImport[$eImport['id']]['openingAction'],'les à-nouveaux du fichier ne sont pas écartés d\'office');

		$this->launch($cImport, []);

		$this->assertTrue(ImportLib::treatImport(\structure\StructureLib::getById($this->eStructure['id']), ImportLib::getById($eImport['id'])), 'l\'import est traité');

		$this->assertEquals(2, \journal\Operation::model()->whereFinancialYear($eFinancialYear)->whereIsOpening(TRUE)->count(), 'les deux lignes d\'à-nouveaux du fichier sont écrites');
		$this->assertEquals(6, \journal\Operation::model()->whereFinancialYear($eFinancialYear)->count(), 'toutes les lignes du fichier sont écrites');

	}

	/**
	 * Deux fichiers du même exercice déposés ensemble portent chacun les à-nouveaux (décidé
	 * le 01/10/2026) : le premier du lot remplace les à-nouveaux calculés, le second
	 * n'importe pas les siens, sans quoi le bilan d'ouverture serait compté deux fois. La file ne
	 * garantit pas l'ordre de traitement : le second est traité d'abord.
	 */
	public function testOpeningReplaceTwoFiles(): void {

		$eFinancialYear = $this->createWithCalculatedOpening();

		$eImportFirst = $this->deposit(lines: array_merge(self::LINES_OPENING, self::LINES));
		$eImportSecond = $this->deposit(lines: array_merge(self::LINES_OPENING, str_replace('zzImportLotAi', 'zzImportLotAi second', self::LINES)));

		$cImport = ImportLib::getLot();

		$this->assertTrue($cImport[$eImportFirst['id']]['hasOpeningQuestion'], 'la question porte sur le premier fichier de l\'exercice');
		$this->assertFalse($cImport[$eImportSecond['id']]['hasOpeningQuestion'], 'elle ne se pose pas une seconde fois pour le même exercice');
		$this->assertEquals(2, ImportLib::getLotContext($this->getStructure(), [])['openingFiles'], 'la question couvre les à-nouveaux des deux fichiers');

		$this->launch($cImport, ['openingAction' => ['2023-01-01' => Import::REPLACE]]);

		$this->assertEquals(Import::REPLACE, ImportLib::getById($eImportFirst['id'])['openingAction'], 'le premier fichier remplace les à-nouveaux');
		$this->assertEquals(Import::SKIP, ImportLib::getById($eImportSecond['id'])['openingAction'], 'le second n\'importe pas les siens');

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		$this->assertTrue(ImportLib::treatImport($eStructure, ImportLib::getById($eImportSecond['id'])), 'le second import est traité');
		$this->assertTrue(ImportLib::treatImport($eStructure, ImportLib::getById($eImportFirst['id'])), 'le premier import est traité');

		$this->assertEquals(0, \journal\OperationLib::countOpeningCalculated($eFinancialYear), 'les à-nouveaux calculés sont retirés');
		$this->assertEquals(2, \journal\Operation::model()->whereFinancialYear($eFinancialYear)->whereIsOpening(TRUE)->count(), 'seules les deux lignes d\'à-nouveaux du premier fichier sont écrites');
		$this->assertEquals(10, \journal\Operation::model()->whereFinancialYear($eFinancialYear)->count(), 'le second fichier n\'écrit que ses quatre lignes hors à-nouveaux');

	}

	/**
	 * « Ne pas les importer » : les lignes d'à-nouveaux du fichier sont écartées, le reste est écrit,
	 * et les à-nouveaux calculés restent en place.
	 */
	public function testOpeningSkip(): void {

		$eFinancialYear = $this->createWithCalculatedOpening();

		$eImport = $this->deposit(lines: array_merge(self::LINES_OPENING, self::LINES));

		$this->launch(ImportLib::getLot(), ['openingAction' => ['2023-01-01' => Import::SKIP]]);

		ImportLib::treatImport(\structure\StructureLib::getById($this->eStructure['id']), ImportLib::getById($eImport['id']));

		$this->assertEquals(Import::DONE, ImportLib::getById($eImport['id'])['status'], 'l\'import est traité');
		$this->assertEquals(2, \journal\OperationLib::countOpeningCalculated($eFinancialYear), 'les à-nouveaux calculés restent');
		$this->assertEquals(4, \journal\Operation::model()->whereFinancialYear($eFinancialYear)->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_FEC_IMPORT)->count(), 'seules les quatre lignes hors à-nouveaux sont écrites');

	}

	/**
	 * Une réponse vide se refuse sur le champ : l'import ne rejoindrait la file que pour y rester.
	 */
	public function testOpeningRefusedWithoutAnswer(): void {

		$this->createWithCalculatedOpening();

		$this->deposit(lines: array_merge(self::LINES_OPENING, self::LINES));

		$fw = new \FailWatch();
		ImportLib::buildLot($this->eStructure, ImportLib::getLot(), $this->getAnswersOpening() + [
			'financialYearStatus' => ['2023-01-01' => Import::OPEN],
			'openingAction' => ['2023-01-01' => ''],
		]);

		$this->assertTrue($fw->has('Import::openingAction.check'), 'la question des à-nouveaux attend sa réponse : '.json_encode($fw->get()));

	}

	/**
	 * Une écriture d'à-nouveaux déjà numérotée appartient à une suite validée : « Remplacer »
	 * n'est pas proposé, et un « Remplacer » posté à la main est ramené à « Ne pas les importer »,
	 * sinon la tâche lèverait à chaque reprise de la file.
	 */
	public function testOpeningNumberedNotReplaceable(): void {

		$eFinancialYear = $this->createWithCalculatedOpening('1');

		$this->assertFalse(\journal\OperationLib::isOpeningDeletable($eFinancialYear), 'une ligne numérotée garde les à-nouveaux');

		$eImport = $this->deposit(lines: array_merge(self::LINES_OPENING, self::LINES));

		$cImport = ImportLib::getLot();

		$this->assertTrue($cImport[$eImport['id']]['warningOpening'], 'les à-nouveaux restent en double');
		$this->assertFalse($cImport[$eImport['id']]['hasOpeningQuestion'], 'la question ne se pose pas');

		$this->launch($cImport, ['openingAction' => ['2023-01-01' => Import::REPLACE]]);

		$this->assertEquals(Import::SKIP, ImportLib::getById($eImport['id'])['openingAction'], 'le « Remplacer » posté n\'est pas lu');

	}

	/**
	 * Des à-nouveaux venus d'un import précédent ne se remplacent pas (décidé le 01/10/2026) : la
	 * question ne se pose pas et ceux du fichier ne sont pas importés.
	 */
	public function testOpeningImportedNotReplaceable(): void {

		$eFinancialYear = $this->createWithCalculatedOpening(letter: \journal\JournalSetting::HASH_LETTER_FEC_IMPORT);

		$eImport = $this->deposit(lines: array_merge(self::LINES_OPENING, self::LINES));

		$cImport = ImportLib::getLot();

		$this->assertTrue($cImport[$eImport['id']]['warningOpening'], 'les à-nouveaux sont en double');
		$this->assertFalse($cImport[$eImport['id']]['hasOpeningQuestion'], 'aucun à-nouveau calculé à remplacer');
		$lot = ImportLib::getLotContext($this->getStructure(), []);

		$this->assertEquals([], $lot['answers']['openingAction'], 'aucune question');
		$this->assertEquals(Import::SKIP, $lot['cImport'][$eImport['id']]['openingAction'], 'le lot retient « Ne pas les importer »');
		$this->assertEquals(4, $lot['cImport'][$eImport['id']]['linesWritten'], 'seules les quatre lignes hors à-nouveaux seront écrites');

		$this->launch($cImport, []);

		$this->assertEquals(Import::SKIP, ImportLib::getById($eImport['id'])['openingAction'], 'les à-nouveaux du fichier ne seront pas importés');

	}

	/**
	 * Le second fichier du même exercice en « Remplacer » ne trouve plus rien à retirer : la
	 * suppression ne lève pas.
	 */
	public function testDeleteOpeningTwice(): void {

		$eFinancialYear = $this->createWithCalculatedOpening();

		\journal\OperationLib::deleteOpening($eFinancialYear);
		\journal\OperationLib::deleteOpening($eFinancialYear);

		$this->assertEquals(0, \journal\OperationLib::countOpeningCalculated($eFinancialYear), 'les à-nouveaux calculés sont retirés une fois');

	}

	/**
	 * E10 : un écart d'amortissements prévient sans bloquer, le lancement vaut prise de connaissance.
	 */
	public function testResumeDoesNotBlock(): void {

		$this->completeNeighbour();

		$eImport = $this->deposit();

		// Sans ImportLib : l'écart naît de fiches d'immobilisations que le décor n'a pas, et c'est
		// le seul drapeau que le lancement lit.
		Import::model()->update($eImport, ['warningResume' => TRUE]);

		$this->launch(ImportLib::getLot(), [], $this->getAnswers());

		$eImportAfter = ImportLib::getById($eImport['id']);

		$this->assertEquals(Import::WAITING, $eImportAfter['status'], 'l\'import rejoint la file');
		$this->assertTrue($eImportAfter['warningResumeAction'], 'l\'écart est pris en connaissance au lancement');

	}

	/**
	 * E10 : le SIREN par lequel commence le nom du fichier, quand ce n'est pas celui de la structure.
	 */
	public function testSirenOther(): void {

		$eStructure = new \structure\Structure(['siret' => '81234567800012']);

		$this->assertEquals('987654321', ImportLib::getSirenOther($eStructure, '987654321FEC20251231.txt'), 'un autre SIREN se signale');
		$this->assertEquals(NULL, ImportLib::getSirenOther($eStructure, '812345678FEC20251231.txt'), 'le SIREN de la structure ne se signale pas');
		$this->assertEquals(NULL, ImportLib::getSirenOther($eStructure, 'FEC2025.txt'), 'un nom sans SIREN ne se signale pas');
		$this->assertEquals(NULL, ImportLib::getSirenOther(new \structure\Structure(['siret' => NULL]), '987654321FEC20251231.txt'), 'une structure sans SIRET n\'a rien à comparer');

	}

	/**
	 * Le dépôt range dans les règles de l'import les écritures déséquilibrées du fichier, comptées une
	 * fois, les premières détaillées ; un fichier équilibré n'en porte aucune.
	 */
	public function testReadControls(): void {

		$eImport = $this->deposit();

		$this->assertEquals(['count' => 0, 'items' => []], $eImport['rules']['controles']['desequilibrees'], 'le fichier du décor est équilibré');

		$eImport = $this->deposit(lines: self::LINES_UNBALANCED);

		$unbalanced = ImportLib::getById($eImport['id'])['rules']['controles']['desequilibrees'];

		$this->assertEquals(2, $unbalanced['count'], 'deux écritures déséquilibrées, relues en base');
		$this->assertEquals(3, ImportLib::getById($eImport['id'])['rules']['controles']['ecritures'], 'trois écritures, relues en base');
		$this->assertEquals(['credit' => 50.0, 'date' => '2023-12-31', 'debit' => 50.1, 'journal' => 'ZQ', 'number' => '2'], $this->sortKeys($unbalanced['items'][0]), 'l\'écriture 2 du journal ZQ');

	}

	/**
	 * Un fichier dont une ligne n'a pas de date d'écriture n'entre pas au dépôt : la file ne pourrait
	 * pas l'écrire, et la question des écritures déséquilibrées porterait sur une écriture sans date.
	 */
	public function testReadRefusesEmptyEcritureDate(): void {

		$lines = self::LINES_UNBALANCED;
		$lines[2] = str_replace('|2|20231231|', '|2||', $lines[2]);

		$problems = ImportLib::read($this->eStructure, new Import(), 'zzImportLotAi.txt', self::HEADER."\n".implode("\n", $lines));

		$this->assertEquals(['count' => 1, 'items' => [[4]]], $problems['content.dateEmpty'] ?? NULL, 'la ligne 4 du fichier est nommée');

	}

	/**
	 * Un fichier déposé avant que read() ne range ses contrôles les reçoit à la lecture du lot : sans
	 * eux, ses questions ne seraient pas posées.
	 */
	public function testLotControlsOfOlderImport(): void {

		$eImport = $this->deposit(lines: self::LINES_UNBALANCED);

		$rules = $eImport['rules'];
		unset($rules['controles']);

		// Sans ImportLib : l'état d'un import déposé avant le 22/11/2026, que le produit ne fabrique plus.
		Import::model()->update($eImport, ['rules' => $rules]);

		$controls = ImportLib::getLot()[$eImport['id']]['rules']['controles'];

		$this->assertEquals([2, 3], [$controls['desequilibrees']['count'], $controls['ecritures']], 'les écritures déséquilibrées et le nombre d\'écritures sont retrouvés');

		// Sans ImportLib : un fichier déposé entre le 22/11/2026 et le 23/11/2026, dont les contrôles ne
		// comptent pas encore les écritures.
		$rules['controles'] = ['desequilibrees' => ['count' => 2, 'items' => []]];
		Import::model()->update($eImport, ['rules' => $rules]);

		$this->assertEquals(3, ImportLib::getLot()[$eImport['id']]['rules']['controles']['ecritures'], 'le nombre d\'écritures est retrouvé');

		// Sans ImportLib : un fichier d'avant le refus d'une date d'écriture vide, que read() ne laisse plus entrer.
		$content = str_replace('|2|20231231|', '|2||', $eImport['content']);
		Import::model()->update($eImport, ['content' => $content]);

		$controls = ImportLib::getLot()[$eImport['id']]['rules']['controles'];

		$this->assertEquals([0, NULL], [$controls['desequilibrees']['count'], $controls['ecritures']], 'une date vide laisse des contrôles vides, sans lever');

	}

	/**
	 * Les chiffres de l'étape Déposer portent sur le lot entier. Le SIREN ne se dit vérifié que si le nom
	 * de chaque fichier commence par celui de la structure, et l'équilibre des écritures que si aucun
	 * fichier n'en a de déséquilibrée.
	 */
	public function testLotFigures(): void {

		$this->deposit(filename: $this->eStructure->siren().'FEC20231231.txt');

		$figures = ImportLib::getLotContext($this->eStructure, [])['figures'];

		$this->assertEquals(['2023'], array_map(fn(FinancialYear $eFinancialYear) => $eFinancialYear->getLabel(), $figures['financialYears']), 'l\'exercice que le fichier fera créer');
		$this->assertEquals([2, 4, TRUE, TRUE, TRUE], [$figures['entries'], $figures['lines'], $figures['isBalanced'], $figures['isEntriesBalanced'], $figures['isSirenChecked']], 'un fichier, deux écritures, quatre lignes, tous les contrôles passés');

		$this->deposit(lines: self::LINES_UNBALANCED);

		$figures = ImportLib::getLotContext($this->eStructure, [])['figures'];

		$this->assertEquals([5, 9, TRUE, FALSE, FALSE], [$figures['entries'], $figures['lines'], $figures['isBalanced'], $figures['isEntriesBalanced'], $figures['isSirenChecked']], 'deux fichiers, le second sans SIREN dans son nom et avec deux écritures déséquilibrées');
		$this->assertEquals(1, count($figures['financialYears']), 'les deux fichiers visent le même exercice');

	}

	/**
	 * Des montants à trois décimales dont les nets arrondis au centime s'équilibrent, contrairement aux
	 * totaux bruts : 10,004 et 10,004 au débit, 20,00 au crédit. Le fichier n'est pas refusé, treatImport()
	 * écrivant 10,00, 10,00 et 20,00, et le contrôle du total de l'étape Déposer passe. Les totaux arrondis
	 * de extractBalance() restent 20,01 et 20,00.
	 */
	public function testLotFiguresRoundedBalance(): void {

		$lines = [
			'ZR|ZZ LOT AI|1|20231231|60100000|ACHATS|||F7|20231231|zzImportLotAi arrondi|10,004|0,00||||||',
			'ZR|ZZ LOT AI|1|20231231|60100000|ACHATS|||F7|20231231|zzImportLotAi arrondi|10,004|0,00||||||',
			'ZR|ZZ LOT AI|1|20231231|51200000|BANQUE|||F7|20231231|zzImportLotAi arrondi|0,00|20,00||||||',
		];

		$this->deposit(lines: $lines);

		$this->assertTrue(ImportLib::getLotContext($this->eStructure, [])['figures']['isBalanced'], 'le contrôle du total passe');

		$total = ImportLib::extractBalance(self::HEADER."\n".implode("\n", $lines), '|')['total'];

		$this->assertEquals([20.01, 20.0, 0.0], [$total['debit'], $total['credit'], $total['net']], 'totaux bruts arrondis 20,01 et 20,00, net écrit nul');

	}

	/**
	 * Chaque fichier signalé attend son « oui » ; le parcours s'ouvre sur l'étape Fichiers tant qu'il
	 * manque (controlsAnswered), et la réponse ne vit que dans le formulaire.
	 */
	public function testLotAnswersControls(): void {

		$eImportUnbalanced = $this->deposit(lines: self::LINES_UNBALANCED);
		$eImportSiren = $this->deposit(lines: str_replace('|F2|', '|F3|', self::LINES), filename: self::FILENAME_SIREN);
		$eImport = $this->deposit(lines: str_replace('|F2|', '|F4|', self::LINES));

		$lot = ImportLib::getLotContext($this->getStructure(), []);

		$this->assertEquals([$eImportUnbalanced['id'] => NULL], $lot['answers']['unbalanced'], 'seul le fichier déséquilibré pose la question');
		$this->assertEquals([$eImportSiren['id'] => NULL], $lot['answers']['siren'], 'seul le fichier au SIREN autre pose la question');
		$this->assertEquals('987654321', $lot['cImport'][$eImportSiren['id']]['siren'], 'le SIREN du nom du fichier');
		$this->assertFalse($lot['answers']['controlsAnswered'], 'sans réponse, le parcours reste à l\'étape Fichiers');

		$lot = ImportLib::getLotContext($this->getStructure(), [
			'unbalanced' => [$eImportUnbalanced['id'] => '1'],
			'siren' => [$eImportSiren['id'] => '0'],
		]);

		$this->assertEquals([TRUE, FALSE], [$lot['answers']['unbalanced'][$eImportUnbalanced['id']], $lot['answers']['siren'][$eImportSiren['id']]], 'oui et non');
		$this->assertFalse($lot['answers']['controlsAnswered'], 'un « non » ne vaut pas réponse donnée');

		$lot = ImportLib::getLotContext($this->getStructure(), [
			'unbalanced' => [$eImportUnbalanced['id'] => '1'],
			'siren' => [$eImportSiren['id'] => '1', $eImport['id'] => '0'],
		]);

		$this->assertTrue($lot['answers']['controlsAnswered'], 'deux « oui », une réponse à un fichier sans question ignorée');

		$lot = ImportLib::getLotContext($this->getStructure(), [
			'unbalanced' => '1',
			'siren' => [$eImportSiren['id'] => ['1']],
		]);

		$this->assertEquals([NULL, NULL], [$lot['answers']['unbalanced'][$eImportUnbalanced['id']], $lot['answers']['siren'][$eImportSiren['id']]], 'une réponse d\'une autre forme vient d\'un POST forgé et se lit absente');

	}

	/**
	 * fec:doImport, et « Continuer » à l'étape Fichiers (fec:checkStep), refusent chaque fichier signalé
	 * sans son « oui », sur son champ ; un « non » posté se refuse aussi, le geste de l'écran retirant le
	 * fichier avant.
	 */
	public function testBuildLotRefusesWithoutYes(): void {

		$eImportUnbalanced = $this->deposit(lines: self::LINES_UNBALANCED);
		$eImportSiren = $this->deposit(lines: str_replace('|F2|', '|F3|', self::LINES), filename: self::FILENAME_SIREN);

		$answers = $this->getAnswers() + ['financialYearStatus' => ['2023-01-01' => Import::OPEN]];

		foreach([[], ['0', '0'], ['1', '0'], ['0', '1']] as $values) {

			$input = ($values === []) ? $answers : $answers + [
				'unbalanced' => [$eImportUnbalanced['id'] => $values[0]],
				'siren' => [$eImportSiren['id'] => $values[1]],
			];

			$fw = new \FailWatch();
			ImportLib::buildLot($this->eStructure, ImportLib::getLot(), $input);

			$this->assertEquals(($values === [] or $values[0] === '0') ? ['unbalanced['.$eImportUnbalanced['id'].']'] : [], $this->getWrappers($fw, 'Import::unbalanced.check'), 'écritures déséquilibrées, réponses '.json_encode($values));
			$this->assertEquals(($values === [] or $values[1] === '0') ? ['siren['.$eImportSiren['id'].']'] : [], $this->getWrappers($fw, 'Import::siren.check'), 'SIREN autre, réponses '.json_encode($values));

			$fw = new \FailWatch();
			ImportLib::buildLotControls($this->eStructure, ImportLib::getLot(), $input);

			$this->assertEquals(count(array_filter($values, fn($value) => $value === '0')) + ($values === [] ? 2 : 0), count($fw->get()), 'l\'étape Fichiers refuse les mêmes, et rien d\'autre, réponses '.json_encode($values));

		}

		$fw = new \FailWatch();
		ImportLib::buildLot($this->eStructure, ImportLib::getLot(), $answers + [
			'unbalanced' => [$eImportUnbalanced['id'] => '1'],
			'siren' => [$eImportSiren['id'] => '1'],
		]);

		$this->assertTrue($fw->ok(), 'les deux « oui » donnés : '.json_encode($fw->get()));

	}

	/**
	 * Deux onglets envoient « Importer » sur le même lot : chacun l'a lu par getLot() avant que l'autre
	 * n'écrive. Le premier lance le lot, le second trouve ses fichiers partis et lève Import::lot.changed
	 * sans rien créer. Le verrou lui-même (le second envoi attend la transaction du premier) ne se joue
	 * pas dans un seul processus : le test pose l'état qu'il trouve en entrant.
	 */
	public function testImportLotTwoTabs(): void {

		$this->completeNeighbour();

		$eImport = $this->deposit();

		$input = $this->getAnswers() + ['financialYearStatus' => ['2023-01-01' => Import::OPEN]];

		$cImportFirst = ImportLib::getLot();
		$builtFirst = ImportLib::buildLot($this->eStructure, $cImportFirst, $input);

		$cImportSecond = ImportLib::getLot();
		$builtSecond = ImportLib::buildLot($this->eStructure, $cImportSecond, $input);

		ImportLib::importLot($cImportFirst, $builtFirst['cJournalCode'], $builtFirst['cFinancialYear']);

		$this->assertEquals(Import::WAITING, ImportLib::getById($eImport['id'])['status'], 'le premier onglet lance le lot');

		$this->assertEquals('financialYear\Import::lot.changed', $this->catchFail(fn() => ImportLib::importLot($cImportSecond, $builtSecond['cJournalCode'], $builtSecond['cFinancialYear'])), 'le second onglet est refusé');

		$this->assertEquals(1, FinancialYear::model()->whereStartDate('2023-01-01')->count(), 'l\'exercice 2023 n\'est créé qu\'une fois');
		$this->assertEquals(1, \journal\JournalCode::model()->whereCode('ZQ')->count(), 'le journal du cabinet n\'est créé qu\'une fois');

	}

	/**
	 * Un fichier du lot est parti à l'import depuis l'autre onglet, un second est resté en attente de
	 * réponse : le lot entier est refusé, et le fichier resté n'est pas touché.
	 */
	public function testImportLotPartlyChanged(): void {

		$this->completeNeighbour();

		$eImport1 = $this->deposit();
		$eImport2 = $this->deposit(lines: str_replace('|F2|', '|F3|', self::LINES));

		$cImport = ImportLib::getLot();
		$built = ImportLib::buildLot($this->eStructure, $cImport, $this->getAnswers() + ['financialYearStatus' => ['2023-01-01' => Import::OPEN]]);

		// Sans ImportLib : l'état que laisse l'autre onglet, dont importLot() a passé ce fichier en attente
		Import::model()->update($eImport1, ['status' => Import::WAITING]);

		$this->assertEquals('financialYear\Import::lot.changed', $this->catchFail(fn() => ImportLib::importLot($cImport, $built['cJournalCode'], $built['cFinancialYear'])), 'le lot a changé');

		$eImport2After = ImportLib::getById($eImport2['id']);

		$this->assertEquals(Import::FEEDBACK_REQUESTED, $eImport2After['status'], 'le fichier resté attend toujours ses réponses');
		$this->assertTrue($eImport2After['financialYear']->empty(), 'il n\'est rattaché à aucun exercice');
		$this->assertEquals(0, FinancialYear::model()->whereStartDate('2023-01-01')->count(), 'aucun exercice créé');
		$this->assertEquals(0, \journal\JournalCode::model()->whereCode('ZQ')->count(), 'aucun journal créé');

	}

	/**
	 * Une colonne JSON de MySQL range les clés d'un objet par longueur : une écriture relue des règles
	 * n'a plus l'ordre dans lequel read() l'a écrite.
	 */
	private function sortKeys(array $values): array {

		ksort($values);

		return $values;

	}

	/**
	 * Le nom de la FailAction levée par le geste, NULL s'il n'en lève aucune.
	 */
	private function catchFail(\Closure $gesture): ?string {

		try {
			$gesture();
		} catch(\FailAction $action) {
			return new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
		}

		return NULL;

	}

	/**
	 * L'exercice 2023 créé dans la transaction, ouvert avec deux lignes d'à-nouveaux dont le hash
	 * porte la lettre donnée : `n` pour une ouverture calculée par Ouvretaferme, `e` pour un import.
	 */
	private function createWithCalculatedOpening(?string $number = NULL, string $letter = \journal\JournalSetting::HASH_LETTER_RETAINED): FinancialYear {

		$this->completeNeighbour();

		$eFinancialYear = FinancialYearLib::buildFromNeighbour($this->eStructure, $this->getNeighbour(), ['startDate' => '2023-01-01', 'endDate' => '2023-12-31']);
		FinancialYearLib::create($eFinancialYear);

		$hash = \journal\OperationLib::generateHash($letter);

		foreach(['512' => \journal\Operation::DEBIT, '101' => \journal\Operation::CREDIT] as $class => $type) {

			$eAccount = \account\AccountLib::askByClass((string)$class);

			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN),
				'account' => $eAccount,
				'accountNumber' => $eAccount['class'],
				'accountLabel' => \account\AccountLabelLib::pad((string)$class),
				'date' => $eFinancialYear['startDate'],
				'documentDate' => $eFinancialYear['startDate'],
				'paymentDate' => NULL,
				'description' => 'zzImportLotAi à-nouveau',
				'document' => 'zzImportLotAi',
				'amount' => 200,
				'type' => $type,
				'hash' => $hash,
				'number' => $number,
				'isOpening' => TRUE,
			]);

			// Insertion directe : OperationLib::create() valide acceptWrite(), qui refuse les hash en
			// `n` et en `e`, ceux que seuls l'ouverture et l'import écrivent.
			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

		FinancialYearLib::saveHasOpeningBalance($eFinancialYear);
		FinancialYearLib::deleteCache($this->eStructure);

		return FinancialYearLib::getById($eFinancialYear['id']);

	}

	private function getAnswersOpening(): array {

		return [
			'journaux' => [
				ImportLib::getRuleKey('ZQ', 'ZZ LOT AI') => 'create',
				ImportLib::getRuleKey('AN', 'A NOUVEAUX') => 'create',
			],
			'comptes' => [ImportLib::getRuleKey('67900002', 'AUTRES CHARGES EXCEPT') => '67'],
		];

	}

	private function launch(\Collection $cImport, array $answers, ?array $answersRules = NULL): void {

		$answersRules ??= $this->getAnswersOpening();

		$fw = new \FailWatch();
		$built = ImportLib::buildLot($this->eStructure, $cImport, $answersRules + $answers + [
			'financialYearStatus' => ['2023-01-01' => Import::OPEN],
		]);

		$this->assertTrue($fw->ok(), 'toutes les réponses sont données : '.json_encode($fw->get()));

		ImportLib::importLot($cImport, $built['cJournalCode'], $built['cFinancialYear']);

	}

	private function getAdministrator(): \user\User {

		$eMember = \structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
			->where('m1.structure', $this->eStructure['id'])
			->where('m1.status', \structure\Member::IN)
			->sort(['m1.id' => SORT_ASC])
			->get();

		if($eMember->empty()) {
			throw new \Exception('Aucun administrateur en poste sur la structure '.self::STRUCTURE.' : personne ne peut répondre à la question de la TVA');
		}

		return $eMember['user'];

	}

	/**
	 * Le décor pose une réponse « non » au 01/01/2024 : l'historique qui commence au premier exercice
	 * est celui de 425 des 435 structures qui ont un exercice (copie de production du 30/09/2026).
	 * Répondre demande le droit de modifier la configuration, et la CLI n'a personne de connecté :
	 * un administrateur en poste l'est le temps du test.
	 */
	private function startHasVatHistory(): \structure\Structure {

		\user\ConnectionLib::setOnline($this->getAdministrator());

		// Le droit de répondre lit la structure entière, et Structure::conf() mémoïse la configuration
		// avec la structure du premier appel : celle du harnais, qui ne porte que son id.
		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		$eStructure->conf()['structure'] = $eStructure;

		if(HasVatLib::isWritable($eStructure) === FALSE) {
			throw new \Exception('La structure '.self::STRUCTURE.' ne peut plus répondre à la question de la TVA : le cas n\'est plus éprouvé');
		}

		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', FALSE, '2024-01-01');

		if(FinancialYearLib::isHasVatMissing($this->eStructure, new FinancialYear(['startDate' => '2023-01-01'])) === FALSE) {
			throw new \Exception('L\'historique de la TVA de la structure '.self::STRUCTURE.' couvre 2023 : le cas n\'est plus éprouvé');
		}

		return $eStructure;

	}

	/**
	 * La structure du harnais ne porte que son id, et le lot compare son SIREN au nom des fichiers.
	 */
	private function getStructure(): \structure\Structure {

		return \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

	}

	private function getImportFinancialYear(Import $eImport): FinancialYear {

		return Import::model()
			->select(['financialYear' => ['startDate']])
			->whereId($eImport['id'])
			->get()['financialYear'];

	}

	/**
	 * Le voisin est l'exercice 2024 de la structure de référence, clôturé par le décor, retrouvé par sa
	 * date de début : son identifiant change à chaque reconstruction du décor.
	 */
	private function getNeighbour(): FinancialYear {

		$eFinancialYearNeighbour = FinancialYear::model()
			->select(FinancialYear::getSelection())
			->whereStartDate(self::NEIGHBOUR_START)
			->get();

		if($eFinancialYearNeighbour->empty()) {
			throw new \Exception('L\'exercice '.self::NEIGHBOUR_START.' de la structure '.self::STRUCTURE.' est introuvable : le voisin du lot manque');
		}

		return $eFinancialYearNeighbour;

	}

	/**
	 * Le voisin devient un GAEC qui porte ses associés sans leur forme, le cas de 14 exercices de la
	 * copie de production du 30/09/2026, dans la transaction du test.
	 */
	private function getNeighbourIncomplete(): FinancialYear {

		$eFinancialYearNeighbour = $this->getNeighbour();

		// Sans build() ni FinancialYearLib : build() refuse justement ce cas (étape `gaec`), que le
		// test doit poser pour l'éprouver, et le voisin est un exercice clos.
		FinancialYear::model()->update($eFinancialYearNeighbour, [
			'legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC,
			'associates' => 2,
			'gaecFormat' => NULL,
		]);
		FinancialYearLib::deleteCache($this->eStructure);

		return $this->getNeighbour();

	}

	private function setNeighbourGaec(?string $gaecFormat, ?int $associates): void {

		// Sans build() ni FinancialYearLib : build() refuse les états incomplets que le test pose, et
		// le voisin est un exercice clos.
		FinancialYear::model()->update($this->getNeighbour(), [
			'legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC,
			'gaecFormat' => $gaecFormat,
			'associates' => $associates,
		]);
		FinancialYearLib::deleteCache($this->eStructure);

	}

	private function getWrappers(\FailWatch $fw, string $failName): array {

		$wrappers = [];

		foreach($fw->get() as [, $name, , $wrapper]) {
			if($name === $failName) {
				$wrappers[] = $wrapper;
			}
		}

		return $wrappers;

	}

	private function completeNeighbour(): void {

		// Sans build() ni FinancialYearLib : build() vérifierait l'enum et la règle GAEC, que TOTAL
		// satisfait, mais le voisin est un exercice clos. Le décor lui pose la forme qui lui manque,
		// pour que l'exercice créé la recopie.
		FinancialYear::model()->update($this->getNeighbourIncomplete(), ['gaecFormat' => FinancialYear::TOTAL]);
		FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Deux fichiers de 2023 lancés ensemble avec la même réponse « Après l'import ».
	 */
	private function launchSameFinancialYear(string $financialYearStatus): array {

		$this->completeNeighbour();

		$eImport1 = $this->deposit();
		$eImport2 = $this->deposit(lines: str_replace('|F2|', '|F3|', self::LINES));

		$cImport = ImportLib::getLot();

		$fw = new \FailWatch();
		$built = ImportLib::buildLot($this->eStructure, $cImport, $this->getAnswers() + [
			'financialYearStatus' => ['2023-01-01' => $financialYearStatus],
		]);

		$this->assertTrue($fw->ok(), 'toutes les réponses sont données : '.json_encode($fw->get()));

		ImportLib::importLot($cImport, $built['cJournalCode'], $built['cFinancialYear']);

		return [$eImport1, $eImport2, $this->getImportFinancialYear($eImport1)];

	}

	/**
	 * Le geste du bouton « Annuler » (fec.p.php, doCancel).
	 */
	private function cancel(Import $eImport): void {

		$eImport = ImportLib::getById($eImport['id']);
		$eImport['status'] = Import::CANCELLED;

		ImportLib::update($eImport, ['status']);

	}

	private function getAnswers(): array {

		return [
			'journaux' => [ImportLib::getRuleKey('ZQ', 'ZZ LOT AI') => 'create'],
			'comptes' => [ImportLib::getRuleKey('67900002', 'AUTRES CHARGES EXCEPT') => '67'],
		];

	}

	private function deposit(string $delimiter = '|', array $lines = self::LINES, string $filename = 'zzImportLotAi.txt'): Import {

		$eImport = new Import([
			'createdBy' => \user\User::model()
				->select(['id'])
				->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
				->get(),
		]);

		$content = str_replace('|', $delimiter, self::HEADER."\n".implode("\n", $lines));

		$problems = ImportLib::read($this->eStructure, $eImport, $filename, $content);

		$this->assertEquals([], $problems, 'le fichier du décor est lisible : '.json_encode($problems, JSON_UNESCAPED_UNICODE));

		ImportLib::create($eImport);

		return $eImport;

	}

}
?>
