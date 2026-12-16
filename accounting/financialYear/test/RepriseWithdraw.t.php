<?php
namespace financialYear;

/**
 * `importFec step=withdraw` retire l'import terminé d'une structure que la reprise remplace, et
 * seulement quand le fichier de la reprise porte les mêmes lignes : chaque écart s'imprime et leur
 * nombre se recopie dans ecart=. Constat sur une structure, le 13/10/2026 : un export Cogilog importé par la
 * structure, six écritures pour 2 263 lignes, et douze lignes corrigées depuis dans Cogilog.
 *
 * L'exercice est posé en 2096, une année que le décor F1 ne porte pas : le test ne dépend pas des
 * exercices de la structure, et la transaction le retire.
 *
 * Lancement : dev/test package=financialYear file=RepriseWithdraw
 */
class RepriseWithdrawTest extends \account\AccountingTest {

	const HEADER = "JournalCode\tJournalLib\tEcritureNum\tEcritureDate\tCompteNum\tCompteLib\tCompAuxNum\tCompAuxLib\tPieceRef\tPieceDate\tEcritureLib\tDebit\tCredit\tEcritureLet\tDateLet\tValidDate\tMontantdevise\tIdevise";

	private FinancialYear $eFinancialYear;
	private Import $eImport;
	private array $paths = [];

	/**
	 * Exercice, import et écritures par le modèle et non par les Lib : build() refuserait un exercice
	 * ouvert à côté de celui du décor, et l'import n'a pas à être rejoué, seule compte la fenêtre de
	 * dates dans laquelle treatImport() écrit ses lignes.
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
			'filename' => 'ExportFECSimplifie.txt',
			'status' => Import::DONE,
			'content' => $this->getContent(100.0),
			'rules' => [],
			'createdAt' => '2000-01-01 00:00:00',
			'updatedAt' => '2099-12-31 00:00:00',
			'createdBy' => new \user\User(['id' => 1]),
		]);

		Import::model()->insert($this->eImport);

		// Cogilog numérote toutes ses écritures 0 : l'import fait du journal une seule écriture.
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT);

		foreach($this->getLines(100.0) as [$date, $account, $debit, $credit]) {
			$this->createOperation($hash, $date, $account, $debit, $credit);
		}

	}

	public function tearDown(): void {

		foreach($this->paths as $path) {
			unlink($path);
		}

		$this->paths = [];

		parent::tearDown();

	}

	/** Deux écritures de banque, la seconde de $amount. */
	private function getLines(float $amount): array {

		return [
			['20960105', '512200', 100.0, 0.0],
			['20960105', '7010000', 0.0, 100.0],
			['20960212', '512200', 0.0, $amount],
			['20960212', '6063', $amount, 0.0],
		];

	}

	private function getContent(float $amount): string {

		$money = fn(float $value) => number_format($value, 2, ',', '');

		$lines = [self::HEADER];

		foreach($this->getLines($amount) as [$date, $account, $debit, $credit]) {
			$lines[] = implode("\t", ['CM', 'Banque', '0', $date, $account, 'Compte', '', '', '', $date, 'Ligne du décor', $money($debit), $money($credit), '', '', '', '', '']);
		}

		return implode("\r\n", $lines)."\r\n";

	}

	private function createOperation(string $hash, string $date, string $account, float $debit, float $credit): void {

		$eOperation = new \journal\Operation([
			'financialYear' => $this->eFinancialYear,
			'hash' => $hash,
			'accountLabel' => \account\AccountLabelLib::pad(trim($account, '0')),
			'date' => substr($date, 0, 4).'-'.substr($date, 4, 2).'-'.substr($date, 6, 2),
			'description' => 'Ligne du décor',
			'amount' => max($debit, $credit),
			'type' => $debit > 0 ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

	private function writeFile(float $amount): string {

		$path = tempnam(sys_get_temp_dir(), 'withdraw');
		file_put_contents($path, $this->getContent($amount));

		$this->paths[] = $path;

		return $path;

	}

	/** Le compte rendu de l'étape, ou le message du refus en dernière ligne. */
	private function withdraw(array $arguments, bool $write): array {

		$lines = [];
		$out = function(string $line) use(&$lines) {
			$lines[] = $line;
		};

		try {
			RepriseLib::withdraw($this->eStructure, $arguments + ['import' => $this->eImport['id']], $write, $out);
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

	private function getStatus(): string {

		return Import::model()
			->select(['status'])
			->whereId($this->eImport['id'])
			->get()['status'];

	}

	public function testSameLinesAreWithdrawn(): void {

		$path = $this->writeFile(100.0);

		$lines = $this->withdraw(['fec' => $path], FALSE);

		$this->assertTrue(in_array('  écarts                0', $lines, TRUE), 'aucun écart, rendu : '.implode(' | ', $lines));
		$this->assertTrue(in_array('  groupes à retirer     1', $lines, TRUE), 'un journal, un groupe, rendu : '.implode(' | ', $lines));
		$this->assertEquals(4, $this->countOperations(), 'la simulation ne retire rien');

		$lines = $this->withdraw(['fec' => $path, 'ecart' => '0'], TRUE);

		$this->assertEquals('4 écritures retirées, import #'.$this->eImport['id'].' retiré.', end($lines));
		$this->assertEquals(0, $this->countOperations());
		$this->assertEquals(Import::WITHDRAWN, $this->getStatus());

	}

	public function testDifferencesMustBeCounted(): void {

		$path = $this->writeFile(120.0);

		$lines = $this->withdraw(['fec' => $path], TRUE);

		$this->assertTrue(in_array('  import seul   2096-02-12  60630000  100.00', $lines, TRUE), 'la ligne de l\'import s\'imprime, rendu : '.implode(' | ', $lines));
		$this->assertTrue(in_array('  fichier seul  2096-02-12  60630000  120.00', $lines, TRUE), 'la ligne du fichier s\'imprime, rendu : '.implode(' | ', $lines));
		$this->assertTrue(in_array('  écarts                4', $lines, TRUE), 'quatre lignes diffèrent, rendu : '.implode(' | ', $lines));
		$this->assertEquals('REFUS ecart=4 est attendu, après lecture de chaque écart ci-dessus : rien n\'est retiré.', end($lines));
		$this->assertEquals(4, $this->countOperations(), 'sans ecart=, rien n\'est retiré');

		$lines = $this->withdraw(['fec' => $path, 'ecart' => '3'], TRUE);

		$this->assertTrue(str_starts_with(end($lines), 'REFUS ecart=4'), 'un compte faux se refuse, rendu : '.end($lines));
		$this->assertEquals(4, $this->countOperations());

		$this->withdraw(['fec' => $path, 'ecart' => '4'], TRUE);

		$this->assertEquals(0, $this->countOperations(), 'le compte juste retire l\'import');
		$this->assertEquals(Import::WITHDRAWN, $this->getStatus());

	}

	public function testOperationsOutsideTheContentAreRefused(): void {

		// Une écriture d'import que le fichier ne porte pas : la fenêtre de dates la prendrait.
		$this->createOperation(\journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT), '20960301', '512200', 10.0, 0.0);

		$lines = $this->withdraw(['fec' => $this->writeFile(100.0), 'ecart' => '0'], TRUE);

		$this->assertEquals('REFUS Les écritures de l\'import #'.$this->eImport['id'].' ne sont pas, ligne pour ligne, celles de son fichier : rien n\'est retiré.', end($lines));
		$this->assertEquals(5, $this->countOperations());

	}

	/**
	 * L'enchaînement de ce constat : l'exercice micro-BA en trésorerie qu'un import de la structure figeait
	 * passe, une fois l'import retiré, au réel à l'IS et à l'engagement.
	 */
	public function testWithdrawnYearChangesItsTaxSystem(): void {

		FinancialYear::model()->update($this->eFinancialYear, [
			'taxSystem' => FinancialYear::MICRO_BA,
			'incomeTax' => NULL,
			'accountingType' => FinancialYear::CASH,
		]);

		$eMember = \structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
			->where('m1.structure', $this->eStructure['id'])
			->where('m1.status', \structure\Member::IN)
			->sort(['m1.id' => SORT_ASC])
			->get();

		$this->assertTrue($eMember->notEmpty(), 'un administrateur en poste signe le changement de tenue');

		$arguments = [
			'year' => '2096', 'user' => $eMember['user']['id'],
			'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE, 'incomeTax' => FinancialYear::IS,
			'accountingMode' => FinancialYear::ACCOUNTING, 'accountingType' => FinancialYear::ACCRUAL,
		];

		$lines = [];
		$out = function(string $line) use(&$lines) {
			$lines[] = $line;
		};

		$this->withdraw(['fec' => $this->writeFile(100.0), 'ecart' => '0'], TRUE);

		RepriseLib::type($this->eStructure, $arguments, TRUE, $out);

		$this->assertEquals('  devenu ba-reel-simplifie / is / accounting / accrual', end($lines));

	}

	/**
	 * Le script prend les refus du bouton de la page « Finir la reprise » (ImportLib::getWithdrawRefusals()) : un
	 * exercice clos, et un exercice clos dans OTF puis rouvert, qui garde sa date de clôture.
	 */
	public function testClosedYearIsRefused(): void {

		foreach([
			'clos' => ['status' => FinancialYear::CLOSE, 'closeDate' => '2097-02-01'],
			'rouvert' => ['status' => FinancialYear::OPEN, 'closeDate' => '2097-02-01'],
		] as $case => $values) {

			FinancialYear::model()->update($this->eFinancialYear, $values);

			$lines = $this->withdraw(['fec' => $this->writeFile(100.0), 'ecart' => '0'], TRUE);

			$this->assertTrue(str_contains(end($lines), 'ne peut pas être retiré (closed)'), $case.', l\'exercice ne perd pas ses écritures, rendu : '.end($lines));
			$this->assertEquals(4, $this->countOperations(), $case);

		}

	}

}
?>
