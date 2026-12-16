<?php
namespace financialYear;

/**
 * `importFec step=delete` supprime un exercice ouvert qu'une structure recommence : l'import FEC se retire
 * en levant le seul refus `numberedSince`, les écritures saisies dans OTF partent par les gestes du produit,
 * puis l'exercice vide se supprime. Une écriture que OTF a validée, ou une trace de validation par OTF,
 * arrête tout sans rien effacer.
 *
 * L'exercice est posé en 2096, une année que le décor F1 ne porte pas : le test ne dépend pas des
 * exercices de la structure, et la transaction le retire.
 *
 * Lancement : dev/test package=financialYear file=RepriseDelete
 */
class RepriseDeleteTest extends \account\AccountingTest {

	const HEADER = "JournalCode\tJournalLib\tEcritureNum\tEcritureDate\tCompteNum\tCompteLib\tCompAuxNum\tCompAuxLib\tPieceRef\tPieceDate\tEcritureLib\tDebit\tCredit\tEcritureLet\tDateLet\tValidDate\tMontantdevise\tIdevise";

	private FinancialYear $eFinancialYear;
	private Import $eImport;
	private string $dir;

	/**
	 * Exercice, import et écritures par le modèle et non par les Lib : build() refuserait un exercice
	 * ouvert à côté de celui du décor, et une écriture validée ne se crée que par un import ou une
	 * numérotation, que le test n'a pas à rejouer. Seuls comptent la fenêtre de dates de l'import, le
	 * hash et le numéro des lignes.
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
			'filename' => 'ExportFEC.txt',
			'status' => Import::DONE,
			'content' => $this->getContent(),
			'rules' => [],
			'createdAt' => '2000-01-01 00:00:00',
			'updatedAt' => '2099-12-31 00:00:00',
			'createdBy' => new \user\User(['id' => 1]),
		]);

		Import::model()->insert($this->eImport);

		// Le logiciel d'origine a numéroté et validé ses écritures : l'import les recopie telles quelles
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT);

		foreach($this->getLines() as [$date, $account, $debit, $credit]) {
			$this->createOperation($hash, $date, $account, $debit, $credit, 1, '2096-01-05 00:00:00');
		}

		// Une écriture saisie dans OTF, sans opération bancaire ni numéro
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		$this->createOperation($hash, '20960301', '6063', 20.0, 0.0, NULL, NULL);
		$this->createOperation($hash, '20960301', '512200', 0.0, 20.0, NULL, NULL);

		$this->dir = sys_get_temp_dir().'/reprise-delete-'.bin2hex(random_bytes(4));

	}

	public function tearDown(): void {

		foreach(glob($this->dir.'/*') ?: [] as $path) {
			unlink($path);
		}

		if(is_dir($this->dir)) {
			rmdir($this->dir);
		}

		parent::tearDown();

	}

	private function getLines(): array {

		return [
			['20960105', '512200', 100.0, 0.0],
			['20960105', '7010000', 0.0, 100.0],
		];

	}

	private function getContent(): string {

		$money = fn(float $value) => number_format($value, 2, ',', '');

		$lines = [self::HEADER];

		foreach($this->getLines() as [$date, $account, $debit, $credit]) {
			$lines[] = implode("\t", ['BQ', 'Banque', '1', $date, $account, 'Compte', '', '', '', $date, 'Ligne du décor', $money($debit), $money($credit), '', '', $date, '', '']);
		}

		return implode("\r\n", $lines)."\r\n";

	}

	private function createOperation(string $hash, string $date, string $account, float $debit, float $credit, ?int $number, ?string $validatedAt): void {

		$eOperation = new \journal\Operation([
			'financialYear' => $this->eFinancialYear,
			'hash' => $hash,
			'number' => $number,
			'validatedAt' => $validatedAt,
			'accountLabel' => \account\AccountLabelLib::pad(trim($account, '0')),
			'date' => substr($date, 0, 4).'-'.substr($date, 4, 2).'-'.substr($date, 6, 2),
			'description' => 'Ligne du décor',
			'amount' => max($debit, $credit),
			'type' => $debit > 0 ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

	/** Le compte rendu de l'étape, ou le message du refus en dernière ligne. */
	private function delete(bool $write): array {

		$lines = [];
		$out = function(string $line) use(&$lines) {
			$lines[] = $line;
		};

		try {
			RepriseLib::delete($this->eStructure, ['year' => '2096', 'dir' => $this->dir], $write, $out);
		} catch(\Exception $e) {
			$lines[] = 'REFUS '.$e->getMessage();
		}

		return $lines;

	}

	private function countOperations(): int {

		return \journal\Operation::model()
			->whereFinancialYear($this->eFinancialYear)
			->count();

	}

	private function existsFinancialYear(): bool {

		return FinancialYear::model()
			->whereId($this->eFinancialYear['id'])
			->exists();

	}

	public function testDryRunDeletesNothing(): void {

		$lines = $this->delete(FALSE);

		$this->assertEquals('DRY-RUN : relancer avec write=1 pour supprimer l\'exercice #'.$this->eFinancialYear['id'].'.', end($lines), implode(' | ', $lines));
		$this->assertTrue(in_array('  pièces validées       1 · numéros 1 à 1 · validées du 2096-01-05 00:00:00 au 2096-01-05 00:00:00', $lines, TRUE), 'la trace des écritures validées s\'imprime, rendu : '.implode(' | ', $lines));
		$this->assertEquals(4, $this->countOperations());
		$this->assertTrue($this->existsFinancialYear());
		$this->assertFalse(is_dir($this->dir), 'la simulation n\'écrit aucun fichier');

	}

	/**
	 * Un FEC dont les écritures portent un numéro sans date de validation ne laisse pas la trace annoncer une période
	 * vide : elle dit qu'aucune date n'a été posée.
	 */
	public function testTraceWithoutValidationDate(): void {

		\journal\Operation::model()
			->whereFinancialYear($this->eFinancialYear)
			->whereNumber('!=', NULL)
			->update(['validatedAt' => NULL]);

		$lines = $this->delete(FALSE);

		$this->assertTrue(in_array('  pièces validées       1 · numéros 1 à 1 · sans date de validation', $lines, TRUE), 'la trace sans date de validation, rendu : '.implode(' | ', $lines));

	}

	public function testYearIsDeletedWithItsValidatedImport(): void {

		// Le contenu tel que la base le garde, que le module de l'import normalise à l'écriture
		$content = Import::model()
			->select('content')
			->whereId($this->eImport['id'])
			->get()['content'];

		$lines = $this->delete(TRUE);

		$this->assertEquals('exercice #'.$this->eFinancialYear['id'].' supprimé.', end($lines), implode(' | ', $lines));
		$this->assertEquals(0, $this->countOperations());
		$this->assertFalse($this->existsFinancialYear());

		$path = $this->dir.'/import-'.$this->eImport['id'].'.txt';
		$this->assertEquals($content, file_get_contents($path), 'le fichier importé est gardé tel que la base le porte');

		$data = \securing\Log::model()
			->select('data')
			->whereEvent(\securing\LogSetting::EVENT_FINANCIAL_YEAR_IMPORT_WITHDRAW)
			->where('JSON_EXTRACT(data, "$.import.id") = '.(int)$this->eImport['id'])
			->get()['data'];

		$this->assertEquals(1, $data['numberedLifted']['nPiece']);
		$this->assertEquals(1, $data['numberedLifted']['numberMin']);
		$this->assertEquals('2096-01-05 00:00:00', $data['numberedLifted']['validatedFrom']);
		$this->assertEquals(hash('sha256', $content), $data['numberedLifted']['sha256'], 'le journal du retrait porte l\'empreinte du fichier gardé');

	}

	/**
	 * Une écriture validée par OTF est intangible (PCG, art. 1031-3) : elle arrête tout, comme une trace de
	 * verrouillage ou un FEC sorti de OTF sur l'exercice.
	 */
	public function testValidatedByOtfIsRefused(): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		$this->createOperation($hash, '20960401', '6063', 5.0, 0.0, 2, '2096-04-02 10:00:00');
		$this->createOperation($hash, '20960401', '512200', 0.0, 5.0, 2, '2096-04-02 10:00:00');

		$lines = $this->delete(TRUE);

		$this->assertTrue(str_contains(end($lines), 'ne peut pas être supprimé (validatedByOtf)'), 'rendu : '.end($lines));
		$this->assertEquals(6, $this->countOperations());
		$this->assertTrue($this->existsFinancialYear());

	}

	public function testFecGeneratedByOtfIsRefused(): void {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_FEC_GENERATION, $this->eFinancialYear);

		$lines = $this->delete(TRUE);

		$this->assertTrue(str_contains(end($lines), 'ne peut pas être supprimé (validatedLog)'), 'rendu : '.end($lines));
		$this->assertEquals(4, $this->countOperations());
		$this->assertTrue($this->existsFinancialYear());

	}

	/**
	 * Un import déposé clos pose la clôture sans que OTF ait clôturé : l'exercice se supprime comme un exercice
	 * ouvert, tant qu'il ne porte que les lignes du fichier. Le même exercice clos par OTF garde sa trace au journal,
	 * et se refuse.
	 */
	public function testYearClosedByItsImportIsDeleted(): void {

		FinancialYear::model()->update($this->eFinancialYear, ['status' => FinancialYear::CLOSE, 'closeDate' => '2097-02-01']);
		Import::model()->update($this->eImport, ['financialYearStatus' => Import::CLOSED]);

		$lines = $this->delete(TRUE);

		$this->assertTrue(str_contains(end($lines), 'ne peut pas être supprimé (closedOperations)'), 'la ligne saisie dans OTF ne se supprime pas sur un exercice clos, rendu : '.end($lines));
		$this->assertEquals(4, $this->countOperations());

		\journal\Operation::model()
			->whereFinancialYear($this->eFinancialYear)
			->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_WRITE)
			->delete();

		$lines = $this->delete(TRUE);

		$this->assertTrue(in_array('  clos par l\'import du fichier, sans clôture par OTF', $lines, TRUE), implode(' | ', $lines));
		$this->assertEquals('exercice #'.$this->eFinancialYear['id'].' supprimé.', end($lines), implode(' | ', $lines));
		$this->assertFalse($this->existsFinancialYear());

	}

	public function testYearClosedByOtfIsRefused(): void {

		FinancialYear::model()->update($this->eFinancialYear, ['status' => FinancialYear::CLOSE, 'closeDate' => '2097-02-01']);
		Import::model()->update($this->eImport, ['financialYearStatus' => Import::CLOSED]);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_CLOSE, $this->eFinancialYear);

		$lines = $this->delete(TRUE);

		$this->assertTrue(str_contains(end($lines), 'validatedLog)'), 'rendu : '.end($lines));
		$this->assertEquals(4, $this->countOperations());

	}

	public function testClosedYearIsRefused(): void {

		FinancialYear::model()->update($this->eFinancialYear, ['status' => FinancialYear::CLOSE, 'closeDate' => '2097-02-01']);

		$lines = $this->delete(TRUE);

		$this->assertTrue(str_contains(end($lines), 'ne peut pas être supprimé (closed)'), 'rendu : '.end($lines));
		$this->assertEquals(4, $this->countOperations());

	}

}
?>
