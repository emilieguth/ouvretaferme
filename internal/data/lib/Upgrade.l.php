<?php
namespace data;

/**
 * Un script de migration de la base commune, et la suite qui les joue tous : `data/upgrade` met
 * n'importe quel dump au niveau du code, en jouant dans l'ordre de leur nom les scripts qu'il n'a pas
 * encore reçus, puis les `doNN` des bases `structure_<id>` (`MigrateLib`).
 *
 * Un script est un fichier `<date>-<slug>.php` de `migration/`, ou du `migration/` du package qu'il
 * touche quand ce package est fermé à la publication, et il rend une classe anonyme :
 *
 *   return new class extends \data\UpgradeLib {
 *     public function check(): bool { return \data\SchemaLib::hasColumn(…); }
 *     public function run(): void { \data\SchemaLib::exec('ALTER TABLE …'); }
 *   };
 *
 * Chaque script lit la base pour dire s'il a été joué, si bien qu'un dump pris n'importe quand, ou joué
 * à la main, se met au niveau sans qu'on sache d'où il part. `check()` ne fait que lire, puisque `dry=1`
 * l'appelle pour dire ce qui reste à jouer sans rien écrire. La table du serveur (`\migration\HistoryLib`)
 * garde ce que `play()` a joué ou trouvé joué, sous l'étape 0 : `getStates()` la lit pour ne plus relire
 * un script constaté de longue date, et `play()` ne la lit jamais pour décider d'un jeu.
 *
 * Les trois constantes qu'un script peut redéclarer s'écrivent en valeur littérale dans la classe du
 * fichier : Mycelium les lit dans le source sans exécuter le PHP d'OTF (`UpgradeDeclarationLib`).
 */
abstract class UpgradeLib {

	const STATE_DONE = 'jouee';
	const STATE_TO_PLAY = 'a_jouer';
	const STATE_UNREADABLE = 'illisible';
	const STATE_UNREAD = 'non_lu';
	const STATE_BELOW_FLOOR = 'sous_plancher';

	// Les codes de sortie de `data/upgrade` arrêté sur un script en attente, et sur un échec.
	const EXIT_WAITING = 2;
	const EXIT_FAILED = 1;

	// Sous le délai de quinze secondes du client de lecture (`.claude/serveur/lire.py`).
	const STATES_SECONDS = 8;

	const STATES_SETTLED_DAYS = 30;

	/**
	 * Ce que le script détruit sans retour, en une phrase, ou NULL. En production et sur la démo, il ne se
	 * joue que nommé par `accept=<nom>` : celui qui lance doit avoir lu ce qui se perd.
	 */
	const IRREVERSIBLE = NULL;

	/**
	 * `AAAA-MM-JJ HH:MM`, l'heure avant laquelle le script ne se joue pas, ou NULL. La suite s'arrête
	 * sur lui : les suivants peuvent compter sur ce qu'il installe.
	 */
	const NOT_BEFORE = NULL;

	/**
	 * Les serveurs où le script se joue, dans les mots de la clé « Serveurs » du format à étapes, séparés par
	 * une virgule et une espace (`'production, démo'`), ou NULL pour tous. Ailleurs, la suite le passe sans
	 * le jouer ni s'y arrêter, et son état ne se rend pas. Seul un script qui ne touche pas au schéma peut
	 * se borner (`MigrationUpgradeSentinel`) : le code tiré lit partout les mêmes tables.
	 */
	const SERVERS = NULL;

	// La dev joue tout script, borné ou non : c'est là qu'il s'écrit, se relit et s'éprouve avant de partir.
	const SERVER_ALL = 'dev';

	// L'accord d'un irréversible n'y est pas demandé (décidé le 2026-11-20) : ses données se purgent, on n'y perd rien qu'on ne retrouve.
	const SERVER_UNGUARDED = 'bac à sable';

	/** TRUE quand la base porte déjà ce que le script installe. */
	abstract public function check(): bool;

	/** Installe, et lève une exception à l'échec. Peut s'interrompre : le rappel le reprend. */
	abstract public function run(): void;

	public function getIrreversible(): ?string {
		return static::IRREVERSIBLE;
	}

	public function getNotBefore(): ?string {
		return static::NOT_BEFORE;
	}

	/**
	 * @return ?string[]
	 */
	public function getServers(): ?array {
		return self::readServers(static::SERVERS);
	}

	/**
	 * La valeur de `SERVERS` en liste, ou NULL pour tous les serveurs. Les mots sont ceux du format à étapes
	 * qui désignent une installation (`MigrationFormatLib::ENVIRONMENTS`), donc sans le poste, où
	 * `data/upgrade` ne tourne pas. La sentinelle lit par ici la constante prise dans le source.
	 *
	 * @return ?string[]
	 */
	public static function readServers(?string $value): ?array {

		if($value === NULL) {
			return NULL;
		}

		$servers = explode(', ', $value);

		if(
			array_diff($servers, array_keys(MigrationFormatLib::ENVIRONMENTS)) !== [] or
			count(array_unique($servers)) !== count($servers)
		) {
			throw new \Exception('SERVERS must name servers among '.implode(', ', array_keys(MigrationFormatLib::ENVIRONMENTS)).', separated by a comma and a space');
		}

		return $servers;

	}

	/**
	 * Vrai quand le script se joue sur ce serveur, nommé comme `MigrationPlayLib::getServer()` le nomme. Une
	 * installation que le format ne connait pas ne joue que les scripts sans `SERVERS`.
	 */
	public function isHere(?string $server): bool {

		$servers = $this->getServers();

		return ($servers === NULL or $server === self::SERVER_ALL or in_array($server, $servers, TRUE));

	}

	/**
	 * La base commune de cette installation. La base de démonstration qu'une installation porte à côté n'en
	 * fait pas partie : `structure/cron/demo` la refait chaque nuit depuis les modules du code, donc un script
	 * n'a rien à y poser, et la lire l'arrêterait sur une base que le code d'avant a construite. L'installation
	 * de la démo, elle, a la démonstration pour base commune (`DemoLib::activate()`), et la reçoit ici.
	 *
	 * Un tableau, pour que les scripts qui parcourent la base commune s'écrivent tous de la même façon.
	 *
	 * @return string[]
	 */
	protected function getBases(): array {
		return [\user\User::model()->getDatabase()];
	}

	/**
	 * `migration/`, puis le `migration/` de chaque package installé qui en porte un. Le premier porte
	 * aussi le journal des `.md`. Un package retiré de l'installation emporte ses scripts avec lui : la
	 * copie publique ne lit pas ceux du code fermé, qui n'y sont pas.
	 *
	 * @return string[]
	 */
	public static function getDirectories(): array {

		$directories = [LIME_DIRECTORY.'/migration'];

		foreach(array_keys(\Package::getList()) as $package) {

			$directory = \Package::getPath($package).'/migration';

			if(is_dir($directory)) {
				$directories[] = $directory;
			}

		}

		return $directories;

	}

	/**
	 * Les scripts de tous les dossiers, rangés ensemble par nom, donc par date puis par slug, quel que soit
	 * leur dossier. Un dossier absent ne rend rien : une installation peut ne porter aucun script.
	 *
	 * @param string[] $directories
	 * @return array<string, UpgradeLib>
	 */
	public static function getScripts(array $directories): array {

		$scripts = [];

		foreach(self::getFiles($directories) as $name => $file) {

			$script = require $file;

			if(($script instanceof UpgradeLib) === FALSE) {
				throw new \Exception(basename($file).' must return an instance of \data\UpgradeLib');
			}

			$scripts[$name] = $script;

		}

		return $scripts;

	}

	/**
	 * Ce que la porte des agents lit de la production et ce que `data/upgrade:status format=json` imprime :
	 * ce que les modules de la base commune déclarent et que la base n'a pas, puis l'état des scripts. Le
	 * schéma se lit d'abord : sa requête est bornée, alors qu'un `check()` lent mange le temps des scripts.
	 *
	 * @param string[] $directories
	 * @return array{schemaMissing: string[], scripts: array<string, string>}
	 */
	public static function getMigrations(array $directories, int $seconds = self::STATES_SECONDS, string $environment = LIME_ENV): array {

		$schemaMissing = SchemaLib::getMissing(SchemaLib::getCommonModels());

		return [
			'schemaMissing' => $schemaMissing,
			'scripts' => self::getStates($directories, $seconds, $environment),
		];

	}

	/**
	 * L'état de chaque script que la production peut encore attendre, par nom, sans en jouer aucun. Une lecture
	 * à distance s'en sert à la place de `play()` : un script qu'on ne peut pas charger ou dont `check()` lève se
	 * rend `illisible`, sans le texte de l'exception, qui peut porter une requête et ses valeurs, et les suivants
	 * se lisent quand même.
	 *
	 * Un script que ce serveur a constaté joué ou déjà joué depuis plus de STATES_SETTLED_DAYS
	 * (`\migration\HistoryLib::getScriptsPlayed()`) ne se lit plus, sans quoi le coût de chaque appel croîtrait
	 * avec l'historique de `migration/`. Un script daté d'avant `\migration\HistoryLib::SINCE` s'écarte aussi
	 * par sa marque `En production le` du même âge, que la porte du push posait sur le commit du déploiement
	 * sans lire la base. Les deux restent lus jusque-là : c'est cette lecture qui voit un script qui a échoué
	 * depuis. Une déclaration ne compte jamais, et les lignes d'un autre serveur, qu'une copie de la
	 * production emporte, non plus. `play()` les lit tous, lui, puisqu'il met au niveau un dump pris
	 * n'importe quand.
	 *
	 * `$seconds` ne se contrôle qu'entre deux scripts, PHP ne pouvant pas interrompre un `check()` en cours :
	 * ceux qui restent une fois le temps écoulé se rendent `non_lu`, jamais `jouee`. La lecture part du plus
	 * récent, pour que ce soient les plus anciens qui restent `non_lu`, et non ceux qu'une mise en production
	 * attend. Le témoin du plancher, rangé avant tout script, passe pourtant devant, et se lit à chaque appel
	 * quel que soit son âge : les autres états ne valent rien sur une base sous le plancher, et c'est lui que
	 * l'une ou l'autre borne laisserait sans réponse.
	 *
	 * Un script que `SERVERS` borne à d'autres serveurs ne se rend pas, sous aucun état : il n'est pas attendu
	 * ici, et qui lit les états n'en connait pas d'autre que ceux d'un script à jouer ou joué. Cela se lit dans
	 * le source, avant la borne de temps, pour qu'il ne sorte pas non plus `non_lu`.
	 *
	 * @param string[] $directories
	 * @return array<string, string>
	 */
	public static function getStates(array $directories, int $seconds = self::STATES_SECONDS, string $environment = LIME_ENV): array {

		$deadline = hrtime(TRUE) + $seconds * 1000000000;
		$server = MigrationPlayLib::getServer($environment);

		$journal = $directories[0];
		$settled = \migration\HistoryLib::getScriptsPlayed($server, self::getSettledBefore().' 00:00:00');

		$files = array_reverse(self::getFiles($directories), TRUE);

		// Les `check()` relisent les mêmes tables : chacune se lit une fois sur toute la boucle, et l'appel suivant
		// relit la base.
		$states = SchemaLib::read(function() use($files, $settled, $journal, $server, $deadline): array {

			$states = [];

			$floors = array_filter($files, self::isFloor(...));

			foreach($floors + $files as $name => $file) {

				$isSettled = (array_key_exists($name, $floors) === FALSE and (array_key_exists($name, $settled) or self::isSettled($name, $journal.'/'.$name.'.md')));

				if($isSettled or self::isElsewhere($file, $server)) {
					continue;
				}

				if(hrtime(TRUE) >= $deadline) {
					$states[$name] = self::STATE_UNREAD;
					continue;
				}

				try {

					$script = require $file;

					// Une valeur de `SERVERS` hors du vocabulaire lève ici : le script se rend illisible, pas joué partout.
					$script->getServers();

					if($script->check()) {
						$states[$name] = self::STATE_DONE;
					} else {
						$states[$name] = ($script instanceof UpgradeFloorLib) ? self::STATE_BELOW_FLOOR : self::STATE_TO_PLAY;
					}

				} catch(\Throwable) {
					$states[$name] = self::STATE_UNREADABLE;
				}

			}

			return $states;

		});

		ksort($states, SORT_STRING);

		return $states;

	}

	/**
	 * Lu dans le source, sans le charger : `getStates()` veut savoir où il range le script avant la borne de
	 * temps, et un fichier qui ne se charge pas doit y rester `illisible`.
	 */
	private static function isFloor(string $file): bool {

		return preg_match('/^<\?php\s+return new class extends \\\\data\\\\UpgradeFloorLib\b/', file_get_contents($file)) === 1;

	}

	/**
	 * Vrai quand le source du script le borne à d'autres serveurs que celui-ci. Une déclaration qui ne se lit
	 * pas ne l'écarte pas : le script passe à la lecture, qui le rend `illisible`.
	 */
	private static function isElsewhere(string $file, ?string $server): bool {
		return (self::getElsewhere($file, $server) !== NULL);
	}

	/**
	 * Les serveurs auxquels le source du script le borne quand celui-ci n'en est pas, NULL quand il se joue
	 * ici ou que sa déclaration ne se lit pas. Lu dans le source, sans charger le script.
	 *
	 * @return ?string[]
	 */
	public static function getElsewhere(string $file, ?string $server): ?array {

		try {
			$servers = self::readServers(UpgradeDeclarationLib::read(file_get_contents($file))['SERVERS']);
		} catch(\Exception) {
			return NULL;
		}

		return ($servers !== NULL and $server !== self::SERVER_ALL and in_array($server, $servers, TRUE) === FALSE) ? $servers : NULL;

	}

	// La marque ne se lit que sur un fichier d'avant la table : après, elle ne dit plus rien que le serveur ait vu.
	private static function isSettled(string $name, string $documentation): bool {

		if(
			$name >= \migration\HistoryLib::SINCE or
			is_file($documentation) === FALSE or
			preg_match('/^(?:\*\*)?En production le (\d{4}-\d{2}-\d{2})/m', file_get_contents($documentation), $match) !== 1
		) {
			return FALSE;
		}

		return $match[1] < self::getSettledBefore();

	}

	private static function getSettledBefore(): string {
		return date('Y-m-d', strtotime(\Clock::date().' - '.self::STATES_SETTLED_DAYS.' days'));
	}

	/**
	 * Les fichiers de tous les dossiers par nom, rangés ensemble : mis bout à bout, les scripts d'un package
	 * passeraient après ceux de `migration/` écrits plus tard. Un nom présent dans deux dossiers lève avant
	 * tout `require`, sans quoi l'un se jouerait sous le nom de l'autre.
	 *
	 * @param string[] $directories
	 * @return array<string, string>
	 */
	private static function getFiles(array $directories): array {

		$files = [];

		foreach($directories as $directory) {

			foreach(glob($directory.'/*.php') as $file) {

				$name = basename($file, '.php');

				if(array_key_exists($name, $files)) {
					throw new \Exception($name.' is in two migration directories');
				}

				$files[$name] = $file;

			}

		}

		ksort($files, SORT_STRING);

		return $files;

	}

	/**
	 * Les scripts de la suite qui attendent une étape que la dernière mise en production a retenue : ceux dont la
	 * ligne `Avant :` ou `Après :` de leur `.md` nomme le fichier de l'étape, ou, de proche en proche, un script qui
	 * l'attend déjà, par la règle que l'exécutant applique aussi (`MigrationFormatLib::getAwaiting()`). Chacun avec le fichier
	 * retenu dont il dépend. Vide sans étape retenue.
	 *
	 * @param array<string, UpgradeLib> $scripts
	 * @param list<string> $retained les fichiers des étapes retenues
	 * @return array<string, string>
	 */
	public static function getAwaiting(array $scripts, array $retained, string $directory = LIME_DIRECTORY): array {

		return MigrationFormatLib::getAwaiting($retained, array_keys($scripts), function(string $name) use($directory): ?string {
			$file = $directory.'/migration/'.$name.'.md';
			return is_file($file) ? MigrationFormatLib::getOrderLines(file_get_contents($file)) : NULL;
		});

	}

	/**
	 * Écarte de la suite ces scripts. Le témoin du plancher ne s'écarte pas.
	 *
	 * @param array<string, UpgradeLib> $scripts
	 * @param list<string> $names
	 * @return array<string, UpgradeLib>
	 */
	public static function exclude(array $scripts, array $names): array {
		return array_filter($scripts, fn(UpgradeLib $script, string $name) => $script instanceof UpgradeFloorLib or in_array($name, $names, TRUE) === FALSE, ARRAY_FILTER_USE_BOTH);
	}

	/**
	 * Borne la suite au script `$name`, celui d'une migration qu'on joue seule, en gardant devant lui les
	 * témoins du plancher : chaque `.md` prescrit `only=`, et une base sous le plancher ne joue rien, pas
	 * même un script nommé.
	 *
	 * @param array<string, UpgradeLib> $scripts
	 * @return array<string, UpgradeLib>
	 */
	public static function restrict(array $scripts, string $name): array {

		if(array_key_exists($name, $scripts) === FALSE) {
			throw new \Exception('No migration script '.$name.'.php');
		}

		return array_filter($scripts, fn(UpgradeLib $script) => $script instanceof UpgradeFloorLib) + [$name => $scripts[$name]];

	}

	/**
	 * Joue ce qui rend `check()` à FALSE, dans l'ordre. Un script dont `check()` reste à FALSE après `run()`
	 * arrête la suite en levant : les suivants peuvent compter sur ce qu'il devait installer. Le témoin du
	 * plancher lève aussi à blanc : une base sous le plancher ne se met pas au niveau, elle se recharge.
	 *
	 * Deux scripts arrêtent la suite sans lever, à blanc comme en jeu : celui dont `NOT_BEFORE` n'est pas
	 * passé, et, quand `$guarded`, un irréversible que `$accept` ne nomme pas. Le nom de celui qui attend
	 * se rend dans `waiting`, et rien après lui ne se joue. L'accord n'est pas demandé sur le serveur
	 * `SERVER_UNGUARDED`, quel que soit `$guarded`.
	 *
	 * Un script que `SERVERS` borne à d'autres serveurs se passe, sans lire son `check()`, sans attendre son
	 * heure ni son accord : rien de lui ne vaut ici. Le serveur vient de `$environment`, par
	 * `MigrationPlayLib::getServer()`, sans comparer `LIME_ENV` : `EnvironmentBranchSentinel` inventorie l'appel
	 * du relais, pas les deux branches qui lisent ensuite le serveur. `UpgradeTest` les joue hors dev,
	 * `testServersBoundAScript()` pour le script passé en production, en démo et au bac à sable,
	 * `testIrreversibleIsNotAskedOnTheSandbox()` pour l'accord.
	 *
	 * Hors `dry`, un script joué s'inscrit `PLAYED` dans la table du serveur, sous l'empreinte git de son
	 * fichier, et un script trouvé déjà joué s'y inscrit `ALREADY_PLAYED`, hors dev : chaque rechargement d'une
	 * base de dev depuis une copie de la production en ferait réinscrire des centaines, chacun au prix de la
	 * lecture de son fichier pour l'empreinte. Le témoin du plancher ne s'inscrit pas : il dit l'état
	 * de la base, pas une migration jouée. La table ne décide d'aucun jeu, `check()` seul en décide.
	 *
	 * Une suite qui attend rend aussi `until`, la date qui la retient, ou NULL quand c'est un accord : la dernière
	 * ligne la lit là, sans relire l'heure, qui a pu passer depuis.
	 *
	 * @param array<string, UpgradeLib> $scripts
	 * @return array{played: string[], waiting: NULL}|array{played: string[], waiting: string, until: ?string}
	 */
	public static function play(array $scripts, bool $dry = FALSE, string $accept = '', bool $guarded = (LIME_ENV !== ENV_DEV), string $environment = LIME_ENV): array {

		$played = [];
		$server = MigrationPlayLib::getServer($environment);

		// Une lecture plutôt qu'une écriture par script : une passe entière trouve déjà joués tous les anciens.
		$recorded = $dry ? [] : \migration\HistoryLib::getScriptsPlayed($server);

		foreach($scripts as $name => $script) {

			if($script->isHere($server) === FALSE) {
				echo $name.' : AILLEURS, se joue sur '.implode(', ', $script->getServers())."\n";
				continue;
			}

			if($script->check()) {

				// Le témoin passe devant chaque script nommé par `only=` : au niveau, il ne dit rien, sauf
				// quand c'est lui qu'on interroge, sans quoi son propre `## Vérifier` ne rendrait aucune ligne.
				if($script instanceof UpgradeFloorLib === FALSE or count($scripts) === 1) {
					echo $name.' : DEJA JOUEE'."\n";
				}

				if(
					$dry === FALSE and
					$server !== 'dev' and
					$script instanceof UpgradeFloorLib === FALSE and
					array_key_exists($name, $recorded) === FALSE
				) {
					\migration\HistoryLib::writeConstat($server, $name, 0, \migration\History::ALREADY_PLAYED, self::getBlob($script));
				}

				continue;

			}

			if($script instanceof UpgradeFloorLib) {
				throw new \Exception($name.' : '.UpgradeFloorLib::MESSAGE);
			}

			if(
				$script->getNotBefore() !== NULL and
				\Clock::format('Y-m-d H:i') < $script->getNotBefore()
			) {
				echo $name.' : PAS AVANT '.$script->getNotBefore()."\n";
				return ['played' => $played, 'waiting' => $name, 'until' => $script->getNotBefore()];
			}

			if(
				$guarded and
				$server !== self::SERVER_UNGUARDED and
				$script->getIrreversible() !== NULL and
				$accept !== $name
			) {
				echo $name.' : IRREVERSIBLE, '.$script->getIrreversible()."\n".'Relancer avec accept='.$name.' pour le jouer.'."\n";
				return ['played' => $played, 'waiting' => $name, 'until' => NULL];
			}

			if($dry) {
				echo $name.' : A JOUER'.($script->getIrreversible() !== NULL ? ', irréversible' : '')."\n";
				$played[] = $name;
				continue;
			}

			echo $name.' : joue'."\n";
			$script->run();

			if($script->check() === FALSE) {
				throw new \Exception($name.' has run but check() still returns FALSE');
			}

			\migration\HistoryLib::writeConstat($server, $name, 0, \migration\History::PLAYED, self::getBlob($script));

			$played[] = $name;

		}

		return ['played' => $played, 'waiting' => NULL];

	}

	/**
	 * La dernière ligne de `data/upgrade` arrêté sur `$name`, avec la commande qui le rejoue : la même après la
	 * date `$until` qui le retient, sinon, sans date, avec son accord.
	 */
	public static function getWaitingEnd(string $name, ?string $until, string $command): string {

		if($until !== NULL) {
			return MigrationPlayLib::getEnd('EN ATTENTE', $name.' attend le '.$until, $command);
		}

		return MigrationPlayLib::getEnd('EN ATTENTE', 'l\'accord sur '.$name.', après lecture de ce qui sera perdu', $command.' accept='.$name);

	}

	/**
	 * La dernière ligne de `only=` sur un script qui attend une étape retenue : rien n'est joué, et l'exécutant de
	 * mise en production le joue quand `reprendre` a repris l'étape.
	 */
	public static function getAwaitingEnd(string $name, string $file, int $step): string {
		return MigrationPlayLib::getEnd('EN ATTENTE', $name.' attend l\'étape '.$step.' de '.$file.', que la mise en production a retenue', 'reprendre, depuis l\'exécutant de la mise en production');
	}

	/**
	 * L'empreinte git du fichier qui porte le script, celle que la table du serveur garde.
	 */
	private static function getBlob(UpgradeLib $script): string {
		return \migration\HistoryLib::getBlob(file_get_contents(new \ReflectionClass($script)->getFileName()));
	}

	/**
	 * Le sha de la tête du code installé, lu dans `.git` sans lancer git, ou NULL sur une installation
	 * qui n'en porte pas.
	 */
	public static function getHead(string $directory = LIME_DIRECTORY): ?string {

		$git = $directory.'/.git';

		if(is_file($git.'/HEAD') === FALSE) {
			return NULL;
		}

		$head = trim(file_get_contents($git.'/HEAD'));

		if(str_starts_with($head, 'ref: ') === FALSE) {
			return preg_match('/^[0-9a-f]{40}$/', $head) === 1 ? $head : NULL;
		}

		$reference = substr($head, strlen('ref: '));

		if(is_file($git.'/'.$reference)) {
			return trim(file_get_contents($git.'/'.$reference));
		}

		// Une ref rangée par `git gc` ne vit plus dans son fichier, mais dans `packed-refs`.
		if(
			is_file($git.'/packed-refs') and
			preg_match('/^([0-9a-f]{40}) '.preg_quote($reference, '/').'$/m', file_get_contents($git.'/packed-refs'), $match) === 1
		) {
			return $match[1];
		}

		return NULL;

	}

	/**
	 * Les bases de structure en retard sur `MigrateLib::VERSION`, qui ne se migrent qu'à leur connexion, et
	 * celles qu'une migration interrompue a laissées verrouillées (version impaire de cinq).
	 *
	 * @return array{late: int, locked: int}
	 */
	public static function countStructures(): array {

		return [
			'late' => \structure\Structure::model()
				->whereVersion('<', MigrateLib::VERSION * 10)
				->count(),
			'locked' => \structure\Structure::model()
				->where('version % 10 = 5')
				->count(),
		];

	}

}
?>
