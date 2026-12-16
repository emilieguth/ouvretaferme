<?php
namespace user;

/**
 * Le passage d'un compte connecté sous un hôte déclaré par `\Lime::setSessionHosts()` vers www, qui
 * ne partage pas son cookie : l'hôte émet un jeton Redis à usage unique, www le reçoit.
 *
 * Rien ne connecte au premier passage sur www. www pose dans sa session un nonce tiré par le
 * serveur, puis renvoie le navigateur vers l'hôte émetteur, qui ne confirme que pour la session
 * qui a émis : celle qui porte le secret dont le jeton garde l'empreinte, sous le même compte. Le
 * jeton confirmé, lié au nonce, revient enfin sur www, qui ne connecte que la session qui porte ce
 * nonce. Un lien volé et rejoué depuis un autre navigateur échoue donc sur l'hôte, faute de session
 * émettrice, et un lien forgé suivi par un tiers sur www échoue de même, la session de l'hôte qu'il
 * présente n'étant pas celle de l'émetteur.
 *
 * Même adresse et même navigateur qu'à l'émission, et www anonyme ou déjà sur ce compte : l'aller
 * et retour se fait sans écran. Sinon, un écran nomme le compte et le clic fait le même chemin.
 */
class PassageLib {

	/** Le temps de deux redirections : un jeton qui traîne est un compte à prendre. */
	const TIMEOUT = 30;

	/** Le préfixe de la clé nomme l'étape du jeton : un jeton d'émission ne passe jamais pour un jeton confirmé. */
	const TOKEN_ISSUED = 'passage-issued-';

	const TOKEN_CONFIRMED = 'passage-confirmed-';

	/** Sur www, les nonces posés par `enter()`, indexés par le jeton d'émission. */
	const SESSION = 'passageNonce';

	/** Sur l'hôte, le secret de la session émettrice et le compte pour lequel il a été tiré. */
	const SESSION_SECRET = 'passageSecret';

	/**
	 * Un passage abandonné laisse son nonce, que rien ne retire avant la connexion : la session n'en
	 * garde que les derniers.
	 */
	const NONCES_MAX = 10;

	const REFUSED = 'refused';
	const CONFIRM = 'confirm';
	const SCREEN = 'screen';
	const CONFIRMED = 'confirmed';
	const LOGGED_IN = 'logged-in';

	/**
	 * Une adresse de www demandée par l'hôte : un chemin absolu qui reste sur le site, `/` sinon. Le
	 * passage la colle derrière l'adresse de www, donc une adresse complète, même du site, n'a pas
	 * de sens ici.
	 */
	public static function getTarget(string $target): string {

		if(
			str_starts_with($target, '/') and
			\Lime::isSameSite($target)
		) {
			return $target;
		} else {
			return '/';
		}

	}

	/**
	 * Le jeton d'émission, ou `''` quand le compte ne passe pas : il arrive alors sur www sans compte.
	 *
	 * Une connexion externe ne passe pas : www en ferait une connexion ordinaire du compte emprunté,
	 * sans retour possible au compte de l'administrateur.
	 */
	public static function create(User $eUserOnline, string $target): string {

		if(
			$eUserOnline->empty() or
			ConnectionLib::isLoggedExternal() or
			LoginLinkLib::acceptUser($eUserOnline) === FALSE
		) {
			return '';
		}

		$token = bin2hex(random_bytes(16));

		self::write(self::TOKEN_ISSUED, $token, [
			'user' => $eUserOnline['id'],
			'from' => \Lime::getServerName(),
			'to' => \Lime::getHost(),
			'target' => $target,
			'ip' => getIp(),
			'agent' => self::getAgent(),
			'secret' => hash('sha256', self::getSecret($eUserOnline)),
		]);

		return $token;

	}

	/**
	 * L'arrivée sur www. Un jeton confirmé connecte la session qui porte son nonce. Un jeton
	 * d'émission ne connecte jamais : il pose le nonce et rend le chemin de la confirmation, sans
	 * écran (`CONFIRM`) ou par l'écran qui nomme le compte (`SCREEN`).
	 */
	public static function enter(User $eUserOnline, string $token): array {

		$passage = self::read(self::TOKEN_CONFIRMED, $token);

		if($passage !== []) {
			return self::logIn($token, $passage);
		}

		$passage = self::read(self::TOKEN_ISSUED, $token);

		if(
			$passage === [] or
			$passage['to'] !== \Lime::getServerName()
		) {
			return ['result' => self::REFUSED];
		}

		$eUser = UserLib::getById($passage['user']);

		if(
			$eUser->empty() or
			LoginLinkLib::acceptUser($eUser) === FALSE
		) {
			return ['result' => self::REFUSED];
		}

		$nonce = self::getNonce($token, $passage['expiresAt']);

		$isSilent = (
			$passage['ip'] === getIp() and
			hash_equals($passage['agent'], self::getAgent()) and
			($eUserOnline->empty() or $eUserOnline->is($eUser))
		);

		return [
			'result' => $isSilent ? self::CONFIRM : self::SCREEN,
			'eUser' => $eUser,
			'from' => $passage['from'],
			'nonce' => $nonce
		];

	}

	/**
	 * La confirmation sur l'hôte émetteur, qui échange le jeton d'émission contre un jeton confirmé
	 * lié au nonce. La session et le compte se comparent avant de consommer : le clic d'un tiers ne
	 * brûle pas le jeton du titulaire.
	 */
	public static function confirm(User $eUserOnline, string $token, string $nonce): array {

		$passage = self::read(self::TOKEN_ISSUED, $token);

		if(
			$passage === [] or
			$passage['from'] !== \Lime::getServerName()
		) {
			return ['result' => self::REFUSED, 'target' => '/'];
		}

		$refused = ['result' => self::REFUSED, 'target' => $passage['target']];

		if(
			preg_match('/^[0-9a-f]{32}\z/', $nonce) !== 1 or
			$eUserOnline->empty() or
			$eUserOnline['id'] !== $passage['user']
		) {
			return $refused;
		}

		// Aucun secret n'est tiré ici : un secret neuf ne prouverait rien de la session qui a émis
		$secret = self::readSecret($eUserOnline);

		if(
			$secret === '' or
			hash_equals($passage['secret'], hash('sha256', $secret)) === FALSE or
			self::consume(self::TOKEN_ISSUED, $token) === FALSE
		) {
			return $refused;
		}

		$tokenConfirmed = bin2hex(random_bytes(16));

		self::write(self::TOKEN_CONFIRMED, $tokenConfirmed, [
			'user' => $passage['user'],
			'to' => $passage['to'],
			'target' => $passage['target'],
			'nonce' => hash('sha256', $nonce),
			'issued' => $token,
		]);

		return ['result' => self::CONFIRMED, 'token' => $tokenConfirmed];

	}

	/**
	 * Le nonce ne se lit que dans la session, jamais dans l'adresse : sans lui, un jeton confirmé ne
	 * connecte personne. Tous les nonces se retirent avant la connexion, qui garde la session.
	 */
	private static function logIn(string $token, array $passage): array {

		$refused = ['result' => self::REFUSED];

		if($passage['to'] !== \Lime::getServerName()) {
			return $refused;
		}

		$nonces = self::getNonces();

		if(array_key_exists($passage['issued'], $nonces) === FALSE) {
			return $refused;
		}

		if(hash_equals($passage['nonce'], hash('sha256', $nonces[$passage['issued']]['nonce'])) === FALSE) {
			return $refused;
		}

		$eUser = UserLib::getById($passage['user']);

		if(
			$eUser->empty() or
			LoginLinkLib::acceptUser($eUser) === FALSE or
			self::consume(self::TOKEN_CONFIRMED, $token) === FALSE
		) {
			return $refused;
		}

		\session\SessionLib::delete(self::SESSION);

		if(ConnectionLib::logInUser($eUser) === FALSE) {
			return $refused;
		}

		return ['result' => self::LOGGED_IN, 'target' => $passage['target']];

	}

	/**
	 * Le nonce de ce jeton d'émission, tiré une fois : un second passage par `enter()` avec le même
	 * jeton garde le premier, que porte peut-être déjà un lien de confirmation. Il vit jusqu'à
	 * l'expiration du jeton confirmé le plus tardif qu'il puisse servir, émis au plus tard à
	 * l'expiration du jeton d'émission.
	 */
	private static function getNonce(string $token, int $expiresAt): string {

		$nonces = self::getNonces();

		if(array_key_exists($token, $nonces)) {
			return $nonces[$token]['nonce'];
		}

		$nonce = bin2hex(random_bytes(16));

		$nonces[$token] = [
			'nonce' => $nonce,
			'expiresAt' => $expiresAt + self::TIMEOUT
		];

		// Les clés sont des jetons, que l'éviction doit garder
		\session\SessionLib::set(self::SESSION, array_slice($nonces, -self::NONCES_MAX, preserve_keys: TRUE));

		return $nonce;

	}

	/** Les nonces encore valables : un nonce expiré ne sert plus aucun jeton. */
	private static function getNonces(): array {

		if(\session\SessionLib::exists(self::SESSION) === FALSE) {
			return [];
		}

		return array_filter(
			\session\SessionLib::get(self::SESSION),
			fn(array $entry) => $entry['expiresAt'] >= \Clock::timestamp()
		);

	}

	/**
	 * Le secret de la session de l'hôte, tiré pour ce compte. Un autre compte en ligne que celui
	 * pour lequel il a été tiré le remplace : un secret de A ne doit rien confirmer après que B s'est
	 * connecté dans le même navigateur, quel que soit le chemin de la connexion.
	 */
	private static function getSecret(User $eUserOnline): string {

		$secret = self::readSecret($eUserOnline);

		if($secret === '') {

			$secret = bin2hex(random_bytes(16));

			\session\SessionLib::set(self::SESSION_SECRET, [
				'user' => $eUserOnline['id'],
				'secret' => $secret
			]);

		}

		return $secret;

	}

	/**
	 * Le secret de ce compte, ou `''`. Celui d'un autre compte se retire au passage. La forme se
	 * relit parce que la comparaison qui suit n'a de sens que sur 128 bits tirés.
	 */
	private static function readSecret(User $eUserOnline): string {

		if(\session\SessionLib::exists(self::SESSION_SECRET) === FALSE) {
			return '';
		}

		$entry = \session\SessionLib::get(self::SESSION_SECRET);

		if(
			$entry['user'] !== $eUserOnline['id'] or
			preg_match('/^[0-9a-f]{32}\z/', $entry['secret']) !== 1
		) {
			\session\SessionLib::delete(self::SESSION_SECRET);
			return '';
		}

		return $entry['secret'];

	}

	private static function getAgent(): string {
		return hash('sha256', SERVER('HTTP_USER_AGENT'));
	}

	/**
	 * La seule fabrique de clé : un jeton d'une autre forme n'en forme aucune, et ne se lit, ne se
	 * consomme ni ne se supprime.
	 */
	private static function getKey(string $prefix, string $token): ?string {

		if(preg_match('/^[0-9a-f]{32}\z/', $token) !== 1) {
			return NULL;
		}

		return $prefix.$token;

	}

	private static function write(string $prefix, string $token, array $passage): void {

		$passage['expiresAt'] = \Clock::timestamp() + self::TIMEOUT;

		\Cache::redis()->set(self::getKey($prefix, $token), json_encode($passage), self::TIMEOUT);

	}

	/**
	 * Le passage de ce jeton, ou `[]`. L'échéance se relit à chaque lecture : `set()` puis `expire()`
	 * ne sont pas atomiques (`Cache.php:600-604`), et une clé posée sans durée survivrait.
	 */
	private static function read(string $prefix, string $token): array {

		$key = self::getKey($prefix, $token);

		if($key === NULL) {
			return [];
		}

		$value = \Cache::redis()->get($key);

		if($value === FALSE) {
			return [];
		}

		$passage = json_decode($value, TRUE);

		if($passage['expiresAt'] < \Clock::timestamp()) {
			return [];
		}

		return $passage;

	}

	/**
	 * Deux requêtes qui présentent le même jeton le lisent toutes les deux, mais une seule le
	 * supprime : `delete()` ne rend vrai qu'à celle-là.
	 */
	private static function consume(string $prefix, string $token): bool {

		$key = self::getKey($prefix, $token);

		return (
			$key !== NULL and
			\Cache::redis()->delete($key)
		);

	}

}
?>
