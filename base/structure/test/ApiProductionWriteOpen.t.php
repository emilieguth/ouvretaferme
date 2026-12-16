<?php
namespace structure;

/**
 * L'écriture de la production s'ouvre à toute structure qui a l'API et produit, hors de la bêta de l'écriture
 * (`Structure::acceptApiScope()`, décidé le 2026-12-05). Les autres domaines restent à la bêta.
 *
 * La production se simule par les arguments : `ApiSetting::IS_API_WRITE_ACTIVE` vaut vrai en dev, et c'est la
 * valeur que lit `ApiData::acceptScope()` à chaque appel. Le test joue donc l'écriture fermée par le second
 * argument d'`acceptApiScope()` et l'argument de `getApiScopes()`, sur une structure hors bêta, le réglage du bac
 * à sable fermé, comme `ApiWriteOpen.t.php`.
 *
 * Non joué ici : un appel HTTP sous l'écriture fermée, que la constante de dev ne permet pas.
 *
 * Lancement : dev/test package=structure file=ApiProductionWriteOpen
 */
class ApiProductionWriteOpenTest extends \dev\ApiTest {

	private bool $apiWriteOpenInitial;

	protected function getTransactionModel(): \ModuleModel {
		return Member::model();
	}

	public function setUp(): void {

		$this->apiWriteOpenInitial = StructureSetting::$apiWriteOpen;
		StructureSetting::$apiWriteOpen = FALSE;

		parent::setUp();

	}

	public function tearDown(): void {

		parent::tearDown();

		StructureSetting::$apiWriteOpen = $this->apiWriteOpenInitial;

	}

	/** Les scopes d'écriture de la production : le domaine et chacun de ses usages qui s'écrivent. */
	private static function getProductionWriteScopes(): array {

		return array_values(array_filter(
			array_merge(\api\ApiSetting::PERSONAL_SCOPE_NAMES, \api\ApiSetting::OAUTH_SCOPE_NAMES),
			fn(string $scope) => (\api\ApiSetting::getDomainScope($scope) === 'production:write')
		));

	}

	private function assertDecorClosed(): bool {

		return $this->assertDecorPresent(
			in_array($this->eStructure['id'], StructureSetting::$apiStructureBeta, TRUE) === FALSE and
			$this->eStructure->acceptProduction() and
			$this->eStructure->acceptCommercialisation() and
			$this->eStructure->acceptApi() and
			$this->eStructure->acceptApiWrite(FALSE) === FALSE,
			'la structure '.static::STRUCTURE.' produit et vend, a l\'API, hors de la bêta de l\'écriture, écriture fermée'
		);

	}

	public function testProductionWriteOpensOutsideBeta(): void {

		if($this->assertDecorClosed() === FALSE) {
			return;
		}

		$scopes = self::getProductionWriteScopes();

		$this->assertEquals(7, count($scopes), 'production:write et ses six usages : '.implode(', ', $scopes));

		foreach($scopes as $scope) {
			$this->assertEquals(TRUE, $this->eStructure->acceptApiScope($scope, FALSE), $scope.', écriture fermée, hors bêta');
		}

		$this->assertEquals(TRUE, $this->eStructure->acceptApiScope('production:read', FALSE), 'la lecture suit la règle commune');

		foreach(['commercialisation:write', 'commercialisation.sales:write', 'general:write', 'general.team:write'] as $scope) {
			$this->assertEquals(FALSE, $this->eStructure->acceptApiScope($scope, FALSE), $scope.' reste à la bêta');
		}

	}

	public function testKeyPageProposesProductionWrite(): void {

		if($this->assertDecorClosed() === FALSE) {
			return;
		}

		$scopes = $this->eStructure->getApiScopes(FALSE);

		$this->assertTrue(in_array('production:write', $scopes, TRUE), 'la page des clés propose l\'écriture de la production : '.implode(', ', $scopes));
		$this->assertTrue(in_array('commercialisation:read', $scopes, TRUE), 'témoin : elle propose la lecture de la commercialisation');
		$this->assertFalse(in_array('commercialisation:write', $scopes, TRUE), 'elle ne propose pas son écriture');
		$this->assertFalse(in_array('general:write', $scopes, TRUE), 'ni celle des informations générales');

	}

	/** Une structure qui ne produit pas, ou sans API, n'écrit pas la production. */
	public function testOtherStructuresStayClosed(): void {

		if($this->assertDecorClosed() === FALSE) {
			return;
		}

		foreach([Structure::AMAP, Structure::SHOP, Structure::COMMUNITY, Structure::NETWORK] as $type) {

			$eStructureOther = clone $this->eStructure;
			$eStructureOther['type'] = $type;

			$this->assertEquals(FALSE, $eStructureOther->acceptApiScope('production:write', FALSE), $type.', production:write');
			$this->assertEquals(FALSE, $eStructureOther->acceptApiScope('production.parcel:write', FALSE), $type.', production.parcel:write');

		}

	}

}
?>
