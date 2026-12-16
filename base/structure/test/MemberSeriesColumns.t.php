<?php
namespace structure;

/**
 * Les colonnes cochées de l'écran Séries (`Member::viewSeriesColumns`) : un json que le schéma ne borne pas, filtré à un
 * seul endroit (`Member::filterSeriesColumns()`) à l'écriture comme à la lecture. Une valeur inconnue et un doublon
 * tombent, l'ordre redevient celui de l'écran, NULL vaut variétés et linéaire, et une liste vide est un choix gardé.
 *
 * Décor : `decor.f1.admin@example.org`, administratrice de la ferme F1, dont l'adhésion reçoit l'écriture.
 * Isolation : la transaction de `\dev\TransactionTest`, annulée après chaque méthode, couvre les adhésions.
 *
 * Lancement : dev/test package=structure file=MemberSeriesColumns
 */
class MemberSeriesColumnsTest extends \dev\TransactionTest {

	const EMAIL_MEMBER = 'decor.f1.admin@example.org';

	private \user\User $eUserInitial;

	protected function getTransactionModel(): \ModuleModel {
		return Member::model();
	}

	public function init(): void {
		$this->eUserInitial = \user\ConnectionLib::getOnline();
	}

	public function tearDown(): void {

		parent::tearDown();

		\user\ConnectionLib::setOnline($this->eUserInitial);
		MemberLib::clearCache();

	}

	public function testFilter(): void {

		$this->assertEquals([Member::VARIETY, Member::LENGTH], Member::filterSeriesColumns(NULL), 'NULL vaut la vue d\'avant le menu');
		$this->assertEquals([], Member::filterSeriesColumns([]), 'tout décoché reste tout décoché');
		$this->assertEquals([Member::SOIL, Member::SALES], Member::filterSeriesColumns([Member::SALES, 'inconnue', Member::SOIL, Member::SOIL]), 'inconnue et doublon retirés, ordre de l\'écran');
		$this->assertEquals([], Member::filterSeriesColumns([Member::SERIES, Member::PLANT]), 'une constante de Member qui n\'est pas une colonne');

	}

	public function testOrigin(): void {

		$this->assertEquals(Member::filterSeriesColumns(NULL), Member::getSeriesColumnsOrigin(NULL), 'jamais réglé : déjà à l\'origine, le lien reste caché');
		$this->assertEquals(Member::SERIES_COLUMNS_CREATE, Member::getSeriesColumnsOrigin([Member::VARIETY, Member::SALES]), 'réglé : le retour mène à la vue neuve');
		$this->assertEquals(Member::SERIES_COLUMNS_DEFAULT, Member::getSeriesColumnsOrigin([Member::LENGTH, Member::VARIETY]), 'la vue de NULL écrite par son propre lien reste son origine');
		$this->assertEquals(Member::SERIES_COLUMNS_CREATE, Member::getSeriesColumnsOrigin([]), 'tout décoché est un réglage');
		$this->assertEquals([Member::NO_NAME, Member::VARIETY, Member::LENGTH], Member::getSeriesColumnsOrigin([Member::NO_NAME, Member::VARIETY, Member::LENGTH]), 'reçue avant l\'assolement : déjà à l\'origine, le lien reste caché');
		$this->assertEquals([Member::NO_NAME, Member::VARIETY, Member::SOIL, Member::LENGTH], Member::getSeriesColumnsOrigin([Member::SOIL, Member::LENGTH]), 'réglé : le retour allume l\'assolement');

	}

	public function testCheck(): void {

		$this->assertTrue(Member::model()->check('viewSeriesColumns', NULL), 'NULL');
		$this->assertTrue(Member::model()->check('viewSeriesColumns', []), 'liste vide');
		$this->assertTrue(Member::model()->check('viewSeriesColumns', Member::SERIES_COLUMNS), 'toutes');

		foreach([
			'inconnue' => [Member::VARIETY, 'inconnue'],
			'doublon' => [Member::LENGTH, Member::LENGTH],
			'désordre' => [Member::AREA, Member::VARIETY],
		] as $case => $columns) {
			$fw = new \FailWatch();
			new Member()->build(['viewSeriesColumns'], ['viewSeriesColumns' => $columns]);
			$this->assertTrue($fw->has('Member::viewSeriesColumns.columns'), 'refusé : '.$case);
		}

	}

	public function testCheckTables(): void {

		$fw = new \FailWatch();
		new Member()->build(['viewSeriesTables'], ['viewSeriesTables' => [Member::HARVESTING => [Member::AREA, Member::YIELD], Member::WORKING_TIME => []]]);
		$this->assertTrue($fw->ok(), 'un réglage par tableau');

		foreach([
			'Séries' => [Member::AREA => [Member::LENGTH]],
			'inconnue' => [Member::HARVESTING => ['inconnue']],
			'détail des séries, commun aux trois écrans' => [Member::HARVESTING => [Member::SOIL]],
			'désordre' => [Member::HARVESTING => [Member::YIELD, Member::SOIL]],
			'pas une liste' => [Member::HARVESTING => 'soil'],
		] as $case => $tables) {
			$fw = new \FailWatch();
			new Member()->build(['viewSeriesTables'], ['viewSeriesTables' => $tables]);
			$this->assertTrue($fw->has('Member::viewSeriesTables.tables'), 'refusé : '.$case);
		}

	}

	public function testTableSharesLines(): void {

		$this->assertEquals(
			[Member::NO_NAME, Member::VARIETY, Member::SOIL, Member::AREA, Member::HARVESTED, Member::TOTAL, Member::YIELD, Member::YIELD_EXPECTED],
			Member::getSeriesTable(Member::HARVESTING, Member::SERIES_COLUMNS_CREATE, NULL),
			'Récoltes jamais réglé : le détail des séries de Séries, toutes les colonnes de chiffres'
		);

		$this->assertEquals(
			[Member::SOIL, Member::AREA],
			Member::getSeriesTable(Member::WORKING_TIME, [Member::SOIL, Member::LENGTH], [Member::WORKING_TIME => [Member::VARIETY, Member::AREA]]),
			'une variété gardée par le tableau avant le détail commun tombe'
		);

	}

	public function testHiddenKeepsSeries(): void {
		$this->assertEquals([Member::HARVESTING], Member::filterSeriesHidden([Member::AREA, Member::HARVESTING, 'inconnue']), 'Séries ne se masque pas');
	}

	public function testWrite(): void {

		$eUser = \user\UserLib::getByEmail(self::EMAIL_MEMBER);

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_MEMBER) === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($eUser);
		MemberLib::clearCache();

		$eStructure = StructureLib::getById(FixtureLib::F1);

		if($this->assertDecorPresent($eStructure->getMember()->notEmpty(), 'l\'adhésion de '.self::EMAIL_MEMBER.' à F1') === FALSE) {
			return;
		}

		$columns = MemberLib::setSeriesColumns($eStructure, [Member::SALES, 'inconnue', Member::VARIETY]);

		$this->assertEquals([Member::VARIETY, Member::SALES], $columns, 'rendu filtré');
		$this->assertEquals([Member::VARIETY, Member::SALES], $eStructure->getSeriesColumns(), 'lu sur l\'adhésion en mémoire');

		$stored = Member::model()
			->select('viewSeriesColumns')
			->whereId($eStructure->getMember()['id'])
			->getValue('viewSeriesColumns');

		$this->assertEquals([Member::VARIETY, Member::SALES], $stored, 'écrit en base');

		$this->assertEquals([], MemberLib::setSeriesColumns($eStructure, []), 'tout décoché');
		$this->assertEquals([], $eStructure->getSeriesColumns(), 'tout décoché, relu');

	}

	public function testCreateHidesName(): void {

		$eUser = \user\UserLib::getByEmail('decor.sans.structure@example.org');
		$eMemberAdmin = Member::model()
			->select(['role'])
			->join(\user\User::model(), 'm1.user = m2.id')
			->where('m1.structure', FixtureLib::F1)
			->where('m2.email', self::EMAIL_MEMBER)
			->get();

		if($this->assertDecorPresent($eUser->notEmpty() and $eMemberAdmin->notEmpty(), 'le compte decor.sans.structure@example.org et le rôle de '.self::EMAIL_MEMBER.' sur F1') === FALSE) {
			return;
		}

		$eMember = new Member([
			'user' => $eUser,
			'structure' => new Structure(['id' => FixtureLib::F1]),
			'role' => $eMemberAdmin['role'],
			'status' => Member::IN,
		]);

		MemberLib::create($eMember);

		$stored = Member::model()
			->select('viewSeriesColumns')
			->whereId($eMember['id'])
			->getValue('viewSeriesColumns');

		$this->assertEquals(Member::SERIES_COLUMNS_CREATE, $stored, 'une adhésion neuve cache le nom de la série');
		$this->assertEquals([Member::NO_NAME, Member::VARIETY, Member::SOIL, Member::LENGTH], Member::filterSeriesColumns($stored), 'l\'assolement allumé, déjà dans l\'ordre de l\'écran, que le retour à la vue d\'origine compare');

	}

	public function testWriteTable(): void {

		$eUser = \user\UserLib::getByEmail(self::EMAIL_MEMBER);

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_MEMBER) === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($eUser);
		MemberLib::clearCache();

		$eStructure = StructureLib::getById(FixtureLib::F1);

		if($this->assertDecorPresent($eStructure->getMember()->notEmpty(), 'l\'adhésion de '.self::EMAIL_MEMBER.' à F1') === FALSE) {
			return;
		}

		MemberLib::setSeriesColumns($eStructure, [Member::VARIETY, Member::LENGTH, Member::SALES]);

		$this->assertEquals([Member::NO_NAME, Member::SOIL, Member::AREA], MemberLib::setSeriesTable($eStructure, Member::HARVESTING, [Member::NO_NAME, Member::SOIL, Member::AREA]), 'rendu pour Récoltes');
		$this->assertEquals([Member::NO_NAME, Member::SOIL, Member::LENGTH, Member::SALES], $eStructure->getSeriesColumns(), 'le détail des séries passe à Séries, ses colonnes restent');
		$this->assertEquals([Member::NO_NAME, Member::SOIL, Member::AREA, Member::HARVESTED, Member::WORKED], Member::getSeriesTable(Member::WORKING_TIME, $eStructure->getSeriesColumns(), $eStructure->getView('viewSeriesTables')), 'et à Temps de travail');

		$stored = Member::model()
			->select('viewSeriesTables')
			->whereId($eStructure->getMember()['id'])
			->getValue('viewSeriesTables');

		$this->assertEquals([Member::HARVESTING => [Member::AREA]], $stored, 'le tableau ne garde que ses chiffres');

	}

	public function testVisitorWithoutMembership(): void {

		\user\ConnectionLib::setOnline(new \user\User());
		MemberLib::clearCache();

		$eStructure = StructureLib::getById(FixtureLib::F1);

		$this->assertEquals([Member::AREA], MemberLib::setSeriesColumns($eStructure, [Member::AREA]), 'la demande vaut pour la requête');
		$this->assertEquals(Member::SERIES_COLUMNS_DEFAULT, $eStructure->getSeriesColumns(), 'sans adhésion, rien n\'est gardé');

	}

}
?>
