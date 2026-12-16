<?php
namespace invoicing;

/**
 * Le contrôle d'intégrité des factures multi-vendeurs (DevObserverLib::getMultiSellers()) ne signale
 * qu'une structure qui a reçu sa première facture multi-vendeurs dans les 24 dernières heures
 * (createdAt) : il tourne chaque nuit, et sert à savoir si le cas est traité. Sans borne, la même
 * facture revenait dans l'alerte de chaque jour (choix du 2026-12-09) ; sans la condition de première
 * facture, une structure qui en reçoit chaque jour revenait chaque matin (choix du 2026-12-12).
 *
 * Les factures sont posées sur F2 du décor, dans la transaction du cas, de part et d'autre de la
 * borne : 25 heures et 23 heures avant l'heure de la base, que la borne lit.
 *
 * Lancement : dev/test package=invoicing file=MultiSellersRecent
 */
class MultiSellersRecentTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F2;

	const PARTNER_ID = 999999700;

	public function testAnOldInvoiceIsNotReported(): void {

		if($this->assertDecorPresent($this->countMultiSellers() === 0, 'F2 ne porte aucune facture multi-vendeurs') === FALSE) {
			return;
		}

		$this->createInvoicing(1, 'M8', new \Sql('NOW() - INTERVAL 25 HOUR'));

		$this->assertEquals(NULL, DevObserverLib::getMultiSellers($this->eStructure), 'une facture M8 posée il y a 25 heures n\'alerte pas');

	}

	public function testANewInvoiceAfterAnOldOneIsNotReported(): void {

		if($this->assertDecorPresent($this->countMultiSellers() === 0, 'F2 ne porte aucune facture multi-vendeurs') === FALSE) {
			return;
		}

		$this->createInvoicing(1, 'B8', new \Sql('NOW() - INTERVAL 25 HOUR'));
		$this->createInvoicing(2, 'M8', new \Sql('NOW() - INTERVAL 23 HOUR'));

		$this->assertEquals(NULL, DevObserverLib::getMultiSellers($this->eStructure), 'une facture M8 posée il y a 23 heures n\'alerte pas quand une facture B8 a été posée avant les 24 dernières heures');

	}

	public function testAFirstInvoiceIsReported(): void {

		if($this->assertDecorPresent($this->countMultiSellers() === 0, 'F2 ne porte aucune facture multi-vendeurs') === FALSE) {
			return;
		}

		$this->createInvoicing(1, 'B1', new \Sql('NOW() - INTERVAL 25 HOUR'));
		$this->createInvoicing(2, 'S8', new \Sql('NOW() - INTERVAL 23 HOUR'));
		$this->createInvoicing(3, 'B1', new \Sql('NOW() - INTERVAL 1 HOUR'));

		$alert = DevObserverLib::getMultiSellers($this->eStructure);

		if($this->assertTrue($alert !== NULL, 'une première facture S8 posée il y a 23 heures alerte, une facture B1 plus ancienne ne compte pas') === FALSE) {
			return;
		}

		$this->assertTrue(str_contains($alert[0], '(1)'), 'seule la facture S8 des dernières 24 heures compte, ni les B1');

	}

	private function countMultiSellers(): int {

		return Invoicing::model()
			->where(fn() => 'JSON_UNQUOTE(JSON_EXTRACT('.Invoicing::model()->field('raw').', \'$.process_control.business_process_type\')) IN (\'B8\', \'S8\', \'M8\')')
			->count();

	}

	/**
	 * Une facture reçue de la plateforme, au cadre de facturation donné. Une facture électronique naît
	 * de la synchronisation, qui écrit ces colonnes telles qu'elle les reçoit : build() n'a rien à y
	 * vérifier, et refuserait le createdAt calculé par la base dont le cas a besoin.
	 */
	private function createInvoicing(int $index, string $businessProcess, \Sql $createdAt): void {

		$eInvoicing = new Invoicing([
			'partnerId' => self::PARTNER_ID + $index,
			'partner' => 1,
			'direction' => Invoicing::IN,
			'profile' => Invoicing::FINAL,
			'number' => 'MV-'.$index,
			'type' => 380,
			'date' => '2026-01-01',
			'status' => Invoicing::SYNCHRONIZED,
			'priceExcludingVat' => 100.0,
			'priceIncludingVat' => 100.0,
			'netPriceIncludingVat' => 100.0,
			'hasVat' => FALSE,
			'vat' => 0.0,
			'visible' => TRUE,
			'raw' => ['process_control' => ['business_process_type' => $businessProcess]],
			'createdAt' => $createdAt
		]);

		InvoicingLib::create($eInvoicing);

	}

}
?>
