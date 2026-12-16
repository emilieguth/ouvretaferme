<?php
namespace structure;

/**
 * Un réglage neuf s'historise-t-il sans que personne ait jugé sa valeur montrable ?
 *
 * La démonstration publique montre `structure\ConfigurationHistory.value` telle quelle
 * (`DemoLib::COPY_PROPERTY_SHOW`), et le dump de sa base commune se télécharge. La colonne est un
 * json libre, désigné par un `field` libre lui aussi : ce qui la borne est la liste des réglages
 * que le code y inscrit, `DemoLib::COPY_HISTORY_FIELD_SHOW`. Rien ne rappelle `Demo.l.php` à qui
 * historisera un réglage de plus, une mention de facture par exemple, dans un autre package.
 *
 * L'inventaire est celui des réglages que le code inscrit, dans tout le dépôt hors tests et hors
 * `.m.php` : chaque `new ConfigurationHistory([… 'field' => …])`, dont le `field` se lit en
 * littéral, dans la liste du `foreach` qui le porte, ou dans le littéral que chaque appelant passe à
 * la méthode qui le reçoit en paramètre. Un `field` qui ne se lit d'aucune de ces façons est refusé
 * aussi : il ne peut pas être jugé.
 *
 * Ses angles morts : une ligne écrite par une requête SQL à la main ou par un `update()` qui
 * changerait `field`, la forme de la valeur elle-même, que seule la raison de la déclaration décrit,
 * et les lignes déjà en base sous un réglage que plus rien n'écrit.
 *
 * Lancement : dev/test package=structure file=DemoHistoryFieldSentinel
 */
class DemoHistoryFieldSentinelTest extends \Test {

	const CONSTRUCTION = '/new\s+\\\\?(?:structure\\\\)?ConfigurationHistory\(\s*\[[^;]*?\'field\'\s*=>\s*([^,\]\s]+)/';

	const ASSIGNMENT = '/\$eConfigurationHistory\w*\[\'field\'\]\s*=[^=]/';

	private array $codes = [];

	/**
	 * @var array<string, string[]> par réglage, les `fichier:ligne` qui l'inscrivent
	 */
	private array $fields = [];

	/**
	 * @var string[] les `fichier:ligne` dont le réglage ne se lit pas dans le code
	 */
	private array $unresolved = [];

	private int $constructions = 0;

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(str_contains($file, '/test/') or str_ends_with($file, '.m.php')) {
				continue;
			}

			$code = file_get_contents($path);

			if(str_contains($code, 'ConfigurationHistory')) {
				$this->codes[$file] = $code;
			}

		}

		foreach($this->codes as $file => $code) {

			preg_match_all(self::CONSTRUCTION, $code, $matches, PREG_OFFSET_CAPTURE);

			foreach($matches[1] as [$expression, $offset]) {

				$this->constructions++;
				$place = $file.':'.self::getLine($code, $offset);

				$fields = $this->resolve($code, $offset, $expression);

				if($fields === NULL) {
					$this->unresolved[] = $place;
					continue;
				}

				foreach($fields as $field) {
					$this->fields[$field][] = $place;
				}

			}

			preg_match_all(self::ASSIGNMENT, $code, $matches, PREG_OFFSET_CAPTURE);

			foreach($matches[0] as [, $offset]) {
				$this->unresolved[] = $file.':'.self::getLine($code, $offset);
			}

		}

	}

	public function testHistorizedFieldIsDeclared(): void {

		$this->assertTrue($this->constructions > 0, 'aucun `new ConfigurationHistory([… \'field\' => …])` dans le dépôt : le relevé ne voit plus les écritures de l\'historique');

		$this->assertEquals(
			[],
			$this->unresolved,
			'réglage historisé dont le nom ne se lit pas dans le code, donc que personne ne peut juger avant qu\'il parte dans la démonstration publique : l\'écrire en littéral, ou dans la liste du foreach qui le porte ('.implode(', ', $this->unresolved).')'
		);

		$new = array_diff_key($this->fields, DemoLib::COPY_HISTORY_FIELD_SHOW);

		$this->assertEquals(
			[],
			array_keys($new),
			'réglage que le code historise et que DemoLib::COPY_HISTORY_FIELD_SHOW ne déclare pas, alors que sa valeur part en clair dans la démonstration publique. Le code fait foi : le déclarer avec ce que sa valeur porte si un visiteur anonyme peut la lire, sinon retirer structure\ConfigurationHistory.value de COPY_PROPERTY_SHOW ('.implode(', ', array_map(fn(string $field) => $field.' en '.implode(' et ', $new[$field]), array_keys($new))).')'
		);

		$stale = array_keys(array_diff_key(DemoLib::COPY_HISTORY_FIELD_SHOW, $this->fields));

		$this->assertEquals(
			[],
			$stale,
			'COPY_HISTORY_FIELD_SHOW déclare un réglage que plus aucun code n\'historise : l\'entrée se retire ('.implode(', ', $stale).')'
		);

		foreach(DemoLib::COPY_HISTORY_FIELD_SHOW as $field => $reason) {
			$this->assertTrue(is_string($reason) and $reason !== '', 'COPY_HISTORY_FIELD_SHOW : '.$field.' ne dit pas ce que sa valeur porte');
		}

	}

	/**
	 * Les réglages que désigne l'expression d'un `'field' =>`, ou NULL quand elle ne se lit pas.
	 *
	 * @return ?string[]
	 */
	private function resolve(string $code, int $offset, string $expression): ?array {

		if(preg_match('/^\'(\w+)\'$/', $expression, $match) === 1) {
			return [$match[1]];
		}

		if(preg_match('/^\$\w+$/', $expression) === 0) {
			return NULL;
		}

		$before = substr($code, 0, $offset);
		$variable = preg_quote($expression, '/');

		$foreach = preg_match_all('/foreach\(\[([^\]]*)\]\s+as\s+'.$variable.'\)/', $before, $loops, PREG_OFFSET_CAPTURE);
		$function = preg_match_all('/function\s+(\w+)\(([^)]*)\)/', $before, $functions, PREG_OFFSET_CAPTURE);

		if($function === 0) {
			return NULL;
		}

		[$parameters, $offsetFunction] = $functions[2][$function - 1];

		// Une boucle ouverte dans la méthode qui construit l'entrée, pas dans une méthode d'avant
		if($foreach > 0 and $loops[1][$foreach - 1][1] > $offsetFunction) {
			return self::getLiterals($loops[1][$foreach - 1][0]);
		}

		$position = NULL;

		foreach(explode(',', $parameters) as $key => $parameter) {
			if(preg_match('/'.$variable.'\b/', $parameter) === 1) {
				$position = $key;
			}
		}

		if($position === NULL) {
			return NULL;
		}

		return $this->getArguments($functions[1][$function - 1][0], $position);

	}

	/**
	 * Les littéraux que les appelants passent à une méthode de `structure\ConfigurationHistoryLib` à la position
	 * donnée, ou NULL dès qu'un appelant y passe autre chose, ou qu'aucun ne l'appelle.
	 *
	 * @return ?string[]
	 */
	private function getArguments(string $method, int $position): ?array {

		$fields = [];
		$calls = 0;

		foreach($this->codes as $code) {

			preg_match_all('/(?:ConfigurationHistoryLib|self)::'.$method.'\(((?:[^,;]+,){'.$position.'})\s*([^,)]+)/', $code, $matches);

			foreach($matches[2] as $argument) {

				$calls++;

				if(preg_match('/^\'(\w+)\'$/', trim($argument), $match) === 0) {
					return NULL;
				}

				$fields[] = $match[1];

			}

		}

		return ($calls > 0) ? array_unique($fields) : NULL;

	}

	/**
	 * @return ?string[]
	 */
	private static function getLiterals(string $list): ?array {

		$fields = [];

		foreach(explode(',', $list) as $item) {

			if(preg_match('/^\'(\w+)\'$/', trim($item), $match) === 0) {
				return NULL;
			}

			$fields[] = $match[1];

		}

		return $fields;

	}

	private static function getLine(string $code, int $offset): int {
		return substr_count($code, "\n", 0, $offset) + 1;
	}

}
?>
