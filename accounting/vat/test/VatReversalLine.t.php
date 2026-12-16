<?php
namespace vat;

/**
 * La TVA antérieurement déduite à reverser, sur les trois formulaires et à la liquidation (chantier
 * cession-immo, lot L4, plan v3 du 13/10/2026).
 *
 * Le reversement s'écrit dans la pièce de sortie d'une immobilisation, 6352 au débit et 44552 au crédit,
 * rattachés à la fiche en sortie (`AssetLib::writeVatReversal()`). La ligne qui le déclare (0600 : ligne 15
 * de la CA3, ligne 14 du 3517-AGR, ligne 17 du 3517-S) ne lit que ces crédits-là : un 44552 saisi à la main
 * reste couvert par la saisie de la ligne, et le débit de la liquidation, rattaché à la déclaration, ne
 * l'annule pas. La ligne est un préremplissage, que la saisie remplace.
 *
 * Test auto-contenu : écrit sa pièce sur une date isolée, dans la transaction annulée de `AccountingTest`.
 *
 * Lancement : dev/test package=vat file=VatReversalLine
 */
class VatReversalLineTest extends \account\AccountingTest {

	const DATE = '2026-08-27'; // fenêtre isolée : aucune autre écriture ce jour-là
	const REVERSAL = 360.00;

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

	/** Le reversement d'une sortie, écrit par le socle à partir d'un montant donné. */
	private function writeReversal(float $amount): void {

		$eAsset = \asset\AssetFixtureTest::asset($this->financialYear(), ['description' => 'Bâtiment cédé']);
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ASSETS);

		\asset\AssetLib::writeVatReversal($eAsset, $this->financialYear(), $hash, self::DATE, $amount, simulate: FALSE);

	}

	private function search(): \Search {

		return new \Search(['minDate' => self::DATE, 'maxDate' => self::DATE, 'financialYear' => new \financialYear\FinancialYear()]);

	}

	/**
	 * Le formulaire applicable se lit sur l'exercice : les deux valeurs se posent sur une copie, que les
	 * appels reçoivent en deuxième argument.
	 */
	private function setVatSettings(string $vatSystem, string $vatFrequency): void {

		$eFinancialYear = clone $this->financialYear();
		$eFinancialYear['vatSystem'] = $vatSystem;
		$eFinancialYear['vatFrequency'] = $vatFrequency;

		$this->eStructure['eFinancialYear'] = $eFinancialYear;

	}

	public function testReversalIsReadFromItsDisposalCredits(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->writeReversal(self::REVERSAL);

		$this->assertEquals(self::REVERSAL, RawLib::vatReversal($this->search(), 2), 'le crédit du 44552 rattaché à la sortie');

	}

	/**
	 * Un 44552 saisi à la main entre en ligne de reversement comme les autres crédits du compte, et l'écran le
	 * liste pour que l'utilisateur en dise la nature (notice 3310-CA3-SD 2026, ligne 15).
	 */
	public function testManualCreditIsRead(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->financialYear();
		$hash = \journal\OperationLib::generateHash();

		foreach([['6352', \journal\Operation::DEBIT], [\account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS, \journal\Operation::CREDIT]] as [$class, $type]) {
			\journal\OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'date' => self::DATE,
				'description' => 'Reversement saisi à la main',
				'amount' => 50.0,
				'type' => $type,
				'hash' => $hash,
			]);
		}

		$this->assertEquals(50.0, RawLib::vatReversal($this->search(), 2), 'un 44552 sans sortie compte en ligne de reversement');

		$cOperationEntered = RawLib::getVatReversalEntered($this->search());

		$this->assertEquals(1, $cOperationEntered->count(), 'le crédit saisi à la main est listé');
		$this->assertEquals(50.0, (float)$cOperationEntered->first()['amount'], 'avec son montant');

	}

	/** Le crédit écrit par la sortie d'une immobilisation porte sa raison : l'écran ne le liste pas. */
	public function testDisposalCreditIsNotListed(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->writeReversal(self::REVERSAL);

		$this->assertEquals(0, RawLib::getVatReversalEntered($this->search())->count(), 'la sortie n\'est pas une saisie à la main');

	}

	public function testLineOnTheThreeForms(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->writeReversal(self::REVERSAL);

		foreach([
			'CA3' => [\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY, Declaration::CA3, '16-number'],
			'3517-S' => [\financialYear\FinancialYear::REEL_SIMPLIFIE, \financialYear\FinancialYear::ANNUALLY, Declaration::CA12, '19-number'],
			'3517-AGR' => [\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::ANNUALLY, Declaration::CA12A, '15-number'],
		] as $form => [$vatSystem, $vatFrequency, $cerfa, $grossField]) {

			$this->setVatSettings($vatSystem, $vatFrequency);

			if($this->assertDecorPresent(DeclarationLib::getCerfa($this->eStructure['eFinancialYear']) === $cerfa, 'le formulaire '.$form.' pour ce régime') === FALSE) {
				return;
			}

			$data = VatLib::getVatDataDeclaration($this->eStructure, $this->eStructure['eFinancialYear'], $this->search(), precision: 2);

			$this->assertEquals(self::REVERSAL, round($data['0600'] ?? 0, 2), $form.' : la ligne 0600 reprend le reversement');
			$this->assertEquals(self::REVERSAL, round($data[$grossField] ?? 0, 2), $form.' : et le total de TVA brute le compte une fois');

			$dataInput = VatLib::getVatDataDeclaration($this->eStructure, $this->eStructure['eFinancialYear'], $this->search(), precision: 2, input: ['0600' => '100']);

			$this->assertEquals(100.0, round($dataInput['0600'] ?? 0, 2), $form.' : la saisie remplace le préremplissage');
			$this->assertEquals(100.0, round($dataInput[$grossField] ?? 0, 2), $form.' : sans double compte');

		}

	}

	/**
	 * La liquidation solde le 44552 du montant calculé, et le 44571 de ce qui reste de la TVA brute : sans
	 * cela, le reversement serait débité au 44571, que rien n'a crédité de ce montant.
	 */
	public function testLiquidationSettlesTheReversalAccount(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->writeReversal(self::REVERSAL);

		$this->setVatSettings(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY);

		$eDeclaration = new Declaration([
			'from' => self::DATE,
			'to' => self::DATE,
			'cerfa' => Declaration::CA3,
			'refundEvent' => NULL,
			'cerfaYear' => 2026,
			'data' => [],
			'financialYear' => $this->eStructure['eFinancialYear'],
		]);

		$eDeclaration['data'] = VatLib::getVatDataDeclaration($this->eStructure, $this->eStructure['eFinancialYear'], $this->search(), precision: 2, eDeclaration: $eDeclaration);

		$cOperation = VatLib::generateOperationsFromDeclaration($this->eStructure, $eDeclaration)['cOperation'];

		$signed = function(string $account) use ($cOperation): float {
			$total = 0.0;
			foreach($cOperation as $eOperation) {
				if((string)$eOperation['accountNumber'] === $account) {
					$total += ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * $eOperation['amount'];
				}
			}
			return round($total, 2);
		};

		$this->assertEquals(self::REVERSAL, $signed(\account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS), '44552 soldé au débit');
		$this->assertEquals(0.0, $signed(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), '44571 : rien, aucune TVA collectée sur la période');
		$this->assertEquals(0.0, $signed(\account\AccountSetting::CHARGES_OTHER_CLASS), '658 : aucun écart');
		$this->assertEquals(0.0, $signed(\account\AccountSetting::PRODUCT_OTHER_CLASS), '758 : aucun écart');
		$this->assertEquals(0.0, VatLib::getOperationsBalance($cOperation), 'écriture de liquidation équilibrée');

	}

}
?>
