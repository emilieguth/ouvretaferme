<?php
namespace financialYear;

/**
 * Le séparateur d'un FEC se lit une fois par fichier, jamais à chaque ligne.
 *
 * extractLineElements() recevait l'import et relisait son séparateur par extractDelimiter(), qui
 * redécoupe tout le contenu : la lecture d'un fichier croissait comme le carré de son nombre de
 * lignes, 12 à 13 s sur 13 à 14 passées à relire le séparateur pour un fichier de 20 000 lignes (mesuré le
 * 2026-11-22). Le séparateur est désormais un argument, lu par l'appelant avant sa boucle.
 *
 * Le test lit la signature par réflexion et le source, faute de pouvoir compter les découpages.
 * Il cherche dans le source deux formes littérales, `extractDelimiter(` et `getContentLines(`
 * (WHOLE_FILE), et vérifie :
 * - que le premier argument de extractLineElements() s'appelle `$delimiter` et est une chaîne, et
 *   qu'aucun argument n'a exactement le type Import ;
 * - que le corps de la méthode ne contient aucune des deux formes ;
 * - que chaque appel des trois Libs passe une variable en premier argument, et que le texte qui va
 *   du `foreach(… as $line)` de sa fonction jusqu'à la fin de l'appel ne contient aucune des deux
 *   formes ;
 * - que chaque appel est rattaché à une telle boucle de sa fonction, sinon le test échoue plutôt
 *   que de le laisser passer.
 *
 * Trous déclarés, la recherche ne connaissant que ces deux formes et ne suivant ni les appels ni la
 * fin des boucles :
 * - toute autre lecture du fichier entier, dans le corps de la méthode comme dans la boucle : un
 *   découpage direct du contenu (`explode("\n", $eImport['content'])`), une méthode qui appelle
 *   getContentLines() dans son corps (countLines(), extractFirstDate(), countOpening(),
 *   extractLines()), ou le contenu passé à la méthode par un argument typé chaîne ;
 * - une variable de séparateur recalculée dans la boucle par une fonction intermédiaire
 *   (`$d = self::delimiterOf($eImport);`) ;
 * - une des deux formes placée après l'appel dans la même boucle, qui se rejoue pourtant au tour
 *   suivant ;
 * - un appel dans une boucle d'une autre forme précédée, dans la même fonction, d'une boucle
 *   `as $line` : il est rattaché à celle-ci, et le texte contrôlé, plus large, couvre quand même la
 *   sienne ;
 * - l'import passé par un argument sans type, nullable ou sous une union, la signature n'étant
 *   comparée qu'au type Import exact.
 * La recherche relève en revanche une des deux formes passée en argument, l'intermédiaire passé en
 * argument et une des deux formes placée devant une boucle intérieure.
 *
 * Lancement : dev/test package=financialYear file=ImportDelimiterSentinel
 */
class ImportDelimiterSentinelTest extends \Test {

	const FILES = [
		'accounting/financialYear/lib/Import.l.php',
		'accounting/financialYear/lib/FecVerify.l.php',
		'accounting/financialYear/lib/Reprise.l.php',
	];

	// Les deux lectures du fichier entier que la recherche connaît, les autres étant déclarées en trou
	const WHOLE_FILE = '/extractDelimiter\(|getContentLines\(/';

	public function testSignatureTakesTheDelimiter(): void {

		$parameters = new \ReflectionMethod(ImportLib::class, 'extractLineElements')->getParameters();

		$this->assertEquals('delimiter', $parameters[0]->getName(), 'le premier argument est le séparateur');
		$this->assertEquals('string', (string)$parameters[0]->getType(), 'le séparateur est une chaîne');

		foreach($parameters as $parameter) {
			$this->assertTrue((string)$parameter->getType() !== Import::class, 'aucun argument ne porte l\'import, donc son contenu : '.$parameter->getName());
		}

	}

	public function testBodyDoesNotReadTheWholeFile(): void {

		$method = new \ReflectionMethod(ImportLib::class, 'extractLineElements');
		$lines = file($method->getFileName());
		$body = implode('', array_slice($lines, $method->getStartLine(), $method->getEndLine() - $method->getStartLine()));

		$this->assertTrue(preg_match(self::WHOLE_FILE, $body) === 0, 'extractLineElements() ne relit pas le fichier');

	}

	public function testLoopsDoNotReadTheWholeFile(): void {

		$calls = 0;

		foreach(self::FILES as $file) {

			$found = $this->findInLoops(file_get_contents(LIME_DIRECTORY.'/'.$file));
			$calls += $found['calls'];

			// Un appel qu'aucune boucle `foreach(… as $line)` de sa fonction ne précède n'est pas compté :
			// chaque appel du fichier doit l'être, ou la recherche s'étend à sa forme de boucle.
			$this->assertEquals($found['total'], $found['calls'], $file.' appelle extractLineElements() hors d\'une boucle foreach(… as $line), que la recherche ne lit pas : l\'y étendre');

			$this->assertEquals([], $found['defects'], $file.' relit le fichier dans une boucle sur ses lignes, ou passe au séparateur autre chose qu\'une variable lue avant la boucle, lignes '.implode(', ', $found['defects']));

		}

		// Les six boucles de l'import, de la vérification et de la reprise (mesuré le 2026-11-22) : un
		// compte plus bas dit que la recherche ne les voit plus, pas qu'elles ont disparu.
		$this->assertTrue($calls >= 6, 'la recherche voit les boucles qui lisent les lignes ('.$calls.' trouvées)');

	}

	/**
	 * La recherche sait trouver : les trois formes du défaut qu'elle couvre sont relevées, la forme
	 * correcte ne l'est pas.
	 */
	public function testFinderCatchesTheDefect(): void {

		$source = <<<'PHP'
		foreach($lines as $line) {
			$cols = self::extractLineElements(self::extractDelimiter($eImport['content']), $line, $headerCols, $headerModel);
		}
		foreach($lines as $line) {
			$delimiter = ImportLib::extractDelimiter($eImport['content']);
			foreach($cases as $case) {
				$found[] = $case;
			}
			[$a, $b] = ImportLib::extractLineElements($delimiter, $line, $headerCols, $headerModel);
		}
		foreach($lines as $line) {
			$cols = self::extractLineElements(self::delimiterOf($eImport), $line, $headerCols, $headerModel);
		}
		$delimiter = self::extractDelimiter($eImport['content']);
		foreach($lines as $line) {
			$cols = self::extractLineElements($delimiter, $line, $headerCols, $headerModel);
		}
		PHP;

		$found = $this->findInLoops($source);

		$this->assertEquals(4, $found['calls'], 'les quatre appels sont vus');
		$this->assertEquals(4, $found['total'], 'les quatre appels sont comptés');
		$this->assertEquals([2, 9, 12], $found['defects'], 'la relecture directe, celle d\'avant une boucle intérieure et l\'intermédiaire sont relevées, la forme correcte non');

		$found = $this->findInLoops(<<<'PHP'
		function a() {
			foreach($lines as $index => $line) {
				$cols = self::extractLineElements(self::extractDelimiter($content), $line, $headerCols, $headerModel);
			}
		}
		function b() {
			while($row = array_shift($rows)) {
				$cols = self::extractLineElements($delimiter, $row, $headerCols, $headerModel);
			}
		}
		PHP);

		$this->assertEquals([3], $found['defects'], 'une boucle à clé est lue comme les autres');
		$this->assertEquals([1, 2], [$found['calls'], $found['total']], 'un appel dans une autre forme de boucle est compté sans être vu, ce que testLoopsDoNotReadTheWholeFile() refuse');

	}

	/**
	 * Pour chaque appel à extractLineElements() rattaché à une boucle `foreach(… as $line)` de sa
	 * fonction : le séparateur passé est une variable, et le texte qui va de cette boucle jusqu'à la fin
	 * de l'appel ne contient aucune forme de WHOLE_FILE. Les autres appels ne sont que comptés dans
	 * total, que l'appelant compare à calls. Les lignes rendues sont celles des appels fautifs.
	 */
	private function findInLoops(string $source): array {

		$calls = 0;
		$defects = [];

		// Les appels seuls, par leur ::, et non la déclaration ni les commentaires qui citent la méthode
		preg_match_all('/::extractLineElements\(([^;]*);/', $source, $matches, PREG_OFFSET_CAPTURE);

		foreach($matches[0] as $index => [$call, $offset]) {

			// La boucle sur les lignes du fichier, et non une boucle intérieure qui la couperait
			if(preg_match_all('/foreach\([^)]*as (\$[a-zA-Z]+ => )?\$line\)/', substr($source, 0, $offset), $loops, PREG_OFFSET_CAPTURE) === 0) {
				continue;
			}

			$loop = end($loops[0])[1];
			$segment = substr($source, $loop, $offset + strlen($call) - $loop);

			// Une boucle d'une fonction précédente ne contient pas l'appel
			if(preg_match('/\bfunction\s/', $segment) === 1) {
				continue;
			}

			$calls++;

			if(
				preg_match('/^\$[a-zA-Z]+\s*,/', $matches[1][$index][0]) !== 1 or
				preg_match(self::WHOLE_FILE, $segment) === 1
			) {
				$defects[] = substr_count(substr($source, 0, $offset), "\n") + 1;
			}

		}

		return ['calls' => $calls, 'total' => count($matches[0]), 'defects' => $defects];

	}

}
?>
