<?php
namespace user;

/**
 * Les sessions ouvertes d'un compte et ses appareils qui se reconnectent seuls, lus et fermés par son titulaire
 * (Mon compte, « Mes sessions ») ou par un administrateur (page des connexions de l'utilisateur).
 *
 * Une session se désigne par l'empreinte de son identifiant (`handle`), jamais par l'identifiant lui-même : la page
 * qui le montrerait donnerait l'équivalent du cookie de chaque session du compte. La session d'une prise d'identité
 * (`userOld` posé) sert le compte emprunté mais appartient à l'administrateur : elle n'est ni lue ni fermée ici.
 *
 * Fermer une session ne retire pas la reconnexion automatique du navigateur qui la tient, qui en rouvre une à sa
 * requête suivante : seul l'oubli de l'appareil l'en empêche.
 */
class UserSessionLib {

	/**
	 * Les sessions vivantes du compte, la plus récemment active en tête, chacune avec la trace de la connexion qui
	 * l'a ouverte (`eLog`), le pays de son adresse (`eCountry`), sa poignée (`handle`) et `current` pour celle de
	 * cette requête. `session` n'a pas d'index sur `user` : la purge de `session/cron/sessionClean` n'y laisse que
	 * les sessions actives depuis 3 h 15, et `SessionLib::killByUser()` la lit de même.
	 */
	public static function getSessions(User $eUser): \Collection {

		$cSession = self::getSessionsQuery($eUser)
			->select([
				'sid', 'updatedAt',
				// `updatedAt` n'avance qu'une fois par `REGENERATION` : en deçà, la session sert en ce moment
				'active' => new \Sql('updatedAt >= NOW() - INTERVAL '.\session\SessionLib::REGENERATION.' SECOND', 'bool')
			])
			->sort(['updatedAt' => SORT_DESC])
			->getCollection();

		if($cSession->empty()) {
			return $cSession;
		}

		// L'identifiant ne change qu'avec le niveau de privilège (`ConnectionLib::doLogIn()`, `logOut()`) : la trace
		// de la connexion porte celui de la session pour toute sa durée
		$cLog = Log::model()
			->select(['sid', 'action', 'ip', 'device', 'deviceVersion', 'createdAt'])
			->whereUser($eUser)
			->whereSid('IN', $cSession->getColumn('sid'))
			->whereAction('IN', [Log::LOGIN, Log::LOGIN_AUTO])
			->getCollection(index: 'sid');

		$cCountry = self::getCountries($cLog->getColumn('ip'));

		foreach($cSession as $eSession) {

			// Toute connexion écrit sa trace avec le sid (`doLogIn()`) : seule une session posée hors de cette voie n'en a pas
			$eLog = $cLog[$eSession['sid']] ?? new Log();

			$eSession['eLog'] = $eLog;
			$eSession['eCountry'] = $eLog->empty() ? new Country() : $cCountry[$eLog['ip']];
			$eSession['handle'] = self::getHandle($eSession['sid']);
			$eSession['current'] = ($eSession['sid'] === session_id());

		}

		return $cSession;

	}

	/**
	 * Les reconnexions automatiques vivantes du compte, la plus récemment utilisée en tête, avec le pays de leur
	 * adresse d'origine et `current` pour celle du cookie de ce navigateur, retrouvée par sa clé.
	 */
	public static function getDevices(User $eUser): \Collection {

		$cUserAuto = self::getDevicesQuery($eUser)
			->select(['id', 'createdAt', 'ip', 'device', 'usedAt'])
			->sort(['usedAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection();

		$cCountry = self::getCountries($cUserAuto->getColumn('ip'));
		$eUserAutoCurrent = self::getCurrentDevice($eUser);

		foreach($cUserAuto as $eUserAuto) {
			$eUserAuto['eCountry'] = ($eUserAuto['ip'] === NULL) ? new Country() : $cCountry[$eUserAuto['ip']];
			$eUserAuto['current'] = $eUserAuto->is($eUserAutoCurrent);
		}

		return $cUserAuto;

	}

	/**
	 * Ferme la session du compte que désigne `$handle`. La session de cette requête ne se ferme pas ici : on la
	 * quitte par la déconnexion.
	 */
	public static function closeSession(User $eUser, string $handle): bool {

		$sid = NULL;

		foreach(self::getSessionsQuery($eUser)->getColumn('sid') as $sidOpen) {

			if(hash_equals(self::getHandle($sidOpen), $handle)) {
				$sid = $sidOpen;
				break;
			}

		}

		if($sid === NULL) {
			return User::fail('session.notFound');
		}

		if($sid === session_id()) {
			return User::fail('session.current');
		}

		return \session\SessionLib::kill($sid);

	}

	/**
	 * Retire la reconnexion automatique `$id` du compte. Celle de ce navigateur ne se retire pas ici : on la quitte
	 * par la déconnexion, qui efface aussi le cookie.
	 */
	public static function forgetDevice(User $eUser, int $id): bool {

		$eUserAuto = self::getDevicesQuery($eUser)
			->select('id')
			->whereId($id)
			->get();

		if($eUserAuto->empty()) {
			return User::fail('session.notFound');
		}

		if($eUserAuto->is(self::getCurrentDevice($eUser))) {
			return User::fail('session.current');
		}

		SignUpLib::deleteAutoLogIn($eUser, $eUserAuto);

		return TRUE;

	}

	/**
	 * Ferme toutes les sessions du compte sauf celle de cette requête, et retire toutes ses reconnexions automatiques
	 * sauf celle du cookie de ce navigateur. `killByUser()` ferme aussi la session où le compte en emprunte un autre.
	 */
	public static function closeElsewhere(User $eUser): void {

		\session\SessionLib::killByUser($eUser, session_id());

		SignUpLib::deleteAutoLogIn($eUser, eUserAutoKept: self::getCurrentDevice($eUser));

	}

	/**
	 * Ferme toutes les sessions du compte et retire toutes ses reconnexions automatiques, depuis l'administration.
	 * La session de l'administrateur qui le fait reste ouverte, même quand il vise son propre compte.
	 */
	public static function closeAll(User $eUser): void {

		\session\SessionLib::killByUser($eUser, session_id());
		SignUpLib::deleteAutoLogIn($eUser);

	}

	/**
	 * Sous une prise d'identité, l'écran du compte n'est pas à celui qui le regarde : les sessions et les
	 * appareils du titulaire se lisent et se ferment depuis la page de ses connexions, dans l'administration.
	 */
	public static function checkHolder(): void {

		if(ConnectionLib::isLoggedExternal()) {
			throw new \NotExpectedAction('Sessions of a borrowed account');
		}

	}

	public static function getHandle(string $sid): string {
		return ChallengeLib::hashToken($sid);
	}

	private static function getSessionsQuery(User $eUser): \session\SessionModel {

		return \session\Session::model()
			->whereUser($eUser)
			->whereUserOld(NULL)
			->where('updatedAt >= NOW() - INTERVAL '.\session\SessionLib::LIFETIME.' SECOND')
			// `session` est découpée par sid : sans `union()`, le modèle demanderait le sid pour choisir sa table
			->union();

	}

	private static function getDevicesQuery(User $eUser): UserAutoModel {

		return UserAuto::model()
			->whereUser($eUser)
			->whereStatus(UserAuto::ACTIVE)
			// La purge ne passe qu'une fois par jour : la date d'expiration fait foi ici
			->where('expiresAt > NOW()');

	}

	/**
	 * La reconnexion automatique de ce navigateur, si elle appartient au compte : l'identifiant du cookie ne compte
	 * qu'avec sa clé, sinon quiconque tient une session du compte écrirait l'id de son propre appareil pour le garder.
	 */
	private static function getCurrentDevice(User $eUser): UserAuto {

		$eUserAuto = ConnectionLib::getAutoLoginFromCookie();

		if(
			$eUserAuto->empty() or
			$eUserAuto['user']->is($eUser) === FALSE
		) {
			return new UserAuto();
		}

		return $eUserAuto;

	}

	/**
	 * Le pays de chaque adresse, indexé par adresse. La base de GeoLite se lit une fois par adresse distincte, les
	 * noms des pays en une requête.
	 */
	private static function getCountries(array $ips): array {

		$geolite = new GeoliteLib();

		$countries = [];

		foreach(array_unique(array_filter($ips)) as $ip) {
			$countries[$ip] = $geolite->getCountry($ip);
		}

		$countryIds = array_filter(array_map(fn(Country $eCountry) => $eCountry->empty() ? NULL : $eCountry['id'], $countries));

		if($countryIds === []) {
			return $countries;
		}

		$cCountry = Country::model()
			->select(['id', 'name'])
			->whereId('IN', $countryIds)
			->getCollection(index: 'id');

		return array_map(fn(Country $eCountry) => $eCountry->empty() ? $eCountry : ($cCountry[$eCountry['id']] ?? new Country()), $countries);

	}

}
?>
