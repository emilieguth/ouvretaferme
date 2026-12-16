<?php
namespace structure;

/**
 * Le retrait du dossier jetable d'un test (`TemporaryDirectoryTest`) : rien ne s'efface quand `setUp()` a levé avant de
 * le poser, ni hors du dossier temporaire, ni à travers un lien.
 *
 * Aucun cas ne nomme la racine du disque ni un dossier que le test n'a pas créé, et les cas qui ne doivent rien
 * effacer se jouent avec l'effacement remplacé par un relevé.
 *
 * Lancement : dev/test package=structure file=TemporaryDirectoryDelete
 */
class TemporaryDirectoryDeleteTest extends \Test {

	private string $witness = '';

	// Les chemins que delete() a voulu effacer, relevés par record().
	private array $removed = [];

	public function setUp(): void {

		$this->removed = [];

		$this->witness = TemporaryDirectoryTest::create('temporary-directory-witness');
		mkdir($this->witness.'/inside');
		touch($this->witness.'/inside/file');

	}

	public function tearDown(): void {

		TemporaryDirectoryTest::$remove = NULL;
		TemporaryDirectoryTest::delete($this->witness);

	}

	public function testSetUpFailedBeforeTheDirectory(): void {

		$test = $this->getProbe();

		$this->record();

		$this->assertTrue($this->isFailed(fn() => $test->setUp(TRUE)), 'la préparation lève');
		$test->tearDown();

		$this->assertEquals([], $this->removed, 'aucun effacement');

	}

	// La même instance joue les deux méthodes, comme dans TestLib::browse().
	public function testSetUpFailedAfterAnotherMethod(): void {

		$test = $this->getProbe();

		$test->setUp(FALSE);

		$directory = $test->directory;
		touch($directory.'/file');

		$test->tearDown();

		$this->assertFalse(file_exists($directory), 'le dossier de la première méthode est effacé');
		$this->assertEquals('', $test->directory, 'et la propriété vidée');

		// Un dossier revenu sous le même nom n'est pas celui de la seconde méthode.
		mkdir($directory);

		$this->record();

		$this->assertTrue($this->isFailed(fn() => $test->setUp(TRUE)), 'la préparation de la seconde lève');
		$test->tearDown();

		$this->assertEquals([], $this->removed, 'aucun effacement');

		rmdir($directory);

	}

	public function testOutsideTheTemporaryDirectory(): void {

		$link = $this->witness.'-link';
		symlink($this->witness.'/inside', $link);

		$this->record();

		foreach([
			'un dossier plus bas' => $this->witness.'/inside',
			'un chemin qui remonte' => $this->witness.'/inside/..',
			'un lien' => $link,
			'un lien suivi d\'une barre' => $link.'/',
		] as $case => $directory) {
			$this->assertTrue($this->isFailed(function() use($directory) {
				TemporaryDirectoryTest::delete($directory);
			}), $case.' est refusé');
		}

		$this->assertEquals([], $this->removed, 'aucun effacement');

		unlink($link);

	}

	public function testLinkInsideIsNotFollowed(): void {

		$directory = TemporaryDirectoryTest::create('temporary-directory-link');
		$path = $directory;

		mkdir($directory.'/sub');
		touch($directory.'/sub/.hidden');
		symlink($this->witness.'/inside', $directory.'/sub/directory');
		symlink($this->witness.'/inside/file', $directory.'/file');

		TemporaryDirectoryTest::delete($directory);

		$this->assertFalse(file_exists($path), 'le dossier est effacé, sous-dossier et fichier caché compris');
		$this->assertTrue(is_file($this->witness.'/inside/file'), 'la cible des liens reste');

	}

	private function record(): void {

		TemporaryDirectoryTest::$remove = function(string $path): void {
			$this->removed[] = $path;
		};

	}

	private function isFailed(\Closure $run): bool {

		try {
			$run();
		} catch(\Exception) {
			return TRUE;
		}

		return FALSE;

	}

	// Un test dont setUp() lève avant de poser son dossier, comme le fait un interblocage MySQL.
	private function getProbe(): object {

		return new class {

			public string $directory = '';

			public function setUp(bool $isFailed): void {

				if($isFailed) {
					throw new \Exception('Interblocage');
				}

				$this->directory = TemporaryDirectoryTest::create('temporary-directory-probe');

			}

			public function tearDown(): void {
				TemporaryDirectoryTest::delete($this->directory);
			}

		};

	}

}
?>
