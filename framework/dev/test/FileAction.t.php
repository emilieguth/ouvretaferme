<?php
namespace dev;

/**
 * `FileAction` envoie un fichier du disque tel quel, et efface un fichier temporaire après l'envoi,
 * y compris quand l'envoi s'interrompt.
 *
 * Lancement : dev/test package=dev file=FileAction
 */
class FileActionTest extends \Test {

	private function write(string $content): string {

		$file = tempnam(sys_get_temp_dir(), 'lime-file-action-');
		file_put_contents($file, $content);

		return $file;

	}

	private function send(\FileAction $action): string {

		ob_start();
		$action->run();

		return ob_get_clean();

	}

	public function testSendsTheFileAsIs(): void {

		$content = "PK\x03\x04".str_repeat("\x00\xff", 1000);
		$file = $this->write($content);

		$this->assertEquals($content, $this->send(new \FileAction($file, 'application/zip', 'archive.zip')));
		$this->assertTrue(is_file($file), 'un fichier passé sans delete reste en place');

		unlink($file);

	}

	public function testDeletesATemporaryFileAtShutdown(): void {

		$file = $this->write('justificatif');

		$this->assertEquals('justificatif', $this->send(new \FileAction($file, 'application/pdf', 'proof.pdf', delete: TRUE)));
		$this->assertTrue(is_file($file), 'le fichier reste jusqu\'à la fin du processus, que la fonction d\'arrêt efface');

		unlink($file);

		// Un processus à part, qui construit l'action sans la jouer : à sa sortie, le fichier n'est plus là.
		$file = $this->write('justificatif');

		exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(LIME_DIRECTORY.'/framework/lime.php').' -e dev -r '.escapeshellarg('new \\FileAction('.var_export($file, TRUE).', \'application/pdf\', \'proof.pdf\', delete: TRUE);'), result_code: $code);

		$this->assertEquals(0, $code);
		$this->assertFalse(is_file($file), 'la fonction d\'arrêt efface le fichier d\'une action jamais jouée');

	}

	public function testMissingFileIsRefused(): void {

		try {
			new \FileAction('/nonexistent/lime-file-action', 'application/zip', 'archive.zip');
			$this->assertTrue(FALSE, 'un fichier absent devait lever');
		} catch(\Exception $e) {
			$this->assertTrue(str_contains($e->getMessage(), 'does not exist'), $e->getMessage());
		}

	}

}
?>
