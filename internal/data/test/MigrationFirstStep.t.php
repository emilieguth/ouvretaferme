<?php
namespace data;

/**
 * Ce que `MigrationSchemaSentinel` reconnaît comme un premier temps : une colonne qu'un `ALTER TABLE`
 * ajoute à sa table, que rien ne retire, et pour un temps borné. Le cas qui a fait lier la table et
 * la colonne dans la même instruction est celui d'un script qui touche deux tables
 * (`community/project/migration/2026-12-11-construire-unifie.php`).
 *
 * Lancement : dev/test package=data file=MigrationFirstStep
 */
class MigrationFirstStepTest extends \Test {

	const TWO_TABLES = '
		\data\SchemaLib::exec(\'ALTER TABLE `\'.$base.\'`.`project` ADD COLUMN topic int unsigned DEFAULT NULL AFTER endsAt, ALGORITHM=INSTANT\');
		\data\SchemaLib::exec(\'ALTER TABLE `\'.$base.\'`.`forumBoard` ADD COLUMN nature enum(\\\'code\\\') DEFAULT NULL AFTER showHome, ALGORITHM=INSTANT\');
		\data\SchemaLib::exec(\'ALTER TABLE `\'.$base.\'`.`forumBoard` ADD UNIQUE KEY forumBoard_unique_1 (nature), ALGORITHM=INPLACE, LOCK=NONE\');
	';

	const CONSTANT = '
		const TABLE = \'aidSourceText\';
		\data\SchemaLib::exec(\'ALTER TABLE \'.$base.\'.\'.self::TABLE.\' ADD COLUMN url text NULL DEFAULT NULL AFTER source, ALGORITHM=INSTANT\');
	';

	public function testTableEtColonneDansLaMemeInstruction(): void {

		$this->assertTrue(MigrationSchemaSentinelTest::addsColumn(self::TWO_TABLES, 'project', 'topic'), 'project.topic, ajoutée à project');
		$this->assertTrue(MigrationSchemaSentinelTest::addsColumn(self::TWO_TABLES, 'forumBoard', 'nature'), 'forumBoard.nature, ajoutée à forumBoard');
		$this->assertFalse(MigrationSchemaSentinelTest::addsColumn(self::TWO_TABLES, 'forumBoard', 'topic'), 'forumBoard.topic, ajoutée à une autre table du même script');
		$this->assertFalse(MigrationSchemaSentinelTest::addsColumn(self::TWO_TABLES, 'project', 'nature'), 'project.nature, ajoutée à une autre table du même script');
		$this->assertFalse(MigrationSchemaSentinelTest::addsColumn(self::TWO_TABLES, 'structure', 'nature'), 'structure.nature, table absente du script');

	}

	public function testFormesDeLaTable(): void {

		$this->assertTrue(MigrationSchemaSentinelTest::addsColumn(self::CONSTANT, 'aidSourceText', 'url'), 'table en constante du script');
		$this->assertFalse(MigrationSchemaSentinelTest::addsColumn(str_replace("'aidSourceText'", "'aidSource'", self::CONSTANT), 'aidSourceText', 'url'), 'constante qui nomme une autre table');
		$this->assertTrue(MigrationSchemaSentinelTest::addsColumn("SchemaLib::exec('ALTER TABLE '.\$base.'.amapContract\n\t\tadd `saleDelay` int NULL, ALGORITHM=INSTANT');", 'amapContract', 'saleDelay'), 'table en clair sans accents graves, ADD sans COLUMN, minuscules, sur deux lignes');
		$this->assertFalse(MigrationSchemaSentinelTest::addsColumn("SchemaLib::exec('ALTER TABLE `'.\$base.'`.`'.\$table.'` ADD COLUMN url text NULL');", 'aidSourceText', 'url'), 'table tirée d\'une variable');

	}

	public function testAjoutSeulement(): void {

		$drop = str_replace('ADD COLUMN', 'DROP COLUMN', self::CONSTANT);

		$this->assertFalse(MigrationSchemaSentinelTest::addsColumn($drop, 'aidSourceText', 'url'), 'un retrait n\'ajoute pas');
		$this->assertTrue(MigrationSchemaSentinelTest::dropsColumn($drop, 'aidSourceText', 'url'), 'un retrait retire');
		$this->assertFalse(MigrationSchemaSentinelTest::dropsColumn(self::CONSTANT, 'aidSourceText', 'url'), 'un ajout ne retire pas');
		$this->assertFalse(MigrationSchemaSentinelTest::addsColumn(self::CONSTANT, 'aidSourceText', 'urlPublic'), 'un autre nom qui commence pareil');
		$this->assertFalse(MigrationSchemaSentinelTest::addsColumn(self::CONSTANT, 'aidSourceText', 'ur'), 'un nom plus court');

	}

	public function testDelaiBorne(): void {

		$this->assertTrue(MigrationSchemaSentinelTest::isFirstStepOver('migration/2026-11-01-colonne.php', '2026-11-20'), 'script antérieur à la limite');
		$this->assertFalse(MigrationSchemaSentinelTest::isFirstStepOver('migration/2026-11-20-colonne.php', '2026-11-20'), 'script du jour de la limite');
		$this->assertFalse(MigrationSchemaSentinelTest::isFirstStepOver('community/project/migration/2026-11-25-colonne.php', '2026-11-20'), 'script postérieur à la limite');

	}

}
?>
