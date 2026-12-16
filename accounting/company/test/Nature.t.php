<?php
namespace company;

/**
 * Les comptes qu'une nature d'achat propose dans chaque plan : celui qui se propose d'office et ceux qui se
 * cliquent à côté. Chaque compte attendu est recopié de la table des natures validée par le produit et
 * des décisions de comptes de la spécification (R24), jamais de ce que rend le code.
 *
 * Le calcul ne lit rien en base : aucun décor.
 *
 * Lancement : dev/test package=company file=Nature
 */
class NatureTest extends \Test {

	const AGRICULTURAL = \financialYear\FinancialYear::AGRICULTURAL;
	const GENERAL = \financialYear\FinancialYear::GENERAL;
	const ASSOCIATION = \financialYear\FinancialYear::ASSOCIATION;

	/**
	 * Le compte proposé de chaque nature, dans l'ordre agricole, général, association, pour un exploitant
	 * individuel et un achat sous le seuil. Une cellule vide est une nature sans compte d'office.
	 */
	const TABLE = [
		NatureLib::SEMENCES_PLANTS => ['60112', '601', '601'],
		NatureLib::ENGRAIS_AMENDEMENTS => ['60111', '601', '601'],
		NatureLib::PROTECTION_CULTURES => ['60113', '601', '601'],
		NatureLib::ALIMENTS_ANIMAUX => ['60114', '601', '601'],
		NatureLib::PRODUITS_VETERINAIRES => ['60115', '601', '601'],
		NatureLib::HONORAIRES_VETERINAIRES => ['6225', '6226', '6226'],
		NatureLib::ANIMAUX => ['60117', '601', '601'],
		NatureLib::PRODUITS_PRODUCTEURS => ['607', '607', '607'],
		NatureLib::REPAS_BOISSONS => ['', '', ''],
		NatureLib::EMBALLAGES => ['6026', '6026', '6026'],
		NatureLib::FOURNITURES_CULTURE => ['6063', '6063', '6063'],
		NatureLib::PETIT_OUTILLAGE => ['6063', '6063', '6063'],
		NatureLib::MATERIEL_MACHINES => ['6063', '6063', '6063'],
		NatureLib::SERRES_INSTALLATIONS => ['', '', ''],
		NatureLib::VEHICULES => ['2182', '2182', '2182'],
		NatureLib::MOBILIER => ['6063', '6063', '6063'],
		NatureLib::MATERIEL_INFORMATIQUE => ['6063', '6063', '6063'],
		NatureLib::PIECES_DETACHEES => ['6063', '6063', '6063'],
		NatureLib::REPARATION_ENTRETIEN => ['6155', '6155', '6155'],
		NatureLib::QUINCAILLERIE => ['6063', '6063', '6063'],
		NatureLib::MATERIAUX_CONSTRUCTION => ['6063', '6063', '6063'],
		NatureLib::VETEMENTS_PROTECTION => ['6063', '6063', '6063'],
		NatureLib::PRODUITS_ENTRETIEN => ['6063', '6063', '6063'],
		NatureLib::FOURNITURES_BUREAU => ['6064', '6064', '6064'],
		NatureLib::ELECTRICITE => ['60613', '6061', '60612'],
		NatureLib::GAZ => ['60612', '6061', '60613'],
		NatureLib::EAU => ['60611', '6061', '60611'],
		NatureLib::CARBURANT_POMPE => ['60614', '6061', '6061'],
		NatureLib::CARBURANT_CUVE => ['602211', '60221', '60221'],
		NatureLib::HUILES_LUBRIFIANTS => ['60614', '6022', '6022'],
		NatureLib::TELECOM_INTERNET => ['626', '626', '626'],
		NatureLib::LOGICIELS => ['651', '6511', '6511'],
		NatureLib::HONORAIRES_CONSEIL => ['6226', '6226', '6226'],
		NatureLib::CONTROLES_CERTIFICATION => ['6226', '6226', '6226'],
		NatureLib::FORMATION => ['6185', '6185', '6185'],
		NatureLib::COTISATIONS => ['6286', '6281', '6281'],
		NatureLib::ASSURANCES => ['616', '616', '616'],
		NatureLib::ASSURANCE_NON_DEDUCTIBLE => ['', '', ''],
		NatureLib::ASSURANCE_EMPRUNT => ['6168', '616', '616'],
		NatureLib::FRAIS_BANCAIRES => ['627', '627', '627'],
		NatureLib::LOCATION_MATERIEL => ['6132', '6135', '6135'],
		NatureLib::FERMAGE_LOYERS => ['6131', '6132', '6132'],
		NatureLib::CHARGES_LOCATIVES => ['6141', '614', '614'],
		NatureLib::TRAVAUX_ENTREPRISE => ['6152', '6152', '6152'],
		NatureLib::FRAIS_PORT => ['6241', '6241', '6241'],
		NatureLib::ENVOIS_COLIS => ['626', '626', '626'],
		NatureLib::DEPLACEMENTS => ['6251', '6251', '6251'],
		NatureLib::COMMUNICATION => ['623', '623', '623'],
		NatureLib::ACOMPTE => ['409', '409', '4091'],
		NatureLib::CONSIGNE => ['4096', '4096', ''],
		NatureLib::PARTS_SOCIALES => ['271', '271', '271'],
		NatureLib::INDEMNITE_RECUE => ['', '', ''],
		NatureLib::ACHAT_PERSONNEL => ['108', '108', ''],
		NatureLib::AUTRE_A_CLASSER => ['', '', ''],
	];

	/**
	 * Les comptes qui se cliquent à côté du compte proposé, au plan agricole, pour un exploitant individuel
	 * et un achat sous le seuil. Une nature absente n'en a aucun.
	 */
	const OTHERS = [
		NatureLib::ANIMAUX => ['607'],
		NatureLib::PRODUITS_PRODUCTEURS => ['60228', '60225'],
		NatureLib::REPAS_BOISSONS => ['60225', '6257'],
		NatureLib::SERRES_INSTALLATIONS => ['6063', '2151', '2152'],
		NatureLib::MATERIAUX_CONSTRUCTION => ['2121', '2135', '2131', '231'],
		NatureLib::EAU => ['60615'],
		NatureLib::COTISATIONS => ['6281', '6284'],
		NatureLib::ASSURANCE_NON_DEDUCTIBLE => ['616', '108'],
		NatureLib::LOCATION_MATERIEL => ['6122'],
		NatureLib::TRAVAUX_ENTREPRISE => ['2121', '2135', '2131', '231'],
		NatureLib::ENVOIS_COLIS => ['6242'],
	];

	public function testTable(): void {

		$this->assertEquals(54, count(self::TABLE), 'les 54 natures du produit');

		foreach(self::TABLE as $nature => $accounts) {

			foreach([self::AGRICULTURAL, self::GENERAL, self::ASSOCIATION] as $position => $plan) {
				$this->assertEquals($accounts[$position], $this->getChoice($nature, $plan)['accountNumber'] ?? '', $nature.' au plan '.$plan);
			}

			$this->assertEquals(self::OTHERS[$nature] ?? [], $this->getChoice($nature)['accountNumbers'], $nature.', les comptes à côté');

		}

	}

	public function testExists(): void {

		$this->assertTrue(NatureLib::exists(NatureLib::SEMENCES_PLANTS));
		$this->assertTrue(NatureLib::exists(NatureLib::AUTRE_A_CLASSER));
		$this->assertFalse(NatureLib::exists('inconnue'));
		$this->assertEquals(54, count(NatureLib::ACCOUNTS));

	}

	/** Une serre et des travaux suivent le plan dans les comptes qu'ils mettent à côté. */
	public function testOthersByPlan(): void {

		$this->assertEquals(['6063', '21511', '21514'], $this->getChoice(NatureLib::SERRES_INSTALLATIONS, self::GENERAL)['accountNumbers']);
		$this->assertEquals(['6063', '215'], $this->getChoice(NatureLib::SERRES_INSTALLATIONS, self::ASSOCIATION)['accountNumbers']);
		$this->assertTrue($this->getChoice(NatureLib::SERRES_INSTALLATIONS)['asset'], 'une serre oppose une charge et des installations');
		$this->assertFalse($this->getChoice(NatureLib::REPAS_BOISSONS)['asset']);

		$this->assertEquals(['212', '2135', '2131', '231'], $this->getChoice(NatureLib::TRAVAUX_ENTREPRISE, self::GENERAL)['accountNumbers']);

	}

	/**
	 * Au-delà de 500 € HT, une nature qui s'immobilise ne propose plus rien d'office : l'immobilisation et
	 * la charge se cliquent. Le seuil se compare au centime.
	 */
	public function testThreshold(): void {

		$this->assertEquals('6063', $this->getChoice(NatureLib::PETIT_OUTILLAGE, amount: 500.0)['accountNumber'], '500 € tout rond reste une charge');

		$choice = $this->getChoice(NatureLib::PETIT_OUTILLAGE, amount: 500.01);

		$this->assertEquals(NULL, $choice['accountNumber'], '500,01 €');
		$this->assertEquals(['2155', '6063'], $choice['accountNumbers']);
		$this->assertTrue($choice['asset']);

		foreach([
			NatureLib::MATERIEL_MACHINES => [['2154', '6063'], ['2154', '6063'], ['2154', '6063']],
			NatureLib::MOBILIER => [['2184', '6063'], ['2184', '6063'], ['2184', '6063']],
			NatureLib::MATERIEL_INFORMATIQUE => [['2183', '6063'], ['2183', '6063'], ['2183', '6063']],
			NatureLib::LOGICIELS => [['205', '651'], ['205', '6511'], ['205', '6511']],
		] as $nature => $accountsByPlan) {

			foreach([self::AGRICULTURAL, self::GENERAL, self::ASSOCIATION] as $position => $plan) {
				$this->assertEquals($accountsByPlan[$position], $this->getChoice($nature, $plan, amount: 800.0)['accountNumbers'], $nature.' au plan '.$plan);
			}

		}

		$this->assertFalse(NatureLib::exceeds(1500.01 / 3), '1 500,01 € pour trois unités');
		$this->assertTrue(NatureLib::exceeds(500.005), 'un demi-centime s\'arrondit au centime supérieur');

		$this->assertEquals('2182', $this->getChoice(NatureLib::VEHICULES, amount: 300.0)['accountNumber'], 'un véhicule s\'immobilise à tout montant');
		$this->assertEquals('6155', $this->getChoice(NatureLib::REPARATION_ENTRETIEN, amount: 3000.0)['accountNumber'], 'une nature qui ne s\'immobilise pas ignore le seuil');

	}

	/**
	 * Le compte de l'exploitant (108) ne vaut que pour un exploitant individuel, et reste à cliquer quand la
	 * forme juridique est inconnue.
	 */
	public function testLegalCategory(): void {

		foreach([[1000, '108', []], [5410, NULL, []], [\structure\StructureSetting::CATEGORIE_GAEC, NULL, []], [9999, NULL, ['108']], [NULL, NULL, ['108']]] as [$legalCategory, $accountNumber, $accountNumbers]) {

			$choice = $this->getChoice(NatureLib::ACHAT_PERSONNEL, legalCategory: $legalCategory);

			$this->assertEquals($accountNumber, $choice['accountNumber'], 'achat personnel, forme '.($legalCategory ?? 'inconnue'));
			$this->assertEquals($accountNumbers, $choice['accountNumbers'], 'achat personnel, forme '.($legalCategory ?? 'inconnue'));

		}

		$this->assertEquals(NULL, $this->getChoice(NatureLib::ACHAT_PERSONNEL, self::ASSOCIATION)['accountNumber'], 'aucun compte à l\'association');

		$this->assertEquals(['616', '108'], $this->getChoice(NatureLib::ASSURANCE_NON_DEDUCTIBLE, legalCategory: 1000)['accountNumbers']);
		$this->assertEquals(['616'], $this->getChoice(NatureLib::ASSURANCE_NON_DEDUCTIBLE, legalCategory: 5410)['accountNumbers'], 'une société n\'a pas de compte de l\'exploitant');
		$this->assertEquals(['616', '108'], $this->getChoice(NatureLib::ASSURANCE_NON_DEDUCTIBLE, legalCategory: NULL)['accountNumbers']);

	}

	/**
	 * Tous les comptes d'une nature, immobilisation comprise : un compte choisi parmi eux suit la nature,
	 * un compte choisi hors d'eux devient celui de la structure (R18).
	 */
	public function testAccounts(): void {

		$this->assertEquals(['6063', '2184'], NatureLib::getAccounts(NatureLib::MOBILIER, self::AGRICULTURAL, 1000));
		$this->assertEquals(['6063', '2151', '2152'], NatureLib::getAccounts(NatureLib::SERRES_INSTALLATIONS, self::AGRICULTURAL, 1000));
		$this->assertEquals([], NatureLib::getAccounts(NatureLib::ACHAT_PERSONNEL, self::AGRICULTURAL, 5410));
		$this->assertEquals(['108'], NatureLib::getAccounts(NatureLib::ACHAT_PERSONNEL, self::AGRICULTURAL, NULL));
		$this->assertEquals([], NatureLib::getAccounts(NatureLib::AUTRE_A_CLASSER, self::AGRICULTURAL, 1000));

	}

	/** Sans précision, un exploitant individuel au plan agricole, pour un achat de 100 € HT. */
	private function getChoice(string $nature, string $plan = self::AGRICULTURAL, ?int $legalCategory = 1000, float $amount = 100.0): array {
		return NatureLib::getChoice($nature, $plan, $legalCategory, $amount);
	}

}
?>
