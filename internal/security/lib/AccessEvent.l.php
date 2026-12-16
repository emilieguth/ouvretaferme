<?php
namespace security;

/**
 * Les événements du journal d'accès Nginx, relevés toutes les dix minutes par le cron et écrits en
 * base pour que personne n'ait à lire le journal.
 *
 * Chaque événement se compte sur une heure, contre un seuil de `SecuritySetting::THRESHOLDS`, fermé à la
 * publication :
 * - un balayage (`SCAN`), une adresse qui reçoit des réponses 4xx, la limitation mise à part, et sa zone grise
 *   (`GREY`), le même balayage resté sous le seuil, écrit à la clôture de l'heure ;
 * - une rafale (`FLOOD`), une adresse que la limitation Nginx refuse (429) ;
 * - une route en erreur (`ERROR`), un hôte et un chemin qui répondent en 5xx ;
 * - une injection (`INJECTION`), une adresse dont le chemin ou la query porte une charge (`INJECTION_PATTERN`),
 *   `successes` comptant celles qui ont reçu un 2xx ;
 * - une route sensible (`SENSITIVE`), une adresse qui reçoit des 4xx ou des 429 sur `SENSITIVE_PATHS` ;
 * - un chemin balayé par plusieurs adresses (`SPREAD`), un hôte et un chemin en 4xx pour `ips` adresses distinctes ;
 * - un outil d'attaque qui se nomme (`SCANNER`), une adresse dont l'agent porte un nom de `SCANNER_TOOLS`, tous
 *   statuts comptés, `tool` portant le nom reconnu ;
 * - un requêtage inhabituel de l'API (`API`), une adresse sur l'hôte de l'API, par son volume ou par une série
 *   d'identifiants d'une même ressource (`isOverThreshold()`).
 * Les seuils sont calés sur 59 journées de production, du 01/10 au 28/11/2026.
 *
 * Rien n'est bloqué ni signalé dans l'heure : le résumé quotidien (`summarize()`) dit les nombres de la veille sur le
 * salon de sécurité, et l'écran du journal d'accès montre chaque événement.
 *
 * Le cron lit le journal depuis son dernier passage, curseur dans un fichier JSON du répertoire
 * `SecuritySetting::$accessDirectory` (`CURSOR`), qui porte l'inode et la position du journal courant, et les seaux horaires en cours :
 * un événement se compte sur une heure, un passage n'en voit que dix minutes. À la rotation de
 * minuit, l'inode change : le passage finit `access.log.1` depuis la position gardée, puis lit
 * `access.log` depuis le début.
 *
 * Un événement s'écrit dès que son seau franchit le seuil, et se met à jour aux passages suivants
 * jusqu'à la fin de l'heure.
 *
 * Nginx répond seul à deux réponses 4xx, qui comptent pour un balayage mais pas pour l'API : le 444 d'un chemin que
 * `framework/dev/conf/rewrite/scan.cfg` refuse, ou d'un hôte inconnu que le serveur par défaut refuse, et le 400
 * d'une requête illisible. `refused` les compte.
 *
 * Une adresse ne choisit pas combien de seaux elle ouvre par heure sur les types qui ne se rangent pas par adresse
 * (`SPREAD`), ou dont le seuil est bas (`SCANNER`, `API`) : leurs seaux sont plafonnés par heure (`bucketsByHour`),
 * et un plafond atteint se compte dans le curseur, que le résumé dit. Un seau garde de même ses chemins, ses hôtes, ses
 * adresses et ses identifiants jusqu'à un plafond (`fill()`), compté et dit de la même façon.
 *
 * Le journal n'a que des adresses IPv4 (aucune IPv6 sur le journal du 23/09/2026) : une ligne qui
 * n'en porte pas est ignorée.
 */
class AccessEventLib extends AccessEventCrud {

	const CURSOR = 'events.json';

	const KEEP_DAYS = 30;

	const HOST_LENGTH = 100;
	const PATH_LENGTH = 255;
	const TARGET_LENGTH = 4096;
	const AGENT_LENGTH = 255;

	// Les types dont les seaux sont plafonnés par heure.
	const CAPPED = [AccessEvent::SPREAD, AccessEvent::SCANNER, AccessEvent::API];

	// Une charge d'injection, lue sur le chemin et la query décodés deux fois : un balayeur encode volontiers la sienne.
	// Ce qui sépare deux mots d'une requête SQL injectée : espace, `+` ou commentaire `/**/`. Les groupes sont atomiques :
	// une alternance qui revient en arrière sur une suite de commentaires fait lever `preg_match()` sur sa limite, et la
	// ligne entière, `../etc/passwd` compris, ne serait plus une injection.
	const SQL_SEPARATOR = '(?>\s|\+|/\*(?>[^*]++|\*(?!/))*+\*/)++';

	// L'octet nul s'écrit `\x00` : la cible est décodée avant d'être lue, `%00` n'y reste jamais.
	const INJECTION_PATTERN = '~\.\./|\.\.%2f|union'.self::SQL_SEPARATOR.'(?:all'.self::SQL_SEPARATOR.')?select|<script|/etc/passwd|\$\{jndi|\bsleep\(\d|benchmark\(|\bor'.self::SQL_SEPARATOR.'1=1|\x00~i';

	const SENSITIVE_PATHS = ['/user/log', '/user/password', '/user/admin', '/security/admin', '/api/', '/oauth'];

	// Les outils d'attaque qui se nomment dans leur agent. Publics : un outil qui change son agent n'apprend rien
	// d'ici. Les relevés d'internet (zgrab, censys, leakix…) et les bibliothèques banales (python-httpx, client
	// légitime de l'API) n'y sont pas.
	const SCANNER_TOOLS = ['sqlmap', 'nuclei', 'nikto', 'nmap', 'wpscan', 'joomscan', 'dirbuster', 'gobuster', 'ffuf', 'feroxbuster', 'wfuzz', 'acunetix', 'netsparker', 'openvas', 'nessus', 'arachni', 'w3af', 'jaeles', 'xray', 'commix', 'hydra', 'zap/', 'burp', 'projectdiscovery'];

	const MONTHS = ['Jan' => 1, 'Feb' => 2, 'Mar' => 3, 'Apr' => 4, 'May' => 5, 'Jun' => 6, 'Jul' => 7, 'Aug' => 8, 'Sep' => 9, 'Oct' => 10, 'Nov' => 11, 'Dec' => 12];

	public static function isConfigured(): bool {
		return SecuritySetting::$accessDirectory !== '';
	}

	public static function getCursorFile(): string {
		return rtrim(SecuritySetting::$accessDirectory, '/').'/'.self::CURSOR;
	}

	/**
	 * Le passage du cron : lit ce que le journal a reçu depuis le passage précédent, alimente les
	 * seaux horaires et écrit les événements qui franchissent un seuil. Rend le nombre de lignes
	 * lues, ou NULL quand rien n'est configuré.
	 */
	public static function collect(): ?int {

		if(self::isConfigured() === FALSE) {
			return NULL;
		}

		$cursor = self::readCursor();
		$buckets = $cursor['buckets'];
		$capped = $cursor['capped'];
		$opened = self::countOpened($buckets);
		$touched = [];
		$lines = 0;
		$latestHour = $cursor['latestHour'];

		foreach(self::getSegments($cursor) as [$file, $offset]) {

			$offset = self::readLines($file, $offset, function(string $line) use(&$buckets, &$capped, &$opened, &$touched, &$lines, &$latestHour) {

				$lines++;

				$hit = self::parse($line);

				if($hit === NULL) {
					return;
				}

				if($latestHour === NULL or $hit['hour'] > $latestHour) {
					$latestHour = $hit['hour'];
				}

				foreach(self::accumulate($buckets, $opened, $capped, $hit) as $key) {
					$touched[$key] = TRUE;
				}

			});

			if($file === SecuritySetting::$accessLog) {
				$cursor['inode'] = fileinode($file);
				$cursor['offset'] = $offset;
			}

		}

		self::flush($buckets, array_keys($touched));

		if($latestHour !== NULL) {
			self::writeClosedHours($buckets, $latestHour);
			self::prune($buckets, $capped, $latestHour);
		}

		$cursor['buckets'] = $buckets;
		$cursor['capped'] = $capped;
		$cursor['latestHour'] = $latestHour;

		self::writeCursor($cursor);

		return $lines;

	}

	public static function readCursor(): array {

		$cursor = [
			'inode' => NULL,
			'offset' => 0,
			'latestHour' => NULL,
			'buckets' => [],
			'capped' => [],
		];

		$file = self::getCursorFile();

		if(is_file($file)) {

			$saved = json_decode(file_get_contents($file), TRUE);

			if(is_array($saved)) {
				$cursor = $saved + $cursor;
			}

		}

		// Le fichier survit aux mises en production : un seau ouvert par une version qui ne comptait pas
		// les refus n'en porte pas, et accumulate() lèverait sur lui à chaque passage, curseur jamais
		// réécrit. Zéro refus le juge comme le faisait cette version.
		foreach($cursor['buckets'] as $key => $bucket) {
			$cursor['buckets'][$key] = $bucket + ['refused' => 0];
		}

		return $cursor;

	}

	public static function writeCursor(array $cursor): void {

		$file = self::getCursorFile();

		// Écrit à côté puis renommé d'un geste : un passage interrompu ne laisse pas un curseur à moitié
		// écrit, que le passage suivant ne saurait pas lire et qui lui ferait relire tout le journal
		file_put_contents($file.'.new', json_encode($cursor));
		rename($file.'.new', $file);

	}

	/**
	 * Les morceaux de journal à lire, dans l'ordre : le fichier et la position de départ.
	 */
	public static function getSegments(array $cursor): array {

		$log = SecuritySetting::$accessLog;
		$logRotated = SecuritySetting::$accessLogRotated;

		clearstatcache();

		if(is_file($log) === FALSE or is_readable($log) === FALSE) {
			return [];
		}

		if($cursor['inode'] === NULL) {
			return [[$log, 0]];
		}

		if($cursor['inode'] === fileinode($log)) {

			if(filesize($log) < $cursor['offset']) {
				return [[$log, 0]];
			}

			return [[$log, $cursor['offset']]];

		}

		if(
			is_file($logRotated) and
			is_readable($logRotated) and
			$cursor['inode'] === fileinode($logRotated) and
			filesize($logRotated) >= $cursor['offset']
		) {
			return [[$logRotated, $cursor['offset']], [$log, 0]];
		}

		return [[$log, 0]];

	}

	/**
	 * Lit les lignes complètes du fichier à partir de la position, et rend la position atteinte. Une
	 * dernière ligne sans saut de ligne est en cours d'écriture par Nginx : elle n'est pas consommée,
	 * le passage suivant la lira entière.
	 */
	public static function readLines(string $file, int $offset, \Closure $callback): int {

		$handle = fopen($file, 'r');

		fseek($handle, $offset);

		while(($line = fgets($handle)) !== FALSE) {

			if(str_ends_with($line, "\n") === FALSE) {
				break;
			}

			$offset = ftell($handle);

			$callback($line);

		}

		fclose($handle);

		return $offset;

	}

	/**
	 * Une ligne du journal au format de la production, sans référent, l'hôte entre guillemets et le
	 * temps de réponse en fin de ligne, réduite à ce qui compte : l'adresse, l'heure, l'hôte, le
	 * chemin sans sa query string, la cible entière (chemin et query, que lit l'injection), le statut et
	 * l'agent. NULL pour une ligne qui n'a pas ce format ou pas d'adresse IPv4.
	 */
	public static function parse(string $line): ?array {

		if(preg_match('~^(\d{1,3}(?:\.\d{1,3}){3}) - \S+ \[(\d{2})/([A-Za-z]{3})/(\d{4}):(\d{2}):\d{2}:\d{2} [^\]]*\] "([^"]*)" "([^"]*)" (\d{3}) (?:\S+ "([^"]*)")?~', $line, $match) !== 1) {
			return NULL;
		}

		[, $ip, $day, $month, $year, $hour, $host, $request, $status] = $match;

		if(isset(self::MONTHS[$month]) === FALSE) {
			return NULL;
		}

		$parts = explode(' ', $request);
		$target = (count($parts) >= 2) ? $parts[1] : $request;
		$path = explode('?', $target, 2)[0];

		return [
			'ip' => $ip,
			'hour' => sprintf('%04d-%02d-%02d %02d:00:00', $year, self::MONTHS[$month], $day, $hour),
			'host' => mb_substr($host, 0, self::HOST_LENGTH),
			'path' => mb_substr($path, 0, self::PATH_LENGTH),
			'target' => substr($target, 0, self::TARGET_LENGTH),
			'status' => (int)$status,
			'agent' => substr($match[9] ?? '', 0, self::AGENT_LENGTH),
		];

	}

	/**
	 * Range la ligne dans chaque seau horaire qu'elle touche et rend leurs clés. Un seau d'un type plafonné ne s'ouvre
	 * pas au-delà de `bucketsByHour` seaux de son type dans l'heure : la ligne se compte alors dans `$capped`.
	 */
	public static function accumulate(array &$buckets, array &$opened, array &$capped, array $hit): array {

		$status = $hit['status'];
		$refused = ($status === 444 or ($status === 400 and $hit['path'] === '-'));
		$isClientError = ($status >= 400 and $status < 500 and $status !== 429);

		$keys = [];

		// type, clé du seau
		$targets = [];

		if($status === 429) {
			$targets[] = [AccessEvent::FLOOD, $hit['ip']];
		} else if($isClientError) {
			$targets[] = [AccessEvent::SCAN, $hit['ip']];
			$targets[] = [AccessEvent::SPREAD, $hit['host'].'|'.$hit['path']];
		} else if($status >= 500) {
			$targets[] = [AccessEvent::ERROR, $hit['host'].'|'.$hit['path']];
		}

		if(self::isInjection($hit['target'])) {
			$targets[] = [AccessEvent::INJECTION, $hit['ip']];
		}

		if(($isClientError or $status === 429) and self::isSensitive($hit['path'])) {
			$targets[] = [AccessEvent::SENSITIVE, $hit['ip']];
		}

		$tool = self::getTool($hit['agent']);

		if($tool !== NULL) {
			$targets[] = [AccessEvent::SCANNER, $hit['ip']];
		}

		if(str_starts_with($hit['host'], 'api.') and $refused === FALSE) {
			$targets[] = [AccessEvent::API, $hit['ip']];
		}

		foreach($targets as [$type, $subject]) {

			// Un type dont le seuil est fermé n'est pas relevé : la copie publique n'ouvre aucun seau.
			if(self::getThreshold($type) === NULL) {
				continue;
			}

			$key = $type.'|'.$hit['hour'].'|'.$subject;

			if(isset($buckets[$key]) === FALSE) {

				if(self::isCapped($type, $hit['hour'], $opened)) {
					self::countCapped($capped, $hit['hour'], $type);
					continue;
				}

				$buckets[$key] = self::openBucket($type, $hit);

				if(in_array($type, self::CAPPED, TRUE)) {
					$opened[$type.'|'.$hit['hour']] = ($opened[$type.'|'.$hit['hour']] ?? 0) + 1;
				}

			}

			self::fill($buckets[$key], $capped, $hit, $refused, $tool);

			$keys[] = $key;

		}

		return $keys;

	}

	protected static function openBucket(string $type, array $hit): array {

		$bucket = [
			'type' => $type,
			'hour' => $hit['hour'],
			'ip' => in_array($type, [AccessEvent::ERROR, AccessEvent::SPREAD], TRUE) ? NULL : $hit['ip'],
			'count' => 0,
			'refused' => 0,
			'id' => NULL,
		];

		return $bucket + match($type) {
			AccessEvent::SCAN => ['hosts' => [], 'paths' => []],
			AccessEvent::SPREAD => ['ips' => []],
			AccessEvent::INJECTION => ['successes' => 0],
			AccessEvent::SCANNER => ['tool' => NULL],
			AccessEvent::API => ['resources' => [], 'ids' => 0, 'series' => NULL],
			AccessEvent::FLOOD, AccessEvent::ERROR, AccessEvent::SENSITIVE => [],
		};

	}

	/**
	 * Un seau garde ses chemins, ses adresses et ses identifiants jusqu'à un plafond : au-delà, la ligne compte encore
	 * dans le seau, et ce qu'elle n'y ajoute pas se compte dans `$capped`, que le résumé dit.
	 */
	protected static function fill(array &$bucket, array &$capped, array $hit, bool $refused, ?string $tool): void {

		$bucket['count']++;

		if($refused) {
			$bucket['refused']++;
		}

		$bucket['host'] = $hit['host'];
		$bucket['path'] = $hit['path'];
		$bucket['status'] = $hit['status'];

		switch($bucket['type']) {

			case AccessEvent::SCAN :
				if(self::isFull($bucket['paths'], $hit['path'], 'pathsByBucket', $hit['hour'], $capped) === FALSE) {
					$bucket['paths'][$hit['path']] = 1;
				}
				if(self::isFull($bucket['hosts'], $hit['host'], 'pathsByBucket', $hit['hour'], $capped) === FALSE) {
					$bucket['hosts'][$hit['host']] = 1;
				}
				break;

			case AccessEvent::SPREAD :
				if(self::isFull($bucket['ips'], $hit['ip'], 'ipsByBucket', $hit['hour'], $capped) === FALSE) {
					$bucket['ips'][$hit['ip']] = 1;
				}
				break;

			case AccessEvent::INJECTION :
				if($hit['status'] >= 200 and $hit['status'] < 300) {
					$bucket['successes']++;
				}
				break;

			case AccessEvent::SCANNER :
				$bucket['tool'] = $tool;
				break;

			case AccessEvent::API :
				self::fillApi($bucket, $capped, $hit);
				break;

		}

	}

	/**
	 * Une ressource de l'API se lit `/<version>/<ressource>/<id>[/<action>]` (`main/main/conf/rewrite/prod.cfg`). Pour
	 * chacune, le seau garde les identifiants distincts, les appels qui en portent un et, parmi eux, les 4xx hors 429 :
	 * un client que `limit_req` freine reçoit des 429 en série sans parcourir les identifiants d'un autre.
	 */
	protected static function fillApi(array &$bucket, array &$capped, array $hit): void {

		$segments = explode('/', trim($hit['path'], '/'));

		if(count($segments) < 3 or ctype_alpha($segments[1]) === FALSE or ctype_digit($segments[2]) === FALSE) {
			return;
		}

		[, $resource, $id] = $segments;

		$isNew = (isset($bucket['resources'][$resource]) === FALSE or isset($bucket['resources'][$resource]['ids'][$id]) === FALSE);

		// Une ressource neuve arrive toujours avec un identifiant neuf : le plafond des identifiants borne aussi le
		// nombre de ressources, qu'un client écrit comme il veut.
		if($isNew and $bucket['ids'] >= self::getThreshold('idsByBucket')) {
			self::countCapped($capped, $hit['hour'], 'idsByBucket');
			return;
		}

		$bucket['resources'][$resource] ??= ['ids' => [], 'calls' => 0, 'errors' => 0];

		$entry = &$bucket['resources'][$resource];

		if($isNew) {
			$entry['ids'][$id] = 1;
			$bucket['ids']++;
		}

		$entry['calls']++;

		if($hit['status'] >= 400 and $hit['status'] < 500 and $hit['status'] !== 429) {
			$entry['errors']++;
		}

	}

	protected static function isFull(array $values, string $value, string $cap, string $hour, array &$capped): bool {

		if(isset($values[$value]) or count($values) < self::getThreshold($cap)) {
			return FALSE;
		}

		self::countCapped($capped, $hour, $cap);

		return TRUE;

	}

	protected static function countCapped(array &$capped, string $hour, string $name): void {
		$day = substr($hour, 0, 10);
		$capped[$day][$name] = ($capped[$day][$name] ?? 0) + 1;
	}

	public static function isInjection(string $target): bool {
		// Une cible que le motif ne sait pas lire jusqu'au bout est hostile par construction.
		return preg_match(self::INJECTION_PATTERN, urldecode(urldecode($target))) !== 0;
	}

	public static function isSensitive(string $path): bool {

		foreach(self::SENSITIVE_PATHS as $prefix) {
			if(str_starts_with($path, $prefix)) {
				return TRUE;
			}
		}

		return FALSE;

	}

	/**
	 * Le nom de `SCANNER_TOOLS` que porte l'agent, jamais l'agent lui-même : c'est ce nom qui s'écrit dans `tool`.
	 */
	public static function getTool(string $agent): ?string {

		foreach(self::SCANNER_TOOLS as $tool) {
			if(stripos($agent, $tool) !== FALSE) {
				return $tool;
			}
		}

		return NULL;

	}

	protected static function isCapped(string $type, string $hour, array $opened): bool {

		if(in_array($type, self::CAPPED, TRUE) === FALSE) {
			return FALSE;
		}

		$cap = self::getThreshold('bucketsByHour');

		// Sans plafond, la copie publique n'ouvre aucun seau d'un type plafonné.
		return ($cap === NULL or ($opened[$type.'|'.$hour] ?? 0) >= $cap);

	}

	/**
	 * Les seaux ouverts par type plafonné et par heure, recomptés à chaque passage depuis ceux du curseur.
	 */
	protected static function countOpened(array $buckets): array {

		$opened = [];

		foreach($buckets as $bucket) {
			if(in_array($bucket['type'], self::CAPPED, TRUE)) {
				$opened[$bucket['type'].'|'.$bucket['hour']] = ($opened[$bucket['type'].'|'.$bucket['hour']] ?? 0) + 1;
			}
		}

		return $opened;

	}

	/**
	 * Écrit les seaux touchés par le passage qui ont franchi leur seuil : une création au premier
	 * franchissement, une mise à jour ensuite, même quand une série de l'API, diluée par des appels qui
	 * réussissent, ne franchirait plus le sien : l'événement garde sa série et suit le seau jusqu'à son heure close.
	 */
	public static function flush(array &$buckets, array $keys): void {

		foreach($keys as $key) {

			$bucket = &$buckets[$key];

			if($bucket['id'] === NULL and self::isOverThreshold($bucket) === FALSE) {
				continue;
			}

			if($bucket['type'] === AccessEvent::API) {
				$bucket['series'] ??= self::getSeries($bucket);
			}

			self::write($bucket, self::toEvent($bucket, $bucket['type']));

		}

	}

	/**
	 * Le seuil d'un seau se juge sur ses réponses, sauf deux types. Un chemin balayé se juge sur ses adresses
	 * distinctes. Une adresse sur l'API franchit aussi son seuil par une série, quel que soit son volume (`getSeries()`).
	 */
	public static function isOverThreshold(array $bucket): bool {

		$threshold = self::getThreshold($bucket['type']);

		if($threshold === NULL) {
			return FALSE;
		}

		return match($bucket['type']) {
			AccessEvent::SPREAD => count($bucket['ips']) >= $threshold,
			AccessEvent::API => ($bucket['count'] >= $threshold or self::getSeries($bucket) !== NULL),
			AccessEvent::SCAN, AccessEvent::GREY, AccessEvent::FLOOD, AccessEvent::ERROR, AccessEvent::INJECTION, AccessEvent::SENSITIVE, AccessEvent::SCANNER => $bucket['count'] >= $threshold,
		};

	}

	/**
	 * La ressource dont l'adresse a lu au moins `apiSeries` identifiants distincts dans l'heure, avec des 4xx hors 429
	 * sur au moins la moitié de ses appels à identifiant : des identifiants qui n'existent pas ou ne sont pas à elle.
	 */
	public static function getSeries(array $bucket): ?string {

		$threshold = self::getThreshold('apiSeries');

		if($threshold === NULL) {
			return NULL;
		}

		foreach($bucket['resources'] as $resource => $entry) {
			if(count($entry['ids']) >= $threshold and $entry['errors'] * 2 >= $entry['calls']) {
				return (string)$resource;
			}
		}

		return NULL;

	}

	protected static function toEvent(array $bucket, string $type): AccessEvent {

		$path = $bucket['path'];
		$paths = ($type === AccessEvent::SCAN or $type === AccessEvent::GREY) ? count($bucket['paths']) : NULL;

		// Un événement de l'API nomme sa ressource, jamais un identifiant ; `paths` porte ceux d'une série.
		if($type === AccessEvent::API) {

			$series = $bucket['series'];

			if($series !== NULL) {
				$path = $series;
				$paths = count($bucket['resources'][$series]['ids']);
			} else {
				$path = self::getBusiestResource($bucket) ?? $path;
			}

		}

		return new AccessEvent([
			'type' => $type,
			'ip' => $bucket['ip'],
			'host' => $bucket['host'],
			'path' => $path,
			'status' => $bucket['status'],
			'hour' => $bucket['hour'],
			'count' => $bucket['count'],
			'hosts' => ($type === AccessEvent::SCAN or $type === AccessEvent::GREY) ? count($bucket['hosts']) : NULL,
			'paths' => $paths,
			'refused' => in_array($type, [AccessEvent::SCAN, AccessEvent::GREY], TRUE) ? $bucket['refused'] : NULL,
			'ips' => ($type === AccessEvent::SPREAD) ? count($bucket['ips']) : NULL,
			'successes' => ($type === AccessEvent::INJECTION) ? $bucket['successes'] : NULL,
			'tool' => ($type === AccessEvent::SCANNER) ? $bucket['tool'] : NULL,
		]);

	}

	protected static function getBusiestResource(array $bucket): ?string {

		$busiest = NULL;
		$calls = 0;

		foreach($bucket['resources'] as $resource => $entry) {
			if($entry['calls'] > $calls) {
				$busiest = (string)$resource;
				$calls = $entry['calls'];
			}
		}

		return $busiest;

	}

	protected static function write(array &$bucket, AccessEvent $e): void {

		if($bucket['id'] === NULL) {

			self::create($e);

			$bucket['id'] = $e['id'];

		} else {

			$e['id'] = $bucket['id'];

			self::update($e, ['host', 'path', 'status', 'count', 'hosts', 'paths', 'refused', 'ips', 'successes', 'tool']);

		}

	}

	/**
	 * Le seuil d'un type, ou un plafond, de `SecuritySetting::THRESHOLDS`. La copie publique reçoit la liste vide,
	 * où rien ne répond : NULL dit alors que le type n'est pas relevé.
	 */
	public static function getThreshold(string $name): ?int {
		return SecuritySetting::$thresholds[$name] ?? NULL;
	}

	/**
	 * Écrit la zone grise des heures que `prune()` va oublier : un balayage resté entre les seuils `grey` et `scan`
	 * n'a pas d'événement, et son seau ne dit plus rien après l'heure suivante. Il s'écrit une fois, l'heure close.
	 */
	public static function writeClosedHours(array &$buckets, string $latestHour): void {

		$grey = self::getThreshold(AccessEvent::GREY);
		$scan = self::getThreshold(AccessEvent::SCAN);

		if($grey === NULL) {
			return;
		}

		$oldest = date('Y-m-d H:00:00', strtotime($latestHour) - 3600);

		foreach($buckets as $key => $bucket) {

			if(
				$bucket['type'] === AccessEvent::SCAN and
				$bucket['hour'] < $oldest and
				$bucket['count'] >= $grey and
				($scan === NULL or $bucket['count'] < $scan)
			) {
				$bucket['id'] = NULL;
				self::write($bucket, self::toEvent($bucket, AccessEvent::GREY));
			}

		}

	}

	/**
	 * Oublie les seaux des heures révolues : les lignes arrivent dans l'ordre, l'heure précédente est
	 * gardée pour une requête longue journalisée après le changement d'heure. Les plafonds atteints se gardent deux
	 * jours, le temps que le résumé de la veille les lise.
	 */
	public static function prune(array &$buckets, array &$capped, string $latestHour): void {

		$oldest = date('Y-m-d H:00:00', strtotime($latestHour) - 3600);

		foreach($buckets as $key => $bucket) {

			if($bucket['hour'] < $oldest) {
				unset($buckets[$key]);
			}

		}

		$oldestDay = date('Y-m-d', strtotime($latestHour) - 2 * 86400);

		foreach(array_keys($capped) as $day) {

			if($day < $oldestDay) {
				unset($capped[$day]);
			}

		}

	}

	/**
	 * Le résumé de la veille sur le salon de sécurité, à 8 h. Il a remplacé l'alerte d'un balayage de plus de 2 000
	 * réponses ayant atteint PHP, envoyée dans l'heure : un tel balayage se lit désormais jusqu'à 24 heures plus tard.
	 *
	 * Le message est écrit pour être lu dans Discord par l'équipe, en dehors de toute traduction : la langue du site
	 * n'y a pas de sens. Il ne porte que des nombres et un lien vers l'écran, ni adresse, ni hôte, ni chemin, ni nom
	 * d'outil. Discord n'est déclaré destinataire dans aucun des deux documents que l'article 13 du RGPD oblige à
	 * tenir, son salon est hébergé hors de l'Union et il ne purge rien, là où l'événement disparaît d'ici au bout de
	 * KEEP_DAYS.
	 */
	public static function summarize(): bool {

		$day = date('Y-m-d', \Clock::shift('-1 day'));

		return \communication\TeamChannelLib::send(self::getSummaryMessage($day, self::getSummary($day)), [], \communication\TeamChannelLib::SECURITY);

	}

	/**
	 * Les nombres d'une journée : les événements par type, parmi ceux de l'API les séries, qui portent leurs
	 * identifiants dans `paths`, le plus gros balayage en réponses qui ont atteint PHP, les lignes qu'un plafond a
	 * écartées, par type ou par plafond d'un seau, lues dans le curseur, puis les comptes refusés sur plusieurs
	 * structures (`RefusalLib`).
	 */
	public static function getSummary(string $day): array {

		$cAccessEvent = AccessEvent::model()
			->select([
				'type',
				'events' => new \Sql('COUNT(*)', 'int'),
				'series' => new \Sql('SUM(paths IS NOT NULL)', 'int'),
				'reached' => new \Sql('MAX(count - IFNULL(refused, 0))', 'int'),
			])
			->where('hour', '>=', $day.' 00:00:00')
			->where('hour', '<', date('Y-m-d', strtotime($day.' +1 day')).' 00:00:00')
			->group('type')
			->getCollection();

		$events = array_fill_keys(AccessEvent::model()->getPropertyEnum('type'), 0);
		$apiSeries = 0;
		$reached = 0;

		foreach($cAccessEvent as $eAccessEvent) {

			$events[$eAccessEvent['type']] = $eAccessEvent['events'];

			if($eAccessEvent['type'] === AccessEvent::SCAN) {
				$reached = $eAccessEvent['reached'];
			}

			if($eAccessEvent['type'] === AccessEvent::API) {
				$apiSeries = $eAccessEvent['series'];
			}

		}

		$capped = self::isConfigured() ? (self::readCursor()['capped'][$day] ?? []) : [];

		return [
			'events' => $events,
			'apiSeries' => $apiSeries,
			'reached' => $reached,
			'capped' => $capped,
			'refusals' => RefusalLib::countSpread($day),
		];

	}

	/**
	 * Les événements des `$days` jours qui précèdent aujourd'hui, par jour et par type, des nombres seuls : la
	 * lecture des agents (`access-events`), que toute session d'un poste peut lancer, ne rend ni adresse ni chemin.
	 *
	 * @return array<string, array<string, int>>
	 */
	public static function getDailyCounts(int $days): array {

		$today = \Clock::date();
		$types = AccessEvent::model()->getPropertyEnum('type');

		$counts = [];

		for($shift = $days; $shift >= 1; $shift--) {
			$counts[date('Y-m-d', strtotime($today.' -'.$shift.' day'))] = array_fill_keys($types, 0);
		}

		$cAccessEvent = AccessEvent::model()
			->select([
				'day' => new \Sql('DATE(hour)'),
				'type',
				'events' => new \Sql('COUNT(*)', 'int'),
			])
			->where('hour', '>=', array_key_first($counts).' 00:00:00')
			->where('hour', '<', $today.' 00:00:00')
			->group([new \Sql('DATE(hour)'), 'type'])
			->getCollection();

		foreach($cAccessEvent as $eAccessEvent) {
			$counts[$eAccessEvent['day']][$eAccessEvent['type']] = $eAccessEvent['events'];
		}

		return $counts;

	}

	public static function getSummaryMessage(string $day, array $summary): string {

		// Le singulier et le pluriel de chaque type
		$labels = [
			AccessEvent::SCAN => ['balayage', 'balayages'],
			AccessEvent::GREY => ['zone grise', 'zones grises'],
			AccessEvent::INJECTION => ['injection', 'injections'],
			AccessEvent::SENSITIVE => ['route sensible visée', 'routes sensibles visées'],
			AccessEvent::SPREAD => ['chemin balayé par plusieurs adresses', 'chemins balayés par plusieurs adresses'],
			AccessEvent::SCANNER => ['outil d\'attaque', 'outils d\'attaque'],
			AccessEvent::API => ['requêtage inhabituel de l\'API', 'requêtages inhabituels de l\'API'],
			'apiSeries' => ['série d\'identifiants lue sur l\'API', 'séries d\'identifiants lues sur l\'API'],
			AccessEvent::FLOOD => ['rafale', 'rafales'],
			AccessEvent::ERROR => ['route en erreur', 'routes en erreur'],
		];

		// Une série de l'API se dit à part de son volume : elle lit les identifiants d'un autre, là où le volume peut
		// n'être qu'un client mal réglé. Une série qui a aussi franchi le volume se compte en série.
		$numbers = $summary['events'];
		$numbers[AccessEvent::API] -= $summary['apiSeries'];
		$numbers['apiSeries'] = $summary['apiSeries'];

		// Les plafonds d'un seau, qui compte encore la ligne sans y ajouter sa valeur neuve : le chemin et l'hôte d'un
		// balayage se comptent chacun
		$valueLabels = [
			'pathsByBucket' => 'sur les chemins et les hôtes des balayages',
			'ipsByBucket' => 'sur les adresses des chemins balayés',
			'idsByBucket' => 'sur les identifiants de l\'API',
		];

		$counts = [];

		foreach($labels as $type => [$one, $many]) {
			if($numbers[$type] > 0) {
				$counts[] = $numbers[$type].' '.($numbers[$type] === 1 ? $one : $many);
			}
		}

		$date = date('d/m', strtotime($day));

		if($counts === []) {
			$message = '🛡️ Le '.$date.', le journal d\'accès ne compte aucun événement.';
		} else {
			$message = '🛡️ Le '.$date.', le journal d\'accès compte '.implode(', ', $counts).'.';
		}

		if($summary['reached'] > 0) {
			$message .= ' Le plus gros balayage a envoyé '.$summary['reached'].' réponses à PHP.';
		}

		$cappedBuckets = [];
		$cappedValues = [];

		foreach($summary['capped'] as $name => $lines) {

			if(isset($valueLabels[$name])) {
				$cappedValues[] = $lines.' '.$valueLabels[$name];
			} else {
				$cappedBuckets[] = $lines.' sur les '.$labels[$name][1];
			}

		}

		if($cappedBuckets !== []) {
			$message .= ' Le plafond de seaux a écarté des lignes, '.implode(', ', $cappedBuckets).'.';
		}

		if($cappedValues !== []) {
			$message .= ' Des seaux pleins ont écarté des valeurs neuves, '.implode(', ', $cappedValues).'.';
		}

		if($summary['refusals'] > 0) {
			$message .= ' '.($summary['refusals'] === 1 ? '1 compte connecté a reçu des refus' : $summary['refusals'].' comptes connectés ont reçu des refus').' sur plusieurs structures.';
		}

		return $message.' '.\Lime::getUrl().'/security/admin/access?from='.$day.'&to='.$day;

	}

	/**
	 * Les événements qui répondent à la recherche, la page demandée et leur nombre total.
	 */
	public static function getAll(\Search $search, int $page): array {

		self::applySearch($search);

		$cAccessEvent = AccessEvent::model()
			->select(AccessEvent::getSelection())
			->sort(['hour' => SORT_DESC, 'id' => SORT_DESC])
			->option('count')
			->getCollection($page * SecuritySetting::MAX_BY_PAGE, SecuritySetting::MAX_BY_PAGE);

		$nAccessEvent = AccessEvent::model()->found();

		return [$cAccessEvent, $nAccessEvent];

	}

	/**
	 * L'adresse que porte un événement, pour un lien qui n'a pu transporter que son identifiant : celui des alertes
	 * de balayage que Discord a reçues jusqu'au résumé quotidien. Sans adresse, l'écran appelant s'ouvre sans filtre.
	 */
	public static function getIpById(?int $id): ?string {

		if($id === NULL) {
			return NULL;
		}

		$eAccessEvent = AccessEvent::model()
			->select('ip')
			->whereId($id)
			->get();

		return $eAccessEvent->notEmpty() ? $eAccessEvent['ip'] : NULL;

	}

	public static function applySearch(\Search $search): void {

		AccessEvent::model()
			->whereType($search->get('type'), if: $search->get('type'))
			->whereIp($search->get('ip'), if: $search->get('ip'))
			->where('m1.host', 'LIKE', '%'.$search->get('host').'%', if: $search->get('host'))
			->where('m1.hour', '>=', $search->get('from'), if: $search->get('from'))
			->where('m1.hour', '<', new \Sql(AccessEvent::model()->format($search->get('to')).' + INTERVAL 1 DAY'), if: $search->get('to'));

	}

	public static function clean(): void {

		AccessEvent::model()
			->where('hour < NOW() - INTERVAL '.self::KEEP_DAYS.' DAY')
			->delete();

	}

}
?>
