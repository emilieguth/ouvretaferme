<?php
namespace quotation;

/**
 * Test-sentinelle : aucune écriture directe sur les quatre modules que la saisie sans compte
 * a rendus ambigus.
 *
 * `Suggestion`, `Response`, `ReferenceDaily` et `Respondent` portent tous une paire de
 * colonnes exclusives, une ferme **ou** une réponse, et l'invariant « exactement une des
 * deux » n'est tenu par **rien en base**. Les deux clés uniques ne peuvent structurellement
 * pas l'attraper, MySQL tenant deux NULL pour distincts : mesuré, une ligne sans porteur
 * passe les deux clés autant de fois qu'on veut. Il n'est donc tenu que par des gardes en
 * PHP, dans `SuggestionLib::create()` et les deux fabrications de `ReferenceLib`. Une
 * écriture qui passe à côté du Lib passe aussi à côté d'elles, sans erreur et sans ligne
 * visible ensuite.
 *
 * La règle générale existe déjà dans `.claude/rules/code.md` (« toute écriture passe par le Lib du
 * module »), mais elle est lue par les sessions que le sujet ne concerne pas et ne dit rien à
 * celui qui écrira dans un autre package dans un an. Ce test, si.
 *
 * Il lit chaque fichier PHP du dépôt avec l'analyseur lexical, repère les chaînes qui partent
 * de `<Module>::model()` ou de `new <Module>Model()` et y cherche un verbe d'écriture. Toute
 * écriture trouvée doit être **déclarée** dans `ALLOWED` avec sa raison, et toute déclaration
 * qui ne correspond plus à rien fait échouer le test : le trou se voit dans les deux sens.
 *
 * ⚠️ Ce qu'il ne voit pas, et qui est déclaré plutôt que tu : `ReferenceLib::insert()` reçoit
 * le modèle en paramètre (`\ModuleModel`) et écrit par lots. Ses appelants passent bien par
 * `<Module>::model()`, donc la chaîne est vue, mais le verbe est ailleurs — c'est pourquoi
 * `BATCH` déclare cette méthode et ses modules, et exige qu'elle existe encore.
 *
 * Lancement : dev/test package=quotation file=DirectWriteSentinel
 */
class DirectWriteSentinelTest extends \Test {

	/** Les quatre modules dont une ligne peut appartenir à deux porteurs différents. */
	const MODULES = ['Suggestion', 'Response', 'ReferenceDaily', 'Respondent'];

	const VERBS = ['insert', 'update', 'delete'];

	/**
	 * Les écritures directes admises, par fichier puis par `<Module>.<verbe>`, avec leur nombre
	 * d'occurrences et leur raison.
	 *
	 * Une entrée dit pourquoi cette écriture ne peut pas passer par le Lib, ou pourquoi elle
	 * n'a pas à traverser la garde. Une écriture qui fabrique une ligne neuve n'a jamais sa
	 * place ici : c'est exactement ce que la garde protège.
	 *
	 * Le nombre est déclaré parce que la raison vaut pour une ligne relue, pas pour le verbe :
	 * sans lui, une seconde écriture du même verbe dans le même fichier passerait sous la
	 * première, sans que personne l'ait lue.
	 */
	const ALLOWED = [
		'quotation/lib/Suggestion.l.php' => [
			// Met à jour deux colonnes d'une ligne existante et **ne peut pas** en écrire d'autres :
			// `Module::update($e, $values)` borne la clause SET aux clés du tableau de valeurs
			// (`framework/core/Module.php:3934-3947`). Aucun porteur ne s'y perd.
			'Suggestion.update' => [1, 'prolonge endsAt et updatedAt sur une ligne existante, SET borné à ces deux colonnes'],
		],
		'quotation/lib/Reference.l.php' => [
			// L'arrêté efface la journée entière avant de la réécrire, et la purge le détail sorti
			// de la rétention : deux suppressions de masse, que `delete()` du Lib ne sait pas
			// exprimer et qui ne fabriquent aucune ligne.
			'ReferenceDaily.delete' => [2, 'computeDay() efface la journée entière avant de la réécrire, purge() le détail au-delà de DAILY_RETENTION'],
			'Respondent.delete' => [1, 'computeDay() efface la journée entière avant de la réécrire'],
		],
	];

	/**
	 * L'écriture par lots de l'arrêté : la méthode qui la porte, et les modules qu'elle écrit.
	 *
	 * Elle reçoit le modèle en paramètre, donc l'analyse voit la chaîne chez l'appelant sans y
	 * voir le verbe. Déclarée ici pour que le trou soit lisible, et vérifiée : si la méthode
	 * disparaît ou change de nom, le test le dit.
	 */
	const BATCH = ['quotation\ReferenceLib' => 'insert'];

	/** Les fichiers PHP du dépôt, indexés par leur chemin depuis le package. */
	private function getFiles(): array {

		$files = [];

		foreach(\Package::getList() as $package => $app) {

			$path = \Package::getPath($package);

			if(is_dir($path) === FALSE) {
				continue;
			}

			$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));

			foreach($iterator as $file) {

				if(
					str_ends_with($file->getFilename(), '.php') === FALSE or
					str_contains($file->getPathname(), '/nodejs/') or
					str_contains($file->getPathname(), '/perso/') or
					// Les modèles générés portent le corps des méthodes du Crud : c'est la
					// définition de « passer par le Lib », pas son contournement.
					str_ends_with($file->getFilename(), '.m.php')
				) {
					continue;
				}

				$files[$package.'/'.substr($file->getPathname(), strlen($path) + 1)] = $file->getPathname();

			}

		}

		ksort($files);

		return $files;

	}

	/**
	 * Les écritures directes d'un code source, en `<Module>.<verbe>`.
	 *
	 * La tête d'une chaîne est `<Module>::model()` ou `new <Module>Model()` ; le verbe est
	 * cherché jusqu'au point-virgule qui la clôt, ce qui suit les chaînes multilignes du dépôt.
	 *
	 * @return array<string, int[]> le verbe trouvé, et chaque ligne où il est écrit
	 */
	private function scan(string $code): array {

		$tokens = token_get_all($code);
		$found = [];
		$module = NULL;

		// ⚠️ Le nom nu ne suffit pas à désigner un module : `preaccounting\Suggestion` existe
		// aussi, et le balayage le prenait pour le nôtre. Un nom nu ne compte donc que dans un
		// fichier du package, et partout ailleurs il faut le nom pleinement qualifié.
		$namespace = $this->getNamespace($tokens);

		foreach($tokens as $index => $token) {

			if(is_array($token) === FALSE) {

				// Le point-virgule ferme la chaîne : ce qui suit ne lui appartient plus.
				if($token === ';') {
					$module = NULL;
				}

				continue;

			}

			$name = $this->getModuleName($token, $namespace);

			if($name !== NULL) {

				if($this->isModelHead($tokens, $index)) {
					$module = $name;
					continue;
				}

			}

			$new = $this->getModelName($token, $namespace);

			if($new !== NULL and $this->isNewHead($tokens, $index)) {
				$module = $new;
				continue;
			}

			if(
				$module !== NULL and
				$token[0] === T_STRING and
				in_array($token[1], self::VERBS, TRUE) and
				$this->isCall($tokens, $index)
			) {
				$found[$module.'.'.$token[1]][] = $token[2];
			}

		}

		return $found;

	}

	/** Le namespace déclaré par le fichier, ou la chaîne vide. */
	private function getNamespace(array $tokens): string {

		foreach($tokens as $index => $token) {

			if(is_array($token) === FALSE or $token[0] !== T_NAMESPACE) {
				continue;
			}

			$next = $this->getNext($tokens, $index);

			return ($next !== NULL and is_array($tokens[$next])) ? $tokens[$next][1] : '';

		}

		return '';

	}

	/** `<Module>` dans un fichier du package, ou `\quotation\<Module>` partout. */
	private function getModuleName(array $token, string $namespace): ?string {

		foreach(self::MODULES as $module) {

			if($token[0] === T_STRING and $namespace === 'quotation' and $token[1] === $module) {
				return $module;
			}

			if($token[0] === T_NAME_FULLY_QUALIFIED and $token[1] === '\\quotation\\'.$module) {
				return $module;
			}

		}

		return NULL;

	}

	/** Même règle pour la forme `new <Module>Model()`. */
	private function getModelName(array $token, string $namespace): ?string {

		foreach(self::MODULES as $module) {

			if($token[0] === T_STRING and $namespace === 'quotation' and $token[1] === $module.'Model') {
				return $module;
			}

			if($token[0] === T_NAME_FULLY_QUALIFIED and $token[1] === '\\quotation\\'.$module.'Model') {
				return $module;
			}

		}

		return NULL;

	}

	/** `<Module>::model()` : le nom est suivi de `::` puis de `model`. */
	private function isModelHead(array $tokens, int $index): bool {

		$next = $this->getNext($tokens, $index);

		// ⚠️ `::` est un jeton **de tableau** (`T_DOUBLE_COLON`) et non une chaîne nue, à la
		// différence de `(` ou `;`. Le tester comme une chaîne ne trouve jamais rien, et le
		// balayage rend alors zéro écriture — un vert sans contenu.
		if($next === NULL or is_array($tokens[$next]) === FALSE or $tokens[$next][0] !== T_DOUBLE_COLON) {
			return FALSE;
		}

		$after = $this->getNext($tokens, $next);

		return ($after !== NULL and is_array($tokens[$after]) and $tokens[$after][1] === 'model');

	}

	/** `new <Module>Model()` : le nom est précédé de `new`. */
	private function isNewHead(array $tokens, int $index): bool {

		for($i = $index - 1; $i >= 0; $i--) {

			if(is_array($tokens[$i]) and $tokens[$i][0] === T_WHITESPACE) {
				continue;
			}

			return (is_array($tokens[$i]) and $tokens[$i][0] === T_NEW);

		}

		return FALSE;

	}

	/** Un verbe n'en est un que s'il est appelé : `->insert(` et non la chaîne « insert ». */
	private function isCall(array $tokens, int $index): bool {

		$previous = $this->getPrevious($tokens, $index);
		$next = $this->getNext($tokens, $index);

		return (
			$previous !== NULL and is_array($tokens[$previous]) and $tokens[$previous][0] === T_OBJECT_OPERATOR and
			$next !== NULL and is_array($tokens[$next]) === FALSE and $tokens[$next] === '('
		);

	}

	private function getNext(array $tokens, int $index): ?int {

		for($i = $index + 1; $i < count($tokens); $i++) {

			if(is_array($tokens[$i]) and $tokens[$i][0] === T_WHITESPACE) {
				continue;
			}

			return $i;

		}

		return NULL;

	}

	private function getPrevious(array $tokens, int $index): ?int {

		for($i = $index - 1; $i >= 0; $i--) {

			if(is_array($tokens[$i]) and $tokens[$i][0] === T_WHITESPACE) {
				continue;
			}

			return $i;

		}

		return NULL;

	}

	/**
	 * Toute écriture directe trouvée dans le dépôt est déclarée.
	 */
	public function testEveryDirectWriteIsDeclared(): void {

		$undeclared = [];
		$files = 0;

		foreach($this->getFiles() as $relative => $path) {

			$files++;

			// Un test a le droit d'écrire ce que le produit refuse de fabriquer : c'est ce
			// qu'un décor est, et `CommunitySimulation` le fait déjà en le disant.
			if(str_contains($relative, '/test/')) {
				continue;
			}

			$allowed = self::ALLOWED[$relative] ?? [];

			foreach($this->scan(file_get_contents($path)) as $write => $lines) {

				$declared = array_key_exists($write, $allowed) ? $allowed[$write][0] : 0;

				if(count($lines) > $declared) {
					$undeclared[] = $relative.':'.implode(',', $lines).' · '.$write.' · '.count($lines).' écriture(s), '.$declared.' déclarée(s)';
				}

			}

		}

		// Un plancher : si l'analyse ne lisait plus rien, la liste serait vide et le test vert.
		$this->assertTrue($files > 500, 'le balayage a lu '.$files.' fichiers, il en lisait plus de 500');

		$this->assertEquals([], $undeclared, 'écriture directe non déclarée sur un module à double porteur : '.implode(', ', $undeclared));

	}

	/**
	 * Toute déclaration correspond encore à une écriture réelle.
	 *
	 * Sans ce sens-là, une entrée survivrait à la ligne qu'elle couvrait et couvrirait demain
	 * une écriture que personne n'a relue.
	 */
	public function testEveryDeclarationStillMatches(): void {

		$files = $this->getFiles();
		$stale = [];

		foreach(self::ALLOWED as $relative => $writes) {

			if(array_key_exists($relative, $files) === FALSE) {
				$stale[] = $relative.' · fichier introuvable';
				continue;
			}

			$found = $this->scan(file_get_contents($files[$relative]));

			foreach($writes as $write => [$declared, $reason]) {

				$count = count($found[$write] ?? []);

				if($count < $declared) {
					$stale[] = $relative.' · '.$write.' · '.$declared.' déclarée(s), '.$count.' trouvée(s)';
				}

			}

		}

		$this->assertEquals([], $stale, 'déclaration de ALLOWED dont l\'écriture a disparu : '.implode(', ', $stale));

	}

	/**
	 * L'écriture par lots que l'analyse ne voit pas existe toujours.
	 */
	public function testBatchWriterStillExists(): void {

		foreach(self::BATCH as $class => $method) {
			$this->assertTrue(method_exists($class, $method), $class.'::'.$method.'() a disparu : le trou déclaré par BATCH ne décrit plus rien');
		}

	}

}
?>
