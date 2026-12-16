<?php
namespace preaccounting;

/**
 * Le vérificateur de FEC (`FecCheckLib`, que joue la ligne de commande preaccounting/configure/fec-check) contre l'article
 * A. 47 A-1 du LPF : signe d'un montant au premier ou au dernier caractère (XII 2°), seules les 18
 * premières colonnes imposées (VII 1°), et JournalCode, JournalLib et CompteNum admis à blanc pour un
 * contribuable à l'impôt sur le revenu en BA ou en BNC (VIII 3°, 5° et 7°).
 *
 * Aucune écriture en base : check() lit un fichier temporaire, acceptBlankFields() un exercice
 * construit en mémoire.
 *
 * Lancement : dev/test package=preaccounting file=FecCheck
 */
class FecCheckTest extends \Test {

	const HEADER = 'JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit|EcritureLet|DateLet|ValidDate|Montantdevise|Idevise';

	// Une écriture équilibrée de deux lignes, dont on remplace les zones à éprouver
	const LINES = [
		'VE|Ventes|1|20250110|41100000|Clients|||F12|20250110|Vente|{debit}|0|||20250110||',
		'VE|Ventes|1|20250110|70110000|Ventes|||F12|20250110|Vente|0|{credit}|||20250110||',
	];

	public function testTrailingSign(): void {

		$result = $this->check(self::HEADER, ['{debit}' => '125,00-', '{credit}' => '125,00-']);

		$this->assertFalse(isset($result['anomalies']['montant.invalide.Debit']), 'un signe au dernier caractère est admis');
		$this->assertEquals(-12500, $result['debit'], 'un signe au dernier caractère se lit négatif');
		$this->assertFalse(isset($result['anomalies']['equilibre.ecriture']), 'l\'écriture reste équilibrée');

		$result = $this->check(self::HEADER, ['{debit}' => '125,00 -', '{credit}' => '125,00']);

		$this->assertEquals(['125,00 -'], $result['anomalies']['montant.invalide.Debit']['details'] ?? NULL, 'une espace avant le signe ne se lit pas comme un dernier caractère');

	}

	public function testFreeColumnNamedSens(): void {

		$result = $this->check(self::HEADER.'|Sens', ['{debit}' => '125,00', '{credit}' => '125,00'], '|D');

		$this->assertEquals('debit-credit', $result['modele'], 'une 19e colonne nommée « Sens » ne change pas de modèle');
		$this->assertEquals([], array_keys(array_filter($result['anomalies'], fn($anomaly) => $anomaly['severite'] === 'error')), 'aucune erreur');

	}

	public function testBlankFields(): void {

		$replacements = ['{debit}' => '125,00', '{credit}' => '125,00'];
		$blank = fn(string $line) => preg_replace('/^VE\|Ventes\|1\|20250110\|\d+\|/', '||1|20250110||', $line);

		$result = $this->check(self::HEADER, $replacements, '', $blank);

		foreach(FecCheckLib::CHAMPS_BLANCS_BA_BNC as $field) {
			$this->assertTrue(isset($result['anomalies']['champ.vide.'.$field]), $field.' vide est refusé sans exercice');
		}

		$result = $this->check(self::HEADER, $replacements, '', $blank, TRUE);

		foreach(FecCheckLib::CHAMPS_BLANCS_BA_BNC as $field) {
			$this->assertFalse(isset($result['anomalies']['champ.vide.'.$field]), $field.' vide est admis en BA à l\'impôt sur le revenu');
		}

		$this->assertFalse(isset($result['anomalies']['champ.vide.CompteLib']), 'CompteLib reste renseigné dans le décor');

		$result = $this->check(self::HEADER, $replacements, '', fn(string $line) => str_replace('|Clients|', '||', $line), TRUE);

		$this->assertTrue(isset($result['anomalies']['champ.vide.CompteLib']), 'CompteLib vide reste refusé en BA');

	}

	public function testAcceptBlankFields(): void {

		$cash = \financialYear\FinancialYear::CASH;
		$accrual = \financialYear\FinancialYear::ACCRUAL;

		$cases = [
			[\financialYear\FinancialYear::MICRO_BA, NULL, $cash, TRUE],
			[\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::IR, $accrual, TRUE],
			[\financialYear\FinancialYear::BA_REEL_NORMAL, \financialYear\FinancialYear::IR, $accrual, TRUE],
			[\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::IS, $accrual, FALSE],
			// La trésorerie n'est ouverte qu'à l'IR (CGI, art. 74 et 209 I) : sans impôt renseigné, elle suffit
			[\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, NULL, $cash, TRUE],
			// À l'engagement, un impôt non renseigné peut être l'IS
			[\financialYear\FinancialYear::BA_REEL_NORMAL, NULL, $accrual, FALSE],
			// L'IS saisi l'emporte sur une trésorerie que le texte ne lui permet pas
			[\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::IS, $cash, FALSE],
			[\financialYear\FinancialYear::MICRO_ENTREPRISE, NULL, $cash, FALSE],
		];

		foreach($cases as [$taxSystem, $incomeTax, $accountingType, $expected]) {

			$eFinancialYear = new \financialYear\FinancialYear([
				'taxSystem' => $taxSystem,
				'incomeTax' => $incomeTax,
				'accountingType' => $accountingType,
			]);

			$this->assertEquals($expected, FecCheckLib::acceptBlankFields($eFinancialYear), $taxSystem.' / '.($incomeTax ?? 'non renseigné').' / '.$accountingType);

		}

	}

	private function check(string $header, array $replacements, string $suffix = '', ?\Closure $transform = NULL, bool $blancsAdmis = FALSE): array {

		$lines = [$header];

		foreach(self::LINES as $line) {
			$line = strtr($line, $replacements).$suffix;
			$lines[] = $transform === NULL ? $line : $transform($line);
		}

		$filepath = sys_get_temp_dir().'/123456789FEC20251231.txt';
		file_put_contents($filepath, implode("\r\n", $lines)."\r\n");

		$result = FecCheckLib::check($filepath, blancsAdmis: $blancsAdmis);

		unlink($filepath);

		$this->assertFalse(isset($result['fatal']), $result['fatal'] ?? '');

		return $result;

	}

}
?>
