<?php
namespace financialYear;

/**
 * Plusieurs imports sur un même exercice : ImportLib::getByFinancialYear() et getAll().
 *
 * Les deux indexaient leur collection par exercice. Deux imports du même exercice partageaient donc
 * la même clé et le dernier lu écrasait l'autre. Cas mesuré le 14/09/2026 sur une structure : un import
 * annulé depuis l'écran puis un import terminé sur 2024. Le tri par date décroissante laissait
 * l'annulé seul dans la collection, le vérificateur de reprise n'y trouvait aucun import terminé et
 * sautait sans rien dire la fidélité au fichier et le registre, en annonçant tous ses contrôles verts.
 *
 * Les deux imports sont posés dans la transaction du harnais, sur l'exercice ouvert de la structure
 * de référence. Le modèle est écrit en direct : ImportLib::create() lit un fichier déposé et en
 * contrôle le contenu, ce qui n'est pas l'objet du test.
 *
 * Lancement : dev/test package=financialYear file=ImportByFinancialYear
 */
class ImportByFinancialYearTest extends \account\AccountingTest {

	private FinancialYear $eFinancialYear;
	private Import $eImportCancelled;
	private Import $eImportDone;

	public function setUp(): void {

		parent::setUp();

		$this->eFinancialYear = FinancialYearLib::getCurrentOpenFinancialYear();

		$eUser = \user\User::model()
			->select(['id'])
			->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
			->get();

		$this->eImportCancelled = $this->insert(Import::CANCELLED, '2026-09-14 15:00:36', $eUser);
		$this->eImportDone = $this->insert(Import::DONE, '2026-09-14 17:01:56', $eUser);

	}

	private function insert(string $status, string $createdAt, \user\User $eUser): Import {

		$eImport = new Import([
			'financialYear' => $this->eFinancialYear,
			'filename' => '000000018FEC20241231.txt',
			'status' => $status,
			'content' => 'contenu '.$status,
			'createdAt' => $createdAt,
			'updatedAt' => $createdAt,
			'createdBy' => $eUser,
		]);

		Import::model()->insert($eImport);

		return $eImport;

	}

	public function testByFinancialYearKeepsEveryImport(): void {

		$cImport = ImportLib::getByFinancialYear($this->eFinancialYear);

		$this->assertTrue(in_array($this->eImportCancelled['id'], $cImport->getIds()), 'l\'import annulé est rendu');
		$this->assertTrue(in_array($this->eImportDone['id'], $cImport->getIds()), 'l\'import terminé est rendu à côté');

		$cImportDone = $cImport->find(fn($e) => $e['status'] === Import::DONE);

		$this->assertEquals([$this->eImportDone['id']], $cImportDone->getIds(), 'le filtre du vérificateur trouve l\'import terminé');

	}

	public function testByFinancialYearMostRecentFirst(): void {

		$this->assertEquals($this->eImportDone['id'], ImportLib::getByFinancialYear($this->eFinancialYear)->first()['id'], 'le plus récent en tête, que l\'écran de l\'exercice lit par first()');

	}

	public function testAllKeepsEveryImport(): void {

		$cImport = ImportLib::getAll();

		$this->assertTrue(in_array($this->eImportCancelled['id'], $cImport->getIds()), 'getAll() rend l\'import annulé');
		$this->assertTrue(in_array($this->eImportDone['id'], $cImport->getIds()), 'getAll() rend l\'import terminé du même exercice');

	}

}
?>
