<?php
namespace asset;

/**
 * La lecture d'un FEC par `CabinetLib::readFec()`, que comparent au tableau d'immobilisations du
 * cabinet le contrôle « Immobilisations » d'une demande d'aide et le script `asset/configure/import`.
 *
 * Elle lisait chaque ligne à position fixe, colonnes 11 et 12 pour le débit et le crédit. Sur un FEC
 * Montant/Sens, la colonne 12 est le sens, lu comme un crédit nul : tout comptait au débit. Elle passe
 * désormais par `ImportLib::extractLines()`, et un même FEC écrit en Debit/Credit ou en Montant/Sens
 * doit rendre la même lecture.
 *
 * Les colonnes permutées ne peuvent pas atteindre le contrôle d'une demande d'aide, qui écarte tout
 * fichier que `ImportLib::checkFormat()` refuse, l'ordre des dix-huit premières colonnes compris. Le
 * script `asset/configure/import` lit sans ce contrôle : c'est pour lui que le cas est éprouvé.
 *
 * Aucun accès à la base : les FEC sont inventés.
 *
 * Lancement : dev/test package=asset file=CabinetReadFec
 */
class CabinetReadFecTest extends \Test {

	const HEADER = ['JournalCode', 'JournalLib', 'EcritureNum', 'EcritureDate', 'CompteNum', 'CompteLib', 'CompAuxNum', 'CompAuxLib', 'PieceRef', 'PieceDate', 'EcritureLib', 'Debit', 'Credit', 'EcritureLet', 'DateLet', 'ValidDate', 'Montantdevise', 'Idevise'];

	/**
	 * Un exercice 2025 : à-nouveaux d'un tracteur et de son amortissement, achat d'un outil avec sa TVA,
	 * cession d'une partie du tracteur, dotation de l'exercice.
	 */
	const ENTRIES = [
		['AN', 'A nouveaux', '1', '20250101', '21540000', 'Tracteur', 40000, 0],
		['AN', 'A nouveaux', '1', '20250101', '28154000', 'Amortissement', 0, 12000],
		['AN', 'A nouveaux', '1', '20250101', '10100000', 'Capital', 0, 28000],
		['HA', 'Achats', '2', '20250314', '21540000', 'Outil', 2500, 0],
		['HA', 'Achats', '2', '20250314', '44562000', 'TVA', 500, 0],
		['HA', 'Achats', '2', '20250314', '40400000', 'Fournisseur', 0, 3000],
		['OD', 'Opérations diverses', '3', '20250930', '21540000', 'Cession', 0, 10000],
		['OD', 'Opérations diverses', '3', '20250930', '67500000', 'Cession', 10000, 0],
		['OD', 'Opérations diverses', '4', '20251231', '68112000', 'Dotation', 4000, 0],
		['OD', 'Opérations diverses', '4', '20251231', '28154000', 'Dotation', 0, 4000],
	];

	/**
	 * Écrit les écritures dans l'ordre de colonnes donné, au format Debit/Credit ou Montant/Sens.
	 *
	 * @param list<int> $order index de `HEADER` dans l'ordre du fichier
	 */
	private function getFec(bool $montantSens, array $order): string {

		$header = self::HEADER;

		if($montantSens) {
			$header[11] = 'Montant';
			$header[12] = 'Sens';
		}

		$lines = [implode('|', array_map(fn(int $index) => $header[$index], $order))];

		foreach(self::ENTRIES as [$journalCode, $journalLib, $number, $date, $account, $label, $debit, $credit]) {

			$amount = fn(float $value) => number_format($value, 2, ',', '');

			$cols = [$journalCode, $journalLib, $number, $date, $account, $label, '', '', 'P'.$number, $date, $label, $amount($debit), $amount($credit), '', '', $date, '', ''];

			if($montantSens) {
				$cols[11] = $amount($debit > 0 ? $debit : $credit);
				$cols[12] = ($debit > 0) ? 'D' : 'C';
			}

			$lines[] = implode('|', array_map(fn(int $index) => $cols[$index], $order));

		}

		return implode("\n", $lines)."\n";

	}

	private function getOrder(): array {
		return range(0, count(self::HEADER) - 1);
	}

	/**
	 * Colonnes échangées deux à deux après les deux premières : `ImportLib::extractDelimiter()` lit le
	 * séparateur entre JournalCode et JournalLib, et `ImportLib::findCol()` prend la première colonne
	 * dont le nom contient celui qu'il cherche, donc Montant reste avant Montantdevise.
	 */
	private function getOrderSwapped(): array {
		return [0, 1, 3, 2, 5, 4, 7, 6, 9, 8, 10, 12, 11, 14, 13, 15, 16, 17];
	}

	public function testReadFecIsTheSameWhateverTheFormOfTheFec(): void {

		$expected = CabinetLib::readFec($this->getFec(FALSE, $this->getOrder()), '2025-01-01');

		$this->assertEquals(['2154' => 32500.0], $expected['closing']['brut'], 'le tracteur, l\'outil, moins la part cédée');
		$this->assertEquals(['2154' => 16000.0], $expected['closing']['amortization'], 'à-nouveau et dotation');
		$this->assertEquals(['2154' => 40000.0], $expected['opening']['brut']);
		$this->assertEquals(3, $expected['openingLines']);
		$this->assertEquals([['entry' => 'HA/2', 'account' => '21540000', 'date' => '20250314', 'label' => 'Outil', 'amount' => 2500.0]], $expected['acquisitions'], 'la cession n\'est pas une acquisition');
		$this->assertEquals(['HA/2' => TRUE], $expected['vat']);

		$this->assertEquals($expected, CabinetLib::readFec($this->getFec(TRUE, $this->getOrder()), '2025-01-01'), 'Montant/Sens');
		$this->assertEquals($expected, CabinetLib::readFec($this->getFec(FALSE, $this->getOrderSwapped()), '2025-01-01'), 'colonnes permutées');
		$this->assertEquals($expected, CabinetLib::readFec($this->getFec(TRUE, $this->getOrderSwapped()), '2025-01-01'), 'Montant/Sens, colonnes permutées');

	}

}
