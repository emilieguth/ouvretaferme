<?php
namespace selling;

/**
 * Une archive se signe à sa création : sa période et l'empreinte de son fichier entrent dans la chaîne signée de la
 * structure (BOI-TVA-DECLA-30-10-30, § 220), et la création se journalise (§ 240). Au téléchargement, la signature se
 * recalcule sur l'archive telle qu'elle est rangée : un fichier modifié, seul ou avec son empreinte, est constaté et
 * le constat se journalise. Le zip restitué porte le fichier et sa notice (§ 230).
 *
 * Une archive sans signature ni journal de création signé date d'avant la signature des archives : elle n'est plus ni
 * listée ni restituée. Une archive dont le journal de création dit qu'elle a été signée et dont le maillon a disparu
 * est altérée.
 *
 * Lancement : dev/test package=selling file=ArchiveSigned
 */
class ArchiveSignedTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ArchiveModel();
	}

	public function testCreationIsSignedAndLogged(): void {

		$eArchive = $this->createArchive();

		$this->assertEquals(1, \securing\Signature::model()->whereSource(\securing\Signature::SELLING_ARCHIVE)->whereReference($eArchive['id'])->count(), 'la création pose un maillon');
		$this->assertEquals(1, $this->countLogs(\securing\LogSetting::EVENT_SELLING_ARCHIVE, $eArchive), 'la création se journalise');
		$this->assertEquals(\securing\Signature::INTACT, ArchiveLib::getIntegrity($eArchive), 'l\'archive rangée correspond à sa signature');
		$this->assertTrue(in_array($eArchive['id'], ArchiveLib::getList($this->eStructure)->getIds()), 'l\'archive signée est listée');

	}

	public function testZipCarriesCsvAndNotice(): void {

		$eArchive = $this->createArchive();

		$file = ArchiveLib::buildZip($eArchive, new ArchiveUi()->getNotice($eArchive, \securing\Signature::INTACT));

		$entries = [];

		foreach(new \PharData($file) as $entry) {
			$entries[$entry->getFilename()] = file_get_contents($entry->getPathname());
		}

		unlink($file);

		$this->assertEquals(['archive-'.$eArchive['id'].'.csv', 'notice.txt'], array_keys($entries), 'le zip porte le fichier et sa notice');
		$this->assertEquals($eArchive['csv'], $entries['archive-'.$eArchive['id'].'.csv'], 'le fichier est celui qui a été signé');
		$this->assertTrue(str_contains($entries['notice.txt'], $eArchive['sha256']), 'la notice donne l\'empreinte');
		$this->assertTrue(str_contains($entries['notice.txt'], 'shasum -a 256 archive-'.$eArchive['id'].'.csv'), 'la notice donne la commande qui la recalcule');

	}

	public function testAlteredArchiveIsDetectedAndLogged(): void {

		$eArchive = $this->createArchive();

		// Écrit en direct : le cas est justement une archive modifiée hors du produit, que rien dans le produit ne permet
		Archive::model()->update($eArchive, ['csv' => $eArchive['csv']."\nVente n°1"]);

		$eArchiveAltered = $this->getStored($eArchive);

		$this->assertEquals(\securing\Signature::ALTERED, ArchiveLib::getIntegrity($eArchiveAltered), 'un fichier modifié seul est constaté');

		ArchiveLib::logIntegrity($eArchiveAltered, \securing\Signature::ALTERED);

		$this->assertEquals(1, $this->countLogs(\securing\LogSetting::EVENT_SELLING_ARCHIVE_INTEGRITY, $eArchive), 'le constat se journalise');

		Archive::model()->update($eArchive, ['sha256' => hash('sha256', $eArchiveAltered['csv'])]);

		$this->assertEquals(\securing\Signature::ALTERED, ArchiveLib::getIntegrity($this->getStored($eArchive)), 'un fichier modifié avec son empreinte est constaté');

	}

	public function testAlteredPeriodIsDetected(): void {

		$eArchive = $this->createArchive();

		// Écrit en direct, pour la même raison
		Archive::model()->update($eArchive, ['to' => '2025-12-30']);

		$this->assertEquals(\securing\Signature::ALTERED, ArchiveLib::getIntegrity($this->getStored($eArchive)), 'une période modifiée est constatée');

	}

	public function testRemovedSignatureIsDetected(): void {

		$eArchive = $this->createArchive();

		// Écrit en direct, pour la même raison : rien dans le produit ne supprime un maillon
		\securing\Signature::model()
			->whereSource(\securing\Signature::SELLING_ARCHIVE)
			->whereReference($eArchive['id'])
			->delete();

		$this->assertEquals(\securing\Signature::ALTERED, ArchiveLib::getIntegrity($eArchive), 'une archive signée à sa création dont le maillon a disparu est constatée');
		$this->assertTrue(in_array($eArchive['id'], ArchiveLib::getList($this->eStructure)->getIds()), 'elle reste listée');

	}

	public function testIntactArchiveIsNotLogged(): void {

		$eArchive = $this->createArchive();

		ArchiveLib::logIntegrity($eArchive, ArchiveLib::getIntegrity($eArchive));

		$this->assertEquals(0, $this->countLogs(\securing\LogSetting::EVENT_SELLING_ARCHIVE_INTEGRITY, $eArchive), 'une archive intacte ne laisse aucun constat');

	}

	public function testUnsignedArchiveIsHidden(): void {

		$eArchive = new Archive([
			'structure' => $this->eStructure,
			'from' => '2025-01-01',
			'to' => '2025-12-31',
			'csv' => 'Référence',
			'sha256' => hash('sha256', 'Référence'),
		]);

		// Sans ArchiveLib::create() : une archive d'avant la signature des archives, que le produit ne crée plus
		Archive::model()->insert($eArchive);

		$this->assertEquals(\securing\Signature::UNSIGNED, ArchiveLib::getIntegrity($eArchive), 'l\'archive n\'a aucun maillon');
		$this->assertFalse(in_array($eArchive['id'], ArchiveLib::getList($this->eStructure)->getIds()), 'elle n\'est plus listée');

	}

	/**
	 * Une archive lue par sa sélection seule ne porte de la structure que son id : le contrôle ouvrirait la base de la
	 * structure sans sa version, ce que la page restituait avant de charger la structure entière.
	 */
	public function testIntegrityNeedsTheWholeStructure(): void {

		$eArchive = $this->createArchive();

		$eArchiveNarrow = Archive::model()
			->select(Archive::getSelection())
			->whereId($eArchive['id'])
			->get();

		try {
			ArchiveLib::getIntegrity($eArchiveNarrow);
			$this->assertTrue(FALSE, 'une archive sans la version de sa structure aurait dû lever');
		} catch(\ElementException $e) {
			$this->assertTrue(str_contains($e->getMessage(), 'version'), $e->getMessage());
		}

	}

	private function createArchive(): Archive {

		$eArchive = new Archive([
			'structure' => $this->eStructure,
			'from' => '2025-01-01',
			'to' => '2025-12-31',
		]);

		ArchiveLib::create($eArchive);

		return $this->getStored($eArchive);

	}

	/** L'archive comme la lit la page qui la restitue, structure entière comprise. */
	private function getStored(Archive $eArchive): Archive {

		$select = Archive::getSelection();
		$select['structure'] = \structure\StructureElement::getSelection();

		return Archive::model()
			->select($select)
			->whereId($eArchive['id'])
			->get();

	}

	private function countLogs(string $event, Archive $eArchive): int {

		return \securing\Log::model()
			->whereEvent($event)
			->where('JSON_EXTRACT(data, "$.archive") = '.(int)$eArchive['id'])
			->count();

	}

}
?>
