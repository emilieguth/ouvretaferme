<?php
namespace dev;

/**
 * Des copies jetables du dépôt, une par état à jouer, pour rejouer un test sur l'amont ou régénérer
 * un module sans rien écrire dans le dépôt de celui qui lance.
 *
 * Une copie est un `git clone --shared --no-checkout` suivi d'un `checkout --detach` : les objets se
 * lisent dans le dépôt par ses alternates, et toute écriture va dans le `.git` de la copie. Un
 * `git worktree` écrirait dans le `.git` du dépôt, et sous Docker, où le PHP tourne en root sur un
 * dépôt monté depuis la machine, ses fichiers y resteraient à root, ni modifiables ni supprimables
 * par le git de la machine.
 *
 * Les copies d'un processus vivent dans un dossier à lui, en 0700, nommé `otf-try-<pid>-<aléa>` sous
 * `sys_get_temp_dir()`, retiré à la fin du processus. Un processus tué ne le retire pas : `sweep()`
 * retire au départ ceux dont le processus est mort, et seulement ceux-là.
 *
 * Une copie porte un lien vers `main/secret.c.php`, que git ne suit pas et sans lequel l'application
 * ne démarre pas. Le retrait ne suit aucun lien, ni celui-là, ni ceux que le dépôt suit ou qu'un
 * patch essayé ajoute : il retirerait sinon ce vers quoi ils pointent.
 */
class TestCloneLib {

	const PREFIX = 'otf-try-';

	/**
	 * Les fichiers que git ne suit pas et sans lesquels l'application ne démarre pas.
	 */
	const CONFIGS = ['main/secret.c.php'];

	private static ?string $directory = NULL;

	private static int $clones = 0;

	/**
	 * Le dossier des copies de ce processus, créé au premier appel, ou NULL quand il ne se crée pas.
	 */
	public static function getDirectory(): ?string {

		if(self::$directory !== NULL and is_dir(self::$directory)) {
			return self::$directory;
		}

		$directory = self::getTemporaryRoot().'/'.self::PREFIX.getmypid().'-'.bin2hex(random_bytes(6));

		if(@mkdir($directory, 0700) === FALSE) {
			return NULL;
		}

		// mkdir() applique le umask : le mode se repose après coup.
		chmod($directory, 0700);

		self::$directory = $directory;

		register_shutdown_function(fn() => self::remove($directory));

		return $directory;

	}

	/**
	 * Un chemin de fichier dans le dossier de ce processus, ou NULL.
	 */
	public static function getFile(string $name): ?string {

		$directory = self::getDirectory();

		return ($directory === NULL) ? NULL : $directory.'/'.$name;

	}

	/**
	 * Une copie du dépôt à la révision donnée (un sha résolu), ou NULL quand elle ne se fait pas, ou
	 * que git n'y répond pas : une sentinelle qui y tournerait lirait alors le système de fichiers
	 * entier, `secret.c.php` compris (SentinelLib::getTracked()).
	 */
	public static function create(string $sha): ?string {

		if(preg_match('/^[0-9a-f]{40,64}$/', $sha) !== 1) {
			return NULL;
		}

		$directory = self::getDirectory();

		if($directory === NULL) {
			return NULL;
		}

		$clone = $directory.'/clone-'.(++self::$clones);

		if(
			SentinelLib::getGitOutput('clone', '--quiet', '--shared', '--no-checkout', SentinelLib::getRoot(), $clone) === NULL or
			SentinelLib::getGitOutput('-C', $clone, 'checkout', '--quiet', '--detach', $sha) === NULL or
			(SentinelLib::getGitPaths('-C', $clone, 'ls-files') ?? []) === []
		) {
			self::remove($clone);
			return NULL;
		}

		foreach(self::CONFIGS as $config) {

			$source = SentinelLib::getRoot().'/'.$config;

			if(file_exists($source) and file_exists($clone.'/'.$config) === FALSE and is_dir(dirname($clone.'/'.$config))) {
				symlink($source, $clone.'/'.$config);
			}

		}

		return $clone;

	}

	/**
	 * Retire un chemin du dossier d'un processus sans suivre aucun lien : un lien se retire, jamais
	 * ce vers quoi il pointe. Un chemin hors de `sys_get_temp_dir()` ou hors du préfixe est laissé.
	 */
	public static function remove(string $path): void {

		if(self::isTemporary($path) === FALSE) {
			return;
		}

		self::removeWithoutLinks($path);

	}

	/**
	 * Retire les dossiers des processus morts, et seulement eux : un vrai dossier (pas un lien), au
	 * préfixe suivi d'un pid, à l'utilisateur courant, en 0700, directement sous le dossier temporaire.
	 * Le dossier temporaire peut être partagé avec d'autres utilisateurs ou d'autres conteneurs.
	 */
	public static function sweep(): void {

		if(function_exists('posix_geteuid') === FALSE) {
			return;
		}

		$root = self::getTemporaryRoot();

		foreach(scandir($root) ?: [] as $name) {

			if(preg_match('/^'.preg_quote(self::PREFIX, '/').'([0-9]+)-[0-9a-f]+$/', $name, $match) !== 1) {
				continue;
			}

			$path = $root.'/'.$name;

			if(self::isOwnDirectory($path) === FALSE or self::isAlive((int)$match[1])) {
				continue;
			}

			self::removeWithoutLinks($path);

		}

	}

	/**
	 * Un fichier d'échange qu'un autre processus de dev/try peut lire ou écrire : dans un dossier de
	 * processus qui est un vrai dossier, à l'utilisateur courant, en 0700, et lui-même pas un lien.
	 * `file_put_contents()` suivrait un lien posé à sa place.
	 */
	public static function isExchangeFile(string $path): bool {

		if(self::isTemporary($path) === FALSE or is_link($path) or function_exists('posix_geteuid') === FALSE) {
			return FALSE;
		}

		$root = self::getTemporaryRoot();

		return (dirname($path) === $root.'/'.explode('/', substr($path, strlen($root) + 1))[0] and self::isOwnDirectory(dirname($path)));

	}

	/**
	 * Un vrai dossier, vu par `lstat()` et non à travers un lien, à l'utilisateur courant, en 0700.
	 */
	private static function isOwnDirectory(string $path): bool {

		$stat = @lstat($path);

		return (
			$stat !== FALSE and
			($stat['mode'] & 0170000) === 0040000 and
			$stat['uid'] === posix_geteuid() and
			($stat['mode'] & 0777) === 0700
		);

	}

	private static function isAlive(int $pid): bool {

		if($pid === getmypid()) {
			return TRUE;
		}

		return is_dir('/proc/'.$pid) or (function_exists('posix_kill') and posix_kill($pid, 0));

	}

	private static function getTemporaryRoot(): string {
		return realpath(sys_get_temp_dir()) ?: sys_get_temp_dir();
	}

	/**
	 * Un chemin du dossier d'un processus : son premier segment sous le dossier temporaire porte le
	 * préfixe, et aucun segment ne remonte.
	 */
	public static function isTemporary(string $path): bool {

		$root = self::getTemporaryRoot().'/';

		if(str_starts_with($path, $root) === FALSE or str_contains($path, '/..') or str_contains($path, '/./')) {
			return FALSE;
		}

		return (preg_match('/^'.preg_quote(self::PREFIX, '/').'[0-9]+-[0-9a-f]+$/', explode('/', substr($path, strlen($root)))[0]) === 1);

	}

	private static function removeWithoutLinks(string $path): void {

		if(is_link($path)) {
			unlink($path);
			return;
		}

		if(is_dir($path) === FALSE) {

			if(file_exists($path)) {
				unlink($path);
			}

			return;

		}

		foreach(scandir($path) ?: [] as $name) {

			if($name === '.' or $name === '..') {
				continue;
			}

			self::removeWithoutLinks($path.'/'.$name);

		}

		rmdir($path);

	}

}
?>
