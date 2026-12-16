<?php
namespace data;

/**
 * La crontab du compte qui lance : la lire par `crontab -l`, la réécrire par `crontab -`, sous un verrou du
 * compte. Le contenu lu ne quitte jamais l'appelant : une ligne posée à la main peut porter un identifiant.
 *
 * Le binaire est écrit ici, lancé en tableau, sans shell et sans environnement, borné en temps et en taille.
 * Jamais `crontab <fichier>`, qui remplacerait la crontab par un fichier : ce qui s'écrit est toujours une
 * crontab lue, plus ou moins des lignes.
 */
class CrontabLib {

	const TIMEOUT = 5;
	const OUTPUT_MAX = 65536;

	// Le lancement du binaire, `execute()` quand il est NULL : un test y met le sien, qui rend
	// `array{status: int, output: string}` ou NULL, et aucun test ne touche la vraie crontab.
	public static ?\Closure $process = NULL;

	// Le compte qui lance et le propriétaire du clone, `getIdentity()` quand il est NULL : un test y met le sien.
	public static ?\Closure $identity = NULL;

	// Le fichier `main/main/conf/crontab/<environnement>` du code en place, lu sur le disque quand il est NULL : un
	// test y met le sien.
	public static ?\Closure $repository = NULL;

	// Le lime.php de cette installation, celui de `LIME_DIRECTORY` quand il est NULL : un test y met le sien, pour
	// ne pas dépendre du dossier où le clone est posé.
	public static ?\Closure $lime = NULL;

	/**
	 * Le chemin du lime.php que lancent les lignes de crontab de cette installation.
	 */
	public static function getLime(): string {
		return (self::$lime ?? fn() => LIME_DIRECTORY.'/framework/lime.php')();
	}

	/**
	 * Vrai quand la ligne lance `php <getLime()>` juste après ses cinq champs d'horaire. Un compte qui possède deux
	 * clones porte les deux crontabs dans la sienne : une ligne de cette forme appartient à ce clone. Une ligne
	 * écrite autrement (`cd … && php …`, `/usr/bin/php`, `@daily`) rend FALSE, quel que soit le Lime qu'elle lance.
	 */
	public static function isLime(string $line): bool {
		return (preg_match('/^(?:\S+[ \t]+){5}php '.preg_quote(self::getLime(), '/').' /', $line) === 1);
	}

	/**
	 * La sortie de `crontab -l`, chaîne vide quand le compte n'a pas de crontab, NULL quand elle ne se lit pas
	 * dans le délai ou dans la taille.
	 */
	public static function read(): ?string {

		$result = (self::$process ?? self::execute(...))(['-l'], NULL);

		if($result === NULL) {
			return NULL;
		}

		if($result['status'] === 0) {
			return $result['output'];
		}

		// `crontab -l` sort en 1, sans rien sur la sortie, pour un compte qui n'a pas de crontab
		if($result['status'] === 1 and $result['output'] === '') {
			return '';
		}

		return NULL;

	}

	/**
	 * Installe ce contenu comme crontab du compte, par `crontab -`. Vrai quand le binaire sort en 0 : un
	 * fichier qu'il refuse laisse l'ancienne crontab en place.
	 */
	public static function write(string $content): bool {

		$result = (self::$process ?? self::execute(...))(['-'], $content);

		return ($result !== NULL and $result['status'] === 0);

	}

	/**
	 * Les lignes actives d'une crontab, blancs réduits à une espace : ni ligne vide, ni commentaire, ni
	 * variable. Deux lignes qui ne diffèrent que par leurs blancs sont la même.
	 *
	 * @return list<string>
	 */
	public static function getLines(string $content): array {

		$lines = [];

		foreach(explode("\n", str_replace("\r", '', $content)) as $line) {

			$line = self::normalize($line);

			if($line === '' or str_starts_with($line, '#') or preg_match('/^[A-Za-z_][A-Za-z0-9_]*=/', $line) === 1) {
				continue;
			}

			$lines[] = $line;

		}

		return $lines;

	}

	public static function normalize(string $line): string {
		return trim(preg_replace('/\s+/', ' ', $line));
	}

	/**
	 * Le fichier de la crontab du dépôt pour cet environnement, dans le code en place, ou NULL quand il ne se
	 * lit pas. L'environnement vient de `MigrationFormatLib::ENVIRONMENTS`, jamais d'un mot du fichier.
	 */
	public static function getRepository(string $environment): ?string {

		if(in_array($environment, MigrationFormatLib::ENVIRONMENTS, TRUE) === FALSE) {
			return NULL;
		}

		if(self::$repository !== NULL) {
			return (self::$repository)($environment);
		}

		$content = @file_get_contents(LIME_DIRECTORY.'/main/main/conf/crontab/'.$environment);

		return ($content === FALSE) ? NULL : $content;

	}

	/**
	 * Pourquoi ce processus ne touche pas à la crontab, ou NULL. La règle de l'exécutant de Mycelium : le
	 * compte qui possède le clone, celui dont la crontab lance Lime, jamais root, dont la crontab n'est pas
	 * celle de l'installation. Quand l'étape nomme son compte, c'est celui-là.
	 */
	public static function getRefusalAccount(?string $account): ?string {

		$identity = (self::$identity ?? self::getIdentity(...))();

		if($identity['uid'] === 0) {
			return 'La crontab ne se touche pas en root : sous le compte qui possède le clone.';
		}

		if($identity['owner'] === NULL) {
			return 'Le clone n\'a pas de .git dont le propriétaire se lise.';
		}

		if($identity['uid'] !== $identity['owner']) {
			return 'La crontab se touche sous le compte qui possède le .git du clone.';
		}

		if($account !== NULL and $identity['name'] !== $account) {
			return 'L\'étape se joue dans la crontab du compte '.$account.', pas dans celle de '.($identity['name'] ?? 'ce compte').'.';
		}

		return NULL;

	}

	/**
	 * @return array{uid: int, owner: ?int, name: ?string}
	 */
	private static function getIdentity(): array {

		$uid = posix_geteuid();
		$owner = @fileowner(LIME_DIRECTORY.'/.git');
		$user = posix_getpwuid($uid);

		return [
			'uid' => $uid,
			'owner' => ($owner === FALSE) ? NULL : $owner,
			'name' => is_array($user) ? $user['name'] : NULL,
		];

	}

	/**
	 * Prend le verrou de la crontab de ce compte, sans attendre, ou NULL quand un autre le tient ou que son
	 * fichier ne s'ouvre pas. Le verrou est celui du compte unix et non du clone : deux clones d'un même
	 * compte écrivent la même crontab, et son nom ne nomme aucune installation, pour que celles d'un même
	 * compte prennent le même. Un fichier du verrou qu'un autre compte posséderait est refusé.
	 *
	 * @return ?resource
	 */
	public static function lock(): mixed {

		$file = sys_get_temp_dir().'/lime-crontab-'.posix_geteuid().'.lock';

		$handle = @fopen($file, 'c');

		if($handle === FALSE) {
			return NULL;
		}

		$stat = fstat($handle);

		if($stat === FALSE or $stat['uid'] !== posix_geteuid() or ($stat['mode'] & 0170000) !== 0100000 or flock($handle, LOCK_EX | LOCK_NB) === FALSE) {
			fclose($handle);
			return NULL;
		}

		return $handle;

	}

	/**
	 * @param resource $handle
	 */
	public static function unlock(mixed $handle): void {

		flock($handle, LOCK_UN);
		fclose($handle);

	}

	/**
	 * Lance le binaire avec ces arguments, l'entrée passée par un tube, l'erreur standard lue en même temps
	 * que la sortie pour qu'un tube plein ne bloque pas le processus, puis jetée. NULL quand le processus ne
	 * part pas, ou dépasse le délai ou la taille : il est alors tué.
	 *
	 * @param string[] $arguments
	 * @return ?array{status: int, output: string}
	 */
	private static function execute(array $arguments, ?string $input): ?array {

		$process = proc_open(['/usr/bin/crontab', ...$arguments], [0 => ($input === NULL) ? ['file', '/dev/null', 'r'] : ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, LIME_DIRECTORY, []);

		if($process === FALSE) {
			return NULL;
		}

		$pending = $input ?? '';
		$writing = ($input !== NULL);

		if($writing) {
			stream_set_blocking($pipes[0], FALSE);
		}

		stream_set_blocking($pipes[1], FALSE);
		stream_set_blocking($pipes[2], FALSE);

		$output = '';
		$errors = '';
		$deadline = hrtime(TRUE) + self::TIMEOUT * 1000000000;

		while(feof($pipes[1]) === FALSE or feof($pipes[2]) === FALSE) {

			if($writing and $pending === '') {
				fclose($pipes[0]);
				$writing = FALSE;
			}

			if(hrtime(TRUE) >= $deadline or strlen($output) > self::OUTPUT_MAX or strlen($errors) > self::OUTPUT_MAX) {
				proc_terminate($process, 9);
				proc_close($process);
				return NULL;
			}

			$read = array_filter([$pipes[1], $pipes[2]], fn($pipe) => feof($pipe) === FALSE);
			$write = $writing ? [$pipes[0]] : NULL;
			$except = NULL;

			if(stream_select($read, $write, $except, 0, 200000) === FALSE) {
				break;
			}

			if($write !== NULL and $write !== []) {

				$written = fwrite($pipes[0], $pending);

				if($written === FALSE) {
					proc_terminate($process, 9);
					proc_close($process);
					return NULL;
				}

				$pending = substr($pending, $written);

			}

			foreach($read as $pipe) {

				// Jamais plus d'un octet au-delà du plafond, de quoi le constater sans le dépasser : un flux qui l'a
				// passé dans ce même tour n'est plus lu, le tour suivant tue le processus
				$length = min(8192, self::OUTPUT_MAX + 1 - max(strlen($output), strlen($errors)));

				if($length < 1) {
					continue;
				}

				$chunk = fread($pipe, $length);

				if($chunk === FALSE) {
					continue;
				}

				if($pipe === $pipes[1]) {
					$output .= $chunk;
				} else {
					$errors .= $chunk;
				}

			}

		}

		if($writing) {
			fclose($pipes[0]);
		}

		fclose($pipes[1]);
		fclose($pipes[2]);

		$status = proc_close($process);

		// Les deux flux peuvent finir dans le tour même où l'un passe le plafond
		if(strlen($output) > self::OUTPUT_MAX or strlen($errors) > self::OUTPUT_MAX) {
			return NULL;
		}

		return ['status' => $status, 'output' => $output];

	}

}
?>
