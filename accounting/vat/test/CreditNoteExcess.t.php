<?php
namespace vat;

/**
 * Des avoirs qui dépassent les ventes d'un taux sur la période : la ligne du taux revient à zéro et sa taxe va en
 * déduction, ligne 21 de la CA3, 25 du 3517-S, 20 du 3517-AGR (`CerfaLib::carryCreditNotes()`). La liquidation solde
 * le 4457 tel qu'il est passé, au débit quand il est créditeur, au crédit quand il est débiteur, sans 658 ni 758.
 *
 * Test auto-contenu : écrit ses pièces sur une date isolée, dans la transaction annulée de `AccountingTest`.
 *
 * Lancement : dev/test package=vat file=CreditNoteExcess
 */
class CreditNoteExcessTest extends \account\AccountingTest {

	const DATE = '2026-08-27'; // fenêtre isolée : aucune autre écriture ce jour-là

	private bool $ready = FALSE;

	public function init(): void {

		parent::init();

		// Les déclarations lisent le pays, le régime et l'assujettissement : la structure entière.
		$this->eStructure = \structure\Structure::model()->select(\structure\Structure::getSelection())->whereId(static::STRUCTURE)->get();

		$this->ready = (
			$this->financialYear()->notEmpty() and
			\asset\AssetFixtureTest::getUserByStructure($this->eStructure)->notEmpty()
		);

	}

	public function setUp(): void {

		parent::setUp();

		if($this->ready) {
			// Les écritures portent leur auteur, l'utilisateur connecté, que la ligne de commande n'a pas.
			\user\ConnectionLib::setOnline(\asset\AssetFixtureTest::getUserByStructure($this->eStructure));
		}

	}

	private function requireDecor(): bool {

		return $this->assertDecorPresent($this->ready, 'un exercice 2026 et un membre sur la structure '.self::STRUCTURE.', que le décor (FixtureLib) pose');

	}

	private function financialYear(): \financialYear\FinancialYear {

		foreach(\financialYear\FinancialYearLib::getAll() as $e) {
			if(str_starts_with($e['startDate'], '2026')) {
				return $e;
			}
		}

		return new \financialYear\FinancialYear();

	}

	private function search(): \Search {

		return new \Search(['minDate' => self::DATE, 'maxDate' => self::DATE, 'financialYear' => new \financialYear\FinancialYear()]);

	}

	/** Le régime du formulaire, posé sur une copie de l'exercice que les appels reçoivent. */
	private function setVatSettings(string $accountingMode, string $cerfa): void {

		[$vatSystem, $vatFrequency] = match($cerfa) {
			Declaration::CA3 => [\financialYear\FinancialYear::REEL_NORMAL, \financialYear\FinancialYear::MONTHLY],
			Declaration::CA12 => [\financialYear\FinancialYear::REEL_SIMPLIFIE, \financialYear\FinancialYear::ANNUALLY],
			Declaration::CA12A => [\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::ANNUALLY],
		};

		$eFinancialYear = clone $this->financialYear();
		$eFinancialYear['accountingMode'] = $accountingMode;
		$eFinancialYear['vatSystem'] = $vatSystem;
		$eFinancialYear['vatFrequency'] = $vatFrequency;

		$this->eStructure['eFinancialYear'] = $eFinancialYear;

	}

	/** Une vente, ou un avoir quand la base est négative, et sa TVA collectée au taux. */
	private function writeSale(float $base, float $vatRate): void {

		$tax = round($base * $vatRate / 100, 2);

		$values = [
			'financialYear' => $this->financialYear()['id'],
			'date' => self::DATE,
			'description' => $base > 0 ? 'Vente' : 'Avoir',
			'hash' => \journal\OperationLib::generateHash(),
			'vatRule' => \journal\Operation::VAT_STD,
		];

		$eOperationSale = \journal\OperationLib::createFromValues($values + [
			'accountNumber' => '7011',
			'accountLabel' => \account\AccountLabelLib::pad('7011'),
			'amount' => abs($base),
			'type' => $base > 0 ? \journal\Operation::CREDIT : \journal\Operation::DEBIT,
			'vatRate' => $vatRate,
		]);

		\journal\OperationLib::createFromValues($values + [
			'accountNumber' => \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT,
			'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT),
			'amount' => abs($tax),
			'type' => $base > 0 ? \journal\Operation::CREDIT : \journal\Operation::DEBIT,
			'vatRate' => $vatRate,
			'operation' => $eOperationSale['id'],
		]);

		\journal\OperationLib::createFromValues($values + [
			'accountNumber' => '512',
			'accountLabel' => \account\AccountLabelLib::pad('512'),
			'amount' => abs(round($base + $tax, 2)),
			'type' => $base > 0 ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
			'vatRate' => 0.0,
		]);

	}

	private function liquidate(string $cerfa, int $cerfaYear): array {

		$eDeclaration = new Declaration([
			'from' => self::DATE,
			'to' => self::DATE,
			'cerfa' => $cerfa,
			'refundEvent' => NULL,
			'cerfaYear' => $cerfaYear,
			'data' => [],
			'financialYear' => $this->eStructure['eFinancialYear'],
		]);

		$eDeclaration['data'] = VatLib::getVatDataDeclaration($this->eStructure, $this->eStructure['eFinancialYear'], $this->search(), precision: 2, input: [], eDeclaration: $eDeclaration);

		return VatLib::generateOperationsFromDeclaration($this->eStructure, $eDeclaration);

	}

	/** Le solde signé de chaque compte de l'écriture, débit positif. */
	private function signed(\Collection $cOperation): array {

		$signed = [];

		foreach($cOperation as $eOperation) {
			$signed[$eOperation['accountNumber']] ??= 0.0;
			$signed[$eOperation['accountNumber']] += ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * $eOperation['amount'];
		}

		return array_map(fn(float $amount) => round($amount, 2), $signed);

	}

	/**
	 * Deux cas par formulaire. Un avoir de 300 € HT à 20 % et une vente de 1 000 € HT à 10 % : le 4457 reste
	 * créditeur de 40, débité de 40. L'avoir seul : le 4457 est débiteur de 60, crédité de 60, et le crédit de TVA
	 * débite le 44567.
	 */
	private function assertCarried(string $cerfa, int $cerfaYear, string $line, string $vatFrequencyLabel): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($cerfa, $cerfaYear, $line, $vatFrequencyLabel) {

			// Une structure non assujettie n'a pas de déclaration à liquider (vat.p.php) : seule la tenue se parcourt
			if($hasVat === FALSE) {
				return;
			}

			$label = $vatFrequencyLabel.' '.$accountingMode;

			$this->setVatSettings($accountingMode, $cerfa);

			$this->writeSale(-300.0, 20.0);
			$this->writeSale(1000.0, 10.0);

			$data = $this->liquidate($cerfa, $cerfaYear);
			$signed = $this->signed($data['cOperation']);

			$this->assertEquals(0.0, $data['cerfaCalculated']['0207'], $label.' : la ligne 20 % ramenée à zéro');
			$this->assertEquals(60.0, $data['cerfaCalculated']['0059'], $label.' : la taxe de l\'avoir en ligne '.$line);
			$this->assertEquals(40.0, $signed[\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT] ?? 0.0, $label.' : le 4457 créditeur soldé au débit');
			$this->assertEquals(-40.0, $signed[\account\AccountSetting::VAT_DEBIT_CLASS] ?? 0.0, $label.' : 40 à décaisser');
			$this->assertEquals(0.0, $signed[\account\AccountSetting::CHARGES_OTHER_CLASS] ?? 0.0, $label.' : aucun 658');
			$this->assertEquals(0.0, $signed[\account\AccountSetting::PRODUCT_OTHER_CLASS] ?? 0.0, $label.' : aucun 758');
			$this->assertEquals(0.0, VatLib::getOperationsBalance($data['cOperation']), $label.' : liquidation équilibrée');

			// Écriture de masse hors Lib : les pièces ne sortent qu'au rollback de la méthode, et le cas suivant doit repartir sans elles
			\journal\Operation::model()->whereDate(self::DATE)->delete();

			$this->writeSale(-300.0, 20.0);

			$data = $this->liquidate($cerfa, $cerfaYear);
			$signed = $this->signed($data['cOperation']);

			$this->assertEquals(60.0, $data['cerfaCalculated']['0059'], $label.', avoir seul : la taxe en ligne '.$line);
			$this->assertEquals(-60.0, $signed[\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT] ?? 0.0, $label.', avoir seul : le 4457 débiteur soldé au crédit');
			$this->assertEquals(60.0, $signed[\account\AccountSetting::VAT_CREDIT_CLASS] ?? 0.0, $label.', avoir seul : le crédit de TVA au 44567');
			$this->assertEquals(0.0, $signed[\account\AccountSetting::CHARGES_OTHER_CLASS] ?? 0.0, $label.', avoir seul : aucun 658');
			$this->assertEquals(0.0, $signed[\account\AccountSetting::PRODUCT_OTHER_CLASS] ?? 0.0, $label.', avoir seul : aucun 758');
			$this->assertEquals(0.0, VatLib::getOperationsBalance($data['cOperation']), $label.', avoir seul : liquidation équilibrée');

			\journal\Operation::model()->whereDate(self::DATE)->delete();

		});

	}

	public function testCa3Of2025(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->assertCarried(Declaration::CA3, 2025, '21', 'CA3 2025');

	}

	public function testCa3Of2026(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->assertCarried(Declaration::CA3, 2026, '21', 'CA3 2026');

	}

	public function testCa12(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->assertCarried(Declaration::CA12, 2025, '25', '3517-S');

	}

	public function testCa12a(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->assertCarried(Declaration::CA12A, 2025, '20', '3517-AGR');

	}

}
?>
