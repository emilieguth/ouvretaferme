<?php
namespace data;

/**
 * `data/upgrade` joue les scripts de `migration/` dans l'ordre de leur nom, saute ceux que la base porte
 * déjà, n'écrit rien à blanc et s'arrête sur un script qui ne s'installe pas.
 *
 * Les scripts du test ne touchent pas la base : un `ALTER` validerait la transaction du test. Ils lisent
 * et posent une marque dans un dossier temporaire, ce qui suffit à éprouver la suite, et rangent leur
 * passage dans un journal pour en lire l'ordre.
 *
 * Lancement : dev/test package=data file=Upgrade
 */
class UpgradeTest extends \dev\TransactionTest {

	const WAITING = '2099-12-31-essai-sortie-en-attente';

	private string $directory;

	public function testPlaysInNameOrderAndSkipsWhatIsDone(): void {

		$this->writeScript('2026-11-02-second');
		$this->writeScript('2026-11-01-premier');
		$this->writeScript('2026-11-03-troisieme', done: TRUE);

		$scripts = UpgradeLib::getScripts([$this->directory]);

		$this->assertEquals(['2026-11-01-premier', '2026-11-02-second', '2026-11-03-troisieme'], array_keys($scripts), 'rangés par nom, donc par date');

		$played = $this->play($scripts);

		$this->assertEquals(['2026-11-01-premier', '2026-11-02-second'], $played, 'le script déjà installé est sauté');
		$this->assertEquals(['2026-11-01-premier', '2026-11-02-second'], $this->getJournal(), 'joués dans l\'ordre');

		$this->assertEquals([], $this->play(UpgradeLib::getScripts([$this->directory])), 'rejouée, la suite ne joue plus rien');

	}

	public function testDryWritesNothing(): void {

		$this->writeScript('2026-11-01-premier');
		$this->writeScript('2026-11-02-second', done: TRUE);

		$this->assertEquals(['2026-11-01-premier'], $this->play(UpgradeLib::getScripts([$this->directory]), dry: TRUE), 'à blanc, elle dit ce qui reste à jouer');
		$this->assertEquals([], $this->getJournal(), 'sans rien jouer');

	}

	public function testStopsOnAScriptThatDoesNotInstall(): void {

		$this->writeScript('2026-11-01-rate', installs: FALSE);
		$this->writeScript('2026-11-02-suivant');

		try {
			$this->play(UpgradeLib::getScripts([$this->directory]));
			$this->assertFail('un script dont check() reste à FALSE doit arrêter la suite');
		} catch(\Exception $e) {
			$this->assertException($e, '2026-11-01-rate has run but check() still returns FALSE');
		}

		$this->assertEquals(['2026-11-01-rate'], $this->getJournal(), 'le suivant ne joue pas');

	}

	public function testRefusesAFileThatIsNoScript(): void {

		file_put_contents($this->directory.'/2026-11-01-vide.php', '<?php'."\n".'return 1;'."\n");

		try {
			UpgradeLib::getScripts([$this->directory]);
			$this->assertFail('un fichier qui ne rend pas de script doit lever');
		} catch(\Exception $e) {
			$this->assertException($e, '2026-11-01-vide.php must return an instance of \data\UpgradeLib');
		}

	}

	public function testAMissingDirectoryHoldsNoScript(): void {

		$this->assertEquals([], UpgradeLib::getScripts([$this->directory.'/absent']), 'une installation peut ne porter aucun script');
		$this->assertEquals([], UpgradeLib::getStates([$this->directory.'/absent']), 'ni aucun état à rendre');

	}

	public function testStatesPlayNothing(): void {

		$this->writeScript('2026-11-01-premier');
		$this->writeScript('2026-11-02-second', done: TRUE);

		$this->assertEquals([
			'2026-11-01-premier' => UpgradeLib::STATE_TO_PLAY,
			'2026-11-02-second' => UpgradeLib::STATE_DONE,
		], UpgradeLib::getStates([$this->directory]));

		$this->assertEquals([], $this->getJournal(), 'aucun run()');

	}

	public function testStatesKeepReadingAfterAScriptThatFails(): void {

		file_put_contents($this->directory.'/2026-11-01-rien.php', '<?php'."\n".'return 1;'."\n");
		file_put_contents($this->directory.'/2026-11-02-casse.php', '<?php'."\n".'return new class {'."\n");
		file_put_contents($this->directory.'/2026-11-03-leve.php', '<?php
return new class extends \data\UpgradeLib {
	public function check(): bool { throw new \Exception(\'valeur-a-ne-pas-rendre\'); }
	public function run(): void {}
};
');
		$this->writeScript('2026-11-04-suivant', done: TRUE);

		$this->assertEquals([
			'2026-11-01-rien' => UpgradeLib::STATE_UNREADABLE,
			'2026-11-02-casse' => UpgradeLib::STATE_UNREADABLE,
			'2026-11-03-leve' => UpgradeLib::STATE_UNREADABLE,
			'2026-11-04-suivant' => UpgradeLib::STATE_DONE,
		], UpgradeLib::getStates([$this->directory]), 'un nom et un état, jamais le texte de l\'exception');

	}

	public function testStatesSkipOnlyWhatProductionPlayedLongAgo(): void {

		$this->setClock('2026-12-31 12:00:00');

		$scripts = [
			'2026-11-01-ancien' => "# Titre\n\nEn production le 2026-11-30\n\n- Chantier : essai\n",
			'2026-11-02-ancien-en-gras' => "# Titre\n\n**En production le 2026-11-30**\n",
			'2026-11-03-trente-jours' => "# Titre\n\nEn production le 2026-12-01\n",
			'2026-11-04-recent' => "# Titre\n\nEn production le 2026-12-30\n",
			'2026-11-05-sans-date' => "# Titre\n\nEn production le mois dernier\n",
			'2026-11-06-en-prose' => "# Titre\n\nSa marque sera En production le 2026-11-30.\n",
		];

		foreach($scripts as $name => $documentation) {
			$this->writeScript($name);
			file_put_contents($this->directory.'/'.$name.'.md', $documentation);
		}

		$this->writeScript('2026-11-07-sans-fiche');

		$this->assertEquals([
			'2026-11-03-trente-jours' => UpgradeLib::STATE_TO_PLAY,
			'2026-11-04-recent' => UpgradeLib::STATE_TO_PLAY,
			'2026-11-05-sans-date' => UpgradeLib::STATE_TO_PLAY,
			'2026-11-06-en-prose' => UpgradeLib::STATE_TO_PLAY,
			'2026-11-07-sans-fiche' => UpgradeLib::STATE_TO_PLAY,
		], UpgradeLib::getStates([$this->directory]), 'seule une marque datée de plus de trente jours écarte un script');

		$this->assertEquals(7, count($this->play(UpgradeLib::getScripts([$this->directory]))), 'data/upgrade joue aussi ce que la production a joué : un dump peut être plus ancien');

	}

	public function testStatesNeverSayDoneOutOfTime(): void {

		$this->writeScript('2026-11-01-premier', done: TRUE);

		$this->assertEquals(['2026-11-01-premier' => UpgradeLib::STATE_UNREAD], UpgradeLib::getStates([$this->directory], 0));

	}

	public function testSortsAllDirectoriesTogether(): void {

		mkdir($this->directory.'/package');

		$this->writeScript('2026-11-02-ouvert');
		$this->writeScript('2026-11-01-ferme', directory: $this->directory.'/package');
		$this->writeScript('2026-11-03-ferme-suivant', directory: $this->directory.'/package');

		$directories = [$this->directory, $this->directory.'/package'];

		$this->assertEquals(['2026-11-01-ferme', '2026-11-02-ouvert', '2026-11-03-ferme-suivant'], array_keys(UpgradeLib::getScripts($directories)), 'rangés par nom quel que soit leur dossier, jamais bout à bout');
		$this->assertEquals(['2026-11-01-ferme', '2026-11-02-ouvert', '2026-11-03-ferme-suivant'], array_keys(UpgradeLib::getStates($directories)), 'les états aussi');
		$this->assertEquals(['2026-11-01-ferme', '2026-11-02-ouvert', '2026-11-03-ferme-suivant'], $this->play(UpgradeLib::getScripts($directories)), 'et joués dans cet ordre');

	}

	public function testRefusesANameInTwoDirectories(): void {

		mkdir($this->directory.'/package');

		$this->writeScript('2026-11-01-double');
		$this->writeScript('2026-11-01-double', directory: $this->directory.'/package');

		foreach(['getScripts', 'getStates'] as $method) {

			try {
				match($method) {
					'getScripts' => UpgradeLib::getScripts([$this->directory, $this->directory.'/package']),
					'getStates' => UpgradeLib::getStates([$this->directory, $this->directory.'/package']),
				};
				$this->assertFail($method.' doit lever sur un nom présent dans deux dossiers');
			} catch(\Exception $e) {
				$this->assertException($e, '2026-11-01-double is in two migration directories');
			}

		}

		$this->assertEquals([], $this->getJournal(), 'avant tout require');

	}

	public function testStatesReadNewestFirst(): void {

		$journal = var_export($this->directory.'/journal', TRUE);

		foreach(['2026-11-01-premier', '2026-11-02-second', '2026-11-03-troisieme'] as $name) {
			file_put_contents($this->directory.'/'.$name.'.php', '<?php
return new class extends \data\UpgradeLib {
	public function check(): bool { file_put_contents('.$journal.', '.var_export($name, TRUE).'."\n", FILE_APPEND); return TRUE; }
	public function run(): void {}
};
');
		}

		$this->assertEquals(['2026-11-01-premier', '2026-11-02-second', '2026-11-03-troisieme'], array_keys(UpgradeLib::getStates([$this->directory])), 'rendus rangés par nom');
		$this->assertEquals(['2026-11-03-troisieme', '2026-11-02-second', '2026-11-01-premier'], $this->getJournal(), 'lus du plus récent au plus ancien, pour que la borne laisse non_lu les plus anciens');

	}

	public function testStatesReadTheFloorFirst(): void {

		$journal = var_export($this->directory.'/journal', TRUE);

		foreach(['2026-10-27-plancher' => 'UpgradeFloorLib', '2026-11-01-premier' => 'UpgradeLib', '2026-11-02-second' => 'UpgradeLib'] as $name => $class) {
			file_put_contents($this->directory.'/'.$name.'.php', '<?php
return new class extends \data\\'.$class.' {
	public function check(): bool { file_put_contents('.$journal.', '.var_export($name, TRUE).'."\n", FILE_APPEND); return FALSE; }
	'.($class === 'UpgradeLib' ? 'public function run(): void {}' : '').'
};
');
		}

		$this->assertEquals([
			'2026-10-27-plancher' => UpgradeLib::STATE_BELOW_FLOOR,
			'2026-11-01-premier' => UpgradeLib::STATE_TO_PLAY,
			'2026-11-02-second' => UpgradeLib::STATE_TO_PLAY,
		], UpgradeLib::getStates([$this->directory]), 'rendus rangés par nom');

		$this->assertEquals(['2026-10-27-plancher', '2026-11-02-second', '2026-11-01-premier'], $this->getJournal(), 'le témoin d\'abord, puis du plus récent au plus ancien');

	}

	public function testFloorStopsEvenDry(): void {

		$this->writeFloor('2026-10-27-plancher', done: FALSE);
		$this->writeScript('2026-11-01-premier');

		foreach([FALSE, TRUE] as $dry) {

			try {
				$this->play(UpgradeLib::getScripts([$this->directory]), $dry);
				$this->assertFail('une base sous le plancher arrête la suite, dry='.var_export($dry, TRUE));
			} catch(\Exception $e) {
				$this->assertException($e, '2026-10-27-plancher : '.UpgradeFloorLib::MESSAGE);
			}

		}

		$this->assertEquals([], $this->getJournal(), 'rien ne se joue sous le plancher');
		$this->assertEquals(UpgradeLib::STATE_BELOW_FLOOR, UpgradeLib::getStates([$this->directory])['2026-10-27-plancher']);

		touch($this->directory.'/2026-10-27-plancher.done');

		$this->assertEquals(UpgradeLib::STATE_DONE, UpgradeLib::getStates([$this->directory])['2026-10-27-plancher']);
		$this->assertEquals(['2026-11-01-premier'], $this->play(UpgradeLib::getScripts([$this->directory])), 'au niveau du plancher, la suite se joue');

	}

	/**
	 * Un script dont la ligne `Avant :` ou `Après :` nomme le fichier d'une étape retenue attend, avec, de proche en
	 * proche, celui qui le nomme à son tour ; il est écarté de la suite, le témoin du plancher jamais. Sans étape
	 * retenue, rien n'attend.
	 */
	public function testAScriptThatAwaitsARetainedStepIsLeftToPlay(): void {

		$this->writeFloor('2026-10-27-plancher', done: TRUE);
		$this->writeScript('2026-11-01-premier');
		$this->writeScript('2026-11-02-second');
		$this->writeScript('2026-11-03-troisieme');
		$this->writeScript('2026-11-04-quatrieme');

		mkdir($this->directory.'/racine/migration', 0700, TRUE);
		file_put_contents($this->directory.'/racine/migration/2026-11-02-second.md', "# x\n\n- Avant : aucun.\n- Après : `2026-11-01-retenu.md`\n");
		file_put_contents($this->directory.'/racine/migration/2026-11-03-troisieme.md', "# x\n\n- Avant : la migration `2026-11-02-second`, dont il relit le\n  rangement.\n");
		file_put_contents($this->directory.'/racine/migration/2026-11-04-quatrieme.md', "# x\n\n- Avant : `2026-11-01-retenu-bis`.\n");

		$scripts = UpgradeLib::getScripts([$this->directory]);

		$awaiting = UpgradeLib::getAwaiting($scripts, ['2026-11-01-retenu'], $this->directory.'/racine');

		$this->assertEquals(['2026-11-02-second' => '2026-11-01-retenu', '2026-11-03-troisieme' => '2026-11-01-retenu'], $awaiting);
		$this->assertEquals([], UpgradeLib::getAwaiting($scripts, [], $this->directory.'/racine'), 'sans étape retenue');

		$this->assertEquals(['2026-11-01-premier', '2026-11-04-quatrieme'], $this->play(UpgradeLib::exclude($scripts, array_keys($awaiting))));
		$this->assertEquals(array_keys($scripts), array_keys(UpgradeLib::exclude($scripts, ['2026-10-27-plancher'])), 'le témoin ne s\'écarte pas');

		// `only=` sur un script qui attend finit en attente, dans la paire que tient CommandEndTest (sortie 2)
		$end = UpgradeLib::getAwaitingEnd('2026-11-02-second', '2026-11-01-retenu', 1);
		$this->assertEquals(1, preg_match(CommandEndTest::LINE, $end, $match), $end);
		$this->assertEquals(CommandEndTest::PAIRS['EN ATTENTE'], [UpgradeLib::EXIT_WAITING], $end);
		$this->assertEquals('EN ATTENTE', $match[1]);

	}

	public function testOnlyKeepsTheFloor(): void {

		$this->writeFloor('2026-10-27-plancher', done: FALSE);
		$this->writeScript('2026-11-01-premier');
		$this->writeScript('2026-11-02-second');

		$scripts = UpgradeLib::getScripts([$this->directory]);

		$this->assertEquals(['2026-10-27-plancher', '2026-11-02-second'], array_keys(UpgradeLib::restrict($scripts, '2026-11-02-second')), 'le témoin reste devant le script nommé');

		try {
			$this->play(UpgradeLib::restrict($scripts, '2026-11-02-second'));
			$this->assertFail('only= sous le plancher doit lever');
		} catch(\Exception $e) {
			$this->assertException($e, '2026-10-27-plancher : '.UpgradeFloorLib::MESSAGE);
		}

		$this->assertEquals([], $this->getJournal(), 'rien ne se joue sous le plancher, pas même le script nommé');

		try {
			UpgradeLib::restrict($scripts, '2026-11-03-absent');
			$this->assertFail('un nom inconnu doit lever');
		} catch(\Exception $e) {
			$this->assertException($e, 'No migration script 2026-11-03-absent.php');
		}

	}

	public function testIrreversibleWaitsForItsName(): void {

		$this->writeScript('2026-11-01-retrait', constants: 'const IRREVERSIBLE = \'La colonne part avec ses valeurs.\';');
		$this->writeScript('2026-11-02-suivant');

		$scripts = UpgradeLib::getScripts([$this->directory]);

		$this->assertEquals('La colonne part avec ses valeurs.', $scripts['2026-11-01-retrait']->getIrreversible());

		$this->assertEquals(['played' => [], 'waiting' => '2026-11-01-retrait', 'until' => NULL], $this->playGuarded($scripts), 'sans accept=, la suite attend');
		$this->assertEquals(['played' => [], 'waiting' => '2026-11-01-retrait', 'until' => NULL], $this->playGuarded($scripts, dry: TRUE), 'à blanc aussi');
		$this->assertEquals(['played' => [], 'waiting' => '2026-11-01-retrait', 'until' => NULL], $this->playGuarded(UpgradeLib::restrict($scripts, '2026-11-01-retrait')), 'only= ne contourne rien');
		$this->assertEquals(['played' => [], 'waiting' => '2026-11-01-retrait', 'until' => NULL], $this->playGuarded($scripts, accept: '2026-11-02-suivant'), 'accept= ne vaut que pour le script qu\'il nomme');
		$this->assertEquals([], $this->getJournal(), 'rien ne joue tant qu\'il attend');

		$this->assertEquals(['played' => ['2026-11-01-retrait', '2026-11-02-suivant'], 'waiting' => NULL], $this->playGuarded($scripts, accept: '2026-11-01-retrait'), 'accepté, il joue, et la suite avec lui');

	}

	public function testIrreversiblePlaysInDev(): void {

		$this->writeScript('2026-11-01-retrait', constants: 'const IRREVERSIBLE = \'La colonne part avec ses valeurs.\';');

		$this->assertEquals(['2026-11-01-retrait'], $this->play(UpgradeLib::getScripts([$this->directory])), 'la dev joue sans accept=');

	}

	public function testIrreversibleIsNotAskedOnTheSandbox(): void {

		$this->writeScript('2026-11-01-retrait', constants: 'const IRREVERSIBLE = \'La colonne part avec ses valeurs.\';');
		$this->writeScript('2026-11-02-suivant');

		$scripts = UpgradeLib::getScripts([$this->directory]);

		// Le serveur que l'accord ne garde pas est un mot du format, celui du bac à sable
		$this->assertEquals(UpgradeLib::SERVER_UNGUARDED, MigrationPlayLib::getServer(ENV_SANDBOX));

		foreach([ENV_PROD, ENV_DEMO] as $environment) {
			$this->assertEquals(['played' => [], 'waiting' => '2026-11-01-retrait', 'until' => NULL], $this->playGuarded($scripts, environment: $environment), $environment.' attend l\'accord');
		}

		$this->assertEquals([], $this->getJournal());
		$this->assertEquals(['played' => ['2026-11-01-retrait', '2026-11-02-suivant'], 'waiting' => NULL], $this->playGuarded($scripts, dry: TRUE, environment: ENV_SANDBOX), 'à blanc, le bac à sable ne s\'arrête pas');
		$this->assertEquals(['played' => ['2026-11-01-retrait', '2026-11-02-suivant'], 'waiting' => NULL], $this->playGuarded($scripts, environment: ENV_SANDBOX), 'le bac à sable joue sans accept=');
		$this->assertEquals(['2026-11-01-retrait', '2026-11-02-suivant'], $this->getJournal());

	}

	public function testNotBeforeStillWaitsOnTheSandbox(): void {

		$this->writeScript('2026-11-01-attend', constants: 'const NOT_BEFORE = \'2026-11-10 06:00\';');

		$this->setClock('2026-11-10 05:59:00');

		$this->assertEquals(['played' => [], 'waiting' => '2026-11-01-attend', 'until' => '2026-11-10 06:00'], $this->playGuarded(UpgradeLib::getScripts([$this->directory]), environment: ENV_SANDBOX), 'seul l\'accord est levé, pas l\'heure');

	}

	public function testServersBoundAScript(): void {

		$this->writeScript('2026-11-01-partout');
		$this->writeScript('2026-11-02-production', constants: 'const SERVERS = \'production\'; const IRREVERSIBLE = \'Une ligne de la production.\'; const NOT_BEFORE = \'2099-01-01 00:00\';');
		$this->writeScript('2026-11-03-deux', constants: 'const SERVERS = \'démo, bac à sable\';');
		$this->writeScript('2026-11-04-suivant');

		$scripts = UpgradeLib::getScripts([$this->directory]);

		$this->assertEquals(NULL, $scripts['2026-11-01-partout']->getServers());
		$this->assertEquals(['démo', 'bac à sable'], $scripts['2026-11-03-deux']->getServers());

		// Les états, avant tout jeu : un script d'ailleurs ne se rend sous aucun état, et la dev les rend tous
		$states = fn(string $environment) => array_keys(UpgradeLib::getStates([$this->directory], environment: $environment));

		$this->assertEquals(['2026-11-01-partout', '2026-11-02-production', '2026-11-04-suivant'], $states(ENV_PROD));
		$this->assertEquals(['2026-11-01-partout', '2026-11-03-deux', '2026-11-04-suivant'], $states(ENV_DEMO));
		$this->assertEquals(['2026-11-01-partout', '2026-11-03-deux', '2026-11-04-suivant'], $states(ENV_SANDBOX));
		$this->assertEquals(['2026-11-01-partout', '2026-11-02-production', '2026-11-03-deux', '2026-11-04-suivant'], $states(ENV_DEV));
		$this->assertEquals(['2026-11-01-partout', '2026-11-04-suivant'], $states('inconnu'), 'une installation que le format ne connait pas ne rend que les scripts sans SERVERS');
		$this->assertEquals(['2026-11-01-partout' => UpgradeLib::STATE_UNREAD, '2026-11-03-deux' => UpgradeLib::STATE_UNREAD, '2026-11-04-suivant' => UpgradeLib::STATE_UNREAD], UpgradeLib::getStates([$this->directory], 0, ENV_DEMO), 'le temps écoulé ne rend pas non_lu un script d\'ailleurs');

		// Sur le bac à sable : le script de la production se passe, ni son heure ni son accord n'arrêtent la suite
		ob_start();
		$result = UpgradeLib::play($scripts, guarded: TRUE, environment: ENV_SANDBOX);
		$output = ob_get_clean();

		$this->assertEquals(['played' => ['2026-11-01-partout', '2026-11-03-deux', '2026-11-04-suivant'], 'waiting' => NULL], $result);
		$this->assertEquals(['2026-11-01-partout', '2026-11-03-deux', '2026-11-04-suivant'], $this->getJournal());
		$this->assertTrue(str_contains($output, "2026-11-02-production : AILLEURS, se joue sur production\n"), $output);

		// only= sur un script d'ailleurs : rien ne joue, rien n'attend
		$this->assertEquals(['played' => [], 'waiting' => NULL], $this->playGuarded(UpgradeLib::restrict($scripts, '2026-11-02-production'), environment: ENV_DEMO));

		// En production, il redevient un script comme un autre : son heure l'arrête, la démo n'y est pas jouée
		$this->assertEquals(['played' => [], 'waiting' => '2026-11-02-production', 'until' => '2099-01-01 00:00'], $this->playGuarded($scripts, environment: ENV_PROD));

		// La dev joue tout, borné ou non
		unlink($this->directory.'/2026-11-02-production.php');
		$this->writeScript('2026-11-02-production', constants: 'const SERVERS = \'production\';');

		$this->assertEquals(['played' => ['2026-11-02-production'], 'waiting' => NULL], $this->playGuarded(UpgradeLib::getScripts([$this->directory]), guarded: FALSE, environment: ENV_DEV));

	}

	public function testServersOutOfTheVocabularyAreRefused(): void {

		foreach(['poste', 'production,démo', 'production, production', 'prod', 'Production'] as $value) {

			try {
				UpgradeLib::readServers($value);
				$this->assertFail($value.' doit être refusé');
			} catch(\Exception $e) {
				$this->assertException($e, 'SERVERS must name servers among production, démo, bac à sable, dev, separated by a comma and a space');
			}

		}

		// Les mots sont ceux du format à étapes qui portent un environnement, sans le poste
		$this->assertEquals(array_values(array_diff(MigrationFormatLib::SERVERS, [MigrationFormatLib::SERVER_POST])), UpgradeLib::readServers(implode(', ', array_keys(MigrationFormatLib::ENVIRONMENTS))));
		$this->assertTrue(in_array(UpgradeLib::SERVER_ALL, MigrationFormatLib::SERVERS, TRUE) and UpgradeLib::SERVER_ALL === MigrationPlayLib::getServer(ENV_DEV));

		// Un script mal borné se rend illisible. La suite lève quand elle arrive à lui, comme sur un check() qui
		// lève : le script d'avant est joué, lui et les suivants ne le sont pas.
		$this->writeScript('2026-11-01-avant');
		$this->writeScript('2026-11-02-mal', constants: 'const SERVERS = \'poste\';');
		$this->writeScript('2026-11-03-suivant');

		$this->assertEquals(['2026-11-01-avant' => UpgradeLib::STATE_TO_PLAY, '2026-11-02-mal' => UpgradeLib::STATE_UNREADABLE, '2026-11-03-suivant' => UpgradeLib::STATE_TO_PLAY], UpgradeLib::getStates([$this->directory], environment: ENV_PROD));

		foreach([ENV_PROD, ENV_DEV] as $environment) {

			try {
				$this->playGuarded(UpgradeLib::getScripts([$this->directory]), environment: $environment);
				$this->assertFail('un script mal borné ne se joue pas, en '.$environment.' non plus');
			} catch(\Exception $e) {
				$this->assertException($e, 'SERVERS must name servers among production, démo, bac à sable, dev, separated by a comma and a space');
			}

			$this->assertEquals(['2026-11-01-avant'], $this->getJournal(), 'le script d\'avant est joué, puis tout s\'arrête ('.$environment.')');

		}

	}

	public function testNotBeforeWaits(): void {

		$this->writeScript('2026-11-01-attend', constants: 'const NOT_BEFORE = \'2026-11-10 06:00\';');
		$this->writeScript('2026-11-02-suivant');

		$this->setClock('2026-11-10 05:59:00');

		$this->assertEquals(['played' => [], 'waiting' => '2026-11-01-attend', 'until' => '2026-11-10 06:00'], $this->playGuarded(UpgradeLib::getScripts([$this->directory]), guarded: FALSE), 'avant l\'heure, la suite attend, en dev aussi');
		$this->assertEquals([], $this->getJournal());

		$this->setClock('2026-11-10 06:00:00');

		$this->assertEquals(['played' => ['2026-11-01-attend', '2026-11-02-suivant'], 'waiting' => NULL], $this->playGuarded(UpgradeLib::getScripts([$this->directory]), guarded: FALSE), 'à l\'heure, elle joue');

	}

	public function testHeadReadsGitWithoutGit(): void {

		$sha = str_repeat('a1', 20);
		$git = $this->directory.'/.git';

		$this->assertEquals(NULL, UpgradeLib::getHead($this->directory), 'sans .git');

		mkdir($git.'/refs/heads', recursive: TRUE);

		file_put_contents($git.'/HEAD', $sha."\n");
		$this->assertEquals($sha, UpgradeLib::getHead($this->directory), 'tête détachée');

		file_put_contents($git.'/HEAD', "ref: refs/heads/main\n");
		file_put_contents($git.'/packed-refs', "# pack-refs with: peeled fully-peeled sorted\n".$sha." refs/heads/main\n");
		$this->assertEquals($sha, UpgradeLib::getHead($this->directory), 'ref rangée dans packed-refs');

		$other = str_repeat('b2', 20);
		file_put_contents($git.'/refs/heads/main', $other."\n");
		$this->assertEquals($other, UpgradeLib::getHead($this->directory), 'le fichier de la ref passe avant packed-refs');

		file_put_contents($git.'/HEAD', "ref: refs/heads/absente\n");
		$this->assertEquals(NULL, UpgradeLib::getHead($this->directory), 'ref introuvable');

	}

	/**
	 * Les codes de sortie de la commande elle-même, lancée en sous-processus, puisque c'est eux que lit
	 * l'appelant. Le script en attente vit le temps du test dans `internal/data/migration/`, le seul
	 * endroit où `UpgradeLib::getDirectories()` le trouve ; daté de 2099, il passe après tous les autres,
	 * et une autre fenêtre qui jouerait `data/upgrade` pendant ce temps s'arrêterait sur lui sans rien
	 * jouer, son `NOT_BEFORE` n'étant jamais atteint. Tout se lance à blanc ou en lecture : la base de
	 * dev n'est pas touchée.
	 */
	public function testExitCodes(): void {

		$done = $this->runUpgrade(['data/upgrade', 'dry=1', 'only=2026-10-27-plancher']);
		$this->assertEquals(0, $done['code'], 'un script joué sort en 0');
		$this->assertEquals('REUSSI : lecture à blanc, aucun script n\'a été joué', $this->getLast($done['output']));

		$unknown = $this->runUpgrade(['data/upgrade', 'dry=1', 'only='.self::WAITING]);
		$this->assertEquals(UpgradeLib::EXIT_FAILED, $unknown['code'], 'un script inconnu est un échec');
		$this->assertEquals('ECHEC : data/upgrade s\'arrête sur une erreur, No migration script '.self::WAITING.'.php. Suite : php framework/lime.php -e '.LIME_ENV.' data/upgrade dry=1 only='.self::WAITING, $this->getLast($unknown['output']), 'la dernière ligne vient après la trace, et rien après elle');

		$directory = LIME_DIRECTORY.'/internal/data/migration';

		// Le reste d'un passage interrompu ferait attendre `data/upgrade` dans toutes les fenêtres : il part d'abord.
		if(is_file($directory.'/'.self::WAITING.'.php')) {
			unlink($directory.'/'.self::WAITING.'.php');
		}

		if(is_dir($directory) === FALSE) {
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

			$waiting = $this->runUpgrade(['data/upgrade', 'dry=1', 'only='.self::WAITING]);
			$status = $this->runUpgrade(['data/upgrade:status', 'format=json']);

		} finally {

			unlink($directory.'/'.self::WAITING.'.php');

			if(glob($directory.'/*') === []) {
				rmdir($directory);
			}

		}

		$this->assertEquals(UpgradeLib::EXIT_WAITING, $waiting['code'], 'un NOT_BEFORE à venir fait attendre la suite : '.$waiting['output']);
		$this->assertTrue(str_contains($waiting['output'], self::WAITING.' : PAS AVANT 2099-12-31 00:00'), 'la sortie nomme le script qui attend : '.$waiting['output']);
		$this->assertEquals('EN ATTENTE : '.self::WAITING.' attend le 2099-12-31 00:00. Suite : php framework/lime.php -e '.LIME_ENV.' data/upgrade dry=1 only='.self::WAITING, $this->getLast($waiting['output']), 'la suite d\'un script daté est la même commande, la date passée');

		$this->assertEquals(UpgradeLib::EXIT_WAITING, $status['code'], 'un script à jouer fait sortir le constat en 2');

		$json = json_decode($status['output'], TRUE);

		$this->assertEquals(['head', 'schemaMissing', 'scripts', 'structures'], array_keys($json), 'le constat rend la tête, le schéma, les scripts et les structures');
		$this->assertEquals(UpgradeLib::STATE_TO_PLAY, $json['scripts'][self::WAITING], 'le script en attente se lit à jouer');
		$this->assertEquals(UpgradeLib::STATE_DONE, $json['scripts']['2026-10-27-plancher'], 'le témoin du plancher se lit joué');
		$this->assertEquals(['late', 'locked'], array_keys($json['structures']));

	}

	/**
	 * L'attente d'un irréversible ne se joue pas en sous-processus : la dev le joue sans accord.
	 */
	public function testWaitingEnd(): void {

		$command = 'php framework/lime.php -e prod data/upgrade';

		$this->assertEquals('EN ATTENTE : 2026-11-01-retrait attend le 2099-12-31 00:00. Suite : '.$command, UpgradeLib::getWaitingEnd('2026-11-01-retrait', '2099-12-31 00:00', $command), 'une date à venir se rejoue sans accord');
		$this->assertEquals('EN ATTENTE : l\'accord sur 2026-11-01-retrait, après lecture de ce qui sera perdu. Suite : '.$command.' accept=2026-11-01-retrait', UpgradeLib::getWaitingEnd('2026-11-01-retrait', NULL, $command), 'un irréversible se rejoue par son accord');

	}

	/**
	 * La démonstration ne fait pas partie des bases parcourues. L'ancienne lecture la rendait quand la base du
	 * poste portait le schéma commun, et un script la parcourait alors sur la production : `getBases()` n'en lit
	 * plus aucune, donc le cas se juge sur tout poste, qu'il porte la démonstration ou non.
	 */
	public function testDemoIsLeftOut(): void {

		$script = new class extends UpgradeLib {
			public function check(): bool { return TRUE; }
			public function run(): void {}
			public function read(): array { return $this->getBases(); }
		};

		$this->assertEquals([\user\User::model()->getDatabase()], $script->read(), 'seule la base commune de l\'installation est rendue');

	}

	/**
	 * Sur l'installation de la démo, `DemoLib::activate()` rattache tout à la démonstration, qui est alors la
	 * base commune : les scripts y passent comme sur toute installation.
	 */
	public function testDemoInstallationListsItsCommonBase(): void {

		$packages = \Database::getPackages();

		$script = new class extends UpgradeLib {
			public function check(): bool { return TRUE; }
			public function run(): void {}
			public function read(): array { return $this->getBases(); }
		};

		// getDatabase() garde la base de chaque package lue la première fois. activate() l'oublie en basculant,
		// et le retour aux rattachements du poste doit l'oublier à son tour.
		try {

			\structure\DemoLib::activate();

			$this->assertEquals([\structure\DemoLib::DATABASE], $script->read(), 'la démonstration, base commune de l\'installation, est rendue');

		} finally {
			\Database::setPackages($packages);
			\ModuleModel::resetDatabases();
		}

		$this->assertEquals(\user\User::model()->getDatabase(), $script->read()[0], 'les rattachements du poste reviennent après le test');

	}

	// Un jeu hors dry écrit dans la table du serveur
	protected function getTransactionModel(): \ModuleModel {
		return \migration\History::model();
	}

	public function setUp(): void {

		$this->directory = tempnam(sys_get_temp_dir(), 'upgrade-');
		unlink($this->directory);
		mkdir($this->directory);

		parent::setUp();

	}

	public function tearDown(): void {

		parent::tearDown();

		$this->remove($this->directory);

	}

	/**
	 * Hors dry, `play()` inscrit sous l'étape 0 le script qu'il joue, et celui qu'il trouve déjà joué hors dev,
	 * sous l'empreinte git du fichier. Ni le témoin du plancher, ni dry, ni la démo n'inscrivent rien.
	 */
	public function testPlayWritesWhatItPlays(): void {

		$this->writeFloor('2026-10-27-plancher', done: TRUE);
		$this->writeScript('2026-11-01-joue');
		$this->writeScript('2026-11-02-deja', done: TRUE);

		$this->playGuarded(UpgradeLib::getScripts([$this->directory]), dry: TRUE, guarded: FALSE);

		$this->assertEquals([], $this->getRows(), 'dry n\'inscrit rien');

		$this->play(UpgradeLib::getScripts([$this->directory]));

		$this->assertEquals([
			['2026-11-01-joue', \migration\History::PROD, 0, \migration\History::PLAYED, $this->getBlob('2026-11-01-joue')],
			['2026-11-02-deja', \migration\History::PROD, 0, \migration\History::ALREADY_PLAYED, $this->getBlob('2026-11-02-deja')],
		], $this->getRows(), 'le plancher ne s\'inscrit pas');

		// Rejouée, la passe trouve les deux déjà joués et ne change aucune ligne
		$this->play(UpgradeLib::getScripts([$this->directory]));

		$this->assertEquals(\migration\History::PLAYED, $this->getRows()[0][3]);

		$this->writeScript('2026-11-03-dev');
		$this->writeScript('2026-11-04-dev-deja', done: TRUE);

		$this->playGuarded(UpgradeLib::getScripts([$this->directory]), guarded: FALSE, environment: ENV_DEV);

		$this->assertEquals([
			['2026-11-03-dev', \migration\History::DEV, 0, \migration\History::PLAYED, $this->getBlob('2026-11-03-dev')],
		], array_values(array_filter($this->getRows(), fn(array $row) => $row[1] === \migration\History::DEV)), 'en dev, seul un script joué s\'inscrit');

		$this->writeScript('2026-11-05-demo');

		$this->playGuarded(UpgradeLib::getScripts([$this->directory]), guarded: FALSE, environment: ENV_DEMO);

		$journal = $this->getJournal();

		$this->assertEquals('2026-11-05-demo', end($journal), 'la démo joue');
		$this->assertEquals([], array_filter($this->getRows(), fn(array $row) => $row[0] === '2026-11-05-demo'), 'et n\'inscrit rien');

	}

	/**
	 * La table ne décide d'aucun jeu : une ligne `PLAYED` devant un script que `check()` dit à jouer ne
	 * l'empêche pas de jouer, et ne le fait pas dire joué par `getStates()` tant qu'elle est récente.
	 */
	public function testPlayNeverTrustsTheTable(): void {

		$this->writeScript('2026-11-01-premier');

		\migration\HistoryLib::writeConstat('production', '2026-11-01-premier', 0, \migration\History::PLAYED, str_repeat('a', 40));

		$this->assertEquals(['2026-11-01-premier' => UpgradeLib::STATE_TO_PLAY], UpgradeLib::getStates([$this->directory], environment: ENV_PROD));
		$this->assertEquals(['2026-11-01-premier'], $this->play(UpgradeLib::getScripts([$this->directory])), 'joué malgré la ligne');

	}

	/**
	 * `getStates()` ne relit plus un script que ce serveur a constaté joué ou déjà joué depuis plus de trente
	 * jours. Une déclaration n'y compte jamais, une ligne d'un autre serveur non plus, et une marque
	 * `En production le` ne compte que sur un fichier daté d'avant la table.
	 */
	public function testStatesSkipWhatThisServerConstatedLongAgo(): void {

		$this->setClock('2026-10-01 12:00:00');

		$this->writeScript('2026-09-01-joue');
		$this->writeScript('2026-09-02-deja', done: TRUE);
		$this->writeScript('2026-09-03-declare');
		$this->writeScript('2026-09-04-ailleurs');

		\migration\HistoryLib::writeConstat('production', '2026-09-01-joue', 0, \migration\History::PLAYED, str_repeat('a', 40));
		\migration\HistoryLib::writeConstat('production', '2026-09-02-deja', 0, \migration\History::ALREADY_PLAYED, str_repeat('a', 40));
		\migration\HistoryLib::writeDeclaration('production', '2026-09-03-declare', 0, str_repeat('a', 40), 'terminal', NULL);
		\migration\HistoryLib::writeConstat('dev', '2026-09-04-ailleurs', 0, \migration\History::PLAYED, str_repeat('a', 40));

		$this->setClock('2026-10-20 12:00:00');

		$this->assertEquals([
			'2026-09-01-joue' => UpgradeLib::STATE_TO_PLAY,
			'2026-09-02-deja' => UpgradeLib::STATE_DONE,
			'2026-09-03-declare' => UpgradeLib::STATE_TO_PLAY,
			'2026-09-04-ailleurs' => UpgradeLib::STATE_TO_PLAY,
		], $this->sortStates(UpgradeLib::getStates([$this->directory], environment: ENV_PROD)), 'une ligne de moins de trente jours ne dispense pas de lire');

		$this->setClock('2026-11-20 12:00:00');

		$this->assertEquals([
			'2026-09-03-declare' => UpgradeLib::STATE_TO_PLAY,
			'2026-09-04-ailleurs' => UpgradeLib::STATE_TO_PLAY,
		], $this->sortStates(UpgradeLib::getStates([$this->directory], environment: ENV_PROD)), 'la déclaration et la ligne d\'un autre serveur restent lues');

		$this->assertEquals([
			'2026-09-01-joue' => UpgradeLib::STATE_TO_PLAY,
			'2026-09-02-deja' => UpgradeLib::STATE_DONE,
			'2026-09-03-declare' => UpgradeLib::STATE_TO_PLAY,
		], $this->sortStates(UpgradeLib::getStates([$this->directory], environment: ENV_DEV)), 'en dev, les lignes de la production, qu\'une copie emporte, ne comptent pas');

		// La marque d'un fichier daté de la table ou après ne compte plus
		$this->setClock('2027-01-31 12:00:00');

		$this->writeScript(\migration\HistoryLib::SINCE.'-marque');
		file_put_contents($this->directory.'/'.\migration\HistoryLib::SINCE.'-marque.md', "# Titre\n\nEn production le 2026-11-30\n");

		$this->assertTrue(array_key_exists(\migration\HistoryLib::SINCE.'-marque', UpgradeLib::getStates([$this->directory], environment: ENV_PROD)));

	}

	/**
	 * @return list<array{0: string, 1: string, 2: int, 3: string, 4: ?string}>
	 */
	private function getRows(): array {

		$names = array_map(fn(string $file) => basename($file, '.php'), glob($this->directory.'/*.php'));

		$rows = [];

		foreach(\migration\History::model()
			->select(['name', 'server', 'step', 'state', 'blob'])
			->whereName('IN', $names)
			->sort(['name' => SORT_ASC, 'server' => SORT_ASC])
			->getCollection() as $eHistory) {
			$rows[] = [$eHistory['name'], $eHistory['server'], $eHistory['step'], $eHistory['state'], $eHistory['blob']];
		}

		return $rows;

	}

	private function getBlob(string $name): string {
		return \migration\HistoryLib::getBlob(file_get_contents($this->directory.'/'.$name.'.php'));
	}

	private function sortStates(array $states): array {

		ksort($states);

		return $states;

	}

	private function remove(string $path): void {

		if(is_dir($path)) {
			array_map(fn(string $child) => $this->remove($child), glob($path.'/{,.}[!.]*', GLOB_BRACE));
			rmdir($path);
		} else {
			unlink($path);
		}

	}

	/**
	 * Un script dont la marque dit l'installation : `done` la pose d'avance, `installs` à FALSE fait un
	 * `run()` qui ne la pose pas.
	 */
	private function writeScript(string $name, bool $done = FALSE, bool $installs = TRUE, string $constants = '', string $directory = ''): void {

		$directory = ($directory === '') ? $this->directory : $directory;

		$mark = var_export($this->directory.'/'.$name.'.done', TRUE);
		$journal = var_export($this->directory.'/journal', TRUE);

		file_put_contents($directory.'/'.$name.'.php', '<?php
return new class extends \data\UpgradeLib {
	'.$constants.'
	public function check(): bool { return file_exists('.$mark.'); }
	public function run(): void { file_put_contents('.$journal.', '.var_export($name, TRUE).'."\n", FILE_APPEND); '.($installs ? 'touch('.$mark.');' : '').' }
};
');

		if($done) {
			touch($this->directory.'/'.$name.'.done');
		}

	}

	private function writeFloor(string $name, bool $done): void {

		$mark = var_export($this->directory.'/'.$name.'.done', TRUE);

		file_put_contents($this->directory.'/'.$name.'.php', '<?php
return new class extends \data\UpgradeFloorLib {
	public function check(): bool { return file_exists('.$mark.'); }
};
');

		if($done) {
			touch($this->directory.'/'.$name.'.done');
		}

	}

	private function play(array $scripts, bool $dry = FALSE): array {
		return $this->playGuarded($scripts, $dry, guarded: FALSE)['played'];
	}

	/**
	 * @return array{played: string[], waiting: ?string}
	 */
	private function playGuarded(array $scripts, bool $dry = FALSE, string $accept = '', bool $guarded = TRUE, string $environment = ENV_PROD): array {

		ob_start();

		try {
			return UpgradeLib::play($scripts, $dry, $accept, $guarded, $environment);
		} finally {
			ob_end_clean();
		}

	}

	/**
	 * @return array{code: int, output: string}
	 */
	private function runUpgrade(array $arguments): array {

		$process = proc_open([PHP_BINARY, LIME_DIRECTORY.'/framework/lime.php', '-e', LIME_ENV, ...$arguments], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

		fclose($pipes[0]);

		$output = stream_get_contents($pipes[1]);
		$output .= stream_get_contents($pipes[2]);

		fclose($pipes[1]);
		fclose($pipes[2]);

		return ['code' => proc_close($process), 'output' => $output];

	}

	// La dernière ligne de la sortie, celle que lit qui a lancé la commande
	private function getLast(string $output): string {

		$lines = explode("\n", rtrim($output, "\n"));

		return end($lines);

	}

	private function getJournal(): array {

		$file = $this->directory.'/journal';

		return is_file($file) ? array_values(array_filter(explode("\n", file_get_contents($file)))) : [];

	}

}
