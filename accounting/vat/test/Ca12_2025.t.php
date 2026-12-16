<?php
namespace vat;

/**
 * Écarts du 3517-S-SD n°11417*27 (millésime 2025) avec le millésime précédent, vérifiés contre le
 * formulaire et la notice 3517-S-NOT-SD (n°51306#18).
 *
 * Ne rejoue pas les formules héritées : elles sont couvertes par Ca12_2024.
 *
 * Lancement : dev/test package=vat file=Ca12_2025
 */
class Ca12_2025Test extends \Test {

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

		return Ca12_2025Lib::compute($this->context(), $input);

	}

	public function testResolvesToTheRightForm(): void {

		$this->assertEquals(Ca12_2025Lib::class, CerfaLib::resolve(Declaration::CA12, 2025), 'millésime exact');
		$this->assertEquals(Ca12_2025Lib::class, CerfaLib::resolve(Declaration::CA12, 2031), 'millésime postérieur : dernier connu');
		$this->assertEquals(Ca12_2024Lib::class, CerfaLib::resolve(Declaration::CA12, 2024), 'millésime précédent conservé');
		$this->assertEquals(2025, Ca12_2025Lib::getYear(), 'millésime de la classe');

	}

	/**
	 * Lignes 42 à 43B : la base se saisit en deux colonnes, dont le total porte le taux.
	 */
	public function testOnDemandBaseIsSplitInTwoColumns(): void {

		$data = $this->compute([
			'4229-base-a' => 1000,
			'4229-base-b' => 500,
			'4299-base-a' => 200,
			'4299-base-b' => 800,
		]);

		$this->assertEquals(1500.0, $data['4229-base'], 'ligne 42 - total a + b');
		$this->assertEquals(77.0, $data['4229'], 'ligne 42 - taxe au taux de 5,15 %');
		$this->assertEquals(1000.0, $data['4299-base'], 'ligne 43B - total a + b');
		$this->assertEquals(150.0, $data['4299'], 'ligne 43B - taxe au taux de 15 %');

	}

	/**
	 * Le total a + b est calculé : une valeur postée sur la case ne doit pas s'y substituer, sans
	 * quoi la taxe cesserait de correspondre aux deux colonnes affichées.
	 */
	public function testTotalBaseIsDerivedNotEntered(): void {

		$this->assertEquals(
			TRUE,
			in_array('4229-base', Ca12_2025Lib::getComputedFields()),
			'ligne 42 - case dérivée'
		);

		$data = $this->compute(['4229-base-a' => 1000, '4229-base-b' => 500, '4229-base' => 9999]);

		$this->assertEquals(1500.0, $data['4229-base'], 'la saisie est ignorée au profit du total des colonnes');

	}

	/**
	 * Ligne 44A supprimée : plus de contribution sur la rente infra-marginale, ni dans les cases ni
	 * dans le total du cadre IV.
	 */
	public function testInfraMarginalContributionIsGone(): void {

		$data = $this->compute(['p4-a' => 5000, 'p4-regularisation' => 100]);

		$this->assertEquals(FALSE, array_key_exists('4315', $data), 'ligne 44A - case plus calculée');
		$this->assertEquals(FALSE, array_key_exists('p4-A', $data), 'case intermédiaire absente');
		$this->assertEquals(0.0, $data['total-taxes-assimilees'], 'ligne 55 - rien à payer');

		// Une valeur héritée d'une déclaration antérieure ne doit pas se retrouver dans le total
		$this->assertEquals(0.0, $this->compute(['4315' => 4321])['total-taxes-assimilees'], 'ligne 55 - case supprimée ignorée');

		$this->assertEquals(
			FALSE,
			in_array('p4-total', Ca12_2025Lib::getComputedFields()),
			'les cases de la période 4 ne sont plus calculées'
		);

	}

	/**
	 * Ligne 45A supprimée : une valeur restée dans les données d'une déclaration antérieure ne doit
	 * plus alimenter le total.
	 */
	public function testCorsicaAirTaxIsGone(): void {

		$data = $this->compute(['4324' => 300, '4325' => 200]);

		$this->assertEquals(200.0, $data['total-taxes-assimilees'], 'ligne 55 - seule la taxe maritime compte');

	}

	/**
	 * Les lignes inchangées restent celles du millésime précédent.
	 */
	public function testInheritedLinesStillCount(): void {

		$data = $this->compute(['4213-base' => 10000, '4250-number' => 3, '4296-number' => 100]);

		$this->assertEquals(100.0, $data['4213'], 'ligne 47 - publicité au taux de 1 %');
		$this->assertEquals(375.0, $data['4250'], 'ligne 64 - agrément à 125 € par établissement');
		$this->assertEquals(54.0, $data['4296'], 'ligne 89 - boissons à 0,54 € par hectolitre');
		$this->assertEquals(529.0, $data['total-taxes-assimilees'], 'ligne 55 - total du cadre IV');

	}

}
?>
