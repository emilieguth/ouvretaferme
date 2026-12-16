<?php
namespace selling;

/**
 * Une archive ne se produit que sur une période finie : produite avant sa fin, elle laisse hors de toute archive ce qui
 * s'enregistre ensuite sur la période (BOI-TVA-DECLA-30-10-30, § 220). Mesuré en dev le 15/10/2026, 8 archives de
 * ventes sur 39 avaient été produites avant la fin de leur période.
 *
 * Une vente entre dans l'archive de la période où elle est sécurisée, dernier jour compris : prise à sa création, une
 * vente sécurisée après l'archive de sa période n'entrait dans aucune (archive 5 d'une structure : 7 ventes au 12/03/2026,
 * 41 sur la même période au 15/10). Une vente sécurisée avant que `securedAt` existe se prend à sa création.
 *
 * Lancement : dev/test package=selling file=ArchivePeriod
 */
class ArchivePeriodTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ArchiveModel();
	}

	public function testPeriodNotOverIsRefused(): void {

		$this->setClock('2026-10-15 10:00:00');

		$this->assertEquals(TRUE, $this->build('2026-10-01', '2026-10-15')->has('Archive::to.notOver'), 'une période qui finit aujourd\'hui est refusée');
		$this->assertEquals(TRUE, $this->build('2026-01-01', '2026-12-31')->has('Archive::to.notOver'), 'une période qui finit après aujourd\'hui est refusée');

	}

	public function testPeriodOverIsAccepted(): void {

		$this->setClock('2026-10-15 10:00:00');

		$fw = $this->build('2026-09-01', '2026-10-14');

		$this->assertEquals(FALSE, $fw->has('Archive::to.notOver'), 'une période finie hier est acceptée');
		$this->assertEquals(FALSE, $fw->ko(), 'une période finie hier ne lève aucun refus');

	}

	public function testSaleFallsInPeriodOfSecuring(): void {

		$eSale = $this->createSaleSecured('2026-03-10 09:00:00', '2026-04-02 18:00:00');

		$this->assertEquals(FALSE, $this->isArchived($eSale, '2026-03-01', '2026-03-31'), 'la vente sécurisée en avril n\'est pas dans l\'archive de mars, où elle a été créée');
		$this->assertEquals(TRUE, $this->isArchived($eSale, '2026-04-01', '2026-04-30'), 'elle est dans l\'archive d\'avril, où elle a été sécurisée');

	}

	public function testSaleWithoutSecuredAtFallsInPeriodOfCreation(): void {

		$eSale = $this->createSaleSecured('2026-03-10 09:00:00', NULL);

		$this->assertEquals(TRUE, $this->isArchived($eSale, '2026-03-01', '2026-03-31'), 'la vente sécurisée sans date de sécurisation est dans l\'archive de sa création');

	}

	public function testLastDayIsArchived(): void {

		$eSale = $this->createSaleSecured('2026-03-31 17:00:00', '2026-03-31 17:30:00');

		$this->assertEquals(TRUE, $this->isArchived($eSale, '2026-03-01', '2026-03-31'), 'la vente sécurisée le dernier jour de la période est dans l\'archive');

	}

	/**
	 * Réserve de la sécurité du 23/10 (caisse, lot R5) : l'heure où une vente d'appareil a été commencée est postée par
	 * l'appareil hors du sceau. La colonne « Date » de l'archive date une vente d'appareil par son paiement, qui est
	 * scellé, et une vente faite en ligne par sa création.
	 */
	public function testDeviceSaleIsDatedByItsPayment(): void {

		$eSaleDevice = $this->createSaleSecured('2026-03-10 08:51:00', '2026-03-10 18:00:00');
		$eSale = $this->createSaleSecured('2026-03-10 08:52:00', '2026-03-10 18:00:00');

		// Écrit en direct : un service et un paiement d'appareil demanderaient tout l'envoi signé, alors que seule la
		// présence d'un appareil choisit la date
		$eMarketDevice = new MarketDevice([
			'structure' => $this->eStructure,
			'market' => $eSaleDevice,
			'key' => '7c2e4a19-5b3d-4f86-a1c7-9e0d2b6f8a31',
			'user' => \user\ConnectionLib::getOnline(),
		]);

		MarketDevice::model()->insert($eMarketDevice);

		Sale::model()->update($eSaleDevice, [
			'marketDevice' => $eMarketDevice,
			'soldAt' => '2026-03-10 08:58:00',
		]);

		$dates = $this->getDates('2026-03-01', '2026-03-31');

		$this->assertEquals('2026-03-10 08:58', $dates[ArchiveUi::getSaleReference($eSaleDevice)], 'la vente d\'appareil est datée par son paiement');
		$this->assertEquals('2026-03-10 08:52', $dates[ArchiveUi::getSaleReference($eSale)], 'la vente faite en ligne est datée par sa création');

	}

	/** La colonne « Date » de l'archive, par référence de vente. */
	private function getDates(string $from, string $to): array {

		$output = ArchiveLib::getCsv(new Archive([
			'structure' => $this->eStructure,
			'from' => $from,
			'to' => $to,
		]));

		return array_column($output, 2, 0);

	}

	private function createSaleSecured(string $createdAt, ?string $securedAt): Sale {

		$eSale = $this->createSale();

		// Écrit en direct : les deux dates sont posées par le cadriciel à l'instant du geste, et le cas porte justement
		// sur une sécurisation éloignée de la création, ou sans date pour une vente sécurisée avant que la colonne existe.
		Sale::model()->update($eSale, [
			'secured' => TRUE,
			'createdAt' => $createdAt,
			'securedAt' => $securedAt,
		]);

		return $eSale;

	}

	private function isArchived(Sale $eSale, string $from, string $to): bool {

		$output = ArchiveLib::getCsv(new Archive([
			'structure' => $this->eStructure,
			'from' => $from,
			'to' => $to,
		]));

		return in_array(ArchiveUi::getSaleReference($eSale), array_column($output, 0), TRUE);

	}

	private function build(string $from, string $to): \FailWatch {

		$fw = new \FailWatch();

		new Archive()->build(ArchiveLib::getPropertiesCreate(), [
			'from' => $from,
			'to' => $to,
		]);

		return $fw;

	}

}
?>
