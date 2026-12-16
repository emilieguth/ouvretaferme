<?php
namespace asset;

/**
 * Le registre d'un exercice (`AssetLib::getAssetsByFinancialYear()`) ne porte une fiche sans reprise qu'une fois
 * le bien acquis. Une fiche acquise et mise en service dans l'exercice suivant n'est pas au registre de celui qui
 * le précède, dont le plan ne porte pas forcément son compte : le registre levait alors sur le libellé du compte.
 *
 * La borne tient à la date d'achat, ni à la tenue ni à l'assujettissement : chaque cas se joue dans les quatre régimes.
 *
 * Lancement : dev/test package=asset file=RegisterYear
 */
class RegisterYearTest extends SaleFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	public function testAssetAcquiredNextYearIsNotInTheRegister(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');
		$eFinancialYearNext = $this->findFinancialYearByYear('2027');

		// La date d'achat de la fiche ne peut pas être future.
		$this->setClock('2027-03-15 12:00:00');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eFinancialYear, $eFinancialYearNext) {

			$label = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);
			$this->setRegime($eFinancialYearNext, $accountingMode, $hasVat);

			$eAsset = self::asset($eFinancialYearNext, [
				'acquisitionDate' => '2027-03-01',
				'startDate' => '2027-03-01',
			]);

			$this->assertFalse(
				in_array($eAsset['id'], AssetLib::getAssetsByFinancialYear($eFinancialYear)->getIds()),
				$label.', la fiche acquise en 2027 n\'est pas au registre de 2026'
			);

			$this->assertTrue(
				in_array($eAsset['id'], AssetLib::getAssetsByFinancialYear($eFinancialYearNext)->getIds()),
				$label.', la fiche acquise en 2027 est au registre de 2027'
			);

		});

	}

	public function testAssetAcquiredBeforeItsStartIsInTheRegister(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');
		$eFinancialYearNext = $this->findFinancialYearByYear('2027');

		$this->setClock('2027-03-15 12:00:00');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eFinancialYear, $eFinancialYearNext) {

			$label = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);
			$this->setRegime($eFinancialYearNext, $accountingMode, $hasVat);

			// Acquis en 2026, mis en service en 2027 : le bien est à l'actif dès son achat.
			$eAsset = self::asset($eFinancialYear, [
				'acquisitionDate' => '2026-11-20',
				'startDate' => '2027-02-01',
			]);

			$this->assertTrue(
				in_array($eAsset['id'], AssetLib::getAssetsByFinancialYear($eFinancialYear)->getIds()),
				$label.', la fiche acquise en 2026 et mise en service en 2027 est au registre de 2026'
			);

			$this->assertTrue(
				in_array($eAsset['id'], AssetLib::getAssetsByFinancialYear($eFinancialYearNext)->getIds()),
				$label.', elle est aussi au registre de 2027'
			);

		});

	}

}
?>
