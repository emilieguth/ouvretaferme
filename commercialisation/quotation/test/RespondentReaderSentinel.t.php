<?php
namespace quotation;

/**
 * Inventaire des fichiers qui lisent ou écrivent `quotation\Respondent` par son modèle, hors de son module et des
 * tests.
 *
 * Les lignes de `Respondent` nomment, pour toutes les structures d'une date, celles qui ont répondu à un relevé de
 * prix de la mercuriale. Seuls leurs comptes, agrégés par secteur, par région ou par date, sortent du package : une
 * structure ne s'y lit jamais. Ce qui tient cet anonymat est la liste de ceux qui lisent la table, et un lecteur
 * neuf n'est signalé que par ce test. `internal/aggregate/test/AnonymitySentinel.t.php` ne juge que ce que les
 * agrégats rendent, pas qui lit cette table.
 *
 * Un lecteur neuf se déclare dans DECLARED avec ce qu'il rend.
 */
class RespondentReaderSentinelTest extends \dev\SentinelTest {

	const DECLARED = [
		'commercialisation/quotation/lib/Pdf.l.php:quotation\\Respondent' => 'PdfLib, les comptes de répondants du PDF des résultats, par secteur et par date, jamais une structure',
		'commercialisation/quotation/lib/Reference.l.php:quotation\\Respondent' => 'ReferenceLib, seul écrivain : quotation/cron/reference efface puis réécrit les répondants de toutes les structures d\'une date',
		'commercialisation/quotation/lib/Region.l.php:quotation\\Respondent' => 'RegionLib, les comptes de répondants par région des résultats, jamais une structure',
		'commercialisation/quotation/lib/Result.l.php:quotation\\Respondent' => 'ResultLib::getRespondents(), les comptes de répondants de la page des résultats, jamais une structure',
	];

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(
				$file === 'commercialisation/quotation/module/Respondent.m.php' or
				str_contains($file, '/test/')
			) {
				continue;
			}

			foreach(self::findModels(file_get_contents($path)) as $class => $line) {

				if($class === 'quotation\\Respondent') {
					$this->addFoundKey('respondent', $file, $class, $line);
				}

			}

		}

	}

	/**
	 * Les classes que le code atteint par `X::model()`, `new XModel()` ou `XLib::`, avec la ligne du premier appel,
	 * résolues sur l'espace de noms du fichier quand elles s'écrivent sans `\` de tête.
	 *
	 * Angle mort : une classe nommée par une variable, que `DynamicCallSentinel` refuse ailleurs.
	 *
	 * @return array<string, int>
	 */
	private static function findModels(string $code): array {

		$namespace = (preg_match('#^namespace ([\w\\\\]+);#m', $code, $match) === 1) ? $match[1] : '';

		$found = [];

		if(preg_match_all('#(\\\\?[A-Za-z_][\w\\\\]*)::model\(\)|new (\\\\?[A-Za-z_][\w\\\\]*)Model\(|(\\\\?[A-Za-z_][\w\\\\]*)Lib::#', $code, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === 0) {
			return [];
		}

		foreach($matches as $groups) {

			[$class, $offset] = array_values(array_filter(array_slice($groups, 1), fn(array $group) => $group[1] !== -1 and $group[0] !== ''))[0];

			$class = str_starts_with($class, '\\') ?
				substr($class, 1) :
				(($namespace === '') ? $class : $namespace.'\\'.$class);

			$found[$class] ??= substr_count(substr($code, 0, $offset), "\n") + 1;

		}

		return $found;

	}

	public function testDetector(): void {

		$this->assertEquals(['quotation\\Respondent' => 4], self::findModels("<?php\nnamespace quotation;\n\nRespondent::model()\n\t->get();"), 'nom court dans le package');
		$this->assertEquals(['quotation\\Respondent' => 3], self::findModels("<?php\nnamespace selling;\n\\quotation\\Respondent::model()->get();"), 'nom complet hors du package');
		$this->assertEquals(['selling\\Respondent' => 3], self::findModels("<?php\nnamespace selling;\nRespondent::model()->get();"), 'homonyme d\'un autre package');
		$this->assertEquals(['quotation\\Respondent' => 3], self::findModels("<?php\nnamespace selling;\nnew \\quotation\\RespondentModel()->get();"), 'modèle instancié');
		$this->assertEquals(['quotation\\Respondent' => 3], self::findModels("<?php\nnamespace quotation;\nRespondentLib::create(\$e);"), 'classe Crud du module');

	}

	public function testDeclared(): void {
		$this->assertDeclared('respondent', self::DECLARED, 'fichier qui lit ou écrit quotation\\Respondent, dont seuls les comptes agrégés sortent : le déclarer dans DECLARED avec ce qu\'il rend');
	}

}
?>
