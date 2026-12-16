<?php
namespace bank;

/**
 * Le rapprochement bancaire d'un règlement verrouillé par le cahier de caisse.
 *
 * Un règlement importé dans la comptabilité de caisse est verrouillé : son montant, son mode et sa
 * date ne bougent plus, une écriture comptable en dépend. Le rattacher à une opération bancaire
 * reste pourtant légitime, c'est le cas de la remise de chèques, et `PaymentLib::update()` le prévoit
 * explicitement en laissant passer la seule propriété `cashflow` sur un règlement verrouillé ou clos.
 *
 * `PaymentTransactionLib::updateCashflow()` ne regardait que `closed` et joignait `status`, `paidAt`
 * et `updatable` au rattachement : sur un règlement verrouillé, l'écriture entière était refusée sans
 * un mot, le rapprochement était écrit et le règlement restait sans opération. Le cron d'intégrité le
 * signalait le lendemain (une structure, nuit du 2026-09-19), sans dire lequel des trois écarts
 * possibles il avait trouvé.
 *
 * Lancement : dev/test package=bank file=ReconciliationLockedPayment
 */
class ReconciliationLockedPaymentTest extends BankFixtureTest {

	const AMOUNT = 46.57;

	public function init(): void {

		parent::init();

		// Le rapprochement lit la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	/**
	 * Une vente réglée puis rapprochée, le règlement verrouillé avant le rapprochement quand le cas
	 * le demande, comme le cahier de caisse le laisse.
	 */
	private function reconciliateSale(bool $locked): array {

		$date = \Clock::date();

		$eSale = $this->createSaleForExport(self::AMOUNT, $date);
		$ePayment = $this->getPaymentForReconciliation($eSale);

		if($locked) {
			\payment\PaymentLib::lock($ePayment);
		}

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Remise de chèques du décor', $date);

		$eReconciliation = new Reconciliation([
			'cashflow' => $eCashflow,
			'source' => Reconciliation::SALE,
			'payment' => $ePayment,
			'sale' => $eSale,
			'amount' => self::AMOUNT,
		]);

		ReconciliationLib::create($eReconciliation);

		return [$eReconciliation, $eCashflow, $this->reloadPayment($ePayment)];

	}

	/**
	 * La sélection complète : `PaymentLib::update()` lit le mode de règlement après l'écriture, et le
	 * cas du détachement repasse par elle l'élément qu'elle rend.
	 */
	private function reloadPayment(\payment\Payment $ePayment): \payment\Payment {

		return \payment\Payment::model()
			->select(\payment\Payment::getSelection() + ['method' => ['id', 'fqn', 'name']])
			->whereId($ePayment)
			->get();

	}

	/** Le cas qui manquait : le rattachement bancaire passe malgré le verrou. */
	public function testLockedPaymentTakesTheCashflow(): void {

		[$eReconciliation, $eCashflow, $ePayment] = $this->reconciliateSale(locked: TRUE);

		$this->assertTrue($ePayment['locked'], 'le règlement est bien verrouillé');
		$this->assertEquals($eCashflow['id'], $ePayment['cashflow']['id'], 'le règlement verrouillé porte l\'opération de son rapprochement');

	}

	/**
	 * Contrôle du contrôle : sans verrou, le rattachement emmène toujours la date et le statut.
	 * Sans lui, un test vert ne prouverait pas que le chemin ordinaire écrit encore tout.
	 */
	public function testUnlockedPaymentStillTakesDateAndStatus(): void {

		[$eReconciliation, $eCashflow, $ePayment] = $this->reconciliateSale(locked: FALSE);

		$this->assertEquals($eCashflow['id'], $ePayment['cashflow']['id'], 'le règlement porte l\'opération');
		$this->assertEquals($eCashflow['date'], $ePayment['paidAt'], 'et la date du mouvement');
		$this->assertEquals(\payment\Payment::PAID, $ePayment['status'], 'et le statut réglé');
		$this->assertFalse($ePayment['updatable'], 'et ne se modifie plus');

	}

	/** Le détachement doit aussi traverser le verrou, sans quoi le règlement garde une opération disparue. */
	public function testLockedPaymentLosesTheCashflowOnDetach(): void {

		[$eReconciliation, $eCashflow, $ePayment] = $this->reconciliateSale(locked: TRUE);

		\payment\PaymentTransactionLib::updateCashflow($ePayment, new Cashflow());

		$this->assertTrue($this->reloadPayment($ePayment)['cashflow']->empty(), 'le règlement verrouillé perd l\'opération détachée');

	}

	/** Ce que le cron aurait trouvé : le rapprochement posé ici ne doit nommer aucun écart. */
	public function testIntegrityFindsNothingOnALockedPayment(): void {

		[$eReconciliation] = $this->reconciliateSale(locked: TRUE);

		$problem = $this->findIntegrityProblem($eReconciliation);

		$this->assertEquals(NULL, $problem, 'le rapprochement d\'un règlement verrouillé n\'est plus un écart');

	}

	/**
	 * Et qu'il sait trouver : le règlement rattaché à une autre opération est nommé, avec les deux
	 * identifiants qui permettent de le reprendre.
	 */
	public function testIntegrityNamesAPaymentOnAnotherCashflow(): void {

		[$eReconciliation, $eCashflow, $ePayment] = $this->reconciliateSale(locked: FALSE);

		$eCashflowOther = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Autre mouvement du décor', \Clock::date());

		\payment\Payment::model()->update($ePayment, ['cashflow' => $eCashflowOther]);

		$problem = $this->findIntegrityProblem($eReconciliation);

		$this->assertEquals(DevObserverLib::ISSUE_OTHER_CASHFLOW, $problem['issue'] ?? NULL, 'l\'écart est nommé');
		$this->assertEquals($eCashflow['id'], $problem['cashflow'] ?? NULL, 'avec l\'opération du rapprochement');
		$this->assertEquals($eCashflowOther['id'], $problem['paymentCashflow'] ?? NULL, 'et celle que porte le règlement');

	}

	/**
	 * Le cas qui a levé, la nuit du 2026-09-19 : le règlement que nomme un rapprochement ne porte
	 * aucune opération. L'ancien contrôle lisait l'identifiant de cette opération absente, et le cron
	 * s'arrêtait sur `Undefined array key "id"` au lieu de nommer l'écart.
	 */
	public function testIntegrityNamesAPaymentWithoutCashflow(): void {

		[$eReconciliation, $eCashflow, $ePayment] = $this->reconciliateSale(locked: TRUE);

		\payment\PaymentTransactionLib::updateCashflow($ePayment, new Cashflow());

		$problem = $this->findIntegrityProblem($eReconciliation);

		$this->assertEquals(DevObserverLib::ISSUE_NO_CASHFLOW, $problem['issue'] ?? NULL, 'l\'écart est nommé');
		$this->assertEquals($eCashflow['id'], $problem['cashflow'] ?? NULL, 'avec l\'opération que le rapprochement nomme');
		$this->assertEquals($ePayment['id'], $problem['payment'] ?? NULL, 'et le règlement qui ne la porte pas');

	}

	/** L'écart que le contrôle trouve sur ce rapprochement, ou NULL s'il n'en trouve aucun. */
	private function findIntegrityProblem(Reconciliation $eReconciliation): ?array {

		$result = DevObserverLib::cashflowInconsistency($this->eStructure);

		foreach($result[1] ?? [] as $problem) {

			if($problem['reconciliation'] === $eReconciliation['id']) {
				return $problem;
			}

		}

		return NULL;

	}

}
?>
