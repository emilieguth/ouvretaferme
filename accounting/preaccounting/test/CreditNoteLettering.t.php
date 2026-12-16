<?php
namespace preaccounting;

/**
 * Le lettrage d'un avoir avec la facture qu'il corrige (voie 1, arbitrée le 09/12/2026, chantier de
 * l'engagement, lot lettrage-avoir). Le cas d'origine : un abonnement résilié, une facture finale de 16,
 * une échéance réglée de 4 et un avoir de 12 déduit, jamais remboursé. Selling relie l'avoir à sa
 * facture (la vente de l'avoir désigne la vente facturée par `duplicateOf`) ; à l'engagement, la ligne
 * de 411 de l'avoir rejoint le groupe de lettrage de la facture et de ses règlements, en lettre totale
 * quand le groupe se solde, partielle sinon (`ImportLib::getCreditNoteHashes()`).
 *
 * Les montants attendus sont posés à la main : 16 au débit du client, 4 et 12 au crédit, le solde est
 * nul. La lettre totale est en majuscules et datée de la dernière ligne du groupe, la partielle en
 * minuscules et sans date (`LetteringLib`). Au livre des recettes, aucun document n'entre sans son
 * règlement et rien n'est lettré : les cas le vérifient aux quatre régimes.
 *
 * Chaque régime repart d'une transaction neuve : les documents d'un régime ne doivent pas entrer à
 * l'import du suivant.
 *
 * Lancement : dev/test package=preaccounting file=CreditNoteLettering
 */
class CreditNoteLetteringTest extends FecFixtureTest {

	/** Le cas d'origine : facture 16, échéance 4, avoir 12, documents puis règlement. */
	public function testCreditNoteJoinsItsInvoice(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $label) {

			$eInvoice = $this->createFinal(16.00, $hasVat);
			$eInvoiceCredit = $this->createCreditNote($eInvoice, 12.00, $hasVat);
			$ePayment = $this->addPaymentReconciled($eInvoice, 4.00);

			$this->import($this->getDocumentMonth());

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->import($this->getPaymentMonth());
				$this->assertNothingLettered([$eInvoice, $eInvoiceCredit], $ePayment, $label);
				return;
			}

			$lines = $this->getThirdLines([$this->getHash($eInvoice), $this->getHash($eInvoiceCredit)]);
			$this->assertEquals([16.00, -12.00], array_column($lines, 'amount'), $label.' : 16 au débit du client, 12 au crédit');
			$this->assertPartial($lines, $label.' : la facture et son avoir forment un groupe partiel tant que 4 restent dus');

			$this->import($this->getPaymentMonth());

			$lines = $this->getThirdLines([$this->getHash($eInvoice), $this->getHash($eInvoiceCredit), $this->getPaymentHash($ePayment)]);
			$this->assertEquals([16.00, -12.00, -4.00], array_column($lines, 'amount'), $label.' : la facture, l\'avoir et l\'échéance');
			$this->assertTotal($lines, \Clock::date(), $label.' : l\'échéance solde le groupe, une lettre en majuscules datée du jour du règlement');

		});

	}

	/** L'avoir importé quand la facture est déjà lettrée en partie avec son règlement : il ferme le groupe. */
	public function testCreditNoteClosesAPartialGroup(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $label) {

			$eInvoice = $this->createFinal(16.00, $hasVat);
			$ePayment = $this->addPaymentReconciled($eInvoice, 4.00);

			$this->import($this->getDocumentMonth());
			$this->import($this->getPaymentMonth());

			$eInvoiceCredit = $this->createCreditNote($eInvoice, 12.00, $hasVat);

			$this->import($this->getDocumentMonth());

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertNothingLettered([$eInvoice, $eInvoiceCredit], $ePayment, $label);
				return;
			}

			$lines = $this->getThirdLines([$this->getHash($eInvoice), $this->getPaymentHash($ePayment), $this->getHash($eInvoiceCredit)]);
			$this->assertEquals([16.00, -4.00, -12.00], array_column($lines, 'amount'), $label.' : la facture, l\'échéance et l\'avoir');
			$this->assertTotal($lines, \Clock::date(), $label.' : la lettre partielle passe en majuscules, datée de la dernière ligne, l\'échéance du jour');

		});

	}

	/** L'avoir daté avant sa facture entre le premier : la facture le retrouve à son import (sens inverse). */
	public function testInvoiceImportedAfterItsCreditNote(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $label) {

			$eInvoice = $this->createFinal(16.00, $hasVat, $this->getDayAfterStart());
			$eInvoiceCredit = $this->createCreditNote($eInvoice, 16.00, $hasVat);

			$this->import($this->getDocumentMonth());

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertNothingLettered([$eInvoice, $eInvoiceCredit], new \payment\Payment(), $label);
				return;
			}

			$this->assertTrue($this->getThirdLines([$this->getHash($eInvoiceCredit)])[0]['id'] < $this->getThirdLines([$this->getHash($eInvoice)])[0]['id'], $label.' : l\'avoir est entré avant sa facture');

			$lines = $this->getThirdLines([$this->getHash($eInvoiceCredit), $this->getHash($eInvoice)]);
			$this->assertEquals([-16.00, 16.00], array_column($lines, 'amount'), $label.' : l\'avoir annule la facture');
			$this->assertTotal($lines, $this->getDayAfterStart(), $label.' : la facture solde l\'avoir entré avant elle, datée d\'elle');

		});

	}

	/** Deux avoirs de 6 sur une facture de 16 réglée 4 : chacun rejoint le groupe, le second le solde. */
	public function testTwoCreditNotes(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $label) {

			$eInvoice = $this->createFinal(16.00, $hasVat);
			$ePayment = $this->addPaymentReconciled($eInvoice, 4.00);

			$this->import($this->getDocumentMonth());
			$this->import($this->getPaymentMonth());

			$eInvoiceCreditFirst = $this->createCreditNote($eInvoice, 6.00, $hasVat);
			$this->import($this->getDocumentMonth());

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertNothingLettered([$eInvoice, $eInvoiceCreditFirst], $ePayment, $label);
				return;
			}

			$lines = $this->getThirdLines([$this->getHash($eInvoice), $this->getPaymentHash($ePayment), $this->getHash($eInvoiceCreditFirst)]);
			$this->assertPartial($lines, $label.' : le premier avoir de 6 laisse 6 dus, le groupe reste partiel');

			$eInvoiceCreditSecond = $this->createCreditNote($eInvoice, 6.00, $hasVat);
			$this->import($this->getDocumentMonth());

			$lines = $this->getThirdLines([$this->getHash($eInvoice), $this->getPaymentHash($ePayment), $this->getHash($eInvoiceCreditFirst), $this->getHash($eInvoiceCreditSecond)]);
			$this->assertEquals([16.00, -4.00, -6.00, -6.00], array_column($lines, 'amount'), $label.' : 16 contre 4, 6 et 6');
			$this->assertTotal($lines, \Clock::date(), $label.' : le second avoir solde le groupe');

		});

	}

	/** Une facture déjà soldée par son règlement : l'avoir qui la corrige reste ouvert, sans lettre. */
	public function testInvoiceAlreadySettled(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $label) {

			$eInvoice = $this->createFinal(16.00, $hasVat);
			$ePayment = $this->addPaymentReconciled($eInvoice, 16.00);

			$this->import($this->getDocumentMonth());
			$this->import($this->getPaymentMonth());

			$eInvoiceCredit = $this->createCreditNote($eInvoice, 12.00, $hasVat);
			$this->import($this->getDocumentMonth());

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertNothingLettered([$eInvoice, $eInvoiceCredit], $ePayment, $label);
				return;
			}

			$lines = $this->getThirdLines([$this->getHash($eInvoice), $this->getPaymentHash($ePayment)]);
			$this->assertTotal($lines, \Clock::date(), $label.' : la facture et son règlement gardent leur lettre');

			$lines = $this->getThirdLines([$this->getHash($eInvoiceCredit)]);
			$this->assertEquals([[-12.00, NULL, NULL]], array_map(fn(array $line) => [$line['amount'], $line['lettering'], $line['letteredAt']], $lines), $label.' : l\'avoir reste ouvert, sans lettre');

		});

	}

	/**
	 * Un avoir réglé (ici remboursé par un règlement pas encore passé en comptabilité) se solde par le sien
	 * (D4) : il ne rejoint pas sa facture, ni à son import, ni à celui de la facture entrée après lui.
	 */
	public function testPaidCreditNoteIsNotAttached(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $label) {

			// À l'import de l'avoir
			$eInvoice = $this->createFinal(16.00, $hasVat);
			$eInvoiceCredit = $this->createCreditNote($eInvoice, 16.00, $hasVat);
			$this->createPayment($eInvoiceCredit, -16.00, $this->getMethodTransfer());

			// À l'import de la facture, entrée après son avoir
			$eInvoiceAfter = $this->createFinal(16.00, $hasVat, $this->getDayAfterStart());
			$eInvoiceCreditBefore = $this->createCreditNote($eInvoiceAfter, 16.00, $hasVat);
			$this->createPayment($eInvoiceCreditBefore, -16.00, $this->getMethodTransfer());

			$this->import($this->getDocumentMonth());

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertNothingLettered([$eInvoice, $eInvoiceCredit, $eInvoiceAfter, $eInvoiceCreditBefore], new \payment\Payment(), $label);
				return;
			}

			foreach(['à l\'import de l\'avoir' => [$eInvoice, $eInvoiceCredit], 'à l\'import de la facture' => [$eInvoiceAfter, $eInvoiceCreditBefore]] as $case => [$eInvoiceCase, $eInvoiceCreditCase]) {

				$lines = $this->getThirdLines([$this->getHash($eInvoiceCase), $this->getHash($eInvoiceCreditCase)]);
				$this->assertEquals([[16.00, NULL], [-16.00, NULL]], array_map(fn(array $line) => [$line['amount'], $line['lettering']], $lines), $label.', '.$case.' : l\'avoir réglé et sa facture restent chacun ouverts');

			}

		});

	}

	/**
	 * Un avoir de 12 sur une facture de 16 réglée 10 : il dépasse de 6 ce qui reste dû. L'avoir, ligne au
	 * crédit la plus récente, est coupé dans sa pièce (`LetteringLib::takeExcess()`) : 6 rejoignent la
	 * facture et son règlement sous une lettre totale, 6 restent ouverts, dus au client.
	 */
	public function testCreditNoteBeyondTheDueIsSplit(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $label) {

			$eInvoice = $this->createFinal(16.00, $hasVat);
			$ePayment = $this->addPaymentReconciled($eInvoice, 10.00);

			$this->import($this->getDocumentMonth());
			$this->import($this->getPaymentMonth());

			$eInvoiceCredit = $this->createCreditNote($eInvoice, 12.00, $hasVat, \Clock::date());
			$this->import($this->getPaymentMonth());

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertNothingLettered([$eInvoice, $eInvoiceCredit], $ePayment, $label);
				return;
			}

			$lines = $this->getThirdLines([$this->getHash($eInvoiceCredit)]);
			$this->assertEquals([-6.00, -6.00], array_column($lines, 'amount'), $label.' : la ligne de l\'avoir est coupée en deux fois 6 dans sa pièce');
			$this->assertEquals(-12.00, round(array_sum(array_column($lines, 'amount')), 2), $label.' : la pièce de l\'avoir porte toujours 12 au client');

			$lettered = array_values(array_filter($lines, fn(array $line) => $line['lettering'] !== NULL));
			$open = array_values(array_filter($lines, fn(array $line) => $line['lettering'] === NULL));
			$this->assertEquals([1, 1], [count($lettered), count($open)], $label.' : une moitié lettrée, l\'autre ouverte');

			$lines = $this->getThirdLines([$this->getHash($eInvoice), $this->getPaymentHash($ePayment)]);
			$lines[] = $lettered[0];
			$this->assertEquals([16.00, -10.00, -6.00], array_column($lines, 'amount'), $label.' : 16 contre 10 et la part de 6 de l\'avoir');
			$this->assertTotal($lines, \Clock::date(), $label.' : le groupe se solde');

		});

	}

	/**
	 * La paire mixte : la facture émise en facture électronique, qui entre au journal sous son tiers
	 * acheteur, et l'avoir resté facture de vente, sous le tiers de son client. Réunis quand l'acheteur
	 * est ce tiers, chacun ouvert sinon : un lettrage ne réunit qu'un compte et qu'un tiers (D4).
	 */
	public function testMixedPair(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $label) {

			$eThirdParty = \thirdParty\ThirdPartyLib::getOrCreateByCustomer($this->getCustomer());

			$eInvoice = $this->createFinal(16.00, $hasVat);
			$eInvoicing = $this->createInvoicing($eInvoice);
			// Sans build() : l'acheteur d'une facture électronique vient de la plateforme, jamais d'un formulaire
			\invoicing\Invoicing::model()->update($eInvoicing, ['buyer' => $eThirdParty]);
			$eInvoiceCredit = $this->createCreditNote($eInvoice, 16.00, $hasVat);

			$eInvoiceOther = $this->createFinal(16.00, $hasVat);
			$eInvoicingOther = $this->createInvoicing($eInvoiceOther);
			$eInvoiceCreditOther = $this->createCreditNote($eInvoiceOther, 16.00, $hasVat);

			$this->import($this->getDocumentMonth());

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertNothingLettered([$eInvoiceCredit, $eInvoiceCreditOther], new \payment\Payment(), $label);
				return;
			}

			$invoicingHash = \invoicing\Invoicing::model()->select('accountingHash')->whereId($eInvoicing['id'])->getValue('accountingHash');
			$this->assertDiffer(NULL, $invoicingHash, $label.' : la facture entre par sa facture électronique');

			$lines = $this->getThirdLines([$invoicingHash, $this->getHash($eInvoiceCredit)]);
			$this->assertEquals([16.00, -16.00], array_column($lines, 'amount'), $label.' : la facture électronique et l\'avoir');
			$this->assertTotal($lines, $this->getFinancialYear()['startDate'], $label.' : l\'acheteur est le tiers du client, les deux se soldent');

			$invoicingOtherHash = \invoicing\Invoicing::model()->select('accountingHash')->whereId($eInvoicingOther['id'])->getValue('accountingHash');
			$lines = $this->getThirdLines([$invoicingOtherHash, $this->getHash($eInvoiceCreditOther)]);
			$this->assertEquals([[16.00, NULL], [-16.00, NULL]], array_map(fn(array $line) => [$line['amount'], $line['lettering']], $lines), $label.' : un acheteur qui n\'est pas le tiers du client laisse les deux ouverts');

		});

	}

	/** L'avoir émis en facture électronique entre au journal par elle : il rejoint sa facture de vente comme l'avoir resté facture de vente. */
	public function testCreditNoteAsInvoicing(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $label) {

			$eInvoice = $this->createFinal(16.00, $hasVat);
			$eInvoiceCredit = $this->createCreditNote($eInvoice, 16.00, $hasVat);
			$eInvoicingCredit = $this->createInvoicing($eInvoiceCredit);

			// Sans build() : l'acheteur d'une facture électronique vient de la plateforme, jamais d'un formulaire
			\invoicing\Invoicing::model()->update($eInvoicingCredit, ['buyer' => \thirdParty\ThirdPartyLib::getOrCreateByCustomer($this->getCustomer())]);

			$this->import($this->getDocumentMonth());

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertNothingLettered([$eInvoice], new \payment\Payment(), $label);
				return;
			}

			$invoicingHash = \invoicing\Invoicing::model()->select('accountingHash')->whereId($eInvoicingCredit['id'])->getValue('accountingHash');
			$this->assertDiffer(NULL, $invoicingHash, $label.' : l\'avoir entre par sa facture électronique');

			$lines = $this->getThirdLines([$this->getHash($eInvoice), $invoicingHash]);
			$this->assertEquals([16.00, -16.00], array_column($lines, 'amount'), $label.' : la facture et l\'avoir électronique');
			$this->assertTotal($lines, $this->getFinancialYear()['startDate'], $label.' : les deux se soldent');

		});

	}

	/**
	 * Les quatre régimes, chacun dans une transaction neuve, sur un exercice et une TVA posés : l'import
	 * d'un régime ne reprend pas les documents laissés par le précédent.
	 */
	private function eachRegimeFresh(\Closure $scenario): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($scenario) {

			$this->tearDown();
			$this->setUp();

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$scenario($accountingMode, $hasVat, $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA'));

		});

	}

	/** Une facture de vente confirmée, non réglée, datée du premier jour de l'exercice sauf à en donner une autre. */
	private function createFinal(float $amount, bool $hasVat, ?string $date = NULL): \selling\Invoice {

		$eInvoice = $this->createInvoice($this->createSaleWithItems([[$amount, $hasVat ? 20.0 : 0.0]], withPayment: FALSE));

		// Sans build() : la date d'une facture confirmée ne se modifie plus dans le produit, et le cas la veut dans un mois choisi
		\selling\Invoice::model()->update($eInvoice, ['date' => $date ?? $this->getFinancialYear()['startDate']]);

		return \selling\InvoiceLib::getById($eInvoice['id']);

	}

	/**
	 * L'avoir d'une facture, comme le produit le fait : une vente clonée de la vente facturée, qui la
	 * désigne par `duplicateOf`, aux montants négatifs, facturée à part. Daté du premier jour de
	 * l'exercice sauf à en donner une autre.
	 */
	private function createCreditNote(\selling\Invoice $eInvoice, float $amount, bool $hasVat, ?string $date = NULL): \selling\Invoice {

		$eSale = $this->createSaleWithItems([[-1 * $amount, $hasVat ? 20.0 : 0.0]], withPayment: FALSE);

		// Sans getClone() ni build() : `duplicateOf` n'est pas une propriété qu'un formulaire poste, et la comptabilité
		// ne lit de l'avoir que son montant et la vente qu'il corrige
		\selling\Sale::model()->update($eSale, ['duplicateOf' => new \selling\Sale(['id' => first($eInvoice['sales'])])]);

		$eInvoiceCredit = $this->createInvoice($eSale);

		// Sans build(), comme pour la facture (createFinal())
		\selling\Invoice::model()->update($eInvoiceCredit, ['date' => $date ?? $this->getFinancialYear()['startDate']]);

		$eInvoiceCredit = \selling\InvoiceLib::getById($eInvoiceCredit['id']);

		$this->assertTrue($eInvoiceCredit->isCreditNote(), 'le décor pose un avoir');

		return $eInvoiceCredit;

	}

	private function getDayAfterStart(): string {
		return date('Y-m-d', strtotime($this->getFinancialYear()['startDate'].' +1 day'));
	}

	private function getDocumentMonth(): string {
		return substr($this->getFinancialYear()['startDate'], 0, 7).'-01';
	}

	private function getPaymentMonth(): string {
		return substr(\Clock::date(), 0, 7).'-01';
	}

	private function import(string $from): void {

		$this->setAdminOnline();

		ImportLib::do($this->getStructureAccounting(), 'invoice', $from, $this->getRegister());

	}

	private function getHash(\selling\Invoice $eInvoice): ?string {
		return \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];
	}

	private function getPaymentHash(\payment\Payment $ePayment): ?string {
		return \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];
	}

	/** Les lignes de client de ces groupes, dans l'ordre des groupes donnés, le montant signé (débit positif). */
	private function getThirdLines(array $hashes): array {

		$lines = [];

		foreach($hashes as $hash) {

			$cOperation = \journal\Operation::model()
				->select(['id', 'amount', 'type', 'lettering', 'letteredAt'])
				->whereHash($hash)
				->whereAccountLabel('LIKE', \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS.'%')
				->sort(['id' => SORT_ASC])
				->getCollection();

			foreach($cOperation as $eOperation) {
				$lines[] = [
					'id' => $eOperation['id'],
					'amount' => ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -1 * $eOperation['amount'],
					'lettering' => $eOperation['lettering'],
					'letteredAt' => $eOperation['letteredAt'],
				];
			}

		}

		return $lines;

	}

	/** Toutes les lignes sous une seule lettre en majuscules, datée de `$date`, et le groupe soldé. */
	private function assertTotal(array $lines, string $date, string $label): void {

		$letterings = array_unique(array_map(fn(array $line) => $line['lettering'].'@'.$line['letteredAt'], $lines));

		$this->assertEquals(1, count($letterings), $label.' (une seule lettre : '.implode(', ', $letterings).')');
		$this->assertEquals(1, preg_match('/^[A-Z]+@'.preg_quote($date, '/').'$/', (string)first($letterings)), $label.' (lettre totale du '.$date.' : '.first($letterings).')');
		$this->assertEquals(0.0, round(array_sum(array_column($lines, 'amount')), 2) + 0.0, $label.' (solde nul)');

	}

	/** Toutes les lignes sous une seule lettre en minuscules, sans date. */
	private function assertPartial(array $lines, string $label): void {

		$letterings = array_unique(array_map(fn(array $line) => $line['lettering'].'@'.$line['letteredAt'], $lines));

		$this->assertEquals(1, count($letterings), $label.' (une seule lettre : '.implode(', ', $letterings).')');
		$this->assertEquals(1, preg_match('/^[a-z]+@$/', (string)first($letterings)), $label.' (lettre partielle : '.first($letterings).')');

	}

	/** Au livre des recettes : aucun document sans règlement n'a de pièce, et aucune ligne n'est lettrée. */
	private function assertNothingLettered(array $invoices, \payment\Payment $ePayment, string $label): void {

		foreach($invoices as $eInvoice) {
			$this->assertEquals(NULL, $this->getHash($eInvoice), $label.' : la facture '.$eInvoice['id'].' n\'a pas de pièce de tiers');
		}

		if($ePayment->notEmpty() and $this->getPaymentHash($ePayment) !== NULL) {
			$this->assertEquals(0, \journal\Operation::model()->whereHash($this->getPaymentHash($ePayment))->whereLettering('!=', NULL)->count(), $label.' : le règlement n\'est pas lettré');
		}

	}

	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
