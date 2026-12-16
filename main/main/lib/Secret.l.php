<?php
namespace main;

/**
 * Les clés qu'une installation de dev tire elle-même dans son `main/secret.c.php`.
 *
 * `main/secret-example.c.php` ne pose que la base, Redis, l'environnement, les packages et Mapbox
 * (`SecretExampleSentinel`), et aucune clé : une valeur écrite dans l'exemple serait la même sur toutes les
 * installations. Sans elles, le chiffrement (`CryptLib`), la signature des ventes et des caisses
 * (`securing\SignatureLib`), les PDF (les routes `->remote()`) et les codes de l'API échouent, en dev comme dans
 * les tests. `docker/install.sh` les complète par `main/secret`, chacune tirée au hasard, sans jamais réécrire une
 * clé déjà posée : la changer rendrait illisible ce qu'elle a chiffré ou signé.
 */
class SecretLib {

	/**
	 * Les secrets de `MainSetting::$crypt` que lit le code, celui de l'équipe compris : `YesterdaySecretSentinelTest`
	 * vérifie, hors de la copie publique où il ne part pas (`main/main/Main.s.php`), que chaque nom lu par `CryptLib` y est.
	 */
	const CRYPT = ['discord', 'enablebanking', 'mail', 'payment', 'structure', 'superpdp', 'user', 'webhook'];

	/**
	 * Les clés des routes `->remote()`, qui rendent les PDF des ventes, des factures et de la comptabilité, et
	 * l'éditeur d'avatar pour `selling`.
	 */
	const REMOTE = ['accounting', 'invoicing', 'selling'];

	/**
	 * Les clés que le secret chargé ne pose pas, chacune sous l'instruction qui la poserait, sans valeur.
	 *
	 * @return list<string>
	 */
	public static function getMissing(): array {

		$missing = [];

		foreach(self::CRYPT as $name) {
			if((MainSetting::$crypt[$name] ?? '') === '') {
				$missing[] = 'main\\MainSetting::$crypt:'.$name;
			}
		}

		if(MainSetting::$hmacKeys === []) {
			$missing[] = 'main\\MainSetting::$hmacKeys';
		}

		foreach(self::REMOTE as $name) {
			if((\Lime::getRemoteKey($name) ?? '') === '') {
				$missing[] = 'Lime::setRemoteKey:'.$name;
			}
		}

		if(\api\ApiSetting::$encryptionKey === '') {
			$missing[] = 'api\\ApiSetting::$encryptionKey';
		}

		return $missing;

	}

	/**
	 * Ajoute à la fin du secret de `$path`, avant sa balise fermante quand il en a une, une instruction par clé de
	 * `$missing`, chacune d'une valeur tirée ici. Ce qui précède reste à l'octet.
	 *
	 * @param list<string> $missing Les clés de `getMissing()`
	 */
	public static function complete(string $path, array $missing): void {

		$lines = array_map(self::getStatement(...), $missing);

		$content = file_get_contents($path);

		if($content === FALSE) {
			throw new \Exception('Secret illisible : '.$path);
		}

		$block = "\n// Clés tirées à l'installation par main/secret : les changer rend illisible ce qu'elles ont chiffré ou signé.\n".implode("\n", $lines)."\n";

		// La balise fermante se lit parmi les jetons : ses deux caractères peuvent aussi se trouver dans une valeur
		$position = FALSE;
		$offset = 0;

		foreach(token_get_all($content) as $token) {

			$text = is_array($token) ? $token[1] : $token;

			if(is_array($token) and $token[0] === T_CLOSE_TAG) {
				$position = $offset;
			}

			$offset += strlen($text);

		}

		if($position === FALSE) {
			$content = rtrim($content)."\n".$block;
		} else {
			$content = rtrim(substr($content, 0, $position))."\n".$block.substr($content, $position);
		}

		if(file_put_contents($path, $content, LOCK_EX) === FALSE) {
			throw new \Exception('Secret non écrit : '.$path);
		}

	}

	private static function getStatement(string $key): string {

		$value = var_export(bin2hex(random_bytes(32)), TRUE);

		if(str_starts_with($key, 'main\\MainSetting::$crypt:')) {
			return '\\main\\MainSetting::$crypt['.var_export(substr($key, strlen('main\\MainSetting::$crypt:')), TRUE).'] = '.$value.';';
		}

		if(str_starts_with($key, 'Lime::setRemoteKey:')) {
			return 'Lime::setRemoteKey('.var_export(substr($key, strlen('Lime::setRemoteKey:')), TRUE).', '.$value.');';
		}

		return match($key) {
			'main\\MainSetting::$hmacKeys' => '\\main\\MainSetting::$hmacKeys = ['.$value.'];',
			'api\\ApiSetting::$encryptionKey' => '\\api\\ApiSetting::$encryptionKey = '.$value.';',
		};

	}

}
?>
