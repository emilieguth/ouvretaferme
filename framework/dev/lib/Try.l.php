<?php
namespace dev;

/**
 * L'essai d'une modification avant de la proposer, en un seul verdict (`dev/try`).
 *
 * Ce qui s'essaie est l'arbre de travail, non commité compris, face au point où il a quitté l'amont
 * (`merge-base HEAD <amont>`). Six étapes, toutes jouées même quand une première refuse, pour que le
 * contributeur voie tout en une fois : `php -l`, le contrôle des appels (`CallLib`), la passe de
 * sentinelles bornée au diff, les tests que le diff atteint, la régénération des modules à blanc, puis
 * un seul rejeu sur l'amont des rouges des sentinelles et des tests.
 *
 * Rien ne s'écrit dans le dépôt de qui lance : ni index, ni objet, ni arbre détaché. Sous Docker, le
 * PHP tourne en root sur un dépôt monté depuis la machine, et ce qu'il y écrirait resterait à root.
 * Les états à jouer sont des copies jetables (`TestCloneLib`), le patch et les fichiers d'échange
 * vivent dans leur dossier.
 */
class TryLib {

	/**
	 * Le temps donné aux tests atteints, en secondes : un test lancé va à son terme, ceux qui restent
	 * sont nommés avec leur commande.
	 */
	const BUDGET = 120;

	/**
	 * Les processus de la passe de sentinelles : une sentinelle ne fait que lire, elles se jouent ensemble.
	 */
	const JOBS = 3;

	const GREEN = 'ESSAI VERT';
	const RED = 'ESSAI ROUGE';

	/**
	 * Ce que l'essai ne fait pas et que fait la porte de l'équipe, dit à chaque essai pour qu'un vert ne
	 * se lise pas comme celui de la porte.
	 */
	const GAPS = 'Non joué ici : l\'appel d\'une méthode retirée ou d\'une signature durcie sur les lignes que le diff ne touche pas, les appels par variable de classe hors du diff, le rang des tests atteints, la recherche de clés de fournisseur, et aucun contrôle propre à une équipe (migrations, partage des fichiers entre lots).';

	private static array $refusals = [];

	/**
	 * Joue l'essai et rend son code de sortie : 0 vert, 1 rouge, 2 refus d'entrée.
	 */
	public static function run(string $base): int {

		self::$refusals = [];

		TestCloneLib::sweep();

		$error = self::trustRepository(SentinelLib::getRoot());

		if($error !== NULL) {
			echo 'Error: '.$error."\n";
			return 2;
		}

		// resolve() refuse aussi un nom qui commence par `-` ou porte d'autres signes que lettres, chiffres, `.`, `_`, `/` et `-`.
		$sha = TestUpstreamLib::resolve($base);

		if($sha === NULL) {
			echo 'Error: base=\''.$base.'\' ne désigne aucun commit de ce dépôt, ou git ne répond pas ici ('.SentinelLib::getRoot().')'."\n";
			return 2;
		}

		// Les sentinelles, le rejeu et les tests jugent sur le même amont.
		putenv('OTF_SENTINEL_AMONT='.$sha);

		echo 'Amont : '.$base.' '.substr($sha, 0, 9).' du '.(SentinelLib::getGitPaths('log', '-1', '--format=%cd', '--date=format:%d/%m/%Y', $sha) ?? ['?'])[0].', tel que ce dépôt le connaît, sans fetch.'."\n";

		$mergeBase = SentinelLib::getGitOutput('merge-base', 'HEAD', $sha);

		if($mergeBase === NULL) {
			echo 'Error: HEAD n\'a aucun ancêtre commun avec '.$base."\n";
			return 2;
		}

		$mergeBase = trim($mergeBase);

		$untracked = SentinelLib::getGitPaths('-c', 'core.quotePath=false', 'ls-files', '--others', '--exclude-standard');

		if($untracked === NULL) {
			echo 'Error: git ne répond pas ici ('.SentinelLib::getRoot().')'."\n";
			return 2;
		}

		// Ni les sentinelles ni la copie jetable ne voient un fichier que git ne suit pas : l'essai jugerait
		// une autre modification que celle qui sera proposée.
		if($untracked !== []) {

			echo 'Fichiers neufs que git ne suit pas, que l\'essai ne verrait pas. `git add -N <chemin>` les y fait entrer, sans rien commiter :'."\n";

			foreach($untracked as $path) {
				echo '  '.$path."\n";
			}

			echo self::RED.' : 1 refus'."\n";
			return 1;

		}

		$changes = self::getChanges($mergeBase);

		if($changes === []) {
			echo 'Rien à essayer : l\'arbre de travail ne diffère pas de '.substr($mergeBase, 0, 9).'.'."\n";
			echo self::GREEN."\n";
			return 0;
		}

		$patch = TestCloneLib::getFile('try.patch');

		if($patch === NULL or file_put_contents($patch, (string)SentinelLib::getGitOutput('diff', '--binary', '--no-renames', $mergeBase)) === FALSE) {
			echo 'Error: le dossier temporaire ne s\'écrit pas ('.sys_get_temp_dir().')'."\n";
			return 2;
		}

		echo count($changes).' fichier(s) modifié(s) depuis '.substr($mergeBase, 0, 9).'.'."\n";

		$present = array_keys(array_filter($changes, fn(string $status) => $status !== 'D'));

		self::checkSyntax($present, SentinelLib::getRoot());
		self::checkCalls(self::getAddedLines($mergeBase));

		$red = self::checkSentinels($patch) + self::checkTests($present);

		self::checkModules($present);
		self::replay($red);

		echo "\n".self::GAPS."\n";

		if(self::$refusals === []) {
			echo self::GREEN."\n";
			return 0;
		}

		echo self::RED.' : '.count(self::$refusals).' refus'."\n";
		return 1;

	}

	/**
	 * Fait accepter le dépôt à git quand il appartient à un autre utilisateur (« dubious ownership »),
	 * dans l'environnement de ce processus et de ses enfants seulement, jamais dans une configuration
	 * écrite. Les entrées s'ajoutent à la suite de celles qu'un `GIT_CONFIG_COUNT` pose déjà.
	 *
	 * @return string|null Le refus, ou NULL
	 */
	public static function trustRepository(string $root): ?string {

		$count = getenv('GIT_CONFIG_COUNT');

		if($count === FALSE or $count === '') {
			$count = '0';
		}

		if(ctype_digit($count) === FALSE) {
			return 'GIT_CONFIG_COUNT=\''.$count.'\' n\'est pas un nombre';
		}

		putenv('GIT_CONFIG_KEY_'.$count.'=safe.directory');
		putenv('GIT_CONFIG_VALUE_'.$count.'='.$root);
		putenv('GIT_CONFIG_COUNT='.((int)$count + 1));

		return NULL;

	}

	/**
	 * Les chemins qui diffèrent de `$mergeBase` dans l'arbre de travail, avec leur état git (A, M, D, T).
	 *
	 * @return array<string, string>
	 */
	public static function getChanges(string $mergeBase): array {

		$changes = [];

		// Sans quotePath, git rend un chemin non ASCII entre guillemets, échappé, que ni php -l ni CallLib ne retrouvent.
		foreach(SentinelLib::getGitPaths('-c', 'core.quotePath=false', 'diff', '--name-status', '--no-renames', $mergeBase) ?? [] as $line) {

			[$status, $path] = explode("\t", $line, 2);
			$changes[$path] = $status[0];

		}

		ksort($changes);

		return $changes;

	}

	/**
	 * Les lignes ajoutées ou réécrites de chaque `.php`, numérotées dans l'arbre de travail.
	 *
	 * @return array<string, int[]>
	 */
	public static function getAddedLines(string $mergeBase): array {

		$lines = [];
		$path = NULL;

		// core.quotePath : voir getChanges().
		foreach(explode("\n", (string)SentinelLib::getGitOutput('-c', 'core.quotePath=false', 'diff', '-U0', '--no-renames', '--no-color', $mergeBase, '--', '*.php')) as $line) {

			if(str_starts_with($line, '+++ ')) {
				$path = str_starts_with($line, '+++ b/') ? substr($line, 6) : NULL;
				continue;
			}

			if($path !== NULL and preg_match('/^@@ -[0-9,]+ \+([0-9]+)(?:,([0-9]+))? @@/', $line, $match) === 1) {

				$count = (int)($match[2] ?? 1);

				for($number = (int)$match[1]; $number < (int)$match[1] + $count; $number++) {
					$lines[$path][] = $number;
				}

			}

		}

		return $lines;

	}

	/**
	 * Étape (a) : `php -l` de chaque `.php` présent, chemins relatifs à `$root`.
	 *
	 * @return string[] Les refus de l'étape
	 */
	public static function checkSyntax(array $paths, string $root): array {

		echo "\n".'php -l'."\n";

		$before = count(self::$refusals);
		$checked = 0;

		foreach($paths as $path) {

			if(str_ends_with($path, '.php') === FALSE) {
				continue;
			}

			$checked++;

			[$code, $output] = self::execute([PHP_BINARY, '-l', './'.$path], $root);

			if($code !== 0) {
				self::refuse('php -l', $path.' : '.trim(explode("\n", trim($output))[0]));
			}

		}

		echo '  '.$checked.' fichier(s) lu(s).'."\n";

		return array_slice(self::$refusals, $before);

	}

	/**
	 * Étape (b) : le contrôle des appels sur les lignes ajoutées, dans un processus à lui : il charge par
	 * `require_once` des fichiers de l'arbre, et une erreur fatale là n'emporte pas l'essai.
	 *
	 * @param array<string, int[]> $lines Les lignes de chaque fichier, chemin relatif à la racine ou absolu
	 * @return string[] Les refus de l'étape
	 */
	public static function checkCalls(array $lines): array {

		echo "\n".'Appels'."\n";

		if($lines === []) {
			echo '  Aucune ligne de PHP ajoutée.'."\n";
			return [];
		}

		$before = count(self::$refusals);

		$input = TestCloneLib::getFile('calls-input.json');
		$output = TestCloneLib::getFile('calls-output.json');

		file_put_contents($input, json_encode(['lignes' => $lines]));

		[$code, $text] = self::execute([PHP_BINARY, SentinelLib::getRoot().'/framework/lime.php', '-e', LIME_ENV, 'dev/try:calls', 'input='.$input, 'output='.$output], SentinelLib::getRoot());

		$result = is_file($output) ? json_decode((string)file_get_contents($output), TRUE) : NULL;

		if($code !== 0 or is_array($result) === FALSE) {
			self::refuse('appels', 'contrôle non rendu ('.trim(substr(trim($text), -300)).')');
			return array_slice(self::$refusals, $before);
		}

		foreach($result['absents'] as $call) {

			$where = $call['fichier'].':'.$call['ligne'].' appelle '.$call['nom'].' ('.$call['cause'].')';

			if(($call['arite'] ?? FALSE) and $call['refus'] === FALSE) {
				echo '  À relire, sans refus : '.$where.', '.$call['doute']."\n";
			} else {
				self::refuse('appels', $where);
			}

		}

		foreach($result['morts'] as $call) {
			echo '  Citation morte, sans refus : '.$call['fichier'].':'.$call['ligne'].' cite '.$call['nom'].' ('.$call['cause'].')'."\n";
		}

		echo '  '.array_sum(array_map(count(...), $lines)).' ligne(s) lue(s) dans '.count($lines).' fichier(s).'."\n";

		return array_slice(self::$refusals, $before);

	}

	/**
	 * Étape (c) : la passe de sentinelles bornée au diff, sans son propre rejeu sur l'amont.
	 *
	 * @return array<string, string[]> Les fichiers rouges et les clés de leurs échecs
	 */
	private static function checkSentinels(string $patch): array {

		echo "\n".'Sentinelles'."\n";

		$counters = TestCloneLib::getFile('sentinels.counters');

		[$code, $text] = self::execute(
			[PHP_BINARY, SentinelLib::getRoot().'/framework/lime.php', '-e', LIME_ENV, 'dev/test', 'package=*', 'file='.TestJobLib::PATTERN, 'jobs='.self::JOBS, 'diff='.$patch, 'counters='.$counters],
			SentinelLib::getRoot(),
			[TestUpstreamLib::REPLAY => '1']
		);

		$read = is_file($counters) ? (string)file_get_contents($counters) : '';
		$result = ($read === '') ? FALSE : unserialize($read, ['allowed_classes' => FALSE]);

		if(is_array($result) === FALSE) {
			echo $text;
			self::refuse('sentinelles', 'passe sans compteurs, code '.$code);
			return [];
		}

		if($result['failures'] > 0) {
			echo $text;
		}

		$red = array_values(array_unique($result['failedFiles']));

		echo '  '.$result['files'].' sentinelle(s) jouée(s), '.count($red).' rouge(s).'."\n";

		return array_combine($red, array_map(fn(string $file) => $result['failureKeys'][$file] ?? [], $red));

	}

	/**
	 * Étape (d) : les tests que le diff atteint, un par un, dans le budget de temps.
	 *
	 * @return array<string, string[]> Les fichiers rouges et les clés de leurs échecs
	 */
	private static function checkTests(array $paths): array {

		echo "\n".'Tests atteints'."\n";

		$tests = self::getReachedTests($paths);
		$red = [];
		$start = microtime(TRUE);
		$skipped = [];

		foreach($tests as $path => [$package, $file]) {

			if(microtime(TRUE) - $start > self::BUDGET) {
				$skipped[] = 'php framework/lime.php -e '.LIME_ENV.' dev/test package='.$package.' file='.$file;
				continue;
			}

			[$counters, $text] = TestUpstreamLib::play(SentinelLib::getRoot(), $package, $file, TestUpstreamLib::CEILING);

			if($counters === NULL or $counters['failures'] > 0 or $counters['missingFixtures'] > 0) {
				echo $text;
				echo '  rouge  '.$path."\n";
				// Un test arrêté sans compteurs porte une clé qu'aucun rouge de l'amont ne rend : il est refusé, que l'amont soit vert, rouge ou arrêté.
				$red[$path] = ($counters === NULL) ? [$path.' · arrêt sans compteurs'] : array_merge([], ...array_values($counters['failureKeys']));
			} else {
				echo '  vert   '.$path."\n";
			}

		}

		echo '  '.count($tests).' test(s) atteint(s), '.(count($tests) - count($skipped)).' joué(s) dans '.self::BUDGET.' s.'."\n";

		foreach($skipped as $command) {
			echo '  Hors du temps, à jouer : '.$command."\n";
		}

		return $red;

	}

	/**
	 * Les tests du diff, puis ceux qui nomment une classe qu'un `.php` du diff déclare, puis le paquet
	 * entier d'un paquet touché où rien n'a été trouvé, sentinelles écartées (étape c), triés par chemin.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function getReachedTests(array $paths): array {

		$found = [];

		foreach($paths as $path) {

			if(str_ends_with($path, '.t.php')) {
				$found[] = $path;
				continue;
			}

			if(str_ends_with($path, '.php') === FALSE) {
				continue;
			}

			foreach(self::getDeclaredClasses((string)file_get_contents(SentinelLib::getRoot().'/'.$path)) as $class) {
				$found = array_merge($found, SentinelLib::getGitPaths('-c', 'core.quotePath=false', 'grep', '-l', '-w', '-F', '-e', $class, '--', '*.t.php') ?? []);
			}

		}

		$tests = [];

		foreach(array_unique($found) as $path) {

			$test = TestUpstreamLib::getTest($path);

			if($test !== NULL and str_ends_with($test[1], 'Sentinel') === FALSE) {
				$tests[$path] = $test;
			}

		}

		$covered = array_unique(array_column($tests, 0));

		foreach(array_unique(array_filter(array_map(self::getPackage(...), $paths))) as $package) {

			if(in_array($package, $covered, TRUE)) {
				continue;
			}

			$directory = \Package::getPath($package).'/test';

			foreach(glob($directory.'/*.t.php') ?: [] as $file) {

				$name = basename($file, '.t.php');

				if(str_ends_with($name, 'Sentinel') === FALSE) {
					$tests[substr($file, strlen(LIME_DIRECTORY) + 1)] = [$package, $name];
				}

			}

		}

		ksort($tests);

		return $tests;

	}

	/**
	 * Les classes, interfaces, traits et enums non abstraits qu'un fichier déclare.
	 *
	 * @return string[]
	 */
	public static function getDeclaredClasses(string $code): array {

		$tokens = array_values(array_filter(\PhpToken::tokenize($code), fn(\PhpToken $token) => $token->isIgnorable() === FALSE));
		$classes = [];

		foreach($tokens as $position => $token) {

			if($token->is([T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM]) === FALSE) {
				continue;
			}

			$previous = $tokens[$position - 1] ?? NULL;
			$next = $tokens[$position + 1] ?? NULL;

			// `Foo::class`, `new class`, et ce qui ne peut pas s'instancier ne se cherchent pas.
			if($next === NULL or $next->is(T_STRING) === FALSE or ($previous !== NULL and $previous->is([T_DOUBLE_COLON, T_NEW, T_ABSTRACT]))) {
				continue;
			}

			$classes[] = $next->text;

		}

		return $classes;

	}

	/**
	 * Le paquet d'un chemin, ou NULL.
	 */
	private static function getPackage(string $path): ?string {

		$best = NULL;
		$length = 0;

		foreach(array_keys(\Package::getList()) as $package) {

			$directory = substr(\Package::getPath($package), strlen(LIME_DIRECTORY) + 1).'/';

			if(str_starts_with($path, $directory) and strlen($directory) > $length) {
				$best = $package;
				$length = strlen($directory);
			}

		}

		return $best;

	}

	/**
	 * Étape (e) : la régénération des modules des `.yml` de schéma du diff, dans une copie jetable à HEAD
	 * qui reçoit le non commité. Un `.m.php` qu'elle change ou fait apparaître n'a pas été régénéré par
	 * qui propose la modification. La base n'est pas écrite.
	 */
	private static function checkModules(array $paths): void {

		$packages = [];

		foreach($paths as $path) {

			if(str_ends_with($path, '.yml') and basename($path) === basename(dirname($path)).'.yml') {
				$packages[] = basename($path, '.yml');
			}

		}

		if($packages === []) {
			return;
		}

		echo "\n".'Modules'."\n";

		$head = TestUpstreamLib::resolve('HEAD');
		$patch = TestCloneLib::getFile('head.patch');
		$clone = ($head === NULL) ? NULL : TestCloneLib::create($head);

		if($clone === NULL or file_put_contents($patch, (string)SentinelLib::getGitOutput('diff', '--binary', '--no-renames', 'HEAD')) === FALSE) {
			self::refuse('modules', 'copie de HEAD impossible, les modules ne sont pas régénérés');
			return;
		}

		if(filesize($patch) > 0 and SentinelLib::getGitOutput('-C', $clone, 'apply', '--binary', $patch) === NULL) {
			self::refuse('modules', 'le non commité ne s\'applique pas sur une copie de HEAD');
			TestCloneLib::remove($clone);
			return;
		}

		foreach(array_unique($packages) as $package) {

			if(\Package::exists($package) === FALSE) {
				self::refuse('modules', $package.' n\'est pas un paquet de l\'installation');
				continue;
			}

			$directory = $clone.substr(\Package::getPath($package), strlen(LIME_DIRECTORY)).'/module';
			$before = self::getModules($directory);

			[$code, $text] = self::execute([PHP_BINARY, $clone.'/framework/lime.php', '-e', LIME_ENV, 'dev/module', 'package='.$package, 'flags=E'], $clone);

			if($code !== 0) {
				self::refuse('modules', $package.' ne se régénère pas ('.trim(substr(trim($text), -300)).')');
				continue;
			}

			$after = self::getModules($directory);

			foreach($after as $file => $hash) {

				if(($before[$file] ?? NULL) !== $hash) {
					self::refuse('modules', 'le module n\'est pas régénéré : '.$package.'/module/'.$file.', `php framework/lime.php -e dev dev/module package='.$package.' flags=E`');
				}

			}

			echo '  '.$package.' : '.count($after).' module(s) relu(s).'."\n";

		}

		TestCloneLib::remove($clone);

	}

	/**
	 * @return array<string, string> L'empreinte de chaque `.m.php` d'un dossier de modules
	 */
	private static function getModules(string $directory): array {

		$modules = [];

		foreach(glob($directory.'/*.m.php') ?: [] as $file) {
			$modules[basename($file)] = hash_file('sha256', $file);
		}

		return $modules;

	}

	/**
	 * Étape (f) : un seul rejeu sur l'amont de tous les rouges. Un rouge dont l'amont porte chaque
	 * échec s'imprime sans compter.
	 *
	 * @param array<string, string[]> $red Les fichiers rouges et les clés de leurs échecs
	 */
	private static function replay(array $red): void {

		if($red === []) {
			return;
		}

		echo "\n".'Rejeu sur l\'amont'."\n";

		[$upstream, $verdicts] = TestUpstreamLib::getVerdicts($red);

		if($upstream === NULL) {
			echo '  L\'amont ne s\'est pas relu.'."\n";
		}

		foreach($verdicts as $file => [$verdict, $reason]) {

			$line = $file.($reason === '' ? '' : ' ('.$reason.')');

			if($verdict === TestUpstreamLib::UPSTREAM) {
				echo '  amont, sans refus : '.$line."\n";
			} else {
				self::refuse($verdict, $line);
			}

		}

	}

	private static function refuse(string $step, string $reason): void {

		self::$refusals[] = $step.' : '.$reason;

		echo '  Refus, '.$step.' : '.$reason."\n";

	}

	/**
	 * Lance un processus sans shell, et rend son code et sa sortie, sortie d'erreur comprise.
	 * `$environment` s'ajoute à celui de ce processus et l'emporte sur lui.
	 *
	 * @return array{0: int, 1: string}
	 */
	public static function execute(array $command, string $directory, array $environment = []): array {

		$process = proc_open([...$command], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $directory, $environment + getenv());

		if($process === FALSE) {
			return [127, ''];
		}

		$output = stream_get_contents($pipes[1]);
		fclose($pipes[1]);

		return [proc_close($process), $output];

	}

}
?>
