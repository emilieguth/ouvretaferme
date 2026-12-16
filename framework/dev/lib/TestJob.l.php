<?php
namespace dev;

/**
 * Une passe de sentinelles répartie sur plusieurs processus (`dev/test jobs=N`).
 *
 * Chaque fichier se joue dans son propre `lime.php`, qui imprime le rapport du fichier et remet ses
 * compteurs par un fichier temporaire ; ce processus-ci les additionne et écrit seul la ligne Total,
 * qui reste ainsi celle de la passe série. Un processus par fichier plutôt qu'une part de la liste :
 * le rapport d'un fichier sort entier dès qu'il est fini, sans se mêler à celui d'un autre, et une
 * erreur fatale n'emporte que le fichier qui la lève.
 *
 * Réservé aux sentinelles, qui ne font que lire : deux tests qui écrivent dans la même base au même
 * moment verraient chacun les lignes de l'autre.
 *
 * `\Parallel` (framework/core/Parallel.php) ne convient pas : ses processus rendent leur résultat par
 * une file de messages, qu'un processus mort d'une erreur fatale n'alimente jamais et qu'on attend
 * alors sans fin, et leurs sorties se mêlent sur celle du parent.
 */
class TestJobLib {

	/**
	 * La seule sélection qui accepte jobs=N, parce qu'une sentinelle n'écrit pas en base
	 * (framework/dev/test/CLAUDE.md).
	 */
	const PATTERN = '*Sentinel*';

	/**
	 * Plafond de la mémoire que chaque processus écrit, en kilo-octets, posé par `ulimit -d` et
	 * hérité par ses sous-processus : les pages privées et inscriptibles, tas et tampons compris.
	 * Une fuite dans une sentinelle s'arrête alors en erreur fatale nommée au lieu de grossir jusqu'à
	 * ce que la machine tue d'autres programmes, ce que memory_limit ne garantit pas : il vaut -1 en
	 * ligne de commande sur une installation directe.
	 *
	 * Pas `ulimit -v` : il compte aussi l'espace réservé sans droit d'écriture, et V8 en réserve plus d'un
	 * giga-octet dès qu'il démarre un fil de travail (`module.register()` le fait), si bien que node
	 * meurt au démarrage sous un tel plafond (même borne dans `scene\UploadLib::DATA`).
	 */
	const MEMORY = 1024 * 1024;

	/**
	 * Le fichier où une passe laisse la durée de chaque fichier joué, dans le dossier des jetons de
	 * `TestLockLib`. Il est propre au poste et commun à ses arbres, un fichier s'y nommant par son
	 * chemin depuis la racine du dépôt.
	 */
	const DURATIONS = 'durations';

	/**
	 * Joue ces fichiers, au plus `$jobs` à la fois, les plus longs de la passe précédente d'abord.
	 *
	 * Joué en dernier, un fichier long tourne seul pendant que les autres processus n'ont plus rien
	 * à prendre, et la passe dure alors autant que lui. Un fichier sans durée connue part en tête :
	 * neuf ou jamais mesuré sur ce poste, il peut être le plus long.
	 *
	 * @param array $files Des paires [\ReflectionPackage, nom du fichier sans `.t.php`]
	 * @param array $arguments Les arguments transmis à chaque processus, en plus de package, file et counters
	 * @return bool TRUE si un processus s'est arrêté sans rendre ses compteurs
	 */
	public static function run(array $files, int $jobs, array $arguments): bool {

		$stopped = FALSE;
		$running = [];

		$files = self::sortByDuration($files, self::readDurations());
		$measured = [];

		while($files !== [] or $running !== []) {

			while($files !== [] and count($running) < $jobs) {

				[$package, $file] = array_shift($files);

				$job = self::start($package, $file, $arguments);
				$running[get_resource_id($job['output'])] = $job;

			}

			$read = array_column($running, 'output', 'id');
			$write = NULL;
			$except = NULL;

			// Un signal reçu interrompt l'attente sans qu'aucune sortie soit prête : on attend de nouveau.
			if(stream_select($read, $write, $except, NULL) === FALSE) {
				continue;
			}

			foreach(array_keys($read) as $id) {

				$chunk = fread($running[$id]['output'], 65536);

				if($chunk !== '' and $chunk !== FALSE) {
					$running[$id]['buffer'] .= $chunk;
					continue;
				}

				if(feof($running[$id]['output'])) {

					// Un processus arrêté n'a pas joué son fichier jusqu'au bout : sa durée ne dit rien
					if(self::finish($running[$id])) {
						$measured[$running[$id]['path']] = round(microtime(TRUE) - $running[$id]['start'], 2);
					} else {
						$stopped = TRUE;
					}

					unset($running[$id]);

				}

			}

		}

		self::writeDurations($measured);

		return $stopped;

	}

	/**
	 * Ces fichiers, le plus long d'abord, et en tête ceux dont `$durations` ne dit rien. `usort()`
	 * garde l'ordre reçu entre deux fichiers de même durée, donc entre les fichiers inconnus.
	 *
	 * @param array<array{\ReflectionPackage, string}> $files
	 * @param array<string, float> $durations
	 */
	public static function sortByDuration(array $files, array $durations): array {

		usort($files, fn(array $a, array $b) => ($durations[self::getPath(...$b)] ?? INF) <=> ($durations[self::getPath(...$a)] ?? INF));

		return $files;

	}

	/**
	 * Le chemin d'un fichier de test depuis la racine du dépôt.
	 */
	public static function getPath(\ReflectionPackage $package, string $file): string {
		return substr($package->getPath(), strlen(LIME_DIRECTORY) + 1).'/test/'.$file.'.t.php';
	}

	/**
	 * @return array<string, float> La durée en secondes de chaque fichier, par son chemin
	 */
	public static function readDurations(): array {

		$file = TestLockLib::getDirectory().'/'.self::DURATIONS;

		// Aucune passe n'a encore tourné sur ce poste
		if(is_file($file) === FALSE) {
			return [];
		}

		$durations = json_decode((string)file_get_contents($file), TRUE);

		return is_array($durations) ? $durations : [];

	}

	/**
	 * Ajoute les durées de cette passe à celles que le poste connaît. Deux passes peuvent finir
	 * ensemble : le fichier est écrit à côté puis renommé, pour qu'aucune ne lise une moitié de l'autre.
	 */
	private static function writeDurations(array $measured): void {

		if($measured === []) {
			return;
		}

		$directory = TestLockLib::getDirectory();

		if(is_dir($directory) === FALSE) {
			@mkdir($directory, 0777, TRUE);
		}

		$temporary = tempnam($directory, 'durations-');

		file_put_contents($temporary, json_encode($measured + self::readDurations()));
		rename($temporary, $directory.'/'.self::DURATIONS);

	}

	/**
	 * La commande qui lance `dev/test` dans un autre processus, avec l'application, l'environnement
	 * et les constantes de celui-ci.
	 */
	public static function getCommand(array $arguments): array {

		$command = [PHP_BINARY, LIME_DIRECTORY.'/framework/lime.php', '-e', LIME_ENV];

		foreach($_SERVER['constants'] as $name => $value) {
			$command[] = '-c';
			$command[] = $name.'='.$value;
		}

		$command[] = 'dev/test';

		foreach($arguments as $name => $value) {
			$command[] = $name.'='.$value;
		}

		return $command;

	}

	/**
	 * La ligne qui nomme un fichier dont le processus s'est arrêté sans rien en dire, tué par un signal
	 * avant que PHP puisse écrire l'erreur fatale.
	 *
	 * @param array $status Ce que proc_get_status() rend du processus arrêté
	 */
	public static function getStopText(string $path, array $status): string {

		if($status['signaled']) {
			$end = 'killed by signal '.$status['termsig'];
		} else {
			$end = 'exited with code '.$status['exitcode'];
		}

		$stop = 'FATAL ERROR: the run stopped without a verdict, in '.$path.', whose process was '.$end.'.';

		if(TestLib::$summary === FALSE) {
			$stop = "\033[31m".$stop."\033[00m";
		}

		return $stop.PHP_EOL;

	}

	private static function start(\ReflectionPackage $package, string $file, array $arguments): array {

		$counters = tempnam(sys_get_temp_dir(), 'otf-dev-test-');

		$command = self::getCommand([
			'package' => $package->getPackageName(),
			'file' => $file,
			'counters' => $counters,
		] + $arguments);

		// La forme tableau n'ouvre pas de shell sur la commande : sh ne reçoit que le plafond, et
		// remet la commande telle quelle à exec par "$@".
		// La sortie d'erreur n'est pas déclarée, le processus hérite ainsi du descripteur 2 tel quel.
		// Passé en flux (`2 => STDERR`), PHP le recale sur la position qu'il tient pour STDERR, et
		// une passe envoyée dans un fichier par `> fichier 2>&1` s'y réécrivait depuis le début.
		$process = proc_open(
			['sh', '-c', 'ulimit -d '.self::MEMORY.' && exec "$@"', 'sh', ...$command],
			[0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w']],
			$pipes
		);

		stream_set_blocking($pipes[1], FALSE);

		return [
			'id' => get_resource_id($pipes[1]),
			'process' => $process,
			'output' => $pipes[1],
			'buffer' => '',
			'counters' => $counters,
			'path' => self::getPath($package, $file),
			'start' => microtime(TRUE),
		];

	}

	/**
	 * Imprime le rapport du fichier et ajoute ses compteurs à ceux de la passe.
	 *
	 * @return bool FALSE si le processus s'est arrêté sans rendre ses compteurs
	 */
	private static function finish(array $job): bool {

		fclose($job['output']);

		// proc_close() ne rend qu'un code, où un signal ne se distingue pas d'une sortie : l'état se lit
		// avant, dès que le processus a fini. Sa sortie fermée dit seulement qu'il est en train de finir.
		while(($status = proc_get_status($job['process']))['running']) {
			usleep(10000);
		}

		proc_close($job['process']);

		$counters = file_get_contents($job['counters']);
		unlink($job['counters']);

		echo $job['buffer'];

		if($counters !== '') {
			TestLib::addCounters(unserialize($counters, ['allowed_classes' => FALSE]));
			return TRUE;
		}

		// Une erreur fatale de PHP a déjà nommé son test (TestLib::watchFatalError()), un signal n'a
		// rien laissé dire.
		if(str_contains($job['buffer'], 'FATAL ERROR: ') === FALSE) {
			echo self::getStopText($job['path'], $status);
		}

		return FALSE;

	}

}
?>
