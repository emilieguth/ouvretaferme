<?php
namespace amap;

/**
 * Un geste fait depuis une page restée ouverte rend l'alerte du Lib, et non une erreur de développement.
 *
 * Le Lib d'un geste de l'AMAP rejuge l'état sous verrou (`getForUpdate()` ou `for-update`) et lève
 * l'alerte prévue après `commit()`, quand cet état a changé depuis l'ouverture de la page : une
 * distribution annulée par quelqu'un d'autre, une absence déjà posée. Une route qui juge le même
 * `accept*` dans son `validate:`, avant toute transaction, répond à la place du Lib par
 * `NotExpectedAction` (« can not validate accept… »), et le Lib ne voit jamais le cas qu'il sait dire.
 * Trois lots ont retiré cette forme du package (a4f30663c6, decac7d0e5, ca5073dc35), et celui qui
 * écrira la prochaine route n'a aucune raison de savoir que le Lib rejuge déjà.
 *
 * La règle : une route de `commercialisation/amap/` dont le `validate:` ou l'`addValidate:` nomme un
 * `acceptX`, ou dont le corps appelle `->validate(…, 'acceptX', …)` à n'importe quelle position, et
 * qui appelle `\pkg\XxxLib::fn(`, est refusée quand le corps de `fn`, ou d'un `self::g(` qu'il
 * appelle sur deux niveaux, porte à la fois une lecture verrouillée, un appel `->acceptX(` et une
 * alerte (`::fail(` ou `FailAction`). Une fermeture de la page (`$readCancel = function(…)`) compte
 * pour chaque route qui la nomme, et pour elle seule. Le plafond est à zéro, sans déclaration : une
 * route en faute se corrige, elle ne s'excuse pas.
 *
 * Un `->validate('acceptX', onFail: …)` n'est pas relevé : il rend l'alerte dès la route, ce qui est
 * la seconde forme admise, pour un panneau qui refuse à l'ouverture (`$readCancel` de
 * `page/index.p.php`). Seul l'`accept*` de cet appel sort : un `validate: ['acceptX']` de la même
 * route reste relevé.
 *
 * Ce que le détecteur ne voit pas : un Lib appelé par une variable ou par `self::` depuis la page,
 * un rejugement à plus de deux niveaux de `fn`, un verrou posé par un autre Lib (`\pkg\OtherLib::lock(`)
 * ou par `static::`, un `accept*` jugé par un `if` de la route, une fermeture définie ailleurs que
 * dans la page ou dans une instruction qui ne commence pas en début de ligne, un fichier que git ne
 * suit pas. Ce qu'il voit trop largement : le verrou, l'`accept*` et l'alerte comptent dès qu'ils
 * sont dans le même corps, même s'ils ne portent pas sur le même élément.
 *
 * Lancement : dev/test package=amap file=StaleGestureSentinel
 */
class StaleGestureSentinelTest extends \Test {

	const DIRECTORY = 'commercialisation/amap/';

	/** Les verbes de `Page` et de `ModulePage` qui ouvrent une route, comme les lit `forme.py`. */
	const ROUTE = '/->(write|read|doUpdateProperties|doUpdate|doCreate|doDelete|writeCollection|readCollection|match|post|get)\(\s*\'([^\']+)\'/';

	const LIB_CALL = '/\\\\?(\w+)\\\\(\w+)Lib::(\w+)\(/';

	/** Les arguments littéraux d'un `->validate(`, et l'`onFail:` qui les suit peut-être. */
	const VALIDATE_CALL = '/->validate\(\s*((?:\'\w+\'\s*,\s*)*\'\w+\')\s*(,\s*onFail\s*:)?/';

	/** Une fermeture de la page, affectée en début de ligne. */
	const CLOSURE = '/^\$(\w+)\s*=\s*(?:static\s+)?(?:function|fn)\b/m';

	private int $routes = 0;

	private array $found = [];

	public function init() {

		$libs = self::getLibs();

		foreach(\dev\SentinelLib::getFiles('.p.php') as $file => $path) {

			if(str_starts_with($file, self::DIRECTORY) === FALSE) {
				continue;
			}

			$source = file_get_contents($path);

			$this->routes += count(self::findAcceptRoutes($source));

			foreach(self::findStaleGestures($source, $libs) as [$route, $accept, $lib, $line]) {
				$this->found[] = $file.':'.$line.' '.$route.' juge '.$accept.', que '.$lib.'() rejuge sous verrou';
			}

		}

	}

	public function testNoRouteJudgesWhatItsLibJudgesUnderLock(): void {

		$this->assertTrue($this->routes > 0, 'aucune route de '.self::DIRECTORY.' ne juge plus d\'accept* : le balayage ne reconnaît plus la forme, et la règle serait verte sans rien regarder');

		$this->assertEquals([], $this->found, 'route qui juge un accept* que le Lib appelé rejuge sous verrou, si bien que la page restée ouverte reçoit une erreur de développement au lieu de l\'alerte du Lib. La route ne valide que le droit (can*), le Lib rejuge l\'accept* sous verrou et lève l\'alerte après commit(), comme doAbsent de page/subscriptionDistribution.p.php et SubscriptionDistributionLib::absent(). Un panneau qui doit refuser dès l\'ouverture porte l\'alerte dans la route, par ->validate(\'acceptX\', onFail: fn() => throw new FailAction(…)), comme $readCancel de page/index.p.php : '.implode(' · ', $this->found));

	}

	public function testDetectors(): void {

		$libs = [
			'amap\\SubscriptionDistribution' => <<<'PHP'
				<?php
				class SubscriptionDistributionLib {
					public static function absent(SubscriptionDistribution $e, array $input): void {
						self::lockForAbsence($e);
					}
					private static function lockForAbsence(SubscriptionDistribution $e): void {
						SubscriptionDistribution::model()->getForUpdate($e);
						if($e['subscription']->acceptAbsent() === FALSE) {
							SubscriptionDistribution::model()->rollBack();
							SubscriptionDistribution::fail('absent.refused');
						}
					}
					public static function keep(SubscriptionDistribution $e): void {
						if($e->acceptKeep() === FALSE) {
							throw new \FailAction('amap\SubscriptionDistribution::keep.refused');
						}
					}
					public static function renew(SubscriptionDistribution $e): void {
						SubscriptionDistribution::model()->getForUpdate($e);
						if($e->acceptPostpone() === FALSE) {
							SubscriptionDistribution::fail('postpone.refused');
						}
					}
				}
				PHP,
			'amap\\Distribution' => <<<'PHP'
				<?php
				class DistributionLib {
					public static function cancel(Distribution $e): void {
						Distribution::model()->select(['status'])->for('for-update')->get($e);
						if($e->acceptCancel() === FALSE) {
							Distribution::model()->rollBack();
						}
					}
					public static function postpone(Distribution $e): void {
						Distribution::model()->getForUpdate($e);
						if($e->acceptCancel() === FALSE) {
							throw new \FailAction('amap\Distribution::cancel.changed');
						}
					}
					public static function close(Distribution $e): void {
						self::closeFirst($e);
					}
					private static function closeFirst(Distribution $e): void {
						self::closeSecond($e);
					}
					private static function closeSecond(Distribution $e): void {
						Distribution::model()->getForUpdate($e);
						if($e->acceptClose() === FALSE) {
							Distribution::fail('close.changed');
						}
					}
					public static function archive(Distribution $e): void {
						self::archiveFirst($e);
					}
					private static function archiveFirst(Distribution $e): void {
						self::archiveSecond($e);
					}
					private static function archiveSecond(Distribution $e): void {
						self::archiveThird($e);
					}
					private static function archiveThird(Distribution $e): void {
						Distribution::model()->getForUpdate($e);
						if($e->acceptArchive() === FALSE) {
							Distribution::fail('archive.changed');
						}
					}
				}
				PHP,
		];

		$page = <<<'PHP'
			<?php
			$readAbsent = function($data): void {
				$data->e->validate('acceptAbsent');
			};
			$readAbsentShared = function($data) use ($readAbsent): void {
				$readAbsent($data);
			};
			$readCancel = function($data): void {
				$data->e->validate('acceptCancel', onFail: fn() => throw new FailAction('amap\Distribution::cancel.changed'));
			};
			new \amap\SubscriptionDistributionPage()
				->write('doAbsent', function($data) {
					\amap\SubscriptionDistributionLib::absent($data->e, $_POST);
					throw new ReloadAction('amap', 'SubscriptionDistribution::absent');
				}, validate: ['canAbsent', 'acceptAbsent'])
				->write('doKeep', function($data) {
					\amap\SubscriptionDistributionLib::keep($data->e);
					throw new ReloadAction('amap', 'SubscriptionDistribution::kept');
				}, validate: ['canAbsent', 'acceptKeep'])
				->write('doRenew', function($data) {
					\amap\SubscriptionDistributionLib::renew($data->e);
					throw new ReloadAction();
				}, validate: ['canAbsent', 'acceptRenew'])
				->write('doAbsentSecond', function($data) {
					$data->e->validate('canAbsent', 'acceptAbsent');
					\amap\SubscriptionDistributionLib::absent($data->e, $_POST);
					throw new ReloadAction();
				})
				->write('doAbsentShared', function($data) use ($readAbsentShared) {
					$readAbsentShared($data);
					\amap\SubscriptionDistributionLib::absent($data->e, $_POST);
					throw new ReloadAction();
				}, validate: ['canAbsent']);
			$readClosed = function($data): void {
				$data->e->validate('acceptClose');
			};
			new \amap\DistributionPage()
				->write('doCancel', function($data) {
					\amap\DistributionLib::cancel($data->e);
					throw new ReloadAction();
				}, validate: ['canCancel', 'acceptCancel'])
				->write('doPostpone', function($data) {
					$data->e->validate('acceptCancel');
					\amap\DistributionLib::postpone($data->e);
					throw new ReloadAction();
				})
				->write('doPostponeShared', function($data) use ($readCancel) {
					$readCancel($data);
					\amap\DistributionLib::postpone($data->e);
					throw new ReloadAction();
				})
				;
			$readCancelled = function($data): void {
				$data->e->validate('acceptCancel');
			};
			new \amap\DistributionPage()
				->write('doPostponeMixed', function($data) {
					$data->e->validate('acceptClose', onFail: fn() => throw new FailAction('amap\Distribution::close.changed'));
					\amap\DistributionLib::postpone($data->e);
					throw new ReloadAction();
				}, validate: ['canCancel', 'acceptCancel'])
				->write('doClose', function($data) {
					\amap\DistributionLib::close($data->e);
					throw new ReloadAction();
				}, validate: ['canCancel', 'acceptClose'])
				->write('doArchive', function($data) {
					\amap\DistributionLib::archive($data->e);
					throw new ReloadAction();
				}, validate: ['canCancel', 'acceptArchive'])
				->writeCollection('doCloseCollection', function($data) {
					\amap\DistributionLib::close($data->c);
					throw new ReloadAction();
				}, validate: ['canCancel', 'acceptClose']);
			PHP;

		$this->assertEquals(
			[
				['doAbsent', 'acceptAbsent', '\amap\SubscriptionDistributionLib::absent', 12],
				['doAbsentSecond', 'acceptAbsent', '\amap\SubscriptionDistributionLib::absent', 24],
				['doAbsentShared', 'acceptAbsent', '\amap\SubscriptionDistributionLib::absent', 29],
				['doPostpone', 'acceptCancel', '\amap\DistributionLib::postpone', 42],
				['doPostponeMixed', 'acceptCancel', '\amap\DistributionLib::postpone', 57],
				['doClose', 'acceptClose', '\amap\DistributionLib::close', 62],
				['doCloseCollection', 'acceptClose', '\amap\DistributionLib::close', 70],
			],
			self::findStaleGestures($page, $libs),
			'le détecteur ne relève plus la route qui juge l\'accept* que le Lib rejuge sous verrou, par validate:, par ->validate() en première ou en seconde position, par une fermeture qu\'elle nomme directement ou par une autre fermeture, par validate: à côté d\'un ->validate() qui porte onFail:, par le validate: d\'une écriture en lot (writeCollection), ou rejugé au second saut ; ou il relève à tort un Lib qui rejuge sans verrou, sans alerte, un autre accept* ou au troisième saut, l\'accept* d\'un ->validate() qui porte onFail:, ou une fermeture que la route ne nomme pas, écrite entre deux routes'
		);

		$this->assertEquals(11, count(self::findAcceptRoutes($page)), 'le détecteur ne compte plus les onze routes qui jugent un accept*, doPostponeShared exclu par son onFail:');

		$corrected = str_replace(
			[
				"validate: ['canAbsent', 'acceptAbsent']",
				"\$data->e->validate('canAbsent', 'acceptAbsent');",
				"\$data->e->validate('acceptAbsent');",
				"\$data->e->validate('acceptCancel');",
				"validate: ['canCancel', 'acceptClose']",
				"validate: ['canCancel', 'acceptCancel']",
			],
			["validate: ['canAbsent']", '', '', '', "validate: ['canCancel']", "validate: ['canCancel']"],
			$page
		);

		$this->assertEquals([], self::findStaleGestures($corrected, $libs), 'le détecteur relève encore une route qui ne valide plus que le droit');

	}

	/**
	 * Les gestes en faute d'un fichier de page, sous la forme `[route, accept, Lib::fn, ligne]`.
	 *
	 * @param array<string, string> $libs Le source de chaque Lib, par `package\Module`
	 */
	public static function findStaleGestures(string $source, array $libs): array {

		$found = [];

		foreach(self::findAcceptRoutes($source) as [$route, $line, $accepts, $chunk]) {

			preg_match_all(self::LIB_CALL, $chunk, $calls, PREG_SET_ORDER);

			foreach($calls as [, $package, $module, $function]) {

				$lib = $libs[$package.'\\'.$module] ?? NULL;

				if($lib === NULL) {
					continue;
				}

				$code = self::getExpandedBody($lib, $function, 2);

				$locked = (str_contains($code, 'for-update') or str_contains($code, 'getForUpdate('));
				$alert = (str_contains($code, '::fail(') or str_contains($code, 'FailAction'));

				if($locked === FALSE or $alert === FALSE) {
					continue;
				}

				foreach($accepts as $accept) {

					if(str_contains($code, '->'.$accept.'(')) {
						$found[$route.' '.$accept.' '.$package.' '.$module.' '.$function] = [$route, $accept, '\\'.$package.'\\'.$module.'Lib::'.$function, $line];
					}

				}

			}

		}

		return array_values($found);

	}

	/**
	 * Les routes qui jugent un `accept*`, sous la forme `[route, ligne, accepts, source]`.
	 *
	 * Une route s'étend jusqu'à la suivante, ce qui y range son `validate:`, écrit après son corps.
	 * Les fermetures de la page sont d'abord blanchies, lignes gardées, pour qu'aucune ne tombe dans la
	 * route qui la précède, puis le source de chacune s'ajoute à celui des routes qui la nomment.
	 */
	public static function findAcceptRoutes(string $source): array {

		$closures = [];

		preg_match_all(self::CLOSURE, $source, $definitions, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

		foreach(array_reverse($definitions) as $definition) {

			$start = $definition[0][1];
			$length = self::getStatementEnd($source, $start) - $start + 1;
			$closure = substr($source, $start, $length);

			$closures[$definition[1][0]] = $closure;
			$source = substr_replace($source, preg_replace('/[^\n]/', ' ', $closure), $start, $length);

		}

		preg_match_all(self::ROUTE, $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

		$routes = [];

		foreach($matches as $index => $match) {

			$start = $match[0][1];
			$end = $matches[$index + 1][0][1] ?? strlen($source);
			$chunk = substr($source, $start, $end - $start);
			$chunk .= self::getNamedClosures($chunk, $closures, []);

			$accepts = self::getAccepts($chunk);

			if($accepts !== []) {
				$routes[] = [$match[2][0], substr_count($source, "\n", 0, $start) + 1, $accepts, $chunk];
			}

		}

		return $routes;

	}

	/** Les `accept*` qu'un source juge, hors de ceux d'un `->validate()` qui porte `onFail:`. */
	private static function getAccepts(string $chunk): array {

		$accepts = [];

		preg_match_all('/(?:addValidate|validate):\s*\[([^\]]*)\]/', $chunk, $lists);

		preg_match_all(self::VALIDATE_CALL, $chunk, $calls, PREG_SET_ORDER);

		foreach($calls as $call) {

			if(($call[2] ?? '') === '') {
				$lists[1][] = $call[1];
			}

		}

		foreach($lists[1] as $list) {
			preg_match_all('/\'(accept\w+)\'/', $list, $names);
			$accepts = array_merge($accepts, $names[1]);
		}

		return array_values(array_unique($accepts));

	}

	/** Le source des fermetures qu'un source nomme, et de celles qu'elles nomment à leur tour. */
	private static function getNamedClosures(string $chunk, array $closures, array $seen): string {

		$attached = '';

		preg_match_all('/\$(\w+)\b/', $chunk, $variables);

		foreach(array_unique($variables[1]) as $name) {

			if(array_key_exists($name, $closures) === FALSE or in_array($name, $seen, TRUE)) {
				continue;
			}

			$seen[] = $name;
			$attached .= $closures[$name].self::getNamedClosures($closures[$name], $closures, $seen);

		}

		return $attached;

	}

	/** La position du `;` qui clôt l'instruction ouverte à `$start`, hors parenthèses et accolades. */
	private static function getStatementEnd(string $source, int $start): int {

		$depth = 0;

		for($index = $start; $index < strlen($source); $index++) {

			$character = $source[$index];

			if($character === '(' or $character === '{' or $character === '[') {
				$depth++;
			} else if($character === ')' or $character === '}' or $character === ']') {
				$depth--;
			} else if($character === ';' and $depth === 0) {
				return $index;
			}

		}

		return strlen($source) - 1;

	}

	/** Le corps de la méthode, suivi de celui des `self::g(` qu'il appelle, sur `$level` niveaux. */
	private static function getExpandedBody(string $source, string $function, int $level): string {

		$body = self::getBody($source, $function);

		if($level > 0) {

			preg_match_all('/self::(\w+)\(/', $body, $helpers);

			foreach(array_unique($helpers[1]) as $helper) {
				$body .= self::getExpandedBody($source, $helper, $level - 1);
			}

		}

		return $body;

	}

	/** Le corps entre accolades de la première méthode de ce nom, ou une chaîne vide. */
	private static function getBody(string $source, string $function): string {

		if(preg_match('/function\s+'.preg_quote($function, '/').'\s*\(/', $source, $match, PREG_OFFSET_CAPTURE) !== 1) {
			return '';
		}

		$start = strpos($source, '{', $match[0][1] + strlen($match[0][0]));

		if($start === FALSE) {
			return '';
		}

		$depth = 0;

		for($index = $start; $index < strlen($source); $index++) {

			if($source[$index] === '{') {
				$depth++;
			} else if($source[$index] === '}') {

				$depth--;

				if($depth === 0) {
					return substr($source, $start, $index - $start + 1);
				}

			}

		}

		return '';

	}

	/**
	 * Le source de chaque Lib suivi du dépôt, par `package\Module`, le dossier du package donnant son
	 * nom. Les Lib du cadriciel n'en sont pas, comme dans `forme.py`.
	 *
	 * @return array<string, string>
	 */
	private static function getLibs(): array {

		$libs = [];

		foreach(\dev\SentinelLib::getFiles('.l.php') as $file => $path) {

			if(
				str_starts_with($file, 'framework/') or
				preg_match('#(?:.*/)?([^/]+)/lib/([A-Za-z0-9]+)\.l\.php$#', $file, $match) !== 1 or
				array_key_exists($match[1].'\\'.$match[2], $libs)
			) {
				continue;
			}

			$libs[$match[1].'\\'.$match[2]] = file_get_contents($path);

		}

		return $libs;

	}

}
?>
