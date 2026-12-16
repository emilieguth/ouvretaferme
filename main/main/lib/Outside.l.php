<?php
namespace main;

/**
 * Après une connexion ou une inscription, la personne reste sur le site jusqu'à la première page affichée : la session
 * garde l'instant de la connexion (`open()`, `close()`). La page de connexion le pose aussi pour qui est déjà connecté, la
 * suite étant la même. Toute page qui renvoie vers une adresse saisie par un utilisateur appelle d'abord `check()`, qui
 * nomme cet autre site et laisse la personne y aller.
 */
class OutsideLib {

	/** L'instant de la connexion, en session. */
	const SESSION = 'outsideOpenedAt';

	/** En secondes, pour une connexion qu'aucune page affichée ne suit, ou une page au document propre (site, caisse). */
	const TIMEOUT = 60;

	public static function open(): void {
		\session\SessionLib::set(self::SESSION, \Clock::timestamp());
	}

	public static function isOpen(): bool {

		return (
			\session\SessionLib::isInitialized() and
			\session\SessionLib::exists(self::SESSION) and
			\Clock::timestamp() - \session\SessionLib::get(self::SESSION) <= self::TIMEOUT
		);

	}

	/**
	 * Une page s'affiche : la personne est arrivée, et ce qu'elle ouvre ensuite est son geste. Une image ou un cadre dont
	 * l'adresse est une page du site n'est pas une arrivée. Certaines pages s'affichent sans session.
	 */
	public static function close(): void {

		if(
			\session\SessionLib::isInitialized() and
			\session\SessionLib::exists(self::SESSION) and
			SERVER('HTTP_SEC_FETCH_DEST', 'string', 'document') === 'document'
		) {
			\session\SessionLib::delete(self::SESSION);
		}

	}

	/**
	 * Une adresse du site, sous un hôte qui lit la session de la requête : un hôte déclaré par `\Lime::setSessionHosts()`
	 * a la sienne, que www et ses sous-domaines ne lisent pas, ni lui la leur.
	 */
	public static function isInside(string $url): bool {

		if(\Lime::isSameSite($url) === FALSE) {
			return FALSE;
		}

		if(str_starts_with($url, '/')) {
			return TRUE;
		}

		$host = strtolower((string)parse_url($url, PHP_URL_HOST));

		// Une adresse que `parse_url()` ne lit pas
		if($host === '') {
			return FALSE;
		}

		$hostRequest = \Lime::getServerName();

		if(\Lime::isSessionHost($hostRequest)) {
			return ($host === $hostRequest);
		} else {
			return (\Lime::isSessionHost($host) === FALSE);
		}

	}

	/**
	 * Le retour demandé à la connexion s'il reste sous la même session, `$default` sinon.
	 */
	public static function getReturn(?string $url, string $default = '/'): string {

		if($url === NULL or $url === '' or self::isInside($url) === FALSE) {
			return $default;
		}

		return $url;

	}

	/**
	 * À appeler avant de renvoyer vers une adresse saisie par un utilisateur, ou d'un hôte du site à un autre.
	 *
	 * @throws \ViewAction L'écran qui nomme le site, si la personne vient de se connecter et que l'adresse sort
	 */
	public static function check(\stdClass $data, string $url): void {

		if(self::isOpen() and self::isInside($url) === FALSE) {
			$data->outsideUrl = $url;
			throw new \ViewAction($data, 'main/outside');
		}

	}

}
?>
