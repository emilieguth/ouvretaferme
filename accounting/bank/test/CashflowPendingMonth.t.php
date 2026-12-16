<?php
namespace bank;

/**
 * Le choix d'une opération pour un règlement venu des règlements sans trace : le lien « Rapprocher »
 * de chaque ligne ramène le mois que la précomptabilité régularise (`month=AAAA-MM`), seul que
 * `ResumeLib::getPendingPeriod()` reconnaisse au retour du rapprochement.
 *
 * Le paramètre de la liste portait aussi l'intertitre du mois, écrit dans la même variable au premier
 * intertitre (« Janvier 2026 ») : le lien ramenait ce libellé, et le retour après l'enregistrement
 * tombait sur « La page que vous avez demandée n'existe pas ». Vu le 27/11/2026 en dev.
 *
 * Lancement : dev/test package=bank file=CashflowPendingMonth
 */
class CashflowPendingMonthTest extends BankFixtureTest {

	const AMOUNT = 42.0;

	const MONTH = '2026-01';

	public function init(): void {

		parent::init();

		// Le lien suit canManageAccounting() de la structure connectée, dont la base de test ne charge que
		// id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	public function testReconciliateLinkKeepsTheRequestedMonth(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date());
		$ePayment = $this->getPaymentForReconciliation($eSale);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement du décor bancaire', \Clock::date());

		// Le lien ne s'offre qu'à qui gère la comptabilité : l'administrateur du décor, connecté avant
		// les attaches de la page, qui suivent elles aussi ses droits (canProof())
		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		try {

			// Ce que cashflow.p.php pose sur chaque ligne avant la liste
			$cCashflow = new \Collection([$eCashflow['id'] => $eCashflow]);
			CashflowLib::attachAccountingGap($cCashflow);
			AnnotationLib::attach($cCashflow);
			MemoLib::attach($this->eStructure, $cCashflow);
			ReconciliationLib::attachInvoicingAccounted($cCashflow);
			\cash\SuggestionLib::attachStripePayout($cCashflow);

			if($this->eStructure->canProof()) {
				\proof\CashflowLib::fillCashflows($cCashflow);
			}

			$eCashflow['eLoan'] = new \loan\Loan();
			$eCashflow['reconciliateConfidence'] = NULL;

			if($this->assertDecorPresent($eCashflow->acceptReconciliate(), 'une opération en attente que le lien propose de rapprocher') === FALSE) {
				return;
			}

			// Le tri par date est celui de la page, et lui seul pose les intertitres de mois
			$h = new CashflowUi()->list(
				$this->eStructure, $cCashflow, $this->getBankAccount(), new Import(), new \Search(sort: 'date-'),
				FALSE, FALSE, new \Collection(), $ePayment, self::MONTH
			);

		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
		}

		$link = '&cashflow='.$eCashflow['id'].'&payment='.$ePayment['id'].'&origin=pending&month=';

		$this->assertTrue(str_contains(html_entity_decode($h), $link.self::MONTH.'"'), 'le lien « Rapprocher » ramène le mois reçu');

	}

}
?>
