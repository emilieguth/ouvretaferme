<?php
namespace user;

/**
 * La surveillance de l'activité d'un administrateur du produit, qui le prévient par SMS d'un usage de
 * son compte qui ne lui ressemble pas.
 *
 * Deux signaux, décidés le 2026-11-30 :
 * - la session vue depuis un autre pays que celui de sa connexion (`watchSession()`) : c'est le cas
 *   du cookie de session volé, que le défi ne couvre pas. La session se ferme, les reconnexions
 *   automatiques du compte s'effacent et ses navigateurs repassent par le défi (`close()`) ;
 * - un volume de gestes sensibles sur les comptes des autres (`countGesture()`) : plus de cinq dans
 *   l'heure, prises d'identité, liens de mot de passe, changements d'e-mail et bannissements compris,
 *   et à partir de cinq dans la journée calendaire, sans les bannissements.
 *
 * Chaque signal s'écrit dans le salon Discord `security`, puis part en SMS au numéro de
 * l'administrateur, sans lien, pour ne pas apprendre à suivre un lien reçu par SMS. Un SMS coûte :
 * un par signal et par adresse sur 24 heures, trois par administrateur et par jour, dix par jour
 * pour l'installation, au-delà Discord seul. Ces plafonds vivent dans `ThrottleLib`, avec des
 * compteurs propres, pour qu'épuiser les uns ne bloque jamais l'envoi des codes du défi. Sans
 * Redis, ni les plafonds ni les compteurs de gestes ne tiennent : aucun SMS ne part, et seul le
 * changement de pays reste dit.
 *
 * La surveillance ne doit jamais casser la requête qu'elle observe : une lecture de la base des
 * pays ou un envoi qui échoue s'avale ici. La fermeture de session, elle, ne dépend d'aucun envoi.
 */
class AdminWatchLib {

	const SIGNAL_COUNTRY = 'country';
	const SIGNAL_HOUR = 'hour';
	const SIGNAL_DAY = 'day';

	const GESTURE_LOGIN_EXTERNAL = 'loginExternal';
	const GESTURE_PASSWORD = 'password';
	const GESTURE_EMAIL = 'email';
	const GESTURE_BAN = 'ban';

	// Le compteur de la journée ne retient pas les bannissements, que l'heure seule compte
	const DAY_GESTURES = [self::GESTURE_LOGIN_EXTERNAL, self::GESTURE_PASSWORD, self::GESTURE_EMAIL];

	// Plus de 5 gestes dans l'heure, à partir de 5 dans la journée
	const HOUR_LIMIT = 5;
	const DAY_LIMIT = 5;

	const SMS_SENT = 'sent';
	const SMS_CAPPED = 'capped';
	const SMS_NO_PHONE = 'noPhone';
	const SMS_DISABLED = 'disabled';
	const SMS_FAILED = 'failed';

	const SMS_LIMIT_SIGNAL = 1;
	const SMS_LIMIT_ADMIN = 3;
	const SMS_LIMIT_SITE = 10;

	const SESSION_IP = 'adminWatchIp';
	const SESSION_COUNTRY = 'adminWatchCountry';

	// Une clé datée du jour vit deux jours : elle change à minuit, la fenêtre ne sert qu'à l'effacer
	const DAY_WINDOW = 172800;

	/**
	 * Pose la référence de la session : l'adresse et le pays de la connexion.
	 */
	public static function start(): void {

		$ip = getIp();

		\session\SessionLib::set(self::SESSION_IP, $ip);

		// Appelée à chaque connexion d'un administrateur : une base des pays illisible ne doit pas la faire tomber
		try {
			$country = self::getCountryCode($ip);
		} catch(\Throwable $e) {
			trigger_error('Admin watch failed: '.$e->getMessage(), E_USER_WARNING);
			$country = NULL;
		}

		\session\SessionLib::set(self::SESSION_COUNTRY, $country);

	}

	/**
	 * Compare l'adresse de la requête à celle de la session, et rend les deux pays quand ils
	 * diffèrent, NULL sinon. Une adresse nouvelle dans le même pays, ou dans un pays que la base
	 * ne connaît pas, devient la référence : sans ça, chaque requête d'un téléphone qui change
	 * d'adresse relirait la base des pays.
	 */
	public static function watchSession(): ?array {

		try {

			$ip = getIp();

			// Une session ouverte avant la surveillance prend sa référence à sa première requête
			if(\session\SessionLib::exists(self::SESSION_IP) === FALSE) {
				self::start();
				return NULL;
			}

			if(\session\SessionLib::get(self::SESSION_IP) === $ip) {
				return NULL;
			}

			$country = self::getCountryCode($ip);
			$countryReference = \session\SessionLib::get(self::SESSION_COUNTRY);

			if(
				$country !== NULL and
				$countryReference !== NULL and
				$country !== $countryReference
			) {
				return [$countryReference, $country];
			}

			\session\SessionLib::set(self::SESSION_IP, $ip);

			if($countryReference === NULL) {
				\session\SessionLib::set(self::SESSION_COUNTRY, $country);
			}

			return NULL;

		} catch(\Throwable $e) {
			trigger_error('Admin watch failed: '.$e->getMessage(), E_USER_WARNING);
			return NULL;
		}

	}

	/**
	 * Ferme la session en cours, et tout ce qui la rouvrirait sans le défi : les reconnexions
	 * automatiques du compte de l'administrateur et la confiance donnée à ses navigateurs. Sous
	 * emprunt, `$eUserOnline` est le compte emprunté, et c'est l'administrateur qui le tient que la
	 * fermeture vise.
	 */
	public static function close(User $eUserOnline, User $eUserAdmin): void {

		ConnectionLib::logOut($eUserOnline, forgetDevice: FALSE);

		SignUpLib::deleteAutoLogIn($eUserAdmin);
		ChallengeLib::revoke($eUserAdmin);

	}

	/**
	 * Compte un geste sensible fait par un administrateur, après qu'il a réussi.
	 */
	public static function countGesture(User $eUserAdmin, string $gesture): void {

		$eUserAdmin->expects(['id']);

		try {

			if(\Cache::isDisabled()) {
				return;
			}

			$hour = ThrottleLib::increment('admin-watch-hour', (string)$eUserAdmin['id'], 3600);

			// Au franchissement seul : les gestes qui suivent dans la même fenêtre ne redisent rien
			if($hour === self::HOUR_LIMIT + 1) {
				self::alert($eUserAdmin, self::SIGNAL_HOUR);
			}

			if(in_array($gesture, self::DAY_GESTURES, TRUE)) {

				$day = ThrottleLib::increment('admin-watch-day', $eUserAdmin['id'].'-'.\Clock::date(), self::DAY_WINDOW);

				if($day === self::DAY_LIMIT) {
					self::alert($eUserAdmin, self::SIGNAL_DAY);
				}

			}

		} catch(\Throwable $e) {
			trigger_error('Admin watch failed: '.$e->getMessage(), E_USER_WARNING);
		}

	}

	/**
	 * Dit le signal dans Discord, et à l'administrateur par SMS quand les plafonds le permettent.
	 * Rend ce qu'il est advenu du SMS.
	 */
	public static function alert(User $eUserAdmin, string $signal, array $countries = []): ?string {

		try {

			$status = self::sendSms($eUserAdmin, $signal, $countries);

			\communication\TeamChannelLib::send(self::getMessage($signal, $status, $countries), [], \communication\TeamChannelLib::SECURITY);

			return $status;

		} catch(\Throwable $e) {
			trigger_error('Admin watch alert failed: '.$e->getMessage(), E_USER_WARNING);
			return NULL;
		}

	}

	private static function sendSms(User $eUserAdmin, string $signal, array $countries): string {

		if(
			SmsLib::isEnabled() === FALSE or
			\Cache::isDisabled()
		) {
			return self::SMS_DISABLED;
		}

		$phone = SmsLib::normalize(ChallengeLib::getPhone($eUserAdmin));

		if($phone === NULL) {
			return self::SMS_NO_PHONE;
		}

		$day = \Clock::date();

		$caps = [
			['admin-sms-signal', $eUserAdmin['id'].'-'.$signal.'-'.getIp(), self::SMS_LIMIT_SIGNAL, 86400],
			['admin-sms-admin', $eUserAdmin['id'].'-'.$day, self::SMS_LIMIT_ADMIN, self::DAY_WINDOW],
			['admin-sms-site', $day, self::SMS_LIMIT_SITE, self::DAY_WINDOW],
		];

		foreach($caps as [$scope, $subject, $limit]) {
			if(ThrottleLib::isExceeded($scope, $subject, $limit)) {
				return self::SMS_CAPPED;
			}
		}

		try {
			SmsLib::send($phone, AdminWatchUi::getSms($signal, $countries, \Clock::format('H:i')));
		} catch(\Throwable $e) {
			trigger_error('Admin watch SMS not sent: '.$e->getMessage(), E_USER_WARNING);
			return self::SMS_FAILED;
		}

		// Compté une fois le SMS parti : un envoi refusé ne prend rien sur les plafonds. Deux alertes
		// simultanées peuvent ainsi passer un plafond d'un SMS, ce qui ne coûte qu'un SMS de plus
		foreach($caps as [$scope, $subject, , $window]) {
			ThrottleLib::hit($scope, $subject, $window);
		}

		return self::SMS_SENT;

	}

	/**
	 * Le message est écrit pour l'équipe, dans Discord, hors de toute traduction. Ni le compte ni
	 * l'adresse ne s'y nomment, pour la raison écrite sur `LoginAttemptLib::getMessage()`.
	 */
	public static function getMessage(string $signal, string $status, array $countries = []): string {

		$url = \Lime::getUrl().'/user/admin/connection';

		$message = match($signal) {
			self::SIGNAL_COUNTRY => '🌍 Une session administrateur est passée de '.$countries[0].' à '.$countries[1].'. Elle a été fermée, et le compte repasse par le code.',
			self::SIGNAL_HOUR => '⏱️ Un compte administrateur a fait plus de '.self::HOUR_LIMIT.' gestes sensibles dans l\'heure (prises d\'identité, liens de mot de passe, changements d\'e-mail, bannissements).',
			self::SIGNAL_DAY => '📅 Un compte administrateur a fait '.self::DAY_LIMIT.' prises d\'identité, liens de mot de passe ou changements d\'e-mail aujourd\'hui.',
		};

		$sms = match($status) {
			self::SMS_SENT => 'Le SMS est parti.',
			self::SMS_CAPPED => 'Le plafond des SMS est atteint, aucun SMS n\'est parti.',
			self::SMS_NO_PHONE => 'Le compte n\'a pas de numéro qui reçoit les SMS.',
			self::SMS_DISABLED => 'Aucun SMS ne part de cette installation.',
			self::SMS_FAILED => 'L\'envoi du SMS a échoué.',
		};

		return $message.' '.$sms.' '.$url;

	}

	/**
	 * Le code ISO du pays de l'adresse, NULL quand la base des pays ne la connaît pas.
	 */
	public static function getCountryCode(string $ip): ?string {
		return new GeoliteLib()->getCountryCode($ip);
	}

	/**
	 * L'administrateur qui tient la session : sous emprunt, celui qui a emprunté le compte.
	 */
	public static function getAdmin(User $eUserOnline): User {

		if(ConnectionLib::isLoggedExternal()) {
			return new User(['id' => \session\SessionLib::get('userOld')]);
		}

		return $eUserOnline;

	}

}
?>
