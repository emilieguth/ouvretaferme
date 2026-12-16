<?php
namespace data;

/**
 * Ce que `data/migration` fait d'une étape lue : le fichier qu'elle accepte de lire, le serveur qu'elle
 * se reconnait, ce qu'elle refuse de jouer, et le code d'un bloc remis à PHP sans qu'un shell le relise.
 *
 * Lancement : dev/test package=data file=MigrationPlay
 */
class MigrationPlayTest extends \dev\TransactionTest {

	const CORPUS = __DIR__.'/migration-format';

	// Une crontab où chaque serveur trouve une ligne de Lime, un commentaire et une variable compris.
	const CRONTAB = "# m h dom mon dow command\nMAILTO=\"\"\n*/10 * * * * php /var/www/otf/framework/lime.php -e prod mycelium/cron/crontab\n*/10 * * * * php /var/www/otf/framework/lime.php -e sandbox mycelium/cron/crontab\n*/10 * * * * php /var/www/otf/framework/lime.php -e dev mycelium/cron/crontab\n";

	// La ligne que pose l'étape 8 de `compte-lecture` et que retire l'étape 3 de `script-et-suite` en production.
	const LINE = '41 3 * * * php /var/www/otf/framework/lime.php -e prod exemple/cron/exportClean';

	private ?string $crontab = NULL;

	// Les arguments de chaque appel du binaire simulé, et le contenu reçu par chaque `crontab -`.
	private array $calls = [];
	private array $written = [];

	private array $repository = [];

	// `attempt()`, `back()` et `declare=1` écrivent dans la table du serveur
	protected function getTransactionModel(): \ModuleModel {
		return \migration\History::model();
	}

	/**
	 * Aucun test ne touche la vraie crontab : le binaire est remplacé par une crontab tenue ici, le compte
	 * par celui qui possède le clone, et le fichier du dépôt par `$repository`.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->crontab = self::CRONTAB;
		$this->calls = [];
		$this->written = [];
		$this->repository = ['prod' => self::LINE."\n", 'sandbox' => '', 'dev' => ''];

		CrontabLib::$process = function(array $arguments, ?string $input): ?array {

			$this->calls[] = implode(' ', $arguments);

			if($arguments === ['-l']) {
				return ($this->crontab === NULL) ? ['status' => 1, 'output' => ''] : ['status' => 0, 'output' => $this->crontab];
			}

			$this->written[] = $input;
			$this->crontab = $input;

			return ['status' => 0, 'output' => ''];

		};

		CrontabLib::$identity = fn() => ['uid' => 33, 'owner' => 33, 'name' => 'www-data'];
		CrontabLib::$repository = fn(string $environment) => $this->repository[$environment] ?? NULL;
		CrontabLib::$lime = fn() => '/var/www/otf/framework/lime.php';

	}

	public function tearDown(): void {

		parent::tearDown();

		CrontabLib::$process = NULL;
		CrontabLib::$identity = NULL;
		CrontabLib::$repository = NULL;
		CrontabLib::$lime = NULL;

	}

	/**
	 * Le dossier lu est celui de `migration/`, éprouvé sur un dossier temporaire qui en tient lieu : la copie publique
	 * du dépôt ne publie pas les procédures `.md` de `migration/`, et un test n'écrit pas dans le dépôt.
	 */
	public function testFileIsBoundToItsDirectory(): void {

		$this->assertEquals(LIME_DIRECTORY.'/migration', MigrationPlayLib::DIRECTORY);

		$directory = sys_get_temp_dir().'/migration-'.getmypid();
		$name = '2026-11-18-fichier-du-test';

		try {

			mkdir($directory.'/sous-dossier', 0700, TRUE);
			file_put_contents($directory.'/'.$name.'.md', "# Titre\n");
			file_put_contents($directory.'/sous-dossier/'.$name.'.md', "# Titre\n");

			$this->assertEquals($directory.'/'.$name.'.md', MigrationPlayLib::getPath($name, $directory));

			foreach(['README', $name.'.md', '../migration-'.getmypid().'/'.$name, 'sous-dossier/'.$name, $name.'/../../main/secret.c', '/etc/passwd', '', $name."\n", strtoupper($name), '2026-01-01-fichier-qui-n-existe-pas'] as $refused) {
				$this->assertEquals(NULL, MigrationPlayLib::getPath($refused, $directory), json_encode($refused).' ne nomme aucun fichier du dossier');
			}

		} finally {
			@unlink($directory.'/sous-dossier/'.$name.'.md');
			@rmdir($directory.'/sous-dossier');
			@unlink($directory.'/'.$name.'.md');
			@rmdir($directory);
		}

		$this->assertEquals(self::CORPUS.'/jouable-en-dev.md', MigrationPlayLib::getPath('jouable-en-dev', MigrationPlayLib::getCorpus(), MigrationPlayLib::NAME_CORPUS));
		$this->assertEquals(NULL, MigrationPlayLib::getPath('../Upgrade.t', MigrationPlayLib::getCorpus(), MigrationPlayLib::NAME_CORPUS));

		$link = sys_get_temp_dir().'/2026-11-18-lien-'.getmypid();
		symlink(LIME_DIRECTORY.'/migration/README.md', $link.'.md');

		try {
			$this->assertEquals(NULL, MigrationPlayLib::getPath(basename($link), sys_get_temp_dir()), 'un lien symbolique ne se suit pas');
		} finally {
			unlink($link.'.md');
		}

	}

	public function testServerComesFromTheEnvironment(): void {

		$this->assertEquals('production', MigrationPlayLib::getServer(ENV_PROD));
		$this->assertEquals('dev', MigrationPlayLib::getServer(ENV_DEV));
		$this->assertEquals('démo', MigrationPlayLib::getServer(ENV_DEMO));
		$this->assertEquals('bac à sable', MigrationPlayLib::getServer(ENV_SANDBOX));
		$this->assertEquals(NULL, MigrationPlayLib::getServer('poste'), 'un poste n\'est pas un environnement');
		$this->assertEquals(NULL, MigrationPlayLib::getServer(''));

	}

	public function testRefusesWhatDoesNotPlayHere(): void {

		$now = '2026-11-20 09:00';
		$code = fn(?array $refusal) => $refusal['code'] ?? NULL;

		$account = $this->getSteps('compte-lecture');

		$this->assertEquals('nature', $code(MigrationPlayLib::getRefusal($account[1], 'production', $now)), 'un script se joue par data/upgrade');

		foreach([2, 3, 4] as $position) {
			$this->assertEquals('nature', $code(MigrationPlayLib::getRefusal($account[$position], $account[$position]['servers'][0], $now)), 'la nature '.$account[$position]['nature'].' se fait à la main');
		}

		$this->assertEquals(NULL, MigrationPlayLib::getRefusal($account[7], 'production', $now), 'une crontab se joue par data/migration');

		$this->assertEquals(NULL, MigrationPlayLib::getRefusal($account[0], 'production', $now));
		$this->assertEquals('serveur', $code(MigrationPlayLib::getRefusal($account[0], 'dev', $now)), 'une étape de production ne se joue pas en dev');
		$this->assertEquals('serveur', $code(MigrationPlayLib::getRefusal($account[0], NULL, $now)));

		$review = $this->getSteps('relecture-par-fichier');

		$this->assertEquals(NULL, MigrationPlayLib::getRefusal($review[1], 'production', $now));
		$this->assertEquals(NULL, MigrationPlayLib::getRefusal($review[1], 'production', '2026-11-18 08:00'), 'la fenêtre s\'ouvre à son heure');
		$this->assertEquals('pas-avant', $code(MigrationPlayLib::getRefusal($review[1], 'production', '2026-11-18 07:59')));
		$this->assertEquals(NULL, MigrationPlayLib::getRefusal($review[1], 'production', '2026-11-25 10:15'), 'la fenêtre se ferme après son heure');
		$this->assertEquals('pas-apres', $code(MigrationPlayLib::getRefusal($review[1], 'production', '2026-11-25 10:16')));

		$this->assertEquals('valeur-manquante', $code(MigrationPlayLib::getRefusal($review[2], 'production', $now)));
		$this->assertEquals(NULL, MigrationPlayLib::getRefusal($review[2], 'production', $now, ['appels' => '12']));
		$this->assertEquals('valeur-inconnue', $code(MigrationPlayLib::getRefusal($review[2], 'production', $now, ['appels' => '12', 'autre' => '1'])));
		$this->assertEquals('valeur-forme', $code(MigrationPlayLib::getRefusal($review[2], 'production', $now, ['appels' => 'douze'])), 'une valeur comparée s\'écrit en chiffres');

		// Sans sa condition, la valeur n'est plus tenue aux chiffres : seule sa forme la borne.
		$free = ['condition' => NULL] + $review[2];

		$this->assertEquals(NULL, MigrationPlayLib::getRefusal($free, 'production', $now, ['appels' => 'exemple/2026-11-18_a.json,b:c@d+e=f-g']));
		$this->assertEquals(NULL, MigrationPlayLib::getRefusal($free, 'production', $now, ['appels' => '1 2']), 'une espace entre deux mots, la valeur ne servant que dans les arguments');

		foreach(['1\'; unlink(\'x', ' 1', '1 ', '1  2', "1\t2", '$a', 'a\\', '"', '', '`id`', "1\n2", '{appels}', 'é', str_repeat('a', 201), str_repeat('a ', 100).'a', ['1']] as $value) {
			$this->assertEquals('valeur-forme', $code(MigrationPlayLib::getRefusal($free, 'production', $now, ['appels' => $value])), json_encode($value).' ne sort ni d\'une chaine entre apostrophes ni d\'un argument');
		}

		$step = $this->getSteps('jouable-en-dev')[2];

		$this->assertEquals('irreversible', $code(MigrationPlayLib::getRefusal($step, 'production', $now)));
		$this->assertEquals('irreversible', $code(MigrationPlayLib::getRefusal($step, 'production', $now, accept: 2)), 'accepter une autre étape n\'accepte pas celle-ci');
		$this->assertEquals(NULL, MigrationPlayLib::getRefusal($step, 'production', $now, accept: 3));

		foreach(['démo', 'bac à sable', 'dev'] as $server) {

			$elsewhere = ['servers' => [$server]] + $step;

			$this->assertEquals(($server === 'dev') ? NULL : 'irreversible', $code(MigrationPlayLib::getRefusal($elsewhere, $server, $now)), 'hors de la dev, ce qui se perd s\'accepte, sur '.$server);

		}

	}

	public function testReadsAVerdictOnTheLastLine(): void {

		$this->assertEquals('DEJA JOUEE', MigrationPlayLib::getVerdict(0, "trois lignes\nDEJA JOUEE\n\n"));
		$this->assertEquals('A JOUER', MigrationPlayLib::getVerdict(0, 'A JOUER, 3 lignes sans clé'));
		$this->assertEquals('ILLISIBLE', MigrationPlayLib::getVerdict(0, "DEJA JOUEE\nautre chose\n"), 'le verdict est sur la dernière ligne');
		$this->assertEquals('ILLISIBLE', MigrationPlayLib::getVerdict(255, "DEJA JOUEE\n"), 'un contrôle sorti en erreur ne dit rien');
		$this->assertEquals('ILLISIBLE', MigrationPlayLib::getVerdict(0, ''));
		$this->assertEquals('DEJA JOUEE', MigrationPlayLib::getVerdict(0, "DEJA JOUEE, 0 ligne sans clé\n"), 'le mot, une virgule, puis ce que le contrôle en dit');
		$this->assertEquals('ILLISIBLE', MigrationPlayLib::getVerdict(0, "DEJA JOUEE ? non\n"), 'le mot suivi d\'autre chose ne dit rien');
		$this->assertEquals('ILLISIBLE', MigrationPlayLib::getVerdict(0, "DEJA JOUEES\n"));
		$this->assertEquals('ILLISIBLE', MigrationPlayLib::getVerdict(0, "A JOUER plus tard\n"));
		$this->assertEquals('ILLISIBLE', MigrationPlayLib::getVerdict(0, "A JOUER : 3\n"));

	}

	public function testFileIsPlayedWhenEveryWritingStepIs(): void {

		$steps = $this->getSteps('jouable-en-dev');

		$this->assertEquals('DEJA JOUEE', MigrationPlayLib::getState($steps, [1 => 'DEJA JOUEE', 2 => 'SANS CONTROLE', 3 => 'AILLEURS']), 'une étape qui n\'écrit rien ne compte pas');
		$this->assertEquals('A JOUER', MigrationPlayLib::getState($steps, [1 => 'DEJA JOUEE', 2 => 'SANS CONTROLE', 3 => 'A JOUER']));
		$this->assertEquals('ILLISIBLE', MigrationPlayLib::getState($steps, [1 => 'ILLISIBLE', 2 => 'SANS CONTROLE', 3 => 'DEJA JOUEE']));
		$this->assertEquals('AILLEURS', MigrationPlayLib::getState($steps, [1 => 'AILLEURS', 2 => 'AILLEURS', 3 => 'AILLEURS']));

		$steps = $this->getSteps('bac-a-sable-crontab');

		$this->assertEquals('SANS CONTROLE', MigrationPlayLib::getState($steps, [1 => 'SANS CONTROLE']), 'une écriture sans contrôle lisible ne se dit pas jouée');

		// L'étape de la suite est celle qui donne l'état, pas une lecture qui porte le même verdict avant elle
		$steps = [['number' => 1, 'nature' => 'php', 'writes' => FALSE], ['number' => 2, 'nature' => 'mysql', 'writes' => TRUE]];

		$this->assertEquals(2, MigrationPlayLib::getStateStep($steps, [1 => 'SANS CONTROLE', 2 => 'SANS CONTROLE'], 'SANS CONTROLE')['number']);
		$this->assertEquals(NULL, MigrationPlayLib::getStateStep([$steps[0]], [1 => 'SANS CONTROLE'], 'AILLEURS'), 'un fichier sans étape comptée n\'a pas d\'étape à suivre');

	}

	public function testControlRunsOnlyOnTheServersOfItsStep(): void {

		$commands = [];
		$run = function(array $command) use (&$commands): array {
			$commands[] = $command;
			return ['code' => 0, 'output' => "A JOUER\n"];
		};

		$steps = $this->getSteps('script-et-suite');

		$this->assertEquals('AILLEURS', MigrationPlayLib::control($steps[1], 'x', 'bac à sable', $run)['verdict']);
		$this->assertEquals([], $commands, 'ailleurs, le contrôle ne se lance pas');

		$this->assertEquals('A JOUER', MigrationPlayLib::control($steps[1], 'x', 'démo', $run)['verdict']);
		$this->assertEquals(['-e', 'demo', '-r', $steps[1]['blocks'][0]['code']], $commands[0], 'l\'environnement est celui du serveur, le code un seul argument');

		$this->assertEquals('DEJA JOUEE', MigrationPlayLib::control($steps[2], 'x', 'production', $run)['verdict'], 'une crontab se contrôle par ses lignes');
		$this->assertEquals(1, count($commands), 'sans rien lancer');

		$this->assertEquals('DEJA JOUEE', MigrationPlayLib::control($steps[0], 'x', 'production', $run, fn(string $name) => TRUE)['verdict']);
		$this->assertEquals('A JOUER', MigrationPlayLib::control($steps[0], 'x', 'production', $run, fn(string $name) => FALSE)['verdict']);
		$this->assertEquals('ILLISIBLE', MigrationPlayLib::control($steps[0], 'x', 'production', $run, fn(string $name) => NULL)['verdict'], 'une étape script sans son script ne se dit pas jouée');
		$this->assertEquals(NULL, MigrationPlayLib::checkScript('2026-01-01-script-qui-n-existe-pas'));

	}

	public function testStepWaitsForTheStepsItFollows(): void {

		$steps = $this->getSteps('script-et-suite');
		$run = fn(string $output) => fn(array $command) => ['code' => 0, 'output' => $output];

		$this->assertEquals([1], $steps[1]['after']);
		$this->assertEquals([1], MigrationPlayLib::getPending($steps, $steps[1], 'x', 'production', $run(''), fn(string $name) => FALSE), 'le script d\'avant n\'est pas joué');
		$this->assertEquals([1], MigrationPlayLib::getPending($steps, $steps[1], 'x', 'production', $run(''), fn(string $name) => NULL), 'ni lisible');
		$this->assertEquals([], MigrationPlayLib::getPending($steps, $steps[1], 'x', 'production', $run(''), fn(string $name) => TRUE));

		$this->assertEquals([2], MigrationPlayLib::getPending($steps, $steps[2], 'x', 'production', $run("A JOUER\n")));
		$this->assertEquals([2], MigrationPlayLib::getPending($steps, $steps[2], 'x', 'production', $run('Fatal error')), 'un contrôle illisible retient');
		$this->assertEquals([], MigrationPlayLib::getPending($steps, $steps[2], 'x', 'production', $run("DEJA JOUEE\n")));
		$this->assertEquals([], MigrationPlayLib::getPending($steps, $steps[2], 'x', 'bac à sable', $run("A JOUER\n"), fn(string $name) => TRUE), 'une étape d\'un autre serveur ne retient rien');
		$this->assertEquals([1], MigrationPlayLib::getPending($steps, $steps[2], 'x', 'bac à sable', $run("A JOUER\n"), fn(string $name) => FALSE), 'et ne coupe pas la remontée vers le script d\'avant elle');
		$this->assertEquals([], MigrationPlayLib::getPending($steps, $steps[0], 'x', 'production', $run("A JOUER\n")), 'la première étape ne suit rien');

		// L'étape 5 suit la 4, une lecture sans contrôle, qui suit la 2 : la remontée ne s'arrête pas à la 4.
		$this->assertEquals([4], $steps[4]['after']);
		$this->assertEquals([2], MigrationPlayLib::getPending($steps, $steps[4], 'x', 'production', $run("A JOUER\n")), 'une étape sans contrôle ne coupe pas la remontée');
		$this->assertEquals([2], MigrationPlayLib::getPending($steps, $steps[4], 'x', 'production', $run('Fatal error')));

		$commands = 0;
		$count = function(array $command) use (&$commands): array {
			$commands++;
			return ['code' => 0, 'output' => "DEJA JOUEE\n"];
		};

		$this->assertEquals([], MigrationPlayLib::getPending($steps, $steps[4], 'x', 'production', $count, fn(string $name) => FALSE), 'une étape jouée arrête la remontée, le script d\'avant elle n\'est pas relu');
		$this->assertEquals(1, $commands, 'seul le contrôle de l\'étape 2 est lancé');

	}

	public function testPlayControlsBeforeAndAfter(): void {

		$step = $this->getSteps('relecture-par-fichier')[2];

		// Rejoue une suite de sorties, dans l'ordre des commandes lancées.
		$play = function(array $outputs, array $values = ['appels' => '12']) use ($step): array {

			$commands = [];

			$run = function(array $command) use (&$commands, &$outputs): array {
				$commands[] = $command;
				return array_shift($outputs);
			};

			return MigrationPlayLib::play($step, 'x', 'production', $values, $run) + ['commands' => $commands];

		};

		$toPlay = ['code' => 0, 'output' => "A JOUER\n"];
		$done = ['code' => 0, 'output' => "DEJA JOUEE\n"];

		$played = $play([$toPlay, ['code' => 0, 'output' => '{"failed": 0}'], $done]);

		$this->assertEquals(MigrationPlayLib::STATE_PLAYED, $played['state']);
		$this->assertEquals('DEJA JOUEE', $played['verdict']);
		$this->assertEquals(
			['-e', 'prod', 'exemple/configure/relecture', 'file=exemple/page/configure/relecture/2026-11-18-lot.json.gz', 'calls=12', 'deposit=1', 'write=1'],
			$played['commands'][1],
			'la valeur fournie prend la place de {appels}, l\'environnement est celui du serveur'
		);

		$played = $play([$done]);

		$this->assertEquals(MigrationPlayLib::STATE_DONE, $played['state']);
		$this->assertEquals(1, count($played['commands']), 'une étape déjà jouée ne se rejoue pas');

		$played = $play([['code' => 255, 'output' => 'Fatal error']]);

		$this->assertEquals(MigrationPlayLib::STATE_FAILED, $played['state']);
		$this->assertEquals(1, count($played['commands']), 'sans verdict du contrôle, rien ne se joue');

		$this->assertEquals(MigrationPlayLib::STATE_FAILED, $play([$toPlay, ['code' => 1, 'output' => 'Error']])['state'], 'une commande sortie en erreur');
		$this->assertEquals(MigrationPlayLib::STATE_STOPPED, $play([$toPlay, ['code' => 0, 'output' => '{"failed": 2}']])['state']);
		$this->assertEquals(MigrationPlayLib::STATE_STOPPED, $play([$toPlay, ['code' => 0, 'output' => 'pas du json']])['state'], 'une sortie illisible arrête');
		$this->assertEquals(MigrationPlayLib::STATE_FAILED, $play([$toPlay, ['code' => 0, 'output' => '{"failed": 0}'], $toPlay])['state'], 'jouée, et le contrôle ne bascule pas');

		$played = $play([], ['appels' => '0']);

		$this->assertEquals(MigrationPlayLib::STATE_SKIPPED, $played['state']);
		$this->assertEquals([], $played['commands'], 'la condition n\'est pas remplie, rien ne se lance');
		$this->assertEquals($step['otherwise'], $played['message']);

		$step = $this->getSteps('compte-lecture')[0];
		$run = fn(string $output) => fn(array $command) => ['code' => 0, 'output' => $output];

		$this->assertEquals(MigrationPlayLib::STATE_PLAYED, MigrationPlayLib::play($step, 'x', 'production', [], $run("fin\n"))['state']);
		$this->assertEquals(MigrationPlayLib::STATE_PLAYED, MigrationPlayLib::play($step, 'x', 'production', [], $run("structure_x\nfin\n"))['state'], 'seule la dernière ligne compte');
		$this->assertEquals(MigrationPlayLib::STATE_FAILED, MigrationPlayLib::play($step, 'x', 'production', [], $run("structure_x\n"))['state'], 'la dernière ligne n\'est pas celle attendue');

	}

	public function testStopsOnWhatTheOutputSays(): void {

		$filled = ['kind' => 'json-non-vide', 'keys' => ['unknown', 'a.b'], 'text' => NULL];

		$this->assertFalse(MigrationPlayLib::isStopped($filled, '{"unknown": [], "a": {"b": []}, "toCall": 3}'));
		$this->assertTrue(MigrationPlayLib::isStopped($filled, '{"unknown": [12], "a": {"b": []}}'));
		$this->assertTrue(MigrationPlayLib::isStopped($filled, '{"unknown": [], "a": {"b": ["x"]}}'), 'une clé se lit par son chemin');
		$this->assertFalse(MigrationPlayLib::isStopped($filled, "une ligne de journal\n".'{"unknown": []}'."\n"), 'le json se lit sur la dernière ligne');

		$positive = ['kind' => 'json-positif', 'keys' => ['failed'], 'text' => NULL];

		$this->assertFalse(MigrationPlayLib::isStopped($positive, '{"failed": 0}'));
		$this->assertTrue(MigrationPlayLib::isStopped($positive, '{"failed": 1}'));
		$this->assertTrue(MigrationPlayLib::isStopped($positive, '{"done": 4}'), 'un compte absent ne se dit pas nul');

		$contains = ['kind' => 'sortie-contient', 'keys' => [], 'text' => 'Erreur'];

		$this->assertTrue(MigrationPlayLib::isStopped($contains, "ligne\nErreur de lecture\n"));
		$this->assertFalse(MigrationPlayLib::isStopped($contains, "ligne\n"));

		foreach(['>' => [FALSE, TRUE], '>=' => [TRUE, TRUE], '=' => [TRUE, FALSE], '!=' => [FALSE, TRUE], '<' => [FALSE, FALSE], '<=' => [TRUE, FALSE]] as $operator => [$equal, $above]) {
			$this->assertEquals($equal, MigrationPlayLib::isConditionMet(['value' => 'x', 'operator' => $operator, 'number' => 3], 3), '3 '.$operator.' 3');
			$this->assertEquals($above, MigrationPlayLib::isConditionMet(['value' => 'x', 'operator' => $operator, 'number' => 3], 4), '4 '.$operator.' 3');
		}

	}

	public function testShowsWhatToType(): void {

		$steps = $this->getSteps('relecture-par-fichier');

		$shown = MigrationPlayLib::show($steps[2], '2026-11-18-relecture-par-fichier', 'production');

		$this->assertTrue($shown['here']);
		$this->assertFalse($shown['manual']);
		$this->assertEquals('php framework/lime.php -e prod data/migration file=2026-11-18-relecture-par-fichier step=3 play=1 value[appels]=<appels>', $shown['play'], 'une étape configure se montre par la commande qui la contrôle, pas par sa route nue');
		$this->assertEquals('php framework/lime.php -e prod data/migration file=2026-11-18-relecture-par-fichier step=3 check=1', $shown['control']);

		$shown = MigrationPlayLib::show($steps[2], 'x', 'dev', ['appels' => '4']);

		$this->assertFalse($shown['here']);
		$this->assertTrue(str_contains($shown['play'], '-e prod ') and str_ends_with($shown['play'], ' value[appels]=4'), 'une étape d\'ailleurs se montre pour son serveur');

		$step = $this->getSteps('jouable-en-dev')[2];

		$this->assertTrue(str_ends_with(MigrationPlayLib::show($step, 'x', 'dev')['play'], ' step=3 play=1 accept=3'), 'une étape irréversible se montre avec ce qu\'il faut accepter');
		$this->assertEquals('php framework/lime.php -e prod data/migration file=jouable-en-dev corpus=1 step=3 check=1', MigrationPlayLib::show($step, 'jouable-en-dev', 'dev', corpus: TRUE)['control'], 'un cas du corpus se montre par une commande qui le retrouve');

		$steps = $this->getSteps('compte-lecture');

		$this->assertEquals('php framework/lime.php -e dev data/upgrade only=2026-11-12-compte-lecture', MigrationPlayLib::show($steps[1], '2026-11-12-compte-lecture', 'dev')['play']);
		$this->assertEquals('php framework/lime.php -e dev data/upgrade dry=1 only=2026-11-12-compte-lecture', MigrationPlayLib::show($steps[1], '2026-11-12-compte-lecture', 'dev')['control']);

		// Une étape de poste : aucun environnement ne la porte, ses blocs se montrent tels quels.
		$notice = NULL;

		set_error_handler(function(int $code, string $message) use (&$notice): bool {
			$notice = $message;
			return TRUE;
		});

		$shown = MigrationPlayLib::show($steps[2], 'x', 'dev');

		restore_error_handler();

		$this->assertEquals(NULL, $notice, 'une étape sans serveur à nommer se montre sans avertissement');
		$this->assertEquals([FALSE, NULL, TRUE], [$shown['here'], $shown['server'], $shown['manual']]);
		$this->assertEquals('test -s ~/.exemple/export.key && echo \'DEJA JOUEE\' || echo \'A JOUER\'', $shown['control'], 'le contrôle d\'un poste se copie, la route ne le lance pas');
		$this->assertEquals('AILLEURS', MigrationPlayLib::control($steps[2], 'x', 'dev', fn(array $command) => ['code' => 0, 'output' => "A JOUER\n"])['verdict'], 'un poste n\'est pas un serveur que la route reconnait');

		$shown = MigrationPlayLib::show($steps[3], 'x', 'dev');

		$this->assertTrue($shown['manual'], 'une étape mysql se fait à la main');
		$this->assertEquals($steps[3]['blocks'][0]['code'], $shown['play']);
		$this->assertEquals('DROP USER \'lecture\'@\'localhost\';', $shown['back']);

	}

	/**
	 * Un script irréversible se montre hors dev avec `accept=<nom>`, comme l'étape irréversible d'une nature
	 * jouée avec `accept=<numéro>` : sans lui, `data/upgrade` s'arrête sur le script et la commande publiée ne
	 * joue rien. L'irréversible se lit dans le source du script, que le `.md` ne redit pas.
	 */
	public function testShowsAnIrreversibleScriptWithWhatItAccepts(): void {

		$step = $this->getSteps('compte-lecture')[1];
		$name = '2026-11-12-compte-lecture';

		$this->assertEquals('script', $step['nature']);

		$asked = [];
		$irreversible = function(string $script) use (&$asked): string {
			$asked[] = $script;
			return 'la table des exports';
		};

		$shown = MigrationPlayLib::show($step, $name, 'production', irreversible: $irreversible);

		$this->assertEquals('php framework/lime.php -e prod data/upgrade only='.$name.' accept='.$name, $shown['play'], 'un script irréversible se montre avec ce qu\'il faut accepter');
		$this->assertEquals('php framework/lime.php -e prod data/upgrade dry=1 only='.$name, $shown['control'], 'la lecture à blanc ne joue rien et n\'accepte rien');
		$this->assertEquals([$name], $asked, 'l\'irréversible se demande pour le script de l\'étape');

		$this->assertEquals('php framework/lime.php -e prod data/upgrade only='.$name, MigrationPlayLib::show($step, $name, 'production', irreversible: fn() => NULL)['play'], 'un script réversible se montre sans accord');

		$asked = [];

		$this->assertEquals('php framework/lime.php -e dev data/upgrade only='.$name, MigrationPlayLib::show($step, $name, 'dev', irreversible: $irreversible)['play'], 'la dev ne demande pas d\'accord');
		$this->assertEquals([], $asked, 'en dev, l\'irréversible ne se lit pas');

		// La même règle que l'étape d'une nature jouée : l'accord se montre sur tout serveur hors dev
		$this->assertEquals('php framework/lime.php -e sandbox data/upgrade only='.$name.' accept='.$name, MigrationPlayLib::show($step, $name, 'bac à sable', irreversible: $irreversible)['play']);
		$this->assertEquals('php framework/lime.php -e <environnement> data/upgrade only='.$name.' accept='.$name, MigrationPlayLib::show($step, $name, NULL, irreversible: $irreversible)['play'], 'une installation inconnue');
		$this->assertEquals('php framework/lime.php -e demo data/upgrade only='.$name.' accept='.$name, MigrationPlayLib::show($step, $name, 'dev', elsewhere: fn() => ['démo'], irreversible: $irreversible)['play'], 'un script borné se montre pour son serveur, avec son accord');

		// L'irréversible se lit dans le `.php` du même nom, sans le charger
		$directory = sys_get_temp_dir().'/zz-otf-irreversible-'.bin2hex(random_bytes(6));
		mkdir($directory.'/package', 0700, TRUE);

		try {

			$script = fn(string $constant) => '<?php'."\n".'return new class extends \data\UpgradeLib {'."\n".$constant."\n".'	public function check(): bool { throw new \Exception(\'jamais chargé\'); }'."\n".'	public function run(): void {}'."\n".'};'."\n";

			file_put_contents($directory.'/2026-11-01-retrait.php', $script('	const IRREVERSIBLE = \'la colonne x\';'));
			file_put_contents($directory.'/package/2026-11-02-ferme.php', $script('	const IRREVERSIBLE = \'la table y\';'));
			file_put_contents($directory.'/2026-11-03-ajout.php', $script(''));
			file_put_contents($directory.'/2026-11-04-illisible.php', $script('	const IRREVERSIBLE = "x";'));

			$read = fn(string $script) => MigrationPlayLib::getScriptIrreversible($script, [$directory, $directory.'/package']);

			$this->assertEquals('la colonne x', $read('2026-11-01-retrait'));
			$this->assertEquals('la table y', $read('2026-11-02-ferme'), 'dans le dossier d\'un package');
			$this->assertEquals(NULL, $read('2026-11-03-ajout'), 'sans la constante');
			$this->assertEquals(NULL, $read('2026-11-04-illisible'), 'une déclaration illisible ne se devine pas, data/upgrade demandera l\'accord');
			$this->assertEquals(NULL, $read('2026-11-05-absent'), 'avant le tirage, le script n\'est pas sur le disque');
			$this->assertEquals(NULL, $read('../2026-11-01-retrait'), 'un nom hors du motif ne cherche aucun fichier');
			$this->assertEquals(NULL, $read('package/2026-11-02-ferme'));

			$this->assertEquals('php framework/lime.php -e prod data/upgrade only=2026-11-01-retrait accept=2026-11-01-retrait', MigrationPlayLib::show($step, '2026-11-01-retrait', 'production', irreversible: $read)['play']);
			$this->assertEquals('php framework/lime.php -e prod data/upgrade only=2026-11-03-ajout', MigrationPlayLib::show($step, '2026-11-03-ajout', 'production', irreversible: $read)['play']);

		} finally {

			array_map(unlink(...), glob($directory.'/package/*.php'));
			array_map(unlink(...), glob($directory.'/*.php'));
			rmdir($directory.'/package');
			rmdir($directory);

		}

	}

	/**
	 * Le seul cas qui lance des processus : le code du bloc porte des caractères qu'un shell relirait, et
	 * le fichier qu'il pose doit les porter tous.
	 */
	public function testPlaysABlockWithoutAShell(): void {

		$file = sys_get_temp_dir().'/otf-migration-format-temoin';
		$step = $this->getSteps('jouable-en-dev')[0];

		if(is_file($file)) {
			unlink($file);
		}

		try {

			$this->assertEquals('A JOUER', MigrationPlayLib::control($step, 'jouable-en-dev', 'dev')['verdict']);

			$played = MigrationPlayLib::play($step, 'jouable-en-dev', 'dev');

			$this->assertEquals(MigrationPlayLib::STATE_PLAYED, $played['state'], $played['output']);
			$this->assertEquals('DEJA JOUEE', $played['verdict']);
			$this->assertEquals('a | b; c > d "e" $f', file_get_contents($file), 'le code arrive à PHP tel qu\'il est écrit');
			$this->assertEquals(MigrationPlayLib::STATE_DONE, MigrationPlayLib::play($step, 'jouable-en-dev', 'dev')['state']);

		} finally {

			if(is_file($file)) {
				unlink($file);
			}

		}

	}

	/**
	 * Le 2026-11-26, une étape qui imprimait 0 sous « - Attendu : `0` » a rendu un échec en production : la ligne
	 * se compare à ce que les accents graves entourent, et une valeur qui en garde un refuse le fichier.
	 */
	public function testComparesTheLineThatAnExpectedCodeSurrounds(): void {

		$content = "# x\n\n## Étape 1 · Le compte\n\n- Nature : php\n- Serveurs : dev\n- Moment : avant le code\n- Écrit : non\n- Attendu : `0`\n\n```php jouer\necho \"0\\n\";\n```\n";
		$read = fn(string $value) => MigrationFormatLib::read(str_replace('`0`', $value, $content));

		foreach(['`0`', '0'] as $value) {

			$reading = $read($value);

			$this->assertEquals([], $reading['refusals'], '« '.$value.' » se lit sans refus');

			$played = MigrationPlayLib::play($reading['steps'][0], '2026-01-01-fichier-qui-n-existe-pas', 'dev');

			$this->assertEquals([MigrationPlayLib::STATE_PLAYED, TRUE], [$played['state'], $played['launched']], 'l\'étape qui imprime 0 est jouée sous « '.$value.' » : '.$played['output']);

		}

		$run = fn(string $output) => fn(array $command) => ['code' => 0, 'output' => $output];

		$this->assertEquals(MigrationPlayLib::STATE_FAILED, MigrationPlayLib::play($read('`0`')['steps'][0], 'x', 'production', [], $run("`0`\n"))['state'], 'une sortie qui porte les accents graves n\'est pas la ligne attendue');

		$result = $this->route(['file=2026-01-01-fichier-qui-n-existe-pas', 'stdin=1', 'plan=1', 'format=json'], str_replace('`0`', '`0` ou `1`', $content));

		$this->assertEquals(MigrationPlayLib::EXIT_REFUSED, $result['code'], 'un accent grave qui reste refuse le fichier, qui n\'a pas de plan');
		$this->assertEquals([['code' => 'valeur-de-cle', 'line' => 9]], array_map(fn(array $refusal) => ['code' => $refusal['code'], 'line' => $refusal['line']], json_decode($result['output'], TRUE)['refusals']));
		$this->assertEquals(MigrationPlayLib::NATURES_PLAYED, MigrationFormatLib::NATURES_PLAYED, 'le lecteur refuse l\'accent grave aux natures que le jeu lance');

	}

	/**
	 * Une lecture `Bloquant : non` qui ne rend pas sa clé « Attendu » finit en écart, avec la ligne attendue et la ligne
	 * rendue, code d'erreur compris ; la même lecture bloquante échoue. Rien ne s'inscrit dans la table du serveur.
	 */
	public function testANonBlockingReadEndsOnAGap(): void {

		$step = $this->getSteps('ecart')[0];
		$run = fn(int $code, string $output) => fn(array $command) => ['code' => $code, 'output' => $output];

		$played = MigrationPlayLib::play($step, 'ecart', 'dev', [], $run(2, "Mesure\nDurées rendues : NON\n"));

		$this->assertEquals([MigrationPlayLib::STATE_GAP, TRUE, 'Durées rendues : OUI', 'Durées rendues : NON'], [$played['state'], $played['launched'], $played['expected'], $played['rendered']], 'sortie en erreur');

		$played = MigrationPlayLib::play($step, 'ecart', 'dev', [], $run(0, "Durées rendues : PEUT-ETRE\n"));

		$this->assertEquals([MigrationPlayLib::STATE_GAP, 'Durées rendues : PEUT-ETRE'], [$played['state'], $played['rendered']], 'sortie en 0 sur une autre ligne');

		$played = MigrationPlayLib::play($step, 'ecart', 'dev', [], $run(0, "Durées rendues : OUI\n"));

		$this->assertEquals([MigrationPlayLib::STATE_PLAYED, NULL, NULL], [$played['state'], $played['expected'], $played['rendered']], 'la ligne attendue');

		$blocking = ['blocking' => TRUE] + $step;

		$this->assertEquals(MigrationPlayLib::STATE_FAILED, MigrationPlayLib::play($blocking, 'ecart', 'dev', [], $run(2, "Durées rendues : NON\n"))['state'], 'la même lecture bloquante échoue sur son code');
		$this->assertEquals(MigrationPlayLib::STATE_FAILED, MigrationPlayLib::play($blocking, 'ecart', 'dev', [], $run(0, "Durées rendues : NON\n"))['state'], 'et sur sa ligne');

		$name = '2099-01-01-zz-table-ecart';
		$attempt = MigrationPlayLib::attempt([$step], $step, $name, 'dev', '2026-11-27 09:00', run: $run(2, "Durées rendues : NON\n"), blob: str_repeat('a', 40));

		$this->assertEquals(MigrationPlayLib::STATE_GAP, $attempt['played']['state']);
		$this->assertEquals([], $this->getRows($name), 'un écart ne s\'inscrit pas : rien ne dit l\'étape jouée');

	}

	public function testRouteReadsAndRefuses(): void {

		$route = fn(string ...$arguments) => MigrationPlayLib::run(['-e', LIME_ENV, 'data/migration', ...$arguments]);

		$result = $route('file=refus-cles', 'corpus=1', 'format=json', 'check=1');
		$cases = json_decode(file_get_contents(self::CORPUS.'/cas.json'), TRUE);

		$this->assertEquals(MigrationPlayLib::EXIT_REFUSED, $result['code'], 'un fichier refusé ne se contrôle pas');
		$this->assertEquals($cases['refuses']['refus-cles'], array_map(fn(array $refusal) => ['code' => $refusal['code'], 'line' => $refusal['line']], json_decode($result['output'], TRUE)['refusals']));

		$result = $route('file=jouable-en-dev', 'corpus=1', 'step=1', 'show=1');

		$this->assertTrue(str_contains($result['output'], ' data/migration file=jouable-en-dev corpus=1 step=1 play=1'."\n"), 'la commande montrée pour un cas du corpus se rejoue telle quelle');

		$result = $route('file=compte-lecture', 'corpus=1', 'format=json');
		$reading = json_decode($result['output'], TRUE);

		$this->assertEquals(0, $result['code']);
		$this->assertEquals([MigrationFormatLib::FORMAT, 'compte-lecture', 11, []], [$reading['format'], $reading['file'], count($reading['steps']), $reading['refusals']]);

		$refused = [
			'fichier' => [['file=../../main/secret.c'], ['file=jouable-en-dev'], ['file=2026-11-18-x'."\n".'y', 'corpus=1']],
			'commande' => [['file=jouable-en-dev', 'corpus=1', 'show=1', 'play=1'], ['file=jouable-en-dev', 'corpus=1', 'step=2', 'play=0'], ['file=jouable-en-dev', 'corpus=1', 'step=2', 'play='], ['file=jouable-en-dev', 'corpus=0']],
			'etape' => [['file=jouable-en-dev', 'corpus=1', 'play=1'], ['file=jouable-en-dev', 'corpus=1', 'step=9', 'check=1']],
			'serveur' => [['file=jouable-en-dev', 'corpus=1', 'step=3', 'play=1']],
			'valeur-forme' => [['file=relecture-par-fichier', 'corpus=1', 'step=3', 'show=1', 'value[appels]=5 write=0 ; rm -rf x']],
		];

		foreach($refused as $code => $commands) {

			foreach($commands as $arguments) {

				$result = $route(...$arguments);

				$this->assertEquals(MigrationPlayLib::EXIT_REFUSED, $result['code'], json_encode($arguments).' est refusé');
				$this->assertTrue(str_starts_with($result['output'], 'REFUS '.$code.'. '), json_encode($arguments).' dit son refus, '.$code);

			}

		}

	}

	/**
	 * Chaque classe et chaque code d'arrêt, sur les trois serveurs qu'une mise en production atteint. Une
	 * étape du corpus est portée sur le serveur éprouvé quand elle n'en nomme qu'un autre.
	 */
	public function testPlanSaysWhatThisServerDoesWithEachStep(): void {

		$now = '2026-11-20 09:00';
		$plan = fn(array $step, ?string $server, ?string $at = NULL) => array_values(array_intersect_key(MigrationPlayLib::getPlan([$step], $server, $at ?? $now)[0], ['class' => NULL, 'code' => NULL]));
		$stop = fn(string $code) => [MigrationPlayLib::PLAN_STOP, $code];

		$suite = $this->getSteps('script-et-suite');
		$account = $this->getSteps('compte-lecture');
		$review = $this->getSteps('relecture-par-fichier');
		$witness = $this->getSteps('jouable-en-dev');
		$crontab = $this->getSteps('bac-a-sable-crontab');
		$post = $this->getSteps('chaque-poste');

		foreach(['production', 'démo', 'bac à sable'] as $server) {

			$on = fn(array $step) => ['servers' => [$server]] + $step;

			$this->assertEquals([MigrationPlayLib::PLAN_SCRIPT, NULL], $plan($suite[0], $server), 'un script, sur '.$server);

			$this->assertEquals([MigrationPlayLib::PLAN_ALONE, NULL], $plan($on($suite[1]), $server), 'une écriture que le lecteur dit jouable sans personne, sur '.$server);
			$this->assertEquals([MigrationPlayLib::PLAN_ALONE, NULL], $plan($on($suite[3]), $server), 'une lecture nue, sur '.$server);
			$this->assertEquals([MigrationPlayLib::PLAN_ALONE, NULL], $plan($on($witness[1]), $server), 'une lecture d\'avant les scripts, sur '.$server);

			$this->assertEquals([MigrationPlayLib::PLAN_ELSEWHERE, NULL], $plan(['servers' => ['dev']] + $suite[1], $server), 'une étape de la dev, sur '.$server);
			$this->assertEquals([MigrationPlayLib::PLAN_ELSEWHERE, NULL], $plan($post[1], $server), 'une commande système de poste, sur '.$server);
			$this->assertEquals([MigrationPlayLib::PLAN_ELSEWHERE, NULL], $plan($review[0], $server), 'ailleurs passe avant hors, sur '.$server);

			$this->assertEquals([MigrationPlayLib::PLAN_OUT, NULL], $plan($on($crontab[0]), $server), 'hors mise en production, une crontab n\'arrête pas, sur '.$server);
			$this->assertEquals([MigrationPlayLib::PLAN_OUT, NULL], $plan($on($review[0]), $server), 'ni une lecture, sur '.$server);
			$this->assertEquals([MigrationPlayLib::PLAN_OUT, NULL], $plan(['notBefore' => '2026-12-01 00:00'] + $on($review[0]), $server), 'ni sa fenêtre, sur '.$server);

			// Mysql, secret et système, que le lecteur admet sur un serveur.
			foreach([$account[5], $account[6], $post[1]] as $manual) {
				$this->assertEquals($stop('nature'), $plan(['moment' => 'après le code'] + $on($manual), $server), 'la nature '.$manual['nature'].' se fait à la main, sur '.$server);
			}

			// Un geste ne se fait que sur un poste, et demande quelqu'un où qu'il se fasse : il arrête sur chaque serveur, tel que le corpus l'écrit.
			$this->assertEquals($stop('nature'), $plan($account[2], $server), 'un geste d\'avant le code, sur '.$server);
			$this->assertEquals($stop('nature'), $plan($account[9], $server), 'un geste d\'après le code, sur '.$server);
			$this->assertEquals($stop('nature'), $plan($account[10], $server), 'un geste qui attend une valeur reste un geste, sur '.$server);
			$this->assertEquals($stop('nature'), $plan($post[2], $server), 'un geste d\'un seul poste, sur '.$server);
			$this->assertEquals([MigrationPlayLib::PLAN_OUT, NULL], $plan($post[0], $server), 'hors mise en production, un geste n\'arrête pas, sur '.$server);
			$this->assertEquals($stop('pas-avant'), $plan(['notBefore' => '2026-12-01 00:00'] + $post[2], $server), 'un geste attend sa fenêtre, sur '.$server);

			// Le bac à sable joue une étape php d'avant le code juste après lui (`testSandboxPlaysAloneWhatNeedsNobody()`)
			$sandbox = ($server === 'bac à sable');

			$this->assertEquals($sandbox ? $stop('lire-avant') : $stop('avant-code'), $plan($on($account[0]), $server), 'avant le code, même une lecture s\'arrête, sur '.$server);
			$this->assertEquals($sandbox ? [MigrationPlayLib::PLAN_ALONE, NULL] : $stop('avant-code'), $plan(['moment' => 'avant le code'] + $on($suite[1]), $server), 'et une écriture jouable sans personne, sur '.$server);

			$this->assertEquals($stop('pas-avant'), $plan($on($review[1]), $server, '2026-11-18 07:59'), 'sur '.$server);
			$this->assertEquals($stop('lire-avant'), $plan($on($review[1]), $server, '2026-11-18 08:00'), 'la fenêtre s\'ouvre à son heure, sur '.$server);
			$this->assertEquals($stop('lire-avant'), $plan($on($review[1]), $server, '2026-11-25 10:15'), 'et se ferme après son heure, sur '.$server);
			$this->assertEquals($stop('pas-apres'), $plan($on($review[1]), $server, '2026-11-25 10:16'), 'sur '.$server);
			$this->assertEquals($stop('pas-avant'), $plan(['notBefore' => '2026-12-01 00:00'] + $on($suite[2]), $server), 'la fenêtre passe avant la nature, sur '.$server);
			$this->assertEquals($stop('pas-apres'), $plan(['notAfter' => '2026-11-01 00:00', 'moment' => 'avant le code'] + $on($suite[1]), $server), 'et avant le moment, sur '.$server);

			$this->assertEquals($stop('condition'), $plan($on($review[2]), $server), 'une condition passe avant sa valeur, sur '.$server);
			$this->assertEquals($stop('valeur'), $plan(['condition' => NULL] + $on($review[2]), $server), 'sur '.$server);
			$this->assertEquals($stop('lire-avant'), $plan(['condition' => NULL, 'values' => []] + $on($review[2]), $server), 'sur '.$server);
			$this->assertEquals([MigrationPlayLib::PLAN_ALONE, NULL], $plan(['condition' => NULL, 'values' => [], 'readBefore' => NULL] + $on($review[2]), $server), 'sans rien qui attende quelqu\'un, elle se joue seule, sur '.$server);

			$this->assertEquals($stop('irreversible'), $plan($on($witness[2]), $server), 'sur '.$server);
			$this->assertEquals($stop('lire-avant'), $plan(['readBefore' => 'prévenir l\'équipe.'] + $on($witness[2]), $server), 'ce qui se lit passe avant l\'accord, sur '.$server);
			$this->assertEquals($stop('valeur'), $plan(['values' => $review[2]['values']] + $on($witness[2]), $server), 'une valeur aussi, sur '.$server);

		}

		// La démo n'a pas de crontab, le lecteur l'écarte de ses serveurs.
		foreach(['production', 'bac à sable'] as $server) {
			$this->assertEquals([MigrationPlayLib::PLAN_ALONE, NULL], $plan(['servers' => [$server]] + $suite[2], $server), 'une crontab que le lecteur dit jouable sans personne, sur '.$server);
		}

		$this->assertEquals($stop('irreversible'), $plan(['servers' => ['dev']] + $witness[2], 'dev'), 'en dev aussi, ce qui se perd ne se joue pas sans personne');
		$this->assertEquals([MigrationPlayLib::PLAN_ELSEWHERE, NULL], $plan($suite[1], NULL), 'sans serveur reconnu, tout est ailleurs');
		$this->assertEquals([MigrationPlayLib::PLAN_SCRIPT, NULL], $plan($suite[0], NULL));
		$this->assertEquals($stop('nature'), $plan($account[2], NULL), 'sauf un geste');
		$this->assertEquals($stop('nature'), $plan($account[2], 'dev'));

		// Les fichiers du corpus tels qu'ils sont écrits.
		$classes = fn(string $name, string $server) => array_map(fn(array $line) => $line['class'].($line['code'] !== NULL ? ' '.$line['code'] : ''), MigrationPlayLib::getPlan($this->getSteps($name), $server, $now));

		$this->assertEquals(['script', 'seule', 'seule', 'seule', 'seule'], $classes('script-et-suite', 'production'));
		$this->assertEquals(['script', 'seule', 'ailleurs', 'seule', 'seule'], $classes('script-et-suite', 'démo'));
		$this->assertEquals(['script', 'ailleurs', 'seule', 'ailleurs', 'ailleurs'], $classes('script-et-suite', 'bac à sable'));
		$this->assertEquals(['arret avant-code', 'script', 'arret nature', 'ailleurs', 'ailleurs', 'arret nature', 'arret nature', 'arret apres', 'ailleurs', 'arret nature', 'arret nature'], $classes('compte-lecture', 'production'), 'la crontab de l\'étape 8 suit le secret de l\'étape 7');
		$this->assertEquals(['ailleurs', 'script', 'arret nature', 'hors', 'hors', 'ailleurs', 'ailleurs', 'ailleurs', 'hors', 'arret nature', 'arret nature'], $classes('compte-lecture', 'dev'));
		$this->assertEquals(['ailleurs', 'arret lire-avant', 'arret condition'], $classes('relecture-par-fichier', 'production'));
		$this->assertEquals(['ailleurs', 'seule', 'arret irreversible'], $classes('jouable-en-dev', 'production'), 'l\'étape 1, de la dev, ne retient pas l\'étape 2');
		$this->assertEquals(['hors', 'seule', 'ailleurs'], $classes('jouable-en-dev', 'dev'), 'une étape hors mise en production ne retient pas celle qui la suit');
		$this->assertEquals(['hors'], $classes('bac-a-sable-crontab', 'bac à sable'));
		$this->assertEquals(['hors', 'ailleurs', 'arret nature'], $classes('chaque-poste', 'production'));

		$line = MigrationPlayLib::getPlan($review, 'production', $now)[2];

		$this->assertEquals(
			['number', 'title', 'nature', 'moment', 'servers', 'after', 'class', 'code', 'message', 'waited'],
			array_keys($line),
			'la forme d\'une ligne, que PLAN_FORMAT numérote'
		);
		$this->assertEquals([3, 'configure', 'après le code', ['production'], [2], 'L\'étape ne se joue que si appels > 0.'], [$line['number'], $line['nature'], $line['moment'], $line['servers'], $line['after'], $line['message']]);
		$this->assertEquals('L\'étape attend qu\'une personne fournisse value[appels].', MigrationPlayLib::getPlan([['condition' => NULL] + $review[2]], 'production', $now)[0]['message']);
		$this->assertEquals('IRREVERSIBLE, les relectures d\'avant sont remplacées.', MigrationPlayLib::getPlan([$witness[2]], 'production', $now)[0]['message']);
		$this->assertEquals('Une étape de nature geste se fait à la main.', MigrationPlayLib::getPlan([$account[2]], 'production', $now)[0]['message']);

	}

	/**
	 * Une étape ne se joue pas seule derrière une étape qui s'arrête ici, ni derrière une étape qui se fait
	 * sur un poste hors d'un moment `hors mise en production`, directement ou à travers des étapes qui ne
	 * retiennent pas. Une étape d'une autre installation ne la retient pas. Les cas réécrivent la clé
	 * « Après » d'étapes de `script-et-suite`, vers des étapes qui les précèdent, ce que le lecteur admet.
	 * L'amont de poste est forgé : l'étape 2 de `chaque-poste`, placée « après le code ».
	 */
	public function testPlanStopsBehindAStepThatHoldsHere(): void {

		$now = '2026-11-20 09:00';
		$suite = $this->getSteps('script-et-suite');
		$account = $this->getSteps('compte-lecture');
		$post = $this->getSteps('chaque-poste');
		$line = fn(array $steps, string $server, int $number) => array_values(array_intersect_key(array_column(MigrationPlayLib::getPlan($steps, $server, $now), NULL, 'number')[$number], ['class' => NULL, 'code' => NULL, 'message' => NULL]));
		$after = function(array $steps, int $number, array $after): array {
			$steps[$number - 1]['after'] = $after;
			return $steps;
		};
		$alone = [MigrationPlayLib::PLAN_ALONE, NULL, NULL];

		foreach(['production', 'bac à sable'] as $server) {

			// L'étape 3, une crontab qui demande une lecture, arrête sur ces deux serveurs.
			$steps = array_map(fn(array $step) => ($step['nature'] === 'script') ? $step : ['servers' => [$server]] + $step, $suite);
			$steps[2] = ['readBefore' => 'prévenir l\'équipe.'] + $steps[2];

			$this->assertEquals($alone, $line($steps, $server, 4), 'derrière une étape qui se joue seule, sur '.$server);
			$this->assertEquals([MigrationPlayLib::PLAN_STOP, 'apres', 'L\'étape suit l\'étape 3, qui s\'arrête ici.'], $line($after($steps, 4, [3]), $server, 4), 'derrière un arrêt, sur '.$server);
			$this->assertEquals([MigrationPlayLib::PLAN_STOP, 'apres', 'L\'étape suit l\'étape 4, qui s\'arrête ici.'], $line($after($steps, 4, [3]), $server, 5), 'et celle qui la suit à son tour, sur '.$server);
			$this->assertEquals($alone, $line($after($steps, 4, [1]), $server, 4), 'derrière un script, que data/upgrade joue, sur '.$server);
			$this->assertEquals($alone, $line($after($steps, 4, [1, 2]), $server, 4), 'sur '.$server);
			$this->assertEquals([MigrationPlayLib::PLAN_STOP, 'apres', 'L\'étape suit l\'étape 3, qui s\'arrête ici.'], $line($after($steps, 4, [2, 3]), $server, 4), 'une seule étape en amont suffit, sur '.$server);

		}

		foreach(['production', 'démo', 'bac à sable'] as $server) {

			$follower = ['number' => 4, 'servers' => [$server]] + $suite[3];

			// L'étape 3 de `compte-lecture`, un geste, telle que le corpus l'écrit, et l'étape 2 de `chaque-poste`, une commande système de poste, placée dans la mise en production.
			$system = ['moment' => 'après le code'] + $post[1];
			$gesture = ['number' => 1, 'after' => []] + $account[2];
			$held = [MigrationPlayLib::PLAN_STOP, 'apres', 'L\'étape suit l\'étape 1, qui s\'arrête ici.'];

			$this->assertEquals([MigrationPlayLib::PLAN_STOP, 'apres', 'L\'étape suit l\'étape 3, qui s\'arrête ici.'], $line([$account[2], ['after' => [3]] + $follower], $server, 4), 'derrière un geste, sur '.$server);
			$this->assertEquals([MigrationPlayLib::PLAN_STOP, 'apres', 'L\'étape suit l\'étape 2, qui se fait sur un poste.'], $line([$system, ['after' => [2]] + $follower], $server, 4), 'derrière une commande système de poste, sur '.$server);
			$this->assertEquals([MigrationPlayLib::PLAN_STOP, 'apres', 'L\'étape suit l\'étape 2, qui se fait sur un poste.'], $line([['servers' => ['poste', 'dev']] + $system, ['after' => [2]] + $follower], $server, 4), 'un poste et une autre installation, sur '.$server);
			$this->assertEquals([MigrationPlayLib::PLAN_STOP, 'apres', 'L\'étape suit l\'étape 2, qui se fait sur un poste et l\'étape 3, qui s\'arrête ici.'], $line([$system, $account[2], ['after' => [2, 3]] + $follower], $server, 4), 'les deux raisons, sur '.$server);

			// Une autre installation a son propre déroulé : ce serveur ne sait pas ce qu'elle a joué.
			$this->assertEquals($alone, $line([['servers' => ['dev']] + $suite[1], ['after' => [2]] + $follower], $server, 4), 'derrière une étape de la dev, sur '.$server);

			// Hors mise en production, rien ne retient par soi-même, geste ou commande système de poste, telles que `chaque-poste` les écrit.
			$this->assertEquals($alone, $line([$post[0], ['after' => [1]] + $follower], $server, 4), 'derrière un geste hors mise en production, sur '.$server);
			$this->assertEquals(MigrationPlayLib::PLAN_ELSEWHERE, MigrationPlayLib::getPlan([$post[1]], $server, $now)[0]['class'], 'la commande système de poste hors mise en production reste dite ailleurs, sur '.$server);
			$this->assertEquals($alone, $line([$post[1], ['after' => [2]] + $follower], $server, 4), 'derrière une commande système de poste hors mise en production, sur '.$server);
			$this->assertEquals($alone, $line([['servers' => ['poste', 'dev']] + $post[1], ['after' => [2]] + $follower], $server, 4), 'même mixte, sur '.$server);

			// La retenue remonte : un geste, puis une étape qui ne retient pas, puis l'étape d'ici, retenue par le geste.
			$this->assertEquals($held, $line([$gesture, ['number' => 2, 'servers' => ['dev'], 'after' => [1]] + $suite[1], ['after' => [2]] + $follower], $server, 4), 'à travers une étape de la dev, sur '.$server);
			$this->assertEquals($held, $line([$gesture, ['number' => 2, 'after' => [1]] + $suite[0], ['after' => [2]] + $follower], $server, 4), 'à travers un script, sur '.$server);
			$this->assertEquals($held, $line([$gesture, ['number' => 2, 'servers' => [$server], 'moment' => 'hors mise en production', 'after' => [1]] + $suite[1], ['after' => [2]] + $follower], $server, 4), 'à travers une étape hors mise en production, sur '.$server);
			$this->assertEquals($held, $line([$gesture, ['number' => 2, 'after' => [1]] + $post[1], ['after' => [2]] + $follower], $server, 4), 'à travers une commande de poste hors mise en production, sur '.$server);
			$this->assertEquals($held, $line([$gesture, ['number' => 2, 'servers' => ['dev'], 'after' => [1]] + $suite[1], ['number' => 3, 'after' => [2]] + $suite[0], ['after' => [3]] + $follower], $server, 4), 'à deux étapes de distance, sur '.$server);
			$this->assertEquals([MigrationPlayLib::PLAN_STOP, 'apres', 'L\'étape suit l\'étape 2, qui se fait sur un poste.'], $line([$gesture, ['number' => 2, 'after' => [1]] + $system, ['number' => 3, 'servers' => ['dev'], 'after' => [2]] + $suite[1], ['after' => [3]] + $follower], $server, 4), 'la première étape qui retient est nommée, pas celle d\'au-dessus, sur '.$server);
			$this->assertEquals($alone, $line([['number' => 1, 'servers' => ['dev'], 'after' => []] + $suite[1], ['number' => 2, 'after' => [1]] + $suite[0], ['after' => [2]] + $follower], $server, 4), 'une chaine où rien ne retient, sur '.$server);

		}

		// En démo, la crontab de l'étape 3 est celle de la production et du bac à sable.
		$this->assertEquals($alone, $line($after($suite, 4, [3]), 'démo', 4), 'derrière une étape d\'une autre installation');

		$witness = MigrationPlayLib::getPlan($this->getSteps('jouable-en-dev'), 'production', $now);

		$this->assertEquals([['ailleurs', NULL], ['seule', NULL], ['arret', 'irreversible']], array_map(fn(array $line) => [$line['class'], $line['code']], $witness), 'en production, l\'étape de la dev ne retient ni la lecture ni l\'accord');

		$this->assertEquals($alone, $line([$suite[3]], 'production', 4), 'une étape en amont absente de l\'appel ne retient rien');

	}

	/**
	 * L'ordre des arrêts est celui de PLAN_STOPS : une étape qui les réunit tous rend le premier, puis le
	 * suivant à mesure qu'on les lui retire.
	 */
	public function testPlanStopsInTheOrderOfTheirList(): void {

		$suite = $this->getSteps('script-et-suite');
		$review = $this->getSteps('relecture-par-fichier');
		$witness = $this->getSteps('jouable-en-dev');

		// L'étape 3 de `relecture-par-fichier` porte fenêtre, condition, valeur et « Lire avant ». S'y ajoutent une nature manuelle, le moment d'avant le code, ce qui se perd, et en amont l'étape 2 de `chaque-poste`, une commande système de poste, placée dans la mise en production.
		$upstream = ['moment' => 'après le code'] + $this->getSteps('chaque-poste')[1];
		$step = ['nature' => 'mysql', 'moment' => 'avant le code', 'irreversible' => $witness[2]['irreversible'], 'after' => [2]] + $review[2];

		$removals = [
			'pas-avant' => [],
			'pas-apres' => [],
			'nature' => ['nature' => 'configure'],
			'avant-code' => ['moment' => 'après le code'],
			'condition' => ['condition' => NULL],
			'valeur' => ['values' => []],
			'lire-avant' => ['readBefore' => NULL],
			'apres' => ['after' => []],
			'irreversible' => ['irreversible' => NULL],
		];

		$this->assertEquals(MigrationPlayLib::PLAN_STOPS, array_keys($removals), 'chaque arrêt de la liste, dans son ordre');

		$code = fn(array $step, string $now) => MigrationPlayLib::getPlan([$upstream, $step], 'production', $now)[1]['code'];

		$this->assertEquals('pas-avant', $code($step, '2026-11-18 07:59'));
		$this->assertEquals('pas-apres', $code($step, '2026-11-25 10:16'));

		$found = [];

		foreach($removals as $removal) {

			$step = $removal + $step;
			$found[] = $code($step, '2026-11-20 09:00');

		}

		$this->assertEquals(['nature', 'nature', 'nature', 'avant-code', 'condition', 'valeur', 'lire-avant', 'apres', 'irreversible', NULL], [$code(['nature' => 'mysql', 'moment' => 'avant le code', 'irreversible' => $witness[2]['irreversible'], 'after' => [2]] + $review[2], '2026-11-20 09:00'), ...$found]);

	}

	/**
	 * Sur tout le corpus valide et chaque serveur : un code ne va qu'avec un arrêt, il est de la liste
	 * fermée, et ne se joue seule qu'une étape que le lecteur dit `alone` ou une lecture. Sans l'heure de
	 * début du déroulé, une étape qui l'attend s'arrête `valeur`, `alone` ou non : quelqu'un doit la donner.
	 */
	public function testPlanPlaysAloneOnlyWhatTheReaderAllows(): void {

		$cases = json_decode(file_get_contents(self::CORPUS.'/cas.json'), TRUE);
		$seen = [];

		foreach(array_keys($cases['valides']) as $name) {

			$steps = $this->getSteps($name);

			foreach(['production', 'démo', 'bac à sable', 'dev'] as $server) {

				foreach([NULL, '2026-11-20 08:55'] as $start) {

					// Une heure où toutes les fenêtres du corpus sont ouvertes.
					$plan = MigrationPlayLib::getPlan($steps, $server, '2026-11-20 09:00', start: $start);

					$this->assertEquals($plan, MigrationPlayLib::getPlan($steps, $server, '2026-11-20 09:00', start: $start), 'le même appel rend le même plan');
					$this->assertEquals(array_column($steps, 'number'), array_column($plan, 'number'), 'une ligne par étape, dans l\'ordre');

					foreach($plan as $position => $line) {

						$step = $steps[$position];
						$where = $name.', étape '.$step['number'].', '.$server.', '.($start ?? 'sans start');
						// Les valeurs que personne n'a à fournir : l'heure de début du déroulé, quand start= la porte
						$given = ($start !== NULL and array_all($step['values'], fn(array $value) => $value['origin'] === 'debut'));

						$seen[$line['class']] = TRUE;

						$this->assertEquals($line['class'] === MigrationPlayLib::PLAN_STOP, $line['code'] !== NULL, 'un code ne va qu\'avec un arrêt, '.$where);

						if($line['code'] !== NULL) {
							$this->assertTrue(in_array($line['code'], MigrationPlayLib::PLAN_STOPS, TRUE), $line['code'].' est un code connu, '.$where);
							$seen[$line['code']] = TRUE;
						}

						if($line['class'] === MigrationPlayLib::PLAN_ALONE) {
							$this->assertTrue(in_array($server, $step['servers'], TRUE), 'seule, donc d\'ici, '.$where);
							$this->assertTrue($step['alone'] or ($step['writes'] === FALSE and ($step['values'] === [] or $given) and $step['readBefore'] === NULL), 'seule, donc alone ou lecture nue, '.$where);
							$this->assertTrue($step['values'] === [] or $given, 'seule, donc sans valeur à fournir, '.$where);
						}

						if($step['alone'] and $step['nature'] !== 'script' and in_array($server, $step['servers'], TRUE) and in_array($step['moment'], ['avant les scripts', 'après le code'], TRUE)) {
							$this->assertTrue(in_array([$line['class'], $line['code']], ($step['values'] === [] or $given) ? [[MigrationPlayLib::PLAN_ALONE, NULL], [MigrationPlayLib::PLAN_STOP, 'apres']] : [[MigrationPlayLib::PLAN_STOP, 'valeur']], TRUE), 'alone, d\'ici et dans la mise en production, donc seule, sauf derrière une étape qui ne l\'est pas ou sans l\'heure du déroulé qu\'elle attend, '.$where);
						}

						if($step['nature'] === 'geste') {
							$this->assertTrue(in_array($line['class'], [MigrationPlayLib::PLAN_STOP, MigrationPlayLib::PLAN_OUT], TRUE), 'un geste n\'est jamais ailleurs, '.$where);
						}

					}

				}

			}

		}

		foreach([MigrationPlayLib::PLAN_ALONE, MigrationPlayLib::PLAN_SCRIPT, MigrationPlayLib::PLAN_ELSEWHERE, MigrationPlayLib::PLAN_OUT, MigrationPlayLib::PLAN_STOP, 'nature', 'avant-code', 'condition', 'lire-avant', 'irreversible'] as $expected) {
			$this->assertTrue(array_key_exists($expected, $seen), $expected.' se rencontre dans le corpus tel qu\'il est écrit');
		}

	}

	public function testRoutePlansWithoutLaunchingAnything(): void {

		$file = sys_get_temp_dir().'/otf-migration-format-temoin';

		if(is_file($file)) {
			unlink($file);
		}

		$result = $this->route(['file=script-et-suite', 'corpus=1', 'plan=1']);

		$this->assertEquals(0, $result['code'], 'un plan qui porte des arrêts reste une lecture');
		$this->assertEquals(
			'script-et-suite'."\n".
			'Étape 1'."\t".'script'."\n".'Une étape de nature script se joue par data/upgrade.'."\n".
			'Étape 2'."\t".'seule'."\n".
			'Étape 3'."\t".'ailleurs'."\n".'L\'étape se joue sur production, bac à sable, pas sur ce serveur.'."\n".
			'Étape 4'."\t".'seule'."\n".
			'Étape 5'."\t".'seule'."\n".
			'REUSSI : le plan de script-et-suite est rendu'."\n",
			$result['output']
		);

		$result = $this->route(['file=jouable-en-dev', 'corpus=1', 'plan=1', 'format=json']);
		$plan = json_decode($result['output'], TRUE);

		$this->assertEquals(0, $result['code']);
		$this->assertEquals([MigrationPlayLib::PLAN_FORMAT, 'jouable-en-dev', 'dev'], [$plan['format'], $plan['file'], $plan['server']]);
		$this->assertEquals(1, preg_match(MigrationFormatLib::DATE, $plan['now']), 'le plan dit l\'heure à laquelle il a été jugé');
		$this->assertEquals([['hors', NULL], ['seule', NULL], ['ailleurs', NULL]], array_map(fn(array $line) => [$line['class'], $line['code']], $plan['steps']));
		$this->assertFalse(is_file($file), 'le plan n\'a joué ni l\'étape 1 ni son contrôle');

		$result = $this->route(['file=jouable-en-dev', 'corpus=1', 'step=2', 'plan=1']);

		$this->assertEquals('jouable-en-dev'."\n".'Étape 2'."\t".'seule'."\n".'REUSSI : le plan de jouable-en-dev est rendu'."\n", $result['output'], 'step= borne le plan à une étape');

		$result = $this->route(['file=refus-cles', 'corpus=1', 'plan=1', 'format=json']);

		$this->assertEquals(MigrationPlayLib::EXIT_REFUSED, $result['code'], 'un fichier refusé n\'a pas de plan');
		$this->assertEquals([MigrationFormatLib::FORMAT, FALSE], [json_decode($result['output'], TRUE)['format'], json_decode($result['output'], TRUE)['refusals'] === []]);

		foreach([['file=jouable-en-dev', 'corpus=1', 'plan=0'], ['file=jouable-en-dev', 'corpus=1', 'plan='], ['file=jouable-en-dev', 'corpus=1', 'plan=1', 'check=1'], ['file=jouable-en-dev', 'corpus=1', 'plan=1', 'step=2', 'play=1'], ['file=jouable-en-dev', 'corpus=1', 'plan=1', 'show=1']] as $arguments) {

			$result = $this->route($arguments);

			$this->assertEquals(MigrationPlayLib::EXIT_REFUSED, $result['code'], json_encode($arguments).' est refusé');
			$this->assertTrue(str_starts_with($result['output'], 'REFUS commande. '), json_encode($arguments).' dit son refus');

		}

		$this->assertEquals(MigrationPlayLib::EXIT_REFUSED, $this->route(['file=jouable-en-dev', 'corpus=1', 'step=9', 'plan=1'])['code']);

		// `step=` ne coupe pas une étape de celles qu'elle suit : l'étape 2 reçoit un « Lire avant » qui l'arrête, et l'étape 4 la suit.
		$text = str_replace('- Retour : aucun, la reprise', '- Lire avant : prévenir l\'équipe.'."\n".'- Retour : aucun, la reprise', file_get_contents(self::CORPUS.'/script-et-suite.md'));
		$result = $this->route(['file=2026-01-01-fichier-qui-n-existe-pas', 'stdin=1', 'step=4', 'plan=1'], $text);

		$this->assertEquals('2026-01-01-fichier-qui-n-existe-pas'."\n".'Étape 4'."\t".'arret apres'."\n".'L\'étape suit l\'étape 2, qui s\'arrête ici.'."\n".'REUSSI : le plan de 2026-01-01-fichier-qui-n-existe-pas est rendu'."\n", $result['output']);
		$this->assertFalse(is_file($file));

	}

	/**
	 * `stdin=1` lit un texte qui ne vient pas du dépôt : il se lit, se montre et se planifie, et aucun de
	 * ses blocs ne se lance.
	 *
	 * Les refus de `check` et de `play` se lancent sur une entrée vide : la garde se décide avant toute
	 * lecture, et si elle tombait, la route ne trouverait aucune étape à jouer. Avec le texte du témoin,
	 * elle irait jusqu'au jeu, qui en dev demande le verrou des tests (`\dev\TestLockLib::SCHEMA`) que
	 * la passe en cours tient : la route attendrait sa propre passe, et toutes les passes du poste
	 * derrière elle, au lieu de rougir.
	 */
	public function testRouteReadsItsInputAndNeverLaunchesIt(): void {

		$witness = file_get_contents(self::CORPUS.'/jouable-en-dev.md');
		$name = '2026-01-01-fichier-qui-n-existe-pas';

		$this->assertEquals(NULL, MigrationPlayLib::getPath($name));

		$result = $this->route(['file='.$name, 'stdin=1', 'format=json'], $witness);
		$reading = json_decode($result['output'], TRUE);

		$this->assertEquals(0, $result['code'], $result['output']);
		$this->assertEquals([MigrationFormatLib::FORMAT, $name], [$reading['format'], $reading['file']]);
		$this->assertEquals(MigrationFormatLib::read($witness)['steps'], $reading['steps'], 'le texte de l\'entrée se lit comme celui du fichier');

		$result = $this->route(['file='.$name, 'stdin=1', 'plan=1', 'format=json'], $witness);
		$plan = json_decode($result['output'], TRUE);

		$this->assertEquals(0, $result['code'], $result['output']);
		$this->assertEquals([MigrationPlayLib::PLAN_FORMAT, $name, ['hors', 'seule', 'ailleurs']], [$plan['format'], $plan['file'], array_column($plan['steps'], 'class')]);

		$result = $this->route(['file='.$name, 'stdin=1', 'step=1', 'show=1'], $witness);

		$this->assertEquals(0, $result['code']);
		$this->assertTrue(str_contains($result['output'], ' data/migration file='.$name.' step=1 play=1'."\n"), 'la commande montrée nomme le fichier, sans stdin');
		$this->assertTrue(str_starts_with($result['output'], MigrationPlayLib::SHOWN_INPUT."\n".$name."\n"), 'et la sortie dit en tête quel texte ces commandes jouent');
		$this->assertEquals('Les commandes affichées jouent le fichier de migration/ qui porte ce nom, pas le texte lu sur l\'entrée.', MigrationPlayLib::SHOWN_INPUT);

		$result = $this->route(['file='.$name, 'stdin=1', 'step=1', 'show=1', 'format=json'], $witness);

		$this->assertEquals(MigrationPlayLib::SHOWN_INPUT, json_decode($result['output'], TRUE)['notice'], 'le json le dit par sa clé notice');

		$result = $this->route(['file=jouable-en-dev', 'corpus=1', 'step=1', 'show=1', 'format=json']);

		$this->assertTrue(array_key_exists('notice', json_decode($result['output'], TRUE)), 'sans stdin, la clé est là');
		$this->assertEquals(NULL, json_decode($result['output'], TRUE)['notice'], 'et vide');
		$this->assertFalse(str_contains($this->route(['file=jouable-en-dev', 'corpus=1', 'step=1', 'show=1'])['output'], MigrationPlayLib::SHOWN_INPUT), 'et le texte ne porte pas la phrase');

		foreach([['check=1'], ['step=2', 'check=1'], ['step=2', 'play=1'], ['play=1'], ['step=2', 'play=1', 'format=json']] as $mode) {

			$result = $this->route(['file='.$name, 'stdin=1', ...$mode], '');

			$this->assertEquals(MigrationPlayLib::EXIT_REFUSED, $result['code'], 'stdin=1 avec '.implode(' ', $mode).' est refusé');
			$this->assertTrue(str_contains($result['output'], 'stdin=1 ne se demande ni avec check ni avec play.'), 'et le dit, avec '.implode(' ', $mode));

		}

		// `back=1` se lit sur l'entrée, `revenir` ayant ramené un code qui n'a plus le fichier : il passe la commande
		// et s'arrête aux refus de l'étape, ici une crontab de production lue en dev, puis une étape php.
		$account = file_get_contents(self::CORPUS.'/compte-lecture.md');

		$this->assertTrue(str_contains($this->route(['file='.$name, 'stdin=1', 'step=8', 'back=1'], $account)['output'], 'REFUS serveur.'), 'une crontab d\'un autre serveur');
		$this->assertTrue(str_contains($this->route(['file='.$name, 'stdin=1', 'step=1', 'back=1'], $account)['output'], 'REFUS nature.'), 'une étape qui n\'est pas une crontab');

		// Le nom d'un fichier qui existe ne change rien : c'est l'entrée qui serait jouée.
		$existing = basename(glob(LIME_DIRECTORY.'/migration/2026-11-*.md')[0], '.md');
		$result = $this->route(['file='.$existing, 'stdin=1', 'step=2', 'play=1'], '');

		$this->assertEquals(MigrationPlayLib::EXIT_REFUSED, $result['code']);
		$this->assertTrue(str_starts_with($result['output'], 'REFUS commande. '), 'refusé pour stdin, quel que soit le nom');

		$refused = [
			'commande' => [['file='.$name, 'stdin=0'], ['file='.$name, 'stdin='], ['file=jouable-en-dev', 'corpus=1', 'stdin=1']],
			'fichier' => [['file=jouable-en-dev', 'stdin=1'], ['file=../'.$name, 'stdin=1'], ['file='.$name.'.md', 'stdin=1', 'plan=1'], ['stdin=1']],
		];

		foreach($refused as $code => $commands) {

			foreach($commands as $arguments) {

				$result = $this->route($arguments, $witness);

				$this->assertEquals(MigrationPlayLib::EXIT_REFUSED, $result['code'], json_encode($arguments).' est refusé');
				$this->assertTrue(str_starts_with($result['output'], 'REFUS '.$code.'. '), json_encode($arguments).' dit son refus, '.$code);

			}

		}

		$result = $this->route(['file='.$name, 'stdin=1', 'plan=1', 'format=json'], file_get_contents(self::CORPUS.'/refus-cles.md'));
		$cases = json_decode(file_get_contents(self::CORPUS.'/cas.json'), TRUE);

		$this->assertEquals(MigrationPlayLib::EXIT_REFUSED, $result['code'], 'un texte refusé n\'a pas de plan');
		$this->assertEquals($cases['refuses']['refus-cles'], array_map(fn(array $refusal) => ['code' => $refusal['code'], 'line' => $refusal['line']], json_decode($result['output'], TRUE)['refusals']));

		$result = $this->route(['file='.$name, 'stdin=1', 'plan=1'], '');

		$this->assertEquals(MigrationPlayLib::EXIT_REFUSED, $result['code'], 'une entrée vide ne porte aucune étape');
		$this->assertTrue(str_contains($result['output'], 'aucune-etape'));

	}

	/**
	 * Chaque ligne du plan dit quelles étapes la retiennent, et une étape nommée jouée ne retient plus
	 * rien : la même fonction rejuge, et ce qu'`apres` masquait reparait.
	 */
	public function testPlanNamesWhatHoldsAStepAndRejudgesWithoutIt(): void {

		$now = '2026-11-20 09:00';
		$witness = $this->getSteps('jouable-en-dev');
		$suite = $this->getSteps('script-et-suite');

		// L'étape 3 du témoin, irréversible, arrête en production. Derrière elle, une lecture, puis la même qui détruit.
		$reader = ['number' => 4, 'servers' => ['production'], 'after' => [3]] + $suite[3];
		$breaker = ['number' => 5, 'irreversible' => 'tout est remplacé.', 'after' => [3]] + $reader;
		$steps = [...$witness, $reader, $breaker, ['number' => 6, 'after' => [4, 5]] + $reader];
		$lines = fn(array $done) => array_map(fn(array $line) => [$line['class'], $line['code'], $line['waited']], MigrationPlayLib::getPlan($steps, 'production', $now, $done));

		$this->assertEquals(2, MigrationPlayLib::PLAN_FORMAT, 'la forme du plan a changé avec `waited`');
		$this->assertEquals([['ailleurs', NULL, []], ['seule', NULL, []], ['arret', 'irreversible', []], ['arret', 'apres', [3]], ['arret', 'apres', [3]], ['arret', 'apres', [4, 5]]], $lines([]));
		$this->assertEquals([['ailleurs', NULL, []], ['seule', NULL, []], ['arret', 'irreversible', []], ['seule', NULL, []], ['arret', 'irreversible', []], ['arret', 'apres', [5]]], $lines([3]), 'l\'étape 3 dite jouée, la lecture se joue seule et l\'irréversible reparait');
		$this->assertEquals($lines([]), $lines([1, 2, 99]), 'une étape qui ne retenait rien, ou absente, ne change rien');

		// Une étape qui s'arrête par sa nature garde ce code, et dit quand même ce qui la retient.
		$plan = MigrationPlayLib::getPlan([$witness[2], ['nature' => 'mysql'] + $reader], 'production', $now);

		$this->assertEquals(['nature', [3]], [$plan[1]['code'], $plan[1]['waited']]);

		// Une étape jouée ne laisse pas voir ce qui la précède.
		$gesture = ['number' => 1, 'after' => []] + $this->getSteps('compte-lecture')[2];
		$through = ['number' => 2, 'servers' => ['dev'], 'after' => [1]] + $suite[1];
		$last = ['number' => 3, 'servers' => ['production'], 'after' => [2]] + $suite[3];

		$this->assertEquals([1], MigrationPlayLib::getPlan([$gesture, $through, $last], 'production', $now)[2]['waited']);
		$this->assertEquals([], MigrationPlayLib::getPlan([$gesture, $through, $last], 'production', $now, [2])[2]['waited']);

	}

	/**
	 * `alone=1` ne joue que ce que le plan dit `seule` à l'heure du jeu. Derrière un arrêt, il relit en
	 * lecture seule le contrôle de ce qui retient, et ne lève l'arrêt que si tout répond DEJA JOUEE.
	 * Aucun processus : `$run` rejoue une suite de sorties.
	 */
	public function testAloneRefusesWhatThePlanDoesNotPlayAlone(): void {

		$now = '2026-11-20 09:00';
		$witness = $this->getSteps('jouable-en-dev');
		$suite = $this->getSteps('script-et-suite');
		$account = $this->getSteps('compte-lecture');

		$toPlay = ['code' => 0, 'output' => "A JOUER\n"];
		$done = ['code' => 0, 'output' => "DEJA JOUEE\n"];

		// Rend le refus, sa classe et son code de plan, et les commandes lancées.
		$alone = function(array $steps, int $number, array $outputs = []) use ($now): array {

			$commands = [];

			$run = function(array $command) use (&$commands, &$outputs): array {
				$commands[] = $command[3];
				return array_shift($outputs);
			};

			$refusal = MigrationPlayLib::getAloneRefusal($steps, array_column($steps, NULL, 'number')[$number], 'x', 'production', $now, $run);

			return [($refusal === NULL) ? NULL : [$refusal['plan']['class'], $refusal['plan']['code']], $refusal['message'] ?? NULL, $commands];

		};

		$production = array_map(fn(array $step) => ($step['nature'] === 'script') ? $step : ['servers' => ['production']] + $step, $suite);

		$this->assertEquals([NULL, NULL, []], $alone($production, 4), 'une étape que le plan dit seule passe, sans rien lancer');
		$this->assertEquals([['script', NULL], 'L\'étape ne se joue pas seule, le plan la dit script. Une étape de nature script se joue par data/upgrade.', []], $alone($production, 1));
		$this->assertEquals([NULL, NULL, []], $alone($production, 3), 'une crontab que le plan dit seule passe, sans rien lancer');

		// Une lecture qui porte `Lire avant` se joue seule, et sa sortie se lit avant la suite (D3-accord-flux) ;
		// une étape qui écrit reste tenue par sa consigne
		$read = fn(array $more) => array_map(fn(array $step) => ($step['number'] === 4) ? array_replace($step, ['readBefore' => 'la sortie se rend au chantier.'] + $more) : $step, $production);

		$this->assertFalse($production[3]['writes'], 'l\'étape 4 de la suite est une lecture');
		$this->assertEquals([NULL, NULL, []], $alone($read([]), 4), 'une lecture à lire avant');
		$this->assertEquals([['arret', 'lire-avant'], []], array_values(array_diff_key($alone($read(['writes' => TRUE]), 4), [1 => NULL])), 'une étape qui écrit, à lire avant');
		$this->assertEquals([['arret', 'nature'], []], array_values(array_diff_key($alone($account, 3), [1 => NULL])), 'un geste');
		$this->assertEquals([['ailleurs', NULL], []], array_values(array_diff_key($alone($account, 4), [1 => NULL])), 'une étape de la dev');
		$this->assertEquals([['hors', NULL], 'L\'étape ne se joue pas seule, le plan la dit hors.', []], $alone([['servers' => ['production']] + $witness[0]], 1), 'une étape hors mise en production');
		$this->assertEquals([['arret', 'irreversible'], []], array_values(array_diff_key($alone($witness, 3), [1 => NULL])), 'ce qui détruit');

		// L'étape 3 du témoin, irréversible, porte un contrôle php : derrière elle, une lecture, puis la même qui détruit.
		$reader = ['number' => 4, 'servers' => ['production'], 'after' => [3]] + $suite[3];
		$steps = [...$witness, $reader, ['number' => 5, 'irreversible' => 'tout est remplacé.'] + $reader];

		[$refusal, , $commands] = $alone($steps, 4, [$done]);

		$this->assertEquals(NULL, $refusal, 'l\'amont répond jouée, l\'arrêt est levé');
		$this->assertEquals(1, count($commands), 'un seul contrôle, celui de l\'étape qui retient');
		$this->assertTrue(str_starts_with($commands[0], 'try { \data\MigrationPlayLib::readOnly(); '), 'en lecture seule');

		$this->assertEquals([['arret', 'apres'], 'L\'étape ne se joue pas seule. En amont, le contrôle ne dit pas jouée ici l\'étape 3.'], array_slice($alone($steps, 4, [$toPlay]), 0, 2));
		$this->assertEquals(['arret', 'apres'], $alone($steps, 4, [['code' => 1, 'output' => "DEJA JOUEE\n"]])[0], 'un contrôle sorti en erreur ne vaut pas jouée');
		$this->assertEquals([['arret', 'apres'], 'L\'étape ne se joue pas seule. En amont, le contrôle ne dit pas jouée ici l\'étape 3. '.MigrationPlayLib::READ_ONLY_REFUSALS['compte']], array_slice($alone($steps, 4, [['code' => 0, 'output' => MigrationPlayLib::READ_ONLY_MARK." compte\nDEJA JOUEE\n"]]), 0, 2), 'ni un contrôle que la lecture seule arrête, et le refus en dit la cause');
		$this->assertEquals(['arret', 'apres'], $alone($steps, 4, [['code' => 0, 'output' => "DEJA JOUEE ? non\n"]])[0], 'ni un mot suivi d\'autre chose');
		$this->assertEquals(['arret', 'irreversible'], $alone($steps, 5, [$done])[0], 'l\'arrêt levé, ce qu\'il masquait arrête à son tour');
		$this->assertEquals('L\'étape ne se joue pas seule, le plan la dit arret irreversible. IRREVERSIBLE, tout est remplacé.', $alone($steps, 5, [$done])[1]);

		// Deux étapes retiennent : toutes doivent répondre jouée.
		$second = ['number' => 4, 'title' => 'bis'] + $witness[2];
		$both = [...$witness, $second, ['number' => 5, 'after' => [3, 4]] + $reader];

		$this->assertEquals([NULL, 2], [$alone($both, 5, [$done, $done])[0], count($alone($both, 5, [$done, $done])[2])]);
		$this->assertEquals(['arret', 'apres'], $alone($both, 5, [$done, $toPlay])[0], 'une seule à jouer suffit à refuser');
		$this->assertEquals(['arret', 'apres'], $alone($both, 5, [$toPlay])[0]);

		// Sans contrôle que Lime lise ici, rien ne lève l'arrêt et rien ne se lance : quelqu'un lance l'étape.
		$unread = 'L\'étape ne se joue pas seule. En amont, l\'étape %d n\'a pas de contrôle que Lime lise ici. L\'étape 4 se lance par quelqu\'un.';
		$follower = ['number' => 4, 'servers' => ['production']] + $suite[3];

		$this->assertEquals([['arret', 'apres'], sprintf($unread, 3), []], $alone([$account[2], ['after' => [3]] + $follower], 4), 'derrière un geste');

		// Une crontab qui demande une lecture retient, et son contrôle, lu dans la crontab, répond comme un contrôle php.
		$crontab = ['readBefore' => 'prévenir l\'équipe.'] + $production[2];

		$this->assertEquals([NULL, NULL, []], $alone([$production[2], ['after' => [3]] + $follower], 4), 'derrière une crontab que le plan dit seule');
		$this->assertEquals([NULL, []], array_values(array_diff_key($alone([$crontab, ['after' => [3]] + $follower], 4), [1 => NULL])), 'derrière une crontab retirée, sans rien lancer');

		$this->crontab .= self::LINE."\n";

		$this->assertEquals([['arret', 'apres'], 'L\'étape ne se joue pas seule. En amont, le contrôle ne dit pas jouée ici l\'étape 3.', []], $alone([$crontab, ['after' => [3]] + $follower], 4), 'derrière une crontab qui porte encore sa ligne');

		// L'étape 7 de `compte-lecture`, un secret, porte un contrôle php : c'est lui qui répond, comme pour toute étape qui en a un.
		$this->assertEquals(NULL, $alone([$account[6], ['after' => [7]] + $follower], 4, [$done])[0], 'derrière un secret que son contrôle dit posé');
		$this->assertEquals(['arret', 'apres'], $alone([$account[6], ['after' => [7]] + $follower], 4, [$toPlay])[0], 'derrière un secret à poser');
		$this->assertEquals([['arret', 'apres'], sprintf($unread, 7), []], $alone([['blocks' => array_values(array_filter($account[6]['blocks'], fn(array $block) => $block['role'] !== 'controle'))] + $account[6], ['after' => [7]] + $follower], 4), 'derrière un secret sans contrôle');
		$this->assertEquals([['arret', 'apres'], sprintf($unread, 2), []], $alone([['moment' => 'après le code'] + $this->getSteps('chaque-poste')[1], ['after' => [2]] + $follower], 4), 'derrière un poste');

	}

	/**
	 * Sous `alone=1`, `play()` et `getPending()` lancent leurs contrôles en lecture seule, la commande de
	 * l'étape garde le compte qui écrit, et `launched` dit si elle est partie.
	 */
	public function testAlonePlaysWithReadOnlyControls(): void {

		$step = $this->getSteps('jouable-en-dev')[0];
		$toPlay = ['code' => 0, 'output' => "A JOUER\n"];
		$done = ['code' => 0, 'output' => "DEJA JOUEE\n"];

		$play = function(array $outputs, bool $readOnly = TRUE, ?array $played = NULL) use ($step): array {

			$commands = [];

			$run = function(array $command) use (&$commands, &$outputs): array {
				$commands[] = str_contains($command[3], 'readOnly()');
				return array_shift($outputs);
			};

			return MigrationPlayLib::play($played ?? $step, 'x', 'dev', [], $run, $readOnly) + ['commands' => $commands];

		};

		$played = $play([$toPlay, ['code' => 0, 'output' => "pose\n"], $done]);

		$this->assertEquals([MigrationPlayLib::STATE_PLAYED, TRUE, [TRUE, FALSE, TRUE]], [$played['state'], $played['launched'], $played['commands']], 'les deux contrôles en lecture seule, pas la commande de l\'étape');
		$this->assertEquals([FALSE, FALSE, FALSE], $play([$toPlay, ['code' => 0, 'output' => "pose\n"], $done], FALSE)['commands'], 'sans alone, play garde le compte qui écrit');

		$played = $play([$done]);

		$this->assertEquals([MigrationPlayLib::STATE_DONE, FALSE, [TRUE]], [$played['state'], $played['launched'], $played['commands']], 'déjà jouée, rien n\'est parti');

		$played = $play([$toPlay, ['code' => 3, 'output' => '']]);

		$this->assertEquals([MigrationPlayLib::STATE_FAILED, TRUE], [$played['state'], $played['launched']], 'une commande sortie en erreur est partie');

		$played = $play([$toPlay, ['code' => 0, 'output' => "pose\n"], $toPlay]);

		$this->assertEquals([MigrationPlayLib::STATE_FAILED, TRUE], [$played['state'], $played['launched']]);

		$reading = $this->getSteps('jouable-en-dev')[1];
		$played = $play([['code' => 0, 'output' => "fin\n"]], TRUE, $reading);

		$this->assertEquals([MigrationPlayLib::STATE_PLAYED, TRUE, [TRUE]], [$played['state'], $played['launched'], $played['commands']], 'une lecture n\'a pas de contrôle, et son bloc tourne sous le compte de lecture');
		$this->assertEquals([FALSE], $play([['code' => 0, 'output' => "fin\n"]], FALSE, $reading)['commands'], 'sans alone, la lecture garde le compte qui écrit');

		foreach(['ecriture', 'compte', 'base', 'droit', 'requete'] as $cause) {

			// La bascule relance l'erreur : la commande sort en erreur, et c'est la cause qui se lit.
			$played = $play([['code' => 255, 'output' => MigrationPlayLib::READ_ONLY_MARK.' '.$cause."\nPHP Fatal error\n"]], TRUE, $reading);

			$this->assertEquals([MigrationPlayLib::STATE_FAILED, TRUE, MigrationPlayLib::READ_ONLY_STEP.' '.MigrationPlayLib::READ_ONLY_REFUSALS[$cause].' '.MigrationPlayLib::READ_ONLY_STEP_RETRY], [$played['state'], $played['launched'], $played['message']]);

		}

		$this->assertEquals('La commande est sortie en 255.', $play([['code' => 255, 'output' => MigrationPlayLib::READ_ONLY_MARK." ecriture\n"]], FALSE, $reading)['message'], 'sans alone, la marque n\'est pas lue');
		$this->assertEquals('La commande est sortie en 255.', $play([$toPlay, ['code' => 255, 'output' => MigrationPlayLib::READ_ONLY_MARK." ecriture\n"]])['message'], 'une étape qui écrit garde le compte qui écrit, la marque n\'y est pas lue');

		// Une étape configure qui n'écrit pas lance une route dans son processus : la bascule ne l'atteint pas.
		$configure = $this->getSteps('relecture-par-fichier')[0];
		$command = NULL;
		MigrationPlayLib::play($configure, 'x', 'production', [], function(array $arguments) use (&$command): array {
			$command = $arguments;
			return ['code' => 0, 'output' => ''];
		}, TRUE);

		$this->assertEquals(['configure', FALSE, FALSE], [$configure['nature'], $configure['writes'], str_contains(implode(' ', $command), 'readOnly()')]);

		// Le contrôle d'après jeu que la lecture seule arrête dit sa cause.
		$played = $play([$toPlay, ['code' => 0, 'output' => "pose\n"], ['code' => 0, 'output' => MigrationPlayLib::READ_ONLY_MARK." droit\n"]]);

		$this->assertEquals([MigrationPlayLib::STATE_FAILED, TRUE, 'L\'étape a été jouée et son contrôle ne répond toujours pas DEJA JOUEE. '.MigrationPlayLib::READ_ONLY_REFUSALS['droit']], [$played['state'], $played['launched'], $played['message']]);

		$skipped = MigrationPlayLib::play($this->getSteps('relecture-par-fichier')[2], 'x', 'production', ['appels' => '0'], fn(array $command) => $done, TRUE);

		$this->assertEquals([MigrationPlayLib::STATE_SKIPPED, FALSE], [$skipped['state'], $skipped['launched']]);

		$steps = $this->getSteps('jouable-en-dev');
		$seen = [];
		$run = function(array $command) use (&$seen, $toPlay): array {
			$seen[] = str_contains($command[3], 'readOnly()');
			return $toPlay;
		};

		$this->assertEquals([1], MigrationPlayLib::getPending($steps, $steps[1], 'x', 'dev', $run, readOnly: TRUE));
		$this->assertEquals([1], MigrationPlayLib::getPending($steps, $steps[1], 'x', 'dev', $run));
		$this->assertEquals([TRUE, FALSE], $seen, 'getPending ne bascule que sous alone');
		$this->assertEquals([1], MigrationPlayLib::getPending($steps, $steps[1], 'x', 'dev', fn(array $command) => ['code' => 0, 'output' => MigrationPlayLib::READ_ONLY_MARK." compte\nDEJA JOUEE\n"], readOnly: TRUE), 'un amont illisible retient');

	}

	/**
	 * `attempt()` est ce que la route appelle pour `play=1`, avec `alone` tel qu'elle l'a reçu : c'est ici
	 * qu'un test sans processus voit que les contrôles de l'amont et de l'étape basculent sous `alone`,
	 * et seulement sous lui. La route n'y ajoute que le verrou de dev, passé par `$before`.
	 */
	public function testAttemptPassesAloneDownToEveryControl(): void {

		$now = '2026-11-20 09:00';
		$toPlay = ['code' => 0, 'output' => "A JOUER\n"];
		$done = ['code' => 0, 'output' => "DEJA JOUEE\n"];

		// Rend ce qu'`attempt()` rend, les commandes lancées (vrai quand elles basculent) et le nombre d'appels à `$before`.
		$attempt = function(array $steps, int $number, string $server, bool $alone, array $outputs, array $values = [], ?int $accept = NULL) use ($now): array {

			$commands = [];
			$before = 0;

			$run = function(array $command) use (&$commands, &$outputs): array {
				$commands[] = str_contains($command[3], 'readOnly()');
				return array_shift($outputs);
			};

			$result = MigrationPlayLib::attempt($steps, array_column($steps, NULL, 'number')[$number], 'x', $server, $now, $values, $accept, $alone, function() use (&$before): void {
				$before++;
			}, $run, fn(string $name) => TRUE);

			return $result + ['commands' => $commands, 'before' => $before];

		};

		// `script-et-suite` en dev : l'étape 2 écrit derrière un script, l'étape 4 lit derrière l'étape 2.
		$suite = $this->getSteps('script-et-suite');

		$played = $attempt($suite, 2, 'dev', TRUE, [$toPlay, ['code' => 0, 'output' => ''], $done]);

		$this->assertEquals([NULL, MigrationPlayLib::STATE_PLAYED, TRUE, 1], [$played['refusal'], $played['played']['state'], $played['played']['launched'], $played['before']]);
		$this->assertEquals([TRUE, FALSE, TRUE], $played['commands'], 'sous alone, les deux contrôles de l\'étape basculent, pas sa commande');
		$this->assertEquals([FALSE, FALSE, FALSE], $attempt($suite, 2, 'dev', FALSE, [$toPlay, ['code' => 0, 'output' => ''], $done])['commands'], 'sans alone, rien ne bascule');

		$played = $attempt($suite, 4, 'dev', TRUE, [$done, ['code' => 0, 'output' => '']]);

		$this->assertEquals([NULL, 1, [TRUE, TRUE]], [$played['refusal'], $played['before'], $played['commands']], 'le contrôle de l\'amont bascule, et le bloc de la lecture aussi');
		$this->assertEquals([FALSE, FALSE], $attempt($suite, 4, 'dev', FALSE, [$done, ['code' => 0, 'output' => '']])['commands']);

		// L'amont à jouer, ou illisible : refus `apres`, rien de joué, `$before` jamais appelée.
		$played = $attempt($suite, 4, 'dev', TRUE, [$toPlay]);

		$this->assertEquals([['code' => 'apres', 'message' => 'En amont, le contrôle ne dit pas jouée ici l\'étape 2.'], NULL, 0, [TRUE]], [$played['refusal'], $played['played'], $played['before'], $played['commands']]);

		$played = $attempt($suite, 4, 'dev', TRUE, [['code' => 0, 'output' => MigrationPlayLib::READ_ONLY_MARK." compte\nDEJA JOUEE\n"]]);

		$this->assertEquals(['code' => 'apres', 'message' => 'En amont, le contrôle ne dit pas jouée ici l\'étape 2. '.MigrationPlayLib::READ_ONLY_REFUSALS['compte']], $played['refusal'], 'le refus d\'amont dit la cause de la lecture seule');
		$this->assertEquals(0, $played['before']);

		// Le refus `seule` passe avant ceux de play=1, et rien n'est lancé.
		$account = $this->getSteps('compte-lecture');
		$played = $attempt($account, 3, 'dev', TRUE, []);

		$this->assertEquals(['seule', ['class' => 'arret', 'code' => 'nature'], NULL, 0, []], [$played['refusal']['code'], $played['refusal']['plan'], $played['played'], $played['before'], $played['commands']]);
		$this->assertEquals('nature', $attempt($account, 3, 'dev', FALSE, [])['refusal']['code'], 'sans alone, le refus de play=1');

		// Ce que play=1 seul joue et que le plan ne dit pas seule : l'étape 1 du témoin, hors mise en production.
		$witness = $this->getSteps('jouable-en-dev');

		$this->assertEquals('seule', $attempt($witness, 1, 'dev', TRUE, [])['refusal']['code']);

		$played = $attempt($witness, 1, 'dev', FALSE, [$toPlay, ['code' => 0, 'output' => "pose\n"], $done]);

		$this->assertEquals([NULL, 1, [FALSE, FALSE, FALSE]], [$played['refusal'], $played['before'], $played['commands']]);

		// L'accord ne passe pas la garde de alone : en production, l'irréversible du témoin reste refusée `seule`.
		$this->assertEquals('seule', $attempt($witness, 3, 'production', TRUE, [], [], 3)['refusal']['code']);
		$this->assertEquals('irreversible', $attempt($witness, 3, 'production', FALSE, [])['refusal']['code']);

	}

	/**
	 * Par la route, `alone=1` n'est éprouvé que sur ses refus, et chaque cas porte sur une étape que
	 * `play=1` refuse aussi (un geste, une étape d'un autre serveur) : une garde tombée rend un autre
	 * refus, jamais un jeu, donc jamais le verrou de schéma des tests. Le jeu lui-même s'éprouve sans
	 * processus, par `testAlonePlaysWithReadOnlyControls()`.
	 */
	public function testRouteRefusesAloneBeforeAnythingRuns(): void {

		$geste = ['file=compte-lecture', 'corpus=1', 'step=3'];

		$commands = [
			'alone=1 ne se demande qu\'avec play=1.' => [[...$geste, 'alone=1'], [...$geste, 'plan=1', 'alone=1'], [...$geste, 'show=1', 'alone=1'], [...$geste, 'check=1', 'alone=1']],
			'alone ne s\'écrit que alone=1.' => [[...$geste, 'play=1', 'alone=0'], [...$geste, 'play=1', 'alone=']],
			'alone=1 ne se demande ni avec accept ni avec une valeur.' => [[...$geste, 'play=1', 'alone=1', 'accept=3'], [...$geste, 'play=1', 'alone=1', 'value[appels]=5']],
		];

		foreach($commands as $message => $cases) {

			foreach($cases as $arguments) {

				$result = $this->route($arguments);

				$this->assertEquals([MigrationPlayLib::EXIT_REFUSED, 'REFUS commande. '.$message."\n".'ECHEC : rien n\'a été lancé, '.rtrim($message, '.').' (commande). Suite : php framework/lime.php -e '.LIME_ENV.' data/migration file=compte-lecture corpus=1 show=1'."\n"], [$result['code'], $result['output']], implode(' ', $arguments));

			}

		}

		$result = $this->route([...$geste, 'play=1', 'alone=1']);

		$this->assertEquals([MigrationPlayLib::EXIT_REFUSED, 'REFUS seule. L\'étape ne se joue pas seule, le plan la dit arret nature. Une étape de nature geste se fait à la main.'."\n".'ECHEC : rien n\'a été lancé, l\'étape ne se joue pas seule, le plan la dit arret nature (seule). Suite : php framework/lime.php -e '.LIME_ENV.' data/migration file=compte-lecture corpus=1 step=3 show=1'."\n"], [$result['code'], $result['output']], 'un refus de l\'étape renvoie à sa lecture');

		$result = $this->route([...$geste, 'play=1', 'alone=1', 'format=json']);
		$answer = json_decode($result['output'], TRUE);

		$this->assertEquals([MigrationPlayLib::EXIT_REFUSED, MigrationFormatLib::FORMAT, 'seule', ['class' => 'arret', 'code' => 'nature']], [$result['code'], $answer['format'], $answer['refusal']['code'], $answer['refusal']['plan']]);

		// L'étape 3 du témoin se joue en production : en dev, le plan la dit ailleurs.
		$result = $this->route(['file=jouable-en-dev', 'corpus=1', 'step=3', 'play=1', 'alone=1', 'format=json']);
		$answer = json_decode($result['output'], TRUE);

		$this->assertEquals([MigrationPlayLib::EXIT_REFUSED, 'seule', ['class' => 'ailleurs', 'code' => NULL]], [$result['code'], $answer['refusal']['code'], $answer['refusal']['plan']]);

		// Sans alone, le refus de play=1 est celui d'avant.
		$this->assertTrue(str_starts_with($this->route([...$geste, 'play=1'])['output'], 'REFUS nature. '));

	}

	/**
	 * L'étape `script` d'un script que sa déclaration borne à d'autres serveurs sort `ailleurs`, avec ces
	 * serveurs : dite `script`, elle promettait un jeu par data/upgrade, qui y répond AILLEURS.
	 */
	public function testPlanSaysElsewhereAScriptStepWhoseScriptIsBoundToOtherServers(): void {

		$now = '2026-11-20 09:00';
		$suite = $this->getSteps('script-et-suite');
		$line = fn(?array $elsewhere, string $server = 'production') => MigrationPlayLib::getPlan($suite, $server, $now, elsewhere: $elsewhere);
		$classes = fn(array $plan) => array_column($plan, 'class');

		$this->assertEquals(['script', 'seule', 'seule', 'seule', 'seule'], $classes($line(NULL)), 'sans borne connue, le plan d\'avant');

		$plan = $line(['démo']);

		$this->assertEquals(['ailleurs', 'seule', 'seule', 'seule', 'seule'], $classes($plan), 'seule l\'étape script change');
		$this->assertEquals(['démo'], $plan[0]['servers']);
		$this->assertEquals('L\'étape se joue sur démo, pas sur ce serveur.', $plan[0]['message']);
		$this->assertEquals(NULL, $plan[0]['code']);
		$this->assertEquals('script', $plan[0]['nature']);

		// Ce qui suit le script le traverse comme avant : rien ne se tient de plus derrière lui
		$this->assertEquals(array_slice($line(NULL), 1), array_slice($plan, 1));
		$this->assertTrue(str_starts_with(MigrationPlayLib::getPlanText('x', $line(['démo', 'bac à sable'])), 'x'."\n".'Étape 1'."\t".'ailleurs'."\n".'L\'étape se joue sur démo, bac à sable, pas sur ce serveur.'."\n".'Étape 2'));

		// La borne se lit dans le `.php` du même nom, sans le charger
		$directory = sys_get_temp_dir().'/zz-otf-plan-'.bin2hex(random_bytes(6));
		mkdir($directory.'/package', 0700, TRUE);

		try {

			$script = fn(string $constant) => '<?php'."\n".'return new class extends \data\UpgradeLib {'."\n".$constant."\n".'	public function check(): bool { throw new \Exception(\'jamais chargé\'); }'."\n".'	public function run(): void {}'."\n".'};'."\n";

			file_put_contents($directory.'/2026-11-01-demo.php', $script('	const SERVERS = \'démo\';'));
			file_put_contents($directory.'/package/2026-11-02-deux.php', $script('	const SERVERS = \'démo, bac à sable\';'));
			file_put_contents($directory.'/2026-11-03-partout.php', $script(''));
			file_put_contents($directory.'/2026-11-04-inconnu.php', $script('	const SERVERS = \'lune\';'));

			$elsewhere = fn(string $name, ?string $server) => MigrationPlayLib::getScriptElsewhere($name, $server, [$directory, $directory.'/package']);

			$this->assertEquals(['démo'], $elsewhere('2026-11-01-demo', 'production'));
			$this->assertEquals(['démo'], $elsewhere('2026-11-01-demo', NULL), 'une installation inconnue ne joue aucun script borné');
			$this->assertEquals(NULL, $elsewhere('2026-11-01-demo', 'démo'), 'sur son serveur');
			$this->assertEquals(NULL, $elsewhere('2026-11-01-demo', 'dev'), 'la dev joue tout');
			$this->assertEquals(['démo', 'bac à sable'], $elsewhere('2026-11-02-deux', 'production'), 'dans le dossier d\'un package');
			$this->assertEquals(NULL, $elsewhere('2026-11-02-deux', 'bac à sable'));
			$this->assertEquals(NULL, $elsewhere('2026-11-03-partout', 'production'), 'sans borne');
			$this->assertEquals(NULL, $elsewhere('2026-11-04-inconnu', 'production'), 'une borne illisible n\'écarte pas, data/upgrade le dira illisible');
			$this->assertEquals(NULL, $elsewhere('2026-11-05-absent', 'production'), 'avant le tirage, le script n\'est pas sur le disque');
			$this->assertEquals(NULL, $elsewhere('../2026-11-01-demo', 'production'), 'un nom hors du motif ne cherche aucun fichier');
			$this->assertEquals(NULL, $elsewhere('package/2026-11-02-deux', 'production'));

		} finally {

			array_map(unlink(...), glob($directory.'/package/*.php'));
			array_map(unlink(...), glob($directory.'/*.php'));
			rmdir($directory.'/package');
			rmdir($directory);

		}

	}

	/**
	 * Le `check()` d'un script répond par l'installation qui porte les scripts, et un script qui ne se lit
	 * pas ne se dit ni joué ni à jouer.
	 */
	public function testScriptAnswersItsCheck(): void {

		$directory = sys_get_temp_dir().'/zz-otf-check-'.bin2hex(random_bytes(6));
		mkdir($directory, 0700);

		try {

			$script = fn(string $check) => '<?php'."\n".'return new class extends \data\UpgradeLib {'."\n".'	public function check(): bool { '.$check.' }'."\n".'	public function run(): void {}'."\n".'};'."\n";

			file_put_contents($directory.'/2026-11-01-joue.php', $script('return TRUE;'));
			file_put_contents($directory.'/2026-11-02-a-jouer.php', $script('return FALSE;'));
			file_put_contents($directory.'/2026-11-03-casse.php', $script('throw new \Exception(\'illisible\');'));

			$this->assertEquals(TRUE, MigrationPlayLib::checkScript('2026-11-01-joue', [$directory]));
			$this->assertEquals(FALSE, MigrationPlayLib::checkScript('2026-11-02-a-jouer', [$directory]));
			$this->assertEquals(NULL, MigrationPlayLib::checkScript('2026-11-03-casse', [$directory]), 'un check() qui lève ne dit rien');
			$this->assertEquals(NULL, MigrationPlayLib::checkScript('2026-11-04-absent', [$directory]));

		} finally {

			array_map(unlink(...), glob($directory.'/*.php'));
			rmdir($directory);

		}

	}

	/**
	 * Un script borné à d'autres serveurs n'est jamais joué ici par data/upgrade : son étape répond
	 * AILLEURS sans que son `check()` soit appelé, ce qui la suit la traverse et se joue, et le fichier
	 * n'est pas dit A JOUER à cause d'elle. Sur son serveur, rien ne change : le `check()` répond.
	 */
	public function testAScriptBoundToOtherServersAnswersElsewhereAndHoldsNothing(): void {

		$now = '2026-11-20 09:00';
		$suite = $this->getSteps('script-et-suite');
		$toPlay = ['code' => 0, 'output' => "A JOUER\n"];
		$done = ['code' => 0, 'output' => "DEJA JOUEE\n"];

		$checked = 0;
		$check = function(string $name) use (&$checked): bool {
			$checked++;
			return FALSE;
		};

		$asked = [];
		$bound = function(string $name, ?string $server) use (&$asked): ?array {
			$asked[] = [$name, $server];
			return ($server === 'production') ? ['démo'] : NULL;
		};

		// Le contrôle
		$this->assertEquals('AILLEURS', MigrationPlayLib::control($suite[0], '2026-11-01-demo', 'production', NULL, $check, FALSE, $bound)['verdict']);
		$this->assertEquals(0, $checked, 'le check() d\'un script borné ailleurs n\'est pas appelé');
		$this->assertEquals([['2026-11-01-demo', 'production']], $asked, 'la borne se demande pour le fichier et le serveur du contrôle');

		$this->assertEquals('A JOUER', MigrationPlayLib::control($suite[0], '2026-11-01-demo', 'démo', NULL, $check, FALSE, $bound)['verdict'], 'sur son serveur, le check() répond');
		$this->assertEquals(1, $checked);

		$run = function(array $command): array {
			throw new \Exception('aucun contrôle php ne se lance ici');
		};

		$this->assertEquals('DEJA JOUEE', MigrationPlayLib::control($suite[2], '2026-11-01-demo', 'production', $run, $check, FALSE, fn() => ['démo'])['verdict'], 'la borne d\'un script ne dit rien d\'une autre étape, ici une crontab lue dans ses lignes');

		// L'amont : l'étape 2 suit le script
		$checked = 0;
		$run = fn(array $output) => fn(array $command) => $output;

		$this->assertEquals([1], $suite[1]['after']);
		$this->assertEquals([], MigrationPlayLib::getPending($suite, $suite[1], '2026-11-01-demo', 'production', $run($toPlay), $check, FALSE, $bound), 'ce qui suit un script borné ailleurs n\'attend pas');
		$this->assertEquals(0, $checked);
		$this->assertEquals([1], MigrationPlayLib::getPending($suite, $suite[1], '2026-11-01-demo', 'démo', $run($toPlay), $check, FALSE, $bound), 'sur le serveur du script, son check() retient');
		$this->assertEquals(1, $checked);
		$this->assertEquals([1], MigrationPlayLib::getPending($suite, $suite[1], '2026-11-01-demo', 'production', $run($toPlay), $check, FALSE, fn() => NULL), 'un script sans borne retient comme avant');

		// Le jeu : l'étape 2 se joue en production derrière le script borné, et reste refusée derrière un script à jouer ici
		$production = array_map(fn(array $step) => ($step['nature'] === 'script') ? $step : ['servers' => ['production']] + $step, $suite);
		$outputs = [$toPlay, ['code' => 0, 'output' => ''], $done];
		$before = 0;

		$attempt = function(?\Closure $elsewhere) use ($production, $now, $check, &$before, &$outputs): array {

			return MigrationPlayLib::attempt($production, $production[1], '2026-11-01-demo', 'production', $now, [], NULL, FALSE, function() use (&$before): void {
				$before++;
			}, function(array $command) use (&$outputs): array {
				return array_shift($outputs);
			}, $check, $elsewhere);

		};

		$refused = $attempt(fn() => NULL);

		$this->assertEquals(['apres', NULL, 0], [$refused['refusal']['code'], $refused['played'], $before], 'derrière un script d\'ici pas encore joué, play=1 refuse');

		$played = $attempt($bound);

		$this->assertEquals([NULL, MigrationPlayLib::STATE_PLAYED, TRUE, 1], [$played['refusal'], $played['played']['state'], $played['played']['launched'], $before], 'derrière un script borné ailleurs, l\'étape se joue');
		$this->assertEquals([], $outputs, 'son contrôle, son jeu, son contrôle');

		// L'état du fichier
		$verdicts = fn(string $script, string $others) => [1 => $script] + array_fill(2, count($suite) - 1, $others);

		$this->assertEquals('DEJA JOUEE', MigrationPlayLib::getState($suite, $verdicts('AILLEURS', 'DEJA JOUEE')), 'un script borné ailleurs ne laisse pas le fichier à jouer');
		$this->assertEquals('A JOUER', MigrationPlayLib::getState($suite, $verdicts('A JOUER', 'DEJA JOUEE')), 'un script d\'ici à jouer, si');
		$this->assertEquals('AILLEURS', MigrationPlayLib::getState($suite, $verdicts('AILLEURS', 'AILLEURS')));

		// Ce qu'on tape : la commande de data/upgrade se montre pour le serveur du script, pas pour celui-ci
		$shown = MigrationPlayLib::show($suite[0], '2026-11-01-demo', 'production', elsewhere: $bound);

		$this->assertEquals([FALSE, 'démo'], [$shown['here'], $shown['server']]);
		$this->assertEquals('php framework/lime.php -e demo data/upgrade only=2026-11-01-demo', $shown['play']);
		$this->assertEquals('php framework/lime.php -e demo data/upgrade dry=1 only=2026-11-01-demo', $shown['control']);

		$shown = MigrationPlayLib::show($suite[0], '2026-11-01-demo', 'démo', elsewhere: $bound);

		$this->assertEquals([TRUE, 'démo', 'php framework/lime.php -e demo data/upgrade only=2026-11-01-demo'], [$shown['here'], $shown['server'], $shown['play']]);
		$this->assertEquals('php framework/lime.php -e prod data/upgrade only=2026-11-01-demo', MigrationPlayLib::show($suite[0], '2026-11-01-demo', 'production', elsewhere: fn() => NULL)['play'], 'sans borne, la commande d\'avant');

		// La borne est celle du script : une étape php du même fichier ne la lit pas et se montre ici
		$shown = MigrationPlayLib::show($production[1], '2026-11-01-demo', 'production', elsewhere: function(): array {
			throw new \Exception('la borne du script ne se lit pas pour une étape php');
		});

		$this->assertEquals([TRUE, 'production'], [$shown['here'], $shown['server']]);

		// play=1 sur l'étape du script : le refus nomme les serveurs du script borné, et reste celui de la nature sans borne
		$play = function(string $server, ?\Closure $elsewhere, bool $alone = FALSE) use ($production, $now, $check): ?array {

			return MigrationPlayLib::attempt($production, $production[0], '2026-11-01-demo', $server, $now, [], NULL, $alone, function(): void {
				throw new \Exception('une étape script ne se joue pas par play=1');
			}, function(array $command): array {
				throw new \Exception('aucun processus ne se lance pour une étape script');
			}, $check, $elsewhere)['refusal'];

		};

		$asked = [];

		$this->assertEquals(['code' => 'serveur', 'message' => 'L\'étape se joue sur démo, pas sur ce serveur.'], $play('production', $bound));
		$this->assertEquals([['2026-11-01-demo', 'production']], $asked, 'la borne se lit une fois, pour le fichier et le serveur du jeu');
		$this->assertEquals(['code' => 'nature', 'message' => 'Une étape de nature script se joue par data/upgrade.'], $play('démo', $bound), 'sur le serveur du script');
		$this->assertEquals('nature', $play('production', fn() => NULL)['code'], 'un script sans borne');
		$this->assertEquals('serveur', MigrationPlayLib::getRefusal($production[0], 'production', $now, elsewhere: ['démo', 'bac à sable'])['code']);
		$this->assertEquals('L\'étape se joue sur démo, bac à sable, pas sur ce serveur.', MigrationPlayLib::getRefusal($production[0], 'production', $now, elsewhere: ['démo', 'bac à sable'])['message']);
		$this->assertEquals(NULL, MigrationPlayLib::getRefusal($production[1], 'production', $now, elsewhere: ['démo']), 'la borne d\'un script ne refuse pas une autre étape');

		// alone=1 : le plan relu est celui de plan=1, l'étape du script borné y sort ailleurs
		$refusal = $play('production', $bound, TRUE);

		$this->assertEquals(['seule', ['class' => 'ailleurs', 'code' => NULL], 'L\'étape ne se joue pas seule, le plan la dit ailleurs. L\'étape se joue sur démo, pas sur ce serveur.'], [$refusal['code'], $refusal['plan'], $refusal['message']]);
		$this->assertEquals(['class' => 'script', 'code' => NULL], $play('démo', $bound, TRUE)['plan'], 'sur le serveur du script');
		$this->assertEquals(['class' => 'script', 'code' => NULL], $play('production', fn() => NULL, TRUE)['plan'], 'un script sans borne');

		$this->assertEquals(['class' => 'ailleurs', 'code' => NULL], MigrationPlayLib::getAloneRefusal($production, $production[0], '2026-11-01-demo', 'production', $now, elsewhere: $bound)['plan']);
		$this->assertEquals(NULL, MigrationPlayLib::getAloneRefusal($production, $production[3], '2026-11-01-demo', 'production', $now, elsewhere: $bound), 'une étape que le plan dit seule le reste à côté d\'un script borné');

		// Un fichier sans étape script ne lit aucune borne
		$others = array_map(fn(array $step) => ['after' => []] + $step, array_values(array_filter($production, fn(array $step) => $step['nature'] !== 'script')));

		$this->assertEquals(NULL, MigrationPlayLib::getAloneRefusal($others, array_column($others, NULL, 'number')[4], '2026-11-01-demo', 'production', $now, elsewhere: function(): array {
			throw new \Exception('la borne ne se lit pas pour un fichier sans étape script');
		}));

	}

	/**
	 * Le contrôle d'une crontab se lit dans la crontab du compte, par les seules lignes de ce serveur.
	 */
	public function testCrontabControlReadsItsLines(): void {

		$pose = $this->getSteps('compte-lecture')[7];
		$removal = $this->getSteps('script-et-suite')[2];
		$control = fn(array $step, string $server) => array_values(array_intersect_key(MigrationPlayLib::control($step, 'x', $server), ['verdict' => NULL, 'output' => NULL]));

		$this->assertEquals(['A JOUER', "A JOUER, 1 à poser\n"], $control($pose, 'production'), 'une ligne absente est à poser');
		$this->assertEquals(['DEJA JOUEE', "DEJA JOUEE\n"], $control($removal, 'production'), 'et déjà retirée');

		$this->crontab .= str_replace(' ', " \t ", self::LINE)."\n";

		$this->assertEquals(['DEJA JOUEE', "DEJA JOUEE\n"], $control($pose, 'production'), 'deux lignes qui ne diffèrent que par leurs blancs sont la même');
		$this->assertEquals(['A JOUER', "A JOUER, 1 à retirer\n"], $control($removal, 'production'));
		$this->assertEquals(['DEJA JOUEE', "DEJA JOUEE\n"], $control($removal, 'bac à sable'), 'au bac à sable, seule la ligne -e sandbox compte');

		$this->crontab = self::CRONTAB.'# '.self::LINE."\n";

		$this->assertEquals('A JOUER', $control($pose, 'production')[0], 'une ligne en commentaire n\'est pas posée');

		$this->crontab = NULL;

		$this->assertEquals('A JOUER', $control($pose, 'production')[0], 'un compte sans crontab n\'a aucune ligne');

		// Une étape de production et de dev dont le bloc ne porte que la ligne de production : rien n'est à faire en dev.
		$both = ['servers' => ['production', 'dev']] + $pose;
		$this->calls = [];

		$this->assertEquals(['DEJA JOUEE', "DEJA JOUEE, aucune ligne pour ce serveur\n"], $control($both, 'dev'));
		$this->assertEquals(['sans-objet', FALSE], array_values(array_intersect_key(MigrationPlayLib::play($both, 'x', 'dev'), ['state' => NULL, 'launched' => NULL])), 'et le jeu le dit sans objet');
		$this->assertEquals([], $this->calls, 'sans lire la crontab');

		CrontabLib::$process = fn(array $arguments, ?string $input) => NULL;

		$this->assertEquals('ILLISIBLE', $control($pose, 'production')[0], 'une crontab qui ne se lit pas ne dit rien');

	}

	/**
	 * La crontab ne se lit ni ne s'écrit que sous le compte qui possède le clone, celui que l'étape nomme
	 * quand elle en nomme un. Un refus ne lit rien.
	 */
	public function testCrontabIsTouchedOnlyByTheAccountOfTheClone(): void {

		$pose = $this->getSteps('compte-lecture')[7];
		$sandbox = $this->getSteps('bac-a-sable-crontab')[0];

		$identity = function(int $uid, ?int $owner, ?string $name): void {
			CrontabLib::$identity = fn() => ['uid' => $uid, 'owner' => $owner, 'name' => $name];
		};

		$refused = function(array $step, string $server): array {

			$this->calls = [];
			$played = MigrationPlayLib::play($step, 'x', $server);

			return [$played['state'], $played['launched'], $this->calls, MigrationPlayLib::control($step, 'x', $server)['verdict']];

		};

		$nothing = ['echec', FALSE, [], 'ILLISIBLE'];

		$identity(0, 0, 'root');

		$this->assertEquals($nothing, $refused($pose, 'production'), 'jamais en root');
		$this->assertEquals('La crontab ne se touche pas en root : sous le compte qui possède le clone.', MigrationPlayLib::control($pose, 'x', 'production')['message']);

		$identity(1000, 33, 'operateur');

		$this->assertEquals($nothing, $refused($pose, 'production'), 'ni sous un compte qui ne possède pas le clone');

		$identity(33, NULL, 'www-data');

		$this->assertEquals($nothing, $refused($pose, 'production'), 'ni sans .git dont le propriétaire se lise');

		$identity(1000, 1000, 'operateur');

		$this->assertEquals('www-data', $sandbox['account']);
		$this->assertEquals($nothing, $refused($sandbox, 'bac à sable'), 'ni sous un autre compte que celui que l\'étape nomme');
		$this->assertEquals('A JOUER', MigrationPlayLib::control($pose, 'x', 'production')['verdict'], 'une étape sans compte se lit sous celui qui possède le clone');

		$identity(33, 33, 'www-data');

		$this->assertEquals('A JOUER', MigrationPlayLib::control($sandbox, 'x', 'bac à sable')['verdict'], 'sous le compte qu\'elle nomme, elle se lit');

	}

	/**
	 * Le jeu d'une crontab réécrit la crontab lue, à l'octet, plus ou moins les lignes de ce serveur, et
	 * ne rend jamais ce qu'elle porte d'autre.
	 */
	public function testCrontabPlayAddsOrRemovesOnlyItsLines(): void {

		$pose = $this->getSteps('compte-lecture')[7];
		$removal = $this->getSteps('script-et-suite')[2];
		$other = '0 1 * * * /usr/local/bin/sauvegarde jeton=zqxSecret';

		// Sans saut de ligne final : la ligne posée ne se colle pas à la dernière.
		$this->crontab = self::CRONTAB.$other;
		$before = $this->crontab;

		$played = MigrationPlayLib::play($pose, 'x', 'production');

		$this->assertEquals(['jouee', 'DEJA JOUEE', TRUE, NULL], [$played['state'], $played['verdict'], $played['launched'], $played['message']]);
		$this->assertEquals([$before."\n".self::LINE."\n"], $this->written, 'la crontab lue à l\'octet, puis la ligne');
		$this->assertEquals(['-l', '-l', '-l', '-', '-l', '-l'], $this->calls, 'le contrôle, la lecture, la relecture avant l\'écriture, l\'écriture, la relecture après, le contrôle');
		$this->assertEquals('Ligne posée dans la crontab'."\n".'  '.self::LINE."\n".'Lignes actives de la crontab, 4 avant le jeu, 5 après.'."\n".'Les lignes actives hors du bloc sont celles d\'avant le jeu.'."\n", $played['output']);
		$this->assertFalse(str_contains($played['output'], hash('sha256', $before)) or str_contains($played['output'], hash('sha256', $this->crontab)), 'ni la crontab ni son empreinte');
		$this->assertFalse(str_contains(json_encode($played), 'zqxSecret'), 'la sortie ne porte jamais la crontab');

		$this->written = [];

		$this->assertEquals('deja-jouee', MigrationPlayLib::play($pose, 'x', 'production')['state']);
		$this->assertEquals([], $this->written, 'une ligne déjà posée ne réécrit rien');

		// Chaque ligne active égale part, celle qui ne diffère que par ses blancs comprise ; le commentaire reste.
		$this->crontab = self::CRONTAB.'# '.self::LINE."\n".self::LINE."\n".$other."\n".str_replace(' ', '  ', self::LINE)."\n";
		$this->repository['prod'] = '';

		$played = MigrationPlayLib::play($removal, 'x', 'production');

		$this->assertEquals(['jouee', 'DEJA JOUEE', TRUE], [$played['state'], $played['verdict'], $played['launched']]);
		$this->assertEquals(self::CRONTAB.'# '.self::LINE."\n".$other."\n", $this->crontab);
		$this->assertTrue(str_starts_with($played['output'], 'Ligne retirée de la crontab'."\n".'  '.self::LINE."\n".'Lignes actives'), 'seule la ligne de ce serveur, pas celle du bac à sable');

	}

	/**
	 * Tant qu'une garde refuse, rien ne s'écrit et `launched` reste faux.
	 */
	public function testCrontabPlayWritesNothingWhileAGuardRefuses(): void {

		$pose = $this->getSteps('compte-lecture')[7];
		$removal = $this->getSteps('script-et-suite')[2];

		$refused = function(array $step): array {
			$played = MigrationPlayLib::play($step, 'x', 'production');
			return [$played['state'], $played['launched'], $this->written];
		};

		$nothing = ['echec', FALSE, []];

		// La ligne du code en place
		$this->repository['prod'] = '';

		$this->assertEquals($nothing, $refused($pose), 'une ligne que le dépôt ne porte pas ne se pose pas');
		$this->assertEquals('La ligne « '.self::LINE.' » n\'est pas dans main/main/conf/crontab/prod du code en place, elle ne se pose pas. Rien n\'a été écrit.', MigrationPlayLib::play($pose, 'x', 'production')['message']);

		$this->repository['prod'] = NULL;

		$this->assertEquals($nothing, $refused($pose), 'ni quand le fichier du dépôt ne se lit pas');

		$this->repository['prod'] = self::LINE."\n";
		$this->crontab .= self::LINE."\n";

		$this->assertEquals($nothing, $refused($removal), 'une ligne que le dépôt porte encore ne se retire pas');

		// La crontab de l'installation
		$this->crontab = "MAILTO=\"\"\n0 1 * * * /usr/local/bin/sauvegarde\n*/10 * * * * php /var/www/otf/framework/lime.php -e dev mycelium/cron/crontab\n";

		$this->assertEquals($nothing, $refused($pose), 'une crontab sans ligne de Lime pour cet environnement n\'est pas celle de l\'installation');

		$this->crontab = NULL;

		$this->assertEquals($nothing, $refused($pose), 'ni un compte sans crontab');

		// Une crontab qui change entre la lecture et l'écriture, la troisième lecture étant la relecture
		$this->crontab = self::CRONTAB;
		$process = CrontabLib::$process;
		$reads = 0;

		CrontabLib::$process = function(array $arguments, ?string $input) use ($process, &$reads): ?array {

			if($arguments === ['-l'] and ++$reads === 3) {
				$this->crontab .= '0 2 * * * /usr/local/bin/autre'."\n";
			}

			return $process($arguments, $input);

		};

		$this->assertEquals($nothing, $refused($pose), 'une crontab qui a bougé n\'est pas réécrite');
		$this->assertEquals(3, $reads);

		CrontabLib::$process = $process;

		// Le verrou du compte
		$this->crontab = self::CRONTAB;
		$lock = CrontabLib::lock();

		$this->assertTrue($lock !== NULL, 'le verrou se prend');

		try {
			$this->assertEquals($nothing, $refused($pose), 'un autre jeu tient le verrou');
		} finally {
			CrontabLib::unlock($lock);
		}

		$this->assertEquals('jouee', MigrationPlayLib::play($pose, 'x', 'production')['state'], 'le verrou rendu, l\'étape se joue');

	}

	/**
	 * Une écriture refusée par `crontab -`, qui touche une autre ligne ou qui ne se relit pas met l'étape en
	 * échec, partie, sans rien défaire.
	 */
	public function testCrontabPlayFailsWhenTheWriteIsNotTheExpectedOne(): void {

		$pose = $this->getSteps('compte-lecture')[7];
		$process = CrontabLib::$process;
		$failed = function(): array {
			$played = MigrationPlayLib::play($this->getSteps('compte-lecture')[7], 'x', 'production');
			return [$played['state'], $played['launched'], $played['message'], array_slice(explode("\n", $played['output']), -2, 1)[0]];
		};

		CrontabLib::$process = fn(array $arguments, ?string $input) => ($arguments === ['-']) ? ['status' => 1, 'output' => ''] : $process($arguments, $input);

		$this->assertEquals(['echec', TRUE, 'crontab - est sorti en erreur, et cron garde alors la crontab d\'avant.', 'Les lignes actives hors du bloc sont celles d\'avant le jeu.'], $failed());

		CrontabLib::$process = fn(array $arguments, ?string $input) => $process($arguments, ($input === NULL) ? NULL : str_replace('-e dev mycelium', '-e dev autre', $input));

		$this->assertEquals(['echec', TRUE, 'Les lignes actives hors du bloc ne sont plus celles d\'avant le jeu. Rien n\'est défait, la crontab se relit à la main.', 'Les lignes actives hors du bloc ne sont plus celles d\'avant le jeu.'], $failed(), 'la sortie le dit');
		$this->assertTrue(str_contains($this->crontab, self::LINE) and str_contains($this->crontab, '-e dev autre'), 'rien n\'est défait');
		$this->assertEquals('DEJA JOUEE', MigrationPlayLib::control($pose, 'x', 'production')['verdict']);

		// Écrite, la crontab ne se relit plus, hors délai ou en erreur : l'étape sort en échec sur la relecture,
		// sans contrôle après, qui la relirait encore
		foreach(['hors délai ou hors taille' => NULL, 'en erreur' => ['status' => 1, 'output' => 'crontab: erreur de lecture']] as $case => $reread) {

			$this->crontab = self::CRONTAB;
			$sent = FALSE;
			$rereads = 0;

			CrontabLib::$process = function(array $arguments, ?string $input) use ($process, $reread, &$sent, &$rereads): ?array {

				if($arguments === ['-']) {
					$sent = TRUE;
				} else if($sent) {
					$rereads++;
					return $reread;
				}

				return $process($arguments, $input);

			};

			$this->assertEquals(['echec', TRUE, 'La crontab ne se relit pas après l\'écriture.', 'Les lignes actives hors du bloc ne sont pas comparées, la crontab n\'a pas pu être relue.'], $failed(), $case);
			$this->assertEquals(1, $rereads, $case);
			$this->assertTrue(str_contains($this->crontab, self::LINE), $case.', rien n\'est défait');

		}

	}

	/**
	 * `back=1` joue le geste inverse, sous les gardes du jeu : une ligne posée ne se retire que du code
	 * qui ne la porte plus.
	 */
	public function testCrontabBackPlaysTheInverseGesture(): void {

		$account = $this->getSteps('compte-lecture');
		$pose = $account[7];

		$this->assertEquals('retirer', MigrationPlayLib::getBack($pose)['gesture']);
		$this->assertEquals('poser', MigrationPlayLib::getBack(MigrationPlayLib::getBack($pose))['gesture']);
		$this->assertEquals(array_diff_key($pose, ['gesture' => NULL]), array_diff_key(MigrationPlayLib::getBack($pose), ['gesture' => NULL]), 'les mêmes lignes, le même serveur');

		$this->assertEquals('jouee', MigrationPlayLib::play($pose, 'x', 'production')['state']);

		$back = MigrationPlayLib::back($pose, 'x', 'production');

		$this->assertEquals([NULL, 'echec', FALSE], [$back['refusal'], $back['played']['state'], $back['played']['launched']], 'le code en place porte la ligne : elle ne se retire pas');

		$this->repository['prod'] = '';
		$before = 0;

		$back = MigrationPlayLib::back($pose, 'x', 'production', function() use (&$before): void {
			$before++;
		});

		$this->assertEquals([NULL, 'jouee', 1], [$back['refusal'], $back['played']['state'], $before], 'le code ramené ne la porte plus : elle se retire');
		$this->assertEquals(self::CRONTAB, $this->crontab, 'la crontab d\'avant la pose, à l\'octet');
		$this->assertEquals('deja-jouee', MigrationPlayLib::back($pose, 'x', 'production')['played']['state'], 'un retour déjà joué ne réécrit rien');

		$this->assertEquals('nature', MigrationPlayLib::back($account[0], 'x', 'production')['refusal']['code'], 'seule une crontab a un retour par back=1');
		$this->assertEquals('serveur', MigrationPlayLib::back($pose, 'x', 'bac à sable')['refusal']['code']);

		// La route : back=1 se tape par une personne, jamais avec alone, et refuse avant toute lecture ce qui ne se joue pas ici.
		$crontab = ['file=compte-lecture', 'corpus=1', 'step=8'];

		$refused = [
			'alone=1 ne se demande qu\'avec play=1.' => [...$crontab, 'back=1', 'alone=1'],
			'show, check, plan, play, back, declare et block ne se demandent pas ensemble.' => [...$crontab, 'back=1', 'play=1'],
			'back ne s\'écrit que back=1.' => [...$crontab, 'back=0'],
			'back joue une étape, que step= nomme.' => ['file=compte-lecture', 'corpus=1', 'back=1'],
			'L\'étape se joue sur production, pas sur ce serveur.' => [...$crontab, 'back=1'],
			'back=1 ne joue que le geste inverse d\'une étape crontab.' => ['file=jouable-en-dev', 'corpus=1', 'step=1', 'back=1'],
		];

		foreach($refused as $message => $arguments) {

			$result = $this->route($arguments);

			$this->assertEquals(MigrationPlayLib::EXIT_REFUSED, $result['code'], implode(' ', $arguments).' est refusé');
			$this->assertTrue(str_contains($result['output'], $message), 'et le dit, avec '.implode(' ', $arguments));

		}

	}

	/**
	 * `show=1` garde les lignes d'une crontab à côté des commandes qui la jouent, la contrôlent et la défont.
	 */
	public function testCrontabShowsItsLinesBesideItsCommands(): void {

		$pose = $this->getSteps('compte-lecture')[7];
		$removal = $this->getSteps('script-et-suite')[2];
		$route = 'php framework/lime.php -e prod data/migration file=compte-lecture corpus=1 step=8';

		$shown = MigrationPlayLib::show($pose, 'compte-lecture', 'production', corpus: TRUE);

		$this->assertEquals(['here' => TRUE, 'server' => 'production', 'manual' => FALSE, 'lines' => self::LINE, 'play' => $route.' play=1', 'control' => $route.' check=1', 'back' => $route.' back=1'], $shown);

		$text = MigrationPlayLib::getShownText('compte-lecture', [$pose], [8 => $shown]);

		$this->assertTrue(str_contains($text, '  [ligne posée dans la crontab]'."\n".'    '.self::LINE."\n".'  [controle]'."\n".'    '.$route.' check=1'."\n".'  [jouer]'."\n".'    '.$route.' play=1'."\n".'  [retour]'."\n".'    '.$route.' back=1'."\n"), $text);
		$this->assertTrue(str_contains(MigrationPlayLib::getShownText('script-et-suite', [$removal], [3 => MigrationPlayLib::show($removal, 'script-et-suite', 'production')]), '  [ligne retirée de la crontab]'."\n"));
		$this->assertEquals(NULL, MigrationPlayLib::show($this->getSteps('jouable-en-dev')[0], 'jouable-en-dev', 'dev')['lines'], 'une autre nature n\'a pas de lignes');

		// Le retrait porte la ligne de la production et celle du bac à sable : chacun ne montre que la sienne
		$this->assertEquals(
			['41 3 * * * php /var/www/otf/framework/lime.php -e prod exemple/cron/exportClean', '41 3 * * * php /var/www/otf/framework/lime.php -e sandbox exemple/cron/exportClean'],
			[MigrationPlayLib::show($removal, 'script-et-suite', 'production')['lines'], MigrationPlayLib::show($removal, 'script-et-suite', 'bac à sable')['lines']]
		);

	}

	/**
	 * Le lecteur admet le Lime de Mycelium, et un compte qui possède les deux clones porte les deux crontabs
	 * dans la sienne. Ce jeu ne touche qu'aux lignes du Lime de son installation : une étape qui porte une
	 * ligne de l'autre est refusée, pose, retrait et contrôle, et une crontab n'est pas reconnue par une
	 * ligne de l'autre.
	 */
	public function testCrontabOfTheOtherLimeIsNeverTouched(): void {

		$other = '* * * * * php /var/www/mycelium/framework/lime.php -e prod deploy/cron/self';
		$step = function(string $gesture, string $lines, string $servers = 'production'): array {

			$reading = MigrationFormatLib::read("# x\n\n## Étape 1 · La ligne\n\n- Nature : crontab\n- Geste : ".$gesture."\n- Serveurs : ".$servers."\n- Moment : après le code\n- Écrit : oui\n- Irréversible : non\n\n```crontab jouer\n".$lines."\n```\n");

			$this->assertEquals([], $reading['refusals'], 'le lecteur admet la ligne de Mycelium');

			return $reading['steps'][0];

		};

		$removal = $step('retirer', $other);
		$pose = $step('poser', $other."\n".self::LINE);

		$this->assertEquals([], MigrationPlayLib::getCrontabLines($removal, 'production'), 'la ligne de l\'autre Lime n\'est pas de cette installation');
		$this->assertEquals([self::LINE], MigrationPlayLib::getCrontabLines($pose, 'production'), 'seule la ligne de cette installation reste d\'un bloc mêlé');

		$refusal = 'La ligne « '.$other.' » lance un autre lime.php que /var/www/otf/framework/lime.php, celui de cette installation. Rien n\'est posé ni retiré.';
		$refused = fn(array $played) => [$played['state'], $played['launched'], $played['message']];

		// Le retrait, le retour d'une pose, qui en est un, la pose d'un bloc mêlé et le contrôle
		$this->crontab = self::CRONTAB.$other."\n";
		$this->repository['prod'] = self::LINE."\n";

		$this->assertEquals(['echec', FALSE, $refusal], $refused(MigrationPlayLib::play($removal, 'x', 'production')), 'un retrait de la ligne de l\'autre Lime est refusé, pas laissé de côté');
		$this->assertEquals(['echec', FALSE, $refusal], $refused(MigrationPlayLib::back($step('poser', $other), 'x', 'production')['played']));
		$this->assertEquals(['echec', FALSE, $refusal], $refused(MigrationPlayLib::play($pose, 'x', 'production')), 'un bloc mêlé est refusé entier');
		$this->assertEquals(['ILLISIBLE', $refusal], array_values(array_intersect_key(MigrationPlayLib::control($pose, 'x', 'production'), ['verdict' => NULL, 'message' => NULL])), 'le contrôle ne la dit pas jouée');
		$this->assertEquals([[], self::CRONTAB.$other."\n"], [$this->written, $this->crontab], 'rien n\'est écrit');

		// La commande montrée nomme la ligne refusée, au lieu d'une étape vide
		$this->assertEquals([$refusal, $refusal], [MigrationPlayLib::show($removal, 'x', 'production')['lines'], MigrationPlayLib::show($pose, 'x', NULL)['lines']]);
		$this->assertTrue(str_contains(MigrationPlayLib::getShownText('x', [$removal], [1 => MigrationPlayLib::show($removal, 'x', 'production')]), '  [étape refusée]'."\n".'    '.$refusal."\n"));

		// Quel que soit l'environnement de la ligne : une étape de production et de dev jouée en production
		$both = $step('poser', str_replace('-e prod', '-e dev', $other)."\n".self::LINE, 'production, dev');

		$this->assertEquals('echec', MigrationPlayLib::play($both, 'x', 'production')['state']);
		$this->assertEquals([], $this->written);

		// Une crontab qui ne porte que des lignes de l'autre Lime n'est pas celle de l'installation
		$this->crontab = "MAILTO=\"\"\n".$other."\n".'*/2 * * * * php /var/www/mycelium/framework/lime.php -e prod deploy/cron/mirror'."\n";
		$this->written = [];

		$played = MigrationPlayLib::play($this->getSteps('compte-lecture')[7], 'x', 'production');

		$this->assertEquals(['echec', FALSE, []], [$played['state'], $played['launched'], $this->written]);
		$this->assertEquals('La crontab de ce compte ne porte aucune ligne du Lime de cette installation pour l\'environnement prod, ce n\'est pas la sienne. Rien n\'a été écrit.', $played['message']);

		// Posé ailleurs, le même jeu ne garde que les lignes du Lime de là-bas : c'est la règle de Mycelium, qui le recopie
		CrontabLib::$lime = fn() => '/var/www/mycelium/framework/lime.php';

		$this->assertEquals([$other], MigrationPlayLib::getCrontabLines($pose, 'production'));

		CrontabLib::$lime = NULL;

		$this->assertEquals(LIME_DIRECTORY.'/framework/lime.php', CrontabLib::getLime(), 'sans test, le Lime du clone');

	}

	/**
	 * `attempt()` inscrit dans la table du serveur ce que le jeu rend joué, déjà joué ou sans objet, sous
	 * l'empreinte reçue, et rien d'autre : ni un échec, ni un refus, ni un texte sans empreinte. Entre deux
	 * constats du même texte, la première ligne reste, et celui d'un texte corrigé remplace l'ancien. `play()`
	 * seul n'écrit jamais, puisque `back()` l'appelle.
	 */
	public function testAttemptWritesWhatThePlayConstates(): void {

		$now = '2026-11-20 09:00';
		$name = '2099-01-01-zz-table-jeu';
		$blob = str_repeat('a', 40);
		$witness = $this->getSteps('jouable-en-dev')[0];

		$attempt = function(array $step, array $outputs, ?string $blob, string $server = 'dev', string $name = '2099-01-01-zz-table-jeu') use ($now): array {

			$run = function(array $command) use (&$outputs): array {
				return array_shift($outputs);
			};

			return MigrationPlayLib::attempt([$step], $step, $name, $server, $now, run: $run, blob: $blob);

		};

		$toPlay = ['code' => 0, 'output' => "A JOUER\n"];
		$done = ['code' => 0, 'output' => "DEJA JOUEE\n"];

		$this->assertEquals('echec', $attempt($witness, [$toPlay, ['code' => 1, 'output' => '']], $blob)['played']['state']);
		$this->assertEquals([], $this->getRows($name), 'un échec ne s\'inscrit pas');

		$this->assertEquals('jouee', $attempt($witness, [$toPlay, ['code' => 0, 'output' => "pose\n"], $done], NULL)['played']['state']);
		$this->assertEquals([], $this->getRows($name), 'un texte sans empreinte, celui du corpus, ne s\'inscrit pas');

		$this->assertEquals('jouee', $attempt($witness, [$toPlay, ['code' => 0, 'output' => "pose\n"], $done], $blob)['played']['state']);
		$this->assertEquals([[\migration\History::DEV, 1, \migration\History::PLAYED, $blob, NULL, NULL]], $this->getRows($name), 'jouée, sous l\'empreinte reçue');

		$this->assertEquals('deja-jouee', $attempt($witness, [$done], $blob)['played']['state']);
		$this->assertEquals([[\migration\History::DEV, 1, \migration\History::PLAYED, $blob, NULL, NULL]], $this->getRows($name), 'entre deux constats du même texte, la première ligne reste');

		$this->assertEquals('deja-jouee', $attempt($witness, [$done], str_repeat('b', 40))['played']['state']);
		$this->assertEquals([[\migration\History::DEV, 1, \migration\History::ALREADY_PLAYED, str_repeat('b', 40), NULL, NULL]], $this->getRows($name), 'le constat d\'un texte corrigé remplace celui de l\'ancien');

		$this->assertEquals('deja-jouee', $attempt($witness, [$done], $blob, name: '2099-01-01-zz-table-deja')['played']['state']);
		$this->assertEquals([[\migration\History::DEV, 1, \migration\History::ALREADY_PLAYED, $blob, NULL, NULL]], $this->getRows('2099-01-01-zz-table-deja'));

		// Une crontab sans ligne pour ce serveur est sans objet
		$pose = ['servers' => ['production', 'bac à sable']] + $this->getSteps('compte-lecture')[7];

		$this->assertEquals('sans-objet', $attempt($pose, [], $blob, 'bac à sable', '2099-01-01-zz-table-sans-objet')['played']['state']);
		$this->assertEquals([[\migration\History::SANDBOX, 8, \migration\History::SKIPPED, $blob, NULL, NULL]], $this->getRows('2099-01-01-zz-table-sans-objet'));

		// Refusée, rien n'est joué ni inscrit
		$this->assertEquals('serveur', $attempt($witness, [], $blob, 'production', '2099-01-01-zz-table-refus')['refusal']['code']);
		$this->assertEquals([], $this->getRows('2099-01-01-zz-table-refus'));

		// La démo ne garde aucune ligne
		$this->assertEquals('sans-objet', $attempt(['servers' => ['démo']] + $pose, [], $blob, 'démo', '2099-01-01-zz-table-demo')['played']['state']);
		$this->assertEquals([], $this->getRows('2099-01-01-zz-table-demo'));

		// play() seul, celui de back(), n'inscrit rien
		$this->assertEquals('jouee', MigrationPlayLib::play($this->getSteps('compte-lecture')[7], '2099-01-01-zz-table-play', 'production')['state']);
		$this->assertEquals([], $this->getRows('2099-01-01-zz-table-play'));

	}

	/**
	 * `back=1` retire la ligne de l'étape qu'il défait, et seulement quand le geste inverse est joué ou déjà joué.
	 */
	public function testBackRemovesTheRowOfTheStepItUndoes(): void {

		$name = '2099-01-01-zz-table-retour';
		$pose = $this->getSteps('compte-lecture')[7];

		$played = MigrationPlayLib::attempt([$pose], $pose, $name, 'production', '2026-11-20 09:00', blob: str_repeat('a', 40));

		$this->assertEquals('jouee', $played['played']['state']);
		$this->assertEquals(1, count($this->getRows($name)));

		$this->assertEquals('echec', MigrationPlayLib::back($pose, $name, 'production')['played']['state'], 'le code en place porte la ligne');
		$this->assertEquals(1, count($this->getRows($name)), 'un retour en échec garde la ligne');

		$this->repository['prod'] = '';

		$this->assertEquals('jouee', MigrationPlayLib::back($pose, $name, 'production')['played']['state']);
		$this->assertEquals([], $this->getRows($name), 'le geste défait, sa ligne part');

	}

	/**
	 * `attemptDeclaration()` refuse ce qui ne se déclare pas, puis rejoue le contrôle de l'étape, qui décide : DEJA
	 * JOUEE inscrit ALREADY_PLAYED, sans voie ni compte, A JOUER ou aucun verdict refuse sans rien écrire, et
	 * seule une étape sans contrôle que le jeu lance s'inscrit DECLARED. Une déclaration ne remplace rien, un
	 * constat remplace une déclaration ou le constat d'un autre texte, jamais celui du même texte.
	 */
	public function testTheControlDecidesWhatADeclarationWrites(): void {

		$name = '2099-01-01-zz-table-declaration';
		$blob = str_repeat('c', 40);
		$suite = $this->getSteps('script-et-suite');
		$witness = $this->getSteps('jouable-en-dev')[0];
		$steps = $this->getSteps('compte-lecture');
		[$mysql, $secret] = [$steps[3], $steps[4]];
		$answer = fn(string $output, int $code = 0): \Closure => fn(array $command): array => ['code' => $code, 'output' => $output];
		$noControl = function(array $command): array {
			throw new \Exception('aucun contrôle à lancer');
		};

		$this->assertEquals(['php', 'mysql', 'secret'], [$witness['nature'], $mysql['nature'], $secret['nature']]);

		$this->assertEquals('nature', MigrationPlayLib::attemptDeclaration($suite[0], $name, 'dev', $blob, 'terminal', 'operateur')['refusal']['code']);
		$this->assertEquals('serveur', MigrationPlayLib::attemptDeclaration($witness, $name, 'production', $blob, 'terminal', NULL)['refusal']['code']);
		$this->assertEquals('serveur', MigrationPlayLib::attemptDeclaration(['servers' => ['démo']] + $witness, $name, 'démo', $blob, 'terminal', NULL, $answer("A JOUER\n"))['refusal']['code'], 'la démo ne garde aucune ligne');

		// Une étape php ou secret dont le contrôle ne la dit pas jouée
		foreach([
			'a-jouer' => $answer("A JOUER\n"),
			'illisible' => $answer("rien\n"),
			'illisible ' => $answer("DEJA JOUEE\n", 255),
		] as $code => $run) {
			$this->assertEquals(trim($code), MigrationPlayLib::attemptDeclaration($witness, $name, 'dev', $blob, 'terminal', 'operateur', $run)['refusal']['code'], 'php, '.$code);
			$this->assertEquals(trim($code), MigrationPlayLib::attemptDeclaration($secret, $name, 'dev', $blob, 'terminal', 'operateur', $run)['refusal']['code'], 'secret, '.$code);
		}

		$this->assertEquals([], $this->getRows($name), 'refusée, rien ne s\'inscrit');

		// Le contrôle la dit jouée : un constat, qui ne nomme personne
		foreach([$witness, $secret] as $step) {

			$played = MigrationPlayLib::attemptDeclaration($step, $name, 'dev', $blob, 'terminal', 'operateur', $answer("DEJA JOUEE\n"));

			$this->assertEquals([NULL, ['state' => \migration\History::ALREADY_PLAYED, 'way' => NULL, 'account' => NULL, 'blob' => $blob, 'written' => TRUE, 'replaced' => NULL]], [$played['refusal'], $played['declared']], $step['nature']);

		}

		$this->assertFalse(MigrationPlayLib::attemptDeclaration($secret, $name, 'dev', $blob, 'ordre', NULL, $answer("DEJA JOUEE\n"))['declared']['written'], 'un constat ne remplace pas un constat du même texte');

		// Le contrôle de l'étape mysql est en sql, que le jeu ne lance pas : seule cette étape s'inscrit déclarée
		$declared = MigrationPlayLib::attemptDeclaration($mysql, $name, 'dev', $blob, 'terminal', 'operateur', $noControl);

		$this->assertEquals([NULL, ['state' => \migration\History::DECLARED, 'way' => 'terminal', 'account' => 'operateur', 'blob' => $blob, 'written' => TRUE, 'replaced' => NULL]], [$declared['refusal'], $declared['declared']]);
		$this->assertFalse(MigrationPlayLib::attemptDeclaration($mysql, $name, 'dev', str_repeat('d', 40), 'ordre', NULL, $noControl)['declared']['written'], 'une déclaration ne remplace pas une déclaration');

		$this->assertEquals([
			[\migration\History::DEV, 1, \migration\History::ALREADY_PLAYED, $blob, NULL, NULL],
			[\migration\History::DEV, 4, \migration\History::DECLARED, $blob, \migration\History::TERMINAL, 'operateur'],
			[\migration\History::DEV, 5, \migration\History::ALREADY_PLAYED, $blob, NULL, NULL],
		], $this->getRows($name));

		// Une ligne déclarée avant que l'étape ait un contrôle : le jeu qui la constate la remplace, sans garder
		// ni sa voie ni son compte, et une déclaration ne remplace pas ce constat
		$other = '2099-01-01-zz-table-declaration-jouee';

		\migration\HistoryLib::writeDeclaration('dev', $other, 1, $blob, 'terminal', 'operateur');

		$outputs = [['code' => 0, 'output' => "A JOUER\n"], ['code' => 0, 'output' => "pose\n"], ['code' => 0, 'output' => "DEJA JOUEE\n"]];
		$run = function(array $command) use (&$outputs): array {
			return array_shift($outputs);
		};

		MigrationPlayLib::attempt([$witness], $witness, $other, 'dev', '2026-11-20 09:00', run: $run, blob: str_repeat('e', 40));

		$this->assertEquals([[\migration\History::DEV, 1, \migration\History::PLAYED, str_repeat('e', 40), NULL, NULL]], $this->getRows($other));

		$this->assertFalse(MigrationPlayLib::attemptDeclaration($witness, $other, 'dev', str_repeat('e', 40), 'terminal', 'operateur', $answer("DEJA JOUEE\n"))['declared']['written'], 'une déclaration ne remplace pas un constat du même texte');
		$this->assertEquals([[\migration\History::DEV, 1, \migration\History::PLAYED, str_repeat('e', 40), NULL, NULL]], $this->getRows($other));

		// Le fichier corrigé, son empreinte change : le contrôle rejoué la dit encore jouée, et sa ligne prend la
		// place de celle de l'ancien texte, que Mycelium ne compte plus. Un contrôle qui la dit due n'écrit rien
		$this->assertEquals('a-jouer', MigrationPlayLib::attemptDeclaration($witness, $other, 'dev', $blob, 'ordre', NULL, $answer("A JOUER\n"), constat: TRUE)['refusal']['code']);
		$this->assertEquals([[\migration\History::DEV, 1, \migration\History::PLAYED, str_repeat('e', 40), NULL, NULL]], $this->getRows($other));

		$replaced = MigrationPlayLib::attemptDeclaration($witness, $other, 'dev', $blob, 'ordre', NULL, $answer("DEJA JOUEE\n"), constat: TRUE)['declared'];

		$this->assertEquals([TRUE, \migration\HistoryLib::CONSTAT_OVER_TEXT], [$replaced['written'], $replaced['replaced']]);
		$this->assertEquals([[\migration\History::DEV, 1, \migration\History::ALREADY_PLAYED, $blob, NULL, NULL]], $this->getRows($other));

	}

	/**
	 * Un constat demandé sans personne (`$constat`) n'écrit que ce que le contrôle prouve : une étape sans contrôle
	 * rejoué est refusée là où `declare=1` seul l'inscrirait déclarée, et le reste se juge comme une déclaration.
	 */
	public function testAConstatNeverDeclares(): void {

		$name = '2099-01-01-zz-table-constat';
		$blob = str_repeat('c', 40);
		$witness = $this->getSteps('jouable-en-dev')[0];
		$mysql = $this->getSteps('compte-lecture')[3];
		$suite = $this->getSteps('script-et-suite');
		$answer = fn(string $output): \Closure => fn(array $command): array => ['code' => 0, 'output' => $output];
		$noControl = function(array $command): array {
			throw new \Exception('aucun contrôle à lancer');
		};

		$refused = MigrationPlayLib::attemptDeclaration($mysql, $name, 'dev', $blob, 'ordre', NULL, $noControl, constat: TRUE);

		$this->assertEquals([MigrationPlayLib::REFUSAL_UNCONTROLLED, NULL], [$refused['refusal']['code'], $refused['declared']], 'le contrôle sql ne se rejoue pas seul');
		$this->assertEquals('a-jouer', MigrationPlayLib::attemptDeclaration($witness, $name, 'dev', $blob, 'ordre', NULL, $answer("A JOUER\n"), constat: TRUE)['refusal']['code']);
		$this->assertEquals('nature', MigrationPlayLib::attemptDeclaration($suite[0], $name, 'dev', $blob, 'ordre', NULL, constat: TRUE)['refusal']['code']);
		$this->assertEquals([], $this->getRows($name), 'refusé, rien ne s\'inscrit');

		$played = MigrationPlayLib::attemptDeclaration($witness, $name, 'dev', $blob, 'ordre', NULL, $answer("DEJA JOUEE\n"), constat: TRUE);

		$this->assertEquals(\migration\History::ALREADY_PLAYED, $played['declared']['state']);
		$this->assertEquals([[\migration\History::DEV, 1, \migration\History::ALREADY_PLAYED, $blob, NULL, NULL]], $this->getRows($name));

	}

	/**
	 * Le 08/12, `declare=1` a inscrit DECLARED une étape root dont le contrôle bash disait encore le dossier là. Un
	 * contrôle bash ou sql que le bloc relit ne se déclare plus sur parole : sous le compte de l'étape, s'il est celui
	 * de ce processus et sans valeur à demander, `declare=1` le relit comme un contrôle php ; sinon il refuse `compte`
	 * sans rien lancer, sauf derrière le bloc qui vient de le relire (`relu=1`).
	 */
	public function testABashOrSqlControlIsReadUnderItsAccountOrRefused(): void {

		$name = '2099-01-01-zz-table-declaration-compte';
		$blob = str_repeat('c', 40);
		$steps = $this->getSteps('migrate-et-remplace');
		$root = ['servers' => ['dev']] + $steps[2];
		$sql = ['servers' => ['dev']] + $steps[4];
		$own = ['account' => posix_getpwuid(posix_geteuid())['name']] + $root;
		$control = array_find($root['blocks'], fn(array $block) => $block['role'] === 'controle');
		$noControl = function(array $command): array {
			throw new \Exception('aucun contrôle php à lancer');
		};
		$noBlock = function(string $code, ?int $timeout): array {
			throw new \Exception('aucun contrôle bash à lancer');
		};
		$launched = [];
		$answer = function(string $output, int $code = 0) use (&$launched): \Closure {
			return function(string $script, ?int $timeout) use ($output, $code, &$launched): array {
				$launched[] = [$script, $timeout];
				return ['code' => $code, 'output' => $output];
			};
		};

		$this->assertEquals(['système', 'bash', 'root', TRUE], [$root['nature'], $control['language'], $root['account'], $root['controlled']]);
		$this->assertEquals(['mysql', 'root'], [$sql['nature'], $sql['account']]);

		// Sous le compte de ce processus, le contrôle se relit comme le bloc le relit, sous la borne de `control()`
		foreach([
			'a-jouer' => $answer("A JOUER\n"),
			'illisible' => $answer("rien\n"),
			'illisible ' => $answer("DEJA JOUEE\n", 1),
			'illisible  ' => $answer("DEJA\n", MigrationPlayLib::CODE_TIMEOUT),
		] as $code => $runBlock) {
			$this->assertEquals(trim($code), MigrationPlayLib::attemptDeclaration($own, $name, 'dev', $blob, 'terminal', 'operateur', $noControl, runBlock: $runBlock)['refusal']['code'], 'bash, '.$code);
		}

		$this->assertEquals([$control['code'], MigrationPlayLib::CONTROL_TIMEOUT], $launched[0], 'le code du bloc controle, tel qu\'il est écrit');
		$this->assertEquals([], $this->getRows($name), 'refusée, rien ne s\'inscrit');

		$played = MigrationPlayLib::attemptDeclaration($own, $name, 'dev', $blob, 'terminal', 'operateur', $noControl, attended: TRUE, runBlock: $answer("DEJA JOUEE\n"));

		$this->assertEquals([NULL, \migration\History::ALREADY_PLAYED, NULL], [$played['refusal'], $played['declared']['state'], $played['declared']['way']]);
		$this->assertEquals(MigrationPlayLib::CONTROL_TIMEOUT_TERMINAL, end($launched)[1], 'quelqu\'un attend');

		// Sous un autre compte, par mysql ou avec une valeur à demander : rien ne se lance, constat compris
		$valued = $own;
		$valued['values'] = ['dossier' => ['origin' => 'saisie', 'detail' => 'le dossier']];
		$valued['blocks'] = array_map(fn(array $block) => ($block['role'] === 'controle') ? ['code' => str_replace('/var/log/otf-exemple', '{dossier}', $block['code'])] + $block : $block, $valued['blocks']);

		foreach([
			'root' => [$root, FALSE],
			'root en constat' => [$root, TRUE],
			'sql' => [$sql, FALSE],
			'sql en constat' => [$sql, TRUE],
			'sql sous ce compte' => [['account' => $own['account']] + $sql, FALSE],
			'une valeur' => [$valued, FALSE],
		] as $case => [$step, $constat]) {

			$refused = MigrationPlayLib::attemptDeclaration($step, $name.'-refus', 'dev', $blob, $constat ? 'ordre' : 'terminal', NULL, $noControl, constat: $constat, runBlock: $noBlock);

			$this->assertEquals([MigrationPlayLib::REFUSAL_ACCOUNT, NULL], [$refused['refusal']['code'], $refused['declared']], $case);

		}

		$this->assertEquals([], $this->getRows($name.'-refus'), 'refusée, rien ne s\'inscrit');

		// Le bloc vient de relire le contrôle : la déclaration s'inscrit, et un contrôle que ce processus lit se relit encore
		$reread = MigrationPlayLib::attemptDeclaration($root, $name.'-relu', 'dev', $blob, 'terminal', NULL, $noControl, runBlock: $noBlock, reread: TRUE);

		$this->assertEquals([NULL, \migration\History::DECLARED], [$reread['refusal'], $reread['declared']['state']]);
		$this->assertEquals('a-jouer', MigrationPlayLib::attemptDeclaration($own, $name.'-relu-lu', 'dev', $blob, 'terminal', NULL, $noControl, runBlock: $answer("A JOUER\n"), reread: TRUE)['refusal']['code']);
		$this->assertEquals([[\migration\History::DEV, 3, \migration\History::DECLARED, $blob, \migration\History::TERMINAL, NULL]], $this->getRows($name.'-relu'));
		$this->assertEquals([], $this->getRows($name.'-relu-lu'));

	}

	/**
	 * Le contrôle relu qui répond A JOUER dément la déclaration que le serveur porte de l'étape : la ligne passe à
	 * DENIED avec sa voie, son compte et sa date, et l'étape redevient due. Une déclaration ou un constat qui suivent la
	 * remplacent. `deny=1`, la parole du bloc qui a relu un contrôle root, ne peut que démentir une déclaration.
	 */
	public function testAControlThatSaysToPlayDeniesTheDeclaration(): void {

		$name = '2099-01-01-zz-table-dementi';
		$blob = str_repeat('c', 40);
		$witness = $this->getSteps('jouable-en-dev')[0];
		$steps = $this->getSteps('migrate-et-remplace');
		$root = ['servers' => ['dev']] + $steps[2];
		$own = ['account' => posix_getpwuid(posix_geteuid())['name'], 'number' => 2] + $root;
		$suite = $this->getSteps('script-et-suite');
		$answer = fn(string $output): \Closure => fn(array $command): array => ['code' => 0, 'output' => $output];
		$answerBlock = fn(string $output): \Closure => fn(string $script, ?int $timeout): array => ['code' => 0, 'output' => $output];
		$noControl = function(array $command): array {
			throw new \Exception('aucun contrôle php à lancer');
		};
		$noBlock = function(string $code, ?int $timeout): array {
			throw new \Exception('aucun contrôle bash à lancer');
		};
		$createdAt = fn(int $step): string => \migration\History::model()->select(['createdAt'])->whereServer(\migration\History::DEV)->whereName($name)->whereStep($step)->get()['createdAt'];

		$this->assertEquals([1, 2, 3], [$witness['number'], $own['number'], $root['number']]);

		// Trois déclarations d'avant, sous trois voies : la ligne garde la sienne
		\migration\HistoryLib::writeDeclaration('dev', $name, 1, $blob, 'terminal', 'collegue');
		\migration\HistoryLib::writeDeclaration('dev', $name, 2, $blob, 'ordre', NULL);
		\migration\HistoryLib::writeDeclaration('dev', $name, 3, $blob, 'terminal', 'root');
		// Une date d'avant, posée hors du Lib, qui n'écrit que l'heure de l'écriture : le démenti doit la garder
		\migration\History::model()->whereServer(\migration\History::DEV)->whereName($name)->update(['createdAt' => '2026-12-08 12:36:58']);

		// Un contrôle php, puis un contrôle bash relu sous le compte de ce processus, puis le constat sans personne
		$php = MigrationPlayLib::attemptDeclaration($witness, $name, 'dev', $blob, 'terminal', 'operateur', $answer("A JOUER\n"));
		$bash = MigrationPlayLib::attemptDeclaration($own, $name, 'dev', $blob, 'ordre', NULL, $noControl, constat: TRUE, runBlock: $answerBlock("A JOUER\n"));

		$this->assertEquals(['a-jouer', NULL], [$php['refusal']['code'], $php['declared']]);
		$this->assertTrue(str_ends_with($php['refusal']['message'], ' '.MigrationPlayLib::DENIAL_SAID), $php['refusal']['message']);
		$this->assertEquals('a-jouer', $bash['refusal']['code']);
		$this->assertTrue(str_ends_with($bash['refusal']['message'], ' '.MigrationPlayLib::DENIAL_SAID), 'le constat dément aussi');

		$this->assertEquals([
			[\migration\History::DEV, 1, \migration\History::DENIED, $blob, \migration\History::TERMINAL, 'collegue'],
			[\migration\History::DEV, 2, \migration\History::DENIED, $blob, \migration\History::ORDER, NULL],
			[\migration\History::DEV, 3, \migration\History::DECLARED, $blob, \migration\History::TERMINAL, 'root'],
		], $this->getRows($name), 'la voie et le compte d\'origine');
		$this->assertEquals(['2026-12-08 12:36:58', '2026-12-08 12:36:58'], [$createdAt(1), $createdAt(2)], 'la date d\'origine');

		// Démentie une fois, la ligne ne se redément pas, et l'étape reste due
		$again = MigrationPlayLib::attemptDeclaration($witness, $name, 'dev', $blob, 'terminal', 'operateur', $answer("A JOUER\n"));

		$this->assertFalse(str_contains($again['refusal']['message'], MigrationPlayLib::DENIAL_SAID));
		$this->assertFalse(array_key_exists(\migration\History::DENIED, array_flip(\migration\HistoryLib::STATES_PLAYED)), 'une déclaration démentie ne vaut pas jouée');

		// Le contrôle root, que seul le bloc relit : `deny=1` dément sans rien relire
		$this->assertEquals(['refusal' => NULL, 'denied' => TRUE], MigrationPlayLib::attemptDenial($root, $name, 'dev'));
		$this->assertEquals(\migration\History::DENIED, $this->getRows($name)[2][2]);
		$this->assertEquals(['refusal' => NULL, 'denied' => FALSE], MigrationPlayLib::attemptDenial($root, $name, 'dev'), 'rien à démentir');
		$this->assertEquals('nature', MigrationPlayLib::attemptDenial($suite[0], $name, 'dev')['refusal']['code']);
		$this->assertEquals('serveur', MigrationPlayLib::attemptDenial($witness, $name, 'production')['refusal']['code']);

		// Une étape dont le bloc ne relit aucun contrôle ne se dément pas : rien ne la dirait à jouer, et son bloc la
		// rejouerait sans rien relire. Un contrôle php se dément par `declare=1`
		$uncontrolled = $this->getSteps('compte-lecture')[3];

		\migration\HistoryLib::writeDeclaration('dev', $name, $uncontrolled['number'], $blob, 'terminal', 'collegue');

		$refused = MigrationPlayLib::attemptDenial($uncontrolled, $name, 'dev');

		$this->assertEquals([MigrationPlayLib::REFUSAL_UNCONTROLLED, FALSE], [$refused['refusal']['code'], $refused['denied']], 'sans contrôle relu par le bloc');
		$this->assertEquals(MigrationPlayLib::REFUSAL_UNCONTROLLED, MigrationPlayLib::attemptDenial($witness, $name, 'dev')['refusal']['code'], 'un contrôle php');
		$this->assertEquals(\migration\History::DECLARED, array_column($this->getRows($name), 2, 1)[$uncontrolled['number']], 'la déclaration reste');

		// Une déclaration qui suit remplace la ligne démentie, sous sa voie, son compte et son heure
		$declared = MigrationPlayLib::attemptDeclaration($root, $name, 'dev', str_repeat('d', 40), 'terminal', 'operateur', $noControl, runBlock: $noBlock, reread: TRUE);

		$this->assertEquals([NULL, \migration\History::DECLARED, TRUE], [$declared['refusal'], $declared['declared']['state'], $declared['declared']['written']]);
		$this->assertEquals([\migration\History::DEV, 3, \migration\History::DECLARED, str_repeat('d', 40), \migration\History::TERMINAL, 'operateur'], $this->getRows($name)[2]);
		$this->assertTrue($createdAt(3) !== '2026-12-08 12:36:58', 'l\'heure de la déclaration neuve');

		// Un constat qui suit la remplace comme une déclaration
		$played = MigrationPlayLib::attemptDeclaration($witness, $name, 'dev', $blob, 'terminal', 'operateur', $answer("DEJA JOUEE\n"));

		$this->assertEquals([\migration\History::ALREADY_PLAYED, TRUE, \migration\HistoryLib::CONSTAT_OVER_DECLARATION], [$played['declared']['state'], $played['declared']['written'], $played['declared']['replaced']]);
		$this->assertEquals([\migration\History::DEV, 1, \migration\History::ALREADY_PLAYED, $blob, NULL, NULL], $this->getRows($name)[0]);

		// `deny=1` ne touche jamais un constat
		\migration\HistoryLib::writeConstat('dev', $name, 3, \migration\History::ALREADY_PLAYED, $blob);

		$this->assertEquals(['refusal' => NULL, 'denied' => FALSE], MigrationPlayLib::attemptDenial($root, $name, 'dev'));
		$this->assertEquals(\migration\History::ALREADY_PLAYED, array_column($this->getRows($name), 2, 1)[3]);

	}

	/**
	 * La route jusqu'à la ligne : `declare=1` refuse `compte` l'étape root dont seul le bloc relit le contrôle bash,
	 * et `declare=1 relu=1`, la commande qui finit ce bloc, l'inscrit DECLARED. La route ne lit que `migration/` : le
	 * fichier y est posé le temps du cas, et la ligne, que son processus écrit hors de la transaction du test, se
	 * retire par un autre processus.
	 */
	public function testTheRouteDeclaresWhatTheBlockReread(): void {

		$name = '2099-01-01-zz-route-relu';
		$path = MigrationPlayLib::DIRECTORY.'/'.$name.'.md';
		$content = str_replace("- Serveurs : production\n- Compte : root", "- Serveurs : dev\n- Compte : root", file_get_contents(self::CORPUS.'/migrate-et-remplace.md'));
		$state = fn(): string => MigrationPlayLib::run(['-e', LIME_ENV, '-r', '$e = \\migration\\History::model()->select([\'state\'])->whereServer(\\migration\\History::DEV)->whereName(\''.$name.'\')->whereStep(3)->get(); echo $e->empty() ? \'aucune\' : $e[\'state\'];'])['output'];
		$clean = fn() => MigrationPlayLib::run(['-e', LIME_ENV, '-r', '\\migration\\HistoryLib::deleteStep(\'dev\', \''.$name.'\', 3);']);

		$this->assertTrue(str_contains($content, "- Serveurs : dev\n- Compte : root"), 'l\'étape 3 se joue en dev sous root');

		file_put_contents($path, $content);

		try {

			$clean();

			$refused = $this->route(['file='.$name, 'step=3', 'declare=1', 'way=terminal', 'format=json']);

			$this->assertEquals([MigrationPlayLib::EXIT_REFUSED, MigrationPlayLib::REFUSAL_ACCOUNT], [$refused['code'], json_decode($refused['output'], TRUE)['refusal']['code'] ?? NULL], $refused['output']);
			$this->assertEquals('aucune', $state(), 'refusée, rien ne s\'inscrit');

			$declared = $this->route(['file='.$name, 'step=3', 'declare=1', 'way=terminal', 'relu=1', 'format=json']);
			$answer = json_decode($declared['output'], TRUE);

			$this->assertEquals([0, \migration\History::DECLARED, TRUE], [$declared['code'], $answer['state'] ?? NULL, $answer['written'] ?? NULL], $declared['output']);
			$this->assertEquals(\migration\History::DECLARED, $state(), 'la ligne écrite');

			// La commande du bloc qui a relu A JOUER
			$denied = $this->route(['file='.$name, 'step=3', 'declare=1', 'deny=1', 'way=terminal', 'format=json']);

			$this->assertEquals([0, TRUE], [$denied['code'], json_decode($denied['output'], TRUE)['denied'] ?? NULL], $denied['output']);
			$this->assertEquals(\migration\History::DENIED, $state(), 'la ligne démentie');

		} finally {
			$clean();
			unlink($path);
		}

		$this->assertEquals('aucune', $state(), 'la ligne retirée');

	}

	/**
	 * La route : `declare=1` refuse avant toute écriture ce qui ne vient pas du fichier de `migration/` ou ce qui
	 * ne se déclare pas, et `way` et `account` ne valent qu'avec lui.
	 */
	public function testRouteRefusesADeclarationItCannotTrust(): void {

		$file = basename(glob(LIME_DIRECTORY.'/migration/2026-11-2*.md')[0], '.md');

		$refused = [
			'declare=1 ne se demande ni avec stdin ni avec corpus.' => [['file=jouable-en-dev', 'corpus=1', 'step=1', 'declare=1', 'way=terminal'], NULL],
			'declare=1 ne se demande ni avec stdin ni avec corpus. ' => [['file='.$file, 'stdin=1', 'step=1', 'declare=1', 'way=terminal'], "# Titre\n"],
			'way et account ne se demandent qu\'avec declare=1.' => [['file='.$file, 'step=1', 'play=1', 'way=terminal'], NULL],
			'declare ne s\'écrit que declare=1.' => [['file='.$file, 'step=1', 'declare=0'], NULL],
			'show, check, plan, play, back, declare et block ne se demandent pas ensemble.' => [['file='.$file, 'step=1', 'declare=1', 'play=1'], NULL],
			'constat=1 ne se demande qu\'avec declare=1.' => [['file='.$file, 'step=1', 'check=1', 'constat=1'], NULL],
			'constat ne s\'écrit que constat=1.' => [['file='.$file, 'step=1', 'declare=1', 'way=ordre', 'constat=0'], NULL],
			'attended=1 ne se demande qu\'avec declare=1, sans constat=1.' => [['file='.$file, 'step=1', 'check=1', 'attended=1'], NULL],
			'attended=1 ne se demande qu\'avec declare=1, sans constat=1. ' => [['file='.$file, 'step=1', 'declare=1', 'way=ordre', 'constat=1', 'attended=1'], NULL],
			'attended ne s\'écrit que attended=1.' => [['file='.$file, 'step=1', 'declare=1', 'way=ordre', 'attended=0'], NULL],
			'relu=1 ne se demande qu\'avec declare=1, sans constat=1.' => [['file='.$file, 'step=1', 'play=1', 'relu=1'], NULL],
			'relu=1 ne se demande qu\'avec declare=1, sans constat=1. ' => [['file='.$file, 'step=1', 'declare=1', 'way=ordre', 'constat=1', 'relu=1'], NULL],
			'relu ne s\'écrit que relu=1.' => [['file='.$file, 'step=1', 'declare=1', 'way=terminal', 'relu=0'], NULL],
			'deny ne s\'écrit que deny=1.' => [['file='.$file, 'step=1', 'declare=1', 'way=terminal', 'deny=0'], NULL],
			'deny=1 ne se demande qu\'avec declare=1 way=terminal, sans relu=1 ni constat=1.' => [['file='.$file, 'step=1', 'check=1', 'deny=1'], NULL],
			'deny=1 ne se demande qu\'avec declare=1 way=terminal, sans relu=1 ni constat=1. ' => [['file='.$file, 'step=1', 'declare=1', 'way=terminal', 'relu=1', 'deny=1'], NULL],
			'deny=1 ne se demande qu\'avec declare=1 way=terminal, sans relu=1 ni constat=1.  ' => [['file='.$file, 'step=1', 'declare=1', 'way=ordre', 'constat=1', 'deny=1'], NULL],
			'deny=1 ne se demande qu\'avec declare=1 way=terminal, sans relu=1 ni constat=1.   ' => [['file='.$file, 'step=1', 'declare=1', 'way=ordre', 'deny=1'], NULL],
		];

		foreach($refused as $message => [$arguments, $input]) {

			$result = $this->route($arguments, $input);

			$this->assertEquals(MigrationPlayLib::EXIT_REFUSED, $result['code'], implode(' ', $arguments).' est refusé');
			$this->assertTrue(str_contains($result['output'], trim($message)), implode(' ', $arguments).' : '.$result['output']);

		}

	}

	/**
	 * Les lignes de la table pour ce nom, tous serveurs, sous les colonnes qui se comparent.
	 *
	 * @return list<array{0: string, 1: int, 2: string, 3: ?string, 4: ?string, 5: ?string}>
	 */
	private function getRows(string $name): array {

		$rows = [];

		foreach(\migration\History::model()
			->select(['server', 'step', 'state', 'blob', 'way', 'account'])
			->whereName($name)
			->sort(['server' => SORT_ASC, 'step' => SORT_ASC])
			->getCollection() as $eHistory) {
			$rows[] = [$eHistory['server'], $eHistory['step'], $eHistory['state'], $eHistory['blob'], $eHistory['way'], $eHistory['account']];
		}

		return $rows;

	}

	/**
	 * L'heure de début du déroulé n'a qu'une source, `start=`, et ne vaut que sous sa forme : sans elle,
	 * l'étape attend quelqu'un, avec elle, une étape `alone` se joue seule. Une route à action et un argument
	 * entre guillemets arrivent à Lime chacun en un seul élément, sans shell.
	 */
	public function testPlaysTheRunStartAndQuotedArgumentsAsValues(): void {

		$now = '2026-11-20 09:00';
		$start = '2026-11-20 08:55';
		[$relecture, $reading, $both] = $this->getSteps('route-action-et-guillemets');
		$code = fn(?array $refusal) => $refusal['code'] ?? NULL;

		$this->assertEquals('valeur-manquante', $code(MigrationPlayLib::getRefusal($relecture, 'production', $now)), 'sans start=, l\'heure du déroulé manque');
		$this->assertEquals(NULL, MigrationPlayLib::getRefusal($relecture, 'production', $now, start: $start));
		$this->assertEquals('valeur-forme', $code(MigrationPlayLib::getRefusal($relecture, 'production', $now, ['debut' => '2026-11-20'], start: $start)), 'value[debut]= ne remplace pas start=');
		$this->assertEquals('valeur-manquante', $code(MigrationPlayLib::getRefusal($relecture, 'production', $now, ['debut' => '2026-11-20'])), 'ni ne le remplace quand il manque');

		foreach(['2026-11-20', '2026-02-30 10:00', '2026-11-20 24:00', '2026-11-20 08:55:00', '2026-11-20 08:55"; touch /tmp/x; "', '$(date)', '2026-11-20 08:55'."\n", ''] as $value) {
			$this->assertEquals('valeur-forme', $code(MigrationPlayLib::getRefusal($relecture, 'production', $now, start: $value)), json_encode($value).' n\'est pas une heure AAAA-MM-JJ HH:MM');
		}

		$this->assertEquals('valeur-manquante', $code(MigrationPlayLib::getRefusal($both, 'production', $now, start: $start)), 'start= ne fournit pas une valeur saisie');
		$this->assertEquals(NULL, MigrationPlayLib::getRefusal($both, 'production', $now, ['appels' => '12'], start: $start));
		$this->assertEquals('valeur-manquante', $code(MigrationPlayLib::getRefusal($both, 'production', $now, ['appels' => '12'])));

		// La ligne attendue d'une route à action se confronte au script de la route sans elle. La copie publique du
		// dépôt ne publie aucun script de `page/configure/` : la ligne ne s'y confronte alors à rien, et passe.
		$expected = fn(string $line) => MigrationPlayLib::getExpectedUnprintable(MigrationFormatLib::read("# x\n\n## Étape 1 · Les comptes\n\n- Nature : configure\n- Route : amap/configure/betaOpening:test\n- Serveurs : dev\n- Moment : après le code\n- Outil permanent : oui\n- Écrit : non\n- Attendu : `".$line."`\n")['steps']);

		$script = \Package::getFileFromUri('amap/configure/betaOpening', 'page');

		if($script !== NULL and is_file($script)) {
			$this->assertEquals([[1], []], [$expected('aucune ligne de ce script'), $expected('12 compte(s) actif(s) sur 30')]);
		} else {
			$this->assertEquals([[], []], [$expected('aucune ligne de ce script'), $expected('12 compte(s) actif(s) sur 30')], 'sans le script de la route, la ligne attendue ne se confronte à rien');
		}

		// Le plan
		$line = fn(array $step, ?string $start) => array_intersect_key(MigrationPlayLib::getPlan([$step], 'production', $now, start: $start)[0], ['class' => NULL, 'code' => NULL, 'message' => NULL]);

		$this->assertEquals(['class' => MigrationPlayLib::PLAN_STOP, 'code' => 'valeur', 'message' => 'L\'étape attend qu\'une personne fournisse start=.'], $line($relecture, NULL));
		$this->assertEquals(['class' => MigrationPlayLib::PLAN_ALONE, 'code' => NULL, 'message' => NULL], $line($relecture, $start), 'avec start=, l\'étape alone se joue seule');
		$this->assertEquals(['class' => MigrationPlayLib::PLAN_ALONE, 'code' => NULL, 'message' => NULL], $line($reading, $start), 'une lecture qui n\'attend que l\'heure du déroulé aussi');
		$this->assertEquals('L\'étape attend qu\'une personne fournisse value[appels], start=.', $line($both, NULL)['message']);
		$this->assertEquals('L\'étape attend qu\'une personne fournisse value[appels].', $line($both, $start)['message']);
		$this->assertTrue($relecture['alone'] and $both['alone'] === FALSE, 'le lecteur dit alone une étape dont personne ne fournit les valeurs');

		// La commande montrée
		$shown = fn(array $step, ?string $start, array $values = []) => MigrationPlayLib::show($step, 'route-action-et-guillemets', 'production', $values, TRUE, start: $start)['play'];

		$this->assertEquals('php framework/lime.php -e prod data/migration file=route-action-et-guillemets corpus=1 step=1 play=1 start="<AAAA-MM-JJ HH:MM>"', $shown($relecture, NULL));
		$this->assertEquals('php framework/lime.php -e prod data/migration file=route-action-et-guillemets corpus=1 step=1 play=1 start="'.$start.'"', $shown($relecture, $start));
		$this->assertEquals('php framework/lime.php -e prod data/migration file=route-action-et-guillemets corpus=1 step=1 play=1 start="<AAAA-MM-JJ HH:MM>"', $shown($relecture, '2026-11-20 08:55"; id; "'), 'une heure mal formée ne se recopie pas');
		$this->assertEquals('php framework/lime.php -e prod data/migration file=route-action-et-guillemets corpus=1 step=3 play=1 value[appels]=12 start="'.$start.'"', $shown($both, $start, ['appels' => '12']));

		// Le jeu : la route avec son action et chaque argument en un seul élément, l'heure posée à la place de {debut}
		$commands = [];
		$outputs = ["A JOUER\n", "relu\n", "DEJA JOUEE\n"];
		$run = function(array $command) use (&$commands, &$outputs): array {
			$commands[] = $command;
			return ['code' => 0, 'output' => array_shift($outputs)];
		};

		$attempt = MigrationPlayLib::attempt([$relecture], $relecture, 'route-action-et-guillemets', 'production', $now, alone: TRUE, run: $run, start: $start);

		$this->assertEquals([NULL, MigrationPlayLib::STATE_PLAYED], [$attempt['refusal'], $attempt['played']['state'] ?? NULL]);
		$this->assertEquals(['-e', 'prod', 'exemple/configure/relecture:test', 'write=1', 'before='.$start, 'label=deux mots, sans guillemet', 'vide='], $commands[1]);

		$this->assertEquals('seule', MigrationPlayLib::attempt([$relecture], $relecture, 'route-action-et-guillemets', 'production', $now, alone: TRUE, run: $run)['refusal']['code'], 'sans start=, alone=1 ne la joue pas');

		// Sous Lime, une valeur qu'un shell relirait reste la valeur reçue : aucun shell n'est entre les deux
		$witness = sys_get_temp_dir().'/otf-migration-format-hostile-'.getmypid();

		foreach(['a"; touch '.$witness.'; "', '$(touch '.$witness.')', '`touch '.$witness.'`', 'a; touch '.$witness, '2026-11-20 08:55'] as $value) {

			$result = MigrationPlayLib::run(['-e', LIME_ENV, '-r', 'echo json_encode(GET(\'x\')), "\n";', 'x='.$value]);

			$this->assertEquals([0, json_encode($value)], [$result['code'], array_slice(explode("\n", rtrim($result['output'])), -1)[0]], json_encode($value).' arrive tel quel');
			$this->assertFalse(is_file($witness), json_encode($value).' ne lance rien');

		}

		// La route
		$this->assertTrue(str_contains($this->route(['file=route-action-et-guillemets', 'corpus=1', 'step=1', 'show=1', 'start='.$start])['output'], ' step=1 play=1 start="'.$start.'"'."\n"));
		$played = $this->route(['file=route-action-et-guillemets', 'corpus=1', 'step=2', 'play=1', 'start='.$start]);

		$this->assertEquals([0, TRUE], [$played['code'], in_array((string)strlen($start), explode("\n", $played['output']), TRUE)], 'la route joue l\'étape avec l\'heure que start= porte');
		$this->assertTrue(str_starts_with($this->route(['file=route-action-et-guillemets', 'corpus=1', 'step=2', 'play=1'])['output'], 'REFUS valeur-manquante. '), 'et la refuse sans elle');

		$classes = fn(array $arguments) => array_map(fn(array $line) => [$line['class'], $line['code']], json_decode($this->route(['file=route-action-et-guillemets', 'corpus=1', 'plan=1', ...$arguments, 'format=json'])['output'], TRUE)['steps'])[1];

		$this->assertEquals([[MigrationPlayLib::PLAN_ALONE, NULL], [MigrationPlayLib::PLAN_STOP, 'valeur']], [$classes(['start='.$start]), $classes([])], 'le plan de la route lit start= : la lecture se joue seule avec, s\'arrête sans');

		$refused = [
			'commande' => [['file=route-action-et-guillemets', 'corpus=1', 'start='.$start], ['file=route-action-et-guillemets', 'corpus=1', 'check=1', 'start='.$start]],
			'valeur-forme' => [['file=route-action-et-guillemets', 'corpus=1', 'plan=1', 'start=demain'], ['file=route-action-et-guillemets', 'corpus=1', 'plan=1', 'start=2026-11-20 08:55"; touch '.$witness.'; "']],
		];

		foreach($refused as $refusal => $commands) {

			foreach($commands as $arguments) {

				$result = $this->route($arguments);

				$this->assertEquals(MigrationPlayLib::EXIT_REFUSED, $result['code'], json_encode($arguments).' est refusé');
				$this->assertTrue(str_starts_with($result['output'], 'REFUS '.$refusal.'. '), json_encode($arguments).' dit son refus, '.$refusal);

			}

		}

		$this->assertFalse(is_file($witness));

	}

	/**
	 * Une valeur fournie peut porter une espace entre deux mots, comme l'heure que `before=` attend à l'étape 3
	 * de `migration/2026-12-10-justificatifs-relecture-releve-versements.md`. Elle reste un seul argument de la
	 * route, sous `play=1` comme dans le bloc, que le bloc tourne entier ici avec un Lime qui imprime ce qu'il
	 * reçoit. Une valeur qu'un bloc emploie, php compris, reste sans espace : il la reçoit dans un texte dont il
	 * décide seul du sens, une requête ou une commande.
	 */
	public function testAValueWithASpaceStaysOneArgument(): void {

		$now = '2026-11-20 09:00';
		$start = '2026-11-20 08:55';
		$spaced = '2026-12-10 08:00';
		$both = $this->getSteps('route-action-et-guillemets')[2];
		$code = fn(?array $refusal) => $refusal['code'] ?? NULL;

		$this->assertTrue(MigrationPlayLib::isSpaced($both, 'appels'), 'une valeur des seuls arguments');
		$this->assertEquals(NULL, MigrationPlayLib::getRefusal($both, 'production', $now, ['appels' => $spaced], start: $start));

		foreach([' '.$spaced, $spaced.' ', '2026-12-10  08:00', '2026-12-10'."\t".'08:00', '2026-12-10 "08:00"', '2026-12-10 $(id)', '2026-12-10 08:00; id'] as $value) {
			$this->assertEquals('valeur-forme', $code(MigrationPlayLib::getRefusal($both, 'production', $now, ['appels' => $value], start: $start)), json_encode($value).' est refusée');
		}

		// Employée par un bloc, quel que soit son langage, la même valeur reste un mot : entre apostrophes, une chaine
		// php peut être une requête, où `1 OR 1=1` ajouterait une condition
		foreach([
			'bash' => ['bash', 'jouer', 'echo {appels}'],
			'sql' => ['sql', 'jouer', 'SELECT 1 FROM user WHERE id = {appels}'],
			'php' => ['php', 'jouer', 'echo \'SELECT 1 FROM user WHERE id = {appels}\';'],
			'php controle' => ['php', 'controle', 'echo strlen(\'{appels}\');'],
		] as $case => [$language, $role, $block]) {

			$used = $both;
			$used['blocks'][] = ['language' => $language, 'role' => $role, 'line' => 1, 'code' => $block];

			$this->assertFalse(MigrationPlayLib::isSpaced($used, 'appels'), $case);
			$this->assertEquals('valeur-forme', $code(MigrationPlayLib::getRefusal($used, 'production', $now, ['appels' => '1 OR 1=1'], start: $start)), $case);
			$this->assertEquals(NULL, MigrationPlayLib::getRefusal($used, 'production', $now, ['appels' => '12'], start: $start), $case.', sans espace');

		}

		$this->assertFalse(MigrationPlayLib::isValue($spaced), 'sans le dire, une valeur reste sans espace');
		$this->assertTrue(MigrationPlayLib::isValue($spaced, TRUE));

		// Montrée, elle se tape entre guillemets
		$this->assertEquals('php framework/lime.php -e prod data/migration file=route-action-et-guillemets corpus=1 step=3 play=1 value[appels]="'.$spaced.'" start="'.$start.'"', MigrationPlayLib::show($both, 'route-action-et-guillemets', 'production', ['appels' => $spaced], TRUE, start: $start)['play']);
		$this->assertTrue(str_contains($this->route(['file=route-action-et-guillemets', 'corpus=1', 'step=3', 'show=1', 'value[appels]='.$spaced, 'start='.$start])['output'], ' value[appels]="'.$spaced.'" '), 'par la route');

		// Jouée, un seul élément de la commande
		$commands = [];
		$outputs = ["A JOUER\n", "relu\n", "DEJA JOUEE\n"];
		$run = function(array $command) use (&$commands, &$outputs): array {
			$commands[] = $command;
			return ['code' => 0, 'output' => array_shift($outputs)];
		};

		$attempt = MigrationPlayLib::attempt([$both], $both, 'route-action-et-guillemets', 'production', $now, ['appels' => $spaced], run: $run, start: $start);

		$this->assertEquals([NULL, MigrationPlayLib::STATE_PLAYED], [$attempt['refusal'], $attempt['played']['state'] ?? NULL]);
		$this->assertEquals(['-e', 'prod', 'exemple/configure/relecture', 'before='.$start, 'calls='.$spaced], $commands[1]);

		$refused = $this->route(['file=route-action-et-guillemets', 'corpus=1', 'step=3', 'play=1', 'value[appels]= '.$spaced, 'start='.$start]);

		$this->assertEquals(MigrationPlayLib::EXIT_REFUSED, $refused['code']);
		$this->assertTrue(str_starts_with($refused['output'], 'REFUS valeur-forme. '), 'une espace en tête, par la route');

		// Le bloc, tapé au terminal : avant le code il lance la route lui-même, après il passe par play=1
		$directory = sys_get_temp_dir().'/zz-otf-valeur-espace-'.bin2hex(random_bytes(6));
		$witness = $directory.'/temoin';

		mkdir($directory.'/framework', 0700, TRUE);
		file_put_contents($directory.'/framework/lime.php', '<?php echo json_encode(array_slice($argv, 1)), "\n";');

		$account = posix_getpwuid(posix_geteuid())['name'];
		$file = fn(string $moment) => "# x\n\n## Étape 1 · La relance\n\n- Nature : configure\n- Route : proof/configure/readAgain\n- Serveurs : dev\n- Moment : ".$moment."\n- Outil permanent : oui\n- Arguments : before=\"{avant}\"\n- Valeur avant : saisie, l'heure au format AAAA-MM-JJ HH:MM\n- Écrit : non\n";

		foreach(['avant le code' => 'before='.$spaced, 'après le code' => 'value[avant]='.$spaced] as $moment => $argument) {

			$reading = MigrationFormatLib::read($file($moment));

			$this->assertEquals([], $reading['refusals'], $moment);

			$block = MigrationPlayLib::getBlock(['account' => $account] + $reading['steps'][0], 'x', 'dev', NULL, $directory);
			// Sous une locale française, [A-Za-z] de bash admettrait une lettre accentuée : le bloc juge sous C
			$typed = fn(string $value) => MigrationPlayLib::runBlock('export LC_ALL=fr_FR.UTF-8; printf \'%s\n\' '.escapeshellarg($value).' | '.$block, 30);

			$played = $typed($spaced);
			$arguments = array_values(array_filter(array_map(fn(string $line) => json_decode($line, TRUE), explode("\n", $played['output'])), fn($line) => is_array($line) and in_array($argument, $line, TRUE)));

			$this->assertEquals(0, $played['code'], $moment.', '.$played['output']);
			$this->assertEquals(1, count($arguments), $moment.', la valeur arrive en un seul argument : '.$played['output']);

			foreach([' '.$spaced, $spaced.' ', '2026-12-10  08:00', '2026-12-10 é', '2026-12-10 08:00"; touch '.$witness.'; "', '2026-12-10 $(touch '.$witness.')', '2026-12-10 08:00; touch '.$witness] as $value) {

				$refused = $typed($value);

				$this->assertEquals(1, $refused['code'], $moment.', '.json_encode($value));
				$this->assertTrue(str_contains($refused['output'], 'VERDICT : echec, la valeur avant ne porte que '), $moment.', '.json_encode($value).' : '.$refused['output']);
				$this->assertFalse(str_contains($refused['output'], '["-e"'), $moment.', '.json_encode($value).' ne lance pas Lime');

			}

		}

		$this->assertFalse(is_file($witness));

		MigrationPlayLib::runBlock('rm -rf '.escapeshellarg($directory));

	}

	/**
	 * Une lecture qui retient (`isReading()`) a un contrôle, son bloc `jouer` lancé en lecture seule : sa
	 * clé « Attendu » rendue, elle ne retient plus l'étape qui la suit, ni sous `alone=1` ni dans
	 * `getPending()`. La même lecture `Bloquant : non` n'en a pas, son écart se lit après coup. Les deux
	 * lectures suivent les étapes 2 et 3 de `migration/2026-11-27-modeles-de-langue-secret.md`.
	 */
	public function testAReadingThatRendersItsExpectedLineHoldsNothing(): void {

		$steps = $this->getReadings();
		$commands = [];

		$run = function(string $output, int $code = 0) use (&$commands): \Closure {

			return function(array $command) use (&$commands, $output, $code): array {
				$commands[] = $command[3];
				return ['code' => $code, 'output' => $output];
			};

		};

		$this->assertTrue(MigrationPlayLib::isReading($steps[1]));
		$this->assertFalse(MigrationPlayLib::isReading($steps[2]), 'une lecture Bloquant : non');
		$this->assertFalse(MigrationPlayLib::isReading($steps[3]), 'une étape qui écrit');

		$this->assertEquals(MigrationFormatLib::VERDICT_DONE, MigrationPlayLib::control($steps[1], 'x', 'production', $run("premier actif\n"))['verdict']);
		$this->assertTrue(str_starts_with($commands[0], 'try { \data\MigrationPlayLib::readOnly(); echo'), 'son bloc jouer, en lecture seule même hors de check=1');
		$this->assertEquals(MigrationFormatLib::VERDICT_TO_PLAY, MigrationPlayLib::control($steps[1], 'x', 'production', $run("premier inactif\n"))['verdict']);
		$this->assertEquals(MigrationPlayLib::VERDICT_UNREADABLE, MigrationPlayLib::control($steps[1], 'x', 'production', $run("premier actif\n", 255))['verdict'], 'sortie en erreur, quoi qu\'elle ait imprimé');
		$this->assertEquals(
			[MigrationPlayLib::VERDICT_UNREADABLE, MigrationPlayLib::READ_ONLY_REFUSALS['compte']],
			array_values(array_intersect_key(MigrationPlayLib::control($steps[1], 'x', 'production', $run(MigrationPlayLib::READ_ONLY_MARK." compte\npremier actif\n")), ['verdict' => NULL, 'message' => NULL])),
			'arrêtée par la lecture seule'
		);
		$this->assertEquals(MigrationPlayLib::VERDICT_ELSEWHERE, MigrationPlayLib::control($steps[1], 'x', 'dev', $run("premier actif\n"))['verdict'], 'sur un autre serveur, rien ne se lance');

		$commands = [];

		$this->assertEquals(MigrationPlayLib::VERDICT_NONE, MigrationPlayLib::control($steps[2], 'x', 'production', $run("second actif\n"))['verdict']);
		$this->assertEquals([], $commands, 'une lecture Bloquant : non ne se lance pas en contrôle');

		$now = '2026-11-28 09:00';

		$this->assertEquals(NULL, MigrationPlayLib::getAloneRefusal($steps, $steps[3], 'x', 'production', $now, $run("premier actif\n")), 'derrière une lecture qui rend son attendu, l\'étape se joue seule');
		$this->assertEquals('L\'étape ne se joue pas seule. En amont, le contrôle ne dit pas jouée ici l\'étape 2.', MigrationPlayLib::getAloneRefusal($steps, $steps[3], 'x', 'production', $now, $run("premier inactif\n"))['message']);
		$this->assertEquals('L\'étape ne se joue pas seule. En amont, l\'étape 3 n\'a pas de contrôle que Lime lise ici. L\'étape 5 se lance par quelqu\'un.', MigrationPlayLib::getAloneRefusal($steps, $steps[4], 'x', 'production', $now, $run("second actif\n"))['message']);

		$this->assertEquals([], MigrationPlayLib::getPending($steps, $steps[3], 'x', 'production', $run("premier actif\n")));
		$this->assertEquals([2], MigrationPlayLib::getPending($steps, $steps[3], 'x', 'production', $run("premier inactif\n")));

		$played = MigrationPlayLib::play($steps[1], 'x', 'production', [], $run("premier actif\n"));

		$this->assertEquals([MigrationPlayLib::STATE_PLAYED, TRUE], [$played['state'], $played['launched']], 'le jeu d\'une lecture ne passe pas par son contrôle');

	}

	public function testMigrateIsPlayedByTheRoutineOfTheStructures(): void {

		$step = $this->getSteps('migrate-et-remplace')[0];
		$outputs = [['code' => 0, 'output' => "A JOUER, 3 structures\n"], ['code' => 0, 'output' => "structure 7\n"], ['code' => 0, 'output' => "DEJA JOUEE\n"]];
		$commands = [];

		$run = function(array $command) use (&$commands, &$outputs): array {
			$commands[] = $command;
			return array_shift($outputs);
		};

		$played = MigrationPlayLib::play($step, 'x', 'dev', [], $run);

		$this->assertEquals([MigrationPlayLib::STATE_PLAYED, 'DEJA JOUEE'], [$played['state'], $played['verdict']], $played['output']);
		$this->assertEquals(['-e', 'dev', 'data/migrate'], $commands[1], 'la routine, sans argument, entre deux contrôles');

		$plan = array_column(MigrationPlayLib::getPlan($this->getSteps('migrate-et-remplace'), 'production', '2026-11-28 09:00'), NULL, 'number');

		$this->assertEquals([MigrationPlayLib::PLAN_ALONE, NULL], [$plan[1]['class'], $plan[1]['code']], 'le plan la joue seule, comme une étape php');
		$this->assertEquals([MigrationPlayLib::PLAN_STOP, 'nature'], [$plan[2]['class'], $plan[2]['code']], 'un secret qui remplace reste un geste de quelqu\'un');

		$plan = array_column(MigrationPlayLib::getPlan([['moment' => 'avant le code'] + $step], 'production', '2026-11-28 09:00'), NULL, 'number');

		$this->assertEquals('avant-code', $plan[1]['code']);

	}

	/**
	 * `getBlock()` écrit pour chaque nature un sous-shell que bash lit, qui vérifie le compte, la machine
	 * et le dossier avant tout, et ne laisse aucune valeur d'un secret dans un texte que le shell relit.
	 */
	public function testBlockIsTheOneTextToPasteInATerminal(): void {

		$resume = 'php /var/www/mycelium/main/deploy/executer.php reprendre fait=x etape=2';
		$files = ['migrate-et-remplace', 'compte-lecture', 'jouable-en-dev', 'relecture-par-fichier', 'script-et-suite'];
		$blocks = [];

		foreach($files as $file) {

			foreach($this->getSteps($file) as $step) {

				foreach(array_keys(MigrationFormatLib::ENVIRONMENTS) as $server) {

					if($step['nature'] !== 'script' and MigrationPlayLib::isHere($step, $server) === FALSE) {
						continue;
					}

					$blocks[$file.' '.$step['number'].' '.$server] = MigrationPlayLib::getBlock($step, $file, $server, 'poste', '/var/www/otf');
					$blocks[$file.' '.$step['number'].' '.$server.' reprise'] = MigrationPlayLib::getBlock($step, $file, $server, NULL, '/var/www/otf', $resume);

				}

			}

		}

		$this->assertEquals(NULL, $blocks['compte-lecture 3 dev'] ?? NULL, 'un geste n\'a pas de bloc');

		$blocks = array_filter($blocks);

		foreach($blocks as $key => $block) {

			$lines = explode("\n", $block);

			$this->assertEquals('(', $lines[0], $key);
			$this->assertEquals(')', end($lines), $key);
			$this->assertEquals('set +xa', $lines[1], $key.' n\'hérite ni de la trace ni de l\'export du terminal où il est collé, avant toute valeur');
			// Dans un déroulé, la fonction qui dit l'échec à l'exécutant précède les gardes, qu'elle couvre aussi
			if(str_ends_with($key, 'reprise')) {
				$this->assertTrue(str_starts_with(array_splice($lines, 2, 1)[0], 'verdict_echec() { '), $key.' dit son échec à l\'exécutant');
			}

			$this->assertTrue(str_starts_with($lines[2], 'id -un | grep -qx '), $key.' vérifie d\'abord le compte');
			$this->assertTrue(str_starts_with($lines[3], str_ends_with($key, 'reprise') ? 'cd /var/www/otf || ' : 'hostname -s | grep -qx poste || '), $key.' puis la machine quand elle est donnée');
			// La fonction écrit elle-même la ligne d'échec, que rien d'autre n'écrit hors de l'échec de la reprise
			if(str_ends_with($key, 'reprise')) {
				$this->assertEquals(1, substr_count($block, 'verdict_echec() {'), $key.' : dans un déroulé, la fonction qui dit un échec à l\'exécutant');
				$this->assertTrue(str_contains($block, MigrationPlayLib::BLOCK_FAILED_COUNTED), $key.' : le jeu ou le contrôle l\'emploie');
				$this->assertEquals(1, substr_count($block, "\n".MigrationPlayLib::BLOCK_RESUME_FAILED."\n"), $key.' : l\'échec de la reprise, que l\'exécutant a déjà dit, ne passe pas par elle');
			} else {
				$this->assertFalse(str_contains($block, 'verdict_echec'), $key.' : hors déroulé, aucun échec ne se dit à un exécutant');
			}
			$this->assertEquals(str_ends_with($key, 'reprise') ? 1 : 0, preg_match('/\n(runuser -u www-data -- )?'.preg_quote($resume, '/').'( relu=1)?\n/', $block), $key.' lance la reprise quand elle est donnée');

		}

		// L'exécutant refuse de reprendre sous root
		$this->assertTrue(str_contains($blocks['compte-lecture 6 production reprise'], "\nrunuser -u www-data -- ".$resume."\n"), 'la reprise d\'une étape jouée sous root part sous www-data');
		$this->assertTrue(str_contains($blocks['migrate-et-remplace 1 production reprise'], "\n".$resume."\n"), 'sous www-data, telle quelle');

		$this->assertTrue(str_contains($blocks['compte-lecture 6 production'], 'id -un | grep -qx root || '), 'le compte de l\'étape');
		$this->assertTrue(str_contains($blocks['jouable-en-dev 3 production'], 'php /var/www/otf/framework/lime.php -e prod data/migration file=jouable-en-dev step=3 play=1'), 'une étape configure d\'après le code passe par play=1, par le chemin absolu de Lime');
		$this->assertTrue(str_contains($blocks['compte-lecture 1 production'], "IFS= read -r -d '' JOUER <<'OTF_BLOC'\n".$this->getSteps('compte-lecture')[0]['blocks'][0]['code']), 'une lecture d\'avant le code est écrite dans le bloc, telle qu\'elle est écrite');
		$this->assertTrue(str_contains($blocks['migrate-et-remplace 1 production'], 'php /var/www/otf/framework/lime.php -e prod data/migrate; CODE=$?'));
		$this->assertEquals(2, substr_count($blocks['migrate-et-remplace 1 production'], "\nlire\n") + substr_count($blocks['migrate-et-remplace 1 production'], "\n  lire\n"), 'la routine entre deux contrôles');
		$this->assertTrue(str_contains($blocks['migrate-et-remplace 4 production'], '!= \'8.4\' ]'), 'une étape système d\'un fichier daté se compare à sa clé « Attendu »');
		$this->assertTrue(str_contains($blocks['migrate-et-remplace 5 production'], '= \'1\' ]; then VERDICT="DEJA JOUEE"'), 'un contrôle sql d\'un fichier daté se compare à sa clé « Attendu »');
		$this->assertFalse(str_contains($blocks['migrate-et-remplace 5 production'], 'la dernière ligne attendue était'), 'et le jeu, qui écrit, n\'y est pas comparé');
		$this->assertTrue(str_contains($blocks['compte-lecture 6 production'], 'rien ne le compare'), 'celui d\'un fichier plus ancien se montre');
		$this->assertTrue(str_contains($blocks['compte-lecture 6 production'], 'IFS= read -rs -p '), 'un mot de passe se tape sans écho');

		// Un contrôle bash ou sql que `declare=1` ne relit pas : la reprise et la déclaration qui suivent le bloc disent
		// relu=1, et seulement lancées derrière la relecture qui a dit l'étape faite
		$this->assertTrue(str_contains($blocks['migrate-et-remplace 3 production reprise'], "\nrunuser -u www-data -- ".$resume." relu=1\n"), 'bash sous root');
		$this->assertTrue(str_contains($blocks['migrate-et-remplace 5 production reprise'], "\nrunuser -u www-data -- ".$resume." relu=1\n"), 'sql');
		$this->assertTrue(str_contains($blocks['compte-lecture 6 production reprise'], "\nrunuser -u www-data -- ".$resume."\n"), 'un contrôle sql d\'avant CONTROLLED_SINCE, que le bloc ne relit pas');
		$this->assertTrue(str_contains($blocks['migrate-et-remplace 6 production reprise'], "\nrunuser -u www-data -- ".$resume."\n"), 'un contrôle php, que declare=1 relit');

		$system = $this->getSteps('migrate-et-remplace')[2];
		$declared = MigrationPlayLib::getBlock($system, 'migrate-et-remplace', 'production', NULL, '/var/www/otf', declaration: TRUE);
		$command = "\nrunuser -u www-data -- php /var/www/otf/framework/lime.php -e prod data/migration file=migrate-et-remplace step=3 declare=1 way=terminal relu=1\n";

		$this->assertTrue(str_contains($declared, $command), 'la déclaration du bloc dit relu=1');
		$this->assertTrue(strpos($declared, $command) > strrpos($declared, 'son contrôle ne la dit toujours pas faite"; exit 1 ;; esac'), 'après la relecture qui suit le jeu');
		$this->assertTrue(strpos($declared, '*) echo "VERDICT : echec, le contrôle ne répond ni DEJA JOUEE ni A JOUER, rien n\'est changé"; exit 1 ;;') < strpos($declared, $command), 'et après celle qui précède le jeu');
		$this->assertEquals(NULL, MigrationPlayLib::getBlockDeclaration($system, 'migrate-et-remplace', 'production', NULL, '/var/www/otf'), 'aucune déclaration seule, qui ne relirait rien');

		// Sur A JOUER relu sous root, le bloc dément d'abord la déclaration que le serveur porterait, sans que son échec
		// retienne le jeu, dans un déroulé comme hors de lui. Un contrôle php se dément par `declare=1` lui-même
		$denial = '  "A JOUER"|"A JOUER, "*) DEMENTI=$(runuser -u www-data -- php /var/www/otf/framework/lime.php -e prod data/migration file=migrate-et-remplace step=3 declare=1 deny=1 way=terminal 2>&1) || { printf \'%s\n\' "$DEMENTI"; echo "La déclaration de l\'étape n\'est pas démentie, la ligne au-dessus dit pourquoi"; } ;;';

		$this->assertTrue(str_contains($declared, "\n".$denial."\n"), 'le démenti sur A JOUER');
		$this->assertTrue(strpos($declared, $denial) < strpos($declared, $command), 'avant le jeu et la déclaration');
		$this->assertTrue(str_contains($blocks['migrate-et-remplace 3 production reprise'], "\n".$denial."\n"), 'dans un déroulé');
		$this->assertTrue(str_contains($blocks['migrate-et-remplace 5 production'], ' step=5 declare=1 deny=1 way=terminal 2>&1) || '), 'un contrôle sql');
		$this->assertEquals(0, substr_count(implode("\n", array_diff_key($blocks, array_flip(['migrate-et-remplace 3 production', 'migrate-et-remplace 3 production reprise', 'migrate-et-remplace 5 production', 'migrate-et-remplace 5 production reprise']))), 'deny=1'), 'aucun autre bloc ne dément');
		$this->assertFalse(str_contains(MigrationPlayLib::getBlock($system, 'migrate-et-remplace', 'démo', NULL, '/var/www/otf', declaration: TRUE) ?? '', 'deny=1'), 'la démo ne garde aucune ligne');
		$this->assertFalse(str_contains(MigrationPlayLib::getBlock(['condition' => ['value' => 'n', 'operator' => '>', 'number' => 0], 'values' => ['n' => ['origin' => 'saisie', 'detail' => 'n']], 'otherwise' => 'rien'] + $system, 'migrate-et-remplace', 'production', NULL, '/var/www/otf', $resume), 'relu=1'), 'une étape sous condition peut finir sans objet sans rien relire');

		$replaced = $blocks['migrate-et-remplace 2 production'];

		$this->assertTrue(str_contains($replaced, 'mktemp /var/www/mycelium-data/otf/secrets/secret-prod-'), 'la copie du secret, dans le dossier de Mycelium');
		$this->assertTrue(str_contains($replaced, 'cmp -s "$COPIE" main/secret.c.php'), 'la remise comparée à la copie');
		$this->assertEquals(0, preg_match('/printf \'%s\\\\n\' "\$SORTIE"(;|$)/m', $replaced), 'rien de ce qu\'imprime le contrôle d\'un secret ne se montre');

		$added = $blocks['compte-lecture 7 production'];

		$this->assertTrue(str_contains($added, 'IFS= read -rs -p '), 'une valeur de secret se tape sans écho');
		$this->assertEquals(0, preg_match('/(echo|printf|php -r \'[^\']*)\$V_/', $added), 'et n\'entre dans aucun texte que le shell relit');
		$this->assertEquals(1, preg_match('/(V_[A-Za-z0-9]+="\$V_[A-Za-z0-9]+" )+php -r /', $added), 'PHP la lit dans son environnement');
		$this->assertTrue(str_contains($added, "VALEUR='^[A-Za-z0-9_.,:@/+=-]+( [A-Za-z0-9_.,:@/+=-]+)*$'"), 'la forme de VALUE, sans barre oblique inverse admise');
		$this->assertTrue(str_contains($added, ' =~ $VALEUR && ${#V_'), 'et sa longueur, bornée à part');

		// Un code qui porte la ligne de fin d'un document en ligne ne le ferme pas
		$step = $this->getSteps('compte-lecture')[0];
		$step['blocks'][0]['code'] .= "\n".MigrationPlayLib::BLOCK_END;

		$this->assertTrue(str_contains(MigrationPlayLib::getBlock($step, 'x', 'production', NULL, '/var/www/otf'), "<<'".MigrationPlayLib::BLOCK_END."_2'\n"));

		// Le code d'une étape se recopie tel quel dans un déroulé, même quand il écrit une ligne d'échec
		$step = $this->getSteps('compte-lecture')[0];
		$step['blocks'][0]['code'] .= "\necho \"VERDICT : echec, x\"";

		$this->assertTrue(str_contains(MigrationPlayLib::getBlock($step, 'x', 'production', NULL, '/var/www/otf', $resume), "\necho \"VERDICT : echec, x\"\nOTF_BLOC\n"), 'le code de l\'étape, jamais réécrit');

		foreach([['/var/www/otf; id', NULL], ['var/www/otf', NULL], ['/var/www/otf', 'poste; id'], ['/var/www/../otf', NULL]] as [$folder, $machine]) {

			try {
				MigrationPlayLib::getBlock($step, 'x', 'production', $machine, $folder);
				$this->assertTrue(FALSE, $folder.' '.$machine.' est refusé');
			} catch(\Exception $e) {
				$this->assertTrue(str_contains($e->getMessage(), 'qu\'un shell lirait'), $folder.' '.$machine.' est refusé');
			}

		}

	}

	/**
	 * Le bloc d'un secret que son contrôle, relu après le jeu, ne dit pas fait, recopie au-dessus de son verdict ce que
	 * le contrôle répond, dans la forme de BLOCK_ANSWER ou ILLISIBLE, et rien d'autre de sa sortie. Le bloc tourne
	 * entier, sur un secret factice d'un dossier temporaire, avec un Lime qui joue les contrôles qu'on lui donne.
	 */
	public function testASecretBlockSaysWhatItsControlAnswered(): void {

		$directory = sys_get_temp_dir().'/zz-otf-secret-'.bin2hex(random_bytes(6));
		$secret = "<?php\n\\user\\HelpSetting::\$firstApiKey = 'zz-factice-premier';\n\\user\\HelpSetting::\$secondApiKey = 'zz-factice-second';\n\\user\\HelpSetting::setThirdApiKey('zz-factice-troisieme');\n";

		mkdir($directory.'/main', 0700, TRUE);
		mkdir($directory.'/framework');

		// Le Lime du dossier joue à chaque appel le contrôle suivant de la liste
		file_put_contents($directory.'/framework/lime.php', '<?php
$n = (int)@file_get_contents(__DIR__.\'/../appels\');
file_put_contents(__DIR__.\'/../appels\', $n + 1);
eval(json_decode(file_get_contents(__DIR__.\'/../controles.json\'), TRUE)[$n]);
');

		$step = ['account' => posix_getpwuid(posix_geteuid())['name']] + $this->getSteps('migrate-et-remplace')[1];
		$block = str_replace(MigrationPlayLib::BLOCK_COPIES, $directory.'/copies', MigrationPlayLib::getBlock($step, 'x', 'dev', NULL, $directory));

		$play = function(string $control) use ($directory, $secret, $block): array {

			file_put_contents($directory.'/main/secret.c.php', $secret);
			file_put_contents($directory.'/controles.json', json_encode(['echo "A JOUER\n";', $control]));
			@unlink($directory.'/appels');

			$played = MigrationPlayLib::runBlock($block, 30);

			return [$played['code'], explode("\n", rtrim($played['output'], "\n")), file_get_contents($directory.'/main/secret.c.php'), $played['output']];

		};

		$unreadable = 'Le contrôle répond « '.MigrationPlayLib::VERDICT_UNREADABLE.' ».';

		foreach([
			'le mot seul' => ['echo "A JOUER\n";', 'Le contrôle répond « A JOUER ».'],
			'le mot et ce qu\'en dit l\'auteur' => ['echo "A JOUER, vide apiKey\n";', 'Le contrôle répond « A JOUER, vide apiKey ».'],
			'120 caractères après la virgule' => ['echo "A JOUER, ".str_repeat("é", 120)."\n";', 'Le contrôle répond « A JOUER, '.str_repeat('é', 120).' ».'],
			'121 caractères après la virgule' => ['echo "A JOUER, ".str_repeat("é", 121)."\n";', $unreadable],
			'une sortie vide' => ['', $unreadable],
			'une erreur PHP' => ['throw new \Error("zz-factice-premier");', $unreadable],
			'une ligne hors verdict' => ['echo "zz-factice-premier\n";', $unreadable],
			'le mot collé à la suite' => ['echo "A JOUERzz-factice-premier\n";', $unreadable],
			'un avertissement après le mot' => ['echo "A JOUER\n"; echo "Warning: zz-factice-premier\n";', $unreadable],
			'un caractère de contrôle' => ['echo "A JOUER, a\x1bzz-factice-premier\n";', $unreadable],
			'un séparateur de ligne' => ['echo "A JOUER, a\u{2028}zz-factice-premier\n";', $unreadable],
			'un octet hors UTF-8' =>['echo "A JOUER, \xffzz-factice-premier\n";', $unreadable],
		] as $case => [$control, $answer]) {

			[$code, $lines, $after, $output] = $play($control);
			$verdict = array_pop($lines);

			$this->assertEquals(1, $code, $case);
			$this->assertTrue(str_starts_with($verdict, 'VERDICT : echec, le contrôle ne dit pas l\'étape faite, la ligne au-dessus dit ce qu\'il répond, le secret est remis comme avant depuis '.$directory.'/copies/'), $case.', '.$verdict);
			$this->assertEquals($answer, array_pop($lines), $case);
			$this->assertEquals($secret, $after, $case.', le secret remis');
			$this->assertFalse(str_contains($output, 'zz-factice'), $case.', rien de la sortie du contrôle ni du secret');

		}

		// Fait, le bloc dit ce qu'il disait
		[$code, $lines, $after, $output] = $play('echo "DEJA JOUEE\n";');

		$this->assertEquals(0, $code);
		$this->assertTrue(str_starts_with(end($lines), 'VERDICT : reussi, secret modifié, copie dans '.$directory.'/copies/'), end($lines));
		$this->assertFalse(str_contains($output, 'Le contrôle répond'));
		$this->assertTrue(str_contains($after, '\\user\\FirstSetting::$apiKey'), 'le secret réécrit');

		MigrationPlayLib::runBlock('rm -rf '.escapeshellarg($directory));

		$this->assertFalse(is_dir($directory));

	}

	/**
	 * Dans un déroulé, un bloc qui finit en échec le dit à l'exécutant à chaque fois, par `echec`, avec sa seule ligne
	 * VERDICT, la remise de la copie d'un secret comprise. La commande ne change ni l'issue ni la sortie du bloc, même
	 * quand elle échoue et parle. Un bloc qui réussit lance la reprise et ne dit aucun échec. Le bloc tourne entier,
	 * sur un secret factice d'un dossier temporaire, avec un exécutant factice qui note ses arguments.
	 */
	public function testAFailedBlockTellsTheExecutorEachTime(): void {

		$directory = sys_get_temp_dir().'/zz-otf-echec-'.bin2hex(random_bytes(6));
		$secret = "<?php\n\\user\\HelpSetting::\$firstApiKey = 'zz-factice-premier';\n\\user\\HelpSetting::\$secondApiKey = 'zz-factice-second';\n\\user\\HelpSetting::setThirdApiKey('zz-factice-troisieme');\n";

		mkdir($directory.'/main', 0700, TRUE);
		mkdir($directory.'/framework');

		file_put_contents($directory.'/framework/lime.php', '<?php
$n = (int)@file_get_contents(__DIR__.\'/../appels\');
file_put_contents(__DIR__.\'/../appels\', $n + 1);
eval(json_decode(file_get_contents(__DIR__.\'/../controles.json\'), TRUE)[$n]);
');

		// L'exécutant factice parle et échoue sur `echec` : le bloc n'en montre rien
		file_put_contents($directory.'/executor.php', '<?php
file_put_contents(__DIR__.\'/executeur.jsonl\', json_encode(array_slice($argv, 1))."\n", FILE_APPEND);
echo "zz-sortie-executeur\n";
fwrite(STDERR, "zz-erreur-executeur\n");
exit(($argv[1] === \'echec\') ? 1 : 0);
');

		$step = ['account' => posix_getpwuid(posix_geteuid())['name']] + $this->getSteps('migrate-et-remplace')[1];
		$block = str_replace(MigrationPlayLib::BLOCK_COPIES, $directory.'/copies', MigrationPlayLib::getBlock($step, 'x', 'dev', NULL, $directory, 'php '.$directory.'/executor.php reprendre fait=x etape=2'));

		$play = function(string $control) use ($directory, $secret, $block): array {

			file_put_contents($directory.'/main/secret.c.php', $secret);
			file_put_contents($directory.'/controles.json', json_encode(['echo "A JOUER\n";', $control]));
			@unlink($directory.'/appels');

			$played = MigrationPlayLib::runBlock($block, 30);
			$calls = array_map(fn(string $line) => json_decode($line, TRUE), file($directory.'/executeur.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);

			return [$played['code'], explode("\n", rtrim($played['output'], "\n")), $calls, $played['output']];

		};

		@unlink($directory.'/executeur.jsonl');

		[$first] = $play('echo "A JOUER\n";');
		[$code, $lines, $calls, $output] = $play('echo "A JOUER\n";');
		$verdict = end($lines);

		$this->assertEquals([1, 1], [$first, $code], $output);
		$this->assertTrue(str_starts_with($verdict, 'VERDICT : echec, le contrôle ne dit pas l\'étape faite, la ligne au-dessus dit ce qu\'il répond, le secret est remis comme avant depuis '.$directory.'/copies/'), $verdict);
		$this->assertEquals(array_fill(0, 2, ['echec', 'fait=x', 'etape=2']), array_map(fn(array $call) => array_slice($call, 0, 3), $calls), 'deux échecs, deux appels, l\'étape nommée');
		$this->assertEquals(['verdict='.$verdict, 4], [$calls[1][3], count($calls[1])], 'la ligne VERDICT telle que le bloc l\'écrit, seule');
		$this->assertEquals(0, preg_match('/zz-(sortie|erreur|factice)/', $output), 'ni la sortie de l\'exécutant ni rien du secret');

		@unlink($directory.'/executeur.jsonl');

		// Fait, le bloc lance la reprise et ne dit aucun échec
		[$code, $lines, $calls] = $play('echo "DEJA JOUEE\n";');

		$this->assertEquals([0, [['reprendre', 'fait=x', 'etape=2']]], [$code, $calls]);

		@unlink($directory.'/executeur.jsonl');

		// Une valeur mal formée, deux fois : rien n'est lancé, et l'exécutant n'en sait rien. L'entrée du bloc est vide,
		// la valeur aussi
		$typed = ['account' => posix_getpwuid(posix_geteuid())['name']] + array_find($this->getSteps('compte-lecture'), fn(array $step) => $step['number'] === 7);
		$typedBlock = MigrationPlayLib::getBlock($typed, 'x', 'dev', NULL, $directory, 'php '.$directory.'/executor.php reprendre fait=x etape=7');

		foreach([1, 2] as $time) {
			$played = MigrationPlayLib::runBlock($typedBlock, 30);
			$this->assertEquals(1, $played['code'], $played['output']);
			$this->assertTrue(str_starts_with(array_slice(explode("\n", rtrim($played['output'], "\n")), -1)[0], 'VERDICT : echec, la valeur '), $played['output']);
		}

		$this->assertFalse(is_file($directory.'/executeur.jsonl'), 'aucun appel echec sur une valeur mal formée');

		MigrationPlayLib::runBlock('rm -rf '.escapeshellarg($directory));

		$this->assertFalse(is_dir($directory));

	}

	/**
	 * Le bloc d'un secret à clés « Remplace » change le nom d'une propriété, que sa valeur suit, et celui d'une
	 * méthode là où la ligne l'appelle, ses arguments gardés. Un nom plus long, le même nom dans un espace de noms
	 * plus long et une citation sans appel restent. Une clé qui ne trouve aucune ligne remet le secret entier.
	 * Le bloc tourne entier, sur un secret factice d'un dossier temporaire.
	 */
	public function testASecretBlockReplacesPropertiesAndMethodCalls(): void {

		$directory = sys_get_temp_dir().'/zz-otf-secret-'.bin2hex(random_bytes(6));

		mkdir($directory.'/main', 0700, TRUE);
		mkdir($directory.'/framework');

		file_put_contents($directory.'/framework/lime.php', '<?php
$n = (int)@file_get_contents(__DIR__.\'/../appels\');
file_put_contents(__DIR__.\'/../appels\', $n + 1);
echo $n === 0 ? "A JOUER\n" : "DEJA JOUEE\n";
');

		$step = ['account' => posix_getpwuid(posix_geteuid())['name']] + $this->getSteps('migrate-et-remplace')[1];
		$block = str_replace(MigrationPlayLib::BLOCK_COPIES, $directory.'/copies', MigrationPlayLib::getBlock($step, 'x', 'dev', NULL, $directory));

		// La méthode de la troisième clé écrite autrement : les deux propriétés trouvées ne suffisent pas
		$half = implode("\n", [
			'<?php',
			'\\user\\HelpSetting::$firstApiKey = \'zz-premier\';',
			'\\user\\HelpSetting::$secondApiKey = \'zz-second\';',
			'\\user\\HelpSetting::setthirdapikey(\'zz-troisieme\');',
			'',
		]);

		file_put_contents($directory.'/main/secret.c.php', $half);

		$played = MigrationPlayLib::runBlock($block, 30);

		$this->assertEquals(1, $played['code'], $played['output']);
		$this->assertTrue(str_contains($played['output'], 'VERDICT : echec, une des propriétés ou méthodes à remplacer n\'est pas dans le secret, le secret est remis comme avant'), $played['output']);
		$this->assertEquals($half, file_get_contents($directory.'/main/secret.c.php'), 'une clé sans ligne, le secret remis à l\'identique');

		@unlink($directory.'/appels');

		file_put_contents($directory.'/main/secret.c.php', implode("\n", [
			'<?php',
			'\\user\\HelpSetting::$firstApiKey = \'zz-premier\';',
			'\\user\\HelpSetting::$secondApiKey = \'zz-second\';',
			'\\user\\HelpSetting::setThirdApiKey(\'zz-troisieme\', 2);',
			'\\user\\HelpSetting::setThirdApiKey (\'zz-espace\');',
			'\\user\\HelpSetting::setThirdApiKeyOld(\'zz-plus-long\');',
			'\\superuser\\HelpSetting::setThirdApiKey(\'zz-collé\');',
			'\\other\\user\\HelpSetting::setThirdApiKey(\'zz-imbriqué\');',
			'\\other\\user\\HelpSetting::$firstApiKey = \'zz-imbriqué\';',
			'// \\user\\HelpSetting::setThirdApiKey se cite sans être appelée',
			'',
		]));

		$played = MigrationPlayLib::runBlock($block, 30);

		$this->assertEquals(0, $played['code'], $played['output']);
		$this->assertEquals(implode("\n", [
			'<?php',
			'\\user\\FirstSetting::$apiKey = \'zz-premier\';',
			'\\user\\SecondSetting::$apiKey = \'zz-second\';',
			'\\user\\ThirdSetting::setApiKey(\'zz-troisieme\', 2);',
			'\\user\\ThirdSetting::setApiKey (\'zz-espace\');',
			'\\user\\HelpSetting::setThirdApiKeyOld(\'zz-plus-long\');',
			'\\superuser\\HelpSetting::setThirdApiKey(\'zz-collé\');',
			'\\other\\user\\HelpSetting::setThirdApiKey(\'zz-imbriqué\');',
			'\\other\\user\\HelpSetting::$firstApiKey = \'zz-imbriqué\';',
			'// \\user\\HelpSetting::setThirdApiKey se cite sans être appelée',
			'',
		]), file_get_contents($directory.'/main/secret.c.php'), 'chaque nom remplacé, la valeur et les arguments gardés, rien au milieu d\'un espace de noms plus long');

		MigrationPlayLib::runBlock('rm -rf '.escapeshellarg($directory));

		$this->assertFalse(is_dir($directory));

	}

	/**
	 * Une valeur que le bloc demande sans écho n'entre dans les arguments d'aucune commande, que la liste des
	 * processus montre à tout compte de la machine pendant le jeu : ni elle, ni un texte qui la porte, ni la
	 * sortie d'une commande qui l'a reçue. Les étapes mysql et secret du corpus, et deux étapes mysql dont le
	 * contrôle sql porte la valeur, l'une relue par le bloc, l'autre seulement montrée.
	 */
	public function testAValueTypedWithoutEchoStaysOutOfEveryCommandLine(): void {

		$mysql = fn(string $date) => '# '.$date." · Un compte à mot de passe\n\n## Étape 1 · Le compte\n\n- Nature : mysql\n- Serveurs : production\n- Compte : root\n- Moment : après le code\n- Valeur motDePasse : saisie, tirée par `openssl rand -hex 24`\n- Écrit : oui\n- Irréversible : non\n- Retour : aucun.\n- Attendu : 1\n\n```sql jouer\nCREATE USER IF NOT EXISTS 'exemple'@'localhost' IDENTIFIED BY '{motDePasse}';\n```\n\n```sql controle\nSELECT COUNT(*) FROM mysql.user WHERE user = 'exemple' AND '{motDePasse}' <> '';\n```\n";

		$steps = [];

		foreach(['compte-lecture', 'migrate-et-remplace'] as $file) {

			foreach($this->getSteps($file) as $step) {

				if(in_array($step['nature'], ['mysql', 'secret'], TRUE)) {
					$steps[$file.' '.$step['number']] = $step;
				}

			}

		}

		foreach(['relu' => '2026-11-28', 'montré' => '2026-11-27'] as $case => $date) {

			$reading = MigrationFormatLib::read($mysql($date));

			$this->assertEquals([], $reading['refusals'], $case);

			$steps['contrôle sql '.$case] = $reading['steps'][0];

		}

		$hidden = 0;

		foreach($steps as $key => $step) {

			$block = MigrationPlayLib::getBlock($step, 'x', $step['servers'][0], NULL, '/var/www/otf');

			preg_match_all('/^IFS= read -rs -p .* (V_[A-Za-z0-9]+); echo$/m', $block, $match);
			$hidden += count($match[1]);

			$this->assertEquals([], $this->getCommandLines($block, $match[1]), $key);

		}

		$this->assertEquals(11, $hidden, 'une valeur sans écho à chaque étape mysql qui en déclare une et au secret de l\'étape 5 de compte-lecture, six à celui de l\'étape 7');

		$block = MigrationPlayLib::getBlock($steps['contrôle sql relu'], 'x', 'production', NULL, '/var/www/otf');

		$this->assertTrue(str_contains($block, 'printf \'%s\n\' "$JOUER" | mysql --batch --skip-column-names; CODE=$?'), 'le jeu sur l\'entrée de mysql');
		$this->assertTrue(str_contains($block, 'SORTIE=$(printf \'%s\n\' "$CONTROLE" | mysql --batch --skip-column-names 2>&1)'), 'le contrôle aussi');

		// Le contrôle d'un secret est en php, et un contrôle php n'emploie aucune valeur
		$secret = "# 2026-11-28 · Une clé\n\n## Étape 1 · La clé\n\n- Nature : secret\n- Serveurs : production\n- Moment : après le code\n- Valeur cle : saisie, la clé du service\n- Écrit : oui\n- Irréversible : non\n- Retour : retirer la ligne.\n\n```php jouer\n\\exemple\\ExempleSetting::\$key = '{cle}';\n```\n\n```php controle\necho \\exemple\\ExempleSetting::\$key === '{cle}' ? 'DEJA JOUEE' : 'A JOUER';\necho \"\\n\";\n```\n";

		$this->assertEquals(['controle-valeur'], array_column(MigrationFormatLib::read($secret)['refusals'], 'code'), 'une valeur dans le contrôle d\'un secret est refusée');

	}

	/**
	 * Les lignes du bloc où une variable qui porte une valeur sans écho sort des formes que le shell lit sans
	 * la passer en argument d'une commande : son test de forme, sa comparaison, sa substitution dans un texte,
	 * `case`, et à la place d'une commande, l'environnement de ce qu'elle lance et `printf`, interne au shell,
	 * quand ce qu'il imprime va au terminal ou à l'entrée d'une commande qui n'en fait pas ses arguments, comme
	 * le fait `xargs`. Un texte qui la reçoit la porte, une variable qui reçoit la sortie d'une commande qui
	 * la lit aussi, et la sortie `$(…)` qui la porte ne va qu'à une variable ou à la comparaison
	 * `[ "$(…)" = … ]`. Toute autre forme compte, même sans fuite : une forme neuve se justifie ici.
	 *
	 * @param string[] $carriers les variables des valeurs sans écho
	 * @return string[]
	 */
	private function getCommandLines(string $block, array $carriers): array {

		$lines = explode("\n", $block);
		$substitution = '/^([A-Z]+)=\$\{\1\/\/"\{[A-Za-z0-9]+\}"\/"\$(V_[A-Za-z0-9]+)"\}$/';
		$carries = fn(string $text, array $carriers) => array_any($carriers, fn(string $carrier) => preg_match('/\$\{?'.$carrier.'\b/', $text) === 1);

		// `printf` n'est la primitive du shell, et `V_x="$V_x" ` l'environnement d'une commande, qu'à la place d'une commande : après `env` ou en `/usr/bin/printf`, la même forme devient l'argument d'un processus
		$command = '(^\s*|(?:[(;|{]|&&|\bthen|\*\))\s*)';

		// Une variable peut devenir porteuse sur la ligne même qui la relit, celle de `lire()` : la liste se fait sur tout le bloc, jusqu'à ce qu'elle ne grandisse plus
		do {

			$count = count($carriers);

			foreach($lines as $line) {

				if(preg_match($substitution, $line, $match) === 1 and in_array($match[2], $carriers, TRUE)) {
					$carriers[] = $match[1];
				}

				foreach($this->getOutputs($line) as [$before, $inner]) {

					if(preg_match('/([A-Z_]+)=$/', $before, $match) === 1 and $carries($inner, $carriers)) {
						$carriers[] = $match[1];
					}

				}

			}

			$carriers = array_values(array_unique($carriers));

		} while(count($carriers) > $count);

		$found = [];

		foreach($lines as $line) {

			if(preg_match($substitution, $line) === 1) {
				continue;
			}

			$outputs = array_filter($this->getOutputs($line), fn(array $output) => $carries($output[1], $carriers));
			$elsewhere = array_any($outputs, fn(array $output) => (
				preg_match('/[A-Z_]+=$/', $output[0]) === 0 and
				(str_ends_with($output[0], '[ "') === FALSE or preg_match('/^" !?= /', $output[2]) === 0)
			));

			preg_match_all('/printf \'%s\\\\n\' "\$([A-Za-z_][A-Za-z0-9_]*)" \| (\S+)/', $line, $match, PREG_SET_ORDER);
			$arguments = array_any($match, fn(array $pipe) => in_array($pipe[1], $carriers, TRUE) and $pipe[2] === 'xargs');

			$rest = preg_replace([
				'/\[\[ \$V_[A-Za-z0-9]+ =~ .*? \]\]/',
				'/\[ "\$V_[A-Za-z0-9]+" -(?:gt|ge|eq|ne|lt|le) \d+ \]/',
				'/'.$command.'printf \'%s\\\\n\' "\$[A-Za-z_][A-Za-z0-9_]*"/',
				'/case "\$[A-Za-z_][A-Za-z0-9_]*" in/',
				'/'.$command.'(?:(V_[A-Za-z0-9]+)="\$\g{-1}" )+/',
			], ['', '', '$1', '', '$1'], $line);

			if($elsewhere or $arguments or $carries($rest, $carriers)) {
				$found[] = $line;
			}

		}

		return $found;

	}

	/**
	 * Chaque sortie de commande `$(…)` de la ligne, imbriquées comprises : ce qui la précède, ce qu'elle lance
	 * et ce qui la suit. Une parenthèse entre apostrophes, celle d'un programme awk, ne la ferme pas.
	 *
	 * @return array{0: string, 1: string, 2: string}[]
	 */
	private function getOutputs(string $line): array {

		$outputs = [];
		$offset = 0;

		while(($start = strpos($line, '$(', $offset)) !== FALSE) {

			$depth = 1;
			$quoted = FALSE;
			$position = $start + 2;

			while($position < strlen($line) and $depth > 0) {

				if($line[$position] === "'") {
					$quoted = ($quoted === FALSE);
				} else if($quoted === FALSE and $line[$position] === '(') {
					$depth++;
				} else if($quoted === FALSE and $line[$position] === ')') {
					$depth--;
				}

				$position++;

			}

			$outputs[] = [substr($line, 0, $start), substr($line, $start + 2, $position - $start - 3), substr($line, $position)];
			$offset = $start + 2;

		}

		return $outputs;

	}

	/**
	 * `block=1` imprime le bloc seul et ne lance rien, avec `stdin=1` comme sur un fichier, et refuse ce qui
	 * n'a pas de bloc ici, une valeur qui serait tapée hors du bloc, une reprise qui n'est pas un chemin, et
	 * à l'exécutant une étape à lire, irréversible, ou dont le bloc vérifie un autre compte que celui qui lance
	 * la route, root compris, et `BLOCK_ACCOUNT` pour une étape sans clé Compte : ce compte ne lirait pas le
	 * fichier en 0600 que l'exécutant écrit sous le sien.
	 */
	public function testRouteRendersABlockAndLaunchesNothing(): void {

		$executor = 'executor=/var/www/mycelium/main/deploy/executer.php';

		$result = $this->route(['file=migrate-et-remplace', 'corpus=1', 'step=1', 'block=1']);

		$this->assertEquals(0, $result['code'], $result['output']);
		$this->assertEquals(MigrationPlayLib::getBlock($this->getSteps('migrate-et-remplace')[0], 'migrate-et-remplace', 'dev', NULL, LIME_DIRECTORY)."\n", $result['output'], 'le bloc seul, sans machine, dans le dossier de l\'application');

		// Personne ne lit le fichier de l'exécutant avant de le lancer, et seul le compte qui l'écrit le lit : une étape à lire,
		// irréversible, ou dont le bloc vérifie un autre compte que celui qui lance la route n'en a pas. Le test lance la route
		// sous le compte du clone, comme l'exécutant, et l'étape 4 de compte-lecture, « Lire avant » retiré, prend le compte voulu
		$executed = 'L\'étape demande une lecture, un accord, le compte root ou un compte autre que celui du clone, que le fichier de l\'exécutant ne porte pas.';
		$root = str_replace("- Lire avant : les instructions se tapent dans `sudo MYSQL_HISTFILE=/dev/null mysql`, elles ne se collent pas d'un fichier.\n", '', file_get_contents(self::CORPUS.'/compte-lecture.md'));
		$irreversible = str_replace('- Serveurs : production', '- Serveurs : dev', file_get_contents(self::CORPUS.'/jouable-en-dev.md'));
		$clone = posix_getpwuid(posix_geteuid())['name'];
		$other = ($clone === 'claude') ? 'otf-nuit' : 'claude';
		$account = fn(string $name) => str_replace("- Serveurs : dev\n- Compte : root\n- Moment : hors mise en production\n- Valeur motDePasse", "- Serveurs : dev\n- Compte : ".$name."\n- Moment : hors mise en production\n- Valeur motDePasse", $root);

		$this->assertEquals(1, substr_count($account($other), '- Compte : '.$other."\n"), 'l\'étape 4 de compte-lecture change de compte');

		// Sous le compte du clone, l'étape a son fichier, qui finit par la reprise de l'exécutant
		$result = $this->route(['file=2026-11-18-compte-du-clone', 'stdin=1', 'step=4', 'block=1', $executor, 'format=json'], $account($clone));
		$json = json_decode($result['output'], TRUE);

		$this->assertEquals(0, $result['code'], 'sous le compte du clone : '.$result['output']);
		$this->assertEquals([MigrationFormatLib::FORMAT, '2026-11-18-compte-du-clone', 4], [$json['format'], $json['file'], $json['step']]);
		$this->assertTrue(str_contains($json['block'], "\nid -un | grep -qx ".$clone." || "), 'le bloc vérifie le compte du clone : '.$result['output']);
		$this->assertTrue(str_contains($json['block'], "\nphp /var/www/mycelium/main/deploy/executer.php reprendre fait=2026-11-18-compte-du-clone etape=4\n"), 'la reprise de l\'exécutant');

		// Une étape sans clé Compte vérifie BLOCK_ACCOUNT : elle a son fichier sous ce compte seul, quel que soit le poste
		$steps = $this->getSteps('migrate-et-remplace');

		$this->assertEquals([NULL, NULL], [$steps[1]['account'], MigrationPlayLib::getRefusalExecutor($steps[1], MigrationPlayLib::BLOCK_ACCOUNT)], 'sans clé Compte, sous le compte du bloc');
		$this->assertEquals($executed, MigrationPlayLib::getRefusalExecutor($steps[1], $other), 'sans clé Compte, sous un autre compte');
		$this->assertEquals($executed, MigrationPlayLib::getRefusalExecutor($steps[1], NULL), 'sans compte connu');

		$name = '2026-11-28-fichier-qui-n-existe-pas';
		$result = $this->route(['file='.$name, 'stdin=1', 'step=1', 'block=1', $executor], file_get_contents(self::CORPUS.'/migrate-et-remplace.md'));

		if($clone === MigrationPlayLib::BLOCK_ACCOUNT) {
			$this->assertEquals(0, $result['code'], $result['output']);
			$this->assertTrue(str_contains($result['output'], 'reprendre fait='.$name.' etape=1'), 'sous stdin=1 aussi');
		} else {
			$this->assertEquals(MigrationPlayLib::EXIT_REFUSED, $result['code'], 'sans clé Compte, sous '.$clone.' : '.$result['output']);
			$this->assertTrue(str_contains($result['output'], $executed), 'sans clé Compte, sous '.$clone.' : '.$result['output']);
		}

		foreach([
			'à lire avant et sous root' => [['file=compte-lecture', 'corpus=1', 'step=4'], NULL],
			'à lire avant' => [['file=compte-lecture', 'corpus=1', 'step=9'], NULL],
			'sous root' => [['file=2026-11-18-compte-sous-root', 'stdin=1', 'step=4'], $root],
			'sous un compte tiers' => [['file=2026-11-18-compte-tiers', 'stdin=1', 'step=4'], $account($other)],
			'irréversible' => [['file=2026-11-18-irreversible-en-dev', 'stdin=1', 'step=3'], $irreversible],
		] as $case => [$arguments, $input]) {

			$result = $this->route([...$arguments, 'block=1'], $input);
			$this->assertEquals(0, $result['code'], $case.' a son bloc sans executor= : '.$result['output']);

			$result = $this->route([...$arguments, 'block=1', $executor], $input);
			$this->assertEquals(MigrationPlayLib::EXIT_REFUSED, $result['code'], $case.' : '.$result['output']);
			$this->assertTrue(str_contains($result['output'], $executed), $case.' : '.$result['output']);

		}

		$refused = [
			'executor= ne se demande qu\'avec block=1.' => ['file=migrate-et-remplace', 'corpus=1', 'step=1', 'show=1', $executor],
			'executor= nomme le script php' => ['file=migrate-et-remplace', 'corpus=1', 'step=1', 'block=1', 'executor=executer.php'],
			'sans segment qui commence par un point' => ['file=migrate-et-remplace', 'corpus=1', 'step=1', 'block=1', 'executor=/var/www/../executer.php'],
			'block=1 ne se demande ni avec accept ni avec une valeur' => ['file=migrate-et-remplace', 'corpus=1', 'step=1', 'block=1', 'value[x]=1'],
			'block=1 ne se demande ni avec accept' => ['file=migrate-et-remplace', 'corpus=1', 'step=1', 'block=1', 'accept=1'],
			'block=1 se demande pour une étape, par step=N.' => ['file=migrate-et-remplace', 'corpus=1', 'block=1'],
			'Une étape geste n\'a pas de bloc' => ['file=compte-lecture', 'corpus=1', 'step=3', 'block=1'],
			'L\'étape ne se fait pas sur ce serveur.' => ['file=migrate-et-remplace', 'corpus=1', 'step=3', 'block=1'],
			'block ne s\'écrit que block=1.' => ['file=migrate-et-remplace', 'corpus=1', 'step=1', 'block=0'],
		];

		foreach($refused as $message => $arguments) {

			$result = $this->route($arguments);

			$this->assertEquals(MigrationPlayLib::EXIT_REFUSED, $result['code'], implode(' ', $arguments).' est refusé');
			$this->assertTrue(str_contains($result['output'], $message), implode(' ', $arguments).' : '.$result['output']);

		}

	}

	/**
	 * Les cinq étapes de `testAReadingThatRendersItsExpectedLineHoldsNothing()` : un secret, deux lectures
	 * dont la seconde `Bloquant : non`, puis une étape qui suit chacune.
	 */
	private function getReadings(): array {

		$following = fn(int $number, int $after) => '## Étape '.$number." · La suite\n\n- Nature : php\n- Serveurs : production\n- Moment : après le code\n- Après : étape ".$after."\n- Écrit : oui\n- Irréversible : non\n- Retour : aucun.\n\n```php jouer\necho \"fait\\n\";\n```\n\n```php controle\necho (\\user\\User::model()->whereId(0)->exists()) ? 'DEJA JOUEE' : 'A JOUER';\necho \"\\n\";\n```\n";
		$reading = fn(int $number, string $model, bool $blocking) => '## Étape '.$number.' · '.$model." actif\n\n- Nature : php\n- Serveurs : production\n- Moment : après le code\n- Écrit : non\n- Attendu : ".$model." actif\n".($blocking ? '' : "- Bloquant : non\n")."\n```php jouer\necho \"".$model." actif\\n\";\n```\n";

		$content = "# 2026-11-28 · Deux lectures\n\n".
			"## Étape 1 · La clé\n\n- Nature : secret\n- Serveurs : production\n- Moment : après le code\n- Remplace : `\\user\\HelpSetting::\$firstApiKey` par `\\user\\FirstSetting::\$apiKey`\n- Écrit : oui\n- Irréversible : non\n- Retour : la copie.\n\n```php controle\necho (\\user\\FirstSetting::\$apiKey !== '') ? 'DEJA JOUEE' : 'A JOUER';\necho \"\\n\";\n```\n\n".
			$reading(2, 'premier', TRUE)."\n".
			$reading(3, 'second', FALSE)."\n".
			$following(4, 2)."\n".
			$following(5, 3);

		$reading = MigrationFormatLib::read($content);

		$this->assertEquals([], $reading['refusals']);

		return $reading['steps'];

	}

	/**
	 * Sur le bac à sable seul, une étape `php` ou `configure` d'avant le code se joue juste après lui, et un secret
	 * qui ne fait que changer des lignes de propriété se joue sans personne, par son bloc (décidé le 2026-11-28).
	 */
	public function testSandboxPlaysAloneWhatNeedsNobody(): void {

		$now = '2026-11-20 09:00';
		$line = function(array $step, string $server) use ($now): array {
			$line = MigrationPlayLib::getPlan([$step], $server, $now)[0];
			return [$line['class'], $line['code'], $line['moment']];
		};

		$servers = ['servers' => ['production', 'bac à sable'], 'moment' => 'avant le code'];

		$php = $servers + $this->getSteps('jouable-en-dev')[1];
		$configure = $servers + ['irreversible' => NULL] + $this->getSteps('jouable-en-dev')[2];
		$migrate = $servers + $this->getSteps('migrate-et-remplace')[0];
		$crontab = $servers + $this->getSteps('compte-lecture')[7];

		foreach(['php' => $php, 'configure' => $configure] as $nature => $step) {
			$this->assertEquals([MigrationPlayLib::PLAN_ALONE, NULL, 'avant les scripts'], $line($step, 'bac à sable'), $nature.' d\'avant le code, juste après lui sur le bac à sable');
			$this->assertEquals([MigrationPlayLib::PLAN_STOP, 'avant-code', 'avant le code'], $line($step, 'production'), $nature.' d\'avant le code, tenue en production');
		}

		$this->assertEquals([MigrationPlayLib::PLAN_STOP, 'avant-code', 'avant le code'], $line($migrate, 'bac à sable'), 'migrate reste tenue');
		$this->assertEquals([MigrationPlayLib::PLAN_STOP, 'avant-code', 'avant le code'], $line($crontab, 'bac à sable'), 'une crontab reste tenue');
		$this->assertEquals([MigrationPlayLib::PLAN_STOP, 'lire-avant', 'avant les scripts'], $line(['readBefore' => 'la consigne'] + $php, 'bac à sable'), 'déplacée, elle garde ses autres arrêts');

		// Le secret qui ne fait que remplacer des propriétés
		$secret = ['servers' => ['production', 'bac à sable']] + $this->getSteps('migrate-et-remplace')[1];

		$this->assertEquals([MigrationPlayLib::PLAN_ALONE, NULL], array_slice($line($secret, 'bac à sable'), 0, 2), 'joué seul sur le bac à sable');
		$this->assertEquals([MigrationPlayLib::PLAN_STOP, 'nature'], array_slice($line($secret, 'production'), 0, 2), 'tenu en production');

		foreach([
			'une ligne ajoutée' => ['replaces' => []],
			'une valeur' => ['values' => ['cle' => ['origin' => 'sortie', 'step' => 1, 'json' => 'cle', 'pattern' => NULL, 'detail' => NULL]]],
			'le compte root' => ['account' => 'root'],
		] as $case => $values) {
			$this->assertEquals([MigrationPlayLib::PLAN_STOP, 'nature'], array_slice($line($values + $secret, 'bac à sable'), 0, 2), $case.', tenu sur le bac à sable');
		}

		$this->assertEquals([MigrationPlayLib::PLAN_ALONE, NULL], array_slice($line(['account' => 'www-data'] + $secret, 'bac à sable'), 0, 2), 'le compte du site nommé');
		$this->assertEquals([MigrationPlayLib::PLAN_STOP, 'avant-code'], array_slice($line(['moment' => 'avant le code'] + $secret, 'bac à sable'), 0, 2), 'un secret d\'avant le code reste tenu');

		$this->assertEquals(NULL, MigrationPlayLib::getRefusal($secret, 'bac à sable', $now), 'play=1 le joue sur le bac à sable');
		$this->assertEquals('nature', MigrationPlayLib::getRefusal($secret, 'production', $now)['code'], 'et le refuse en production');

		// Le jeu passe par le bloc, entre les deux contrôles
		$play = function(int $code, array $controls) use ($secret): array {

			$blocks = [];
			$commands = [];

			$run = function(array $command) use (&$commands, &$controls): array {
				$commands[] = $command;
				return ['code' => 0, 'output' => array_shift($controls)."\n"];
			};

			$runBlock = function(string $block) use (&$blocks, $code): array {
				$blocks[] = $block;
				return ['code' => $code, 'output' => "VERDICT : ...\n"];
			};

			return MigrationPlayLib::play($secret, 'x', 'bac à sable', [], $run, runBlock: $runBlock) + ['blocks' => $blocks, 'commands' => count($commands)];

		};

		$played = $play(0, ['A JOUER', 'DEJA JOUEE']);

		$this->assertEquals([MigrationPlayLib::STATE_PLAYED, 'DEJA JOUEE', TRUE, 2], [$played['state'], $played['verdict'], $played['launched'], $played['commands']]);
		$this->assertEquals([MigrationPlayLib::getBlock($secret, 'x', 'bac à sable', NULL, LIME_DIRECTORY)], $played['blocks'], 'le bloc qu\'une personne collerait, dans le dossier de l\'installation');

		$played = $play(1, ['A JOUER']);

		$this->assertEquals([MigrationPlayLib::STATE_FAILED, 1], [$played['state'], $played['commands']], 'un bloc en échec arrête l\'étape, sans second contrôle');

		$played = $play(0, ['DEJA JOUEE']);

		$this->assertEquals([MigrationPlayLib::STATE_DONE, []], [$played['state'], $played['blocks']], 'déjà fait, le bloc ne part pas');

		$this->assertEquals(['code' => 3, 'output' => "sortie\n"], MigrationPlayLib::runBlock('echo sortie; exit 3'), 'le bloc rend sa sortie et son code');

	}

	/**
	 * Une borne arrête la commande et ce qu'elle a lancé, et rend CODE_TIMEOUT : à SIGTERM pour un contrôle de
	 * Lime, à la mise à mort du groupe de `timeout` pour un enfant qui ignore SIGTERM et garde la sortie. Un code
	 * rendu avant la borne reste celui de la commande, 124 compris.
	 */
	public function testABoundStopsTheCommandAndWhatItLaunched(): void {

		$file = tempnam(sys_get_temp_dir(), 'migration-borne-');

		try {

			$start = hrtime(TRUE);
			$played = MigrationPlayLib::run(['-e', LIME_ENV, '-r', 'file_put_contents('.var_export($file, TRUE).', getmypid().\' \'.trim(shell_exec(\'sleep 30 > /dev/null 2>&1 & echo $!\'))); echo "lancé\\n"; sleep(30);'], NULL, 1);
			$elapsed = (hrtime(TRUE) - $start) / 1000000000;

			$this->assertEquals(['code' => MigrationPlayLib::CODE_TIMEOUT, 'output' => "lancé\n"], $played, 'le contrôle arrêté rend ce qu\'il avait imprimé');
			$this->assertTrue($elapsed < 1 + MigrationPlayLib::TIMEOUT_KILL, 'arrêté par SIGTERM, en '.round($elapsed, 2).' s');

			foreach(explode(' ', file_get_contents($file)) as $pid) {
				$this->assertFalse($this->isAlive((int)$pid), 'le processus '.$pid.' ne survit pas à la borne');
			}

			// Un enfant qui ignore SIGTERM, hors d'atteinte du SIGKILL de `timeout`, qui ne vise que bash
			$start = hrtime(TRUE);
			$played = MigrationPlayLib::runBlock('trap "" TERM; echo bloc; bash -c \'trap "" TERM; echo $$ > '.$file.'; sleep 40\'; echo fin', 1);
			$elapsed = (hrtime(TRUE) - $start) / 1000000000;

			$this->assertEquals(['code' => MigrationPlayLib::CODE_TIMEOUT, 'output' => "bloc\n"], $played);
			$this->assertTrue($elapsed < 1 + MigrationPlayLib::TIMEOUT_KILL + MigrationPlayLib::TIMEOUT_WAIT + 2, 'le groupe tué après la borne, en '.round($elapsed, 2).' s');
			$this->assertFalse($this->isAlive((int)file_get_contents($file)), 'l\'enfant qui ignorait SIGTERM est tué');

			// `timeout` arrêté par SIGSTOP n'envoie plus rien et ne sort pas : son groupe est tué, et rien ne rend son code
			$played = MigrationPlayLib::runBlock('echo arrêt; echo $$ > '.$file.'; kill -STOP $PPID; sleep 30', 1);

			$this->assertEquals(['code' => MigrationPlayLib::CODE_TIMEOUT, 'output' => "arrêt\n"], $played, 'timeout arrêté');
			$this->assertFalse($this->isAlive((int)file_get_contents($file)), 'le bloc de timeout arrêté est tué');

		} finally {
			unlink($file);
		}

		$this->assertEquals(['code' => 124, 'output' => "sortie\n"], MigrationPlayLib::runBlock('echo sortie; exit 124', 5), 'avant la borne, 124 est le code de la commande');
		$this->assertEquals(['code' => 3, 'output' => "sortie\n"], MigrationPlayLib::runBlock('echo sortie; exit 3', 5), 'borné, le bloc rend son code');
		$this->assertEquals(['code' => 137, 'output' => ''], MigrationPlayLib::runBlock('kill -9 $$', 5), 'borné, un bloc tué par un signal rend 128 plus le signal');
		$this->assertEquals(['code' => 0, 'output' => "sortie\n"], MigrationPlayLib::run(['-e', LIME_ENV, '-r', 'echo "sortie\\n";'], NULL, 5), 'borné, Lime rend son code');

	}

	/**
	 * Un contrôle arrêté par sa borne répond ILLISIBLE et dit le délai : il ne déclare rien, il ne laisse rien jouer,
	 * et le bloc d'un secret arrêté dit où est la copie du secret.
	 */
	public function testAControlStoppedByItsBoundAnswersUnreadable(): void {

		$name = '2099-01-01-zz-table-borne';
		$blob = str_repeat('c', 40);
		$witness = $this->getSteps('jouable-en-dev')[0];
		$reading = $this->getReadings()[1];
		$timeouts = [];

		$stopped = function(array $command, ?string $input = NULL, ?int $timeout = NULL) use (&$timeouts): array {
			$timeouts[] = $timeout;
			return ['code' => MigrationPlayLib::CODE_TIMEOUT, 'output' => "en cours\n"];
		};

		$unreadable = [MigrationPlayLib::VERDICT_UNREADABLE, MigrationPlayLib::getTimeoutControl(MigrationPlayLib::CONTROL_TIMEOUT)];
		$verdict = fn(array $control): array => [$control['verdict'], $control['message']];

		$this->assertEquals($unreadable, $verdict(MigrationPlayLib::control($witness, $name, 'dev', $stopped)), 'un contrôle php');
		$this->assertEquals($unreadable, $verdict(MigrationPlayLib::control($witness, $name, 'dev', $stopped, readOnly: TRUE)), 'en lecture seule');
		$this->assertEquals($unreadable, $verdict(MigrationPlayLib::control($reading, 'x', 'production', $stopped)), 'une lecture qui retient');
		$this->assertEquals(array_fill(0, 3, MigrationPlayLib::CONTROL_TIMEOUT), $timeouts, 'chaque contrôle part borné');

		foreach([FALSE, TRUE] as $constat) {
			$this->assertEquals('illisible', MigrationPlayLib::attemptDeclaration($witness, $name, 'dev', $blob, 'ordre', NULL, $stopped, constat: $constat)['refusal']['code']);
		}

		// Quand quelqu'un attend, la déclaration attend plus longtemps le même contrôle, que la borne arrête encore ;
		// la voie du terminal seule, sans personne, et un constat gardent la borne de tous
		$timeouts = [];
		$terminal = MigrationPlayLib::attemptDeclaration($witness, $name, 'dev', $blob, 'terminal', 'operateur', $stopped, attended: TRUE)['refusal'];

		$this->assertEquals(['illisible', 'Le contrôle de l\'étape, rejoué ici, ne rend aucun verdict, et la déclaration ne vaut pas à sa place. '.MigrationPlayLib::getTimeoutControl(MigrationPlayLib::CONTROL_TIMEOUT_TERMINAL)], [$terminal['code'], $terminal['message']], 'le message dit la borne du terminal');
		$this->assertTrue(str_contains($terminal['message'], ' '.MigrationPlayLib::CONTROL_TIMEOUT_TERMINAL.' secondes'), $terminal['message']);
		$this->assertEquals('illisible', MigrationPlayLib::attemptDeclaration($witness, $name, 'dev', $blob, 'terminal', 'operateur', $stopped)['refusal']['code']);
		$this->assertEquals('illisible', MigrationPlayLib::attemptDeclaration($witness, $name, 'dev', $blob, 'terminal', 'operateur', $stopped, constat: TRUE, attended: TRUE)['refusal']['code']);
		$this->assertEquals([MigrationPlayLib::CONTROL_TIMEOUT_TERMINAL, MigrationPlayLib::CONTROL_TIMEOUT, MigrationPlayLib::CONTROL_TIMEOUT], $timeouts, 'quand quelqu\'un attend, hors constat seulement');
		$this->assertTrue(MigrationPlayLib::CONTROL_TIMEOUT_TERMINAL > MigrationPlayLib::CONTROL_TIMEOUT);

		$this->assertEquals([], $this->getRows($name), 'ni déclaration ni constat');

		$played = MigrationPlayLib::play($witness, $name, 'dev', [], $stopped);

		$this->assertEquals([MigrationPlayLib::STATE_FAILED, FALSE, 'Le contrôle ne répond pas, rien n\'a été joué. '.MigrationPlayLib::getTimeoutControl(MigrationPlayLib::CONTROL_TIMEOUT)], [$played['state'], $played['launched'], $played['message']]);

		// Le secret que le bac à sable joue seul, par son bloc : la phrase nomme la copie quand le bloc l'a faite
		$secret = ['servers' => ['production', 'bac à sable']] + $this->getSteps('migrate-et-remplace')[1];
		$copy = MigrationPlayLib::BLOCK_COPIES.'/otf/secrets/secret-sandbox-20261129-030000-AbC123.c.php';
		$stopped = 'Le bloc n\'a pas rendu la main en '.MigrationPlayLib::BLOCK_TIMEOUT.' secondes et a été arrêté, avec ce qu\'il avait lancé';

		foreach([
			"VERDICT : ...\nCopie ".$copy.", droits 600, compte www-data\n" => $stopped.'. Le secret a pu être réécrit sans être relu, sa copie d\'avant est '.$copy.'.',
			"VERDICT : ...\n" => $stopped.', avant de copier le secret, qui n\'a pas été touché.',
		] as $output => $message) {

			$timeouts = [];

			$played = MigrationPlayLib::play($secret, 'x', 'bac à sable', [], fn(array $command): array => ['code' => 0, 'output' => "A JOUER\n"], runBlock: function(string $block, ?int $timeout = NULL) use (&$timeouts, $output): array {
				$timeouts[] = $timeout;
				return ['code' => MigrationPlayLib::CODE_TIMEOUT, 'output' => $output];
			});

			$this->assertEquals([MigrationPlayLib::BLOCK_TIMEOUT], $timeouts, 'le bloc part borné');
			$this->assertEquals([MigrationPlayLib::STATE_FAILED, TRUE, $message], [$played['state'], $played['launched'], $played['message']]);

		}

		// La ligne que stat imprime vraiment, avec le format du bloc, sur un fichier dont seul le chemin est ensuite remplacé
		$file = tempnam(sys_get_temp_dir(), 'copie');
		chmod($file, 0600);

		$formats = [];

		$played = MigrationPlayLib::play($secret, 'x', 'bac à sable', [], fn(array $command): array => ['code' => 0, 'output' => "A JOUER\n"], runBlock: function(string $block, ?int $timeout = NULL) use ($file, $copy, &$formats): array {

			preg_match_all("/ stat -c '([^']+)' \"\\\$COPIE\" /", $block, $match);
			$formats = $match[1];

			$line = MigrationPlayLib::runBlock('stat -c '.escapeshellarg($formats[0]).' '.escapeshellarg($file))['output'];

			return ['code' => MigrationPlayLib::CODE_TIMEOUT, 'output' => "VERDICT : ...\n".str_replace($file, $copy, $line)];

		});

		unlink($file);

		$this->assertEquals(1, count($formats), 'un seul stat dans le bloc');
		$this->assertEquals($stopped.'. Le secret a pu être réécrit sans être relu, sa copie d\'avant est '.$copy.'.', $played['message'], 'le format de stat du bloc');

	}

	// Vivant et non zombie : un processus que personne n'a encore attendu reste dans /proc
	private function isAlive(int $pid): bool {

		$deadline = hrtime(TRUE) + 2000000000;

		do {

			$stat = @file_get_contents('/proc/'.$pid.'/stat');

			if($stat === FALSE or preg_match('/\) Z /', $stat) === 1) {
				return FALSE;
			}

			usleep(50000);

		} while(hrtime(TRUE) < $deadline);

		return TRUE;

	}

	/**
	 * Lance la route dans un processus, comme `testRouteReadsAndRefuses()`, avec ce texte sur son entrée
	 * quand il y en a un.
	 *
	 * @return array{code: int, output: string}
	 */
	private function route(array $arguments, ?string $input = NULL): array {
		return MigrationPlayLib::run(['-e', LIME_ENV, 'data/migration', ...$arguments], $input);
	}

	private function getSteps(string $name): array {

		$reading = MigrationFormatLib::read(file_get_contents(self::CORPUS.'/'.$name.'.md'));

		$this->assertEquals([], $reading['refusals'], $name.' se lit sans refus');

		return $reading['steps'];

	}

}
?>
