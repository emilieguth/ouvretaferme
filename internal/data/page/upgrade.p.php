<?php
/**
 * Met la base au niveau du code : les scripts de la base commune (`migration/*.php` et le `migration/` des
 * packages installés), puis les bases des structures.
 * php framework/lime.php -e prod data/upgrade
 * php framework/lime.php -e prod data/upgrade accept=<date>-<slug>
 * php framework/lime.php -e dev data/upgrade dry=1
 * php framework/lime.php -e dev data/upgrade only=<date>-<slug>
 * php framework/lime.php -e prod data/upgrade:status [format=json]
 *
 * `dry=1` dit ce qui reste à jouer sans rien écrire, et s'arrête avant les bases des structures, dont
 * `MigrateLib` n'a pas de lecture à blanc. `only=` borne la suite à un script, celui d'une migration
 * qu'on joue seule, derrière le témoin du plancher. `accept=` nomme l'irréversible qu'on accepte de jouer en
 * production et sur la démo, et lui seul : la dev et le bac à sable le jouent sans accord.
 *
 * Un script qui attend une étape que la dernière mise en production a retenue (`UpgradeLib::getAwaiting()`) reste
 * à jouer, au terminal comme sous l'exécutant : `<nom> : ATTEND l'étape <N> de <fichier>`. Comme derrière un script
 * en attente, les bases des structures attendent avec lui. `reprendre` le joue une fois l'étape reprise. Sans
 * `only=`, la commande finit `REUSSI` en 0 : la mise en production finit sur ses étapes retenues. Avec `only=` sur un
 * tel script, rien ne se joue, et elle finit `EN ATTENTE` en 2. Sans package de mise en production, ou sans étape
 * retenue, rien ne change.
 *
 * Un script borné par `SERVERS` à d'autres serveurs que celui-ci se passe (`<nom> : AILLEURS, se joue sur …`),
 * sans arrêter la suite, et `data/upgrade:status` ne le rend pas. La dev les joue tous.
 *
 * Code de sortie : 0 quand tout est joué, 2 quand la suite attend (un `NOT_BEFORE` à venir, un
 * irréversible non accepté), 1 sur un échec. La dernière ligne le dit, `REUSSI : …`, `EN ATTENTE : … Suite : …`
 * ou `ECHEC : … Suite : …`, avec la commande à taper ensuite, et rien ne s'imprime après elle.
 */
new Page()
	->cli('index', function($data) {

		// La commande ne recopie qu'un nom de script de forme valide : la personne la retape
		$only = (preg_match(\data\MigrationPlayLib::NAME, GET('only')) === 1) ? GET('only') : '<date>-<sujet>';
		$command = 'php framework/lime.php -e '.LIME_ENV.' data/upgrade'.(get_exists('dry') ? ' dry=1' : '').(get_exists('only') ? ' only='.$only : '');

		// Une levée suit le chemin du gestionnaire de Route.php, `ErrorPhpLib::handle()` compris, sauf sa ligne
		// d'état, qu'il imprimerait après la dernière ligne
		try {

			$scripts = \data\UpgradeLib::getScripts(\data\UpgradeLib::getDirectories());

			// Les étapes retenues, par le même canal que la route du commit en production. Lues sur la suite entière :
			// un script attend aussi à travers un autre qu'`only=` laisse de côté
			$retained = \main\HeadLib::getRun()['retenues'] ?? [];
			$awaiting = \data\UpgradeLib::getAwaiting($scripts, array_column($retained, 'fichier'));

			if(get_exists('only')) {
				$scripts = \data\UpgradeLib::restrict($scripts, GET('only'));
				$awaiting = array_intersect_key($awaiting, $scripts);
			}

			$awaitedEnd = NULL;

			foreach($awaiting as $name => $file) {

				$step = array_find($retained, fn(array $step) => $step['fichier'] === $file);
				echo $name.' : ATTEND l\'étape '.$step['etape'].' de '.$file.', retenue par la mise en production'."\n";

				// Le script qu'`only=` vise attend : rien ne se joue, la commande finit en attente
				if($name === GET('only')) {
					$awaitedEnd = \data\UpgradeLib::getAwaitingEnd($name, $file, $step['etape']);
				}

			}

			$scripts = \data\UpgradeLib::exclude($scripts, array_keys($awaiting));

			// En dev, un changement de schéma attend les passes de tests en cours et en retient de nouvelles
			// jusqu'à la fin du processus, comme `dev/test:schema`.
			if(
				LIME_ENV === ENV_DEV and
				get_exists('dry') === FALSE
			) {
				\dev\TestLockLib::take(\dev\TestLockLib::SCHEMA, 'data/upgrade'.(get_exists('only') ? ' only='.GET('only') : ''));
			}

			$result = ($awaitedEnd === NULL) ? \data\UpgradeLib::play($scripts, dry: get_exists('dry'), accept: GET('accept')) : ['played' => [], 'waiting' => NULL];

			// Les doNN des structures peuvent lire ce que le script en attente devait poser : ils attendent avec lui.
			if(
				$result['waiting'] === NULL and
				get_exists('dry') === FALSE and
				get_exists('only') === FALSE and
				$awaiting === []
			) {
				\data\MigrateLib::all();
			}

		} catch(\Throwable $e) {

			// Une connexion perdue annule seule sa transaction, et l'erreur d'origine reste à enregistrer
			try {
				\ModuleModel::rollBackEverything();
			} catch(\Exception) {
			}

			\dev\ErrorPhpLib::handle($e);

			echo \data\MigrationPlayLib::getEnd('ECHEC', 'data/upgrade s\'arrête sur une erreur, '.preg_replace('/\s+/', ' ', trim($e->getMessage())), $command)."\n";

			$action = new VoidAction();
			$action->setExitCode(\data\UpgradeLib::EXIT_FAILED);
			throw $action;

		}

		if($awaitedEnd !== NULL) {

			echo $awaitedEnd."\n";

			$action = new VoidAction();
			$action->setExitCode(\data\UpgradeLib::EXIT_WAITING);
			throw $action;

		}

		if($result['waiting'] !== NULL) {

			echo \data\UpgradeLib::getWaitingEnd($result['waiting'], $result['until'], $command)."\n";

			$action = new VoidAction();
			$action->setExitCode(\data\UpgradeLib::EXIT_WAITING);
			throw $action;

		}

		if(get_exists('dry')) {
			$done = 'lecture à blanc, aucun script n\'a été joué';
		} else if(get_exists('only')) {
			$done = GET('only').' est au niveau du code';
		} else if($awaiting !== []) {
			$done = 'les scripts sont au niveau du code, sauf ceux qui attendent une étape retenue, et les bases des structures les attendent';
		} else {
			$done = 'les scripts et les bases des structures sont au niveau du code';
		}

		echo \data\MigrationPlayLib::getEnd('REUSSI', $done)."\n";

	})
	/**
	 * Ce que porte l'installation, sans rien jouer : la tête du code, l'état de chaque script, ce que les
	 * modules déclarent et que la base n'a pas, et les bases de structure en retard. Sort en 2 quand il
	 * reste quelque chose à jouer, pour un appelant qui ne lit que le code de sortie.
	 */
	->cli('status', function($data) {

		// Sans le délai de la lecture à distance : la ligne de commande attend la fin de chaque `check()`.
		$migrations = \data\UpgradeLib::getMigrations(\data\UpgradeLib::getDirectories(), seconds: 3600);

		$status = [
			'head' => \data\UpgradeLib::getHead(),
			'schemaMissing' => $migrations['schemaMissing'],
			'scripts' => $migrations['scripts'],
			'structures' => \data\UpgradeLib::countStructures(),
		];

		if(GET('format') === 'json') {
			echo json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
		} else {

			echo 'Tête : '.($status['head'] ?? 'inconnue')."\n";

			foreach($status['scripts'] as $name => $state) {
				echo $name.' : '.$state."\n";
			}

			echo 'Schéma manquant : '.($status['schemaMissing'] === [] ? 'aucun' : implode(', ', $status['schemaMissing']))."\n";
			echo 'Structures en retard sur la version '.(\data\MigrateLib::VERSION * 10).' : '.$status['structures']['late'].', verrouillées : '.$status['structures']['locked']."\n";

		}

		$pending = array_diff($status['scripts'], [\data\UpgradeLib::STATE_DONE]);

		if(
			$pending !== [] or
			$status['schemaMissing'] !== []
		) {
			$action = new VoidAction();
			$action->setExitCode(\data\UpgradeLib::EXIT_WAITING);
			throw $action;
		}

	});
?>
