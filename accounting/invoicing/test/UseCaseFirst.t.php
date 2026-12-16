<?php
namespace invoicing;

/**
 * Les contrôles d'intégrité des cas d'usage non traités (DevObserverLib::getVatAlreadyCollected() et
 * suivants) signalent une structure à la première facture reçue du cas, posée dans les 24 dernières
 * heures (createdAt), comme getMultiSellers() pour le cas n°39.
 *
 * Chaque cas déroule les trois états dans la même transaction, sur F2 du décor : une facture ordinaire
 * récente n'alerte pas, puis une première facture du cas posée il y a 23 heures alerte, puis une facture
 * du cas posée il y a 25 heures fait taire l'alerte, la structure ayant déjà reçu le cas.
 *
 * Lancement : dev/test package=invoicing file=UseCaseFirst
 */
class UseCaseFirstTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F2;

	const PARTNER_ID = 999999800;

	private int $index = 0;

	public function testVatAlreadyCollectedServices(): void {

		$this->assertFirstOnly(
			fn(\structure\Structure $eStructure) => DevObserverLib::getVatAlreadyCollected($eStructure),
			380, ['process_control' => ['business_process_type' => 'S7']],
			'n°30',
			amountDueForPayment: 50.0
		);

	}

	public function testVatAlreadyCollectedGoods(): void {

		$this->assertFirstOnly(
			fn(\structure\Structure $eStructure) => DevObserverLib::getVatAlreadyCollected($eStructure),
			380, ['process_control' => ['business_process_type' => 'B7']],
			'n°30',
			amountDueForPayment: 50.0
		);

	}

	/** Une facture B7 ou S7 soldée est lue comme payée, le cas n°30 ne la compte pas. */
	public function testVatAlreadyCollectedSettledIsNotReported(): void {

		if($this->assertDecorPresent($this->countReceived() === 0, 'F2 ne porte aucune facture reçue') === FALSE) {
			return;
		}

		$recent = new \Sql('NOW() - INTERVAL 1 HOUR');

		$this->createInvoicing(Invoicing::IN, 380, ['process_control' => ['business_process_type' => 'B7']], $recent, 0.0);
		$this->assertEquals(NULL, DevObserverLib::getVatAlreadyCollected($this->eStructure), 'une facture B7 soldée n\'alerte pas');

		$this->createInvoicing(Invoicing::IN, 380, ['process_control' => ['business_process_type' => 'S7']], $recent, 0.0);
		$this->assertEquals(NULL, DevObserverLib::getVatAlreadyCollected($this->eStructure), 'une facture S7 soldée n\'alerte pas');

	}

	public function testFactoredByType(): void {

		$this->assertFirstOnly(
			fn(\structure\Structure $eStructure) => DevObserverLib::getFactored($eStructure),
			393, [],
			'n°8 à 10'
		);

	}

	public function testFactoredByPayee(): void {

		$this->assertFirstOnly(
			fn(\structure\Structure $eStructure) => DevObserverLib::getFactored($eStructure),
			380, ['payee' => ['role_code' => 'DL']],
			'n°8 à 10'
		);

	}

	public function testSubcontracting(): void {

		$this->assertFirstOnly(
			fn(\structure\Structure $eStructure) => DevObserverLib::getSubcontracting($eStructure),
			380, ['process_control' => ['business_process_type' => 'S6']],
			'n°13 et 14'
		);

	}

	public function testSelfBilled(): void {

		$this->assertFirstOnly(
			fn(\structure\Structure $eStructure) => DevObserverLib::getSelfBilled($eStructure),
			501, [],
			'n°19b'
		);

	}

	public function testPartlyPaidByThirdParty(): void {

		$this->assertFirstOnly(
			fn(\structure\Structure $eStructure) => DevObserverLib::getPartlyPaidByThirdParty($eStructure),
			380, ['notes' => [['subject_code' => 'AAB', 'note' => 'Conditions'], ['subject_code' => 'PAI', 'note' => 'Part payée par un tiers']]],
			'n°4'
		);

	}

	/**
	 * Ce qui ressemble au cas sans l'être n'alerte pas : un bénéficiaire au rôle PE, une facture émise,
	 * un montant déjà payé partiel sans note PAI.
	 */
	public function testLookalikesAreNotReported(): void {

		if($this->assertDecorPresent($this->countReceived() === 0, 'F2 ne porte aucune facture reçue') === FALSE) {
			return;
		}

		$recent = new \Sql('NOW() - INTERVAL 1 HOUR');

		$this->createInvoicing(Invoicing::IN, 380, ['payee' => ['role_code' => 'PE']], $recent);
		$this->assertEquals(NULL, DevObserverLib::getFactored($this->eStructure), 'un bénéficiaire au rôle PE ne dit pas l\'affacturage');

		$this->createInvoicing(Invoicing::OUT, 393, ['process_control' => ['business_process_type' => 'S7']], $recent, 50.0);
		$this->assertEquals(NULL, DevObserverLib::getFactored($this->eStructure), 'une facture émise n\'alerte pas');
		$this->assertEquals(NULL, DevObserverLib::getVatAlreadyCollected($this->eStructure), 'une facture émise n\'alerte pas');

		$this->createInvoicing(Invoicing::IN, 380, ['totals' => ['total_with_vat' => 100, 'paid_amount' => 40]], $recent);
		$this->assertEquals(NULL, DevObserverLib::getPartlyPaidByThirdParty($this->eStructure), 'un montant déjà payé partiel sans note PAI n\'alerte pas');

	}

	/**
	 * « Avant » compte dans le même sens que « dans les 24 heures » : une facture émise plus ancienne ne fait
	 * pas taire la première facture reçue du cas.
	 */
	public function testAnOlderIssuedInvoiceDoesNotSilence(): void {

		if($this->assertDecorPresent($this->countReceived() === 0, 'F2 ne porte aucune facture reçue') === FALSE) {
			return;
		}

		$this->createInvoicing(Invoicing::OUT, 393, [], new \Sql('NOW() - INTERVAL 25 HOUR'));
		$this->createInvoicing(Invoicing::IN, 393, [], new \Sql('NOW() - INTERVAL 23 HOUR'));

		$this->assertTrue(DevObserverLib::getFactored($this->eStructure) !== NULL, 'une facture émise 393 plus ancienne ne fait pas taire la première facture reçue 393');

	}

	/**
	 * Le cas n°39 compte les factures dans les deux sens, et garde ce comportement en passant par
	 * l'assistant commun.
	 */
	public function testMultiSellersCountsIssuedInvoices(): void {

		if($this->assertDecorPresent($this->countReceived() === 0, 'F2 ne porte aucune facture reçue') === FALSE) {
			return;
		}

		$this->createInvoicing(Invoicing::OUT, 380, ['process_control' => ['business_process_type' => 'B8']], new \Sql('NOW() - INTERVAL 23 HOUR'));
		$this->assertTrue(DevObserverLib::getMultiSellers($this->eStructure) !== NULL, 'une première facture émise B8 alerte');

		$this->createInvoicing(Invoicing::IN, 380, ['process_control' => ['business_process_type' => 'S8']], new \Sql('NOW() - INTERVAL 25 HOUR'));
		$this->assertEquals(NULL, DevObserverLib::getMultiSellers($this->eStructure), 'une facture reçue S8 plus ancienne fait taire une facture émise B8');

	}

	public function testMultiSellersSilencedByAnOlderIssuedInvoice(): void {

		if($this->assertDecorPresent($this->countReceived() === 0, 'F2 ne porte aucune facture reçue') === FALSE) {
			return;
		}

		$this->createInvoicing(Invoicing::OUT, 380, ['process_control' => ['business_process_type' => 'B8']], new \Sql('NOW() - INTERVAL 25 HOUR'));
		$this->createInvoicing(Invoicing::IN, 380, ['process_control' => ['business_process_type' => 'S8']], new \Sql('NOW() - INTERVAL 23 HOUR'));

		$this->assertEquals(NULL, DevObserverLib::getMultiSellers($this->eStructure), 'une facture émise B8 plus ancienne fait taire une première facture reçue S8');

	}

	private function assertFirstOnly(\Closure $alert, int $type, array $raw, string $number, ?float $amountDueForPayment = NULL): void {

		if($this->assertDecorPresent($this->countReceived() === 0, 'F2 ne porte aucune facture reçue') === FALSE) {
			return;
		}

		$this->createInvoicing(Invoicing::IN, 380, ['process_control' => ['business_process_type' => 'S1']], new \Sql('NOW() - INTERVAL 1 HOUR'));
		$this->assertEquals(NULL, $alert($this->eStructure), 'une facture ordinaire n\'alerte pas (cas d\'usage '.$number.')');

		$this->createInvoicing(Invoicing::IN, $type, $raw, new \Sql('NOW() - INTERVAL 23 HOUR'), $amountDueForPayment);
		$result = $alert($this->eStructure);

		if($this->assertTrue($result !== NULL, 'une première facture du cas posée il y a 23 heures alerte (cas d\'usage '.$number.')') === FALSE) {
			return;
		}

		$this->assertTrue(str_contains($result[0], '(cas d\'usage '.$number.')'), 'le message nomme le cas d\'usage '.$number);
		$this->assertTrue(str_contains($result[0], '(1)'), 'seule la facture du cas compte (cas d\'usage '.$number.')');

		$this->createInvoicing(Invoicing::IN, $type, $raw, new \Sql('NOW() - INTERVAL 25 HOUR'), $amountDueForPayment);
		$this->assertEquals(NULL, $alert($this->eStructure), 'une structure qui a déjà reçu le cas avant les 24 dernières heures n\'est plus signalée (cas d\'usage '.$number.')');

	}

	private function countReceived(): int {

		return Invoicing::model()
			->whereDirection(Invoicing::IN)
			->count();

	}

	/**
	 * Une facture de la plateforme, comme la synchronisation l'écrit : build() n'a rien à y vérifier, et
	 * refuserait le createdAt calculé par la base dont le cas a besoin.
	 */
	private function createInvoicing(string $direction, int $type, array $raw, \Sql $createdAt, ?float $amountDueForPayment = NULL): void {

		$this->index++;

		$eInvoicing = new Invoicing([
			'partnerId' => self::PARTNER_ID + $this->index,
			'partner' => 1,
			'direction' => $direction,
			'profile' => Invoicing::FINAL,
			'number' => 'UC-'.$this->index,
			'type' => $type,
			'date' => '2026-01-01',
			'status' => Invoicing::SYNCHRONIZED,
			'priceExcludingVat' => 100.0,
			'priceIncludingVat' => 100.0,
			'netPriceIncludingVat' => 100.0,
			'hasVat' => FALSE,
			'vat' => 0.0,
			'visible' => TRUE,
			'amountDueForPayment' => $amountDueForPayment,
			'raw' => $raw,
			'createdAt' => $createdAt
		]);

		InvoicingLib::create($eInvoicing);

	}

}
?>
