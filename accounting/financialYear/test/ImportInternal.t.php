<?php
namespace financialYear;

/**
 * Un FEC qui porte une vente de la structure vient de OTF et se refuse au dépôt, quel que soit son nom.
 *
 * ImportLib::isInternal() reconnaît une ligne au crédit dont la pièce, la date et le montant sont ceux
 * d'une facture (numéro, date, montant hors taxes) ou d'une vente (numéro, date de livraison, montant
 * hors taxes) de la structure. Chaque cas a son témoin, qui ne diffère que d'un seul de ces trois
 * éléments : sans lui, une reconnaissance ne prouverait pas que la comparaison porte sur chacun.
 *
 * Le décor est celui du rapprochement bancaire, qui sait fabriquer une facture et une vente de la
 * structure de test ; la transaction de chaque méthode les emporte.
 *
 * Lancement : dev/test package=financialYear file=ImportInternal
 */
class ImportInternalTest extends \bank\ReconciliationFixtureTest {

	const HEADER = 'JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit|EcritureLet|DateLet|ValidDate|Montantdevise|Idevise';

	public function testInvoice(): void {

		$eInvoice = $this->createNumberedInvoice();

		$this->assertTrue($this->isInternal((string)$eInvoice['number'], $eInvoice['date'], (float)$eInvoice['priceExcludingVat']), 'la facture de la structure');

		$this->assertFalse($this->isInternal((string)$eInvoice['number'], $eInvoice['date'], (float)$eInvoice['priceExcludingVat'] + 0.01), 'un autre montant');
		$this->assertFalse($this->isInternal((string)$eInvoice['number'], date('Y-m-d', strtotime($eInvoice['date'].' - 1 DAY')), (float)$eInvoice['priceExcludingVat']), 'une autre date');
		$this->assertFalse($this->isInternal((string)$eInvoice['number'].'0', $eInvoice['date'], (float)$eInvoice['priceExcludingVat']), 'une autre pièce');

		$this->assertFalse($this->isInternal((string)$eInvoice['number'], $eInvoice['date'], (float)$eInvoice['priceExcludingVat'], eStructure: new \structure\Structure(['id' => 0])), 'la facture d\'une autre structure');

	}

	public function testSale(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date());

		if($this->assertTrue($eSale['document'] !== NULL, 'la vente du décor porte un numéro') === FALSE) {
			return;
		}

		$this->assertTrue($this->isInternal((string)$eSale['document'], $eSale['deliveredAt'], (float)$eSale['priceExcludingVat']), 'la vente de la structure');
		$this->assertFalse($this->isInternal((string)$eSale['document'], $eSale['deliveredAt'], (float)$eSale['priceExcludingVat'] + 0.01), 'un autre montant');

	}

	public function testSens(): void {

		$eInvoice = $this->createNumberedInvoice();

		$this->assertTrue($this->isInternal((string)$eInvoice['number'], $eInvoice['date'], (float)$eInvoice['priceExcludingVat'], sens: '-1'), 'Montant/Sens, au crédit');
		$this->assertFalse($this->isInternal((string)$eInvoice['number'], $eInvoice['date'], (float)$eInvoice['priceExcludingVat'], sens: 'D'), 'Montant/Sens, au débit');

	}

	/** La facture du décor reçoit son numéro comme au produit, par associateDocument(), que sa création n'appelle pas. */
	private function createNumberedInvoice(): \selling\Invoice {

		$eInvoice = $this->createSellingInvoice(self::AMOUNT);

		\selling\InvoiceLib::associateDocument($eInvoice);

		return \selling\InvoiceLib::getById($eInvoice['id']);

	}

	/**
	 * Un FEC d'une ligne de vente au crédit, écrit comme la norme le demande : montant à virgule, date
	 * AAAAMMJJ. Avec $sens, la ligne est en Montant/Sens.
	 */
	private function isInternal(string $piece, string $date, float $amount, ?string $sens = NULL, \structure\Structure $eStructure = new \structure\Structure()): bool {

		$day = str_replace('-', '', $date);
		$value = number_format($amount, 2, ',', '');

		if($sens === NULL) {
			$content = self::HEADER."\n".'VE|Ventes|1|'.$day.'|70110000|Ventes|||'.$piece.'|'.$day.'|Vente|0|'.$value.'|||'.$day.'||';
		} else {
			$content = str_replace('Debit|Credit', 'Montant|Sens', self::HEADER)."\n".'VE|Ventes|1|'.$day.'|70110000|Ventes|||'.$piece.'|'.$day.'|Vente|'.$value.'|'.$sens.'|||'.$day.'||';
		}

		if($this->assertEquals([], ImportLib::checkFormat($content, '|'), 'le FEC du cas est conforme') === FALSE) {
			return FALSE;
		}

		return ImportLib::isInternal($eStructure->empty() ? $this->getStructureFull() : $eStructure, $content, '|');

	}

}
?>
