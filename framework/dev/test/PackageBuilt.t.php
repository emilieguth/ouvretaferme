<?php
namespace dev;

/**
 * `PackageLib::getSignature()` : en dev, package.c.php et route.c.php ne se reconstruisent que si ce qu'ils lisent
 * a changé. Le test change la date d'une page, d'un observateur et de route.c.php, puis rend à chacun la
 * sienne : chaque changement doit changer l'empreinte, et la date rendue la rendre.
 *
 * L'observateur est le premier du package main : celui d'un package qui manque à une installation, comme
 * subscription à la copie publique du dépôt, n'a pas de chemin.
 *
 * Le premier cas compare les empreintes et non le fichier qui garde la dernière : les requêtes de dev qui
 * arrivent pendant le test le réécrivent. Le second construit pour de bon, ce qui réécrit route.c.php et
 * package.c.php tels qu'ils sont déjà.
 *
 * Lancement : dev/test package=dev file=PackageBuilt
 */
class PackageBuiltTest extends \Test {

	public function testDateChanged(): void {

		require_once \Lime::getPath('framework').'/dev/lib/Package.l.php';

		$libPackage = new PackageLib('main/index');

		$signature = $libPackage->getSignature();

		foreach([
			'page' => \Lime::getPath().'/main/page/index.p.php',
			'observateur' => glob(\Package::getPath('main').'/lib/*.o.php')[0],
			'routes' => \Lime::getPath().'/route.c.php',
		] as $name => $file) {

			$time = filemtime($file);

			try {

				touch($file, $time + 1);
				clearstatcache();

				$this->assertTrue($signature !== $libPackage->getSignature(), $name.' changée');

			} finally {

				touch($file, $time);
				clearstatcache();

			}

			$this->assertEquals($signature, $libPackage->getSignature(), $name.' rendue');

		}

	}

	/**
	 * Une page écrite dans la seconde où la construction commence peut être réécrite dans la même seconde sans
	 * que sa date bouge : la construction ne garde pas d'empreinte, et la requête suivante reconstruit.
	 */
	public function testBuildSameSecond(): void {

		require_once \Lime::getPath('framework').'/dev/lib/Package.l.php';

		$libPackage = new PackageLib('main/index');

		$file = \Lime::getPath().'/main/page/index.p.php';
		$time = filemtime($file);

		try {

			// Une date dans le futur tient lieu de la seconde en cours sans dépendre du moment où la seconde tourne
			touch($file, 4102444800);
			clearstatcache();

			$libPackage->build();

			$this->assertFalse($libPackage->isBuilt(), 'page écrite dans la seconde de la construction');

		} finally {

			touch($file, $time);
			clearstatcache();

		}

	}

}
?>
