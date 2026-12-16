<?php
namespace vat;

/**
 * Écarts du 3310-CA3-SD n°10963*31 et de son annexe n°10960*36 (millésime 2026) avec le millésime
 * précédent, vérifiés contre le formulaire et la notice 3310-NOT-CA3-SD (n°50449#29).
 *
 * Ne rejoue pas les formules héritées : elles sont couvertes par Ca3_2025.
 *
 * Lancement : dev/test package=vat file=Ca3_2026
 */
class Ca3_2026Test extends \Test {

	private function context(): array {

		return [
			'vatZone' => \product\ProductSetting::VAT_ZONE_FR,
			'sales' => [],
			'taxes' => [],
			'previousCredit' => 0,
			'cashLedgerSaleTax' => 0.0,
			'refundMinimum' => VatSetting::REFUND_MINIMUM_ANNUAL,
			'raw' => ['dutyFreePurchase' => 0.0, 'exportations' => 0.0, 'intracom' => 0.0, 'otherNonTaxable' => 0.0],
			'intracom' => ['base' => ['goods' => [], 'services' => []], 'tax' => ['goods' => [], 'services' => []]],
			'assetDisposal' => ['base' => [], 'tax' => []],
			// Retraits passés au journal, puis apports et retraits que seule leur fiche porte (RawLib::assetInKindFromSheet())
			'assetWithdrawal' => ['base' => [], 'tax' => []],
			'selfConsumption' => ['base' => [], 'tax' => []],
			'assetInKindSheet' => [
				\asset\Asset::CONTRIBUTION => ['base' => [], 'tax' => []],
				\asset\Asset::WITHDRAWAL => ['base' => [], 'tax' => []],
			],
			'vatReversal' => 0.0,
		];

	}

	private function compute(array $input = []): array {

		return Ca3_2026Lib::compute($this->context(), $input);

	}

	public function testResolvesToTheRightForm(): void {

		$this->assertEquals(Ca3_2026Lib::class, CerfaLib::resolve(Declaration::CA3, 2026), 'millésime exact');
		$this->assertEquals(Ca3_2027Lib::class, CerfaLib::resolve(Declaration::CA3, 2030), 'millésime postérieur : dernier connu');
		$this->assertEquals(Ca3_2025Lib::class, CerfaLib::resolve(Declaration::CA3, 2025), 'millésime précédent conservé');
		$this->assertEquals(2026, Ca3_2026Lib::getYear(), 'millésime de la classe');

	}

	/**
	 * Ligne 83 : le taux du fonds de soutien aux collectivités passe de 0,0642 % à 0,0505 %.
	 */
	public function testStructuredProductsFundRate(): void {

		$this->assertEquals(505.0, $this->compute(['4252-base' => 1000000])['4252'], 'ligne 83 - taxe au taux de 0,0505 %');

	}

	/**
	 * Lignes 59 à 60B : la base se saisit en deux colonnes, dont le total porte le taux.
	 */
	public function testOnDemandBaseIsSplitInTwoColumns(): void {

		$data = $this->compute(['4229-base-a' => 1000, '4229-base-b' => 500]);

		$this->assertEquals(1500.0, $data['4229-base'], 'ligne 59 - total a + b');
		$this->assertEquals(77.0, $data['4229'], 'ligne 59 - taxe au taux de 5,15 %');

		$this->assertEquals(
			TRUE,
			in_array('4229-base', Ca3_2026Lib::getComputedFields()),
			'ligne 59 - le total est une case dérivée'
		);

	}

	/**
	 * Les lignes retirées du formulaire ne doivent plus alimenter le total de l'annexe, même si des
	 * valeurs subsistent dans les données d'une déclaration antérieure.
	 */
	public function testRemovedLinesAreIgnored(): void {

		$data = $this->compute([
			'4315' => 1000, // ligne 62 - rente infra-marginale
			'4324' => 2000, // ligne 66 - transport aérien en Corse
			'4277' => 3000, // ligne 115 - recettes du réseau autoroutier
			'4283' => 4000, // ligne 111 - CSG machines à sous
			'4284' => 5000, // ligne 112
			'4285' => 6000, // ligne 113
		]);

		$this->assertEquals(0.0, $data['9979'], 'ligne 29 - aucune taxe assimilée due');
		$this->assertEquals(FALSE, array_key_exists('p4-contribution', $data), 'la période 4 n\'est plus calculée');

	}

	/**
	 * Ligne 130 : la taxe petits colis est pré-liquidée par la Douane, simplement reportée.
	 */
	public function testSmallParcelsTaxFeedsTheTotal(): void {

		$this->assertEquals(48.0, $this->compute(['4340' => 48])['9979'], 'ligne 29 - report de la ligne 130');

	}

	/**
	 * Ligne 65 : le solde dû au titre de 2025 se reporte sur l'acompte 2026, qui l'ajoute à son
	 * propre montant pour former la case 4226.
	 */
	public function testElectronicCommunicationsBalanceAndDeposit(): void {

		$data = $this->compute([
			'65-a' => 6000000,
			'65-b' => 0,
			'65-e' => 10000, // acomptes payés en 2025
			'65-deposit-a' => 5000,
		]);

		$this->assertEquals(1000000.0, $data['65-c'], 'ligne 65 (c) - fraction au-delà de 5 millions');
		$this->assertEquals(13000.0, $data['65-d'], 'ligne 65 (d) - taxe due au taux de 1,3 %');
		$this->assertEquals(0.0, $data['65-f'], 'ligne 65 (f) - pas d\'excédent d\'acompte');
		$this->assertEquals(3000.0, $data['65-g'], 'ligne 65 (g) - solde restant dû');
		$this->assertEquals(8000.0, $data['4226'], 'ligne 65 - acompte restant dû, solde 2025 compris');

	}

	/**
	 * Un excédent d'acompte 2025 s'impute sur l'acompte 2026 et peut l'annuler ; le reliquat reste
	 * disponible pour l'acompte suivant.
	 */
	public function testElectronicCommunicationsDepositAbsorbsExcess(): void {

		$data = $this->compute([
			'65-a' => 6000000,
			'65-e' => 20000,
			'65-deposit-a' => 5000,
		]);

		$this->assertEquals(7000.0, $data['65-f'], 'ligne 65 (f) - excédent d\'acompte, porté en montant');
		$this->assertEquals(2000.0, $data['65-deposit-c'], 'reliquat à imputer sur le prochain acompte');
		$this->assertEquals(0.0, $data['4226'], 'ligne 65 - rien à payer');

	}

	/**
	 * Ligne 65A : servie uniquement en cas de cessation d'activité en 2026.
	 */
	public function testElectronicCommunicationsCessation(): void {

		$data = $this->compute(['65a-a' => 7000000, '65a-b' => 500000, '65a-e' => 4500]);

		$this->assertEquals(1500000.0, $data['65a-c'], 'ligne 65A (c) - fraction imposable');
		$this->assertEquals(19500.0, $data['65a-d'], 'ligne 65A (d) - taxe due');
		$this->assertEquals(15000.0, $data['4026'], 'ligne 65A - solde restant dû');

	}

	/**
	 * Ligne 56A : le premier acompte de l'année impute l'excédent constaté ligne 56 et y ajoute le
	 * solde resté dû.
	 */
	public function testInfrastructureFirstDeposit(): void {

		$data = $this->compute([
			'56-a' => 1000000,
			'56-c' => 40000, // acomptes payés en 2025
			'56a-a' => 10000,
		]);

		$this->assertEquals(46000.0, $data['56-b'], 'ligne 56 (b) - taxe due au taux de 4,6 %');
		$this->assertEquals(6000.0, $data['56-e'], 'ligne 56 (e) - solde restant dû');
		$this->assertEquals(6000.0, $data['56a-d'], 'ligne 56A (d1) - report du solde');
		$this->assertEquals(16000.0, $data['4328'], 'ligne 56A - acompte restant dû');

	}

	/**
	 * Les deuxième et troisième acomptes n'imputent qu'un reliquat d'excédent.
	 */
	public function testInfrastructureNextDeposits(): void {

		$data = $this->compute(['56a-a2' => 12000, '56a-b2' => 2000]);

		$this->assertEquals(10000.0, $data['4328'], 'ligne 56A - acompte restant dû (a2 - b2)');

	}

	/**
	 * Ligne 131 : la taxe sur certains services numériques se ventile désormais en quatre
	 * composantes, dont les acomptes se déduisent.
	 */
	public function testDigitalServicesTaxHasFourComponents(): void {

		$data = $this->compute([
			'4301-a' => 100, // places de marché
			'4301-b' => 200, // mise en relation
			'4301-c' => 300, // placements
			'4301-d' => 400, // transmission de données
			'4301-e' => 250, // acomptes payés en 2025
		]);

		$this->assertEquals(750.0, $data['4301'], 'ligne 131 - solde restant dû');
		$this->assertEquals(0.0, $data['4301-excess'], 'ligne 131 - pas d\'excédent');

		$excess = $this->compute(['4301-a' => 100, '4301-e' => 400, '4300-a' => 250]);

		$this->assertEquals(300.0, $excess['4300-b'], 'ligne 133 (b) - excédent reporté');
		$this->assertEquals(0.0, $excess['4301'], 'ligne 131 - rien à payer');
		$this->assertEquals(50.0, $excess['4300-c'], 'ligne 133 - excédent restant à imputer');

	}

}
?>
