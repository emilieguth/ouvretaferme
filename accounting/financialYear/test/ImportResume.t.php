<?php
namespace financialYear;

/**
 * Extraction de l'à-nouveau 28x du contenu d'un FEC (contrôle B de reprise des amortissements).
 *
 * Lancement : dev/test package=financialYear file=ImportResume
 */
class ImportResumeTest extends \Test {

	/** Une ligne d'à-nouveau sur 28182000 → classe normalisée 2182, solde créditeur. */
	public function testExtract28x(): void {

		$header = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit";
		$anouveau = "AN|A-nouveaux|1|2025-01-01|28182000|Amortissement|||1|2025-01-01|Amort transport|0|103,06";

		$result = ImportLib::extractANouveauAmortizationByClass($header."\n".$anouveau, '2025-01-01');

		$this->assertEquals(['2182' => 103.06], $result, 'à-nouveau 28182 → 2182 = 103,06');
	}

	/** On ignore l'à-nouveau hors 28x et les mouvements 28x qui ne sont pas de l'à-nouveau. */
	public function testIgnoresIrrelevant(): void {

		$header = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit";
		$anouveau70 = "AN|A-nouveaux|1|2025-01-01|70700000|Ventes|||1|2025-01-01|x|0|10,00";
		$mouvement28 = "OD|x|FA|2025-06-01|28182000|Amort|||FA|2025-06-01|x|0|20,00";

		$result = ImportLib::extractANouveauAmortizationByClass($header."\n".$anouveau70."\n".$mouvement28, '2025-01-01');

		$this->assertEquals([], $result, 'ni 70x à-nouveau ni 28x hors à-nouveau');
	}

	/** Plusieurs comptes 28x → agrégation par classe. */
	public function testAggregatesByClass(): void {

		$header = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit";
		$l1 = "AN|A-nouveaux|1|2025-01-01|28154000|Amort|||1|2025-01-01|x|0|9287,68";
		$l2 = "AN|A-nouveaux|1|2025-01-01|28154000|Amort|||1|2025-01-01|x|0|100,00";

		$result = ImportLib::extractANouveauAmortizationByClass($header."\n".$l1."\n".$l2, '2025-01-01');

		$this->assertEquals(['2154' => 9387.68], $result, 'agrégation 28154 → 2154');
	}

	/** Une subvention reprise tient son cumul au débit du 139 → classe 131, lu en positif. */
	public function testExtractGrant(): void {

		$header = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit";
		$subvention = "AN|A-nouveaux|1|2025-01-01|13100000|Subvention|||1|2025-01-01|x|0|7107,00";
		$quotePart = "AN|A-nouveaux|1|2025-01-01|13910000|Subv inscrite au CdR|||1|2025-01-01|x|279,86|0";
		$amortissement = "AN|A-nouveaux|1|2025-01-01|28182000|Amort|||1|2025-01-01|x|0|978,70";

		$result = ImportLib::extractANouveauAmortizationByClass($header."\n".$subvention."\n".$quotePart."\n".$amortissement, '2025-01-01');

		$this->assertEquals(['131' => 279.86, '2182' => 978.70], $result, '139 débiteur → 131 positif, 131 lui-même ignoré, 28x inchangé');
	}

	/** En Montant/Sens, le débit et le crédit se lisent au sens. */
	public function testExtractMontantSens(): void {

		$header = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Montant|Sens";
		$amortissement = "AN|A-nouveaux|1|2025-01-01|28182000|Amortissement|||1|2025-01-01|Amort transport|103,06|C";
		$quotePart = "AN|A-nouveaux|1|2025-01-01|13910000|Subv inscrite au CdR|||1|2025-01-01|x|279,86|D";

		$result = ImportLib::extractANouveauAmortizationByClass($header."\n".$amortissement."\n".$quotePart, '2025-01-01');

		$this->assertEquals(['2182' => 103.06, '131' => 279.86], $result, '28182 crédité → 2182, 139 débité → 131');
	}

	/** Le sens du cumul repris selon le compte, et rien pour un compte qui n'en porte pas. */
	public function testResumeAmount(): void {

		$this->assertEquals(978.70, \asset\AssetLib::getResumeAmount('28182000', 0.0, 978.70), 'amortissement au crédit');
		$this->assertEquals(279.86, \asset\AssetLib::getResumeAmount('13910000', 279.86, 0.0), 'subvention au débit');
		$this->assertEquals(-10.0, \asset\AssetLib::getResumeAmount('13910000', 0.0, 10.0), 'un 139 créditeur se lit en négatif');
		$this->assertEquals(NULL, \asset\AssetLib::getResumeAmount('13100000', 0.0, 7107.0), 'le brut de la subvention n\'est pas un cumul');
		$this->assertEquals(NULL, \asset\AssetLib::getResumeAmount('21820000', 11666.67, 0.0), 'le brut d\'une immobilisation non plus');
	}

}
?>
