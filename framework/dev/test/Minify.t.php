<?php
namespace dev;

/**
 * `MinifyLib` : ce que la route `/minify` accepte d'une liste composée dans l'adresse, et ce qu'elle
 * accepte d'écrire sur le disque.
 *
 * Lancement : dev/test package=dev file=Minify
 */
class MinifyTest extends \Test {

	public function testFilePath(): void {

		$this->assertEquals(LIME_DIRECTORY.'/framework/util/static/js/ajax.js', MinifyLib::getFilePath('util:js/ajax', 'js'));

		// La forme que compose ajax.js en navigation, préfixée de l'app du package
		$this->assertEquals(LIME_DIRECTORY.'/framework/util/static/js/ajax.js', MinifyLib::getFilePath('framework/util:js/ajax', 'js'));
		$this->assertEquals(LIME_DIRECTORY.'/production/series/static/js/series.js', MinifyLib::getFilePath('production/series:js/series', 'js'));
		$this->assertEquals(NULL, MinifyLib::getFilePath('main/util:js/ajax', 'js'));
		$this->assertEquals(NULL, MinifyLib::getFilePath('/util:js/ajax', 'js'));
		$this->assertEquals(NULL, MinifyLib::getFilePath('a/framework/util:js/ajax', 'js'));

		// Ces deux formes, et rien d'autre
		$this->assertEquals(NULL, MinifyLib::getFilePath('main:', 'js'));
		$this->assertEquals(NULL, MinifyLib::getFilePath('util', 'js'));
		$this->assertEquals(NULL, MinifyLib::getFilePath('util:js/../../secret', 'js'));
		$this->assertEquals(NULL, MinifyLib::getFilePath('util:js/ajax?x', 'js'));
		$this->assertEquals(NULL, MinifyLib::getFilePath('x util:js/ajax', 'js'));
		$this->assertEquals(NULL, MinifyLib::getFilePath('packageInconnu:js/ajax', 'js'));

	}

	public function testIsFull(): void {

		$directory = sys_get_temp_dir().'/otf-minify-'.bin2hex(random_bytes(6));

		$this->assertFalse(MinifyLib::isFull($directory, 3, 100));

		mkdir($directory);

		try {

			file_put_contents($directory.'/a.js', str_repeat('a', 40));
			file_put_contents($directory.'/b.js', str_repeat('b', 40));

			$this->assertFalse(MinifyLib::isFull($directory, 3, 100));

			// Le nombre de fichiers
			$this->assertTrue(MinifyLib::isFull($directory, 2, 100));

			// Les octets, sous le nombre de fichiers
			file_put_contents($directory.'/b.js', str_repeat('b', 60));
			$this->assertTrue(MinifyLib::isFull($directory, 3, 100));

		} finally {
			array_map(unlink(...), glob($directory.'/*'));
			rmdir($directory);
		}

	}

}
?>
