<?php
namespace preaccounting;

Class PreaccountingLib {

	public static function determineFromTo(\financialYear\FinancialYear $eFinancialYear, ?string $fromPost, ?string $toPost): array {

		$defaultStartDate = $eFinancialYear->notEmpty() ? $eFinancialYear['startDate'] : \Clock::format('Y-01-01');
		$defaultEndDate = $eFinancialYear->notEmpty() ? $eFinancialYear['endDate'] : \Clock::format('Y-12-31');

		$from = $fromPost ?? $defaultStartDate;
		$to = $toPost ?? $defaultEndDate;

		if(\Filter::check('date', $from) === FALSE) {
			$from = $defaultStartDate;
		}

		if(\Filter::check('date', $to) === FALSE) {
			$to = $defaultEndDate;
		}

		if($from > $to) {
			$fromOld = $from;
			$from = $to;
			$to = $fromOld;
		}

		return [$from, $to];

	}

	// Sans période demandée, on arrive sur le mois en cours, borné à l'exercice : c'est lui qu'on
	// contrôle au fil de l'eau, l'exercice entier se demande depuis la frise.
	public static function determineDefaultMonth(\financialYear\FinancialYear $eFinancialYear): array {

		[$yearFrom, $yearTo] = self::determineFromTo($eFinancialYear, NULL, NULL);

		$month = min(max(\Clock::month(), mb_substr($yearFrom, 0, 7)), mb_substr($yearTo, 0, 7));

		return [
			max($month.'-01', $yearFrom),
			min(date('Y-m-t', strtotime($month.'-01')), $yearTo),
		];

	}

	public static function determineTab(string $type, ?string $tab, int $nProduct, int $nPayment): string {

		$sessionKey = 'preaccounting-'.$type.'-tab';

		if($tab === NULL) {

			try {
				$tab = \session\SessionLib::get($sessionKey);
			} catch(\Exception) {
				$tab = NULL;
			}

		}

		if($nProduct === 0 and $nPayment === 0) {

			$tab = 'export';

		} else if($tab === NULL) {

			if(($nProduct + $nPayment) > 0) {

				$tab = 'product';

			} else if($nPayment > 0) {

				$tab = 'payment';

			} else {

				$tab = 'export';

			}

		} else if($tab === 'product') { // On bascule sur l'onglet suivant si + pertinent

			if($nProduct === 0) {
				if($nPayment > 0) {
					$tab = 'payment';
				} else {
					$tab = 'export';
				}
			}

		} else if($tab === 'payment') { // On bascule sur l'onglet suivant si + pertinent

			if($nPayment === 0) {
				if($nProduct > 0) {
					$tab = 'product';
				} else {
					$tab = 'export';
				}
			}
		}

		\session\SessionLib::set($sessionKey, $tab);
		
		return $tab;
	}

	// À l'engagement, un document sans mode de règlement est une créance sur son tiers, que l'export
	// écrit telle quelle : il n'y a de mode à contrôler qu'en trésorerie.
	public static function hasPaymentCheck(\financialYear\FinancialYear $eFinancialYear): bool {

		return ($eFinancialYear->empty() or $eFinancialYear->isAccrualEnabled() === FALSE);

	}

	/**
	 * À l'engagement, le reste d'un document qui n'entre pas en pièce de tiers (marché, document du
	 * cahier) suit le compte client des pièces de tiers : la contrepartie ne se choisit plus.
	 */
	public static function hasCounterpartChoice(\financialYear\FinancialYear $eFinancialYear): bool {

		return ($eFinancialYear->empty() or $eFinancialYear->isAccrualEnabled() === FALSE);

	}

	// Frise de l'exercice : ce qui reste à contrôler chaque mois avant l'export, et si le mois a eu
	// une activité. Des requêtes groupées par mois, quel que soit le nombre de mois.
	public static function getMonthSummary(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Search $search, bool $hasCash): array {

		if($eFinancialYear->notEmpty()) {
			[$from, $to] = self::determineFromTo($eFinancialYear, NULL, NULL);
		} else {
			$year = mb_substr($search->get('from'), 0, 4);
			[$from, $to] = [$year.'-01-01', $year.'-12-31'];
		}

		$search = new \Search(['from' => $from, 'to' => $to]);

		if(self::hasPaymentCheck($eFinancialYear)) {

			$cInvoiceToCheck = InvoiceLib::countForPaymentAccountingCheckByMonth($eStructure, $search);
			$cSaleToCheck = SaleLib::countForPaymentAccountingCheckByMonth($eStructure, $search);

			$cSale = SaleLib::countDeliveredByMonth($eStructure, $from, $to);
			$cInvoice = new \Collection();

		} else {

			$cInvoiceToCheck = new \Collection();
			$cSaleToCheck = new \Collection();

			// L'export à l'engagement date une vente facturée de sa facture : le mois d'une facture a une
			// activité même sans livraison, celui d'une livraison facturée plus tard n'en a pas
			$cSale = SaleLib::countDeliveredByMonth($eStructure, $from, $to, hasInvoice: FALSE);
			$cInvoice = InvoiceLib::countByMonth($eStructure, $from, $to);

		}

		if($eFinancialYear->notEmpty() and $eFinancialYear->isCashReceipts()) {
			$cProductToCheck = new \Collection();
			$cItemToCheck = new \Collection();
		} else {
			$cProductToCheck = ProductLib::countForAccountingCheckByMonth($eStructure, $search);
			$cItemToCheck = ItemLib::countForAccountingCheckByMonth($eStructure, $search);
		}

		$cCash = $hasCash ? CashLib::countByMonth($search) : new \Collection();

		$months = [];

		foreach(self::extractMonths($from, $to) as $date) {

			$todo = ($cInvoiceToCheck[$date]['count'] ?? 0) + ($cSaleToCheck[$date]['count'] ?? 0) + ($cProductToCheck[$date]['count'] ?? 0) + ($cItemToCheck[$date]['count'] ?? 0);
			$total = ($cSale[$date]['count'] ?? 0) + ($cInvoice[$date]['count'] ?? 0) + ($cCash[$date]['count'] ?? 0);

			if($todo > 0) {
				$state = ResumeLib::MONTH_TODO;
			} else if($total > 0) {
				$state = ResumeLib::MONTH_DONE;
			} else {
				$state = ResumeLib::MONTH_NONE;
			}

			$months[] = [
				'date' => $date,
				'from' => $date.'-01',
				'to' => date('Y-m-t', strtotime($date.'-01')),
				'todo' => $todo,
				'total' => $total,
				'state' => $state,
			];

		}

		return $months;

	}

	// Découpe une période en intervalles mensuels [début, fin], bornes de la période comprises.
	// La génération du FEC les parcourt un par un plutôt que de charger l'exercice entier :
	// ce sont les articles des ventes qui pèsent, et un mois en porte un douzième.
	public static function splitMonths(string $from, string $to): array {

		$periods = [];
		$start = $from;

		while($start <= $to) {

			$end = min(date('Y-m-t', strtotime($start)), $to);
			$periods[] = [$start, $end];
			$start = date('Y-m-d', strtotime($end.' + 1 day'));

		}

		return $periods;

	}

	public static function extractMonths(string $startDate, string $endDate): array {

		$date = $startDate;
		$dates = [];
		while($date <= $endDate) {

			$nextDate = date('Y-m-d', strtotime($date.' + 1 month'));
			$dates[] = mb_substr($date, 0, 7);
			$date = $nextDate;

		}

		return $dates;

	}

}
