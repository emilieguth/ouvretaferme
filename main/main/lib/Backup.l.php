<?php
namespace main;

class BackupLib {

	const LOCAL_BACKUP_DIR = '/var/www/';
	const LOCAL_DATABASE_BACKUP_FILE = 'backup.sql';
	const LOCAL_DATABASE_MANIFEST_FILE = 'backup-manifest.json';
	const LOCAL_STRUCTURES_BACKUP_FILE = 'structures-mysql.tar.gz';
	const LOCAL_STRUCTURES_DUMP_DIR = 'mysql-backup/';
	// Sous LOCAL_STRUCTURES_DUMP_DIR, hors du dossier que l'archive emporte : le découpage du dump unique s'y écrit avant de prendre la place des dumps de la veille
	const LOCAL_SPLIT_DIR = 'split/';
	const LOCAL_DECOR_BACKUP_FILE = 'structures-decor-mysql.tar.gz';
	const LOCAL_STORAGE_DIR = 'storage/';
	// Le dossier du serveur de la démo, défaut de MainSetting::$backupServer quand le secret n'en nomme aucun
	const SERVER_BACKUP_DIR = '/var/www/otf-backup/';
	const DATABASE_FOLDER = 'mysql';
	const STORAGE_FOLDER = 'storage';
	const MANIFEST_FILE = 'manifest.json';

	const DURATION_BACKUP_IN_DAYS = 15;

	const DISK_SPACE_ALERT_IN_DAYS = 5;

	// Ce que company/cron/backup réserve quand il refait les bases de structure une à une (isDumpedTogether())
	const TOGETHER_FALLBACK = 'fallback';

	// Le temps de renommer les fichiers du dump unique, qui ne lisent ni n'écrivent rien
	const TOGETHER_WAIT_IN_SECONDS = 60;

	// Le dump unique de 2 h 17 prend toutes les bases, et son repli réécrit backup.sql en place : l'archive de 3 h 15
	// attend le témoin de la nuit, relu à cet intervalle, au plus pendant cette durée
	const DATABASE_WAIT_IN_SECONDS = 5400;
	const DATABASE_WAIT_EVERY_IN_SECONDS = 30;

	/**
	 * Les étapes de sauvegarde rendent chacune ce qui a échoué, une phrase par étape avec son code,
	 * et jamais la commande, qui nomme le compte et l'hôte du serveur de sauvegarde.
	 *
	 * Chaque scp vers ce serveur porte `-O`, le protocole historique : la commande forcée qui y reçoit
	 * la clé (main/main/conf/demo/sauvegarde.sh, internal/yesterday/conf/sauvegarde.sh) compare un chemin
	 * d'arrivée, et sftp, que scp emploie sans cette option à partir d'OpenSSH 9.0, ne se borne pas à un
	 * dossier sans chroot.
	 */
	public static function backupStructures(): array {

		$day = \Clock::date();
		[$serverUser, $serverHostname, $serverDirectory] = self::getHostData();

		$command = 'scp -O '.self::LOCAL_BACKUP_DIR.self::LOCAL_STRUCTURES_BACKUP_FILE.' '.$serverUser.'@'.$serverHostname.':'.$serverDirectory.self::DATABASE_FOLDER.'/'.$day.'-structure.tar.gz';
		self::exec($command, $code);

		if($code !== 0) {
			return ['L\'envoi de l\'archive des structures au serveur de sauvegarde a échoué (scp, code '.$code.').'];
		}

		return [];

	}

	public static function backupDecor(array $bases): array {

		$command = self::getDecorCommand($bases);

		if($command === '') {
			return [];
		}

		self::exec($command, $code);

		if($code !== 0) {
			return ['L\'archive des bases du décor a échoué (tar ou mv, code '.$code.').'];
		}

		return [];

	}

	public static function backupDatabase(): array {

		$day = \Clock::date();

		// Hors production, aucun témoin ne s'écrit (putManifest()) : il n'y a rien à attendre, l'archive et l'envoi s'impriment
		if(LIME_ENV === ENV_PROD and self::isDumpedTonight(self::LOCAL_BACKUP_DIR.self::LOCAL_DATABASE_MANIFEST_FILE) === FALSE) {
			return ['Le témoin du dump de la base commune n\'est pas de cette nuit après '.intdiv(self::DATABASE_WAIT_IN_SECONDS, 60).' minutes d\'attente, parce que le dump de la nuit n\'a pas fini ou a échoué. L\'archive de la base commune n\'est ni faite ni envoyée.'];
		}

		[$serverUser, $serverHostname, $serverDirectory] = self::getHostData();

		$failures = [];

		// Sous un nom temporaire, renommé ensuite : l'archive prend la place de celle de la veille au lieu de la
		// réécrire. Le témoin du dump part avec lui, pour que la restauration sache sur quel commit le charger.
		self::exec('tar czf '.self::LOCAL_BACKUP_DIR.self::LOCAL_DATABASE_BACKUP_FILE.'.tar.gz.tmp -C '.self::LOCAL_BACKUP_DIR.' '.self::LOCAL_DATABASE_BACKUP_FILE.' '.self::LOCAL_DATABASE_MANIFEST_FILE.' && mv '.self::LOCAL_BACKUP_DIR.self::LOCAL_DATABASE_BACKUP_FILE.'.tar.gz.tmp '.self::LOCAL_BACKUP_DIR.self::LOCAL_DATABASE_BACKUP_FILE.'.tar.gz', $code);

		if($code !== 0) {
			$failures[] = 'L\'archive de la base commune a échoué (tar ou mv, code '.$code.').';
		}

		$command = 'scp -O '.self::LOCAL_BACKUP_DIR.self::LOCAL_DATABASE_BACKUP_FILE.'.tar.gz '.$serverUser.'@'.$serverHostname.':'.$serverDirectory.self::DATABASE_FOLDER.'/'.$day.'.tar.gz';
		self::exec($command, $code);

		if($code !== 0) {
			$failures[] = 'L\'envoi de l\'archive de la base commune au serveur de sauvegarde a échoué (scp, code '.$code.').';
		}

		return $failures;

	}

	/**
	 * Le dump de la nuit, à 2 h 17 : la base commune et chaque base de structure en un seul `mysqldump
	 * --single-transaction --databases`, pour qu'elles soient toutes prises au même instant (décidé le 2026-11-26).
	 * Le dump est découpé en un fichier par base, de la forme d'avant (`splitDump()`), et les deux témoins portent le
	 * même instant.
	 *
	 * Un dump unique qui échoue laisse la nuit au fonctionnement d'avant : la base commune est refaite seule ici, et
	 * company/cron/backup, qui ne trouve pas les bases de structure réservées au dump unique, les refait une à une
	 * (`isDumpedTogether()`). Le témoin de la base commune s'écrit même quand son dump échoue : celui de la veille,
	 * resté à côté d'un dump neuf, dirait un autre commit que celui qui l'a fait.
	 */
	public static function dumpDatabase(): array {

		$common = \user\User::model()->getDatabase();

		try {
			return self::dumpTogether($common, self::getStructureDatabases(), self::getManifest(HeadLib::get(), \Clock::datetime()));
		} catch(\Exception $e) {
			$failures = ['Le dump unique de toutes les bases a échoué ('.$e->getMessage().'). La base commune est sauvegardée seule, et company/cron/backup sauvegarde les bases de structure une à une.'];
		}

		$manifest = self::getManifest(HeadLib::get(), \Clock::datetime());

		$code = self::dumpNightly($common, self::LOCAL_BACKUP_DIR.self::LOCAL_DATABASE_BACKUP_FILE);

		$failures = [...$failures, ...self::putManifest(self::LOCAL_BACKUP_DIR.self::LOCAL_DATABASE_MANIFEST_FILE, $manifest)];

		if($code !== 0) {
			$failures[] = 'Le dump de la base commune a échoué (mysqldump, code '.$code.').';
		}

		return $failures;

	}

	/**
	 * Lève tant que la base commune n'a pas pris la place de celle de la veille : l'appelant la refait alors seule. Les
	 * bases de structure ne prennent la place des leurs que réservées à ce dump (`claimTogether()`), et leur témoin
	 * ne s'écrit qu'une fois toutes renommées : sans lui, company/cron/backup les refait une à une.
	 */
	private static function dumpTogether(string $common, array $structures, array $manifest): array {

		$directory = self::LOCAL_BACKUP_DIR.self::LOCAL_STRUCTURES_DUMP_DIR.self::LOCAL_SPLIT_DIR;
		$structuresDirectory = self::LOCAL_BACKUP_DIR.self::LOCAL_STRUCTURES_DUMP_DIR.'backup/';
		$bases = [$common, ...$structures];
		$command = self::getDatabasesDumpCommand($bases, ['--single-transaction']);

		// Hors production, comme dans dumpNightly(), la commande s'imprime et compte pour réussie : rien n'est découpé ni renommé
		if(LIME_ENV !== ENV_PROD) {

			echo implode(' ', $command).' > '.$directory."\n";

			return [
				...self::putManifest(self::LOCAL_BACKUP_DIR.self::LOCAL_DATABASE_MANIFEST_FILE, $manifest),
				...self::putManifest($structuresDirectory.self::MANIFEST_FILE, $manifest),
			];

		}

		if(is_dir($directory) === FALSE and mkdir($directory, 0700) === FALSE) {
			throw new \Exception('The directory '.$directory.' cannot be created.');
		}

		self::runTogether($command, self::getDumpDefaults(\Database::SERVER('user')), $directory, $bases);

		// Un fichier découpé qui ne prend pas la place du sien est retiré : ensemble, ils pèsent autant que toutes les bases
		if(rename($directory.$common.'.sql', self::LOCAL_BACKUP_DIR.self::LOCAL_DATABASE_BACKUP_FILE) === FALSE) {
			self::removeSplit($directory, $bases);
			throw new \Exception('The dump of '.$common.' cannot replace the previous one.');
		}

		$failures = self::putManifest(self::LOCAL_BACKUP_DIR.self::LOCAL_DATABASE_MANIFEST_FILE, $manifest);

		if(self::claimTogether($manifest['dumpedAt']) === FALSE) {

			self::removeSplit($directory, $structures);

			$failures[] = 'Les bases de structure du dump unique ne sont pas reprises, parce qu\'elles sont déjà réservées pour la nuit du '.substr($manifest['dumpedAt'], 0, 10).', par company/cron/backup ou par un dump unique précédent, ou que Redis ne répond pas. Les dumps de structure déjà en place restent.';

			return $failures;

		}

		$failuresStructure = [];

		foreach($structures as $base) {

			if(rename($directory.$base.'.sql', $structuresDirectory.$base.'.sql') === FALSE) {
				$failuresStructure[] = 'Le dump de '.$base.' n\'a pas pu prendre la place du précédent.';
			}

		}

		if($failuresStructure === []) {
			$failures = [...$failures, ...self::putManifest($structuresDirectory.self::MANIFEST_FILE, $manifest)];
		}

		return [...$failures, ...$failuresStructure];

	}

	private static function removeSplit(string $directory, array $bases): void {

		foreach($bases as $base) {
			unlink($directory.$base.'.sql');
		}

	}

	/**
	 * Les bases de structure que le serveur porte, dans l'ordre des structures : mysqldump échoue en entier sur une base
	 * qu'il ne trouve pas.
	 */
	public static function getStructureDatabases(): array {

		$cStructure = \structure\Structure::model()
			->select('id')
			->sort('id')
			->getCollection();

		return \data\CleanTestStructureLib::getDatabases($cStructure->getIds());

	}

	/**
	 * Réserve les bases de structure de la nuit au dump unique, sous l'instant de son témoin, si company/cron/backup ne
	 * les a pas déjà prises pour les refaire une à une (`isDumpedTogether()`). `add()` n'écrit qu'une clé absente : des
	 * deux, seul le premier l'obtient. La nuit est celle du témoin, pas celle de la réservation : un dump relancé à la
	 * main qui passe minuit ne prend pas la nuit suivante.
	 */
	public static function claimTogether(string $dumpedAt): bool {

		try {
			return \Cache::redis()->add(self::getTogetherKey(substr($dumpedAt, 0, 10)), $dumpedAt, 86400);
		} catch(\Exception) {
			// Sans Redis, rien n'est réservé : les bases de structure reviennent à company/cron/backup, qui les refait une à une
			return FALSE;
		}

	}

	/**
	 * company/cron/backup ne refait pas les bases de structure quand le dump unique de la nuit les a écrites, et les
	 * réserve pour lui sinon : un dump unique qui finit plus tard ne remplace pas alors ses fichiers. La réservation du
	 * dump unique précède ses renommages, et seul son témoin, écrit après eux, dit qu'ils sont faits. Le témoin doit
	 * porter l'instant réservé, ce qui écarte celui d'une autre nuit. Il est attendu `$wait` secondes, puis la nuit
	 * revient aux dumps une à une.
	 */
	public static function isDumpedTogether(string $file = self::LOCAL_BACKUP_DIR.self::LOCAL_STRUCTURES_DUMP_DIR.'backup/'.self::MANIFEST_FILE, int $wait = self::TOGETHER_WAIT_IN_SECONDS): bool {

		$key = self::getTogetherKey(\Clock::date());

		try {

			if(\Cache::redis()->add($key, self::TOGETHER_FALLBACK, 86400)) {
				return FALSE;
			}

			$dumpedAt = \Cache::redis()->get($key);

		} catch(\Exception) {
			// Sans Redis, les bases de structure sont refaites une à une : une nuit ne reste pas sans elles
			return FALSE;
		}

		// FALSE pour une clé expirée entre add() et get()
		if($dumpedAt === FALSE or $dumpedAt === self::TOGETHER_FALLBACK) {
			return FALSE;
		}

		return self::waitManifest($file, fn(?string $dumpedAtManifest) => ($dumpedAtManifest === $dumpedAt), $wait, 1);

	}

	/**
	 * Le témoin de la base commune s'écrit après son dump, que le dump unique réussisse ou que le repli la refasse
	 * seule (`dumpDatabase()`) : tant qu'il n'est pas de la nuit, backup.sql est celui de la veille ou s'écrit encore.
	 */
	public static function isDumpedTonight(string $file, int $wait = self::DATABASE_WAIT_IN_SECONDS): bool {

		$day = \Clock::date();

		return self::waitManifest($file, fn(?string $dumpedAt) => ($dumpedAt !== NULL and str_starts_with($dumpedAt, $day.' ')), $wait, self::DATABASE_WAIT_EVERY_IN_SECONDS);

	}

	/**
	 * Une clé par nuit : la réservation d'une nuit ne dit rien de la suivante.
	 */
	public static function getTogetherKey(string $day): string {

		return 'main-backup-together-'.$day;

	}

	/**
	 * Relit le témoin toutes les `$every` secondes, au plus `$wait` secondes : il s'écrit après les dumps qu'il date.
	 */
	private static function waitManifest(string $file, \Closure $isExpected, int $wait, int $every): bool {

		for($elapsed = 0; $elapsed <= $wait; $elapsed += $every) {

			if($elapsed > 0) {
				sleep($every);
			}

			if($isExpected(self::getManifestDumpedAt($file))) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Le fichier se lit tel que le disque le porte : absent avant le premier dump unique, ou d'une autre forme.
	 */
	private static function getManifestDumpedAt(string $file): ?string {

		$content = is_file($file) ? file_get_contents($file) : FALSE;

		if($content === FALSE) {
			return NULL;
		}

		$manifest = json_decode($content, TRUE);

		return is_array($manifest) ? ($manifest['dumpedAt'] ?? NULL) : NULL;

	}

	/**
	 * Le dump d'une base de structure s'écrit sous un nom daté et ne prend la place de celui de la
	 * veille que réussi : un dump raté est vide ou tronqué, et le dernier bon doit rester dans l'archive.
	 */
	public static function dumpStructure(string $base): array {

		$directory = self::LOCAL_BACKUP_DIR.self::LOCAL_STRUCTURES_DUMP_DIR;
		$file = $directory.\Clock::date().'-'.$base.'.sql';

		$code = self::dumpNightly($base, $file);

		// Hors production, dumpNightly() n'a rien écrit : il n'y a ni fichier à renommer, ni échec à dire.
		if(LIME_ENV !== ENV_PROD) {
			return [];
		}

		if($code !== 0) {
			unlink($file);
			return ['Le dump de '.$base.' a échoué (mysqldump, code '.$code.'), l\'archive garde le dump précédent s\'il existe.'];
		}

		if(rename($file, $directory.'backup/'.$base.'.sql') === FALSE) {
			unlink($file);
			return ['Le dump de '.$base.' n\'a pas pu prendre la place du précédent.'];
		}

		return [];

	}

	/**
	 * Le témoin s'écrit dans le dossier des dumps, que l'archive emporte entier, une fois les dumps de la nuit faits.
	 * Un dump qui a échoué cette nuit laisse dans l'archive celui d'une nuit précédente, que le témoin ne date pas.
	 * Après le dump unique, le témoin est déjà là (`isDumpedTogether()`), au même instant que celui de la base commune.
	 */
	public static function archiveStructures(bool $isDumpedTogether = FALSE): array {

		// Un témoin raté ne retient pas l'archive : sans elle, l'envoi qui suit ferait partir celle de la veille sous le
		// nom du jour.
		$failures = $isDumpedTogether ? [] : self::putManifest(self::LOCAL_BACKUP_DIR.self::LOCAL_STRUCTURES_DUMP_DIR.'backup/'.self::MANIFEST_FILE, self::getManifest(HeadLib::get(), \Clock::datetime()));

		// Sous un nom temporaire, renommé ensuite : l'archive prend la place de celle de la veille au lieu de la réécrire.
		self::exec('tar czf '.self::LOCAL_BACKUP_DIR.self::LOCAL_STRUCTURES_BACKUP_FILE.'.tmp '.self::LOCAL_BACKUP_DIR.self::LOCAL_STRUCTURES_DUMP_DIR.'backup/ && mv '.self::LOCAL_BACKUP_DIR.self::LOCAL_STRUCTURES_BACKUP_FILE.'.tmp '.self::LOCAL_BACKUP_DIR.self::LOCAL_STRUCTURES_BACKUP_FILE, $code);

		if($code !== 0) {
			$failures[] = 'L\'archive des dumps a échoué (tar ou mv, code '.$code.').';
		}

		return $failures;

	}

	/**
	 * Le dump d'une nuit, sous un instantané qui ne verrouille aucune table. Hors production, la
	 * commande s'imprime et compte pour réussie, comme les envois de `exec()` : un poste qui installe
	 * la crontab de dev n'écrit pas chaque nuit ses bases sur son disque.
	 */
	public static function dumpNightly(string $base, string $file): int {

		$options = ['--single-transaction'];

		if(LIME_ENV !== ENV_PROD) {
			echo implode(' ', self::getDumpCommand($base, $options)).' > '.$file."\n";
			return 0;
		}

		return self::dump($base, $file, $options);

	}

	/**
	 * Le compte et le mot de passe sont ceux de la connexion à la base commune, lus là où
	 * l'application les lit : aucune ligne de commande, aucune crontab et aucun fichier ne les porte.
	 * Le fichier à ce chemin est retiré avant d'être écrit : `$file` ne reçoit que des constantes et
	 * un nom de base lu en base, une saisie y désignerait le fichier à détruire.
	 */
	public static function dump(string $base, string $file, array $options = []): int {

		return self::runDump(self::getDumpCommand($base, $options), self::getDumpDefaults(\Database::SERVER('user')), $file);

	}

	/**
	 * mysqldump lit son compte dans un fichier d'options qui n'existe que sur le descripteur 3 : rien
	 * n'en paraît dans les arguments du processus, que tout compte du serveur peut lire.
	 */
	public static function getDumpCommand(string $base, array $options = []): array {

		return ['mysqldump', '--defaults-extra-file=/dev/fd/3', ...$options, $base];

	}

	/**
	 * Le dump de plusieurs bases en un seul instantané. `--databases` fait écrire à mysqldump, avant chaque base, son
	 * nom, sa création et son `USE`, que `splitDump()` retire.
	 */
	public static function getDatabasesDumpCommand(array $bases, array $options = []): array {

		return ['mysqldump', '--defaults-extra-file=/dev/fd/3', ...$options, '--databases', ...$bases];

	}

	/**
	 * La section `[client]` que lit mysqldump. Il doit joindre le serveur que joint l'application,
	 * qui se connecte par l'hôte seul (`Database::dsn()`) : un port transmis ici pourrait en désigner
	 * un autre. Un saut de ligne dans une valeur ouvrirait une seconde ligne d'options, d'où le refus.
	 */
	public static function getDumpDefaults(#[\SensitiveParameter] array $server): string {

		$lines = ['[client]'];

		foreach(['user' => 'login', 'password' => 'password', 'host' => 'host'] as $option => $parameter) {

			$value = (string)$server[$parameter];

			if(strpbrk($value, "\r\n") !== FALSE) {
				throw new \Exception('Database server parameter \''.$parameter.'\' holds a line break.');
			}

			$lines[] = $option.'="'.addcslashes($value, '\\"').'"';

		}

		return implode("\n", $lines)."\n";

	}

	/**
	 * Le fichier de la veille est retiré, et non réécrit : un fichier neuf reçoit ses droits avant la
	 * première ligne du dump, un lecteur qui tenait l'ancien ouvert ne lit pas le nouveau, et un lien
	 * posé à ce nom n'est pas suivi.
	 */
	public static function runDump(array $command, #[\SensitiveParameter] string $defaults, string $file): int {

		if(file_exists($file) or is_link($file)) {
			unlink($file);
		}

		touch($file);
		chmod($file, 0600);

		return self::openDump($command, $defaults, ['file', $file, 'w']);

	}

	/**
	 * Le dump unique, découpé à mesure qu'il sort dans `$directory` (`splitDump()`). Lève sur un code de sortie non nul,
	 * un flux incomplet ou une base absente du flux, et rien de ce découpage ne reste alors dans le dossier.
	 */
	public static function runTogether(array $command, #[\SensitiveParameter] string $defaults, string $directory, array $bases): void {

		$error = NULL;

		$code = self::openDump($command, $defaults, ['pipe', 'w'], function($output) use($directory, $bases, &$error) {

			try {
				self::splitDump($output, $directory, $bases);
			} catch(\Exception $e) {
				$error = $e->getMessage();
			}

		});

		if($error !== NULL) {
			throw new \Exception('mysqldump, code '.$code.', '.$error);
		}

		if($code !== 0) {

			// Un flux qui finit par son pied ne prouve rien sous un code d'échec : une table a pu manquer en chemin
			foreach($bases as $base) {
				unlink($directory.$base.'.sql');
			}

			throw new \Exception('mysqldump, code '.$code);

		}

	}

	/**
	 * La sortie d'erreur de mysqldump est perdue à dessein : elle recopie une ligne d'options qu'elle ne
	 * sait pas lire, mot de passe compris, et seul le code de sortie remonte. L'environnement se réduit à
	 * PATH, sans HOME, pour qu'aucun fichier d'options d'un compte ne s'ajoute à celui du descripteur.
	 *
	 * @param array $output La sortie de mysqldump sous la forme que prend `proc_open()` : un fichier, ou un tube que lit `$read`
	 */
	private static function openDump(array $command, #[\SensitiveParameter] string $defaults, array $output, ?\Closure $read = NULL): int {

		$process = proc_open(
			[...$command],
			[0 => ['file', '/dev/null', 'r'], 1 => $output, 2 => ['file', '/dev/null', 'w'], 3 => ['pipe', 'r']],
			$pipes,
			NULL,
			['PATH' => getenv('PATH')]
		);

		if($process === FALSE) {
			return 127;
		}

		fwrite($pipes[3], $defaults);
		fclose($pipes[3]);

		if($read !== NULL) {

			// Fermé avant d'attendre le processus : un mysqldump qui écrit encore après un découpage abandonné s'arrête au lieu d'attendre un lecteur
			try {
				$read($pipes[1]);
			} finally {
				fclose($pipes[1]);
			}

		}

		return proc_close($process);

	}

	/**
	 * Découpe le flux d'un `mysqldump --databases` en un fichier par base, `<base>.sql` dans `$directory`, de la forme
	 * d'un dump de cette seule base : l'en-tête du flux en tête de chaque fichier, son pied à la fin, sans les lignes
	 * `-- Current Database`, `CREATE DATABASE` ni `USE` qui ouvrent chaque base. L'en-tête nomme la base du fichier,
	 * comme celui d'un dump d'une seule base.
	 *
	 * Le flux se lit ligne à ligne, et mysqldump borne une ligne de données à la taille de son tampon réseau : rien ne se
	 * charge en entier en mémoire. Une base revient quand une des bases du dump porte des vues, que mysqldump écrit
	 * après toutes les tables, sous un second `USE` : la suite s'ajoute à son fichier. Le pied n'est connu qu'à la fin
	 * du flux, et s'ajoute alors à chaque fichier.
	 *
	 * Lève, sans laisser aucun fichier de ce découpage, sur un flux sans pied (tronqué), sur une base que `$bases` ne
	 * nomme pas, et sur une base de `$bases` absente du flux. Un nom lu dans le flux ne désigne ainsi jamais un fichier
	 * qu'on n'attend pas.
	 *
	 * @param resource $input
	 * @param string[] $bases
	 */
	public static function splitDump($input, string $directory, array $bases): void {

		$header = [];
		$pending = [];
		$files = [];
		$output = NULL;

		$mask = umask(0077);

		try {

			while(($line = fgets($input)) !== FALSE) {

				if(preg_match('~\A-- Current Database: `([^`]+)`\n\z~', $line, $matches) === 1) {

					$base = $matches[1];

					if(array_slice($pending, -2) !== ["\n", "--\n"]) {
						throw new \Exception('The stream does not open database '.$base.' as mysqldump does.');
					}

					$lines = array_slice($pending, 0, -2);
					$pending = [];

					if($output === NULL) {
						$header = [...$header, ...$lines];
					} else {
						self::writeLines($output, $lines);
						fclose($output);
						$output = NULL;
					}

					if(in_array($base, $bases, TRUE) === FALSE) {
						throw new \Exception('The stream holds database '.$base.', which was not asked for.');
					}

					self::skipDatabaseOpening($input, $base);

					$file = $directory.$base.'.sql';

					if(array_key_exists($base, $files)) {
						$output = fopen($file, 'a');
					} else {

						if(file_exists($file) or is_link($file)) {
							unlink($file);
						}

						$files[$base] = $file;
						$output = fopen($file, 'x');

						if($output !== FALSE) {
							self::writeLines($output, preg_replace('~^(-- Host: .*Database: ).*$~', '${1}'.$base, $header));
						}

					}

					if($output === FALSE) {
						$output = NULL;
						throw new \Exception('The dump of '.$base.' cannot be written.');
					}

					continue;

				}

				$pending[] = $line;

				if(self::isSplitPending($line)) {
					continue;
				}

				if($output !== NULL) {
					self::writeLines($output, $pending);
				} else if(count($header) < 100) {
					$header = [...$header, ...$pending];
				} else {
					// L'en-tête de mysqldump tient en une vingtaine de lignes : ce flux n'est pas celui d'un dump --databases
					throw new \Exception('The stream opens no database.');
				}

				$pending = [];

			}

			$footer = NULL;

			foreach($pending as $index => $line) {

				// Le pied rétablit ce que l'en-tête a changé : les variables @OLD_, et le journal binaire de la session quand le serveur tourne avec GTID
				if(preg_match('~=\s*@((MYSQL_)?OLD_|MYSQLDUMP_TEMP_LOG_BIN\b)~', $line) === 1) {
					$footer = $index;
					break;
				}

			}

			if($output === NULL or $footer === NULL or preg_match('~\A-- Dump completed on .+\n\z~', $pending[array_key_last($pending)]) !== 1) {
				throw new \Exception('The stream ends before the footer of mysqldump, it is truncated.');
			}

			self::writeLines($output, array_slice($pending, 0, $footer));
			fclose($output);
			$output = NULL;

			$missing = array_diff($bases, array_keys($files));

			if($missing !== []) {
				throw new \Exception('The stream lacks database '.implode(', ', $missing).'.');
			}

			foreach($files as $base => $file) {

				$output = fopen($file, 'a');

				if($output === FALSE) {
					$output = NULL;
					throw new \Exception('The dump of '.$base.' cannot be written.');
				}

				self::writeLines($output, array_slice($pending, $footer));
				fclose($output);
				$output = NULL;

			}

		} catch(\Throwable $e) {

			if($output !== NULL) {
				fclose($output);
			}

			foreach($files as $file) {

				if(file_exists($file)) {
					unlink($file);
				}

			}

			throw $e;

		} finally {
			umask($mask);
		}

	}

	/**
	 * Les lignes qui peuvent précéder l'ouverture d'une base (une ligne vide, `--`) ou appartenir au pied du flux : elles
	 * attendent la suite pour savoir à quel fichier elles reviennent.
	 */
	private static function isSplitPending(string $line): bool {

		return (
			$line === "\n" or
			$line === "--\n" or
			str_starts_with($line, '/*!') or
			str_starts_with($line, 'SET ') or
			str_starts_with($line, '-- Dump completed on ')
		);

	}

	/**
	 * Ce que mysqldump écrit après `-- Current Database` : `--`, une ligne vide, puis `CREATE DATABASE` et une ligne vide
	 * à la première ouverture de la base, puis son `USE`.
	 *
	 * @param resource $input
	 */
	private static function skipDatabaseOpening($input, string $base): void {

		if(fgets($input) !== "--\n" or fgets($input) !== "\n") {
			throw new \Exception('The stream does not open database '.$base.' as mysqldump does.');
		}

		$line = fgets($input);

		if($line !== FALSE and str_starts_with($line, 'CREATE DATABASE ') and str_contains($line, ' `'.$base.'` ')) {

			if(fgets($input) !== "\n") {
				throw new \Exception('The stream does not open database '.$base.' as mysqldump does.');
			}

			$line = fgets($input);

		}

		if($line !== 'USE `'.$base.'`;'."\n") {
			throw new \Exception('The stream does not open database '.$base.' as mysqldump does.');
		}

	}

	/**
	 * Une écriture courte, sur un disque plein, lève : le fichier serait tronqué.
	 *
	 * @param resource $output
	 */
	private static function writeLines($output, array $lines): void {

		foreach($lines as $line) {

			if(fwrite($output, $line) !== strlen($line)) {
				throw new \Exception('A split dump cannot be written.');
			}

		}

	}

	/**
	 * Le témoin d'un dump : le commit de l'installation qui l'a fait, et l'heure de son instantané. La restauration
	 * remet le code sur ce commit avant de charger le dump, pour que le code lise le schéma qu'il a écrit.
	 *
	 * @param array $head Ce que rend `HeadLib::get()`
	 */
	public static function getManifest(array $head, string $dumpedAt): array {

		return [
			'head' => $head['head'],
			'upstream' => $head['upstream'],
			'dumpedAt' => $dumpedAt,
		];

	}

	/**
	 * Hors production, le témoin s'imprime au lieu de s'écrire, comme les dumps qu'il accompagne.
	 */
	private static function putManifest(string $file, array $manifest): array {

		if(LIME_ENV !== ENV_PROD) {
			echo 'manifest > '.$file."\n";
			return [];
		}

		try {
			self::writeManifest($file, $manifest);
		} catch(\Exception $e) {
			return ['Le témoin '.$file.' n\'a pas pu être écrit ('.$e->getMessage().').'];
		}

		return [];

	}

	/**
	 * Écrit sous un nom temporaire puis renommé, comme les archives : une archive faite pendant l'écriture emporterait
	 * sinon un témoin tronqué. Le fichier temporaire d'un essai raté est retiré avant, pour naitre au mode du masque.
	 */
	public static function writeManifest(string $file, array $manifest): void {

		if(file_exists($file.'.tmp') or is_link($file.'.tmp')) {
			unlink($file.'.tmp');
		}

		$mask = umask(0077);

		try {

			if(file_put_contents($file.'.tmp', json_encode($manifest, JSON_THROW_ON_ERROR)) === FALSE or rename($file.'.tmp', $file) === FALSE) {
				throw new \Exception('The backup manifest '.$file.' cannot be written.');
			}

		} finally {
			umask($mask);
		}

	}

	public static function backupStorage(): array {

		[$serverUser, $serverHostname, $serverDirectory] = self::getHostData();

		self::exec(self::getStorageCommand(\Clock::date(), $serverUser, $serverHostname, $serverDirectory), $code);

		if($code !== 0) {
			return ['L\'envoi de l\'archive du stockage au serveur de sauvegarde a échoué (tar ou ssh, code '.$code.').'];
		}

		return [];

	}

	/**
	 * L'archive du stockage ne passe pas par le disque du serveur, où elle demanderait autant de place
	 * libre que le stockage entier : tar la compresse directement vers le serveur de sauvegarde. Elle
	 * y arrive sous un nom temporaire, renommé seulement quand tar et l'envoi ont réussi, pour qu'une
	 * archive tronquée ne porte jamais le nom d'une sauvegarde. Le code 1 de tar dit qu'un fichier a
	 * changé pendant sa lecture, ce qu'un stockage en service produit chaque nuit, et ne fait pas
	 * échouer la sauvegarde. PIPESTATUS, qui rend le code de chaque côté du tube, est propre à bash.
	 */
	public static function getStorageCommand(string $day, string $serverUser, string $serverHostname, string $serverDirectory): string {

		$server = escapeshellarg($serverUser.'@'.$serverHostname);
		$archive = $serverDirectory.self::STORAGE_FOLDER.'/'.$day.'.tar.gz';

		$script = 'tar czf - '.self::LOCAL_BACKUP_DIR.self::LOCAL_STORAGE_DIR.' | ssh '.$server.' '.escapeshellarg('cat > '.$archive.'.tmp').'; '.
			'tar=${PIPESTATUS[0]} send=${PIPESTATUS[1]}; '.
			'if [ $tar -gt 1 ]; then exit $tar; fi; '.
			'if [ $send -ne 0 ]; then exit $send; fi; '.
			'ssh '.$server.' '.escapeshellarg('mv '.$archive.'.tmp '.$archive);

		return 'bash -c '.escapeshellarg($script);

	}

	/**
	 * Les archives d'une nuit se contrôlent la nuit suivante, chacune sous son nom définitif : celle
	 * des structures part de company/cron/backup, qui finit après ce cron, et le contrôle de
	 * l'espace disque, qui additionne les dossiers, ne voit pas qu'un seul d'entre eux manque.
	 */
	public static function checkPreviousBackups(): void {

		[$serverUser, $serverHostname, $serverDirectory] = self::getHostData();

		$day = date('Y-m-d', \Clock::shift('-1 day'));

		$command = 'ssh '.$serverUser.'@'.$serverHostname.' "cd '.$serverDirectory.' && ls -1d '.implode(' ', self::getExpectedBackups($day)).'"';

		$lines = self::exec($command);

		if(LIME_ENV !== ENV_PROD) {
			return;
		}

		$message = self::getMissingBackupsMessage($day, $lines);

		if($message !== NULL) {
			\communication\TeamChannelLib::send($message, [], \communication\TeamChannelLib::SECURITY);
		}

	}

	/**
	 * Relatives au dossier du serveur de sauvegarde, que `checkPreviousBackups()` traverse avant de les lister.
	 */
	public static function getExpectedBackups(string $day): array {

		return [
			self::DATABASE_FOLDER.'/'.$day.'.tar.gz',
			self::DATABASE_FOLDER.'/'.$day.'-structure.tar.gz',
			self::STORAGE_FOLDER.'/'.$day.'.tar.gz',
		];

	}

	/**
	 * `$lines` est ce que ls rend des archives attendues : celles qu'il ne trouve pas n'y sont pas, et
	 * un serveur muet n'en rend aucune.
	 */
	public static function getMissingBackupsMessage(string $day, array $lines): ?string {

		$missing = array_values(array_diff(self::getExpectedBackups($day), $lines));

		if($missing === []) {
			return NULL;
		}

		return '💾 Le serveur de sauvegarde ne porte pas, sous leur nom définitif, ces sauvegardes du '.$day.' : '.implode(', ', $missing).'.';

	}

	public static function getDecorCommand(array $bases): string {

		if($bases === []) {
			return '';
		}

		$archive = self::LOCAL_BACKUP_DIR.self::LOCAL_DECOR_BACKUP_FILE;

		$files = '';

		foreach($bases as $base) {
			$files .= ' '.escapeshellarg($base.'.sql');
		}

		// Écrite sous un autre nom puis renommée : un scp lancé pendant la compression prendrait sinon une archive tronquée.
		return 'tar czf '.$archive.'.tmp -C '.self::LOCAL_BACKUP_DIR.self::LOCAL_STRUCTURES_DUMP_DIR.'backup/'.$files.' && mv '.$archive.'.tmp '.$archive;

	}

	public static function cleanDatabase(): void {

		self::doClean(self::DATABASE_FOLDER);

	}

	public static function cleanStorage(): void {

		// Du jour à J-3 seulement (décidé le 2026-11-24 pour J-4, ramené à J-3 le 2026-12-16) : une archive du storage pèse 27 Go et le serveur de sauvegarde ne tenait plus la nuit
		self::doClean(self::STORAGE_FOLDER, duration: 3);

	}

	/**
	 * L'espace libre du serveur de sauvegarde, en Kio, ou NULL s'il ne répond pas. Se prend avant la
	 * sauvegarde de la nuit, pour que `checkDiskSpace()` en déduise ce que la nuit a consommé.
	 */
	public static function getFreeSpace(): ?int {

		[$serverUser, $serverHostname, $serverDirectory] = self::getHostData();

		return self::getAvailableSpace(self::exec('ssh '.$serverUser.'@'.$serverHostname.' "df -Pk '.$serverDirectory.'"'));

	}

	/**
	 * Ce que le serveur de sauvegarde peut encore recevoir, en jours. Discord sous
	 * DISK_SPACE_ALERT_IN_DAYS, et quand le serveur ne répond pas au contrôle, ce qui dit qu'il n'a
	 * probablement pas reçu la sauvegarde.
	 */
	public static function checkDiskSpace(?int $freeBefore = NULL): void {

		[$serverUser, $serverHostname, $serverDirectory] = self::getHostData();

		$day = \Clock::date();

		$command = 'ssh '.$serverUser.'@'.$serverHostname.' "df -Pk '.$serverDirectory.' ; du -sk '.$serverDirectory.self::DATABASE_FOLDER.'/'.$day.'* '.$serverDirectory.self::STORAGE_FOLDER.'/'.$day.'*"';

		$lines = self::exec($command);

		if(LIME_ENV !== ENV_PROD) {
			return;
		}

		$message = self::getDiskSpaceMessage($lines, $freeBefore);

		if($message !== NULL) {
			\communication\TeamChannelLib::send($message, [], \communication\TeamChannelLib::SECURITY);
		}

	}

	/**
	 * `$freeBefore` est l'espace libre d'avant la sauvegarde : sans lui, ce que la nuit a consommé
	 * est inconnu, et seule la place de la nuit suivante se contrôle.
	 */
	public static function getDiskSpaceMessage(array $lines, ?int $freeBefore = NULL): ?string {

		$free = self::getAvailableSpace($lines);

		if($free === NULL) {
			return '💾 Le serveur de sauvegarde n\'a pas répondu au contrôle de l\'espace disque.';
		}

		$written = self::getWrittenSpace($lines);

		if($written === 0) {
			return '💾 Aucune sauvegarde du jour sur le serveur de sauvegarde ('.self::formatSpace($free).' libres).';
		}

		// Le cron envoie la sauvegarde de la nuit avant que le nettoyage ne libère la plus ancienne :
		// une journée entière doit donc tenir sur le disque en plus de ce qu'il porte déjà.
		if($free < $written) {
			return '💾 La sauvegarde de la prochaine nuit ne tiendra pas sur le serveur de sauvegarde ('.self::formatSpace($free).' libres, '.self::formatSpace($written).' écrits chaque nuit).';
		}

		if($freeBefore === NULL) {
			return NULL;
		}

		$growth = $freeBefore - $free;

		if($growth <= 0) {
			return NULL;
		}

		$days = self::getRemainingDays($free - $written, $growth);

		if($days >= self::DISK_SPACE_ALERT_IN_DAYS) {
			return NULL;
		}

		if($days === 0) {
			$remaining = 'moins d\'un jour';
		} else if($days === 1) {
			$remaining = '1 jour';
		} else {
			$remaining = $days.' jours';
		}

		return '💾 Il reste '.$remaining.' d\'espace disque sur le serveur de sauvegarde ('.self::formatSpace($free).' libres, dont '.self::formatSpace($written).' à garder pour la sauvegarde de chaque nuit, et '.self::formatSpace($growth).' consommés cette nuit).';

	}

	/**
	 * Les jours que l'espace disponible laisse à cette croissance. Ce qu'une nuit consomme n'est pas
	 * ce qu'elle écrit : le nettoyage de la même nuit libère la sauvegarde qui sort de la fenêtre, et
	 * ce qui reste est la seule croissance des données.
	 */
	public static function getRemainingDays(int $available, int $growth): int {

		return intdiv($available, $growth);

	}

	/**
	 * La colonne Available de df -Pk, en Kio, ou NULL si aucune ligne ne la porte
	 */
	public static function getAvailableSpace(array $lines): ?int {

		foreach($lines as $line) {

			if(preg_match('~^\S+\s+\d+\s+\d+\s+(\d+)\s+\d+%~', $line, $matches)) {
				return (int)$matches[1];
			}

		}

		return NULL;

	}

	public static function getWrittenSpace(array $lines): int {

		$written = 0;

		foreach($lines as $line) {

			if(preg_match('~^(\d+)\s+/~', $line, $matches)) {
				$written += (int)$matches[1];
			}

		}

		return $written;

	}

	public static function formatSpace(int $kilobytes): string {

		return number_format($kilobytes / 1024 / 1024, 1, ',', ' ').' Go';

	}

	/**
	 * Le compte, l'hôte et le dossier du serveur de sauvegarde.
	 */
	private static function getHostData(): array {

		$serverUser = MainSetting::$backupServer['user'];
		$serverHostname = MainSetting::$backupServer['hostname'];

		if(strlen($serverUser) === 0 or strlen($serverHostname) === 0) {
			throw new \Exception('backupServer must be configured.');
		}

		return [$serverUser, $serverHostname, self::getServerDirectory()];

	}

	/**
	 * Le défaut vaut pour un secret qui assigne le tableau entier sans dossier (`MainSetting::$backupServer`).
	 */
	public static function getServerDirectory(): string {

		return self::checkServerDirectory(MainSetting::$backupServer['directory'] ?? self::SERVER_BACKUP_DIR);

	}

	/**
	 * Le dossier entre tel quel dans les commandes envoyées au serveur, où l'enveloppe qui les reçoit le compare
	 * à ses motifs : il n'est fait que de noms sans espace, sans point et sans caractère de shell, et finit par
	 * une barre, que les commandes ne rajoutent pas.
	 */
	public static function checkServerDirectory(string $directory): string {

		if(preg_match('#\A/(?:[a-z0-9_-]+/)+\z#', $directory) !== 1) {
			throw new \Exception('backupServer directory must be an absolute path made of [a-z0-9/_-] and ending with /.');
		}

		return $directory;

	}

	/**
	 * En dev, la commande s'imprime au lieu de partir vers le serveur de sauvegarde, et compte pour
	 * réussie : une sauvegarde de dev qui n'envoie rien n'a pas échoué.
	 */
	private static function exec(string $command, ?int &$code = NULL): mixed {

		// Avant toute lecture de l'environnement : une instance coupée n'a pas de serveur de sauvegarde à joindre,
		// et une commande qui s'imprimerait passerait pour une sauvegarde faite.
		if(MainSetting::isCutOff()) {
			throw new \Exception('The instance is cut off, nothing is sent to the backup server');
		}

		if(LIME_ENV === ENV_PROD) {

			// Une archive porte ce que portent les dumps : elle nait fermée aux autres comptes, comme eux.
			$mask = umask(0077);
			exec($command, $result, $code);
			umask($mask);

			return $result;

		} else {

			echo $command."\n";
			$code = 0;
			return [];

		}

	}

	/**
	 * La politique de confidentialité promet qu'une donnée supprimée disparaît des sauvegardes au
	 * plus tard quinze jours après sa suppression : aucune sauvegarde ne se garde donc plus
	 * longtemps que la fenêtre, et le 1er ni le 15 du mois n'y font exception.
	 */
	public static function isKept(string $file, string $today, int $duration = self::DURATION_BACKUP_IN_DAYS): bool {

		$fileDate = substr($file, 0, 10);

		$days = (int)(\util\DateLib::interval($today, $fileDate) / 60 / 60 / 24);

		return ($days <= $duration);

	}

	private static function doClean(string $name, int $duration = self::DURATION_BACKUP_IN_DAYS): void {

		[$serverUser, $serverHostname, $serverDirectory] = self::getHostData();

		$folder = $serverDirectory.$name;

		$today = \Clock::date();

		$command = 'ssh '.$serverUser.'@'.$serverHostname.' "ls '.$folder.'"';

		$files = self::exec($command);

		foreach($files as $file) {

			if(self::isKept($file, $today, $duration)) {
				continue;
			}

			$command = 'ssh '.$serverUser.'@'.$serverHostname.' "rm '.$folder.'/'.$file.'"';
			self::exec($command);

		}

	}

}
?>
