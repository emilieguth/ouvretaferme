<?php
namespace data;

/**
 * La dernière ligne de chaque commande qu'une personne lance sur un serveur : `REUSSI : <ce qui est fait>` en 0,
 * `EN ATTENTE : <le geste attendu>. Suite : <commande>` en 2, `ECHEC : <ce qui manque>. Suite : <commande>` en 1,
 * et un refus, qui n'a rien lancé, en `ECHEC : rien n'a été lancé, <raison>. Suite : <commande>`, en 2 pour
 * `data/migration`, dont c'est le code de refus. Rien ne s'imprime après elle. Celle qui la lit, au terminal ou
 * dans la sortie d'un ordre, sait ce qui s'est passé et ce qu'elle tape ensuite, sans relire ce qui précède.
 *
 * Chaque commande est jouée ici dans chacun de ses cas :
 *
 * - **`data/migration`** sur le corpus, la machine de l'étape témoin dans un dossier temporaire à part : chaque
 *   mode, et chaque verdict et chaque état qui donnent son code à la sortie (`derniere-ligne.md` porte l'arrêt
 *   et le contrôle illisible, `ecart.md` l'écart d'une lecture non bloquante), une déclaration réussie sur un fichier posé dans `migration/` et une refusée.
 *   `format=json` ne porte pas la ligne : sa sortie reste une réponse ;
 * - **`data/upgrade`** : une lecture à blanc, un script qui n'existe pas, un script daté de 2099 posé le temps du
 *   test dans `internal/data/migration/`. La commande ne refuse rien : un mauvais argument est un échec ;
 * - **`mycelium/deploy`**, refusé sans sha hors d'un terminal, et **l'exécutant de Mycelium** sans son `run.json`.
 *   Ses autres cas, lancement, attente sur un arrêt, échec d'un palier, refus d'un déroulé non clos, demandent un
 *   clone : `Executor.t.php` les joue, et son `executor()` vérifie la paire à chaque appel. La copie publique du
 *   dépôt n'a pas le package mycelium : ces deux cas n'y ont rien à lancer.
 *
 * `deploy/self` de Mycelium a son jumeau, `main/data/test/CommandEnd.t.php` de Mycelium. Les routes de
 * `page/configure/` ne portent pas la ligne.
 */
class CommandEndTest extends \Test {

	// Les paires admises : le mot de la dernière ligne et son code, un refus de `data/migration` en 2
	const PAIRS = [
		'REUSSI' => [0],
		'EN ATTENTE' => [2],
		'ECHEC' => [1],
	];
	const REFUSED = 2;

	const LINE = '/^(REUSSI|ECHEC|EN ATTENTE) : .+$/D';
	const NOTHING = 'ECHEC : rien n\'a été lancé, ';

	const WAITING = '2099-12-31-essai-derniere-ligne';
	const DECLARED = '2099-12-31-zz-essai-declaration';

	private string $temporary = '';

	public function setUp(): void {

		$this->temporary = sys_get_temp_dir().'/otf-derniere-ligne-'.bin2hex(random_bytes(4));
		mkdir($this->temporary);

	}

	// Le dossier entier : Lime y pose aussi ce que les commandes lancées écrivent dans le dossier temporaire
	public function tearDown(): void {

		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->temporary, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

		foreach($files as $file) {

			if($file->isDir() and $file->isLink() === FALSE) {
				rmdir($file->getPathname());
			} else {
				unlink($file->getPathname());
			}

		}

		rmdir($this->temporary);

	}

	public function testDataMigration(): void {

		$route = ['data/migration', 'file=jouable-en-dev', 'corpus=1'];

		$this->assertCase('REUSSI', 0, $this->run($route), 'un fichier lu');
		$this->assertCase('REUSSI', 0, $this->run([...$route, 'step=1', 'show=1']), 'des commandes montrées');
		$this->assertCase('REUSSI', 0, $this->run([...$route, 'plan=1']), 'un plan rendu');
		$this->assertCase('EN ATTENTE', 2, $this->run([...$route, 'check=1']), 'une étape à jouer');
		$this->assertCase('REUSSI', 0, $this->run([...$route, 'step=1', 'play=1']), 'une étape jouée');

		// Un dossier à la place du témoin : l'étape le pose sans erreur, son contrôle ne le trouve pas
		unlink($this->temporary.'/otf-migration-format-temoin');
		mkdir($this->temporary.'/otf-migration-format-temoin');
		$this->assertCase('ECHEC', 1, $this->run([...$route, 'step=1', 'play=1']), 'un jeu qui ne bascule pas son contrôle');

		// Une étape mysql n'a pas de contrôle que Lime joue, une sortie qui remplit sa condition d'arrêt, un contrôle sorti en erreur
		$this->assertCase('EN ATTENTE', 2, $this->run(['data/migration', 'file=compte-lecture', 'corpus=1', 'step=4', 'check=1']), 'une étape sans contrôle');
		$this->assertCase('EN ATTENTE', 2, $this->run(['data/migration', 'file=derniere-ligne', 'corpus=1', 'step=1', 'play=1']), 'une étape arrêtée');
		$this->assertCase('ECHEC', 1, $this->run(['data/migration', 'file=derniere-ligne', 'corpus=1', 'step=2', 'check=1']), 'un contrôle illisible');

		// Une lecture non bloquante qui ne rend pas sa clé « Attendu » laisse jouer la suite, et ne finit pas sur une réussite
		$gap = $this->run(['data/migration', 'file=ecart', 'corpus=1', 'step=1', 'play=1']);
		$this->assertCase('ECHEC', 1, $gap, 'un résultat inattendu');
		$this->assertEquals('ECHEC : étape 1 de ecart, ecart, résultat inattendu. Suite : php framework/lime.php -e '.LIME_ENV.' data/migration file=ecart corpus=1 step=1 show=1', $this->getLast($gap['output']));

		$refusals = [
			'un fichier inconnu' => ['data/migration', 'file=inconnu', 'corpus=1'],
			'une déclaration sur le corpus' => [...$route, 'step=2', 'declare=1'],
		];

		foreach($refusals as $case => $arguments) {

			$refused = $this->run($arguments);

			$this->assertCase('ECHEC', self::REFUSED, $refused, $case);
			$this->assertTrue(str_starts_with($this->getLast($refused['output']), self::NOTHING), $case.', un refus dit qu\'il n\'a rien lancé : '.$refused['output']);

		}

		$json = $this->run([...$route, 'check=1', 'format=json']);
		$this->assertTrue(is_array(json_decode($json['output'], TRUE)), 'format=json rend sa réponse seule : '.$json['output']);

	}

	/**
	 * Une déclaration ne se joue que sur un fichier de `migration/`, posé là le temps de la commande, et la ligne
	 * qu'elle écrit dans la table de la dev est retirée ensuite.
	 */
	public function testDataMigrationDeclare(): void {

		$file = LIME_DIRECTORY.'/migration/'.self::DECLARED.'.md';

		file_put_contents($file, '# 2099-12-31 · Une étape déclarée faite

- Chantier : exemple, lot E3
- Base : aucune
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

Posé le temps de `CommandEnd.t.php` : une étape mysql, dont le contrôle sql ne se lance que dans un terminal, se déclare faite derrière son bloc.

## Étape 1 · Une écriture à la main

- Nature : mysql
- Serveurs : dev
- Compte : root
- Moment : hors mise en production
- Écrit : oui
- Irréversible : non
- Retour : aucun.
- Attendu : 1

```sql jouer
SELECT 1;
```

```sql controle
SELECT 1;
```
');

		try {
			// Sur parole, le contrôle sql que seul le bloc relit refuse la déclaration ; derrière le bloc, `relu=1` l'inscrit
			$refused = $this->run(['data/migration', 'file='.self::DECLARED, 'step=1', 'declare=1', 'way=terminal', 'account=essai']);
			$declared = $this->run(['data/migration', 'file='.self::DECLARED, 'step=1', 'declare=1', 'relu=1', 'way=terminal', 'account=essai']);
		} finally {
			unlink($file);
			\migration\HistoryLib::deleteStep('dev', self::DECLARED, 1);
		}

		$this->assertCase('ECHEC', self::REFUSED, $refused, 'une étape déclarée sur parole');
		$this->assertTrue(str_starts_with($this->getLast($refused['output']), self::NOTHING) and str_contains($this->getLast($refused['output']), '(compte)'), $refused['output']);
		$this->assertCase('REUSSI', 0, $declared, 'une étape déclarée');
		$this->assertTrue(str_starts_with($this->getLast($declared['output']), 'REUSSI : étape 1 de '.self::DECLARED.', déclarée, terminal essai, empreinte '), $declared['output']);

	}

	public function testDataUpgrade(): void {

		$this->assertCase('REUSSI', 0, $this->run(['data/upgrade', 'dry=1', 'only=2026-10-27-plancher']), 'une lecture à blanc');
		$this->assertCase('ECHEC', 1, $this->run(['data/upgrade', 'dry=1', 'only='.self::WAITING]), 'un script qui n\'existe pas');

		$directory = LIME_DIRECTORY.'/internal/data/migration';
		$created = (is_dir($directory) === FALSE);

		if($created) {
			mkdir($directory);
		}

		file_put_contents($directory.'/'.self::WAITING.'.php', '<?php
return new class extends \data\UpgradeLib {
	const NOT_BEFORE = \'2099-12-31 00:00\';
	public function check(): bool { return FALSE; }
	public function run(): void {}
};
');

		try {
			$waiting = $this->run(['data/upgrade', 'dry=1', 'only='.self::WAITING]);
		} finally {

			unlink($directory.'/'.self::WAITING.'.php');

			if($created and glob($directory.'/*') === []) {
				rmdir($directory);
			}

		}

		$this->assertCase('EN ATTENTE', 2, $waiting, 'un script daté');

	}

	public function testDeploy(): void {

		if(\Package::exists('mycelium') === FALSE) {
			$this->assertFalse(is_file(LIME_DIRECTORY.'/internal/mycelium/page/deploy.p.php'), 'sans le package mycelium, la commande mycelium/deploy n\'existe pas');
			return;
		}

		$refused = $this->run(['mycelium/deploy']);

		$this->assertCase('ECHEC', 1, $refused, 'un lancement sans sha hors d\'un terminal');
		$this->assertEquals(self::NOTHING.'sans sha, la commande se tape d\'un terminal, qui montre la cible et attend la confirmation. Suite : php framework/lime.php -e '.LIME_ENV.' mycelium/deploy', $this->getLast($refused['output']));

	}

	public function testExecutorWithoutItsRun(): void {

		if(\Package::exists('mycelium') === FALSE) {
			$this->assertFalse(is_file(LIME_DIRECTORY.'/internal/mycelium/lib/Executor.l.php'), 'sans le package mycelium, pas d\'exécutant à éprouver');
			return;
		}

		copy(LIME_DIRECTORY.'/internal/mycelium/lib/Executor.l.php', $this->temporary.'/executor.php');

		try {
			$refused = $this->command([PHP_BINARY, $this->temporary.'/executor.php', 'etat']);
		} finally {
			unlink($this->temporary.'/executor.php');
		}

		$this->assertCase('ECHEC', 1, $refused, 'une copie sans run.json');
		$this->assertTrue(str_starts_with($this->getLast($refused['output']), self::NOTHING), $refused['output']);

	}

	/**
	 * La dernière ligne et le code de sortie forment une paire admise, celle que le cas attend.
	 */
	private function assertCase(string $word, int $code, array $result, string $case): void {

		$last = $this->getLast($result['output']);

		$this->assertEquals(1, preg_match(self::LINE, $last, $match), $case.', dernière ligne : '.$last."\n".$result['output']);
		$this->assertEquals([$word, $code], [$match[1] ?? NULL, $result['code']], $case."\n".$result['output']);
		$this->assertTrue(in_array($result['code'], self::PAIRS[$word], TRUE) or ($word === 'ECHEC' and $result['code'] === self::REFUSED and str_starts_with($last, self::NOTHING)), $case.', paire non admise : '.$result['code'].' sous '.$last);

	}

	private function run(array $arguments): array {
		return $this->command([PHP_BINARY, LIME_DIRECTORY.'/framework/lime.php', '-e', LIME_ENV, ...$arguments]);
	}

	/**
	 * @return array{code: int, output: string} la sortie seule, sans l'erreur, que la dernière ligne termine
	 */
	private function command(array $command): array {

		// L'erreur va à /dev/null : un tube lu après la sortie bloquerait le fils au-delà de 64 Ko
		$process = proc_open([...$command], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, LIME_DIRECTORY, ['TMPDIR' => $this->temporary] + getenv());

		$output = stream_get_contents($pipes[1]);

		fclose($pipes[1]);

		return ['code' => proc_close($process), 'output' => $output];

	}

	private function getLast(string $output): string {

		$lines = explode("\n", rtrim($output, "\n"));

		return end($lines);

	}

}
?>
