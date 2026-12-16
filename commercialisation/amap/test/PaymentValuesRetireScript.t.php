<?php
namespace amap;

/**
 * Le retrait `commercialisation/amap/migration/2026-11-27-amap-reglement-anciennes-valeurs-retrait.php`, qui
 * retire `outside`, `at-end` et `by-payment` des types de `paymentMode` et `invoicing`, sur `amapContract` et
 * `amapSubscription`.
 *
 * Ce qui s'y prouve :
 * 1. sur une base sans ligne aux valeurs retirées, le compte dit qu'il n'y a rien à reprendre, le retrait reste à
 *    jouer, laisse exactement les quatre types cibles (liste, jeu de caractères, nullabilité, défaut) et les lignes
 *    telles qu'elles étaient, imprime la durée de chaque table sans rien d'autre, rend à la session son mode et son
 *    attente de verrou, puis se dit joué, et rejoué il ne change rien ;
 * 2. un contrat à `outside`, puis une souscription à `at-end`, se comptent dans les mots qui arrêtent l'étape 1,
 *    et le retrait refuse par le seul compte, sans changer aucun type ;
 * 3. sur une base où une table, puis une colonne de l'autre, sont déjà réduites, le retrait reste à jouer et ne
 *    recopie que la table qui porte encore une valeur retirée ;
 * 4. après le retrait, les comptes en clair des `.md` des deux reprises (`2026-11-25-amap-echeancier-reprise.md`,
 *    `2026-11-26-amap-facture-reprise.md`) rendent 0 sous le mode strict, sans erreur ni avertissement.
 *
 * Non éprouvé ici : le refus quand le modèle déclare encore une des valeurs, le module en place ne pouvant la
 * redéclarer le temps d'un cas ; le mode strict que `run()` pose, qui ne joue que sur une ligne passée sous le
 * compte, que la garde arrête avant lui ; l'attente de verrou de 5 secondes, qui demande une seconde connexion
 * tenant la table.
 *
 * Le script change le schéma, qu'aucune transaction n'annule : chaque cas le joue sur une base jetable, créée
 * puis supprimée par le cas, où les deux tables portent les types d'avant le retrait, et où le package `user`
 * est rattaché le temps du cas, `getBases()` lisant sa base.
 *
 * Lancement : dev/test package=amap file=PaymentValuesRetireScript
 */
class PaymentValuesRetireScriptTest extends \Test {

	const SCRIPT = LIME_DIRECTORY.'/commercialisation/amap/migration/2026-11-27-amap-reglement-anciennes-valeurs-retrait.php';

	// Type, nullabilité, défaut et collation de chaque colonne après le retrait.
	const TARGET = [
		'amapContract' => [
			'paymentMode' => ['enum(\'sale\',\'wallet\',\'invoice\',\'schedule\')', 'NO', 'sale', 'ascii_bin'],
			'invoicing' => ['enum(\'monthly\',\'by-delivery\')', 'NO', 'monthly', 'ascii_bin'],
		],
		'amapSubscription' => [
			'paymentMode' => ['enum(\'sale\',\'wallet\',\'invoice\',\'schedule\')', 'YES', NULL, 'ascii_bin'],
			'invoicing' => ['enum(\'monthly\',\'by-delivery\')', 'YES', NULL, 'ascii_bin'],
		],
	];

	// Les mêmes avant le retrait, tels que la production les porte depuis 2026-11-23-amap-echeancier-valeurs.
	const BEFORE = [
		'amapContract' => [
			'paymentMode' => ['enum(\'sale\',\'wallet\',\'invoice\',\'outside\',\'schedule\')', 'NO', 'sale', 'ascii_bin'],
			'invoicing' => ['enum(\'by-payment\',\'monthly\',\'at-end\',\'by-delivery\')', 'NO', 'monthly', 'ascii_bin'],
		],
		'amapSubscription' => [
			'paymentMode' => ['enum(\'sale\',\'wallet\',\'invoice\',\'outside\',\'schedule\')', 'YES', NULL, 'ascii_bin'],
			'invoicing' => ['enum(\'by-payment\',\'monthly\',\'at-end\',\'by-delivery\')', 'YES', NULL, 'ascii_bin'],
		],
	];

	const ROWS = [
		'amapContract' => [
			1 => [101, 'sale', 'monthly'],
			2 => [102, 'schedule', 'monthly'],
			3 => [103, 'invoice', 'by-delivery'],
		],
		'amapSubscription' => [
			1 => [1, NULL, NULL],
			2 => [2, 'wallet', NULL],
			3 => [3, 'invoice', 'monthly'],
		],
	];

	public function testRetireReducesBothTablesAndKeepsTheRows(): void {

		$this->onScratch(function(string $base) {

			$this->seed($base);

			$script = require self::SCRIPT;

			$this->assertEquals('AUCUNE VALEUR, 0 contrats, 0 souscriptions'."\n", $script->describe(), 'sans ligne aux valeurs retirées : le compte ne dit pas qu\'il n\'y a rien à reprendre');
			$this->assertFalse($script->check(), 'les trois valeurs dans les types : le retrait reste à jouer');

			$database = Contract::model()->pdo();
			$mode = (string)$database->selectUnique('SELECT @@SESSION.sql_mode');
			$wait = (int)$database->selectUnique('SELECT @@SESSION.lock_wait_timeout');

			// Un mode sans `STRICT_TRANS_TABLES`, pour voir que le script rend celui qu'il a trouvé et non le sien.
			$database->exec('SET SESSION sql_mode = \'NO_ENGINE_SUBSTITUTION\'');
			$database->exec('SET SESSION lock_wait_timeout = 77');

			try {
				$output = $this->play($script);
				$after = [(string)$database->selectUnique('SELECT @@SESSION.sql_mode'), (int)$database->selectUnique('SELECT @@SESSION.lock_wait_timeout')];
			} finally {
				$database->exec('SET SESSION sql_mode = '.$database->quote($mode));
				$database->exec('SET SESSION lock_wait_timeout = '.$wait);
			}

			$this->assertEquals(['NO_ENGINE_SUBSTITUTION', 77], $after, 'le retrait ne rend pas à la session son mode et son attente de verrou');
			$this->assertEquals(1, preg_match('/^amapContract recopiée en [0-9]+ ms\namapSubscription recopiée en [0-9]+ ms\n$/', $output), 'le retrait n\'imprime pas la seule durée de chaque table : '.$output);
			$this->assertEquals(self::TARGET, $this->readColumns($base), 'les quatre colonnes ne portent pas exactement le type cible');
			$this->assertEquals(self::ROWS, $this->readRows($base), 'le retrait a changé une ligne');
			$this->assertTrue($script->check(), 'joué, le retrait ne se dit pas joué');
			$this->assertEquals('DEJA JOUEE'."\n", $script->describe(), 'joué, le compte ne dit pas DEJA JOUEE');

			$this->assertEquals('', $this->play($script), 'rejoué, le retrait recopie encore une table');
			$this->assertEquals(self::TARGET, $this->readColumns($base), 'rejoué, le retrait a changé un type');
			$this->assertEquals(self::ROWS, $this->readRows($base), 'rejoué, le retrait a changé une ligne');

		});

	}

	public function testARowLeftIsCountedAndRefuses(): void {

		$this->onScratch(function(string $base) {

			$this->seed($base);
			$this->exec('INSERT INTO `'.$base.'`.amapContract (id, producer, paymentMode, invoicing) VALUES (4, 104, \'outside\', \'monthly\')');

			$script = require self::SCRIPT;

			$this->assertEquals('VALEURS A REPRENDRE, 1 contrats, 0 souscriptions'."\n", $script->describe(), 'un contrat à outside ne se compte pas');
			$this->assertEquals('1 contracts and 0 subscriptions still carry outside, at-end, by-payment, nothing is modified', $this->raised(fn() => $this->play($script)), 'le retrait ne refuse pas sur un contrat à outside, ou pas par le seul compte');
			$this->assertEquals(self::BEFORE, $this->readColumns($base), 'refusé, le retrait a changé un type');

			$this->exec('UPDATE `'.$base.'`.amapSubscription SET paymentMode = \'invoice\', invoicing = \'at-end\' WHERE id = 1');

			$this->assertEquals('VALEURS A REPRENDRE, 1 contrats, 1 souscriptions'."\n", $script->describe(), 'une souscription à at-end ne se compte pas');
			$this->assertEquals('1 contracts and 1 subscriptions still carry outside, at-end, by-payment, nothing is modified', $this->raised(fn() => $this->play($script)), 'le retrait ne refuse pas sur une souscription à at-end');
			$this->assertEquals(self::BEFORE, $this->readColumns($base), 'refusé, le retrait a changé un type');
			$this->assertFalse($script->check(), 'refusé, le retrait se dit joué');

		});

	}

	public function testRunCopiesOnlyTheTableThatRemains(): void {

		$this->onScratch(function(string $base) {

			$this->seed($base);
			$this->exec('ALTER TABLE `'.$base.'`.amapContract MODIFY COLUMN paymentMode enum(\'sale\',\'wallet\',\'invoice\',\'schedule\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'sale\', MODIFY COLUMN invoicing enum(\'monthly\',\'by-delivery\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'monthly\'');
			$this->exec('ALTER TABLE `'.$base.'`.amapSubscription MODIFY COLUMN paymentMode enum(\'sale\',\'wallet\',\'invoice\',\'schedule\') CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL');

			$script = require self::SCRIPT;

			$this->assertFalse($script->check(), 'invoicing de la souscription porte encore deux valeurs retirées : le retrait reste à jouer');
			$this->assertEquals('AUCUNE VALEUR, 0 contrats, 0 souscriptions'."\n", $script->describe(), 'une table déjà réduite fausse le compte');
			$this->assertEquals(1, preg_match('/^amapSubscription recopiée en [0-9]+ ms\n$/', $this->play($script)), 'le retrait recopie une table déjà réduite, ou laisse celle qui reste');
			$this->assertEquals(self::TARGET, $this->readColumns($base), 'les quatre colonnes ne portent pas exactement le type cible');
			$this->assertTrue($script->check(), 'joué, le retrait ne se dit pas joué');

		});

	}

	public function testFormerCountsReadZeroAfterRetire(): void {

		$this->onScratch(function(string $base) {

			$this->seed($base);

			$this->play(require self::SCRIPT);

			$database = Contract::model()->pdo();
			$mode = (string)$database->selectUnique('SELECT @@SESSION.sql_mode');

			$database->exec('SET SESSION sql_mode = CONCAT_WS(\',\', NULLIF(@@SESSION.sql_mode, \'\'), \'STRICT_TRANS_TABLES\')');

			try {

				foreach(['amapContract', 'amapSubscription'] as $table) {
					$this->assertEquals(0, (int)$database->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`'.$table.'` WHERE paymentMode = \'outside\' OR invoicing IN (\'at-end\', \'by-payment\')'), 'le compte en clair de '.$table.' ne rend pas 0');
					$this->assertEquals([], $database->query('SHOW WARNINGS')->fetchAll(), 'le compte en clair de '.$table.' avertit');
				}

			} finally {
				$database->exec('SET SESSION sql_mode = '.$database->quote($mode));
			}

		});

	}

	/**
	 * La base jetable, créée vide, rattachée au package `user` le temps du cas, puis supprimée. Une base
	 * laissée par un cas interrompu est supprimée avant d'être recréée.
	 */
	private function onScratch(\Closure $test): void {

		$base = \user\User::model()->getDatabase().'_payment_retire';
		$packages = \Database::getPackages();

		$this->exec('DROP DATABASE IF EXISTS `'.$base.'`');
		$this->exec('CREATE DATABASE `'.$base.'`');

		try {

			\Database::setPackage('user', $base);
			\ModuleModel::resetDatabases();

			$test($base);

		} finally {

			\Database::setPackages($packages);
			\ModuleModel::resetDatabases();

			$this->exec('DROP DATABASE `'.$base.'`');

		}

	}

	/**
	 * Les deux tables dans l'état d'avant le retrait, avec les types de la production et les seules colonnes que le
	 * script lit, plus une référence par ligne. Elles s'écrivent en SQL : les valeurs retirées ne sont plus dans le
	 * `.yml`, et aucun module ne lit cette base.
	 */
	private function seed(string $base): void {

		$this->exec('CREATE TABLE `'.$base.'`.amapContract (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, producer INT UNSIGNED NOT NULL, paymentMode enum(\'sale\',\'wallet\',\'invoice\',\'outside\',\'schedule\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'sale\', invoicing enum(\'by-payment\',\'monthly\',\'at-end\',\'by-delivery\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'monthly\') DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin');
		$this->exec('CREATE TABLE `'.$base.'`.amapSubscription (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, contract INT UNSIGNED NOT NULL, paymentMode enum(\'sale\',\'wallet\',\'invoice\',\'outside\',\'schedule\') CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL, invoicing enum(\'by-payment\',\'monthly\',\'at-end\',\'by-delivery\') CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin');
		$this->exec('INSERT INTO `'.$base.'`.amapContract (id, producer, paymentMode, invoicing) VALUES (1, 101, \'sale\', \'monthly\'), (2, 102, \'schedule\', \'monthly\'), (3, 103, \'invoice\', \'by-delivery\')');
		$this->exec('INSERT INTO `'.$base.'`.amapSubscription (id, contract, paymentMode, invoicing) VALUES (1, 1, NULL, NULL), (2, 2, \'wallet\', NULL), (3, 3, \'invoice\', \'monthly\')');

	}

	/**
	 * Ce que `run()` imprime. Une exception passe au travers, sortie tamponnée refermée.
	 */
	private function play(\data\UpgradeLib $script): string {

		ob_start();

		try {
			$script->run();
		} finally {
			$output = (string)ob_get_clean();
		}

		return $output;

	}

	private function raised(\Closure $callback): ?string {

		try {
			$callback();
		} catch(\Throwable $e) {
			return $e->getMessage();
		}

		return NULL;

	}

	/**
	 * @return array<string, array<string, array>>
	 */
	private function readColumns(string $base): array {

		$columns = [];

		foreach(['amapContract', 'amapSubscription'] as $table) {

			foreach(Contract::model()->pdo()->query('SHOW FULL COLUMNS FROM `'.$base.'`.`'.$table.'` WHERE Field IN (\'paymentMode\', \'invoicing\')') as $row) {
				$columns[$table][$row['Field']] = [$row['Type'], $row['Null'], $row['Default'], $row['Collation']];
			}

		}

		return $columns;

	}

	/**
	 * @return array<string, array<int, array>>
	 */
	private function readRows(string $base): array {

		$rows = [];

		foreach(['amapContract' => 'producer', 'amapSubscription' => 'contract'] as $table => $reference) {

			foreach(Contract::model()->pdo()->query('SELECT id, '.$reference.' AS reference, paymentMode, invoicing FROM `'.$base.'`.`'.$table.'` ORDER BY id') as $row) {
				$rows[$table][(int)$row['id']] = [(int)$row['reference'], $row['paymentMode'], $row['invoicing']];
			}

		}

		return $rows;

	}

	private function exec(string $query): void {
		Contract::model()->pdo()->exec($query);
	}

}
?>
