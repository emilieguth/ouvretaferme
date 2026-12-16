<?php
namespace financialYear;

/**
 * Le dépôt d'un FEC refuse un fichier dont les débits et les crédits diffèrent en total, ou dont les
 * à-nouveaux ne s'équilibrent pas (ImportLib::read()) : treatImport() écrit toutes les lignes du fichier,
 * ou toutes sauf ses à-nouveaux quand l'exercice a déjà les siens, et l'une comme l'autre doit
 * s'équilibrer. Le total se juge sur le net de chaque ligne arrondi au centime, celui que treatImport()
 * écrit ; les montants que le refus et la question du dépôt affichent restent les sommes brutes.
 *
 * Le dépôt est fermé au livre des recettes (fec.p.php), et read() ne lit ni l'assujettissement ni le
 * régime : les deux exercices éprouvés sont ceux de la structure de référence, à l'engagement, un exercice
 * ouvert (2026) et un exercice que l'import créerait (2023, la structure partant de 2024). read() n'écrit
 * rien, aucun import n'est créé.
 *
 * Lancement : dev/test package=financialYear file=ImportUnbalancedTotal
 */
class ImportUnbalancedTotalTest extends \account\AccountingTest {

	const HEADER = 'JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit|EcritureLet|DateLet|ValidDate|Montantdevise|Idevise';

	/**
	 * Deux écritures, dont la seconde porte 10,00 de plus au débit : le fichier n'est pas équilibré, et le
	 * refus donne les deux totaux bruts, l'écart, et l'écriture qui le fait.
	 */
	public function testTotalUnbalancedIsRefused(): void {

		$problems = $this->read([
			'ACH|Achats|1|20260310|60100000|Achats|||F1|20260310|zzUnbalancedTotalAi a|100,00|0,00',
			'ACH|Achats|1|20260310|40100000|Fournisseurs|||F1|20260310|zzUnbalancedTotalAi a|0,00|100,00',
			'ACH|Achats|2|20260311|60100000|Achats|||F2|20260311|zzUnbalancedTotalAi b|60,00|0,00',
			'ACH|Achats|2|20260311|40100000|Fournisseurs|||F2|20260311|zzUnbalancedTotalAi b|0,00|50,00',
		]);

		$this->assertEquals(['content.unbalanced'], array_keys($problems), 'le seul refus est celui du total');

		[$total, $entries, $count, $rounding] = $problems['content.unbalanced']['items'][0];

		$this->assertEquals(['credit' => 150.0, 'debit' => 160.0, 'net' => 10.0], $this->sortKeys($total), 'débits 160,00, crédits 150,00, écart 10,00');
		$this->assertEquals([['journal' => 'ACH', 'number' => '2', 'date' => '2026-03-11', 'debit' => 60.0, 'credit' => 50.0]], $entries, 'l\'écriture 2 fait l\'écart');
		$this->assertEquals(1, $count, 'une écriture déséquilibrée');
		$this->assertEquals(NULL, $rounding, 'l\'écart est la différence des deux totaux');

	}

	/**
	 * Un fichier équilibré en total dont les à-nouveaux ne le sont pas : écartés par Import::SKIP, ils
	 * laisseraient le reste déséquilibré du même écart. Le refus porte la date des à-nouveaux.
	 */
	public function testOpeningUnbalancedIsRefused(): void {

		$problems = $this->read([
			'AN|A nouveaux|0|20260101|51200000|Banque|||AN|20260101|zzUnbalancedTotalAi report|300,00|0,00',
			'AN|A nouveaux|0|20260101|10100000|Capital|||AN|20260101|zzUnbalancedTotalAi report|0,00|290,00',
			'OD|OD|1|20260105|60100000|Achats|||F1|20260105|zzUnbalancedTotalAi c|0,00|10,00',
		]);

		$this->assertEquals(['content.unbalancedOpening'], array_keys($problems), 'le total s\'équilibre, seuls les à-nouveaux sont refusés');
		$this->assertEquals([['debit' => 300.0, 'credit' => 290.0, 'net' => 10.0], '2026-01-01'], $problems['content.unbalancedOpening']['items'][0], 'à-nouveaux du 01/01/2026, écart 10,00');

	}

	/**
	 * Trois décimales : 0,005 et 0,005 au débit, 0,01 au crédit. Juste en montants bruts, le fichier écrit
	 * deux lignes de 0,01 au débit et une de 0,01 au crédit. Le refus le dit, et aucune écriture n'est
	 * nommée, aucune n'étant déséquilibrée en montants bruts. Avec 10,00 de plus au débit, l'arrondi
	 * ajoute un centime à l'écart ; avec deux débits de 10,004 contre 18,00 au crédit, il en retire 0,008 :
	 * dans les deux cas il change l'écart sans en être la seule cause.
	 */
	public function testThreeDecimalsAreRefused(): void {

		$lines = [
			'OD|OD|1|20260310|60100000|Achats|||F1|20260310|zzUnbalancedTotalAi d|0,005|0,00',
			'OD|OD|1|20260310|60100000|Achats|||F1|20260310|zzUnbalancedTotalAi d|0,005|0,00',
			'OD|OD|1|20260310|51200000|Banque|||F1|20260310|zzUnbalancedTotalAi d|0,00|0,01',
		];

		$problems = $this->read($lines);

		[$total, $entries, $count, $rounding] = $problems['content.unbalanced']['items'][0] ?? [[], [], NULL, NULL];

		$this->assertEquals(0.01, $total['net'] ?? NULL, 'l\'écart est celui des montants écrits');
		$this->assertEquals([[], 0, 'all'], [$entries, $count, $rounding], 'aucune écriture nommée, tout l\'écart vient de l\'arrondi');
		$this->assertFalse(ImportLib::isBalanced(new Import(['content' => self::getContent($lines)])), 'isBalanced() juge sur le même net');

		$problems = $this->read(array_merge($lines, [
			'OD|OD|2|20260311|60100000|Achats|||F2|20260311|zzUnbalancedTotalAi d|10,00|0,00',
		]));

		$this->assertEquals([10.01, 'some'], [$problems['content.unbalanced']['items'][0][0]['net'] ?? NULL, $problems['content.unbalanced']['items'][0][3] ?? NULL], 'l\'arrondi ajoute à l\'écart');

		$problems = $this->read([
			'OD|OD|3|20260312|60100000|Achats|||F3|20260312|zzUnbalancedTotalAi h|10,004|0,00',
			'OD|OD|3|20260312|60100000|Achats|||F3|20260312|zzUnbalancedTotalAi h|10,004|0,00',
			'OD|OD|3|20260312|51200000|Banque|||F3|20260312|zzUnbalancedTotalAi h|0,00|18,00',
		]);

		$this->assertEquals([2.0, 'some'], [$problems['content.unbalanced']['items'][0][0]['net'] ?? NULL, $problems['content.unbalanced']['items'][0][3] ?? NULL], 'l\'arrondi retire à l\'écart');

	}

	/**
	 * Un fichier de l'exercice 2023, que l'import créerait : ses à-nouveaux se lisent au premier jour de cet
	 * exercice, et une ligne du journal AN datée d'un autre jour n'en est pas un.
	 */
	public function testCreatedFinancialYearIsJudgedOnItsStart(): void {

		$problems = $this->read([
			'AN|A nouveaux|0|20230101|51200000|Banque|||AN|20230101|zzUnbalancedTotalAi report|300,00|0,00',
			'AN|A nouveaux|0|20230101|10100000|Capital|||AN|20230101|zzUnbalancedTotalAi report|0,00|250,00',
			'AN|A nouveaux|0|20230102|10100000|Capital|||AN|20230102|zzUnbalancedTotalAi report|0,00|50,00',
		]);

		$this->assertEquals(['content.unbalancedOpening'], array_keys($problems), 'l\'exercice 2023 est jugé sur ses à-nouveaux du 01/01');
		$this->assertEquals([['debit' => 300.0, 'credit' => 250.0, 'net' => 50.0], '2023-01-01'], $problems['content.unbalancedOpening']['items'][0], 'la ligne du 02/01 n\'est pas un à-nouveau');

	}

	/**
	 * Équilibré en total, un fichier passe même quand deux de ses écritures ne le sont pas : elles sont
	 * rangées pour la question du dépôt, avec leurs montants bruts, et le nombre d'écritures avec elles.
	 */
	public function testBalancedTotalPassesWithRawAmounts(): void {

		$eImport = new Import();

		$problems = $this->read([
			'ACH|Achats|1|20260310|60100000|Achats|||F1|20260310|zzUnbalancedTotalAi e|100,004|0,00',
			'ACH|Achats|1|20260310|40100000|Fournisseurs|||F1|20260310|zzUnbalancedTotalAi e|0,00|90,00',
			'OD|OD|2|20260311|60100000|Achats|||F2|20260311|zzUnbalancedTotalAi f|10,00|0,00',
			'OD|OD|2|20260311|51200000|Banque|||F2|20260311|zzUnbalancedTotalAi f|0,00|20,00',
			'OD|OD|3|20260312|60100000|Achats|||F3|20260312|zzUnbalancedTotalAi g|5,00|0,00',
			'OD|OD|3|20260312|51200000|Banque|||F3|20260312|zzUnbalancedTotalAi g|0,00|5,00',
		], $eImport);

		$this->assertEquals([], $problems, 'le fichier passe');
		$this->assertEquals(2, $eImport['rules']['controles']['desequilibrees']['count'], 'deux écritures déséquilibrées');
		$this->assertEquals(['credit' => 90.0, 'date' => '2026-03-10', 'debit' => 100.0, 'journal' => 'ACH', 'number' => '1'], $this->sortKeys($eImport['rules']['controles']['desequilibrees']['items'][0]), 'les montants bruts, au centime');
		$this->assertEquals(3, $eImport['rules']['controles']['ecritures'], 'trois écritures');

	}

	/**
	 * Un fichier au format Montant et Sens, que extractLines() ramène en débit et crédit. Déséquilibré, le
	 * refus donne ses totaux, un montant négatif gardant son signe dans la colonne de son sens ; équilibré, il passe, et ce que treatImport() écrit
	 * s'équilibre : extractBalance() et treatImport() lisent le fichier par deux chemins, et les deux
	 * tombent d'accord sur ce format.
	 */
	public function testMontantSens(): void {

		$header = str_replace('|Debit|Credit', '|Montant|Sens', self::HEADER);

		$unbalanced = $header."\n".implode("\n", array_map(fn(string $line) => $line.'|||||', [
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzUnbalancedTotalAi i|120,00|D',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|||F1|20260310|zzUnbalancedTotalAi i|100,00|C',
			'OD|OD|2|20260311|6010000|Achats|||F2|20260311|zzUnbalancedTotalAi j|-5,00|C',
			'OD|OD|2|20260311|5120000|Banque|||F2|20260311|zzUnbalancedTotalAi j|5,00|D',
		]));

		$problems = ImportLib::read($this->getStructure(), new Import(), 'zzUnbalancedTotalAi.txt', $unbalanced);

		$this->assertEquals(['content.unbalanced'], array_keys($problems), 'le fichier en Montant et Sens est refusé');
		// 120,00 D et 5,00 D au débit ; 100,00 C et -5,00 C au crédit, que extractLines() garde signé.
		$this->assertEquals(['credit' => 95.0, 'debit' => 125.0, 'net' => 30.0], $this->sortKeys($problems['content.unbalanced']['items'][0][0]), 'débits 125,00, crédits 95,00, écart 30,00');

		$balanced = $header."\n".implode("\n", array_map(fn(string $line) => $line.'|||||', [
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzUnbalancedTotalAi k|120,00|D',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|||F1|20260310|zzUnbalancedTotalAi k|120,00|C',
			'OD|OD|2|20260311|6010000|Achats|||F2|20260311|zzUnbalancedTotalAi k|-5,00|C',
			'OD|OD|2|20260311|5120000|Banque|||F2|20260311|zzUnbalancedTotalAi k|-5,00|D',
		]));

		$this->assertEquals([], ImportLib::read($this->getStructure(), new Import(), 'zzUnbalancedTotalAi.txt', $balanced), 'équilibré, il passe');

		// Sans ImportLib::create() : l'import se pose déjà lu, comme la file le reçoit (même forme que
		// ImportUnbalancedEntriesTest::testSameEntriesAsImport()).
		$eImport = new Import([
			'financialYear' => $this->financialYearByYear('2026'),
			'filename' => 'zzUnbalancedTotalAi.txt',
			'status' => Import::CREATED,
			'financialYearStatus' => NULL,
			'content' => $balanced,
			'rules' => [],
			'warningOpening' => FALSE,
			'warningResume' => FALSE,
			'createdBy' => new \user\User(['id' => 1]),
		]);

		Import::model()->insert($eImport);

		$this->assertTrue(ImportLib::treatImport(\structure\StructureLib::getById(self::STRUCTURE), ImportLib::getById($eImport['id'])), 'le fichier est écrit');

		$cOperation = \journal\Operation::model()
			->select(['type', 'amount'])
			->whereDescription('zzUnbalancedTotalAi k')
			->getCollection();

		$sum = 0.0;

		foreach($cOperation as $eOperation) {
			$sum += ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'];
		}

		$this->assertEquals([4, 0.0], [$cOperation->count(), round($sum, 2)], 'quatre lignes écrites, dont la somme est nulle');

	}

	private function read(array $lines, Import $eImport = new Import()): array {

		return ImportLib::read($this->getStructure(), $eImport, 'zzUnbalancedTotalAi.txt', self::getContent($lines));

	}

	/** Les cinq colonnes que la norme impose après Credit, vides. */
	private static function getContent(array $lines): string {

		return self::HEADER."\n".implode("\n", array_map(fn(string $line) => $line.'|||||', $lines));

	}

	private function getStructure(): \structure\Structure {

		return \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

	}

	private function sortKeys(array $values): array {

		ksort($values);

		return $values;

	}

}
?>
