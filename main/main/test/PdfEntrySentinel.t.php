<?php
namespace main;

/**
 * Tout PDF du produit passe par un seul lanceur et un seul script d'impression.
 *
 * Sur une instance coupée, la marque « SANS VALEUR LÉGALE » se pose dans `main/main/nodejs/pdf.js`,
 * et le verrou ne lui arrive que par `PdfLib::execute()`. Les deux bouts se tiennent ici : un fichier
 * PHP qui composerait sa propre commande vers `pdf.js` ne dirait pas le verrou, et un second script
 * qui imprimerait un PDF ne poserait pas la marque. Aucun des deux ne se verrait en dev ni en
 * production, où le verrou n'est jamais posé.
 *
 * Le même contrat vaut pour `image.js`, l'autre script qui pilote Chrome : le verrou qui borne son Chrome au site
 * ne lui arrive que par `UserAvatarLib::execute()`. Que ces deux méthodes lisent bien le verrou se contrôle dans
 * `OutboundSentinel.t.php`.
 *
 * La commande elle-même ne s'écrit qu'une fois, dans `ChromeLib::run()`, seul fichier qui nomme les deux scripts,
 * et seules ces deux méthodes l'appellent : un troisième appelant lancerait un Chrome sans dire le verrou.
 *
 * `pdf.js` refuse en plus d'imprimer sans `--cutOff` (`PdfMark.t.php`), ce qui arrête à l'exécution
 * ce que cet inventaire n'arrête qu'à la relecture. Les fichiers de test ne sont pas lus : ils ne
 * produisent pas un document du produit, et `PdfMark.t.php` lance `pdf.js` à nu pour éprouver ce refus.
 *
 * `ChromeLib::run()` plafonne aussi les Chrome d'une instance coupée et borne leur durée (`ChromeCap.t.php`).
 *
 * Troisième bout : `PdfLib::setCutOff()` marque hors d'une instance coupée, pour un test ou un
 * échantillon. Appelé par le produit, il marquerait de vrais documents en production : seul un
 * fichier de test l'appelle.
 *
 * Lancement : dev/test package=main file=PdfEntrySentinel
 */
class PdfEntrySentinelTest extends \Test {

	/** Chaque script qui pilote Chrome, et son lanceur, seul fichier PHP dont une chaine le nomme. */
	const LAUNCHERS = [
		'nodejs/pdf.js' => 'main/main/lib/Chrome.l.php',
		'nodejs/image.js' => 'main/main/lib/Chrome.l.php',
	];

	/** La méthode qui lance, la classe qui la porte, et ce qui borne la durée de sa commande. */
	const CAP_METHOD = 'run';
	const CAP_CLASS = 'ChromeLib';
	const CAP_COMMAND = 'timeout --kill-after=';

	/** Les seuls fichiers qui appellent le lanceur : chacun lit le verrou de l'instance avant (`OutboundSentinel.t.php`). */
	const CALLERS = [
		'base/user/lib/UserAvatar.l.php',
		'main/main/lib/Pdf.l.php',
	];

	/** Le script, seul fichier JS qui demande un PDF à Chromium. */
	const PRINTER = 'main/main/nodejs/pdf.js';

	/** La méthode qui marque hors d'une instance coupée, réservée aux tests. */
	const MARKER = 'setCutOff';

	/** Le dossier des scripts Node du produit, que `SentinelLib::getFiles()` ne parcourt pas. */
	const NODE_DIRECTORY = 'main/main/nodejs';

	public function testOnlyLauncherNamesScript(): void {

		$found = [];

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(str_ends_with($file, '.t.php')) {
				continue;
			}

			$code = file_get_contents($path);

			foreach(array_keys(self::LAUNCHERS) as $script) {

				if(str_contains($code, $script) === FALSE) {
					continue;
				}

				foreach(\dev\SentinelLib::getTokens($code) as [$type, $text, $line]) {

					if(in_array($type, [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], TRUE) and str_contains($text, $script)) {
						$found[$script][$file][] = $line;
					}

				}

			}

		}

		foreach(self::LAUNCHERS as $script => $launcher) {

			$this->assertTrue(isset($found[$script][$launcher]), $launcher.' ne nomme plus '.$script.' dans une chaine : si le lanceur a changé de fichier, corriger LAUNCHERS dans ce test');

			unset($found[$script][$launcher]);

			$breaches = [];

			foreach($found[$script] ?? [] as $file => $lines) {
				$breaches[] = $file.':'.implode(',', $lines);
			}

			$this->assertEquals([], $breaches, 'commande vers '.$script.' composée hors de '.$launcher.', sans le verrou de l\'instance, sans plafond ni durée : passer par \main\PdfLib::execute() pour pdf.js, par une méthode publique de \user\UserAvatarLib pour image.js : '.implode(' · ', $breaches));

		}

	}

	/**
	 * `ChromeLib::run()` ne reçoit le verrou de personne : il lance ce qu'on lui donne. Un appelant de plus
	 * lancerait donc `pdf.js` sans marque ou un Chrome sans filtre, et ne se verrait ni en dev ni en production.
	 */
	public function testOnlyCallersRunChrome(): void {

		$found = [];

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(str_ends_with($file, '.t.php')) {
				continue;
			}

			$code = file_get_contents($path);

			if(str_contains($code, self::CAP_CLASS) === FALSE) {
				continue;
			}

			$lines = self::findRunCalls(\dev\SentinelLib::getTokens($code));

			if($lines !== []) {
				$found[$file] = $file.':'.implode(',', $lines);
			}

		}

		$breaches = array_values(array_diff_key($found, array_flip(self::CALLERS)));
		$missing = array_values(array_diff(self::CALLERS, array_keys($found)));

		$this->assertEquals([], $breaches, 'appel de \main\ChromeLib::run() hors de ses deux appelants, donc un Chrome lancé sans le verrou de l\'instance : passer par \main\PdfLib::execute() pour un PDF, par une méthode publique de \user\UserAvatarLib pour une image : '.implode(' · ', $breaches));

		$this->assertEquals([], $missing, 'fichier déclaré dans CALLERS qui n\'appelle plus \main\ChromeLib::run() : s\'il lance son script autrement, y revenir ; si le lanceur a changé de fichier, corriger CALLERS dans ce test : '.implode(' · ', $missing));

	}

	/**
	 * Sur une instance coupée, la durée d'un rendu est bornée par `timeout`, autour de la seule commande.
	 */
	public function testLauncherBoundsCommand(): void {

		$launcher = array_unique(self::LAUNCHERS);

		$this->assertEquals(1, count($launcher), 'les scripts de LAUNCHERS n\'ont plus un seul lanceur : la commande ne s\'écrit qu\'une fois, dans \main\ChromeLib::run()');

		$bounded = FALSE;

		foreach(\dev\SentinelLib::getTokens(file_get_contents(\dev\SentinelLib::getRoot().'/'.first($launcher))) as [$type, $text]) {

			if($type === T_CONSTANT_ENCAPSED_STRING and str_contains($text, self::CAP_COMMAND)) {
				$bounded = TRUE;
			}

		}

		$this->assertTrue($bounded, first($launcher).' ne lance plus sa commande sous « timeout --kill-after », donc sans durée sur une instance coupée : la remettre devant node dans \main\ChromeLib::run()');

	}

	public function testDetectorFindsRunCalls(): void {

		$find = fn(string $code) => self::findRunCalls(\dev\SentinelLib::getTokens("<?php\n".$code));

		$this->assertEquals([2], $find('ChromeLib::run($a, $b);'), 'nom court');
		$this->assertEquals([2], $find('\main\ChromeLib::run($a, $b);'), 'nom qualifié');
		$this->assertEquals([2], $find('chromelib::RUN($a, $b);'), 'PHP ne distingue pas la casse');
		$this->assertEquals([], $find('ChromeLib::runVisitor($a); OtherLib::run($a); $a = ChromeLib::KILL; function run() {}'), 'une autre méthode, une autre classe, une constante, une déclaration');

	}

	public function testOnlyPdfScriptPrints(): void {

		$files = \dev\SentinelLib::getFiles('.js');
		$tracked = \dev\SentinelLib::getTracked();

		foreach(glob(\dev\SentinelLib::getRoot().'/'.self::NODE_DIRECTORY.'/*.js') as $path) {

			$file = self::NODE_DIRECTORY.'/'.basename($path);

			// Comme `SentinelLib::getFiles()` : un script d'essai qu'une fenêtre pose ici sans le suivre n'est pas lu
			if($tracked === NULL or isset($tracked[$file])) {
				$files[$file] = $path;
			}

		}

		$found = [];
		$unread = [];

		foreach($files as $file => $path) {

			$code = $this->getScriptCode($path);

			if($code === NULL) {
				$unread[] = $file;
			} else if(preg_match('/\.pdf\(|printToPDF|createPDFStream/', $code) === 1) {
				$found[] = $file;
			}

		}

		$this->assertEquals([], $unread, 'script qui ne se lit pas sans ses commentaires, donc que cet inventaire sauterait : revoir l\'expression de getScriptCode() : '.implode(' · ', $unread));

		$this->assertTrue(in_array(self::PRINTER, $found, TRUE), self::PRINTER.' n\'imprime plus par page.pdf() : si l\'impression a changé de fichier ou de forme, corriger PRINTER ou le motif dans ce test');

		$breaches = array_values(array_diff($found, [self::PRINTER]));

		$this->assertEquals([], $breaches, 'script qui imprime un PDF hors de '.self::PRINTER.', donc sans la marque d\'une instance coupée : imprimer par \main\PdfLib::execute(), ou y porter la marque : '.implode(' · ', $breaches));

	}

	public function testOnlyTestsMarkOutsideLock(): void {

		$breaches = [];

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(str_ends_with($file, '.t.php')) {
				continue;
			}

			$code = file_get_contents($path);

			// PHP ne distingue pas la casse d'un nom de méthode : `setcutoff()` appelle la même
			if(stripos($code, self::MARKER) === FALSE) {
				continue;
			}

			$tokens = \dev\SentinelLib::getTokens($code);

			foreach($tokens as $position => [$type, $text, $line]) {

				// Un appel statique, sur quelque nom de classe que ce soit : la déclaration suit `function`, pas `::`
				if($type === T_STRING and strcasecmp($text, self::MARKER) === 0 and ($tokens[$position - 1][0] ?? NULL) === T_DOUBLE_COLON) {
					$breaches[] = $file.':'.$line;
				}

			}

		}

		$this->assertEquals([], $breaches, 'appel de PdfLib::setCutOff() hors d\'un fichier de test, qui marquerait « SANS VALEUR LÉGALE » de vrais documents hors d\'une instance coupée : le retirer, le verrou de l\'instance se lit déjà dans \main\PdfLib::execute() : '.implode(' · ', $breaches));

	}

	/**
	 * Les lignes des appels statiques de `run()` sur `ChromeLib`, sous quelque écriture de son nom que ce soit.
	 * @return array<int>
	 */
	private static function findRunCalls(array $tokens): array {

		$lines = [];

		foreach($tokens as $position => [$type, $text, $line]) {

			if(
				$type === T_STRING and strcasecmp($text, self::CAP_METHOD) === 0 and
				($tokens[$position - 1][0] ?? NULL) === T_DOUBLE_COLON and
				strcasecmp(basename(str_replace('\\', '/', $tokens[$position - 2][1] ?? '')), self::CAP_CLASS) === 0
			) {
				$lines[] = $line;
			}

		}

		return $lines;

	}

	/**
	 * Le script sans ses commentaires, pour qu'un script qui ne ferait plus que citer `page.pdf()` ne passe pas
	 * pour l'imprimer. Une chaine est reconnue avant un commentaire et gardée : une adresse `https://` n'emporte
	 * pas la fin de sa ligne. Rend NULL si l'expression échoue, plutôt qu'un script lu vide.
	 */
	private function getScriptCode(string $path): ?string {

		return preg_replace_callback(
			'~("(?:\\\\.|[^"\\\\\n])*+"|\'(?:\\\\.|[^\'\\\\\n])*+\'|`(?:\\\\.|[^`\\\\])*+`)|/\*.*?\*/|//[^\n]*~s',
			fn(array $match) => $match[1] ?? '',
			file_get_contents($path)
		);

	}

}
?>
