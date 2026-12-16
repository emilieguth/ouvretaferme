<?php
namespace data;

/**
 * Ce que la route `data/migration` fait d'une étape lue par `MigrationFormatLib` : la montrer, lancer son
 * contrôle, la jouer. Tout ce qui dépend du serveur, de l'heure ou d'un processus est ici, pour que le
 * lecteur reste une fonction du texte.
 *
 * Le code d'un bloc `php` part dans un processus neuf, `lime.php -e <environnement> -r <code>`, passé en
 * tableau : aucun shell ne le relit, donc aucun de ses caractères n'a à être échappé. L'environnement
 * est toujours celui du serveur qui joue, jamais un mot du fichier.
 *
 * Un contrôle lancé par `check=1` tourne sous un compte MySQL qui n'a que `SELECT` (`readOnly()`, décidé
 * le 2026-11-18) : ce qu'il tenterait d'écrire dans MySQL depuis son processus est refusé, quelle que
 * soit la Lib qui l'écrit. Une transaction `READ ONLY` ne suffirait pas, elle laisse passer un
 * `CREATE TABLE`. La bascule ne couvre que les connexions MySQL de ce processus : un processus que le
 * contrôle lancerait repart sous le compte qui écrit, et Redis, les fichiers et le réseau restent
 * ouverts. Elle protège d'un contrôle mal écrit, pas d'un code qui chercherait à la défaire.
 *
 * Une étape `crontab` n'a ni bloc de contrôle ni commande : son contrôle se lit dans la crontab du compte,
 * et son jeu la réécrit par `CrontabLib`, des lignes posées ou retirées, rien d'autre.
 */
class MigrationPlayLib {

	use \Notifiable;

	const VERDICT_ELSEWHERE = 'AILLEURS';
	const VERDICT_NONE = 'SANS CONTROLE';
	const VERDICT_UNREADABLE = 'ILLISIBLE';

	// Le refus de `declare=1 constat=1` sur une étape dont aucun contrôle ne se rejoue seul (`attemptDeclaration()`)
	const REFUSAL_UNCONTROLLED = 'sans-controle';

	// Le refus de `declare=1` sur une étape dont ce processus ne relit pas le contrôle, que seul le bloc relit (`attemptDeclaration()`)
	const REFUSAL_ACCOUNT = 'compte';

	// Ce que dit `declare=1` quand le contrôle relu dément la déclaration que le serveur porte (`attemptDeclaration()`, `attemptDenial()`)
	const DENIAL_SAID = 'Le contrôle dément la déclaration que ce serveur portait de l\'étape, qui redevient due.';

	const STATE_PLAYED = 'jouee';
	const STATE_DONE = 'deja-jouee';
	const STATE_SKIPPED = 'sans-objet';
	const STATE_STOPPED = 'arret';
	const STATE_FAILED = 'echec';
	// Une lecture `Bloquant : non` qui n'a pas rendu sa clé « Attendu » : rien n'est écrit, et ce qui suit se joue quand même
	const STATE_GAP = 'ecart';

	// Comme `data/upgrade` : 2 pour un refus ou une attente, 1 pour un échec.
	const EXIT_REFUSED = 2;
	const EXIT_FAILED = 1;

	// La borne d'un contrôle (`control()`), et celle du bloc d'un secret joué seul, qui en lance deux (`play()`), en
	// secondes. L'exécutant de Mycelium arrête `check=1` et `declare=1` au bout de 120 s, hors `attended=1`
	// (CONTROL_TIMEOUT_TERMINAL) : la route, qui ne lance qu'un contrôle pour eux, répond avant, sauf au constat de
	// fin de déroulé et à la clôture quand il lui reste moins de 70 s.
	const CONTROL_TIMEOUT = 60;
	const BLOCK_TIMEOUT = 120;

	// La borne du contrôle d'une déclaration où quelqu'un attend devant l'écran et peut l'interrompre
	// (`attemptDeclaration()`, `attended=1`), que l'exécutant attend 60 s de plus. Un contrôle qui lit chaque base
	// comptable dépasse CONTROL_TIMEOUT : 0,47 s par base en dev le 2026-11-29, environ 400 s estimées en
	// production, et sans cette borne l'étape n'aurait d'autre issue que clore.
	const CONTROL_TIMEOUT_TERMINAL = 900;

	// Le code que rendent `run()` et `runBlock()` quand leur borne arrête le processus : aucun processus ne sort sur un code négatif
	const CODE_TIMEOUT = -1;

	// Les secondes entre le SIGTERM et le SIGKILL de `timeout`
	const TIMEOUT_KILL = 5;
	// Les codes de `timeout` à l'échéance : 124 quand SIGTERM a suffi, 137 (128 + SIGKILL) sinon
	const TIMEOUT_CODES = [124, 137];
	// Les secondes après le SIGKILL de `timeout` où `wait()` tue le groupe qui tient encore la sortie
	const TIMEOUT_WAIT = 5;

	const DIRECTORY = LIME_DIRECTORY.'/migration';

	// Le nom d'un fichier de `migration/`, sans son extension : ni point ni barre, donc aucun chemin.
	const NAME = '/^[0-9]{4}-[0-9]{2}-[0-9]{2}-[a-z0-9-]+$/D';
	const NAME_CORPUS = '/^[a-z0-9-]+$/D';

	/**
	 * Une valeur fournie à `play=1` entre dans le code d'un bloc `php` : elle ne porte donc ni guillemet,
	 * ni barre oblique inverse, ni dollar, rien qui sorte d'une chaine entre apostrophes, la seule place
	 * où le lecteur admet un {nom}. Elle reste nue dans ce que cette chaine veut dire : dans une requête
	 * SQL écrite entre apostrophes, `id` vaut un nom de colonne. Un bloc qui compare une valeur la
	 * convertit lui-même.
	 *
	 * Une espace seule sépare deux mots, jamais en tête ni en fin, ni doublée : tapée en trop, elle ne se
	 * voit pas au terminal. Elle n'est admise qu'à une valeur qui ne sert que dans les arguments d'une
	 * route (`isSpaced()`), dont chacun reste un seul élément de la commande, sous `play=1` comme dans le
	 * bloc, où la variable qui la porte est citée entre guillemets. Un bloc, quel que soit son langage, la
	 * recevrait dans un texte dont il décide seul du sens : une chaine php entre apostrophes peut être une
	 * requête SQL ou une commande, où l'espace ajouterait une condition ou une option.
	 * La longueur se borne à part (`VALUE_LENGTH`), une expression étendue de bash ne sachant pas borner
	 * une suite de mots.
	 *
	 * L'heure de début du déroulé n'est pas une valeur fournie : `start=` la porte, sous la seule forme
	 * `AAAA-MM-JJ HH:MM` (`MigrationFormatLib::isDate()`), des chiffres, un tiret, deux-points et une espace.
	 */
	const VALUE = '/^[A-Za-z0-9_.,:@\/+=-]+( [A-Za-z0-9_.,:@\/+=-]+)*$/D';

	const VALUE_LENGTH = 200;

	const VALUE_REFUSAL = 'Une valeur ne porte que des lettres sans accent, des chiffres et _ . , : @ / + = -, une espace seule entre deux mots, sur 200 caractères au plus.';

	const VALUE_REFUSAL_SPACE = 'Une valeur qu\'un bloc de l\'étape emploie s\'écrit sans espace : le bloc la reçoit dans son texte, où une espace ajouterait un mot.';

	const START_REFUSAL = 'L\'heure de début du déroulé s\'écrit start="AAAA-MM-JJ HH:MM", à l\'heure de Paris.';

	const NATURES_PLAYED = ['php', 'configure', 'migrate', 'crontab'];

	// Le bloc d'une étape (`getBlock()`) : le compte d'une étape qui n'en nomme pas, le dossier et la machine qu'il écrit nus.
	const BLOCK_ACCOUNT = 'www-data';
	const BLOCK_FOLDER = '/^(?:\/[A-Za-z0-9_-][A-Za-z0-9_.-]*)+$/D';
	const BLOCK_MACHINE = '/^[a-z0-9][a-z0-9-]{0,62}$/D';
	// La reprise de l'exécutant, un script php nommé par son chemin entier, sans segment qui remonte.
	const BLOCK_EXECUTOR = '/^(?:\/[A-Za-z0-9_-][A-Za-z0-9_.-]*)+\.php$/D';

	// La reprise d'un bloc du déroulé, telle que la route et Mycelium l'écrivent : l'échec du bloc se dit au même
	// exécutant, pour la même étape (`getBlockFailure()`)
	const BLOCK_RESUME = '/^(php (?:\/[A-Za-z0-9_-][A-Za-z0-9_.-]*)+\.php) reprendre (fait=[A-Za-z0-9-]+ etape=[1-9][0-9]{0,3})$/D';

	// Le début d'une ligne d'échec du bloc, et celui d'un échec que l'exécutant compte, dans un déroulé : seuls le jeu,
	// le contrôle et la copie ou la remise d'un secret le prennent (`getBlockFailure()`)
	const BLOCK_FAILED = 'echo "VERDICT : echec, ';
	const BLOCK_FAILED_COUNTED = 'verdict_echec "';

	// L'échec de la reprise elle-même, que l'exécutant a déjà dit et compté à sa façon : il ne se redit pas par `echec`
	const BLOCK_RESUME_FAILED = '*) echo "VERDICT : echec, la reprise s\'est arrêtée en erreur, sa page dit pourquoi"; exit 1 ;;';
	const BLOCK_END = 'OTF_BLOC';
	// La dernière ligne non vide d'une sortie, sans ses espaces de fin, comme `getLastLine()`.
	const BLOCK_LAST = 'awk \'{ sub(/[ \t\r\v]+$/, "") } $0 != "" { last = $0 } END { print last }\'';
	const BLOCK_SECRET = 'main/secret.c.php';
	// La réponse du contrôle d'un secret que son bloc recopie sur un échec : le mot A JOUER, seul ou suivi de ce que
	// l'auteur en dit, sur une ligne bornée, sans caractère de contrôle ni séparateur de ligne. Le bloc recopie ILLISIBLE
	// pour toute autre réponse.
	const BLOCK_ANSWER = '/^A JOUER(, [^\p{C}\p{Zl}\p{Zp}]{1,120})?$/Du';
	// Les copies d'un secret vont où Mycelium garde les siennes, sous le nom du dossier de l'application.
	const BLOCK_COPIES = '/var/www/mycelium-data';

	// Ce que `plan=1` dit d'une étape sur ce serveur. Seul PLAN_STOP porte un code de PLAN_STOPS.
	const PLAN_ALONE = 'seule';
	const PLAN_SCRIPT = 'script';
	const PLAN_ELSEWHERE = 'ailleurs';
	const PLAN_OUT = 'hors';
	const PLAN_STOP = 'arret';

	// Les arrêts, dans l'ordre où `getPlanStop()` les parcourt : le premier qui vaut est le seul rendu.
	const PLAN_STOPS = ['pas-avant', 'pas-apres', 'nature', 'avant-code', 'condition', 'valeur', 'lire-avant', 'apres', 'irreversible'];

	// Change quand la forme de ce que `plan=1 format=json` imprime change : qui la lit refuse un autre numéro.
	const PLAN_FORMAT = 2;

	// Ce que `show=1` dit en tête de sa sortie sous `stdin=1`, où ses commandes nomment le fichier et non le texte lu.
	const SHOWN_INPUT = 'Les commandes affichées jouent le fichier de migration/ qui porte ce nom, pas le texte lu sur l\'entrée.';

	// La ligne qu'imprime un contrôle arrêté par la lecture seule, suivie d'une clé de READ_ONLY_REFUSALS.
	const READ_ONLY_MARK = 'LECTURE SEULE';

	const READ_ONLY_REFUSALS = [
		'ecriture' => 'Le contrôle a tenté d\'écrire, alors qu\'il tourne sous un compte MySQL en lecture seule.',
		'base' => 'Le contrôle lit une base que le compte MySQL en lecture seule ne couvre pas.',
		'droit' => 'Le contrôle a demandé une base ou un droit que le compte MySQL en lecture seule ne porte pas.',
		'compte' => 'Le compte MySQL en lecture seule manque, ne se connecte pas ou porte d\'autres droits que SELECT, et le contrôle n\'a rien lu.',
		'requete' => 'Une requête est partie avant la bascule en lecture seule, et le contrôle n\'a rien lu.',
	];

	// Ce que dit une étape `Écrit : non` que la lecture seule arrête sous `alone=1`, avant la phrase de READ_ONLY_REFUSALS qui en dit la cause, celle de `check=1`.
	const READ_ONLY_STEP = 'L\'étape dit ne rien écrire, et sa commande, lancée sous le compte MySQL en lecture seule, a été arrêtée.';

	// Le compte de lecture n'a que SELECT sur la base commune : une lecture qui passe par une table temporaire ou par une autre base y échoue à tort.
	const READ_ONLY_STEP_RETRY = 'Si elle lit ailleurs que dans la base commune, l\'étape se relance par play=1 sans alone.';

	// 1044, base refusée au compte, par une lecture (SHOW TABLES FROM) comme par une écriture (CREATE
	// DATABASE, LOCK TABLES) ; 1227, droit global manquant. MySQL n'y nomme pas l'instruction.
	const READ_ONLY_CODES_RIGHT = [1044, 1227];

	// 1142 nomme l'instruction refusée : seules celles-ci lisent. Un SELECT … FOR UPDATE (« SELECT with
	// locking clause ») demande un droit d'écriture, il n'en est pas ; FOR SHARE passe sous SELECT seul.
	const READ_ONLY_VERBS_READ = ['SELECT', 'SHOW VIEW'];

	/**
	 * Le chemin du `.md` nommé, ou NULL. Le nom ne porte que des chiffres, des minuscules et des tirets,
	 * le dossier est fixe : aucun nom ne désigne un fichier hors de lui, et un lien symbolique est écarté.
	 */
	public static function getPath(string $name, string $directory = self::DIRECTORY, string $pattern = self::NAME): ?string {

		if(preg_match($pattern, $name) !== 1) {
			return NULL;
		}

		$path = $directory.'/'.$name.'.md';

		return (is_file($path) and is_link($path) === FALSE) ? $path : NULL;

	}

	/**
	 * La dernière ligne d'une commande qu'une personne lance sur un serveur, `data/migration` et `data/upgrade`
	 * comprises : ce qui est fait, ou ce qui est attendu ou ce qui manque suivi de la seule commande à taper
	 * ensuite. La copie de l'exécutant de Mycelium et `SelfUpdateLib` de Mycelium écrivent la même, sans Lime.
	 */
	public static function getEnd(string $word, string $said, ?string $next = NULL): string {
		return $word.' : '.$said.(($next === NULL) ? '' : '. Suite : '.$next);
	}

	/**
	 * La raison d'un refus dans la dernière ligne : sa première phrase, que la sortie dit en entier au-dessus.
	 */
	public static function getCause(string $reason): string {
		return lcfirst(rtrim(preg_split('/\. | : /', explode("\n", $reason)[0], 2)[0], '.'));
	}

	/**
	 * Le dossier des fichiers d'exemple que lit `corpus=1`, nommé depuis le paquet : le même fichier sert
	 * à toute installation qui porte le paquet `data`, quel que soit le dossier de son application.
	 */
	public static function getCorpus(): string {
		return \Package::getPath('data').'/test/migration-format';
	}

	/**
	 * Le serveur que désigne un environnement, dans les mots de la clé « Serveurs », ou NULL pour un
	 * environnement que le format ne connait pas.
	 *
	 * La route l'appelle avec `LIME_ENV` et branche ensuite sur le serveur rendu, sans jamais comparer
	 * `LIME_ENV` : cette fonction est le seul relais entre l'environnement et le serveur, et les branches
	 * qui suivent ne lisent que le serveur rendu. Deux branches de la route ne sont jouées qu'en dev, un test ne tournant pas sous
	 * un autre environnement : le corpus, refusé ailleurs, et le verrou des tests, qui ne se prend pas
	 * ailleurs.
	 */
	public static function getServer(string $environment): ?string {

		$server = array_search($environment, MigrationFormatLib::ENVIRONMENTS, TRUE);

		return ($server === FALSE) ? NULL : $server;

	}

	/**
	 * Vrai quand une valeur fournie tient dans la forme admise, la seule sous laquelle elle est
	 * substituée ou imprimée.
	 *
	 * @param bool $spaced l'espace entre deux mots admise, ce que `isSpaced()` dit d'une valeur d'étape
	 */
	public static function isValue(mixed $value, bool $spaced = FALSE): bool {
		return (
			is_string($value) and
			strlen($value) <= self::VALUE_LENGTH and
			preg_match(self::VALUE, $value) === 1 and
			($spaced or str_contains($value, ' ') === FALSE)
		);
	}

	/**
	 * Vrai quand la valeur de ce nom peut porter une espace : aucun bloc de l'étape ne l'emploie, contrôle
	 * compris, et elle ne sert que dans les arguments de la route.
	 */
	public static function isSpaced(array $step, string $name): bool {
		return array_any($step['blocks'], fn(array $block) => str_contains($block['code'], '{'.$name.'}')) === FALSE;
	}

	public static function isHere(array $step, ?string $server): bool {
		return ($step['nature'] === 'script' or in_array($server, $step['servers'], TRUE));
	}

	/**
	 * Ce qu'on tape pour jouer et pour contrôler une étape, à copier par qui n'a pas d'outil pour le
	 * faire. Une étape d'un autre serveur se montre pour le premier des siens qui porte un environnement.
	 * `manual` dit qu'aucune commande de Lime ne la joue : le bloc se suit à la main.
	 *
	 * Une crontab garde ses lignes dans `lines`, à côté de la commande qui les pose ou les retire, et son
	 * retour est la commande `back=1`, qui joue le geste inverse. Quand une de ses lignes lance un autre
	 * Lime, `lines` porte le refus, qui nomme cette ligne (`getRefusalLime()`).
	 *
	 * L'étape `script` d'un script que sa déclaration borne à d'autres serveurs se montre pour l'un d'eux :
	 * ici, `data/upgrade` le passerait. Ses commandes sont celles de la route des scripts
	 * (`getScriptRoute()`), et une installation qui n'en porte aucune n'en montre pas.
	 *
	 * Une étape irréversible se joue hors dev avec ce qu'elle accepte, sans quoi la commande montrée ne joue
	 * rien : `accept=<numéro>` pour une nature jouée, `accept=<nom>` pour un script dont le source déclare
	 * `IRREVERSIBLE` (`getScriptIrreversible()`), qui ne se dit pas dans le `.md`.
	 *
	 * Une valeur qui vient du début du déroulé se montre une seule fois pour toutes, par `start=`, entre
	 * guillemets comme l'heure qu'elle porte.
	 *
	 * @param ?string $start l'heure de début du déroulé, `AAAA-MM-JJ HH:MM`
	 * @param ?string $folder le dossier de l'installation, qui fait des commandes montrées des commandes qui se
	 *   lancent de n'importe où ; NULL, elles se lancent depuis ce dossier
	 * @param ?\Closure $elsewhere remplace `getScriptElsewhere()`
	 * @param ?\Closure $irreversible remplace `getScriptIrreversible()`
	 * @return array{here: bool, server: ?string, manual: bool, lines: ?string, play: ?string, control: ?string, back: ?string}
	 */
	public static function show(array $step, string $name, ?string $server, array $values = [], bool $corpus = FALSE, ?\Closure $elsewhere = NULL, ?\Closure $irreversible = NULL, ?string $start = NULL, ?string $folder = NULL): array {

		$bound = ($step['nature'] === 'script') ? ($elsewhere ?? self::getScriptElsewhere(...))($name, $server) : NULL;

		$here = ($bound === NULL and self::isHere($step, $server));
		$target = $here ? $server : (array_find($bound ?? $step['servers'], fn(string $other) => array_key_exists($other, MigrationFormatLib::ENVIRONMENTS)));
		$lime = self::getLime($folder).' -e '.(($target === NULL) ? '<environnement>' : MigrationFormatLib::ENVIRONMENTS[$target]).' ';
		$route = $lime.'data/migration file='.$name.($corpus ? ' corpus=1' : '').' step='.$step['number'];

		$blocks = array_column($step['blocks'], 'code', 'role');
		$languages = array_column($step['blocks'], 'language', 'role');

		$shown = [
			'here' => $here,
			'server' => $target,
			'manual' => in_array($step['nature'], ['script', ...self::NATURES_PLAYED], TRUE) === FALSE,
			// Une étape de plusieurs serveurs porte la ligne de chacun, et celle d'un autre serveur n'est pas posée ici.
			// Une ligne d'un autre Lime fait refuser l'étape entière, c'est donc le refus qui se montre, avec la ligne qu'il nomme
			'lines' => ($step['nature'] === 'crontab') ? (self::getRefusalLime($step) ?? (($target === NULL) ? $blocks['jouer'] : implode("\n", self::getCrontabLines($step, $target)))) : NULL,
			'play' => $blocks['jouer'] ?? NULL,
			'control' => $blocks['controle'] ?? NULL,
			'back' => $blocks['retour'] ?? NULL,
		];

		if($step['nature'] === 'script') {

			$scripts = self::getScriptRoute();

			$shown['play'] = ($scripts === NULL) ? NULL : $lime.$scripts.' only='.$name;
			$shown['control'] = ($scripts === NULL) ? NULL : $lime.$scripts.' dry=1 only='.$name;

			if($shown['play'] !== NULL and $target !== 'dev' and ($irreversible ?? self::getScriptIrreversible(...))($name) !== NULL) {
				$shown['play'] .= ' accept='.$name;
			}

		} else if(in_array($step['nature'], self::NATURES_PLAYED, TRUE)) {

			$arguments = '';

			foreach($step['values'] as $value => $declared) {

				// Comme l'heure du déroulé : une valeur mal formée ne se recopie pas, et une espace se tape entre guillemets
				if($declared['origin'] !== 'debut') {
					$typed = (self::isValue($values[$value] ?? NULL, self::isSpaced($step, $value)) ? $values[$value] : '<'.$value.'>');
					$arguments .= ' value['.$value.']='.(str_contains($typed, ' ') ? '"'.$typed.'"' : $typed);
				}

			}

			if(array_any($step['values'], fn(array $declared) => $declared['origin'] === 'debut')) {
				$arguments .= ' start="'.(($start !== NULL and MigrationFormatLib::isDate($start)) ? $start : '<AAAA-MM-JJ HH:MM>').'"';
			}

			$shown['play'] = $route.' play=1'.$arguments;

			if($step['irreversible'] !== NULL and $target !== 'dev') {
				$shown['play'] .= ' accept='.$step['number'];
			}

		}

		if(($languages['controle'] ?? NULL) === 'php' or $step['nature'] === 'crontab') {
			$shown['control'] = $route.' check=1';
		}

		if($step['nature'] === 'crontab') {
			$shown['back'] = $route.' back=1';
		}

		return $shown;

	}

	/**
	 * Ce que dit un contrôle arrêté par sa borne, avec le délai qui l'a arrêté.
	 */
	public static function getTimeoutControl(int $timeout): string {
		return 'Le contrôle n\'a pas rendu la main en '.$timeout.' secondes et a été arrêté, avec ce qu\'il avait lancé.';
	}

	/**
	 * Le verdict d'une étape sur ce serveur. Un contrôle ne vaut que sur les serveurs de son étape : ailleurs,
	 * il ne se lance pas. Une étape sans bloc `php controle` n'a pas de verdict que Lime sache lire, hors
	 * une crontab, dont le contrôle se lit dans ses lignes (`controlCrontab()`), et une lecture qui retient
	 * (`isReading()`) : son bloc `jouer`, lancé sous le compte en lecture seule, répond DEJA JOUEE quand sa
	 * dernière ligne est sa clé « Attendu », A JOUER sinon. Une lecture faite ne retient donc plus l'étape
	 * qui la suit, et une lecture qui ne rend pas son attendu la retient.
	 *
	 * Avec `$readOnly`, le bloc tourne sous le compte en lecture seule, et `message` dit pourquoi il s'est
	 * arrêté quand c'est elle qui l'arrête : le verdict est alors ILLISIBLE, jamais celui que le bloc aurait
	 * imprimé. Une étape `script` se contrôle dans ce processus, hors de la bascule. Quand la déclaration du
	 * script le borne à d'autres serveurs, elle répond AILLEURS sans que son `check()` soit appelé :
	 * `data/upgrade` ne le jouera jamais ici, et un A JOUER retiendrait à vie ce qui la suit.
	 *
	 * Un contrôle se borne à `$timeout` secondes, CONTROL_TIMEOUT hors d'une déclaration où quelqu'un attend
	 * (`attemptDeclaration()`) : il tient le verrou du clone pour qui le lance, un déroulé ou le constat, et un
	 * contrôle qui ne rend jamais la main retiendrait toute mise en production. Arrêté, il répond ILLISIBLE et `message` dit le délai.
	 *
	 * @param ?\Closure $run remplace `run()`, pour un test qui ne lance aucun processus ; elle en reçoit les arguments, la borne comprise
	 * @param ?\Closure $check remplace `checkScript()`
	 * @param ?\Closure $elsewhere remplace `getScriptElsewhere()`
	 * @return array{verdict: string, output: string, message: ?string}
	 */
	public static function control(array $step, string $name, ?string $server, ?\Closure $run = NULL, ?\Closure $check = NULL, bool $readOnly = FALSE, ?\Closure $elsewhere = NULL, int $timeout = self::CONTROL_TIMEOUT): array {

		if($step['nature'] === 'script') {

			if(($elsewhere ?? self::getScriptElsewhere(...))($name, $server) !== NULL) {
				return ['verdict' => self::VERDICT_ELSEWHERE, 'output' => '', 'message' => NULL];
			}

			$done = ($check ?? self::checkScript(...))($name);

			return ['verdict' => match($done) {
				TRUE => MigrationFormatLib::VERDICT_DONE,
				FALSE => MigrationFormatLib::VERDICT_TO_PLAY,
				NULL => self::VERDICT_UNREADABLE,
			}, 'output' => '', 'message' => NULL];

		}

		if(self::isHere($step, $server) === FALSE) {
			return ['verdict' => self::VERDICT_ELSEWHERE, 'output' => '', 'message' => NULL];
		}

		if($step['nature'] === 'crontab') {
			return self::controlCrontab($step, $server);
		}

		if(self::isReading($step)) {

			// Une lecture n'écrit rien : rien ne justifie qu'elle tourne sous le compte qui écrit, même hors de check=1
			$result = ($run ?? self::run(...))(self::getCommandPhp(array_find($step['blocks'], fn(array $block) => $block['role'] === 'jouer')['code'], MigrationFormatLib::ENVIRONMENTS[$server], TRUE), NULL, $timeout);

			if($result['code'] === self::CODE_TIMEOUT) {
				return ['verdict' => self::VERDICT_UNREADABLE, 'output' => $result['output'], 'message' => self::getTimeoutControl($timeout)];
			}

			$message = self::getReadOnlyMessage($result['output']);

			if($message !== NULL or $result['code'] !== 0) {
				return ['verdict' => self::VERDICT_UNREADABLE, 'output' => $result['output'], 'message' => $message];
			}

			return [
				'verdict' => (self::getLastLine($result['output']) === $step['expected']) ? MigrationFormatLib::VERDICT_DONE : MigrationFormatLib::VERDICT_TO_PLAY,
				'output' => $result['output'],
				'message' => NULL,
			];

		}

		$block = array_find($step['blocks'], fn(array $block) => $block['role'] === 'controle' and $block['language'] === 'php');

		if($block === NULL) {
			return ['verdict' => self::VERDICT_NONE, 'output' => '', 'message' => NULL];
		}

		$result = ($run ?? self::run(...))(self::getCommandPhp($block['code'], MigrationFormatLib::ENVIRONMENTS[$server], $readOnly), NULL, $timeout);

		if($result['code'] === self::CODE_TIMEOUT) {
			return ['verdict' => self::VERDICT_UNREADABLE, 'output' => $result['output'], 'message' => self::getTimeoutControl($timeout)];
		}

		$message = $readOnly ? self::getReadOnlyMessage($result['output']) : NULL;

		return [
			'verdict' => ($message === NULL) ? self::getVerdict($result['code'], $result['output']) : self::VERDICT_UNREADABLE,
			'output' => $result['output'],
			'message' => $message,
		];

	}

	/**
	 * Vrai pour une lecture que `control()` relit : une étape `php` qui n'écrit rien, dit sa dernière ligne
	 * par « Attendu » et retient ce qui la suit, sans valeur, condition ni arrêt, qui demanderaient quelqu'un
	 * ou une sortie à lire. Une lecture `Bloquant : non` ne retient rien, son écart se lit après coup.
	 */
	public static function isReading(array $step): bool {

		return (
			$step['nature'] === 'php' and
			$step['writes'] === FALSE and
			$step['expected'] !== NULL and
			$step['blocking'] and
			$step['values'] === [] and
			$step['condition'] === NULL and
			$step['stop'] === NULL
		);

	}

	/**
	 * Le verdict d'un contrôle bash relu par ce processus comme le bloc le relit : `bash -c` dans le dossier de
	 * l'application, la dernière ligne lue par `getVerdict()`, sous la borne de `control()`.
	 *
	 * @param ?\Closure $runBlock remplace `runBlock()`, pour un test qui ne lance aucun processus
	 * @return array{verdict: string, output: string, message: ?string}
	 */
	private static function controlShell(string $code, ?\Closure $runBlock, int $timeout): array {

		$result = ($runBlock ?? self::runBlock(...))($code, $timeout);

		if($result['code'] === self::CODE_TIMEOUT) {
			return ['verdict' => self::VERDICT_UNREADABLE, 'output' => $result['output'], 'message' => self::getTimeoutControl($timeout)];
		}

		return ['verdict' => self::getVerdict($result['code'], $result['output']), 'output' => $result['output'], 'message' => NULL];

	}

	/**
	 * Pourquoi ce processus ne relit pas le contrôle bash ou sql que le bloc relit (`getBlockControl()`), ou NULL
	 * quand il le relit (`controlShell()`). Un contrôle ne se lit que sous le compte que son étape nomme : sous un
	 * autre, un `[ -d ]` sur un dossier de root répondrait DEJA JOUEE sans rien avoir vu. Le code sql passe par
	 * mysql sous le compte de l'étape, et une valeur `{nom}` n'est demandée que par le bloc.
	 */
	private static function getUnreadControl(array $step, array $read): ?string {

		if($read['language'] === 'sql') {
			return 'Ce processus ne lance pas mysql, qui seul relit le contrôle de cette étape.';
		}

		if(array_any(array_keys($step['values']), fn($value) => str_contains($read['code'], '{'.$value.'}'))) {
			return 'Ce processus ne demande pas les valeurs qu\'attend le contrôle de cette étape.';
		}

		$account = $step['account'] ?? self::BLOCK_ACCOUNT;

		if($account !== self::getProcessAccount()) {
			return 'Ce processus ne tourne pas sous '.$account.', le seul compte qui relit le contrôle de cette étape.';
		}

		return NULL;

	}

	/**
	 * Le compte sous lequel tourne ce processus, ou NULL quand le système ne le nomme pas, lu comme
	 * `CrontabLib::getIdentity()` le lit. NULL n'est le compte d'aucune étape.
	 */
	private static function getProcessAccount(): ?string {

		$uid = posix_geteuid();
		$user = posix_getpwuid($uid);

		return is_array($user) ? $user['name'] : NULL;

	}

	/**
	 * Le verdict est la dernière ligne imprimée : le mot seul, ou le mot suivi d'une virgule et de ce que
	 * le contrôle veut en dire (« A JOUER, 3 lignes sans clé »). Toute autre suite, « DEJA JOUEE ? non »
	 * comprise, ne dit rien. Un contrôle sorti en erreur n'en rend aucun, quoi qu'il ait imprimé avant.
	 */
	public static function getVerdict(int $code, string $output): string {

		$last = self::getLastLine($output);

		if($code !== 0) {
			return self::VERDICT_UNREADABLE;
		}

		foreach([MigrationFormatLib::VERDICT_DONE, MigrationFormatLib::VERDICT_TO_PLAY] as $verdict) {

			if($last === $verdict or str_starts_with($last, $verdict.',')) {
				return $verdict;
			}

		}

		return self::VERDICT_UNREADABLE;

	}

	/**
	 * L'état d'un fichier sur ce serveur, d'après les verdicts de ses étapes qui écrivent : à jouer dès
	 * qu'une l'est, illisible ou sans contrôle quand une ne sait pas répondre, déjà joué quand toutes le
	 * disent. Une étape qui n'écrit rien ne compte pas : elle ne se joue que pour celle qui la suit.
	 *
	 * @param array<int, string> $verdicts par numéro d'étape
	 */
	public static function getState(array $steps, array $verdicts): string {

		$counted = array_diff(array_map(fn(array $step) => $verdicts[$step['number']], self::getCounted($steps)), [self::VERDICT_ELSEWHERE]);

		foreach([MigrationFormatLib::VERDICT_TO_PLAY, self::VERDICT_UNREADABLE, self::VERDICT_NONE] as $verdict) {

			if(in_array($verdict, $counted, TRUE)) {
				return $verdict;
			}

		}

		return ($counted === []) ? self::VERDICT_ELSEWHERE : MigrationFormatLib::VERDICT_DONE;

	}

	/**
	 * L'étape qui donne à un fichier son état `$state` : la première de celles que `getState()` compte qui porte ce
	 * verdict, ou NULL quand aucune ne le porte, comme pour un fichier sans étape comptée, AILLEURS.
	 *
	 * @param array<int, string> $verdicts par numéro d'étape
	 */
	public static function getStateStep(array $steps, array $verdicts, string $state): ?array {
		return array_find(self::getCounted($steps), fn(array $step) => $verdicts[$step['number']] === $state);
	}

	/**
	 * Les étapes qui comptent dans l'état d'un fichier : un script, ou une étape qui écrit.
	 */
	private static function getCounted(array $steps): array {
		return array_values(array_filter($steps, fn(array $step) => $step['nature'] === 'script' or $step['writes'] === TRUE));
	}

	/**
	 * Les étapes en amont de celle-ci (`Après`) dont le contrôle ne dit pas qu'elles sont jouées ici.
	 * La remontée suit la chaine : une étape d'un autre serveur, ou sans contrôle que Lime sache lire,
	 * ne répond de rien, donc on regarde celles qu'elle suit à son tour. Elle s'arrête sur une étape
	 * que son contrôle dit jouée : ce qui la précède n'est pas relu.
	 *
	 * @param ?\Closure $run remplace `run()`
	 * @param ?\Closure $check remplace `checkScript()`
	 * @param bool $readOnly lance les contrôles sous le compte en lecture seule, où un contrôle arrêté répond ILLISIBLE et retient
	 * @param ?\Closure $elsewhere remplace `getScriptElsewhere()`
	 * @return int[] leurs numéros, croissants
	 */
	public static function getPending(array $steps, array $step, string $name, ?string $server, ?\Closure $run = NULL, ?\Closure $check = NULL, bool $readOnly = FALSE, ?\Closure $elsewhere = NULL): array {
		return array_keys(self::getPendingControls($steps, $step, $name, $server, $run, $check, $readOnly, $elsewhere));
	}

	/**
	 * Les mêmes étapes que `getPending()`, chacune avec ce que son contrôle a rendu, dont la cause d'un
	 * arrêt par la lecture seule.
	 *
	 * @return array<int, array{verdict: string, output: string, message: ?string}> par numéro, croissant
	 */
	private static function getPendingControls(array $steps, array $step, string $name, ?string $server, ?\Closure $run, ?\Closure $check, bool $readOnly, ?\Closure $elsewhere = NULL): array {

		$steps = array_column($steps, NULL, 'number');
		$pending = [];
		$seen = [];
		$queue = $step['after'];

		while($queue !== []) {

			$number = array_shift($queue);

			if(array_key_exists($number, $seen) or array_key_exists($number, $steps) === FALSE) {
				continue;
			}

			$seen[$number] = TRUE;

			$control = self::control($steps[$number], $name, $server, $run, $check, $readOnly, $elsewhere);

			match($control['verdict']) {
				MigrationFormatLib::VERDICT_TO_PLAY, self::VERDICT_UNREADABLE => $pending[$number] = $control,
				MigrationFormatLib::VERDICT_DONE => NULL,
				self::VERDICT_ELSEWHERE, self::VERDICT_NONE => $queue = array_merge($queue, $steps[$number]['after']),
			};

		}

		ksort($pending);

		return $pending;

	}

	/**
	 * Refuse ou joue une étape, dans l'ordre que tient `play=1` : les refus de l'étape, ceux de l'amont,
	 * puis le jeu. `$alone` est le jeu sans personne de `alone=1` : `getAloneRefusal()` passe d'abord,
	 * sans rien retirer aux refus qui suivent, et tous les contrôles, ceux de l'amont comme ceux de
	 * l'étape, tournent en lecture seule. La décision vit ici et non dans la route, pour qu'un test sans
	 * processus voie ce que `alone` change aux commandes lancées.
	 *
	 * Une étape jouée, déjà jouée ou sans objet s'inscrit ensuite dans la table du serveur
	 * (`\migration\HistoryLib::writeConstat()`), sous l'empreinte `$blob` du texte lu dans `migration/`. Un
	 * texte qui n'en vient pas, celui du corpus, ne porte pas d'empreinte et ne s'inscrit pas. L'écriture vit
	 * ici et non dans `play()`, que `back()` appelle pour le geste inverse.
	 *
	 * @param ?\Closure $before appelée une fois, quand plus rien ne refuse et juste avant le jeu
	 * @param ?\Closure $run remplace `run()`, pour un test qui ne lance aucun processus
	 * @param ?\Closure $check remplace `checkScript()`
	 * @param ?\Closure $elsewhere remplace `getScriptElsewhere()`
	 * @param ?string $start l'heure de début du déroulé, `AAAA-MM-JJ HH:MM`, que `start=` porte
	 * @return array{refusal: ?array{code: string, message: string, plan?: array{class: string, code: ?string}}, played: ?array}
	 */
	public static function attempt(array $steps, array $step, string $name, string $server, string $now, array $values = [], ?int $accept = NULL, bool $alone = FALSE, ?\Closure $before = NULL, ?\Closure $run = NULL, ?\Closure $check = NULL, ?\Closure $elsewhere = NULL, ?string $blob = NULL, ?string $start = NULL): array {

		// Avant les refus de play=1, qui restent dus : alone=1 n'en lève aucun.
		if($alone) {

			$refusal = self::getAloneRefusal($steps, $step, $name, $server, $now, $run, $elsewhere, $start);

			if($refusal !== NULL) {
				return ['refusal' => ['code' => 'seule'] + $refusal, 'played' => NULL];
			}

		}

		$bound = ($step['nature'] === 'script') ? ($elsewhere ?? self::getScriptElsewhere(...))($name, $server) : NULL;

		$refusal = self::getRefusal($step, $server, $now, $values, $accept, $bound, $start);

		if($refusal !== NULL) {
			return ['refusal' => $refusal, 'played' => NULL];
		}

		$pending = self::getPendingControls($steps, $step, $name, $server, $run, $check, $alone, $elsewhere);

		if($pending !== []) {
			return ['refusal' => ['code' => 'apres', 'message' => 'En amont, le contrôle ne dit pas jouée ici l\'étape '.implode(', ', array_keys($pending)).'.'.self::getCauses($pending)], 'played' => NULL];
		}

		if($before !== NULL) {
			$before();
		}

		$played = self::play($step, $name, $server, self::getStarted($step, $values, $start), $run, $alone);

		if($blob !== NULL and array_key_exists($played['state'], \migration\HistoryLib::STATES_PLAYED)) {
			\migration\HistoryLib::writeConstat($server, $name, $step['number'], \migration\HistoryLib::STATES_PLAYED[$played['state']], $blob);
		}

		return ['refusal' => NULL, 'played' => $played];

	}

	/**
	 * Inscrit dans la table du serveur l'étape qu'une personne ou l'exécutant de Mycelium, sur `reprendre fait=`,
	 * dit faite par `declare=1`. Refusée sur une étape `script`, que `data/upgrade` constate en jouant son
	 * script, sur une étape d'un autre serveur et sur un serveur qui ne garde aucune ligne.
	 *
	 * Le contrôle de l'étape est rejoué en lecture seule dans le même appel, et la déclaration ne vaut jamais
	 * contre lui :
	 * - DEJA JOUEE inscrit ALREADY_PLAYED, un constat que prouve le contrôle et non la déclaration, sans voie ni
	 *   compte, qui remplace une déclaration ou le constat d'un autre texte du fichier, jamais un constat du même
	 *   texte (`\migration\HistoryLib::writeConstat()`) ;
	 * - A JOUER refuse, et dément la déclaration que ce serveur porte de l'étape, qui garde sa voie, son compte et sa
	 *   date (`\migration\HistoryLib::denyDeclaration()`) : l'étape redevient due ;
	 * - aucun verdict refuse sans rien écrire ;
	 * - seule une étape sans contrôle que le jeu lance s'inscrit DECLARED, qui ne vaut jamais jouée et ne
	 *   remplace aucune ligne (`\migration\HistoryLib::writeDeclaration()`). Une lecture qui retient a le sien,
	 *   sa clé « Attendu » (`isReading()`).
	 *
	 * Un contrôle bash ou sql que le bloc relit (`getBlockControl()`) se juge de même, et jamais sur parole : un
	 * contrôle bash se relit ici quand le compte de l'étape est celui de ce processus et qu'il n'attend aucune
	 * valeur (`controlShell()`). Sous un autre compte, il pourrait répondre DEJA JOUEE faute de voir ce qu'il
	 * cherche, un dossier de root par exemple : comme un contrôle sql ou un contrôle qui attend une valeur, il
	 * est refusé `compte`, sauf avec `$reread`, que seul le bloc passe après l'avoir relu (`getBlockDeclarationCommand()`).
	 * Le serveur et l'empreinte viennent de la route, de `LIME_ENV` et du fichier lu dans `migration/`, jamais
	 * d'un argument tapé.
	 *
	 * Avec `$constat`, seul le contrôle peut écrire : une étape dont le serveur ne rejoue aucun contrôle seul
	 * (`control()` lance un contrôle php, `controlShell()` un contrôle bash sous le compte de l'étape) est refusée
	 * au lieu d'être déclarée, `compte` quand seul le bloc relit son contrôle. C'est la forme que prend
	 * un constat demandé sans personne, après une mise en production ou par « Vérifier » dans Mycelium : une
	 * déclaration n'y vaudrait que par celui qui la demande, et il n'y a personne.
	 *
	 * Avec `$attended`, quelqu'un attend devant l'écran, et la déclaration, hors constat, attend son contrôle
	 * CONTROL_TIMEOUT_TERMINAL secondes. La voie ne le dit pas : un `fait` tapé au terminal peut être rejoué sous
	 * un ordre, sans personne.
	 *
	 * @param string $way une clé de `\migration\HistoryLib::WAYS`
	 * @param ?\Closure $run remplace `run()`, pour un test qui ne lance aucun processus
	 * @param ?\Closure $runBlock remplace `runBlock()`, de même, pour un contrôle bash
	 * @param bool $reread le bloc de l'étape vient de relire son contrôle, sous le compte de l'étape, et l'a dit fait
	 * @return array{refusal: ?array{code: string, message: string}, declared: ?array{state: string, way: ?string, account: ?string, blob: string, written: bool, replaced: ?string}} `replaced` dit la ligne qu'un constat a remplacée, une déclaration ou un autre texte
	 */
	public static function attemptDeclaration(array $step, string $name, string $server, string $blob, string $way, ?string $account, ?\Closure $run = NULL, bool $constat = FALSE, bool $attended = FALSE, ?\Closure $runBlock = NULL, bool $reread = FALSE): array {

		if($step['nature'] === 'script') {
			return ['refusal' => ['code' => 'nature', 'message' => 'declare=1 refuse une étape de nature script, que data/upgrade constate en jouant son script.'], 'declared' => NULL];
		}

		if(self::isHere($step, $server) === FALSE) {
			return ['refusal' => self::getRefusalServer($step), 'declared' => NULL];
		}

		if(\migration\HistoryLib::isKept($server) === FALSE) {
			return ['refusal' => ['code' => 'serveur', 'message' => 'Ce serveur ne garde aucune ligne de ses migrations.'], 'declared' => NULL];
		}

		$timeout = ($attended and $constat === FALSE) ? self::CONTROL_TIMEOUT_TERMINAL : self::CONTROL_TIMEOUT;
		$control = self::control($step, $name, $server, $run, readOnly: TRUE, timeout: $timeout);
		$read = self::getBlockControl($step);

		// `control()` ne lance que les contrôles php : celui du bloc, bash ou sql, se relit ici quand ce processus le
		// peut, et se refuse sinon, sauf derrière le bloc qui vient de le relire
		if($control['verdict'] === self::VERDICT_NONE and $read !== NULL) {

			$unread = self::getUnreadControl($step, $read);

			if($unread === NULL) {
				$control = self::controlShell($read['code'], $runBlock, $timeout);
			} else if($reread === FALSE) {
				return ['refusal' => ['code' => self::REFUSAL_ACCOUNT, 'message' => $unread.' Collez le bloc de Mycelium dans un terminal du serveur. Il relit le contrôle, puis déclare l\'étape sans la rejouer quand le contrôle la dit faite.'], 'declared' => NULL];
			}

		}

		if($control['verdict'] === MigrationFormatLib::VERDICT_DONE) {

			$written = \migration\HistoryLib::writeConstat($server, $name, $step['number'], \migration\History::ALREADY_PLAYED, $blob);

			return ['refusal' => NULL, 'declared' => ['state' => \migration\History::ALREADY_PLAYED, 'way' => NULL, 'account' => NULL, 'blob' => $blob, 'written' => ($written !== NULL), 'replaced' => match($written) {
				NULL, \migration\HistoryLib::CONSTAT_NEW => NULL,
				\migration\HistoryLib::CONSTAT_OVER_DECLARATION, \migration\HistoryLib::CONSTAT_OVER_TEXT => $written,
			}]];

		}

		if($control['verdict'] === MigrationFormatLib::VERDICT_TO_PLAY) {

			$denied = \migration\HistoryLib::denyDeclaration($server, $name, $step['number']);

			return ['refusal' => ['code' => 'a-jouer', 'message' => 'Le contrôle de l\'étape, rejoué ici, la dit encore '.MigrationFormatLib::VERDICT_TO_PLAY.', et la déclaration ne vaut pas contre lui.'.($denied ? ' '.self::DENIAL_SAID : '')], 'declared' => NULL];

		}

		if($control['verdict'] !== self::VERDICT_NONE) {
			return ['refusal' => match($control['verdict']) {
				self::VERDICT_UNREADABLE => ['code' => 'illisible', 'message' => 'Le contrôle de l\'étape, rejoué ici, ne rend aucun verdict, et la déclaration ne vaut pas à sa place.'.(($control['message'] === NULL) ? '' : ' '.$control['message'])],
			}, 'declared' => NULL];
		}

		if($constat) {
			return ['refusal' => ['code' => self::REFUSAL_UNCONTROLLED, 'message' => 'Le serveur ne rejoue seul aucun contrôle de cette étape, et constat=1 ne la déclare pas.'], 'declared' => NULL];
		}

		$written = \migration\HistoryLib::writeDeclaration($server, $name, $step['number'], $blob, $way, $account);

		return ['refusal' => NULL, 'declared' => ['state' => \migration\History::DECLARED, 'way' => $way, 'account' => $account, 'blob' => $blob, 'written' => $written, 'replaced' => NULL]];

	}

	/**
	 * Dément la déclaration que ce serveur porte d'une étape, sur la parole du bloc de Mycelium qui vient de relire son
	 * contrôle sous le compte de l'étape et l'a lu A JOUER (`declare=1 deny=1`, `getBlockEmbedded()`). Elle ne peut que
	 * passer une ligne `DECLARED` à `DENIED` (`\migration\HistoryLib::denyDeclaration()`) : une étape redevient due,
	 * jamais jouée, et un constat ne se touche pas. Refusée comme `attemptDeclaration()` sur une étape `script`, d'un
	 * autre serveur, et sur un serveur qui ne garde aucune ligne. Refusée aussi sur une étape dont le bloc ne relit
	 * aucun contrôle (`isBlockReread()`) : rendue due sans rien qui la dise à jouer, elle serait rejouée par un bloc
	 * qui ne relit rien. `declare=1` dément lui-même une étape au contrôle php.
	 *
	 * @return array{refusal: ?array{code: string, message: string}, denied: bool} `denied` dit qu'une déclaration est démentie
	 */
	public static function attemptDenial(array $step, string $name, string $server): array {

		if($step['nature'] === 'script') {
			return ['refusal' => ['code' => 'nature', 'message' => 'deny=1 refuse une étape de nature script, que data/upgrade constate en jouant son script.'], 'denied' => FALSE];
		}

		if(self::isHere($step, $server) === FALSE) {
			return ['refusal' => self::getRefusalServer($step), 'denied' => FALSE];
		}

		if(\migration\HistoryLib::isKept($server) === FALSE) {
			return ['refusal' => ['code' => 'serveur', 'message' => 'Ce serveur ne garde aucune ligne de ses migrations.'], 'denied' => FALSE];
		}

		if(self::isBlockReread($step) === FALSE) {
			return ['refusal' => ['code' => self::REFUSAL_UNCONTROLLED, 'message' => 'deny=1 ne vaut que pour une étape dont seul le bloc de Mycelium relit le contrôle, bash ou sql : rien d\'autre ne dit cette étape à jouer.'], 'denied' => FALSE];
		}

		return ['refusal' => NULL, 'denied' => \migration\HistoryLib::denyDeclaration($server, $name, $step['number'])];

	}

	/**
	 * Ce que des contrôles arrêtés par la lecture seule ont dit de leur cause, chaque phrase une fois,
	 * précédée d'une espace, ou une chaine vide.
	 *
	 * @param array<int, array{message: ?string}> $controls
	 */
	private static function getCauses(array $controls): string {

		$causes = array_unique(array_filter(array_column($controls, 'message'), fn(?string $message) => $message !== NULL));

		return ($causes === []) ? '' : ' '.implode(' ', $causes);

	}

	/**
	 * Ce que ce serveur ferait maintenant de chaque étape, sans rien lancer : ni contrôle, ni requête, ni
	 * lecture d'un fichier. Tout vient des étapes lues, du serveur et de l'heure, donc le même appel rend
	 * toujours la même chose, et rien ici ne sait qu'une étape est déjà jouée, hors celles que l'appelant
	 * nomme dans `$done`.
	 *
	 * Une étape `script` est jouée par `data/upgrade`. Une étape d'un autre serveur, ou une commande
	 * système d'un poste, se dit `ailleurs` : rien d'elle n'est à faire ici. Un geste ne passe pas par
	 * cette question, il demande quelqu'un où qu'il se fasse. Une étape `hors mise en production` n'est
	 * ni jouée ni attendue. Les autres se jouent seules, sauf arrêt (`getPlanStop()`).
	 *
	 * Les étapes sont lues dans leur ordre et toutes ensemble : l'arrêt `apres` d'une étape se juge sur ce
	 * que le plan a dit de celles qu'elle suit, et une étape absente de `$steps` ne retient rien. Deux
	 * amonts retiennent : une étape qui s'arrête ici, et une étape d'ailleurs qui se fait sur un poste,
	 * que personne ne pilote depuis ce serveur, sauf `hors mise en production`. Une étape `hors mise en
	 * production` ne retient jamais par elle-même, quels que soient ses serveurs, pas plus qu'une étape
	 * d'une autre installation, qui a son propre déroulé, un script ou une étape qui se joue seule.
	 *
	 * La retenue remonte : à travers un amont qui ne retient pas, l'étape est retenue par ce qui retient
	 * plus haut, et la phrase nomme l'étape qui retient, pas l'amont direct. On s'arrête à la première
	 * étape qui retient sur chaque branche. Le lecteur n'admet dans `Après` que des étapes précédentes
	 * (`MigrationFormatLib::read()`), et la passe ne lit que ce qu'elle a déjà classé : aucun cycle ne se
	 * parcourt.
	 *
	 * Le plan peut dire `seule` là où `play=1` refusera `apres`, quand un amont d'ici n'est pas encore
	 * joué : le plan ne lance aucun contrôle, le refus de `play=1` fait foi.
	 *
	 * `waited` porte, pour une étape qui passe par les arrêts, les numéros des étapes qui la retiennent,
	 * quel que soit le code de son arrêt. Une étape de `$done` ne retient rien et ne laisse rien voir de
	 * ce qui la précède : c'est par là que `getAloneRefusal()` rejuge une étape dont les amonts répondent
	 * joués, sans seconde règle.
	 *
	 * @param string $now l'heure de Paris, `AAAA-MM-JJ HH:MM`
	 * @param int[] $done les étapes qu'un contrôle a dites jouées ici
	 * @param ?string[] $elsewhere les serveurs du script du fichier quand sa déclaration le borne à d'autres que celui-ci (`getScriptElsewhere()`) : son étape `script` sort alors `ailleurs` avec eux, au lieu de promettre un jeu par `data/upgrade` qui répondrait AILLEURS
	 * @param ?string $start l'heure de début du déroulé : une valeur qui en vient n'arrête plus l'étape sur `valeur`
	 * @return array<int, array{number: int, title: string, nature: string, moment: ?string, servers: string[], after: int[], class: string, code: ?string, message: ?string, waited: int[]}>
	 */
	public static function getPlan(array $steps, ?string $server, string $now, array $done = [], ?array $elsewhere = NULL, ?string $start = NULL): array {

		$plan = [];
		// Par numéro d'étape, les étapes qui retiennent celles qui la suivent, chacune avec sa raison : elle-même, ou celles qu'elle laisse voir en amont.
		$holds = [];

		foreach($steps as $step) {

			$stop = NULL;
			$waited = [];

			foreach($step['after'] as $number) {
				$waited += $holds[$number] ?? [];
			}

			ksort($waited);

			$judged = FALSE;

			if($step['nature'] === 'script' and $elsewhere !== NULL) {
				// Le serveur d'un script se lit dans sa déclaration, l'étape n'en porte pas : `data/upgrade` le passerait ici
				$step['servers'] = $elsewhere;
				$class = self::PLAN_ELSEWHERE;
				$message = self::getRefusalServer($step)['message'];
			} else if($step['nature'] === 'script') {
				$class = self::PLAN_SCRIPT;
				$message = self::getRefusalNature($step)['message'];
			} else if($step['nature'] !== 'geste' and self::isHere($step, $server) === FALSE) {
				$class = self::PLAN_ELSEWHERE;
				$message = self::getRefusalServer($step)['message'];
			} else if($step['moment'] === 'hors mise en production') {
				$class = self::PLAN_OUT;
				$message = NULL;
			} else {

				$judged = TRUE;
				$step['moment'] = self::getMoment($step, $server);
				$stop = self::getPlanStop($step, $server, $now, $waited, $start);
				$class = ($stop === NULL) ? self::PLAN_ALONE : self::PLAN_STOP;
				$message = $stop['message'] ?? NULL;

			}

			if(in_array($step['number'], $done, TRUE)) {
				$holds[$step['number']] = [];
			} else if($class === self::PLAN_STOP) {
				$holds[$step['number']] = [$step['number'] => 'qui s\'arrête ici'];
			} else if($class === self::PLAN_ELSEWHERE and $step['moment'] !== 'hors mise en production' and in_array(MigrationFormatLib::SERVER_POST, $step['servers'], TRUE)) {
				$holds[$step['number']] = [$step['number'] => 'qui se fait sur un poste'];
			} else {
				$holds[$step['number']] = $waited;
			}

			$plan[] = [
				'number' => $step['number'],
				'title' => $step['title'],
				'nature' => $step['nature'],
				'moment' => $step['moment'],
				'servers' => $step['servers'],
				'after' => $step['after'],
				'class' => $class,
				'code' => $stop['code'] ?? NULL,
				'message' => $message,
				'waited' => $judged ? array_keys($waited) : [],
			];

		}

		return $plan;

	}

	/**
	 * Les serveurs du script de ce nom quand sa déclaration `SERVERS` le borne à d'autres que celui-ci,
	 * pour `getPlan()`. NULL quand il se joue ici, et aussi quand son `.php` n'est pas sur le disque ou ne
	 * se lit pas : le plan dit alors `script`, et `data/upgrade` fait foi.
	 *
	 * Les scripts appartiennent à l'installation, pas à ce fichier : l'événement `getScriptElsewhere` les
	 * lit, et une installation qui n'en porte aucun n'y répond pas. Le nom passe le motif ici, avant tout
	 * observateur, pour qu'aucun ne reçoive un chemin.
	 *
	 * @param ?string[] $directories les dossiers où chercher le script, pour un test ; ceux de l'installation sinon
	 * @return ?string[]
	 */
	public static function getScriptElsewhere(string $name, ?string $server, ?array $directories = NULL): ?array {

		if(preg_match(self::NAME, $name) !== 1) {
			return NULL;
		}

		return self::notify('getScriptElsewhere', $name, $server, $directories)[0] ?? NULL;

	}

	/**
	 * Ce que le script de ce nom détruit sans retour, tel que sa constante `IRREVERSIBLE` le dit, pour
	 * `show()`. NULL quand il ne détruit rien, et aussi quand son `.php` n'est pas sur le disque, que sa
	 * déclaration ne se lit pas ou que l'installation n'y répond pas : la commande se montre alors sans
	 * accord, et `data/upgrade` le demande s'il le faut.
	 *
	 * Comme `getScriptElsewhere()`, l'événement `getScriptIrreversible` le lit, et le nom passe le motif ici.
	 *
	 * @param ?string[] $directories les dossiers où chercher le script, pour un test ; ceux de l'installation sinon
	 */
	public static function getScriptIrreversible(string $name, ?array $directories = NULL): ?string {

		if(preg_match(self::NAME, $name) !== 1) {
			return NULL;
		}

		return self::notify('getScriptIrreversible', $name, $directories)[0] ?? NULL;

	}

	/**
	 * La route qui joue les scripts de `migration/` sur cette installation, ou NULL quand elle n'en porte
	 * aucun : comme les scripts, elle appartient à l'installation, que l'événement `getScriptRoute` lit.
	 */
	public static function getScriptRoute(): ?string {
		return self::notify('getScriptRoute')[0] ?? NULL;
	}

	/**
	 * Pourquoi `alone=1` ne joue pas cette étape, ou NULL quand elle se joue sans personne : le plan la
	 * dit `seule` à l'heure du jeu. Les refus de `play=1` restent dus derrière, ils font foi.
	 *
	 * Le plan ne lève jamais un arrêt `apres`, il ne lance rien. Ici, le contrôle de chaque étape qui
	 * retient est relu en lecture seule : si tous répondent DEJA JOUEE, l'étape est rejugée par
	 * `getPlan()` sans ces amonts, et peut alors s'arrêter sur ce qu'`apres` masquait, `irreversible`.
	 * Un seul contrôle qui répond autre chose, ou une étape sans contrôle que Lime lise ici (geste,
	 * poste, lecture `Bloquant : non`), et l'étape ne se joue pas seule : quelqu'un la lance. Un secret
	 * porte toujours un contrôle php, le lecteur l'exige : c'est lui qui répond. Une lecture qui retient
	 * répond par sa clé « Attendu » (`control()`).
	 *
	 * L'étape `script` d'un script borné à d'autres serveurs sort `ailleurs`, comme sous `plan=1`. La borne
	 * ne se lit que pour elle : elle ne change la ligne d'aucune autre étape, et une étape `script` ne
	 * s'arrête jamais sur `apres`.
	 *
	 * @param ?\Closure $run remplace `run()`
	 * @param ?\Closure $elsewhere remplace `getScriptElsewhere()`
	 * @param ?string $start l'heure de début du déroulé, que `getPlan()` reçoit
	 * @return ?array{message: string, plan: array{class: string, code: ?string}}
	 */
	public static function getAloneRefusal(array $steps, array $step, string $name, ?string $server, string $now, ?\Closure $run = NULL, ?\Closure $elsewhere = NULL, ?string $start = NULL): ?array {

		// Une lecture (`Écrit : non`) ne s'arrête pas pour son `Lire avant`, qui porte sur ce qu'elle rend : elle se
		// rejuge sans lui, et ce qui la retiendrait d'autre reste dû. L'exécutant garde sa sortie et tient l'étape
		// qui la suit (`ExecutorLib::holdStop()`)
		if($step['writes'] === FALSE and $step['readBefore'] !== NULL) {

			$unread = fn(array $other) => ($other['number'] === $step['number']) ? ['readBefore' => NULL] + $other : $other;

			return self::getAloneRefusal(array_map($unread, $steps), $unread($step), $name, $server, $now, $run, $elsewhere, $start);

		}

		$bound = ($step['nature'] === 'script') ? ($elsewhere ?? self::getScriptElsewhere(...))($name, $server) : NULL;

		$line = array_column(self::getPlan($steps, $server, $now, elsewhere: $bound, start: $start), NULL, 'number')[$step['number']];

		if($line['class'] === self::PLAN_STOP and $line['code'] === 'apres') {

			$holders = array_column($steps, NULL, 'number');

			foreach($line['waited'] as $number) {

				$control = self::control($holders[$number], $name, $server, $run, readOnly: TRUE);

				$message = match($control['verdict']) {
					MigrationFormatLib::VERDICT_DONE => NULL,
					MigrationFormatLib::VERDICT_TO_PLAY, self::VERDICT_UNREADABLE => 'En amont, le contrôle ne dit pas jouée ici l\'étape '.$number.'.'.self::getCauses([$control]),
					self::VERDICT_ELSEWHERE, self::VERDICT_NONE => 'En amont, l\'étape '.$number.' n\'a pas de contrôle que Lime lise ici. L\'étape '.$step['number'].' se lance par quelqu\'un.',
				};

				if($message !== NULL) {
					return ['message' => 'L\'étape ne se joue pas seule. '.$message, 'plan' => ['class' => $line['class'], 'code' => $line['code']]];
				}

			}

			$line = array_column(self::getPlan($steps, $server, $now, $line['waited'], start: $start), NULL, 'number')[$step['number']];

		}

		if($line['class'] === self::PLAN_ALONE) {
			return NULL;
		}

		return [
			'message' => 'L\'étape ne se joue pas seule, le plan la dit '.$line['class'].(($line['code'] !== NULL) ? ' '.$line['code'] : '').'.'.(($line['message'] !== NULL) ? ' '.$line['message'] : ''),
			'plan' => ['class' => $line['class'], 'code' => $line['code']],
		];

	}

	/**
	 * L'arrêt d'une étape qui n'est ni un script, ni ailleurs, ni hors mise en production, ou NULL quand
	 * elle se joue seule : le premier code de PLAN_STOPS qui vaut pour elle.
	 *
	 * La fenêtre passe d'abord, rien ne se fait hors d'elle, pas même un geste. Une étape `php`,
	 * `configure` ou `crontab` d'avant le code s'arrête toujours : la route ne lit que `migration/`, où le
	 * fichier n'arrive qu'avec ce code, et la route d'une ligne de crontab n'existe pas avant lui, sauf sur le bac à
	 * sable, où `getPlan()` a déjà porté une étape `php` ou `configure` après le code (`getMoment()`). Une étape
	 * `secret` y passe `nature` quand le bac à sable la joue seul (`isSecretAlone()`). `condition` passe avant `valeur`, une condition portant toujours sur une
	 * valeur. `irreversible` vient en dernier : il dit qu'il ne manque que l'accord, donc que ni valeur,
	 * ni lecture, ni étape en amont n'est due avant.
	 *
	 * Ce qui reste se joue seul : les étapes que le lecteur dit `alone`, et les lectures (`Écrit : non`)
	 * sans valeur, sans `Si` et sans `Lire avant`. Une valeur qui vient du début du déroulé n'arrête pas
	 * quand `$start` la porte.
	 *
	 * @param array<int, string> $waited par numéro, ce qui fait qu'une étape en amont, directe ou non, retient celle-ci
	 * @return ?array{code: string, message: string}
	 */
	private static function getPlanStop(array $step, ?string $server, string $now, array $waited, ?string $start): ?array {

		$window = self::getRefusalWindow($step, $now);

		foreach(self::PLAN_STOPS as $code) {

			$message = match($code) {
				'pas-avant', 'pas-apres' => (($window['code'] ?? NULL) === $code) ? $window['message'] : NULL,
				'nature' => self::getRefusalNature($step, $server)['message'] ?? NULL,
				'avant-code' => ($step['moment'] === 'avant le code') ? 'L\'étape se joue avant le code, et son fichier n\'arrive sur le serveur qu\'avec ce code.' : NULL,
				'condition' => ($step['condition'] !== NULL) ? 'L\'étape ne se joue que si '.$step['condition']['value'].' '.$step['condition']['operator'].' '.$step['condition']['number'].'.' : NULL,
				'valeur' => self::getPlanValues($step, $start),
				'lire-avant' => ($step['readBefore'] !== NULL) ? 'À lire avant, '.$step['readBefore'] : NULL,
				'apres' => ($waited !== []) ? 'L\'étape suit '.implode(' et ', array_map(fn(int $number, string $reason) => 'l\'étape '.$number.', '.$reason, array_keys($waited), $waited)).'.' : NULL,
				'irreversible' => ($step['irreversible'] !== NULL) ? 'IRREVERSIBLE, '.$step['irreversible'] : NULL,
			};

			if($message !== NULL) {
				return ['code' => $code, 'message' => $message];
			}

		}

		return NULL;

	}

	/**
	 * Ce que l'arrêt `valeur` dit qu'une personne fournit, ou NULL quand rien ne manque.
	 */
	private static function getPlanValues(array $step, ?string $start): ?string {

		$wanted = array_map(fn(string $name) => 'value['.$name.']', array_keys(array_filter($step['values'], fn(array $declared) => $declared['origin'] !== 'debut')));

		if($start === NULL and array_any($step['values'], fn(array $declared) => $declared['origin'] === 'debut')) {
			$wanted[] = 'start=';
		}

		return ($wanted === []) ? NULL : 'L\'étape attend qu\'une personne fournisse '.implode(', ', $wanted).'.';

	}

	/**
	 * Les valeurs que l'étape reçoit au jeu : celles fournies, et pour chaque valeur qui vient du début du
	 * déroulé, l'heure que porte `start=`. `getRefusal()` a refusé avant elle une heure absente ou mal formée.
	 *
	 * @param array<string, string> $values
	 * @return array<string, string>
	 */
	private static function getStarted(array $step, array $values, ?string $start): array {

		foreach($step['values'] as $name => $declared) {

			if($declared['origin'] === 'debut') {
				$values[$name] = $start;
			}

		}

		return $values;

	}

	/**
	 * @return ?array{code: string, message: string}
	 */
	private static function getRefusalNature(array $step, ?string $server = NULL): ?array {

		if(in_array($step['nature'], self::NATURES_PLAYED, TRUE) or self::isSecretAlone($step, $server)) {
			return NULL;
		}

		if($step['nature'] !== 'script') {
			return ['code' => 'nature', 'message' => 'Une étape de nature '.$step['nature'].' se fait à la main.'];
		}

		$scripts = self::getScriptRoute();

		return ['code' => 'nature', 'message' => ($scripts === NULL)
			? 'Cette installation ne joue aucune étape de nature script.'
			: 'Une étape de nature script se joue par '.$scripts.'.'];

	}

	/**
	 * Le moment où ce serveur joue l'étape. Sur le bac à sable, une étape `php` ou `configure` d'avant le code se
	 * joue juste après lui, avant les scripts (décidé le 2026-11-28) : son fichier est alors sur la machine, et
	 * les quelques secondes où le code tourne sans elle sont acceptées.
	 */
	private static function getMoment(array $step, ?string $server): ?string {

		if($server === 'bac à sable' and in_array($step['nature'], ['php', 'configure'], TRUE) and $step['moment'] === 'avant le code') {
			return 'avant les scripts';
		}

		return $step['moment'];

	}

	/**
	 * Une étape `secret` que le bac à sable joue sans personne (décidé le 2026-11-28) : elle ne fait que changer
	 * des lignes de propriété ou de méthode (`Remplace`), sans valeur que quelqu'un tape, sous le compte du site. Son bloc la
	 * joue, avec la copie, `php -l`, le contrôle et la remise de `getBlockSecret()`.
	 */
	public static function isSecretAlone(array $step, ?string $server): bool {

		return (
			$server === 'bac à sable' and
			$step['nature'] === 'secret' and
			$step['replaces'] !== [] and
			$step['values'] === [] and
			($step['account'] ?? self::BLOCK_ACCOUNT) === self::BLOCK_ACCOUNT
		);

	}

	/**
	 * @return array{code: string, message: string}
	 */
	private static function getRefusalServer(array $step): array {
		return ['code' => 'serveur', 'message' => 'L\'étape se joue sur '.implode(', ', $step['servers']).', pas sur ce serveur.'];
	}

	/**
	 * @return ?array{code: string, message: string}
	 */
	private static function getRefusalWindow(array $step, string $now): ?array {

		if($step['notBefore'] !== NULL and $now < $step['notBefore']) {
			return ['code' => 'pas-avant', 'message' => 'L\'étape ne se joue pas avant le '.$step['notBefore'].'.'];
		}

		if($step['notAfter'] !== NULL and $now > $step['notAfter']) {
			return ['code' => 'pas-apres', 'message' => 'L\'étape ne se joue plus après le '.$step['notAfter'].'.'];
		}

		return NULL;

	}

	/**
	 * Pourquoi `play=1` ne joue pas cette étape, ou NULL quand rien ne s'y oppose.
	 *
	 * @param array<string, string> $values les valeurs fournies, par nom
	 * @param ?int $accept le numéro de l'étape irréversible que celui qui lance accepte
	 * @param ?string[] $elsewhere les serveurs du script d'une étape `script` quand sa déclaration le borne à d'autres que celui-ci (`getScriptElsewhere()`) : le refus nomme alors ces serveurs, `data/upgrade` ne le jouerait pas ici
	 * @param ?string $start l'heure de début du déroulé, `AAAA-MM-JJ HH:MM`, seule source d'une valeur qui en vient
	 * @return ?array{code: string, message: string}
	 */
	public static function getRefusal(array $step, ?string $server, string $now, array $values = [], ?int $accept = NULL, ?array $elsewhere = NULL, ?string $start = NULL): ?array {

		if($step['nature'] === 'script' and $elsewhere !== NULL) {
			return self::getRefusalServer(['servers' => $elsewhere] + $step);
		}

		$refusal = self::getRefusalNature($step, $server);

		if($refusal !== NULL) {
			return $refusal;
		}

		if(self::isHere($step, $server) === FALSE) {
			return self::getRefusalServer($step);
		}

		$refusal = self::getRefusalWindow($step, $now);

		if($refusal !== NULL) {
			return $refusal;
		}

		foreach($step['values'] as $name => $declared) {

			if($declared['origin'] === 'debut') {

				if($start === NULL) {
					return ['code' => 'valeur-manquante', 'message' => 'La valeur « '.$name.' » est l\'heure de début du déroulé, que l\'étape attend dans start="AAAA-MM-JJ HH:MM".'];
				}

				if(MigrationFormatLib::isDate($start) === FALSE) {
					return ['code' => 'valeur-forme', 'message' => self::START_REFUSAL];
				}

			} else if(array_key_exists($name, $values) === FALSE) {
				return ['code' => 'valeur-manquante', 'message' => 'La valeur « '.$name.' » se fournit par value['.$name.']=…'];
			}

		}

		foreach($values as $name => $value) {

			if(array_key_exists($name, $step['values']) === FALSE) {
				return ['code' => 'valeur-inconnue', 'message' => 'L\'étape ne déclare pas la valeur « '.$name.' ».'];
			}

			if($step['values'][$name]['origin'] === 'debut') {
				return ['code' => 'valeur-forme', 'message' => 'La valeur « '.$name.' » est l\'heure de début du déroulé, que start= porte, et value['.$name.']= ne la remplace pas.'];
			}

			if(self::isValue($value, TRUE) === FALSE) {
				return ['code' => 'valeur-forme', 'message' => self::VALUE_REFUSAL];
			}

			if(self::isValue($value, self::isSpaced($step, $name)) === FALSE) {
				return ['code' => 'valeur-forme', 'message' => self::VALUE_REFUSAL_SPACE];
			}

		}

		if($step['condition'] !== NULL and ctype_digit($values[$step['condition']['value']]) === FALSE) {
			return ['code' => 'valeur-forme', 'message' => 'La valeur « '.$step['condition']['value'].' » se compare à un nombre, elle s\'écrit en chiffres.'];
		}

		// Hors de la dev, ce qui se perd doit avoir été lu : la règle de `accept=` de `data/upgrade`.
		if($step['irreversible'] !== NULL and $server !== 'dev' and $accept !== $step['number']) {
			return ['code' => 'irreversible', 'message' => 'IRREVERSIBLE, '.$step['irreversible'].' Relancer avec accept='.$step['number'].' pour la jouer.'];
		}

		return NULL;

	}

	/**
	 * Joue une étape que `getRefusal()` admet, puis relance son contrôle. Une étape qui écrit et se dit
	 * déjà jouée ne se rejoue pas. Rien n'est repris ni défait sur un échec : la sortie est rendue telle
	 * quelle à celui qui lance. `launched` dit si la commande de l'étape est partie, quoi qu'il en soit
	 * sorti : faux, rien n'a pu être écrit.
	 *
	 * Avec `$readOnly`, les deux contrôles tournent sous le compte en lecture seule. Un contrôle que la
	 * lecture seule arrête, ou un compte absent, répond ILLISIBLE : rien n'est joué, et le message en
	 * redit la cause. La commande d'une étape qui écrit garde le compte qui écrit. Celle d'une étape
	 * `php` qui dit `Écrit : non` passe sous le compte de lecture : sans personne, rien d'autre ne tient
	 * cette déclaration, et l'étape, qui n'a pas de contrôle, se relance à chaque appel. MySQL qui
	 * l'arrête, et l'étape est en échec. Une étape `configure` qui dit ne rien écrire lance une route
	 * dans son propre processus, que la bascule n'atteint pas : elle garde le compte qui écrit.
	 *
	 * Une crontab ne lance aucune commande : `writeCrontab()` la réécrit. `launched` y dit si `crontab -`
	 * est parti, et reste faux sur chacune de ses gardes.
	 *
	 * Une lecture qui se dit `Bloquant : non` rend un écart là où une autre échouerait sur sa sortie, code
	 * d'erreur compris : `expected` porte sa clé « Attendu », `rendered` sa dernière ligne. Une lecture
	 * n'écrit rien, il n'y a rien à reprendre derrière elle. La lecture seule qui l'arrête reste un échec :
	 * l'étape n'a rien lu.
	 *
	 * Le secret que le bac à sable joue seul (`isSecretAlone()`) passe par son bloc, celui qu'une personne colle
	 * (`getBlock()`), lancé par `runBlock()` : le bloc vérifie le compte et le dossier, copie le secret, le
	 * réécrit, le relit par `php -l` et par le contrôle, et le remet depuis la copie sur un échec.
	 *
	 * @param ?\Closure $run remplace `run()`, pour un test qui ne lance aucun processus
	 * @param ?\Closure $runBlock remplace `runBlock()`, de même
	 * @return array{state: string, verdict: ?string, output: string, message: ?string, launched: bool, expected: ?string, rendered: ?string}
	 */
	public static function play(array $step, string $name, string $server, array $values = [], ?\Closure $run = NULL, bool $readOnly = FALSE, ?\Closure $runBlock = NULL): array {

		$run ??= self::run(...);
		$runBlock ??= self::runBlock(...);
		$result = ['state' => self::STATE_PLAYED, 'verdict' => NULL, 'output' => '', 'message' => NULL, 'launched' => FALSE, 'expected' => NULL, 'rendered' => NULL];

		if($step['condition'] !== NULL and self::isConditionMet($step['condition'], (int)$values[$step['condition']['value']]) === FALSE) {
			return ['state' => self::STATE_SKIPPED, 'message' => $step['otherwise']] + $result;
		}

		$refusal = ($step['nature'] === 'crontab') ? self::getRefusalLime($step) : NULL;

		if($refusal !== NULL) {
			return ['state' => self::STATE_FAILED, 'message' => $refusal] + $result;
		}

		if($step['nature'] === 'crontab' and self::getCrontabLines($step, $server) === []) {
			return ['state' => self::STATE_SKIPPED, 'message' => 'Aucune ligne du bloc ne porte l\'environnement de ce serveur.'] + $result;
		}

		if($step['writes']) {

			$control = self::control($step, $name, $server, $run, readOnly: $readOnly);

			if($control['verdict'] === MigrationFormatLib::VERDICT_DONE) {
				return ['state' => self::STATE_DONE, 'verdict' => $control['verdict']] + $result;
			}

			if($control['verdict'] !== MigrationFormatLib::VERDICT_TO_PLAY) {
				return ['state' => self::STATE_FAILED, 'verdict' => $control['verdict'], 'output' => $control['output'], 'message' => 'Le contrôle ne répond pas, rien n\'a été joué.'.(($control['message'] !== NULL) ? ' '.$control['message'] : '')] + $result;
			}

		}

		if($step['nature'] === 'crontab') {

			$written = self::writeCrontab($step, $server);

			$result['output'] = $written['output'];
			$result['launched'] = $written['launched'];

			if($written['message'] !== NULL) {
				return ['state' => self::STATE_FAILED, 'message' => $written['message']] + $result;
			}

		} else {

			$environment = MigrationFormatLib::ENVIRONMENTS[$server];
			$reading = ($readOnly and $step['writes'] === FALSE);

			$alone = self::isSecretAlone($step, $server);

			$played = $alone ? $runBlock(self::getBlock($step, $name, $server, NULL, LIME_DIRECTORY), self::BLOCK_TIMEOUT) : $run(match($step['nature']) {
				'php' => self::getCommandPhp(self::replace([array_find($step['blocks'], fn(array $block) => $block['role'] === 'jouer')['code']], $values)[0], $environment, $reading),
				'configure' => self::getCommandLime($environment, [$step['route'], ...self::replace($step['arguments'], $values)]),
				// La routine que l'équipe connait sous ce nom, sans argument : toutes les bases des structures
				'migrate' => self::getCommandLime($environment, ['data/migrate']),
			});

			$result['output'] = $played['output'];
			$result['launched'] = TRUE;

			// Arrêté après sa copie, le bloc laisse peut-être le secret réécrit sans l'avoir remis : la phrase nomme la copie
			if($alone and $played['code'] === self::CODE_TIMEOUT) {

				$copy = self::getBlockCopy($played['output']);
				$stopped = 'Le bloc n\'a pas rendu la main en '.self::BLOCK_TIMEOUT.' secondes et a été arrêté, avec ce qu\'il avait lancé';

				return ['state' => self::STATE_FAILED, 'message' => ($copy === NULL) ? $stopped.', avant de copier le secret, qui n\'a pas été touché.' : $stopped.'. Le secret a pu être réécrit sans être relu, sa copie d\'avant est '.$copy.'.'] + $result;

			}

			// Avant le code de sortie : une commande que la lecture seule arrête sort aussi en erreur, et c'est la cause qui se lit.
			if($reading and $step['nature'] === 'php' and self::getReadOnlyMessage($played['output']) !== NULL) {
				return ['state' => self::STATE_FAILED, 'message' => self::READ_ONLY_STEP.' '.self::getReadOnlyMessage($played['output']).' '.self::READ_ONLY_STEP_RETRY] + $result;
			}

			$gap = ['state' => self::STATE_GAP, 'expected' => $step['expected'], 'rendered' => self::getLastLine($played['output'])];

			if($played['code'] !== 0) {
				return $step['blocking']
					? ['state' => self::STATE_FAILED, 'message' => 'La commande est sortie en '.$played['code'].'.'] + $result
					: $gap + ['message' => 'La commande est sortie en '.$played['code'].', la dernière ligne attendue était « '.$step['expected'].' ».'] + $result;
			}

			if($step['stop'] !== NULL and self::isStopped($step['stop'], $played['output'])) {
				return ['state' => self::STATE_STOPPED, 'message' => 'La sortie remplit la condition d\'arrêt de l\'étape.'] + $result;
			}

			if($step['expected'] !== NULL and $gap['rendered'] !== $step['expected']) {
				return ($step['blocking'] ? ['state' => self::STATE_FAILED] : $gap) + ['message' => 'La dernière ligne attendue était « '.$step['expected'].' ».'] + $result;
			}

		}

		if($step['writes']) {

			$control = self::control($step, $name, $server, $run, readOnly: $readOnly);
			$result['verdict'] = $control['verdict'];

			if($result['verdict'] !== MigrationFormatLib::VERDICT_DONE) {
				return ['state' => self::STATE_FAILED, 'message' => 'L\'étape a été jouée et son contrôle ne répond toujours pas '.MigrationFormatLib::VERDICT_DONE.'.'.self::getCauses([$control])] + $result;
			}

		}

		return $result;

	}

	/**
	 * Le geste inverse d'une étape crontab, que `back=1` joue et qu'une personne tape, une fois que
	 * `revenir` a ramené le code d'avant : une ligne posée se retire, une ligne retirée se repose. Les
	 * gardes du jeu restent toutes dues, la ligne du dépôt comprise, lue dans le code ramené. La fenêtre,
	 * l'amont et l'accord ne se rejugent pas : ils disaient quand aller, pas quand revenir.
	 *
	 * Le geste inverse joué ou déjà joué retire la ligne de l'étape de la table du serveur
	 * (`\migration\HistoryLib::deleteStep()`) : ce qu'elle constatait n'est plus vrai.
	 *
	 * @param ?\Closure $before appelée une fois, quand plus rien ne refuse et juste avant le jeu
	 * @return array{refusal: ?array{code: string, message: string}, played: ?array}
	 */
	public static function back(array $step, string $name, string $server, ?\Closure $before = NULL): array {

		if($step['nature'] !== 'crontab') {
			return ['refusal' => ['code' => 'nature', 'message' => 'back=1 ne joue que le geste inverse d\'une étape crontab. Le retour d\'une autre étape se lit dans sa clé Retour.'], 'played' => NULL];
		}

		if(self::isHere($step, $server) === FALSE) {
			return ['refusal' => self::getRefusalServer($step), 'played' => NULL];
		}

		if($before !== NULL) {
			$before();
		}

		$played = self::play(self::getBack($step), $name, $server);

		if(in_array($played['state'], [self::STATE_PLAYED, self::STATE_DONE], TRUE)) {
			\migration\HistoryLib::deleteStep($server, $name, $step['number']);
		}

		return ['refusal' => NULL, 'played' => $played];

	}

	/**
	 * L'étape crontab qui défait celle-ci : les mêmes lignes, le geste inverse.
	 */
	public static function getBack(array $step): array {
		return ['gesture' => ($step['gesture'] === 'poser') ? 'retirer' : 'poser'] + $step;
	}

	/**
	 * Les lignes du bloc qui lancent le Lime de cette installation dans l'environnement de ce serveur,
	 * blancs réduits : une étape `production, dev` ne pose jamais en dev la ligne `-e prod`.
	 *
	 * @return list<string>
	 */
	public static function getCrontabLines(array $step, string $server): array {

		$environment = MigrationFormatLib::ENVIRONMENTS[$server] ?? NULL;
		$block = array_find($step['blocks'], fn(array $block) => $block['role'] === 'jouer');
		$lines = [];

		foreach(explode("\n", $block['code'] ?? '') as $text) {

			if($environment !== NULL and self::isCrontabHere($text, $environment)) {
				$lines[] = CrontabLib::normalize($text);
			}

		}

		return array_values(array_unique($lines));

	}

	/**
	 * Vrai quand la ligne lance le Lime de cette installation dans cet environnement. Le lecteur admet aussi
	 * le Lime de l'autre dépôt (`MigrationFormatLib::CRONTAB`), et un compte qui possède les deux clones
	 * porte leurs deux crontabs dans la sienne : une ligne de l'autre ne se pose, ne se retire ni ne se
	 * compte jamais ici. La seule borne d'un retrait est que le dépôt ne porte plus la ligne, ce que toute
	 * ligne de l'autre dépôt remplit.
	 */
	private static function isCrontabHere(string $text, string $environment): bool {

		return (
			preg_match(MigrationFormatLib::CRONTAB, $text, $match) === 1 and
			$match[1] === $environment and
			CrontabLib::isLime($text)
		);

	}

	/**
	 * Pourquoi l'étape ne se joue pas ici, ou NULL : une ligne du bloc, quel que soit son environnement,
	 * lance le Lime d'une autre installation. Un fichier de `migration/` ne se joue que dans le dépôt qui
	 * le porte, une telle ligne est donc une coquille, que ce jeu refuse au lieu de la laisser de côté :
	 * passée sous silence, la ligne voulue ne serait jamais posée.
	 */
	private static function getRefusalLime(array $step): ?string {

		$block = array_find($step['blocks'], fn(array $block) => $block['role'] === 'jouer');

		foreach(explode("\n", $block['code'] ?? '') as $text) {

			if(preg_match(MigrationFormatLib::CRONTAB, $text) === 1 and CrontabLib::isLime($text) === FALSE) {
				return 'La ligne « '.CrontabLib::normalize($text).' » lance un autre lime.php que '.CrontabLib::getLime().', celui de cette installation. Rien n\'est posé ni retiré.';
			}

		}

		return NULL;

	}

	/**
	 * Le contrôle d'une étape crontab, lu dans la crontab du compte : une pose est jouée quand chacune
	 * de ses lignes est une ligne active, un retrait quand aucune ne l'est. Sans ligne pour ce serveur,
	 * rien n'y reste à faire. Une ligne d'une autre installation rend le contrôle illisible (`getRefusalLime()`).
	 * Le compte passe avant toute lecture (`CrontabLib::getRefusalAccount()`). La crontab lue ne sort
	 * pas d'ici : le verdict ne compte que les lignes du bloc.
	 *
	 * @return array{verdict: string, output: string, message: ?string}
	 */
	private static function controlCrontab(array $step, string $server): array {

		$refusal = self::getRefusalLime($step);

		if($refusal !== NULL) {
			return ['verdict' => self::VERDICT_UNREADABLE, 'output' => '', 'message' => $refusal];
		}

		$lines = self::getCrontabLines($step, $server);

		if($lines === []) {
			return ['verdict' => MigrationFormatLib::VERDICT_DONE, 'output' => MigrationFormatLib::VERDICT_DONE.', aucune ligne pour ce serveur'."\n", 'message' => NULL];
		}

		$refusal = CrontabLib::getRefusalAccount($step['account']);

		if($refusal !== NULL) {
			return ['verdict' => self::VERDICT_UNREADABLE, 'output' => '', 'message' => $refusal];
		}

		$crontab = CrontabLib::read();

		if($crontab === NULL) {
			return ['verdict' => self::VERDICT_UNREADABLE, 'output' => '', 'message' => 'La crontab de ce compte ne se lit pas dans le délai ou la taille de crontab -l.'];
		}

		$left = self::getCrontabLeft($step, $lines, CrontabLib::getLines($crontab));

		if($left === []) {
			return ['verdict' => MigrationFormatLib::VERDICT_DONE, 'output' => MigrationFormatLib::VERDICT_DONE."\n", 'message' => NULL];
		}

		return ['verdict' => MigrationFormatLib::VERDICT_TO_PLAY, 'output' => MigrationFormatLib::VERDICT_TO_PLAY.', '.count($left).' '.(($step['gesture'] === 'poser') ? 'à poser' : 'à retirer')."\n", 'message' => NULL];

	}

	/**
	 * Les lignes de l'étape qui restent à jouer : absentes des lignes actives pour une pose, présentes
	 * pour un retrait.
	 *
	 * @param list<string> $lines
	 * @param list<string> $active
	 * @return list<string>
	 */
	private static function getCrontabLeft(array $step, array $lines, array $active): array {

		return array_values(array_filter($lines, fn(string $line) => in_array($line, $active, TRUE) === ($step['gesture'] === 'retirer')));

	}

	/**
	 * Pose ou retire les lignes de ce serveur. Rien ne s'écrit tant qu'une garde refuse : une pose dont
	 * une ligne manque à `main/main/conf/crontab/<environnement>` du code en place, ou un retrait dont une
	 * ligne y est encore, puisqu'une coquille du fichier de migration tournerait sinon chaque heure en
	 * échec ; le verrou du compte tenu par un autre jeu ; une crontab sans aucune ligne du Lime de cette
	 * installation pour cet environnement, qui n'est donc pas la sienne ; une crontab qui change entre la
	 * lecture et l'écriture, relue juste avant `crontab -`. Le compte n'est pas relu ici : `play()` passe d'abord par
	 * `controlCrontab()`, qui refuse root et tout compte autre que celui du clone avant toute lecture.
	 *
	 * Le contenu écrit est la crontab lue, à l'octet, plus les lignes absentes ou moins les lignes actives
	 * égales : jamais un fichier du dépôt. Après l'écriture, les lignes actives hors du bloc doivent être
	 * celles d'avant. Un écart n'est pas défait : l'étape sort en échec, et la crontab se relit à la main.
	 *
	 * La sortie porte les lignes du bloc, déjà publiques au dépôt, le nombre de lignes actives avant et
	 * après, et si les lignes actives hors du bloc sont restées les mêmes, jamais la crontab ni son empreinte.
	 *
	 * @return array{launched: bool, output: string, message: ?string}
	 */
	private static function writeCrontab(array $step, string $server): array {

		$environment = MigrationFormatLib::ENVIRONMENTS[$server];
		$posing = ($step['gesture'] === 'poser');
		$lines = self::getCrontabLines($step, $server);
		$refuse = fn(string $message) => ['launched' => FALSE, 'output' => '', 'message' => $message.' Rien n\'a été écrit.'];

		$repository = CrontabLib::getRepository($environment);

		if($repository === NULL) {
			return $refuse('Le fichier main/main/conf/crontab/'.$environment.' du code en place ne se lit pas.');
		}

		$listed = CrontabLib::getLines($repository);

		foreach($lines as $line) {

			if($posing and in_array($line, $listed, TRUE) === FALSE) {
				return $refuse('La ligne « '.$line.' » n\'est pas dans main/main/conf/crontab/'.$environment.' du code en place, elle ne se pose pas.');
			}

			if($posing === FALSE and in_array($line, $listed, TRUE)) {
				return $refuse('La ligne « '.$line.' » est encore dans main/main/conf/crontab/'.$environment.' du code en place, elle ne se retire pas.');
			}

		}

		$lock = CrontabLib::lock();

		if($lock === NULL) {
			return $refuse('Un autre jeu tient le verrou de la crontab de ce compte.');
		}

		try {

			$before = CrontabLib::read();

			if($before === NULL) {
				return $refuse('La crontab de ce compte ne se lit pas dans le délai ou la taille de crontab -l.');
			}

			$active = CrontabLib::getLines($before);

			if(array_any($active, fn(string $line) => self::isCrontabHere($line, $environment)) === FALSE) {
				return $refuse('La crontab de ce compte ne porte aucune ligne du Lime de cette installation pour l\'environnement '.$environment.', ce n\'est pas la sienne.');
			}

			$content = $posing ? self::addCrontab($before, self::getCrontabLeft($step, $lines, $active)) : self::removeCrontab($before, $lines);

			if(CrontabLib::read() !== $before) {
				return $refuse('La crontab a changé entre sa lecture et l\'écriture.');
			}

			$written = CrontabLib::write($content);
			$after = CrontabLib::read();

		} finally {
			CrontabLib::unlock($lock);
		}

		$output = ($posing ? 'Ligne posée dans la crontab' : 'Ligne retirée de la crontab')."\n";

		foreach($lines as $line) {
			$output .= '  '.$line."\n";
		}

		// Le reste se compare ici et seule la réponse sort : une empreinte de toute la crontab, publiée au journal,
		// laisserait retrouver par force brute un identifiant court posé à la main dans une ligne
		$kept = ($after === NULL) ? NULL : (array_values(array_diff(CrontabLib::getLines($after), $lines)) === array_values(array_diff($active, $lines)));

		$output .= 'Lignes actives de la crontab, '.count($active).' avant le jeu, '.(($after === NULL) ? '?' : count(CrontabLib::getLines($after))).' après.'."\n";
		$output .= match($kept) {
			TRUE => 'Les lignes actives hors du bloc sont celles d\'avant le jeu.',
			FALSE => 'Les lignes actives hors du bloc ne sont plus celles d\'avant le jeu.',
			NULL => 'Les lignes actives hors du bloc ne sont pas comparées, la crontab n\'a pas pu être relue.',
		}."\n";

		$played = ['launched' => TRUE, 'output' => $output, 'message' => NULL];

		if($written === FALSE) {
			return ['message' => 'crontab - est sorti en erreur, et cron garde alors la crontab d\'avant.'] + $played;
		}

		if($after === NULL) {
			return ['message' => 'La crontab ne se relit pas après l\'écriture.'] + $played;
		}

		if($kept === FALSE) {
			return ['message' => 'Les lignes actives hors du bloc ne sont plus celles d\'avant le jeu. Rien n\'est défait, la crontab se relit à la main.'] + $played;
		}

		return $played;

	}

	/**
	 * La crontab lue, finie par un saut de ligne, suivie des lignes à poser.
	 *
	 * @param list<string> $lines
	 */
	private static function addCrontab(string $crontab, array $lines): string {

		if($crontab !== '' and str_ends_with($crontab, "\n") === FALSE) {
			$crontab .= "\n";
		}

		foreach($lines as $line) {
			$crontab .= $line."\n";
		}

		return $crontab;

	}

	/**
	 * La crontab lue sans les lignes actives égales à celles du bloc, tout le reste à l'octet, finie par un
	 * saut de ligne.
	 *
	 * @param list<string> $lines
	 */
	private static function removeCrontab(string $crontab, array $lines): string {

		$kept = implode("\n", array_filter(explode("\n", $crontab), fn(string $text) => in_array(CrontabLib::normalize($text), $lines, TRUE) === FALSE));

		return ($kept === '' or str_ends_with($kept, "\n")) ? $kept : $kept."\n";

	}

	/**
	 * Une sortie json qui ne se lit pas arrête : on ne sait pas dire qu'elle est saine.
	 */
	public static function isStopped(array $stop, string $output): bool {

		if($stop['kind'] === 'sortie-contient') {
			return str_contains($output, $stop['text']);
		}

		$json = json_decode($output, TRUE) ?? json_decode(self::getLastLine($output), TRUE);

		if(is_array($json) === FALSE) {
			return TRUE;
		}

		foreach($stop['keys'] as $key) {

			$value = $json;

			foreach(explode('.', $key) as $part) {
				$value = is_array($value) ? ($value[$part] ?? NULL) : NULL;
			}

			$stopped = match($stop['kind']) {
				'json-non-vide' => ($value !== NULL and $value !== [] and $value !== '' and $value !== 0 and $value !== FALSE),
				'json-positif' => (is_numeric($value) === FALSE or $value > 0),
			};

			if($stopped) {
				return TRUE;
			}

		}

		return FALSE;

	}

	public static function isConditionMet(array $condition, int $value): bool {

		return match($condition['operator']) {
			'>' => $value > $condition['number'],
			'>=' => $value >= $condition['number'],
			'=' => $value === $condition['number'],
			'!=' => $value !== $condition['number'],
			'<' => $value < $condition['number'],
			'<=' => $value <= $condition['number'],
		};

	}

	/**
	 * TRUE quand le script de ce nom dit sa base au niveau, NULL quand aucun script ne porte ce nom ou
	 * qu'il ne se lit pas, et aussi quand aucun observateur ne répond à l'événement `checkScript`, celui
	 * d'une installation qui ne porte aucun script. L'observateur ne lance qu'un `check()`, qui ne fait que
	 * lire : un contrôle peut donc l'appeler.
	 *
	 * @param ?string[] $directories les dossiers où chercher le script, pour un test ; ceux de l'installation sinon
	 */
	public static function checkScript(string $name, ?array $directories = NULL): ?bool {

		try {
			return self::notify('checkScript', $name, $directories)[0] ?? NULL;
		} catch(\Throwable) {
			return NULL;
		}

	}

	/**
	 * Lance `lime.php` avec ces arguments, sans shell, et rend son code de sortie avec ce qu'il a imprimé,
	 * erreurs comprises. Le binaire et le script sont écrits ici, aucun appelant ne les choisit. Le processus
	 * garde l'environnement de qui lance la commande.
	 *
	 * Sans `$timeout`, aucun délai : couper une migration en cours est pire que l'attendre. Avec, la commande
	 * s'arrête à l'échéance, avec ce qu'elle a lancé (`wait()`), et le code rendu est CODE_TIMEOUT.
	 *
	 * L'entrée du processus est vide. `$input` est une prise de test : aucun appelant du produit ne le
	 * passe, il sert au test de la route pour poser un texte sur l'entrée de `data/migration stdin=1`
	 * sans lancer lui-même un processus. Il passe par un fichier temporaire et non par un tube, qu'un
	 * processus qui ne lit pas son entrée laisserait plein, l'écriture en attente. Un fichier qui ne
	 * s'écrit pas rend le code 255 et le dit, plutôt qu'une entrée vide.
	 *
	 * @param string[] $arguments ce qui suit `lime.php`, de `-e` à la route ou au code
	 * @param ?string $input pour un test, le texte posé sur l'entrée du processus
	 * @param ?int $timeout la borne, en secondes
	 * @return array{code: int, output: string}
	 */
	public static function run(array $arguments, ?string $input = NULL, ?int $timeout = NULL): array {

		$source = '/dev/null';

		if($input !== NULL) {

			$source = tempnam(sys_get_temp_dir(), 'migration-entree-');

			if($source === FALSE) {
				return ['code' => 255, 'output' => 'Le fichier de l\'entrée n\'a pas pu être créé dans le dossier temporaire.'."\n"];
			}

			if(file_put_contents($source, $input) !== strlen($input)) {
				unlink($source);
				return ['code' => 255, 'output' => 'Le fichier de l\'entrée n\'a pas pu être écrit dans le dossier temporaire.'."\n"];
			}

		}

		try {

			$process = proc_open([...self::getTimeoutPrefix($timeout), PHP_BINARY, LIME_DIRECTORY.'/framework/lime.php', ...array_values($arguments)], [0 => ['file', $source, 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, LIME_DIRECTORY);

			if(is_resource($process) === FALSE) {
				return ['code' => 255, 'output' => ''];
			}

			return self::wait($process, $pipes[1], $timeout);

		} finally {

			if($input !== NULL) {
				unlink($source);
			}

		}

	}

	/**
	 * Lance un bloc de `getBlock()` par bash, sans terminal ni entrée, et rend son code de sortie avec ce qu'il a
	 * imprimé, comme `run()`, sa borne comprise. Le bloc vérifie lui-même son compte et entre dans son dossier.
	 * `controlShell()` y lance aussi un contrôle bash seul, dans le dossier de l'application.
	 *
	 * @param ?int $timeout la borne, en secondes
	 * @return array{code: int, output: string}
	 */
	public static function runBlock(string $block, ?int $timeout = NULL): array {

		$process = proc_open([...self::getTimeoutPrefix($timeout), '/bin/bash', '-c', $block], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, LIME_DIRECTORY);

		if(is_resource($process) === FALSE) {
			return ['code' => 255, 'output' => ''];
		}

		return self::wait($process, $pipes[1], $timeout);

	}

	/**
	 * Ce qui précède la commande quand elle a une borne : `timeout`, qui prend son propre groupe de processus, que
	 * son SIGTERM atteint en entier. Il reste borné quand celui qui l'a lancé meurt : un contrôle que l'exécutant de
	 * Mycelium laisse orphelin en tuant `data/migration` s'arrête au plus TIMEOUT_KILL secondes après sa borne, et
	 * rend alors le verrou du clone, hérité. Un descendant qui ignore SIGTERM survit au SIGKILL de `timeout`, qui ne
	 * vise que la commande, et garde le verrou : `wait()` le tue, sauf quand la route qui l'attendait est morte. Un
	 * descendant sorti du groupe par setsid survit aux deux.
	 * La commande reste un tableau, que `proc_open()` lance sans shell.
	 *
	 * @return string[]
	 */
	private static function getTimeoutPrefix(?int $timeout): array {
		return ($timeout === NULL) ? [] : ['timeout', '-k', (string)self::TIMEOUT_KILL, (string)$timeout];
	}

	/**
	 * Ce qu'a imprimé le processus de `run()` ou de `runBlock()`, et son code de sortie. Sans borne, la lecture
	 * attend la fin de la sortie. Avec, elle s'arrête au plus TIMEOUT_KILL + TIMEOUT_WAIT secondes après la
	 * borne : le SIGKILL de `timeout` n'atteint que la commande qu'il lance (coreutils de Rust, mesuré sous
	 * Ubuntu 26.04), et un enfant qui a ignoré SIGTERM garderait la sortie, et le verrou, sans fin. Le groupe
	 * de `timeout` est alors tué, et ce qu'il avait imprimé est rendu.
	 *
	 * Le délai se lit sur 124 ou 137 une fois la borne passée, ou sur cette mise à mort ; un code de la commande
	 * elle-même, rendu avant la borne, reste le sien.
	 *
	 * @param resource $process
	 * @param resource $pipe
	 * @return array{code: int, output: string}
	 */
	private static function wait($process, $pipe, ?int $timeout): array {

		if($timeout === NULL) {

			$output = stream_get_contents($pipe);
			fclose($pipe);

			return ['code' => proc_close($process), 'output' => $output];

		}

		stream_set_blocking($pipe, FALSE);

		$start = hrtime(TRUE);
		$deadline = $start + ($timeout + self::TIMEOUT_KILL + self::TIMEOUT_WAIT) * 1000000000;
		$pid = proc_get_status($process)['pid'];
		$output = '';
		$code = NULL;
		$killed = FALSE;

		// Jusqu'à la fin de la sortie et du processus, que `timeout` suit de près
		while(feof($pipe) === FALSE or $code === NULL) {

			if(hrtime(TRUE) >= $deadline) {
				// 9 est SIGKILL, dont la constante n'existe qu'avec l'extension pcntl. Le numéro du groupe n'est pas
				// libre tant que `timeout` n'a pas été attendu ou qu'un membre du groupe vit. Un descendant sorti du
				// groupe par setsid, qui tient la sortie, survit : le groupe vide, son numéro peut être repris entre la
				// fin de `timeout` et ce signal par un autre chef de groupe du même compte, que ce signal tuerait.
				posix_kill(-$pid, 9);
				$killed = TRUE;
				break;
			}

			if(feof($pipe)) {
				usleep(20000);
			} else {

				$read = [$pipe];
				$write = NULL;
				$except = NULL;

				if(stream_select($read, $write, $except, 0, 200000) > 0) {
					$output .= (string)fread($pipe, 65536);
				}

			}

			// La sortie peut se fermer avant la fin du processus, ou après : le code se lit dès qu'il a fini
			if($code === NULL) {

				$status = proc_get_status($process);

				if($status['running'] === FALSE) {
					$code = $status['signaled'] ? 128 + $status['termsig'] : $status['exitcode'];
				}

			}

		}

		fclose($pipe);
		proc_close($process);

		$elapsed = (hrtime(TRUE) - $start) / 1000000000;

		if($killed or ($elapsed >= $timeout and in_array($code, self::TIMEOUT_CODES, TRUE))) {
			return ['code' => self::CODE_TIMEOUT, 'output' => $output];
		}

		return ['code' => $code, 'output' => $output];

	}

	/**
	 * La commande de Lime d'une installation : par son chemin absolu, elle se lance de n'importe quel dossier.
	 */
	public static function getLime(?string $folder): string {
		return 'php '.(($folder === NULL) ? '' : $folder.'/').'framework/lime.php';
	}

	/**
	 * Pourquoi l'étape n'a pas de bloc pour l'exécutant de Mycelium, ou NULL. Il l'écrit en 0600 sous `$account`,
	 * le compte qui lance la route, et personne ne lit ce fichier avant de le lancer : ni lecture, ni accord, ni
	 * root n'y passent, ni un compte du bloc autre que `$account`, celui d'une étape sans clé Compte compris
	 * (`BLOCK_ACCOUNT`), qui ne lirait pas le fichier.
	 */
	public static function getRefusalExecutor(array $step, ?string $account): ?string {

		$blockAccount = $step['account'] ?? self::BLOCK_ACCOUNT;

		if($step['irreversible'] !== NULL or $step['readBefore'] !== NULL or $blockAccount === 'root' or $blockAccount !== $account) {
			return 'L\'étape demande une lecture, un accord, le compte root ou un compte autre que celui du clone, que le fichier de l\'exécutant ne porte pas.';
		}

		return NULL;

	}

	/**
	 * Le bloc qu'une personne colle dans un terminal pour faire une étape, ou NULL pour un geste, qui n'en a
	 * pas : un sous-shell qui vérifie le compte, la machine quand elle est donnée, entre dans `$folder`, relit
	 * le contrôle et sort sans rien changer sur DEJA JOUEE, joue, relit, et finit par une ligne `VERDICT :
	 * reussi…`, `VERDICT : en attente…` ou `VERDICT : echec…`. La carte de Mycelium et le fichier que
	 * l'exécutant écrit pour son terminal lisent le même texte, que seule cette méthode écrit.
	 *
	 * Une étape `php` ou `configure` d'après le code, et une `crontab`, passent par `play=1` de la route, qui
	 * lit son fichier dans `migration/` et l'inscrit dans la table du serveur. Avant le code, ce fichier n'est
	 * pas sur la machine : contrôle et jeu sont écrits dans le bloc, comme pour les natures que la route ne
	 * joue pas. Une étape `système` ou `mysql` est relue par son contrôle, ou par sa clé « Attendu », dans un
	 * fichier daté (`controlled`) ; sans eux, le verdict ne dit que le code de sortie, non contrôlé.
	 *
	 * Le code d'un bloc entre dans le terminal par un document en ligne entre apostrophes, que le shell ne
	 * relit pas. Une valeur est demandée dans le bloc, sans écho pour un secret et une étape mysql, qui
	 * portent des clés et des mots de passe, et passe la forme de `VALUE` avant tout usage. Une valeur de
	 * secret n'entre jamais dans un texte du shell : PHP la lit dans son environnement et l'écrit lui-même.
	 * Aucune valeur sans écho n'entre dans les arguments d'une commande, que la liste des processus montre à
	 * tout compte : le code sql passe par l'entrée de mysql, un contrôle php, seul langage du contrôle
	 * d'un secret, n'emploie aucune valeur (`controle-valeur` du format), et une valeur sans écho n'est
	 * reprise que par une étape qui la tape sans écho à son tour (`valeur-sans-echo` du format).
	 *
	 * Hors déroulé, sur un serveur qui garde ses lignes (`\migration\HistoryLib::isKept()`), un bloc qui joue
	 * lui-même finit par `declare=1 way=terminal`, qui inscrit son étape au registre du serveur comme `play=1`
	 * inscrit une étape de la route. La carte de Mycelium se range sur ce registre, que le relevé suivant lui
	 * rapporte. Sur A JOUER, un bloc qui relit son contrôle dément d'abord la déclaration que le registre porterait
	 * de l'étape (`getBlockDenialCommand()`), dans un déroulé comme hors de lui.
	 *
	 * Dans un déroulé, un bloc qui finit en échec le dit aussi à l'exécutant, qui compte les échecs de l'étape
	 * (`getBlockFailure()`) : sans cela, ni l'exécutant ni Mycelium ne sauraient qu'un bloc a échoué.
	 *
	 * @param string $server le serveur, dans les mots de la clé « Serveurs »
	 * @param ?string $machine le `hostname -s` de la machine, vérifié avant que rien ne soit lancé
	 * @param string $folder le dossier de l'application sur cette machine
	 * @param ?string $resume la reprise de l'exécutant, lancée sur reussi comme sur déjà fait : son code de sortie donne la dernière ligne
	 * @param bool $declaration le bloc se colle hors de tout déroulé, et déclare son étape quand il la joue lui-même ; une reprise la déclare déjà
	 */
	public static function getBlock(array $step, string $name, string $server, ?string $machine, string $folder, ?string $resume = NULL, bool $declaration = FALSE): ?string {

		if($step['nature'] === 'geste') {
			return NULL;
		}

		$account = $step['account'] ?? self::BLOCK_ACCOUNT;
		$environment = MigrationFormatLib::ENVIRONMENTS[$server];

		$lines = self::getBlockGuards($account, $name, $machine, $folder);

		$route = self::isBlockRoute($step);
		$declared = ($declaration and $resume === NULL and self::isBlockDeclared($step, $server));

		$failure = ($declared === FALSE and $resume !== NULL and preg_match(self::BLOCK_RESUME, $resume, $match) === 1) ? $match[1].' echec '.$match[2] : NULL;

		if($declared) {
			$resume = self::getBlockDeclarationCommand($step, $name, $environment, $folder);
		} else if($resume !== NULL and self::isBlockReread($step)) {
			// La reprise déclare l'étape par `declare=1`, qui refuserait `compte` un contrôle que seul ce bloc relit
			$resume .= ' relu=1';
		}

		// La commande qui suit une étape jouée sous root part sous le compte du site : l'exécutant refuse de reprendre sous
		// root (`getRefusalAccount()`), et une déclaration rejoue un contrôle de l'application, qui laisserait sous root
		// des caches que www-data ne pourrait plus réécrire
		if($resume !== NULL and $account === 'root') {
			$resume = 'runuser -u '.self::BLOCK_ACCOUNT.' -- '.$resume;
		}

		// Sous le même compte que la reprise : l'exécutant écrit son état sous le compte du clone
		if($failure !== NULL and $account === 'root') {
			$failure = 'runuser -u '.self::BLOCK_ACCOUNT.' -- '.$failure;
		}

		$fail = ($failure === NULL) ? self::BLOCK_FAILED : self::BLOCK_FAILED_COUNTED;

		if($step['nature'] === 'script') {
			$body = self::getBlockScript($step, $name, $server, $folder, $resume, $fail);
		} else if($route) {
			$body = self::getBlockRoute($step, $name, $server, $environment, $folder, $resume, $fail);
		} else {
			$body = self::getBlockEmbedded($step, $environment, $folder, $account, $resume, $declared, self::getBlockDenialCommand($step, $name, $server, $environment, $folder), $fail);
		}

		// La fonction suit `set +xa`, avant les gardes, qui ne l'emploient pas
		if($failure !== NULL) {
			array_splice($lines, 1, 0, [self::getBlockFailure($failure)]);
		}

		return implode("\n", ['(', ...$lines, ...$body, ')']);

	}

	/**
	 * La fonction d'un bloc du déroulé qui écrit une ligne d'échec puis la dit à l'exécutant
	 * (`ExecutorLib::noteFailure()`). Seuls l'emploient les échecs du jeu, du contrôle et de la copie ou de la remise
	 * d'un secret, que ce fichier écrit par `BLOCK_FAILED_COUNTED` : un échec où rien n'est lancé (compte, machine,
	 * dossier, forme d'une valeur, heure de début, condition) ne dit rien de l'étape, et ne se compte pas ; l'échec
	 * de la reprise non plus, que l'exécutant a déjà dit (`BLOCK_RESUME_FAILED`). Le code d'une étape, dans un
	 * document en ligne, n'est jamais réécrit.
	 *
	 * La commande ne change rien à l'issue du bloc : sa sortie est jetée, son code ignoré, l'`exit 1` qui suit reste.
	 * Elle ne reçoit que la ligne VERDICT, qu'écrit ce fichier, jamais une valeur tapée.
	 *
	 * @param string $failure la commande `echec` de l'exécutant, sans son verdict
	 */
	private static function getBlockFailure(string $failure): string {
		return 'verdict_echec() { echo "VERDICT : echec, $1"; '.$failure.' "verdict=VERDICT : echec, $1" < /dev/null > /dev/null 2>&1 || true; }';
	}

	/**
	 * La déclaration seule d'une étape que son bloc déclare hors déroulé (`getBlock()`) mais rejouerait, faute d'un
	 * contrôle qu'une machine lise : une étape déjà jouée se déclare faite sans être jouée une seconde fois. Elle
	 * vérifie le compte, la machine et le dossier comme le bloc, et finit par la même ligne VERDICT. NULL quand le bloc
	 * relit son étape avant de la jouer, quand l'étape n'écrit rien et ne change donc rien à être jouée de nouveau, ou
	 * quand le bloc ne la déclare pas.
	 *
	 * @param string $server le serveur, dans les mots de la clé « Serveurs »
	 */
	public static function getBlockDeclaration(array $step, string $name, string $server, ?string $machine, string $folder): ?string {

		if(
			$step['nature'] === 'geste' or
			self::isBlockDeclared($step, $server) === FALSE or
			self::getBlockControl($step) !== NULL or
			$step['writes'] === FALSE
		) {
			return NULL;
		}

		$account = $step['account'] ?? self::BLOCK_ACCOUNT;
		$command = self::getBlockDeclarationCommand($step, $name, MigrationFormatLib::ENVIRONMENTS[$server], $folder);

		// Comme après le jeu dans `getBlock()` : la déclaration écrit au registre par l'application, qui laisserait sous
		// root des caches que www-data ne pourrait plus réécrire
		if($account === 'root') {
			$command = 'runuser -u '.self::BLOCK_ACCOUNT.' -- '.$command;
		}

		return implode("\n", ['(', ...self::getBlockGuards($account, $name, $machine, $folder), ...self::getBlockResume($command, TRUE, FALSE), ')']);

	}

	/**
	 * Les premières lignes d'un bloc : le compte, la machine quand elle est donnée, puis le dossier.
	 *
	 * @return string[]
	 */
	private static function getBlockGuards(string $account, string $name, ?string $machine, string $folder): array {

		// Écrits nus dans le bloc, ils ne portent rien qu'un shell lirait autrement
		if(
			preg_match(MigrationFormatLib::ACCOUNT, $account) !== 1 or
			preg_match(self::NAME_CORPUS, $name) !== 1 or
			preg_match(self::BLOCK_FOLDER, $folder) !== 1 or
			($machine !== NULL and preg_match(self::BLOCK_MACHINE, $machine) !== 1)
		) {
			throw new \Exception('Le compte, le fichier, la machine ou le dossier du bloc porte un caractère qu\'un shell lirait.');
		}

		$lines = [
			// Collé, le bloc est un sous-shell du terminal : sous `set -x`, une valeur serait imprimée, et sous `set -a`, exportée à chaque commande
			'set +xa',
			'id -un | grep -qx '.$account.' || { echo "MAUVAIS COMPTE, attendu '.$account.'"; exit 1; }',
		];

		if($machine !== NULL) {
			$lines[] = 'hostname -s | grep -qx '.$machine.' || { echo "VERDICT : echec, cette machine n\'est pas '.$machine.', rien n\'est lancé"; exit 1; }';
		}

		$lines[] = 'cd '.$folder.' || { echo "VERDICT : echec, '.$folder.' manque sur cette machine, rien n\'est lancé"; exit 1; }';

		return $lines;

	}

	/**
	 * Une étape que `play=1` de la route joue et inscrit : une crontab, et du php ou un configure d'après le code.
	 */
	private static function isBlockRoute(array $step): bool {
		return ($step['nature'] === 'crontab' or (in_array($step['nature'], ['php', 'configure'], TRUE) and $step['moment'] !== 'avant le code'));
	}

	/**
	 * Une étape que son bloc déclare quand il la joue lui-même, sur un serveur qui garde ses lignes. Une étape script
	 * est constatée par `data/upgrade`, que `declare=1` refuse. Une étape sous condition peut finir sans objet, ce
	 * qu'une déclaration inscrirait comme une étape jouée.
	 */
	private static function isBlockDeclared(array $step, string $server): bool {
		return (
			self::isBlockRoute($step) === FALSE and
			$step['nature'] !== 'script' and
			$step['condition'] === NULL and
			\migration\HistoryLib::isKept($server)
		);
	}

	/**
	 * La déclaration qui finit le bloc. `relu=1` y dit que le bloc vient de relire sous le compte de l'étape un
	 * contrôle que `declare=1` ne relit pas (`isBlockReread()`, `attemptDeclaration()`). `getBlockDeclaration()`, qui
	 * ne relit rien, n'existe pas pour une étape dont le bloc relit le contrôle.
	 */
	private static function getBlockDeclarationCommand(array $step, string $name, string $environment, string $folder): string {
		return self::getLime($folder).' -e '.$environment.' data/migration file='.$name.' step='.$step['number'].' declare=1 way=terminal'.(self::isBlockReread($step) ? ' relu=1' : '');
	}

	/**
	 * Le démenti que le bloc lance quand il lit A JOUER, avant de jouer, ou NULL : une déclaration de l'étape que le
	 * serveur porterait ne tient plus contre son contrôle. Seul le bloc relit un contrôle bash ou sql sous le compte de
	 * l'étape (`isBlockReread()`), et `declare=1` dément de lui-même celui qu'il relit (`attemptDeclaration()`). Elle part
	 * sous le compte du site, comme la déclaration qui finit le bloc.
	 */
	private static function getBlockDenialCommand(array $step, string $name, string $server, string $environment, string $folder): ?string {

		if(self::isBlockDeclared($step, $server) === FALSE or self::isBlockReread($step) === FALSE) {
			return NULL;
		}

		$command = self::getLime($folder).' -e '.$environment.' data/migration file='.$name.' step='.$step['number'].' declare=1 deny=1 way=terminal';

		return ((($step['account'] ?? self::BLOCK_ACCOUNT) === 'root') ? 'runuser -u '.self::BLOCK_ACCOUNT.' -- ' : '').$command;

	}

	/**
	 * Le bloc relit lui-même un contrôle bash ou sql de l'étape, que `control()` ne lance pas, avant de lancer la
	 * commande qui le suit : sur tout autre verdict que DEJA JOUEE, avant le jeu ou après, il sort sans la lancer
	 * (`getBlockEmbedded()`). Une étape de la route ou un script n'ont pas de contrôle relu par le bloc, et une étape
	 * sous condition lance cette commande aussi quand elle finit sans objet, sans rien avoir relu.
	 */
	public static function isBlockReread(array $step): bool {

		$read = self::getBlockControl($step);

		return (
			$read !== NULL and
			$read['language'] !== 'php' and
			$step['nature'] !== 'script' and
			$step['condition'] === NULL and
			self::isBlockRoute($step) === FALSE
		);

	}

	/**
	 * Le contrôle que le bloc relit avant de jouer, ou NULL : un contrôle bash ou sql d'un fichier d'avant
	 * `CONTROLLED_SINCE` peut ne rien dire qu'une machine lise, et le bloc le montre sans le lire.
	 */
	private static function getBlockControl(array $step): ?array {

		$control = array_find($step['blocks'], fn(array $block) => $block['role'] === 'controle');

		return ($control !== NULL and ($control['language'] === 'php' or $step['controlled'])) ? $control : NULL;

	}

	/**
	 * Une étape `script`, par la commande de `show()` : la route des scripts de l'installation dit elle-même
	 * un script déjà joué.
	 *
	 * @return string[]
	 */
	private static function getBlockScript(array $step, string $name, string $server, string $folder, ?string $resume, string $fail): array {

		$play = self::show($step, $name, $server, folder: $folder)['play'];

		if($play === NULL) {
			return ['echo "VERDICT : echec, cette installation ne joue aucune étape de nature script, rien n\'est lancé"', 'exit 1'];
		}

		return [$play, ...self::getBlockExit($resume, $fail)];

	}

	/**
	 * Une étape que `play=1` joue : la route relit le contrôle, joue et relit, et son code de sortie dit le verdict.
	 *
	 * @return string[]
	 */
	private static function getBlockRoute(array $step, string $name, string $server, string $environment, string $folder, ?string $resume, string $fail): array {

		$command = self::getLime($folder).' -e '.$environment.' data/migration file='.$name.' step='.$step['number'].' play=1';

		foreach($step['values'] as $value => $declared) {

			if($declared['origin'] !== 'debut') {
				$command .= ' "value['.$value.']=$V_'.$value.'"';
			}

		}

		if(array_any($step['values'], fn(array $declared) => $declared['origin'] === 'debut')) {
			$command .= ' "start=$DEBUT"';
		}

		// Comme `show()` : la carte dit au-dessus du bloc ce qui se perd
		if($step['irreversible'] !== NULL and $server !== 'dev') {
			$command .= ' accept='.$step['number'];
		}

		return [...self::getBlockValues($step, FALSE), $command, ...self::getBlockExit($resume, $fail)];

	}

	/**
	 * La suite d'une commande de Lime qui dit son issue par son code de sortie, 0, 2 ou un autre.
	 *
	 * @param string $fail le début d'une ligne d'échec, compté dans un déroulé (`getBlockFailure()`)
	 * @return string[]
	 */
	private static function getBlockExit(?string $resume, string $fail): array {

		return [
			'case $? in',
			($resume === NULL) ? '0) echo "VERDICT : reussi" ;;' : '0) ;;',
			'2) echo "VERDICT : en attente, la ligne au-dessus dit ce qui manque"; exit 2 ;;',
			'*) '.$fail.'la ligne au-dessus dit pourquoi"; exit 1 ;;',
			'esac',
			...self::getBlockResume($resume, FALSE),
		];

	}

	/**
	 * La commande qui suit le jeu et la dernière ligne qu'elle donne : la reprise du déroulé, ou hors déroulé la
	 * déclaration de l'étape (`$declaration`), qui ne parle d'aucune mise en production.
	 *
	 * @param bool $played le bloc a joué l'étape avant de la déclarer ; FALSE pour la déclaration seule (`getBlockDeclaration()`)
	 * @return string[]
	 */
	private static function getBlockResume(?string $resume, bool $declaration, bool $played = TRUE): array {

		if($resume === NULL) {
			return [];
		}

		// La déclaration seule ne joue rien : son échec ne dit pas l'étape jouée
		if($declaration) {
			return [
				$resume,
				'case $? in',
				'0) echo "VERDICT : reussi, l\'étape est déclarée faite sur ce serveur" ;;',
				$played ?
					'*) echo "VERDICT : echec, l\'étape est jouée mais pas déclarée, la ligne au-dessus dit pourquoi"; exit 1 ;;' :
					'*) echo "VERDICT : echec, l\'étape n\'est pas déclarée, la ligne au-dessus dit pourquoi"; exit 1 ;;',
				'esac',
			];
		}

		return [
			$resume,
			'case $? in',
			'0) echo "VERDICT : reussi, l\'étape est déclarée faite et la mise en production est finie" ;;',
			'2) echo "VERDICT : en attente, la mise en production est arrêtée, sa page dit sur quoi"; exit 2 ;;',
			self::BLOCK_RESUME_FAILED,
			'esac',
		];

	}

	/**
	 * Les valeurs de l'étape, demandées une à une, puis l'heure de début du déroulé une seule fois. Chacune
	 * passe la forme de `VALUE` avant tout usage, comme sous `play=1`.
	 *
	 * @param bool $hidden sans écho, pour une clé ou un mot de passe
	 * @return string[]
	 */
	private static function getBlockValues(array $step, bool $hidden): array {

		$lines = [];
		$typed = array_filter($step['values'], fn(array $declared) => $declared['origin'] !== 'debut');

		if($typed !== []) {
			// Entre crochets, une barre oblique inverse vaut pour elle-même dans une expression étendue de bash
			$lines[] = 'VALEUR=\''.str_replace('\\/', '/', substr(self::VALUE, 1, -2)).'\'';
		}

		foreach($typed as $value => $declared) {

			$origin = match($declared['origin']) {
				'saisie' => $declared['detail'],
				'sortie' => 'la sortie de l\'étape '.$declared['step'],
				'comme' => 'la même qu\'à l\'étape '.$declared['step'],
			};

			// `IFS=` garde la ligne entière dans la variable, espaces comprises, que la forme juge ensuite, sous la
			// locale C dans un sous-shell : sous une autre, [A-Za-z] suit sa collation et admet une lettre accentuée
			$lines[] = 'IFS= read -r'.($hidden ? 's' : '').' -p '.escapeshellarg($value.', '.$origin.' : ').' V_'.$value.($hidden ? '; echo' : '');

			if(self::isSpaced($step, $value)) {
				$lines[] = '( LC_ALL=C; [[ $V_'.$value.' =~ $VALEUR && ${#V_'.$value.'} -le '.self::VALUE_LENGTH.' ]] ) || { echo "VERDICT : echec, la valeur '.$value.' ne porte que des lettres sans accent, des chiffres et _ . , : @ / + = -, une espace seule entre deux mots, sur '.self::VALUE_LENGTH.' caractères au plus, rien n\'est lancé"; exit 1; }';
			} else {
				$lines[] = '( LC_ALL=C; [[ $V_'.$value.' =~ $VALEUR && ${#V_'.$value.'} -le '.self::VALUE_LENGTH.' && $V_'.$value.' != *\' \'* ]] ) || { echo "VERDICT : echec, la valeur '.$value.' ne porte que des lettres sans accent, des chiffres et _ . , : @ / + = -, sans espace, un bloc de l\'étape l\'employant, sur '.self::VALUE_LENGTH.' caractères au plus, rien n\'est lancé"; exit 1; }';
			}

		}

		if(array_any($step['values'], fn(array $declared) => $declared['origin'] === 'debut')) {
			$lines[] = 'IFS= read -r -p \'Heure de début du déroulé, AAAA-MM-JJ HH:MM : \' DEBUT';
			$lines[] = '[[ $DEBUT =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}\ [0-9]{2}:[0-9]{2}$ ]] || { echo "VERDICT : echec, l\'heure de début du déroulé s\'écrit AAAA-MM-JJ HH:MM, rien n\'est lancé"; exit 1; }';
		}

		return $lines;

	}

	/**
	 * Une étape que le bloc joue lui-même, contrôle compris : php et configure d'avant le code, migrate,
	 * secret, système et mysql. `FAIT` dit pourquoi le bloc ne joue rien, condition non remplie ou contrôle
	 * qui répond DEJA JOUEE, ou ce qu'il a joué.
	 *
	 * Les contrôles php tournent sous le compte qui écrit, comme la lecture de Mycelium : avant le code, la
	 * bascule en lecture seule peut manquer à l'application installée.
	 *
	 * Sur A JOUER, `$denial` dément d'abord la déclaration que le serveur porterait de l'étape (`getBlockDenialCommand()`) :
	 * son échec ne retient pas le jeu, que la déclaration qui finit le bloc suit.
	 *
	 * @param string $fail le début d'une ligne d'échec, compté dans un déroulé (`getBlockFailure()`)
	 * @return string[]
	 */
	private static function getBlockEmbedded(array $step, string $environment, string $folder, string $account, ?string $resume, bool $declaration, ?string $denial, string $fail): array {

		$nature = $step['nature'];
		$lime = self::getLime($folder).' -e '.$environment;
		// Sous root, un contrôle de l'application laisserait des caches que www-data ne pourrait plus réécrire
		$limeApplication = (($account === 'root') ? 'runuser -u '.self::BLOCK_ACCOUNT.' -- ' : '').$lime;

		$control = array_find($step['blocks'], fn(array $block) => $block['role'] === 'controle');
		$play = array_find($step['blocks'], fn(array $block) => $block['role'] === 'jouer');

		$read = self::getBlockControl($step);
		$shown = ($control !== NULL and $read === NULL) ? $control : NULL;
		// « Attendu » est la sortie du contrôle sql quand l'étape en porte un, et celle du jeu seulement sinon
		$literal = (self::isExpectedPlayed($step) and ($step['controlled'] or in_array($nature, MigrationFormatLib::NATURES_PLAYED, TRUE)));

		$lines = [...self::getBlockValues($step, in_array($nature, MigrationFormatLib::NATURES_HIDDEN, TRUE)), 'FAIT=', 'ECART='];

		if($read !== NULL) {

			$command = match($read['language']) {
				'php' => $limeApplication.' -r "$CONTROLE"',
				'bash' => 'bash -c "$CONTROLE"',
				'sql' => self::getBlockSql('CONTROLE'),
			};

			$verdict = ($read['language'] === 'sql' and $step['expected'] !== NULL)
				? 'if [ "$(printf \'%s\n\' "$SORTIE" | '.self::BLOCK_LAST.')" = '.escapeshellarg($step['expected']).' ]; then VERDICT="DEJA JOUEE"; else VERDICT="A JOUER"; fi'
				: 'VERDICT=$(printf \'%s\n\' "$SORTIE" | '.self::BLOCK_LAST.')';

			$lines = [
				...$lines,
				...self::getBlockText('CONTROLE', $read['code']),
				...self::getBlockSubstitutions('CONTROLE', $step, $read['code']),
				'lire() { if SORTIE=$('.$command.' 2>&1); then '.$verdict.'; else VERDICT=ILLISIBLE; fi; }',
			];

		}

		// Ce qu'imprime le contrôle d'un secret reste caché : une erreur de chargement du fichier peut en citer une ligne
		$unreadable = ($nature === 'secret') ? '' : 'printf \'%s\n\' "$SORTIE"; ';

		if($step['condition'] !== NULL) {

			$variable = '$V_'.$step['condition']['value'];
			$operator = match($step['condition']['operator']) {
				'>' => '-gt',
				'>=' => '-ge',
				'=' => '-eq',
				'!=' => '-ne',
				'<' => '-lt',
				'<=' => '-le',
			};

			$lines[] = '[[ '.$variable.' =~ ^[0-9]{1,18}$ ]] || { echo "VERDICT : echec, la valeur '.$step['condition']['value'].' est comparée à un nombre et ne porte pas que des chiffres, rien n\'est lancé"; exit 1; }';
			$lines[] = 'if ! [ "'.$variable.'" '.$operator.' '.$step['condition']['number'].' ]; then printf \'%s\n\' '.escapeshellarg((string)$step['otherwise']).'; FAIT="sans objet, la condition de l\'étape n\'est pas remplie"; fi';

		}

		if($read !== NULL) {
			$lines[] = 'if [ -z "$FAIT" ]; then';
			$lines[] = '  lire';
			$lines[] = '  case "$VERDICT" in';
			$lines[] = '  "DEJA JOUEE"|"DEJA JOUEE, "*) FAIT="déjà fait, rien n\'est changé" ;;';
			// Le démenti se tait quand il réussit : seule la dernière ligne du bloc dit son verdict
			$lines[] = ($denial === NULL) ? '  "A JOUER"|"A JOUER, "*) ;;' : '  "A JOUER"|"A JOUER, "*) DEMENTI=$('.$denial.' 2>&1) || { printf \'%s\n\' "$DEMENTI"; echo "La déclaration de l\'étape n\'est pas démentie, la ligne au-dessus dit pourquoi"; } ;;';
			$lines[] = '  *) '.$unreadable.$fail.'le contrôle ne répond ni DEJA JOUEE ni A JOUER, rien n\'est changé"; exit 1 ;;';
			$lines[] = '  esac';
			$lines[] = 'fi';
		}

		if($nature === 'secret') {
			[$work, $done] = self::getBlockSecret($step, $environment, $folder, $fail);
		} else {
			[$work, $done] = self::getBlockPlay($step, $lime, $play, $read, $shown, $literal, $unreadable, $fail);
		}

		$lines = [
			...$lines,
			// Sans retrait : un document en ligne du jeu se ferme sur une ligne qui ne porte que son mot
			'if [ -z "$FAIT" ]; then',
			...$work,
			'FAIT="'.$done.'$ECART"',
			'fi',
		];

		if($resume === NULL) {
			return [...$lines, 'echo "VERDICT : reussi, $FAIT"'];
		}

		return [...$lines, 'echo "${FAIT^}"', ...self::getBlockResume($resume, $declaration)];

	}

	/**
	 * La clé « Attendu » d'une étape dit la dernière ligne de son jeu, et non ce que rend son contrôle sql.
	 */
	private static function isExpectedPlayed(array $step): bool {
		return (
			$step['expected'] !== NULL and
			array_find($step['blocks'], fn(array $block) => $block['role'] === 'controle' and $block['language'] === 'sql') === NULL
		);
	}

	/**
	 * Le jeu d'une étape qui n'est pas un secret, et ce que dit sa réussite. La sortie n'est retenue que
	 * pour être lue, par la clé « Attendu » ou une condition d'arrêt : sinon la commande garde le terminal,
	 * et peut y poser une question.
	 *
	 * @param string $unreadable ce que le bloc imprime avant de dire qu'un contrôle ne répond pas
	 * @param string $fail le début d'une ligne d'échec, compté dans un déroulé (`getBlockFailure()`)
	 * @return array{0: string[], 1: string}
	 */
	private static function getBlockPlay(array $step, string $lime, ?array $play, ?array $read, ?array $shown, bool $literal, string $unreadable, string $fail): array {

		$work = ($play === NULL) ? [] : [...self::getBlockText('JOUER', $play['code']), ...self::getBlockSubstitutions('JOUER', $step, $play['code'])];

		$command = match($step['nature']) {
			'php' => $lime.' -r "$JOUER"',
			'configure' => $lime.' '.implode(' ', array_map(self::getBlockWord(...), [$step['route'], ...$step['arguments']])),
			'migrate' => $lime.' data/migrate',
			'système' => 'bash -c "$JOUER"',
			'mysql' => self::getBlockSql('JOUER'),
		};

		if($literal or $step['stop'] !== NULL) {
			$work[] = 'SORTIE=$('.$command.' 2>&1); CODE=$?';
			$work[] = 'printf \'%s\n\' "$SORTIE"';
		} else {
			$work[] = $command.'; CODE=$?';
		}

		if($step['blocking']) {
			$work[] = 'if [ "$CODE" -ne 0 ]; then '.$fail.'la commande est sortie en $CODE'.(($read === NULL and $literal === FALSE) ? ', non contrôlé' : '').'"; exit 1; fi';
		} else {
			$work[] = 'if [ "$CODE" -ne 0 ]; then ECART=", avec un écart, la commande est sortie en $CODE"; fi';
		}

		if($step['stop'] !== NULL) {
			$work[] = 'printf \'%s\n\' "$SORTIE" | '.$lime.' -r '.escapeshellarg('exit(\\data\\MigrationPlayLib::isStopped('.str_replace("\n", '', var_export($step['stop'], TRUE)).', stream_get_contents(STDIN)) ? 2 : 0);');
			$work[] = 'case $? in 0) ;; 2) echo "VERDICT : en attente, la sortie remplit la condition d\'arrêt de l\'étape"; exit 2 ;; *) '.$fail.'la condition d\'arrêt n\'a pas pu être lue"; exit 1 ;; esac';
		}

		if($literal) {

			$different = '[ "$(printf \'%s\n\' "$SORTIE" | '.self::BLOCK_LAST.')" != '.escapeshellarg($step['expected']).' ]';
			$expected = 'la dernière ligne attendue était "'.escapeshellarg($step['expected']);

			$work[] = $step['blocking']
				? 'if '.$different.'; then '.$fail.$expected.'; exit 1; fi'
				: 'if '.$different.'; then ECART="$ECART, avec un écart, '.$expected.'; fi';

		} else if(self::isExpectedPlayed($step)) {
			$work[] = 'printf \'%s\n\' '.escapeshellarg('Le fichier attend « '.$step['expected'].' », rien ne le compare.');
		}

		if($shown !== NULL) {
			$work = [
				...$work,
				...self::getBlockText('CONTROLE', $shown['code']),
				...self::getBlockSubstitutions('CONTROLE', $step, $shown['code']),
				($shown['language'] === 'sql') ? self::getBlockSql('CONTROLE') : 'bash -c "$CONTROLE"',
				'echo "Le contrôle est imprimé au-dessus, rien ne le compare."',
			];
		}

		if($read !== NULL) {

			$work[] = 'lire';
			$work[] = 'case "$VERDICT" in "DEJA JOUEE"|"DEJA JOUEE, "*) ;; *) '.$unreadable.$fail.'l\'étape est jouée et son contrôle ne la dit toujours pas faite"; exit 1 ;; esac';

			return [$work, 'l\'étape est jouée et son contrôle la dit faite'];

		}

		if($literal) {
			return [$work, 'la dernière ligne est celle attendue'];
		}

		return [$work, 'la commande est sortie en $CODE, non contrôlé'];

	}

	/**
	 * La copie du secret que le bloc a faite, lue sur la ligne que `stat` imprime juste après elle et avant toute
	 * réécriture (`getBlockSecret()`), ou NULL quand cette ligne n'est pas dans la sortie : le secret n'a pas été
	 * touché. Le chemin vient de `mktemp`, sans espace.
	 */
	private static function getBlockCopy(string $output): ?string {
		return (preg_match('/^Copie ('.preg_quote(self::BLOCK_COPIES, '/').'\/\S+\.c\.php), droits [0-7]+, compte \S+$/m', $output, $match) === 1) ? $match[1] : NULL;
	}

	/**
	 * Le jeu d'un secret : la copie, puis le remplacement des propriétés ou des méthodes que nomment les clés « Remplace »,
	 * ou la ligne du bloc `jouer` ajoutée, puis `php -l` et le contrôle relu dans l'application chargée. Sur
	 * un échec, la copie est remise, et la remise comparée à la copie.
	 *
	 * Le fichier est réécrit en place : il garde son compte et ses droits, qu'un renommage ne garderait pas
	 * sous un compte qui ne les possède pas. Les copies restent dans le dossier de Mycelium, rien ne les retire.
	 *
	 * @param string $fail le début d'une ligne d'échec, compté dans un déroulé (`getBlockFailure()`)
	 * @return array{0: string[], 1: string}
	 */
	private static function getBlockSecret(array $step, string $environment, string $folder, string $fail): array {

		$copies = self::BLOCK_COPIES.'/'.basename($folder).'/secrets';
		$secret = self::BLOCK_SECRET;
		$restore = fn(string $reason) => '{ if cp "$COPIE" '.$secret.' && cmp -s "$COPIE" '.$secret.'; then '.$fail.$reason.', le secret est remis comme avant depuis $COPIE"; else '.$fail.$reason.', et la copie n\'a pas pu être remise, remettez-la depuis $COPIE"; fi; exit 1; }';

		$work = [
			'umask 077',
			// Un suffixe tiré par mktemp : deux blocs lancés dans la même seconde n'écrivent pas la même copie. La ligne
			// de stat suit la copie avant toute réécriture : sans elle, un bloc arrêté dit le secret intact (`getBlockCopy()`).
			'mkdir -p -m 700 '.$copies.' && COPIE=$(mktemp '.$copies.'/secret-'.$environment.'-$(date +%Y%m%d-%H%M%S)-XXXXXX.c.php) && cp '.$secret.' "$COPIE" && chmod 600 "$COPIE" && stat -c \'Copie %n, droits %a, compte %U\' "$COPIE" || { '.$fail.'la copie du secret n\'a pas pu être faite, rien n\'est changé"; exit 1; }',
		];

		if($step['replaces'] !== []) {

			// Seul le nom change : la valeur ou les arguments qui le suivent restent ceux du secret, que rien ne lit ici.
			// Une méthode ne se remplace que suivie de sa parenthèse ouvrante, là où la ligne l'appelle, et aucun nom
			// ne se remplace au milieu d'un espace de noms plus long.
			$patterns = array_map(fn(array $replace) => str_ends_with($replace['from'], '()') ?
				'/(?<![\\\\\w])\\\\?'.preg_quote(ltrim(substr($replace['from'], 0, -2), '\\'), '/').'(?=\s*\()/' :
				'/(?<![\\\\\w])\\\\?'.preg_quote(ltrim($replace['from'], '\\'), '/').'\b/', $step['replaces']);
			$replacements = array_map(fn(array $replace) => addcslashes(str_ends_with($replace['to'], '()') ? substr($replace['to'], 0, -2) : $replace['to'], '\\$'), $step['replaces']);

			// Chaque clé trouve sa ligne, sinon rien ne s'écrit : un secret à moitié remplacé ne se lirait plus comme avant ni comme après
			$php = '$f = '.var_export($secret, TRUE).'; $t = file_get_contents($f); '.
				'foreach(array_combine('.self::getBlockExport($patterns).', '.self::getBlockExport($replacements).') as $p => $r) { $t = preg_replace($p, $r, $t, -1, $n); if($t === NULL or $n === 0) { exit(1); } } '.
				'exit(file_put_contents($f, $t) !== FALSE ? 0 : 1);';

			$work[] = 'php -r '.escapeshellarg($php).' || '.$restore('une des propriétés ou méthodes à remplacer n\'est pas dans le secret');

		} else {

			$names = array_keys($step['values']);
			$code = array_find($step['blocks'], fn(array $block) => $block['role'] === 'jouer')['code'];
			$pairs = array_map(fn(string $value) => var_export('{'.$value.'}', TRUE).' => (string)getenv('.var_export('V_'.$value, TRUE).')', $names);

			// Avant la balise fermante finale quand le secret en porte une : une ligne ajoutée après elle serait du texte, pas du PHP
			$php = '$v = ['.implode(', ', $pairs).']; '.
				'foreach($v as $x) { if(strlen($x) > '.self::VALUE_LENGTH.' or preg_match('.var_export(self::VALUE, TRUE).', $x) !== 1 or str_contains($x, \' \')) { exit(1); } } '.
				'$f = '.var_export($secret, TRUE).'; $t = file_get_contents($f); $l = strtr('.var_export(rtrim($code, "\n"), TRUE).', $v)."\n"; '.
				'$p = strrpos($t, \'?>\'); '.
				'$t = ($p !== FALSE and trim(substr($t, $p + 2)) === \'\') ? substr($t, 0, $p).$l.substr($t, $p) : rtrim($t, "\n")."\n".$l; '.
				'exit(file_put_contents($f, $t) !== FALSE ? 0 : 1);';

			$work[] = implode('', array_map(fn(string $value) => 'V_'.$value.'="$V_'.$value.'" ', $names)).'php -r '.escapeshellarg($php).' || '.$restore('la ligne n\'a pas pu être ajoutée');

		}

		$work[] = 'php -l '.$secret.' > /dev/null 2>&1 || '.$restore('le secret ne se lit plus en PHP');
		// La réponse passe par PHP, qui la compare à BLOCK_ANSWER sans dépendre de la langue du terminal, et le texte que
		// l'auteur du contrôle y met n'est jamais recopié hors de cette forme
		$answer = '$l = rtrim(stream_get_contents(STDIN), "\n"); echo "Le contrôle répond « ".((preg_match('.var_export(self::BLOCK_ANSWER, TRUE).', $l) === 1) ? $l : '.var_export(self::VERDICT_UNREADABLE, TRUE).')." ».\n";';

		$work[] = 'lire';
		$work[] = 'case "$VERDICT" in "DEJA JOUEE"|"DEJA JOUEE, "*) ;; *) printf \'%s\n\' "$VERDICT" | php -r '.escapeshellarg($answer).'; '.$restore('le contrôle ne dit pas l\'étape faite, la ligne au-dessus dit ce qu\'il répond').' ;; esac';

		return [$work, 'secret modifié, copie dans $COPIE'];

	}

	/**
	 * Le code sql d'une variable du bloc, posé sur l'entrée de mysql. En argument, il serait lisible par tout
	 * compte de la machine dans la liste des processus, avec le mot de passe saisi sans écho qu'il porte.
	 * `printf` est une commande interne du shell : elle ne lance aucun processus qui le montrerait.
	 */
	private static function getBlockSql(string $variable): string {
		return 'printf \'%s\n\' "$'.$variable.'" | mysql --batch --skip-column-names';
	}

	/**
	 * Un tableau de chaines en PHP sur une ligne, pour `php -r` dans un texte du bloc.
	 */
	private static function getBlockExport(array $texts): string {
		return '['.implode(', ', array_map(fn(string $text) => var_export($text, TRUE), $texts)).']';
	}

	/**
	 * Un texte posé tel quel dans une variable, par un document en ligne entre apostrophes que le shell ne
	 * relit pas. La ligne qui le ferme est un mot qu'aucune ligne du texte ne vaut.
	 *
	 * @return string[]
	 */
	private static function getBlockText(string $variable, string $text): array {

		$text = rtrim($text, "\n");
		$end = self::BLOCK_END;
		$index = 1;

		while(in_array($end, explode("\n", $text), TRUE)) {
			$end = self::BLOCK_END.'_'.++$index;
		}

		return ['IFS= read -r -d \'\' '.$variable.' <<\''.$end.'\'', $text, $end];

	}

	/**
	 * Les valeurs posées dans un texte du bloc à la place de leur `{nom}`, une fois leur forme vérifiée.
	 *
	 * @return string[]
	 */
	private static function getBlockSubstitutions(string $variable, array $step, string $text): array {

		$lines = [];

		foreach($step['values'] as $value => $declared) {

			if(str_contains($text, '{'.$value.'}')) {
				$lines[] = $variable.'=${'.$variable.'//"{'.$value.'}"/"'.(($declared['origin'] === 'debut') ? '$DEBUT' : '$V_'.$value).'"}';
			}

		}

		return $lines;

	}

	/**
	 * Un argument de route entre apostrophes, chaque `{nom}` remplacé par sa variable.
	 */
	private static function getBlockWord(string $argument): string {

		$pieces = preg_split('/(\{[A-Za-z][A-Za-z0-9]*\})/', $argument, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);

		return implode('', array_map(fn(string $piece) => (preg_match('/^\{([A-Za-z][A-Za-z0-9]*)\}$/', $piece, $match) === 1) ? '"$V_'.$match[1].'"' : escapeshellarg($piece), $pieces));

	}

	/**
	 * En lecture seule, la bascule est la première instruction du code lancé, sur la ligne du bloc pour
	 * qu'une erreur garde son numéro de ligne, et ce qui en sort passe par `reportReadOnly()` avant de
	 * ressortir tel quel. `-r` range le code dans le corps d'une méthode, où un `try` est toujours admis.
	 *
	 * @return string[]
	 */
	public static function getCommandPhp(string $code, string $environment, bool $readOnly = FALSE): array {

		if($readOnly) {
			$code = 'try { \\data\\MigrationPlayLib::readOnly(); '.$code."\n".'} catch(\\Throwable $e) { \\data\\MigrationPlayLib::reportReadOnly($e); throw $e; }';
		}

		return self::getCommandLime($environment, ['-r', $code]);

	}

	/**
	 * Passe ce processus sous un compte MySQL qui n'a que `SELECT`, celui que rend l'événement
	 * `getReadOnlyAccount` : le serveur de la base commune est remplacé par le même, sous ce compte, avec
	 * la base commune pour seule base. Un paquet rattaché à une autre base ne trouve plus de serveur, et sa
	 * lecture s'arrête en le disant. Le serveur garde son nom : une base qu'un paquet lui rattache en cours
	 * de processus par ce nom passe sous le même compte, et MySQL l'ouvre ou la refuse à ce compte.
	 *
	 * Sans observateur, sans compte ou sous un compte qui porte d'autres droits, la bascule refuse, en dev
	 * aussi : un repli sur le compte qui écrit laisserait passer en dev le contrôle que la production
	 * refuse.
	 *
	 * Rien ne doit avoir été lu avant : une connexion du cadriciel vit autant que le processus, une par
	 * serveur, et un modèle qui s'en est servi la garde. `Database::hasConnection()` ne le dit pas, le
	 * tableau qu'il lit n'est écrit nulle part, d'où le compteur de requêtes. Les connexions ouvertes sans
	 * requête sont fermées, elles ne tiennent rien.
	 *
	 * Lève une exception dont le message commence par READ_ONLY_MARK, que `reportReadOnly()` imprime.
	 */
	public static function readOnly(): void {

		if(\Database::getQueryCount() > 0) {
			throw new \Exception(self::READ_ONLY_MARK.' requete');
		}

		$account = self::notify('getReadOnlyAccount')[0] ?? [];

		if($account === []) {
			throw new \Exception(self::READ_ONLY_MARK.' compte');
		}

		\ModuleModel::dbClean();

		$mUser = \user\User::model();
		$server = \Database::SERVER($mUser->getPackage());

		\Database::resetServers();
		\Database::addServer([
			'name' => $server['name'],
			'type' => $server['type'],
			'host' => $account['host'],
			'port' => $server['port'],
			'login' => $account['login'],
			'password' => $account['password'],
			'bases' => [$mUser->getDatabase()],
		]);

	}

	/**
	 * Imprime la ligne que `getReadOnlyMessage()` relit, quand ce qui arrête le contrôle tient à la lecture
	 * seule. Un contrôle qui attraperait lui-même son erreur n'arriverait pas ici, et le verdict qu'il
	 * imprime ensuite serait cru : `MigrationFormatLib::read()` refuse donc un bloc `php controle` qui
	 * porte un `catch` ou un `finally`. Une Lib qui attrape l'erreur de sa propre écriture reste hors de vue.
	 */
	public static function reportReadOnly(\Throwable $e): void {

		$cause = self::getReadOnlyCause($e);

		if($cause !== NULL) {
			echo "\n".self::READ_ONLY_MARK.' '.$cause."\n";
		}

	}

	/**
	 * La clé de READ_ONLY_REFUSALS que dit une erreur, ou NULL quand elle ne tient pas à la lecture seule.
	 * Un refus de MySQL sort en `QueryDatabaseException` par `exec()`, en `PDOException` par `select()`,
	 * et en `ModuleException` quand l'ORM l'a repris, son texte précédé de « SQL error: » : le code se lit
	 * donc sur l'erreur quelle que soit sa classe, et l'instruction se cherche dans tout le texte. Une base
	 * sans serveur sort de `Database::SERVER()` en exception nue, reconnue à son texte.
	 */
	public static function getReadOnlyCause(\Throwable $e): ?string {

		if(str_starts_with($e->getMessage(), self::READ_ONLY_MARK.' ')) {
			return substr($e->getMessage(), strlen(self::READ_ONLY_MARK) + 1);
		}

		if($e instanceof \ConnectionDatabaseException or str_starts_with($e->getMessage(), 'Could not find server for database')) {
			return 'base';
		}

		$code = ($e instanceof \PDOException) ? (int)($e->errorInfo[1] ?? 0) : (int)$e->getCode();

		if(in_array($code, self::READ_ONLY_CODES_RIGHT, TRUE)) {
			return 'droit';
		}

		// 1142, « <instruction> command denied to user … ».
		if($code === 1142 and preg_match('/([A-Z]+(?: [A-Z]+)*(?: with locking clause)?) command denied to user /', $e->getMessage(), $match) === 1) {
			return in_array($match[1], self::READ_ONLY_VERBS_READ, TRUE) ? 'base' : 'ecriture';
		}

		return ($e->getPrevious() === NULL) ? NULL : self::getReadOnlyCause($e->getPrevious());

	}

	/**
	 * Ce qu'un contrôle arrêté par la lecture seule a dit de sa cause, en phrase, ou NULL.
	 */
	public static function getReadOnlyMessage(string $output): ?string {

		foreach(explode("\n", $output) as $line) {

			$cause = str_starts_with($line, self::READ_ONLY_MARK.' ') ? substr(rtrim($line), strlen(self::READ_ONLY_MARK) + 1) : '';

			// Une ligne du bloc qui commence par la marque sans nommer une cause ne cache pas la suivante.
			if(array_key_exists($cause, self::READ_ONLY_REFUSALS)) {
				return self::READ_ONLY_REFUSALS[$cause];
			}

		}

		return NULL;

	}

	/**
	 * @param string[] $arguments
	 * @return string[]
	 */
	private static function getCommandLime(string $environment, array $arguments): array {
		return ['-e', $environment, ...$arguments];
	}

	/**
	 * Pose les valeurs fournies à la place de leur `{nom}`. Un nom sans valeur reste écrit tel quel.
	 *
	 * @param string[] $texts
	 * @return string[]
	 */
	private static function replace(array $texts, array $values): array {

		$pairs = [];

		foreach($values as $name => $value) {
			$pairs['{'.$name.'}'] = $value;
		}

		return array_map(fn(string $text) => strtr($text, $pairs), $texts);

	}

	/**
	 * Les numéros des étapes dont la clé « Attendu » n'est pas une ligne que leur code peut imprimer. Le jeu
	 * compare à cette clé, caractère pour caractère, la dernière ligne d'une étape `php` ou `configure` qui
	 * n'écrit rien (`play()`) : une clé qui décrit la ligne, ou qui en donne deux au choix, échoue à chaque jeu,
	 * quelle que soit la sortie. Le lecteur ne peut pas le voir, il ne lit que le texte du fichier.
	 *
	 * Hors d'un contrôle sql, le lecteur ne laisse la clé qu'à une étape qui n'écrit rien : la nature suffit à
	 * dire ce que le jeu compare.
	 *
	 * La clé est confrontée au code que l'étape lance, son bloc `jouer` ou le script de sa route, sans le lancer.
	 * Elle doit être faite de morceaux que ce code écrit en clair dans une chaine, coupés à leurs retours à la
	 * ligne, et de nombres, la seule part de la ligne que le code calcule. La confrontation dit donc qu'une ligne
	 * peut sortir, jamais qu'elle sortira : un nombre attendu reste à la charge de qui l'écrit. Une étape dont le
	 * script n'est pas au dépôt, retiré après sa mise en production ou nommé d'une route qui ne se résout pas,
	 * n'est pas jugée.
	 *
	 * @param array $steps les étapes d'un fichier que le lecteur ne refuse pas, seules à porter une route et un
	 * bloc `jouer` là où leur nature les exige
	 * @return int[]
	 */
	public static function getExpectedUnprintable(array $steps): array {

		$numbers = [];

		foreach($steps as $step) {

			if($step['expected'] === NULL or in_array($step['nature'], ['php', 'configure'], TRUE) === FALSE) {
				continue;
			}

			$code = self::getPrintingCode($step);

			if($code !== NULL and self::isPrintable($step['expected'], self::getPrintedPieces($code)) === FALSE) {
				$numbers[] = $step['number'];
			}

		}

		return $numbers;

	}

	/**
	 * Le source que l'étape lance, ouvert par `<?php` pour être découpé en jetons, ou NULL quand le script de sa
	 * route n'est pas au dépôt.
	 */
	private static function getPrintingCode(array $step): ?string {

		return match($step['nature']) {
			'php' => '<?php '.array_find($step['blocks'], fn(array $block) => $block['role'] === 'jouer')['code'],
			'configure' => self::getScript($step['route'])
		};

	}

	private static function getScript(string $route): ?string {

		// L'action d'une route se joue dans le même fichier que la route sans elle.
		$file = \Package::getFileFromUri(explode(':', $route)[0], 'page');

		return ($file === NULL) ? NULL : file_get_contents($file);

	}

	/**
	 * Les morceaux de ligne que le code écrit en clair, chaque chaine coupée à ses retours à la ligne. Un
	 * morceau fait d'espaces ne compte pas : il collerait bout à bout des chaines que le code n'imprime jamais
	 * sur une même ligne.
	 *
	 * @return string[]
	 */
	private static function getPrintedPieces(string $code): array {

		$pieces = [];

		foreach(token_get_all($code) as $token) {

			if(is_array($token) === FALSE) {
				continue;
			}

			$text = match($token[0]) {
				T_CONSTANT_ENCAPSED_STRING => str_starts_with($token[1], '\'') ? strtr(substr($token[1], 1, -1), ['\\\\' => '\\', '\\\'' => '\'']) : stripcslashes(substr($token[1], 1, -1)),
				T_ENCAPSED_AND_WHITESPACE => stripcslashes($token[1]),
				default => NULL
			};

			if($text === NULL) {
				continue;
			}

			foreach(explode("\n", $text) as $piece) {

				if(trim($piece) !== '') {
					$pieces[$piece] = TRUE;
				}

			}

		}

		return array_keys($pieces);

	}

	/**
	 * Vrai quand la ligne se compose bout à bout de ces morceaux et de nombres, dans n'importe quel ordre.
	 *
	 * @param string[] $pieces
	 */
	private static function isPrintable(string $line, array $pieces): bool {

		$length = strlen($line);
		$reached = [0 => TRUE];

		for($position = 0; $position < $length; $position++) {

			if(array_key_exists($position, $reached) === FALSE) {
				continue;
			}

			$rest = substr($line, $position);

			foreach($pieces as $piece) {

				if(str_starts_with($rest, $piece)) {
					$reached[$position + strlen($piece)] = TRUE;
				}

			}

			if(preg_match('/^-?[0-9]+(?:\.[0-9]+)?/', $rest, $match) === 1) {
				$reached[$position + strlen($match[0])] = TRUE;
			}

		}

		return array_key_exists($length, $reached);

	}

	private static function getLastLine(string $output): string {

		$lines = array_filter(array_map(rtrim(...), explode("\n", $output)), fn(string $line) => $line !== '');

		return ($lines === []) ? '' : end($lines);

	}

	/**
	 * La lecture d'un fichier, pour qui la lit dans un terminal.
	 */
	public static function getReadText(string $name, array $reading): string {

		$text = $name."\n";

		foreach($reading['steps'] as $step) {
			$text .= self::getStepText($step)."\n";
		}

		foreach($reading['refusals'] as $refusal) {
			$text .= 'REFUS ligne '.$refusal['line'].', '.$refusal['code'].'. '.$refusal['message']."\n";
		}

		return $text;

	}

	/**
	 * @param array<int, array> $shown ce que `show()` rend, par numéro d'étape
	 * @param ?string $notice une phrase posée en tête, avant le nom du fichier
	 */
	public static function getShownText(string $name, array $steps, array $shown, ?string $notice = NULL): string {

		$text = (($notice !== NULL) ? $notice."\n" : '').$name."\n";

		foreach($steps as $step) {

			$commands = $shown[$step['number']];

			$text .= "\n".self::getStepText($step)."\n";

			if($commands['here'] === FALSE) {
				$text .= '  ailleurs que sur ce serveur'."\n";
			}

			if($step['irreversible'] !== NULL) {
				$text .= '  IRREVERSIBLE, '.$step['irreversible']."\n";
			}

			foreach(['Pas avant le' => $step['notBefore'], 'Pas après le' => $step['notAfter'], 'À lire avant,' => $step['readBefore'], 'Sinon,' => $step['otherwise']] as $label => $value) {

				if($value !== NULL) {
					$text .= '  '.$label.' '.$value."\n";
				}

			}

			if($commands['lines'] !== NULL) {
				$label = (self::getRefusalLime($step) !== NULL) ? 'étape refusée' : (($step['gesture'] === 'poser') ? 'ligne posée dans la crontab' : 'ligne retirée de la crontab');
				$text .= '  ['.$label.']'."\n".'    '.str_replace("\n", "\n    ", $commands['lines'])."\n";
			}

			foreach(['controle' => $commands['control'], ($commands['manual'] ? 'à la main' : 'jouer').($step['account'] !== NULL ? ', compte '.$step['account'] : '') => $commands['play'], 'retour' => $commands['back']] as $label => $command) {

				if($command !== NULL) {
					$text .= '  ['.$label.']'."\n".'    '.str_replace("\n", "\n    ", $command)."\n";
				}

			}

		}

		return $text;

	}

	/**
	 * @param array<int, array> $plan ce que `getPlan()` rend
	 */
	public static function getPlanText(string $name, array $plan): string {

		$text = $name."\n";

		foreach($plan as $line) {
			$text .= 'Étape '.$line['number']."\t".$line['class'].($line['code'] !== NULL ? ' '.$line['code'] : '')."\n".($line['message'] !== NULL ? $line['message']."\n" : '');
		}

		return $text;

	}

	private static function getStepText(array $step): string {

		$text = 'Étape '.$step['number'].' · '.$step['title'].' ('.($step['nature'] ?? 'nature illisible');

		if($step['servers'] !== []) {
			$text .= ', '.implode(' et ', $step['servers']);
		}

		if($step['posts'] !== NULL) {

			$text .= match($step['posts']['mode']) {
				'tous' => ', tous les postes',
				'un' => ', un seul poste, '.$step['posts']['detail'],
				'liste' => ', postes '.implode(' et ', $step['posts']['names']),
			};

		}

		if($step['moment'] !== NULL) {
			$text .= ', '.$step['moment'];
		}

		if($step['writes'] !== NULL) {
			$text .= $step['writes'] ? ', écrit' : ', n\'écrit rien';
		}

		return $text.')';

	}

}
?>
