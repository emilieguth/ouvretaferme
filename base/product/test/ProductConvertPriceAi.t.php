<?php
namespace product;

/**
 * Conversion d'un prix de produit entre hors taxes et toutes taxes comprises,
 * `Product::calcPriceIncludingVat()` et `Product::calcPriceExcludingVat()`.
 *
 * Un prix pro s'enregistre hors taxes à 4 décimales. Une structure qui saisit ses prix pro toutes taxes
 * comprises tape un prix au centime, et le champ de saisie lui rend ce prix depuis le hors taxes enregistré :
 * l'aller-retour doit rendre exactement le centime saisi, à tous les taux. Un arrondi simple à 4 décimales en manquait plusieurs
 * milliers par taux entre 0,01 et 1 000,00 (2 033 à 2,1 %, 5 173 à 5,5 %, 8 483 à 10 %).
 *
 * Le taux se lit dans la table du pays de la structure (`ProductSetting::getVatRates()`) et la TVA dans ses
 * réglages : le test lit la structure 4 du décor, qui facture la TVA, et la présente tour à tour française et
 * belge pour couvrir 21 %.
 *
 * Lancement : dev/test package=product file=ProductConvertPriceAi
 */
class ProductConvertPriceAiTest extends \Test {

	private function getStructure(int $country): \structure\Structure {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		$this->assertTrue($eStructure->notEmpty(), 'la structure '.\structure\FixtureLib::F1.' du décor est absente : sème-la par structure/configure/fixtureAi write=1');
		$this->assertTrue($eStructure->conf()['hasVat'], 'la structure '.\structure\FixtureLib::F1.' du décor ne facture plus la TVA : la conversion rendrait le prix tel quel et le test ne prouverait rien');

		// Le pays seul change : les taux se lisent sur l'élément, la TVA dans les réglages de la structure
		$eStructure['legalCountry'] = new \user\Country(['id' => $country]);

		return $eStructure;

	}

	private function getProduct(\structure\Structure $eStructure, float $rate): Product {

		$vat = array_search($rate, ProductSetting::getVatRates($eStructure));

		$this->assertTrue($vat !== FALSE, 'le taux '.$rate.' % est inconnu du pays '.$eStructure['legalCountry']['id']);

		return new Product([
			'structure' => $eStructure,
			'vat' => $vat
		]);

	}

	/** Chaque centime de 0,01 à 1 000,00 saisi toutes taxes comprises revient tel quel, aux taux français et belges. */
	public function testRoundTripKeepsEveryCent(): void {

		$rates = [
			\user\UserSetting::FR => [2.1, 5.5, 10, 20],
			\user\UserSetting::BE => [6, 12, 21],
		];

		foreach($rates as $country => $countryRates) {

			$eStructure = $this->getStructure($country);

			foreach($countryRates as $rate) {

				$eProduct = $this->getProduct($eStructure, $rate);
				$failed = [];

				for($cents = 1; $cents <= 100000; $cents++) {

					$price = $cents / 100;
					$priceExcludingVat = $eProduct->calcPriceExcludingVat($price);

					if($eProduct->calcPriceIncludingVat($priceExcludingVat) !== round($price, 2)) {
						$failed[] = $price;
					}

				}

				$this->assertEquals([], array_slice($failed, 0, 10), count($failed).' centimes ne reviennent pas à '.$rate.' %');

			}

		}

	}

	/** Un prix hors taxes qui ne tombe pas sur un centime toutes taxes garde ses 4 décimales. */
	public function testOffCentKeepsFourDecimals(): void {

		$eProduct = $this->getProduct($this->getStructure(\user\UserSetting::FR), 5.5);

		$this->assertEquals(2.0045, $eProduct->calcPriceIncludingVat(1.9), '1,90 HT à 5,5 % font 2,0045 TTC, loin d\'un centime');
		$this->assertEquals(3.0, $eProduct->calcPriceIncludingVat(2.8436), '2,8436 HT à 5,5 % font 2,999998 TTC, accroché à 3,00');
		$this->assertEquals(2.8436, $eProduct->calcPriceExcludingVat(3.0));
		$this->assertEquals(NULL, $eProduct->calcPriceIncludingVat(NULL));
		$this->assertEquals(NULL, $eProduct->calcPriceExcludingVat(NULL));

	}

}
?>
