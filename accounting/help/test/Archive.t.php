<?php
namespace help;

/**
 * Les bornes de lecture d'une archive .zip déposée (`FileLib::readArchive()`) : une archive de quelques
 * centaines de kilooctets peut en porter des centaines de mégaoctets, que la lecture entière de chaque
 * entrée monterait en mémoire. Hors bornes, l'archive se lit comme une archive illisible : chaque
 * appelant la refuse alors dans son propre canal. Aucune base, aucun appel.
 *
 * Lancement : dev/test package=help file=Archive
 */
class ArchiveTest extends \Test {

	/** Une archive .zip compressée, écrite par Phar comme le produit la lit. */
	private function getArchive(array $files, array $directories = []): string {

		$base = tempnam(sys_get_temp_dir(), 'test');
		$path = $base.'.zip';

		$archive = new \PharData($path);

		foreach($directories as $directory) {
			$archive->addEmptyDir($directory);
		}

		foreach($files as $name => $content) {
			$archive->addFromString($name, $content);
		}

		if($files !== []) {
			$archive->compressFiles(\Phar::GZ);
		}

		unset($archive);

		$content = file_get_contents($path);

		unlink($path);
		unlink($base);

		return $content;

	}

	public function testArchiveUnderTheBoundsIsRead(): void {

		$files = FileLib::readArchive($this->getArchive(['a.txt' => 'un', 'b.txt' => 'deux', '.cache' => 'caché']));

		$this->assertEquals(['a.txt' => 'un', 'b.txt' => 'deux'], $files, 'chaque fichier par son nom, les fichiers cachés écartés');

	}

	public function testTooManyEntries(): void {

		$files = [];

		foreach(range(1, FileLib::MAX_ARCHIVE_ENTRIES) as $index) {
			$files['piece-'.$index.'.txt'] = (string)$index;
		}

		$this->assertEquals(FileLib::MAX_ARCHIVE_ENTRIES, count(FileLib::readArchive($this->getArchive($files))), 'le plafond lui-même se lit');

		$files['piece-de-trop.txt'] = 'trop';

		$this->assertEquals([], FileLib::readArchive($this->getArchive($files)), 'une entrée de trop et l\'archive ne se lit pas');

		$hidden = array_slice($files, 0, FileLib::MAX_ARCHIVE_ENTRIES, TRUE) + ['.de-trop' => 'caché'];

		$this->assertEquals([], FileLib::readArchive($this->getArchive($hidden)), 'un fichier caché compte, même s\'il n\'est pas rendu');

	}

	/** Des dossiers vides ne portent rien, mais Phar les parcourt : ils comptent. */
	public function testEmptyDirectoriesCount(): void {

		$directories = array_map(fn($index) => 'dossier-'.$index, range(1, FileLib::MAX_ARCHIVE_ENTRIES + 1));

		$this->assertEquals([], FileLib::readArchive($this->getArchive([], $directories)), 'une archive de dossiers vides au-delà du plafond ne se lit pas');

	}

	/**
	 * L'archive pèse quelques centaines de kilooctets et porte un octet de plus que le plafond : la
	 * taille déclarée suffit à l'écarter, avant qu'aucune entrée ne soit décompressée.
	 */
	public function testTooBigIsRefusedBeforeReading(): void {

		$content = $this->getArchive([
			'a.txt' => str_repeat('0', FileLib::MAX_ARCHIVE_SIZE / 2),
			'b.txt' => str_repeat('0', FileLib::MAX_ARCHIVE_SIZE / 2 + 1),
		]);

		$this->assertTrue(strlen($content) < FileLib::MAX_SIZE, 'une archive qu\'on peut déposer');

		memory_reset_peak_usage();
		$memory = memory_get_usage();

		$this->assertEquals([], FileLib::readArchive($content), 'un octet de trop une fois décompressée et l\'archive ne se lit pas');
		$this->assertTrue(memory_get_peak_usage() - $memory < FileLib::MAX_SIZE, 'sans avoir été lue en mémoire');

		$content = $this->getArchive(['a.txt' => str_repeat('0', FileLib::MAX_ARCHIVE_SIZE)]);

		$this->assertEquals(FileLib::MAX_ARCHIVE_SIZE, strlen(FileLib::readArchive($content)['a.txt']), 'le plafond lui-même se lit');

	}

}
?>
