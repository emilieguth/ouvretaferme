<?php
namespace dev;

/**
 * Piège de .claude/rules/code.md : une `Collection` n'a qu'un curseur, celui de l'`ArrayIterator` qu'elle étend.
 *
 * Un `foreach($cPlant)` posé dans un `foreach($cPlant)` le partage avec la boucle extérieure, qui
 * s'arrête à la fin de l'intérieure : 3 tours au lieu de 9 sur trois éléments. Les méthodes de
 * `Collection` qui parcourent `$this` font de même depuis le corps de la boucle : `getIds()`,
 * `getColumn()`, `map()`, `sum()` ou `last()` l'arrêtent après un tour, et `first()`, qui rembobine,
 * la fait tourner sans fin (mesuré le 2026-09-24). Un tableau n'est pas concerné, `foreach` en
 * parcourt une copie.
 *
 * Une fonction qui reçoit la collection depuis le corps de la boucle et la parcourt fait de même :
 * `PlotUi::hasNamedPlots($eZone['cPlot'])`, appelée dans `foreach($eZone['cPlot'] …)`, s'arrêtait
 * au premier jardin nommé et faisait tourner la vue sans fin (production/series/view/place.v.php,
 * corrigé par 445d82891). La sentinelle relève donc aussi la collection de la boucle passée telle
 * quelle en argument d'un appel, sans suivre la fonction appelée : chaque appel légitime se déclare
 * avec ce qui prouve qu'elle ne la parcourt pas.
 *
 * Ce que la sentinelle ne voit pas : la collection passée sous un autre nom (affectée à une autre
 * variable, ou dans un tableau) ou par `...`, l'appel dynamique (`$fn($cPlot)`), l'appel écrit
 * dans l'en-tête d'un `foreach` imbriqué, et une fonction déclarée qui se met plus tard à parcourir
 * la collection : sa déclaration reste verte.
 *
 * Lancement : dev/test package=dev file=CollectionCursorSentinel
 */
class CollectionCursorSentinelTest extends SentinelTest {

	const RULE = 'cursor';

	const RULE_ARGUMENT = 'argument';

	/**
	 * Les parcours imbriqués légitimes, par fichier.
	 */
	const DECLARED = [
		// La boucle intérieure est suivie d'un return : l'extérieure ne reprend jamais.
		'base/structure/ui/Profile.u.php' => 1,
		// next() lit la vente qui suit la vente courante, et la boucle s'achève par un return.
		'commercialisation/selling/lib/Preparation.l.php' => 1,
	];

	/**
	 * Les appels qui reçoivent la collection depuis sa propre boucle sans la parcourir, par
	 * `<fichier>:<fonction>(<collection>)`.
	 */
	const DECLARED_ARGUMENT = [
		'accounting/bank/ui/Reconciliation.u.php:getDocumentRow($cElement)' => 'getDocumentRow() ne fait que la passer à PaymentTransactionUi::getSinglePaymentMethodName(), qui n\'en lit que count()',
		'accounting/bank/ui/Reconciliation.u.php:getDocumentRow($cElementCreditNote)' => 'getDocumentRow() ne fait que la passer à PaymentTransactionUi::getSinglePaymentMethodName(), qui n\'en lit que count()',
		'accounting/financialYear/lib/Fec.l.php:extractJournal($cOperation)' => 'extractJournal() n\'en lit que find() sans depth, qui parcourt un clone, avec son propre curseur',
	];

	/**
	 * Les fonctions natives qui reçoivent une collection sans déplacer son curseur.
	 */
	const COUNTING = ['count', 'sizeof'];

	/**
	 * Les méthodes de `ArrayIterator` qui déplacent le curseur, auxquelles s'ajoutent celles de
	 * `Collection` qui les appellent.
	 */
	const ITERATOR = ['rewind', 'next', 'seek'];

	public function init(): void {

		$methods = self::getMovingMethods();

		foreach($this->getPhpTokens() as $file => $tokens) {

			['cursor' => $lines, 'argument' => $arguments] = $this->scan($tokens, $methods);

			$this->addFound(self::RULE, $file, $lines);

			foreach($arguments as $call => $line) {
				$this->addFoundKey(self::RULE_ARGUMENT, $file, $call, $line);
			}

		}

	}

	/**
	 * Les méthodes de `Collection` dont le corps parcourt `$this`, ou appelle une méthode qui le fait.
	 *
	 * @return string[]
	 */
	public static function getMovingMethods(): array {

		$reflection = new \ReflectionClass(\Collection::class);
		$lines = file($reflection->getFileName());
		$bodies = [];

		foreach($reflection->getMethods() as $method) {

			if($method->getDeclaringClass()->getName() === \Collection::class) {
				$bodies[$method->getName()] = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
			}

		}

		$moving = self::ITERATOR;

		foreach($bodies as $name => $body) {

			if(preg_match('/foreach\(\$this\b/', $body)) {
				$moving[] = $name;
			}

		}

		do {

			$added = FALSE;

			foreach($bodies as $name => $body) {

				if(in_array($name, $moving, TRUE)) {
					continue;
				}

				if(preg_match('/\$this->('.implode('|', $moving).')\(/', $body)) {
					$moving[] = $name;
					$added = TRUE;
				}

			}

		} while($added);

		sort($moving);

		return $moving;

	}

	/**
	 * Sous `cursor`, les lignes où une collection déjà parcourue est reparcourue, ou reçoit un appel
	 * qui déplace son curseur. Sous `argument`, les appels qui la reçoivent depuis sa propre boucle,
	 * par `<fonction>(<collection>)`, numérotés à partir du second dans le même fichier.
	 *
	 * Une collection se reconnaît à son nom (`$cPlant`, `$eSeries['cCultivation']`,
	 * `$this->cPlant`) : un tableau parcouru deux fois ne partage rien.
	 *
	 * @param array<int, array{0: int|string, 1: string, 2: int}> $tokens
	 * @param string[] $methods
	 * @return array{cursor: int[], argument: array<string, int>}
	 */
	public function scan(array $tokens, array $methods): array {

		$lines = [];
		$arguments = [];
		$loops = [];
		$depth = 0;
		$count = count($tokens);

		for($i = 0; $i < $count; $i++) {

			[$type, $text, $line] = $tokens[$i];

			if($text === '{' or $type === T_CURLY_OPEN or $type === T_DOLLAR_OPEN_CURLY_BRACES) {
				$depth++;
				continue;
			}

			if($text === '}') {

				while($loops and end($loops)['depth'] === $depth) {
					array_pop($loops);
				}

				$depth--;
				continue;

			}

			if($type === T_ENDFOREACH) {
				array_pop($loops);
				continue;
			}

			if($type === T_FOREACH) {

				[$expression, $i] = self::readForeach($tokens, $i);

				if(self::isCollection($expression) and in_array($expression, array_column($loops, 'expression'), TRUE)) {
					$lines[] = $line;
				}

				// Une boucle sans accolades ni deux-points ne porte qu'une instruction : aucun appel n'y est relevé
				$loops[] = match($tokens[$i + 1][1] ?? NULL) {
					'{' => ['expression' => $expression, 'depth' => $depth + 1],
					':' => ['expression' => $expression, 'depth' => NULL],
					default => ['expression' => '', 'depth' => $depth + 1],
				};

				continue;

			}

			if($type === T_VARIABLE and $loops) {

				$call = self::readArgument($tokens, $i);

				if($call !== NULL and self::isCollection($call['expression']) and in_array($call['expression'], array_column($loops, 'expression'), TRUE)) {

					$name = $call['function'].'('.$call['expression'].')';
					$key = $name;

					for($suffix = 2; array_key_exists($key, $arguments); $suffix++) {
						$key = $name.' #'.$suffix;
					}

					$arguments[$key] = $line;

				}

			}

			if(
				$type === T_OBJECT_OPERATOR and
				$loops and
				($tokens[$i + 1][0] ?? NULL) === T_STRING and
				($tokens[$i + 2][1] ?? NULL) === '(' and
				in_array($tokens[$i + 1][1], $methods, TRUE)
			) {

				$expression = self::readBefore($tokens, $i);

				if(self::isCollection($expression) and in_array($expression, array_column($loops, 'expression'), TRUE)) {
					$lines[] = $line;
				}

			}

		}

		return ['cursor' => $lines, 'argument' => $arguments];

	}

	/**
	 * L'expression qui commence en position `$i` et la fonction qui la reçoit, quand elle forme à
	 * elle seule un argument d'appel, nommé ou non. `count()` et `sizeof()` ne déplacent pas le
	 * curseur, et `isset()`, `empty()`, `if()` ou `use()` ne sont pas des appels.
	 *
	 * @return array{expression: string, function: string}|null
	 */
	private static function readArgument(array $tokens, int $i): ?array {

		$expression = $tokens[$i][1];
		$count = count($tokens);

		for($j = $i + 1; $j < $count; $j++) {

			if($tokens[$j][1] === '[') {

				$end = SentinelLib::getClosing($tokens, $j);
				$expression .= implode('', array_column(array_slice($tokens, $j, $end - $j + 1), 1));
				$j = $end;

			} else if(
				$tokens[$j][0] === T_OBJECT_OPERATOR and
				($tokens[$j + 1][0] ?? NULL) === T_STRING and
				($tokens[$j + 2][1] ?? NULL) !== '('
			) {

				$expression .= '->'.$tokens[$j + 1][1];
				$j++;

			} else {
				break;
			}

		}

		if(in_array($tokens[$j][1] ?? NULL, [')', ','], TRUE) === FALSE) {
			return NULL;
		}

		// Un argument nommé : `named: $cPlot`
		$before = ($tokens[$i - 1][1] === ':' and ($tokens[$i - 2][0] ?? NULL) === T_STRING) ? $i - 3 : $i - 1;

		if(in_array($tokens[$before][1] ?? NULL, ['(', ','], TRUE) === FALSE) {
			return NULL;
		}

		$nesting = 0;

		for($k = $before; $k >= 0; $k--) {

			$text = $tokens[$k][1];

			if(in_array($text, [')', ']', '}'], TRUE)) {
				$nesting++;
			} else if(in_array($text, ['(', '[', '{'], TRUE) or $tokens[$k][0] === T_CURLY_OPEN or $tokens[$k][0] === T_DOLLAR_OPEN_CURLY_BRACES) {

				if($nesting === 0) {
					break;
				}

				$nesting--;

			}

		}

		if($k <= 0 or in_array($tokens[$k - 1][0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE], TRUE) === FALSE) {
			return NULL;
		}

		$function = substr(strrchr('\\'.$tokens[$k - 1][1], '\\'), 1);

		if(in_array(strtolower($function), self::COUNTING, TRUE)) {
			return NULL;
		}

		return ['expression' => $expression, 'function' => $function];

	}

	/**
	 * L'expression parcourue par le `foreach` en position `$i`, et la position de sa parenthèse
	 * fermante.
	 *
	 * @return array{0: string, 1: int}
	 */
	private static function readForeach(array $tokens, int $i): array {

		$expression = '';
		$parenthesis = 0;
		$reading = TRUE;

		for($j = $i + 1; $j < count($tokens); $j++) {

			$text = $tokens[$j][1];

			if($text === '(') {
				$parenthesis++;
				if($parenthesis === 1) {
					continue;
				}
			} else if($text === ')') {
				$parenthesis--;
				if($parenthesis === 0) {
					break;
				}
			}

			if($tokens[$j][0] === T_AS and $parenthesis === 1) {
				$reading = FALSE;
			}

			if($reading) {
				$expression .= $text;
			}

		}

		return [$expression, $j];

	}

	/**
	 * L'expression qui se termine juste avant la position `$i` : une variable suivie de ses index
	 * et de ses propriétés.
	 */
	private static function readBefore(array $tokens, int $i): string {

		$expression = '';

		for($j = $i - 1; $j >= 0; $j--) {

			[$type, $text] = $tokens[$j];

			if($text === ']') {

				$chunk = '';
				$brackets = 0;

				for(; $j >= 0; $j--) {

					$chunk = $tokens[$j][1].$chunk;

					if($tokens[$j][1] === ']') {
						$brackets++;
					} else if($tokens[$j][1] === '[') {
						$brackets--;
						if($brackets === 0) {
							break;
						}
					}

				}

				$expression = $chunk.$expression;

			} else if($type === T_STRING and ($tokens[$j - 1][0] ?? NULL) === T_OBJECT_OPERATOR) {

				$expression = '->'.$text.$expression;
				$j--;

			} else if($type === T_VARIABLE) {

				return $text.$expression;

			} else {

				return '';

			}

		}

		return '';

	}

	private static function isCollection(string $expression): bool {
		return preg_match('/(^\$|\[\'|->)c[A-Z]\w*\'?\]?$/', $expression) === 1;
	}

	public function testMovingMethods(): void {

		$methods = self::getMovingMethods();

		foreach(['getIds', 'getColumn', 'first', 'last', 'sum', 'rewind'] as $method) {
			$this->assertTrue(in_array($method, $methods, TRUE), $method.' déplace le curseur et manque à la liste');
		}

		foreach(['count', 'find', 'offsetExists', 'notEmpty'] as $method) {
			$this->assertFalse(in_array($method, $methods, TRUE), $method.' ne déplace pas le curseur et figure dans la liste');
		}

	}

	public function testScannerFindsCursor(): void {

		$tokens = SentinelLib::getTokens(<<<'PHP'
			<?php
			foreach($cPlant as $ePlant) {
				$ids = $cPlant->getIds();
				foreach($eSeries['cCultivation'] as $eCultivation) {
					$eSeries['cCultivation']->first();
					foreach($eSeries['cCultivation'] as $eOther):
					endforeach;
					$cOther->getIds();
					$cPlant->count();
				}
				foreach($names as $name) {
					foreach($names as $other) {
					}
				}
			}
			$cPlant->getIds();
			foreach($this->cSeries as $eSeries) {
				$this->cSeries->sum('area');
			}
			PHP);

		$this->assertEquals([3, 5, 6, 18], $this->scan($tokens, self::getMovingMethods())['cursor']);

	}

	public function testScannerFindsArgument(): void {

		$tokens = SentinelLib::getTokens(<<<'PHP'
			<?php
			foreach($eZone['cPlot'] as $ePlot) {
				$h .= $this->getGardenPlot($ePlot, named: \map\PlotUi::hasNamedPlots($eZone['cPlot']));
				$h .= self::render(self::size($ePlot), $eZone['cPlot']);
				$h .= self::render($ePlot, $eZone['cPlot'], TRUE);
				$h .= self::draw($ePlot, plots: $eZone['cPlot']);
				$h .= self::draw($ePlot, NULL === $eZone['cPlot']);
				$total = count($eZone['cPlot']);
				$empty = empty($eZone['cPlot']);
				$other = self::render($ePlot, $eZone['cPlot']['x']);
				$list = [$eZone['cPlot']];
				$ids = $eZone['cPlot']->getIds();
				$callback = function() use($eZone) {
				};
				foreach($names as $name) {
					self::label($names);
				}
			}
			foreach($this->cSeries as $eSeries) {
				$this->sum($this->cSeries);
			}
			hasNamedPlots($eZone['cPlot']);
			PHP);

		$this->assertEquals([
			'hasNamedPlots($eZone[\'cPlot\'])' => 3,
			'render($eZone[\'cPlot\'])' => 4,
			'render($eZone[\'cPlot\']) #2' => 5,
			'draw($eZone[\'cPlot\'])' => 6,
			'sum($this->cSeries)' => 20,
		], $this->scan($tokens, self::getMovingMethods())['argument']);

	}

	public function testNoSharedCursor(): void {
		$this->assertRatchet(self::RULE, self::DECLARED, 'collection reparcourue dans sa propre boucle, qui partage son curseur, lire avant la boucle ce qu\'elle consulte (getIds(), getColumn(), first()…), ou parcourir un tableau');
	}

	public function testNoArgumentInOwnLoop(): void {
		$this->assertDeclared(self::RULE_ARGUMENT, self::DECLARED_ARGUMENT, 'collection passée en argument depuis sa propre boucle, que la fonction appelée parcourt peut-être avec le curseur de la boucle : lire avant la boucle ce que la fonction en tire, ou, si elle ne la parcourt pas (count(), find() sur un clone), déclarer l\'appel dans DECLARED_ARGUMENT avec ce qui le prouve');
	}

}
