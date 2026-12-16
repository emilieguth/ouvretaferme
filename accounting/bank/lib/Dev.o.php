<?php
namespace bank;

class DevObserverLib {

	/** Les trois écarts que `cashflowInconsistency()` sait nommer, repris par le script de reprise. */
	const ISSUE_PAYMENT_MISSING = 'le règlement n\'existe pas dans cette structure';
	const ISSUE_NO_CASHFLOW = 'le règlement ne porte aucune opération bancaire';
	const ISSUE_OTHER_CASHFLOW = 'le règlement porte une autre opération bancaire';

	public static function integrity(): \Generator {

		$cStructure = \structure\Feature::model()
			->select(['structure' => ['id', 'version']])
			->whereHasFinancialYears(TRUE)
			->getCollection()
			->getColumnCollection('structure');

		foreach($cStructure as $eStructure) {

			yield self::cashflowInconsistency($eStructure);

		}

	}

	/**
	 * Un rapprochement bancaire et le règlement qu'il porte doivent nommer la même opération.
	 *
	 * Trois écarts possibles, que le message distingue parce qu'ils ne se réparent pas pareil : le
	 * règlement a disparu, il ne porte aucune opération (une écriture refusée en silence par
	 * `PaymentLib::update()` sur un règlement verrouillé ou clos), ou il en porte une autre (le même
	 * règlement rapproché deux fois).
	 */
	public static function cashflowInconsistency(\structure\Structure $eStructure): ?array {

		\structure\StructureLib::connectDatabase($eStructure);

		$cReconciliation = Reconciliation::model()
			->select(['id', 'cashflow', 'payment', 'source'])
			->wherePayment('!=', NULL)
			->getCollection();

		if($cReconciliation->empty()) {
			return NULL;
		}

		// Deux requêtes et non une jointure : le règlement vit dans la base commune et le
		// rapprochement dans celle de la structure.
		$cPayment = \payment\Payment::model()
			->select(['id', 'cashflow'])
			->whereStructure($eStructure)
			->whereId('IN', $cReconciliation->getColumnCollection('payment'))
			->getCollection(index: 'id');

		$problems = [];

		foreach($cReconciliation as $eReconciliation) {

			$paymentId = $eReconciliation['payment']['id'];

			$problem = [
				'reconciliation' => $eReconciliation['id'],
				'source' => $eReconciliation['source'],
				'cashflow' => $eReconciliation['cashflow']['id'],
				'payment' => $paymentId,
			];

			if($cPayment->offsetExists($paymentId) === FALSE) {
				$problems[] = $problem + ['issue' => self::ISSUE_PAYMENT_MISSING];
				continue;
			}

			$ePayment = $cPayment[$paymentId];

			if($ePayment['cashflow']->empty()) {
				$problems[] = $problem + ['issue' => self::ISSUE_NO_CASHFLOW];
			} else if($ePayment['cashflow']->is($eReconciliation['cashflow']) === FALSE) {
				$problems[] = $problem + [
					'issue' => self::ISSUE_OTHER_CASHFLOW,
					'paymentCashflow' => $ePayment['cashflow']['id'],
				];
			}

		}

		if($problems === []) {
			return NULL;
		}

		return [
			'Structure #'.$eStructure['id'].' : '.count($problems).' rapprochement(s) bancaire(s) dont le règlement ne porte pas la même opération.',
			$problems
		];

	}

}
?>
