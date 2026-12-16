<?php
namespace preaccounting;

/**
 * Le décor des tests qui exportent une facture reçue portant des immobilisations : la facture et ses
 * lignes par compte, ses règlements rapprochés, la génération de ses pièces et leur import au journal.
 *
 * Il sert au compte de tiers des immobilisations (`AssetSupplierAccount`) et à l'écriture par bien
 * (`AssetEntryPerLine`), qui exportent les mêmes factures et lisent les mêmes pièces. Il se tient
 * entre eux et `FecFixtureTest` plutôt que dans celui-ci : vingt-quatre tests qui en héritent y
 * déclarent déjà en privé des méthodes du même nom, qu'une méthode protégée du parent rendrait fatales.
 */
abstract class AssetPurchaseFixtureTest extends FecFixtureTest {

	/**
	 * Une facture reçue datée du premier jour de l'exercice, une ligne à 20 % par compte et par montant
	 * TTC donnés, réglée par un virement du jour rapproché quand un montant est dit. Une ligne peut
	 * porter en troisième ses propres propriétés (son nom, sa nature, sa quantité), qui priment sur
	 * celles du décor. Le règlement suit le signe de son document : sur un avoir, en montants positifs
	 * ou négatifs, c'est un remboursement que la banque reçoit.
	 *
	 * @return array{0: \invoicing\Invoicing, 1: \payment\Payment}
	 */
	protected function createPurchase(array $lines, ?float $paid, array $properties = []): array {

		$amountIncludingVat = round(array_sum(array_column($lines, 1)), 2);

		$eInvoicing = $this->createInvoicingIn($amountIncludingVat, 20.0, $properties + ['date' => $this->getFinancialYear()['startDate']]);

		\invoicing\Line::model()->whereInvoicing($eInvoicing)->delete();

		foreach($lines as $position => $line) {

			[$accountNumber, $lineIncludingVat] = $line;

			$eLine = new \invoicing\Line(($line[2] ?? []) + [
				'invoicing' => $eInvoicing,
				'identifier' => (string)($position + 1),
				'name' => 'Ligne du compte '.$accountNumber,
				'description' => '',
				'netPriceExcludingVat' => round($lineIncludingVat / 1.2, 2),
				'netPriceIncludingVat' => $lineIncludingVat,
				'vatRate' => 20.0,
				'accountNumber' => $accountNumber,
			]);

			\invoicing\LineLib::createIgnore($eLine);

		}

		$ePayment = new \payment\Payment();

		if($paid !== NULL) {
			$type = (($paid < 0) !== $eInvoicing->isCreditNote()) ? \bank\Cashflow::CREDIT : \bank\Cashflow::DEBIT;
			$ePayment = $this->createPaymentOnInvoicing($eInvoicing, $paid, $this->createCashflowOnBankAccount($type, abs($paid), 'Virement fournisseur du décor'));
		}

		return [InvoicingLib::getByIds([$eInvoicing['id']])->first(), $ePayment];

	}

	/**
	 * Un règlement de plus sur la facture, rapproché d'un virement du jour.
	 *
	 * @return array{0: \invoicing\Invoicing, 1: \payment\Payment}
	 */
	protected function addPayment(\invoicing\Invoicing $eInvoicing, float $paid): array {

		$ePayment = $this->createPaymentOnInvoicing($eInvoicing, $paid, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, $paid, 'Virement fournisseur du décor'));

		return [InvoicingLib::getByIds([$eInvoicing['id']])->first(), $ePayment];

	}

	/** Les deux pièces de l'export, agrégées par compte en solde signé : celle de la facture, et celle de son règlement. */
	protected function generatePieces(array $lines, ?float $paid, array $properties = []): array {

		[$eInvoicing, $ePayment] = $this->createPurchase($lines, $paid, $properties);

		$fec = $this->generate($eInvoicing);

		return [
			$this->aggregateFec($this->linesOf($fec, $eInvoicing['id'])),
			$ePayment->empty() ? [] : $this->aggregateFec($this->linesOf($fec, $ePayment['id'])),
		];

	}

	protected function generate(\invoicing\Invoicing $eInvoicing): array {

		[$fec, ] = new FecInvoicingLib($this->getAccounts(), search: $this->getSearch(), cInvoicing: new \Collection([$eInvoicing]))->generate();

		return $fec;

	}

	protected function linesOf(array $fec, int $elementId): array {

		return array_values(array_filter($fec, fn($line) => $line[FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID] === $elementId));

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	protected function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	/** Le mois du document : le premier de l'exercice, échu par construction. */
	protected function getDocumentMonth(): string {

		return substr($this->getFinancialYear()['startDate'], 0, 7).'-01';

	}

	/** Le mois du mouvement bancaire : celui du jour. */
	protected function getPaymentMonth(): string {

		return substr(\Clock::date(), 0, 7).'-01';

	}

	protected function import(string $from): void {

		$this->setAdminOnline();

		ImportLib::do($this->getStructureAccounting(), 'invoicing', $from, $this->getRegister(), \invoicing\Invoicing::IN);

	}

}
?>
