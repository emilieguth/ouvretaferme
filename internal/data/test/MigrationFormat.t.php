<?php
namespace data;

/**
 * `MigrationFormatLib` lit chaque cas de `internal/data/test/migration-format/` comme `cas.json` le dit :
 * les étapes d'un cas valide, le code et la ligne de chaque refus d'un cas refusé. Le dossier est fait pour
 * être lu tel quel par un second lecteur, écrit dans un autre dépôt.
 *
 * Lancement : dev/test package=data file=MigrationFormat
 */
class MigrationFormatTest extends \Test {

	const CORPUS = __DIR__.'/migration-format';

	public function testReadsValidCases(): void {

		foreach($this->getCases()['valides'] as $name => $expected) {

			$reading = MigrationFormatLib::read($this->getContent($name));

			$this->assertEquals([], $reading['refusals'], $name.' ne porte aucun refus');
			$this->assertEquals($expected, array_map($this->summarize(...), $reading['steps']), $name.' rend ses étapes typées');

		}

	}

	public function testRefusesEachCaseAtItsLine(): void {

		foreach($this->getCases()['refuses'] as $name => $expected) {

			$refusals = MigrationFormatLib::read($this->getContent($name))['refusals'];

			$this->assertEquals($expected, array_map(fn(array $refusal) => ['code' => $refusal['code'], 'line' => $refusal['line']], $refusals), $name.' rend ses refus, chacun à sa ligne');

		}

	}

	/**
	 * Un cas sans attendu ne prouve rien, et un code de refus que le corpus ne provoque pas n'est éprouvé
	 * par aucun des deux lecteurs.
	 */
	public function testCorpusCoversEveryCaseAndEveryRefusal(): void {

		$cases = $this->getCases();
		$files = array_map(fn(string $file) => basename($file, '.md'), glob(self::CORPUS.'/*.md'));
		$declared = array_merge(array_keys($cases['valides']), array_keys($cases['refuses']));

		sort($files);
		sort($declared);

		$this->assertEquals($files, $declared, 'chaque .md du corpus a son attendu dans cas.json, et inversement');
		$this->assertEquals(MigrationFormatLib::FORMAT, $cases['format'], 'cas.json suit la forme que rend le lecteur');

		preg_match_all('/refuse\(\'([a-z-]+)\'/', file_get_contents(LIME_DIRECTORY.'/internal/data/lib/MigrationFormat.l.php'), $match);
		$codes = array_values(array_unique($match[1]));

		$provoked = [];

		foreach($cases['refuses'] as $refusals) {
			$provoked = array_merge($provoked, array_column($refusals, 'code'));
		}

		$this->assertTrue(count($codes) > 20, 'les codes de refus se lisent dans le source du lecteur');
		$this->assertEquals([], array_values(array_diff($codes, $provoked)), 'chaque code de refus est provoqué par un cas');

	}

	public function testTypesWhatAStepSays(): void {

		$steps = MigrationFormatLib::read($this->getContent('relecture-par-fichier'))['steps'];

		$this->assertEquals(['file=exemple/page/configure/relecture/2026-11-18-lot.json.gz', 'calls={appels}', 'deposit=1', 'write=1'], $steps[2]['arguments']);
		$this->assertEquals(['appels' => ['origin' => 'sortie', 'step' => 2, 'json' => 'toCall', 'pattern' => NULL, 'detail' => NULL]], $steps[2]['values']);
		$this->assertEquals(['value' => 'appels', 'operator' => '>', 'number' => 0], $steps[2]['condition']);
		$this->assertEquals(['kind' => 'json-positif', 'keys' => ['failed'], 'text' => NULL], $steps[2]['stop']);
		$this->assertEquals(['kind' => 'json-non-vide', 'keys' => ['unknown', 'declined', 'missing'], 'text' => NULL], $steps[1]['stop']);
		$this->assertEquals(['2026-11-18 08:00', '2026-11-25 10:15'], [$steps[1]['notBefore'], $steps[1]['notAfter']]);
		$this->assertEquals(NULL, $steps[2]['irreversible'], '« non » ne dit rien qui se perde');
		$this->assertTrue(str_starts_with($steps[2]['otherwise'], 'le passage ne se joue pas'), 'la phrase de Sinon est gardée');

		$steps = MigrationFormatLib::read($this->getContent('compte-lecture'))['steps'];

		$this->assertEquals(['mode' => 'liste', 'names' => ['tilleul', 'chene', 'erable', 'frene'], 'detail' => NULL], $steps[2]['posts']);
		$this->assertEquals(['mode' => 'un', 'names' => [], 'detail' => 'celui de l\'étape 10'], $steps[10]['posts']);
		$this->assertEquals([7], $steps[9]['after'], 'Après nomme l\'étape suivie');
		$this->assertEquals([10], $steps[10]['after'], 'sans Après, l\'étape précédente');
		$this->assertEquals('root', $steps[3]['account']);
		$this->assertEquals('bloc', $steps[3]['back']);
		$this->assertEquals(['jouer', 'controle', 'retour'], array_column($steps[3]['blocks'], 'role'));
		$this->assertEquals('DROP USER \'lecture\'@\'localhost\';', $steps[3]['blocks'][2]['code'], 'le code d\'un bloc est rendu tel qu\'il est écrit');
		$this->assertEquals(['origin' => 'comme', 'step' => 4, 'json' => NULL, 'pattern' => NULL, 'detail' => NULL], $steps[4]['values']['motDePasse']);

		$this->assertEquals([TRUE, TRUE], array_column(MigrationFormatLib::read($this->getContent('derniere-ligne'))['steps'], 'blocking'), 'une étape est bloquante tant qu\'elle ne dit pas « Bloquant : non »');

		$steps = MigrationFormatLib::read($this->getContent('ecart'))['steps'];

		$this->assertEquals([FALSE, 'Durées rendues : OUI'], [$steps[0]['blocking'], $steps[0]['expected']]);

		$steps = MigrationFormatLib::read($this->getContent('chaque-poste'))['steps'];

		$this->assertEquals(['mode' => 'tous', 'names' => [], 'detail' => NULL], $steps[0]['posts'], '« tous » dit chaque poste sans en nommer aucun');

		foreach($steps as $step) {

			$controlled = array_any($step['blocks'], fn(array $block) => $block['role'] === 'controle' and $block['language'] === 'bash');

			$this->assertEquals($step['writes'], $controlled, 'l\'étape '.$step['number'].' de ce fichier porte un contrôle bash quand elle écrit sur un poste, et n\'en porte pas sinon');

		}

		// Le même fichier sans le contrôle de son étape 2 : un seul refus, à la ligne de l'étape.
		$content = $this->getContent('chaque-poste');
		$without = preg_replace('/```bash controle\nphp -m[^`]*```\n\n/', '', $content, count: $count);

		$this->assertEquals(1, $count, 'le contrôle de l\'étape 2 est retiré');
		$this->assertEquals(
			[['code' => 'controle-poste', 'line' => array_search('## Étape 2 · Le paquet qui manque à deux postes', explode("\n", $content), TRUE) + 1, 'step' => 2]],
			array_map(fn(array $refusal) => array_diff_key($refusal, ['message' => NULL]), MigrationFormatLib::read($without)['refusals'])
		);

		$steps = MigrationFormatLib::read($this->getContent('jouable-en-dev'))['steps'];

		$this->assertEquals('les relectures d\'avant sont remplacées.', $steps[2]['irreversible']);
		$this->assertTrue($steps[2]['permanent']);
		$this->assertFalse($steps[2]['alone'], 'une étape qui détruit ne se joue pas sans personne');

	}

	/**
	 * La date du titre décide du contrôle exigé : le lecteur ne connait que le texte, pas le nom du fichier.
	 */
	public function testReadsReplacesAndTheDateOfTheTitle(): void {

		$steps = MigrationFormatLib::read($this->getContent('migrate-et-remplace'))['steps'];

		$this->assertEquals(['controle'], array_column($steps[0]['blocks'], 'role'), 'une étape migrate ne porte pas de bloc jouer');
		$this->assertEquals([
			['from' => '\user\HelpSetting::$firstApiKey', 'to' => '\user\FirstSetting::$apiKey'],
			['from' => '\user\HelpSetting::$secondApiKey', 'to' => '\user\SecondSetting::$apiKey'],
			['from' => '\user\HelpSetting::setThirdApiKey()', 'to' => '\user\ThirdSetting::setApiKey()'],
		], $steps[1]['replaces'], 'chaque clé Remplace dans son ordre, la seconde poursuivie en retrait, la troisième sur une méthode');
		$this->assertEquals([[], TRUE], [$steps[2]['replaces'], $steps[2]['controlled']]);
		$this->assertEquals(['8.4', '1'], [$steps[3]['expected'], $steps[4]['expected']], 'la clé Attendu d\'une étape système ou mysql est la ligne comparée');

		$content = $this->getContent('refus-controle-date');
		$before = str_replace('# 2026-11-28 · ', '# 2026-11-27 · ', $content, $count);

		$this->assertEquals(1, $count);
		$this->assertEquals([], MigrationFormatLib::read($before)['refusals'], 'un fichier daté d\'avant se lit comme il a été écrit');
		$this->assertEquals([FALSE], array_values(array_unique(array_column(MigrationFormatLib::read($before)['steps'], 'controlled'))));
		$this->assertEquals([], MigrationFormatLib::read(preg_replace('/^# 2026-11-28 · /', '# ', $content))['refusals'], 'un titre sans date ne fait rien exiger');
		$this->assertEquals([], MigrationFormatLib::read("\n".$content)['refusals'], 'la date se lit sur la première ligne seule');

	}

	/**
	 * La démo et le bac à sable ne reçoivent par une étape partagée avec un autre serveur qu'un changement de
	 * propriété, à partir du `SEPARATED_SINCE` (décidé le 2026-11-28) : un fichier d'avant se lit comme il a été écrit.
	 */
	public function testSeparatesTheSecretOfTheSandboxFromTheDate(): void {

		$content = $this->getContent('refus-secret-bac-a-sable');
		$before = str_replace('# 2026-11-28 · ', '# 2026-11-27 · ', $content, $count);

		$this->assertEquals(1, $count);
		$this->assertEquals(['valeur-inutilisee'], array_column(MigrationFormatLib::read($before)['refusals'], 'code'), 'un fichier daté d\'avant se lit comme il a été écrit');
		$this->assertEquals(['valeur-inutilisee'], array_column(MigrationFormatLib::read(preg_replace('/^# 2026-11-28 · /', '# ', $content))['refusals'], 'code'), 'un titre sans date ne fait rien exiger');

		// Chaque serveur seul, et chaque paire, pour l'étape qui ajoute une ligne
		foreach([
			'production' => [],
			'démo' => [],
			'bac à sable' => [],
			'démo, bac à sable' => [],
			'production, dev' => [],
			'dev, bac à sable' => ['secret-bac-a-sable'],
			'production, démo' => ['secret-bac-a-sable'],
		] as $servers => $expected) {

			$step = preg_replace('/^- Serveurs : production, bac à sable$/m', '- Serveurs : '.$servers, $content, 1);

			$this->assertEquals($expected, array_values(array_filter(array_column(array_filter(MigrationFormatLib::read($step)['refusals'], fn(array $refusal) => $refusal['step'] === 1), 'code'))), $servers);

		}

		// Une ligne ajoutée reste refusée quand sa valeur ne se saisit pas
		$started = str_replace('- Valeur apiKey : saisie, la clé que le tableau de bord du service donne', '- Valeur apiKey : début du déroulé', $content, $count);

		$this->assertEquals(2, $count);
		$this->assertFalse(in_array('secret-bac-a-sable', array_column(array_filter(MigrationFormatLib::read(str_replace('- Valeur newKey : saisie, la clé que le tableau de bord du service donne', '- Valeur newKey : début du déroulé', $content))['refusals'], fn(array $refusal) => $refusal['step'] === 2), 'code'), TRUE), 'un remplacement dont la valeur ne se saisit pas passe');
		$this->assertTrue(in_array('secret-bac-a-sable', array_column(array_filter(MigrationFormatLib::read($started)['refusals'], fn(array $refusal) => $refusal['step'] === 1), 'code'), TRUE), 'sans Remplace, même sans valeur saisie');

	}

	public function testReadsContinuedValuesAndBothLineEndings(): void {

		$content = "# x\n\n## Étape 1 · La lecture\n\n- Nature : geste\n- Serveurs : poste\n- Postes : tous\n- Moment : après le code\n- Écrit : non\n- Lire avant : une phrase\n  qui se poursuit.\n";

		$reading = MigrationFormatLib::read($content);

		$this->assertEquals([], $reading['refusals']);
		$this->assertEquals('une phrase qui se poursuit.', $reading['steps'][0]['readBefore'], 'une valeur se poursuit en retrait');
		$this->assertEquals($reading, MigrationFormatLib::read(str_replace("\n", "\r\n", $content)), 'les fins de ligne de Windows se lisent pareil');

		$content = "# x\n\n## Étape 1 · La reprise\n\n- Nature : php\n- Serveurs : dev\n- Moment : après le code\n- Écrit : oui\n- Irréversible : non\n- Retour : aucun.\n\n```php controle\necho 'DEJA JOUEE', 'A JOUER';\n```\n\n```php jouer\necho 1;\n```\n";

		$this->assertTrue(MigrationFormatLib::read($content)['steps'][0]['alone']);
		$this->assertFalse(MigrationFormatLib::read(str_replace('- Écrit : oui', "- Lire avant : prévenir l'équipe.\n- Écrit : oui", $content))['steps'][0]['alone'], 'ce qu\'un humain doit lire d\'abord ne se joue pas sans lui');

		$this->assertTrue(MigrationFormatLib::isStepped($content));
		$this->assertFalse(MigrationFormatLib::isStepped($this->getContent('refus-aucune-etape')), 'un fichier du format d\'avant n\'est pas à étapes');
		$this->assertFalse(MigrationFormatLib::isStepped("# x\n\n## Jouer\n\n````markdown\n## Étape 1 · Un exemple cité\n\n```php jouer\necho 1;\n```\n````\n"), 'un titre d\'étape cité dans un bloc n\'en est pas un');
		$this->assertFalse(MigrationFormatLib::isStepped("# x\n\nOn écrit ## Étape 1 · en tête de ligne.\n  ## Étape 1 · En retrait\n"), 'ni un titre écrit ailleurs qu\'au bord de la ligne');
		$this->assertTrue(MigrationFormatLib::isStepped("# x\n\n```bash\necho 1\n```\n\n## Étape 1 · Après un bloc fermé\n"));

	}

	/**
	 * Le 2026-11-26, une étape php qui imprimait 0 sous « - Attendu : `0` » a rendu un échec en production : la
	 * ligne attendue gardait ses accents graves.
	 */
	public function testReadsAnExpectedLineWrittenAsCode(): void {

		$content = "# x\n\n## Étape 1 · Le compte\n\n- Nature : php\n- Serveurs : production\n- Moment : avant le code\n- Écrit : non\n- Attendu : `0`\n\n```php jouer\necho 0;\n```\n";
		$expected = fn(string $value) => MigrationFormatLib::read(str_replace('`0`', $value, $content));

		$this->assertEquals([], $expected('`0`')['refusals']);
		$this->assertEquals('0', $expected('`0`')['steps'][0]['expected'], 'les accents graves qui entourent la valeur ne font pas partie de la ligne');
		$this->assertEquals('0', $expected('0')['steps'][0]['expected'], 'une valeur nue est gardée telle quelle');

		foreach(['`0` ou `1`', '`0` lignes', 'le compte `0`', '`0 ` 1`', '``', '`0'] as $value) {

			$reading = $expected($value);

			$this->assertEquals([['code' => 'valeur-de-cle', 'line' => 9]], array_map(fn(array $refusal) => ['code' => $refusal['code'], 'line' => $refusal['line']], $reading['refusals']), '« '.$value.' » garde un accent grave, que la dernière ligne ne porterait pas');
			$this->assertEquals(NULL, $reading['steps'][0]['expected']);

		}

		foreach(['` `', '`0 `', '`0  `'] as $value) {
			$this->assertEquals(['valeur-de-cle'], array_column($expected($value)['refusals'], 'code'), '« '.$value.' » finit par une espace, que la dernière ligne perd');
		}

		$configure = str_replace(["- Nature : php\n", "\n```php jouer\necho 0;\n```\n"], ["- Nature : configure\n- Route : exemple/configure/compte\n", ''], $content);

		$this->assertEquals('0', MigrationFormatLib::read($configure)['steps'][0]['expected']);
		$this->assertEquals(['valeur-de-cle'], array_column(MigrationFormatLib::read(str_replace('`0`', '`0` ou `1`', $configure))['refusals'], 'code'), 'une étape configure se compare aussi');

		// Une commande système se lit par une personne : la phrase garde son code, et seule une valeur entière perd ses accents graves
		$system = "# x\n\n## Étape 1 · Le compte\n\n- Nature : système\n- Serveurs : production\n- Compte : root\n- Moment : avant le code\n- Écrit : non\n- Attendu : `www-data` et des droits qui finissent par 0, puis `0`\n\n```bash jouer\nstat -c %U /var/www\n```\n";

		$this->assertEquals([], MigrationFormatLib::read($system)['refusals']);
		$this->assertEquals('`www-data` et des droits qui finissent par 0, puis `0`', MigrationFormatLib::read($system)['steps'][0]['expected']);
		$this->assertEquals('0', MigrationFormatLib::read(str_replace('`www-data` et des droits qui finissent par 0, puis `0`', '`0`', $system))['steps'][0]['expected']);

		$steps = MigrationFormatLib::read($this->getContent('compte-lecture'))['steps'];

		$this->assertEquals('`USAGE` et les deux `SELECT` de base, rien d\'autre', $steps[3]['expected'],'ce que rend un contrôle sql se lit par une personne, son code compris');

	}

	/**
	 * Une route nomme son action comme une ligne de crontab, une valeur d'argument porte une espace entre
	 * guillemets droits, et une valeur peut venir du début du déroulé. Rien d'autre ne s'ouvre : ce qu'un shell
	 * lirait autrement qu'une valeur reste refusé, et aucun retour à la ligne n'atteint un argument.
	 */
	public function testReadsARouteActionQuotedArgumentsAndTheRunStart(): void {

		$steps = MigrationFormatLib::read($this->getContent('route-action-et-guillemets'))['steps'];

		$this->assertEquals('exemple/configure/relecture:test', $steps[0]['route']);
		$this->assertEquals(['write=1', 'before={debut}', 'label=deux mots, sans guillemet', 'vide='], $steps[0]['arguments'], 'chaque argument perd ses guillemets, comme sous un shell');
		$this->assertEquals(['debut' => ['origin' => 'debut', 'step' => NULL, 'json' => NULL, 'pattern' => NULL, 'detail' => NULL]], $steps[0]['values']);
		$this->assertTrue($steps[0]['alone'], 'l\'heure du déroulé ne demande personne');
		$this->assertFalse($steps[2]['alone'], 'une valeur saisie, si');

		$conditioned = MigrationFormatLib::read("# x\n\n## Étape 1 · La relecture\n\n- Nature : configure\n- Route : exemple/configure/relecture:test\n- Arguments : before={debut}\n- Valeur debut : début du déroulé\n- Si : debut > 0\n- Sinon : rien ne se joue.\n- Serveurs : production\n- Moment : après le code\n- Écrit : oui\n- Irréversible : non\n- Retour : aucun.\n\n```php controle\necho \\user\\User::model()->whereId(0)->exists() ? 'DEJA JOUEE' : 'A JOUER';\necho \"\\n\";\n```\n");

		$this->assertEquals([['valeur-de-cle', 9]], array_map(fn(array $refusal) => [$refusal['code'], $refusal['line']], $conditioned['refusals']), 'une condition ne compare pas l\'heure du déroulé à un nombre');

		// Reprise d'une étape à l'autre, l'heure ne se jouerait jamais : `play=1` ne la reçoit que par `start=`
		$step = fn(int $number, string $origin) => "## Étape ".$number." · La relecture\n\n- Nature : configure\n- Route : exemple/configure/relecture\n- Arguments : before={debut}\n- Valeur debut : ".$origin."\n- Serveurs : production\n- Moment : après le code\n- Écrit : non\n\n";
		$copied = MigrationFormatLib::read("# x\n\n".$step(1, 'début du déroulé').$step(2, 'comme à l\'étape 1'));

		$this->assertEquals([['valeur-etape', 18]], array_map(fn(array $refusal) => [$refusal['code'], $refusal['line']], $copied['refusals']), 'l\'heure du déroulé ne vient pas d\'une autre étape');
		$this->assertEquals([], MigrationFormatLib::read("# x\n\n".$step(1, 'saisie, au clavier').$step(2, 'comme à l\'étape 1'))['refusals'], 'une valeur saisie, si');

		$content = "# x\n\n## Étape 1 · La relecture\n\n- Nature : configure\n- Route : exemple/configure/relecture\n- Arguments : ARGUMENTS\n- Serveurs : production\n- Moment : après le code\n- Écrit : non\n";
		$read = fn(string $arguments, string $route = 'exemple/configure/relecture') => MigrationFormatLib::read(str_replace(['ARGUMENTS', 'exemple/configure/relecture'], [$arguments, $route], $content));

		// Une suite de ligne se joint par une espace : entre deux arguments, elle ne change rien, dans une valeur, elle la changerait
		$continued = $read("x=\"a b\"\n  y=1 z=\"c\"\n  w=2");

		$this->assertEquals([], $continued['refusals']);
		$this->assertEquals(['x=a b', 'y=1', 'z=c', 'w=2'], $continued['steps'][0]['arguments']);

		foreach(["x=\"a\n  b\" y=1", "y=1 x=\"a b\" z=\"c\n  d\"", "x=\"\n  a\""] as $arguments) {

			$split = $read($arguments);

			$this->assertEquals([['valeur-de-cle', 7]], array_map(fn(array $refusal) => [$refusal['code'], $refusal['line']], $split['refusals']), json_encode($arguments).' coupe une valeur entre guillemets');
			$this->assertTrue(str_contains($split['refusals'][0]['message'], 'l\'étape 1 '), 'le refus nomme l\'étape');
			$this->assertEquals([], $split['steps'][0]['arguments']);

		}

		foreach(['x=1', 'x="a b"', 'x="" y=', 'x="a,b:c@d/e+f=g-h_i.j"'] as $arguments) {
			$this->assertEquals([], array_column($read($arguments)['refusals'], 'code'), $arguments.' se lit');
		}

		$hostile = [
			'x="a"; touch /tmp/x; ""', 'x="$(id)"', 'x=$(id)', 'x="`id`"', 'x=`id`', "x=\"a\tb\"", "x=\"a\rb\"", "x=\"a\x00b\"", 'x="a\\" b"', 'x="a\\b"',
			'x="a b', 'x=a b"', 'x="a b"c', 'x="a b"y=1', 'x=""y=1', 'x=c"a b"', 'x=\'a b\'', 'x="a b"  y=1', 'x="a;b"', 'x="a|b"', 'x="a&b"', 'x="a>b"', 'x="a*b"', 'x="~"', 'x="é"', "x=\"a\u{00A0}b\"",
			'"x"=1', 'x ="a"', '-e=prod', 'x="{v"',
		];

		foreach($hostile as $arguments) {

			$reading = $read($arguments);

			$this->assertEquals(['valeur-de-cle'], array_column($reading['refusals'], 'code'), json_encode($arguments).' est refusé');
			$this->assertEquals([], $reading['steps'][0]['arguments']);

		}

		foreach(['exemple/configure/relecture:test', 'exemple/configure/a/b:Test2'] as $route) {
			$this->assertEquals($route, $read('x=1', $route)['steps'][0]['route']);
		}

		foreach(['exemple/configure/relecture:', 'exemple/configure/relecture:a:b', 'exemple/configure/relecture:a-b', 'exemple/configure/relecture:a b', 'exemple/configure/relecture:$(id)', 'exemple/configure:test', 'exemple/configure/relecture;id', 'exemple/configure/relecture:é'] as $route) {
			$this->assertEquals(['valeur-de-cle'], array_column($read('x=1', $route)['refusals'], 'code'), json_encode($route).' n\'est pas une route');
		}

		$origin = fn(string $origin) => array_column(MigrationFormatLib::read("# x\n\n## Étape 1 · La lecture\n\n- Nature : php\n- Serveurs : production\n- Moment : après le code\n- Écrit : non\n- Valeur v : ".$origin."\n\n```php jouer\necho '{v}';\n```\n")['refusals'], 'code');

		$this->assertEquals([], $origin('début du déroulé'));

		foreach(['début du déroulé, à la main', 'Début du déroulé', 'debut du deroule', 'le début du déroulé'] as $text) {
			$this->assertEquals(['valeur-origine'], $origin($text), json_encode($text).' n\'est pas l\'origine');
		}

	}

	private function summarize(array $step): array {

		return [
			'number' => $step['number'],
			'nature' => $step['nature'],
			'servers' => $step['servers'],
			'posts' => $step['posts']['mode'] ?? NULL,
			'moment' => $step['moment'],
			'writes' => $step['writes'],
			'alone' => $step['alone'],
		];

	}

	private function getCases(): array {
		return json_decode(file_get_contents(self::CORPUS.'/cas.json'), TRUE);
	}

	private function getContent(string $name): string {
		return file_get_contents(self::CORPUS.'/'.$name.'.md');
	}

}
?>
