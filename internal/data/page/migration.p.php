<?php
/**
 * Lit une migration à étapes de `migration/` (`migration/README.md`, « Le format à étapes »), et montre,
 * contrôle ou joue ses étapes sur le serveur où la commande est lancée.
 * php framework/lime.php -e prod data/migration file=<date>-<slug> [format=json]
 * php framework/lime.php -e prod data/migration file=<date>-<slug> [step=N] show=1
 * php framework/lime.php -e prod data/migration file=<date>-<slug> [step=N] check=1
 * php framework/lime.php -e prod data/migration file=<date>-<slug> [step=N] plan=1 [start="AAAA-MM-JJ HH:MM"]
 * php framework/lime.php -e prod data/migration file=<date>-<slug> step=N play=1 [value[<nom>]=…] [start="AAAA-MM-JJ HH:MM"] [accept=N]
 * php framework/lime.php -e prod data/migration file=<date>-<slug> step=N play=1 alone=1 [start="AAAA-MM-JJ HH:MM"]
 * php framework/lime.php -e prod data/migration file=<date>-<slug> step=N back=1
 * php framework/lime.php -e prod data/migration file=<date>-<slug> step=N declare=1 way=terminal|ordre [account=<compte>] [constat=1|attended=1]
 * php framework/lime.php -e prod data/migration file=<date>-<slug> step=N block=1 [executor=<chemin absolu>]
 * php framework/lime.php -e prod data/migration file=<date>-<slug> stdin=1 step=N block=1 [executor=<chemin absolu>] < <fichier>
 * php framework/lime.php -e prod data/migration file=<date>-<slug> stdin=1 [show=1|plan=1] < <fichier>
 * php framework/lime.php -e prod data/migration file=<date>-<slug> stdin=1 step=N back=1 < <fichier>
 * php framework/lime.php -e dev data/migration file=<cas> corpus=1 …
 *
 * Sans `show`, `check`, `plan` ni `play`, la commande rend la lecture du fichier : ses étapes typées et ses
 * refus. Une option ne vaut que par `=1`. `show` imprime ce qu'on tape pour chaque étape. `check` lance
 * les blocs `php controle` et rend un verdict par étape, DEJA JOUEE, A JOUER, AILLEURS, SANS CONTROLE ou
 * ILLISIBLE. Ces blocs y tournent sous un compte MySQL en lecture seule
 * (`MigrationPlayLib::readOnly()`) : un bloc que MySQL arrête pour une écriture, ou qui ne trouve pas ce
 * compte sur le serveur, répond ILLISIBLE avec une phrase qui le dit. `play` joue une étape de nature
 * php, configure ou crontab, puis relance son contrôle ; il refuse tant qu'une étape en amont répond A
 * JOUER ou ILLISIBLE. Le contrôle d'une crontab se lit dans la crontab du compte, et son jeu y pose ou
 * en retire les lignes du bloc qui portent l'environnement du serveur (`MigrationPlayLib::writeCrontab()`). `plan` dit par étape ce que ce serveur en ferait maintenant, sans lancer ni contrôle ni
 * requête (`MigrationPlayLib::getPlan()`) : `seule`, `script`, `ailleurs`, `hors`, ou `arret` avec son
 * code. L'étape `script` d'un script que sa déclaration `SERVERS` borne à d'autres serveurs sort `ailleurs`,
 * dès que son `.php` est sur le disque : au plan, sous `check` où elle répond AILLEURS sans que le script
 * soit lu, sous `play` où elle ne retient plus ce qui la suit, et sous `show` qui montre la commande de
 * `data/upgrade` pour l'un de ses serveurs. `format=json` rend la même chose en json, sous la forme que documente `MigrationFormatLib` ;
 * celui de `plan` porte son propre numéro `format`, `MigrationPlayLib::PLAN_FORMAT`, sauf quand le
 * fichier ou la commande sont refusés, où il garde celui du lecteur. `corpus=1` lit un
 * cas de `test/migration-format/` du paquet (`MigrationPlayLib::getCorpus()`) au lieu de `migration/`, en dev seulement.
 *
 * `stdin=1` lit le texte du fichier sur l'entrée standard au lieu de `migration/`, `file=` gardant son
 * nom : c'est par là qu'un fichier pas encore tiré se lit. Ce texte ne vient pas du dépôt, donc rien
 * de lui ne se lance : `stdin=1` est refusé avec `check` et `play`. Avec `show=1`, la sortie dit en
 * tête, et le json par sa clé `notice`, que les commandes montrées jouent le fichier de `migration/`
 * qui porte ce nom, pas le texte lu.
 *
 * `alone=1`, avec `play=1 step=N`, est le jeu sans personne : il refuse (code `seule`) une étape que le
 * plan ne dit pas `seule` à l'heure du jeu (`MigrationPlayLib::getAloneRefusal()`), et lance les
 * contrôles, ceux de l'amont comme ceux de l'étape, sous le compte en lecture seule, ainsi que le bloc
 * `jouer` d'une étape `php` qui dit `Écrit : non` (`MigrationPlayLib::attempt()`). Il n'admet ni
 * `accept` ni valeur, qui demandent quelqu'un. Il n'ajoute que des refus : ceux de `play=1` restent dus
 * derrière. Le json de `play` dit par `launched` si la commande de l'étape est partie.
 *
 * `start=`, avec `show=1`, `plan=1` ou `play=1`, porte l'heure de début du déroulé, `AAAA-MM-JJ HH:MM` à
 * l'heure de Paris, la seule source d'une valeur que le fichier dit venir du « début du déroulé » :
 * `value[<nom>]=` ne la remplace pas. Elle ne demande personne, `alone=1` l'admet, et le plan ne s'arrête
 * plus `valeur` sur elle quand `start=` la porte. L'exécutant de Mycelium la lit dans le nom de sa copie.
 *
 * `back=1`, avec `step=N`, joue le geste inverse d'une étape crontab, une ligne posée retirée ou une ligne
 * retirée reposée, sous les gardes du jeu (`MigrationPlayLib::back()`). Il se tape par une personne, une
 * fois le code ramené : l'exécutant de Mycelium l'affiche après `revenir`, sans le lancer. Sa réponse est
 * celle de `play`. Il s'admet avec `stdin=1`, le seul mode qui le fasse : le code ramené ne porte plus le
 * fichier, et ce qu'il écrit ne vient pas du texte lu, puisqu'une ligne ne se repose que si la crontab du
 * dépôt la porte et ne se retire que si elle ne la porte plus, et qu'aucun bloc n'y est lancé.
 *
 * `block=1`, avec `step=N`, imprime le bloc qu'une personne colle dans un terminal de ce serveur pour faire
 * l'étape, et ne lance rien (`MigrationPlayLib::getBlock()`) : le bloc vérifie son compte, entre dans le
 * dossier de l'application, relit le contrôle, joue, relit et finit par sa ligne `VERDICT`. Il demande
 * lui-même les valeurs de l'étape, d'où le refus de `value`, `accept` et `start`. `executor=` nomme le
 * script de l'exécutant de Mycelium par son chemin absolu : le bloc lance alors sa reprise, `reprendre
 * fait=<fichier> etape=<N>`, sur reussi comme sur déjà fait. `stdin=1` s'y admet comme avec `show=1` :
 * rien n'est lancé, et le bloc joue par `play=1` le fichier de `migration/` qui porte ce nom. Un geste
 * n'a pas de bloc, et une étape d'un autre serveur n'en a pas ici : les deux sont refusés. Avec `executor=`,
 * une étape irréversible ou à lire avant est refusée aussi, comme une étape dont le bloc vérifie un autre
 * compte que celui qui lance la route (root compris, et `www-data` pour une étape sans clé Compte) : l'exécutant
 * écrit le bloc dans un fichier en 0600 du compte du clone, que personne ne lit avant de le lancer et
 * qu'aucun autre compte ne lit (`MigrationPlayLib::getRefusalExecutor()`). Son arrêt renvoie alors à
 * `show=1`, qui imprime ce que l'étape efface, le texte à lire et les commandes.
 *
 * Une étape jouée, déjà jouée ou sans objet par `play=1` s'inscrit dans la table du serveur
 * (`\migration\HistoryLib`), avec l'empreinte git du fichier lu dans `migration/`, et `back=1` en retire la
 * ligne de l'étape qu'il défait. Le corpus ne s'y inscrit pas.
 *
 * `declare=1`, avec `step=N`, inscrit l'étape déclarée faite, celle qu'un `reprendre fait=` de l'exécutant
 * de Mycelium tient pour faite (`MigrationPlayLib::attemptDeclaration()`) : `way=` dit par où la déclaration
 * est venue, `terminal` ou `ordre`, et `account=` le compte qui l'a tapée, au terminal seulement. Il refuse
 * `stdin=1` et le corpus : l'empreinte inscrite est celle du fichier de `migration/`. Le contrôle de
 * l'étape, rejoué, décide : DEJA JOUEE l'inscrit déjà jouée, sans voie ni compte, A JOUER refuse et dément la
 * déclaration que le serveur porte de l'étape, aucun verdict refuse, et seule une étape sans contrôle s'inscrit
 * déclarée. Il imprime la ligne écrite, et celle qu'elle
 * remplace, une déclaration ou le constat d'un ancien texte du fichier, ou dit qu'une ligne de l'étape était
 * déjà là, qu'il ne remplace pas. Avec `constat=1`, une étape sans contrôle est refusée
 * elle aussi, et seul le contrôle écrit, DEJA JOUEE la ligne déjà jouée, A JOUER le démenti d'une déclaration :
 * c'est le constat sans personne de l'exécutant et de la passe des ordres.
 * Un contrôle bash ou sql que ce processus ne relit pas, sous un autre compte ou par mysql, refuse `compte` et
 * renvoie au bloc, qui le relit puis déclare avec `relu=1`, seule voie où cette étape se déclare sans lui.
 * Le même bloc, quand il lit A JOUER, dément la déclaration avant de jouer par `declare=1 deny=1 way=terminal`
 * (`MigrationPlayLib::attemptDenial()`), qui ne relit rien, ne vaut que pour une étape dont seul le bloc relit le
 * contrôle, et ne peut que rendre l'étape due.
 *
 * L'environnement n'est jamais lu dans le fichier : c'est celui de la machine, que `-e` redit. Les
 * branches qui en dépendent passent par `MigrationPlayLib::getServer()`, dont le docblock dit ce que les
 * tests en jouent hors dev.
 *
 * Code de sortie : 0 quand tout est lu, joué ou déjà joué, 2 sur un refus ou quand il reste à jouer,
 * 1 sur un échec. Hors `format=json`, la dernière ligne le dit : `REUSSI : …`, `EN ATTENTE : … Suite : …`,
 * `ECHEC : … Suite : …`, ou `ECHEC : rien n'a été lancé, … Suite : …` sur un refus, avec la commande à taper
 * ensuite.
 */
new Page()
	->cli('index', function($data) {

		$json = (GET('format') === 'json');
		$name = GET('file');
		$server = \data\MigrationPlayLib::getServer(LIME_ENV);

		// Les commandes de la dernière ligne ne recopient qu'un nom de fichier valide : la personne les retape
		$named = (preg_match(get_exists('corpus') ? \data\MigrationPlayLib::NAME_CORPUS : \data\MigrationPlayLib::NAME, $name) === 1) ? $name : '<date>-<sujet>';
		$route = 'php framework/lime.php -e '.LIME_ENV.' data/migration file='.$named.(get_exists('corpus') ? ' corpus=1' : '');
		$shown = fn(?int $number = NULL) => $route.(($number === NULL) ? '' : ' step='.$number).' show=1';
		$start = get_exists('start') ? GET('start') : NULL;

		// La commande qui joue l'étape, accord et valeurs compris, ou sa lecture quand elle se fait à la main
		$play = function(array $step) use ($named, $server, $shown, $start): string {

			$commands = \data\MigrationPlayLib::show($step, $named, $server, GET('value', 'array'), get_exists('corpus'), start: $start);

			return ($commands['manual'] or $commands['play'] === NULL) ? $shown($step['number']) : $commands['play'];

		};

		$end = \data\MigrationPlayLib::getEnd(...);

		$answer = function(array $payload, string $text, string $last, int $code = 0, int $format = \data\MigrationFormatLib::FORMAT) use ($json, $name): void {

			if($json) {
				echo json_encode(['format' => $format, 'file' => $name] + $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
			} else {
				echo $text.$last."\n";
			}

			if($code !== 0) {
				$action = new VoidAction();
				$action->setExitCode($code);
				throw $action;
			}

		};

		$refuse = fn(string $code, string $message, array $more = [], ?string $next = NULL) => $answer(
			['refusal' => ['code' => $code, 'message' => $message] + $more],
			'REFUS '.$code.'. '.$message."\n",
			$end('ECHEC', 'rien n\'a été lancé, '.\data\MigrationPlayLib::getCause($message).' ('.$code.')', $next ?? $shown()),
			\data\MigrationPlayLib::EXIT_REFUSED
		);

		// Une option ne vaut que par « =1 » : « play=0 » ne doit ni jouer ni passer pour une lecture.
		foreach(['show', 'check', 'plan', 'play', 'back', 'declare', 'block', 'corpus', 'stdin', 'alone', 'constat', 'attended', 'relu', 'deny'] as $option) {

			if(get_exists($option) and GET($option) !== '1') {
				$refuse('commande', $option.' ne s\'écrit que '.$option.'=1.');
			}

		}

		$mode = array_values(array_filter(['show', 'check', 'plan', 'play', 'back', 'declare', 'block'], get_exists(...)));

		if(count($mode) > 1) {
			$refuse('commande', 'show, check, plan, play, back, declare et block ne se demandent pas ensemble.');
		}

		if(get_exists('executor') and $mode !== ['block']) {
			$refuse('commande', 'executor= ne se demande qu\'avec block=1.');
		}

		// Le bloc demande ses valeurs dans le terminal, et la carte de Mycelium dit au-dessus de lui ce qui se perd
		if($mode === ['block'] and (get_exists('value') or get_exists('accept'))) {
			$refuse('commande', 'block=1 ne se demande ni avec accept ni avec une valeur : le bloc les demande lui-même.');
		}

		// Recopié nu dans le bloc, que le terminal lance
		if(get_exists('executor') and preg_match(\data\MigrationPlayLib::BLOCK_EXECUTOR, GET('executor')) !== 1) {
			$refuse('commande', 'executor= nomme le script php de l\'exécutant par son chemin absolu, sans segment qui commence par un point.');
		}

		if((get_exists('way') or get_exists('account')) and $mode !== ['declare']) {
			$refuse('commande', 'way et account ne se demandent qu\'avec declare=1.');
		}

		if(get_exists('constat') and $mode !== ['declare']) {
			$refuse('commande', 'constat=1 ne se demande qu\'avec declare=1.');
		}

		// L'exécutant de Mycelium dit par attended=1 que quelqu'un attend : la route qu'il lance a /dev/null pour entrée
		if(get_exists('attended') and ($mode !== ['declare'] or get_exists('constat'))) {
			$refuse('commande', 'attended=1 ne se demande qu\'avec declare=1, sans constat=1.');
		}

		// Seul le bloc de Mycelium l'écrit, après avoir relu le contrôle de l'étape (`MigrationPlayLib::attemptDeclaration()`) : un constat sans personne ne relit rien sur parole
		if(get_exists('relu') and ($mode !== ['declare'] or get_exists('constat'))) {
			$refuse('commande', 'relu=1 ne se demande qu\'avec declare=1, sans constat=1.');
		}

		// Seul le bloc de Mycelium l'écrit, sur A JOUER relu sous le compte de l'étape (`MigrationPlayLib::attemptDenial()`) : un
		// ordre ne tape rien au terminal, et une déclaration relue ne se dément pas dans la même commande
		if(get_exists('deny') and ($mode !== ['declare'] or get_exists('relu') or get_exists('constat') or GET('way') !== 'terminal')) {
			$refuse('commande', 'deny=1 ne se demande qu\'avec declare=1 way=terminal, sans relu=1 ni constat=1.');
		}

		if(get_exists('alone') and $mode !== ['play']) {
			$refuse('commande', 'alone=1 ne se demande qu\'avec play=1.');
		}

		if($start !== NULL and array_intersect($mode, ['show', 'plan', 'play']) === []) {
			$refuse('commande', 'start= ne se demande qu\'avec show=1, plan=1 ou play=1.');
		}

		// Un accord ou une valeur demandent quelqu'un, donc jamais le jeu sans personne.
		if(get_exists('alone') and (get_exists('accept') or get_exists('value'))) {
			$refuse('commande', 'alone=1 ne se demande ni avec accept ni avec une valeur.');
		}

		// Le texte reçu sur l'entrée n'est pas celui du dépôt : aucun de ses blocs ne se lance. `back` n'en lance
		// aucun, et ses lignes sont bornées par la crontab du dépôt (`MigrationPlayLib::back()`).
		if(get_exists('stdin') and array_intersect($mode, ['check', 'play']) !== []) {
			$refuse('commande', 'stdin=1 ne se demande ni avec check ni avec play.');
		}

		// L'empreinte d'une déclaration est celle du fichier de migration/, jamais d'un texte reçu ou du corpus.
		if((get_exists('stdin') or get_exists('corpus')) and $mode === ['declare']) {
			$refuse('commande', 'declare=1 ne se demande ni avec stdin ni avec corpus.');
		}

		if(get_exists('stdin') and get_exists('corpus')) {
			$refuse('commande', 'stdin et corpus ne se demandent pas ensemble.');
		}

		if($server === NULL) {
			$refuse('serveur', 'Cet environnement ne correspond à aucun serveur du format.', next: str_replace(' -e '.LIME_ENV.' ', ' -e <environnement> ', $shown()));
		}

		if(get_exists('corpus') and $server !== 'dev') {
			$refuse('fichier', 'Le corpus ne se lit qu\'en dev.', next: str_replace(' -e '.LIME_ENV.' ', ' -e dev ', $shown()));
		}

		if(get_exists('stdin')) {

			if(preg_match(\data\MigrationPlayLib::NAME, $name) !== 1) {
				$refuse('fichier', 'file= nomme le .md lu sur l\'entrée par sa date et son sujet, sans chemin ni extension.', next: 'ls migration');
			}

			$content = stream_get_contents(STDIN);

		} else {

			$path = get_exists('corpus')
				? \data\MigrationPlayLib::getPath($name, \data\MigrationPlayLib::getCorpus(), \data\MigrationPlayLib::NAME_CORPUS)
				: \data\MigrationPlayLib::getPath($name);

			if($path === NULL) {
				$refuse('fichier', 'file= nomme un .md de migration/ par sa date et son sujet, sans chemin ni extension.', next: get_exists('corpus') ? 'ls '.\data\MigrationPlayLib::getCorpus() : 'ls migration');
			}

			$content = file_get_contents($path);

		}

		// L'empreinte du texte joué, que la table du serveur garde : seul un fichier de migration/ en porte une.
		$blob = (get_exists('stdin') or get_exists('corpus')) ? NULL : \migration\HistoryLib::getBlob($content);

		$reading = \data\MigrationFormatLib::read($content);

		if($reading['refusals'] !== [] or $mode === []) {

			$answer(
				$reading,
				\data\MigrationPlayLib::getReadText($name, $reading),
				($reading['refusals'] === [])
					? $end('REUSSI', $name.' est lu sans refus')
					: $end('ECHEC', 'rien n\'a été lancé, la lecture de '.$name.' rend '.count($reading['refusals']).' refus', get_exists('stdin') ? $route.' stdin=1 < <fichier>' : $route),
				($reading['refusals'] === []) ? 0 : \data\MigrationPlayLib::EXIT_REFUSED
			);
			return;

		}

		$all = $reading['steps'];
		$steps = $all;

		if(get_exists('step')) {

			$steps = array_values(array_filter($steps, fn(array $step) => $step['number'] === GET('step', 'int')));

			if($steps === []) {
				$refuse('etape', 'Le fichier ne porte pas d\'étape '.GET('step').'.');
			}

		}

		$values = GET('value', 'array');

		// Avant tout usage : `show` imprime les valeurs dans une commande que quelqu'un copiera.
		foreach($values as $value) {

			// La forme la plus large : l'espace se juge étape par étape (`getRefusal()`), qui sait si un bloc emploie la valeur
			if(\data\MigrationPlayLib::isValue($value, TRUE) === FALSE) {
				$refuse('valeur-forme', \data\MigrationPlayLib::VALUE_REFUSAL);
			}

		}

		if($start !== NULL and \data\MigrationFormatLib::isDate($start) === FALSE) {
			$refuse('valeur-forme', \data\MigrationPlayLib::START_REFUSAL);
		}

		switch($mode[0]) {

			case 'show' :

				$commands = [];

				foreach($steps as $step) {
					$commands[$step['number']] = \data\MigrationPlayLib::show($step, $name, $server, $values, get_exists('corpus'), start: $start);
				}

				// Sous stdin=1, les commandes montrées nomment le fichier de migration/, pas le texte qu'on vient de lire.
				$notice = get_exists('stdin') ? \data\MigrationPlayLib::SHOWN_INPUT : NULL;

				$answer(
					['server' => $server, 'notice' => $notice, 'steps' => array_map(fn(array $step) => ['number' => $step['number'], 'title' => $step['title']] + $commands[$step['number']], $steps)],
					\data\MigrationPlayLib::getShownText($name, $steps, $commands, $notice),
					$end('REUSSI', 'les commandes de '.$name.' sont montrées')
				);
				return;

			case 'block' :

				if(get_exists('step') === FALSE) {
					$refuse('etape', 'block=1 se demande pour une étape, par step=N.');
				}

				$step = $steps[0];

				if($step['nature'] === 'geste') {
					$refuse('etape', 'Une étape geste n\'a pas de bloc : elle se fait à la main, comme son texte le dit.', next: $shown($step['number']));
				}

				if($step['nature'] !== 'script' and \data\MigrationPlayLib::isHere($step, $server) === FALSE) {
					$refuse('etape', 'L\'étape ne se fait pas sur ce serveur.', next: $shown($step['number']));
				}

				// L'exécutant lance cette route sous le compte du clone (`ExecutorLib::getRefusalAccount()`), qui écrit le fichier du bloc
				if(get_exists('executor')) {

					$refusal = \data\MigrationPlayLib::getRefusalExecutor($step, (posix_getpwuid(posix_geteuid()) ?: [])['name'] ?? NULL);

					if($refusal !== NULL) {
						$refuse('etape', $refusal, next: $shown($step['number']));
					}

				}

				$resume = get_exists('executor') ? 'php '.GET('executor').' reprendre fait='.$name.' etape='.$step['number'] : NULL;
				$block = \data\MigrationPlayLib::getBlock($step, $name, $server, NULL, LIME_DIRECTORY, $resume);

				// Le texte est le bloc seul, que l'exécutant écrit tel quel dans le fichier du terminal
				if($json) {
					echo json_encode(['format' => \data\MigrationFormatLib::FORMAT, 'file' => $name, 'step' => $step['number'], 'block' => $block], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
				} else {
					echo $block."\n";
				}
				return;

			case 'check' :

				$controls = [];
				$text = $name."\n";

				foreach($steps as $step) {

					$control = \data\MigrationPlayLib::control($step, $name, $server, readOnly: TRUE);
					$controls[$step['number']] = ['number' => $step['number'], 'title' => $step['title']] + $control;
					$text .= 'Étape '.$step['number']."\t".$control['verdict']."\n".($control['message'] !== NULL ? $control['message']."\n" : '');

				}

				$verdicts = array_column($controls, 'verdict', 'number');
				$state = \data\MigrationPlayLib::getState($steps, $verdicts);

				// L'étape qui donne son état au fichier est celle de la suite
				$subject = get_exists('step') ? 'étape '.$steps[0]['number'].' de '.$name : $name;
				$first = \data\MigrationPlayLib::getStateStep($steps, $verdicts, $state);

				// La ligne et son code viennent du même cas : l'un ne change pas sans l'autre
				[$last, $code] = match($state) {
					\data\MigrationFormatLib::VERDICT_DONE, \data\MigrationPlayLib::VERDICT_ELSEWHERE => [$end('REUSSI', $subject.', '.$state), 0],
					\data\MigrationFormatLib::VERDICT_TO_PLAY => [$end('EN ATTENTE', 'le jeu de l\'étape '.$first['number'].' de '.$name.', '.$state, $play($first)), \data\MigrationPlayLib::EXIT_REFUSED],
					\data\MigrationPlayLib::VERDICT_NONE => [$end('EN ATTENTE', 'une vérification à la main de l\'étape '.$first['number'].' de '.$name.', '.$state, $shown($first['number'])), \data\MigrationPlayLib::EXIT_REFUSED],
					\data\MigrationPlayLib::VERDICT_UNREADABLE => [$end('ECHEC', 'le contrôle de l\'étape '.$first['number'].' de '.$name.' ne rend aucun verdict, '.$state, $route.' step='.$first['number'].' check=1'), \data\MigrationPlayLib::EXIT_FAILED],
				};

				$answer(
					['server' => $server, 'state' => $state, 'steps' => array_values($controls)],
					$text.(get_exists('step') ? '' : "Fichier\t".$state."\n"),
					$last,
					$code
				);
				return;

			case 'plan' :

				// Le plan se juge sur toutes les étapes, une étape s'arrêtant sur celles qu'elle suit : `step=` n'en retient ensuite que la ligne.
				$now = \Clock::format('Y-m-d H:i');
				$numbers = array_column($steps, 'number');
				// Le script du fichier se lit sur le disque, sous stdin=1 aussi : avant le tirage il n'y est pas encore
				$elsewhere = \data\MigrationPlayLib::getScriptElsewhere($name, $server);
				$plan = array_values(array_filter(\data\MigrationPlayLib::getPlan($all, $server, $now, elsewhere: $elsewhere, start: $start), fn(array $line) => in_array($line['number'], $numbers, TRUE)));

				$answer(
					['server' => $server, 'now' => $now, 'steps' => $plan],
					\data\MigrationPlayLib::getPlanText($name, $plan),
					$end('REUSSI', 'le plan de '.$name.' est rendu'),
					format: \data\MigrationPlayLib::PLAN_FORMAT
				);
				return;

			case 'play' :
			case 'back' :

				if(get_exists('step') === FALSE) {
					$refuse('etape', $mode[0].' joue une étape, que step= nomme.');
				}

				$step = $steps[0];

				// En dev, une étape qui écrit attend les passes de tests en cours et en retient de nouvelles
				// jusqu'à la fin du processus, comme `data/upgrade`.
				$before = function() use ($server, $step, $name): void {

					if($server === 'dev' and $step['writes']) {
						\dev\TestLockLib::take(\dev\TestLockLib::SCHEMA, 'data/migration file='.$name.' step='.$step['number']);
					}

				};

				$attempt = ($mode[0] === 'back')
					? \data\MigrationPlayLib::back($step, $name, $server, $before)
					: \data\MigrationPlayLib::attempt(
						$all, $step, $name, $server, \Clock::format('Y-m-d H:i'), $values,
						get_exists('accept') ? GET('accept', 'int') : NULL,
						alone: get_exists('alone'),
						before: $before,
						blob: $blob,
						start: $start
					);

				if($attempt['refusal'] !== NULL) {

					// L'accord manquant se tape tel que la commande montrée le porte, tout autre refus se relit
					$refuse($attempt['refusal']['code'], $attempt['refusal']['message'], array_diff_key($attempt['refusal'], ['code' => NULL, 'message' => NULL]), ($attempt['refusal']['code'] === 'irreversible') ? $play($step) : $shown($step['number']));

				}

				$played = $attempt['played'];
				$subject = 'étape '.$step['number'].' de '.$name.', '.$played['state'];

				[$last, $code] = match($played['state']) {
					\data\MigrationPlayLib::STATE_PLAYED, \data\MigrationPlayLib::STATE_DONE, \data\MigrationPlayLib::STATE_SKIPPED => [$end('REUSSI', $subject), 0],
					\data\MigrationPlayLib::STATE_STOPPED => [$end('EN ATTENTE', 'une lecture de la sortie de l\'étape '.$step['number'].' de '.$name.', qui remplit sa condition d\'arrêt', $shown($step['number'])), \data\MigrationPlayLib::EXIT_REFUSED],
					\data\MigrationPlayLib::STATE_FAILED => [$end('ECHEC', $subject, $route.' step='.$step['number'].' check=1'), \data\MigrationPlayLib::EXIT_FAILED],
					// Ce qui suit se joue quand même, et le résultat inattendu se lit à qui a lancé : la commande ne finit pas sur une réussite
					\data\MigrationPlayLib::STATE_GAP => [$end('ECHEC', $subject.', résultat inattendu', $shown($step['number'])), \data\MigrationPlayLib::EXIT_FAILED],
				};

				$answer(
					['server' => $server, 'step' => $step['number']] + $played,
					$played['output'].'Étape '.$step['number']."\t".$played['state'].($played['verdict'] !== NULL ? ', '.$played['verdict'] : '')."\n".($played['message'] !== NULL ? $played['message']."\n" : ''),
					$last,
					$code
				);
				return;

			case 'declare' :

				if(get_exists('step') === FALSE) {
					$refuse('etape', 'declare=1 déclare une étape, que step= nomme.');
				}

				$way = GET('way');

				if(array_key_exists($way, \migration\HistoryLib::WAYS) === FALSE) {
					$refuse('commande', 'way= vaut terminal ou ordre.');
				}

				// Sous un ordre, la ligne ne nomme personne : l'auteur est celui de l'ordre, que Mycelium connait.
				$account = get_exists('account') ? GET('account') : NULL;

				if($account !== NULL and ($way !== 'terminal' or \data\MigrationPlayLib::isValue($account) === FALSE)) {
					$refuse('commande', 'account= nomme le compte qui tape au terminal, sous la forme d\'une valeur, sans espace. '.\data\MigrationPlayLib::VALUE_REFUSAL);
				}

				$step = $steps[0];

				if(get_exists('deny')) {

					$attempt = \data\MigrationPlayLib::attemptDenial($step, $name, $server);

					if($attempt['refusal'] !== NULL) {
						$refuse($attempt['refusal']['code'], $attempt['refusal']['message']);
					}

					$said = $attempt['denied'] ? 'sa déclaration est démentie, l\'étape redevient due' : 'aucune déclaration de l\'étape à démentir sur ce serveur';

					$answer(
						['server' => $server, 'step' => $step['number'], 'denied' => $attempt['denied']],
						'Étape '.$step['number']."\t".$said."\n",
						$end('REUSSI', 'étape '.$step['number'].' de '.$name.', '.$said)
					);
					return;

				}

				$attended = (get_exists('attended') or (function_exists('posix_isatty') and posix_isatty(STDIN)));
				$attempt = \data\MigrationPlayLib::attemptDeclaration($step, $name, $server, $blob, $way, $account, constat: get_exists('constat'), attended: $attended, reread: get_exists('relu'));

				if($attempt['refusal'] !== NULL) {
					$refuse($attempt['refusal']['code'], $attempt['refusal']['message']);
				}

				$declared = $attempt['declared'];

				if($declared['written'] === FALSE and $declared['state'] === \migration\History::ALREADY_PLAYED) {
					$said = 'une ligne de l\'étape était déjà là sous ce texte, le constat ne la remplace pas';
				} else if($declared['written'] === FALSE) {
					$said = 'une ligne de l\'étape était déjà là, la déclaration ne la remplace pas';
				} else if($declared['state'] === \migration\History::ALREADY_PLAYED) {
					$said = 'déjà jouée d\'après son contrôle, empreinte '.$blob.match($declared['replaced']) {
						NULL => '',
						\migration\HistoryLib::CONSTAT_OVER_DECLARATION => ', à la place de sa déclaration',
						\migration\HistoryLib::CONSTAT_OVER_TEXT => ', à la place de la ligne d\'un ancien texte du fichier',
					};
				} else {
					$said = 'déclarée, '.$way.($account !== NULL ? ' '.$account : '').', empreinte '.$blob;
				}

				$answer(
					['server' => $server, 'step' => $step['number']] + $declared,
					'Étape '.$step['number']."\t".$said."\n",
					$end('REUSSI', 'étape '.$step['number'].' de '.$name.', '.$said)
				);
				return;

		}

	});
?>
