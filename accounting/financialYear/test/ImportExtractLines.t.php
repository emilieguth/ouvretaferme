<?php
namespace financialYear;

/**
 * Les lignes d'un FEC par `ImportLib::extractLines()`, que lisent `isBalanced()`,
 * `extractANouveauAmortizationByClass()` et `asset\CabinetLib::readFec()`.
 *
 * Chaque ligne revient aux index de l'en-tête Debit/Credit, débit et crédit en nombres. Sur un FEC
 * Montant/Sens, ils se tirent du sens ; lus à position fixe, la colonne Sens passait pour un crédit nul
 * et tout comptait au débit.
 *
 * Aucun accès à la base : les FEC sont inventés.
 *
 * Lancement : dev/test package=financialYear file=ImportExtractLines
 */
class ImportExtractLinesTest extends \Test {

	const HEADER_DEBIT_CREDIT = 'JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit|EcritureLet|DateLet|ValidDate|Montantdevise|Idevise';
	const HEADER_MONTANT_SENS = 'JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Montant|Sens|EcritureLet|DateLet|ValidDate|Montantdevise|Idevise';

	private function extract(string $header, array $lines): array {
		return iterator_to_array(ImportLib::extractLines($header."\n".implode("\n", $lines)."\n", '|'), FALSE);
	}

	private function getAmounts(array $cols): array {
		return [$cols[\preaccounting\FecLib::FEC_COLUMN_DEBIT], $cols[\preaccounting\FecLib::FEC_COLUMN_CREDIT]];
	}

	public function testDebitCreditIsReadAsWritten(): void {

		$lines = $this->extract(self::HEADER_DEBIT_CREDIT, [
			'HA|Achats|2|20250314|21540000|Outil|||P2|20250314|Outil|2500,00|0,00|||20250314||',
			'',
			'HA|Achats|2|20250314|40400000|Fournisseur|||P2|20250314|Outil|0,00|2500,00|||20250314||',
		]);

		$this->assertEquals(2, count($lines), 'l\'en-tête et la ligne vide écartés');
		$this->assertEquals([
			\preaccounting\FecLib::FEC_COLUMN_JOURNAL_CODE => 'HA',
			\preaccounting\FecLib::FEC_COLUMN_JOURNAL_TEXT => 'Achats',
			\preaccounting\FecLib::FEC_COLUMN_NUMBER => '2',
			\preaccounting\FecLib::FEC_COLUMN_DATE => '20250314',
			\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL => '21540000',
			\preaccounting\FecLib::FEC_COLUMN_DESCRIPTION => 'Outil',
			\preaccounting\FecLib::FEC_COLUMN_DEBIT => 2500.0,
			\preaccounting\FecLib::FEC_COLUMN_CREDIT => 0.0,
		], $lines[0]);
		$this->assertEquals([0.0, 2500.0], $this->getAmounts($lines[1]));

	}

	/**
	 * Le sens s'écrit D et C, ou +1 et -1, et un montant peut porter son signe à droite (A. 47 A-1 du
	 * LPF, XII 2°).
	 */
	public function testMontantSensReadsCreditFromItsSense(): void {

		$lines = $this->extract(self::HEADER_MONTANT_SENS, [
			'HA|Achats|2|20250314|21540000|Outil|||P2|20250314|Outil|2500,00|D|||20250314||',
			'HA|Achats|2|20250314|40400000|Fournisseur|||P2|20250314|Outil|2500,00|C|||20250314||',
			'OD|OD|3|20250315|21540000|Outil|||P3|20250315|Outil|100,00|+1|||20250315||',
			'OD|OD|3|20250315|40400000|Fournisseur|||P3|20250315|Outil|100,00|-1|||20250315||',
			'OD|OD|4|20250316|21540000|Avoir|||P4|20250316|Avoir|20,00-|D|||20250316||',
		]);

		$this->assertEquals([2500.0, 0.0], $this->getAmounts($lines[0]), 'D est un débit');
		$this->assertEquals([0.0, 2500.0], $this->getAmounts($lines[1]), 'C est un crédit');
		$this->assertEquals([100.0, 0.0], $this->getAmounts($lines[2]), '+1 est un débit');
		$this->assertEquals([0.0, 100.0], $this->getAmounts($lines[3]), '-1 est un crédit');
		$this->assertEquals([-20.0, 0.0], $this->getAmounts($lines[4]), '« 20,00- » se lit négatif');

	}

	/**
	 * Un compte à dix chiffres reste entier : ramené à huit caractères comme à l'import, il ne se
	 * rapprocherait plus de celui d'un tableau d'immobilisations.
	 */
	public function testAccountIsKeptAsWritten(): void {

		$lines = $this->extract(self::HEADER_DEBIT_CREDIT, [
			'HA|Achats|2|20250314|2154000012|Outil|||P2|20250314|Outil|2500,00|0,00|||20250314||',
		]);

		$this->assertEquals('2154000012', $lines[0][\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL]);

	}

	public function testMontantSensIsBalanced(): void {

		$content = self::HEADER_MONTANT_SENS."\n".
			'HA|Achats|2|20250314|21540000|Outil|||P2|20250314|Outil|2500,00|D|||20250314||'."\n".
			'HA|Achats|2|20250314|40400000|Fournisseur|||P2|20250314|Outil|2500,00|C|||20250314||'."\n";

		$this->assertTrue(ImportLib::isBalanced(new Import(['content' => $content])));
		$this->assertFalse(ImportLib::isBalanced(new Import(['content' => str_replace('2500,00|C', '2400,00|C', $content)])));

	}

}
