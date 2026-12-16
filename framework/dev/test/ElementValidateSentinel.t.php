<?php
namespace dev;

/**
 * L'élément qu'une route générique de `ModulePage` charge par son id posté est confronté à la liste
 * de contrôles de la route.
 *
 * Le contrat vaut pour celui qui n'a aucune raison de lire ce fichier : il ajoutera une route au
 * cadriciel, des mois plus tard, en recopiant sa voisine. Une route générique sert d'un coup toutes
 * les pages qui l'appellent — 36 pour `quick()` — donc l'oubli s'y démultiplie, et il ne se voit
 * nulle part : la page qui l'emploie croit que le cadriciel la protège.
 *
 * `quick()` portait la paire habituelle. `/doQuick`, qui écrit, validait ; `/quick`, qui **rend** le
 * champ prérempli, ne validait pas. Un `POST` sans compte rendait donc la valeur de n'importe quelle
 * ligne du parc, `proAccountNumber` compris, sur les 36 modules concernés — dont un qui déclarait
 * pourtant `canUpdateAccounting` pour ses numéros de compte, appliqué au seul enregistrement.
 *
 * Le critère est l'ellipse. Un `->validate()` nu ne vérifie que l'existence
 * (`framework/core/Data.php`) ; seul `->validate(...$validate)` confronte l'élément aux `can*` et
 * `accept*` de la route, et c'est lui, précisément, que `/quick` n'avait pas. La sentinelle exige
 * donc que la variable qui reçoit le chargement porte, dans la même fonction, un `validate` suivi de
 * `...`.
 *
 * Elle ne dit rien des `getById(POST(…))` des pages, dont 165 sur 295 n'ont pas de `validate` sur
 * leur ligne : la plupart chargent un élément de filtre qu'aucun droit ne concerne, et un inventaire
 * à ce périmètre ne serait fait que d'entrées fausses. Le contrat porte sur le cadriciel, où le
 * chargement est celui de l'élément principal de la route.
 *
 * Lancement : dev/test package=dev file=ElementValidateSentinel
 */
class ElementValidateSentinelTest extends SentinelTest {

	/** Ce par quoi une route charge son élément ou sa collection, faute de rappel `getElement()`. */
	const ACCESSORS = ['getById', 'getByIds'];

	/** Les jetons qui composent une cible d'affectation : `$e`, `$data->e`. */
	const FRAGMENT = [T_VARIABLE, T_OBJECT_OPERATOR, T_STRING];

	/** Ce qui peut se glisser entre une accolade ouvrante et le `function` dont elle ouvre le corps. */
	const SIGNATURE = [T_USE, T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE, T_ARRAY, T_STATIC, ':', '?', '|'];

	const UNVALIDATED = [];

	/**
	 * L'inventaire des chargements que la sentinelle reconnaît, relevé le 2026-09-21 : huit éléments
	 * et deux collections, tous dans les routes génériques de `ModulePage`.
	 *
	 * Il est là parce qu'une règle que rien n'enfreint est indiscernable d'un détecteur devenu
	 * aveugle. Le jour où la forme du chargement change, `UNVALIDATED` resterait vide et la règle
	 * verte pour cette raison ; l'inventaire, lui, tombe. Une route ajoutée ou retirée le fait tomber
	 * aussi, et c'est voulu : elle se compte ici en même temps qu'elle s'écrit.
	 */
	const LOADED = ['framework/core/Module.php' => 10];

	public function init() {

		foreach($this->getPhpTokens(self::ACCESSORS) as $file => $tokens) {

			$loads = self::findLoads($tokens);

			$this->addFound('loaded', $file, array_column($loads, 'line'));
			$this->addFound('unvalidated', $file, array_column(array_filter($loads, fn($load) => $load['validated'] === FALSE), 'line'));

		}

	}

	public function testUnvalidatedElement(): void {

		$this->assertRatchet('unvalidated', self::UNVALIDATED, 'élément chargé par une route générique sans être confronté à ses contrôles');

	}

	public function testLoadInventory(): void {

		$this->assertRatchet('loaded', self::LOADED, 'chargement d\'élément par une route générique');

	}

	/** Le détecteur trouve chaque route qui ne valide pas, et laisse passer ses voisines légitimes. */
	public function testScannerFindsUnvalidated(): void {

		$lines = array_column(array_filter(self::findLoads(SentinelLib::getTokens(<<<'PHP'
			<?php
			class Fixture {
				public function routes() {
					$this->post('quick', function($data) use($validate) {
						$data->e = ($this->module.'Lib')::getById(POST('id', '?int'));
						$data->e->validate();
						throw new ViewAction($data);
					});
					$this->post('doQuick', function($data) use($validate) {
						$data->e = ($this->module.'Lib')::getById(POST('id', '?int'));
						$data->e->validate();
						$data->e->validate(...$validate($property));
					});
					$this->post('update', function($data) use($validate) {
						$e = ($this->module.'Lib')::getById(POST('id', '?int'));
						$e->validate(...$validate);
					});
					$this->post('collection', function($data) use($validate) {
						$c = ($this->module.'Lib')::getByIds(POST('ids', 'array'));
						$c->validate(...$validate);
					});
					$this->post('sibling', function($data) use($validate) {
						$e = ($this->module.'Lib')::getById(POST('id', '?int'));
						$eOther->validate(...$validate);
					});
				}
				private function elementCallback($validate) {
					return function($data) use($validate) {
						$e = ($this->module.'Lib')::getById(INPUT('id', '?int'));
						$e->validate(...$validate);
					};
				}
				public function neighbours() {
					$eCustomer = \selling\CustomerLib::getById(POST('id', '?int'));
					$eCustomer->validate();
				}
			}
			PHP)), fn($load) => $load['validated'] === FALSE), 'line');

		$this->assertEquals([5, 23], $lines, 'la route qui ne valide pas et celle qui valide une autre variable sont trouvées, rien d\'autre');

	}

	/** Le détecteur reconnaît chaque chargement, validé ou non, et rien qui n'en soit un. */
	public function testScannerCountsLoads(): void {

		$lines = array_column(self::findLoads(SentinelLib::getTokens(<<<'PHP'
			<?php
			class Fixture {
				public function routes($validate) {
					$this->post('update', function($data) use($validate) {
						$e = ($this->module.'Lib')::getById(POST('id', '?int'));
						$e->validate(...$validate);
					});
					$this->post('collection', function($data) use($validate) {
						$c = ($this->module.'Lib')::getByIds(POST('ids', 'array'));
						$c->validate(...$validate);
					});
					$eCustomer = \selling\CustomerLib::getById(POST('id', '?int'));
					$eProduct = ProductLib::getById(POST('id', '?int'));
				}
			}
			PHP)), 'line');

		$this->assertEquals([5, 9], $lines, 'seuls les chargements par le Lib du module sont comptés');

	}

	/**
	 * Chaque chargement d'élément par le Lib du module, avec sa ligne et son sort.
	 *
	 * @return array<int, array{line: int, validated: bool}>
	 */
	private static function findLoads(array $tokens): array {

		$loads = [];
		$count = count($tokens);

		for($i = 1; $i < $count - 2; $i++) {

			if(
				$tokens[$i][0] !== T_DOUBLE_COLON or
				in_array($tokens[$i + 1][1], self::ACCESSORS, TRUE) === FALSE or
				$tokens[$i + 2][0] !== '(' or
				self::isModuleLib($tokens, $i - 1) === FALSE
			) {
				continue;
			}

			$scope = self::getEnclosingFunction($tokens, $i);
			$target = self::getTarget($tokens, $i);

			$loads[] = [
				'line' => $tokens[$i + 1][2],
				'validated' => ($scope !== NULL and $target !== NULL and self::isValidated($tokens, $scope[0], $scope[1], $target)),
			];

		}

		return $loads;

	}

	/** `($this->module.'Lib')::`, la seule façon dont une route générique nomme le Lib de son module. */
	private static function isModuleLib(array $tokens, int $position): bool {

		if($tokens[$position][0] !== ')') {
			return FALSE;
		}

		$open = self::getOpening($tokens, $position);
		$texts = array_column(array_slice($tokens, $open, $position - $open + 1), 1);

		return (in_array('$this', $texts, TRUE) and in_array('module', $texts, TRUE));

	}

	/** La position du jeton qui ouvre la parenthèse, le crochet ou l'accolade fermé en `$position`. */
	private static function getOpening(array $tokens, int $position): int {

		$depth = 0;

		for($i = $position; $i >= 0; $i--) {

			$type = $tokens[$i][0];

			if($type === ')' or $type === ']' or $type === '}') {

				$depth++;

			} else if($type === '(' or $type === '[' or $type === '{') {

				$depth--;

				if($depth === 0) {
					return $i;
				}

			}

		}

		return 0;

	}

	/**
	 * Les bornes du corps de la fonction qui contient la position, closure comprise, en traversant
	 * les blocs intermédiaires : le chargement est écrit dans le `if` qui suit le rappel d'élément.
	 *
	 * @return array{0: int, 1: int}|null
	 */
	private static function getEnclosingFunction(array $tokens, int $position): ?array {

		$depth = 0;

		for($i = $position; $i >= 0; $i--) {

			$type = $tokens[$i][0];

			if($type === '}') {

				$depth++;

			} else if($type === '{') {

				if($depth > 0) {
					$depth--;
				} else if(self::isFunctionBody($tokens, $i)) {
					return [$i, SentinelLib::getClosing($tokens, $i)];
				}

			}

		}

		return NULL;

	}

	private static function isFunctionBody(array $tokens, int $open): bool {

		for($i = $open - 1; $i >= 0; $i--) {

			$type = $tokens[$i][0];

			if($type === ')') {
				$i = self::getOpening($tokens, $i);
			} else if($type === T_FUNCTION or $type === T_FN) {
				return TRUE;
			} else if(in_array($type, self::SIGNATURE, TRUE) === FALSE) {
				return FALSE;
			}

		}

		return FALSE;

	}

	/**
	 * La variable qui reçoit le chargement, en jetons : `$e`, ou `$data`, `->`, `e`.
	 *
	 * @return string[]|null
	 */
	private static function getTarget(array $tokens, int $position): ?array {

		$assignment = NULL;

		for($i = $position; $i >= 0; $i--) {

			$type = $tokens[$i][0];

			if($type === ';' or $type === '{' or $type === '}') {
				break;
			}

			if($type === '=') {
				$assignment = $i;
			}

		}

		if($assignment === NULL) {
			return NULL;
		}

		$start = $assignment;

		while($start > 0 and in_array($tokens[$start - 1][0], self::FRAGMENT, TRUE)) {
			$start--;
		}

		return ($start === $assignment) ? NULL : array_column(array_slice($tokens, $start, $assignment - $start), 1);

	}

	/** @param string[] $target */
	private static function isValidated(array $tokens, int $from, int $to, array $target): bool {

		$length = count($target);

		for($i = $from; $i <= $to - $length - 3; $i++) {

			if(
				array_column(array_slice($tokens, $i, $length), 1) === $target and
				$tokens[$i + $length][0] === T_OBJECT_OPERATOR and
				$tokens[$i + $length + 1][1] === 'validate' and
				$tokens[$i + $length + 2][0] === '(' and
				$tokens[$i + $length + 3][0] === T_ELLIPSIS
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

}
?>
