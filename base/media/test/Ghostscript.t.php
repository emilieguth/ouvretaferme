<?php
namespace media;

/**
 * Ghostscript lancé dans ses bornes (`GhostscriptLib::run()`) : ce qui se lit, la coupure, les fichiers
 * écrits, et les bornes que le noyau applique là où les signaux ne passent pas.
 *
 * Aucune écriture en base ; les fichiers vivent dans le répertoire temporaire et s'effacent.
 *
 * Lancement : dev/test package=media file=Ghostscript
 */
class GhostscriptTest extends \Test {

	public function testOutput(): void {

		$output = GhostscriptLib::run(['-q', '-dNODISPLAY', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-c', '(zqx-out) print quit'], 5, 256);

		$this->assertEquals(['code' => 0, 'output' => 'zqx-out', 'cut' => FALSE], $output);

	}

	/**
	 * Avec `-sstdout=%stderr`, ce que gs imprime part sur l'erreur standard : la sortie standard seule
	 * ne le voit pas, les deux mêlées le voient.
	 */
	public function testStderr(): void {

		$arguments = ['-q', '-dNODISPLAY', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-sstdout=%stderr', '-c', '(zqx-err) print quit'];

		$this->assertEquals('', GhostscriptLib::run($arguments, 5, 256)['output'], 'la sortie standard seule');
		$this->assertEquals('zqx-err', GhostscriptLib::run($arguments, 5, 256, withStderr: TRUE)['output'], 'les deux sorties mêlées');

	}

	public function testCut(): void {

		$start = hrtime(TRUE);

		$output = GhostscriptLib::run(['-q', '-dNODISPLAY', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-c', '{ (zqx-aaaaaaaa) print } loop'], 20, 1000);

		$this->assertEquals(1000, strlen($output['output']), 'la sortie est coupée à la longueur maximale');
		$this->assertTrue($output['cut'], 'la coupure est dite');
		$this->assertEquals(-1, $output['code'], 'arrêté par la coupure, il n\'a pas fini');
		$this->assertTrue((hrtime(TRUE) - $start) < 5 * 1000000000, 'la coupure arrête le processus sans attendre son délai');

	}

	/**
	 * Un processus qui ignore SIGTERM et écrit sans fin s'arrête dès la coupure de sa sortie, avant le SIGKILL
	 * que `timeout` envoie deux secondes après : c'est donc l'écriture dans le tube fermé qui l'arrête, par un
	 * signal qu'il se fait à lui-même. Le cas tient lieu du gs que le profil AppArmor d'Ubuntu protège des
	 * signaux des autres processus, profil qui ne se pose pas dans le conteneur.
	 */
	public function testCutTermIgnored(): void {

		$start = hrtime(TRUE);

		$output = new \ReflectionMethod(GhostscriptLib::class, 'execute')->invoke(NULL, ['sh', '-c', 'trap "" TERM; while :; do echo zqx-aaaaaaaa; done'], 20, 1000, NULL, FALSE, [], GhostscriptLib::MEMORY, GhostscriptLib::FILE_SIZE, NULL);

		$this->assertTrue($output['cut'], 'la sortie est coupée');
		$this->assertTrue((hrtime(TRUE) - $start) < 1000000000, 'le processus s\'arrête à sa première écriture après la coupure');

	}

	/**
	 * Un PDF écrit sur la sortie standard redirigée vers un fichier, avec une variable d'environnement :
	 * la date fixée par SOURCE_DATE_EPOCH rend les mêmes octets d'un lancement à l'autre.
	 */
	public function testStdoutFile(): void {

		$files = [tempnam(sys_get_temp_dir(), 'gs-test'), tempnam(sys_get_temp_dir(), 'gs-test')];

		try {

			foreach($files as $file) {
				$output = GhostscriptLib::run(['-q', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-sstdout=%stderr', '-sDEVICE=pdfwrite', '-sOutputFile=-', '-c', 'showpage'], 10, 4096, stdoutFile: $file, withStderr: TRUE, environment: ['SOURCE_DATE_EPOCH' => '0']);
				$this->assertEquals(0, $output['code'], 'le PDF est écrit');
			}

			$this->assertTrue(str_starts_with(file_get_contents($files[0]), '%PDF'), 'le fichier reçoit la sortie standard');
			$this->assertEquals(file_get_contents($files[0]), file_get_contents($files[1]), 'la variable d\'environnement passe à gs');

		} finally {
			array_map(unlink(...), $files);
		}

	}

	public function testFileSize(): void {

		$file = tempnam(sys_get_temp_dir(), 'gs-test');

		try {

			$output = GhostscriptLib::run(['-q', '-dNODISPLAY', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-c', '{ (zqx-aaaaaaaa) print } loop'], 20, 256, stdoutFile: $file, fileSize: 4096);

			clearstatcache();

			$this->assertEquals(-1, $output['code'], 'arrêté par sa borne de taille (SIGXFSZ), il n\'a pas fini');
			$this->assertTrue(filesize($file) <= 4096, 'le fichier écrit ne dépasse pas sa borne');

		} finally {
			unlink($file);
		}

	}

	public function testMemory(): void {

		$output = GhostscriptLib::run(['-q', '-dNODISPLAY', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-c', '(zqx-out) print quit'], 5, 256, memory: 1024 * 1024);

		$this->assertTrue($output['code'] !== 0, 'sous sa borne de mémoire, gs ne démarre pas');
		$this->assertEquals('', $output['output']);

	}

	/**
	 * Un gs qui calcule sans fin rend la main dans son délai.
	 */
	public function testTimeout(): void {

		$start = hrtime(TRUE);

		$output = GhostscriptLib::run(['-q', '-dNODISPLAY', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-c', '{} loop'], 2, 256);

		$this->assertTrue((hrtime(TRUE) - $start) < 10 * 1000000000, 'la commande rend la main dans son délai');
		$this->assertEquals(-1, $output['code'], 'arrêtée par timeout, elle n\'a pas fini');

	}

	/**
	 * Un processus que les signaux de `timeout` n'atteignent pas, comme gs sous le profil AppArmor d'Ubuntu,
	 * s'arrête à sa borne de calcul. Le profil ne se pose pas dans le conteneur : `setsid` en donne
	 * l'équivalent, un processus hors du groupe que `timeout` arrête.
	 */
	public function testCpu(): void {

		$file = sys_get_temp_dir().'/gs-test-pid-'.getmypid();

		$output = new \ReflectionMethod(GhostscriptLib::class, 'execute')->invoke(NULL, ['sh', '-c', 'setsid sh -c \'echo $$ > '.$file.'; while :; do :; done\' & sleep 30'], 1, 256, NULL, FALSE, [], GhostscriptLib::MEMORY, GhostscriptLib::FILE_SIZE, NULL);

		$this->assertEquals(-1, $output['code'], 'arrêtée par une borne, elle n\'a pas fini');

		$pid = is_file($file) ? (int)file_get_contents($file) : 0;

		if($this->assertDecorPresent($pid > 0, 'le processus détaché a écrit son numéro') === FALSE) {
			return;
		}

		unlink($file);

		$alive = TRUE;

		for($wait = 0; $wait < 50 and $alive; $wait++) {
			usleep(100000);
			$alive = posix_kill($pid, 0);
		}

		// Un processus resté vivant ne survit pas au test. 9 est SIGKILL, dont la constante n'existe qu'avec l'extension pcntl.
		if($alive) {
			posix_kill($pid, 9);
		}

		$this->assertFalse($alive, 'le processus détaché s\'arrête à sa borne de calcul');

	}

	/**
	 * Un processus qui ignore le SIGTERM de `timeout` calcule jusqu'à sa borne de calcul (SIGXCPU), ou jusqu'au
	 * SIGKILL de `-k` : dans les deux cas, il n'a pas fini.
	 */
	public function testTermIgnored(): void {

		$output = new \ReflectionMethod(GhostscriptLib::class, 'execute')->invoke(NULL, ['sh', '-c', 'trap "" TERM; while :; do :; done'], 1, 256, NULL, FALSE, [], GhostscriptLib::MEMORY, GhostscriptLib::FILE_SIZE, NULL);

		$this->assertEquals(-1, $output['code'], 'arrêté par une borne, il n\'a pas fini');

	}

	/**
	 * Un fichier ouvert par PHP, comme une connexion à la base ou à Redis, ne passe pas au processus.
	 */
	public function testDescriptors(): void {

		$file = tempnam(sys_get_temp_dir(), 'gs-test-descriptor');
		$handle = fopen($file, 'r');

		try {

			$output = new \ReflectionMethod(GhostscriptLib::class, 'execute')->invoke(NULL, ['sh', '-c', 'ls -l /proc/self/fd'], 5, 65536, NULL, FALSE, [], GhostscriptLib::MEMORY, GhostscriptLib::FILE_SIZE, NULL);

			$this->assertEquals(0, $output['code']);
			$this->assertTrue(str_contains($output['output'], '/dev/null'), 'le processus a listé ses descripteurs');
			$this->assertFalse(str_contains($output['output'], $file), 'le fichier ouvert par PHP ne lui passe pas');

		} finally {
			fclose($handle);
			unlink($file);
		}

	}

	/**
	 * Le processus ne peut écrire aucun fichier core, même en relevant sa limite souple : un core de gs porterait
	 * en clair le fichier qu'il lisait.
	 */
	public function testCore(): void {

		$output = new \ReflectionMethod(GhostscriptLib::class, 'execute')->invoke(NULL, ['cat', '/proc/self/limits'], 5, 65536, NULL, FALSE, [], GhostscriptLib::MEMORY, GhostscriptLib::FILE_SIZE, NULL);

		$this->assertEquals(1, preg_match('/^Max core file size\s+(\S+)\s+(\S+)/m', $output['output'], $match), 'le processus a lu ses limites');
		$this->assertEquals(['0', '0'], array_slice($match, 1), 'les limites souple et dure des fichiers core sont nulles');

	}

	/**
	 * Le processus ne voit que PATH réduit aux répertoires du système, son répertoire temporaire et ce que l'appelant
	 * ajoute : rien de l'environnement de PHP, et l'appelant ne remplace pas PATH.
	 */
	public function testEnvironment(): void {

		$output = new \ReflectionMethod(GhostscriptLib::class, 'execute')->invoke(NULL, ['env'], 5, 65536, NULL, FALSE, ['PATH' => '/zqx', 'ZQX' => 'zqx-env'], GhostscriptLib::MEMORY, GhostscriptLib::FILE_SIZE, NULL);

		$variables = explode("\n", trim($output['output']));
		sort($variables);

		// Le `env` de uutils pose RUST_SIGPIPE=default pour les programmes Rust, gs l'ignore.
		$this->assertEquals(['PATH=/usr/bin:/bin', 'ZQX=zqx-env'], array_values(preg_grep('/^(TMPDIR|RUST_SIGPIPE=default$)/', $variables, PREG_GREP_INVERT)), 'PATH réduit, la variable de l\'appelant, et rien d\'autre');
		$this->assertEquals(1, count(preg_grep('/^TMPDIR='.preg_quote(sys_get_temp_dir().'/'.GhostscriptLib::DIRECTORY, '/').'/', $variables)), 'le répertoire temporaire est le répertoire privé');

	}

	public function testAbsent(): void {

		$output = new \ReflectionMethod(GhostscriptLib::class, 'execute')->invoke(NULL, ['gs-zqx-absent'], 5, 256, NULL, FALSE, [], GhostscriptLib::MEMORY, GhostscriptLib::FILE_SIZE, NULL);

		$this->assertEquals(['code' => 127, 'output' => '', 'cut' => FALSE], $output, 'un binaire absent rend le code de timeout');

	}

	/**
	 * Le répertoire privé est le répertoire courant et temporaire du processus, et s'efface après lui.
	 */
	public function testDirectory(): void {

		$output = new \ReflectionMethod(GhostscriptLib::class, 'execute')->invoke(NULL, ['sh', '-c', 'pwd; echo $TMPDIR; touch laisse.txt'], 5, 4096, NULL, FALSE, ['TMPDIR' => '/tmp', 'PATH' => '/zqx'], GhostscriptLib::MEMORY, GhostscriptLib::FILE_SIZE, NULL);

		$lines = explode("\n", trim($output['output']));

		$this->assertEquals(2, count($lines));
		$this->assertTrue(str_starts_with($lines[0], sys_get_temp_dir().'/'.GhostscriptLib::DIRECTORY), 'le processus tourne dans le répertoire privé');
		$this->assertEquals($lines[0], $lines[1], 'le répertoire privé est le répertoire temporaire, que l\'appelant ne remplace pas');
		$this->assertFalse(is_dir($lines[0]), 'le répertoire privé s\'efface avec ce qu\'il contient');

	}


	/**
	 * Le texte d'un PDF qui en porte un se lit page par page sur le serveur ; un PDF dont une page n'a
	 * pas assez de texte, qui porte une image large, ou qui ne se lit pas, rend `NULL` et part à l'OCR.
	 */
	public function testTextPages(): void {

		$first = 'Facture F 2026-0042 du 1er octobre 2026, Les Graines du Causse, total TTC 16,88 EUR';
		$second = 'Conditions de paiement a trente jours fin de mois, penalites de retard';

		$pages = GhostscriptLib::getTextPages(self::getPdf([$first, $second]));

		$this->assertEquals(2, count($pages ?? []), 'une page de texte par page du PDF');
		$this->assertTrue(str_contains($pages[0] ?? '', 'Les Graines du Causse') and str_contains($pages[1] ?? '', 'trente jours'), 'chaque page porte son texte');

		$this->assertEquals(NULL, GhostscriptLib::getTextPages(self::getPdf([$first, 'Page 2'])), 'une page presque vide : une image de texte, peut-être');
		$this->assertEquals(NULL, GhostscriptLib::getTextPages(self::getPdf([$first], 2000)), 'une image large : un scan sous une couche de texte');
		$this->assertEquals(2, count(GhostscriptLib::getTextPages(self::getPdf([$first, $second], 200)) ?? []), 'un logo ne change rien');
		$this->assertEquals(NULL, GhostscriptLib::getTextPages(str_replace('/Width 200', '/Width 7 0 R', self::getPdf([$first], 200))), 'une largeur qui ne se lit pas compte comme large');
		$this->assertEquals(NULL, GhostscriptLib::getTextPages(str_replace('/Subtype /Image', '/Subtype /Im#61ge', self::getPdf([$first], 2000))), 'un nom écrit en échappements');
		$this->assertEquals(NULL, GhostscriptLib::getTextPages(str_replace('/Width 200', '/Width 200 /Width 2000', self::getPdf([$first], 200))), 'une seconde largeur, large');
		$this->assertEquals(NULL, GhostscriptLib::getTextPages('%PDF-1.4 illisible'), 'un fichier qui ne se lit pas');

	}

	/**
	 * Une image large en bandeau, un logo, ne fait partir le PDF à l'OCR que si l'appelant ne juge pas son
	 * texte suffisant ; une image large et haute, ou de hauteur illisible, l'y fait toujours partir.
	 */
	public function testTextPagesWithBanner(): void {

		$first = 'Facture F 2026-0042 du 1er octobre 2026, Les Graines du Causse, total TTC 16,88 EUR';

		$banner = self::getPdf([$first], 2000);
		$seen = [];

		$pages = GhostscriptLib::getTextPages($banner, function(array $pages) use(&$seen) {
			$seen = $pages;
			return TRUE;
		});

		$this->assertEquals(1, count($pages ?? []), 'le bandeau ne compte pas quand le texte suffit');
		$this->assertTrue(str_contains($seen[0] ?? '', 'Les Graines du Causse'), 'l\'appelant juge les pages lues');
		$this->assertEquals(NULL, GhostscriptLib::getTextPages($banner, fn(array $pages) => FALSE), 'ni quand il ne suffit pas');
		$this->assertEquals(NULL, GhostscriptLib::getTextPages($banner), 'ni sans appelant qui juge');
		$this->assertEquals(NULL, GhostscriptLib::getTextPages(str_replace('/Height 1 ', '/Height 1000 ', $banner), fn(array $pages) => TRUE), 'une image large et haute : un scan');
		$this->assertEquals(NULL, GhostscriptLib::getTextPages(str_replace('/Height 1 ', '/Height 7 0 R ', $banner), fn(array $pages) => TRUE), 'une hauteur qui ne se lit pas');
		$this->assertEquals(NULL, GhostscriptLib::getTextPages(str_replace('/Height 1 ', '/Height 1 /Height 1000 ', $banner), fn(array $pages) => TRUE), 'une seconde hauteur');

	}

	/**
	 * Un PDF d'une page par texte, en Helvetica, et sur la première page une image de `$imageWidth`
	 * pixels de large quand elle est donnée.
	 *
	 * @param string[] $texts
	 */
	private static function getPdf(array $texts, ?int $imageWidth = NULL): string {

		$count = count($texts);
		$objects = [];

		$objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
		$objects[2] = '<< /Type /Pages /Kids ['.implode(' ', array_map(fn(int $index) => (4 + 2 * $index).' 0 R', array_keys($texts))).'] /Count '.$count.' >>';
		$objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';

		$image = 4 + 2 * $count;

		foreach($texts as $index => $text) {

			$content = 'BT /F1 12 Tf 50 750 Td ('.$text.') Tj ET';
			$xObject = ($imageWidth !== NULL and $index === 0) ? ' /XObject << /Im1 '.$image.' 0 R >>' : '';

			if($xObject !== '') {
				$content .= ' q 100 0 0 50 50 600 cm /Im1 Do Q';
			}

			$objects[4 + 2 * $index] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R >>'.$xObject.' >> /Contents '.(5 + 2 * $index).' 0 R >>';
			$objects[5 + 2 * $index] = '<< /Length '.strlen($content).' >>'."\n".'stream'."\n".$content."\n".'endstream';

		}

		if($imageWidth !== NULL) {
			$pixels = str_repeat("\x80", $imageWidth);
			$objects[$image] = '<< /Type /XObject /Subtype /Image /Width '.$imageWidth.' /Height 1 /ColorSpace /DeviceGray /BitsPerComponent 8 /Length '.strlen($pixels).' >>'."\n".'stream'."\n".$pixels."\n".'endstream';
		}

		$pdf = '%PDF-1.4'."\n";
		$offsets = [];

		foreach($objects as $number => $object) {
			$offsets[$number] = strlen($pdf);
			$pdf .= $number.' 0 obj'."\n".$object."\n".'endobj'."\n";
		}

		$xref = strlen($pdf);
		$pdf .= 'xref'."\n".'0 '.(count($objects) + 1)."\n".'0000000000 65535 f '."\n";

		foreach($offsets as $offset) {
			$pdf .= sprintf('%010d 00000 n ', $offset)."\n";
		}

		return $pdf.'trailer'."\n".'<< /Size '.(count($objects) + 1).' /Root 1 0 R >>'."\n".'startxref'."\n".$xref."\n".'%%EOF';

	}

}
?>
