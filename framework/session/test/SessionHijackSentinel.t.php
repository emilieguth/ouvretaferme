<?php
namespace session;

/**
 * Une session authentifiée ne se laisse ni fixer, ni lire depuis le navigateur.
 *
 * Trois inventaires, qui ferment les trois portes mesurées le 22/09/2026 sur la dev :
 *
 * - `session.use_strict_mode` est à `Off` et `SessionLib::read()` crée la ligne manquante, donc PHP
 *   adopte un identifiant venu du client (`curl -b 'sessiondev=aaaa…'` a bien créé la ligne
 *   `aaaa…`). Un tiers pose donc l'identifiant de son choix chez sa victime avant qu'elle se
 *   connecte, et repart avec la session authentifiée. La parade est de changer d'identifiant à
 *   chaque changement de privilège, d'où l'inventaire des `SessionLib::regenerate()`, qui **ne peut
 *   pas descendre** : en retirer un fait échouer ce test.
 * - un cookie sans `HttpOnly` se lit en JavaScript, et sans `Secure` il voyage en clair. Les deux
 *   manquaient sur `sessiondev`, lisible dans `document.cookie`.
 * - l'identité ne se pose en session que là où on l'a regardée : ailleurs, elle élèverait le
 *   privilège sans que rien ne régénère l'identifiant.
 *
 * Aucun de ces contrats ne se rappelle sur le chemin de qui écrira la prochaine authentification :
 * il travaillera dans son paquet, sans raison de lire `Session.l.php`. D'où cette sentinelle.
 *
 * Lancement : dev/test package=session file=SessionHijackSentinel
 */
class SessionHijackSentinelTest extends \Test {

	/**
	 * Où l'identité se pose en session, par fichier depuis la racine du dépôt.
	 *
	 * - `base/user/lib/Connection.l.php` : `doLogIn()`, la seule porte d'authentification, qui
	 *   régénère l'identifiant juste avant.
	 * - `base/user/lib/SignUp.l.php` : réécriture du **même** identifiant après un changement
	 *   d'adresse, sous la garde `$eUserOnline['id'] === $eUser['id']`. Le privilège ne monte pas,
	 *   il n'y a donc rien à régénérer.
	 * - `commercialisation/quotation/test/Response.t.php` : décor de test, hors requête HTTP.
	 * - `framework/session/test/SessionHost.t.php` : décor de test, hors requête HTTP.
	 *
	 * @var array<string, int>
	 */
	const IDENTITY_SET = [
		'base/user/lib/Connection.l.php' => 1,
		'base/user/lib/SignUp.l.php' => 1,
		'commercialisation/quotation/test/Response.t.php' => 1,
		'framework/session/test/SessionHost.t.php' => 1,
	];

	/**
	 * Où l'identifiant de session se régénère : les deux bornes du privilège, dans `ConnectionLib`.
	 *
	 * `doLogIn()` le change avant de poser l'identité, pour qu'un identifiant choisi par un tiers ne
	 * devienne jamais une session authentifiée. `logOut()` le change après avoir vidé le contenu,
	 * parce que vider ne suffit pas : l'identifiant qui vient de servir resterait valable jusqu'à
	 * `SessionLib::LIFETIME`, et se déconnecter ne reprendrait rien à qui l'a volé.
	 *
	 * @var array<string, int>
	 */
	const REGENERATED = [
		'base/user/lib/Connection.l.php' => 2,
	];

	/**
	 * Les attributs qu'un cookie d'authentification porte tous, et que le scanner cherche par leur
	 * nom de clé. `secure` se lit sur l'URL configurée du site (`Lime::getProtocol()`) et non par
	 * constante, le même code servant le développement en clair et la production en HTTPS : ce qui
	 * se contrôle ici est que la clé soit posée, pas la valeur qu'elle prend.
	 */
	const COOKIE_ATTRIBUTES = ['httponly', 'samesite', 'secure'];

	/**
	 * Les fonctions qui posent un cookie, et dont la forme positionnelle ne sait pas porter les
	 * trois attributs.
	 */
	const COOKIE_FUNCTIONS = ['setcookie', 'setrawcookie', 'session_set_cookie_params'];

	/**
	 * Les occurrences relevées, par règle, sous la forme `chemin:ligne`.
	 * @var array<string, string[]>
	 */
	private array $found = [];

	/**
	 * Une seule tokenisation du dépôt pour les trois règles : trois parcours coûteraient trois fois
	 * la lecture de tous les fichiers PHP.
	 */
	public function init() {

		foreach(\dev\SentinelLib::getFiles('.php') as $relative => $path) {

			// Les fixtures de cette sentinelle portent volontairement la forme fautive
			if(fnmatch('*Sentinel*.t.php', basename($relative))) {
				continue;
			}

			$tokens = \dev\SentinelLib::getTokens(file_get_contents($path));

			$this->addFound('identity', $relative, $this->scanIdentity($tokens));
			$this->addFound('regenerate', $relative, $this->scanRegenerate($tokens));
			$this->addFound('cookie', $relative, $this->scanCookie($tokens));

		}

	}

	/**
	 * @param int[] $lines
	 */
	private function addFound(string $rule, string $relative, array $lines): void {

		foreach($lines as $line) {
			$this->found[$rule][] = $relative.':'.$line;
		}

	}

	/**
	 * Les lignes où `set('user', …)` est appelé en statique.
	 *
	 * @return int[]
	 */
	private function scanIdentity(array $tokens): array {

		$lines = [];

		foreach($tokens as $position => $token) {

			if($token[0] !== T_CONSTANT_ENCAPSED_STRING or substr($token[1], 1, -1) !== 'user') {
				continue;
			}

			if(
				($tokens[$position - 1][0] ?? NULL) === '(' and
				($tokens[$position - 2][1] ?? NULL) === 'set' and
				($tokens[$position - 3][0] ?? NULL) === T_DOUBLE_COLON and
				self::isSessionLib($tokens[$position - 4] ?? NULL)
			) {
				$lines[] = $tokens[$position - 2][2];
			}

		}

		return $lines;

	}

	/**
	 * Les lignes où `regenerate()` est appelé en statique. La déclaration de la méthode n'est pas
	 * précédée de `::`, elle ne compte donc pas.
	 *
	 * @return int[]
	 */
	private function scanRegenerate(array $tokens): array {

		$lines = [];

		foreach($tokens as $position => $token) {

			if(
				$token[0] === T_STRING and $token[1] === 'regenerate' and
				($tokens[$position - 1][0] ?? NULL) === T_DOUBLE_COLON and
				self::isSessionLib($tokens[$position - 2] ?? NULL)
			) {
				$lines[] = $token[2];
			}

		}

		return $lines;

	}

	/**
	 * Le jeton qui porte le nom de classe devant un `::`, quand cette classe est `SessionLib`.
	 *
	 * Le nom arrive entier, avec son espace de noms s'il en porte un (`\session\SessionLib`) : PHP
	 * ne le découpe plus en jetons séparés depuis la version 8. D'autres modules ont leur propre
	 * `regenerate()`, et `selling\InvoiceLib::regenerate()` refait un PDF.
	 */
	private static function isSessionLib(?array $token): bool {

		if($token === NULL) {
			return FALSE;
		}

		return str_ends_with($token[1], 'SessionLib');

	}

	/**
	 * Les lignes où un cookie se pose sans l'un de ses trois attributs.
	 *
	 * @return int[]
	 */
	private function scanCookie(array $tokens): array {

		$lines = [];
		$count = count($tokens);

		foreach($tokens as $position => $token) {

			if(
				$token[0] !== T_STRING or
				in_array($token[1], self::COOKIE_FUNCTIONS, TRUE) === FALSE or
				($tokens[$position + 1][0] ?? NULL) !== '('
			) {
				continue;
			}

			$closing = \dev\SentinelLib::getClosing($tokens, $position + 1);
			$keys = [];

			for($i = $position + 2; $i < $closing and $i < $count; $i++) {

				if($tokens[$i][0] === T_CONSTANT_ENCAPSED_STRING) {
					$keys[] = strtolower(substr($tokens[$i][1], 1, -1));
				}

			}

			if(array_diff(self::COOKIE_ATTRIBUTES, $keys) !== []) {
				$lines[] = $token[2];
			}

		}

		return $lines;

	}

	/** Les trois scanners trouvent la forme fautive et laissent passer ses voisines. */
	public function testScannersFind(): void {

		$tokens = \dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			\session\SessionLib::set('user', $eUser['id']);
			\session\SessionLib::set('userOld', $eUser['id']);
			CacheLib::set('user', $eUser['id']);
			$user = 'user';
			SessionLib::regenerate();
			\selling\InvoiceLib::regenerate($eInvoice);
			$this->regenerate();
			setcookie('autologin', $key, ['secure' => TRUE, 'httponly' => TRUE, 'samesite' => 'Lax']);
			setcookie('autologin', $key, ['httponly' => TRUE]);
			setcookie('autologin', $key, '/');
			PHP);

		$this->assertEquals([2], $this->scanIdentity($tokens), 'seule l\'écriture de « user » en session est trouvée');
		$this->assertEquals([6], $this->scanRegenerate($tokens), 'seul l\'appel à SessionLib est trouvé');
		$this->assertEquals([10, 11], $this->scanCookie($tokens), 'seuls les cookies incomplets sont trouvés');

	}

	public function testIdentityIsSetWhereDeclared(): void {

		$this->assertInventory(
			'identity',
			self::IDENTITY_SET,
			'identité posée en session hors des emplacements déclarés, qui n\'y régénèrent pas l\'identifiant'
		);

	}

	public function testPrivilegeChangeRegeneratesTheId(): void {

		$this->assertInventory(
			'regenerate',
			self::REGENERATED,
			'SessionLib::regenerate() appelé hors des emplacements déclarés',
			'régénération disparue, le changement de privilège ne change plus l\'identifiant de session'
		);

	}

	public function testCookiesCarryTheirAttributes(): void {

		$this->assertInventory(
			'cookie',
			[],
			'cookie posé sans '.implode(', ', self::COOKIE_ATTRIBUTES)
		);

	}

	/**
	 * @param array<string, int> $declared
	 */
	private function assertInventory(string $rule, array $declared, string $message, ?string $stale = NULL): void {

		$result = \dev\SentinelLib::compare($this->found[$rule] ?? [], $declared);

		$this->assertEquals([], $result['new'], $message.' : '.implode(' · ', $result['new']));
		$this->assertEquals([], $result['stale'], ($stale ?? 'déclaration périmée pour « '.$message.' »').' : '.implode(' · ', $result['stale']));

	}

}
?>
