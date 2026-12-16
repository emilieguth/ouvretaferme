<?php
namespace pass;

/**
 * Les refus qui défont « Noter le remboursement » sur des factures envoyées à la plateforme agréée : la connexion à la
 * plateforme expire avant le remboursement, ou entre deux avoirs. `refundOverpaid()` annule alors par `rollBack()`, qui
 * remet la pile du serveur à 0 quel que soit l'étage (`framework/core/Module.php:2423`) : la transaction du test et
 * son décor sont défaits avec lui. Chaque cas lève en dernier, et ne lit plus ensuite que ce qui aurait dû ne pas
 * survivre. D'où `CLOSED_BY_TEST`, et la classe à part (précédent : `accounting/asset/test/SaleRollBack.t.php`).
 *
 * Lancement : dev/test package=pass file=RefundCashedRollBack
 */
class RefundCashedRollBackTest extends RefundCashedFixtureTest {

	const CLOSED_BY_TEST = TRUE;

	public function testExpiredBetweenTwoCreditNotes(): void {

		[$ePass] = $this->cancelTwoDeliveries();

		// La connexion expire une fois le premier encaissement enregistré : le second avoir est refusé
		$this->expireAfter = $this->countCashed() + 1;

		$this->assertEquals('invoicing\\Event::expired', $this->getRefusal(fn() => PassLib::refundOverpaid($ePass, $this->getRefund())), 'le remboursement est refusé');

		$this->assertEquals([], $this->sent, 'aucun encaissement ne part, pas même celui du premier avoir');
		$this->assertEquals(0, $this->countCashed(), 'aucun ne reste en attente');

	}

	public function testExpiredBeforeTheRefund(): void {

		[$ePass] = $this->cancelTwoDeliveries();

		$this->expireAfter = $this->countCashed();

		$this->assertEquals('invoicing\\Event::expired', $this->getRefusal(fn() => PassLib::refundOverpaid($ePass, $this->getRefund())), 'le remboursement est refusé');

		$this->assertEquals([], $this->sent, 'rien ne part');
		$this->assertEquals(0, \payment\Payment::model()->whereSource(\payment\Payment::INVOICING)->whereAmountIncludingVat('<', 0)->whereCreatedAt('>=', \Clock::date())->count(), 'aucun remboursement n\'est noté');

	}

	// Le refus que lève le geste, NULL s'il passe
	private function getRefusal(\Closure $callback): ?string {

		try {
			$callback();
		} catch(\FailAction $action) {
			return new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
		}

		return NULL;

	}

}
?>
