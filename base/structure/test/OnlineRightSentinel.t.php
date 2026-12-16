<?php
namespace structure;

/**
 * Les droits lus sur le compte connecté (`\user\ConnectionLib::getOnline()`) sans passer par l'adhésion.
 *
 * Ce qu'un compte peut faire dans une structure se juge sur `Structure::getMember()`, qui applique ce
 * que l'hôte et la session restreignent et ce que `StructureSetting::$visitorUsers` prête. Une lecture
 * qui prend le compte connecté et en tire un droit par une autre voie échappe à ces bornes, et à celles
 * qu'un jeton d'API leur ajoutera. Les formes relevées jugent toutes :
 * - le rôle de la plateforme lu sur le compte, `getOnline()->isSuper()`, `->validateSuper()` ou `->isSuperAccount()`, au
 *   lieu de `ConnectionLib::isSuper()` et `ConnectionLib::validateSuper()`, seul point qui le juge faux sous un jeton
 *   de l'API ;
 * - un droit d'une autre personne demandé pour celle en ligne, `->xxxBy(\user\ConnectionLib::getOnline())`,
 *   où `getMember()` répond déjà ;
 * - un jumeau SQL d'un droit, `MemberLib::getActiveByUser()`, `isAdmin()` ou `isSelling()`, appelé sur le
 *   compte connecté ;
 * - le rôle de la plateforme lu sur une variable qui porte le compte connecté : une variable de la
 *   fonction affectée de `getOnline()`, `$eUserOnline` et `$data->eUserOnline`, ou le compte connecté passé
 *   à une fonction du même fichier qui lit le rôle de la plateforme sur son paramètre.
 * - une écriture de la liste de l'équipe, `UserSetting::$admin`, que seul le secret de l'installation pose : le rôle de
 *   la plateforme est l'appartenance à cette liste (`User::isSuperAccount()`), et une écriture ailleurs ouvrirait à
 *   un compte ordinaire les pages de l'administration et le prêt des groupes. La règle ne voit pas une écriture par
 *   `self::` ou `static::` dans `UserSetting`, par un alias d'import, par une déstructuration ni par réflexion, et
 *   laisse les tests, qui changent la liste dans leur `setUp()`.
 * Ces formes sont comptées par fichier, en cliquet : une lecture de plus se déclare dans le même lot, une de
 * moins baisse la déclaration. Le rôle de la plateforme se lit par `ConnectionLib::isSuper()`, ou
 * `ConnectionLib::validateSuper()` pour une page de l'administration : aucune déclaration ne s'y ajoute.
 *
 * `getOnline()` seul n'est pas relevé hors de `Structure.e.php` : il signe une écriture, un historique ou
 * un auteur, ce qui n'est pas un droit. Dans `Structure.e.php`, qui porte l'adhésion, toute lecture du
 * compte connecté se déclare par méthode, avec sa raison.
 *
 * Ce qu'elle ne voit pas :
 * - les tests, qui ne sont pas lus ;
 * - le compte connecté passé à une fonction d'un autre fichier qui juge son paramètre ;
 * - une seconde lecture du compte connecté dans une méthode de `Structure.e.php` déjà déclarée pour le même Lib ;
 * - une forme `*By()` ou un jumeau SQL qui reçoit le compte connecté par une variable, le suivi par variable ne
 *   servant qu'au rôle de la plateforme ;
 * - une lecture directe de `UserSetting::$admin`, qui sert aujourd'hui aux listes et à l'identité des comptes ;
 * - `User::isSuper()` ou `isSuperAccount()` lu sur un compte passé de loin : `isSuper()` y rend pour le compte en ligne
 *   la réponse de `ConnectionLib::isSuper()`, `isSuperAccount()` non, qui ne sert qu'à protéger un compte.
 */
class OnlineRightSentinelTest extends \dev\SentinelTest {

	const STRUCTURE_FILE = 'base/structure/module/Structure.e.php';

	const PLATFORM_ROLE = [];

	/** Aucune écriture de `UserSetting::$admin` hors du secret de l'installation, que le dépôt ne suit pas. */
	const PLATFORM_LIST = [];

	const BY_ONLINE = [
		'commercialisation/selling/module/Configuration.e.php' => 1,
		'commercialisation/selling/module/MarketDevice.e.php' => 2,
		'commercialisation/selling/module/MarketDeviceSetAside.e.php' => 1,
		'commercialisation/selling/module/Sale.e.php' => 2,
		'community/forum/module/Space.e.php' => 1,
		'community/forum/module/Topic.e.php' => 1,
		'community/forum/page/poll.p.php' => 1,
		'community/forum/page/post.p.php' => 1,
		'community/forum/page/report.p.php' => 1,
		'community/forum/page/topic.p.php' => 1,
	];

	const MEMBER_LIB = [];

	const VARIABLE = [];

	/**
	 * Les lectures du compte connecté de `Structure.e.php`, par méthode et par Lib lu.
	 */
	const STRUCTURE = [
		'base/structure/module/Structure.e.php:getMemberReal:MemberLib' => 'la porte de l\'adhésion : les adhésions du compte en ligne, que l\'hôte et la session restreignent',
		'base/structure/module/Structure.e.php:getMemberBy:ConnectionLib' => 'compare la personne demandée à celle en ligne pour lui rendre getMember(), sans lire de droit sur le compte',
		'base/structure/module/Structure.e.php:getProfileCommunities:ConnectionLib' => 'les groupes du compte, lus par AffiliationLib, puis sous une borne ceux dont l\'adhésion survit à getMemberReal()',
		'base/structure/module/Structure.e.php:sharesWithMemberCommunity:ConnectionLib' => 'la clé du mémo par compte et par borne, puis le rôle lu sur getMember() de chaque groupe de getProfileCommunities()',
		'base/structure/module/Structure.e.php:isProjectOfMemberCommunity:MemberLib' => 'l\'adhésion au groupe parent, lue sur MemberLib::getOnline(), qui applique la borne, sans le prêt de getMember()',
	];

	const BY_METHODS = '/By$/';

	const MEMBER_LIB_METHODS = ['getActiveByUser', 'isAdmin', 'isSelling'];

	const PLATFORM_METHODS = ['isSuper', 'validateSuper', 'isSuperAccount'];

	// Les fonctions qui modifient le tableau passé en premier argument.
	const LIST_WRITERS = [
		'unset', 'array_push', 'array_unshift', 'array_splice', 'array_pop', 'array_shift', 'array_walk', 'array_multisort', 'shuffle',
		'sort', 'rsort', 'usort', 'asort', 'arsort', 'uasort', 'ksort', 'krsort', 'uksort', 'settype'
	];

	public function init() {

		foreach($this->getPhpTokens(['$admin']) as $file => $tokens) {

			if(str_contains($file, '/test/')) {
				continue;
			}

			$this->addFound('platformList', $file, self::findPlatformListWrites($tokens));

		}

		foreach($this->getPhpTokens(['getOnline', 'eUserOnline']) as $file => $tokens) {

			if(str_contains($file, '/test/')) {
				continue;
			}

			foreach(self::find($tokens) as $rule => $lines) {
				$this->addFound($rule, $file, $lines);
			}

			if($file === self::STRUCTURE_FILE) {

				foreach(self::findReads($tokens) as $key => $line) {
					$this->addFoundKey('structure', $file, $key, $line);
				}

			}

		}

	}

	public function testPlatformRole(): void {
		$this->assertRatchet('platformRole', self::PLATFORM_ROLE, 'rôle de la plateforme lu sur le compte connecté (getOnline()->isSuper(), ->validateSuper() ou ->isSuperAccount()), hors du point qui le juge faux sous un jeton de l\'API : un geste réservé à l\'équipe Ouvretaferme lit \\user\\ConnectionLib::isSuper(), une page de l\'administration appelle \\user\\ConnectionLib::validateSuper(), un droit dans une structure se lit sur Structure::getMember()');
	}

	public function testPlatformList(): void {
		$this->assertRatchet('platformList', self::PLATFORM_LIST, 'écriture de la liste de l\'équipe Ouvretaferme (UserSetting::$admin) : elle ne se pose que dans le secret de l\'installation, et un test ne la change que dans son setUp()');
	}

	public function testByOnline(): void {
		$this->assertRatchet('byOnline', self::BY_ONLINE, 'forme *By() appelée pour le compte connecté : pour la personne en ligne, appeler la forme sans By(), qui lit getMember()');
	}

	public function testMemberLib(): void {
		$this->assertRatchet('memberLib', self::MEMBER_LIB, 'jumeau SQL d\'un droit (MemberLib::getActiveByUser(), isAdmin(), isSelling()) appelé sur le compte connecté : lire le droit sur Structure::getMember(), qui borne l\'adhésion');
	}

	public function testVariable(): void {
		$this->assertRatchet('variable', self::VARIABLE, 'rôle de la plateforme lu sur une variable qui porte le compte connecté, hors du point qui le juge faux sous un jeton de l\'API : lire \\user\\ConnectionLib::isSuper() quand seul le rôle de la plateforme ouvre le geste, un droit dans une structure sur Structure::getMember()');
	}

	public function testStructure(): void {
		$this->assertDeclared('structure', self::STRUCTURE, 'lecture du compte connecté dans Structure.e.php hors de l\'adhésion : lire getMember(), ou déclarer la méthode dans STRUCTURE avec ce qui justifie la lecture');
	}

	/**
	 * Les lignes de chaque forme relevée, par règle.
	 *
	 * @return array<string, int[]>
	 */
	private static function find(array $tokens): array {

		$found = [];
		$judges = self::getJudges($tokens);

		// Une variable affectée du compte connecté vaut jusqu'à la fin de sa fonction, ou du fichier hors de toute
		// fonction : le code d'une page s'écrit aussi hors des fonctions.
		$bounds = [];

		foreach(self::getFunctions($tokens) as [$open, $close]) {
			$bounds[$open] = TRUE;
			$bounds[$close] = TRUE;
		}

		$variables = [];

		foreach($tokens as $i => [$type, $text, $line]) {

			if(isset($bounds[$i])) {
				$variables = [];
			}

			if(self::isOnline($tokens, $i, 'ConnectionLib')) {

				$start = $i - 2;
				$end = $i + 2;

				if(self::readsPlatformRole($tokens, $end + 1)) {
					$found['platformRole'][] = $line;
				}

				if(
					($tokens[$start - 1][0] ?? NULL) === '(' and
					($tokens[$start - 2][0] ?? NULL) === T_STRING and
					in_array($tokens[$start - 3][0] ?? NULL, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], TRUE)
				) {

					if(preg_match(self::BY_METHODS, $tokens[$start - 2][1]) === 1 and ($tokens[$start - 3][0] ?? NULL) !== T_DOUBLE_COLON) {
						$found['byOnline'][] = $line;
					}

					if(
						($tokens[$start - 3][0] ?? NULL) === T_DOUBLE_COLON and
						isset($judges[$tokens[$start - 2][1]]) and
						in_array($tokens[$start - 4][1] ?? NULL, ['self', 'static'], TRUE)
					) {
						$found['variable'][] = $line;
					}

				}

				if(
					($tokens[$start - 1][0] ?? NULL) === '=' and
					($tokens[$start - 2][0] ?? NULL) === T_VARIABLE and
					($tokens[$end + 1][0] ?? NULL) === ';'
				) {
					$variables[] = $tokens[$start - 2][1];
				}

			}

			if(
				$type === T_STRING and
				in_array($text, self::MEMBER_LIB_METHODS, TRUE) and
				($tokens[$i - 1][0] ?? NULL) === T_DOUBLE_COLON and
				self::isLib($tokens[$i - 2][1] ?? '', 'MemberLib') and
				$tokens[$i + 1][0] === '('
			) {

				$closing = \dev\SentinelLib::getClosing($tokens, $i + 1);

				for($j = $i + 2; $j < $closing; $j++) {
					if(self::isOnline($tokens, $j, 'ConnectionLib')) {
						$found['memberLib'][] = $line;
						break;
					}
				}

			}

			if(
				(
					($type === T_VARIABLE and ($text === '$eUserOnline' or in_array($text, $variables, TRUE))) or
					($type === T_STRING and $text === 'eUserOnline' and ($tokens[$i - 1][0] ?? NULL) === T_OBJECT_OPERATOR)
				) and
				self::readsPlatformRole($tokens, $i + 1)
			) {
				$found['variable'][] = $line;
			}

		}

		return $found;

	}

	/**
	 * Les lectures du compte connecté, par `ConnectionLib` ou par `MemberLib`, sous la clé
	 * `<méthode>:<Lib>`, avec la ligne de la première.
	 *
	 * @return array<string, int>
	 */
	private static function findReads(array $tokens): array {

		$found = [];

		foreach(self::getFunctions($tokens) as [$open, $close]) {

			$method = self::getFunctionName($tokens, $open);

			for($i = $open; $i < $close; $i++) {

				foreach(['ConnectionLib', 'MemberLib'] as $lib) {
					if(self::isOnline($tokens, $i, $lib)) {
						$found[$method.':'.$lib] ??= $tokens[$i][2];
					}
				}

			}

		}

		return $found;

	}

	/**
	 * Les fonctions du fichier qui lisent le rôle de la plateforme sur l'un de leurs paramètres, par nom.
	 *
	 * @return array<string, TRUE>
	 */
	private static function getJudges(array $tokens): array {

		$judges = [];

		foreach(self::getFunctions($tokens) as [$open, $close]) {

			$parameters = [];

			for($i = $open - 1; $i >= 0 and $tokens[$i][0] !== T_FUNCTION; $i--) {
				if($tokens[$i][0] === T_VARIABLE) {
					$parameters[] = $tokens[$i][1];
				}
			}

			for($i = $open; $i < $close; $i++) {
				if(
					$tokens[$i][0] === T_VARIABLE and
					in_array($tokens[$i][1], $parameters, TRUE) and
					self::readsPlatformRole($tokens, $i + 1)
				) {
					$judges[self::getFunctionName($tokens, $open)] = TRUE;
					break;
				}
			}

		}

		return $judges;

	}

	/**
	 * Le jeton en `$position` est-il le `getOnline` de `<Lib>::getOnline()` ?
	 */
	private static function isOnline(array $tokens, int $position, string $lib): bool {

		return (
			$tokens[$position][0] === T_STRING and
			$tokens[$position][1] === 'getOnline' and
			($tokens[$position - 1][0] ?? NULL) === T_DOUBLE_COLON and
			self::isLib($tokens[$position - 2][1] ?? '', $lib) and
			($tokens[$position + 1][0] ?? NULL) === '(' and
			($tokens[$position + 2][0] ?? NULL) === ')'
		);

	}

	/**
	 * Les lignes qui écrivent `UserSetting::$admin` : une affectation, d'une case comprise, ou la liste passée à une
	 * fonction qui la modifie ou par référence.
	 *
	 * @return int[]
	 */
	private static function findPlatformListWrites(array $tokens): array {

		$lines = [];

		foreach($tokens as $i => [$type, $text, $line]) {

			if(
				in_array($type, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], TRUE) === FALSE or
				self::isLib($text, 'UserSetting') === FALSE or
				($tokens[$i + 1][0] ?? NULL) !== T_DOUBLE_COLON or
				($tokens[$i + 2][1] ?? NULL) !== '$admin'
			) {
				continue;
			}

			$next = $i + 3;

			if(($tokens[$next][0] ?? NULL) === '[') {

				for($depth = 0; isset($tokens[$next]); $next++) {

					$depth += match($tokens[$next][0]) {
						'[' => 1,
						']' => -1,
						default => 0
					};

					if($depth === 0) {
						$next++;
						break;
					}

				}

			}

			if(
				in_array($tokens[$next][0] ?? NULL, ['=', T_PLUS_EQUAL, T_COALESCE_EQUAL, T_CONCAT_EQUAL], TRUE) or
				($tokens[$i - 1][1] ?? NULL) === '&' or
				(
					($tokens[$i - 1][0] ?? NULL) === '(' and
					in_array(strtolower(ltrim($tokens[$i - 2][1] ?? '', '\\')), self::LIST_WRITERS, TRUE)
				)
			) {
				$lines[] = $line;
			}

		}

		return $lines;

	}

	private static function isLib(string $name, string $lib): bool {
		return ($name === $lib or str_ends_with($name, '\\'.$lib));
	}

	/**
	 * Le jeton en `$position` ouvre-t-il une lecture du rôle de la plateforme (`PLATFORM_METHODS`) ?
	 */
	private static function readsPlatformRole(array $tokens, int $position): bool {

		return (
			in_array($tokens[$position][0] ?? NULL, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], TRUE) and
			in_array($tokens[$position + 1][1] ?? NULL, self::PLATFORM_METHODS, TRUE) and
			($tokens[$position + 2][0] ?? NULL) === '('
		);

	}

	public function testDetector(): void {

		$code = <<<'PHP'
<?php
namespace demo;

class Demo {

	public function platform(): bool {
		return \user\ConnectionLib::getOnline()->isSuper();
	}

	public function validate(): void {
		\user\ConnectionLib::getOnline()
			->validateSuper();
	}

	public function by(\structure\Structure $eStructure): bool {
		return $eStructure->canManageBy(\user\ConnectionLib::getOnline());
	}

	public function memberLib(\structure\Structure $eStructure): bool {
		return \structure\MemberLib::isAdmin($eStructure, \user\ConnectionLib::getOnline()['id']);
	}

	public function variable(): bool {
		$eUser = \user\ConnectionLib::getOnline();
		return $eUser->isSuperAccount();
	}

	public function online(\stdClass $data): bool {
		return $data->eUserOnline->isSuper();
	}

	public function judged(): bool {
		return self::isJudge(\user\ConnectionLib::getOnline());
	}

	public static function isJudge(\user\User $eUser): bool {
		return $eUser->isSuper();
	}

	public function signs(\series\Task $eTask): array {
		$eUser = \user\ConnectionLib::getOnline();
		return [
			'createdBy' => \user\ConnectionLib::getOnline(),
			'is' => $eTask['createdBy']->is(\user\ConnectionLib::getOnline()),
			'empty' => \user\ConnectionLib::getOnline()->empty(),
			'other' => $eUser->getName(),
			'getBy' => \series\TaskLib::getBy(\user\ConnectionLib::getOnline()),
			'notJudge' => self::signs(\user\ConnectionLib::getOnline()),
		];
	}

}
PHP;

		$tokens = \dev\SentinelLib::getTokens($code);

		$this->assertEquals([
			'platformRole' => [7, 11],
			'byOnline' => [16],
			'memberLib' => [20],
			'variable' => [25, 29, 33],
		], self::find($tokens), 'le détecteur relève le rôle de la plateforme, la forme *By(), le jumeau SQL et la variable issue du compte connecté, et laisse passer la signature, la comparaison d\'auteur et l\'appel statique à un Lib');

		$this->assertEquals([
			'platform:ConnectionLib' => 7,
			'validate:ConnectionLib' => 11,
			'by:ConnectionLib' => 16,
			'memberLib:ConnectionLib' => 20,
			'variable:ConnectionLib' => 24,
			'judged:ConnectionLib' => 33,
			'signs:ConnectionLib' => 41,
		], self::findReads($tokens), 'dans Structure.e.php, toute lecture du compte connecté se relève par méthode, à sa première ligne');

		$this->assertEquals([2, 3, 4, 5, 6, 7, 8], self::findPlatformListWrites(\dev\SentinelLib::getTokens(<<<'PHP'
<?php
\user\UserSetting::$admin = [1];
\user\UserSetting::$admin[] = 2;
array_push(UserSetting::$admin, 3);
$list = &\user\UserSetting::$admin;
\user\UserSetting::$admin ??= [];
\array_unshift(\user\UserSetting::$admin, 4);
usort(UserSetting::$admin, fn($a, $b) => $a <=> $b);
$ids = \user\UserSetting::$admin;
if(\user\UserSetting::$admin[0] === 1 or in_array(1, UserSetting::$admin)) {}
PHP)), 'une affectation, une case, une fonction qui modifie et une référence sont relevées, une lecture non');

		$this->assertEquals(['member:MemberLib' => 3], self::findReads(\dev\SentinelLib::getTokens(<<<'PHP'
<?php
class Demo {
	public function member(): \structure\Member { return MemberLib::getOnline()[1] ?? new Member(); }
	public function other(): \Collection { return \series\TaskLib::getOnline(); }
}
PHP)), 'MemberLib::getOnline() se relève aussi, un autre Lib non');

	}

}
?>
