<?php
namespace user;

/**
 * La clé de reconnexion automatique (`UserAuto.key`) et le jeton du mot de passe oublié (`UserAuth.passwordHash`)
 * ne s'écrivent et ne se comparent en base que par `ChallengeLib::hashToken()`, comme le jeton du lien de connexion.
 *
 * Le contrat qu'un lecteur de `base/user` ne peut pas rappeler à celui qui écrira ailleurs une clé ou un jeton : une
 * valeur écrite en clair redevient un cookie ou un lien valable pour qui lit une copie de la base, et une lecture
 * comparée au clair ne retrouve plus rien, ce qui déconnecte tout le monde sans erreur.
 *
 * Relevé dans chaque instruction d'un fichier hors de `test/` et des `.m.php` générés qui nomme l'entité
 * (`UserAuto`, `\user\UserAuth`…) : la valeur qui suit `'key' =>` ou `'passwordHash' =>`, et l'argument de
 * `->whereKey(` ou `->wherePasswordHash(`.
 * Partout, la valeur affectée à `['passwordHash'] =`. Chacune commence par `ChallengeLib::hashToken(` ou vaut
 * `NULL`, ou se déclare avec sa raison.
 *
 * Ce qu'elle ne voit pas : une clé affectée par `$e['key'] =`, une valeur passée par une variable hachée plus haut
 * (elle est alors relevée et se déclare), une écriture en SQL écrit à la main (`->update('passwordHash = …')`, qui ne
 * remet aujourd'hui que `NULL`), une entité nommée dans une chaîne (`'user\\UserAuth'`, la clé des règles
 * d'anonymisation de `internal/data/Anonymize.s.php`), et les fichiers de test, qui posent des lignes pour éprouver
 * la lecture.
 *
 * Lancement : dev/test package=user file=HashedSecretSentinel
 */
class HashedSecretSentinelTest extends \dev\SentinelTest {

	/** Les colonnes hachées, par l'entité qui les porte, avec la méthode du modèle qui les compare. */
	const COLUMNS = [
		'UserAuto' => ['key', 'whereKey'],
		'UserAuth' => ['passwordHash', 'wherePasswordHash'],
	];

	/** Les valeurs en clair admises, par `fichier:Entité.colonne`, avec ce qui les justifie. */
	const CLEAR = [
		'internal/yesterday/lib/Yesterday.l.php:UserAuth.passwordHash' => 'la raison pour laquelle la copie d\'hier vide la colonne, dans la liste CLEARED : une description, pas une écriture',
	];

	/** @var array<string, int> les valeurs hachées relevées, par `Entité.colonne`, `NULL` à part */
	private array $hashed = [];

	public function init() {

		foreach($this->getPhpTokens(['UserAuto', 'UserAuth', 'passwordHash']) as $file => $tokens) {

			if(str_contains($file, '/test/') or str_ends_with($file, '.m.php')) {
				continue;
			}

			$found = self::findValues($tokens);

			foreach($found['clear'] as $index => [$column, $line]) {
				$this->addFoundKey('clear', $file, $column.self::getOrdinal($found['clear'], $index), $line);
			}

			foreach($found['hashed'] as [$column]) {
				$this->hashed[$column] = ($this->hashed[$column] ?? 0) + 1;
			}

		}

	}

	public function testNoClearValue(): void {

		$this->assertDeclared('clear', self::CLEAR, 'clé de reconnexion ou jeton de mot de passe écrit ou comparé sans ChallengeLib::hashToken() : la base ne garde que l\'empreinte, le clair part dans le cookie ou le lien (modèle : UserLib::checkForgottenPasswordLink()) ; une valeur qui n\'est pas une écriture se déclare avec sa raison');

	}

	/** Sans écriture hachée relevée, un détecteur cassé rendrait la règle verte pour de mauvaises raisons. */
	public function testHashedValuesAreSeen(): void {

		foreach(self::COLUMNS as $entity => [$column]) {
			$this->assertTrue(($this->hashed[$entity.'.'.$column] ?? 0) > 0, $entity.'.'.$column.' : aucune valeur hachée relevée dans le dépôt, le détecteur ne voit plus les écritures');
		}

	}

	/** Les détecteurs sur un code en ligne : ils trouvent la forme visée et laissent passer ses voisines. */
	public function testDetectors(): void {

		$found = self::findValues(\dev\SentinelLib::getTokens('<?php
			$e = new UserAuto([
				"user" => $eUser,
				"key" => ChallengeLib::hashToken($key),
			]);
			$e = new \user\UserAuto(["key" => $key]);
			UserAuto::model()->whereKey(\user\ChallengeLib::hashToken($key))->whereId($id)->get();
			UserAuto::model()->whereKey($key)->get();
			$eUserAuth = new UserAuth(["passwordHash" => hash("sha256", random_bytes(32))]);
			UserAuth::model()->update(["passwordHash" => NULL]);
			UserAuth::model()->wherePasswordHash($hash)->get();
			$eUserAuth["passwordHash"] = $token;
			$eUserAuth["passwordHash"] = ChallengeLib::hashToken($token);
			$test = ($eUserAuth["passwordHash"] === $token);
			$cache = new Cache(["key" => $key]);
			Device::model()->whereKey($key)->get();
		'));

		$this->assertEquals(
			[['UserAuto.key', 6], ['UserAuto.key', 8], ['UserAuth.passwordHash', 9], ['UserAuth.passwordHash', 11], ['UserAuth.passwordHash', 12]],
			$found['clear'],
			'une valeur en clair est relevée à l\'écriture, à la comparaison et à l\'affectation ; une lecture du tableau, la clé d\'une autre entité et NULL ne le sont pas'
		);

		$this->assertEquals(
			[['UserAuto.key', 4], ['UserAuto.key', 7], ['UserAuth.passwordHash', 13]],
			$found['hashed'],
			'une valeur hachée, quel que soit le préfixe de ChallengeLib'
		);

	}

	/**
	 * Les valeurs relevées, `Entité.colonne` et sa ligne, en clair d'un côté et hachées de l'autre. Une instruction
	 * finit à `;`, `{` ou `}`, pour qu'une fermeture ne prête pas son entité au reste de la page.
	 *
	 * @return array{clear: array<array{string, int}>, hashed: array<array{string, int}>}
	 */
	private static function findValues(array $tokens): array {

		$found = ['clear' => [], 'hashed' => []];
		$start = 0;

		for($i = 0; $i <= count($tokens); $i++) {

			if($i < count($tokens) and in_array($tokens[$i][0], [';', '{', '}'], TRUE) === FALSE) {
				continue;
			}

			self::findInStatement($tokens, $start, $i, $found);
			$start = $i + 1;

		}

		return $found;

	}

	private static function findInStatement(array $tokens, int $start, int $end, array &$found): void {

		$entities = [];

		for($i = $start; $i < $end; $i++) {

			if(in_array($tokens[$i][0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], TRUE)) {

				$name = substr(strrchr('\\'.$tokens[$i][1], '\\'), 1);

				if(isset(self::COLUMNS[$name])) {
					$entities[$name] = TRUE;
				}

			}

		}

		for($i = $start; $i < $end; $i++) {

			$value = NULL;
			$column = NULL;

			foreach(self::COLUMNS as $entity => [$property, $method]) {

				$string = ($tokens[$i][0] === T_CONSTANT_ENCAPSED_STRING) ? substr($tokens[$i][1], 1, -1) : NULL;

				if(isset($entities[$entity]) and $string === $property and ($tokens[$i + 1][0] ?? NULL) === T_DOUBLE_ARROW) {
					[$column, $value] = [$entity.'.'.$property, $i + 2];
				} else if(
					isset($entities[$entity]) and
					$tokens[$i][0] === T_STRING and strtolower($tokens[$i][1]) === strtolower($method) and
					in_array($tokens[$i - 1][0] ?? NULL, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], TRUE) and
					($tokens[$i + 1][0] ?? NULL) === '('
				) {
					[$column, $value] = [$entity.'.'.$property, $i + 2];
				} else if(
					$entity === 'UserAuth' and $string === $property and
					($tokens[$i - 1][0] ?? NULL) === '[' and ($tokens[$i + 1][0] ?? NULL) === ']' and ($tokens[$i + 2][0] ?? NULL) === '='
				) {
					[$column, $value] = [$entity.'.'.$property, $i + 3];
				}

			}

			if($column !== NULL and self::isNull($tokens, $value) === FALSE) {
				$found[self::isHashed($tokens, $value) ? 'hashed' : 'clear'][] = [$column, $tokens[$i][2]];
			}

		}

	}

	/** La valeur qui commence au jeton `$i` vide-t-elle la colonne ? */
	private static function isNull(array $tokens, int $i): bool {
		return (($tokens[$i][0] ?? NULL) === T_STRING and strtoupper($tokens[$i][1]) === 'NULL');
	}

	/** La valeur qui commence au jeton `$i` est-elle l'appel de `ChallengeLib::hashToken()` ? */
	private static function isHashed(array $tokens, int $i): bool {

		return (
			in_array($tokens[$i][0] ?? NULL, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], TRUE) and
			str_ends_with('\\'.$tokens[$i][1], '\\ChallengeLib') and
			($tokens[$i + 1][0] ?? NULL) === T_DOUBLE_COLON and
			strtolower($tokens[$i + 2][1] ?? '') === 'hashtoken'
		);

	}

	/** Le rang d'une valeur parmi celles de la même colonne dans le fichier, à partir de la deuxième. */
	private static function getOrdinal(array $values, int $index): string {

		$rank = count(array_filter(array_slice($values, 0, $index + 1), fn(array $value) => $value[0] === $values[$index][0]));

		return ($rank > 1) ? '#'.$rank : '';

	}

}
?>
