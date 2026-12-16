<?php
namespace structure;

/**
 * Sur le bac à sable, l'écriture de l'API est ouverte à toute structure (`StructureSetting::$apiWriteOpen`,
 * décidé le 2026-11-17), hors de la bêta de l'écriture et sans que le cadriciel change : sa constante
 * `ApiSetting::IS_API_WRITE_ACTIVE` reste fermée hors dev, et c'est `Structure::acceptApiWrite()` qui ouvre.
 *
 * Le réglage est posé par main/Lime.s.php au démarrage du bac à sable : le test l'ouvre lui-même, et joue l'écriture
 * fermée par l'argument de `acceptApiWrite()`, comme `ApiKeyRight.t.php`. Ce qui garde une porte à elle reste
 * fermé : une AMAP, la comptabilité d'une structure qui ne l'a pas activée.
 *
 * Non joué ici : le démarrage sous l'environnement du bac à sable, et l'abonnement que `ApiData::authorized()`
 * exige à chaque appel, que ce réglage ne lève pas.
 *
 * Lancement : dev/test package=structure file=ApiWriteOpen
 */
class ApiWriteOpenTest extends \dev\ApiTest {

	private bool $apiWriteOpenInitial;
	private array $apiStructureBetaInitial;

	protected function getTransactionModel(): \ModuleModel {
		return Member::model();
	}

	public function setUp(): void {

		$this->apiWriteOpenInitial = StructureSetting::$apiWriteOpen;
		$this->apiStructureBetaInitial = StructureSetting::$apiStructureBeta;

		parent::setUp();

	}

	public function tearDown(): void {

		parent::tearDown();

		StructureSetting::$apiWriteOpen = $this->apiWriteOpenInitial;
		StructureSetting::$apiStructureBeta = $this->apiStructureBetaInitial;

	}

	public function testDevIsNotTheSandbox(): void {

		$this->assertEquals(ENV_DEV, LIME_ENV, 'le test tourne en dev');
		$this->assertEquals(FALSE, StructureSetting::$apiWriteOpen, 'hors du bac à sable, le réglage est fermé');

	}

	/** Le bac à sable vide la liste de la bêta, qui nomme des structures de la production. */
	public function testEmptiedBetaNamesNoStructure(): void {

		$this->assertEquals(StructureSetting::API_STRUCTURE_BETA, StructureSetting::$apiStructureBeta, 'hors du bac à sable, la liste de l\'installation est celle de la production');

		// La liste de la production est vide dans la copie publique : le test pose sa bêta, une structure du décor.
		StructureSetting::$apiStructureBeta = [FixtureLib::F2];

		$eStructureBeta = clone $this->eStructure;
		$eStructureBeta['id'] = FixtureLib::F2;

		$this->assertEquals(TRUE, $eStructureBeta->acceptApi(FALSE), 'témoin : API fermée, une structure de la bêta passe');

		StructureSetting::$apiStructureBeta = [];

		$this->assertEquals(FALSE, $eStructureBeta->acceptApi(FALSE), 'liste vidée, le même identifiant n\'ouvre plus rien');

	}

	public function testSandboxOpensWriteOutsideBeta(): void {

		$this->assertEquals(FALSE, in_array($this->eStructure['id'], StructureSetting::API_STRUCTURE_BETA), 'le décor n\'est pas une structure de la bêta');
		$this->assertEquals(FALSE, $this->eStructure->acceptApiWrite(FALSE), 'témoin : écriture fermée, hors bêta, hors bac à sable');

		StructureSetting::$apiWriteOpen = TRUE;

		$this->assertEquals(TRUE, $this->eStructure->acceptApiWrite(FALSE), 'sur le bac à sable, l\'écriture s\'ouvre sans la bêta');

		foreach(['general', 'production', 'commercialisation'] as $domain) {
			$this->assertEquals(TRUE, $this->eStructure->acceptApiScope($domain.':write', FALSE), $domain.':write, proposé à une clé et accepté à l\'appel');
		}

	}

	public function testSandboxKeepsTheOtherDoors(): void {

		StructureSetting::$apiWriteOpen = TRUE;

		$eStructureAmap = clone $this->eStructure;
		$eStructureAmap['type'] = Structure::AMAP;

		$this->assertEquals(FALSE, $eStructureAmap->acceptApiWrite(FALSE), 'une AMAP reste refusée');

		$this->assertEquals(TRUE, $this->eStructure->acceptApiScope('accounting:write', FALSE), 'témoin : le décor a la comptabilité, son écriture s\'ouvre');

		$this->eStructure->conf(Feature::class)['hasAccounting'] = FALSE;

		$this->assertEquals(FALSE, $this->eStructure->acceptApiScope('accounting:write', FALSE), 'la comptabilité reste fermée à la structure qui ne l\'a pas activée');

		FeatureLib::forget($this->eStructure);

	}

}
?>
