<?php
namespace structure;

/**
 * La veille du matin sur la nuit de la démo.
 *
 * Le serveur de la démo ne joint personne : il répond. Sa route signée rend ce que sa nuit a écrit dans un
 * fichier, et la production, à 7 h 30, le compare au témoin de ce qu'elle a publié (`DemoExportLib`). Elle
 * n'écrit dans le salon de l'équipe que si quelque chose cloche.
 *
 * La veille prouve une nuit ratée, pas une intrusion, et le compteur du pare-feu que rend la démo ne prouve pas
 * à lui seul qu'aucun appel n'est sorti : cela reste au journal du serveur.
 *
 * Le message ne reprend aucune chaîne de la réponse : il nomme l'écart par des libellés écrits ici.
 */
class DemoWatchLib {

	// L'adresse de la démo, en littéral : `Lime::getUrl()` ne rend que celle de l'installation qui s'exécute.
	const URL = 'https://www.testerouvretaferme.org/structure/remote/demo';

	const KEY = 'demo-watch';

	// Écrit par le compte qui joue la nuit de la démo, lu par celui du serveur web, qui ne peut pas l'écrire.
	const NIGHT_FILE = '/var/lib/otf-nuit/night.json';

	// La réponse tient en quelques centaines d'octets : au-delà, ce n'est pas elle.
	const BODY_MAX = 4096;

	/**
	 * Les étapes de la nuit de la démo, seule source de leur liste : la nuit écrit dans `failure` le nom de
	 * celle où elle s'est arrêtée. Un nom absent d'ici est lui-même une alerte, pour qu'une nuit qui diverge
	 * de cette liste se voie.
	 */
	const STEPS = [
		'manifest' => 'la lecture du témoin',
		'fingerprint' => 'le contrôle des empreintes',
		'commit' => 'la mise du code sur le commit publié',
		'import' => 'l\'import des bases',
		'images' => 'l\'extraction des images',
		'switch' => 'la bascule',
	];

	const FIELDS = ['builtAt', 'commit', 'importedAt', 'failure', 'blocked', 'blockedAt', 'head'];

	/**
	 * Ce que la démo rend à la veille : le fichier de sa nuit, réduit aux champs connus, et le commit que porte
	 * son installation. Un fichier absent ou illisible rend des champs vides et un compteur à zéro, que la veille
	 * lit comme une nuit qui n'a pas eu lieu.
	 */
	public static function getNight(string $file = self::NIGHT_FILE, string $git = LIME_DIRECTORY.'/.git'): array {

		$night = is_file($file) ? json_decode(file_get_contents($file), TRUE) : NULL;

		if(is_array($night) === FALSE) {
			$night = [];
		}

		$empty = array_fill_keys(self::FIELDS, NULL);

		$night = array_replace($empty, ['blocked' => 0], array_intersect_key($night, $empty));

		$night['head'] = \main\HeadLib::get($git)['head'];

		return $night;

	}

	/**
	 * Le témoin de la dernière publication, ou NULL si la production n'en garde aucun de lisible.
	 */
	public static function readManifest(string $file = DemoExportLib::LOCAL_DIRECTORY.DemoExportLib::MANIFEST_FILE): ?array {

		$manifest = is_file($file) ? json_decode(file_get_contents($file), TRUE) : NULL;

		if(
			is_array($manifest) === FALSE or
			self::isDatetime($manifest['builtAt'] ?? NULL) === FALSE or
			self::isCommit($manifest['commit'] ?? NULL) === FALSE
		) {
			return NULL;
		}

		return $manifest;

	}

	/**
	 * Les écarts entre ce que la démo dit de sa nuit et ce que la production a publié, une phrase chacun.
	 *
	 * @param mixed $night La réponse de la démo, décodée, de quelque forme qu'elle soit
	 * @param ?array $manifest Le témoin gardé par la production
	 * @param string $today Le jour de la veille
	 * @return list<string>
	 */
	public static function check(mixed $night, ?array $manifest, string $today): array {

		if($manifest === NULL) {
			return ['La production ne garde aucun témoin de publication.'];
		}

		$messages = [];

		if(substr($manifest['builtAt'], 0, 10) !== $today) {
			$messages[] = 'La production n\'a rien publié cette nuit.';
		}

		$field = self::findMalformed($night);

		if($field !== NULL) {
			$messages[] = 'La réponse de la démo n\'a pas la forme attendue ('.$field.').';
			return $messages;
		}

		if($night['failure'] !== NULL) {

			if(array_key_exists($night['failure'], self::STEPS)) {
				$messages[] = 'La nuit de la démo s\'est arrêtée pendant '.self::STEPS[$night['failure']].'.';
			} else {
				$messages[] = 'La nuit de la démo s\'est arrêtée à une étape que la production ne connait pas.';
			}

		}

		if($night['importedAt'] === NULL or $night['builtAt'] !== $manifest['builtAt']) {
			$messages[] = 'La démo n\'a pas importé la dernière publication.';
		}

		if($night['commit'] !== $manifest['commit'] or $night['head'] !== $manifest['commit']) {
			$messages[] = 'La démo ne tourne pas sur le commit publié.';
		}

		if($night['blocked'] > 0) {
			$messages[] = 'Le pare-feu de la démo a bloqué '.$night['blocked'].' appel'.($night['blocked'] > 1 ? 's' : '').' sortant'.($night['blocked'] > 1 ? 's' : '').'.';
		}

		return $messages;

	}

	/**
	 * Le premier champ dont la forme n'est pas celle attendue, par son nom d'ici, ou NULL.
	 */
	private static function findMalformed(mixed $night): ?string {

		if(is_array($night) === FALSE) {
			return 'réponse';
		}

		$forms = [
			'builtAt' => fn($value) => ($value === NULL or self::isDatetime($value)),
			'commit' => fn($value) => ($value === NULL or self::isCommit($value)),
			'importedAt' => fn($value) => ($value === NULL or self::isDatetime($value)),
			'failure' => fn($value) => ($value === NULL or is_string($value)),
			'blocked' => fn($value) => (is_int($value) and $value >= 0),
			'blockedAt' => fn($value) => ($value === NULL or self::isDatetime($value)),
			'head' => fn($value) => ($value === NULL or self::isCommit($value)),
		];

		foreach($forms as $field => $isValid) {

			if(array_key_exists($field, $night) === FALSE or $isValid($night[$field]) === FALSE) {
				return $field;
			}

		}

		return NULL;

	}

	private static function isDatetime(mixed $value): bool {
		return (is_string($value) and preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value) === 1);
	}

	private static function isCommit(mixed $value): bool {
		return (is_string($value) and preg_match('/^[0-9a-f]{40}$/', $value) === 1);
	}

	/**
	 * Le message de la veille, ou NULL les bons matins. Une veille allumée sans publication configurée est
	 * elle-même un écart : rien ne part vers la démo, et personne ne le saurait.
	 */
	public static function getMessage(bool $isPublished, mixed $night, ?array $manifest, string $today): ?string {

		$messages = [];

		if($isPublished === FALSE) {
			$messages[] = 'La publication de la démo n\'est pas configurée sur la production.';
		}

		if($night === NULL) {
			$messages[] = 'La démo n\'a pas répondu à la veille.';
		} else {
			$messages = [...$messages, ...self::check($night, $manifest, $today)];
		}

		if($messages === []) {
			return NULL;
		}

		return '🌙 Démo, veille du '.$today."\n".implode("\n", $messages);

	}

	/**
	 * La route ne rend la nuit que sur l'installation de la démo, et sous une clé posée par
	 * `StructureSetting::setDemoWatchKey()`, qui écarte une valeur trop courte.
	 */
	public static function isRouteOpen(bool $isDemo): bool {
		return ($isDemo and StructureSetting::hasDemoWatchKey());
	}

	/**
	 * Ce qui, dans les réglages de la production, est posé à moitié, une phrase chacun. Un compte de dépôt
	 * incomplet se dit même veille éteinte : la nuit lève alors sans publier, et le salon doit le lire.
	 *
	 * @return list<string>
	 */
	public static function getMisconfigurations(): array {

		$messages = [];

		try {
			DemoExportLib::getServer();
		} catch(\Exception) {
			$messages[] = 'Le compte de dépôt de la démo n\'est posé qu\'à moitié (StructureSetting::$demoServer).';
		}

		if(StructureSetting::$demoWatch and StructureSetting::hasDemoWatchKey() === FALSE) {
			$messages[] = 'La veille est allumée sans sa clé, ou avec une clé trop courte (demo-watch).';
		}

		return $messages;

	}

	public static function getMisconfigurationMessage(array $messages, string $today): string {
		return '🌙 Démo, veille du '.$today."\n".'La publication de la démo est mal configurée sur la production.'."\n".implode("\n", $messages);
	}

	/**
	 * La veille de la production. Rend FALSE quand un message devait partir et n'est pas parti.
	 */
	public static function watch(): bool {

		$messages = self::getMisconfigurations();

		// Avant toute lecture de la démo : une clé d'exemple ne doit rien signer, et un réglage incomplet ne
		// dit rien de la nuit.
		if($messages !== []) {
			return \communication\TeamChannelLib::send(self::getMisconfigurationMessage($messages, \Clock::date()));
		}

		if(StructureSetting::$demoWatch === FALSE) {
			return TRUE;
		}

		$message = self::getMessage(
			DemoExportLib::getServer() !== NULL,
			self::fetch(),
			self::readManifest(),
			\Clock::date()
		);

		if($message === NULL) {
			return TRUE;
		}

		return \communication\TeamChannelLib::send($message);

	}

	/**
	 * La réponse de la démo, décodée, ou NULL quand elle ne répond pas ce qu'on attend d'elle : https seul,
	 * aucune redirection suivie, 200 seul, et un corps borné.
	 */
	private static function fetch(): mixed {

		$curl = new \util\CurlLib();
		$curl->setUrlAsIs(TRUE);

		$content = '';

		// Le corps se compte à mesure qu'il arrive : une réponse sans longueur annoncée s'arrête au plafond, où
		// rendre moins d'octets que reçus interrompt le transfert.
		$receive = function($handle, string $chunk) use (&$content): int {

			if(strlen($content) + strlen($chunk) > self::BODY_MAX) {
				return 0;
			}

			$content .= $chunk;

			return strlen($chunk);

		};

		try {

			$curl->exec(self::URL, [], 'GET', [
				CURLOPT_HTTPHEADER => ['Authorization: '.\Lime::signRemoteHeader(self::KEY, self::URL)],
				CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
				CURLOPT_FOLLOWLOCATION => FALSE,
				// Avant la fonction d'écriture : posée après, cette option la remplace.
				CURLOPT_RETURNTRANSFER => FALSE,
				CURLOPT_WRITEFUNCTION => $receive,
				CURLOPT_TIMEOUT => 20,
				CURLOPT_CONNECTTIMEOUT => 10,
			]);

		} catch(\util\CurlException) {
			return NULL;
		}

		if($curl->getLastInfos()['httpCode'] !== 200) {
			return NULL;
		}

		return json_decode($content, TRUE);

	}

}
?>
