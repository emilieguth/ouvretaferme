<?php
namespace bank;

require_once __DIR__.'/../../../base/structure/test/PageReplayFixture.php';

/**
 * Le rapprochement d'une opération bancaire ouvert depuis la fiche d'une facture électronique reçue
 * (demandé le 2026-12-12).
 *
 * La fiche liste les opérations qui peuvent régler la facture (`ReconciliationLib::getCashflowsForInvoicing()`),
 * chacune avec le chemin qui la rapproche déjà sans la fiche, et le panneau de l'opération s'ouvre avec la
 * facture cochée (`ReconciliationLib::getPendingInvoicing()`). Rien n'écrit à part : le rapprochement reste
 * celui de `ReconciliationLib::create()`, et la fiche le relit ensuite comme fait. Il n'écrit aucune
 * écriture, et se joue donc à l'identique dans les quatre régimes.
 *
 * Lancement : dev/test package=bank file=ReconciliationInvoicingPending
 */
class ReconciliationInvoicingPendingTest extends ReconciliationFixtureTest {

	use \structure\PageReplayFixture;

	const EMAIL_ADMIN = 'decor.f1.admin@example.org';

	private function setRegime(string $accountingMode, bool $hasVat): void {

		\financialYear\FinancialYear::model()
			->whereId($this->getFinancialYear())
			->update(['accountingMode' => $accountingMode]);

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function getGestures(\invoicing\Invoicing $eInvoicing, string $search = ''): array {

		$eInvoicing = ReconciliationLib::getPendingInvoicing($eInvoicing['id']);

		if($eInvoicing->empty()) {
			return [];
		}

		return ReconciliationLib::getCashflowsForInvoicing($eInvoicing, \proof\ProofLib::getSearch($search), 0.0)
			->makeArray(fn(Cashflow $eCashflow, &$key) => [$key = $eCashflow['id'], $eCashflow['reconciliationGesture']][1]);

	}

	public function testPendingInvoicing(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);
		$eInvoicingPending = ReconciliationLib::getPendingInvoicing($eInvoicing['id']);

		if($this->assertTrue($eInvoicingPending->is($eInvoicing), 'la facture d\'où l\'on vient n\'arrive pas cochée')) {
			$this->assertTrue($eInvoicingPending['seller']->is($this->getThirdParty()), 'le tiers du panneau n\'est pas le vendeur de la facture');
		}

		$eInvoicingSold = ReconciliationLib::getPendingInvoicing($this->createInvoicing(\invoicing\Invoicing::OUT, 380, self::AMOUNT)['id']);
		$this->assertTrue($eInvoicingSold->notEmpty(), 'une facture émise n\'arrive pas cochée');
		$this->assertTrue(ReconciliationLib::getPendingInvoicing($this->createInvoicingReconciled(self::AMOUNT, self::AMOUNT, self::AMOUNT)['invoicing']['id'])->empty(), 'une facture soldée par une opération arrive cochée');
		$this->assertTrue(ReconciliationLib::getPendingInvoicing(NULL)->empty(), 'sans facture désignée, une facture arrive cochée');

	}

	public function testCashflowsForInvoicing(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);

		$eCashflowDebit = $this->createBankCashflow(Cashflow::DEBIT, -1 * self::AMOUNT, 'Prélèvement '.$this->getThirdParty()['name'].' '.$eInvoicing['number']);
		$eCashflowCredit = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement reçu du décor de la fiche');
		$eCashflowOther = $this->createBankCashflow(Cashflow::DEBIT, 987.65, 'Prélèvement étranger du décor de la fiche');

		$gestures = $this->getGestures($eInvoicing);

		$this->assertEquals('create', $gestures[$eCashflowDebit['id']] ?? NULL, 'le débit au montant de la facture ne se propose pas, par le panneau de l\'opération');
		$this->assertFalse(isset($gestures[$eCashflowCredit['id']]), 'un crédit se propose pour une facture d\'achat');
		$this->assertFalse(isset($gestures[$eCashflowOther['id']]), 'un débit d\'un autre montant se propose sans recherche');

		$gestures = $this->getGestures($eInvoicing, 'étranger du décor');
		$this->assertEquals('create', $gestures[$eCashflowOther['id']] ?? NULL, 'la recherche ne trouve pas le débit par son libellé');

	}

	/**
	 * Une facture dont la plateforme a transmis le règlement sans opération ne se propose qu'avec une opération où ce
	 * règlement tient : le panneau ouvert par `payment=` ne le listerait pas sur une plus petite, et la facture n'y
	 * arriverait pas cochée.
	 */
	public function testPaymentPendingLargerThanCashflow(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);
		$this->createPayment($eInvoicing);

		$eCashflowSmaller = $this->createBankCashflow(Cashflow::DEBIT, -5.0, 'Prélèvement plus petit que le règlement transmis');
		$eCashflowEqual = $this->createBankCashflow(Cashflow::DEBIT, -1 * self::AMOUNT, 'Prélèvement du règlement transmis');

		$gestures = $this->getGestures($eInvoicing, 'règlement transmis');

		$this->assertEquals('create', $gestures[$eCashflowEqual['id']] ?? NULL, 'l\'opération où tient le règlement transmis ne se propose pas');
		$this->assertFalse(isset($gestures[$eCashflowSmaller['id']]), 'une opération plus petite que le règlement transmis se propose, sans que le panneau coche la facture');

	}

	/**
	 * Une opération déjà écrite se propose par le panneau qui la rapproche sans toucher à l'écriture, à son
	 * montant exact seulement, comme ce panneau la propose (`getInvoicingsForAccounted()`).
	 */
	public function testAccountedCashflow(): void {

		\structure\FeatureLib::updateFeature($this->eStructure, 'hasPdp', TRUE);
		\structure\FeatureLib::forgetAll();

		// Le geste ne s'ouvre qu'en trésorerie : l'engagement écrit la facture par ses propres écritures
		$this->requalifyAsCash();

		if(
			$this->requireAllocationDecor(-1 * self::AMOUNT) and
			$this->requirePartner()
		) {

			$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);
			$eCashflow = $this->createAllocatedCashflow(-1 * self::AMOUNT);
			$eCashflowOther = $this->createAllocatedCashflow(round(-1 * self::AMOUNT - 1, 2));

			$gestures = $this->getGestures($eInvoicing, (string)self::AMOUNT);
			$this->assertEquals('accounted', $gestures[$eCashflow['id']] ?? NULL, 'l\'opération déjà écrite au montant de la facture ne se propose pas par son panneau');

			$gestures = $this->getGestures($eInvoicing, (string)round(self::AMOUNT + 1, 2));
			$this->assertFalse(array_key_exists($eCashflowOther['id'], $gestures), 'une opération déjà écrite d\'un autre montant se propose');

		}

		\structure\FeatureLib::forgetAll();

	}

	/**
	 * Le panneau ouvert depuis la fiche (`bank/reconciliation:create` avec `invoicing=`) se prépare la facture cochée, son
	 * vendeur pour tiers, et son rapprochement posté écrit ce qu'écrit la proposition de la précomptabilité acceptée
	 * (`preaccounting\SuggestionLib::reconciliate()`) sur une facture et une opération jumelles.
	 */
	public function testPanelWritesAsSuggestionInEachRegime(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eUser = \user\UserLib::getByEmail(self::EMAIL_ADMIN);

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte administrateur du décor') === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eUser): void {

			$this->setRegime($accountingMode, $hasVat);
			$regime = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');

			// Le panneau, ouvert depuis la fiche
			$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);
			$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -1 * self::AMOUNT, 'Prélèvement du panneau de la fiche');

			$thrown = $this->replayPage('bank/reconciliation', 'create', 'GET', $eUser, [
				'structure' => (string)$this->eStructure['id'],
				'cashflow' => (string)$eCashflow['id'],
				'invoicing' => (string)$eInvoicing['id'],
			]);

			if($this->assertTrue($thrown instanceof \ViewAction, $regime.', le panneau ne s\'ouvre pas : '.$this->describeThrown($thrown)) === FALSE) {
				return;
			}

			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($thrown);

			$this->assertTrue($data->eElementChecked instanceof \invoicing\Invoicing and $data->eElementChecked->is($eInvoicing), $regime.', la facture n\'arrive pas cochée');
			$this->assertTrue($data->eThirdParty->is($this->getThirdParty()), $regime.', le tiers du panneau n\'est pas le vendeur de la facture');
			$this->assertEquals(self::AMOUNT, round((float)$data->e['amount'], 2), $regime.', le panneau ne propose pas le montant de la facture');

			$thrown = $this->replayPage('bank/reconciliation', 'doCreate', 'POST', $eUser, [
				'structure' => (string)$this->eStructure['id'],
				'cashflow' => (string)$eCashflow['id'],
				'thirdParty' => (string)$data->eThirdParty['id'],
				'documents' => [\bank\Reconciliation::getCheckboxValue($eInvoicing)],
				'paymentMethod' => (string)$this->getMethod()['id'],
				'amount' => (string)$data->e['amount'],
			]);

			$this->assertFalse($thrown instanceof \FailAction, $regime.', le rapprochement posté est refusé : '.$this->describeThrown($thrown));

			// La proposition jumelle, acceptée comme sur la page des rapprochements
			$eInvoicingTwin = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);
			$eCashflowTwin = $this->createBankCashflow(Cashflow::DEBIT, -1 * self::AMOUNT, 'Prélèvement de la proposition jumelle');

			// La proposition s'écrit comme le calcul l'écrit (`SuggestionLib::createSuggestion()`), sans le calcul : le cas compare le rapprochement, pas la proposition
			$eSuggestion = new \preaccounting\Suggestion([
				'cashflow' => $eCashflowTwin,
				'invoicing' => $eInvoicingTwin,
				'source' => \preaccounting\Suggestion::INVOICING,
				'paymentMethod' => $this->getMethod(),
				'reason' => new \Set(\preaccounting\Suggestion::AMOUNT),
				'weight' => 0,
			]);
			\preaccounting\SuggestionLib::createSuggestion($eSuggestion, TRUE);

			$this->assertTrue(\preaccounting\SuggestionLib::reconciliate($eSuggestion), $regime.', la proposition jumelle ne se rapproche pas');

			$this->assertEquals(
				$this->describeReconciliation($eInvoicingTwin, $eCashflowTwin),
				$this->describeReconciliation($eInvoicing, $eCashflow),
				$regime.', le panneau ouvert depuis la fiche n\'écrit pas ce qu\'écrit la proposition acceptée'
			);

		});

	}

	/** Ce que le rapprochement d'une facture a écrit, sans ce qui distingue deux jumelles (identifiants, dates d'écriture). */
	private function describeReconciliation(\invoicing\Invoicing $eInvoicing, Cashflow $eCashflow): array {

		$cReconciliation = ReconciliationLib::getByInvoicing($eInvoicing);

		if($cReconciliation->count() !== 1) {
			return ['rapprochements' => $cReconciliation->count()];
		}

		$eReconciliation = $cReconciliation->first();
		$ePayment = \payment\PaymentLib::getById($eReconciliation['payment']['id']);
		$eInvoicingRead = \invoicing\InvoicingLib::getById($eInvoicing['id']);

		return [
			'source' => $eReconciliation['source'],
			'opération' => $eReconciliation['cashflow']->is($eCashflow),
			'montant' => round((float)$eReconciliation['amount'], 2),
			'mode' => $eReconciliation['paymentMethod']['id'],
			'règlement créé' => $eReconciliation['isPaymentCreated'],
			'règlement' => [$ePayment['status'], round((float)$ePayment['amountIncludingVat'], 2), $ePayment['cashflow']->is($eCashflow), $ePayment['method']['id']],
			'facture' => [$eInvoicingRead['paymentStatus'], round((float)$eInvoicingRead['paymentAmount'], 2)],
		];

	}

	/**
	 * Ce que le panneau ouvert depuis la fiche écrit est le rapprochement ordinaire d'une facture électronique,
	 * et la fiche le relit ensuite sans plus rien proposer.
	 */
	public function testSameReconciliationInEachRegime(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->setRegime($accountingMode, $hasVat);
			$regime = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');

			$eInvoicing = ReconciliationLib::getPendingInvoicing($this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT)['id']);
			$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, self::AMOUNT, 'Prélèvement du décor de la fiche');

			// Le formulaire tel que le panneau le poste, la facture cochée
			$fw = new \FailWatch();

			$eReconciliation = new Reconciliation(['source' => Reconciliation::INVOICING, 'payment' => new \payment\Payment()]);
			$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), [
				'source' => Reconciliation::INVOICING,
				'cashflow' => $eCashflow['id'],
				'invoicing' => $eInvoicing['id'],
				'paymentMethod' => $this->getMethod()['id'],
				'amount' => self::AMOUNT,
			]);

			if($this->assertTrue($fw->ok(), $regime.', le panneau refuse la facture cochée : '.json_encode($fw->get())) === FALSE) {
				return;
			}

			ReconciliationLib::create($eReconciliation);

			$cReconciliation = ReconciliationLib::getByInvoicing($eInvoicing);

			if($this->assertEquals(1, $cReconciliation->count(), $regime.', la fiche ne lit pas le rapprochement')) {

				$eReconciliationRead = $cReconciliation->first();

				$this->assertTrue($eReconciliationRead['cashflow']->is($eCashflow), $regime.', le rapprochement ne porte pas l\'opération');
				$this->assertEquals(self::AMOUNT, round(abs($eReconciliationRead['amount']), 2), $regime.', le rapprochement n\'a pas le montant de la facture');

				$ePayment = \payment\PaymentLib::getById($eReconciliationRead['payment']['id']);
				$this->assertTrue($ePayment['cashflow']->is($eCashflow) and $ePayment['status'] === \payment\Payment::PAID, $regime.', le règlement n\'est pas encaissé par l\'opération');

			}

			$this->assertTrue(ReconciliationLib::getPendingInvoicing($eInvoicing['id'])->empty(), $regime.', la facture rapprochée se propose encore');

		});

	}

}
?>
