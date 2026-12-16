<?php
namespace dev;

/**
 * Ce que vaut chaque rouge d'une passe de sentinelles face à l'amont : « amont » quand chaque échec du
 * fichier se retrouve sur `origin/main`, « lot » quand le fichier y est vert ou qu'un de ses échecs n'y
 * est pas, « non concluant » quand le rejeu ne tranche pas. Le tri à la main a laissé partir des rouges
 * de lot rangés « hors lot » à l'œil (8e303b791), et la passe le fait désormais seule.
 *
 * Le rejeu compare échec par échec, chacun sous sa clé (`getKeys()`), et pas fichier par fichier : une
 * sentinelle déjà rouge sur l'amont avalait tout échec neuf, et sur une copie publique où une
 * quarantaine le sont d'office, un `&&` ajouté passait l'essai sans refus (relevé le
 * 13/12, `PhpStyleSentinel` de 5 à 6 échecs, ESSAI VERT).
 *
 * Le rejeu est celui de `.claude/push/rouge.py amont` quand le dépôt le porte, qui le garde en cache
 * par tête d'amont : un script qui échoue ou rend autre chose que l'objet attendu laisse la passe telle
 * qu'elle était, chaque rouge dit « non concluant ». Sans lui, le rejeu se fait ici : chaque rouge se
 * rejoue seul dans une copie jetable du dépôt à l'amont (`TestCloneLib`), sans `fetch`, l'amont étant
 * celui que le dépôt connaît.
 */
class TestUpstreamLib {

	const SCRIPT = '.claude/push/rouge.py';

	/**
	 * Posée sur le rejeu, qui lance lui-même une passe de sentinelles : sans elle, chaque rouge de
	 * cette passe relancerait le rejeu.
	 */
	const REPLAY = 'OTF_TEST_REPLAY';

	const UPSTREAM = 'amont';
	const BATCH = 'lot';
	const INCONCLUSIVE = 'non concluant';

	/**
	 * Le plafond d'un fichier rejoué, en secondes : un test lancé va à son terme, sauf s'il s'arrête.
	 */
	const CEILING = 600;

	/**
	 * Les échecs neufs qu'une raison nomme, les suivants comptés.
	 */
	const NAMED = 5;

	public static function isReplay(): bool {
		return getenv(self::REPLAY) !== FALSE;
	}

	/**
	 * La tête d'amont rejouée, ou NULL quand elle ne s'est pas lue, et le verdict de chaque fichier
	 * avec sa raison.
	 *
	 * @param array<string, string[]> $failures Les fichiers de test rouges, depuis la racine du dépôt, et les clés de leurs échecs
	 * @return array{0: ?string, 1: array<string, array{string, string}>}
	 */
	public static function getVerdicts(array $failures): array {

		$files = array_keys($failures);
		$verdicts = array_fill_keys($files, [self::INCONCLUSIVE, 'amont non relu']);

		if(is_file(LIME_DIRECTORY.'/'.self::SCRIPT) === FALSE) {
			return self::replay($failures, $verdicts);
		}

		$process = proc_open(['python3', self::SCRIPT, 'amont', ...$files, '--json'], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, LIME_DIRECTORY, getenv() + [self::REPLAY => '1']);

		if($process === FALSE) {
			return [NULL, $verdicts];
		}

		$output = stream_get_contents($pipes[1]);
		fclose($pipes[1]);

		if(proc_close($process) !== 0) {
			return [NULL, $verdicts];
		}

		$result = json_decode($output, TRUE);

		if(is_array($result) === FALSE or is_string($result['amont'] ?? NULL) === FALSE or is_array($result['verdicts'] ?? NULL) === FALSE) {
			return [NULL, $verdicts];
		}

		$short = substr($result['amont'], 0, 9);

		foreach($files as $file) {

			$verdict = $result['verdicts'][$file] ?? NULL;

			if($verdict === self::UPSTREAM) {
				$keys = $result['echecs'][$file] ?? NULL;
				$verdicts[$file] = self::compare($failures[$file], (is_array($keys) and array_filter($keys, is_string(...)) === $keys) ? $keys : NULL, $short);
			} else if(in_array($verdict, [self::BATCH, self::INCONCLUSIVE], TRUE)) {
				$verdicts[$file] = [$verdict, is_string($result['raisons'][$file] ?? NULL) ? $result['raisons'][$file] : ''];
			}

		}

		return [$result['amont'], $verdicts];

	}

	/**
	 * Le verdict d'un fichier rouge sur l'amont comme dans le lot : « amont » quand chaque échec du lot
	 * s'y retrouve, « lot » quand un échec n'y est pas, « non concluant » quand l'amont n'a pas rendu
	 * ses échecs (un cadriciel d'avant les clés, un cache qui ne les garde pas).
	 *
	 * @param string[] $batch Les clés des échecs du lot
	 * @param string[]|null $upstream Les clés des échecs de l'amont
	 * @return array{string, string}
	 */
	public static function compare(array $batch, ?array $upstream, string $short): array {

		if($upstream === NULL) {
			return [self::INCONCLUSIVE, 'rouge aussi sur '.$short.', échecs de l\'amont non relus'];
		}

		if($batch === []) {
			return [self::INCONCLUSIVE, 'rouge aussi sur '.$short.', échecs du lot non relus'];
		}

		// Un multiensemble : une occurrence de plus du même échec, une entrée `fichier:ligne` répétée, est neuve.
		$remaining = array_count_values($upstream);
		$new = [];

		foreach($batch as $key) {

			if(($remaining[$key] ?? 0) > 0) {
				$remaining[$key]--;
			} else {
				$new[] = $key;
			}

		}

		if($new === []) {
			return [self::UPSTREAM, 'rouge aussi sur '.$short.', mêmes échecs'];
		}

		$named = implode(' ; ', array_slice($new, 0, self::NAMED)).(count($new) > self::NAMED ? ' ; et '.(count($new) - self::NAMED).' autre(s)' : '');

		return [self::BATCH, 'rouge aussi sur '.$short.', mais '.count($new).' échec(s) que l\'amont n\'a pas : '.$named];

	}

	/**
	 * Les clés des échecs d'une classe de test (`\Test::getFailures()`) : une par entrée reçue que le
	 * test n'attendait pas, ou une pour le message quand il n'en a pas.
	 *
	 * @return string[]
	 */
	public static function getKeys(string $class, array $failures): array {

		$keys = [];

		foreach($failures as $failure) {

			if($failure['entries'] === []) {
				$keys[] = self::getKey($class, $failure['method'], $failure['message']);
				continue;
			}

			foreach($failure['entries'] as $entry) {
				$keys[] = self::getKey($class, $failure['method'], $entry);
			}

		}

		return $keys;

	}

	/**
	 * La clé d'un échec, `<classe>::<méthode>() · <détail>`, telle qu'un décalage de lignes ne la change
	 * pas : les lignes du cliquet (`SentinelLib::compare()`, « 2 pour 0 déclarée(s), lignes 12, 30 »),
	 * celle d'une entrée non déclarée (`SentinelTest::assertDeclared()`, « (ligne 12) ») et le numéro
	 * qui suit un chemin (`lib/A.l.php:472`) en sont retirés. Le compte reste, et une clé répétée
	 * compte autant de fois qu'elle revient : une occurrence de plus fait un échec neuf.
	 */
	public static function getKey(string $class, string $method, ?string $detail): string {

		$key = $class.($method === '' ? '' : '::'.$method.'()');

		if($detail === NULL) {
			return $key;
		}

		$detail = preg_replace('/ déclarée\(s\), lignes \d+(?:, \d+)*\)/u', ' déclarée(s))', $detail);
		$detail = preg_replace('/ \(ligne \d+\)/u', '', $detail);
		$detail = preg_replace('/(\.[A-Za-z0-9]+):\d+\b/', '$1', $detail);

		return $key.' · '.$detail;

	}

	/**
	 * Le sha de l'amont que lisent les sentinelles (`SentinelLib::getUpstream()`), ou NULL quand il ne
	 * se résout pas en commit. Une référence qui commence par `-` serait lue par git comme une option.
	 */
	public static function resolve(string $reference): ?string {

		if(str_starts_with($reference, '-') or preg_match('/^[A-Za-z0-9._\/-]+$/', $reference) !== 1) {
			return NULL;
		}

		$sha = SentinelLib::getGitOutput('rev-parse', '--verify', '--quiet', '--end-of-options', $reference.'^{commit}');

		return ($sha === NULL) ? NULL : trim($sha);

	}

	/**
	 * Joue un fichier de test seul, dans son propre `lime.php` lancé depuis `$root`, et rend ses
	 * compteurs (`TestLib::getCounters()`) avec sa sortie, ou NULL pour les compteurs quand le processus
	 * s'est arrêté sans les rendre : erreur fatale, signal, ou plafond de `$ceiling` secondes atteint.
	 *
	 * @return array{0: ?array, 1: string}
	 */
	public static function play(string $root, string $package, string $file, int $ceiling, array $environment = []): array {

		$counters = TestCloneLib::getFile('counters-'.bin2hex(random_bytes(4)));

		if($counters === NULL) {
			return [NULL, ''];
		}

		$output = $counters.'.out';

		$process = proc_open(
			[PHP_BINARY, $root.'/framework/lime.php', '-e', LIME_ENV, 'dev/test', 'package='.$package, 'file='.$file, 'counters='.$counters],
			[0 => ['file', '/dev/null', 'r'], 1 => ['file', $output, 'w'], 2 => ['file', $output, 'a']],
			$pipes,
			$root,
			[self::REPLAY => '1'] + $environment + getenv()
		);

		if($process === FALSE) {
			return [NULL, ''];
		}

		$start = microtime(TRUE);

		while(proc_get_status($process)['running']) {

			if(microtime(TRUE) - $start > $ceiling) {
				proc_terminate($process, 9);
				break;
			}

			usleep(50000);

		}

		proc_close($process);

		$text = is_file($output) ? (string)file_get_contents($output) : '';
		$read = is_file($counters) ? (string)file_get_contents($counters) : '';

		TestCloneLib::remove($output);
		TestCloneLib::remove($counters);

		$result = ($read === '') ? FALSE : unserialize($read, ['allowed_classes' => FALSE]);

		return [is_array($result) ? $result : NULL, $text];

	}

	/**
	 * Le paquet et le nom d'un fichier de test, depuis son chemin, ou NULL quand le chemin ne désigne pas
	 * un test d'un paquet de l'installation.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	public static function getTest(string $path): ?array {

		if(preg_match('/^(.+)\/test\/([A-Za-z0-9_]+)\.t\.php$/', $path, $match) !== 1) {
			return NULL;
		}

		$package = basename($match[1]);

		if(\Package::exists($package) === FALSE or \Package::getPath($package) !== LIME_DIRECTORY.'/'.$match[1]) {
			return NULL;
		}

		return [$package, $match[2]];

	}

	/**
	 * Le rejeu sans `rouge.py` : une copie jetable à l'amont, chaque rouge joué seul sous `REPLAY`.
	 * Un fichier absent de l'amont y est « lot », son rouge venant de ce qui l'a écrit.
	 *
	 * @param array<string, string[]> $failures
	 */
	private static function replay(array $failures, array $verdicts): array {

		$sha = self::resolve(SentinelLib::getUpstream());

		if($sha === NULL) {
			return [NULL, $verdicts];
		}

		$clone = TestCloneLib::create($sha);

		if($clone === NULL) {
			return [NULL, array_map(fn() => [self::INCONCLUSIVE, 'copie de l\'amont impossible'], $verdicts)];
		}

		$short = substr($sha, 0, 9);

		foreach($failures as $file => $keys) {

			if(SentinelLib::getGitOutput('cat-file', '-e', $sha.':'.$file) === NULL) {
				$verdicts[$file] = [self::BATCH, 'absent de '.$short];
				continue;
			}

			$test = self::getTest($file);

			if($test === NULL) {
				$verdicts[$file] = [self::INCONCLUSIVE, 'pas un test d\'un paquet'];
				continue;
			}

			// Dans la copie, `origin/main` désigne la branche du dépôt d'où elle vient : les sentinelles lisent l'amont par son sha.
			[$counters] = self::play($clone, $test[0], $test[1], self::CEILING, ['OTF_SENTINEL_AMONT' => $sha]);

			if($counters === NULL or $counters['classes'] === 0 or $counters['missingFixtures'] > 0) {
				$verdicts[$file] = [self::INCONCLUSIVE, 'rejeu sur '.$short.' sans verdict'];
			} else if($counters['failures'] > 0) {
				// Un cadriciel d'avant les clés ne les rend pas : compare() n'en conclut rien.
				$verdicts[$file] = self::compare($keys, isset($counters['failureKeys']) ? array_merge([], ...array_values($counters['failureKeys'])) : NULL, $short);
			} else {
				$verdicts[$file] = [self::BATCH, 'vert sur '.$short];
			}

		}

		TestCloneLib::remove($clone);

		return [$sha, $verdicts];

	}

}
?>
