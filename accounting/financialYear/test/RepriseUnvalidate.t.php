<?php
namespace financialYear;

/**
 * `importFec step=unvalidate` rend à la saisie les écritures qu'un FEC a déposées validées dans un exercice ouvert,
 * hors à-nouveaux, pour une structure qui tenait elle-même sa comptabilité ailleurs. Les à-nouveaux gardent leur
 * numéro, le journal de sécurité garde ce qui a été retiré, et OTF numérote ensuite à la suite des à-nouveaux. Une
 * écriture validée par OTF, un trou dans les numéros gardés, une ligne rattachée à une déclaration de TVA, une trace
 * de FEC sorti de OTF ou un exercice clos arrêtent tout sans rien écrire.
 *
 * L'exercice est posé en 2096, une année que le décor F1 ne porte pas : le test ne dépend pas des
 * exercices de la structure, et la transaction le retire.
 *
 * Lancement : dev/test package=financialYear file=RepriseUnvalidate
 */
class RepriseUnvalidateTest extends \account\AccountingTest {

	private FinancialYear $eFinancialYear;
	private Import $eImport;

	/**
	 * Exercice, import et écritures par le modèle et non par les Lib : build() refuserait un exercice ouvert à côté
	 * de celui du décor, et une écriture validée ne se crée que par un import ou une numérotation, que le test n'a
	 * pas à rejouer. Seuls comptent le hash, le numéro, la date de validation et le marquage d'à-nouveau des lignes.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->eFinancialYear = new FinancialYear([
			'startDate' => '2096-01-01',
			'endDate' => '2096-12-31',
			'status' => FinancialYear::OPEN,
			'accountingType' => FinancialYear::CASH,
			'taxSystem' => FinancialYear::MICRO_BA,
			'legalCategory' => 1000,
			'accountingMode' => FinancialYear::ACCOUNTING,
			'associates' => 1,
		]);

		FinancialYear::model()->insert($this->eFinancialYear);

		$this->eImport = new Import([
			'financialYear' => $this->eFinancialYear,
			'filename' => 'ExportFEC.txt',
			'status' => Import::DONE,
			'content' => 'contenu du fichier',
			'rules' => [],
			'createdAt' => '2096-12-02 00:00:00',
			'updatedAt' => '2096-12-02 00:00:00',
			'createdBy' => new \user\User(['id' => 1]),
		]);

		Import::model()->insert($this->eImport);

		// Le logiciel d'origine a numéroté chaque pièce et daté sa validation du jour de l'écriture : l'import le recopie
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT);
		$this->createOperation($hash, '2096-01-01', '512200', 300.0, 0.0, 1, '2096-01-01 00:00:00', TRUE);
		$this->createOperation($hash, '2096-01-01', '101000', 0.0, 300.0, 1, '2096-01-01 00:00:00', TRUE);

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT);
		$this->createOperation($hash, '2096-02-10', '606300', 40.0, 0.0, 2, '2096-02-10 00:00:00');
		$this->createOperation($hash, '2096-02-10', '512200', 0.0, 40.0, 2, '2096-02-10 00:00:00');

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT);
		$this->createOperation($hash, '2096-03-15', '512200', 90.0, 0.0, 3, '2096-03-15 00:00:00');
		$this->createOperation($hash, '2096-03-15', '701000', 0.0, 90.0, 3, '2096-03-15 00:00:00');

		// Une écriture saisie dans OTF après le transfert, pas encore validée
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		$this->createOperation($hash, '2096-12-05', '606300', 20.0, 0.0, NULL, NULL);
		$this->createOperation($hash, '2096-12-05', '512200', 0.0, 20.0, NULL, NULL);

	}

	private function createOperation(string $hash, string $date, string $account, float $debit, float $credit, ?int $number, ?string $validatedAt, bool $isOpening = FALSE): void {

		$eOperation = new \journal\Operation([
			'financialYear' => $this->eFinancialYear,
			'hash' => $hash,
			'number' => $number,
			'validatedAt' => $validatedAt,
			'isOpening' => $isOpening,
			'import' => \journal\OperationLib::isFecImportHash($hash) ? $this->eImport : new Import(),
			'accountLabel' => \account\AccountLabelLib::pad(trim($account, '0')),
			'date' => $date,
			'description' => 'Ligne du décor',
			'amount' => max($debit, $credit),
			'type' => $debit > 0 ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

	/** Le compte rendu de l'étape, ou le message du refus en dernière ligne. */
	private function unvalidate(bool $write): array {

		$lines = [];
		$out = function(string $line) use(&$lines) {
			$lines[] = $line;
		};

		try {
			RepriseLib::unvalidate($this->eStructure, ['year' => '2096'], $write, $out);
		} catch(\Exception $e) {
			$lines[] = 'REFUS '.$e->getMessage();
		}

		return $lines;

	}

	/** Le numéro de chaque ligne, par date et par sens, pour comparer d'un coup ce qui a bougé. */
	private function getNumbers(): array {

		$numbers = [];

		foreach(\journal\Operation::model()
			->select(['date', 'type', 'number', 'validatedAt'])
			->whereFinancialYear($this->eFinancialYear)
			->sort(['date' => SORT_ASC, 'type' => SORT_ASC])
			->getCollection() as $eOperation) {
			$numbers[$eOperation['date'].' '.$eOperation['type']] = [$eOperation['number'], $eOperation['validatedAt']];
		}

		ksort($numbers);

		return $numbers;

	}

	private function countLogs(): int {

		return \securing\Log::model()
			->whereEvent(\securing\LogSetting::EVENT_FINANCIAL_YEAR_IMPORT_UNVALIDATE)
			->where('JSON_EXTRACT(data, "$.financialYear.id") = '.(int)$this->eFinancialYear['id'])
			->count();

	}

	public function testDryRunWritesNothing(): void {

		$before = $this->getNumbers();

		$lines = $this->unvalidate(FALSE);

		$this->assertEquals('écritures à rendre à la saisie  4 lignes · 2 pièces · numéros 2 à 3 · validées du 2096-02-10 00:00:00 au 2096-03-15 00:00:00', $lines[2], implode(' | ', $lines));
		$this->assertEquals('DRY-RUN : relancer avec write=1 pour rendre ces 4 lignes à la saisie.', end($lines), implode(' | ', $lines));
		$this->assertEquals($before, $this->getNumbers());
		$this->assertEquals(0, $this->countLogs());

	}

	/**
	 * Un FEC dont les écritures portent un numéro sans date de validation (cas vu sur une reprise réelle) ne laisse pas
	 * la ligne annoncer une période vide : elle dit qu'aucune date n'a été posée.
	 */
	public function testSummaryWithoutValidationDate(): void {

		\journal\Operation::model()
			->whereFinancialYear($this->eFinancialYear)
			->whereNumber('!=', NULL)
			->update(['validatedAt' => NULL]);

		$lines = $this->unvalidate(FALSE);

		$this->assertEquals('écritures à rendre à la saisie  4 lignes · 2 pièces · numéros 2 à 3 · sans date de validation', $lines[2], implode(' | ', $lines));

	}

	/**
	 * Le retrait ne dépend ni de la tenue ni de l'assujettissement : il touche le numéro et la date de validation, que
	 * les deux tenues portent. Chaque régime repart des numéros du fichier, et OTF numérote ensuite à la suite des
	 * à-nouveaux, sans trou, la pièce saisie dans OTF comprise.
	 */
	public function testImportedLinesAreReturnedToEntry(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ' assujettie' : ' non assujettie');

			FinancialYear::model()->update($this->eFinancialYear, ['accountingMode' => $accountingMode]);
			// Sans build() : le même exercice passe par chaque régime, et le retrait ne lit pas l'assujettissement
			\structure\Configuration::model()
				->whereStructure($this->eStructure)
				->update(['hasVat' => $hasVat]);
			FinancialYearLib::deleteCache($this->eStructure);

			// Les numéros du fichier, que le régime précédent a retirés
			foreach(['2096-02-10' => 2, '2096-03-15' => 3] as $date => $number) {
				\journal\Operation::model()
					->whereFinancialYear($this->eFinancialYear)
					->whereDate($date)
					->update(['number' => $number, 'validatedAt' => $date.' 00:00:00']);
			}
			\journal\Operation::model()
				->whereFinancialYear($this->eFinancialYear)
				->whereDate('2096-12-05')
				->update(['number' => NULL, 'validatedAt' => NULL]);

			$logs = $this->countLogs();

			$lines = $this->unvalidate(TRUE);

			$this->assertEquals('4 lignes rendues à la saisie. OTF les numérotera à la suite du numéro 1.', end($lines), $label.' : '.implode(' | ', $lines));
			$this->assertEquals([
				'2096-01-01 credit' => [1, '2096-01-01 00:00:00'],
				'2096-01-01 debit' => [1, '2096-01-01 00:00:00'],
				'2096-02-10 credit' => [NULL, NULL],
				'2096-02-10 debit' => [NULL, NULL],
				'2096-03-15 credit' => [NULL, NULL],
				'2096-03-15 debit' => [NULL, NULL],
				'2096-12-05 credit' => [NULL, NULL],
				'2096-12-05 debit' => [NULL, NULL],
			], $this->getNumbers(), $label.' : les à-nouveaux gardent leur numéro, le reste n\'en porte plus');

			$eOperation = \journal\Operation::model()
				->select(\journal\Operation::getSelection())
				->whereFinancialYear($this->eFinancialYear)
				->whereDate('2096-02-10')
				->get();

			$this->assertEquals(NULL, $eOperation->getWriteRefusal(), $label.' : la ligne importée se modifie comme une saisie');

			$this->assertEquals($logs + 1, $this->countLogs(), $label);

			$data = \securing\Log::model()
				->select('data')
				->whereEvent(\securing\LogSetting::EVENT_FINANCIAL_YEAR_IMPORT_UNVALIDATE)
				->where('JSON_EXTRACT(data, "$.financialYear.id") = '.(int)$this->eFinancialYear['id'])
				->sort(['id' => SORT_DESC])
				->get()['data'];

			$this->assertEquals(4, $data['nOperation'], $label);
			$this->assertEquals(2, $data['nPiece'], $label);
			$this->assertEquals(2, $data['numberMin'], $label);
			$this->assertEquals(3, $data['numberMax'], $label);
			$this->assertEquals('2096-02-10 00:00:00', $data['validatedFrom'], $label);
			$this->assertEquals('2096-03-15 00:00:00', $data['validatedTo'], $label);
			// Le JSON de la base ne garde pas l'ordre des clés : chaque champ se compare seul
			$this->assertEquals(1, count($data['imports']), $label);
			$this->assertEquals($this->eImport['id'], $data['imports'][0]['id'], $label);
			$this->assertEquals('ExportFEC.txt', $data['imports'][0]['filename'], $label);
			$this->assertEquals(hash('sha256', 'contenu du fichier'), $data['imports'][0]['sha256'], $label.' : le journal porte l\'empreinte du fichier');

			// La numérotation de OTF repart après les à-nouveaux, dans l'ordre des dates
			\journal\OperationLib::setNumbers($this->eFinancialYear);

			$numbers = array_map(fn(array $number) => $number[0], $this->getNumbers());

			$this->assertEquals([
				'2096-01-01 credit' => 1,
				'2096-01-01 debit' => 1,
				'2096-02-10 credit' => 2,
				'2096-02-10 debit' => 2,
				'2096-03-15 credit' => 3,
				'2096-03-15 debit' => 3,
				'2096-12-05 credit' => 4,
				'2096-12-05 debit' => 4,
			], $numbers, $label.' : la suite reste continue');

		});

	}

	public function testSecondRunFindsNothing(): void {

		$this->unvalidate(TRUE);

		$lines = $this->unvalidate(TRUE);

		$this->assertEquals('Aucune écriture importée validée hors à-nouveaux : rien à faire.', end($lines), implode(' | ', $lines));
		$this->assertEquals(1, $this->countLogs());

	}

	/** Une écriture que OTF a validée reste intangible (PCG, art. 1031-3) : elle arrête tout. */
	public function testValidatedByOtfIsRefused(): void {

		\journal\Operation::model()
			->whereFinancialYear($this->eFinancialYear)
			->whereDate('2096-12-05')
			->update(['number' => 4, 'validatedAt' => '2096-12-06 10:00:00']);

		$this->assertRefused('validatedByOtf');

	}

	/** Des à-nouveaux numérotés au-delà des pièces retirées laisseraient un trou dans la suite que le FEC exporte. */
	public function testNumberGapIsRefused(): void {

		\journal\Operation::model()
			->whereFinancialYear($this->eFinancialYear)
			->whereIsOpening(TRUE)
			->update(['number' => 5]);

		$this->assertRefused('numberGap');

	}

	public function testVatAttachedIsRefused(): void {

		\journal\Operation::model()
			->whereFinancialYear($this->eFinancialYear)
			->whereDate('2096-02-10')
			->update(['vatDeclaration' => 999999]);

		$this->assertRefused('vatAttached');

	}

	public function testFecGeneratedByOtfIsRefused(): void {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_FEC_GENERATION, $this->eFinancialYear);

		$this->assertRefused('validatedLog');

	}

	public function testClosedYearIsRefused(): void {

		FinancialYear::model()->update($this->eFinancialYear, ['status' => FinancialYear::CLOSE, 'closeDate' => '2097-02-01']);

		$this->assertRefused('closed');

	}

	/**
	 * Une raison apparue entre la lecture et l'écriture se relit sous le verrou de l'exercice : la validation par OTF
	 * posée par le contrôle lui-même, juste avant qu'il réponde, ferme le retrait sans rien écrire.
	 */
	public function testRefusalIsReadUnderLock(): void {

		$before = $this->getNumbers();

		$ids = \journal\Operation::model()
			->whereFinancialYear($this->eFinancialYear)
			->whereIsOpening(FALSE)
			->whereNumber('!=', NULL)
			->getColumn('id');

		$refused = \journal\OperationLib::unvalidateImported($this->eFinancialYear, $ids, fn() => ['validatedByOtf' => 1], fn() => throw new \Exception('aucune trace sans retrait'));

		$this->assertEquals(['validatedByOtf' => 1], $refused);
		$this->assertEquals($before, $this->getNumbers());

	}

	private function assertRefused(string $code): void {

		$before = $this->getNumbers();

		$lines = $this->unvalidate(TRUE);

		$this->assertTrue(preg_match('/gardent leur validation \\(([a-zA-Z, ]+)\\)/', end($lines), $match) === 1, 'rendu : '.implode(' | ', $lines));
		$this->assertTrue(in_array($code, explode(', ', $match[1]), TRUE), $code.' manque, rendu : '.end($lines));
		$this->assertEquals($before, $this->getNumbers(), $code.' : rien n\'est écrit');
		$this->assertEquals(0, $this->countLogs());

	}

}
?>
