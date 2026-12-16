<?php
namespace util;

/**
 * La lecture d'une page d'un site tiers par un robot du produit : l'adresse se contrôle avant d'être
 * jointe, le `robots.txt` de son hôte se respecte, et la requête ne suit rien d'elle-même. Extraite de
 * la veille des aides (aid\WatchLib), afin qu'une seule défense tienne la machine de production à
 * l'écart de son propre réseau, quel que soit le robot qui lit.
 *
 * Le robot se nomme par son agent, que l'appelant passe à chaque appel : il dit qui lit et donne une
 * adresse où le joindre, sans jamais se faire passer pour un navigateur. Le premier mot de l'agent, en
 * minuscules, est le nom sous lequel un `robots.txt` peut le viser.
 */
class CrawlLib {

	const REDIRECTIONS = 5;
	const TIMEOUT = 20;
	const SIZE = 10 * 1024 * 1024;

	// L'envoi d'un message à une adresse tierce (getPostRequest()) : la connexion, l'envoi entier, et ce qui
	// se lit de la réponse. Un serveur lent ou bavard ne retient pas l'envoyeur, qui envoie en série.
	const POST_CONNECT_TIMEOUT = 3;
	const POST_TIMEOUT = 10;
	const POST_SIZE = 4 * 1024;

	// Ce que vaut un `robots.txt` absent, illisible ou qui ne vise pas le robot : rien n'est interdit.
	const ROBOTS_NONE = ['rules' => [], 'delay' => 0];

	// Un `Crawl-delay` plus long se lit comme ce jour, qu'aucun appelant n'accepte d'attendre : borné avant
	// la conversion, un nombre trop grand pour un entier ne déborde plus vers 0, ce qui ferait lire sans
	// attendre le site qui demande d'attendre le plus.
	const ROBOTS_DELAY_MAX = 86400;

	// Un `robots.txt` ne se lit que sur ses 500 premiers Kio, le minimum que la RFC 9309 (2.5) demande de
	// lire : les règles d'un fichier de SIZE octets tiendraient plus de mémoire que le processus n'en a.
	const ROBOTS_SIZE = 500 * 1024;

	/**
	 * Les plages que FILTER_FLAG_NO_PRIV_RANGE et FILTER_FLAG_NO_RES_RANGE laissent passer et qu'une page
	 * publique n'emploie pas : le partage d'adresses des opérateurs (100.64.0.0/10), les blocs de
	 * l'IETF, de test et d'évaluation, la multidiffusion.
	 */
	const BLOCKS = [
		['100.64.0.0', 10],
		['192.0.0.0', 24],
		['192.0.2.0', 24],
		['198.18.0.0', 15],
		['198.51.100.0', 24],
		['203.0.113.0', 24],
		['224.0.0.0', 4],
	];

	/**
	 * L'adresse d'un en-tête `Location`, rendue absolue sur celle de la page qui redirige selon la RFC 3986
	 * (5.2), ou NULL quand elle ne mène pas à une page web : un `javascript:` ou un `file:` ne se suit ni
	 * ne s'écrit.
	 */
	public static function getAbsoluteUrl(string $location, string $base): ?string {

		$location = trim($location);

		if($location === '' or preg_match('/[\x00-\x1F\x7F]/', $location)) {
			return NULL;
		}

		$uriBase = self::parse($base);

		if($uriBase === NULL) {
			return NULL;
		}

		try {
			$uri = $uriBase->resolve(self::encode($location));
		} catch(\Uri\InvalidUriException) {
			return NULL;
		}

		return in_array($uri->getScheme(), ['http', 'https'], TRUE) ? $uri->toRawString() : NULL;

	}

	/**
	 * Une adresse lue selon la RFC 3986, comme curl la lit, ou NULL quand elle ne mène à aucun hôte : sans
	 * hôte, un hôte qui porte un `%` (curl le décode, et chercherait un autre nom que celui qui a été jugé),
	 * ou un port hors de 1 à 65535. parse_url() ne suit aucune norme, et deux lectures différentes de la
	 * même adresse laissent le contrôle juger un hôte pendant que curl en joint un autre.
	 *
	 * Ce qui part ensuite vers curl est toRawString() de l'objet rendu, jamais toString(), qui décode.
	 */
	private static function parse(string $url): ?\Uri\Rfc3986\Uri {

		$uri = \Uri\Rfc3986\Uri::parse(self::encode($url));

		if(
			$uri === NULL or
			in_array($uri->getRawHost(), [NULL, ''], TRUE) or
			str_contains($uri->getRawHost(), '%') or
			($uri->getPort() !== NULL and ($uri->getPort() < 1 or $uri->getPort() > 65535))
		) {
			return NULL;
		}

		return $uri;

	}

	/**
	 * Les octets non ASCII et les espaces du chemin, de la requête et du fragment, encodés en `%XX` : la
	 * RFC 3986 les refuse, et les sites en écrivent dans leurs redirections (`/aides/région`). Ceux de
	 * l'hôte restent tels quels, donc refusés : un nom non ASCII ne se résout pas.
	 */
	private static function encode(string $url): string {

		$start = (preg_match('#^([a-z][a-z0-9+.\-]*:)?//[^/?\#]*#i', $url, $match) === 1) ? strlen($match[0]) : 0;

		return substr($url, 0, $start).preg_replace_callback('/[\x80-\xFF ]/', fn(array $byte): string => rawurlencode($byte[0]), substr($url, $start));

	}

	/**
	 * L'IP publique où joindre une adresse, ou NULL avec `unknown` vrai quand son nom ne se résout pas.
	 * Le contrôle porte sur l'IP résolue, jamais sur le nom : `http://2130706433/` ou `http://0/` sont des
	 * adresses valides qui mènent à la machine elle-même. IPv4 seulement, curl étant tenu à IPv4 par
	 * getRequest() : une IPv6 qu'on ne contrôle pas ne se joint jamais.
	 */
	public static function resolve(string $url): array {

		$refused = ['ip' => NULL, 'unknown' => FALSE];

		// A sealed process reaches nothing, and a name lookup is already a request sent outside
		if(CurlLib::isSealed()) {
			return $refused;
		}

		$uri = self::parse($url);

		if(
			$uri === NULL or
			in_array($uri->getScheme(), ['http', 'https'], TRUE) === FALSE or
			$uri->getRawUserInfo() !== NULL or
			($uri->getPort() !== NULL and in_array($uri->getPort(), [80, 443], TRUE) === FALSE)
		) {
			return $refused;
		}

		$host = $uri->getHost();

		if(str_starts_with($host, '[')) {
			return $refused;
		}

		$ips = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? [$host] : self::getIps($host);

		if($ips === []) {
			return ['ip' => NULL, 'unknown' => TRUE];
		}

		foreach($ips as $ip) {
			if(self::isPublic($ip) === FALSE) {
				return $refused;
			}
		}

		return ['ip' => $ips[0], 'unknown' => FALSE];

	}

	/**
	 * Les IPv4 d'un nom, aucune quand il ne se résout pas. Un processus scellé ne demande rien : une
	 * recherche de nom est déjà une requête envoyée dehors.
	 */
	private static function getIps(string $host): array {

		if(CurlLib::isSealed()) {
			return [];
		}

		$ips = gethostbynamel($host);

		return ($ips === FALSE) ? [] : $ips;

	}

	/**
	 * L'IP où poster à une adresse tierce, dans la forme de resolve() : `https` seul, sur le port 443, et
	 * jamais vers la machine elle-même. Une adresse publique de la machine passe isPublic() et mènerait à
	 * son propre serveur web, qui se verrait appelé depuis chez lui (décidé le 2026-11-21).
	 *
	 * Le refus porte sur l'IP rendue, celle que la requête épingle : aucune seconde résolution ne peut
	 * rendre une autre réponse que la première. `$ipsMachine` se passe quand l'appelant l'a déjà lue
	 * (getIpsMachine() résout un nom à chaque appel).
	 */
	public static function resolveOutside(string $url, ?array $ipsMachine = NULL): array {

		if(self::getHostOutside($url) === NULL) {
			return ['ip' => NULL, 'unknown' => FALSE];
		}

		$target = self::resolve($url);

		if($target['ip'] === NULL) {
			return $target;
		}

		$ipsMachine ??= self::getIpsMachine();

		return in_array($target['ip'], $ipsMachine, TRUE) ? ['ip' => NULL, 'unknown' => FALSE] : $target;

	}

	/**
	 * L'hôte d'une adresse où un envoi peut partir, en minuscules, ou NULL : `https`, le port 443 écrit ou
	 * non, aucun identifiant, et un hôte fait des seuls caractères d'un nom ou d'une IPv4. Un `%` dans
	 * l'hôte, que curl décode avant de résoudre, lui ferait chercher un autre nom que celui de l'épingle.
	 * Un hôte dont le dernier label est un nombre n'est admis qu'en IPv4 écrite à la façon ordinaire
	 * (isHost()). Publique pour `\api\WebhookDeliveryLib`, qui écrit et compare l'hôte d'un abonnement par elle,
	 * et pour `\api\WebhookLib::getHost()`, qui nomme par elle un abonnement dans un e-mail.
	 */
	public static function getHostOutside(string $url): ?string {

		$uri = self::parse($url);

		if(
			$uri === NULL or
			$uri->getScheme() !== 'https' or
			($uri->getPort() ?? 443) !== 443 or
			$uri->getRawUserInfo() !== NULL
		) {
			return NULL;
		}

		$host = $uri->getHost();

		return self::isHost($host) ? $host : NULL;

	}

	/**
	 * L'hôte et le chemin d'une adresse, lus comme curl les lit (parse()), pour la montrer sans ce qu'elle
	 * peut porter de secret : ni identifiants, ni requête, ni fragment. Le chemin reste encodé, tel qu'il
	 * part. NULL quand l'adresse ne se lit pas.
	 */
	public static function getHostAndPath(string $url): ?array {

		$uri = self::parse($url);

		if($uri === NULL) {
			return NULL;
		}

		return [
			'host' => $uri->getHost(),
			'path' => $uri->getRawPath()
		];

	}

	/**
	 * Un hôte dont le dernier label est un nombre n'est admis qu'en IPv4 écrite à la façon ordinaire : curl
	 * lit `2130706433`, `127.1` ou `0x7f000001` comme une adresse et s'y connecte sans consulter l'épingle.
	 */
	private static function isHost(string $host): bool {

		if(preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?\.?$/D', $host) !== 1) {
			return FALSE;
		}

		if(preg_match('/(^|\.)(0x[0-9a-f]*|[0-9]+)\.?$/D', $host) === 1) {
			return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== FALSE;
		}

		return TRUE;

	}

	/**
	 * Les IPv4 de la machine : celles de ses interfaces, et celles où se résout l'hôte du produit, qui
	 * couvrent une adresse publique que la machine ne porte pas elle-même (traduction d'adresse, serveur
	 * en frontal). Sans réglage, pour qu'une installation neuve soit protégée sans y penser.
	 *
	 * Une liste qu'on ne sait pas lire lève : rendue vide, elle laisserait partir vers la machine tout ce
	 * qu'elle devait retenir. Rien n'est gardé d'un appel à l'autre.
	 */
	public static function getIpsMachine(): array {

		$ips = self::getIpsInterfaces(net_get_interfaces());

		$host = \Lime::getHost();
		$ipsHost = ($host === NULL) ? [] : self::getIps($host);

		if($ipsHost === []) {
			throw new \Exception('The host of the application does not resolve, the addresses of the machine are unknown');
		}

		return array_values(array_unique(array_merge($ips, $ipsHost)));

	}

	/**
	 * Les IPv4 que porte la liste d'interfaces de net_get_interfaces(), qui rend FALSE quand le système
	 * ne la donne pas.
	 */
	public static function getIpsInterfaces(array|false $interfaces): array {

		if($interfaces === FALSE) {
			throw new \Exception('The network interfaces cannot be read, the addresses of the machine are unknown');
		}

		$ips = [];

		foreach($interfaces as $interface) {

			foreach($interface['unicast'] ?? [] as $unicast) {

				$address = $unicast['address'] ?? NULL;

				if(is_string($address) and filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
					$ips[] = $address;
				}

			}

		}

		return array_values(array_unique($ips));

	}

	public static function isPublic(string $ip): bool {

		if(filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === FALSE) {
			return FALSE;
		}

		$long = ip2long($ip);

		foreach(self::BLOCKS as [$network, $bits]) {

			$mask = -1 << (32 - $bits);

			if(($long & $mask) === (ip2long($network) & $mask)) {
				return FALSE;
			}

		}

		return TRUE;

	}

	/**
	 * Le `robots.txt` d'un hôte se lit une fois par passe, dans la variable de la passe que l'appelant
	 * tient : aucune propriété statique ne le garde d'une passe à l'autre. Un fichier absent ou illisible
	 * n'interdit rien.
	 */
	public static function acceptRobots(string $url, string $userAgent, \Closure $request, array &$robots): bool {

		$uri = self::parse($url);

		if($uri === NULL) {
			return FALSE;
		}

		$origin = self::getOrigin($uri);

		if(array_key_exists($origin, $robots) === FALSE) {
			$robots[$origin] = self::getRobots($origin.'/robots.txt', $userAgent, $request);
		}

		// The path as written, still encoded: RFC 9309 (2.2.2) matches rules against the encoded path
		$path = (($uri->getRawPath() === '') ? '/' : $uri->getRawPath()).(($uri->getRawQuery() !== NULL) ? '?'.$uri->getRawQuery() : '');

		return self::acceptPath($robots[$origin]['rules'], $path);

	}

	/**
	 * Le `Crawl-delay` en secondes que le `robots.txt` de l'hôte demande au robot, 0 tant que acceptRobots()
	 * ne l'a pas lu dans la passe : c'est à l'appelant d'espacer ses lectures, CrawlLib ne sachant pas
	 * quel plancher il s'impose déjà.
	 */
	public static function getDelay(string $url, array $robots): int {

		$uri = self::parse($url);

		if($uri === NULL) {
			return 0;
		}

		$origin = self::getOrigin($uri);

		return array_key_exists($origin, $robots) ? $robots[$origin]['delay'] : 0;

	}

	private static function getOrigin(\Uri\Rfc3986\Uri $uri): string {
		return $uri->getScheme().'://'.$uri->getHost().(($uri->getPort() !== NULL) ? ':'.$uri->getPort() : '');
	}

	/**
	 * Le `robots.txt` d'une origine, lu par parseRobots(). Ses redirections se suivent et se contrôlent
	 * comme celles d'une page.
	 */
	private static function getRobots(string $url, string $userAgent, \Closure $request): array {

		$current = $url;

		for($redirection = 0; $redirection <= self::REDIRECTIONS; $redirection++) {

			$target = self::resolve($current);

			if($target['ip'] === NULL) {
				return self::ROBOTS_NONE;
			}

			$response = $request($current, $target['ip']);

			if($response['error'] !== NULL) {
				return self::ROBOTS_NONE;
			}

			if($response['code'] >= 300 and $response['code'] < 400 and $response['location'] !== NULL) {

				$current = self::getAbsoluteUrl($response['location'], $current);

				if($current === NULL) {
					return self::ROBOTS_NONE;
				}

				continue;

			}

			return ($response['code'] === 200) ? self::parseRobots($response['body'], $userAgent) : self::ROBOTS_NONE;

		}

		return self::ROBOTS_NONE;

	}

	/**
	 * Un `robots.txt` lu selon la RFC 9309 : les règles du groupe qui nomme le robot, ou du groupe `*`
	 * quand aucun ne le nomme, et le `Crawl-delay` de ce groupe, arrondi à la seconde supérieure (0 sans
	 * délai). Plusieurs groupes qui nomment le même robot n'en font qu'un (RFC 9309, 2.2.1).
	 *
	 * Un groupe s'ouvre sur une suite de lignes `User-agent`, et toute autre ligne `champ: valeur` clôt
	 * cette suite sans clore le groupe, comme le fait le parseur de référence de Google : un `User-agent`
	 * qui suit un `Crawl-delay`, un `Sitemap` ou une ligne inconnue ouvre un groupe neuf, mais les règles
	 * qui les suivent restent au groupe en cours. Lu autrement, `User-agent: *` puis `Crawl-delay: 30`
	 * puis `User-agent: SemrushBot` et `Disallow: /` interdirait tout à tous les robots. Une ligne vide ne
	 * sépare rien (RFC 9309, 2.1).
	 *
	 * Seuls les groupes du robot et de `*` se gardent, chacun une fois : un fichier de quelques centaines de
	 * kilo-octets qui répéterait des milliers d'agents devant des milliers de règles tiendrait sinon plus
	 * de mémoire que le processus n'en a, et ferait tomber la passe entière.
	 */
	public static function parseRobots(string $content, string $userAgent): array {

		$name = self::getRobotsName($userAgent);

		$rulesByAgent = [];
		$delayByAgent = [];
		$agents = [];
		$isReadingAgents = FALSE;

		foreach(self::getRobotsLines($content) as $line) {

			$line = trim(preg_replace('/#.*$/', '', $line));

			if(preg_match('/^([a-z_-]+)\s*:\s*(.*)$/i', $line, $match) === 0) {
				continue;
			}

			$field = strtolower($match[1]);
			$value = trim($match[2]);

			if($field === 'user-agent') {

				if($isReadingAgents === FALSE) {
					$agents = [];
				}

				$agent = self::getRobotsName($value);

				if(in_array($agent, [$name, '*'], TRUE) and in_array($agent, $agents, TRUE) === FALSE) {
					$agents[] = $agent;
					$rulesByAgent[$agent] ??= [];
					$delayByAgent[$agent] ??= 0;
				}

				$isReadingAgents = TRUE;
				continue;

			}

			$isReadingAgents = FALSE;

			if(in_array($field, ['allow', 'disallow'], TRUE) and $value !== '') {

				foreach($agents as $agent) {
					$rulesByAgent[$agent][] = [$field === 'allow', $value];
				}

			} else if($field === 'crawl-delay' and preg_match('/^[0-9]+(\.[0-9]+)?$/', $value) === 1) {

				foreach($agents as $agent) {
					$delayByAgent[$agent] = max($delayByAgent[$agent], (int)ceil(min((float)$value, self::ROBOTS_DELAY_MAX)));
				}

			}

		}

		foreach([$name, '*'] as $agent) {
			if(array_key_exists($agent, $rulesByAgent)) {
				return ['rules' => $rulesByAgent[$agent], 'delay' => $delayByAgent[$agent]];
			}
		}

		return self::ROBOTS_NONE;

	}

	/**
	 * Les lignes des ROBOTS_SIZE premiers octets. Au-delà, la ligne que la borne coupe se jette : lue
	 * telle quelle, `Allow: /prive-public` tronquée en `Allow: /p` ouvrirait ce que le site ferme, et
	 * `Crawl-delay: 30` tronquée en `Crawl-delay: 3` raccourcirait le délai qu'il demande.
	 */
	private static function getRobotsLines(string $content): array {

		// La coupe se cherche par strrpos(), linéaire : une expression qui remonte la dernière ligne coûterait,
		// sans le JIT de PCRE, le carré de sa longueur.
		if(strlen($content) > self::ROBOTS_SIZE) {

			$cut = substr($content, 0, self::ROBOTS_SIZE + 1);
			$end = max(strrpos($cut, "\n"), strrpos($cut, "\r"));

			$content = ($end === FALSE) ? '' : substr($cut, 0, $end);

		}

		return preg_split('/\r\n|\r|\n/', $content);

	}

	// Le nom sous lequel un `robots.txt` vise le robot : `Ouvretaferme-veille (+…)` se lit `ouvretaferme-veille`,
	// et la ligne `User-agent: Googlebot/2.1` se lit `googlebot`.
	private static function getRobotsName(string $userAgent): string {
		return strtolower(preg_split('#[\s/]#', $userAgent, 2)[0]);
	}

	// La règle la plus longue qui couvre le chemin l'emporte, Allow à longueur égale. `*` vaut toute suite
	// de caractères, `$` n'ancre qu'en fin de motif et se lit tel quel ailleurs (RFC 9309, 2.2.3).
	public static function acceptPath(array $rules, string $path): bool {

		$isAllowed = TRUE;
		$length = -1;

		foreach($rules as [$allow, $pattern]) {

			$isAnchored = str_ends_with($pattern, '$');

			$regex = '#^'.str_replace('\*', '.*', preg_quote($isAnchored ? substr($pattern, 0, -1) : $pattern, '#')).($isAnchored ? '$' : '').'#';

			// Un motif que PCRE abandonne (FALSE, retour arrière épuisé sur un robots.txt écrit pour) ne
			// couvre rien : il ne peut ni ouvrir ni fermer un chemin.
			if(preg_match($regex, $path) !== 1) {
				continue;
			}

			if(strlen($pattern) > $length or (strlen($pattern) === $length and $allow)) {
				$isAllowed = $allow;
				$length = strlen($pattern);
			}

		}

		return $isAllowed;

	}

	/**
	 * La lecture d'une adresse par le réseau, sur l'IP que resolve() a contrôlée : par CurlLib, que
	 * CurlLib::setLocked() ferme dans un processus qui ne doit rien joindre. Une page d'un hôte qui vient
	 * d'être lu attend une seconde.
	 *
	 * L'IP se juge de nouveau ici, avant toute connexion : la défense ne dépend pas de ce que l'appelant
	 * a vérifié. Le contrôle de l'IP jointe, après l'envoi, ne fait que s'assurer que curl l'a bien
	 * employée.
	 *
	 * `$isDecoded` demande à curl de défaire la compression : un serveur qui l'impose sans qu'on la
	 * demande rend sinon des octets compressés. La veille ne le demande pas, son empreinte portant sur
	 * le corps tel qu'il arrive.
	 */
	public static function getRequest(string $userAgent, bool $isDecoded = FALSE): \Closure {

		$hostLast = NULL;

		return function(string $url, string $ip) use($userAgent, $isDecoded, &$hostLast): array {

			if(self::isPublic($ip) === FALSE) {
				return ['error' => CURLE_COULDNT_CONNECT, 'code' => 0, 'body' => '', 'contentType' => NULL, 'location' => NULL];
			}

			$uri = self::parse($url);

			if($uri === NULL) {
				return ['error' => CURLE_COULDNT_CONNECT, 'code' => 0, 'body' => '', 'contentType' => NULL, 'location' => NULL];
			}

			$host = $uri->getHost();
			$port = $uri->getPort() ?? (($uri->getScheme() === 'https') ? 443 : 80);

			if($host === $hostLast) {
				sleep(1);
			}

			$hostLast = $host;

			$body = '';
			$isTooLarge = FALSE;

			['error' => $error, 'infos' => $infos] = self::execute($uri->toRawString(), [], 'GET', self::getOptions($host.':'.$port.':'.$ip, $userAgent, $isDecoded, self::getWriter($body, $isTooLarge)));

			if($error !== NULL) {
				return ['error' => $isTooLarge ? CURLE_FILESIZE_EXCEEDED : $error, 'code' => 0, 'body' => '', 'contentType' => NULL, 'location' => NULL];
			}

			if(self::isPinned($infos, $ip) === FALSE) {
				return ['error' => CURLE_COULDNT_CONNECT, 'code' => 0, 'body' => '', 'contentType' => NULL, 'location' => NULL];
			}

			return [
				'error' => NULL,
				'code' => $infos['httpCode'],
				'body' => $body,
				'contentType' => $infos['contentType'] ?: NULL,
				'location' => $infos['redirectUrl'] ?: NULL,
			];

		};

	}

	/**
	 * Une requête par CurlLib, seule porte de curl : son numéro d'erreur, NULL quand elle aboutit, et ce
	 * que curl dit de la connexion, NULL quand CurlLib a refusé avant de l'ouvrir.
	 */
	private static function execute(string $url, array|string $params, string $mode, array $options): array {

		$curl = new CurlLib();
		$curl->setUrlAsIs(TRUE);

		try {
			$curl->exec($url, $params, $mode, $options);
		} catch(\Exception $e) {
			return ['error' => $e->getCode(), 'infos' => $curl->getLastInfos()];
		}

		return ['error' => NULL, 'infos' => $curl->getLastInfos()];

	}

	/**
	 * L'IP jointe doit être celle que resolve() a contrôlée : une entrée de CURLOPT_RESOLVE que curl
	 * n'appliquerait pas à l'hôte qu'il analyse le laisserait résoudre de lui-même. Appelée par getRequest()
	 * et getPostResponse(), elle n'est publique que pour les tests.
	 */
	public static function isPinned(array $infos, string $ip): bool {
		return $infos['primaryIp'] === $ip;
	}

	/**
	 * L'envoi d'un message à une adresse tierce, sur l'IP que resolveOutside() a contrôlée : un POST en
	 * `https` sur le port 443, qui ne suit aucune redirection, ne lit que POST_SIZE octets de la réponse et
	 * n'attend pas entre deux envois au même hôte. `$ipsMachine` se lit une fois ici, pas à chaque envoi.
	 *
	 * L'envoi tient en trois temps que rien ne mêle : préparer la poignée et tous ses contrôles
	 * (getPostOptions()), l'exécuter, juger ce qui revient (getPostResponse()). Un envoi de plusieurs
	 * poignées à la fois reprendrait le premier et le dernier tels quels.
	 *
	 * Un processus scellé ne lit pas les adresses de la machine, et tout envoi y est refusé.
	 */
	public static function getPostRequest(string $userAgent, ?array $ipsMachine = NULL): \Closure {

		if($ipsMachine === NULL and CurlLib::isSealed() === FALSE) {
			$ipsMachine = self::getIpsMachine();
		}

		return function(string $url, string $ip, array $headers, #[\SensitiveParameter] string $body) use($userAgent, $ipsMachine): array {

			$host = self::getHostOutside($url);

			if($ipsMachine === NULL or $host === NULL) {
				return ['error' => CURLE_COULDNT_CONNECT, 'code' => 0, 'body' => ''];
			}

			$content = '';
			$isTooLarge = FALSE;

			$options = self::getPostOptions(
				$host,
				$ip,
				$ipsMachine,
				$userAgent,
				$headers,
				$body,
				self::getWriter($content, $isTooLarge, self::POST_SIZE)
			);

			if($options === NULL) {
				return ['error' => CURLE_COULDNT_CONNECT, 'code' => 0, 'body' => ''];
			}

			['error' => $error, 'infos' => $infos] = self::execute(self::parse($url)->toRawString(), $body, 'POST', $options);

			return self::getPostResponse($infos, $content, $error, $ip);

		};

	}

	/**
	 * La poignée d'un envoi à `$host`, épinglé sur `$ip` en 443, entière, corps compris, ou NULL quand
	 * elle ne doit pas partir. Sans autre appelant que getPostRequest() et les tests : un envoi de
	 * plusieurs poignées à la fois la reprendra telle quelle.
	 *
	 * L'IP se juge ici, publique et hors de la machine, et l'épingle s'y écrit de cette IP même : qui
	 * prépare une poignée ne peut ni sauter le contrôle, ni épingler une autre IP que celle qu'il fait
	 * juger. Un en-tête qui porte un saut de ligne en ouvrirait un second.
	 *
	 * Sur getOptions(), dont l'épingle, le proxy vide et le refus des redirections valent tels quels :
	 * `https` seul, des délais courts, et aucune taille annoncée refusée, une réponse longue se coupant à
	 * l'écrivain sans faire échouer l'envoi. CURLOPT_PREREQFUNCTION compare l'IP et le port joints à
	 * l'épingle avant que la requête soit écrite : après coup, le corps serait déjà parti.
	 */
	public static function getPostOptions(string $host, string $ip, array $ipsMachine, string $userAgent, array $headers, #[\SensitiveParameter] string $body, \Closure $writer): ?array {

		if(self::isHost($host) === FALSE or self::isPublic($ip) === FALSE or in_array($ip, $ipsMachine, TRUE)) {
			return NULL;
		}

		$lines = [];

		foreach($headers as $name => $value) {

			if(preg_match('/[\r\n]/', $name.$value) === 1) {
				return NULL;
			}

			$lines[] = $name.': '.$value;

		}

		$options = array_replace(self::getOptions($host.':443:'.$ip, $userAgent, FALSE, $writer), [
			CURLOPT_PROTOCOLS_STR => 'https',
			CURLOPT_TIMEOUT => self::POST_TIMEOUT,
			CURLOPT_CONNECTTIMEOUT => self::POST_CONNECT_TIMEOUT,
			CURLOPT_POST => TRUE,
			CURLOPT_POSTFIELDS => $body,
			CURLOPT_HTTPHEADER => $lines,
			CURLOPT_PREREQFUNCTION => fn($curl, string $ipJoined, string $ipLocal, int $portJoined, int $portLocal): int => ($ipJoined === $ip and $portJoined === 443) ? CURL_PREREQFUNC_OK : CURL_PREREQFUNC_ABORT,
		]);

		unset($options[CURLOPT_MAXFILESIZE]);

		return $options;

	}

	/**
	 * Ce que vaut un envoi une fois exécuté : son numéro d'erreur ou NULL, le code de la réponse et les
	 * POST_SIZE premiers octets de son corps. Sans autre appelant que getPostRequest() et les tests : un
	 * envoi de plusieurs poignées à la fois jugera chacune par elle.
	 *
	 * L'écrivain fait échouer curl quand il coupe une réponse longue : ce n'est pas un échec de l'envoi,
	 * le serveur a répondu et son code se lit.
	 */
	public static function getPostResponse(?array $infos, string $body, ?int $error, string $ip): array {

		if($error === CURLE_WRITE_ERROR and strlen($body) === self::POST_SIZE) {
			$error = NULL;
		}

		if($infos === NULL or $error !== NULL) {
			return ['error' => $error ?? CURLE_COULDNT_CONNECT, 'code' => 0, 'body' => ''];
		}

		if(self::isPinned($infos, $ip) === FALSE) {
			return ['error' => CURLE_COULDNT_CONNECT, 'code' => 0, 'body' => ''];
		}

		return ['error' => NULL, 'code' => $infos['httpCode'], 'body' => $body];

	}

	/**
	 * Les options de curl pour une lecture épinglée sur `$resolve` (`hôte:port:ip`).
	 *
	 * CURLOPT_MAXFILESIZE refuse d'emblée une taille annoncée, mais compte les octets tels qu'ils
	 * arrivent, compressés : seul l'écrivain voit le corps décompressé, et c'est lui qui le borne. PHP
	 * applique les options dans l'ordre et CURLOPT_RETURNTRANSFER remplace l'écrivain : posé ici avant
	 * lui, il n'est plus ajouté par CurlLib::prepare() après.
	 */
	public static function getOptions(string $resolve, string $userAgent, bool $isDecoded, \Closure $writer): array {

		$options = [
			CURLOPT_RETURNTRANSFER => TRUE,
			CURLOPT_FOLLOWLOCATION => FALSE,
			CURLOPT_RESOLVE => [$resolve],
			CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
			CURLOPT_PROXY => '',
			CURLOPT_PROTOCOLS_STR => 'http,https',
			CURLOPT_TIMEOUT => self::TIMEOUT,
			CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
			CURLOPT_MAXFILESIZE => self::SIZE,
			CURLOPT_WRITEFUNCTION => $writer,
			CURLOPT_REFERER => NULL,
			CURLOPT_USERAGENT => $userAgent,
		];

		if($isDecoded) {
			$options[CURLOPT_ENCODING] = '';
		}

		return $options;

	}

	/**
	 * L'écrivain de curl : il accumule le corps dans `$body` et coupe la lecture dès que le corps dépasse
	 * `$size`, en gardant ce qui tient encore. Rendre moins d'octets qu'on n'en reçoit fait échouer
	 * curl_exec(), et `$isTooLarge` dit pourquoi.
	 */
	public static function getWriter(string &$body, bool &$isTooLarge, int $size = self::SIZE): \Closure {

		return function($curl, string $chunk) use(&$body, &$isTooLarge, $size): int {

			if(strlen($body) + strlen($chunk) > $size) {
				$body .= substr($chunk, 0, $size - strlen($body));
				$isTooLarge = TRUE;
				return 0;
			}

			$body .= $chunk;

			return strlen($chunk);

		};

	}

}
?>
