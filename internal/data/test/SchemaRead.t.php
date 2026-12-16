<?php
namespace data;

/**
 * `SchemaLib::read()` lit chaque table une fois et rend les mêmes réponses que les requêtes d'origine, casse
 * comprise, sans rien garder au-delà de sa closure. `UpgradeLib::getStates()` joue ses `check()` dedans.
 *
 * Les tables du test vivent dans une base créée pour lui et supprimée à la fin, sans transaction :
 * `CREATE DATABASE` et `ALTER TABLE` la valideraient.
 *
 * Lancement : dev/test package=data file=SchemaRead
 */
class SchemaReadTest extends \Test {

	// Hors des identifiants de la base de dev, comme ceux de company/test/SandboxTestStructure.t.php
	const STRUCTURE_SCHEMA = 99999104;

	private string $base;
	private string $directory;

	public function setUp(): void {

		$this->base = \structure\StructureSetting::getDatabaseName(new \structure\Structure(['id' => self::STRUCTURE_SCHEMA]));
		$this->directory = '';

		$pdo = \structure\Structure::model()->pdo();
		$base = $pdo->api->field($this->base);

		$pdo->exec('CREATE DATABASE '.$base);
		$pdo->exec('CREATE TABLE '.$base.'.essaiSchema (id INT NOT NULL, Nom VARCHAR(10) NULL DEFAULT \'a\', PRIMARY KEY (id), INDEX Ix (Nom, id))');
		// `essai_x` lu par `LIKE` désigne aussi cette table : `_` y vaut n'importe quel caractère.
		$pdo->exec('CREATE TABLE '.$base.'.essaiAx (id INT NOT NULL)');

	}

	public function tearDown(): void {

		$pdo = \structure\Structure::model()->pdo();
		$pdo->exec('DROP DATABASE IF EXISTS '.$pdo->api->field($this->base));

		if($this->directory !== '') {
			array_map(unlink(...), glob($this->directory.'/*'));
			rmdir($this->directory);
		}

	}

	/**
	 * Toutes les lectures de `SchemaLib` sur des tables, des colonnes et des index présents et absents, sous
	 * plusieurs casses, et sur des noms que le mémo laisse à la requête d'origine.
	 */
	private function answer(): array {

		$answers = [];

		foreach(['essaiSchema', 'ESSAISCHEMA', 'essaischema', 'essaiAx', 'essai_x', 'essai%', 'absente'] as $table) {
			$answers['table '.$table] = SchemaLib::hasTable($this->base, $table);
		}

		foreach(['essaiSchema', 'absente'] as $table) {

			foreach(['id', 'Nom', 'nom', 'NOM', 'N_m', 'absente'] as $column) {
				$answers['colonne '.$table.'.'.$column] = [
					SchemaLib::hasColumn($this->base, $table, $column),
					SchemaLib::isNullable($this->base, $table, $column),
					SchemaLib::getColumnType($this->base, $table, $column),
					SchemaLib::getColumnDefault($this->base, $table, $column),
				];
			}

			foreach(['PRIMARY', 'primary', 'Ix', 'ix', 'absent'] as $index) {
				$answers['index '.$table.'.'.$index] = SchemaLib::hasIndex($this->base, $table, $index);
			}

			$answers['index '.$table] = SchemaLib::getIndexes($this->base, $table);

		}

		return $answers;

	}

	public function testReadAnswersAsTheQueries(): void {

		$expected = $this->answer();

		$this->assertTrue($expected['table essaiSchema'] and $expected['table essai_x'] and $expected['colonne essaiSchema.NOM'][0], 'le décor du test porte ce qu\'il doit');
		$this->assertFalse($expected['table ESSAISCHEMA'], 'sur cette base, le nom d\'une table se compare avec sa casse');

		$this->assertEquals($expected, SchemaLib::read($this->answer(...)), 'mêmes réponses dans read()');
		$this->assertEquals($expected, SchemaLib::read(fn() => [$this->answer(), $this->answer()])[1], 'mêmes réponses relues dans read()');

	}

	public function testReadQueriesLess(): void {

		$count = \Database::getQueryCount();
		$this->answer();
		$this->answer();
		$outside = \Database::getQueryCount() - $count;

		$count = \Database::getQueryCount();
		SchemaLib::read(function() {
			$this->answer();
			$this->answer();
		});
		$inside = \Database::getQueryCount() - $count;

		$this->assertTrue($inside * 3 < $outside, 'read() lit chaque table une fois : '.$inside.' requêtes contre '.$outside);

	}

	public function testWriteAfterReadIsSeen(): void {

		$pdo = \structure\Structure::model()->pdo();
		$table = $pdo->api->field($this->base).'.essaiSchema';

		$this->assertFalse(SchemaLib::read(fn() => SchemaLib::hasColumn($this->base, 'essaiSchema', 'tardive') or SchemaLib::hasTable($this->base, 'tardive') or SchemaLib::hasIndex($this->base, 'essaiSchema', 'tardif')), 'absents à la lecture');

		$pdo->exec('ALTER TABLE '.$table.' ADD COLUMN tardive INT NULL, ADD INDEX tardif (tardive)');
		$pdo->exec('CREATE TABLE '.$pdo->api->field($this->base).'.tardive (id INT NOT NULL)');

		$this->assertTrue(SchemaLib::hasColumn($this->base, 'essaiSchema', 'tardive'), 'la colonne posée après read() se voit');
		$this->assertTrue(SchemaLib::hasTable($this->base, 'tardive'), 'la table posée après read() se voit');
		$this->assertTrue(SchemaLib::hasIndex($this->base, 'essaiSchema', 'tardif'), 'l\'index posé après read() se voit');
		$this->assertTrue(SchemaLib::read(fn() => SchemaLib::hasColumn($this->base, 'essaiSchema', 'tardive') and SchemaLib::hasTable($this->base, 'tardive') and SchemaLib::hasIndex($this->base, 'essaiSchema', 'tardif')), 'et dans la lecture suivante');

	}

	public function testExecDuringReadIsSeen(): void {

		$base = \structure\Structure::model()->pdo()->api->field($this->base);

		$read = fn() => [
			SchemaLib::hasColumn($this->base, 'essaiSchema', 'pendant'),
			SchemaLib::hasIndex($this->base, 'essaiSchema', 'pendant'),
			SchemaLib::hasTable($this->base, 'pendant'),
		];

		$this->assertEquals([[FALSE, FALSE, FALSE], [TRUE, TRUE, TRUE]], SchemaLib::read(function() use($base, $read) {

			$before = $read();

			SchemaLib::exec('ALTER TABLE '.$base.'.essaiSchema ADD COLUMN pendant INT NULL, ADD INDEX pendant (pendant)');
			SchemaLib::exec('CREATE TABLE '.$base.'.pendant (id INT NOT NULL)');

			return [$before, $read()];

		}), 'une colonne, un index et une table écrits par exec() pendant read() se voient');

	}

	public function testReadForgetsOnThrow(): void {

		try {
			SchemaLib::read(function() {
				SchemaLib::hasColumn($this->base, 'essaiSchema', 'apres');
				throw new \Exception('essai');
			});
		} catch(\Exception) {
		}

		$pdo = \structure\Structure::model()->pdo();
		$pdo->exec('ALTER TABLE '.$pdo->api->field($this->base).'.essaiSchema ADD COLUMN apres INT NULL');

		$this->assertTrue(SchemaLib::hasColumn($this->base, 'essaiSchema', 'apres'), 'une closure qui lève ne laisse rien derrière elle');

	}

	/**
	 * Chaque `check()` lit trois colonnes d'une même table, soit six requêtes sans mémo, et se dit joué s'il en a
	 * fait moins.
	 */
	public function testStatesReadTheSchemaOnce(): void {

		$this->directory = tempnam(sys_get_temp_dir(), 'schema-read-');
		unlink($this->directory);
		mkdir($this->directory);

		foreach(['2026-12-05-schema-lu-premier', '2026-12-05-schema-lu-second'] as $name) {
			file_put_contents($this->directory.'/'.$name.'.php', '<?php
return new class extends \data\UpgradeLib {
	public function check(): bool {
		$count = \Database::getQueryCount();
		foreach([\'id\', \'Nom\', \'absente\'] as $column) {
			\data\SchemaLib::hasColumn('.var_export($this->base, TRUE).', \'essaiSchema\', $column);
		}
		return (\Database::getQueryCount() - $count < 6);
	}
	public function run(): void {}
};
');
		}

		$this->assertEquals([
			'2026-12-05-schema-lu-premier' => UpgradeLib::STATE_DONE,
			'2026-12-05-schema-lu-second' => UpgradeLib::STATE_DONE,
		], UpgradeLib::getStates([$this->directory]), 'les check() lisent dans read()');

	}

}
?>
