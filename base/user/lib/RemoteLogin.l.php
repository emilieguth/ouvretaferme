<?php
namespace user;

/**
 * L'entrée sans mot de passe dans une instance, par un formulaire qu'une autre instance fait poster au navigateur
 * de son compte : le bac à sable, où la production fait entrer dans une structure de test, ou toute instance qui
 * se fie de même à la production. Vivent ici les règles que rencontre le navigateur, qui ne doivent pas diverger
 * d'une instance à l'autre, et le corps signé que le navigateur porte quand rien ne passe de serveur à serveur
 * (`sign()`, `verify()`). Un appelant qui transmet son jeton de serveur à serveur garde ce transport à lui.
 *
 * Le formulaire arrive d'un autre site, donc sans cookie de session : rien d'autre que son origine ne dit qu'il
 * part de l'instance qui l'a émis (`acceptOrigin()`). Sans elle, n'importe quel site ferait entrer son visiteur
 * dans le compte de qui a demandé l'entrée.
 */
class RemoteLoginLib {

	/**
	 * Les champs que `sign()` ajoute aux claims et que `verify()` retire : un claim de ce nom remplacerait
	 * l'échéance, le nonce ou la signature.
	 */
	private const FIELDS_SIGNED = ['expiresAt', 'nonce', 'remoteKey'];

	/**
	 * La clé de session des structures auxquelles un formulaire borne la session (`restrictStructures()`).
	 */
	private const SESSION_STRUCTURES = 'remoteStructures';

	/**
	 * Un jeton à usage unique, de la taille de celui du défi : `isToken()` n'en reconnait aucune autre forme.
	 */
	public static function createToken(): string {
		return bin2hex(random_bytes(ChallengeLib::TOKEN_BYTES));
	}

	/**
	 * Ce texte a-t-il la forme exacte d'un jeton de `createToken()` ? L'appelant le demande avant toute lecture en
	 * base ou dans le cache, et la réponse tient à l'octet près : une majuscule ou un saut de ligne final ne
	 * désignent aucun jeton émis.
	 */
	public static function isToken(?string $token): bool {

		return (
			$token !== NULL and
			preg_match('/^[0-9a-f]{'.(ChallengeLib::TOKEN_BYTES * 2).'}$/D', $token) === 1
		);

	}

	/**
	 * L'origine du formulaire est-elle celle de l'instance qui l'émet ? La comparaison est une égalité stricte :
	 * absente ou `null`, ce qu'un navigateur envoie après une redirection entre sites ou depuis un cadre isolé,
	 * l'origine est refusée, comme toute autre écriture de la bonne. Une origine attendue vide n'ouvre rien : un
	 * réglage absent ne laisse pas entrer un formulaire sans origine.
	 */
	public static function acceptOrigin(?string $origin, string $expected): bool {

		return (
			$expected !== '' and
			$origin === $expected
		);

	}

	/**
	 * Connecte ce compte s'il peut entrer sans mot de passe (`LoginLinkLib::acceptUser()`), et dit s'il l'est.
	 *
	 * Un compte absent rend FALSE sans rien lever : l'instance d'arrivée ne connait pas toujours un compte que
	 * l'instance d'origine connait, une copie de la veille celui qui a été créé depuis, et c'est à l'appelant de
	 * le dire à la personne.
	 */
	public static function logIn(User $eUser): bool {

		if($eUser->empty()) {
			return FALSE;
		}

		return (
			LoginLinkLib::acceptUser($eUser) and
			ConnectionLib::logInUser($eUser)
		);

	}

	/**
	 * Borne la session aux structures que nomme le formulaire, une liste d'identifiants : `\structure\MemberLib::getOnline()`
	 * et `\structure\StructureLib::getOnline()` ne rendent plus que celles-là, et tout droit d'adhésion en part. Une
	 * liste vide n'ouvre aucune structure. Elle se pose après `logIn()`, qui régénère la session et la viderait.
	 *
	 * @param int[] $structures
	 */
	public static function restrictStructures(array $structures): void {
		\session\SessionLib::set(self::SESSION_STRUCTURES, array_values(array_map(intval(...), $structures)));
	}

	/**
	 * Les structures auxquelles la session est bornée, ou NULL quand aucun formulaire ne l'a bornée. Une requête sans
	 * session, celle de l'API, n'a aucune borne : la clé d'API porte sa structure.
	 *
	 * @return ?int[]
	 */
	public static function getRestrictedStructures(): ?array {

		if(
			\session\SessionLib::isInitialized() === FALSE or
			\session\SessionLib::exists(self::SESSION_STRUCTURES) === FALSE
		) {
			return NULL;
		}

		return \session\SessionLib::get(self::SESSION_STRUCTURES);

	}

	/**
	 * Les champs d'un formulaire que le navigateur postera à `$path` sur une autre instance, signés sous la clé
	 * nommée `$name` (`\Lime::setRemoteKey()`) : les claims, leur échéance dans `$lifetime` secondes, et un nonce
	 * que `verify()` ne laisse servir qu'une fois. La clé ne voyage pas. Le navigateur lit le corps, qui ne porte
	 * donc rien que la personne ne puisse voir.
	 *
	 * Les champs rendus sont à plat, un nom de champ par valeur (`structures[0]`), tels que `http_build_query()`
	 * les écrit : c'est sous cette forme que PHP les relit dans `$_POST`, donc celle que la signature couvre des
	 * deux côtés.
	 *
	 * L'échéance tient dans la fenêtre de la signature : au-delà de `\Lime::REMOTE_LIFETIME`, `\Lime::verifyRemote()`
	 * refuserait le corps avant elle, et la durée demandée ne vaudrait rien.
	 *
	 * @return array<string, string>
	 */
	public static function sign(string $name, string $path, array $claims, int $lifetime): array {

		if($lifetime <= 0 or $lifetime > \Lime::REMOTE_LIFETIME) {
			throw new \Exception('Lifetime out of ]0, '.\Lime::REMOTE_LIFETIME.']: '.$lifetime);
		}

		$claimsSigned = array_intersect_key($claims, array_flip(self::FIELDS_SIGNED));

		if($claimsSigned !== []) {
			throw new \Exception('Claims named as a signed field: '.implode(', ', array_keys($claimsSigned)));
		}

		$query = http_build_query($claims + [
			'expiresAt' => \Clock::timestamp() + $lifetime,
			'nonce' => self::createToken(),
		]);

		$fields = [];

		foreach(explode('&', parse_url(\Lime::signRemote($name, $path.'?'.$query), PHP_URL_QUERY)) as $pair) {

			[$field, $value] = explode('=', $pair, 2);

			$fields[urldecode($field)] = urldecode($value);

		}

		return $fields;

	}

	/**
	 * Les claims d'un corps signé par `sign()` sous la clé `$name` pour ce chemin et posté depuis `$expectedOrigin`,
	 * ou NULL sur tout refus, qui ne dit pas sa cause. Le nonce est consommé en dernier : un corps refusé pour une
	 * autre raison ne brûle pas le sien.
	 *
	 * Les claims reviennent comme le formulaire les a portés, en chaînes, et une liste vide n'y figure pas,
	 * `http_build_query()` ne l'écrivant pas.
	 */
	public static function verify(string $name, string $path, array $post, ?string $origin, string $expectedOrigin): ?array {

		// Sans cache, rien ne retient un nonce, et un corps accepté passerait de nouveau à chaque envoi jusqu'à son
		// échéance.
		if(
			self::acceptOrigin($origin, $expectedOrigin) === FALSE or
			\Cache::isDisabled() or
			\Lime::verifyRemote($name, $path, $post) === FALSE
		) {
			return NULL;
		}

		// La signature prouve que la clé a signé ces champs, pas que `sign()` les a posés : `\Lime::signRemote()`
		// signe aussi un corps sans échéance ni nonce, qui ne passe pas.
		$expiresAt = $post['expiresAt'] ?? NULL;
		$nonce = $post['nonce'] ?? NULL;

		if(
			is_string($expiresAt) === FALSE or
			ctype_digit($expiresAt) === FALSE or
			(int)$expiresAt <= \Clock::timestamp() or
			is_string($nonce) === FALSE or
			self::isToken($nonce) === FALSE
		) {
			return NULL;
		}

		// `\Lime::verifyRemote()` accepte la signature tant que l'horloge du serveur est à moins de
		// `\Lime::REMOTE_LIFETIME` de l'instant de signature, avant comme après : la clé du nonce vit deux fois cette
		// durée, ce qui couvre ce que la signature peut encore valoir après son premier passage.
		if(\Cache::redis()->add('user-remote-login-'.$name.'-'.$nonce, 1, 2 * \Lime::REMOTE_LIFETIME) === FALSE) {
			return NULL;
		}

		return array_diff_key($post, array_flip(self::FIELDS_SIGNED));

	}

}
?>
