<?php
namespace financialYear;

/**
 * Regroupement des lignes d'un FEC en écritures à l'import (ImportLib::treatImport(), clé du hash).
 *
 * La norme laisse au cabinet le choix de la numérotation : Cerfrance numérote par journal, donc le
 * même EcritureNum désigne une écriture d'achat et une écriture de vente sans rapport. Groupées par
 * le seul numéro, elles formaient une écriture à quatre lignes : 146 numéros partagés en 2023 sur le
 * FEC d'une structure, 131 en 2024. Son FEC provisoire de 2025 ne porte aucun numéro, et ses 1 262 lignes
 * devenaient une écriture par journal pour toute l'année ; la date les sépare en 271 écritures, toutes
 * équilibrées.
 *
 * Le numéro du cabinet devient aussi celui qui valide l'écriture (journalOperation.number, un int32 non
 * signé). La 373 numérote en AAAAMM suivi d'une séquence (20250400006) : 612 de ses 614 numéros de 2025
 * dépassaient la colonne, et l'insertion levait une erreur SQL, à l'écran comme en reprise.
 *
 * Un numéro ne désigne aussi qu'une écriture dans l'exercice : numéroté par journal, ou retombant sur
 * les numéros d'un premier import, le fichier donnait le même numéro à plusieurs écritures (25 exercices
 * dans 14 structures en dev le 18/10/2026). OTF renumérote alors tout le fichier à la suite de
 * l'exercice, dans l'ordre des dates (décidé le 18/10/2026).
 *
 * Le fichier est traité pour de bon dans l'exercice 2026 de la structure de référence, dans la
 * transaction du test. Ses libellés portent le préfixe `zzGroupAi` pour ne lire que ses écritures.
 *
 * Lancement : dev/test package=financialYear file=ImportEntryGrouping
 */
class ImportEntryGroupingTest extends \account\AccountingTest {

	const HEADER = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit";

	/**
	 * Traite un FEC fait des lignes données et rend le hash de chaque ligne, indexé par son libellé.
	 *
	 * @param array<string> $lines lignes du fichier, sans l'en-tête
	 * @return array<string, string>
	 */
	private function import(array $lines): array {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eImport = new Import([
			'financialYear' => $eFinancialYear,
			'filename' => 'zzGroupAi.txt',
			'status' => Import::CREATED,
			'financialYearStatus' => NULL,
			'content' => self::HEADER."\n".implode("\n", $lines),
			'rules' => [],
			'warningOpening' => FALSE,
			'warningResume' => FALSE,
			'createdBy' => new \user\User(['id' => 1]),
		]);

		Import::model()->insert($eImport);

		// La file passe la structure entière, dont matchVatOperations() lit le pays
		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		$this->assertTrue(ImportLib::treatImport($eStructure, ImportLib::getById($eImport['id'])), 'le fichier est écrit, sans renvoi à l\'utilisateur');

		return \journal\Operation::model()
			->select(['description', 'hash'])
			->whereFinancialYear($eFinancialYear)
			->whereDescription('LIKE', 'zzGroupAi%')
			->getCollection()
			->getColumn('hash', 'description');

	}

	/**
	 * Numéro de validation de chaque ligne écrite par le fichier, indexé par son libellé.
	 *
	 * @return array<string, int|null>
	 */
	private function numbers(): array {

		$cOperation = \journal\Operation::model()
			->select(['description', 'number'])
			->whereFinancialYear($this->financialYearByYear('2026'))
			->whereDescription('LIKE', 'zzGroupAi%')
			->getCollection();

		// getColumn() saute une valeur NULL, qui est justement celle d'une écriture au brouillard
		$numbers = [];

		foreach($cOperation as $eOperation) {
			$numbers[$eOperation['description']] = $eOperation['number'];
		}

		return $numbers;

	}

	/** Le dernier numéro de l'exercice avant le fichier : le décor peut en porter, et les essais manuels le déplacent. */
	private function lastNumber(): int {
		return \journal\OperationLib::getLastValidationNumber($this->financialYearByYear('2026'));
	}

	/** Un numéro libre dans l'exercice, et que la colonne porte, reste celui du cabinet. */
	public function testNumberWithinRangeIsKept(): void {

		$free = $this->lastNumber() + 1000;

		$this->import([
			'ACH|Achats|'.$free.'|20260310|6010000|Achats|||F1|20260310|zzGroupAi achat charge|100,00|0,00',
			'ACH|Achats|'.$free.'|20260310|4010000|Fournisseurs|||F1|20260310|zzGroupAi achat tiers|0,00|100,00',
		]);

		$numbers = $this->numbers();

		$this->assertEquals($free, $numbers['zzGroupAi achat charge']);
		$this->assertEquals($free, $numbers['zzGroupAi achat tiers']);

	}

	/**
	 * Un seul numéro au-delà de la colonne fait numéroter tout le fichier par OTF, à la suite de
	 * l'exercice : le 588 du cabinet ne côtoie pas une suite qui le reprendrait.
	 */
	public function testNumberOverflowRenumbersEveryEntry(): void {

		$last = $this->lastNumber();

		$this->import([
			'OD|OD|20250400006|20260310|6010000|Achats|||F1|20260310|zzGroupAi od charge|20,00|0,00',
			'OD|OD|20250400006|20260310|4010000|Fournisseurs|||F1|20260310|zzGroupAi od tiers|0,00|20,00',
			'OD|OD|00000000588|20260331|6010000|Achats|||F2|20260331|zzGroupAi tva charge|5,00|0,00',
			'OD|OD|00000000588|20260331|4010000|Fournisseurs|||F2|20260331|zzGroupAi tva tiers|0,00|5,00',
			'VEN|Ventes|20251200384|20260415|4110000|Clients|||V1|20260415|zzGroupAi vente tiers|50,00|0,00',
			'VEN|Ventes|20251200384|20260415|7010000|Ventes|||V1|20260415|zzGroupAi vente produit|0,00|50,00',
		]);

		$numbers = $this->numbers();

		$this->assertEquals($last + 1, $numbers['zzGroupAi od charge']);
		$this->assertEquals($last + 1, $numbers['zzGroupAi od tiers'], 'les lignes d\'une écriture partagent son numéro');
		$this->assertEquals($last + 2, $numbers['zzGroupAi tva charge'], 'le numéro du cabinet qui tenait dans la colonne est remplacé aussi');
		$this->assertEquals($last + 2, $numbers['zzGroupAi tva tiers']);
		$this->assertEquals($last + 3, $numbers['zzGroupAi vente tiers']);
		$this->assertEquals($last + 3, $numbers['zzGroupAi vente produit']);

	}

	/**
	 * Un cabinet qui numérote par journal donne le même numéro à deux écritures : tout le fichier est
	 * renuméroté à la suite de l'exercice, par date, puis dans l'ordre du fichier à date égale. Un
	 * numéro libre du même fichier est renuméroté aussi, pour ne pas mêler deux suites. Une écriture
	 * sans numéro n'en reçoit pas.
	 */
	public function testSameNumberInTwoJournalsIsRenumberedByDate(): void {

		$last = $this->lastNumber();
		$free = $last + 1000;

		$this->import([
			'ACH|Achats|'.$free.'|20260415|6010000|Achats|||F1|20260415|zzGroupAi achat charge|100,00|0,00',
			'ACH|Achats|'.$free.'|20260415|4010000|Fournisseurs|||F1|20260415|zzGroupAi achat tiers|0,00|100,00',
			'VEN|Ventes|'.$free.'|20260310|4110000|Clients|||V1|20260310|zzGroupAi vente tiers|50,00|0,00',
			'VEN|Ventes|'.$free.'|20260310|7010000|Ventes|||V1|20260310|zzGroupAi vente produit|0,00|50,00',
			'OD|OD|'.($free + 1).'|20260310|6010000|Achats|||O1|20260310|zzGroupAi od charge|20,00|0,00',
			'OD|OD|'.($free + 1).'|20260310|4010000|Fournisseurs|||O1|20260310|zzGroupAi od tiers|0,00|20,00',
			'OD|OD||20260301|6010000|Achats|||O2|20260301|zzGroupAi brouillard charge|10,00|0,00',
			'OD|OD||20260301|4010000|Fournisseurs|||O2|20260301|zzGroupAi brouillard tiers|0,00|10,00',
		]);

		$numbers = $this->numbers();

		$this->assertEquals($last + 1, $numbers['zzGroupAi vente tiers'], 'la vente est la plus ancienne, et la première du fichier à sa date');
		$this->assertEquals($last + 1, $numbers['zzGroupAi vente produit']);
		$this->assertEquals($last + 2, $numbers['zzGroupAi od charge'], 'même date que la vente, après elle dans le fichier');
		$this->assertEquals($last + 3, $numbers['zzGroupAi achat charge'], 'l\'achat est daté d\'avril');
		$this->assertEquals($last + 3, $numbers['zzGroupAi achat tiers']);
		$this->assertEquals(NULL, $numbers['zzGroupAi brouillard charge'], 'une écriture sans numéro reste au brouillard, même plus ancienne que les autres');
		$this->assertEquals(NULL, $numbers['zzGroupAi brouillard tiers']);

	}

	/**
	 * Un second fichier sur le même exercice retombe sur un numéro du premier : il prend la suite, et
	 * le premier garde les siens.
	 */
	public function testNumberAlreadyInFinancialYearIsRenumbered(): void {

		$free = $this->lastNumber() + 1000;

		$this->import([
			'ACH|Achats|'.$free.'|20260310|6010000|Achats|||F1|20260310|zzGroupAi premier charge|100,00|0,00',
			'ACH|Achats|'.$free.'|20260310|4010000|Fournisseurs|||F1|20260310|zzGroupAi premier tiers|0,00|100,00',
		]);

		$this->import([
			'VEN|Ventes|'.$free.'|20260310|4110000|Clients|||V1|20260310|zzGroupAi second tiers|50,00|0,00',
			'VEN|Ventes|'.$free.'|20260310|7010000|Ventes|||V1|20260310|zzGroupAi second produit|0,00|50,00',
		]);

		$numbers = $this->numbers();

		$this->assertEquals($free, $numbers['zzGroupAi premier charge'], 'le premier fichier garde son numéro');
		$this->assertEquals($free + 1, $numbers['zzGroupAi second tiers'], 'le second prend la suite de l\'exercice');
		$this->assertEquals($free + 1, $numbers['zzGroupAi second produit']);

	}

	/** Un numéro repris d'un journal à l'autre désigne deux écritures. */
	public function testSameNumberInTwoJournalsMakesTwoEntries(): void {

		$hashes = $this->import([
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzGroupAi achat charge|100,00|0,00',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|||F1|20260310|zzGroupAi achat tiers|0,00|100,00',
			'VEN|Ventes|1|20260310|4110000|Clients|||V1|20260310|zzGroupAi vente tiers|50,00|0,00',
			'VEN|Ventes|1|20260310|7010000|Ventes|||V1|20260310|zzGroupAi vente produit|0,00|50,00',
		]);

		$this->assertEquals($hashes['zzGroupAi achat charge'], $hashes['zzGroupAi achat tiers'], 'les deux lignes de l\'achat restent ensemble');
		$this->assertEquals($hashes['zzGroupAi vente tiers'], $hashes['zzGroupAi vente produit'], 'les deux lignes de la vente restent ensemble');
		$this->assertDiffer($hashes['zzGroupAi achat charge'], $hashes['zzGroupAi vente tiers'], 'l\'achat et la vente ne forment pas une seule écriture');

	}

	/** Sans numéro, les lignes d'un journal se séparent par date, et restent ensemble à la même date. */
	public function testEmptyNumberGroupsByJournalAndDate(): void {

		$hashes = $this->import([
			'ACH|Achats||20260310|6010000|Achats|||F1|20260310|zzGroupAi mars charge|100,00|0,00',
			'ACH|Achats||20260310|4010000|Fournisseurs|||F1|20260310|zzGroupAi mars tiers|0,00|100,00',
			'ACH|Achats||20260415|6010000|Achats|||F2|20260415|zzGroupAi avril charge|30,00|0,00',
			'ACH|Achats||20260415|4010000|Fournisseurs|||F2|20260415|zzGroupAi avril tiers|0,00|30,00',
			'VEN|Ventes||20260310|4110000|Clients|||V1|20260310|zzGroupAi vente tiers|50,00|0,00',
			'VEN|Ventes||20260310|7010000|Ventes|||V1|20260310|zzGroupAi vente produit|0,00|50,00',
		]);

		$this->assertEquals($hashes['zzGroupAi mars charge'], $hashes['zzGroupAi mars tiers'], 'même journal, même date : une écriture');
		$this->assertEquals($hashes['zzGroupAi avril charge'], $hashes['zzGroupAi avril tiers'], 'même journal, même date : une écriture');
		$this->assertDiffer($hashes['zzGroupAi mars charge'], $hashes['zzGroupAi avril charge'], 'deux dates du même journal : deux écritures');
		$this->assertDiffer($hashes['zzGroupAi mars charge'], $hashes['zzGroupAi vente tiers'], 'deux journaux à la même date : deux écritures');

	}

	/**
	 * Un numéro présent suffit à réunir l'écriture : une ligne datée autrement dans la même écriture,
	 * que la norme n'admet pas mais qu'un fichier peut porter, ne la coupe pas en deux.
	 */
	public function testNumberIgnoresDate(): void {

		$hashes = $this->import([
			'OD|OD|7|20260310|6010000|Achats|||O7|20260310|zzGroupAi od charge|20,00|0,00',
			'OD|OD|7|20260311|4010000|Fournisseurs|||O7|20260311|zzGroupAi od tiers|0,00|20,00',
		]);

		$this->assertEquals($hashes['zzGroupAi od charge'], $hashes['zzGroupAi od tiers']);

	}

}
?>
