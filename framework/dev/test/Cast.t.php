<?php
namespace dev;

/**
 * Le cast d'une propriété (ModuleModel::cast(), framework/core/Module.php) pour un élément et un booléen, et le type
 * qu'une propriété hors colonne reçoit de ses étapes (Data::build(), framework/core/Data.php)
 */
class CastTest extends \Test {

	public function testListWithoutIdIsRefused(): void {

		$m = \user\Ban::model();

		$value = ['x'];
		$this->assertFalse($m->cast('user', $value), 'une liste sans `id` n\'est pas un élément vide');

		$value = [];
		$this->assertFalse($m->cast('user', $value), 'une liste vide non plus');

	}

	public function testIdDesignatesTheElement(): void {

		$m = \user\Ban::model();

		$value = ['id' => '12'];
		$m->cast('user', $value);
		$this->assertEquals(12, $value['id'], 'la clé `id` désigne l\'élément');

		$value = ['id' => NULL];
		$m->cast('user', $value);
		$this->assertTrue($value->empty(), 'une clé `id` nulle reste « aucun élément »');

		$value = '12';
		$m->cast('user', $value);
		$this->assertEquals(12, $value['id'], 'un identifiant seul désigne l\'élément');

		foreach(['1.9', '1e3', 12.7, '12abc', TRUE, ['id' => '1.9']] as $text) {
			$value = $text;
			$this->assertFalse($m->cast('user', $value), var_export($text, TRUE).' ne désigne aucun élément');
		}

		$value = ' 12 ';
		$m->cast('user', $value);
		$this->assertEquals(12, $value['id'], 'des espaces autour');

	}

	public function testEnumEmptyOnlyWhenAbsent(): void {

		$m = \api\Webhook::model();

		foreach([NULL, ''] as $value) {
			$this->assertTrue($m->cast('disabledReason', $value) !== FALSE and $value === NULL, 'l\'absence d\'une valeur vaut NULL');
		}

		$value = [];
		$this->assertFalse($m->cast('disabledReason', $value), 'une liste vide n\'est pas une valeur absente');

		foreach([0, '0', FALSE] as $value) {
			$m->cast('disabledReason', $value);
			$this->assertFalse($value === NULL, 'une valeur fausse n\'est pas une valeur absente');
			$this->assertFalse($m->check('disabledReason', $value), 'le contrôle du schéma la refuse');
		}

	}

	/**
	 * Une chaîne reçue perd ses blancs aux deux bords, blancs Unicode compris : une valeur faite d'une espace
	 * insécable, d'une espace fine, d'un espace de largeur nulle ou d'un BOM est vide, l'intérieur reste.
	 */
	public function testStringLosesUnicodeBlanksAtItsEdges(): void {

		// `firstName` est un texte nullable de base/user/user.yml, `lastName` un texte obligatoire d'au moins un caractère
		$m = \user\User::model();

		foreach(["\u{A0}", "\u{202F}", "\u{200B}", "\u{2060}", "\u{FEFF}", " \u{A0}\t\u{2009}\n"] as $blank) {

			$value = $blank;
			$m->cast('firstName', $value);
			$this->assertEquals(NULL, $value, bin2hex($blank).' vide un champ nullable');

			$value = $blank;
			$m->cast('lastName', $value);
			$this->assertEquals('', $value, bin2hex($blank).' se lit vide');
			$this->assertFalse($m->check('lastName', $value), bin2hex($blank).' ne remplit pas un champ obligatoire');

		}

		$value = "\u{FEFF}\u{A0}Anne\u{A0}Marie\u{202F}";
		$m->cast('firstName', $value);
		$this->assertEquals("Anne\u{A0}Marie", $value, 'l\'intérieur garde son espace insécable');

		$value = "Pourquoi\u{202F}?";
		$m->cast('lastName', $value);
		$this->assertEquals("Pourquoi\u{202F}?", $value, 'la typographie française reste');

		// Une chaîne qui n'est pas de l'UTF-8 perd ses blancs ASCII seuls, sans erreur ni effacement
		$value = " \xA0abc\xFF ";
		$m->cast('lastName', $value);
		$this->assertEquals("\xA0abc\xFF", $value);

	}

	/**
	 * Un lecteur typé garde le rognage de trim() : la connexion compare POST('password') au hachage écrit
	 * avant que la règle des blancs Unicode existe, et un mot de passe qui commence ou finit par une espace
	 * insécable doit encore s'y retrouver.
	 */
	public function testTypedStringKeepsUnicodeBlanks(): void {

		$_POST['lime-test-password'] = " \u{A0}secret\u{202F}\u{FEFF} ";
		$this->assertEquals("\u{A0}secret\u{202F}\u{FEFF}", POST('lime-test-password'));
		unset($_POST['lime-test-password']);

		$this->assertEquals("\u{A0}", var_filter("\u{A0}", 'string'));

	}

	public function testBoolReadsOnlyItsForms(): void {

		// `roleCustomer`, un booléen non nul de base/user/user.yml
		$m = \user\User::model();
		$property = 'roleCustomer';

		foreach(['abc', 'true', 'on', 2] as $text) {
			$value = $text;
			$this->assertFalse($m->cast($property, $value), var_export($text, TRUE).' n\'est pas un booléen');
		}

		$value = '1';
		$m->cast($property, $value);
		$this->assertTrue($value);

		$value = '';
		$m->cast($property, $value);
		$this->assertFalse($value, 'un interrupteur éteint');

	}

	public function testTypedBoolReadsOnlyItsForms(): void {

		// Les lecteurs typés (`POST()`, `GET()`, `INPUT()`) passent par var_filter() : ils lisent un
		// booléen comme build(), et ce qu'ils ne lisent pas vaut un booléen absent, donc leur défaut.
		foreach(['false', 'non', '0.0', 'on', 'abc', '2', [1]] as $text) {
			$this->assertFalse(var_filter($text, 'bool'), var_export($text, TRUE).' n\'est pas vrai');
			$this->assertEquals(NULL, var_filter($text, '?bool'), var_export($text, TRUE).' se lit absent');
			$this->assertTrue(var_filter($text, 'bool', TRUE), var_export($text, TRUE).' rend le défaut posé');
		}

		$this->assertTrue(var_filter('1', 'bool'));
		$this->assertTrue(var_filter(' 1 ', 'bool'), 'des espaces autour');
		$this->assertTrue(var_filter(TRUE, 'bool'));
		$this->assertFalse(var_filter('0', 'bool'));
		$this->assertFalse(var_filter(' 0 ', 'bool'), 'des espaces autour, que le cast de PHP lirait vrai');
		$this->assertFalse(var_filter('', 'bool'), 'un interrupteur éteint');
		$this->assertEquals(NULL, var_filter('', '?bool'));
		$this->assertEquals(NULL, var_filter(' ', '?bool'));
		$this->assertFalse(var_filter('0', '?bool'));

	}

	public function testTypedListReadsEveryElement(): void {

		$this->assertEquals([12 => 7, 15 => 9], var_filter([12 => '7', 15 => ' 9 '], 'int[]'), 'les clés sont gardées');
		$this->assertEquals([6.5, 2.0], var_filter(['6,5', '2'], 'float[]'), 'le float se normalise');
		$this->assertEquals([TRUE, FALSE, FALSE], var_filter(['1', '0', ''], 'bool[]'));
		$this->assertEquals(['a', ''], var_filter([' a ', ''], 'string[]'));
		$this->assertEquals([], var_filter([], 'int[]'));

		// Un seul élément illisible fait lire la liste absente, pas une liste amputée ou tronquée.
		foreach([['7abc'], ['7', ['8']], ['1.9'], ['1e3'], [NULL]] as $list) {
			$this->assertEquals([], var_filter($list, 'int[]'), var_export($list, TRUE).' se lit absente');
			$this->assertEquals(NULL, var_filter($list, '?int[]'), var_export($list, TRUE).' se lit absente');
			$this->assertEquals([1], var_filter($list, 'int[]', [1]), var_export($list, TRUE).' rend le défaut posé');
		}

		$this->assertEquals([], var_filter(['true'], 'bool[]'));
		$this->assertEquals([], var_filter([['a']], 'string[]'));
		$this->assertEquals([], var_filter(['a', NULL], 'string[]'), 'un élément absent fait lire la liste absente, comme pour un nombre');

		// Une valeur qui n'est pas une liste n'en devient pas une.
		$this->assertEquals([], var_filter('7', 'int[]'));
		$this->assertEquals(NULL, var_filter('', '?int[]'));

		$_POST['lime-test-list'] = ['3', '4'];
		$this->assertEquals([3, 4], POST('lime-test-list', 'int[]'), 'POST() passe par la même règle');
		unset($_POST['lime-test-list']);

	}

	public function testStepTypesAPropertyOutsideTheSchema(): void {

		$build = function(mixed $value): array {

			$l = new \PropertyList();
			$l->property('zzFlag')->replaceCheck(fn(?bool $flag): bool => TRUE);

			new \user\Ban()->build(['zzFlag'], ['zzFlag' => $value], $l);

			return $l->getInvalid();

		};

		$this->assertEquals([], $build('1'), 'un booléen écrit par un formulaire');
		$this->assertEquals([], $build(NULL), 'un champ absent');
		$this->assertEquals(['zzFlag'], $build('abc'), 'un texte n\'est pas « vrai »');
		$this->assertEquals(['zzFlag'], $build(['x']), 'une liste non plus');

	}

	public function testStepTypesAListOutsideTheSchema(): void {

		$build = function(mixed $value): array {

			$l = new \PropertyList();
			$l->property('zzList')->replaceCheck(fn(?array $list): bool => ($list === NULL or array_all($list, fn($item) => in_array($item, ['a', 'b'], TRUE))));

			new \user\Ban()->build(['zzList'], ['zzList' => $value], $l);

			return $l->getInvalidMessages();

		};

		$this->assertEquals([], $build(['a', 'b']), 'une liste cochée');
		$this->assertEquals([], $build(NULL), 'un champ absent');
		$this->assertEquals([], $build(''), 'une liste vide qu\'un formulaire ne poste pas');
		$this->assertEquals(['user\\Ban::zzList.check'], $build(['z']), 'l\'étape juge le contenu');

		foreach(['a', 12, TRUE] as $value) {
			$this->assertEquals(['user\\Ban::zzList.cast'], $build($value), var_export($value, TRUE).' n\'est pas une liste, l\'étape ne le reçoit pas');
		}

	}

	public function testStepTypeKeepsTheOtherSteps(): void {

		$build = function(\Closure $declare, mixed $value): array {

			$l = new \PropertyList();
			$declare($l->property('zzAmount'));

			new \user\Ban()->build(['zzAmount'], ['zzAmount' => $value], $l);

			return $l->getInvalid();

		};

		// Une étape nommée `type` du package garde sa place
		$this->assertEquals(['zzAmount'], $build(fn(\Property $p) => $p->addAfterCheck('type', fn(?int $value): bool => FALSE), '5'));

		// Une chaîne vide vaut NULL pour un nombre, comme sur une colonne
		$this->assertEquals([], $build(fn(\Property $p) => $p->addAfterCheck('positive', fn(?int $value): bool => $value === NULL or $value > 0), ''));

		// Un cast déclaré convertit lui-même la valeur brute : le type des étapes suivantes ne la juge pas
		$this->assertEquals([], $build(fn(\Property $p) => $p
			->replaceCast(function(mixed &$value): bool {
				$value = (int)$value;
				return TRUE;
			})
			->replaceCheck(fn(int $value): bool => $value >= 0), '150.00'));

		// Une étape d'avant le cast juge la valeur brute en premier, sous son propre nom
		$l = new \PropertyList();
		$l->property('zzFlag')
			->addBeforeCast('array', fn(mixed $value): bool => is_array($value) === FALSE)
			->replaceCheck(fn(?bool $value): bool => TRUE);

		new \user\Ban()->build(['zzFlag'], ['zzFlag' => ['x']], $l);
		$this->assertEquals(['zzFlag'], $l->getInvalid());
		$this->assertEquals(['user\\Ban::zzFlag.array'], $l->getInvalidMessages(), 'le refus porte le nom de l\'étape');

	}

}
