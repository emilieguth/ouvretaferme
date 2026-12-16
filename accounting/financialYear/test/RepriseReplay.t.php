<?php
namespace financialYear;

/**
 * `importFec step=replay` retire les écritures qu'un même import terminé a écrites une seconde fois,
 * et garde le premier passage. Constat sur une structure : avant que treatImport() refuse un import terminé
 * (da47545a5, 26/09/2026), son import de l'exercice 2025 a été écrit deux fois le 20/05/2026, à
 * 15:46 puis à 15:51, 858 lignes chaque fois, sur un exercice que l'import lui-même a clos.
 *
 * L'exercice est posé en 2096, une année que le décor F1 ne porte pas : le test ne dépend pas des
 * exercices de la structure, et la transaction le retire.
 *
 * Lancement : dev/test package=financialYear file=RepriseReplay
 */
class RepriseReplayTest extends \account\AccountingTest {

	const HEADER = "JournalCode\tJournalLib\tEcritureNum\tEcritureDate\tCompteNum\tCompteLib\tCompAuxNum\tCompAuxLib\tPieceRef\tPieceDate\tEcritureLib\tDebit\tCredit\tEcritureLet\tDateLet\tValidDate\tMontantdevise\tIdevise";

	const LINES = [
		['1', '20960105', '512200', 100.0, 0.0],
		['1', '20960105', '7010000', 0.0, 100.0],
		['2', '20960212', '512200', 0.0, 40.0],
		['2', '20960212', '6063', 40.0, 0.0],
	];

	private FinancialYear $eFinancialYear;
	private Import $eImport;

	/**
	 * Exercice, import et écritures par le modèle et non par les Lib : build() refuserait un exercice
	 * à côté de celui du décor, et c'est l'état laissé par l'ancien treatImport() qu'on pose ici, deux
	 * passages du même fichier sous des hash distincts, que le produit d'aujourd'hui ne produit plus.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->eFinancialYear = new FinancialYear([
			'startDate' => '2096-01-01',
			'endDate' => '2096-12-31',
			'status' => FinancialYear::OPEN,
			'accountingType' => FinancialYear::ACCRUAL,
			'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE,
			'legalCategory' => 1000,
			'accountingMode' => FinancialYear::ACCOUNTING,
			'associates' => 1,
		]);

		FinancialYear::model()->insert($this->eFinancialYear);

		$this->eImport = new Import([
			'financialYear' => $this->eFinancialYear,
			'financialYearStatus' => Import::OPEN,
			'filename' => '123456789FEC20961231.txt',
			'status' => Import::DONE,
			'content' => $this->getContent(),
			'rules' => [],
			'createdAt' => '2000-01-01 00:00:00',
			'updatedAt' => '2099-12-31 00:00:00',
			'createdBy' => new \user\User(['id' => 1]),
		]);

		Import::model()->insert($this->eImport);

	}

	private function getContent(): string {

		$money = fn(float $value) => number_format($value, 2, ',', '');

		$lines = [self::HEADER];

		foreach(self::LINES as [$number, $date, $account, $debit, $credit]) {
			$lines[] = implode("\t", ['BQ', 'Banque', $number, $date, $account, 'Compte', '', '', '', $date, 'Ligne du décor', $money($debit), $money($credit), '', '', '', '', '']);
		}

		return implode("\r\n", $lines)."\r\n";

	}

	/**
	 * Un passage de treatImport() : toutes les lignes du fichier, un hash tiré par écriture.
	 * $amount remplace le montant de la seconde écriture, pour un passage qui ne serait pas le fichier.
	 */
	private function writePassage(?float $amount = NULL): void {

		$hashes = [];

		foreach(self::LINES as [$number, $date, $account, $debit, $credit]) {

			$hashes[$number] ??= \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT);

			if($amount !== NULL and $number === '2') {
				[$debit, $credit] = [$debit > 0 ? $amount : 0.0, $credit > 0 ? $amount : 0.0];
			}

			$eOperation = new \journal\Operation([
				'financialYear' => $this->eFinancialYear,
				'hash' => $hashes[$number],
				'accountLabel' => \account\AccountLabelLib::pad(trim($account, '0')),
				'date' => substr($date, 0, 4).'-'.substr($date, 4, 2).'-'.substr($date, 6, 2),
				'description' => 'Ligne du décor',
				'amount' => max($debit, $credit),
				'type' => $debit > 0 ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

	}

	/** Le compte rendu de l'étape, ou le message du refus en dernière ligne. */
	private function replay(bool $write): array {

		$lines = [];
		$out = function(string $line) use(&$lines) {
			$lines[] = $line;
		};

		try {
			RepriseLib::replay($this->eStructure, ['import' => $this->eImport['id']], $write, $out);
		} catch(\Exception $e) {
			$lines[] = 'REFUS '.$e->getMessage();
		}

		return $lines;

	}

	private function getOperationIds(): array {

		return \journal\Operation::model()
			->select(['id'])
			->whereFinancialYear($this->eFinancialYear)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->getIds();

	}

	private function getStatus(): string {

		return Import::model()
			->select(['status'])
			->whereId($this->eImport['id'])
			->get()['status'];

	}

	public function testSecondPassageIsRemoved(): void {

		$this->writePassage();
		$idsKept = $this->getOperationIds();
		$this->writePassage();

		$lines = $this->replay(FALSE);

		$this->assertTrue(in_array('  passages              2', $lines, TRUE), 'deux passages, rendu : '.implode(' | ', $lines));
		$this->assertTrue(in_array('  écritures à retirer   4, passages 2 à 2', $lines, TRUE), 'le second passage, rendu : '.implode(' | ', $lines));
		$this->assertEquals(8, count($this->getOperationIds()), 'la simulation ne retire rien');

		$lines = $this->replay(TRUE);

		$this->assertEquals('4 écritures en double retirées, l\'import #'.$this->eImport['id'].' reste terminé.', end($lines));
		$this->assertEquals($idsKept, $this->getOperationIds(), 'le premier passage reste, et lui seul');
		$this->assertEquals(Import::DONE, $this->getStatus(), 'l\'import reste terminé');

		$lines = $this->replay(TRUE);

		$this->assertEquals('L\'import #'.$this->eImport['id'].' n\'a été écrit qu\'une fois : rien à retirer.', end($lines), 'relancée, l\'étape ne trouve plus rien');
		$this->assertEquals($idsKept, $this->getOperationIds());

	}

	public function testDifferentPassageIsRefused(): void {

		$this->writePassage();
		$this->writePassage(45.0);

		$lines = $this->replay(TRUE);

		$this->assertEquals('REFUS Le passage 2 de l\'import #'.$this->eImport['id'].' n\'est pas, ligne pour ligne, son fichier : rien n\'est retiré.', end($lines));
		$this->assertEquals(8, count($this->getOperationIds()));

	}

	public function testYearClosedByTheImport(): void {

		Import::model()->update($this->eImport, ['financialYearStatus' => Import::CLOSED]);
		FinancialYear::model()->update($this->eFinancialYear, ['status' => FinancialYear::CLOSE, 'closeDate' => '2097-01-15']);

		$this->writePassage();
		$this->writePassage();

		$lines = $this->replay(TRUE);

		$this->assertTrue(in_array('  exercice clos par l\'import, aucun à-nouveau écrit depuis sur les exercices suivants', $lines, TRUE), 'rendu : '.implode(' | ', $lines));
		$this->assertEquals(4, count($this->getOperationIds()), 'clos par l\'import, l\'exercice perd son double');

	}

	public function testYearClosedAfterTheImportIsRefused(): void {

		FinancialYear::model()->update($this->eFinancialYear, ['status' => FinancialYear::CLOSE, 'closeDate' => '2097-01-15']);

		$this->writePassage();
		$this->writePassage();

		$lines = $this->replay(TRUE);

		$this->assertTrue(str_contains(end($lines), 'a été clos après l\'import'), 'une clôture de la structure arrête ses comptes, rendu : '.end($lines));
		$this->assertEquals(8, count($this->getOperationIds()));

	}

	/**
	 * L'exercice suivant est posé comme l'exercice du décor, par le modèle, et son à-nouveau aussi :
	 * c'est l'existence de la ligne qui compte, pas ce que l'ouverture y aurait calculé.
	 */
	public function testOpeningComputedOnTheDoubleIsRefused(): void {

		Import::model()->update($this->eImport, ['financialYearStatus' => Import::CLOSED]);
		FinancialYear::model()->update($this->eFinancialYear, ['status' => FinancialYear::CLOSE, 'closeDate' => '2097-01-15']);

		$eFinancialYearNext = new FinancialYear([
			'startDate' => '2097-01-01',
			'endDate' => '2097-12-31',
			'status' => FinancialYear::OPEN,
			'accountingType' => FinancialYear::ACCRUAL,
			'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE,
			'legalCategory' => 1000,
			'accountingMode' => FinancialYear::ACCOUNTING,
			'associates' => 1,
		]);

		FinancialYear::model()->insert($eFinancialYearNext);

		$eOperationOpening = new \journal\Operation([
			'financialYear' => $eFinancialYearNext,
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_RETAINED),
			'accountLabel' => \account\AccountLabelLib::pad('5122'),
			'date' => '2097-01-01',
			'description' => 'À-nouveau du décor',
			'amount' => 120.0,
			'type' => \journal\Operation::DEBIT,
			'isOpening' => TRUE,
		]);

		$eOperationOpening['occurredAt'] ??= $eOperationOpening['date'];
		\journal\Operation::model()->insert($eOperationOpening);

		$this->writePassage();
		$this->writePassage();

		$lines = $this->replay(TRUE);

		$this->assertEquals('REFUS 1 écriture(s) d\'à-nouveau sur les exercices suivants ont été calculées sur le double : rien n\'est retiré, la question revient à la structure.', end($lines));
		$this->assertEquals(8, count($this->getOperationIds()));

	}

}
?>
