<?php
namespace dev;

/**
 * Un fichier du disque s'envoie par `throw new \FileAction($file, $contentType, $filename)`
 * (`framework/core/Action.php`), jamais par `readfile()` ou `fpassthru()` dans une page. L'action
 * vide les tampons de sortie, pose `nosniff` et la longueur, et efface un fichier temporaire après
 * l'envoi (`delete: TRUE`) ; chaque page qui le refait à la main oublie l'un des quatre.
 *
 * L'existant est déclaré par fichier, en nombre, et ne peut que baisser.
 *
 * Lancement : dev/test package=dev file=FileSendSentinel
 */
class FileSendSentinelTest extends SentinelTest {

	const RULE = 'fileSend';

	const HAND_SENT = [
		'accounting/cash/page/archives.p.php' => 1,
		'accounting/company/page/configuration.p.php' => 1,
		'accounting/proof/page/index.p.php' => 1,
		'accounting/proof/page/mine.p.php' => 1,
		'accounting/proof/page/proof.p.php' => 1,
		'base/portability/page/request.p.php' => 1,
		'commercialisation/selling/page/archives.p.php' => 1,
		'commercialisation/selling/page/invoice.p.php' => 1,
	];

	public static function find(string $line): bool {

		$code = trim($line);

		if(str_starts_with($code, '//') or str_starts_with($code, '*')) {
			return FALSE;
		}

		return preg_match('/\b(readfile|fpassthru)\(/', $code) === 1;

	}

	public function init() {

		foreach(SentinelLib::getFiles('.php') as $file => $path) {

			if(str_starts_with($file, 'framework/') or str_ends_with($file, '.t.php')) {
				continue;
			}

			$lines = [];

			foreach(file($path) as $number => $line) {
				if(self::find($line)) {
					$lines[] = $number + 1;
				}
			}

			$this->addFound(self::RULE, $file, $lines);

		}

	}

	public function testFilesAreSentByAction(): void {
		$this->assertRatchet(self::RULE, self::HAND_SENT, 'un fichier du disque s\'envoie par throw new \\FileAction($file, $contentType, $filename), delete: TRUE pour un fichier temporaire');
	}

	public function testDetector(): void {

		$this->assertTrue(self::find("\t\treadfile(\$file);"));
		$this->assertTrue(self::find("fpassthru(\$handle);"));
		$this->assertFalse(self::find("\t\t// readfile() y accumulerait toute l'archive"), 'un commentaire');
		$this->assertFalse(self::find("\t * s'envoie par `readfile()` :"), 'un docblock');
		$this->assertFalse(self::find("throw new \\FileAction(\$file, 'application/zip', \$name, delete: TRUE);"), 'la forme juste');

	}

}
?>
