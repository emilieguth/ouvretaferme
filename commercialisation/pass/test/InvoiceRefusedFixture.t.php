<?php
namespace pass;

/**
 * Décor des refus de facture d'abonnement : le refus est provoqué sans rien fausser hors de la transaction, par une
 * facture de la structure datée de demain, que `getInvoiceDate()` reprend pour la suivante et que l'étape `future` de
 * la date refuse (`selling\Invoice`). Remise à sa date, la reprise passe. Les warnings du refus sont recueillis.
 */
abstract class InvoiceRefusedFixtureTest extends PassFixtureTest {

	private \user\User $eUserInitial;

	protected array $warnings = [];

	public function setUp(): void {

		parent::setUp();

		// `doUpdatePaymentCollection()` signe ses lignes de l'utilisateur connecté
		$this->eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select('id')->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$this->warnings = [];

		set_error_handler(function(int $code, string $message): bool {
			$this->warnings[] = $message;
			return TRUE;
		}, E_USER_WARNING);

	}

	public function tearDown(): void {

		restore_error_handler();

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	protected function getSale(Pass|\selling\Sale $e): \selling\Sale {
		return \selling\SaleLib::getById(($e instanceof Pass) ? $e['sale']['id'] : $e['id']);
	}

	/**
	 * Une facture de la structure datée de demain, la suivante prenant au moins sa date (`getInvoiceDate()`) : celle d'un
	 * autre abonné réglé à l'ajout, puis décalée sans build(), qui refuse une date future. C'est l'état que le test
	 * éprouve, annulé avec la transaction.
	 */
	protected function putInvoiceAhead(): \selling\Invoice {

		$eSaleOther = $this->getSale($this->subscribe($this->createOffer(), $this->getPaid(\Clock::date())));

		$eInvoice = \selling\Invoice::model()
			->select(['id', 'date'])
			->whereId($eSaleOther['invoice'])
			->get();

		\selling\Invoice::model()->update($eInvoice, ['date' => date('Y-m-d', \Clock::shift('+1 day'))]);

		return $eInvoice;

	}

	// Sans build(), comme `putInvoiceAhead()`, qui l'a décalée
	protected function restoreInvoice(\selling\Invoice $eInvoice): void {
		\selling\Invoice::model()->update($eInvoice, ['date' => $eInvoice['date']]);
	}

	// Sans Lib : l'historique ne se réécrit pas, et le test éprouve un refus noté il y a plus de 24 heures
	protected function ageHistory(\selling\Sale $eSale): void {

		\selling\History::model()
			->whereSale($eSale)
			->whereEvent($this->getEvent())
			->update(['date' => date('Y-m-d H:i:s', strtotime(\Clock::datetime().' - 25 hours'))]);

	}

	protected function getEvent(): \selling\Event {
		return \selling\Event::model()->select('id')->whereFqn('pass-invoice-missing')->get();
	}

	protected function countHistory(\selling\Sale $eSale): int {

		return \selling\History::model()
			->whereSale($eSale)
			->whereEvent($this->getEvent())
			->count();

	}

	protected function getComment(\selling\Sale $eSale): ?string {

		return \selling\History::model()
			->select('comment')
			->whereSale($eSale)
			->whereEvent($this->getEvent())
			->get()['comment'];

	}

	protected function countDeposits(\selling\Sale $eSale): int {
		return \selling\Invoice::model()->whereDepositSale($eSale)->count();
	}

	protected function addPayment(\selling\Sale $eSale, float $amount): void {

		$cMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer());

		\payment\PaymentTransactionLib::addCollection($eSale, new \Collection([
			new \payment\Payment([
				'structure' => $this->eStructure,
				'method' => $cMethod->first(),
				'amountIncludingVat' => $amount,
				'status' => \payment\Payment::PAID,
				'paidAt' => \Clock::date(),
			])
		]));

	}

	// Le formulaire des règlements tel qu'il se poste, une ligne payée, joué par l'action de la page (`PaymentPanel.t.php`)
	protected function postPanel(\selling\Sale $eSale, float $amount): \Action {

		$eMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first();

		$_POST = [
			'id' => $eSale['id'],
			'payment' => ['', ''],
			'method' => [$eMethod['id']],
			'status' => [\payment\Payment::PAID],
			'amountIncludingVat' => [$amount],
			'paidAt' => [\Clock::date()],
		];

		$data = new \stdClass();
		$data->e = \selling\SaleLib::getById($eSale['id']);

		try {
			\payment\PaymentPageLib::doUpdatePaymentCollection()->call(new class {}, $data);
		} catch(\Action $action) {
			return $action;
		} finally {
			$_POST = [];
		}

		throw new \Exception('No action');

	}

}
?>
