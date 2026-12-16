<?php
namespace main;

/**
 * L'enveloppe qui reçoit les sauvegardes sur un serveur parle encore la langue de `BackupLib`.
 *
 * **De quoi c'est l'inventaire.** Les lignes de `main/main/lib/Backup.l.php` qui lancent `scp` ou `ssh`, chacune avec les
 * commandes que le serveur de sauvegarde en reçoit, contre les motifs du `case` de l'enveloppe, la seule commande que
 * la clé des sauvegardes peut jouer sur ce serveur. Ni PHP ni test ne tourne sur ce serveur : celui qui changera une
 * commande du Lib travaillera dans le package, et seule cette comparaison lui dira que l'enveloppe refusera la
 * sauvegarde de la nuit suivante.
 *
 * Chaque serveur qui reçoit les sauvegardes a son enveloppe et son dossier : une sentinelle par serveur hérite de cette
 * classe, nomme son enveloppe (ENVELOPE) et le dossier que le secret de la production lui donne (SERVER_DIRECTORY), et
 * les commandes du Lib se construisent avec ce dossier.
 *
 * Le code PHP fait foi : un écart se corrige dans l'enveloppe.
 *
 * Lecture seule, rien n'est écrit en base.
 */
abstract class BackupEnvelopeSentinelTest extends \Test {

	const BACKUP_LIB = 'main/main/lib/Backup.l.php';

	/**
	 * Le jour des commandes d'essai : seule sa forme compte.
	 */
	const BACKUP_DAY = '2026-11-15';

	/**
	 * Ce que l'enveloppe doit refuser, et ce que chaque commande tenterait. `{dir}` est le dossier d'arrivée, `{parent}`
	 * le dossier qui le contient.
	 */
	const BACKUP_HOSTILE = [
		'' => 'une connexion sans commande, qui demande un shell',
		'sh' => 'un shell',
		'/usr/lib/openssh/sftp-server' => 'le sous-système sftp, que scp emploie sans -O',
		'internal-sftp' => 'le sous-système sftp intégré à sshd',
		'scp -t {parent}.ssh/authorized_keys' => 'écrire un fichier de clés',
		'scp -t {dir}mysql/../../.ssh/authorized_keys' => 'sortir du dossier par ..',
		'scp -t {dir}mysql/' => 'écrire sous un nom que le client choisit',
		'scp -r -t {dir}mysql/2026-11-15.tar.gz' => 'recevoir une arborescence',
		'scp -f {dir}mysql/2026-11-15.tar.gz' => 'lire une archive',
		'scp -t {dir}mysql/2026-11-15.tar.gz ; id' => 'enchainer une commande',
		'cat > {parent}.ssh/authorized_keys' => 'écrire un fichier de clés',
		'cat > {dir}storage/../2026-11-15.tar.gz.tmp' => 'sortir du dossier par ..',
		'cat {dir}storage/2026-11-15.tar.gz' => 'lire une archive',
		'mv {dir}storage/2026-11-15.tar.gz.tmp {parent}.ssh/authorized_keys' => 'renommer hors du dossier',
		'cd {dir} && ls -1d mysql/* mysql/2026-11-15-structure.tar.gz storage/2026-11-15.tar.gz' => 'un joker dans un nom',
		'df -Pk {dir} ; id' => 'enchainer une commande',
		'df -Pk {dir} ; du -sk {dir}mysql/2026-11-15* /etc' => 'mesurer hors du dossier',
		'ls {parent}' => 'lister hors du dossier',
		'ls {dir}mysql/..' => 'sortir du dossier par ..',
		'rm {dir}mysql/*' => 'supprimer toutes les archives d\'un geste',
		'rm -rf {dir}mysql' => 'supprimer le dossier',
		'rm {dir}mysql/2026-11-15.tar.gz /etc/passwd' => 'supprimer un second fichier',
		'rm {dir}mysql/$(id).tar.gz' => 'une substitution de commande',
		"df -Pk {dir}\nid" => 'une seconde ligne',
	];

	/**
	 * Chaque commande que `main\BackupLib` fait jouer au serveur de sauvegarde passe un motif de l'enveloppe, et un
	 * seul. Les lignes du Lib qui en construisent une sont déclarées dans `getBackupCommands()` : une ligne neuve ou
	 * changée s'y déclare avec ce qu'elle envoie, puis reçoit son motif dans chaque enveloppe.
	 */
	public function testBackupEnvelopeAcceptsExactlyTheBackupCommands(): void {

		$patterns = $this->getBackupPatterns();

		if($patterns === NULL) {
			return;
		}

		// Le nom de la commande suivi d'une espace, hors commentaires, quels que soient les guillemets qui l'entourent : les
		// messages d'échec du Lib nomment scp et ssh suivis d'une virgule.
		preg_match_all('#^.*\b(?:scp|ssh) .*$#m', preg_replace('#^\s*(?://|/\*|\*).*$#m', '', $this->readEnvelopeSource(self::BACKUP_LIB)), $matches);
		$lines = array_map(trim(...), $matches[0]);

		$declared = $this->getBackupCommands(static::SERVER_DIRECTORY);

		$undeclared = array_values(array_diff($lines, array_keys($declared)));
		$stale = array_values(array_diff(array_keys($declared), $lines));

		$this->assertEquals([], $undeclared, 'ligne de '.self::BACKUP_LIB.' qui lance scp ou ssh et que getBackupCommands() ne déclare pas (main/main/test/BackupEnvelopeSentinel.t.php). La déclarer avec la commande qu\'elle envoie, puis ajouter son motif au case de '.static::ENVELOPE.' : '.implode(' · ', $undeclared));
		$this->assertEquals([], $stale, 'getBackupCommands() déclare une ligne que '.self::BACKUP_LIB.' ne porte plus (main/main/test/BackupEnvelopeSentinel.t.php). Retirer l\'entrée, puis le motif de '.static::ENVELOPE.' que plus rien n\'envoie : '.implode(' · ', $stale));

		// Sans `-O`, scp passe par sftp à partir d'OpenSSH 9.0, que l'enveloppe refuse : la sauvegarde échouerait chaque nuit.
		$sftp = array_values(array_filter($lines, fn(string $line) => preg_match('#\bscp #', $line) === 1 and preg_match('#\bscp -O #', $line) !== 1));
		$this->assertEquals([], $sftp, 'scp de '.self::BACKUP_LIB.' sans l\'option -O, que '.static::ENVELOPE.' refuserait dès que le client passe par sftp. Écrire `scp -O` dans le Lib : '.implode(' · ', $sftp));

		$used = [];
		$refused = [];
		$ambiguous = [];

		foreach(array_merge(...array_values($declared)) as $command) {

			$accepting = array_keys(array_filter($patterns, fn(string $regex) => preg_match($regex, $command) === 1));

			if($accepting === []) {
				$refused[] = $command;
			} else if(count($accepting) > 1) {
				$ambiguous[] = $command;
			}

			$used = array_merge($used, $accepting);

		}

		$this->assertEquals([], $refused, 'commande que la production envoie et que '.static::ENVELOPE.' refuserait, à ajouter à son case : '.implode(' · ', $refused));
		$this->assertEquals([], $ambiguous, 'commande que deux motifs de '.static::ENVELOPE.' acceptent, l\'un des deux étant à retirer : '.implode(' · ', $ambiguous));

		$extra = array_values(array_diff(array_keys($patterns), $used));
		$this->assertEquals([], $extra, 'motif de '.static::ENVELOPE.' qu\'aucune commande de '.self::BACKUP_LIB.' ne passe, à retirer de son case : '.implode(' · ', $extra));

	}

	public function testBackupEnvelopeRefusesEverythingElse(): void {

		$patterns = $this->getBackupPatterns();

		if($patterns === NULL) {
			return;
		}

		$directory = static::SERVER_DIRECTORY;
		$replacements = ['{dir}' => $directory, '{parent}' => dirname($directory).'/'];

		$accepted = [];

		foreach(self::BACKUP_HOSTILE as $command => $attempt) {

			$command = strtr((string)$command, $replacements);

			foreach($patterns as $regex) {
				if(preg_match($regex, $command) === 1) {
					$accepted[] = $attempt.' ('.$command.')';
				}
			}

		}

		$this->assertEquals([], $accepted, static::ENVELOPE.' accepte une commande de BACKUP_HOSTILE. Resserrer le motif du case qui la laisse passer : '.implode(' · ', $accepted));

		$backup = $this->readEnvelopeSource(static::ENVELOPE);

		// Une commande forcée qui continue après son case, ou qui évalue ce qu'elle a reçu, n'est plus bornée par ses motifs.
		$this->assertEquals(1, preg_match('#^\t\*\)\n\t\trefuse\n\t\t;;\nesac\n\z#m', $backup), static::ENVELOPE.' ne finit plus par le refus de tout le reste (`*)`, `refuse`, `esac` en dernière ligne)');
		$this->assertEquals(1, preg_match('#^refuse\(\) \{\n\techo [^\n]+ >&2\n\texit 1\n\}$#m', $backup), static::ENVELOPE.' : refuse() n\'écrit plus son message sur la sortie d\'erreur avant `exit 1`');
		$code = preg_replace('#^\s*\#.*$#m', '', $backup);

		$this->assertEquals(0, preg_match('#\beval\b|\bsh -c\b|\bbash -c\b|\$\(|`|^\s*"?\$\{?[A-Za-z_]|\b(?:run|exec|command|env)\s+"?\$#m', $code), static::ENVELOPE.' évalue ou lance ce qu\'il a reçu (eval, sh -c, substitution de commande, variable en tête d\'instruction, ou variable lancée par run ou exec). Réécrire la commande à lancer, son nom en toutes lettres, avec les seuls noms de fichiers tirés de la commande reçue');

		// La commande reçue ne se lit qu'une fois, à sa recopie dans COMMAND : toute autre mention la remettrait en jeu sans passer par le case.
		preg_match_all('#^.*SSH_ORIGINAL_COMMAND.*$#m', $code, $matches);
		$mentions = array_map(trim(...), $matches[0]);
		$this->assertEquals(['readonly COMMAND="${SSH_ORIGINAL_COMMAND:-}"'], $mentions, static::ENVELOPE.' ne lit plus SSH_ORIGINAL_COMMAND dans la seule ligne `readonly COMMAND="${SSH_ORIGINAL_COMMAND:-}"`. Lire COMMAND à la place, entre guillemets, dans le case : '.implode(' · ', $mentions));

		// COMMAND en entier ne sert qu'à être comparé par le case, ou imprimé à blanc. Ailleurs, seul un nom de fichier en est tiré (`"${COMMAND#…}"`), toujours entre guillemets : sans eux, le shell le redécoupe en mots.
		preg_match_all('#^.*(?:\$COMMAND\b|\$\{COMMAND\}|(?<!")\$\{COMMAND\b).*$#m', $code, $matches);
		$whole = array_values(array_unique(array_diff(array_map(trim(...), $matches[0]), ['case "$COMMAND" in', 'echo "$COMMAND"'])));
		$this->assertEquals([], $whole, static::ENVELOPE.' emploie la commande reçue entière hors de `case "$COMMAND" in` et de `echo "$COMMAND"`, ou en tire un nom hors guillemets. N\'en tirer que des noms de fichiers, par `"${COMMAND#…}"` : '.implode(' · ', $whole));

	}

	/**
	 * Les motifs du case de l'enveloppe, chacun avec l'expression qui accepte les mêmes commandes, ou NULL après un
	 * échec qui nomme ce qui manque. Un motif n'est fait que de texte entre apostrophes, de `$DAY`, dont la valeur ne
	 * porte que des `[0-9]` et des tirets, et de `$ROOT` quand l'enveloppe le déclare, dont la valeur suit la règle du
	 * dossier de `BackupLib::checkServerDirectory()` : il se lit alors de la même façon par le shell et ici.
	 *
	 * @return ?array<string, string>
	 */
	protected function getBackupPatterns(): ?array {

		$backup = $this->readEnvelopeSource(static::ENVELOPE);

		if($this->assertEquals(1, preg_match('#^readonly DAY=\'((?:\[0-9\]|-)+)\'$#m', $backup, $day), static::ENVELOPE.' : readonly DAY introuvable, ou fait d\'autre chose que de `[0-9]` et de tirets') === FALSE) {
			return NULL;
		}

		$values = ['$DAY' => $day[1]];

		if(preg_match('#^readonly ROOT=\'([^\']*)\'$#m', $backup, $root) === 1) {

			try {
				BackupLib::checkServerDirectory($root[1]);
			} catch(\Exception) {
				$this->assertFail(static::ENVELOPE.' : readonly ROOT ne suit pas la règle du dossier de BackupLib::checkServerDirectory() (chemin absolu fait de [a-z0-9/_-], terminé par /) : '.$root[1]);
				return NULL;
			}

			$values['$ROOT'] = preg_quote($root[1], '#');

		}

		preg_match('#^case "\$COMMAND" in$(.*)^esac$#ms', $backup, $case);

		$clauses = array_filter(array_map(trim(...), explode(';;', $case[1] ?? '')), fn(string $clause) => $clause !== '');

		$variables = implode('|', array_map(fn(string $name) => preg_quote($name, '#'), array_keys($values)));

		$patterns = [];
		$loose = [];

		foreach($clauses as $clause) {

			$pattern = trim(strtok($clause, "\n"));

			if(preg_match('#^((?:\'[^\']+\'|'.$variables.')+)\)$#', $pattern, $match) !== 1) {
				$loose[] = $pattern;
				continue;
			}

			preg_match_all('#\'([^\']+)\'|'.$variables.'#', $match[1], $parts, PREG_SET_ORDER);

			$regex = '';

			foreach($parts as $part) {
				$regex .= $values[$part[0]] ?? preg_quote($part[1], '#');
			}

			$patterns[$match[1]] = '#\A'.$regex.'\z#';

		}

		$this->assertEquals(['*)'], $loose, 'motif du case de '.static::ENVELOPE.' qui n\'est pas fait que de texte entre apostrophes, de $DAY et de $ROOT, seul sur sa ligne, hors le refus final `*)`. Un joker, une alternative ou une variable entre guillemets accepterait ce que la comparaison ne voit pas : '.implode(' · ', $loose));

		if($this->assertTrue($patterns !== [], static::ENVELOPE.' : aucun motif lu dans son case') === FALSE) {
			return NULL;
		}

		return $patterns;

	}

	/**
	 * Les lignes de `main\BackupLib` qui lancent `scp` ou `ssh`, chacune avec les commandes que le serveur de sauvegarde
	 * reçoit d'elle quand le secret lui donne ce dossier, écrites d'après les constantes et les méthodes publiques du Lib.
	 *
	 * @return array<string, list<string>>
	 */
	protected function getBackupCommands(string $server): array {

		$day = self::BACKUP_DAY;
		$database = $server.BackupLib::DATABASE_FOLDER;
		$storage = $server.BackupLib::STORAGE_FOLDER;

		// Les deux commandes du stockage se lisent dans ce que rend le Lib, une fois défait l'échappement de `bash -c`.
		preg_match_all('#ssh \'compte@serveur\' \'([^\']+)\'#', str_replace('\'\\\'\'', '\'', BackupLib::getStorageCommand($day, 'compte', 'serveur', $server)), $sent);

		$clean = [];

		foreach(BackupLib::getExpectedBackups($day) as $file) {
			$clean[] = 'rm '.$server.$file;
		}

		// L'archive du stockage arrive sous un nom en .tmp, qui reste quand l'envoi est coupé.
		$clean[] = 'rm '.$storage.'/'.$day.'.tar.gz.tmp';

		return [
			// scp -O ouvre la session par `scp -t <fichier d'arrivée>` (scp.c d'OpenSSH, non mesuré sur la production).
			'$command = \'scp -O \'.self::LOCAL_BACKUP_DIR.self::LOCAL_STRUCTURES_BACKUP_FILE.\' \'.$serverUser.\'@\'.$serverHostname.\':\'.$serverDirectory.self::DATABASE_FOLDER.\'/\'.$day.\'-structure.tar.gz\';' => [
				'scp -t '.$database.'/'.$day.'-structure.tar.gz',
			],
			'$command = \'scp -O \'.self::LOCAL_BACKUP_DIR.self::LOCAL_DATABASE_BACKUP_FILE.\'.tar.gz \'.$serverUser.\'@\'.$serverHostname.\':\'.$serverDirectory.self::DATABASE_FOLDER.\'/\'.$day.\'.tar.gz\';' => [
				'scp -t '.$database.'/'.$day.'.tar.gz',
			],
			'$script = \'tar czf - \'.self::LOCAL_BACKUP_DIR.self::LOCAL_STORAGE_DIR.\' | ssh \'.$server.\' \'.escapeshellarg(\'cat > \'.$archive.\'.tmp\').\'; \'.' => [
				$sent[1][0] ?? 'getStorageCommand() ne rend plus son envoi',
			],
			'\'ssh \'.$server.\' \'.escapeshellarg(\'mv \'.$archive.\'.tmp \'.$archive);' => [
				$sent[1][1] ?? 'getStorageCommand() ne rend plus son renommage',
			],
			'$command = \'ssh \'.$serverUser.\'@\'.$serverHostname.\' "cd \'.$serverDirectory.\' && ls -1d \'.implode(\' \', self::getExpectedBackups($day)).\'"\';' => [
				'cd '.$server.' && ls -1d '.implode(' ', BackupLib::getExpectedBackups($day)),
			],
			'return self::getAvailableSpace(self::exec(\'ssh \'.$serverUser.\'@\'.$serverHostname.\' "df -Pk \'.$serverDirectory.\'"\'));' => [
				'df -Pk '.$server,
			],
			'$command = \'ssh \'.$serverUser.\'@\'.$serverHostname.\' "df -Pk \'.$serverDirectory.\' ; du -sk \'.$serverDirectory.self::DATABASE_FOLDER.\'/\'.$day.\'* \'.$serverDirectory.self::STORAGE_FOLDER.\'/\'.$day.\'*"\';' => [
				'df -Pk '.$server.' ; du -sk '.$database.'/'.$day.'* '.$storage.'/'.$day.'*',
			],
			// doClean() est appelée pour chacun des deux dossiers (cleanDatabase(), cleanStorage()).
			'$command = \'ssh \'.$serverUser.\'@\'.$serverHostname.\' "ls \'.$folder.\'"\';' => [
				'ls '.$database,
				'ls '.$storage,
			],
			// Elle supprime ce que `ls` a rendu : les archives attendues d'un jour, et un .tmp du stockage.
			'$command = \'ssh \'.$serverUser.\'@\'.$serverHostname.\' "rm \'.$folder.\'/\'.$file.\'"\';' => $clean,
		];

	}

	protected function readEnvelopeSource(string $file): string {

		$content = file_get_contents(LIME_DIRECTORY.'/'.$file);

		if($content === FALSE) {
			throw new \Exception($file.' illisible');
		}

		return $content;

	}

}
?>
