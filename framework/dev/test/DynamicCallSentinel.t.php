<?php
namespace dev;

/**
 * Règle du « Style PHP » de .claude/rules/code.md : un appel se lit sur place.
 *
 * Ce qu'un fichier appelle doit se lire dans son texte, sans exécuter le code : une fonction par son
 * nom ou par une `\Closure`, une méthode et une propriété par leur nom. Un nom qui se calcule échappe
 * à la porte des appels, à la recherche d'un appelant et à la relecture d'une contribution, qui ne
 * peuvent plus dire ce que le code fait. Les fonctions qui lancent un programme du système suivent
 * le même régime : une de plus se déclare, avec sa raison, fichier par fichier.
 *
 * `new $classe` et `$classe::` relèvent de la règle voisine, « une variable de classe se résout sur
 * place », que tient la porte des appels de `/push`. Un appel dont la cible se calcule sans nom
 * (`'system'()`, `('sys'.'tem')()`, `['A', 'b'][0]()`, `new ('A'.'B')`) n'a aucune occurrence légitime
 * dans le dépôt et se refuse sans déclaration (`findIndirectCall()`).
 *
 * Lancement : dev/test package=dev file=DynamicCallSentinel
 */
class DynamicCallSentinelTest extends SentinelTest {

	/**
	 * Les fonctions natives qui prennent un rappel, et la position de ce rappel parmi leurs arguments.
	 */
	const CALLBACK_FUNCTIONS = [
		'array_map' => 0,
		'array_filter' => 1,
		'array_walk' => 1,
		'array_walk_recursive' => 1,
		'array_reduce' => 1,
		'usort' => 1,
		'uasort' => 1,
		'uksort' => 1,
		'preg_replace_callback' => 1,
		'iterator_apply' => 1,
		'array_find' => 1,
		'array_find_key' => 1,
		'array_any' => 1,
		'array_all' => 1,
		// Le rappel d'ob_start() reçoit la page affichée : une chaîne y nommerait une fonction appliquée à toute la sortie.
		'ob_start' => 0,
		'register_shutdown_function' => 0,
		'set_error_handler' => 0,
		'set_exception_handler' => 0,
		'spl_autoload_register' => 0,
	];

	const CALL_USER_FUNCTIONS = ['call_user_func', 'call_user_func_array', 'forward_static_call', 'forward_static_call_array'];

	const EXECUTION_FUNCTIONS = ['exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'pcntl_exec'];

	/*
	 * L'existant, fichier par fichier. Le cadriciel s'appuie sur des noms calculés (les étapes de
	 * `build()`, les événements de `Package`, les gabarits) et ne se redresse qu'avec son propriétaire.
	 * Les rappels natifs par chaîne et les commandes du système sont trop nombreux pour partir d'un
	 * coup : ils baissent par paquets.
	 */
	const VARIABLE_VARIABLE = [
		'framework/dev/test/TestRunner.t.php' => 2,
	];
	const DYNAMIC_MEMBER = [
		'accounting/financialYear/lib/Reprise.l.php' => 1,
		'accounting/proof/test/ProofValues.t.php' => 2,
		'base/dashboard/lib/Dashboard.l.php' => 2,
		'base/user/lib/GeoLite/Metadata.php' => 1,
		'commercialisation/amap/test/Flag.t.php' => 1,
		'commercialisation/amap/test/Settings.t.php' => 2,
		'commercialisation/external/test/Import.t.php' => 4,
		'commercialisation/shop/module/Shop.e.php' => 1,
		'framework/core/Data.php' => 3,
		'framework/core/Module.php' => 3,
		'framework/core/Package.php' => 1,
		'framework/core/Template.php' => 3,
		'framework/dev/lib/ApiDoc.l.php' => 2,
		'framework/dev/lib/Test.l.php' => 1,
		'framework/util/ui/Form.u.php' => 1,
		'internal/data/lib/Migrate.l.php' => 1,
		'main/admin/lib/Statistic.l.php' => 1,
		'production/map/test/SceneTeam.t.php' => 2,
		'crop/series/test/WorkMoveTool.t.php' => 1,
	];
	const CALL_USER_FUNCTION = [
		'framework/core/Test.php' => 2,
		'framework/util/ui/Form.u.php' => 22,
	];
	const CALLABLE_TYPE = [
		// uasort() et uksort() surchargent ArrayIterator, qui impose callable (un type plus étroit est une erreur fatale)
		'framework/core/Data.php' => 6,
		'framework/core/Function.php' => 2,
		'framework/core/Module.php' => 2,
		'framework/core/Page.php' => 1,
		'framework/core/Reflection/ReflectionPackage.php' => 1,
		'framework/core/Test.php' => 1,
		'framework/storage/lib/Server.l.php' => 4,
	];
	const STRING_CALLBACK = [
		// ob_start('ob_gzhandler') : le gestionnaire de compression de PHP, nommé par la documentation de PHP sous cette forme.
		'framework/core/Action.php' => 1,
		'base/product/page/product.p.php' => 2,
		'framework/core/Cache.php' => 1,
		'framework/core/Module.php' => 2,
		'framework/core/ModuleAdministration.php' => 1,
		'framework/core/Page.php' => 1,
		'framework/core/Test.php' => 1,
		'framework/dev/lib/ApiDoc.l.php' => 1,
		'framework/dev/lib/Motion.l.php' => 2,
		'framework/dev/test/TransactionAborted.t.php' => 1,
		'framework/queue/page/cron/run.p.php' => 1,
		'framework/session/lib/Session.l.php' => 1,
		'framework/util/test/Pagination.t.php' => 1,
	];
	const STRING_VARIABLE_CALL = [
		'framework/core/Function.php' => 1,
	];
	const EVAL = [
		'framework/core/Function.php' => 1,
		'framework/core/Route.php' => 1,
		'framework/dev/lib/Module.l.php' => 1,
		'framework/language/lib/Parser.l.php' => 1,
	];
	const EXECUTION = [
		'accounting/bank/test/StatementReadFixture.t.php' => 1,
		'accounting/company/page/configure/migrateFarm.p.php' => 2,
		'accounting/invoicing/lib/Facturx.l.php' => 2,
		'accounting/loan/test/ReadingFixture.t.php' => 1,
		'accounting/preaccounting/test/FecCheckCli.t.php' => 1,
		'accounting/proof/test/CompressPdf.t.php' => 1,
		'accounting/proof/test/EmailReceive.t.php' => 1,
		'accounting/proof/test/File.t.php' => 2,
		'accounting/proof/test/Proof.t.php' => 2,
		'base/block/test/BlockReach.t.php' => 1,
		// Le serveur SMTP de test, un processus PHP lancé en tableau, sans shell, sur 127.0.0.1 (SmtpTest::send()).
		'base/mail/test/Smtp.t.php' => 1,
		// ghostscript sous prlimit et timeout, sur les fichiers qui viennent de l'extérieur (GhostscriptLib::run()).
		'base/media/lib/Ghostscript.l.php' => 1,
		'base/media/lib/Svg.l.php' => 1,
		// git, gzip et tar sur le dépôt et les fichiers de la démonstration, puis ssh vers son serveur, en tableau, sans shell (par launch() et send()).
		'base/sandbox/lib/DemoExport.l.php' => 2,
		// Les commandes de tar et de ssh jouées telles que la publication de la démonstration les compose, l'envoi sous verrou dans son processus, et git pour monter le dépôt jetable de deux commits où s'éprouve l'ascendance.
		'base/sandbox/test/DemoExport.t.php' => 4,
		'base/scene/lib/Upload.l.php' => 2,
		// Le lancement de node par les tests qui éprouvent un script hors du navigateur, dans tous les packages, dont les appelants se retrouvent par `git grep -n "NodeTest::run("`.
		'base/scene/test/Node.t.php' => 1,
		'base/scene/test/Upload.t.php' => 2,
		'base/scene/test/UploadBuilding.t.php' => 1,
		'base/scene/test/UploadSkill.t.php' => 5,
		'base/user/lib/UserAvatar.l.php' => 1,
		'commercialisation/amap/test/AmapFixture.t.php' => 1,
		'commercialisation/amap/test/ContractContinuation.t.php' => 1,
		'commercialisation/amap/test/ContractIngredientCreate.t.php' => 1,
		'commercialisation/amap/test/ContractRenewInvitation.t.php' => 1,
		'commercialisation/amap/test/RemindPayment.t.php' => 1,
		'commercialisation/selling/lib/MarketCalculation.l.php' => 1,
		'commercialisation/selling/test/MarketDeviceAtomic.t.php' => 1,
		'commercialisation/selling/test/MarketDeviceChargeLock.t.php' => 1,
		// Le second processus qui dispute le verrou de l'origine : PHP_BINARY et lime.php, le code passé est celui du test.
		'commercialisation/selling/test/MarketDeviceCorrectLock.t.php' => 1,
		// Le second processus qui livre le même événement Stripe pendant que le cas tient la vente : PHP_BINARY et lime.php, le code passé est celui du test.
		'commercialisation/shop/test/PaymentSucceededLock.t.php' => 1,
		'connector/edi/test/Receive.t.php' => 1,
		// Un processus neuf qui joue /api/oauth/token et /api/oauth/revoke, où rien n'a chargé league ni ServerLib : PHP_BINARY et lime.php, le code passé est celui du test.
		'framework/api/test/TokenRoute.t.php' => 1,
		'framework/core/Cache.php' => 1,
		'framework/core/Reflection/ReflectionPackage.php' => 1,
		// `node -` en tableau littéral, avec le seul PATH, le script par l'entrée standard : le helper des tests qui éprouvent du JS sous node (Test::evalNode())
		'framework/core/Test.php' => 1,
		'framework/dev/lib/Cron.l.php' => 1,
		'framework/dev/lib/ErrorPhp.l.php' => 1,
		'framework/dev/lib/Minify.l.php' => 1,
		'framework/dev/lib/Sentinel.l.php' => 5,
		'framework/dev/lib/System.l.php' => 1,
		'framework/dev/lib/TestJob.l.php' => 1,
		'framework/dev/lib/TestLock.l.php' => 1,
		// `python3 rouge.py` quand le dépôt le porte, sinon un fichier de test rejoué seul par PHP_BINARY et lime.php dans une copie de l'amont : en tableau, sans shell.
		'framework/dev/lib/TestUpstream.l.php' => 2,
		// Les étapes de dev/try, en tableau, sans shell : php -l, lime.php (dev/try:calls, dev/test, dev/module) ; TryLib::execute() est le seul lanceur, ses tests passent par lui.
		'framework/dev/lib/Try.l.php' => 1,
		'framework/dev/test/CacheFile.t.php' => 2,
		'framework/dev/test/CliFailure.t.php' => 2,
		'framework/dev/test/CliRefusal.t.php' => 1,
		'framework/dev/test/CliUncaughtException.t.php' => 1,
		'framework/dev/test/FileAction.t.php' => 1,
		'framework/dev/test/TestRunner.t.php' => 1,
		'framework/editor/test/PasteClean.t.php' => 1,
		'framework/language/lib/Csv.l.php' => 1,
		'framework/language/lib/Prepare.l.php' => 5,
		'framework/storage/lib/Buffer.l.php' => 1,
		'internal/data/lib/CleanTestStructure.l.php' => 2,
		// `/usr/bin/crontab -l` et `/usr/bin/crontab -` en tableau, sans shell, environnement vide, 5 s, 64 Ko, l'entrée par un tube : le constat que lit Mycelium et le jeu d'une étape crontab (CrontabLib::execute()).
		'internal/data/lib/Crontab.l.php' => 1,
		// lime.php relancé sans shell, en tableau littéral, pour jouer une étape de migration dans un processus à part (MigrationPlayLib::run()), et /bin/bash -c sur le bloc de getBlock() d'une étape secret que le bac à sable joue seul, sans entrée (MigrationPlayLib::runBlock()).
		'internal/data/lib/MigrationPlay.l.php' => 2,
		// data/migration, data/upgrade et mycelium/deploy lancés sans shell, PHP_BINARY et lime.php en tableau, pour lire leur dernière ligne et leur code de sortie.
		'internal/data/test/CommandEnd.t.php' => 1,
		// La commande data/upgrade lancée telle que l'appelant la lance, pour en lire le code de sortie : PHP_BINARY et lime.php, sans shell.
		'internal/data/test/Upgrade.t.php' => 1,
		// La copie de l'exécutant lancée par `pcntl_exec()` sous setsid, PHP_BINARY et chemin absolu, environnement explicite (DeployLib::launch()).
		'internal/mycelium/lib/Deploy.l.php' => 1,
		// git et lime.php en tableau, sans shell, chemins absolus, environnement explicite, sortie bornée (ExecutorLib::execute()).
		'internal/mycelium/lib/Executor.l.php' => 1,
		// Le dépôt de fixture et l'exécutant lancés tels que DeployLib les lance, en tableau, sans shell.
		'internal/mycelium/test/Executor.t.php' => 1,
		'internal/security/lib/Software.l.php' => 5,
		'main/learning/page/configure/tutorialImport.p.php' => 2,
		'main/learning/test/DateEnrollment.t.php' => 1,
		'main/learning/test/DatePublic.t.php' => 1,
		'main/main/lib/Backup.l.php' => 2,
		// node sous timeout, sur les deux scripts qui pilotent Chrome, nommés par une constante, chaque argument par escapeshellarg() (ChromeLib::run()).
		'main/main/lib/Chrome.l.php' => 1,
		'main/main/test/BackupDump.t.php' => 1,
		'main/main/test/BackupStorage.t.php' => 1,
		'main/main/test/CutOff.t.php' => 3,
		'main/main/test/Juiciness.t.php' => 1,
		'main/main/test/PdfMark.t.php' => 1,
		'main/website/lib/Domain.l.php' => 5,
		// Le script aid/configure/defaultEssai lancé à blanc dans son processus, qui ouvre et annule la transaction la plus extérieure.
		'production/aid/test/DefaultEssai.t.php' => 1,
		// Les processus qui disputent la file des dépôts sur leurs propres connexions, hors de la transaction du test : PHP_BINARY et lime.php -r, en dev seulement, le code passé est celui du test.
		'production/aid/test/DepositVerdicts.t.php' => 1,
		'production/map/test/Bubbles.t.php' => 1,
		'production/map/test/DecorResume.t.php' => 1,
		'production/map/test/ReliefCeiling.t.php' => 1,
		'production/map/test/ReliefToggle.t.php' => 1,
		'production/planning/test/HarvestFixture.t.php' => 1,
		'production/planning/test/TaskPressHead.t.php' => 1,
		'production/planning/test/TaskSelectGroup.t.php' => 1,
	];

	public function init() {

		foreach($this->getPhpTokens() as $file => $tokens) {

			$this->addFound('variableVariable', $file, $this->findVariableVariable($tokens));
			$this->addFound('dynamicMember', $file, $this->findDynamicMember($tokens));
			$this->addFound('callUserFunction', $file, $this->findFunction($tokens, self::CALL_USER_FUNCTIONS));
			$this->addFound('callableType', $file, $this->findCallableType($tokens));
			$this->addFound('stringCallback', $file, $this->findStringCallback($tokens));
			$this->addFound('stringVariableCall', $file, $this->findStringVariableCall($tokens));
			$this->addFound('indirectCall', $file, $this->findIndirectCall($tokens));
			$this->addFound('extract', $file, $this->findFunction($tokens, ['extract', 'compact', 'create_function']));
			$this->addFound('eval', $file, $this->findEval($tokens));
			$this->addFound('execution', $file, array_merge($this->findFunction($tokens, self::EXECUTION_FUNCTIONS), $this->findBacktick($tokens)));

		}

	}

	/**
	 * Le nom d'une fonction appelée en `$i`, en minuscules et sans antislash de tête, ou NULL quand
	 * le jeton n'est pas un appel de fonction : une méthode, une déclaration, une instanciation.
	 */
	private static function getFunctionCall(array $tokens, int $i): ?string {

		if(
			in_array($tokens[$i][0], [T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE], TRUE) === FALSE or
			($tokens[$i + 1][0] ?? NULL) !== '(' or
			in_array($tokens[$i - 1][0] ?? NULL, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST], TRUE)
		) {
			return NULL;
		}

		// `namespace\exec()` vise la fonction globale dans un fichier sans espace de noms.
		return strtolower(preg_replace('/^namespace\\\\/i', '', ltrim($tokens[$i][1], '\\')));

	}

	/**
	 * `$$nom` et `${…}` : une variable dont le nom se calcule.
	 *
	 * @return int[]
	 */
	private function findVariableVariable(array $tokens): array {

		$lines = [];

		foreach($tokens as $i => [$type, , $line]) {

			if(
				($type === '$' and in_array($tokens[$i + 1][0] ?? NULL, [T_VARIABLE, '{', '$'], TRUE)) or
				$type === T_DOLLAR_OPEN_CURLY_BRACES
			) {
				$lines[] = $line;
			}

		}

		return $lines;

	}

	/**
	 * `->$nom`, `->{…}`, `?->$nom` et `::$nom(` : une méthode ou une propriété d'objet dont le nom
	 * se calcule. `::$nom` sans parenthèse reste une propriété statique déclarée.
	 *
	 * @return int[]
	 */
	private function findDynamicMember(array $tokens): array {

		$lines = [];

		foreach($tokens as $i => [$type, , $line]) {

			$next = $tokens[$i + 1][0] ?? NULL;

			if(
				(in_array($type, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], TRUE) and in_array($next, [T_VARIABLE, '{'], TRUE)) or
				($type === T_DOUBLE_COLON and $next === T_VARIABLE and ($tokens[$i + 2][0] ?? NULL) === '(')
			) {
				$lines[] = $line;
			}

		}

		return $lines;

	}

	/**
	 * Les appels aux fonctions natives nommées.
	 *
	 * @param string[] $names
	 * @return int[]
	 */
	private function findFunction(array $tokens, array $names): array {

		$lines = [];

		foreach($tokens as $i => [, , $line]) {

			if(in_array(self::getFunctionCall($tokens, $i), $names, TRUE)) {
				$lines[] = $line;
			}

		}

		return $lines;

	}

	/**
	 * `callable` comme type : un paramètre, une propriété ou un retour, qui accepte une chaîne.
	 *
	 * @return int[]
	 */
	private function findCallableType(array $tokens): array {

		$lines = [];

		foreach($tokens as [$type, , $line]) {

			if($type === T_CALLABLE) {
				$lines[] = $line;
			}

		}

		return $lines;

	}

	/**
	 * Un rappel passé à une fonction de `CALLBACK_FUNCTIONS` sous forme de chaîne (`'intval'`,
	 * `'Classe::methode'`) ou de tableau (`[$this, 'methode']`), là où `intval(...)` ou une `\Closure`
	 * se lisent.
	 *
	 * @return int[]
	 */
	private function findStringCallback(array $tokens): array {

		$lines = [];

		foreach($tokens as $i => [, , $line]) {

			$function = self::getFunctionCall($tokens, $i);

			if($function === NULL or array_key_exists($function, self::CALLBACK_FUNCTIONS) === FALSE) {
				continue;
			}

			$first = $this->getArgumentStart($tokens, $i + 1, self::CALLBACK_FUNCTIONS[$function]);

			if($first === NULL) {
				continue;
			}

			$closing = in_array($tokens[$first][0], ['[', T_ARRAY], TRUE) ? SentinelLib::getClosing($tokens, $first + ($tokens[$first][0] === T_ARRAY ? 1 : 0)) : $first;

			if(
				($tokens[$first][0] === T_CONSTANT_ENCAPSED_STRING or in_array($tokens[$first][0], ['[', T_ARRAY], TRUE)) and
				in_array($tokens[$closing + 1][0] ?? NULL, [',', ')'], TRUE)
			) {
				$lines[] = $line;
			}

		}

		return $lines;

	}

	/**
	 * La position du premier jeton de l'argument `$position` de l'appel dont la parenthèse s'ouvre en
	 * `$opening`, ou NULL quand l'appel en a moins.
	 */
	private function getArgumentStart(array $tokens, int $opening, int $position): ?int {

		$closing = SentinelLib::getClosing($tokens, $opening);
		$argument = 0;
		$depth = 0;

		if($position === 0) {
			return ($opening + 1 < $closing) ? $opening + 1 : NULL;
		}

		for($j = $opening + 1; $j < $closing; $j++) {

			$type = $tokens[$j][0];

			if(in_array($type, ['(', '[', T_ATTRIBUTE, '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE)) {
				$depth++;
			} else if(in_array($type, [')', ']', '}'], TRUE)) {
				$depth--;
			} else if($type === ',' and $depth === 0) {

				$argument++;

				if($argument === $position) {
					return ($j + 1 < $closing) ? $j + 1 : NULL;
				}

			}

		}

		return NULL;

	}

	/**
	 * `$nom(` quand la dernière affectation de `$nom` qui précède l'appel, dans sa portée, est une
	 * chaîne : la fonction appelée se lit dans une valeur, pas dans le texte de l'appel.
	 *
	 * La portée suit PHP : une fonction nommée repart de zéro, une closure ne reçoit que les
	 * variables de son `use`, une `fn` voit toute la portée qui l'entoure. Un défaut de paramètre
	 * compte comme une affectation, un paramètre typé sans défaut n'en est pas une.
	 *
	 * @return int[]
	 */
	private function findStringVariableCall(array $tokens): array {

		$scopes = [[]];
		$levels = [];
		$level = 0;
		$pending = NULL;
		$lines = [];

		foreach($tokens as $i => [$type, $text, $line]) {

			if($type === T_FUNCTION) {

				$next = ($tokens[$i + 1][0] === '&') ? $i + 2 : $i + 1;
				$pending = [];

				if($tokens[$next][0] !== T_STRING) {

					$closing = SentinelLib::getClosing($tokens, $next);

					if(($tokens[$closing + 1][0] ?? NULL) === T_USE) {

						$parent = $scopes[array_key_last($scopes)];

						for($j = $closing + 2; $j < SentinelLib::getClosing($tokens, $closing + 2); $j++) {
							if($tokens[$j][0] === T_VARIABLE and array_key_exists($tokens[$j][1], $parent)) {
								$pending[$tokens[$j][1]] = $parent[$tokens[$j][1]];
							}
						}

					}

				}

				continue;

			}

			if($type === ';' and $pending !== NULL) {
				$pending = NULL;
				continue;
			}

			if(in_array($type, ['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE)) {

				$level++;

				if($pending !== NULL) {
					$scopes[] = $pending;
					$levels[] = $level;
					$pending = NULL;
				}

				continue;

			}

			if($type === '}') {

				if($levels !== [] and $levels[array_key_last($levels)] === $level) {
					array_pop($scopes);
					array_pop($levels);
				}

				$level--;
				continue;

			}

			if(
				$type !== T_VARIABLE or
				in_array($tokens[$i - 1][0] ?? NULL, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW, '$'], TRUE)
			) {
				continue;
			}

			if($pending !== NULL) {
				$strings = &$pending;
			} else {
				$strings = &$scopes[array_key_last($scopes)];
			}

			$next = $tokens[$i + 1][0] ?? NULL;

			if($next === '=') {
				$strings[$text] = (in_array($tokens[$i + 2][0] ?? NULL, [T_CONSTANT_ENCAPSED_STRING, '"'], TRUE) or self::isCallableArray($tokens, $i + 2));
			} else if(in_array($tokens[$i - 1][0] ?? NULL, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_ARRAY, T_CALLABLE], TRUE)) {
				$strings[$text] = FALSE;
			} else if($next === '(' and ($strings[$text] ?? FALSE)) {
				$lines[] = $line;
			}

			unset($strings);

		}

		return $lines;

	}

	/**
	 * `[$objet, 'methode']` ou `array('Classe', 'methode')`, seul à droite d'une affectation, entre
	 * parenthèses ou non : la forme d'un callable PHP, dont la méthode se lit dans une chaîne.
	 * `$after` est le jeton qui doit suivre le tableau.
	 */
	private static function isCallableArray(array $tokens, int $start, string $after = ';'): bool {

		$type = $tokens[$start][0] ?? NULL;

		if($type === '(') {
			$closing = SentinelLib::getClosing($tokens, $start);
			return (($tokens[$closing + 1][0] ?? NULL) === $after and self::isCallableArray($tokens, $start + 1, ')'));
		}

		if($type !== '[' and ($type !== T_ARRAY or ($tokens[$start + 1][0] ?? NULL) !== '(')) {
			return FALSE;
		}

		$opening = ($type === T_ARRAY) ? $start + 1 : $start;
		$closing = SentinelLib::getClosing($tokens, $opening);

		if(($tokens[$closing + 1][0] ?? NULL) !== $after) {
			return FALSE;
		}

		$commas = [];
		$depth = 0;

		for($j = $opening + 1; $j < $closing; $j++) {

			$current = $tokens[$j][0];

			if(in_array($current, ['(', '[', T_ATTRIBUTE, '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE)) {
				$depth++;
			} else if(in_array($current, [')', ']', '}'], TRUE)) {
				$depth--;
			} else if($current === ',' and $depth === 0) {
				$commas[] = $j;
			}

		}

		// Une virgule finale ne fait pas un troisième élément.
		if($commas !== [] and end($commas) === $closing - 1) {
			array_pop($commas);
			$closing--;
		}

		return (
			count($commas) === 1 and
			$commas[0] + 2 === $closing and
			$tokens[$commas[0] + 1][0] === T_CONSTANT_ENCAPSED_STRING
		);

	}

	/**
	 * Un appel dont la cible se calcule sans nom, qu'aucun code du dépôt n'écrit :
	 * - une chaîne appelée, `'system'()` ;
	 * - le résultat d'une fonction (`strrev('x')()`) ou d'`array(…)` appelé ;
	 * - un groupe appelé, `('sys'.'tem')()`, quand il porte au premier niveau un `.` ou une chaîne, ou
	 *   qu'il n'a ni variable ni appel (`(A)()`) ;
	 * - un indice appelé, `['A', 'b'][0]()`, quand sa base est un tableau écrit, une chaîne, une
	 *   constante ou un groupe ;
	 * - `new (…)` sans variable ni appel dans le groupe ;
	 * - `new ReflectionFunction('…')` et `fromCallable()` après `::`, qui rendent appelable la
	 *   fonction qu'une chaîne nomme.
	 * Ce qu'elle laisse (`(fn() => …)()`, `$o->m()()`, `$liste['k']()`, `new ($classe)`) se lit par
	 * sa variable, et la relecture d'une contribution le refuse (`.claude/revue-pr/liste_blanche.py`).
	 *
	 * @return int[]
	 */
	private function findIndirectCall(array $tokens): array {

		$openings = self::getOpenings($tokens);
		$lines = [];

		foreach($tokens as $i => [$type, $text, $line]) {

			$next = $tokens[$i + 1][0] ?? NULL;

			// `X::new()` et `$o->new()` : une méthode nommée new, que PHP lit aussi en T_NEW.
			if($type === T_NEW and in_array($tokens[$i - 1][0] ?? NULL, [T_DOUBLE_COLON, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], TRUE)) {
				continue;
			}

			if($type === T_NEW and $next === '(') {
				if($this->isOpaqueGroup($tokens, $openings, $i + 1, SentinelLib::getClosing($tokens, $i + 1), TRUE)) {
					$lines[] = $line;
				}
				continue;
			}

			if(
				$type === T_NEW and
				// `new namespace\ReflectionFunction` vise la classe globale dans un fichier sans espace de noms.
				in_array($next, [T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE], TRUE) and
				strtolower(preg_replace('/^namespace\\\\/i', '', ltrim($tokens[$i + 1][1], '\\'))) === 'reflectionfunction' and
				($tokens[$i + 2][0] ?? NULL) === '(' and
				($tokens[$i + 3][0] ?? NULL) === T_CONSTANT_ENCAPSED_STRING
			) {
				$lines[] = $line;
				continue;
			}

			if($type === T_STRING and strtolower($text) === 'fromcallable' and $next === '(' and ($tokens[$i - 1][0] ?? NULL) === T_DOUBLE_COLON) {
				$lines[] = $line;
				continue;
			}

			if($next !== '(') {
				continue;
			}

			if(in_array($type, [T_CONSTANT_ENCAPSED_STRING, T_END_HEREDOC, '"'], TRUE)) {
				$lines[] = $line;
			} else if($type === ')' and $this->isOpaqueCall($tokens, $openings, $openings[$i], $i)) {
				$lines[] = $line;
			} else if($type === ']' and $this->isOpaqueIndex($tokens, $openings, $i)) {
				$lines[] = $line;
			}

		}

		return $lines;

	}

	/**
	 * Pour chaque fermante, la position de son ouvrante. `#[` s'ouvre par le jeton `T_ATTRIBUTE` et se ferme
	 * par un `]` ordinaire : sans lui, ce `]` dépilerait l'ouvrante d'avant.
	 *
	 * @return int[]
	 */
	private static function getOpenings(array $tokens): array {

		$openings = [];
		$stack = [];

		foreach($tokens as $i => [$type]) {
			if(in_array($type, ['(', '[', T_ATTRIBUTE, '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE)) {
				$stack[] = $i;
			} else if(in_array($type, [')', ']', '}'], TRUE) and $stack !== []) {
				$openings[$i] = array_pop($stack);
			}
		}

		return $openings;

	}

	/**
	 * Vrai quand la parenthèse `$opening` ouvre les arguments d'un appel, d'une instanciation, d'une
	 * construction du langage ou la condition d'une structure de contrôle, faux quand elle ouvre un
	 * groupe. Un `)` ou un `}` devant ne dit rien par lui-même : seul le jeton devant son ouvrante le
	 * dit (`if($a) (…)` ouvre un groupe, `f()(…)` des arguments).
	 */
	private function isArgumentParenthesis(array $tokens, array $openings, int $opening): bool {

		$controls = [T_IF, T_ELSEIF, T_WHILE, T_FOR, T_FOREACH, T_DECLARE, T_SWITCH, T_CATCH];
		$before = $tokens[$opening - 1][0] ?? NULL;

		if(in_array($before, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE, T_VARIABLE, ']', T_NEW, T_CLASS, T_ARRAY, T_ISSET, T_EMPTY, T_LIST, T_UNSET, T_EXIT, ...$controls], TRUE)) {
			return TRUE;
		}

		if($before === T_STATIC) {
			return (($tokens[$opening - 2][0] ?? NULL) === T_NEW);
		}

		if($before === ')' and isset($openings[$opening - 1])) {
			return in_array($tokens[$openings[$opening - 1] - 1][0] ?? NULL, $controls, TRUE) === FALSE;
		}

		if($before === '}' and isset($openings[$opening - 1])) {
			$brace = $openings[$opening - 1];
			return ($tokens[$brace][0] === T_DOLLAR_OPEN_CURLY_BRACES or in_array($tokens[$brace - 1][0] ?? NULL, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, '$'], TRUE));
		}

		return FALSE;

	}

	/**
	 * Le `)` de `$closing`, suivi de `(`, ferme une cible d'appel qui ne se lit pas : `array(…)`, l'appel
	 * d'une fonction, ou un groupe que `isOpaqueGroup()` refuse.
	 */
	private function isOpaqueCall(array $tokens, array $openings, int $opening, int $closing): bool {

		if(($tokens[$opening - 1][0] ?? NULL) === T_ARRAY or ($opening > 0 and self::getFunctionCall($tokens, $opening - 1) !== NULL)) {
			return TRUE;
		}

		if($this->isArgumentParenthesis($tokens, $openings, $opening)) {
			return FALSE;
		}

		return $this->isOpaqueGroup($tokens, $openings, $opening, $closing, FALSE);

	}

	/**
	 * Le groupe de `$opening` à `$closing` ne dit pas ce qu'il rend : il n'a ni variable ni appel, ou,
	 * hors de `new`, il porte au premier niveau un `.` ou une chaîne. Une closure, un attribut ou un
	 * `new` en tête l'écarte, le corps d'une `fn` ne compte pas, et un groupe imbriqué se juge comme son parent :
	 * seule une parenthèse d'arguments vaut appel.
	 */
	private function isOpaqueGroup(array $tokens, array $openings, int $opening, int $closing, bool $new): bool {

		if(in_array($tokens[$opening + 1][0] ?? NULL, [T_FN, T_FUNCTION, T_STATIC, T_NEW, T_ATTRIBUTE], TRUE)) {
			return FALSE;
		}

		$concat = FALSE;
		$string = FALSE;
		$variable = FALSE;
		$call = FALSE;
		// Pour chaque ouvrante en cours, vrai quand elle compte comme un niveau : tout sauf un groupe.
		$levels = [];

		for($j = $opening + 1; $j < $closing; $j++) {

			$type = $tokens[$j][0];
			$depth = count(array_filter($levels));

			if($type === T_FN and $depth === 0) {
				break;
			}

			if($type === T_VARIABLE) {
				$variable = TRUE;
			}

			if(in_array($type, ['(', '[', T_ATTRIBUTE, '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE)) {
				$arguments = ($type !== '(' or $this->isArgumentParenthesis($tokens, $openings, $j));
				$call = ($call or ($type === '(' and $arguments));
				$levels[] = $arguments;
				continue;
			}

			if(in_array($type, [')', ']', '}'], TRUE)) {
				array_pop($levels);
				continue;
			}

			if($depth === 0) {
				$concat = ($concat or $type === '.');
				$string = ($string or in_array($type, [T_CONSTANT_ENCAPSED_STRING, '"', T_START_HEREDOC], TRUE));
			}

		}

		if($variable === FALSE and $call === FALSE) {
			return TRUE;
		}

		return ($new === FALSE and ($concat or $string));

	}

	/**
	 * Le `]` de `$closing`, suivi de `(`, termine une suite d'indices dont la base ne se lit pas : un
	 * tableau écrit, une chaîne, une constante, `array(…)` ou un groupe. Une variable, une propriété,
	 * `${…}` ou le résultat d'un appel se lisent par leur nom.
	 */
	private function isOpaqueIndex(array $tokens, array $openings, int $closing): bool {

		$opening = $openings[$closing] ?? NULL;

		if($opening === NULL) {
			return FALSE;
		}

		while(($tokens[$opening - 1][0] ?? NULL) === ']' and isset($openings[$opening - 1])) {
			$opening = $openings[$opening - 1];
		}

		$base = $tokens[$opening - 1][0] ?? NULL;

		if($base === T_VARIABLE or $base === '}') {
			return FALSE;
		}

		if($base === T_STRING and in_array($tokens[$opening - 2][0] ?? NULL, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], TRUE)) {
			return FALSE;
		}

		if($base === ')' and isset($openings[$opening - 1])) {
			$group = $openings[$opening - 1];
			return (($tokens[$group - 1][0] ?? NULL) === T_ARRAY or $this->isArgumentParenthesis($tokens, $openings, $group) === FALSE);
		}

		return TRUE;

	}

	/** @return int[] */
	private function findEval(array $tokens): array {

		$lines = [];

		foreach($tokens as $i => [$type, , $line]) {

			if(
				$type === T_EVAL and
				in_array($tokens[$i - 1][0] ?? NULL, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], TRUE) === FALSE
			) {
				$lines[] = $line;
			}

		}

		return $lines;

	}

	/**
	 * L'opérateur d'exécution, `` `commande` ``, qui vaut `shell_exec()`.
	 *
	 * @return int[]
	 */
	private function findBacktick(array $tokens): array {

		$lines = [];
		$open = FALSE;

		foreach($tokens as [$type, , $line]) {

			if($type === '`') {

				if($open === FALSE) {
					$lines[] = $line;
				}

				$open = ($open === FALSE);

			}

		}

		return $lines;

	}

	public function testDetectors(): void {

		$tokens = SentinelLib::getTokens(<<<'PHP'
			<?php
			$a = $$b;
			$c = $e->$d();
			$c = $e->{$d}();
			$c = $e?->$d;
			$c = A::$d();
			$c = A::$d;
			$c = $e->d();
			$f = call_user_func('g');
			function h(callable $i): void {}
			$j = is_callable($k);
			$l = array_map('intval', $m);
			$l = array_map(intval(...), $m);
			$l = array_filter($m, [$this, 'n']);
			$l = array_filter($m, fn($o) => $o > 0);
			$l = array_filter($m);
			$p = 'q';
			$r = $p();
			$p = fn() => 1;
			$t = $p();
			$p = 'q';
			function aa(\Closure $p) { return $p(); }
			function ab(string $p = 'q') { return $p(); }
			function ac($p) { return $p(); }
			$q = 'r'; $s = function() use ($q) { return $q(); }; $u = fn() => $q();
			extract($u);
			eval('$v = 1;');
			exec('w');
			$x = `y`;
			$e->exec('z');
			$l = array_map(['A', 'b'][0], $m);
			$e->eval('1');
			'system'('id');
			('sys'.'tem')();
			[$o, 'm']();
			new ReflectionFunction('system');
			Closure::fromCallable('system');
			$f = [$o, 'm']; $f();
			$g = array($o, 'm'); $g();
			array('A', 'b')();
			($a.$b)();
			echo ('a'.'b')();
			if($a) ('a'.'b')();
			if($a) {} ('a'.'b')();
			(('a'.'b'))();
			($a ?? 'b')();
			(B)();
			['b'][0]();
			B[0]();
			(['b'])[0]();
			new ('A'.'B')();
			\Closure::fromCallable('x');
			'Closure'::fromCallable('x');
			new \ReflectionFunction('x');
			strrev('x')();
			ob_start('y');
			(fn() => 1)();
			$x['k']();
			$this->m['k']();
			(self::f())();
			((($a)))();
			new ($m::class)();
			new ReflectionFunction($c);
			$units = [];
			($a ?? fn() => 'b'.'c')();
			if($a) {}
			foreach($a as $b) {}
			X::new();
			$h = [$o, 'm', ]; $h();
			$k = ([$o, 'm']); $k();
			namespace\exec('w');
			new namespace\ReflectionFunction('x');
			(fn(#[A] $x) => $x)(1);
			class B { function f() { ('sys'.'tem' ?: g(#[A] fn() => 1))('id'); } }
			(#[A] fn() => 1)();
			PHP);

		$this->assertEquals([2], $this->findVariableVariable($tokens), 'variableVariable');
		$this->assertEquals([3, 4, 5, 6], $this->findDynamicMember($tokens), 'dynamicMember');
		$this->assertEquals([9], $this->findFunction($tokens, self::CALL_USER_FUNCTIONS), 'callUserFunction');
		$this->assertEquals([10], $this->findCallableType($tokens), 'callableType');
		$this->assertEquals([12, 14, 56], $this->findStringCallback($tokens), 'stringCallback');
		$this->assertEquals([18, 23, 25, 25, 38, 39, 69, 70], $this->findStringVariableCall($tokens), 'stringVariableCall');
		$this->assertEquals([33, 34, 35, 36, 37, 40, 41, 42, 43, 44, 45, 46, 47, 48, 49, 50, 51, 52, 53, 54, 55, 72, 74], $this->findIndirectCall($tokens), 'indirectCall');
		$this->assertEquals([26], $this->findFunction($tokens, ['extract', 'compact', 'create_function']), 'extract');
		$this->assertEquals([27], $this->findEval($tokens), 'eval');
		$this->assertEquals([28, 71, 29], array_merge($this->findFunction($tokens, self::EXECUTION_FUNCTIONS), $this->findBacktick($tokens)), 'execution');

	}

	public function testVariableVariable(): void {
		$this->assertRatchet('variableVariable', self::VARIABLE_VARIABLE, '$$nom ou ${…}, à remplacer par un tableau à clés');
	}

	public function testDynamicMember(): void {
		$this->assertRatchet('dynamicMember', self::DYNAMIC_MEMBER, '->$nom, ->{…} ou ::$nom(), à remplacer par l\'appel nommé ou une \\Closure qui le fait');
	}

	public function testCallUserFunction(): void {
		$this->assertRatchet('callUserFunction', self::CALL_USER_FUNCTION, 'call_user_func(), à remplacer par $rappel(…) sur une \\Closure');
	}

	public function testCallableType(): void {
		$this->assertRatchet('callableType', self::CALLABLE_TYPE, 'callable comme type, à écrire \\Closure');
	}

	public function testStringCallback(): void {
		$this->assertRatchet('stringCallback', self::STRING_CALLBACK, 'rappel passé par chaîne ou tableau, à écrire intval(...), Classe::methode(...) ou fn() =>');
	}

	public function testStringVariableCall(): void {
		$this->assertRatchet('stringVariableCall', self::STRING_VARIABLE_CALL, '$nom() sur une chaîne, à écrire l\'appel par son nom');
	}

	public function testIndirectCall(): void {
		$this->assertRatchet('indirectCall', [], 'appel d\'une cible qui se calcule sans nom (chaîne, groupe, indice, résultat de fonction, new (…), ReflectionFunction, fromCallable), à écrire par le nom de la fonction ou de la méthode, ou par une \\Closure');
	}

	public function testExtract(): void {
		$this->assertRatchet('extract', [], 'extract(), compact() ou create_function(), à remplacer par des variables nommées');
	}

	public function testEval(): void {
		$this->assertRatchet('eval', self::EVAL, 'eval()');
	}

	public function testExecution(): void {
		$this->assertRatchet('execution', self::EXECUTION, 'commande du système (exec, proc_open, shell_exec, system, passthru, popen, `…`), à déclarer dans EXECUTION, où chaque fichier dit par son chemin ce qu\'il lance ; un test qui joue du JS sous node passe par Test::evalNode() et n\'a rien à déclarer');
	}

}
?>
