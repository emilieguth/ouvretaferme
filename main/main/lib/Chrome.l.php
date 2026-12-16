<?php
namespace main;

/**
 * Le plafond des Chrome sans écran d'une instance coupée, ouverte à des visiteurs que personne ne connaît.
 *
 * Chaque rendu (un PDF, l'image d'un avatar) lance un Chrome, qui pèse plusieurs centaines de mégaoctets et un
 * cœur. Sur une instance où chacun est connecté d'office, n'importe qui en demande autant qu'il veut : sans
 * plafond, quelques dizaines de requêtes couchent le serveur. Ailleurs, rien n'est plafonné ni borné, et le
 * lanceur reçoit des durées nulles.
 *
 * Une place est une clé Redis dont la valeur porte un jeton et une échéance. L'échéance se lit dans la valeur et
 * non dans la seule expiration de la clé : `RedisCache::add()` pose la clé puis son expiration en deux commandes,
 * et un processus qui meurt entre les deux laisse une clé sans fin. Prendre et rendre une place se font sous un
 * verrou court, pour que deux processus qui trouvent la même place échue ne la prennent pas tous les deux, et le
 * jeton fait qu'un rendu qui a dépassé son échéance ne rend pas la place de celui qui l'a reprise.
 *
 * `run()` porte la seule commande qui lance un Chrome piloté, pour que la place, la durée et l'arrêt enveloppent
 * le même appel. `PdfLib::execute()` et `user\UserAvatarLib::execute()` lisent le verrou de l'instance et lui
 * délèguent, et eux seuls (`PdfEntrySentinel.t.php`).
 */
class ChromeLib {

	// Les scripts qui pilotent Chrome, depuis la racine du dépôt. `run()` n'en lance aucun autre.
	const PDF = 'main/main/nodejs/pdf.js';
	const IMAGE = 'main/main/nodejs/image.js';

	const PREFIX = 'chrome-';

	// Ce que `timeout` laisse au script au-delà de sa propre limite pour fermer Chrome et sortir, puis ce qu'il
	// attend entre le signal d'arrêt et celui qui tue, en secondes.
	const MARGIN = 10;
	const KILL = 5;

	// Le verrou qui encadre la prise et le rendu d'une place : sa durée en secondes, le nombre d'essais et
	// l'attente entre deux essais en microsecondes, qui font ensemble cette durée, et le nombre de fois où un
	// verrou resté pris au bout des essais est effacé avant de renoncer.
	const MUTEX_TIMEOUT = 2;
	const MUTEX_ATTEMPTS = 100;
	const MUTEX_POLL = 20000;
	const MUTEX_ROUNDS = 3;

	// Ce qu'une tâche planifiée attend entre deux essais, en microsecondes, et le nombre de durées de place
	// qu'elle attend avant de renoncer. L'attente et le rendu qui la suit tiennent ensemble sous le verrou d'un
	// PDF (`MainSetting::PDF_LOCK_TIMEOUT`), que la tâche tient pendant ce temps : passé lui, la même adresse
	// se rendrait une seconde fois.
	const WAIT_POLL = 500000;
	const WAIT_PLACES = 2;

	/**
	 * Lance `$script`, `self::PDF` ou `self::IMAGE`, avec `$arguments`, portés par leur nom sans les tirets. Rend
	 * son code de sortie, et ce qu'il a écrit dans `$output`.
	 *
	 * Sur une instance coupée, le script reçoit la durée qu'il s'accorde (`--timeout`) et `timeout` l'arrête s'il
	 * ne s'est pas arrêté seul. Un visiteur qui ne trouve pas de place est refusé par une alerte. Une tâche
	 * planifiée attend la sienne : un refus laisserait son document dans l'état « en cours ». Ailleurs, les deux
	 * durées valent 0, qui ne borne rien, ni dans le script ni dans `timeout`.
	 */
	public static function run(string $script, array $arguments, ?array &$output = NULL): int {

		if(in_array($script, [self::PDF, self::IMAGE], TRUE) === FALSE) {
			throw new \Exception('Unknown Chrome script '.$script);
		}

		$output = [];

		$launch = function(int $timeout, int $limit) use($script, $arguments, &$output): int {

			$arguments['timeout'] = $timeout;

			$args = '';

			foreach($arguments as $name => $value) {
				$args .= ' '.escapeshellarg('--'.$name.'='.$value);
			}

			exec('timeout --kill-after='.self::KILL.' '.(int)$limit.' node '.escapeshellarg(LIME_DIRECTORY.'/'.$script).$args.' 2>&1', $output, $code);

			return $code;

		};

		if(MainSetting::isCutOff() === FALSE) {
			return $launch(0, 0);
		}

		if(\Route::getRequestedWith() === 'cli') {
			return self::runWaiting($launch, MainSetting::CHROME_MAX, MainSetting::CHROME_TIMEOUT);
		} else {
			return self::runVisitor($launch, MainSetting::CHROME_MAX, MainSetting::CHROME_TIMEOUT);
		}

	}

	/**
	 * Le rendu demandé par un visiteur : `$launch` reçoit les deux durées et rend le code de sortie. Son adresse se
	 * juge avant la place : un seul rendu à la fois par adresse, puis son quota de l'heure, qu'un refus faute de
	 * place n'entame pas. Sans Redis, rien ne se compte, donc rien ne se lance.
	 */
	public static function runVisitor(\Closure $launch, int $max, int $timeout): int {

		if(\Cache::isDisabled()) {
			throw new \FailAction('main\Pdf::busy');
		}

		$duration = self::getDuration($timeout);

		$placeIp = self::take([self::PREFIX.'ip-'.getIp()], $duration);

		if($placeIp === NULL) {
			throw new \FailAction('main\Pdf::busy');
		}

		try {

			if(\user\ThrottleLib::acceptChrome() === FALSE) {
				throw new \FailAction('main\Pdf::quota');
			}

			$place = self::take(self::getPlaces($max), $duration);

			if($place === NULL) {
				throw new \FailAction('main\Pdf::busy');
			}

			try {

				\user\ThrottleLib::hitChrome();

				return $launch($timeout, $timeout + self::MARGIN);

			} finally {
				self::release($place);
			}

		} finally {
			self::release($placeIp);
		}

	}

	/**
	 * Le rendu d'une tâche planifiée, qui attend sa place. Chaque place se libère au plus tard à son échéance,
	 * l'attente est donc bornée, et une tâche qui n'en trouve aucune au bout de `WAIT_PLACES` durées échoue.
	 */
	public static function runWaiting(\Closure $launch, int $max, int $timeout): int {

		if(\Cache::isDisabled()) {
			throw new \Exception('The instance is cut off and the cache is disabled, Chrome is not launched');
		}

		$duration = self::getDuration($timeout);
		$attempts = (int)ceil(self::WAIT_PLACES * $duration * 1000000 / self::WAIT_POLL);

		for($attempt = 0; $attempt < $attempts; $attempt++) {

			$place = self::take(self::getPlaces($max), $duration);

			if($place !== NULL) {

				try {
					return $launch($timeout, $timeout + self::MARGIN);
				} finally {
					self::release($place);
				}

			}

			usleep(self::WAIT_POLL);

		}

		throw new \Exception('No Chrome place after '.(self::WAIT_PLACES * $duration).' seconds');

	}

	/**
	 * Le nombre de places tenues à l'instant, pour une mesure ou un test.
	 */
	public static function countTaken(int $max): int {

		$now = \Clock::timestamp();
		$taken = 0;

		foreach(self::getPlaces($max) as $key) {

			if(self::isTaken(\Cache::redis()->get($key), $now)) {
				$taken++;
			}

		}

		return $taken;

	}

	/**
	 * Oublie les places et celle d'une adresse, pour un test qui part d'un état vide.
	 */
	public static function clear(int $max, string $ip): void {

		foreach(self::getPlaces($max) as $key) {
			\Cache::redis()->delete($key);
		}

		\Cache::redis()->delete(self::PREFIX.'ip-'.$ip);
		\Cache::redis()->delete(self::PREFIX.'mutex');

	}

	/**
	 * Prend la première clé libre ou échue parmi `$keys` pour `$duration` secondes, et rend la clé et son jeton,
	 * NULL si toutes sont tenues.
	 */
	public static function take(array $keys, int $duration): ?array {

		return self::runExclusive(function() use($keys, $duration) {

			$now = \Clock::timestamp();

			foreach($keys as $key) {

				if(self::isTaken(\Cache::redis()->get($key), $now)) {
					continue;
				}

				$token = bin2hex(random_bytes(8));

				\Cache::redis()->set($key, $token.':'.($now + $duration), $duration);

				return [$key, $token];

			}

			return NULL;

		});

	}

	/**
	 * Rend une place, si elle porte encore le jeton de celui qui la rend.
	 */
	public static function release(array $place): void {

		[$key, $token] = $place;

		self::runExclusive(function() use($key, $token) {

			$value = \Cache::redis()->get($key);

			if(is_string($value) and str_starts_with($value, $token.':')) {
				\Cache::redis()->delete($key);
			}

		});

	}

	public static function getPlaces(int $max): array {

		$keys = [];

		for($position = 1; $position <= $max; $position++) {
			$keys[] = self::PREFIX.'place-'.$position;
		}

		return $keys;

	}

	/**
	 * Ce que dure une place : le temps que `timeout` laisse à la commande, celui qu'il met à la tuer, et autant de
	 * marge pour que la place ne se reprenne pas sous un Chrome encore vivant.
	 */
	private static function getDuration(int $timeout): int {
		return $timeout + self::MARGIN + self::KILL * 2;
	}

	private static function isTaken(mixed $value, int $now): bool {

		if(is_string($value) === FALSE or str_contains($value, ':') === FALSE) {
			return FALSE;
		}

		return ((int)substr($value, strrpos($value, ':') + 1) > $now);

	}

	/**
	 * Joue `$callback` seul. Un verrou que personne ne rend au bout des essais est celui d'un processus mort avant
	 * de l'avoir rendu : il s'efface, et l'attente reprend, pour que deux processus qui l'effacent au même instant
	 * se départagent encore par lui. Rien ne se joue sans le verrou.
	 */
	private static function runExclusive(\Closure $callback): mixed {

		$mutex = self::PREFIX.'mutex';

		for($round = 0; $round < self::MUTEX_ROUNDS; $round++) {

			for($attempt = 0; $attempt < self::MUTEX_ATTEMPTS; $attempt++) {

				if(\Cache::redis()->add($mutex, 1, self::MUTEX_TIMEOUT)) {

					try {
						return $callback();
					} finally {
						\Cache::redis()->delete($mutex);
					}

				}

				usleep(self::MUTEX_POLL);

			}

			\Cache::redis()->delete($mutex);

		}

		throw new \Exception('The Chrome mutex is still held after '.(self::MUTEX_ROUNDS * self::MUTEX_ATTEMPTS * self::MUTEX_POLL / 1000000).' seconds');

	}

}
?>
