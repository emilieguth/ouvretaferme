<?php
namespace structure;

/**
 * La publication nocturne de la démonstration vers le serveur qui la sert, à la suite de `DemoLib::rebuild()`.
 *
 * La production dépose sur un compte du serveur de la démo quatre fichiers aux noms fixes : le dump de chacune des
 * deux bases de démonstration, l'archive des images que ces bases désignent, et un témoin qui porte le commit
 * de la production et l'empreinte de chaque fichier. Le serveur de la démo les importe de son côté, quand le
 * témoin change : la production ne lui commande rien d'autre que d'écrire ces quatre fichiers.
 *
 * Les empreintes passent par le même canal que les fichiers : elles disent un envoi coupé, pas son origine.
 *
 * Hors production, rien n'est écrit ni envoyé : chaque commande s'imprime et compte pour réussie, comme les
 * dumps et les envois de `main\BackupLib`.
 */
class DemoExportLib {

	const LOCAL_DIRECTORY = '/var/www/demo-export/';

	const IMAGES_FILE = 'images.tar.gz';
	const MANIFEST_FILE = 'manifest.json';

	const MANIFEST_VERSION = 1;

	// ssh ne s'arrête pas seul sur une liaison qui ne débite plus : sans borne, un envoi mort tiendrait la nuit
	// sans fin. Le délai, en secondes, n'a qu'à séparer un envoi lent d'un envoi mort, d'où sa largeur.
	const SEND_TIMEOUT = 1800;

	/**
	 * Les seuls types d'images qui partent (décidé le 2026-11-14), avec la classe et la propriété qui portent
	 * leur hash. Une liste positive : un type neuf ne part pas tant qu'il n'y entre pas, et `DemoImageSentinel`
	 * demande de le ranger ici ou parmi les écartés.
	 */
	const IMAGE_TYPES = [
		'plant-vignette' => ['class' => \plant\Plant::class, 'property' => 'vignette'],
		'product-vignette' => ['class' => \product\Product::class, 'property' => 'vignette'],
		'tool-vignette' => ['class' => \work\Tool::class, 'property' => 'vignette'],
		'structure-banner' => ['class' => Structure::class, 'property' => 'banner'],
	];

	/**
	 * Publie la démonstration que `rebuild()` vient de recopier, et rend ce qui a échoué, une phrase par étape.
	 * Une étape en échec arrête la publication : le serveur de la démo garde alors la nuit précédente, entière.
	 *
	 * @param array $head Le commit de l'installation, lu par `main\HeadLib::get()` avant la recopie
	 */
	public static function export(array $head): array {

		$server = self::getServer();

		if($server === NULL) {
			echo "Demo publication is not configured (StructureSetting::\$demoServer), nothing is published\n";
			return [];
		}

		// Le serveur de la démo se place sur le commit de l'installation, qu'il tire de l'amont : il ne peut
		// atteindre qu'un commit que l'amont contient. La tête n'est pas exigée, une production arrêtée sur un
		// palier publie ce qu'elle porte.
		$failure = self::findUncontained($head);

		if($failure !== NULL) {
			return [$failure];
		}

		$isProduction = (LIME_ENV === ENV_PROD);

		// Les dumps et l'archive portent des données de la copie : ils naissent fermés aux autres comptes.
		$mask = umask(0077);

		try {

			if($isProduction and is_dir(self::LOCAL_DIRECTORY) === FALSE) {
				mkdir(self::LOCAL_DIRECTORY, 0700);
			}

			$failures = self::dumpBases();

			if($failures !== []) {
				return $failures;
			}

			$failures = self::archiveImages(self::getImagePaths(self::getImageValues()));

			if($failures !== []) {
				return $failures;
			}

			if($isProduction) {

				$failures = self::publishManifest($head['head'], self::getBasesTables());

				if($failures !== []) {
					return $failures;
				}

			} else {
				echo 'manifest > '.self::LOCAL_DIRECTORY.self::MANIFEST_FILE."\n";
			}

		} finally {
			umask($mask);
		}

		foreach(self::getRemoteCommands() as ['command' => $command, 'file' => $file]) {

			$code = self::send($server, $command, $file);

			if($code !== 0) {
				return ['L\'envoi de la démonstration à son serveur a échoué (ssh, code '.$code.', commande « '.$command.' »).'];
			}

		}

		return [];

	}

	/**
	 * Le commit de l'installation est-il celui de l'amont, ou l'un de ses ancêtres. git le dit par son code de
	 * retour, et tout autre code que zéro, commit inconnu ou dépôt illisible compris, vaut un refus.
	 *
	 * @param array $head Ce que rend `main\HeadLib::get()`
	 */
	public static function isContained(array $head, string $directory = LIME_DIRECTORY): bool {
		return (self::findUncontained($head, $directory) === NULL);
	}

	/**
	 * Ce qui empêche de publier ce commit, en une phrase, ou NULL. Le code 1 de git dit un commit que l'amont
	 * ne contient pas ; tout autre code dit qu'il n'a pas pu répondre, dépôt illisible ou commit inconnu de lui.
	 */
	public static function findUncontained(array $head, string $directory = LIME_DIRECTORY): ?string {

		['head' => $commit, 'upstream' => $upstream] = $head;

		if($commit === NULL or $upstream === NULL) {
			return 'La démonstration n\'est pas publiée, le commit de l\'installation ou celui de l\'amont ne se lit pas dans le dépôt.';
		}

		if($commit === $upstream) {
			return NULL;
		}

		$code = self::launch(self::getContainedCommand($commit, $upstream, $directory));

		if($code === 0) {
			return NULL;
		}

		if($code === 1) {
			return 'La démonstration n\'est pas publiée, le commit de l\'installation n\'est pas contenu dans l\'amont.';
		}

		return 'La démonstration n\'est pas publiée, git n\'a pas su dire si le commit de l\'installation est contenu dans l\'amont (code '.$code.').';

	}

	/**
	 * La question posée à git, sans shell. Le dépôt est nommé sûr pour cette seule commande : le compte qui joue
	 * la nuit n'est pas forcément celui qui possède le dépôt, et git refuserait alors de le lire.
	 *
	 * @return list<string>
	 */
	public static function getContainedCommand(string $commit, string $upstream, string $directory): array {

		if(preg_match('/^[0-9a-f]{40}$/', $commit) !== 1 or preg_match('/^[0-9a-f]{40}$/', $upstream) !== 1) {
			throw new \Exception('A commit is named by its forty hexadecimal characters.');
		}

		return ['git', '-c', 'safe.directory='.$directory, '-C', $directory, 'merge-base', '--is-ancestor', $commit, $upstream];

	}

	/**
	 * Le compte de dépôt, ou NULL quand rien n'est posé. Un réglage posé à moitié lève : il dit une installation
	 * qui devrait publier et ne le peut pas. Le compte et l'hôte se bornent à une forme, parce qu'une valeur qui
	 * commence par un tiret serait lue par ssh comme une option.
	 *
	 * @return ?array{user: string, hostname: string, identity: string}
	 */
	public static function getServer(): ?array {

		// Un secret qui ne pose qu'une partie des clés remplace le tableau entier : les absentes valent non posées.
		['user' => $user, 'hostname' => $hostname, 'identity' => $identity] = StructureSetting::$demoServer + ['user' => NULL, 'hostname' => NULL, 'identity' => NULL];

		if($user === NULL and $hostname === NULL and $identity === NULL) {
			return NULL;
		}

		if(is_string($user) === FALSE or preg_match('/^[a-z_][a-z0-9_-]{0,31}$/', $user) !== 1) {
			throw new \Exception('demoServer must name a user account.');
		}

		if(is_string($hostname) === FALSE or preg_match('/^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?$/', $hostname) !== 1) {
			throw new \Exception('demoServer must name a host.');
		}

		if(is_string($identity) === FALSE or str_starts_with($identity, '/') === FALSE or is_file($identity) === FALSE or is_readable($identity) === FALSE) {
			throw new \Exception('demoServer must name a readable identity file.');
		}

		return ['user' => $user, 'hostname' => $hostname, 'identity' => $identity];

	}

	/**
	 * Les noms des fichiers de dump, dans l'ordre des bases.
	 *
	 * @return array<string, string> Le nom du fichier compressé, par base
	 */
	public static function getDumpFiles(): array {

		$files = [];

		foreach([DemoLib::DATABASE, DemoLib::DATABASE_STRUCTURE_1] as $base) {
			$files[$base] = $base.'.sql.gz';
		}

		return $files;

	}

	/**
	 * Les trois fichiers de données, dans l'ordre de leur envoi. Le témoin, qui les décrit, part après eux.
	 *
	 * @return list<string>
	 */
	public static function getDataFiles(): array {
		return [...array_values(self::getDumpFiles()), self::IMAGES_FILE];
	}

	/**
	 * Ce que le compte de dépôt reçoit, dans l'ordre, chaque commande avec le fichier local qu'elle lit sur son
	 * entrée. Ces chaînes sont le contrat avec le serveur de la démo, qui n'en accepte aucune autre : son compte
	 * les compare caractère pour caractère, sans les évaluer. Les noms sont relatifs au dossier du compte.
	 *
	 * Le témoin est retiré d'abord et posé en dernier : tant qu'il manque, le serveur de la démo n'importe rien,
	 * et il ne décrit jamais des fichiers à moitié remplacés. Chaque fichier arrive sous un nom temporaire.
	 *
	 * @return list<array{command: string, file: ?string}>
	 */
	public static function getRemoteCommands(): array {

		$commands = [
			['command' => 'rm -f '.self::MANIFEST_FILE, 'file' => NULL],
		];

		foreach([...self::getDataFiles(), self::MANIFEST_FILE] as $file) {
			$commands[] = ['command' => 'cat > '.$file.'.tmp', 'file' => self::LOCAL_DIRECTORY.$file];
			$commands[] = ['command' => 'mv '.$file.'.tmp '.$file, 'file' => NULL];
		}

		return $commands;

	}

	/**
	 * La commande d'un envoi, en tableau : aucun shell ne la relit sur la production. ssh ne lit aucun fichier
	 * de configuration, ne présente que la clé du dépôt, n'attend aucune saisie, refuse un hôte dont l'empreinte
	 * n'est pas déjà connue, n'en apprend aucune autre de lui et ne prête pas son agent. `timeout` borne l'envoi entier.
	 *
	 * @return list<string>
	 */
	public static function getSendCommand(array $server, string $command): array {

		$ssh = [
			'ssh', '-F', 'none', '-T',
			'-i', $server['identity'],
			'-o', 'IdentitiesOnly=yes',
			'-o', 'BatchMode=yes',
			'-o', 'StrictHostKeyChecking=yes',
			'-o', 'UpdateHostKeys=no',
			'-o', 'ForwardAgent=no',
			'-o', 'ConnectTimeout=20',
			'-o', 'ServerAliveInterval=30',
			$server['user'].'@'.$server['hostname'],
			$command,
		];

		return ['timeout', '--kill-after=10', (string)self::SEND_TIMEOUT, ...$ssh];

	}

	/**
	 * Le témoin de la nuit.
	 *
	 * @param array<string, array{sha256: string, size: int}> $files L'empreinte et le poids de chaque fichier de données, par nom
	 * @param array<string, int> $bases Le nombre de tables de chaque base
	 */
	public static function getManifest(string $builtAt, string $commit, array $files, array $bases): array {

		$manifestFiles = [];

		foreach(self::getDataFiles() as $name) {
			$manifestFiles[] = ['name' => $name, 'sha256' => $files[$name]['sha256'], 'size' => $files[$name]['size']];
		}

		return [
			'version' => self::MANIFEST_VERSION,
			'builtAt' => $builtAt,
			'commit' => $commit,
			'files' => $manifestFiles,
			'bases' => $bases,
		];

	}

	/**
	 * Les chemins des images qui partent, relatifs à la racine du stockage : l'original, ses réglages de prise de
	 * vue et chacun de ses formats. Une valeur ne compose un chemin que si elle a la forme d'un hash d'image :
	 * vingt caractères dont le dernier dit png, jpg ou gif, suivis ou non de la couleur et de la version. Tout
	 * le reste est écarté sans bruit, un PDF ou un binaire comme une valeur que la base aurait reçue d'ailleurs.
	 *
	 * @param array<string, list<?string>> $values Les valeurs lues en base, par type
	 * @return list<string>
	 */
	public static function getImagePaths(array $values): array {

		$paths = [];

		foreach($values as $type => $typeValues) {

			if(array_key_exists($type, self::IMAGE_TYPES) === FALSE) {
				continue;
			}

			$formats = [];

			foreach(\media\MediaSetting::$types[$type]['imageFormat'] as $format) {
				$formats[] = is_int($format) ? (string)$format : implode('x', $format);
			}

			foreach($typeValues as $value) {

				if(is_string($value) === FALSE or preg_match('/^([A-Za-z0-9]{19}[pjg])(#[A-Za-z0-9]{9})?$/', $value, $matches) !== 1) {
					continue;
				}

				$basename = $matches[1].'.'.\media\MediaUi::getExtension($matches[1]);

				$paths[$type.'/'.$basename] = TRUE;
				$paths[$type.'/'.$basename.'.txt'] = TRUE;

				foreach($formats as $format) {
					$paths[$type.'/'.$format.'/'.$basename] = TRUE;
				}

			}

		}

		return array_keys($paths);

	}

	/**
	 * Les valeurs des propriétés d'image, lues dans les deux bases de démonstration et jamais ailleurs : une
	 * requête par type et par base, sans jointure. Les bases se posent ici, sans rien supposer de ce que
	 * `rebuild()` laisse au processus, et chaque lecture vérifie d'abord la base qu'elle va lire : une liste
	 * tirée d'une base de la production désignerait les images de ses structures.
	 *
	 * @return array<string, list<?string>>
	 */
	public static function getImageValues(): array {

		DemoLib::activate();

		$values = array_fill_keys(array_keys(self::IMAGE_TYPES), []);

		foreach(self::IMAGE_TYPES as $type => ['class' => $class, 'property' => $property]) {

			if(in_array($class::model()->getPackage(), StructureSetting::getPackages(), TRUE) === FALSE) {
				$values[$type] = self::readImageValues($class::model(), $property, DemoLib::DATABASE);
			}

		}

		$eStructure = new Structure(['id' => Structure::DEMO]);

		// connectDatabase() ne fait rien pour une structure déjà ouverte, quelle que soit la base ouverte pour elle.
		Structure::resetConnected();
		StructureLib::connectDatabase($eStructure, migrate: FALSE, isDemo: TRUE);

		foreach(self::IMAGE_TYPES as $type => ['class' => $class, 'property' => $property]) {

			if(in_array($class::model()->getPackage(), StructureSetting::getPackages(), TRUE)) {

				$values[$type] = [
					...$values[$type],
					...self::readImageValues($class::model(), $property, StructureSetting::getDatabaseName($eStructure, isDemo: TRUE)),
				];

			}

		}

		return $values;

	}

	private static function readImageValues(\ModuleModel $mElement, string $property, string $base): array {

		if($mElement->getDatabase() !== $base) {
			throw new \Exception('Demo images are read from '.$base.', never from '.$mElement->getDatabase());
		}

		return $mElement
			->select($property)
			->where($property, '!=', NULL)
			->getColumn($property);

	}

	private static function dumpBases(): array {

		foreach(self::getDumpFiles() as $base => $file) {

			$dump = self::LOCAL_DIRECTORY.$base.'.sql';

			$code = \main\BackupLib::dumpNightly($base, $dump);

			if($code !== 0) {
				return ['Le dump de '.$base.' a échoué (mysqldump, code '.$code.').'];
			}

			// gzip remplace le dump par sa version compressée, et celle de la veille avec.
			$code = self::run(['gzip', '-f', $dump]);

			if($code !== 0) {
				return ['La compression du dump de '.$base.' a échoué (gzip, code '.$code.').'];
			}

		}

		return [];

	}

	/**
	 * tar reçoit la liste sur son entrée, les chemins séparés par un octet nul et sans les interpréter : un nom
	 * qui commencerait par un tiret ne devient pas une option, et un dossier n'emmène pas son contenu.
	 *
	 * @return list<string>
	 */
	public static function getArchiveCommand(string $archive, string $root): array {
		return ['tar', 'czf', $archive, '-C', $root, '--null', '--verbatim-files-from', '--no-recursion', '--files-from=-'];
	}

	/**
	 * Seuls les fichiers ordinaires présents sur le disque entrent dans l'archive, un format n'existant pas pour
	 * toutes les images. Limite connue : pour la même raison, un stockage qui n'a perdu qu'une partie de ses
	 * fichiers ne se distingue pas d'un stockage complet, et la démo se publie avec les images qui restent. Seul
	 * un stockage dont aucune image annoncée n'est lisible arrête la publication. Le code 1 de tar dit qu'un
	 * fichier a changé pendant sa lecture, ce qu'un stockage en service peut produire.
	 */
	private static function archiveImages(array $paths): array {

		$root = \media\MediaSetting::$basePath;

		$files = array_values(array_filter($paths, fn(string $path) => (is_file($root.'/'.$path) and is_link($root.'/'.$path) === FALSE)));

		// Des images en base et aucune sur le disque : le stockage n'est pas là, et une archive vide effacerait
		// les images de la démo sans que rien ne le dise.
		if($paths !== [] and $files === []) {
			return ['Aucune image de la démonstration n\'est lisible sur le stockage.'];
		}

		$archive = self::LOCAL_DIRECTORY.self::IMAGES_FILE;

		$code = self::run(self::getArchiveCommand($archive.'.tmp', $root), implode("\0", $files));

		if($code > 1) {
			return ['L\'archive des images de la démonstration a échoué (tar, code '.$code.').'];
		}

		if(LIME_ENV === ENV_PROD and rename($archive.'.tmp', $archive) === FALSE) {
			return ['L\'archive des images de la démonstration n\'a pas pu prendre la place de la précédente.'];
		}

		return [];

	}

	/**
	 * Écrit le témoin de la nuit, et rend ce qui l'en a empêché. Un témoin faux, ou celui de la veille resté en
	 * place, partirait avec les fichiers de la nuit : tout échec d'empreinte, d'encodage ou d'écriture arrête la
	 * publication avant l'envoi.
	 */
	private static function publishManifest(string $commit, array $tables, string $directory = self::LOCAL_DIRECTORY): array {

		try {
			self::writeManifest(self::getManifest(\Clock::datetime(), $commit, self::getFilesFingerprint($directory), $tables), $directory);
		} catch(\Exception $e) {
			return ['Le témoin de la démonstration n\'a pas pu être écrit ('.$e->getMessage().').'];
		}

		return [];

	}

	/**
	 * L'empreinte et la taille de chaque fichier publié. Un fichier absent ou illisible lève, ce qu'un test
	 * éprouve ; un `hash_file()` ou un `filesize()` qui échoue sur un fichier lisible lève aussi, sans test.
	 */
	private static function getFilesFingerprint(string $directory = self::LOCAL_DIRECTORY): array {

		$files = [];

		foreach(self::getDataFiles() as $name) {

			$file = $directory.$name;

			if(is_file($file) === FALSE or is_readable($file) === FALSE) {
				throw new \Exception('The demo file '.$name.' cannot be read, no manifest is written.');
			}

			$fingerprint = hash_file('sha256', $file);
			$size = filesize($file);

			if($fingerprint === FALSE or $size === FALSE) {
				throw new \Exception('The demo file '.$name.' cannot be fingerprinted, no manifest is written.');
			}

			$files[$name] = [
				'sha256' => $fingerprint,
				'size' => $size,
			];

		}

		return $files;

	}

	private static function getBasesTables(): array {

		$pdo = Structure::model()->pdo();

		$bases = [];

		foreach(array_keys(self::getDumpFiles()) as $base) {
			$bases[$base] = count($pdo->select('SHOW TABLES FROM '.$pdo->api->field($base))->fetchAll(\PDO::FETCH_NUM));
		}

		return $bases;

	}

	/**
	 * Le témoin gardé ici est aussi celui que la veille du matin compare à ce que le serveur de la démo dit
	 * avoir importé (`DemoWatchLib::readManifest()`). Un dossier où l'on ne peut pas écrire lève, ce qu'un test
	 * éprouve ; une écriture ou un renommage qui échoue dans un dossier inscriptible lève aussi, sans test.
	 */
	private static function writeManifest(array $manifest, string $directory = self::LOCAL_DIRECTORY): void {

		$file = $directory.self::MANIFEST_FILE;

		if(is_writable($directory) === FALSE) {
			throw new \Exception('The demo directory cannot be written, no manifest is written.');
		}

		if(file_put_contents($file.'.tmp', json_encode($manifest, JSON_THROW_ON_ERROR)) === FALSE or rename($file.'.tmp', $file) === FALSE) {
			throw new \Exception('The demo manifest cannot be written.');
		}

	}

	/**
	 * Une commande qui ne joint que la machine, en tableau, ce qu'elle lit sur son entrée en argument.
	 */
	private static function run(array $command, string $input = ''): int {

		if(LIME_ENV !== ENV_PROD) {
			echo implode(' ', $command)."\n";
			return 0;
		}

		return self::launch($command, $input);

	}

	/**
	 * Lance la commande dans tout environnement : seules celles qui ne font que lire l'appellent sans `run()`.
	 */
	private static function launch(array $command, string $input = ''): int {

		$process = proc_open(
			$command,
			[0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
			$pipes,
			NULL,
			['PATH' => getenv('PATH')]
		);

		if($process === FALSE) {
			return 127;
		}

		fwrite($pipes[0], $input);
		fclose($pipes[0]);

		return proc_close($process);

	}

	/**
	 * Seul le code de retour est repris : rien de ce que répond le serveur de la démo n'entre dans ce processus.
	 */
	private static function send(array $server, string $command, ?string $file): int {

		// Avant toute lecture de l'environnement : une instance coupée n'a pas de serveur de démo à joindre, et
		// une commande qui s'imprimerait passerait pour une publication faite.
		if(\main\MainSetting::isCutOff()) {
			throw new \Exception('The instance is cut off, nothing is sent to the demo server');
		}

		$arguments = self::getSendCommand($server, $command);

		if(LIME_ENV !== ENV_PROD) {
			echo implode(' ', $arguments).($file === NULL ? '' : ' < '.$file)."\n";
			return 0;
		}

		$process = proc_open(
			$arguments,
			[0 => ['file', $file ?? '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
			$pipes,
			NULL,
			['PATH' => getenv('PATH')]
		);

		if($process === FALSE) {
			return 127;
		}

		return proc_close($process);

	}

}
?>
