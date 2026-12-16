<?php
namespace main;

/**
 * Une référence qu'une adresse publique porte se lit par `CryptLib::verify()`, jamais par
 * `CryptLib::decrypt()` seul.
 *
 * `CryptLib::encrypt()` est un AES-CBC sans authentification : l'IV voyage en clair devant le chiffré,
 * donc qui connaît le clair d'une référence réécrit celui d'une autre sans connaître le secret
 * (`main\CryptSignatureTest`). Une référence chiffrée déchiffre toujours en quelque chose, et ce
 * quelque chose désigne une autre ligne. Seule une signature dit que la valeur vient du serveur.
 *
 * Trois règles, sur chaque appel de `CryptLib::decrypt()` hors des tests, rattaché à la fonction qui
 * le porte (son nom, la route d'une page, ou `fn` pour une fonction fléchée) :
 * - un appel que rien ne précède dans sa fonction est déclaré dans `UNVERIFIED`, avec ce qu'il lit et
 *   pourquoi personne ne peut lui donner la valeur. Ce qu'on y range de droit : un secret chiffré au
 *   repos, que seul le serveur écrit en base. Une référence lue dans une adresse ou un formulaire n'y
 *   entre pas : elle se signe par `CryptLib::sign()` ;
 * - un appel précédé de `CryptLib::verify()` dans sa fonction est un repli de transition, et son
 *   fichier est déclaré à `LegacyTokenSentinelTest::FALLBACKS`, qui tient sa date de fin ;
 * - `openssl_decrypt()` ne s'appelle que dans `CryptLib`, sans quoi les deux règles ne voient rien.
 *
 * Ce qu'elle ne voit pas, et qui reste à la passe `/security` : une référence déchiffrée par une
 * autre bibliothèque, un identifiant lu en clair dans une adresse publique sans aucune signature, et
 * un `verify()` placé dans la fonction mais sur une autre valeur que celle qu'on déchiffre.
 *
 * Lancement : dev/test package=main file=SignedReferenceSentinel
 */
class SignedReferenceSentinelTest extends \dev\SentinelTest {

	const RULE_UNVERIFIED = 'unverified';

	const UNVERIFIED = [
		'base/mail/page/contact.p.php:get /optIn/{structure}/{checksum}' => 'L\'adresse du destinataire chiffrée dans le lien de désabonnement d\'un e-mail. Dette sans accès de plus : réécrite, elle désigne une adresse que celui qui la réécrit a dû choisir, et le formulaire générique de la même page accepte déjà une adresse tapée. À signer par CryptLib::sign(), avec un repli de transition déclaré à LegacyTokenSentinelTest, quand le lien générique cessera d\'accepter une adresse en clair.',
		'base/mail/page/contact.p.php:post doUpdateOptInByEmail' => 'La même adresse, renvoyée par le formulaire de la page ci-dessus. Dette, retirée avec elle.',
		'connector/stripe/module/Stripe.m.php:decode' => 'Les clés Stripe d\'une structure, chiffrées au repos dans payment.yml : seul le serveur les écrit en base.',
		'connector/sumup/module/Sumup.m.php:decode' => 'Les clés SumUp d\'une structure, chiffrées au repos dans payment.yml : seul le serveur les écrit en base.',
		'main/Lime.s.php:fn' => 'Le secret d\'un webhook de l\'API, chiffré au repos par ApiSetting::setWebhookEncrypter() : seul le serveur l\'écrit en base.',
	];

	private array $fallbacks = [];

	private array $openssl = [];

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(str_ends_with($file, '.t.php')) {
				continue;
			}

			$code = file_get_contents($path);

			if(str_contains($code, 'openssl_decrypt') and $file !== 'main/main/lib/Crypt.l.php') {
				foreach(\dev\SentinelLib::getTokens($code) as [$type, $text, $line]) {
					if($type === T_STRING and $text === 'openssl_decrypt') {
						$this->openssl[] = $file.':'.$line;
					}
				}
			}

			if(str_contains($code, 'decrypt') === FALSE) {
				continue;
			}

			foreach(self::findDecrypts($code) as [$key, $line, $verified]) {

				if($verified) {
					$this->fallbacks[$file] = $line;
				} else {
					$this->addFoundKey(self::RULE_UNVERIFIED, $file, $key, $line);
				}

			}

		}

	}

	public function testDecryptIsVerified(): void {
		$this->assertDeclared(self::RULE_UNVERIFIED, self::UNVERIFIED, 'CryptLib::decrypt() sans CryptLib::verify() avant lui dans sa fonction : une référence publique se signe par CryptLib::sign() et se lit par CryptLib::verify() ; seul un secret chiffré au repos se déclare dans UNVERIFIED');
	}

	public function testFallbackHasDeadline(): void {

		$undeclared = [];

		foreach($this->fallbacks as $file => $line) {
			if(isset(LegacyTokenSentinelTest::FALLBACKS[$file]) === FALSE) {
				$undeclared[] = $file.':'.$line;
			}
		}

		$this->assertEquals([], $undeclared, 'repli CryptLib::decrypt() après CryptLib::verify() sans date de fin : déclarer son fichier et son geste de retrait à FALLBACKS de main/main/test/LegacyTokenSentinel.t.php, avec le commentaire TRANSITION sur le repli');

	}

	public function testOpensslOnlyInCrypt(): void {
		$this->assertEquals([], $this->openssl, 'openssl_decrypt() hors de CryptLib, que cette sentinelle ne lit pas : passer par CryptLib::verify() pour une référence, CryptLib::decrypt() pour un secret au repos');
	}

	public function testDetector(): void {

		$code = <<<'PHP'
<?php
class A {
	public static function signed(string $r) {
		$data = \main\CryptLib::verify($r, 'payment');
		return \main\CryptLib::decrypt($r, 'payment');
	}
	public static function plain(string $r) {
		// CryptLib::verify() dans un commentaire ne compte pas
		return CryptLib::decrypt($r, 'user');
	}
	public static function after(string $r) {
		$x = \main\CryptLib::decrypt($r, 'user');
		\main\CryptLib::verify($r, 'user');
	}
	public static function nested(string $r) {
		\main\CryptLib::verify($r, 'user');
		$f = function() use($r) {
			return \main\CryptLib::decrypt($r, 'user');
		};
	}
	public static function other() {
		return \main\CryptLib::encrypt('1', 'user').OtherLib::decrypt('x');
	}
}
new Page()
	->get('/p/{id}', function($data) {
		$data->email = \main\CryptLib::decrypt(GET('input'), 'mail');
	});
Setting::set(fn(#[\SensitiveParameter] string $s): ?string => \main\CryptLib::decrypt($s, 'webhook'));
PHP;

		$found = array_map(fn(array $decrypt) => $decrypt[0].($decrypt[2] ? ' (vérifié)' : ''), self::findDecrypts($code));

		$this->assertEquals([
			'signed (vérifié)',
			'plain',
			'after',
			'closure',
			'get /p/{id}',
			'fn',
		], $found, 'le détecteur rattache chaque decrypt à sa fonction, et ne le dit vérifié que précédé d\'un verify dans la même fonction');

	}

	/**
	 * Les appels de `CryptLib::decrypt()`, chacun avec la clé de sa fonction, sa ligne, et s'il suit un
	 * `CryptLib::verify()` de la même fonction.
	 *
	 * @return array<int, array{0: string, 1: int, 2: bool}>
	 */
	private static function findDecrypts(string $code): array {

		$tokens = \dev\SentinelLib::getTokens($code);
		$count = count($tokens);

		// Les fonctions, de la plus extérieure à la plus intérieure : [début, fin, clé]
		$scopes = [];

		for($i = 0; $i < $count; $i++) {

			if($tokens[$i][0] === T_FUNCTION) {

				$key = ($tokens[$i + 1][0] === T_STRING) ? $tokens[$i + 1][1] : self::getRouteKey($tokens, $i);

				for($open = $i; $open < $count and $tokens[$open][1] !== '{' and $tokens[$open][1] !== ';'; $open++);

				if($open < $count and $tokens[$open][1] === '{') {
					$scopes[] = [$i, \dev\SentinelLib::getClosing($tokens, $open), $key];
				}

			} else if($tokens[$i][0] === T_FN) {

				for($end = $i, $depth = 0; $end < $count; $end++) {
					$text = $tokens[$end][1];
					if(in_array($text, ['(', '[', '{', '#['], TRUE)) {
						$depth++;
					} else if(in_array($text, [')', ']', '}'], TRUE)) {
						if(--$depth < 0) {
							break;
						}
					} else if(($text === ';' or $text === ',') and $depth === 0) {
						break;
					}
				}

				$scopes[] = [$i, $end, 'fn'];

			}

		}

		$decrypts = [];

		for($i = 0; $i + 2 < $count; $i++) {

			if(self::isCrypt($tokens[$i]) === FALSE or $tokens[$i + 1][0] !== T_DOUBLE_COLON or $tokens[$i + 2][1] !== 'decrypt') {
				continue;
			}

			$scope = [0, $count - 1, 'fichier'];

			foreach($scopes as $candidate) {
				if($candidate[0] < $i and $i <= $candidate[1] and $candidate[0] >= $scope[0]) {
					$scope = $candidate;
				}
			}

			$verified = FALSE;

			for($j = $scope[0]; $j < $i; $j++) {

				if(self::isCrypt($tokens[$j]) and $tokens[$j + 1][0] === T_DOUBLE_COLON and $tokens[$j + 2][1] === 'verify' and self::isInnermost($scopes, $scope, $j)) {
					$verified = TRUE;
					break;
				}

			}

			$decrypts[] = [$scope[2], $tokens[$i][2], $verified];

		}

		return $decrypts;

	}

	private static function isCrypt(array $token): bool {
		return in_array($token[1], ['CryptLib', '\main\CryptLib', 'main\CryptLib'], TRUE);
	}

	/**
	 * Un `verify()` posé dans une fonction imbriquée ne garde pas la fonction qui l'entoure.
	 */
	private static function isInnermost(array $scopes, array $scope, int $position): bool {

		foreach($scopes as $candidate) {
			if($candidate[0] > $scope[0] and $candidate[0] < $position and $position <= $candidate[1]) {
				return FALSE;
			}
		}

		return TRUE;

	}

	/**
	 * La route d'une fonction anonyme passée à `->get('…', function…)` ou `->post('…', …)`, ou
	 * `closure` pour toute autre.
	 */
	private static function getRouteKey(array $tokens, int $position): string {

		if(
			$position >= 4 and
			$tokens[$position - 1][1] === ',' and
			$tokens[$position - 2][0] === T_CONSTANT_ENCAPSED_STRING and
			$tokens[$position - 3][1] === '(' and
			$tokens[$position - 4][0] === T_STRING
		) {
			return $tokens[$position - 4][1].' '.trim($tokens[$position - 2][1], '\'"');
		}

		return 'closure';

	}

}
?>
