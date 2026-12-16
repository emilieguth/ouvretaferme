<?php
namespace asset;

/**
 * Un compte lu sans exercice (`AccountLib::askByClass()`) se prend dans le plan du dernier exercice ouvert.
 * Une structure dont tous les exercices sont clos n'en a plus : la lecture se rabattait alors sur le plan
 * générique, qui ne porte pas les sous-comptes de la structure, et rendait un compte vide, sans libellé.
 * Le document des acquisitions, le registre, la simulation, l'écran des acquisitions et la fiche levaient.
 * Elle se prend désormais dans le plan du dernier exercice.
 *
 * Décor : F1, à l'engagement (`SaleFixtureTest`). Le cas clôt ses exercices ouverts dans la transaction.
 *
 * Lancement : dev/test package=asset file=AccountWithoutOpenYear
 */
class AccountWithoutOpenYearTest extends SaleFixtureTest {

	private const BUILDING_CLASS = '213831';
	private const BUILDING_DESCRIPTION = 'Bâtiment de test';
	private const LAND_CLASS = '211100';
	private const LAND_DESCRIPTION = 'Terrain de test';

	private function createAccount(\financialYear\FinancialYear $eFinancialYear, string $class, string $description): void {

		$eAccount = new \account\Account([
			// SPECIAL(user) ne se peuple pas hors session web
			'createdBy' => $this->getUser(),
		]);

		$fw = new \FailWatch();

		$eAccount->build(['financialYear', 'class', 'description'], [
			'financialYear' => $eFinancialYear['id'],
			'class' => $class,
			'description' => $description,
		]);

		$this->assertTrue($fw->ok(), 'le compte '.$class.' passe les contrôles de saisie');

		\account\AccountLib::create($eAccount);

	}

	public function testClosedYearReadsItsOwnPlan(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$eStructure = $this->getStructure();

		$this->createAccount($eFinancialYear, self::BUILDING_CLASS, self::BUILDING_DESCRIPTION);
		$this->createAccount($eFinancialYear, self::LAND_CLASS, self::LAND_DESCRIPTION);

		$this->createAsset(input: ['accountNumber' => self::BUILDING_CLASS, 'accountLabel' => self::BUILDING_CLASS.'00', 'acquisitionDate' => '2026-02-01', 'startDate' => '2026-02-01']);
		$eAssetLand = $this->createAsset(input: ['accountNumber' => self::LAND_CLASS, 'accountLabel' => self::LAND_CLASS.'00', 'acquisitionDate' => '2026-02-01', 'startDate' => '2026-02-01', 'economicMode' => Asset::WITHOUT, 'fiscalMode' => Asset::WITHOUT, 'description' => 'Terrain']);

		// Sans build() : le décor pose l'état de la structure, tous ses exercices clos, sans rejouer la clôture
		\financialYear\FinancialYear::model()
			->whereStatus(\financialYear\FinancialYear::OPEN)
			->update(['status' => \financialYear\FinancialYear::CLOSE]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$genericPlan = \company\GenericAccountLib::deferred(\company\CompanySetting::DEFAULT_PLAN);

		if(
			$this->assertDecorPresent(\financialYear\FinancialYearLib::getLastOpen()->empty(), 'aucun exercice ouvert après la clôture du décor') === FALSE or
			$this->assertDecorPresent(isset($genericPlan[self::BUILDING_CLASS]) === FALSE and isset($genericPlan[self::LAND_CLASS]) === FALSE, 'des sous-comptes absents du plan générique') === FALSE
		) {
			return;
		}

		// La lecture du plan ne dépend ni de la tenue ni de l'assujettissement : les quatre régimes le prouvent
		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eFinancialYear, $eStructure, $eAssetLand) {

			$label = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$cAsset = AssetLib::getAcquisitions($eFinancialYear, 'asset');
			$eAssetBuilding = $cAsset->find(fn(Asset $e) => $e['accountNumber'] === self::BUILDING_CLASS, limit: 1);

			$this->assertEquals(
				self::BUILDING_DESCRIPTION,
				$eAssetBuilding['account?']()->fetch()['description'],
				$label.' : sans exercice ouvert, le compte se lit dans le plan du dernier exercice'
			);

			$this->assertEquals(
				self::LAND_DESCRIPTION,
				AmortizationLib::getRegisterRow($cAsset->find(fn(Asset $e) => $e->is($eAssetLand), limit: 1), $eFinancialYear)['accountDescription'],
				$label.' : le registre trouve le compte d\'un bien non amorti'
			);

			$projection = AmortizationLib::getProjection($eFinancialYear, AmortizationLib::PROJECTION_FINANCIAL_YEARS, $eFinancialYear['endDate']);

			$this->assertEquals(
				self::BUILDING_DESCRIPTION,
				$projection['accounts'][self::BUILDING_CLASS.'00']['accountDescription'] ?? NULL,
				$label.' : la simulation trouve le compte'
			);

			$html = new RegisterUi()->getPdfTBody($eStructure, $cAsset, 'asset');

			$this->assertTrue(str_contains($html, self::BUILDING_DESCRIPTION), $label.' : le document des acquisitions porte le libellé du compte');

		});

	}

}
?>
