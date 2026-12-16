<?php
namespace dev;

/**
 * La partie portable de Lime ne nomme aucun paquet de l'application, sauf `user`.
 *
 * Une autre application que celle-ci reçoit une copie de cette partie, tirée de `origin/main` par
 * un script qui en écarte ce que `NOT_PORTABLE` déclare. Elle n'a aucun des paquets de
 * l'application : une classe de `main`, de `pdp` ou de `structure` nommée par `core/` ou `util/`
 * casse la copie, et seulement au premier rendu qui passe par la ligne. Celui qui écrit cette ligne
 * travaille dans le cadriciel, sans raison de penser à une copie qui vit ailleurs.
 *
 * `user` reste nommé : le cadriciel type l'utilisateur connecté par `\user\User` et le lit par
 * `\user\ConnectionLib::getOnline()` et `isLogged()`, que l'application qui reçoit la copie fournit
 * dans son propre `user`, réduit.
 *
 * Ce qui est relevé, dans les fichiers PHP et `.yml` de la partie portable : un nom de classe
 * qualifié dont le premier segment est un paquet hors de `PORTABLE`, et le premier argument
 * littéral de `\Asset::…()` et de `\Package::…()`. Ce qui ne l'est pas : un nom de classe assemblé
 * dans une chaîne, et un nom relatif résolu dans l'espace de noms du fichier.
 *
 * Lancement : dev/test package=dev file=FrameworkPortableSentinel
 */
class FrameworkPortableSentinelTest extends SentinelTest {

	const RULE_APPLICATION = 'application';
	const RULE_FRAMEWORK = 'framework';

	/**
	 * Ce que la copie emporte, chemins sous `framework/`.
	 * @var array<string, string>
	 */
	const PORTABLE = [
		'core' => 'le noyau : routage, pages, modules et base de données',
		'util' => 'formulaires, ressources statiques et fonctions communes',
		'session' => 'la session, que la connexion emprunte',
		'language' => 'la traduction de s() et p()',
		'queue' => 'les tâches différées',
		'dev' => 'tests, migrations et outils de développement',
		'lime.php' => 'le point d\'entrée et la signature des routes distantes',
	];

	/**
	 * Ce que la copie laisse, paquets entiers ou chemins à l'intérieur de `PORTABLE`.
	 * @var array<string, string>
	 */
	const NOT_PORTABLE = [
		'api' => 'l\'API externe, que l\'application copiée n\'expose pas',
		'editor' => 'le texte riche, dont l\'application copiée n\'a pas l\'usage',
		'storage' => 'le stockage des médias, lié au paquet media',
		'example' => 'un exemple d\'application, qui n\'est pas une dépendance',
		'*/test/' => 'les tests de cette application, qui montent leur décor avec ses paquets ; la copie a les siens',
		'dev/page/admin/' => 'la page d\'administration, qui assemble les écrans de main et de api',
		'dev/view/admin/' => 'la vue de cette page',
		'dev/page/apiDoc.p.php' => 'la documentation de l\'API, qui suit api',
		'dev/page/apiTest.p.php' => 'les essais de l\'API, qui suivent api',
		'dev/lib/ApiDoc.l.php' => 'la documentation de l\'API, qui suit api',
	];

	const TOLERATED = [
		'user' => 'l\'utilisateur connecté, typé \user\User et lu par ConnectionLib::getOnline() et isLogged() ; l\'application copiée fournit les trois',
	];

	/**
	 * Paquets de l'application nommés par la partie portable : aucun.
	 * @var array<string, int>
	 */
	const APPLICATION = [];

	/**
	 * Paquets de Lime non copiés nommés par la partie portable, sur un chemin que la copie ne parcourt pas.
	 * @var array<string, int>
	 */
	const FRAMEWORK = [
		// Ne se charge que par `ApiRoute`, qu'aucune page de la copie ne déclare
		'framework/core/Api.php' => 70,
		// Ne s'emprunte que pour une propriété de type editor, qu'aucun module de la copie ne déclare
		'framework/core/Data.php' => 1,
		'framework/util/ui/Form.u.php' => 2,
	];

	public function init(): void {

		$packages = \Package::getList();

		foreach(SentinelLib::getFiles('') as $file => $path) {

			if(
				$this->isPortable($file) === FALSE or
				(str_ends_with($file, '.php') or str_ends_with($file, '.yml')) === FALSE
			) {
				continue;
			}

			$code = file_get_contents($path);

			$names = str_ends_with($file, '.php') ? self::scanPhp($code) : self::scanYml($code);

			foreach($names as [$package, $line]) {

				if(
					array_key_exists($package, $packages) === FALSE or
					array_key_exists($package, self::TOLERATED) or
					array_key_exists($package, self::PORTABLE)
				) {
					continue;
				}

				$rule = ($packages[$package] === 'framework') ? self::RULE_FRAMEWORK : self::RULE_APPLICATION;

				$this->addFound($rule, $file, [$line]);

			}

		}

	}

	public function testThePortablePartNamesNoApplicationPackage(): void {
		$this->assertRatchet(self::RULE_APPLICATION, self::APPLICATION, 'la partie portable de Lime nomme un paquet de l\'application autre que user : faire passer la valeur par l\'appelant, ou émettre un événement auquel un observateur de l\'application répond, sur le modèle de FormUi::asteriskInfo()');
	}

	public function testThePortablePartNamesNoOtherPackageOfLime(): void {
		$this->assertRatchet(self::RULE_FRAMEWORK, self::FRAMEWORK, 'la partie portable de Lime nomme un paquet de Lime que la copie n\'emporte pas : remplacer la référence par un crochet \Closure posé par ce paquet');
	}

	/** Un paquet de Lime neuf se range d'un côté ou de l'autre, sinon la copie le prend ou le laisse sans que personne l'ait décidé. */
	public function testEveryPackageOfLimeIsDeclared(): void {

		$undeclared = [];

		foreach(\Package::getList() as $package => $app) {

			if(
				$app === 'framework' and
				array_key_exists($package, self::PORTABLE) === FALSE and
				array_key_exists($package, self::NOT_PORTABLE) === FALSE
			) {
				$undeclared[] = $package;
			}

		}

		$this->assertEquals([], $undeclared, 'paquet de Lime ni dans PORTABLE ni dans NOT_PORTABLE de framework/dev/test/FrameworkPortableSentinel.t.php, l\'y déclarer avec sa raison : '.implode(', ', $undeclared));

	}

	public function testEveryDeclaredPathExists(): void {

		$missing = [];

		foreach(array_keys(self::PORTABLE + self::NOT_PORTABLE) as $path) {

			// La copie publiée n'a plus ce que l'export retire, l'administration comprise : le chemin reste vrai dans le dépôt de l'équipe.
			if(glob(SentinelLib::getRoot().'/framework/'.rtrim($path, '/')) === [] and SentinelLib::isRemovedByExport('framework/'.$path) === FALSE) {
				$missing[] = $path;
			}

		}

		$this->assertEquals([], $missing, 'chemin déclaré absent de framework/, le retirer de la déclaration : '.implode(', ', $missing));

	}

	private function isPortable(string $file): bool {

		if(str_starts_with($file, 'framework/') === FALSE) {
			return FALSE;
		}

		$relative = substr($file, strlen('framework/'));

		foreach(array_keys(self::NOT_PORTABLE) as $path) {

			if(
				fnmatch($path.'*', $relative) or
				fnmatch($path, $relative)
			) {
				return FALSE;
			}

		}

		foreach(array_keys(self::PORTABLE) as $path) {

			if(
				$relative === $path or
				str_starts_with($relative, $path.'/')
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Les paquets nommés par un fichier PHP, avec leur ligne.
	 *
	 * @return array<int, array{0: string, 1: int}>
	 */
	private static function scanPhp(string $code): array {

		$tokens = SentinelLib::getTokens($code);
		$names = [];

		foreach($tokens as $position => [$type, $text, $line]) {

			if(
				in_array($type, [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], TRUE) and
				($tokens[$position - 1][0] ?? NULL) !== T_NAMESPACE and
				str_contains(ltrim($text, '\\'), '\\')
			) {
				$names[] = [explode('\\', ltrim($text, '\\'))[0], $line];
			}

			if(
				in_array(ltrim($text, '\\'), ['Asset', 'Package'], TRUE) and
				($tokens[$position + 1][0] ?? NULL) === T_DOUBLE_COLON and
				($tokens[$position + 3][1] ?? NULL) === '(' and
				($tokens[$position + 4][0] ?? NULL) === T_CONSTANT_ENCAPSED_STRING
			) {
				$names[] = [trim($tokens[$position + 4][1], '\'"'), $tokens[$position + 4][2]];
			}

		}

		return $names;

	}

	/**
	 * Les paquets nommés par un type d'élément dans un `.yml`, avec leur ligne.
	 *
	 * @return array<int, array{0: string, 1: int}>
	 */
	private static function scanYml(string $code): array {

		$names = [];

		foreach(explode("\n", $code) as $index => $line) {

			preg_match_all('/(?<![A-Za-z0-9_\\\\])\\\\?([a-z][A-Za-z0-9]*)\\\\[A-Z]/', $line, $matches);

			foreach($matches[1] as $package) {
				$names[] = [$package, $index + 1];
			}

		}

		return $names;

	}

}
?>
