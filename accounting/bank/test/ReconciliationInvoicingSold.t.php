<?php
namespace bank;

require_once __DIR__.'/../../../base/structure/test/PageReplayFixture.php';

/**
 * La fiche d'une facture électronique émise montre ses opérations bancaires rapprochées, qu'une facture de vente
 * la porte ou non, et se rapproche à la main par les chemins qui existent sans elle : le panneau de l'opération
 * ouvert avec `invoicing=` coche la facture, prend son acheteur pour tiers et écrit le rapprochement.
 *
 * Lancement : dev/test package=bank file=ReconciliationInvoicingSold
 */
class ReconciliationInvoicingSoldTest extends ReconciliationFixtureTest {

	use \structure\PageReplayFixture;

	const EMAIL_ADMIN = 'decor.f1.admin@example.org';

	public function testSoldInvoicingReconciliated(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eUser = \user\UserLib::getByEmail(self::EMAIL_ADMIN);

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte administrateur du décor') === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::OUT, 380, self::AMOUNT);
		$eCashflowCredit = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement reçu de la facture émise');
		$eCashflowDebit = $this->createBankCashflow(Cashflow::DEBIT, -1 * self::AMOUNT, 'Prélèvement au montant de la facture émise');

		// Les candidates d'une facture émise sont des crédits
		$eInvoicingPending = ReconciliationLib::getPendingInvoicing($eInvoicing['id']);

		if($this->assertTrue($eInvoicingPending->notEmpty(), 'une facture émise sans règlement n\'attend pas d\'opération') === FALSE) {
			return;
		}

		$cCashflow = ReconciliationLib::getCashflowsForInvoicing($eInvoicingPending, \proof\ProofLib::getSearch('facture émise'), 0.0);

		$gestures = $cCashflow->makeArray(fn(Cashflow $eCashflow, &$key) => [$key = $eCashflow['id'], $eCashflow['reconciliationGesture']][1]);

		$this->assertEquals('create', $gestures[$eCashflowCredit['id']] ?? NULL, 'le crédit au montant de la facture émise ne se propose pas');
		$this->assertFalse(isset($gestures[$eCashflowDebit['id']]), 'un débit se propose pour une facture émise');

		$thrown = $this->replayPage('bank/reconciliation', 'create', 'GET', $eUser, [
			'structure' => (string)$this->eStructure['id'],
			'cashflow' => (string)$eCashflowCredit['id'],
			'invoicing' => (string)$eInvoicing['id'],
		]);

		if($this->assertTrue($thrown instanceof \ViewAction, 'le panneau ne s\'ouvre pas : '.$this->describeThrown($thrown)) === FALSE) {
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($thrown);

		$this->assertTrue($data->eElementChecked instanceof \invoicing\Invoicing and $data->eElementChecked->is($eInvoicing), 'la facture émise n\'arrive pas cochée');
		$this->assertTrue($data->eThirdParty->is($this->getThirdParty()), 'le tiers du panneau n\'est pas l\'acheteur de la facture');

		$thrown = $this->replayPage('bank/reconciliation', 'doCreate', 'POST', $eUser, [
			'structure' => (string)$this->eStructure['id'],
			'cashflow' => (string)$eCashflowCredit['id'],
			'thirdParty' => (string)$data->eThirdParty['id'],
			'documents' => [Reconciliation::getCheckboxValue($eInvoicing)],
			'paymentMethod' => (string)$this->getMethod()['id'],
			'amount' => (string)$data->e['amount'],
		]);

		$this->assertFalse($thrown instanceof \FailAction, 'le rapprochement posté est refusé : '.$this->describeThrown($thrown));

		$cReconciliation = ReconciliationLib::getByInvoicing($eInvoicing);

		if($this->assertEquals(1, $cReconciliation->count(), 'le rapprochement de la facture émise n\'est pas écrit') === FALSE) {
			return;
		}

		$eReconciliation = $cReconciliation->first();
		$ePayment = \payment\PaymentLib::getById($eReconciliation['payment']['id']);

		$this->assertEquals(self::AMOUNT, round((float)$eReconciliation['amount'], 2), 'le rapprochement n\'a pas le montant du virement');
		$this->assertTrue($ePayment['status'] === \payment\Payment::PAID and $ePayment['cashflow']->is($eCashflowCredit), 'le règlement n\'est pas encaissé par le virement');
		$this->assertEquals(\invoicing\Invoicing::PAID, \invoicing\InvoicingLib::getById($eInvoicing['id'])['paymentStatus'], 'la facture émise n\'est pas réglée');

		// La fiche montre le rapprochement, et le repère de la ligne mène à l'opération plutôt qu'à la facture où l'on est
		$route = ['invoicing/invoicing', '/@/facturation-electronique/facture/{id}', ['id' => (string)$eInvoicing['id']]];

		$data = $this->readCard($eUser, $route, 'la facture émise');

		if($data !== NULL) {
			$this->checkCard($data->e, $eCashflowCredit, 'la facture émise');
			$this->checkBody($route, $data, $eCashflowCredit, 'la facture émise');
		}

		// Portée par une facture de vente, la fiche se rend par la vue de la facture de vente (`\selling\InvoiceUi::view()`), sur la
		// page de la facture électronique comme sur celle de la facture de vente, et montre le même rapprochement
		$eInvoice = $this->createSellingInvoice(self::AMOUNT);

		// Les deux factures se relient à l'envoi vers la plateforme, que le décor ne joint pas
		\invoicing\Invoicing::model()->update($eInvoicing, ['invoice' => $eInvoice]);
		\selling\Invoice::model()->update($eInvoice, ['invoicing' => $eInvoicing]);

		$label = 'la facture émise portée par une facture de vente';
		$data = $this->readCard($eUser, $route, $label);

		if($data !== NULL) {
			$this->assertTrue($data->e['invoice']->is($eInvoice), $label.', la fiche ne passe pas par la facture de vente');
			$this->checkCard($data->e, $eCashflowCredit, $label);
			$this->checkBody($route, $data, $eCashflowCredit, $label);
		}

		$route = ['selling/invoice', '/facture/{id}', ['id' => (string)$eInvoice['id']]];
		$label = 'la page de la facture de vente';
		$data = $this->readCard($eUser, $route, $label);

		if($data !== NULL) {
			$this->checkCard($data->e['invoicing'], $eCashflowCredit, $label);
			$this->checkBody($route, $data, $eCashflowCredit, $label);
		}

	}

	/** @param array{0: string, 1: string, 2: array} $route La page, la route et l'adresse */
	private function readCard(\user\User $eUser, array $route, string $label): ?\stdClass {

		[$request, $name, $input] = $route;

		$thrown = $this->replayPage($request, $name, 'GET', $eUser, $input + ['structure' => (string)$this->eStructure['id']]);

		if($this->assertTrue($thrown instanceof \ViewAction, $label.', la fiche ne s\'ouvre pas : '.$this->describeThrown($thrown)) === FALSE) {
			return NULL;
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($thrown);

	}

	private function checkCard(\invoicing\Invoicing $eInvoicing, Cashflow $eCashflow, string $label): void {

		if($this->assertTrue($eInvoicing->offsetExists('cReconciliation'), $label.', la page ne lit pas les rapprochements') === FALSE) {
			return;
		}

		if($this->assertEquals(1, $eInvoicing['cReconciliation']->count(), $label.', la fiche ne montre pas son rapprochement') === FALSE) {
			return;
		}

		$eCashflowShown = $eInvoicing['cReconciliation']->first()['cashflow'];

		$this->assertTrue($eCashflowShown->is($eCashflow), $label.', la fiche ne montre pas l\'opération rapprochée');
		$this->assertEquals(0, $eCashflowShown['cReconciliation']->count(), $label.', la ligne garde le repère qui mène à la facture où l\'on est');

	}

	/**
	 * Le corps que la vue rend porte le lien vers l'opération rapprochée, le repère de la ligne : c'est lui qui dit que
	 * la vue appelle le bloc, la donnée seule ne le disant pas. Le gabarit n'est pas construit, comme
	 * `\pass\PassFixtureTest::renderView()`.
	 *
	 * @param array{0: string, 1: string, 2: array} $route
	 */
	private function checkBody(array $route, \stdClass $data, Cashflow $eCashflow, string $label): void {

		[$request, $name] = $route;

		$view = $this->getView($request, $name);

		$template = new \ReflectionMethod(\View::class, 'getTemplate')->invoke($view);
		$template->setData($data);

		$level = ob_get_level();
		ob_start();

		try {
			new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);
		} finally {

			$body = '';

			while(ob_get_level() > $level) {
				$body = ob_get_clean().$body;
			}

		}

		$this->assertTrue(str_contains($body, 'href="'.CashflowUi::url($eCashflow).'"'), $label.', la vue ne montre pas le lien vers l\'opération rapprochée');

	}

}
?>
