<?php
namespace preaccounting;

/**
 * Une opération d'un relevé encore sans compte bancaire ne reçoit aucune suggestion de rapprochement.
 *
 * Le cas d'origine, sur une structure : un relevé OFX dont le numéro de compte ne correspondait à aucun
 * compte de la structure a été enregistré sans compte, en attendant qu'elle en choisisse un. Le calcul
 * des suggestions a pourtant proposé le règlement d'une facture face à l'une de ses opérations, la
 * suggestion a été validée, et l'écriture du rapprochement n'a pas eu de contrepartie de banque : le
 * livre-journal levait ensuite sur le compte absent de l'opération.
 *
 * Les trois chemins de calcul sont éprouvés : celui qui part des relevés en attente
 * (`calculateSuggestionsByStructure()`), qui laisse le relevé sans compte en attente pour le reprendre
 * une fois son compte choisi, celui qui part d'une facture (`calculateForElement()`), et celui qui part
 * d'une opération (`calculateForCashflow()`), que l'annulation d'un rapprochement rejoue. Chaque cas a
 * son témoin, la même opération rattachée à un compte, qui doit être suggérée.
 *
 * Lancement : dev/test package=preaccounting file=SuggestionWithoutAccount
 */
class SuggestionWithoutAccountTest extends \bank\BankFixtureTest {

	const AMOUNT = 23.37;

	public function init(): void {

		parent::init();

		// Les suggestions lisent la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	/** Une facture de vente dont le règlement par virement a été marqué payé, et attend son mouvement bancaire. */
	private function createInvoicePaid(): \selling\Invoice {

		$eInvoice = $this->createSellingInvoice(self::AMOUNT);

		\payment\PaymentTransactionLib::createForTransaction($eInvoice, new \payment\Payment([
			'method' => $this->getMethod(),
			'methodName' => $this->getMethod()['name'],
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => self::AMOUNT,
			'paidAt' => \Clock::date(),
		]));

		return \selling\InvoiceLib::getById($eInvoice['id']);

	}

	/** Un relevé tel que l'import le pose quand son numéro de compte ne correspond à aucun compte de la structure. */
	private function createImportWithoutAccount(): \bank\Import {

		$eImport = new \bank\Import([
			'filename' => 'releve-sans-compte-'.uniqid().'.ofx',
			'account' => new \bank\BankAccount(),
			'source' => \bank\Import::OFX,
			'startDate' => date('Y-m-d 00:00:00', strtotime('- 1 month')),
			'endDate' => date('Y-m-d 00:00:00'),
			'processedAt' => date('Y-m-d H:i:s'),
			'status' => \bank\Import::FULL,
			'result' => [],
		]);

		\bank\ImportLib::create($eImport);

		return $eImport;

	}

	/** Le virement qui ressemble au règlement, rattaché au relevé et au compte de ce relevé. */
	private function createTransfer(\bank\Import $eImport): \bank\Cashflow {

		$eCashflow = new \bank\Cashflow([
			'date' => \Clock::date(),
			'bookingDate' => \Clock::date(),
			'type' => \bank\Cashflow::CREDIT,
			'amount' => self::AMOUNT,
			'memo' => 'VIR '.$this->getCustomer()['name'],
			'fitid' => 'TEST-'.uniqid(),
			'account' => $eImport['account'],
			'import' => $eImport,
			'status' => \bank\Cashflow::WAITING,
		]);

		\bank\CashflowLib::create($eCashflow);

		return \bank\CashflowLib::getById($eCashflow['id']);

	}

	private function isSuggested(\bank\Cashflow $eCashflow): bool {

		return Suggestion::model()
			->whereCashflow($eCashflow)
			->exists();

	}

	private function getImportReconciliation(\bank\Import $eImport): string {

		return \bank\Import::model()
			->select('reconciliation')
			->whereId($eImport['id'])
			->get()['reconciliation'];

	}

	public function testAnImportWithoutAccountWaitsForItsAccount(): void {

		$this->createInvoicePaid();

		$eImport = $this->createImportWithoutAccount();
		$eCashflow = $this->createTransfer($eImport);

		SuggestionLib::calculateSuggestionsByStructure($this->eStructure);

		$this->assertFalse($this->isSuggested($eCashflow), 'une opération d\'un relevé sans compte bancaire reçoit une suggestion');
		$this->assertEquals(\bank\Import::WAITING, $this->getImportReconciliation($eImport), 'le relevé sans compte est marqué traité, il ne sera plus repris une fois son compte choisi');

		// Le compte se pose comme ImportLib::update() le pose, sur le relevé et sur ses opérations, sans
		// le reste de ce qu'il fait (les doublons de l'import, son résultat) : seul le compte compte ici.
		$eImport['account'] = $this->getBankAccount();
		\bank\Import::model()->select('account')->update($eImport);
		\bank\Cashflow::model()->whereImport($eImport)->update(['account' => $eImport['account']]);

		SuggestionLib::calculateSuggestionsByStructure($this->eStructure);

		$this->assertTrue($this->isSuggested($eCashflow), 'témoin : une fois son compte choisi, l\'opération du relevé doit recevoir sa suggestion');
		$this->assertEquals(\bank\Import::DONE, $this->getImportReconciliation($eImport), 'témoin : une fois son compte choisi, le relevé est traité');

	}

	public function testACashflowWithoutAccountIsNotSuggestedFromTheInvoice(): void {

		$eInvoice = $this->createInvoicePaid();

		$eCashflowWithout = $this->createTransfer($this->createImportWithoutAccount());
		$eCashflowWith = $this->createTransfer($this->getImport());

		SuggestionLib::calculateForElement($this->eStructure, $eInvoice);

		$this->assertFalse($this->isSuggested($eCashflowWithout), 'une opération d\'un relevé sans compte bancaire reçoit une suggestion depuis la facture');
		$this->assertTrue($this->isSuggested($eCashflowWith), 'témoin : la même opération sur un compte doit être suggérée depuis la facture');

	}

	public function testACashflowWithoutAccountIsNotSuggestedFromItself(): void {

		$this->createInvoicePaid();

		$eCashflowWithout = $this->createTransfer($this->createImportWithoutAccount());
		$eCashflowWith = $this->createTransfer($this->getImport());

		SuggestionLib::calculateForCashflow($this->eStructure, $eCashflowWithout, TRUE);
		SuggestionLib::calculateForCashflow($this->eStructure, $eCashflowWith, TRUE);

		$this->assertFalse($this->isSuggested($eCashflowWithout), 'une opération d\'un relevé sans compte bancaire reçoit une suggestion quand on la recalcule');
		$this->assertTrue($this->isSuggested($eCashflowWith), 'témoin : la même opération sur un compte doit recevoir sa suggestion');

	}

}
?>
