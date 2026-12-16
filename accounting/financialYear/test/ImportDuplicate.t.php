<?php
namespace financialYear;

/**
 * Un fichier déjà déposé sur un exercice ne s'y redépose pas (ImportLib::isDuplicate()), tant que
 * l'import qui le porte n'est ni annulé ni refusé.
 *
 * Le contrôle ne comparait qu'aux imports terminés. Deux dépôts du même fichier faits avant que la
 * file ait traité le premier passaient donc tous les deux, comme un second dépôt pendant que le
 * premier attendait une correction de l'utilisateur, et chacun écrivait ses lignes. Un import annulé
 * doit rester redéposable : la reprise d'un double import (importFec step=duplicate) et celle d'une
 * structure le 30/09/2026 annulent l'import fautif avant de redéposer son fichier.
 *
 * Mesuré le 30/09/2026 sur la copie de prod (625 bases) : aucun exercice ne porte deux imports non
 * annulés du même fichier. Le double import relevé le 04/08 précède le contrôle lui-même.
 *
 * Lancement : dev/test package=financialYear file=ImportDuplicate
 */
class ImportDuplicateTest extends \account\AccountingTest {

	const CONTENT = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit\nACH|Achats|1|20260310|60100000|Achats|||F1|20260310|zzDuplicateAi|10,00|0,00";

	public function testStatuses(): void {

		$eFinancialYear = FinancialYearLib::getCurrentOpenFinancialYear();

		$expected = [
			Import::CREATED => TRUE,
			Import::WAITING => TRUE,
			Import::IN_PROGRESS => TRUE,
			Import::FEEDBACK_REQUESTED => TRUE,
			Import::FEEDBACK_TO_TREAT => TRUE,
			Import::DONE => TRUE,
			Import::CANCELLED => FALSE,
			Import::REFUSED_INTERNAL => FALSE,
			Import::WITHDRAWN => FALSE,
		];

		$this->assertEquals(array_keys($expected), Import::model()->getPropertyEnum('status'), 'chaque statut d\'import est tranché ici');

		foreach($expected as $status => $isDuplicate) {

			$this->assertFalse(ImportLib::isDuplicate($eFinancialYear, self::CONTENT.$status), $status.' : aucun import ne porte encore le fichier');

			$this->insertImport($eFinancialYear, self::CONTENT.$status, $status);

			$this->assertEquals($isDuplicate, ImportLib::isDuplicate($eFinancialYear, self::CONTENT.$status), $status);

		}

	}

	public function testOtherFinancialYear(): void {

		$eFinancialYear = FinancialYearLib::getCurrentOpenFinancialYear();

		$this->insertImport($eFinancialYear, self::CONTENT, Import::WAITING);

		$eFinancialYearOther = new FinancialYear(['id' => $eFinancialYear['id'] + 100000]);

		$this->assertTrue(ImportLib::isDuplicate($eFinancialYear, self::CONTENT), 'même exercice');
		$this->assertFalse(ImportLib::isDuplicate($eFinancialYearOther, self::CONTENT), 'un autre exercice accepte le même fichier');
		$this->assertFalse(ImportLib::isDuplicate($eFinancialYear, self::CONTENT."\nACH|Achats|2|20260311|60100000|Achats|||F2|20260311|zzDuplicateAi|5,00|0,00"), 'un fichier qui diffère d\'une ligne');

	}

	private function insertImport(FinancialYear $eFinancialYear, string $content, string $status): void {

		// Sans build() : ImportLib::create() lit un fichier déposé et en contrôle le contenu, ce que ce
		// test n'éprouve pas ; il pose l'import dans l'état où la file ou l'utilisateur l'a laissé.
		$eImport = new Import([
			'financialYear' => $eFinancialYear,
			'filename' => 'zzDuplicateAi.txt',
			'status' => $status,
			'financialYearStatus' => NULL,
			'content' => $content,
			'rules' => [],
			'warningOpening' => FALSE,
			'warningResume' => FALSE,
			'createdBy' => new \user\User(['id' => 1]),
		]);

		Import::model()->insert($eImport);

	}

}
?>
