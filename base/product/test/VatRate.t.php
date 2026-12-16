<?php
namespace product;

/**
 * Le taux de TVA d'un produit, tel que ProductSetting::getVatRate() le rend aux écrans. Le taux
 * inconnu (`VAT_UNKNOWN`), celui des frais de livraison et des produits créés depuis un contrat
 * AMAP, n'a pas de valeur dans la grille d'un pays qui en publie une : il rend NULL, et c'est ce
 * NULL que ProductUi::getVatRate() montre comme un taux manquant. Un pays sans grille ne publie
 * qu'un taux nul et aucun plafond.
 *
 * Lecture seule : la structure du décor est lue, rien n'est écrit.
 *
 * Lancement : dev/test package=product file=VatRate
 */
class VatRateTest extends \Test {

	/** F1 du décor, française et assujettie. */
	const STRUCTURE = \structure\FixtureLib::F1;

	public function testUnknownRateIsNullWhereTheCountryHasAGrid(): void {

		$eStructure = \structure\Structure::model()
			->select(['id', 'legalCountry', 'legalPostcode'])
			->whereId(self::STRUCTURE)
			->get();

		$isDecor = (
			$eStructure->notEmpty() and
			$eStructure['legalCountry']->is(new \user\Country(['id' => \user\UserSetting::FR])) and
			$eStructure->conf()['hasVat']
		);

		if($this->assertDecorPresent($isDecor, 'la structure '.self::STRUCTURE.' française et assujettie à la TVA') === FALSE) {
			return;
		}

		$this->assertEquals(NULL, ProductSetting::getVatRate($eStructure, ProductSetting::VAT_UNKNOWN), 'le taux inconnu n\'a pas de valeur dans la grille française');
		$this->assertEquals(20.0, ProductSetting::getVatRate($eStructure, (int)ProductSetting::getStandardVat($eStructure)), 'un taux de la grille rend sa valeur');

	}

	public function testCountryWithoutGrid(): void {

		// La Suisse, hors de ProductSetting::getVatAllowed()
		$eStructure = new \structure\Structure([
			'id' => 1,
			'legalCountry' => new \user\Country(['id' => 43]),
			'legalPostcode' => NULL,
		]);

		$this->assertEquals([ProductSetting::VAT_UNKNOWN => 0], ProductSetting::getVatRates($eStructure), 'la grille d\'un pays inconnu ne porte que le taux inconnu, nul');
		$this->assertEquals(NULL, ProductSetting::getVatRateMax($eStructure), 'sans grille, aucun plafond');

	}

	/**
	 * La grille se lit sur l'adresse déclarée : le pays d'un DOM, ou la France et le code postal
	 * (CGI, art. 294 et 296). Le régime de Saint-Pierre-et-Miquelon, par son pays comme par son code
	 * postal, de Saint-Barthélemy et de Saint-Martin n'est pas lu : leur grille ne porte que le 0 % et
	 * le taux inconnu.
	 */
	public function testGridFollowsTheDeclaredAddress(): void {

		$dom = [0 => 0, 5 => 1.75, 1 => 2.1, 4 => 8.5, ProductSetting::VAT_UNKNOWN => NULL];
		$domExempt = [0 => 0, ProductSetting::VAT_UNKNOWN => NULL];
		$frUnknown = [0 => 0, ProductSetting::VAT_UNKNOWN => NULL];

		$cases = [
			'la Réunion par son pays' => [\user\UserSetting::RE, NULL, $dom, 8.5, 1],
			'la Réunion par son code postal' => [\user\UserSetting::FR, '97400', $dom, 8.5, 1],
			'la Guadeloupe par son code postal' => [\user\UserSetting::FR, '97100', $dom, 8.5, 1],
			'la Guyane par son pays' => [\user\UserSetting::GF, NULL, $domExempt, NULL, 0],
			'la Guyane par son code postal' => [\user\UserSetting::FR, '97300', $domExempt, NULL, 0],
			'Mayotte par son code postal' => [\user\UserSetting::FR, '97600', $domExempt, NULL, 0],
			'Saint-Pierre-et-Miquelon par son pays' => [\user\UserSetting::PM, NULL, $frUnknown, NULL, ProductSetting::VAT_UNKNOWN],
			'Saint-Pierre-et-Miquelon par son code postal' => [\user\UserSetting::FR, '97500', $frUnknown, NULL, ProductSetting::VAT_UNKNOWN],
			'Saint-Barthélemy par son code postal' => [\user\UserSetting::FR, '97133', $frUnknown, NULL, ProductSetting::VAT_UNKNOWN],
			'Saint-Martin par son code postal' => [\user\UserSetting::FR, '97150', $frUnknown, NULL, ProductSetting::VAT_UNKNOWN],
		];

		foreach($cases as $label => [$country, $postcode, $vatRates, $vatRateMax, $startVat]) {

			$eStructure = new \structure\Structure([
				'id' => 1,
				'legalCountry' => new \user\Country(['id' => $country]),
				'legalPostcode' => $postcode,
			]);

			$this->assertEquals($vatRates, ProductSetting::getVatRates($eStructure), 'grille de '.$label);
			$this->assertEquals($vatRateMax, ProductSetting::getVatRateMax($eStructure), 'plafond de '.$label);
			$this->assertEquals($startVat, ProductSetting::getStartVat($eStructure), 'taux de départ de '.$label);

		}

	}

	/**
	 * Un produit au taux inconnu ne propose aucun prix déduit de l'autre canal tant que la vente porte
	 * la TVA : la liste des produits le rend sans calcul, au lieu de lever sur un taux absent.
	 */
	public function testUnknownRateProposesNoMagicPrice(): void {

		$eProduct = new Product([
			'structure' => new \structure\Structure([
				'id' => 1,
				'legalCountry' => new \user\Country(['id' => \user\UserSetting::FR]),
				'legalPostcode' => '97400',
			]),
			'vat' => ProductSetting::VAT_UNKNOWN,
			'privatePrice' => 12.0,
			'proPrice' => 10.0,
		]);

		$this->assertEquals(NULL, $eProduct->calcProMagicPrice(TRUE), 'aucun prix pro déduit, la vente portant la TVA');
		$this->assertEquals(NULL, $eProduct->calcPrivateMagicPrice(TRUE), 'aucun prix particulier déduit, la vente portant la TVA');
		$this->assertEquals(12.0, $eProduct->calcProMagicPrice(FALSE), 'sans TVA, le prix particulier tel quel');
		$this->assertEquals(10.0, $eProduct->calcPrivateMagicPrice(FALSE), 'sans TVA, le prix pro tel quel');

	}

	/**
	 * Un produit stocke une clé de la grille (product.vat) : la clé du 0 % et celle du 2,1 % portent
	 * le même taux en métropole et dans les DOM, et celle du taux normal reste le taux normal. Aucun
	 * produit ne change donc de taux quand sa structure est lue dans l'autre grille.
	 */
	public function testKeysKeepTheirMeaningFromOneGridToTheOther(): void {

		$eStructureMainland = new \structure\Structure([
			'id' => 1,
			'legalCountry' => new \user\Country(['id' => \user\UserSetting::FR]),
			'legalPostcode' => '75001',
		]);

		$eStructureOverseas = new \structure\Structure([
			'id' => 1,
			'legalCountry' => new \user\Country(['id' => \user\UserSetting::FR]),
			'legalPostcode' => '97400',
		]);

		$vatRatesMainland = ProductSetting::getVatRates($eStructureMainland);
		$vatRatesOverseas = ProductSetting::getVatRates($eStructureOverseas);

		$this->assertEquals(20, $vatRatesMainland[4], 'la clé 4 porte le taux normal de métropole');
		$this->assertEquals(2, ProductSetting::getStartVat($eStructureMainland), 'le 5,5 % est le taux de départ en métropole');

		foreach([0, 1] as $key) {
			$this->assertEquals($vatRatesMainland[$key], $vatRatesOverseas[$key], 'la clé '.$key.' porte le même taux dans les deux grilles');
		}

		$this->assertEquals(ProductSetting::getStandardVat($eStructureMainland), ProductSetting::getStandardVat($eStructureOverseas), 'le taux normal a la même clé dans les deux grilles');
		$this->assertEquals([], array_intersect_key($vatRatesOverseas, [2 => TRUE, 3 => TRUE]), 'ni 5,5 % ni 10 % dans les DOM');

	}

}
?>
