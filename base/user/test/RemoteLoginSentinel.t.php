<?php
namespace user;

/**
 * L'entrée sans mot de passe par un formulaire signé ne s'ouvre que par ses bouts déclarés : ce qui connecte un compte
 * sur la seule foi d'une signature (`RemoteLoginLib::logIn()`), ce qui la vérifie et ce qui la pose
 * (`RemoteLoginLib::verify()`, `RemoteLoginLib::sign()`).
 *
 * Le contrat qu'un lecteur de `base/user` ne peut pas rappeler à celui qui ajoutera une entrée ailleurs : un appel de
 * plus à `logIn()` est une porte de plus qui ne demande aucun mot de passe. Dans une page, ce qui connecte (`logIn()`,
 * `verify()`) ne s'appelle que depuis une action `->post()`, compté par action et non par fichier.
 *
 * Le bac à sable et la copie d'hier ont leurs propres bouts, relevés par leur sentinelle de canal
 * (`base/sandbox/test/SandboxChannelSentinel.t.php` et celle du package de hier, fermé à la publication) ; leurs
 * appels à `RemoteLoginLib` sont seulement déclarés ici.
 *
 * Ce qu'elle ne voit pas : un appel écrit `self::logIn(`, sous un alias de classe ou par une classe en variable, et les
 * fichiers de test, qui signent et reçoivent pour éprouver l'entrée.
 *
 * Lancement : dev/test package=user file=RemoteLoginSentinel
 */
class RemoteLoginSentinelTest extends \dev\SentinelTest {

	/** Les appels relevés, par la classe qui finit le nom appelé. */
	const METHODS = [
		'RemoteLoginLib' => ['logIn', 'verify', 'sign'],
	];

	/** Les appels déclarés, par `fichier:Classe::méthode`, avec ce qu'ils ouvrent. */
	const CALLS = [
		'base/sandbox/lib/Login.l.php:RemoteLoginLib::logIn' => 'le lien à usage unique du bac à sable, consommé par base/sandbox/page/origin.p.php seule (SandboxChannelSentinel)',
		'internal/yesterday/lib/YesterdayLogin.l.php:RemoteLoginLib::logIn' => 'l\'entrée sur hier, après la signature, l\'origine, la forme des claims et l\'adhésion à la structure d\'arrivée',
		'internal/yesterday/lib/YesterdayLogin.l.php:RemoteLoginLib::verify' => 'le formulaire d\'entrée sur hier, sous la clé de hier et l\'adresse de sa route',
		'internal/yesterday/lib/YesterdayLogin.l.php:RemoteLoginLib::sign' => 'le formulaire d\'entrée sur hier, pour un compte et celles de ses structures qui tiennent Pilotage',
	];

	// Ce qui connecte un compte : dans une page, chacun ne s'appelle que depuis une action ->post()
	const CONNECTING = ['RemoteLoginLib::logIn', 'RemoteLoginLib::verify'];

	public function init() {

		foreach($this->getPhpTokens(['RemoteLoginLib']) as $file => $tokens) {

			if(str_contains($file, '/test/')) {
				continue;
			}

			$calls = self::findCalls($tokens);

			foreach($calls as [$call, $line]) {
				$this->addFoundKey('call', $file, $call, $line);
			}

			if(str_ends_with($file, '.p.php')) {
				$this->addFound('connectOutsidePost', $file, self::findConnectingOutsidePost($tokens));
			}

		}

	}

	public function testCallsDeclared(): void {

		$this->assertDeclared('call', self::CALLS, 'appel qui connecte, vérifie ou signe une entrée sans mot de passe : le déclarer avec ce qu\'il ouvre, après l\'avoir éprouvé fermé là où l\'instance ne reçoit pas, et relever ses propres bouts par une sentinelle de canal (modèle : base/sandbox/test/SandboxChannelSentinel.t.php)');

	}

	public function testConnectOnlyInAPost(): void {

		$this->assertRatchet('connectOutsidePost', [], 'appel de RemoteLoginLib::logIn() ou RemoteLoginLib::verify() dans une page, hors d\'une action ->post() : ils connectent un compte, une action en GET le ferait sur un lien suivi');

	}

	/** Les détecteurs sur un code en ligne : ils trouvent la forme visée et laissent passer ses voisines. */
	public function testDetectors(): void {

		$tokens = \dev\SentinelLib::getTokens('<?php
			new Page()
				->post("doLogIn", function($data) {
					$claims = \user\RemoteLoginLib::verify("k", "/p", $_POST, NULL, NULL);
				})
				->post("doOther", fn($data) => \user\RemoteLoginLib::logIn($data->eUser));
			\user\RemoteLoginLib::createToken();
		');

		$this->assertEquals(
			[['RemoteLoginLib::verify', 4], ['RemoteLoginLib::logIn', 6]],
			self::findCalls($tokens),
			'les appels relevés, quel que soit le préfixe de leur classe, pas une autre méthode du même Lib'
		);
		$this->assertEquals([], self::findConnectingOutsidePost($tokens), 'les appels des actions ->post() ne sont pas relevés');
		$this->assertEquals([4, 5, 8], self::findConnectingOutsidePost(\dev\SentinelLib::getTokens('<?php
			new Page()
				->get("doLogIn", function($data) {
					$claims = \user\RemoteLoginLib::verify("k", "/p", $_POST, NULL, NULL);
					\user\RemoteLoginLib::logIn($data->eUser);
				})
				->post("doSign", fn($data) => \user\RemoteLoginLib::sign("k", "/p", [], 60));
			\user\RemoteLoginLib::logIn($eUser);
		')), 'un appel qui connecte dans une action ->get() ou hors de toute action est relevé, pas une signature');

	}

	/**
	 * Les appels relevés, `Classe::méthode` et sa ligne.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findCalls(array $tokens): array {

		$calls = [];

		for($i = 2; $i < count($tokens) - 1; $i++) {

			if($tokens[$i - 1][0] !== T_DOUBLE_COLON or $tokens[$i + 1][0] !== '(') {
				continue;
			}

			foreach(self::METHODS as $class => $methods) {

				$method = array_find($methods, fn(string $method) => strtolower($method) === strtolower($tokens[$i][1]));

				if($method !== NULL and str_ends_with('\\'.$tokens[$i - 2][1], '\\'.$class)) {
					$calls[] = [$class.'::'.$method, $tokens[$i][2]];
				}

			}

		}

		return $calls;

	}

	/**
	 * Les lignes des appels qui connectent (`CONNECTING`) qu'aucune action `->post('nom', …)` ne contient.
	 */
	private static function findConnectingOutsidePost(array $tokens): array {

		$lines = array_column(array_filter(self::findCalls($tokens), fn(array $call) => in_array($call[0], self::CONNECTING, TRUE)), 1);

		for($i = 1; $i < count($tokens) - 5; $i++) {

			if(
				in_array($tokens[$i - 1][0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], TRUE) === FALSE or
				strtolower($tokens[$i][1]) !== 'post' or
				$tokens[$i + 1][0] !== '(' or
				$tokens[$i + 2][0] !== T_CONSTANT_ENCAPSED_STRING
			) {
				continue;
			}

			$comma = self::findArgumentEnd($tokens, $i + 2);

			if(($tokens[$comma][0] ?? NULL) !== ',') {
				continue;
			}

			$end = self::findArgumentEnd($tokens, $comma + 1);
			[$firstLine, $lastLine] = [$tokens[$i][2], $tokens[$end - 1][2] ?? PHP_INT_MAX];

			$lines = array_filter($lines, fn(int $line) => $line < $firstLine or $line > $lastLine);

		}

		return array_values($lines);

	}

	/**
	 * La position de la virgule ou de la parenthèse qui clôt l'argument commencé à $position.
	 */
	private static function findArgumentEnd(array $tokens, int $position): int {

		$depth = 0;

		for($i = $position; $i < count($tokens); $i++) {

			$type = $tokens[$i][0];

			if($type === '(' or $type === '[' or $type === '{') {
				$depth++;
			} else if($type === ')' or $type === ']' or $type === '}') {

				if($depth === 0) {
					return $i;
				}

				$depth--;

			} else if($type === ',' and $depth === 0) {
				return $i;
			}

		}

		return count($tokens);

	}

}
?>
