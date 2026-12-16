<?php
namespace product;

/**
 * Ce que deviennent les produits quand l'adresse d'une structure change sa zone de TVA : les
 * correspondances de clés confirmées le 2026-10-29 (CGI, art. 294 et 296), les taux qu'elles
 * changent tels que les messages les disent, le taux par défaut des ventes, puis l'écriture de
 * masse sur une structure du décor, produits supprimés compris.
 *
 * Les écritures vivent dans une transaction annulée par tearDown().
 *
 * Lancement : dev/test package=product file=VatRealignment
 */
class VatRealignmentTest extends \dev\TransactionTest {

	/** F1 du décor, en métropole */
	const STRUCTURE = \structure\FixtureLib::F1;

	protected function getTransactionModel(): \ModuleModel {
		return Product::model();
	}

	public function testOnlyAFrenchZoneChangeRealigns(): void {

		$this->assertTrue(ProductSetting::isVatZoneChange(ProductSetting::VAT_ZONE_FR, ProductSetting::VAT_ZONE_DOM), 'de la métropole vers La Réunion');
		$this->assertTrue(ProductSetting::isVatZoneChange(ProductSetting::VAT_ZONE_DOM, ProductSetting::VAT_ZONE_DOM_EXEMPT), 'de La Réunion vers la Guyane');
		$this->assertFalse(ProductSetting::isVatZoneChange(ProductSetting::VAT_ZONE_DOM, ProductSetting::VAT_ZONE_DOM), 'de La Réunion vers la Guadeloupe, même grille');
		$this->assertTrue(ProductSetting::isVatZoneChange(ProductSetting::VAT_ZONE_FR, NULL), 'vers un pays sans grille');
		$this->assertFalse(ProductSetting::isVatZoneChange(NULL, ProductSetting::VAT_ZONE_FR), 'depuis un pays sans grille, le taux inconnu existe partout');
		$this->assertTrue(ProductSetting::isVatZoneChange(ProductSetting::VAT_ZONE_FR, ProductSetting::VAT_ZONE_FR_UNKNOWN), 'vers Saint-Pierre-et-Miquelon');
		$this->assertTrue(ProductSetting::isVatZoneChange(ProductSetting::VAT_ZONE_FR_UNKNOWN, ProductSetting::VAT_ZONE_FR), 'depuis Saint-Pierre-et-Miquelon, le taux par défaut change');
		$this->assertTrue(ProductSetting::isVatZoneChange(ProductSetting::VAT_ZONE_FR_UNKNOWN, NULL), 'de Saint-Pierre-et-Miquelon vers un pays sans grille, le 0 % n\'y existe plus');
		$this->assertFalse(ProductSetting::isVatZoneChange(NULL, ProductSetting::VAT_ZONE_FR_UNKNOWN), 'd\'un pays sans grille vers Saint-Pierre-et-Miquelon');
		$this->assertFalse(ProductSetting::isVatZoneChange(ProductSetting::VAT_ZONE_FR, ProductSetting::VAT_ZONE_BE), 'vers la Belgique, par le pays');

		$this->assertEquals([], ProductSetting::getVatRealignment(ProductSetting::VAT_ZONE_FR, ProductSetting::VAT_ZONE_BE), 'aucune correspondance hors des zones françaises');
		$this->assertEquals([0 => ProductSetting::VAT_UNKNOWN, 1 => ProductSetting::VAT_UNKNOWN, 2 => ProductSetting::VAT_UNKNOWN, 3 => ProductSetting::VAT_UNKNOWN, 4 => ProductSetting::VAT_UNKNOWN], ProductSetting::getVatRealignment(ProductSetting::VAT_ZONE_FR, ProductSetting::VAT_ZONE_FR_UNKNOWN), 'vers Saint-Pierre-et-Miquelon, tout est à reparamétrer, 0 % compris');
		$this->assertEquals([0 => ProductSetting::VAT_UNKNOWN], ProductSetting::getVatRealignment(ProductSetting::VAT_ZONE_FR_UNKNOWN, NULL), 'de Saint-Pierre-et-Miquelon vers un pays sans grille, le 0 % devient inconnu');
		$this->assertEquals([0 => ProductSetting::VAT_UNKNOWN], ProductSetting::getVatRealignment(ProductSetting::VAT_ZONE_FR_UNKNOWN, ProductSetting::VAT_ZONE_FR), 'de Saint-Pierre-et-Miquelon vers la métropole, le 0 % devient inconnu, rien n\'en disant le taux');

	}

	/**
	 * Chaque clé de la grille d'avant arrive dans la grille d'après : une clé hors de la grille lève
	 * à toute relecture du taux.
	 */
	public function testEveryKeyLandsInTheNewGrid(): void {

		$vatZones = [ProductSetting::VAT_ZONE_FR, ProductSetting::VAT_ZONE_FR_UNKNOWN, ProductSetting::VAT_ZONE_DOM, ProductSetting::VAT_ZONE_DOM_EXEMPT];

		foreach($vatZones as $vatZoneFrom) {

			foreach([...$vatZones, NULL] as $vatZoneTo) {

				if($vatZoneFrom === $vatZoneTo) {
					continue;
				}

				$vatRealignment = ProductSetting::getVatRealignment($vatZoneFrom, $vatZoneTo);
				$vatRatesTo = ProductSetting::getVatRatesByZone($vatZoneTo);

				foreach(array_keys(ProductSetting::getVatRatesByZone($vatZoneFrom)) as $vat) {
					$this->assertTrue(array_key_exists($vatRealignment[$vat] ?? $vat, $vatRatesTo), 'la clé '.$vat.' de '.$vatZoneFrom.' existe dans la grille de '.$vatZoneTo);
				}

			}

		}

	}

	/**
	 * Les exemples de la planche : 9 produits à 5,5 %, 2 à 10 % et 2 à 20 %, puis 11 à 2,1 % et 2 à
	 * 8,5 % au retour.
	 */
	public function testRateChangesFollowTheMessages(): void {

		$moves = [
			0 => ['vat' => 0, 'products' => 4],
			2 => ['vat' => 1, 'products' => 9],
			3 => ['vat' => 1, 'products' => 2],
			4 => ['vat' => 4, 'products' => 2],
			ProductSetting::VAT_UNKNOWN => ['vat' => ProductSetting::VAT_UNKNOWN, 'products' => 1],
		];

		$this->assertEquals([
			[
				['from' => 5.5, 'to' => 2.1, 'products' => 9],
				['from' => 10, 'to' => 2.1, 'products' => 2],
				['from' => 20, 'to' => 8.5, 'products' => 2],
			],
			[]
		], ProductSetting::getVatRateChanges($moves, ProductSetting::VAT_ZONE_FR, ProductSetting::VAT_ZONE_DOM), 'vers La Réunion, le 0 % et le taux inconnu ne sont pas cités');

		$moves = [
			1 => ['vat' => ProductSetting::VAT_UNKNOWN, 'products' => 10],
			5 => ['vat' => ProductSetting::VAT_UNKNOWN, 'products' => 1],
			4 => ['vat' => 4, 'products' => 2],
		];

		$this->assertEquals([
			[
				['from' => 8.5, 'to' => 20, 'products' => 2],
			],
			[
				['from' => 2.1, 'products' => 10],
				['from' => 1.75, 'products' => 1],
			]
		], ProductSetting::getVatRateChanges($moves, ProductSetting::VAT_ZONE_DOM, ProductSetting::VAT_ZONE_FR), 'vers la métropole, le 2,1 % et le 1,75 % sont à reparamétrer');

		$moves = [
			0 => ['vat' => ProductSetting::VAT_UNKNOWN, 'products' => 4],
			2 => ['vat' => ProductSetting::VAT_UNKNOWN, 'products' => 9],
			ProductSetting::VAT_UNKNOWN => ['vat' => ProductSetting::VAT_UNKNOWN, 'products' => 1],
		];

		$this->assertEquals([
			[],
			[
				['from' => 5.5, 'products' => 9],
				['from' => 0, 'products' => 4],
			]
		], ProductSetting::getVatRateChanges($moves, ProductSetting::VAT_ZONE_FR, NULL), 'vers une adresse sans grille, tout taux est à reparamétrer, 0 % compris');

	}

	public function testDefaultVatFollowsTheStartVat(): void {

		$cases = [
			'le 5,5 % de départ de la métropole devient le 2,1 % de La Réunion' => [2, ProductSetting::VAT_ZONE_FR, ProductSetting::VAT_ZONE_DOM, 1],
			'le 20 % choisi en métropole garde sa clé à La Réunion' => [4, ProductSetting::VAT_ZONE_FR, ProductSetting::VAT_ZONE_DOM, 4],
			'le 2,1 % de La Réunion, inconnu en métropole, prend le 5,5 % de départ' => [1, ProductSetting::VAT_ZONE_DOM, ProductSetting::VAT_ZONE_FR, 2],
			'le 1,75 % de La Réunion, inconnu en métropole, prend le 5,5 % de départ' => [5, ProductSetting::VAT_ZONE_DOM, ProductSetting::VAT_ZONE_FR, 2],
			'le 0 % de départ de la Guyane prend le 2,1 % de départ de La Réunion' => [0, ProductSetting::VAT_ZONE_DOM_EXEMPT, ProductSetting::VAT_ZONE_DOM, 1],
			'le 0 % de départ de la Guyane prend le 5,5 % de départ de la métropole' => [0, ProductSetting::VAT_ZONE_DOM_EXEMPT, ProductSetting::VAT_ZONE_FR, 2],
			'le 20 % devient inconnu en Guyane, qui part de 0 %' => [4, ProductSetting::VAT_ZONE_FR, ProductSetting::VAT_ZONE_DOM_EXEMPT, 0],
			'tout devient inconnu sans grille' => [4, ProductSetting::VAT_ZONE_FR, NULL, ProductSetting::VAT_UNKNOWN],
			'le 20 % devient inconnu à Saint-Pierre-et-Miquelon' => [4, ProductSetting::VAT_ZONE_FR, ProductSetting::VAT_ZONE_FR_UNKNOWN, ProductSetting::VAT_UNKNOWN],
			'le taux inconnu de Saint-Pierre-et-Miquelon prend le 5,5 % de départ de la métropole' => [ProductSetting::VAT_UNKNOWN, ProductSetting::VAT_ZONE_FR_UNKNOWN, ProductSetting::VAT_ZONE_FR, 2],
			'le 0 % de départ de la Guyane devient inconnu à Saint-Barthélemy, qui n\'a pas de départ' => [0, ProductSetting::VAT_ZONE_DOM_EXEMPT, ProductSetting::VAT_ZONE_FR_UNKNOWN, ProductSetting::VAT_UNKNOWN],
			'le 5,5 % de départ de la métropole devient inconnu à Saint-Barthélemy, qui ne le porte pas' => [2, ProductSetting::VAT_ZONE_FR, ProductSetting::VAT_ZONE_FR_UNKNOWN, ProductSetting::VAT_UNKNOWN],
			'le 0 % choisi en métropole devient inconnu à Saint-Barthélemy' => [0, ProductSetting::VAT_ZONE_FR, ProductSetting::VAT_ZONE_FR_UNKNOWN, ProductSetting::VAT_UNKNOWN],
			'le 0 % de Saint-Barthélemy prend le 2,1 % de départ de La Réunion, comme au retour direct de la Guyane' => [0, ProductSetting::VAT_ZONE_FR_UNKNOWN, ProductSetting::VAT_ZONE_DOM, 1],
			'le 0 % de Saint-Barthélemy prend le 5,5 % de départ de la métropole' => [0, ProductSetting::VAT_ZONE_FR_UNKNOWN, ProductSetting::VAT_ZONE_FR, 2],
			'le 0 % de Saint-Barthélemy devient inconnu en Guyane, qui part de 0 %' => [0, ProductSetting::VAT_ZONE_FR_UNKNOWN, ProductSetting::VAT_ZONE_DOM_EXEMPT, 0],
		];

		foreach([ProductSetting::VAT_ZONE_DOM, ProductSetting::VAT_ZONE_FR] as $vatZoneTo) {

			$defaultVatUnread = ProductSetting::getDefaultVatRealigned(ProductSetting::getDefaultVatRealigned(0, ProductSetting::VAT_ZONE_DOM_EXEMPT, ProductSetting::VAT_ZONE_FR_UNKNOWN), ProductSetting::VAT_ZONE_FR_UNKNOWN, $vatZoneTo);

			$this->assertEquals(ProductSetting::getDefaultVatRealigned(0, ProductSetting::VAT_ZONE_DOM_EXEMPT, $vatZoneTo), $defaultVatUnread, 'de la Guyane vers '.$vatZoneTo.', le passage par Saint-Barthélemy rend le taux du retour direct');

		}

		foreach($cases as $label => [$defaultVat, $vatZoneFrom, $vatZoneTo, $expected]) {
			$this->assertEquals($expected, ProductSetting::getDefaultVatRealigned($defaultVat, $vatZoneFrom, $vatZoneTo), $label);
		}

	}

	public function testStartVatRateIsNeverUnknown(): void {

		$this->assertEquals(2.1, ProductSetting::getStartVatRate(1, ProductSetting::VAT_ZONE_DOM), 'le 2,1 % de La Réunion');
		$this->assertEquals(5.5, ProductSetting::getStartVatRate(2, ProductSetting::VAT_ZONE_FR), 'le 5,5 % de la métropole');
		$this->assertEquals(NULL, ProductSetting::getStartVatRate(ProductSetting::VAT_UNKNOWN, NULL), 'sans grille, le taux inconnu que la grille compte à 0 n\'est pas un taux de départ');
		$this->assertEquals(NULL, ProductSetting::getStartVatRate(NULL, ProductSetting::VAT_ZONE_FR), 'sans application commerciale, aucun taux par défaut');
		$this->assertEquals(NULL, ProductSetting::getStartVatRate(ProductSetting::VAT_UNKNOWN, ProductSetting::VAT_ZONE_FR_UNKNOWN), 'à Saint-Pierre-et-Miquelon, aucun taux de départ');

	}

	/**
	 * Le changement que disent l'avertissement et le message, lu sur deux adresses construites en
	 * mémoire : il ne dépend que d'elles et des déplacements de clés.
	 */
	public function testVatZoneChangeNamesBothAddresses(): void {

		$eStructureFrom = new \structure\Structure(['legalCountry' => new \user\Country(['id' => \user\UserSetting::FR]), 'legalPostcode' => '75001']);
		$eStructureTo = new \structure\Structure(['legalCountry' => new \user\Country(['id' => \user\UserSetting::FR]), 'legalPostcode' => '97400']);

		$this->assertEquals([
			'vatZoneFrom' => ProductSetting::VAT_ZONE_FR,
			'vatZoneTo' => ProductSetting::VAT_ZONE_DOM,
			'vatCountryFrom' => \user\UserSetting::FR,
			'vatCountryTo' => \user\UserSetting::RE,
			'changes' => [['from' => 5.5, 'to' => 2.1, 'products' => 9]],
			'unknown' => [],
			'products' => 13,
			'allUnknown' => FALSE,
		], ProductSetting::getVatZoneChange($eStructureFrom, $eStructureTo, [0 => ['vat' => 0, 'products' => 4], 2 => ['vat' => 1, 'products' => 9]]), 'de la métropole à La Réunion, les produits à 0 % comptés parmi tous les produits');

		$eStructureTo['legalPostcode'] = '97500';

		$moves = [2 => ['vat' => ProductSetting::VAT_UNKNOWN, 'products' => 9]];

		$this->assertEquals(
			[ProductSetting::VAT_ZONE_FR_UNKNOWN, \user\UserSetting::PM, [], [['from' => 5.5, 'products' => 9]], 9, TRUE],
			array_values(array_diff_key(ProductSetting::getVatZoneChange($eStructureFrom, $eStructureTo, $moves), ['vatZoneFrom' => TRUE, 'vatCountryFrom' => TRUE])),
			'vers Saint-Pierre-et-Miquelon par le code postal, tout à reparamétrer'
		);

		$eStructureTo['legalPostcode'] = '97133';

		$this->assertEquals(
			[ProductSetting::VAT_ZONE_FR_UNKNOWN, NULL],
			array_values(array_intersect_key(ProductSetting::getVatZoneChange($eStructureFrom, $eStructureTo, $moves), ['vatZoneTo' => TRUE, 'vatCountryTo' => TRUE])),
			'Saint-Barthélemy, sans pays de TVA, est un territoire français dont le régime n\'est pas lu'
		);

		$cases = [
			'Saint-Pierre-et-Miquelon déclaré comme pays' => [\user\UserSetting::PM, ProductSetting::VAT_ZONE_FR_UNKNOWN],
			'les Terres australes déclarées comme pays' => [\user\UserSetting::TF, ProductSetting::VAT_ZONE_FR_UNKNOWN],
			'l\'Espagne (68) reste sans grille' => [68, NULL],
			'une structure qui n\'a pas dit son pays reste sans grille' => [NULL, NULL],
		];

		foreach($cases as $label => [$country, $expected]) {

			$eStructure = new \structure\Structure([
				'legalCountry' => ($country === NULL) ? new \user\Country() : new \user\Country(['id' => $country]),
				'legalPostcode' => '97500',
			]);

			$this->assertEquals($expected, $eStructure->getVatZone(), $label);

		}

	}

	/**
	 * Depuis ou vers une zone qui n'a que le 0 %, la Guyane, Mayotte ou un territoire dont le régime
	 * n'est pas lu, aucun taux ne dit celui de chaque produit : tous deviennent inconnus, 0 % compris,
	 * décidé le 2026-10-30. Entre zones qui ont leurs taux, les correspondances restent.
	 */
	public function testZoneWithoutRatesLeavesEveryProductToSet(): void {

		$cases = [
			'de la métropole à la Guyane' => [ProductSetting::VAT_ZONE_FR, ProductSetting::VAT_ZONE_DOM_EXEMPT, [0, 1, 2, 3, 4]],
			'de La Réunion à la Guyane' => [ProductSetting::VAT_ZONE_DOM, ProductSetting::VAT_ZONE_DOM_EXEMPT, [0, 5, 1, 4]],
			'de la Guyane à La Réunion' => [ProductSetting::VAT_ZONE_DOM_EXEMPT, ProductSetting::VAT_ZONE_DOM, [0]],
			'de la Guyane à la métropole' => [ProductSetting::VAT_ZONE_DOM_EXEMPT, ProductSetting::VAT_ZONE_FR, [0]],
			'de Saint-Barthélemy à la métropole' => [ProductSetting::VAT_ZONE_FR_UNKNOWN, ProductSetting::VAT_ZONE_FR, [0]],
			'de Saint-Barthélemy à La Réunion' => [ProductSetting::VAT_ZONE_FR_UNKNOWN, ProductSetting::VAT_ZONE_DOM, [0]],
			'de la Guyane à Saint-Barthélemy' => [ProductSetting::VAT_ZONE_DOM_EXEMPT, ProductSetting::VAT_ZONE_FR_UNKNOWN, [0]],
			'de La Réunion à Saint-Barthélemy' => [ProductSetting::VAT_ZONE_DOM, ProductSetting::VAT_ZONE_FR_UNKNOWN, [0, 5, 1, 4]],
		];

		foreach($cases as $label => [$vatZoneFrom, $vatZoneTo, $vats]) {
			$this->assertEquals(array_fill_keys($vats, ProductSetting::VAT_UNKNOWN), ProductSetting::getVatRealignment($vatZoneFrom, $vatZoneTo), $label.', tous les taux deviennent inconnus');
		}

		$eStructureExempt = new \structure\Structure(['legalCountry' => new \user\Country(['id' => \user\UserSetting::FR]), 'legalPostcode' => '97300']);
		$eStructureReunion = new \structure\Structure(['legalCountry' => new \user\Country(['id' => \user\UserSetting::FR]), 'legalPostcode' => '97400']);
		$eStructureUnread = new \structure\Structure(['legalCountry' => new \user\Country(['id' => \user\UserSetting::FR]), 'legalPostcode' => '97133']);
		$eStructureMainland = new \structure\Structure(['legalCountry' => new \user\Country(['id' => \user\UserSetting::FR]), 'legalPostcode' => '75001']);
		$eStructureAbroad = new \structure\Structure(['legalCountry' => new \user\Country(['id' => 68]), 'legalPostcode' => '28001']);

		$moves = [0 => ['vat' => ProductSetting::VAT_UNKNOWN, 'products' => 54]];

		$this->assertTrue(ProductSetting::getVatZoneChange($eStructureExempt, $eStructureReunion, $moves)['allUnknown'], 'de la Guyane à La Réunion, un seul message');
		$this->assertTrue(ProductSetting::getVatZoneChange($eStructureReunion, $eStructureExempt, $moves)['allUnknown'], 'de La Réunion à la Guyane, de même');
		$this->assertTrue(ProductSetting::getVatZoneChange($eStructureUnread, $eStructureMainland, $moves)['allUnknown'], 'de Saint-Barthélemy à la métropole, de même');
		$this->assertTrue(ProductSetting::getVatZoneChange($eStructureMainland, $eStructureAbroad, $moves)['allUnknown'], 'vers l\'Espagne, sans grille, de même');
		$this->assertFalse(ProductSetting::getVatZoneChange($eStructureMainland, $eStructureReunion, $moves)['allUnknown'], 'de la métropole à La Réunion, les correspondances');
		$this->assertFalse(ProductSetting::getVatZoneChange($eStructureReunion, $eStructureMainland, $moves)['allUnknown'], 'de La Réunion à la métropole, de même');

	}

	/**
	 * La structure du décor passe en Guyane : chaque produit, produit supprimé compris, prend le taux
	 * inconnu, et les déplacements rendus ne comptent que les produits de la liste.
	 */
	public function testRealignmentWritesEveryProduct(): void {

		$eStructure = \structure\Structure::model()
			->select(['id', 'legalCountry', 'legalPostcode'])
			->whereId(self::STRUCTURE)
			->get();

		$isDecor = (
			$eStructure->notEmpty() and
			$eStructure->getVatZone() === ProductSetting::VAT_ZONE_FR
		);

		if($this->assertDecorPresent($isDecor, 'la structure '.self::STRUCTURE.' en métropole') === FALSE) {
			return;
		}

		// Le produit à 5,5 % que la structure passe en Guyane, posé ici : le décor ne porte aucun produit
		$eProduct = new Product([
			'structure' => $eStructure, 'status' => Product::ACTIVE, 'profile' => Product::OTHER,
			'name' => 'Réalignement de TVA', 'unit' => new Unit(), 'plant' => new \plant\Plant(),
			'duplicateOf' => new Product(), 'distribution' => Product::PRODUCTION, 'vat' => 2,
			'organic' => Product::NO, 'qualities' => new \Set(), 'private' => TRUE, 'privatePrice' => 2.0,
			'pro' => FALSE, 'proPrice' => NULL,
		]);
		ProductLib::create($eProduct);

		// Un produit supprimé à 20 %, copie d'un produit du décor : build() vérifierait les champs d'un
		// formulaire, et aucun formulaire ne crée un produit déjà supprimé, le cas que l'écriture de
		// masse doit atteindre.
		$eProductDeleted = clone $eProduct;
		unset($eProductDeleted['id']);
		$eProductDeleted['status'] = Product::DELETED;
		$eProductDeleted['vat'] = 4;
		Product::model()->insert($eProductDeleted);

		$productsBefore = Product::model()
			->whereStructure($eStructure)
			->whereVat('!=', ProductSetting::VAT_UNKNOWN)
			->count();

		$moves = ProductLib::realignVat($eStructure, ProductSetting::VAT_ZONE_FR, ProductSetting::VAT_ZONE_DOM_EXEMPT);

		$this->assertEquals(0, Product::model()->whereStructure($eStructure)->whereVat('!=', ProductSetting::VAT_UNKNOWN)->count(), 'aucun taux connu en Guyane, sur '.$productsBefore.' produits à réaligner');
		$this->assertEquals(ProductSetting::VAT_UNKNOWN, Product::model()->select(['vat'])->whereId($eProductDeleted['id'])->get()['vat'], 'le produit supprimé passe aussi au taux inconnu');

		foreach($moves as $vat => $move) {
			$this->assertEquals(ProductSetting::VAT_UNKNOWN, $move['vat'], 'la clé '.$vat.' va au taux inconnu');
		}

		$this->assertEquals(
			array_sum(array_column($moves, 'products')),
			Product::model()->whereStructure($eStructure)->whereVariantOf(NULL)->whereStatus('IN', Product::getManipulable())->count(),
			'les déplacements comptent les produits de la liste'
		);

	}

}
?>
