<?php
namespace preaccounting;

/**
 * Les écritures d'une facture électronique rejetée ou refusée que l'utilisateur a rapprochée à la main
 * d'un mouvement bancaire (règle du 02/10/2026) : elle entre en comptabilité avec son
 * règlement, comme une facture normale, aux deux tenues.
 *
 * « Comme une facture normale » se mesure : sous chacun des quatre régimes, la pièce de la facture
 * refusée et celle de son règlement portent, compte par compte, les montants de la même facture
 * approuvée. Ce que la précomptabilité laisse entrer est éprouvé dans `DeadInvoicing` ; ce fichier
 * éprouve que le générateur, une fois la facture servie, ne la traite pas autrement.
 *
 * La clôture fait exception, et c'est la seule : une facture rejetée ou refusée n'est jamais tenue
 * pour constatée à la clôture de son exercice (`FecLib::isAccruedAtClosing()`), le refus annulant la
 * créance. Son règlement porte donc le produit ou la charge, il ne solde pas un tiers.
 *
 * Lancement : dev/test package=preaccounting file=DeadInvoicingReconciled
 */
class DeadInvoicingReconciledTest extends FecFixtureTest {

	const ALIVE = \invoicing\InvoicingSetting::STATUS_APPROVED;

	/** Une facture reçue de 120,00 dont 20,00 de TVA, réglée par un virement rapproché. */
	private function createPurchaseReconciled(string $pdpStatus): array {

		$eInvoicing = $this->createInvoicingIn(120.00, 20.0, ['date' => $this->getFinancialYear()['startDate'], 'pdpStatus' => $pdpStatus]);
		$ePayment = $this->createPaymentOnInvoicing($eInvoicing, 120.00, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Virement fournisseur du décor'));

		return [InvoicingLib::getByIds([$eInvoicing['id']])->first(), $ePayment];

	}

	/** @return array{0: array, 1: array} Les pièces de la facture et de son règlement, agrégées par compte. */
	private function generate(\invoicing\Invoicing $eInvoicing, \payment\Payment $ePayment): array {

		[$fec, ] = new FecInvoicingLib($this->getAccounts(), search: $this->getSearch(), cInvoicing: new \Collection([$eInvoicing]))->generate();

		return [
			$this->aggregateFec($this->linesOf($fec, $eInvoicing['id'])),
			$this->aggregateFec($this->linesOf($fec, $ePayment['id'])),
		];

	}

	private function linesOf(array $fec, int $elementId): array {

		return array_values(array_filter($fec, fn($line) => $line[FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID] === $elementId));

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	public function testReconciledDeadPurchaseIsWrittenLikeAnAliveOne(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		// L'assujettissement mémoïsé par la structure connectée survit à la transaction du test : sans
		// remise, les fichiers joués ensuite dans le même processus tournent en non assujetti.
		try {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) {

				$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$this->setRegime($accountingMode);
				$this->setHasVat($hasVat);

				[$documentAlive, $paymentAlive] = $this->generate(...$this->createPurchaseReconciled(self::ALIVE));

				if($this->assertDiffer([], $documentAlive + $paymentAlive, $label.' : le contrôle du contrôle, la facture approuvée s\'écrit') === FALSE) {
					return;
				}

				foreach(\invoicing\InvoicingSetting::DEAD_STATUSES as $status) {

					[$documentDead, $paymentDead] = $this->generate(...$this->createPurchaseReconciled($status));

					$this->assertEquals($documentAlive, $documentDead, $label.' : la pièce d\'une facture '.$status.' rapprochée est celle d\'une facture approuvée');
					$this->assertEquals($paymentAlive, $paymentDead, $label.' : et celle de son règlement aussi');

				}

			});

		} finally {
			$this->setHasVat(TRUE);
		}

	}

	/**
	 * Deux exercices montés à la main, le premier clos : la règle ne lit que leurs bornes, leur statut
	 * et leur tenue, et la base du décor n'a pas à porter un exercice clos pour la dire.
	 */
	public function testDeadInvoicingIsNeverAccruedAtClosing(): void {

		$year = (int)\Clock::year();

		$tenue = [
			'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
			'accountingType' => \financialYear\FinancialYear::ACCRUAL,
		];

		$eFinancialYearClosed = new \financialYear\FinancialYear($tenue + ['id' => 1, 'startDate' => ($year - 1).'-01-01', 'endDate' => ($year - 1).'-12-31', 'status' => \financialYear\FinancialYear::CLOSE]);
		$eFinancialYearOpen = new \financialYear\FinancialYear($tenue + ['id' => 2, 'startDate' => $year.'-01-01', 'endDate' => $year.'-12-31', 'status' => \financialYear\FinancialYear::OPEN]);

		$cFinancialYear = new \Collection([$eFinancialYearClosed, $eFinancialYearOpen]);

		$document = ['date' => ($year - 1).'-06-15', 'accountingHash' => NULL, 'cPayment' => new \Collection()];

		$eInvoicingAlive = new \invoicing\Invoicing($document + ['pdpStatus' => self::ALIVE]);

		$this->assertTrue(FecLib::isAccruedAtClosing($eInvoicingAlive, $cFinancialYear), 'le contrôle du contrôle : une facture approuvée d\'un exercice clos est tenue pour constatée à sa clôture');
		$this->assertTrue(FecLib::acceptSettlement($eInvoicingAlive, $eFinancialYearOpen, $cFinancialYear), 'et son règlement solde un compte de tiers');

		foreach(\invoicing\InvoicingSetting::DEAD_STATUSES as $status) {

			$eInvoicingDead = new \invoicing\Invoicing($document + ['pdpStatus' => $status]);

			$this->assertFalse(FecLib::isAccruedAtClosing($eInvoicingDead, $cFinancialYear), 'une facture '.$status.' d\'un exercice clos n\'est pas tenue pour constatée à sa clôture');
			$this->assertFalse(FecLib::acceptSettlement($eInvoicingDead, $eFinancialYearOpen, $cFinancialYear), 'une facture '.$status.' : son règlement porte la charge ou le produit, il ne solde aucun tiers');

		}

	}

}
?>
