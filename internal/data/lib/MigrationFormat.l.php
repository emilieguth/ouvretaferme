<?php
namespace data;

/**
 * Le lecteur des migrations à étapes : il prend le texte d'un `.md` de `migration/` et rend ses étapes
 * typées, ou ses refus, chacun avec un code qui ne change pas et la ligne qui le cause. La grammaire est
 * dite dans `migration/README.md`, « Le format à étapes », et ses cas dans
 * `internal/data/test/migration-format/`.
 *
 * Il ne lit que le texte : ni la base, ni l'horloge, ni le serveur, ni l'existence d'un script ou d'une
 * route. Un même fichier se lit donc pareil partout, et un second lecteur écrit dans un autre dépôt
 * s'éprouve sur les mêmes cas. Ce qu'on fait d'une étape lue (la montrer, la contrôler, la jouer) est
 * dans `MigrationPlayLib`.
 *
 * Ce que `read()` rend, et que `data/migration format=json` imprime tel quel :
 *
 *   steps[]      number, title, line, nature, servers[], posts{mode, names[], detail}, moment, notBefore,
 *                notAfter, writes, irreversible, back, after[], values{<nom>: {origin, step, json, pattern,
 *                detail}}, condition{value, operator, number}, otherwise, stop{kind, keys[], text},
 *                expected, blocking, route, arguments[], gesture, account, readBefore, permanent,
 *                replaces[]{from, to}, controlled, blocks[]{language, role, line, code}, alone
 *   refusals[]   code, line, step, message
 *
 * Une clé absente du fichier vaut NULL, une liste vide ou FALSE, sauf `blocking`, TRUE sans `Bloquant :
 * non`. `irreversible` est NULL quand l'étape dit `non`. `after` porte l'étape précédente quand le
 * fichier ne dit rien. `alone` dit qu'une étape se jouerait sans personne : un script, ou une étape
 * `php`, `configure`, `migrate` ou `crontab` qui écrit, se contrôle, ne détruit rien, ne porte ni condition ni
 * valeur qu'une personne fournit : l'heure de début du déroulé, `data/migration` la reçoit par `start=`.
 * Une crontab n'a pas de bloc de contrôle, le sien se lit dans ses lignes. Une étape `migrate` compte
 * avec elles : elle n'a pas de bloc `jouer`, la routine de `data/migrate` la joue. Les étapes d'un
 * fichier refusé sont rendues quand même, pour que le refus se lise à côté de ce qui a été compris, mais
 * elles ne se jouent pas.
 *
 * `controlled` dit que le fichier est daté du `CONTROLLED_SINCE` ou après, par la date de son titre
 * `# AAAA-MM-JJ · …` : une étape `système` ou `mysql` y porte un contrôle, et sa clé « Attendu » est la
 * ligne que ce contrôle compare, caractère pour caractère. Un fichier d'avant n'est pas réécrit après
 * son push, ses étapes se lisent comme elles ont été écrites.
 */
class MigrationFormatLib {

	// Change quand la forme de ce que `read()` rend change, pour qu'un lecteur de la sortie json le voie.
	const FORMAT = 1;

	const NATURES = ['script', 'php', 'configure', 'migrate', 'crontab', 'secret', 'mysql', 'système', 'geste'];
	const SERVERS = ['production', 'démo', 'bac à sable', 'dev', 'poste'];
	const SERVER_POST = 'poste';

	/**
	 * `avant les scripts` est la place que l'exécutant de Mycelium connait entre le code d'un palier et
	 * ses scripts (`\mycelium\ExecutorLib::MOMENT_CODE`), `après le code` celle qui suit les scripts.
	 */
	const MOMENTS = ['avant le code', 'avant les scripts', 'après le code', 'hors mise en production'];

	const LANGUAGES = ['php', 'bash', 'sql', 'crontab'];
	const ROLES = ['jouer', 'controle', 'retour'];

	const VERDICT_DONE = 'DEJA JOUEE';
	const VERDICT_TO_PLAY = 'A JOUER';

	/**
	 * La date de titre à partir de laquelle une étape `système` ou `mysql` porte un contrôle qu'une machine
	 * lit. Le lecteur ne connait pas le nom du fichier, seulement son texte : la date est celle du titre, que
	 * `MigrationFormatSentinel` tient égale à celle du nom.
	 */
	const CONTROLLED_SINCE = '2026-11-28';

	/**
	 * La date de titre à partir de laquelle une étape `secret` qui nomme la démo ou le bac à sable avec un autre
	 * serveur ne fait que changer une ligne de propriété (`Remplace`), sans valeur qu'une personne tape : une
	 * valeur saisie pour la démo ou le bac à sable va dans une étape qui ne nomme qu'eux, pour qu'ils ne
	 * reçoivent pas la clé tierce de la production (décidé le 2026-11-28). Comme pour `CONTROLLED_SINCE`, un
	 * fichier d'avant n'est pas réécrit.
	 */
	const SEPARATED_SINCE = '2026-11-28';

	// Les serveurs dont le secret ne reçoit pas ce que la production reçoit
	const SERVERS_SEPARATED = ['démo', 'bac à sable'];

	// Les titres du format d'avant, qu'un fichier à étapes ne porte plus.
	const TITLES_FORMER = ['## Vérifier', '## Jouer', '## En production', '## ⚠️ Irréversible'];

	const KEYS = [
		'Nature', 'Serveurs', 'Postes', 'Moment', 'Pas avant', 'Pas après', 'Écrit', 'Irréversible', 'Retour', 'Après',
		'Si', 'Sinon', 'Arrêt si', 'Attendu', 'Route', 'Arguments', 'Geste', 'Compte', 'Lire avant', 'Outil permanent',
		'Bloquant',
	];

	// Les clés propres à une nature, TRUE quand elle les exige.
	const KEYS_NATURE = [
		'php' => ['Arrêt si' => FALSE, 'Bloquant' => FALSE],
		'configure' => ['Route' => TRUE, 'Arguments' => FALSE, 'Outil permanent' => FALSE, 'Arrêt si' => FALSE, 'Bloquant' => FALSE],
		'migrate' => [],
		'crontab' => ['Geste' => TRUE, 'Compte' => FALSE],
		'secret' => [],
		'mysql' => ['Compte' => TRUE],
		'système' => ['Compte' => TRUE],
		'geste' => [],
	];

	const BLOCK_REQUIRED = 'required';
	const BLOCK_OPTIONAL = 'optional';
	// Exigé quand l'étape écrit, refusé sinon : une étape qui n'écrit rien n'a rien à contrôler.
	const BLOCK_WRITES = 'writes';

	// Par nature et par rôle, les langages admis et le régime du bloc. Un rôle absent est refusé.
	const BLOCKS = [
		'script' => [],
		'php' => ['jouer' => [['php'], self::BLOCK_REQUIRED], 'controle' => [['php'], self::BLOCK_WRITES], 'retour' => [['php'], self::BLOCK_OPTIONAL]],
		'configure' => ['controle' => [['php'], self::BLOCK_WRITES], 'retour' => [['php'], self::BLOCK_OPTIONAL]],
		'migrate' => ['controle' => [['php'], self::BLOCK_REQUIRED], 'retour' => [['php'], self::BLOCK_OPTIONAL]],
		'crontab' => ['jouer' => [['crontab'], self::BLOCK_REQUIRED]],
		'secret' => ['jouer' => [['php'], self::BLOCK_REQUIRED], 'controle' => [['php'], self::BLOCK_REQUIRED]],
		'mysql' => ['jouer' => [['sql'], self::BLOCK_REQUIRED], 'controle' => [['php', 'sql'], self::BLOCK_OPTIONAL], 'retour' => [['sql'], self::BLOCK_OPTIONAL]],
		'système' => ['jouer' => [['bash'], self::BLOCK_REQUIRED], 'controle' => [['bash'], self::BLOCK_OPTIONAL], 'retour' => [['bash'], self::BLOCK_OPTIONAL]],
		'geste' => ['jouer' => [['bash'], self::BLOCK_OPTIONAL], 'controle' => [['bash'], self::BLOCK_OPTIONAL], 'retour' => [['bash'], self::BLOCK_OPTIONAL]],
	];

	// Les natures qui écrivent toujours, et celles dont la sortie se lit.
	const NATURES_WRITING = ['migrate', 'crontab', 'secret'];
	const NATURES_POST = ['système', 'geste'];

	// Les natures que le jeu lance lui-même. Quand l'étape n'écrit rien, il compare sa dernière ligne à la clé « Attendu », caractère pour caractère.
	// Les mêmes que `MigrationPlayLib::NATURES_PLAYED`, redites ici parce que le lecteur ne dépend d'aucune autre classe.
	const NATURES_PLAYED = ['php', 'configure', 'migrate', 'crontab'];

	// Les natures dont les valeurs sont tapées sans écho, des clés et des mots de passe. Reprise par « comme »
	// dans une autre nature, une telle valeur y serait tapée avec écho, puis passée en argument d'une commande.
	const NATURES_HIDDEN = ['secret', 'mysql'];

	/**
	 * L'environnement qu'une ligne de crontab écrit en clair, par serveur. Les mêmes mots que les
	 * constantes `ENV_*`, redits ici parce que le lecteur ne dépend pas de l'installation qui le porte.
	 */
	const ENVIRONMENTS = ['production' => 'prod', 'démo' => 'demo', 'bac à sable' => 'sandbox', 'dev' => 'dev'];

	const TITLE = '/^## Étape ([1-9]\d*) · (\S.*)$/u';
	const TITLE_FILE = '/^# (\d{4}-\d{2}-\d{2}) · \S/u';
	const KEY = '/^- ([^:]+?) : (\S.*)$/u';
	const VALUE_NAME = '/^[A-Za-z][A-Za-z0-9]*$/D';
	const PLACEHOLDER = '/\{([A-Za-z][A-Za-z0-9]*)\}/';
	const DATE = '/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})$/D';
	// L'action s'écrit comme dans une ligne de crontab (CRONTAB).
	const ROUTE = '/^[A-Za-z][A-Za-z0-9_]*\/configure\/[A-Za-z][A-Za-z0-9_\/]*(?::[A-Za-z0-9]+)?$/D';
	// Un argument parmi d'autres, chacun suivi d'une espace sauf le dernier : sa clé, puis sa valeur nue ou entre
	// guillemets droits, où seule l'espace s'ajoute. Rien qu'un shell lise autrement ne passe, ni guillemet,
	// ni barre oblique inverse, ni dollar, ni accent grave, ni point-virgule, ni tabulation.
	const ARGUMENT = '/\G([A-Za-z][A-Za-z0-9_.-]*)=(?:"((?:[A-Za-z0-9_.,:@\/+= -]|\{[A-Za-z][A-Za-z0-9]*\})*)"|((?:[A-Za-z0-9_.,:@\/+=-]|\{[A-Za-z][A-Za-z0-9]*\})*))(?: (?!$)|$)/D';
	const ACCOUNT = '/^[a-z_][a-z0-9_-]*$/D';
	const POSTS_LIST = '/^[a-z][a-z0-9-]*(?:, [a-z][a-z0-9-]*)*$/D';
	const POSTS_ONE = '/^un seul, (\S.*)$/u';
	const AFTER = '/^étape \d+(?:, étape \d+)*$/Du';

	// Les lignes d'un `.md` qui nomment un autre fichier de `migration/` à jouer d'abord, avec leur suite en retrait
	const ORDER_BEFORE = '/^- Avant : (.+(?:\n[ \t]+\S.*)*)$/mu';
	const ORDER_AFTER = '/^- Après : (.+(?:\n[ \t]+\S.*)*)$/mu';
	const CONDITION = '/^([A-Za-z][A-Za-z0-9]*) (>=|<=|!=|>|<|=) (\d+)$/D';
	const ORIGIN_OUTPUT_JSON = '/^sortie de l[\'’]étape (\d+), json ([A-Za-z0-9_.]+)$/Du';
	const ORIGIN_OUTPUT_PATTERN = '/^sortie de l[\'’]étape (\d+), motif « (.+) »$/Du';
	const ORIGIN_SAME = '/^comme à l[\'’]étape (\d+)$/Du';
	const ORIGIN_INPUT = '/^saisie, (\S.*)$/u';
	const ORIGIN_START = '/^début du déroulé$/Du';
	const STOP_JSON_FILLED = '/^json ([A-Za-z0-9_.]+(?:, [A-Za-z0-9_.]+)*) non vide$/D';
	const STOP_JSON_POSITIVE = '/^json ([A-Za-z0-9_.]+) > 0$/D';
	const STOP_OUTPUT = '/^sortie contient « (.+) »$/Du';
	/**
	 * La clé « Remplace » d'une étape `secret`, qu'une étape répète pour chaque ligne : deux propriétés
	 * statiques, ou deux méthodes statiques suivies de `()`, nommées depuis la racine, entre accents graves.
	 * La ligne du secret qui écrit la première propriété passe à la seconde et garde sa valeur, celle qui
	 * appelle la première méthode appelle la seconde et garde ses arguments.
	 */
	const REPLACE_KEY = 'Remplace';
	const REPLACE = '/^`(\\\\[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*::(?:\$[A-Za-z_][A-Za-z0-9_]*|[A-Za-z_][A-Za-z0-9_]*\(\)))` par `(\\\\[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*::(?:\$[A-Za-z_][A-Za-z0-9_]*|[A-Za-z_][A-Za-z0-9_]*\(\)))`$/D';

	// Une valeur écrite entière entre deux accents graves, comme le reste du fichier écrit le code dans sa prose.
	const CODE = '/^`([^`]+)`$/D';
	/**
	 * Les lignes `Avant :` et `Après :` d'un `.md`, avec leur suite en retrait, ou NULL sans aucune. Toutes deux
	 * nomment un autre fichier de `migration/` qui se joue d'abord (migration/README.md, « Le format »).
	 */
	public static function getOrderLines(string $content): ?string {

		preg_match_all(self::ORDER_BEFORE, $content, $before);
		preg_match_all(self::ORDER_AFTER, $content, $after);

		$lines = [...$before[1], ...$after[1]];

		return ($lines === []) ? NULL : implode("\n", $lines);

	}

	/**
	 * Ces lignes nomment-elles l'un de ces fichiers, par son nom entier, avec ou sans `.md`.
	 *
	 * @param list<string> $names
	 */
	public static function isNamed(?string $order, array $names): bool {

		if($order === NULL) {
			return FALSE;
		}

		return array_any($names, fn(string $name) => preg_match('/(?<![A-Za-z0-9-])'.preg_quote($name, '/').'(?:\.md)?(?![A-Za-z0-9-])/', $order) === 1);

	}

	/**
	 * Les fichiers de `$names` qui attendent l'un des fichiers de `$retained` : leurs lignes `Avant :` ou `Après :`
	 * en nomment un, ou, de proche en proche, un fichier qui l'attend déjà. Chacun avec le fichier de `$retained`
	 * dont il dépend. L'exécutant de mise en production y laisse les arrêts d'une étape retenue, `data/upgrade` les
	 * scripts qui l'attendent : la même règle des deux côtés.
	 *
	 * @param list<string> $retained
	 * @param list<string> $names
	 * @param \Closure(string): ?string $getOrder les lignes d'ordre d'un fichier (`getOrderLines()`)
	 * @return array<string, string>
	 */
	public static function getAwaiting(array $retained, array $names, \Closure $getOrder): array {

		$awaiting = [];

		if($retained === []) {
			return $awaiting;
		}

		$names = array_values(array_diff(array_unique($names), $retained));

		do {

			$found = [];

			foreach($names as $name) {

				if(array_key_exists($name, $awaiting)) {
					continue;
				}

				$order = $getOrder($name);
				$named = array_find([...$retained, ...array_keys($awaiting)], fn(string $other) => self::isNamed($order, [$other]));

				if($named !== NULL) {
					$found[$name] = $awaiting[$named] ?? $named;
				}

			}

			$awaiting += $found;

		} while($found !== []);

		return $awaiting;

	}

	/**
	 * Une ligne de crontab entière, ancrée aux deux bouts : ni `%`, que cron lit comme une fin de commande,
	 * ni `;`, `|` ou `>`, qu'un shell lirait. La route est celle de Lime, chaque argument `clé=valeur`.
	 * Le Lime lancé est celui de Ouvretaferme ou celui de Mycelium, qui recopie ce lecteur, et aucun autre :
	 * le texte seul ne dit pas de quel dépôt vient le fichier. Le jeu ne touche que les lignes du Lime de son
	 * installation. Le chemin ne se capture pas, l'environnement reste
	 * `$match[1]` pour qui lit la ligne avec ce motif.
	 */
	const CRONTAB = '/^(?:[0-9*\/,-]+[ \t]+){5}php \/var\/www\/(?:otf|mycelium)\/framework\/lime\.php -e ([a-z]+) [A-Za-z][A-Za-z0-9]*(?:\/[A-Za-z0-9]+)+(?::[A-Za-z0-9]+)?(?: [A-Za-z][A-Za-z0-9_.-]*=[A-Za-z0-9_.,:-]+)*$/D';
	const ENVIRONMENT_WRITTEN = '/lime\.php\b[^\n]*?\s-e/';

	public static function isStepped(string $content): bool {

		$refusals = [];

		// Le découpage ne compte qu'un titre d'étape écrit hors d'un bloc : un fichier du format d'avant
		// qui en cite un dans un exemple n'est pas à étapes.
		return self::split(explode("\n", str_replace("\r\n", "\n", $content)), $refusals) !== [];

	}

	/**
	 * @return array{steps: array<int, array>, refusals: array<int, array{code: string, line: int, step: ?int, message: string}>}
	 */
	public static function read(string $content): array {

		$refusals = [];
		$lines = explode("\n", str_replace("\r\n", "\n", $content));
		$raws = self::split($lines, $refusals);
		$date = (preg_match(self::TITLE_FILE, $lines[0], $match) === 1) ? $match[1] : NULL;
		$controlled = ($date !== NULL and strcmp($date, self::CONTROLLED_SINCE) >= 0);
		$separated = ($date !== NULL and strcmp($date, self::SEPARATED_SINCE) >= 0);

		if($raws === []) {
			$refusals[] = self::refuse('aucune-etape', 1, NULL, 'Le fichier ne porte aucun titre « ## Étape N · … ».');
		}

		$steps = [];

		foreach($raws as $position => $raw) {

			if($raw['number'] !== $position + 1) {
				$refusals[] = self::refuse('numero', $raw['line'], $raw['number'], 'L\'étape attendue ici porte le numéro '.($position + 1).'.');
			}

			$steps[] = self::type($raw, $raws, $controlled, $separated, $refusals);

		}

		usort($refusals, fn(array $a, array $b) => [$a['line'], $a['code']] <=> [$b['line'], $b['code']]);

		return ['steps' => $steps, 'refusals' => $refusals];

	}

	/**
	 * Découpe le fichier en étapes brutes : leur titre, leurs clés, leurs valeurs et leurs blocs, avec la
	 * ligne de chacun. Ce qui précède la première étape est de la prose, que personne ne lit ici.
	 */
	private static function split(array $lines, array &$refusals): array {

		$raws = [];
		$current = NULL;
		$fence = NULL;
		$continued = NULL;

		foreach($lines as $index => $text) {

			$line = $index + 1;
			$number = ($current === NULL) ? NULL : $raws[$current]['number'];

			if($fence !== NULL) {

				if(preg_match('/^(`{3,})\s*$/', $text, $match) === 1 and strlen($match[1]) >= $fence['length']) {

					if($current !== NULL) {
						$raws[$current]['blocks'][] = ['language' => $fence['language'], 'role' => $fence['role'], 'line' => $fence['line'], 'code' => implode("\n", $fence['code'])];
					}

					$fence = NULL;

				} else {
					$fence['code'][] = $text;
				}

				continue;

			}

			if(preg_match('/^(`{3,})(.*)$/', $text, $match) === 1) {

				$fence = ['length' => strlen($match[1]), 'line' => $line, 'language' => NULL, 'role' => NULL, 'code' => []];
				$continued = NULL;

				if($current !== NULL) {

					$label = explode(' ', trim($match[2]));

					if(count($label) === 2 and in_array($label[0], self::LANGUAGES, TRUE) and in_array($label[1], self::ROLES, TRUE)) {
						[$fence['language'], $fence['role']] = $label;
					} else {
						$refusals[] = self::refuse('bloc-etiquette', $line, $number, 'Un bloc d\'étape s\'ouvre par un langage ('.implode(', ', self::LANGUAGES).') suivi d\'un rôle ('.implode(', ', self::ROLES).').');
					}

				}

				continue;

			}

			if(str_starts_with($text, '## ')) {

				$continued = NULL;

				if(preg_match(self::TITLE, $text, $match) === 1) {

					$raws[] = ['number' => (int)$match[1], 'title' => rtrim($match[2]), 'line' => $line, 'keys' => [], 'values' => [], 'replaces' => [], 'blocks' => []];
					$current = count($raws) - 1;

				} else if(in_array(rtrim($text), self::TITLES_FORMER, TRUE)) {
					$refusals[] = self::refuse('titre-ancien', $line, $number, 'Un fichier à étapes ne porte plus le titre « '.rtrim($text).' ».');
				} else if(str_starts_with($text, '## Étape')) {
					$refusals[] = self::refuse('titre-etape', $line, $number, 'Un titre d\'étape s\'écrit « ## Étape N · <ce que fait l\'étape> ».');
				} else if($current !== NULL) {
					$refusals[] = self::refuse('titre-hors-etape', $line, $number, 'Aucun autre titre « ## » ne suit la première étape.');
				}

				continue;

			}

			if($current === NULL) {
				continue;
			}

			if(trim($text) === '') {
				$continued = NULL;
				continue;
			}

			// La suite d'une valeur, en retrait sous sa clé comme sous une ligne `- Avant :` d'en-tête.
			if($continued !== NULL and preg_match('/^[ \t]+\S/', $text) === 1) {

				// Une clé en retrait serait avalée par la phrase qui la précède, et sa règle avec elle.
				if(str_starts_with(trim($text), '- ')) {
					$refusals[] = self::refuse('cle-en-retrait', $line, $number, 'Une clé s\'écrit au bord de la ligne, pas en retrait sous une autre.');
					continue;
				}

				// La place de chaque jonction, pour qu'une valeur entre guillemets ne passe pas d'une ligne à l'autre
				$raws[$current][$continued[0]][$continued[1]]['joins'][] = strlen($raws[$current][$continued[0]][$continued[1]]['value']);
				$raws[$current][$continued[0]][$continued[1]]['value'] .= ' '.trim($text);
				continue;
			}

			$continued = NULL;

			if(str_starts_with($text, '- ') === FALSE) {
				$refusals[] = self::refuse('texte-dans-etape', $line, $number, 'Une étape ne porte que des clés et des blocs, ce qu\'un humain doit lire va dans « Lire avant ».');
				continue;
			}

			if($raws[$current]['blocks'] !== []) {
				$refusals[] = self::refuse('cle-apres-bloc', $line, $number, 'Les clés d\'une étape précèdent ses blocs.');
				continue;
			}

			if(preg_match(self::KEY, $text, $match) !== 1) {
				$refusals[] = self::refuse('cle-mal-formee', $line, $number, 'Une clé s\'écrit « - Clé : valeur ».');
				continue;
			}

			$key = $match[1];
			$entry = ['value' => rtrim($match[2]), 'line' => $line, 'joins' => []];

			if(str_starts_with($key, 'Valeur ')) {

				$name = substr($key, strlen('Valeur '));

				if(preg_match(self::VALUE_NAME, $name) !== 1) {
					$refusals[] = self::refuse('valeur-nom', $line, $number, 'Le nom d\'une valeur ne porte que des lettres sans accent et des chiffres.');
				} else if(array_key_exists($name, $raws[$current]['values'])) {
					$refusals[] = self::refuse('cle-en-double', $line, $number, 'La valeur « '.$name.' » est déclarée deux fois.');
				} else {
					$raws[$current]['values'][$name] = $entry;
					$continued = ['values', $name];
				}

			} else if($key === self::REPLACE_KEY) {
				$raws[$current]['replaces'][] = $entry;
				$continued = ['replaces', count($raws[$current]['replaces']) - 1];
			} else if(in_array($key, self::KEYS, TRUE) === FALSE) {
				$refusals[] = self::refuse('cle-inconnue', $line, $number, 'La clé « '.$key.' » n\'est pas du vocabulaire.');
			} else if(array_key_exists($key, $raws[$current]['keys'])) {
				$refusals[] = self::refuse('cle-en-double', $line, $number, 'La clé « '.$key.' » est écrite deux fois.');
			} else {
				$raws[$current]['keys'][$key] = $entry;
				$continued = ['keys', $key];
			}

		}

		if($fence !== NULL) {

			$refusals[] = self::refuse('bloc-non-ferme', $fence['line'], ($current === NULL) ? NULL : $raws[$current]['number'], 'Le bloc ouvert ici ne se ferme pas.');

			// Rangé quand même à son étape, pour que le refus ne se double pas d'un bloc dit manquant.
			if($current !== NULL) {
				$raws[$current]['blocks'][] = ['language' => $fence['language'], 'role' => $fence['role'], 'line' => $fence['line'], 'code' => implode("\n", $fence['code'])];
				$raws[$current]['unclosed'] = $fence['line'];
			}

		}

		return $raws;

	}

	/**
	 * Type une étape brute et relève ce que sa nature refuse.
	 */
	private static function type(array $raw, array $raws, bool $controlled, bool $separated, array &$refusals): array {

		$number = $raw['number'];
		$keys = $raw['keys'];

		$step = [
			'number' => $number,
			'title' => $raw['title'],
			'line' => $raw['line'],
			'nature' => NULL,
			'servers' => [],
			'posts' => NULL,
			'moment' => NULL,
			'notBefore' => NULL,
			'notAfter' => NULL,
			'writes' => NULL,
			'irreversible' => NULL,
			'back' => NULL,
			'after' => ($number > 1) ? [$number - 1] : [],
			'values' => [],
			'condition' => NULL,
			'otherwise' => NULL,
			'stop' => NULL,
			'expected' => NULL,
			'blocking' => TRUE,
			'route' => NULL,
			'arguments' => [],
			'gesture' => NULL,
			'account' => NULL,
			'readBefore' => NULL,
			'permanent' => FALSE,
			'replaces' => [],
			'controlled' => $controlled,
			'blocks' => $raw['blocks'],
			'alone' => FALSE,
		];

		$refuse = function(string $code, int $line, string $message) use (&$refusals, $number): void {
			$refusals[] = self::refuse($code, $line, $number, $message);
		};

		$nature = $keys['Nature']['value'] ?? NULL;

		if($nature === NULL) {
			$refuse('cle-manquante', $raw['line'], 'La clé « Nature » manque.');
			return $step;
		}

		if(in_array($nature, self::NATURES, TRUE) === FALSE) {
			$refuse('nature', $keys['Nature']['line'], 'La nature se choisit parmi '.implode(', ', self::NATURES).'.');
			return $step;
		}

		$step['nature'] = $nature;

		if($nature === 'script') {

			// Le moment, le contrôle, l'irréversible et l'heure d'un script viennent de son `.php`.
			foreach([...array_values(array_diff_key($keys, ['Nature' => NULL])), ...array_values($raw['values']), ...$raw['replaces']] as $entry) {
				$refuse('cle-interdite', $entry['line'], 'Une étape de nature script ne porte que sa nature, le reste se lit dans le script.');
			}

			foreach($raw['blocks'] as $block) {
				$refuse('bloc-interdit', $block['line'], 'Une étape de nature script ne porte aucun bloc.');
			}

			$step['alone'] = TRUE;

			return $step;

		}

		$missing = function(string $key) use ($keys, $raw, $refuse): bool {

			if(array_key_exists($key, $keys)) {
				return FALSE;
			}

			$refuse('cle-manquante', $raw['line'], 'La clé « '.$key.' » manque.');
			return TRUE;

		};

		$forbidden = function(string $key, string $reason) use ($keys, $refuse): void {

			if(array_key_exists($key, $keys)) {
				$refuse('cle-interdite', $keys[$key]['line'], $reason);
			}

		};

		foreach(array_keys(array_diff_key(array_merge(...array_values(self::KEYS_NATURE)), self::KEYS_NATURE[$nature])) as $key) {
			$forbidden($key, 'La clé « '.$key.' » ne vaut pas pour la nature '.$nature.'.');
		}

		foreach(self::KEYS_NATURE[$nature] as $key => $required) {

			if($required) {
				$missing($key);
			}

		}

		// Serveurs, Postes

		if($missing('Serveurs') === FALSE) {

			$servers = explode(', ', $keys['Serveurs']['value']);

			if(array_diff($servers, self::SERVERS) !== [] or count(array_unique($servers)) !== count($servers)) {
				$refuse('valeur-de-cle', $keys['Serveurs']['line'], 'Les serveurs se choisissent parmi '.implode(', ', self::SERVERS).', séparés par une virgule et une espace.');
			} else if(in_array(self::SERVER_POST, $servers, TRUE) and in_array($nature, self::NATURES_POST, TRUE) === FALSE) {
				$refuse('valeur-de-cle', $keys['Serveurs']['line'], 'Seul un geste ou une commande système se fait sur un poste.');
			} else if($nature === 'geste' and $servers !== [self::SERVER_POST]) {
				$refuse('valeur-de-cle', $keys['Serveurs']['line'], 'Un geste se fait hors des serveurs, donc sur un poste.');
			} else if($nature === 'crontab' and in_array('démo', $servers, TRUE)) {
				// La démo tourne sans crontab depuis le 2026-11-14 (main/main/conf/demo/README.md) : une ligne posée là serait la première
				$refuse('valeur-de-cle', $keys['Serveurs']['line'], 'La démo n\'a pas de crontab, aucune ligne ne s\'y pose.');
			} else {
				$step['servers'] = $servers;
			}

		}

		if(in_array(self::SERVER_POST, $step['servers'], TRUE)) {

			if($missing('Postes') === FALSE) {

				$posts = $keys['Postes']['value'];

				if($posts === 'tous') {
					$step['posts'] = ['mode' => 'tous', 'names' => [], 'detail' => NULL];
				} else if(preg_match(self::POSTS_ONE, $posts, $match) === 1) {
					$step['posts'] = ['mode' => 'un', 'names' => [], 'detail' => $match[1]];
				} else if(preg_match(self::POSTS_LIST, $posts) === 1) {
					$step['posts'] = ['mode' => 'liste', 'names' => explode(', ', $posts), 'detail' => NULL];
				} else {
					$refuse('valeur-de-cle', $keys['Postes']['line'], 'Les postes se disent « tous », « un seul, <lequel> » ou par leurs noms séparés par une virgule et une espace.');
				}

			}

		} else if($step['servers'] !== []) {
			$forbidden('Postes', 'La clé « Postes » ne vaut que pour une étape dont les serveurs comptent un poste.');
		}

		// Moment, fenêtre

		if($missing('Moment') === FALSE) {

			if(in_array($keys['Moment']['value'], self::MOMENTS, TRUE)) {
				$step['moment'] = $keys['Moment']['value'];
			} else {
				$refuse('valeur-de-cle', $keys['Moment']['line'], 'Le moment se choisit parmi '.implode(', ', self::MOMENTS).'.');
			}

		}

		foreach(['Pas avant' => 'notBefore', 'Pas après' => 'notAfter'] as $key => $property) {

			if(array_key_exists($key, $keys) === FALSE) {
				continue;
			}

			if(self::isDate($keys[$key]['value'])) {
				$step[$property] = $keys[$key]['value'];
			} else {
				$refuse('valeur-de-cle', $keys[$key]['line'], 'Une heure s\'écrit AAAA-MM-JJ HH:MM, à l\'heure de Paris.');
			}

		}

		if($step['notBefore'] !== NULL and $step['notAfter'] !== NULL and $step['notAfter'] <= $step['notBefore']) {
			$refuse('fenetre', $keys['Pas après']['line'], 'La fenêtre se ferme avant de s\'ouvrir.');
		}

		// Écrit, Irréversible, Retour

		if($missing('Écrit') === FALSE) {

			if(in_array($keys['Écrit']['value'], ['oui', 'non'], TRUE) === FALSE) {
				$refuse('valeur-de-cle', $keys['Écrit']['line'], 'La clé « Écrit » vaut oui ou non.');
			} else if($keys['Écrit']['value'] === 'non' and in_array($nature, self::NATURES_WRITING, TRUE)) {
				$refuse('valeur-de-cle', $keys['Écrit']['line'], 'Une étape de nature '.$nature.' écrit toujours.');
			} else {
				$step['writes'] = ($keys['Écrit']['value'] === 'oui');
			}

		}

		if($step['writes'] === TRUE) {

			if($missing('Irréversible') === FALSE and $keys['Irréversible']['value'] !== 'non') {
				$step['irreversible'] = $keys['Irréversible']['value'];
			}

			if($nature === 'crontab') {
				$forbidden('Retour', 'Le retour d\'une ligne de crontab est le geste inverse, il ne se redit pas.');
			} else if($missing('Retour') === FALSE) {
				$step['back'] = $keys['Retour']['value'];
			}

		} else if($step['writes'] === FALSE) {

			$forbidden('Irréversible', 'Une étape qui n\'écrit rien ne détruit rien.');
			$forbidden('Retour', 'Une étape qui n\'écrit rien n\'a rien à défaire.');

		}

		// Après

		if(array_key_exists('Après', $keys)) {

			if(preg_match(self::AFTER, $keys['Après']['value']) !== 1) {
				$refuse('valeur-de-cle', $keys['Après']['line'], 'La clé « Après » s\'écrit « étape N » ou « étape N, étape M ».');
			} else {

				preg_match_all('/\d+/', $keys['Après']['value'], $match);
				$after = array_map(intval(...), $match[0]);

				if(max($after) >= $number or min($after) < 1) {
					$refuse('valeur-de-cle', $keys['Après']['line'], 'Une étape ne suit que des étapes qui la précèdent.');
				} else {
					$step['after'] = $after;
				}

			}

		}

		// Valeurs

		foreach($raw['values'] as $name => $entry) {

			$value = self::readOrigin($entry['value']);

			if($value === NULL) {
				$refuse('valeur-origine', $entry['line'], 'Une valeur vient de « sortie de l\'étape N, json <clé> », « sortie de l\'étape N, motif « … » », « comme à l\'étape N », « saisie, <d\'où elle vient> » ou « début du déroulé ».');
				continue;
			}

			if($value['step'] !== NULL) {

				$source = array_find($raws, fn(array $other) => $other['number'] === $value['step']);

				if($value['step'] >= $number or $source === NULL) {
					$refuse('valeur-etape', $entry['line'], 'La valeur « '.$name.' » vient d\'une étape qui ne précède pas celle-ci.');
					continue;
				}

				if($value['origin'] === 'comme' and array_key_exists($name, $source['values']) === FALSE) {
					$refuse('valeur-etape', $entry['line'], 'L\'étape '.$value['step'].' ne déclare pas la valeur « '.$name.' ».');
					continue;
				}

				// `play=1` ne reçoit l'heure du déroulé que par `start=` : elle se déclare à chaque étape qui l'emploie.
				// Une origine que l'étape source écrit mal se lit NULL, et c'est à cette étape qu'elle est refusée
				if($value['origin'] === 'comme' and (self::readOrigin($source['values'][$name]['value'])['origin'] ?? NULL) === 'debut') {
					$refuse('valeur-etape', $entry['line'], 'La valeur « '.$name.' » est l\'heure de début du déroulé, qui s\'écrit « début du déroulé » à chaque étape qui l\'emploie.');
					continue;
				}

				$sourceNature = $source['keys']['Nature']['value'] ?? NULL;

				if(
					$value['origin'] === 'comme' and
					in_array($sourceNature, self::NATURES_HIDDEN, TRUE) and
					in_array($nature, self::NATURES_HIDDEN, TRUE) === FALSE
				) {
					$refuse('valeur-sans-echo', $entry['line'], 'La valeur « '.$name.' » est tapée sans écho à l\'étape '.$value['step'].', de nature '.$sourceNature.', et seule une étape de nature '.implode(' ou ', self::NATURES_HIDDEN).' la reprend.');
					continue;
				}

			}

			$step['values'][$name] = $value;

		}

		// Remplace

		foreach($raw['replaces'] as $entry) {

			if($nature !== 'secret') {
				$refuse('cle-interdite', $entry['line'], 'La clé « Remplace » ne vaut que pour une étape de nature secret.');
			} else if(preg_match(self::REPLACE, $entry['value'], $match) !== 1 or $match[1] === $match[2]) {
				$refuse('valeur-de-cle', $entry['line'], 'La clé « Remplace » s\'écrit « `\\<package>\\<Classe>::$<propriété>` par `\\<package>\\<Classe>::$<propriété>` » ou « `\\<package>\\<Classe>::<méthode>()` par `\\<package>\\<Classe>::<méthode>()` », deux propriétés ou deux méthodes statiques différentes nommées depuis la racine.');
			} else if(str_ends_with($match[1], '()') !== str_ends_with($match[2], '()')) {
				$refuse('remplace-melange', $entry['line'], 'La clé « Remplace » change une propriété pour une propriété ou une méthode pour une méthode, et « '.$match[1].' » ne s\'écrit pas comme « '.$match[2].' ».');
			} else if(in_array($match[1], array_column($step['replaces'], 'from'), TRUE)) {
				$refuse('cle-en-double', $entry['line'], '« '.$match[1].' » est déjà remplacé par l\'étape.');
			} else {
				$step['replaces'][] = ['from' => $match[1], 'to' => $match[2]];
			}

		}

		if(
			$separated and
			$nature === 'secret' and
			array_intersect(self::SERVERS_SEPARATED, $step['servers']) !== [] and
			array_diff($step['servers'], self::SERVERS_SEPARATED) !== [] and
			($step['replaces'] === [] or array_any($step['values'], fn(array $value) => $value['origin'] === 'saisie'))
		) {
			$refuse('secret-bac-a-sable', $keys['Serveurs']['line'], 'Une étape secret d\'un fichier daté du '.self::SEPARATED_SINCE.' ou après qui nomme la démo ou le bac à sable avec un autre serveur ne fait que remplacer des propriétés ou des méthodes par « Remplace », sans valeur saisie. Une valeur saisie pour la démo ou le bac à sable va dans une étape qui ne nomme que la démo, le bac à sable ou les deux.');
		}

		// Si, Sinon, Arrêt si, Attendu

		if(array_key_exists('Si', $keys)) {

			if(preg_match(self::CONDITION, $keys['Si']['value'], $match) !== 1) {
				$refuse('valeur-de-cle', $keys['Si']['line'], 'Une condition s\'écrit « <valeur> <opérateur> <nombre> », l\'opérateur parmi >, >=, =, !=, <, <=.');
			} else if(array_key_exists($match[1], $raw['values']) === FALSE) {
				$refuse('valeur-non-declaree', $keys['Si']['line'], 'La condition porte sur « '.$match[1].' », que l\'étape ne déclare pas.');
			// Une valeur refusée plus haut n'est pas dans `values`
			} else if(($step['values'][$match[1]]['origin'] ?? NULL) === 'debut') {
				$refuse('valeur-de-cle', $keys['Si']['line'], 'Une condition compare une valeur en chiffres, et l\'heure de début du déroulé n\'en est pas une.');
			} else {
				$step['condition'] = ['value' => $match[1], 'operator' => $match[2], 'number' => (int)$match[3]];
			}

			if($missing('Sinon') === FALSE) {
				$step['otherwise'] = $keys['Sinon']['value'];
			}

		} else {
			$forbidden('Sinon', 'La clé « Sinon » ne vaut qu\'avec une clé « Si ».');
		}

		if(array_key_exists('Arrêt si', $keys) and array_key_exists('Arrêt si', self::KEYS_NATURE[$nature])) {

			$stop = $keys['Arrêt si']['value'];

			if(preg_match(self::STOP_JSON_FILLED, $stop, $match) === 1) {
				$step['stop'] = ['kind' => 'json-non-vide', 'keys' => explode(', ', $match[1]), 'text' => NULL];
			} else if(preg_match(self::STOP_JSON_POSITIVE, $stop, $match) === 1) {
				$step['stop'] = ['kind' => 'json-positif', 'keys' => [$match[1]], 'text' => NULL];
			} else if(preg_match(self::STOP_OUTPUT, $stop, $match) === 1) {
				$step['stop'] = ['kind' => 'sortie-contient', 'keys' => [], 'text' => $match[1]];
			} else {
				$refuse('valeur-de-cle', $keys['Arrêt si']['line'], 'Un arrêt s\'écrit « json <clé>[, <clé>] non vide », « json <clé> > 0 » ou « sortie contient « <texte> » ».');
			}

		}

		// Clés des natures

		if(array_key_exists('Route', $keys) and $nature === 'configure') {

			if(preg_match(self::ROUTE, $keys['Route']['value']) === 1) {
				$step['route'] = $keys['Route']['value'];
			} else {
				$refuse('valeur-de-cle', $keys['Route']['line'], 'Une route s\'écrit <package>/configure/<script>, ou <package>/configure/<script>:<action>.');
			}

		}

		if(array_key_exists('Arguments', $keys) and $nature === 'configure') {

			$arguments = self::readArguments($keys['Arguments']['value']);

			// Les arguments lus n'ont de guillemets qu'appariés et autour d'une valeur : une jonction précédée d'un
			// nombre impair est dans une valeur, qui se lirait avec une espace à la place du retour à la ligne écrit
			$split = ($arguments !== NULL and array_any($keys['Arguments']['joins'], fn(int $join) => substr_count($keys['Arguments']['value'], '"', 0, $join) % 2 === 1));

			if($split) {
				$refuse('valeur-de-cle', $keys['Arguments']['line'], 'Une valeur entre guillemets de l\'étape '.$number.' est écrite sur deux lignes, et se lirait jointe par une espace. Elle tient sur une seule ligne.');
			} else if($arguments !== NULL) {
				$step['arguments'] = $arguments;
			} else {
				$refuse('valeur-de-cle', $keys['Arguments']['line'], 'Les arguments s\'écrivent clé=valeur, séparés par une espace, sans environnement ni option. Une valeur qui porte une espace s\'écrit entre guillemets droits, clé="valeur", et aucune ne porte de guillemet.');
			}

		}

		if(array_key_exists('Outil permanent', $keys) and $nature === 'configure') {

			if($keys['Outil permanent']['value'] === 'oui') {
				$step['permanent'] = TRUE;
			} else {
				$refuse('valeur-de-cle', $keys['Outil permanent']['line'], 'La clé « Outil permanent » vaut oui, ou ne s\'écrit pas.');
			}

		}

		if(array_key_exists('Geste', $keys) and $nature === 'crontab') {

			if(in_array($keys['Geste']['value'], ['poser', 'retirer'], TRUE)) {
				$step['gesture'] = $keys['Geste']['value'];
			} else {
				$refuse('valeur-de-cle', $keys['Geste']['line'], 'Le geste d\'une crontab est poser ou retirer, une ligne modifiée fait deux étapes.');
			}

		}

		if(array_key_exists('Compte', $keys) and array_key_exists('Compte', self::KEYS_NATURE[$nature])) {

			if(preg_match(self::ACCOUNT, $keys['Compte']['value']) === 1) {
				$step['account'] = $keys['Compte']['value'];
			} else {
				$refuse('valeur-de-cle', $keys['Compte']['line'], 'Le compte est un nom de compte unix.');
			}

		}

		$step['readBefore'] = $keys['Lire avant']['value'] ?? NULL;

		self::checkBlocks($step, $raw, $refuse);

		// Attendu, qui dépend des blocs

		$controlSql = array_any($raw['blocks'], fn(array $block) => $block['role'] === 'controle' and $block['language'] === 'sql');
		$control = array_any($raw['blocks'], fn(array $block) => $block['role'] === 'controle');

		// Le bloc à copier relit seul une étape système ou mysql d'un fichier daté : sans contrôle, il ne dirait que le code de sortie
		if($controlled and $nature === 'système' and $control === FALSE and ($step['writes'] !== FALSE or array_key_exists('Attendu', $keys) === FALSE)) {
			$refuse('controle-manquant', $raw['line'], 'Une étape système d\'un fichier daté du '.self::CONTROLLED_SINCE.' ou après porte un bloc bash controle, ou, quand elle n\'écrit rien, la clé « Attendu » de sa dernière ligne.');
		} else if($controlled and $nature === 'mysql' and $control === FALSE) {
			$refuse('controle-manquant', $raw['line'], 'Une étape mysql d\'un fichier daté du '.self::CONTROLLED_SINCE.' ou après porte un bloc controle, php ou sql.');
		}

		if(array_key_exists('Attendu', $keys)) {

			if($controlSql or $step['writes'] === FALSE) {

				// Les accents graves disent que la valeur est du code, ils ne font pas partie de la ligne
				$expected = (preg_match(self::CODE, $keys['Attendu']['value'], $match) === 1) ? $match[1] : $keys['Attendu']['value'];

				// La dernière ligne d'une sortie perd ses espaces de fin, et une ligne faite d'espaces ne compte pas : une valeur qui en finit par une ne l'égale jamais
				if(($controlled or in_array($nature, self::NATURES_PLAYED, TRUE)) and (str_contains($expected, '`') or $expected !== rtrim($expected))) {
					$refuse('valeur-de-cle', $keys['Attendu']['line'], 'Le jeu compare la dernière ligne de l\'étape à la clé « Attendu », caractère pour caractère. La clé porte cette ligne telle que l\'étape l\'imprime, sans accent grave ni espace à la fin, ou entière entre deux accents graves.');
				} else {
					$step['expected'] = $expected;
				}

			} else {
				$refuse('cle-interdite', $keys['Attendu']['line'], 'La clé « Attendu » dit la dernière ligne que rend une étape qui n\'écrit rien, ou ce que rend un contrôle sql.');
			}

		} else if($controlSql) {
			$refuse('cle-manquante', $raw['line'], 'La clé « Attendu » manque, un contrôle sql ne rend pas de verdict.');
		}

		// Une lecture que le jeu compare à sa clé « Attendu » peut seule laisser passer un écart : ailleurs, rien ne dit ce qui était attendu
		if(array_key_exists('Bloquant', $keys) and array_key_exists('Bloquant', self::KEYS_NATURE[$nature])) {

			if($step['writes'] !== FALSE or array_key_exists('Attendu', $keys) === FALSE) {
				$refuse('cle-interdite', $keys['Bloquant']['line'], 'La clé « Bloquant » ne vaut que pour une étape qui n\'écrit rien et porte une clé « Attendu ».');
			} else if($keys['Bloquant']['value'] === 'non') {
				$step['blocking'] = FALSE;
			} else {
				$refuse('valeur-de-cle', $keys['Bloquant']['line'], 'La clé « Bloquant » vaut non, ou ne s\'écrit pas.');
			}

		}

		// Chaque {nom} est déclaré, chaque valeur déclarée sert

		$used = [];

		foreach($raw['blocks'] as $block) {

			preg_match_all(self::PLACEHOLDER, $block['code'], $match);

			foreach(array_unique($match[1]) as $name) {

				$used[$name] = TRUE;

				if(array_key_exists($name, $raw['values']) === FALSE) {
					$refuse('valeur-non-declaree', $block['line'], 'Le bloc emploie {'.$name.'}, que l\'étape ne déclare par aucune clé « Valeur '.$name.' ».');
				}

			}

			if($block['language'] === 'php' and $match[1] !== [] and self::isQuoted($block['code']) === FALSE) {
				$refuse('valeur-hors-chaine', $block['line'], 'Dans un bloc php, une valeur {nom} s\'écrit dans une chaine entre apostrophes.');
			}

		}

		if(array_key_exists('Arguments', $keys)) {

			preg_match_all(self::PLACEHOLDER, $keys['Arguments']['value'], $match);

			foreach(array_unique($match[1]) as $name) {

				$used[$name] = TRUE;

				if(array_key_exists($name, $raw['values']) === FALSE) {
					$refuse('valeur-non-declaree', $keys['Arguments']['line'], 'Les arguments emploient {'.$name.'}, que l\'étape ne déclare par aucune clé « Valeur '.$name.' ».');
				}

			}

		}

		if($step['condition'] !== NULL) {
			$used[$step['condition']['value']] = TRUE;
		}

		foreach(array_diff_key($raw['values'], $used) as $name => $entry) {
			$refuse('valeur-inutilisee', $entry['line'], 'La valeur « '.$name.' » ne sert ni dans un bloc, ni dans les arguments, ni dans la condition.');
		}

		$step['alone'] = (
			in_array($nature, ['php', 'configure', 'migrate', 'crontab'], TRUE) and
			$step['writes'] === TRUE and
			$step['irreversible'] === NULL and
			array_all($step['values'], fn(array $value) => $value['origin'] === 'debut') and
			array_key_exists('Si', $keys) === FALSE and
			array_key_exists('Lire avant', $keys) === FALSE and
			($nature === 'crontab' or array_any($raw['blocks'], fn(array $block) => $block['role'] === 'controle'))
		);

		return $step;

	}

	/**
	 * Les blocs que la nature admet, exige ou refuse, puis ce que chacun doit porter.
	 */
	private static function checkBlocks(array $step, array $raw, \Closure $refuse): void {

		$nature = $step['nature'];
		$rules = self::BLOCKS[$nature];
		$roles = [];

		// La ligne qui change de propriété ou de méthode garde sa valeur : rien n'est à écrire de neuf, le bloc à copier fait le remplacement
		$replaced = ($nature === 'secret' and $raw['replaces'] !== []);

		if($replaced) {
			unset($rules['jouer']);
		}

		foreach($raw['blocks'] as $block) {

			// Mal étiqueté : déjà refusé à la découpe.
			if($block['role'] === NULL) {
				continue;
			}

			if(array_key_exists($block['role'], $roles)) {
				$refuse('bloc-en-double', $block['line'], 'L\'étape porte déjà un bloc '.$block['role'].'.');
				continue;
			}

			$roles[$block['role']] = $block;

			$rule = $rules[$block['role']] ?? NULL;

			if($rule === NULL or ($rule[1] === self::BLOCK_WRITES and $step['writes'] === FALSE)) {
				$refuse('bloc-interdit', $block['line'], 'Une étape de nature '.$nature.($step['writes'] === FALSE ? ' qui n\'écrit rien' : '').($replaced ? ' qui porte une clé « Remplace »' : '').' ne porte pas de bloc '.$block['role'].'.');
				continue;
			}

			if(in_array($block['language'], $rule[0], TRUE) === FALSE) {
				$refuse('bloc-interdit', $block['line'], 'Le bloc '.$block['role'].' d\'une étape de nature '.$nature.' s\'écrit en '.implode(' ou ', $rule[0]).'.');
				continue;
			}

			if($block['language'] === 'php' and preg_match(self::ENVIRONMENT_WRITTEN, $block['code']) === 1) {
				$refuse('environnement-ecrit', $block['line'], 'L\'environnement ne s\'écrit pas dans un bloc php, il vient du serveur.');
			}

			if(
				in_array($block['language'], ['php', 'bash'], TRUE) and $block['role'] === 'controle' and
				(str_contains($block['code'], self::VERDICT_DONE) === FALSE or str_contains($block['code'], self::VERDICT_TO_PLAY) === FALSE)
			) {
				$refuse('controle-sans-verdict', $block['line'], 'Un contrôle '.$block['language'].' répond '.self::VERDICT_DONE.' ou '.self::VERDICT_TO_PLAY.'.');
			}

			// Un contrôle se lance seul, sans personne pour lui fournir une valeur.
			if($block['language'] === 'php' and $block['role'] === 'controle' and preg_match(self::PLACEHOLDER, $block['code']) === 1) {
				$refuse('controle-valeur', $block['line'], 'Un contrôle php n\'emploie aucune valeur {nom}.');
			}

			if($block['language'] === 'php' and $block['role'] === 'controle') {

				foreach(self::getCatchLines($block['code']) as $offset) {
					$refuse('controle-attrape', $block['line'] + $offset, 'Un contrôle php ne porte ni catch ni finally, sans quoi une écriture refusée par MySQL passerait inaperçue et son verdict serait cru.');
				}

			}

			if($block['language'] === 'crontab') {
				self::checkCrontab($step, $block, $refuse);
			} else if(($raw['unclosed'] ?? NULL) === $block['line']) {
				// Déjà refusé pour ne pas se fermer : ce qu'il porte n'est pas le code d'un bloc.
			} else if(trim($block['code']) === '') {
				$refuse('bloc-vide', $block['line'], 'Un bloc porte du code.');
			} else if($block['language'] === 'php' and self::hasStatement($block['code']) === FALSE) {
				$refuse('bloc-vide', $block['line'], 'Un bloc php porte au moins une instruction, finie par son point-virgule.');
			}

			if($block['language'] === 'php' and str_contains($block['code'], '<?')) {
				$refuse('bloc-balise', $block['line'], 'Le code d\'un bloc php s\'écrit nu, sans balise d\'ouverture.');
			}

		}

		foreach($rules as $role => $rule) {

			if(array_key_exists($role, $roles)) {
				continue;
			}

			if($rule[1] === self::BLOCK_REQUIRED or ($rule[1] === self::BLOCK_WRITES and $step['writes'] === TRUE)) {
				$refuse('bloc-manquant', $raw['line'], 'Le bloc '.$role.' manque.');
			}

		}

		// Un geste fait sur un poste ne laisse aucune trace au dépôt : seul son contrôle dit, poste par
		// poste, s'il reste à faire.
		if(
			in_array(self::SERVER_POST, $step['servers'], TRUE) and $step['writes'] === TRUE and
			array_any($raw['blocks'], fn(array $block) => $block['role'] === 'controle' and $block['language'] === 'bash') === FALSE
		) {
			$refuse('controle-poste', $raw['line'], 'Une étape qui écrit sur un poste porte un bloc bash controle, la seule trace d\'un geste que le dépôt n\'apporte pas.');
		}

		$back = array_key_exists('retour', $roles);

		if($step['back'] === 'bloc' and $back === FALSE) {
			$refuse('bloc-manquant', $raw['keys']['Retour']['line'], 'La clé « Retour » annonce un bloc retour, qui manque.');
		} else if($back and $step['back'] !== 'bloc' and $step['writes'] === TRUE) {
			$refuse('retour-bloc', $roles['retour']['line'], 'Un bloc retour s\'annonce par « Retour : bloc ».');
		} else if($back and $step['writes'] === FALSE) {
			$refuse('bloc-interdit', $roles['retour']['line'], 'Une étape qui n\'écrit rien n\'a rien à défaire.');
		}

	}

	/**
	 * Une ligne de crontab se pose telle quelle, donc elle écrit son environnement : il doit être celui
	 * d'un serveur de l'étape, sans quoi la ligne d'un serveur se pose sur un autre.
	 */
	private static function checkCrontab(array $step, array $block, \Closure $refuse): void {

		$environments = array_intersect_key(self::ENVIRONMENTS, array_flip($step['servers']));
		$count = 0;

		foreach(explode("\n", $block['code']) as $offset => $text) {

			if(trim($text) === '') {
				continue;
			}

			$count++;

			if(preg_match(self::CRONTAB, $text, $match) !== 1) {
				$refuse('crontab-ligne', $block['line'] + $offset + 1, 'Une ligne de crontab porte en entier ses cinq champs puis « php /var/www/otf/framework/lime.php -e <environnement> <route> », ou le lime.php de /var/www/mycelium, suivis d\'arguments clé=valeur sans espace, sans %, ni ;, ni |, ni >.');
			} else if($step['servers'] !== [] and in_array($match[1], $environments, TRUE) === FALSE) {
				$refuse('crontab-serveur', $block['line'] + $offset + 1, 'L\'environnement « '.$match[1].' » de la ligne n\'est celui d\'aucun serveur de l\'étape.');
			}

		}

		if($count === 0) {
			$refuse('crontab-ligne', $block['line'], 'Le bloc ne porte aucune ligne de crontab.');
		}

	}

	/**
	 * Vrai quand un code php porte une instruction : une fois commentaires et blancs retirés, il finit
	 * par un point-virgule ou une accolade. Un mot seul n'en est pas une, et `lime.php -r` le prendrait
	 * pour autre chose que du code.
	 */
	private static function hasStatement(string $code): bool {

		$last = NULL;

		foreach(token_get_all('<?php '.$code) as $token) {

			if(is_array($token) and in_array($token[0], [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], TRUE)) {
				continue;
			}

			$last = is_array($token) ? $token[1] : $token;

		}

		return in_array($last, [';', '}'], TRUE);

	}

	/**
	 * Les lignes d'un code php qui portent un `catch` ou un `finally`, comptées depuis 1. Seul le mot-clé
	 * compte : un commentaire ou une chaine qui l'écrit n'attrape rien. `check=1` lance un contrôle en
	 * lecture seule (`MigrationPlayLib::readOnly()`), et celui qui attrape l'erreur d'une écriture
	 * refusée par MySQL imprimerait ensuite son verdict comme si elle n'avait pas eu lieu ; un `finally`
	 * qui fait `return` ou `exit` abandonne l'erreur de la même façon. La classe attrapée n'est pas lue :
	 * le texte ne dit pas de quoi elle hérite. Une Lib appelée qui attrape elle-même reste hors de vue
	 * du lecteur.
	 *
	 * @return int[]
	 */
	private static function getCatchLines(string $code): array {

		$lines = [];

		foreach(token_get_all('<?php '.$code) as $token) {

			if(is_array($token) and in_array($token[0], [T_CATCH, T_FINALLY], TRUE)) {
				$lines[] = $token[2];
			}

		}

		return $lines;

	}

	/**
	 * Vrai quand chaque {nom} d'un code php est écrit dans une chaine entre apostrophes. La forme d'une
	 * valeur fournie (`MigrationPlayLib::VALUE`) ne porte ni apostrophe ni barre oblique inversée : elle
	 * ne sort pas d'une telle chaine, alors qu'ailleurs elle serait lue comme du code.
	 */
	private static function isQuoted(string $code): bool {

		$outside = '';

		// Hors d'une chaine, PHP coupe {nom} en trois jetons : le motif se cherche sur ce qui reste du
		// code une fois ses chaines entre apostrophes retirées.
		foreach(token_get_all('<?php '.$code) as $token) {

			$text = is_array($token) ? $token[1] : $token;

			if(is_array($token) and $token[0] === T_CONSTANT_ENCAPSED_STRING and $text[0] === '\'') {
				$text = '\'\'';
			}

			$outside .= $text;

		}

		return (preg_match(self::PLACEHOLDER, $outside) !== 1);

	}

	/**
	 * @return ?array{origin: string, step: ?int, json: ?string, pattern: ?string, detail: ?string}
	 */
	private static function readOrigin(string $text): ?array {

		$value = ['origin' => NULL, 'step' => NULL, 'json' => NULL, 'pattern' => NULL, 'detail' => NULL];

		if(preg_match(self::ORIGIN_OUTPUT_JSON, $text, $match) === 1) {
			return ['origin' => 'sortie', 'step' => (int)$match[1], 'json' => $match[2]] + $value;
		}

		if(preg_match(self::ORIGIN_OUTPUT_PATTERN, $text, $match) === 1) {
			return ['origin' => 'sortie', 'step' => (int)$match[1], 'pattern' => $match[2]] + $value;
		}

		if(preg_match(self::ORIGIN_SAME, $text, $match) === 1) {
			return ['origin' => 'comme', 'step' => (int)$match[1]] + $value;
		}

		if(preg_match(self::ORIGIN_INPUT, $text, $match) === 1) {
			return ['origin' => 'saisie', 'detail' => $match[1]] + $value;
		}

		if(preg_match(self::ORIGIN_START, $text) === 1) {
			return ['origin' => 'debut'] + $value;
		}

		return NULL;

	}

	/**
	 * Les arguments d'une étape `configure`, chacun l'élément que la commande reçoit : une valeur entre
	 * guillemets y perd ses guillemets, comme sous un shell. NULL dès qu'un morceau du texte n'est pas un
	 * argument.
	 *
	 * @return ?string[]
	 */
	private static function readArguments(string $text): ?array {

		preg_match_all(self::ARGUMENT, $text, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

		if(implode('', array_column($matches, 0)) !== $text) {
			return NULL;
		}

		return array_map(fn(array $match) => $match[1].'='.($match[2] ?? $match[3]), $matches);

	}

	public static function isDate(string $text): bool {

		return (
			preg_match(self::DATE, $text, $match) === 1 and
			checkdate((int)$match[2], (int)$match[3], (int)$match[1]) and
			(int)$match[4] < 24 and
			(int)$match[5] < 60
		);

	}

	private static function refuse(string $code, int $line, ?int $step, string $message): array {
		return ['code' => $code, 'line' => $line, 'step' => $step, 'message' => $message];
	}

}
?>
