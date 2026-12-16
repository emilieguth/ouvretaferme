<?php
namespace structure;

/**
 * Les écritures des tables de réglages servies par `structure\ConfLib`, qui n'oublient pas le mémo.
 *
 * `getByStructure()` garde une instance par structure et par processus, et seul le Lib sait qu'il
 * écrit : une écriture qui ne l'oublie pas laisse le reste de la requête, ou toute la boucle d'un
 * `StructureLib::runAll()`, lire la valeur d'avant. Les `create()`, `update()` et `delete()` du trait
 * oublient seuls ; ce que la sentinelle relève, c'est une méthode qui écrit par le modèle, ou par le
 * Crud généré (`parent::`), sans appeler `forget()` ni `forgetAll()`.
 *
 * L'inventaire est celui des méthodes, dans tout le dépôt hors tests, qui écrivent ainsi sans
 * oublier. Une entrée se déclare avec la raison pour laquelle le mémo ne peut pas être périmé, et se
 * retire en ajoutant l'oubli. Le modèle se reconnaît par `Xxx::model()`, par `new XxxModel()` et par une
 * variable de la méthode qui reçoit l'un des deux ; une requête SQL écrite à la main n'est pas vue.
 */
class ConfForgetSentinelTest extends \dev\SentinelTest {

	const DECLARED = [];

	const WRITES = ['update', 'insert', 'delete'];

	public function init() {

		$modules = [];
		$files = \dev\SentinelLib::getFiles('.php');

		foreach($files as $file => $path) {

			if(str_ends_with($file, '.l.php') === FALSE) {
				continue;
			}

			$code = file_get_contents($path);

			if(preg_match('/^\s*use \\\\?(structure\\\\)?ConfLib;/m', $code) === 0) {
				continue;
			}

			$tokens = \dev\SentinelLib::getTokens($code);

			foreach($tokens as $i => [$type]) {
				if($type === T_CLASS) {
					$modules[] = \dev\SentinelLib::getNamespace($tokens).'\\'.substr($tokens[$i + 1][1], 0, -strlen('Lib'));
				}
			}

		}

		$this->assertTrue($modules !== [], 'aucun Lib n\'emploie structure\ConfLib : le relevé ne voit plus le trait');

		foreach($files as $file => $path) {

			if(str_contains($file, '/test/') or str_ends_with($file, '.m.php')) {
				continue;
			}

			foreach(self::findUnforgotten(\dev\SentinelLib::getTokens(file_get_contents($path)), $modules) as $method => $line) {
				$this->addFoundKey('confForget', $file, $method, $line);
			}

		}

	}

	public function testDeclared(): void {
		$this->assertDeclared('confForget', self::DECLARED, 'écriture d\'une table de réglages qui n\'oublie pas le mémo de getByStructure() : appeler XxxLib::forget($eStructure) après l\'écriture, ou XxxLib::forgetAll() pour une écriture de masse');
	}

	/**
	 * Les méthodes qui écrivent l'un des modules sans appeler `forget()` ni `forgetAll()`, par nom,
	 * avec la ligne de la première écriture.
	 *
	 * @param string[] $modules les modules servis par le trait, avec leur espace de noms
	 * @return array<string, int>
	 */
	private static function findUnforgotten(array $tokens, array $modules): array {

		$namespace = \dev\SentinelLib::getNamespace($tokens);
		$isConfLib = in_array($namespace.'\\'.self::getClassStem($tokens), $modules, TRUE);

		$found = [];
		$count = count($tokens);

		for($i = 0; $i < $count; $i++) {

			if($tokens[$i][0] !== T_FUNCTION or $tokens[$i + 1][0] !== T_STRING) {
				continue;
			}

			$method = $tokens[$i + 1][1];

			for($open = $i; $open < $count and $tokens[$open][0] !== '{' and $tokens[$open][0] !== ';'; $open++);

			if($open === $count or $tokens[$open][0] === ';') {
				continue;
			}

			$close = \dev\SentinelLib::getClosing($tokens, $open);

			$write = NULL;
			$forgets = FALSE;
			$variables = [];

			for($j = $open; $j < $close; $j++) {

				[$type, $text, $line] = $tokens[$j];

				if($type === T_STRING and ($text === 'forget' or $text === 'forgetAll') and $tokens[$j + 1][0] === '(') {
					$forgets = TRUE;
				}

				$model = self::getModel($tokens, $j, $namespace, $modules);

				if($model !== NULL and $j >= 2 and $tokens[$j - 1][0] === '=' and $tokens[$j - 2][0] === T_VARIABLE) {
					$variables[] = $tokens[$j - 2][1];
				}

				if($write !== NULL) {
					continue;
				}

				if(
					$isConfLib and
					$type === T_STRING and $text === 'parent' and
					in_array($tokens[$j + 2][1] ?? '', ['create', 'update', 'updateCollection', 'delete'], TRUE)
				) {
					$write = $line;
				} else if(
					($model !== NULL or ($type === T_VARIABLE and in_array($text, $variables, TRUE) and ($tokens[$j + 1][0] ?? NULL) !== '=')) and
					self::writesBeforeEnd($tokens, $j, $close)
				) {
					$write = $line;
				}

			}

			if($write !== NULL and $forgets === FALSE) {
				$found[$method] = $write;
			}

			$i = $close;

		}

		return $found;

	}

	/**
	 * Le nom du module que désigne le Lib d'un fichier (`ConfigurationLib` donne `Configuration`),
	 * ou une chaîne vide hors d'un Lib.
	 */
	private static function getClassStem(array $tokens): string {

		foreach($tokens as $i => [$type]) {
			if($type === T_CLASS and str_ends_with($tokens[$i + 1][1], 'Lib')) {
				return substr($tokens[$i + 1][1], 0, -strlen('Lib'));
			}
		}

		return '';

	}

	/**
	 * Le module servi par le trait que désigne le jeton en `$position`, par `Xxx::model()` ou par
	 * `new XxxModel()`, ou NULL.
	 */
	private static function getModel(array $tokens, int $position, string $namespace, array $modules): ?string {

		[$type, $text] = $tokens[$position];

		if(($tokens[$position + 2][1] ?? '') === 'model' and ($tokens[$position + 1][0] ?? NULL) === T_DOUBLE_COLON) {
			$module = self::resolve($type, $text, $namespace);
		} else if($type === T_NEW and str_ends_with($tokens[$position + 1][1] ?? '', 'Model')) {
			$module = substr((string)self::resolve($tokens[$position + 1][0], $tokens[$position + 1][1], $namespace), 0, -strlen('Model'));
		} else {
			return NULL;
		}

		return in_array($module, $modules, TRUE) ? $module : NULL;

	}

	private static function resolve(int|string $type, string $text, string $namespace): ?string {

		return match($type) {
			T_NAME_FULLY_QUALIFIED => ltrim($text, '\\'),
			T_STRING, T_NAME_QUALIFIED => $namespace.'\\'.$text,
			default => NULL
		};

	}

	// La chaîne d'une requête se termine au point-virgule : une écriture y figure comme `->update(`
	private static function writesBeforeEnd(array $tokens, int $position, int $close): bool {

		for($k = $position; $k < $close and $tokens[$k][0] !== ';'; $k++) {
			if($tokens[$k][0] === T_OBJECT_OPERATOR and in_array($tokens[$k + 1][1], self::WRITES, TRUE) and $tokens[$k + 2][0] === '(') {
				return TRUE;
			}
		}

		return FALSE;

	}

	public function testDetector(): void {

		$code = <<<'PHP'
<?php
namespace structure;

class FeatureLib {

	public static function forgotten(Structure $eStructure): void {
		Feature::model()
			->whereStructure($eStructure)
			->update(['hasStock' => TRUE]);
	}

	public static function forgets(Structure $eStructure): void {
		Feature::model()->whereStructure($eStructure)->delete();
		self::forget($eStructure);
	}

	public static function reads(Structure $eStructure): Feature {
		return Feature::model()->select(['id'])->whereStructure($eStructure)->get();
	}

	public static function crud(Feature $e): void {
		parent::update($e, ['hasStock']);
	}

	public static function other(): void {
		\selling\Sale::model()->update(['x' => 1]);
	}

	public static function variable(int $structure): void {
		$mFeature = Feature::model();
		$eFeature = $mFeature->select(['id'])->whereStructure($structure)->get();
		$mFeature->select(['hasStock'])->update($eFeature);
	}

	public static function created(int $structure): void {
		new FeatureModel()->whereStructure($structure)->delete();
	}

}
PHP;

		$found = self::findUnforgotten(\dev\SentinelLib::getTokens($code), ['structure\Feature']);

		$this->assertEquals(['forgotten' => 7, 'crud' => 22, 'variable' => 32, 'created' => 36], $found, 'le détecteur relève l\'écriture par le modèle et par le Crud sans oubli, et laisse passer l\'oubli, la lecture et un autre module ; le modèle se suit dans une variable et par new XxxModel()');

		$this->assertEquals(['outside' => 5], self::findUnforgotten(\dev\SentinelLib::getTokens(<<<'PHP'
<?php
namespace demo;

class DemoLib {
	public static function outside(): void { \structure\Feature::model()->whereStructure(1)->update(['hasPdp' => FALSE]); }
	public static function crud(\structure\Feature $e): void { parent::update($e, ['hasPdp']); }
}
PHP), ['structure\Feature']), 'hors du Lib, seul le modèle qualifié compte, un parent:: ne désigne pas le Crud du module');

	}

}
?>
