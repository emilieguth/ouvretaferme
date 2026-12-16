<?php
namespace bank;

/**
 * Le relevé bancaire, annoté ou non, d'un compte sur une période.
 *
 * La période se choisit dans le panneau du bouton « PDF », et elle seule : les filtres de l'omnibox
 * n'y passent pas (planche 5, brief du 2026-09-27). Les opérations supprimées n'y figurent
 * jamais (R14).
 */
class StatementLib {

	/**
	 * Les périodes toutes faites du panneau : le mois en cours, les trois mois précédents, puis les deux
	 * exercices les plus récents. Une structure sans comptabilité n'a aucun exercice, elle n'a donc que
	 * les mois (X1, tranché le 2026-09-28).
	 *
	 * Chaque raccourci porte ses deux bornes, s'il est le mois en cours, et son exercice quand c'en est
	 * un : le libellé est celui de l'interface.
	 */
	public static function getShortcuts(\Collection $cFinancialYear): array {

		$shortcuts = [];

		$month = new \DateTimeImmutable(\Clock::date())->modify('first day of this month');

		for($position = 0; $position < 4; $position++) {

			$shortcuts[] = [
				'periodStart' => $month->format('Y-m-d'),
				'periodEnd' => $month->format('Y-m-t'),
				'current' => ($position === 0),
				'eFinancialYear' => new \financialYear\FinancialYear(),
			];

			$month = $month->modify('-1 month');

		}

		foreach($cFinancialYear->slice(0, min(2, $cFinancialYear->count())) as $eFinancialYear) {

			$shortcuts[] = [
				'periodStart' => $eFinancialYear['startDate'],
				'periodEnd' => $eFinancialYear['endDate'],
				'current' => FALSE,
				'eFinancialYear' => $eFinancialYear,
			];

		}

		return $shortcuts;

	}

	/**
	 * La période n'est portée par aucun module : elle ne s'écrit nulle part et ne sert qu'à choisir les
	 * opérations imprimées. Elle se contrôle donc ici et non par `build()` (tranché le
	 * 2026-09-28). Les fails se posent sous « Période », que le panneau nomme par ses deux champs.
	 */
	public static function checkPeriod(mixed $periodStart, mixed $periodEnd): void {

		$isStartValid = \Filter::check('date', $periodStart);
		$isEndValid = \Filter::check('date', $periodEnd);

		if($isStartValid === FALSE) {
			\Fail::log('Statement::periodStart.check');
		}

		if($isEndValid === FALSE) {
			\Fail::log('Statement::periodEnd.check');
		}

		if($isStartValid and $isEndValid and $periodEnd < $periodStart) {
			\Fail::log('Statement::periodEnd.consistency');
		}

	}

	/**
	 * `applySearch()` exclut les opérations supprimées dès qu'aucun filtre de statut n'est posé.
	 */
	public static function getSearch(BankAccount $eBankAccount, string $periodStart, string $periodEnd): \Search {

		return CashflowLib::getSearch(['periodStart' => $periodStart, 'periodEnd' => $periodEnd], $eBankAccount, new \financialYear\FinancialYear(), new Import());

	}

	/**
	 * Le relevé en PDF, généré à la demande et jamais conservé : les annotations changent.
	 *
	 * `$arguments` part tel quel dans l'adresse que node reçoit, et `http_build_query()` l'encode : une
	 * valeur concaténée à la main, un libellé cherché avec une esperluette, y ajouterait un paramètre.
	 */
	public static function generatePdf(\structure\Structure $eStructure, array $arguments, string $title): string {

		$url = \Lime::getUrl().\structure\StructureUi::urlConnected('/bank/pdf/statement', $eStructure).'&'.http_build_query($arguments);

		return \overview\PdfLib::build($url, $title, \financialYear\PdfUi::getFooter(), NULL);

	}

	public static function count(\Search $search): int {

		return CashflowLib::applySearch($search)->count();

	}

	/**
	 * La colonne « Comptabilité » (R16 bis) lit les rapprochements et les écritures liées, et seulement
	 * elle : l'accès limité ne la voit pas, et ne paie pas ces deux lectures.
	 *
	 * Les écritures sont lues par un modèle neuf, dans une sélection réduite à ce que la colonne
	 * affiche : `OperationCashflowLib::delegateByCashflow()` recharge l'opération et ses rapprochements
	 * sous chaque écriture. La lettre vient de la même lecture, sans requête de plus : chaque ligne de
	 * l'écriture d'une opération bancaire est liée à l'opération, ligne de tiers comprise (mesuré le
	 * 2026-09-26 sur les structures à l'engagement 3994 et 209 : aucune ligne de tiers du même hash
	 * hors de `journalOperationCashflow`).
	 */
	public static function getCashflows(\Search $search, bool $hasAnnotations, bool $hasAccounting): \Collection {

		$selection = ['id', 'date', 'memo', 'amount'];

		if($hasAnnotations) {
			$selection['cAnnotation'] = AnnotationLib::delegateByCashflow();
		}

		if($hasAccounting) {
			$selection['cReconciliation'] = ReconciliationLib::delegateByCashflow();
			$selection['cOperationCashflow'] = new \journal\OperationCashflowModel()
				->select([
					'operation' => ['accountLabel', 'amount', 'lettering', 'letteredAt', 'financialYear' => \financialYear\FinancialYearElement::getSelection()],
				])
				->sort(['operation' => SORT_ASC])
				->delegateCollection('cashflow');
		}

		$cCashflow = CashflowLib::applySearch($search)
			->select($selection)
			->sort(['date' => SORT_ASC, 'bookingDate' => SORT_ASC, 'apiOrder' => SORT_DESC, 'fitid' => SORT_ASC])
			->getCollection();

		if($hasAccounting) {
			self::attachAccounting($cCashflow);
		}

		return $cCashflow;

	}

	/**
	 * Pose sur chaque opération ce que la colonne « Comptabilité » imprime après le document :
	 * - `accounts` : les comptes des écritures liées, sans ceux de la classe de banque, qui seraient
	 *   sur toutes les lignes du relevé ;
	 * - `letterings`, `letteringsPartial` et `unletteredAmount` : les lettres des lignes de tiers, celles
	 *   des groupes soldés d'un côté et des groupes partiels de l'autre, et le total des lignes de tiers
	 *   sans lettre, pour les seules écritures d'un exercice à l'engagement. Le total dit le reste d'une
	 *   opération dont la ligne de tiers a été coupée sur un trop-perçu (`LetteringLib`), à côté de
	 *   la lettre de l'autre moitié (arbitré le 05/10/2026). Le régime se lit sur l'exercice de
	 *   l'écriture, pas sur celui du jour (R16 bis) ; en trésorerie, une lettre ne peut venir que d'une
	 *   reprise de cabinet et ne dit rien.
	 */
	private static function attachAccounting(\Collection $cCashflow): void {

		foreach($cCashflow as $eCashflow) {

			$accounts = [];
			$letterings = [];
			$letteringsPartial = [];
			$unletteredAmount = 0.0;

			foreach($eCashflow['cOperationCashflow'] as $eOperationCashflow) {

				$eOperation = $eOperationCashflow['operation'];

				if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS) === FALSE) {
					$accounts[$eOperation['accountLabel']] = $eOperation['accountLabel'];
				}

				if(
					$eOperation['financialYear']->isAccrualEnabled() and
					\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES)
				) {

					if($eOperation['lettering'] === NULL) {
						$unletteredAmount += $eOperation['amount'];
					} else if($eOperation['letteredAt'] === NULL) {
						$letteringsPartial[$eOperation['lettering']] = $eOperation['lettering'];
					} else {
						$letterings[$eOperation['lettering']] = $eOperation['lettering'];
					}

				}

			}

			$eCashflow['accounts'] = array_values($accounts);
			$eCashflow['letterings'] = array_values($letterings);
			$eCashflow['letteringsPartial'] = array_values($letteringsPartial);
			$eCashflow['unletteredAmount'] = round($unletteredAmount, 2);

		}

	}

	/**
	 * Les totaux du pied et le décompte : débit et crédit en valeur absolue, et le nombre
	 * d'opérations qui portent au moins une annotation.
	 */
	public static function getTotals(\Collection $cCashflow, bool $hasAnnotations): array {

		$debit = 0.0;
		$credit = 0.0;
		$annotated = 0;

		foreach($cCashflow as $eCashflow) {

			if($eCashflow['amount'] < 0) {
				$debit += abs($eCashflow['amount']);
			} else {
				$credit += $eCashflow['amount'];
			}

			if($hasAnnotations and $eCashflow['cAnnotation']->notEmpty()) {
				$annotated++;
			}

		}

		return [
			'debit' => round($debit, 2),
			'credit' => round($credit, 2),
			'annotated' => $annotated,
		];

	}

}
?>
